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
    protected string $description = 'Edita condiciones comerciales de una cotización por venta. Consulta el detalle, muestra los cambios y pide confirmación. Envía los valores finales de validez, forma de pago y entrega. Omite la observación y el tipo de cambio si no cambian; null borra el valor, y cambiar el tipo de cambio recalcula los totales.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->min(1)->required(),
            'validez_cot' => $schema->string()->min(1)->max(100)->required(),
            'forma_pago' => $schema->string()->min(1)->max(255)->required(),
            'dias_entrega' => $schema->string()->min(1)->max(100)->required(),
            'tipoCambio' => $schema->number()->max(100)->nullable()->description('Tipo de cambio mayor que cero; omitir conserva el valor.'),
            'observacion_extra' => $schema->string()->max(2000)->nullable(),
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
