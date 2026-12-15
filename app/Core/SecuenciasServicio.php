<?php

declare(strict_types=1);

namespace Cycsa\Nucleo;

use PDO;
use Throwable;

/**
 * Servicio centralizado de secuencias documentales con bloqueo transaccional (SELECT ... FOR UPDATE).
 * Garantiza consecutivos únicos sin colisiones concurrentes para Órdenes de Servicio,
 * Cotizaciones, Hojas RT-FM-13, Muestras, Facturas y Notas de Cobro.
 */
class SecuenciasServicio
{
    /**
     * Asegura la tabla `secuencias_documentos` solo si no existe (fallback seguro para CLI/tests).
     */
    public static function asegurarTabla(PDO $db): void
    {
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
    }

    /**
     * Obtiene y reserva atómicamente el siguiente número entero de una secuencia usando SELECT ... FOR UPDATE.
     *
     * @param PDO $db
     * @param string $clave Identificador único de la secuencia (ej. 'factura:A', 'nota_cobro:202612', 'os', 'cotizacion').
     * @param callable|int|null $semillaActual Función (o entero) que devuelve el máximo actual existente en tablas legacy
     *                                         para garantizar que nunca se retroceda ni colisione con registros previos.
     * @param string $prefijo Prefijo informativo guardado en la tabla.
     * @param int $longitudPad Longitud de relleno con ceros.
     * @return int Siguiente entero estrictamente mayor al anterior.
     */
    public static function siguiente(
        PDO $db,
        string $clave,
        callable|int|null $semillaActual = null,
        string $prefijo = '',
        int $longitudPad = 4
    ): int {
        $clave = trim($clave);
        if ($clave === '') {
            throw new \InvalidArgumentException('La clave de secuencia no puede estar vacía.');
        }

        $transaccionPropia = !$db->inTransaction();
        if ($transaccionPropia) {
            $db->beginTransaction();
        }

        try {
            // Insertar fila inicial idempotente para poder tomar el lock de fila con FOR UPDATE
            $stmtIns = $db->prepare("
                INSERT IGNORE INTO secuencias_documentos (clave, prefijo, ultimo_numero, longitud_pad)
                VALUES (:clave, :prefijo, 0, :pad)
            ");
            $stmtIns->execute([
                'clave' => $clave,
                'prefijo' => $prefijo,
                'pad' => max(1, min(12, $longitudPad)),
            ]);

            $stmtLock = $db->prepare("SELECT ultimo_numero FROM secuencias_documentos WHERE clave = :clave FOR UPDATE");
            $stmtLock->execute(['clave' => $clave]);
            $ultimo = (int)$stmtLock->fetchColumn();

            $maxExterno = 0;
            if (is_callable($semillaActual)) {
                $maxExterno = max(0, (int)$semillaActual($db));
            } elseif (is_int($semillaActual)) {
                $maxExterno = max(0, $semillaActual);
            }

            $siguiente = max($ultimo, $maxExterno) + 1;

            $stmtUpd = $db->prepare("
                UPDATE secuencias_documentos
                SET ultimo_numero = :sig, prefijo = :prefijo, longitud_pad = :pad
                WHERE clave = :clave
            ");
            $stmtUpd->execute([
                'sig' => $siguiente,
                'prefijo' => $prefijo,
                'pad' => max(1, min(12, $longitudPad)),
                'clave' => $clave,
            ]);

            if ($transaccionPropia && $db->inTransaction()) {
                $db->commit();
            }

            return $siguiente;
        } catch (Throwable $e) {
            if ($transaccionPropia && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Genera el siguiente consecutivo numérico de Factura para una serie dada (ej. 'A' -> 6400).
     */
    public static function siguienteFactura(PDO $db, string $serie = 'A', int $baseInicial = 0): int
    {
        $serieNorm = strtoupper(trim($serie)) ?: 'A';
        return self::siguiente(
            $db,
            'factura:' . $serieNorm,
            static function (PDO $pdo) use ($serieNorm, $baseInicial): int {
                $max = $baseInicial;
                try {
                    $stmt = $pdo->prepare("SELECT COALESCE(MAX(numero), 0) FROM facturas WHERE serie = :s");
                    $stmt->execute(['s' => $serieNorm]);
                    $max = max($max, (int)$stmt->fetchColumn());
                } catch (Throwable $e) {
                    // tabla aún no existente
                }
                return $max;
            },
            $serieNorm,
            4
        );
    }

    /**
     * Genera el siguiente código de Nota de Cobro con formato AAAAMMNNN (ej. 202612009).
     */
    public static function siguienteNotaCobro(PDO $db, ?string $anioMes = null): string
    {
        $ym = ($anioMes !== null && preg_match('/^\d{6}$/', $anioMes)) ? $anioMes : date('Ym');
        $seq = self::siguiente(
            $db,
            'nota_cobro:' . $ym,
            static function (PDO $pdo) use ($ym): int {
                try {
                    $stmt = $pdo->prepare("
                        SELECT COALESCE(MAX(CAST(SUBSTRING(numero, 7) AS UNSIGNED)), 0)
                        FROM notas_cobro
                        WHERE numero LIKE :pref
                    ");
                    $stmt->execute(['pref' => $ym . '%']);
                    return (int)$stmt->fetchColumn();
                } catch (Throwable $e) {
                    return 0;
                }
            },
            $ym,
            3
        );

        return $ym . str_pad((string)$seq, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Genera el siguiente consecutivo de Orden de Servicio (formato entero secuencial).
     */
    public static function siguienteOrdenServicio(PDO $db): int
    {
        return self::siguiente(
            $db,
            'orden_servicio',
            static function (PDO $pdo): int {
                $max = 0;
                try {
                    $rows = $pdo->query("SELECT codigo_os FROM ordenes_servicio")->fetchAll(PDO::FETCH_COLUMN);
                    foreach ($rows as $cod) {
                        if (preg_match('/(\d+)/', (string)$cod, $m)) {
                            $n = (int)$m[1];
                            if ($n > $max && $n < 9999999) {
                                $max = $n;
                            }
                        }
                    }
                    $cnt = (int)$pdo->query("SELECT COUNT(*) FROM ordenes_servicio")->fetchColumn();
                    $max = max($max, $cnt);
                } catch (Throwable $e) {}
                return $max;
            },
            'OS-',
            4
        );
    }

    /**
     * Genera el siguiente consecutivo global de Cotización.
     */
    public static function siguienteCotizacion(PDO $db): int
    {
        return self::siguiente(
            $db,
            'cotizacion',
            static function (PDO $pdo): int {
                try {
                    return (int)$pdo->query("
                        SELECT COALESCE(MAX(CAST(REGEXP_REPLACE(codigo, '[^0-9]', '') AS UNSIGNED)), 0)
                        FROM cotizaciones
                    ")->fetchColumn();
                } catch (Throwable $e) {
                    try {
                        $rows = $pdo->query("SELECT codigo FROM cotizaciones")->fetchAll(PDO::FETCH_COLUMN);
                        $max = 0;
                        foreach ($rows as $c) {
                            $digits = preg_replace('/\D+/', '', (string)$c);
                            if ($digits !== '' && (int)$digits > $max && (int)$digits < 99999999) {
                                $max = (int)$digits;
                            }
                        }
                        return $max;
                    } catch (Throwable $e2) {
                        return 0;
                    }
                }
            },
            'COT-',
            4
        );
    }

    /**
     * Genera el siguiente consecutivo global de Hoja RT-FM-13 ('01', '02', ..., '100', ...).
     */
    public static function siguienteHojaSolicitud(PDO $db): string
    {
        $seq = self::siguiente(
            $db,
            'hoja_solicitud_rtfm13',
            static function (PDO $pdo): int {
                $max = 0;
                try {
                    $rows = $pdo->query("SELECT numero_registro FROM hojas_solicitud")->fetchAll(PDO::FETCH_COLUMN);
                    foreach ($rows as $r) {
                        $s = trim((string)$r);
                        if (preg_match('/^\d+$/', $s)) {
                            $n = (int)$s;
                            if ($n > $max) {
                                $max = $n;
                            }
                        }
                    }
                } catch (Throwable $e) {}
                return $max;
            },
            '',
            2
        );

        return str_pad((string)$seq, 2, '0', STR_PAD_LEFT);
    }
}
