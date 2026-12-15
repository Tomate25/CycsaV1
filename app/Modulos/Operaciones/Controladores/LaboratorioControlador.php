<?php

namespace Cycsa\Modulos\Operaciones\Controladores;

use Cycsa\Nucleo\ControladorBase;
use Cycsa\Nucleo\Peticion;
use Cycsa\Nucleo\Respuesta;
use Cycsa\Modulos\Operaciones\Modelos\OperacionModelo;
use Cycsa\Modulos\Operaciones\Modelos\RoturasModelo;
use Cycsa\Modulos\Operaciones\Servicios\ConfigCalculoLabServicio;
use Cycsa\Modulos\Operaciones\Servicios\LotesProximosEnsayoServicio;
use Cycsa\Nucleo\Conexion;
use PDO;

class LaboratorioControlador extends ControladorBase {

    private function verificarSesion(Respuesta $respuesta): void {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        if (!isset($_SESSION['usuario_id']) || (int)$_SESSION['usuario_id'] <= 0) {
            $respuesta->redirigir('/Cycsa/publico/login');
            exit;
        }
    }

    private function obtenerUsuarioIdAutenticado(Peticion $peticion, Respuesta $respuesta): ?int {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        $usuarioId = isset($_SESSION['usuario_id']) ? (int)$_SESSION['usuario_id'] : 0;
        if ($usuarioId <= 0) {
            if ($peticion->esAjax()) {
                $respuesta->enviarJson(['status' => 'error', 'message' => 'Sesión no autenticada o expirada.'], 401);
            } else {
                $respuesta->redirigir('/Cycsa/publico/login');
            }
            return null;
        }
        return $usuarioId;
    }

    private function verificarTokenCsrf(Peticion $peticion, Respuesta $respuesta, array $datos = [], string $redirectUrl = '/Cycsa/publico/laboratorio'): bool {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        $tokenSesion = (string)($_SESSION['csrf_token'] ?? '');
        $tokenRecibido = (string)($datos['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));

        if ($tokenSesion === '' || $tokenRecibido === '' || !hash_equals($tokenSesion, $tokenRecibido)) {
            if ($peticion->esAjax()) {
                $respuesta->enviarJson(['status' => 'error', 'message' => 'Token CSRF inválido o sesión expirada.'], 403);
            } else {
                $_SESSION['error'] = 'Token CSRF inválido o sesión expirada.';
                $respuesta->redirigir($redirectUrl);
            }
            return false;
        }
        return true;
    }

    private function verificarPermiso(Respuesta $respuesta, string $accion = 'ver'): void {
        if (!tienePermiso('laboratorio', $accion)) {
            $respuesta->redirigir('/Cycsa/publico/panel');
            exit;
        }
    }

    /**
     * Bandeja Anónima de Laboratorio (ISO/IEC 17025 Cláusulas 4.1 y 4.2).
     * Muestra las muestras aprobadas identificadas ÚNICAMENTE por código técnico.
     */
    public function index(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        $this->verificarPermiso($respuesta, 'ver');

        $roturasModelo = new RoturasModelo();
        $operacionModelo = new OperacionModelo();
        $db = Conexion::obtenerInstancia();

        $tabActiva = $_GET['tab'] ?? 'bandeja';
        if (!in_array($tabActiva, ['bandeja', 'programadas', 'devueltas'], true)) {
            $tabActiva = 'bandeja';
        }

        // Filtros capturados por GET para la bandeja anónima de muestras nuevas
        $incluirCerradas = !empty($_GET['incluir_cerradas']) || (($estadoFiltro = trim($_GET['estado'] ?? '')) === 'cerrado');
        $filtros = [
            'busqueda' => trim($_GET['busqueda'] ?? ''),
            'estado' => trim($_GET['estado'] ?? ''),
            'tipo_ensayo' => trim($_GET['tipo_ensayo'] ?? ''),
            'rotura_hoy' => !empty($_GET['rotura_hoy']),
            'vencidas' => !empty($_GET['vencidas']),
            'fecha_desde' => trim($_GET['fecha_desde'] ?? ''),
            'fecha_hasta' => trim($_GET['fecha_hasta'] ?? ''),
            'incluir_cerradas' => $incluirCerradas,
        ];

        // Obtener listado de la vista SQL anónima v_lab_muestras (GET 100% libre de escrituras)
        $muestrasRaw = $roturasModelo->obtenerBandejaAnonima($filtros);
        if (!$incluirCerradas) {
            $muestrasRaw = array_values(array_filter($muestrasRaw, static function (array $item): bool {
                return ($item['estado_plan'] ?? '') !== 'cerrado';
            }));
        }

        // Agrupar muestras por Lote (id_hoja × id_detalle_cotizacion) para visualización consolidada ISO 17025
        // Así cada RT-FM-13 y cada producto asignado en ella genera su propia entrada independiente en Laboratorio.
        $muestras = [];
        $mapaLotes = [];
        foreach ($muestrasRaw as $m) {
            $idHojaM = (int)($m['id_hoja'] ?? 0);
            $idDetM = (int)($m['id_detalle_cotizacion'] ?? 0);
            if ($idHojaM > 0) {
                $claveLote = $idHojaM . ':' . $idDetM;
                if (!isset($mapaLotes[$claveLote])) {
                    $idxLote = count($muestras);
                    $mapaLotes[$claveLote] = $idxLote;
                    $mConsolidada = $m;
                    $mConsolidada['es_lote'] = true;
                    $mConsolidada['muestras_items'] = [$m];
                    $mConsolidada['codigos_lote'] = [$m['codigo_lab']];
                    $mConsolidada['total_especimenes_lote'] = (int)$m['total_especimenes'];
                    $mConsolidada['especimenes_ensayados_lote'] = (int)$m['especimenes_ensayados'];
                    $mConsolidada['proxima_rotura_lote'] = $m['proxima_rotura'];
                    $muestras[$idxLote] = $mConsolidada;
                } else {
                    $idxLote = $mapaLotes[$claveLote];
                    $muestras[$idxLote]['muestras_items'][] = $m;
                    $muestras[$idxLote]['codigos_lote'][] = $m['codigo_lab'];
                    $muestras[$idxLote]['total_especimenes_lote'] += (int)$m['total_especimenes'];
                    $muestras[$idxLote]['especimenes_ensayados_lote'] += (int)$m['especimenes_ensayados'];
                    if (!empty($m['proxima_rotura'])) {
                        if (empty($muestras[$idxLote]['proxima_rotura_lote']) || $m['proxima_rotura'] < $muestras[$idxLote]['proxima_rotura_lote']) {
                            $muestras[$idxLote]['proxima_rotura_lote'] = $m['proxima_rotura'];
                        }
                    }
                }
            } else {
                $m['es_lote'] = false;
                $m['muestras_items'] = [$m];
                $m['codigos_lote'] = [$m['codigo_lab']];
                $m['total_especimenes_lote'] = (int)$m['total_especimenes'];
                $m['especimenes_ensayados_lote'] = (int)$m['especimenes_ensayados'];
                $m['proxima_rotura_lote'] = $m['proxima_rotura'];
                $muestras[] = $m;
            }
        }

        $hoy = date('Y-m-d');
        foreach ($muestras as &$itemG) {
            if (!empty($itemG['es_lote'])) {
                sort($itemG['codigos_lote'], SORT_NATURAL);
                $cantCods = count($itemG['codigos_lote']);
                $itemG['codigo_rango'] = ($cantCods > 1)
                    ? ($itemG['codigos_lote'][0] . ' al ' . $itemG['codigos_lote'][$cantCods - 1])
                    : $itemG['codigos_lote'][0];
                $itemG['proxima_rotura'] = $itemG['proxima_rotura_lote'];
                $itemG['total_especimenes'] = $itemG['total_especimenes_lote'];
                $itemG['especimenes_ensayados'] = $itemG['especimenes_ensayados_lote'];
                $itemG['total_muestras_lote'] = $cantCods;
                $itemG['es_vencida'] = (!empty($itemG['proxima_rotura']) && $itemG['proxima_rotura'] < $hoy && $itemG['estado_plan'] !== 'cerrado');
                $itemG['es_hoy'] = (!empty($itemG['proxima_rotura']) && $itemG['proxima_rotura'] === $hoy);
            }
            $itemG['es_nueva'] = (((int)($itemG['especimenes_ensayados'] ?? 0) === 0) && ($itemG['estado_plan'] ?? '') !== 'cerrado');
        }
        unset($itemG);

        if (empty($filtros['rotura_hoy']) && empty($filtros['vencidas'])) {
            usort($muestras, static function (array $a, array $b): int {
                return ((int)($b['muestra_id'] ?? 0)) <=> ((int)($a['muestra_id'] ?? 0));
            });
        }

        // Métricas rápidas para KPIs superiores de la bandeja anónima
        $todas = $roturasModelo->obtenerBandejaAnonima([]);
        $kpis = [
            'total' => count($todas),
            'rotura_hoy' => 0,
            'vencidas' => 0,
            'activas' => 0,
            'cerradas' => 0
        ];
        $hoy = date('Y-m-d');
        foreach ($todas as $t) {
            if (!empty($t['proxima_rotura'])) {
                if ($t['proxima_rotura'] === $hoy) {
                    $kpis['rotura_hoy']++;
                } elseif ($t['proxima_rotura'] < $hoy && $t['estado_plan'] !== 'cerrado') {
                    $kpis['vencidas']++;
                }
            }
            if ($t['estado_plan'] === 'cerrado') {
                $kpis['cerradas']++;
            } else {
                $kpis['activas']++;
            }
        }

        // Lotes próximos a ensayar en modo ciego ISO 17025 (períodos por defecto: 7, 14, 28, 56 días)
        $periodoLabParam = strtolower(trim((string)($_GET['periodo'] ?? '')));
        $periodoLabSolicitado = in_array($periodoLabParam, ['vencidas', '7', '14', '28', '56', 'todos'], true)
            ? $periodoLabParam
            : '7';
        $resProximosLab = LotesProximosEnsayoServicio::obtenerLotesProximosDesdeBD($db, [
            'periodo' => $periodoLabSolicitado,
            'busqueda' => $filtros['busqueda'],
            'incluir_ensayados' => false,
            'modo_ciego' => true,
        ]);
        if ($periodoLabParam === '' && empty($resProximosLab['lotes'])) {
            foreach (['14', '28', '56', 'todos'] as $pFbLab) {
                if ((int)($resProximosLab['conteos_periodos'][$pFbLab] ?? 0) > 0) {
                    $resProximosLab = LotesProximosEnsayoServicio::obtenerLotesProximosDesdeBD($db, [
                        'periodo' => $pFbLab,
                        'busqueda' => $filtros['busqueda'],
                        'incluir_ensayados' => false,
                        'modo_ciego' => true,
                    ]);
                    break;
                }
            }
        }
        $lotesProximosLab = $resProximosLab['lotes'] ?? [];
        $todosLotesProximosLab = $resProximosLab['todos_lotes'] ?? [];
        $lotesProximosPorHoja = [];
        $lotesProximosPorHojaDet = [];
        foreach ($todosLotesProximosLab as $ltH) {
            $hidLt = (int)($ltH['id_hoja'] ?? 0);
            $detLt = (int)($ltH['id_detalle_cotizacion'] ?? 0);
            if ($hidLt > 0) {
                $lotesProximosPorHoja[$hidLt][] = $ltH;
                if ($detLt > 0) {
                    $lotesProximosPorHojaDet[$hidLt . ':' . $detLt][] = $ltH;
                }
            }
        }

        // Resumen consolidado a nivel de lote (100% ciego ISO/IEC 17025)
        $resumenLotes = [
            'total_lotes' => count($muestras),
            'lotes_nuevos' => 0,
            'lotes_vencidos' => 0,
            'lotes_hoy' => 0,
            'lotes_cerrados' => 0,
            'total_probetas' => 0,
            'probetas_ensayadas' => 0,
        ];
        foreach ($muestras as $mRes) {
            $resumenLotes['total_probetas'] += (int)($mRes['total_especimenes'] ?? 0);
            $resumenLotes['probetas_ensayadas'] += (int)($mRes['especimenes_ensayados'] ?? 0);
            if (!empty($mRes['es_nueva'])) {
                $resumenLotes['lotes_nuevos']++;
            }
            if (!empty($mRes['es_vencida'])) {
                $resumenLotes['lotes_vencidos']++;
            }
            if (!empty($mRes['es_hoy'])) {
                $resumenLotes['lotes_hoy']++;
            }
            if (($mRes['estado_plan'] ?? '') === 'cerrado') {
                $resumenLotes['lotes_cerrados']++;
            }
        }

        // Rupturas programadas (respaldo cronograma SQL ciego extendido hasta 56 días)
        $diasMaxSql = in_array($resProximosLab['periodo_activo'] ?? '7', ['7', '14', '28', '56'], true)
            ? (int)$resProximosLab['periodo_activo']
            : 56;
        $sqlProx = "SELECT esp.id AS especimen_id, esp.codigo_lab, esp.dimensiones, esp.estado AS especimen_estado,
                           pre.id AS plan_edad_id, pre.edad_dias, pre.fecha_programada, pre.tolerancia_horas,
                           vm.muestra_id, vm.material_descripcion, vm.diseno_resistencia, vm.plantilla_nombre,
                           vm.id_hoja, vm.total_muestras_lote, vm.codigo_campo
                    FROM plan_rotura_edades pre
                    JOIN plan_rotura_asignaciones pra ON pra.plan_edad_id = pre.id
                    JOIN especimenes esp ON pra.especimen_id = esp.id
                    JOIN planes_rotura pr ON pre.plan_rotura_id = pr.id
                    JOIN v_lab_muestras vm ON pr.muestra_id = vm.muestra_id
                    WHERE esp.estado IN ('programado', 'en_curado')
                      AND pre.fecha_programada <= CURRENT_DATE + INTERVAL {$diasMaxSql} DAY
                    ORDER BY pre.fecha_programada ASC, vm.id_hoja ASC, esp.codigo_lab ASC";
        $stmtProx = $db->query($sqlProx);
        $rupturasProgramadas = $stmtProx->fetchAll(PDO::FETCH_ASSOC);

        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        $rolUsuario = (int)($_SESSION['usuario_rol'] ?? 0);
        $puedeReidentificar = in_array($rolUsuario, [1, 2, 3], true);

        // Informes devueltos por Operaciones que requieren re-ensayo en Laboratorio (100% ciego ISO/IEC 17025)
        $informesDevueltosLab = $roturasModelo->obtenerInformesDevueltosParaLaboratorio();
        $cntDevueltasPendientesLab = 0;
        foreach ($informesDevueltosLab as $infDevLab) {
            if (!empty($infDevLab['requiere_reensayo'])) {
                $cntDevueltasPendientesLab++;
            }
        }

        $hojasCampoTecnico = $this->resolverResumenHojasCampoLab($db, (string)($hoja['nombre_persona_toma_muestra'] ?? ''));

        $this->renderizar('operaciones/vistas/laboratorio_dashboard', [
            'titulo' => 'Portal de Laboratorio LIMS (ISO 17025)',
            'tabActiva' => $tabActiva,
            'muestras' => $muestras,
            'kpis' => $kpis,
            'filtros' => $filtros,
            'rupturas' => $rupturasProgramadas,
            'lotesProximosLab' => $lotesProximosLab,
            'conteosPeriodosLab' => $resProximosLab['conteos_periodos'] ?? ['vencidas' => 0, '7' => 0, '14' => 0, '28' => 0, '56' => 0, 'todos' => 0],
            'muestrasPorPeriodoLab' => $resProximosLab['muestras_por_periodo'] ?? ['vencidas' => 0, '7' => 0, '14' => 0, '28' => 0, '56' => 0, 'todos' => 0],
            'periodoLabActivo' => $resProximosLab['periodo_activo'] ?? '7',
            'lotesProximosPorHoja' => $lotesProximosPorHoja,
            'lotesProximosPorHojaDet' => $lotesProximosPorHojaDet,
            'informesDevueltosLab' => $informesDevueltosLab,
            'cntDevueltasPendientesLab' => $cntDevueltasPendientesLab,
            'resumenLotes' => $resumenLotes,
            'hojasCampoTecnico' => $hojasCampoTecnico,
            'puedeReidentificar' => $puedeReidentificar,
            'rolUsuario' => $rolUsuario,
            'exito' => $_SESSION['exito'] ?? null,
            'error' => $_SESSION['error'] ?? null
        ]);
        unset($_SESSION['exito'], $_SESSION['error']);
    }

    /**
     * Obtiene el saldo de Hojas de Campo asignadas al técnico activo en Laboratorio.
     */
    private function resolverResumenHojasCampoLab(PDO $db, string $nombreTecnicoHoja = ''): array {
        try {
            return \Cycsa\Modulos\HojasCampo\Modelos\HojasCampoModelo::obtenerResumenHojasTecnico(
                $db,
                (int)($_SESSION['usuario_id'] ?? 0),
                (string)($_SESSION['usuario_nombre'] ?? ''),
                (int)($_SESSION['lab_tecnico_hoja_id'] ?? 0),
                $nombreTecnicoHoja
            );
        } catch (\Throwable $e) {
            return [
                'tecnico' => null,
                'id_tecnico' => 0,
                'tecnico_nombre' => '',
                'vinculo_directo' => false,
                'disponibles' => 0,
                'utilizadas' => 0,
                'proxima_hoja' => null,
                'por_formato' => [],
                'hojas_asignadas' => [],
                'todos_tecnicos' => [],
            ];
        }
    }

    /**
     * Evalúa si el lote ensayado quedó 100% completado y descuenta automáticamente 1 Hoja de Campo del técnico.
     */
    private function procesarDescuentoHojaCampoAlTerminarLote(PDO $db, array $datos, int $idHoja, int $usuarioId): array {
        try {
            $espIdsRaw = $datos['especimenes_ids_lote'] ?? '';
            $espIds = [];
            if (is_array($espIdsRaw)) {
                $espIds = array_map('intval', $espIdsRaw);
            } elseif (is_string($espIdsRaw) && trim($espIdsRaw) !== '') {
                $espIds = array_map('intval', explode(',', $espIdsRaw));
            }
            $idTecPref = (int)($datos['id_tecnico_hoja'] ?? ($_SESSION['lab_tecnico_hoja_id'] ?? 0));
            return \Cycsa\Modulos\HojasCampo\Modelos\HojasCampoModelo::evaluarYDebitarHojaAlTerminarLote($db, [
                'id_hoja' => $idHoja,
                'id_detalle' => (int)($datos['id_detalle_lote'] ?? 0),
                'fecha_lote' => trim((string)($datos['fecha_lote'] ?? '')),
                'lote_key' => trim((string)($datos['lote_key'] ?? '')),
                'especimenes_ids_lote' => $espIds,
                'id_tecnico' => $idTecPref,
                'id_hoja_campo_preferida' => (int)($datos['id_hoja_campo_preferida'] ?? 0),
                'usuario_id' => $usuarioId,
                'usuario_nombre' => (string)($_SESSION['usuario_nombre'] ?? ''),
            ]);
        } catch (\Throwable $e) {
            error_log('Error al evaluar/descontar Hoja de Campo por lote en Laboratorio: ' . $e->getMessage());
            return ['descontada' => false, 'lote_completo' => false];
        }
    }

    /**
     * Permite seleccionar/cambiar el técnico activo de Hojas de Campo en sesión de Laboratorio.
     */
    public function seleccionarTecnicoHojas(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        $this->verificarPermiso($respuesta, 'ver');

        $datos = $peticion->obtenerDatos();
        $idTec = (int)($datos['id_tecnico'] ?? 0);
        if ($idTec > 0) {
            $_SESSION['lab_tecnico_hoja_id'] = $idTec;
        } else {
            unset($_SESSION['lab_tecnico_hoja_id']);
        }
        $redir = trim((string)($datos['redirect_to'] ?? ''));
        if ($redir === '' || !str_starts_with($redir, '/Cycsa/publico/laboratorio')) {
            $redir = '/Cycsa/publico/laboratorio';
        }
        $respuesta->redirigir($redir);
    }

    /**
     * Endpoint AJAX para alimentar DataTables o búsquedas en tiempo real.
     * Retorna datos sanitizados sin ninguna propiedad de clientes ni O/S.
     */
    public function muestrasAjax(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        $this->verificarPermiso($respuesta, 'ver');

        $roturasModelo = new RoturasModelo();
        $filtros = [
            'busqueda' => trim($_GET['busqueda'] ?? ''),
            'estado' => trim($_GET['estado'] ?? ''),
            'tipo_ensayo' => trim($_GET['tipo_ensayo'] ?? ''),
            'rotura_hoy' => !empty($_GET['rotura_hoy']),
            'vencidas' => !empty($_GET['vencidas']),
            'fecha_desde' => trim($_GET['fecha_desde'] ?? ''),
            'fecha_hasta' => trim($_GET['fecha_hasta'] ?? '')
        ];

        $muestras = $roturasModelo->obtenerBandejaAnonima($filtros);

        // Sanitización rigurosa de salida
        $sanitizadas = [];
        foreach ($muestras as $m) {
            $sanitizadas[] = [
                'muestra_id' => (int)$m['muestra_id'],
                'codigo_lab' => $m['codigo_lab'],
                'codigo_campo' => $m['codigo_campo'],
                'material_descripcion' => $m['material_descripcion'],
                'plantilla_nombre' => $m['plantilla_nombre'] ?: 'Sin Plantilla',
                'norma_referencia' => $m['norma_referencia'] ?: 'ISO 17025',
                'total_especimenes' => (int)$m['total_especimenes'],
                'especimenes_ensayados' => (int)$m['especimenes_ensayados'],
                'fecha_moldeo' => $m['fecha_moldeo'],
                'fecha_ingreso' => $m['fecha_ingreso'],
                'estado_plan' => $m['estado_plan'] ?: 'Sin Plan',
                'proxima_rotura' => $m['proxima_rotura'],
                'es_vencida' => (bool)$m['es_vencida'],
                'es_hoy' => (bool)$m['es_hoy'],
                'diseno_resistencia' => $m['diseno_resistencia'] ?: 'N/A'
            ];
        }

        $respuesta->enviarJson([
            'status' => 'success',
            'total' => count($sanitizadas),
            'data' => $sanitizadas
        ]);
    }

    /**
     * Detalle ciego de una muestra en laboratorio para carga técnica y programa de roturas.
     */
    public function detalleMuestra(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        $this->verificarPermiso($respuesta, 'ver');

        $idParam = (int)($_GET['id_lote'] ?? ($_GET['id'] ?? ($_GET['muestra_id'] ?? 0)));
        $codigoParam = trim($_GET['codigo'] ?? '');

        $db = Conexion::obtenerInstancia();
        $muestraId = 0;

        if ($idParam > 0) {
            // Comprobar si el ID corresponde directamente a recepcion_muestras o a lotes_muestras
            $stmtM = $db->prepare("SELECT id FROM recepcion_muestras WHERE id = :id");
            $stmtM->execute(['id' => $idParam]);
            $muestraId = (int)$stmtM->fetchColumn();

            if ($muestraId === 0) {
                $stmtL = $db->prepare("SELECT id_recepcion FROM lotes_muestras WHERE id = :id");
                $stmtL->execute(['id' => $idParam]);
                $muestraId = (int)$stmtL->fetchColumn();
            }
        } elseif (!empty($codigoParam)) {
            $stmtC = $db->prepare("SELECT id FROM recepcion_muestras WHERE codigo_muestra = :cod");
            $stmtC->execute(['cod' => $codigoParam]);
            $muestraId = (int)$stmtC->fetchColumn();
        }

        if ($muestraId <= 0) {
            $_SESSION['error'] = 'Muestra técnica no encontrada o identificador no válido.';
            $respuesta->redirigir('/Cycsa/publico/laboratorio');
            return;
        }

        $roturasModelo = new RoturasModelo();
        $detalle = $roturasModelo->obtenerDetalleMuestraAnonima($muestraId);

        if (!$detalle) {
            $_SESSION['error'] = 'La muestra de laboratorio no fue localizada en el sistema.';
            $respuesta->redirigir('/Cycsa/publico/laboratorio');
            return;
        }

        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        $rolUsuario = (int)($_SESSION['usuario_rol'] ?? 0);
        $puedeReidentificar = in_array($rolUsuario, [1, 2, 3], true);

        // Cargar datos técnicos desde la matriz de Operaciones (fuente de verdad para Edad, Temp, Área, Diámetros)
        $datosMatriz = $this->obtenerDatosMatrizPorMuestra($db, $detalle['muestra']);
        $idHojaDetMuestra = (int)($detalle['muestra']['id_hoja'] ?? 0);
        $idDetCotMuestra = (int)($detalle['muestra']['id_detalle_cotizacion'] ?? 0);
        $aprobacionOperaciones = ($idHojaDetMuestra > 0 && function_exists('verificarAprobacionCompletaParaInformes'))
            ? verificarAprobacionCompletaParaInformes($db, $idHojaDetMuestra, $idDetCotMuestra)
            : ['aprobado' => true, 'recepcion_aprobada' => true, 'captura_aprobada' => true, 'motivo_bloqueo' => ''];

        $this->renderizar('operaciones/vistas/laboratorio_detalle', [
            'titulo' => 'Hoja de Trabajo Ciega - Muestra ' . $detalle['muestra']['codigo_lab'],
            'muestra' => $detalle['muestra'],
            'especimenes' => $detalle['especimenes'],
            'plan' => $detalle['plan'],
            'edades' => $detalle['edades'],
            'informes' => $detalle['informes'],
            'puede_consolidar' => $detalle['puede_consolidar'],
            'puedeReidentificar' => $puedeReidentificar,
            'rolUsuario' => $rolUsuario,
            'datosMatriz' => $datosMatriz,
            'aprobacionOperaciones' => $aprobacionOperaciones,
            'exito' => $_SESSION['exito'] ?? null,
            'error' => $_SESSION['error'] ?? null
        ]);
        unset($_SESSION['exito'], $_SESSION['error']);
    }

    /**
     * Guarda el Plan de Roturas para una muestra.
     */
    public function guardarPlanRotura(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        $this->verificarPermiso($respuesta, 'crear_editar');

        if ($peticion->esPost()) {
            $datos = $peticion->obtenerDatos();
            $esAjax = $peticion->esAjax();

            // Validación CSRF
            if (!isset($datos['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals((string)$_SESSION['csrf_token'], (string)$datos['csrf_token'])) {
                if ($esAjax) {
                    $respuesta->enviarJson(['status' => 'error', 'message' => 'Token CSRF inválido o sesión expirada.']);
                    return;
                }
                $_SESSION['error'] = 'Token CSRF inválido.';
                $respuesta->redirigir('/Cycsa/publico/laboratorio');
                return;
            }

            $muestraId = (int)($datos['muestra_id'] ?? 0);
            $plantillaVersionId = !empty($datos['plantilla_version_id']) ? (int)$datos['plantilla_version_id'] : null;
            $usuarioId = $this->obtenerUsuarioIdAutenticado($peticion, $respuesta);
            if ($usuarioId === null) {
                return;
            }

            // Reconstruir array de edades
            $edadesConfig = [];
            $edadesArr = $datos['edad_dias'] ?? [];
            $cantArr = $datos['cantidad'] ?? [];

            for ($i = 0; $i < count($edadesArr); $i++) {
                $d = (int)($edadesArr[$i] ?? 0);
                $c = (int)($cantArr[$i] ?? 0);
                if ($d > 0 && $c > 0) {
                    $edadesConfig[] = ['edad_dias' => $d, 'cantidad' => $c];
                }
            }

            $roturasModelo = new RoturasModelo();
            $resultado = $roturasModelo->guardarPlanRotura($muestraId, $plantillaVersionId, $edadesConfig, $usuarioId);

            if ($esAjax) {
                $respuesta->enviarJson([
                    'status' => $resultado['exito'] ? 'success' : 'error',
                    'message' => $resultado['mensaje']
                ]);
                return;
            }

            if ($resultado['exito']) {
                $_SESSION['exito'] = $resultado['mensaje'];
            } else {
                $_SESSION['error'] = $resultado['mensaje'];
            }

            $respuesta->redirigir('/Cycsa/publico/laboratorio/detalle-muestra?muestra_id=' . $muestraId);
        }
    }

    /**
     * Modifica un plan de roturas ya iniciado bajo autorización de Calidad/Supervisión.
     */
    public function modificarPlanRotura(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        
        $rolUsuario = (int)($_SESSION['usuario_rol'] ?? 0);
        $usuarioId = $this->obtenerUsuarioIdAutenticado($peticion, $respuesta);
        if ($usuarioId === null) {
            return;
        }
        $esAjax = $peticion->esAjax();

        if ($peticion->esPost()) {
            $datos = $peticion->obtenerDatos();

            if (!isset($datos['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals((string)$_SESSION['csrf_token'], (string)$datos['csrf_token'])) {
                if ($esAjax) {
                    $respuesta->enviarJson(['status' => 'error', 'message' => 'Token CSRF inválido.']);
                    return;
                }
                $_SESSION['error'] = 'Token CSRF inválido.';
                $respuesta->redirigir('/Cycsa/publico/laboratorio');
                return;
            }

            $planId = (int)($datos['plan_id'] ?? 0);
            $muestraId = (int)($datos['muestra_id'] ?? 0);
            $idHojaRedir = (int)($datos['id_hoja'] ?? 0);
            $motivo = trim($datos['motivo_modificacion'] ?? '');

            $nuevaEdad = (int)($datos['edad_dias'] ?? 0);
            $nuevaFecha = trim((string)($datos['fecha_programada'] ?? ''));
            $nuevasEdades = [];
            if ($nuevaEdad > 0) {
                $nuevasEdades['edad_dias'] = $nuevaEdad;
                if (!empty($nuevaFecha)) {
                    $nuevasEdades['fecha_programada'] = $nuevaFecha;
                }
            }

            if ($idHojaRedir <= 0 && $muestraId > 0) {
                $dbTmp = Conexion::obtenerInstancia();
                $stmtHRedir = $dbTmp->prepare("SELECT id_hoja FROM recepcion_muestras WHERE id = :id");
                $stmtHRedir->execute(['id' => $muestraId]);
                $idHojaRedir = (int)$stmtHRedir->fetchColumn();
            }

            // Auto-resolución de plan_edad_id si viene omitido pero existe asignación al espécimen
            if (empty($datos['plan_edad_id']) && !empty($datos['especimen_id'])) {
                $dbTmp = Conexion::obtenerInstancia();
                $stmtPE = $dbTmp->prepare("SELECT plan_edad_id FROM plan_rotura_asignaciones WHERE especimen_id = :id LIMIT 1");
                $stmtPE->execute(['id' => (int)$datos['especimen_id']]);
                $peFound = (int)$stmtPE->fetchColumn();
                if ($peFound > 0) {
                    $datos['plan_edad_id'] = $peFound;
                }
            }

            $roturasModelo = new RoturasModelo();
            $resultado = $roturasModelo->modificarPlanRoturaConAutorizacion($planId, $nuevasEdades, $usuarioId, $rolUsuario, $motivo);

            if ($esAjax) {
                $respuesta->enviarJson([
                    'status' => $resultado['exito'] ? 'success' : 'error',
                    'message' => $resultado['mensaje']
                ]);
                return;
            }

            if ($resultado['exito']) {
                $_SESSION['exito'] = $resultado['mensaje'];
            } else {
                $_SESSION['error'] = $resultado['mensaje'];
            }

            if ($idHojaRedir > 0) {
                $respuesta->redirigir('/Cycsa/publico/laboratorio/detalle-lote?id_hoja=' . $idHojaRedir);
            } else {
                $respuesta->redirigir('/Cycsa/publico/laboratorio/detalle-muestra?muestra_id=' . $muestraId);
            }
        }
    }

    /**
     * Registra el ensayo de rotura de un espécimen con cálculo y validación de tolerancias ASTM C39.
     */
    public function registrarRotura(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        $this->verificarPermiso($respuesta, 'crear_editar');

        if ($peticion->esPost()) {
            $datos = $peticion->obtenerDatos();
            $esAjax = $peticion->esAjax()
                || !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
                || (($datos['formato_respuesta'] ?? '') === 'json');

            // Seguridad (Sección 10 Riesgo #4): eliminar cualquier parámetro de cálculo inyectado desde el formulario
            foreach (['divisor_kgcm2', 'usar_prensa', 'usar_factor_ld', 'redondear_psi_10', 'opciones_calculo', '_opciones_internas_test'] as $campoProtegido) {
                unset($datos[$campoProtegido], $_POST[$campoProtegido]);
                if (isset($datos['datos_crudos']) && is_array($datos['datos_crudos'])) {
                    unset($datos['datos_crudos'][$campoProtegido]);
                }
            }

            if (!isset($datos['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals((string)$_SESSION['csrf_token'], (string)$datos['csrf_token'])) {
                if ($esAjax) {
                    $respuesta->enviarJson(['status' => 'error', 'message' => 'Token CSRF inválido.']);
                    return;
                }
                $_SESSION['error'] = 'Token CSRF inválido.';
                $respuesta->redirigir('/Cycsa/publico/laboratorio');
                return;
            }

            $usuarioId = $this->obtenerUsuarioIdAutenticado($peticion, $respuesta);
            if ($usuarioId === null) {
                return;
            }
            $muestraId = (int)($datos['muestra_id'] ?? 0);
            $idHojaRedir = (int)($datos['id_hoja'] ?? 0);

            if ($idHojaRedir <= 0 && $muestraId > 0) {
                $dbTmp = Conexion::obtenerInstancia();
                $stmtHRedir = $dbTmp->prepare("SELECT id_hoja FROM recepcion_muestras WHERE id = :id");
                $stmtHRedir->execute(['id' => $muestraId]);
                $idHojaRedir = (int)$stmtHRedir->fetchColumn();
            }

            // Bloquear ensayo si la muestra o el espécimen fue anulado
            $dbTmp = Conexion::obtenerInstancia();
            $espIdInput = (int)($datos['especimen_id'] ?? 0);
            if ($muestraId > 0 || $espIdInput > 0) {
                $stmtChkAnul = $espIdInput > 0
                    ? $dbTmp->prepare("SELECT rm.estado, rm.codigo_muestra FROM especimenes e JOIN recepcion_muestras rm ON rm.id = e.muestra_id WHERE e.id = :id LIMIT 1")
                    : $dbTmp->prepare("SELECT estado, codigo_muestra FROM recepcion_muestras WHERE id = :id LIMIT 1");
                $stmtChkAnul->execute(['id' => $espIdInput > 0 ? $espIdInput : $muestraId]);
                $rowChkAnul = $stmtChkAnul->fetch(PDO::FETCH_ASSOC);
                if ($rowChkAnul && strcasecmp((string)($rowChkAnul['estado'] ?? ''), 'Anulada') === 0) {
                    $msgAnul = 'La muestra ' . ($rowChkAnul['codigo_muestra'] ?? '') . ' está ANULADA permanentemente y no puede ensayarse.';
                    if ($esAjax) {
                        $respuesta->enviarJson(['status' => 'error', 'message' => $msgAnul], 422);
                        return;
                    }
                    $_SESSION['error'] = $msgAnul;
                    $respuesta->redirigir($idHojaRedir > 0 ? '/Cycsa/publico/laboratorio/detalle-lote?id_hoja=' . $idHojaRedir : '/Cycsa/publico/laboratorio');
                    return;
                }
            }

            // Auto-resolución o creación de plan_edad_id para permitir ensayar cualquier probeta en cualquier momento
            if (empty($datos['plan_edad_id']) && $espIdInput > 0) {
                $planEdadResuelto = $this->asegurarPlanEdadParaEspecimen(
                    $dbTmp,
                    $espIdInput,
                    (int)($datos['edad_dias'] ?? 0),
                    (string)($datos['fecha_real'] ?? date('Y-m-d H:i:s')),
                    $usuarioId
                );
                if ($planEdadResuelto > 0) {
                    $datos['plan_edad_id'] = $planEdadResuelto;
                }
            }

            // Permitir ensayar en cualquier momento en Laboratorio (sin bloqueo por aprobación de Operaciones
            // ni por ventana de fecha programada; los resultados se sincronizan al informe y la aprobación final
            // queda en Operaciones).
            $datos['permitir_fuera_tolerancia'] = true;

            $roturasModelo = new RoturasModelo();
            $resultado = $roturasModelo->registrarRotura($datos, $usuarioId);

            $resHojaCampo = null;
            if (!empty($resultado['exito'])) {
                try {
                    $db = Conexion::obtenerInstancia();
                    $stmtEspM = $db->prepare("SELECT esp.codigo_lab, esp.muestra_id, rm.id_hoja FROM especimenes esp JOIN recepcion_muestras rm ON esp.muestra_id = rm.id WHERE esp.id = :id");
                    $stmtEspM->execute(['id' => (int)($datos['especimen_id'] ?? 0)]);
                    $espInfo = $stmtEspM->fetch(PDO::FETCH_ASSOC);
                    if ($espInfo) {
                        if ($idHojaRedir <= 0 && !empty($espInfo['id_hoja'])) {
                            $idHojaRedir = (int)$espInfo['id_hoja'];
                        }
                        $crudosSync = is_array($datos['datos_crudos'] ?? null) ? $datos['datos_crudos'] : [];
                        sincronizarRoturasConMatriz($db, $idHojaRedir, 0, [[
                            'codigo_lab' => $espInfo['codigo_lab'],
                            'muestra_id' => (int)$espInfo['muestra_id'],
                            'carga' => (float)($resultado['carga'] ?? ($datos['carga'] ?? 0)),
                            'area' => (float)($resultado['area'] ?? ($datos['area'] ?? 0)),
                            'diametro_1' => $datos['diametro_1'] ?? ($crudosSync['diametro_1'] ?? null),
                            'diametro_2' => $datos['diametro_2'] ?? ($crudosSync['diametro_2'] ?? null),
                            'largo_1' => $datos['largo_1'] ?? ($crudosSync['largo_1'] ?? null),
                            'largo_2' => $datos['largo_2'] ?? ($crudosSync['largo_2'] ?? null),
                            'masa_kg' => $datos['masa_kg'] ?? ($crudosSync['masa_kg'] ?? null),
                            'peso_volumetrico' => $resultado['peso_volumetrico'] ?? null,
                            'edad_calculada' => $resultado['edad_calculada'] ?? null,
                            'esfuerzo_psi' => (float)($resultado['esfuerzo_psi'] ?? 0),
                            'esfuerzo_kgcm2' => (float)($resultado['esfuerzo_kgcm2'] ?? 0),
                            'fecha_real' => $datos['fecha_real'] ?? date('Y-m-d'),
                            'edad_dias' => (int)($resultado['edad_calculada'] ?? ($datos['edad_dias'] ?? 0))
                        ]]);
                        if ($idHojaRedir > 0) {
                            $roturasModelo->actualizarEtapaFlujoHojaPorRoturas($idHojaRedir);
                        }
                    }
                    // Descuento automático de 1 Hoja de Campo al completarse el lote
                    if ($idHojaRedir > 0) {
                        $resHojaCampo = $this->procesarDescuentoHojaCampoAlTerminarLote($db, $datos, $idHojaRedir, $usuarioId);
                        if (!empty($resHojaCampo['descontada']) && !empty($resHojaCampo['hoja'])) {
                            $hDesc = $resHojaCampo['hoja'];
                            $resultado['mensaje'] .= " · Lote completado: Hoja de Campo {$hDesc['codigo_formato']} #{$hDesc['numero']} descontada (quedan " . (int)($resHojaCampo['restantes'] ?? 0) . " disponibles).";
                        } elseif (!empty($resHojaCampo['sin_hojas_disponibles'])) {
                            $resultado['mensaje'] .= " · Aviso: lote completado sin hojas de campo asignadas disponibles para descontar.";
                        }
                    }
                } catch (\Throwable $e) {
                    error_log('Error sincronizando rotura individual con matriz: ' . $e->getMessage());
                }
            }

            if ($esAjax) {
                $respuesta->enviarJson([
                    'status' => $resultado['exito'] ? 'success' : 'error',
                    'requiere_justificacion' => $resultado['requiere_justificacion'] ?? false,
                    'message' => $resultado['mensaje'],
                    'datos' => $resultado,
                    'hoja_campo' => $resHojaCampo,
                ]);
                return;
            }

            if ($resultado['exito']) {
                $_SESSION['exito'] = $resultado['mensaje'];
            } else {
                $_SESSION['error'] = $resultado['mensaje'];
            }

            if ($idHojaRedir > 0) {
                $qsLoteRedir = '/Cycsa/publico/laboratorio/detalle-lote?id_hoja=' . $idHojaRedir;
                if (!empty($datos['id_detalle_lote'])) {
                    $qsLoteRedir .= '&id_detalle=' . (int)$datos['id_detalle_lote'];
                }
                if (!empty($datos['lote_key'])) {
                    $qsLoteRedir .= '&lote_key=' . urlencode((string)$datos['lote_key']);
                } elseif (!empty($datos['fecha_lote'])) {
                    $qsLoteRedir .= '&fecha_lote=' . urlencode((string)$datos['fecha_lote']);
                }
                $respuesta->redirigir($qsLoteRedir);
            } else {
                $respuesta->redirigir('/Cycsa/publico/laboratorio/detalle-muestra?muestra_id=' . $muestraId);
            }
        }
    }

    /**
     * Registra los rompimientos periódicos de múltiples probetas del lote juntas en una sola operación (Batch / Captura en Línea).
     */
    public function registrarRoturasLote(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        $this->verificarPermiso($respuesta, 'crear_editar');

        if (!$peticion->esPost()) {
            $respuesta->redirigir('/Cycsa/publico/laboratorio?tab=bandeja');
            return;
        }

        $datos = $peticion->obtenerDatos();
        $esAjax = $peticion->esAjax()
            || !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
            || (($datos['formato_respuesta'] ?? '') === 'json');
        $idHoja = (int)($datos['id_hoja'] ?? 0);
        $redirectUrl = $idHoja > 0
            ? '/Cycsa/publico/laboratorio/detalle-lote?id_hoja=' . $idHoja
            : '/Cycsa/publico/laboratorio?tab=bandeja';

        // Seguridad (Sección 10 Riesgo #4): eliminar parámetros de cálculo inyectados desde el formulario
        foreach (['divisor_kgcm2', 'usar_prensa', 'usar_factor_ld', 'redondear_psi_10', 'opciones_calculo', '_opciones_internas_test'] as $campoProtegido) {
            unset($datos[$campoProtegido], $_POST[$campoProtegido]);
        }

        if (!isset($datos['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals((string)$_SESSION['csrf_token'], (string)$datos['csrf_token'])) {
            if ($esAjax) {
                $respuesta->enviarJson(['status' => 'error', 'message' => 'Token CSRF inválido.'], 403);
                return;
            }
            $_SESSION['error'] = 'Token CSRF inválido.';
            $respuesta->redirigir($redirectUrl);
            return;
        }

        $usuarioId = $this->obtenerUsuarioIdAutenticado($peticion, $respuesta);
        if ($usuarioId === null) {
            return;
        }

        $roturasPayload = $datos['roturas'] ?? [];
        if (!is_array($roturasPayload) || empty($roturasPayload)) {
            if ($esAjax) {
                $respuesta->enviarJson(['status' => 'error', 'message' => 'No se recibieron datos de rompimientos para procesar.'], 422);
                return;
            }
            $_SESSION['error'] = 'No se enviaron probetas para registrar rompimientos.';
            $respuesta->redirigir($redirectUrl);
            return;
        }

        $db = Conexion::obtenerInstancia();

        $roturasModelo = new RoturasModelo();
        $exitosas = 0;
        $errores = [];
        $roturasSincronizar = [];

        foreach ($roturasPayload as $rItem) {
            if (!is_array($rItem)) {
                continue;
            }
            foreach (['divisor_kgcm2', 'usar_prensa', 'usar_factor_ld', 'redondear_psi_10', 'opciones_calculo', '_opciones_internas_test'] as $campoProtegido) {
                unset($rItem[$campoProtegido]);
                if (isset($rItem['datos_crudos']) && is_array($rItem['datos_crudos'])) {
                    unset($rItem['datos_crudos'][$campoProtegido]);
                }
            }

            $especimenId = (int)($rItem['especimen_id'] ?? 0);
            $planEdadId = (int)($rItem['plan_edad_id'] ?? 0);
            $carga = (float)($rItem['carga'] ?? 0);

            if ($especimenId <= 0 || $carga <= 0) {
                continue; // Omitir probetas sin carga ingresada
            }

            // Bloquear ensayo de probetas pertenecientes a muestras anuladas
            $stmtChkAnulLote = $db->prepare("SELECT rm.estado, rm.codigo_muestra FROM especimenes e JOIN recepcion_muestras rm ON rm.id = e.muestra_id WHERE e.id = :eid LIMIT 1");
            $stmtChkAnulLote->execute(['eid' => $especimenId]);
            $rowAnulLote = $stmtChkAnulLote->fetch(PDO::FETCH_ASSOC);
            if ($rowAnulLote && strcasecmp((string)($rowAnulLote['estado'] ?? ''), 'Anulada') === 0) {
                $errores[] = ($rowAnulLote['codigo_muestra'] ?? "Espécimen #{$especimenId}") . ': muestra ANULADA permanentemente.';
                continue;
            }

            if ($planEdadId <= 0) {
                $planEdadId = $this->asegurarPlanEdadParaEspecimen(
                    $db,
                    $especimenId,
                    (int)($rItem['edad_dias'] ?? 0),
                    (string)($rItem['fecha_real'] ?? date('Y-m-d H:i:s')),
                    $usuarioId
                );
                $rItem['plan_edad_id'] = $planEdadId;
            }

            if ($planEdadId <= 0) {
                continue;
            }

            // Permitir ensayar en cualquier momento en Laboratorio sin bloqueo por fecha programada
            $rItem['permitir_fuera_tolerancia'] = true;

            $res = $roturasModelo->registrarRotura($rItem, $usuarioId);
            if (!empty($res['exito'])) {
                $exitosas++;
                $stmtCod = $db->prepare("SELECT codigo_lab, muestra_id FROM especimenes WHERE id = :id");
                $stmtCod->execute(['id' => $especimenId]);
                $espRow = $stmtCod->fetch(PDO::FETCH_ASSOC);

                $crudosItem = is_array($rItem['datos_crudos'] ?? null) ? $rItem['datos_crudos'] : [];
                $roturasSincronizar[] = [
                    'codigo_lab' => $espRow['codigo_lab'] ?? '',
                    'muestra_id' => (int)($espRow['muestra_id'] ?? 0),
                    'carga' => (float)($res['carga'] ?? $carga),
                    'area' => (float)($res['area'] ?? ($rItem['area'] ?? 0)),
                    'diametro_1' => $rItem['diametro_1'] ?? ($crudosItem['diametro_1'] ?? null),
                    'diametro_2' => $rItem['diametro_2'] ?? ($crudosItem['diametro_2'] ?? null),
                    'largo_1' => $rItem['largo_1'] ?? ($crudosItem['largo_1'] ?? null),
                    'largo_2' => $rItem['largo_2'] ?? ($crudosItem['largo_2'] ?? null),
                    'masa_kg' => $rItem['masa_kg'] ?? ($crudosItem['masa_kg'] ?? null),
                    'peso_volumetrico' => $res['peso_volumetrico'] ?? null,
                    'edad_calculada' => $res['edad_calculada'] ?? null,
                    'esfuerzo_psi' => (float)($res['esfuerzo_psi'] ?? 0),
                    'esfuerzo_kgcm2' => (float)($res['esfuerzo_kgcm2'] ?? 0),
                    'fecha_real' => $rItem['fecha_real'] ?? date('Y-m-d H:i:s'),
                    'edad_dias' => (int)($res['edad_calculada'] ?? ($rItem['edad_dias'] ?? 0))
                ];
            } else {
                $errores[] = "Probeta #{$especimenId}: " . ($res['mensaje'] ?? 'Error desconocido');
            }
        }

        // Sincronizar todos los rompimientos registrados con la matriz técnica y actualizar etapa_flujo de la hoja
        $resHojaCampoLote = null;
        if (!empty($roturasSincronizar)) {
            try {
                sincronizarRoturasConMatriz($db, $idHoja, 0, $roturasSincronizar);
                if ($idHoja > 0) {
                    $roturasModelo->actualizarEtapaFlujoHojaPorRoturas($idHoja);
                    $resHojaCampoLote = $this->procesarDescuentoHojaCampoAlTerminarLote($db, $datos, $idHoja, $usuarioId);
                }
            } catch (\Throwable $e) {
                error_log('Error en sincronizarRoturasConMatriz en registrarRoturasLote: ' . $e->getMessage());
            }
        }

        $mensajeFinal = "Se registraron con éxito los rompimientos de {$exitosas} probeta(s) del lote y se sincronizaron con la Matriz Técnica.";
        if (!empty($resHojaCampoLote['descontada']) && !empty($resHojaCampoLote['hoja'])) {
            $hDescL = $resHojaCampoLote['hoja'];
            $mensajeFinal .= " · Lote completado: Hoja de Campo {$hDescL['codigo_formato']} #{$hDescL['numero']} descontada (quedan " . (int)($resHojaCampoLote['restantes'] ?? 0) . " disponibles).";
        } elseif (!empty($resHojaCampoLote['sin_hojas_disponibles'])) {
            $mensajeFinal .= " · Aviso: lote completado sin hojas de campo asignadas disponibles para descontar.";
        }
        if (!empty($errores)) {
            $mensajeFinal .= " (" . count($errores) . " probeta(s) con observaciones).";
        }

        if ($idHoja > 0) {
            if (!empty($datos['id_detalle_lote'])) {
                $redirectUrl .= '&id_detalle=' . (int)$datos['id_detalle_lote'];
            }
            if (!empty($datos['lote_key'])) {
                $redirectUrl .= '&lote_key=' . urlencode((string)$datos['lote_key']);
            } elseif (!empty($datos['fecha_lote'])) {
                $redirectUrl .= '&fecha_lote=' . urlencode((string)$datos['fecha_lote']);
            }
        }

        if ($esAjax) {
            $respuesta->enviarJson([
                'status' => $exitosas > 0 ? 'success' : 'error',
                'message' => $exitosas > 0 ? $mensajeFinal : implode('; ', $errores),
                'exitosas' => $exitosas,
                'errores' => $errores,
                'hoja_campo' => $resHojaCampoLote,
            ]);
            return;
        }

        if ($exitosas > 0) {
            $_SESSION['exito'] = $mensajeFinal;
        } else {
            $_SESSION['error'] = !empty($errores) ? implode('; ', $errores) : 'No se pudo registrar ninguna rotura. Verifique que la carga ingresada sea mayor a 0.';
        }

        $respuesta->redirigir($redirectUrl);
    }

    /**
     * Guarda la carga de rotura tradicional (retrocompatibilidad).
     */
    public function guardarRuptura(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        $this->verificarPermiso($respuesta, 'crear_editar');

        if ($peticion->esPost()) {
            $datos = $peticion->obtenerDatos();

            if (!isset($_SESSION['csrf_token'], $datos['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string)$datos['csrf_token'])) {
                $_SESSION['error'] = 'Token CSRF inválido.';
                $respuesta->redirigir('/Cycsa/publico/laboratorio');
                return;
            }

            $idEnsayo = (int)($datos['id_ensayo'] ?? 0);
            $idLote = (int)($datos['id_lote'] ?? 0);
            $carga = (float)($datos['carga_lbs'] ?? 0);
            $area = (float)($datos['area_in2'] ?? 0);
            if ($area <= 0 && !empty($datos['diametro_1']) && !empty($datos['diametro_2'])) {
                $area = round(ConfigCalculoLabServicio::calcularAreaCilindroIn2((float)$datos['diametro_1'], (float)$datos['diametro_2']), 4);
            }
            if ($area <= 0 || $carga <= 0) {
                $_SESSION['error'] = 'No se puede ensayar sin datos técnicos registrados: ingrese D1 y D2 (o el área medida) y una carga válida.';
                $respuesta->redirigir('/Cycsa/publico/laboratorio/detalle-muestra?id_lote=' . $idLote);
                return;
            }

            $muestraIdLegacy = 0;
            try {
                $stMLeg = Conexion::obtenerInstancia()->prepare("SELECT id_recepcion FROM lotes_muestras WHERE id = :id LIMIT 1");
                $stMLeg->execute(['id' => $idLote]);
                $muestraIdLegacy = (int)$stMLeg->fetchColumn();
            } catch (\Throwable $e) {
            }
            $gateLegacy = $this->validarRequisitosParaEnsayar(0, $muestraIdLegacy, 0, 0);
            if (!$gateLegacy['ok']) {
                $_SESSION['error'] = $gateLegacy['mensaje'];
                $respuesta->redirigir('/Cycsa/publico/laboratorio/detalle-muestra?id_lote=' . $idLote);
                return;
            }

            $modelo = new OperacionModelo();
            $resultado = $modelo->guardarResultadoRuptura($idEnsayo, [
                'carga_lbs' => $carga,
                'area_in2' => $area
            ]);

            if ($resultado['exito']) {
                $_SESSION['exito'] = $resultado['mensaje'];
            } else {
                $_SESSION['error'] = $resultado['mensaje'];
            }

            $respuesta->redirigir('/Cycsa/publico/laboratorio/detalle-muestra?id_lote=' . $idLote);
        }
    }

    /**
     * Valida que existan datos técnicos registrados y que tanto Recepción como Captura Técnica
     * hayan sido aprobados en Operaciones antes de permitir ejecutar el ensayo en Laboratorio.
     */
    private function validarRequisitosParaEnsayar(int $idHoja, int $muestraId = 0, int $especimenId = 0, int $idDetalle = 0): array {
        $db = Conexion::obtenerInstancia();
        $muestraRow = null;

        if ($muestraId <= 0 && $especimenId > 0) {
            try {
                $stE = $db->prepare("SELECT muestra_id FROM especimenes WHERE id = :eid LIMIT 1");
                $stE->execute(['eid' => $especimenId]);
                $muestraId = (int)$stE->fetchColumn();
            } catch (\Throwable $e) {
            }
        }

        if ($muestraId > 0) {
            try {
                $stM = $db->prepare("
                    SELECT rm.id AS muestra_id, rm.id_os, rm.id_hoja, rm.id_detalle_cotizacion,
                           rm.codigo_muestra AS codigo_lab, rm.codigo_campo
                    FROM recepcion_muestras rm
                    WHERE rm.id = :mid LIMIT 1
                ");
                $stM->execute(['mid' => $muestraId]);
                $muestraRow = $stM->fetch(PDO::FETCH_ASSOC) ?: null;
                if ($muestraRow) {
                    if ($idHoja <= 0 && !empty($muestraRow['id_hoja'])) {
                        $idHoja = (int)$muestraRow['id_hoja'];
                    }
                    if ($idDetalle <= 0 && !empty($muestraRow['id_detalle_cotizacion'])) {
                        $idDetalle = (int)$muestraRow['id_detalle_cotizacion'];
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        // 1. Verificar aprobación completa (Recepción + Captura Técnica) en Operaciones
        $gateOp = $this->validarAprobacionOperacionesParaInforme($idHoja, $muestraId, $idDetalle);
        if (!$gateOp['ok']) {
            return [
                'ok' => false,
                'mensaje' => 'No se puede ensayar todavía. ' . $gateOp['mensaje'],
            ];
        }

        // 2. Verificar que existan datos técnicos registrados en la matriz para la muestra
        if ($muestraRow !== null) {
            $dmCheck = $this->obtenerDatosMatrizPorMuestra($db, $muestraRow);
            $tieneDatos = (!empty($dmCheck['carga']) && (float)$dmCheck['carga'] > 0)
                || (!empty($dmCheck['esfuerzo_psi']) && (float)$dmCheck['esfuerzo_psi'] > 0)
                || (!empty($dmCheck['esfuerzo_kgcm2']) && (float)$dmCheck['esfuerzo_kgcm2'] > 0)
                || (!empty($dmCheck['diametro_1']) && (float)$dmCheck['diametro_1'] > 0 && !empty($dmCheck['diametro_2']) && (float)$dmCheck['diametro_2'] > 0)
                || (!empty($dmCheck['area']) && (float)$dmCheck['area'] > 0);
            if (!$tieneDatos) {
                return [
                    'ok' => false,
                    'mensaje' => 'No se puede ensayar sin datos técnicos registrados en Captura Técnica (carga, diámetros o área) para la muestra ' . ($muestraRow['codigo_lab'] ?? '') . '.',
                ];
            }
        }

        return ['ok' => true, 'mensaje' => ''];
    }

    /**
     * Garantiza que un espécimen cuente con un plan_edad_id asignado para poder ensayarse en cualquier momento,
     * incluso si estaba en curado sin programación previa de edades.
     */
    private function asegurarPlanEdadParaEspecimen(PDO $db, int $especimenId, int $edadDiasInput = 0, string $fechaReal = '', int $usuarioId = 1): int {
        if ($especimenId <= 0) {
            return 0;
        }
        try {
            $stmtPE = $db->prepare("SELECT plan_edad_id FROM plan_rotura_asignaciones WHERE especimen_id = :id LIMIT 1");
            $stmtPE->execute(['id' => $especimenId]);
            $peFound = (int)$stmtPE->fetchColumn();
            if ($peFound > 0) {
                return $peFound;
            }

            $stEsp = $db->prepare("
                SELECT esp.muestra_id, esp.fecha_moldeo
                FROM especimenes esp
                WHERE esp.id = :eid
                LIMIT 1
            ");
            $stEsp->execute(['eid' => $especimenId]);
            $espRow = $stEsp->fetch(PDO::FETCH_ASSOC);
            if (!$espRow || empty($espRow['muestra_id'])) {
                return 0;
            }
            $muestraId = (int)$espRow['muestra_id'];
            $fechaMoldeo = trim((string)($espRow['fecha_moldeo'] ?? ''));
            $fechaDiaReal = preg_match('/^\d{4}-\d{2}-\d{2}/', trim($fechaReal))
                ? substr(trim($fechaReal), 0, 10)
                : date('Y-m-d');

            $edadEf = $edadDiasInput > 0 ? $edadDiasInput : 0;
            if ($edadEf <= 0 && $fechaMoldeo !== '' && strtotime($fechaMoldeo) !== false) {
                $diffDias = (int)round((strtotime($fechaDiaReal) - strtotime(substr($fechaMoldeo, 0, 10))) / 86400);
                $edadEf = $diffDias > 0 ? $diffDias : 28;
            }
            if ($edadEf <= 0) {
                $edadEf = 28;
            }

            $stPlan = $db->prepare("SELECT id FROM planes_rotura WHERE muestra_id = :mid ORDER BY id DESC LIMIT 1");
            $stPlan->execute(['mid' => $muestraId]);
            $planId = (int)$stPlan->fetchColumn();
            if ($planId <= 0) {
                $db->prepare("
                    INSERT INTO planes_rotura (muestra_id, plantilla_version_id, estado, creado_por)
                    VALUES (:mid, NULL, 'activo', :uid)
                ")->execute(['mid' => $muestraId, 'uid' => $usuarioId > 0 ? $usuarioId : 1]);
                $planId = (int)$db->lastInsertId();
            }

            $tolHoras = \Cycsa\Modulos\Operaciones\Servicios\ConfigCalculoLabServicio::obtenerToleranciaHorasAstmC39($edadEf);
            $db->prepare("
                INSERT INTO plan_rotura_edades (plan_rotura_id, edad_dias, cantidad, fecha_programada, tolerancia_horas, estado)
                VALUES (:plan_id, :edad_dias, 1, :fecha_prog, :tol, 'pendiente')
            ")->execute([
                'plan_id' => $planId,
                'edad_dias' => $edadEf,
                'fecha_prog' => $fechaDiaReal,
                'tol' => $tolHoras,
            ]);
            $planEdadId = (int)$db->lastInsertId();

            $db->prepare("
                INSERT INTO plan_rotura_asignaciones (plan_edad_id, especimen_id)
                VALUES (:peid, :eid)
            ")->execute(['peid' => $planEdadId, 'eid' => $especimenId]);

            $db->prepare("UPDATE especimenes SET estado = 'programado' WHERE id = :eid AND estado = 'en_curado'")
                ->execute(['eid' => $especimenId]);

            return $planEdadId;
        } catch (\Throwable $e) {
            error_log('LaboratorioControlador::asegurarPlanEdadParaEspecimen: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Valida que la recepción de la hoja esté completa (no en borrador) antes de emitir informes en Laboratorio.
     * Flujo actualizado: la captura técnica ocurre directamente en Laboratorio y Operaciones revisa
     * una vez que Laboratorio emite un informe individual/selección o consolidado.
     */
    private function validarAprobacionOperacionesParaInforme(int $idHoja, int $muestraId = 0, int $idDetalle = 0): array {
        $db = Conexion::obtenerInstancia();
        if ($idHoja <= 0 && $muestraId > 0) {
            try {
                $st = $db->prepare("SELECT id_hoja FROM recepcion_muestras WHERE id = :mid LIMIT 1");
                $st->execute(['mid' => $muestraId]);
                $idHoja = (int)$st->fetchColumn();
            } catch (\Throwable $e) {
            }
        }
        if ($idHoja <= 0) {
            return ['ok' => true, 'mensaje' => ''];
        }
        try {
            $stH = $db->prepare("SELECT recepcion_completa, etapa_flujo, autorizacion_urgente_supervisor FROM hojas_solicitud WHERE id = :id LIMIT 1");
            $stH->execute(['id' => $idHoja]);
            $h = $stH->fetch(PDO::FETCH_ASSOC);
            if ($h && (int)($h['recepcion_completa'] ?? 1) === 0 && (string)($h['etapa_flujo'] ?? '') === 'recepcion_borrador' && (int)($h['autorizacion_urgente_supervisor'] ?? 0) === 0) {
                return [
                    'ok' => false,
                    'mensaje' => 'La recepción de la hoja aún está en borrador. Atención al Cliente debe completar la recepción antes de emitir informes.'
                ];
            }
        } catch (\Throwable $e) {
        }
        return ['ok' => true, 'mensaje' => ''];
    }

    /**
     * Genera un informe parcial para una edad completada.
     */
    public function generarInformeParcial(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        $this->verificarPermiso($respuesta, 'crear_editar');

        if ($peticion->esPost()) {
            $datos = $peticion->obtenerDatos();
            $esAjax = $peticion->esAjax();

            if (!isset($datos['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals((string)$_SESSION['csrf_token'], (string)$datos['csrf_token'])) {
                if ($esAjax) {
                    $respuesta->enviarJson(['status' => 'error', 'message' => 'Token CSRF inválido.']);
                    return;
                }
                $_SESSION['error'] = 'Token CSRF inválido.';
                $respuesta->redirigir('/Cycsa/publico/laboratorio');
                return;
            }

            $muestraId = (int)($datos['muestra_id'] ?? 0);
            $planEdadId = (int)($datos['plan_edad_id'] ?? 0);
            $idHojaRedir = (int)($datos['id_hoja'] ?? 0);
            $usuarioId = $this->obtenerUsuarioIdAutenticado($peticion, $respuesta);
            if ($usuarioId === null) {
                return;
            }

            $gateOp = $this->validarAprobacionOperacionesParaInforme($idHojaRedir, $muestraId, (int)($datos['id_detalle'] ?? 0));
            if (!$gateOp['ok']) {
                if ($esAjax) {
                    $respuesta->enviarJson(['status' => 'error', 'message' => $gateOp['mensaje']], 409);
                    return;
                }
                $_SESSION['error'] = $gateOp['mensaje'];
                $respuesta->redirigir($idHojaRedir > 0 ? ('/Cycsa/publico/laboratorio/detalle-lote?id_hoja=' . $idHojaRedir) : ('/Cycsa/publico/laboratorio/detalle-muestra?muestra_id=' . $muestraId));
                return;
            }

            $roturasModelo = new RoturasModelo();
            $resultado = $roturasModelo->generarInformeParcial($muestraId, $planEdadId, $usuarioId);

            if ($esAjax) {
                $respuesta->enviarJson([
                    'status' => $resultado['exito'] ? 'success' : 'error',
                    'message' => $resultado['mensaje'],
                    'numero' => $resultado['numero'] ?? ''
                ]);
                return;
            }

            if ($resultado['exito']) {
                $_SESSION['exito'] = $resultado['mensaje'];
            } else {
                $_SESSION['error'] = $resultado['mensaje'];
            }

            if ($idHojaRedir > 0) {
                $respuesta->redirigir('/Cycsa/publico/laboratorio/detalle-lote?id_hoja=' . $idHojaRedir);
                return;
            }
            $respuesta->redirigir('/Cycsa/publico/laboratorio/detalle-muestra?muestra_id=' . $muestraId);
        }
    }

    /**
     * Genera un informe oficial para las muestras con resultados seleccionadas manualmente en Laboratorio.
     * Aplica la regla institucional CYCSA:
     * - Muestra única: CYCSA-INF-MC-0001-26
     * - Consecutivas: CYCSA-INF-MC-0001-0004-26
     * - No consecutivas (salteadas): CYCSA-INF-MC-0001, 0003, 0005-26
     */
    public function generarInformeSeleccion(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        $this->verificarPermiso($respuesta, 'crear_editar');

        if (!$peticion->esPost()) {
            $respuesta->redirigir('/Cycsa/publico/laboratorio');
            return;
        }

        $datos = $peticion->obtenerDatos();
        $esAjax = $peticion->esAjax();
        $idHoja = (int)($datos['id_hoja'] ?? 0);
        $idDetalleParam = (int)($datos['id_detalle'] ?? 0);
        $redirLote = $idHoja > 0
            ? ('/Cycsa/publico/laboratorio/detalle-lote?id_hoja=' . $idHoja . ($idDetalleParam > 0 ? '&id_detalle=' . $idDetalleParam : ''))
            : '/Cycsa/publico/laboratorio';

        if (!isset($datos['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals((string)$_SESSION['csrf_token'], (string)$datos['csrf_token'])) {
            if ($esAjax) {
                $respuesta->enviarJson(['status' => 'error', 'message' => 'Token CSRF inválido.'], 403);
                return;
            }
            $_SESSION['error'] = 'Token CSRF inválido.';
            $respuesta->redirigir($redirLote);
            return;
        }

        $usuarioId = $this->obtenerUsuarioIdAutenticado($peticion, $respuesta);
        if ($usuarioId === null) {
            return;
        }

        $rawIds = $datos['muestra_ids'] ?? [];
        if (is_string($rawIds)) {
            $rawIds = preg_split('/[\s,;]+/', $rawIds, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }
        if (!is_array($rawIds)) {
            $rawIds = [];
        }
        $muestraIds = array_values(array_unique(array_filter(array_map('intval', $rawIds), static fn($v) => $v > 0)));

        $gateOp = $this->validarAprobacionOperacionesParaInforme($idHoja, (int)($muestraIds[0] ?? 0), $idDetalleParam);
        if (!$gateOp['ok']) {
            if ($esAjax) {
                $respuesta->enviarJson(['status' => 'error', 'message' => $gateOp['mensaje']], 409);
                return;
            }
            $_SESSION['error'] = $gateOp['mensaje'];
            $respuesta->redirigir($redirLote);
            return;
        }

        $roturasModelo = new RoturasModelo();
        $resultado = $roturasModelo->generarInformeSeleccionMuestras($idHoja, $muestraIds, $usuarioId);

        if ($esAjax) {
            $respuesta->enviarJson([
                'status' => !empty($resultado['exito']) ? 'success' : 'error',
                'message' => $resultado['mensaje'] ?? '',
                'informe_id' => $resultado['informe_id'] ?? null,
                'numero' => $resultado['numero'] ?? '',
                'modo_secuencia' => $resultado['modo_secuencia'] ?? '',
                'codigos_muestras' => $resultado['codigos_muestras'] ?? [],
            ], !empty($resultado['exito']) ? 200 : 422);
            return;
        }

        if (!empty($resultado['exito'])) {
            $_SESSION['exito'] = $resultado['mensaje'];
        } else {
            $_SESSION['error'] = $resultado['mensaje'] ?? 'No se pudo generar el informe para las muestras seleccionadas.';
        }

        $respuesta->redirigir($redirLote);
    }

    /**
     * Procesa la revisión y aprobación/devolución de informes de ensayo (Rol Supervisor/Calidad/Admin).
     */
    public function procesarRevisionInforme(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);

        $rolUsuario = (int)($_SESSION['usuario_rol'] ?? 0);
        $usuarioId = $this->obtenerUsuarioIdAutenticado($peticion, $respuesta);
        if ($usuarioId === null) {
            return;
        }
        $esAjax = $peticion->esAjax();

        if ($peticion->esPost()) {
            $datos = $peticion->obtenerDatos();

            if (!isset($datos['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals((string)$_SESSION['csrf_token'], (string)$datos['csrf_token'])) {
                if ($esAjax) {
                    $respuesta->enviarJson(['status' => 'error', 'message' => 'Token CSRF inválido.']);
                    return;
                }
                $_SESSION['error'] = 'Token CSRF inválido.';
                $respuesta->redirigir('/Cycsa/publico/laboratorio');
                return;
            }

            $informeId = (int)($datos['informe_id'] ?? 0);
            $muestraId = (int)($datos['muestra_id'] ?? 0);
            $idHojaRedir = (int)($datos['id_hoja'] ?? 0);
            $nuevoEstado = trim($datos['nuevo_estado'] ?? '');
            $motivo = trim($datos['motivo_devolucion'] ?? '');
            $obsPendRaw = $datos['observaciones_pendientes'] ?? null;
            $obsPendientes = is_array($obsPendRaw)
                ? implode('; ', array_filter(array_map('trim', $obsPendRaw)))
                : ($obsPendRaw !== null ? trim((string)$obsPendRaw) : null);

            // Seguridad (Sección 10 Riesgo #1): derivar firmantes estrictamente del usuario autenticado en BD, NUNCA de $_POST['aprobado_nombre']
            unset($_POST['aprobado_nombre'], $_POST['revisado_nombre'], $_POST['revisado_por'], $datos['aprobado_nombre'], $datos['revisado_nombre'], $datos['revisado_por']);
            $nombreUsuarioReal = '';
            try {
                $dbUsr = Conexion::obtenerInstancia();
                $stmtUsr = $dbUsr->prepare("SELECT nombre FROM usuarios WHERE id = :id LIMIT 1");
                $stmtUsr->execute(['id' => $usuarioId]);
                $nomDb = $stmtUsr->fetchColumn();
                if ($nomDb !== false && trim((string)$nomDb) !== '') {
                    $nombreUsuarioReal = trim((string)$nomDb);
                }
            } catch (\Throwable $e) {
                // fallback a sesión
            }
            if ($nombreUsuarioReal === '') {
                $nombreUsuarioReal = trim((string)($_SESSION['usuario_nombre'] ?? ''));
            }

            $extraRevision = [
                'revisado_por' => $usuarioId,
                'revisado_nombre' => $nombreUsuarioReal,
                'aprobado_nombre' => $nombreUsuarioReal,
            ];
            if ($obsPendientes !== null) {
                $extraRevision['observaciones_pendientes'] = $obsPendientes;
            }

            $roturasModelo = new RoturasModelo();
            $resultado = $roturasModelo->procesarRevisionInforme($informeId, $nuevoEstado, $motivo, $usuarioId, $rolUsuario, $extraRevision);

            if ($esAjax) {
                $respuesta->enviarJson([
                    'status' => $resultado['exito'] ? 'success' : 'error',
                    'message' => $resultado['mensaje']
                ]);
                return;
            }

            if ($resultado['exito']) {
                $_SESSION['exito'] = $resultado['mensaje'];
            } else {
                $_SESSION['error'] = $resultado['mensaje'];
            }

            if ($idHojaRedir > 0) {
                $respuesta->redirigir('/Cycsa/publico/laboratorio/detalle-lote?id_hoja=' . $idHojaRedir);
                return;
            }
            $respuesta->redirigir('/Cycsa/publico/laboratorio/detalle-muestra?muestra_id=' . $muestraId);
        }
    }

    /**
     * Emite el Informe Consolidado. Bloqueado si hay parciales pendientes o devueltos.
     */
    public function generarInformeConsolidado(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);

        $rolUsuario = (int)($_SESSION['usuario_rol'] ?? 0);
        $usuarioId = $this->obtenerUsuarioIdAutenticado($peticion, $respuesta);
        if ($usuarioId === null) {
            return;
        }
        $esAjax = $peticion->esAjax();

        if ($peticion->esPost()) {
            $datos = $peticion->obtenerDatos();

            if (!isset($datos['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals((string)$_SESSION['csrf_token'], (string)$datos['csrf_token'])) {
                if ($esAjax) {
                    $respuesta->enviarJson(['status' => 'error', 'message' => 'Token CSRF inválido.']);
                    return;
                }
                $_SESSION['error'] = 'Token CSRF inválido.';
                $respuesta->redirigir('/Cycsa/publico/laboratorio');
                return;
            }

            $muestraId = (int)($datos['muestra_id'] ?? 0);
            $idHojaRedir = (int)($datos['id_hoja'] ?? 0);

            $gateOp = $this->validarAprobacionOperacionesParaInforme($idHojaRedir, $muestraId, (int)($datos['id_detalle'] ?? 0));
            if (!$gateOp['ok']) {
                if ($esAjax) {
                    $respuesta->enviarJson(['status' => 'error', 'message' => $gateOp['mensaje']], 409);
                    return;
                }
                $_SESSION['error'] = $gateOp['mensaje'];
                $respuesta->redirigir($idHojaRedir > 0 ? ('/Cycsa/publico/laboratorio/detalle-lote?id_hoja=' . $idHojaRedir) : ('/Cycsa/publico/laboratorio/detalle-muestra?muestra_id=' . $muestraId));
                return;
            }

            $roturasModelo = new RoturasModelo();
            $resultado = $roturasModelo->generarInformeConsolidado($muestraId, $usuarioId, $rolUsuario);

            if ($esAjax) {
                $respuesta->enviarJson([
                    'status' => $resultado['exito'] ? 'success' : 'error',
                    'message' => $resultado['mensaje'],
                    'numero' => $resultado['numero'] ?? ''
                ]);
                return;
            }

            if ($resultado['exito']) {
                $_SESSION['exito'] = $resultado['mensaje'];
            } else {
                $_SESSION['error'] = $resultado['mensaje'];
            }

            if ($idHojaRedir > 0) {
                $respuesta->redirigir('/Cycsa/publico/laboratorio/detalle-lote?id_hoja=' . $idHojaRedir);
                return;
            }
            $respuesta->redirigir('/Cycsa/publico/laboratorio/detalle-muestra?muestra_id=' . $muestraId);
        }
    }

    /**
     * Emite el Informe Consolidado del lote completo desde Laboratorio (todas las muestras ensayadas)
     * y lo envía directamente a revisión en el módulo Operaciones.
     */
    public function generarInformeConsolidadoLote(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        $this->verificarPermiso($respuesta, 'crear_editar');

        $usuarioId = $this->obtenerUsuarioIdAutenticado($peticion, $respuesta);
        if ($usuarioId === null) {
            return;
        }

        if ($peticion->esPost()) {
            $datos = $peticion->obtenerDatos();
            if (!isset($datos['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals((string)$_SESSION['csrf_token'], (string)$datos['csrf_token'])) {
                $_SESSION['error'] = 'Token CSRF inválido.';
                $respuesta->redirigir('/Cycsa/publico/laboratorio');
                return;
            }

            $idHoja = (int)($datos['id_hoja'] ?? 0);
            $idDetalle = (int)($datos['id_detalle'] ?? 0);
            if ($idHoja <= 0) {
                $_SESSION['error'] = 'Identificador de lote no válido.';
                $respuesta->redirigir('/Cycsa/publico/laboratorio');
                return;
            }

            $redirLote = '/Cycsa/publico/laboratorio/detalle-lote?id_hoja=' . $idHoja . ($idDetalle > 0 ? '&id_detalle=' . $idDetalle : '');

            $gateOp = $this->validarAprobacionOperacionesParaInforme($idHoja, 0, $idDetalle);
            if (!$gateOp['ok']) {
                $_SESSION['error'] = $gateOp['mensaje'];
                $respuesta->redirigir($redirLote);
                return;
            }

            $roturasModelo = new RoturasModelo();
            $resultado = $roturasModelo->generarInformeConsolidadoLoteParaRevision($idHoja, $usuarioId, $idDetalle);

            if (!empty($resultado['exito'])) {
                $_SESSION['exito'] = $resultado['mensaje'];
            } else {
                $_SESSION['error'] = $resultado['mensaje'] ?? 'No se pudo emitir el informe consolidado del lote.';
            }

            $respuesta->redirigir($redirLote);
        }
    }

    /**
     * Reemisión de informe de ensayo (N+1) con invalidación controlada según ISO/IEC 17025.
     */
    public function reemitirInforme(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        $this->verificarPermiso($respuesta, 'crear_editar');

        $usuarioId = $this->obtenerUsuarioIdAutenticado($peticion, $respuesta);
        if ($usuarioId === null) {
            return;
        }
        $esAjax = $peticion->esAjax();

        if ($peticion->esPost()) {
            $datos = $peticion->obtenerDatos();

            if (!isset($datos['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals((string)$_SESSION['csrf_token'], (string)$datos['csrf_token'])) {
                if ($esAjax) {
                    $respuesta->enviarJson(['status' => 'error', 'message' => 'Token CSRF inválido.']);
                    return;
                }
                $_SESSION['error'] = 'Token CSRF inválido.';
                $respuesta->redirigir('/Cycsa/publico/laboratorio');
                return;
            }

            $informeId = (int)($datos['informe_id'] ?? 0);
            $muestraId = (int)($datos['muestra_id'] ?? 0);
            $idHojaRedir = (int)($datos['id_hoja'] ?? 0);
            $motivo = trim($datos['motivo_reemision'] ?? ($datos['motivo'] ?? ''));

            $roturasModelo = new RoturasModelo();
            $resultado = $roturasModelo->reemitirInforme($informeId, $motivo, $usuarioId);

            if ($esAjax) {
                $respuesta->enviarJson([
                    'status' => $resultado['exito'] ? 'success' : 'error',
                    'message' => $resultado['mensaje'],
                    'nuevo_informe_id' => $resultado['nuevo_informe_id'] ?? null,
                    'nuevo_numero' => $resultado['nuevo_numero'] ?? '',
                    'nueva_version' => $resultado['nueva_version'] ?? 1
                ]);
                return;
            }

            if ($resultado['exito']) {
                $_SESSION['exito'] = $resultado['mensaje'];
            } else {
                $_SESSION['error'] = $resultado['mensaje'];
            }

            if ($idHojaRedir > 0) {
                $respuesta->redirigir('/Cycsa/publico/laboratorio/detalle-lote?id_hoja=' . $idHojaRedir);
                return;
            }

            $redir = ($muestraId > 0)
                ? '/Cycsa/publico/laboratorio/detalle-muestra?muestra_id=' . $muestraId
                : '/Cycsa/publico/laboratorio';
            $respuesta->redirigir($redir);
        }
    }

    /**
     * Reidentificación blindada bajo ISO 17025 Cláusula 4.1 y 4.2.
     * Permitido para Administrador (1), Supervisor / Gerente de Calidad (3) o Comercial (2).
     * Prohibido para rol Técnico (6).
     * Registra en bitacora_reidentificacion y bitacora.
     */
    public function reidentificarMuestra(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);

        if ($peticion->esPost()) {
            $datos = $peticion->obtenerDatos();

            if (!isset($datos['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals((string)$_SESSION['csrf_token'], (string)$datos['csrf_token'])) {
                $respuesta->enviarJson([
                    'status' => 'error',
                    'message' => 'Token CSRF inválido o sesión expirada.'
                ], 403);
                return;
            }

            $codigoLab = trim($datos['codigo_lab'] ?? ($datos['muestra_id'] ?? ''));
            $motivo = trim($datos['motivo'] ?? '');
            $usuarioId = (int)($_SESSION['usuario_id'] ?? 0);
            $usuarioNombre = trim($_SESSION['usuario_nombre'] ?? 'Usuario');
            $rolId = (int)($_SESSION['usuario_rol'] ?? 0);
            $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

            $roturasModelo = new RoturasModelo();
            $res = $roturasModelo->reidentificarMuestra($codigoLab, $usuarioId, $usuarioNombre, $rolId, $ip, $motivo);

            $respuesta->enviarJson([
                'status' => $res['exito'] ? 'success' : 'error',
                'message' => $res['mensaje'],
                'datos' => $res['datos'] ?? null
            ], $res['codigo_http'] ?? 200);
        }
    }

    /**
     * Anulación formal e irreversible de una muestra (ISO/IEC 17025).
     * Bloquea permanentemente el código de muestra (MC/MS-XXXX-YY) para que nunca vuelva a reutilizarse.
     * Permitido para roles 1 (Admin), 2 (Gerencia/Comercial) y 3 (Supervisor/Calidad).
     */
    public function anularMuestra(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);

        $esAjax = $peticion->esAjax() || !empty($_SERVER['HTTP_X_REQUESTED_WITH']);
        $rolId = (int)($_SESSION['usuario_rol'] ?? 0);
        if (!in_array($rolId, [1, 2, 3], true)) {
            $msg = 'Solo perfiles de Supervisión, Calidad o Administración pueden anular una muestra.';
            if ($esAjax) {
                $respuesta->enviarJson(['status' => 'error', 'message' => $msg], 403);
                return;
            }
            $_SESSION['error'] = $msg;
            $respuesta->redirigir('/Cycsa/publico/laboratorio');
            return;
        }

        if (!$peticion->esPost()) {
            $respuesta->redirigir('/Cycsa/publico/laboratorio');
            return;
        }

        $datos = $peticion->obtenerDatos();
        if (!isset($datos['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals((string)$_SESSION['csrf_token'], (string)$datos['csrf_token'])) {
            if ($esAjax) {
                $respuesta->enviarJson(['status' => 'error', 'message' => 'Token CSRF inválido o sesión expirada.'], 403);
                return;
            }
            $_SESSION['error'] = 'Token CSRF inválido o sesión expirada.';
            $respuesta->redirigir('/Cycsa/publico/laboratorio');
            return;
        }

        $muestraId = (int)($datos['muestra_id'] ?? 0);
        $idHojaRedir = (int)($datos['id_hoja'] ?? 0);
        $motivo = trim((string)($datos['motivo_anulacion'] ?? ($datos['motivo'] ?? '')));
        $usuarioId = (int)($_SESSION['usuario_id'] ?? 0);
        $usuarioNombre = trim((string)($_SESSION['usuario_nombre'] ?? 'Usuario Sistema'));

        $operacionModelo = new OperacionModelo();
        $res = $operacionModelo->anularMuestra($muestraId, $motivo, $usuarioId, $usuarioNombre);

        if ($esAjax) {
            $respuesta->enviarJson([
                'status' => $res['exito'] ? 'success' : 'error',
                'message' => $res['mensaje'],
                'codigo_muestra' => $res['codigo_muestra'] ?? null,
                'muestra_id' => $muestraId,
            ], $res['exito'] ? 200 : 422);
            return;
        }

        if ($res['exito']) {
            $_SESSION['exito'] = $res['mensaje'];
        } else {
            $_SESSION['error'] = $res['mensaje'];
        }

        $redirectTo = trim((string)($datos['redirect_to'] ?? ''));
        if ($redirectTo !== '' && str_starts_with($redirectTo, '/Cycsa/publico/')) {
            $respuesta->redirigir($redirectTo);
            return;
        }
        if ($idHojaRedir > 0) {
            $respuesta->redirigir('/Cycsa/publico/laboratorio/detalle-lote?id_hoja=' . $idHojaRedir);
            return;
        }
        if ($muestraId > 0) {
            $respuesta->redirigir('/Cycsa/publico/laboratorio/detalle-muestra?muestra_id=' . $muestraId);
            return;
        }
        $respuesta->redirigir('/Cycsa/publico/laboratorio');
    }

    /**
     * Imprime la etiqueta física de probeta/cilindro conteniendo ÚNICAMENTE datos técnicos y código QR.
     * Cero datos de cliente o comerciales (ISO 17025).
     */
    public function imprimirEtiqueta(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        $this->verificarPermiso($respuesta, 'ver');

        $espId = (int)($_GET['id'] ?? 0);
        $db = Conexion::obtenerInstancia();

        $stmt = $db->prepare("
            SELECT esp.*, vm.material_descripcion, vm.diseno_resistencia, vm.plantilla_nombre, vm.norma_referencia
            FROM especimenes esp
            JOIN v_lab_muestras vm ON esp.muestra_id = vm.muestra_id
            WHERE esp.id = :id
        ");
        $stmt->execute(['id' => $espId]);
        $esp = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$esp) {
            $_SESSION['error'] = 'Espécimen no encontrado para emitir etiqueta.';
            $respuesta->redirigir('/Cycsa/publico/laboratorio');
            return;
        }

        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html>
        <html lang="es">
        <head>
            <meta charset="UTF-8">
            <title>Etiqueta Oficial de Espécimen - ' . htmlspecialchars($esp['codigo_lab']) . '</title>
            <style>
                @page { size: 100mm 50mm; margin: 0; }
                body { font-family: "Arial", sans-serif; margin: 0; padding: 6mm; color: #000; }
                .etiqueta-card { border: 2px solid #000; padding: 4mm; border-radius: 4px; display: flex; flex-direction: column; justify-content: space-between; height: 38mm; box-sizing: border-box; }
                .header { display: flex; justify-content: space-between; align-items: center; border-bottom: 1.5px solid #000; padding-bottom: 2mm; margin-bottom: 2mm; }
                .titulo { font-size: 13pt; font-weight: 900; letter-spacing: 0.5px; }
                .codigo-lab { font-size: 16pt; font-weight: 900; font-family: monospace; }
                .body-grid { display: grid; grid-template-columns: 1fr auto; gap: 4mm; align-items: center; }
                .info-item { font-size: 8.5pt; margin-bottom: 1mm; }
                .info-item strong { text-transform: uppercase; }
                .qr-placeholder { width: 22mm; height: 22mm; border: 1px solid #333; display: flex; align-items: center; justify-content: center; font-size: 6pt; text-align: center; }
                .footer { font-size: 7pt; text-align: right; border-top: 1px solid #666; padding-top: 1mm; margin-top: 1mm; font-style: italic; }
            </style>
        </head>
        <body onload="window.print()">
            <div class="etiqueta-card">
                <div class="header">
                    <span class="titulo">CYCSA LIMS &bull; ISO/IEC 17025</span>
                    <span class="codigo-lab">' . htmlspecialchars($esp['codigo_lab']) . '</span>
                </div>
                <div class="body-grid">
                    <div>
                        <div class="info-item"><strong>Material:</strong> ' . htmlspecialchars($esp['material_descripcion']) . '</div>
                        <div class="info-item"><strong>Moldeo:</strong> ' . htmlspecialchars(date('d/m/Y', strtotime($esp['fecha_moldeo']))) . '</div>
                        <div class="info-item"><strong>f\'c Diseño:</strong> ' . htmlspecialchars($esp['diseno_resistencia'] ?: 'N/A') . '</div>
                        <div class="info-item"><strong>Dimensiones:</strong> ' . htmlspecialchars($esp['dimensiones']) . '</div>
                        <div class="info-item"><strong>Norma:</strong> ' . htmlspecialchars($esp['norma_referencia']) . '</div>
                    </div>
                    <div class="qr-placeholder">
                        <img src="https://api.qrserver.com/v1/create-qr-code/?size=85x85&data=' . urlencode(obtenerBaseUrl() . '/laboratorio/detalle-muestra?codigo=' . $esp['codigo_lab']) . '" alt="QR" style="width:100%;height:100%;">
                    </div>
                </div>
                <div class="footer">
                    MUESTRA CIEGA &bull; CLAÚSULAS 4.1 Y 4.2 &bull; IMPARCIALIDAD ESTRICTA
                </div>
            </div>
        </body>
        </html>';
        exit;
    }

    /**
     * Procesa la aceptación técnica y recepción de muestras en el laboratorio (ISO 17025).
     * Además crea automáticamente los especímenes técnicos en la tabla especimenes.
     */
    public function aceptarMuestraRapida(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        $this->verificarPermiso($respuesta, 'crear_editar');

        if ($peticion->esPost()) {
            $datos = $peticion->obtenerDatos();

            if (!isset($datos['csrf_token']) || $datos['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
                $_SESSION['error'] = 'Token CSRF inválido.';
                $respuesta->redirigir('/Cycsa/publico/laboratorio');
                return;
            }

            $idOS = (int)($datos['id_os'] ?? 0);
            $idHoja = (int)($datos['id_hoja'] ?? 0);
            if ($idOS <= 0) {
                $_SESSION['error'] = 'Orden de Servicio inválida.';
                $respuesta->redirigir('/Cycsa/publico/laboratorio');
                return;
            }

            $modelo = new OperacionModelo();
            $resultadoIngreso = $modelo->ingresarMuestrasHojaALaboratorio(
                $idOS,
                $idHoja,
                (int)($_SESSION['usuario_id'] ?? 1),
                true,
                $datos
            );

            if (!empty($resultadoIngreso['ok'])) {
                $hoja = $resultadoIngreso['hoja'] ?? null;
                $numHojaTexto = !empty($hoja['numero_registro']) ? " [Reg: {$hoja['numero_registro']}]" : "";
                $_SESSION['exito'] = "Muestras de la Hoja RT-FM-13{$numHojaTexto} ingresadas a Laboratorio con sus probetas agrupadas y programadas para ensayo.";

                $actualHojaId = (int)($resultadoIngreso['id_hoja'] ?? $idHoja);
                if ($actualHojaId > 0) {
                    $respuesta->redirigir('/Cycsa/publico/laboratorio/detalle-lote?id_hoja=' . $actualHojaId);
                    return;
                }
            } else {
                $_SESSION['error'] = $resultadoIngreso['mensaje'] ?? 'Ocurrió un error al registrar el ingreso de muestras al laboratorio.';
            }

            $respuesta->redirigir('/Cycsa/publico/laboratorio?tab=bandeja');
        }
    }

    /**
     * Permite avanzar o retroceder el estado de una solicitud en el apartado de Aprobación de Laboratorio.
     */
    public function cambiarEstadoKanban(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        $this->verificarPermiso($respuesta, 'crear_editar');

        if ($peticion->esPost()) {
            $datos = $peticion->obtenerDatos();
            $esAjax = $peticion->esAjax();

            $tokenPost = $datos['csrf_token'] ?? '';
            $tokenSession = $_SESSION['csrf_token'] ?? '';

            if (empty($tokenPost) || empty($tokenSession) || !hash_equals($tokenSession, $tokenPost)) {
                if ($esAjax) {
                    $respuesta->enviarJson(['status' => 'error', 'message' => 'Token CSRF inválido o sesión expirada.']);
                    return;
                }
                $_SESSION['error'] = 'Token CSRF inválido.';
                $respuesta->redirigir('/Cycsa/publico/laboratorio?tab=aprobacion');
                return;
            }

            $estadosPermitidos = [
                'Estado 1: Recepcion',
                'Estado 2: Revision',
                'Estado 2: Observada',
                'Estado 4: Ingreso Laboratorio',
                'Estado 5: Solicitud Tecnicos',
                'Estado 7: Revision Resultados',
                'Finalizado'
            ];

            $nuevoEstado = trim($datos['nuevo_estado'] ?? '');
            $motivo = trim($datos['motivo_observacion'] ?? '');
            $idOS = (int)($datos['id_os'] ?? 0);

            if (!in_array($nuevoEstado, $estadosPermitidos, true) || $idOS <= 0) {
                if ($esAjax) {
                    $respuesta->enviarJson(['status' => 'error', 'message' => 'Estado de destino no válido.']);
                    return;
                }
                $_SESSION['error'] = 'Estado de destino no válido.';
                $respuesta->redirigir('/Cycsa/publico/laboratorio?tab=aprobacion');
                return;
            }

            $modelo = new OperacionModelo();
            if ($modelo->actualizarEstadoOS($idOS, $nuevoEstado, !empty($motivo) ? $motivo : null)) {
                registrarEventoOS('laboratorio', 'cambiar_estado', "Estado de Solicitud/OS #{$idOS} actualizado a {$nuevoEstado}" . (!empty($motivo) ? " con motivo: {$motivo}" : ""), $idOS, [
                    'datos' => ['estado' => $nuevoEstado],
                ]);
                if ($esAjax) {
                    $respuesta->enviarJson(['status' => 'success', 'message' => 'Estado actualizado exitosamente.']);
                    return;
                }
                $_SESSION['exito'] = 'Estado de la solicitud actualizado correctamente a: ' . $nuevoEstado;
            } else {
                if ($esAjax) {
                    $respuesta->enviarJson(['status' => 'error', 'message' => 'No se pudo actualizar el estado.']);
                    return;
                }
                $_SESSION['error'] = 'No se pudo actualizar el estado.';
            }

            $respuesta->redirigir('/Cycsa/publico/laboratorio?tab=aprobacion');
        }
    }

    /**
     * Imprime la Hoja de Solicitud de Laboratorio de Materiales y Suelo conforme a ISO 17025.
     */
    public function imprimirHojaSolicitud(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        $this->verificarPermiso($respuesta, 'ver');

        $db = Conexion::obtenerInstancia();
        $idOS = (int)($_GET['id_os'] ?? 0);
        $idHoja = (int)($_GET['id_hoja'] ?? 0);
        $muestraId = (int)($_GET['muestra_id'] ?? 0);

        if ($muestraId > 0 && ($idOS <= 0 || $idHoja <= 0)) {
            $stmtRM = $db->prepare("SELECT id_os, id_hoja FROM recepcion_muestras WHERE id = :mid LIMIT 1");
            $stmtRM->execute(['mid' => $muestraId]);
            $rowRM = $stmtRM->fetch(PDO::FETCH_ASSOC);
            if ($rowRM) {
                if ($idOS <= 0 && !empty($rowRM['id_os'])) {
                    $idOS = (int)$rowRM['id_os'];
                }
                if ($idHoja <= 0 && !empty($rowRM['id_hoja'])) {
                    $idHoja = (int)$rowRM['id_hoja'];
                }
            }
        }

        if ($idHoja > 0 && $idOS <= 0) {
            $stmtHs = $db->prepare("SELECT id_os FROM hojas_solicitud WHERE id = :hid LIMIT 1");
            $stmtHs->execute(['hid' => $idHoja]);
            $idOS = (int)$stmtHs->fetchColumn();
        }

        // Modo RT-FM-60 del Día: imprime todas las muestras programadas para romperse en una misma fecha (?fecha_ensayo=YYYY-MM-DD)
        $fechaDiaSolo = LotesProximosEnsayoServicio::normalizarFecha($_GET['fecha_ensayo'] ?? null);
        if ($idOS <= 0 && $idHoja <= 0 && $muestraId <= 0 && $fechaDiaSolo !== null) {
            $resDia = LotesProximosEnsayoServicio::obtenerLotesProximosDesdeBD($db, [
                'periodo' => 'todos',
                'incluir_ensayados' => !empty($_GET['incluir_ensayados']),
                'modo_ciego' => true,
            ]);
            $lotesDia = array_values(array_filter(
                $resDia['todos_lotes'] ?? [],
                static fn(array $lt): bool => (string)($lt['fecha_ensayo'] ?? '') === $fechaDiaSolo
            ));

            $muestrasDia = [];
            $registrosDia = [];
            foreach ($lotesDia as $ltD) {
                $regD = (string)($ltD['numero_registro'] ?? '');
                if ($regD !== '') {
                    $registrosDia[$regD] = $regD;
                }
                foreach (($ltD['muestras'] ?? []) as $mD) {
                    $muestrasDia[] = [
                        'codigo_muestra' => (string)($mD['codigo_muestra'] ?? ''),
                        'codigo_campo' => (string)($mD['codigo_campo'] ?? ''),
                        'numero_registro' => $regD,
                        'fecha_recepcion' => (string)($mD['fecha_recepcion'] ?? $fechaDiaSolo),
                        'fecha_elaboracion' => (string)($mD['fecha_fabricacion'] ?? ''),
                        'fecha_ensayo' => $fechaDiaSolo,
                        'edad_dias' => (int)($mD['edad_dias'] ?? ($ltD['edad_dias'] ?? 0)),
                        'nombre_ensayo' => (string)($mD['nombre_ensayo'] ?? ($ltD['nombre_ensayo'] ?? 'Ensayo de Laboratorio')),
                    ];
                }
            }

            $hojaSintetica = [
                'id' => 0,
                'numero_registro' => !empty($registrosDia) ? ('Día ' . date('d/m/Y', strtotime($fechaDiaSolo)) . ' (Regs: ' . implode(', ', array_values($registrosDia)) . ')') : ('Día ' . date('d/m/Y', strtotime($fechaDiaSolo))),
                'codigo_documento' => 'CYCSA-RT-FM-60 · Programación Diaria',
                'fecha_hora_toma_muestra' => $fechaDiaSolo,
                'observaciones' => 'Programación conjunta de muestras con fecha de ruptura ' . date('d/m/Y', strtotime($fechaDiaSolo)) . ' (' . count($lotesDia) . ' lote(s) · ' . count($muestrasDia) . ' muestra(s)).',
            ];

            $this->renderizarSinLayout('operaciones/vistas/hoja_solicitud_laboratorio_print', [
                'os' => ['fecha_muestreo' => $fechaDiaSolo],
                'hoja' => $hojaSintetica,
                'ensayos' => [],
                'recepcion' => ['fecha_recepcion' => $fechaDiaSolo],
                'muestrasLote' => $muestrasDia,
                'muestras' => $muestrasDia,
                'loteProximoActivo' => [
                    'lote_indice_hoja' => 1,
                    'total_lotes_hoja' => max(1, count($lotesDia)),
                    'fecha_ensayo' => $fechaDiaSolo,
                    'edad_dias' => 0,
                    'total_muestras_hoja' => count($muestrasDia),
                    'total_partes' => 1,
                    'lote_parte' => 1,
                ],
                'lotesProximosHoja' => [],
                'modoLoteProximo' => true,
                'modoDiaCompleto' => true,
                'fechaDiaFm60' => $fechaDiaSolo,
            ]);
            return;
        }

        if ($idOS <= 0) {
            $_SESSION['error'] = 'No se encontró la hoja o muestra para visualizar CYCSA-RT-FM-60.';
            $respuesta->redirigir('/Cycsa/publico/laboratorio');
            return;
        }

        $modelo = new OperacionModelo();

        $os = $modelo->obtenerOSPorId($idOS);
        if (!$os) {
            $_SESSION['error'] = 'Orden de Servicio no encontrada.';
            $respuesta->redirigir('/Cycsa/publico/laboratorio');
            return;
        }

        $hoja = $modelo->obtenerHojaSolicitudPorOS($idOS, $idHoja > 0 ? $idHoja : null);
        $idHojaEfectivo = $idHoja > 0 ? $idHoja : (int)($hoja['id'] ?? 0);
        $ensayos = $modelo->filtrarDetallesPermitidos($idOS, $modelo->obtenerDetallesCotizacion((int)$os['id_cotizacion']));

        if ($hoja && !empty($hoja['id_detalle_cotizacion'])) {
            $idDetHoja = (int)$hoja['id_detalle_cotizacion'];
            $ensayosHoja = array_values(array_filter($ensayos, fn($e) => (int)($e['id'] ?? 0) === $idDetHoja));
            if (!empty($ensayosHoja)) {
                $ensayos = $ensayosHoja;
            } else {
                $stmtD = $db->prepare("SELECT cd.*, p.codigo_servicio, p.norma_astm, p.nombre_comercial, fe.archivo_markdown, fe.nombre AS formato_nombre 
                                       FROM cotizacion_detalles cd
                                       LEFT JOIN productos p ON cd.id_producto = p.id
                                       LEFT JOIN formatos_ensayos fe ON p.formato_id = fe.id
                                       WHERE cd.id = :id");
                $stmtD->execute(['id' => $idDetHoja]);
                $detHojaPrint = $stmtD->fetch(PDO::FETCH_ASSOC);
                $esComercialMensual = $detHojaPrint && function_exists('esLineaComercialServicioMensual') && esLineaComercialServicioMensual($detHojaPrint);
                if ($detHojaPrint && (!$esComercialMensual || empty($ensayos))) {
                    $ensayos = [$detHojaPrint];
                }
            }
        }

        // Mapas auxiliares para resolver el ensayo técnico REAL asignado a cada muestra (nunca la línea comercial mensual)
        $mapaDetallesCot = [];
        $mapaProductos = [];
        try {
            $stmtAllDet = $db->prepare("
                SELECT cd.id, cd.id_producto, cd.descripcion_ensayo, cd.observaciones,
                       COALESCE(p.nombre_comercial, p.ensayo_servicio, '') AS prod_nombre
                FROM cotizacion_detalles cd
                LEFT JOIN productos p ON p.id = cd.id_producto
                WHERE cd.id_cotizacion = :id_cot
                ORDER BY cd.id ASC
            ");
            $stmtAllDet->execute(['id_cot' => (int)($os['id_cotizacion'] ?? 0)]);
            foreach ($stmtAllDet->fetchAll(PDO::FETCH_ASSOC) ?: [] as $dRow) {
                $esCom = function_exists('esLineaComercialServicioMensual') && esLineaComercialServicioMensual($dRow);
                if (!$esCom) {
                    $nomD = trim((string)($dRow['descripcion_ensayo'] ?: ($dRow['prod_nombre'] ?? '')));
                    if ($nomD !== '') {
                        $mapaDetallesCot[(int)$dRow['id']] = $nomD;
                    }
                }
                if (!empty($dRow['id_producto']) && !empty($dRow['prod_nombre'])) {
                    $mapaProductos[(int)$dRow['id_producto']] = trim((string)$dRow['prod_nombre']);
                }
            }
        } catch (\Throwable $e) {
        }

        $mapaHsdPorCodigo = [];
        $listaHsdOrdenada = [];
        if ($idHojaEfectivo > 0) {
            try {
                $stmtHsdMap = $db->prepare("
                    SELECT hsd.orden, hsd.codigo_muestra, hsd.id_detalle_cotizacion, hsd.ensayo_id,
                           cd.id_producto AS cd_id_producto, cd.descripcion_ensayo AS cd_descripcion, cd.observaciones AS cd_observaciones,
                           COALESCE(p_cd.nombre_comercial, p_cd.ensayo_servicio, p_hsd.nombre_comercial, p_hsd.ensayo_servicio, '') AS prod_nombre
                    FROM hojas_solicitud_detalles hsd
                    LEFT JOIN cotizacion_detalles cd ON cd.id = hsd.id_detalle_cotizacion
                    LEFT JOIN productos p_cd ON p_cd.id = cd.id_producto
                    LEFT JOIN productos p_hsd ON p_hsd.id = hsd.ensayo_id
                    WHERE hsd.id_hoja_solicitud = :id_hoja
                    ORDER BY hsd.orden ASC, hsd.id ASC
                ");
                $stmtHsdMap->execute(['id_hoja' => $idHojaEfectivo]);
                foreach ($stmtHsdMap->fetchAll(PDO::FETCH_ASSOC) ?: [] as $hRow) {
                    $nomResuelto = '';
                    $cdDesc = trim((string)($hRow['cd_descripcion'] ?? ''));
                    if ($cdDesc !== '' && !(function_exists('esLineaComercialServicioMensual') && esLineaComercialServicioMensual([
                        'id_producto' => $hRow['cd_id_producto'] ?? null,
                        'observaciones' => $hRow['cd_observaciones'] ?? '',
                        'descripcion_ensayo' => $cdDesc,
                    ]))) {
                        $nomResuelto = $cdDesc;
                    } elseif (!empty($hRow['prod_nombre'])) {
                        $nomResuelto = trim((string)$hRow['prod_nombre']);
                    }
                    $hRow['nombre_ensayo_resuelto'] = $nomResuelto;
                    $listaHsdOrdenada[] = $hRow;
                    $codKey = strtoupper(trim((string)($hRow['codigo_muestra'] ?? '')));
                    if ($codKey !== '' && $nomResuelto !== '') {
                        $mapaHsdPorCodigo[$codKey] = $nomResuelto;
                    }
                    if (!empty($hRow['ensayo_id']) && !empty($hRow['prod_nombre'])) {
                        $mapaProductos[(int)$hRow['ensayo_id']] = trim((string)$hRow['prod_nombre']);
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        $resolverNombreEnsayoMuestra = static function (
            ?int $idDetMuestra,
            ?string $codMuestra,
            ?string $codCampo,
            ?string $nombreActual,
            ?int $idProdFallback = null
        ) use ($mapaDetallesCot, $mapaHsdPorCodigo, $mapaProductos, $ensayos): string {
            if ($idDetMuestra !== null && $idDetMuestra > 0 && isset($mapaDetallesCot[$idDetMuestra])) {
                return $mapaDetallesCot[$idDetMuestra];
            }
            $kCampo = strtoupper(trim((string)$codCampo));
            if ($kCampo !== '' && isset($mapaHsdPorCodigo[$kCampo])) {
                return $mapaHsdPorCodigo[$kCampo];
            }
            $kMuestra = strtoupper(trim((string)$codMuestra));
            if ($kMuestra !== '' && isset($mapaHsdPorCodigo[$kMuestra])) {
                return $mapaHsdPorCodigo[$kMuestra];
            }
            $nomAct = trim((string)$nombreActual);
            if ($nomAct !== '' && !(function_exists('esLineaComercialServicioMensual') && esLineaComercialServicioMensual(['descripcion_ensayo' => $nomAct]))) {
                return $nomAct;
            }
            if ($idProdFallback !== null && $idProdFallback > 0 && isset($mapaProductos[$idProdFallback])) {
                return $mapaProductos[$idProdFallback];
            }
            return (string)($ensayos[0]['descripcion_ensayo'] ?? 'Ensayo Estándar');
        };

        if ($idHoja > 0) {
            $stmtMin = $db->prepare("SELECT MIN(id) FROM hojas_solicitud WHERE id_os = :id_os");
            $stmtMin->execute(['id_os' => $idOS]);
            $minHojaId = (int)$stmtMin->fetchColumn();

            if ($idHoja === $minHojaId) {
                $stmtRec = $db->prepare("SELECT * FROM recepcion_muestras WHERE id_os = :id_os AND (id_hoja = :id_hoja OR id_hoja IS NULL) ORDER BY id DESC LIMIT 1");
            } else {
                $stmtRec = $db->prepare("SELECT * FROM recepcion_muestras WHERE id_os = :id_os AND id_hoja = :id_hoja ORDER BY id DESC LIMIT 1");
            }
            $stmtRec->execute(['id_os' => $idOS, 'id_hoja' => $idHoja]);
        } else {
            $stmtRec = $db->prepare("SELECT * FROM recepcion_muestras WHERE id_os = :id_os ORDER BY id DESC LIMIT 1");
            $stmtRec->execute(['id_os' => $idOS]);
        }
        $recepcion = $stmtRec->fetch(PDO::FETCH_ASSOC);

        if ($idHoja > 0) {
            $sqlHojaCond = ($idHoja === $minHojaId) ? "(rm.id_hoja = :id_hoja OR rm.id_hoja IS NULL)" : "rm.id_hoja = :id_hoja";
            $stmtMuestras = $db->prepare("
                SELECT rm.codigo_muestra, rm.codigo_campo, rm.id_detalle_cotizacion, rm.fecha_recepcion, lm.fecha_moldeo AS fecha_elaboracion,
                       (SELECT descripcion_ensayo FROM cotizacion_detalles cd WHERE cd.id = (SELECT id_detalle_cotizacion FROM ensayo_edades ee WHERE ee.id_lote = lm.id LIMIT 1)) AS nombre_ensayo
                FROM recepcion_muestras rm
                LEFT JOIN lotes_muestras lm ON lm.id_recepcion = rm.id
                WHERE rm.id_os = :id_os AND {$sqlHojaCond}
                ORDER BY rm.id ASC
            ");
            $stmtMuestras->execute(['id_os' => $idOS, 'id_hoja' => $idHoja]);
        } else {
            $stmtMuestras = $db->prepare("
                SELECT rm.codigo_muestra, rm.codigo_campo, rm.id_detalle_cotizacion, rm.fecha_recepcion, lm.fecha_moldeo AS fecha_elaboracion,
                       (SELECT descripcion_ensayo FROM cotizacion_detalles cd WHERE cd.id = (SELECT id_detalle_cotizacion FROM ensayo_edades ee WHERE ee.id_lote = lm.id LIMIT 1)) AS nombre_ensayo
                FROM recepcion_muestras rm
                LEFT JOIN lotes_muestras lm ON lm.id_recepcion = rm.id
                WHERE rm.id_os = :id_os
                ORDER BY rm.id ASC
            ");
            $stmtMuestras->execute(['id_os' => $idOS]);
        }
        $muestrasLote = $stmtMuestras->fetchAll(PDO::FETCH_ASSOC);
        foreach ($muestrasLote as &$mRowLote) {
            $mRowLote['nombre_ensayo'] = $resolverNombreEnsayoMuestra(
                !empty($mRowLote['id_detalle_cotizacion']) ? (int)$mRowLote['id_detalle_cotizacion'] : null,
                $mRowLote['codigo_muestra'] ?? null,
                $mRowLote['codigo_campo'] ?? null,
                $mRowLote['nombre_ensayo'] ?? null,
                null
            );
        }
        unset($mRowLote);

        // Si hay muestras declaradas en RT-FM-13 que aún no ingresaron a recepcion_muestras (ej. antes de programación), complementar para vista general
        $soloProximosParam = !empty($_GET['solo_proximos']);
        $fechaEnsayoParam = LotesProximosEnsayoServicio::normalizarFecha($_GET['fecha_ensayo'] ?? null);
        $edadDiasParam = isset($_GET['edad_dias']) && is_numeric($_GET['edad_dias']) ? (int)$_GET['edad_dias'] : 0;
        $idDetalleParam = isset($_GET['id_detalle']) && is_numeric($_GET['id_detalle']) ? (int)$_GET['id_detalle'] : 0;
        $loteParteParam = isset($_GET['lote_parte']) && is_numeric($_GET['lote_parte']) ? max(1, (int)$_GET['lote_parte']) : 0;
        $periodoParam = strtolower(trim((string)($_GET['periodo'] ?? '')));
        $forzarTodos = !empty($_GET['todos']);

        $lotesProximosHoja = [];
        $loteProximoActivo = null;
        $modoLoteProximo = false;

        if ($idHojaEfectivo > 0 && !$forzarTodos) {
            $resProximosHoja = LotesProximosEnsayoServicio::obtenerLotesProximosDesdeBD($db, [
                'id_hoja' => $idHojaEfectivo,
                'periodo' => $periodoParam !== '' ? $periodoParam : 'todos',
                'incluir_ensayados' => false,
                'modo_ciego' => true,
            ]);
            $lotesProximosHoja = $resProximosHoja['lotes'] ?? [];
            $todosLotesHoja = $resProximosHoja['todos_lotes'] ?? [];

            $solicitaFiltroLote = $soloProximosParam
                || $fechaEnsayoParam !== null
                || $edadDiasParam > 0
                || $loteParteParam > 0
                || $periodoParam !== '';

            if (!empty($lotesProximosHoja) || ($solicitaFiltroLote && !empty($todosLotesHoja))) {
                $candidatos = !empty($lotesProximosHoja) ? $lotesProximosHoja : $todosLotesHoja;
                if ($fechaEnsayoParam !== null || $edadDiasParam > 0 || $idDetalleParam > 0 || $loteParteParam > 0) {
                    $filtrados = array_values(array_filter($candidatos, static function (array $lt) use ($fechaEnsayoParam, $edadDiasParam, $idDetalleParam, $loteParteParam): bool {
                        if ($fechaEnsayoParam !== null && (string)($lt['fecha_ensayo'] ?? '') !== $fechaEnsayoParam) {
                            return false;
                        }
                        if ($edadDiasParam > 0 && (int)($lt['edad_dias'] ?? 0) !== $edadDiasParam) {
                            return false;
                        }
                        if ($idDetalleParam > 0 && (int)($lt['id_detalle_cotizacion'] ?? 0) !== $idDetalleParam) {
                            return false;
                        }
                        if ($loteParteParam > 0 && (int)($lt['lote_parte'] ?? 1) !== $loteParteParam) {
                            return false;
                        }
                        return true;
                    }));
                    $loteProximoActivo = $filtrados[0] ?? ($candidatos[0] ?? null);
                } else {
                    $loteProximoActivo = $candidatos[0] ?? null;
                }

                if ($loteProximoActivo !== null) {
                    $modoLoteProximo = true;
                    $muestrasLote = [];
                    foreach ($loteProximoActivo['muestras'] ?? [] as $mProx) {
                        $muestrasLote[] = [
                            'codigo_muestra' => (string)($mProx['codigo_muestra'] ?? ''),
                            'codigo_campo' => (string)($mProx['codigo_campo'] ?? ''),
                            'id_detalle_cotizacion' => (int)($mProx['id_detalle_cotizacion'] ?? 0),
                            'fecha_recepcion' => (string)($mProx['fecha_recepcion'] ?? ''),
                            'fecha_elaboracion' => (string)($mProx['fecha_fabricacion'] ?? ''),
                            'fecha_ensayo' => (string)($mProx['fecha_ensayo'] ?? ''),
                            'edad_dias' => (int)($mProx['edad_dias'] ?? 0),
                            'nombre_ensayo' => $resolverNombreEnsayoMuestra(
                                !empty($mProx['id_detalle_cotizacion']) ? (int)$mProx['id_detalle_cotizacion'] : null,
                                $mProx['codigo_muestra'] ?? null,
                                $mProx['codigo_campo'] ?? null,
                                $mProx['nombre_ensayo'] ?? null,
                                null
                            ),
                        ];
                    }
                    if (!empty($todosLotesHoja)) {
                        $lotesProximosHoja = $todosLotesHoja;
                    }
                }
            } elseif ($solicitaFiltroLote && empty($lotesProximosHoja)) {
                $modoLoteProximo = true;
                $muestrasLote = [];
            }
        }

        // Si no estamos en modo lote próximo y faltan muestras declaradas en RT-FM-13, completar desde la Hoja RT-FM-13
        if (!$modoLoteProximo && $hoja && (!empty($hoja['muestras_json']) || !empty($listaHsdOrdenada))) {
            $codsEnLote = [];
            foreach ($muestrasLote as $mlEx) {
                $kEx = strtoupper(trim((string)($mlEx['codigo_muestra'] ?? '')));
                if ($kEx !== '') {
                    $codsEnLote[$kEx] = true;
                }
            }
            $declaradas = json_decode((string)($hoja['muestras_json'] ?? '[]'), true) ?: [];
            if (empty($declaradas) && !empty($listaHsdOrdenada)) {
                foreach ($listaHsdOrdenada as $hOrd) {
                    $declaradas[] = [
                        'nombre_muestra' => $hOrd['codigo_muestra'] ?? '',
                        'id_detalle_cotizacion' => $hOrd['id_detalle_cotizacion'] ?? null,
                        'ensayo_id' => $hOrd['ensayo_id'] ?? null,
                    ];
                }
            }
            $anioShort = date('y');
            $prefijoMuestra = determinarPrefijoMuestraOS($os);
            $siguienteCorr = $modelo->obtenerSiguienteConsecutivoMuestra((int)date('Y'), $prefijoMuestra);

            foreach ($declaradas as $idx => $dec) {
                $codDeclarado = trim((string)($dec['nombre_muestra'] ?? ($dec['codigo_muestra'] ?? '')));
                $codFinal = (preg_match('/^(MC|MS)-\d{3,}-\d{2}(-CR)?$/i', $codDeclarado) === 1)
                    ? strtoupper($codDeclarado)
                    : sprintf("{$prefijoMuestra}-%04d-%02d", $siguienteCorr + $idx, $anioShort);
                if (isset($codsEnLote[strtoupper($codFinal)])) {
                    continue;
                }
                $hsdFila = $listaHsdOrdenada[$idx] ?? null;
                $idDetDec = (int)($dec['id_detalle_cotizacion'] ?? ($hsdFila['id_detalle_cotizacion'] ?? 0));
                $idProdDec = (int)($dec['ensayo_id'] ?? ($hsdFila['ensayo_id'] ?? 0));
                $muestrasLote[] = [
                    'codigo_muestra' => $codFinal,
                    'codigo_campo' => $codDeclarado !== '' ? $codDeclarado : ($prefijoMuestra . '-' . ($idx + 1)),
                    'fecha_recepcion' => date('Y-m-d'),
                    'fecha_elaboracion' => !empty($hoja['fecha_hora_toma_muestra']) ? date('Y-m-d', strtotime($hoja['fecha_hora_toma_muestra'])) : date('Y-m-d'),
                    'nombre_ensayo' => $resolverNombreEnsayoMuestra(
                        $idDetDec > 0 ? $idDetDec : null,
                        $codFinal,
                        $codDeclarado,
                        $hsdFila['nombre_ensayo_resuelto'] ?? null,
                        $idProdDec > 0 ? $idProdDec : null
                    ),
                ];
            }
        }

        $this->renderizarSinLayout('operaciones/vistas/hoja_solicitud_laboratorio_print', [
            'os' => $os,
            'hoja' => $hoja,
            'ensayos' => $ensayos,
            'recepcion' => $recepcion,
            'muestrasLote' => $muestrasLote,
            'muestras' => $muestrasLote,
            'loteProximoActivo' => $loteProximoActivo,
            'lotesProximosHoja' => $lotesProximosHoja,
            'modoLoteProximo' => $modoLoteProximo,
        ]);
    }

    /**
     * Endpoint AJAX para evaluar en tiempo real cualquier Hoja de Cálculo (RT-FM-25 al RT-FM-64)
     * utilizando MotorHojasCalculoServicio y EvaluadorFormula.
     */
    public function calcularHcAjax(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        $this->verificarPermiso($respuesta, 'ver');

        if ($this->obtenerUsuarioIdAutenticado($peticion, $respuesta) === null) {
            return;
        }

        $datos = $peticion->obtenerDatos();
        if ($peticion->esPost() && !$this->verificarTokenCsrf($peticion, $respuesta, $datos)) {
            return;
        }

        $codigoFormato = strtoupper(trim((string)($datos['codigo_formato'] ?? 'RT-FM-61')));
        $entradas = isset($datos['entradas']) && is_array($datos['entradas']) ? $datos['entradas'] : $datos;

        try {
            $motor = new \Cycsa\Modulos\Operaciones\Servicios\MotorHojasCalculoServicio();
            if (!in_array($codigoFormato, $motor->listarCodigosFormatos(), true)) {
                $respuesta->enviarJson([
                    'status' => 'error',
                    'message' => 'Formato de hoja de cálculo no válido.'
                ], 422);
                return;
            }

            $resultado = $motor->evaluarEspecimen($codigoFormato, $entradas);
            $respuesta->enviarJson([
                'status' => 'success',
                'data' => $resultado
            ]);
        } catch (\Throwable $e) {
            error_log('LaboratorioControlador::calcularHcAjax error: ' . $e->getMessage());
            $respuesta->enviarJson([
                'status' => 'error',
                'message' => 'No fue posible procesar los datos de la hoja de cálculo. Verifique los valores ingresados.'
            ], 422);
        }
    }

    /**
     * Endpoint aditivo para evaluar y registrar una Hoja de Campo (RT-FM-54, RT-FM-55, RT-FM-62)
     * o Proctor (RT-FM-27) con enlace automático de PVSM y Humedad Óptima.
     */
    public function registrarHojaCampoHc(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        $this->verificarPermiso($respuesta, 'crear_editar');

        $usuarioId = $this->obtenerUsuarioIdAutenticado($peticion, $respuesta);
        if ($usuarioId === null) {
            return;
        }

        $datos = $peticion->obtenerDatos();
        if (!$this->verificarTokenCsrf($peticion, $respuesta, $datos)) {
            return;
        }

        $idOs = (int)($datos['id_os'] ?? 0);
        $codigoFormato = strtoupper(trim((string)($datos['codigo_formato'] ?? '')));
        $variante = trim((string)($datos['variante'] ?? 'ESTANDAR'));
        $encabezado = isset($datos['encabezado']) && is_array($datos['encabezado']) ? $datos['encabezado'] : [];
        $puntos = isset($datos['puntos']) && is_array($datos['puntos']) ? $datos['puntos'] : [];
        $proctorMuestraId = !empty($datos['proctor_muestra_id']) ? (int)$datos['proctor_muestra_id'] : null;
        $muestraId = !empty($datos['muestra_id']) ? (int)$datos['muestra_id'] : null;
        $idHoja = !empty($datos['id_hoja_solicitud']) ? (int)$datos['id_hoja_solicitud'] : null;

        if (!in_array($codigoFormato, ['RT-FM-27', 'RT-FM-54', 'RT-FM-55', 'RT-FM-62'], true)) {
            $respuesta->enviarJson([
                'status' => 'error',
                'message' => 'Formato de hoja de campo no válido.'
            ], 422);
            return;
        }

        try {
            $servicio = new \Cycsa\Modulos\Operaciones\Servicios\HojaCampoProctorServicio();
            if ($codigoFormato === 'RT-FM-27') {
                $res = $servicio->registrarResultadoProctor($idOs, $encabezado, $puntos, $muestraId, $idHoja, $usuarioId, $variante);
            } else {
                $res = $servicio->evaluarYRegistrarHojaCampo($idOs, $codigoFormato, $puntos, $encabezado, $proctorMuestraId, $muestraId, $idHoja, $usuarioId, $variante);
            }
            $respuesta->enviarJson([
                'status' => 'success',
                'data' => $res
            ]);
        } catch (\Throwable $e) {
            error_log('LaboratorioControlador::registrarHojaCampoHc error: ' . $e->getMessage());
            $respuesta->enviarJson([
                'status' => 'error',
                'message' => 'No fue posible registrar la hoja de campo. Verifique los datos ingresados.'
            ], 422);
        }
    }

    /**
     * Renderiza el informe imprimible oficial para los 5 formatos nuevos de Hojas de Cálculo
     * que no poseen equivalente RT-FM-22 (RT-FM-46 CBR, RT-FM-56 Picnómetros, RT-FM-58 Sanidad,
     * RT-FM-62 Infiltración, RT-FM-64 Acero) cargando exclusivamente registros reales de BD.
     */
    public function imprimirReporteHcNuevo(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        $this->verificarPermiso($respuesta, 'ver');

        if ($this->obtenerUsuarioIdAutenticado($peticion, $respuesta) === null) {
            return;
        }

        $codigoFormato = strtoupper(trim((string)($_GET['formato'] ?? '')));
        $motor = new \Cycsa\Modulos\Operaciones\Servicios\MotorHojasCalculoServicio();
        $mapeador = new \Cycsa\Modulos\Operaciones\Servicios\MapeadorRtFm22Servicio($motor);

        if (!$mapeador->esFormatoReporteNuevoValido($codigoFormato)) {
            if ($peticion->esAjax()) {
                $respuesta->enviarJson([
                    'status' => 'error',
                    'message' => 'El formato solicitado no es un reporte válido.'
                ], 422);
                return;
            }
            $_SESSION['error'] = 'El formato solicitado no es un reporte válido.';
            $respuesta->redirigir('/Cycsa/publico/laboratorio');
            return;
        }

        try {
            $reporte = $mapeador->construirReporteNuevoDesdeBaseDatos($codigoFormato, $_GET);
        } catch (\Throwable $e) {
            error_log('LaboratorioControlador::imprimirReporteHcNuevo error: ' . $e->getMessage());
            $reporte = null;
        }

        if ($reporte === null) {
            if ($peticion->esAjax()) {
                $respuesta->enviarJson([
                    'status' => 'error',
                    'message' => 'No se encontraron datos reales registrados en base de datos para emitir este informe.'
                ], 404);
                return;
            }
            $_SESSION['error'] = 'No se encontraron datos reales registrados en base de datos para emitir este informe.';
            $respuesta->redirigir('/Cycsa/publico/laboratorio');
            return;
        }

        require dirname(__DIR__) . '/Vistas/reporte_hc_nuevo_print.php';
    }

    /**
     * Obtiene los datos técnicos capturados en la matriz de Operaciones para una muestra específica.
     */
    private function obtenerDatosMatrizPorMuestra(PDO $db, array $muestra): array {
        $codigoLab = trim((string)($muestra['codigo_lab'] ?? ($muestra['codigo_muestra'] ?? '')));
        $idHoja = (int)($muestra['id_hoja'] ?? 0);
        $idOs = (int)($muestra['id_os'] ?? 0);

        if (!empty($muestra['muestra_id']) && ($idHoja <= 0 || $idOs <= 0 || $codigoLab === '')) {
            $stmtRm = $db->prepare("SELECT id_os, id_hoja, codigo_muestra FROM recepcion_muestras WHERE id = :id");
            $stmtRm->execute(['id' => (int)$muestra['muestra_id']]);
            $rmInfo = $stmtRm->fetch(PDO::FETCH_ASSOC);
            if ($rmInfo) {
                $idOs = $idOs ?: (int)($rmInfo['id_os'] ?? 0);
                $idHoja = $idHoja ?: (int)($rmInfo['id_hoja'] ?? 0);
                if ($codigoLab === '') {
                    $codigoLab = trim((string)($rmInfo['codigo_muestra'] ?? ''));
                }
            }
        }

        $idDetalle = 0;
        if ($idHoja > 0) {
            $stmtH = $db->prepare("SELECT id_os, id_detalle_cotizacion FROM hojas_solicitud WHERE id = :id");
            $stmtH->execute(['id' => $idHoja]);
            $hRow = $stmtH->fetch(PDO::FETCH_ASSOC);
            if ($hRow) {
                $idOs = $idOs ?: (int)($hRow['id_os'] ?? 0);
                $idDetalle = (int)($hRow['id_detalle_cotizacion'] ?? 0);
            }
        }
        if ($idDetalle <= 0 && $idHoja > 0 && $codigoLab !== '') {
            try {
                $codBaseM = preg_replace('/-\d+$/', '', $codigoLab);
                $stmtHsdM = $db->prepare("
                    SELECT id_detalle_cotizacion
                    FROM hojas_solicitud_detalles
                    WHERE id_hoja_solicitud = :hid
                      AND (codigo_muestra = :cod OR codigo_muestra = :cod_base)
                      AND id_detalle_cotizacion IS NOT NULL AND id_detalle_cotizacion > 0
                    ORDER BY orden ASC, id ASC LIMIT 1
                ");
                $stmtHsdM->execute(['hid' => $idHoja, 'cod' => $codigoLab, 'cod_base' => $codBaseM]);
                $idDetalle = (int)$stmtHsdM->fetchColumn();
            } catch (\Throwable $e) {
            }
        }
        if ($idDetalle <= 0 && $idOs > 0) {
            $stmtCd = $db->prepare("
                SELECT cd.id FROM cotizacion_detalles cd
                INNER JOIN ordenes_servicio os ON os.id_cotizacion = cd.id_cotizacion
                WHERE os.id = :id_os
                ORDER BY cd.id ASC LIMIT 1
            ");
            $stmtCd->execute(['id_os' => $idOs]);
            $idDetalle = (int)$stmtCd->fetchColumn();
        }

        $detallesIds = [];
        if ($idDetalle > 0) {
            $detallesIds[$idDetalle] = true;
        }
        if ($idHoja > 0) {
            try {
                $stmtHsdD = $db->prepare("SELECT DISTINCT id_detalle_cotizacion FROM hojas_solicitud_detalles WHERE id_hoja_solicitud = :hid AND id_detalle_cotizacion IS NOT NULL AND id_detalle_cotizacion > 0");
                $stmtHsdD->execute(['hid' => $idHoja]);
                foreach ($stmtHsdD->fetchAll(PDO::FETCH_COLUMN) as $didH) {
                    if ((int)$didH > 0) $detallesIds[(int)$didH] = true;
                }
            } catch (\Throwable $e) {
            }
        }

        $filasMatriz = [];
        $capturaTecnicaMatriz = [];
        foreach (array_keys($detallesIds) as $didBusq) {
            $stmtDet = $db->prepare("SELECT resultados_json FROM cotizacion_detalles WHERE id = :id");
            $stmtDet->execute(['id' => (int)$didBusq]);
            $rawJson = $stmtDet->fetchColumn();
            if (!empty($rawJson)) {
                $decoded = json_decode((string)$rawJson, true);
                if (is_array($decoded)) {
                    if (!empty($decoded['filas']) && is_array($decoded['filas'])) {
                        $filasMatriz = array_merge($filasMatriz, $decoded['filas']);
                    }
                    if (!empty($decoded['captura_tecnica']) && is_array($decoded['captura_tecnica'])) {
                        $capturaTecnicaMatriz = array_merge($capturaTecnicaMatriz, $decoded['captura_tecnica']);
                    }
                }
            }
        }

        return obtenerDatosMuestraDesdeMatriz($filasMatriz, $codigoLab, $capturaTecnicaMatriz);
    }

    /**
     * Vista de trabajo por Lote (Hoja RT-FM-13): muestra todas las N muestras de la hoja
     * y sus réplicas CR en la misma secuencia que la matriz, permitiendo confirmar el
     * plan de roturas en lote y precargando Edad, Temperatura y Área desde la matriz.
     */
    public function detalleLote(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        $this->verificarPermiso($respuesta, 'ver');

        $idHoja = (int)($_GET['id_hoja'] ?? 0);
        $idDetalleFiltro = (int)($_GET['id_detalle'] ?? 0);
        $muestraIdParam = (int)($_GET['muestra_id'] ?? 0);

        $db = Conexion::obtenerInstancia();
        if ($idHoja <= 0 && $muestraIdParam > 0) {
            $stmtM = $db->prepare("SELECT id_hoja FROM recepcion_muestras WHERE id = :id");
            $stmtM->execute(['id' => $muestraIdParam]);
            $idHoja = (int)$stmtM->fetchColumn();
        }

        if ($idHoja <= 0) {
            $_SESSION['error'] = 'Identificador de lote (Hoja RT-FM-13) no válido.';
            $respuesta->redirigir('/Cycsa/publico/laboratorio?tab=bandeja');
            return;
        }

        $stmtHoja = $db->prepare("SELECT * FROM hojas_solicitud WHERE id = :id");
        $stmtHoja->execute(['id' => $idHoja]);
        $hoja = $stmtHoja->fetch(PDO::FETCH_ASSOC) ?: [];

        $idOs = (int)($hoja['id_os'] ?? 0);
        $idDetalle = (int)($hoja['id_detalle_cotizacion'] ?? 0);

        if ($idOs <= 0) {
            $stmtRmDet = $db->prepare("SELECT id_os FROM recepcion_muestras WHERE id_hoja = :id_hoja ORDER BY id ASC LIMIT 1");
            $stmtRmDet->execute(['id_hoja' => $idHoja]);
            $idOs = (int)$stmtRmDet->fetchColumn();
        }

        $detalleCotizacion = [];
        $filasMatriz = [];
        $capturaTecnicaMatriz = [];
        $detallesHojaIds = [];
        if ($idDetalle > 0) {
            $detallesHojaIds[$idDetalle] = true;
        }
        try {
            $stmtHsdMulti = $db->prepare("
                SELECT id_detalle_cotizacion
                FROM hojas_solicitud_detalles
                WHERE id_hoja_solicitud = :hid
                  AND id_detalle_cotizacion IS NOT NULL AND id_detalle_cotizacion > 0
                GROUP BY id_detalle_cotizacion
                ORDER BY MIN(orden) ASC, MIN(id) ASC
            ");
            $stmtHsdMulti->execute(['hid' => $idHoja]);
            foreach ($stmtHsdMulti->fetchAll(PDO::FETCH_COLUMN) as $didMulti) {
                if ((int)$didMulti > 0) $detallesHojaIds[(int)$didMulti] = true;
            }
        } catch (\Throwable $e) {
        }
        if (empty($detallesHojaIds) && $idOs > 0) {
            try {
                $stmtOsDets = $db->prepare("SELECT cd.id FROM cotizacion_detalles cd JOIN ordenes_servicio os ON os.id_cotizacion = cd.id_cotizacion WHERE os.id = :id_os ORDER BY cd.id ASC");
                $stmtOsDets->execute(['id_os' => $idOs]);
                foreach ($stmtOsDets->fetchAll(PDO::FETCH_COLUMN) as $didOs) {
                    if ((int)$didOs > 0) $detallesHojaIds[(int)$didOs] = true;
                }
            } catch (\Throwable $e) {
            }
        }

        foreach (array_keys($detallesHojaIds) as $didLote) {
            $stmtDet = $db->prepare("
                SELECT cd.*, p.nombre_comercial, p.norma_astm, p.codigo_servicio
                FROM cotizacion_detalles cd
                LEFT JOIN productos p ON cd.id_producto = p.id
                WHERE cd.id = :id
            ");
            $stmtDet->execute(['id' => (int)$didLote]);
            $detRow = $stmtDet->fetch(PDO::FETCH_ASSOC) ?: [];
            if (!empty($detRow)) {
                $actualEsCompactacion = !empty($detalleCotizacion)
                    && function_exists('esProductoCompactacionCampo')
                    && esProductoCompactacionCampo($detalleCotizacion);
                $nuevoEsCompactacion = function_exists('esProductoCompactacionCampo')
                    && esProductoCompactacionCampo($detRow);
                if (empty($detalleCotizacion) || ($actualEsCompactacion && !$nuevoEsCompactacion)) {
                    $detalleCotizacion = $detRow;
                    $idDetalle = (int)$didLote;
                }
            }
            $jsonMatLote = function_exists('obtenerResultadosJsonMatriz')
                ? obtenerResultadosJsonMatriz($db, (int)$didLote, $idHoja, isset($detRow['resultados_json']) ? (string)$detRow['resultados_json'] : null)
                : ($detRow['resultados_json'] ?? null);
            if (!empty($jsonMatLote)) {
                $resDecoded = json_decode((string)$jsonMatLote, true);
                if (is_array($resDecoded)) {
                    if (!empty($resDecoded['filas']) && is_array($resDecoded['filas'])) {
                        $filasMatriz = array_merge($filasMatriz, $resDecoded['filas']);
                    }
                    if (!empty($resDecoded['captura_tecnica']) && is_array($resDecoded['captura_tecnica'])) {
                        $capturaTecnicaMatriz = array_merge($capturaTecnicaMatriz, $resDecoded['captura_tecnica']);
                    }
                }
            }
        }

        // 3. En GET: lectura limpia sin escrituras a BD (filtra por producto si viene id_detalle > 0)
        $paramsLote = ['id_hoja' => $idHoja];
        if ($idDetalleFiltro > 0) {
            $stmtLote = $db->prepare("
                SELECT vm.* FROM v_lab_muestras vm
                JOIN recepcion_muestras rm ON rm.id = vm.muestra_id
                WHERE vm.id_hoja = :id_hoja
                  AND (rm.id_detalle_cotizacion = :id_det
                       OR (rm.id_detalle_cotizacion IS NULL AND EXISTS (
                           SELECT 1 FROM hojas_solicitud_detalles hsd
                           WHERE hsd.id_hoja_solicitud = vm.id_hoja
                             AND (
                                 UPPER(TRIM(hsd.codigo_muestra)) COLLATE utf8mb4_unicode_ci = UPPER(TRIM(rm.codigo_campo)) COLLATE utf8mb4_unicode_ci
                                 OR UPPER(TRIM(hsd.codigo_muestra)) COLLATE utf8mb4_unicode_ci = UPPER(TRIM(rm.codigo_muestra)) COLLATE utf8mb4_unicode_ci
                             )
                             AND hsd.id_detalle_cotizacion = :id_det2
                       )))
                ORDER BY vm.orden_en_lote ASC, vm.muestra_id ASC
            ");
            $paramsLote = ['id_hoja' => $idHoja, 'id_det' => $idDetalleFiltro, 'id_det2' => $idDetalleFiltro];
            $stmtLote->execute($paramsLote);
            $muestrasBase = $stmtLote->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $stmtLote = $db->prepare("
                SELECT * FROM v_lab_muestras
                WHERE id_hoja = :id_hoja
                ORDER BY orden_en_lote ASC, muestra_id ASC
            ");
            $stmtLote->execute($paramsLote);
            $muestrasBase = $stmtLote->fetchAll(PDO::FETCH_ASSOC);
        }

        if (empty($muestrasBase) && !empty($hoja)) {
            $etapaHojaActual = (string)($hoja['etapa_flujo'] ?? 'recepcion_borrador');
            $recCompActual = !empty($hoja['recepcion_completa']) || in_array($etapaHojaActual, ['recepcion_completa', 'en_ejecucion', 'tecnico_completo', 'matriz_en_revision', 'informe'], true);
            if ($recCompActual && $idOs > 0) {
                $opModSync = new OperacionModelo();
                $opModSync->ingresarMuestrasHojaALaboratorio($idOs, $idHoja);
                $stmtLote->execute($paramsLote);
                $muestrasBase = $stmtLote->fetchAll(PDO::FETCH_ASSOC);
            }
        }

        if (empty($muestrasBase)) {
            $etapaHojaActual = (string)($hoja['etapa_flujo'] ?? 'recepcion_borrador');
            $recCompActual = !empty($hoja['recepcion_completa']) || in_array($etapaHojaActual, ['recepcion_completa', 'en_ejecucion', 'tecnico_completo', 'matriz_en_revision', 'informe'], true);
            if (!$recCompActual && $idOs > 0) {
                $_SESSION['error'] = 'La recepción de la hoja aún está en borrador. Complete los datos de recepción y marque "Recepción Completa" para habilitar el lote en Laboratorio.';
                $respuesta->redirigir('/Cycsa/publico/ordenes-servicio?id_os=' . $idOs . '&id_hoja=' . $idHoja);
                return;
            }
            if ($idDetalle > 0) {
                $respuesta->redirigir('/Cycsa/publico/operaciones/captura-matriz?id_detalle=' . $idDetalle);
                return;
            }
            $_SESSION['error'] = 'No se encontraron muestras recepcionadas en laboratorio para este lote.';
            $respuesta->redirigir('/Cycsa/publico/laboratorio?tab=bandeja');
            return;
        }

        $roturasModelo = new RoturasModelo();
        $totalMuestrasHojaCompleta = count($muestrasBase);

        // Filtrado por lote próximo individual (fecha_ensayo / edad_dias / lote_parte) cuando aplica
        $resLoteFiltroLab = LotesProximosEnsayoServicio::resolverLoteActivoDeHoja($db, $idHoja, [
            'id_detalle' => $idDetalleFiltro > 0 ? $idDetalleFiltro : 0,
            'fecha_ensayo' => $_GET['fecha_ensayo'] ?? null,
            'edad_dias' => $_GET['edad_dias'] ?? null,
            'lote_parte' => $_GET['lote_parte'] ?? null,
            'todos' => !empty($_GET['todos']),
            'incluir_ensayados' => true,
        ]);
        $lotesProximosHojaLab = $resLoteFiltroLab['lotes_hoja'] ?? [];
        $loteProximoActivoLab = $resLoteFiltroLab['lote_activo'] ?? null;
        $codigosLoteLabSet = $resLoteFiltroLab['codigos_lote_set'] ?? [];
        if (!empty($resLoteFiltroLab['filtro_activo']) && !empty($codigosLoteLabSet)) {
            $muestrasFiltradasLote = array_values(array_filter(
                $muestrasBase,
                static function (array $mRow) use ($codigosLoteLabSet): bool {
                    $cLab = (string)($mRow['codigo_lab'] ?? ($mRow['codigo_muestra'] ?? ''));
                    $cCam = (string)($mRow['codigo_campo'] ?? '');
                    return LotesProximosEnsayoServicio::coincideCodigoConLote($cLab, $codigosLoteLabSet)
                        || ($cCam !== '' && LotesProximosEnsayoServicio::coincideCodigoConLote($cCam, $codigosLoteLabSet));
                }
            ));
            if (!empty($muestrasFiltradasLote)) {
                $muestrasBase = $muestrasFiltradasLote;
            }
        }

        $muestrasDetalladas = [];

        foreach ($muestrasBase as $mRow) {
            $mId = (int)$mRow['muestra_id'];
            $detAnon = $roturasModelo->obtenerDetalleMuestraAnonima($mId);
            $datosMat = obtenerDatosMuestraDesdeMatriz($filasMatriz, (string)$mRow['codigo_lab'], $capturaTecnicaMatriz);

            $muestrasDetalladas[] = [
                'muestra' => $detAnon['muestra'] ?? $mRow,
                'especimenes' => $detAnon['especimenes'] ?? [],
                'plan' => $detAnon['plan'] ?? null,
                'edades' => $detAnon['edades'] ?? [],
                'informes' => $detAnon['informes'] ?? [],
                'puede_consolidar' => $detAnon['puede_consolidar'] ?? false,
                'datos_matriz' => $datosMat
            ];
        }

        // Obtener la lista unificada de todos los informes técnicos emitidos para este lote
        $stmtInfLote = $db->prepare("
            SELECT ir.*, u.nombre AS aprobado_por_nombre, rm.codigo_muestra AS codigo_lab
            FROM informes_rotura ir
            JOIN recepcion_muestras rm ON ir.muestra_id = rm.id
            LEFT JOIN usuarios u ON ir.aprobado_por = u.id
            WHERE rm.id_hoja = :id_hoja
            ORDER BY ir.id DESC
        ");
        $stmtInfLote->execute(['id_hoja' => $idHoja]);
        $informesLote = $stmtInfLote->fetchAll(PDO::FETCH_ASSOC);

        // Mapa rápido muestra_id => codigo_muestra para enriquecer informes de selección múltiple
        $mapaCodigosPorMuestraId = [];
        foreach ($muestrasBase as $mbRow) {
            $mapaCodigosPorMuestraId[(int)$mbRow['muestra_id']] = (string)($mbRow['codigo_lab'] ?? '');
        }
        foreach ($informesLote as &$infItem) {
            $selIds = [];
            if (!empty($infItem['muestras_ids_json'])) {
                $decSel = json_decode((string)$infItem['muestras_ids_json'], true);
                if (is_array($decSel)) {
                    $selIds = array_values(array_unique(array_filter(array_map('intval', $decSel), static fn($v) => $v > 0)));
                }
            }
            $infItem['es_seleccion_personalizada'] = !empty($selIds);
            $infItem['muestras_seleccionadas_ids'] = $selIds;
            $codsSel = [];
            foreach ($selIds as $sid) {
                if (!empty($mapaCodigosPorMuestraId[$sid])) {
                    $codsSel[] = $mapaCodigosPorMuestraId[$sid];
                }
            }
            if (!empty($selIds) && count($codsSel) < count($selIds)) {
                $phSel = implode(',', array_fill(0, count($selIds), '?'));
                $stmtCodsSel = $db->prepare("SELECT codigo_muestra FROM recepcion_muestras WHERE id IN ({$phSel}) ORDER BY orden_en_lote ASC, id ASC");
                $stmtCodsSel->execute($selIds);
                $codsSel = $stmtCodsSel->fetchAll(PDO::FETCH_COLUMN) ?: $codsSel;
            }
            $infItem['muestras_seleccionadas_codigos'] = $codsSel;
            $infItem['modo_secuencia'] = !empty($codsSel)
                ? RoturasModelo::clasificarSecuenciaCodigosMuestra($codsSel)
                : 'unica';
        }
        unset($infItem);

        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        $rolUsuario = (int)($_SESSION['usuario_rol'] ?? 0);
        $puedeReidentificar = in_array($rolUsuario, [1, 2, 3], true);
        $numRegTexto = !empty($hoja['numero_registro']) ? $hoja['numero_registro'] : ('#' . $idHoja);
        $idDetLoteGate = (int)($detalleCotizacion['id'] ?? ($hoja['id_detalle_cotizacion'] ?? 0));
        $aprobacionOperacionesLote = function_exists('verificarAprobacionCompletaParaInformes')
            ? verificarAprobacionCompletaParaInformes($db, $idHoja, $idDetLoteGate)
            : ['aprobado' => true, 'recepcion_aprobada' => true, 'captura_aprobada' => true, 'motivo_bloqueo' => ''];

        // Calcular versión activa del lote para reflejar versionado MX-XXXX-26-X cuando hubo devolución o reemisión
        $versionLoteActiva = 1;
        if (!empty($resDecoded) && is_array($resDecoded) && !empty($resDecoded['version_actual'])) {
            $versionLoteActiva = max($versionLoteActiva, (int)$resDecoded['version_actual']);
        }
        foreach ($informesLote as $infVerRow) {
            if (!empty($infVerRow['version']) && ($infVerRow['estado'] ?? '') !== 'anulado') {
                $versionLoteActiva = max($versionLoteActiva, (int)$infVerRow['version']);
            }
        }

        // Informes devueltos por Operaciones para esta hoja y mapa de muestras que requieren re-ensayo obligatorio
        $devolucionesActivasLote = $roturasModelo->obtenerInformesDevueltosParaLaboratorio($idHoja);
        $muestrasDevueltasMapa = [];
        foreach ($devolucionesActivasLote as $devInf) {
            if (empty($devInf['requiere_reensayo'])) {
                continue;
            }
            foreach (($devInf['muestra_ids_devueltas'] ?? []) as $midDev) {
                if (!isset($muestrasDevueltasMapa[(int)$midDev])) {
                    $muestrasDevueltasMapa[(int)$midDev] = [
                        'informe_id' => (int)$devInf['id'],
                        'numero' => (string)$devInf['numero'],
                        'motivo' => (string)($devInf['motivo_devolucion'] ?? ''),
                        'fecha' => (string)($devInf['fecha_revision'] ?? ''),
                        'revisor' => (string)($devInf['revisado_nombre'] ?? 'Operaciones'),
                    ];
                }
            }
        }

        // Agrupar probetas pendientes por fecha programada para permitir ensayar juntas las de la misma fecha y sacar RT-FM-60
        $fechasProgramadasLote = [];
        foreach ($muestrasDetalladas as $mdIt) {
            $espIt0 = $mdIt['especimenes'][0] ?? null;
            if (!$espIt0 || ($espIt0['estado'] ?? '') === 'ensayado' || ($espIt0['estado'] ?? '') === 'anulado') {
                continue;
            }
            $dmIt = $mdIt['datos_matriz'] ?? [];
            $fProgKey = trim((string)($dmIt['fecha_rotura_programada'] ?? ($espIt0['fecha_programada'] ?? '')));
            if ($fProgKey !== '' && strlen($fProgKey) >= 10) {
                $fProgKey = substr($fProgKey, 0, 10);
                if (!isset($fechasProgramadasLote[$fProgKey])) {
                    $fechasProgramadasLote[$fProgKey] = [
                        'fecha' => $fProgKey,
                        'cantidad' => 0,
                        'codigos' => [],
                    ];
                }
                $fechasProgramadasLote[$fProgKey]['cantidad']++;
                $fechasProgramadasLote[$fProgKey]['codigos'][] = (string)($espIt0['codigo_lab'] ?? ($mdIt['muestra']['codigo_lab'] ?? ''));
            }
        }
        ksort($fechasProgramadasLote);

        $hojasCampoTecnico = $this->resolverResumenHojasCampoLab($db, (string)($hoja['nombre_persona_toma_muestra'] ?? ''));
        $loteKeyHc = (string)($loteProximoActivoLab['lote_key'] ?? trim((string)($_GET['lote_key'] ?? '')));
        $fechaLoteHc = (string)($loteProximoActivoLab['fecha_ensayo'] ?? trim((string)($_GET['fecha_lote'] ?? '')));
        $idDetHc = $idDetalleFiltro > 0 ? $idDetalleFiltro : (int)$idDetalle;
        $claveLoteHc = \Cycsa\Modulos\HojasCampo\Modelos\HojasCampoModelo::construirClaveLoteLaboratorio($idHoja, $idDetHc, $fechaLoteHc, $loteKeyHc);
        $hojaCampoUsadaLote = \Cycsa\Modulos\HojasCampo\Modelos\HojasCampoModelo::obtenerHojaUsadaEnLote($db, $claveLoteHc);
        $especimenesIdsVistaLote = [];
        foreach ($muestrasDetalladas as $mdHc) {
            foreach (($mdHc['especimenes'] ?? []) as $espHc) {
                if (!empty($espHc['id']) && ($espHc['estado'] ?? '') !== 'anulado') {
                    $especimenesIdsVistaLote[] = (int)$espHc['id'];
                }
            }
        }
        $especimenesIdsVistaLote = array_values(array_unique($especimenesIdsVistaLote));

        $this->renderizar('operaciones/vistas/laboratorio_lote', [
            'titulo' => 'Lote de Laboratorio - Hoja Reg. ' . $numRegTexto,
            'id_hoja' => $idHoja,
            'idDetalleFiltro' => $idDetalleFiltro,
            'hoja' => $hoja,
            'detalleCotizacion' => $detalleCotizacion,
            'muestrasLote' => $muestrasDetalladas,
            'totalMuestrasHojaCompleta' => $totalMuestrasHojaCompleta,
            'loteProximoActivo' => $loteProximoActivoLab,
            'lotesProximosHoja' => $lotesProximosHojaLab,
            'informesLote' => $informesLote,
            'devolucionesActivasLote' => $devolucionesActivasLote,
            'muestrasDevueltasMapa' => $muestrasDevueltasMapa,
            'fechasProgramadasLote' => array_values($fechasProgramadasLote),
            'hojasCampoTecnico' => $hojasCampoTecnico,
            'hojaCampoUsadaLote' => $hojaCampoUsadaLote,
            'loteKeyHc' => $loteKeyHc,
            'fechaLoteHc' => $fechaLoteHc,
            'idDetHc' => $idDetHc,
            'especimenesIdsVistaLote' => $especimenesIdsVistaLote,
            'abrirBatchAuto' => !empty($_GET['abrir_batch']),
            'versionLoteActiva' => $versionLoteActiva,
            'aprobacionOperaciones' => $aprobacionOperacionesLote,
            'rolUsuario' => $rolUsuario,
            'puedeReidentificar' => $puedeReidentificar,
            'exito' => $_SESSION['exito'] ?? null,
            'error' => $_SESSION['error'] ?? null
        ]);
        unset($_SESSION['exito'], $_SESSION['error']);
    }

    /**
     * Guarda / confirma el Plan de Roturas (días de rompimiento) en lote para todas las
     * muestras asociadas a una Hoja RT-FM-13 (`id_hoja`).
     */
    public function guardarPlanRoturaLote(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        $this->verificarPermiso($respuesta, 'crear_editar');

        if (!$peticion->esPost()) {
            $respuesta->redirigir('/Cycsa/publico/laboratorio?tab=bandeja');
            return;
        }

        $datos = $peticion->obtenerDatos();
        $esAjax = $peticion->esAjax();
        $idHoja = (int)($datos['id_hoja'] ?? 0);
        $redirectUrl = $idHoja > 0
            ? '/Cycsa/publico/laboratorio/detalle-lote?id_hoja=' . $idHoja
            : '/Cycsa/publico/laboratorio?tab=bandeja';

        if (!$this->verificarTokenCsrf($peticion, $respuesta, $datos, $redirectUrl)) {
            return;
        }

        $usuarioId = $this->obtenerUsuarioIdAutenticado($peticion, $respuesta);
        if ($usuarioId === null) {
            return;
        }

        if ($idHoja <= 0) {
            if ($esAjax) {
                $respuesta->enviarJson(['status' => 'error', 'message' => 'Identificador de lote (id_hoja) inválido.'], 422);
                return;
            }
            $_SESSION['error'] = 'Identificador de lote inválido.';
            $respuesta->redirigir('/Cycsa/publico/laboratorio?tab=bandeja');
            return;
        }

        $plantillaVersionId = !empty($datos['plantilla_version_id']) ? (int)$datos['plantilla_version_id'] : null;
        $edadesArr = $datos['edad_dias'] ?? [];
        $cantArr = $datos['cantidad'] ?? [];
        $edadesConfig = [];

        if (is_array($edadesArr)) {
            for ($i = 0; $i < count($edadesArr); $i++) {
                $d = (int)($edadesArr[$i] ?? 0);
                $c = (int)($cantArr[$i] ?? 1);
                if ($d > 0 && $c > 0) {
                    $edadesConfig[] = ['edad_dias' => $d, 'cantidad' => $c];
                }
            }
        }

        if (empty($edadesConfig)) {
            if ($esAjax) {
                $respuesta->enviarJson(['status' => 'error', 'message' => 'Debe especificar al menos una edad de rompimiento válida para el lote.'], 422);
                return;
            }
            $_SESSION['error'] = 'Debe especificar al menos una edad de rompimiento válida para el lote.';
            $respuesta->redirigir($redirectUrl);
            return;
        }

        $db = Conexion::obtenerInstancia();
        $stmtMuestras = $db->prepare("
            SELECT id FROM recepcion_muestras
            WHERE id_hoja = :id_hoja
            ORDER BY orden_en_lote ASC, id ASC
        ");
        $stmtMuestras->execute(['id_hoja' => $idHoja]);
        $muestraIds = $stmtMuestras->fetchAll(PDO::FETCH_COLUMN);

        if (empty($muestraIds)) {
            if ($esAjax) {
                $respuesta->enviarJson(['status' => 'error', 'message' => 'No se encontraron muestras en el lote para aplicar el plan.'], 404);
                return;
            }
            $_SESSION['error'] = 'No se encontraron muestras en el lote para aplicar el plan.';
            $respuesta->redirigir($redirectUrl);
            return;
        }

        $roturasModelo = new RoturasModelo();
        $actualizadas = 0;
        $omitidas = 0;
        $ultimoError = '';

        foreach ($muestraIds as $mId) {
            $res = $roturasModelo->guardarPlanRotura((int)$mId, $plantillaVersionId, $edadesConfig, $usuarioId);
            if (!empty($res['exito'])) {
                $actualizadas++;
            } else {
                $omitidas++;
                $ultimoError = $res['mensaje'] ?? '';
            }
        }

        $mensajeFinal = "Plan de roturas aplicado al lote exitosamente ({$actualizadas} muestra(s) programada(s)" . ($omitidas > 0 ? ", {$omitidas} omitida(s) con roturas previas" : "") . ").";

        if ($esAjax) {
            $respuesta->enviarJson([
                'status' => $actualizadas > 0 ? 'success' : 'error',
                'message' => $actualizadas > 0 ? $mensajeFinal : ($ultimoError ?: 'No se pudo actualizar ninguna muestra del lote.'),
                'actualizadas' => $actualizadas,
                'omitidas' => $omitidas
            ]);
            return;
        }

        if ($actualizadas > 0) {
            $_SESSION['exito'] = $mensajeFinal;
        } else {
            $_SESSION['error'] = $ultimoError ?: 'No se pudo actualizar el plan de roturas del lote.';
        }
        $respuesta->redirigir($redirectUrl);
    }

    /**
     * Visualiza e imprime el Informe Oficial de Ensayo (RT-FM-22) para Laboratorio (ISO/IEC 17025).
     * Permite acceder por ID de informe de rotura (?id=X), por ID de Hoja de Solicitud (?id_hoja=X)
     * o por ID de partida (?id_detalle=X) sin requerir validación comercial de pagos.
     */
    public function verInforme(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        $this->verificarPermiso($respuesta, 'ver');

        $db = Conexion::obtenerInstancia();
        $informeId = (int)($_GET['id'] ?? 0);
        $idHoja = (int)($_GET['id_hoja'] ?? 0);
        $idDetalle = (int)($_GET['id_detalle'] ?? 0);
        $muestraId = (int)($_GET['muestra_id'] ?? 0);
        $especimenIdFiltro = (int)($_GET['especimen_id'] ?? 0);
        $roturaIdFiltro = (int)($_GET['rotura_id'] ?? 0);
        $sinLogo = !empty($_GET['sin_logo']);

        // Soporte de selección personalizada de muestras por query (?muestra_ids=1,3,5 o ?muestras[]=1)
        $muestraIdsSeleccion = [];
        $rawMuestraIdsGet = $_GET['muestra_ids'] ?? ($_GET['muestras'] ?? null);
        if (is_string($rawMuestraIdsGet) && trim($rawMuestraIdsGet) !== '') {
            $partesIds = preg_split('/[\s,;]+/', trim($rawMuestraIdsGet), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $muestraIdsSeleccion = array_values(array_unique(array_filter(array_map('intval', $partesIds), static fn($v) => $v > 0)));
        } elseif (is_array($rawMuestraIdsGet)) {
            $muestraIdsSeleccion = array_values(array_unique(array_filter(array_map('intval', $rawMuestraIdsGet), static fn($v) => $v > 0)));
        }

        $informeData = null;
        $codigoMuestraInf = '';
        $idOsInf = 0;
        if ($informeId > 0) {
            $stmtInf = $db->prepare("
                SELECT ir.*, rm.id_hoja, rm.id_os, rm.codigo_muestra, rm.codigo_campo, hs.id_detalle_cotizacion,
                       COALESCE(NULLIF(ir.revisado_nombre, ''), ur.nombre) AS revisado_por_nombre,
                       COALESCE(NULLIF(ir.aprobado_nombre, ''), ua.nombre) AS aprobado_por_nombre
                FROM informes_rotura ir
                LEFT JOIN recepcion_muestras rm ON ir.muestra_id = rm.id
                LEFT JOIN hojas_solicitud hs ON rm.id_hoja = hs.id
                LEFT JOIN usuarios ur ON ir.revisado_por = ur.id
                LEFT JOIN usuarios ua ON ir.aprobado_por = ua.id
                WHERE ir.id = :id
            ");
            $stmtInf->execute(['id' => $informeId]);
            $informeData = $stmtInf->fetch(PDO::FETCH_ASSOC);

            if ($informeData) {
                if ($muestraId <= 0 && !empty($informeData['muestra_id'])) {
                    $muestraId = (int)$informeData['muestra_id'];
                }
                if ($idHoja <= 0 && !empty($informeData['id_hoja'])) {
                    $idHoja = (int)$informeData['id_hoja'];
                }
                if ($idDetalle <= 0 && !empty($informeData['id_detalle_cotizacion'])) {
                    $idDetalle = (int)$informeData['id_detalle_cotizacion'];
                }
                $codigoMuestraInf = trim((string)($informeData['codigo_muestra'] ?? ''));
                $idOsInf = (int)($informeData['id_os'] ?? 0);
                if (empty($muestraIdsSeleccion) && !empty($informeData['muestras_ids_json'])) {
                    $decSelInf = json_decode((string)$informeData['muestras_ids_json'], true);
                    if (is_array($decSelInf)) {
                        $muestraIdsSeleccion = array_values(array_unique(array_filter(array_map('intval', $decSelInf), static fn($v) => $v > 0)));
                    }
                }
            }
        }

        if ($muestraId <= 0 && !empty($muestraIdsSeleccion)) {
            $muestraId = (int)$muestraIdsSeleccion[0];
        }

        if ($muestraId <= 0 && ($especimenIdFiltro > 0 || $roturaIdFiltro > 0)) {
            if ($roturaIdFiltro > 0) {
                $stmtRMF = $db->prepare("SELECT esp.muestra_id FROM roturas rot JOIN especimenes esp ON rot.especimen_id = esp.id WHERE rot.id = :rid LIMIT 1");
                $stmtRMF->execute(['rid' => $roturaIdFiltro]);
                $muestraId = (int)$stmtRMF->fetchColumn();
            } elseif ($especimenIdFiltro > 0) {
                $stmtRMF = $db->prepare("SELECT muestra_id FROM especimenes WHERE id = :eid LIMIT 1");
                $stmtRMF->execute(['eid' => $especimenIdFiltro]);
                $muestraId = (int)$stmtRMF->fetchColumn();
            }
        }

        if (($idHoja <= 0 || $codigoMuestraInf === '' || $idOsInf <= 0) && $muestraId > 0) {
            $stmtM = $db->prepare("
                SELECT rm.id_hoja, rm.id_os, rm.codigo_muestra, hs.id_detalle_cotizacion
                FROM recepcion_muestras rm
                LEFT JOIN hojas_solicitud hs ON rm.id_hoja = hs.id
                WHERE rm.id = :id
            ");
            $stmtM->execute(['id' => $muestraId]);
            $mRow = $stmtM->fetch(PDO::FETCH_ASSOC);
            if ($mRow) {
                if ($idHoja <= 0) {
                    $idHoja = (int)($mRow['id_hoja'] ?? 0);
                }
                if ($idOsInf <= 0) {
                    $idOsInf = (int)($mRow['id_os'] ?? 0);
                }
                if ($codigoMuestraInf === '') {
                    $codigoMuestraInf = trim((string)($mRow['codigo_muestra'] ?? ''));
                }
                if ($idDetalle <= 0) {
                    $idDetalle = (int)($mRow['id_detalle_cotizacion'] ?? 0);
                }
            }
        }

        if ($idHoja > 0 && $idDetalle <= 0) {
            $stmtH = $db->prepare("SELECT id_detalle_cotizacion, id_os FROM hojas_solicitud WHERE id = :id");
            $stmtH->execute(['id' => $idHoja]);
            $hRow = $stmtH->fetch(PDO::FETCH_ASSOC);
            if ($hRow) {
                $idDetalle = (int)($hRow['id_detalle_cotizacion'] ?? 0);
                if ($idOsInf <= 0) {
                    $idOsInf = (int)($hRow['id_os'] ?? 0);
                }
            }
        }

        // Soporte hojas RT-FM-13 multi-producto (hojas_solicitud.id_detalle_cotizacion = NULL):
        // resolver id_detalle_cotizacion desde hojas_solicitud_detalles por código de muestra o primer ensayo de lab físico.
        if ($idDetalle <= 0 && $idHoja > 0) {
            try {
                if ($codigoMuestraInf !== '') {
                    $codBaseInf = preg_replace('/-\d+$/', '', $codigoMuestraInf);
                    $codSinCrInf = preg_replace('/-CR$/i', '', $codBaseInf);
                    $stmtHsdInf = $db->prepare("
                        SELECT id_detalle_cotizacion
                        FROM hojas_solicitud_detalles
                        WHERE id_hoja_solicitud = :hid
                          AND (codigo_muestra = :cod OR codigo_muestra = :cod_base OR codigo_muestra = :cod_sincr)
                          AND id_detalle_cotizacion IS NOT NULL AND id_detalle_cotizacion > 0
                        ORDER BY orden ASC, id ASC LIMIT 1
                    ");
                    $stmtHsdInf->execute([
                        'hid' => $idHoja,
                        'cod' => $codigoMuestraInf,
                        'cod_base' => $codBaseInf,
                        'cod_sincr' => $codSinCrInf,
                    ]);
                    $idDetalle = (int)$stmtHsdInf->fetchColumn();
                }

                if ($idDetalle <= 0) {
                    $stmtHsdAll = $db->prepare("
                        SELECT cd.id, cd.descripcion_ensayo, cd.codigo_servicio, cd.norma_astm,
                               p.nombre_comercial, p.codigo_servicio AS prod_codigo_servicio, p.norma_astm AS prod_norma_astm
                        FROM hojas_solicitud_detalles hsd
                        JOIN cotizacion_detalles cd ON cd.id = hsd.id_detalle_cotizacion
                        LEFT JOIN productos p ON p.id = cd.id_producto
                        WHERE hsd.id_hoja_solicitud = :hid
                          AND hsd.id_detalle_cotizacion IS NOT NULL AND hsd.id_detalle_cotizacion > 0
                        GROUP BY cd.id
                        ORDER BY MIN(hsd.orden) ASC, MIN(hsd.id) ASC
                    ");
                    $stmtHsdAll->execute(['hid' => $idHoja]);
                    $candRows = $stmtHsdAll->fetchAll(PDO::FETCH_ASSOC);
                    foreach ($candRows as $cand) {
                        $esCompCand = function_exists('esProductoCompactacionCampo') && esProductoCompactacionCampo($cand);
                        if ($idDetalle <= 0) {
                            $idDetalle = (int)$cand['id'];
                        }
                        if (!$esCompCand) {
                            $idDetalle = (int)$cand['id'];
                            break;
                        }
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        if ($idDetalle <= 0 && $muestraId > 0) {
            try {
                $stmtEeInf = $db->prepare("
                    SELECT ee.id_detalle_cotizacion
                    FROM ensayo_edades ee
                    JOIN lotes_muestras lm ON lm.id = ee.id_lote
                    WHERE lm.id_recepcion = :mid AND ee.id_detalle_cotizacion IS NOT NULL AND ee.id_detalle_cotizacion > 0
                    ORDER BY ee.id ASC LIMIT 1
                ");
                $stmtEeInf->execute(['mid' => $muestraId]);
                $idDetalle = (int)$stmtEeInf->fetchColumn();
            } catch (\Throwable $e) {
            }
        }

        if ($idDetalle <= 0 && $idOsInf > 0) {
            try {
                $stmtOsDetInf = $db->prepare("
                    SELECT cd.id, cd.descripcion_ensayo, cd.codigo_servicio, cd.norma_astm,
                           p.nombre_comercial, p.codigo_servicio AS prod_codigo_servicio, p.norma_astm AS prod_norma_astm
                    FROM cotizacion_detalles cd
                    JOIN ordenes_servicio os ON os.id_cotizacion = cd.id_cotizacion
                    LEFT JOIN productos p ON p.id = cd.id_producto
                    WHERE os.id = :id_os
                    ORDER BY cd.id ASC
                ");
                $stmtOsDetInf->execute(['id_os' => $idOsInf]);
                $candOsRows = $stmtOsDetInf->fetchAll(PDO::FETCH_ASSOC);
                foreach ($candOsRows as $candOs) {
                    $esCompOs = function_exists('esProductoCompactacionCampo') && esProductoCompactacionCampo($candOs);
                    if ($idDetalle <= 0) {
                        $idDetalle = (int)$candOs['id'];
                    }
                    if (!$esCompOs) {
                        $idDetalle = (int)$candOs['id'];
                        break;
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        if ($idDetalle <= 0) {
            $_SESSION['error'] = 'No se pudo resolver la partida o ensayo correspondiente al informe solicitado.';
            $respuesta->redirigir('/Cycsa/publico/laboratorio?tab=bandeja');
            return;
        }

        $stmtDet = $db->prepare("
            SELECT cd.id, cd.descripcion_ensayo, cd.codigo_servicio, cd.norma_astm, cd.resultados_json, cd.cantidad, cd.procedimiento, cd.condiciones_muestra,
                   os.id AS id_os, os.codigo_os, os.tecnico_muestreo, os.requiere_muestreo, os.fecha_muestreo, os.hora_muestreo, os.fecha_emision AS os_fecha_emision, os.fecha_registro_campo, os.created_at AS os_created_at,
                   os.forma_pago, COALESCE(os.condicion_comercial, cot.condicion_comercial, 'contado') AS condicion_comercial,
                   cot.id AS id_cotizacion, cot.codigo AS cot_codigo, cot.condicion_pago, cot.nombre_proyecto, cot.direccion_proyecto, cot.atencion_a,
                   COALESCE(cli_inf.id, cli.id) AS id_cliente, 
                   COALESCE(cli_inf.nombre_razon_social, cli.nombre_razon_social) AS cliente_nombre, 
                   COALESCE(cli_inf.nombre_razon_social, cli.nombre_razon_social) AS cliente_informe_nombre,
                   cli_fact.nombre_razon_social AS cliente_factura_nombre,
                   COALESCE(cli_inf.direccion, cli.direccion) AS cliente_direccion, 
                   COALESCE(cli_inf.email, cli.email) AS cliente_email, 
                   COALESCE(cli_inf.telefono, cli.telefono) AS cliente_telefono,
                   p.formato_id, p.nombre_comercial, p.ensayo_servicio, p.tipo_muestra AS prod_tipo_muestra, p.procedimiento_muestreo AS prod_procedimiento, p.norma_astm AS prod_norma_astm, p.estatus AS producto_estatus,
                   fe.nombre AS formato_nombre, fe.archivo_markdown, fe.codigo_formato AS codigo_documento, fe.procedimientos AS formato_procedimiento,
                   hs.procedencia_punto_muestreo, hs.nombre_persona_entrega_muestra, hs.fecha_hora_toma_muestra, hs.fecha_hora_llegada_laboratorio, hs.naturaleza_muestra, hs.observaciones,
                   rm.fecha_recepcion,
                   pm.fecha_ida AS pm_fecha_ida, pm.lugar_muestreo AS pm_lugar_muestreo
            FROM cotizacion_detalles cd
            JOIN ordenes_servicio os ON cd.id_cotizacion = os.id_cotizacion
            JOIN cotizaciones cot ON os.id_cotizacion = cot.id
            JOIN clientes cli ON cot.id_cliente = cli.id
            LEFT JOIN clientes cli_inf ON cli_inf.id = COALESCE(os.id_cliente_informe, cot.id_cliente_informe, cot.id_cliente)
            LEFT JOIN clientes cli_fact ON cli_fact.id = COALESCE(os.id_cliente_factura, cot.id_cliente_factura, cot.id_cliente)
            LEFT JOIN productos p ON cd.id_producto = p.id
            LEFT JOIN formatos_ensayos fe ON p.formato_id = fe.id
            LEFT JOIN hojas_solicitud hs ON hs.id_os = os.id
            LEFT JOIN (SELECT id_os, MIN(fecha_recepcion) AS fecha_recepcion FROM recepcion_muestras GROUP BY id_os) rm ON rm.id_os = os.id
            LEFT JOIN (SELECT id_orden_servicio, MIN(fecha_ida) AS fecha_ida, MIN(lugar_muestreo) AS lugar_muestreo FROM programacion_muestreo GROUP BY id_orden_servicio) pm ON pm.id_orden_servicio = os.id
            WHERE cd.id = :id
            LIMIT 1
        ");
        $stmtDet->execute(['id' => $idDetalle]);
        $detalle = $stmtDet->fetch(PDO::FETCH_ASSOC);

        if (!$detalle) {
            $_SESSION['error'] = 'Partida o ensayo no encontrado.';
            $respuesta->redirigir('/Cycsa/publico/laboratorio?tab=bandeja');
            return;
        }

        $detalle['id'] = (int)$idDetalle;
        $detalle['id_detalle'] = (int)$idDetalle;

        $hoja = null;
        if ($idHoja > 0) {
            $stmtHData = $db->prepare("SELECT * FROM hojas_solicitud WHERE id = :id");
            $stmtHData->execute(['id' => $idHoja]);
            $hoja = $stmtHData->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        if (!$hoja) {
            $hoja = resolverHojaPorDetalle($db, (int)$detalle['id_os'], $idDetalle);
        }

        if ($hoja) {
            $detalle['procedencia_punto_muestreo'] = $hoja['procedencia_punto_muestreo'] ?? ($detalle['procedencia_punto_muestreo'] ?? '');
            $detalle['nombre_persona_entrega_muestra'] = $hoja['nombre_persona_entrega_muestra'] ?? ($detalle['nombre_persona_entrega_muestra'] ?? '');
            $detalle['fecha_hora_toma_muestra'] = $hoja['fecha_hora_toma_muestra'] ?? ($detalle['fecha_hora_toma_muestra'] ?? null);
            $detalle['fecha_hora_llegada_laboratorio'] = $hoja['fecha_hora_llegada_laboratorio'] ?? ($detalle['fecha_hora_llegada_laboratorio'] ?? null);
            $detalle['naturaleza_muestra'] = $hoja['naturaleza_muestra'] ?? ($detalle['naturaleza_muestra'] ?? '');
            $detalle['observaciones'] = $hoja['observaciones'] ?? ($detalle['observaciones'] ?? '');
            $detalle['id_hoja'] = (int)$hoja['id'];
            $detalle['numero_registro'] = $hoja['numero_registro'] ?? '';
            $detalle['hoja_es_acreditado'] = array_key_exists('es_acreditado', $hoja) ? $hoja['es_acreditado'] : null;
            $detalle['hoja_acreditacion_productos_json'] = $hoja['acreditacion_productos_json'] ?? null;
            $idHojaResolv = (int)$hoja['id'];
            if (function_exists('obtenerResultadosJsonMatriz')) {
                $detalle['resultados_json'] = obtenerResultadosJsonMatriz($db, $idDetalle, $idHojaResolv, isset($detalle['resultados_json']) ? (string)$detalle['resultados_json'] : null);
            }
        } else {
            $idHojaResolv = $idHoja;
        }

        $archivoMd = !empty($detalle['archivo_markdown']) ? $detalle['archivo_markdown'] : resolverArchivoMarkdownEnsayo($detalle);
        $detalle['archivo_markdown'] = $archivoMd;
        $schemaInfo = obtenerEsquemaPlantillaEnsayo($archivoMd, isset($detalle['formato_id']) ? (int)$detalle['formato_id'] : null);
        $formatosSchemaJson = json_encode([$archivoMd => $schemaInfo], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

        $columnas = !empty($schemaInfo['columns']) ? $schemaInfo['columns'] : [];
        if (empty($columnas) || count($columnas) <= 6) {
            $descLower = mb_strtolower(($detalle['descripcion_ensayo'] ?? '') . ' ' . $archivoMd, 'UTF-8');
            if (strpos($descLower, 'concreto') !== false || strpos($descLower, 'cilindro') !== false || strpos($descLower, 'compresi') !== false) {
                $columnas = [
                    "Código laboratorio", "Nombre muestra", "Área (in²)", "Reven. (in)", "Reven. (cm)",
                    "Temp. (°C)", "Carga (lb)", "Peso Volumétrico (kg/m³)", "Diseño de concreto (lb/in²)",
                    "R. Compresión (lb/in²)", "R. Compresión (kg/cm²)", "Fecha de Fabricación", "Fecha de Ensayo", "Edad (Días)"
                ];
            } else {
                $columnas = ["Código laboratorio", "Nombre muestra", "Área (in²)", "Carga (lb)", "R. Compresión (lb/in²)", "R. Compresión (kg/cm²)"];
            }
        }

        $prefijoMuestraOS = determinarPrefijoMuestraOS($detalle);
        $muestrasSeteadas = [];
        $sqlFiltroHoja = ($idHojaResolv > 0)
            ? " AND (rm.id_hoja = :id_hoja OR (rm.id_hoja IS NULL AND :id_hoja_fb = (SELECT MIN(hs_sub.id) FROM hojas_solicitud hs_sub WHERE hs_sub.id_os = :id_os_fb)))"
            : "";
        $paramsMuestras = ['id_os' => $detalle['id_os']];
        if ($idHojaResolv > 0) {
            $paramsMuestras['id_hoja'] = $idHojaResolv;
            $paramsMuestras['id_hoja_fb'] = $idHojaResolv;
            $paramsMuestras['id_os_fb'] = $detalle['id_os'];
        }
        $stmtMuestrasLab = $db->prepare("
            SELECT rm.codigo_muestra, rm.codigo_campo, lm.nombre_lote
            FROM recepcion_muestras rm
            LEFT JOIN lotes_muestras lm ON lm.id_recepcion = rm.id
            WHERE rm.id_os = :id_os AND COALESCE(rm.estado, '') != 'Anulada' {$sqlFiltroHoja}
            ORDER BY rm.id ASC
        ");
        $stmtMuestrasLab->execute($paramsMuestras);
        $muestrasLabList = $stmtMuestrasLab->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($muestrasLabList)) {
            foreach ($muestrasLabList as $idx => $ml) {
                $muestrasSeteadas[] = [
                    'codigo_lab' => $ml['codigo_muestra'],
                    'codigo_campo' => $ml['codigo_campo'],
                    'nombre_muestra' => !empty($ml['nombre_lote']) ? $ml['nombre_lote'] : ($detalle['descripcion_ensayo'] . ' - Muestra ' . ($idx + 1))
                ];
            }
        } elseif ($hoja && !empty($hoja['muestras_json'])) {
            $mList = json_decode($hoja['muestras_json'], true) ?: [];
            foreach ($mList as $idx => $md) {
                $codLab = !empty($md['nombre_muestra']) ? trim($md['nombre_muestra']) : sprintf("{$prefijoMuestraOS}-%04d-%02d", $idx + 1, date('y'));
                $muestrasSeteadas[] = [
                    'codigo_lab' => $codLab,
                    'codigo_campo' => $codLab,
                    'nombre_muestra' => !empty($md['descripcion']) ? trim($md['descripcion']) : ($detalle['descripcion_ensayo'] . ' - Muestra ' . ($idx + 1))
                ];
            }
        }

        $metadatosGuardados = [];
        $decResultados = json_decode($detalle['resultados_json'] ?? '', true) ?: [];
        $versionActual = (int)($decResultados['version_actual'] ?? 1);
        $listaVersiones = isset($decResultados['versiones']) && is_array($decResultados['versiones']) ? $decResultados['versiones'] : [];
        if (!empty($decResultados['metadatos']) && is_array($decResultados['metadatos'])) {
            $metadatosGuardados = $decResultados['metadatos'];
        }

        $infoVersionImpresion = [
            'version' => $versionActual,
            'estado' => $decResultados['revision']['estado'] ?? 'pendiente',
            'es_actual' => true,
            'motivo_devolucion' => $decResultados['revision']['motivo_devolucion'] ?? null,
            'usuario_revisor' => $decResultados['revision']['usuario_revisor'] ?? null,
            'fecha' => $decResultados['revision']['fecha_revision'] ?? null
        ];

        $codigoInformePersonalizado = null;
        $tituloInformePersonalizado = null;
        $sha256Informe = null;
        $estadoInforme = null;
        $sustituyeA = null;
        $esDocumentoInterno = false;
        $revisadoPorNombre = '';
        $aprobadoPorNombre = '';
        $observacionesPendientes = '';

        if ($informeData) {
            $codigoInformePersonalizado = $informeData['numero'] ?? null;
            $sha256Informe = $informeData['sha256'] ?? null;
            $estadoInforme = $informeData['estado'] ?? null;
            $sustituyeA = $informeData['sustituye_a'] ?? null;
            $motivoReemision = $informeData['motivo_reemision'] ?? null;
            $versionActual = (int)($informeData['version'] ?? 1);
            $infoVersionImpresion['version'] = $versionActual;
            $infoVersionImpresion['estado'] = $estadoInforme;
            $infoVersionImpresion['motivo_devolucion'] = $informeData['motivo_devolucion'] ?? null;
            $tituloInformePersonalizado = 'INFORME DE ENSAYO';
            $revisadoPorNombre = trim((string)($informeData['revisado_por_nombre'] ?? ($informeData['revisado_nombre'] ?? '')));
            $aprobadoPorNombre = trim((string)($informeData['aprobado_por_nombre'] ?? ($informeData['aprobado_nombre'] ?? '')));
            $observacionesPendientes = trim((string)($informeData['observaciones_pendientes'] ?? ''));
            $esDocumentoInterno = !empty($informeData['es_interno'])
                || (($informeData['tipo'] ?? '') === 'parcial' && ConfigCalculoLabServicio::obtenerBool('informe_parcial_es_interno', false, $db));
        } else {
            if ($idHojaResolv > 0 && empty($muestraIdsSeleccion)) {
                $stmtCheckConsol = $db->prepare("
                    SELECT ir.*,
                           COALESCE(NULLIF(ir.revisado_nombre, ''), ur.nombre) AS revisado_por_nombre,
                           COALESCE(NULLIF(ir.aprobado_nombre, ''), ua.nombre) AS aprobado_por_nombre
                    FROM informes_rotura ir
                    JOIN recepcion_muestras rm ON ir.muestra_id = rm.id
                    LEFT JOIN usuarios ur ON ir.revisado_por = ur.id
                    LEFT JOIN usuarios ua ON ir.aprobado_por = ua.id
                    WHERE rm.id_hoja = :id_hoja AND ir.tipo = 'consolidado' AND ir.estado != 'anulado'
                    ORDER BY ir.id DESC LIMIT 1
                ");
                $stmtCheckConsol->execute(['id_hoja' => $idHojaResolv]);
                $consolFound = $stmtCheckConsol->fetch(PDO::FETCH_ASSOC);
                if ($consolFound) {
                    $codigoInformePersonalizado = $consolFound['numero'];
                    $sha256Informe = $consolFound['sha256'];
                    $estadoInforme = $consolFound['estado'];
                    $sustituyeA = $consolFound['sustituye_a'] ?? null;
                    $tituloInformePersonalizado = 'INFORME DE ENSAYO';
                    $revisadoPorNombre = trim((string)($consolFound['revisado_por_nombre'] ?? ''));
                    $aprobadoPorNombre = trim((string)($consolFound['aprobado_por_nombre'] ?? ''));
                    $observacionesPendientes = trim((string)($consolFound['observaciones_pendientes'] ?? ''));
                }
            } elseif (!empty($muestraIdsSeleccion)) {
                $tituloInformePersonalizado = 'INFORME DE ENSAYO';
            }
        }

        // Fase 2.20 + Selección personalizada de muestras en Laboratorio:
        // Filtrado estricto a las muestras seleccionadas (?muestra_ids= o muestras_ids_json) o espécimen/rotura parcial
        $esParcialOFiltrado = ($informeData && ($informeData['tipo'] ?? '') === 'parcial')
            || !empty($muestraIdsSeleccion)
            || $especimenIdFiltro > 0
            || $roturaIdFiltro > 0;

        if ($esParcialOFiltrado) {
            $roturasFiltradas = [];
            $mapaRotPorCodigo = [];
            $codigosPermitidos = [];
            $ordenCodigosSeleccion = [];

            if (!empty($muestraIdsSeleccion)) {
                $phSel = implode(',', array_fill(0, count($muestraIdsSeleccion), '?'));
                $sqlSelMuestras = "
                    SELECT rm.id AS muestra_id, rm.codigo_muestra, rm.codigo_campo, rm.orden_en_lote,
                           esp.id AS esp_id, esp.codigo_lab,
                           rot.id AS rotura_id, rot.fecha_real, rot.edad_calculada, rot.carga, rot.area,
                           rot.peso_volumetrico, rot.esfuerzo_psi, rot.esfuerzo_kgcm2, rot.porcentaje_fc, rot.tipo_falla,
                           lm.nombre_lote, lm.fecha_moldeo, lm.diseno_resistencia, lm.revenimiento_in, lm.temperatura_c,
                           pre.edad_dias AS plan_edad_dias
                    FROM recepcion_muestras rm
                    LEFT JOIN especimenes esp ON esp.muestra_id = rm.id
                    LEFT JOIN roturas rot ON rot.especimen_id = esp.id
                    LEFT JOIN lotes_muestras lm ON lm.id_recepcion = rm.id
                    LEFT JOIN plan_rotura_edades pre ON rot.plan_edad_id = pre.id
                    WHERE rm.id IN ({$phSel})
                ";
                $paramsSelMuestras = $muestraIdsSeleccion;
                if ($idHojaResolv > 0) {
                    $sqlSelMuestras .= " AND rm.id_hoja = ?";
                    $paramsSelMuestras[] = $idHojaResolv;
                }
                $sqlSelMuestras .= " ORDER BY rm.orden_en_lote ASC, rm.id ASC, rot.id ASC";
                $stmtSelMuestras = $db->prepare($sqlSelMuestras);
                $stmtSelMuestras->execute($paramsSelMuestras);
                $roturasFiltradas = $stmtSelMuestras->fetchAll(PDO::FETCH_ASSOC);
            } else {
                $sqlRotFiltro = "
                    SELECT rot.*, esp.id AS esp_id, esp.codigo_lab, esp.muestra_id,
                           rm.codigo_muestra, rm.codigo_campo,
                           lm.nombre_lote, lm.fecha_moldeo, lm.diseno_resistencia, lm.revenimiento_in, lm.temperatura_c,
                           pre.edad_dias AS plan_edad_dias
                    FROM roturas rot
                    JOIN especimenes esp ON rot.especimen_id = esp.id
                    JOIN recepcion_muestras rm ON esp.muestra_id = rm.id
                    LEFT JOIN lotes_muestras lm ON lm.id_recepcion = rm.id
                    LEFT JOIN plan_rotura_edades pre ON rot.plan_edad_id = pre.id
                    WHERE 1=1
                ";
                $paramsRotFiltro = [];
                if ($roturaIdFiltro > 0) {
                    $sqlRotFiltro .= " AND rot.id = :rid";
                    $paramsRotFiltro['rid'] = $roturaIdFiltro;
                } elseif ($especimenIdFiltro > 0) {
                    $sqlRotFiltro .= " AND esp.id = :eid";
                    $paramsRotFiltro['eid'] = $especimenIdFiltro;
                } elseif ($informeData) {
                    $sqlRotFiltro .= " AND esp.muestra_id = :mid";
                    $paramsRotFiltro['mid'] = (int)$informeData['muestra_id'];
                    if (!empty($informeData['plan_edad_id'])) {
                        $sqlRotFiltro .= " AND rot.plan_edad_id = :peid";
                        $paramsRotFiltro['peid'] = (int)$informeData['plan_edad_id'];
                    }
                }
                $sqlRotFiltro .= " ORDER BY rot.id ASC";

                $stmtRotFiltro = $db->prepare($sqlRotFiltro);
                $stmtRotFiltro->execute($paramsRotFiltro);
                $roturasFiltradas = $stmtRotFiltro->fetchAll(PDO::FETCH_ASSOC);

                // Fallback seguro: si el informe parcial apunta a una muestra que tiene datos en matriz pero aún sin fila en `roturas`
                if (empty($roturasFiltradas) && $informeData && !empty($informeData['muestra_id'])) {
                    $stmtFbParcial = $db->prepare("
                        SELECT rm.id AS muestra_id, rm.codigo_muestra, rm.codigo_campo, rm.orden_en_lote,
                               esp.id AS esp_id, esp.codigo_lab,
                               lm.nombre_lote, lm.fecha_moldeo, lm.diseno_resistencia, lm.revenimiento_in, lm.temperatura_c
                        FROM recepcion_muestras rm
                        LEFT JOIN especimenes esp ON esp.muestra_id = rm.id
                        LEFT JOIN lotes_muestras lm ON lm.id_recepcion = rm.id
                        WHERE rm.id = :mid
                        LIMIT 1
                    ");
                    $stmtFbParcial->execute(['mid' => (int)$informeData['muestra_id']]);
                    $roturasFiltradas = $stmtFbParcial->fetchAll(PDO::FETCH_ASSOC);
                }
            }

            if (!empty($roturasFiltradas)) {
                $posOrden = 0;
                foreach ($roturasFiltradas as $rf) {
                    $cLab = strtoupper(trim((string)($rf['codigo_lab'] ?? '')));
                    $cMue = strtoupper(trim((string)($rf['codigo_muestra'] ?? '')));
                    $cBase = $cLab !== '' ? preg_replace('/-C\d+$/i', '', $cLab) : '';
                    foreach ([$cLab, $cMue, $cBase] as $candCod) {
                        if ($candCod !== '') {
                            if (!isset($mapaRotPorCodigo[$candCod]) || (!empty($rf['carga']) && (float)$rf['carga'] > 0)) {
                                $mapaRotPorCodigo[$candCod] = $rf;
                            }
                            $codigosPermitidos[$candCod] = true;
                            if (!isset($ordenCodigosSeleccion[$candCod])) {
                                $ordenCodigosSeleccion[$candCod] = $posOrden;
                            }
                        }
                    }
                    $posOrden++;
                }

                $inyectarDatosRoturaEnFila = static function (array $fila, array $rf): array {
                    $fechaEns = !empty($rf['fecha_real']) ? date('Y-m-d', strtotime((string)$rf['fecha_real'])) : '';
                    $edadReal = $rf['edad_calculada'] ?? ($rf['plan_edad_dias'] ?? '');
                    $revIn = isset($rf['revenimiento_in']) && is_numeric($rf['revenimiento_in']) ? (float)$rf['revenimiento_in'] : null;
                    $revCm = $revIn !== null ? ConfigCalculoLabServicio::calcularRevenimientoCm($revIn) : null;

                    if (isset($rf['area']) && (float)$rf['area'] > 0) {
                        $fila['Área (in²)'] = round((float)$rf['area'], 3);
                    }
                    if (isset($rf['carga']) && (float)$rf['carga'] > 0) {
                        $fila['Carga (lb)'] = round((float)$rf['carga'], 1);
                    }
                    if (isset($rf['peso_volumetrico']) && $rf['peso_volumetrico'] !== null && (float)$rf['peso_volumetrico'] > 0) {
                        $fila['Peso Volumétrico (kg/m³)'] = round((float)$rf['peso_volumetrico'], 0);
                    }
                    if (isset($rf['esfuerzo_psi']) && (float)$rf['esfuerzo_psi'] > 0) {
                        $fila['R. Compresión (lb/in²)'] = round((float)$rf['esfuerzo_psi'], 0);
                    }
                    if (isset($rf['esfuerzo_kgcm2']) && (float)$rf['esfuerzo_kgcm2'] > 0) {
                        $fila['R. Compresión (kg/cm²)'] = round((float)$rf['esfuerzo_kgcm2'], 0);
                    }
                    if ($fechaEns !== '') {
                        $fila['Fecha de Ensayo'] = $fechaEns;
                        if (array_key_exists('Fecha de Ruptura', $fila)) {
                            $fila['Fecha de Ruptura'] = $fechaEns;
                        }
                    }
                    if ($edadReal !== '' && $edadReal !== null) {
                        $fila['Edad (Días)'] = (int)$edadReal;
                    }
                    if (!empty($rf['tipo_falla'])) {
                        $fila['Tipo de Falla'] = (string)$rf['tipo_falla'];
                    }
                    if (empty($fila['Fecha de Fabricación']) && !empty($rf['fecha_moldeo'])) {
                        $fila['Fecha de Fabricación'] = (string)$rf['fecha_moldeo'];
                    }
                    if (empty($fila['Diseño de concreto (lb/in²)']) && !empty($rf['diseno_resistencia'])) {
                        $fila['Diseño de concreto (lb/in²)'] = (string)$rf['diseno_resistencia'];
                    }
                    if ($revIn !== null && (empty($fila['Reven. (in)']) || $fila['Reven. (in)'] === '-')) {
                        $fila['Reven. (in)'] = $revIn;
                        $fila['Reven. (cm)'] = $revCm;
                    }
                    if (isset($rf['temperatura_c']) && is_numeric($rf['temperatura_c']) && (empty($fila['Temp. (°C)']) || $fila['Temp. (°C)'] === '-')) {
                        $fila['Temp. (°C)'] = (float)$rf['temperatura_c'];
                    }
                    return $fila;
                };

                $filasOriginales = isset($decResultados['filas']) && is_array($decResultados['filas']) ? $decResultados['filas'] : [];
                $filasFiltradas = [];
                $codigosYaIncluidos = [];
                foreach ($filasOriginales as $fOrig) {
                    if (!is_array($fOrig)) {
                        continue;
                    }
                    $colCod = obtenerColumnaCodigoMuestra($fOrig);
                    $codF = strtoupper(trim((string)($colCod !== null ? ($fOrig[$colCod] ?? '') : ($fOrig['Código laboratorio'] ?? ($fOrig['codigo_lab'] ?? '')))));
                    $codFBase = preg_replace('/-C\d+$/i', '', $codF);
                    $codFNorm = function_exists('normalizarCodigoMuestraBasePHP') ? normalizarCodigoMuestraBasePHP($codF) : $codFBase;
                    if ($codF !== '' && (isset($codigosPermitidos[$codF]) || isset($codigosPermitidos[$codFBase]) || isset($codigosPermitidos[$codFNorm]))) {
                        $rfMatch = $mapaRotPorCodigo[$codF] ?? ($mapaRotPorCodigo[$codFBase] ?? $mapaRotPorCodigo[$codFNorm]);
                        $filasFiltradas[] = $inyectarDatosRoturaEnFila($fOrig, $rfMatch);
                        $codigosYaIncluidos[$codF] = true;
                        $codigosYaIncluidos[$codFBase] = true;
                        $cMueMatch = strtoupper(trim((string)($rfMatch['codigo_muestra'] ?? '')));
                        if ($cMueMatch !== '') {
                            $codigosYaIncluidos[$cMueMatch] = true;
                        }
                    }
                }

                // Completar cualquier muestra seleccionada que todavía no tuviera fila en resultados_json directamente desde `roturas`
                $muestrasAgregadasSinFila = [];
                foreach ($roturasFiltradas as $rf) {
                    $cLabRf = strtoupper(trim((string)($rf['codigo_lab'] ?? $rf['codigo_muestra'] ?? '')));
                    $cMueRf = strtoupper(trim((string)($rf['codigo_muestra'] ?? '')));
                    $claveUnicaRf = $cMueRf !== '' ? $cMueRf : $cLabRf;
                    if ($claveUnicaRf === '' || isset($codigosYaIncluidos[$cLabRf]) || isset($codigosYaIncluidos[$cMueRf]) || isset($muestrasAgregadasSinFila[$claveUnicaRf])) {
                        continue;
                    }
                    $muestrasAgregadasSinFila[$claveUnicaRf] = true;
                    $filaNueva = [
                        'Código laboratorio' => (string)($rf['codigo_lab'] ?: ($rf['codigo_muestra'] ?? '')),
                        'Nombre muestra' => (string)($rf['nombre_lote'] ?: ($rf['codigo_campo'] ?: $rf['codigo_muestra'])),
                        'Área (in²)' => '',
                        'Reven. (in)' => '-',
                        'Reven. (cm)' => '-',
                        'Temp. (°C)' => '-',
                        'Carga (lb)' => '',
                        'Peso Volumétrico (kg/m³)' => '',
                        'Diseño de concreto (lb/in²)' => '',
                        'R. Compresión (lb/in²)' => '',
                        'R. Compresión (kg/cm²)' => '',
                        'Fecha de Fabricación' => '',
                        'Fecha de Ensayo' => '',
                        'Edad (Días)' => '',
                    ];
                    $filasFiltradas[] = $inyectarDatosRoturaEnFila($filaNueva, $rf);
                }

                // Ordenar las filas filtradas conforme al orden en lote de las muestras seleccionadas
                if (!empty($ordenCodigosSeleccion) && count($filasFiltradas) > 1) {
                    usort($filasFiltradas, static function (array $a, array $b) use ($ordenCodigosSeleccion): int {
                        $cA = obtenerColumnaCodigoMuestra($a);
                        $cB = obtenerColumnaCodigoMuestra($b);
                        $vA = strtoupper(trim((string)($cA !== null ? ($a[$cA] ?? '') : ($a['Código laboratorio'] ?? ''))));
                        $vB = strtoupper(trim((string)($cB !== null ? ($b[$cB] ?? '') : ($b['Código laboratorio'] ?? ''))));
                        $oA = $ordenCodigosSeleccion[$vA] ?? ($ordenCodigosSeleccion[preg_replace('/-C\d+$/i', '', $vA)] ?? PHP_INT_MAX);
                        $oB = $ordenCodigosSeleccion[$vB] ?? ($ordenCodigosSeleccion[preg_replace('/-C\d+$/i', '', $vB)] ?? PHP_INT_MAX);
                        return $oA <=> $oB;
                    });
                }

                $decResultados['filas'] = $filasFiltradas;
                $detalle['resultados_json'] = json_encode($decResultados, JSON_UNESCAPED_UNICODE);
                $muestrasSeteadas = array_values(array_filter($muestrasSeteadas, static function (array $ms) use ($codigosPermitidos): bool {
                    $c = strtoupper(trim((string)($ms['codigo_lab'] ?? '')));
                    $cBase = preg_replace('/-C\d+$/i', '', $c);
                    return $c !== '' && (isset($codigosPermitidos[$c]) || isset($codigosPermitidos[$cBase]));
                }));
            }
        }

        $metadatos = resolverMetadatosEnsayo($detalle, $schemaInfo, $metadatosGuardados);

        // Corrección Bug En Vivo #3 (Sección 9): Fecha de emisión nunca puede ser anterior a la fecha máxima de ejecución del ensayo
        $normalizarFechaYmd = static function (?string $raw): string {
            $val = trim((string)$raw);
            if ($val === '' || $val === '-' || $val === '--') {
                return '';
            }
            if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $val, $m)) {
                return $m[1];
            }
            if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})/', $val, $m)) {
                return "{$m[3]}-{$m[2]}-{$m[1]}";
            }
            $ts = strtotime($val);
            return $ts !== false ? date('Y-m-d', $ts) : '';
        };

        $maxFechaEjecucion = $normalizarFechaYmd((string)($metadatos['fecha_ejecucion'] ?? ''));
        $filasRevisarFecha = isset($decResultados['filas']) && is_array($decResultados['filas']) ? $decResultados['filas'] : [];
        foreach ($filasRevisarFecha as $fRev) {
            if (!is_array($fRev)) {
                continue;
            }
            foreach (['fecha_real', 'Fecha de Ensayo', 'Fecha Ensayo', 'Fecha de Ruptura', 'fecha_ensayo', 'fecha_ruptura'] as $kFecha) {
                if (!empty($fRev[$kFecha])) {
                    $fCand = $normalizarFechaYmd((string)$fRev[$kFecha]);
                    if ($fCand !== '' && ($maxFechaEjecucion === '' || $fCand > $maxFechaEjecucion)) {
                        $maxFechaEjecucion = $fCand;
                    }
                }
            }
        }

        try {
            if ($esParcialOFiltrado) {
                if (!empty($roturasFiltradas)) {
                    foreach ($roturasFiltradas as $rfFec) {
                        $fRotCand = $normalizarFechaYmd((string)($rfFec['fecha_real'] ?? ''));
                        if ($fRotCand !== '' && ($maxFechaEjecucion === '' || $fRotCand > $maxFechaEjecucion)) {
                            $maxFechaEjecucion = $fRotCand;
                        }
                    }
                }
            } elseif ($idHojaResolv > 0) {
                $stmtMaxRot = $db->prepare("
                    SELECT MAX(DATE(rot.fecha_real))
                    FROM roturas rot
                    JOIN especimenes esp ON rot.especimen_id = esp.id
                    JOIN recepcion_muestras rm ON esp.muestra_id = rm.id
                    WHERE rm.id_hoja = :id_hoja
                ");
                $stmtMaxRot->execute(['id_hoja' => $idHojaResolv]);
                $fRotMax = $normalizarFechaYmd((string)$stmtMaxRot->fetchColumn());
                if ($fRotMax !== '' && ($maxFechaEjecucion === '' || $fRotMax > $maxFechaEjecucion)) {
                    $maxFechaEjecucion = $fRotMax;
                }
            } elseif ($muestraId > 0) {
                $stmtMaxRot = $db->prepare("
                    SELECT MAX(DATE(rot.fecha_real))
                    FROM roturas rot
                    JOIN especimenes esp ON rot.especimen_id = esp.id
                    WHERE esp.muestra_id = :mid
                ");
                $stmtMaxRot->execute(['mid' => $muestraId]);
                $fRotMax = $normalizarFechaYmd((string)$stmtMaxRot->fetchColumn());
                if ($fRotMax !== '' && ($maxFechaEjecucion === '' || $fRotMax > $maxFechaEjecucion)) {
                    $maxFechaEjecucion = $fRotMax;
                }
            }
        } catch (\Throwable $e) {
            // Silencioso
        }

        if ($maxFechaEjecucion !== '') {
            $fechaEjecActual = $normalizarFechaYmd((string)($metadatos['fecha_ejecucion'] ?? ''));
            if ($fechaEjecActual === '' || $fechaEjecActual < $maxFechaEjecucion) {
                $metadatos['fecha_ejecucion'] = $maxFechaEjecucion;
            }
            $fechaEmisionActual = $normalizarFechaYmd((string)($metadatos['fecha_emision'] ?? ''));
            if ($fechaEmisionActual === '' || $fechaEmisionActual < $maxFechaEjecucion) {
                $metadatos['fecha_emision'] = $maxFechaEjecucion;
            }
        }

        $mapaVersionesMuestras = function_exists('obtenerMapaVersionesMuestrasPorHoja')
            ? obtenerMapaVersionesMuestrasPorHoja($db, $idHojaResolv, $decResultados)
            : [];
        $esLaboratorio = true;
        $informeIdFiltroPrint = $informeId;
        $muestraIdsFiltroPrint = $muestraIdsSeleccion;

        require dirname(__DIR__) . '/Vistas/matriz_print.php';
    }
}
