<?php
namespace App\Mcp\Tools;
use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
final class CertificacionesGm3ObservarTool extends Tool {
 use LlamaAlSistema;
 protected string $name='certificaciones_gm3_observar';
 protected string $title='Registrar adjuntos detectados GM3';
 protected string $description='Solo metadatos de Gmail, no PDF. payload JSON lista de hasta 20 objetos con mensaje, adjunto ID exactos, nombre PDF, bytes entero, remitente email, recibido_epoch UTC entero en ventana, asunto literal y coincidencias_nombre_tamano entero exactamente 1, comprobado enumerando todos los adjuntos del mensaje fresco (incluidos los que comparten nombre y tamano). Si hay mas de uno, informar bloqueo y no cerrar ventana. No inventar IDs, ni incluir cuerpos o tokens. GM31 reutiliza una fila por cuenta, mensaje, nombre exacto y bytes, solo como candidato documental, nunca como prueba SHA. IDs de adjunto pueden variar; contar IDs internos GM3 distintos al cerrar. No afirma SHA ni contenido original. Si falla, reconciliar y no cerrar ventana incompleta.';
 public function schema(JsonSchema $schema): array {return ['cuenta'=>$schema->string()->max(254)->required(),'ventana'=>$schema->string()->max(36)->required(),'payload'=>$schema->string()->max(131072)->required()];}
 public function handle(Request $request): Response {return $this->enviar($request,'certificaciones/gm3/observar',['cuenta'=>$request->get('cuenta'),'ventana'=>$request->get('ventana'),'payload'=>$request->get('payload')]);}
}
