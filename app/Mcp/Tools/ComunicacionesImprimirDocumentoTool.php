<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

final class ComunicacionesImprimirDocumentoTool extends Tool
{
    use LlamaAlSistema;

    protected string $name = 'comunicaciones_imprimir_documento';
    protected string $title = 'Imprimir documento en Balinsa';
    protected string $description = 'ACCION REAL SIN APROBACION ADICIONAL: usar SOLO si el empleado pide imprimir un documento autorizado en Balinsa, incluidos certificado_calibracion y reporte_tecnico cerrado si estan habilitados. Nunca imprimir directamente solicitud_certificacion: solo mediante imprimir_despues en el correo aprobado y aceptado por SMTP. La impresion directa no envia correo al cliente ni requiere CRM. Usa el ID interno y un codigo devuelto por comunicaciones_impresoras_disponibles; nunca correos, archivos, URL ni copias multiples. Llama una sola vez; si se pide comprobar, usa comunicaciones_consultar_estado_impresion. Informa el estado real: encolado o smtp_aceptado no prueban impresion fisica. No expongas el correo de la impresora.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'tipo' => $schema->string()->description('cotizacion_venta, cotizacion_servicio, hoja_salida, certificado_calibracion o reporte_tecnico, solo si el servidor habilita el tipo. Nunca solicitud_certificacion por impresion directa.')->required(),
            'referencia' => $schema->string()->description('ID interno como texto; para certificado_calibracion, ID de archivo, no de solicitud; para reporte_tecnico, reportes_instrumentos.id, no ID del reporte ni folio.')->required(),
            'impresora' => $schema->string()->description('Codigo habilitado, por ejemplo principal. Si no se indica, se usa principal.'),
            'clave_idempotencia' => $schema->string()->description('Clave unica opcional 24-80 caracteres. Reutilizar la misma solo para repetir exactamente la misma accion.'),
        ];
    }

    public function handle(Request $request): Response
    {
        return $this->enviar($request, 'comunicaciones/impresiones', [
            'tipo' => $request->get('tipo'),
            'referencia' => (string) $request->get('referencia'),
            'impresora' => $request->get('impresora'),
            'clave_idempotencia' => $request->get('clave_idempotencia'),
        ], 'No se pudo solicitar la impresion: ');
    }
}
