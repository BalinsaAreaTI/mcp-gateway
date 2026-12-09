<?php
namespace App\Mcp\Tools;
use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
final class CertificacionesGm3AbrirTool extends Tool {
 use LlamaAlSistema;
 protected string $name='certificaciones_gm3_abrir';
 protected string $title='Abrir o recuperar ventana Gmail GM3';
 protected string $description='Abre ventana persistente por cuenta Gmail permitida. Si existe abierta, devuelve la misma. Usa consulta_gmail exacta y pagina todos los mensajes desde el principio; comprueba fechas UTC y asunto que comienza con Envio de Certificados. No accede a Gmail ni autoriza transferencias o importaciones. No confundir apertura con consentimiento humano.';
 public function schema(JsonSchema $schema): array {return ['cuenta'=>$schema->string()->max(254)->required()];}
 public function handle(Request $request): Response {return $this->enviar($request,'certificaciones/gm3/abrir',['cuenta'=>$request->get('cuenta')]);}
}
