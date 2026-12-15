<?php

namespace Cycsa\Modulos\Operaciones\Modelos;

use Cycsa\Nucleo\ModeloBase;
use PDO;
use Exception;

class OperacionModelo extends ModeloBase {

    private ?string $ultimoErrorRecepcion = null;
    private ?string $ultimoError = null;

    public function obtenerUltimoError(): ?string {
        return $this->ultimoError;
    }

    public function obtenerUltimoErrorRecepcion(): ?string {
        return $this->ultimoErrorRecepcion;
    }

    /**
     * Obtiene cotizaciones aprobadas para poder generar una Orden de Servicio (O/S).
     */
    public function obtenerCotizacionesParaOS(string $busqueda = ''): array {
        $sql = "SELECT cot.id, cot.codigo, cot.nombre_proyecto, cli.nombre_razon_social AS cliente_nombre, 
                       cot.prioridad, cot.fecha_creacion, cot.condicion_pago
                FROM cotizaciones cot
                JOIN clientes cli ON cot.id_cliente = cli.id
                WHERE cot.estado = 'Aprobada por Cliente'
                AND cot.id NOT IN (SELECT id_cotizacion FROM ordenes_servicio WHERE tipo_contrato = 'Puntual')";

        if ($busqueda !== '') {
            $sql .= " AND (cot.codigo LIKE :q1 OR cot.nombre_proyecto LIKE :q2 OR cli.nombre_razon_social LIKE :q3)";
            $stmt = $this->db->prepare($sql);
            $term = '%' . trim($busqueda) . '%';
            $stmt->execute(['q1' => $term, 'q2' => $term, 'q3' => $term]);
        } else {
            $stmt = $this->db->query($sql);
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Crea una Orden de Servicio (O/S) en base a una cotización, incluyendo programación.
     */
    public function crearOS(int $idCotizacion, string $tipoContrato, ?string $fechaMuestreo = null, ?string $horaMuestreo = null, ?string $tecnicoMuestreo = null, ?string $vehiculoMuestreo = null): string {
        $anio = (int)date('Y');
        
        // Generar código secuencial OS-AÑO-CONSECUTIVO
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM ordenes_servicio WHERE YEAR(fecha_emision) = :anio");
        $stmt->execute(['anio' => $anio]);
        $consecutivo = (int)$stmt->fetchColumn() + 1;
        $codigoOS = sprintf("OS-%d-%04d", $anio, $consecutivo);

        $stmtCot = $this->db->prepare("SELECT atencion_a, nombre_proyecto, condicion_pago, id_cliente, id_cliente_factura, id_cliente_informe, condicion_comercial, es_mensual, incluir_anexo_tecnico, anexo_tecnico FROM cotizaciones WHERE id = :id_cot");
        $stmtCot->execute(['id_cot' => $idCotizacion]);
        $cotData = $stmtCot->fetch(PDO::FETCH_ASSOC) ?: [];

        $idClienteFactura = $cotData['id_cliente_factura'] ?? $cotData['id_cliente'] ?? null;
        $idClienteInforme = $cotData['id_cliente_informe'] ?? $cotData['id_cliente'] ?? null;
        $condComercial = !empty($cotData['condicion_comercial']) ? $cotData['condicion_comercial'] : (str_contains(strtolower($cotData['condicion_pago'] ?? ''), 'credito') ? 'credito' : 'contado');

        $sql = "INSERT INTO ordenes_servicio (codigo_os, id_cotizacion, id_cliente, id_cliente_factura, id_cliente_informe, condicion_comercial, atencion_a, nombre_proyecto, forma_pago, tipo_contrato, es_multimes, fecha_emision, estado, fecha_muestreo, hora_muestreo, tecnico_muestreo, vehiculo_muestreo) 
                VALUES (:codigo_os, :id_cotizacion, :id_cliente, :id_cliente_factura, :id_cliente_informe, :condicion_comercial, :atencion_a, :nombre_proyecto, :forma_pago, :tipo_contrato, :es_multimes, CURRENT_DATE, 'Estado 1: Recepcion', :fecha_m, :hora_m, :tecnico_m, :vehiculo_m)";
        $stmtInsert = $this->db->prepare($sql);
        $esMensCotOp = !empty($cotData['es_mensual']) ? 1 : 0;
        $stmtInsert->execute([
            'codigo_os' => $codigoOS,
            'id_cotizacion' => $idCotizacion,
            'id_cliente' => $idClienteFactura,
            'id_cliente_factura' => $idClienteFactura,
            'id_cliente_informe' => $idClienteInforme,
            'condicion_comercial' => $condComercial,
            'atencion_a' => $cotData['atencion_a'] ?? '',
            'nombre_proyecto' => $cotData['nombre_proyecto'] ?? '',
            'forma_pago' => $cotData['condicion_pago'] ?? 'Pago contra entrega',
            'tipo_contrato' => $tipoContrato,
            'es_multimes' => $esMensCotOp,
            'fecha_m' => !empty($fechaMuestreo) ? $fechaMuestreo : null,
            'hora_m' => !empty($horaMuestreo) ? $horaMuestreo : null,
            'tecnico_m' => !empty($tecnicoMuestreo) ? $tecnicoMuestreo : null,
            'vehiculo_m' => !empty($vehiculoMuestreo) ? $vehiculoMuestreo : null
        ]);
        $idOsCreadaOp = (int)$this->db->lastInsertId();
        if (class_exists(\Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::class)) {
            $tieneAnxOp = !empty($cotData['incluir_anexo_tecnico'])
                && \Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::esAnexoMensualJson($cotData['anexo_tecnico'] ?? null);
            if ($esMensCotOp === 1 || $tieneAnxOp) {
                \Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::sincronizarEnsayosOperativosEnCotizacion(
                    $this->db,
                    $idCotizacion,
                    $idOsCreadaOp > 0 ? $idOsCreadaOp : null
                );
            }
        }

        return $codigoOS;
    }

    /**
     * Obtiene el listado de Órdenes de Servicio (O/S) con soporte de filtros por pestañas (Bandeja Activa vs Histórico/Archivo).
     */
    public function obtenerOSActivas(string $busqueda = '', string $tab = 'activas'): array {
        $sql = "SELECT os.*,
                       cot.codigo AS cot_codigo, cot.nombre_proyecto, cot.total AS cot_total, cot.condicion_pago,
                       COALESCE(os.condicion_comercial, cot.condicion_comercial, 'contado') AS condicion_comercial,
                       cli.id AS cliente_id, cli.nombre_razon_social AS cliente_nombre,
                       cli.email AS cliente_email,
                       cli_fact.id AS cliente_factura_id, cli_fact.nombre_razon_social AS cliente_factura_nombre,
                       cli_inf.id AS cliente_informe_id, cli_inf.nombre_razon_social AS cliente_informe_nombre
                FROM ordenes_servicio os
                JOIN cotizaciones cot ON os.id_cotizacion = cot.id
                JOIN clientes cli ON cot.id_cliente = cli.id
                LEFT JOIN clientes cli_fact ON cli_fact.id = COALESCE(os.id_cliente_factura, cot.id_cliente_factura, cot.id_cliente)
                LEFT JOIN clientes cli_inf ON cli_inf.id = COALESCE(os.id_cliente_informe, cot.id_cliente_informe, cot.id_cliente)";

        $where = [];
        $params = [];

        if ($tab === 'historico' || $tab === 'archivo') {
            $where[] = "os.estado IN ('Finalizado', 'Archivado', 'Cerrado')";
        } elseif ($tab === 'todas') {
            // Sin filtro de estado
        } elseif ($tab === 'muestreo') {
            $where[] = "(os.estado NOT IN ('Finalizado', 'Archivado', 'Cerrado') OR os.estado IS NULL)";
            $where[] = "os.requiere_muestreo = 1 AND (os.tecnico_muestreo IS NULL OR os.tecnico_muestreo = '' OR os.fecha_muestreo IS NULL)";
        } else {
            // Por defecto: Bandeja activa de operaciones pendientes
            $where[] = "(os.estado NOT IN ('Finalizado', 'Archivado', 'Cerrado') OR os.estado IS NULL)";
        }

        if ($busqueda !== '') {
            $where[] = "(os.codigo_os LIKE :q1 OR cot.nombre_proyecto LIKE :q2 OR cli.nombre_razon_social LIKE :q3)";
            $term = '%' . trim($busqueda) . '%';
            $params['q1'] = $term;
            $params['q2'] = $term;
            $params['q3'] = $term;
        }

        if (!empty($where)) {
            $sql .= " WHERE " . implode(' AND ', $where);
        }

        $sql .= " ORDER BY os.id DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Obtiene los conteos de órdenes de servicio por pestaña para navegación rápida.
     */
    public function obtenerConteosTabsOS(): array {
        try {
            $sql = "SELECT 
                        COUNT(CASE WHEN (os.estado NOT IN ('Finalizado', 'Archivado', 'Cerrado') OR os.estado IS NULL) THEN 1 END) AS activas,
                        COUNT(CASE WHEN (os.estado NOT IN ('Finalizado', 'Archivado', 'Cerrado') OR os.estado IS NULL) AND os.requiere_muestreo = 1 AND (os.tecnico_muestreo IS NULL OR os.tecnico_muestreo = '' OR os.fecha_muestreo IS NULL) THEN 1 END) AS muestreo,
                        COUNT(CASE WHEN os.estado IN ('Finalizado', 'Archivado', 'Cerrado') THEN 1 END) AS historico,
                        COUNT(*) AS todas
                    FROM ordenes_servicio os";
            $res = $this->db->query($sql)->fetch(PDO::FETCH_ASSOC);

            return [
                'activas' => (int)($res['activas'] ?? 0),
                'muestreo' => (int)($res['muestreo'] ?? 0),
                'ensayos' => 0,
                'historico' => (int)($res['historico'] ?? 0),
                'todas' => (int)($res['todas'] ?? 0)
            ];
        } catch (\Throwable $e) {
            return ['activas' => 0, 'muestreo' => 0, 'ensayos' => 0, 'historico' => 0, 'todas' => 0];
        }
    }

    /**
     * Obtiene los productos/ensayos de una O/S y su estado de recepción (aislado por O/S y soportando múltiples muestras por servicio).
     */
    public function obtenerItemsOS(int $idOS): array {
        $flagPermitido = '1 AS permitido';
        $filtroPermitido = '';
        $whitelist = new \Cycsa\Modulos\OrdenesServicio\Modelos\OrdenServicioModelo();
        if ($whitelist->tablaEnsayosPermitidosDisponible()) {
            $flagPermitido = "CASE
                WHEN NOT EXISTS (
                    SELECT 1 FROM orden_servicio_ensayos_permitidos p0 WHERE p0.id_os = os.id
                ) THEN 1
                WHEN EXISTS (
                    SELECT 1 FROM orden_servicio_ensayos_permitidos p1
                    WHERE p1.id_os = os.id AND p1.id_cotizacion_detalle = cd.id
                ) THEN 1
                ELSE 0
            END AS permitido";
            $filtroPermitido = " AND (
                NOT EXISTS (SELECT 1 FROM orden_servicio_ensayos_permitidos p2 WHERE p2.id_os = os.id)
                OR EXISTS (
                    SELECT 1 FROM orden_servicio_ensayos_permitidos p3
                    WHERE p3.id_os = os.id AND p3.id_cotizacion_detalle = cd.id
                )
            )";
        }

        $sql = "SELECT cd.id, cd.id AS id_detalle, cd.id_producto, cd.descripcion_ensayo, cd.observaciones, cd.codigo_servicio, cd.norma_astm, cd.resultados_json, cd.cantidad AS cantidad, cd.cantidad AS cantidad_facturada,
                       p.formato_id, fe.archivo_markdown, fe.nombre AS formato_nombre,
                       {$flagPermitido},
                       (SELECT COUNT(DISTINCT lm.id)
                        FROM ensayo_edades ee
                        JOIN lotes_muestras lm ON ee.id_lote = lm.id
                        JOIN recepcion_muestras rm ON lm.id_recepcion = rm.id
                        WHERE ee.id_detalle_cotizacion = cd.id AND rm.id_os = os.id) AS total_recibidos,
                       (SELECT rm.codigo_muestra 
                        FROM ensayo_edades ee 
                        JOIN lotes_muestras lm ON ee.id_lote = lm.id
                        JOIN recepcion_muestras rm ON lm.id_recepcion = rm.id
                        WHERE ee.id_detalle_cotizacion = cd.id AND rm.id_os = os.id
                        ORDER BY lm.id DESC LIMIT 1) AS codigo_muestra,
                       (SELECT lm.id 
                        FROM ensayo_edades ee 
                        JOIN lotes_muestras lm ON ee.id_lote = lm.id
                        JOIN recepcion_muestras rm ON lm.id_recepcion = rm.id
                        WHERE ee.id_detalle_cotizacion = cd.id AND rm.id_os = os.id
                        ORDER BY lm.id DESC LIMIT 1) AS id_lote
                FROM cotizacion_detalles cd
                JOIN ordenes_servicio os ON cd.id_cotizacion = os.id_cotizacion
                LEFT JOIN productos p ON cd.id_producto = p.id
                LEFT JOIN formatos_ensayos fe ON p.formato_id = fe.id
                WHERE os.id = :id_os{$filtroPermitido}";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id_os' => $idOS]);
        $itemsBase = array_values(array_filter(
            $stmt->fetchAll(PDO::FETCH_ASSOC),
            static fn(array $item): bool => (int)($item['permitido'] ?? 1) === 1
        ));
        if (function_exists('filtrarEnsayosOperativosSinLineaMensual')) {
            $itemsBase = filtrarEnsayosOperativosSinLineaMensual($itemsBase);
        }

        if (empty($itemsBase)) {
            return [];
        }

        // Expandir automáticamente a una unidad de trabajo independiente por cada (Hoja RT-FM-13 × Producto asignado)
        // para que cada nueva RT-FM-13 genere su propia entrada en Captura Técnica, Matriz y Ver en Operaciones.
        $mapaBase = [];
        foreach ($itemsBase as $ib) {
            $mapaBase[(int)$ib['id']] = $ib;
        }

        $paresHojaDetalle = [];
        $infoHojas = [];
        try {
            $stmtH = $this->db->prepare("SELECT id, numero_registro, id_detalle_cotizacion, etapa_flujo, recepcion_completa, fecha_creacion FROM hojas_solicitud WHERE id_os = :id_os ORDER BY id ASC");
            $stmtH->execute(['id_os' => $idOS]);
            foreach ($stmtH->fetchAll(PDO::FETCH_ASSOC) as $hRow) {
                $hid = (int)$hRow['id'];
                $infoHojas[$hid] = $hRow;
            }
        } catch (\Throwable $e) {
            $infoHojas = [];
        }

        if (!empty($infoHojas)) {
            $hojaIds = array_keys($infoHojas);
            $inH = implode(',', array_map('intval', $hojaIds));

            // 1. Pares desde hojas_solicitud_detalles (asignación explícita muestra -> producto)
            $conteosMuestrasPar = [];
            try {
                $stmtHsd = $this->db->query("
                    SELECT id_hoja_solicitud AS id_hoja, id_detalle_cotizacion AS id_det, COUNT(*) AS cnt
                    FROM hojas_solicitud_detalles
                    WHERE id_hoja_solicitud IN ({$inH})
                      AND id_detalle_cotizacion IS NOT NULL AND id_detalle_cotizacion > 0
                    GROUP BY id_hoja_solicitud, id_detalle_cotizacion
                    ORDER BY id_hoja_solicitud ASC, id_detalle_cotizacion ASC
                ");
                foreach ($stmtHsd->fetchAll(PDO::FETCH_ASSOC) as $rP) {
                    $hid = (int)$rP['id_hoja'];
                    $did = (int)$rP['id_det'];
                    if (isset($mapaBase[$did])) {
                        $clave = $hid . ':' . $did;
                        $paresHojaDetalle[$clave] = ['id_hoja' => $hid, 'id_detalle' => $did];
                        $conteosMuestrasPar[$clave] = (int)$rP['cnt'];
                    }
                }
            } catch (\Throwable $e) {
            }

            // 2. Pares desde hojas_solicitud.id_detalle_cotizacion (hojas 1-a-1)
            foreach ($infoHojas as $hid => $hRow) {
                $didH = (int)($hRow['id_detalle_cotizacion'] ?? 0);
                if ($didH > 0 && isset($mapaBase[$didH])) {
                    $clave = $hid . ':' . $didH;
                    if (!isset($paresHojaDetalle[$clave])) {
                        $paresHojaDetalle[$clave] = ['id_hoja' => $hid, 'id_detalle' => $didH];
                    }
                }
            }

            // 3. Pares ya aprovisionados en hojas_matrices_resultados
            $resultadosPorPar = [];
            if (function_exists('tablaHojasMatricesDisponible') && tablaHojasMatricesDisponible($this->db)) {
                try {
                    $stmtHmr = $this->db->prepare("SELECT id_hoja, id_detalle_cotizacion, resultados_json FROM hojas_matrices_resultados WHERE id_os = :id_os ORDER BY id_hoja ASC, id_detalle_cotizacion ASC");
                    $stmtHmr->execute(['id_os' => $idOS]);
                    foreach ($stmtHmr->fetchAll(PDO::FETCH_ASSOC) as $rM) {
                        $hid = (int)$rM['id_hoja'];
                        $did = (int)$rM['id_detalle_cotizacion'];
                        if (isset($mapaBase[$did]) && isset($infoHojas[$hid])) {
                            $clave = $hid . ':' . $did;
                            $paresHojaDetalle[$clave] = ['id_hoja' => $hid, 'id_detalle' => $did];
                            $resultadosPorPar[$clave] = $rM['resultados_json'];
                        }
                    }
                } catch (\Throwable $e) {
                }
            }

            if (!empty($paresHojaDetalle)) {
                // Ordenar por id_hoja ASC, id_detalle ASC
                uasort($paresHojaDetalle, static function (array $a, array $b): int {
                    return ($a['id_hoja'] <=> $b['id_hoja']) ?: ($a['id_detalle'] <=> $b['id_detalle']);
                });

                // Contar cuántas hojas distintas tiene cada producto para decidir fallback legado de resultados_json
                $hojasPorDetalle = [];
                foreach ($paresHojaDetalle as $pItem) {
                    $hojasPorDetalle[$pItem['id_detalle']][] = $pItem['id_hoja'];
                }

                // Códigos de muestra por (id_hoja, id_detalle) si ya ingresaron a recepcion_muestras
                $codMuestraPorPar = [];
                try {
                    $stmtRm = $this->db->prepare("
                        SELECT id_hoja, id_detalle_cotizacion, codigo_muestra
                        FROM recepcion_muestras
                        WHERE id_os = :id_os AND id_hoja IS NOT NULL
                        ORDER BY id DESC
                    ");
                    $stmtRm->execute(['id_os' => $idOS]);
                    foreach ($stmtRm->fetchAll(PDO::FETCH_ASSOC) as $rmR) {
                        $cPar = (int)$rmR['id_hoja'] . ':' . (int)($rmR['id_detalle_cotizacion'] ?? 0);
                        if (!isset($codMuestraPorPar[$cPar])) {
                            $codMuestraPorPar[$cPar] = (string)$rmR['codigo_muestra'];
                        }
                    }
                } catch (\Throwable $e) {
                }

                $itemsExpandidos = [];
                $detallesCubiertos = [];
                foreach ($paresHojaDetalle as $clave => $pItem) {
                    $hid = $pItem['id_hoja'];
                    $did = $pItem['id_detalle'];
                    $detallesCubiertos[$did] = true;
                    $item = $mapaBase[$did];
                    $hMeta = $infoHojas[$hid];

                    $item['id_hoja'] = $hid;
                    $item['hoja_numero_registro'] = (string)($hMeta['numero_registro'] ?? ('#' . $hid));
                    $item['hoja_etapa_flujo'] = (string)($hMeta['etapa_flujo'] ?? 'recepcion_borrador');
                    $item['hoja_recepcion_completa'] = (int)($hMeta['recepcion_completa'] ?? 0);

                    if (!empty($conteosMuestrasPar[$clave])) {
                        $item['cantidad'] = $conteosMuestrasPar[$clave];
                        $item['muestras_hoja_count'] = $conteosMuestrasPar[$clave];
                    }

                    if (array_key_exists($clave, $resultadosPorPar)) {
                        // Si existe fila explícita en hojas_matrices_resultados, respetar su contenido exacto (incluso NULL para una hoja nueva)
                        if ($resultadosPorPar[$clave] !== null) {
                            $item['resultados_json'] = $resultadosPorPar[$clave];
                        } else {
                            // Solo heredar resultados_json legado de cotizacion_detalles si esta es la ÚNICA hoja de este producto y aún no había nada en hojas_matrices_resultados
                            $esUnicaHojaDet = (count($hojasPorDetalle[$did] ?? []) === 1);
                            $item['resultados_json'] = $esUnicaHojaDet ? ($mapaBase[$did]['resultados_json'] ?? null) : null;
                        }
                    } else {
                        $primeraHojaDet = (int)($hojasPorDetalle[$did][0] ?? 0);
                        $item['resultados_json'] = ($primeraHojaDet === $hid) ? ($mapaBase[$did]['resultados_json'] ?? null) : null;
                    }

                    if (isset($codMuestraPorPar[$clave])) {
                        $item['codigo_muestra'] = $codMuestraPorPar[$clave];
                    }

                    $itemsExpandidos[] = $item;
                }

                // Si la O/S solo tiene 1 hoja y existen otros productos permitidos sin asignar aún, mantener comportamiento esperado solo si no hay múltiples hojas;
                // si ya hay productos asignados por muestra en RT-FM-13, cada RT-FM-13 muestra únicamente los productos que se le asignaron.
                return $itemsExpandidos;
            }
        }

        return $itemsBase;
    }

    /**
     * Obtiene una sola O/S con detalles del cliente y del proyecto.
     */
    public function obtenerOSPorId(int $idOS): ?array {
        $sql = "SELECT os.id, os.codigo_os, os.tipo_contrato, os.fecha_emision, os.estado, os.id_cotizacion,
                       os.requiere_muestreo, os.tecnico_muestreo, os.vehiculo_muestreo, os.fecha_muestreo, os.hora_muestreo,
                       os.id_cliente_factura, os.id_cliente_informe,
                       COALESCE(os.condicion_comercial, cot.condicion_comercial, 'contado') AS condicion_comercial,
                       cot.codigo AS cot_codigo, cot.condicion_pago, cot.total AS cot_total,
                       COALESCE(NULLIF(os.nombre_proyecto, ''), NULLIF(cot.nombre_proyecto, ''), '') AS nombre_proyecto,
                       COALESCE(NULLIF(cot.direccion_proyecto, ''), NULLIF(cli.direccion, ''), '') AS direccion_proyecto,
                       COALESCE(NULLIF(os.atencion_a, ''), NULLIF(cot.atencion_a, ''), NULLIF(cli.contacto_nombre, ''), NULLIF(cli.contacto, ''), '') AS atencion_a,
                       COALESCE(NULLIF(os.forma_pago, ''), NULLIF(cot.condicion_pago, ''), 'Pago contra entrega') AS forma_pago,
                       COALESCE(cli_inf.nombre_razon_social, cli.nombre_razon_social) AS cliente_nombre, 
                       cli_fact.nombre_razon_social AS cliente_factura_nombre,
                       cli_inf.nombre_razon_social AS cliente_informe_nombre,
                       COALESCE(cli_inf.identificacion, cli_inf.numero_ruc, cli_inf.numero_cedula, cli.identificacion, cli.numero_ruc, cli.numero_cedula, '') AS cliente_ruc, 
                       COALESCE(NULLIF(cli_inf.direccion, ''), NULLIF(cli.direccion, ''), NULLIF(cot.direccion_proyecto, ''), '') AS cliente_direccion,
                       COALESCE(NULLIF(cli_inf.telefono, ''), NULLIF(cli.telefono, ''), '') AS cliente_telefono, 
                       COALESCE(NULLIF(cli_inf.email, ''), NULLIF(cli.email, ''), NULLIF(cli.contacto_correo, ''), '') AS cliente_email
                FROM ordenes_servicio os
                JOIN cotizaciones cot ON os.id_cotizacion = cot.id
                JOIN clientes cli ON cot.id_cliente = cli.id
                LEFT JOIN clientes cli_inf ON cli_inf.id = COALESCE(os.id_cliente_informe, cot.id_cliente_informe, cot.id_cliente)
                LEFT JOIN clientes cli_fact ON cli_fact.id = COALESCE(os.id_cliente_factura, cot.id_cliente_factura, cot.id_cliente)
                WHERE os.id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id' => $idOS]);
        $res = $stmt->fetch(PDO::FETCH_ASSOC);
        return $res ?: null;
    }

    /**
     * Alias aditivo para obtenerOSPorId($idOS).
     */
    public function obtenerPorId(int $idOS): ?array {
        return $this->obtenerOSPorId($idOS);
    }
    

    /**
     * Obtiene los detalles de la cotización asociados.
     */
    public function obtenerDetallesCotizacion(int $idCotizacion): array {
        $sql = "SELECT cd.id, cd.id_producto, cd.descripcion_ensayo, cd.observaciones, cd.cantidad, cd.resultados_json, p.codigo_servicio, p.norma_astm, p.formato_id, p.nombre_comercial, fe.archivo_markdown, fe.nombre AS formato_nombre 
                FROM cotizacion_detalles cd
                LEFT JOIN productos p ON cd.id_producto = p.id
                LEFT JOIN formatos_ensayos fe ON p.formato_id = fe.id
                WHERE cd.id_cotizacion = :id_cotizacion";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id_cotizacion' => $idCotizacion]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return function_exists('filtrarEnsayosOperativosSinLineaMensual')
            ? filtrarEnsayosOperativosSinLineaMensual($rows)
            : $rows;
    }

    /**
     * Deja solo los detalles habilitados para la O/S.
     * Sin filas de whitelist (legado) conserva el listado completo.
     *
     * @param array<int, array<string, mixed>> $detalles
     * @return array<int, array<string, mixed>>
     */
    public function filtrarDetallesPermitidos(int $idOS, array $detalles): array {
        $whitelist = new \Cycsa\Modulos\OrdenesServicio\Modelos\OrdenServicioModelo();
        $ids = $whitelist->obtenerIdsPermitidos($idOS);
        if ($ids === null) {
            foreach ($detalles as &$detalle) {
                $detalle['permitido'] = 1;
            }
            unset($detalle);
            $salida = array_values($detalles);
            return function_exists('filtrarEnsayosOperativosSinLineaMensual')
                ? filtrarEnsayosOperativosSinLineaMensual($salida)
                : $salida;
        }

        $habilitados = array_fill_keys($ids, true);
        $salida = [];
        foreach ($detalles as $detalle) {
            $idDetalle = (int)($detalle['id'] ?? 0);
            if (!isset($habilitados[$idDetalle])) {
                continue;
            }
            $detalle['permitido'] = 1;
            $salida[] = $detalle;
        }
        return function_exists('filtrarEnsayosOperativosSinLineaMensual')
            ? filtrarEnsayosOperativosSinLineaMensual($salida)
            : $salida;
    }

    /**
     * @param array<int, array<string, mixed>> $muestras
     */
    private function afirmarEnsayosDeRecepcionPermitidos(int $idOS, array $muestras): void {
        $whitelist = new \Cycsa\Modulos\OrdenesServicio\Modelos\OrdenServicioModelo();
        foreach ($muestras as $muestra) {
            $idDetalle = (int)($muestra['id_detalle_cotizacion'] ?? 0);
            if (!$whitelist->esEnsayoPermitido($idOS, $idDetalle)) {
                throw new \InvalidArgumentException(
                    'El ensayo (detalle #' . $idDetalle . ') no está habilitado en la Orden de Servicio aprobada.'
                );
            }
        }
    }

    /**
     * Registra el ingreso de muestras y especímenes (Fase Recepción).
     */
    public function registrarRecepcion(array $datos): bool {
        $this->ultimoErrorRecepcion = null;
        try {
            $this->db->beginTransaction();

            $idOS = (int)$datos['id_os'];
            $idHoja = (int)($datos['id_hoja'] ?? 0);

            $entregadoPor = trim($datos['entregado_por'] ?? '');
            $observaciones = trim($datos['observaciones'] ?? '');
            $fechaRecepcion = $datos['fecha_recepcion'] ?? date('Y-m-d H:i:s');
            
            $tipoMuestra = in_array($datos['tipo_muestra'] ?? '', ['Campo', 'Laboratorio']) ? $datos['tipo_muestra'] : 'Laboratorio';
            $isQaQc = !empty($datos['is_qa_qc']) ? 1 : 0;

            // Decodificar múltiples muestras si vienen del frontend
            $muestrasData = [];
            if (!empty($datos['muestras_recibidas_json'])) {
                $muestrasData = json_decode($datos['muestras_recibidas_json'], true) ?: [];
            }

            // Si no viene el JSON (fallback / retrocompatibilidad), creamos un array con la muestra única
            if (empty($muestrasData)) {
                $muestrasData[] = [
                    'codigo_campo' => trim($datos['codigo_campo'] ?? ''),
                    'id_cilindro' => trim($datos['id_cilindro'] ?? ''),
                    'nombre_lote' => trim($datos['nombre_lote'] ?? 'Muestra General'),
                    'fecha_moldeo' => $datos['fecha_moldeo'] ?? date('Y-m-d'),
                    'diseno_resistencia' => trim($datos['diseno_resistencia'] ?? ''),
                    'revenimiento_in' => !empty($datos['revenimiento_in']) ? (float)$datos['revenimiento_in'] : null,
                    'revenimiento_cm' => !empty($datos['revenimiento_cm']) ? (float)$datos['revenimiento_cm'] : null,
                    'temperatura_c' => !empty($datos['temperatura_c']) ? (float)$datos['temperatura_c'] : null,
                    'procedimiento_muestreo' => trim($datos['procedimiento_muestreo'] ?? 'ASTM C172'),
                    'id_detalle_cotizacion' => (int)$datos['id_detalle_cotizacion'],
                    'edades_dias' => $datos['edades_dias'] ?? [],
                    'edades_identificadores' => $datos['edades_identificadores'] ?? []
                ];
            }

            $this->afirmarEnsayosDeRecepcionPermitidos($idOS, $muestrasData);

            // La limpieza solo corre si cada ensayo del ingreso está habilitado.
            // ISO 17025: Nunca eliminar muestras con estado 'Anulada' para preservar bloqueo definitivo del código.
            if (!empty($datos['limpiar_previas'])) {
                if ($idHoja > 0) {
                    $this->db->prepare("DELETE FROM ensayo_edades WHERE id_lote IN (SELECT lm.id FROM lotes_muestras lm JOIN recepcion_muestras rm ON lm.id_recepcion = rm.id WHERE rm.id_os = :id_os AND rm.id_hoja = :id_hoja AND COALESCE(rm.estado, '') != 'Anulada')")->execute(['id_os' => $idOS, 'id_hoja' => $idHoja]);
                    $this->db->prepare("DELETE FROM lotes_muestras WHERE id_recepcion IN (SELECT id FROM recepcion_muestras WHERE id_os = :id_os AND id_hoja = :id_hoja AND COALESCE(estado, '') != 'Anulada')")->execute(['id_os' => $idOS, 'id_hoja' => $idHoja]);
                    $this->db->prepare("DELETE FROM recepcion_muestras WHERE id_os = :id_os AND id_hoja = :id_hoja AND COALESCE(estado, '') != 'Anulada'")->execute(['id_os' => $idOS, 'id_hoja' => $idHoja]);
                } else {
                    $this->db->prepare("DELETE FROM ensayo_edades WHERE id_lote IN (SELECT lm.id FROM lotes_muestras lm JOIN recepcion_muestras rm ON lm.id_recepcion = rm.id WHERE rm.id_os = :id_os AND COALESCE(rm.estado, '') != 'Anulada')")->execute(['id_os' => $idOS]);
                    $this->db->prepare("DELETE FROM lotes_muestras WHERE id_recepcion IN (SELECT id FROM recepcion_muestras WHERE id_os = :id_os AND COALESCE(estado, '') != 'Anulada')")->execute(['id_os' => $idOS]);
                    $this->db->prepare("DELETE FROM recepcion_muestras WHERE id_os = :id_os AND COALESCE(estado, '') != 'Anulada'")->execute(['id_os' => $idOS]);
                }
            }

            // ADQUIRIR CANDADO DE CONCURRENCIA PARA RECEPCION DE MUESTRAS
            $this->db->prepare("SELECT GET_LOCK('lock_recepcion_muestras', 10)")->execute();

            $isTestingEnv = (getenv('APP_ENV') === 'testing' || ($_ENV['APP_ENV'] ?? '') === 'testing');
            $recibidoPorId = !empty($datos['recibido_por']) && is_numeric($datos['recibido_por'])
                ? (int)$datos['recibido_por']
                : (int)($_SESSION['usuario_id'] ?? 0);
            if ($recibidoPorId <= 0) {
                if ($isTestingEnv) {
                    $recibidoPorId = 1;
                } else {
                    throw new \InvalidArgumentException('Usuario de recepción no autenticado o no especificado (ISO/IEC 17025).');
                }
            }

            $anio = (int)date('Y', strtotime($fechaRecepcion));
            $anioShort = date('y', strtotime($fechaRecepcion));
            $ordenLoteSeq = 1;

            foreach ($muestrasData as $m) {
                $codigoCampo = trim($m['codigo_campo'] ?? '');
                $idCilindro = trim($m['id_cilindro'] ?? '');
                $nombreLote = trim($m['nombre_lote'] ?? 'Muestra General');
                $fechaMoldeo = $m['fecha_moldeo'] ?? date('Y-m-d');
                $disenoResistencia = trim($m['diseno_resistencia'] ?? '');
                $revenimientoIn = !empty($m['revenimiento_in']) ? (float)$m['revenimiento_in'] : null;
                $revenimientoCm = !empty($m['revenimiento_cm']) ? (float)$m['revenimiento_cm'] : null;
                if ($revenimientoIn !== null && $revenimientoCm === null) {
                    $revenimientoCm = \Cycsa\Modulos\Operaciones\Servicios\ConfigCalculoLabServicio::calcularRevenimientoCm($revenimientoIn);
                }
                $temperaturaC = !empty($m['temperatura_c']) ? (float)$m['temperatura_c'] : null;
                $procedimiento = trim($m['procedimiento_muestreo'] ?? 'ASTM C172');
                $idDetalleCotizacion = (int)$m['id_detalle_cotizacion'];
                $edadesDias = $m['edades_dias'] ?? [];
                $edadesIdentificadores = $m['edades_identificadores'] ?? [];
                $isQaQcMuestra = isset($m['is_qa_qc']) ? (int)$m['is_qa_qc'] : $isQaQc;
                $esReplicaCR = str_ends_with(strtoupper($codigoCampo), '-CR') || str_ends_with(strtoupper($idCilindro), '-CR') || (($m['replica_codigo'] ?? '') === '-CR');
                if ($esReplicaCR) {
                    $isQaQcMuestra = 1;
                }
                $codigoBaseMatch = $esReplicaCR ? preg_replace('/-CR$/i', '', $codigoCampo ?: $idCilindro) : $codigoCampo;

                // Detectar si la muestra ya trae un código oficial asignado en RT-FM-13 (ej. MS-0001-26 o MC-0001-26)
                $codigoPredefinido = '';
                $tipoMuestraActual = $tipoMuestra;
                if (preg_match('/^(MC|MS)-(\d+)-(?:' . $anio . '|' . $anioShort . ')$/i', $codigoBaseMatch, $matCod)) {
                    $prefijoMuestraRec = strtoupper($matCod[1]);
                    $tipoMuestraActual = ($prefijoMuestraRec === 'MS') ? 'Laboratorio' : 'Campo';
                    $correlativo = (int)$matCod[2];
                    $codigoPredefinido = sprintf("{$prefijoMuestraRec}-%04d-%02d", $correlativo, $anioShort);
                } elseif (preg_match('/^(MC|MS)-(\d+)-(?:' . $anio . '|' . $anioShort . ')$/i', $idCilindro, $matCod)) {
                    $prefijoMuestraRec = strtoupper($matCod[1]);
                    $tipoMuestraActual = ($prefijoMuestraRec === 'MS') ? 'Laboratorio' : 'Campo';
                    $correlativo = (int)$matCod[2];
                    $codigoPredefinido = sprintf("{$prefijoMuestraRec}-%04d-%02d", $correlativo, $anioShort);
                } else {
                    $prefijoMuestraRec = ($tipoMuestra === 'Campo') ? 'MC' : 'MS';
                    $tipoMuestraActual = $tipoMuestra;
                    $correlativo = $this->obtenerSiguienteConsecutivoMuestra($anio, $prefijoMuestraRec);
                }

                // ISO 17025: Si el código predefinido fue anulado, jamás se reutiliza; se asigna el siguiente consecutivo libre.
                if ($codigoPredefinido !== '' && $this->esCodigoMuestraAnulado($codigoPredefinido)) {
                    $correlativo = $this->obtenerSiguienteConsecutivoMuestra($anio, $prefijoMuestraRec);
                    $codigoPredefinido = sprintf("{$prefijoMuestraRec}-%04d-%02d", $correlativo, $anioShort);
                }

                // Sincronizar secuencias_muestras
                $stmtUpsert = $this->db->prepare("INSERT INTO secuencias_muestras (anio, tipo_muestra, ultimo_correlativo) VALUES (:anio, :tipo, :corr) ON DUPLICATE KEY UPDATE ultimo_correlativo = GREATEST(ultimo_correlativo, :corr2)");
                $stmtUpsert->execute(['anio' => $anio, 'tipo' => $tipoMuestraActual, 'corr' => $correlativo, 'corr2' => $correlativo]);

                // Formato de código consecutivo automático e inmutable por tipo (Regla Oficial CYCSA)
                $replicaCodigo = null;
                $codigoMuestra = !empty($codigoPredefinido) ? $codigoPredefinido : sprintf("{$prefijoMuestraRec}-%04d-%02d", $correlativo, $anioShort);

                if ($esReplicaCR) {
                    $replicaCodigo = "-CR";
                    if (!str_ends_with(strtoupper($codigoMuestra), '-CR')) {
                        $codigoMuestra .= "-CR";
                    }
                } elseif ($isQaQcMuestra) {
                    $replicaCodigo = "-1";
                    $codigoMuestra .= $replicaCodigo;
                }

                // Si no se provee código de campo, lo generamos con el mismo prefijo
                if (empty($codigoCampo)) {
                    $codigoCampo = $codigoMuestra;
                }

                $plantillaIdMuestra = !empty($m['plantilla_id']) ? (int)$m['plantilla_id'] : (!empty($datos['plantilla_id']) ? (int)$datos['plantilla_id'] : null);
                $ordenEnLote = isset($m['orden_en_lote']) ? (int)$m['orden_en_lote'] : ($ordenLoteSeq++);

                // 1. Insertar Recepción con inmutabilidad y sellado (incluyendo id_detalle_cotizacion cuando existe la columna)
                $tieneColDetRm = false;
                try {
                    $chkRmCol = $this->db->query("SHOW COLUMNS FROM recepcion_muestras LIKE 'id_detalle_cotizacion'");
                    $tieneColDetRm = (bool)($chkRmCol && $chkRmCol->fetch(PDO::FETCH_ASSOC));
                } catch (\Throwable $e) {
                    $tieneColDetRm = false;
                }
                if ($tieneColDetRm) {
                    $sqlRec = "INSERT INTO recepcion_muestras (id_os, id_hoja, id_detalle_cotizacion, correlativo_anual, anio, tipo_muestra, codigo_muestra, id_cilindro, codigo_campo, is_qa_qc, replica_codigo, is_sealed, orden_en_lote, plantilla_id, fecha_recepcion, recibido_por, entregado_por, observaciones, estado)
                               VALUES (:id_os, :id_hoja, :id_detalle_cotizacion, :correlativo_anual, :anio, :tipo_muestra, :codigo_muestra, :id_cilindro, :codigo_campo, :is_qa_qc, :replica_codigo, 1, :orden_en_lote, :plantilla_id, :fecha_recepcion, :recibido_por, :entregado_por, :observaciones, 'Registrado')";
                } else {
                    $sqlRec = "INSERT INTO recepcion_muestras (id_os, id_hoja, correlativo_anual, anio, tipo_muestra, codigo_muestra, id_cilindro, codigo_campo, is_qa_qc, replica_codigo, is_sealed, orden_en_lote, plantilla_id, fecha_recepcion, recibido_por, entregado_por, observaciones, estado)
                               VALUES (:id_os, :id_hoja, :correlativo_anual, :anio, :tipo_muestra, :codigo_muestra, :id_cilindro, :codigo_campo, :is_qa_qc, :replica_codigo, 1, :orden_en_lote, :plantilla_id, :fecha_recepcion, :recibido_por, :entregado_por, :observaciones, 'Registrado')";
                }
                $paramsRec = [
                    'id_os' => $idOS,
                    'id_hoja' => ($idHoja > 0 ? $idHoja : null),
                    'correlativo_anual' => $correlativo,
                    'anio' => $anio,
                    'tipo_muestra' => $tipoMuestraActual,
                    'codigo_muestra' => $codigoMuestra,
                    'id_cilindro' => $idCilindro,
                    'codigo_campo' => $codigoCampo,
                    'is_qa_qc' => $isQaQcMuestra,
                    'replica_codigo' => $replicaCodigo,
                    'orden_en_lote' => $ordenEnLote,
                    'plantilla_id' => $plantillaIdMuestra,
                    'fecha_recepcion' => $fechaRecepcion,
                    'recibido_por' => $recibidoPorId,
                    'entregado_por' => $entregadoPor,
                    'observaciones' => $observaciones
                ];
                if ($tieneColDetRm) {
                    $paramsRec['id_detalle_cotizacion'] = $idDetalleCotizacion > 0 ? $idDetalleCotizacion : null;
                }
                $stmtRec = $this->db->prepare($sqlRec);
                $stmtRec->execute($paramsRec);

                $idRecepcion = $this->db->lastInsertId();

                // 2. Insertar Lote
                $sqlLote = "INSERT INTO lotes_muestras (id_recepcion, nombre_lote, diseno_resistencia, fecha_moldeo, revenimiento_in, revenimiento_cm, temperatura_c, procedimiento_muestreo)
                            VALUES (:id_recepcion, :nombre_lote, :diseno_resistencia, :fecha_moldeo, :revenimiento_in, :revenimiento_cm, :temperatura_c, :procedimiento_muestreo)";
                $stmtLote = $this->db->prepare($sqlLote);
                $stmtLote->execute([
                    'id_recepcion' => $idRecepcion,
                    'nombre_lote' => $nombreLote,
                    'diseno_resistencia' => $disenoResistencia,
                    'fecha_moldeo' => $fechaMoldeo,
                    'revenimiento_in' => $revenimientoIn,
                    'revenimiento_cm' => $revenimientoCm,
                    'temperatura_c' => $temperaturaC,
                    'procedimiento_muestreo' => $procedimiento
                ]);

                $idLote = $this->db->lastInsertId();

                // 3. Generar Especímenes y Edades Programadas
                if (empty($edadesDias)) {
                    $sqlEdad = "INSERT INTO ensayo_edades (id_lote, id_detalle_cotizacion, identificador_especimen, edad_dias, fecha_programada, estado)
                                VALUES (:id_lote, :id_detalle_cotizacion, 'Muestra', 0, :fecha_programada, 'Completado')";
                    $stmtEdad = $this->db->prepare($sqlEdad);
                    $stmtEdad->execute([
                        'id_lote' => $idLote,
                        'id_detalle_cotizacion' => $idDetalleCotizacion,
                        'fecha_programada' => $fechaMoldeo
                    ]);
                } else {
                    for ($i = 0; $i < count($edadesDias); $i++) {
                        $edadDias = (int)$edadesDias[$i];
                        $identificadores = trim($edadesIdentificadores[$i] ?? '');
                        if ($edadDias <= 0 || $identificadores === '') continue;

                        $especimenes = explode(',', $identificadores);
                        foreach ($especimenes as $espName) {
                            $espName = trim($espName);
                            if ($espName === '') continue;

                            $fechaProgramada = date('Y-m-d', strtotime("$fechaMoldeo + $edadDias days"));

                            $sqlEdad = "INSERT INTO ensayo_edades (id_lote, id_detalle_cotizacion, identificador_especimen, edad_dias, fecha_programada, estado)
                                        VALUES (:id_lote, :id_detalle_cotizacion, :identificador_especimen, :edad_dias, :fecha_programada, 'Programado')";
                            $stmtEdad = $this->db->prepare($sqlEdad);
                            $stmtEdad->execute([
                                'id_lote' => $idLote,
                                'id_detalle_cotizacion' => $idDetalleCotizacion,
                                'identificador_especimen' => $espName,
                                'edad_dias' => $edadDias,
                                'fecha_programada' => $fechaProgramada
                            ]);
                        }
                    }
                }
            }

            // Obtener todos los ítems de la O/S y verificar si todos han sido recibidos
            $items = $this->obtenerItemsOS($idOS);
            $todosRecibidos = true;
            foreach ($items as $item) {
                $esRecibidoAhora = false;
                foreach ($muestrasData as $m) {
                    if ((int)$item['id_detalle'] === (int)$m['id_detalle_cotizacion']) {
                        $esRecibidoAhora = true;
                        break;
                    }
                }
                if (empty($item['codigo_muestra']) && !$esRecibidoAhora) {
                    $todosRecibidos = false;
                    break;
                }
            }

            // Actualizar estado operativo de la O/S sin retroceder estados más avanzados o cerrados
            $stmtEstActual = $this->db->prepare("SELECT estado FROM ordenes_servicio WHERE id = :id_os");
            $stmtEstActual->execute(['id_os' => $idOS]);
            $estadoActualOS = (string)($stmtEstActual->fetchColumn() ?: '');
            $estadosNoRetroceder = [
                'Estado 6: Ejecucion Ensayos',
                'Estado 7: Revision Resultados',
                'Finalizado',
                'Archivado',
                'Cerrado',
            ];
            if (!in_array($estadoActualOS, $estadosNoRetroceder, true)) {
                $nuevoEstadoOS = $todosRecibidos ? 'Estado 5: Solicitud Tecnicos' : 'En Proceso';
                $this->db->prepare("UPDATE ordenes_servicio SET estado = :nuevo_estado WHERE id = :id_os")
                         ->execute(['nuevo_estado' => $nuevoEstadoOS, 'id_os' => $idOS]);
            }

            $this->db->commit();
            try {
                $this->db->prepare("SELECT RELEASE_LOCK('lock_recepcion_muestras')")->execute();
            } catch (Exception $lex) {}
            return true;
        } catch (Exception $e) {
            $this->ultimoErrorRecepcion = $e->getMessage();
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            try {
                $this->db->prepare("SELECT RELEASE_LOCK('lock_recepcion_muestras')")->execute();
            } catch (Exception $lex) {}
            if (!str_contains($e->getMessage(), 'no está habilitado')) {
                error_log("Error al registrar recepción LIMS: " . $e->getMessage());
            }
            return false;
        }
    }

    /**
     * Obtiene los ensayos programados para el calendario de rupturas.
     */
    public function obtenerEventosCalendario(string $inicio, string $fin): array {
        $sql = "SELECT ee.id AS id_ensayo, ee.edad_dias, ee.identificador_especimen, ee.fecha_programada AS fecha_evento, 
                       ee.estado, lm.nombre_lote, rm.codigo_muestra, rm.codigo_campo,
                       'ruptura' AS tipo_evento, '' AS codigo_os, '' AS hora_muestreo, '' AS tecnico_muestreo, '' AS vehiculo_muestreo
                FROM ensayo_edades ee
                JOIN lotes_muestras lm ON ee.id_lote = lm.id
                JOIN recepcion_muestras rm ON lm.id_recepcion = rm.id
                WHERE ee.fecha_programada BETWEEN :inicio AND :fin
                
                UNION ALL
                
                SELECT os.id AS id_ensayo, 0 AS edad_dias, '' AS identificador_especimen, os.fecha_muestreo AS fecha_evento,
                       os.estado, '' AS nombre_lote, '' AS codigo_muestra, '' AS codigo_campo,
                       'muestreo' AS tipo_evento, os.codigo_os, os.hora_muestreo, os.tecnico_muestreo, os.vehiculo_muestreo
                FROM ordenes_servicio os
                WHERE os.fecha_muestreo BETWEEN :inicio_m AND :fin_m
                  AND os.fecha_muestreo IS NOT NULL
                
                ORDER BY fecha_evento ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'inicio' => $inicio, 
            'fin' => $fin,
            'inicio_m' => $inicio,
            'fin_m' => $fin
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Obtiene todas las recepciones registradas.
     */
    public function obtenerRecepciones(string $busqueda = ''): array {
        $sql = "SELECT lm.id, rm.codigo_muestra, rm.codigo_campo, rm.fecha_recepcion, rm.estado,
                       os.codigo_os, lm.nombre_lote, lm.fecha_moldeo
                FROM recepcion_muestras rm
                JOIN ordenes_servicio os ON rm.id_os = os.id
                JOIN lotes_muestras lm ON lm.id_recepcion = rm.id";

        if ($busqueda !== '') {
            $sql .= " WHERE rm.codigo_muestra LIKE :q1 OR rm.codigo_campo LIKE :q2 OR lm.nombre_lote LIKE :q3
                      ORDER BY rm.id DESC";
            $stmt = $this->db->prepare($sql);
            $term = '%' . trim($busqueda) . '%';
            $stmt->execute(['q1' => $term, 'q2' => $term, 'q3' => $term]);
        } else {
            $sql .= " ORDER BY rm.id DESC";
            $stmt = $this->db->query($sql);
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Obtiene especímenes programados para un lote específico.
     */
    public function obtenerDetallesLote(int $idLote): array {
        $sql = "SELECT ee.id, ee.identificador_especimen, ee.edad_dias, ee.fecha_programada, ee.fecha_ensaye_real,
                       ee.carga_lbs, ee.area_in2, ee.resistencia_psi, ee.resistencia_kgcm2, ee.porcentaje_diseno,
                       ee.cumple_norma, ee.estado, p.porcentaje_minimo_esperado, cd.descripcion_ensayo AS nombre_ensayo
                FROM ensayo_edades ee
                LEFT JOIN lotes_muestras lm ON ee.id_lote = lm.id
                LEFT JOIN cotizacion_detalles cd ON ee.id_detalle_cotizacion = cd.id
                LEFT JOIN ensayos_parametros p ON cd.id_producto = p.id_producto AND ee.edad_dias = p.edad_evaluada
                WHERE ee.id_lote = :id_lote
                ORDER BY ee.edad_dias ASC, ee.identificador_especimen ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id_lote' => $idLote]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Guarda el resultado de una ruptura experimental (Técnico).
     */
    public function guardarResultadoRuptura(int $idEnsayo, array $datos): array {
        try {
            $cargaLbs = (float)$datos['carga_lbs'];
            $areaIn2 = (float)$datos['area_in2'];
            
            // Cálculo oficial RT-FM-61 / ConfigCalculoLabServicio
            $calcRes = \Cycsa\Modulos\Operaciones\Servicios\ConfigCalculoLabServicio::calcularResistenciaCilindro($cargaLbs, $areaIn2, [], $this->db);
            $resistenciaPsi = $calcRes['esfuerzo_psi'];
            $resistenciaKg = $calcRes['esfuerzo_kgcm2'];

            // Obtener info del ensayo actual (edad, lote, diseño)
            $stmtLote = $this->db->prepare("SELECT lm.id AS id_lote, lm.diseno_resistencia, ee.id_detalle_cotizacion, ee.edad_dias
                                            FROM ensayo_edades ee
                                            JOIN lotes_muestras lm ON ee.id_lote = lm.id
                                            WHERE ee.id = :id");
            $stmtLote->execute(['id' => $idEnsayo]);
            $info = $stmtLote->fetch(PDO::FETCH_ASSOC);
            
            if (!$info) {
                return ['exito' => false, 'mensaje' => 'Ensayo no encontrado.', 'alerta_regresion' => false];
            }

            $edadActual = (int)$info['edad_dias'];
            $idLote = (int)$info['id_lote'];

            $disenoPsi = 0.0;
            // Parsear diseño numérico (ej: "3000 PSI" -> 3000)
            if (preg_match('/(\d+)\s*(PSI|psi|lb)/i', $info['diseno_resistencia'] ?? '', $matches)) {
                $disenoPsi = (float)$matches[1];
            } else {
                $disenoPsi = 3000.0; // Default
            }

            // Calcular porcentaje alcanzado
            $porcentaje = $disenoPsi > 0 ? ($resistenciaPsi / $disenoPsi) * 100 : 0;

            // Verificar contra el parámetro estándar de norma
            $stmtParam = $this->db->prepare("SELECT ep.porcentaje_minimo_esperado 
                                             FROM cotizacion_detalles cd
                                             JOIN ensayos_parametros ep ON cd.id_producto = ep.id_producto
                                             WHERE cd.id = :id_det AND ep.edad_evaluada = :edad");
            $stmtParam->execute([
                'id_det' => $info['id_detalle_cotizacion'],
                'edad' => $edadActual
            ]);
            $pctMinimo = $stmtParam->fetchColumn();
            
            $cumpleNorma = 1;
            if ($pctMinimo !== false && $porcentaje < (float)$pctMinimo) {
                $cumpleNorma = 0; // Levanta alerta visual / No cumple
            }

            // ═══════════════════════════════════════════════════════════════
            // VALIDACIÓN DE REGRESIÓN DE RESISTENCIA (CYCSA-RT-FM-22 A)
            // La resistencia en mayor edad NO debe ser menor que en menor edad.
            // Si ocurre, se permite guardar pero se genera ALERTA para revisión.
            // ═══════════════════════════════════════════════════════════════
            $alertaRegresion = false;
            $mensajeRegresion = '';
            
            $stmtPrevios = $this->db->prepare(
                "SELECT edad_dias, resistencia_psi, identificador_especimen 
                 FROM ensayo_edades 
                 WHERE id_lote = :id_lote 
                   AND estado = 'Completado' 
                   AND edad_dias < :edad_actual 
                   AND resistencia_psi IS NOT NULL
                 ORDER BY edad_dias DESC"
            );
            $stmtPrevios->execute([
                'id_lote' => $idLote,
                'edad_actual' => $edadActual
            ]);
            $previos = $stmtPrevios->fetchAll(PDO::FETCH_ASSOC);
            
            foreach ($previos as $prev) {
                if ($resistenciaPsi < (float)$prev['resistencia_psi']) {
                    $alertaRegresion = true;
                    $mensajeRegresion = sprintf(
                        'ALERTA DE REGRESIÓN: El resultado a los %dd (%.0f PSI) es MENOR que el resultado a los %dd (%.0f PSI) del cilindro %s. Este resultado requiere revisión del supervisor.',
                        $edadActual,
                        $resistenciaPsi,
                        $prev['edad_dias'],
                        $prev['resistencia_psi'],
                        $prev['identificador_especimen']
                    );
                    break; // Solo alertar contra la edad inmediata inferior
                }
            }

            // Guardar el resultado (siempre se guarda, pero se marca si hay regresión)
            $sql = "UPDATE ensayo_edades 
                    SET carga_lbs = :carga_lbs,
                        area_in2 = :area_in2,
                        resistencia_psi = :resistencia_psi,
                        resistencia_kgcm2 = :resistencia_kgcm2,
                        porcentaje_diseno = :porcentaje_diseno,
                        cumple_norma = :cumple_norma,
                        fecha_ensaye_real = :fecha_real,
                        estado = 'Completado',
                        usuario_ensayador = :ensayador
                    WHERE id = :id";
            
            $stmt = $this->db->prepare($sql);
            $guardado = $stmt->execute([
                'carga_lbs' => $cargaLbs,
                'area_in2' => $areaIn2,
                'resistencia_psi' => $resistenciaPsi,
                'resistencia_kgcm2' => $resistenciaKg,
                'porcentaje_diseno' => $porcentaje,
                'cumple_norma' => $cumpleNorma,
                'fecha_real' => date('Y-m-d'),
                'ensayador' => $_SESSION['usuario_id'],
                'id' => $idEnsayo
            ]);

            if (!$guardado) {
                return ['exito' => false, 'mensaje' => 'Error al guardar el resultado de ruptura en la base de datos.', 'alerta_regresion' => false];
            }

            // Registrar regresión en bitácora si se detectó
            if ($alertaRegresion) {
                $idOsRegresion = $this->resolverIdOsDesdeEnsayo($idEnsayo, (int)($info['id_detalle_cotizacion'] ?? 0));
                registrarEventoOS('operaciones', 'alerta_regresion', $mensajeRegresion, $idOsRegresion, [
                    'entidad_tipo' => 'muestra',
                    'entidad_id' => $idEnsayo,
                    'id_referencia' => $idOsRegresion > 0 ? $idOsRegresion : null,
                    'datos' => ['id_ensayo' => $idEnsayo, 'id_lote' => $idLote],
                ]);
            }

            $mensaje = 'Resultado de ensaye cargado correctamente.';
            if ($alertaRegresion) {
                $mensaje .= ' ⚠️ ' . $mensajeRegresion;
            }

            return [
                'exito' => true, 
                'mensaje' => $mensaje, 
                'alerta_regresion' => $alertaRegresion,
                'resistencia_psi' => round($resistenciaPsi, 2),
                'resistencia_kgcm2' => round($resistenciaKg, 2),
                'porcentaje' => round($porcentaje, 2),
                'cumple_norma' => $cumpleNorma
            ];

        } catch (Exception $e) {
            error_log("Error al guardar ruptura LIMS: " . $e->getMessage());
            $esTesting = (getenv('APP_ENV') === 'testing' || ($_ENV['APP_ENV'] ?? '') === 'testing');
            $msg = $esTesting ? ('Error interno: ' . $e->getMessage()) : 'No fue posible registrar la ruptura de la muestra. Verifique los parámetros técnicos.';
            return ['exito' => false, 'mensaje' => $msg, 'alerta_regresion' => false];
        }
    }

    private function resolverIdOsDesdeEnsayo(int $idEnsayo, int $idDetalleCotizacion): int {
        try {
            $stmt = $this->db->prepare(
                "SELECT rm.id_os
                 FROM ensayo_edades ee
                 INNER JOIN lotes_muestras lm ON lm.id = ee.id_lote
                 INNER JOIN recepcion_muestras rm ON rm.id = lm.id_recepcion
                 WHERE ee.id = :id
                 LIMIT 1"
            );
            $stmt->execute(['id' => $idEnsayo]);
            $idOs = (int)$stmt->fetchColumn();
            if ($idOs > 0) {
                return $idOs;
            }
        } catch (\Throwable $e) {
            error_log('Bitácora regresión: no se resolvió la O/S por recepción: ' . $e->getMessage());
        }

        if ($idDetalleCotizacion > 0 && function_exists('bitacoraIdOsPorDetalleEnsayo')) {
            return bitacoraIdOsPorDetalleEnsayo($idDetalleCotizacion);
        }
        return 0;
    }

    /**
     * Obtiene el listado de informes de versión generados.
     */
    public function obtenerHistorialInformes(int $idLote): array {
        $sql = "SELECT ic.*, r.nombre AS revisor_nombre, a.nombre AS aprobador_nombre
                FROM informes_control ic
                LEFT JOIN usuarios r ON ic.revisado_por = r.id
                LEFT JOIN usuarios a ON ic.aprobado_por = a.id
                WHERE ic.id_lote = :id_lote
                ORDER BY ic.version DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id_lote' => $idLote]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Registra una nueva versión de informe en la base de datos y guarda el PDF físico.
     */
    public function registrarInforme(int $idLote, string $codigoInforme, int $version, string $codigoCompleto, string $tipoInforme, ?int $edadEvaluada, string $motivoReemplazo, string $rutaPdf, ?string $observacionesSupervisor = null, int $ocultarCumplimiento = 0): ?int {
        try {
            $sql = "INSERT INTO informes_control (id_lote, codigo_informe, version, codigo_completo, tipo_informe, edad_evaluada, estado_aprobacion, motivo_reemplazo, observaciones_supervisor, ocultar_columna_cumplimiento, ruta_archivo_pdf)
                    VALUES (:id_lote, :codigo_informe, :version, :codigo_completo, :tipo_informe, :edad_evaluada, 'Pendiente', :motivo_reemplazo, :obs, :ocultar, :ruta_pdf)";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                'id_lote' => $idLote,
                'codigo_informe' => $codigoInforme,
                'version' => $version,
                'codigo_completo' => $codigoCompleto,
                'tipo_informe' => $tipoInforme,
                'edad_evaluada' => $edadEvaluada,
                'motivo_reemplazo' => $motivoReemplazo,
                'obs' => $observacionesSupervisor,
                'ocultar' => $ocultarCumplimiento,
                'ruta_pdf' => $rutaPdf
            ]);
            return (int)$this->db->lastInsertId();
        } catch (Exception $e) {
            error_log("Error al registrar informe en DB: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Cambia el estado de aprobación de un informe (Coordinación / Aprobador).
     */
    public function cambiarEstadoInforme(int $idInforme, string $nuevoEstado, int $idUsuario): bool {
        try {
            $column = '';
            if ($nuevoEstado === 'Revisado') {
                $column = ', revisado_por = :id_user';
            } elseif ($nuevoEstado === 'Aprobado') {
                $column = ', aprobado_por = :id_user';
            }
            
            $sql = "UPDATE informes_control SET estado_aprobacion = :estado $column WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            $params = ['estado' => $nuevoEstado, 'id' => $idInforme];
            if ($column !== '') {
                $params['id_user'] = $idUsuario;
            }
            return $stmt->execute($params);
        } catch (Exception $e) {
            error_log("Error al cambiar estado del informe: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Actualiza el estado de la Orden de Servicio, motivo de observación y/o flag requiere_muestreo.
     */
    public function actualizarEstadoOS(int $idOS, string $estado, ?string $motivo = null, ?int $requiereMuestreo = null): bool {
        try {
            $sql = "UPDATE ordenes_servicio SET estado = :estado";
            $params = ['estado' => $estado, 'id' => $idOS];
            
            if ($motivo !== null) {
                $sql .= ", motivo_observacion = :motivo";
                $params['motivo'] = $motivo;
            }
            if ($requiereMuestreo !== null) {
                $sql .= ", requiere_muestreo = :requiere_muestreo";
                $params['requiere_muestreo'] = $requiereMuestreo;
            }
            
            $sql .= " WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute($params);
        } catch (Exception $e) {
            error_log("Error en actualizarEstadoOS: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Registra la programación de muestreo en campo.
     */
    public function programarMuestreo(int $idOS, string $fecha, string $hora, string $tecnico, string $vehiculo): bool {
        try {
            $sql = "UPDATE ordenes_servicio 
                    SET fecha_muestreo = :fecha,
                        hora_muestreo = :hora,
                        tecnico_muestreo = :tecnico,
                        vehiculo_muestreo = :vehiculo,
                        estado = 'Estado 3B: Ejecucion Muestreo'
                    WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([
                'fecha' => $fecha,
                'hora' => $hora,
                'tecnico' => $tecnico,
                'vehiculo' => $vehiculo,
                'id' => $idOS
            ]);
        } catch (Exception $e) {
            error_log("Error en programarMuestreo: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Registra la hoja de campo (CYCSA-RT-FM-07) y marca la fecha de inicio del retraso de horas personalizadas (ej. 24, 11, 12h...).
     */
    public function registrarHojaCampo(int $idOS, string $codigo, string $operador, string $notas, int $horasEspera = 24): bool {
        try {
            $sql = "UPDATE ordenes_servicio 
                    SET hoja_campo_codigo = :codigo,
                        hoja_campo_operador = :operador,
                        hoja_campo_notas = :notas,
                        horas_espera_requeridas = :horas,
                        fecha_registro_campo = NOW(),
                        estado = 'Estado 3C: Espera Muestreo'
                    WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([
                'codigo' => $codigo,
                'operador' => $operador,
                'notas' => $notas,
                'horas' => max(0, $horasEspera),
                'id' => $idOS
            ]);
        } catch (Exception $e) {
            error_log("Error en registrarHojaCampo: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Permite a la supervisión u operadores omitir/liberar inmediatamente el tiempo de espera.
     */
    public function omitirEsperaMuestreo(int $idOS): bool {
        try {
            $sql = "UPDATE ordenes_servicio SET horas_espera_requeridas = 0 WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute(['id' => $idOS]);
        } catch (Exception $e) {
            error_log("Error en omitirEsperaMuestreo: " . $e->getMessage());
            return false;
        }
    }

    public int $ultimoIdHoja = 0;

    /**
     * Limpia descripcion_ensayo si apunta accidentalmente a la línea comercial de Servicio Mensual.
     */
    private function sanitizarHojaSolicitudRow(array $row): array {
        if (!empty($row['descripcion_ensayo']) && function_exists('esLineaComercialServicioMensual') && esLineaComercialServicioMensual([
            'id_producto' => $row['det_id_producto'] ?? ($row['id_producto'] ?? null),
            'observaciones' => $row['det_observaciones'] ?? '',
            'descripcion_ensayo' => $row['descripcion_ensayo'],
        ])) {
            $row['descripcion_ensayo'] = '';
        }
        return $row;
    }

    /**
     * Obtiene todas las hojas de solicitud (CYCSA-RT-FM-13) asociadas a una O/S ordenadas cronológicamente.
     */
    public function obtenerHojasSolicitudPorOS(int $idOS): array {
        $sql = "SELECT hs.*, 
                       cd.descripcion_ensayo, cd.id_producto AS det_id_producto, cd.observaciones AS det_observaciones,
                       COALESCE(cd.codigo_servicio, p.codigo_servicio, '') AS codigo_servicio,
                       COALESCE(p.nombre_comercial, '') AS nombre_comercial
                FROM hojas_solicitud hs
                LEFT JOIN cotizacion_detalles cd ON hs.id_detalle_cotizacion = cd.id
                LEFT JOIN productos p ON (hs.id_producto = p.id OR cd.id_producto = p.id)
                WHERE hs.id_os = :id_os 
                ORDER BY hs.id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id_os' => $idOS]);
        return array_map([$this, 'sanitizarHojaSolicitudRow'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Obtiene una hoja de solicitud específica por su ID.
     */
    public function obtenerHojaSolicitudPorId(int $idHoja): ?array {
        $sql = "SELECT hs.*, 
                       cd.descripcion_ensayo, cd.id_producto AS det_id_producto, cd.observaciones AS det_observaciones,
                       COALESCE(cd.codigo_servicio, p.codigo_servicio, '') AS codigo_servicio,
                       COALESCE(p.nombre_comercial, '') AS nombre_comercial
                FROM hojas_solicitud hs
                LEFT JOIN cotizacion_detalles cd ON hs.id_detalle_cotizacion = cd.id
                LEFT JOIN productos p ON (hs.id_producto = p.id OR cd.id_producto = p.id)
                WHERE hs.id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id' => $idHoja]);
        $res = $stmt->fetch(PDO::FETCH_ASSOC);
        return $res ? $this->sanitizarHojaSolicitudRow($res) : null;
    }

    /**
     * Obtiene la hoja de solicitud (CYCSA-RT-FM-13) asociada a una O/S si existe.
     * Si se pasa $idHoja se busca esa en específico; de lo contrario retorna la más reciente.
     */
    public function obtenerHojaSolicitudPorOS(int $idOS, ?int $idHoja = null): ?array {
        $sqlBase = "SELECT hs.*, 
                           cd.descripcion_ensayo, cd.id_producto AS det_id_producto, cd.observaciones AS det_observaciones,
                           COALESCE(cd.codigo_servicio, p.codigo_servicio, '') AS codigo_servicio,
                           COALESCE(p.nombre_comercial, '') AS nombre_comercial
                    FROM hojas_solicitud hs
                    LEFT JOIN cotizacion_detalles cd ON hs.id_detalle_cotizacion = cd.id
                    LEFT JOIN productos p ON (hs.id_producto = p.id OR cd.id_producto = p.id)";
        if ($idHoja !== null && $idHoja > 0) {
            $stmt = $this->db->prepare("$sqlBase WHERE hs.id = :id AND hs.id_os = :id_os");
            $stmt->execute(['id' => $idHoja, 'id_os' => $idOS]);
            $res = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($res) {
                return $this->sanitizarHojaSolicitudRow($res);
            }
        }
        $stmt = $this->db->prepare("$sqlBase WHERE hs.id_os = :id_os ORDER BY hs.id DESC LIMIT 1");
        $stmt->execute(['id_os' => $idOS]);
        $res = $stmt->fetch(PDO::FETCH_ASSOC);
        return $res ? $this->sanitizarHojaSolicitudRow($res) : null;
    }

    /**
     * Guarda o actualiza los datos de la Hoja de Solicitud de Servicio (CYCSA-RT-FM-13).
     * Permite editar una hoja existente si se envía 'id_hoja' > 0, o crear una nueva para la O/S.
     */
    public function guardarHojaSolicitud(array $datos, ?int &$idGenerado = null): bool {
        try {
            $idOS = (int)$datos['id_os'];
            if ($idOS <= 0) {
                $this->ultimoError = 'ID de Orden de Servicio inválido.';
                error_log("Error en guardarHojaSolicitud: " . $this->ultimoError);
                return false;
            }

            // Validar existencia y estado de la O/S (Gate duro RT-FM-13)
            $stmtOS = $this->db->prepare("SELECT estado FROM ordenes_servicio WHERE id = :id");
            $stmtOS->execute(['id' => $idOS]);
            $estadoOS = $stmtOS->fetchColumn();

            if ($estadoOS === false || in_array($estadoOS, ['Finalizado', 'Archivado', 'Cerrado'], true)) {
                $this->ultimoError = 'La Orden de Servicio está cerrada o archivada y no admite modificaciones.';
                error_log("Error en guardarHojaSolicitud: " . $this->ultimoError);
                return false;
            }

            if (!esOrdenServicioAprobada((string)$estadoOS)) {
                $this->ultimoError = 'La Orden de Servicio debe estar en estado Aprobada para registrar o modificar Hojas de Solicitud (CYCSA-RT-FM-13).';
                error_log("Error en guardarHojaSolicitud: " . $this->ultimoError);
                return false;
            }
            $idHoja = (int)($datos['id_hoja'] ?? 0);
            $idDetalleCotizacion = !empty($datos['id_detalle_cotizacion']) ? (int)$datos['id_detalle_cotizacion'] : null;
            $idProducto = !empty($datos['id_producto']) ? (int)$datos['id_producto'] : null;
            $ensayoId = !empty($datos['ensayo_id']) ? (int)$datos['ensayo_id'] : null;

            if ($idDetalleCotizacion > 0 && ($idProducto === null || $ensayoId === null)) {
                $stmtDet = $this->db->prepare("SELECT id_producto FROM cotizacion_detalles WHERE id = :id");
                $stmtDet->execute(['id' => $idDetalleCotizacion]);
                $prodIdFromDet = $stmtDet->fetchColumn();
                if ($prodIdFromDet) {
                    if ($idProducto === null) $idProducto = (int)$prodIdFromDet;
                    if ($ensayoId === null) $ensayoId = (int)$prodIdFromDet;
                }
            }

            $fechaHoraLlegada = !empty($datos['fecha_hora_llegada_laboratorio']) ? $datos['fecha_hora_llegada_laboratorio'] : null;
            $codigoDoc = trim($datos['codigo_documento'] ?? 'CYCSA-RT-FM-13');
            $numeroRegistro = trim($datos['numero_registro'] ?? '');
            $nombreEmpresa = trim($datos['nombre_empresa_o_cliente'] ?? '');
            $razonSocial = trim($datos['razon_social'] ?? '');
            $direccionProj = trim($datos['direccion_proyecto'] ?? '');
            $telefono = trim($datos['telefono'] ?? '');
            $email = trim($datos['correo_electronico'] ?? '');
            $personaEntrega = trim($datos['nombre_persona_entrega_muestra'] ?? '');
            
            // Set of checkboxes or comma-separated string
            $naturalezaVal = $datos['naturaleza_muestra'] ?? null;
            if (is_array($naturalezaVal)) {
                $naturaleza = !empty($naturalezaVal) ? implode(',', $naturalezaVal) : null;
            } elseif (is_string($naturalezaVal)) {
                $naturaleza = trim($naturalezaVal) !== '' ? trim($naturalezaVal) : null;
            } else {
                $naturaleza = null;
            }
            
            $procedencia = trim($datos['procedencia_punto_muestreo'] ?? '');
            $personaToma = trim($datos['nombre_persona_toma_muestra'] ?? '');
            $fechaHoraToma = !empty($datos['fecha_hora_toma_muestra']) ? $datos['fecha_hora_toma_muestra'] : null;
            $condicionMuestreoDatos = trim($datos['condicion_muestreo_datos'] ?? 'Muestra tomada y entregada por el cliente');
            
            $muestrasJson = $datos['identificacion_muestras_json'] ?? '[]';
            
            // 3.1 MUESTRA DE CONCRETO, ADOQUINES, BLOQUES
            $reqResistenciaConcreto = (int)($datos['req_resistencia_concreto'] ?? 0);
            $reqResistenciaAdoquin = (int)($datos['req_resistencia_adoquin'] ?? 0);
            $reqResistenciaBloques = (int)($datos['req_resistencia_bloques'] ?? 0);
            $reqOtrosConcreto = trim($datos['req_otros_concreto'] ?? '');
            
            // 3.2 MUESTRAS DE SUELO
            $reqGranulometria = (int)($datos['req_granulometria'] ?? 0);
            $reqLimitesAtterberg = (int)($datos['req_limites_atterberg'] ?? 0);
            $reqHumedad = (int)($datos['req_humedad'] ?? 0);
            $reqResistenciaCorte = (int)($datos['req_resistencia_corte'] ?? 0);
            $reqClasificacionSucsHr = (int)($datos['req_clasificacion_sucs_hr'] ?? 0);
            $reqProctorSm = (int)($datos['req_proctor_sm'] ?? 0);
            $reqInfiltracion = (int)($datos['req_infiltracion'] ?? 0);
            $reqCbr = (int)($datos['req_cbr'] ?? 0);
            $reqDensidad = (int)($datos['req_densidad'] ?? 0);
            $reqOtrosSuelo = trim($datos['req_otros_suelo'] ?? '');
            
            // 3.3 OTROS MATERIALES
            $reqOtrosMateriales = (int)($datos['req_otros_materiales'] ?? 0);
            $descripcionOtrosAnalisis = trim($datos['descripcion_otros_analisis'] ?? '');
            
            // Campos Finales
            $analisisAdicionales = trim($datos['analisis_adicionales'] ?? '');
            $observaciones = trim($datos['observaciones'] ?? '');
            $nombreRecibeCycsa = trim($datos['nombre_recibe_cycsa'] ?? '');
            $firmaRecibeCycsa = (int)($datos['firma_recibe_cycsa'] ?? 0);
            $firmaCliente = (int)($datos['firma_cliente'] ?? 0);
            $incluirFirmaAdicional = !empty($datos['incluir_firma_adicional']) ? 1 : 0;
            $firmaAdicionalNombre = trim((string)($datos['firma_adicional_nombre'] ?? ''));
            $firmaAdicionalCargo = trim((string)($datos['firma_adicional_cargo'] ?? ''));
            $esAcreditadoHoja = null;
            if (array_key_exists('es_acreditado', $datos) && $datos['es_acreditado'] !== '' && $datos['es_acreditado'] !== null) {
                $esAcreditadoHoja = ((string)$datos['es_acreditado'] === '1' || $datos['es_acreditado'] === 1 || $datos['es_acreditado'] === true) ? 1 : 0;
            }
            $acreditacionProductosJson = null;
            $mapaAcredNorm = [];
            if (array_key_exists('acreditacion_productos_json', $datos) && is_string($datos['acreditacion_productos_json']) && trim($datos['acreditacion_productos_json']) !== '') {
                $decMapaAcred = json_decode($datos['acreditacion_productos_json'], true);
                if (is_array($decMapaAcred)) {
                    foreach ($decMapaAcred as $kDet => $vAcred) {
                        $idDetKey = (int)$kDet;
                        if ($idDetKey > 0) {
                            $mapaAcredNorm[(string)$idDetKey] = ((string)$vAcred === '1' || $vAcred === 1 || $vAcred === true) ? 1 : 0;
                        }
                    }
                }
            } elseif (isset($datos['acreditacion_producto']) && is_array($datos['acreditacion_producto'])) {
                foreach ($datos['acreditacion_producto'] as $kDet => $vAcred) {
                    $idDetKey = (int)$kDet;
                    if ($idDetKey > 0) {
                        $mapaAcredNorm[(string)$idDetKey] = ((string)$vAcred === '1' || $vAcred === 1 || $vAcred === true) ? 1 : 0;
                    }
                }
            }
            if (!empty($mapaAcredNorm)) {
                $acreditacionProductosJson = json_encode($mapaAcredNorm, JSON_UNESCAPED_UNICODE);
                if ($esAcreditadoHoja === null) {
                    $esAcreditadoHoja = in_array(1, $mapaAcredNorm, true) ? 1 : 0;
                }
            }
            $tieneColsFirmaAdicional = false;
            $tieneColEsAcreditado = false;
            $tieneColAcredProductos = false;
            try {
                $chkFirmaCol = $this->db->query("SHOW COLUMNS FROM hojas_solicitud LIKE 'incluir_firma_adicional'");
                $tieneColsFirmaAdicional = (bool)($chkFirmaCol && $chkFirmaCol->fetch(\PDO::FETCH_ASSOC));
                $chkAcredCol = $this->db->query("SHOW COLUMNS FROM hojas_solicitud LIKE 'es_acreditado'");
                $tieneColEsAcreditado = (bool)($chkAcredCol && $chkAcredCol->fetch(\PDO::FETCH_ASSOC));
                $chkAcredProdCol = $this->db->query("SHOW COLUMNS FROM hojas_solicitud LIKE 'acreditacion_productos_json'");
                $tieneColAcredProductos = (bool)($chkAcredProdCol && $chkAcredProdCol->fetch(\PDO::FETCH_ASSOC));
            } catch (\Throwable $e) {
                $tieneColsFirmaAdicional = false;
                $tieneColEsAcreditado = false;
                $tieneColAcredProductos = false;
            }

            // Verificar si es edición de una hoja existente o creación de nueva hoja
            $existing = null;
            if ($idHoja > 0) {
                $existing = $this->obtenerHojaSolicitudPorId($idHoja);
                if ($existing && $idDetalleCotizacion === null) {
                    $idDetalleCotizacion = !empty($existing['id_detalle_cotizacion']) ? (int)$existing['id_detalle_cotizacion'] : null;
                    $idProducto = $idProducto ?? (!empty($existing['id_producto']) ? (int)$existing['id_producto'] : null);
                    $ensayoId = $ensayoId ?? (!empty($existing['ensayo_id']) ? (int)$existing['ensayo_id'] : null);
                }
            }
            
            $lockAcquired = false;
            // Adquirir candado para operaciones atómicas de hojas de solicitud
            $this->db->prepare("SELECT GET_LOCK('lock_hojas_solicitud', 10)")->execute();
            $lockAcquired = true;

            // Blindaje de Idempotencia y Anti-duplicados:
            // Si es un alta ($idHoja <= 0) pero ya existe una hoja registrada para esta O/S y producto ($idDetalleCotizacion > 0),
            // adoptamos la hoja existente como objetivo de actualización para evitar crear una segunda fila duplicada.
            if ($idHoja <= 0 && $idDetalleCotizacion > 0) {
                $stmtCheckDupe = $this->db->prepare("SELECT * FROM hojas_solicitud WHERE id_os = :id_os AND id_detalle_cotizacion = :id_det LIMIT 1");
                $stmtCheckDupe->execute(['id_os' => $idOS, 'id_det' => $idDetalleCotizacion]);
                $hojaPrevia = $stmtCheckDupe->fetch(\PDO::FETCH_ASSOC);
                if ($hojaPrevia) {
                    $existing = $hojaPrevia;
                    $idHoja = (int)$hojaPrevia['id'];
                    if (empty($numeroRegistro) && !empty($hojaPrevia['numero_registro'])) {
                        $numeroRegistro = $hojaPrevia['numero_registro'];
                    }
                }
            }

            // Correlativo global único de número de registro RT-FM-13 (01, 02, 03, ... infinito)
            if ($existing) {
                if (empty($numeroRegistro) && !empty($existing['numero_registro'])) {
                    $numeroRegistro = $existing['numero_registro'];
                }
            } else {
                $esFormatoHeredado = ($numeroRegistro !== '' && (
                    preg_match('/^\d+-\d+$/', $numeroRegistro) ||
                    preg_match('/^0{2,}\d{3,}$/', $numeroRegistro)
                ));
                $colisiona = false;
                if ($numeroRegistro !== '' && !$esFormatoHeredado) {
                    $stmtCol = $this->db->prepare("SELECT id FROM hojas_solicitud WHERE numero_registro = :num LIMIT 1");
                    $stmtCol->execute(['num' => $numeroRegistro]);
                    $colisiona = (bool)$stmtCol->fetchColumn();
                }
                if (empty($numeroRegistro) || $esFormatoHeredado || $colisiona) {
                    $numeroRegistro = $this->obtenerSiguienteNumeroRegistroGlobal();
                }
            }
            
            $anioActual = (int)date('Y');
            $anioShort = date('y');
            
            // Determinar si la O/S envía técnicos a campo (MC) o la trae el cliente a sede (MS)
            $stmtOsReq = $this->db->prepare("SELECT requiere_muestreo, tecnico_muestreo FROM ordenes_servicio WHERE id = :id_os");
            $stmtOsReq->execute(['id_os' => $idOS]);
            $osData = $stmtOsReq->fetch(\PDO::FETCH_ASSOC);
            $prefijoMuestraOficial = determinarPrefijoMuestraOS($osData ?: []);

            $muestras = json_decode($muestrasJson, true) ?: [];

            // Detectar si el formulario o las muestras entrantes traen un prefijo formal (MC o MS)
            $prefijoExplicit = strtoupper(trim((string)($datos['prefijo_seleccionado'] ?? '')));
            $prefijoParaAsignar = in_array($prefijoExplicit, ['MC', 'MS'], true) ? $prefijoExplicit : $prefijoMuestraOficial;
            foreach ($muestras as $m) {
                $nom = trim($m['nombre_muestra'] ?? ($m['codigo_muestra'] ?? ''));
                if (preg_match('/^(MC|MS)-/i', $nom, $pMat)) {
                    $prefijoParaAsignar = strtoupper($pMat[1]);
                    break;
                }
            }

            $siguienteConsecutivo = $this->obtenerSiguienteConsecutivoMuestra($anioActual, $prefijoParaAsignar);
            $numerosUsados = $this->obtenerNumerosMuestrasUsados($anioActual, $prefijoParaAsignar);

            // Si es edición de una hoja existente, excluir de los números usados los de ESTA misma hoja
            // EXCEPTO los códigos que ya fueron anulados (esos permanecen bloqueados de por vida).
            $numerosAnuladosBloqueados = $this->obtenerNumerosMuestrasAnulados($anioActual, $prefijoParaAsignar);
            if ($existing) {
                $muestrasPreviasThisHoja = json_decode($existing['muestras_json'] ?? '[]', true) ?: [];
                $numsThisHoja = [];
                foreach ($muestrasPreviasThisHoja as $mph) {
                    $nomPrev = trim($mph['nombre_muestra'] ?? ($mph['codigo_muestra'] ?? ''));
                    if (str_ends_with(strtoupper($nomPrev), '-CR')) {
                        continue;
                    }
                    if (preg_match('/^' . preg_quote($prefijoParaAsignar, '/') . '-(\d+)-(?:' . $anioActual . '|' . $anioShort . ')$/i', $nomPrev, $matOld)) {
                        $numOld = (int)$matOld[1];
                        if (!in_array($numOld, $numerosAnuladosBloqueados, true)) {
                            $numsThisHoja[$numOld] = true;
                        }
                    }
                }
                $numerosUsados = array_values(array_unique(array_merge(
                    array_diff($numerosUsados, array_keys($numsThisHoja)),
                    $numerosAnuladosBloqueados
                )));
            }

            // Separar validación de muestras normales vs réplicas internas (-CR) para que las réplicas nunca consuman un correlativo nuevo
            $esFilaReplicaRT = static function (array $mItem): bool {
                $nomCheck = trim((string)($mItem['nombre_muestra'] ?? ($mItem['codigo_muestra'] ?? '')));
                return !empty($mItem['es_replica']) || str_ends_with(strtoupper($nomCheck), '-CR');
            };

            $requiereReasignacion = false;
            $numerosEnLote = [];
            $codigosNormalesLote = [];
            foreach ($muestras as $m) {
                if (!is_array($m)) {
                    continue;
                }
                $nombre = trim((string)($m['nombre_muestra'] ?? ($m['codigo_muestra'] ?? '')));
                if ($esFilaReplicaRT($m)) {
                    continue;
                }
                if (empty($nombre) || preg_match('/^(muestra|m-|mc-0*1?$|ms-0*1?$|cilindro)/i', $nombre)) {
                    $requiereReasignacion = true;
                    break;
                }
                if (preg_match('/^' . preg_quote($prefijoParaAsignar, '/') . '-(\d+)-(?:' . $anioActual . '|' . $anioShort . ')$/i', $nombre, $mat)) {
                    $num = (int)$mat[1];
                    if (in_array($num, $numerosUsados, true) || in_array($num, $numerosEnLote, true)) {
                        $requiereReasignacion = true;
                        break;
                    }
                    $numerosEnLote[] = $num;
                    $codigosNormalesLote[strtoupper($nombre)] = strtoupper($nombre);
                } else {
                    $requiereReasignacion = true;
                    break;
                }
            }

            $mapaRenumeracion = [];
            if ($requiereReasignacion || empty($muestras)) {
                $siguienteDisponible = $siguienteConsecutivo;
                foreach ($muestras as &$m) {
                    if (!is_array($m) || $esFilaReplicaRT($m)) {
                        continue;
                    }
                    $nomAnterior = strtoupper(trim((string)($m['nombre_muestra'] ?? ($m['codigo_muestra'] ?? ''))));
                    while (in_array($siguienteDisponible, $numerosUsados, true)) {
                        $siguienteDisponible++;
                    }
                    $nuevoCodigo = sprintf("{$prefijoParaAsignar}-%04d-%02d", $siguienteDisponible, $anioShort);
                    $m['nombre_muestra'] = $nuevoCodigo;
                    if ($nomAnterior !== '') {
                        $mapaRenumeracion[$nomAnterior] = $nuevoCodigo;
                    }
                    $codigosNormalesLote[strtoupper($nuevoCodigo)] = $nuevoCodigo;
                    $numerosUsados[] = $siguienteDisponible;
                    $siguienteDisponible++;
                }
                unset($m);
            }

            // Normalizar y vincular réplicas (-CR) a su muestra origen real (sin duplicados y sin consumir correlativo)
            $muestrasNormalizadasFinal = [];
            $replicasYaIncluidas = [];
            $codigosNormalesCanon = [];
            foreach ($muestras as $mNorm) {
                if (!is_array($mNorm) || $esFilaReplicaRT($mNorm)) {
                    continue;
                }
                $cNorm = strtoupper(trim((string)($mNorm['nombre_muestra'] ?? ($mNorm['codigo_muestra'] ?? ''))));
                if ($cNorm !== '') {
                    $codigosNormalesCanon[$cNorm] = $cNorm;
                }
            }
            foreach ($muestras as $mItem) {
                if (!is_array($mItem)) {
                    continue;
                }
                if (!$esFilaReplicaRT($mItem)) {
                    $mItem['es_replica'] = 0;
                    unset($mItem['muestra_origen']);
                    $muestrasNormalizadasFinal[] = $mItem;
                    continue;
                }
                $nomRepRaw = trim((string)($mItem['nombre_muestra'] ?? ($mItem['codigo_muestra'] ?? '')));
                $origRaw = trim((string)($mItem['muestra_origen'] ?? preg_replace('/-CR$/i', '', $nomRepRaw)));
                $origUpper = strtoupper($origRaw);
                if (isset($mapaRenumeracion[$origUpper])) {
                    $origCanon = $mapaRenumeracion[$origUpper];
                } elseif (isset($codigosNormalesCanon[$origUpper])) {
                    $origCanon = $codigosNormalesCanon[$origUpper];
                } else {
                    // Fallback: asignar a la primera muestra normal del lote que aún no tenga réplica
                    $origCanon = '';
                    foreach ($codigosNormalesCanon as $cand) {
                        if (!isset($replicasYaIncluidas[$cand])) {
                            $origCanon = $cand;
                            break;
                        }
                    }
                }
                if ($origCanon === '' || isset($replicasYaIncluidas[$origCanon])) {
                    continue;
                }
                $replicasYaIncluidas[$origCanon] = true;
                $mItem['nombre_muestra'] = $origCanon . '-CR';
                $mItem['es_replica'] = 1;
                $mItem['muestra_origen'] = $origCanon;
                $muestrasNormalizadasFinal[] = $mItem;
            }
            $muestras = $muestrasNormalizadasFinal;
            $muestrasJson = json_encode($muestras);

            if ($existing) {
                $sql = "UPDATE hojas_solicitud SET 
                            id_detalle_cotizacion = :id_det_cot,
                            id_producto = :id_prod,
                            ensayo_id = :ensayo_id,
                            fecha_hora_llegada_laboratorio = :f_llegada,
                            codigo_documento = :cod_doc,
                            numero_registro = :num_reg,
                            nombre_empresa_o_cliente = :n_empresa,
                            razon_social = :razon_social,
                            direccion_proyecto = :dir,
                            telefono = :tel,
                            correo_electronico = :email,
                            nombre_persona_entrega_muestra = :p_entrega,
                            naturaleza_muestra = :naturaleza,
                            procedencia_punto_muestreo = :proc,
                            nombre_persona_toma_muestra = :p_toma,
                            fecha_hora_toma_muestra = :f_toma,
                            condicion_muestreo_datos = :cond_m,
                            muestras_json = :m_json,
                            req_resistencia_concreto = :rc_con,
                            req_resistencia_adoquin = :rc_ado,
                            req_resistencia_bloques = :rc_blo,
                            req_otros_concreto = :rc_ot,
                            req_granulometria = :rg,
                            req_limites_atterberg = :rl,
                            req_humedad = :rh,
                            req_resistencia_corte = :rs,
                            req_clasificacion_sucs_hr = :rc_sucs,
                            req_proctor_sm = :rp,
                            req_infiltracion = :ri,
                            req_cbr = :rcbr,
                            req_densidad = :rd,
                            req_otros_suelo = :rs_ot,
                            req_otros_materiales = :ro_mat,
                            descripcion_otros_analisis = :ro_desc,
                            analisis_adicionales = :anal_ad,
                            observaciones = :obs,
                            nombre_recibe_cycsa = :n_recibe,
                            firma_recibe_cycsa = :f_recibe,
                            firma_cliente = :f_cliente"
                            . ($tieneColsFirmaAdicional ? ",
                            incluir_firma_adicional = :inc_firma_ad,
                            firma_adicional_nombre = :f_ad_nom,
                            firma_adicional_cargo = :f_ad_cargo" : "")
                            . ($tieneColEsAcreditado ? ",
                            es_acreditado = :es_acreditado_hs" : "")
                            . ($tieneColAcredProductos ? ",
                            acreditacion_productos_json = :acred_prod_json_hs" : "") . "
                        WHERE id = :id_hoja";
            } else {
                $sql = "INSERT INTO hojas_solicitud (
                            id_os, id_detalle_cotizacion, id_producto, ensayo_id, fecha_hora_llegada_laboratorio, codigo_documento, numero_registro, nombre_empresa_o_cliente, razon_social, direccion_proyecto, telefono, correo_electronico, nombre_persona_entrega_muestra,
                            naturaleza_muestra, procedencia_punto_muestreo, nombre_persona_toma_muestra, fecha_hora_toma_muestra, condicion_muestreo_datos, muestras_json,
                            req_resistencia_concreto, req_resistencia_adoquin, req_resistencia_bloques, req_otros_concreto,
                            req_granulometria, req_limites_atterberg, req_humedad, req_resistencia_corte, req_clasificacion_sucs_hr, req_proctor_sm, req_infiltracion, req_cbr, req_densidad, req_otros_suelo,
                            req_otros_materiales, descripcion_otros_analisis,
                            analisis_adicionales, observaciones, nombre_recibe_cycsa, firma_recibe_cycsa, firma_cliente"
                            . ($tieneColsFirmaAdicional ? ", incluir_firma_adicional, firma_adicional_nombre, firma_adicional_cargo" : "")
                            . ($tieneColEsAcreditado ? ", es_acreditado" : "")
                            . ($tieneColAcredProductos ? ", acreditacion_productos_json" : "") . "
                        ) VALUES (
                            :id_os, :id_det_cot, :id_prod, :ensayo_id, :f_llegada, :cod_doc, :num_reg, :n_empresa, :razon_social, :dir, :tel, :email, :p_entrega,
                            :naturaleza, :proc, :p_toma, :f_toma, :cond_m, :m_json,
                            :rc_con, :rc_ado, :rc_blo, :rc_ot,
                            :rg, :rl, :rh, :rs, :rc_sucs, :rp, :ri, :rcbr, :rd, :rs_ot,
                            :ro_mat, :ro_desc,
                            :anal_ad, :obs, :n_recibe, :f_recibe, :f_cliente"
                            . ($tieneColsFirmaAdicional ? ", :inc_firma_ad, :f_ad_nom, :f_ad_cargo" : "")
                            . ($tieneColEsAcreditado ? ", :es_acreditado_hs" : "")
                            . ($tieneColAcredProductos ? ", :acred_prod_json_hs" : "") . "
                        )";
            }
            
            $params = [
                'id_det_cot' => $idDetalleCotizacion,
                'id_prod' => $idProducto,
                'ensayo_id' => $ensayoId,
                'f_llegada' => $fechaHoraLlegada,
                'cod_doc' => $codigoDoc,
                'num_reg' => $numeroRegistro,
                'n_empresa' => $nombreEmpresa,
                'razon_social' => $razonSocial,
                'dir' => $direccionProj,
                'tel' => $telefono,
                'email' => $email,
                'p_entrega' => $personaEntrega,
                'naturaleza' => $naturaleza,
                'proc' => $procedencia,
                'p_toma' => $personaToma,
                'f_toma' => $fechaHoraToma,
                'cond_m' => $condicionMuestreoDatos,
                'm_json' => $muestrasJson,
                'rc_con' => $reqResistenciaConcreto,
                'rc_ado' => $reqResistenciaAdoquin,
                'rc_blo' => $reqResistenciaBloques,
                'rc_ot' => $reqOtrosConcreto,
                'rg' => $reqGranulometria,
                'rl' => $reqLimitesAtterberg,
                'rh' => $reqHumedad,
                'rs' => $reqResistenciaCorte,
                'rc_sucs' => $reqClasificacionSucsHr,
                'rp' => $reqProctorSm,
                'ri' => $reqInfiltracion,
                'rcbr' => $reqCbr,
                'rd' => $reqDensidad,
                'rs_ot' => $reqOtrosSuelo,
                'ro_mat' => $reqOtrosMateriales,
                'ro_desc' => $descripcionOtrosAnalisis,
                'anal_ad' => $analisisAdicionales,
                'obs' => $observaciones,
                'n_recibe' => $nombreRecibeCycsa,
                'f_recibe' => $firmaRecibeCycsa,
                'f_cliente' => $firmaCliente
            ];
            if ($tieneColsFirmaAdicional) {
                $params['inc_firma_ad'] = $incluirFirmaAdicional;
                $params['f_ad_nom'] = $firmaAdicionalNombre !== '' ? $firmaAdicionalNombre : null;
                $params['f_ad_cargo'] = $firmaAdicionalCargo !== '' ? $firmaAdicionalCargo : null;
            }
            if ($tieneColEsAcreditado) {
                if ($esAcreditadoHoja === null && $existing && array_key_exists('es_acreditado', $existing) && $existing['es_acreditado'] !== null) {
                    $params['es_acreditado_hs'] = (int)$existing['es_acreditado'];
                } else {
                    $params['es_acreditado_hs'] = $esAcreditadoHoja;
                }
            }
            if ($tieneColAcredProductos) {
                if ($acreditacionProductosJson === null && $existing && array_key_exists('acreditacion_productos_json', $existing)) {
                    $params['acred_prod_json_hs'] = $existing['acreditacion_productos_json'];
                } else {
                    $params['acred_prod_json_hs'] = $acreditacionProductosJson;
                }
            }

            if ($existing) {
                $params['id_hoja'] = $existing['id'];
                $this->ultimoIdHoja = (int)$existing['id'];
            } else {
                $params['id_os'] = $idOS;
            }
            
            $stmt = $this->db->prepare($sql);
            try {
                $stmt->execute($params);
            } catch (\PDOException $pdoEx) {
                // Manejo resiliente de colisión por clave UNIQUE uq_hs_os_detalle
                $msgEx = $pdoEx->getMessage();
                if ($pdoEx->getCode() == 23000 || str_contains($msgEx, '1062') || str_contains($msgEx, 'uq_hs_os_detalle')) {
                    if ($idDetalleCotizacion > 0) {
                        $stmtFind = $this->db->prepare("SELECT id FROM hojas_solicitud WHERE id_os = :id_os AND id_detalle_cotizacion = :id_det LIMIT 1");
                        $stmtFind->execute(['id_os' => $idOS, 'id_det' => $idDetalleCotizacion]);
                        $idExistente = (int)$stmtFind->fetchColumn();
                        if ($idExistente > 0) {
                            $this->ultimoIdHoja = $idExistente;
                            if ($idGenerado !== null) {
                                $idGenerado = $idExistente;
                            }
                            if ($lockAcquired) {
                                try { $this->db->prepare("SELECT RELEASE_LOCK('lock_hojas_solicitud')")->execute(); } catch (\Throwable $th) {}
                            }
                            return true;
                        }
                    }
                }
                throw $pdoEx;
            }

            if (!$existing) {
                $this->ultimoIdHoja = (int)$this->db->lastInsertId();
            }
            if ($idGenerado !== null) {
                $idGenerado = $this->ultimoIdHoja;
            }

            // Sincronizar el correlativo más alto asignado en secuencias_muestras para blindaje global
            $muestrasFinales = json_decode($muestrasJson, true) ?: [];
            $maxMC = 0;
            $maxMS = 0;
            $anioActualSeq = (int)date('Y');
            $anioShortSeq = date('y');
            foreach ($muestrasFinales as $mf) {
                $nomM = trim($mf['nombre_muestra'] ?? ($mf['codigo_muestra'] ?? ''));
                if (preg_match('/^MC-(\d+)-(?:' . $anioActualSeq . '|' . $anioShortSeq . ')$/i', $nomM, $mMat)) {
                    $num = (int)$mMat[1];
                    if ($num > $maxMC) $maxMC = $num;
                }
                if (preg_match('/^MS-(\d+)-(?:' . $anioActualSeq . '|' . $anioShortSeq . ')$/i', $nomM, $mMat)) {
                    $num = (int)$mMat[1];
                    if ($num > $maxMS) $maxMS = $num;
                }
            }
            if ($maxMC > 0) {
                $stmtSecUpsert = $this->db->prepare("INSERT INTO secuencias_muestras (anio, tipo_muestra, ultimo_correlativo) VALUES (:anio, 'Campo', :corr) ON DUPLICATE KEY UPDATE ultimo_correlativo = GREATEST(ultimo_correlativo, :corr2)");
                $stmtSecUpsert->execute(['anio' => $anioActualSeq, 'corr' => $maxMC, 'corr2' => $maxMC]);
            }
            if ($maxMS > 0) {
                $stmtSecUpsert = $this->db->prepare("INSERT INTO secuencias_muestras (anio, tipo_muestra, ultimo_correlativo) VALUES (:anio, 'Laboratorio', :corr) ON DUPLICATE KEY UPDATE ultimo_correlativo = GREATEST(ultimo_correlativo, :corr2)");
                $stmtSecUpsert->execute(['anio' => $anioActualSeq, 'corr' => $maxMS, 'corr2' => $maxMS]);
            }

            // Sincronizar requiere_muestreo, fecha, hora y técnico de muestreo en ordenes_servicio
            $esMuestreoCampo = ($prefijoParaAsignar === 'MC' || $maxMC > 0);
            $reqMuestreoFinal = $esMuestreoCampo ? 1 : 0;
            
            $sqlSync = "UPDATE ordenes_servicio SET requiere_muestreo = :req";
            $paramsSync = ['req' => $reqMuestreoFinal, 'id_os' => $idOS];

            if (!empty($fechaHoraToma)) {
                $ts = strtotime($fechaHoraToma);
                if ($ts) {
                    $sqlSync .= ", fecha_muestreo = :fm, hora_muestreo = :hm";
                    $paramsSync['fm'] = date('Y-m-d', $ts);
                    $paramsSync['hm'] = date('H:i:s', $ts);
                }
            }

            if ($esMuestreoCampo) {
                if (!empty($personaToma)) {
                    $pTomaLower = mb_strtolower(trim($personaToma));
                    if (!str_contains($pTomaLower, 'cliente') && !str_contains($pTomaLower, 'entregada')) {
                        $sqlSync .= ", tecnico_muestreo = :tm";
                        $paramsSync['tm'] = $personaToma;
                    }
                }
            } else {
                $sqlSync .= ", tecnico_muestreo = NULL";
            }

            $sqlSync .= " WHERE id = :id_os";
            $stmtSync = $this->db->prepare($sqlSync);
            $stmtSync->execute($paramsSync);

            if ($lockAcquired) {
                $this->db->prepare("SELECT RELEASE_LOCK('lock_hojas_solicitud')")->execute();
            }
            return true;
        } catch (Exception $e) {
            if (isset($lockAcquired) && $lockAcquired) {
                try {
                    $this->db->prepare("SELECT RELEASE_LOCK('lock_hojas_solicitud')")->execute();
                } catch (Exception $lex) {}
            }
            error_log("Error en guardarHojaSolicitud: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Obtiene el siguiente número correlativo para la hoja de solicitud CYCSA-RT-FM-13 de una cotización.
     */
    /**
     * Calcula el siguiente consecutivo global único para hojas RT-FM-13 en formato 01, 02, 03... hasta infinito.
     */
    public function obtenerSiguienteNumeroRegistroGlobal(): string {
        $rows = $this->db->query("SELECT numero_registro FROM hojas_solicitud WHERE numero_registro IS NOT NULL AND numero_registro <> ''")
                         ->fetchAll(PDO::FETCH_COLUMN);

        $maxVal = 0;
        $usados = [];
        foreach ($rows as $raw) {
            $val = trim((string)$raw);
            if ($val === '') {
                continue;
            }
            $usados[$val] = true;
            if (preg_match('/^\d+$/', $val)) {
                $intVal = (int)$val;
                // Evitar que números manuales largos de prueba (ej. 99887) disparen el consecutivo real si hay pocos registros
                if ($intVal <= 50000 && $intVal > $maxVal) {
                    $maxVal = $intVal;
                }
            }
        }

        $siguiente = max(1, $maxVal + 1);
        $candidato = str_pad((string)$siguiente, 2, '0', STR_PAD_LEFT);
        while (isset($usados[$candidato])) {
            $siguiente++;
            $candidato = str_pad((string)$siguiente, 2, '0', STR_PAD_LEFT);
        }

        return $candidato;
    }

    public function obtenerSiguienteNumeroHojaSolicitud(int $idCotizacion): int {
        $sql = "SELECT COUNT(*) FROM hojas_solicitud hs
                JOIN ordenes_servicio os ON hs.id_os = os.id
                WHERE os.id_cotizacion = :id_cot";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id_cot' => $idCotizacion]);
        return (int)$stmt->fetchColumn() + 1;
    }

    public function obtenerTecnicosActivos(): array {
        if (class_exists(\Cycsa\Modulos\HojasCampo\Modelos\HojasCampoModelo::class)) {
            return \Cycsa\Modulos\HojasCampo\Modelos\HojasCampoModelo::sincronizarTecnicosRealesDesdeUsuarios($this->db);
        }
        return $this->db->query("SELECT * FROM tecnicos WHERE activo = 1 AND nombre NOT LIKE '%(Demo)%' ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerVehiculosActivos(): array {
        return $this->db->query("SELECT * FROM vehiculos WHERE activo = 1 ORDER BY placa ASC")->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Obtiene el siguiente número disponible consecutivo para las muestras en un año determinado y prefijo ('MC' o 'MS').
     * Garantiza que los números de muestra sean independientes y secuenciales entre Campo (MC) y Laboratorio (MS).
     */
    public function obtenerSiguienteConsecutivoMuestra(int $anio, ?string $prefijo = null, int $idOSActual = 0): int {
        $prefijo = strtoupper(trim($prefijo ?? ''));
        if ($prefijo !== 'MC' && $prefijo !== 'MS') {
            $prefijo = 'MC';
        }
        $tipoMuestra = ($prefijo === 'MS') ? 'Laboratorio' : 'Campo';
        $anio2Digitos = substr((string)$anio, -2);
        $regex = '/^' . preg_quote($prefijo, '/') . '-(\d+)-(?:' . $anio . '|' . $anio2Digitos . ')(?:-.*)?$/i';

        // 1. Consultar el máximo correlativo registrado en secuencias_muestras para este tipo
        $stmtSec = $this->db->prepare("SELECT MAX(ultimo_correlativo) FROM secuencias_muestras WHERE anio = :anio AND tipo_muestra = :tipo");
        $stmtSec->execute(['anio' => $anio, 'tipo' => $tipoMuestra]);
        $corrSec = (int)$stmtSec->fetchColumn();

        // 2. Consultar en recepcion_muestras (tanto correlativo_anual como regex en codigo_muestra y codigo_campo)
        $stmtRec = $this->db->prepare("SELECT MAX(correlativo_anual) FROM recepcion_muestras WHERE anio = :anio AND tipo_muestra = :tipo");
        $stmtRec->execute(['anio' => $anio, 'tipo' => $tipoMuestra]);
        $corrRec = (int)$stmtRec->fetchColumn();

        $maxRecCodigos = 0;
        $stmtRecCod = $this->db->prepare("SELECT codigo_muestra, codigo_campo FROM recepcion_muestras WHERE anio = :anio");
        $stmtRecCod->execute(['anio' => $anio]);
        while ($rc = $stmtRecCod->fetch(PDO::FETCH_ASSOC)) {
            if (preg_match($regex, trim($rc['codigo_muestra'] ?? ''), $m)) {
                $num = (int)$m[1];
                if ($num > $maxRecCodigos) $maxRecCodigos = $num;
            }
            if (preg_match($regex, trim($rc['codigo_campo'] ?? ''), $m)) {
                $num = (int)$m[1];
                if ($num > $maxRecCodigos) $maxRecCodigos = $num;
            }
        }

        // 3. Consultar en hojas_solicitud todos los códigos declarados en ese año con este prefijo
        $maxHojas = 0;
        $stmtHojas = $this->db->prepare("SELECT muestras_json FROM hojas_solicitud WHERE YEAR(fecha_creacion) = :anio OR fecha_creacion IS NULL");
        $stmtHojas->execute(['anio' => $anio]);
        while ($row = $stmtHojas->fetchColumn()) {
            $arr = json_decode($row, true);
            if (is_array($arr)) {
                foreach ($arr as $item) {
                    $candidato = trim($item['nombre_muestra'] ?? ($item['codigo_muestra'] ?? ($item['identificacion'] ?? '')));
                    if (preg_match($regex, $candidato, $matches)) {
                        $num = (int)$matches[1];
                        if ($num > $maxHojas) {
                            $maxHojas = $num;
                        }
                    }
                }
            }
        }

        // 4. Consultar en hojas_solicitud_detalles
        $maxDetalles = 0;
        $stmtDet = $this->db->prepare("SELECT codigo_muestra FROM hojas_solicitud_detalles WHERE codigo_muestra LIKE :pat");
        $stmtDet->execute(['pat' => "{$prefijo}-%"]);
        while ($codDet = $stmtDet->fetchColumn()) {
            if (preg_match($regex, trim($codDet), $m)) {
                $num = (int)$m[1];
                if ($num > $maxDetalles) $maxDetalles = $num;
            }
        }

        // 5. Consultar en especimenes
        $maxEspecimenes = 0;
        $stmtEsp = $this->db->prepare("SELECT codigo_lab FROM especimenes WHERE codigo_lab LIKE :pat");
        $stmtEsp->execute(['pat' => "{$prefijo}-%"]);
        while ($codEsp = $stmtEsp->fetchColumn()) {
            if (preg_match($regex, trim($codEsp), $m)) {
                $num = (int)$m[1];
                if ($num > $maxEspecimenes) $maxEspecimenes = $num;
            }
        }

        // 5b. Consultar en muestras_anuladas (bloqueo definitivo: un código anulado jamás se vuelve a asignar)
        $maxAnuladas = 0;
        $numsAnuladas = $this->obtenerNumerosMuestrasAnulados($anio, $prefijo);
        if (!empty($numsAnuladas)) {
            $maxAnuladas = (int)max($numsAnuladas);
        }

        $max = max($corrSec, $corrRec, $maxRecCodigos, $maxHojas, $maxDetalles, $maxEspecimenes, $maxAnuladas);
        $siguiente = $max + 1;

        // 6. Si se solicita para una Orden de Servicio específica ($idOSActual > 0),
        // reservar correlativos para órdenes previas activas en el año que aún no han guardado su RT-FM-13
        if ($idOSActual > 0) {
            $stmtPrevias = $this->db->prepare("
                SELECT os.id, os.requiere_muestreo, os.tecnico_muestreo, cd.cantidad, cd.codigo_servicio, cd.descripcion_ensayo
                FROM ordenes_servicio os
                LEFT JOIN cotizaciones c ON c.id = os.id_cotizacion
                LEFT JOIN cotizacion_detalles cd ON cd.id_cotizacion = c.id
                WHERE os.id < :id_os 
                  AND (YEAR(os.fecha_emision) = :anio1 OR YEAR(os.created_at) = :anio2)
                  AND os.estado NOT IN ('Cancelada', 'Rechazada')
                  AND os.id NOT IN (SELECT DISTINCT id_os FROM hojas_solicitud WHERE id_os IS NOT NULL)
                ORDER BY os.id ASC
            ");
            $stmtPrevias->execute(['id_os' => $idOSActual, 'anio1' => $anio, 'anio2' => $anio]);
            $filasPrevias = $stmtPrevias->fetchAll(PDO::FETCH_ASSOC);

            $reservadas = 0;
            $agrupadoPorOS = [];
            foreach ($filasPrevias as $fp) {
                $oid = (int)$fp['id'];
                if (!isset($agrupadoPorOS[$oid])) {
                    $agrupadoPorOS[$oid] = 0;
                }
                $cod = strtoupper(trim($fp['codigo_servicio'] ?? ''));
                $desc = $fp['descripcion_ensayo'] ?? '';
                $esDeEstePrefijo = false;
                if ($prefijo === 'MC') {
                    $esDeEstePrefijo = str_starts_with($cod, 'MC') || stripos($desc, 'in situ') !== false || stripos($desc, 'densímetro') !== false || stripos($desc, 'densimetro') !== false || !empty($fp['requiere_muestreo']) || !empty($fp['tecnico_muestreo']);
                } else {
                    $esDeEstePrefijo = !str_starts_with($cod, 'MC') && stripos($desc, 'in situ') === false;
                }
                if ($esDeEstePrefijo) {
                    $agrupadoPorOS[$oid] += (int)round((float)($fp['cantidad'] ?? 1));
                }
            }
            foreach ($agrupadoPorOS as $cOS) {
                $reservadas += ($cOS > 0) ? $cOS : 1;
            }

            if ($reservadas > 0) {
                $siguiente += $reservadas;
            }
        }

        // Validar exhaustivamente contra lista de números usados
        $usados = $this->obtenerNumerosMuestrasUsados($anio, $prefijo);
        while (in_array($siguiente, $usados, true)) {
            $siguiente++;
        }

        return $siguiente;
    }

    /**
     * Obtiene la lista completa de números de muestras enteros ya utilizados en el año en BD para el prefijo indicado.
     */
    public function obtenerNumerosMuestrasUsados(int $anio, ?string $prefijo = null): array {
        $usados = [];
        $prefijo = !empty($prefijo) ? strtoupper(trim($prefijo)) : null;
        $anio2Digitos = substr((string)$anio, -2);

        if ($prefijo === 'MC' || $prefijo === 'MS') {
            $tipoMuestra = ($prefijo === 'MS') ? 'Laboratorio' : 'Campo';
            $regex = '/^' . preg_quote($prefijo, '/') . '-(\d+)-(?:' . $anio . '|' . $anio2Digitos . ')(?:-.*)?$/i';

            // 1. En secuencias_muestras
            $stmtSec = $this->db->prepare("SELECT ultimo_correlativo FROM secuencias_muestras WHERE anio = :anio AND tipo_muestra = :tipo");
            $stmtSec->execute(['anio' => $anio, 'tipo' => $tipoMuestra]);
            $ultSec = (int)$stmtSec->fetchColumn();
            for ($k = 1; $k <= $ultSec; $k++) {
                $usados[$k] = true;
            }

            // 2. En recepcion_muestras
            $stmtRec = $this->db->prepare("SELECT correlativo_anual, codigo_muestra, codigo_campo, tipo_muestra FROM recepcion_muestras WHERE anio = :anio");
            $stmtRec->execute(['anio' => $anio]);
            while ($r = $stmtRec->fetch(PDO::FETCH_ASSOC)) {
                if (!empty($r['correlativo_anual']) && ($r['tipo_muestra'] ?? '') === $tipoMuestra) {
                    $usados[(int)$r['correlativo_anual']] = true;
                }
                if (preg_match($regex, trim($r['codigo_muestra'] ?? ''), $m)) {
                    $usados[(int)$m[1]] = true;
                }
                if (preg_match($regex, trim($r['codigo_campo'] ?? ''), $m)) {
                    $usados[(int)$m[1]] = true;
                }
            }

            // 3. En hojas_solicitud
            $stmtHojas = $this->db->prepare("SELECT muestras_json FROM hojas_solicitud WHERE YEAR(fecha_creacion) = :anio OR fecha_creacion IS NULL");
            $stmtHojas->execute(['anio' => $anio]);
            while ($row = $stmtHojas->fetchColumn()) {
                $arr = json_decode($row, true);
                if (is_array($arr)) {
                    foreach ($arr as $item) {
                        $candidato = trim($item['nombre_muestra'] ?? ($item['codigo_muestra'] ?? ($item['identificacion'] ?? '')));
                        if (preg_match($regex, $candidato, $m)) {
                            $usados[(int)$m[1]] = true;
                        }
                    }
                }
            }

            // 4. En hojas_solicitud_detalles
            $stmtDet = $this->db->prepare("SELECT codigo_muestra FROM hojas_solicitud_detalles WHERE codigo_muestra LIKE :pat");
            $stmtDet->execute(['pat' => "{$prefijo}-%"]);
            while ($codDet = $stmtDet->fetchColumn()) {
                if (preg_match($regex, trim($codDet), $m)) {
                    $usados[(int)$m[1]] = true;
                }
            }

            // 5. En especimenes
            $stmtEsp = $this->db->prepare("SELECT codigo_lab FROM especimenes WHERE codigo_lab LIKE :pat");
            $stmtEsp->execute(['pat' => "{$prefijo}-%"]);
            while ($codEsp = $stmtEsp->fetchColumn()) {
                if (preg_match($regex, trim($codEsp), $m)) {
                    $usados[(int)$m[1]] = true;
                }
            }

            // 6. En muestras_anuladas (códigos anulados nunca se reutilizan)
            foreach ($this->obtenerNumerosMuestrasAnulados($anio, $prefijo) as $numAnul) {
                $usados[(int)$numAnul] = true;
            }
        } else {
            // Modo global (todos los prefijos)
            $regexGlobal = '/^[A-Za-z]+-(\d+)-(?:' . $anio . '|' . $anio2Digitos . ')(?:-.*)?$/i';
            $stmtRec = $this->db->prepare("SELECT correlativo_anual, codigo_muestra, codigo_campo FROM recepcion_muestras WHERE anio = :anio");
            $stmtRec->execute(['anio' => $anio]);
            while ($r = $stmtRec->fetch(PDO::FETCH_ASSOC)) {
                if (!empty($r['correlativo_anual'])) {
                    $usados[(int)$r['correlativo_anual']] = true;
                }
                if (preg_match($regexGlobal, trim($r['codigo_muestra'] ?? ''), $m)) {
                    $usados[(int)$m[1]] = true;
                }
                if (preg_match($regexGlobal, trim($r['codigo_campo'] ?? ''), $m)) {
                    $usados[(int)$m[1]] = true;
                }
            }
            $stmtHojas = $this->db->prepare("SELECT muestras_json FROM hojas_solicitud WHERE YEAR(fecha_creacion) = :anio OR fecha_creacion IS NULL");
            $stmtHojas->execute(['anio' => $anio]);
            while ($row = $stmtHojas->fetchColumn()) {
                $arr = json_decode($row, true);
                if (is_array($arr)) {
                    foreach ($arr as $item) {
                        $candidato = trim($item['nombre_muestra'] ?? ($item['codigo_muestra'] ?? ($item['identificacion'] ?? '')));
                        if (preg_match($regexGlobal, $candidato, $m)) {
                            $usados[(int)$m[1]] = true;
                        }
                    }
                }
            }
            $stmtDet = $this->db->query("SELECT codigo_muestra FROM hojas_solicitud_detalles");
            while ($codDet = $stmtDet->fetchColumn()) {
                if (preg_match($regexGlobal, trim($codDet), $m)) {
                    $usados[(int)$m[1]] = true;
                }
            }
            $stmtEsp = $this->db->query("SELECT codigo_lab FROM especimenes");
            while ($codEsp = $stmtEsp->fetchColumn()) {
                if (preg_match($regexGlobal, trim($codEsp), $m)) {
                    $usados[(int)$m[1]] = true;
                }
            }
            foreach ($this->obtenerNumerosMuestrasAnulados($anio, null) as $numAnul) {
                $usados[(int)$numAnul] = true;
            }
        }

        return array_keys($usados);
    }

    /**
     * Garantiza que existan la tabla `muestras_anuladas` y columnas de anulación (Migración 050).
     */
    private function asegurarEsquemaAnulacionMuestras(): void {
        static $verificado = false;
        if ($verificado) {
            return;
        }
        try {
            $chk = $this->db->query("SHOW TABLES LIKE 'muestras_anuladas'");
            if (!$chk || !$chk->fetch(PDO::FETCH_NUM)) {
                $ruta050 = dirname(__DIR__, 4) . '/database/migrations/050_anulacion_muestras_irreversible.php';
                if (file_exists($ruta050)) {
                    require_once $ruta050;
                    if (function_exists('ejecutarMigracion050')) {
                        ejecutarMigracion050($this->db);
                    }
                }
            }
            $verificado = true;
        } catch (\Throwable $e) {
            error_log('asegurarEsquemaAnulacionMuestras: ' . $e->getMessage());
        }
    }

    /**
     * Normaliza un código de muestra a su forma base sin sufijos de versión ni réplica (ej. MC-0015-26-1 -> MC-0015-26).
     */
    public static function normalizarCodigoMuestraBase(string $codigo): string {
        $cod = strtoupper(trim($codigo));
        if ($cod === '') {
            return '';
        }
        if (preg_match('/^([A-Z]{2,3}-\d+-\d{2,4})(?:-(?:CR|\d+))?$/i', $cod, $m)) {
            return strtoupper($m[1]);
        }
        return $cod;
    }

    /**
     * Verifica si un código de muestra (exacto o base) fue anulado y permanece bloqueado permanentemente.
     */
    public function esCodigoMuestraAnulado(string $codigoMuestra): bool {
        $codigo = strtoupper(trim($codigoMuestra));
        if ($codigo === '') {
            return false;
        }
        $codigoBase = self::normalizarCodigoMuestraBase($codigo);

        try {
            $this->asegurarEsquemaAnulacionMuestras();
            $stmt = $this->db->prepare("
                SELECT COUNT(*)
                FROM muestras_anuladas
                WHERE UPPER(TRIM(codigo_muestra)) = :c1
                   OR UPPER(TRIM(codigo_base)) = :c2
                   OR UPPER(TRIM(codigo_muestra)) = :c3
            ");
            $stmt->execute(['c1' => $codigo, 'c2' => $codigoBase, 'c3' => $codigoBase]);
            if ((int)$stmt->fetchColumn() > 0) {
                return true;
            }
        } catch (\Throwable $e) {
        }

        try {
            $stmtRm = $this->db->prepare("
                SELECT COUNT(*)
                FROM recepcion_muestras
                WHERE estado = 'Anulada'
                  AND (UPPER(TRIM(codigo_muestra)) = :c1 OR UPPER(TRIM(codigo_muestra)) = :c2)
            ");
            $stmtRm->execute(['c1' => $codigo, 'c2' => $codigoBase]);
            return (int)$stmtRm->fetchColumn() > 0;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Retorna los correlativos enteros de muestras anuladas para un año (y prefijo opcional)
     * para asegurar que jamás vuelvan a asignarse.
     *
     * @return array<int, int>
     */
    public function obtenerNumerosMuestrasAnulados(int $anio, ?string $prefijo = null): array {
        $nums = [];
        $prefijo = !empty($prefijo) ? strtoupper(trim($prefijo)) : null;
        $anio2 = substr((string)$anio, -2);
        $regex = ($prefijo === 'MC' || $prefijo === 'MS')
            ? '/^' . preg_quote($prefijo, '/') . '-(\d+)-(?:' . $anio . '|' . $anio2 . ')(?:-.*)?$/i'
            : '/^[A-Za-z]{2,3}-(\d+)-(?:' . $anio . '|' . $anio2 . ')(?:-.*)?$/i';

        try {
            $this->asegurarEsquemaAnulacionMuestras();
            $sql = "SELECT codigo_muestra, codigo_base, prefijo, correlativo_anual, anio FROM muestras_anuladas WHERE anio = :anio OR anio = 0";
            $params = ['anio' => $anio];
            if ($prefijo !== null) {
                $sql .= " AND (UPPER(prefijo) = :pref OR codigo_muestra LIKE :pat)";
                $params['pref'] = $prefijo;
                $params['pat'] = "{$prefijo}-%";
            }
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $corr = (int)($row['correlativo_anual'] ?? 0);
                if ($corr > 0 && (int)($row['anio'] ?? 0) === $anio && ($prefijo === null || strtoupper((string)($row['prefijo'] ?? '')) === $prefijo)) {
                    $nums[$corr] = true;
                }
                foreach ([$row['codigo_muestra'] ?? '', $row['codigo_base'] ?? ''] as $cand) {
                    if ($cand !== '' && preg_match($regex, trim((string)$cand), $m)) {
                        $nums[(int)$m[1]] = true;
                    }
                }
            }
        } catch (\Throwable $e) {
        }

        return array_keys($nums);
    }

    /**
     * Anula formal e irreversiblemente una muestra (ISO/IEC 17025):
     * - Registra su código en `muestras_anuladas` (bloqueo definitivo: nunca vuelve a reutilizarse).
     * - Mantiene `secuencias_muestras` por encima del correlativo anulado.
     * - Marca `recepcion_muestras.estado = 'Anulada'`, `especimenes.estado = 'anulado'` y `hojas_solicitud_detalles.anulada = 1`.
     * - Marca la fila correspondiente en `resultados_json` con `_anulada = true` para excluirla de informes públicos sin perder trazabilidad.
     *
     * @return array{exito: bool, mensaje: string, codigo_muestra?: string, muestra_id?: int}
     */
    public function anularMuestra(int $muestraId, string $motivo, int $usuarioId, string $usuarioNombre = 'Usuario Sistema'): array {
        $motivo = trim($motivo);
        if ($muestraId <= 0) {
            return ['exito' => false, 'mensaje' => 'Muestra no válida para anulación.'];
        }
        if ($motivo === '') {
            return ['exito' => false, 'mensaje' => 'Debe especificar un motivo obligatorio para anular la muestra.'];
        }

        $this->asegurarEsquemaAnulacionMuestras();

        $stmtM = $this->db->prepare("SELECT * FROM recepcion_muestras WHERE id = :id LIMIT 1");
        $stmtM->execute(['id' => $muestraId]);
        $muestra = $stmtM->fetch(PDO::FETCH_ASSOC);
        if (!$muestra) {
            return ['exito' => false, 'mensaje' => 'La muestra solicitada no existe.'];
        }

        $codigoMuestra = strtoupper(trim((string)($muestra['codigo_muestra'] ?? '')));
        $codigoBase = self::normalizarCodigoMuestraBase($codigoMuestra);
        if (($muestra['estado'] ?? '') === 'Anulada') {
            return ['exito' => false, 'mensaje' => "La muestra {$codigoMuestra} ya se encuentra anulada y bloqueada permanentemente."];
        }

        $prefijo = (($muestra['tipo_muestra'] ?? '') === 'Campo') ? 'MC' : 'MS';
        $correlativo = (int)($muestra['correlativo_anual'] ?? 0);
        $anio = (int)($muestra['anio'] ?? date('Y'));
        if (preg_match('/^([A-Z]{2,3})-(\d+)-(\d{2,4})/i', $codigoBase, $mCod)) {
            $prefijo = strtoupper($mCod[1]);
            if ($correlativo <= 0) {
                $correlativo = (int)$mCod[2];
            }
            $anioParsed = (int)$mCod[3];
            if ($anioParsed < 100) {
                $anioParsed += 2000;
            }
            if ($anio <= 0) {
                $anio = $anioParsed;
            }
        }

        $idOs = (int)($muestra['id_os'] ?? 0);
        $idHoja = (int)($muestra['id_hoja'] ?? 0);
        $idDetalle = (int)($muestra['id_detalle_cotizacion'] ?? 0);
        $usuarioNombreLimpio = trim($usuarioNombre) !== '' ? trim($usuarioNombre) : 'Usuario Sistema';

        $iniciadaAqui = !$this->db->inTransaction();
        if ($iniciadaAqui) {
            $this->db->beginTransaction();
        }

        try {
            // 1. Bloqueo definitivo en tabla muestras_anuladas
            $stmtIns = $this->db->prepare("
                INSERT IGNORE INTO muestras_anuladas (
                    codigo_muestra, codigo_base, prefijo, correlativo_anual, anio,
                    muestra_id, id_hoja, id_os, motivo, usuario_id, usuario_nombre, fecha_anulacion
                ) VALUES (
                    :codigo_muestra, :codigo_base, :prefijo, :correlativo, :anio,
                    :muestra_id, :id_hoja, :id_os, :motivo, :usuario_id, :usuario_nombre, NOW()
                )
            ");
            $stmtIns->execute([
                'codigo_muestra' => $codigoMuestra,
                'codigo_base' => $codigoBase !== '' ? $codigoBase : $codigoMuestra,
                'prefijo' => $prefijo,
                'correlativo' => $correlativo,
                'anio' => $anio,
                'muestra_id' => $muestraId,
                'id_hoja' => $idHoja > 0 ? $idHoja : null,
                'id_os' => $idOs > 0 ? $idOs : null,
                'motivo' => $motivo,
                'usuario_id' => $usuarioId > 0 ? $usuarioId : null,
                'usuario_nombre' => $usuarioNombreLimpio,
            ]);

            // 2. Garantizar que la secuencia nunca retroceda por debajo del correlativo anulado
            if ($correlativo > 0 && $anio > 0) {
                $tipoSec = ($prefijo === 'MC') ? 'Campo' : 'Laboratorio';
                $stmtSec = $this->db->prepare("
                    INSERT INTO secuencias_muestras (anio, tipo_muestra, ultimo_correlativo)
                    VALUES (:anio, :tipo, :corr)
                    ON DUPLICATE KEY UPDATE ultimo_correlativo = GREATEST(ultimo_correlativo, :corr2)
                ");
                $stmtSec->execute(['anio' => $anio, 'tipo' => $tipoSec, 'corr' => $correlativo, 'corr2' => $correlativo]);
            }

            // 3. Marcar muestra como Anulada en recepcion_muestras
            $stmtUpdRm = $this->db->prepare("
                UPDATE recepcion_muestras
                SET estado = 'Anulada',
                    motivo_anulacion = :motivo,
                    fecha_anulacion = NOW(),
                    anulado_por = :uid
                WHERE id = :id
            ");
            $stmtUpdRm->execute([
                'motivo' => $motivo,
                'uid' => $usuarioId > 0 ? $usuarioId : null,
                'id' => $muestraId,
            ]);

            // 4. Marcar especímenes asociados como anulados
            try {
                $this->db->prepare("UPDATE especimenes SET estado = 'anulado' WHERE muestra_id = :mid")
                    ->execute(['mid' => $muestraId]);
            } catch (\Throwable $eEsp) {
                $this->db->prepare("UPDATE especimenes SET estado = 'descartado' WHERE muestra_id = :mid")
                    ->execute(['mid' => $muestraId]);
            }

            // 5. Marcar fila en hojas_solicitud_detalles si existe
            if ($idHoja > 0) {
                try {
                    $stmtHsd = $this->db->prepare("
                        UPDATE hojas_solicitud_detalles
                        SET anulada = 1, motivo_anulacion = :motivo, fecha_anulacion = NOW(), anulado_por = :uid
                        WHERE id_hoja_solicitud = :hid
                          AND (UPPER(TRIM(codigo_muestra)) = :c1 OR UPPER(TRIM(codigo_muestra)) = :c2)
                    ");
                    $stmtHsd->execute([
                        'motivo' => $motivo,
                        'uid' => $usuarioId > 0 ? $usuarioId : null,
                        'hid' => $idHoja,
                        'c1' => $codigoMuestra,
                        'c2' => $codigoBase,
                    ]);
                } catch (\Throwable $eHsd) {
                }
            }

            // 6. Marcar fila en resultados_json de la matriz como `_anulada = true` para excluirla de reportes públicos
            $this->marcarFilaMatrizAnulada($idOs, $idHoja, $idDetalle, $codigoMuestra, $codigoBase, $motivo);

            if ($iniciadaAqui) {
                $this->db->commit();
            }

            if (function_exists('registrarEventoOS') && $idOs > 0) {
                registrarEventoOS(
                    'laboratorio',
                    'anular_muestra',
                    "Muestra {$codigoMuestra} ANULADA permanentemente (código bloqueado sin reutilización). Motivo: {$motivo}",
                    $idOs,
                    [
                        'entidad_tipo' => 'muestra',
                        'entidad_id' => $muestraId,
                        'datos' => ['codigo_muestra' => $codigoMuestra, 'codigo_base' => $codigoBase, 'motivo' => $motivo],
                    ]
                );
            }

            return [
                'exito' => true,
                'mensaje' => "Muestra {$codigoMuestra} anulada correctamente. Su código ha quedado bloqueado de forma permanente y no volverá a reutilizarse.",
                'codigo_muestra' => $codigoMuestra,
                'muestra_id' => $muestraId,
            ];
        } catch (\Throwable $e) {
            if ($iniciadaAqui && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('OperacionModelo::anularMuestra error: ' . $e->getMessage());
            return ['exito' => false, 'mensaje' => 'No se pudo anular la muestra: ' . $e->getMessage()];
        }
    }

    /**
     * Marca la fila correspondiente a una muestra anulada dentro de resultados_json (cotizacion_detalles y hojas_solicitud_matrices).
     */
    private function marcarFilaMatrizAnulada(int $idOs, int $idHoja, int $idDetalle, string $codigoMuestra, string $codigoBase, string $motivo): void {
        try {
            $detIds = [];
            if ($idDetalle > 0) {
                $detIds[] = $idDetalle;
            } elseif ($idHoja > 0) {
                $stH = $this->db->prepare("SELECT id_detalle_cotizacion FROM hojas_solicitud WHERE id = :hid LIMIT 1");
                $stH->execute(['hid' => $idHoja]);
                $detH = (int)$stH->fetchColumn();
                if ($detH > 0) {
                    $detIds[] = $detH;
                }
                $stHsd = $this->db->prepare("SELECT DISTINCT id_detalle_cotizacion FROM hojas_solicitud_detalles WHERE id_hoja_solicitud = :hid AND id_detalle_cotizacion IS NOT NULL AND id_detalle_cotizacion > 0");
                $stHsd->execute(['hid' => $idHoja]);
                foreach ($stHsd->fetchAll(PDO::FETCH_COLUMN) as $dh) {
                    $detIds[] = (int)$dh;
                }
            }
            $detIds = array_values(array_unique(array_filter($detIds, static fn($v) => $v > 0)));
            if (empty($detIds)) {
                return;
            }

            foreach ($detIds as $detId) {
                $jsonActual = null;
                if (function_exists('obtenerResultadosJsonMatriz')) {
                    $stCd = $this->db->prepare("SELECT resultados_json FROM cotizacion_detalles WHERE id = :id LIMIT 1");
                    $stCd->execute(['id' => $detId]);
                    $rawCd = $stCd->fetchColumn();
                    $jsonActual = obtenerResultadosJsonMatriz($this->db, $detId, $idHoja, is_string($rawCd) ? $rawCd : null);
                } else {
                    $stCd = $this->db->prepare("SELECT resultados_json FROM cotizacion_detalles WHERE id = :id LIMIT 1");
                    $stCd->execute(['id' => $detId]);
                    $rawCd = $stCd->fetchColumn();
                    $jsonActual = is_string($rawCd) ? $rawCd : null;
                }

                if (!$jsonActual) {
                    continue;
                }
                $dec = json_decode($jsonActual, true);
                if (!is_array($dec)) {
                    continue;
                }
                $filas = isset($dec['filas']) && is_array($dec['filas']) ? $dec['filas'] : null;
                if ($filas === null) {
                    continue;
                }
                $huboCambio = false;
                foreach ($filas as &$f) {
                    if (!is_array($f)) {
                        continue;
                    }
                    $colCod = function_exists('obtenerColumnaCodigoMuestra') ? obtenerColumnaCodigoMuestra($f) : 'Código laboratorio';
                    $codF = strtoupper(trim((string)($colCod !== null ? ($f[$colCod] ?? '') : ($f['Código laboratorio'] ?? ($f['codigo_lab'] ?? '')))));
                    $codFBase = self::normalizarCodigoMuestraBase($codF);
                    if ($codF !== '' && ($codF === $codigoMuestra || $codF === $codigoBase || $codFBase === $codigoBase)) {
                        $f['_anulada'] = true;
                        $f['_motivo_anulacion'] = $motivo;
                        $f['_fecha_anulacion'] = date('Y-m-d H:i:s');
                        $huboCambio = true;
                    }
                }
                unset($f);
                if ($huboCambio) {
                    $dec['filas'] = $filas;
                    $jsonNuevo = json_encode($dec, JSON_UNESCAPED_UNICODE);
                    if (function_exists('guardarResultadosJsonMatriz') && $idOs > 0) {
                        guardarResultadosJsonMatriz($this->db, $idOs, $detId, $idHoja, $jsonNuevo);
                    } else {
                        $this->db->prepare("UPDATE cotizacion_detalles SET resultados_json = :j WHERE id = :id")
                            ->execute(['j' => $jsonNuevo, 'id' => $detId]);
                    }
                }
            }
        } catch (\Throwable $e) {
            error_log('marcarFilaMatrizAnulada: ' . $e->getMessage());
        }
    }

    /**
     * Lista las muestras anuladas registradas (opcionalmente filtradas por hoja u O/S).
     *
     * @return array<int, array<string, mixed>>
     */
    public function obtenerMuestrasAnuladas(?int $idHoja = null, ?int $idOs = null): array {
        $this->asegurarEsquemaAnulacionMuestras();
        $sql = "SELECT * FROM muestras_anuladas WHERE 1=1";
        $params = [];
        if ($idHoja !== null && $idHoja > 0) {
            $sql .= " AND id_hoja = :hid";
            $params['hid'] = $idHoja;
        }
        if ($idOs !== null && $idOs > 0) {
            $sql .= " AND id_os = :oid";
            $params['oid'] = $idOs;
        }
        $sql .= " ORDER BY id DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Ingresa automáticamente las muestras de una Hoja RT-FM-13 a Laboratorio
     * (recepcion_muestras + lotes_muestras + especimenes + planes_rotura) de forma idempotente,
     * excluyendo ensayos de compactación in situ y evitando aprobaciones manuales intermedias.
     *
     * @return array<string, mixed>
     */
    public function ingresarMuestrasHojaALaboratorio(
        int $idOS,
        int $idHoja = 0,
        int $usuarioId = 0,
        bool $sincronizarMatrizEnRevision = false,
        array $opciones = []
    ): array {
        $os = $this->obtenerOSPorId($idOS);
        if (!$os) {
            return ['ok' => false, 'mensaje' => 'Orden de Servicio no encontrada.'];
        }

        $hoja = $this->obtenerHojaSolicitudPorOS($idOS, $idHoja > 0 ? $idHoja : null);
        $actualHojaId = $idHoja > 0 ? $idHoja : (int)($hoja['id'] ?? 0);

        // Defensa en profundidad: Ensayos de compactación in situ no pasan por Laboratorio
        if ($hoja && !empty($hoja['id_detalle_cotizacion'])) {
            $stmtDet = $this->db->prepare("SELECT cd.*, p.codigo_servicio, p.norma_astm, p.nombre_comercial, fe.archivo_markdown, fe.nombre AS formato_nombre
                                           FROM cotizacion_detalles cd
                                           LEFT JOIN productos p ON cd.id_producto = p.id
                                           LEFT JOIN formatos_ensayos fe ON p.formato_id = fe.id
                                           WHERE cd.id = :id");
            $stmtDet->execute(['id' => (int)$hoja['id_detalle_cotizacion']]);
            $detHoja = $stmtDet->fetch(PDO::FETCH_ASSOC);
            if ($detHoja && function_exists('esItemCompactacion') && esItemCompactacion($detHoja)) {
                return [
                    'ok' => false,
                    'compactacion' => true,
                    'mensaje' => 'Los ensayos de compactación in situ no requieren recepción ni custodia física en laboratorio. Su captura técnica se realiza directamente en Operaciones LIMS.',
                ];
            }
        }

        $mantenerBorrador = !empty($opciones['mantener_borrador_recepcion']);
        $soloEdadesRecepcion = !empty($opciones['solo_edades_recepcion']) || $mantenerBorrador;

        // Idempotencia e ingreso incremental: detectar qué muestras ya existen en recepcion_muestras
        // para no duplicar las previas y sí insertar cualquier muestra nueva agregada a la hoja.
        $codigosYaEnLab = [];
        $maxOrdenLabExistente = 0;
        if ($actualHojaId > 0) {
            $stmtExist = $this->db->prepare("SELECT codigo_muestra, orden_en_lote FROM recepcion_muestras WHERE id_os = :id_os AND id_hoja = :id_hoja");
            $stmtExist->execute(['id_os' => $idOS, 'id_hoja' => $actualHojaId]);
            foreach ($stmtExist->fetchAll(PDO::FETCH_ASSOC) ?: [] as $rowEx) {
                $cEx = strtoupper(trim((string)($rowEx['codigo_muestra'] ?? '')));
                if ($cEx !== '') {
                    $codigosYaEnLab[$cEx] = true;
                }
                $maxOrdenLabExistente = max($maxOrdenLabExistente, (int)($rowEx['orden_en_lote'] ?? 0));
            }
        }

        $muestrasDeclaradasRT = [];
        if ($hoja && !empty($hoja['muestras_json'])) {
            $muestrasDeclaradasRT = json_decode((string)$hoja['muestras_json'], true) ?: [];
        }

        $servicios = $this->filtrarDetallesPermitidos($idOS, $this->obtenerDetallesCotizacion((int)$os['id_cotizacion']));
        $idDetalleCotizacion = (int)($opciones['id_detalle_cotizacion'] ?? ($hoja['id_detalle_cotizacion'] ?? ($servicios[0]['id'] ?? 0)));
        if (empty($hoja['id_detalle_cotizacion']) && !empty($servicios) && function_exists('esOrdenSoloCompactacion') && esOrdenSoloCompactacion($servicios)) {
            return [
                'ok' => false,
                'compactacion' => true,
                'mensaje' => 'Los ensayos de compactación in situ no requieren recepción ni custodia física en laboratorio.',
            ];
        }

        $tipoMuestraCalculado = !empty($os['requiere_muestreo']) ? 'Campo' : 'Laboratorio';
        if (!empty($muestrasDeclaradasRT[0]['nombre_muestra'])) {
            $primCod = strtoupper(trim((string)$muestrasDeclaradasRT[0]['nombre_muestra']));
            if (str_starts_with($primCod, 'MS-')) {
                $tipoMuestraCalculado = 'Laboratorio';
            } elseif (str_starts_with($primCod, 'MC-')) {
                $tipoMuestraCalculado = 'Campo';
            }
        }

        $plantillaIdHoja = null;
        if ($actualHojaId > 0) {
            $stmtPlHoja = $this->db->prepare("SELECT plantilla_id FROM hojas_solicitud_detalles WHERE id_hoja_solicitud = :hid AND plantilla_id IS NOT NULL AND plantilla_id > 0 ORDER BY orden ASC, id ASC LIMIT 1");
            $stmtPlHoja->execute(['hid' => $actualHojaId]);
            $plVal = (int)$stmtPlHoja->fetchColumn();
            if ($plVal > 0) {
                $plantillaIdHoja = $plVal;
            }
        }
        if ($plantillaIdHoja === null && $idDetalleCotizacion > 0) {
            $stmtProd = $this->db->prepare("SELECT id_producto FROM cotizacion_detalles WHERE id = :id");
            $stmtProd->execute(['id' => $idDetalleCotizacion]);
            $idProdCot = (int)$stmtProd->fetchColumn();
            if ($idProdCot > 0) {
                $plMod = new \Cycsa\Modulos\Configuracion\Modelos\PlantillaModelo();
                $sugPl = $plMod->obtenerPlantillaSugerida($idProdCot);
                if (!empty($sugPl['id'])) {
                    $plantillaIdHoja = (int)$sugPl['id'];
                }
            }
        }

        // Mapa por código de muestra -> id_detalle_cotizacion + datos_recepcion_json desde hojas_solicitud_detalles (soporte multi-producto)
        $mapaHsdPorCodigo = [];
        if ($actualHojaId > 0) {
            try {
                $stmtHsdMap = $this->db->prepare("SELECT codigo_muestra, id_detalle_cotizacion, plantilla_id, datos_recepcion_json FROM hojas_solicitud_detalles WHERE id_hoja_solicitud = :hid");
                $stmtHsdMap->execute(['hid' => $actualHojaId]);
                foreach ($stmtHsdMap->fetchAll(PDO::FETCH_ASSOC) as $rHsd) {
                    $cKey = strtoupper(trim((string)($rHsd['codigo_muestra'] ?? '')));
                    if ($cKey !== '') {
                        $mapaHsdPorCodigo[$cKey] = $rHsd;
                    }
                }
            } catch (\Throwable $e) {
            }
        }
        $cacheEsCompactacionDet = [];
        $esDetalleCompactacion = function (int $detId) use (&$cacheEsCompactacionDet): bool {
            if ($detId <= 0 || !function_exists('esItemCompactacion')) return false;
            if (!array_key_exists($detId, $cacheEsCompactacionDet)) {
                $stC = $this->db->prepare("
                    SELECT cd.*, p.codigo_servicio, p.norma_astm, p.nombre_comercial, fe.archivo_markdown, fe.nombre AS formato_nombre
                    FROM cotizacion_detalles cd
                    LEFT JOIN productos p ON cd.id_producto = p.id
                    LEFT JOIN formatos_ensayos fe ON p.formato_id = fe.id
                    WHERE cd.id = :id LIMIT 1
                ");
                $stC->execute(['id' => $detId]);
                $rowC = $stC->fetch(PDO::FETCH_ASSOC);
                $cacheEsCompactacionDet[$detId] = $rowC ? esItemCompactacion($rowC) : false;
            }
            return $cacheEsCompactacionDet[$detId];
        };

        $muestrasPayload = [];
        $omitidasCompactacion = 0;
        $omitidasYaExistentes = 0;
        if (!empty($muestrasDeclaradasRT)) {
            $ordenLab = $maxOrdenLabExistente + 1;
            foreach ($muestrasDeclaradasRT as $idx => $mDecl) {
                $nombreCampo = trim((string)($mDecl['nombre_muestra'] ?? ('M-' . ($idx + 1))));
                $codKeyDecl = strtoupper($nombreCampo);
                if ($codKeyDecl !== '' && isset($codigosYaEnLab[$codKeyDecl])) {
                    $omitidasYaExistentes++;
                    continue;
                }
                $esReplicaDecl = !empty($mDecl['es_replica']) || str_ends_with($codKeyDecl, '-CR');
                $codOrigKey = $esReplicaDecl ? strtoupper(trim((string)($mDecl['muestra_origen'] ?? preg_replace('/-CR$/i', '', $nombreCampo)))) : '';
                $hsdInfo = $mapaHsdPorCodigo[$codKeyDecl] ?? ($esReplicaDecl && $codOrigKey !== '' ? ($mapaHsdPorCodigo[$codOrigKey] ?? []) : []);
                $detIdMuestra = !empty($hsdInfo['id_detalle_cotizacion'])
                    ? (int)$hsdInfo['id_detalle_cotizacion']
                    : (!empty($mDecl['id_detalle_cotizacion']) ? (int)$mDecl['id_detalle_cotizacion'] : $idDetalleCotizacion);

                // Omitir muestras de compactación in situ al ingresar al laboratorio físico
                if ($esDetalleCompactacion($detIdMuestra)) {
                    $omitidasCompactacion++;
                    continue;
                }

                $descLote = trim((string)($mDecl['descripcion'] ?? $nombreCampo));
                $plMuestra = !empty($hsdInfo['plantilla_id'])
                    ? (int)$hsdInfo['plantilla_id']
                    : (!empty($mDecl['plantilla_id']) ? (int)$mDecl['plantilla_id'] : $plantillaIdHoja);

                $recDec = !empty($hsdInfo['datos_recepcion_json']) ? (json_decode((string)$hsdInfo['datos_recepcion_json'], true) ?: []) : [];
                if (empty($recDec) && $esReplicaDecl && $codOrigKey !== '' && !empty($mapaHsdPorCodigo[$codOrigKey]['datos_recepcion_json'])) {
                    $recDec = json_decode((string)$mapaHsdPorCodigo[$codOrigKey]['datos_recepcion_json'], true) ?: [];
                }
                $fMoldeoM = !empty($recDec['Fecha de Fabricación'])
                    ? date('Y-m-d', strtotime((string)$recDec['Fecha de Fabricación']))
                    : (!empty($hoja['fecha_hora_toma_muestra']) ? date('Y-m-d', strtotime((string)$hoja['fecha_hora_toma_muestra'])) : date('Y-m-d'));
                $disenoM = trim((string)($recDec['Diseño de concreto (lb/in²)'] ?? ''));

                $muestrasPayload[] = [
                    'id_detalle_cotizacion' => $detIdMuestra,
                    'plantilla_id' => $plMuestra,
                    'orden_en_lote' => $ordenLab++,
                    'tipo_muestra' => $tipoMuestraCalculado,
                    'id_cilindro' => $nombreCampo,
                    'codigo_campo' => $nombreCampo,
                    'is_qa_qc' => $esReplicaDecl ? 1 : 0,
                    'replica_codigo' => $esReplicaDecl ? '-CR' : null,
                    'nombre_lote' => $descLote,
                    'fecha_moldeo' => $fMoldeoM,
                    'diseno_resistencia' => $disenoM,
                    'procedimiento_muestreo' => trim((string)($opciones['procedimiento_muestreo'] ?? 'ASTM / ISO 17025')),
                    'edades_dias' => [],
                    'edades_identificadores' => [],
                ];
            }
            if (empty($muestrasPayload) && $omitidasYaExistentes > 0) {
                if (!$mantenerBorrador && $actualHojaId > 0) {
                    try {
                        $this->db->prepare("
                            UPDATE hojas_solicitud
                            SET recepcion_completa = 1,
                                fecha_recepcion_completa = COALESCE(fecha_recepcion_completa, NOW()),
                                etapa_flujo = CASE WHEN etapa_flujo = 'recepcion_borrador' THEN 'recepcion_completa' ELSE etapa_flujo END
                            WHERE id = :id_hoja
                        ")->execute(['id_hoja' => $actualHojaId]);
                    } catch (\Throwable $e) {
                    }
                }
                return [
                    'ok' => true,
                    'ya_existia' => true,
                    'id_hoja' => $actualHojaId,
                    'hoja' => $hoja,
                    'tipo_muestra' => $tipoMuestraCalculado,
                ];
            }
            if (empty($muestrasPayload) && $omitidasCompactacion > 0) {
                return [
                    'ok' => false,
                    'compactacion' => true,
                    'mensaje' => 'Los ensayos de compactación in situ no requieren recepción ni custodia física en laboratorio.',
                ];
            }
        } else {
            if (!empty($codigosYaEnLab)) {
                return [
                    'ok' => true,
                    'ya_existia' => true,
                    'id_hoja' => $actualHojaId,
                    'hoja' => $hoja,
                    'tipo_muestra' => $tipoMuestraCalculado,
                ];
            }
            $muestrasPayload[] = [
                'id_detalle_cotizacion' => $idDetalleCotizacion,
                'plantilla_id' => $plantillaIdHoja,
                'orden_en_lote' => 1,
                'tipo_muestra' => $tipoMuestraCalculado,
                'id_cilindro' => 'M-01',
                'codigo_campo' => 'M-01',
                'is_qa_qc' => 0,
                'nombre_lote' => 'Muestra General',
                'fecha_moldeo' => date('Y-m-d'),
                'procedimiento_muestreo' => 'ISO 17025',
            ];
        }

        $recibidoPorFinal = $usuarioId > 0 ? $usuarioId : (int)($_SESSION['usuario_id'] ?? 1);
        $payloadRecepcion = [
            'id_os' => $idOS,
            'id_hoja' => $actualHojaId > 0 ? $actualHojaId : null,
            'plantilla_id' => $plantillaIdHoja,
            'limpiar_previas' => false,
            'id_detalle_cotizacion' => $idDetalleCotizacion,
            'tipo_muestra' => $tipoMuestraCalculado,
            'fecha_recepcion' => !empty($opciones['fecha_recepcion']) ? $opciones['fecha_recepcion'] : date('Y-m-d H:i:s'),
            'recibido_por' => $recibidoPorFinal,
            'entregado_por' => trim((string)($opciones['entregado_por'] ?? ($hoja['nombre_persona_entrega_muestra'] ?? 'Recepción / Cliente'))),
            'observaciones' => trim((string)($opciones['observaciones'] ?? 'Ingreso automático directo desde Hoja CYCSA-RT-FM-13 (ISO 17025)')),
            'muestras_recibidas_json' => json_encode($muestrasPayload),
        ];

        if (!$this->registrarRecepcion($payloadRecepcion)) {
            $detalleErr = $this->obtenerUltimoErrorRecepcion() ?? '';
            return [
                'ok' => false,
                'mensaje' => str_contains($detalleErr, 'no está habilitado')
                    ? $detalleErr
                    : 'Ocurrió un error al registrar el ingreso de muestras al laboratorio.',
            ];
        }

        $tieneColDetRmLab = false;
        try {
            $chkRmColLab = $this->db->query("SHOW COLUMNS FROM recepcion_muestras LIKE 'id_detalle_cotizacion'");
            $tieneColDetRmLab = (bool)($chkRmColLab && $chkRmColLab->fetch(PDO::FETCH_ASSOC));
        } catch (\Throwable $e) {
            $tieneColDetRmLab = false;
        }
        $selDetColLab = $tieneColDetRmLab ? "COALESCE(rm.id_detalle_cotizacion, 0) AS id_detalle_cotizacion," : "0 AS id_detalle_cotizacion,";
        $stmtMuestrasLote = $this->db->prepare("
            SELECT rm.id AS muestra_id, rm.codigo_muestra, {$selDetColLab} lm.fecha_moldeo, rm.orden_en_lote
            FROM recepcion_muestras rm
            LEFT JOIN lotes_muestras lm ON lm.id_recepcion = rm.id
            WHERE rm.id_os = :id_os " . ($actualHojaId > 0 ? "AND rm.id_hoja = :id_hoja" : "") . "
            ORDER BY rm.orden_en_lote ASC, rm.id ASC
        ");
        $paramsML = ['id_os' => $idOS];
        if ($actualHojaId > 0) {
            $paramsML['id_hoja'] = $actualHojaId;
        }
        $stmtMuestrasLote->execute($paramsML);
        $muestrasObtenidas = $stmtMuestrasLote->fetchAll(PDO::FETCH_ASSOC);

        // Agrupar muestras ingresadas por id_detalle_cotizacion para aislar la matriz por (Hoja RT-FM-13 × Producto)
        $muestrasPorDetLab = [];
        foreach ($muestrasObtenidas as $mItem) {
            $detM = (int)($mItem['id_detalle_cotizacion'] ?? 0);
            if ($detM <= 0) {
                $codKeyM = strtoupper(trim((string)($mItem['codigo_muestra'] ?? '')));
                $detM = (int)($mapaHsdPorCodigo[$codKeyM]['id_detalle_cotizacion'] ?? $idDetalleCotizacion);
            }
            $muestrasPorDetLab[$detM][] = $mItem;
        }

        $mapaDatosRecHoja = ($actualHojaId > 0 && function_exists('construirMapaDatosRecepcionPorHoja'))
            ? construirMapaDatosRecepcionPorHoja($this->db, $actualHojaId)
            : [];

        $descPorCodRT = [];
        foreach ($muestrasDeclaradasRT as $mDeclItem) {
            $kDesc = strtoupper(trim((string)($mDeclItem['nombre_muestra'] ?? '')));
            if ($kDesc !== '') {
                $descPorCodRT[$kDesc] = trim((string)($mDeclItem['descripcion'] ?? ''));
            }
        }

        foreach ($muestrasPorDetLab as $detIdGrupo => $muestrasGrupo) {
            $filasMatriz = [];
            if ($actualHojaId > 0 && $detIdGrupo > 0) {
                $resJsonRaw = function_exists('obtenerResultadosJsonMatriz')
                    ? obtenerResultadosJsonMatriz($this->db, (int)$detIdGrupo, $actualHojaId)
                    : null;
                if (!empty($resJsonRaw)) {
                    $resMatArr = json_decode((string)$resJsonRaw, true);
                    if (is_array($resMatArr) && !empty($resMatArr['filas'])) {
                        $filasMatriz = $resMatArr['filas'];
                        if (function_exists('sincronizarReplicasMatrizConLab')) {
                            sincronizarReplicasMatrizConLab($this->db, $idOS, $actualHojaId, (int)$detIdGrupo, $resMatArr['filas']);
                        }
                    }
                }
            }

            if (empty($filasMatriz)) {
                $cantMuestras = count($muestrasGrupo);
                $edadesEstandar = match ($cantMuestras) {
                    1 => [28],
                    2 => [7, 28],
                    3 => [7, 14, 28],
                    4 => [7, 14, 28, 28],
                    5 => [7, 7, 14, 28, 28],
                    default => (function ($c) {
                        $base = [3, 7, 7, 14, 28, 28];
                        while (count($base) < $c) {
                            $base[] = 28;
                        }
                        return array_slice($base, 0, $c);
                    })($cantMuestras),
                };

                $filasInicialesMatriz = [];
                foreach ($muestrasGrupo as $idx => $mItem) {
                    $codMKey = strtoupper(trim((string)($mItem['codigo_muestra'] ?? '')));
                    $recM = ($codMKey !== '' && isset($mapaDatosRecHoja[$codMKey])) ? $mapaDatosRecHoja[$codMKey] : [];

                    $edadRecVal = (!empty($recM) && function_exists('buscarValorEnFilaPHP')) ? buscarValorEnFilaPHP($recM, 'Edad (Días)') : '';
                    $fMolRec = (!empty($recM) && function_exists('buscarValorEnFilaPHP')) ? buscarValorEnFilaPHP($recM, 'Fecha de Fabricación') : '';
                    $fMoldeo = ($fMolRec !== '' && strtotime($fMolRec) !== false)
                        ? date('Y-m-d', strtotime($fMolRec))
                        : (!empty($mItem['fecha_moldeo']) ? $mItem['fecha_moldeo'] : date('Y-m-d'));
                    $fProgRec = (!empty($recM) && function_exists('buscarValorEnFilaPHP')) ? buscarValorEnFilaPHP($recM, 'Fecha de Ensayo') : '';

                    if ($soloEdadesRecepcion) {
                        // Al ingresar automáticamente desde RT-FM-13 no se inventan edades falsas:
                        // se programa únicamente con los días / fecha que haya puesto Recepción.
                        $edadDef = ($edadRecVal !== '' && is_numeric($edadRecVal) && (int)$edadRecVal > 0)
                            ? (int)$edadRecVal
                            : null;
                        $fProg = null;
                        if ($fProgRec !== '' && strtotime($fProgRec) !== false) {
                            $fProg = date('Y-m-d', strtotime($fProgRec));
                            if ($edadDef === null) {
                                $diffD = (int)round((strtotime($fProg) - strtotime($fMoldeo)) / 86400);
                                if ($diffD > 0) {
                                    $edadDef = $diffD;
                                }
                            }
                        } elseif ($edadDef !== null && $edadDef > 0) {
                            $fProg = date('Y-m-d', strtotime($fMoldeo . " + {$edadDef} days"));
                        }
                    } else {
                        $edadDef = ($edadRecVal !== '' && is_numeric($edadRecVal) && (int)$edadRecVal > 0)
                            ? (int)$edadRecVal
                            : (int)($edadesEstandar[$idx] ?? 28);
                        $fProg = ($fProgRec !== '' && strtotime($fProgRec) !== false)
                            ? date('Y-m-d', strtotime($fProgRec))
                            : date('Y-m-d', strtotime($fMoldeo . " + {$edadDef} days"));
                    }

                    $datosMat = [
                        'edad_dias' => $edadDef,
                        'fecha_rotura_programada' => $fProg,
                        'fecha_fabricacion' => $fMoldeo,
                        'tamano_cilindro' => '15 x 30 cm',
                        'area' => null,
                    ];
                    if (function_exists('sincronizarEspecimenYPlanFila')) {
                        sincronizarEspecimenYPlanFila($this->db, (int)$mItem['muestra_id'], (string)$mItem['codigo_muestra'], $datosMat);
                    }

                    $nomMuestraRec = (!empty($recM) && function_exists('buscarValorEnFilaPHP')) ? buscarValorEnFilaPHP($recM, 'Nombre muestra') : '';
                    if ($nomMuestraRec === '' && !empty($descPorCodRT[$codMKey])) {
                        $nomMuestraRec = $descPorCodRT[$codMKey];
                    }
                    if ($nomMuestraRec === '') {
                        $nomMuestraRec = 'Probeta ' . ($idx + 1);
                    }

                    $revInInit = (!empty($recM) && function_exists('buscarValorEnFilaPHP')) ? buscarValorEnFilaPHP($recM, 'Reven. (in)') : '';
                    $revCmInit = (!empty($recM) && function_exists('buscarValorEnFilaPHP')) ? buscarValorEnFilaPHP($recM, 'Reven. (cm)') : '';
                    if ($revCmInit === '' && $revInInit !== '' && is_numeric($revInInit)) {
                        $revCmInit = (string)(class_exists(\Cycsa\Modulos\Operaciones\Servicios\ConfigCalculoLabServicio::class)
                            ? \Cycsa\Modulos\Operaciones\Servicios\ConfigCalculoLabServicio::calcularRevenimientoCm((float)$revInInit)
                            : (round((float)$revInInit * 2.54 * 2.0) / 2.0));
                    }

                    $filaInit = [
                        'Código laboratorio' => (string)$mItem['codigo_muestra'],
                        'Nombre muestra' => $nomMuestraRec,
                        'Área (in²)' => '',
                        'Reven. (in)' => $revInInit,
                        'Reven. (cm)' => $revCmInit,
                        'Temp. (°C)' => (!empty($recM) && function_exists('buscarValorEnFilaPHP')) ? buscarValorEnFilaPHP($recM, 'Temp. (°C)') : '',
                        'Carga (lb)' => '',
                        'Peso Volumétrico (kg/m³)' => '',
                        'Diseño de concreto (lb/in²)' => (!empty($recM) && function_exists('buscarValorEnFilaPHP')) ? buscarValorEnFilaPHP($recM, 'Diseño de concreto (lb/in²)') : '',
                        'R. Compresión (lb/in²)' => '',
                        'R. Compresión (kg/cm²)' => '',
                        'Fecha de Fabricación' => $fMolRec !== '' ? $fMoldeo : '',
                        'Fecha de Ensayo' => '',
                        'Edad (Días)' => '',
                    ];
                    if (!empty($recM) && function_exists('fusionarDatosRecepcionEnFilaMatriz')) {
                        $filaInit = fusionarDatosRecepcionEnFilaMatriz($filaInit, $recM, [], true);
                    }
                    $filaInit['Área (in²)'] = '';
                    $filaInit['Carga (lb)'] = '';
                    $filaInit['Peso Volumétrico (kg/m³)'] = '';
                    $filaInit['R. Compresión (lb/in²)'] = '';
                    $filaInit['R. Compresión (kg/cm²)'] = '';
                    $filasInicialesMatriz[] = $filaInit;
                }

                if ($detIdGrupo > 0 && !empty($filasInicialesMatriz)) {
                    $detCurrJson = function_exists('obtenerResultadosJsonMatriz')
                        ? obtenerResultadosJsonMatriz($this->db, (int)$detIdGrupo, $actualHojaId)
                        : null;
                    if (empty($detCurrJson) || $detCurrJson === '[]') {
                        $payloadMat = [
                            'version_actual' => 1,
                            'filas' => $filasInicialesMatriz,
                            'metadatos' => [],
                            'revision' => [
                                'estado' => $sincronizarMatrizEnRevision ? 'en_revision' : 'borrador',
                                'fecha_envio' => $sincronizarMatrizEnRevision ? date('Y-m-d H:i:s') : null,
                                'usuario_envio' => $sincronizarMatrizEnRevision ? ($_SESSION['usuario_nombre'] ?? 'Laboratorio') : null,
                                'historial' => [],
                            ],
                        ];
                        if (function_exists('guardarResultadosJsonMatriz')) {
                            guardarResultadosJsonMatriz($this->db, $idOS, (int)$detIdGrupo, $actualHojaId, (string)json_encode($payloadMat, JSON_UNESCAPED_UNICODE));
                        } else {
                            $this->db->prepare("UPDATE cotizacion_detalles SET resultados_json = :json WHERE id = :id")
                                ->execute(['json' => json_encode($payloadMat, JSON_UNESCAPED_UNICODE), 'id' => (int)$detIdGrupo]);
                        }
                    }
                }
            } else {
                foreach ($muestrasGrupo as $mItem) {
                    $stmtChkPlan = $this->db->prepare("SELECT id FROM planes_rotura WHERE muestra_id = :mid LIMIT 1");
                    $stmtChkPlan->execute(['mid' => (int)$mItem['muestra_id']]);
                    if (!$stmtChkPlan->fetchColumn() && function_exists('obtenerDatosMuestraDesdeMatriz') && function_exists('sincronizarEspecimenYPlanFila')) {
                        $datosMat = obtenerDatosMuestraDesdeMatriz($filasMatriz, (string)$mItem['codigo_muestra']);
                        if (!$soloEdadesRecepcion && empty($datosMat['edad_dias'])) {
                            $datosMat['edad_dias'] = 28;
                            $fMoldeo = !empty($mItem['fecha_moldeo']) ? $mItem['fecha_moldeo'] : date('Y-m-d');
                            $datosMat['fecha_rotura_programada'] = date('Y-m-d', strtotime($fMoldeo . ' + 28 days'));
                        }
                        sincronizarEspecimenYPlanFila($this->db, (int)$mItem['muestra_id'], (string)$mItem['codigo_muestra'], $datosMat);
                    }
                }
            }
        }

        if (!$mantenerBorrador && $actualHojaId > 0) {
            try {
                $this->db->prepare("
                    UPDATE hojas_solicitud
                    SET recepcion_completa = 1,
                        fecha_recepcion_completa = COALESCE(fecha_recepcion_completa, NOW()),
                        etapa_flujo = CASE WHEN etapa_flujo = 'recepcion_borrador' THEN 'recepcion_completa' ELSE etapa_flujo END
                    WHERE id = :id_hoja
                ")->execute(['id_hoja' => $actualHojaId]);
            } catch (\Throwable $e) {
            }
        }

        return [
            'ok' => true,
            'ya_existia' => false,
            'id_hoja' => $actualHojaId,
            'hoja' => $hoja,
            'tipo_muestra' => $tipoMuestraCalculado,
            'total_ingresadas' => count($muestrasObtenidas),
        ];
    }
}
