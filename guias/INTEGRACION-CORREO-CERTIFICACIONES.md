# Correo de certificaciones: activación y verificación

No habilitar envíos ampliados solo porque el catálogo MCP muestre un tipo. El formulario web y MCP preparan con el mismo motor Laravel; el empleado revisa y autoriza antes de encolar.

| Tipo | Referencia | Destinos y aprobación | Impresión |
|---|---|---|---|
| `solicitud_certificacion` | `tb_certificado.idCertificado`, en estado `Guardada` | Internos o externos sin CRM con excepción temporal vigente registrada por el servidor: elegibles para nivel 1 según remitente y proveedor. Fuera de la lista, una excepción justificada manualmente conserva nivel 2. Contacto existente en CRM: bloqueado para este documento. | Directa con `comunicaciones_imprimir_documento`, o posterior a `smtp_aceptado` si se selecciona `imprimir_despues` al preparar el correo. Ambas requieren rol e impresora autorizados. |
| `certificado_calibracion` | `tb_certificado_archivo.id_archivo`, una vez por PDF, aunque cubra varias unidades | Internos o contacto CRM inequívoco del cliente. Nivel 2, incluso si el destinatario es interno. Nunca excepción sin CRM. | Directa o posterior, por permiso, configuración e impresora autorizada. |

MCP: `comunicaciones_preparar_correo_multiple` admite un documento (también un solo Para); `comunicaciones_preparar_envio_multidocumento` admite 2–5 según configuración, primero en previsualización. No dividir lotes bloqueados. La vía de un solo destinatario conserva `comunicaciones_preparar_envio_documento` para los tipos que admite. Gmail requiere opt-in por tipo; ni un buzón válido ni un preflight conceden permiso de envío. La web inicia desde el icono de correo del módulo; el formulario admite referencias del mismo tipo y usa la página existente de aprobación.

Hostinger y Gmail no imponen por sí mismos el nivel 2. Para tipos habilitados, se conserva el nivel configurado en Panel TI (incluido el permiso delegado) salvo que la política del documento o destinatario exija uno más alto. La aprobación web de certificados oficiales se mantiene como regla documental. Habilitar por entorno las solicitudes con `BALINSA_CORREO_SOLICITUDES_CERTIFICACION`, `BALINSA_HOSTINGER_SOLICITUDES_CERTIFICACION` y `BALINSA_GMAIL_SOLICITUDES_CERTIFICACION`; para certificados en Gmail usar `BALINSA_GMAIL_CERTIFICADOS`.

## Antes del piloto

**Gateway 1.22.1 — PDF de solicitud.** `certificaciones_generar_pdf_solicitud` devuelve número, cliente, modo y enlace de 10 minutos. El enlace del agente abre sin sesión y Laravel revalida al empleado firmado y el estado de la solicitud. Quien tenga el enlace puede abrirlo mientras esté vigente: no compartirlo. La ruta privada del módulo y los enlaces para cargar o abrir certificados emitidos conservan su autenticación. El PDF se genera al abrir, sin persistirlo ni usar la URL como adjunto.

Desplegar primero Sistema y luego gateway, recargar configuración/rutas y refrescar el conector. Probar en ventana privada el enlace entregado por el agente, tanto en modo `ver` como `descargar`; la prueba local de Laravel no sustituye la prueba desde el conector. Para impresión posterior, el trabajo usa el contexto y la huella aprobados de la solicitud y exige aceptación SMTP previa.

1. Cotejar permisos global y específico, guard, rutas, banderas de tipo, web, proveedores, destinatarios y lotes. Aplicar las migraciones en una copia, comprobar el ledger y verificar los contratos de la vista/pivote de cobertura y auditorías TW. No asignar permisos automáticos a usuarios.
2. Inventariar los PDFs del disco `certificados`. Detener cargas/importaciones y escrituras relacionadas; respaldar y copiar de `public/certificados` a `storage/app/certificados` preservando rutas relativas. Comparar tamaños y SHA-256, verificar lectura/escritura con el usuario del servicio y activar `BALINSA_CERTIFICADOS_DISCO_PRIVADO=true` solo después. Bloquear el acceso estático a las copias públicas y retirarlas del árbol web tras validar las rutas autenticadas. Regenerar la caché de configuración y reiniciar los workers afectados. El adaptador de Comunicaciones rechaza una ruta bajo `public`; no usar un alias o symlink del servidor al nuevo directorio privado.
3. Revisar el PDF servidor de la solicitud con Metrología (membrete, numeración y series). Comparar con las vistas históricas antes de retirar sus renderizadores. No convertir ni fusionar PDFs oficiales de TW y no adjuntar temporales, URLs firmadas o constancias.
4. En pruebas, comprobar preparación, aprobación, cola, rechazo de huella o destinatario cambiado, CRM no disponible/ambiguo, permisos y Gmail deshabilitado. Luego probar en buzón e impresora controlados. `smtp_aceptado` no es prueba de recepción ni de impresión física. Ante resultado incierto, conciliar sin reencolar automáticamente.

Sin cambios al transporte SMTP ni envío automático desde vencimientos. Validar configuración real y almacenamiento antes de cualquier activación.
