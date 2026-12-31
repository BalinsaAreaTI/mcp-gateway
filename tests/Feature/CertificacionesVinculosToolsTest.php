<?php

namespace Tests\Feature;

use App\Mcp\Tools\CertificacionesListarCotizacionesVinculablesTool;
use App\Mcp\Tools\CertificacionesGmi3cConsultarTool;
use App\Mcp\Tools\CertificacionesListarHojasVinculablesTool;
use App\Mcp\Tools\CertificacionesPrevisualizarVinculoCotizacionTool;
use App\Mcp\Tools\CertificacionesPrevisualizarVinculoHojaTool;
use App\Mcp\Tools\CertificacionesVincularCotizacionTool;
use App\Mcp\Tools\CertificacionesVincularHojaTool;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Mcp\Request;
use Tests\TestCase;

class CertificacionesVinculosToolsTest extends TestCase
{
    private const BASE = 'https://vinculos.test/api/mcp/certificaciones/solicitudes/7/';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'sistema.api_url' => 'https://vinculos.test/api',
            'app.key' => 'base64:'.base64_encode(str_repeat('x', 32)),
            'database.default' => 'vinculos_testing',
            'database.connections.vinculos_testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'logging.default' => 'null', 'mail.default' => 'array',
        ]);
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        DB::statement('CREATE TABLE agent_actions (user_id INTEGER, remote_user_id INTEGER, tool TEXT, metodo TEXT, ruta TEXT, params TEXT, estado TEXT, http_status INTEGER, detalle TEXT, duracion_ms INTEGER, user_agent TEXT, created_at TEXT)');
        $this->actingAs(new User(['remote_token' => 'token-de-prueba', 'remote_user_id' => 9]));
        Http::preventStrayRequests();
    }

    public function test_listas_previas_y_confirmaciones_usan_solo_el_contrato_de_vinculo(): void
    {
        Http::fake([self::BASE.'*' => Http::response(['success' => true])]);
        $cotizacion = ['cotizacion_id' => 2, 'modo' => 'individual', 'version' => str_repeat('a', 64),
            'version_cotizacion' => str_repeat('b', 64), 'version_conciliacion' => str_repeat('c', 64), 'confirmado' => true];
        $hoja = ['hoja' => 4, 'version' => str_repeat('d', 64),
            'pares' => [['instrumento_tarea_id' => 40, 'id_instrumento_unidad' => 10]], 'confirmado' => true];

        foreach ([
            [new CertificacionesListarCotizacionesVinculablesTool, ['buscar' => 'CTZ-2'], 'GET', 'cotizaciones?buscar=CTZ-2', ['buscar' => 'CTZ-2']],
            [new CertificacionesPrevisualizarVinculoCotizacionTool, $cotizacion, 'GET', 'cotizaciones/2?modo=individual', ['modo' => 'individual']],
            [new CertificacionesVincularCotizacionTool, $cotizacion, 'POST', 'cotizaciones', $cotizacion],
            [new CertificacionesListarHojasVinculablesTool, $hoja, 'GET', 'vinculo-tecnico?hoja=4', ['hoja' => '4']],
            [new CertificacionesPrevisualizarVinculoHojaTool, $hoja, 'GET', 'vinculo-tecnico/4', []],
            [new CertificacionesVincularHojaTool, $hoja, 'POST', 'vinculo-tecnico', $hoja],
        ] as [$tool, $input, $method, $path, $payload]) {
            $result = $tool->handle(new Request($input + ['id' => 7, 'usuario_id' => 888, 'copiar_caracteristicas' => true, 'retrospectiva' => true]));
            $this->assertFalse($result->isError());
            [$sent] = Http::recorded()->last();
            $this->assertSame(self::BASE.$path, $sent->url());
            $this->assertSame($method, $sent->method());
            $this->assertTrue($sent->hasHeader('Authorization', 'Bearer token-de-prueba'));
            if ($method === 'GET') {
                parse_str(parse_url($sent->url(), PHP_URL_QUERY) ?? '', $query);
                $this->assertSame($payload, $query);
            } else {
                $this->assertSame($payload, $sent->data());
            }
        }
        Http::assertSentCount(6);
        $this->assertDatabaseCount('agent_actions', 6);
    }

    public function test_confirmacion_false_modo_historico_e_id_no_entero_no_hacen_http(): void
    {
        Http::fake();
        $this->assertTrue((new CertificacionesVincularHojaTool)->handle(new Request(['id' => 7, 'hoja' => 4, 'confirmado' => false]))->isError());
        $this->assertTrue((new CertificacionesVincularCotizacionTool)->handle(new Request(['id' => 7, 'cotizacion_id' => 2, 'modo' => 'cabecera', 'confirmado' => 'true']))->isError());
        $this->assertTrue((new CertificacionesPrevisualizarVinculoCotizacionTool)->handle(new Request(['id' => 7, 'cotizacion_id' => 2, 'modo' => 'historico']))->isError());
        $this->assertTrue((new CertificacionesPrevisualizarVinculoHojaTool)->handle(new Request(['id' => 7, 'hoja' => '4/retrospectiva']))->isError());
        Http::assertNothingSent();
    }

    public function test_gmi3c_solo_reenvia_lectura_y_distingue_denegacion_del_backend(): void
    {
        $url = 'https://vinculos.test/api/mcp/certificaciones/gmi3c/consultar';
        Http::fake([$url.'*' => Http::sequence()->push(['ok' => true, 'estado' => 'BLOQUEADA',
            'autorizado_consultar_tw' => false])->push(['message' => 'Permiso denegado'], 403)]);
        $scope = ['cuenta' => 'gmi3e@example.invalid', 'id' => '8caeac69-49de-42cb-99b7-87d66efcaf63'];
        $request = new Request($scope + ['usuario_id' => 999, 'autorizado_consultar_tw' => true]);
        $tool = new CertificacionesGmi3cConsultarTool;
        $this->assertFalse($tool->handle($request)->isError());
        $this->assertTrue($tool->handle($request)->isError());
        Http::assertSentCount(2);
        foreach (Http::recorded() as [$sent]) {
            $this->assertSame('GET', $sent->method());
            $this->assertSame($url, explode('?', $sent->url(), 2)[0]);
            parse_str(parse_url($sent->url(), PHP_URL_QUERY) ?? '', $query);
            $this->assertSame($scope, $query);
            $this->assertTrue($sent->hasHeader('Authorization', 'Bearer token-de-prueba'));
        }
        $this->assertDatabaseCount('agent_actions', 2);
    }
}
