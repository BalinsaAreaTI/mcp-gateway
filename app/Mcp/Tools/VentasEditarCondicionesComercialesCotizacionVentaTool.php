<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

class VentasEditarCondicionesComercialesCotizacionVentaTool extends Tool
{
    use LlamaAlSistema;

    protected string $name = 'ventas_editar_condiciones_comerciales_cotizacion_venta';
    protected string $description = 'Edita condiciones comerciales de una cotizacion por venta. Consulta primero el detalle, muestra los cambios al usuario y pide confirmacion. Cambiar el tipo de cambio recalcula los totales. Omite los campos que no quieras cambiar; envia una observacion vacia para quitarla.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->min(1)->required(),
            'validez_cot' => $schema->string()->max(100),
            'forma_pago' => $schema->string()->max(255),
            'dias_entrega' => $schema->string()->max(100),
            'tipoCambio' => $schema->number()->description('Tipo de cambio mayor que cero.'),
            'observacion_extra' => $schema->string()->max(2000),
        ];
    }

    public function handle(Request $request): Response
    {
        $datos = array_intersect_key($request->all(), array_flip([
            'validez_cot', 'forma_pago', 'dias_entrega', 'tipoCambio', 'observacion_extra',
        ]));

        return $this->enviar($request, 'ventas/cotizaciones/venta/'.(int) $request->get('id').'/condiciones-comerciales', $datos, 'No se pudieron editar las condiciones: ');
    }
}
