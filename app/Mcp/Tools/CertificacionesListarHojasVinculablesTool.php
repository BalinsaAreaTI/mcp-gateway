<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class CertificacionesListarHojasVinculablesTool extends Tool
{
    use LlamaAlSistema;

    protected string $name = 'certificaciones_listar_hojas_vinculables';
    protected string $title = 'Listar hojas de salida vinculables';
    protected string $description = 'Lista hojas de salida no canceladas del mismo cliente para una solicitud activa Guardada o Pre-Solicitud. Si la lista está limitada, consulta por ID exacto.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->min(1)->required(),
            'hoja' => $schema->integer()->min(1),
        ];
    }

    public function handle(Request $request): Response
    {
        $id = $request->get('id');
        if (! is_int($id) || $id < 1) {
            return Response::error('Indica identificadores enteros positivos.');
        }

        return $this->consultar($request, "certificaciones/solicitudes/{$id}/vinculo-tecnico", $request->all(['hoja']));
    }
}
