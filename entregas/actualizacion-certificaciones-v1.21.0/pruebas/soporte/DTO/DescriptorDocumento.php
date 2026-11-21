<?php

declare(strict_types=1);

namespace App\Services\Comunicaciones\DTO;

use InvalidArgumentException;

/** Descripcion segura para preview y huella sobre TODOS los datos imprimibles. */
final class DescriptorDocumento
{
    public function __construct(
        public readonly string $titulo,
        public readonly string $nombreArchivo,
        public readonly string $mime,
        public readonly string $huellaSha256
    ) {
        if (trim($this->titulo) === '' || (function_exists("mb_strlen") ? mb_strlen($this->titulo) : strlen($this->titulo)) > 180) {
            throw new InvalidArgumentException('Titulo del documento no valido.');
        }
        if (!preg_match('/\A[a-f0-9]{64}\z/D', $this->huellaSha256)) {
            throw new InvalidArgumentException('La huella debe ser SHA-256 hexadecimal.');
        }
        self::validarNombre($this->nombreArchivo);
        if (trim($this->mime) === '') {
            throw new InvalidArgumentException('MIME no definido.');
        }
    }

    public static function validarNombre(string $nombre): void
    {
        if ($nombre === '' || strlen($nombre) > 180 || $nombre !== trim($nombre)
            || str_contains($nombre, '/') || str_contains($nombre, '\\')
            || preg_match('/[\x00-\x1F\x7F]/', $nombre)) {
            throw new InvalidArgumentException('Nombre de archivo inseguro o demasiado largo.');
        }
        if ($nombre === '.' || $nombre === '..' || str_starts_with($nombre, '.')) {
            throw new InvalidArgumentException('Nombre de archivo no permitido.');
        }
    }
}
