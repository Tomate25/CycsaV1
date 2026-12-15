<?php

declare(strict_types=1);

namespace Cycsa\Modulos\HojasCampo\Modelos;

use Cycsa\Nucleo\ModeloBase;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Modelo de Inventario y Trazabilidad de Hojas de Campo (F5: HDC-01 a HDC-04).
 * Cubre:
 * 1) Inventario disponible y utilizado por formato y consecutivo (talonarios, ingreso, asignación, traslado, devolución, anulación).
 * 2) Relación atómica (FOR UPDATE) con técnico, solicitud RT-FM-13, muestras y códigos MS, más opción "no aplica".
 * 3) Detección de consecutivos faltantes (huecos), hojas sin uso > X días, hojas retenidas en proyectos cerrados y estado_registro pendiente.
 * 4) Reportería filtrable por formato, técnico, proyecto y período.
 */
class HojasCampoModelo extends ModeloBase
{
    public function obtenerDb(): PDO
    {
        return $this->db;
    }

    /**
     * Ingresa un talonario de hojas de campo creando cada consecutivo en `hojas_campo` y su movimiento de ingreso.
     */
    public function ingresarTalonario(
        string $codigoFormato,
        int $numeroInicio,
        int $numeroFin,
        ?int $idBodega = null,
        string $nombreFormato = '',
        string $observaciones = '',
        int $usuarioId = 0
    ): array {
        $codigoFormato = strtoupper(trim($codigoFormato));
        if ($codigoFormato === '') {
            throw new RuntimeException('Debe indicar el código de formato (ej. CYCSA-RT-FM-55).');
        }
        if ($numeroInicio <= 0 || $numeroFin < $numeroInicio) {
            throw new RuntimeException('Rango de consecutivos inválido.');
        }
        $cantidad = ($numeroFin - $numeroInicio) + 1;
        if ($cantidad > 5000) {
            throw new RuntimeException('El rango máximo por talonario es de 5,000 hojas.');
        }

        if ($idBodega === null || $idBodega <= 0) {
            $idBodega = (int)$this->db->query("SELECT id FROM equipos_bodegas WHERE codigo = 'LAB-CENTRAL' LIMIT 1")->fetchColumn() ?: null;
        }

        $transPropia = !$this->db->inTransaction();
        if ($transPropia) {
            $this->db->beginTransaction();
        }
        try {
            // Verificar que no haya colisiones en el rango
            $stChk = $this->db->prepare("SELECT COUNT(*) FROM hojas_campo WHERE codigo_formato = :fmt AND numero BETWEEN :ini AND :fin");
            $stChk->execute(['fmt' => $codigoFormato, 'ini' => $numeroInicio, 'fin' => $numeroFin]);
            if ((int)$stChk->fetchColumn() > 0) {
                throw new RuntimeException("Ya existen hojas registradas en el rango {$numeroInicio}–{$numeroFin} para {$codigoFormato}.");
            }

            $stTal = $this->db->prepare("
                INSERT INTO hojas_campo_talonarios
                    (codigo_formato, nombre_formato, numero_inicio, numero_fin, cantidad_total, id_bodega, fecha_ingreso, observaciones, creado_por)
                VALUES
                    (:fmt, :nom, :ini, :fin, :cant, :bod, :fec, :obs, :uid)
            ");
            $stTal->execute([
                'fmt' => $codigoFormato,
                'nom' => trim($nombreFormato) ?: $codigoFormato,
                'ini' => $numeroInicio,
                'fin' => $numeroFin,
                'cant' => $cantidad,
                'bod' => $idBodega,
                'fec' => date('Y-m-d'),
                'obs' => trim($observaciones) ?: null,
                'uid' => $usuarioId > 0 ? $usuarioId : null,
            ]);
            $idTalonario = (int)$this->db->lastInsertId();

            $stHc = $this->db->prepare("
                INSERT INTO hojas_campo (id_talonario, codigo_formato, numero, estado, id_bodega, estado_registro)
                VALUES (:tal, :fmt, :num, 'disponible', :bod, 'completo')
            ");
            $stMov = $this->db->prepare("
                INSERT INTO hojas_campo_movimientos (id_hoja_campo, tipo, id_bodega_destino, observaciones, usuario_id)
                VALUES (:id_hc, 'ingreso', :bod, :obs, :uid)
            ");

            for ($n = $numeroInicio; $n <= $numeroFin; $n++) {
                $stHc->execute(['tal' => $idTalonario, 'fmt' => $codigoFormato, 'num' => $n, 'bod' => $idBodega]);
                $idHc = (int)$this->db->lastInsertId();
                $stMov->execute([
                    'id_hc' => $idHc,
                    'bod' => $idBodega,
                    'obs' => "Ingreso de talonario #{$idTalonario} ({$codigoFormato} {$numeroInicio}-{$numeroFin})",
                    'uid' => $usuarioId > 0 ? $usuarioId : null,
                ]);
            }

            if ($transPropia && $this->db->inTransaction()) {
                $this->db->commit();
            }

            return ['id_talonario' => $idTalonario, 'cantidad' => $cantidad, 'codigo_formato' => $codigoFormato];
        } catch (Throwable $e) {
            if ($transPropia && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Asigna un rango de hojas disponibles a un técnico (y opcionalmente proyecto/OS) con bloqueo FOR UPDATE.
     */
    public function asignarRangoATecnico(
        string $codigoFormato,
        int $numeroInicio,
        int $numeroFin,
        int $idTecnico,
        ?int $idProyecto = null,
        ?int $idOs = null,
        string $observaciones = '',
        int $usuarioId = 0
    ): int {
        $codigoFormato = strtoupper(trim($codigoFormato));
        if ($codigoFormato === '' || $numeroInicio <= 0 || $numeroFin < $numeroInicio || $idTecnico <= 0) {
            throw new RuntimeException('Parámetros inválidos para asignación de rango.');
        }

        $transPropia = !$this->db->inTransaction();
        if ($transPropia) {
            $this->db->beginTransaction();
        }
        try {
            $st = $this->db->prepare("
                SELECT id, numero, estado, id_bodega
                FROM hojas_campo
                WHERE codigo_formato = :fmt AND numero BETWEEN :ini AND :fin
                ORDER BY numero ASC
                FOR UPDATE
            ");
            $st->execute(['fmt' => $codigoFormato, 'ini' => $numeroInicio, 'fin' => $numeroFin]);
            $filas = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $esperadas = ($numeroFin - $numeroInicio) + 1;
            if (count($filas) !== $esperadas) {
                throw new RuntimeException("El rango {$numeroInicio}–{$numeroFin} está incompleto en inventario ({$codigoFormato}).");
            }
            foreach ($filas as $f) {
                if (!in_array($f['estado'], ['disponible', 'devuelta'], true)) {
                    throw new RuntimeException("La hoja {$codigoFormato} #{$f['numero']} no está disponible (estado: {$f['estado']}).");
                }
            }

            $stUpd = $this->db->prepare("
                UPDATE hojas_campo
                SET estado = 'asignada', id_tecnico = :tec, id_proyecto = :proy, id_os = :os, fecha_asignacion = NOW()
                WHERE id = :id
            ");
            $stMov = $this->db->prepare("
                INSERT INTO hojas_campo_movimientos
                    (id_hoja_campo, tipo, id_bodega_origen, id_tecnico_destino, id_os, observaciones, usuario_id)
                VALUES
                    (:id_hc, 'asignacion', :bod, :tec, :os, :obs, :uid)
            ");

            foreach ($filas as $f) {
                $stUpd->execute([
                    'tec' => $idTecnico,
                    'proy' => ($idProyecto && $idProyecto > 0) ? $idProyecto : null,
                    'os' => ($idOs && $idOs > 0) ? $idOs : null,
                    'id' => (int)$f['id'],
                ]);
                $stMov->execute([
                    'id_hc' => (int)$f['id'],
                    'bod' => $f['id_bodega'],
                    'tec' => $idTecnico,
                    'os' => ($idOs && $idOs > 0) ? $idOs : null,
                    'obs' => trim($observaciones) ?: "Asignación de rango {$numeroInicio}-{$numeroFin}",
                    'uid' => $usuarioId > 0 ? $usuarioId : null,
                ]);
            }

            if ($transPropia && $this->db->inTransaction()) {
                $this->db->commit();
            }
            return count($filas);
        } catch (Throwable $e) {
            if ($transPropia && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Traslada una hoja asignada a otro técnico o bodega.
     */
    public function trasladarHoja(int $idHojaCampo, ?int $idTecnicoDestino, ?int $idBodegaDestino, string $obs = '', int $usuarioId = 0): void
    {
        $transPropia = !$this->db->inTransaction();
        if ($transPropia) $this->db->beginTransaction();
        try {
            $st = $this->db->prepare("SELECT * FROM hojas_campo WHERE id = :id FOR UPDATE");
            $st->execute(['id' => $idHojaCampo]);
            $hc = $st->fetch(PDO::FETCH_ASSOC);
            if (!$hc) throw new RuntimeException('Hoja de campo no encontrada.');
            if (in_array($hc['estado'], ['utilizada', 'anulada'], true)) {
                throw new RuntimeException('No se puede trasladar una hoja utilizada o anulada.');
            }

            $nuevoEstado = ($idTecnicoDestino && $idTecnicoDestino > 0) ? 'asignada' : 'disponible';
            $this->db->prepare("
                UPDATE hojas_campo
                SET id_tecnico = :tec, id_bodega = COALESCE(:bod, id_bodega), estado = :est
                WHERE id = :id
            ")->execute([
                'tec' => ($idTecnicoDestino && $idTecnicoDestino > 0) ? $idTecnicoDestino : null,
                'bod' => ($idBodegaDestino && $idBodegaDestino > 0) ? $idBodegaDestino : null,
                'est' => $nuevoEstado,
                'id' => $idHojaCampo,
            ]);

            $this->db->prepare("
                INSERT INTO hojas_campo_movimientos
                    (id_hoja_campo, tipo, id_bodega_origen, id_bodega_destino, id_tecnico_origen, id_tecnico_destino, observaciones, usuario_id)
                VALUES
                    (:id_hc, 'traslado', :bo, :bd, :to, :td, :obs, :uid)
            ")->execute([
                'id_hc' => $idHojaCampo,
                'bo' => $hc['id_bodega'],
                'bd' => ($idBodegaDestino && $idBodegaDestino > 0) ? $idBodegaDestino : $hc['id_bodega'],
                'to' => $hc['id_tecnico'],
                'td' => ($idTecnicoDestino && $idTecnicoDestino > 0) ? $idTecnicoDestino : null,
                'obs' => trim($obs) ?: 'Traslado de hoja de campo',
                'uid' => $usuarioId > 0 ? $usuarioId : null,
            ]);

            if ($transPropia && $this->db->inTransaction()) $this->db->commit();
        } catch (Throwable $e) {
            if ($transPropia && $this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Devuelve una hoja no usada a bodega central dejándola nuevamente disponible para reasignación.
     */
    public function devolverABodega(int $idHojaCampo, ?int $idBodegaDestino = null, string $obs = '', int $usuarioId = 0): void
    {
        $transPropia = !$this->db->inTransaction();
        if ($transPropia) $this->db->beginTransaction();
        try {
            $st = $this->db->prepare("SELECT * FROM hojas_campo WHERE id = :id FOR UPDATE");
            $st->execute(['id' => $idHojaCampo]);
            $hc = $st->fetch(PDO::FETCH_ASSOC);
            if (!$hc) throw new RuntimeException('Hoja de campo no encontrada.');
            if (in_array($hc['estado'], ['utilizada', 'anulada'], true)) {
                throw new RuntimeException('No se puede devolver una hoja ya utilizada o anulada.');
            }
            if (!$idBodegaDestino || $idBodegaDestino <= 0) {
                $idBodegaDestino = (int)$this->db->query("SELECT id FROM equipos_bodegas WHERE codigo = 'LAB-CENTRAL' LIMIT 1")->fetchColumn() ?: $hc['id_bodega'];
            }

            $this->db->prepare("
                UPDATE hojas_campo
                SET estado = 'disponible', id_tecnico = NULL, id_proyecto = NULL, id_os = NULL, id_bodega = :bod, fecha_asignacion = NULL
                WHERE id = :id
            ")->execute(['bod' => $idBodegaDestino, 'id' => $idHojaCampo]);

            $this->db->prepare("
                INSERT INTO hojas_campo_movimientos
                    (id_hoja_campo, tipo, id_bodega_origen, id_bodega_destino, id_tecnico_origen, observaciones, usuario_id)
                VALUES
                    (:id_hc, 'devolucion', :bo, :bd, :to, :obs, :uid)
            ")->execute([
                'id_hc' => $idHojaCampo,
                'bo' => $hc['id_bodega'],
                'bd' => $idBodegaDestino,
                'to' => $hc['id_tecnico'],
                'obs' => trim($obs) ?: 'Devolución a bodega central para reasignación',
                'uid' => $usuarioId > 0 ? $usuarioId : null,
            ]);

            if ($transPropia && $this->db->inTransaction()) $this->db->commit();
        } catch (Throwable $e) {
            if ($transPropia && $this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Anula formalmente una hoja de campo con motivo obligatorio.
     */
    public function anularHoja(int $idHojaCampo, string $motivo, int $usuarioId = 0): void
    {
        $motivo = trim($motivo);
        if (mb_strlen($motivo) < 4) {
            throw new RuntimeException('Debe indicar el motivo de anulación.');
        }

        $transPropia = !$this->db->inTransaction();
        if ($transPropia) $this->db->beginTransaction();
        try {
            $st = $this->db->prepare("SELECT * FROM hojas_campo WHERE id = :id FOR UPDATE");
            $st->execute(['id' => $idHojaCampo]);
            $hc = $st->fetch(PDO::FETCH_ASSOC);
            if (!$hc) throw new RuntimeException('Hoja de campo no encontrada.');
            if ($hc['estado'] === 'anulada') throw new RuntimeException('La hoja ya está anulada.');

            $this->db->prepare("UPDATE hojas_campo SET estado = 'anulada', motivo_anulacion = :mot WHERE id = :id")
                ->execute(['mot' => $motivo, 'id' => $idHojaCampo]);

            $this->db->prepare("
                INSERT INTO hojas_campo_movimientos
                    (id_hoja_campo, tipo, id_bodega_origen, id_tecnico_origen, observaciones, usuario_id)
                VALUES
                    (:id_hc, 'anulacion', :bo, :to, :obs, :uid)
            ")->execute([
                'id_hc' => $idHojaCampo,
                'bo' => $hc['id_bodega'],
                'to' => $hc['id_tecnico'],
                'obs' => $motivo,
                'uid' => $usuarioId > 0 ? $usuarioId : null,
            ]);

            if ($transPropia && $this->db->inTransaction()) $this->db->commit();
        } catch (Throwable $e) {
            if ($transPropia && $this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Débito atómico (SELECT ... FOR UPDATE) de una hoja de campo al guardar sección 2 del RT-FM-13 (HDC-03).
     */
    public static function debitarHojaParaMuestra(
        PDO $db,
        int $idHojaCampo,
        int $idOs,
        int $idHojaSolicitud,
        int $idDetalleHoja = 0,
        ?int $idTecnico = null,
        int $usuarioId = 0
    ): array {
        $transPropia = !$db->inTransaction();
        if ($transPropia) $db->beginTransaction();
        try {
            $st = $db->prepare("SELECT * FROM hojas_campo WHERE id = :id FOR UPDATE");
            $st->execute(['id' => $idHojaCampo]);
            $hc = $st->fetch(PDO::FETCH_ASSOC);
            if (!$hc) {
                throw new RuntimeException('Hoja de campo seleccionada no existe.');
            }
            if ($hc['estado'] === 'anulada') {
                throw new RuntimeException("La hoja de campo {$hc['codigo_formato']} #{$hc['numero']} está anulada.");
            }
            // Idempotente si ya está debitada para esta misma hoja de solicitud
            if ($hc['estado'] === 'utilizada' && (int)$hc['id_hoja_solicitud'] !== $idHojaSolicitud) {
                throw new RuntimeException("La hoja de campo {$hc['codigo_formato']} #{$hc['numero']} ya fue utilizada en otra solicitud.");
            }

            $tecEfectivo = ($idTecnico && $idTecnico > 0) ? $idTecnico : ($hc['id_tecnico'] ? (int)$hc['id_tecnico'] : null);

            $db->prepare("
                UPDATE hojas_campo
                SET estado = 'utilizada', id_os = :os, id_hoja_solicitud = :hs,
                    id_detalle_hoja = COALESCE(:det, id_detalle_hoja),
                    id_tecnico = COALESCE(:tec, id_tecnico),
                    fecha_uso = COALESCE(fecha_uso, NOW()),
                    estado_registro = 'completo'
                WHERE id = :id
            ")->execute([
                'os' => $idOs > 0 ? $idOs : null,
                'hs' => $idHojaSolicitud > 0 ? $idHojaSolicitud : null,
                'det' => $idDetalleHoja > 0 ? $idDetalleHoja : null,
                'tec' => $tecEfectivo,
                'id' => $idHojaCampo,
            ]);

            if ($hc['estado'] !== 'utilizada') {
                $db->prepare("
                    INSERT INTO hojas_campo_movimientos
                        (id_hoja_campo, tipo, id_bodega_origen, id_tecnico_origen, id_os, id_hoja_solicitud, observaciones, usuario_id)
                    VALUES
                        (:id_hc, 'uso', :bo, :to, :os, :hs, 'Débito automático desde RT-FM-13', :uid)
                ")->execute([
                    'id_hc' => $idHojaCampo,
                    'bo' => $hc['id_bodega'],
                    'to' => $tecEfectivo,
                    'os' => $idOs > 0 ? $idOs : null,
                    'hs' => $idHojaSolicitud > 0 ? $idHojaSolicitud : null,
                    'uid' => $usuarioId > 0 ? $usuarioId : null,
                ]);
            }

            if ($idDetalleHoja > 0) {
                $db->prepare("UPDATE hojas_solicitud_detalles SET id_hoja_campo = :hc, hoja_campo_no_aplica = 0, id_tecnico_campo = COALESCE(:tec, id_tecnico_campo) WHERE id = :id")
                    ->execute(['hc' => $idHojaCampo, 'tec' => $tecEfectivo, 'id' => $idDetalleHoja]);
            }

            if ($transPropia && $db->inTransaction()) $db->commit();

            return ['id_hoja_campo' => $idHojaCampo, 'codigo_formato' => $hc['codigo_formato'], 'numero' => (int)$hc['numero']];
        } catch (Throwable $e) {
            if ($transPropia && $db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /**
     * Detecta alertas de control documental (HDC-04):
     * - huecos: consecutivos faltantes/saltados por formato y técnico
     * - sin_uso: hojas asignadas con más de $diasSinUso días sin utilizarse
     * - retenidas_proyecto_cerrado: hojas asignadas a O/S ya cerradas/finalizadas
     * - registro_pendiente: hojas con estado_registro = 'pendiente'
     */
    public function detectarAlertasYConsecutivosFaltantes(int $diasSinUso = 15): array
    {
        // 1. Huecos / consecutivos saltados por (codigo_formato, id_tecnico)
        $huecos = [];
        $rows = $this->db->query("
            SELECT hc.id, hc.codigo_formato, hc.numero, hc.estado, hc.id_tecnico, COALESCE(t.nombre, 'Sin técnico') AS tecnico_nombre
            FROM hojas_campo hc
            LEFT JOIN tecnicos t ON t.id = hc.id_tecnico
            WHERE hc.id_tecnico IS NOT NULL
            ORDER BY hc.codigo_formato ASC, hc.id_tecnico ASC, hc.numero ASC
        ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $porGrupo = [];
        foreach ($rows as $r) {
            $k = $r['codigo_formato'] . '|' . (int)$r['id_tecnico'];
            $porGrupo[$k][] = $r;
        }
        foreach ($porGrupo as $grupo) {
            $maxUsado = 0;
            foreach ($grupo as $r) {
                if (in_array($r['estado'], ['utilizada', 'anulada'], true) && (int)$r['numero'] > $maxUsado) {
                    $maxUsado = (int)$r['numero'];
                }
            }
            if ($maxUsado > 0) {
                foreach ($grupo as $r) {
                    if ($r['estado'] === 'asignada' && (int)$r['numero'] < $maxUsado) {
                        $huecos[] = [
                            'id_hoja_campo' => (int)$r['id'],
                            'codigo_formato' => $r['codigo_formato'],
                            'numero' => (int)$r['numero'],
                            'max_usado' => $maxUsado,
                            'tecnico_nombre' => $r['tecnico_nombre'],
                            'motivo' => "Consecutivo #{$r['numero']} saltado (ya se utilizó hasta #{$maxUsado})",
                        ];
                    }
                }
            }
        }

        // 2. Hojas asignadas sin uso > $diasSinUso días
        $stSinUso = $this->db->prepare("
            SELECT hc.id, hc.codigo_formato, hc.numero, hc.fecha_asignacion,
                   DATEDIFF(NOW(), hc.fecha_asignacion) AS dias_asignada,
                   COALESCE(t.nombre, 'Sin técnico') AS tecnico_nombre,
                   COALESCE(os.codigo_os, '-') AS codigo_os
            FROM hojas_campo hc
            LEFT JOIN tecnicos t ON t.id = hc.id_tecnico
            LEFT JOIN ordenes_servicio os ON os.id = hc.id_os
            WHERE hc.estado = 'asignada' AND hc.fecha_asignacion IS NOT NULL
              AND DATEDIFF(NOW(), hc.fecha_asignacion) > :dias
            ORDER BY dias_asignada DESC
        ");
        $stSinUso->execute(['dias' => $diasSinUso]);
        $sinUso = $stSinUso->fetchAll(PDO::FETCH_ASSOC) ?: [];

        // 3. Hojas retenidas en proyectos / O/S ya cerrados o finalizados
        $retenidas = $this->db->query("
            SELECT hc.id, hc.codigo_formato, hc.numero, COALESCE(t.nombre, 'Sin técnico') AS tecnico_nombre,
                   os.codigo_os, os.estado AS estado_os
            FROM hojas_campo hc
            JOIN ordenes_servicio os ON os.id = hc.id_os
            LEFT JOIN tecnicos t ON t.id = hc.id_tecnico
            WHERE hc.estado = 'asignada' AND os.estado IN ('Finalizado', 'Cerrado', 'Archivado')
            ORDER BY hc.id DESC
        ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

        // 4. Hojas con estado_registro pendiente
        $pendientesReg = $this->db->query("
            SELECT hc.id, hc.codigo_formato, hc.numero, hc.estado, COALESCE(t.nombre, 'Sin técnico') AS tecnico_nombre
            FROM hojas_campo hc
            LEFT JOIN tecnicos t ON t.id = hc.id_tecnico
            WHERE hc.estado_registro = 'pendiente'
            ORDER BY hc.id DESC
        ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return [
            'huecos' => $huecos,
            'sin_uso' => $sinUso,
            'retenidas_proyecto_cerrado' => $retenidas,
            'registro_pendiente' => $pendientesReg,
            'total_alertas' => count($huecos) + count($sinUso) + count($retenidas) + count($pendientesReg),
        ];
    }

    public function obtenerResumenPorFormato(): array
    {
        return $this->db->query("
            SELECT codigo_formato,
                   COUNT(*) AS total,
                   SUM(estado = 'disponible') AS disponibles,
                   SUM(estado = 'asignada') AS asignadas,
                   SUM(estado = 'utilizada') AS utilizadas,
                   SUM(estado = 'anulada') AS anuladas
            FROM hojas_campo
            GROUP BY codigo_formato
            ORDER BY codigo_formato ASC
        ")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function listarHojas(array $filtros = []): array
    {
        $sql = "
            SELECT hc.*, COALESCE(t.nombre, 'Bodega Central') AS tecnico_nombre,
                   COALESCE(eb.nombre, 'LAB-CENTRAL') AS bodega_nombre,
                   os.codigo_os, os.nombre_proyecto,
                   hs.numero_registro AS rtfm13_numero,
                   hsd.codigo_muestra
            FROM hojas_campo hc
            LEFT JOIN tecnicos t ON t.id = hc.id_tecnico
            LEFT JOIN equipos_bodegas eb ON eb.id = hc.id_bodega
            LEFT JOIN ordenes_servicio os ON os.id = hc.id_os
            LEFT JOIN hojas_solicitud hs ON hs.id = hc.id_hoja_solicitud
            LEFT JOIN hojas_solicitud_detalles hsd ON hsd.id = hc.id_detalle_hoja
        ";
        $where = [];
        $params = [];
        if (!empty($filtros['codigo_formato'])) {
            $where[] = "hc.codigo_formato = :fmt";
            $params['fmt'] = trim((string)$filtros['codigo_formato']);
        }
        if (!empty($filtros['estado'])) {
            $where[] = "hc.estado = :est";
            $params['est'] = trim((string)$filtros['estado']);
        }
        if (!empty($filtros['id_tecnico'])) {
            $where[] = "hc.id_tecnico = :tec";
            $params['tec'] = (int)$filtros['id_tecnico'];
        }
        if (!empty($filtros['desde'])) {
            $where[] = "DATE(hc.actualizado_en) >= :desde";
            $params['desde'] = trim((string)$filtros['desde']);
        }
        if (!empty($filtros['hasta'])) {
            $where[] = "DATE(hc.actualizado_en) <= :hasta";
            $params['hasta'] = trim((string)$filtros['hasta']);
        }
        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY hc.codigo_formato ASC, hc.numero DESC LIMIT 300';
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function obtenerDisponiblesParaTecnico(?int $idTecnico = null): array
    {
        $sql = "SELECT hc.id, hc.codigo_formato, hc.numero, hc.estado, hc.id_tecnico,
                       COALESCE(t.nombre, 'Bodega') AS tecnico_nombre
                FROM hojas_campo hc
                LEFT JOIN tecnicos t ON t.id = hc.id_tecnico
                WHERE hc.estado IN ('disponible','asignada','devuelta')";
        $params = [];
        if ($idTecnico && $idTecnico > 0) {
            $sql .= " AND (hc.id_tecnico = :tec OR hc.id_tecnico IS NULL)";
            $params['tec'] = $idTecnico;
        }
        $sql .= " ORDER BY (hc.estado = 'asignada') DESC, (hc.id_tecnico IS NULL) ASC, hc.codigo_formato ASC, hc.numero ASC LIMIT 300";
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Sincroniza la tabla `tecnicos` con los usuarios reales activos que tienen rol Técnico / Laboratorio
     * (id_rol = 6 o nombre de rol que contenga "técnico"/"tecnico"/"laboratorio"), ocultando registros "(Demo)".
     * Devuelve la lista oficial de técnicos reales activos listos para RT-FM-13, Hojas de Campo y Laboratorio.
     */
    public static function sincronizarTecnicosRealesDesdeUsuarios(PDO $db): array
    {
        try {
            $usuariosTec = $db->query("
                SELECT u.id, u.nombre, u.email, u.id_rol, COALESCE(r.nombre, '') AS rol_nombre
                FROM usuarios u
                LEFT JOIN roles r ON r.id = u.id_rol
                WHERE u.activo = 1
                  AND (
                      u.id_rol = 6
                      OR LOWER(COALESCE(r.nombre, '')) LIKE '%tecnic%'
                      OR LOWER(COALESCE(r.nombre, '')) LIKE '%técnic%'
                      OR LOWER(COALESCE(r.nombre, '')) LIKE '%laboratorio%'
                  )
                ORDER BY u.nombre ASC
            ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $bodegaDefault = (int)$db->query("SELECT id FROM equipos_bodegas WHERE codigo = 'LAB-CENTRAL' LIMIT 1")->fetchColumn() ?: null;

            $stByUid = $db->prepare("SELECT id, nombre FROM tecnicos WHERE id_usuario = :uid LIMIT 1");
            $stByNom = $db->prepare("SELECT id, id_usuario FROM tecnicos WHERE id_usuario IS NULL AND LOWER(TRIM(nombre)) = LOWER(TRIM(:nom)) LIMIT 1");
            $stUpd = $db->prepare("UPDATE tecnicos SET nombre = :nom, id_usuario = :uid, activo = 1 WHERE id = :id");
            $stIns = $db->prepare("INSERT INTO tecnicos (nombre, id_usuario, id_bodega_custodia, cargo, activo) VALUES (:nom, :uid, :bod, :cargo, 1)");

            $idsUsuariosReales = [];
            foreach ($usuariosTec as $u) {
                $uid = (int)$u['id'];
                $nom = trim((string)$u['nombre']);
                if ($uid <= 0 || $nom === '') {
                    continue;
                }
                $idsUsuariosReales[] = $uid;
                $stByUid->execute(['uid' => $uid]);
                $exUid = $stByUid->fetch(PDO::FETCH_ASSOC);
                if ($exUid) {
                    $stUpd->execute(['nom' => $nom, 'uid' => $uid, 'id' => (int)$exUid['id']]);
                    continue;
                }
                $stByNom->execute(['nom' => $nom]);
                $exNom = $stByNom->fetch(PDO::FETCH_ASSOC);
                if ($exNom) {
                    $stUpd->execute(['nom' => $nom, 'uid' => $uid, 'id' => (int)$exNom['id']]);
                    continue;
                }
                $stIns->execute([
                    'nom' => $nom,
                    'uid' => $uid,
                    'bod' => $bodegaDefault,
                    'cargo' => trim((string)($u['rol_nombre'] ?? '')) ?: 'Técnico de Laboratorio',
                ]);
            }

            // Desactivar únicamente técnicos demo ficticios si no están vinculados a ningún usuario real
            $db->exec("UPDATE tecnicos SET activo = 0 WHERE id_usuario IS NULL AND nombre LIKE '%(Demo)%'");

            // Devolver técnicos reales: priorizando todos los vinculados a usuarios activos con rol Técnico/Laboratorio
            // (o técnicos reales no-demo sin usuario que ya existan activos, ej. registros históricos o de pruebas)
            if (!empty($idsUsuariosReales)) {
                $ph = implode(',', array_fill(0, count($idsUsuariosReales), '?'));
                $stList = $db->prepare("
                    SELECT t.id, t.nombre, t.id_usuario, t.id_bodega_custodia, t.cargo,
                           u.email AS usuario_email, r.nombre AS rol_nombre
                    FROM tecnicos t
                    INNER JOIN usuarios u ON u.id = t.id_usuario AND u.activo = 1
                    LEFT JOIN roles r ON r.id = u.id_rol
                    WHERE t.activo = 1 AND t.id_usuario IN ({$ph})
                    ORDER BY t.nombre ASC
                ");
                $stList->execute($idsUsuariosReales);
                $reales = $stList->fetchAll(PDO::FETCH_ASSOC) ?: [];
                if (!empty($reales)) {
                    return $reales;
                }
            }
        } catch (Throwable $e) {
            // Fallback seguro si alguna tabla/columna auxiliar no existe en un entorno mínimo
        }

        return $db->query("SELECT id, nombre, id_usuario, id_bodega_custodia, cargo FROM tecnicos WHERE activo = 1 AND nombre NOT LIKE '%(Demo)%' ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Resumen de custodia de hojas de campo agrupado por técnico real activo.
     */
    public function obtenerResumenPorTecnico(): array
    {
        $reales = self::sincronizarTecnicosRealesDesdeUsuarios($this->db);
        $idsReales = array_values(array_filter(array_map(static fn(array $r): int => (int)($r['id'] ?? 0), $reales), static fn(int $v): bool => $v > 0));

        // Incluir también cualquier técnico activo que ya tenga hojas asignadas/utilizadas
        $whereExtra = !empty($idsReales)
            ? ("(t.id IN (" . implode(',', $idsReales) . ") OR hc.id IS NOT NULL)")
            : "t.nombre NOT LIKE '%(Demo)%'";

        return $this->db->query("
            SELECT t.id, t.nombre, t.id_usuario, u.nombre AS usuario_nombre,
                   COALESCE(SUM(hc.estado = 'asignada'), 0) AS disponibles,
                   COALESCE(SUM(hc.estado = 'utilizada'), 0) AS utilizadas,
                   COALESCE(SUM(hc.estado = 'anulada'), 0) AS anuladas,
                   MIN(CASE WHEN hc.estado = 'asignada' THEN hc.numero END) AS proximo_numero
            FROM tecnicos t
            LEFT JOIN usuarios u ON u.id = t.id_usuario
            LEFT JOIN hojas_campo hc ON hc.id_tecnico = t.id
            WHERE t.activo = 1 AND {$whereExtra}
            GROUP BY t.id, t.nombre, t.id_usuario, u.nombre
            ORDER BY disponibles DESC, t.nombre ASC
        ")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Vincula (o desvincula) un usuario del sistema con un registro de técnico en custodia de hojas de campo.
     */
    public function vincularUsuarioATecnico(int $idTecnico, ?int $idUsuario): void
    {
        if ($idTecnico <= 0) {
            throw new RuntimeException('Técnico inválido.');
        }
        $uid = ($idUsuario !== null && $idUsuario > 0) ? $idUsuario : null;
        if ($uid !== null) {
            $this->db->prepare("UPDATE tecnicos SET id_usuario = NULL WHERE id_usuario = :uid AND id != :tid")
                ->execute(['uid' => $uid, 'tid' => $idTecnico]);
        }
        $this->db->prepare("UPDATE tecnicos SET id_usuario = :uid WHERE id = :tid")
            ->execute(['uid' => $uid, 'tid' => $idTecnico]);
    }

    /**
     * Resuelve el técnico activo en Laboratorio para el usuario autenticado:
     * 1) Técnico seleccionado explícitamente (POST o sesión)
     * 2) Vínculo directo tecnicos.id_usuario = usuario_id
     * 3) Coincidencia por nombre o primer nombre entre usuario y técnico
     * 4) Técnico con hojas actualmente asignadas (prioriza el que tiene hojas disponibles)
     */
    public static function resolverTecnicoParaUsuario(
        PDO $db,
        int $usuarioId = 0,
        string $usuarioNombre = '',
        int $idTecnicoPreferido = 0,
        string $nombreTecnicoHoja = ''
    ): ?array {
        self::sincronizarTecnicosRealesDesdeUsuarios($db);

        if ($idTecnicoPreferido > 0) {
            $st = $db->prepare("SELECT id, nombre, id_usuario FROM tecnicos WHERE id = :id AND activo = 1 LIMIT 1");
            $st->execute(['id' => $idTecnicoPreferido]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $row['vinculo_directo'] = ($usuarioId > 0 && (int)($row['id_usuario'] ?? 0) === $usuarioId);
                return $row;
            }
        }

        if ($usuarioId > 0) {
            $st = $db->prepare("SELECT id, nombre, id_usuario FROM tecnicos WHERE id_usuario = :uid AND activo = 1 LIMIT 1");
            $st->execute(['uid' => $usuarioId]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $row['vinculo_directo'] = true;
                return $row;
            }
        }

        $buscarPorNombre = static function (PDO $dbIn, string $nomRaw): ?array {
            $nomTrim = trim($nomRaw);
            if ($nomTrim === '') return null;
            $nomLower = mb_strtolower($nomTrim, 'UTF-8');
            $primerNombre = explode(' ', $nomLower)[0] ?? '';
            $tecs = $dbIn->query("SELECT id, nombre, id_usuario FROM tecnicos WHERE activo = 1 AND nombre NOT LIKE '%(Demo)%' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($tecs as $t) {
                $tLower = mb_strtolower(trim((string)$t['nombre']), 'UTF-8');
                $tPrimer = explode(' ', $tLower)[0] ?? '';
                if ($tLower === $nomLower || (mb_strlen($primerNombre, 'UTF-8') >= 3 && $tPrimer === $primerNombre)) {
                    return $t;
                }
            }
            return null;
        };

        $matchUsr = $buscarPorNombre($db, $usuarioNombre);
        if ($matchUsr !== null) {
            $matchUsr['vinculo_directo'] = true;
            return $matchUsr;
        }

        // Si en RT-FM-13 se asignó un técnico concreto a la hoja, priorizarlo cuando el usuario actual no tiene vínculo directo
        $matchHoja = $buscarPorNombre($db, $nombreTecnicoHoja);
        if ($matchHoja !== null) {
            $matchHoja['vinculo_directo'] = false;
            return $matchHoja;
        }

        // Fallback práctico: técnico con hojas actualmente asignadas (para que al instante se vea el saldo disponible)
        $rowConHojas = $db->query("
            SELECT t.id, t.nombre, t.id_usuario, COUNT(hc.id) AS cnt_asig
            FROM tecnicos t
            JOIN hojas_campo hc ON hc.id_tecnico = t.id AND hc.estado = 'asignada'
            WHERE t.activo = 1
            GROUP BY t.id, t.nombre, t.id_usuario
            ORDER BY cnt_asig DESC, t.id ASC
            LIMIT 1
        ")->fetch(PDO::FETCH_ASSOC);
        if ($rowConHojas) {
            $rowConHojas['vinculo_directo'] = false;
            return $rowConHojas;
        }

        return null;
    }

    /**
     * Obtiene el saldo y detalle de hojas de campo disponibles/utilizadas del técnico para mostrar en Laboratorio.
     */
    public static function obtenerResumenHojasTecnico(
        PDO $db,
        int $usuarioId = 0,
        string $usuarioNombre = '',
        int $idTecnicoPreferido = 0,
        string $nombreTecnicoHoja = ''
    ): array {
        $tecnico = self::resolverTecnicoParaUsuario($db, $usuarioId, $usuarioNombre, $idTecnicoPreferido, $nombreTecnicoHoja);
        $idTecnico = $tecnico ? (int)$tecnico['id'] : 0;

        $realesTec = self::sincronizarTecnicosRealesDesdeUsuarios($db);
        $idsReales = array_values(array_filter(array_map(static fn(array $r): int => (int)($r['id'] ?? 0), $realesTec), static fn(int $v): bool => $v > 0));
        $filtroReales = !empty($idsReales)
            ? ("(t.id IN (" . implode(',', $idsReales) . ") OR hc.id IS NOT NULL)")
            : "t.nombre NOT LIKE '%(Demo)%'";

        $todosTecnicos = $db->query("
            SELECT t.id, t.nombre, t.id_usuario,
                   COALESCE(SUM(hc.estado = 'asignada'), 0) AS disponibles,
                   COALESCE(SUM(hc.estado = 'utilizada'), 0) AS utilizadas
            FROM tecnicos t
            LEFT JOIN hojas_campo hc ON hc.id_tecnico = t.id
            WHERE t.activo = 1 AND {$filtroReales}
            GROUP BY t.id, t.nombre, t.id_usuario
            ORDER BY disponibles DESC, t.nombre ASC
        ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $disponibles = 0;
        $utilizadas = 0;
        $proximaHoja = null;
        $porFormato = [];
        $hojasAsignadas = [];

        if ($idTecnico > 0) {
            $stCnt = $db->prepare("
                SELECT codigo_formato,
                       SUM(estado = 'asignada') AS disponibles,
                       SUM(estado = 'utilizada') AS utilizadas,
                       MIN(CASE WHEN estado = 'asignada' THEN numero END) AS min_disp,
                       MAX(CASE WHEN estado = 'asignada' THEN numero END) AS max_disp
                FROM hojas_campo
                WHERE id_tecnico = :tec
                GROUP BY codigo_formato
                ORDER BY codigo_formato ASC
            ");
            $stCnt->execute(['tec' => $idTecnico]);
            $porFormato = $stCnt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($porFormato as $pf) {
                $disponibles += (int)$pf['disponibles'];
                $utilizadas += (int)$pf['utilizadas'];
            }

            $stList = $db->prepare("
                SELECT id, codigo_formato, numero, estado, id_os, fecha_asignacion
                FROM hojas_campo
                WHERE id_tecnico = :tec AND estado = 'asignada'
                ORDER BY codigo_formato ASC, numero ASC
                LIMIT 50
            ");
            $stList->execute(['tec' => $idTecnico]);
            $hojasAsignadas = $stList->fetchAll(PDO::FETCH_ASSOC) ?: [];
            if (!empty($hojasAsignadas)) {
                $proximaHoja = $hojasAsignadas[0];
            }
        }

        return [
            'tecnico' => $tecnico,
            'id_tecnico' => $idTecnico,
            'tecnico_nombre' => $tecnico ? (string)$tecnico['nombre'] : '',
            'vinculo_directo' => $tecnico ? !empty($tecnico['vinculo_directo']) : false,
            'disponibles' => $disponibles,
            'utilizadas' => $utilizadas,
            'proxima_hoja' => $proximaHoja,
            'por_formato' => $porFormato,
            'hojas_asignadas' => $hojasAsignadas,
            'todos_tecnicos' => $todosTecnicos,
        ];
    }

    /**
     * Construye una clave única y estable por lote/sub-lote ensayado en Laboratorio para garantizar 1 hoja por lote (idempotente).
     */
    public static function construirClaveLoteLaboratorio(
        int $idHoja,
        int $idDetalle = 0,
        string $fechaLote = '',
        string $loteKey = ''
    ): string {
        $loteKeyClean = preg_replace('/[^A-Za-z0-9:_-]/', '', trim($loteKey));
        if ($loteKeyClean !== '') {
            return 'H' . $idHoja . '-K-' . substr($loteKeyClean, 0, 48);
        }
        $fechaClean = preg_replace('/[^0-9-]/', '', substr(trim($fechaLote), 0, 10));
        if ($fechaClean !== '') {
            return 'H' . $idHoja . '-D' . $idDetalle . '-F' . $fechaClean;
        }
        return 'H' . $idHoja . '-D' . $idDetalle . '-ALL';
    }

    /**
     * Consulta si un lote de Laboratorio ya tiene una hoja de campo descontada.
     */
    public static function obtenerHojaUsadaEnLote(PDO $db, string $claveLote): ?array
    {
        if (trim($claveLote) === '') {
            return null;
        }
        $st = $db->prepare("
            SELECT hc.id AS id_hoja_campo, hc.codigo_formato, hc.numero, hc.estado, hc.fecha_uso,
                   COALESCE(t.nombre, 'Sin técnico') AS tecnico_nombre,
                   m.observaciones
            FROM hojas_campo_movimientos m
            JOIN hojas_campo hc ON hc.id = m.id_hoja_campo
            LEFT JOIN tecnicos t ON t.id = COALESCE(m.id_tecnico_origen, hc.id_tecnico)
            WHERE m.tipo = 'uso' AND m.observaciones LIKE :tag
            ORDER BY m.id DESC
            LIMIT 1
        ");
        $st->execute(['tag' => '%[LOTE:' . $claveLote . ']%']);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Verifica si un lote/sub-lote en Laboratorio quedó 100% ensayado (0 probetas pendientes) y, en ese caso,
     * descuenta atómicamente (SELECT ... FOR UPDATE) exactamente 1 hoja de campo asignada al técnico.
     * - Si el lote tiene 5 muestras y solo se ensayaron 2 -> no descuenta todavía.
     * - Al completarse las 5 muestras (o la 1 única muestra de un lote de 1) -> descuenta 1 hoja.
     * - Si se re-ensaya o edita una muestra de un lote que ya consumió su hoja -> idempotente (no descuenta doble).
     */
    public static function evaluarYDebitarHojaAlTerminarLote(PDO $db, array $ctx): array
    {
        $idHoja = (int)($ctx['id_hoja'] ?? 0);
        $idOs = (int)($ctx['id_os'] ?? 0);
        $idDetalle = (int)($ctx['id_detalle'] ?? 0);
        $fechaLote = trim((string)($ctx['fecha_lote'] ?? ''));
        $loteKey = trim((string)($ctx['lote_key'] ?? ''));
        $especimenesIdsLote = array_values(array_unique(array_filter(
            array_map('intval', is_array($ctx['especimenes_ids_lote'] ?? null) ? $ctx['especimenes_ids_lote'] : []),
            static fn(int $v): bool => $v > 0
        )));
        $idTecnicoPref = (int)($ctx['id_tecnico'] ?? 0);
        $idHojaCampoPref = (int)($ctx['id_hoja_campo_preferida'] ?? 0);
        $usuarioId = (int)($ctx['usuario_id'] ?? 0);
        $usuarioNombre = trim((string)($ctx['usuario_nombre'] ?? ''));

        if ($idHoja <= 0 && empty($especimenesIdsLote)) {
            return ['descontada' => false, 'lote_completo' => false, 'motivo' => 'sin_lote'];
        }

        if ($idOs <= 0 && $idHoja > 0) {
            try {
                $stOs = $db->prepare("SELECT id_os FROM hojas_solicitud WHERE id = :hid LIMIT 1");
                $stOs->execute(['hid' => $idHoja]);
                $idOs = (int)$stOs->fetchColumn();
            } catch (Throwable $e) {
            }
        }

        $claveLote = self::construirClaveLoteLaboratorio($idHoja, $idDetalle, $fechaLote, $loteKey);

        // 1. Verificar idempotencia: si este lote ya descontó una hoja, no volver a descontar
        $yaUsada = self::obtenerHojaUsadaEnLote($db, $claveLote);
        if ($yaUsada !== null) {
            return [
                'descontada' => false,
                'ya_descontada' => true,
                'lote_completo' => true,
                'clave_lote' => $claveLote,
                'hoja' => $yaUsada,
            ];
        }

        // 2. Determinar si el lote/sub-lote ya quedó completamente ensayado
        $totalActivos = 0;
        $totalEnsayados = 0;

        if (!empty($especimenesIdsLote)) {
            $ph = implode(',', array_fill(0, count($especimenesIdsLote), '?'));
            $stCnt = $db->prepare("
                SELECT COUNT(*) AS total, SUM(e.estado = 'ensayado') AS ensayados
                FROM especimenes e
                JOIN recepcion_muestras rm ON rm.id = e.muestra_id
                WHERE e.id IN ({$ph})
                  AND COALESCE(e.estado, '') != 'anulado'
                  AND COALESCE(rm.estado, '') != 'Anulada'
            ");
            $stCnt->execute($especimenesIdsLote);
            $rCnt = $stCnt->fetch(PDO::FETCH_ASSOC) ?: [];
            $totalActivos = (int)($rCnt['total'] ?? 0);
            $totalEnsayados = (int)($rCnt['ensayados'] ?? 0);
        } elseif ($idHoja > 0) {
            if ($fechaLote !== '') {
                $paramsF = ['hid' => $idHoja, 'fl' => substr($fechaLote, 0, 10)];
                $sqlDet = '';
                if ($idDetalle > 0) {
                    $sqlDet = " AND (rm.id_detalle_cotizacion = :did OR rm.id_detalle_cotizacion IS NULL)";
                    $paramsF['did'] = $idDetalle;
                }
                $stCntF = $db->prepare("
                    SELECT COUNT(DISTINCT e.id) AS total,
                           COUNT(DISTINCT CASE WHEN e.estado = 'ensayado' THEN e.id END) AS ensayados
                    FROM especimenes e
                    JOIN recepcion_muestras rm ON rm.id = e.muestra_id
                    LEFT JOIN plan_rotura_asignaciones pra ON pra.especimen_id = e.id
                    LEFT JOIN plan_rotura_edades pre ON pre.id = pra.plan_edad_id
                    WHERE rm.id_hoja = :hid
                      AND COALESCE(e.estado, '') != 'anulado'
                      AND COALESCE(rm.estado, '') != 'Anulada'
                      AND DATE(pre.fecha_programada) = :fl
                      {$sqlDet}
                ");
                $stCntF->execute($paramsF);
                $rCntF = $stCntF->fetch(PDO::FETCH_ASSOC) ?: [];
                $totalActivos = (int)($rCntF['total'] ?? 0);
                $totalEnsayados = (int)($rCntF['ensayados'] ?? 0);
            }
            if ($totalActivos <= 0) {
                $paramsAll = ['hid' => $idHoja];
                $sqlDetAll = '';
                if ($idDetalle > 0) {
                    $sqlDetAll = " AND (rm.id_detalle_cotizacion = :did OR rm.id_detalle_cotizacion IS NULL)";
                    $paramsAll['did'] = $idDetalle;
                }
                $stCntAll = $db->prepare("
                    SELECT COUNT(DISTINCT e.id) AS total,
                           COUNT(DISTINCT CASE WHEN e.estado = 'ensayado' THEN e.id END) AS ensayados
                    FROM especimenes e
                    JOIN recepcion_muestras rm ON rm.id = e.muestra_id
                    WHERE rm.id_hoja = :hid
                      AND COALESCE(e.estado, '') != 'anulado'
                      AND COALESCE(rm.estado, '') != 'Anulada'
                      {$sqlDetAll}
                ");
                $stCntAll->execute($paramsAll);
                $rCntAll = $stCntAll->fetch(PDO::FETCH_ASSOC) ?: [];
                $totalActivos = (int)($rCntAll['total'] ?? 0);
                $totalEnsayados = (int)($rCntAll['ensayados'] ?? 0);
            }
        }

        if ($totalActivos <= 0 || $totalEnsayados < $totalActivos) {
            return [
                'descontada' => false,
                'lote_completo' => false,
                'clave_lote' => $claveLote,
                'total' => $totalActivos,
                'ensayados' => $totalEnsayados,
                'pendientes' => max(0, $totalActivos - $totalEnsayados),
            ];
        }

        // 3. Lote completado -> descontar exactamente 1 hoja asignada al técnico (FOR UPDATE)
        $nombreTecHoja = trim((string)($ctx['nombre_tecnico_hoja'] ?? ''));
        if ($nombreTecHoja === '' && $idHoja > 0) {
            try {
                $stNomH = $db->prepare("SELECT nombre_persona_toma_muestra FROM hojas_solicitud WHERE id = :hid LIMIT 1");
                $stNomH->execute(['hid' => $idHoja]);
                $nombreTecHoja = trim((string)$stNomH->fetchColumn());
            } catch (Throwable $e) {
            }
        }
        $tecnico = self::resolverTecnicoParaUsuario($db, $usuarioId, $usuarioNombre, $idTecnicoPref, $nombreTecHoja);
        $idTecnico = $tecnico ? (int)$tecnico['id'] : 0;
        $tecnicoNombre = $tecnico ? (string)$tecnico['nombre'] : '';

        $transPropia = !$db->inTransaction();
        if ($transPropia) {
            $db->beginTransaction();
        }
        try {
            // Doble chequeo idempotente dentro de la transacción
            $yaUsadaTx = self::obtenerHojaUsadaEnLote($db, $claveLote);
            if ($yaUsadaTx !== null) {
                if ($transPropia && $db->inTransaction()) $db->commit();
                return [
                    'descontada' => false,
                    'ya_descontada' => true,
                    'lote_completo' => true,
                    'clave_lote' => $claveLote,
                    'hoja' => $yaUsadaTx,
                ];
            }

            $hc = null;
            if ($idHojaCampoPref > 0) {
                $stPref = $db->prepare("SELECT * FROM hojas_campo WHERE id = :id AND estado IN ('asignada','disponible','devuelta') FOR UPDATE");
                $stPref->execute(['id' => $idHojaCampoPref]);
                $hc = $stPref->fetch(PDO::FETCH_ASSOC) ?: null;
            }
            if (!$hc && $idTecnico > 0) {
                $stNext = $db->prepare("
                    SELECT * FROM hojas_campo
                    WHERE id_tecnico = :tec AND estado = 'asignada'
                    ORDER BY codigo_formato ASC, numero ASC
                    LIMIT 1
                    FOR UPDATE
                ");
                $stNext->execute(['tec' => $idTecnico]);
                $hc = $stNext->fetch(PDO::FETCH_ASSOC) ?: null;
            }

            if (!$hc) {
                if ($transPropia && $db->inTransaction()) $db->commit();
                return [
                    'descontada' => false,
                    'lote_completo' => true,
                    'sin_hojas_disponibles' => true,
                    'clave_lote' => $claveLote,
                    'tecnico_id' => $idTecnico,
                    'tecnico_nombre' => $tecnicoNombre,
                    'restantes' => 0,
                ];
            }

            $idHcUsar = (int)$hc['id'];
            $tecFinal = $idTecnico > 0 ? $idTecnico : (!empty($hc['id_tecnico']) ? (int)$hc['id_tecnico'] : null);
            $obsUso = "Consumo automático en Laboratorio al completar lote [LOTE:{$claveLote}] ({$totalActivos} muestra(s))";

            $db->prepare("
                UPDATE hojas_campo
                SET estado = 'utilizada',
                    id_os = COALESCE(:os, id_os),
                    id_hoja_solicitud = COALESCE(:hs, id_hoja_solicitud),
                    id_tecnico = COALESCE(:tec, id_tecnico),
                    fecha_uso = NOW(),
                    estado_registro = 'completo'
                WHERE id = :id
            ")->execute([
                'os' => $idOs > 0 ? $idOs : null,
                'hs' => $idHoja > 0 ? $idHoja : null,
                'tec' => $tecFinal,
                'id' => $idHcUsar,
            ]);

            $db->prepare("
                INSERT INTO hojas_campo_movimientos
                    (id_hoja_campo, tipo, id_bodega_origen, id_tecnico_origen, id_os, id_hoja_solicitud, observaciones, usuario_id)
                VALUES
                    (:id_hc, 'uso', :bo, :to, :os, :hs, :obs, :uid)
            ")->execute([
                'id_hc' => $idHcUsar,
                'bo' => $hc['id_bodega'],
                'to' => $tecFinal,
                'os' => $idOs > 0 ? $idOs : null,
                'hs' => $idHoja > 0 ? $idHoja : null,
                'obs' => $obsUso,
                'uid' => $usuarioId > 0 ? $usuarioId : null,
            ]);

            $restantes = 0;
            if ($tecFinal !== null && $tecFinal > 0) {
                $stRest = $db->prepare("SELECT COUNT(*) FROM hojas_campo WHERE id_tecnico = :tec AND estado = 'asignada'");
                $stRest->execute(['tec' => $tecFinal]);
                $restantes = (int)$stRest->fetchColumn();
            }

            if ($transPropia && $db->inTransaction()) {
                $db->commit();
            }

            return [
                'descontada' => true,
                'lote_completo' => true,
                'clave_lote' => $claveLote,
                'hoja' => [
                    'id_hoja_campo' => $idHcUsar,
                    'codigo_formato' => (string)$hc['codigo_formato'],
                    'numero' => (int)$hc['numero'],
                    'tecnico_nombre' => $tecnicoNombre,
                ],
                'tecnico_id' => $tecFinal,
                'tecnico_nombre' => $tecnicoNombre,
                'restantes' => $restantes,
                'total_muestras' => $totalActivos,
            ];
        } catch (Throwable $e) {
            if ($transPropia && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
