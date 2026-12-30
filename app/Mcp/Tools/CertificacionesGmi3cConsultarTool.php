<?php
namespace App\Mcp\Tools;
use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
final class CertificacionesGmi3cConsultarTool extends Tool {
 use LlamaAlSistema;
 protected string $name='certificaciones_gmi3c_consultar';
 protected string $title='Previsualizar revalidación Gmail-first GMI-3C';
 protected string $description='Solo lectura. Consulta expediente GM32 propio, decisión GMI3B y cobertura local (diagnóstico propio TW71 exclusivamente local). Previsualiza el plan de revalidación Gmail si procede; no inicia Gmail, no crea permiso, no consulta TW, no descarga, no transfiere, no importa, no restaura. No ejecutar el plan ni abrir TW sin autorización y fase posterior.';
 public function schema(JsonSchema $schema):array{return ['cuenta'=>$schema->string()->max(254)->required(),'id'=>$schema->string()->max(36)->required()];}
 public function handle(Request $r):Response{return $this->consultar($r,'certificaciones/gmi3c/consultar',['cuenta'=>$r->get('cuenta'),'id'=>$r->get('id')]);}
}
