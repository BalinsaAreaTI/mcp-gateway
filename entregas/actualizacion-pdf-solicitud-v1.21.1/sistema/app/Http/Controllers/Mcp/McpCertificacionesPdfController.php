<?php

namespace App\Http\Controllers\Mcp;

use App\Http\Controllers\SolicitudCertificacionController;
use App\Services\CertificacionSolicitudPdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class McpCertificacionesPdfController extends McpCertificacionesArchivosController
{
    public function prepararPdf(Request $r, int $id)
    {
        $this->registro($r, $id);
        $data = $r->validate(['modo' => ['nullable', Rule::in(['ver', 'descargar'])]]);
        $this->auditar($r, 'enlace_pdf_solicitud');

        return response()->json($this->enlace('mcp.certificaciones.solicitud_pdf', ['id' => $id, 'u' => $r->user()->id, 'd' => ($data['modo'] ?? 'ver') === 'descargar' ? 1 : 0]) +
            ['nota' => 'Solicitud de calibración, no certificado emitido. Se genera al abrir el enlace.']);
    }

    public function abrirPdf(Request $r, int $id)
    {
        $this->firma($r);
        $this->registro($r, $id);
        // Reutiliza el proveedor de datos de pantalla DESPUÉS de comprobar acceso.
        $datos = app(SolicitudCertificacionController::class)->detalleSolicitudCertificacion($r, $id)->getData(true);
        abort_unless($datos['general'] ?? null, 404, 'Solicitud no encontrada.');
        $vista = app(CertificacionSolicitudPdf::class)->preparar($datos);

        // Obtener la ruta física del logo.
        $logoPath = public_path(config('certificacion_pdf.logo'));

        // Preparar la imagen para DomPDF.
        $vista['logoBase64'] = null;
        $vista['logoAnchoMm'] = 0;
        $vista['logoAltoMm'] = 0;

        if (is_file($logoPath) && is_readable($logoPath)) {

            $mime = mime_content_type($logoPath);

            if (in_array($mime, ['image/png', 'image/jpeg'], true)) {

                $contenido = file_get_contents($logoPath);

                $dimensiones = getimagesize($logoPath);
                if ($contenido !== false && $dimensiones && $dimensiones[0] > 0 && $dimensiones[1] > 0) {
                    $escala = min(32 / $dimensiones[0], 32 / $dimensiones[1]);
                    $vista['logoAnchoMm'] = $dimensiones[0] * $escala;
                    $vista['logoAltoMm'] = $dimensiones[1] * $escala;
                    $vista['logoBase64'] =
                        'data:' . $mime . ';base64,' .
                        base64_encode($contenido);
                }
            }
        }

        // Registrar errores si no se pudo cargar el logo.
        if ($vista['logoBase64'] === null) {
            \Illuminate\Support\Facades\Log::warning(
                'No se pudo incorporar el logo al PDF de certificación.',
                [
                    'ruta' => $logoPath,
                    'existe' => is_file($logoPath),
                    'legible' => is_readable($logoPath),
                ]
            );
        }

        // Generar el PDF.
        $pdf = app('dompdf.wrapper')
            ->loadView('mcp.certificacion-solicitud-pdf', $vista)
            ->setPaper('a4');

        $pdf->setOptions([
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
        ]);

        $nombre = $vista['nombre_archivo'];
        $this->auditar($r, 'abrir_pdf_solicitud');
        $response = $r->query('d') === '1' ? $pdf->download($nombre) : $pdf->stream($nombre);

        return $response->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer')->header('X-Content-Type-Options', 'nosniff');
    }
}
