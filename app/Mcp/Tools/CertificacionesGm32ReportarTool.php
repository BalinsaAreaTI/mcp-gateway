<?php
namespace App\Mcp\Tools;
use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
final class CertificacionesGm32ReportarTool extends Tool {
 use LlamaAlSistema;
 protected string $name='certificaciones_gm32_reportar';
 protected string $title='Reportar expediente de origen GM32';
 protected string $description='Persiste evidencia declarada por Work, no verificada por proveedor. payload JSON objeto con consulta exacta, resultado sin_compatible/candidato/revision/incompleta/error, completa boolean, paginas/mensajes/candidatos/descartados/pendientes/compatibles enteros, codigo A-Z0-9_, mensajes_candidatos lista hasta 20 IDs Gmail reales. candidatos=descartados+pendientes+compatibles. sin_compatible solo tras paginar todo, verificar fechas y descartar todos; no usar por errores o adjuntos ambiguos. candidato exige uno compatible sin pendientes y su ID mensaje. Spam requiere revisión. Proponer TW solo tras las tres búsquedas sin compatible; nunca consultar TW sin autorización expresa posterior. No emite permisos. Consultar expediente ante respuesta incierta.';
 public function schema(JsonSchema $schema): array {return ['cuenta'=>$schema->string()->max(254)->required(),'id'=>$schema->string()->max(36)->required(),'version'=>$schema->integer()->min(0)->max(50)->required(),'etapa'=>$schema->string()->enum(['gmail_normal','gmail_ampliada','gmail_spam'])->required(),'payload'=>$schema->string()->max(4096)->required()];}
 public function handle(Request $request): Response {return $this->enviar($request,'certificaciones/gm32/reportar',['cuenta'=>$request->get('cuenta'),'id'=>$request->get('id'),'version'=>$request->get('version'),'etapa'=>$request->get('etapa'),'payload'=>$request->get('payload')]);}
}
