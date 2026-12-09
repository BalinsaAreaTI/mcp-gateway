<?php
namespace App\Mcp\Tools;
use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
final class CertificacionesGm3BandejaTool extends Tool {
 use LlamaAlSistema;
 protected string $name='certificaciones_gm3_bandeja';
 protected string $title='Consultar bandeja persistente GM3';
 protected string $description='GM31: el ID adjunto de bandeja es historico; leer mensaje fresco para obtener ID actual o nombre exacto unico. Para reconciliar calcular SHA256 y bytes del PDF original, nunca copiar huella candidata. Consulta por cuenta, pagina con siguiente_despues_de hasta hay_mas=false. Incluye pendientes e historicos. Si auditoria propia, verificar cobertura actual antes de omitir; no descargar por rutina. Si temporal existente, diagnosticar TW22; si falta origen, recuperar original y verificar SHA y bytes antes de GM2. Remitente prioritario no autentica identidad. No autoriza importaciones.';
 public function schema(JsonSchema $schema): array {return ['cuenta'=>$schema->string()->max(254)->required(),'despues_de'=>$schema->integer()->min(0)->max(9007199254740991)];}
 public function handle(Request $request): Response {return $this->consultar($request,'certificaciones/gm3/bandeja',['cuenta'=>$request->get('cuenta'),'despues_de'=>$request->get('despues_de')]);}
}
