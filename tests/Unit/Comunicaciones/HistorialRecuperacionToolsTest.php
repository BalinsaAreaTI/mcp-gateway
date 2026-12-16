<?php

namespace Tests\Unit\Comunicaciones;

use App\Mcp\Tools\ComunicacionesConsultarEstadoEnvioTool;
use App\Mcp\Tools\ComunicacionesHistorialEnviosTool;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Mcp\Request;
use Tests\TestCase;

final class HistorialRecuperacionToolsTest extends TestCase
{
    public function test_reutiliza_tools_y_envia_solo_los_datos_del_contrato(): void
    {
        config(['sistema.api_url' => 'https://sistema.example.test/api',
            'app.key' => 'base64:'.base64_encode(str_repeat('x', 32))]);
        DB::shouldReceive('table->insert')->withAnyArgs()->andReturn(true);
        $this->actingAs((new User)->forceFill(['remote_token' => 'TOKEN_DE_PRUEBA_NO_REAL']));
        $base = 'https://sistema.example.test/api/mcp/comunicaciones/';
        Http::preventStrayRequests();
        Http::fake([$base.'*' => static fn ($req) => Http::response((self::datos($req)['referencia'] ?? null) === '41'
            ? ['documento' => ['tipo' => 'cotizacion_venta', 'referencia' => '41'], 'envios' => [], 'siguiente' => null]
            : ['envios' => [['para' => 'privado@example.test']]])]);

        $historial = new ComunicacionesHistorialEnviosTool;
        $estado = new ComunicacionesConsultarEstadoEnvioTool;
        $this->assertArrayHasKey('referencia', $historial->toArray()['inputSchema']['properties']);
        $this->assertArrayHasKey('documentos', $estado->toArray()['inputSchema']['properties']);
        $filtro = ['tipo_documento' => 'cotizacion_venta', 'referencia' => '41', 'antes_de' => 19];
        $intento = ['clave_idempotencia' => str_repeat('a', 24), 'documentos' => [
            ['tipo' => 'cotizacion_venta', 'referencia' => '41'], ['tipo' => 'cotizacion_servicio', 'referencia' => '57'],
        ]];
        foreach ([
            [$historial, ['pagina' => 2], 'GET', 'envios'],
            [$historial, $filtro, 'GET', 'envios'],
            [$estado, ['solicitud_id' => 8], 'GET', 'envios/8'],
            [$estado, $intento, 'POST', 'envios/recuperar-multidocumento'],
        ] as [$tool, $input, $method, $path]) {
            $this->assertFalse($tool->handle(new Request($input + ['user_id' => 99, 'registrar_solicitud' => true]))->isError());
            [$request] = Http::recorded()->last();
            $this->assertSame($method, $request->method());
            $this->assertSame($base.$path, explode('?', $request->url(), 2)[0]);
            $this->assertEquals($path === 'envios/8' ? [] : $input, self::datos($request));
        }
        foreach ([[], ['solicitud_id' => 8] + $intento, ['documentos' => $intento['documentos']],
            ['clave_idempotencia' => '', 'documentos' => $intento['documentos']]] as $invalid) {
            $this->assertTrue($estado->handle(new Request($invalid))->isError());
        }
        $error = $historial->handle(new Request(['referencia' => '49'] + $filtro));
        $this->assertTrue($error->isError());
        $this->assertStringNotContainsString('privado@example.test', (string) $error->content());
        Http::assertSentCount(5);
    }

    private static function datos(\Illuminate\Http\Client\Request $request): array
    {
        if ($request->method() !== 'GET') return $request->data();
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return $query;
    }
}