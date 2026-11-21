<?php

declare(strict_types=1);

namespace App\Services\Comunicaciones;

use App\Models\User;
use App\Services\Comunicaciones\Contratos\DocumentoAdjuntable;
use App\Services\Comunicaciones\DTO\AdjuntoDocumento;
use App\Services\Comunicaciones\DTO\ContextoDocumento;
use App\Services\Comunicaciones\DTO\DescriptorDocumento;
use Closure;
use DomainException;
use InvalidArgumentException;
use LogicException;

/**
 * Lista BLANCA de adaptadores. Nunca recibe clase, URL, ruta ni disco del agente.
 * Esta fase NO expone rutas MCP ni puede enviar correo.
 */
final class RegistroDocumentos
{
    private Closure $resolver;

    /** @param array<string, array<string, mixed>> $tipos */
    public function __construct(
        private array $tipos,
        ?Closure $resolver = null,
        private bool $enviosHabilitados = false,
        private int $limiteGlobalBytes = 8388608,
        private bool $preparacionesHabilitadas = false
    )
    {
        $this->resolver = $resolver ?? static fn (string $clase): object => app($clase);
    }

    /** @return list<string> */
    public function disponibles(): array
    {
        if (!$this->enviosHabilitados && !$this->preparacionesHabilitadas) {
            return [];
        }
        $resultado = [];
        foreach ($this->tipos as $tipo => $definicion) {
            if (is_array($definicion) && ($definicion['habilitado'] ?? false) === true) {
                $resultado[] = (string) $tipo;
            }
        }
        sort($resultado, SORT_STRING);
        return $resultado;
    }

    public function describir(
        User $usuario,
        string $tipo,
        string $referencia,
        ContextoDocumento $contexto
    ): DescriptorDocumento {
        [$adaptador, $definicion] = $this->resolverDocumento($usuario, $tipo, $referencia, false);
        $descriptor = $adaptador->describir($usuario, $referencia, $contexto);
        $this->validarDescriptor($descriptor, $definicion);
        return $descriptor;
    }

    /**
     * Para el worker, despues de confirmar la misma solicitud.
     * Revalida permisos, huella, metadatos y tamano ANTES de obtener el adjunto.
     * Vuelve a calcular huella despues de generarlo para detectar cambios.
     */
    public function generarVerificado(
        User $usuario,
        string $tipo,
        string $referencia,
        ContextoDocumento $contexto,
        string $huellaEsperada
    ): AdjuntoDocumento {
        if (!preg_match('/\A[a-f0-9]{64}\z/D', $huellaEsperada)) {
            throw new InvalidArgumentException('Huella esperada no valida.');
        }
        [$adaptador, $definicion] = $this->resolverDocumento($usuario, $tipo, $referencia, true);
        $antes = $adaptador->describir($usuario, $referencia, $contexto);
        $this->validarDescriptor($antes, $definicion);
        if (!hash_equals($huellaEsperada, $antes->huellaSha256)) {
            throw new DomainException('El documento cambio; solicita nueva confirmacion.');
        }
        $adjunto = $adaptador->generar($usuario, $referencia, $contexto);
        if ($adjunto->mime !== $antes->mime || $adjunto->nombreArchivo !== $antes->nombreArchivo) {
            throw new DomainException('El nombre o formato del documento cambio.');
        }
        $maxBytes = min($this->limiteGlobalBytes, (int) ($definicion['max_bytes'] ?? 0));
        if ($maxBytes < 1 || $adjunto->bytes() > $maxBytes) {
            throw new DomainException('El archivo excede el limite configurado.');
        }
        $despues = $adaptador->describir($usuario, $referencia, $contexto);
        $this->validarDescriptor($despues, $definicion);
        if (!hash_equals($huellaEsperada, $despues->huellaSha256)) {
            throw new DomainException('El documento cambio durante su generacion.');
        }
        return $adjunto;
    }

    /** @return array{0: DocumentoAdjuntable, 1: array<string,mixed>} */
    private function resolverDocumento(User $usuario, string $tipo, string $referencia, bool $generar): array
    {
        if ($generar && !$this->enviosHabilitados) {
            throw new DomainException('El envio real no esta habilitado.');
        }
        if (!$generar && !$this->enviosHabilitados && !$this->preparacionesHabilitadas) {
            throw new DomainException('El modulo de envios no esta habilitado.');
        }
        if (!preg_match('/\A[a-z][a-z0-9_]{1,63}\z/D', $tipo)) {
            throw new InvalidArgumentException('Tipo de documento no valido.');
        }
        // Referencia a ID/UUID o un folio opaco PREVIAMENTE emitido por el modulo.
        if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,79}\z/D', $referencia)) {
            throw new InvalidArgumentException('Referencia de documento no valida.');
        }
        $definicion = $this->tipos[$tipo] ?? null;
        if (!is_array($definicion) || ($definicion['habilitado'] ?? false) !== true) {
            throw new DomainException('Tipo de documento no disponible para envio.');
        }
        $permisoGlobal = (string) ($definicion['permiso_global'] ?? 'Enviar documentos por correo');
        $permisoTipo = (string) ($definicion['permiso'] ?? '');
        if ($permisoTipo === '' || $permisoGlobal === '' || !$usuario->can($permisoGlobal)
            || !$usuario->can($permisoTipo)) {
            throw new DomainException('No tienes permiso para enviar este tipo de documento.');
        }
        $clase = $definicion['adaptador'] ?? null;
        if (!is_string($clase) || $clase === '') {
            throw new LogicException('Adaptador documental no configurado.');
        }
        $adaptador = ($this->resolver)($clase);
        if (!$adaptador instanceof DocumentoAdjuntable) {
            throw new LogicException('El adaptador no implementa DocumentoAdjuntable.');
        }
        return [$adaptador, $definicion];
    }

    /** @param array<string, mixed> $definicion */
    private function validarDescriptor(DescriptorDocumento $descriptor, array $definicion): void
    {
        $mimes = $definicion['mime_permitidos'] ?? [];
        if (!is_array($mimes) || !in_array($descriptor->mime, $mimes, true)) {
            throw new DomainException('El formato del documento no esta autorizado.');
        }
        $extensiones = [
            'application/pdf' => 'pdf',
            'text/csv' => 'csv',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        ];
        $extension = $extensiones[$descriptor->mime] ?? null;
        if ($extension === null || strtolower(pathinfo($descriptor->nombreArchivo, PATHINFO_EXTENSION)) !== $extension) {
            throw new DomainException('La extension no coincide con el formato permitido.');
        }
    }
}
