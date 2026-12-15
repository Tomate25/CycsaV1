<?php

declare(strict_types=1);

namespace Cycsa\Modulos\Ventas\Servicios;

use Cycsa\Nucleo\SecuenciasServicio;
use Cycsa\Modulos\Contabilidad\Modelos\ConfigCuentasModelo;
use Cycsa\Modulos\Contabilidad\Modelos\ContabilidadModelo;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Servicio desacoplado de Facturación Real CYCSA (F2 + F4 CAR-03).
 * - Razón social oficial: Consultoría y Construcción, S.A. (CYCSA)
 * - RUC oficial: J0310000073465
 * - Consecutivo atómico UNIQUE(serie, numero) vía SecuenciasServicio (FOR UPDATE).
 * - Corrección B1–B6: enlace real `cuentas_por_cobrar.id_factura`, vencimiento intacto al abonar,
 *   facturación parcial/mensual, exoneración con IVA C$ 0.00, anulación inmutable con motivo y base DGI.
 * - Control de límite y días de crédito (CAR-03) con permiso `ventas.exceder_credito` en bitácora.
 */
class FacturacionServicio
{
    public const RAZON_SOCIAL_OFICIAL = 'Consultoría y Construcción, S.A.';
    public const RUC_OFICIAL = 'J0310000073465';
    public const IVA_TASA = 0.15;

    /**
     * Evalúa límite de crédito y días de crédito del cliente al emitir factura a crédito (CAR-03).
     *
     * @return array{permitido: bool, excedido: bool, requiere_override: bool, saldo_actual: float, limite_credito: float, nuevo_saldo: float, dias_credito_cliente: int, mensaje: string}
     */
    public static function evaluarCreditoCliente(
        PDO $db,
        int $idCliente,
        float $montoNuevoCredito,
        bool $tienePermisoExceder = false
    ): array {
        $stmtCli = $db->prepare("SELECT nombre_razon_social, COALESCE(limite_credito, 0) AS limite_credito, COALESCE(dias_credito, 0) AS dias_credito FROM clientes WHERE id = :id LIMIT 1");
        $stmtCli->execute(['id' => $idCliente]);
        $cli = $stmtCli->fetch(PDO::FETCH_ASSOC) ?: ['nombre_razon_social' => '', 'limite_credito' => 0, 'dias_credito' => 0];

        $limite = (float)$cli['limite_credito'];
        $diasCliente = (int)$cli['dias_credito'];

        $stmtSaldo = $db->prepare("
            SELECT COALESCE(SUM(saldo), 0)
            FROM cuentas_por_cobrar
            WHERE id_cliente = :id AND estado <> 'Pagado' AND saldo > 0.01
        ");
        $stmtSaldo->execute(['id' => $idCliente]);
        $saldoActual = (float)$stmtSaldo->fetchColumn();
        $nuevoSaldo = round($saldoActual + $montoNuevoCredito, 2);

        $excedido = ($limite > 0.001 && $nuevoSaldo > ($limite + 0.01));
        if ($excedido && !$tienePermisoExceder) {
            return [
                'permitido' => false,
                'excedido' => true,
                'requiere_override' => true,
                'saldo_actual' => $saldoActual,
                'limite_credito' => $limite,
                'nuevo_saldo' => $nuevoSaldo,
                'dias_credito_cliente' => $diasCliente,
                'mensaje' => sprintf(
                    'Límite de crédito excedido para %s: saldo actual C$ %s + factura C$ %s = C$ %s supera el límite autorizado de C$ %s (requiere permiso ventas.exceder_credito).',
                    (string)$cli['nombre_razon_social'],
                    number_format($saldoActual, 2),
                    number_format($montoNuevoCredito, 2),
                    number_format($nuevoSaldo, 2),
                    number_format($limite, 2)
                ),
            ];
        }

        return [
            'permitido' => true,
            'excedido' => $excedido,
            'requiere_override' => $excedido && $tienePermisoExceder,
            'saldo_actual' => $saldoActual,
            'limite_credito' => $limite,
            'nuevo_saldo' => $nuevoSaldo,
            'dias_credito_cliente' => $diasCliente,
            'mensaje' => $excedido ? 'Exceso de límite de crédito autorizado con permiso ventas.exceder_credito.' : 'OK',
        ];
    }

    /**
     * Emite una factura real (`facturas` + `factura_detalles` + `cuentas_por_cobrar` con `id_factura` + `cxc_abonos` si aplica + asiento diario).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function emitirFactura(PDO $db, array $params): array
    {
        $idCliente = (int)($params['id_cliente'] ?? 0);
        if ($idCliente <= 0) {
            throw new RuntimeException('Cliente inválido para emisión de factura.');
        }

        $idOs = !empty($params['id_os']) ? (int)$params['id_os'] : null;
        $idCotizacion = !empty($params['id_cotizacion']) ? (int)$params['id_cotizacion'] : null;
        $idNotaCobro = !empty($params['id_nota_cobro']) ? (int)$params['id_nota_cobro'] : null;
        $refNotaCobro = trim((string)($params['referencia_nota_cobro'] ?? ''));

        $serie = strtoupper(trim((string)($params['serie'] ?? 'A'))) ?: 'A';
        $metodoPago = strtolower(trim((string)($params['metodo_pago'] ?? 'efectivo')));
        if (!in_array($metodoPago, ['efectivo', 'transferencia', 'credito'], true)) {
            throw new RuntimeException('Método de pago no válido.');
        }

        $fechaEmision = trim((string)($params['fecha_emision'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaEmision)) {
            $fechaEmision = date('Y-m-d');
        }

        $exonerada = !empty($params['exonerada']) ? 1 : 0;
        $numExoneracion = trim((string)($params['numero_exoneracion'] ?? ''));
        if ($exonerada === 1 && $numExoneracion === '') {
            $numExoneracion = 'EXONERADO';
        }

        $items = $params['items'] ?? [];
        if (!is_array($items)) {
            $items = [];
        }

        // Calcular totales desde ítems o desde monto explícito (facturación parcial/mensual B5)
        $subtotal = 0.0;
        $itemsNormalizados = [];
        $orden = 1;
        foreach ($items as $it) {
            if (!is_array($it)) continue;
            $desc = trim((string)($it['descripcion'] ?? $it['descripcion_ensayo'] ?? ''));
            if ($desc === '') continue;
            $cant = max(0.01, (float)($it['cantidad'] ?? 1));
            $precio = max(0.0, (float)($it['precio_unitario'] ?? 0));
            $subLinea = isset($it['subtotal']) ? (float)$it['subtotal'] : round($cant * $precio, 2);
            $unidad = trim((string)($it['unidad_medida'] ?? '')) ?: 'Unidad';
            $itemsNormalizados[] = [
                'id_detalle_cotizacion' => !empty($it['id_detalle_cotizacion']) ? (int)$it['id_detalle_cotizacion'] : (!empty($it['id']) ? (int)$it['id'] : null),
                'id_producto' => !empty($it['id_producto']) ? (int)$it['id_producto'] : null,
                'codigo_servicio' => trim((string)($it['codigo_servicio'] ?? '')),
                'descripcion' => $desc,
                'unidad_medida' => $unidad,
                'cantidad' => $cant,
                'precio_unitario' => $precio,
                'subtotal' => round($subLinea, 2),
                'orden' => $orden++,
            ];
            $subtotal += round($subLinea, 2);
        }

        $montoExplicito = isset($params['monto_total']) ? (float)$params['monto_total'] : 0.0;
        if ($itemsNormalizados === [] && $montoExplicito > 0) {
            $subBase = $exonerada ? $montoExplicito : round($montoExplicito / (1 + self::IVA_TASA), 2);
            $itemsNormalizados[] = [
                'id_detalle_cotizacion' => null,
                'id_producto' => null,
                'codigo_servicio' => 'SRV-LAB',
                'descripcion' => trim((string)($params['concepto_general'] ?? 'Servicios de laboratorio técnico CYCSA')),
                'unidad_medida' => 'Servicio',
                'cantidad' => 1.0,
                'precio_unitario' => $subBase,
                'subtotal' => $subBase,
                'orden' => 1,
            ];
            $subtotal = $subBase;
        }

        if ($subtotal <= 0 && $montoExplicito <= 0) {
            throw new RuntimeException('El monto de la factura debe ser mayor a cero.');
        }

        $descuento = max(0.0, (float)($params['descuento'] ?? 0.0));
        $baseImponible = max(0.0, round($subtotal - $descuento, 2));
        $iva = $exonerada ? 0.00 : (isset($params['iva']) ? round((float)$params['iva'], 2) : round($baseImponible * self::IVA_TASA, 2));
        $total = ($montoExplicito > 0 && empty($params['items'])) ? round($montoExplicito, 2) : round($baseImponible + $iva, 2);
        if ($exonerada) {
            $iva = 0.00;
            $total = $baseImponible;
        }

        // Heredar días de crédito del cliente y evaluar límite (CAR-03)
        $tienePermisoExceder = !empty($params['permitir_exceder_credito'])
            || (function_exists('tienePermiso') && tienePermiso('ventas', 'exceder_credito'));
        $evalCredito = self::evaluarCreditoCliente($db, $idCliente, $total, $tienePermisoExceder);

        $diasCreditoParam = isset($params['dias_credito']) && $params['dias_credito'] !== '' ? (int)$params['dias_credito'] : null;
        $plazoDias = $metodoPago === 'credito'
            ? max(0, $diasCreditoParam !== null ? $diasCreditoParam : (int)$evalCredito['dias_credito_cliente'])
            : 0;
        if ($metodoPago === 'credito' && !$evalCredito['permitido']) {
            throw new RuntimeException($evalCredito['mensaje']);
        }

        $fechaVencimiento = ($metodoPago === 'credito' && $plazoDias > 0)
            ? date('Y-m-d', strtotime('+' . $plazoDias . ' days', strtotime($fechaEmision)))
            : $fechaEmision;

        // Vendedor (del parámetro, cliente o usuario actual)
        $stmtCli = $db->prepare("SELECT nombre_razon_social, vendedor FROM clientes WHERE id = :id LIMIT 1");
        $stmtCli->execute(['id' => $idCliente]);
        $cliRow = $stmtCli->fetch(PDO::FETCH_ASSOC) ?: [];
        $vendedorId = !empty($params['vendedor_id']) ? (int)$params['vendedor_id'] : (int)($_SESSION['usuario_id'] ?? 0);
        $vendedorNombre = trim((string)($params['vendedor_nombre'] ?? ($cliRow['vendedor'] ?? ($_SESSION['usuario_nombre'] ?? 'Administración'))));
        if ($vendedorNombre === '') {
            $vendedorNombre = 'Sin Asignar';
        }

        $idBancoCuenta = (int)($params['id_banco_cuenta'] ?? 0);
        $referencia = trim((string)($params['referencia'] ?? ''));
        $montoCobradoHoy = $metodoPago === 'credito'
            ? 0.0
            : (isset($params['monto_cobrado']) ? min($total, max(0.0, (float)$params['monto_cobrado'])) : $total);

        if ($metodoPago === 'transferencia' && $montoCobradoHoy > 0 && $idBancoCuenta <= 0) {
            throw new RuntimeException('Debe seleccionar una cuenta bancaria para el cobro por transferencia.');
        }

        $transaccionPropia = !$db->inTransaction();
        if ($transaccionPropia) {
            $db->beginTransaction();
        }

        try {
            // Número consecutivo atómico bloqueado (UNIQUE(serie, numero))
            $numeroManual = isset($params['numero_manual']) && (int)$params['numero_manual'] > 0 ? (int)$params['numero_manual'] : 0;
            $numero = $numeroManual > 0 ? $numeroManual : SecuenciasServicio::siguienteFactura($db, $serie);
            $codigoPersonalizado = trim((string)($params['codigo_completo'] ?? ''));
            $codigoCompleto = $codigoPersonalizado !== '' ? $codigoPersonalizado : ($serie . '-' . str_pad((string)$numero, 4, '0', STR_PAD_LEFT));

            $saldoInicial = round(max(0.0, $total - $montoCobradoHoy), 2);
            $estadoFactura = $saldoInicial <= 0.01 ? 'pagada' : ($montoCobradoHoy > 0.01 ? 'parcial' : 'emitida');
            $estadoCxc = $saldoInicial <= 0.01 ? 'Pagado' : ($montoCobradoHoy > 0.01 ? 'Parcial' : 'Pendiente');

            $stmtFac = $db->prepare("
                INSERT INTO facturas
                    (serie, numero, codigo_completo, id_os, id_cotizacion, id_nota_cobro, id_cliente,
                     vendedor_id, vendedor_nombre, fecha_emision, fecha_vencimiento, plazo_dias, tipo_pago,
                     moneda, subtotal, descuento, iva, total, exonerada, numero_exoneracion, estado,
                     referencia_nota_cobro, observaciones, creado_por)
                VALUES
                    (:serie, :num, :cod, :id_os, :id_cot, :id_ndc, :id_cli,
                     :vid, :vnom, :fem, :fven, :plazo, :tpago,
                     'C$', :sub, :desc, :iva, :tot, :exon, :nexon, :est,
                     :ref_ndc, :obs, :cpor)
            ");
            $stmtFac->execute([
                'serie' => $serie,
                'num' => $numero,
                'cod' => $codigoCompleto,
                'id_os' => $idOs,
                'id_cot' => $idCotizacion,
                'id_ndc' => $idNotaCobro,
                'id_cli' => $idCliente,
                'vid' => $vendedorId > 0 ? $vendedorId : null,
                'vnom' => $vendedorNombre,
                'fem' => $fechaEmision,
                'fven' => $fechaVencimiento,
                'plazo' => $plazoDias,
                'tpago' => $metodoPago === 'credito' ? 'credito' : 'contado',
                'sub' => round($subtotal, 2),
                'desc' => round($descuento, 2),
                'iva' => round($iva, 2),
                'tot' => round($total, 2),
                'exon' => $exonerada,
                'nexon' => $numExoneracion !== '' ? $numExoneracion : null,
                'est' => $estadoFactura,
                'ref_ndc' => $refNotaCobro !== '' ? $refNotaCobro : null,
                'obs' => trim((string)($params['observaciones'] ?? '')) ?: null,
                'cpor' => !empty($params['usuario_id']) ? (int)$params['usuario_id'] : (((int)($_SESSION['usuario_id'] ?? 0)) ?: null),
            ]);
            $idFactura = (int)$db->lastInsertId();

            $stmtDet = $db->prepare("
                INSERT INTO factura_detalles
                    (id_factura, id_detalle_cotizacion, id_producto, codigo_servicio, descripcion, unidad_medida, cantidad, precio_unitario, subtotal, orden)
                VALUES
                    (:id_fac, :id_cd, :id_prod, :cod, :desc, :uni, :cant, :prec, :sub, :ord)
            ");
            foreach ($itemsNormalizados as $it) {
                $stmtDet->execute([
                    'id_fac' => $idFactura,
                    'id_cd' => $it['id_detalle_cotizacion'],
                    'id_prod' => $it['id_producto'],
                    'cod' => $it['codigo_servicio'] !== '' ? $it['codigo_servicio'] : null,
                    'desc' => $it['descripcion'],
                    'uni' => $it['unidad_medida'],
                    'cant' => $it['cantidad'],
                    'prec' => $it['precio_unitario'],
                    'sub' => $it['subtotal'],
                    'ord' => $it['orden'],
                ]);
            }

            $notaInicial = match ($metodoPago) {
                'efectivo' => 'Facturado en Efectivo (Caja Principal)',
                'transferencia' => 'Facturado vía Transferencia (Ref: ' . ($referencia ?: 'S/R') . ')',
                'credito' => "Factura a Crédito ({$plazoDias} días de plazo)",
            };
            if ($refNotaCobro !== '') {
                $notaInicial .= " | Origen Nota Cobro #{$refNotaCobro}";
            }

            $stmtCxc = $db->prepare("
                INSERT INTO cuentas_por_cobrar
                    (id_cliente, id_factura, factura_numero, serie, vendedor_id, vendedor_nombre, plazo_dias,
                     exonerada, numero_exoneracion, monto, saldo, estado, fecha_emision, fecha_vencimiento, notas)
                VALUES
                    (:id_cli, :id_fac, :fnum, :serie, :vid, :vnom, :plazo,
                     :exon, :nexon, :monto, :saldo, :est, :fem, :fven, :notas)
            ");
            $stmtCxc->execute([
                'id_cli' => $idCliente,
                'id_fac' => $idFactura,
                'fnum' => $codigoCompleto,
                'serie' => $serie,
                'vid' => $vendedorId > 0 ? $vendedorId : null,
                'vnom' => $vendedorNombre,
                'plazo' => $plazoDias,
                'exon' => $exonerada,
                'nexon' => $numExoneracion !== '' ? $numExoneracion : null,
                'monto' => round($total, 2),
                'saldo' => $saldoInicial,
                'est' => $estadoCxc,
                'fem' => $fechaEmision,
                'fven' => $fechaVencimiento,
                'notas' => $notaInicial . ' el ' . date('d/m/Y H:i'),
            ]);
            $idCxc = (int)$db->lastInsertId();

            // Registrar abono inmediato si hubo cobro contado/parcial
            $bancoInfo = null;
            if ($montoCobradoHoy > 0.009) {
                $stmtAb = $db->prepare("
                    INSERT INTO cxc_abonos
                        (id_cxc, id_factura, fecha_abono, monto, metodo_pago, id_banco_cuenta, referencia, notas, usuario_id)
                    VALUES
                        (:id_cxc, :id_fac, :fec, :monto, :met, :id_bco, :ref, :notas, :uid)
                ");
                $stmtAb->execute([
                    'id_cxc' => $idCxc,
                    'id_fac' => $idFactura,
                    'fec' => $fechaEmision,
                    'monto' => round($montoCobradoHoy, 2),
                    'met' => $metodoPago,
                    'id_bco' => $idBancoCuenta > 0 ? $idBancoCuenta : null,
                    'ref' => $referencia !== '' ? $referencia : null,
                    'notas' => $notaInicial,
                    'uid' => (int)($_SESSION['usuario_id'] ?? 0) ?: null,
                ]);

                if ($metodoPago === 'transferencia' && $idBancoCuenta > 0) {
                    $stmtBco = $db->prepare('SELECT * FROM bancos_cuentas WHERE id = :id FOR UPDATE');
                    $stmtBco->execute(['id' => $idBancoCuenta]);
                    $bancoInfo = $stmtBco->fetch(PDO::FETCH_ASSOC);
                    if (!$bancoInfo) {
                        throw new RuntimeException('La cuenta bancaria seleccionada no existe.');
                    }
                    $db->prepare('UPDATE bancos_cuentas SET saldo_actual = saldo_actual + :monto WHERE id = :id')
                        ->execute(['monto' => $montoCobradoHoy, 'id' => $idBancoCuenta]);
                    $db->prepare("
                        INSERT INTO bancos_transacciones
                            (id_banco_cuenta, tipo_transaccion, numero_documento, beneficiario, monto, fecha, estado, descripcion)
                        VALUES
                            (:id_banco, 'TRANSFERENCIA', :doc, :benef, :monto, :fecha, 'Cobrado', :desc)
                    ")->execute([
                        'id_banco' => $idBancoCuenta,
                        'doc' => $referencia ?: ('TRANS-' . $codigoCompleto),
                        'benef' => (string)($cliRow['nombre_razon_social'] ?? 'Cliente'),
                        'monto' => $montoCobradoHoy,
                        'fecha' => $fechaEmision,
                        'desc' => "Cobro de Factura {$codigoCompleto} - Banco {$bancoInfo['banco_nombre']}",
                    ]);
                }
            }

            // Asiento contable equilibrado (Partida Doble)
            $partidaId = null;
            if (empty($params['omitir_asiento'])) {
                $cuentaClientesId = ConfigCuentasModelo::obtenerIdPorClaveOrFail('CLIENTES', $db);
                $cuentaCajaId = ConfigCuentasModelo::obtenerIdPorClaveOrFail('CAJA_PRINCIPAL', $db);
                $cuentaIngresoId = ConfigCuentasModelo::obtenerIdPorClaveOrFail('INGRESO_LAB_G', $db);
                $cuentaIvaPagarId = ConfigCuentasModelo::obtenerIdPorClaveOrFail('IVA_POR_PAGAR', $db);

                $idCuentaCobro = $cuentaCajaId;
                if ($metodoPago === 'transferencia' && !empty($bancoInfo['id_cuenta_contable'])) {
                    $idCuentaCobro = (int)$bancoInfo['id_cuenta_contable'];
                }

                $partidas = [];
                if ($montoCobradoHoy > 0.009) {
                    $partidas[] = ['id_cuenta_contable' => $idCuentaCobro, 'debe' => round($montoCobradoHoy, 2), 'haber' => 0.0];
                }
                if ($saldoInicial > 0.009) {
                    $partidas[] = ['id_cuenta_contable' => $cuentaClientesId, 'debe' => $saldoInicial, 'haber' => 0.0];
                }
                $partidas[] = ['id_cuenta_contable' => $cuentaIngresoId, 'debe' => 0.0, 'haber' => round($baseImponible, 2)];
                if ($iva > 0.009 && $cuentaIvaPagarId) {
                    $partidas[] = ['id_cuenta_contable' => $cuentaIvaPagarId, 'debe' => 0.0, 'haber' => round($iva, 2)];
                }

                $concepto = "Factura {$codigoCompleto} ({$metodoPago}) - Cliente: " . (string)($cliRow['nombre_razon_social'] ?? '');
                $contabilidad = new ContabilidadModelo();
                $partidaId = $contabilidad->registrarAsientoContable($fechaEmision, $concepto, 'FACTURACION', $idCxc, $partidas);
            }

            if ($evalCredito['requiere_override'] && function_exists('registrarBitacora')) {
                registrarBitacora(
                    'ventas',
                    'exceder_credito',
                    "Autorización ventas.exceder_credito en Factura {$codigoCompleto}: saldo previo C$" . number_format($evalCredito['saldo_actual'], 2)
                        . " + C$" . number_format($total, 2) . " > límite C$" . number_format($evalCredito['limite_credito'], 2),
                    $idFactura
                );
            }

            if ($transaccionPropia && $db->inTransaction()) {
                $db->commit();
            }

            return [
                'id_factura' => $idFactura,
                'id_cxc' => $idCxc,
                'serie' => $serie,
                'numero' => $numero,
                'codigo_completo' => $codigoCompleto,
                'subtotal' => round($baseImponible, 2),
                'iva' => round($iva, 2),
                'total' => round($total, 2),
                'saldo' => $saldoInicial,
                'estado' => $estadoFactura,
                'fecha_vencimiento' => $fechaVencimiento,
                'partida_id' => $partidaId,
            ];
        } catch (Throwable $e) {
            if ($transaccionPropia && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Registra un abono sobre una CxC/Factura existente SIN alterar `fecha_vencimiento` (Bug B4).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function registrarAbono(PDO $db, int $idCxc, array $params): array
    {
        $monto = round((float)($params['monto'] ?? 0), 2);
        if ($monto <= 0) {
            throw new RuntimeException('El monto del abono debe ser mayor a cero.');
        }

        $metodoPago = strtolower(trim((string)($params['metodo_pago'] ?? 'efectivo')));
        if (!in_array($metodoPago, ['efectivo', 'transferencia', 'cheque', 'deposito'], true)) {
            $metodoPago = 'efectivo';
        }
        $fechaAbono = trim((string)($params['fecha_abono'] ?? $params['fecha'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaAbono)) {
            $fechaAbono = date('Y-m-d');
        }
        $idBancoCuenta = (int)($params['id_banco_cuenta'] ?? 0);
        $referencia = trim((string)($params['referencia'] ?? ''));

        $transaccionPropia = !$db->inTransaction();
        if ($transaccionPropia) {
            $db->beginTransaction();
        }

        try {
            $stmtCxc = $db->prepare("SELECT * FROM cuentas_por_cobrar WHERE id = :id FOR UPDATE");
            $stmtCxc->execute(['id' => $idCxc]);
            $cxc = $stmtCxc->fetch(PDO::FETCH_ASSOC);
            if (!$cxc) {
                throw new RuntimeException('Cuenta por cobrar no encontrada.');
            }

            $saldoAnterior = (float)$cxc['saldo'];
            $montoAplicado = min($saldoAnterior, $monto);
            $nuevoSaldo = round(max(0.0, $saldoAnterior - $montoAplicado), 2);
            $nuevoEstadoCxc = $nuevoSaldo <= 0.01 ? 'Pagado' : 'Parcial';
            $nuevoEstadoFac = $nuevoSaldo <= 0.01 ? 'pagada' : 'parcial';

            // Bug B4 FIX: NO tocar fecha_vencimiento al abonar
            $notaAbono = 'Abono ' . ucfirst($metodoPago) . ' C$' . number_format($montoAplicado, 2)
                . ($referencia !== '' ? " (Ref: {$referencia})" : '') . ' el ' . date('d/m/Y H:i');

            $db->prepare("
                UPDATE cuentas_por_cobrar
                SET saldo = :saldo, estado = :estado, notas = CONCAT(IFNULL(notas, ''), ' | ', :nota)
                WHERE id = :id
            ")->execute([
                'saldo' => $nuevoSaldo,
                'estado' => $nuevoEstadoCxc,
                'nota' => $notaAbono,
                'id' => $idCxc,
            ]);

            $idFactura = !empty($cxc['id_factura']) ? (int)$cxc['id_factura'] : null;
            if ($idFactura) {
                $db->prepare("UPDATE facturas SET estado = :est WHERE id = :id AND estado <> 'anulada'")
                    ->execute(['est' => $nuevoEstadoFac, 'id' => $idFactura]);
            }

            $stmtAb = $db->prepare("
                INSERT INTO cxc_abonos
                    (id_cxc, id_factura, fecha_abono, monto, metodo_pago, id_banco_cuenta, referencia, notas, usuario_id)
                VALUES
                    (:id_cxc, :id_fac, :fec, :monto, :met, :bco, :ref, :notas, :uid)
            ");
            $stmtAb->execute([
                'id_cxc' => $idCxc,
                'id_fac' => $idFactura,
                'fec' => $fechaAbono,
                'monto' => $montoAplicado,
                'met' => $metodoPago,
                'bco' => $idBancoCuenta > 0 ? $idBancoCuenta : null,
                'ref' => $referencia !== '' ? $referencia : null,
                'notas' => trim((string)($params['notas'] ?? $notaAbono)),
                'uid' => (int)($_SESSION['usuario_id'] ?? 0) ?: null,
            ]);
            $idAbono = (int)$db->lastInsertId();

            $bancoInfo = null;
            if ($metodoPago === 'transferencia' && $idBancoCuenta > 0) {
                $stmtBco = $db->prepare('SELECT * FROM bancos_cuentas WHERE id = :id FOR UPDATE');
                $stmtBco->execute(['id' => $idBancoCuenta]);
                $bancoInfo = $stmtBco->fetch(PDO::FETCH_ASSOC);
                if ($bancoInfo) {
                    $db->prepare('UPDATE bancos_cuentas SET saldo_actual = saldo_actual + :monto WHERE id = :id')
                        ->execute(['monto' => $montoAplicado, 'id' => $idBancoCuenta]);
                    $db->prepare("
                        INSERT INTO bancos_transacciones
                            (id_banco_cuenta, tipo_transaccion, numero_documento, beneficiario, monto, fecha, estado, descripcion)
                        VALUES
                            (:id_banco, 'TRANSFERENCIA', :doc, :benef, :monto, :fecha, 'Cobrado', :desc)
                    ")->execute([
                        'id_banco' => $idBancoCuenta,
                        'doc' => $referencia ?: ('ABONO-' . $cxc['factura_numero']),
                        'benef' => 'Abono CxC #' . $idCxc,
                        'monto' => $montoAplicado,
                        'fecha' => $fechaAbono,
                        'desc' => "Abono a Factura {$cxc['factura_numero']} - Banco {$bancoInfo['banco_nombre']}",
                    ]);
                }
            }

            // Asiento de cobro (Caja/Banco al Debe, Clientes al Haber)
            $partidaId = null;
            if (empty($params['omitir_asiento']) && $montoAplicado > 0.009) {
                $cuentaClientesId = ConfigCuentasModelo::obtenerIdPorClaveOrFail('CLIENTES', $db);
                $cuentaCajaId = ConfigCuentasModelo::obtenerIdPorClaveOrFail('CAJA_PRINCIPAL', $db);
                $idCuentaDebe = ($metodoPago === 'transferencia' && !empty($bancoInfo['id_cuenta_contable']))
                    ? (int)$bancoInfo['id_cuenta_contable']
                    : $cuentaCajaId;
                $contabilidad = new ContabilidadModelo();
                $partidaId = $contabilidad->registrarAsientoContable(
                    $fechaAbono,
                    "Abono a Factura {$cxc['factura_numero']} ({$metodoPago})",
                    'COBRO_CXC',
                    $idAbono,
                    [
                        ['id_cuenta_contable' => $idCuentaDebe, 'debe' => $montoAplicado, 'haber' => 0.0],
                        ['id_cuenta_contable' => $cuentaClientesId, 'debe' => 0.0, 'haber' => $montoAplicado],
                    ]
                );
            }

            if ($transaccionPropia && $db->inTransaction()) {
                $db->commit();
            }

            return [
                'id_abono' => $idAbono,
                'id_cxc' => $idCxc,
                'id_factura' => $idFactura,
                'monto_aplicado' => $montoAplicado,
                'saldo_nuevo' => $nuevoSaldo,
                'estado_cxc' => $nuevoEstadoCxc,
                'fecha_vencimiento_preservada' => $cxc['fecha_vencimiento'],
                'partida_id' => $partidaId,
            ];
        } catch (Throwable $e) {
            if ($transaccionPropia && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Anulación inmutable de factura con motivo obligatorio (base DGI).
     */
    public static function anularFactura(PDO $db, int $idFactura, string $motivo, int $usuarioId = 0): array
    {
        $motivo = trim($motivo);
        if (mb_strlen($motivo) < 5) {
            throw new RuntimeException('Debe indicar un motivo formal de anulación (mínimo 5 caracteres).');
        }

        $transaccionPropia = !$db->inTransaction();
        if ($transaccionPropia) {
            $db->beginTransaction();
        }

        try {
            $stmt = $db->prepare("SELECT * FROM facturas WHERE id = :id FOR UPDATE");
            $stmt->execute(['id' => $idFactura]);
            $fac = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$fac) {
                throw new RuntimeException('Factura no encontrada.');
            }
            if ($fac['estado'] === 'anulada') {
                throw new RuntimeException('La factura ya se encuentra anulada.');
            }

            $db->prepare("
                UPDATE facturas
                SET estado = 'anulada', motivo_anulacion = :mot, anulada_por = :uid, fecha_anulacion = NOW()
                WHERE id = :id
            ")->execute([
                'mot' => $motivo,
                'uid' => $usuarioId > 0 ? $usuarioId : null,
                'id' => $idFactura,
            ]);

            $db->prepare("
                UPDATE cuentas_por_cobrar
                SET saldo = 0.00, estado = 'Pagado', notas = CONCAT(IFNULL(notas, ''), ' | ANULADA: ', :mot)
                WHERE id_factura = :id_fac
            ")->execute([
                'mot' => $motivo,
                'id_fac' => $idFactura,
            ]);

            if (function_exists('registrarBitacora')) {
                registrarBitacora('ventas', 'anular_factura', "Factura {$fac['codigo_completo']} anulada. Motivo: {$motivo}", $idFactura);
            }

            if ($transaccionPropia && $db->inTransaction()) {
                $db->commit();
            }

            return ['ok' => true, 'codigo_completo' => $fac['codigo_completo']];
        } catch (Throwable $e) {
            if ($transaccionPropia && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Marca una impresión para controlar indicador ORIGINAL vs COPIA (base DGI).
     */
    public static function registrarImpresion(PDO $db, int $idFactura): bool
    {
        $stmt = $db->prepare("SELECT veces_impresa FROM facturas WHERE id = :id");
        $stmt->execute(['id' => $idFactura]);
        $veces = (int)$stmt->fetchColumn();
        $esCopia = ($veces >= 1);
        $db->prepare("UPDATE facturas SET veces_impresa = veces_impresa + 1, es_copia = IF(veces_impresa >= 1, 1, es_copia) WHERE id = :id")
            ->execute(['id' => $idFactura]);
        return $esCopia;
    }
}
