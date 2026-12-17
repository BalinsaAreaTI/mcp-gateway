<?php

namespace Tests\Feature;

use App\Mcp\Servers\BalinsaServer;
use App\Mcp\Tools\ServicioTecnicoBuscarReportesTool;
use App\Mcp\Tools\ServicioTecnicoGenerarPdfReporteTool;
use App\Mcp\Tools\ServicioTecnicoSubirEvidenciasTool;
use App\Mcp\Tools\ServicioTecnicoPrepararCargaEvidenciasTool;
use App\Mcp\Tools\ServicioTecnicoRegistrarInformeTool;
use App\Mcp\Tools\ServicioTecnicoRegistrarResultadoTool;
use App\Mcp\Tools\ServicioTecnicoVerReporteTool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Mcp\Request;

require_once __DIR__.'/ServicioTecnicoEditarInstrumentoToolTest.php';

class ServicioTecnicoEvidenciasToolsTest extends ServicioTecnicoEditarInstrumentoToolTest
{
    public function test_resultado_primero_no_cambia_los_contratos_de_informe_ni_pdf(): void
    {
        $base = 'https://sistema.test/api/mcp/servicio-tecnico/';
        $antes = str_repeat('a', 64);
        $despues = str_repeat('b', 64);
        Http::fake([
            $base.'reportes/7/resultados' => Http::response(['registrado' => true, 'reporte_instrumento_id' => 21], 201),
            $base.'reportes?fase=diagnostico' => Http::response(['data' => [['tarea_id' => 7]]]),
            $base.'reportes/7?fase=informe' => Http::response([
                'version_actual' => $despues, 'data' => [['reporte_instrumento_id' => 21, 'acciones_permitidas' => ['registrar_diagnostico']]],
            ]),
            $base.'reportes/7/diagnosticos' => Http::response(['id' => 23], 201),
            $base.'detalle-reportes/101/instrumentos/21/pdf?modo=descargar' => Http::response(['url' => 'https://sistema.test/reporte-firmado']),
        ]);

        $pasos = [
            [new ServicioTecnicoRegistrarResultadoTool, ['tarea_id' => 7, 'instrumento_tarea_id' => 2, 'version_actual' => $antes,
                'confirmado' => true, 'trabajos_realizados' => 'Reparado'], 'POST', 'reportes/7/resultados',
                ['version_actual' => $antes, 'confirmado' => true, 'instrumento_tarea_id' => 2, 'trabajos_realizados' => 'Reparado']],
            [new ServicioTecnicoBuscarReportesTool, ['fase' => 'informe'], 'GET', 'reportes?fase=diagnostico', ['fase' => 'diagnostico']],
            [new ServicioTecnicoVerReporteTool, ['tarea_id' => 7, 'fase' => 'informe'], 'GET', 'reportes/7?fase=informe', ['fase' => 'informe']],
            [new ServicioTecnicoRegistrarInformeTool, ['tarea_id' => 7, 'reporte_instrumento_id' => 21, 'version_actual' => $despues,
                'confirmado' => true, 'fallas_detectadas' => 'Sin señal'], 'POST', 'reportes/7/diagnosticos',
                ['version_actual' => $despues, 'confirmado' => true, 'reporte_instrumento_id' => 21, 'fallas_detectadas' => 'Sin señal']],
            [new ServicioTecnicoGenerarPdfReporteTool, ['reporte_id' => 101, 'instrumento_id' => 21, 'modo' => 'descargar'],
                'GET', 'detalle-reportes/101/instrumentos/21/pdf?modo=descargar', ['modo' => 'descargar']],
        ];
        $server = (new \ReflectionClass(BalinsaServer::class))->getDefaultProperties();
        foreach ($pasos as [$tool, $input, $method, $path, $payload]) {
            $this->assertContains($tool::class, $server['tools']);
            $this->assertFalse($tool->handle(new Request($input))->isError(), $tool->name());
            Http::assertSent(fn ($r) => $r->method() === $method && $r->url() === $base.$path
                && $r->hasHeader('Authorization', 'Bearer token-ficticio') && $r->data() === $payload);
        }
        Http::assertSentCount(count($pasos));
        $this->assertStringNotContainsString('trabajos_sugeridos', $server['instructions']);
        $this->assertStringContainsString('aunque ya exista un resultado', (new ServicioTecnicoRegistrarInformeTool)->toArray()['description']);
        $this->assertStringContainsString('encabezado de Certificaciones', (new ServicioTecnicoGenerarPdfReporteTool)->toArray()['description']);
    }

    public function test_referencias_se_envian_sin_confundir_pendiente_con_tarea(): void
    {
        Http::fake(['https://sistema.test/*' => Http::response(['registrado' => true])]);
        foreach ([new ServicioTecnicoRegistrarInformeTool, new ServicioTecnicoRegistrarResultadoTool, new ServicioTecnicoVerReporteTool] as $tool) {
            $r = $tool->handle(new Request(['pendiente_id' => 123, 'confirmado' => true, 'version_actual' => str_repeat('a', 64),
                'instrumento_tarea_id' => 2, 'fallas_detectadas' => 'Sin señal', 'trabajos_realizados' => 'Reparado']));
            $this->assertFalse($r->isError());
        }
        Http::assertSentCount(3);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/por-referencia/diagnosticos') && $r['pendiente_id'] === 123);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/por-referencia/resultados') && $r['pendiente_id'] === 123);
        Http::assertSent(fn ($r) => $r->method() === 'GET' && $r['pendiente_id'] === 123);
    }

    public function test_referencias_ambiguas_o_invalidas_no_hacen_http(): void
    {
        Http::fake();
        foreach ([[], ['tarea_id' => 1, 'pendiente_id' => 2], ['cliente' => ' '], ['numero_tarea' => -1]] as $ref) {
            $this->assertTrue((new ServicioTecnicoRegistrarInformeTool)->handle(new Request($ref))->isError());
        }
        Http::assertNothingSent();
    }

    public function test_fotos_y_enlace_envian_destino_y_no_persisten_bytes_en_auditoria(): void
    {
        Http::fake(['https://sistema.test/*' => Http::response(['guardado' => true])]);
        $data = ['tarea_id' => 1, 'reporte_instrumento_id' => 2, 'fase' => 'resultado', 'confirmado' => true, 'version_actual' => str_repeat('a', 64)];
        $fotos = [base64_encode('contenido-fotografico-privado')];
        $this->assertFalse((new ServicioTecnicoSubirEvidenciasTool)->handle(new Request($data + ['fotos' => $fotos]))->isError());
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/1/evidencias') && $r['fotos'] === $fotos && $r['fase'] === 'resultado');
        $this->assertStringNotContainsString($fotos[0], DB::table('agent_actions')->value('params'));
        $this->assertFalse((new ServicioTecnicoPrepararCargaEvidenciasTool)->handle(new Request($data))->isError());
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/1/evidencias/enlace'));
        $this->assertTrue((new ServicioTecnicoSubirEvidenciasTool)->handle(new Request($data + ['fotos' => array_fill(0, 4, $fotos[0])]))->isError());
        Http::assertSentCount(2);
    }

    public function test_nuevas_herramientas_registradas_y_limites_en_schema(): void
    {
        $tools = (new \ReflectionClass(\App\Mcp\Servers\BalinsaServer::class))->getDefaultProperties()['tools'];
        $this->assertContains(ServicioTecnicoSubirEvidenciasTool::class, $tools);
        $this->assertContains(ServicioTecnicoPrepararCargaEvidenciasTool::class, $tools);
        $s = (new ServicioTecnicoSubirEvidenciasTool)->toArray()['inputSchema'];
        $this->assertSame(3, $s['properties']['fotos']['maxItems']);
        $this->assertNotContains('tarea_id', (new ServicioTecnicoRegistrarInformeTool)->toArray()['inputSchema']['required']);
    }
}
