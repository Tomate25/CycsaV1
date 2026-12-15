<?php

namespace Cycsa\Modulos\Ventas\Controladores;

use Cycsa\Nucleo\ControladorBase;
use Cycsa\Nucleo\Peticion;
use Cycsa\Nucleo\Respuesta;
use Cycsa\Nucleo\Conexion;
use Cycsa\Modulos\Ventas\Modelos\VentaModelo;
use Cycsa\Modulos\Ventas\Servicios\FacturacionServicio;
use PDO;

class VentasControlador extends ControladorBase {

    private function autorizar(Respuesta $respuesta, string $accion = 'ver'): void {
        if (!isset($_SESSION['usuario_id'])) {
            $respuesta->redirigir('/Cycsa/publico/login');
            exit;
        }

        if (!tienePermiso('ventas', $accion)) {
            $respuesta->redirigir('/Cycsa/publico/panel');
            exit;
        }
    }

    public function index(Peticion $peticion, Respuesta $respuesta): void {
        $this->autorizar($respuesta);
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        $estado = trim((string)($_GET['estado'] ?? 'pendientes'));
        if (!in_array($estado, ['pendientes', 'parciales', 'pagadas', 'todas'], true)) {
            $estado = 'pendientes';
        }
        $busqueda = trim((string)($_GET['q'] ?? ''));
        $modelo = new VentaModelo();

        $this->renderizar('ventas/vistas/index', [
            'titulo' => 'Ventas, Facturación y Cobro - CYCSA',
            'ordenes' => $modelo->obtenerOrdenes($busqueda, $estado),
            'facturas' => $modelo->obtenerFacturasEmitidas($busqueda),
            'conteos' => $modelo->obtenerConteos(),
            'bancos' => $modelo->obtenerBancosActivos(),
            'estado' => $estado,
            'busqueda' => $busqueda,
            'exito' => $_SESSION['exito'] ?? null,
            'error' => $_SESSION['error'] ?? null,
        ]);
        unset($_SESSION['exito'], $_SESSION['error']);
    }

    public function procesarFacturacion(Peticion $peticion, Respuesta $respuesta): void {
        $this->autorizar($respuesta, 'crear_editar');
        if (!$peticion->esPost()) {
            $respuesta->redirigir('/Cycsa/publico/ventas');
            return;
        }

        $datos = $peticion->obtenerDatos();
        if (!isset($datos['csrf_token']) || !hash_equals((string)($_SESSION['csrf_token'] ?? ''), (string)$datos['csrf_token'])) {
            $_SESSION['error'] = 'Token de seguridad inválido o sesión expirada.';
            $respuesta->redirigir('/Cycsa/publico/ventas');
            return;
        }

        $idOS = (int)($datos['id_os'] ?? 0);
        $idCxcExistente = (int)($datos['id_cxc'] ?? 0);
        $metodoPago = strtolower(trim((string)($datos['metodo_pago'] ?? 'efectivo')));
        $monto = (float)str_replace(',', '.', (string)($datos['monto'] ?? 0));
        $fecha = trim((string)($datos['fecha'] ?? date('Y-m-d')));
        $idBancoCuenta = (int)($datos['id_banco_cuenta'] ?? 0);
        $referencia = trim((string)($datos['referencia'] ?? ''));
        $diasCredito = isset($datos['dias_credito']) && $datos['dias_credito'] !== '' ? max(0, (int)$datos['dias_credito']) : null;
        $facturaPersonalizada = trim((string)($datos['factura_numero'] ?? ''));
        $serie = strtoupper(trim((string)($datos['serie'] ?? 'A'))) ?: 'A';
        $exonerada = !empty($datos['exonerada']) ? 1 : 0;
        $numeroExoneracion = trim((string)($datos['numero_exoneracion'] ?? ''));
        $nuevaFacturaParcial = !empty($datos['nueva_factura_parcial']);

        if (($idOS <= 0 && $idCxcExistente <= 0) || $monto <= 0 || !in_array($metodoPago, ['efectivo', 'transferencia', 'credito'], true)) {
            $_SESSION['error'] = 'Los datos de facturación no son válidos.';
            $respuesta->redirigir('/Cycsa/publico/ventas');
            return;
        }
        if ($metodoPago === 'transferencia' && $idBancoCuenta <= 0) {
            $_SESSION['error'] = 'Debe seleccionar una cuenta bancaria para el cobro por transferencia.';
            $respuesta->redirigir('/Cycsa/publico/ventas');
            return;
        }

        $db = Conexion::obtenerInstancia();

        try {
            // Si ya existe una CxC y NO se pidió nueva factura parcial/mensual, registrar abono preservando fecha_vencimiento (B4)
            if ($idCxcExistente > 0 && !$nuevaFacturaParcial) {
                $resAbono = FacturacionServicio::registrarAbono($db, $idCxcExistente, [
                    'monto' => $monto,
                    'metodo_pago' => $metodoPago === 'credito' ? 'efectivo' : $metodoPago,
                    'fecha_abono' => $fecha,
                    'id_banco_cuenta' => $idBancoCuenta,
                    'referencia' => $referencia,
                ]);
                $_SESSION['exito'] = 'Abono de C$ ' . number_format((float)$resAbono['monto_aplicado'], 2) . ' registrado correctamente. Saldo pendiente: C$ ' . number_format((float)$resAbono['saldo_nuevo'], 2);
                $respuesta->redirigir('/Cycsa/publico/ventas');
                return;
            }

            $stmtOS = $db->prepare("
                SELECT os.*, cot.codigo AS cot_codigo, cot.subtotal AS cot_subtotal, cot.impuesto AS cot_iva, cot.total AS cot_total, cot.id_cliente,
                       COALESCE(os.id_cliente_factura, cot.id_cliente_factura, cot.id_cliente) AS id_cliente_factura_efectivo,
                       cli.nombre_razon_social AS cliente_nombre, cli.numero_ruc AS cliente_ruc,
                       COALESCE(cli.exonerado_impuestos, 0) AS cliente_exonerado,
                       COALESCE(cli.vendedor, '') AS cliente_vendedor
                FROM ordenes_servicio os
                JOIN cotizaciones cot ON os.id_cotizacion = cot.id
                JOIN clientes cli ON cli.id = COALESCE(os.id_cliente_factura, cot.id_cliente_factura, cot.id_cliente)
                WHERE os.id = :id
            ");
            $stmtOS->execute(['id' => $idOS]);
            $os = $stmtOS->fetch(PDO::FETCH_ASSOC);
            if (!$os) {
                $_SESSION['error'] = 'Orden de Servicio no encontrada.';
                $respuesta->redirigir('/Cycsa/publico/ventas');
                return;
            }

            // Verificar si ya existe CxC abierta por factura_numero o id_os (para abono vs emisión)
            $facturaNumBuscar = $facturaPersonalizada !== '' ? $facturaPersonalizada : ('FAC-' . $os['cot_codigo']);
            if (!$nuevaFacturaParcial) {
                $stmtCxcExist = $db->prepare("
                    SELECT cxc.*
                    FROM cuentas_por_cobrar cxc
                    LEFT JOIN facturas f ON f.id = cxc.id_factura
                    WHERE (cxc.factura_numero = :fn OR (f.id_os = :id_os AND f.estado <> 'anulada'))
                      AND cxc.saldo > 0.01
                    ORDER BY cxc.id DESC LIMIT 1
                ");
                $stmtCxcExist->execute(['fn' => $facturaNumBuscar, 'id_os' => $idOS]);
                $cxcExist = $stmtCxcExist->fetch(PDO::FETCH_ASSOC);
                if ($cxcExist && $metodoPago !== 'credito') {
                    $resAbono = FacturacionServicio::registrarAbono($db, (int)$cxcExist['id'], [
                        'monto' => $monto,
                        'metodo_pago' => $metodoPago,
                        'fecha_abono' => $fecha,
                        'id_banco_cuenta' => $idBancoCuenta,
                        'referencia' => $referencia,
                    ]);
                    if (function_exists('registrarBitacora')) {
                        registrarBitacora('ventas', 'abono', "Abono C$" . number_format((float)$resAbono['monto_aplicado'], 2) . " a {$cxcExist['factura_numero']}", (int)$cxcExist['id']);
                    }
                    $_SESSION['exito'] = "Abono registrado en factura {$cxcExist['factura_numero']}. Nuevo saldo: C$ " . number_format((float)$resAbono['saldo_nuevo'], 2);
                    $respuesta->redirigir('/Cycsa/publico/ventas');
                    return;
                }
            }

            // Cargar ítems de cotización con unidad_medida
            $stmtItems = $db->prepare("
                SELECT cd.id AS id_detalle_cotizacion, cd.id_producto, cd.codigo_servicio,
                       cd.descripcion_ensayo AS descripcion,
                       COALESCE(NULLIF(cd.unidad_medida, ''), p.unidad_medida, 'Unidad') AS unidad_medida,
                       cd.cantidad, cd.precio_unitario, cd.subtotal
                FROM cotizacion_detalles cd
                LEFT JOIN productos p ON p.id = cd.id_producto
                WHERE cd.id_cotizacion = :id_cot
                ORDER BY cd.id ASC
            ");
            $stmtItems->execute(['id_cot' => (int)$os['id_cotizacion']]);
            $itemsCot = $stmtItems->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $esParcialOMensual = ($nuevaFacturaParcial || abs($monto - (float)$os['cot_total']) > 0.50);
            $exonerarEfectivo = ($exonerada === 1 || !empty($os['cliente_exonerado'])) ? 1 : 0;

            $res = FacturacionServicio::emitirFactura($db, [
                'id_cliente' => (int)($os['id_cliente_factura_efectivo'] ?: $os['id_cliente']),
                'id_os' => $idOS,
                'id_cotizacion' => (int)$os['id_cotizacion'],
                'serie' => $serie,
                'codigo_completo' => $facturaPersonalizada,
                'metodo_pago' => $metodoPago,
                'fecha_emision' => $fecha,
                'dias_credito' => $diasCredito,
                'id_banco_cuenta' => $idBancoCuenta,
                'referencia' => $referencia,
                'exonerada' => $exonerarEfectivo,
                'numero_exoneracion' => $numeroExoneracion,
                'vendedor_nombre' => (string)($os['cliente_vendedor'] ?: ($_SESSION['usuario_nombre'] ?? '')),
                'items' => $esParcialOMensual ? [] : $itemsCot,
                'monto_total' => $esParcialOMensual ? $monto : (float)$os['cot_total'],
                'monto_cobrado' => $metodoPago === 'credito' ? 0.0 : $monto,
                'concepto_general' => "Servicios de laboratorio O/S {$os['codigo_os']} ({$os['nombre_proyecto']})",
            ]);

            $descripcion = "Facturación registrada en Ventas: {$res['codigo_completo']} | O/S: {$os['codigo_os']} | C$" . number_format((float)$res['total'], 2) . ' | ' . ucfirst($metodoPago);
            if (!empty($res['partida_id'])) {
                $descripcion .= ' | Asiento PD-' . str_pad((string)$res['partida_id'], 5, '0', STR_PAD_LEFT);
            }
            if (function_exists('registrarBitacora')) {
                registrarBitacora('ventas', 'facturacion', $descripcion, $idOS);
                registrarBitacora('contabilidad', 'facturacion', $descripcion, (int)$res['id_cxc']);
            }
            $_SESSION['exito'] = "Factura {$res['codigo_completo']} emitida correctamente desde Ventas.";
        } catch (\Throwable $e) {
            error_log('Error en Ventas/procesarFacturacion: ' . $e->getMessage());
            $_SESSION['error'] = $e->getMessage();
        }

        $respuesta->redirigir('/Cycsa/publico/ventas');
    }

    public function anularFactura(Peticion $peticion, Respuesta $respuesta): void {
        $this->autorizar($respuesta, 'crear_editar');
        $datos = $peticion->obtenerDatos();
        $idFactura = (int)($datos['id_factura'] ?? 0);
        $motivo = trim((string)($datos['motivo_anulacion'] ?? ''));

        try {
            $db = Conexion::obtenerInstancia();
            $res = FacturacionServicio::anularFactura($db, $idFactura, $motivo, (int)($_SESSION['usuario_id'] ?? 0));
            $_SESSION['exito'] = "Factura {$res['codigo_completo']} anulada formalmente con registro en bitácora.";
        } catch (\Throwable $e) {
            $_SESSION['error'] = 'No se pudo anular la factura: ' . $e->getMessage();
        }
        $respuesta->redirigir('/Cycsa/publico/ventas');
    }

    public function imprimirFactura(Peticion $peticion, Respuesta $respuesta): void {
        $this->autorizar($respuesta);
        $idFactura = (int)($_GET['id_factura'] ?? 0);
        $idOS = (int)($_GET['id_os'] ?? 0);
        $facturaNumParam = trim((string)($_GET['factura'] ?? ''));
        $formato = strtolower(trim((string)($_GET['formato'] ?? 'carta')));
        $db = Conexion::obtenerInstancia();

        $factura = null;
        $cxc = null;
        $os = null;
        $items = [];

        // 1. Buscar factura real por id_factura, codigo_completo o id_os (Fix B1–B3)
        try {
            if ($idFactura > 0) {
                $st = $db->prepare("SELECT * FROM facturas WHERE id = :id LIMIT 1");
                $st->execute(['id' => $idFactura]);
                $factura = $st->fetch(PDO::FETCH_ASSOC) ?: null;
            } elseif ($facturaNumParam !== '') {
                $st = $db->prepare("SELECT * FROM facturas WHERE codigo_completo = :cod LIMIT 1");
                $st->execute(['cod' => $facturaNumParam]);
                $factura = $st->fetch(PDO::FETCH_ASSOC) ?: null;
            } elseif ($idOS > 0) {
                $st = $db->prepare("SELECT * FROM facturas WHERE id_os = :id_os ORDER BY id DESC LIMIT 1");
                $st->execute(['id_os' => $idOS]);
                $factura = $st->fetch(PDO::FETCH_ASSOC) ?: null;
            }
        } catch (\Throwable $e) {
            $factura = null;
        }

        if ($factura) {
            $idOS = $idOS > 0 ? $idOS : (int)($factura['id_os'] ?? 0);
            $facturaNum = (string)$factura['codigo_completo'];
            $esCopiaImpresion = FacturacionServicio::registrarImpresion($db, (int)$factura['id']);
            $factura['es_copia_actual'] = $esCopiaImpresion ? 1 : 0;

            $stCxc = $db->prepare("SELECT * FROM cuentas_por_cobrar WHERE id_factura = :id_fac LIMIT 1");
            $stCxc->execute(['id_fac' => (int)$factura['id']]);
            $cxc = $stCxc->fetch(PDO::FETCH_ASSOC) ?: null;

            $stDet = $db->prepare("SELECT *, descripcion AS descripcion_ensayo FROM factura_detalles WHERE id_factura = :id_fac ORDER BY orden ASC, id ASC");
            $stDet->execute(['id_fac' => (int)$factura['id']]);
            $items = $stDet->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } else {
            $facturaNum = $facturaNumParam;
        }

        $sqlBase = "SELECT os.*, cot.codigo AS cot_codigo, cot.total AS cot_total, cot.id_cliente,
                           COALESCE(os.id_cliente_factura, cot.id_cliente_factura, cot.id_cliente) AS id_cliente_factura_efectivo,
                           cot.subtotal AS cot_subtotal, cot.impuesto AS cot_iva, cot.condicion_pago,
                           cli.nombre_razon_social AS cliente_nombre, cli.numero_ruc AS cliente_ruc,
                           cli.direccion AS cliente_direccion, cli.telefono AS cliente_telefono,
                           cli.email AS cliente_email, cli.contacto_nombre
                    FROM ordenes_servicio os
                    JOIN cotizaciones cot ON os.id_cotizacion = cot.id
                    JOIN clientes cli ON cli.id = COALESCE(os.id_cliente_factura, cot.id_cliente_factura, cot.id_cliente)";

        if ($idOS > 0) {
            $stmt = $db->prepare($sqlBase . ' WHERE os.id = :id');
            $stmt->execute(['id' => $idOS]);
            $os = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        } elseif ($factura) {
            $stmtCli = $db->prepare("SELECT id, nombre_razon_social AS cliente_nombre, numero_ruc AS cliente_ruc, direccion AS cliente_direccion, telefono AS cliente_telefono, email AS cliente_email, contacto_nombre FROM clientes WHERE id = :id");
            $stmtCli->execute(['id' => (int)$factura['id_cliente']]);
            $cliRow = $stmtCli->fetch(PDO::FETCH_ASSOC) ?: [];
            $os = array_merge($cliRow, [
                'codigo_os' => 'DIRECTA',
                'cot_codigo' => $factura['referencia_nota_cobro'] ? ('NDC-' . $factura['referencia_nota_cobro']) : '-',
                'cot_total' => $factura['total'],
                'cot_subtotal' => $factura['subtotal'],
                'cot_iva' => $factura['iva'],
                'condicion_pago' => $factura['tipo_pago'] === 'credito' ? ('Crédito ' . $factura['plazo_dias'] . ' días') : 'Contado',
                'nombre_proyecto' => $factura['observaciones'] ?? '',
                'atencion_a' => $cliRow['contacto_nombre'] ?? '',
                'fecha_emision' => $factura['fecha_emision'],
            ]);
        } elseif ($facturaNumParam !== '') {
            $stmt = $db->prepare($sqlBase . " JOIN cuentas_por_cobrar cxc ON cxc.factura_numero = CONCAT('FAC-', cot.codigo) WHERE cxc.factura_numero = :fn LIMIT 1");
            $stmt->execute(['fn' => $facturaNumParam]);
            $os = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        if (!$os) {
            $_SESSION['error'] = 'Factura u Orden de Servicio no encontrada.';
            $respuesta->redirigir('/Cycsa/publico/ventas');
            return;
        }

        if ($facturaNum === '') {
            $facturaNum = 'FAC-' . ($os['cot_codigo'] ?? '0000');
        }
        if (!$cxc) {
            $stmt = $db->prepare('SELECT * FROM cuentas_por_cobrar WHERE factura_numero = :fn LIMIT 1');
            $stmt->execute(['fn' => $facturaNum]);
            $cxc = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        if (empty($items) && !empty($os['id_cotizacion'])) {
            $stmt = $db->prepare("
                SELECT cd.*, p.nombre_comercial, COALESCE(NULLIF(cd.unidad_medida, ''), p.unidad_medida, 'Unidad') AS unidad_medida
                FROM cotizacion_detalles cd
                LEFT JOIN productos p ON cd.id_producto = p.id
                WHERE cd.id_cotizacion = :id ORDER BY cd.id ASC
            ");
            $stmt->execute(['id' => $os['id_cotizacion']]);
            $items = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }

        $transaccionBancaria = null;
        $asientoDiario = null;
        if ($cxc) {
            $stmt = $db->prepare("SELECT bt.*, bc.banco_nombre, bc.numero_cuenta, bc.moneda
                                  FROM bancos_transacciones bt JOIN bancos_cuentas bc ON bt.id_banco_cuenta = bc.id
                                  WHERE bt.descripcion LIKE :pat ORDER BY bt.id DESC LIMIT 1");
            $stmt->execute(['pat' => '%' . $facturaNum . '%']);
            $transaccionBancaria = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt = $db->prepare("SELECT pd.*, pdd.debe, pdd.haber, cc.codigo AS cuenta_codigo, cc.nombre AS cuenta_nombre
                                  FROM partidas_diario pd JOIN partidas_diario_detalles pdd ON pd.id = pdd.id_partida
                                  JOIN cuentas_contables cc ON pdd.id_cuenta_contable = cc.id
                                  WHERE pd.origen_id = :id ORDER BY pd.id DESC");
            $stmt->execute(['id' => $cxc['id']]);
            $asientoDiario = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        if ($formato === 'preimpreso') {
            require dirname(__DIR__) . '/Vistas/factura_preimpreso.php';
            exit;
        }

        require dirname(__DIR__) . '/Vistas/factura_print.php';
        exit;
    }
}
