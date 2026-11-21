<?php

namespace App\Services\Comunicaciones\Adaptadores;

use App\Models\User;
use App\Services\Comunicaciones\Contratos\DocumentoAdjuntable;
use App\Services\Comunicaciones\DTO\AdjuntoDocumento;
use App\Services\Comunicaciones\DTO\ContextoDocumento;
use App\Services\Comunicaciones\DTO\DescriptorDocumento;
use App\Services\Comunicaciones\HuellaDocumento;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Adjunta los bytes originales almacenados, sin regenerar ni alterar firmas del PDF. */
final class CertificadoCalibracionAdapter implements DocumentoAdjuntable
{
    private function cargar(User $user, string $ref): array
    {
        abort_unless(preg_match('/\A[1-9][0-9]{0,17}\z/D', $ref) && filter_var($ref, FILTER_VALIDATE_INT), 422, 'Usa el ID interno del archivo de certificado.');
        $roles = $user->roles->pluck('name')->all();
        abort_if($user->deleted_at !== null || (bool) $user->is_blocked, 403, 'Usuario no habilitado.');
        abort_if(array_intersect($roles, config('mcp.certificaciones_roles_bloqueados', ['Servicio Tecnico', 'Area de Almacen'])), 403, 'Sin acceso a certificaciones.');
        abort_unless(array_intersect($roles, array_merge(config('mcp.certificaciones_roles', []), config('mcp.roles_acceso_total', ['Gerencia']))), 403, 'Sin acceso a certificaciones.');
        $f = DB::table('tb_certificado_archivo')->where('id_archivo', (int) $ref)->first();
        abort_unless($f, 404, 'Certificado no encontrado.');
        $s = DB::table('tb_certificado')->where('idCertificado', $f->id_certificado)->where('estado_soli', 1)->first();
        abort_unless($s && $s->estadoSolicitud === 'Guardada', 404, 'Certificado no disponible para envío.');
        abort_unless(DB::table('clientes')->where('id', $s->idCliente)->where('estado_eliminado', 1)->exists(), 404, 'Cliente no disponible.');
        $raw = (string) $s->fechaCaducidad;
        try {
            $fecha = str_contains($raw, '/') ? CarbonImmutable::createFromFormat('!d/m/Y', $raw, 'America/Lima') : CarbonImmutable::createFromFormat('!Y-m-d', $raw, 'America/Lima');
            $valida = $fecha && $fecha->format(str_contains($raw, '/') ? 'd/m/Y' : 'Y-m-d') === $raw;
        } catch (\Throwable $e) {
            $valida = false;
        }
        abort_unless($valida && $fecha->greaterThanOrEqualTo(CarbonImmutable::now('America/Lima')->startOfDay()), 422, 'Certificado vencido o sin caducidad válida.');
        abort_if(DB::table('tb_certificado as h')->join('tb_certificado_archivo as a', 'a.id_certificado', '=', 'h.idCertificado')
            ->where('h.parent_solicitud_id', $s->idCertificado)->exists(), 422, 'La renovación ya tiene certificados; selecciona el documento vigente.');
        $disk = Storage::disk('certificados');
        $base = realpath($disk->path(''));
        $file = realpath($disk->path($f->ruta));
        abort_unless($base && $file && str_starts_with($file, $base.DIRECTORY_SEPARATOR) && is_file($file), 404, 'Archivo no disponible.');
        $max = min(8388608, (int) config('comunicaciones.tipos.certificado_calibracion.max_bytes', 8388608));
        abort_unless(filesize($file) > 0 && filesize($file) <= $max, 422, 'PDF excede el tamaño permitido para correo.');
        $bytes = file_get_contents($file, false, null, 0, $max + 1);
        abort_unless(is_string($bytes) && strlen($bytes) <= $max && str_starts_with($bytes, '%PDF-')
            && (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) === 'application/pdf', 422, 'PDF no válido.');

        return [$f, $s, $bytes];
    }

    public function describir(User $usuario, string $referencia, ContextoDocumento $contexto): DescriptorDocumento
    {
        [$f, $s, $bytes] = $this->cargar($usuario, $referencia);

        return new DescriptorDocumento('Certificado de calibración #'.$f->id_archivo, 'certificado-'.$f->id_archivo.'.pdf', 'application/pdf',
            HuellaDocumento::calcular(['archivo' => (array) $f, 'solicitud' => (array) $s,
                'contenido_sha256' => hash('sha256', $bytes)], 'certificado_original_v1'));
    }

    public function generar(User $usuario, string $referencia, ContextoDocumento $contexto): AdjuntoDocumento
    {
        [$f, $s, $bytes] = $this->cargar($usuario, $referencia);

        return new AdjuntoDocumento('certificado-'.$f->id_archivo.'.pdf', 'application/pdf', $bytes);
    }
}
