<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

class VentasEliminarCotizacionServicioTool extends Tool
{
    use LlamaAlSistema;

    protected string $name = 'ventas_eliminar_cotizacion_servicio';
    protected string $description = 'Da de baja, sin borrar fisicamente, una cotizacion por servicio. Consulta el detalle, verifica que permita eliminar y confirma de forma explicita con el usuario mostrando tipo, numero y cliente.';

    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->integer()->min(1)->required(), 'confirmado' => $schema->boolean()->required()];
    }

    public function handle(Request $request): Response
    {
        $id = $request->get('id');
        if (! is_int($id) || $id < 1 || $request->get('confirmado') !== true) {
            return Response::error('Indica el ID y confirma expresamente la baja.');
        }

        return $this->eliminar($request, 'ventas/cotizaciones/servicio/'.$id);
    }
}
