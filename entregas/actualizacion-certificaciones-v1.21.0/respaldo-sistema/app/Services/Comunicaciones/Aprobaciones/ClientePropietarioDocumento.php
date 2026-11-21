<?php

declare(strict_types=1);

namespace App\Services\Comunicaciones\Aprobaciones;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Cliente propietario de una cotizacion: datos obtenidos por ID INTERNO.
 * IMPORTANTE: llamar solo DESPUES de validar acceso de usuario/documento usando
 * RegistroDocumentos y el adaptador correspondiente (describir).
 * No otorga permisos, no genera archivos, no emplea n_cotizacion visible.
 * Para hoja_salida retorna null: no existe vinculo de cliente requerido.
 */
final class ClientePropietarioDocumento
{
    public function obtener(string $tipo, string $referencia): ?int
    {
        if ($tipo === 'hoja_salida') {
            // La distribucion exclusivamente interna la impone PoliticaAprobacionEnvio.
            return null;
        }
        $tablaYEstado = match ($tipo) {
            'cotizacion_venta' => ['cventas', 'estado_cot'],
            'cotizacion_servicio' => ['cservicios', 'estado_cotserv'],
            default => throw new InvalidArgumentException('Tipo documental no soportado por este lector.'),
        };
        if (!preg_match('/\A[1-9][0-9]{0,17}\z/D', $referencia)) {
            throw new InvalidArgumentException('Se requiere el ID interno del documento.');
        }
        $id = filter_var($referencia, FILTER_VALIDATE_INT);
        if ($id === false) {
            throw new InvalidArgumentException('ID fuera de rango.');
        }
        [$tabla, $estado] = $tablaYEstado;
        $registro = DB::table($tabla)
            ->where('id', $id)
            ->where($estado, 1)
            ->first(['id', 'cliente_id']);
        if (!$registro || !is_numeric($registro->cliente_id)
            || (int) $registro->cliente_id <= 0) {
            throw new RuntimeException('La cotizacion no existe, esta inactiva o carece de cliente valido.');
        }
        $clienteId = (int) $registro->cliente_id;
        $existe = DB::table('clientes')->where('id', $clienteId)
            ->where('estado_eliminado', 1)->exists();
        if (!$existe) {
            throw new RuntimeException('El cliente propietario de la cotizacion no esta activo.');
        }
        return $clienteId;
    }
}
