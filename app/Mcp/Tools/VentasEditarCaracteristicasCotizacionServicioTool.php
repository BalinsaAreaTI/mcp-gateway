<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\EsquemaLista;
use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

class VentasEditarCaracteristicasCotizacionServicioTool extends Tool
{
    use EsquemaLista;
    use LlamaAlSistema;

    protected string $name = 'ventas_editar_caracteristicas_cotizacion_servicio';

    protected string $title = 'Editar características de instrumentos';

    protected string $description = 'Con solo_certificado=true, edita exclusivamente conCertificado (booleano confirmado por usuario) para los IDs elegidos. En ese modo no requiere modelo. Sin ese modo, edita marca, material, modelo y capacidad de uno o varios instrumentos de una cotización por servicio. El modelo es obligatorio; en balanzas y termómetros son obligatorias marca y modelo; en pesas, material, modelo y capacidad válidos (con número). No se aceptan valores como "N/A" o "sin modelo". No funciona si la cotización está Aceptada, Rechazada o Finalizada (son definitivas). No inventes datos: si el usuario no los dio, pregúntalos. ANTES de llamarla: consulta la cotización con la herramienta de ver, muestra al usuario exactamente qué vas a cambiar (valor actual y valor nuevo) y pide su confirmación explícita. Solo se pueden modificar cotizaciones propias, con rol Asesor de Ventas o Jefe de Ventas.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Id de la cotización por servicio.')->required(),
            'solo_certificado' => $schema->boolean()->description('True para cambiar SOLO conCertificado de los IDs elegidos; no enviar caracteristicas tecnicas.'),
            'instrumentos' => $this->listaDeObjetos($schema, [
                'id' => $schema->integer()->required(),
                'modelo' => $schema->string(), 'conCertificado' => $schema->boolean(),
                'marca' => $schema->string(), 'material' => $schema->string(), 'capacidad_rango' => $schema->string(),
                'puntos_calibracion' => $schema->string()->max(255)->description('Solo termómetros (tipo 2). Ej.: 0, 25, 100 °C. Vacío: NO INDICA. Omitir para conservar.'),
            ], 'Instrumentos a cambiar; cada elemento: {"id": id del instrumento, "modelo": obligatorio, "marca": para balanzas y termómetros, "material": para pesas, "capacidad_rango": capacidad con unidad, p. ej. "30 kg"}.'),
        ];
    }

    public function handle(Request $request): Response
    {
        return $this->enviar($request, 'ventas/cotizaciones/servicio/' . (int) $request->get('id') . '/caracteristicas', [
            'solo_certificado' => $request->get('solo_certificado') ?? false,
            'instrumentos' => array_map(static fn(array $fila) => array_intersect_key($fila, array_flip(['id', 'modelo', 'marca', 'material', 'capacidad_rango', 'puntos_calibracion', 'conCertificado'])), $request->get('instrumentos') ?? []),
        ], 'No se pudo modificar: ');
    }
}
