<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

class CertificacionesVincularCotizacionTool extends Tool
{
    use LlamaAlSistema;

    protected string $name = 'certificaciones_vincular_cotizacion';
    protected string $title = 'Confirmar vínculo de cotización de servicio';
    protected string $description = 'Después de mostrar la previa y obtener confirmación explícita, envía el mismo modo y las tres versiones (version_conciliacion es conciliacion.version). No copia características, no acepta la cotización ni aplica conciliación histórica. Si no se confirma el resultado, vuelve a consultar y no reintentes a ciegas.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->min(1)->required(),
            'cotizacion_id' => $schema->integer()->min(1)->required(),
            'modo' => $schema->string()->enum(['cabecera', 'individual'])->required(),
            'version' => $schema->string()->min(64)->max(64)->required(),
            'version_cotizacion' => $schema->string()->min(64)->max(64)->required(),
            'version_conciliacion' => $schema->string()->min(64)->max(64)->required(),
            'confirmado' => $schema->boolean()->required(),
        ];
    }

    public function handle(Request $request): Response
    {
        $id = $request->get('id');
        $cotizacion_id = $request->get('cotizacion_id');
        if (! is_int($id) || $id < 1 || ! is_int($cotizacion_id) || $cotizacion_id < 1) {
            return Response::error('Indica identificadores enteros positivos.');
        }
        if (! in_array($request->get('modo'), ['cabecera', 'individual'], true)) {
            return Response::error('El modo debe ser cabecera o individual.');
        }
        if ($request->get('confirmado') !== true) {
            return Response::error('Se requiere confirmación explícita de la propuesta revisada.');
        }

        return $this->enviar($request, "certificaciones/solicitudes/{$id}/cotizaciones", $request->all(['cotizacion_id', 'modo', 'version', 'version_cotizacion', 'version_conciliacion', 'confirmado']), 'No se pudo vincular: ');
    }
}
