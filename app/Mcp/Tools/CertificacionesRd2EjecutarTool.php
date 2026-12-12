<?php
namespace App\Mcp\Tools;
use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
final class CertificacionesRd2EjecutarTool extends Tool {
 use LlamaAlSistema;
 protected string $name='certificaciones_rd2_ejecutar';
 protected string $title='RD2 Ejecutar reposicion documental';
 protected string $description='Escritura definitiva RD2 solo con respaldo, DBA, proteccion HTTP, ventana administrativa y autorizacion expresa del usuario para el plan exacto. Usa token de previsualizacion RD2 vigente, no token TW5. No reimporta, no modifica unidades ni auditorias originales. Consultar estado ante error o respuesta incierta.';
 public function schema(JsonSchema $schema):array{return ['token'=>$schema->string()->max(4096)->required(),'confirmado'=>$schema->boolean()->required()];}
 public function handle(Request $request):Response{return $this->enviar($request,'certificaciones/rd2/ejecutar',['token'=>$request->get('token'),'confirmado'=>$request->get('confirmado')]);}
}
