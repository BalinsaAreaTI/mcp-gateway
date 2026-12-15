# Confirmación única auditada — Balinsa

La opción `BALINSA_CONFIRMACION_UNICA_HABILITADA` está desactivada por defecto. En modo `rapida` y fuera de la lista piloto, reclasifica requisitos conocidos de segunda aprobación a nivel 1 sin cambiar acceso al documento ni admisión de destinatarios. Aplica a solicitudes nuevas. No modifica las aprobaciones existentes.

- Certificados oficiales: se conserva la distribución a internos o al contacto CRM inequívoco del cliente propietario, sin excepciones para externos no registrados. La confirmación ya no tiene que ser web si Balinsa devuelve nivel 1.
- Los externos que no figuran en CRM conservan la decisión expresa y, donde corresponde, la justificación y vigencia. No se reclasifican vínculos desconocidos o sin titularidad comprobada. Las hojas de salida y los lotes que las contienen siguen siendo internos.
- Monitoreo muestra por separado las reclasificaciones y los intentos bloqueados en preparación y confirmación web/MCP. Hace falta el permiso de auditoría. Los códigos de bloqueo no contienen direcciones, asuntos, justificaciones ni adjuntos. Los fallos del worker continúan en el historial de solicitudes.

## Activación en el entorno destino

1. Desplegar los cambios del sistema central y del gateway. En el sistema central aplicar `2026_12_15_160000_create_mcp_envio_bloqueos_table.php` y verificar que exista `mcp_envio_bloqueos`. No habilitar la política sin esa tabla.
2. Activar `BALINSA_CONFIRMACION_UNICA_HABILITADA=true` en el destino y recargar la configuración y los workers por el procedimiento del entorno. Verificar modo `rapida`, confirmación rápida habilitada para MCP y distribución controlada, no piloto.
3. En un entorno aislado, preparar y confirmar un certificado interno desde MCP, una excepción válida desde web y un lote mixto; verificar el resultado con transporte simulado. Intentar además una hoja a externo y un certificado a otro cliente; ambos deben quedar bloqueados sin trabajo SMTP, visibles en el monitor de auditoría.
4. Para revertir, desactivar la opción. Las solicitudes reclasificadas pendientes deberán revisarse; no reintentar trabajos con estado incierto.
