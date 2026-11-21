<?php

namespace App\Http\Controllers\Mcp;

use App\Services\Certificaciones\CoincidenciaCertificado;
use App\Services\Certificaciones\PortalCertificados;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class McpCertificacionesImportacionController extends McpCertificacionesEscrituraController
{
    public function portales(Request $r)
    {
        $this->escritura($r, 'subir');
        $lista = [];
        foreach (config('certificaciones_portales.portales', []) as $key => $cfg) {
            if (($cfg['habilitado'] ?? false) === true && is_subclass_of($cfg['adaptador'] ?? '', PortalCertificados::class)) {
                $lista[] = ['portal' => $key, 'nombre' => $cfg['nombre'] ?? $key];
            }
        }

        return response()->json(['data' => $lista, 'max_lote' => min(10, (int) config('certificaciones_portales.max_lote', 10)),
            'nota' => $lista ? 'Credenciales administradas fuera del chat.' : 'No hay portal configurado. Se requiere URL, autenticación y adaptador de extracción validado. La carga manual sigue disponible.']);
    }

    public function importar(Request $r)
    {
        $this->escritura($r, 'subir');
        $data = $r->validate(['portal' => 'required|string|max:50', 'confirmado' => 'required|accepted',
            'elementos' => 'required|array|min:1|max:'.max(1, min(10, (int) config('certificaciones_portales.max_lote', 10))),
            'elementos.*' => 'array:referencia,solicitud_id,instrumento_id,serie,version_actual',
            'elementos.*.referencia' => 'required|string|regex:/\A[A-Za-z0-9][A-Za-z0-9_-]{0,79}\z/D|distinct',
            'elementos.*.solicitud_id' => 'required|integer|min:1', 'elementos.*.instrumento_id' => 'required|integer|min:1',
            'elementos.*.serie' => 'required|string|max:255', 'elementos.*.version_actual' => 'required|string|size:64']);
        $cfg = config('certificaciones_portales.portales.'.$data['portal']);
        abort_unless(is_array($cfg) && ($cfg['habilitado'] ?? false) === true, 422, 'Portal no habilitado.');
        $class = $cfg['adaptador'] ?? '';
        abort_unless(is_string($class) && is_subclass_of($class, PortalCertificados::class), 503, 'Falta un adaptador de portal verificado.');
        $provider = app($class);
        // Todas las filas de la misma solicitud deben partir de una sola versión.
        $versions = [];
        foreach ($data['elementos'] as $e) {
            $id = $e['solicitud_id'];
            abort_if(isset($versions[$id]) && $versions[$id] !== $e['version_actual'], 422, 'Versiones distintas para la misma solicitud.');
            $versions[$id] = $e['version_actual'];
        }
        $results = [];
        foreach ($data['elementos'] as $e) {
            $stored = null;
            try {
                $id = (int) $e['solicitud_id'];
                $this->registro($r, $id);
                $previous = $this->anterior($data['portal'], $e);
                if ($previous) {
                    $results[] = ['referencia' => $e['referencia'], 'estado' => 'ya_importado', 'archivo_id' => $previous];

                    continue;
                }
                abort_unless(hash_equals($this->version($id), $versions[$id]), 409, 'La solicitud cambió; consulta nuevamente.');
                try {
                    $pdf = $provider->descargarVerificado($r->user(), $e['referencia']);
                } catch (\Throwable $remote) {
                    throw new \RuntimeException('No se pudo obtener evidencia del portal.');
                }
                $bytes = $pdf['contenido'] ?? null;
                abort_unless(is_string($bytes) && str_starts_with($bytes, '%PDF-')
                    && strlen($bytes) <= min(8 * 1024 * 1024, (int) config('certificaciones_portales.max_bytes', 8388608))
                    && (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) === 'application/pdf', 422, 'El portal no devolvió un PDF válido dentro del límite.');
                $hash = hash('sha256', $bytes);
                $result = DB::transaction(function () use ($r, $id, $e, $data, $pdf, $bytes, $hash, &$stored, &$versions) {
                    $row = $this->bloquear($id);
                    $previous = $this->anterior($data['portal'], $e);
                    if ($previous) {
                        return ['estado' => 'ya_importado', 'archivo_id' => $previous];
                    }
                    abort_unless(hash_equals($this->version($id), $versions[$id]), 409, 'La solicitud cambió durante la descarga.');
                    abort_unless($row->estadoSolicitud === 'Guardada', 422, 'No se adjuntan certificados a Pre-Solicitud.');
                    $instrumento = DB::table('tb_instrumento')->where('id_certificado', $id)->where('id_Instrumento', $e['instrumento_id'])->first();
                    abort_unless($instrumento, 404, 'Instrumento no encontrado.');
                    $documento = DB::table('clientes')->where('id', $row->idCliente)->value('numeroDocumento');
                    app(CoincidenciaCertificado::class)->validar($pdf, $row, $instrumento, $e['serie'], (string) $documento);
                    abort_if(DB::table('tb_certificado_archivo')->where('id_certificado', $id)->where('id_instrumento', $e['instrumento_id'])->where('serie', $e['serie'])->exists(), 409, 'La serie ya tiene archivos; no se sobrescriben.');
                    abort_if(DB::table('mcp_certificado_importaciones')->where('sha256', $hash)->exists(), 409, 'El PDF ya fue importado.');
                    $stored = $id.'/'.$e['instrumento_id'].'/'.Str::uuid().'.pdf';
                    abort_unless(Storage::disk('certificados')->put($stored, $bytes), 500, 'No se pudo almacenar el certificado.');
                    $archivo = DB::table('tb_certificado_archivo')->insertGetId(['id_certificado' => $id, 'id_instrumento' => $e['instrumento_id'],
                        'serie' => $e['serie'], 'nombre_original' => 'certificado-'.preg_replace('/[^A-Za-z0-9_-]/', '_', $pdf['numero']).'.pdf',
                        'ruta' => $stored, 'mime' => 'application/pdf', 'size' => strlen($bytes), 'created_at' => now(), 'updated_at' => now()], 'id_archivo');
                    DB::table('mcp_certificado_importaciones')->insert(['user_id' => $r->user()->id, 'portal' => $data['portal'], 'referencia' => $e['referencia'],
                        'archivo_id' => $archivo, 'sha256' => $hash, 'numero' => $pdf['numero'], 'created_at' => now(), 'updated_at' => now()]);
                    DB::table('tb_certificado')->where('idCertificado', $id)->update(['estadoRenovacion' => 'Recibido', 'updated_at' => now()]);

                    return ['estado' => 'importado', 'archivo_id' => $archivo, 'version_actual' => $this->version($id)];
                });
                $versions[$id] = $result['version_actual'] ?? $versions[$id];
                $stored = null;
                $results[] = ['referencia' => $e['referencia']] + $result;
            } catch (\Throwable $ex) {
                if ($stored) {
                    Storage::disk('certificados')->delete($stored);
                }
                // No devolver errores del proveedor: pueden contener cookies, credenciales o URL privada.
                $reason = $ex instanceof ValidationException ? 'Datos del certificado incompletos o inválidos.'
                    : ($ex instanceof HttpException ? $ex->getMessage() : 'No se pudo descargar, verificar o guardar el certificado.');
                $results[] = ['referencia' => $e['referencia'], 'estado' => 'rechazado', 'motivo' => $reason];
            }
        }
        $this->auditar($r, 'importar_lote', ['cantidad' => count($results)]);

        return response()->json(['resultados' => $results, 'nota' => 'Cada archivo se procesa en su transacción; un rechazo no revierte los ya importados.']);
    }

    private function anterior(string $portal, array $e): ?int
    {
        $old = DB::table('mcp_certificado_importaciones')->where('portal', $portal)->where('referencia', $e['referencia'])->first();
        if (! $old) {
            return null;
        }
        $same = DB::table('tb_certificado_archivo')->where('id_archivo', $old->archivo_id)
            ->where('id_certificado', $e['solicitud_id'])->where('id_instrumento', $e['instrumento_id'])->where('serie', $e['serie'])->exists();
        abort_unless($same, 409, 'La referencia ya fue importada a otro destino.');

        return (int) $old->archivo_id;
    }
}
