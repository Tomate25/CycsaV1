<?php
/**
 * Migración 052: Tabla central `secuencias_documentos` (FOR UPDATE) y restricción UNIQUE
 * en `hojas_solicitud.numero_registro` (protección ISO/IEC 17025 sin renumeración retroactiva).
 */

if (!function_exists('ejecutarMigracion052')) {
    function ejecutarMigracion052(PDO $db): void
    {
        // 1. Tabla central de secuencias con lock transaccional FOR UPDATE
        $db->exec("
            CREATE TABLE IF NOT EXISTS `secuencias_documentos` (
                `clave` VARCHAR(64) NOT NULL,
                `prefijo` VARCHAR(24) NOT NULL DEFAULT '',
                `ultimo_numero` BIGINT UNSIGNED NOT NULL DEFAULT 0,
                `longitud_pad` TINYINT UNSIGNED NOT NULL DEFAULT 4,
                `actualizado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`clave`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // 2. Índice UNIQUE en hojas_solicitud(numero_registro) solo si la tabla existe y no hay duplicados
        try {
            $stmtTab = $db->query("SHOW TABLES LIKE 'hojas_solicitud'");
            if ($stmtTab && $stmtTab->fetch(PDO::FETCH_NUM)) {
                $stmtIdx = $db->query("SHOW INDEX FROM `hojas_solicitud` WHERE Key_name = 'uq_hojas_solicitud_numero_registro'");
                if (!$stmtIdx || !$stmtIdx->fetch(PDO::FETCH_ASSOC)) {
                    $dups = (int)$db->query("
                        SELECT COUNT(*) FROM (
                            SELECT numero_registro
                            FROM hojas_solicitud
                            WHERE numero_registro IS NOT NULL AND TRIM(numero_registro) <> ''
                            GROUP BY numero_registro
                            HAVING COUNT(*) > 1
                        ) t
                    ")->fetchColumn();
                    if ($dups === 0) {
                        $db->exec("ALTER TABLE `hojas_solicitud` ADD UNIQUE INDEX `uq_hojas_solicitud_numero_registro` (`numero_registro`)");
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('Migracion 052 (unique numero_registro): ' . $e->getMessage());
        }
    }
}
