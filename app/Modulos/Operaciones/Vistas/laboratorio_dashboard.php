<?php
// Laboratorio Dashboard - Portal de Gestión Técnica e Imparcialidad ISO/IEC 17025
use Cycsa\Modulos\Operaciones\Servicios\ConfigCalculoLabServicio;

$tabActiva = $_GET['tab'] ?? 'bandeja';
if (!in_array($tabActiva, ['bandeja', 'programadas', 'devueltas'], true)) {
    $tabActiva = 'bandeja';
}

$muestras = $muestras ?? [];
$rupturas = $rupturas ?? [];
$lotesProximosLab = $lotesProximosLab ?? [];
$informesDevueltosLab = $informesDevueltosLab ?? [];
$cntDevueltasPendientesLab = (int)($cntDevueltasPendientesLab ?? 0);
$conteosPeriodosLab = $conteosPeriodosLab ?? ['vencidas' => 0, '7' => 0, '14' => 0, '28' => 0, '56' => 0, 'todos' => 0];
$muestrasPorPeriodoLab = $muestrasPorPeriodoLab ?? ['vencidas' => 0, '7' => 0, '14' => 0, '28' => 0, '56' => 0, 'todos' => 0];
$periodoLabActivo = $periodoLabActivo ?? '7';
$lotesProximosPorHoja = $lotesProximosPorHoja ?? [];
$lotesProximosPorHojaDet = $lotesProximosPorHojaDet ?? [];
$kpis = $kpis ?? ['total' => 0, 'rotura_hoy' => 0, 'vencidas' => 0, 'activas' => 0, 'cerradas' => 0];
$resumenLotes = $resumenLotes ?? [
    'total_lotes' => count($muestras),
    'lotes_nuevos' => 0,
    'lotes_vencidos' => 0,
    'lotes_hoy' => 0,
    'lotes_cerrados' => 0,
    'total_probetas' => 0,
    'probetas_ensayadas' => 0,
];
$filtros = $filtros ?? [];
$puedeReidentificar = $puedeReidentificar ?? false;

$edadesAstmDash = [1, 3, 7, 14, 28, 56, 90];
$resolverTolAstmDash = static function (int $edadDias, $tolRaw) use ($edadesAstmDash): string {
    $edad = $edadDias > 0 ? $edadDias : 28;
    $tol = is_numeric($tolRaw) ? (float)$tolRaw : 0.0;
    if ($tol <= 0.0 || (abs($tol - 24.0) < 0.01 && in_array($edad, $edadesAstmDash, true))) {
        $tol = ConfigCalculoLabServicio::obtenerToleranciaHorasAstmC39($edad);
    }
    return rtrim(rtrim(number_format($tol, 2, '.', ''), '0'), '.');
};

$resolverPillCapturaLab = static function (string $estado): array {
    return match ($estado) {
        'aprobada' => ['clase' => 'cy-pill-ok', 'texto' => 'Captura aprobada'],
        'devuelta' => ['clase' => 'cy-pill-danger', 'texto' => 'Captura devuelta'],
        'en_revision' => ['clase' => 'cy-pill-warn', 'texto' => 'En revisión'],
        'borrador' => ['clase' => 'cy-pill-warn', 'texto' => 'En captura'],
        default => ['clase' => 'cy-pill-pend', 'texto' => 'Captura pendiente'],
    };
};

$resolverSublotesFila = static function (array $m) use ($lotesProximosPorHojaDet, $lotesProximosPorHoja): array {
    $hid = (int)($m['id_hoja'] ?? 0);
    $detId = (int)($m['id_detalle_cotizacion'] ?? 0);
    if ($hid <= 0) {
        return [];
    }
    if ($detId > 0 && isset($lotesProximosPorHojaDet[$hid . ':' . $detId])) {
        return $lotesProximosPorHojaDet[$hid . ':' . $detId];
    }
    return $lotesProximosPorHoja[$hid] ?? [];
};

$hayFiltrosAvanzados = !empty($filtros['estado']) || !empty($filtros['tipo_ensayo']) || !empty($filtros['fecha_desde']) || !empty($filtros['fecha_hasta']);
$autoExpandirSublotes = count($muestras) > 0 && count($muestras) <= 3;

// Preparar dataset JSON seguro (100% ciego ISO/IEC 17025) para los 4 modos de agrupación de Próximos Ensayos
$lotesProgJs = [];
$edadesPresentesProg = [];
foreach ($lotesProximosLab as $ltItem) {
    $edadVal = (int)($ltItem['edad_dias'] ?? 0);
    if ($edadVal > 0) {
        $edadesPresentesProg[$edadVal] = true;
    }
    $tolTxt = $edadVal > 0 ? $resolverTolAstmDash($edadVal, null) : '';
    $capInfo = $resolverPillCapturaLab((string)($ltItem['estado_captura'] ?? 'pendiente'));
    $fEns = (string)($ltItem['fecha_ensayo'] ?? '');
    $fEnsFmt = $fEns !== '' ? date('d/m/Y', strtotime($fEns)) : '--';
    $codsList = array_values(array_map('strval', $ltItem['codigos_muestras'] ?? []));
    $lotesProgJs[] = [
        'lote_key' => (string)($ltItem['lote_key'] ?? ''),
        'id_hoja' => (int)($ltItem['id_hoja'] ?? 0),
        'id_detalle' => (int)($ltItem['id_detalle_cotizacion'] ?? 0),
        'numero_registro' => (string)($ltItem['numero_registro'] ?? ''),
        'nombre_ensayo' => (string)($ltItem['nombre_ensayo'] ?? 'Ensayo de Laboratorio'),
        'norma_astm' => (string)($ltItem['norma_astm'] ?? ''),
        'fecha_ensayo' => $fEns,
        'fecha_ensayo_fmt' => $fEnsFmt,
        'edad_dias' => $edadVal,
        'edad_texto' => (string)($ltItem['edad_texto'] ?? ($edadVal > 0 ? ($edadVal . ' días') : 'Programada')),
        'dias_restantes' => (int)($ltItem['dias_restantes'] ?? 0),
        'urgencia' => (string)($ltItem['urgencia'] ?? 'programada'),
        'etiqueta_urgencia' => (string)($ltItem['etiqueta_urgencia'] ?? ''),
        'lote_indice_hoja' => (int)($ltItem['lote_indice_hoja'] ?? 1),
        'total_lotes_hoja' => (int)($ltItem['total_lotes_hoja'] ?? 1),
        'lote_parte' => (int)($ltItem['lote_parte'] ?? 1),
        'total_partes' => (int)($ltItem['total_partes'] ?? 1),
        'etiqueta_lote' => (string)($ltItem['etiqueta_lote'] ?? 'Lote'),
        'cantidad_muestras' => (int)($ltItem['cantidad_muestras'] ?? 0),
        'total_muestras_hoja' => (int)($ltItem['total_muestras_hoja'] ?? 0),
        'ensayados_lote' => (int)($ltItem['ensayados_lote'] ?? 0),
        'codigo_rango' => (string)($ltItem['codigo_rango'] ?? ''),
        'codigos_muestras' => $codsList,
        'tolerancia_astm' => $tolTxt,
        'estado_captura' => (string)($ltItem['estado_captura'] ?? 'pendiente'),
        'captura_clase' => $capInfo['clase'],
        'captura_texto' => $capInfo['texto'],
        'url_fm60' => (string)($ltItem['url_fm60'] ?? '#'),
        'url_laboratorio' => (string)($ltItem['url_laboratorio'] ?? '#'),
        'url_hoja_completa' => '/Cycsa/publico/laboratorio/detalle-lote?id_hoja=' . (int)($ltItem['id_hoja'] ?? 0)
            . ((int)($ltItem['id_detalle_cotizacion'] ?? 0) > 0 ? '&id_detalle=' . (int)$ltItem['id_detalle_cotizacion'] : '')
            . '&todos=1',
    ];
}
ksort($edadesPresentesProg, SORT_NUMERIC);
?>
<link rel="stylesheet" href="/Cycsa/publico/css/cycsa-sobrio.css">
<style>
    .lab-wrap { width: 100%; max-width: 100%; margin: 0; }
    .lab-header { display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 14px; margin-bottom: 16px; }
    .lab-subtitle { color: var(--cy-muted); margin: 4px 0 0; font-size: 13.5px; }

    /* Banner ISO/IEC 17025 sobrio */
    .lab-iso-banner {
        background: var(--cy-surface);
        border: 1px solid var(--cy-border);
        border-left: 4px solid var(--cy-brand);
        border-radius: 8px;
        padding: 11px 16px;
        margin-bottom: 16px;
        display: flex;
        align-items: center;
        gap: 12px;
        font-size: 13px;
        color: var(--cy-text);
    }
    .lab-iso-banner i { color: var(--cy-brand); font-size: 18px; flex-shrink: 0; }

    /* Pestañas principales */
    .lab-tabs-nav {
        display: inline-flex;
        flex-wrap: wrap;
        gap: 6px;
        margin-bottom: 18px;
        background: var(--cy-surface);
        padding: 4px;
        border-radius: 10px;
        border: 1px solid var(--cy-border);
    }
    .lab-tab-link {
        padding: 8px 16px;
        border-radius: 7px;
        text-decoration: none;
        font-weight: 600;
        font-size: 13.5px;
        color: var(--cy-muted);
        display: inline-flex;
        align-items: center;
        gap: 8px;
        transition: background-color 0.15s, color 0.15s;
    }
    .lab-tab-link:hover { background: var(--cy-brand-soft); color: var(--cy-brand); }
    .lab-tab-link.active { background: var(--cy-brand); color: #ffffff; }
    .lab-tab-count {
        padding: 1px 8px;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 700;
        background: var(--cy-pend-bg);
        color: var(--cy-text);
    }
    .lab-tab-link.active .lab-tab-count { background: rgba(255,255,255,0.2); color: #ffffff; }

    /* KPIs clicables sobrios */
    .lab-kpi-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 12px;
        margin-bottom: 16px;
    }
    @media (max-width: 992px) {
        .lab-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    .lab-kpi-card {
        background: var(--cy-surface);
        border: 1px solid var(--cy-border);
        border-radius: 10px;
        padding: 14px 16px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
        text-decoration: none;
        color: inherit;
        transition: border-color 0.15s, background-color 0.15s;
    }
    .lab-kpi-card:hover { border-color: var(--cy-brand); background: #fcfdff; color: inherit; }
    .lab-kpi-card.is-selected { border-color: var(--cy-brand); background: var(--cy-brand-soft); }
    .lab-kpi-label { font-size: 12px; font-weight: 600; color: var(--cy-muted); text-transform: uppercase; letter-spacing: 0.03em; }
    .lab-kpi-val { font-size: 24px; font-weight: 700; color: var(--cy-text); line-height: 1.15; margin-top: 2px; }
    .lab-kpi-sub { font-size: 12px; color: var(--cy-muted); margin-top: 2px; }
    .lab-kpi-dot { width: 10px; height: 10px; border-radius: 999px; flex-shrink: 0; }

    /* Barra de herramientas y filtros */
    .lab-toolbar {
        background: var(--cy-surface);
        border: 1px solid var(--cy-border);
        border-radius: 10px;
        padding: 12px 16px;
        margin-bottom: 16px;
    }
    .lab-toolbar-row {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
    }
    .lab-search-wrap {
        display: flex;
        align-items: center;
        gap: 8px;
        flex: 1 1 280px;
        max-width: 440px;
    }
    .lab-search-input {
        width: 100%;
        padding: 7px 12px;
        border: 1px solid var(--cy-border-strong);
        border-radius: 7px;
        font-size: 13.5px;
        background: var(--cy-surface);
        color: var(--cy-text);
    }
    .lab-search-input:focus { outline: none; border-color: var(--cy-brand); box-shadow: 0 0 0 2px rgba(31,56,100,0.1); }

    .lab-adv-filters {
        margin-top: 12px;
        padding-top: 12px;
        border-top: 1px solid var(--cy-border);
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
        gap: 10px;
        align-items: end;
    }
    .lab-adv-filters label { display: block; font-size: 12px; font-weight: 600; color: var(--cy-muted); margin-bottom: 4px; }
    .lab-adv-filters input, .lab-adv-filters select {
        width: 100%;
        padding: 7px 10px;
        border: 1px solid var(--cy-border-strong);
        border-radius: 7px;
        font-size: 13px;
        background: var(--cy-surface);
        color: var(--cy-text);
    }

    /* Botones sobrios */
    .lab-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        padding: 7px 13px;
        border-radius: 7px;
        font-size: 13px;
        font-weight: 600;
        text-decoration: none;
        cursor: pointer;
        border: 1px solid var(--cy-border-strong);
        background: var(--cy-surface);
        color: var(--cy-text);
        transition: background-color 0.15s, border-color 0.15s;
        white-space: nowrap;
    }
    .lab-btn:hover { background: var(--cy-bg); border-color: var(--cy-brand); color: var(--cy-brand); }
    .lab-btn-primary { background: var(--cy-brand); border-color: var(--cy-brand); color: #ffffff; }
    .lab-btn-primary:hover { background: var(--cy-brand-hover); border-color: var(--cy-brand-hover); color: #ffffff; }
    .lab-btn-sm { padding: 5px 10px; font-size: 12.5px; }
    .lab-btn-ghost { border-color: transparent; background: transparent; color: var(--cy-brand); padding: 4px 8px; }
    .lab-btn-ghost:hover { background: var(--cy-brand-soft); border-color: transparent; }

    /* Contenedor de tabla principal */
    .lab-card {
        background: var(--cy-surface);
        border: 1px solid var(--cy-border);
        border-radius: 10px;
        overflow: hidden;
        margin-bottom: 16px;
    }
    .lab-table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
    .lab-table thead th {
        background: var(--cy-bg);
        color: var(--cy-muted);
        font-weight: 600;
        font-size: 12px;
        text-transform: uppercase;
        letter-spacing: 0.03em;
        padding: 11px 14px;
        border-bottom: 1px solid var(--cy-border);
        text-align: left;
        white-space: nowrap;
    }
    .lab-table tbody tr.lab-row-main td {
        padding: 13px 14px;
        border-bottom: 1px solid var(--cy-border);
        vertical-align: top;
        color: var(--cy-text);
    }
    .lab-table tbody tr.lab-row-main:hover td { background: #fafbfd; }
    .lab-table tbody tr.lab-row-main.is-vencida td:first-child { box-shadow: inset 3px 0 0 var(--cy-danger); }
    .lab-table tbody tr.lab-row-main.is-hoy td:first-child { box-shadow: inset 3px 0 0 var(--cy-warn); }

    /* Barra de progreso compacta */
    .lab-progress-wrap { min-width: 118px; }
    .lab-progress-track { height: 6px; background: var(--cy-border); border-radius: 999px; overflow: hidden; margin-top: 5px; }
    .lab-progress-bar { height: 100%; background: var(--cy-brand); border-radius: 999px; }
    .lab-progress-bar.is-done { background: var(--cy-ok); }

    /* Botón desplegable de sub-lotes / códigos */
    .lab-expand-btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        margin-top: 6px;
        padding: 4px 10px;
        border-radius: 6px;
        border: 1px solid #cbd5e1;
        background: var(--cy-brand-soft);
        color: var(--cy-brand);
        font-size: 12.5px;
        font-weight: 600;
        cursor: pointer;
    }
    .lab-expand-btn:hover { background: #e2e8f4; }
    .lab-expand-btn .lab-chev { transition: transform 0.15s; font-size: 11px; }
    .lab-expand-btn[aria-expanded="true"] .lab-chev { transform: rotate(180deg); }

    /* Fila inline de sub-lotes */
    tr.lab-sublotes-row td {
        padding: 0 !important;
        background: #f8fafc;
        border-bottom: 1px solid var(--cy-border);
    }
    .lab-sublotes-panel {
        padding: 12px 18px 14px 28px;
        border-left: 3px solid var(--cy-brand);
    }
    .lab-sublotes-head {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
        margin-bottom: 8px;
        font-size: 12.5px;
        color: var(--cy-muted);
    }
    .lab-sublotes-list {
        display: flex;
        flex-direction: column;
        gap: 8px;
    }
    .lab-sublote-item {
        background: var(--cy-surface);
        border: 1px solid var(--cy-border);
        border-radius: 8px;
        padding: 10px 14px;
        display: grid;
        grid-template-columns: minmax(150px, 1.1fr) minmax(150px, 1fr) minmax(200px, 1.4fr) minmax(130px, 0.9fr) auto;
        gap: 12px;
        align-items: center;
    }
    @media (max-width: 1100px) {
        .lab-sublote-item { grid-template-columns: 1fr 1fr; }
    }
    .lab-sublote-item.is-vencida { border-left: 3px solid var(--cy-danger); }
    .lab-sublote-item.is-hoy { border-left: 3px solid var(--cy-warn); }
    .lab-sublote-item.is-proxima { border-left: 3px solid var(--cy-brand); }

    /* Píldoras de códigos de probetas */
    .lab-codigos-box {
        margin-top: 6px;
        display: flex;
        flex-wrap: wrap;
        gap: 4px;
    }
    .lab-codigo-chip {
        display: inline-block;
        padding: 2px 7px;
        border-radius: 4px;
        background: var(--cy-bg);
        border: 1px solid var(--cy-border);
        font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        font-size: 12px;
        font-weight: 600;
        color: var(--cy-brand);
    }

    /* Grupos organizados en Tab 2 (Próximos Ensayos) */
    .lab-group-card {
        background: var(--cy-surface);
        border: 1px solid var(--cy-border);
        border-radius: 10px;
        margin-bottom: 14px;
        overflow: hidden;
    }
    .lab-group-header {
        background: var(--cy-bg);
        border-bottom: 1px solid var(--cy-border);
        padding: 11px 16px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
        cursor: pointer;
        user-select: none;
    }
    .lab-group-header.urg-inmediata { border-left: 4px solid var(--cy-danger); }
    .lab-group-header.urg-semana { border-left: 4px solid var(--cy-brand); }
    .lab-group-header.urg-mes { border-left: 4px solid var(--cy-warn); }
    .lab-group-header.urg-largo { border-left: 4px solid var(--cy-pend); }
    .lab-group-title { font-size: 14px; font-weight: 700; color: var(--cy-text); display: inline-flex; align-items: center; gap: 8px; }
    .lab-group-meta { font-size: 12.5px; color: var(--cy-muted); display: inline-flex; align-items: center; gap: 10px; }

    /* Chips de filtro de edad exacta */
    .lab-age-chips { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
    .lab-age-chip {
        padding: 5px 11px;
        border-radius: 999px;
        border: 1px solid var(--cy-border-strong);
        background: var(--cy-surface);
        color: var(--cy-text);
        font-size: 12.5px;
        font-weight: 600;
        cursor: pointer;
    }
    .lab-age-chip.is-active { background: var(--cy-brand); border-color: var(--cy-brand); color: #ffffff; }

    /* Modal reidentificación */
    .modal-lab { display: none; position: fixed; z-index: 1060; left: 0; top: 0; width: 100%; height: 100%; background: rgba(17, 24, 39, 0.45); }
    .modal-lab-content { background: #ffffff; margin: 5% auto; padding: 24px 28px; border-radius: 10px; width: min(600px, 92vw); border: 1px solid var(--cy-border); }
</style>

<div class="container-fluid px-0 py-0 lab-wrap">
    <!-- Encabezado -->
    <div class="lab-header">
        <div>
            <h1 class="cy-page-title">Portal de Laboratorio (LIMS)</h1>
            <p class="lab-subtitle">Organización por Lotes, Custodia Técnica y Programa de Ensayos bajo ISO/IEC 17025 (Cláusulas 4.1 y 4.2)</p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a href="/Cycsa/publico/laboratorio?tab=<?= htmlspecialchars($tabActiva, ENT_QUOTES, 'UTF-8') ?>" class="lab-btn">
                <i class="fa-solid fa-arrows-rotate"></i> Actualizar
            </a>
        </div>
    </div>

    <!-- Banner ISO/IEC 17025 -->
    <div class="lab-iso-banner">
        <i class="fa-solid fa-user-shield"></i>
        <div>
            <strong>MODO ANÓNIMO CIEGO ISO/IEC 17025:</strong> Los lotes y muestras se gestionan únicamente por su <strong>Hoja RT-FM-60 y código oficial de probeta</strong>. Toda información comercial (clientes, proyectos y O/S) permanece aislada.
        </div>
    </div>

    <?php
        $hcTec = $hojasCampoTecnico ?? [];
        $hcDisp = (int)($hcTec['disponibles'] ?? 0);
        $hcUsad = (int)($hcTec['utilizadas'] ?? 0);
        $hcTecId = (int)($hcTec['id_tecnico'] ?? 0);
        $hcTecNom = (string)($hcTec['tecnico_nombre'] ?? '');
        $hcProx = $hcTec['proxima_hoja'] ?? null;
        $hcTodosTecs = is_array($hcTec['todos_tecnicos'] ?? null) ? $hcTec['todos_tecnicos'] : [];
        $hcPorFmt = is_array($hcTec['por_formato'] ?? null) ? $hcTec['por_formato'] : [];
        $hcUrlActual = '/Cycsa/publico/laboratorio?tab=' . urlencode((string)$tabActiva);
    ?>
    <!-- Panel de Hojas de Campo Disponibles del Técnico en Laboratorio -->
    <div id="panel-hojas-campo-tecnico-lab" style="background: <?= $hcDisp > 0 ? '#f0fdf4' : '#fffbeb' ?>; border: 1px solid <?= $hcDisp > 0 ? '#86efac' : '#fde68a' ?>; border-left: 4px solid <?= $hcDisp > 0 ? '#15803d' : '#d97706' ?>; border-radius: 10px; padding: 12px 16px; margin-bottom: 16px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
        <div style="display: flex; align-items: center; gap: 14px; flex-wrap: wrap;">
            <div style="width: 40px; height: 40px; border-radius: 10px; background: <?= $hcDisp > 0 ? '#dcfce7' : '#fef3c7' ?>; color: <?= $hcDisp > 0 ? '#15803d' : '#b45309' ?>; display: flex; align-items: center; justify-content: center; font-size: 18px; flex-shrink: 0;">
                <i class="fa-solid fa-clipboard-list"></i>
            </div>
            <div>
                <div style="font-size: 13px; font-weight: 800; color: #0f172a; display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                    <span>Hojas de Campo Disponibles<?= $hcTecNom !== '' ? ' · ' . htmlspecialchars($hcTecNom, ENT_QUOTES, 'UTF-8') : '' ?></span>
                    <span style="display: inline-flex; align-items: center; gap: 4px; padding: 2px 10px; border-radius: 999px; font-size: 12.5px; font-weight: 800; background: <?= $hcDisp > 0 ? '#15803d' : '#d97706' ?>; color: #ffffff;">
                        <?= $hcDisp ?> disponible<?= $hcDisp === 1 ? '' : 's' ?>
                    </span>
                    <span style="display: inline-flex; align-items: center; padding: 2px 9px; border-radius: 999px; font-size: 11.5px; font-weight: 700; background: #e2e8f0; color: #334155;">
                        <?= $hcUsad ?> utilizada<?= $hcUsad === 1 ? '' : 's' ?>
                    </span>
                    <?php if (!empty($hcProx)): ?>
                        <span style="display: inline-flex; align-items: center; gap: 4px; padding: 2px 9px; border-radius: 999px; font-size: 11.5px; font-weight: 700; background: #dbeafe; color: #1e40af; font-family: monospace;">
                            Próxima: <?= htmlspecialchars((string)$hcProx['codigo_formato'], ENT_QUOTES, 'UTF-8') ?> #<?= (int)$hcProx['numero'] ?>
                        </span>
                    <?php endif; ?>
                </div>
                <div style="font-size: 12px; color: #475569; margin-top: 3px;">
                    Se descuenta automáticamente <strong>1 hoja</strong> cada vez que terminas de ensayar un lote (sea de 1 o varias muestras).
                    <?php if (!empty($hcPorFmt)): ?>
                        <?php foreach ($hcPorFmt as $pfHc): if ((int)$pfHc['disponibles'] <= 0) continue; ?>
                            &middot; <strong><?= htmlspecialchars((string)$pfHc['codigo_formato'], ENT_QUOTES, 'UTF-8') ?></strong>: <?= (int)$pfHc['disponibles'] ?> disp. (#<?= (int)$pfHc['min_disp'] ?>–#<?= (int)$pfHc['max_disp'] ?>)
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php if (!empty($hcTodosTecs)): ?>
        <form method="POST" action="/Cycsa/publico/laboratorio/seleccionar-tecnico-hojas" style="display: flex; align-items: center; gap: 6px; margin: 0;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="redirect_to" value="<?= htmlspecialchars($hcUrlActual, ENT_QUOTES, 'UTF-8') ?>">
            <label for="sel_tec_hojas_lab" style="font-size: 11.5px; font-weight: 700; color: #334155; white-space: nowrap;">Técnico:</label>
            <select id="sel_tec_hojas_lab" name="id_tecnico" onchange="this.form.submit()" style="font-size: 12px; padding: 4px 8px; border-radius: 6px; border: 1px solid #cbd5e1; background: #ffffff; color: #0f172a; font-weight: 600;">
                <?php foreach ($hcTodosTecs as $tHcOpt): ?>
                    <option value="<?= (int)$tHcOpt['id'] ?>" <?= (int)$tHcOpt['id'] === $hcTecId ? 'selected' : '' ?>>
                        <?= htmlspecialchars((string)$tHcOpt['nombre'], ENT_QUOTES, 'UTF-8') ?> (<?= (int)$tHcOpt['disponibles'] ?> disp.)
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
        <?php endif; ?>
    </div>

    <!-- Mensajes Flash -->
    <?php if (!empty($exito)): ?>
        <div class="cy-note mb-3 d-flex align-items-center gap-2" role="status">
            <span class="cy-pill cy-pill-ok">Listo</span>
            <span><?= htmlspecialchars((string)$exito, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
    <?php endif; ?>
    <?php if (!empty($error)): ?>
        <div class="cy-note mb-3 d-flex align-items-center gap-2" role="alert">
            <span class="cy-pill cy-pill-danger">Aviso</span>
            <span><?= htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
    <?php endif; ?>

    <?php if ($cntDevueltasPendientesLab > 0 && $tabActiva !== 'devueltas'): ?>
        <div style="background:#FEF2F2; border:1px solid #FCA5A5; border-left:4px solid #DC2626; border-radius:8px; padding:11px 16px; margin-bottom:14px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; font-size:13px; color:#991B1B;">
            <div>
                <i class="fa-solid fa-rotate-left me-1"></i>
                <strong>Atención Laboratorio:</strong> Operaciones devolvió <strong><?= $cntDevueltasPendientesLab ?> informe(s)</strong> con muestras reabiertas que deben <strong>volverse a ensayar</strong> antes de reenviarlas a revisión.
            </div>
            <a href="?tab=devueltas" class="lab-btn lab-btn-sm" style="background:#DC2626; border-color:#DC2626; color:#FFFFFF;">
                <i class="fa-solid fa-flask-vial"></i> Ver Devueltas para Re-ensayo (<?= $cntDevueltasPendientesLab ?>)
            </a>
        </div>
    <?php endif; ?>

    <!-- Pestañas Principales -->
    <div class="lab-tabs-nav" role="tablist">
        <a href="?tab=bandeja" class="lab-tab-link <?= $tabActiva === 'bandeja' ? 'active' : '' ?>" role="tab" aria-selected="<?= $tabActiva === 'bandeja' ? 'true' : 'false' ?>">
            <i class="fa-solid fa-layer-group"></i>
            <span>1. Muestras Nuevas y Hoja Relacionada</span>
            <span class="lab-tab-count"><?= count($muestras) ?></span>
        </a>
        <a href="?tab=programadas&periodo=<?= urlencode((string)$periodoLabActivo) ?>" class="lab-tab-link <?= $tabActiva === 'programadas' ? 'active' : '' ?>" role="tab" aria-selected="<?= $tabActiva === 'programadas' ? 'true' : 'false' ?>">
            <i class="fa-solid fa-calendar-check"></i>
            <span>2. Próximos Ensayos · Por Fecha y RT-FM-60</span>
            <span class="lab-tab-count"><?= (int)($conteosPeriodosLab['todos'] ?? count($lotesProximosLab)) ?></span>
        </a>
        <a href="?tab=devueltas" class="lab-tab-link <?= $tabActiva === 'devueltas' ? 'active' : '' ?>" role="tab" aria-selected="<?= $tabActiva === 'devueltas' ? 'true' : 'false' ?>">
            <i class="fa-solid fa-rotate-left"></i>
            <span>3. Devueltas para Re-ensayo</span>
            <span class="lab-tab-count" <?= $cntDevueltasPendientesLab > 0 ? 'style="background:#DC2626; color:#FFFFFF;"' : '' ?>><?= $cntDevueltasPendientesLab ?></span>
        </a>
    </div>

    <!-- =========================================================================
         PESTAÑA 1: MUESTRAS NUEVAS Y HOJA RELACIONADA (LOTES + SUB-LOTES EXPANDIBLES)
         ========================================================================= -->
    <?php if ($tabActiva === 'bandeja'): ?>

        <!-- KPIs Accionables -->
        <div class="lab-kpi-grid">
            <a href="/Cycsa/publico/laboratorio?tab=bandeja" class="lab-kpi-card <?= (empty($filtros['rotura_hoy']) && empty($filtros['vencidas']) && empty($filtros['incluir_cerradas'])) ? 'is-selected' : '' ?>">
                <div>
                    <div class="lab-kpi-label">Lotes en Bandeja</div>
                    <div class="lab-kpi-val"><?= (int)$resumenLotes['total_lotes'] ?></div>
                    <div class="lab-kpi-sub"><?= (int)$resumenLotes['probetas_ensayadas'] ?>/<?= (int)$resumenLotes['total_probetas'] ?> probetas ensayadas · <?= (int)$kpis['total'] ?> reg.</div>
                </div>
                <span class="lab-kpi-dot" style="background: var(--cy-brand);"></span>
            </a>
            <a href="?tab=bandeja&rotura_hoy=1" class="lab-kpi-card <?= !empty($filtros['rotura_hoy']) ? 'is-selected' : '' ?>">
                <div>
                    <div class="lab-kpi-label">Programados Hoy</div>
                    <div class="lab-kpi-val" style="color: var(--cy-warn);"><?= (int)$kpis['rotura_hoy'] ?></div>
                    <div class="lab-kpi-sub">Muestras con rotura hoy</div>
                </div>
                <span class="lab-kpi-dot" style="background: var(--cy-warn);"></span>
            </a>
            <a href="?tab=bandeja&vencidas=1" class="lab-kpi-card <?= !empty($filtros['vencidas']) ? 'is-selected' : '' ?>">
                <div>
                    <div class="lab-kpi-label">Probetas Vencidas</div>
                    <div class="lab-kpi-val" style="color: var(--cy-danger);"><?= (int)$kpis['vencidas'] ?></div>
                    <div class="lab-kpi-sub">Requieren atención inmediata</div>
                </div>
                <span class="lab-kpi-dot" style="background: var(--cy-danger);"></span>
            </a>
            <a href="?tab=programadas&periodo=7" class="lab-kpi-card">
                <div>
                    <div class="lab-kpi-label">Lotes FM-60 (7 días)</div>
                    <div class="lab-kpi-val" style="color: var(--cy-ok);"><?= (int)($conteosPeriodosLab['7'] ?? 0) ?></div>
                    <div class="lab-kpi-sub"><?= (int)($muestrasPorPeriodoLab['7'] ?? 0) ?> muestra(s) · <?= (int)($conteosPeriodosLab['todos'] ?? 0) ?> total</div>
                </div>
                <span class="lab-kpi-dot" style="background: var(--cy-ok);"></span>
            </a>
        </div>

        <!-- Toolbar unificada de Bandeja -->
        <form method="GET" action="/Cycsa/publico/laboratorio" class="lab-toolbar" id="form-filtros-lab-bandeja">
            <input type="hidden" name="tab" value="bandeja">
            <div class="lab-toolbar-row">
                <div class="btn-group cy-seg" role="group" aria-label="Filtros rápidos de lotes">
                    <a href="/Cycsa/publico/laboratorio?tab=bandeja" class="btn <?= (empty($filtros['rotura_hoy']) && empty($filtros['vencidas']) && empty($filtros['incluir_cerradas'])) ? 'is-active' : '' ?>">
                        Activos (<?= count($muestras) ?>)
                    </a>
                    <a href="?tab=bandeja&rotura_hoy=1" class="btn <?= !empty($filtros['rotura_hoy']) ? 'is-active' : '' ?>">
                        Hoy (<?= (int)$kpis['rotura_hoy'] ?>)
                    </a>
                    <a href="?tab=bandeja&vencidas=1" class="btn <?= !empty($filtros['vencidas']) ? 'is-active' : '' ?>">
                        Vencidas (<?= (int)$kpis['vencidas'] ?>)
                    </a>
                    <a href="?tab=bandeja&incluir_cerradas=<?= empty($filtros['incluir_cerradas']) ? '1' : '0' ?>" class="btn <?= !empty($filtros['incluir_cerradas']) ? 'is-active' : '' ?>">
                        Cerradas
                    </a>
                </div>

                <div class="lab-search-wrap">
                    <input type="text" id="lab-busqueda-rapida" name="busqueda" class="lab-search-input" placeholder="Buscar RT-FM-60, código MC/MS, ensayo, material..." value="<?= htmlspecialchars((string)($filtros['busqueda'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" autocomplete="off">
                    <button type="submit" class="lab-btn lab-btn-primary lab-btn-sm">
                        <i class="fa-solid fa-magnifying-glass"></i> Buscar
                    </button>
                </div>

                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <button type="button" class="lab-btn lab-btn-sm" id="btn-toggle-todos-sublotes" onclick="toggleTodosSublotesBandeja()">
                        <i class="fa-solid fa-layer-group"></i> <span><?= $autoExpandirSublotes ? 'Contraer sub-lotes' : 'Expandir sub-lotes' ?></span>
                    </button>
                    <button type="button" class="lab-btn lab-btn-sm" onclick="toggleFiltrosAvanzadosLab()" id="btn-filtros-avanzados-lab">
                        <i class="fa-solid fa-sliders"></i> Filtros<?= $hayFiltrosAvanzados ? ' •' : '' ?>
                    </button>
                    <?php if (!empty($filtros['busqueda']) || $hayFiltrosAvanzados || !empty($filtros['rotura_hoy']) || !empty($filtros['vencidas'])): ?>
                        <a href="/Cycsa/publico/laboratorio?tab=bandeja" class="lab-btn lab-btn-sm" title="Limpiar filtros">
                            <i class="fa-solid fa-xmark"></i> Limpiar
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Filtros Avanzados (colapsables) -->
            <div class="lab-adv-filters" id="panel-filtros-avanzados-lab" style="display: <?= $hayFiltrosAvanzados ? 'grid' : 'none' ?>;">
                <div>
                    <label>Estado del Plan</label>
                    <select name="estado">
                        <option value="">-- Todos los Estados --</option>
                        <option value="Registrado" <?= ($filtros['estado'] ?? '') === 'Registrado' ? 'selected' : '' ?>>Registrado</option>
                        <option value="activo" <?= ($filtros['estado'] ?? '') === 'activo' ? 'selected' : '' ?>>Plan Activo</option>
                        <option value="cerrado" <?= ($filtros['estado'] ?? '') === 'cerrado' ? 'selected' : '' ?>>Plan Cerrado / Concluido</option>
                    </select>
                </div>
                <div>
                    <label>Tipo de Ensayo / Norma</label>
                    <input type="text" name="tipo_ensayo" placeholder="Ej. Compresión, ASTM C39..." value="<?= htmlspecialchars((string)($filtros['tipo_ensayo'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div>
                    <label>Fecha Desde</label>
                    <input type="date" name="fecha_desde" value="<?= htmlspecialchars((string)($filtros['fecha_desde'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div>
                    <label>Fecha Hasta</label>
                    <input type="date" name="fecha_hasta" value="<?= htmlspecialchars((string)($filtros['fecha_hasta'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div>
                    <button type="submit" class="lab-btn lab-btn-primary w-100">
                        <i class="fa-solid fa-filter"></i> Aplicar Filtros
                    </button>
                </div>
            </div>
        </form>

        <!-- Tabla Maestra Reorganizada por Lotes y Sub-lotes -->
        <div class="lab-card" id="tabla-bandeja-lotes-card">
            <div style="overflow-x: auto;">
                <table class="lab-table" id="tabla-bandeja-lotes">
                    <thead>
                        <tr>
                            <th>Hoja Relacionada y Lote</th>
                            <th>Ensayo / Material</th>
                            <th>Avance</th>
                            <th>Próximo Ensayo</th>
                            <th>Estado</th>
                            <th style="text-align: right;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($muestras as $idxM => $m):
                            $hidFilaLab = (int)($m['id_hoja'] ?? 0);
                            $detFilaLab = (int)($m['id_detalle_cotizacion'] ?? 0);
                            $esLoteConsolidado = !empty($m['es_lote']) && count($m['muestras_items'] ?? []) > 1;
                            $esReplicaCr = !empty($m['is_qa_qc']) || ($m['replica_codigo'] ?? '') === '-CR' || str_ends_with((string)($m['codigo_lab'] ?? ''), '-CR');
                            $sublotesFila = $resolverSublotesFila($m);
                            $cantSublotes = count($sublotesFila);
                            $totalEsp = max(0, (int)($m['total_especimenes'] ?? 0));
                            $ensayadosEsp = max(0, (int)($m['especimenes_ensayados'] ?? 0));
                            $pctAvance = $totalEsp > 0 ? min(100, (int)round(($ensayadosEsp / $totalEsp) * 100)) : 0;

                            $labelEnsayo = !empty($m['plantilla_nombre'])
                                ? (string)$m['plantilla_nombre']
                                : (!empty($m['producto_nombre']) ? (string)$m['producto_nombre'] : 'Sin Plantilla');
                            $labelNorma = !empty($m['norma_referencia'])
                                ? (string)$m['norma_referencia']
                                : (!empty($m['producto_norma']) ? (string)$m['producto_norma'] : '');

                            $urlHojaCompleta = $hidFilaLab > 0
                                ? ('/Cycsa/publico/laboratorio/detalle-lote?id_hoja=' . $hidFilaLab . ($detFilaLab > 0 ? '&id_detalle=' . $detFilaLab : ''))
                                : ('/Cycsa/publico/laboratorio/detalle-muestra?muestra_id=' . (int)$m['muestra_id']);

                            $urlFm60Principal = !empty($sublotesFila)
                                ? (string)$sublotesFila[0]['url_fm60']
                                : ('/Cycsa/publico/laboratorio/imprimir-solicitud?muestra_id=' . (int)$m['muestra_id'] . ($hidFilaLab > 0 ? '&id_hoja=' . $hidFilaLab : ''));

                            $regLabel = !empty($m['hoja_numero_registro'])
                                ? ('Reg. ' . (string)$m['hoja_numero_registro'])
                                : ($hidFilaLab > 0 ? ('#' . $hidFilaLab) : '');

                            $codigosFilaLista = array_values(array_map('strval', $m['codigos_lote'] ?? [(string)($m['codigo_lab'] ?? '')]));
                            $textoBusquedaFila = mb_strtolower(
                                trim(
                                    $regLabel . ' ' . (string)($m['codigo_rango'] ?? $m['codigo_lab'] ?? '')
                                    . ' ' . implode(' ', $codigosFilaLista)
                                    . ' ' . (string)($m['material_descripcion'] ?? '')
                                    . ' ' . $labelEnsayo . ' ' . $labelNorma
                                ),
                                'UTF-8'
                            );

                            $claseUrgFila = !empty($m['es_vencida']) ? 'is-vencida' : (!empty($m['es_hoy']) ? 'is-hoy' : '');
                            $rowKey = 'lote-row-' . $idxM;
                            $resumenEdadesChips = [];
                            foreach ($sublotesFila as $slC) {
                                $resumenEdadesChips[] = !empty($slC['edad_dias']) ? ((int)$slC['edad_dias'] . 'd') : date('d/m', strtotime((string)$slC['fecha_ensayo']));
                            }
                            $resumenEdadesChips = array_values(array_unique($resumenEdadesChips));
                        ?>
                        <tr class="lab-row-main <?= $claseUrgFila ?>" data-row-key="<?= $rowKey ?>" data-search="<?= htmlspecialchars($textoBusquedaFila, ENT_QUOTES, 'UTF-8') ?>">
                            <!-- 1. Hoja Relacionada y Lote -->
                            <td>
                                <div class="d-flex align-items-center flex-wrap gap-2">
                                    <?php if ($hidFilaLab > 0): ?>
                                        <a href="<?= htmlspecialchars($urlHojaCompleta, ENT_QUOTES, 'UTF-8') ?>" style="font-weight: 700; color: var(--cy-brand); text-decoration: none; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 13.5px;">
                                            RT-FM-60 · <?= htmlspecialchars($regLabel, ENT_QUOTES, 'UTF-8') ?>
                                        </a>
                                    <?php else: ?>
                                        <span style="font-weight: 700; color: var(--cy-brand); font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;">
                                            <?= htmlspecialchars((string)$m['codigo_lab'], ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    <?php endif; ?>

                                    <?php if ($esLoteConsolidado): ?>
                                        <span class="cy-pill cy-pill-pend" style="font-weight: 600;">
                                            Lote (<?= count($m['muestras_items']) ?> probetas)
                                        </span>
                                    <?php elseif ($esReplicaCr): ?>
                                        <span class="cy-pill cy-pill-warn">Réplica CR</span>
                                    <?php endif; ?>

                                    <?php if (!empty($m['es_nueva'])): ?>
                                        <span class="cy-pill cy-pill-ok">Nueva</span>
                                    <?php endif; ?>
                                </div>

                                <div style="margin-top: 4px; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 13px; color: var(--cy-text); font-weight: 600;">
                                    <?= htmlspecialchars((string)($esLoteConsolidado ? ($m['codigo_rango'] ?? $m['codigo_lab']) : $m['codigo_lab']), ENT_QUOTES, 'UTF-8') ?>
                                    <?php if ($hidFilaLab > 0): ?>
                                        <span style="font-family: inherit; font-weight: 400; color: var(--cy-muted); font-size: 12.5px;">· RT-FM-13 <?= htmlspecialchars($regLabel, ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php elseif (!empty($m['codigo_campo']) && $m['codigo_campo'] !== $m['codigo_lab']): ?>
                                        <span style="font-family: inherit; font-weight: 400; color: var(--cy-muted); font-size: 12.5px;">· Campo: <?= htmlspecialchars((string)$m['codigo_campo'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php endif; ?>
                                </div>

                                <?php if ($cantSublotes > 0): ?>
                                    <button type="button"
                                            class="lab-expand-btn btn-toggle-sublote-item"
                                            data-target="sublotes-<?= $rowKey ?>"
                                            aria-expanded="<?= $autoExpandirSublotes ? 'true' : 'false' ?>"
                                            onclick="toggleSubloteFila('sublotes-<?= $rowKey ?>', this)">
                                        <i class="fa-solid fa-layer-group"></i>
                                        <span><?= $cantSublotes ?> sub-lote<?= $cantSublotes === 1 ? '' : 's' ?> programado<?= $cantSublotes === 1 ? '' : 's' ?><?= !empty($resumenEdadesChips) ? (' (' . htmlspecialchars(implode(' · ', $resumenEdadesChips), ENT_QUOTES, 'UTF-8') . ')') : '' ?></span>
                                        <i class="fa-solid fa-chevron-down lab-chev"></i>
                                    </button>
                                <?php elseif ($esLoteConsolidado): ?>
                                    <button type="button"
                                            class="lab-expand-btn"
                                            aria-expanded="false"
                                            onclick="toggleCodigosInline('cods-<?= $rowKey ?>', this)">
                                        <i class="fa-solid fa-cubes"></i>
                                        <span>Ver <?= count($codigosFilaLista) ?> códigos</span>
                                        <i class="fa-solid fa-chevron-down lab-chev"></i>
                                    </button>
                                    <div id="cods-<?= $rowKey ?>" class="lab-codigos-box" style="display: none;">
                                        <?php foreach ($codigosFilaLista as $codSingle): ?>
                                            <span class="lab-codigo-chip"><?= htmlspecialchars($codSingle, ENT_QUOTES, 'UTF-8') ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </td>

                            <!-- 2. Ensayo / Material -->
                            <td>
                                <div class="cy-assay-name" style="font-weight: 600;"><?= htmlspecialchars($labelEnsayo, ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="cy-meta">
                                    <?= htmlspecialchars((string)($m['material_descripcion'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                    <?php if ($labelNorma !== ''): ?>
                                        · <?= htmlspecialchars($labelNorma, ENT_QUOTES, 'UTF-8') ?>
                                    <?php endif; ?>
                                    <?php if (!empty($m['diseno_resistencia'])): ?>
                                        · f'c <?= htmlspecialchars((string)$m['diseno_resistencia'], ENT_QUOTES, 'UTF-8') ?>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <!-- 3. Avance -->
                            <td>
                                <div class="lab-progress-wrap">
                                    <div class="d-flex justify-content-between align-items-baseline" style="font-size: 13px;">
                                        <strong><?= $ensayadosEsp ?> / <?= $totalEsp ?></strong>
                                        <span class="cy-meta"><?= $pctAvance ?>%</span>
                                    </div>
                                    <div class="lab-progress-track">
                                        <div class="lab-progress-bar <?= ($totalEsp > 0 && $ensayadosEsp >= $totalEsp) ? 'is-done' : '' ?>" style="width: <?= $pctAvance ?>%;"></div>
                                    </div>
                                </div>
                            </td>

                            <!-- 4. Próximo Ensayo -->
                            <td style="white-space: nowrap;">
                                <?php if (!empty($m['proxima_rotura'])): ?>
                                    <div class="d-flex align-items-center gap-2 flex-wrap">
                                        <strong><?= htmlspecialchars(date('d/m/Y', strtotime((string)$m['proxima_rotura'])), ENT_QUOTES, 'UTF-8') ?></strong>
                                        <?php if (!empty($m['es_vencida'])): ?>
                                            <span class="cy-pill cy-pill-danger">Vencida</span>
                                        <?php elseif (!empty($m['es_hoy'])): ?>
                                            <span class="cy-pill cy-pill-warn">Hoy</span>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="cy-meta">Sin programar</span>
                                <?php endif; ?>
                                <?php if (!empty($m['fecha_moldeo'])): ?>
                                    <div class="cy-meta" style="margin-top: 2px;">Moldeo: <?= htmlspecialchars(date('d/m/Y', strtotime((string)$m['fecha_moldeo'])), ENT_QUOTES, 'UTF-8') ?></div>
                                <?php endif; ?>
                            </td>

                            <!-- 5. Estado -->
                            <td style="white-space: nowrap;">
                                <?php if (($m['estado_plan'] ?? '') === 'activo'): ?>
                                    <span class="cy-pill cy-pill-ok">Plan Activo</span>
                                <?php elseif (($m['estado_plan'] ?? '') === 'cerrado'): ?>
                                    <span class="cy-pill cy-pill-pend">Cerrado</span>
                                <?php else: ?>
                                    <span class="cy-pill cy-pill-warn">En Curado</span>
                                <?php endif; ?>
                            </td>

                            <!-- 6. Acciones -->
                            <td style="text-align: right; white-space: nowrap;">
                                <div class="d-inline-flex align-items-center gap-2 flex-wrap justify-content-end">
                                    <a href="<?= htmlspecialchars($urlFm60Principal, ENT_QUOTES, 'UTF-8') ?>" target="_blank" class="lab-btn lab-btn-sm" title="Imprimir Hoja RT-FM-60">
                                        <i class="fa-solid fa-file-pdf"></i> Hoja RT-FM-60
                                    </a>
                                    <?php if ($hidFilaLab > 0): ?>
                                        <a href="<?= htmlspecialchars($urlHojaCompleta, ENT_QUOTES, 'UTF-8') ?>" class="lab-btn lab-btn-primary lab-btn-sm" title="Capturar y Ensayar Lote completo">
                                            <i class="fa-solid fa-hammer"></i> Ensayar Lote
                                        </a>
                                    <?php else: ?>
                                        <a href="<?= htmlspecialchars($urlHojaCompleta, ENT_QUOTES, 'UTF-8') ?>" class="lab-btn lab-btn-primary lab-btn-sm" title="Capturar y ensayar muestra">
                                            <i class="fa-solid fa-hammer"></i> Capturar Muestra
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($puedeReidentificar && !$esLoteConsolidado): ?>
                                        <button type="button" class="lab-btn lab-btn-sm" onclick="abrirModalReidentificar('<?= htmlspecialchars((string)$m['codigo_lab'], ENT_QUOTES, 'UTF-8') ?>', <?= (int)$m['muestra_id'] ?>)" title="Reidentificación auditada bajo ISO 17025">
                                            <i class="fa-solid fa-shield-halved"></i> Reidentificar
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>

                        <?php if ($cantSublotes > 0): ?>
                        <tr class="lab-sublotes-row" id="sublotes-<?= $rowKey ?>" data-parent-key="<?= $rowKey ?>" style="display: <?= $autoExpandirSublotes ? 'table-row' : 'none' ?>;">
                            <td colspan="6">
                                <div class="lab-sublotes-panel">
                                    <div class="lab-sublotes-head">
                                        <span><strong>Sub-lotes organizados por fecha y edad</strong> — cada sub-lote abre solo sus probetas y su hoja RT-FM-60 individual.</span>
                                        <a href="<?= htmlspecialchars($urlHojaCompleta . '&todos=1', ENT_QUOTES, 'UTF-8') ?>" class="lab-btn lab-btn-ghost lab-btn-sm">
                                            Ver hoja completa (<?= (int)($m['total_muestras_lote'] ?? count($codigosFilaLista)) ?>)
                                        </a>
                                    </div>
                                    <div class="lab-sublotes-list">
                                        <?php foreach ($sublotesFila as $idxSl => $sl):
                                            $urgSl = (string)($sl['urgencia'] ?? 'programada');
                                            $clsItemSl = $urgSl === 'vencida' ? 'is-vencida' : ($urgSl === 'hoy' ? 'is-hoy' : ($urgSl === 'proxima' ? 'is-proxima' : ''));
                                            $pillUrgSl = $urgSl === 'vencida' ? 'cy-pill-danger' : (($urgSl === 'hoy' || $urgSl === 'proxima') ? 'cy-pill-warn' : 'cy-pill-pend');
                                            $capSl = $resolverPillCapturaLab((string)($sl['estado_captura'] ?? 'pendiente'));
                                            $edadSl = (int)($sl['edad_dias'] ?? 0);
                                            $tolSl = $edadSl > 0 ? $resolverTolAstmDash($edadSl, null) : '';
                                            $codsSl = $sl['codigos_muestras'] ?? [];
                                            $slCodId = 'sl-cods-' . $rowKey . '-' . $idxSl;
                                        ?>
                                        <div class="lab-sublote-item <?= $clsItemSl ?>">
                                            <div>
                                                <div style="font-weight: 700; color: var(--cy-brand); font-size: 13.5px;">
                                                    Lote <?= (int)$sl['lote_indice_hoja'] ?>/<?= (int)$sl['total_lotes_hoja'] ?>
                                                    · <?= $edadSl > 0 ? ($edadSl . ' días') : 'Programada' ?>
                                                    <?php if ((int)($sl['total_partes'] ?? 1) > 1): ?>
                                                        <span class="cy-meta">(Parte <?= (int)$sl['lote_parte'] ?>/<?= (int)$sl['total_partes'] ?>)</span>
                                                    <?php endif; ?>
                                                </div>
                                                <?php if ($tolSl !== ''): ?>
                                                    <div class="cy-meta">Tolerancia ASTM: &plusmn; <?= htmlspecialchars($tolSl, ENT_QUOTES, 'UTF-8') ?> hrs</div>
                                                <?php endif; ?>
                                            </div>

                                            <div>
                                                <div class="d-flex align-items-center gap-2 flex-wrap">
                                                    <strong><?= htmlspecialchars(date('d/m/Y', strtotime((string)$sl['fecha_ensayo'])), ENT_QUOTES, 'UTF-8') ?></strong>
                                                    <span class="cy-pill <?= $pillUrgSl ?>"><?= htmlspecialchars((string)$sl['etiqueta_urgencia'], ENT_QUOTES, 'UTF-8') ?></span>
                                                </div>
                                            </div>

                                            <div>
                                                <div style="font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 13px; font-weight: 600; color: var(--cy-text);">
                                                    <?= (int)$sl['cantidad_muestras'] ?> probeta<?= (int)$sl['cantidad_muestras'] === 1 ? '' : 's' ?>
                                                    · <?= htmlspecialchars((string)$sl['codigo_rango'], ENT_QUOTES, 'UTF-8') ?>
                                                </div>
                                                <?php if (count($codsSl) > 1): ?>
                                                    <button type="button" class="lab-btn lab-btn-ghost lab-btn-sm" style="padding: 2px 4px; margin-top: 2px; font-size: 12px;" onclick="toggleCodigosInline('<?= $slCodId ?>', this)">
                                                        <span>Ver códigos (<?= count($codsSl) ?>)</span>
                                                    </button>
                                                    <div id="<?= $slCodId ?>" class="lab-codigos-box" style="display: none;">
                                                        <?php foreach ($codsSl as $cs): ?>
                                                            <span class="lab-codigo-chip"><?= htmlspecialchars((string)$cs, ENT_QUOTES, 'UTF-8') ?></span>
                                                        <?php endforeach; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>

                                            <div>
                                                <span class="cy-pill <?= $capSl['clase'] ?>"><?= htmlspecialchars($capSl['texto'], ENT_QUOTES, 'UTF-8') ?></span>
                                                <div class="cy-meta" style="margin-top: 3px;"><?= (int)($sl['ensayados_lote'] ?? 0) ?>/<?= (int)$sl['cantidad_muestras'] ?> ensayadas</div>
                                            </div>

                                            <div class="d-flex align-items-center gap-2 justify-content-end flex-wrap">
                                                <a href="<?= htmlspecialchars((string)$sl['url_fm60'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" class="lab-btn lab-btn-sm" title="Imprimir RT-FM-60 individual de este sub-lote">
                                                    <i class="fa-solid fa-file-pdf"></i> RT-FM-60
                                                </a>
                                                <a href="<?= htmlspecialchars((string)$sl['url_laboratorio'], ENT_QUOTES, 'UTF-8') ?>" class="lab-btn lab-btn-primary lab-btn-sm" title="Abrir únicamente las muestras de este sub-lote">
                                                    <i class="fa-solid fa-hammer"></i> Ensayar Sub-lote
                                                </a>
                                            </div>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        <?php endif; ?>
                        <?php endforeach; ?>

                        <?php if (empty($muestras)): ?>
                        <tr id="fila-vacia-bandeja-lab">
                            <td colspan="6" style="text-align: center; padding: 44px 20px; color: var(--cy-muted);">
                                <i class="fa-solid fa-inbox" style="font-size: 28px; color: var(--cy-border-strong); display: block; margin-bottom: 10px;"></i>
                                No se encontraron lotes en la bandeja con los filtros seleccionados.
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    <!-- =========================================================================
         PESTAÑA 2: PRÓXIMOS ENSAYOS · LOTES FM-60 (4 MODOS DE ORGANIZACIÓN)
         ========================================================================= -->
    <?php elseif ($tabActiva === 'programadas'): ?>

        <?php
        $periodosLabUi = [
            'vencidas' => 'Vencidas / Hoy',
            '7' => '7 días',
            '14' => '14 días',
            '28' => '28 días',
            '56' => '56 días',
            'todos' => 'Todas',
        ];
        ?>

        <!-- Barra de Períodos + Modos de Organización -->
        <div class="lab-toolbar" id="lab-prog-toolbar">
            <div class="lab-toolbar-row" style="margin-bottom: 12px;">
                <div>
                    <div style="font-size: 15px; font-weight: 700; color: var(--cy-brand);">
                        <i class="fa-solid fa-calendar-check me-1"></i> Centro de Organización de Lotes Próximos · RT-FM-60
                    </div>
                    <div class="cy-meta">Organiza los lotes programados por urgencia, hoja RT-FM-60, edad de ensayo o lista cronológica.</div>
                </div>

                <div class="btn-group cy-seg" role="group" aria-label="Ventana de tiempo de lotes">
                    <?php foreach ($periodosLabUi as $pK => $pLbl):
                        $esPActLab = ((string)$periodoLabActivo === (string)$pK);
                        $cntLotesP = (int)($conteosPeriodosLab[$pK] ?? 0);
                        $cntMuestrasP = (int)($muestrasPorPeriodoLab[$pK] ?? 0);
                    ?>
                        <a href="?tab=programadas&periodo=<?= urlencode($pK) ?>" class="btn <?= $esPActLab ? 'is-active' : '' ?>" title="<?= $cntLotesP ?> lote(s) · <?= $cntMuestrasP ?> muestra(s)">
                            <?= htmlspecialchars($pLbl, ENT_QUOTES, 'UTF-8') ?> (<?= $cntLotesP ?>)
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="lab-toolbar-row" style="padding-top: 12px; border-top: 1px solid var(--cy-border);">
                <!-- Selector de Agrupación -->
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="cy-meta" style="font-weight: 600;">Organizar por:</span>
                    <div class="btn-group cy-seg" role="group" aria-label="Modo de agrupación de lotes" id="lab-prog-group-switch">
                        <button type="button" class="btn is-active" data-group-mode="fecha" onclick="cambiarModoAgrupacionLab('fecha')">Fecha (Mismo Día)</button>
                        <button type="button" class="btn" data-group-mode="urgencia" onclick="cambiarModoAgrupacionLab('urgencia')">Urgencia</button>
                        <button type="button" class="btn" data-group-mode="hoja" onclick="cambiarModoAgrupacionLab('hoja')">Hoja RT-FM-60</button>
                        <button type="button" class="btn" data-group-mode="edad" onclick="cambiarModoAgrupacionLab('edad')">Edad</button>
                        <button type="button" class="btn" data-group-mode="lista" onclick="cambiarModoAgrupacionLab('lista')">Lista plana</button>
                    </div>
                </div>

                <!-- Filtro rápido por Edad exacta -->
                <?php if (!empty($edadesPresentesProg)): ?>
                <div class="lab-age-chips" id="lab-prog-age-chips">
                    <button type="button" class="lab-age-chip is-active" data-age-filter="todas" onclick="filtrarEdadExactaLab('todas', this)">Todas edades</button>
                    <?php foreach (array_keys($edadesPresentesProg) as $edOpt): ?>
                        <button type="button" class="lab-age-chip" data-age-filter="<?= (int)$edOpt ?>" onclick="filtrarEdadExactaLab('<?= (int)$edOpt ?>', this)"><?= (int)$edOpt ?>d</button>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <!-- Buscador instantáneo -->
                <div class="lab-search-wrap" style="max-width: 340px;">
                    <input type="text" id="lab-prog-search" class="lab-search-input" placeholder="Filtrar por Reg. XX, código MC/MS, ensayo..." oninput="renderizarLotesProgramadosLab()" autocomplete="off">
                </div>
            </div>

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2" style="margin-top: 10px;">
                <span id="lab-prog-resumen" class="cy-meta">
                    Mostrando <?= count($lotesProximosLab) ?> lote(s) · <?= (int)($muestrasPorPeriodoLab[$periodoLabActivo] ?? 0) ?> probeta(s) en la ventana seleccionada.
                </span>
                <span class="cy-meta">Modo Ciego ISO/IEC 17025 · Máx. 12 muestras por RT-FM-60</span>
            </div>
        </div>

        <!-- Contenedor dinámico renderizado por modo de agrupación (con fallback SSR limpio) -->
        <div id="lab-prog-contenedor">
            <?php if (empty($lotesProximosLab)): ?>
                <div class="lab-card" style="padding: 44px 20px; text-align: center; color: var(--cy-muted);">
                    <i class="fa-solid fa-calendar-xmark" style="font-size: 28px; color: var(--cy-border-strong); display: block; margin-bottom: 10px;"></i>
                    No hay lotes próximos a ensayar en el período seleccionado (<?= htmlspecialchars($periodosLabUi[$periodoLabActivo] ?? ($periodoLabActivo . ' días'), ENT_QUOTES, 'UTF-8') ?>).
                </div>
            <?php else: ?>
                <div class="lab-card">
                    <div style="overflow-x: auto;">
                        <table class="lab-table">
                            <thead>
                                <tr>
                                    <th>Fecha / Edad</th>
                                    <th>Lote RT-FM-60</th>
                                    <th>Ensayo / Norma</th>
                                    <th>Probetas del Lote</th>
                                    <th>Estado Técnico</th>
                                    <th style="text-align: right;">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($lotesProximosLab as $ltLab):
                                    $urgLab = (string)($ltLab['urgencia'] ?? 'programada');
                                    $pillUrg = $urgLab === 'vencida' ? 'cy-pill-danger' : (($urgLab === 'hoy' || $urgLab === 'proxima') ? 'cy-pill-warn' : 'cy-pill-pend');
                                    $capInfo = $resolverPillCapturaLab((string)($ltLab['estado_captura'] ?? 'pendiente'));
                                ?>
                                <tr class="lab-row-main <?= $urgLab === 'vencida' ? 'is-vencida' : ($urgLab === 'hoy' ? 'is-hoy' : '') ?>">
                                    <td style="white-space: nowrap;">
                                        <strong><?= htmlspecialchars(date('d/m/Y', strtotime((string)$ltLab['fecha_ensayo'])), ENT_QUOTES, 'UTF-8') ?></strong>
                                        <span class="cy-pill <?= $pillUrg ?> ms-1"><?= htmlspecialchars((string)$ltLab['etiqueta_urgencia'], ENT_QUOTES, 'UTF-8') ?></span>
                                        <?php if (!empty($ltLab['edad_dias'])): ?>
                                            <div class="cy-meta">Edad: <?= (int)$ltLab['edad_dias'] ?> días · &plusmn; <?= htmlspecialchars($resolverTolAstmDash((int)$ltLab['edad_dias'], null), ENT_QUOTES, 'UTF-8') ?> hrs</div>
                                        <?php endif; ?>
                                    </td>
                                    <td style="font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-weight: 700; color: var(--cy-brand);">
                                        RT-FM-60 · Reg. <?= htmlspecialchars((string)$ltLab['numero_registro'], ENT_QUOTES, 'UTF-8') ?>
                                        <div class="cy-meta" style="font-family: inherit;">Lote <?= (int)$ltLab['lote_indice_hoja'] ?>/<?= (int)$ltLab['total_lotes_hoja'] ?></div>
                                    </td>
                                    <td>
                                        <div class="cy-assay-name" style="font-weight: 600;"><?= htmlspecialchars((string)$ltLab['nombre_ensayo'], ENT_QUOTES, 'UTF-8') ?></div>
                                        <?php if (!empty($ltLab['norma_astm'])): ?>
                                            <div class="cy-meta"><?= htmlspecialchars((string)$ltLab['norma_astm'], ENT_QUOTES, 'UTF-8') ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div style="font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-weight: 600;">
                                            <?= (int)$ltLab['cantidad_muestras'] ?> muestra(s) · <?= htmlspecialchars((string)$ltLab['codigo_rango'], ENT_QUOTES, 'UTF-8') ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="cy-pill <?= $capInfo['clase'] ?>"><?= htmlspecialchars($capInfo['texto'], ENT_QUOTES, 'UTF-8') ?></span>
                                    </td>
                                    <td style="text-align: right; white-space: nowrap;">
                                        <a href="<?= htmlspecialchars((string)$ltLab['url_fm60'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" class="lab-btn lab-btn-sm">
                                            <i class="fa-solid fa-file-pdf"></i> RT-FM-60 Lote
                                        </a>
                                        <a href="<?= htmlspecialchars((string)$ltLab['url_laboratorio'], ENT_QUOTES, 'UTF-8') ?>" class="lab-btn lab-btn-primary lab-btn-sm">
                                            <i class="fa-solid fa-hammer"></i> Capturar Lote
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </div>

    <!-- =========================================================================
         PESTAÑA 3: MUESTRAS E INFORMES DEVUELTOS POR OPERACIONES (RE-ENSAYO)
         ========================================================================= -->
    <?php elseif ($tabActiva === 'devueltas'): ?>
        <div class="lab-card">
            <div style="padding:14px 18px; border-bottom:1px solid var(--cy-border); background:#FEF2F2; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
                <div>
                    <div style="font-size:15px; font-weight:700; color:#991B1B;">
                        <i class="fa-solid fa-rotate-left me-1"></i> Informes y Muestras Devueltas por Operaciones (Re-ensayo Obligatorio)
                    </div>
                    <div class="cy-meta" style="color:#7F1D1D;">
                        Las muestras devueltas desde Operaciones fueron reabiertas automáticamente. Vuelva a ensayarlas en su lote y emita nuevamente el informe individual o consolidado para devolverlo a revisión.
                    </div>
                </div>
                <span class="cy-pill cy-pill-danger"><?= $cntDevueltasPendientesLab ?> pendiente(s) de re-ensayo</span>
            </div>

            <?php if (empty($informesDevueltosLab)): ?>
                <div style="padding:44px 20px; text-align:center; color:var(--cy-muted);">
                    <i class="fa-solid fa-circle-check" style="font-size:28px; color:#15803D; display:block; margin-bottom:10px;"></i>
                    <strong>No hay muestras ni informes devueltos pendientes de re-ensayo.</strong>
                </div>
            <?php else: ?>
                <div style="overflow-x:auto;">
                    <table class="lab-table">
                        <thead>
                            <tr>
                                <th>Informe Devuelto</th>
                                <th>Hoja RT-FM-60 · Ensayo</th>
                                <th>Muestras a Re-ensayar</th>
                                <th>Observación de Operaciones</th>
                                <th>Estado Re-ensayo</th>
                                <th style="text-align:right;">Acción</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($informesDevueltosLab as $infDev):
                                $reqRe = !empty($infDev['requiere_reensayo']);
                                $idHojaDev = (int)($infDev['id_hoja'] ?? 0);
                                $idDetDev = (int)($infDev['id_detalle_cotizacion'] ?? 0);
                                $urlReensayo = '/Cycsa/publico/laboratorio/detalle-lote?id_hoja=' . $idHojaDev
                                    . ($idDetDev > 0 ? '&id_detalle=' . $idDetDev : '')
                                    . '&todos=1';
                                $codsDevList = is_array($infDev['codigos_devueltos'] ?? null) ? $infDev['codigos_devueltos'] : [];
                            ?>
                            <tr class="lab-row-main <?= $reqRe ? 'is-vencida' : '' ?>">
                                <td style="white-space:nowrap;">
                                    <div style="font-family:ui-monospace,monospace; font-weight:700; color:#991B1B;">
                                        <?= htmlspecialchars((string)$infDev['numero'], ENT_QUOTES, 'UTF-8') ?>
                                    </div>
                                    <div class="cy-meta">
                                        <?= (($infDev['tipo'] ?? '') === 'consolidado') ? 'Consolidado' : 'Individual / Parcial' ?> · v<?= (int)($infDev['version'] ?? 1) ?>
                                    </div>
                                    <?php if (!empty($infDev['fecha_revision'])): ?>
                                        <div class="cy-meta"><?= htmlspecialchars(date('d/m/Y H:i', strtotime((string)$infDev['fecha_revision'])), ENT_QUOTES, 'UTF-8') ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div style="font-family:ui-monospace,monospace; font-weight:700; color:var(--cy-brand);">
                                        RT-FM-60 · Reg. <?= htmlspecialchars((string)($infDev['hoja_numero_registro'] ?: ('#' . $idHojaDev)), ENT_QUOTES, 'UTF-8') ?>
                                    </div>
                                    <div style="font-weight:600; font-size:13px;"><?= htmlspecialchars((string)($infDev['nombre_ensayo'] ?? 'Ensayo de Laboratorio'), ENT_QUOTES, 'UTF-8') ?></div>
                                </td>
                                <td>
                                    <div class="lab-codigos-box" style="margin-top:0;">
                                        <?php foreach ($codsDevList as $cD): ?>
                                            <span class="lab-codigo-chip" style="background:#FEE2E2; color:#991B1B; border-color:#FCA5A5;"><?= htmlspecialchars((string)$cD, ENT_QUOTES, 'UTF-8') ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                </td>
                                <td style="max-width:340px; font-size:13px; color:#991B1B;">
                                    <strong><?= htmlspecialchars((string)($infDev['motivo_devolucion'] ?: 'Observación registrada por Operaciones.'), ENT_QUOTES, 'UTF-8') ?></strong>
                                    <?php if (!empty($infDev['revisado_nombre'])): ?>
                                        <div class="cy-meta">Por: <?= htmlspecialchars((string)$infDev['revisado_nombre'], ENT_QUOTES, 'UTF-8') ?></div>
                                    <?php endif; ?>
                                </td>
                                <td style="white-space:nowrap;">
                                    <?php if ($reqRe): ?>
                                        <span class="cy-pill cy-pill-danger"><i class="fa-solid fa-triangle-exclamation"></i> Pendiente re-ensayo (<?= (int)$infDev['pendientes_reensayo'] ?>)</span>
                                    <?php else: ?>
                                        <span class="cy-pill cy-pill-ok"><i class="fa-solid fa-check"></i> Re-ensayada · Lista para emitir informe</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align:right; white-space:nowrap;">
                                    <a href="<?= htmlspecialchars($urlReensayo, ENT_QUOTES, 'UTF-8') ?>" class="lab-btn lab-btn-primary lab-btn-sm">
                                        <i class="fa-solid fa-flask-vial"></i> <?= $reqRe ? 'Re-ensayar en Lote' : 'Abrir Lote / Emitir' ?>
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

    <?php endif; ?>
</div>

<!-- =========================================================================
     MODAL DE REIDENTIFICACIÓN AUDITADA (ISO 17025 Cláusula 4.1 y 4.2)
     ========================================================================= -->
<?php if ($puedeReidentificar): ?>
<div id="modalReidentificar" class="modal-lab">
    <div class="modal-lab-content">
        <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--cy-border); padding-bottom: 10px; margin-bottom: 15px;">
            <h3 style="margin: 0; font-size: 16px; font-weight: 700; color: var(--cy-brand); display: flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-shield-halved"></i> Reidentificación de Muestra (Auditoría ISO 17025)
            </h3>
            <button type="button" onclick="cerrarModalReidentificar()" style="border: none; background: none; font-size: 20px; cursor: pointer; color: var(--cy-muted);">&times;</button>
        </div>

        <div class="cy-note mb-3">
            <strong>Aviso de Trazabilidad:</strong> Esta acción levanta el blindaje técnico de imparcialidad. Su usuario, rol, fecha/hora exacta, dirección IP y el motivo ingresado quedarán registrados de manera inmutable en la bitácora oficial de auditoría.
        </div>

        <form id="formReidentificar" onsubmit="ejecutarReidentificacion(event)">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" id="reid_codigo_lab" name="codigo_lab" value="">
            <input type="hidden" id="reid_muestra_id" name="muestra_id" value="">

            <div class="mb-3">
                <label style="font-size: 12.5px; font-weight: 600; color: var(--cy-muted); display: block; margin-bottom: 4px;">Código de Laboratorio:</label>
                <div id="reid_codigo_display" style="font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 15px; font-weight: 700; color: var(--cy-brand); padding: 8px 12px; background: var(--cy-bg); border: 1px solid var(--cy-border); border-radius: 6px;"></div>
            </div>

            <div class="mb-3">
                <label style="font-size: 12.5px; font-weight: 600; color: var(--cy-muted); display: block; margin-bottom: 4px;">Motivo Justificado de Reidentificación (Obligatorio):</label>
                <textarea id="reid_motivo" name="motivo" rows="3" class="lab-search-input" placeholder="Ej. Auditoría de organismo acreditador ONA / Consulta formal por reclamo de cliente..." required></textarea>
            </div>

            <div id="reid_resultado" style="display: none; margin-bottom: 14px; padding: 12px; background: var(--cy-bg); border: 1px solid var(--cy-border); border-radius: 8px; font-size: 13px;"></div>

            <div class="d-flex justify-content-end gap-2">
                <button type="button" class="lab-btn" onclick="cerrarModalReidentificar()">Cancelar</button>
                <button type="submit" id="btn_submit_reid" class="lab-btn lab-btn-primary">
                    <i class="fa-solid fa-key"></i> Autorizar y Consultar
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
const LAB_TAB_ACTIVA = <?= json_encode($tabActiva) ?>;
const LAB_LOTES_PROG = <?= json_encode($lotesProgJs, JSON_UNESCAPED_UNICODE) ?>;
let labProgModoGrupo = 'fecha';
let labProgEdadFiltro = 'todas';

function labEsc(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

// ===== TAB 1: SUB-LOTES EXPANDIBLES Y FILTRO INSTANTÁNEO =====
function toggleSubloteFila(targetId, btn) {
    const row = document.getElementById(targetId);
    if (!row) return;
    const abrir = row.style.display === 'none';
    row.style.display = abrir ? 'table-row' : 'none';
    if (btn) btn.setAttribute('aria-expanded', abrir ? 'true' : 'false');
}

function toggleTodosSublotesBandeja() {
    const subRows = Array.from(document.querySelectorAll('#tabla-bandeja-lotes tr.lab-sublotes-row'));
    const btnSpan = document.querySelector('#btn-toggle-todos-sublotes span');
    if (subRows.length === 0) return;
    const algunoCerrado = subRows.some(r => r.style.display === 'none');
    subRows.forEach(r => {
        const parentRow = document.querySelector(`tr.lab-row-main[data-row-key="${r.getAttribute('data-parent-key')}"]`);
        if (parentRow && parentRow.style.display === 'none') {
            r.style.display = 'none';
            return;
        }
        r.style.display = algunoCerrado ? 'table-row' : 'none';
    });
    document.querySelectorAll('.btn-toggle-sublote-item').forEach(b => {
        b.setAttribute('aria-expanded', algunoCerrado ? 'true' : 'false');
    });
    if (btnSpan) {
        btnSpan.textContent = algunoCerrado ? 'Contraer sub-lotes' : 'Expandir sub-lotes';
    }
}

function toggleCodigosInline(id, btn) {
    const box = document.getElementById(id);
    if (!box) return;
    const abrir = box.style.display === 'none';
    box.style.display = abrir ? 'flex' : 'none';
    if (btn) btn.setAttribute('aria-expanded', abrir ? 'true' : 'false');
}

function toggleFiltrosAvanzadosLab() {
    const panel = document.getElementById('panel-filtros-avanzados-lab');
    if (!panel) return;
    panel.style.display = panel.style.display === 'none' ? 'grid' : 'none';
}

function filtrarBandejaInstantaneaLab() {
    const inp = document.getElementById('lab-busqueda-rapida');
    if (!inp) return;
    const q = inp.value.trim().toLowerCase();
    const rows = document.querySelectorAll('#tabla-bandeja-lotes tr.lab-row-main');
    rows.forEach(tr => {
        const key = tr.getAttribute('data-row-key');
        const txt = (tr.getAttribute('data-search') || '').toLowerCase();
        const match = q === '' || txt.includes(q);
        tr.style.display = match ? '' : 'none';
        const sub = document.getElementById('sublotes-' + key);
        if (sub && !match) {
            sub.style.display = 'none';
        }
    });
}

// ===== TAB 2: 4 MODOS DE AGRUPACIÓN DE LOTES PRÓXIMOS =====
function cambiarModoAgrupacionLab(modo) {
    labProgModoGrupo = modo;
    try {
        localStorage.setItem('cycsa_lab_vista_lotes', modo);
    } catch (e) {}
    document.querySelectorAll('#lab-prog-group-switch button[data-group-mode]').forEach(btn => {
        btn.classList.toggle('is-active', btn.getAttribute('data-group-mode') === modo);
    });
    renderizarLotesProgramadosLab();
}

function filtrarEdadExactaLab(edad, btnEl) {
    labProgEdadFiltro = String(edad || 'todas');
    document.querySelectorAll('#lab-prog-age-chips .lab-age-chip').forEach(c => c.classList.remove('is-active'));
    if (btnEl) btnEl.classList.add('is-active');
    renderizarLotesProgramadosLab();
}

function toggleGrupoColapsableLab(bodyId, chevId) {
    const body = document.getElementById(bodyId);
    const chev = document.getElementById(chevId);
    if (!body) return;
    const abrir = body.style.display === 'none';
    body.style.display = abrir ? 'block' : 'none';
    if (chev) chev.style.transform = abrir ? 'rotate(0deg)' : 'rotate(-90deg)';
}

function construirFilaTablaLoteProg(lt, idxUnico, ocultarHojaCol = false) {
    const pillUrg = lt.urgencia === 'vencida' ? 'cy-pill-danger' : ((lt.urgencia === 'hoy' || lt.urgencia === 'proxima') ? 'cy-pill-warn' : 'cy-pill-pend');
    const clsRow = lt.urgencia === 'vencida' ? 'is-vencida' : (lt.urgencia === 'hoy' ? 'is-hoy' : '');
    const pct = lt.cantidad_muestras > 0 ? Math.min(100, Math.round((lt.ensayados_lote / lt.cantidad_muestras) * 100)) : 0;
    const codId = 'prog-cods-' + idxUnico;
    const parteTxt = lt.total_partes > 1 ? ` · Parte ${lt.lote_parte}/${lt.total_partes}` : '';
    const tolHtml = lt.tolerancia_astm ? ` · &plusmn; ${labEsc(lt.tolerancia_astm)} hrs ASTM` : '';
    const deHoja = lt.total_muestras_hoja > lt.cantidad_muestras ? ` <span class="cy-meta">de ${lt.total_muestras_hoja}</span>` : '';
    const codsChips = (lt.codigos_muestras || []).map(c => `<span class="lab-codigo-chip">${labEsc(c)}</span>`).join('');
    const verCodsBtn = (lt.codigos_muestras || []).length > 1
        ? `<button type="button" class="lab-btn lab-btn-ghost lab-btn-sm" style="padding:2px 4px; margin-top:2px; font-size:12px;" onclick="toggleCodigosInline('${codId}', this)">Ver códigos (${lt.codigos_muestras.length})</button><div id="${codId}" class="lab-codigos-box" style="display:none;">${codsChips}</div>`
        : '';

    const hojaCell = ocultarHojaCol
        ? `<td><strong style="color:var(--cy-brand);">Lote ${lt.lote_indice_hoja}/${lt.total_lotes_hoja}${parteTxt}</strong><div class="cy-meta">${labEsc(lt.edad_texto)}</div></td>`
        : `<td style="white-space:nowrap;">
                <div style="font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-weight: 700; color: var(--cy-brand);">
                    RT-FM-60 · Reg. ${labEsc(lt.numero_registro)}
                </div>
                <div class="cy-meta">Lote ${lt.lote_indice_hoja}/${lt.total_lotes_hoja}${parteTxt}</div>
           </td>`;

    const ensayoCell = ocultarHojaCol
        ? ''
        : `<td>
                <div class="cy-assay-name" style="font-weight:600;">${labEsc(lt.nombre_ensayo)}</div>
                ${lt.norma_astm ? `<div class="cy-meta">${labEsc(lt.norma_astm)}</div>` : ''}
           </td>`;

    return `
        <tr class="lab-row-main ${clsRow}">
            <td style="white-space:nowrap;">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <strong>${labEsc(lt.fecha_ensayo_fmt)}</strong>
                    <span class="cy-pill ${pillUrg}">${labEsc(lt.etiqueta_urgencia)}</span>
                </div>
                <div class="cy-meta">${lt.edad_dias > 0 ? ('Edad: ' + lt.edad_dias + ' días') : 'Programada'}${tolHtml}</div>
            </td>
            ${hojaCell}
            ${ensayoCell}
            <td>
                <div style="font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-weight: 600; color: var(--cy-text);">
                    ${lt.cantidad_muestras} probeta${lt.cantidad_muestras === 1 ? '' : 's'}${deHoja} · ${labEsc(lt.codigo_rango)}
                </div>
                ${verCodsBtn}
            </td>
            <td>
                <span class="cy-pill ${labEsc(lt.captura_clase)}">${labEsc(lt.captura_texto)}</span>
                <div class="lab-progress-wrap" style="margin-top:4px;">
                    <div class="cy-meta">${lt.ensayados_lote}/${lt.cantidad_muestras} ensayadas (${pct}%)</div>
                    <div class="lab-progress-track"><div class="lab-progress-bar ${pct >= 100 ? 'is-done' : ''}" style="width:${pct}%;"></div></div>
                </div>
            </td>
            <td style="text-align:right; white-space:nowrap;">
                <div class="d-inline-flex align-items-center gap-2 justify-content-end flex-wrap">
                    <a href="${labEsc(lt.url_fm60)}" target="_blank" class="lab-btn lab-btn-sm" title="Imprimir hoja RT-FM-60 individual de este lote">
                        <i class="fa-solid fa-file-pdf"></i> RT-FM-60 Lote
                    </a>
                    <a href="${labEsc(lt.url_laboratorio + '&abrir_batch=1')}" class="lab-btn lab-btn-primary lab-btn-sm" title="Abrir y ensayar juntas las muestras programadas de esta fecha">
                        <i class="fa-solid fa-flask-vial"></i> Ensayar Juntas
                    </a>
                </div>
            </td>
        </tr>
    `;
}

function renderizarLotesProgramadosLab() {
    const cont = document.getElementById('lab-prog-contenedor');
    if (!cont) return;
    const q = (document.getElementById('lab-prog-search')?.value || '').trim().toLowerCase();

    const filtrados = LAB_LOTES_PROG.filter(lt => {
        if (labProgEdadFiltro !== 'todas' && String(lt.edad_dias) !== labProgEdadFiltro) {
            return false;
        }
        if (q !== '') {
            const hay = (
                'rt-fm-60 reg. ' + lt.numero_registro + ' ' + lt.nombre_ensayo + ' ' + lt.norma_astm
                + ' ' + lt.edad_texto + ' ' + lt.codigo_rango + ' ' + (lt.codigos_muestras || []).join(' ')
            ).toLowerCase();
            if (!hay.includes(q)) return false;
        }
        return true;
    });

    const totalProbetasVis = filtrados.reduce((acc, it) => acc + (it.cantidad_muestras || 0), 0);
    const resEl = document.getElementById('lab-prog-resumen');
    if (resEl) {
        resEl.textContent = `Mostrando ${filtrados.length} de ${LAB_LOTES_PROG.length} lote(s) · ${totalProbetasVis} probeta(s).`;
    }

    if (filtrados.length === 0) {
        cont.innerHTML = `
            <div class="lab-card" style="padding: 44px 20px; text-align: center; color: var(--cy-muted);">
                <i class="fa-solid fa-calendar-xmark" style="font-size: 28px; color: var(--cy-border-strong); display: block; margin-bottom: 10px;"></i>
                No se encontraron lotes programados con los filtros actuales.
            </div>
        `;
        return;
    }

    // MODO 4: LISTA PLANA CRONOLÓGICA
    if (labProgModoGrupo === 'lista') {
        const filas = filtrados.map((lt, idx) => construirFilaTablaLoteProg(lt, 'flat-' + idx, false)).join('');
        cont.innerHTML = `
            <div class="lab-card">
                <div style="overflow-x:auto;">
                    <table class="lab-table">
                        <thead>
                            <tr>
                                <th>Fecha / Edad</th>
                                <th>Lote RT-FM-60</th>
                                <th>Ensayo / Norma</th>
                                <th>Probetas del Lote</th>
                                <th>Estado Técnico</th>
                                <th style="text-align:right;">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>${filas}</tbody>
                    </table>
                </div>
            </div>
        `;
        return;
    }

    // Construir grupos según el modo activo
    const grupos = [];
    if (labProgModoGrupo === 'fecha') {
        const mapF = new Map();
        filtrados.forEach(lt => {
            const fKey = lt.fecha_ensayo || 'sin-fecha';
            if (!mapF.has(fKey)) {
                const esHoy = (lt.dias_restantes === 0);
                const esVenc = (lt.dias_restantes < 0);
                const suf = esHoy ? ' — HOY' : (esVenc ? ' — VENCIDA' : '');
                mapF.set(fKey, {
                    key: 'fecha-' + fKey,
                    titulo: `Fecha de Ruptura: ${lt.fecha_ensayo_fmt || fKey}${suf}`,
                    subtitulo: 'Muestras programadas para romperse juntas este día',
                    urlFm60Dia: fKey !== 'sin-fecha'
                        ? `/Cycsa/publico/laboratorio/imprimir-solicitud?fecha_ensayo=${encodeURIComponent(fKey)}&solo_proximos=1`
                        : '',
                    clase: esVenc ? 'urg-inmediata' : (esHoy ? 'urg-semana' : 'urg-mes'),
                    ordenFecha: fKey,
                    items: [],
                });
            }
            mapF.get(fKey).items.push(lt);
        });
        Array.from(mapF.values())
            .sort((a, b) => String(a.ordenFecha).localeCompare(String(b.ordenFecha)))
            .forEach(g => grupos.push(g));
    } else if (labProgModoGrupo === 'urgencia') {
        const buckets = [
            { key: 'inmediata', titulo: 'Atención Inmediata · Vencidos y Hoy', clase: 'urg-inmediata', items: [] },
            { key: 'semana', titulo: 'Esta Semana · Próximos 1 a 7 días', clase: 'urg-semana', items: [] },
            { key: 'mes', titulo: 'Próximas Semanas · 8 a 28 días', clase: 'urg-mes', items: [] },
            { key: 'largo', titulo: 'Programación Largo Plazo · Más de 28 días', clase: 'urg-largo', items: [] },
        ];
        filtrados.forEach(lt => {
            if (lt.dias_restantes <= 0) buckets[0].items.push(lt);
            else if (lt.dias_restantes <= 7) buckets[1].items.push(lt);
            else if (lt.dias_restantes <= 28) buckets[2].items.push(lt);
            else buckets[3].items.push(lt);
        });
        buckets.forEach(b => { if (b.items.length > 0) grupos.push(b); });
    } else if (labProgModoGrupo === 'hoja') {
        const mapH = new Map();
        filtrados.forEach(lt => {
            const k = `${lt.id_hoja}:${lt.id_detalle}`;
            if (!mapH.has(k)) {
                mapH.set(k, {
                    key: 'hoja-' + k,
                    titulo: `RT-FM-60 · Reg. ${lt.numero_registro} — ${lt.nombre_ensayo}`,
                    subtitulo: lt.norma_astm || '',
                    urlHoja: lt.url_hoja_completa,
                    clase: 'urg-semana',
                    ocultarHojaCol: true,
                    items: [],
                });
            }
            mapH.get(k).items.push(lt);
        });
        mapH.forEach(g => grupos.push(g));
    } else if (labProgModoGrupo === 'edad') {
        const mapE = new Map();
        filtrados.forEach(lt => {
            const ed = lt.edad_dias > 0 ? lt.edad_dias : 99999;
            if (!mapE.has(ed)) {
                mapE.set(ed, {
                    key: 'edad-' + ed,
                    titulo: lt.edad_dias > 0 ? `Edad ${lt.edad_dias} días` : 'Otras fechas programadas',
                    clase: ed <= 7 ? 'urg-semana' : (ed <= 28 ? 'urg-mes' : 'urg-largo'),
                    orden: ed,
                    items: [],
                });
            }
            mapE.get(ed).items.push(lt);
        });
        Array.from(mapE.values())
            .sort((a, b) => a.orden - b.orden)
            .forEach(g => grupos.push(g));
    }

    let html = '';
    grupos.forEach((g, gIdx) => {
        const totM = g.items.reduce((s, it) => s + (it.cantidad_muestras || 0), 0);
        const bodyId = 'lab-grp-body-' + gIdx;
        const chevId = 'lab-grp-chev-' + gIdx;
        const ocultarH = !!g.ocultarHojaCol;
        const filas = g.items.map((lt, lIdx) => construirFilaTablaLoteProg(lt, `${gIdx}-${lIdx}`, ocultarH)).join('');
        const extraHojaBtn = g.urlHoja
            ? `<a href="${labEsc(g.urlHoja)}" class="lab-btn lab-btn-sm" onclick="event.stopPropagation();">Hoja completa</a>`
            : (g.urlFm60Dia
                ? `<a href="${labEsc(g.urlFm60Dia)}" target="_blank" class="lab-btn lab-btn-primary lab-btn-sm" onclick="event.stopPropagation();" title="Imprimir RT-FM-60 conjunto con todas las muestras que se rompen en esta fecha"><i class="fa-solid fa-print"></i> RT-FM-60 del Día</a>`
                : '');

        html += `
            <div class="lab-group-card">
                <div class="lab-group-header ${g.clase || ''}" onclick="toggleGrupoColapsableLab('${bodyId}', '${chevId}')">
                    <div>
                        <span class="lab-group-title">
                            <i class="fa-solid fa-chevron-down" id="${chevId}" style="font-size:12px; color:var(--cy-muted); transition:transform 0.15s;"></i>
                            ${labEsc(g.titulo)}
                        </span>
                        ${g.subtitulo ? `<span class="cy-meta ms-2">${labEsc(g.subtitulo)}</span>` : ''}
                    </div>
                    <div class="lab-group-meta">
                        <span><strong>${g.items.length}</strong> lote${g.items.length === 1 ? '' : 's'} · <strong>${totM}</strong> probeta${totM === 1 ? '' : 's'}</span>
                        ${extraHojaBtn}
                    </div>
                </div>
                <div id="${bodyId}" style="overflow-x:auto;">
                    <table class="lab-table">
                        <thead>
                            <tr>
                                <th>Fecha / Edad</th>
                                <th>${ocultarH ? 'Sub-lote' : 'Lote RT-FM-60'}</th>
                                ${ocultarH ? '' : '<th>Ensayo / Norma</th>'}
                                <th>Probetas del Lote</th>
                                <th>Estado Técnico</th>
                                <th style="text-align:right;">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>${filas}</tbody>
                    </table>
                </div>
            </div>
        `;
    });

    cont.innerHTML = html;
}

// ===== REIDENTIFICACIÓN AUDITADA ISO/IEC 17025 =====
function abrirModalReidentificar(codigoLab, muestraId) {
    const modal = document.getElementById('modalReidentificar');
    if (!modal) return;
    document.getElementById('reid_codigo_lab').value = codigoLab;
    document.getElementById('reid_muestra_id').value = muestraId;
    document.getElementById('reid_codigo_display').innerText = codigoLab;
    document.getElementById('reid_motivo').value = '';
    document.getElementById('reid_resultado').style.display = 'none';
    document.getElementById('reid_resultado').innerHTML = '';
    modal.style.display = 'block';
}

function cerrarModalReidentificar() {
    const modal = document.getElementById('modalReidentificar');
    if (modal) modal.style.display = 'none';
}

function ejecutarReidentificacion(e) {
    e.preventDefault();
    const codigoLab = document.getElementById('reid_codigo_lab').value;
    const muestraId = document.getElementById('reid_muestra_id').value;
    const motivo = document.getElementById('reid_motivo').value.trim();
    const token = document.querySelector('#formReidentificar input[name="csrf_token"]').value;

    if (motivo.length < 5) {
        alert('Debe ingresar un motivo justificado de al menos 5 caracteres.');
        return;
    }

    const btn = document.getElementById('btn_submit_reid');
    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Auditando...';

    const formData = new FormData();
    formData.append('csrf_token', token);
    formData.append('codigo_lab', codigoLab);
    formData.append('muestra_id', muestraId);
    formData.append('motivo', motivo);

    fetch('/Cycsa/publico/laboratorio/reidentificar', {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(res => {
        btn.disabled = false;
        btn.innerHTML = '<i class="fa-solid fa-key"></i> Autorizar y Consultar';

        const box = document.getElementById('reid_resultado');
        box.style.display = 'block';

        if (res.status === 'success' && res.datos) {
            box.style.borderColor = '#15803D';
            box.style.background = '#ECFDF3';
            box.innerHTML = `
                <div style="font-weight: 700; color: #15803D; margin-bottom: 8px;">
                    <i class="fa-solid fa-circle-check"></i> Reidentificación Aprobada y Auditada
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px; font-size: 13px;">
                    <div><strong>Cliente / Razón Social:</strong><br><span>${labEsc(res.datos.cliente)}</span></div>
                    <div><strong>RUC / Identificación:</strong><br><span>${labEsc(res.datos.ruc || '--')}</span></div>
                    <div><strong>Proyecto / Obra:</strong><br><span>${labEsc(res.datos.proyecto || '--')}</span></div>
                    <div><strong>Orden de Servicio:</strong><br><span style="font-family:monospace; font-weight:700;">${labEsc(res.datos.codigo_os)}</span></div>
                    <div><strong>Contacto:</strong><br><span>${labEsc(res.datos.contacto || '--')}</span></div>
                    <div><strong>Ubicación Proyecto:</strong><br><span>${labEsc(res.datos.direccion_proyecto || '--')}</span></div>
                </div>
            `;
        } else {
            box.style.borderColor = '#B91C1C';
            box.style.background = '#FEF2F2';
            box.innerHTML = `<span style="color:#B91C1C; font-weight:700;"><i class="fa-solid fa-circle-xmark"></i> ${labEsc(res.message || 'Error al reidentificar muestra.')}</span>`;
        }
    })
    .catch(() => {
        btn.disabled = false;
        btn.innerHTML = '<i class="fa-solid fa-key"></i> Autorizar y Consultar';
        alert('Error en la comunicación con el servidor.');
    });
}

window.addEventListener('click', function(event) {
    const modalR = document.getElementById('modalReidentificar');
    if (modalR && event.target === modalR) modalR.style.display = 'none';
});

document.addEventListener('DOMContentLoaded', function() {
    const inpRapida = document.getElementById('lab-busqueda-rapida');
    if (inpRapida) {
        inpRapida.addEventListener('input', filtrarBandejaInstantaneaLab);
    }

    if (LAB_TAB_ACTIVA === 'programadas' && LAB_LOTES_PROG.length > 0) {
        try {
            const saved = localStorage.getItem('cycsa_lab_vista_lotes');
            if (saved && ['fecha', 'urgencia', 'hoja', 'edad', 'lista'].includes(saved)) {
                labProgModoGrupo = saved;
            }
        } catch (e) {}
        document.querySelectorAll('#lab-prog-group-switch button[data-group-mode]').forEach(btn => {
            btn.classList.toggle('is-active', btn.getAttribute('data-group-mode') === labProgModoGrupo);
        });
        renderizarLotesProgramadosLab();
    }
});
</script>
