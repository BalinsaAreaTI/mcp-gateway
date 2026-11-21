<?php

declare(strict_types=1);

namespace App\Services\Comunicaciones\Aprobaciones;

use InvalidArgumentException;

/** Motor puro/determinista. No realiza consultas, cambios en BD ni envios. */
final class PoliticaAprobacionEnvio
{
    public const VERSION = '1.0.1';

    /**
     * @return array{nivel:int,metodo:string,permitido:bool,version_politica:string,motivos:list<string>,clasificaciones:list<string>}
     */
    public function evaluar(ContextoPolitica $ctx): array
    {
        $motivos = [];
        $clases = [];
        if (!$ctx->usuarioHabilitado || !$ctx->tienePermisoGeneral || !$ctx->remitenteHabilitado) {
            return $this->resultado(3, ['IDENTIDAD_O_PERMISO_INVALIDO'], []);
        }
        if ($ctx->destinatarios === [] || $ctx->documentos === []) {
            return $this->resultado(3, ['FALTAN_DESTINATARIOS_O_DOCUMENTOS'], []);
        }
        if (count($ctx->destinatarios) > 1) {
            // Destinatarios multiples y CC son mejoras posteriores: no conceder nivel 1 antes de su auditoria.
            $motivos[] = 'MULTIPLES_DESTINATARIOS_REQUIEREN_WEB';
        }
        $minimo = $motivos === [] ? 1 : 2;
        $clientesDocumento = [];
        $sinCliente = false;
        $soloInterno = false;
        $certificado = false;
        foreach ($ctx->documentos as $doc) {
            if (($doc['autorizado'] ?? false) !== true) {
                return $this->resultado(3, ['DOCUMENTO_NO_AUTORIZADO'], []);
            }
            if (($doc['restringido'] ?? false) === true) {
                return $this->resultado(3, ['DOCUMENTO_RESTRINGIDO'], []);
            }
            $tipo = (string) ($doc['tipo'] ?? '');
            if (!preg_match('/\A[a-z][a-z0-9_]{1,63}\z/D', $tipo)) {
                return $this->resultado(3, ['TIPO_DOCUMENTO_INVALIDO'], []);
            }
            // Las hojas de salida se distribuyen UNICAMENTE a dominios internos.
            if ($tipo === 'hoja_salida') {
                $soloInterno = true;
            }
            // Todo certificado oficial requiere nivel 2; prefijo permite variantes futuras.
            if ($tipo === 'certificado' || str_starts_with($tipo, 'certificado_')) {
                $minimo = 2;
                $motivos[] = 'CERTIFICADO_REQUIERE_WEB';
                $certificado = $certificado || $tipo === 'certificado_calibracion';
            }
            $cliente = $doc['cliente_id'] ?? null;
            if ($cliente === null) {
                $sinCliente = true;
            } elseif (!is_int($cliente) || $cliente < 1) {
                return $this->resultado(3, ['CLIENTE_DOCUMENTAL_INVALIDO'], []);
            } else {
                $clientesDocumento[$cliente] = true;
            }
        }
        $dominios = $this->dominios($ctx->dominiosInternos);
        if ($dominios === []) {
            // No podemos certificar 'interno' si la lista corporativa esta vacia.
            $motivos[] = 'DOMINIOS_INTERNOS_NO_CONFIGURADOS';
        }
        $vistos = [];
        foreach ($ctx->destinatarios as $destinatario) {
            $correo = strtolower(trim((string) ($destinatario['correo'] ?? '')));
            if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || strlen($correo) > 254
                || preg_match('/[\x00-\x1f\x7f]/', $correo)) {
                return $this->resultado(3, ['DESTINATARIO_INVALIDO'], []);
            }
            if (isset($vistos[$correo])) {
                return $this->resultado(3, ['DESTINATARIO_DUPLICADO'], []);
            }
            $vistos[$correo] = true;
            $dominio = substr($correo, strrpos($correo, '@') + 1);
            if ($soloInterno && !in_array($dominio, $dominios, true)) {
                return $this->resultado(3, ['HOJA_SALIDA_DESTINO_NO_INTERNO'], []);
            }
            if (in_array($dominio, $dominios, true)) {
                $clases[] = 'interno';
                $motivos[] = 'DESTINATARIO_INTERNO';
                continue;
            }
            $ids = $destinatario['clientes_crm'] ?? null;
            if ($certificado && (!is_array($ids) || $ids === [] || $sinCliente || $clientesDocumento === [])) {
                return $this->resultado(3, ['CERTIFICADO_REQUIERE_CONTACTO_DEL_CLIENTE'], []);
            }
            if ($ids === null) {
                $minimo = 2;
                $clases[] = 'no_verificado';
                $motivos[] = 'CONSULTA_CRM_NO_DISPONIBLE';
                continue;
            }
            if (!is_array($ids)) {
                return $this->resultado(3, ['VINCULO_CRM_INVALIDO'], []);
            }
            foreach ($ids as $id) {
                if (!is_int($id) || $id < 1) {
                    return $this->resultado(3, ['VINCULO_CRM_INVALIDO'], []);
                }
            }
            if ($ids === []) {
                $minimo = 2;
                $clases[] = 'externo_no_registrado';
                $motivos[] = 'DESTINATARIO_EXTERNO_NO_REGISTRADO';
                continue;
            }
            // Contactos que existen en el CRM pero sin asociacion comprobable con TODOS los
            // documentos no pueden obtener nivel 1. Un vinculo equivocado conocido se bloquea.
            if ($sinCliente || $clientesDocumento === []) {
                $minimo = 2;
                $clases[] = 'crm_sin_vinculo_documental';
                $motivos[] = 'VINCULO_CLIENTE_DOCUMENTO_NO_COMPROBADO';
                continue;
            }
            $ajenos = [];
            foreach (array_keys($clientesDocumento) as $cliente) {
                if (!in_array($cliente, $ids, true)) { $ajenos[] = $cliente; }
            }
            if ($ajenos !== []) {
                return $this->resultado(3, ['DESTINATARIO_NO_CORRESPONDE_A_CLIENTE_DOCUMENTO'], []);
            }
            $clases[] = 'contacto_crm';
            $motivos[] = 'CONTACTO_CRM_DEL_CLIENTE';
        }
        if ($minimo === 1) {
            $motivos[] = 'CONFIRMACION_RAPIDA_ELEGIBLE';
        }
        return $this->resultado($minimo, array_values(array_unique($motivos)), $clases);
    }

    /** @param list<string> $dominios @return list<string> */
    private function dominios(array $dominios): array
    {
        $out = [];
        foreach ($dominios as $dominio) {
            $d = strtolower(trim((string) $dominio));
            if ($d !== '' && !str_contains($d, '@') && !str_contains($d, '*')
                && preg_match('/\A[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?\z/D', $d) === 1
                && str_contains($d, '.')) {
                $out[] = $d;
            }
        }
        return array_values(array_unique($out));
    }

    /** @param list<string> $motivos @param list<string> $clases */
    private function resultado(int $nivel, array $motivos, array $clases): array
    {
        return [
            'nivel' => $nivel,
            'metodo' => $nivel === 1 ? 'agente' : ($nivel === 2 ? 'web' : 'bloqueado'),
            'permitido' => $nivel !== 3,
            'version_politica' => self::VERSION,
            'motivos' => $motivos,
            'clasificaciones' => $clases,
        ];
    }
}
