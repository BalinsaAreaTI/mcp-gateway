<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\EsquemaLista;
use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

class VentasCambiarEstadoCotizacionVentaTool extends Tool
{
    use EsquemaLista;
    use LlamaAlSistema;

    protected string $name = 'ventas_cambiar_estado_cotizacion_venta';

    protected string $title = 'Cambiar estado o revisar certificados de cotización por venta';

    protected string $description = 'Cambia el estado de una cotización por venta o revisa solo su selección de certificados. Consulta ventas_ver_cotizacion_venta y acciones_permitidas, muestra el cambio y pide confirmación. Aceptadas, eliminadas o vinculadas no se modifican. Para revisar certificados o aceptar, consulta version_certificados y todas las filas (ID de fila cotizada, no del catálogo). Si productos_total supera las filas visibles, usa el editor web. Seleccion requiere todos los IDs únicos y booleanos explícitos, false si no es certificable; no infieras certificados por el texto. Las filas marcadas requieren cantidad entera positiva y un máximo de 1000 unidades en total. Para guardar solo la selección envía seleccion y version_certificados sin estado. Para aceptar una selección nueva o pendiente, envía Aceptado con la selección completa y la versión vigente; para aceptar sin cambiar una selección ya revisada, envía solo Aceptado y la versión. Para otros estados no envíes seleccion. Ante conflicto, vuelve a consultar y confirmar. Reporta la solicitud Guardada solo si el servidor confirma su creación. Para editar productos y aceptar juntos usa ventas_editar_productos_cotizacion_venta. Al aceptar, el sistema crea o reutiliza el pendiente sin pedir datos opcionales. Informa el resultado devuelto en pendiente, sin registrarlo de nuevo.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'confirmar_certificados' => $schema->boolean()->description('Antes de aceptar, consulta todas las filas y muestra cuáles llevan certificado y cuántas unidades suman. Si son cero, indica «Ningún instrumento incluye certificado; se creará el pendiente sin solicitud». Pregunta si confirma o desea corregir. Si cambia la selección, resume de nuevo y espera confirmación explícita. Solo entonces envía true; obligatorio para aceptar.'),
            'id' => $schema->integer()->description('Id de la cotización por venta.')->required(),
            'estado' => $schema->string()->description('Nuevo estado: Por Enviar, Pendiente, Aceptado, Rechazado, Finalizado o Sin Respuesta. Omitir exclusivamente para guardar seleccion sin cambiar estado.'),
            'version_certificados' => $schema->string()->description('SHA-256 real devuelto por ventas_ver_cotizacion_venta. Obligatorio al aceptar o guardar seleccion. No inventarlo.'),
            'seleccion' => $this->listaDeObjetos($schema, [
                'id' => $schema->integer()->description('ID de la fila de producto cotizado de ventas_ver_cotizacion_venta, no producto_id del catálogo.')->required(),
                'conCertificado' => $schema->boolean()->description('Selección confirmada de todas las unidades de esta fila; false para no certificables.')->required(),
            ], 'Selección completa de todas las filas cotizadas, IDs únicos. Omitir si solo se cambia estado sin modificar certificados. Si se incluye, exige version_certificados y estado omitido o Aceptado.', false),
        ];
    }

    public function handle(Request $request): Response
    {
        if ($request->get('estado') === 'Aceptado' && $request->get('confirmar_certificados') !== true) {
            return Response::error('Antes de aceptar, consulta todas las filas y muestra cuáles llevan certificado y cuántas unidades suman. Si son cero, indica «Ningún instrumento incluye certificado; se creará el pendiente sin solicitud». Pregunta si confirma o desea corregir. Si cambia la selección, resume de nuevo y espera confirmación explícita.');
        }
        $id = $request->get('id');
        $estado = $request->get('estado');
        $version = $request->get('version_certificados');
        $seleccion = $request->get('seleccion');

        if (!is_int($id) || $id < 1) {
            return Response::error('Indica el ID válido de la cotización por venta.');
        }
        if ($estado !== null && !in_array($estado, ['Por Enviar', 'Pendiente', 'Aceptado', 'Rechazado', 'Finalizado', 'Sin Respuesta'], true)) {
            return Response::error('Estado no válido.');
        }
        if ($estado === null && $seleccion === null) {
            return Response::error('Indica estado o una selección completa de certificados.');
        }
        if ($seleccion !== null && $estado !== null && $estado !== 'Aceptado') {
            return Response::error('Guarda la selección por separado o junto con la aceptación.');
        }
        if (($estado === 'Aceptado' || $seleccion !== null || $version !== null) && (!is_string($version) || !preg_match('/\A[0-9a-f]{64}\z/', $version))) {
            return Response::error('Consulta la cotización y envía version_certificados vigente.');
        }
        $datos = [];
        if ($estado !== null) $datos['estado'] = $estado;
        if ($version !== null) $datos['version_certificados'] = $version;
        if ($seleccion !== null) {
            if (!is_array($seleccion) || $seleccion === [] || count($seleccion) > 200) {
                return Response::error('Indica todas las filas revisadas (máximo 200 desde MCP; para más, usa el editor web).');
            }
            $ids = [];
            $filas = [];
            foreach ($seleccion as $fila) {
                if (!is_array($fila) || !isset($fila['id']) || !is_int($fila['id']) || $fila['id'] < 1 || isset($ids[$fila['id']]) || !array_key_exists('conCertificado', $fila) || !is_bool($fila['conCertificado'])) {
                    return Response::error('Cada fila debe tener ID válido y único, y conCertificado true o false.');
                }
                $ids[$fila['id']] = true;
                $filas[] = ['id' => $fila['id'], 'conCertificado' => $fila['conCertificado']];
            }
            $datos['seleccion'] = $filas;
        }

        return $this->enviar($request, 'ventas/cotizaciones/venta/' . $id . '/estado', $datos, 'No se pudo modificar: ');
    }
}
