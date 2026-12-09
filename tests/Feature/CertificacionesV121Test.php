<?php

namespace Tests\Feature;

use App\Http\Controllers\Mcp\McpCertificacionesController;
use App\Http\Controllers\Mcp\McpCertificacionesEdicionController;
use App\Http\Controllers\Mcp\McpCertificacionesEscrituraController;
use App\Http\Controllers\Mcp\McpCertificacionesImportacionController;
use App\Models\User;
use App\Services\Certificaciones\PortalCertificados;
use App\Services\Comunicaciones\Adaptadores\CertificadoCalibracionAdapter;
use App\Services\Comunicaciones\Aprobaciones\ContextoPolitica;
use App\Services\Comunicaciones\Aprobaciones\PoliticaAprobacionEnvio;
use App\Services\Comunicaciones\Correo\DistribucionCertificados;
use App\Services\Comunicaciones\DTO\ContextoDocumento;
use App\Services\Comunicaciones\RegistroDocumentos;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Monolog\Handler\NullHandler;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class CertificacionesV121Test extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $base = base_path('entregas/actualizacion-certificaciones-v1.21.0/sistema');
        if (! is_dir($base)) {
            $base = base_path();
        }
        require_once $base.'/app/Http/Controllers/Mcp/McpCertificacionesController.php';
        require_once $base.'/app/Http/Controllers/Mcp/McpCertificacionesEscrituraController.php';
        config(['database.default' => 'cert_test', 'database.connections.cert_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'logging.default' => 'cert_test', 'logging.channels.cert_test' => ['driver' => 'monolog', 'handler' => NullHandler::class],
            'mcp.certificaciones_roles' => ['Administracion', 'Area de TI', 'Operaciones'],
            'mcp.roles_acceso_total' => ['Gerencia'], 'mcp.certificaciones_roles_bloqueados' => ['Servicio Tecnico', 'Area de Almacen'],
            'mcp.certificaciones_roles_registrar' => ['Administracion'], 'mcp.certificaciones_roles_subir' => ['Administracion'],
            'mcp.certificaciones_roles_eliminar' => ['Area de TI', 'Gerencia'],
            'mcp.certificaciones_formas' => ['CILINDRICA SOLA'], 'mcp.certificaciones_materiales' => ['ACERO INOXIDABLE']]);
        DB::purge('cert_test');
        $this->assertSame(':memory:', DB::connection()->getConfig('database'));
        // Adapt only MySQL date functions for SQLite; keep controller query predicates intact.
        DB::connection()->getPdo()->sqliteCreateFunction('DATE_FORMAT', fn ($d, $f) => $d ? substr($d, 0, 10) : null, 2);
        DB::connection()->getPdo()->sqliteCreateFunction('STR_TO_DATE', fn ($d, $f) => \DateTimeImmutable::createFromFormat('!d/m/Y', $d)?->format('Y-m-d'), 2);
        Schema::create('tbprovincias', fn (Blueprint $t) => $t->id());
        Schema::create('clientes', function (Blueprint $t) {
            $t->id();
            $t->string('razonSocial');
            $t->string('numeroDocumento');
            $t->string('direccion');
            $t->string('cli_direccion2')->nullable();
            $t->integer('tbprovincia_id');
            $t->integer('estado_eliminado')->default(1);
        });
        Schema::create('tb_certificado', function (Blueprint $t) {
            $t->increments('idCertificado');
            $t->integer('idCliente');
            $t->integer('estado_soli')->default(1);
            $t->string('estadoSolicitud')->default('Guardada');
            $t->integer('parent_solicitud_id')->nullable();
            $t->integer('dato_contacto_id')->nullable();
            foreach (['direccionCertificado', 'fechaSolicitud', 'fechaCaducidad', 'tiempoCaducidad', 'contactoCertificado', 'telefonoContactoCertificado', 'estadoRenovacion'] as $c) {
                $t->string($c)->nullable();
            } $t->timestamps();
        });
        Schema::create('tb_instrumento', function (Blueprint $t) {
            $t->increments('id_Instrumento');
            $t->integer('id_certificado');
            $t->integer('cantidad');
            foreach (['tipoInstrumento', 'marca', 'modelo', 'procedencia', 'valorNominal', 'capacidadMax', 'forma', 'material', 'clase_exactitud', 'interbaloDesde', 'interbaloHasta', 'resolucion', 'elementoSensor', 'serie', 'puntosCalibracion'] as $c) {
                $t->text($c)->nullable();
            }
        });
        Schema::create('tb_certificado_archivo', function (Blueprint $t) {
            $t->increments('id_archivo');
            $t->integer('id_certificado');
            $t->integer('id_instrumento');
            $t->string('serie')->nullable();
            $t->string('nombre_original')->nullable();
            $t->string('ruta')->nullable();
            $t->string('mime')->nullable();
            $t->integer('size')->nullable();
            $t->timestamps();
        });
        Schema::create('datos', function (Blueprint $t) {
            $t->id();
            $t->integer('cliente_id');
            foreach (['nombre', 'telefono', 'correo', 'cargo'] as $c) {
                $t->string($c)->nullable();
            } $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('tb_pesa_clase_exactitud', function (Blueprint $t) {
            $t->id();
            $t->string('nombre');
        });
        Schema::create('mcp_certificacion_catalogo_lock', fn (Blueprint $t) => $t->id());
        Schema::create('mcp_certificacion_operaciones', function (Blueprint $t) {
            $t->id();
            $t->integer('user_id');
            $t->string('clave');
            $t->string('huella');
            $t->text('respuesta')->nullable();
            $t->unique(['user_id', 'clave']);
            $t->timestamps();
        });
        DB::table('tbprovincias')->insert(['id' => 1]);
        DB::table('clientes')->insert(['id' => 1, 'razonSocial' => 'Cliente A', 'numeroDocumento' => '20123456789', 'direccion' => 'Principal', 'cli_direccion2' => 'Planta', 'tbprovincia_id' => 1]);
        DB::table('tb_pesa_clase_exactitud')->insert(['nombre' => 'M1']);
        DB::table('mcp_certificacion_catalogo_lock')->insert(['id' => 1]);
        DB::table('tb_certificado')->insert(['idCertificado' => 1, 'idCliente' => 1, 'fechaSolicitud' => '31/01/2026', 'fechaCaducidad' => '2026-11-10', 'created_at' => '2026-10-01 10:00:00', 'direccionCertificado' => 'Planta']);
        require_once dirname($base).'/pruebas/soporte/Contratos/DocumentoAdjuntable.php';
        require_once dirname($base).'/pruebas/soporte/DTO/DescriptorDocumento.php';
        require_once dirname($base).'/pruebas/soporte/DTO/AdjuntoDocumento.php';
        require_once dirname($base).'/pruebas/soporte/DTO/ContextoDocumento.php';
        require_once dirname($base).'/pruebas/soporte/HuellaDocumento.php';
        require_once dirname($base).'/pruebas/soporte/RegistroDocumentos.php';
        require_once dirname($base).'/pruebas/soporte/Aprobaciones/ContextoPolitica.php';
        require_once dirname($base).'/pruebas/soporte/Aprobaciones/ClientesCrmPorCorreo.php';
        foreach (['Aprobaciones/ClientePropietarioDocumento.php', 'Aprobaciones/PoliticaAprobacionEnvio.php', 'Correo/DistribucionCertificados.php', 'Adaptadores/CertificadoCalibracionAdapter.php'] as $f) {
            require_once $base.'/app/Services/Comunicaciones/'.$f;
        }
        require_once $base.'/app/Http/Controllers/Mcp/McpCertificacionesEdicionController.php';
        require_once $base.'/app/Services/Certificaciones/PortalCertificados.php';
        require_once $base.'/app/Services/Certificaciones/CoincidenciaCertificado.php';
        require_once $base.'/app/Http/Controllers/Mcp/McpCertificacionesImportacionController.php';
        (require $base.'/database/migrations/2026_11_20_000001_create_mcp_certificado_importaciones.php')->up();
        Storage::fake('certificados');
        DB::table('tb_certificado')->where('idCertificado', 1)->update(['fechaSolicitud' => '20/11/2026', 'fechaCaducidad' => '2027-11-20']);
        DB::table('tb_instrumento')->insert(['id_Instrumento' => 1, 'id_certificado' => 1, 'cantidad' => 2, 'tipoInstrumento' => 'Balanza',
            'marca' => 'Marca', 'modelo' => 'Modelo', 'serie' => '[{"num_serie":"S1","identificacion":"I1"},{"num_serie":"S2","identificacion":"I2"}]']);
    }

    private function req(array $data = [], array $roles = ['Administracion']): Request
    {
        $user = new User;
        $user->id = 10;
        $user->setRelation('roles', collect(array_map(fn ($name) => (object) ['name' => $name], $roles)));
        $r = Request::create('/', 'POST', $data);
        $r->setUserResolver(fn () => $user);

        return $r;
    }

    private function version(): string
    {
        return (new McpCertificacionesController)->ver($this->req(), 1)->getData(true)['version_actual'];
    }

    private function editData(array $extra): array
    {
        return $extra + ['confirmado' => true, 'version_actual' => $this->version(), 'clave_operacion' => '12345678-1234-4234-8234-123456789abc'];
    }

    private function item(string $ref, string $serie): array
    {
        return ['referencia' => $ref, 'solicitud_id' => 1, 'instrumento_id' => 1, 'serie' => $serie, 'version_actual' => $this->version()];
    }

    private function portal(): void
    {
        $provider = new class implements PortalCertificados
        {
            public function descargarVerificado(User $usuario, string $ref): array
            {
                if ($ref === 'secret') {
                    throw new HttpException(401, 'PASSWORD-DO-NOT-LEAK');
                }
                if ($ref === 'changed') {
                    DB::table('tb_certificado')->where('idCertificado', 1)->update(['direccionCertificado' => 'Cambio concurrente']);
                }

                return ['contenido' => $ref === 'bad_pdf' ? '<html>Error</html>' : "%PDF-1.4\n% fixture ".$ref."\n%%EOF", 'numero' => $ref, 'estado' => 'emitido',
                    'documento_cliente' => $ref === 'wrong' ? '99999999999' : '20123456789',
                    'tipo' => 'Balanza', 'marca' => 'Marca', 'modelo' => 'Modelo', 'serie' => $ref === 'two' ? 'S2' : 'S1',
                    'identificacion' => $ref === 'two' ? 'I2' : 'I1', 'fecha_emision' => '2026-11-20', 'fecha_caducidad' => '2027-11-20'];
            }
        };
        app()->instance(get_class($provider), $provider);
        config(['certificaciones_portales.portales.demo' => ['habilitado' => true, 'adaptador' => get_class($provider)]]);
    }

    private function importar(array $items): array
    {
        return (new McpCertificacionesImportacionController)->importar(
            $this->req(['portal' => 'demo', 'confirmado' => true, 'elementos' => $items]))->getData(true);
    }

    public function test_edicion_parcial_conserva_ids_y_agrega_sin_duplicar_reintento(): void
    {
        $ctl = new McpCertificacionesEdicionController;
        $data = $this->editData(['general' => ['estadoSolicitud' => 'Pre-Solicitud', 'contactoCertificado' => ''],
            'instrumentos' => [['id_Instrumento' => 1, 'marca' => 'Nueva'], ['tipoInstrumento' => 'Pesa', 'cantidad' => 1, 'serie' => [['num_serie' => 'P1']]]]]);
        $result = $ctl->editar($this->req($data), 1)->getData(true);
        $this->assertSame(1, $result['instrumentos_agregados']);
        $this->assertTrue($ctl->editar($this->req($data), 1)->getData(true)['repetida']);
        $this->assertSame(2, DB::table('tb_instrumento')->count());
        $this->assertSame('Modelo', DB::table('tb_instrumento')->where('id_Instrumento', 1)->value('modelo'));
        $this->assertSame(2, DB::table('tb_instrumento')->where('id_Instrumento', 1)->value('cantidad'));
        $this->assertSame('Pre-Solicitud', DB::table('tb_certificado')->value('estadoSolicitud'));
    }

    public function test_edicion_no_cambia_cantidad_existente(): void
    {
        $this->expectException(HttpException::class);
        (new McpCertificacionesEdicionController)->editar($this->req($this->editData(['instrumentos' => [['id_Instrumento' => 1, 'cantidad' => 3]]])), 1);
    }

    public function test_edicion_serie_de_otro_instrumento_y_rol_bloqueado(): void
    {
        $ctl = new McpCertificacionesEdicionController;
        try {
            $ctl->editar($this->req($this->editData(['instrumentos' => [['id_Instrumento' => 999, 'marca' => 'Otra']]])), 1);
            $this->fail();
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
        $this->expectException(HttpException::class);
        $ctl->verEdicion($this->req([], ['Operaciones']), 1);
    }

    public function test_gerencia_elimina_solo_sin_adjuntos_y_administracion_no(): void
    {
        $data = ['confirmado' => true, 'version_actual' => $this->version()];
        $ctl = new McpCertificacionesEscrituraController;
        try {
            $ctl->eliminar($this->req($data), 1);
            $this->fail();
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $ctl->eliminar($this->req($data, ['Gerencia']), 1);
        $this->assertSame(0, DB::table('tb_certificado')->value('estado_soli'));
    }

    public function test_adjuntos_bloquean_edicion_y_baja(): void
    {
        DB::table('tb_certificado_archivo')->insert(['id_certificado' => 1, 'id_instrumento' => 1, 'serie' => 'S1']);
        $ctl = new McpCertificacionesEscrituraController;
        $this->assertNotContains('eliminar', $ctl->ver($this->req([], ['Gerencia']), 1)->getData(true)['acciones_permitidas']);
        $this->expectException(HttpException::class);
        $ctl->eliminar($this->req(['confirmado' => true, 'version_actual' => $this->version()], ['Gerencia']), 1);
    }

    public function test_estado_se_filtra_y_se_expone(): void
    {
        $ctl = new McpCertificacionesController;
        $this->assertSame(0, $ctl->buscar($this->req(['estado_solicitud' => 'Pre-Solicitud']))->getData(true)['total']);
        $this->assertSame('Guardada', $ctl->buscar($this->req(['estado_solicitud' => 'Guardada']))->getData(true)['data'][0]['estado_solicitud']);
    }

    public function test_lote_importa_dos_series_actualizando_version_y_reintento_no_duplica(): void
    {
        $this->portal();
        $items = [$this->item('one', 'S1'), $this->item('two', 'S2')];
        $result = $this->importar($items);
        $this->assertSame(['importado', 'importado'], array_column($result['resultados'], 'estado'));
        $this->assertSame(['ya_importado', 'ya_importado'], array_column($this->importar($items)['resultados'], 'estado'));
        $this->assertSame(2, DB::table('tb_certificado_archivo')->count());
    }

    public function test_lote_parcial_rechaza_cliente_ajeno_y_no_filtra_secreto_del_portal(): void
    {
        $this->portal();
        $r = $this->importar([$this->item('wrong', 'S1'), $this->item('secret', 'S1'), $this->item('two', 'S2')]);
        $this->assertSame(['rechazado', 'rechazado', 'importado'], array_column($r['resultados'], 'estado'));
        $this->assertStringNotContainsString('PASSWORD', json_encode($r));
        $this->assertSame(1, DB::table('tb_certificado_archivo')->count());
    }

    public function test_importacion_rechaza_version_obsoleta_y_presolicitud(): void
    {
        $this->portal();
        $item = $this->item('one', 'S1');
        DB::table('tb_certificado')->where('idCertificado', 1)->update(['estadoSolicitud' => 'Pre-Solicitud']);
        $this->assertSame('rechazado', $this->importar([$item])['resultados'][0]['estado']);
        $item['version_actual'] = $this->version();
        $this->assertSame('rechazado', $this->importar([$item])['resultados'][0]['estado']);
        $this->assertSame(0, DB::table('tb_certificado_archivo')->count());
    }

    public function test_sin_portal_no_promete_descargas(): void
    {
        config(['certificaciones_portales.portales' => []]);
        $ctl = new McpCertificacionesImportacionController;
        $this->assertSame([], $ctl->portales($this->req())->getData(true)['data']);
        $this->expectException(HttpException::class);
        $this->importar([$this->item('one', 'S1')]);
    }

    public function test_correo_preserva_bytes_y_detecta_cambio_del_pdf(): void
    {
        $this->portal();
        $r = $this->importar([$this->item('one', 'S1')]);
        $id = (string) $r['resultados'][0]['archivo_id'];
        $adapter = new CertificadoCalibracionAdapter;
        $user = new class extends User
        {
            public function can($abilities, $arguments = [])
            {
                return true;
            }
        };
        $user->id = 10;
        $user->setRelation('roles', collect([(object) ['name' => 'Administracion']]));
        $registry = new RegistroDocumentos(['certificado_calibracion' => [
            'habilitado' => true, 'permiso_global' => 'Global', 'permiso' => 'Tipo',
            'adaptador' => get_class($adapter), 'mime_permitidos' => ['application/pdf'], 'max_bytes' => 8388608]], fn ($c) => $adapter, true);
        $ctx = ContextoDocumento::ahoraLima();
        $d = $registry->describir($user, 'certificado_calibracion', $id, $ctx);
        $file = DB::table('tb_certificado_archivo')->where('id_archivo', $id)->first();
        $stored = Storage::disk('certificados')->get($file->ruta);
        $this->assertSame($stored, $registry->generarVerificado($user, 'certificado_calibracion', $id, $ctx, $d->huellaSha256)->contenido);
        $this->assertSame($d->huellaSha256, $registry->describir($user, 'certificado_calibracion', $id, $ctx)->huellaSha256);
        Storage::disk('certificados')->put($file->ruta, "%PDF-1.4\nCHANGED\n%%EOF");
        $this->expectException(\DomainException::class);
        $registry->generarVerificado($user, 'certificado_calibracion', $id, $ctx, $d->huellaSha256);
    }

    public function test_certificado_correo_rechaza_pre_solicitud_y_rol_bloqueado(): void
    {
        $this->portal();
        $id = (string) $this->importar([$this->item('one', 'S1')])['resultados'][0]['archivo_id'];
        $adapter = new CertificadoCalibracionAdapter;
        $ctx = ContextoDocumento::ahoraLima();
        try {
            $adapter->describir($this->req([], ['Servicio Tecnico', 'Gerencia'])->user(), $id, $ctx);
            $this->fail();
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        DB::table('tb_certificado')->where('idCertificado', 1)->update(['estadoSolicitud' => 'Pre-Solicitud']);
        $this->expectException(HttpException::class);
        $adapter->describir($this->req()->user(), $id, $ctx);
    }

    public function test_destinatarios_certificado_interno_o_contacto_propio_tambien_en_piloto(): void
    {
        $this->portal();
        $id = (string) $this->importar([$this->item('one', 'S1')])['resultados'][0]['archivo_id'];
        DB::table('datos')->insert(['cliente_id' => 1, 'correo' => 'contacto@cliente.test']);
        config(['comunicaciones.correo.dominios_permitidos' => ['balinsa.test'], 'comunicaciones.smtp.solo_destinatarios_piloto' => true]);
        $guard = app(DistribucionCertificados::class);
        $docs = [['tipo' => 'certificado_calibracion', 'referencia' => $id]];
        $this->assertTrue($guard->validar($docs, ['interno@balinsa.test', 'contacto@cliente.test']));
        $this->expectException(HttpException::class);
        $guard->validar($docs, ['interno@balinsa.test', 'ajeno@cliente.test']);
    }

    public function test_politica_certificados_exige_web_y_bloquea_contactos_ajenos(): void
    {
        $policy = new PoliticaAprobacionEnvio;
        foreach ([['interno@balinsa.test', [], 2], ['propio@cliente.test', [1], 2], ['ajeno@cliente.test', [2], 3], ['nuevo@cliente.test', [], 3], ['crm@cliente.test', null, 3]] as [$email,$ids,$nivel]) {
            $ctx = new ContextoPolitica('emisor@balinsa.test', ['balinsa.test'],
                [['correo' => $email, 'clientes_crm' => $ids]], [['tipo' => 'certificado_calibracion', 'cliente_id' => 1, 'autorizado' => true]], true, true, true);
            $r = $policy->evaluar($ctx);
            $this->assertSame($nivel, $r['nivel']);
            if ($nivel === 2) {
                $this->assertSame('web', $r['metodo']);
            }
        }
    }

    public function test_cambio_durante_descarga_no_adopta_version_ajena(): void
    {
        $this->portal();
        $this->assertSame('rechazado', $this->importar([$this->item('changed', 'S1')])['resultados'][0]['estado']);
        $this->assertSame(0, DB::table('tb_certificado_archivo')->count());
    }

    public function test_respuesta_no_pdf_y_fallo_db_no_dejan_archivos_huerfanos(): void
    {
        $this->portal();
        $this->assertSame('rechazado', $this->importar([$this->item('bad_pdf', 'S1')])['resultados'][0]['estado']);
        DB::unprepared("CREATE TRIGGER fallo_importacion BEFORE INSERT ON mcp_certificado_importaciones BEGIN SELECT RAISE(FAIL, 'fallo de prueba'); END");
        $this->assertSame('rechazado', $this->importar([$this->item('one', 'S1')])['resultados'][0]['estado']);
        $this->assertSame(0, DB::table('tb_certificado_archivo')->count());
        $this->assertSame([], Storage::disk('certificados')->allFiles());
    }
}
