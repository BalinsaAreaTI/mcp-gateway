<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

class VentasEditarPlantillaServicioTool extends Tool
{
    use LlamaAlSistema;

    protected string $name = 'ventas_editar_plantilla_servicio';

    protected string $title = 'Editar plantilla de servicio';

    protected string $description = 'Edita una plantilla sin cambiar su estado. Consulta ventas_plantillas_servicio con id y estado=todas; muestra valores actuales y nuevos y pide confirmación explícita. Incluye nombre e instrumento, aunque no cambien. Omite tareas y descripción si no cambian; envía texto vacío solo si el usuario confirma que quiere borrarlo.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->min(1)->required(),
            'instrumento' => $schema->string()->min(1)->max(255)->description('Código del tipo de instrumento como texto, no su nombre.')->required(),
            'nombre' => $schema->string()->min(1)->max(255)->required(),
            'tareas' => $schema->string()->max(16000)->description('Una tarea por línea. Vacío borra; omitir conserva.'),
            'descripcion' => $schema->string()->max(16000)->description('Descripción histórica. Vacío borra; omitir conserva.'),
            'confirmado' => $schema->boolean()->description('True solo tras la confirmación explícita del usuario.')->required(),
        ];
    }

    public function handle(Request $request): Response
    {
        $id = $request->get('id');
        if (! is_int($id) || $id < 1 || $request->get('confirmado') !== true) {
            return Response::error('Indica un ID válido y confirma explícitamente la edición de la plantilla.');
        }

        return $this->enviar($request, 'ventas/cotizaciones/plantillas/'.$id, [
            'instrumento' => $request->get('instrumento'),
            'nombre' => $request->get('nombre'),
            'tareas' => $request->get('tareas'),
            'descripcion' => $request->get('descripcion'),
        ], 'No se pudo editar la plantilla: ');
    }
}