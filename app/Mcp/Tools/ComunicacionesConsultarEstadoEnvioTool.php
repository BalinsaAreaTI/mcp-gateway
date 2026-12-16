<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

class ComunicacionesConsultarEstadoEnvioTool extends Tool
{
    use LlamaAlSistema;

    protected string $name = 'comunicaciones_consultar_estado_envio';
    protected string $title = 'Consultar estado de un correo';
    protected string $description = 'Consulta el estado de un correo propio SIN modificarlo. Usa solicitud_id O, si se perdio la respuesta de una preparacion MCP multidocumento, la misma clave_idempotencia y documentos originales en el mismo orden. Recuperar no prepara ni aprueba: si queda preparado, usa la revision normal y solicita confirmacion expresa en otro turno o aprobacion en Balinsa Web segun su nivel. Si no se encuentra, no reintentes automaticamente. smtp_aceptado solo prueba aceptacion del servidor, no entrega ni lectura. resultado_incierto requiere revision, nunca reenviar automaticamente. No prometas seguimiento en segundo plano.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'solicitud_id' => $schema->integer()->description('ID numerico de la solicitud; no combinar con datos de recuperacion.'),
            'clave_idempotencia' => $schema->string()->min(24)->max(80)->pattern('^[A-Za-z0-9_-]+$')->description('Clave original de la preparacion MCP multidocumento; requiere documentos.'),
            'documentos' => $schema->array()->items($schema->object([
                'tipo' => $schema->string()->enum(ComunicacionesPrepararEnvioMultidocumentoTool::TIPOS)->required(),
                'referencia' => $schema->string()->pattern('^[1-9][0-9]{0,17}$')->required(),
            ]))->min(2)->max(5)->description('Lista completa de documentos originales en el mismo orden.'),
        ];
    }

    public function handle(Request $request): Response
    {
        $id = $request->get('solicitud_id');
        $clave = $request->get('clave_idempotencia');
        $documentos = $request->get('documentos');
        if (is_int($id) && $id > 0 && $clave === null && $documentos === null) {
            return $this->consultar($request, 'comunicaciones/envios/' . $id);
        }
        if ($id !== null || !is_string($clave) || !preg_match('/\A[A-Za-z0-9_-]{24,80}\z/D', $clave) || !is_array($documentos)) {
            return Response::error('Usa solicitud_id o la clave_idempotencia y documentos originales del lote.');
        }
        // La clave no se transmite en la URL.
        return $this->enviar($request, 'comunicaciones/envios/recuperar-multidocumento', [
            'clave_idempotencia' => $clave, 'documentos' => $documentos,
        ]);
    }
}
