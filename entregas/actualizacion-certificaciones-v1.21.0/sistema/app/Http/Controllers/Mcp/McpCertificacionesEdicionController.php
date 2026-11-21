<?php

namespace App\Http\Controllers\Mcp;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/** Replica EditarSolicitud.vue: no elimina instrumentos existentes ni cambia su tipo/cantidad. */
class McpCertificacionesEdicionController extends McpCertificacionesEscrituraController
{
    private const CAMPOS = ['marca', 'modelo', 'procedencia', 'capacidadMax', 'resolucion',
        'valorNominal', 'forma', 'material', 'clase_exactitud', 'interbaloDesde', 'interbaloHasta', 'elementoSensor'];

    public function verEdicion(Request $r, int $id)
    {
        $this->escritura($r, 'registrar');
        $data = $r->validate($this->paginacion());

        return DB::transaction(function () use ($r, $id, $data) {
            $row = $this->bloquear($id);
            $this->exigirEditable($row);
            $q = DB::table('tb_instrumento')->where('id_certificado', $id);
            $total = (clone $q)->count();
            $pagina = (int) ($data['pagina'] ?? 1);
            $limite = (int) ($data['limite'] ?? 10);
            $items = $q->orderBy('id_Instrumento')->forPage($pagina, $limite)
                ->get(array_merge(['id_Instrumento', 'tipoInstrumento', 'cantidad', 'serie', 'puntosCalibracion'], self::CAMPOS));
            foreach ($items as $item) {
                $item->serie = json_decode($item->serie ?? '[]', true);
                $item->puntosCalibracion = json_decode($item->puntosCalibracion ?? '[]', true);
            }
            $this->auditar($r, 'ver_edicion', ['id' => $id]);

            return response()->json(['id' => $id, 'version_actual' => $this->version($id),
                'general' => Arr::only((array) $row, ['direccionCertificado', 'contactoCertificado', 'telefonoContactoCertificado', 'estadoSolicitud']),
                'instrumentos' => $items, 'pagina' => $pagina, 'limite' => $limite,
                'total' => $total, 'hay_mas' => $pagina * $limite < $total]);
        });
    }

    public function editar(Request $r, int $id)
    {
        $this->escritura($r, 'registrar');
        $this->confirmar($r);
        $rules = ['confirmado' => 'required|accepted', 'version_actual' => 'required|string|size:64',
            'clave_operacion' => 'required|uuid',
            'general' => 'sometimes|array:direccionCertificado,contactoCertificado,telefonoContactoCertificado,estadoSolicitud',
            'general.direccionCertificado' => 'sometimes|required|string|max:255',
            'general.contactoCertificado' => 'nullable|string|max:255',
            'general.telefonoContactoCertificado' => 'nullable|string|max:255',
            'general.estadoSolicitud' => 'sometimes|required|in:Pre-Solicitud,Guardada',
            'instrumentos' => 'sometimes|array|max:30',
            'instrumentos.*' => 'required|array:'.implode(',', array_merge(self::CAMPOS, ['id_Instrumento', 'tipoInstrumento', 'cantidad', 'serie', 'puntosCalibracion'])),
            'instrumentos.*.id_Instrumento' => 'nullable|integer|min:1|distinct',
            'instrumentos.*.tipoInstrumento' => 'sometimes|required|in:Balanza,Pesa,Termómetro,Termometro',
            'instrumentos.*.cantidad' => 'sometimes|required|integer|min:1|max:1000',
            'instrumentos.*.serie' => 'sometimes|required|array|max:1000',
            'instrumentos.*.serie.*' => 'array:num_serie,identificacion,ubicacion',
            'instrumentos.*.puntosCalibracion' => 'sometimes|array|max:100',
            'instrumentos.*.puntosCalibracion.*' => 'required|numeric'];
        foreach (['num_serie', 'identificacion', 'ubicacion'] as $c) {
            $rules['instrumentos.*.serie.*.'.$c] = 'nullable|string|max:255';
        }
        foreach (self::CAMPOS as $c) {
            $rules['instrumentos.*.'.$c] = 'sometimes|nullable|string|max:255';
        }
        $data = $r->validate($rules);
        abort_unless(! empty($data['general']) || ! empty($data['instrumentos']), 422, 'Indica cambios o instrumentos nuevos.');
        $data['solicitud_id'] = $id;

        return $this->unaVez($r, $data, 'editar_solicitud', function () use ($data, $id) {
            $row = $this->bloquear($id, $data['version_actual']);
            $this->exigirEditable($row);
            $existing = DB::table('tb_instrumento')->where('id_certificado', $id)->lockForUpdate()->get()->keyBy('id_Instrumento');
            $added = 0;
            foreach ($data['instrumentos'] ?? [] as $item) {
                $instrumentoId = $item['id_Instrumento'] ?? null;
                $old = $instrumentoId ? $existing->get($instrumentoId) : null;
                abort_if($instrumentoId && ! $old, 404, 'Instrumento no encontrado en esta solicitud.');
                if ($old) {
                    abort_if((isset($item['tipoInstrumento']) && $item['tipoInstrumento'] !== $old->tipoInstrumento)
                        || (isset($item['cantidad']) && (int) $item['cantidad'] !== (int) $old->cantidad), 422, 'No se puede cambiar tipo ni cantidad de un instrumento existente.');
                    $series = json_decode($old->serie ?? '[]', true);
                    abort_unless(is_array($series), 422, 'Series guardadas inválidas.');
                    abort_if(isset($item['serie']) && count($item['serie']) !== count($series), 422, 'No se puede cambiar la cantidad de series existentes.');
                } else {
                    validator($item, ['tipoInstrumento' => 'required|in:Balanza,Pesa,Termómetro', 'cantidad' => 'required|integer|min:1|max:1000', 'serie' => 'required|array'])->validate();
                    abort_unless(count($item['serie']) === (int) $item['cantidad'], 422, 'Completa una serie por unidad nueva.');
                    abort_if($existing->count() + ++$added > 500, 422, 'Máximo 500 instrumentos.');
                }
                $values = Arr::only($item, self::CAMPOS);
                foreach (['serie', 'puntosCalibracion'] as $field) {
                    if (array_key_exists($field, $item)) {
                        $values[$field] = json_encode($item[$field], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                    }
                }
                if ($old) {
                    if ($values) {
                        DB::table('tb_instrumento')->where('id_Instrumento', $instrumentoId)->where('id_certificado', $id)->update($values);
                    }
                } else {
                    DB::table('tb_instrumento')->insert($values + ['id_certificado' => $id, 'tipoInstrumento' => $item['tipoInstrumento'], 'cantidad' => $item['cantidad'], 'puntosCalibracion' => '[]']);
                }
            }
            $general = $data['general'] ?? [];
            // El contacto pasa a texto libre igual que la edición web; evitar conservar una referencia CRM obsoleta.
            if (array_key_exists('contactoCertificado', $general) || array_key_exists('telefonoContactoCertificado', $general)) {
                $general['dato_contacto_id'] = null;
            }
            DB::table('tb_certificado')->where('idCertificado', $id)->update($general + ['updated_at' => now()]);

            return ['actualizado' => true, 'id' => $id, 'instrumentos_agregados' => $added, 'version_actual' => $this->version($id)];
        });
    }
}
