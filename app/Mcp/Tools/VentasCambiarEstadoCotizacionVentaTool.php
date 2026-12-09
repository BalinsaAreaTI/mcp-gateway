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

    protected string $description = 'Cambia el estado de UNA cotización por venta a: Por Enviar, Pendiente, Aceptado, Rechazado, Finalizado o Sin Respuesta; o revisa exclusivamente su selección de certificados. Solo se puede cambiar mientras esté Por Enviar, Pendiente o Sin Respuesta; Aceptado, Rechazado y Finalizado son definitivos. ANTES de llamarla: consulta ventas_ver_cotizacion_venta, verifica acciones_permitidas y muestra al usuario los valores actuales y propuestos; pide confirmación explícita. Para revisar certificados o aceptar, consulta version_certificados y todas las filas de productos (ID de fila cotizada, no del catálogo), su certificable, conCertificado y cantidad física. Si productos_total supera las filas devueltas, usa el editor web para revisar la cotización completa; no supongas datos faltantes. Seleccion requiere TODAS las filas, incluso las no certificables (false), IDs únicos y booleanos explícitos. No deduzcas certificados por el texto. Las filas marcadas deben tener cantidad entera positiva, máximo 1000 unidades marcadas en total. Para guardar solo la selección, omite estado y envía seleccion y version_certificados. Para aceptar con una selección nueva o histórica pendiente (NULL), envía estado=Aceptado, seleccion completa y version_certificados de la consulta vigente, en la misma operación. Si ya está revisada y no cambia la selección, acepta con estado=Aceptado y version_certificados sin seleccion. Muestra antes de confirmar cuántas unidades físicas se generarán, y si ya existe una solicitud no prometas una nueva. Si el servidor rechaza por conflicto de versión, vuelve a consultar y solicita una nueva confirmación, sin reintentar automáticamente. Reporta presolicitud devuelta por el servidor, sin inferir su creación. Para otros estados no envíes seleccion. Solo pueden modificar cotizaciones propias los roles Asesor de Ventas y Jefe de Ventas, conforme a los permisos efectivos del servidor.';

    public function schema(JsonSchema $schema): array
    {
        return [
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
