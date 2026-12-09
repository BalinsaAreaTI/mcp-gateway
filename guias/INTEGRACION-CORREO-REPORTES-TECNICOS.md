# Reporte técnico por instrumento — integración documental

- **Tipo:** `reporte_tecnico`; la referencia es `reportes_instrumentos.id`, no `reportes.id`, `orden_pdf`, ni el folio mostrado. Un PDF por instrumento. El reporte debe estar cerrado, con cliente identificado y folio asignado.
- **Acceso:** permiso global `Enviar documentos por correo`, permiso específico `Enviar reportes tecnicos por correo` y acceso al reporte según la política del PDF MCP. Se genera en Laravel sin usar la URL firmada. Las fotos son opcionales; se muestran las disponibles. La huella incluye los datos renderizados, las imágenes procesadas y la plantilla.
- **Distribución:** interno o contacto CRM inequívoco del cliente puede quedar en nivel 1 si el buzón lo permite. Externo que no figura en CRM: decisión expresa por dirección, justificación y aprobación web de nivel 2. No se aplica la excepción temporal de solicitudes de certificación. CRM ajeno, ambiguo o no verificable bloquea; un lote de distintos clientes solo admite destinatarios internos.
- **Modalidades:** un PDF de hasta 8 MiB por instrumento; un Para, Para/CC/CCO o lote sujeto a límites y política. Preparación por MCP o desde `Show.vue` con sesión. Impresión directa y posterior mediante el motor existente; la posterior solo procede tras `smtp_aceptado` y ambas requieren los permisos, conexión e impresora autorizados.

## Activación en entorno piloto

1. Aplicar y conciliar `2026_12_08_000001_add_permiso_correo_reportes_tecnicos.php`. Comprobar que exista el permiso global en el guard usado y asignar el específico únicamente a operadores autorizados.
2. Verificar el motor de Comunicaciones, modo `rapida`, aprobación web y cola. Activar `BALINSA_CORREO_REPORTES_TECNICOS`, los proveedores autorizados (`BALINSA_HOSTINGER_REPORTES_TECNICOS`, `BALINSA_GMAIL_REPORTES_TECNICOS`) y `BALINSA_IMPRESION_REPORTES_TECNICOS` si corresponde. Los cuatro flags tienen valor predeterminado `false`.
3. Verificar un remitente propio/delegado operativo y un dominio interno aprobado. Obtener el instrumento con `servicio_tecnico_ver_instrumentos_reporte`. Si se quiere ver el PDF primero, `servicio_tecnico_generar_pdf_reporte` devuelve la referencia y un enlace temporal independiente.
4. Usar `comunicaciones_preparar_envio_documento` para un PDF y un Para sin excepción; `comunicaciones_preparar_correo_multiple` para CC/CCO, excepciones o impresión posterior de un PDF; `comunicaciones_preparar_envio_multidocumento` para varios PDF. Revisar el resumen y el PDF antes de confirmar por el método autorizado. Consultar `comunicaciones_consultar_estado_envio` y comprobar recepción en el buzón de pruebas; no ejecutar SMTP contra clientes como prueba técnica.
5. Cotejar visualmente el PDF de Laravel con `Show.vue` para balanza, camionera, termómetro y pesa patrón, incluyendo textos largos y fotos opcionales.

Para suspender el tipo, apagar su flag y revisar pendientes sin borrar el historial ni reintentar resultados inciertos.
