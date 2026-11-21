<?php

namespace App\Services\Comunicaciones\Correo;

use App\Services\Comunicaciones\Aprobaciones\ClientePropietarioDocumento;
use App\Services\Comunicaciones\Aprobaciones\ClientesCrmPorCorreo;

final class DistribucionCertificados
{
    public function __construct(private ClientePropietarioDocumento $propietarios, private ClientesCrmPorCorreo $contactos) {}

    /** Se aplica también en modo piloto/legacy. El adaptador verifica lectura del documento. */
    public function validar(array $adjuntos, array $destinatarios): bool
    {
        $clientes = [];
        foreach ($adjuntos as $a) {
            if (($a['tipo'] ?? '') === 'certificado_calibracion') {
                $id = $this->propietarios->obtener($a['tipo'], (string) $a['referencia']);
                abort_unless($id, 403, 'No se pudo identificar al cliente del certificado.');
                $clientes[] = $id;
            }
        }
        if (! $clientes) {
            return false;
        }
        abort_unless($destinatarios, 422, 'Falta destinatario.');
        $dominios = array_map(fn ($d) => strtolower(trim((string) $d)), (array) config('comunicaciones.correo.dominios_permitidos', []));
        foreach ($destinatarios as $correo) {
            $correo = strtolower(trim((string) $correo));
            abort_unless(filter_var($correo, FILTER_VALIDATE_EMAIL), 422, 'Correo inválido.');
            $dominio = substr($correo, strrpos($correo, '@') + 1);
            if (in_array($dominio, $dominios, true)) {
                continue;
            }
            try {
                $ids = $this->contactos->buscar($correo);
            } catch (\Throwable $e) {
                abort(503, 'No se pudo verificar el contacto del certificado.');
            }
            abort_unless(is_array($ids) && array_diff($clientes, $ids) === [], 403, 'El destinatario debe ser interno o contacto del cliente de todos los certificados.');
        }

        return true;
    }
}
