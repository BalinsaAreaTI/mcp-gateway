<?php

namespace App\Services\Certificaciones;

final class TwPortalException extends \RuntimeException
{
    // Solo mensajes propios, nunca respuestas HTTP, credenciales ni excepciones encadenadas.
}
