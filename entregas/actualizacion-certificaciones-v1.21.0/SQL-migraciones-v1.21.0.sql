-- Sistema central, MySQL/MariaDB. No ejecutar en la base del gateway.
-- Equivalente de las DOS migraciones creadas para v1.21.0.
-- No asigna permisos a roles/usuarios. No modifica el historial migrations.
-- IF NOT EXISTS no corrige una tabla existente con estructura distinta.

-- Diagnostico previo (solo lectura):
SELECT migration, batch FROM migrations
WHERE migration IN (
  '2026_11_20_000001_create_mcp_certificado_importaciones',
  '2026_11_20_000002_add_permiso_correo_certificados'
);

-- 2026_11_20_000001_create_mcp_certificado_importaciones
CREATE TABLE IF NOT EXISTS `mcp_certificado_importaciones` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `portal` VARCHAR(50) NOT NULL,
  `referencia` VARCHAR(80) NOT NULL,
  `archivo_id` BIGINT UNSIGNED NOT NULL,
  `sha256` VARCHAR(64) NOT NULL,
  `numero` VARCHAR(100) NOT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `mcp_certificado_importaciones_portal_referencia_unique` (`portal`, `referencia`),
  UNIQUE KEY `mcp_certificado_importaciones_sha256_unique` (`sha256`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2026_11_20_000002_add_permiso_correo_certificados
-- Usa cada guard del permiso global existente; no asume 'web'.
-- Si no existe el permiso global, no inserta ninguna fila (igual que la migracion).
INSERT INTO `permissions` (`name`, `guard_name`, `created_at`, `updated_at`)
SELECT DISTINCT
  'Enviar certificados de calibracion por correo',
  g.guard_name,
  NOW(),
  NOW()
FROM `permissions` AS g
WHERE g.name = 'Enviar documentos por correo'
  AND NOT EXISTS (
    SELECT 1 FROM `permissions` AS p
    WHERE p.name = 'Enviar certificados de calibracion por correo'
      AND p.guard_name = g.guard_name
  );

-- Comprobar resultado:
SHOW CREATE TABLE `mcp_certificado_importaciones`;
SELECT id, name, guard_name FROM permissions
WHERE name IN ('Enviar documentos por correo', 'Enviar certificados de calibracion por correo');

-- Despues, en la terminal del Sistema central:
-- php artisan permission:cache-reset
-- La limpieza de cache de Spatie no tiene equivalente SQL universal.
-- Si instalas mediante este SQL, concilia despues el historial migrations;
-- no ejecutes sin mas las mismas migraciones con artisan (Schema::create fallaria).
