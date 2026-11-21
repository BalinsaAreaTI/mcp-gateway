<?php

declare(strict_types=1);

namespace App\Services\Comunicaciones;

use InvalidArgumentException;

/**
 * Hash determinista sobre todos los datos relevantes + version de plantilla.
 * NO incluir tiempo variable; pasar fecha fija mediante ContextoDocumento.
 * Los adaptadores deben ordenar explicitamente filas sin orden estable.
 */
final class HuellaDocumento
{
    public static function calcular(array $datos, string $versionPlantilla): string
    {
        if (trim($versionPlantilla) === '') {
            throw new InvalidArgumentException('Se requiere version de plantilla.');
        }
        $normalizados = self::normalizar($datos);
        return hash('sha256', json_encode(
            ['plantilla' => $versionPlantilla, 'datos' => $normalizados],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        ));
    }

    private static function normalizar(array $data): array
    {
        if (!array_is_list($data)) {
            ksort($data, SORT_STRING);
        }
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = self::normalizar($value);
            } elseif (!is_null($value) && !is_scalar($value)) {
                throw new InvalidArgumentException('Solo se permiten datos escalares/arrays para calcular la huella.');
            }
        }
        return $data;
    }
}
