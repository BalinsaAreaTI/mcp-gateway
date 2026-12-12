<?php
namespace App\Mcp\Tools;
use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
final class CertificacionesGm4DetalleTool extends Tool {
    use LlamaAlSistema;
    protected string $name='certificaciones_gm4_detalle';
    protected string $title='Consultar detalle y alertas GM4';
    protected string $description='Solo lectura. Pagina detalle persistido propio y cambios por operacion con siguiente_despues_de hasta hay_mas=false. No interpreta ausencia en pagina como perdida. No modifica registros.';
    public function schema(JsonSchema $schema): array {return ['ejecucion'=>$schema->string()->max(36)->required(),'despues_de'=>$schema->integer()->min(0)->max(9007199254740991),'limite'=>$schema->integer()->min(1)->max(10)];}
    public function handle(Request $request): Response {return $this->consultar($request,'certificaciones/gm4/detalle',['ejecucion'=>$request->get('ejecucion'),'despues_de'=>$request->get('despues_de'),'limite'=>$request->get('limite')]);}
}
