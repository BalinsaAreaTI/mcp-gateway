<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\EsquemaLista;
use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

class VentasEditarInstrumentosCotizacionServicioTool extends Tool
{
    use EsquemaLista;
    use LlamaAlSistema;

    protected string $name = 'ventas_editar_instrumentos_cotizacion_servicio';
    protected string $description = 'Edita las filas de una cotizacion por servicio y opcionalmente la acepta en una sola operacion. Consulta primero ventas_ver_cotizacion_servicio, usa la version vigente y todos los IDs de filas guardadas, no los del catalogo o informe. Conserva los valores no editados, confirma cada certificado y pide confirmacion explicita mostrando las diferencias. Si acepta, solo las unidades elegibles seleccionadas generan una solicitud Guardada. Ante conflicto vuelve a consultar y confirmar; no reintentes automaticamente. Al aceptar, el sistema crea o reutiliza el pendiente sin pedir datos opcionales. Informa el resultado devuelto en pendiente, sin registrarlo de nuevo.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'confirmar_certificados' => $schema->boolean()->description('Antes de aceptar, consulta todas las filas y muestra cuáles llevan certificado y cuántas unidades suman. Si son cero, indica «Ningún instrumento incluye certificado; se creará el pendiente sin solicitud». Pregunta si confirma o desea corregir. Si cambia la selección, resume de nuevo y espera confirmación explícita. Solo entonces envía true; obligatorio para aceptar.'),
            'id' => $schema->integer()->min(1)->required(),
            'version' => $schema->string()->pattern('^[a-f0-9]{64}$')->required(),
            'aceptar' => $schema->boolean()->description('Verdadero si el usuario confirma aceptar la cotizacion junto con los cambios.')->required(),
            'instrumentos' => $this->listaDeObjetos($schema, [
                'id' => $schema->integer()->min(1)->required(),
                'conCertificado' => $schema->boolean()->required(),
                'precio_unitario' => $schema->number()->min(0)->max(99999999)->required(),
                'marca' => $schema->string()->max(255)->nullable(),
                'modelo' => $schema->string()->max(255)->nullable(),
                'numero_serie' => $schema->string()->max(255)->nullable(),
                'codigo_int' => $schema->string()->max(255)->nullable(),
                'capacidad_rango' => $schema->string()->max(255)->nullable(),
                'resolucion_division' => $schema->string()->max(255)->nullable(),
                'puntos_calibracion' => $schema->string()->max(255)->description('Solo termómetros (tipo 2). Ej.: 0, 25, 100 °C. Vacío: NO INDICA. Omitir para conservar.'),
                'material' => $schema->string()->max(255)->nullable(),
                'plataforma' => $schema->string()->max(255)->nullable(),
                'clase_exactitud' => $schema->string()->max(255)->nullable(),
            ], 'Todas las filas cotizadas, con IDs unicos. Para conservar los campos técnicos no editados, omítelos; usa solo los que correspondan al tipo de instrumento.')->required(),
        ];
    }

    public function handle(Request $request): Response
    {
        if ($request->get('aceptar') === true && $request->get('confirmar_certificados') !== true) {
            return Response::error('Antes de aceptar, consulta todas las filas y muestra cuáles llevan certificado y cuántas unidades suman. Si son cero, indica «Ningún instrumento incluye certificado; se creará el pendiente sin solicitud». Pregunta si confirma o desea corregir. Si cambia la selección, resume de nuevo y espera confirmación explícita.');
        }
        $id = $request->get('id');
        if (! is_int($id) || $id < 1 || ! is_bool($request->get('aceptar'))) {
            return Response::error('Indica el ID valido y aceptar como true o false.');
        }

        return $this->enviar($request, 'ventas/cotizaciones/servicio/'.$id.'/instrumentos', [
            'version' => $request->get('version'),
            'aceptar' => $request->get('aceptar'),
            'instrumentos' => $this->listaFiltrada($request->get('instrumentos'), ['id', 'conCertificado', 'precio_unitario', 'marca', 'modelo', 'numero_serie', 'codigo_int', 'capacidad_rango', 'resolucion_division', 'puntos_calibracion', 'material', 'plataforma', 'clase_exactitud']),
        ], 'No se pudo guardar la cotizacion: ');
    }
}
