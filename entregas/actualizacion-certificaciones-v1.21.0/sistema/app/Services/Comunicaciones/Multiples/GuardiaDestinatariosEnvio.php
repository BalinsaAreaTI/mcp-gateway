<?php

declare(strict_types=1);

namespace App\Services\Comunicaciones\Multiples;

use App\Models\Comunicaciones\EnvioDocumento;
use App\Models\User;
use App\Services\Comunicaciones\Aprobaciones\EvaluadorSombraEnviosService;
use App\Services\Comunicaciones\Correo\PoliticaDestinatariosEnvio;

/** Llamar en preparar, confirmar y dos veces en worker, nunca solo en el gateway. */
final class GuardiaDestinatariosEnvio
{
    public function __construct(
        private readonly DestinatariosEnvioRepository $repositorio,
        private readonly EvaluadorSombraEnviosService $evaluador,
    ) {}

    public function validar(EnvioDocumento $envio, User $usuario): array
    {
        $grupos = $this->repositorio->obtener($envio);
        app(\App\Services\Comunicaciones\Correo\DistribucionCertificados::class)->validar(
            $envio->adjuntos()->get()->map(fn ($a) => ['tipo' => $a->documento_tipo, 'referencia' => $a->documento_referencia])->all(),
            array_merge(...array_values($grupos)));
        if ((int) ($envio->destinatarios_formato ?? 1) === 1) {
            PoliticaDestinatariosEnvio::validar($grupos['para'][0]);
            return $grupos;
        }
        abort_unless(in_array((int) $envio->politica_nivel, [1, 2], true)
            && $envio->politica_evaluada_at !== null, 409,
            'La solicitud multiple carece de aprobacion valida.');
        foreach ($grupos as $correos) {
            foreach ($correos as $correo) {
                PoliticaDestinatariosEnvio::validar($correo);
            }
        }
        $actual = $this->evaluador->evaluarActual($envio, $usuario);
        abort_unless((int) $actual['nivel'] <= (int) $envio->politica_nivel
            && (int) $actual['nivel'] !== 3, 403,
            'Un destinatario requiere mayor nivel de aprobacion o esta bloqueado.');
        return $grupos;
    }
}
