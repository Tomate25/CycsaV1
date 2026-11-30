<?php
/**
 * Migración 046: Selección de muestras ensayadas para emisión de informes en Laboratorio
 * - Amplía `informes_rotura.numero` y `sustituye_a` a VARCHAR(255) para códigos no consecutivos (con comas).
 * - Agrega `informes_rotura.muestras_ids_json` (TEXT NULL) para registrar la selección exacta de muestras.
 */

if (!function_exists('ejecutarMigracion046')) {
    function ejecutarMigracion046(PDO $db): void {
        try {
            $stmtTabla = $db->query("SHOW TABLES LIKE 'informes_rotura'");
            if (!$stmtTabla || !$stmtTabla->fetch(PDO::FETCH_NUM)) {
                return;
            }

            $colNumero = $db->query("SHOW COLUMNS FROM `informes_rotura` LIKE 'numero'")->fetch(PDO::FETCH_ASSOC);
            if ($colNumero && stripos((string)($colNumero['Type'] ?? ''), 'varchar(255)') === false) {
                $db->exec("ALTER TABLE `informes_rotura` MODIFY COLUMN `numero` VARCHAR(255) NOT NULL");
            }

            $colSust = $db->query("SHOW COLUMNS FROM `informes_rotura` LIKE 'sustituye_a'")->fetch(PDO::FETCH_ASSOC);
            if ($colSust && stripos((string)($colSust['Type'] ?? ''), 'varchar(255)') === false) {
                $db->exec("ALTER TABLE `informes_rotura` MODIFY COLUMN `sustituye_a` VARCHAR(255) NULL");
            }

            $colSel = $db->query("SHOW COLUMNS FROM `informes_rotura` LIKE 'muestras_ids_json'")->fetch(PDO::FETCH_ASSOC);
            if (!$colSel) {
                $db->exec("ALTER TABLE `informes_rotura` ADD COLUMN `muestras_ids_json` TEXT NULL AFTER `plan_edad_id`");
            }
        } catch (Throwable $e) {
            error_log('Migracion 046 error: ' . $e->getMessage());
        }
    }
}
