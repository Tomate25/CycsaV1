<?php

namespace Cycsa\Modulos\Ventas\Modelos;

use Cycsa\Nucleo\ModeloBase;
use PDO;
use Throwable;

class VentaModelo extends ModeloBase {
    public function obtenerOrdenes(string $busqueda = '', string $estado = 'pendientes'): array {
        $tieneFacturas = $this->tablaExiste('facturas');
        $tieneIdFacCxc = $this->columnaExiste('cuentas_por_cobrar', 'id_factura');

        if ($tieneFacturas && $tieneIdFacCxc) {
            $sql = "SELECT os.id, os.codigo_os, os.estado AS estado_os, os.fecha_emision,
                           cot.id AS id_cotizacion, cot.codigo AS cot_codigo, cot.total AS cot_total,
                           cot.condicion_pago, cot.nombre_proyecto,
                           cli.id AS cliente_id, cli.nombre_razon_social AS cliente_nombre,
                           COALESCE(cli.dias_credito, 0) AS cliente_dias_credito,
                           COALESCE(cli.limite_credito, 0) AS cliente_limite_credito,
                           COALESCE(cli.exonerado_impuestos, 0) AS cliente_exonerado,
                           fac.id AS id_factura, fac.serie AS factura_serie, fac.numero AS factura_num_seq,
                           fac.codigo_completo AS factura_codigo_real, fac.estado AS factura_estado_real,
                           cxc.id AS cxc_id, COALESCE(fac.codigo_completo, cxc.factura_numero) AS factura_numero,
                           COALESCE(cxc.monto, fac.total) AS cxc_monto,
                           cxc.saldo, cxc.estado AS estado_pago, COALESCE(fac.fecha_emision, cxc.fecha_emision) AS fecha_factura,
                           COALESCE(cxc.fecha_vencimiento, fac.fecha_vencimiento) AS fecha_vencimiento, cxc.notas
                    FROM ordenes_servicio os
                    JOIN cotizaciones cot ON os.id_cotizacion = cot.id
                    JOIN clientes cli ON cli.id = COALESCE(os.id_cliente_factura, cot.id_cliente_factura, cot.id_cliente)
                    LEFT JOIN facturas fac ON fac.id = (
                        SELECT f2.id FROM facturas f2
                        WHERE f2.id_os = os.id AND f2.estado <> 'anulada'
                        ORDER BY f2.id DESC LIMIT 1
                    )
                    LEFT JOIN cuentas_por_cobrar cxc ON (
                        (fac.id IS NOT NULL AND cxc.id_factura = fac.id)
                        OR (fac.id IS NULL AND cxc.factura_numero = CONCAT('FAC-', cot.codigo))
                    )";
        } else {
            $sql = "SELECT os.id, os.codigo_os, os.estado AS estado_os, os.fecha_emision,
                           cot.id AS id_cotizacion, cot.codigo AS cot_codigo, cot.total AS cot_total,
                           cot.condicion_pago, cot.nombre_proyecto,
                           cli.id AS cliente_id, cli.nombre_razon_social AS cliente_nombre,
                           COALESCE(cli.dias_credito, 0) AS cliente_dias_credito,
                           COALESCE(cli.limite_credito, 0) AS cliente_limite_credito,
                           COALESCE(cli.exonerado_impuestos, 0) AS cliente_exonerado,
                           NULL AS id_factura, NULL AS factura_serie, NULL AS factura_num_seq,
                           NULL AS factura_codigo_real, NULL AS factura_estado_real,
                           cxc.id AS cxc_id, cxc.factura_numero, cxc.monto AS cxc_monto,
                           cxc.saldo, cxc.estado AS estado_pago, cxc.fecha_emision AS fecha_factura,
                           cxc.fecha_vencimiento, cxc.notas
                    FROM ordenes_servicio os
                    JOIN cotizaciones cot ON os.id_cotizacion = cot.id
                    JOIN clientes cli ON cli.id = COALESCE(os.id_cliente_factura, cot.id_cliente_factura, cot.id_cliente)
                    LEFT JOIN cuentas_por_cobrar cxc
                        ON cxc.factura_numero = CONCAT('FAC-', cot.codigo)";
        }

        $where = [];
        $params = [];
        if ($busqueda !== '') {
            $where[] = "(os.codigo_os LIKE :q1 OR cot.codigo LIKE :q2 OR cli.nombre_razon_social LIKE :q3 OR cxc.factura_numero LIKE :q4)";
            $term = '%' . trim($busqueda) . '%';
            $params = ['q1' => $term, 'q2' => $term, 'q3' => $term, 'q4' => $term];
        }

        if ($estado === 'pagadas') {
            $where[] = "cxc.estado = 'Pagado' AND cxc.saldo <= 0.01";
        } elseif ($estado === 'parciales') {
            $where[] = "cxc.estado = 'Parcial' AND cxc.saldo > 0.01";
        } elseif ($estado === 'pendientes') {
            $where[] = "(cxc.id IS NULL OR cxc.estado <> 'Pagado' OR cxc.saldo > 0.01)";
        }

        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY os.id DESC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $ordenes = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($ordenes as &$orden) {
            $orden['factura_numero'] = $orden['factura_numero'] ?: ('FAC-' . $orden['cot_codigo']);
            $orden['monto_factura'] = (float)($orden['cxc_monto'] ?? $orden['cot_total'] ?? 0);
            $orden['saldo'] = $orden['cxc_id'] ? (float)$orden['saldo'] : (float)$orden['cot_total'];
            $orden['estado_pago'] = $orden['estado_pago'] ?: 'Pendiente';
        }
        unset($orden);

        return $ordenes;
    }

    public function obtenerConteos(): array {
        $ordenes = $this->obtenerOrdenes('', 'todas');
        $pagadas = 0;
        $parciales = 0;
        $pendientes = 0;
        foreach ($ordenes as $o) {
            $saldo = (float)$o['saldo'];
            $est = (string)$o['estado_pago'];
            if ($est === 'Pagado' && $saldo <= 0.01) {
                $pagadas++;
            } elseif ($est === 'Parcial' && $saldo > 0.01) {
                $parciales++;
                $pendientes++;
            } else {
                $pendientes++;
            }
        }
        return [
            'todas' => count($ordenes),
            'pendientes' => $pendientes,
            'parciales' => $parciales,
            'pagadas' => $pagadas,
        ];
    }

    public function obtenerFacturasEmitidas(string $busqueda = '', int $limite = 100): array {
        if (!$this->tablaExiste('facturas')) {
            return [];
        }
        $sql = "SELECT f.*, cli.nombre_razon_social AS cliente_nombre, os.codigo_os,
                       cxc.id AS cxc_id, COALESCE(cxc.saldo, 0) AS saldo_actual
                FROM facturas f
                JOIN clientes cli ON cli.id = f.id_cliente
                LEFT JOIN ordenes_servicio os ON os.id = f.id_os
                LEFT JOIN cuentas_por_cobrar cxc ON cxc.id_factura = f.id";
        $params = [];
        if ($busqueda !== '') {
            $sql .= " WHERE f.codigo_completo LIKE :q1 OR cli.nombre_razon_social LIKE :q2 OR os.codigo_os LIKE :q3";
            $term = '%' . trim($busqueda) . '%';
            $params = ['q1' => $term, 'q2' => $term, 'q3' => $term];
        }
        $sql .= " ORDER BY f.id DESC LIMIT " . max(1, min(500, $limite));
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function obtenerBancosActivos(): array {
        $stmt = $this->db->query("SELECT id, banco_nombre, numero_cuenta, moneda, saldo_actual, id_cuenta_contable
                                  FROM bancos_cuentas WHERE activo = 1 ORDER BY banco_nombre ASC");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function tablaExiste(string $tabla): bool {
        try {
            $st = $this->db->query("SHOW TABLES LIKE " . $this->db->quote($tabla));
            return (bool)($st && $st->fetch(PDO::FETCH_NUM));
        } catch (Throwable $e) {
            return false;
        }
    }

    private function columnaExiste(string $tabla, string $col): bool {
        try {
            $st = $this->db->query("SHOW COLUMNS FROM `{$tabla}` LIKE " . $this->db->quote($col));
            return (bool)($st && $st->fetch(PDO::FETCH_ASSOC));
        } catch (Throwable $e) {
            return false;
        }
    }
}
