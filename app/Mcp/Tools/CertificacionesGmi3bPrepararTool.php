<?php
namespace App\Mcp\Tools;
use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
final class CertificacionesGmi3bPrepararTool extends Tool {
 use LlamaAlSistema;
 protected string $name='certificaciones_gmi3b_preparar';
 protected string $title='Preparar propuesta pendiente de alternativa TW';
 protected string $description='Sólo tras autorización explícita para preparar, y una consulta GMI3B vigente: persiste una propuesta pendiente para UUID, versión y huellas exactas de búsqueda y política. Idempotente; no concede decisión ni ejecución. No abre TW, no descarga, no importa, no restaura. La decisión se registra personalmente por un administrador autenticado en la web.';
 public function schema(JsonSchema $schema): array {return ['cuenta'=>$schema->string()->max(254)->required(),'id'=>$schema->string()->max(36)->required(),'version_busqueda'=>$schema->integer()->min(3)->max(50)->required(),'huella_busqueda'=>$schema->string()->max(64)->required(),'huella_politica'=>$schema->string()->max(64)->required()];}
 public function handle(Request $request): Response {return $this->enviar($request,'certificaciones/gmi3b/preparar',['cuenta'=>$request->get('cuenta'),'id'=>$request->get('id'),'version_busqueda'=>$request->get('version_busqueda'),'huella_busqueda'=>$request->get('huella_busqueda'),'huella_politica'=>$request->get('huella_politica')]);}
}
