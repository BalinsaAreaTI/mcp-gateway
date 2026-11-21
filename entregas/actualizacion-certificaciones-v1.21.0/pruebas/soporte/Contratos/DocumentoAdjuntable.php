<?php

declare(strict_types=1);

namespace App\Services\Comunicaciones\Contratos;

use App\Models\User;
use App\Services\Comunicaciones\DTO\AdjuntoDocumento;
use App\Services\Comunicaciones\DTO\ContextoDocumento;
use App\Services\Comunicaciones\DTO\DescriptorDocumento;

/**
 * Implementar por tipo de documento, no por agente ni por canal.
 * Ambos metodos DEBEN verificar visibilidad y titularidad del usuario.
 * La autorizacion para ENVIAR se comprueba ademas en RegistroDocumentos.
 * La referencia es una clave interna (id/uuid), nunca una ruta/URL del agente.
 */
interface DocumentoAdjuntable
{
    public function describir(
        User $usuario,
        string $referencia,
        ContextoDocumento $contexto
    ): DescriptorDocumento;

    public function generar(
        User $usuario,
        string $referencia,
        ContextoDocumento $contexto
    ): AdjuntoDocumento;
}
