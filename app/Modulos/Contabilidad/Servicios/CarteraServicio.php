<?php

declare(strict_types=1);

namespace Cycsa\Modulos\Contabilidad\Servicios;

use Cycsa\Modulos\Reportes\Servicios\ExportadorExcelXlsx;
use PDO;
use Throwable;

/**
 * Servicio del Informe de Cartera CYCSA (F4: CAR-01 y CAR-02).
 * - Exclusivamente en Córdobas (C$), sin columnas USD.
 * - Fecha de corte configurable: calcula abonos reales desde `cxc_abonos` hasta la fecha de corte.
 * - Agrupación por vendedor, con serie, factura, cliente, fecha emisión, plazo, vencimiento, días vencidos,
 *   monto original, abonos al corte y saldo al corte.
 * - Sección separada de Notas de Cobro pendientes al corte (sin duplicar en CxC).
 */
class CarteraServicio
{
    /**
     * Genera la estructura completa del Informe de Cartera a la fecha de corte indicada.
     *
     * @return array{
     *   fecha_corte: string,
     *   vendedor_filtro: string,
     *   grupos_vendedor: array<string, array<string, mixed>>,
     *   notas_cobro_pendientes: array<int, array<string, mixed>>,
     *   totales: array<string, float|int>,
     *   vendedores: array<int, string>
     * }
     */
    public static function construirInforme(PDO $db, ?string $fechaCorte = null, string $vendedorFiltro = ''): array
    {
        $fechaCorte = ($fechaCorte && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaCorte)) ? $fechaCorte : date('Y-m-d');
        $vendedorFiltro = trim($vendedorFiltro);

        $tieneAbonos = self::tablaExiste($db, 'cxc_abonos');
        $tieneFacturas = self::tablaExiste($db, 'facturas');
        $tieneNotas = self::tablaExiste($db, 'notas_cobro');

        $joinFac = $tieneFacturas ? "LEFT JOIN facturas f ON f.id = cxc.id_factura" : "";
        $selFac = $tieneFacturas
            ? "COALESCE(NULLIF(cxc.serie, ''), f.serie, 'A') AS serie_ef,
               COALESCE(NULLIF(cxc.vendedor_nombre, ''), NULLIF(f.vendedor_nombre, ''), NULLIF(cli.vendedor, ''), 'Sin Asignar') AS vendedor_ef,
               COALESCE(NULLIF(cxc.plazo_dias, 0), f.plazo_dias, cli.dias_credito, 0) AS plazo_ef,
               COALESCE(f.estado, '') AS estado_factura"
            : "COALESCE(NULLIF(cxc.serie, ''), 'A') AS serie_ef,
               COALESCE(NULLIF(cxc.vendedor_nombre, ''), NULLIF(cli.vendedor, ''), 'Sin Asignar') AS vendedor_ef,
               COALESCE(NULLIF(cxc.plazo_dias, 0), cli.dias_credito, 0) AS plazo_ef,
               '' AS estado_factura";

        $subAbonos = $tieneAbonos
            ? "(SELECT COALESCE(SUM(a.monto), 0) FROM cxc_abonos a WHERE a.id_cxc = cxc.id AND a.fecha_abono <= :fc_ab)"
            : "GREATEST(0, cxc.monto - cxc.saldo)";

        $sql = "
            SELECT
                cxc.id,
                cxc.id_cliente,
                cxc.id_factura,
                cxc.factura_numero,
                cxc.monto,
                cxc.saldo AS saldo_actual_tabla,
                cxc.estado,
                cxc.fecha_emision,
                cxc.fecha_vencimiento,
                cli.nombre_razon_social AS cliente_nombre,
                cli.numero_ruc AS cliente_ruc,
                {$selFac},
                {$subAbonos} AS abonos_al_corte
            FROM cuentas_por_cobrar cxc
            LEFT JOIN clientes cli ON cli.id = cxc.id_cliente
            {$joinFac}
            WHERE cxc.fecha_emision <= :fc_em
            ORDER BY vendedor_ef ASC, cxc.fecha_vencimiento ASC, cxc.id ASC
        ";

        $params = ['fc_em' => $fechaCorte];
        if ($tieneAbonos) {
            $params['fc_ab'] = $fechaCorte;
        }
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $filasRaw = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $tsCorte = strtotime($fechaCorte);
        $grupos = [];
        $vendedoresSet = [];
        $totMonto = 0.0;
        $totAbonos = 0.0;
        $totSaldo = 0.0;
        $totVencido = 0.0;
        $totCorriente = 0.0;
        $totalDocs = 0;

        foreach ($filasRaw as $r) {
            if (($r['estado_factura'] ?? '') === 'anulada') {
                continue;
            }
            $vend = trim((string)($r['vendedor_ef'] ?? 'Sin Asignar')) ?: 'Sin Asignar';
            $vendedoresSet[$vend] = true;
            if ($vendedorFiltro !== '' && strcasecmp($vend, $vendedorFiltro) !== 0) {
                continue;
            }

            $monto = round((float)$r['monto'], 2);
            $abonosCorte = round((float)($r['abonos_al_corte'] ?? 0), 2);
            // Si existen abonos históricos registrados en cxc_abonos se usa monto - abonos_al_corte; si no, respetar saldo si es corte >= hoy
            if ($tieneAbonos && $abonosCorte == 0.0 && $fechaCorte >= date('Y-m-d') && (float)$r['saldo_actual_tabla'] < $monto) {
                $abonosCorte = round(max(0.0, $monto - (float)$r['saldo_actual_tabla']), 2);
            }
            $saldoCorte = round(max(0.0, $monto - $abonosCorte), 2);
            if ($saldoCorte <= 0.01) {
                continue; // Solo cartera pendiente al corte
            }

            $plazo = max(0, (int)($r['plazo_ef'] ?? 0));
            $fechaEm = substr((string)$r['fecha_emision'], 0, 10);
            $fechaVenc = !empty($r['fecha_vencimiento'])
                ? substr((string)$r['fecha_vencimiento'], 0, 10)
                : date('Y-m-d', strtotime("+{$plazo} days", strtotime($fechaEm)));
            $tsVenc = strtotime($fechaVenc);
            $diasVencidos = $tsVenc < $tsCorte ? (int)floor(($tsCorte - $tsVenc) / 86400) : 0;

            $item = [
                'id_cxc' => (int)$r['id'],
                'id_factura' => !empty($r['id_factura']) ? (int)$r['id_factura'] : null,
                'vendedor' => $vend,
                'serie' => (string)($r['serie_ef'] ?? 'A'),
                'factura_numero' => (string)$r['factura_numero'],
                'cliente_nombre' => (string)($r['cliente_nombre'] ?? 'Cliente'),
                'cliente_ruc' => (string)($r['cliente_ruc'] ?? ''),
                'fecha_emision' => $fechaEm,
                'plazo_dias' => $plazo,
                'fecha_vencimiento' => $fechaVenc,
                'dias_vencidos' => $diasVencidos,
                'monto' => $monto,
                'abonos_al_corte' => $abonosCorte,
                'saldo_al_corte' => $saldoCorte,
                'estado_mora' => $diasVencidos > 0 ? "Vencido ({$diasVencidos}d)" : 'Al día',
            ];

            if (!isset($grupos[$vend])) {
                $grupos[$vend] = [
                    'vendedor' => $vend,
                    'filas' => [],
                    'subtotal_monto' => 0.0,
                    'subtotal_abonos' => 0.0,
                    'subtotal_saldo' => 0.0,
                    'subtotal_vencido' => 0.0,
                ];
            }
            $grupos[$vend]['filas'][] = $item;
            $grupos[$vend]['subtotal_monto'] = round($grupos[$vend]['subtotal_monto'] + $monto, 2);
            $grupos[$vend]['subtotal_abonos'] = round($grupos[$vend]['subtotal_abonos'] + $abonosCorte, 2);
            $grupos[$vend]['subtotal_saldo'] = round($grupos[$vend]['subtotal_saldo'] + $saldoCorte, 2);
            if ($diasVencidos > 0) {
                $grupos[$vend]['subtotal_vencido'] = round($grupos[$vend]['subtotal_vencido'] + $saldoCorte, 2);
                $totVencido += $saldoCorte;
            } else {
                $totCorriente += $saldoCorte;
            }

            $totMonto += $monto;
            $totAbonos += $abonosCorte;
            $totSaldo += $saldoCorte;
            $totalDocs++;
        }

        // Notas de Cobro abiertas a la fecha de corte (sección informativa separada — nunca duplicada en CxC)
        $notasPendientes = [];
        $totNotas = 0.0;
        if ($tieneNotas) {
            $sqlNdc = "
                SELECT n.id, n.numero, n.fecha_emision, n.fecha_limite, n.periodo_desde, n.periodo_hasta,
                       n.total, n.exonerada,
                       COALESCE(NULLIF(n.vendedor_nombre, ''), NULLIF(cli.vendedor, ''), 'Sin Asignar') AS vendedor,
                       cli.nombre_razon_social AS cliente_nombre
                FROM notas_cobro n
                JOIN clientes cli ON cli.id = n.id_cliente
                WHERE n.estado = 'abierta' AND n.fecha_emision <= :fc
                ORDER BY n.fecha_emision ASC, n.id ASC
            ";
            $stNdc = $db->prepare($sqlNdc);
            $stNdc->execute(['fc' => $fechaCorte]);
            foreach (($stNdc->fetchAll(PDO::FETCH_ASSOC) ?: []) as $n) {
                if ($vendedorFiltro !== '' && strcasecmp((string)$n['vendedor'], $vendedorFiltro) !== 0) {
                    continue;
                }
                $notasPendientes[] = $n;
                $totNotas += (float)$n['total'];
            }
        }

        $vendedores = array_keys($vendedoresSet);
        sort($vendedores);

        return [
            'fecha_corte' => $fechaCorte,
            'vendedor_filtro' => $vendedorFiltro,
            'grupos_vendedor' => $grupos,
            'notas_cobro_pendientes' => $notasPendientes,
            'totales' => [
                'documentos' => $totalDocs,
                'monto' => round($totMonto, 2),
                'abonos' => round($totAbonos, 2),
                'saldo' => round($totSaldo, 2),
                'corriente' => round($totCorriente, 2),
                'vencido' => round($totVencido, 2),
                'notas_cobro_cantidad' => count($notasPendientes),
                'notas_cobro_total' => round($totNotas, 2),
            ],
            'vendedores' => $vendedores,
        ];
    }

    /**
     * Genera el archivo Excel (.xlsx) del Informe de Cartera en C$ (sin columnas USD).
     */
    public static function generarXlsx(array $informe): string
    {
        $filas = [];
        foreach ($informe['grupos_vendedor'] as $g) {
            foreach ($g['filas'] as $f) {
                $filas[] = [
                    'vendedor' => $f['vendedor'],
                    'serie' => $f['serie'],
                    'factura' => $f['factura_numero'],
                    'cliente' => $f['cliente_nombre'],
                    'fecha_emision' => $f['fecha_emision'],
                    'plazo' => (int)$f['plazo_dias'],
                    'vencimiento' => $f['fecha_vencimiento'],
                    'dias_vencidos' => (int)$f['dias_vencidos'],
                    'monto' => (float)$f['monto'],
                    'abonos' => (float)$f['abonos_al_corte'],
                    'saldo' => (float)$f['saldo_al_corte'],
                    'estado' => $f['estado_mora'],
                ];
            }
            $filas[] = [
                'vendedor' => 'SUBTOTAL ' . strtoupper((string)$g['vendedor']),
                'serie' => '',
                'factura' => '',
                'cliente' => '',
                'fecha_emision' => '',
                'plazo' => '',
                'vencimiento' => '',
                'dias_vencidos' => '',
                'monto' => (float)$g['subtotal_monto'],
                'abonos' => (float)$g['subtotal_abonos'],
                'saldo' => (float)$g['subtotal_saldo'],
                'estado' => '',
            ];
        }

        if (!empty($informe['notas_cobro_pendientes'])) {
            $filas[] = [
                'vendedor' => '--- NOTAS DE COBRO PENDIENTES (SIN ASIENTO CONTABLE) ---',
                'serie' => '', 'factura' => '', 'cliente' => '', 'fecha_emision' => '',
                'plazo' => '', 'vencimiento' => '', 'dias_vencidos' => '',
                'monto' => '', 'abonos' => '', 'saldo' => '', 'estado' => '',
            ];
            foreach ($informe['notas_cobro_pendientes'] as $n) {
                $filas[] = [
                    'vendedor' => (string)$n['vendedor'],
                    'serie' => 'NDC',
                    'factura' => '#' . (string)$n['numero'],
                    'cliente' => (string)$n['cliente_nombre'],
                    'fecha_emision' => (string)$n['fecha_emision'],
                    'plazo' => 0,
                    'vencimiento' => (string)($n['fecha_limite'] ?? ''),
                    'dias_vencidos' => 0,
                    'monto' => (float)$n['total'],
                    'abonos' => 0.0,
                    'saldo' => (float)$n['total'],
                    'estado' => 'Nota de Cobro Abierta',
                ];
            }
        }

        $columnas = [
            ['key' => 'vendedor', 'label' => 'Vendedor', 'type' => 'text'],
            ['key' => 'serie', 'label' => 'Serie', 'type' => 'text'],
            ['key' => 'factura', 'label' => 'Factura / Doc', 'type' => 'text'],
            ['key' => 'cliente', 'label' => 'Cliente', 'type' => 'text'],
            ['key' => 'fecha_emision', 'label' => 'Fecha Emisión', 'type' => 'text'],
            ['key' => 'plazo', 'label' => 'Plazo (Días)', 'type' => 'number'],
            ['key' => 'vencimiento', 'label' => 'Vencimiento', 'type' => 'text'],
            ['key' => 'dias_vencidos', 'label' => 'Días Vencidos', 'type' => 'number'],
            ['key' => 'monto', 'label' => 'Monto (C$)', 'type' => 'money'],
            ['key' => 'abonos', 'label' => 'Abonos al Corte (C$)', 'type' => 'money'],
            ['key' => 'saldo', 'label' => 'Saldo al Corte (C$)', 'type' => 'money'],
            ['key' => 'estado', 'label' => 'Estado', 'type' => 'text'],
        ];

        return ExportadorExcelXlsx::generar(
            'Cartera C$',
            'Informe de Cartera CYCSA al ' . $informe['fecha_corte'] . ' (Solo Córdobas C$)',
            $columnas,
            $filas
        );
    }

    private static function tablaExiste(PDO $db, string $tabla): bool
    {
        try {
            $st = $db->query("SHOW TABLES LIKE " . $db->quote($tabla));
            return (bool)($st && $st->fetch(PDO::FETCH_NUM));
        } catch (Throwable $e) {
            return false;
        }
    }
}
