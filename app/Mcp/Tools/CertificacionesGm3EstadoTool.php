<?php
namespace App\Mcp\Tools;
use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
final class CertificacionesGm3EstadoTool extends Tool {
    use LlamaAlSistema;
    protected string $name='certificaciones_gm3_estado';
    protected string $title='Consultar estado de ventana GM3';
    protected string $description='Solo lectura. Consulta cuenta propia, ventana abierta, cursor confirmado, ultima cerrada, cantidad y politica de escritura configurada. No abre ni cierra ventana. Usar antes y despues de respuesta incierta. No autoriza escrituras.';
    public function schema(JsonSchema $schema): array {return ['cuenta'=>$schema->string()->max(254)->required()];}
    public function handle(Request $request): Response {return $this->consultar($request,'certificaciones/gm3/estado',['cuenta'=>$request->get('cuenta')]);}
}
