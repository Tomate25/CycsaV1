<?php

declare(strict_types=1);

namespace Cycsa\Modulos\Configuracion\Servicios;

use PDO;
use Throwable;

/**
 * Servicio configurable de división de campos por área (F6: UXC-02).
 * Reemplaza progresivamente la lista fija de `funciones.php` permitiendo configurar
 * `plantilla_campos.rol_captura` (`recepcion`, `servicio_cliente`, `tecnico`, `calculado`)
 * por formato y campo.
 */
class PlantillaRolCapturaServicio
{
    public const ROLES_VALIDOS = ['recepcion', 'servicio_cliente', 'tecnico', 'calculado'];

    /**
     * Obtiene el mapa [clave_normalizada => rol_captura] configurado en BD para una plantilla.
     *
     * @return array<string, string>
     */
    public static function obtenerMapaPorPlantilla(PDO $db, int $plantillaId): array
    {
        if ($plantillaId <= 0) {
            return [];
        }
        try {
            $st = $db->prepare("
                SELECT etiqueta, nombre_tecnico, rol_captura
                FROM plantilla_campos
                WHERE plantilla_id = :pid
            ");
            $st->execute(['pid' => $plantillaId]);
            $mapa = [];
            foreach (($st->fetchAll(PDO::FETCH_ASSOC) ?: []) as $r) {
                $rol = in_array($r['rol_captura'] ?? '', self::ROLES_VALIDOS, true) ? (string)$r['rol_captura'] : 'tecnico';
                foreach (['etiqueta', 'nombre_tecnico'] as $k) {
                    $val = trim((string)($r[$k] ?? ''));
                    if ($val !== '') {
                        $mapa[mb_strtolower($val, 'UTF-8')] = $rol;
                    }
                }
            }
            return $mapa;
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * Resuelve el rol de captura para una columna dada consultando primero `plantilla_campos.rol_captura`
     * y cayendo al clasificador canónico heredado si no existe configuración explícita.
     */
    public static function resolverRolColumna(PDO $db, int $plantillaId, string $nombreColumna): string
    {
        $mapa = self::obtenerMapaPorPlantilla($db, $plantillaId);
        $clave = mb_strtolower(trim($nombreColumna), 'UTF-8');
        if ($clave !== '' && isset($mapa[$clave])) {
            return $mapa[$clave];
        }

        if (function_exists('clasificarOrigenColumnaMatriz')) {
            $origen = clasificarOrigenColumnaMatriz($nombreColumna);
            return match ($origen) {
                'recepcion' => 'recepcion',
                'calculado' => 'calculado',
                default => 'tecnico',
            };
        }

        return 'tecnico';
    }

    /**
     * Actualiza el `rol_captura` de un campo específico de plantilla.
     */
    public static function actualizarRolCampo(PDO $db, int $idCampo, string $rolCaptura): bool
    {
        if (!in_array($rolCaptura, self::ROLES_VALIDOS, true)) {
            throw new \InvalidArgumentException("Rol de captura inválido: {$rolCaptura}");
        }
        $st = $db->prepare("UPDATE plantilla_campos SET rol_captura = :rol WHERE id = :id");
        return $st->execute(['rol' => $rolCaptura, 'id' => $idCampo]);
    }
}
