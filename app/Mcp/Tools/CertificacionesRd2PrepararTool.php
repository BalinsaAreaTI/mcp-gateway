<?php
namespace App\Mcp\Tools;
use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
final class CertificacionesRd2PrepararTool extends Tool {
 use LlamaAlSistema;
 protected string $name='certificaciones_rd2_preparar';
 protected string $title='RD2 Preparar reposicion documental';
 protected string $description='Previsualizacion RD2 sin escritura. Solo auditoria propia con registro y cobertura ausentes, temporal TW62 vigente del mismo original y procedencia Gmail GM2 propia. Solicitar autorizacion expresa posterior. No usar para reemisiones o diferencias.';
 public function schema(JsonSchema $schema):array{return ['operacion'=>$schema->integer()->min(1)->max(9007199254740991)->required(),'temporal'=>$schema->string()->max(36)->required(),'id_origen'=>$schema->integer()->min(1)->max(9007199254740991)->required()];}
 public function handle(Request $request):Response{return $this->enviar($request,'certificaciones/rd2/preparar',['operacion'=>$request->get('operacion'),'temporal'=>$request->get('temporal'),'id_origen'=>$request->get('id_origen')]);}
}
