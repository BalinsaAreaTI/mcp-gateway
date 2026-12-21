<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

class VentasCambiarEstadoPlantillaServicioTool extends Tool
{
    use LlamaAlSistema;

    protected string $name = 'ventas_cambiar_estado_plantilla_servicio';

    protected string $title = 'Activar o desactivar plantilla de servicio';

    protected string $description = 'Activa o desactiva una plantilla sin eliminarla ni alterar cotizaciones históricas. Consulta ventas_plantillas_servicio con id y estado=todas, muestra el estado actual y el deseado y pide confirmación explícita. Verifica que activa en la respuesta sea el booleano solicitado; si no coincide o falta, consulta de nuevo antes de afirmar el cambio.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->min(1)->required(),
            'activa' => $schema->boolean()->description('True para habilitar; false para desactivar.')->required(),
            'confirmado' => $schema->boolean()->description('True solo tras la confirmación explícita del usuario.')->required(),
        ];
    }

    public function handle(Request $request): Response
    {
        $id = $request->get('id');
        $activa = $request->get('activa');
        if (! is_int($id) || $id < 1 || ! is_bool($activa) || $request->get('confirmado') !== true) {
            return Response::error('Indica un ID válido, activa como true o false y confirma explícitamente el cambio.');
        }

        return $this->enviar($request, 'ventas/cotizaciones/plantillas/'.$id.'/estado', ['activa' => $activa], 'No se pudo cambiar el estado de la plantilla: ');
    }
}