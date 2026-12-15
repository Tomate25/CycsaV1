<?php

namespace Cycsa\Modulos\Contabilidad\Modelos;

use Cycsa\Nucleo\ModeloBase;
use PDO;
use Exception;
use Throwable;

class ContabilidadModelo extends ModeloBase {

    // ==========================================
    // 1. Cuentas Contables (Catálogo de Cuentas)
    // ==========================================

    public function obtenerCuentas(string $busqueda = ''): array {
        if ($busqueda !== '') {
            $sql = "SELECT c1.*, c2.nombre AS nombre_padre, c2.codigo AS codigo_padre 
                    FROM cuentas_contables c1
                    LEFT JOIN cuentas_contables c2 ON c1.id_padre = c2.id
                    WHERE c1.codigo LIKE :q1 
                       OR c1.nombre LIKE :q2 
                       OR c1.categoria LIKE :q3
                    ORDER BY c1.codigo ASC";
            $stmt = $this->db->prepare($sql);
            $termino = '%' . trim($busqueda) . '%';
            $stmt->execute([
                'q1' => $termino,
                'q2' => $termino,
                'q3' => $termino
            ]);
        } else {
            $sql = "SELECT c1.*, c2.nombre AS nombre_padre, c2.codigo AS codigo_padre 
                    FROM cuentas_contables c1
                    LEFT JOIN cuentas_contables c2 ON c1.id_padre = c2.id
                    ORDER BY c1.codigo ASC";
            $stmt = $this->db->prepare($sql);
            $stmt->execute();
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerCuentasDetalle(): array {
        $sql = "SELECT id, codigo, nombre, categoria 
                FROM cuentas_contables 
                WHERE tipo = 'DETALLE' AND activo = 1 
                ORDER BY codigo ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerCuentasMayor(): array {
        $sql = "SELECT id, codigo, nombre, categoria 
                FROM cuentas_contables 
                WHERE tipo = 'MAYOR' AND activo = 1 
                ORDER BY codigo ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function codigoExiste(string $codigo): bool {
        $sql = "SELECT COUNT(*) FROM cuentas_contables WHERE codigo = :codigo";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['codigo' => trim($codigo)]);
        return $stmt->fetchColumn() > 0;
    }

    public function guardarCuenta(array $datos): bool {
        $sql = "INSERT INTO cuentas_contables (codigo, nombre, tipo, categoria, id_padre, tipo_cuenta_detalle, tipo_cuenta_mayor) 
                VALUES (:codigo, :nombre, :tipo, :categoria, :id_padre, :tipo_cuenta_detalle, :tipo_cuenta_mayor)";
        
        $id_padre = !empty($datos['id_padre']) ? (int)$datos['id_padre'] : null;
        $tipo_cuenta_detalle = !empty(trim($datos['tipo_cuenta_detalle'])) ? trim($datos['tipo_cuenta_detalle']) : null;
        $tipo_cuenta_mayor = !empty(trim($datos['tipo_cuenta_mayor'])) ? trim($datos['tipo_cuenta_mayor']) : null;

        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            'codigo' => trim($datos['codigo']),
            'nombre' => trim($datos['nombre']),
            'tipo' => $datos['tipo'],
            'categoria' => $datos['categoria'],
            'id_padre' => $id_padre,
            'tipo_cuenta_detalle' => $tipo_cuenta_detalle,
            'tipo_cuenta_mayor' => $tipo_cuenta_mayor
        ]);
    }

    // ==========================================
    // 2. Cuentas por Cobrar (CXC)
    // ==========================================

    public function obtenerCxc(string $busqueda = '', string $filtroAntiguedad = ''): array {
        $sql = "SELECT cxc.*, cl.nombre_razon_social AS cliente_nombre, cc.nombre AS cuenta_nombre, cc.codigo AS cuenta_codigo
                FROM cuentas_por_cobrar cxc
                LEFT JOIN clientes cl ON cxc.id_cliente = cl.id
                LEFT JOIN cuentas_contables cc ON cxc.id_cuenta_contable = cc.id";
        
        if ($busqueda !== '') {
            $sql .= " WHERE cl.nombre_razon_social LIKE :q1 
                        OR cxc.factura_numero LIKE :q2 
                        OR cxc.estado LIKE :q3
                     ORDER BY cxc.id DESC";
            $stmt = $this->db->prepare($sql);
            $termino = '%' . trim($busqueda) . '%';
            $stmt->execute([
                'q1' => $termino,
                'q2' => $termino,
                'q3' => $termino
            ]);
        } else {
            $sql .= " ORDER BY cxc.id DESC";
            $stmt = $this->db->prepare($sql);
            $stmt->execute();
        }
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Procesar antigüedad para cada cuenta por cobrar
        $procesadas = [];
        foreach ($filas as $fila) {
            $proc = $this->procesarAntiguedadFila($fila);
            if ($filtroAntiguedad !== '') {
                if ($filtroAntiguedad === 'vencido') {
                    if (($proc['dias_mora'] ?? 0) <= 0 || ($proc['saldo'] ?? 0) <= 0) {
                        continue;
                    }
                } elseif ($proc['antiguedad_categoria'] !== $filtroAntiguedad) {
                    continue;
                }
            }
            $procesadas[] = $proc;
        }

        return $procesadas;
    }

    /**
     * Procesa y clasifica una cuenta por cobrar en cubetas de antigüedad (Al día, 1-30d, 31-60d, +60d).
     */
    public function procesarAntiguedadFila(array $cxc): array {
        $hoy = date('Y-m-d');
        $saldo = (float)($cxc['saldo'] ?? 0);
        $estado = $cxc['estado'] ?? 'Pendiente';
        $tieneVencimientoExplicito = !empty($cxc['fecha_vencimiento']);

        // Determinar fecha de vencimiento real o comercial (30 días estándar si no se asignó fecha específica)
        $fechaEmision = !empty($cxc['fecha_emision']) ? substr($cxc['fecha_emision'], 0, 10) : $hoy;
        if ($tieneVencimientoExplicito) {
            $fechaVenc = substr($cxc['fecha_vencimiento'], 0, 10);
        } else {
            $fechaVenc = date('Y-m-d', strtotime($fechaEmision . ' + 30 days'));
        }

        $cxc['fecha_vencimiento_calculada'] = $fechaVenc;
        $cxc['tiene_vencimiento_explicito'] = $tieneVencimientoExplicito;

        if ($saldo <= 0.001 || $estado === 'Pagado') {
            $cxc['dias_mora'] = 0;
            $cxc['dias_faltantes'] = 0;
            $cxc['antiguedad_categoria'] = 'pagado';
            $cxc['antiguedad_cat'] = 'pagado';
            $cxc['antiguedad_label'] = 'Pagado';
            $cxc['antiguedad_badge_class'] = 'badge-ant-pagado';
            $cxc['antiguedad_icono'] = 'fa-solid fa-check-double';
            return $cxc;
        }

        $diffSegundos = strtotime($hoy) - strtotime($fechaVenc);
        $diasDiff = (int)floor($diffSegundos / 86400);

        if ($diasDiff <= 0) {
            // Corriente / Al Día
            $diasFaltantes = abs($diasDiff);
            $cxc['dias_mora'] = 0;
            $cxc['dias_faltantes'] = $diasFaltantes;
            $cxc['antiguedad_categoria'] = 'corriente';
            $cxc['antiguedad_cat'] = 'corriente';
            $cxc['antiguedad_label'] = ($diasFaltantes === 0) ? 'Vence Hoy' : "Al Día ({$diasFaltantes}d)";
            $cxc['antiguedad_badge_class'] = 'badge-ant-corriente';
            $cxc['antiguedad_icono'] = 'fa-solid fa-circle-check';
        } else {
            // Vencido en mora
            $diasMora = $diasDiff;
            $cxc['dias_mora'] = $diasMora;
            $cxc['dias_faltantes'] = 0;

            if ($diasMora <= 30) {
                $cxc['antiguedad_categoria'] = '1_30';
                $cxc['antiguedad_cat'] = '1_30';
                $cxc['antiguedad_label'] = "Mora {$diasMora}d (1-30)";
                $cxc['antiguedad_badge_class'] = 'badge-ant-1-30';
                $cxc['antiguedad_icono'] = 'fa-solid fa-clock';
            } elseif ($diasMora <= 60) {
                $cxc['antiguedad_categoria'] = '31_60';
                $cxc['antiguedad_cat'] = '31_60';
                $cxc['antiguedad_label'] = "Mora {$diasMora}d (31-60)";
                $cxc['antiguedad_badge_class'] = 'badge-ant-31-60';
                $cxc['antiguedad_icono'] = 'fa-solid fa-triangle-exclamation';
            } else {
                $cxc['antiguedad_categoria'] = 'mas_60';
                $cxc['antiguedad_cat'] = 'mas_60';
                $cxc['antiguedad_label'] = "Mora {$diasMora}d (+60)";
                $cxc['antiguedad_badge_class'] = 'badge-ant-mas-60';
                $cxc['antiguedad_icono'] = 'fa-solid fa-triangle-exclamation';
            }
        }

        return $cxc;
    }

    /**
     * Genera un resumen analítico con las métricas consolidadas de antigüedad de saldos.
     */
    public function obtenerResumenAntiguedadCxc(array $todasCxc): array {
        $resumen = [
            'total_registrado' => 0.0,
            'total_cobrado' => 0.0,
            'total_saldo_pendiente' => 0.0,
            'total_corriente' => 0.0,
            'conteo_corriente' => 0,
            'cant_corriente' => 0,
            'total_mora_1_30' => 0.0,
            'conteo_mora_1_30' => 0,
            'cant_1_30' => 0,
            'total_mora_31_60' => 0.0,
            'conteo_mora_31_60' => 0,
            'cant_31_60' => 0,
            'total_mora_mas_60' => 0.0,
            'conteo_mora_mas_60' => 0,
            'cant_mas_60' => 0,
            'total_vencido' => 0.0,
            'conteo_vencido' => 0,
            'cant_vencido' => 0,
            'total_pagado' => 0.0,
            'conteo_pagado' => 0,
            'cant_pagado' => 0,
            'porcentaje_vencido' => 0.0,
            'conteo_total' => count($todasCxc)
        ];

        foreach ($todasCxc as $cxc) {
            if (!isset($cxc['antiguedad_categoria'])) {
                $cxc = $this->procesarAntiguedadFila($cxc);
            }

            $monto = (float)($cxc['monto'] ?? 0);
            $saldo = (float)($cxc['saldo'] ?? 0);
            $cobrado = $monto - $saldo;
            $cat = $cxc['antiguedad_categoria'] ?? 'corriente';

            $resumen['total_registrado'] += $monto;
            $resumen['total_saldo_pendiente'] += $saldo;
            $resumen['total_cobrado'] += $cobrado;

            if ($cat === 'corriente') {
                $resumen['total_corriente'] += $saldo;
                $resumen['conteo_corriente']++;
            } elseif ($cat === '1_30') {
                $resumen['total_mora_1_30'] += $saldo;
                $resumen['conteo_mora_1_30']++;
                $resumen['total_vencido'] += $saldo;
                $resumen['conteo_vencido']++;
            } elseif ($cat === '31_60') {
                $resumen['total_mora_31_60'] += $saldo;
                $resumen['conteo_mora_31_60']++;
                $resumen['total_vencido'] += $saldo;
                $resumen['conteo_vencido']++;
            } elseif ($cat === 'mas_60') {
                $resumen['total_mora_mas_60'] += $saldo;
                $resumen['conteo_mora_mas_60']++;
                $resumen['total_vencido'] += $saldo;
                $resumen['conteo_vencido']++;
            } elseif ($cat === 'pagado') {
                $resumen['total_pagado'] += $monto;
                $resumen['conteo_pagado']++;
            }
        }

        // Aliases de cantidad para conveniencia en vistas y reportes
        $resumen['cant_corriente'] = $resumen['conteo_corriente'];
        $resumen['cant_1_30'] = $resumen['conteo_mora_1_30'];
        $resumen['cant_31_60'] = $resumen['conteo_mora_31_60'];
        $resumen['cant_mas_60'] = $resumen['conteo_mora_mas_60'];
        $resumen['cant_vencido'] = $resumen['conteo_vencido'];
        $resumen['cant_pagado'] = $resumen['conteo_pagado'];

        if ($resumen['total_saldo_pendiente'] > 0.001) {
            $resumen['porcentaje_vencido'] = round(($resumen['total_vencido'] / $resumen['total_saldo_pendiente']) * 100, 1);
        }

        return $resumen;
    }


    public function guardarCxc(array $datos): bool {
        try {
            $this->db->beginTransaction();
            $sql = "INSERT INTO cuentas_por_cobrar (id_cliente, id_cuenta_contable, factura_numero, monto, saldo, estado, fecha_emision, fecha_vencimiento, notas) 
                    VALUES (:id_cliente, :id_cuenta_contable, :factura_numero, :monto, :saldo, 'Pendiente', :fecha_emision, :fecha_vencimiento, :notas)";
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                'id_cliente' => !empty($datos['id_cliente']) ? (int)$datos['id_cliente'] : null,
                'id_cuenta_contable' => !empty($datos['id_cuenta_contable']) ? (int)$datos['id_cuenta_contable'] : null,
                'factura_numero' => trim($datos['factura_numero']),
                'monto' => (float)$datos['monto'],
                'saldo' => (float)$datos['monto'],
                'fecha_emision' => $datos['fecha_emision'],
                'fecha_vencimiento' => !empty($datos['fecha_vencimiento']) ? $datos['fecha_vencimiento'] : null,
                'notas' => !empty($datos['notas']) ? trim($datos['notas']) : null
            ]);

            $cxcId = (int)$this->db->lastInsertId();
            $cxcAcc = !empty($datos['id_cuenta_contable']) ? (int)$datos['id_cuenta_contable'] : null;
            
            // Buscar la cuenta contable de cobro asignada al cliente
            if (!$cxcAcc && !empty($datos['id_cliente'])) {
                $stmtCl = $this->db->prepare("SELECT cuenta_cxc FROM clientes WHERE id = :id");
                $stmtCl->execute(['id' => $datos['id_cliente']]);
                $cuentaCxcStr = $stmtCl->fetchColumn();
                if ($cuentaCxcStr) {
                    $parts = explode(' / ', $cuentaCxcStr);
                    $codigo = trim($parts[0]);
                    if (!empty($codigo)) {
                        $stmtCta = $this->db->prepare("SELECT id FROM cuentas_contables WHERE codigo = :codigo LIMIT 1");
                        $stmtCta->execute(['codigo' => $codigo]);
                        $cxcAccVal = $stmtCta->fetchColumn();
                        if ($cxcAccVal) {
                            $cxcAcc = (int)$cxcAccVal;
                        }
                    }
                }
            }

            if (!$cxcAcc) {
                // Encontrar la cuenta estándar 10102 o 103 de cobro
                $stmtF = $this->db->prepare("SELECT id FROM cuentas_contables WHERE (codigo LIKE '10102%' OR codigo LIKE '103%') AND tipo = 'DETALLE' ORDER BY codigo ASC LIMIT 1");
                $stmtF->execute();
                $cxcAcc = ConfigCuentasModelo::obtenerIdPorClave('CLIENTES', $this->db);
                if (!$cxcAcc) {
                    $cxcAcc = (int)$stmtF->fetchColumn();
                }
                if (!$cxcAcc) {
                    throw new \RuntimeException("La cuenta contable 'CLIENTES' no está configurada en config_cuentas.");
                }
            }


            // Register Journal Entry (Debit Client / Credit Sales Revenue)
            $incomeAcc = ConfigCuentasModelo::obtenerIdPorClave('INGRESO_LAB_G', $this->db);
            if (!$incomeAcc) {
                $incomeAcc = (int)$this->db->query("SELECT id FROM cuentas_contables WHERE codigo LIKE '40101%' AND tipo = 'DETALLE' LIMIT 1")->fetchColumn() ?: 208; // TODO config: fallback legacy catálogo ingresos
            }
            $this->registrarAsientoContable(
                $datos['fecha_emision'],
                "Registro de Venta / Factura N° " . $datos['factura_numero'],
                'CXC',
                $cxcId,
                [
                    ['id_cuenta_contable' => $cxcAcc, 'debe' => $datos['monto'], 'haber' => 0.0],
                    ['id_cuenta_contable' => $incomeAcc, 'debe' => 0.0, 'haber' => $datos['monto']]
                ]
            );

            $this->db->commit();
            return true;
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log("Error en guardarCxc: " . $e->getMessage());
            return false;
        }
    }

    public function registrarPagoCxc(int $idCxc, float $monto, int $idBancoCuenta, string $referencia, string $fecha): bool {
        try {
            $this->db->beginTransaction();

            // 1. Obtener la CXC y validar saldo
            $stmt = $this->db->prepare("SELECT * FROM cuentas_por_cobrar WHERE id = :id FOR UPDATE");
            $stmt->execute(['id' => $idCxc]);
            $cxc = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$cxc) {
                throw new Exception("Cuenta por cobrar no encontrada.");
            }
            
            if ($monto <= 0) {
                throw new Exception("El monto debe ser mayor a cero.");
            }

            if ($monto > $cxc['saldo']) {
                throw new Exception("El monto del pago excede el saldo pendiente (" . $cxc['saldo'] . ").");
            }

            $nuevoSaldo = $cxc['saldo'] - $monto;
            $nuevoEstado = $nuevoSaldo <= 0 ? 'Pagado' : 'Parcial';

            // 2. Actualizar la CXC (preservando fecha_vencimiento intacta — Bug B4)
            $updCxc = $this->db->prepare("UPDATE cuentas_por_cobrar SET saldo = :saldo, estado = :estado WHERE id = :id");
            $updCxc->execute([
                'saldo' => $nuevoSaldo,
                'estado' => $nuevoEstado,
                'id' => $idCxc
            ]);

            // 2b. Registrar abono real en cxc_abonos y sincronizar estado de factura (CAR-01)
            try {
                $idFacCxc = !empty($cxc['id_factura']) ? (int)$cxc['id_factura'] : null;
                $this->db->prepare("
                    INSERT INTO cxc_abonos (id_cxc, id_factura, fecha_abono, monto, metodo_pago, id_banco_cuenta, referencia, notas, usuario_id)
                    VALUES (:id_cxc, :id_fac, :fec, :monto, 'transferencia', :bco, :ref, 'Pago registrado desde Contabilidad CXC', :uid)
                ")->execute([
                    'id_cxc' => $idCxc,
                    'id_fac' => $idFacCxc,
                    'fec' => $fecha,
                    'monto' => $monto,
                    'bco' => $idBancoCuenta > 0 ? $idBancoCuenta : null,
                    'ref' => $referencia !== '' ? $referencia : null,
                    'uid' => (int)($_SESSION['usuario_id'] ?? 0) ?: null,
                ]);
                if ($idFacCxc) {
                    $estFac = $nuevoSaldo <= 0.01 ? 'pagada' : 'parcial';
                    $this->db->prepare("UPDATE facturas SET estado = :est WHERE id = :id AND estado <> 'anulada'")
                        ->execute(['est' => $estFac, 'id' => $idFacCxc]);
                }
            } catch (\Throwable $eAb) {
                error_log('ContabilidadModelo::registrarPagoCxc cxc_abonos warn: ' . $eAb->getMessage());
            }

            // 3. Obtener el banco para registrar el ingreso
            $stmtBco = $this->db->prepare("SELECT * FROM bancos_cuentas WHERE id = :id FOR UPDATE");
            $stmtBco->execute(['id' => $idBancoCuenta]);
            $banco = $stmtBco->fetch(PDO::FETCH_ASSOC);

            if (!$banco) {
                throw new Exception("Cuenta bancaria no encontrada.");
            }

            $nuevoSaldoBanco = $banco['saldo_actual'] + $monto;

            // 4. Actualizar el saldo del banco
            $updBco = $this->db->prepare("UPDATE bancos_cuentas SET saldo_actual = :saldo WHERE id = :id");
            $updBco->execute([
                'saldo' => $nuevoSaldoBanco,
                'id' => $idBancoCuenta
            ]);

            // 5. Insertar la transacción bancaria
            $insTx = $this->db->prepare("
                INSERT INTO bancos_transacciones (id_banco_cuenta, tipo_transaccion, numero_documento, beneficiario, monto, fecha, estado, descripcion)
                VALUES (:id_banco_cuenta, 'DEPOSITO', :numero_documento, :beneficiario, :monto, :fecha, 'Cobrado', :descripcion)
            ");
            
            // Obtener el nombre del cliente
            $stmtCli = $this->db->prepare("SELECT nombre_razon_social FROM clientes WHERE id = :id");
            $stmtCli->execute(['id' => $cxc['id_cliente']]);
            $clienteNombre = $stmtCli->fetchColumn() ?: 'Cliente General';

            $insTx->execute([
                'id_banco_cuenta' => $idBancoCuenta,
                'numero_documento' => !empty($referencia) ? trim($referencia) : 'REF-' . $idCxc,
                'beneficiario' => $clienteNombre,
                'monto' => $monto,
                'fecha' => $fecha,
                'descripcion' => "Abono a Factura / Cotización N° " . $cxc['factura_numero']
            ]);

            // Register Asiento for Pago CXC
            // Debit: Bank Account ($idBancoCuenta -> id_cuenta_contable)
            // Credit: Client Account ($cxc['id_cuenta_contable'])
            $cxcAcc = $cxc['id_cuenta_contable'];
            if (!$cxcAcc) {
                $stmtF = $this->db->prepare("SELECT id FROM cuentas_contables WHERE (codigo LIKE '10102%' OR codigo LIKE '103%') AND tipo = 'DETALLE' ORDER BY codigo ASC LIMIT 1");
                $stmtF->execute();
                $cxcAcc = (int)($stmtF->fetchColumn() ?: 13);
            }

            $this->registrarAsientoContable(
                $fecha,
                "Abono a Factura N° " . $cxc['factura_numero'] . " - Ref: " . $referencia,
                'CXC_PAGO',
                $idCxc,
                [
                    ['id_cuenta_contable' => $banco['id_cuenta_contable'], 'debe' => $monto, 'haber' => 0.0],
                    ['id_cuenta_contable' => $cxcAcc, 'debe' => 0.0, 'haber' => $monto]
                ]
            );

            $this->db->commit();
            return true;
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log("Error en registrarPagoCxc: " . $e->getMessage());
            return false;
        }
    }

    // ==========================================
    // 3. Cuentas por Pagar (CXP)
    // ==========================================

    public function obtenerCxp(string $busqueda = ''): array {
        $sql = "SELECT cxp.*, cc.nombre AS cuenta_nombre, cc.codigo AS cuenta_codigo
                FROM cuentas_por_pagar cxp
                LEFT JOIN cuentas_contables cc ON cxp.id_cuenta_contable = cc.id";
        
        if ($busqueda !== '') {
            $sql .= " WHERE cxp.proveedor_nombre LIKE :q1 
                        OR cxp.factura_numero LIKE :q2 
                        OR cxp.estado LIKE :q3
                     ORDER BY cxp.id DESC";
            $stmt = $this->db->prepare($sql);
            $termino = '%' . trim($busqueda) . '%';
            $stmt->execute([
                'q1' => $termino,
                'q2' => $termino,
                'q3' => $termino
            ]);
        } else {
            $sql .= " ORDER BY cxp.id DESC";
            $stmt = $this->db->prepare($sql);
            $stmt->execute();
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function guardarCxp(array $datos): bool {
        try {
            $this->db->beginTransaction();

            $proveedorId = !empty($datos['proveedor_id']) ? (int)$datos['proveedor_id'] : null;
            $ordenCompraId = !empty($datos['orden_compra_id']) ? (int)$datos['orden_compra_id'] : null;
            $recepcionId = !empty($datos['recepcion_id']) ? (int)$datos['recepcion_id'] : null;

            $proveedorNombre = trim($datos['proveedor_nombre'] ?? '');
            if ($proveedorId !== null && $proveedorNombre === '') {
                $stmtProv = $this->db->prepare("SELECT razon_social FROM proveedores WHERE id = :id LIMIT 1");
                $stmtProv->execute(['id' => $proveedorId]);
                $nom = $stmtProv->fetchColumn();
                if ($nom) {
                    $proveedorNombre = (string)$nom;
                }
            }

            $sql = "INSERT INTO cuentas_por_pagar (proveedor_id, orden_compra_id, recepcion_id, proveedor_nombre, id_cuenta_contable, factura_numero, monto, saldo, estado, fecha_emision, fecha_vencimiento, notas) 
                    VALUES (:proveedor_id, :orden_compra_id, :recepcion_id, :proveedor_nombre, :id_cuenta_contable, :factura_numero, :monto, :saldo, 'Pendiente', :fecha_emision, :fecha_vencimiento, :notas)";
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                'proveedor_id' => $proveedorId,
                'orden_compra_id' => $ordenCompraId,
                'recepcion_id' => $recepcionId,
                'proveedor_nombre' => $proveedorNombre,
                'id_cuenta_contable' => !empty($datos['id_cuenta_contable']) ? (int)$datos['id_cuenta_contable'] : null,
                'factura_numero' => trim($datos['factura_numero']),
                'monto' => (float)$datos['monto'],
                'saldo' => (float)$datos['monto'],
                'fecha_emision' => $datos['fecha_emision'],
                'fecha_vencimiento' => !empty($datos['fecha_vencimiento']) ? $datos['fecha_vencimiento'] : null,
                'notas' => !empty($datos['notas']) ? trim($datos['notas']) : null
            ]);

            $cxpId = (int)$this->db->lastInsertId();
            $expenseAcc = !empty($datos['id_cuenta_contable']) ? (int)$datos['id_cuenta_contable'] : null;
            if (!$expenseAcc) {
                $expenseAcc = ConfigCuentasModelo::obtenerIdPorClave('COSTO_MAT_LAB', $this->db);
                if (!$expenseAcc) {
                    $expenseAcc = (int)$this->db->query("SELECT id FROM cuentas_contables WHERE codigo LIKE '50103%' AND tipo = 'DETALLE' LIMIT 1")->fetchColumn() ?: 221; // TODO config: fallback legacy catálogo costos
                }
            }

            // Usar ConfigCuentasModelo::obtenerIdPorClave('PROVEEDORES') dinámicamente en lugar del ID hardcodeado 121
            $cuentaProveedoresId = ConfigCuentasModelo::obtenerIdPorClave('PROVEEDORES', $this->db);
            if (!$cuentaProveedoresId) {
                $cuentaProveedoresId = (int)$this->db->query("SELECT id FROM cuentas_contables WHERE codigo = '2010101' LIMIT 1")->fetchColumn();
            }
            if (!$cuentaProveedoresId) {
                throw new \RuntimeException("La cuenta contable 'PROVEEDORES' no está configurada en config_cuentas.");
            }

            // Register Journal Entry (Debit Expense / Credit Accounts Payable)
            $this->registrarAsientoContable(
                $datos['fecha_emision'],
                "Registro de Gasto / Factura N° " . $datos['factura_numero'] . " de " . $proveedorNombre,
                'CXP',
                $cxpId,
                [
                    ['id_cuenta_contable' => $expenseAcc, 'debe' => $datos['monto'], 'haber' => 0.0],
                    ['id_cuenta_contable' => $cuentaProveedoresId, 'debe' => 0.0, 'haber' => $datos['monto']]
                ]
            );

            $this->db->commit();
            return true;
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log("Error en guardarCxp: " . $e->getMessage());
            return false;
        }
    }

    /**
     * TAREA-049: Guarda una cuenta por pagar con desglose de gastos multi-cuenta y retenciones fiscales.
     * Transaccional ACID. Genera asiento compuesto balanceado con comprobación estricta de partida doble.
     *
     * @param array $cabecera Datos generales de la CXP (proveedor, factura, fechas, notas, etc.)
     * @param array $lineas Partidas detalladas de gastos con cuenta, monto, iva, retenciones
     * @return array ['exito' => bool, 'mensaje' => string, 'cxp_id' => ?int, ...]
     */
    public function guardarCxpConDetalle(array $cabecera, array $lineas): array {
        if (empty($lineas)) {
            return [
                'exito'   => false,
                'mensaje' => 'Debe registrar al menos una partida de detalle.',
                'error'   => 'Debe registrar al menos una partida de detalle.'
            ];
        }

        $transaccionPropia = false;
        try {
            if (!$this->db->inTransaction()) {
                $this->db->beginTransaction();
                $transaccionPropia = true;
            }

            // 1. Validar y resolver datos de la cabecera
            $proveedorId = !empty($cabecera['proveedor_id']) ? (int)$cabecera['proveedor_id'] : null;
            $proveedorNombre = trim($cabecera['proveedor_nombre'] ?? '');
            if ($proveedorId !== null && $proveedorNombre === '') {
                $stmtProv = $this->db->prepare("SELECT razon_social FROM proveedores WHERE id = :id LIMIT 1");
                $stmtProv->execute(['id' => $proveedorId]);
                $nom = $stmtProv->fetchColumn();
                if ($nom) {
                    $proveedorNombre = (string)$nom;
                }
            }

            if ($proveedorNombre === '' && $proveedorId === null) {
                throw new Exception("El proveedor es obligatorio.");
            }

            $facturaNumero = trim($cabecera['factura_numero'] ?? '');
            if ($facturaNumero === '') {
                throw new Exception("El número de factura es obligatorio.");
            }

            $fechaEmision = !empty($cabecera['fecha_emision']) ? trim($cabecera['fecha_emision']) : date('Y-m-d');
            $fechaVencimiento = !empty($cabecera['fecha_vencimiento']) ? trim($cabecera['fecha_vencimiento']) : null;
            $ordenCompraId = !empty($cabecera['orden_compra_id']) ? (int)$cabecera['orden_compra_id'] : null;
            $recepcionId = !empty($cabecera['recepcion_id']) ? (int)$cabecera['recepcion_id'] : null;
            $notas = !empty($cabecera['notas']) ? trim($cabecera['notas']) : null;

            // 2. Validar cada partida y sus cuentas contables
            $stmtCta = $this->db->prepare("SELECT id, codigo, nombre, tipo FROM cuentas_contables WHERE id = :id LIMIT 1");
            $lineasValidadas = [];
            $totalSubtotal = 0.0;
            $totalIva = 0.0;
            $totalRetIr = 0.0;
            $totalRetAlcaldia = 0.0;
            $retIrPorCuenta = [];

            foreach ($lineas as $idx => $lin) {
                $cuentaId = (int)($lin['cuenta_contable_id'] ?? $lin['id_cuenta_contable'] ?? 0);
                if ($cuentaId <= 0) {
                    throw new Exception("Partida #" . ($idx + 1) . ": No se especificó una cuenta contable válida.");
                }

                $stmtCta->execute(['id' => $cuentaId]);
                $cta = $stmtCta->fetch(PDO::FETCH_ASSOC);
                if (!$cta) {
                    throw new Exception("Partida #" . ($idx + 1) . ": La cuenta contable ID {$cuentaId} no existe.");
                }

                if (strtoupper(trim((string)$cta['tipo'])) !== 'DETALLE') {
                    throw new Exception("Partida #" . ($idx + 1) . ": La cuenta contable '{$cta['codigo']} - {$cta['nombre']}' no es de tipo DETALLE.");
                }

                $montoLinea = round((float)($lin['monto'] ?? $lin['subtotal'] ?? 0.0), 2);
                if ($montoLinea <= 0) {
                    throw new Exception("Partida #" . ($idx + 1) . ": El monto o subtotal debe ser mayor a 0.00.");
                }

                $ivaLinea = round(max(0.0, (float)($lin['iva'] ?? 0.0)), 2);
                $retIrLinea = round(max(0.0, (float)($lin['retencion_ir'] ?? $lin['ret_ir'] ?? 0.0)), 2);
                $retAlcLinea = round(max(0.0, (float)($lin['retencion_alcaldia'] ?? $lin['ret_alcaldia'] ?? 0.0)), 2);

                $totalLinea = isset($lin['total']) && (float)$lin['total'] > 0
                    ? round((float)$lin['total'], 2)
                    : round($montoLinea + $ivaLinea - $retIrLinea - $retAlcLinea, 2);

                $conceptoLinea = trim($lin['concepto'] ?? $lin['descripcion'] ?? $notas ?? "Gasto {$cta['nombre']}");
                if ($conceptoLinea === '') {
                    $conceptoLinea = "Gasto partida " . ($idx + 1);
                }

                // Resolver cuenta contable para retención IR de esta línea
                if ($retIrLinea > 0) {
                    $cuentaIrId = null;
                    if (!empty($lin['cuenta_retencion_ir_id'])) {
                        $cuentaIrId = (int)$lin['cuenta_retencion_ir_id'];
                    } elseif ((!empty($lin['tipo_retencion_ir']) && (int)$lin['tipo_retencion_ir'] === 10)
                           || (!empty($cabecera['tipo_retencion_ir']) && (int)$cabecera['tipo_retencion_ir'] === 10)) {
                        $cuentaIrId = ConfigCuentasModelo::obtenerIdPorClave('IR_FUENTE_10', $this->db)
                            ?? ConfigCuentasModelo::obtenerIdPorClave('IR_SERVICIOS_10', $this->db);
                        if (!$cuentaIrId) {
                            $stmtIr10 = $this->db->prepare("SELECT id FROM cuentas_contables WHERE codigo = '2010505' LIMIT 1");
                            $stmtIr10->execute();
                            $cuentaIrId = (int)($stmtIr10->fetchColumn() ?: 151);
                        }
                    } else {
                        $cuentaIrId = ConfigCuentasModelo::obtenerIdPorClave('IR_FUENTE_2', $this->db);
                        if (!$cuentaIrId) {
                            $stmtCode = $this->db->prepare("SELECT id FROM cuentas_contables WHERE codigo = '2010502' LIMIT 1");
                            $stmtCode->execute();
                            $cuentaIrId = (int)$stmtCode->fetchColumn();
                        }
                        if (!$cuentaIrId) {
                            throw new \RuntimeException("La cuenta contable 'IR_FUENTE_2' no está configurada en config_cuentas.");
                        }
                    }

                    if (!isset($retIrPorCuenta[$cuentaIrId])) {
                        $retIrPorCuenta[$cuentaIrId] = 0.0;
                    }
                    $retIrPorCuenta[$cuentaIrId] += $retIrLinea;
                }

                $lineasValidadas[] = [
                    'cuenta_contable_id' => $cuentaId,
                    'concepto'           => $conceptoLinea,
                    'monto'              => $montoLinea,
                    'iva'                => $ivaLinea,
                    'retencion_ir'       => $retIrLinea,
                    'retencion_alcaldia' => $retAlcLinea,
                    'total'              => $totalLinea,
                    'cuenta'             => $cta
                ];

                $totalSubtotal += $montoLinea;
                $totalIva += $ivaLinea;
                $totalRetIr += $retIrLinea;
                $totalRetAlcaldia += $retAlcLinea;
            }

            $totalSubtotal = round($totalSubtotal, 2);
            $totalIva = round($totalIva, 2);
            $totalRetIr = round($totalRetIr, 2);
            $totalRetAlcaldia = round($totalRetAlcaldia, 2);

            // Saldo neto a pagar a Proveedores
            $netoProveedor = round(($totalSubtotal + $totalIva) - ($totalRetIr + $totalRetAlcaldia), 2);
            if ($netoProveedor <= 0) {
                throw new Exception("El saldo neto a pagar a proveedores debe ser mayor a cero.");
            }

            // Monto de cabecera en cuentas_por_pagar
            $montoCabecera = isset($cabecera['monto']) && (float)$cabecera['monto'] > 0
                ? round((float)$cabecera['monto'], 2)
                : $netoProveedor;

            $saldoCabecera = isset($cabecera['saldo']) && (float)$cabecera['saldo'] > 0
                ? round((float)$cabecera['saldo'], 2)
                : $netoProveedor;

            $idCuentaCabecera = !empty($cabecera['id_cuenta_contable'])
                ? (int)$cabecera['id_cuenta_contable']
                : (int)$lineasValidadas[0]['cuenta_contable_id'];

            // 3. Insertar Cabecera en cuentas_por_pagar
            $sqlCxp = "INSERT INTO cuentas_por_pagar (
                proveedor_id, orden_compra_id, recepcion_id, proveedor_nombre,
                id_cuenta_contable, factura_numero, monto, saldo, estado,
                fecha_emision, fecha_vencimiento, notas
            ) VALUES (
                :proveedor_id, :orden_compra_id, :recepcion_id, :proveedor_nombre,
                :id_cuenta_contable, :factura_numero, :monto, :saldo, 'Pendiente',
                :fecha_emision, :fecha_vencimiento, :notas
            )";

            $stmtCxp = $this->db->prepare($sqlCxp);
            $stmtCxp->execute([
                'proveedor_id'       => $proveedorId,
                'orden_compra_id'    => $ordenCompraId,
                'recepcion_id'       => $recepcionId,
                'proveedor_nombre'   => $proveedorNombre,
                'id_cuenta_contable' => $idCuentaCabecera,
                'factura_numero'     => $facturaNumero,
                'monto'              => $montoCabecera,
                'saldo'              => $saldoCabecera,
                'fecha_emision'      => $fechaEmision,
                'fecha_vencimiento'  => $fechaVencimiento,
                'notas'              => $notas
            ]);

            $cxpId = (int)$this->db->lastInsertId();

            // 4. Insertar Detalle en cuentas_por_pagar_detalle
            $sqlDet = "INSERT INTO cuentas_por_pagar_detalle (
                cxp_id, cuenta_contable_id, concepto, monto, iva, retencion_ir, retencion_alcaldia, total
            ) VALUES (
                :cxp_id, :cuenta_contable_id, :concepto, :monto, :iva, :retencion_ir, :retencion_alcaldia, :total
            )";
            $stmtDet = $this->db->prepare($sqlDet);

            foreach ($lineasValidadas as $lv) {
                $stmtDet->execute([
                    'cxp_id'             => $cxpId,
                    'cuenta_contable_id' => $lv['cuenta_contable_id'],
                    'concepto'           => $lv['concepto'],
                    'monto'              => $lv['monto'],
                    'iva'                => $lv['iva'],
                    'retencion_ir'       => $lv['retencion_ir'],
                    'retencion_alcaldia' => $lv['retencion_alcaldia'],
                    'total'              => $lv['total']
                ]);
            }

            // 5. Preparar Asiento Contable Compuesto
            $asientoLineas = [];

            // DEBE: cada cuenta de gasto específica por el subtotal de cada línea
            foreach ($lineasValidadas as $lv) {
                $asientoLineas[] = [
                    'id_cuenta_contable' => $lv['cuenta_contable_id'],
                    'debe'               => $lv['monto'],
                    'haber'              => 0.0
                ];
            }

            // DEBE: IVA acreditable por la suma del IVA de las líneas
            if ($totalIva > 0.0001) {
                $cuentaIvaId = ConfigCuentasModelo::obtenerIdPorClave('IVA_ACREDITABLE', $this->db);
                if (!$cuentaIvaId) {
                    $stmtCode = $this->db->prepare("SELECT id FROM cuentas_contables WHERE codigo = '1010601' LIMIT 1");
                    $stmtCode->execute();
                    $cuentaIvaId = (int)$stmtCode->fetchColumn();
                }
                if (!$cuentaIvaId) {
                    throw new \RuntimeException("La cuenta contable 'IVA_ACREDITABLE' no está configurada en config_cuentas.");
                }
                $asientoLineas[] = [
                    'id_cuenta_contable' => $cuentaIvaId,
                    'debe'               => $totalIva,
                    'haber'              => 0.0
                ];
            }

            // HABER: Retención IR fuente 2% o 10% si aplica
            foreach ($retIrPorCuenta as $ctaIrId => $montoRetIr) {
                $montoRetIrRound = round($montoRetIr, 2);
                if ($montoRetIrRound > 0.0001) {
                    $asientoLineas[] = [
                        'id_cuenta_contable' => $ctaIrId,
                        'debe'               => 0.0,
                        'haber'              => $montoRetIrRound
                    ];
                }
            }

            // HABER: Retención alcaldía 1% si aplica
            if ($totalRetAlcaldia > 0.0001) {
                $cuentaAlcaldiaId = ConfigCuentasModelo::obtenerIdPorClave('RETENCION_ALCALDIA_1', $this->db)
                    ?? ConfigCuentasModelo::obtenerIdPorClave('RETENCION_ALCALDIA', $this->db)
                    ?? 153;
                if ($cuentaAlcaldiaId === 153) {
                    $stmtCheck = $this->db->prepare("SELECT id FROM cuentas_contables WHERE id = 153 LIMIT 1");
                    $stmtCheck->execute();
                    if (!$stmtCheck->fetchColumn()) {
                        $stmtCode = $this->db->prepare("SELECT id FROM cuentas_contables WHERE codigo = '2010507' LIMIT 1");
                        $stmtCode->execute();
                        $cuentaAlcaldiaId = (int)($stmtCode->fetchColumn() ?: 153);
                    }
                }
                $asientoLineas[] = [
                    'id_cuenta_contable' => $cuentaAlcaldiaId,
                    'debe'               => 0.0,
                    'haber'              => $totalRetAlcaldia
                ];
            }

            // HABER: Proveedores por el saldo neto a pagar
            $cuentaProveedoresId = ConfigCuentasModelo::obtenerIdPorClave('PROVEEDORES', $this->db);
            if (!$cuentaProveedoresId) {
                $stmtCode = $this->db->prepare("SELECT id FROM cuentas_contables WHERE codigo = '2010101' LIMIT 1");
                $stmtCode->execute();
                $cuentaProveedoresId = (int)$stmtCode->fetchColumn();
            }
            if (!$cuentaProveedoresId) {
                throw new \RuntimeException("La cuenta contable 'PROVEEDORES' no está configurada en config_cuentas.");
            }

            $asientoLineas[] = [
                'id_cuenta_contable' => $cuentaProveedoresId,
                'debe'               => 0.0,
                'haber'              => $netoProveedor
            ];

            // Comprobación estricta de partida doble: round(SUM(debe), 2) === round(SUM(haber), 2)
            $sumDebe = 0.0;
            $sumHaber = 0.0;
            foreach ($asientoLineas as $al) {
                $sumDebe += (float)($al['debe'] ?? 0.0);
                $sumHaber += (float)($al['haber'] ?? 0.0);
            }
            $sumDebe = round($sumDebe, 2);
            $sumHaber = round($sumHaber, 2);

            if ($sumDebe !== $sumHaber || abs($sumDebe - $sumHaber) > 0.0001) {
                throw new Exception("Descuadre estricto de partida doble: Debe ($sumDebe) != Haber ($sumHaber).");
            }

            $conceptoAsiento = "Registro de Gasto / Factura N° {$facturaNumero} de {$proveedorNombre}";
            $asientoId = $this->registrarAsientoContable($fechaEmision, $conceptoAsiento, 'CXP', $cxpId, $asientoLineas);

            if (!$asientoId) {
                throw new Exception("Error al generar el asiento contable para la CXP.");
            }

            if ($transaccionPropia && $this->db->inTransaction()) {
                $this->db->commit();
            }

            return [
                'exito'                    => true,
                'mensaje'                  => 'Cuenta por pagar y asiento contable registrados exitosamente.',
                'cxp_id'                   => $cxpId,
                'id'                       => $cxpId,
                'asiento_id'               => $asientoId,
                'total_subtotal'           => $totalSubtotal,
                'total_iva'                => $totalIva,
                'total_retencion_ir'       => $totalRetIr,
                'total_retencion_alcaldia' => $totalRetAlcaldia,
                'total_neto'               => $netoProveedor,
                'lineas_guardadas'         => count($lineasValidadas)
            ];

        } catch (Throwable $e) {
            if ($transaccionPropia && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log("Error en guardarCxpConDetalle: " . $e->getMessage());
            return [
                'exito'   => false,
                'mensaje' => $e->getMessage(),
                'error'   => $e->getMessage()
            ];
        }
    }

    /**
     * TAREA-049: Obtiene las partidas de detalle de una cuenta por pagar.
     */
    public function obtenerDetalleCxp(int $cxpId): array {
        $sql = "SELECT d.*, cc.codigo AS cuenta_codigo, cc.nombre AS cuenta_nombre, cc.tipo AS cuenta_tipo, cc.categoria AS cuenta_categoria
                FROM cuentas_por_pagar_detalle d
                LEFT JOIN cuentas_contables cc ON d.cuenta_contable_id = cc.id
                WHERE d.cxp_id = :cxp_id
                ORDER BY d.id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['cxp_id' => $cxpId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * TAREA-049: Obtiene una cuenta por pagar por su ID único.
     */
    public function obtenerCxpPorId(int $id): ?array {
        $sql = "SELECT cxp.*, cc.nombre AS cuenta_nombre, cc.codigo AS cuenta_codigo
                FROM cuentas_por_pagar cxp
                LEFT JOIN cuentas_contables cc ON cxp.id_cuenta_contable = cc.id
                WHERE cxp.id = :id
                LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id' => $id]);
        $res = $stmt->fetch(PDO::FETCH_ASSOC);
        return $res ?: null;
    }

    public function registrarPagoCxp(int $idCxp, float $monto, int $idBancoCuenta, string $referencia, string $fecha, string $tipoTransaccion = 'RETIRAR'): bool {
        try {
            $this->db->beginTransaction();

            // 1. Obtener la CXP y validar saldo
            $stmt = $this->db->prepare("SELECT * FROM cuentas_por_pagar WHERE id = :id FOR UPDATE");
            $stmt->execute(['id' => $idCxp]);
            $cxp = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$cxp) {
                throw new Exception("Cuenta por pagar no encontrada.");
            }
            
            if ($monto <= 0) {
                throw new Exception("El monto debe ser mayor a cero.");
            }

            if ($monto > $cxp['saldo']) {
                throw new Exception("El monto del pago excede el saldo pendiente (" . $cxp['saldo'] . ").");
            }

            $nuevoSaldo = $cxp['saldo'] - $monto;
            $nuevoEstado = $nuevoSaldo <= 0 ? 'Pagado' : 'Parcial';

            // 2. Actualizar la CXP
            $updCxp = $this->db->prepare("UPDATE cuentas_por_pagar SET saldo = :saldo, estado = :estado WHERE id = :id");
            $updCxp->execute([
                'saldo' => $nuevoSaldo,
                'estado' => $nuevoEstado,
                'id' => $idCxp
            ]);

            // 3. Obtener el banco para registrar el retiro
            $stmtBco = $this->db->prepare("SELECT * FROM bancos_cuentas WHERE id = :id FOR UPDATE");
            $stmtBco->execute(['id' => $idBancoCuenta]);
            $banco = $stmtBco->fetch(PDO::FETCH_ASSOC);

            if (!$banco) {
                throw new Exception("Cuenta bancaria no encontrada.");
            }

            $nuevoSaldoBanco = $banco['saldo_actual'] - $monto;

            // 4. Actualizar el saldo del banco
            $updBco = $this->db->prepare("UPDATE bancos_cuentas SET saldo_actual = :saldo WHERE id = :id");
            $updBco->execute([
                'saldo' => $nuevoSaldoBanco,
                'id' => $idBancoCuenta
            ]);

            // 5. Insertar la transacción bancaria (CHEQUE o RETIRO/TRANSFERENCIA)
            $tipoTx = ($tipoTransaccion === 'CHEQUE') ? 'CHEQUE' : 'RETIRO';
            
            $insTx = $this->db->prepare("
                INSERT INTO bancos_transacciones (id_banco_cuenta, tipo_transaccion, numero_documento, beneficiario, monto, fecha, estado, descripcion)
                VALUES (:id_banco_cuenta, :tipo_transaccion, :numero_documento, :beneficiario, :monto, :fecha, 'Emitido', :descripcion)
            ");

            $insTx->execute([
                'id_banco_cuenta' => $idBancoCuenta,
                'tipo_transaccion' => $tipoTx,
                'numero_documento' => !empty($referencia) ? trim($referencia) : 'CHQ-' . $idCxp,
                'beneficiario' => $cxp['proveedor_nombre'],
                'monto' => $monto,
                'fecha' => $fecha,
                'descripcion' => "Pago a Proveedor Factura N° " . $cxp['factura_numero']
            ]);

            // Register Asiento for Pago CXP (G.1b dinámico)
            $cuentaProvPagoId = ConfigCuentasModelo::obtenerIdPorClaveOrFail('PROVEEDORES', $this->db);
            $this->registrarAsientoContable(
                $fecha,
                "Pago a Proveedor Factura N° " . $cxp['factura_numero'] . " - Ref: " . $referencia,
                'CXP_PAGO',
                $idCxp,
                [
                    ['id_cuenta_contable' => $cuentaProvPagoId, 'debe' => $monto, 'haber' => 0.0],
                    ['id_cuenta_contable' => $banco['id_cuenta_contable'], 'debe' => 0.0, 'haber' => $monto]
                ]
            );

            $this->db->commit();
            return true;
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log("Error en registrarPagoCxp: " . $e->getMessage());
            return false;
        }
    }


    // ==========================================
    // 4. Bancos / Cuentas Bancarias / Transacciones
    // ==========================================

    public function obtenerCuentasBancarias(): array {
        $sql = "SELECT bc.*, cc.nombre AS cuenta_nombre, cc.codigo AS cuenta_codigo
                FROM bancos_cuentas bc
                LEFT JOIN cuentas_contables cc ON bc.id_cuenta_contable = cc.id
                ORDER BY bc.banco_nombre ASC, bc.numero_cuenta ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function guardarCuentaBancaria(array $datos): bool {
        $sql = "INSERT INTO bancos_cuentas (id_cuenta_contable, banco_nombre, numero_cuenta, moneda, saldo_inicial, saldo_actual, activo) 
                VALUES (:id_cuenta_contable, :banco_nombre, :numero_cuenta, :moneda, :saldo_inicial, :saldo_inicial, 1)";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            'id_cuenta_contable' => !empty($datos['id_cuenta_contable']) ? (int)$datos['id_cuenta_contable'] : null,
            'banco_nombre' => trim($datos['banco_nombre']),
            'numero_cuenta' => trim($datos['numero_cuenta']),
            'moneda' => $datos['moneda'],
            'saldo_inicial' => (float)$datos['saldo_inicial']
        ]);
    }

    public function obtenerTransaccionesBancarias(int $idBancoCuenta = 0): array {
        $sql = "SELECT bt.*, bc.banco_nombre, bc.numero_cuenta, bc.moneda
                FROM bancos_transacciones bt
                JOIN bancos_cuentas bc ON bt.id_banco_cuenta = bc.id";
        
        if ($idBancoCuenta > 0) {
            $sql .= " WHERE bt.id_banco_cuenta = :id_banco_cuenta ORDER BY bt.fecha DESC, bt.id DESC";
            $stmt = $this->db->prepare($sql);
            $stmt->execute(['id_banco_cuenta' => $idBancoCuenta]);
        } else {
            $sql .= " ORDER BY bt.fecha DESC, bt.id DESC";
            $stmt = $this->db->prepare($sql);
            $stmt->execute();
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function guardarTransaccionManual(array $datos): bool {
        try {
            $this->db->beginTransaction();

            $idBancoCuenta = (int)$datos['id_banco_cuenta'];
            $tipoTx = $datos['tipo_transaccion']; // DEPOSITO, RETIRO, CHEQUE, TRANSFERENCIA
            $monto = (float)$datos['monto'];

            // 1. Obtener y bloquear la cuenta bancaria
            $stmtBco = $this->db->prepare("SELECT * FROM bancos_cuentas WHERE id = :id FOR UPDATE");
            $stmtBco->execute(['id' => $idBancoCuenta]);
            $banco = $stmtBco->fetch(PDO::FETCH_ASSOC);

            if (!$banco) {
                throw new Exception("Cuenta bancaria no encontrada.");
            }

            if ($monto <= 0) {
                throw new Exception("El monto debe ser positivo.");
            }

            // Calcular nuevo saldo
            if ($tipoTx === 'DEPOSITO') {
                $nuevoSaldo = $banco['saldo_actual'] + $monto;
            } else {
                // RETIRO, CHEQUE, TRANSFERENCIA restan
                $nuevoSaldo = $banco['saldo_actual'] - $monto;
            }

            // 2. Actualizar cuenta bancaria
            $updBco = $this->db->prepare("UPDATE bancos_cuentas SET saldo_actual = :saldo WHERE id = :id");
            $updBco->execute(['saldo' => $nuevoSaldo, 'id' => $idBancoCuenta]);

            // 3. Insertar transacción
            $insTx = $this->db->prepare("
                INSERT INTO bancos_transacciones (id_banco_cuenta, tipo_transaccion, numero_documento, beneficiario, monto, fecha, estado, descripcion)
                VALUES (:id_banco_cuenta, :tipo_transaccion, :numero_documento, :beneficiario, :monto, :fecha, :estado, :descripcion)
            ");

            $estado = ($tipoTx === 'CHEQUE') ? 'Emitido' : 'Cobrado';

            $insTx->execute([
                'id_banco_cuenta' => $idBancoCuenta,
                'tipo_transaccion' => $tipoTx,
                'numero_documento' => !empty($datos['numero_documento']) ? trim($datos['numero_documento']) : null,
                'beneficiario' => !empty($datos['beneficiario']) ? trim($datos['beneficiario']) : null,
                'monto' => $monto,
                'fecha' => $datos['fecha'],
                'estado' => $estado,
                'descripcion' => !empty($datos['descripcion']) ? trim($datos['descripcion']) : 'Transacción manual registrada.'
            ]);

            $this->db->commit();
            return true;
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log("Error en guardarTransaccionManual: " . $e->getMessage());
            return false;
        }
    }

    // =========================================================================
    // 5. ASINTOS CONTABLES (REGISTROS DIARIOS) Y ESTADOS FINANCIEROS (BALANCES)
    // =========================================================================

    public function registrarAsientoContable(string $fecha, string $concepto, string $origen, ?int $origen_id, array $lineas): ?int {
        if (empty($lineas) || count($lineas) < 2) {
            error_log("No se puede registrar asiento: Debe contener al menos dos líneas contables.");
            return null;
        }

        // Validar descuadre estricto de partida doble
        $totalDebe = 0.0;
        $totalHaber = 0.0;
        $lineasValidas = 0;
        foreach ($lineas as $l) {
            $d = (float)($l['debe'] ?? 0.0);
            $h = (float)($l['haber'] ?? 0.0);
            $idCta = (int)($l['id_cuenta_contable'] ?? 0);
            if ($idCta > 0 && ($d > 0 || $h > 0)) {
                $lineasValidas++;
            }
            $totalDebe += $d;
            $totalHaber += $h;
        }
        
        if ($lineasValidas < 2 || $totalDebe <= 0.0001 || abs($totalDebe - $totalHaber) > 0.01) {
            error_log("No se puede registrar asiento: Descuadrado o inválido (Debe: $totalDebe, Haber: $totalHaber, Líneas: $lineasValidas)");
            return null;
        }

        // Generar número de partida consecutivo
        $stmtNum = $this->db->query("SELECT MAX(id) FROM partidas_diario");
        $nextId = ((int)$stmtNum->fetchColumn()) + 1;
        $numPartida = "PD-" . str_pad($nextId, 5, '0', STR_PAD_LEFT);

        $sql = "INSERT INTO partidas_diario (num_partida, fecha, concepto, origen, origen_id)
                VALUES (:num, :fecha, :concepto, :origen, :origen_id)";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'num' => $numPartida,
            'fecha' => $fecha,
            'concepto' => $concepto,
            'origen' => $origen,
            'origen_id' => $origen_id
        ]);
        
        $partidaId = (int)$this->db->lastInsertId();

        $sqlLine = "INSERT INTO partidas_diario_detalles (id_partida, id_cuenta_contable, debe, haber)
                    VALUES (:id_partida, :id_cuenta, :debe, :haber)";
        $stmtLine = $this->db->prepare($sqlLine);
        foreach ($lineas as $l) {
            if (((float)($l['debe'] ?? 0) == 0) && ((float)($l['haber'] ?? 0) == 0)) {
                continue;
            }
            $stmtLine->execute([
                'id_partida' => $partidaId,
                'id_cuenta' => $l['id_cuenta_contable'],
                'debe' => (float)($l['debe'] ?? 0),
                'haber' => (float)($l['haber'] ?? 0)
            ]);
        }

        return $partidaId;
    }

    public function obtenerAsientos(string $busqueda = ''): array {
        $sql = "SELECT p.*, 
                       (SELECT SUM(debe) FROM partidas_diario_detalles WHERE id_partida = p.id) AS total_debe,
                       (SELECT SUM(haber) FROM partidas_diario_detalles WHERE id_partida = p.id) AS total_haber
                FROM partidas_diario p";
        if ($busqueda !== '') {
            $sql .= " WHERE p.num_partida LIKE :q1 OR p.concepto LIKE :q2 OR p.origen LIKE :q3";
            $sql .= " ORDER BY p.fecha DESC, p.num_partida DESC";
            $stmt = $this->db->prepare($sql);
            $termino = '%' . trim($busqueda) . '%';
            $stmt->execute(['q1' => $termino, 'q2' => $termino, 'q3' => $termino]);
        } else {
            $sql .= " ORDER BY p.fecha DESC, p.num_partida DESC";
            $stmt = $this->db->prepare($sql);
            $stmt->execute();
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerAsientoDetalles(int $idPartida): array {
        $sql = "SELECT d.*, c.codigo AS cuenta_codigo, c.nombre AS cuenta_nombre, c.categoria
                FROM partidas_diario_detalles d
                JOIN cuentas_contables c ON d.id_cuenta_contable = c.id
                WHERE d.id_partida = :id_partida
                ORDER BY d.debe DESC, d.id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id_partida' => $idPartida]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function guardarAsientoManual(array $datos): bool {
        try {
            $this->db->beginTransaction();

            $fecha = $datos['fecha'];
            $concepto = trim($datos['concepto']);
            $cuentas = $datos['cuentas_linea'] ?? [];
            $debes = $datos['debe_linea'] ?? [];
            $habers = $datos['haber_linea'] ?? [];

            $lineas = [];
            for ($i = 0; $i < count($cuentas); $i++) {
                if (empty($cuentas[$i])) continue;
                $lineas[] = [
                    'id_cuenta_contable' => (int)$cuentas[$i],
                    'debe' => (float)($debes[$i] ?? 0.0),
                    'haber' => (float)($habers[$i] ?? 0.0)
                ];
            }

            $partidaId = $this->registrarAsientoContable($fecha, $concepto, 'MANUAL', null, $lineas);
            if (!$partidaId) {
                throw new Exception("Error al registrar asiento contable (posible descuadre).");
            }

            $this->db->commit();
            return true;
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log("Error en guardarAsientoManual: " . $e->getMessage());
            return false;
        }
    }

    public function eliminarAsiento(int $idPartida): bool {
        $stmt = $this->db->prepare("DELETE FROM partidas_diario WHERE id = :id AND origen = 'MANUAL'");
        return $stmt->execute(['id' => $idPartida]);
    }

    public function obtenerSaldosCuentas(string $fechaHasta): array {
        $sqlCuentas = "SELECT id, codigo, nombre, tipo, categoria, id_padre FROM cuentas_contables WHERE activo = 1 ORDER BY codigo ASC";
        $cuentas = $this->db->query($sqlCuentas)->fetchAll(PDO::FETCH_ASSOC);

        $stmtMovs = $this->db->prepare("
            SELECT d.id_cuenta_contable, SUM(d.debe) AS total_debe, SUM(d.haber) AS total_haber 
            FROM partidas_diario_detalles d
            JOIN partidas_diario p ON d.id_partida = p.id
            WHERE p.fecha <= :fecha
            GROUP BY d.id_cuenta_contable
        ");
        $stmtMovs->execute(['fecha' => $fechaHasta]);
        $saldosDetalle = [];
        while ($row = $stmtMovs->fetch(PDO::FETCH_ASSOC)) {
            $saldosDetalle[$row['id_cuenta_contable']] = [
                'debe' => (float)$row['total_debe'],
                'haber' => (float)$row['total_haber']
            ];
        }

        $plan = [];
        foreach ($cuentas as $c) {
            $id = (int)$c['id'];
            $plan[$id] = [
                'id' => $id,
                'codigo' => $c['codigo'],
                'nombre' => $c['nombre'],
                'tipo' => $c['tipo'],
                'categoria' => $c['categoria'],
                'id_padre' => $c['id_padre'] ? (int)$c['id_padre'] : null,
                'debe' => 0.0,
                'haber' => 0.0,
                'saldo' => 0.0
            ];
            if (isset($saldosDetalle[$id])) {
                $plan[$id]['debe'] = $saldosDetalle[$id]['debe'];
                $plan[$id]['haber'] = $saldosDetalle[$id]['haber'];
                
                $cat = $c['categoria'];
                if ($cat === 'ACTIVO' || $cat === 'EGRESO') {
                    $plan[$id]['saldo'] = $plan[$id]['debe'] - $plan[$id]['haber'];
                } else {
                    $plan[$id]['saldo'] = $plan[$id]['haber'] - $plan[$id]['debe'];
                }
            }
        }

        // Sumar jerárquicamente de abajo hacia arriba (mayor longitud de código a menor)
        usort($cuentas, function($a, $b) {
            return strlen($b['codigo']) - strlen($a['codigo']);
        });

        foreach ($cuentas as $c) {
            $id = (int)$c['id'];
            $id_padre = $c['id_padre'] ? (int)$c['id_padre'] : null;
            if ($id_padre && isset($plan[$id_padre])) {
                $plan[$id_padre]['debe'] += $plan[$id]['debe'];
                $plan[$id_padre]['haber'] += $plan[$id]['haber'];
                
                $pCat = $plan[$id_padre]['categoria'];
                if ($pCat === 'ACTIVO' || $pCat === 'EGRESO') {
                    $plan[$id_padre]['saldo'] = $plan[$id_padre]['debe'] - $plan[$id_padre]['haber'];
                } else {
                    $plan[$id_padre]['saldo'] = $plan[$id_padre]['haber'] - $plan[$id_padre]['debe'];
                }
            }
        }

        usort($plan, function($a, $b) {
            return strcmp($a['codigo'], $b['codigo']);
        });

        return $plan;
    }

    public function obtenerSaldosIngresosEgresos(string $fechaDesde, string $fechaHasta): array {
        $sqlCuentas = "SELECT id, codigo, nombre, tipo, categoria, id_padre FROM cuentas_contables WHERE activo = 1 ORDER BY codigo ASC";
        $cuentas = $this->db->query($sqlCuentas)->fetchAll(PDO::FETCH_ASSOC);

        $stmtMovs = $this->db->prepare("
            SELECT d.id_cuenta_contable, SUM(d.debe) AS total_debe, SUM(d.haber) AS total_haber 
            FROM partidas_diario_detalles d
            JOIN partidas_diario p ON d.id_partida = p.id
            WHERE p.fecha BETWEEN :desde AND :hasta
            GROUP BY d.id_cuenta_contable
        ");
        $stmtMovs->execute(['desde' => $fechaDesde, 'hasta' => $fechaHasta]);
        $saldosDetalle = [];
        while ($row = $stmtMovs->fetch(PDO::FETCH_ASSOC)) {
            $saldosDetalle[$row['id_cuenta_contable']] = [
                'debe' => (float)$row['total_debe'],
                'haber' => (float)$row['total_haber']
            ];
        }

        $plan = [];
        foreach ($cuentas as $c) {
            $id = (int)$c['id'];
            $plan[$id] = [
                'id' => $id,
                'codigo' => $c['codigo'],
                'nombre' => $c['nombre'],
                'tipo' => $c['tipo'],
                'categoria' => $c['categoria'],
                'id_padre' => $c['id_padre'] ? (int)$c['id_padre'] : null,
                'debe' => 0.0,
                'haber' => 0.0,
                'saldo' => 0.0
            ];
            if (isset($saldosDetalle[$id])) {
                $plan[$id]['debe'] = $saldosDetalle[$id]['debe'];
                $plan[$id]['haber'] = $saldosDetalle[$id]['haber'];
                
                $cat = $c['categoria'];
                if ($cat === 'ACTIVO' || $cat === 'EGRESO') {
                    $plan[$id]['saldo'] = $plan[$id]['debe'] - $plan[$id]['haber'];
                } else {
                    $plan[$id]['saldo'] = $plan[$id]['haber'] - $plan[$id]['debe'];
                }
            }
        }

        usort($cuentas, function($a, $b) {
            return strlen($b['codigo']) - strlen($a['codigo']);
        });

        foreach ($cuentas as $c) {
            $id = (int)$c['id'];
            $id_padre = $c['id_padre'] ? (int)$c['id_padre'] : null;
            if ($id_padre && isset($plan[$id_padre])) {
                $plan[$id_padre]['debe'] += $plan[$id]['debe'];
                $plan[$id_padre]['haber'] += $plan[$id]['haber'];
                
                $pCat = $plan[$id_padre]['categoria'];
                if ($pCat === 'ACTIVO' || $pCat === 'EGRESO') {
                    $plan[$id_padre]['saldo'] = $plan[$id_padre]['debe'] - $plan[$id_padre]['haber'];
                } else {
                    $plan[$id_padre]['saldo'] = $plan[$id_padre]['haber'] - $plan[$id_padre]['debe'];
                }
            }
        }

        usort($plan, function($a, $b) {
            return strcmp($a['codigo'], $b['codigo']);
        });

        return $plan;
    }

    public function reconstruirDiario(): bool {
        try {
            $this->db->beginTransaction();

            // 1. Limpiar asientos contables viejos
            $this->db->exec("DELETE FROM partidas_diario_detalles");
            $this->db->exec("DELETE FROM partidas_diario");

            // Función ayudante para encontrar el ID de una cuenta por código
            $findAccount = function(string $prefix, string $fallbackName) {
                $stmt = $this->db->prepare("SELECT id FROM cuentas_contables WHERE codigo LIKE :pref LIMIT 1");
                $stmt->execute(['pref' => $prefix . '%']);
                $id = $stmt->fetchColumn();
                if ($id) return (int)$id;
                
                $stmtName = $this->db->prepare("SELECT id FROM cuentas_contables WHERE nombre LIKE :name LIMIT 1");
                $stmtName->execute(['name' => '%' . $fallbackName . '%']);
                $id = $stmtName->fetchColumn();
                return $id ? (int)$id : 4; // Caja Principal por defecto si no hay nada
            };

            $cxcDefaultAcc = $findAccount('10102', 'CLIENTES');
            $cxpDefaultAcc = $findAccount('201', 'PROVEEDORES');
            $incomeDefaultAcc = ConfigCuentasModelo::obtenerIdPorClaveOrFail('INGRESO_LAB_G', $this->db);
            $expenseDefaultAcc = ConfigCuentasModelo::obtenerIdPorClaveOrFail('COSTO_MAT_LAB', $this->db);
            $capitalDefaultAcc = (int)($this->db->query("SELECT id FROM cuentas_contables WHERE codigo LIKE '301%' AND tipo = 'DETALLE' LIMIT 1")->fetchColumn() ?: 183); // TODO config: capital contable estándar
            $ivaPagarAcc = ConfigCuentasModelo::obtenerIdPorClaveOrFail('IVA_POR_PAGAR', $this->db);
            $ivaAcreditableAcc = ConfigCuentasModelo::obtenerIdPorClaveOrFail('IVA_ACREDITABLE', $this->db);

            // 2. Saldos Iniciales de Bancos
            $bancos = $this->db->query("SELECT id, banco_nombre, numero_cuenta, id_cuenta_contable, saldo_inicial, fecha_registro FROM bancos_cuentas")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($bancos as $b) {
                if ((float)$b['saldo_inicial'] > 0) {
                    $fecha = date('Y-m-d', strtotime($b['fecha_registro']));
                    $bancoCuentaId = $b['id_cuenta_contable'] ?: $findAccount('102', 'BANCO');
                    $this->registrarAsientoContable(
                        $fecha,
                        "Partida de Apertura / Saldo Inicial - Banco " . $b['banco_nombre'] . " " . $b['numero_cuenta'],
                        'BANCO_APERTURA',
                        $b['id'],
                        [
                            ['id_cuenta_contable' => $bancoCuentaId, 'debe' => $b['saldo_inicial'], 'haber' => 0.0],
                            ['id_cuenta_contable' => $capitalDefaultAcc, 'debe' => 0.0, 'haber' => $b['saldo_inicial']]
                        ]
                    );
                }
            }

            // 3. Facturación / Invoices de CXC (Separando IVA 15%)
            $cxcList = $this->db->query("SELECT id, id_cuenta_contable, factura_numero, monto, fecha_emision FROM cuentas_por_cobrar")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($cxcList as $cxc) {
                $debitAcc = $cxc['id_cuenta_contable'] ?: $cxcDefaultAcc;
                $total = (float)$cxc['monto'];
                $subtotal = round($total / 1.15, 2);
                $iva = round($total - $subtotal, 2);
                
                $this->registrarAsientoContable(
                    $cxc['fecha_emision'],
                    "Registro de Venta / Factura N° " . $cxc['factura_numero'],
                    'CXC',
                    $cxc['id'],
                    [
                        ['id_cuenta_contable' => $debitAcc, 'debe' => $total, 'haber' => 0.0],
                        ['id_cuenta_contable' => $incomeDefaultAcc, 'debe' => 0.0, 'haber' => $subtotal],
                        ['id_cuenta_contable' => $ivaPagarAcc, 'debe' => 0.0, 'haber' => $iva] // 2010508 - IVA POR PAGAR
                    ]
                );
            }

            // 4. Invoices de Gastos / CXP (Separando IVA 15%)
            $cxpList = $this->db->query("SELECT id, id_cuenta_contable, proveedor_nombre, factura_numero, monto, fecha_emision FROM cuentas_por_pagar")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($cxpList as $cxp) {
                $debitAcc = $cxp['id_cuenta_contable'] ?: $expenseDefaultAcc;
                $total = (float)$cxp['monto'];
                $subtotal = round($total / 1.15, 2);
                $iva = round($total - $subtotal, 2);
                
                $this->registrarAsientoContable(
                    $cxp['fecha_emision'],
                    "Registro de Gasto / Factura N° " . $cxp['factura_numero'] . " - " . $cxp['proveedor_nombre'],
                    'CXP',
                    $cxp['id'],
                    [
                        ['id_cuenta_contable' => $debitAcc, 'debe' => $subtotal, 'haber' => 0.0],
                        ['id_cuenta_contable' => $ivaAcreditableAcc, 'debe' => $iva, 'haber' => 0.0], // 1010601 - IVA 15% ACREDITABLE
                        ['id_cuenta_contable' => $cxpDefaultAcc, 'debe' => 0.0, 'haber' => $total]
                    ]
                );
            }

            // 5. Transacciones de Banco (Cobros, Pagos y Manuales)
            $txs = $this->db->query("
                SELECT bt.*, bc.id_cuenta_contable AS banco_cuenta_id, bc.banco_nombre 
                FROM bancos_transacciones bt
                JOIN bancos_cuentas bc ON bt.id_banco_cuenta = bc.id
            ")->fetchAll(PDO::FETCH_ASSOC);

            foreach ($txs as $tx) {
                $desc = $tx['descripcion'];
                $monto = (float)$tx['monto'];
                $fecha = $tx['fecha'];
                $bancoAcc = $tx['banco_cuenta_id'] ?: $findAccount('102', 'BANCO');
                
                if (stripos($desc, 'Abono a Factura') !== false || stripos($desc, 'Cobro') !== false) {
                    $cxcAcc = $cxcDefaultAcc;
                    preg_match('/N° ([\w-]+)/i', $desc, $matches);
                    if (!empty($matches[1])) {
                        $stmtCxc = $this->db->prepare("SELECT id_cuenta_contable FROM cuentas_por_cobrar WHERE factura_numero = :num LIMIT 1");
                        $stmtCxc->execute(['num' => trim($matches[1])]);
                        $foundCxcAcc = $stmtCxc->fetchColumn();
                        if ($foundCxcAcc) $cxcAcc = (int)$foundCxcAcc;
                    }
                    
                    $this->registrarAsientoContable(
                        $fecha,
                        "Cobro / " . $desc,
                        'CXC_PAGO',
                        $tx['id'],
                        [
                            ['id_cuenta_contable' => $bancoAcc, 'debe' => $monto, 'haber' => 0.0],
                            ['id_cuenta_contable' => $cxcAcc, 'debe' => 0.0, 'haber' => $monto]
                        ]
                    );
                } 
                elseif (stripos($desc, 'Pago a Proveedor') !== false || stripos($desc, 'Pago') !== false) {
                    $this->registrarAsientoContable(
                        $fecha,
                        "Pago / " . $desc,
                        'CXP_PAGO',
                        $tx['id'],
                        [
                            ['id_cuenta_contable' => $cxpDefaultAcc, 'debe' => $monto, 'haber' => 0.0],
                            ['id_cuenta_contable' => $bancoAcc, 'debe' => 0.0, 'haber' => $monto]
                        ]
                    );
                } 
                else {
                    if ($tx['tipo_transaccion'] === 'DEPOSITO') {
                        $this->registrarAsientoContable(
                            $fecha,
                            $desc,
                            'BANCO_TX',
                            $tx['id'],
                            [
                                ['id_cuenta_contable' => $bancoAcc, 'debe' => $monto, 'haber' => 0.0],
                                ['id_cuenta_contable' => $incomeDefaultAcc, 'debe' => 0.0, 'haber' => $monto]
                            ]
                        );
                    } else {
                        $this->registrarAsientoContable(
                            $fecha,
                            $desc,
                            'BANCO_TX',
                            $tx['id'],
                            [
                                ['id_cuenta_contable' => $expenseDefaultAcc, 'debe' => $monto, 'haber' => 0.0],
                                ['id_cuenta_contable' => $bancoAcc, 'debe' => 0.0, 'haber' => $monto]
                            ]
                        );
                    }
                }
            }

            $this->db->commit();
            return true;
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log("Error en reconstruirDiario: " . $e->getMessage());
            return false;
        }
    }

    public function obtenerReferenciaOrigen(string $origen, ?int $origenId): ?array {
        if (!$origenId) return null;
        
        try {
            switch (strtoupper(trim($origen))) {
                case 'CXC':
                    $stmt = $this->db->prepare("
                        SELECT cxc.factura_numero AS documento, cxc.monto, cl.nombre_razon_social AS tercero, cxc.notas AS notas
                        FROM cuentas_por_cobrar cxc
                        LEFT JOIN clientes cl ON cxc.id_cliente = cl.id
                        WHERE cxc.id = :id
                    ");
                    $stmt->execute(['id' => $origenId]);
                    $res = $stmt->fetch(PDO::FETCH_ASSOC);
                    if ($res) {
                        return [
                            'tipo' => 'Factura de Cliente',
                            'tercero' => $res['tercero'],
                            'documento' => $res['documento'],
                            'monto' => $res['monto'],
                            'detalle' => $res['notas']
                        ];
                    }
                    break;
                case 'CXC_PAGO':
                    $stmt = $this->db->prepare("
                        SELECT cxc.factura_numero AS documento, cxc.monto AS monto_total, cl.nombre_razon_social AS tercero
                        FROM cuentas_por_cobrar cxc
                        LEFT JOIN clientes cl ON cxc.id_cliente = cl.id
                        WHERE cxc.id = :id
                    ");
                    $stmt->execute(['id' => $origenId]);
                    $res = $stmt->fetch(PDO::FETCH_ASSOC);
                    if ($res) {
                        return [
                            'tipo' => 'Abono / Pago de Cliente',
                            'tercero' => $res['tercero'],
                            'documento' => $res['documento'],
                            'monto' => null,
                            'detalle' => 'Cobro realizado para Factura N° ' . $res['documento']
                        ];
                    }
                    break;
                case 'CXP':
                    $stmt = $this->db->prepare("
                        SELECT cxp.factura_numero AS documento, cxp.monto, prov.nombre_razon_social AS tercero, cxp.notas AS notas
                        FROM cuentas_por_pagar cxp
                        LEFT JOIN proveedores prov ON cxp.id_proveedor = prov.id
                        WHERE cxp.id = :id
                    ");
                    $stmt->execute(['id' => $origenId]);
                    $res = $stmt->fetch(PDO::FETCH_ASSOC);
                    if ($res) {
                        return [
                            'tipo' => 'Factura de Proveedor',
                            'tercero' => $res['tercero'],
                            'documento' => $res['documento'],
                            'monto' => $res['monto'],
                            'detalle' => $res['notas']
                        ];
                    }
                    break;
                case 'CXP_PAGO':
                    $stmt = $this->db->prepare("
                        SELECT cxp.factura_numero AS documento, cxp.monto AS monto_total, prov.nombre_razon_social AS tercero
                        FROM cuentas_por_pagar cxp
                        LEFT JOIN proveedores prov ON cxp.id_proveedor = prov.id
                        WHERE cxp.id = :id
                    ");
                    $stmt->execute(['id' => $origenId]);
                    $res = $stmt->fetch(PDO::FETCH_ASSOC);
                    if ($res) {
                        return [
                            'tipo' => 'Pago a Proveedor',
                            'tercero' => $res['tercero'],
                            'documento' => $res['documento'],
                            'monto' => null,
                            'detalle' => 'Desembolso realizado para Factura N° ' . $res['documento']
                        ];
                    }
                    break;
                case 'BANCO_TX':
                    $stmt = $this->db->prepare("
                        SELECT bt.tipo_transaccion, bt.numero_documento AS documento, bt.beneficiario AS tercero, bt.monto, bt.descripcion AS detalle, bc.banco_nombre, bc.numero_cuenta
                        FROM bancos_transacciones bt
                        LEFT JOIN bancos_cuentas bc ON bt.id_banco_cuenta = bc.id
                        WHERE bt.id = :id
                    ");
                    $stmt->execute(['id' => $origenId]);
                    $res = $stmt->fetch(PDO::FETCH_ASSOC);
                    if ($res) {
                        return [
                            'tipo' => 'Transacción Bancaria (' . $res['tipo_transaccion'] . ')',
                            'tercero' => $res['tercero'],
                            'documento' => $res['documento'],
                            'monto' => $res['monto'],
                            'detalle' => $res['detalle'] . ' (Cta: ' . $res['banco_nombre'] . ' - ' . $res['numero_cuenta'] . ')'
                        ];
                    }
                    break;
                case 'ACTIVOS_FIJOS':
                    return [
                        'tipo' => 'Depreciación de Activos Fijos',
                        'tercero' => 'CYCSA ERP / Contabilidad',
                        'documento' => 'Depreciación Mensual',
                        'monto' => null,
                        'detalle' => 'Depreciación sistemática en línea recta de activos fijos'
                    ];
            }
        } catch (Exception $e) {
            error_log("Error en obtenerReferenciaOrigen: " . $e->getMessage());
        }
        
        return null;
    }

    public function obtenerBancoAfectado(int $idPartida): ?array {
        try {
            $stmt = $this->db->prepare("
                SELECT bc.banco_nombre, bc.numero_cuenta, bc.moneda
                FROM partidas_diario_detalles pdd
                JOIN bancos_cuentas bc ON pdd.id_cuenta_contable = bc.id_cuenta_contable
                WHERE pdd.id_partida = :id_partida
                LIMIT 1
            ");
            $stmt->execute(['id_partida' => $idPartida]);
            return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (Exception $e) {
            error_log("Error en obtenerBancoAfectado: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Registra un asiento de reverso espejo (asiento inverso aditivo) sin destruir el historial contable.
     * Invierte exactamente los débitos y créditos de la partida original para neutralizar su saldo contable.
     *
     * @param int $idAsientoOriginal ID de la partida a revertir
     * @param string $motivo Causa o justificación de la anulación
     * @param int $idUsuario Usuario que autoriza la reversión
     * @return int ID de la nueva partida contable de reverso
     */
    public function registrarAsientoReverso(int $idAsientoOriginal, string $motivo, int $idUsuario = 1): int {
        $stmtP = $this->db->prepare("SELECT * FROM partidas_diario WHERE id = :id");
        $stmtP->execute(['id' => $idAsientoOriginal]);
        $partidaOriginal = $stmtP->fetch(\PDO::FETCH_ASSOC);
        if (!$partidaOriginal) {
            throw new \RuntimeException("La partida contable ID {$idAsientoOriginal} no existe para generar reverso.");
        }

        $stmtD = $this->db->prepare("SELECT * FROM partidas_diario_detalles WHERE id_partida = :id");
        $stmtD->execute(['id' => $idAsientoOriginal]);
        $detallesOriginales = $stmtD->fetchAll(\PDO::FETCH_ASSOC);

        if (empty($detallesOriginales)) {
            throw new \RuntimeException("La partida contable ID {$idAsientoOriginal} no contiene detalles para revertir.");
        }

        $conceptoReverso = "REVERSO: " . ($motivo ?: 'Anulación/Corrección') . " (Ref: PD-" . str_pad((string)$idAsientoOriginal, 5, '0', STR_PAD_LEFT) . " - " . ($partidaOriginal['concepto'] ?? '') . ")";
        $fechaReverso = date('Y-m-d');
        $origenReverso = 'REVERSO';
        $origenId = $partidaOriginal['id_origen'] ?? $idAsientoOriginal;

        $detallesInversos = [];
        foreach ($detallesOriginales as $det) {
            $detallesInversos[] = [
                'id_cuenta_contable' => (int)$det['id_cuenta_contable'],
                'debe' => (float)$det['haber'], // Invertido: crédito original pasa a débito
                'haber' => (float)$det['debe'],  // Invertido: débito original pasa a crédito
            ];
        }

        $idPartidaReverso = $this->registrarAsientoContable($fechaReverso, $conceptoReverso, $origenReverso, $origenId, $detallesInversos);
        if (!$idPartidaReverso) {
            throw new \RuntimeException("Error al registrar la partida contable de reverso espejo.");
        }

        return $idPartidaReverso;
    }

    /**
     * Obtiene una partida de diario por su ID.
     */
    public function obtenerPartidaPorId(int $id): ?array {
        $stmt = $this->db->prepare("SELECT * FROM partidas_diario WHERE id = :id");
        $stmt->execute(['id' => $id]);
        return $stmt->fetch(\PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Obtiene los detalles de una partida de diario por el ID de la partida.
     */
    public function obtenerDetallesPartida(int $idPartida): array {
        $stmt = $this->db->prepare("SELECT * FROM partidas_diario_detalles WHERE id_partida = :id");
        $stmt->execute(['id' => $idPartida]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Registra un asiento contable para anticipos a proveedores (G.4).
     */
    public function obtenerProveedoresActivos(): array {
        try {
            return $this->db->query("SELECT id, COALESCE(razon_social, nombre_comercial, 'Proveedor #' || id) AS nombre FROM proveedores WHERE activo = 1 ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function registrarAnticipoProveedor(int $idProveedor, float $monto, int $idBancoCuenta, string $referencia = '', ?string $fecha = null): int {
        $fecha = $fecha ?: date('Y-m-d');
        $cuentaAnticipo = ConfigCuentasModelo::obtenerIdPorClaveOrFail('ANTICIPO_PROVEEDORES', $this->db);

        $stmtBco = $this->db->prepare("SELECT id_cuenta_contable FROM bancos_cuentas WHERE id = :id");
        $stmtBco->execute(['id' => $idBancoCuenta]);
        $cuentaBanco = (int)$stmtBco->fetchColumn();
        if (!$cuentaBanco) {
            $cuentaBanco = ConfigCuentasModelo::obtenerIdPorClaveOrFail('CAJA_PRINCIPAL', $this->db);
        }

        return $this->registrarAsientoContable(
            $fecha,
            "Anticipo a Proveedor #{$idProveedor} - Ref: " . ($referencia ?: 'S/R'),
            'ANTICIPO_PROV',
            $idProveedor,
            [
                ['id_cuenta_contable' => $cuentaAnticipo, 'debe' => $monto, 'haber' => 0.0],
                ['id_cuenta_contable' => $cuentaBanco, 'debe' => 0.0, 'haber' => $monto]
            ]
        );
    }
}
