<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\EsquemaLista;
use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

class VentasEditarProductosCotizacionVentaTool extends Tool
{
    use EsquemaLista;
    use LlamaAlSistema;

    protected string $name = 'ventas_editar_productos_cotizacion_venta';
    protected string $description = 'Edita las filas de una cotizacion por venta y opcionalmente la acepta en una sola operacion. Consulta primero ventas_ver_cotizacion_venta, usa la version vigente y todos los IDs de filas guardadas, no los del catalogo o informe. Conserva los valores no editados, confirma cada certificado y pide confirmacion explicita mostrando las diferencias. Si acepta, solo las unidades elegibles seleccionadas generan una solicitud Guardada. Ante conflicto vuelve a consultar y confirmar; no reintentes automaticamente.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->min(1)->required(),
            'version_certificados' => $schema->string()->pattern('^[a-f0-9]{64}$')->required(),
            'aceptar' => $schema->boolean()->description('Verdadero si el usuario confirma aceptar la cotizacion junto con los cambios.')->required(),
            'productos' => $this->listaDeObjetos($schema, [
                'id' => $schema->integer()->min(1)->required(),
                'conCertificado' => $schema->boolean()->required(),
                'importe' => $schema->number()->min(0)->max(99999999)->required(),
                'cantidad' => $schema->number()->max(100000)->description('Mayor que cero; entera si requiere certificado.')->required(),
                'moneda' => $schema->string()->enum(['$', 's/'])->required(),
                'marca' => $schema->string()->max(255)->nullable()->required(),
                'modelo' => $schema->string()->max(255)->nullable()->required(),
                'capacidades' => $schema->string()->max(2000)->nullable()->required(),
                'medidas' => $schema->string()->max(2000)->nullable()->required(),
                'especificaciones' => $schema->string()->max(10000)->nullable()->required(),
            ], 'Todas las filas cotizadas, con IDs unicos.')->required(),
        ];
    }

    public function handle(Request $request): Response
    {
        $id = $request->get('id');
        if (! is_int($id) || $id < 1 || ! is_bool($request->get('aceptar'))) {
            return Response::error('Indica el ID valido y aceptar como true o false.');
        }

        return $this->enviar($request, 'ventas/cotizaciones/venta/'.$id.'/productos', [
            'version_certificados' => $request->get('version_certificados'),
            'aceptar' => $request->get('aceptar'),
            'productos' => $this->listaFiltrada($request->get('productos'), ['id', 'conCertificado', 'importe', 'cantidad', 'moneda', 'marca', 'modelo', 'capacidades', 'medidas', 'especificaciones']),
        ], 'No se pudo guardar la cotizacion: ');
    }
}
