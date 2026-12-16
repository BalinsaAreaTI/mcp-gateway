<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\EsquemaLista;
use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

class VentasRegistrarCotizacionServicioTool extends Tool
{
    use EsquemaLista;
    use LlamaAlSistema;

    protected string $name = 'ventas_registrar_cotizacion_servicio';

    protected string $title = 'Registrar cotización por servicio';

    protected string $description = 'Crea UNA cotización por servicio DIRECTA (sin informe técnico; estado Pendiente) a nombre del usuario conectado, con uno o más instrumentos; el sistema calcula subtotal, IGV (18%) y total. Para cotizaciones desde un informe técnico usa ventas_registrar_cotizacion_servicio_desde_informe, previa consulta con ventas_ver_informe_cotizable. ANTES de llamarla: (1) obtén el id del cliente con ventas_buscar_clientes: el sistema rechaza clientes asignados a otro asesor (salvo clientes vencidos, con última factura de más de 2 meses) y clientes que ya tengan una cotización por servicio Pendiente de los últimos 14 días; (2) elige con el usuario la plantilla en ventas_plantillas_servicio; (3) consulta ventas_filtros_cotizaciones para escribir moneda, forma de pago, garantía, plazo y validez como ya se usan; (4) pregunta lo que falte (tipo de instrumento, trabajos, precio de cada uno, forma de pago) sin inventarlo; registra la capacidad de las balanzas, el rango de los termómetros o el valor nominal de las pesas con un valor numérico y su unidad; (5) pregunta y confirma conCertificado (true/false) por instrumento elegible sin inferirlo de palabras clave; en Otro usa false; muestra un resumen completo y pide confirmación explícita. Solo pueden registrar los roles Asesor de Ventas y Jefe de Ventas. Para condiciones del servicio ofrece usar las generales de ventas_filtros_cotizaciones o proponer una lista específica basada en los trabajos confirmados. No inventes compromisos: muestra el texto completo y pide aceptación antes de guardar. Envía condiciones como lista de textos; omitirla o enviar [] usa las generales. Las condiciones registradas se usan en vista previa, descarga y correo; una lista vacía usa las generales.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'cliente_id'    => $schema->integer()->description('Id del cliente (de ventas_buscar_clientes).')->required(),
            'plantilla_id'  => $schema->integer()->min(1)->description('Plantilla general de ventas_plantillas_servicio; si se omite, todos los instrumentos necesitan su propia plantilla.'),
            'solo_previsualizar' => $schema->boolean()->description('True: devuelve un enlace al PDF BORRADOR sin registrar la cotización. Si falla, no registrar como alternativa.'),
            'moneda'        => $schema->string()->description('Moneda: Soles o Dólares.')->required(),
            'forma_pago'    => $schema->string()->description('Forma de pago.')->required(),
            'instrumentos'  => $this->listaDeObjetos($schema, [
                'conCertificado' => $schema->boolean()->description('Confirmado por usuario: true si requiere certificado, false si no. No inferir del texto.')->required(),
                'tipo'                   => $schema->string()->max(30)->description('Balanza, Balanza camionera (si está habilitada), Termómetro, Pesa u Otro.')->required(),
                'plantilla_id'           => $schema->integer()->min(1)->description('Plantilla para este instrumento; por defecto usa la general.'),
                'precio'                 => $schema->number()->required(),
                'titulo_servicio'        => $schema->string()->description('Título de la fila; obligatorio para tipo Otro.'),
                'trabajos'               => $schema->string(),
                'marca'                  => $schema->string()->description('Marca del equipo; obligatoria para tipo Otro.'),
                'modelo'                 => $schema->string(),
                'numero_serie'           => $schema->string(),
                'codigo_int'             => $schema->string()->max(255)->description('Código interno o identificación del instrumento.'),
                'capacidad_rango'        => $schema->string(),
                'resolucion_division'    => $schema->string(),
                'clase_tipo_metrologico' => $schema->string(),
                'material'               => $schema->string(),
                'plataforma'             => $schema->string(),
                'clase_exactitud'        => $schema->string(),
                'bastago'                => $schema->string(),
            ], 'Instrumentos a cotizar; el título y los trabajos pueden proceder de la plantilla aplicable.')->required(),
            'descripcion'   => $schema->string()->description('Título de la cotización (por defecto, el nombre de la plantilla).'),
            'garantia'      => $schema->string()->description('Garantía del servicio. Opcional.'),
            'plazo_entrega' => $schema->string()->description('Plazo de entrega (por defecto "3 días hábiles").'),
            'validez'       => $schema->string()->description('Validez de la oferta, p. ej. "15 días". Opcional.'),
            'condiciones'   => $schema->array()->items($schema->string())->description('Lista de condiciones específicas acordadas según los trabajos (máximo 30, 1000 caracteres cada una). Omitir o enviar [] para usar las generales consultadas en ventas_filtros_cotizaciones.'),
            'fecha'         => $schema->string()->description('Fecha AAAA-MM-DD: hoy o hasta 7 días atrás (por defecto, hoy).'),
        ];
    }

    public function handle(Request $request): Response
    {
        $borrador = $request->get('solo_previsualizar', false);
        if (! is_bool($borrador)) {
            return Response::error('Indica solo_previsualizar como true o false.');
        }

        return $this->enviar($request, $borrador ? 'ventas/cotizaciones/servicio/borrador-pdf' : 'ventas/cotizaciones/servicio', [
            'cliente_id'    => $request->get('cliente_id'),
            'plantilla_id'  => $request->get('plantilla_id'),
            'moneda'        => $request->get('moneda'),
            'forma_pago'    => $request->get('forma_pago'),
            'descripcion'   => $request->get('descripcion'),
            'garantia'      => $request->get('garantia'),
            'plazo_entrega' => $request->get('plazo_entrega'),
            'validez'       => $request->get('validez'),
            'fecha'         => $request->get('fecha'),
            'condiciones'   => $request->get('condiciones'),
            'instrumentos'  => array_map(static fn(array $fila) => array_intersect_key($fila, array_flip([
                'conCertificado',
                'tipo', 'precio', 'plantilla_id', 'titulo_servicio', 'trabajos', 'marca', 'modelo', 'numero_serie', 'codigo_int', 'capacidad_rango',
                'resolucion_division', 'clase_tipo_metrologico', 'material', 'plataforma', 'clase_exactitud', 'bastago',
            ])), $request->get('instrumentos') ?? []),
        ], $borrador ? 'No se pudo previsualizar la cotización: ' : 'No se pudo registrar la cotización: ');
    }
}
