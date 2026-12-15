<?php
/**
 * Ejecutor CLI oficial de migraciones CYCSA ERP/LIMS.
 * Uso: php scripts/migrar.php [--test]
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "Este script solo puede ejecutarse desde CLI.\n";
    exit(1);
}

$usarTest = in_array('--test', $argv ?? [], true);
if ($usarTest) {
    $_ENV['APP_ENV'] = 'testing';
    $_ENV['DB_NAME'] = 'cycsa_test';
    putenv('APP_ENV=testing');
    putenv('DB_NAME=cycsa_test');
    if (!defined('PHPUNIT_RUNNING')) {
        define('PHPUNIT_RUNNING', true);
    }
}

require_once dirname(__DIR__) . '/vendor/autoload.php';

use Cycsa\Nucleo\Conexion;
use Cycsa\Modulos\Configuracion\Servicios\MigradorServicio;

try {
    $db = Conexion::obtenerInstancia();
    $dbName = (string)$db->query('SELECT DATABASE()')->fetchColumn();
    echo "[CYCSA MIGRADOR CLI] Ejecutando migraciones sobre base: {$dbName}\n";
    $res = MigradorServicio::asegurarTablas($db);
    foreach ($res as $fase => $detalle) {
        $linea = is_string($detalle) ? trim(preg_replace('/\s+/', ' ', $detalle)) : json_encode($detalle);
        if ($linea !== '') {
            echo "  - {$fase}: {$linea}\n";
        }
    }
    echo "[OK] Migraciones sincronizadas (" . count($res) . " fases verificadas).\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "[ERROR] " . $e->getMessage() . "\n");
    exit(1);
}
