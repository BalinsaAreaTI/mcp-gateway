<?php
namespace App\Mcp\Tools;
use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
final class CertificacionesGm3CerrarTool extends Tool {
 use LlamaAlSistema;
 protected string $name='certificaciones_gm3_cerrar';
 protected string $title='Cerrar ventana de descubrimiento GM3';
 protected string $description='Solo tras recorrer todas las paginas de Gmail y guardar todos los adjuntos elegibles de la ventana. cantidad = IDs internos GM3 distintos devueltos por observar en toda la ventana, no IDs volatiles de Gmail. Si hay adjuntos no unicos o metadatos ambiguos, no cerrar. exploracion_completa=true declara el recorrido completo, no una autorizacion humana. Ante errores, IDs ausentes o paginas pendientes, no cerrar. Cerrar no importa documentos ni declara bandeja procesada.';
 public function schema(JsonSchema $schema): array {return ['cuenta'=>$schema->string()->max(254)->required(),'ventana'=>$schema->string()->max(36)->required(),'cantidad'=>$schema->integer()->min(0)->max(100000)->required(),'exploracion_completa'=>$schema->boolean()->required()];}
 public function handle(Request $request): Response {return $this->enviar($request,'certificaciones/gm3/cerrar',['cuenta'=>$request->get('cuenta'),'ventana'=>$request->get('ventana'),'cantidad'=>$request->get('cantidad'),'exploracion_completa'=>$request->get('exploracion_completa')]);}
}
