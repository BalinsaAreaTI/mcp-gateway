<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\EsquemaLista;
use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

class VentasRegistrarCotizacionVentaTool extends Tool
{
    use EsquemaLista;
    use LlamaAlSistema;

    protected string $name = 'ventas_registrar_cotizacion_venta';

    protected string $title = 'Registrar cotización por venta';

    protected string $description = 'Crea UNA cotización por venta (estado Pendiente) a nombre del usuario conectado, con productos del catálogo; el sistema calcula subtotal, IGV y total. ANTES de llamarla: (1) obtén el id del cliente con ventas_buscar_clientes: el sistema rechaza clientes asignados a otro asesor (salvo clientes vencidos, con última factura de más de 2 meses) y clientes que ya tengan una cotización por venta Pendiente de los últimos 14 días; (2) busca cada producto con ventas_buscar_productos y usa su id (también devuelto como codigo, columna cod. del catálogo) como producto_id; si el usuario indica ese código numérico, verifica el producto con almacen_ver_producto usando id; si indica un ítem, resuélvelo primero con ventas_buscar_productos y confirma la coincidencia. Nunca uses item (campo codigo original de la base de datos) como producto_id, aunque sea numérico; (3) consulta ventas_filtros_cotizaciones para escribir moneda, forma de pago, días de entrega y validez como ya se usan; (4) pregunta al usuario lo que falte (cantidades, importes distintos al precio mínimo, forma de pago, días de entrega, validez) sin inventarlo; (5) muestra un resumen completo (cliente, productos con código e ítem, cantidades, importes, moneda, condiciones) y pide confirmación explícita. Si hay varias capacidades o medidas disponibles, pide al usuario cuáles incluir; admite valores manuales. Las condiciones de cada producto son independientes de las condiciones generales. Si un producto está en otra moneda que la cotización, pide el tipo de cambio. Si un importe queda fuera del rango mínimo/máximo del producto, la respuesta trae "advertencias": menciónalas al usuario. Antes de registrar, verifica la categoría real del producto: Balanzas (1), Termometros (2), Pesas (4) y Balanzas Camioneras (14) son las categorías certificables; las demás no. Pregunta y confirma conCertificado (true o false) por cada fila elegible; en repuestos y accesorios envía false. No deduzcas la selección del nombre del producto. Cada fila marcada requiere cantidad entera positiva; el total marcado no puede exceder 1000 unidades. Si solo algunas unidades de un producto requieren certificado, separa el producto en dos filas, una marcada y otra no. Incluye en el resumen previo las cantidades físicas con certificado y la selección de todas las filas. No genera solicitud hasta la aceptación. Solo pueden registrar los roles Asesor de Ventas y Jefe de Ventas.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'cliente_id'   => $schema->integer()->description('Id del cliente (de ventas_buscar_clientes).')->required(),
            'moneda'       => $schema->string()->description('Moneda de la cotización: Soles o Dólares.')->required(),
            'forma_pago'   => $schema->string()->description('Forma de pago, p. ej. la que ya se usa (ver ventas_filtros_cotizaciones).')->required(),
            'dias_entrega' => $schema->string()->description('Tiempo de entrega, p. ej. "5 días hábiles".')->required(),
            'validez'      => $schema->string()->description('Validez de la oferta, p. ej. "15 días".')->required(),
            'observacion_extra' => $schema->string()->max(2000)->description('Observación comercial opcional que se imprime en la cotización.'),
            'solo_previsualizar' => $schema->boolean()->description('True: devuelve un enlace al PDF BORRADOR sin registrar la cotización. Si falla, no registrar como alternativa.'),
            'horizontal' => $schema->boolean()->description('Orientación horizontal, solo para el PDF BORRADOR.'),
            'productos'    => $this->listaDeObjetos($schema, [
                'producto_id'    => $schema->integer()->description('ID del producto del catálogo, igual a codigo en las respuestas de consulta (columna cod.). Nunca el item, ni el ID de una línea de otra cotización.')->required(),
                'cantidad'       => $schema->number()->description('Cantidad mayor que cero; si conCertificado=true debe ser entera (1 a 1000). Las demás filas admiten decimales.')->required(),
                'conCertificado' => $schema->boolean()->description('Selección expresa por fila: true si todas sus unidades requieren certificado; false si no. Solo categorías 1, 2, 4 y 14; para las demás false.')->required(),
                'importe'        => $schema->number(),
                'capacidades'    => $schema->string()->description('Capacidades elegidas o manuales, separadas por saltos de línea. Si hay varias opciones, pide la selección al usuario.'),
                'medidas'        => $schema->string()->description('Medidas elegidas o manuales, separadas por saltos de línea; consulta medida en ventas_buscar_productos.'),
                'garantia'       => $schema->string()->description('Garantía específica del producto.'),
                'dias_entrega'   => $schema->string()->description('Entrega específica del producto.'),
                'forma_pago'     => $schema->string()->description('Forma de pago específica del producto.'),
                'requerimientos' => $schema->string(),
            ], 'Productos a cotizar; cada elemento: {"producto_id": id del catálogo (codigo / columna cod., nunca item), "cantidad": número positivo, "conCertificado": booleano obligatorio, "importe": precio unitario sin IGV en la moneda del producto (opcional: se usa precio_min), "capacidades": texto, "medidas": texto, "garantia": texto, "dias_entrega": texto, "forma_pago": texto, "requerimientos": nota}. Los textos son opcionales. Se permite repetir un producto con distintas capacidades, medidas, condiciones o selección de certificado. Si se certifica solo parte de la cantidad, divide en filas.'),
            'tipo_cambio'  => $schema->number()->description('Tipo de cambio. Obligatorio solo si algún producto está en otra moneda que la cotización.'),
            'fecha'        => $schema->string()->description('Fecha de la cotización AAAA-MM-DD: hoy o hasta 7 días atrás (por defecto, hoy).'),
        ];
    }

    public function handle(Request $request): Response
    {
        $borrador = $request->get('solo_previsualizar', false);
        if (! is_bool($borrador)) {
            return Response::error('Indica solo_previsualizar como true o false.');
        }

        $productos = $request->get('productos');
        if (!is_array($productos) || $productos === []) {
            return Response::error('Indica al menos un producto.');
        }
        $totalCertificados = 0;
        foreach ($productos as $fila) {
            if (!is_array($fila) || !array_key_exists('conCertificado', $fila) || !is_bool($fila['conCertificado'])) {
                return Response::error('Confirma conCertificado como true o false en cada fila, sin omitirlo.');
            }
            if ($fila['conCertificado']) {
                $cantidad = $fila['cantidad'] ?? null;
                if ((!is_int($cantidad) && !is_float($cantidad)) || !is_finite((float) $cantidad) || $cantidad < 1 || $cantidad > 1000 || floor((float) $cantidad) !== (float) $cantidad) {
                    return Response::error('Cada fila con certificado requiere una cantidad entera de 1 a 1000.');
                }
                $totalCertificados += (int) $cantidad;
                if ($totalCertificados > 1000) {
                    return Response::error('La cotización supera el máximo de 1000 unidades con certificado.');
                }
            }
        }

        return $this->enviar($request, $borrador ? 'ventas/cotizaciones/venta/borrador-pdf' : 'ventas/cotizaciones/venta', [
            'cliente_id'   => $request->get('cliente_id'),
            'moneda'       => $request->get('moneda'),
            'forma_pago'   => $request->get('forma_pago'),
            'dias_entrega' => $request->get('dias_entrega'),
            'validez'      => $request->get('validez'),
            'observacion_extra' => $request->get('observacion_extra'),
            'tipo_cambio'  => $request->get('tipo_cambio'),
            'fecha'        => $request->get('fecha'),
            'productos'    => array_map(static fn (array $fila) => array_intersect_key($fila, array_flip([
                'producto_id', 'cantidad', 'conCertificado', 'importe', 'capacidades', 'medidas', 'garantia', 'dias_entrega', 'forma_pago', 'requerimientos',
            ])), $productos),
        ] + ($borrador ? array_intersect_key($request->all(), ['horizontal' => true]) : []),
            $borrador ? 'No se pudo previsualizar la cotización: ' : 'No se pudo registrar la cotización: ');
    }
}
