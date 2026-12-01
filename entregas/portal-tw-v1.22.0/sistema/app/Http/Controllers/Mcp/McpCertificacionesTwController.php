<?php

namespace App\Http\Controllers\Mcp;

use App\Services\Certificaciones\TwPortalCertificados;
use App\Services\Certificaciones\TwPortalException;
use Illuminate\Http\Request;

class McpCertificacionesTwController extends McpCertificacionesEscrituraController
{
    private function habilitado(Request $r): void
    {
        $this->escritura($r, 'subir');
        abort_unless(config('certificaciones_portales.portales.tw.habilitado') === true, 422, 'TW no está habilitado o faltan variables de entorno.');
    }

    public function buscarPortal(Request $r, TwPortalCertificados $portal)
    {
        $this->habilitado($r);
        $data = $r->validate(['anio' => 'required|integer|min:2000|max:2099',
            'campo' => 'nullable|in:todos,orden,serie,codigo,marca,modelo,certificado',
            'buscar' => 'nullable|string|max:100', 'pagina' => 'nullable|integer|min:1|max:10000']);
        try {
            $result = $portal->buscar((int) $data['anio'], $data['campo'] ?? 'todos', $data['buscar'] ?? '', (int) ($data['pagina'] ?? 1));
        } catch (TwPortalException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $this->auditar($r, 'tw_buscar', ['cantidad' => count($result['data'])]);

        return response()->json($result);
    }

    public function inspeccionar(Request $r, TwPortalCertificados $portal)
    {
        $this->habilitado($r);
        $data = $r->validate(['referencia' => 'required|string|max:80']);
        try {
            $pdf = $portal->descargarVerificado($r->user(), $data['referencia']);
        } catch (TwPortalException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        unset($pdf['contenido']);
        $faltantes = array_values(array_filter(['documento_cliente', 'fecha_caducidad'], fn ($key) => empty($pdf[$key])));
        $this->auditar($r, 'tw_inspeccionar');

        return response()->json(['portal' => 'tw', 'referencia' => $data['referencia'], 'guardado_en_solicitud' => false,
            'campos_no_declarados' => $faltantes, 'cumple_campos_obligatorios_actuales' => $faltantes === [],
            'datos_pdf' => $pdf, 'nota' => 'TW registra la descarga como recepción. Este paso no adjunta archivos. La importación exige además coincidencia con la solicitud; no se infieren campos ausentes.']);
    }
}
