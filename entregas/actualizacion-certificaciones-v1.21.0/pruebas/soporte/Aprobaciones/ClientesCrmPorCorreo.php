<?php

declare(strict_types=1);

namespace App\Services\Comunicaciones\Aprobaciones;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Lectura EXACTA y solo lectura del CRM. Basado en los modelos reales:
 * Dato => tabla datos (cliente_id, correo, deleted_at), Cliente => clientes.
 * [] significa correo no registrado. Una excepcion de BD NO equivale a [].
 * No determina por si mismo permisos de documento ni consentimiento de marketing.
 */
final class ClientesCrmPorCorreo
{
    /** @return list<int> IDs de clientes activos vinculados al mismo correo */
    public function buscar(string $correo): array
    {
        $normalizado = strtolower(trim($correo));
        if (!filter_var($normalizado, FILTER_VALIDATE_EMAIL)
            || strlen($normalizado) > 254
            || preg_match('/[\x00-\x1f\x7f]/', $normalizado)) {
            throw new InvalidArgumentException('Correo destinatario invalido.');
        }

        return DB::table('datos as d')
            ->join('clientes as c', 'c.id', '=', 'd.cliente_id')
            ->whereNull('d.deleted_at')
            ->where('c.estado_eliminado', 1)
            ->whereRaw('LOWER(TRIM(d.correo)) = ?', [$normalizado])
            ->distinct()
            ->orderBy('d.cliente_id')
            ->pluck('d.cliente_id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();
    }
}
