<?php
$source = 'C:/Users/USER/Desktop/Daniel/Sistema_Balinsa_23_10';
require $source.'/vendor/autoload.php';
try {
    $env = Dotenv\Dotenv::parse(file_get_contents($source.'/.env'));
    $url = parse_url($env['CERTIFICADOS_PORTAL_URL'] ?? '');
    if (($url['scheme'] ?? '') !== 'https' || ($url['host'] ?? '') !== 'www.tw.com.pe') { throw new RuntimeException('Configuracion de host inesperada'); }
    $client = new GuzzleHttp\Client(['base_uri' => 'https://www.tw.com.pe/API/', 'timeout' => 30, 'connect_timeout' => 10, 'allow_redirects' => false, 'http_errors' => false]);
    $r = $client->post('apilogin', ['json' => ['email' => $env['CERTIFICADOS_PORTAL_USUARIO'], 'password' => $env['CERTIFICADOS_PORTAL_PASSWORD'], 'ip' => '0.0.0.0']]);
    echo 'LOGIN HTTP '.$r->getStatusCode().PHP_EOL;
    $auth = json_decode((string) $r->getBody(), true)['data'] ?? [];
    if (empty($auth['token'])) { echo 'Sin token; no se reintenta ni se imprimen datos de respuesta.'.PHP_EOL; exit(1); }
    echo 'CAMPOS_LOGIN '.json_encode(array_keys($auth)).PHP_EOL;
    $r = $client->post('listapsmxruc', ['headers' => ['Authorization' => 'Bearer '.$auth['token']], 'json' => ['id' => (int) $auth['id'], 'anio' => 2026, 'tipo' => 0, 'valor' => '', 'page' => 1]]);
    echo 'LISTADO HTTP '.$r->getStatusCode().PHP_EOL;
    $json = json_decode((string) $r->getBody(), true);
    echo 'CAMPOS_LISTADO '.json_encode(array_keys($json ?? [])).PHP_EOL;
    $data = $json['data'] ?? [];
    echo 'CAMPOS_DATA '.json_encode(array_keys($data)).PHP_EOL;
    $rows = $data['data'] ?? [];
    echo 'FILAS '.count($rows).PHP_EOL;
    if (!$rows) { exit; }
    echo 'CAMPOS_FILA '.json_encode(array_keys($rows[0])).PHP_EOL;
    echo 'MUESTRA '.json_encode(array_intersect_key($rows[0], array_flip(['nroCertificado','fectermino','fecemision','descargas','numeroserie','modelosuministro','marcasuministro','descripcion','alcance','codigo']))).PHP_EOL;
    // Solo ruta/folio de una fila autorizada por la cuenta; no se usa una URL del agente.
    $row = $rows[0];
    if (empty($row['rutaCertificado'])) { echo 'Sin ruta de PDF'.PHP_EOL; exit; }
    $r = $client->post('download', ['headers' => ['Authorization' => 'Bearer '.$auth['token']], 'json' => ['file' => $row['rutaCertificado'], 'id' => $auth['id'], 'name' => $auth['name'], 'email' => $auth['email'], 'idpersona' => $auth['ruc'], 'ip' => '0.0.0.0']]);
    $bytes = (string) $r->getBody();
    echo 'DESCARGA '.json_encode(['http' => $r->getStatusCode(), 'bytes' => strlen($bytes), 'pdf' => str_starts_with($bytes,'%PDF-')]).PHP_EOL;
    if (str_starts_with($bytes, '%PDF-') && strlen($bytes) <= 8388608) {
        file_put_contents(__DIR__.'/tw-muestra.pdf', $bytes);
        file_put_contents(__DIR__.'/tw-muestra-fila.json', json_encode($row, JSON_UNESCAPED_UNICODE));
    }
} catch (Throwable $e) {
    // Excepciones de red pueden contener cuerpos de login; imprimir solo clase/código.
    echo json_encode(['error_tipo' => get_class($e), 'codigo' => $e->getCode(), 'curl_errno' => method_exists($e, 'getHandlerContext') ? ($e->getHandlerContext()['errno'] ?? null) : null]).PHP_EOL;
    exit(1);
}
