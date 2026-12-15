<?php
/**
 * Migración 055: División configurable de campos por área (`rol_captura`) en `plantilla_campos` (F6: UXC-02).
 * Valores admitidos: 'recepcion', 'servicio_cliente', 'tecnico', 'calculado'.
 */

if (!function_exists('ejecutarMigracion055')) {
    function ejecutarMigracion055(PDO $db): void
    {
        $st = $db->query("SHOW TABLES LIKE 'plantilla_campos'");
        if (!$st || !$st->fetch(PDO::FETCH_NUM)) {
            return;
        }
        $cols = $db->query("SHOW COLUMNS FROM `plantilla_campos`")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('rol_captura', $cols, true)) {
            $db->exec("
                ALTER TABLE `plantilla_campos`
                ADD COLUMN `rol_captura` ENUM('recepcion','servicio_cliente','tecnico','calculado') NOT NULL DEFAULT 'tecnico'
            ");
            if (in_array('es_calculado', $cols, true)) {
                $db->exec("UPDATE `plantilla_campos` SET `rol_captura` = 'calculado' WHERE `es_calculado` = 1");
            }
        }
    }
}
