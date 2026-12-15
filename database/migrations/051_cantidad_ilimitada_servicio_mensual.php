<?php
/**
 * Migración 051: Cantidad opcional / ilimitada (∞) por producto en Servicio Mensual.
 * - Agrega columna nullable `cantidad_ilimitada TINYINT(1) NULL DEFAULT NULL` en `cotizacion_detalles`.
 *   - `1` = sin cantidad límite (muestra símbolo ∞ en Servicio Mensual).
 *   - `0` = cantidad fija definida por el usuario (muestra el dígito exacto ingresado).
 *   - `NULL` = registros previos a la migración (en Servicio Mensual conservan ∞ por compatibilidad).
 */

if (!function_exists('ejecutarMigracion051')) {
    function ejecutarMigracion051(PDO $db): void {
        try {
            $stmtTab = $db->query("SHOW TABLES LIKE 'cotizacion_detalles'");
            if (!$stmtTab || !$stmtTab->fetch(PDO::FETCH_NUM)) {
                return;
            }
            $chk = $db->query("SHOW COLUMNS FROM `cotizacion_detalles` LIKE 'cantidad_ilimitada'");
            if (!$chk || !$chk->fetch(PDO::FETCH_ASSOC)) {
                $chkAnx = $db->query("SHOW COLUMNS FROM `cotizacion_detalles` LIKE 'es_incluido_anexo_mensual'");
                $despues = ($chkAnx && $chkAnx->fetch(PDO::FETCH_ASSOC))
                    ? 'AFTER `es_incluido_anexo_mensual`'
                    : 'AFTER `cantidad`';
                $db->exec("ALTER TABLE `cotizacion_detalles` ADD COLUMN `cantidad_ilimitada` TINYINT(1) NULL DEFAULT NULL {$despues}");
            }
        } catch (Throwable $e) {
            error_log('Migracion 051 (cantidad_ilimitada): ' . $e->getMessage());
        }
    }
}
