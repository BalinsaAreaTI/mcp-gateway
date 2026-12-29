<?php

namespace Tests\Unit\Comunicaciones;

use App\Mcp\Tools\ComunicacionesImprimirDocumentoTool;
use App\Mcp\Tools\ComunicacionesPrepararCorreoMultipleTool;
use App\Mcp\Tools\ComunicacionesPrepararEnvioDocumentoTool;
use App\Mcp\Tools\ComunicacionesPrepararEnvioMultidocumentoTool;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Mcp\Request;
use Tests\TestCase;

class CertificacionDocumentosToolsTest extends TestCase
{
    public function test_esquemas_publican_tipos_y_limites_del_contrato(): void
    {
        $multiple = (new ComunicacionesPrepararCorreoMultipleTool)->toArray()['inputSchema']['properties'];
        $lote = (new ComunicacionesPrepararEnvioMultidocumentoTool)->toArray()['inputSchema']['properties'];
        $this->assertContains('hoja_salida', $lote['documentos']['items']['properties']['tipo']['enum']);
        $this->assertNotContains('hoja_salida', $multiple['tipo_documento']['enum']);
        foreach (['solicitud_certificacion', 'certificado_calibracion'] as $tipo) {
            $this->assertContains($tipo, $multiple['tipo_documento']['enum'] ?? []);
            $this->assertContains($tipo, $lote['documentos']['items']['properties']['tipo']['enum'] ?? []);
        }
        $this->assertSame(2, $lote['documentos']['minItems']);
        $this->assertSame(5, $lote['documentos']['maxItems']);
        $this->assertSame(24, $lote['clave_idempotencia']['minLength']);
        $this->assertSame(24, $multiple['clave_idempotencia']['minLength']);
    }

    public function test_modalidades_de_certificacion_remiten_solo_los_campos_del_endpoint(): void
    {
        config(['sistema.api_url' => 'https://sistema.example.test/api',
            'app.key' => 'base64:'.base64_encode(str_repeat('x', 32))]);
        DB::shouldReceive('table->insert')->withAnyArgs()->andReturn(true);
        $this->actingAs((new User)->forceFill(['remote_token' => 'TOKEN_DE_PRUEBA_NO_REAL']));
        $base = 'https://sistema.example.test/api/mcp/comunicaciones/';
        Http::preventStrayRequests();
        Http::fake([$base.'*' => Http::response(['estado' => 'prueba'])]);

        $certificado = ['tipo' => 'certificado_calibracion', 'referencia' => '41'];
        $solicitud = ['tipo' => 'solicitud_certificacion', 'referencia' => '57'];
        $texto = ['asunto' => 'PDF de certificación', 'mensaje' => 'Se adjunta el PDF solicitado.'];
        $clave = ['clave_idempotencia' => str_repeat('a', 24)];
        $listas = ['para' => ['externo@example.test'], 'cc' => ['cc@example.test'], 'cco' => ['cco@example.test']];
        $excepciones = ['externos_sin_registrar' => ['externo@example.test'],
            'justificaciones_externos' => [['correo' => 'externo@example.test', 'justificacion' => 'Excepción expresa']]];
        $impresion = ['imprimir_despues' => true, 'impresora' => 'principal'];
        $sinImpresion = ['imprimir_despues' => false, 'impresora' => 'principal'];
        $sinExcepciones = ['externos_sin_registrar' => [], 'justificaciones_externos' => []];
        $individual = $texto + ['destinatario' => 'interno@example.test', 'adjuntos' => [$certificado]];
        $multiple = $texto + $clave + ['referencia' => '57', 'tipo_documento' => 'solicitud_certificacion'];
        $multiCertificado = $texto + ['referencia' => '41', 'tipo_documento' => 'certificado_calibracion'];
        $lote = $texto + $clave + ['documentos' => [$certificado, $solicitud, ['tipo' => 'hoja_salida', 'referencia' => '3']], 'para' => ['interno@example.test']];
        $casos = [
            [new ComunicacionesPrepararEnvioDocumentoTool, 'envios/preparar', $individual, $individual],
            [new ComunicacionesPrepararCorreoMultipleTool, 'envios/preparar-multiple',
                $multiple + ['para' => ['interno@example.test']],
                $multiple + ['para' => ['interno@example.test'], 'cc' => [], 'cco' => []] + $sinExcepciones + $sinImpresion],
            [new ComunicacionesPrepararCorreoMultipleTool, 'envios/preparar-multiple',
                $multiple + $listas + $excepciones + $impresion, $multiple + $listas + $excepciones + $impresion],
            [new ComunicacionesPrepararCorreoMultipleTool, 'envios/preparar-multiple',
                $multiCertificado + $listas + $impresion, $multiCertificado + $listas + $sinExcepciones + $impresion],
            [new ComunicacionesPrepararEnvioMultidocumentoTool, 'envios/preparar-multidocumento',
                $lote, $lote + ['cc' => [], 'cco' => [], 'registrar_solicitud' => false] + $sinExcepciones + $sinImpresion],
            [new ComunicacionesPrepararEnvioMultidocumentoTool, 'envios/preparar-multidocumento',
                $lote + ['registrar_solicitud' => true] + $impresion,
                $lote + ['cc' => [], 'cco' => [], 'registrar_solicitud' => true] + $sinExcepciones + $impresion],
            [new ComunicacionesImprimirDocumentoTool, 'impresiones', $solicitud, $solicitud],
            [new ComunicacionesImprimirDocumentoTool, 'impresiones', $certificado, $certificado],
        ];

        foreach ($casos as [$tool, $path, $input, $expected]) {
            $result = $tool->handle(new Request($input + ['de' => 'falso@example.test', 'correo_impresora' => 'falso@example.test']));
            $this->assertFalse($result->isError());
            [$request] = Http::recorded()->last();
            $this->assertSame($base.$path, $request->url());
            $this->assertSame('POST', $request->method());
            $this->assertEquals($expected, $request->data());
        }
        Http::assertSentCount(count($casos));
    }
}
