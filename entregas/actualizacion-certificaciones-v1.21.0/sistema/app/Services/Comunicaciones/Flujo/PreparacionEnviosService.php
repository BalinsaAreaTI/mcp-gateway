<?php

declare(strict_types=1);

namespace App\Services\Comunicaciones\Flujo;

use App\Models\Comunicaciones\CorreoConexion;
use App\Models\Comunicaciones\EnvioAdjunto;
use App\Models\Comunicaciones\EnvioDocumento;
use App\Models\Comunicaciones\EnvioEvento;
use App\Models\User;
use App\Services\Comunicaciones\Correo\PoliticaCuentaCorreo;
use App\Services\Comunicaciones\Aprobaciones\EvaluadorSombraEnviosService;
use App\Services\Comunicaciones\Correo\PoliticaDestinatariosEnvio;
use App\Services\Comunicaciones\DTO\ContextoDocumento;
use App\Services\Comunicaciones\RegistroDocumentos;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * FASE 5: prepara, confirma y consulta. No envia correo y no crea jobs.
 * Las filas 'confirmado_sin_envio' son inertes incluso al instalar fase 6.
 * No exponer directamente como herramienta sin una politica de consentimiento.
 */
final class PreparacionEnviosService
{
    public function __construct(
        private readonly RegistroDocumentos $documentos,
        private readonly PoliticaCuentaCorreo $politicaCorreo
    ) {}

    /** @param array<string,mixed> $entrada */
    public function preparar(User $solicitante, array $entrada): array
    {
        abort_unless((bool) config('comunicaciones.flujo.preparaciones_habilitadas', false),
            503, 'La preparacion de correos aun no esta habilitada.');

        $max = max(1, min(5, (int) config('comunicaciones.flujo.max_adjuntos', 3)));
        $datos = DatosPreparacion::normalizar($entrada, $max);
        // Solo SOLICITUDES NUEVAS pueden marcarse reales. Las de fase 5 seguiran inertes.
        $proposito = (bool) config('comunicaciones.envios_habilitados', false)
            && (bool) config('comunicaciones.smtp.solicitudes_reales_habilitadas', false)
            ? 'envio_real' : 'simulacion';
        if ($proposito === 'envio_real') {
            PoliticaDestinatariosEnvio::validar($datos['destinatario']);
        }
        $usuario = $this->usuarioActual($solicitante->id);
        $remitente = $this->politicaCorreo->buzon($usuario);
        $conexion = $this->conexionActiva($usuario, $remitente);
        $contexto = ContextoDocumento::ahoraLima();
        $descriptores = [];
        foreach ($datos['adjuntos'] as $i => $item) {
            $descriptores[] = [
                'posicion' => $i + 1,
                'tipo' => $item['tipo'],
                'referencia' => $item['referencia'],
                'descriptor' => $this->documentos->describir(
                    $usuario, $item['tipo'], $item['referencia'], $contexto
                ),
            ];
        }
        app(\App\Services\Comunicaciones\Correo\DistribucionCertificados::class)->validar($datos['adjuntos'], [$datos['destinatario']]);
        $claveIdempotencia = TokenConfirmacion::idempotencia(
            (int) $usuario->id, $datos['clave_idempotencia']
        );
        $appKey = $this->appKey();

        $respuesta = DB::transaction(function () use ($usuario, $remitente, $datos, $descriptores,
            $contexto, $claveIdempotencia, $appKey, $proposito): array {
            $this->bloquearUsuario((int) $usuario->id);
            $actual = $this->usuarioActual((int) $usuario->id);
            abort_unless($this->politicaCorreo->buzon($actual) === $remitente,
                409, 'La identidad del remitente cambio.');
            $conexion = $this->conexionActiva($actual, $remitente, true);
            $existente = EnvioDocumento::query()->where('idempotency_key', $claveIdempotencia)
                ->lockForUpdate()->first();
            if ($existente) {
                abort_unless((int) $existente->user_id === (int) $actual->id, 409);
                abort_unless($this->coincide($existente, $datos, $descriptores, $remitente, $proposito)
                    && $existente->estado === 'preparado'
                    && $existente->confirmacion_vence_at->isFuture(),
                    409, 'La clave ya fue usada o la solicitud cambio. Inicia una nueva preparacion.');
                $token = $this->token($existente, $conexion, $appKey);
                abort_unless(hash_equals((string) $existente->confirmacion_token_hash,
                    TokenConfirmacion::hashAlmacenado($token)),
                    409, 'La conexion de correo cambio; crea una nueva solicitud.');
                return $this->respuestaPreparada($existente, $token);
            }
            $limite = max(1, (int) config('comunicaciones.flujo.max_preparaciones_activas', 5));
            $activas = EnvioDocumento::query()->where('user_id', $actual->id)
                ->where('estado', 'preparado')->where('confirmacion_vence_at', '>', now())->count();
            abort_if($activas >= $limite, 429, 'Demasiadas solicitudes pendientes de confirmar.');

            $envio = new EnvioDocumento();
            $envio->user_id = $actual->id;
            $envio->conexion_id = $conexion->id;
            $envio->canal = 'email';
            $envio->proposito = $proposito;
            $envio->remitente = $remitente;
            $envio->destinatario = $datos['destinatario'];
            $envio->asunto = $datos['asunto'];
            $envio->mensaje = $datos['mensaje'];
            $envio->estado = 'preparado';
            $envio->idempotency_key = $claveIdempotencia;
            $envio->confirmacion_vence_at = now()->addMinutes(
                max(1, min(30, (int) config('comunicaciones.minutos_confirmacion', 10)))
            );
            $envio->confirmacion_token_hash = null;
            $envio->save();

            foreach ($descriptores as $item) {
                $dto = $item['descriptor'];
                $adjunto = new EnvioAdjunto();
                $adjunto->envio_id = $envio->id;
                $adjunto->posicion = $item['posicion'];
                $adjunto->documento_tipo = $item['tipo'];
                $adjunto->documento_referencia = $item['referencia'];
                $adjunto->documento_titulo = $dto->titulo;
                $adjunto->nombre_archivo = $dto->nombreArchivo;
                $adjunto->mime = $dto->mime;
                $adjunto->huella_sha256 = $dto->huellaSha256;
                $adjunto->contexto_fecha_iso = $contexto->fechaIso;
                $adjunto->save();
            }
            $token = $this->token($envio, $conexion, $appKey);
            $envio->confirmacion_token_hash = TokenConfirmacion::hashAlmacenado($token);
            $envio->save();
            $this->evento($envio, $actual, 'preparado', null, 'preparado');
            return $this->respuestaPreparada($envio, $token);
        }, 3);

        // Observacion POST-COMMIT: nunca puede impedir una preparacion exitosa.
        // No se ejecuta dentro de la transaccion ni cambia el mecanismo de aprobacion.
        try {
            if (in_array((string) config('comunicaciones.aprobacion_flexible.modo', 'desactivado'), ['sombra', 'rapida'], true)) {
                app(EvaluadorSombraEnviosService::class)->intentar((int) $respuesta['solicitud_id'], (int) $usuario->id);
            }
        } catch (\Throwable $e) {
            // Incluye fallos de resolucion del contenedor: no romper el envio anterior.
            try {
                Log::warning('Comunicaciones: no se pudo iniciar evaluador sombra', [
                    'solicitud_id' => (int) $respuesta['solicitud_id'],
                    'error_tipo' => get_class($e),
                ]);
            } catch (\Throwable $ignorado) {
                // El diagnostico tampoco debe impedir la preparacion.
            }
        }
        // El MCP necesita ver el contenido exacto y la huella que confirma.
        // Nunca habilitar la accion si la politica no se evaluo o no es nivel 1.
        if (config('comunicaciones.aprobacion_flexible.modo') === 'rapida'
            && ($respuesta['proposito'] ?? null) === 'envio_real') {
            $evaluado = EnvioDocumento::query()->whereKey((int) $respuesta['solicitud_id'])
                ->where('user_id', $usuario->id)->first();
            if ($evaluado) {
                $respuesta['politica_nivel'] = $evaluado->politica_nivel === null
                    ? null : (int) $evaluado->politica_nivel;
                $respuesta['politica_metodo'] = $evaluado->politica_metodo;
                $respuesta['confirmacion_rapida_disponible'] =
                    (bool) config('comunicaciones.aprobacion_flexible.rapida_habilitada', false)
                    && (int) $evaluado->politica_nivel === 1
                    && (string) $evaluado->politica_metodo === 'agente'
                    && is_string($evaluado->politica_contenido_sha256)
                    && strlen($evaluado->politica_contenido_sha256) === 64
                    && str_contains((string) $evaluado->politica_motivos, 'CAPTURADA_MODO_RAPIDA');
                $respuesta['nota'] = $respuesta['confirmacion_rapida_disponible']
                    ? 'Solicitud nivel 1. Muestra De/Para/Asunto/Mensaje/Adjuntos completos. '
                      . 'Solicita confirmacion EXPLICITA posterior del empleado; usa la herramienta '
                      . 'de revision antes de confirmar. La llamada MCP no es prueba humana independiente.'
                    : 'Esta solicitud requiere aprobacion web o no tiene clasificacion apta para nivel 1.';
            }
        }
        return $respuesta;
    }

    public function confirmar(User $solicitante, int $envioId, string $token): array
    {
        abort_unless((bool) config('comunicaciones.flujo.confirmaciones_fase5_habilitadas', false),
            503, 'Las confirmaciones de prueba aun no estan habilitadas.');
        abort_unless($envioId > 0 && preg_match('/\A[a-f0-9]{64}\z/D', $token) === 1,
            422, 'Datos de confirmacion invalidos.');
        $appKey = $this->appKey();

        return DB::transaction(function () use ($solicitante, $envioId, $token, $appKey): array {
            $this->bloquearUsuario((int) $solicitante->id);
            $usuario = $this->usuarioActual((int) $solicitante->id);
            $remitente = $this->politicaCorreo->buzon($usuario);
            $envio = EnvioDocumento::query()->whereKey($envioId)
                ->where('user_id', $usuario->id)->lockForUpdate()->first();
            abort_if(!$envio, 404, 'No existe esta solicitud para tu usuario.');
            abort_unless($envio->proposito === 'simulacion', 409,
                'La solicitud real solo puede aprobarse desde la sesion web de Balinsa.');
            abort_unless($envio->estado === 'preparado', 409,
                'La solicitud ya fue confirmada, vencio o fue invalidada.');

            if (!$envio->confirmacion_vence_at || $envio->confirmacion_vence_at->isPast()) {
                $envio->estado = 'vencido';
                $envio->save();
                $this->evento($envio, $usuario, 'vencido', 'preparado', 'vencido');
                return ['solicitud_id' => $envio->id, 'estado' => 'vencido',
                    'codigo_http' => 409, 'mensaje' => 'La solicitud vencio; prepara una nueva.'];
            }
            $conexion = $this->conexionActiva($usuario, $remitente, true);
            abort_unless((int) $envio->conexion_id === (int) $conexion->id
                && hash_equals((string) $envio->remitente, $remitente),
                409, 'El buzon del remitente cambio.');
            $esperado = $this->token($envio, $conexion, $appKey);
            abort_unless(hash_equals($esperado, $token)
                && hash_equals((string) $envio->confirmacion_token_hash,
                    TokenConfirmacion::hashAlmacenado($token)),
                403, 'Confirmacion invalida o credencial de correo reemplazada.');

            $adjuntos = $envio->adjuntos()->get();
            abort_if($adjuntos->isEmpty(), 409, 'La solicitud no contiene documentos.');
            foreach ($adjuntos as $adjunto) {
                $ctx = new ContextoDocumento((string) $adjunto->contexto_fecha_iso);
                $actual = $this->documentos->describir(
                    $usuario, (string) $adjunto->documento_tipo,
                    (string) $adjunto->documento_referencia, $ctx
                );
                if (!hash_equals((string) $adjunto->huella_sha256, $actual->huellaSha256)
                    || $actual->nombreArchivo !== $adjunto->nombre_archivo
                    || $actual->mime !== $adjunto->mime
                    || $actual->titulo !== $adjunto->documento_titulo) {
                    $envio->estado = 'documento_cambiado';
                    $envio->save();
                    $this->evento($envio, $usuario, 'documento_cambiado',
                        'preparado', 'documento_cambiado');
                    return ['solicitud_id' => $envio->id, 'estado' => 'documento_cambiado',
                        'codigo_http' => 409,
                        'mensaje' => 'El documento cambio; revisa y prepara una nueva solicitud.'];
                }
            }

            // Estado deliberadamente inerte: NO jobs, NO SMTP, NO emails.
            // Fase 6 debera agregar OTRO flujo para nuevas confirmaciones.
            $envio->estado = 'confirmado_sin_envio';
            $envio->confirmado_at = now();
            $envio->save();
            $this->evento($envio, $usuario, 'confirmado_sin_envio',
                'preparado', 'confirmado_sin_envio');
            return ['solicitud_id' => $envio->id, 'estado' => 'confirmado_sin_envio',
                'codigo_http' => 200,
                'mensaje' => 'Confirmacion registrada solo para pruebas. No se envio ningun correo.'];
        }, 3);
    }

    public function estado(User $solicitante, int $envioId): array
    {
        $this->usuarioActual((int) $solicitante->id);
        $envio = EnvioDocumento::query()->whereKey($envioId)
            ->where('user_id', $solicitante->id)->first();
        abort_if(!$envio, 404, 'No existe esta solicitud para tu usuario.');
        return $this->respuestaConsulta($envio);
    }

    private function respuestaPreparada(EnvioDocumento $envio, string $token): array
    {
        if ($envio->proposito === 'envio_real') {
            return $this->respuestaConsulta($envio) + [
                'confirmacion_requerida' => true,
                'url_aprobacion_web' => route('comunicaciones.envios.aprobar', ['id' => $envio->id]),
                'nota' => 'No se envio ningun correo. Abre la URL desde tu sesion web de Balinsa '
                    . 'y revisa y aprueba personalmente. El agente NO puede autorizar envios reales.',
            ];
        }
        return $this->respuestaConsulta($envio) + [
            'token_confirmacion' => $token,
            'confirmacion_requerida' => true,
            'nota' => 'Solicitud de SIMULACION. Confirmar no envia ni encola correos.',
        ];
    }

    private function respuestaConsulta(EnvioDocumento $envio): array
    {
        return [
            'solicitud_id' => (int) $envio->id,
            'estado' => (string) $envio->estado,
            'proposito' => (string) $envio->proposito,
            'de' => (string) $envio->remitente,
            'para' => (string) $envio->destinatario,
            'asunto' => (string) $envio->asunto,
            'mensaje' => (string) $envio->mensaje,
            'adjuntos' => $envio->adjuntos()->get()->map(static fn (EnvioAdjunto $a): array => [
                'tipo' => (string) $a->documento_tipo,
                'referencia' => (string) $a->documento_referencia,
                'titulo' => (string) $a->documento_titulo,
                'archivo' => (string) $a->nombre_archivo,
                'mime' => (string) $a->mime,
            ])->all(),
            'vence_at' => $envio->confirmacion_vence_at?->toIso8601String(),
            'smtp_aceptado' => $envio->estado === 'smtp_aceptado',
            'nota_estado' => 'smtp_aceptado solo demuestra aceptacion del servidor, no entrega.',
            'correo_enviado' => $envio->estado === 'smtp_aceptado',
        ];
    }

    /** @param array<string,mixed> $datos @param list<array<string,mixed>> $descriptores */
    private function coincide(EnvioDocumento $envio, array $datos,
        array $descriptores, string $remitente, string $proposito): bool
    {
        if ($envio->proposito !== $proposito || $envio->remitente !== $remitente || $envio->destinatario !== $datos['destinatario']
            || $envio->asunto !== $datos['asunto'] || $envio->mensaje !== $datos['mensaje']) {
            return false;
        }
        $existentes = $envio->adjuntos()->get();
        if ($existentes->count() !== count($descriptores)) {
            return false;
        }
        foreach ($descriptores as $i => $item) {
            $a = $existentes[$i];
            $d = $item['descriptor'];
            if ((int) $a->posicion !== (int) $item['posicion']
                || $a->documento_tipo !== $item['tipo']
                || $a->documento_referencia !== $item['referencia']
                || !hash_equals((string) $a->huella_sha256, $d->huellaSha256)
                || $a->nombre_archivo !== $d->nombreArchivo
                || $a->mime !== $d->mime
                || $a->documento_titulo !== $d->titulo) {
                return false;
            }
        }
        return true;
    }

    private function token(EnvioDocumento $envio, CorreoConexion $conexion, string $appKey): string
    {
        return TokenConfirmacion::crear((int) $envio->user_id,
            (int) $envio->id, (string) $envio->idempotency_key,
            (int) $conexion->id, (int) $conexion->version_credencial, $appKey);
    }

    private function appKey(): string
    {
        $key = (string) config('app.key', '');
        abort_if($key === '', 503, 'APP_KEY no configurada en Laravel.');
        return $key;
    }

    private function bloquearUsuario(int $id): void
    {
        $registro = DB::table('users')->where('id', $id)->lockForUpdate()->first(['id']);
        abort_if(!$registro, 403, 'El usuario ya no esta disponible.');
    }

    private function usuarioActual(int $id): User
    {
        $usuario = User::query()->whereKey($id)->first();
        abort_if(!$usuario || $usuario->deleted_at !== null || (bool) $usuario->is_blocked,
            403, 'Tu cuenta no esta habilitada.');
        return $usuario;
    }

    private function conexionActiva(User $usuario, string $remitente, bool $bloquear = false): CorreoConexion
    {
        $consulta = CorreoConexion::query()->where('user_id', $usuario->id);
        $conexion = ($bloquear ? $consulta->lockForUpdate() : $consulta)->first();
        abort_unless($conexion && $conexion->estado === 'activa'
            && strtolower(trim((string) $conexion->correo_corporativo)) === $remitente
            && $conexion->verificada_at !== null
            && $conexion->getRawOriginal('credencial_cifrada') !== null,
            409, 'Configura y verifica primero tu correo corporativo.');
        return $conexion;
    }

    private function evento(EnvioDocumento $envio, User $usuario, string $tipo,
        ?string $anterior, ?string $nuevo): void
    {
        $evento = new EnvioEvento();
        $evento->envio_id = $envio->id;
        $evento->actor_user_id = $usuario->id;
        $evento->evento = $tipo;
        $evento->estado_anterior = $anterior;
        $evento->estado_nuevo = $nuevo;
        $evento->codigo = null;
        $evento->detalle_resumen = null; // Nunca registrar asunto, mensaje o credenciales.
        $evento->created_at = now();
        $evento->save();
    }
}
