<?php
namespace App\Mcp\Tools;
use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
final class CertificacionesGm4EstadoTool extends Tool {
    use LlamaAlSistema;
    protected string $name='certificaciones_gm4_estado';
    protected string $title='Consultar supervision GM4';
    protected string $description='Solo lectura. Consulta una ejecucion propia por UUID o ultima ejecucion y ultima base completa. No abre ni captura. Ante respuesta incierta consulta el estado. Inconclusa no reemplaza base completa.';
    public function schema(JsonSchema $schema): array {return ['ejecucion'=>$schema->string()->max(36)];}
    public function handle(Request $request): Response {return $this->consultar($request,'certificaciones/gm4/estado',['ejecucion'=>$request->get('ejecucion')]);}
}
