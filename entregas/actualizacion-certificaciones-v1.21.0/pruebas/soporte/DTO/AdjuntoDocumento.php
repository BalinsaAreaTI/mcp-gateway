<?php

declare(strict_types=1);

namespace App\Services\Comunicaciones\DTO;

use InvalidArgumentException;

/** Contenido generado en memoria. No incluye URLs ni rutas arbitrarias. */
final class AdjuntoDocumento
{
    public function __construct(
        public readonly string $nombreArchivo,
        public readonly string $mime,
        public readonly string $contenido
    ) {
        DescriptorDocumento::validarNombre($this->nombreArchivo);
        if ($this->contenido === '') {
            throw new InvalidArgumentException('El adjunto esta vacio.');
        }
        if ($this->mime === 'application/pdf' && !str_starts_with($this->contenido, '%PDF-')) {
            throw new InvalidArgumentException('El contenido no parece un PDF valido.');
        }
        if (in_array($this->mime, [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ], true) && !str_starts_with($this->contenido, "PK\x03\x04")) {
            throw new InvalidArgumentException('El adjunto no parece un paquete Office Open XML.');
        }
        if ($this->mime === 'text/csv' && str_contains($this->contenido, "\0")) {
            throw new InvalidArgumentException('El CSV contiene bytes nulos.');
        }
    }

    public static function desdeResultadoPdf(array $resultado): self
    {
        return new self(
            (string) ($resultado['archivo'] ?? ''),
            'application/pdf',
            (string) ($resultado['contenido'] ?? '')
        );
    }

    public function bytes(): int
    {
        return strlen($this->contenido);
    }
}
