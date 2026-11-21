-- SOPORTE PREEXISTENTE usado por registro, catalogos y carga manual.
-- Equivalente de 2026_11_03_000001_create_mcp_certificaciones_support.
-- Solo necesario si aun no se instalo el soporte de certificaciones anterior.
-- Sistema central, MySQL/MariaDB. No registra entradas en migrations.
-- IF NOT EXISTS no valida ni repara estructuras ya existentes.

CREATE TABLE IF NOT EXISTS `mcp_certificacion_catalogo_lock` (
  `id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `mcp_certificacion_catalogo_lock` (`id`)
SELECT 1 WHERE NOT EXISTS (
  SELECT 1 FROM `mcp_certificacion_catalogo_lock` WHERE `id` = 1
);

CREATE TABLE IF NOT EXISTS `mcp_certificacion_operaciones` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `clave` CHAR(36) NOT NULL,
  `huella` VARCHAR(64) NOT NULL,
  `respuesta` TEXT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `mcp_certificacion_operaciones_user_id_clave_unique` (`user_id`, `clave`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `mcp_certificacion_subidas` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `solicitud_id` INT NOT NULL,
  `instrumento_id` INT NOT NULL,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `serie` VARCHAR(255) NULL,
  `token_hash` VARCHAR(64) NOT NULL,
  `version` VARCHAR(64) NOT NULL,
  `expires_at` TIMESTAMP NOT NULL,
  `used_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `mcp_certificacion_subidas_token_hash_unique` (`token_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
