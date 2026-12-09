<?php
/**
 * Migración 048: Flujo formal de Revisión y Aprobación de Datos de Recepción en Operaciones
 * Agrega columnas idempotentes a `hojas_solicitud` para rastrear:
 *  - estado_revision_recepcion ('borrador' | 'en_revision' | 'devuelta' | 'aprobada')
 *  - fecha_envio_revision_recepcion, enviado_revision_recepcion_por
 *  - fecha_aprobacion_recepcion, aprobado_recepcion_por
 *  - nota_aprobacion_recepcion, motivo_devolucion_recepcion
 */

if (!function_exists('ejecutarMigracion048')) {
    function ejecutarMigracion048(PDO $db): void {
        try {
            $stmtTabla = $db->query("SHOW TABLES LIKE 'hojas_solicitud'");
            if (!$stmtTabla || !$stmtTabla->fetch(PDO::FETCH_NUM)) {
                return;
            }

            $columnasExistentes = [];
            foreach ($db->query("SHOW COLUMNS FROM `hojas_solicitud`")->fetchAll(PDO::FETCH_ASSOC) as $col) {
                $columnasExistentes[strtolower((string)$col['Field'])] = true;
            }

            $recienCreadaEstado = false;
            if (!isset($columnasExistentes['estado_revision_recepcion'])) {
                $db->exec("ALTER TABLE `hojas_solicitud` ADD COLUMN `estado_revision_recepcion` VARCHAR(32) NOT NULL DEFAULT 'borrador'");
                $recienCreadaEstado = true;
            }
            if (!isset($columnasExistentes['fecha_envio_revision_recepcion'])) {
                $db->exec("ALTER TABLE `hojas_solicitud` ADD COLUMN `fecha_envio_revision_recepcion` DATETIME NULL");
            }
            if (!isset($columnasExistentes['enviado_revision_recepcion_por'])) {
                $db->exec("ALTER TABLE `hojas_solicitud` ADD COLUMN `enviado_revision_recepcion_por` INT NULL");
            }
            if (!isset($columnasExistentes['fecha_aprobacion_recepcion'])) {
                $db->exec("ALTER TABLE `hojas_solicitud` ADD COLUMN `fecha_aprobacion_recepcion` DATETIME NULL");
            }
            if (!isset($columnasExistentes['aprobado_recepcion_por'])) {
                $db->exec("ALTER TABLE `hojas_solicitud` ADD COLUMN `aprobado_recepcion_por` INT NULL");
            }
            if (!isset($columnasExistentes['nota_aprobacion_recepcion'])) {
                $db->exec("ALTER TABLE `hojas_solicitud` ADD COLUMN `nota_aprobacion_recepcion` TEXT NULL");
            }
            if (!isset($columnasExistentes['motivo_devolucion_recepcion'])) {
                $db->exec("ALTER TABLE `hojas_solicitud` ADD COLUMN `motivo_devolucion_recepcion` TEXT NULL");
            }

            // Backfill seguro: hojas históricas que ya tenían recepcion_completa = 1 quedan como 'aprobada'
            if ($recienCreadaEstado && isset($columnasExistentes['recepcion_completa'])) {
                $db->exec("
                    UPDATE `hojas_solicitud`
                    SET `estado_revision_recepcion` = 'aprobada',
                        `fecha_aprobacion_recepcion` = COALESCE(`fecha_aprobacion_recepcion`, `fecha_recepcion_completa`)
                    WHERE `recepcion_completa` = 1
                      AND `estado_revision_recepcion` = 'borrador'
                ");
            }
        } catch (Throwable $e) {
            error_log('Migracion 048 error: ' . $e->getMessage());
        }
    }
}
