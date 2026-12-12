<?php
namespace App\Mcp\Tools;
use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
final class CertificacionesGm4IniciarTool extends Tool {
    use LlamaAlSistema;
    protected string $name='certificaciones_gm4_iniciar';
    protected string $title='Iniciar supervision GM4';
    protected string $description='Escribe solo bitacora GM4. Requiere autorizacion de supervision. Proporcionar UUID v4 nuevo generado por agente y conservarlo ante error. Si hay ejecucion abierta devuelve la misma; no abrir otra. Manifiesto TW5 propio generado en servidor. No captura PDF ni importa.';
    public function schema(JsonSchema $schema): array {return ['ejecucion'=>$schema->string()->max(36)->required()];}
    public function handle(Request $request): Response {return $this->enviar($request,'certificaciones/gm4/iniciar',['ejecucion'=>$request->get('ejecucion')]);}
}
