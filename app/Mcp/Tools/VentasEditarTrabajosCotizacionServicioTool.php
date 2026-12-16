<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\EsquemaLista;
use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

class VentasEditarTrabajosCotizacionServicioTool extends Tool
{
    use EsquemaLista;
    use LlamaAlSistema;

    protected string $name = 'ventas_editar_trabajos_cotizacion_servicio';

    protected string $title = 'Editar trabajos a realizar';

    protected string $description = 'Reemplaza el texto de trabajos por instrumento (hasta 2000 caracteres). Envía texto vacío para limpiar sin aplicar tareas de plantilla. Consulta ventas_ver_cotizacion_servicio, respeta acciones_permitidas, muestra los cambios y pide confirmación. No modifica cotizaciones aceptadas, eliminadas ni vinculadas.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Id de la cotización por servicio.')->required(),
            'version' => $schema->string()->pattern('^[a-f0-9]{64}$')->description('Versión del detalle consultado; si hay conflicto vuelve a consultar y confirmar.'),
            'instrumentos' => $this->listaDeObjetos($schema, ['id' => $schema->integer()->required(), 'trabajos' => $schema->string()->required()], 'Instrumentos a cambiar; cada elemento: {"id": id del instrumento, "trabajos": texto completo nuevo de los trabajos}.'),
        ];
    }

    public function handle(Request $request): Response
    {
        return $this->enviar($request, 'ventas/cotizaciones/servicio/' . (int) $request->get('id') . '/trabajos', [
            'instrumentos' => $this->listaFiltrada($request->get('instrumentos'), ['id', 'trabajos']),
        ] + array_intersect_key($request->all(), ['version' => true]), 'No se pudo modificar: ');
    }
}
