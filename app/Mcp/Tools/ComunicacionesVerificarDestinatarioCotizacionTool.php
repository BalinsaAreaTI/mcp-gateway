<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

final class ComunicacionesVerificarDestinatarioCotizacionTool extends Tool
{
    use LlamaAlSistema;

    protected string $name = 'comunicaciones_verificar_destinatario_cotizacion';
    protected string $title = 'Verificar destinatario de una cotizacion';
    protected string $description = 'VERIFICACION SOLO LECTURA antes de preparar una cotizacion por venta o servicio dirigida a un correo EXTERNO. Envia el ID INTERNO de la cotizacion, tipo y direccion exacta; Laravel valida el acceso del empleado, el cliente real del documento, CRM y reglas actuales. Si puede_preparar=true, continua con comunicaciones_preparar_envio_documento y su aprobacion correspondiente. Si el correo no existe en NINGUN cliente del CRM (ofrecer_alta_contacto=true), explica las DOS opciones: (A) REGISTRARLO como contacto del cliente y luego preparar un NUEVO correo, con posible nivel 1 tras registro verificado; (B) NO REGISTRARLO y preparar mediante comunicaciones_preparar_correo_multiple, indicando ese correo exacto en externos_sin_registrar: nivel 2 y aprobacion web. Solicita la eleccion del empleado ANTES de preparar. Para la opcion A, usa cliente_id verificado de esta respuesta y comunicaciones_preparar_alta_contacto (nombre obligatorio); revisa, solicita confirmacion explicita posterior, registra y vuelve a verificar antes de preparar un correo NUEVO. Si existe en otro cliente, bloquear (nivel 3); nunca ofrecer duplicarlo ni intentar el envio. Repite la verificacion para cada externo en Para, CC y CCO; ninguna seleccion de NO REGISTRAR permite saltar la comprobacion CRM. No uses un 403 generico como prueba de que el contacto falta. Nunca registrar ni enviar automaticamente. No se usa para hojas de salida, ni para cambiar la clasificacion de solicitudes existentes. No muestres los codigos internos al usuario; usa mensaje natural.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'tipo' => $schema->string()->description('cotizacion_venta o cotizacion_servicio, segun documento.')->required(),
            'referencia' => $schema->string()->description('ID INTERNO de la cotizacion como texto; nunca numero de presentacion.')->required(),
            'destinatario' => $schema->string()->description('Correo externo exacto que desea usar el empleado.')->required(),
        ];
    }

    public function handle(Request $request): Response
    {
        return $this->enviar($request, 'comunicaciones/destinatarios/cotizaciones/verificar', [
            'tipo' => $request->get('tipo'),
            'referencia' => (string) $request->get('referencia'),
            'destinatario' => $request->get('destinatario'),
        ], 'No se pudo comprobar el destinatario: ');
    }
}
