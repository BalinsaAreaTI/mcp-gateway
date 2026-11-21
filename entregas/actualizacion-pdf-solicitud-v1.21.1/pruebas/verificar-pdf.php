<?php
// Prueba aislada: no inicia el Kernel, no carga .env, no usa DB, ni HTTP, ni datos empresariales.
$gateway = dirname(__DIR__, 3);
$source = $argv[1] ?? dirname($gateway).'/Sistema_Balinsa_23_10';
$stage = dirname(__DIR__);
require $source.'/vendor/autoload.php';
require $stage.'/sistema/app/Services/CertificacionSolicitudPdf.php';
require $stage.'/sistema/app/Http/Controllers/Mcp/McpCertificacionesPdfController.php';

use Illuminate\Foundation\Application;
use Illuminate\Config\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use App\Http\Controllers\SolicitudCertificacionController;
use App\Http\Controllers\Mcp\McpCertificacionesPdfController;

$tmp = $gateway.'/tmp/pdfs/solicitud-v1.21.1';
@mkdir($tmp, 0777, true);
$app = new Application($gateway);
$app->usePublicPath($source.'/public');
$app->instance('config', new Repository([
    'app' => ['key' => 'base64:'.base64_encode(str_repeat('x',32)), 'url' => 'https://balinsa.test', 'env' => 'testing'],
    'view' => ['paths' => [$stage.'/sistema/resources/views'], 'compiled' => $tmp],
    'certificacion_pdf' => require $stage.'/sistema/config/certificacion_pdf.php',
]));
Facade::setFacadeApplication($app);
$app->instance('files', new Illuminate\Filesystem\Filesystem);
$app->instance('request', Request::create('https://balinsa.test/')); 
$app->register(Illuminate\Events\EventServiceProvider::class);
$app->register(Illuminate\View\ViewServiceProvider::class);
$app->register(Illuminate\Validation\ValidationServiceProvider::class);
Request::macro('validate', function (array $rules) { return app('validator')->make($this->all(), $rules)->validate(); });
$app->instance('translator', new Illuminate\Translation\Translator(new Illuminate\Translation\ArrayLoader, 'es'));
$app->bind('dompdf.wrapper', fn () => new Barryvdh\DomPDF\PDF(new Dompdf\Dompdf, $app['config'], new Illuminate\Filesystem\Filesystem, $app['view']));
$asserts = 0;
function check($ok, $why) { global $asserts; $asserts++; if (!$ok) { throw new RuntimeException($why); } }
$datos = ['general' => ['idCertificado' => 42, 'fechaSolicitud' => '20/11/2026', 'createdAt' => '2026-11-20',
    'razonSocial' => 'CLIENTE DE PRUEBA', 'numeroDocumento' => '20000000000', 'direccionCertificado' => 'Dirección de ejemplo, Piura'],
    'instrumentos' => [
        ['instrumento' => 'Balanza', 'marca' => 'MARCA DE PRUEBA', 'modelo' => 'MODELO A', 'procedencia' => 'PERÚ',
            'cap_maxima' => '30 kg', 'escalas' => '1 g', 'series' => [['num_serie' => 'SERIE-001', 'identificacion' => 'EQ-01', 'ubicacion' => 'Laboratorio'], ['num_serie' => 'SERIE-002', 'identificacion' => 'EQ-02', 'ubicacion' => 'Planta']]],
        ['instrumento' => 'Termometro', 'marca' => 'MARCA DE PRUEBA', 'modelo' => 'MODELO T', 'procedencia' => 'PERÚ',
            'desde_medicion' => '0', 'hasta_medicion' => '100', 'resolucion' => '0.1', 'elemento_sensor' => 'PT100',
            'series' => [['num_serie' => 'TERMO-01', 'identificacion' => 'T-01']], 'puntos_calibrar' => ['0', ['temperatura' => '50'], '100 °C']],
        ['instrumento' => 'Pesa', 'marca' => 'NO INDICA', 'procedencia' => 'PERÚ', 'valor_nominal' => '1 kg', 'forma' => 'CILÍNDRICA',
            'material' => 'ACERO INOXIDABLE', 'clase_exactitud' => 'M1', 'series' => ['PESA-01']],
    ]];
$service = new App\Services\CertificacionSolicitudPdf;
$vista = $service->preparar($datos);
check($vista['numero_solicitud'] === '0042', 'Número de solicitud sin cuatro dígitos');
check(count($vista['instrumentos']) === 4, 'No se desglosan series');
check($vista['cantidad'] === '02 Balanzas, 01 Termómetro, 01 Pesa', 'Conteo distinto de pantalla');
check($vista['nombre_archivo'] === 'SOLICITUD CLIENTE DE PRUEBA.pdf', 'Nombre de archivo incorrecto');
$large = $datos; $large['general']['idCertificado'] = 12345;
check($service->preparar($large)['numero_solicitud'] === '12345', 'Trunca IDs mayores a cuatro dígitos');
$unsafe = $datos; $unsafe['general']['razonSocial'] = 'CLIENTE/CON:"NOMBRE"';
check($service->preparar($unsafe)['nombre_archivo'] === 'SOLICITUD CLIENTECONNOMBRE.pdf', 'Nombre inseguro');
check($vista['instrumentos'][2]['campos']['Punto a calibrar 1'] === '0 °C', 'Desaparece el cero');
check($vista['instrumentos'][2]['campos']['Punto a calibrar 3'] === '100 °C', 'Unidades duplicadas');
$fake = new class($datos) extends SolicitudCertificacionController {
    public function __construct(private array $datos) {}
    public function detalleSolicitudCertificacion(Request $request, $idCertificado = null) { return new Illuminate\Http\JsonResponse($this->datos); }
};
$app->instance(SolicitudCertificacionController::class, $fake);
$controller = new class extends McpCertificacionesPdfController {
    public array $orden = [];
    protected function firma(Request $r): void { $this->orden[] = 'firma'; }
    protected function registro(Request $r, int $id) { $this->orden[] = 'registro'; return (object) ['id' => $id]; }
    protected function auditar(Request $r, string $accion, array $contexto = []): void {}
    protected function enlace(string $ruta, array $parametros): array { return ['ruta' => $ruta, 'parametros' => $parametros]; }
};
foreach (['ver' => 'inline', 'descargar' => 'attachment'] as $mode => $disposition) {
    $req = Request::create('/', 'GET', ['modo' => $mode]);
    $req->setUserResolver(fn () => (object) ['id' => 7]);
    $link = $controller->prepararPdf($req, 42)->getData(true);
    check($link['parametros']['d'] === ($mode === 'descargar' ? 1 : 0), 'Modo incorrecto en enlace');
    check($link['parametros']['u'] === 7 && $link['parametros']['id'] === 42, 'Identidad/ID incorrectos');
    $controller->orden = [];
    $response = $controller->abrirPdf(Request::create('/', 'GET', ['d' => $mode === 'descargar' ? '1' : '0']), 42);
    check($controller->orden === ['firma','registro'], 'Se omite control previo a render');
    check(str_starts_with($response->headers->get('Content-Disposition'), $disposition), 'Disposition incorrecta');
    check(str_starts_with($response->getContent(), '%PDF-'), 'No devuelve PDF');
    check($response->headers->get('Content-Type') === 'application/pdf', 'MIME incorrecto');
    check(str_contains($response->headers->get('Cache-Control'), 'no-store'), 'Falta privacidad');
    file_put_contents($tmp.'/'.$mode.'.pdf', $response->getContent());
}
// Texto largo y salto de página sin datos reales.
$datos['general']['direccionCertificado'] = str_repeat('Dirección de prueba extensa para comprobar ajuste de línea. ', 7);
$app->instance(SolicitudCertificacionController::class, new class($datos) extends SolicitudCertificacionController {
    public function __construct(private array $datos) {}
    public function detalleSolicitudCertificacion(Request $request, $idCertificado = null) { return new Illuminate\Http\JsonResponse($this->datos); }
});
file_put_contents($tmp.'/extenso.pdf', $controller->abrirPdf(Request::create('/', 'GET'), 42)->getContent());
echo "OK: $asserts comprobaciones. PDF de prueba en $tmp\n";
