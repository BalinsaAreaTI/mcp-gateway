<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

class CertificacionesDesvincularCertificadoTool extends Tool
{
    use LlamaAlSistema;

    protected string $name = 'certificaciones_desvincular_certificado';
    protected string $title = 'Quitar una unidad de un PDF compartido';
    protected string $description = 'Solo Gerencia o Area de TI. Consulta solicitud Guardada, version_actual y cobertura vigente del archivo; muestra la unidad a quitar y las que conservarán el PDF y pide confirmación explícita. Solo desvincula una unidad: nunca borra el PDF ni su último vínculo. Los documentos protegidos por auditoría TW requieren revisión administrativa. Si la cobertura o versión cambió, consulta y confirma de nuevo.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->min(1)->description('ID de la solicitud.')->required(),
            'archivo_id' => $schema->integer()->min(1)->description('ID del PDF compartido.')->required(),
            'id_unidad' => $schema->integer()->min(1)->description('ID de la unidad física a desvincular.')->required(),
            'unidades_esperadas' => $schema->integer()->min(2)->description('Número de unidades cubiertas antes del cambio, según la última consulta.')->required(),
            'version_actual' => $schema->string()->required(),
            'confirmado' => $schema->boolean()->required(),
        ];
    }

    public function handle(Request $request): Response
    {
        $id = $request->get('id');
        $archivo = $request->get('archivo_id');
        if (!is_int($id) || $id < 1 || !is_int($archivo) || $archivo < 1 || $request->get('confirmado') !== true) {
            return Response::error('Indique solicitud y archivo válidos y obtenga confirmación explícita.');
        }

        return $this->enviar($request, "certificaciones/solicitudes/{$id}/archivos/{$archivo}/desvincular", [
            'version_actual' => $request->get('version_actual'), 'confirmado' => true,
            'id_unidad' => $request->get('id_unidad'), 'unidades_esperadas' => $request->get('unidades_esperadas'),
        ], 'No se pudo desvincular el certificado: ');
    }
}
