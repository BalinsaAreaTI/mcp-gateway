<?php

namespace Tests\Feature;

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
