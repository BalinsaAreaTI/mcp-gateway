<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

class ServicioTecnicoSubirEvidenciasTool extends Tool
{
    use LlamaAlSistema;

    protected string $name = 'servicio_tecnico_subir_evidencias';
    protected string $title = 'Subir fotos al informe o resultado';
    protected string $description = 'Adjunta fotografías reales del usuario a un informe o resultado YA registrado. Usa base64 solo si el cliente permite leer los bytes del adjunto; nunca inventes contenido ni leas rutas del servidor. Si no tienes acceso a los bytes o el tamaño excede los límites del cliente, usa servicio_tecnico_preparar_carga_evidencias. Consulta servicio_tecnico_ver_reporte antes: usa tarea_id, reporte_instrumento_id y version_actual devueltos, identifica el equipo y confirma destino y fase. Máximo 3 fotos en total por instrumento y fase; añade sin reemplazar. Ante error consulta nuevamente, no reintentes automáticamente.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'tarea_id' => $schema->integer()->min(1)->required(),
            'reporte_instrumento_id' => $schema->integer()->min(1)->required(),
            'fase' => $schema->string()->enum(['informe', 'resultado'])->required(),
            'version_actual' => $schema->string()->min(64)->max(64)->required(),
            'confirmado' => $schema->boolean()->description('Confirmación del usuario del destino y las fotos.')->required(),
            'fotos' => $schema->array()->min(1)->max(3)->items($schema->string()->max(13981016))->description('Contenido base64 puro de 1 a 3 imágenes JPEG, PNG o WebP, máximo 10 MiB cada una. Solo archivos reales proporcionados por el usuario; no URLs ni rutas locales.')->required(),
        ];
    }

    public function handle(Request $request): Response
    {
        foreach (['tarea_id', 'reporte_instrumento_id'] as $campo) {
            if (! is_int($request->get($campo)) || $request->get($campo) < 1) return Response::error('Identificador inválido. Consulta el reporte.');
        }
        if (! in_array($request->get('fase'), ['informe', 'resultado'], true) || $request->get('confirmado') !== true
            || ! is_string($request->get('version_actual')) || ! preg_match('/^[a-f0-9]{64}$/', $request->get('version_actual'))) {
            return Response::error('Indica fase, versión vigente y confirmación del usuario.');
        }
        $fotos = $request->get('fotos');
        if (! is_array($fotos) || ! array_is_list($fotos) || count($fotos) < 1 || count($fotos) > 3) return Response::error('Envía entre 1 y 3 fotografías.');
        foreach ($fotos as $foto) {
            if (! is_string($foto) || strlen($foto) > 13981016 || $foto === '' || base64_decode($foto, true) === false) return Response::error('Fotografía base64 inválida o demasiado grande. Usa el enlace de carga.');
        }
        return $this->enviar($request, 'servicio-tecnico/reportes/' . $request->get('tarea_id') . '/evidencias', [
            'reporte_instrumento_id' => $request->get('reporte_instrumento_id'),
            'fase' => $request->get('fase'),
            'version_actual' => $request->get('version_actual'),
            'confirmado' => true,
            'fotos' => $request->get('fotos'),
        ]);
    }
}
