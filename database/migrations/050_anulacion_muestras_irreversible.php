<?php
/**
 * Migración 050: Anulación formal e irreversible de muestras (ISO/IEC 17025)
 * - Crea tabla `muestras_anuladas` para bloquear permanentemente códigos de muestra anulados
 *   (ej. MC-0001-26, MS-0001-26) impidiendo su reutilización automática o manual.
 * - Agrega estado 'Anulada' y trazabilidad (`motivo_anulacion`, `fecha_anulacion`, `anulado_por`)
 *   en `recepcion_muestras`.
 * - Agrega estado 'anulado' en `especimenes`.
 * - Agrega columnas `anulada`, `motivo_anulacion`, `fecha_anulacion`, `anulado_por` en `hojas_solicitud_detalles`.
 */

if (!function_exists('ejecutarMigracion050')) {
    function ejecutarMigracion050(PDO $db): void {
        try {
            // 1. Tabla permanente de códigos de muestra anulados
            $db->exec("
                CREATE TABLE IF NOT EXISTS `muestras_anuladas` (
                    `id` INT NOT NULL AUTO_INCREMENT,
                    `codigo_muestra` VARCHAR(60) NOT NULL,
                    `codigo_base` VARCHAR(60) NOT NULL,
                    `prefijo` VARCHAR(10) NOT NULL DEFAULT 'MS',
                    `correlativo_anual` INT NOT NULL DEFAULT 0,
                    `anio` INT NOT NULL DEFAULT 0,
                    `muestra_id` INT NULL,
                    `id_hoja` INT NULL,
                    `id_os` INT NULL,
                    `motivo` TEXT NOT NULL,
                    `usuario_id` INT NULL,
                    `usuario_nombre` VARCHAR(150) NOT NULL DEFAULT 'Usuario Sistema',
                    `fecha_anulacion` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `uq_muestras_anuladas_codigo` (`codigo_muestra`),
                    KEY `idx_ma_codigo_base` (`codigo_base`),
                    KEY `idx_ma_prefijo_anio` (`prefijo`, `anio`, `correlativo_anual`),
                    KEY `idx_ma_muestra_id` (`muestra_id`),
                    KEY `idx_ma_hoja` (`id_hoja`),
                    KEY `idx_ma_os` (`id_os`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
            ");

            // 2. recepcion_muestras: agregar estado 'Anulada' + columnas de trazabilidad
            $stmtRm = $db->query("SHOW TABLES LIKE 'recepcion_muestras'");
            if ($stmtRm && $stmtRm->fetch(PDO::FETCH_NUM)) {
                $colsRm = [];
                $enumEstadoRm = '';
                foreach ($db->query("SHOW COLUMNS FROM `recepcion_muestras`")->fetchAll(PDO::FETCH_ASSOC) as $col) {
                    $field = strtolower((string)$col['Field']);
                    $colsRm[$field] = true;
                    if ($field === 'estado') {
                        $enumEstadoRm = (string)($col['Type'] ?? '');
                    }
                }
                if ($enumEstadoRm !== '' && stripos($enumEstadoRm, "'Anulada'") === false) {
                    $db->exec("ALTER TABLE `recepcion_muestras` MODIFY COLUMN `estado` ENUM('Registrado','En Laboratorio','Finalizado','Anulada') DEFAULT 'Registrado'");
                }
                if (!isset($colsRm['motivo_anulacion'])) {
                    $db->exec("ALTER TABLE `recepcion_muestras` ADD COLUMN `motivo_anulacion` TEXT NULL");
                }
                if (!isset($colsRm['fecha_anulacion'])) {
                    $db->exec("ALTER TABLE `recepcion_muestras` ADD COLUMN `fecha_anulacion` DATETIME NULL");
                }
                if (!isset($colsRm['anulado_por'])) {
                    $db->exec("ALTER TABLE `recepcion_muestras` ADD COLUMN `anulado_por` INT NULL");
                }
            }

            // 3. especimenes: agregar estado 'anulado'
            $stmtEsp = $db->query("SHOW TABLES LIKE 'especimenes'");
            if ($stmtEsp && $stmtEsp->fetch(PDO::FETCH_NUM)) {
                $enumEstadoEsp = '';
                foreach ($db->query("SHOW COLUMNS FROM `especimenes`")->fetchAll(PDO::FETCH_ASSOC) as $col) {
                    if (strtolower((string)$col['Field']) === 'estado') {
                        $enumEstadoEsp = (string)($col['Type'] ?? '');
                        break;
                    }
                }
                if ($enumEstadoEsp !== '' && stripos($enumEstadoEsp, "'anulado'") === false) {
                    $db->exec("ALTER TABLE `especimenes` MODIFY COLUMN `estado` ENUM('en_curado','programado','ensayado','testigo','descartado','anulado') DEFAULT 'en_curado'");
                }
            }

            // 4. hojas_solicitud_detalles: columnas de anulación
            $stmtHsd = $db->query("SHOW TABLES LIKE 'hojas_solicitud_detalles'");
            if ($stmtHsd && $stmtHsd->fetch(PDO::FETCH_NUM)) {
                $colsHsd = [];
                foreach ($db->query("SHOW COLUMNS FROM `hojas_solicitud_detalles`")->fetchAll(PDO::FETCH_ASSOC) as $col) {
                    $colsHsd[strtolower((string)$col['Field'])] = true;
                }
                if (!isset($colsHsd['anulada'])) {
                    $db->exec("ALTER TABLE `hojas_solicitud_detalles` ADD COLUMN `anulada` TINYINT(1) NOT NULL DEFAULT 0");
                }
                if (!isset($colsHsd['motivo_anulacion'])) {
                    $db->exec("ALTER TABLE `hojas_solicitud_detalles` ADD COLUMN `motivo_anulacion` TEXT NULL");
                }
                if (!isset($colsHsd['fecha_anulacion'])) {
                    $db->exec("ALTER TABLE `hojas_solicitud_detalles` ADD COLUMN `fecha_anulacion` DATETIME NULL");
                }
                if (!isset($colsHsd['anulado_por'])) {
                    $db->exec("ALTER TABLE `hojas_solicitud_detalles` ADD COLUMN `anulado_por` INT NULL");
                }
            }
        } catch (Throwable $e) {
            error_log('Migracion 050 error: ' . $e->getMessage());
        }
    }
}
