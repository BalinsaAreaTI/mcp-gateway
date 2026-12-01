<?php

namespace App\Services\Certificaciones;

use Composer\CaBundle\CaBundle;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;

class TwApiClient
{
    private array $sesion = [];

    private float $limiteTiempo;

    private ClientInterface $http;

    public function __construct(?ClientInterface $http = null)
    {
        $this->http = $http ?? new Client;
        $this->limiteTiempo = microtime(true) + 90;
    }

    public function autenticar(): array
    {
        if ($this->sesion !== []) {
            return $this->sesion;
        }
        $url = parse_url((string) config('certificaciones_portales.portales.tw.url'));
        if (! $url || ($url['scheme'] ?? '') !== 'https' || ($url['host'] ?? '') !== 'www.tw.com.pe'
            || isset($url['pass']) || isset($url['user']) || isset($url['query']) || isset($url['fragment'])
            || (isset($url['port']) && $url['port'] !== 443)
            || ! in_array(rtrim($url['path'] ?? '', '/'), ['', '/login', '/certificados'], true)) {
            throw new TwPortalException('TW: la URL debe ser https://www.tw.com.pe/certificados.');
        }
        $email = (string) config('certificaciones_portales.portales.tw.usuario');
        $password = (string) config('certificaciones_portales.portales.tw.password');
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
            throw new TwPortalException('TW: configura usuario y contraseña en el entorno del sistema central.');
        }
        $json = $this->json('apilogin', ['email' => $email, 'password' => $password, 'ip' => '0.0.0.0'], false);
        $data = $json['data'] ?? null;
        if (! is_array($data) || ! is_string($data['token'] ?? null) || $data['token'] === ''
            || ! isset($data['id'], $data['name'], $data['email'], $data['ruc']) || ! ctype_digit((string) $data['id'])) {
            throw new TwPortalException('TW: acceso rechazado o respuesta de autenticación no compatible.');
        }

        return $this->sesion = array_intersect_key($data, array_flip(['token', 'id', 'name', 'email', 'ruc']));
    }

    public function listar(int $anio, string $campo, string $buscar, int $pagina): array
    {
        $tipos = ['todos' => 0, 'orden' => 2, 'serie' => 3, 'codigo' => 4, 'marca' => 5, 'modelo' => 6, 'certificado' => 8];
        if (! isset($tipos[$campo]) || $anio < 2000 || $anio > 2100 || $pagina < 1 || mb_strlen($buscar) > 100
            || preg_match('/[%_\x00-\x1f]/', $buscar)) {
            throw new TwPortalException('TW: filtros de búsqueda no válidos.');
        }
        $session = $this->autenticar();
        $json = $this->json('listapsmxruc', ['id' => (int) $session['id'], 'anio' => $anio,
            'tipo' => $buscar === '' ? 0 : $tipos[$campo], 'valor' => $buscar === '' ? '' : '%'.$buscar.'%', 'page' => $pagina]);
        $data = $json['data'] ?? null;
        if ($data === []) {
            return ['data' => [], 'current_page' => $pagina, 'total' => 0, 'last_page' => $pagina];
        }
        if (! is_array($data) || ! is_array($data['data'] ?? null) || count($data['data']) > 100
            || ! isset($data['current_page'], $data['total'], $data['last_page'])) {
            throw new TwPortalException('TW: formato del listado no compatible.');
        }

        return $data;
    }

    public function descargarFila(array $fila): string
    {
        $session = $this->autenticar();
        $file = $fila['rutaCertificado'] ?? null;
        if (! is_string($file) || strlen($file) > 1024 || ! preg_match('/\.pdf$/i', $file) || preg_match('/[\x00-\x1f]/', $file)) {
            throw new TwPortalException('TW: el registro no tiene un certificado PDF descargable.');
        }

        return $this->solicitar('download', ['file' => $file, 'id' => $session['id'], 'name' => $session['name'],
            'email' => $session['email'], 'idpersona' => $session['ruc'], 'ip' => '0.0.0.0'], true, 8388608);
    }

    private function json(string $endpoint, #[\SensitiveParameter] array $body, bool $auth = true): array
    {
        $bytes = $this->solicitar($endpoint, $body, $auth, 1048576);
        try {
            $json = json_decode($bytes, true, 32, JSON_THROW_ON_ERROR);
        } catch (\Throwable $e) {
            throw new TwPortalException('TW: respuesta JSON no válida.');
        }
        if (! is_array($json)) {
            throw new TwPortalException('TW: respuesta vacía o no compatible.');
        }

        return $json;
    }

    private function solicitar(string $endpoint, array $body, bool $auth, int $max): string
    {
        $restante = $this->limiteTiempo - microtime(true);
        if ($restante <= 0) {
            throw new TwPortalException('TW: se agotó el tiempo del lote; consulta resultados antes de reintentar.');
        }
        $headers = ['Accept' => $endpoint === 'download' ? 'application/pdf' : 'application/json'];
        if ($auth) {
            $headers['Authorization'] = 'Bearer '.$this->autenticar()['token'];
        }
        $response = null;
        try {
            $response = $this->http->request('POST', 'https://www.tw.com.pe/API/'.$endpoint, [
                'json' => $body, 'headers' => $headers, 'verify' => CaBundle::getSystemCaRootBundlePath(), 'allow_redirects' => false,
                'http_errors' => false, 'connect_timeout' => 5, 'timeout' => min(15, $restante), 'read_timeout' => 10,
                'stream' => true, 'on_headers' => function ($r) use ($max) {
                    $length = $r->getHeaderLine('Content-Length');
                    if ($length !== '' && (! ctype_digit($length) || (int) $length > $max)) {
                        throw new \RuntimeException('Límite de respuesta.');
                    }
                },
            ]);
            if ($response->getStatusCode() !== 200) {
                $status = $response->getStatusCode();
                throw new TwPortalException(match ($status) {
                    401, 403 => 'TW: credenciales rechazadas o cuenta sin acceso.',
                    429 => 'TW: límite de consultas; espera antes de reintentar.',
                    default => 'TW: respuesta HTTP no válida; no se siguen redirecciones.',
                });
            }
            $stream = $response->getBody();
            $bytes = '';
            while (! $stream->eof()) {
                if (microtime(true) >= $this->limiteTiempo) {
                    throw new TwPortalException('TW: tiempo de lectura agotado.');
                }
                $chunk = $stream->read(min(65536, $max + 1 - strlen($bytes)));
                if ($chunk === '' && ! $stream->eof()) {
                    throw new TwPortalException('TW: lectura incompleta.');
                }
                $bytes .= $chunk;
                if (strlen($bytes) > $max) {
                    throw new TwPortalException('TW: archivo o respuesta supera el límite.');
                }
            }

            return $bytes;
        } catch (TwPortalException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new TwPortalException('TW: no se pudo conectar con HTTPS verificado; revisa conexión y certificados CA del servidor.');
        } finally {
            if ($response) {
                $response->getBody()->close();
            }
        }
    }
}
