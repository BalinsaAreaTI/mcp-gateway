<?php

namespace Tests\Feature;

use App\Http\Controllers\Mcp\McpCertificacionesTwController;
use App\Models\User;
use App\Services\Certificaciones\PortalCertificados;
use App\Services\Certificaciones\TwApiClient;
use App\Services\Certificaciones\TwPdfExtractor;
use App\Services\Certificaciones\TwPortalCertificados;
use App\Services\Certificaciones\TwPortalException;
use Composer\CaBundle\CaBundle;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PortalTwTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (! class_exists(CaBundle::class)) {
            $ca = dirname(base_path()).'/Sistema_Balinsa_23_10/vendor/composer/ca-bundle/src/CaBundle.php';
            require_once is_file($ca) ? $ca : base_path('tmp/tw-deps/vendor/composer/ca-bundle/src/CaBundle.php');
        }
        $base = base_path('entregas/portal-tw-v1.22.0/sistema/app/Services/Certificaciones');
        if (! interface_exists(PortalCertificados::class)) {
            require_once base_path('entregas/actualizacion-certificaciones-v1.21.0/sistema/app/Services/Certificaciones/PortalCertificados.php');
        }
        foreach (['TwPortalException', 'TwApiClient', 'TwPdfExtractor', 'TwPortalCertificados'] as $c) {
            require_once $base.'/'.$c.'.php';
        }
        config(['certificaciones_portales.portales.tw.url' => 'https://www.tw.com.pe/certificados',
            'certificaciones_portales.portales.tw.usuario' => 'fixture@example.test',
            'certificaciones_portales.portales.tw.password' => 'TEST_SECRET']);
    }

    private function auth(): Response
    {
        return new Response(200, [], json_encode(['data' => ['id' => 7, 'token' => 'TEST_TOKEN',
            'name' => 'Cuenta', 'email' => 'fixture@example.test', 'ruc' => '20999999999']]));
    }

    private function listing(array $rows, int $last = 1): Response
    {
        return new Response(200, [], json_encode(['data' => ['data' => $rows, 'current_page' => 1, 'last_page' => $last, 'total' => count($rows)]]));
    }

    private function api(array $responses, array &$history): TwApiClient
    {
        $handler = HandlerStack::create(new MockHandler($responses));
        $handler->push(Middleware::history($history));

        return new TwApiClient(new Client(['handler' => $handler]));
    }

    private function row(): array
    {
        return ['nroCertificado' => 'CM-123-2026', 'rutaCertificado' => 'Z:\\documentos\\certificado.pdf',
            'tipo' => 'Balanza', 'marcaSuministro' => 'Marca', 'modelosuministro' => 'Modelo',
            'numeroserie' => 'S001', 'codigoequipo' => 'EQ01', 'fectermino' => '2026-11-05 00:00:00'];
    }

    private function text(): string
    {
        return "2.\t:BALANZA\nCERTIFICADO DE CALIBRACIÓN Nº CM-123-2026\nFecha de Emisión\n100-2026\t2026-11-09\nSOLICITANTE Cliente Ejemplo S.A.C.\tTexto legal\nDirección Calle Ejemplo 123\nPiura - Paita\nProcedencia PERU\nMarca\tMarca\nModelo\tModelo\nNúmero de serie S001\nIdentificación EQ01\nCalibrado el 2026-11-05 en INSTALACIONES DEL CLIENTE\n";
    }

    public function test_login_y_busqueda_no_exponen_token_y_usen_solo_origen_fijo(): void
    {
        $h = [];
        $api = $this->api([$this->auth(), $this->listing([$this->row()])], $h);
        $result = (new TwPortalCertificados($api, new TwPdfExtractor))->buscar(2026, 'serie', 'S001', 1);
        $this->assertSame('TW2026_CM-123-2026', $result['data'][0]['referencia']);
        $this->assertStringNotContainsString('TEST_TOKEN', json_encode($result));
        $this->assertStringNotContainsString('documentos', json_encode($result));
        $this->assertSame('https://www.tw.com.pe/API/apilogin', (string) $h[0]['request']->getUri());
        $this->assertSame('Bearer TEST_TOKEN', $h[1]['request']->getHeaderLine('Authorization'));
        $this->assertSame(7, json_decode((string) $h[1]['request']->getBody(), true)['id']);
        $this->assertFalse($h[0]['options']['allow_redirects']);
        $this->assertIsString($h[0]['options']['verify']);
        $this->assertFileExists($h[0]['options']['verify']);
    }

    public function test_host_ajeno_no_recibe_credenciales(): void
    {
        config(['certificaciones_portales.portales.tw.url' => 'https://evil.example/certificados']);
        $h = [];
        $api = $this->api([], $h);
        try {
            $api->autenticar();
            $this->fail();
        } catch (TwPortalException $e) {
            $this->assertSame([], $h);
        }
    }

    public function test_no_seguir_redirect_ni_exponer_respuesta_con_secretos(): void
    {
        foreach ([302, 401, 429] as $status) {
            $h = [];
            $api = $this->api([new Response($status, ['Location' => 'https://evil.example'], 'TEST_SECRET')], $h);
            try {
                $api->autenticar();
                $this->fail();
            } catch (TwPortalException $e) {
                $this->assertStringNotContainsString('TEST_SECRET', $e->getMessage());
                $this->assertCount(1, $h);
            }
        }
    }

    public function test_pdf_sin_ruc_ni_caducidad_no_los_inventa(): void
    {
        $r = (new TwPdfExtractor)->desdeTexto($this->text());
        $this->assertNull($r['documento_cliente']);
        $this->assertNull($r['fecha_caducidad']);
        $this->assertSame('Cliente Ejemplo S.A.C.', $r['cliente']);
        $this->assertSame('Calle Ejemplo 123 Piura - Paita', $r['direccion_cliente']);
        $this->assertSame('2026-11-09', $r['fecha_emision']);
        $this->assertSame('2026-11-05', $r['fecha_calibracion']);
    }

    public function test_pdf_ambiguo_o_sin_texto_se_rechaza(): void
    {
        foreach (['', $this->text()."\nCERTIFICADO DE CALIBRACIÓN Nº CM-999-2026", $this->text()."\nANULADO"] as $text) {
            try {
                (new TwPdfExtractor)->desdeTexto($text);
                $this->fail();
            } catch (TwPortalException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }

    public function test_referencia_duplicada_no_descarga(): void
    {
        $h = [];
        $api = $this->api([$this->auth(), $this->listing([$this->row(), $this->row()])], $h);
        try {
            (new TwPortalCertificados($api, new TwPdfExtractor))->descargarVerificado(new User, 'TW2026_CM-123-2026');
            $this->fail();
        } catch (TwPortalException $e) {
            $this->assertCount(2, $h);
        }
    }

    public function test_descarga_usa_ruta_del_registro_y_compara_pdf_con_listado(): void
    {
        $h = [];
        $api = $this->api([$this->auth(), $this->listing([$this->row()]), new Response(200, [], '%PDF-fixture')], $h);
        $data = (new TwPdfExtractor)->desdeTexto($this->text());
        $extractor = new class($data) extends TwPdfExtractor
        {
            public function __construct(private array $data) {}

            public function extraer(string $bytes): array
            {
                return $this->data;
            }
        };
        $r = (new TwPortalCertificados($api, $extractor))->descargarVerificado(new User, 'TW2026_CM-123-2026');
        $this->assertSame('S001', $r['serie']);
        $this->assertSame('%PDF-fixture', $r['contenido']);
        $sent = json_decode((string) $h[2]['request']->getBody(), true);
        $this->assertSame($this->row()['rutaCertificado'], $sent['file']);
        $this->assertSame('20999999999', $sent['idpersona']);
        $this->assertNull($r['documento_cliente']);
    }

    public function test_serie_pdf_distinta_bloquea_resultado(): void
    {
        $h = [];
        $api = $this->api([$this->auth(), $this->listing([$this->row()]), new Response(200, [], '%PDF-fixture')], $h);
        $data = (new TwPdfExtractor)->desdeTexto($this->text());
        $data['serie'] = 'OTRA';
        $extractor = new class($data) extends TwPdfExtractor
        {
            public function __construct(private array $data) {}

            public function extraer(string $bytes): array
            {
                return $this->data;
            }
        };
        $this->expectException(TwPortalException::class);
        (new TwPortalCertificados($api, $extractor))->descargarVerificado(new User, 'TW2026_CM-123-2026');
    }

    public function test_limite_respuesta_y_referencia_invalida(): void
    {
        $h = [];
        $api = $this->api([new Response(200, [], str_repeat('x', 1048577))], $h);
        try {
            $api->autenticar();
            $this->fail();
        } catch (TwPortalException $e) {
            $this->assertStringNotContainsString(str_repeat('x', 50), $e->getMessage());
        }
        $h = [];
        $api = $this->api([], $h);
        try {
            (new TwPortalCertificados($api, new TwPdfExtractor))->descargarVerificado(new User, 'https://evil.example');
            $this->fail();
        } catch (TwPortalException $e) {
            $this->assertSame([], $h);
        }
    }

    public function test_controlador_bloquea_rol_y_no_devuelve_bytes_ni_credenciales(): void
    {
        $base = base_path('entregas/actualizacion-certificaciones-v1.21.0/sistema/app/Http/Controllers/Mcp');
        foreach (['McpCertificacionesController', 'McpCertificacionesEscrituraController'] as $class) {
            if (! class_exists('App\\Http\\Controllers\\Mcp\\'.$class)) {
                require_once $base.'/'.$class.'.php';
            }
        }
        require_once base_path('entregas/portal-tw-v1.22.0/sistema/app/Http/Controllers/Mcp/McpCertificacionesTwController.php');
        config(['mcp.certificaciones_roles' => ['Administracion'], 'mcp.certificaciones_roles_subir' => ['Administracion'],
            'mcp.certificaciones_roles_bloqueados' => ['Servicio Tecnico'], 'certificaciones_portales.portales.tw.habilitado' => true]);
        $data = (new TwPdfExtractor)->desdeTexto($this->text());
        $portal = new class($data) extends TwPortalCertificados
        {
            public function __construct(private array $data) {}

            public function descargarVerificado(User $u, string $ref): array
            {
                return $this->data + ['contenido' => '%PDF-TEST_SECRET'];
            }
        };
        $controller = new class extends McpCertificacionesTwController
        {
            protected function auditar(Request $r, string $accion, array $contexto = []): void {}
        };
        $request = Request::create('/', 'POST', ['referencia' => 'TW2026_CM-123-2026']);
        $user = new User;
        $user->setRelation('roles', collect([(object) ['name' => 'Administracion']]));
        $request->setUserResolver(fn () => $user);
        $r = $controller->inspeccionar($request, $portal)->getData(true);
        $this->assertSame(['documento_cliente', 'fecha_caducidad'], $r['campos_no_declarados']);
        $this->assertFalse($r['cumple_campos_obligatorios_actuales']);
        $this->assertFalse($r['guardado_en_solicitud']);
        $this->assertStringNotContainsString('TEST_SECRET', json_encode($r));
        $user->setRelation('roles', collect([(object) ['name' => 'Administracion'], (object) ['name' => 'Servicio Tecnico']]));
        $this->expectException(HttpException::class);
        $controller->inspeccionar($request, $portal);
    }
}
