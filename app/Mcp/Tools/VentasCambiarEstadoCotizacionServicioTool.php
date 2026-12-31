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

    protected string $description = 'Cambia el estado de una cotización de servicio. Consulta primero el detalle y sus acciones permitidas; muestra el estado actual y el nuevo y pide confirmación explícita. Para aceptar desde el editor con revisión de ficha, precios y certificados, usa ventas_editar_instrumentos_cotizacion_servicio con aceptar=true. Solo los equipos elegibles y confirmados generan una solicitud Guardada, salvo que exista una vinculada. No infieras certificados a partir del texto ni prometas una nueva solicitud si el servidor no la creó. Al aceptar, el sistema crea o reutiliza el pendiente sin pedir datos opcionales. Informa el resultado devuelto en pendiente, sin registrarlo de nuevo.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'confirmar_certificados' => $schema->boolean()->description('Antes de aceptar, consulta todas las filas y muestra cuáles llevan certificado y cuántas unidades suman. Si son cero, indica «Ningún instrumento incluye certificado; se creará el pendiente sin solicitud». Pregunta si confirma o desea corregir. Si cambia la selección, resume de nuevo y espera confirmación explícita. Solo entonces envía true; obligatorio para aceptar.'),
            'id' => $schema->integer()->description('Id de la cotización por servicio.')->required(),
            'version' => $schema->string()->pattern('^[a-f0-9]{64}$')->description('Versión de ventas_ver_cotizacion_servicio obligatoria al aceptar. Para corregir o resolver filas sin revisar usa el editor combinado.'),
            'estado' => $schema->string()->description('Nuevo estado: Por Enviar, Pendiente, Aceptado, Rechazado, Finalizado o Sin Respuesta.')->required(),
        ];
    }

    public function handle(Request $request): Response
    {
        if ($request->get('estado') === 'Aceptado' && $request->get('confirmar_certificados') !== true) {
            return Response::error('Antes de aceptar, consulta todas las filas y muestra cuáles llevan certificado y cuántas unidades suman. Si son cero, indica «Ningún instrumento incluye certificado; se creará el pendiente sin solicitud». Pregunta si confirma o desea corregir. Si cambia la selección, resume de nuevo y espera confirmación explícita.');
        }
        $datos = ['estado' => $request->get('estado')];
        if ($datos['estado'] === 'Aceptado') {
            $version = $request->get('version');
            if (!is_string($version) || !preg_match('/\A[a-f0-9]{64}\z/', $version)) {
                return Response::error('Consulta y confirma la versión vigente de la cotización de servicio.');
            }
            $datos['version'] = $version;
        }
        return $this->enviar($request, 'ventas/cotizaciones/servicio/' . (int) $request->get('id') . '/estado', $datos, 'No se pudo modificar: ');
    }
}
