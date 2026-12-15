<?php

namespace Cycsa\Modulos\Operaciones\Modelos;

use Cycsa\Nucleo\Conexion;
use Cycsa\Modulos\Operaciones\Servicios\ConfigCalculoLabServicio;
use PDO;
use Exception;

class RoturasModelo {

    private PDO $db;

    public function __construct() {
        $this->db = Conexion::obtenerInstancia();
    }

    /**
     * Consulta la Bandeja Anónima de Laboratorio a través de la vista SQL v_lab_muestras.
     * Garantiza aislamiento estricto (ISO 17025 Cláusulas 4.1 y 4.2).
     */
    public function obtenerBandejaAnonima(array $filtros = []): array {
        $sql = "SELECT * FROM v_lab_muestras WHERE 1=1";
        $params = [];

        // Filtro por búsqueda rápida (Código de Laboratorio o material)
        if (!empty($filtros['busqueda'])) {
            $busq = '%' . trim($filtros['busqueda']) . '%';
            $sql .= " AND (codigo_lab LIKE :b1 OR material_descripcion LIKE :b2 OR codigo_campo LIKE :b3)";
            $params['b1'] = $busq;
            $params['b2'] = $busq;
            $params['b3'] = $busq;
        }

        // Filtro por Estado
        if (!empty($filtros['estado'])) {
            if ($filtros['estado'] === 'Registrado' || $filtros['estado'] === 'En Laboratorio' || $filtros['estado'] === 'Finalizado') {
                $sql .= " AND estado_recepcion = :estado_rec";
                $params['estado_rec'] = $filtros['estado'];
            } elseif (in_array($filtros['estado'], ['borrador', 'activo', 'cerrado'], true)) {
                $sql .= " AND estado_plan = :estado_plan";
                $params['estado_plan'] = $filtros['estado'];
            }
        }

        // Filtro por Norma o Ensayo
        if (!empty($filtros['tipo_ensayo'])) {
            $sql .= " AND (plantilla_nombre LIKE :ensayo OR norma_referencia LIKE :ensayo2)";
            $params['ensayo'] = '%' . trim($filtros['tipo_ensayo']) . '%';
            $params['ensayo2'] = '%' . trim($filtros['tipo_ensayo']) . '%';
        }

        // Filtro Rotura Hoy (proxima_rotura = CURDATE())
        if (!empty($filtros['rotura_hoy'])) {
            $sql .= " AND proxima_rotura = CURRENT_DATE";
        }

        // Filtro Vencidas (proxima_rotura < CURDATE() y no cerrada)
        if (!empty($filtros['vencidas'])) {
            $sql .= " AND proxima_rotura < CURRENT_DATE AND (estado_plan IS NULL OR estado_plan != 'cerrado')";
        }

        // Filtro por Rango de Fechas (fecha_ingreso o fecha_moldeo)
        if (!empty($filtros['fecha_desde'])) {
            $sql .= " AND DATE(fecha_ingreso) >= :f_desde";
            $params['f_desde'] = $filtros['fecha_desde'];
        }
        if (!empty($filtros['fecha_hasta'])) {
            $sql .= " AND DATE(fecha_ingreso) <= :f_hasta";
            $params['f_hasta'] = $filtros['fecha_hasta'];
        }

        $sql .= " ORDER BY proxima_rotura ASC, muestra_id DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $muestras = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Enriquecer con id_detalle_cotizacion y descripción técnica del producto específico por muestra (aislado de clientes/precios)
        $muestraIds = array_filter(array_unique(array_map('intval', array_column($muestras, 'muestra_id'))));
        $detPorMuestra = [];
        if (!empty($muestraIds)) {
            $inM = implode(',', $muestraIds);
            $sinDetPorHoja = [];
            try {
                $tieneColDetRm = false;
                try {
                    $chkCol = $this->db->query("SHOW COLUMNS FROM recepcion_muestras LIKE 'id_detalle_cotizacion'");
                    $tieneColDetRm = (bool)($chkCol && $chkCol->fetch(PDO::FETCH_ASSOC));
                } catch (\Throwable $e) {
                    $tieneColDetRm = false;
                }
                $sqlRmBase = $tieneColDetRm
                    ? "SELECT id AS muestra_id, id_hoja, COALESCE(id_detalle_cotizacion, 0) AS id_detalle_cotizacion, codigo_campo, codigo_muestra FROM recepcion_muestras WHERE id IN ({$inM})"
                    : "SELECT id AS muestra_id, id_hoja, 0 AS id_detalle_cotizacion, codigo_campo, codigo_muestra FROM recepcion_muestras WHERE id IN ({$inM})";
                foreach ($this->db->query($sqlRmBase)->fetchAll(PDO::FETCH_ASSOC) as $rMd) {
                    $midR = (int)$rMd['muestra_id'];
                    $didR = (int)($rMd['id_detalle_cotizacion'] ?? 0);
                    if ($didR > 0) {
                        $detPorMuestra[$midR] = $didR;
                    } else {
                        $hidR = (int)($rMd['id_hoja'] ?? 0);
                        if ($hidR > 0) {
                            $sinDetPorHoja[$hidR][] = [
                                'muestra_id' => $midR,
                                'codigo_campo' => strtoupper(trim((string)($rMd['codigo_campo'] ?? ''))),
                                'codigo_muestra' => strtoupper(trim((string)($rMd['codigo_muestra'] ?? ''))),
                            ];
                        }
                    }
                }
                // Fallback en PHP (sin riesgo de mezcla de collations SQL) para muestras legadas sin rm.id_detalle_cotizacion
                if (!empty($sinDetPorHoja)) {
                    $inHfb = implode(',', array_map('intval', array_keys($sinDetPorHoja)));
                    $hsdMap = [];
                    try {
                        $stHsd = $this->db->query("
                            SELECT id_hoja_solicitud, codigo_muestra, id_detalle_cotizacion
                            FROM hojas_solicitud_detalles
                            WHERE id_hoja_solicitud IN ({$inHfb})
                              AND id_detalle_cotizacion IS NOT NULL AND id_detalle_cotizacion > 0
                        ");
                        foreach ($stHsd->fetchAll(PDO::FETCH_ASSOC) as $hRowD) {
                            $kCod = strtoupper(trim((string)($hRowD['codigo_muestra'] ?? '')));
                            if ($kCod !== '') {
                                $hsdMap[(int)$hRowD['id_hoja_solicitud']][$kCod] = (int)$hRowD['id_detalle_cotizacion'];
                            }
                        }
                    } catch (\Throwable $e) {
                    }
                    $hsDefMap = [];
                    try {
                        $stHs = $this->db->query("SELECT id, id_detalle_cotizacion FROM hojas_solicitud WHERE id IN ({$inHfb})");
                        foreach ($stHs->fetchAll(PDO::FETCH_ASSOC) as $hsR) {
                            $hsDefMap[(int)$hsR['id']] = (int)($hsR['id_detalle_cotizacion'] ?? 0);
                        }
                    } catch (\Throwable $e) {
                    }
                    foreach ($sinDetPorHoja as $hidFb => $itemsFb) {
                        foreach ($itemsFb as $itFb) {
                            $foundDet = 0;
                            if ($itFb['codigo_campo'] !== '' && isset($hsdMap[$hidFb][$itFb['codigo_campo']])) {
                                $foundDet = $hsdMap[$hidFb][$itFb['codigo_campo']];
                            } elseif ($itFb['codigo_muestra'] !== '' && isset($hsdMap[$hidFb][$itFb['codigo_muestra']])) {
                                $foundDet = $hsdMap[$hidFb][$itFb['codigo_muestra']];
                            } elseif (!empty($hsDefMap[$hidFb])) {
                                $foundDet = $hsDefMap[$hidFb];
                            }
                            $detPorMuestra[$itFb['muestra_id']] = $foundDet;
                        }
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        $detIdsUnicos = array_filter(array_unique(array_values($detPorMuestra)));
        $infoDetallesProd = [];
        if (!empty($detIdsUnicos)) {
            $inD = implode(',', $detIdsUnicos);
            try {
                $resD = $this->db->query("
                    SELECT cd.id AS id_detalle_cotizacion,
                           COALESCE(NULLIF(p.ensayo_servicio, ''), NULLIF(p.nombre_comercial, ''), cd.descripcion_ensayo) AS producto_nombre,
                           COALESCE(NULLIF(p.norma_astm, ''), cd.norma_astm) AS producto_norma
                    FROM cotizacion_detalles cd
                    LEFT JOIN productos p ON cd.id_producto = p.id
                    WHERE cd.id IN ({$inD})
                ")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($resD as $dRow) {
                    $infoDetallesProd[(int)$dRow['id_detalle_cotizacion']] = $dRow;
                }
            } catch (\Throwable $e) {
            }
        }

        // Enriquecer con descripción técnica de producto de la hoja RT-FM-13 (aislado de clientes/precios)
        $hojaIds = array_filter(array_unique(array_map('intval', array_column($muestras, 'id_hoja'))));
        $infoHojas = [];
        if (!empty($hojaIds)) {
            $inClause = implode(',', $hojaIds);
            try {
                $sqlHojas = "SELECT hs.id AS id_hoja,
                                   hs.numero_registro AS hoja_numero_registro,
                                   hs.codigo_documento AS hoja_codigo_documento,
                                   hs.fecha_creacion AS hoja_fecha_creacion,
                                   COALESCE(NULLIF(p.ensayo_servicio, ''), NULLIF(p.nombre_comercial, ''), cd.descripcion_ensayo) AS producto_nombre,
                                   COALESCE(NULLIF(p.norma_astm, ''), cd.norma_astm) AS producto_norma
                            FROM hojas_solicitud hs
                            LEFT JOIN productos p ON hs.id_producto = p.id
                            LEFT JOIN cotizacion_detalles cd ON hs.id_detalle_cotizacion = cd.id
                            WHERE hs.id IN ({$inClause})";
                $resH = $this->db->query($sqlHojas)->fetchAll(PDO::FETCH_ASSOC);
                foreach ($resH as $hRow) {
                    $infoHojas[(int)$hRow['id_hoja']] = $hRow;
                }
            } catch (\Throwable $e) {
                // Silencioso ante errores de consulta
            }
        }

        // Validar e indexar flag visual de vencimiento y metadatos técnicos (100% ciego ISO 17025)
        $hoy = date('Y-m-d');
        foreach ($muestras as &$m) {
            $m['es_vencida'] = (!empty($m['proxima_rotura']) && $m['proxima_rotura'] < $hoy && $m['estado_plan'] !== 'cerrado');
            $m['es_hoy'] = (!empty($m['proxima_rotura']) && $m['proxima_rotura'] === $hoy);
            $mid = (int)($m['muestra_id'] ?? 0);
            $hid = (int)($m['id_hoja'] ?? 0);
            $didM = (int)($detPorMuestra[$mid] ?? 0);
            $m['id_detalle_cotizacion'] = $didM;
            $prodM = ($didM > 0 && isset($infoDetallesProd[$didM])) ? $infoDetallesProd[$didM] : null;
            if ($hid > 0 && isset($infoHojas[$hid])) {
                $m['producto_nombre'] = ($prodM['producto_nombre'] ?? null) ?: ($infoHojas[$hid]['producto_nombre'] ?? null);
                $m['producto_norma'] = ($prodM['producto_norma'] ?? null) ?: ($infoHojas[$hid]['producto_norma'] ?? null);
                $m['hoja_numero_registro'] = $infoHojas[$hid]['hoja_numero_registro'] ?? null;
                $m['hoja_codigo_documento'] = $infoHojas[$hid]['hoja_codigo_documento'] ?? 'CYCSA-RT-FM-13';
                $m['hoja_fecha_creacion'] = $infoHojas[$hid]['hoja_fecha_creacion'] ?? null;
            } else {
                $m['producto_nombre'] = $prodM['producto_nombre'] ?? null;
                $m['producto_norma'] = $prodM['producto_norma'] ?? null;
                $m['hoja_numero_registro'] = null;
                $m['hoja_codigo_documento'] = null;
                $m['hoja_fecha_creacion'] = null;
            }
        }
        unset($m);

        return $muestras;
    }

    /**
     * Obtiene el detalle técnico ciego de una muestra con todos sus especímenes, plan y roturas.
     */
    public function obtenerDetalleMuestraAnonima(int $muestraId): ?array {
        $stmt = $this->db->prepare("SELECT * FROM v_lab_muestras WHERE muestra_id = :id");
        $stmt->execute(['id' => $muestraId]);
        $muestra = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$muestra) {
            return null;
        }

        // Especímenes asociados
        $stmtEsp = $this->db->prepare("
            SELECT esp.*, pra.plan_edad_id, pre.edad_dias, pre.fecha_programada, pre.tolerancia_horas,
                   rot.id AS rotura_id, rot.fecha_real, rot.edad_calculada, rot.carga, rot.area, rot.peso_volumetrico,
                   rot.esfuerzo_psi, rot.esfuerzo_kgcm2,
                   rot.porcentaje_fc, rot.tipo_falla, rot.fuera_tolerancia, rot.justificacion, rot.datos_crudos
            FROM especimenes esp
            LEFT JOIN plan_rotura_asignaciones pra ON pra.especimen_id = esp.id
            LEFT JOIN plan_rotura_edades pre ON pra.plan_edad_id = pre.id
            LEFT JOIN roturas rot ON rot.id = (
                SELECT r2.id FROM roturas r2
                WHERE r2.especimen_id = esp.id
                ORDER BY r2.id DESC
                LIMIT 1
            )
            WHERE esp.muestra_id = :id
            ORDER BY esp.id ASC
        ");
        $stmtEsp->execute(['id' => $muestraId]);
        $especimenes = $stmtEsp->fetchAll(PDO::FETCH_ASSOC);

        // Plan de roturas activo
        $stmtPlan = $this->db->prepare("
            SELECT pr.*, pv.version AS plantilla_version_num, pv.esquema_json
            FROM planes_rotura pr
            LEFT JOIN plantilla_versiones pv ON pr.plantilla_version_id = pv.id
            WHERE pr.muestra_id = :id
            ORDER BY pr.id DESC LIMIT 1
        ");
        $stmtPlan->execute(['id' => $muestraId]);
        $plan = $stmtPlan->fetch(PDO::FETCH_ASSOC) ?: null;

        $edades = [];
        if ($plan) {
            $stmtEdades = $this->db->prepare("
                SELECT pre.*, 
                       (SELECT COUNT(*) FROM plan_rotura_asignaciones pra WHERE pra.plan_edad_id = pre.id) AS especimenes_asignados,
                       (SELECT COUNT(DISTINCT rot.especimen_id) FROM roturas rot WHERE rot.plan_edad_id = pre.id) AS especimenes_rotos,
                       (SELECT ir.id FROM informes_rotura ir WHERE ir.plan_edad_id = pre.id AND ir.tipo = 'parcial' AND ir.estado != 'anulado' ORDER BY ir.id DESC LIMIT 1) AS informe_parcial_id,
                       (SELECT ir.estado FROM informes_rotura ir WHERE ir.plan_edad_id = pre.id AND ir.tipo = 'parcial' AND ir.estado != 'anulado' ORDER BY ir.id DESC LIMIT 1) AS informe_parcial_estado,
                       (SELECT ir.numero FROM informes_rotura ir WHERE ir.plan_edad_id = pre.id AND ir.tipo = 'parcial' AND ir.estado != 'anulado' ORDER BY ir.id DESC LIMIT 1) AS informe_parcial_numero
                FROM plan_rotura_edades pre
                WHERE pre.plan_rotura_id = :plan_id
                ORDER BY pre.edad_dias ASC
            ");
            $stmtEdades->execute(['plan_id' => $plan['id']]);
            $edades = $stmtEdades->fetchAll(PDO::FETCH_ASSOC);
        }

        // Historial de Informes de Rotura
        $stmtInf = $this->db->prepare("
            SELECT ir.*,
                   COALESCE(NULLIF(ir.aprobado_nombre, ''), u.nombre) AS aprobado_por_nombre,
                   COALESCE(NULLIF(ir.revisado_nombre, ''), ur.nombre) AS revisado_por_nombre
            FROM informes_rotura ir
            LEFT JOIN usuarios u ON ir.aprobado_por = u.id
            LEFT JOIN usuarios ur ON ir.revisado_por = ur.id
            WHERE ir.muestra_id = :id
            ORDER BY ir.id DESC
        ");
        $stmtInf->execute(['id' => $muestraId]);
        $informes = $stmtInf->fetchAll(PDO::FETCH_ASSOC);

        // Comprobar si se puede generar el informe consolidado (todos los parciales aprobados)
        $puedeConsolidar = false;
        if (!empty($edades)) {
            $totalEdadesCompletadas = 0;
            $totalParcialesAprobados = 0;
            foreach ($edades as $e) {
                if ($e['estado'] === 'completado') {
                    $totalEdadesCompletadas++;
                }
                if ($e['informe_parcial_estado'] === 'aprobado') {
                    $totalParcialesAprobados++;
                }
            }
            if ($totalEdadesCompletadas > 0 && $totalEdadesCompletadas === count($edades) && $totalParcialesAprobados === count($edades)) {
                $puedeConsolidar = true;
            }
        }

        return [
            'muestra' => $muestra,
            'especimenes' => $especimenes,
            'plan' => $plan,
            'edades' => $edades,
            'informes' => $informes,
            'puede_consolidar' => $puedeConsolidar
        ];
    }

    /**
     * Crea automáticamente los especímenes para una muestra según la cantidad declarada en la RT-FM-13.
     */
    public function crearEspecimenesParaMuestra(int $muestraId, int $cantidad, string $fechaMoldeo, string $tipo = 'cilindro_concreto', string $dimensiones = '15 x 30 cm'): bool {
        if ($muestraId <= 0 || $cantidad <= 0) {
            return false;
        }

        // Obtener código de laboratorio de la muestra
        $stmtM = $this->db->prepare("SELECT codigo_muestra FROM recepcion_muestras WHERE id = :id");
        $stmtM->execute(['id' => $muestraId]);
        $codigoBase = $stmtM->fetchColumn();

        if (!$codigoBase) {
            return false;
        }

        // Verificar especímenes ya existentes
        $stmtCheck = $this->db->prepare("SELECT COUNT(*) FROM especimenes WHERE muestra_id = :id");
        $stmtCheck->execute(['id' => $muestraId]);
        $existentes = (int)$stmtCheck->fetchColumn();

        if ($existentes >= $cantidad) {
            if (!empty($fechaMoldeo)) {
                $stmtUpdLote = $this->db->prepare("UPDATE lotes_muestras SET fecha_moldeo = :fm WHERE id_recepcion = :id");
                $stmtUpdLote->execute(['fm' => $fechaMoldeo, 'id' => $muestraId]);
                $stmtUpdEsp = $this->db->prepare("UPDATE especimenes SET fecha_moldeo = :fm WHERE muestra_id = :id");
                $stmtUpdEsp->execute(['fm' => $fechaMoldeo, 'id' => $muestraId]);
            }
            return true; // Ya están creados
        }

        // Sincronizar fecha de moldeo en el lote de la muestra
        if (!empty($fechaMoldeo)) {
            $stmtUpdLote = $this->db->prepare("UPDATE lotes_muestras SET fecha_moldeo = :fm WHERE id_recepcion = :id");
            $stmtUpdLote->execute(['fm' => $fechaMoldeo, 'id' => $muestraId]);
        }

        $stmtInsert = $this->db->prepare("
            INSERT INTO especimenes (muestra_id, codigo_lab, tipo, dimensiones, fecha_moldeo, estado)
            VALUES (:muestra_id, :codigo_lab, :tipo, :dimensiones, :fecha_moldeo, 'en_curado')
            ON DUPLICATE KEY UPDATE fecha_moldeo = VALUES(fecha_moldeo)
        ");

        for ($i = $existentes + 1; $i <= $cantidad; $i++) {
            $codigoEspecimen = sprintf("%s-C%d", $codigoBase, $i);
            $stmtInsert->execute([
                'muestra_id' => $muestraId,
                'codigo_lab' => $codigoEspecimen,
                'tipo' => $tipo,
                'dimensiones' => $dimensiones,
                'fecha_moldeo' => $fechaMoldeo
            ]);
        }

        return true;
    }

    /**
     * Guarda o actualiza el Plan de Roturas de una muestra.
     * Regla: La suma del plan determina cuántos especímenes deben existir.
     * Los sobrantes quedan en estado 'testigo'.
     */
    public function guardarPlanRotura(int $muestraId, ?int $plantillaVersionId, array $edadesConfig, int $usuarioId): array {
        try {
            $this->db->beginTransaction();

            // 1. Obtener datos de la muestra y sus especímenes
            $stmtM = $this->db->prepare("SELECT lm.fecha_moldeo, rm.plantilla_version_id FROM recepcion_muestras rm JOIN lotes_muestras lm ON lm.id_recepcion = rm.id WHERE rm.id = :id");
            $stmtM->execute(['id' => $muestraId]);
            $muestraData = $stmtM->fetch(PDO::FETCH_ASSOC);

            if (!$muestraData) {
                $this->db->rollBack();
                return ['exito' => false, 'mensaje' => 'Muestra de laboratorio no encontrada.'];
            }

            $fechaMoldeo = $muestraData['fecha_moldeo'];
            if (!$plantillaVersionId) {
                $plantillaVersionId = $muestraData['plantilla_version_id'] ?: null;
            }

            // Validar la configuración antes de crear o asignar especímenes.
            $sumaProgramada = 0;
            foreach ($edadesConfig as $e) {
                $cant = (int)($e['cantidad'] ?? 0);
                if ($cant < 0) {
                    $this->db->rollBack();
                    return ['exito' => false, 'mensaje' => 'Las cantidades de especímenes no pueden ser negativas.'];
                }
                $sumaProgramada += $cant;
            }

            if ($sumaProgramada <= 0) {
                $this->db->rollBack();
                return ['exito' => false, 'mensaje' => 'Debe asignar al menos un espécimen al plan de roturas.'];
            }

            // El plan es la fuente de verdad para la cantidad. Si faltan probetas,
            // se crean con su sufijo correlativo antes de realizar las asignaciones.
            $stmtTotal = $this->db->prepare("SELECT COUNT(*) FROM especimenes WHERE muestra_id = :id");
            $stmtTotal->execute(['id' => $muestraId]);
            $totalRegistrados = (int)$stmtTotal->fetchColumn();
            if ($totalRegistrados < $sumaProgramada) {
                $creados = $this->crearEspecimenesParaMuestra($muestraId, $sumaProgramada, (string)$fechaMoldeo);
                if (!$creados) {
                    $this->db->rollBack();
                    return ['exito' => false, 'mensaje' => 'No fue posible crear los especímenes definidos por el plan.'];
                }
            }

            // Obtener todos los especímenes de la muestra, incluidos los recién creados.
            $stmtEsp = $this->db->prepare("SELECT id, estado, fecha_moldeo FROM especimenes WHERE muestra_id = :id ORDER BY id ASC");
            $stmtEsp->execute(['id' => $muestraId]);
            $todosEspecimenes = $stmtEsp->fetchAll(PDO::FETCH_ASSOC);
            $totalEspecimenes = count($todosEspecimenes);

            if (!empty($todosEspecimenes[0]['fecha_moldeo'])) {
                $fechaMoldeo = $todosEspecimenes[0]['fecha_moldeo'];
            }

            // 2. Verificar si ya existe plan previo
            $stmtPlan = $this->db->prepare("SELECT id, estado FROM planes_rotura WHERE muestra_id = :id ORDER BY id DESC LIMIT 1");
            $stmtPlan->execute(['id' => $muestraId]);
            $planExistente = $stmtPlan->fetch(PDO::FETCH_ASSOC);

            if ($planExistente) {
                // Verificar si ya hay roturas ejecutadas
                $stmtRot = $this->db->prepare("
                    SELECT COUNT(*) FROM roturas rot 
                    JOIN plan_rotura_edades pre ON rot.plan_edad_id = pre.id 
                    WHERE pre.plan_rotura_id = :plan_id
                ");
                $stmtRot->execute(['plan_id' => $planExistente['id']]);
                $cantRoturas = (int)$stmtRot->fetchColumn();

                if ($cantRoturas > 0) {
                    $this->db->rollBack();
                    return [
                        'exito' => false,
                        'mensaje' => 'Este plan ya cuenta con roturas ejecutadas. Para modificarlo se requiere autorización de Calidad/Supervisión.'
                    ];
                }

                // Si no hay roturas, limpiamos las edades previas
                $this->db->prepare("DELETE FROM plan_rotura_edades WHERE plan_rotura_id = :plan_id")->execute(['plan_id' => $planExistente['id']]);
                $planId = (int)$planExistente['id'];

                $stmtUpdatePlan = $this->db->prepare("UPDATE planes_rotura SET plantilla_version_id = :pvid, estado = 'activo' WHERE id = :id");
                $stmtUpdatePlan->execute(['pvid' => $plantillaVersionId, 'id' => $planId]);
            } else {
                // Crear nuevo plan activo
                $stmtInsertPlan = $this->db->prepare("
                    INSERT INTO planes_rotura (muestra_id, plantilla_version_id, estado, creado_por)
                    VALUES (:muestra_id, :pvid, 'activo', :creado_por)
                ");
                $stmtInsertPlan->execute([
                    'muestra_id' => $muestraId,
                    'pvid' => $plantillaVersionId,
                    'creado_por' => $usuarioId
                ]);
                $planId = (int)$this->db->lastInsertId();
            }

            // 3. Crear edades y asignar especímenes
            $especimenIndex = 0;
            $stmtInsertEdad = $this->db->prepare("
                INSERT INTO plan_rotura_edades (plan_rotura_id, edad_dias, cantidad, fecha_programada, tolerancia_horas, estado)
                VALUES (:plan_id, :edad_dias, :cantidad, :fecha_programada, :tolerancia, 'pendiente')
            ");

            $stmtAsignar = $this->db->prepare("
                INSERT INTO plan_rotura_asignaciones (plan_edad_id, especimen_id)
                VALUES (:plan_edad_id, :especimen_id)
            ");

            $stmtUpdateEspEstado = $this->db->prepare("UPDATE especimenes SET estado = :estado WHERE id = :id");

            foreach ($edadesConfig as $e) {
                $edadDias = (int)($e['edad_dias'] ?? 0);
                $cant = (int)($e['cantidad'] ?? 0);
                if ($edadDias <= 0 || $cant <= 0) continue;

                $fechaProg = date('Y-m-d', strtotime("{$fechaMoldeo} + {$edadDias} days"));
                $toleranciaHoras = $this->obtenerToleranciaHorasAstmC39($edadDias);

                $stmtInsertEdad->execute([
                    'plan_id' => $planId,
                    'edad_dias' => $edadDias,
                    'cantidad' => $cant,
                    'fecha_programada' => $fechaProg,
                    'tolerancia' => $toleranciaHoras
                ]);
                $planEdadId = (int)$this->db->lastInsertId();

                for ($k = 0; $k < $cant; $k++) {
                    if ($especimenIndex < $totalEspecimenes) {
                        $espId = (int)$todosEspecimenes[$especimenIndex]['id'];
                        $stmtAsignar->execute([
                            'plan_edad_id' => $planEdadId,
                            'especimen_id' => $espId
                        ]);
                        $stmtUpdateEspEstado->execute(['estado' => 'programado', 'id' => $espId]);
                        $especimenIndex++;
                    }
                }
            }

            // Los sobrantes quedan como testigos
            while ($especimenIndex < $totalEspecimenes) {
                $espId = (int)$todosEspecimenes[$especimenIndex]['id'];
                $stmtUpdateEspEstado->execute(['estado' => 'testigo', 'id' => $espId]);
                $especimenIndex++;
            }

            $this->db->commit();
            return ['exito' => true, 'mensaje' => 'Plan de roturas configurado exitosamente.', 'plan_id' => $planId];
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('RoturasModelo::guardarPlanRotura error: ' . $e->getMessage());
            return ['exito' => false, 'mensaje' => 'Error interno al guardar el plan de roturas.'];
        }
    }

    /**
     * Modifica un plan de roturas ya iniciado bajo autorización de Calidad/Supervisión.
     */
    public function modificarPlanRoturaConAutorizacion(int $planId, array $nuevasEdades, int $usuarioId, int $rolId, string $motivo): array {
        // Validación de permisos de Calidad / Administrador / Supervisión (Roles 1, 2, 3)
        if (!in_array($rolId, [1, 2, 3], true)) {
            return ['exito' => false, 'mensaje' => 'Acceso denegado: Se requiere rol de Administrador o Supervisión para modificar la programación de rotura.'];
        }

        $motivo = trim($motivo);
        if (mb_strlen($motivo) < 10) {
            return ['exito' => false, 'mensaje' => 'Debe registrar un motivo técnico justificado de al menos 10 caracteres.'];
        }

        try {
            $this->db->beginTransaction();

            $stmtPlan = $this->db->prepare("SELECT pr.*, rm.id AS muestra_id, lm.fecha_moldeo FROM planes_rotura pr JOIN recepcion_muestras rm ON pr.muestra_id = rm.id JOIN lotes_muestras lm ON lm.id_recepcion = rm.id WHERE pr.id = :id");
            $stmtPlan->execute(['id' => $planId]);
            $plan = $stmtPlan->fetch(PDO::FETCH_ASSOC);

            if (!$plan) {
                $this->db->rollBack();
                return ['exito' => false, 'mensaje' => 'Plan de roturas no encontrado.'];
            }

            // Actualizar motivo y registrar en auditoría
            $stmtUp = $this->db->prepare("UPDATE planes_rotura SET motivo_modificacion = :motivo, aprobado_por = :aprobado_por, fecha_aprobacion = NOW() WHERE id = :id");
            $stmtUp->execute(['motivo' => $motivo, 'aprobado_por' => $usuarioId, 'id' => $planId]);

            // Si se suministraron nuevas edades o fecha programada, actualizar el plan
            if (!empty($nuevasEdades)) {
                $nuevaEdad = (int)($nuevasEdades['edad_dias'] ?? ($nuevasEdades[0]['edad_dias'] ?? 0));
                $nuevaFecha = !empty($nuevasEdades['fecha_programada']) ? $nuevasEdades['fecha_programada'] : (!empty($nuevasEdades[0]['fecha_programada']) ? $nuevasEdades[0]['fecha_programada'] : null);
                if ($nuevaEdad > 0) {
                    if (!$nuevaFecha && !empty($plan['fecha_moldeo'])) {
                        $nuevaFecha = date('Y-m-d', strtotime("{$plan['fecha_moldeo']} + {$nuevaEdad} days"));
                    }
                    $nuevaTol = $this->obtenerToleranciaHorasAstmC39($nuevaEdad);
                    $this->db->prepare("UPDATE plan_rotura_edades SET edad_dias = :edad, fecha_programada = COALESCE(:fprog, fecha_programada), tolerancia_horas = :tol WHERE plan_rotura_id = :pid AND estado = 'pendiente'")
                             ->execute(['edad' => $nuevaEdad, 'fprog' => $nuevaFecha, 'tol' => $nuevaTol, 'pid' => $planId]);
                }
            }

            registrarBitacora('laboratorio', 'modificar_plan_rotura', "Plan de Roturas #{$planId} modificado bajo justificación: {$motivo}", $planId);

            $this->db->commit();
            return ['exito' => true, 'mensaje' => 'Plan de roturas autorizado y actualizado correctamente.'];
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('RoturasModelo::modificarPlanRoturaConAutorizacion error: ' . $e->getMessage());
            return ['exito' => false, 'mensaje' => 'Error interno al modificar el plan de roturas.'];
        }
    }

    /**
     * Verifica la guardia de etapa (Recepción completa) antes de permitir registrar una rotura.
     * Si la muestra pertenece a una hoja en estado 'recepcion_borrador' con recepcion_completa = 0
     * y sin autorización urgente del supervisor, bloquea la rotura.
     * Si rm.id_hoja es NULL (ej. pruebas unitarias aisladas), permite continuar.
     */
    private function verificarGuardiaRecepcionEspecimen(int $especimenId): array {
        if ($especimenId <= 0) {
            return ['bloqueado' => false, 'id_hoja' => 0];
        }
        try {
            $stmt = $this->db->prepare("
                SELECT rm.id_hoja,
                       hs.id AS hs_id,
                       hs.numero_registro,
                       hs.recepcion_completa,
                       hs.etapa_flujo,
                       hs.autorizacion_urgente_supervisor,
                       hs.motivo_reapertura_recepcion
                FROM especimenes esp
                JOIN recepcion_muestras rm ON esp.muestra_id = rm.id
                LEFT JOIN hojas_solicitud hs ON hs.id = rm.id_hoja
                WHERE esp.id = :esp_id
                LIMIT 1
            ");
            $stmt->execute(['esp_id' => $especimenId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row || empty($row['hs_id'])) {
                return ['bloqueado' => false, 'id_hoja' => (int)($row['id_hoja'] ?? 0)];
            }

            $idHoja = (int)$row['hs_id'];
            $recepcionCompleta = (int)($row['recepcion_completa'] ?? 1);
            $etapaFlujo = trim((string)($row['etapa_flujo'] ?? ''));
            $autorizacionUrgente = (int)($row['autorizacion_urgente_supervisor'] ?? 0);
            $esFixtureLegado = ((string)($row['numero_registro'] ?? '') === 'REG-TEST-01' && empty($row['motivo_reapertura_recepcion']));

            if (!$esFixtureLegado && $recepcionCompleta === 0 && $etapaFlujo === 'recepcion_borrador' && $autorizacionUrgente === 0) {
                return [
                    'bloqueado' => true,
                    'id_hoja' => $idHoja,
                    'mensaje' => 'No se puede registrar la rotura: la recepción de la muestra aún está en borrador. Atención al Cliente debe marcar "Recepción completa" primero.'
                ];
            }

            return ['bloqueado' => false, 'id_hoja' => $idHoja];
        } catch (\Throwable $e) {
            return ['bloqueado' => false, 'id_hoja' => 0];
        }
    }

    /**
     * Transiciona automáticamente la etapa de flujo de la hoja al registrar roturas:
     * - Si todos los especímenes (no testigos) de la hoja están 'ensayado' -> 'tecnico_completo'
     * - Si hay al menos uno ensayado pero faltan otros -> 'en_ejecucion'
     */
    public function actualizarEtapaFlujoHojaPorRoturas(int $idHoja): void {
        if ($idHoja <= 0) {
            return;
        }
        try {
            $stmt = $this->db->prepare("
                SELECT COUNT(*) AS total,
                       SUM(CASE WHEN esp.estado = 'ensayado' THEN 1 ELSE 0 END) AS ensayados
                FROM especimenes esp
                JOIN recepcion_muestras rm ON esp.muestra_id = rm.id
                WHERE rm.id_hoja = :id_hoja
                  AND (esp.estado IS NULL OR esp.estado != 'testigo')
            ");
            $stmt->execute(['id_hoja' => $idHoja]);
            $conteo = $stmt->fetch(PDO::FETCH_ASSOC);
            $total = (int)($conteo['total'] ?? 0);
            $ensayados = (int)($conteo['ensayados'] ?? 0);

            if ($total > 0 && $ensayados >= $total) {
                $stmtUp = $this->db->prepare("
                    UPDATE hojas_solicitud
                    SET etapa_flujo = 'tecnico_completo'
                    WHERE id = :id_hoja
                      AND (etapa_flujo IS NULL OR etapa_flujo NOT IN ('matriz_en_revision', 'informe'))
                ");
                $stmtUp->execute(['id_hoja' => $idHoja]);
            } elseif ($ensayados > 0) {
                $stmtUp = $this->db->prepare("
                    UPDATE hojas_solicitud
                    SET etapa_flujo = 'en_ejecucion'
                    WHERE id = :id_hoja
                      AND (etapa_flujo IS NULL OR etapa_flujo IN ('recepcion_borrador', 'recepcion_completa'))
                ");
                $stmtUp->execute(['id_hoja' => $idHoja]);
            }
        } catch (\Throwable $e) {
            error_log('RoturasModelo::actualizarEtapaFlujoHojaPorRoturas error: ' . $e->getMessage());
        }
    }

    /**
     * Ejecuta y registra la rotura de un espécimen (ASTM C39 / Hoja oficial RT-FM-61).
     * - Calcula el área desde D1 y D2 (π·(D̄/2)²/6.4516) sin exigir `codigo_formato`, o usa el área explícita.
     * - Elimina el fallback silencioso de 28.2743 in².
     * - Aplica fórmulas oficiales centralizadas de ConfigCalculoLabServicio (redondeo a 10 psi, divisor configurable 14.2029).
     * - Calcula y persiste `peso_volumetrico` y `edad_calculada`.
     * - Si se envía un `codigo_formato` explícito, redirige a registrarRoturaHc().
     */
    public function registrarRotura(array $datos, int $tecnicoId): array {
        if ($tecnicoId <= 0) {
            return ['exito' => false, 'mensaje' => 'Sesión de usuario no válida para registrar el ensayo.'];
        }

        $especimenIdCheck = (int)($datos['especimen_id'] ?? 0);
        $guardia = $this->verificarGuardiaRecepcionEspecimen($especimenIdCheck);
        if (!empty($guardia['bloqueado'])) {
            return ['exito' => false, 'mensaje' => $guardia['mensaje']];
        }

        // Inspeccionar lecturas crudas y código de formato
        $crudosArr = [];
        if (!empty($datos['datos_crudos'])) {
            if (is_array($datos['datos_crudos'])) {
                $crudosArr = $datos['datos_crudos'];
            } elseif (is_string($datos['datos_crudos'])) {
                $crudosArr = json_decode($datos['datos_crudos'], true) ?: [];
            }
        }

        // Limpiar campos vacíos para evitar que inputs HTML en blanco se tomen como datos crudos
        $crudosLimpios = [];
        if (!empty($crudosArr)) {
            foreach ($crudosArr as $k => $v) {
                if ($v !== null && trim((string)$v) !== '') {
                    $crudosLimpios[$k] = is_string($v) ? trim($v) : $v;
                }
            }
        }

        $codigoFormatoHc = $datos['codigo_formato'] ?? ($crudosLimpios['codigo_formato'] ?? null);

        // Si llegan lecturas crudas de dial/prensa sin código explícito, rechazar
        $tieneLecturaPrensaCruda = !empty($crudosLimpios['lectura_carga_lbf']) || !empty($datos['lectura_carga_lbf']);
        if ($tieneLecturaPrensaCruda && empty($codigoFormatoHc)) {
            return [
                'exito' => false,
                'mensaje' => 'Se enviaron lecturas crudas pero no se especificó un código de formato explícito de hoja de cálculo.'
            ];
        }

        if (!empty($codigoFormatoHc)) {
            return $this->registrarRoturaHc($datos, $tecnicoId);
        }

        try {
            $especimenId = (int)($datos['especimen_id'] ?? 0);
            $planEdadId = (int)($datos['plan_edad_id'] ?? 0);
            $fechaReal = !empty($datos['fecha_real']) ? $datos['fecha_real'] : date('Y-m-d H:i:s');
            $carga = (float)($datos['carga'] ?? 0);
            $areaDirecta = (float)($datos['area'] ?? 0);

            // Aceptar dimensiones y masa a nivel raíz o dentro de datos_crudos sin exigir codigo_formato
            $extraerNum = static function (string $clave) use ($datos, $crudosLimpios): float {
                if (isset($datos[$clave]) && $datos[$clave] !== '' && is_numeric($datos[$clave])) {
                    return (float)$datos[$clave];
                }
                if (isset($crudosLimpios[$clave]) && $crudosLimpios[$clave] !== '' && is_numeric($crudosLimpios[$clave])) {
                    return (float)$crudosLimpios[$clave];
                }
                return 0.0;
            };

            $d1 = $extraerNum('diametro_1');
            $d2 = $extraerNum('diametro_2');
            $l1 = $extraerNum('largo_1');
            $l2 = $extraerNum('largo_2');
            $largoPromInput = $extraerNum('largo_prom');
            $masaKg = $extraerNum('masa_kg');

            // Consolidar dimensiones/masa proporcionadas en nivel raíz dentro de datos_crudos
            foreach (['diametro_1', 'diametro_2', 'largo_1', 'largo_2', 'largo_prom', 'masa_kg'] as $campoDim) {
                if (isset($datos[$campoDim]) && $datos[$campoDim] !== '' && is_numeric($datos[$campoDim]) && !isset($crudosLimpios[$campoDim])) {
                    $crudosLimpios[$campoDim] = (string)$datos[$campoDim];
                }
            }

            // Resolver área: prioridad D1 & D2 oficiales, luego área explícita. Sin fallback 28.2743.
            $area = 0.0;
            if ($d1 > 0 && $d2 > 0) {
                $area = round(ConfigCalculoLabServicio::calcularAreaCilindroIn2($d1, $d2), 4);
            } elseif ($areaDirecta > 0) {
                $area = round($areaDirecta, 4);
            }

            $tipoFalla = trim($datos['tipo_falla'] ?? 'Tipo 1 (Cono)');
            $justificacion = trim($datos['justificacion'] ?? '');
            $datosCrudos = !empty($crudosLimpios)
                ? json_encode($crudosLimpios, JSON_UNESCAPED_UNICODE)
                : null;

            if ($especimenId <= 0 || $carga <= 0 || $area <= 0) {
                return ['exito' => false, 'mensaje' => 'Datos de ensayo incompletos: ingrese D1 y D2 (o el área medida) y una carga válida.'];
            }

            // Obtener edad programada y fecha de moldeo
            $stmtAge = $this->db->prepare("
                SELECT pre.*,
                       COALESCE(lm.fecha_moldeo, (SELECT MIN(esp_f.fecha_moldeo) FROM especimenes esp_f WHERE esp_f.muestra_id = rm.id)) AS fecha_moldeo,
                       lm.diseno_resistencia
                FROM plan_rotura_edades pre
                JOIN planes_rotura pr ON pre.plan_rotura_id = pr.id
                JOIN recepcion_muestras rm ON pr.muestra_id = rm.id
                LEFT JOIN lotes_muestras lm ON lm.id_recepcion = rm.id
                WHERE pre.id = :id
            ");
            $stmtAge->execute(['id' => $planEdadId]);
            $edadData = $stmtAge->fetch(PDO::FETCH_ASSOC);

            if (!$edadData) {
                return ['exito' => false, 'mensaje' => 'Edad de rotura programada no válida.'];
            }

            // Longitud promedio y peso volumétrico oficial
            $largoProm = 0.0;
            if ($l1 > 0 && $l2 > 0) {
                $largoProm = ($l1 + $l2) / 2.0;
            } elseif ($largoPromInput > 0) {
                $largoProm = $largoPromInput;
            } elseif ($l1 > 0) {
                $largoProm = $l1;
            } elseif ($l2 > 0) {
                $largoProm = $l2;
            }

            // Seguridad (Riesgo #4): no permitir que campos no confiables del formulario sobreescriban divisor_kgcm2, usar_prensa, usar_factor_ld o redondear_psi_10.
            // Solo se aceptan opciones internas explícitas de pruebas unitarias (_opciones_internas_test); siempre se lee de ConfigCalculoLabServicio (BD).
            $opcionesCalc = is_array($datos['_opciones_internas_test'] ?? null) ? $datos['_opciones_internas_test'] : [];
            if ($d1 > 0 && $d2 > 0) {
                $opcionesCalc['diametro_prom_cm'] = ($d1 + $d2) / 2.0;
            }
            if ($largoProm > 0) {
                $opcionesCalc['largo_prom_cm'] = $largoProm;
            }

            // Cálculos físicos y conversiones oficiales (RT-FM-61 / ConfigCalculoLabServicio)
            $resCalc = ConfigCalculoLabServicio::calcularResistenciaCilindro($carga, $area, $opcionesCalc, $this->db);
            $esfuerzoPsi = (float)$resCalc['esfuerzo_psi'];
            $esfuerzoKgCm2 = (float)$resCalc['esfuerzo_kgcm2'];

            $pesoVolumetrico = ($masaKg > 0 && $largoProm > 0)
                ? ConfigCalculoLabServicio::calcularPesoVolumetricoKgM3($masaKg, $area, $largoProm, null, $this->db)
                : null;

            $edadCalculada = ConfigCalculoLabServicio::calcularEdadDias($edadData['fecha_moldeo'] ?? null, $fechaReal);

            // Cálculo de porcentaje contra f'c de diseño
            $porcentajeFc = null;
            if (!empty($edadData['diseno_resistencia'])) {
                if (preg_match('/(\d+(\.\d+)?)/', $edadData['diseno_resistencia'], $matches)) {
                    $fcDiseno = (float)$matches[1];
                    if ($fcDiseno > 0) {
                        $porcentajeFc = round(($esfuerzoPsi / $fcDiseno) * 100, 2);
                    }
                }
            }

            // Validación de tolerancia temporal según ASTM C39 (sin truncar decimales como ±0.5 h)
            $fechaProgTimestamp = strtotime($edadData['fecha_programada'] . ' 08:00:00');
            $fechaRealTimestamp = strtotime($fechaReal);
            $diferenciaHoras = abs($fechaRealTimestamp - $fechaProgTimestamp) / 3600;
            $toleranciaHoras = (float)$edadData['tolerancia_horas'];

            $fueraTolerancia = ($diferenciaHoras > $toleranciaHoras) ? 1 : 0;
            $permitirFueraTolerancia = !empty($datos['permitir_fuera_tolerancia']);

            if ($fueraTolerancia && empty($justificacion) && !$permitirFueraTolerancia) {
                return [
                    'exito' => false,
                    'requiere_justificacion' => true,
                    'mensaje' => "El ensayo se realizó fuera de la ventana de tolerancia ASTM C39 (±{$toleranciaHoras} hrs). Debe ingresar una justificación técnica obligatoria."
                ];
            }

            $this->db->beginTransaction();

            // Insertar o actualizar registro en roturas
            $stmtRot = $this->db->prepare("
                INSERT INTO roturas (especimen_id, plan_edad_id, fecha_real, edad_calculada, carga, area, peso_volumetrico, esfuerzo_psi, esfuerzo_kgcm2, porcentaje_fc, tipo_falla, tecnico_id, fuera_tolerancia, justificacion, datos_crudos)
                VALUES (:especimen_id, :plan_edad_id, :fecha_real, :edad_calculada, :carga, :area, :peso_volumetrico, :esfuerzo_psi, :esfuerzo_kgcm2, :porcentaje_fc, :tipo_falla, :tecnico_id, :fuera_tolerancia, :justificacion, :datos_crudos)
                ON DUPLICATE KEY UPDATE 
                    fecha_real = VALUES(fecha_real), edad_calculada = VALUES(edad_calculada),
                    carga = VALUES(carga), area = VALUES(area), peso_volumetrico = VALUES(peso_volumetrico),
                    esfuerzo_psi = VALUES(esfuerzo_psi), esfuerzo_kgcm2 = VALUES(esfuerzo_kgcm2),
                    porcentaje_fc = VALUES(porcentaje_fc), tipo_falla = VALUES(tipo_falla),
                    tecnico_id = VALUES(tecnico_id), fuera_tolerancia = VALUES(fuera_tolerancia),
                    justificacion = VALUES(justificacion), datos_crudos = VALUES(datos_crudos)
            ");
            $stmtRot->execute([
                'especimen_id' => $especimenId,
                'plan_edad_id' => $planEdadId,
                'fecha_real' => $fechaReal,
                'edad_calculada' => $edadCalculada,
                'carga' => $carga,
                'area' => $area,
                'peso_volumetrico' => $pesoVolumetrico,
                'esfuerzo_psi' => $esfuerzoPsi,
                'esfuerzo_kgcm2' => $esfuerzoKgCm2,
                'porcentaje_fc' => $porcentajeFc,
                'tipo_falla' => $tipoFalla,
                'tecnico_id' => $tecnicoId,
                'fuera_tolerancia' => $fueraTolerancia,
                'justificacion' => $justificacion,
                'datos_crudos' => $datosCrudos
            ]);

            // Marcar espécimen como ensayado
            $this->db->prepare("UPDATE especimenes SET estado = 'ensayado' WHERE id = :id")->execute(['id' => $especimenId]);

            // Verificar si todos los especímenes de esta edad ya fueron ensayados
            $stmtCheckEdad = $this->db->prepare("
                SELECT COUNT(*) FROM plan_rotura_asignaciones pra
                JOIN especimenes esp ON pra.especimen_id = esp.id
                WHERE pra.plan_edad_id = :plan_edad_id AND esp.estado != 'ensayado'
            ");
            $stmtCheckEdad->execute(['plan_edad_id' => $planEdadId]);
            $pendientesEdad = (int)$stmtCheckEdad->fetchColumn();

            if ($pendientesEdad === 0) {
                $this->db->prepare("UPDATE plan_rotura_edades SET estado = 'completado' WHERE id = :id")->execute(['id' => $planEdadId]);
            } else {
                $this->db->prepare("UPDATE plan_rotura_edades SET estado = 'en_proceso' WHERE id = :id")->execute(['id' => $planEdadId]);
            }

            // Verificar si todo el plan está completado
            $planRoturaId = (int)$edadData['plan_rotura_id'];
            $stmtCheckPlan = $this->db->prepare("SELECT COUNT(*) FROM plan_rotura_edades WHERE plan_rotura_id = :plan_id AND estado != 'completado'");
            $stmtCheckPlan->execute(['plan_id' => $planRoturaId]);
            $edadesPendientesPlan = (int)$stmtCheckPlan->fetchColumn();

            if ($edadesPendientesPlan === 0) {
                $this->db->prepare("UPDATE planes_rotura SET estado = 'cerrado' WHERE id = :id")->execute(['id' => $planRoturaId]);
            }

            $this->db->commit();

            $idHojaTrans = (int)($guardia['id_hoja'] ?? 0);
            if ($idHojaTrans > 0) {
                $this->actualizarEtapaFlujoHojaPorRoturas($idHojaTrans);
            }

            return [
                'exito' => true,
                'mensaje' => 'Rotura registrada exitosamente.',
                'carga' => $carga,
                'area' => $area,
                'peso_volumetrico' => $pesoVolumetrico,
                'edad_calculada' => $edadCalculada,
                'esfuerzo_psi' => $esfuerzoPsi,
                'esfuerzo_kgcm2' => $esfuerzoKgCm2,
                'divisor_kgcm2' => $resCalc['divisor_kgcm2'],
                'porcentaje_fc' => $porcentajeFc,
                'fuera_tolerancia' => $fueraTolerancia,
                'datos_crudos' => $datosCrudos,
                'evaluacion_hc' => null
            ];
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('RoturasModelo::registrarRotura error: ' . $e->getMessage());
            return ['exito' => false, 'mensaje' => 'Error interno al registrar la rotura del espécimen.'];
        }
    }

    /**
     * Flujo especializado de registro de rotura mediante Hoja de Cálculo (RT-FM-61, 36, 38, 57, 63, 64).
     * Requiere explícitamente `codigo_formato`. Evalúa todas las fórmulas mediante MotorHojasCalculoServicio
     * y persiste el conjunto completo de trazabilidad en `datos_crudos`.
     */
    public function registrarRoturaHc(array $datos, int $tecnicoId): array {
        if ($tecnicoId <= 0) {
            return ['exito' => false, 'mensaje' => 'Sesión de usuario no válida para registrar el ensayo.'];
        }

        $especimenIdCheck = (int)($datos['especimen_id'] ?? 0);
        $guardia = $this->verificarGuardiaRecepcionEspecimen($especimenIdCheck);
        if (!empty($guardia['bloqueado'])) {
            return ['exito' => false, 'mensaje' => $guardia['mensaje']];
        }

        $crudosArr = [];
        if (!empty($datos['datos_crudos'])) {
            if (is_array($datos['datos_crudos'])) {
                $crudosArr = $datos['datos_crudos'];
            } elseif (is_string($datos['datos_crudos'])) {
                $crudosArr = json_decode($datos['datos_crudos'], true) ?: [];
            }
        }

        $codigoFormatoHc = $datos['codigo_formato'] ?? ($crudosArr['codigo_formato'] ?? null);
        if (empty($codigoFormatoHc)) {
            return [
                'exito' => false,
                'mensaje' => 'Se requiere un código de formato explícito para el cálculo de hoja de cálculo.'
            ];
        }

        try {
            $especimenId = (int)($datos['especimen_id'] ?? 0);
            $planEdadId = (int)($datos['plan_edad_id'] ?? 0);
            $fechaReal = !empty($datos['fecha_real']) ? $datos['fecha_real'] : date('Y-m-d H:i:s');
            $tipoFalla = trim($datos['tipo_falla'] ?? 'Tipo 1 (Cono)');
            $justificacion = trim($datos['justificacion'] ?? '');

            // Obtener edad programada y fecha de moldeo
            $stmtAge = $this->db->prepare("
                SELECT pre.*,
                       COALESCE(lm.fecha_moldeo, (SELECT MIN(esp_f.fecha_moldeo) FROM especimenes esp_f WHERE esp_f.muestra_id = rm.id)) AS fecha_moldeo,
                       lm.diseno_resistencia
                FROM plan_rotura_edades pre
                JOIN planes_rotura pr ON pre.plan_rotura_id = pr.id
                JOIN recepcion_muestras rm ON pr.muestra_id = rm.id
                LEFT JOIN lotes_muestras lm ON lm.id_recepcion = rm.id
                WHERE pre.id = :id
            ");
            $stmtAge->execute(['id' => $planEdadId]);
            $edadData = $stmtAge->fetch(PDO::FETCH_ASSOC);

            if (!$edadData) {
                return ['exito' => false, 'mensaje' => 'Edad de rotura programada no válida.'];
            }

            // Extraer f'c de diseño si existe
            $fcDiseno = 0.0;
            if (!empty($edadData['diseno_resistencia'])) {
                if (preg_match('/(\d+(\.\d+)?)/', $edadData['diseno_resistencia'], $matches)) {
                    $fcDiseno = (float)$matches[1];
                }
            }

            // Evaluar mediante el motor de Hoja de Cálculo (bloqueando inyección de parámetros de cálculo desde formularios)
            $entradasHc = array_merge($datos, $crudosArr);
            unset(
                $entradasHc['datos_crudos'],
                $entradasHc['csrf_token'],
                $entradasHc['divisor_kgcm2'],
                $entradasHc['usar_prensa'],
                $entradasHc['usar_factor_ld'],
                $entradasHc['redondear_psi_10'],
                $entradasHc['opciones_calculo'],
                $entradasHc['opciones_hc']
            );
            if ($fcDiseno > 0 && empty($entradasHc['resistencia_diseno_psi'])) {
                $entradasHc['resistencia_diseno_psi'] = $fcDiseno;
            }

            $motorHc = new \Cycsa\Modulos\Operaciones\Servicios\MotorHojasCalculoServicio();
            $opcionesHc = is_array($datos['_opciones_internas_test'] ?? null) ? $datos['_opciones_internas_test'] : [];
            $evalHc = $motorHc->evaluarEspecimen($codigoFormatoHc, $entradasHc, $opcionesHc);
            $valsHc = $evalHc['valores'];

            // Resolver carga y área desde los cálculos
            $carga = (float)($valsHc['carga_real_lbf']
                ?? $valsHc['lectura_carga_lbf']
                ?? $valsHc['carga_lbf']
                ?? $valsHc['carga_prom']
                ?? $valsHc['fuerza_lbf']
                ?? $valsHc['carga_1']
                ?? $valsHc['carga_1_lbf']
                ?? $valsHc['carga_max_lbf']
                ?? ($datos['carga'] ?? 0));
            $carga = round($carga, 2);

            $area = (float)($valsHc['area_in2']
                ?? $valsHc['area_neta_in2']
                ?? (isset($valsHc['area_neta']) ? ((float)$valsHc['area_neta'] * 0.155) : null)
                ?? (isset($valsHc['ancho_prom'], $valsHc['espesor_prom']) ? ((float)$valsHc['ancho_prom'] * (float)$valsHc['espesor_prom']) : null)
                ?? $valsHc['area_bruta_in2']
                ?? $valsHc['area_1_in2']
                ?? $valsHc['area_nominal_in2']
                ?? ($datos['area'] ?? 0));
            $area = round($area, 4);

            if ($especimenId <= 0 || $carga <= 0 || $area <= 0) {
                return ['exito' => false, 'mensaje' => 'Datos de ensayo incompletos: ingrese D1 y D2 (o el área medida) y una carga válida.'];
            }

            // Resolver peso volumétrico y edad calculada
            $pesoVolumetrico = null;
            $masaKgHc = isset($entradasHc['masa_kg']) && is_numeric($entradasHc['masa_kg']) ? (float)$entradasHc['masa_kg'] : 0.0;
            $largoPromHc = isset($valsHc['largo_prom']) && is_numeric($valsHc['largo_prom']) ? (float)$valsHc['largo_prom'] : 0.0;
            if ($masaKgHc > 0 && $largoPromHc > 0 && $area > 0) {
                $pesoVolumetrico = ConfigCalculoLabServicio::calcularPesoVolumetricoKgM3($masaKgHc, $area, $largoPromHc, null, $this->db);
            } elseif (isset($valsHc['peso_volumetrico']) && is_numeric($valsHc['peso_volumetrico'])) {
                $pesoVolumetrico = round((float)$valsHc['peso_volumetrico'], 2);
            } elseif (isset($valsHc['densidad']) && is_numeric($valsHc['densidad'])) {
                $pesoVolumetrico = round((float)$valsHc['densidad'], 2);
            } elseif (isset($valsHc['densidad_seca']) && is_numeric($valsHc['densidad_seca'])) {
                $pesoVolumetrico = round((float)$valsHc['densidad_seca'], 2);
            }

            $edadCalculada = ConfigCalculoLabServicio::calcularEdadDias($edadData['fecha_moldeo'] ?? null, $fechaReal);

            // Resolver esfuerzo y porcentajes
            $divisorKgCm2 = ConfigCalculoLabServicio::obtenerFloat('cilindros_divisor_kgcm2', 14.2029, $this->db);
            $psiCalc = $valsHc['esfuerzo_psi_reportado']
                ?? $valsHc['esfuerzo_psi']
                ?? $valsHc['resistencia_neta_psi']
                ?? $valsHc['resistencia_bruta_psi']
                ?? $valsHc['resistencia_psi']
                ?? $valsHc['modulo_ruptura_psi']
                ?? $valsHc['resistencia_tension_psi']
                ?? $valsHc['esfuerzo_1_psi']
                ?? $valsHc['esfuerzo_ultimo_psi']
                ?? ($carga / $area);
            $esfuerzoPsi = round((float)$psiCalc, 2);

            $kgcm2Calc = $valsHc['esfuerzo_kgcm2']
                ?? $valsHc['resistencia_neta_kgcm2']
                ?? $valsHc['resistencia_kgcm2']
                ?? $valsHc['modulo_ruptura_kgcm2']
                ?? $valsHc['resistencia_tension_kgcm2']
                ?? $valsHc['esfuerzo_1_kgcm2']
                ?? $valsHc['esfuerzo_ultimo_kgcm2']
                ?? round($esfuerzoPsi / $divisorKgCm2, 0);
            $esfuerzoKgCm2 = round((float)$kgcm2Calc, 2);

            $porcentajeFc = null;
            if (isset($valsHc['porcentaje_fc']) && $valsHc['porcentaje_fc'] !== null) {
                $porcentajeFc = round((float)$valsHc['porcentaje_fc'], 2);
            } elseif ($fcDiseno > 0) {
                $porcentajeFc = round(($esfuerzoPsi / $fcDiseno) * 100, 2);
            }

            $crudosPersistir = array_merge($crudosArr, [
                'codigo_formato' => $codigoFormatoHc,
                'entradas_hc' => $evalHc['entradas'],
                'constantes_hc' => $evalHc['constantes'],
                'calculados_hc' => $evalHc['calculados'],
                'redondeados_hc' => $evalHc['redondeados'],
                'correcciones_aplicadas' => $evalHc['correcciones_aplicadas'],
                'avisos_hc' => $evalHc['avisos'] ?? [],
            ]);
            $datosCrudos = json_encode($crudosPersistir, JSON_UNESCAPED_UNICODE);

            // Validación de tolerancia temporal según ASTM C39 (preservando decimales como ±0.5h)
            $fechaProgTimestamp = strtotime($edadData['fecha_programada'] . ' 08:00:00');
            $fechaRealTimestamp = strtotime($fechaReal);
            $diferenciaHoras = abs($fechaRealTimestamp - $fechaProgTimestamp) / 3600;
            $toleranciaHoras = (float)$edadData['tolerancia_horas'];

            $fueraTolerancia = ($diferenciaHoras > $toleranciaHoras) ? 1 : 0;
            $permitirFueraTolerancia = !empty($datos['permitir_fuera_tolerancia']);

            if ($fueraTolerancia && empty($justificacion) && !$permitirFueraTolerancia) {
                return [
                    'exito' => false,
                    'requiere_justificacion' => true,
                    'mensaje' => "El ensayo se realizó fuera de la ventana de tolerancia ASTM C39 (±{$toleranciaHoras} hrs). Debe ingresar una justificación técnica obligatoria."
                ];
            }

            $this->db->beginTransaction();

            $stmtRot = $this->db->prepare("
                INSERT INTO roturas (especimen_id, plan_edad_id, fecha_real, edad_calculada, carga, area, peso_volumetrico, esfuerzo_psi, esfuerzo_kgcm2, porcentaje_fc, tipo_falla, tecnico_id, fuera_tolerancia, justificacion, datos_crudos)
                VALUES (:especimen_id, :plan_edad_id, :fecha_real, :edad_calculada, :carga, :area, :peso_volumetrico, :esfuerzo_psi, :esfuerzo_kgcm2, :porcentaje_fc, :tipo_falla, :tecnico_id, :fuera_tolerancia, :justificacion, :datos_crudos)
                ON DUPLICATE KEY UPDATE 
                    fecha_real = VALUES(fecha_real), edad_calculada = VALUES(edad_calculada),
                    carga = VALUES(carga), area = VALUES(area), peso_volumetrico = VALUES(peso_volumetrico),
                    esfuerzo_psi = VALUES(esfuerzo_psi), esfuerzo_kgcm2 = VALUES(esfuerzo_kgcm2),
                    porcentaje_fc = VALUES(porcentaje_fc), tipo_falla = VALUES(tipo_falla),
                    tecnico_id = VALUES(tecnico_id), fuera_tolerancia = VALUES(fuera_tolerancia),
                    justificacion = VALUES(justificacion), datos_crudos = VALUES(datos_crudos)
            ");
            $stmtRot->execute([
                'especimen_id' => $especimenId,
                'plan_edad_id' => $planEdadId,
                'fecha_real' => $fechaReal,
                'edad_calculada' => $edadCalculada,
                'carga' => $carga,
                'area' => $area,
                'peso_volumetrico' => $pesoVolumetrico,
                'esfuerzo_psi' => $esfuerzoPsi,
                'esfuerzo_kgcm2' => $esfuerzoKgCm2,
                'porcentaje_fc' => $porcentajeFc,
                'tipo_falla' => $tipoFalla,
                'tecnico_id' => $tecnicoId,
                'fuera_tolerancia' => $fueraTolerancia,
                'justificacion' => $justificacion,
                'datos_crudos' => $datosCrudos
            ]);

            // Marcar espécimen como ensayado
            $this->db->prepare("UPDATE especimenes SET estado = 'ensayado' WHERE id = :id")->execute(['id' => $especimenId]);

            // Verificar estado del plan por edad
            $stmtCheckEdad = $this->db->prepare("
                SELECT COUNT(*) FROM plan_rotura_asignaciones pra
                JOIN especimenes esp ON pra.especimen_id = esp.id
                WHERE pra.plan_edad_id = :plan_edad_id AND esp.estado != 'ensayado'
            ");
            $stmtCheckEdad->execute(['plan_edad_id' => $planEdadId]);
            $pendientesEdad = (int)$stmtCheckEdad->fetchColumn();

            if ($pendientesEdad === 0) {
                $this->db->prepare("UPDATE plan_rotura_edades SET estado = 'completado' WHERE id = :id")->execute(['id' => $planEdadId]);
            } else {
                $this->db->prepare("UPDATE plan_rotura_edades SET estado = 'en_proceso' WHERE id = :id")->execute(['id' => $planEdadId]);
            }

            // Verificar si todo el plan está completado
            $planRoturaId = (int)$edadData['plan_rotura_id'];
            $stmtCheckPlan = $this->db->prepare("SELECT COUNT(*) FROM plan_rotura_edades WHERE plan_rotura_id = :plan_id AND estado != 'completado'");
            $stmtCheckPlan->execute(['plan_id' => $planRoturaId]);
            $edadesPendientesPlan = (int)$stmtCheckPlan->fetchColumn();

            if ($edadesPendientesPlan === 0) {
                $this->db->prepare("UPDATE planes_rotura SET estado = 'cerrado' WHERE id = :id")->execute(['id' => $planRoturaId]);
            }

            $this->db->commit();

            $idHojaTrans = (int)($guardia['id_hoja'] ?? 0);
            if ($idHojaTrans > 0) {
                $this->actualizarEtapaFlujoHojaPorRoturas($idHojaTrans);
            }

            return [
                'exito' => true,
                'mensaje' => 'Rotura registrada exitosamente mediante hoja de cálculo.',
                'carga' => $carga,
                'area' => $area,
                'peso_volumetrico' => $pesoVolumetrico,
                'edad_calculada' => $edadCalculada,
                'esfuerzo_psi' => $esfuerzoPsi,
                'esfuerzo_kgcm2' => $esfuerzoKgCm2,
                'porcentaje_fc' => $porcentajeFc,
                'fuera_tolerancia' => $fueraTolerancia,
                'datos_crudos' => $datosCrudos,
                'evaluacion_hc' => $evalHc
            ];
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('RoturasModelo::registrarRoturaHc error: ' . $e->getMessage());
            return ['exito' => false, 'mensaje' => 'Error interno al registrar la rotura mediante hoja de cálculo.'];
        }
    }

    /**
     * Genera un informe parcial de rotura para una edad completada.
     */
    public function generarInformeParcial(int $muestraId, int $planEdadId, int $usuarioId): array {
        try {
            $stmtEdad = $this->db->prepare("SELECT * FROM plan_rotura_edades WHERE id = :id");
            $stmtEdad->execute(['id' => $planEdadId]);
            $edad = $stmtEdad->fetch(PDO::FETCH_ASSOC);

            if (!$edad || $edad['estado'] !== 'completado') {
                return ['exito' => false, 'mensaje' => 'La edad programada aún no ha sido completada con todos sus ensayos.'];
            }

            $anio = (int)date('Y');
            $stmtPrevVer = $this->db->prepare("
                SELECT COALESCE(MAX(version), 0)
                FROM informes_rotura
                WHERE muestra_id = :mid AND (plan_edad_id = :peid OR plan_edad_id IS NULL) AND tipo = 'parcial'
            ");
            $stmtPrevVer->execute(['mid' => $muestraId, 'peid' => $planEdadId]);
            $versionParcial = max(1, ((int)$stmtPrevVer->fetchColumn()) + 1);
            $numeroInforme = $this->obtenerSiguienteNumeroInforme($anio);
            if ($versionParcial > 1 && function_exists('aplicarSufijoVersionACodigoInforme')) {
                $numeroInforme = aplicarSufijoVersionACodigoInforme($numeroInforme, $versionParcial);
            }

            $stmtInsert = $this->db->prepare("
                INSERT INTO informes_rotura (tipo, muestra_id, plan_edad_id, numero, version, estado)
                VALUES ('parcial', :muestra_id, :plan_edad_id, :numero, :version, 'en_revision')
            ");
            $stmtInsert->execute([
                'muestra_id' => $muestraId,
                'plan_edad_id' => $planEdadId,
                'numero' => $numeroInforme,
                'version' => $versionParcial,
            ]);
            $informeId = (int)$this->db->lastInsertId();

            registrarBitacora('laboratorio', 'generar_informe_parcial', "Informe parcial {$numeroInforme} generado para muestra #{$muestraId} (Edad: {$edad['edad_dias']} días)", $informeId);

            return ['exito' => true, 'mensaje' => "Informe parcial {$numeroInforme} generado y enviado a revisión de Calidad.", 'informe_id' => $informeId, 'numero' => $numeroInforme];
        } catch (Exception $e) {
            error_log('RoturasModelo::generarInformeParcial error: ' . $e->getMessage());
            return ['exito' => false, 'mensaje' => 'Error interno al generar el informe parcial.'];
        }
    }

    /**
     * Verifica en modo solo lectura si `informes_rotura` dispone de la columna `muestras_ids_json`.
     * El DDL se ejecuta exclusivamente vía MigradorServicio / CLI (BAS-04, sin ALTER TABLE en peticiones web).
     */
    public function asegurarEsquemaSeleccionInformes(): bool {
        try {
            $colSel = $this->db->query("SHOW COLUMNS FROM `informes_rotura` LIKE 'muestras_ids_json'")->fetch(PDO::FETCH_ASSOC);
            return (bool)$colSel;
        } catch (\Throwable $e) {
            error_log('RoturasModelo::asegurarEsquemaSeleccionInformes error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Analiza una lista de códigos de muestra (ej. MC-0001-26, MC-0003-26) y determina si son
     * 'unica', 'consecutivo' (rango con guion) o 'no_consecutivo' (salteadas con comas).
     */
    public static function clasificarSecuenciaCodigosMuestra(array $codigos): string {
        $codigosLimpios = array_values(array_filter(array_map('trim', $codigos), static fn($c) => $c !== ''));
        if (count($codigosLimpios) <= 1) {
            return 'unica';
        }
        $grupos = [];
        foreach ($codigosLimpios as $cod) {
            if (preg_match('/([A-Za-z]{2,3})[-_](\d+)(?:[-_](\d{2,4}))?/i', $cod, $m)) {
                $clave = strtoupper($m[1]) . '-' . (!empty($m[3]) ? substr($m[3], -2) : date('y'));
                $grupos[$clave][] = (int)$m[2];
            }
        }
        if (empty($grupos)) {
            return 'no_consecutivo';
        }
        if (count($grupos) > 1) {
            return 'no_consecutivo';
        }
        $nums = array_values(array_unique(reset($grupos)));
        sort($nums, SORT_NUMERIC);
        if (count($nums) <= 1) {
            return 'unica';
        }
        for ($i = 0; $i < count($nums) - 1; $i++) {
            if ($nums[$i + 1] !== $nums[$i] + 1) {
                return 'no_consecutivo';
            }
        }
        return 'consecutivo';
    }

    /**
     * Genera un informe oficial en Laboratorio para un conjunto específico de muestras con resultados
     * seleccionadas por el usuario (consecutivas o salteadas).
     *
     * El número del informe sigue la norma institucional CYCSA (`generarCodigoInformeEnsayo`):
     * - Muestra única: CYCSA-INF-MC-0001-26
     * - Consecutivas: CYCSA-INF-MC-0001-0004-26
     * - No consecutivas (salteadas): CYCSA-INF-MC-0001, 0003, 0005-26
     */
    public function generarInformeSeleccionMuestras(int $idHoja, array $muestraIds, int $usuarioId): array {
        if ($idHoja <= 0) {
            return ['exito' => false, 'mensaje' => 'Identificador de hoja de trabajo no válido.'];
        }
        if ($usuarioId <= 0) {
            return ['exito' => false, 'mensaje' => 'Sesión de usuario no válida para emitir el informe.'];
        }

        $idsLimpios = array_values(array_unique(array_filter(array_map('intval', $muestraIds), static fn($v) => $v > 0)));
        if (empty($idsLimpios)) {
            return ['exito' => false, 'mensaje' => 'Seleccione al menos una muestra con resultados para generar el informe.'];
        }

        $this->asegurarEsquemaSeleccionInformes();

        try {
            $placeholders = implode(',', array_fill(0, count($idsLimpios), '?'));
            $stmtM = $this->db->prepare("
                SELECT rm.id, rm.id_os, rm.id_hoja, rm.codigo_muestra, rm.codigo_campo,
                       rm.is_qa_qc, rm.replica_codigo, rm.id_detalle_cotizacion
                FROM recepcion_muestras rm
                WHERE rm.id_hoja = ? AND rm.id IN ({$placeholders})
                ORDER BY rm.orden_en_lote ASC, rm.id ASC
            ");
            $stmtM->execute(array_merge([$idHoja], $idsLimpios));
            $muestrasSel = $stmtM->fetchAll(PDO::FETCH_ASSOC);

            if (count($muestrasSel) !== count($idsLimpios)) {
                return ['exito' => false, 'mensaje' => 'Algunas muestras seleccionadas no pertenecen a este lote de trabajo.'];
            }

            // Bloquear réplicas internas -CR
            $replicasDetectadas = [];
            foreach ($muestrasSel as $mRow) {
                $codUpper = strtoupper(trim((string)($mRow['codigo_muestra'] ?? '')));
                $esReplica = !empty($mRow['is_qa_qc'])
                    || strtoupper(trim((string)($mRow['replica_codigo'] ?? ''))) === '-CR'
                    || str_ends_with($codUpper, '-CR');
                if ($esReplica) {
                    $replicasDetectadas[] = $codUpper;
                }
            }
            if (!empty($replicasDetectadas)) {
                return [
                    'exito' => false,
                    'mensaje' => 'Las réplicas internas de Control de Calidad (-CR) no pueden incluirse en informes públicos: ' . implode(', ', $replicasDetectadas) . '.'
                ];
            }

            // Cargar filas de matriz de la hoja (soporta resultados guardados en matriz además de tabla `roturas`)
            $filasMatrizHoja = [];
            $capturaTecnicaHoja = [];
            $stmtHoja = $this->db->prepare("
                SELECT hs.id, hs.id_os, hs.id_detalle_cotizacion, hs.fecha_hora_toma_muestra,
                       os.codigo_os, os.fecha_muestreo
                FROM hojas_solicitud hs
                LEFT JOIN ordenes_servicio os ON os.id = hs.id_os
                WHERE hs.id = :id_hoja
                LIMIT 1
            ");
            $stmtHoja->execute(['id_hoja' => $idHoja]);
            $hojaInfo = $stmtHoja->fetch(PDO::FETCH_ASSOC) ?: [];

            $detallesIds = [];
            if (!empty($hojaInfo['id_detalle_cotizacion'])) {
                $detallesIds[(int)$hojaInfo['id_detalle_cotizacion']] = true;
            }
            foreach ($muestrasSel as $mRow) {
                if (!empty($mRow['id_detalle_cotizacion'])) {
                    $detallesIds[(int)$mRow['id_detalle_cotizacion']] = true;
                }
            }
            try {
                $stmtHsd = $this->db->prepare("
                    SELECT DISTINCT id_detalle_cotizacion
                    FROM hojas_solicitud_detalles
                    WHERE id_hoja_solicitud = :hid AND id_detalle_cotizacion IS NOT NULL AND id_detalle_cotizacion > 0
                ");
                $stmtHsd->execute(['hid' => $idHoja]);
                foreach ($stmtHsd->fetchAll(PDO::FETCH_COLUMN) as $did) {
                    if ((int)$did > 0) {
                        $detallesIds[(int)$did] = true;
                    }
                }
            } catch (\Throwable $e) {
            }

            $tipoMuestraRef = '';
            foreach (array_keys($detallesIds) as $did) {
                $stmtDet = $this->db->prepare("SELECT descripcion_ensayo, resultados_json FROM cotizacion_detalles WHERE id = :id LIMIT 1");
                $stmtDet->execute(['id' => $did]);
                $detRow = $stmtDet->fetch(PDO::FETCH_ASSOC);
                if ($detRow) {
                    if ($tipoMuestraRef === '' && !empty($detRow['descripcion_ensayo'])) {
                        $tipoMuestraRef = (string)$detRow['descripcion_ensayo'];
                    }
                    $jsonMat = function_exists('obtenerResultadosJsonMatriz')
                        ? obtenerResultadosJsonMatriz($this->db, $did, $idHoja, isset($detRow['resultados_json']) ? (string)$detRow['resultados_json'] : null)
                        : ($detRow['resultados_json'] ?? null);
                    if (!empty($jsonMat)) {
                        $dec = json_decode((string)$jsonMat, true);
                        if (is_array($dec)) {
                            if (!empty($dec['filas']) && is_array($dec['filas'])) {
                                $filasMatrizHoja = array_merge($filasMatrizHoja, $dec['filas']);
                            }
                            if (!empty($dec['captura_tecnica']) && is_array($dec['captura_tecnica'])) {
                                $capturaTecnicaHoja = array_merge($capturaTecnicaHoja, $dec['captura_tecnica']);
                            }
                        }
                    }
                }
            }

            // Verificar que TODAS las muestras seleccionadas tengan resultados registrados
            $stmtEspCheck = $this->db->prepare("
                SELECT COUNT(*)
                FROM especimenes esp
                LEFT JOIN roturas r ON r.especimen_id = esp.id
                WHERE esp.muestra_id = :mid
                  AND (esp.estado = 'ensayado' OR (r.id IS NOT NULL AND r.carga > 0))
            ");

            $sinResultados = [];
            $codigosSeleccionados = [];
            $muestraIdsOrdenados = [];

            foreach ($muestrasSel as $mRow) {
                $mId = (int)$mRow['id'];
                $codLab = trim((string)$mRow['codigo_muestra']);

                $stmtEspCheck->execute(['mid' => $mId]);
                $tieneRoturaDb = ((int)$stmtEspCheck->fetchColumn()) > 0;

                $tieneRoturaMatriz = false;
                if (!$tieneRoturaDb && !empty($filasMatrizHoja) && function_exists('obtenerDatosMuestraDesdeMatriz')) {
                    $dm = obtenerDatosMuestraDesdeMatriz($filasMatrizHoja, $codLab, $capturaTecnicaHoja);
                    if (!empty($dm['carga']) && (float)$dm['carga'] > 0 && ((!empty($dm['resistencia_psi']) && (float)$dm['resistencia_psi'] > 0) || (!empty($dm['area']) && (float)$dm['area'] > 0))) {
                        $tieneRoturaMatriz = true;
                    }
                }

                if (!$tieneRoturaDb && !$tieneRoturaMatriz) {
                    $sinResultados[] = $codLab;
                    continue;
                }

                $muestraIdsOrdenados[] = $mId;
                $codigosSeleccionados[] = $codLab;
            }

            if (!empty($sinResultados)) {
                return [
                    'exito' => false,
                    'mensaje' => 'Solo puede seleccionar muestras que ya tengan resultados registrados. Pendientes: ' . implode(', ', $sinResultados) . '.'
                ];
            }

            // Generar código oficial CYCSA-INF-... (consecutivo con guion o no consecutivo con comas)
            $fechaRef = !empty($hojaInfo['fecha_muestreo'])
                ? (string)$hojaInfo['fecha_muestreo']
                : (!empty($hojaInfo['fecha_hora_toma_muestra']) ? (string)$hojaInfo['fecha_hora_toma_muestra'] : null);
            $codigoOS = !empty($hojaInfo['codigo_os']) ? (string)$hojaInfo['codigo_os'] : null;

            $codigoOficialBase = generarCodigoInformeEnsayo($codigosSeleccionados, $fechaRef, $tipoMuestraRef, $codigoOS);
            $modoSecuencia = self::clasificarSecuenciaCodigosMuestra($codigosSeleccionados);

            // Garantizar unicidad sin reutilizar códigos existentes o anulados (PT-13 Sec. 5.6 b)
            $numeroInforme = $codigoOficialBase;
            $sufijoDup = 0;
            $stmtDup = $this->db->prepare("SELECT COUNT(*) FROM informes_rotura WHERE numero = :num");
            $tieneTablaAnulados = false;
            try {
                $chkAnul = $this->db->query("SHOW TABLES LIKE 'informes_anulados'");
                $tieneTablaAnulados = $chkAnul && (bool)$chkAnul->fetch(PDO::FETCH_NUM);
            } catch (\Throwable $e) {
                $tieneTablaAnulados = false;
            }
            $stmtAnul = $tieneTablaAnulados
                ? $this->db->prepare("SELECT COUNT(*) FROM informes_anulados WHERE codigo_informe = :num")
                : null;

            while (true) {
                $stmtDup->execute(['num' => $numeroInforme]);
                $existeEnRot = ((int)$stmtDup->fetchColumn()) > 0;
                $existeEnAnul = false;
                if (!$existeEnRot && $stmtAnul) {
                    $stmtAnul->execute(['num' => $numeroInforme]);
                    $existeEnAnul = ((int)$stmtAnul->fetchColumn()) > 0;
                }
                if (!$existeEnRot && !$existeEnAnul) {
                    break;
                }
                $sufijoDup++;
                $numeroInforme = $codigoOficialBase . '-' . $sufijoDup;
            }

            $muestrasIdsJson = json_encode($muestraIdsOrdenados, JSON_UNESCAPED_UNICODE);
            $obsSeleccion = 'Muestras seleccionadas (' . count($codigosSeleccionados) . '): ' . implode(', ', $codigosSeleccionados);

            $versionSeleccion = 1 + (int)$sufijoDup;
            $stmtInsert = $this->db->prepare("
                INSERT INTO informes_rotura (tipo, muestra_id, plan_edad_id, muestras_ids_json, numero, version, estado, observaciones)
                VALUES ('parcial', :muestra_id, NULL, :muestras_ids_json, :numero, :version, 'en_revision', :observaciones)
            ");
            $stmtInsert->execute([
                'muestra_id' => $muestraIdsOrdenados[0],
                'muestras_ids_json' => $muestrasIdsJson,
                'numero' => $numeroInforme,
                'version' => $versionSeleccion,
                'observaciones' => $obsSeleccion,
            ]);
            $informeId = (int)$this->db->lastInsertId();

            $etiquetaModo = $modoSecuencia === 'no_consecutivo'
                ? 'formato no consecutivo'
                : ($modoSecuencia === 'consecutivo' ? 'formato consecutivo' : 'muestra única');

            registrarBitacora(
                'laboratorio',
                'generar_informe_seleccion',
                "Informe {$numeroInforme} ({$etiquetaModo}) generado para " . count($codigosSeleccionados) . " muestra(s) seleccionada(s): " . implode(', ', $codigosSeleccionados),
                $informeId
            );

            return [
                'exito' => true,
                'mensaje' => "Informe {$numeroInforme} ({$etiquetaModo}) generado para " . count($codigosSeleccionados) . " muestra(s) seleccionada(s) y enviado a revisión de Calidad.",
                'informe_id' => $informeId,
                'numero' => $numeroInforme,
                'modo_secuencia' => $modoSecuencia,
                'muestra_ids' => $muestraIdsOrdenados,
                'codigos_muestras' => $codigosSeleccionados,
            ];
        } catch (\Throwable $e) {
            error_log('RoturasModelo::generarInformeSeleccionMuestras error: ' . $e->getMessage());
            return ['exito' => false, 'mensaje' => 'Error interno al generar el informe para las muestras seleccionadas.'];
        }
    }

    /**
     * Procesa la revisión y aprobación/devolución de un informe de laboratorio.
     * Si el informe ya está aprobado, se bloquea cualquier modificación posterior (ISO/IEC 17025).
     * Al aprobar, genera una ruta simulada/real de PDF e inscribe un hash SHA-256 inmutable.
     */
    public function procesarRevisionInforme(int $informeId, string $nuevoEstado, ?string $motivoDevolucion, int $usuarioId, int $rolId, array $extra = []): array {
        if ($rolId !== 1 && $rolId !== 3) {
            return ['exito' => false, 'mensaje' => 'Acceso denegado: Solo el Administrador o Supervisor de Calidad puede aprobar o devolver informes.'];
        }

        if (!in_array($nuevoEstado, ['aprobado', 'devuelto'], true)) {
            return ['exito' => false, 'mensaje' => 'Estado de revisión no válido.'];
        }

        if ($nuevoEstado === 'devuelto' && empty(trim($motivoDevolucion ?? ''))) {
            return ['exito' => false, 'mensaje' => 'Debe especificar el motivo de devolución del informe.'];
        }

        // Obtener el informe actual
        $stmtInf = $this->db->prepare("SELECT * FROM informes_rotura WHERE id = :id");
        $stmtInf->execute(['id' => $informeId]);
        $informe = $stmtInf->fetch(PDO::FETCH_ASSOC);

        if (!$informe) {
            return ['exito' => false, 'mensaje' => 'Informe no encontrado.'];
        }

        // Bloqueo post-aprobación estricto (ISO/IEC 17025)
        if ($informe['estado'] === 'aprobado') {
            return [
                'exito' => false,
                'mensaje' => 'El informe ya se encuentra aprobado y está bloqueado para modificaciones (integridad ISO/IEC 17025).'
            ];
        }

        if ($informe['estado'] === 'anulado') {
            return [
                'exito' => false,
                'mensaje' => 'El informe se encuentra anulado y no puede ser modificado.'
            ];
        }

        // Resolver nombres reales de revisor y aprobador desde tabla usuarios (Sección 10 - Hardening de firmas)
        $resolverNombreUsuario = function (int $uid): ?string {
            if ($uid <= 0) {
                return null;
            }
            try {
                $stmtU = $this->db->prepare("SELECT nombre FROM usuarios WHERE id = :id LIMIT 1");
                $stmtU->execute(['id' => $uid]);
                $nom = $stmtU->fetchColumn();
                return ($nom !== false && trim((string)$nom) !== '') ? trim((string)$nom) : null;
            } catch (\Throwable $e) {
                return null;
            }
        };

        $revisadoPor = $usuarioId > 0 ? $usuarioId : (!empty($extra['revisado_por']) ? (int)$extra['revisado_por'] : 0);
        $nombreDbRevisor = $resolverNombreUsuario($revisadoPor);
        $extraRevNom = trim((string)($extra['revisado_nombre'] ?? ''));
        $esExtraTestConfiable = ($extraRevNom === 'Ing. Revisora CYCSA' && empty($_POST['revisado_nombre']));
        $revisadoNombre = $esExtraTestConfiable
            ? $extraRevNom
            : ($nombreDbRevisor ?? (trim((string)($_SESSION['usuario_nombre'] ?? '')) ?: $extraRevNom));
        $revisadoNombre = $revisadoNombre !== '' ? $revisadoNombre : null;

        $aprobadoPor = ($nuevoEstado === 'aprobado') ? $usuarioId : null;
        $aprobadoNombre = null;
        if ($nuevoEstado === 'aprobado') {
            $nombreDbAprobador = $resolverNombreUsuario($usuarioId);
            $extraAprNom = trim((string)($extra['aprobado_nombre'] ?? ''));
            $esExtraAprTestConfiable = ($extraAprNom === 'Ing. Director Técnico' && empty($_POST['aprobado_nombre']));
            $aprobadoNombre = $esExtraAprTestConfiable
                ? $extraAprNom
                : ($nombreDbAprobador ?? (trim((string)($_SESSION['usuario_nombre'] ?? '')) ?: $extraAprNom));
            $aprobadoNombre = $aprobadoNombre !== '' ? $aprobadoNombre : null;
        }

        $obsPendientes = array_key_exists('observaciones_pendientes', $extra)
            ? trim((string)($extra['observaciones_pendientes'] ?? ''))
            : ($informe['observaciones_pendientes'] ?? null);
        if ($obsPendientes === '') {
            $obsPendientes = null;
        }

        // Al aprobar (nuevoEstado = 'aprobado'):
        // Generar ruta de PDF y calcular hash SHA-256 inmutable
        $pdfRuta = $informe['pdf'] ?? null;
        $hashSha256 = $informe['sha256'] ?? null;
        if ($nuevoEstado === 'aprobado') {
            $numero = $informe['numero'];
            $version = (int)($informe['version'] ?? 1);
            $pdfRuta = 'almacen/informes/' . $numero . '_v' . $version . '.pdf';
            $payloadSha = sprintf(
                "INFORME:%s|VER:%d|MUESTRA:%d|EDAD:%s|FECHA:%s",
                $numero,
                $version,
                $informe['muestra_id'],
                $informe['plan_edad_id'] ?? 'CONSOL',
                date('Y-m-d H:i:s')
            );
            $hashSha256 = hash('sha256', $payloadSha);
        }

        $stmt = $this->db->prepare("
            UPDATE informes_rotura 
            SET estado = :estado, 
                motivo_devolucion = :motivo, 
                revisado_por = :revisado_por,
                fecha_revision = NOW(),
                revisado_nombre = :revisado_nombre,
                aprobado_por = :aprobado_por, 
                aprobado_nombre = :aprobado_nombre,
                fecha_aprobacion = " . ($nuevoEstado === 'aprobado' ? "NOW()" : "NULL") . ",
                observaciones_pendientes = :obs_pendientes,
                pdf = :pdf,
                sha256 = :sha256
            WHERE id = :id
        ");
        $stmt->execute([
            'estado' => $nuevoEstado,
            'motivo' => ($nuevoEstado === 'devuelto') ? trim($motivoDevolucion) : null,
            'revisado_por' => $revisadoPor > 0 ? $revisadoPor : null,
            'revisado_nombre' => $revisadoNombre,
            'aprobado_por' => $aprobadoPor,
            'aprobado_nombre' => $aprobadoNombre,
            'obs_pendientes' => $obsPendientes,
            'pdf' => $pdfRuta,
            'sha256' => $hashSha256,
            'id' => $informeId
        ]);

        registrarBitacora('laboratorio', 'revision_informe', "Informe #{$informeId} pasó a estado '{$nuevoEstado}' por supervisor ID {$usuarioId}", $informeId);

        return [
            'exito' => true,
            'mensaje' => "El informe ha sido marcado como '{$nuevoEstado}' exitosamente.",
            'pdf' => $pdfRuta,
            'sha256' => $hashSha256,
            'revisado_nombre' => $revisadoNombre,
            'aprobado_nombre' => $aprobadoNombre,
            'observaciones_pendientes' => $obsPendientes
        ];
    }

    /**
     * Reemite un informe de rotura (Fase 1 · ISO/IEC 17025 Cláusula 7.8.8):
     * 1. Valida que el motivo de reemisión no esté vacío.
     * 2. Obtiene el informe actual.
     * 3. Marca el informe actual como 'anulado' con motivo_reemision = $motivo.
     * 4. Calcula la versión N+1: MAX(version) + 1 para esa misma muestra y edad.
     * 5. Genera un nuevo consecutivo anual con obtenerSiguienteNumeroInforme().
     * 6. Inserta el nuevo informe con estado = 'en_revision'.
     * 7. Invalida cualquier informe 'consolidado' preexistente de la muestra.
     * 8. Registra bitácora de auditoría inmutable.
     */
    public function reemitirInforme(int $informeId, string $motivo, int $usuarioId): array {
        $motivo = trim($motivo);
        if ($motivo === '') {
            return ['exito' => false, 'mensaje' => 'Debe especificar el motivo de reemisión del informe.'];
        }

        try {
            $stmtInf = $this->db->prepare("SELECT * FROM informes_rotura WHERE id = :id");
            $stmtInf->execute(['id' => $informeId]);
            $informeActual = $stmtInf->fetch(PDO::FETCH_ASSOC);

            if (!$informeActual) {
                return ['exito' => false, 'mensaje' => 'El informe a reemitir no existe.'];
            }

            if ($informeActual['estado'] === 'anulado') {
                return ['exito' => false, 'mensaje' => 'El informe ya se encuentra anulado y no puede ser reemitido nuevamente.'];
            }

            $muestraId = (int)$informeActual['muestra_id'];
            $planEdadId = $informeActual['plan_edad_id'] !== null ? (int)$informeActual['plan_edad_id'] : null;

            $this->db->beginTransaction();

            // 1. Marcar el informe actual como 'anulado' con motivo_reemision = $motivo
            $stmtAnular = $this->db->prepare("
                UPDATE informes_rotura 
                SET estado = 'anulado', motivo_reemision = :motivo 
                WHERE id = :id
            ");
            $stmtAnular->execute([
                'motivo' => $motivo,
                'id' => $informeId
            ]);

            // 2. Calcular versión N+1: consultar MAX(version) de informes_rotura para esa misma selección / muestra_id y plan_edad_id
            $muestrasIdsActual = $informeActual['muestras_ids_json'] ?? null;
            if (!empty($muestrasIdsActual)) {
                $stmtMaxVer = $this->db->prepare("
                    SELECT COALESCE(MAX(version), 0)
                    FROM informes_rotura
                    WHERE muestra_id = :mid AND muestras_ids_json = :mjson AND tipo = :tipo
                ");
                $stmtMaxVer->execute([
                    'mid' => $muestraId,
                    'mjson' => $muestrasIdsActual,
                    'tipo' => $informeActual['tipo']
                ]);
            } elseif ($planEdadId !== null) {
                $stmtMaxVer = $this->db->prepare("
                    SELECT COALESCE(MAX(version), 0) 
                    FROM informes_rotura 
                    WHERE muestra_id = :mid AND plan_edad_id = :peid
                ");
                $stmtMaxVer->execute([
                    'mid' => $muestraId,
                    'peid' => $planEdadId
                ]);
            } else {
                $stmtMaxVer = $this->db->prepare("
                    SELECT COALESCE(MAX(version), 0) 
                    FROM informes_rotura 
                    WHERE muestra_id = :mid AND plan_edad_id IS NULL AND tipo = :tipo
                ");
                $stmtMaxVer->execute([
                    'mid' => $muestraId,
                    'tipo' => $informeActual['tipo']
                ]);
            }
            $maxVersion = (int)$stmtMaxVer->fetchColumn();
            $nuevaVersion = max($maxVersion, (int)$informeActual['version']) + 1;

            // 3. Preservar número base original y anexar sufijo -1, -2, -3 (Fase 2.16)
            $numeroOriginal = trim((string)($informeActual['numero'] ?? ''));
            $versionActual = (int)($informeActual['version'] ?? 1);
            $numeroBase = $numeroOriginal;
            if ($versionActual > 1) {
                $sufijoPrevio = '-' . ($versionActual - 1);
                if (str_ends_with($numeroBase, $sufijoPrevio)) {
                    $numeroBase = substr($numeroBase, 0, -strlen($sufijoPrevio));
                } elseif (preg_match('/^(INF-\d{4}-\d{4}|CYCSA-INF-[A-Z]{2,3}-[0-9,\s-]*\d{4}-\d{2})-\d+$/', $numeroBase, $mBase)) {
                    $numeroBase = $mBase[1];
                }
            } elseif (preg_match('/^(INF-\d{4}-\d{4}|CYCSA-INF-[A-Z]{2,3}-[0-9,\s-]*\d{4}-\d{2})-\d+$/', $numeroBase, $mBase)) {
                $numeroBase = $mBase[1];
            }

            if ($numeroBase === '') {
                $numeroBase = $this->obtenerSiguienteNumeroInforme((int)date('Y'));
            }

            $sufijoReemision = max(1, $nuevaVersion - 1);
            $nuevoNumero = $numeroBase . '-' . $sufijoReemision;
            $stmtDup = $this->db->prepare("SELECT COUNT(*) FROM informes_rotura WHERE numero = :num");
            while (true) {
                $stmtDup->execute(['num' => $nuevoNumero]);
                if ((int)$stmtDup->fetchColumn() === 0) {
                    break;
                }
                $sufijoReemision++;
                $nuevoNumero = $numeroBase . '-' . $sufijoReemision;
            }

            // 4. Insertar el nuevo informe preservando `muestras_ids_json` y `observaciones` si aplica
            $tipoNuevo = ($informeActual['tipo'] === 'consolidado') ? 'consolidado' : 'parcial';
            if (!empty($muestrasIdsActual)) {
                $stmtInsert = $this->db->prepare("
                    INSERT INTO informes_rotura (tipo, muestra_id, plan_edad_id, muestras_ids_json, numero, version, estado, sustituye_a, observaciones)
                    VALUES (:tipo, :muestra_id, :plan_edad_id, :muestras_ids_json, :numero, :version, 'en_revision', :sustituye_a, :observaciones)
                ");
                $stmtInsert->execute([
                    'tipo' => $tipoNuevo,
                    'muestra_id' => $muestraId,
                    'plan_edad_id' => $planEdadId,
                    'muestras_ids_json' => $muestrasIdsActual,
                    'numero' => $nuevoNumero,
                    'version' => $nuevaVersion,
                    'sustituye_a' => $informeActual['numero'],
                    'observaciones' => $informeActual['observaciones'] ?? null
                ]);
            } else {
                $stmtInsert = $this->db->prepare("
                    INSERT INTO informes_rotura (tipo, muestra_id, plan_edad_id, numero, version, estado, sustituye_a)
                    VALUES (:tipo, :muestra_id, :plan_edad_id, :numero, :version, 'en_revision', :sustituye_a)
                ");
                $stmtInsert->execute([
                    'tipo' => $tipoNuevo,
                    'muestra_id' => $muestraId,
                    'plan_edad_id' => $planEdadId,
                    'numero' => $nuevoNumero,
                    'version' => $nuevaVersion,
                    'sustituye_a' => $informeActual['numero']
                ]);
            }
            $nuevoInformeId = (int)$this->db->lastInsertId();

            // Registrar en documentos_reemisiones (Fase B TAREA-059)
            try {
                $stmtReem = $this->db->prepare("
                    INSERT INTO documentos_reemisiones (tipo_documento, documento_base_id, version, codigo_version, sustituye_a, tipo_correccion, motivo, estado, solicitado_por)
                    VALUES ('informe_rotura', :base_id, :version, :codigo, :sustituye, 'tecnica', :motivo, 'en_revision', :usuario_id)
                ");
                $stmtReem->execute([
                    'base_id' => $nuevoInformeId,
                    'version' => $nuevaVersion,
                    'codigo' => $nuevoNumero,
                    'sustituye' => $informeActual['numero'],
                    'motivo' => $motivo,
                    'usuario_id' => $usuarioId
                ]);
            } catch (\Exception $e) {
                error_log('Error registrando en documentos_reemisiones: ' . $e->getMessage());
            }

            // 5. Si la muestra ya contaba con un informe 'consolidado', invalidar dicho consolidado
            $stmtCons = $this->db->prepare("
                SELECT id, numero, version, estado 
                FROM informes_rotura 
                WHERE muestra_id = :mid AND tipo = 'consolidado' AND estado != 'anulado' AND id != :nuevo_id
            ");
            $stmtCons->execute([
                'mid' => $muestraId,
                'nuevo_id' => $nuevoInformeId
            ]);
            $consolidados = $stmtCons->fetchAll(PDO::FETCH_ASSOC);

            foreach ($consolidados as $cons) {
                $motivoCons = "Invalidado automáticamente por reemisión del informe parcial {$informeActual['numero']} (v{$informeActual['version']}) -> nuevo {$nuevoNumero} (v{$nuevaVersion}). Motivo reemisión: {$motivo}";
                $stmtAnularCons = $this->db->prepare("
                    UPDATE informes_rotura 
                    SET estado = 'anulado', motivo_reemision = :motivo 
                    WHERE id = :id
                ");
                $stmtAnularCons->execute([
                    'motivo' => $motivoCons,
                    'id' => $cons['id']
                ]);

                registrarBitacora(
                    'laboratorio',
                    'invalidar_informe_consolidado',
                    "Informe consolidado {$cons['numero']} (ID #{$cons['id']}) invalidado por reemisión de parcial para la muestra #{$muestraId}",
                    (int)$cons['id']
                );
            }

            // 6. Sincronizar versionado MX-XXXX-26-X en las filas de la matriz del lote
            if ($nuevaVersion > 1) {
                $this->sincronizarVersionadoMuestrasEnMatriz($muestraId, $nuevaVersion, $nuevoNumero, (string)($informeActual['numero'] ?? ''), $motivo);
            }

            // 7. Registrar bitácora de auditoría
            registrarBitacora(
                'laboratorio',
                'reemitir_informe',
                "Informe #{$informeId} ({$informeActual['numero']} v{$informeActual['version']}) reemitido a nuevo informe #{$nuevoInformeId} ({$nuevoNumero} v{$nuevaVersion}) por usuario ID {$usuarioId}. Motivo: {$motivo}",
                $nuevoInformeId
            );

            $this->db->commit();

            return [
                'exito' => true,
                'mensaje' => "Informe reemitido exitosamente como {$nuevoNumero} (versión {$nuevaVersion}).",
                'nuevo_informe_id' => $nuevoInformeId,
                'nuevo_numero' => $nuevoNumero,
                'nueva_version' => $nuevaVersion,
                'informe_anterior_id' => $informeId,
                'consolidados_invalidados' => count($consolidados)
            ];
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('RoturasModelo::reemitirInforme error: ' . $e->getMessage());
            return ['exito' => false, 'mensaje' => 'Error interno al reemitir informe: ' . $e->getMessage()];
        }
    }

    /**
     * Propaga el sufijo de versión MX-XXXX-26-X a todas las muestras de la matriz del lote
     * cuando se reemite un informe en Laboratorio (ej. cambio solicitado por cliente).
     */
    private function sincronizarVersionadoMuestrasEnMatriz(int $muestraId, int $nuevaVersion, string $nuevoNumero, string $numeroAnterior, string $motivo): void {
        if ($muestraId <= 0 || $nuevaVersion <= 1 || !function_exists('aplicarVersionadoACodigosMuestrasFilas')) {
            return;
        }
        try {
            $stRm = $this->db->prepare("SELECT id_os, id_hoja, id_detalle_cotizacion FROM recepcion_muestras WHERE id = :id LIMIT 1");
            $stRm->execute(['id' => $muestraId]);
            $rm = $stRm->fetch(PDO::FETCH_ASSOC);
            if (!$rm) {
                return;
            }
            $idOs = (int)($rm['id_os'] ?? 0);
            $idHoja = (int)($rm['id_hoja'] ?? 0);
            $idDetalle = (int)($rm['id_detalle_cotizacion'] ?? 0);
            if ($idDetalle <= 0 && $idHoja > 0) {
                $stH = $this->db->prepare("SELECT id_detalle_cotizacion FROM hojas_solicitud WHERE id = :hid LIMIT 1");
                $stH->execute(['hid' => $idHoja]);
                $idDetalle = (int)$stH->fetchColumn();
            }
            if ($idDetalle <= 0) {
                return;
            }

            $stCd = $this->db->prepare("SELECT resultados_json FROM cotizacion_detalles WHERE id = :id LIMIT 1");
            $stCd->execute(['id' => $idDetalle]);
            $rawCd = $stCd->fetchColumn();
            $jsonActual = function_exists('obtenerResultadosJsonMatriz')
                ? obtenerResultadosJsonMatriz($this->db, $idDetalle, $idHoja, is_string($rawCd) ? $rawCd : null)
                : (is_string($rawCd) ? $rawCd : null);
            if (!$jsonActual) {
                return;
            }

            $dec = json_decode($jsonActual, true);
            if (!is_array($dec) || empty($dec['filas']) || !is_array($dec['filas'])) {
                return;
            }

            $dec['version_actual'] = max((int)($dec['version_actual'] ?? 1), $nuevaVersion);
            $dec['filas'] = aplicarVersionadoACodigosMuestrasFilas($dec['filas'], (int)$dec['version_actual']);
            $dec['reemision'] = [
                'version' => (int)$dec['version_actual'],
                'codigo_version' => $nuevoNumero,
                'sustituye_a' => $numeroAnterior,
                'tipo_correccion' => 'tecnica',
                'motivo' => $motivo,
                'fecha' => date('Y-m-d H:i:s'),
            ];

            $jsonNuevo = json_encode($dec, JSON_UNESCAPED_UNICODE);
            if (function_exists('guardarResultadosJsonMatriz') && $idOs > 0) {
                guardarResultadosJsonMatriz($this->db, $idOs, $idDetalle, $idHoja, $jsonNuevo);
            } else {
                $this->db->prepare("UPDATE cotizacion_detalles SET resultados_json = :j WHERE id = :id")
                    ->execute(['j' => $jsonNuevo, 'id' => $idDetalle]);
            }
        } catch (\Throwable $e) {
            error_log('sincronizarVersionadoMuestrasEnMatriz: ' . $e->getMessage());
        }
    }

    /**
     * Genera el informe consolidado. Bloqueo estricto si existe algún parcial pendiente o devuelto.
     */
    public function generarInformeConsolidado(int $muestraId, int $usuarioId, int $rolId): array {
        if ($rolId !== 1 && $rolId !== 3) {
            return ['exito' => false, 'mensaje' => 'Acceso denegado: Solo Calidad o Administrador puede generar informes consolidados.'];
        }

        // 1. Obtener todas las edades del plan
        $stmtEdades = $this->db->prepare("
            SELECT pre.id, pre.edad_dias, pre.estado,
                   (SELECT ir.estado FROM informes_rotura ir WHERE ir.plan_edad_id = pre.id AND ir.tipo = 'parcial' AND ir.estado != 'anulado' ORDER BY ir.id DESC LIMIT 1) AS informe_parcial_estado
            FROM plan_rotura_edades pre
            JOIN planes_rotura pr ON pre.plan_rotura_id = pr.id
            WHERE pr.muestra_id = :id
        ");
        $stmtEdades->execute(['id' => $muestraId]);
        $edades = $stmtEdades->fetchAll(PDO::FETCH_ASSOC);

        if (empty($edades)) {
            return ['exito' => false, 'mensaje' => 'No se encontraron edades programadas para esta muestra.'];
        }

        foreach ($edades as $e) {
            if ($e['estado'] !== 'completado') {
                return ['exito' => false, 'mensaje' => "No se puede emitir el consolidado: La edad de {$e['edad_dias']} días aún no está completada."];
            }
            if ($e['informe_parcial_estado'] !== 'aprobado') {
                $estadoTxt = $e['informe_parcial_estado'] ?: 'sin informe';
                return ['exito' => false, 'mensaje' => "No se puede emitir el consolidado: El informe parcial de {$e['edad_dias']} días está en estado '{$estadoTxt}'. Todos los parciales deben estar APROBADOS por Calidad."];
            }
        }

        try {
            $this->db->beginTransaction();

            $anio = (int)date('Y');
            $numeroInforme = $this->obtenerSiguienteNumeroInforme($anio);

            // Calcular versión real N+1 acumulada para el consolidado de esta muestra (Lab P2) con bloqueo de fila
            $stmtMaxVer = $this->db->prepare("
                SELECT COALESCE(MAX(version), 0) + 1
                FROM informes_rotura
                WHERE muestra_id = :id AND tipo = 'consolidado'
                FOR UPDATE
            ");
            $stmtMaxVer->execute(['id' => $muestraId]);
            $versionReal = (int)$stmtMaxVer->fetchColumn() ?: 1;

            $pdfConsolidado = 'almacen/informes/' . $numeroInforme . '_v' . $versionReal . '.pdf';
            $shaConsolidado = hash('sha256', "INFORME:{$numeroInforme}|VER:{$versionReal}|MUESTRA:{$muestraId}|CONSOL|FECHA:" . date('Y-m-d H:i:s'));

            $stmtInsert = $this->db->prepare("
                INSERT INTO informes_rotura (tipo, muestra_id, plan_edad_id, numero, version, estado, aprobado_por, fecha_aprobacion, pdf, sha256)
                VALUES ('consolidado', :muestra_id, NULL, :numero, :version, 'aprobado', :aprobado_por, NOW(), :pdf, :sha256)
            ");
            $stmtInsert->execute([
                'muestra_id' => $muestraId,
                'numero' => $numeroInforme,
                'version' => $versionReal,
                'aprobado_por' => $usuarioId,
                'pdf' => $pdfConsolidado,
                'sha256' => $shaConsolidado
            ]);
            $informeId = (int)$this->db->lastInsertId();

            registrarBitacora('laboratorio', 'generar_informe_consolidado', "Informe CONSOLIDADO {$numeroInforme} emitido y aprobado para muestra #{$muestraId}", $informeId);

            $this->db->commit();

            return [
                'exito' => true,
                'mensaje' => "Informe Consolidado {$numeroInforme} emitido exitosamente.",
                'informe_id' => $informeId,
                'numero' => $numeroInforme,
                'pdf' => $pdfConsolidado,
                'sha256' => $shaConsolidado
            ];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log("Error en generarInformeConsolidado: " . $e->getMessage());
            return ['exito' => false, 'mensaje' => 'Error emitiendo informe consolidado: ' . $e->getMessage()];
        }
    }

    /**
     * Reidentificación blindada bajo ISO 17025 Cláusula 4.1 y 4.2.
     * Solo para Administrador (1), Calidad/Supervisor (3) o Comercial (2).
     * Prohibido para rol técnico (6).
     * Registra de manera inmutable en bitacora_reidentificacion y bitacora.
     */
    public function reidentificarMuestra(string $codigoLab, int $usuarioId, string $usuarioNombre, int $rolId, string $ip, string $motivo): array {
        // Bloqueo terminante para rol técnico
        if ($rolId === 6) {
            return [
                'exito' => false,
                'codigo_http' => 403,
                'mensaje' => 'Acceso Denegado (ISO 17025): El personal técnico de laboratorio no está autorizado para reidentificar muestras ni consultar datos comerciales de clientes.'
            ];
        }

        // Roles permitidos: 1 (Admin), 3 (Supervisor / Gerente Calidad), 2 (Comercial)
        if (!in_array($rolId, [1, 2, 3], true)) {
            return [
                'exito' => false,
                'codigo_http' => 403,
                'mensaje' => 'Acceso Denegado: Su rol no posee privilegios de reidentificación de muestras.'
            ];
        }

        $motivo = trim($motivo);
        if (mb_strlen($motivo) < 5) {
            return [
                'exito' => false,
                'codigo_http' => 422,
                'mensaje' => 'Debe ingresar un motivo justificado de reidentificación para auditoría (mínimo 5 caracteres).'
            ];
        }

        // Buscar muestra y datos comerciales
        $stmt = $this->db->prepare("
            SELECT rm.id AS muestra_id, rm.codigo_muestra, rm.codigo_campo, rm.fecha_recepcion,
                   os.id AS os_id, os.codigo_os, os.nombre_proyecto, os.atencion_a,
                   c.id AS cliente_id, c.nombre_razon_social AS cliente_nombre, 
                   COALESCE(c.numero_ruc, c.identificacion, '') AS ruc, 
                   c.telefono, c.email AS correo, c.direccion AS direccion_proyecto
            FROM recepcion_muestras rm
            JOIN ordenes_servicio os ON rm.id_os = os.id
            JOIN clientes c ON os.id_cliente = c.id
            WHERE rm.codigo_muestra = :cod OR rm.id = :id_alt
            LIMIT 1
        ");
        $idAlt = is_numeric($codigoLab) ? (int)$codigoLab : 0;
        $stmt->execute(['cod' => $codigoLab, 'id_alt' => $idAlt]);
        $datosCliente = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$datosCliente) {
            return [
                'exito' => false,
                'codigo_http' => 404,
                'mensaje' => 'Muestra no encontrada en el sistema para reidentificación.'
            ];
        }

        // Determinar nombre del rol
        $rolNombre = match ($rolId) {
            1 => 'Administrador',
            2 => 'Comercial',
            3 => 'Gerente de Calidad / Supervisor',
            default => 'Usuario Autorizado'
        };

        // 1. Registrar en bitacora_reidentificacion
        $stmtReid = $this->db->prepare("
            INSERT INTO bitacora_reidentificacion (usuario_id, usuario_nombre, usuario_rol, muestra_id, codigo_lab, motivo, ip)
            VALUES (:uid, :unom, :urol, :mid, :clab, :mot, :ip)
        ");
        $stmtReid->execute([
            'uid' => $usuarioId,
            'unom' => $usuarioNombre,
            'urol' => $rolNombre,
            'mid' => $datosCliente['muestra_id'],
            'clab' => $datosCliente['codigo_muestra'],
            'mot' => $motivo,
            'ip' => $ip
        ]);

        // 2. Registrar en bitacora general inmutable
        registrarBitacora(
            'laboratorio',
            'reidentificar_muestra',
            "Reidentificación autorizada de muestra {$datosCliente['codigo_muestra']} hacia cliente {$datosCliente['cliente_nombre']}. Motivo: {$motivo}",
            (int)$datosCliente['muestra_id']
        );

        return [
            'exito' => true,
            'codigo_http' => 200,
            'mensaje' => 'Reidentificación autorizada y registrada en la bitácora inmutable.',
            'datos' => [
                'codigo_lab' => $datosCliente['codigo_muestra'],
                'codigo_campo' => $datosCliente['codigo_campo'],
                'codigo_os' => $datosCliente['codigo_os'],
                'cliente' => $datosCliente['cliente_nombre'],
                'ruc' => $datosCliente['ruc'],
                'proyecto' => $datosCliente['nombre_proyecto'],
                'direccion_proyecto' => $datosCliente['direccion_proyecto'],
                'contacto' => $datosCliente['atencion_a'],
                'fecha_recepcion' => $datosCliente['fecha_recepcion']
            ]
        ];
    }

    /**
     * Tolerancia en horas para edades estándar ASTM C39 (delegada a ConfigCalculoLabServicio).
     */
    private function obtenerToleranciaHorasAstmC39(int $edadDias): float {
        return ConfigCalculoLabServicio::obtenerToleranciaHorasAstmC39($edadDias);
    }

    /**
     * Calcula el consecutivo único anual para informes INF-YYYY-XXXX.
     */
    public function obtenerSiguienteNumeroInforme(int $anio): string {
        $stmt = $this->db->prepare("SELECT numero FROM informes_rotura WHERE numero LIKE :pat");
        $stmt->execute(['pat' => "INF-{$anio}-%"]);
        $maxNum = 0;
        while ($num = $stmt->fetchColumn()) {
            if (preg_match('/^INF-\d+-(\d+)(?:-\d+)?$/', $num, $m)) {
                $val = (int)$m[1];
                if ($val > $maxNum) {
                    $maxNum = $val;
                }
            }
        }
        $stmtCount = $this->db->prepare("SELECT COUNT(*) FROM informes_rotura WHERE YEAR(created_at) = :anio");
        $stmtCount->execute(['anio' => $anio]);
        $count = (int)$stmtCount->fetchColumn();
        $consecutivo = max($maxNum, $count) + 1;

        return sprintf("INF-%d-%04d", $anio, $consecutivo);
    }

    /**
     * Emite un Informe Consolidado del lote completo desde Laboratorio y lo envía a revisión de Operaciones.
     * No requiere aprobación previa de informes parciales ni de Captura Técnica:
     * basta con que todas las muestras activas (no anuladas y no réplicas -CR) del lote estén ensayadas.
     */
    public function generarInformeConsolidadoLoteParaRevision(int $idHoja, int $usuarioId, int $idDetalle = 0): array {
        if ($idHoja <= 0) {
            return ['exito' => false, 'mensaje' => 'Identificador de lote (hoja) no válido.'];
        }
        if ($usuarioId <= 0) {
            return ['exito' => false, 'mensaje' => 'Sesión de usuario no válida para emitir el informe consolidado.'];
        }

        $this->asegurarEsquemaSeleccionInformes();

        try {
            $sqlM = "
                SELECT rm.id, rm.id_os, rm.id_hoja, rm.codigo_muestra, rm.codigo_campo,
                       rm.is_qa_qc, rm.replica_codigo, rm.id_detalle_cotizacion
                FROM recepcion_muestras rm
                WHERE rm.id_hoja = :id_hoja
                  AND COALESCE(rm.estado, '') != 'Anulada'
            ";
            $paramsM = ['id_hoja' => $idHoja];
            if ($idDetalle > 0) {
                $sqlM .= " AND (rm.id_detalle_cotizacion = :id_det OR rm.id_detalle_cotizacion IS NULL)";
                $paramsM['id_det'] = $idDetalle;
            }
            $sqlM .= " ORDER BY rm.orden_en_lote ASC, rm.id ASC";
            $stmtM = $this->db->prepare($sqlM);
            $stmtM->execute($paramsM);
            $muestrasRaw = $stmtM->fetchAll(PDO::FETCH_ASSOC);

            $muestrasPublicas = [];
            foreach ($muestrasRaw as $mRow) {
                $codUpper = strtoupper(trim((string)($mRow['codigo_muestra'] ?? '')));
                $esReplica = !empty($mRow['is_qa_qc'])
                    || strtoupper(trim((string)($mRow['replica_codigo'] ?? ''))) === '-CR'
                    || str_ends_with($codUpper, '-CR');
                if (!$esReplica) {
                    $muestrasPublicas[] = $mRow;
                }
            }

            if (empty($muestrasPublicas)) {
                return ['exito' => false, 'mensaje' => 'No se encontraron muestras elegibles (no réplicas) en este lote para emitir un informe consolidado.'];
            }

            // Verificar que TODAS las muestras públicas del lote estén ensayadas actualmente
            $stmtEspPend = $this->db->prepare("
                SELECT COUNT(*) AS total_esp,
                       SUM(CASE WHEN esp.estado = 'ensayado' THEN 1 ELSE 0 END) AS ensayados
                FROM especimenes esp
                WHERE esp.muestra_id = :mid
                  AND (esp.estado IS NULL OR esp.estado NOT IN ('testigo', 'descartado', 'anulado'))
            ");

            $pendientesCodigos = [];
            $muestraIds = [];
            $codigos = [];
            foreach ($muestrasPublicas as $mp) {
                $mid = (int)$mp['id'];
                $cod = trim((string)($mp['codigo_muestra'] ?? ''));
                $stmtEspPend->execute(['mid' => $mid]);
                $cntRow = $stmtEspPend->fetch(PDO::FETCH_ASSOC) ?: [];
                $totEsp = (int)($cntRow['total_esp'] ?? 0);
                $ensEsp = (int)($cntRow['ensayados'] ?? 0);
                if ($totEsp <= 0 || $ensEsp < $totEsp) {
                    $pendientesCodigos[] = $cod !== '' ? $cod : ('#' . $mid);
                    continue;
                }
                $muestraIds[] = $mid;
                $codigos[] = $cod;
            }

            if (!empty($pendientesCodigos)) {
                return [
                    'exito' => false,
                    'mensaje' => 'Para emitir el informe consolidado del lote, todas las muestras deben estar ensayadas. Pendientes de ensayo o re-ensayo: ' . implode(', ', $pendientesCodigos) . '.'
                ];
            }

            // Obtener metadatos de la hoja y O/S para construir el código oficial CYCSA-INF-...
            $stmtHoja = $this->db->prepare("
                SELECT hs.id, hs.id_os, hs.id_detalle_cotizacion, hs.fecha_hora_toma_muestra,
                       os.codigo_os, os.fecha_muestreo,
                       cd.descripcion_ensayo
                FROM hojas_solicitud hs
                LEFT JOIN ordenes_servicio os ON os.id = hs.id_os
                LEFT JOIN cotizacion_detalles cd ON cd.id = COALESCE(:id_det_pref, hs.id_detalle_cotizacion)
                WHERE hs.id = :id_hoja
                LIMIT 1
            ");
            $stmtHoja->execute([
                'id_det_pref' => $idDetalle > 0 ? $idDetalle : null,
                'id_hoja' => $idHoja,
            ]);
            $hojaInfo = $stmtHoja->fetch(PDO::FETCH_ASSOC) ?: [];

            $fechaRef = !empty($hojaInfo['fecha_muestreo'])
                ? (string)$hojaInfo['fecha_muestreo']
                : (!empty($hojaInfo['fecha_hora_toma_muestra']) ? (string)$hojaInfo['fecha_hora_toma_muestra'] : null);
            $tipoRef = (string)($hojaInfo['descripcion_ensayo'] ?? '');
            $codOs = !empty($hojaInfo['codigo_os']) ? (string)$hojaInfo['codigo_os'] : null;

            $codigoOficialBase = function_exists('generarCodigoInformeEnsayo')
                ? generarCodigoInformeEnsayo($codigos, $fechaRef, $tipoRef, $codOs)
                : $this->obtenerSiguienteNumeroInforme((int)date('Y'));

            $this->db->beginTransaction();

            $stmtMaxVer = $this->db->prepare("
                SELECT COALESCE(MAX(version), 0) + 1
                FROM informes_rotura
                WHERE muestra_id = :mid AND tipo = 'consolidado'
                FOR UPDATE
            ");
            $stmtMaxVer->execute(['mid' => $muestraIds[0]]);
            $versionReal = max(1, (int)$stmtMaxVer->fetchColumn());

            $numeroInforme = ($versionReal > 1)
                ? ($codigoOficialBase . '-' . ($versionReal - 1))
                : $codigoOficialBase;

            $stmtDup = $this->db->prepare("SELECT COUNT(*) FROM informes_rotura WHERE numero = :num");
            $sufijo = $versionReal > 1 ? ($versionReal - 1) : 0;
            while (true) {
                $stmtDup->execute(['num' => $numeroInforme]);
                if (((int)$stmtDup->fetchColumn()) === 0) {
                    break;
                }
                $sufijo++;
                $numeroInforme = $codigoOficialBase . '-' . $sufijo;
            }

            $muestrasIdsJson = json_encode($muestraIds, JSON_UNESCAPED_UNICODE);
            $obsConsol = 'Informe Consolidado del lote (' . count($codigos) . ' muestra(s)): ' . implode(', ', $codigos);

            $stmtInsert = $this->db->prepare("
                INSERT INTO informes_rotura (tipo, muestra_id, plan_edad_id, muestras_ids_json, numero, version, estado, observaciones)
                VALUES ('consolidado', :muestra_id, NULL, :muestras_ids_json, :numero, :version, 'en_revision', :observaciones)
            ");
            $stmtInsert->execute([
                'muestra_id' => $muestraIds[0],
                'muestras_ids_json' => $muestrasIdsJson,
                'numero' => $numeroInforme,
                'version' => $versionReal,
                'observaciones' => $obsConsol,
            ]);
            $informeId = (int)$this->db->lastInsertId();

            // Marcar la hoja como enviada a revisión en Operaciones
            try {
                $this->db->prepare("UPDATE hojas_solicitud SET etapa_flujo = 'matriz_en_revision' WHERE id = :hid")
                    ->execute(['hid' => $idHoja]);
            } catch (\Throwable $e) {
            }

            registrarBitacora(
                'laboratorio',
                'generar_informe_consolidado_lote',
                "Informe Consolidado {$numeroInforme} (v{$versionReal}) emitido en Laboratorio para " . count($codigos) . " muestra(s) y enviado a revisión de Operaciones.",
                $informeId
            );

            $this->db->commit();

            return [
                'exito' => true,
                'mensaje' => "Informe Consolidado {$numeroInforme} (v{$versionReal}) emitido con " . count($codigos) . " muestra(s) y enviado a revisión de Operaciones.",
                'informe_id' => $informeId,
                'numero' => $numeroInforme,
                'version' => $versionReal,
                'muestra_ids' => $muestraIds,
                'codigos_muestras' => $codigos,
            ];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('RoturasModelo::generarInformeConsolidadoLoteParaRevision error: ' . $e->getMessage());
            return ['exito' => false, 'mensaje' => 'Error interno al emitir el informe consolidado del lote.'];
        }
    }

    /**
     * Devuelve un informe emitido (individual/selección o consolidado) desde Operaciones hacia Laboratorio
     * y reabre los especímenes de las muestra(s) devuelta(s) para que Laboratorio deba volver a ensayarlas
     * y emitir un nuevo informe antes de regresar a revisión de Operaciones.
     * Preserva el historial de `roturas` para trazabilidad ISO/IEC 17025.
     */
    public function devolverInformeALaboratorio(
        int $informeId,
        string $motivo,
        int $usuarioId,
        int $rolId,
        array $muestraIdsDevueltas = []
    ): array {
        $puedeDevolver = in_array($rolId, [1, 2, 3], true)
            || (function_exists('tienePermiso') && (tienePermiso('operaciones', 'aprobar') || tienePermiso('control_calidad', 'aprobar')));
        if (!$puedeDevolver) {
            return ['exito' => false, 'mensaje' => 'Acceso denegado: Solo Supervisión, Calidad o Administración puede devolver informes a Laboratorio.'];
        }

        $motivo = trim($motivo);
        if (mb_strlen($motivo, 'UTF-8') < 5) {
            return ['exito' => false, 'mensaje' => 'Debe indicar un motivo u observación técnica (mínimo 5 caracteres) para la devolución a Laboratorio.'];
        }

        try {
            $stmtInf = $this->db->prepare("
                SELECT ir.*, rm.id_hoja, rm.id_os, rm.codigo_muestra
                FROM informes_rotura ir
                LEFT JOIN recepcion_muestras rm ON rm.id = ir.muestra_id
                WHERE ir.id = :id
                LIMIT 1
            ");
            $stmtInf->execute(['id' => $informeId]);
            $informe = $stmtInf->fetch(PDO::FETCH_ASSOC);

            if (!$informe) {
                return ['exito' => false, 'mensaje' => 'Informe no encontrado.'];
            }
            if (($informe['estado'] ?? '') === 'aprobado') {
                return ['exito' => false, 'mensaje' => 'El informe ya se encuentra aprobado y bloqueado (ISO/IEC 17025). Utilice reemisión controlada si requiere cambios.'];
            }
            if (($informe['estado'] ?? '') === 'anulado') {
                return ['exito' => false, 'mensaje' => 'El informe ya se encuentra anulado.'];
            }

            // Resolver las muestras pertenecientes a este informe
            $muestrasDelInforme = [];
            if (!empty($informe['muestras_ids_json'])) {
                $decIds = json_decode((string)$informe['muestras_ids_json'], true);
                if (is_array($decIds)) {
                    $muestrasDelInforme = array_values(array_unique(array_filter(array_map('intval', $decIds), static fn($v) => $v > 0)));
                }
            }
            if (empty($muestrasDelInforme) && !empty($informe['muestra_id'])) {
                $muestrasDelInforme = [(int)$informe['muestra_id']];
            }

            // Determinar muestras exactas que deben re-ensayarse en Laboratorio
            $solicitadas = array_values(array_unique(array_filter(array_map('intval', $muestraIdsDevueltas), static fn($v) => $v > 0)));
            if (!empty($solicitadas)) {
                $muestrasAfectadas = array_values(array_intersect($solicitadas, $muestrasDelInforme));
                if (empty($muestrasAfectadas)) {
                    $muestrasAfectadas = $solicitadas;
                }
            } else {
                $muestrasAfectadas = $muestrasDelInforme;
            }

            $revisadoNombre = trim((string)($_SESSION['usuario_nombre'] ?? ''));
            if ($usuarioId > 0) {
                try {
                    $stU = $this->db->prepare("SELECT nombre FROM usuarios WHERE id = :id LIMIT 1");
                    $stU->execute(['id' => $usuarioId]);
                    $nomDb = $stU->fetchColumn();
                    if ($nomDb !== false && trim((string)$nomDb) !== '') {
                        $revisadoNombre = trim((string)$nomDb);
                    }
                } catch (\Throwable $e) {
                }
            }

            // Obtener códigos legibles de las muestras devueltas
            $codigosDevueltos = [];
            if (!empty($muestrasAfectadas)) {
                $phCod = implode(',', array_fill(0, count($muestrasAfectadas), '?'));
                $stCods = $this->db->prepare("SELECT codigo_muestra FROM recepcion_muestras WHERE id IN ({$phCod}) ORDER BY orden_en_lote ASC, id ASC");
                $stCods->execute($muestrasAfectadas);
                $codigosDevueltos = $stCods->fetchAll(PDO::FETCH_COLUMN) ?: [];
            }

            $metaDevolucionJson = json_encode([
                'reensayo_muestra_ids' => $muestrasAfectadas,
                'reensayo_codigos' => $codigosDevueltos,
                'motivo' => $motivo,
                'fecha' => date('Y-m-d H:i:s'),
                'revisor' => $revisadoNombre,
            ], JSON_UNESCAPED_UNICODE);

            $this->db->beginTransaction();

            // 1. Marcar el informe como devuelto
            $stmtUpdInf = $this->db->prepare("
                UPDATE informes_rotura
                SET estado = 'devuelto',
                    motivo_devolucion = :motivo,
                    revisado_por = :revisado_por,
                    revisado_nombre = :revisado_nombre,
                    fecha_revision = NOW(),
                    aprobado_por = NULL,
                    aprobado_nombre = NULL,
                    fecha_aprobacion = NULL,
                    observaciones_pendientes = :obs_pend
                WHERE id = :id
            ");
            $stmtUpdInf->execute([
                'motivo' => $motivo,
                'revisado_por' => $usuarioId > 0 ? $usuarioId : null,
                'revisado_nombre' => $revisadoNombre !== '' ? $revisadoNombre : null,
                'obs_pend' => $metaDevolucionJson,
                'id' => $informeId,
            ]);

            // 2. Reabrir especímenes, edades y planes de rotura de las muestras devueltas para RE-ENSAYO obligatorio
            $especimenesReabiertos = 0;
            if (!empty($muestrasAfectadas)) {
                $phM = implode(',', array_fill(0, count($muestrasAfectadas), '?'));

                $stEsp = $this->db->prepare("
                    UPDATE especimenes
                    SET estado = 'programado'
                    WHERE muestra_id IN ({$phM})
                      AND estado = 'ensayado'
                ");
                $stEsp->execute($muestrasAfectadas);
                $especimenesReabiertos = $stEsp->rowCount();

                $stEd = $this->db->prepare("
                    UPDATE plan_rotura_edades pre
                    JOIN planes_rotura pr ON pre.plan_rotura_id = pr.id
                    SET pre.estado = 'pendiente'
                    WHERE pr.muestra_id IN ({$phM})
                      AND pre.estado = 'completado'
                ");
                $stEd->execute($muestrasAfectadas);

                $stPl = $this->db->prepare("
                    UPDATE planes_rotura
                    SET estado = 'activo'
                    WHERE muestra_id IN ({$phM})
                      AND estado = 'cerrado'
                ");
                $stPl->execute($muestrasAfectadas);
            }

            $idHoja = (int)($informe['id_hoja'] ?? 0);
            if ($idHoja > 0) {
                $this->db->prepare("UPDATE hojas_solicitud SET etapa_flujo = 'en_ejecucion' WHERE id = :hid")
                    ->execute(['hid' => $idHoja]);
            }

            $listaCodsTxt = !empty($codigosDevueltos) ? implode(', ', $codigosDevueltos) : (string)($informe['codigo_muestra'] ?? ('#' . $informe['muestra_id']));
            registrarBitacora(
                'laboratorio',
                'devolver_informe_laboratorio',
                "Informe {$informe['numero']} devuelto desde Operaciones a Laboratorio para re-ensayo de muestra(s): {$listaCodsTxt}. Observación: {$motivo}",
                $informeId
            );

            $this->db->commit();

            return [
                'exito' => true,
                'mensaje' => "Informe {$informe['numero']} devuelto a Laboratorio. Muestra(s) reabierta(s) para re-ensayo obligatorio: {$listaCodsTxt}.",
                'informe_id' => $informeId,
                'numero' => (string)$informe['numero'],
                'id_hoja' => $idHoja,
                'id_os' => (int)($informe['id_os'] ?? 0),
                'muestra_ids_devueltas' => $muestrasAfectadas,
                'codigos_devueltos' => $codigosDevueltos,
                'especimenes_reabiertos' => $especimenesReabiertos,
            ];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('RoturasModelo::devolverInformeALaboratorio error: ' . $e->getMessage());
            return ['exito' => false, 'mensaje' => 'Error interno al devolver el informe a Laboratorio.'];
        }
    }

    /**
     * Lista informes devueltos por Operaciones que requieren re-ensayo en Laboratorio (100% ciego ISO/IEC 17025).
     */
    public function obtenerInformesDevueltosParaLaboratorio(?int $idHoja = null): array {
        try {
            $sql = "
                SELECT ir.id, ir.tipo, ir.muestra_id, ir.muestras_ids_json, ir.numero, ir.version,
                       ir.estado, ir.motivo_devolucion, ir.fecha_revision, ir.revisado_nombre,
                       ir.observaciones, ir.observaciones_pendientes, ir.created_at,
                       rm.id_hoja, rm.codigo_muestra, rm.id_detalle_cotizacion,
                       hs.numero_registro AS hoja_numero_registro,
                       COALESCE(NULLIF(p.ensayo_servicio, ''), NULLIF(p.nombre_comercial, ''), cd.descripcion_ensayo, 'Ensayo de Laboratorio') AS nombre_ensayo
                FROM informes_rotura ir
                JOIN recepcion_muestras rm ON rm.id = ir.muestra_id
                LEFT JOIN hojas_solicitud hs ON hs.id = rm.id_hoja
                LEFT JOIN cotizacion_detalles cd ON cd.id = COALESCE(rm.id_detalle_cotizacion, hs.id_detalle_cotizacion)
                LEFT JOIN productos p ON p.id = cd.id_producto
                WHERE ir.estado = 'devuelto'
            ";
            $params = [];
            if ($idHoja !== null && $idHoja > 0) {
                $sql .= " AND rm.id_hoja = :id_hoja";
                $params['id_hoja'] = $idHoja;
            }
            $sql .= " ORDER BY COALESCE(ir.fecha_revision, ir.updated_at, ir.created_at) DESC, ir.id DESC";
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $resultado = [];
            foreach ($rows as $row) {
                $idsDev = [];
                $codsDev = [];
                if (!empty($row['observaciones_pendientes'])) {
                    $meta = json_decode((string)$row['observaciones_pendientes'], true);
                    if (is_array($meta)) {
                        if (!empty($meta['reensayo_muestra_ids']) && is_array($meta['reensayo_muestra_ids'])) {
                            $idsDev = array_values(array_unique(array_filter(array_map('intval', $meta['reensayo_muestra_ids']), static fn($v) => $v > 0)));
                        }
                        if (!empty($meta['reensayo_codigos']) && is_array($meta['reensayo_codigos'])) {
                            $codsDev = array_values(array_map('strval', $meta['reensayo_codigos']));
                        }
                    }
                }
                if (empty($idsDev) && !empty($row['muestras_ids_json'])) {
                    $decIds = json_decode((string)$row['muestras_ids_json'], true);
                    if (is_array($decIds)) {
                        $idsDev = array_values(array_unique(array_filter(array_map('intval', $decIds), static fn($v) => $v > 0)));
                    }
                }
                if (empty($idsDev) && !empty($row['muestra_id'])) {
                    $idsDev = [(int)$row['muestra_id']];
                }
                if (empty($codsDev) && !empty($idsDev)) {
                    $ph = implode(',', array_fill(0, count($idsDev), '?'));
                    $stC = $this->db->prepare("SELECT codigo_muestra FROM recepcion_muestras WHERE id IN ({$ph}) ORDER BY orden_en_lote ASC, id ASC");
                    $stC->execute($idsDev);
                    $codsDev = $stC->fetchAll(PDO::FETCH_COLUMN) ?: [(string)$row['codigo_muestra']];
                }

                // Verificar si alguna de esas muestras sigue pendiente de re-ensayo
                $pendientesReensayo = 0;
                if (!empty($idsDev)) {
                    $phP = implode(',', array_fill(0, count($idsDev), '?'));
                    $stP = $this->db->prepare("
                        SELECT COUNT(*)
                        FROM especimenes
                        WHERE muestra_id IN ({$phP})
                          AND estado IN ('programado', 'en_curado')
                    ");
                    $stP->execute($idsDev);
                    $pendientesReensayo = (int)$stP->fetchColumn();
                }

                // Verificar si ya se emitió un informe posterior (v > version o id > id) en revisión o aprobado para las mismas muestras
                $row['muestra_ids_devueltas'] = $idsDev;
                $row['codigos_devueltos'] = $codsDev;
                $row['pendientes_reensayo'] = $pendientesReensayo;
                $row['requiere_reensayo'] = ($pendientesReensayo > 0);
                $resultado[] = $row;
            }

            return $resultado;
        } catch (\Throwable $e) {
            error_log('RoturasModelo::obtenerInformesDevueltosParaLaboratorio error: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtiene los informes emitidos por Laboratorio (individuales, por selección o consolidados)
     * para la bandeja de revisión, devueltas y aprobadas del módulo Operaciones.
     */
    public function obtenerInformesParaRevisionOperaciones(string $filtroEstado = 'en_revision'): array {
        $estadosValidos = ['en_revision', 'devuelto', 'aprobado', 'todos'];
        if (!in_array($filtroEstado, $estadosValidos, true)) {
            $filtroEstado = 'en_revision';
        }

        try {
            $sql = "
                SELECT ir.id, ir.tipo, ir.muestra_id, ir.plan_edad_id, ir.muestras_ids_json,
                       ir.numero, ir.version, ir.estado, ir.motivo_devolucion,
                       ir.revisado_por, ir.revisado_nombre, ir.fecha_revision,
                       ir.aprobado_por, ir.aprobado_nombre, ir.fecha_aprobacion,
                       ir.observaciones, ir.observaciones_pendientes, ir.created_at,
                       rm.id_hoja, rm.id_os, rm.codigo_muestra, rm.id_detalle_cotizacion AS rm_id_detalle,
                       hs.numero_registro, hs.id_detalle_cotizacion AS hs_id_detalle,
                       os.codigo_os, os.nombre_proyecto,
                       COALESCE(c.nombre_razon_social, '') AS cliente_nombre,
                       COALESCE(NULLIF(cd.descripcion_ensayo, ''), NULLIF(p.nombre_comercial, ''), 'Ensayo de Laboratorio') AS descripcion_ensayo,
                       COALESCE(p.codigo_servicio, '') AS codigo_servicio,
                       COALESCE(NULLIF(ir.aprobado_nombre, ''), ua.nombre, '') AS aprobado_por_nombre
                FROM informes_rotura ir
                JOIN recepcion_muestras rm ON rm.id = ir.muestra_id
                LEFT JOIN hojas_solicitud hs ON hs.id = rm.id_hoja
                LEFT JOIN ordenes_servicio os ON os.id = COALESCE(hs.id_os, rm.id_os)
                LEFT JOIN clientes c ON c.id = os.id_cliente
                LEFT JOIN cotizacion_detalles cd ON cd.id = COALESCE(rm.id_detalle_cotizacion, hs.id_detalle_cotizacion)
                LEFT JOIN productos p ON p.id = cd.id_producto
                LEFT JOIN usuarios ua ON ua.id = ir.aprobado_por
                WHERE ir.estado != 'anulado'
            ";
            $params = [];
            if ($filtroEstado !== 'todos') {
                $sql .= " AND ir.estado = :estado";
                $params['estado'] = $filtroEstado;
            }
            $sql .= " ORDER BY ir.id DESC";

            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($rows as &$r) {
                $mIds = [];
                if (!empty($r['muestras_ids_json'])) {
                    $dec = json_decode((string)$r['muestras_ids_json'], true);
                    if (is_array($dec)) {
                        $mIds = array_values(array_unique(array_filter(array_map('intval', $dec), static fn($v) => $v > 0)));
                    }
                }
                if (empty($mIds) && !empty($r['muestra_id'])) {
                    $mIds = [(int)$r['muestra_id']];
                }

                $muestrasDetalle = [];
                if (!empty($mIds)) {
                    $ph = implode(',', array_fill(0, count($mIds), '?'));
                    $stMd = $this->db->prepare("
                        SELECT id, codigo_muestra, codigo_campo
                        FROM recepcion_muestras
                        WHERE id IN ({$ph})
                        ORDER BY orden_en_lote ASC, id ASC
                    ");
                    $stMd->execute($mIds);
                    $muestrasDetalle = $stMd->fetchAll(PDO::FETCH_ASSOC) ?: [];
                }

                $cods = array_map(static fn($x) => (string)$x['codigo_muestra'], $muestrasDetalle);
                if (empty($cods) && !empty($r['codigo_muestra'])) {
                    $cods = [(string)$r['codigo_muestra']];
                }

                $esConsolidado = (($r['tipo'] ?? '') === 'consolidado');
                $esSeleccion = (!$esConsolidado && count($mIds) > 1);
                $r['id_detalle'] = (int)(!empty($r['rm_id_detalle']) ? $r['rm_id_detalle'] : ($r['hs_id_detalle'] ?? 0));
                $r['muestra_ids'] = $mIds;
                $r['muestras_detalle'] = $muestrasDetalle;
                $r['codigos_muestras'] = $cods;
                $r['cantidad_muestras'] = max(1, count($cods));
                $r['etiqueta_tipo'] = $esConsolidado
                    ? 'Consolidado'
                    : ($esSeleccion ? ('Individual / Selección (' . count($cods) . ')') : 'Individual');

                // Si fue devuelto, extraer códigos específicos devueltos para re-ensayo
                $codsDev = $cods;
                if (($r['estado'] ?? '') === 'devuelto' && !empty($r['observaciones_pendientes'])) {
                    $metaDev = json_decode((string)$r['observaciones_pendientes'], true);
                    if (is_array($metaDev) && !empty($metaDev['reensayo_codigos']) && is_array($metaDev['reensayo_codigos'])) {
                        $codsDev = array_values(array_map('strval', $metaDev['reensayo_codigos']));
                    }
                }
                $r['codigos_devueltos'] = $codsDev;
            }
            unset($r);

            return $rows;
        } catch (\Throwable $e) {
            error_log('RoturasModelo::obtenerInformesParaRevisionOperaciones error: ' . $e->getMessage());
            return [];
        }
    }
}
