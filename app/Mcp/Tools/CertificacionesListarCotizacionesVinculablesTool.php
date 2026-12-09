<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class CertificacionesListarCotizacionesVinculablesTool extends Tool
{
    use LlamaAlSistema;

    protected string $name = 'certificaciones_listar_cotizaciones_vinculables';
    protected string $title = 'Listar cotizaciones de servicio vinculables';
    protected string $description = 'Lista cotizaciones de servicio activas, no vinculadas y del mismo cliente para una solicitud Guardada. Si la lista está limitada, busca por número exacto. Para una cotización ya vinculada, consulta su ID en la solicitud y previsualiza el modo individual.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->min(1)->required(),
            'buscar' => $schema->string()->max(20),
        ];
    }

    public function handle(Request $request): Response
    {
        $id = $request->get('id');
        if (! is_int($id) || $id < 1) {
            return Response::error('Indica identificadores enteros positivos.');
        }

        return $this->consultar($request, "certificaciones/solicitudes/{$id}/cotizaciones", $request->all(['buscar']));
    }
}
