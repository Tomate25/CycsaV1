<?php

/**
 * Migración 033: Normalización de consecutivo único global para RT-FM-13 (01, 02, 03, 04 ... infinito).
 *
 * Reemplaza registros heredados con formato de O/S o sufijo compuesto (ej. 00001, 00001-02, 02-02)
 * por un consecutivo global único ordenado por id ASC ('01', '02', '03', ..., '99', '100', ...).
 * Es 100% idempotente: si todas las hojas ya tienen formato limpio y único, no altera nada.
 */

require_once dirname(__DIR__, 2) . '/app/Core/Conexion.php';

if (!function_exists('ejecutarMigracion033')) {
    /**
     * Protege la trazabilidad ISO/IEC 17025: NO renumera retroactivamente registros históricos
     * de `hojas_solicitud.numero_registro` (desactivado por BAS-02).
     * Únicamente asegura la restricción UNIQUE sobre `numero_registro` si no hay duplicados.
     */
    function ejecutarMigracion033(PDO $db, bool $permitirRenumeracionRetroactiva = false): void {
        try {
            $stmtTab = $db->query("SHOW TABLES LIKE 'hojas_solicitud'");
            if (!$stmtTab || !$stmtTab->fetch(PDO::FETCH_NUM)) {
                return;
            }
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
        } catch (\Throwable $e) {
            error_log('Migracion 033 (unique numero_registro): ' . $e->getMessage());
        }

        // Renumeración retroactiva desactivada por defecto para preservar trazabilidad ISO/IEC 17025
        if (!$permitirRenumeracionRetroactiva) {
            return;
        }

        $filas = $db->query("SELECT id, numero_registro FROM hojas_solicitud ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        if (empty($filas)) {
            return;
        }

        $requiereNormalizacion = false;
        $vistos = [];
        foreach ($filas as $f) {
            $num = trim((string)($f['numero_registro'] ?? ''));
            if ($num === '' || preg_match('/^\d+-\d+$/', $num) || preg_match('/^0{2,}\d{3,}$/', $num)) {
                $requiereNormalizacion = true;
                break;
            }
            if (preg_match('/^\d+$/', $num)) {
                if (isset($vistos[$num])) {
                    $requiereNormalizacion = true;
                    break;
                }
                $vistos[$num] = true;
            }
        }

        if (!$requiereNormalizacion) {
            return;
        }

        $transaccionPropia = !$db->inTransaction();
        if ($transaccionPropia) {
            $db->beginTransaction();
        }
        try {
            // Dos pasadas para respetar uq_hojas_solicitud_numero_registro sin colisiones intermedias
            $stmtUpd = $db->prepare("UPDATE hojas_solicitud SET numero_registro = :num WHERE id = :id");
            $plan = [];
            $consecutivo = 1;
            foreach ($filas as $f) {
                $numActual = trim((string)($f['numero_registro'] ?? ''));
                if ($numActual !== '' && !preg_match('/^\d+(?:-\d+)?$/', $numActual)) {
                    continue;
                }
                $nuevo = str_pad((string)$consecutivo, 2, '0', STR_PAD_LEFT);
                if ($numActual !== $nuevo) {
                    $plan[] = ['id' => (int)$f['id'], 'nuevo' => $nuevo];
                }
                $consecutivo++;
            }
            foreach ($plan as $p) {
                $stmtUpd->execute(['num' => '__MIG033_' . $p['id'], 'id' => $p['id']]);
            }
            foreach ($plan as $p) {
                $stmtUpd->execute(['num' => $p['nuevo'], 'id' => $p['id']]);
            }
            if ($transaccionPropia && $db->inTransaction()) {
                $db->commit();
            }
        } catch (\Throwable $e) {
            if ($transaccionPropia && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}

if (PHP_SAPI === 'cli' && basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    try {
        $pdo = \Cycsa\Nucleo\Conexion::obtenerInstancia();
        ejecutarMigracion033($pdo);
        echo "[OK] Migración 033 ejecutada exitosamente.\n";
    } catch (Throwable $e) {
        echo "[ERROR] Migración 033 falló: " . $e->getMessage() . "\n";
        exit(1);
    }
}
