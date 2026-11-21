# Informes, resultados y evidencia fotográfica

## Uso desde el agente

- «Registra el informe de la hoja de salida 123: no enciende» → `numero_tarea: 123`.
- «Registra el resultado del pendiente 456: equipo calibrado» → `pendiente_id: 456`.
- «Registra el informe del cliente Balinsa» → `cliente: "Balinsa"`. También se admite `cliente_id`.

El agente consulta primero `servicio_tecnico_ver_reporte` con **exactamente una** referencia. El número de hoja de salida corresponde al ID de tarea; el número de pendiente se busca en `pendiente_id`, sin confundir ambos identificadores. Si hay varias tareas accesibles, se devuelven hasta 20 opciones y el agente pide elegir `tarea_id`. No se escribe nada mientras exista ambigüedad. Se incluyen tareas históricas para no elegir silenciosamente una tarea distinta a la solicitada.

Después identifica el instrumento, muestra el contenido y obtiene confirmación. Usa la versión consultada para `servicio_tecnico_registrar_informe` o `servicio_tecnico_registrar_resultado`. No se crean tareas ni pendientes por este flujo. Se conservan los permisos por rol/asignación, el bloqueo por versión y las reglas de cierre/aprobación existentes.

## Fotografías

Primero debe existir el texto del informe o resultado. Luego se consulta nuevamente el reporte para obtener `reporte_instrumento_id`, `version_actual`, las acciones permitidas y el total de fotos por fase.

Herramientas nuevas:

- `servicio_tecnico_subir_evidencias`: recibe `tarea_id`, `reporte_instrumento_id`, `fase` (`informe` o `resultado`), `version_actual`, `confirmado: true` y `fotos`, una lista de contenidos base64 puros.
- `servicio_tecnico_preparar_carga_evidencias`: recibe el mismo destino y confirmación, sin `fotos`, y devuelve `url_subida`, vencimiento y cupos disponibles.

La carga directa funciona cuando el cliente de IA permite leer el contenido real del adjunto y enviarlo dentro del límite de sus llamadas a herramientas. Adjuntar una imagen al chat **no garantiza** que el cliente exponga sus bytes. Si no los expone, el agente entrega el enlace; no debe inventar base64, enviar rutas locales, interpretar una URL como archivo ni afirmar que ya subió las fotos.

Restricciones comunes a ambos canales:

- Máximo **3 fotos acumuladas por instrumento y por fase**, añadiendo en espacios libres sin sustituir evidencias anteriores.
- JPEG, PNG o WebP; 10 MiB por imagen, hasta 40 megapíxeles y 12000 píxeles por lado. Se comprueban los bytes y el MIME real en el sistema central.
- Solo registros en estado `subido`, en tareas/reportes abiertos y con permiso de escritura.
- La versión y el bloqueo transaccional impiden duplicar una carga o superar el límite mediante llamadas concurrentes del nuevo flujo.
- Los archivos utilizan nombres aleatorios y los campos existentes `foto1`, `foto2`, `foto3`; no requieren migración. Se eliminan los archivos nuevos si falla la transacción.
- La auditoría no guarda el contenido base64 ni el enlace firmado.

El enlace dura **15 minutos**, requiere la sesión web del mismo empleado y usa protección CSRF. Su firma vincula tarea, instrumento, fase, empleado y versión. Al guardar las fotos cambia la versión y el enlace deja de servir; también se invalida si alguien modifica el reporte. Ante un error o timeout se debe volver a consultar antes de decidir el siguiente paso, sin reintentar automáticamente.

## Aplicación y verificación

Los cambios afectan al gateway y al proyecto local `Sistema_Balinsa_23_10` (controlador de reportes, concern de referencias/evidencias, formulario Blade y rutas API/web). Las pantallas Vue existentes no necesitan cambios.

En despliegue deben actualizarse **ambos proyectos** y regenerarse las cachés de rutas/vistas según el procedimiento habitual. No se ha realizado un despliegue remoto. Para tres imágenes de 10 MiB, configurar el servidor/proxy y PHP con un límite de solicitud suficiente (por ejemplo 64 MiB); el JSON base64 ocupa alrededor de 40 MiB. El cliente de IA puede tener un límite inferior, en cuyo caso corresponde usar el formulario.

Pruebas desde el gateway, con SQLite en memoria y archivos temporales:

```powershell
php vendor/bin/phpunit tests/Unit/ReportesToolsTest.php
php vendor/bin/phpunit tests/Feature/ServicioTecnicoEvidenciasToolsTest.php
php vendor/bin/phpunit tests/Feature/ReportesEvidenciasTest.php
```

`MCP_CENTRAL_PATH` permite indicar otra ubicación del código central. Las pruebas no escriben en la base de datos operativa.
