<?php
/**
 * Migración 054: Módulo de Hojas de Campo (F5: HDC-01 a HDC-04).
 * - Extiende `tecnicos` con `id_usuario`, `id_bodega_custodia`, `cargo`.
 * - Crea `hojas_campo_talonarios`, `hojas_campo` (UNIQUE(codigo_formato, numero)) y `hojas_campo_movimientos`.
 * - Agrega `id_hoja_campo`, `hoja_campo_no_aplica`, `id_tecnico_campo` en `hojas_solicitud_detalles` y `recepcion_muestras`.
 */

if (!function_exists('ejecutarMigracion054')) {
    function ejecutarMigracion054(PDO $db): void
    {
        // 1. Extender `tecnicos` (HDC-01)
        $stmtTec = $db->query("SHOW TABLES LIKE 'tecnicos'");
        if ($stmtTec && $stmtTec->fetch(PDO::FETCH_NUM)) {
            $colsTec = $db->query("SHOW COLUMNS FROM `tecnicos`")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('id_usuario', $colsTec, true)) {
                $db->exec("ALTER TABLE `tecnicos` ADD COLUMN `id_usuario` INT NULL DEFAULT NULL AFTER `nombre`");
            }
            if (!in_array('id_bodega_custodia', $colsTec, true)) {
                $db->exec("ALTER TABLE `tecnicos` ADD COLUMN `id_bodega_custodia` INT NULL DEFAULT NULL AFTER `id_usuario`");
            }
            if (!in_array('cargo', $colsTec, true)) {
                $db->exec("ALTER TABLE `tecnicos` ADD COLUMN `cargo` VARCHAR(120) NULL DEFAULT NULL AFTER `id_bodega_custodia`");
            }
            // Vincular bodega central LAB-CENTRAL si existe y aún no tienen bodega
            try {
                $idBodegaCentral = (int)$db->query("SELECT id FROM equipos_bodegas WHERE codigo = 'LAB-CENTRAL' LIMIT 1")->fetchColumn();
                if ($idBodegaCentral > 0) {
                    $db->prepare("UPDATE tecnicos SET id_bodega_custodia = :b WHERE id_bodega_custodia IS NULL")->execute(['b' => $idBodegaCentral]);
                }
            } catch (Throwable $e) {}
        }

        // 2. Tabla `hojas_campo_talonarios`
        $db->exec("
            CREATE TABLE IF NOT EXISTS `hojas_campo_talonarios` (
                `id` INT NOT NULL AUTO_INCREMENT,
                `codigo_formato` VARCHAR(60) NOT NULL,
                `nombre_formato` VARCHAR(180) NULL DEFAULT NULL,
                `numero_inicio` INT NOT NULL,
                `numero_fin` INT NOT NULL,
                `cantidad_total` INT NOT NULL,
                `id_bodega` INT NULL DEFAULT NULL,
                `fecha_ingreso` DATE NOT NULL,
                `observaciones` TEXT NULL,
                `creado_por` INT NULL DEFAULT NULL,
                `creado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_hct_formato` (`codigo_formato`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // 3. Tabla `hojas_campo`
        $db->exec("
            CREATE TABLE IF NOT EXISTS `hojas_campo` (
                `id` INT NOT NULL AUTO_INCREMENT,
                `id_talonario` INT NOT NULL,
                `codigo_formato` VARCHAR(60) NOT NULL,
                `numero` INT NOT NULL,
                `estado` ENUM('disponible','asignada','utilizada','devuelta','anulada') NOT NULL DEFAULT 'disponible',
                `id_bodega` INT NULL DEFAULT NULL,
                `id_tecnico` INT NULL DEFAULT NULL,
                `id_proyecto` INT NULL DEFAULT NULL,
                `id_os` INT NULL DEFAULT NULL,
                `id_hoja_solicitud` INT NULL DEFAULT NULL,
                `id_detalle_hoja` INT NULL DEFAULT NULL,
                `fecha_asignacion` DATETIME NULL DEFAULT NULL,
                `fecha_uso` DATETIME NULL DEFAULT NULL,
                `motivo_anulacion` TEXT NULL,
                `estado_registro` ENUM('completo','pendiente') NOT NULL DEFAULT 'completo',
                `actualizado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_hc_formato_numero` (`codigo_formato`, `numero`),
                KEY `idx_hc_talonario` (`id_talonario`),
                KEY `idx_hc_estado` (`estado`),
                KEY `idx_hc_tecnico` (`id_tecnico`),
                KEY `idx_hc_os` (`id_os`),
                KEY `idx_hc_hoja_sol` (`id_hoja_solicitud`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // 4. Tabla `hojas_campo_movimientos`
        $db->exec("
            CREATE TABLE IF NOT EXISTS `hojas_campo_movimientos` (
                `id` INT NOT NULL AUTO_INCREMENT,
                `id_hoja_campo` INT NOT NULL,
                `tipo` ENUM('ingreso','asignacion','traslado','devolucion','uso','anulacion') NOT NULL,
                `id_bodega_origen` INT NULL DEFAULT NULL,
                `id_bodega_destino` INT NULL DEFAULT NULL,
                `id_tecnico_origen` INT NULL DEFAULT NULL,
                `id_tecnico_destino` INT NULL DEFAULT NULL,
                `id_os` INT NULL DEFAULT NULL,
                `id_hoja_solicitud` INT NULL DEFAULT NULL,
                `observaciones` TEXT NULL,
                `usuario_id` INT NULL DEFAULT NULL,
                `creado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_hcm_hoja` (`id_hoja_campo`),
                KEY `idx_hcm_tipo` (`tipo`),
                KEY `idx_hcm_fecha` (`creado_en`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // 5. FK / columnas en `hojas_solicitud_detalles` y `recepcion_muestras` (HDC-03)
        foreach (['hojas_solicitud_detalles', 'recepcion_muestras'] as $tabla) {
            $st = $db->query("SHOW TABLES LIKE " . $db->quote($tabla));
            if ($st && $st->fetch(PDO::FETCH_NUM)) {
                $cols = $db->query("SHOW COLUMNS FROM `{$tabla}`")->fetchAll(PDO::FETCH_COLUMN);
                if (!in_array('id_hoja_campo', $cols, true)) {
                    $db->exec("ALTER TABLE `{$tabla}` ADD COLUMN `id_hoja_campo` INT NULL DEFAULT NULL");
                }
                if (!in_array('hoja_campo_no_aplica', $cols, true)) {
                    $db->exec("ALTER TABLE `{$tabla}` ADD COLUMN `hoja_campo_no_aplica` TINYINT(1) NOT NULL DEFAULT 0");
                }
                if (!in_array('id_tecnico_campo', $cols, true)) {
                    $db->exec("ALTER TABLE `{$tabla}` ADD COLUMN `id_tecnico_campo` INT NULL DEFAULT NULL");
                }
            }
        }
    }
}
