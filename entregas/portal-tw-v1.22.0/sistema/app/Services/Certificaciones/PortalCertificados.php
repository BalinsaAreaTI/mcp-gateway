<?php

namespace App\Services\Certificaciones;

use App\Models\User;

interface PortalCertificados
{
    /**
     * Implementación de servidor configurada por TI, nunca clase/URL enviada por MCP.
     * Autentica con credenciales privadas, descarga bytes limitados y comprueba metadatos
     * contra el contenido del PDF (no solo nombre de archivo ni etiquetas de la página).
     * RUC/caducidad ausentes se representan como null: la inspección los informa y el importador los rechaza.
     * Sin evidencia verificable de identidad del documento, lanzar excepción. No aceptar afirmaciones del agente.
     *
     * @return array{contenido:string,numero:string,estado:string,documento_cliente:?string,tipo:string,marca:string,modelo:string,serie:string,identificacion:string,fecha_emision:string,fecha_caducidad:?string}
     */
    public function descargarVerificado(User $usuario, string $referencia): array;
}
