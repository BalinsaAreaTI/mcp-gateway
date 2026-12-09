<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

class CertificacionesVincularHojaTool extends Tool
{
    use LlamaAlSistema;

    protected string $name = 'certificaciones_vincular_hoja';
    protected string $title = 'Confirmar vínculo con hoja de salida';
    protected string $description = 'Tras obtener confirmación explícita de los pares exactos, usa la versión de la previa. Solo crea relaciones uno a uno entre filas y unidades libres. No copia características, modifica documentos ni sincroniza retrospectivamente. Si no se confirma el resultado, vuelve a consultar y no reintentes a ciegas.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->min(1)->required(),
            'hoja' => $schema->integer()->min(1)->required(),
            'version' => $schema->string()->min(64)->max(64)->required(),
            'pares' => $schema->array()->min(1)->max(500)->items($schema->object([
                'instrumento_tarea_id' => $schema->integer()->min(1)->required(),
                'id_instrumento_unidad' => $schema->integer()->min(1)->required(),
            ]))->required(),
            'confirmado' => $schema->boolean()->required(),
        ];
    }

    public function handle(Request $request): Response
    {
        $id = $request->get('id');
        $hoja = $request->get('hoja');
        if (! is_int($id) || $id < 1 || ! is_int($hoja) || $hoja < 1) {
            return Response::error('Indica identificadores enteros positivos.');
        }
        if ($request->get('confirmado') !== true) {
            return Response::error('Se requiere confirmación explícita de la propuesta revisada.');
        }

        return $this->enviar($request, "certificaciones/solicitudes/{$id}/vinculo-tecnico", $request->all(['hoja', 'version', 'pares', 'confirmado']), 'No se pudo vincular: ');
    }
}
