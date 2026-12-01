<?php

namespace App\Services\Certificaciones;

use App\Models\User;
use Illuminate\Support\Str;

class TwPortalCertificados implements PortalCertificados
{
    public function __construct(private TwApiClient $api, private TwPdfExtractor $pdf) {}

    public function buscar(int $anio, string $campo, string $buscar, int $pagina): array
    {
        $r = $this->api->listar($anio, $campo, $buscar, $pagina);
        $items = [];
        foreach ($r['data'] as $row) {
            if (! is_array($row) || ! preg_match('/\A[A-Z]{1,8}-\d+-\d{4}\z/D', (string) ($row['nroCertificado'] ?? ''))) {
                continue;
            }
            $items[] = ['referencia' => 'TW'.$anio.'_'.$row['nroCertificado'], 'numero' => $row['nroCertificado'],
                'tipo' => Str::limit((string) ($row['tipo'] ?? ''), 255), 'marca' => Str::limit((string) ($row['marcaSuministro'] ?? ''), 255),
                'modelo' => Str::limit((string) ($row['modelosuministro'] ?? ''), 255), 'serie' => Str::limit((string) ($row['numeroserie'] ?? ''), 255),
                'identificacion' => Str::limit((string) ($row['codigoequipo'] ?? ''), 255),
                'fecha_calibracion' => substr((string) ($row['fectermino'] ?? ''), 0, 10),
                'descargable' => ! empty($row['rutaCertificado'])];
        }

        return ['portal' => 'tw', 'anio' => $anio, 'pagina' => (int) $r['current_page'], 'total' => (int) $r['total'],
            'hay_mas' => (int) $r['current_page'] < (int) $r['last_page'], 'data' => $items,
            'aviso' => 'Listado del portal, no evidencia extraída del PDF. Inspecciona antes de importar.'];
    }

    public function descargarVerificado(User $usuario, string $referencia): array
    {
        if (! preg_match('/\ATW(20\d{2})_([A-Z]{1,8}-\d+-\d{4})\z/D', $referencia, $m)) {
            throw new TwPortalException('TW: usa la referencia devuelta por la búsqueda (año de OM y certificado).');
        }
        $matches = [];
        $last = 1;
        for ($page = 1; $page <= min($last, 3); $page++) {
            $r = $this->api->listar((int) $m[1], 'certificado', $m[2], $page);
            $last = (int) $r['last_page'];
            foreach ($r['data'] as $row) {
                if (is_array($row) && ($row['nroCertificado'] ?? null) === $m[2]) {
                    $matches[] = $row;
                }
            }
        }
        if ($last > 3 || count($matches) !== 1) {
            throw new TwPortalException('TW: referencia inexistente, ambigua o búsqueda incompleta; no se descarga.');
        }
        $row = $matches[0];
        $bytes = $this->api->descargarFila($row);
        $data = $this->pdf->extraer($bytes);
        if ($data['numero'] !== $m[2]) {
            throw new TwPortalException('TW: el número del PDF no coincide con el registro seleccionado.');
        }
        $norm = fn ($s) => mb_strtoupper(Str::ascii(trim((string) $s)));
        foreach (['tipo' => 'tipo', 'marca' => 'marcaSuministro', 'modelo' => 'modelosuministro', 'serie' => 'numeroserie', 'identificacion' => 'codigoequipo'] as $key => $column) {
            if ($norm($data[$key]) === '' || $norm($data[$key]) !== $norm($row[$column] ?? '')) {
                throw new TwPortalException('TW: el campo '.$key.' difiere entre PDF y listado; revisión manual.');
            }
        }
        if ($data['fecha_calibracion'] !== substr((string) ($row['fectermino'] ?? ''), 0, 10)) {
            throw new TwPortalException('TW: la fecha de calibración del PDF no coincide con el portal.');
        }

        return $data + ['contenido' => $bytes];
    }
}
