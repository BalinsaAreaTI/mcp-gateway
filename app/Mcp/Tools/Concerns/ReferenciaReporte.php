<?php

namespace App\Mcp\Tools\Concerns;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

trait ReferenciaReporte
{
    protected function esquemaReferencia(JsonSchema $schema): array
    {
        return [
            'tarea_id' => $schema->integer()->min(1)->description('ID interno de tarea. Envía exactamente una referencia de tarea, pendiente o cliente.'),
            'numero_tarea' => $schema->integer()->min(1)->description('Número de tarea/hoja de salida indicado por el usuario; corresponde al ID de la tarea.'),
            'pendiente_id' => $schema->integer()->min(1)->description('Número del pendiente; no es el ID de tarea. Si tiene varias tareas se solicita elegir.'),
            'cliente_id' => $schema->integer()->min(1)->description('ID del cliente. Si tiene varias tareas se solicita elegir.'),
            'cliente' => $schema->string()->min(1)->max(100)->description('Nombre o parte del nombre del cliente. Nunca elegir arbitrariamente entre varias tareas.'),
        ];
    }

    protected function referencia(Request $request): array
    {
        $datos = [];
        foreach (['tarea_id', 'numero_tarea', 'pendiente_id', 'cliente_id', 'cliente'] as $campo) {
            if ($request->get($campo) !== null) $datos[$campo] = $request->get($campo);
        }
        return $datos;
    }

    protected function referenciaValida(Request $request): bool
    {
        $datos = $this->referencia($request);
        if (count($datos) !== 1) return false;
        $campo = array_key_first($datos);
        $valor = $datos[$campo];
        return $campo === 'cliente'
            ? is_string($valor) && trim($valor) !== '' && mb_strlen($valor) <= 100
            : is_int($valor) && $valor > 0;
    }
}
