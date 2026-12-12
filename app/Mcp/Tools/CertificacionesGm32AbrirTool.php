<?php
namespace App\Mcp\Tools;
use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
final class CertificacionesGm32AbrirTool extends Tool {
 use LlamaAlSistema;
 protected string $name='certificaciones_gm32_abrir';
 protected string $title='Abrir expediente de origen GM32';
 protected string $description='Abre o recupera expediente de búsqueda por solicitud y unidad individual real, cuenta GM3 y periodo UTC [desde,hasta) de máximo 31 días. ciclo=1 inicialmente, no aumentar para eludir bloqueos. Antes verificar cobertura actual y diagnóstico si hay auditoría. No consulta Gmail ni TW, no modifica solicitudes. La búsqueda empieza en Gmail. Usar consulta_gmail literal y revisar cada página. No autoriza operaciones.';
 public function schema(JsonSchema $schema): array {return ['cuenta'=>$schema->string()->max(254)->required(),'solicitud'=>$schema->integer()->min(1)->max(2147483647)->required(),'unidad'=>$schema->integer()->min(1)->max(2147483647)->required(),'desde_epoch'=>$schema->integer()->min(946684800)->max(4102444800)->required(),'hasta_epoch'=>$schema->integer()->min(946684800)->max(4102444800)->required(),'ciclo'=>$schema->integer()->min(1)->max(10000)->required()];}
 public function handle(Request $request): Response {return $this->enviar($request,'certificaciones/gm32/abrir',['cuenta'=>$request->get('cuenta'),'solicitud'=>$request->get('solicitud'),'unidad'=>$request->get('unidad'),'desde_epoch'=>$request->get('desde_epoch'),'hasta_epoch'=>$request->get('hasta_epoch'),'ciclo'=>$request->get('ciclo')]);}
}
