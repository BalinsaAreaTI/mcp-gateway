<?php
namespace App\Mcp\Tools;
use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
final class CertificacionesGm3ReportarTool extends Tool {
 use LlamaAlSistema;
 protected string $name='certificaciones_gm3_reportar';
 protected string $title='Registrar incidencia observada GM3';
 protected string $description='Registra ultimo resultado declarado para un adjunto propio. resultado sin_solicitud, bloqueado, error_temporal, no_certificado o evaluado; codigo tecnico corto A-Z 0-9 guion bajo. No marca importado, no descarta permanentemente, no modifica otro modulo. No introducir mensajes privados ni secretos.';
 public function schema(JsonSchema $schema): array {return ['cuenta'=>$schema->string()->max(254)->required(),'id'=>$schema->integer()->min(1)->max(9007199254740991)->required(),'resultado'=>$schema->string()->enum(['sin_solicitud','bloqueado','error_temporal','no_certificado','evaluado'])->required(),'codigo'=>$schema->string()->max(80)->required()];}
 public function handle(Request $request): Response {return $this->enviar($request,'certificaciones/gm3/reportar',['cuenta'=>$request->get('cuenta'),'id'=>$request->get('id'),'resultado'=>$request->get('resultado'),'codigo'=>$request->get('codigo')]);}
}
