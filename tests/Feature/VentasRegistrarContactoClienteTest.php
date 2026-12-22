<?php

namespace Tests\Feature;

use App\Mcp\Tools\VentasRegistrarContactoClienteTool;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Mcp\Request;
use Tests\TestCase;

class VentasRegistrarContactoClienteTest extends TestCase
{
    public function test_solo_envia_campos_del_contacto_tras_confirmacion_explicita(): void
    {
        config(['sistema.api_url' => 'https://contactos.test/api', 'app.key' => str_repeat('x', 32),
            'database.default' => 'contactos_test', 'database.connections.contactos_test' => [
                'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
            ]]);
        DB::statement('CREATE TABLE agent_actions (user_id INTEGER, remote_user_id INTEGER, tool TEXT, metodo TEXT, ruta TEXT, params TEXT, estado TEXT, http_status INTEGER, detalle TEXT, duracion_ms INTEGER, user_agent TEXT, created_at TEXT)');
        $this->actingAs(new User(['remote_token' => 'prueba', 'remote_user_id' => 9]));
        Http::preventStrayRequests();
        $url = 'https://contactos.test/api/mcp/ventas/clientes/7/contactos';
        Http::fake([$url => Http::response(['contacto' => ['id' => 3]], 201)]);
        $tool = new VentasRegistrarContactoClienteTool;
        $datos = ['nombre' => 'Ana', 'cargo' => 'Compras', 'telefono' => '987654321', 'correo' => 'ana@example.org', 'confirmar' => true];
        $this->assertEqualsCanonicalizing(['cliente_id', 'nombre', 'cargo', 'telefono', 'confirmar'], $tool->toArray()['inputSchema']['required']);
        foreach ([['cliente_id' => '7a'], ['confirmar' => false], ['confirmar' => 'true']] as $invalido) {
            $this->assertTrue($tool->handle(new Request($invalido + ['cliente_id' => 7] + $datos))->isError());
        }
        Http::assertNothingSent();
        $this->assertFalse($tool->handle(new Request(['cliente_id' => 7, 'asesor' => 99] + $datos))->isError());
        Http::assertSent(fn ($r) => $r->method() === 'POST' && $r->url() === $url && $r->data() === $datos);
    }
}