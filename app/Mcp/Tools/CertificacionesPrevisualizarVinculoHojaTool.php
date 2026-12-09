<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class CertificacionesPrevisualizarVinculoHojaTool extends Tool
{
    use LlamaAlSistema;

    protected string $name = 'certificaciones_previsualizar_vinculo_hoja';
    protected string $title = 'Previsualizar vínculo con hoja de salida';
    protected string $description = 'Devuelve filas de tarea, unidades físicas, vínculos existentes y versión, sin escribir. Contrasta tipo, serie, identificación y capacidad para identificar el mismo instrumento físico. Muestra los pares exactos al usuario antes de confirmar. Los IDs de origen/destino pueden venir como texto numérico; envía los pares como enteros.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->min(1)->required(),
            'hoja' => $schema->integer()->min(1)->required(),
        ];
    }

    public function handle(Request $request): Response
    {
        $id = $request->get('id');
        $hoja = $request->get('hoja');
        if (! is_int($id) || $id < 1 || ! is_int($hoja) || $hoja < 1) {
            return Response::error('Indica identificadores enteros positivos.');
        }

        return $this->consultar($request, "certificaciones/solicitudes/{$id}/vinculo-tecnico/{$hoja}", $request->all([]));
    }
}
