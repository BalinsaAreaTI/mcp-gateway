<?php

namespace App\Services\Certificaciones;

use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;

class TwPdfExtractor
{
    public function extraer(string $bytes): array
    {
        if (strlen($bytes) > 8388608 || ! str_starts_with($bytes, '%PDF-')
            || (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== 'application/pdf') {
            throw new TwPortalException('TW: la descarga no es un PDF válido dentro del límite de 8 MiB.');
        }
        try {
            $config = new Config;
            $config->setRetainImageContent(false);
            $config->setDecodeMemoryLimit(16 * 1024 * 1024);
            $config->setMaxNestingDepth(100);
            $pdf = (new Parser([], $config))->parseContent($bytes);
            $pages = $pdf->getPages();
            if (count($pages) < 1 || count($pages) > 20) {
                throw new \RuntimeException('Páginas fuera de rango.');
            }
            $text = $pages[0]->getText();
        } catch (\Throwable $e) {
            throw new TwPortalException('TW: no se pudo leer el PDF; se requiere revisión manual.');
        }

        return $this->desdeTexto($text);
    }

    public function desdeTexto(string $text): array
    {
        if (strlen($text) > 262144 || trim($text) === '') {
            throw new TwPortalException('TW: PDF escaneado o texto no compatible; no se inventan campos.');
        }
        if (preg_match('/\b(?:ANULADO|BORRADOR|REEMPLAZADO)\b/iu', $text)) {
            throw new TwPortalException('TW: el PDF contiene una marca de documento no vigente.');
        }
        $text = str_replace(["\r\n", "\r", "\xc2\xa0"], ["\n", "\n", ' '], $text);
        preg_match_all('/CERTIFICADO\s+DE\s+CALIBRACI[ÓO]N\s+N[º°o.]?\s*([A-Z]{1,8}-\d+-\d{4})/u', $text, $folios);
        $folios = array_values(array_unique($folios[1]));
        if (count($folios) !== 1) {
            throw new TwPortalException('TW: no hay un número único de certificado en el PDF.');
        }
        $field = function (string $label) use ($text): string {
            preg_match_all('/(?:^|\n)'.preg_quote($label, '/').'[ \t:]+([^\r\n\t]+)/u', $text, $m);
            $values = array_values(array_unique(array_map('trim', $m[1])));
            if (count($values) !== 1 || $values[0] === '' || mb_strlen($values[0]) > 255) {
                throw new TwPortalException('TW: campo '.$label.' ausente o ambiguo; revisión manual.');
            }

            return $values[0];
        };
        if (! preg_match('/\b(BALANZA|TERM[ÓO]METRO|PESAS?)\b/u', mb_substr($text, 0, 1200), $tipo)) {
            throw new TwPortalException('TW: tipo de instrumento no reconocido en el PDF.');
        }
        if (! preg_match('/Fecha de Emisi[óo]n[\s\S]{0,100}?\b(\d{4}-\d{2}-\d{2})\b/u', $text, $fecha)) {
            throw new TwPortalException('TW: falta la fecha de emisión del PDF.');
        }
        if (! preg_match('/Calibrado el (\d{4}-\d{2}-\d{2})\b/u', $text, $calibracion)) {
            throw new TwPortalException('TW: falta fecha de calibración verificable.');
        }
        foreach ([$fecha[1], $calibracion[1]] as $d) {
            $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $d);
            if (! $dt || $dt->format('Y-m-d') !== $d) {
                throw new TwPortalException('TW: fecha inválida en el PDF.');
            }
        }
        $direccion = null;
        if (preg_match('/(?:^|\n)Direcci[óo]n[ \t:]+([^\n]+(?:\n(?!Procedencia|INSTRUMENTO|\d+\.)(?![A-ZÁÉÍÓÚ ]{6,}$)[^\n]+)?)/um', $text, $dir)) {
            $direccion = trim(preg_replace('/\s+/u', ' ', $dir[1]));
        }
        // La cuenta TW puede contener documentos de varios clientes: su RUC NO es el del PDF.
        $ruc = null;
        $vence = null;
        if (preg_match('/(?:^|\n)RUC[ \t:]+(\d{11})\b/u', $text, $m)) {
            $ruc = $m[1];
        }
        if (preg_match('/(?:^|\n)Fecha de (?:Caducidad|Vencimiento)[ \t:]+(\d{4}-\d{2}-\d{2})/u', $text, $m)) {
            $vence = $m[1];
        }

        return ['numero' => $folios[0], 'estado' => 'emitido', 'documento_cliente' => $ruc,
            'cliente' => $field('SOLICITANTE'), 'direccion_cliente' => $direccion,
            'tipo' => match ($tipo[1]) {
                'BALANZA' => 'Balanza', 'PESA','PESAS' => 'Pesa', default => 'Termometro'
            },
            'marca' => $field('Marca'), 'modelo' => $field('Modelo'), 'serie' => $field('Número de serie'),
            'identificacion' => $field('Identificación'), 'fecha_emision' => $fecha[1],
            'fecha_calibracion' => $calibracion[1], 'fecha_caducidad' => $vence,
            'advertencias' => array_values(array_filter([
                $ruc === null ? 'El PDF no declara RUC del cliente.' : null,
                $vence === null ? 'El PDF no declara caducidad; no equivale a fecha de calibración.' : null,
                'Se verificó contenido textual y origen autenticado; no una firma digital criptográfica.',
            ]))];
    }
}
