<?php
$root = dirname(__DIR__, 3);
$source = $argv[1] ?? dirname($root).'/Sistema_Balinsa_23_10';
require $source.'/vendor/autoload.php';
if (!class_exists(Smalot\PdfParser\Parser::class)) { require $root.'/tmp/tw-deps/vendor/autoload.php'; }
require dirname(__DIR__).'/sistema/app/Services/Certificaciones/TwPortalException.php';
require dirname(__DIR__).'/sistema/app/Services/Certificaciones/TwPdfExtractor.php';
$data = (new App\Services\Certificaciones\TwPdfExtractor)->extraer(file_get_contents($root.'/tmp/tw-muestra.pdf'));
echo json_encode(['numero' => $data['numero'], 'campos_extraidos' => array_keys(array_filter($data, fn ($v) => $v !== null)),
    'ruc_presente' => $data['documento_cliente'] !== null, 'caducidad_presente' => $data['fecha_caducidad'] !== null], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL;
