<?php

namespace Cycsa\Modulos\OrdenesServicio\Modelos;

use Cycsa\Nucleo\Conexion;
use PDO;
use Exception;

class OrdenServicioModelo {

    private PDO $db;
    private ?string $ultimoError = null;

    public function obtenerUltimoError(): ?string {
        return $this->ultimoError;
    }

    public function __construct() {
        $this->db = Conexion::obtenerInstancia();
    }

    /**
     * Verifica si la tabla ordenes_servicio ya cuenta con la columna duracion_meses.
     */
    private function tieneColumnaDuracionMeses(): bool {
        try {
            $cols = $this->db->query("SHOW COLUMNS FROM ordenes_servicio LIKE 'duracion_meses'")->fetchAll();
            return !empty($cols);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Genera un código correlativo único para la Orden de Servicio
     * Formato: YYYYXXX-ORDEN DE SERVICIO (Ej: 2026001-ORDEN DE SERVICIO)
     */
    public function generarCodigoOS(): string {
        $anio = date('Y');
        $sql = "SELECT COUNT(*) FROM ordenes_servicio WHERE codigo_os LIKE :anio";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['anio' => $anio . '%']);
        $count = $stmt->fetchColumn() + 1;
        
        $correlativo = str_pad($count, 3, '0', STR_PAD_LEFT);
        return "{$anio}{$correlativo}-ORDEN DE SERVICIO";
    }

    /**
     * Obtiene todas las órdenes de servicio con datos de cotización y cliente
     */
    public function obtenerTodas(string $busqueda = '', string $tab = 'activas', array $filtros = []): array {
        $sql = "SELECT os.*, 
                       cot.codigo AS cotizacion_codigo, 
                       cli.nombre_razon_social AS cliente_nombre,
                       cli_inf.nombre_razon_social AS cliente_informe_nombre,
                       cli_inf.nombre_razon_social AS cliente_informe,
                       cli_fac.nombre_razon_social AS cliente_factura_nombre,
                       cli_fac.nombre_razon_social AS cliente_factura,
                       COALESCE(NULLIF(os.atencion_a, ''), NULLIF(cot.atencion_a, ''), NULLIF(cli.contacto_nombre, ''), NULLIF(cli.contacto, ''), '') AS atencion_a,
                       COALESCE(NULLIF(os.nombre_proyecto, ''), NULLIF(cot.nombre_proyecto, ''), '') AS nombre_proyecto,
                       COALESCE(NULLIF(cot.direccion_proyecto, ''), NULLIF(cli.direccion, ''), '') AS direccion_proyecto,
                       COALESCE(NULLIF(os.forma_pago, ''), NULLIF(cot.condicion_pago, ''), 'Pago contra entrega') AS forma_pago,
                       COALESCE(cli.identificacion, cli.numero_ruc, cli.numero_cedula, '') AS cliente_rfc,
                       COALESCE(NULLIF(cli.direccion, ''), NULLIF(cot.direccion_proyecto, ''), '') AS cliente_direccion,
                       COALESCE(NULLIF(cli.telefono, ''), '') AS cliente_telefono,
                       COALESCE(NULLIF(cli.email, ''), NULLIF(cli.contacto_correo, ''), '') AS cliente_email,
                       pm.id AS id_pm, pm.fecha_ida, pm.fecha_llegada, pm.estado_muestreo, pm.observaciones_campo,
                       pm.lugar_muestreo, pm.cantidad_muestras_est, pm.num_muestreadores, pm.fecha_finalizacion,
                       t.nombre AS tecnico_nombre,
                       v.vehiculo_info,
                       hs.id AS id_hoja, hs.codigo_documento AS hoja_codigo, hs.muestras_json,
                       hs.nombre_persona_toma_muestra, hs.fecha_hora_toma_muestra
                FROM ordenes_servicio os
                JOIN cotizaciones cot ON os.id_cotizacion = cot.id
                JOIN clientes cli ON cot.id_cliente = cli.id
                LEFT JOIN clientes cli_inf ON cli_inf.id = COALESCE(os.id_cliente_informe, cot.id_cliente_informe, cot.id_cliente)
                LEFT JOIN clientes cli_fac ON cli_fac.id = COALESCE(os.id_cliente_factura, cot.id_cliente_factura, cot.id_cliente)
                LEFT JOIN programacion_muestreo pm ON pm.id_orden_servicio = os.id
                LEFT JOIN tecnicos t ON pm.id_tecnico = t.id
                LEFT JOIN (SELECT id, CONCAT(marca, ' ', modelo, ' (', placa, ')') AS vehiculo_info FROM vehiculos) v ON pm.id_vehiculo = v.id
                LEFT JOIN (
                    SELECT hs1.* FROM hojas_solicitud hs1
                    INNER JOIN (SELECT id_os, MAX(id) AS max_id FROM hojas_solicitud GROUP BY id_os) hs2 ON hs1.id = hs2.max_id
                ) hs ON hs.id_os = os.id";
        
        $where = [];
        $params = [];

        // Filtro por Tab
        $tab = strtolower(trim($tab));
        if ($tab === 'historico' || $tab === 'archivo') {
            $where[] = "os.estado IN ('Finalizado', 'Archivado', 'Cerrado')";
        } elseif ($tab === 'muestreo') {
            $where[] = "(os.estado NOT IN ('Finalizado', 'Archivado', 'Cerrado') OR os.estado IS NULL)";
            $where[] = "(os.requiere_muestreo = 1 OR os.requiere_muestreo = '1') AND (os.tecnico_muestreo IS NULL OR os.tecnico_muestreo = '' OR os.fecha_muestreo IS NULL OR pm.estado_muestreo IN ('Programado', 'En Proceso', 'En Campo') OR pm.id IS NULL)";
        } elseif ($tab === 'todas') {
            // Sin filtro de tab
        } else {
            // Default: 'activas'
            $where[] = "(os.estado NOT IN ('Finalizado', 'Archivado', 'Cerrado') OR os.estado IS NULL)";
        }

        // Filtro por Búsqueda (con paréntesis en los ORs)
        if ($busqueda !== '') {
            $where[] = "(os.codigo_os LIKE :q1 OR cot.codigo LIKE :q2 OR cli.nombre_razon_social LIKE :q3 OR os.nombre_proyecto LIKE :q4)";
            $term = '%' . trim($busqueda) . '%';
            $params['q1'] = $term;
            $params['q2'] = $term;
            $params['q3'] = $term;
            $params['q4'] = $term;
        }

        // Filtro directo por ID de O/S (para vista individual a pantalla completa)
        if (!empty($filtros['id_os'])) {
            $where[] = "os.id = :id_os_filtro";
            $params['id_os_filtro'] = (int)$filtros['id_os'];
        }

        // Filtros adicionales: estado exacto
        if (!empty($filtros['estado'])) {
            $where[] = "os.estado = :f_estado";
            $params['f_estado'] = $filtros['estado'];
        }

        // Filtros adicionales: desde / hasta (fecha_emision)
        if (!empty($filtros['desde'])) {
            $where[] = "os.fecha_emision >= :f_desde";
            $params['f_desde'] = $filtros['desde'] . ' 00:00:00';
        }
        if (!empty($filtros['hasta'])) {
            $where[] = "os.fecha_emision <= :f_hasta";
            $params['f_hasta'] = $filtros['hasta'] . ' 23:59:59';
        }

        if (!empty($where)) {
            $sql .= " WHERE " . implode(' AND ', $where);
        }

        $sql .= " ORDER BY os.id DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        $ordenes = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($ordenes as &$osItem) {
            $stmtDet = $this->db->prepare("
                SELECT cd.*, p.formato_id, fe.nombre AS formato_nombre, fe.archivo_markdown
                FROM cotizacion_detalles cd
                LEFT JOIN productos p ON cd.id_producto = p.id
                LEFT JOIN formatos_ensayos fe ON p.formato_id = fe.id
                WHERE cd.id_cotizacion = :id_cot
            ");
            $stmtDet->execute(['id_cot' => $osItem['id_cotizacion']]);
            $itemsRawOS = $stmtDet->fetchAll(PDO::FETCH_ASSOC);
            $osItem['items'] = function_exists('filtrarEnsayosOperativosSinLineaMensual')
                ? filtrarEnsayosOperativosSinLineaMensual($itemsRawOS)
                : $itemsRawOS;

            // Cargar todas las Hojas de Solicitud de la O/S (Soporte Contratos Activos y Múltiples RT-FM-13)
            $stmtHojas = $this->db->prepare("
                SELECT hs.id, hs.id_detalle_cotizacion, hs.id_producto, hs.ensayo_id, hs.codigo_documento, hs.numero_registro,
                       hs.fecha_creacion, hs.fecha_hora_toma_muestra, hs.fecha_hora_llegada_laboratorio,
                       hs.nombre_persona_toma_muestra, hs.nombre_persona_entrega_muestra, hs.muestras_json, hs.procedencia_punto_muestreo,
                       hs.recepcion_completa, hs.estado_revision_recepcion, hs.motivo_devolucion_recepcion, hs.nota_aprobacion_recepcion,
                       cd.descripcion_ensayo, cd.id_producto AS det_id_producto, cd.observaciones AS det_observaciones,
                       COALESCE(cd.codigo_servicio, p.codigo_servicio, '') AS codigo_servicio,
                       COALESCE(p.nombre_comercial, '') AS nombre_comercial
                FROM hojas_solicitud hs
                LEFT JOIN cotizacion_detalles cd ON hs.id_detalle_cotizacion = cd.id
                LEFT JOIN productos p ON (hs.id_producto = p.id OR cd.id_producto = p.id)
                WHERE hs.id_os = :id_os 
                ORDER BY hs.id ASC
            ");
            $stmtHojas->execute(['id_os' => $osItem['id']]);
            $hojasList = $stmtHojas->fetchAll(PDO::FETCH_ASSOC);
            foreach ($hojasList as &$hClean) {
                if (!empty($hClean['descripcion_ensayo']) && function_exists('esLineaComercialServicioMensual') && esLineaComercialServicioMensual([
                    'id_producto' => $hClean['det_id_producto'] ?? $hClean['id_producto'] ?? null,
                    'observaciones' => $hClean['det_observaciones'] ?? '',
                    'descripcion_ensayo' => $hClean['descripcion_ensayo'],
                ])) {
                    $hClean['descripcion_ensayo'] = '';
                }
            }
            unset($hClean);

            // Cargar documentos 40 B (programacion_muestreo) por hoja o generales de esta O/S
            $pmPorHoja = [];
            try {
                $stmtPmAll = $this->db->prepare("
                    SELECT pm.*, t.nombre AS tecnico_nombre,
                           CONCAT(COALESCE(v.marca, ''), ' ', COALESCE(v.modelo, ''), CASE WHEN v.placa IS NOT NULL AND v.placa <> '' THEN CONCAT(' (', v.placa, ')') ELSE '' END) AS vehiculo_info
                    FROM programacion_muestreo pm
                    LEFT JOIN tecnicos t ON pm.id_tecnico = t.id
                    LEFT JOIN vehiculos v ON pm.id_vehiculo = v.id
                    WHERE pm.id_orden_servicio = :id_os
                    ORDER BY pm.id ASC
                ");
                $stmtPmAll->execute(['id_os' => $osItem['id']]);
                foreach ($stmtPmAll->fetchAll(PDO::FETCH_ASSOC) as $pmRow) {
                    $hid = (int)($pmRow['id_hoja_solicitud'] ?? 0);
                    $pmPorHoja[$hid] = $pmRow;
                }
            } catch (\Throwable $e) {
                $pmPorHoja = [];
            }

            foreach ($hojasList as &$hItem) {
                $mArr = json_decode($hItem['muestras_json'] ?? '[]', true) ?: [];
                $hItem['total_muestras'] = count($mArr);
                $idH = (int)$hItem['id'];
                $hItem['fm40b'] = $pmPorHoja[$idH] ?? null;

                $infoRec = function_exists('obtenerCamposRecepcionParaDetalle')
                    ? obtenerCamposRecepcionParaDetalle(
                        $this->db,
                        !empty($hItem['id_detalle_cotizacion']) ? (int)$hItem['id_detalle_cotizacion'] : null,
                        !empty($hItem['id_producto']) ? (int)$hItem['id_producto'] : null
                    )
                    : ['campos_recepcion' => []];
                $requiereRec = !empty($infoRec['campos_recepcion']);
                $hItem['requiere_datos_recepcion'] = $requiereRec;

                $completas = 0;
                if ($requiereRec && function_exists('construirMapaDatosRecepcionPorHoja')) {
                    $mapaRec = construirMapaDatosRecepcionPorHoja($this->db, (int)$hItem['id']);
                    foreach ($mArr as $mRow) {
                        $codM = strtoupper(trim((string)($mRow['nombre_muestra'] ?? ($mRow['codigo_muestra'] ?? ''))));
                        if ($codM !== '' && !empty($mapaRec[$codM])) {
                            $completas++;
                        }
                    }
                    if ($hItem['total_muestras'] === 0 && !empty($mapaRec)) {
                        $completas = count($mapaRec);
                    }
                }
                $hItem['recepcion_muestras_completas'] = $completas;
            }
            unset($hItem);

            $osItem['hojas_servicio'] = $hojasList;
            $osItem['total_hojas'] = count($hojasList);
            $osItem['vigencia_contrato'] = function_exists('calcularVigenciaContratoOS')
                ? calcularVigenciaContratoOS($osItem)
                : [];
        }
        return $ordenes;
    }

    /**
     * Obtiene una Orden de Servicio por su ID
     */
    public function obtenerPorId(int $id, int $idHoja = 0): ?array {
        $colsOs = $this->columnasDe('ordenes_servicio');
        $colsCot = $this->columnasDe('cotizaciones');
        $selDirCli = in_array('direccion_cliente', $colsOs, true)
            ? (in_array('direccion_cliente', $colsCot, true)
                ? "COALESCE(NULLIF(os.direccion_cliente, ''), NULLIF(cot.direccion_cliente, ''), NULLIF(cli.direccion, ''), '') AS direccion_cliente,"
                : "COALESCE(NULLIF(os.direccion_cliente, ''), NULLIF(cli.direccion, ''), '') AS direccion_cliente,")
            : "COALESCE(NULLIF(cli.direccion, ''), '') AS direccion_cliente,";
        $selUbicProy = in_array('ubicacion_proyecto', $colsOs, true)
            ? "COALESCE(NULLIF(os.ubicacion_proyecto, ''), NULLIF(cot.direccion_proyecto, ''), '') AS ubicacion_proyecto,"
            : "COALESCE(NULLIF(cot.direccion_proyecto, ''), '') AS ubicacion_proyecto,";

        $sql = "SELECT os.*, 
                       cot.codigo AS cotizacion_codigo, 
                       cot.version AS cotizacion_version,
                       cot.es_mensual AS cotizacion_es_mensual,
                       cot.incluir_anexo_tecnico AS cotizacion_incluir_anexo_tecnico,
                       cot.anexo_tecnico AS cotizacion_anexo_tecnico,
                       cot.archivo_adjunto AS cotizacion_archivo_adjunto,
                       cot.contactos AS cotizacion_contactos,
                       cot.configuracion_notas AS cotizacion_configuracion_notas,
                       u_cot.nombre AS cotizacion_creador_nombre,
                       COALESCE(NULLIF(os.elaborado_por, ''), u_cot.nombre, 'Personal Autorizado') AS elaborado_por,
                       cli.nombre_razon_social AS cliente_nombre,
                       cli_inf.nombre_razon_social AS cliente_informe_nombre,
                       cli_fac.nombre_razon_social AS cliente_factura_nombre,
                       COALESCE(NULLIF(os.atencion_a, ''), NULLIF(cot.atencion_a, ''), NULLIF(cli.contacto_nombre, ''), NULLIF(cli.contacto, ''), '') AS atencion_a,
                       COALESCE(NULLIF(os.nombre_proyecto, ''), NULLIF(cot.nombre_proyecto, ''), '') AS nombre_proyecto,
                       COALESCE(NULLIF(cot.direccion_proyecto, ''), NULLIF(cli.direccion, ''), '') AS direccion_proyecto,
                       {$selDirCli}
                       {$selUbicProy}
                       COALESCE(NULLIF(os.forma_pago, ''), NULLIF(cot.condicion_pago, ''), 'Pago contra entrega') AS forma_pago,
                       COALESCE(cli.identificacion, cli.numero_ruc, cli.numero_cedula, '') AS cliente_rfc,
                       COALESCE(NULLIF(cli.direccion, ''), NULLIF(cot.direccion_proyecto, ''), '') AS cliente_direccion,
                       COALESCE(NULLIF(cli.telefono, ''), '') AS cliente_telefono,
                       COALESCE(NULLIF(cli.email, ''), NULLIF(cli.contacto_correo, ''), '') AS cliente_email
                FROM ordenes_servicio os
                JOIN cotizaciones cot ON os.id_cotizacion = cot.id
                LEFT JOIN usuarios u_cot ON cot.id_usuario_creador = u_cot.id
                JOIN clientes cli ON cot.id_cliente = cli.id
                LEFT JOIN clientes cli_inf ON cli_inf.id = COALESCE(os.id_cliente_informe, cot.id_cliente_informe, cot.id_cliente)
                LEFT JOIN clientes cli_fac ON cli_fac.id = COALESCE(os.id_cliente_factura, cot.id_cliente_factura, cot.id_cliente)
                WHERE os.id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id' => $id]);
        $os = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$os) {
            return null;
        }

        // Obtener programación de muestreo (priorizando la asociada a $idHoja si se especifica)
        $pmData = null;
        if ($idHoja > 0) {
            try {
                $stmtPmH = $this->db->prepare("
                    SELECT pm.*, t.nombre AS tecnico_nombre, v.marca, v.modelo, v.placa,
                           hs.numero_registro AS hoja_numero_registro, hs.codigo_documento AS hoja_codigo_documento,
                           COALESCE(cd.descripcion_ensayo, p.nombre_comercial, '') AS hoja_ensayo_nombre
                    FROM programacion_muestreo pm
                    LEFT JOIN tecnicos t ON pm.id_tecnico = t.id
                    LEFT JOIN vehiculos v ON pm.id_vehiculo = v.id
                    LEFT JOIN hojas_solicitud hs ON pm.id_hoja_solicitud = hs.id
                    LEFT JOIN cotizacion_detalles cd ON hs.id_detalle_cotizacion = cd.id
                    LEFT JOIN productos p ON hs.id_producto = p.id
                    WHERE pm.id_orden_servicio = :id_os AND pm.id_hoja_solicitud = :id_hoja
                    ORDER BY pm.id DESC LIMIT 1
                ");
                $stmtPmH->execute(['id_os' => $id, 'id_hoja' => $idHoja]);
                $pmData = $stmtPmH->fetch(PDO::FETCH_ASSOC) ?: null;
            } catch (\Throwable $e) {
                $pmData = null;
            }
        }
        if (!$pmData) {
            $sqlPm = "SELECT pm.*, t.nombre AS tecnico_nombre,
                             v.marca, v.modelo, v.placa
                      FROM programacion_muestreo pm
                      LEFT JOIN tecnicos t ON pm.id_tecnico = t.id
                      LEFT JOIN vehiculos v ON pm.id_vehiculo = v.id
                      WHERE pm.id_orden_servicio = :id_os
                      ORDER BY (pm.id_hoja_solicitud IS NULL) DESC, pm.id DESC
                      LIMIT 1";
            $stmtPm = $this->db->prepare($sqlPm);
            $stmtPm->execute(['id_os' => $id]);
            $pmData = $stmtPm->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        $os['programacion_muestreo'] = $pmData;
        $os['vigencia_contrato'] = function_exists('calcularVigenciaContratoOS')
            ? calcularVigenciaContratoOS($os)
            : [];

        // Obtener detalles de ensayos heredados de la cotización
        $sqlDet = "SELECT cd.*, 
                          COALESCE(cd.descripcion_ensayo, p.ensayo_servicio, p.nombre_comercial, '') AS nombre_ensayo, 
                          COALESCE(cd.codigo_servicio, p.codigo_servicio, '') AS codigo_servicio, 
                          COALESCE(cd.norma_astm, p.norma_astm, '') AS norma_astm,
                          COALESCE(cd.condiciones_muestra, p.condiciones_muestra, '') AS condiciones_muestra,
                          COALESCE(cd.procedimiento, p.procedimiento_muestreo, '') AS procedimiento,
                          COALESCE(cd.unidad_medida, p.unidad_medida, 'Unidad') AS unidad_medida,
                          COALESCE(p.codigo_hoja_campo, '') AS codigo_hoja_campo
                   FROM cotizacion_detalles cd
                   LEFT JOIN productos p ON cd.id_producto = p.id
                   WHERE cd.id_cotizacion = :id_cotizacion";
        $stmtDet = $this->db->prepare($sqlDet);
        $stmtDet->execute(['id_cotizacion' => $os['id_cotizacion']]);
        $ensayos = $stmtDet->fetchAll(PDO::FETCH_ASSOC);
        $idsPermitidos = $this->obtenerIdsPermitidos((int)$os['id']);
        foreach ($ensayos as &$ensayo) {
            $permitido = $idsPermitidos === null || in_array((int)$ensayo['id'], $idsPermitidos, true);
            $ensayo['permitido'] = $permitido ? 1 : 0;
        }
        unset($ensayo);
        $ensayosOperativosTodos = function_exists('filtrarEnsayosOperativosSinLineaMensual')
            ? filtrarEnsayosOperativosSinLineaMensual($ensayos)
            : $ensayos;
        $os['ensayos_todos'] = $ensayosOperativosTodos;
        $ensayosPermitidos = array_values(array_filter(
            $ensayosOperativosTodos,
            static fn(array $ensayo): bool => (int)($ensayo['permitido'] ?? 1) === 1
        ));
        $os['ensayos'] = $ensayosPermitidos;

        $trazas = $this->obtenerTrazabilidadMuestras((int)$os['id']);
        foreach ($os['ensayos'] as &$ensayo) {
            $idDetalle = (int)($ensayo['id'] ?? 0);
            $ensayo['codigos_laboratorio'] = $trazas['por_detalle'][$idDetalle] ?? [];
        }
        unset($ensayo);
        $os['codigos_muestra'] = $trazas['codigos'];
        $os['informes_vinculados'] = $this->obtenerInformesVinculados((int)$os['id']);
        $os['historial_versiones'] = $this->obtenerHistorialVersiones((int)$os['id']);
        $os['alerta_alcance_mensual'] = $this->verificarAlcanceMensual((int)$os['id']);

        try {
            $stmtHsDet = $this->db->prepare("
                SELECT hs.id, hs.numero_registro, hs.codigo_documento, hs.id_detalle_cotizacion, hs.id_producto,
                       hs.recepcion_completa, hs.estado_revision_recepcion, hs.motivo_devolucion_recepcion, hs.nota_aprobacion_recepcion,
                       COALESCE(cd.descripcion_ensayo, p.nombre_comercial, '') AS descripcion_ensayo
                FROM hojas_solicitud hs
                LEFT JOIN cotizacion_detalles cd ON hs.id_detalle_cotizacion = cd.id
                LEFT JOIN productos p ON COALESCE(hs.id_producto, cd.id_producto) = p.id
                WHERE hs.id_os = :id_os
                ORDER BY hs.id ASC
            ");
            $stmtHsDet->execute(['id_os' => (int)$os['id']]);
            $os['hojas_servicio'] = $stmtHsDet->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            $os['hojas_servicio'] = [];
        }

        // Remisiones de entrega vinculadas (CYCSA-RG-FM-41 / RLAB-...)
        $os['remisiones_vinculadas'] = [];
        if ($this->tablaExiste('remisiones_informes')) {
            try {
                $stmtRem = $this->db->prepare("
                    SELECT id, codigo_remision, modalidad_entrega, fecha_entrega, estado, persona_recibe
                    FROM remisiones_informes
                    WHERE id_os = :id_os AND estado <> 'Anulada'
                    ORDER BY id ASC
                ");
                $stmtRem->execute(['id_os' => (int)$os['id']]);
                $os['remisiones_vinculadas'] = $stmtRem->fetchAll(PDO::FETCH_ASSOC);
            } catch (\Throwable $e) {
                $os['remisiones_vinculadas'] = [];
            }
        }

        return $os;
    }

    /**
     * Registra (o actualiza) el snapshot de una versión histórica de una Orden de Servicio.
     */
    public function registrarSnapshotVersion(int $idOs, int $version, array $snapshot, ?string $motivo, ?int $usuarioId): bool {
        if ($idOs <= 0 || $version <= 0 || !$this->tablaExiste('ordenes_servicio_versiones')) {
            return false;
        }
        try {
            $stmt = $this->db->prepare("
                INSERT INTO ordenes_servicio_versiones (id_os, version, snapshot_json, motivo_cambio, usuario_id)
                VALUES (:id_os, :version, :snapshot_json, :motivo_cambio, :usuario_id)
                ON DUPLICATE KEY UPDATE
                    snapshot_json = VALUES(snapshot_json),
                    motivo_cambio = VALUES(motivo_cambio),
                    usuario_id = VALUES(usuario_id)
            ");
            return $stmt->execute([
                'id_os' => $idOs,
                'version' => $version,
                'snapshot_json' => json_encode($snapshot, JSON_UNESCAPED_UNICODE),
                'motivo_cambio' => $motivo,
                'usuario_id' => ($usuarioId !== null && $usuarioId > 0) ? $usuarioId : null,
            ]);
        } catch (\Throwable $e) {
            error_log('OrdenServicioModelo::registrarSnapshotVersion: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Devuelve el historial de versiones archivadas de una Orden de Servicio (más reciente primero).
     */
    public function obtenerHistorialVersiones(int $idOs): array {
        if ($idOs <= 0 || !$this->tablaExiste('ordenes_servicio_versiones')) {
            return [];
        }
        try {
            $stmt = $this->db->prepare("
                SELECT v.*, COALESCE(u.nombre, 'Sistema') AS usuario_nombre
                FROM ordenes_servicio_versiones v
                LEFT JOIN usuarios u ON v.usuario_id = u.id
                WHERE v.id_os = :id_os
                ORDER BY v.version DESC, v.id DESC
            ");
            $stmt->execute(['id_os' => $idOs]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            error_log('OrdenServicioModelo::obtenerHistorialVersiones: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Evalúa vigencia mensual/contrato largo, pertenencia a whitelist y consumo contra cuota mensual.
     *
     * @return array{
     *     tiene_alerta: bool,
     *     nivel: string,
     *     mensajes: array<int, string>,
     *     en_alcance: bool,
     *     consumo_mes: int,
     *     cuota_mensual: ?int,
     *     vigencia: array<string, mixed>
     * }
     */
    public function verificarAlcanceMensual(int $idOs, int $idProducto = 0, ?string $fechaReferencia = null): array {
        $resultado = [
            'tiene_alerta' => false,
            'nivel' => 'none',
            'mensajes' => [],
            'en_alcance' => true,
            'consumo_mes' => 0,
            'cuota_mensual' => null,
            'vigencia' => [],
        ];

        if ($idOs <= 0) {
            return $resultado;
        }

        try {
            $stmtOs = $this->db->prepare("SELECT * FROM ordenes_servicio WHERE id = :id LIMIT 1");
            $stmtOs->execute(['id' => $idOs]);
            $os = $stmtOs->fetch(PDO::FETCH_ASSOC);
            if (!$os) {
                return $resultado;
            }

            $fechaRef = ($fechaReferencia !== null && trim($fechaReferencia) !== '')
                ? date('Y-m-d', strtotime($fechaReferencia))
                : date('Y-m-d');
            $mesRef = substr($fechaRef, 0, 7);

            $vigencia = function_exists('calcularVigenciaContratoOS')
                ? calcularVigenciaContratoOS($os, $fechaRef)
                : [];
            $resultado['vigencia'] = $vigencia;

            $esMensual = !empty($os['es_multimes'])
                || (int)($os['duracion_meses'] ?? 0) > 0
                || !empty($vigencia['es_contrato_largo']);

            $mensajes = [];
            $nivel = 'none';
            $enAlcance = true;
            $consumoMes = 0;
            $cuotaMensual = null;

            if ($esMensual) {
                $estVig = (string)($vigencia['estado_vigencia'] ?? '');
                if ($estVig === 'vencido') {
                    $finTxt = !empty($vigencia['fecha_fin']) ? $vigencia['fecha_fin'] : 'fecha registrada';
                    $mensajes[] = "El contrato mensual/largo de esta O/S se encuentra vencido (fin: {$finTxt}).";
                    $nivel = 'danger';
                } elseif ($estVig === 'por_vencer') {
                    $diasRest = (int)($vigencia['dias_restantes'] ?? 0);
                    $mensajes[] = "El contrato mensual/largo está próximo a vencer ({$diasRest} día(s) restante(s)).";
                    if ($nivel === 'none') {
                        $nivel = 'warning';
                    }
                }
            }

            if ($this->tablaEnsayosPermitidosDisponible()) {
                $colsPerm = $this->columnasDe('orden_servicio_ensayos_permitidos');
                $tieneCuota = in_array('cuota_mensual', $colsPerm, true);
                $selCuota = $tieneCuota ? 'osep.cuota_mensual' : 'NULL AS cuota_mensual';

                $stmtPerm = $this->db->prepare("
                    SELECT osep.id_cotizacion_detalle, {$selCuota}, cd.id_producto,
                           COALESCE(cd.descripcion_ensayo, p.nombre_comercial, '') AS descripcion_ensayo
                    FROM orden_servicio_ensayos_permitidos osep
                    INNER JOIN cotizacion_detalles cd ON osep.id_cotizacion_detalle = cd.id
                    LEFT JOIN productos p ON cd.id_producto = p.id
                    WHERE osep.id_os = :id_os
                ");
                $stmtPerm->execute(['id_os' => $idOs]);
                $permitidos = $stmtPerm->fetchAll(PDO::FETCH_ASSOC);

                if (!empty($permitidos)) {
                    if ($idProducto > 0) {
                        $coincidencias = array_values(array_filter(
                            $permitidos,
                            static fn(array $r): bool => (int)($r['id_producto'] ?? 0) === $idProducto
                        ));

                        if (empty($coincidencias)) {
                            $enAlcance = false;
                            $mensajes[] = "Ensayo fuera de alcance: el producto #{$idProducto} no está habilitado en los ensayos permitidos de esta O/S.";
                            $nivel = 'danger';
                        } else {
                            $cuotaAcum = null;
                            foreach ($coincidencias as $cRow) {
                                if ($cRow['cuota_mensual'] !== null && (int)$cRow['cuota_mensual'] > 0) {
                                    $cuotaAcum = ($cuotaAcum ?? 0) + (int)$cRow['cuota_mensual'];
                                }
                            }
                            $cuotaMensual = $cuotaAcum;

                            $stmtCons = $this->db->prepare("
                                SELECT COUNT(*)
                                FROM hojas_solicitud
                                WHERE id_os = :id_os
                                  AND (id_producto = :prod1 OR ensayo_id = :prod2)
                                  AND DATE_FORMAT(COALESCE(fecha_hora_toma_muestra, fecha_creacion), '%Y-%m') = :mes
                            ");
                            $stmtCons->execute([
                                'id_os' => $idOs,
                                'prod1' => $idProducto,
                                'prod2' => $idProducto,
                                'mes' => $mesRef,
                            ]);
                            $consumoMes = (int)$stmtCons->fetchColumn();

                            if ($cuotaMensual !== null && $cuotaMensual > 0) {
                                if ($consumoMes >= $cuotaMensual) {
                                    $enAlcance = false;
                                    $mensajes[] = "Ensayo fuera de alcance mensual ({$mesRef}): se han registrado {$consumoMes} de {$cuotaMensual} hoja(s) permitida(s) al mes.";
                                    $nivel = 'danger';
                                } elseif (($consumoMes + 1) >= $cuotaMensual) {
                                    $mensajes[] = "Aviso de cuota mensual ({$mesRef}): {$consumoMes} de {$cuotaMensual} hoja(s) registrada(s) este mes (próximo a alcanzar el límite).";
                                    if ($nivel === 'none') {
                                        $nivel = 'warning';
                                    }
                                }
                            }
                        }
                    } else {
                        // Vista general de la O/S: revisar cuotas mensuales configuradas por producto
                        $cuotasPorProd = [];
                        foreach ($permitidos as $pRow) {
                            $pid = (int)($pRow['id_producto'] ?? 0);
                            if ($pid > 0 && $pRow['cuota_mensual'] !== null && (int)$pRow['cuota_mensual'] > 0) {
                                if (!isset($cuotasPorProd[$pid])) {
                                    $cuotasPorProd[$pid] = [
                                        'cuota' => 0,
                                        'nombre' => (string)($pRow['descripcion_ensayo'] ?: ('Producto #' . $pid)),
                                    ];
                                }
                                $cuotasPorProd[$pid]['cuota'] += (int)$pRow['cuota_mensual'];
                            }
                        }
                        foreach ($cuotasPorProd as $pid => $infoCuota) {
                            $stmtCons = $this->db->prepare("
                                SELECT COUNT(*)
                                FROM hojas_solicitud
                                WHERE id_os = :id_os
                                  AND (id_producto = :prod1 OR ensayo_id = :prod2)
                                  AND DATE_FORMAT(COALESCE(fecha_hora_toma_muestra, fecha_creacion), '%Y-%m') = :mes
                            ");
                            $stmtCons->execute([
                                'id_os' => $idOs,
                                'prod1' => $pid,
                                'prod2' => $pid,
                                'mes' => $mesRef,
                            ]);
                            $usadas = (int)$stmtCons->fetchColumn();
                            $consumoMes += $usadas;
                            $cuotaMensual = ($cuotaMensual ?? 0) + $infoCuota['cuota'];
                            if ($usadas >= $infoCuota['cuota']) {
                                $enAlcance = false;
                                $mensajes[] = "Cuota mensual alcanzada para \"{$infoCuota['nombre']}\" en {$mesRef}: {$usadas}/{$infoCuota['cuota']}.";
                                $nivel = 'danger';
                            } elseif ($usadas > 0 && ($usadas + 1) >= $infoCuota['cuota']) {
                                $mensajes[] = "Cuota mensual próxima al límite para \"{$infoCuota['nombre']}\" en {$mesRef}: {$usadas}/{$infoCuota['cuota']}.";
                                if ($nivel === 'none') {
                                    $nivel = 'warning';
                                }
                            }
                        }
                    }
                }
            }

            $resultado['tiene_alerta'] = !empty($mensajes);
            $resultado['nivel'] = $nivel;
            $resultado['mensajes'] = $mensajes;
            $resultado['en_alcance'] = $enAlcance;
            $resultado['consumo_mes'] = $consumoMes;
            $resultado['cuota_mensual'] = $cuotaMensual;
        } catch (\Throwable $e) {
            error_log('OrdenServicioModelo::verificarAlcanceMensual: ' . $e->getMessage());
        }

        return $resultado;
    }

    /**
     * Códigos de laboratorio (MS- y MC-) ya custodiados en recepción para la O/S.
     * La relación con el ensayo, cuando existe, sale de ensayo_edades.
     *
     * @return array{codigos: array<int, string>, por_detalle: array<int, array<int, string>>}
     */
    public function obtenerTrazabilidadMuestras(int $idOS): array {
        $vacio = ['codigos' => [], 'por_detalle' => []];
        if ($idOS <= 0 || !$this->tablaExiste('recepcion_muestras')) {
            return $vacio;
        }

        try {
            if ($this->tablaExiste('lotes_muestras') && $this->tablaExiste('ensayo_edades')) {
                $sql = "SELECT rm.codigo_muestra, ee.id_detalle_cotizacion
                        FROM recepcion_muestras rm
                        LEFT JOIN lotes_muestras lm ON lm.id_recepcion = rm.id
                        LEFT JOIN ensayo_edades ee ON ee.id_lote = lm.id
                        WHERE rm.id_os = :id_os
                        ORDER BY rm.id ASC, ee.id ASC";
            } else {
                $sql = "SELECT codigo_muestra, NULL AS id_detalle_cotizacion
                        FROM recepcion_muestras
                        WHERE id_os = :id_os
                        ORDER BY id ASC";
            }
            $stmt = $this->db->prepare($sql);
            $stmt->execute(['id_os' => $idOS]);
            $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            error_log('OrdenServicioModelo::obtenerTrazabilidadMuestras: ' . $e->getMessage());
            return $vacio;
        }

        $codigos = [];
        $porDetalle = [];
        foreach ($filas as $fila) {
            $codigo = trim((string)($fila['codigo_muestra'] ?? ''));
            if ($codigo === '') {
                continue;
            }
            $codigos[$codigo] = $codigo;
            $idDetalle = (int)($fila['id_detalle_cotizacion'] ?? 0);
            if ($idDetalle > 0) {
                $porDetalle[$idDetalle][$codigo] = $codigo;
            }
        }

        $porDetalleLista = [];
        foreach ($porDetalle as $idDetalle => $lista) {
            $porDetalleLista[$idDetalle] = array_values($lista);
        }

        return [
            'codigos' => array_values($codigos),
            'por_detalle' => $porDetalleLista,
        ];
    }

    /**
     * Informes oficiales ligados a la O/S por la cadena recepción → lote → informe.
     * El enlace de PDF solo se arma cuando el informe está aprobado.
     *
     * @return array<int, array{id: int, codigo: string, estado: string, aprobado: int, url_pdf: string}>
     */
    public function obtenerInformesVinculados(int $idOS): array {
        if ($idOS <= 0) {
            return [];
        }

        $informes = [];
        $informes = array_merge($informes, $this->informesControlDeOS($idOS));
        $informes = array_merge($informes, $this->informesRoturaDeOS($idOS));
        return array_values($informes);
    }

    /**
     * @return array<int, array{id: int, codigo: string, estado: string, aprobado: int, url_pdf: string}>
     */
    private function informesControlDeOS(int $idOS): array {
        if (!$this->tablaExiste('informes_control') || !$this->tablaExiste('lotes_muestras') || !$this->tablaExiste('recepcion_muestras')) {
            return [];
        }

        $colsIc = $this->columnasDe('informes_control');
        $selFechaEm = in_array('fecha_generacion', $colsIc, true) ? ', ic.fecha_generacion' : (in_array('created_at', $colsIc, true) ? ', ic.created_at AS fecha_generacion' : ', NULL AS fecha_generacion');
        $selFechaEnv = in_array('fecha_envio', $colsIc, true) ? ', ic.fecha_envio' : ', NULL AS fecha_envio';

        try {
            $stmt = $this->db->prepare(
                "SELECT ic.id, ic.codigo_informe, ic.codigo_completo, ic.estado_aprobacion{$selFechaEm}{$selFechaEnv}
                 FROM informes_control ic
                 INNER JOIN lotes_muestras lm ON ic.id_lote = lm.id
                 INNER JOIN recepcion_muestras rm ON lm.id_recepcion = rm.id
                 WHERE rm.id_os = :id_os
                 ORDER BY ic.id ASC"
            );
            $stmt->execute(['id_os' => $idOS]);
            $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            error_log('OrdenServicioModelo::informesControlDeOS: ' . $e->getMessage());
            return [];
        }

        $salida = [];
        $vistos = [];
        foreach ($filas as $fila) {
            $id = (int)($fila['id'] ?? 0);
            if ($id <= 0 || isset($vistos[$id])) {
                continue;
            }
            $vistos[$id] = true;
            $codigo = trim((string)($fila['codigo_completo'] ?? ''));
            if ($codigo === '') {
                $codigo = trim((string)($fila['codigo_informe'] ?? ''));
            }
            $estado = trim((string)($fila['estado_aprobacion'] ?? ''));
            $aprobado = $this->estadoInformeAprobado($estado);
            $salida[] = [
                'id' => $id,
                'codigo' => $codigo,
                'estado' => $estado,
                'fecha_emision' => !empty($fila['fecha_generacion']) ? date('Y-m-d', strtotime((string)$fila['fecha_generacion'])) : '',
                'fecha_envio' => !empty($fila['fecha_envio']) ? date('Y-m-d', strtotime((string)$fila['fecha_envio'])) : '',
                'aprobado' => $aprobado ? 1 : 0,
                'url_pdf' => $aprobado ? '/Cycsa/publico/informes/descargar?id=' . $id : '',
            ];
        }
        return $salida;
    }

    /**
     * @return array<int, array{id: int, codigo: string, estado: string, aprobado: int, url_pdf: string}>
     */
    private function informesRoturaDeOS(int $idOS): array {
        if (!$this->tablaExiste('informes_rotura') || !$this->tablaExiste('recepcion_muestras')) {
            return [];
        }
        $columnas = $this->columnasDe('informes_rotura');
        if (!in_array('muestra_id', $columnas, true) || !in_array('estado', $columnas, true)) {
            return [];
        }
        $colCodigo = in_array('numero', $columnas, true) ? 'numero' : (in_array('codigo', $columnas, true) ? 'codigo' : '');
        if ($colCodigo === '') {
            return [];
        }

        try {
            $stmt = $this->db->prepare(
                "SELECT ir.id, ir.`{$colCodigo}` AS codigo_informe, ir.estado
                 FROM informes_rotura ir
                 INNER JOIN recepcion_muestras rm ON ir.muestra_id = rm.id
                 WHERE rm.id_os = :id_os
                 ORDER BY ir.id ASC"
            );
            $stmt->execute(['id_os' => $idOS]);
            $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            error_log('OrdenServicioModelo::informesRoturaDeOS: ' . $e->getMessage());
            return [];
        }

        $salida = [];
        foreach ($filas as $fila) {
            $id = (int)($fila['id'] ?? 0);
            $codigo = trim((string)($fila['codigo_informe'] ?? ''));
            $estado = trim((string)($fila['estado'] ?? ''));
            if ($id <= 0 || $codigo === '') {
                continue;
            }
            $salida[] = [
                'id' => $id,
                'codigo' => $codigo,
                'estado' => $estado,
                'aprobado' => $this->estadoInformeAprobado($estado) ? 1 : 0,
                'url_pdf' => '',
            ];
        }
        return $salida;
    }

    private function estadoInformeAprobado(string $estado): bool {
        $normalizado = mb_strtolower(trim($estado), 'UTF-8');
        return $normalizado === 'aprobado' || $normalizado === 'approved';
    }

    private function tablaExiste(string $tabla): bool {
        if (!preg_match('/^[a-z0-9_]+$/', $tabla)) {
            return false;
        }
        $fila = $this->db->query('SHOW TABLES LIKE ' . $this->db->quote($tabla))->fetch(PDO::FETCH_NUM);
        return (bool)$fila;
    }

    /**
     * @return array<int, string>
     */
    private function columnasDe(string $tabla): array {
        if (!$this->tablaExiste($tabla)) {
            return [];
        }
        $columnas = $this->db->query('SHOW COLUMNS FROM `' . $tabla . '`')->fetchAll(PDO::FETCH_COLUMN);
        return array_map('strval', $columnas);
    }

    /**
     * Crea la tabla de whitelist si aún no existe.
     * No debe ejecutarse dentro de una transacción abierta cuando la tabla falta:
     * el DDL de MySQL confirma la transacción de forma implícita.
     */
    public function asegurarTablaEnsayosPermitidos(): void {
        if ($this->tablaEnsayosPermitidosDisponible()) {
            return;
        }
        $ruta = dirname(__DIR__, 4) . '/database/migrations/025_orden_servicio_ensayos_permitidos.php';
        if (!file_exists($ruta)) {
            return;
        }
        require_once $ruta;
        if (!function_exists('ejecutarMigracion025')) {
            return;
        }
        ob_start();
        try {
            ejecutarMigracion025($this->db);
        } finally {
            ob_end_clean();
        }
    }

    public function tablaEnsayosPermitidosDisponible(): bool {
        $fila = $this->db->query("SHOW TABLES LIKE 'orden_servicio_ensayos_permitidos'")->fetch(PDO::FETCH_NUM);
        return (bool)$fila;
    }

    /**
     * Inserta la whitelist fija de la O/S. No borra filas previas ni toca cotizacion_detalles.
     *
     * @param array<int|string> $idsDetalle
     */
    public function guardarEnsayosPermitidos(int $idOS, array $idsDetalle, ?int $creadoPor = null): bool {
        $this->asegurarTablaEnsayosPermitidos();
        if (!$this->tablaEnsayosPermitidosDisponible()) {
            throw new \RuntimeException('No fue posible preparar la whitelist de ensayos de la Orden de Servicio.');
        }

        $ids = $this->normalizarIdsDetalle($idsDetalle);
        if ($ids === []) {
            return false;
        }
        if (!$this->ensayosPertenecenACotizacionDeOS($idOS, $ids)) {
            throw new \InvalidArgumentException('Uno o más ensayos no pertenecen a la cotización de esta Orden de Servicio.');
        }

        $stmt = $this->db->prepare(
            "INSERT IGNORE INTO orden_servicio_ensayos_permitidos (id_os, id_cotizacion_detalle, creado_por, creado_en)
             VALUES (:id_os, :id_detalle, :creado_por, NOW())"
        );
        $creado = ($creadoPor !== null && $creadoPor > 0) ? $creadoPor : null;
        foreach ($ids as $idDetalle) {
            $stmt->execute([
                'id_os' => $idOS,
                'id_detalle' => $idDetalle,
                'creado_por' => $creado,
            ]);
        }
        return true;
    }

    /**
     * IDs de cotizacion_detalles habilitados.
     * null = legado / todos permitidos (la O/S no tiene filas de whitelist).
     *
     * @return array<int>|null
     */
    public function obtenerIdsPermitidos(int $idOS): ?array {
        if ($idOS <= 0 || !$this->tablaEnsayosPermitidosDisponible()) {
            return null;
        }
        $stmt = $this->db->prepare(
            "SELECT id_cotizacion_detalle
             FROM orden_servicio_ensayos_permitidos
             WHERE id_os = :id_os
             ORDER BY id_cotizacion_detalle ASC"
        );
        $stmt->execute(['id_os' => $idOS]);
        $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        return $ids === [] ? null : $ids;
    }

    public function esEnsayoPermitido(int $idOS, int $idDetalle): bool {
        $ids = $this->obtenerIdsPermitidos($idOS);
        if ($ids === null) {
            return true;
        }
        return in_array($idDetalle, $ids, true);
    }

    /**
     * @param array<int|string> $idsDetalle
     */
    public function ensayosPertenecenACotizacion(int $idCotizacion, array $idsDetalle): bool {
        $ids = $this->normalizarIdsDetalle($idsDetalle);
        if ($ids === [] || $idCotizacion <= 0) {
            return false;
        }
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM cotizacion_detalles WHERE id_cotizacion = ? AND id IN ($marcas)"
        );
        $stmt->execute(array_merge([$idCotizacion], $ids));
        return (int)$stmt->fetchColumn() === count($ids);
    }

    /**
     * @param array<int|string> $idsDetalle
     * @return array<int>
     */
    private function normalizarIdsDetalle(array $idsDetalle): array {
        $ids = [];
        foreach ($idsDetalle as $idDetalle) {
            $idDetalle = (int)$idDetalle;
            if ($idDetalle > 0) {
                $ids[$idDetalle] = $idDetalle;
            }
        }
        $lista = array_values($ids);
        sort($lista, SORT_NUMERIC);
        return $lista;
    }

    /**
     * @param array<int> $idsDetalle
     */
    private function ensayosPertenecenACotizacionDeOS(int $idOS, array $idsDetalle): bool {
        $stmt = $this->db->prepare("SELECT id_cotizacion FROM ordenes_servicio WHERE id = :id");
        $stmt->execute(['id' => $idOS]);
        $idCotizacion = (int)$stmt->fetchColumn();
        return $this->ensayosPertenecenACotizacion($idCotizacion, $idsDetalle);
    }

    /**
     * Guardar una nueva Orden de Servicio heredando datos de la cotización
     */
    public function crear(array $datos): int {
        $idClienteFactura = !empty($datos['id_cliente_factura']) ? (int)$datos['id_cliente_factura'] : (int)($datos['id_cliente'] ?? 0);
        $idClienteInforme = !empty($datos['id_cliente_informe']) ? (int)$datos['id_cliente_informe'] : (int)($datos['id_cliente'] ?? 0);
        $formaPago = trim($datos['forma_pago'] ?? ($datos['condicion_pago'] ?? ''));
        if ($formaPago === '') {
            $formaPago = (!empty($datos['condicion_comercial']) && $datos['condicion_comercial'] === 'credito') ? 'Crédito' : 'Pago contra entrega';
        }
        $condComercial = !empty($datos['condicion_comercial']) 
            ? trim($datos['condicion_comercial']) 
            : determinarCondicionComercial($formaPago);

        $esMultimes = isset($datos['es_multimes']) && ($datos['es_multimes'] === 1 || $datos['es_multimes'] === '1' || $datos['es_multimes'] === 'on' || $datos['es_multimes'] === true) ? 1 : 0;
        $duracionMeses = !empty($datos['duracion_meses']) ? max(1, (int)$datos['duracion_meses']) : null;
        $fechaInicio = !empty($datos['fecha_inicio']) ? trim((string)$datos['fecha_inicio']) : ($esMultimes ? date('Y-m-d') : null);
        $fechaFin = !empty($datos['fecha_fin']) ? trim((string)$datos['fecha_fin']) : null;
        if ($esMultimes && $fechaFin === null && $fechaInicio !== null && $duracionMeses !== null && function_exists('calcularFechaFinPorMesesOS')) {
            $fechaFin = calcularFechaFinPorMesesOS($fechaInicio, $duracionMeses);
        } elseif ($esMultimes && $duracionMeses === null && $fechaInicio !== null && $fechaFin !== null) {
            $vigTemp = function_exists('calcularVigenciaContratoOS') ? calcularVigenciaContratoOS(['es_multimes' => 1, 'fecha_inicio' => $fechaInicio, 'fecha_fin' => $fechaFin]) : [];
            $duracionMeses = $vigTemp['duracion_meses'] ?? null;
        }
        $periodicidad = !empty($datos['periodicidad']) ? trim($datos['periodicidad']) : 'Mensual';

        $tieneDuracion = $this->tieneColumnaDuracionMeses();
        $colsOsIns = $this->columnasDe('ordenes_servicio');
        $tieneDirCli = in_array('direccion_cliente', $colsOsIns, true);
        $tieneUbicProy = in_array('ubicacion_proyecto', $colsOsIns, true);
        $tieneDocsVinc = in_array('documentos_vinculados_json', $colsOsIns, true);

        $colsInsert = "codigo_os, id_cotizacion, cotizacion_version, id_cliente, id_cliente_factura, id_cliente_informe, condicion_comercial, elaborado_por, fecha_emision,
                    atencion_a, " . ($tieneDirCli ? "direccion_cliente, " : "") . "nombre_proyecto, " . ($tieneUbicProy ? "ubicacion_proyecto, " : "") . "forma_pago, notas_condiciones,
                    contactos_json, " . ($tieneDocsVinc ? "documentos_vinculados_json, " : "") . "requiere_muestreo, tipo_contrato, es_multimes, " . ($tieneDuracion ? "duracion_meses, " : "") . "fecha_inicio, fecha_fin, periodicidad, estado";
        $valsInsert = ":codigo_os, :id_cotizacion, :cotizacion_version, :id_cliente, :id_cliente_factura, :id_cliente_informe, :condicion_comercial, :elaborado_por, :fecha_emision,
                    :atencion_a, " . ($tieneDirCli ? ":direccion_cliente, " : "") . ":nombre_proyecto, " . ($tieneUbicProy ? ":ubicacion_proyecto, " : "") . ":forma_pago, :notas_condiciones,
                    :contactos_json, " . ($tieneDocsVinc ? ":documentos_vinculados_json, " : "") . ":requiere_muestreo, :tipo_contrato, :es_multimes, " . ($tieneDuracion ? ":duracion_meses, " : "") . ":fecha_inicio, :fecha_fin, :periodicidad, :estado";

        $sql = "INSERT INTO ordenes_servicio ({$colsInsert}) VALUES ({$valsInsert})";

        $paramsInsert = [
            'codigo_os' => $datos['codigo_os'],
            'id_cotizacion' => $datos['id_cotizacion'],
            'cotizacion_version' => !empty($datos['cotizacion_version']) ? (int)$datos['cotizacion_version'] : 1,
            'id_cliente' => $idClienteFactura,
            'id_cliente_factura' => $idClienteFactura,
            'id_cliente_informe' => $idClienteInforme,
            'condicion_comercial' => $condComercial,
            'elaborado_por' => $datos['elaborado_por'] ?? ($_SESSION['usuario_nombre'] ?? 'Sistema'),
            'fecha_emision' => $datos['fecha_emision'] ?? date('Y-m-d'),
            'atencion_a' => $datos['atencion_a'] ?? '',
            'nombre_proyecto' => $datos['nombre_proyecto'] ?? '',
            'forma_pago' => $formaPago,
            'notas_condiciones' => $datos['notas_condiciones'] ?? '',
            'contactos_json' => is_array($datos['contactos_json'] ?? null) ? json_encode($datos['contactos_json'], JSON_UNESCAPED_UNICODE) : ($datos['contactos_json'] ?? '[]'),
            'requiere_muestreo' => !empty($datos['requiere_muestreo']) ? 1 : 0,
            'tipo_contrato' => $datos['tipo_contrato'] ?? 'Puntual',
            'es_multimes' => $esMultimes,
            'fecha_inicio' => $fechaInicio,
            'fecha_fin' => $fechaFin,
            'periodicidad' => $periodicidad,
            'estado' => $datos['estado'] ?? 'Borrador'
        ];
        if ($tieneDirCli) {
            $paramsInsert['direccion_cliente'] = trim((string)($datos['direccion_cliente'] ?? ''));
        }
        if ($tieneUbicProy) {
            $paramsInsert['ubicacion_proyecto'] = trim((string)($datos['ubicacion_proyecto'] ?? ''));
        }
        if ($tieneDocsVinc) {
            $docsV = $datos['documentos_vinculados_json'] ?? [];
            $paramsInsert['documentos_vinculados_json'] = is_array($docsV) ? json_encode($docsV, JSON_UNESCAPED_UNICODE) : (string)$docsV;
        }
        if ($tieneDuracion) {
            $paramsInsert['duracion_meses'] = $esMultimes ? $duracionMeses : null;
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($paramsInsert);

        $idInsertado = (int)$this->db->lastInsertId();
        if ($idInsertado <= 0 && !empty($datos['codigo_os'])) {
            $stmtSelect = $this->db->prepare("SELECT id FROM ordenes_servicio WHERE codigo_os = :codigo LIMIT 1");
            $stmtSelect->execute(['codigo' => $datos['codigo_os']]);
            $idInsertado = (int)$stmtSelect->fetchColumn();
        }

        return $idInsertado;
    }

    /**
     * Actualiza los campos editables de una Orden de Servicio
     */
    public function actualizar(int $idOS, array $datos): bool {
        if ($idOS <= 0) {
            $this->ultimoError = 'ID de Orden de Servicio inválido.';
            return false;
        }

        $stmtActual = $this->db->prepare("SELECT * FROM ordenes_servicio WHERE id = :id");
        $stmtActual->execute(['id' => $idOS]);
        $actual = $stmtActual->fetch(PDO::FETCH_ASSOC);

        if (!$actual) {
            $this->ultimoError = 'Orden de Servicio no encontrada.';
            return false;
        }

        $estadoActual = $actual['estado'] ?? '';
        if (in_array($estadoActual, ['Finalizado', 'Archivado', 'Cerrado'], true)) {
            $this->ultimoError = 'La Orden de Servicio está cerrada o archivada y no admite modificaciones.';
            return false;
        }

        $idClienteFactura = !empty($datos['id_cliente_factura']) ? (int)$datos['id_cliente_factura'] : null;
        $idClienteInforme = !empty($datos['id_cliente_informe']) ? (int)$datos['id_cliente_informe'] : null;
        $formaPago = trim($datos['forma_pago'] ?? '');
        $condComercial = !empty($datos['condicion_comercial'])
            ? trim($datos['condicion_comercial'])
            : (function_exists('determinarCondicionComercial') ? determinarCondicionComercial($formaPago) : 'contado');

        $esMultimes = isset($datos['es_multimes']) && ($datos['es_multimes'] === 1 || $datos['es_multimes'] === '1' || $datos['es_multimes'] === 'on' || $datos['es_multimes'] === true) ? 1 : 0;
        $duracionMeses = !empty($datos['duracion_meses']) ? max(1, (int)$datos['duracion_meses']) : null;
        $fechaInicio = !empty($datos['fecha_inicio']) ? trim((string)$datos['fecha_inicio']) : ($esMultimes ? date('Y-m-d') : null);
        $fechaFin = !empty($datos['fecha_fin']) ? trim((string)$datos['fecha_fin']) : null;
        if ($esMultimes && $fechaFin === null && $fechaInicio !== null && $duracionMeses !== null && function_exists('calcularFechaFinPorMesesOS')) {
            $fechaFin = calcularFechaFinPorMesesOS($fechaInicio, $duracionMeses);
        } elseif ($esMultimes && $duracionMeses === null && $fechaInicio !== null && $fechaFin !== null) {
            $vigTemp = function_exists('calcularVigenciaContratoOS') ? calcularVigenciaContratoOS(['es_multimes' => 1, 'fecha_inicio' => $fechaInicio, 'fecha_fin' => $fechaFin]) : [];
            $duracionMeses = $vigTemp['duracion_meses'] ?? null;
        }
        $periodicidad = !empty($datos['periodicidad']) ? trim($datos['periodicidad']) : 'Mensual';

        // Regla de consistencia: Si el estado actual es 'Aprobada' y se actualiza la O/S, transicionar a 'Estado 2: Revision'
        $nuevoEstado = $estadoActual;
        if (isset($datos['estado'])) {
            $nuevoEstado = trim($datos['estado']);
        } elseif (esOrdenServicioAprobada($estadoActual)) {
            $nuevoEstado = 'Estado 2: Revision';
        }

        // 2.5 Versionado de O/S: cuando se modifica una O/S aprobada (o se solicita nueva versión con motivo)
        $motivoCambio = trim((string)($datos['motivo_cambio_version'] ?? ($datos['motivo_cambio'] ?? '')));
        $forzarNuevaVersion = !empty($datos['nueva_version']) || $motivoCambio !== '';
        $debeVersionar = $forzarNuevaVersion || (esOrdenServicioAprobada($estadoActual) && $nuevoEstado === 'Estado 2: Revision');

        $colsOs = $this->columnasDe('ordenes_servicio');
        $tieneColVersion = in_array('version', $colsOs, true);
        $tieneColMotivoVer = in_array('motivo_cambio_version', $colsOs, true);

        $versionSet = '';
        $motivoSet = '';
        $nuevaVersion = max(1, (int)($actual['version'] ?? 1));
        if ($debeVersionar) {
            if ($motivoCambio === '') {
                $motivoCambio = 'Modificación en O/S aprobada';
            }
            $usuarioSnap = isset($datos['usuario_id'])
                ? (int)$datos['usuario_id']
                : (isset($_SESSION['usuario_id']) ? (int)$_SESSION['usuario_id'] : null);
            $this->registrarSnapshotVersion($idOS, $nuevaVersion, $actual, $motivoCambio, $usuarioSnap);
            $nuevaVersion++;
            $nuevoEstado = 'Estado 2: Revision';
            if ($tieneColVersion) {
                $versionSet = "version = :version,";
            }
            if ($tieneColMotivoVer) {
                $motivoSet = "motivo_cambio_version = :motivo_cambio_version,";
            }
        }

        $tieneDuracion = $this->tieneColumnaDuracionMeses();
        $duracionSet = $tieneDuracion ? "duracion_meses = :duracion_meses," : "";
        $tieneDirCliUpd = in_array('direccion_cliente', $colsOs, true);
        $tieneUbicProyUpd = in_array('ubicacion_proyecto', $colsOs, true);
        $tieneDocsVincUpd = in_array('documentos_vinculados_json', $colsOs, true);
        $extraSet = ($tieneDirCliUpd ? "direccion_cliente = :direccion_cliente," : "")
            . ($tieneUbicProyUpd ? "ubicacion_proyecto = :ubicacion_proyecto," : "")
            . ($tieneDocsVincUpd ? "documentos_vinculados_json = :documentos_vinculados_json," : "");

        $sql = "UPDATE ordenes_servicio SET 
                    atencion_a = :atencion_a,
                    nombre_proyecto = :nombre_proyecto,
                    forma_pago = :forma_pago,
                    condicion_comercial = :condicion_comercial,
                    id_cliente_factura = :id_cliente_factura,
                    id_cliente_informe = :id_cliente_informe,
                    notas_condiciones = :notas_condiciones,
                    contactos_json = :contactos_json,
                    {$extraSet}
                    tipo_contrato = :tipo_contrato,
                    es_multimes = :es_multimes,
                    {$duracionSet}
                    fecha_inicio = :fecha_inicio,
                    fecha_fin = :fecha_fin,
                    periodicidad = :periodicidad,
                    {$versionSet}
                    {$motivoSet}
                    estado = :estado
                WHERE id = :id";

        $paramsUpd = [
            'id' => $idOS,
            'atencion_a' => $datos['atencion_a'] ?? '',
            'nombre_proyecto' => $datos['nombre_proyecto'] ?? '',
            'forma_pago' => $formaPago,
            'condicion_comercial' => $condComercial,
            'id_cliente_factura' => $idClienteFactura,
            'id_cliente_informe' => $idClienteInforme,
            'notas_condiciones' => $datos['notas_condiciones'] ?? '',
            'contactos_json' => is_array($datos['contactos_json'] ?? null) ? json_encode($datos['contactos_json'], JSON_UNESCAPED_UNICODE) : ($datos['contactos_json'] ?? '[]'),
            'tipo_contrato' => !empty($datos['tipo_contrato']) ? trim($datos['tipo_contrato']) : 'Puntual',
            'es_multimes' => $esMultimes,
            'fecha_inicio' => $fechaInicio,
            'fecha_fin' => $fechaFin,
            'periodicidad' => $periodicidad,
            'estado' => $nuevoEstado
        ];
        if ($tieneDirCliUpd) {
            $paramsUpd['direccion_cliente'] = array_key_exists('direccion_cliente', $datos) ? trim((string)$datos['direccion_cliente']) : ($actual['direccion_cliente'] ?? '');
        }
        if ($tieneUbicProyUpd) {
            $paramsUpd['ubicacion_proyecto'] = array_key_exists('ubicacion_proyecto', $datos) ? trim((string)$datos['ubicacion_proyecto']) : ($actual['ubicacion_proyecto'] ?? '');
        }
        if ($tieneDocsVincUpd) {
            if (array_key_exists('documentos_vinculados_json', $datos)) {
                $dv = $datos['documentos_vinculados_json'];
                $paramsUpd['documentos_vinculados_json'] = is_array($dv) ? json_encode($dv, JSON_UNESCAPED_UNICODE) : (string)$dv;
            } else {
                $paramsUpd['documentos_vinculados_json'] = $actual['documentos_vinculados_json'] ?? null;
            }
        }
        if ($tieneDuracion) {
            $paramsUpd['duracion_meses'] = $esMultimes ? $duracionMeses : null;
        }
        if ($debeVersionar && $tieneColVersion) {
            $paramsUpd['version'] = $nuevaVersion;
        }
        if ($debeVersionar && $tieneColMotivoVer) {
            $paramsUpd['motivo_cambio_version'] = $motivoCambio;
        }

        $stmt = $this->db->prepare($sql);
        return $stmt->execute($paramsUpd);
    }

    /**
     * Configura o actualiza el período mensual / duración de contrato largo de una O/S
     * SIN alterar su estado operativo ni exigir re-aprobación si ya está aceptada.
     */
    public function actualizarPeriodoContrato(int $idOS, array $datos): bool {
        $osActual = $this->obtenerPorId($idOS);
        if (!$osActual) {
            $this->ultimoError = 'Orden de Servicio no encontrada.';
            return false;
        }
        $estadoActual = (string)($osActual['estado'] ?? '');
        if (in_array($estadoActual, ['Finalizado', 'Archivado', 'Cerrado'], true)) {
            $this->ultimoError = 'La Orden de Servicio está cerrada o archivada y no admite cambios.';
            return false;
        }

        $esMultimes = !empty($datos['es_multimes']) && ($datos['es_multimes'] === 1 || $datos['es_multimes'] === '1' || $datos['es_multimes'] === 'on' || $datos['es_multimes'] === true) ? 1 : 0;
        $tipoContrato = !empty($datos['tipo_contrato'])
            ? trim((string)$datos['tipo_contrato'])
            : ($esMultimes ? 'Marco' : 'Puntual');
        if ($esMultimes && !in_array($tipoContrato, ['Marco', 'Contrato Activo', 'Contrato Largo', 'Abierto'], true)) {
            $tipoContrato = 'Marco';
        } elseif (!$esMultimes) {
            $tipoContrato = 'Puntual';
        }

        $duracionMeses = !empty($datos['duracion_meses']) ? max(1, (int)$datos['duracion_meses']) : null;
        $fechaInicio = !empty($datos['fecha_inicio']) ? trim((string)$datos['fecha_inicio']) : ($esMultimes ? date('Y-m-d') : null);
        $fechaFin = !empty($datos['fecha_fin']) ? trim((string)$datos['fecha_fin']) : null;
        $periodicidad = !empty($datos['periodicidad']) ? trim((string)$datos['periodicidad']) : 'Mensual';

        if ($esMultimes) {
            if ($fechaFin === null && $fechaInicio !== null && $duracionMeses !== null && function_exists('calcularFechaFinPorMesesOS')) {
                $fechaFin = calcularFechaFinPorMesesOS($fechaInicio, $duracionMeses);
            }
            if ($duracionMeses === null && $fechaInicio !== null && $fechaFin !== null && function_exists('calcularVigenciaContratoOS')) {
                $vig = calcularVigenciaContratoOS([
                    'es_multimes' => 1,
                    'tipo_contrato' => $tipoContrato,
                    'fecha_inicio' => $fechaInicio,
                    'fecha_fin' => $fechaFin,
                ]);
                $duracionMeses = $vig['duracion_meses'] ?? null;
            }
        } else {
            $duracionMeses = null;
            $fechaInicio = null;
            $fechaFin = null;
        }

        $tieneDuracion = $this->tieneColumnaDuracionMeses();
        $sql = $tieneDuracion
            ? "UPDATE ordenes_servicio SET tipo_contrato = :tipo, es_multimes = :multimes, duracion_meses = :duracion, fecha_inicio = :fini, fecha_fin = :ffin, periodicidad = :per WHERE id = :id"
            : "UPDATE ordenes_servicio SET tipo_contrato = :tipo, es_multimes = :multimes, fecha_inicio = :fini, fecha_fin = :ffin, periodicidad = :per WHERE id = :id";

        $params = [
            'id' => $idOS,
            'tipo' => $tipoContrato,
            'multimes' => $esMultimes,
            'fini' => $fechaInicio,
            'ffin' => $fechaFin,
            'per' => $periodicidad,
        ];
        if ($tieneDuracion) {
            $params['duracion'] = $duracionMeses;
        }

        return $this->db->prepare($sql)->execute($params);
    }


    /**
     * Registrar o actualizar la programación de muestreo
     */
    public function guardarProgramacionMuestreo(int $idOS, array $datos): bool {
        $tieneColHoja = false;
        try {
            $colsPm = $this->db->query("SHOW COLUMNS FROM programacion_muestreo LIKE 'id_hoja_solicitud'")->fetchAll();
            $tieneColHoja = !empty($colsPm);
        } catch (\Throwable $e) {
            $tieneColHoja = false;
        }

        $idHojaSolicitud = ($tieneColHoja && !empty($datos['id_hoja_solicitud'])) ? (int)$datos['id_hoja_solicitud'] : null;

        $existente = false;
        if ($tieneColHoja && $idHojaSolicitud > 0) {
            $stmtCheck = $this->db->prepare("SELECT id FROM programacion_muestreo WHERE id_orden_servicio = :id_os AND id_hoja_solicitud = :id_hoja LIMIT 1");
            $stmtCheck->execute(['id_os' => $idOS, 'id_hoja' => $idHojaSolicitud]);
            $existente = $stmtCheck->fetchColumn();
        } else {
            $sqlCheck = $tieneColHoja
                ? "SELECT id FROM programacion_muestreo WHERE id_orden_servicio = :id_os ORDER BY (id_hoja_solicitud IS NULL) DESC, id ASC LIMIT 1"
                : "SELECT id FROM programacion_muestreo WHERE id_orden_servicio = :id_os LIMIT 1";
            $stmtCheck = $this->db->prepare($sqlCheck);
            $stmtCheck->execute(['id_os' => $idOS]);
            $existente = $stmtCheck->fetchColumn();
        }

        $estadoMuestreo = $datos['estado_muestreo'] ?? 'En Campo';
        if (!in_array($estadoMuestreo, ['Programado', 'En Campo', 'Finalizado'])) {
            $estadoMuestreo = 'En Campo';
        }
        $esFinalizado = ($estadoMuestreo === 'Finalizado');

        if ($existente) {
            $setHojaSql = $tieneColHoja ? "id_hoja_solicitud = COALESCE(:id_hoja, id_hoja_solicitud)," : "";
            $sql = "UPDATE programacion_muestreo SET
                        {$setHojaSql}
                        fecha_ida = :fecha_ida,
                        fecha_llegada = :fecha_llegada,
                        id_tecnico = :id_tecnico,
                        id_vehiculo = :id_vehiculo,
                        observaciones_campo = :observaciones_campo,
                        estado_muestreo = :estado_muestreo,
                        fecha_finalizacion = IF(:es_finalizado = 1, NOW(), fecha_finalizacion),
                        lugar_muestreo = :lugar_muestreo,
                        cantidad_muestras_est = :cantidad_muestras_est,
                        num_muestreadores = :num_muestreadores,
                        checklist_json = :checklist_json
                    WHERE id = :pm_id";
        } else {
            if ($tieneColHoja) {
                $sql = "INSERT INTO programacion_muestreo (
                            id_orden_servicio, id_hoja_solicitud, fecha_ida, fecha_llegada, id_tecnico, id_vehiculo, 
                            observaciones_campo, estado_muestreo, fecha_finalizacion, lugar_muestreo, cantidad_muestras_est, 
                            num_muestreadores, checklist_json
                        ) VALUES (
                            :id_os, :id_hoja, :fecha_ida, :fecha_llegada, :id_tecnico, :id_vehiculo, 
                            :observaciones_campo, :estado_muestreo, IF(:es_finalizado = 1, NOW(), NULL), :lugar_muestreo, :cantidad_muestras_est, 
                            :num_muestreadores, :checklist_json
                        )";
            } else {
                $sql = "INSERT INTO programacion_muestreo (
                            id_orden_servicio, fecha_ida, fecha_llegada, id_tecnico, id_vehiculo, 
                            observaciones_campo, estado_muestreo, fecha_finalizacion, lugar_muestreo, cantidad_muestras_est, 
                            num_muestreadores, checklist_json
                        ) VALUES (
                            :id_os, :fecha_ida, :fecha_llegada, :id_tecnico, :id_vehiculo, 
                            :observaciones_campo, :estado_muestreo, IF(:es_finalizado = 1, NOW(), NULL), :lugar_muestreo, :cantidad_muestras_est, 
                            :num_muestreadores, :checklist_json
                        )";
            }
        }

        $idTecnicoVal = (!empty($datos['id_tecnico']) && (int)$datos['id_tecnico'] > 0) ? (int)$datos['id_tecnico'] : null;
        $idVehiculoVal = (!empty($datos['id_vehiculo']) && (int)$datos['id_vehiculo'] > 0) ? (int)$datos['id_vehiculo'] : null;

        $paramsExec = [
            'fecha_ida' => $datos['fecha_ida'],
            'fecha_llegada' => $datos['fecha_llegada'],
            'id_tecnico' => $idTecnicoVal,
            'id_vehiculo' => $idVehiculoVal,
            'observaciones_campo' => $datos['observaciones_campo'] ?? null,
            'estado_muestreo' => $estadoMuestreo,
            'es_finalizado' => $esFinalizado ? 1 : 0,
            'lugar_muestreo' => $datos['lugar_muestreo'] ?? null,
            'cantidad_muestras_est' => $datos['cantidad_muestras_est'] ?? null,
            'num_muestreadores' => (int)($datos['num_muestreadores'] ?? 1),
            'checklist_json' => $datos['checklist_json'] ?? null
        ];
        if ($existente) {
            $paramsExec['pm_id'] = (int)$existente;
            if ($tieneColHoja) {
                $paramsExec['id_hoja'] = $idHojaSolicitud;
            }
        } else {
            $paramsExec['id_os'] = $idOS;
            if ($tieneColHoja) {
                $paramsExec['id_hoja'] = $idHojaSolicitud;
            }
        }

        $stmt = $this->db->prepare($sql);
        $res = $stmt->execute($paramsExec);

        // Actualizar estado de la Orden de Servicio sin retroceder estados operativos avanzados o cerrados
        $estadoOS = $esFinalizado ? 'Estado 3B: Ejecucion Muestreo' : 'Estado 3A: Programacion Muestreo';
        $stmtState = $this->db->prepare("
            UPDATE ordenes_servicio
            SET requiere_muestreo = 1,
                estado = CASE
                    WHEN estado IN ('Estado 3C: Espera Muestreo', 'Estado 4: Ingreso Laboratorio', 'En Proceso', 'Estado 5: Solicitud Tecnicos', 'Estado 6: Ejecucion Ensayos', 'Estado 7: Revision Resultados', 'Finalizado', 'Archivado', 'Cerrado') THEN estado
                    ELSE :estado
                END
            WHERE id = :id
        ");
        $stmtState->execute([
            'estado' => $estadoOS,
            'id' => $idOS
        ]);

        return $res;
    }

    /**
     * Marcar la orden como que requiere muestreo en campo
     */
    public function marcarRequiereMuestreo(int $idOS): bool {
        $stmt = $this->db->prepare("
            UPDATE ordenes_servicio 
            SET requiere_muestreo = 1, 
                estado = CASE 
                    WHEN estado IN ('Aprobada', 'Estado 3: Aprobada', 'Estado 3: Ingreso Directo') THEN 'Estado 3A: Programacion Muestreo' 
                    ELSE estado 
                END 
            WHERE id = :id
        ");
        return $stmt->execute(['id' => $idOS]);
    }

    /**
     * Marcar la orden como ingreso directo (sin muestreo en campo)
     */
    public function establecerIngresoDirecto(int $idOS): bool {
        $stmt = $this->db->prepare("
            UPDATE ordenes_servicio 
            SET requiere_muestreo = 0, 
                estado = CASE 
                    WHEN estado IN ('Aprobada', 'Estado 3: Aprobada', 'Estado 3A: Programacion Muestreo') THEN 'Estado 3: Ingreso Directo' 
                    ELSE estado 
                END 
            WHERE id = :id
        ");
        return $stmt->execute(['id' => $idOS]);
    }

    /**
     * Marcar el muestreo como finalizado (retorno de campo al laboratorio)
     */
    public function finalizarMuestreo(int $idOS): bool {
        // 1. Actualizar estado del muestreo (o insertar registro base si no existía)
        $sqlCheck = "SELECT id FROM programacion_muestreo WHERE id_orden_servicio = :id_os";
        $stmtCheck = $this->db->prepare($sqlCheck);
        $stmtCheck->execute(['id_os' => $idOS]);
        $existente = $stmtCheck->fetchColumn();

        if ($existente) {
            $sqlPm = "UPDATE programacion_muestreo SET 
                        estado_muestreo = 'Finalizado', 
                        fecha_finalizacion = NOW() 
                      WHERE id_orden_servicio = :id_os";
            $stmtPm = $this->db->prepare($sqlPm);
            $stmtPm->execute(['id_os' => $idOS]);
        } else {
            $tecnicos = $this->obtenerTecnicos();
            $vehiculos = $this->obtenerVehiculos();
            $idTec = !empty($tecnicos) ? (int)$tecnicos[0]['id'] : 1;
            $idVeh = !empty($vehiculos) ? (int)$vehiculos[0]['id'] : 1;

            $sqlPm = "INSERT INTO programacion_muestreo (
                        id_orden_servicio, fecha_ida, fecha_llegada, id_tecnico, id_vehiculo, 
                        estado_muestreo, fecha_finalizacion
                      ) VALUES (
                        :id_os, NOW(), NOW(), :id_tecnico, :id_vehiculo, 
                        'Finalizado', NOW()
                      )";
            $stmtPm = $this->db->prepare($sqlPm);
            $stmtPm->execute([
                'id_os' => $idOS,
                'id_tecnico' => $idTec,
                'id_vehiculo' => $idVeh
            ]);
        }

        // 2. Cambiar el estado de la Orden de Servicio a 'Estado 3B: Ejecucion Muestreo' sin retroceder estados más avanzados
        $sqlOs = "UPDATE ordenes_servicio
                  SET requiere_muestreo = 1,
                      estado = CASE
                          WHEN estado IN ('Estado 3C: Espera Muestreo', 'Estado 4: Ingreso Laboratorio', 'En Proceso', 'Estado 5: Solicitud Tecnicos', 'Estado 6: Ejecucion Ensayos', 'Estado 7: Revision Resultados', 'Finalizado', 'Archivado', 'Cerrado') THEN estado
                          ELSE 'Estado 3B: Ejecucion Muestreo'
                      END
                  WHERE id = :id_os";
        $stmtOs = $this->db->prepare($sqlOs);
        return $stmtOs->execute(['id_os' => $idOS]);
    }

    /**
     * Obtener lista de técnicos activos
     */
    public function obtenerTecnicos(): array {
        $stmt = $this->db->query("SELECT id, nombre FROM tecnicos WHERE activo = 1 ORDER BY nombre ASC");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Obtener lista de vehículos activos
     */
    public function obtenerVehiculos(): array {
        $stmt = $this->db->query("SELECT id, marca, modelo, placa FROM vehiculos WHERE activo = 1 ORDER BY marca ASC");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Obtiene los conteos en tiempo real para las pestañas de Órdenes de Servicio.
     */
    public function obtenerConteosTabsOSLista(): array {
        $sql = "SELECT 
                    COUNT(DISTINCT CASE WHEN os.estado NOT IN ('Finalizado', 'Archivado', 'Cerrado') OR os.estado IS NULL THEN os.id END) AS activas,
                    COUNT(DISTINCT CASE WHEN (os.estado NOT IN ('Finalizado', 'Archivado', 'Cerrado') OR os.estado IS NULL) 
                                AND (os.requiere_muestreo = 1 OR os.requiere_muestreo = '1') 
                                AND (os.tecnico_muestreo IS NULL OR os.tecnico_muestreo = '' OR os.fecha_muestreo IS NULL OR pm.estado_muestreo IN ('Programado', 'En Proceso', 'En Campo') OR pm.id IS NULL) THEN os.id END) AS muestreo,
                    COUNT(DISTINCT CASE WHEN os.estado IN ('Finalizado', 'Archivado', 'Cerrado') THEN os.id END) AS historico,
                    COUNT(DISTINCT os.id) AS todas
                FROM ordenes_servicio os
                LEFT JOIN programacion_muestreo pm ON pm.id_orden_servicio = os.id";
        try {
            $stmt = $this->db->query($sql);
            $res = $stmt->fetch(\PDO::FETCH_ASSOC);
            return [
                'activas' => (int)($res['activas'] ?? 0),
                'muestreo' => (int)($res['muestreo'] ?? 0),
                'historico' => (int)($res['historico'] ?? 0),
                'todas' => (int)($res['todas'] ?? 0),
            ];
        } catch (\Throwable $e) {
            return ['activas' => 0, 'muestreo' => 0, 'historico' => 0, 'todas' => 0];
        }
    }

    /**
     * Determina a qué pestaña corresponde una O/S por su ID para auto-apertura.
     */
    public function determinarTabDeOS(int $idOS): string {
        try {
            $stmt = $this->db->prepare("SELECT estado, requiere_muestreo, tecnico_muestreo, fecha_muestreo FROM ordenes_servicio WHERE id = :id");
            $stmt->execute(['id' => $idOS]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!$row) {
                return 'activas';
            }
            $estado = $row['estado'] ?? '';
            if (in_array($estado, ['Finalizado', 'Archivado', 'Cerrado'], true)) {
                return 'historico';
            }
            if (($row['requiere_muestreo'] == 1) && (empty($row['tecnico_muestreo']) || empty($row['fecha_muestreo']))) {
                return 'muestreo';
            }
            return 'activas';
        } catch (\Throwable $e) {
            return 'activas';
        }
    }
}
