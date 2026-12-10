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
    protected string $description = 'ACCION REAL: usar solo cuando el empleado pida imprimir directamente un documento autorizado. Para una solicitud de certificacion, verifica el numero con certificaciones_ver_solicitud y usa su idCertificado. Si pide imprimir despues del correo, usa imprimir_despues en la preparacion del correo, no esta herramienta. La impresion directa no envia correo al cliente. Usa una impresora autorizada de comunicaciones_impresoras_disponibles; nunca correos, archivos, URL ni copias multiples. Llama una sola vez; consulta el estado con comunicaciones_consultar_estado_impresion. Encolado o smtp_aceptado no confirman impresion fisica. No expongas el correo de la impresora.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'tipo' => $schema->string()->description('cotizacion_venta, cotizacion_servicio, hoja_salida, solicitud_certificacion, certificado_calibracion o reporte_tecnico, solo si el servidor habilita el tipo.')->required(),
            'referencia' => $schema->string()->description('ID interno como texto: idCertificado para solicitud_certificacion; ID de archivo para certificado_calibracion; reportes_instrumentos.id para reporte_tecnico.')->required(),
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
