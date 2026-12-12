<?php
namespace App\Mcp\Tools;
use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
final class CertificacionesGm4PasoTool extends Tool {
    use LlamaAlSistema;
    protected string $name='certificaciones_gm4_paso';
    protected string $title='Avanzar supervision GM4';
    protected string $description='Escribe solo evidencia GM4. Usa UUID y posicion exacta devuelta por servidor. Captura hasta tres diagnosticos TW71 propios en servidor, al llegar al total invocar un paso final para comparar y cerrar. Ante resultado incierto consulta gm4_estado antes de repetir. No forzar avance ni enviar estados declarados. No modifica documentos.';
    public function schema(JsonSchema $schema): array {return ['ejecucion'=>$schema->string()->max(36)->required(),'posicion'=>$schema->integer()->min(0)->max(2000)->required()];}
    public function handle(Request $request): Response {return $this->enviar($request,'certificaciones/gm4/paso',['ejecucion'=>$request->get('ejecucion'),'posicion'=>$request->get('posicion')]);}
}
