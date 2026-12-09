<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

class CertificacionesEditarCertificadoUnidadTool extends Tool
{
    use LlamaAlSistema;

    protected string $name = 'certificaciones_editar_certificado_unidad';
    protected string $title = 'Editar fechas y número de certificado de una unidad';
    protected string $description = 'Para una unidad individual de una solicitud Guardada, consulta sus datos y version_actual, muestra antes y después y pide confirmación explícita. Omite campos que no cambian; null borra el valor. Fecha de emisión no anterior a calibración. No altera fechas generales, PDF ni identidad del instrumento. Si la solicitud cambió, consulta y confirma de nuevo.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->min(1)->description('ID de la solicitud.')->required(),
            'id_unidad' => $schema->integer()->min(1)->description('ID de la unidad física, no del grupo histórico.')->required(),
            'version_actual' => $schema->string()->required(),
            'confirmado' => $schema->boolean()->required(),
            'cambios' => $schema->object([
                'fecha_calibracion' => $schema->string()->format('date')->nullable(),
                'fecha_emision' => $schema->string()->format('date')->nullable(),
                'numero_certificado' => $schema->string()->max(255)->nullable(),
            ])->required(),
        ];
    }

    public function handle(Request $request): Response
    {
        $id = $request->get('id');
        $unidad = $request->get('id_unidad');
        if (!is_int($id) || $id < 1 || !is_int($unidad) || $unidad < 1 || $request->get('confirmado') !== true) {
            return Response::error('Indique solicitud y unidad válidas y obtenga confirmación explícita.');
        }

        return $this->enviar($request, "certificaciones/solicitudes/{$id}/unidades/{$unidad}/certificado", [
            'version_actual' => $request->get('version_actual'), 'confirmado' => true, 'cambios' => $request->get('cambios'),
        ], 'No se pudo editar el certificado: ');
    }
}
