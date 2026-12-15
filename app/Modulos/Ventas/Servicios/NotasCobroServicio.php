<?php

declare(strict_types=1);

namespace Cycsa\Modulos\Ventas\Servicios;

use Cycsa\Nucleo\SecuenciasServicio;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Servicio de Notas de Cobro (F3: NDC-01 y NDC-02).
 * - Prefacturas mensuales o exoneradas con consecutivo AAAAMMNNN (ej. 202612008).
 * - NUNCA generan asiento contable ni duplican CxC (excluidas de reconstruirDiario).
 * - Conversión en un paso "Facturar nota de cobro": genera factura con fecha nueva,
 *   cierra la nota (estado = 'facturada'), guarda el vínculo bidireccional (id_nota_cobro / id_factura_generada)
 *   y enlaza la OS/cotización original.
 */
class NotasCobroServicio
{
    /**
     * Crea una nueva Nota de Cobro sin asiento contable.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function crearNotaCobro(PDO $db, array $params): array
    {
        $idCliente = (int)($params['id_cliente'] ?? 0);
        if ($idCliente <= 0) {
            throw new RuntimeException('Debe seleccionar un cliente válido para la nota de cobro.');
        }

        $idOs = !empty($params['id_os']) ? (int)$params['id_os'] : null;
        $idCotizacion = !empty($params['id_cotizacion']) ? (int)$params['id_cotizacion'] : null;
        $fechaEmision = trim((string)($params['fecha_emision'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaEmision)) {
            $fechaEmision = date('Y-m-d');
        }
        $fechaLimite = trim((string)($params['fecha_limite'] ?? ''));
        if ($fechaLimite === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaLimite)) {
            $fechaLimite = date('Y-m-d', strtotime('+15 days', strtotime($fechaEmision)));
        }
        $periodoDesde = trim((string)($params['periodo_desde'] ?? '')) ?: null;
        $periodoHasta = trim((string)($params['periodo_hasta'] ?? '')) ?: null;
        $tasaCambio = max(1.0, (float)($params['tasa_cambio'] ?? 36.6243));
        $exonerada = !empty($params['exonerada']) ? 1 : 0;
        $numExoneracion = trim((string)($params['numero_exoneracion'] ?? '')) ?: null;

        $items = $params['items'] ?? [];
        if (!is_array($items) || $items === []) {
            throw new RuntimeException('La nota de cobro debe contener al menos un ítem o ensayo.');
        }

        $subtotal = 0.0;
        $normalizados = [];
        $orden = 1;
        foreach ($items as $it) {
            if (!is_array($it)) continue;
            $desc = trim((string)($it['descripcion'] ?? $it['descripcion_ensayo'] ?? ''));
            if ($desc === '') continue;
            $cant = max(0.01, (float)($it['cantidad'] ?? 1));
            $prec = max(0.0, (float)($it['precio_unitario'] ?? 0));
            $sub = isset($it['subtotal']) ? round((float)$it['subtotal'], 2) : round($cant * $prec, 2);
            $normalizados[] = [
                'id_detalle_cotizacion' => !empty($it['id_detalle_cotizacion']) ? (int)$it['id_detalle_cotizacion'] : null,
                'id_hoja_campo' => !empty($it['id_hoja_campo']) ? (int)$it['id_hoja_campo'] : null,
                'codigo_muestra' => trim((string)($it['codigo_muestra'] ?? '')) ?: null,
                'descripcion' => $desc,
                'unidad_medida' => trim((string)($it['unidad_medida'] ?? '')) ?: 'Unidad',
                'cantidad' => $cant,
                'precio_unitario' => $prec,
                'subtotal' => $sub,
                'orden' => $orden++,
            ];
            $subtotal += $sub;
        }

        if ($normalizados === []) {
            throw new RuntimeException('No se encontraron ítems válidos para registrar la nota de cobro.');
        }

        $subtotal = round($subtotal, 2);
        $iva = $exonerada ? 0.00 : round($subtotal * FacturacionServicio::IVA_TASA, 2);
        $total = round($subtotal + $iva, 2);

        $stmtCli = $db->prepare("SELECT vendedor FROM clientes WHERE id = :id LIMIT 1");
        $stmtCli->execute(['id' => $idCliente]);
        $vendedorCli = (string)($stmtCli->fetchColumn() ?: '');
        $vendedorNombre = trim((string)($params['vendedor_nombre'] ?? ($vendedorCli !== '' ? $vendedorCli : ($_SESSION['usuario_nombre'] ?? 'Administración'))));

        $transaccionPropia = !$db->inTransaction();
        if ($transaccionPropia) {
            $db->beginTransaction();
        }

        try {
            $anioMes = date('Ym', strtotime($fechaEmision));
            $numeroManual = trim((string)($params['numero'] ?? ''));
            $numero = $numeroManual !== '' ? $numeroManual : SecuenciasServicio::siguienteNotaCobro($db, $anioMes);

            $stmt = $db->prepare("
                INSERT INTO notas_cobro
                    (numero, id_os, id_cotizacion, id_cliente, vendedor_id, vendedor_nombre,
                     periodo_desde, periodo_hasta, fecha_emision, fecha_limite, tasa_cambio,
                     exonerada, numero_exoneracion, subtotal, iva, total, estado, observaciones, creado_por)
                VALUES
                    (:num, :id_os, :id_cot, :id_cli, :vid, :vnom,
                     :pdesde, :phasta, :fem, :flim, :tc,
                     :exon, :nexon, :sub, :iva, :tot, 'abierta', :obs, :cpor)
            ");
            $stmt->execute([
                'num' => $numero,
                'id_os' => $idOs,
                'id_cot' => $idCotizacion,
                'id_cli' => $idCliente,
                'vid' => !empty($params['vendedor_id']) ? (int)$params['vendedor_id'] : ((int)($_SESSION['usuario_id'] ?? 0) ?: null),
                'vnom' => $vendedorNombre,
                'pdesde' => $periodoDesde,
                'phasta' => $periodoHasta,
                'fem' => $fechaEmision,
                'flim' => $fechaLimite,
                'tc' => $tasaCambio,
                'exon' => $exonerada,
                'nexon' => $numExoneracion,
                'sub' => $subtotal,
                'iva' => $iva,
                'tot' => $total,
                'obs' => trim((string)($params['observaciones'] ?? '')) ?: null,
                'cpor' => (int)($_SESSION['usuario_id'] ?? 0) ?: null,
            ]);
            $idNota = (int)$db->lastInsertId();

            $stmtDet = $db->prepare("
                INSERT INTO nota_cobro_detalles
                    (id_nota_cobro, id_detalle_cotizacion, id_hoja_campo, codigo_muestra, descripcion, unidad_medida, cantidad, precio_unitario, subtotal, orden)
                VALUES
                    (:id_ndc, :id_cd, :id_hc, :codm, :desc, :uni, :cant, :prec, :sub, :ord)
            ");
            foreach ($normalizados as $it) {
                $stmtDet->execute([
                    'id_ndc' => $idNota,
                    'id_cd' => $it['id_detalle_cotizacion'],
                    'id_hc' => $it['id_hoja_campo'],
                    'codm' => $it['codigo_muestra'],
                    'desc' => $it['descripcion'],
                    'uni' => $it['unidad_medida'],
                    'cant' => $it['cantidad'],
                    'prec' => $it['precio_unitario'],
                    'sub' => $it['subtotal'],
                    'ord' => $it['orden'],
                ]);
            }

            if ($transaccionPropia && $db->inTransaction()) {
                $db->commit();
            }

            return [
                'id_nota_cobro' => $idNota,
                'numero' => $numero,
                'subtotal' => $subtotal,
                'iva' => $iva,
                'total' => $total,
                'estado' => 'abierta',
            ];
        } catch (Throwable $e) {
            if ($transaccionPropia && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Convierte una Nota de Cobro abierta en una Factura real en un paso atómico (NDC-02):
     * - Emite la factura con la fecha indicada, vinculada a `id_nota_cobro`, `id_os` e `id_cotizacion`.
     * - Cierra la nota (`estado = 'facturada'`, `id_factura_generada = $idFactura`) evitando duplicación en CxC.
     */
    public static function facturarNotaCobro(PDO $db, int $idNotaCobro, array $paramsFacturacion = []): array
    {
        $transaccionPropia = !$db->inTransaction();
        if ($transaccionPropia) {
            $db->beginTransaction();
        }

        try {
            $stmt = $db->prepare("SELECT * FROM notas_cobro WHERE id = :id FOR UPDATE");
            $stmt->execute(['id' => $idNotaCobro]);
            $nota = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$nota) {
                throw new RuntimeException('Nota de cobro no encontrada.');
            }
            if ($nota['estado'] !== 'abierta') {
                throw new RuntimeException('Solo se pueden facturar notas de cobro en estado abierta (estado actual: ' . $nota['estado'] . ').');
            }

            $stmtDet = $db->prepare("SELECT * FROM nota_cobro_detalles WHERE id_nota_cobro = :id ORDER BY orden ASC, id ASC");
            $stmtDet->execute(['id' => $idNotaCobro]);
            $detalles = $stmtDet->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $resFactura = FacturacionServicio::emitirFactura($db, array_merge([
                'id_cliente' => (int)$nota['id_cliente'],
                'id_os' => $nota['id_os'] ? (int)$nota['id_os'] : null,
                'id_cotizacion' => $nota['id_cotizacion'] ? (int)$nota['id_cotizacion'] : null,
                'id_nota_cobro' => $idNotaCobro,
                'referencia_nota_cobro' => (string)$nota['numero'],
                'vendedor_id' => $nota['vendedor_id'] ? (int)$nota['vendedor_id'] : null,
                'vendedor_nombre' => (string)($nota['vendedor_nombre'] ?? ''),
                'fecha_emision' => trim((string)($paramsFacturacion['fecha_emision'] ?? date('Y-m-d'))),
                'exonerada' => (int)$nota['exonerada'],
                'numero_exoneracion' => (string)($nota['numero_exoneracion'] ?? ''),
                'items' => $detalles,
                'observaciones' => trim((string)($paramsFacturacion['observaciones'] ?? ('Facturada desde Nota de Cobro #' . $nota['numero']))),
            ], $paramsFacturacion));

            $db->prepare("
                UPDATE notas_cobro
                SET estado = 'facturada', id_factura_generada = :id_fac
                WHERE id = :id
            ")->execute([
                'id_fac' => $resFactura['id_factura'],
                'id' => $idNotaCobro,
            ]);

            if (function_exists('registrarBitacora')) {
                registrarBitacora(
                    'ventas',
                    'facturar_nota_cobro',
                    "Nota de Cobro #{$nota['numero']} convertida a Factura {$resFactura['codigo_completo']} (C$" . number_format((float)$resFactura['total'], 2) . ')',
                    $idNotaCobro
                );
            }

            if ($transaccionPropia && $db->inTransaction()) {
                $db->commit();
            }

            return [
                'ok' => true,
                'id_nota_cobro' => $idNotaCobro,
                'nota_numero' => $nota['numero'],
                'factura' => $resFactura,
            ];
        } catch (Throwable $e) {
            if ($transaccionPropia && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Obtiene el Reporte de Finalización de Resultados mensual por cliente (cruza RT-FM-13, hojas de campo si existen, códigos MS, ensayos y RLAB).
     */
    public static function obtenerReporteFinalizacionResultados(PDO $db, int $idCliente = 0, ?string $desde = null, ?string $hasta = null): array
    {
        $desde = $desde ?: date('Y-m-01');
        $hasta = $hasta ?: date('Y-m-t');

        $tieneColHc = false;
        try {
            $chk = $db->query("SHOW COLUMNS FROM hojas_solicitud_detalles LIKE 'id_hoja_campo'");
            $tieneColHc = (bool)($chk && $chk->fetch(PDO::FETCH_ASSOC));
        } catch (Throwable $e) {}

        $selHc = $tieneColHc
            ? "COALESCE(CONCAT(hc.codigo_formato, '-', hc.numero), hsd.hoja_campo_no_aplica, '') AS hoja_campo_ref"
            : "'' AS hoja_campo_ref";
        $joinHc = $tieneColHc ? "LEFT JOIN hojas_campo hc ON hc.id = hsd.id_hoja_campo" : "";

        $sql = "
            SELECT
                DATE(hs.fecha_creacion) AS fecha_ingreso,
                cli.nombre_razon_social AS cliente,
                os.codigo_os,
                os.nombre_proyecto AS proyecto,
                hs.numero_registro AS hoja_servicio,
                {$selHc},
                hsd.codigo_muestra,
                COALESCE(cd.descripcion_ensayo, '') AS analisis,
                COALESCE(DATE(ir.fecha_aprobacion), DATE(ir.fecha_emision), DATE(hs.fecha_creacion)) AS fecha_fin,
                COALESCE(rem.codigo_remision, '') AS rlab
            FROM hojas_solicitud hs
            JOIN ordenes_servicio os ON os.id = hs.id_os
            JOIN clientes cli ON cli.id = COALESCE(os.id_cliente_informe, os.id_cliente)
            LEFT JOIN hojas_solicitud_detalles hsd ON hsd.id_hoja_solicitud = hs.id
            {$joinHc}
            LEFT JOIN cotizacion_detalles cd ON cd.id = COALESCE(hsd.id_detalle_cotizacion, hs.id_detalle_cotizacion)
            LEFT JOIN informes_rotura ir ON ir.id_hoja_solicitud = hs.id
            LEFT JOIN remisiones_entrega rem ON rem.id_os = os.id AND rem.estado <> 'Anulada'
            WHERE DATE(hs.fecha_creacion) BETWEEN :desde AND :hasta
        ";
        $params = ['desde' => $desde, 'hasta' => $hasta];
        if ($idCliente > 0) {
            $sql .= " AND cli.id = :id_cli";
            $params['id_cli'] = $idCliente;
        }
        $sql .= " ORDER BY hs.fecha_creacion DESC, hsd.id ASC LIMIT 500";

        try {
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            error_log('NotasCobroServicio::obtenerReporteFinalizacionResultados: ' . $e->getMessage());
            return [];
        }
    }
}
