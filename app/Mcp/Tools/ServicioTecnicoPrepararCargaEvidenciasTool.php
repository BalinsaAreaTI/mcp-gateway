<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

class ServicioTecnicoPrepararCargaEvidenciasTool extends Tool
{
    use LlamaAlSistema;

    protected string $name = 'servicio_tecnico_preparar_carga_evidencias';
    protected string $title = 'Crear enlace temporal para subir fotos';
    protected string $description = 'Genera un enlace firmado de 15 minutos para subir fotos al informe o resultado YA registrado. Devuelve el enlace al usuario, quien debe abrirlo con la sesión del mismo empleado. No afirma que las fotos están cargadas; consultar nuevamente el reporte para verificar. Consulta servicio_tecnico_ver_reporte antes: usa tarea_id, reporte_instrumento_id y version_actual devueltos, identifica el equipo y confirma destino y fase. Máximo 3 fotos en total por instrumento y fase; añade sin reemplazar. Ante error consulta nuevamente, no reintentes automáticamente.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'tarea_id' => $schema->integer()->min(1)->required(),
            'reporte_instrumento_id' => $schema->integer()->min(1)->required(),
            'fase' => $schema->string()->enum(['informe', 'resultado'])->required(),
            'version_actual' => $schema->string()->min(64)->max(64)->required(),
            'confirmado' => $schema->boolean()->description('Confirmación del usuario del destino y las fotos.')->required(),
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
        return $this->enviar($request, 'servicio-tecnico/reportes/' . $request->get('tarea_id') . '/evidencias/enlace', [
            'reporte_instrumento_id' => $request->get('reporte_instrumento_id'),
            'fase' => $request->get('fase'),
            'version_actual' => $request->get('version_actual'),
            'confirmado' => true,
        ]);
    }
}
