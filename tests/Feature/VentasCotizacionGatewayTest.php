<?php

namespace Tests\Feature;

use App\Mcp\Servers\BalinsaServer;
use App\Mcp\Tools as Tools;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tool;
use Tests\TestCase;

class VentasCotizacionGatewayTest extends TestCase
{
    private const BASE = 'https://cotizaciones.test/api/mcp/ventas/cotizaciones/';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'sistema.api_url' => 'https://cotizaciones.test/api',
            'app.key' => 'base64:'.base64_encode(str_repeat('x', 32)),
            'database.default' => 'cotizaciones_testing',
            'database.connections.cotizaciones_testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]);
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        DB::statement('CREATE TABLE agent_actions (user_id INTEGER, remote_user_id INTEGER, tool TEXT, metodo TEXT, ruta TEXT, params TEXT, estado TEXT, http_status INTEGER, detalle TEXT, duracion_ms INTEGER, user_agent TEXT, created_at TEXT)');
        $this->actingAs(new User(['remote_token' => 'token-de-prueba', 'remote_user_id' => 9]));
        Http::preventStrayRequests();
    }

    public function test_pendiente_desde_numero_sin_conocer_el_cliente(): void
    {
        $tool = new Tools\VentasCotizacionParaPendienteTool;
        $schema = $tool->toArray()['inputSchema'];
        $this->assertNotContains('cliente_id', $schema['required']);
        $this->assertSame('integer', $schema['properties']['pagina']['type']);
        Http::fake(['*/ventas/pendientes/cotizacion*' => Http::response(['instrumentos' => []])]);
        $query = ['numero' => '000125', 'tipo_servicio' => 'Servicio', 'pagina' => 2];
        $this->assertFalse($tool->handle(new Request($query))->isError());
        [$sent] = Http::recorded()->last();
        $this->assertSame('GET', $sent->method());
        parse_str(parse_url($sent->url(), PHP_URL_QUERY), $params);
        $this->assertEquals($query, $params);
    }

    public function test_pendiente_manual_exige_confirmacion_local_y_admite_datos_libres(): void
    {
        Http::fake(['*/ventas/pendientes' => Http::response(['id' => 5])]);
        $tool = new Tools\VentasRegistrarPendienteTool;
        $fila = ['tipo_instrumento' => 'Pesas patrón', 'tipos_servicio' => ['Garantía'], 'tipo' => 'INDIRECTO',
            'forma' => 'Anular', 'marca' => str_repeat('M', 255), 'serie' => str_repeat('S', 255),
            'codigo_int' => str_repeat('C', 255), 'capacidad_rango' => '0', 'sin_programacion' => true];
        $datos = ['cliente_id' => 7, 'instrumentos' => [$fila]];
        foreach ([[], ['confirmar' => false], ['confirmar' => 1], ['confirmar' => 'true']] as $opcion) {
            $this->assertTrue($tool->handle(new Request($datos + $opcion))->isError());
        }
        Http::assertNothingSent();
        $schema = $tool->toArray()['inputSchema'];
        $this->assertContains('confirmar', $schema['required']);
        $this->assertSame('boolean', $schema['properties']['confirmar']['type']);
        $this->assertNotContains('link_maps', $schema['required']);
        $campos = $schema['properties']['instrumentos']['items']['properties'];
        $this->assertArrayNotHasKey('forma', $campos);
        $this->assertStringContainsString('Forma', $campos['modelo']['description']);
        $this->assertFalse($tool->handle(new Request($datos + ['confirmar' => true, 'link_maps' => '']))->isError());
        unset($datos['instrumentos'][0]['forma']);
        $datos['instrumentos'][0]['modelo'] = 'Anular';
        $this->assertEquals($datos, Http::recorded()->last()[0]->data());
    }

    public function test_pendiente_permite_borrar_maps_sin_tocar_otros_datos(): void
    {
        Http::fake(['*/ventas/pendientes/5/datos' => Http::response(['id' => 5])]);
        $tool = new Tools\VentasEditarPendienteTool;
        $this->assertFalse($tool->handle(new Request(['id' => 5, 'link_maps' => '(borrar)']))->isError());
        $this->assertSame(['link_maps' => '(borrar)'], Http::recorded()->last()[0]->data());
    }

    public function test_pendiente_conserva_origen_por_unidad_y_programacion_explicita(): void
    {
        Http::fake(['*/ventas/pendientes' => Http::response(['id' => 5])]);
        $base = ['tipo_instrumento' => 'Balanza', 'tipos_servicio' => ['Calibración'],
            'marca' => 'A', 'modelo' => 'B', 'capacidad_rango' => '10 kg'];
        $payload = ['cliente_id' => 7, 'lugar' => 'Trujillo', 'lugar_ejecucion' => 'Av. A',
            'link_maps' => 'https://maps.google.com/?q=Trujillo', 'nombre_contacto' => 'Ana',
            'n_cotizacion' => '000125', 'instrumentos' => [
                $base + ['unidades' => [['id_instrumento_cotizacion' => 11], ['id_instrumento_cotizacion' => 12]]],
                $base + ['tipo' => 'INDIRECTO', 'fecha_calibracion' => '2030-01-01', 'hora_servicio' => '10:00'],
            ]];
        $tool = new Tools\VentasRegistrarPendienteTool;
        $this->assertFalse($tool->handle(new Request($payload + ['confirmar' => true]))->isError());
        [$sent] = Http::recorded()->last();
        $this->assertSame('POST', $sent->method());
        $payload['instrumentos'][0] += ['tipo' => 'DIRECTO', 'sin_programacion' => true];
        $this->assertEquals($payload, $sent->data());
    }

    public function test_pendiente_edita_y_agrega_datos_individuales(): void
    {
        Http::fake(['*/ventas/pendientes/5/instrumentos' => Http::response(['id' => 5])]);
        $tool = new Tools\VentasEditarInstrumentosPendienteTool;
        $unidad = ['serie' => '01', 'codigo_int' => 'C-01'];
        $datos = ['modificar' => [['instrumento_id' => 7, 'puntos_calibracion' => '0'], ['instrumento_id' => 8, 'forma' => '(borrar)']],
            'agregar' => [['tipo_instrumento' => 'Balanza', 'tipos_servicio' => ['Calibración'], 'marca' => 'A', 'modelo' => 'B',
                'capacidad_rango' => '10 kg', 'clase_tipo_metrologico' => '40 x 40 cm', 'unidades' => [$unidad]],
                ['tipo_instrumento' => 'Pesas patrón', 'tipos_servicio' => ['Garantía'], 'forma' => 'Anular']]];
        $this->assertFalse($tool->handle(new Request(['id' => 5] + $datos))->isError());
        unset($datos['modificar'][1]['forma'], $datos['agregar'][1]['forma']);
        $datos['modificar'][1]['modelo'] = '(borrar)';
        $datos['agregar'][1]['modelo'] = 'Anular';
        $this->assertEquals($datos, Http::recorded()->last()[0]->data());
    }

    public function test_aceptacion_informa_pendiente_sin_otro_post(): void
    {
        $instructions = (new \ReflectionClass(BalinsaServer::class))->getDefaultProperties()['instructions'];
        foreach (['Con o sin cotización', 'una sola revisión', 'Maps es opcional', 'confirmar=true', 'crea o reutiliza', 'Ningún instrumento', 'confirmar_certificados=true'] as $texto) {
            $this->assertStringContainsString($texto, $instructions);
        }
        $respuesta = ['pendiente' => ['id' => 8, 'creado' => false]];
        Http::fake([self::BASE.'*' => Http::response($respuesta)]);
        foreach ([
            [new Tools\VentasCambiarEstadoCotizacionServicioTool, 'servicio', ['version' => str_repeat('a', 64)]],
            [new Tools\VentasCambiarEstadoCotizacionVentaTool, 'venta', ['version_certificados' => str_repeat('a', 64)]],
        ] as [$tool, $tipo, $extra]) {
            $datos = ['estado' => 'Aceptado'] + $extra;
            $this->assertTrue($tool->handle(new Request(['id' => 9] + $datos))->isError());
            $result = $tool->handle(new Request(['id' => 9, 'confirmar_certificados' => true] + $datos));
            $this->assertSame($respuesta, json_decode($result->content()->toArray()['text'], true));
            $this->assertLastRequest('POST', $tipo.'/9/estado', $datos);
        }
        Http::assertSentCount(2);
    }

    public function test_combined_edits_keep_web_field_names_and_response_keys(): void
    {
        $response = ['actualizado' => true, 'pendiente' => ['id' => 5, 'creado' => false], 'presolicitud' => ['estadoSolicitud' => 'Guardada']];
        Http::fake([self::BASE.'*' => Http::response($response)]);
        $version = str_repeat('a', 64);
        $product = ['id' => 4, 'conCertificado' => false, 'importe' => 0, 'moneda' => 's/', 'cantidad' => 2,
            'marca' => null, 'modelo' => 'BX', 'especificaciones' => '', 'capacidades' => '30 kg', 'medidas' => null];
        $instrument = ['id' => 7, 'precio_unitario' => 29.25, 'conCertificado' => true, 'codigo_int' => 'INT-1', 'plataforma' => null, 'puntos_calibracion' => '0, 25, 100 °C'];

        foreach ([
            [new Tools\VentasEditarProductosCotizacionVentaTool, 'venta/9/productos', 'version_certificados', 'productos', $product],
            [new Tools\VentasEditarInstrumentosCotizacionServicioTool, 'servicio/9/instrumentos', 'version', 'instrumentos', $instrument],
        ] as [$tool, $path, $versionKey, $rows, $row]) {
            $payload = [
                $versionKey => $version, 'aceptar' => $rows === 'instrumentos',
                $rows => [$row + ['precio' => 99, 'producto_id' => 50, 'trabajos' => 'no editar aquí']],
            ];
            $this->assertTrue($tool->handle(new Request(['id' => 9, 'aceptar' => true] + $payload))->isError());
            $result = $tool->handle(new Request(['id' => 9, 'total' => 1, 'confirmar_certificados' => $payload['aceptar']] + $payload));
            $this->assertFalse($result->isError());
            $this->assertSame($response, json_decode($result->content()->toArray()['text'], true));
            $payload[$rows] = [$row];
            $this->assertLastRequest('POST', $path, $payload);
        }
        $schema = (new Tools\VentasEditarProductosCotizacionVentaTool)->toArray()['inputSchema'];
        $this->assertContains('productos', $schema['required']);
        $rowSchema = $schema['properties']['productos']['items'];
        $this->assertContains('marca', $rowSchema['required']);
        $this->assertContains('null', $rowSchema['properties']['marca']['type']);
        Http::assertSentCount(2);
    }

    public function test_terms_keep_explicit_nulls_and_optional_service_versions(): void
    {
        Http::fake([self::BASE.'*' => Http::response(['actualizado' => true])]);
        $tool = new Tools\VentasEditarCondicionesComercialesCotizacionVentaTool;
        $terms = ['validez_cot' => '7 días', 'forma_pago' => 'Al contado', 'dias_entrega' => '5 días'];
        foreach ([[], ['tipoCambio' => null, 'observacion_extra' => null], ['observacion_extra' => '', 'tipoCambio' => 3.7]] as $optional) {
            $tool->handle(new Request(['id' => 9, 'total' => 1] + $terms + $optional));
            $this->assertLastRequest('POST', 'venta/9/condiciones-comerciales', $terms + $optional);
        }

        foreach ([
            [new Tools\VentasEditarTrabajosCotizacionServicioTool, 'trabajos', ['instrumentos' => [['id' => 7, 'trabajos' => 'Calibrar']]]],
            [new Tools\VentasEditarCondicionesCotizacionServicioTool, 'condiciones', ['condiciones' => []]],
            [new Tools\VentasEditarCondicionesComercialesCotizacionServicioTool, 'condiciones-comerciales',
                ['validez' => '7 días', 'forma_pago' => 'Al contado', 'plazo_entrega' => '5 días', 'garantia' => '1 mes']],
        ] as [$tool, $path, $payload]) {
            foreach ([[], ['version' => str_repeat('b', 64)], ['version' => null]] as $optional) {
                $tool->handle(new Request(['id' => 9, 'total' => 1] + $payload + $optional));
                $this->assertLastRequest('POST', 'servicio/9/'.$path, $payload + $optional);
            }
        }
        Http::assertSentCount(12);
    }

    public function test_registration_and_draft_share_quotation_fields_but_never_a_write_route(): void
    {
        $link = ['borrador' => true, 'url' => 'https://cotizaciones.test/firma', 'vence_en_minutos' => 5, 'requiere_sesion' => true];
        Http::fake([
            self::BASE.'venta/borrador-pdf' => Http::response($link + ['tipo' => 'venta']),
            self::BASE.'servicio*/borrador-pdf' => Http::response($link + ['tipo' => 'servicio']),
            self::BASE.'*' => Http::response(['id' => 91]),
        ]);
        $cases = $this->registrationCases();
        $registered = (new \ReflectionClass(BalinsaServer::class))->getDefaultProperties()['tools'];
        foreach ($cases as [$tool, $path, $rowKey, $payload]) {
            $this->assertContains($tool::class, $registered);
            $schema = $tool->toArray()['inputSchema'];
            $this->assertSame('boolean', $schema['properties']['solo_previsualizar']['type']);
            if ($rowKey === 'instrumentos') {
                $this->assertNotContains('plantilla_id', $schema['required']);
                $this->assertSame('integer', $schema['properties'][$rowKey]['items']['properties']['plantilla_id']['type']);
            }
            $arguments = $payload + ['horizontal' => false];
            $arguments[$rowKey][0]['campo_interno'] = 100;
            $this->assertFalse($tool->handle(new Request($arguments + ['solo_previsualizar' => false]))->isError());
            $this->assertLastRequest('POST', $path, $payload);
            $result = $tool->handle(new Request($arguments + ['solo_previsualizar' => true]));
            $this->assertFalse($result->isError());
            $this->assertSame($link + ['tipo' => $path === 'venta' ? 'venta' : 'servicio'], json_decode($result->content()->toArray()['text'], true));
            $this->assertLastRequest('POST', $path.'/borrador-pdf', $payload + ($path === 'venta' ? ['horizontal' => false] : []));
        }
        Http::assertSentCount(6);
    }

    public function test_draft_failure_does_not_fall_back_to_registration(): void
    {
        Http::fake([self::BASE.'*/borrador-pdf' => Http::response(['message' => 'No disponible'], 404)]);
        foreach ($this->registrationCases() as [$tool, $path, , $payload]) {
            $this->assertTrue($tool->handle(new Request($payload + ['solo_previsualizar' => 'true']))->isError());
            $this->assertTrue($tool->handle(new Request($payload + ['solo_previsualizar' => true]))->isError());
            $this->assertLastRequest('POST', $path.'/borrador-pdf', $payload);
        }
        Http::assertSentCount(3);
    }

    public function test_thermometer_calibration_points_are_optional_flat_strings(): void
    {
        Http::fake([self::BASE.'*' => Http::response(['actualizado' => true])]);
        foreach ([
            new Tools\VentasRegistrarCotizacionServicioTool,
            new Tools\VentasRegistrarCotizacionServicioDesdeInformeTool,
            new Tools\VentasEditarInstrumentosCotizacionServicioTool,
            new Tools\VentasEditarCaracteristicasCotizacionServicioTool,
        ] as $tool) {
            $row = $tool->toArray()['inputSchema']['properties']['instrumentos']['items'];
            $points = $row['properties']['puntos_calibracion'];
            $this->assertSame('string', $points['type']);
            $this->assertSame(255, $points['maxLength']);
            $this->assertNotContains('puntos_calibracion', $row['required']);
        }

        $body = ['solo_certificado' => false, 'instrumentos' => [
            ['id' => 7, 'marca' => 'A', 'modelo' => 'T1', 'puntos_calibracion' => ''],
            ['id' => 8, 'marca' => 'B', 'modelo' => 'T2'],
        ]];
        (new Tools\VentasEditarCaracteristicasCotizacionServicioTool)->handle(new Request(['id' => 9] + $body));
        $this->assertLastRequest('POST', 'servicio/9/caracteristicas', $body);
    }

    public function test_explicit_service_modes_are_forwarded_for_draft_and_registration(): void
    {
        Http::fake([self::BASE.'*' => Http::response(['id' => 91])]);
        foreach (array_slice($this->registrationCases(), 1) as [$tool, $path, $rowKey, $payload]) {
            $rowSchema = $tool->toArray()['inputSchema']['properties'][$rowKey]['items'];
            $this->assertSame(['plantilla', 'personalizado'], $rowSchema['properties']['modo_servicio']['enum']);
            $this->assertNotContains('modo_servicio', $rowSchema['required']);
            $fila = ['precio' => 50, 'conCertificado' => false];
            $directa = $path === 'servicio';
            $payload += ['moneda' => 'Soles', 'forma_pago' => 'Al contado'];
            unset($payload['plantilla_id']);
            $payload[$rowKey] = [
                $fila + ($directa ? ['tipo' => 'Termómetro', 'capacidad_rango' => '0 a 100 °C'] : ['id' => 7]) + ['puntos_calibracion' => '0, 25, 100 °C', 'modo_servicio' => 'personalizado', 'titulo_servicio' => 'Servicio especial', 'trabajos' => 'Cambiar sensor'],
                $fila + ($directa ? ['tipo' => 'Pesa'] : ['id' => 8]) + ['modo_servicio' => 'plantilla', 'plantilla_id' => 9, 'trabajos' => ''],
                $fila + ($directa ? ['tipo' => 'Pesa'] : ['id' => 10]) + ['modo_servicio' => 'plantilla', 'plantilla_id' => 9],
            ];
            $this->assertFalse($tool->handle(new Request($payload + ['solo_previsualizar' => true]))->isError());
            $this->assertLastRequest('POST', $path.'/borrador-pdf', $payload);
            $payload['plantilla_id'] = 6;
            $payload[$rowKey][2]['trabajos'] = 'Texto final revisado';
            $this->assertFalse($tool->handle(new Request($payload))->isError());
            $this->assertLastRequest('POST', $path, $payload);
        }
        Http::assertSentCount(4);
    }

    public function test_service_template_catalog_forwards_filters_and_returns_pagination(): void
    {
        $tool = new Tools\VentasPlantillasServicioTool;
        $response = ['data' => [['id' => 8, 'instrumento' => '1', 'tipo' => 'Balanza', 'nombre' => 'Revisión', 'descripcion' => '', 'tareas' => ['Revisar'], 'activa' => false]], 'pagina' => 2, 'hay_mas' => false];
        Http::fake([self::BASE.'plantillas*' => Http::response($response)]);
        $tool->handle(new Request);
        $this->assertLastRequest('GET', 'plantillas', []);
        $filters = ['id' => 8, 'nombre' => 'Revisión', 'instrumento' => '0', 'estado' => 'inactivas', 'pagina' => 2];
        $result = $tool->handle(new Request($filters + ['campo_interno' => 100]));
        $this->assertFalse($result->isError());
        $this->assertSame($response, json_decode($result->content()->toArray()['text'], true));
        $this->assertLastRequest('GET', 'plantillas', array_map('strval', $filters));
        $schema = $tool->toArray()['inputSchema']['properties'];
        $this->assertSame(['activas', 'inactivas', 'todas'], $schema['estado']['enum']);
        $this->assertSame('string', $schema['instrumento']['type']);
    }

    public function test_mcp_publishes_template_tools_and_preserves_empty_strings_on_the_wire(): void
    {
        $this->actingAs(auth()->user(), 'api');
        $headers = ['Accept' => 'application/json, text/event-stream'];
        $rpc = ['jsonrpc' => '2.0', 'id' => 1];
        $names = [];
        $params = ['per_page' => 100];
        do {
            $page = $this->postJson('/mcp', $rpc + ['method' => 'tools/list', 'params' => $params], $headers)->assertOk()->json('result');
            array_push($names, ...array_column($page['tools'], 'name'));
            $params['cursor'] = $page['nextCursor'] ?? null;
        } while ($params['cursor'] !== null);
        foreach (['ventas_cotizacion_para_pendiente', 'ventas_datos_cliente_pendiente', 'ventas_registrar_contacto_cliente', 'ventas_registrar_pendiente'] as $name) {
            $this->assertContains($name, $names);
        }
        $this->assertSame([
            'ventas_plantillas_servicio',
            'ventas_crear_plantilla_servicio',
            'ventas_editar_plantilla_servicio',
            'ventas_cambiar_estado_plantilla_servicio',
        ], array_values(array_filter($names, fn ($name) => str_contains($name, 'plantilla') && str_starts_with($name, 'ventas_'))));

        Http::fake([self::BASE.'plantillas/8' => Http::response(['id' => 8, 'activa' => true])]);
        $body = ['instrumento' => '1', 'nombre' => 'Revisión', 'tareas' => '', 'descripcion' => ''];
        $this->postJson('/mcp', $rpc + ['method' => 'tools/call', 'params' => [
            'name' => 'ventas_editar_plantilla_servicio', 'arguments' => $body + ['id' => 8, 'confirmado' => true],
        ]], $headers)->assertOk()->assertJsonPath('result.content.0.text', '{"id":8,"activa":true}');
        $this->assertLastRequest('POST', 'plantillas/8', $body);
    }

    public function test_service_template_writes_require_confirmation_and_keep_explicit_clears(): void
    {
        $registered = (new \ReflectionClass(BalinsaServer::class))->getDefaultProperties()['tools'];
        $metadata = ['instrumento' => '1', 'nombre' => 'Revisión'];
        $withState = fn (bool $activa) => ['id' => 8, 'activa' => $activa];
        Http::fake([
            self::BASE.'plantillas/8/estado' => Http::sequence()->push($withState(false))->push($withState(true)),
            self::BASE.'plantillas/8' => Http::response($withState(true)),
            self::BASE.'plantillas' => Http::response($withState(true), 201),
        ]);
        foreach ([
            [new Tools\VentasCrearPlantillaServicioTool, 'ventas_crear_plantilla_servicio', 'plantillas', ['descripcion' => 'No enviar'], $metadata + ['tareas' => "Revisión\nCalibración"], true],
            [new Tools\VentasEditarPlantillaServicioTool, 'ventas_editar_plantilla_servicio', 'plantillas/8', ['id' => 8, 'activa' => false], $metadata + ['tareas' => '', 'descripcion' => ''], true],
            [new Tools\VentasEditarPlantillaServicioTool, 'ventas_editar_plantilla_servicio', 'plantillas/8', ['id' => 8], $metadata, true],
            [new Tools\VentasCambiarEstadoPlantillaServicioTool, 'ventas_cambiar_estado_plantilla_servicio', 'plantillas/8/estado', ['id' => 8] + $metadata, ['activa' => false], false],
            [new Tools\VentasCambiarEstadoPlantillaServicioTool, 'ventas_cambiar_estado_plantilla_servicio', 'plantillas/8/estado', ['id' => 8], ['activa' => true], true],
        ] as [$tool, $name, $path, $extra, $body, $activa]) {
            $this->assertContains($tool::class, $registered);
            $this->assertSame($name, $tool->toArray()['name']);
            $this->assertTrue($tool->handle(new Request($extra + $body))->isError());
            $result = $tool->handle(new Request($extra + $body + ['confirmado' => true]));
            $this->assertFalse($result->isError());
            $this->assertSame($withState($activa), json_decode($result->content()->toArray()['text'], true));
            $this->assertLastRequest('POST', $path, $body);
        }
        $state = new Tools\VentasCambiarEstadoPlantillaServicioTool;
        $this->assertTrue($state->handle(new Request(['id' => 8, 'activa' => 'false', 'confirmado' => true]))->isError());
        $this->assertTrue($state->handle(new Request(['id' => '8/estado', 'activa' => true, 'confirmado' => true]))->isError());
        Http::assertSentCount(5);
        $this->assertSame(5, DB::table('agent_actions')->where('estado', 'ok')->count());
    }

    public function test_search_filters_and_confirmed_deletion_keep_their_contracts(): void
    {
        Http::fake([self::BASE.'*' => Http::response(['success' => true])]);
        $filters = ['buscar' => 'ACME', 'estados' => ['Por Enviar', 'Pendiente'], 'sin_filtro_fecha' => true];
        foreach ([
            [new Tools\VentasBuscarCotizacionesVentaTool, 'venta', [], []],
            [new Tools\VentasBuscarCotizacionesServicioTool, 'servicio', ['eliminadas' => false, 'eliminados' => true], ['eliminadas' => '0']],
            [new Tools\VentasBuscarCotizacionesServicioTool, 'servicio', ['eliminados' => true], ['eliminados' => '1']],
        ] as [$tool, $path, $args, $query]) {
            $tool->handle(new Request($filters + $args));
            $expected = ['estados' => $filters['estados'], 'buscar' => 'ACME', 'sin_filtro_fecha' => '1'] + $query;
            $this->assertLastRequest('GET', $path, $expected);
        }
        foreach ([new Tools\VentasEliminarCotizacionVentaTool, new Tools\VentasEliminarCotizacionServicioTool] as $i => $tool) {
            $this->assertTrue($tool->handle(new Request(['id' => 9, 'confirmado' => false]))->isError());
            $this->assertFalse($tool->handle(new Request(['id' => 9, 'confirmado' => true, 'version' => 'no enviar']))->isError());
            $this->assertLastRequest('DELETE', ($i === 0 ? 'venta' : 'servicio').'/9', []);
        }
        Http::assertSentCount(5);
    }

    private function registrationCases(): array
    {
        return [
            [new Tools\VentasRegistrarCotizacionVentaTool, 'venta', 'productos', [
                'cliente_id' => 5, 'observacion_extra' => 'Entrega coordinada',
                'productos' => [['producto_id' => 7, 'cantidad' => 2, 'conCertificado' => false]],
            ]],
            [new Tools\VentasRegistrarCotizacionServicioTool, 'servicio', 'instrumentos', [
                'cliente_id' => 5,
                'instrumentos' => [['tipo' => 'Otro', 'precio' => 0, 'plantilla_id' => 8, 'codigo_int' => 'A-22', 'conCertificado' => false]],
            ]],
            [new Tools\VentasRegistrarCotizacionServicioDesdeInformeTool, 'servicio/desde-informe', 'instrumentos', [
                'reporte_id' => 2, 'plantilla_id' => 6,
                'instrumentos' => [['id' => 7, 'precio' => 8, 'plantilla_id' => 9, 'trabajos' => 'Calibrar', 'conCertificado' => true]],
            ]],
        ];
    }

    private function assertLastRequest(string $method, string $path, array $expected): void
    {
        [$sent] = Http::recorded()->last();
        [$url, $query] = array_pad(explode('?', $sent->url(), 2), 2, '');
        $this->assertSame(self::BASE.$path, $url);
        $this->assertSame($method, $sent->method());
        if ($method === 'GET') {
            parse_str($query, $actual);
        } else {
            $actual = $sent->data();
        }
        ksort($actual);
        ksort($expected);
        $this->assertSame($expected, $actual);
    }
}
