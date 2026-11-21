-- REQUISITO PREEXISTENTE, no creado por la actualizacion del PDF.
-- 2026_11_19_000001_add_estado_solicitud_to_tb_certificado
-- Ejecutar en Sistema central SOLO si la columna no existe.

SHOW COLUMNS FROM `tb_certificado` LIKE 'estadoSolicitud';

-- Si la consulta anterior no devuelve filas:
ALTER TABLE `tb_certificado`
  ADD COLUMN `estadoSolicitud` VARCHAR(20) NOT NULL DEFAULT 'Guardada';

-- No ejecuta ni registra automaticamente la migracion en migrations.
