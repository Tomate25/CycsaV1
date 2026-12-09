<?php

namespace Cycsa\Modulos\Operaciones\Controladores;

use Cycsa\Nucleo\ControladorBase;
use Cycsa\Nucleo\Peticion;
use Cycsa\Nucleo\Respuesta;
use Cycsa\Nucleo\Conexion;
use Cycsa\Modulos\Operaciones\Modelos\OperacionModelo;
use Cycsa\Modulos\Operaciones\Servicios\LotesProximosEnsayoServicio;

/**
 * Módulo independiente "Captura Técnica" (/captura-tecnica).
 *
 * Mismo diseño sobrio que Operaciones, 100% ciego (ISO/IEC 17025):
 * el técnico se guía estrictamente por la Hoja de Solicitud de Laboratorio (RT-FM-60 · Reg. XX)
 * y los códigos de muestra (MC/MS), sin exponer OS-2026-000X, cliente, proyecto ni datos comerciales.
 */
class CapturaTecnicaControlador extends ControladorBase {

    private function verificarAccesoCaptura(Respuesta $respuesta): void {
        if (!isset($_SESSION['usuario_id'])) {
            $respuesta->redirigir('/Cycsa/publico/login');
            exit;
        }
        $puede = tienePermiso('operaciones', 'ver')
            || tienePermiso('operaciones', 'crear_editar')
            || tienePermiso('laboratorio', 'ver')
            || (function_exists('esTecnicoCiegoISO17025') && esTecnicoCiegoISO17025());
        if (!$puede) {
            $respuesta->redirigir('/Cycsa/publico/panel');
            exit;
        }
    }

    /**
     * Bandeja principal de Captura Técnica (100% ciega, identificada por Hoja RT-FM-60 y códigos de muestra).
     */
    public function index(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarAccesoCaptura($respuesta);

        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        $busqueda = trim((string)($_GET['q'] ?? ''));
        $filtro = trim((string)($_GET['filtro'] ?? 'pendientes'));
        if (!in_array($filtro, ['pendientes', 'devueltas', 'en_revision', 'todas'], true)) {
            $filtro = 'pendientes';
        }

        $modelo = new OperacionModelo();
        $db = Conexion::obtenerInstancia();

        // Lotes próximos a capturar separados por fecha/edad (7, 14, 28, 56 días) — 100% ciego ISO/IEC 17025
        $periodoParamCT = strtolower(trim((string)($_GET['periodo'] ?? '')));
        $periodoSolicitadoCT = in_array($periodoParamCT, ['vencidas', '7', '14', '28', '56', 'todos'], true)
            ? $periodoParamCT
            : '7';
        $resLotesCT = LotesProximosEnsayoServicio::obtenerLotesProximosDesdeBD($db, [
            'periodo' => $periodoSolicitadoCT,
            'busqueda' => $busqueda,
            'incluir_ensayados' => ($filtro !== 'pendientes'),
            'modo_ciego' => true,
        ]);
        if ($periodoParamCT === '' && empty($resLotesCT['lotes'])) {
            foreach (['14', '28', '56', 'todos'] as $pFbCT) {
                if ((int)($resLotesCT['conteos_periodos'][$pFbCT] ?? 0) > 0) {
                    $resLotesCT = LotesProximosEnsayoServicio::obtenerLotesProximosDesdeBD($db, [
                        'periodo' => $pFbCT,
                        'busqueda' => $busqueda,
                        'incluir_ensayados' => ($filtro !== 'pendientes'),
                        'modo_ciego' => true,
                    ]);
                    break;
                }
            }
        }
        $lotesProximosCT = $resLotesCT['lotes'] ?? [];
        $todosLotesProximosCT = $resLotesCT['todos_lotes'] ?? [];
        $lotesProximosPorHojaCT = [];
        foreach ($todosLotesProximosCT as $ltCt) {
            $hidCt = (int)($ltCt['id_hoja'] ?? 0);
            if ($hidCt > 0) {
                $lotesProximosPorHojaCT[$hidCt][] = $ltCt;
            }
        }

        // Cargar órdenes activas sin filtrar por código comercial para poder buscar por RT-FM-60, Reg. XX o códigos de muestra
        $ordenesRaw = $modelo->obtenerOSActivas('', 'activas');

        // Agrupar ítems técnicos por Hoja RT-FM-60 (`id_hoja`), para que cada fila coincida 1:1 con la Hoja RT-FM-60 física
        $gruposPorHoja = [];
        $hojasIdsParaMuestras = [];

        foreach ($ordenesRaw as $o) {
            $idOS = (int)($o['id'] ?? 0);
            if ($idOS <= 0) {
                continue;
            }
            $items = $modelo->obtenerItemsOS($idOS);
            $items = array_values(array_filter($items, static function ($it): bool {
                if (!is_array($it)) {
                    return false;
                }
                if (array_key_exists('permitido', $it) && (int)$it['permitido'] !== 1) {
                    return false;
                }
                // Regla CYCSA: en Compactación el técnico no rellena datos en Captura Técnica;
                // los datos provienen de Recepción/Campo y en Operaciones únicamente se visualizan.
                if (function_exists('esItemCompactacion') && esItemCompactacion($it)) {
                    return false;
                }
                return true;
            }));
            if (empty($items)) {
                continue;
            }

            foreach ($items as $it) {
                $idHojaIt = (int)($it['id_hoja'] ?? 0);
                $regHojaIt = trim((string)($it['hoja_numero_registro'] ?? ''));
                $claveGrupo = $idHojaIt > 0 ? ('h_' . $idHojaIt) : ('os_' . $idOS);

                if (!isset($gruposPorHoja[$claveGrupo])) {
                    $gruposPorHoja[$claveGrupo] = [
                        'grupo_key' => $claveGrupo,
                        'id_os' => $idOS,
                        'id_hoja' => $idHojaIt,
                        'hoja_numero_registro' => $regHojaIt,
                        'items_raw' => [],
                    ];
                }
                if ($gruposPorHoja[$claveGrupo]['hoja_numero_registro'] === '' && $regHojaIt !== '') {
                    $gruposPorHoja[$claveGrupo]['hoja_numero_registro'] = $regHojaIt;
                }
                $gruposPorHoja[$claveGrupo]['items_raw'][] = $it;
                if ($idHojaIt > 0) {
                    $hojasIdsParaMuestras[$idHojaIt] = true;
                }
            }
        }

        // Precargar códigos de muestra y número de registro de cada Hoja RT-FM-60 en lote
        $codigosPorHoja = [];
        $regPorHojaDb = [];
        if (!empty($hojasIdsParaMuestras)) {
            $idsH = array_keys($hojasIdsParaMuestras);
            $phH = implode(',', array_fill(0, count($idsH), '?'));
            try {
                $stmtHReg = $db->prepare("SELECT id, numero_registro FROM hojas_solicitud WHERE id IN ({$phH})");
                $stmtHReg->execute($idsH);
                foreach ($stmtHReg->fetchAll(\PDO::FETCH_ASSOC) as $hr) {
                    $regPorHojaDb[(int)$hr['id']] = trim((string)($hr['numero_registro'] ?? ''));
                }
            } catch (\Throwable $e) {
            }
            try {
                $stmtRm = $db->prepare("
                    SELECT id_hoja, codigo_muestra
                    FROM recepcion_muestras
                    WHERE id_hoja IN ({$phH})
                      AND COALESCE(is_qa_qc, 0) = 0
                    ORDER BY orden_en_lote ASC, id ASC
                ");
                $stmtRm->execute($idsH);
                foreach ($stmtRm->fetchAll(\PDO::FETCH_ASSOC) as $rm) {
                    $hid = (int)$rm['id_hoja'];
                    $cod = trim((string)($rm['codigo_muestra'] ?? ''));
                    if ($cod !== '' && !str_ends_with(strtoupper($cod), '-CR')) {
                        $codigosPorHoja[$hid][$cod] = true;
                    }
                }
            } catch (\Throwable $e) {
            }
            try {
                $stmtHsd = $db->prepare("
                    SELECT id_hoja_solicitud AS id_hoja, codigo_muestra
                    FROM hojas_solicitud_detalles
                    WHERE id_hoja_solicitud IN ({$phH})
                    ORDER BY orden ASC, id ASC
                ");
                $stmtHsd->execute($idsH);
                foreach ($stmtHsd->fetchAll(\PDO::FETCH_ASSOC) as $hsd) {
                    $hid = (int)$hsd['id_hoja'];
                    $cod = trim((string)($hsd['codigo_muestra'] ?? ''));
                    if ($cod !== '' && !str_ends_with(strtoupper($cod), '-CR')) {
                        $codigosPorHoja[$hid][$cod] = true;
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        $conteos = [
            'pendientes' => 0,
            'devueltas' => 0,
            'en_revision' => 0,
            'todas' => 0,
        ];

        $ordenesCiegas = [];
        $busqLower = mb_strtolower($busqueda, 'UTF-8');

        foreach ($gruposPorHoja as $grupo) {
            $idHojaG = (int)$grupo['id_hoja'];
            $idOsG = (int)$grupo['id_os'];
            $regHojaG = $grupo['hoja_numero_registro'] !== ''
                ? $grupo['hoja_numero_registro']
                : ($regPorHojaDb[$idHojaG] ?? '');
            $codigoRtFm60 = $regHojaG !== ''
                ? ('RT-FM-60 · Reg. ' . $regHojaG)
                : ($idHojaG > 0 ? ('RT-FM-60 · #' . $idHojaG) : ('RT-FM-60 · Lote #' . $idOsG));

            $items = $grupo['items_raw'];
            $total = count($items);
            $llenadas = 0;
            $aprobadas = 0;
            $devueltas = 0;
            $enRevision = 0;
            $primerPendienteId = null;
            $primerPendienteHoja = 0;
            $primerDevueltoId = null;
            $primerDevueltoHoja = 0;
            $primerItemId = null;
            $primerItemHoja = 0;

            $codsMuestraSet = isset($codigosPorHoja[$idHojaG]) ? $codigosPorHoja[$idHojaG] : [];
            $itemsLimpios = [];
            foreach ($items as $it) {
                $idDet = (int)($it['id'] ?? 0);
                $idHojaIt = (int)($it['id_hoja'] ?? $idHojaG);
                $rev = obtenerEstadoRevisionMatriz($it['resultados_json'] ?? null);
                $est = (string)($rev['estado'] ?? 'pendiente');
                // Solo se considera capturada por el técnico cuando ya fue enviada a revisión o aprobada.
                $estaCapturadaTec = in_array($est, ['en_revision', 'aprobada'], true);
                $tieneRes = $estaCapturadaTec;
                if ($estaCapturadaTec) {
                    $llenadas++;
                }
                if ($est === 'aprobada') {
                    $aprobadas++;
                } elseif ($est === 'devuelta') {
                    $devueltas++;
                    if ($primerDevueltoId === null && $idDet > 0) {
                        $primerDevueltoId = $idDet;
                        $primerDevueltoHoja = $idHojaIt;
                    }
                } elseif ($est === 'en_revision') {
                    $enRevision++;
                }
                if ($idDet > 0) {
                    if ($primerItemId === null) {
                        $primerItemId = $idDet;
                        $primerItemHoja = $idHojaIt;
                    }
                    if (!$estaCapturadaTec && $primerPendienteId === null) {
                        $primerPendienteId = $idDet;
                        $primerPendienteHoja = $idHojaIt;
                    }
                }

                // Contar muestras y recolectar códigos sin exponer ningún dato de recepción/cliente
                $filasRaw = [];
                if (!empty($it['resultados_json'])) {
                    $dec = json_decode((string)$it['resultados_json'], true);
                    if (is_array($dec)) {
                        $filasRaw = isset($dec['filas']) && is_array($dec['filas']) ? $dec['filas'] : (array_is_list($dec) ? $dec : []);
                    }
                }
                foreach ($filasRaw as $fr) {
                    if (!is_array($fr)) continue;
                    $codF = trim((string)($fr['Código laboratorio'] ?? ($fr['Codigo laboratorio'] ?? ($fr['codigo_lab'] ?? ''))));
                    if ($codF !== '' && !str_ends_with(strtoupper($codF), '-CR')) {
                        $codsMuestraSet[$codF] = true;
                    }
                }
                $cantMuestras = max(1, (int)($it['cantidad'] ?? 1), count($filasRaw));

                $itemsLimpios[] = [
                    'id' => $idDet,
                    'id_hoja' => $idHojaIt,
                    'hoja_numero_registro' => $regHojaG !== '' ? $regHojaG : (string)($it['hoja_numero_registro'] ?? ''),
                    'descripcion_ensayo' => (string)($it['descripcion_ensayo'] ?? 'Ensayo técnico'),
                    'norma_astm' => (string)($it['norma_astm'] ?? ''),
                    'cantidad' => $cantMuestras,
                    'estado' => $est,
                    'tiene_resultados' => $tieneRes,
                    'motivo_devolucion' => (string)($rev['motivo_devolucion'] ?? ''),
                    'usuario_revisor' => (string)($rev['usuario_revisor'] ?? 'Supervisor'),
                    'fecha_revision' => (string)($rev['fecha_revision'] ?? ''),
                ];
            }

            $codigosMuestras = array_keys($codsMuestraSet);
            natsort($codigosMuestras);
            $codigosMuestras = array_values($codigosMuestras);
            $cantCodsM = count($codigosMuestras);
            $rangoMuestras = $cantCodsM > 1
                ? ($codigosMuestras[0] . ' al ' . $codigosMuestras[$cantCodsM - 1] . ' (' . $cantCodsM . ')')
                : ($cantCodsM === 1 ? $codigosMuestras[0] : '');

            // Filtrado por búsqueda (RT-FM-60, Reg. XX, código de muestra MC/MS o ensayo)
            if ($busqLower !== '') {
                $pajarBusq = mb_strtolower(
                    $codigoRtFm60 . ' ' . $regHojaG . ' ' . implode(' ', $codigosMuestras) . ' ' .
                    implode(' ', array_map(static fn($x) => $x['descripcion_ensayo'] . ' ' . $x['norma_astm'], $itemsLimpios)),
                    'UTF-8'
                );
                if (!str_contains($pajarBusq, $busqLower)) {
                    continue;
                }
            }

            $tienePendientes = ($aprobadas < $total && ($llenadas < $total || $devueltas > 0));
            $soloEnRevision = ($devueltas === 0 && $enRevision > 0 && ($aprobadas + $enRevision) >= $total && $aprobadas < $total);

            $conteos['todas']++;
            if ($devueltas > 0) {
                $conteos['devueltas']++;
            }
            if ($tienePendientes) {
                $conteos['pendientes']++;
            }
            if ($enRevision > 0) {
                $conteos['en_revision']++;
            }

            $pasaFiltro = match ($filtro) {
                'pendientes' => $tienePendientes,
                'devueltas' => $devueltas > 0,
                'en_revision' => $enRevision > 0,
                default => true,
            };
            if (!$pasaFiltro) {
                continue;
            }

            $idAccion = $primerDevueltoId ?? $primerPendienteId ?? $primerItemId;
            $idHojaAccion = $primerDevueltoId !== null ? $primerDevueltoHoja : ($primerPendienteId !== null ? $primerPendienteHoja : $primerItemHoja);
            $idFilaDom = $idHojaG > 0 ? ('h_' . $idHojaG) : ('os_' . $idOsG);
            $ordenesCiegas[] = [
                'id' => $idFilaDom,
                'id_os' => $idOsG,
                'id_hoja' => $idHojaG,
                'hoja_numero_registro' => $regHojaG,
                'codigo_rt_fm_60' => $codigoRtFm60,
                'codigos_muestras' => $codigosMuestras,
                'rango_muestras' => $rangoMuestras,
                'items' => $itemsLimpios,
                'total_ensayos' => $total,
                'llenadas' => $llenadas,
                'aprobadas' => $aprobadas,
                'devueltas' => $devueltas,
                'en_revision' => $enRevision,
                'solo_en_revision' => $soloEnRevision,
                'id_accion_principal' => $idAccion,
                'id_hoja_accion_principal' => $idHojaAccion,
            ];
        }

        $this->renderizar('operaciones/vistas/captura_tecnica_index', [
            'titulo' => 'Captura Técnica - Cycsa',
            'ordenes' => $ordenesCiegas,
            'lotesProximosCT' => $lotesProximosCT,
            'todosLotesProximosCT' => $todosLotesProximosCT,
            'lotesProximosPorHojaCT' => $lotesProximosPorHojaCT,
            'conteosPeriodosCT' => $resLotesCT['conteos_periodos'] ?? ['vencidas' => 0, '7' => 0, '14' => 0, '28' => 0, '56' => 0, 'todos' => 0],
            'muestrasPorPeriodoCT' => $resLotesCT['muestras_por_periodo'] ?? ['vencidas' => 0, '7' => 0, '14' => 0, '28' => 0, '56' => 0, 'todos' => 0],
            'periodoActivoCT' => (string)($resLotesCT['periodo_activo'] ?? '7'),
            'filtroActivo' => $filtro,
            'conteos' => $conteos,
            'busqueda' => $busqueda,
            'exito' => $_SESSION['exito'] ?? null,
            'error' => $_SESSION['error'] ?? null,
        ]);
        unset($_SESSION['exito'], $_SESSION['error']);
    }

    /**
     * Pantalla dedicada exclusivamente a llenar datos técnicos del ensayo (100% ciego ISO/IEC 17025).
     * Los ensayos de Compactación no se rellenan aquí; únicamente se visualizan/revisan en Operaciones.
     */
    public function llenar(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarAccesoCaptura($respuesta);
        $idDetalle = (int)($_GET['id_detalle'] ?? $_GET['id'] ?? 0);
        if ($idDetalle > 0 && function_exists('esItemCompactacion')) {
            try {
                $db = Conexion::obtenerInstancia();
                $stComp = $db->prepare("
                    SELECT cd.descripcion_ensayo, cd.norma_astm, p.nombre_comercial, p.ensayo_servicio, fe.archivo_markdown
                    FROM cotizacion_detalles cd
                    LEFT JOIN productos p ON p.id = cd.id_producto
                    LEFT JOIN formatos_ensayos fe ON fe.id = p.formato_id
                    WHERE cd.id = :id LIMIT 1
                ");
                $stComp->execute(['id' => $idDetalle]);
                $rowComp = $stComp->fetch(\PDO::FETCH_ASSOC);
                if ($rowComp && esItemCompactacion($rowComp)) {
                    $_SESSION['error'] = 'En Compactación el técnico no rellena datos en Captura Técnica; los datos se visualizan y revisan directamente en Operaciones.';
                    $respuesta->redirigir('/Cycsa/publico/captura-tecnica');
                    return;
                }
            } catch (\Throwable $e) {
            }
        }
        $opCtrl = new OperacionesControlador();
        $opCtrl->capturaMatrizProducto($peticion, $respuesta, true);
    }
}
