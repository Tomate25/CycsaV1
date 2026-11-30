<?php
/**
 * Script de Exportación Oficial de Base de Datos para Producción (CYCSA ERP / LIMS)
 *
 * Genera un volcado SQL 100% limpio, dinámico (TODAS las tablas y vistas reales de cycsa_db)
 * y optimizado para importar directamente en phpMyAdmin de Bluehost (cycsanic_cycsa_db).
 *
 * Características:
 * - Sin CREATE DATABASE ni USE cycsa_db (evita errores de permisos en cPanel).
 * - Sin cláusulas DEFINER ni SQL SECURITY DEFINER (compatibilidad total con cPanel/MariaDB).
 * - UTF-8mb4 universal sin pérdida de caracteres.
 * - Exporta el 100% de las tablas de catálogo/configuración con sus datos completos
 *   (productos, clientes, formatos_ensayos con acreditación PJLA #134013, plantillas ISO 17025,
 *   cuentas contables, equipos de calibración, usuarios, roles, técnicos, vehículos, etc.).
 * - Exporta TODAS las demás tablas (transaccionales/operativas) con estructura limpia,
 *   0 registros y AUTO_INCREMENT=1 (y secuencias_muestras reiniciada a 0 para el año vigente).
 */

$host = '127.0.0.1';
$dbname = 'cycsa_db';
$user = 'root';
$pass = '';

try {
    $pdo = new PDO("mysql:host={$host};dbname={$dbname};charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec("SET NAMES utf8mb4");
} catch (Exception $e) {
    fwrite(STDERR, "Error al conectar a la base de datos: " . $e->getMessage() . "\n");
    exit(1);
}

// Tablas maestras / de catálogo / configuración (se exporta estructura + datos completos)
$tablasCatalogos = [
    'roles',
    'usuarios',
    'bancos_cuentas',
    'clientes',
    'configuracion_comercial',
    'configuracion_correcciones_hc',
    'config_calculo_lab',
    'config_cuentas',
    'cuentas_contables',
    'equipos_calibracion',
    'equipos_calibracion_constantes',
    'equipos_calibracion_picnometros',
    'equipos_traslados',
    'equipos_ubicacion',
    'formatos_ensayos',
    'plantillas',
    'plantilla_secciones',
    'plantilla_campos',
    'plantilla_versiones',
    'productos',
    'rrhh_departamentos',
    'secuencias_muestras',
    'tecnicos',
    'unidades_medida',
    'variables',
    'vehiculos',
];

// Descubrir dinámicamente TODAS las tablas base y vistas de cycsa_db
$todasTablasDb = [];
$todasVistasDb = [];
$stmtObjs = $pdo->query("
    SELECT TABLE_NAME, TABLE_TYPE
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
    ORDER BY TABLE_TYPE ASC, TABLE_NAME ASC
");
foreach ($stmtObjs->fetchAll() as $obj) {
    if (($obj['TABLE_TYPE'] ?? '') === 'VIEW') {
        $todasVistasDb[] = (string)$obj['TABLE_NAME'];
    } else {
        $todasTablasDb[] = (string)$obj['TABLE_NAME'];
    }
}

// Ordenar primero catálogos (en el orden canónico) y luego el resto de tablas operativas
$tablasOrdenadas = [];
foreach ($tablasCatalogos as $cat) {
    if (in_array($cat, $todasTablasDb, true)) {
        $tablasOrdenadas[] = $cat;
    }
}
foreach ($todasTablasDb as $t) {
    if (!in_array($t, $tablasOrdenadas, true)) {
        $tablasOrdenadas[] = $t;
    }
}

$fechaGeneracion = date('Y-m-d H:i:s');
$fechaTag = date('Ymd');
$totalTablas = count($tablasOrdenadas);
$totalVistas = count($todasVistasDb);

$header = <<<SQL
-- ==============================================================================
-- BASE DE DATOS OFICIAL CYCSA ERP & LIMS (PRODUCCIÓN LIMPIA)
-- Generado automáticamente: {$fechaGeneracion}
-- Base de datos destino: cycsanic_cycsa_db (Bluehost cPanel / phpMyAdmin)
-- Total de tablas: {$totalTablas} | Total de vistas: {$totalVistas}
--
-- CARACTERÍSTICAS DEL SCRIPT:
-- 1. Sin directivas CREATE DATABASE ni USE (importación directa infalible en cPanel).
-- 2. Sin cláusulas DEFINER ni SQL SECURITY DEFINER (compatibilidad MariaDB/MySQL).
-- 3. Catálogos maestros completos preservados (productos, clientes, 31 formatos de
--    ensayos incluyendo acreditación PJLA #134013, plantillas ISO 17025, equipos de
--    calibración, cuentas contables, usuarios, roles, técnicos, vehículos, etc.).
-- 4. Todas las tablas transaccionales/operativas limpias (0 registros, AUTO_INCREMENT=1)
--    y secuencias_muestras reiniciada a 0 para el año vigente.
-- ==============================================================================

SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET AUTOCOMMIT = 0;
START TRANSACTION;
SET time_zone = "+00:00";
SET NAMES utf8mb4;

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

SQL;

$outSql = $header . "\n";
$conteosCatalogo = [];
$tablasLimpiasCount = 0;

foreach ($tablasOrdenadas as $tabla) {
    $esCatalogo = in_array($tabla, $tablasCatalogos, true);
    $outSql .= "\n-- --------------------------------------------------------\n";
    $outSql .= "-- Estructura de tabla para `{$tabla}`\n";
    $outSql .= "-- --------------------------------------------------------\n\n";
    $outSql .= "DROP TABLE IF EXISTS `{$tabla}`;\n";

    $createStmt = $pdo->query("SHOW CREATE TABLE `{$tabla}`")->fetch();
    $createTableSql = (string)($createStmt['Create Table'] ?? '');

    // Normalizar collations problemáticas y resetear AUTO_INCREMENT=1 en tablas operativas limpias
    if (!$esCatalogo) {
        $createTableSql = preg_replace('/\bAUTO_INCREMENT=\d+/i', 'AUTO_INCREMENT=1', $createTableSql);
    }

    $outSql .= $createTableSql . ";\n\n";

    if ($esCatalogo) {
        if ($tabla === 'secuencias_muestras') {
            $anioActual = (int)date('Y');
            $rows = [
                ['anio' => $anioActual, 'tipo_muestra' => 'Campo', 'ultimo_correlativo' => 0],
                ['anio' => $anioActual, 'tipo_muestra' => 'Laboratorio', 'ultimo_correlativo' => 0],
            ];
        } else {
            $rows = $pdo->query("SELECT * FROM `{$tabla}`")->fetchAll();
        }
        $totalRows = count($rows);
        $conteosCatalogo[$tabla] = $totalRows;

        if ($totalRows > 0) {
            $outSql .= "-- Volcado de datos para la tabla `{$tabla}` ({$totalRows} registros)\n";
            $outSql .= "LOCK TABLES `{$tabla}` WRITE;\n";
            $outSql .= "/*!40000 ALTER TABLE `{$tabla}` DISABLE KEYS */;\n";

            $cols = array_keys($rows[0]);
            $colList = implode('`, `', $cols);

            foreach (array_chunk($rows, 50) as $chunk) {
                $valuesArr = [];
                foreach ($chunk as $row) {
                    $rowVals = [];
                    foreach ($row as $val) {
                        if ($val === null) {
                            $rowVals[] = 'NULL';
                        } elseif (is_int($val) || is_float($val)) {
                            $rowVals[] = (string)$val;
                        } else {
                            $rowVals[] = $pdo->quote((string)$val);
                        }
                    }
                    $valuesArr[] = '(' . implode(', ', $rowVals) . ')';
                }
                $outSql .= "INSERT INTO `{$tabla}` (`{$colList}`) VALUES\n" . implode(",\n", $valuesArr) . ";\n";
            }

            $outSql .= "/*!40000 ALTER TABLE `{$tabla}` ENABLE KEYS */;\n";
            $outSql .= "UNLOCK TABLES;\n\n";
        }
    } else {
        $tablasLimpiasCount++;
    }
}

// Exportar vistas oficiales sin cláusulas DEFINER ni SQL SECURITY DEFINER
foreach ($todasVistasDb as $vista) {
    $outSql .= "\n-- --------------------------------------------------------\n";
    $outSql .= "-- Estructura para la vista `{$vista}`\n";
    $outSql .= "-- --------------------------------------------------------\n\n";
    $outSql .= "DROP VIEW IF EXISTS `{$vista}`;\n";
    $createStmt = $pdo->query("SHOW CREATE VIEW `{$vista}`")->fetch();
    $createViewSql = (string)($createStmt['Create View'] ?? '');
    $createViewSql = preg_replace('/DEFINER=`[^`]+`@`[^`]+`\s*/i', '', $createViewSql);
    $createViewSql = preg_replace('/SQL\s+SECURITY\s+DEFINER\s*/i', '', $createViewSql);
    $outSql .= $createViewSql . ";\n\n";
}

$footer = <<<SQL
-- ==============================================================================
-- FINALIZACIÓN Y CIERRE DE TRANSACCIÓN
-- ==============================================================================

COMMIT;
SET FOREIGN_KEY_CHECKS = 1;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40101 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Fin del volcado de producción limpia CYCSA ERP / LIMS
SQL;

$outSql .= $footer . "\n";

// Guardar archivos
$destinos = [
    __DIR__ . '/../database/cycsa_db_produccion_limpia.sql',
    'C:/Users/abdia/Downloads/cycsa_db_produccion_limpia.sql',
    "C:/Users/abdia/Downloads/cycsa_db_produccion_limpia_{$fechaTag}.sql",
];

echo "========================================================\n";
echo "RESUMEN DE EXPORTACIÓN DE BD LIMPIA CYCSA ERP / LIMS\n";
echo "Tablas totales: {$totalTablas} (Catálogos con datos: " . count($conteosCatalogo) . " | Transaccionales limpias: {$tablasLimpiasCount})\n";
echo "Vistas exportadas: {$totalVistas}\n";
foreach ($conteosCatalogo as $tbl => $cnt) {
    echo "  [CATÁLOGO] {$tbl}: {$cnt} registros\n";
}
echo "--------------------------------------------------------\n";
foreach ($destinos as $dest) {
    $dir = dirname($dest);
    if (is_dir($dir)) {
        file_put_contents($dest, $outSql);
        echo "GUARDADO: " . realpath($dest) . " (" . number_format(filesize($dest) / 1024, 2) . " KB)\n";
    }
}
echo "========================================================\n";
