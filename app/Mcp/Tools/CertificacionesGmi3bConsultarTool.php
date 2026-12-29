<?php
namespace App\Mcp\Tools;
use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
final class CertificacionesGmi3bConsultarTool extends Tool {
 use LlamaAlSistema;
 protected string $name='certificaciones_gmi3b_consultar';
 protected string $title='Consultar alternativa TW GMI-3B';
 protected string $description='Solo lectura de un expediente GM32 propio y su alternativa administrativa. La evidencia es declarada, no verificada por proveedor. Una decisión autorizada no permite ejecutar TW en GMI-3B. No abre el portal ni modifica registros.';
 public function schema(JsonSchema $schema): array {return ['cuenta'=>$schema->string()->max(254)->required(),'id'=>$schema->string()->max(36)->required()];}
 public function handle(Request $request): Response {return $this->consultar($request,'certificaciones/gmi3b/consultar',['cuenta'=>$request->get('cuenta'),'id'=>$request->get('id')]);}
}
