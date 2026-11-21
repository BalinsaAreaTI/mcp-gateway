<?php

declare(strict_types=1);

namespace App\Services\Comunicaciones\Aprobaciones;

use App\Models\Comunicaciones\CorreoConexion;
use App\Models\Comunicaciones\EnvioDocumento;
use App\Models\User;
use App\Services\Comunicaciones\Correo\PoliticaCuentaCorreo;
use App\Services\Comunicaciones\DTO\ContextoDocumento;
use App\Services\Comunicaciones\RegistroDocumentos;
use App\Services\Comunicaciones\Multiples\DestinatariosEnvioRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Motor de observacion: SOLO clasifica y guarda politica_* en solicitud preparada.
 * Nunca autoriza, cambia estado, crea jobs, envia SMTP ni bloquea la preparacion.
 * Los fallos se registran sin destinatario, asunto, contenido ni secretos.
 */
final class EvaluadorSombraEnviosService
{
    public function __construct(
        private readonly PoliticaAprobacionEnvio $politica,
        private readonly ClientePropietarioDocumento $propietarios,
        private readonly ClientesCrmPorCorreo $contactos,
        private readonly RegistroDocumentos $documentos,
        private readonly PoliticaCuentaCorreo $politicaCorreo,
    ) {
    }

    public function intentar(int $envioId, int $usuarioId): void
    {
        if (
            !in_array(
                (string) config('comunicaciones.aprobacion_flexible.modo', 'desactivado'),
                ['sombra', 'rapida'],
                true
            )
        ) {
            return;
        }
        try {
            $this->evaluarYRegistrar($envioId, $usuarioId);
        } catch (Throwable $e) {
            Log::warning('Comunicaciones: politica no evaluada', [
                'solicitud_id' => $envioId,
                'error_tipo' => get_class($e),
            ]);
        }
    }

    public function evaluarActual(EnvioDocumento $envio, User $usuario): array
    {
        $dominios = (array) config('comunicaciones.correo.dominios_permitidos', []);
        // Todos los destinatarios de Para, CC y CCO se clasifican por igual.
        // Se conserva compatibilidad con solicitudes antiguas (formato 1).
        $listas = app(DestinatariosEnvioRepository::class)->obtener($envio);
        $destinosParaPolitica = [];
        foreach ($listas as $grupo => $direcciones) {
            foreach ($direcciones as $correoDestino) {
                $esInterno = $this->esInterno($correoDestino, $dominios);
                $clienteIds = null;
                if (!$esInterno) {
                    try {
                        $clienteIds = $this->contactos->buscar($correoDestino);
                    } catch (Throwable $e) {
                        // Null = CRM indisponible: la politica NO debe tratarlo como no registrado.
                        Log::warning('Comunicaciones: CRM no disponible para politica sombra', [
                            'solicitud_id' => (int) $envio->id,
                            'error_tipo' => get_class($e),
                        ]);
                    }
                }
                $destinosParaPolitica[] = [
                    'correo' => $correoDestino,
                    'clientes_crm' => $clienteIds,
                ];
            }
        }

        $adjuntos = $envio->adjuntos()->orderBy('posicion')->get();
        $documentos = [];
        $tiposSinRegla = false;
        foreach ($adjuntos as $adjunto) {
            $tipo = (string) $adjunto->documento_tipo;
            $referencia = (string) $adjunto->documento_referencia;
            $contexto = new ContextoDocumento((string) $adjunto->contexto_fecha_iso);
            // Nunca fiarse del tipo/cliente ofrecido por el agente. La preparacion ya
            // realizo esta consulta con el usuario y el adaptador autorizados.
            $descriptor = $this->documentos->describir($usuario, $tipo, $referencia, $contexto);
            $coincide = hash_equals((string) $adjunto->huella_sha256, $descriptor->huellaSha256)
                && $descriptor->nombreArchivo === $adjunto->nombre_archivo
                && $descriptor->titulo === $adjunto->documento_titulo
                && $descriptor->mime === $adjunto->mime;

            $clienteId = null;
            if ($coincide && in_array($tipo, ['cotizacion_venta', 'cotizacion_servicio', 'certificado_calibracion'], true)) {
                $clienteId = $this->propietarios->obtener($tipo, $referencia);
            } elseif ($tipo !== 'hoja_salida') {
                // Nuevos tipos carecen todavia de regla de distribucion: no dar nivel 1.
                $tiposSinRegla = true;
            }
            $documentos[] = [
                'tipo' => $tipo,
                'cliente_id' => $clienteId,
                'autorizado' => $coincide,
                'restringido' => false, // No inventar una marca de confidencialidad.
            ];
        }

        $remitenteActivo = false;
        try {
            $remitente = $this->politicaCorreo->buzon($usuario);
            $conexion = CorreoConexion::query()->whereKey((int) $envio->conexion_id)
                ->where('user_id', (int) $usuario->id)->first();
            $remitenteActivo = $conexion !== null
                && $conexion->estado === 'activa'
                && $conexion->verificada_at !== null
                && $conexion->getRawOriginal('credencial_cifrada') !== null
                && hash_equals($remitente, strtolower(trim((string) $envio->remitente)))
                && hash_equals($remitente, strtolower(trim((string) $conexion->correo_corporativo)));
        } catch (Throwable $e) {
            $remitenteActivo = false;
        }

        // COMPATIBILIDAD v1.9.1:
        // La politica existente estaba disenada para evaluar UN destinatario.
        // No pasarle la lista agregada; evaluarla por cada Para/CC/CCO y usar
        // la clasificacion mas restrictiva, sin excepciones para hojas de salida.
        $evaluaciones = [];
        foreach ($destinosParaPolitica as $destino) {
            $contexto = new ContextoPolitica(
                remitente: (string) $envio->remitente,
                dominiosInternos: $dominios,
                destinatarios: [$destino],
                documentos: $documentos,
                usuarioHabilitado: $usuario->deleted_at === null && !(bool) $usuario->is_blocked,
                remitenteHabilitado: $remitenteActivo,
                tienePermisoGeneral: $usuario->can('Enviar documentos por correo'),
            );
            $evaluaciones[] = $this->politica->evaluar($contexto);
        }
        $resultado = $this->consolidarEvaluacionesDestinatarios($evaluaciones);
        if ($tiposSinRegla && $resultado['nivel'] === 1) {
            $resultado['nivel'] = 2;
            $resultado['metodo'] = 'web';
            $resultado['motivos'] = array_values(array_unique(array_merge(
                array_diff($resultado['motivos'], ['CONFIRMACION_RAPIDA_ELEGIBLE']),
                ['TIPO_DOCUMENTAL_SIN_REGLA_ESPECIFICA']
            )));
        }
        return $resultado;
    }

    /** Evaluar la preparacion una sola vez (no sobrescribe la clasificacion fijada). */
    public function evaluarYRegistrar(int $envioId, int $usuarioId): ?array
    {
        $envio = EnvioDocumento::query()->whereKey($envioId)
            ->where('user_id', $usuarioId)->where('estado', 'preparado')
            ->whereNull('politica_evaluada_at')->first();
        if (!$envio) {
            return null;
        }
        $usuario = User::query()->whereKey($usuarioId)->first();
        if (!$usuario) {
            return null;
        }
        $resultado = $this->evaluarActual($envio, $usuario);
        // Impide usar una politica que se calculo en modo sombra para aprobar rapido.
        if (config('comunicaciones.aprobacion_flexible.modo') === 'rapida') {
            $resultado['motivos'][] = 'CAPTURADA_MODO_RAPIDA';
        }
        // ATENCION: HuellaContenidoAprobacion tambien DEBE incorporar la huella de la lista completa.
        $huella = HuellaContenidoAprobacion::calcular($envio);
        $actualizadas = DB::table('mcp_envios_documentos')
            ->where('id', $envioId)->where('user_id', $usuarioId)
            ->where('estado', 'preparado')->whereNull('politica_evaluada_at')
            ->update([
                'politica_nivel' => (int) $resultado['nivel'],
                'politica_metodo' => (string) $resultado['metodo'],
                'politica_version' => (string) $resultado['version_politica'],
                'politica_motivos' => json_encode($resultado['motivos'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'politica_contenido_sha256' => $huella,
                'politica_evaluada_at' => now(),
            ]);
        if ($actualizadas && $resultado['nivel'] === 3) {
            Log::notice('Comunicaciones: politica clasifico nivel 3', [
                'solicitud_id' => $envioId,
                'modo' => config('comunicaciones.aprobacion_flexible.modo'),
                'motivos' => $resultado['motivos'],
            ]);
        }
        return $actualizadas ? $resultado : null;
    }

    /**
     * Nivel final = MAX(niveles individuales). No reinterpreta ni flexibiliza
     * las reglas originales por documento, cliente o destinatario.
     * Una evaluacion incompleta provoca bloqueo, nunca una degradacion a nivel 1.
     *
     * @param list<array<string,mixed>> $evaluaciones
     * @return array<string,mixed>
     */
    private function consolidarEvaluacionesDestinatarios(array $evaluaciones): array
    {
        abort_unless(count($evaluaciones) > 0, 409, 'No hay destinatarios evaluados.');
        $masRestrictiva = null;
        $motivos = [];
        $version = null;
        foreach ($evaluaciones as $evaluacion) {
            abort_unless(
                is_array($evaluacion)
                && in_array($evaluacion['nivel'] ?? null, [1, 2, 3], true)
                && isset($evaluacion['metodo'], $evaluacion['version_politica'])
                && is_string($evaluacion['metodo'])
                && is_string($evaluacion['version_politica'])
                && $evaluacion['version_politica'] !== ''
                && isset($evaluacion['motivos']) && is_array($evaluacion['motivos']),
                409,
                'Una evaluacion de destinatario no es valida.'
            );
            if ($version === null) {
                $version = $evaluacion['version_politica'];
            }
            abort_unless(
                hash_equals($version, $evaluacion['version_politica']),
                409,
                'Las versiones de politica no coinciden.'
            );
            $reemplazar = $masRestrictiva === null
                || $evaluacion['nivel'] > $masRestrictiva['nivel']
                || ($evaluacion['nivel'] === $masRestrictiva['nivel']
                    && $evaluacion['metodo'] === 'web'
                    && $masRestrictiva['metodo'] !== 'web');
            if ($reemplazar) {
                $masRestrictiva = $evaluacion;
            }
            foreach ($evaluacion['motivos'] as $motivo) {
                if (is_string($motivo) && $motivo !== '') {
                    $motivos[] = $motivo;
                }
            }
        }
        $motivos = array_values(array_unique($motivos));
        if ($masRestrictiva['nivel'] !== 1) {
            // Motivos de otras direcciones no convierten un nivel 2/3 en rapido.
            $motivos = array_values(array_diff($motivos, ['CONFIRMACION_RAPIDA_ELEGIBLE']));
        }
        $masRestrictiva['motivos'] = $motivos;
        return $masRestrictiva;
    }

    /** Coincidencia EXACTA. No admite dominios parecidos ni subdominios implicitos. */
    private function esInterno(string $correo, array $dominios): bool
    {
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $pos = strrpos($correo, '@');
        $dominio = strtolower(substr($correo, $pos + 1));
        foreach ($dominios as $permitido) {
            if ($dominio === strtolower(trim((string) $permitido))) {
                return true;
            }
        }
        return false;
    }
}
