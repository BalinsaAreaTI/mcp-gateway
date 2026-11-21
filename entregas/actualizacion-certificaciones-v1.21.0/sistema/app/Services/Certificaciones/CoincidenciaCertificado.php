<?php

namespace App\Services\Certificaciones;

use Illuminate\Support\Str;

final class CoincidenciaCertificado
{
    public function validar(array $pdf, object $solicitud, object $instrumento, string $serie, string $documento): void
    {
        validator($pdf, [
            'numero' => 'required|string|max:100', 'estado' => 'required|in:emitido,vigente',
            'documento_cliente' => 'required|string|max:30', 'tipo' => 'required|string|max:255',
            'marca' => 'required|string|max:255', 'modelo' => 'required|string|max:255',
            'serie' => 'required|string|max:255', 'identificacion' => 'required|string|max:255',
            'fecha_emision' => 'required|date_format:Y-m-d',
            'fecha_caducidad' => 'required|date_format:Y-m-d|after_or_equal:fecha_emision',
        ])->validate();
        $series = json_decode($instrumento->serie ?? '[]', true);
        abort_unless(is_array($series), 422, 'Series guardadas inválidas.');
        $matches = array_values(array_filter($series, fn ($s) => (is_string($s) ? $s : ($s['num_serie'] ?? $s['num'] ?? '')) === $serie));
        abort_unless(count($matches) === 1, 422, 'La serie no identifica una unidad única.');
        $s = $matches[0];
        $expected = ['documento_cliente' => $documento, 'tipo' => $instrumento->tipoInstrumento,
            'marca' => $instrumento->marca, 'modelo' => $instrumento->modelo, 'serie' => $serie,
            'identificacion' => is_array($s) ? ($s['identificacion'] ?? $s['id'] ?? '') : ''];
        foreach ($expected as $field => $value) {
            // Identificadores exactos; texto descriptivo ignora solo mayúsculas/acentos/espacios externos.
            $norm = fn ($v) => in_array($field, ['serie', 'identificacion', 'documento_cliente'], true)
                ? trim((string) $v) : mb_strtoupper(Str::ascii(trim((string) $v)));
            abort_unless($norm($value) !== '' && $norm($value) !== 'NO INDICA'
                && $norm($pdf[$field]) === $norm($value), 422, 'El certificado no coincide o falta evidencia en '.$field.'.');
        }
        $date = function ($v) {
            $v = (string) $v;
            if (preg_match('~^(\d{2})/(\d{2})/(\d{4})$~', $v, $m)) {
                return "$m[3]-$m[2]-$m[1]";
            }

            return $v;
        };
        abort_unless($pdf['fecha_emision'] === $date($solicitud->fechaSolicitud)
            && $pdf['fecha_caducidad'] === $date($solicitud->fechaCaducidad), 422, 'Las fechas del certificado no coinciden con la solicitud.');
        abort_unless($pdf['fecha_caducidad'] >= now('America/Lima')->toDateString(), 422, 'El certificado está vencido.');
    }
}
