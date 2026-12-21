<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

class VentasCrearPlantillaServicioTool extends Tool
{
    use LlamaAlSistema;

    protected string $name = 'ventas_crear_plantilla_servicio';

    protected string $title = 'Crear plantilla de servicio';

    protected string $description = 'Crea una plantilla de servicio. Consulta ventas_plantillas_servicio para evitar duplicados, muestra el tipo de instrumento, nombre y tareas propuestas y pide confirmación explícita antes de crear. No solicites descripción. Si el resultado es incierto, consulta el catálogo antes de reintentar.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'instrumento' => $schema->string()->min(1)->max(255)->description('Código del tipo de instrumento como texto, no su nombre.')->required(),
            'nombre' => $schema->string()->min(1)->max(255)->required(),
            'tareas' => $schema->string()->max(16000)->description('Texto opcional, una tarea por línea.'),
            'confirmado' => $schema->boolean()->description('True solo tras la confirmación explícita del usuario.')->required(),
        ];
    }

    public function handle(Request $request): Response
    {
        if ($request->get('confirmado') !== true) {
            return Response::error('Se requiere confirmación explícita para crear la plantilla.');
        }

        return $this->enviar($request, 'ventas/cotizaciones/plantillas', [
            'instrumento' => $request->get('instrumento'),
            'nombre' => $request->get('nombre'),
            'tareas' => $request->get('tareas'),
        ]);
    }
}