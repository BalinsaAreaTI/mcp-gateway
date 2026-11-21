<?php

declare(strict_types=1);

namespace App\Services\Comunicaciones\DTO;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Fecha/hora congelada al preparar el envio, guardada para el job posterior.
 * Es fundamental cuando el PDF imprime la fecha actual.
 */
final class ContextoDocumento
{
    public readonly string $fechaIso;

    public function __construct(string $fechaIso)
    {
        $fecha = DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $fechaIso);
        if (!$fecha || $fecha->format(DateTimeInterface::ATOM) !== $fechaIso) {
            throw new InvalidArgumentException('La fecha del documento no tiene formato ISO8601 con zona horaria.');
        }
        $this->fechaIso = $fechaIso;
    }

    public static function ahoraLima(): self
    {
        return new self((new DateTimeImmutable('now', new DateTimeZone('America/Lima')))
            ->format(DateTimeInterface::ATOM));
    }

    public function fechaImpresion(string $formato = 'd/m/Y'): string
    {
        return (new DateTimeImmutable($this->fechaIso))->format($formato);
    }
}
