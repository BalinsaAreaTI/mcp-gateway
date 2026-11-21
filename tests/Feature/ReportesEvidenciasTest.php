<?php

namespace Tests\Feature;

use App\Http\Controllers\Mcp\McpReportesController;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

require_once __DIR__.'/ReportesSistemaTest.php';

class ReportesEvidenciasTest extends ReportesSistemaTest
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aM1sAAAAASUVORK5CYII=';
    private string $fotosPublic;

    protected function setUp(): void
    {
        parent::setUp();
        if (! method_exists($this->controller, 'subirEvidencias')) $this->markTestSkipped('Instala la actualización de evidencias del sistema central.');
        $this->fotosPublic = sys_get_temp_dir().'/mcp-evidencias-'.bin2hex(random_bytes(8));
        $this->app->usePublicPath($this->fotosPublic);
        Route::get('/mcp/reportes/{id}/evidencias/subir', [McpReportesController::class, 'formularioEvidencias'])->name('mcp.reportes.evidencias');
        Route::getRoutes()->refreshNameLookups();
        $central = getenv('MCP_CENTRAL_PATH') ?: dirname(base_path()).'/Sistema_Balinsa_23_10';
        app('view')->addLocation($central.'/resources/views');
        DB::table('tb_tareas_tecnicos')->where('id', 1)->update(['pendiente_id' => 123, 'cliente_id' => 20]);
    }

    protected function tearDown(): void
    {
        if (isset($this->fotosPublic) && is_dir($this->fotosPublic)) {
            // Only files created under this test's random temporary root.
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->fotosPublic, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($it as $f) $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
            rmdir($this->fotosPublic);
        }
        parent::tearDown();
    }

    private function destino(string $fase = 'informe'): array
    {
        return ['reporte_instrumento_id' => (int) DB::table('reportes_instrumentos')->value('id'),
            'fase' => $fase, 'confirmado' => true, 'version_actual' => $this->version()];
    }

    public function test_referencias_resuelven_y_ambiguedad_no_escribe(): void
    {
        foreach ([['numero_tarea' => 1], ['pendiente_id' => 123], ['cliente_id' => 20], ['cliente' => 'Cliente A']] as $ref) {
            $this->assertSame(1, $this->controller->verPorReferencia($this->req($ref))->getData(true)['tarea_id']);
        }
        $p = $this->payload() + ['pendiente_id' => 123];
        $this->assertTrue($this->controller->diagnosticoPorReferencia($this->req($p), 1)->getData(true)['registrado']);
        $ambigua = $this->controller->resultadoPorReferencia($this->req(['cliente' => 'Cliente', 'trabajos_realizados' => 'x'], 'Gerencia'))->getData(true);
        $this->assertTrue($ambigua['requiere_aclaracion']);
        $this->assertSame(2, $ambigua['total']);
        $this->assertSame(0, DB::table('informes_finales')->count());
        $inaccesible = $this->controller->verPorReferencia($this->req(['numero_tarea' => 2]))->getData(true);
        $this->assertSame(0, $inaccesible['total']);
    }

    public function test_registro_por_referencia_con_json_real_del_gateway(): void
    {
        $p = $this->payload() + ['numero_tarea' => 1];
        $r = Request::create('/api/mcp/servicio-tecnico/reportes/por-referencia/diagnosticos', 'POST', [], [], [],
            ['CONTENT_TYPE' => 'application/json'], json_encode($p));
        $r->setUserResolver($this->req()->getUserResolver());
        $this->assertTrue($this->controller->diagnosticoPorReferencia($r)->getData(true)['registrado']);
    }

    public function test_evidencias_bloqueadas_por_aprobacion_o_cierre(): void
    {
        $this->controller->diagnostico($this->req($this->payload()), 1);
        DB::table('diagnosticos')->update(['estado_diagnostico' => 'aprobado']);
        try {
            $this->controller->subirEvidencias($this->req($this->destino() + ['fotos' => [self::PNG]]), 1);
            $this->fail('No se puede alterar un informe aprobado.');
        } catch (ValidationException $e) { $this->assertArrayHasKey('fase', $e->errors()); }
        DB::table('diagnosticos')->update(['estado_diagnostico' => 'subido']);
        DB::table('reportes')->update(['estado_global' => 'cerrado']);
        try {
            $this->controller->subirEvidencias($this->req($this->destino() + ['fotos' => [self::PNG]]), 1);
            $this->fail('No se puede alterar un reporte cerrado.');
        } catch (ValidationException $e) { $this->assertArrayHasKey('estado', $e->errors()); }
        $this->assertNull(DB::table('diagnosticos')->value('foto1'));
    }

    public function test_fotos_separadas_por_fase_y_limite_acumulado(): void
    {
        $this->controller->diagnostico($this->req($this->payload()), 1);
        $this->controller->resultado($this->req(['instrumento_tarea_id' => 1, 'confirmado' => true, 'version_actual' => $this->version(), 'trabajos_realizados' => 'Ajustado']), 1);
        foreach (['informe' => 'diagnosticos', 'resultado' => 'informes_finales'] as $fase => $tabla) {
            $data = $this->destino($fase);
            $r = $this->controller->subirEvidencias($this->req($data + ['fotos' => [self::PNG, self::PNG]]), 1)->getData(true);
            $this->assertSame(2, $r['total_fotos']);
            $primera = DB::table($tabla)->value('foto1');
            $this->assertFileExists(public_path($primera));
            try {
                $this->controller->subirEvidencias($this->req($this->destino($fase) + ['fotos' => [self::PNG, self::PNG]]), 1);
                $this->fail('Debe rechazar total de cuatro fotos.');
            } catch (ValidationException $e) { $this->assertArrayHasKey('fotos', $e->errors()); }
            $this->assertNull(DB::table($tabla)->value('foto3'));
            $this->controller->subirEvidencias($this->req($this->destino($fase) + ['fotos' => [self::PNG]]), 1);
            $this->assertSame($primera, DB::table($tabla)->value('foto1'));
        }
        $ver = $this->controller->ver($this->req(), 1)->getData(true);
        $this->assertSame(3, $ver['data'][0]['evidencias']['informe']['total_fotos']);
        $this->assertSame(3, $ver['data'][0]['evidencias']['resultado']['total_fotos']);
    }

    public function test_rechaza_bytes_falsos_cuatro_archivos_version_vieja_y_destino_ajeno(): void
    {
        $this->controller->diagnostico($this->req($this->payload()), 1);
        foreach ([['fotos' => [base64_encode('<svg onload="alert(1)"></svg>')]], ['fotos' => array_fill(0, 4, self::PNG)],
            ['version_actual' => str_repeat('a', 64)], ['reporte_instrumento_id' => 999]] as $cambio) {
            try {
                $this->controller->subirEvidencias($this->req($cambio + $this->destino() + ['fotos' => [self::PNG]]), 1);
                $this->fail('Debe rechazar.');
            } catch (ValidationException $e) { $this->assertNotEmpty($e->errors()); }
        }
        $this->assertNull(DB::table('diagnosticos')->value('foto1'));
    }

    private function enlaceRequest(string $url, int $usuario = 10): Request
    {
        $r = Request::create($url, 'POST');
        $r->setUserResolver($this->req([], 'Servicio Tecnico', $usuario)->getUserResolver());
        return $r;
    }

    public function test_enlace_firmado_propietario_caducidad_y_un_solo_guardado(): void
    {
        $this->controller->diagnostico($this->req($this->payload()), 1);
        $link = $this->controller->prepararEvidencias($this->req($this->destino()), 1)->getData(true)['url_subida'];
        app('view')->share('errors', new \Illuminate\Support\ViewErrorBag);
        $html = $this->controller->formularioEvidencias($this->enlaceRequest($link), 1)->getContent();
        $this->assertStringContainsString('multipart/form-data', $html);
        $this->assertStringContainsString('name="_token"', $html);
        foreach ([$this->enlaceRequest($link, 99), $this->enlaceRequest($link.'&fase=resultado')] as $r) {
            try { $this->controller->formularioEvidencias($r, 1); $this->fail('Debe rechazar el enlace.'); }
            catch (HttpException $e) { $this->assertSame(403, $e->getStatusCode()); }
        }
        $this->travel(16)->minutes();
        try { $this->controller->formularioEvidencias($this->enlaceRequest($link), 1); $this->fail('Debe vencer.'); }
        catch (HttpException $e) { $this->assertSame(403, $e->getStatusCode()); }
        $this->travelBack();
        $r = $this->enlaceRequest($link);
        // Tampering with unsigned POST fields cannot change the signed target.
        $r->request->set('fase', 'resultado');
        $r->files->set('fotos', [UploadedFile::fake()->createWithContent('foto.png', base64_decode(self::PNG))]);
        $this->controller->guardarEvidenciasWeb($r, 1);
        $this->assertNotNull(DB::table('diagnosticos')->value('foto1'));
        try { $this->controller->guardarEvidenciasWeb($r, 1); $this->fail('No permite reutilización.'); }
        catch (ValidationException $e) { $this->assertArrayHasKey('version_actual', $e->errors()); }
    }
}
