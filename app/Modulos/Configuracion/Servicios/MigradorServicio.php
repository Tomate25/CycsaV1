<?php

namespace Cycsa\Modulos\Configuracion\Servicios;

use PDO;
use Throwable;
use Cycsa\Nucleo\Conexion;
use Cycsa\Modulos\Operaciones\Servicios\SembradorPlantillasHcServicio;

class MigradorServicio {

    private static bool $ejecutando = false;

    /**
     * Ejecuta un archivo SQL de migración de forma idempotente ignorando errores benignos
     * de columnas/índices/tablas ya existentes (1050, 1060, 1061, 1062, 1091).
     */
    private static function ejecutarSqlIdempotente(PDO $db, string $rutaSql): string {
        if (!file_exists($rutaSql)) {
            return '';
        }
        $sql = (string)file_get_contents($rutaSql);
        if (trim($sql) === '') {
            return '';
        }
        $lineas = preg_split('/\R/', $sql) ?: [];
        $limpias = [];
        foreach ($lineas as $l) {
            $trim = ltrim($l);
            if (str_starts_with($trim, '--') || str_starts_with($trim, '#')) {
                continue;
            }
            $limpias[] = $l;
        }
        $sentencias = array_filter(array_map('trim', explode(';', implode("\n", $limpias))));
        $ok = 0;
        $skip = 0;
        $codigosBenignos = [1050, 1060, 1061, 1062, 1091];
        foreach ($sentencias as $st) {
            if ($st === '') continue;
            try {
                $db->exec($st);
                $ok++;
            } catch (\PDOException $e) {
                $driverCode = (int)($e->errorInfo[1] ?? 0);
                if (in_array($driverCode, $codigosBenignos, true)) {
                    $skip++;
                    continue;
                }
                error_log('MigradorServicio SQL (' . basename($rutaSql) . '): ' . $e->getMessage());
            }
        }
        return "ok={$ok}, skip={$skip}";
    }

    /**
     * Ejecuta una migración PHP inline aislando el scope con $db.
     */
    private static function ejecutarScriptPhpIdempotente(PDO $db, string $rutaPhp): string {
        if (!file_exists($rutaPhp)) {
            return '';
        }
        ob_start();
        try {
            (static function (PDO $db, string $archivo): void {
                require $archivo;
            })($db, $rutaPhp);
            return (string)ob_get_clean();
        } catch (\Throwable $e) {
            if (ob_get_level() > 0) {
                ob_end_clean();
            }
            error_log('MigradorServicio PHP (' . basename($rutaPhp) . '): ' . $e->getMessage());
            return '[WARN] ' . $e->getMessage();
        }
    }

    /**
     * Verifica y ejecuta de forma idempotente las migraciones pendientes en la base de datos
     * (Especialmente útil en hosting compartido como Bluehost cPanel donde no se dispone de terminal CLI).
     */
    public static function asegurarTablas(PDO $db): array {
        if (self::$ejecutando) {
            return [];
        }
        self::$ejecutando = true;
        $resultados = [];

        try {
            // =========================================================================
            // FASE 1: Migración 005 - Plantillas Dinámicas Relacionales (ISO/IEC 17025)
            // =========================================================================
            $tablas = $db->query("SHOW TABLES LIKE 'plantillas'")->fetchAll(PDO::FETCH_COLUMN);
            if (empty($tablas)) {
                $ruta005 = dirname(__DIR__, 4) . '/database/migrations/005_plantillas_dinamicas_relacionales.php';
                if (file_exists($ruta005)) {
                    ob_start();
                    include $ruta005;
                    $resultados['005'] = ob_get_clean();
                }
            }

            // =========================================================================
            // FASE 2: Migración 006 - Bandeja Anónima y Programa de Roturas
            // =========================================================================
            $tablasEsp = $db->query("SHOW TABLES LIKE 'especimenes'")->fetchAll(PDO::FETCH_COLUMN);
            if (empty($tablasEsp)) {
                $ruta006 = dirname(__DIR__, 4) . '/database/migrations/006_bandeja_anonima_y_programa_roturas.php';
                if (file_exists($ruta006)) {
                    ob_start();
                    include $ruta006;
                    $resultados['006'] = ob_get_clean();
                }
            }

            // =========================================================================
            // FASE 3: Migración 007 - id_hoja en recepcion_muestras
            // =========================================================================
            $colsRec = $db->query("SHOW COLUMNS FROM `recepcion_muestras` LIKE 'id_hoja'")->fetchAll();
            if (empty($colsRec)) {
                $ruta007 = dirname(__DIR__, 4) . '/database/migrations/007_recepcion_muestras_id_hoja.php';
                if (file_exists($ruta007)) {
                    ob_start();
                    include $ruta007;
                    $resultados['007'] = ob_get_clean();
                }
            }

            // =========================================================================
            // FASE 4: Migración 008 - Módulo de Equipos y Calibración + Hojas de Campo
            // =========================================================================
            $tablasEq = $db->query("SHOW TABLES LIKE 'equipos_calibracion'")->fetchAll(PDO::FETCH_COLUMN);
            if (empty($tablasEq)) {
                $ruta008 = dirname(__DIR__, 4) . '/database/migrations/008_equipos_calibracion_y_catalogo_hc.php';
                if (file_exists($ruta008)) {
                    ob_start();
                    include $ruta008;
                    $resultados['008'] = ob_get_clean();
                }
            }

            // =========================================================================
            // FASE 5: Migraciones 009, 010, 011 - Plantillas de Ensayos HC
            // =========================================================================
            $tablasPlt = $db->query("SHOW TABLES LIKE 'plantillas'")->fetchAll(PDO::FETCH_COLUMN);
            if (!empty($tablasPlt)) {
                $countHc = (int)$db->query("SELECT COUNT(*) FROM plantillas WHERE codigo LIKE 'PL-RT-FM-%' OR codigo LIKE 'RT-FM-%'")->fetchColumn();
                if ($countHc < 5) {
                    foreach (['009_plantillas_roturas_hc.php', '010_hojas_campo_compactacion_hc.php', '011_plantillas_suelos_agregados_y_fm56.php'] as $migFile) {
                        $rutaMig = dirname(__DIR__, 4) . '/database/migrations/' . $migFile;
                        if (file_exists($rutaMig)) {
                            ob_start();
                            include $rutaMig;
                            $resultados[$migFile] = ob_get_clean();
                        }
                    }
                }
            }

            // =========================================================================
            // FASE 6: Migración 012 - Compras, Inventario y Maestro Proveedores
            // =========================================================================
            $tablasProv = $db->query("SHOW TABLES LIKE 'proveedores'")->fetchAll(PDO::FETCH_COLUMN);
            $tablasInv = $db->query("SHOW TABLES LIKE 'inventario_insumos'")->fetchAll(PDO::FETCH_COLUMN);
            if (empty($tablasProv) || empty($tablasInv)) {
                $ruta012 = dirname(__DIR__, 4) . '/database/migrations/012_compras_inventario_proveedores.php';
                if (file_exists($ruta012)) {
                    ob_start();
                    include $ruta012;
                    $resultados['012'] = ob_get_clean();
                }
            }

            // =========================================================================
            // FASE 7: Migración 014 - Reemisión de Informes de Rotura (TAREA-044)
            // =========================================================================
            $tablasInf = $db->query("SHOW TABLES LIKE 'informes_rotura'")->fetchAll(PDO::FETCH_COLUMN);
            if (!empty($tablasInf)) {
                $colsSha = $db->query("SHOW COLUMNS FROM `informes_rotura` LIKE 'sha256'")->fetchAll();
                $colsMot = $db->query("SHOW COLUMNS FROM `informes_rotura` LIKE 'motivo_reemision'")->fetchAll();
                if (empty($colsSha) || empty($colsMot)) {
                    $ruta014 = dirname(__DIR__, 4) . '/database/migrations/014_reemision_informes_rotura.php';
                    if (file_exists($ruta014)) {
                        ob_start();
                        include $ruta014;
                        $resultados['014'] = ob_get_clean();
                    } else {
                        try {
                            $db->exec("ALTER TABLE `informes_rotura` MODIFY COLUMN `estado` ENUM('borrador','en_revision','aprobado','devuelto','anulado') DEFAULT 'borrador'");
                        } catch (Throwable $t) {
                            error_log("MigradorServicio FASE 7 aviso estado: " . $t->getMessage());
                        }
                        if (empty($colsSha)) {
                            $db->exec("ALTER TABLE `informes_rotura` ADD COLUMN `sha256` VARCHAR(64) NULL AFTER `pdf`");
                        }
                        if (empty($colsMot)) {
                            $db->exec("ALTER TABLE `informes_rotura` ADD COLUMN `motivo_reemision` TEXT NULL AFTER `motivo_devolucion`");
                        }
                        $resultados['014'] = "[OK] Esquema informes_rotura actualizado directamente.";
                    }
                }
            }

            // =========================================================================
            // FASE 8: Migración 013 - Puente Contable Dinámico config_cuentas (TAREA-046)
            // =========================================================================
            $tablasCfg = $db->query("SHOW TABLES LIKE 'config_cuentas'")->fetchAll(PDO::FETCH_COLUMN);
            if (empty($tablasCfg)) {
                $ruta013Cfg = dirname(__DIR__, 4) . '/database/migrations/013_puente_contable_config_cuentas.php';
                if (file_exists($ruta013Cfg)) {
                    ob_start();
                    include $ruta013Cfg;
                    $resultados['013_config_cuentas'] = ob_get_clean();
                }
            }

            // =========================================================================
            // FASE 9: Migración 015 - Enlace CXP a Proveedores, OC y Recepciones (TAREA-047)
            // =========================================================================
            $tablasCxp = $db->query("SHOW TABLES LIKE 'cuentas_por_pagar'")->fetchAll(PDO::FETCH_COLUMN);
            if (!empty($tablasCxp)) {
                $colsCxp = $db->query("SHOW COLUMNS FROM `cuentas_por_pagar`")->fetchAll(PDO::FETCH_COLUMN);
                $colsCxpLower = array_map('strtolower', $colsCxp);
                if (!in_array('proveedor_id', $colsCxpLower) || !in_array('orden_compra_id', $colsCxpLower) || !in_array('recepcion_id', $colsCxpLower)) {
                    $ruta015 = dirname(__DIR__, 4) . '/database/migrations/015_cxp_proveedores_enlace.php';
                    if (file_exists($ruta015)) {
                        ob_start();
                        include $ruta015;
                        $resultados['015_cxp_enlace'] = ob_get_clean();
                    }
                }
            }

            // =========================================================================
            // FASE 10: Migración 016 - Detalle CXP Multi-Línea y Retenciones (TAREA-049)
            // =========================================================================
            $tablasCxpDetalle = $db->query("SHOW TABLES LIKE 'cuentas_por_pagar_detalle'")->fetchAll(PDO::FETCH_COLUMN);
            if (empty($tablasCxpDetalle)) {
                $ruta016 = dirname(__DIR__, 4) . '/database/migrations/016_cxp_lineas_detalle_gastos.php';
                if (file_exists($ruta016)) {
                    ob_start();
                    include $ruta016;
                    $resultados['016_cxp_lineas_detalle'] = ob_get_clean();
                }
            }

            // =========================================================================
            // FASE 11: Migración 017 - Nómina, Anticipos y Provisiones Laborales (TAREA-050)
            // =========================================================================
            $tablasNom = $db->query("SHOW TABLES LIKE 'rrhh_nominas'")->fetchAll(PDO::FETCH_COLUMN);
            if (empty($tablasNom)) {
                $ruta017 = dirname(__DIR__, 4) . '/database/migrations/017_rrhh_nomina_anticipos.php';
                if (file_exists($ruta017)) {
                    ob_start();
                    include $ruta017;
                    $resultados['017_rrhh_nomina'] = ob_get_clean();
                }
            }

            // =========================================================================
            // FASE 12: Migración 018 - Activos Fijos y Depreciación Mensual (TAREA-051)
            // =========================================================================
            $tablasAf = $db->query("SHOW TABLES LIKE 'activos_fijos'")->fetchAll(PDO::FETCH_COLUMN);
            if (empty($tablasAf)) {
                $ruta018 = dirname(__DIR__, 4) . '/database/migrations/018_activos_fijos_depreciacion.php';
                if (file_exists($ruta018)) {
                    ob_start();
                    include $ruta018;
                    $resultados['018_activos_fijos'] = ob_get_clean();
                }
            }

            // =========================================================================
            // FASE 13: Migración 019 - Préstamos Bancarios y Cuotas (TAREA-052)
            // =========================================================================
            $tablasPrestamos = $db->query("SHOW TABLES LIKE 'prestamos_bancarios'")->fetchAll(PDO::FETCH_COLUMN);
            if (empty($tablasPrestamos)) {
                $ruta019 = dirname(__DIR__, 4) . '/database/migrations/019_prestamos_bancarios.php';
                if (file_exists($ruta019)) {
                    ob_start();
                    include $ruta019;
                    $resultados['019_prestamos_bancarios'] = ob_get_clean();
                }
            }

            // =========================================================================
            // FASE 14: Migración 020 - Proyectos y Órdenes de Obra (TAREA-053)
            // =========================================================================
            $tablasProy = $db->query("SHOW TABLES LIKE 'proyectos'")->fetchAll(PDO::FETCH_COLUMN);
            $ejecutar020 = empty($tablasProy);
            if (!$ejecutar020) {
                // Verificar si falta columna proyecto_id en alguna de las tablas relacionadas
                try {
                    $colOc = $db->query("SHOW COLUMNS FROM `ordenes_compra` LIKE 'proyecto_id'")->fetch();
                    $colCxp = $db->query("SHOW COLUMNS FROM `cuentas_por_pagar_detalle` LIKE 'proyecto_id'")->fetch();
                    if (!$colOc || !$colCxp) {
                        $ejecutar020 = true;
                    }
                } catch (Throwable $e) {
                    $ejecutar020 = true;
                }
            }

            if ($ejecutar020) {
                $ruta020 = dirname(__DIR__, 4) . '/database/migrations/020_proyectos_ordenes_obra.php';
                if (file_exists($ruta020)) {
                    ob_start();
                    include $ruta020;
                    $resultados['020_proyectos'] = ob_get_clean();
                }
            }

            // =========================================================================
            // FASE 15: Migración 021 - Corrección Administrativa y Versiones
            // =========================================================================
            $ruta021 = dirname(__DIR__, 4) . '/database/migrations/021_correccion_administrativa_versiones.php';
            if (file_exists($ruta021)) {
                ob_start();
                include $ruta021;
                $resultados['021_correccion_admin'] = ob_get_clean();
            }

            // =========================================================================
            // FASE 16: Migración 022 - Cliente Informe vs Factura y Reglas Comerciales
            // =========================================================================
            $ruta022 = dirname(__DIR__, 4) . '/database/migrations/022_cliente_informe_condicion_comercial.php';
            if (file_exists($ruta022)) {
                ob_start();
                require_once $ruta022;
                if (function_exists('ejecutarMigracion022')) {
                    ejecutarMigracion022($db);
                }
                $resultados['022_cliente_informe'] = ob_get_clean();
            }

            // =========================================================================
            // FASE 17: Migración 023 - Formatos de Compactación y Condiciones O/S
            // =========================================================================
            $ruta023 = dirname(__DIR__, 4) . '/database/migrations/023_correccion_catalogos_formato_compactacion.php';
            if (file_exists($ruta023)) {
                ob_start();
                include $ruta023;
                $resultados['023_formatos_compactacion'] = ob_get_clean();
            }

            // =========================================================================
            // FASE 18: Migración 025 - Whitelist de ensayos al aprobar O/S (Sprint C.2)
            // =========================================================================
            $ruta025 = dirname(__DIR__, 4) . '/database/migrations/025_orden_servicio_ensayos_permitidos.php';
            if (file_exists($ruta025)) {
                ob_start();
                try {
                    require_once $ruta025;
                    if (function_exists('ejecutarMigracion025')) {
                        ejecutarMigracion025($db);
                    }
                    $resultados['025_ensayos_permitidos'] = ob_get_clean();
                } catch (Throwable $e025) {
                    if (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    error_log('Migracion 025: ' . $e025->getMessage());
                    $resultados['025_ensayos_permitidos'] = '[025 WARN] ' . $e025->getMessage();
                }
            }

            // =========================================================================
            // FASE 19: Migración 026 - Bodegas y traslados de equipos (Sprint C.4)
            // =========================================================================
            $ruta026 = dirname(__DIR__, 4) . '/database/migrations/026_equipos_bodegas_traslados.php';
            if (file_exists($ruta026)) {
                ob_start();
                try {
                    include $ruta026;
                    $resultados['026_equipos_bodegas'] = ob_get_clean();
                } catch (Throwable $e026) {
                    if (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    error_log('Migracion 026: ' . $e026->getMessage());
                    $resultados['026_equipos_bodegas'] = '[026 WARN] ' . $e026->getMessage();
                }
            }

            // =========================================================================
            // FASE 20: Migración 029 - OS Multi-mes y RT-FM-13 por Producto (Fases 2-4)
            // =========================================================================
            $ruta029 = dirname(__DIR__, 4) . '/database/migrations/029_os_multimes_y_rtfm13_producto.php';
            if (file_exists($ruta029)) {
                ob_start();
                try {
                    require_once $ruta029;
                    if (function_exists('ejecutarMigracion029')) {
                        ejecutarMigracion029($db);
                    }
                    $resultados['029_os_multimes_rtfm13'] = ob_get_clean();
                } catch (Throwable $e029) {
                    if (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    error_log('Migracion 029: ' . $e029->getMessage());
                    $resultados['029_os_multimes_rtfm13'] = '[029 WARN] ' . $e029->getMessage();
                }
            }

            // =========================================================================
            // FASE 21: Migración 030 - Blindaje Anti-Duplicados UNIQUE en RT-FM-13
            // =========================================================================
            $ruta030 = dirname(__DIR__, 4) . '/database/migrations/030_rtfm13_anti_duplicados_unique.php';
            if (file_exists($ruta030)) {
                ob_start();
                try {
                    require_once $ruta030;
                    if (function_exists('ejecutarMigracion030')) {
                        ejecutarMigracion030($db);
                    }
                    $resultados['030_rtfm13_anti_duplicados'] = ob_get_clean();
                } catch (Throwable $e030) {
                    if (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    error_log('Migracion 030: ' . $e030->getMessage());
                    $resultados['030_rtfm13_anti_duplicados'] = '[030 WARN] ' . $e030->getMessage();
                }
            }

            // =========================================================================
            // FASE 22: Migración 031 - Lotes de Laboratorio por Hoja y Réplicas CR
            // =========================================================================
            $ruta031 = dirname(__DIR__, 4) . '/database/migrations/031_lab_lotes_y_replicas_sync.php';
            if (file_exists($ruta031)) {
                ob_start();
                try {
                    require_once $ruta031;
                    if (function_exists('ejecutarMigracion031')) {
                        ejecutarMigracion031($db);
                    }
                    $resultados['031_lab_lotes_y_replicas_sync'] = ob_get_clean();
                } catch (Throwable $e031) {
                    if (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    error_log('Migracion 031: ' . $e031->getMessage());
                    $resultados['031_lab_lotes_y_replicas_sync'] = '[031 WARN] ' . $e031->getMessage();
                }
            }

            // =========================================================================
            // FASE 23: Migración 032 - Datos de Recepción por Muestra en RT-FM-13
            // =========================================================================
            $ruta032 = dirname(__DIR__, 4) . '/database/migrations/032_datos_recepcion_rtfm13.php';
            if (file_exists($ruta032)) {
                ob_start();
                try {
                    require_once $ruta032;
                    if (function_exists('ejecutarMigracion032')) {
                        ejecutarMigracion032($db);
                    }
                    $resultados['032_datos_recepcion_rtfm13'] = ob_get_clean();
                } catch (Throwable $e032) {
                    if (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    error_log('Migracion 032: ' . $e032->getMessage());
                    $resultados['032_datos_recepcion_rtfm13'] = '[032 WARN] ' . $e032->getMessage();
                }
            }

            // =========================================================================
            // FASE 24: Migración 033 - Consecutivo Único Global RT-FM-13 (01, 02, 03...)
            // =========================================================================
            $ruta033 = dirname(__DIR__, 4) . '/database/migrations/033_consecutivo_unico_rtfm13.php';
            if (file_exists($ruta033)) {
                ob_start();
                try {
                    require_once $ruta033;
                    if (function_exists('ejecutarMigracion033')) {
                        ejecutarMigracion033($db);
                    }
                    $resultados['033_consecutivo_unico_rtfm13'] = ob_get_clean();
                } catch (Throwable $e033) {
                    if (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    error_log('Migracion 033: ' . $e033->getMessage());
                    $resultados['033_consecutivo_unico_rtfm13'] = '[033 WARN] ' . $e033->getMessage();
                }
            }

            // =========================================================================
            // FASE 25: Migración 034 - Permiso RBAC Módulo Central de Reportes
            // =========================================================================
            $ruta034 = dirname(__DIR__, 4) . '/database/migrations/034_modulo_reportes_permiso.php';
            if (file_exists($ruta034)) {
                ob_start();
                try {
                    require_once $ruta034;
                    if (function_exists('ejecutarMigracion034')) {
                        ejecutarMigracion034($db);
                    }
                    $resultados['034_modulo_reportes_permiso'] = ob_get_clean();
                } catch (Throwable $e034) {
                    if (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    error_log('Migracion 034: ' . $e034->getMessage());
                    $resultados['034_modulo_reportes_permiso'] = '[034 WARN] ' . $e034->getMessage();
                }
            }

            // =========================================================================
            // FASE 26: Migración 035 - Asociación FM-40 B <-> Hoja RT-FM-13
            // =========================================================================
            $ruta035 = dirname(__DIR__, 4) . '/database/migrations/035_fm40b_asociado_rtfm13.php';
            if (file_exists($ruta035)) {
                ob_start();
                try {
                    require_once $ruta035;
                    if (function_exists('ejecutarMigracion035')) {
                        ejecutarMigracion035($db);
                    }
                    $resultados['035_fm40b_asociado_rtfm13'] = ob_get_clean();
                } catch (Throwable $e035) {
                    if (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    error_log('Migracion 035: ' . $e035->getMessage());
                    $resultados['035_fm40b_asociado_rtfm13'] = '[035 WARN] ' . $e035->getMessage();
                }
            }

            // =========================================================================
            // FASE 27: Migración 036 - Duración en meses y vigencia de contratos O/S
            // =========================================================================
            $ruta036 = dirname(__DIR__, 4) . '/database/migrations/036_duracion_meses_contrato_os.php';
            if (file_exists($ruta036)) {
                ob_start();
                try {
                    require_once $ruta036;
                    if (function_exists('ejecutarMigracion036')) {
                        ejecutarMigracion036($db);
                    }
                    $resultados['036_duracion_meses_contrato_os'] = ob_get_clean();
                } catch (Throwable $e036) {
                    if (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    error_log('Migracion 036: ' . $e036->getMessage());
                    $resultados['036_duracion_meses_contrato_os'] = '[036 WARN] ' . $e036->getMessage();
                }
            }

            // =========================================================================
            // FASE 27A-BAS01: Migraciones PHP previas faltantes (004, 024, 027, 028)
            // =========================================================================
            foreach ([
                '004_plantillas_ensayos.php',
                '024_cotizacion_descripcion_multilinea.php',
                '027_bitacora_entidades.php',
            ] as $migPhpPrev) {
                $rutaPrev = dirname(__DIR__, 4) . '/database/migrations/' . $migPhpPrev;
                if (file_exists($rutaPrev)) {
                    $resultados[basename($migPhpPrev, '.php')] = self::ejecutarScriptPhpIdempotente($db, $rutaPrev);
                }
            }
            $ruta028 = dirname(__DIR__, 4) . '/database/migrations/028_orden_servicio_cotizacion_version.php';
            if (file_exists($ruta028)) {
                ob_start();
                try {
                    require_once $ruta028;
                    if (function_exists('ejecutarMigracion028')) {
                        ejecutarMigracion028($db);
                    }
                    $resultados['028_orden_servicio_cotizacion_version'] = ob_get_clean();
                } catch (Throwable $e028) {
                    if (ob_get_level() > 0) ob_end_clean();
                    $resultados['028_orden_servicio_cotizacion_version'] = '[028 WARN] ' . $e028->getMessage();
                }
            }

            // =========================================================================
            // FASE 28: Migración 037 y 038 ANTES de 039..047..049 (corrige orden 038->047)
            // =========================================================================
            if (!defined('PHPUNIT_RUNNING')) {
                $ruta037 = dirname(__DIR__, 4) . '/database/migrations/037_auto_ingreso_lab_sin_aprobacion.php';
                if (file_exists($ruta037)) {
                    ob_start();
                    try {
                        require_once $ruta037;
                        if (function_exists('ejecutarMigracion037')) {
                            ejecutarMigracion037($db);
                        }
                        $resultados['037_auto_ingreso_lab_sin_aprobacion'] = ob_get_clean();
                    } catch (Throwable $e037) {
                        if (ob_get_level() > 0) ob_end_clean();
                        error_log('Migracion 037: ' . $e037->getMessage());
                        $resultados['037_auto_ingreso_lab_sin_aprobacion'] = '[037 WARN] ' . $e037->getMessage();
                    }
                }

                $ruta038 = dirname(__DIR__, 4) . '/database/migrations/038_catalogo_productos_v42_y_codigo_agn.php';
                if (file_exists($ruta038)) {
                    ob_start();
                    try {
                        require_once $ruta038;
                        if (function_exists('ejecutarMigracion038')) {
                            ejecutarMigracion038($db, true);
                        }
                        $resultados['038_catalogo_productos_v42_y_codigo_agn'] = ob_get_clean();
                    } catch (Throwable $e038) {
                        if (ob_get_level() > 0) ob_end_clean();
                        error_log('Migracion 038: ' . $e038->getMessage());
                        $resultados['038_catalogo_productos_v42_y_codigo_agn'] = '[038 WARN] ' . $e038->getMessage();
                    }
                }
            }

            // =========================================================================
            // FASE 30: Migración 039 - Plan Maestro Lab, Flujos 16 Nov y Formatos H/F
            // =========================================================================
            $ruta039 = dirname(__DIR__, 4) . '/database/migrations/039_plan_maestro_lab_flujos_formatos.php';
            if (file_exists($ruta039)) {
                ob_start();
                try {
                    require_once $ruta039;
                    if (function_exists('ejecutarMigracion039')) {
                        ejecutarMigracion039($db);
                    }
                    $resultados['039_plan_maestro_lab_flujos_formatos'] = ob_get_clean();
                } catch (Throwable $e039) {
                    if (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    error_log('Migracion 039: ' . $e039->getMessage());
                    $resultados['039_plan_maestro_lab_flujos_formatos'] = '[039 WARN] ' . $e039->getMessage();
                }
            }

            // =========================================================================
            // FASE 31: Migración 040 - Reordenamiento Flujo Recepción -> Técnico -> Matriz -> Lab
            // =========================================================================
            $ruta040 = dirname(__DIR__, 4) . '/database/migrations/040_reordenamiento_flujo_recepcion_tecnico_matriz_lab.php';
            if (file_exists($ruta040)) {
                ob_start();
                try {
                    require_once $ruta040;
                    if (function_exists('ejecutarMigracion040')) {
                        ejecutarMigracion040($db);
                    }
                    $resultados['040_reordenamiento_flujo_recepcion_tecnico_matriz_lab'] = ob_get_clean();
                } catch (Throwable $e040) {
                    if (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    error_log('Migracion 040: ' . $e040->getMessage());
                    $resultados['040_reordenamiento_flujo_recepcion_tecnico_matriz_lab'] = '[040 WARN] ' . $e040->getMessage();
                }
            }

            // =========================================================================
            // FASE 31B: Migraciones PHP 041/042 y SQL 041-047 (BAS-01)
            // =========================================================================
            foreach ([
                '041_hojas_solicitud_firma_adicional.php',
                '042_hojas_solicitud_multidetalle_por_muestra.php',
            ] as $migPhp4142) {
                $ruta4142 = dirname(__DIR__, 4) . '/database/migrations/' . $migPhp4142;
                if (file_exists($ruta4142)) {
                    $resultados[basename($migPhp4142, '.php')] = self::ejecutarScriptPhpIdempotente($db, $ruta4142);
                }
            }
            foreach ([
                '041_pt13_remisiones_revision_anulacion.sql',
                '042_periodo_mensual_cotizacion_y_extension_hoja.sql',
                '043_matrices_y_laboratorio_por_hoja_producto.sql',
                '044_cotizacion_detalles_anexo_mensual_flag.sql',
                '045_ordenes_servicio_validaciones_rg_fm_39_v1r1.sql',
                '046_informes_rotura_seleccion_muestras.sql',
                '047_formatos_acreditados_pjla.sql',
            ] as $migSql) {
                $rutaSql = dirname(__DIR__, 4) . '/database/migrations/' . $migSql;
                if (file_exists($rutaSql)) {
                    $resultados[basename($migSql, '.sql') . '_sql'] = self::ejecutarSqlIdempotente($db, $rutaSql);
                }
            }

            // =========================================================================
            // FASE 32: Migración 046 - Selección de muestras ensayadas en informes_rotura
            // =========================================================================
            $ruta046 = dirname(__DIR__, 4) . '/database/migrations/046_informes_rotura_seleccion_muestras.php';
            if (file_exists($ruta046)) {
                ob_start();
                try {
                    require_once $ruta046;
                    if (function_exists('ejecutarMigracion046')) {
                        ejecutarMigracion046($db);
                    }
                    $resultados['046_informes_rotura_seleccion_muestras'] = ob_get_clean();
                } catch (Throwable $e046) {
                    if (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    error_log('Migracion 046: ' . $e046->getMessage());
                    $resultados['046_informes_rotura_seleccion_muestras'] = '[046 WARN] ' . $e046->getMessage();
                }
            }

            // =========================================================================
            // FASE 27B: Migración 047 - Formatos acreditados oficiales PJLA (#134013)
            // =========================================================================
            $ruta047 = dirname(__DIR__, 4) . '/database/migrations/047_formatos_acreditados_pjla.php';
            if (file_exists($ruta047)) {
                ob_start();
                try {
                    require_once $ruta047;
                    if (function_exists('ejecutarMigracion047')) {
                        ejecutarMigracion047($db);
                    }
                    $resultados['047_formatos_acreditados_pjla'] = ob_get_clean();
                } catch (Throwable $e047) {
                    if (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    error_log('Migracion 047: ' . $e047->getMessage());
                    $resultados['047_formatos_acreditados_pjla'] = '[047 WARN] ' . $e047->getMessage();
                }
            }

            // =========================================================================
            // FASE 27C: Migración 048 - Revisión y Aprobación de Recepción en Operaciones
            // =========================================================================
            $ruta048 = dirname(__DIR__, 4) . '/database/migrations/048_revision_recepcion_operaciones.php';
            if (file_exists($ruta048)) {
                ob_start();
                try {
                    require_once $ruta048;
                    if (function_exists('ejecutarMigracion048')) {
                        ejecutarMigracion048($db);
                    }
                    $resultados['048_revision_recepcion_operaciones'] = ob_get_clean();
                } catch (Throwable $e048) {
                    if (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    error_log('Migracion 048: ' . $e048->getMessage());
                    $resultados['048_revision_recepcion_operaciones'] = '[048 WARN] ' . $e048->getMessage();
                }
            }

            // =========================================================================
            // FASE 27D: Migración 049 - Normalizar acreditación estricta a 11 formatos oficiales
            // =========================================================================
            $ruta049 = dirname(__DIR__, 4) . '/database/migrations/049_normalizar_acreditacion_11_formatos.php';
            if (file_exists($ruta049)) {
                ob_start();
                try {
                    require_once $ruta049;
                    if (function_exists('ejecutarMigracion049')) {
                        ejecutarMigracion049($db);
                    }
                    $resultados['049_normalizar_acreditacion_11_formatos'] = ob_get_clean();
                } catch (Throwable $e049) {
                    if (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    error_log('Migracion 049: ' . $e049->getMessage());
                    $resultados['049_normalizar_acreditacion_11_formatos'] = '[049 WARN] ' . $e049->getMessage();
                }
            }

            // =========================================================================
            // FASE 27E: Migración 050 - Anulación formal e irreversible de muestras (ISO 17025)
            // =========================================================================
            $ruta050 = dirname(__DIR__, 4) . '/database/migrations/050_anulacion_muestras_irreversible.php';
            if (file_exists($ruta050)) {
                ob_start();
                try {
                    require_once $ruta050;
                    if (function_exists('ejecutarMigracion050')) {
                        ejecutarMigracion050($db);
                    }
                    $resultados['050_anulacion_muestras_irreversible'] = ob_get_clean();
                } catch (Throwable $e050) {
                    if (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    error_log('Migracion 050: ' . $e050->getMessage());
                    $resultados['050_anulacion_muestras_irreversible'] = '[050 WARN] ' . $e050->getMessage();
                }
            }

            // =========================================================================
            // FASE 27F: Migración 051 - Cantidad opcional / ilimitada (∞) en Servicio Mensual
            // =========================================================================
            $ruta051 = dirname(__DIR__, 4) . '/database/migrations/051_cantidad_ilimitada_servicio_mensual.php';
            if (file_exists($ruta051)) {
                ob_start();
                try {
                    require_once $ruta051;
                    if (function_exists('ejecutarMigracion051')) {
                        ejecutarMigracion051($db);
                    }
                    $resultados['051_cantidad_ilimitada_servicio_mensual'] = ob_get_clean();
                } catch (Throwable $e051) {
                    if (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    error_log('Migracion 051: ' . $e051->getMessage());
                    $resultados['051_cantidad_ilimitada_servicio_mensual'] = '[051 WARN] ' . $e051->getMessage();
                }
            }

            // =========================================================================
            // FASE 27G: Migración 052 - Tabla central secuencias_documentos y UNIQUE RT-FM-13
            // =========================================================================
            $ruta052 = dirname(__DIR__, 4) . '/database/migrations/052_secuencias_documentos_y_unique_rtfm13.php';
            if (file_exists($ruta052)) {
                ob_start();
                try {
                    require_once $ruta052;
                    if (function_exists('ejecutarMigracion052')) {
                        ejecutarMigracion052($db);
                    }
                    $resultados['052_secuencias_documentos_y_unique_rtfm13'] = ob_get_clean();
                } catch (Throwable $e052) {
                    if (ob_get_level() > 0) ob_end_clean();
                    error_log('Migracion 052: ' . $e052->getMessage());
                    $resultados['052_secuencias_documentos_y_unique_rtfm13'] = '[052 WARN] ' . $e052->getMessage();
                }
            }

            // =========================================================================
            // FASE 27H: Migración 053 - Facturación real, Notas de Cobro y Cartera CxC
            // =========================================================================
            $ruta053 = dirname(__DIR__, 4) . '/database/migrations/053_facturacion_notas_cobro_cartera.php';
            if (file_exists($ruta053)) {
                ob_start();
                try {
                    require_once $ruta053;
                    if (function_exists('ejecutarMigracion053')) {
                        ejecutarMigracion053($db);
                    }
                    $resultados['053_facturacion_notas_cobro_cartera'] = ob_get_clean();
                } catch (Throwable $e053) {
                    if (ob_get_level() > 0) ob_end_clean();
                    error_log('Migracion 053: ' . $e053->getMessage());
                    $resultados['053_facturacion_notas_cobro_cartera'] = '[053 WARN] ' . $e053->getMessage();
                }
            }

            // =========================================================================
            // FASE 27I: Migración 054 - Módulo Hojas de Campo (Inventario y Trazabilidad)
            // =========================================================================
            $ruta054 = dirname(__DIR__, 4) . '/database/migrations/054_hojas_campo_inventario.php';
            if (file_exists($ruta054)) {
                ob_start();
                try {
                    require_once $ruta054;
                    if (function_exists('ejecutarMigracion054')) {
                        ejecutarMigracion054($db);
                    }
                    $resultados['054_hojas_campo_inventario'] = ob_get_clean();
                } catch (Throwable $e054) {
                    if (ob_get_level() > 0) ob_end_clean();
                    error_log('Migracion 054: ' . $e054->getMessage());
                    $resultados['054_hojas_campo_inventario'] = '[054 WARN] ' . $e054->getMessage();
                }
            }

            // =========================================================================
            // FASE 27J: Migración 055 - rol_captura configurable en plantilla_campos
            // =========================================================================
            $ruta055 = dirname(__DIR__, 4) . '/database/migrations/055_plantilla_campos_rol_captura.php';
            if (file_exists($ruta055)) {
                ob_start();
                try {
                    require_once $ruta055;
                    if (function_exists('ejecutarMigracion055')) {
                        ejecutarMigracion055($db);
                    }
                    $resultados['055_plantilla_campos_rol_captura'] = ob_get_clean();
                } catch (Throwable $e055) {
                    if (ob_get_level() > 0) ob_end_clean();
                    error_log('Migracion 055: ' . $e055->getMessage());
                    $resultados['055_plantilla_campos_rol_captura'] = '[055 WARN] ' . $e055->getMessage();
                }
            }
        } catch (Throwable $e) {
            error_log("Error en MigradorServicio: " . $e->getMessage() . " en " . $e->getFile() . ":" . $e->getLine());
            $resultados['error'] = $e->getMessage();
        } finally {
            self::$ejecutando = false;
        }

        return $resultados;
    }
}
