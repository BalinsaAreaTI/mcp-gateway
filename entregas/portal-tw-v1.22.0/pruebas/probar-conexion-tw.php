<?php
// Diagnóstico explícito: no inicia el Kernel, no conecta a DB ni adjunta certificados.
// Sin argumentos solo lista; --inspeccionar=REFERENCIA descarga una vez (TW registra recepción).
$root = dirname(__DIR__, 3);
$source = dirname($root).'/Sistema_Balinsa_23_10';
require $source.'/vendor/autoload.php';
if (!class_exists(Smalot\PdfParser\Parser::class) && is_file($root.'/tmp/tw-deps/vendor/autoload.php')) {
    require $root.'/tmp/tw-deps/vendor/autoload.php';
}
$base = dirname(__DIR__).'/sistema';
foreach (['TwPortalException','TwApiClient','TwPdfExtractor','TwPortalCertificados'] as $c) {
    require_once $base.'/app/Services/Certificaciones/'.$c.'.php';
}
try {
    $env = Dotenv\Dotenv::parse(file_get_contents($source.'/.env'));
    foreach (['CERTIFICADOS_PORTAL_URL','CERTIFICADOS_PORTAL_USUARIO','CERTIFICADOS_PORTAL_PASSWORD','CERTIFICADOS_PORTAL_HABILITADO'] as $key) {
        if (isset($env[$key])) { Illuminate\Support\Env::getRepository()->set($key, $env[$key]); }
    }
    $app = new Illuminate\Foundation\Application($source);
    $app->instance('config', new Illuminate\Config\Repository(['certificaciones_portales' => require $base.'/config/certificaciones_portales.php']));
    if (config('certificaciones_portales.portales.tw.habilitado') !== true) { throw new App\Services\Certificaciones\TwPortalException('TW está deshabilitado o faltan variables.'); }
    $portal = new App\Services\Certificaciones\TwPortalCertificados(new App\Services\Certificaciones\TwApiClient, new App\Services\Certificaciones\TwPdfExtractor);
    $ref = null;
    foreach (array_slice($argv, 1) as $arg) {
        if (str_starts_with($arg, '--inspeccionar=')) { $ref = substr($arg, strlen('--inspeccionar=')); }
        else { throw new RuntimeException('Argumento desconocido.'); }
    }
    if ($ref !== null) {
        $data = $portal->descargarVerificado(new App\Models\User, $ref);
        echo json_encode(['conexion' => 'correcta', 'descarga_pdf' => true, 'bytes' => strlen($data['contenido']),
            'numero' => $data['numero'], 'ruc_declarado' => $data['documento_cliente'] !== null,
            'caducidad_declarada' => $data['fecha_caducidad'] !== null, 'guardado_en_solicitud' => false], JSON_PRETTY_PRINT).PHP_EOL;
    } else {
        $r = $portal->buscar((int) date('Y'), 'todos', '', 1);
        echo json_encode(['conexion' => 'correcta', 'total' => $r['total'], 'filas_pagina' => count($r['data']),
            'referencia_prueba' => $r['data'][0]['referencia'] ?? null, 'guardado_en_solicitud' => false], JSON_PRETTY_PRINT).PHP_EOL;
    }
} catch (App\Services\Certificaciones\TwPortalException $e) {
    echo $e->getMessage().PHP_EOL; exit(1);
} catch (Throwable $e) {
    echo 'Diagnóstico no completado: '.get_class($e).PHP_EOL; exit(1);
}
