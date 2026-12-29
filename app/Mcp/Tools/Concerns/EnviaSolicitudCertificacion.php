<?php

namespace App\Mcp\Tools\Concerns;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;

trait EnviaSolicitudCertificacion
{
    use LlamaAlSistema;

    protected function enviarSolicitud(Request $request, string $ruta, array $datos, string $prefijo422 = 'No se pudo registrar: '): Response
    {
        if (is_array($datos['instrumentos'] ?? null)) {
            $marcador = false;
            array_walk_recursive($datos['instrumentos'], static function (&$valor, $campo) use (&$marcador) {
                if (! is_string($valor)) return;
                $texto = strtoupper(trim($valor));
                if ($texto === 'NO INDICA') $marcador = true;
                if ($campo === 'forma' && $texto === 'PARALEPIPEDA') $valor = 'PARALELEPIPEDA';
            });
            if ($marcador) return Response::error('NO INDICA es solo para presentación. Omite el dato opcional o solicita el valor obligatorio.');
        }

        return $this->enviar($request, $ruta, $datos, $prefijo422);
    }
}