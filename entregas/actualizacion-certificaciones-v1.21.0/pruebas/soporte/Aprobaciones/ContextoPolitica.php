<?php

declare(strict_types=1);

namespace App\Services\Comunicaciones\Aprobaciones;

/**
 * Datos YA VALIDADOS por Laravel 10; NUNCA crear directamente desde el JSON MCP.
 * El listado clientes_crm debe obtenerse del CRM por coincidencia EXACTA de email:
 *  - null: consulta imposible/no verificada (fail closed al nivel 2);
 *  - []: no registrado en CRM;
 *  - [42,...]: IDs reales de clientes en cuya ficha/contactos figura el correo.
 * cliente_id de cada documento DEBE proceder del modulo documental (no del agente).
 */
final class ContextoPolitica
{
    /**
     * @param list<string> $dominiosInternos
     * @param list<array{correo:string,clientes_crm:?array}> $destinatarios
     * @param list<array{tipo:string,cliente_id:?int,autorizado:bool,restringido:bool}> $documentos
     */
    public function __construct(
        public readonly string $remitente,
        public readonly array $dominiosInternos,
        public readonly array $destinatarios,
        public readonly array $documentos,
        public readonly bool $usuarioHabilitado,
        public readonly bool $remitenteHabilitado,
        public readonly bool $tienePermisoGeneral,
    ) {}
}
