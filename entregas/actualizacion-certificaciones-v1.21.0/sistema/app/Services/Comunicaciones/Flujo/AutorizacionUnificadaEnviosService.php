<?php

declare(strict_types=1);

namespace App\Services\Comunicaciones\Flujo;

use App\Jobs\Comunicaciones\EnviarDocumentoJob;
use App\Models\Comunicaciones\CorreoConexion;
use App\Models\Comunicaciones\EnvioAprobacion;
use App\Models\Comunicaciones\EnvioDocumento;
use App\Models\Comunicaciones\EnvioEvento;
use App\Models\User;
use App\Services\Comunicaciones\Aprobaciones\EvaluadorSombraEnviosService;
use App\Services\Comunicaciones\Aprobaciones\HuellaContenidoAprobacion;
use App\Services\Comunicaciones\Aprobaciones\PoliticaAprobacionEnvio;
use App\Services\Comunicaciones\Correo\PoliticaCuentaCorreo;
use App\Services\Comunicaciones\Correo\PoliticaDestinatariosEnvio;
use App\Services\Comunicaciones\DTO\ContextoDocumento;
use App\Services\Comunicaciones\RegistroDocumentos;
use Illuminate\Support\Facades\DB;

/**
 * Punto UNICO de autorizacion de correos reales: web, agente y futura MCP App.
 * No genera PDF ni llama a SMTP; solamente valida y encola UNA vez.
 * Nunca se invoca desde la ruta de simulaciones de la fase 5.
 */
final class AutorizacionUnificadaEnviosService
{
    public function __construct(
        private readonly RegistroDocumentos $documentos,
        private readonly PoliticaCuentaCorreo $politicaCorreo,
        private readonly EvaluadorSombraEnviosService $evaluador
    ) {}

    public function aprobarWeb(User $actor, int $solicitudId): array
    {
        return $this->autorizar($actor, $solicitudId, 'web', null);
    }

    public function aprobarAgente(User $actor, int $solicitudId, string $resumenSha256): array
    {
        abort_unless(preg_match('/\A[a-f0-9]{64}\z/D', $resumenSha256) === 1,
            422, 'La referencia del resumen es invalida.');
        return $this->autorizar($actor, $solicitudId, 'agente_conversacional', $resumenSha256);
    }

    /** Preparado para la futura tarjeta autenticada: no exponer como API MCP sin autenticacion web propia. */
    public function aprobarMcpAppAutenticada(User $actor, int $solicitudId, string $resumenSha256): array
    {
        abort_unless(preg_match('/\A[a-f0-9]{64}\z/D', $resumenSha256) === 1, 422);
        return $this->autorizar($actor, $solicitudId, 'mcp_app', $resumenSha256);
    }

    private function autorizar(User $solicitante, int $id, string $metodo, ?string $resumenSha256): array
    {
        abort_unless((bool) config('comunicaciones.envios_habilitados', false),
            503, 'Los envios reales estan deshabilitados.');
        $rapida = (string) config('comunicaciones.aprobacion_flexible.modo', 'desactivado') === 'rapida';
        if ($metodo === 'web') {
            abort_unless((bool) config('comunicaciones.smtp.aprobacion_web_habilitada', false),
                503, 'La aprobacion web esta deshabilitada.');
        } else {
            abort_unless($rapida && (bool) config('comunicaciones.aprobacion_flexible.rapida_habilitada', false),
                503, 'La confirmacion rapida esta deshabilitada.');
        }
        abort_unless($id > 0, 422, 'Solicitud invalida.');

        return DB::transaction(function () use ($solicitante, $id, $metodo, $resumenSha256, $rapida): array {
            // Mantener el orden de bloqueos usuario -> envio -> conexion de fase 6.
            $fila = DB::table('users')->where('id', $solicitante->id)->lockForUpdate()->first(['id']);
            abort_if(!$fila, 403, 'Usuario no disponible.');
            $usuario = User::query()->whereKey($solicitante->id)->first();
            abort_if(!$usuario || $usuario->deleted_at !== null || (bool) $usuario->is_blocked,
                403, 'Usuario no habilitado.');
            $remitente = $this->politicaCorreo->buzon($usuario);
            $envio = EnvioDocumento::query()->whereKey($id)->where('user_id', $usuario->id)
                ->lockForUpdate()->first();
            abort_if(!$envio, 404, 'Solicitud no encontrada.');
            abort_unless($envio->proposito === 'envio_real' && $envio->estado === 'preparado',
                409, 'Solicitud ya autorizada, vencida o no disponible.');
            if (!$envio->confirmacion_vence_at || $envio->confirmacion_vence_at->isPast()) {
                $envio->estado = 'vencido';
                $envio->save();
                $this->evento($envio, $usuario, 'vencido', 'preparado', 'vencido');
                return ['id' => $id, 'estado' => 'vencido', 'mensaje' => 'La solicitud vencio. Prepara otra.'];
            }
            abort_unless(hash_equals($remitente, (string) $envio->remitente), 409,
                'El correo corporativo cambio.');
            $conexion = CorreoConexion::query()->where('user_id', $usuario->id)
                ->lockForUpdate()->first();
            abort_unless($conexion && (int) $conexion->id === (int) $envio->conexion_id
                && $conexion->estado === 'activa' && $conexion->verificada_at !== null
                && strtolower(trim((string) $conexion->correo_corporativo)) === $remitente
                && $conexion->getRawOriginal('credencial_cifrada') !== null,
                409, 'La conexion de correo ya no esta activa y verificada.');
            $esperado = TokenConfirmacion::crear((int) $usuario->id, (int) $envio->id,
                (string) $envio->idempotency_key, (int) $conexion->id,
                (int) $conexion->version_credencial, (string) config('app.key'));
            abort_unless(hash_equals((string) $envio->confirmacion_token_hash,
                TokenConfirmacion::hashAlmacenado($esperado)), 409,
                'La credencial fue modificada. Prepara otra solicitud.');
            PoliticaDestinatariosEnvio::validar((string) $envio->destinatario);

            $adjuntos = $envio->adjuntos()->get();
            abort_if($adjuntos->isEmpty(), 409, 'La solicitud no tiene documentos.');
            foreach ($adjuntos as $adjunto) {
                $ctx = new ContextoDocumento((string) $adjunto->contexto_fecha_iso);
                $descriptor = $this->documentos->describir($usuario,
                    (string) $adjunto->documento_tipo, (string) $adjunto->documento_referencia, $ctx);
                if (!hash_equals((string) $adjunto->huella_sha256, $descriptor->huellaSha256)
                    || $descriptor->titulo !== $adjunto->documento_titulo
                    || $descriptor->nombreArchivo !== $adjunto->nombre_archivo
                    || $descriptor->mime !== $adjunto->mime) {
                    $envio->estado = 'documento_cambiado';
                    $envio->save();
                    $this->evento($envio, $usuario, 'documento_cambiado', 'preparado', 'documento_cambiado');
                    return ['id' => $id, 'estado' => 'documento_cambiado',
                        'mensaje' => 'El documento cambio. Prepara una solicitud nueva.'];
                }
            }

            $gruposCert = app(\App\Services\Comunicaciones\Multiples\DestinatariosEnvioRepository::class)->obtener($envio);
            $esCert = app(\App\Services\Comunicaciones\Correo\DistribucionCertificados::class)->validar(
                $adjuntos->map(fn ($a) => ['tipo' => $a->documento_tipo, 'referencia' => $a->documento_referencia])->all(),
                array_merge(...array_values($gruposCert)));
            abort_if($esCert && $metodo !== 'web', 403, 'Los certificados requieren aprobación web.');

            $huellaActual = HuellaContenidoAprobacion::calcular($envio);
            if ($rapida) {
                // Exigir preparacion nueva con politica capturada EN modo rapido; las
                // preparaciones anteriores en modo sombra no son aptas para aprobar.
                $motivos = json_decode((string) $envio->politica_motivos, true);
                $marcada = is_array($motivos) && in_array('CAPTURADA_MODO_RAPIDA', $motivos, true);
                abort_unless($marcada && $envio->politica_evaluada_at !== null
                    && in_array((int) $envio->politica_nivel, [1, 2, 3], true)
                    && (string) $envio->politica_version === PoliticaAprobacionEnvio::VERSION
                    && preg_match('/\A[a-f0-9]{64}\z/D', (string) $envio->politica_contenido_sha256) === 1
                    && hash_equals((string) $envio->politica_contenido_sha256, $huellaActual),
                    409, 'Politica o contenido no vigentes. Prepara otra solicitud.');
                $nivelPreparado = (int) $envio->politica_nivel;
                abort_unless($nivelPreparado !== 3, 403, 'La politica prohibe este envio.');
                // Consultar CRM, documento, permisos y remitente nuevamente. Si ahora
                // exige nivel 2, nunca degradar la aprobacion a nivel 1.
                $actual = $this->evaluador->evaluarActual($envio, $usuario);
                abort_unless(($actual['permitido'] ?? false) === true
                    && (int) ($actual['nivel'] ?? 3) !== 3, 403,
                    'El envio ya no cumple la politica de distribucion.');
                if ($metodo !== 'web') {
                    abort_unless($nivelPreparado === 1 && (int) $actual['nivel'] === 1
                        && (string) $envio->politica_metodo === 'agente',
                        409, 'La solicitud requiere aprobacion web.');
                }
            }
            if ($metodo !== 'web') {
                abort_unless($resumenSha256 !== null
                    && hash_equals($huellaActual, $resumenSha256), 409,
                    'El resumen no coincide. Vuelve a revisarlo.');
            }

            // Guardado atomico + unicidad SQL envio_id en mcp_envio_aprobaciones.
            $a = new EnvioAprobacion();
            $a->envio_id = $envio->id;
            $a->actor_user_id = $usuario->id;
            $a->metodo = $metodo;
            $a->nivel = $rapida ? (int) $envio->politica_nivel : 2;
            $a->evidencia_tipo = $metodo === 'web' ? 'sesion_web_csrf'
                : ($metodo === 'mcp_app' ? 'interfaz_autenticada' : 'llamada_mcp_autenticada');
            $a->contenido_sha256 = $huellaActual;
            $a->politica_version = $rapida ? PoliticaAprobacionEnvio::VERSION : 'legacy_fase6';
            $a->aprobado_at = now();
            $a->created_at = now();
            $a->save();

            $envio->estado = 'encolado';
            $envio->confirmado_at = now();
            $envio->encolado_at = now();
            $envio->save();
            $this->evento($envio, $usuario, $metodo === 'web' ? 'aprobado_web' : 'aprobado_agente',
                'preparado', 'encolado');
            DB::afterCommit(static function () use ($id): void {
                EnviarDocumentoJob::dispatch($id)->onConnection('database')->onQueue('correos');
            });
            return ['id' => $envio->id, 'estado' => 'encolado',
                'metodo' => $metodo,
                'mensaje' => 'Solicitud autorizada y encolada. No implica entrega al destinatario.'];
        }, 3);
    }

    private function evento(EnvioDocumento $envio, User $actor, string $evento,
        ?string $anterior, string $nuevo): void
    {
        $fila = new EnvioEvento();
        $fila->envio_id = $envio->id;
        $fila->actor_user_id = $actor->id;
        $fila->evento = $evento;
        $fila->estado_anterior = $anterior;
        $fila->estado_nuevo = $nuevo;
        $fila->codigo = null;
        $fila->detalle_resumen = null;
        $fila->created_at = now();
        $fila->save();
    }
}
