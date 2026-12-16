<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\EsquemaLista;
use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

class VentasCambiarEstadoCotizacionServicioTool extends Tool
{
    use EsquemaLista;
    use LlamaAlSistema;

    protected string $name = 'ventas_cambiar_estado_cotizacion_servicio';

    protected string $title = 'Cambiar estado de cotización por servicio';

    protected string $description = 'Cambia el estado de una cotización de servicio. Consulta primero el detalle y sus acciones permitidas; muestra el estado actual y el nuevo y pide confirmación explícita. Para aceptar desde el editor con revisión de ficha, precios y certificados, usa ventas_editar_instrumentos_cotizacion_servicio con aceptar=true. Solo los equipos elegibles y confirmados generan una solicitud Guardada, salvo que exista una vinculada. No infieras certificados a partir del texto ni prometas una nueva solicitud si el servidor no la creó.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Id de la cotización por servicio.')->required(),
            'estado' => $schema->string()->description('Nuevo estado: Por Enviar, Pendiente, Aceptado, Rechazado, Finalizado o Sin Respuesta.')->required(),
        ];
    }

    public function handle(Request $request): Response
    {
        return $this->enviar($request, 'ventas/cotizaciones/servicio/' . (int) $request->get('id') . '/estado', [
            'estado' => $request->get('estado'),
        ], 'No se pudo modificar: ');
    }
}
