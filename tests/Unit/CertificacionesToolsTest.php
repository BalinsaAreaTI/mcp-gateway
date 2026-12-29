<?php

namespace Tests\Unit;

use App\Mcp\Servers\BalinsaServer;
use App\Mcp\Tools\CertificacionesAgregarCatalogoTool;
use App\Mcp\Tools\CertificacionesCatalogosTool;
use App\Mcp\Tools\CertificacionesEditarSolicitudTool;
use App\Mcp\Tools\CertificacionesPrevalidarSolicitudTool;
use App\Mcp\Tools\CertificacionesRegistrarSolicitudTool;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use PHPUnit\Framework\TestCase;

class CertificacionesToolsTest extends TestCase
{
    public function test_todas_las_herramientas_estan_registradas_y_tienen_contrato_valido(): void
    {
        $registered = (new \ReflectionClass(BalinsaServer::class))->getDefaultProperties()['tools'];
        $files = glob(dirname(__DIR__, 2).'/app/Mcp/Tools/Certificaciones*Tool.php');
        $this->assertNotEmpty($files);
        $classes = array_map(fn ($file) => 'App\\Mcp\\Tools\\'.basename($file, '.php'), $files);
        $registroCertificaciones = array_filter($registered, fn ($class) => str_starts_with($class, 'App\\Mcp\\Tools\\Certificaciones'));
        $this->assertEqualsCanonicalizing($classes, $registroCertificaciones);
        $names = [];
        foreach ($files as $file) {
            $class = 'App\\Mcp\\Tools\\'.basename($file, '.php');
            $this->assertContains($class, $registered);
            $tool = new $class;
            $defaults = (new \ReflectionClass($tool))->getDefaultProperties();
            $this->assertMatchesRegularExpression('/^[a-zA-Z0-9_-]{1,64}$/', $defaults['name']);
            $this->assertNotContains($defaults['name'], $names);
            $names[] = $defaults['name'];
            foreach ($tool->schema(new JsonSchemaTypeFactory) as $field) {
                $this->assertIsArray($field->toArray());
            }
        }
    }

    public function test_instrucciones_de_presentacion_y_documento_de_solicitud(): void
    {
        $instructions = (new \ReflectionClass(BalinsaServer::class))->getDefaultProperties()['instructions'];
        foreach (['NO INDICA', 'Ubicación y Procedencia', 'PARALEPIPEDA', 'PARALELEPIPEDA', 'solicitud_certificacion'] as $texto) {
            $this->assertStringContainsString($texto, $instructions);
        }
    }

    public function test_prevalidar_filtra_identidad_y_no_envia_confirmacion_o_clave(): void
    {
        $tool = new class extends CertificacionesPrevalidarSolicitudTool
        {
            public array $sent = [];

            protected function enviar(Request $r, string $ruta, array $cuerpo, string $prefijo422 = 'No se pudo registrar: '): Response
            {
                $this->sent = [$ruta, $cuerpo];

                return Response::text('{}');
            }
        };
        $schema = $tool->schema(new JsonSchemaTypeFactory);
        $this->assertArrayNotHasKey('confirmado', $schema);
        $this->assertArrayNotHasKey('clave_operacion', $schema);
        $tool->handle(new Request(['cliente_id' => 1, 'user_id' => 999, 'confirmado' => true, 'clave_operacion' => 'no',
            'instrumentos' => [['instrumento' => 'Pesa', 'forma' => 'PARALEPIPEDA', 'id_certificado' => 999, 'series' => [['num_serie' => '01', 'user_id' => 999]]]]]));
        $this->assertSame('certificaciones/solicitudes/prevalidar', $tool->sent[0]);
        $data = $tool->sent[1];
        foreach (['user_id', 'confirmado', 'clave_operacion'] as $key) {
            $this->assertArrayNotHasKey($key, $data);
        }
        $this->assertSame(['instrumento' => 'Pesa', 'forma' => 'PARALELEPIPEDA', 'series' => [['num_serie' => '01']]], $data['instrumentos'][0]);
        $this->assertTrue($tool->handle(new Request(['instrumentos' => [['marca' => 'NO INDICA']]]))->isError());
        $this->assertSame($data, $tool->sent[1]);
    }

    public function test_edicion_admite_camionera_para_lote_nuevo(): void
    {
        $tool = new class extends CertificacionesEditarSolicitudTool {
            public array $sent = [];

            protected function enviar(Request $r, string $ruta, array $cuerpo, string $prefijo422 = 'No se pudo registrar: '): Response
            {
                $this->sent = [$ruta, $cuerpo];
                return Response::text('{}');
            }
        };
        $schema = $tool->schema(new JsonSchemaTypeFactory);
        $tipo = $schema['instrumentos']->toArray()['items']['properties']['tipoInstrumento'];
        $this->assertContains('Balanza camionera', $tipo['enum']);
        $this->assertArrayHasKey('plataforma', $schema['instrumentos']->toArray()['items']['properties']);
        $datos = ['version_actual' => 'v1', 'confirmado' => true, 'clave_operacion' => 'uuid',
            'instrumentos' => [['id_unidad' => 7, 'plataforma' => '3 x 18 m', 'procedencia' => 'Perú',
                'serie' => [['num_serie' => '01', 'identificacion' => 'A', 'ubicacion' => 'Patio']]]]];
        $tool->handle(new Request(['id' => 5] + $datos));
        $this->assertEquals(['certificaciones/solicitudes/5/edicion', $datos], $tool->sent);
        $tool->handle(new Request(['id' => 5, 'instrumentos' => [['id_unidad' => 8, 'forma' => 'PARALEPIPEDA']]] + $datos));
        $this->assertSame([['id_unidad' => 8, 'forma' => 'PARALELEPIPEDA']], $tool->sent[1]['instrumentos']);
        $datos['instrumentos'][0]['serie'][0]['ubicacion'] = ' NO INDICA ';
        $this->assertTrue($tool->handle(new Request(['id' => 5] + $datos))->isError());
        $this->assertSame(8, $tool->sent[1]['instrumentos'][0]['id_unidad']);
    }

    public function test_catalogos_no_exponen_capacidad_ni_division(): void
    {
        foreach ([new CertificacionesCatalogosTool, new CertificacionesAgregarCatalogoTool] as $tool) {
            $schema = $tool->schema(new JsonSchemaTypeFactory);
            $this->assertNotContains('escalas', $schema['catalogo']->toArray()['enum']);
            $this->assertNotContains('capacidad_escala', $schema['catalogo']->toArray()['enum']);
            $this->assertArrayNotHasKey('division', $schema);
            $this->assertContains(4, $schema['tipo']->toArray()['enum']);
        }
    }

    public function test_registro_conserva_confirmacion_false_y_todos_los_instrumentos(): void
    {
        $tool = new class extends CertificacionesRegistrarSolicitudTool
        {
            public array $sent = [];

            protected function enviar(Request $r, string $ruta, array $cuerpo, string $prefijo422 = 'No se pudo registrar: '): Response
            {
                $this->sent = [$ruta, $cuerpo];

                return Response::text('{}');
            }
        };
        $balanza = ['instrumento' => 'Balanza camionera', 'modelo' => 'Modelo no catalogado', 'cap_maxima' => '80 t', 'escalas' => '0,2 kg',
            'plataforma' => '3 x 18 m', 'procedencia' => 'Perú', 'series' => [['num_serie' => '01', 'identificacion' => 'A', 'ubicacion' => 'Patio']]];
        $tool->handle(new Request(['confirmado' => false, 'clave_operacion' => 'uuid', 'instrumentos' => [$balanza, ['instrumento' => 'Pesa', 'forma' => 'PARALELEPIPEDA', 'valor_nominal' => '0']]]));
        $this->assertSame('certificaciones/solicitudes', $tool->sent[0]);
        $this->assertFalse($tool->sent[1]['confirmado']);
        $this->assertCount(2, $tool->sent[1]['instrumentos']);
        $this->assertSame($balanza, $tool->sent[1]['instrumentos'][0]);
        $this->assertSame(['instrumento' => 'Pesa', 'forma' => 'PARALELEPIPEDA', 'valor_nominal' => '0'], $tool->sent[1]['instrumentos'][1]);
        $this->assertTrue($tool->handle(new Request(['instrumentos' => [['procedencia' => 'no indica']]]))->isError());
        $this->assertSame($balanza, $tool->sent[1]['instrumentos'][0]);
    }

    public function test_nuevos_filtros_y_series_llegan_al_endpoint_correcto(): void
    {
        $cases = [
            ['CertificacionesGenerarPdfSolicitudTool', 'certificaciones/solicitudes/7/pdf', ['modo' => 'ver']],
            ['CertificacionesGenerarPdfSolicitudTool', 'certificaciones/solicitudes/7/pdf', ['modo' => 'descargar']],
            ['CertificacionesBuscarSolicitudesTool', 'certificaciones/solicitudes', ['fecha_solicitud' => '2026-01-31', 'direccion' => 'Planta', 'documento' => '20123']],
            ['CertificacionesBuscarCertificadosTool', 'certificaciones/certificados', ['fecha_solicitud' => '2026-01-31', 'direccion' => 'Planta', 'buscar' => 'CV-17', 'cobertura' => 'Completos', 'origen' => 'cotizacion_venta']],
            ['CertificacionesBuscarPorVencerTool', 'certificaciones/por-vencer', ['cliente_id' => 1, 'direccion' => 'Planta', 'modo' => 'caducados']],
            ['CertificacionesBuscarClientesTool', 'certificaciones/clientes', ['buscar' => 'Cliente', 'pagina' => 2]],
            ['CertificacionesVerSeriesInstrumentoTool', 'certificaciones/solicitudes/7/instrumentos/8/series', ['pagina' => 2, 'limite' => 20]],
        ];
        foreach ($cases as [$class, $ruta, $params]) {
            $fqcn = 'App\\Mcp\\Tools\\'.$class;
            $proxy = 'CertProxy'.$class;
            if (! class_exists(__NAMESPACE__.'\\'.$proxy)) {
                eval('namespace Tests\\Unit; class '.$proxy.' extends \\'.$fqcn.' { public array $sent = []; protected function consultar(\\Laravel\\Mcp\\Request $r, string $ruta, array $query = []): \\Laravel\\Mcp\\Response { $this->sent = [$ruta, $query]; return \\Laravel\\Mcp\\Response::text("{}"); } }');
            }
            $proxy = __NAMESPACE__.'\\'.$proxy;
            $tool = new $proxy;
            $tool->handle(new Request($params + ['id' => 7, 'instrumento_id' => 8, 'user_id' => 999]));
            $this->assertSame($ruta, $tool->sent[0]);
            $this->assertArrayNotHasKey('user_id', $tool->sent[1]);
            foreach ($params as $k => $v) {
                $this->assertSame($v, $tool->sent[1][$k]);
            }
        }
    }
}
