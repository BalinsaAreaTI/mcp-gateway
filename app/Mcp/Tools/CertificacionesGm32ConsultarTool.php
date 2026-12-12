<?php
namespace App\Mcp\Tools;
use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
final class CertificacionesGm32ConsultarTool extends Tool {
 use LlamaAlSistema;
 protected string $name='certificaciones_gm32_consultar';
 protected string $title='Consultar expediente de origen GM32';
 protected string $description='Consulta expediente propio y su historial. propuesta_tw no es autorización; no abrir portal TW ni llamar herramientas que consulten el proveedor sin autorización expresa posterior del usuario. No consulta proveedor ni modifica registros.';
 public function schema(JsonSchema $schema): array {return ['cuenta'=>$schema->string()->max(254)->required(),'id'=>$schema->string()->max(36)->required()];}
 public function handle(Request $request): Response {return $this->consultar($request,'certificaciones/gm32/consultar',['cuenta'=>$request->get('cuenta'),'id'=>$request->get('id')]);}
}
