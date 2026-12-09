<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class CertificacionesPrevisualizarVinculoCotizacionTool extends Tool
{
    use LlamaAlSistema;

    protected string $name = 'certificaciones_previsualizar_vinculo_cotizacion';
    protected string $title = 'Previsualizar vínculo de cotización de servicio';
    protected string $description = 'Previsualiza sin escribir: cabecera enlaza solo la cotización; individual propone además vínculos por unidad. Muestra las relaciones y pendientes, la advertencia si la cotización no está aceptada y la restricción de edición y eliminación tras vincular. Conserva version, version_cotizacion y conciliacion.version de esta misma previa.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->min(1)->required(),
            'cotizacion_id' => $schema->integer()->min(1)->required(),
            'modo' => $schema->string()->enum(['cabecera', 'individual'])->required(),
        ];
    }

    public function handle(Request $request): Response
    {
        $id = $request->get('id');
        $cotizacion_id = $request->get('cotizacion_id');
        if (! is_int($id) || $id < 1 || ! is_int($cotizacion_id) || $cotizacion_id < 1) {
            return Response::error('Indica identificadores enteros positivos.');
        }
        if (! in_array($request->get('modo'), ['cabecera', 'individual'], true)) {
            return Response::error('El modo debe ser cabecera o individual.');
        }

        return $this->consultar($request, "certificaciones/solicitudes/{$id}/cotizaciones/{$cotizacion_id}", $request->all(['modo']));
    }
}
