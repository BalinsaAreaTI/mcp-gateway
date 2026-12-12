<?php
namespace App\Mcp\Tools;
use App\Mcp\Tools\Concerns\LlamaAlSistema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
final class CertificacionesRd2EstadoTool extends Tool {
 use LlamaAlSistema;
 protected string $name='certificaciones_rd2_estado';
 protected string $title='RD2 Estado reposicion documental';
 protected string $description='Solo lectura. Consulta reposicion RD2 propia por operacion TW5, incluido intento preparado y diagnostico vigente. No importa ni restaura. Ante resultado incierto consultar antes de reintentar.';
 public function schema(JsonSchema $schema):array{return ['operacion'=>$schema->integer()->min(1)->max(9007199254740991)->required()];}
 public function handle(Request $request):Response{return $this->consultar($request,'certificaciones/rd2/estado',['operacion'=>$request->get('operacion')]);}
}
