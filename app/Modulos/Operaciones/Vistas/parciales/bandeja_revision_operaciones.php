<?php
/**
 * Partial: Centro Unificado de Revisión y Aprobación LIMS (Módulo Operaciones)
 * Pestañas:
 *  - recepcion_revision : Datos de Recepción (RT-FM-13) enviados por Recepción
 *  - captura_revision   : Resultados técnicos enviados desde Captura Técnica
 *  - devueltas          : Solicitudes devueltas con observaciones (Recepción y Captura Técnica)
 *  - aprobadas          : Aprobadas y listas para Laboratorio (ensayos e informes)
 *  - todas              : Vista general de todas las Órdenes de Servicio
 */
$vistaActiva = $vistaActiva ?? 'revisiones';
$lotesProximosEnsayo = $lotesProximosEnsayo ?? [];
$conteosPeriodosProximos = $conteosPeriodosProximos ?? ['vencidas' => 0, '7' => 0, '14' => 0, '28' => 0, '56' => 0, 'todos' => 0];
$muestrasPorPeriodoProximos = $muestrasPorPeriodoProximos ?? ['vencidas' => 0, '7' => 0, '14' => 0, '28' => 0, '56' => 0, 'todos' => 0];
$periodoProximosActivo = $periodoProximosActivo ?? '7';
$solicitudesRecepcionRevision = $solicitudesRecepcionRevision ?? [];
$solicitudesCapturaRevision = $solicitudesCapturaRevision ?? [];
$solicitudesDevueltas = $solicitudesDevueltas ?? [];
$solicitudesAprobadas = $solicitudesAprobadas ?? [];
$csrfTokenRev = (string)($csrfToken ?? ($_SESSION['csrf_token'] ?? ''));
$puedeAprobarOp = !empty($esSupervisor) || tienePermiso('operaciones', 'aprobar') || tienePermiso('recepcion', 'aprobar');

$cntProximosTotal = (int)($conteosPeriodosProximos['todos'] ?? count($lotesProximosEnsayo));
$cntProximosActivo = count($lotesProximosEnsayo);
$cntRecRev = count($solicitudesRecepcionRevision);
$cntCapRev = count($solicitudesCapturaRevision);
$cntRevTotal = $cntRecRev + $cntCapRev;
$cntDev = count($solicitudesDevueltas);
$cntApr = count($solicitudesAprobadas);
$cntTodasOS = (int)($conteoBandejas['todas'] ?? count($ordenes ?? []));
$esVistaRevisionUnificada = in_array($vistaActiva, ['revisiones', 'recepcion_revision', 'captura_revision'], true);
$filtroAreaRevInicial = ($vistaActiva === 'recepcion_revision') ? 'recepcion' : (($vistaActiva === 'captura_revision') ? 'captura' : 'todos');
?>

<style>
    .cy-rev-header {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: flex-end;
        gap: 14px;
        margin-bottom: 16px;
    }
    .cy-rev-kpis {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: 12px;
        margin-bottom: 18px;
    }
    @media (max-width: 1120px) {
        .cy-rev-kpis { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }
    @media (max-width: 760px) {
        .cy-rev-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    .cy-rev-kpi {
        background: #FFFFFF;
        border: 1px solid #E2E8F0;
        border-radius: 10px;
        padding: 13px 16px;
        text-decoration: none;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        transition: border-color 0.15s ease, background 0.15s ease;
    }
    .cy-rev-kpi:hover {
        border-color: #1F3864;
        background: #F8FAFC;
    }
    .cy-rev-kpi.is-active {
        border-color: #1F3864;
        box-shadow: inset 3px 0 0 #1F3864;
        background: #F8FAFC;
    }
    .cy-rev-kpi-lbl {
        font-size: 12px;
        font-weight: 600;
        color: #475569;
        margin-bottom: 2px;
    }
    .cy-rev-kpi-val {
        font-size: 22px;
        font-weight: 800;
        color: #0F172A;
        line-height: 1.1;
    }
    .cy-rev-kpi-icon {
        width: 38px;
        height: 38px;
        border-radius: 9px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 16px;
        flex-shrink: 0;
    }
    .cy-rev-tabs {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-bottom: 16px;
        padding-bottom: 10px;
        border-bottom: 1px solid #E2E8F0;
    }
    .cy-rev-tab {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 7px 14px;
        border-radius: 8px;
        border: 1px solid #CBD5E1;
        background: #FFFFFF;
        color: #334155;
        font-size: 13px;
        font-weight: 600;
        text-decoration: none;
        transition: all 0.15s ease;
    }
    .cy-rev-tab:hover {
        border-color: #1F3864;
        color: #1F3864;
        background: #EEF2F9;
    }
    .cy-rev-tab.is-active {
        background: #1F3864;
        border-color: #1F3864;
        color: #FFFFFF;
    }
    .cy-rev-tab .cy-rev-badge {
        padding: 1px 7px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 700;
        background: #F1F5F9;
        color: #334155;
    }
    .cy-rev-tab.is-active .cy-rev-badge {
        background: rgba(255,255,255,0.22);
        color: #FFFFFF;
    }
    .cy-rev-card {
        background: #FFFFFF;
        border: 1px solid #E2E8F0;
        border-radius: 10px;
        overflow: hidden;
        margin-bottom: 18px;
    }
    .cy-rev-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 13.5px;
    }
    .cy-rev-table thead th {
        background: #F8FAFC;
        color: #475569;
        font-size: 11.5px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.35px;
        padding: 11px 14px;
        border-bottom: 1px solid #E2E8F0;
        text-align: left;
    }
    .cy-rev-table tbody td {
        padding: 12px 14px;
        border-bottom: 1px solid #F1F5F9;
        vertical-align: middle;
        color: #1E293B;
    }
    .cy-rev-table tbody tr:last-child td { border-bottom: none; }
    .cy-rev-table tbody tr:hover { background: #F8FAFC; }
    .cy-rev-empty {
        padding: 40px 20px;
        text-align: center;
        color: #64748B;
        font-size: 13.5px;
    }
    .cy-rev-btn {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 5px 11px;
        border-radius: 7px;
        font-size: 12px;
        font-weight: 600;
        cursor: pointer;
        border: 1px solid #CBD5E1;
        background: #FFFFFF;
        color: #1E293B;
        text-decoration: none;
        white-space: nowrap;
    }
    .cy-rev-btn:hover { background: #F1F5F9; color: #0F172A; }
    .cy-rev-btn-approve {
        background: #15803D;
        border-color: #15803D;
        color: #FFFFFF;
    }
    .cy-rev-btn-approve:hover { background: #166534; color: #FFFFFF; }
    .cy-rev-btn-return {
        background: #FFFFFF;
        border-color: #FCA5A5;
        color: #B91C1C;
    }
    .cy-rev-btn-return:hover { background: #FEF2F2; color: #991B1B; }
    .cy-rev-btn-primary {
        background: #1F3864;
        border-color: #1F3864;
        color: #FFFFFF;
    }
    .cy-rev-btn-primary:hover { background: #16294B; color: #FFFFFF; }
    .cy-rev-group-row {
        cursor: pointer;
    }
    .cy-rev-group-row td {
        background: #FFFFFF;
        padding: 12px 14px;
        border-bottom: 1px solid #F1F5F9;
        vertical-align: middle;
        color: #1E293B;
    }
    .cy-rev-group-row:hover td {
        background: #F8FAFC;
    }
    .cy-rev-child-row td:first-child {
        padding-left: 26px !important;
        border-left: 3px solid #E2E8F0;
    }
    .cy-pill-multi {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 2px 8px;
        border-radius: 999px;
        background: #EEF2FF;
        color: #1F3864;
        border: 1px solid #C7D2FE;
        font-size: 11px;
        font-weight: 700;
    }
    .cy-pill-comp {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 1px 7px;
        border-radius: 6px;
        background: #FFF7ED;
        color: #9A3412;
        border: 1px solid #FED7AA;
        font-size: 10.5px;
        font-weight: 700;
    }
</style>

<?php
/**
 * Agrupa solicitudes por (id_os, id_hoja) para detectar y organizar visualmente
 * órdenes/hojas con varios ensayos (multi-ensayo).
 */
$agruparSolicitudesMultiEnsayo = static function (array $lista): array {
    $grupos = [];
    foreach ($lista as $item) {
        $idOsG = (int)($item['id_os'] ?? 0);
        $idHojaG = (int)($item['id_hoja'] ?? 0);
        $keyG = $idOsG . ':' . $idHojaG;
        if (!isset($grupos[$keyG])) {
            $grupos[$keyG] = [
                'id_os' => $idOsG,
                'id_hoja' => $idHojaG,
                'codigo_os' => (string)($item['codigo_os'] ?? ''),
                'numero_registro' => (string)($item['numero_registro'] ?? '--'),
                'cliente_nombre' => (string)($item['cliente_nombre'] ?? ''),
                'nombre_proyecto' => (string)($item['nombre_proyecto'] ?? ''),
                'estado_recepcion' => (string)($item['estado_recepcion'] ?? 'borrador'),
                'total_ensayos_hoja' => (int)($item['total_ensayos_hoja'] ?? 1),
                'aprobados_hoja' => (int)($item['aprobados_hoja'] ?? 0),
                'en_revision_hoja' => (int)($item['en_revision_hoja'] ?? 0),
                'devueltos_hoja' => (int)($item['devueltos_hoja'] ?? 0),
                'items' => [],
            ];
        }
        $grupos[$keyG]['items'][] = $item;
        $grupos[$keyG]['total_ensayos_hoja'] = max($grupos[$keyG]['total_ensayos_hoja'], (int)($item['total_ensayos_hoja'] ?? 1), count($grupos[$keyG]['items']));
        $grupos[$keyG]['aprobados_hoja'] = max($grupos[$keyG]['aprobados_hoja'], (int)($item['aprobados_hoja'] ?? 0));
    }
    return array_values($grupos);
};
$mapaGruposVentanaOp = [];
?>

<div class="cy-rev-header">
    <div>
        <h1 class="cy-page-title" style="margin-bottom:4px;">Operaciones · Visualizaciones, Próximos y Aprobación Final</h1>
        <p style="margin:0; font-size:13px; color:#64748B;">
            Paso final de visualización y aprobación: seguimiento de <strong>lotes próximos a ensayar</strong> (según los días de Recepción con <strong>RT-FM-60 individual</strong>) y revisión unificada de <strong>Recepción</strong> y <strong>Captura Técnica</strong>.
        </p>
    </div>
    <div style="display:flex; gap:8px; flex-wrap:wrap;">
        <a href="/Cycsa/publico/laboratorio" class="cy-rev-btn">
            <i class="fa-solid fa-flask-vial" style="color:#1F3864;"></i> Ir a Laboratorio
        </a>
        <a href="/Cycsa/publico/operaciones/calendario" class="cy-rev-btn">
            <i class="fa-solid fa-calendar-days" style="color:#1F3864;"></i> Calendario de ensayos
        </a>
    </div>
</div>

<!-- Tarjetas KPI de la bandeja de visualizaciones y revisión -->
<div class="cy-rev-kpis">
    <a href="/Cycsa/publico/operaciones?vista=proximos&periodo=<?= urlencode((string)$periodoProximosActivo) ?>" class="cy-rev-kpi <?= $vistaActiva === 'proximos' ? 'is-active' : '' ?>">
        <div>
            <div class="cy-rev-kpi-lbl">Próximos a ensayar</div>
            <div class="cy-rev-kpi-val"><?= $cntProximosTotal ?></div>
            <div style="font-size:11px; color:#64748B; margin-top:2px;">7d: <?= (int)($conteosPeriodosProximos['7'] ?? 0) ?> · 14d: <?= (int)($conteosPeriodosProximos['14'] ?? 0) ?> · 28d: <?= (int)($conteosPeriodosProximos['28'] ?? 0) ?> · 56d: <?= (int)($conteosPeriodosProximos['56'] ?? 0) ?></div>
        </div>
        <div class="cy-rev-kpi-icon" style="background:#FEF3C7; color:#B45309;">
            <i class="fa-solid fa-calendar-check"></i>
        </div>
    </a>
    <a href="/Cycsa/publico/operaciones?vista=revisiones" class="cy-rev-kpi <?= $esVistaRevisionUnificada ? 'is-active' : '' ?>">
        <div>
            <div class="cy-rev-kpi-lbl">Pendientes de revisión</div>
            <div class="cy-rev-kpi-val"><?= $cntRevTotal ?></div>
            <div style="font-size:11px; color:#64748B; margin-top:2px;"><?= $cntRecRev ?> Recepción · <?= $cntCapRev ?> Captura</div>
        </div>
        <div class="cy-rev-kpi-icon" style="background:#EEF2F9; color:#1F3864;">
            <i class="fa-solid fa-clipboard-check"></i>
        </div>
    </a>
    <a href="/Cycsa/publico/operaciones?vista=devueltas" class="cy-rev-kpi <?= $vistaActiva === 'devueltas' ? 'is-active' : '' ?>">
        <div>
            <div class="cy-rev-kpi-lbl">Devueltas / Observadas</div>
            <div class="cy-rev-kpi-val"><?= $cntDev ?></div>
        </div>
        <div class="cy-rev-kpi-icon" style="background:#FEE2E2; color:#B91C1C;">
            <i class="fa-solid fa-rotate-left"></i>
        </div>
    </a>
    <a href="/Cycsa/publico/operaciones?vista=aprobadas" class="cy-rev-kpi <?= $vistaActiva === 'aprobadas' ? 'is-active' : '' ?>">
        <div>
            <div class="cy-rev-kpi-lbl">Aprobadas · Lab e Informes</div>
            <div class="cy-rev-kpi-val"><?= $cntApr ?></div>
        </div>
        <div class="cy-rev-kpi-icon" style="background:#DCFCE7; color:#15803D;">
            <i class="fa-solid fa-circle-check"></i>
        </div>
    </a>
    <a href="/Cycsa/publico/operaciones?vista=todas" class="cy-rev-kpi <?= $vistaActiva === 'todas' ? 'is-active' : '' ?>">
        <div>
            <div class="cy-rev-kpi-lbl">Todas las O/S</div>
            <div class="cy-rev-kpi-val"><?= $cntTodasOS ?></div>
        </div>
        <div class="cy-rev-kpi-icon" style="background:#F1F5F9; color:#334155;">
            <i class="fa-solid fa-list"></i>
        </div>
    </a>
</div>

<!-- Pestañas principales del módulo Operaciones -->
<nav class="cy-rev-tabs" aria-label="Bandejas de visualizaciones, revisión y aprobación">
    <a href="/Cycsa/publico/operaciones?vista=proximos&periodo=<?= urlencode((string)$periodoProximosActivo) ?>" class="cy-rev-tab <?= $vistaActiva === 'proximos' ? 'is-active' : '' ?>">
        <i class="fa-solid fa-calendar-check"></i> Próximos a Ensayar (Lotes FM-60)
        <span class="cy-rev-badge"><?= $cntProximosTotal ?></span>
    </a>
    <a href="/Cycsa/publico/operaciones?vista=revisiones" class="cy-rev-tab <?= $esVistaRevisionUnificada ? 'is-active' : '' ?>">
        <i class="fa-solid fa-clipboard-check"></i> Pendientes de Revisión (Recepción y Captura)
        <span class="cy-rev-badge"><?= $cntRevTotal ?></span>
    </a>
    <a href="/Cycsa/publico/operaciones?vista=devueltas" class="cy-rev-tab <?= $vistaActiva === 'devueltas' ? 'is-active' : '' ?>">
        <i class="fa-solid fa-triangle-exclamation"></i> Devueltas
        <span class="cy-rev-badge"><?= $cntDev ?></span>
    </a>
    <a href="/Cycsa/publico/operaciones?vista=aprobadas" class="cy-rev-tab <?= $vistaActiva === 'aprobadas' ? 'is-active' : '' ?>">
        <i class="fa-solid fa-shield-check"></i> Aprobadas / Laboratorio e Informes
        <span class="cy-rev-badge"><?= $cntApr ?></span>
    </a>
    <a href="/Cycsa/publico/operaciones?vista=todas" class="cy-rev-tab <?= $vistaActiva === 'todas' ? 'is-active' : '' ?>">
        <i class="fa-solid fa-list"></i> Todas las O/S
        <span class="cy-rev-badge"><?= $cntTodasOS ?></span>
    </a>
</nav>

<?php if ($vistaActiva === 'proximos'): ?>
<div class="cy-rev-card">
    <div style="padding:12px 16px; border-bottom:1px solid #E2E8F0; background:#F8FAFC; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
        <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
            <?php
            $periodosUi = [
                '7' => '7 días',
                '14' => '14 días',
                '28' => '28 días',
                '56' => '56 días',
                'vencidas' => 'Vencidas / Hoy',
                'todos' => 'Todas',
            ];
            foreach ($periodosUi as $pVal => $pLabel):
                $esPAct = ((string)$periodoProximosActivo === (string)$pVal);
                $cntPLote = (int)($conteosPeriodosProximos[$pVal] ?? 0);
                $cntPMuestra = (int)($muestrasPorPeriodoProximos[$pVal] ?? 0);
            ?>
                <a href="/Cycsa/publico/operaciones?vista=proximos&periodo=<?= urlencode($pVal) ?>"
                   class="cy-rev-btn <?= $esPAct ? 'cy-rev-btn-primary' : '' ?>"
                   title="<?= $cntPLote ?> lote(s) · <?= $cntPMuestra ?> muestra(s)">
                    <?= htmlspecialchars($pLabel, ENT_QUOTES, 'UTF-8') ?>
                    <span style="font-size:11px; opacity:0.85;">(<?= $cntPLote ?>)</span>
                </a>
            <?php endforeach; ?>
        </div>
        <input type="text" id="prox_op_buscar" oninput="filtrarTablaProximosOperaciones()" placeholder="Buscar por O/S, Reg., código de muestra o ensayo..." style="height:34px; padding:5px 12px; border:1px solid #CBD5E1; border-radius:8px; font-size:12.5px; min-width:250px; max-width:340px; width:100%;">
    </div>

    <?php if (empty($lotesProximosEnsayo)): ?>
        <div class="cy-rev-empty">
            <i class="fa-solid fa-calendar-check" style="font-size:28px; color:#64748B; display:block; margin-bottom:8px;"></i>
            <strong>No hay lotes próximos a ensayar en el período seleccionado (<?= htmlspecialchars($periodosUi[$periodoProximosActivo] ?? ($periodoProximosActivo . ' días'), ENT_QUOTES, 'UTF-8') ?>).</strong>
            <div style="margin-top:4px;">Las muestras aparecerán aquí automáticamente al ingresar sus días (7, 14, 28, 56 días) en Datos de Recepción. Pruebe otro período superior arriba.</div>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="cy-rev-table" id="tabla-proximos-operaciones">
                <thead>
                    <tr>
                        <th>Fecha / Edad (Recepción)</th>
                        <th>O/S · Hoja RT-FM-13</th>
                        <th>Ensayo y Lote FM-60</th>
                        <th>Muestras Próximas del Lote</th>
                        <th>Estado Final</th>
                        <th style="text-align:right;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($lotesProximosEnsayo as $lt):
                        $urg = (string)($lt['urgencia'] ?? 'programada');
                        $claseUrgPill = $urg === 'vencida' ? 'cy-pill-danger' : ($urg === 'hoy' ? 'cy-pill-warn' : ($urg === 'proxima' ? 'cy-pill-pend' : 'cy-pill-ok'));
                        $busqLt = mb_strtolower(
                            ($lt['codigo_os'] ?? '') . ' ' . ($lt['numero_registro'] ?? '') . ' ' . ($lt['cliente_nombre'] ?? '')
                            . ' ' . ($lt['nombre_proyecto'] ?? '') . ' ' . ($lt['nombre_ensayo'] ?? '')
                            . ' ' . implode(' ', $lt['codigos_muestras'] ?? []),
                            'UTF-8'
                        );
                        $estRecLt = (string)($lt['estado_recepcion'] ?? 'borrador');
                        $estCapLt = (string)($lt['estado_captura'] ?? 'pendiente');
                    ?>
                        <tr data-prox-busq="<?= htmlspecialchars($busqLt, ENT_QUOTES, 'UTF-8') ?>">
                            <td style="white-space:nowrap;">
                                <div style="font-weight:700; color:#0F172A; font-size:13.5px;">
                                    <?= htmlspecialchars(date('d/m/Y', strtotime((string)$lt['fecha_ensayo'])), ENT_QUOTES, 'UTF-8') ?>
                                </div>
                                <div style="display:flex; align-items:center; gap:5px; flex-wrap:wrap; margin-top:3px;">
                                    <span class="cy-pill <?= $claseUrgPill ?>" style="font-size:10.5px;">
                                        <?= htmlspecialchars((string)$lt['etiqueta_urgencia'], ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                    <?php if (!empty($lt['edad_dias'])): ?>
                                        <span class="cy-pill-multi" style="font-size:10.5px;"><?= (int)$lt['edad_dias'] ?> días</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <div style="font-family:monospace; font-weight:700; color:#1F3864;"><?= htmlspecialchars((string)$lt['codigo_os'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="font-size:12px; color:#475569;">Reg: <strong><?= htmlspecialchars((string)$lt['numero_registro'], ENT_QUOTES, 'UTF-8') ?></strong></div>
                                <div style="font-size:11.5px; color:#64748B;"><?= htmlspecialchars((string)$lt['cliente_nombre'], ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td>
                                <div style="font-weight:600; color:#0F172A;"><?= htmlspecialchars((string)$lt['nombre_ensayo'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap; margin-top:3px;">
                                    <span class="cy-pill-multi">
                                        <i class="fa-solid fa-layer-group"></i>
                                        Lote <?= (int)$lt['lote_indice_hoja'] ?>/<?= (int)$lt['total_lotes_hoja'] ?>
                                        <?php if ((int)($lt['total_partes'] ?? 1) > 1): ?>
                                            · Parte <?= (int)$lt['lote_parte'] ?>/<?= (int)$lt['total_partes'] ?>
                                        <?php endif; ?>
                                    </span>
                                    <?php if (!empty($lt['fecha_fabricacion'])): ?>
                                        <span style="font-size:11px; color:#64748B;">Fab: <?= htmlspecialchars(date('d/m/Y', strtotime((string)$lt['fecha_fabricacion'])), ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <div style="font-weight:700; font-family:monospace; color:#0369A1; font-size:12.5px;">
                                    <?= (int)$lt['cantidad_muestras'] ?> muestra(s)
                                    <?php if ((int)$lt['total_muestras_hoja'] > (int)$lt['cantidad_muestras']): ?>
                                        <span style="font-weight:500; color:#64748B; font-family:inherit;">de <?= (int)$lt['total_muestras_hoja'] ?></span>
                                    <?php endif; ?>
                                    · <?= htmlspecialchars((string)$lt['codigo_rango'], ENT_QUOTES, 'UTF-8') ?>
                                </div>
                                <div style="font-size:11px; color:#475569; font-family:monospace; margin-top:2px;">
                                    <?= htmlspecialchars(implode(', ', array_slice($lt['codigos_muestras'] ?? [], 0, 8)), ENT_QUOTES, 'UTF-8') ?><?= count($lt['codigos_muestras'] ?? []) > 8 ? ' (+' . (count($lt['codigos_muestras']) - 8) . ')' : '' ?>
                                </div>
                            </td>
                            <td style="white-space:nowrap;">
                                <div style="display:flex; flex-direction:column; gap:4px; align-items:flex-start;">
                                    <span class="cy-pill <?= $estRecLt === 'aprobada' ? 'cy-pill-ok' : ($estRecLt === 'devuelta' ? 'cy-pill-danger' : 'cy-pill-pend') ?>" style="font-size:10.5px;">
                                        Rec: <?= htmlspecialchars(ucfirst(str_replace('_', ' ', $estRecLt)), ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                    <span class="cy-pill <?= $estCapLt === 'aprobada' ? 'cy-pill-ok' : ($estCapLt === 'devuelta' ? 'cy-pill-danger' : 'cy-pill-warn') ?>" style="font-size:10.5px;">
                                        Cap: <?= htmlspecialchars(ucfirst(str_replace('_', ' ', $estCapLt)), ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                </div>
                            </td>
                            <td style="text-align:right; white-space:nowrap;">
                                <div style="display:inline-flex; gap:6px; flex-wrap:wrap; justify-content:flex-end;">
                                    <?php if ((int)($lt['id_detalle_cotizacion'] ?? 0) > 0): ?>
                                        <a href="/Cycsa/publico/operaciones/documento?id_detalle=<?= (int)$lt['id_detalle_cotizacion'] ?><?= (int)$lt['id_hoja'] > 0 ? '&id_hoja=' . (int)$lt['id_hoja'] : '' ?>" class="cy-rev-btn cy-rev-btn-primary" title="Revisar todas las muestras en el documento oficial del ensayo y dictaminar">
                                            <i class="fa-solid fa-file-lines"></i> Ver documento
                                        </a>
                                    <?php endif; ?>
                                    <a href="<?= htmlspecialchars((string)$lt['url_fm60'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" class="cy-rev-btn" title="Imprimir Hoja RT-FM-60 individual de este lote próximo">
                                        <i class="fa-solid fa-file-pdf"></i> RT-FM-60 Lote
                                    </a>
                                    <button type="button" class="cy-rev-btn" onclick="abrirDetalleRecepcionRevision(<?= (int)$lt['id_hoja'] ?>, <?= htmlspecialchars(json_encode((string)$lt['codigo_os']), ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars(json_encode((string)$lt['numero_registro']), ENT_QUOTES, 'UTF-8') ?>)">
                                        <i class="fa-solid fa-eye"></i> Revisar datos
                                    </button>
                                    <a href="<?= htmlspecialchars((string)$lt['url_laboratorio'], ENT_QUOTES, 'UTF-8') ?>" class="cy-rev-btn" title="Abrir lote en Laboratorio">
                                        <i class="fa-solid fa-flask"></i> Lab
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php elseif ($esVistaRevisionUnificada): ?>
<?php $gruposCapturaRev = $agruparSolicitudesMultiEnsayo($solicitudesCapturaRevision); ?>
<div class="cy-rev-card">
    <div style="padding:12px 16px; border-bottom:1px solid #E2E8F0; background:#F8FAFC; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
        <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;" id="rev-unif-filtros">
            <button type="button" class="cy-rev-btn <?= $filtroAreaRevInicial === 'todos' ? 'cy-rev-btn-primary' : '' ?>" data-rev-area="todos" onclick="filtrarTablaRevisionUnificada('todos', this)">
                Todos (<?= $cntRevTotal ?>)
            </button>
            <button type="button" class="cy-rev-btn <?= $filtroAreaRevInicial === 'recepcion' ? 'cy-rev-btn-primary' : '' ?>" data-rev-area="recepcion" onclick="filtrarTablaRevisionUnificada('recepcion', this)">
                <i class="fa-solid fa-inbox"></i> Recepción (<?= $cntRecRev ?>)
            </button>
            <button type="button" class="cy-rev-btn <?= $filtroAreaRevInicial === 'captura' ? 'cy-rev-btn-primary' : '' ?>" data-rev-area="captura" onclick="filtrarTablaRevisionUnificada('captura', this)">
                <i class="fa-solid fa-microscope"></i> Captura Técnica (<?= $cntCapRev ?>)
            </button>
        </div>
        <input type="text" id="rev_unif_buscar" oninput="filtrarTablaRevisionUnificada()" placeholder="Buscar por O/S, Reg., cliente o ensayo..." style="height:34px; padding:5px 12px; border:1px solid #CBD5E1; border-radius:8px; font-size:12.5px; min-width:240px; max-width:340px; width:100%;">
    </div>

    <?php if (empty($solicitudesRecepcionRevision) && empty($gruposCapturaRev)): ?>
        <div class="cy-rev-empty">
            <i class="fa-solid fa-circle-check" style="font-size:28px; color:#15803D; display:block; margin-bottom:8px;"></i>
            <strong>No hay revisiones pendientes de Recepción ni de Captura Técnica.</strong>
            <div style="margin-top:4px;">Cuando Recepción envíe una hoja RT-FM-13 o un técnico remita resultados desde Captura Técnica, aparecerán aquí en esta misma tabla para revisar, aprobar o devolver.</div>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="cy-rev-table" id="tabla-revisiones-unificada">
                <thead>
                    <tr>
                        <th>Origen</th>
                        <th>O/S · Hoja</th>
                        <th>Ensayo / Detalle</th>
                        <th>Enviado por / Estado</th>
                        <th style="text-align:right;">Acciones de Revisión</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($solicitudesRecepcionRevision as $sr):
                        $busqRecRow = mb_strtolower(trim($sr['codigo_os'] . ' ' . $sr['numero_registro'] . ' ' . $sr['cliente_nombre'] . ' ' . $sr['nombre_proyecto'] . ' ' . $sr['descripcion']), 'UTF-8');
                    ?>
                        <tr data-rev-area="recepcion" data-rev-busq="<?= htmlspecialchars($busqRecRow, ENT_QUOTES, 'UTF-8') ?>" <?= $filtroAreaRevInicial === 'captura' ? 'style="display:none;"' : '' ?>>
                            <td>
                                <span class="cy-pill" style="background:#EEF2F9; color:#1F3864; border:1px solid #C7D4EA;">
                                    <i class="fa-solid fa-inbox"></i> Recepción
                                </span>
                            </td>
                            <td>
                                <div style="font-family:monospace; font-weight:700; color:#1F3864;"><?= htmlspecialchars($sr['codigo_os'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="font-size:12px; color:#475569;">Reg: <strong><?= htmlspecialchars($sr['numero_registro'], ENT_QUOTES, 'UTF-8') ?></strong></div>
                                <div style="font-size:11.5px; color:#64748B;"><?= htmlspecialchars($sr['cliente_nombre'], ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td>
                                <div style="font-weight:600; color:#0F172A; display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                                    <span><?= htmlspecialchars($sr['nombre_proyecto'] ?: $sr['descripcion'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <span class="cy-pill cy-pill-pend" style="font-size:10.5px;"><?= (int)$sr['total_muestras'] ?> muestra(s)</span>
                                </div>
                                <div style="font-size:11.5px; color:#64748B; margin-top:2px;">
                                    <?php if (!empty($sr['ensayos_nombres']) && count($sr['ensayos_nombres']) > 1): ?>
                                        <?= htmlspecialchars(implode(' · ', array_slice($sr['ensayos_nombres'], 0, 3)), ENT_QUOTES, 'UTF-8') ?><?= count($sr['ensayos_nombres']) > 3 ? ' (+' . (count($sr['ensayos_nombres']) - 3) . ')' : '' ?>
                                    <?php else: ?>
                                        <?= htmlspecialchars($sr['descripcion'], ENT_QUOTES, 'UTF-8') ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <div style="font-size:12.5px; font-weight:600;"><?= htmlspecialchars($sr['enviado_por'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="font-size:11.5px; color:#64748B;"><?= htmlspecialchars($sr['fecha_envio'] ?: '--', ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="margin-top:3px;"><span class="cy-pill cy-pill-warn" style="font-size:10.5px;">Recepción en revisión</span></div>
                            </td>
                            <td style="text-align:right;">
                                <div style="display:inline-flex; gap:6px; flex-wrap:wrap; justify-content:flex-end;">
                                    <?php if ((int)($sr['id_detalle_principal'] ?? 0) > 0): ?>
                                        <a href="/Cycsa/publico/operaciones/documento?id_detalle=<?= (int)$sr['id_detalle_principal'] ?>&id_hoja=<?= (int)$sr['id_hoja'] ?>" class="cy-rev-btn cy-rev-btn-primary" title="Abrir documento oficial del ensayo con todas las muestras para revisar, aprobar o devolver">
                                            <i class="fa-solid fa-file-lines"></i> Ver documento
                                        </a>
                                    <?php endif; ?>
                                    <button type="button" class="cy-rev-btn" onclick="abrirInspectorRecepcionOp(<?= (int)$sr['id_hoja'] ?>)">
                                        <i class="fa-solid fa-eye"></i> Revisar datos
                                    </button>
                                    <?php if ($puedeAprobarOp): ?>
                                        <form method="POST" action="/Cycsa/publico/operaciones/aprobar-recepcion" style="display:inline;" onsubmit="return confirm('¿Confirmar aprobación de los datos de Recepción de esta hoja RT-FM-13?');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfTokenRev, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="id_hoja" value="<?= (int)$sr['id_hoja'] ?>">
                                            <input type="hidden" name="redirect_to" value="/Cycsa/publico/operaciones?vista=revisiones">
                                            <button type="submit" class="cy-rev-btn cy-rev-btn-approve">
                                                <i class="fa-solid fa-check"></i> Aprobar
                                            </button>
                                        </form>
                                        <button type="button" class="cy-rev-btn cy-rev-btn-return" onclick="abrirModalDevolverRecepcionOp(<?= (int)$sr['id_hoja'] ?>, '<?= htmlspecialchars(addslashes($sr['codigo_os'] . ' · Reg ' . $sr['numero_registro']), ENT_QUOTES, 'UTF-8') ?>')">
                                            <i class="fa-solid fa-rotate-left"></i> Devolver
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                    <?php
                    foreach ($gruposCapturaRev as $grpCap):
                        $cntItemsCap = count($grpCap['items']);
                        $esGrupoMultiCap = ($cntItemsCap > 1);
                        $grpIdCap = 'cap_' . (int)$grpCap['id_os'] . '_' . (int)$grpCap['id_hoja'];
                        $recAprGrp = ($grpCap['estado_recepcion'] === 'aprobada');
                        if ($esGrupoMultiCap):
                            $mapaGruposVentanaOp[$grpIdCap] = [
                                'vista' => 'captura_revision',
                                'codigo_os' => $grpCap['codigo_os'],
                                'numero_registro' => $grpCap['numero_registro'],
                                'cliente_nombre' => $grpCap['cliente_nombre'],
                                'nombre_proyecto' => $grpCap['nombre_proyecto'],
                                'estado_recepcion' => $grpCap['estado_recepcion'],
                                'total_ensayos_hoja' => (int)$grpCap['total_ensayos_hoja'],
                                'aprobados_hoja' => (int)$grpCap['aprobados_hoja'],
                                'items' => $grpCap['items'],
                            ];
                            $primerCap = $grpCap['items'][0];
                            $nombresCapPreview = array_map(static fn($it) => (string)($it['descripcion'] ?? 'Ensayo'), array_slice($grpCap['items'], 0, 2));
                            $textoPreviewCap = implode(', ', $nombresCapPreview) . ($cntItemsCap > 2 ? (' +' . ($cntItemsCap - 2) . ' más') : '');
                            $busqCapGrp = mb_strtolower(trim($grpCap['codigo_os'] . ' ' . $grpCap['numero_registro'] . ' ' . $grpCap['cliente_nombre'] . ' ' . implode(' ', array_map(static fn($it) => (string)($it['descripcion'] ?? ''), $grpCap['items']))), 'UTF-8');
                            $hayCcPendCap = false;
                            $hayCcConfCap = false;
                            foreach ($grpCap['items'] as $itCc) {
                                if ((int)($itCc['cc_total_replicas'] ?? 0) > 0) {
                                    if (empty($itCc['cc_puede_aprobar'])) {
                                        $hayCcPendCap = true;
                                    } else {
                                        $hayCcConfCap = true;
                                    }
                                }
                            }
                    ?>
                        <tr class="cy-rev-group-row" data-rev-area="captura" data-rev-busq="<?= htmlspecialchars($busqCapGrp, ENT_QUOTES, 'UTF-8') ?>" <?= $filtroAreaRevInicial === 'recepcion' ? 'style="display:none;"' : '' ?> onclick="if(!event.target.closest('button,a,form')) abrirSelectorEnsayosOp('<?= htmlspecialchars($grpIdCap, ENT_QUOTES, 'UTF-8') ?>')">
                            <td>
                                <span class="cy-pill" style="background:#E0E7FF; color:#3730A3; border:1px solid #C7D2FE;">
                                    <i class="fa-solid fa-microscope"></i> Captura Técnica
                                </span>
                            </td>
                            <td>
                                <div style="font-family:monospace; font-weight:700; color:#1F3864;"><?= htmlspecialchars($grpCap['codigo_os'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="font-size:12px; color:#475569;">Reg: <strong><?= htmlspecialchars($grpCap['numero_registro'], ENT_QUOTES, 'UTF-8') ?></strong></div>
                                <div style="font-size:11.5px; color:#64748B;"><?= htmlspecialchars($grpCap['cliente_nombre'], ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td>
                                <div style="font-weight:600; color:#0F172A; display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                                    <span><?= $cntItemsCap ?> ensayos por revisar</span>
                                    <span style="font-size:11.5px; font-weight:600; color:#64748B;">(<?= (int)$grpCap['total_ensayos_hoja'] ?> total · <?= (int)$grpCap['aprobados_hoja'] ?> aprob.)</span>
                                </div>
                                <div style="font-size:11.5px; color:#64748B; margin-top:2px;"><?= htmlspecialchars($textoPreviewCap, ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td>
                                <div style="font-size:12.5px; font-weight:600;"><?= htmlspecialchars((string)($primerCap['enviado_por'] ?? '--'), ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="font-size:11.5px; color:#64748B;"><?= htmlspecialchars((string)($primerCap['fecha_envio'] ?: '--'), ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="margin-top:3px; display:flex; gap:4px; flex-wrap:wrap;">
                                    <?php if ($recAprGrp): ?>
                                        <span class="cy-pill cy-pill-ok" style="font-size:10.5px;">Recepción aprobada</span>
                                    <?php elseif ($grpCap['estado_recepcion'] === 'en_revision'): ?>
                                        <span class="cy-pill cy-pill-warn" style="font-size:10.5px;">Recepción en revisión</span>
                                    <?php else: ?>
                                        <span class="cy-pill cy-pill-pend" style="font-size:10.5px;">Recepción pendiente</span>
                                    <?php endif; ?>
                                    <?php if ($hayCcPendCap): ?>
                                        <span class="cy-pill cy-pill-danger" style="font-size:10.5px;">CC -CR pendiente</span>
                                    <?php elseif ($hayCcConfCap): ?>
                                        <span class="cy-pill cy-pill-ok" style="font-size:10.5px;">CC -CR conforme</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td style="text-align:right;">
                                <div style="display:inline-flex; gap:6px; flex-wrap:wrap; justify-content:flex-end;">
                                    <button type="button" class="cy-rev-btn cy-rev-btn-primary" onclick="abrirSelectorEnsayosOp('<?= htmlspecialchars($grpIdCap, ENT_QUOTES, 'UTF-8') ?>')">
                                        <i class="fa-solid fa-layer-group"></i> Ver ensayos (<?= $cntItemsCap ?>)
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php else:
                        $sc = $grpCap['items'][0];
                        $recApr = ($sc['estado_recepcion'] === 'aprobada');
                        $urlMat = '/Cycsa/publico/operaciones/captura-matriz?id_detalle=' . (int)$sc['id_detalle'] . ((int)$sc['id_hoja'] > 0 ? '&id_hoja=' . (int)$sc['id_hoja'] : '');
                        $urlDocCap = '/Cycsa/publico/operaciones/documento?id_detalle=' . (int)$sc['id_detalle'] . ((int)$sc['id_hoja'] > 0 ? '&id_hoja=' . (int)$sc['id_hoja'] : '');
                        $busqCapRow = mb_strtolower(trim($sc['codigo_os'] . ' ' . $sc['numero_registro'] . ' ' . $sc['cliente_nombre'] . ' ' . $sc['descripcion'] . ' ' . $sc['codigo_servicio']), 'UTF-8');
                    ?>
                        <tr data-rev-area="captura" data-rev-busq="<?= htmlspecialchars($busqCapRow, ENT_QUOTES, 'UTF-8') ?>" <?= $filtroAreaRevInicial === 'recepcion' ? 'style="display:none;"' : '' ?>>
                            <td>
                                <span class="cy-pill" style="background:#E0E7FF; color:#3730A3; border:1px solid #C7D2FE;">
                                    <i class="fa-solid fa-microscope"></i> Captura Técnica
                                </span>
                            </td>
                            <td>
                                <div style="font-family:monospace; font-weight:700; color:#1F3864;"><?= htmlspecialchars($sc['codigo_os'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="font-size:12px; color:#475569;">Reg: <strong><?= htmlspecialchars($sc['numero_registro'], ENT_QUOTES, 'UTF-8') ?></strong></div>
                                <div style="font-size:11.5px; color:#64748B;"><?= htmlspecialchars($sc['cliente_nombre'], ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td>
                                <div style="font-weight:600; color:#0F172A; display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                                    <span><?= htmlspecialchars($sc['descripcion'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php if (!empty($sc['es_compactacion'])): ?>
                                        <span class="cy-pill-comp">Compactación</span>
                                    <?php endif; ?>
                                </div>
                                <?php if ($sc['codigo_servicio'] !== ''): ?>
                                    <span style="font-size:11px; font-family:monospace; color:#1F3864; font-weight:700;"><?= htmlspecialchars($sc['codigo_servicio'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div style="font-size:12.5px; font-weight:600;"><?= htmlspecialchars($sc['enviado_por'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="font-size:11.5px; color:#64748B;"><?= htmlspecialchars($sc['fecha_envio'] ?: '--', ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="margin-top:3px; display:flex; gap:4px; flex-wrap:wrap;">
                                    <?php if ($recApr): ?>
                                        <span class="cy-pill cy-pill-ok" style="font-size:10.5px;">Recepción aprobada</span>
                                    <?php elseif ($sc['estado_recepcion'] === 'en_revision'): ?>
                                        <span class="cy-pill cy-pill-warn" style="font-size:10.5px;">Recepción en revisión</span>
                                    <?php else: ?>
                                        <span class="cy-pill cy-pill-pend" style="font-size:10.5px;">Recepción pendiente</span>
                                    <?php endif; ?>
                                    <?php if ((int)$sc['cc_total_replicas'] > 0): ?>
                                        <?php if ($sc['cc_puede_aprobar']): ?>
                                            <span class="cy-pill cy-pill-ok" style="font-size:10.5px;">CC -CR conforme</span>
                                        <?php else: ?>
                                            <span class="cy-pill cy-pill-danger" style="font-size:10.5px;" title="<?= htmlspecialchars($sc['cc_motivo_bloqueo'], ENT_QUOTES, 'UTF-8') ?>">CC -CR pendiente</span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td style="text-align:right;">
                                <div style="display:inline-flex; gap:6px; flex-wrap:wrap; justify-content:flex-end;">
                                    <a href="<?= $urlDocCap ?>" class="cy-rev-btn cy-rev-btn-primary" title="Ver documento oficial del ensayo con todas las muestras para aprobar o devolver al responsable">
                                        <i class="fa-solid fa-file-lines"></i> Ver documento
                                    </a>
                                    <a href="<?= $urlMat ?>" class="cy-rev-btn">
                                        <i class="fa-solid fa-table-cells"></i> Revisar matriz
                                    </a>
                                    <?php if ($puedeAprobarOp): ?>
                                        <form method="POST" action="/Cycsa/publico/operaciones/aprobar-matriz-producto" style="display:inline;" onsubmit="return confirm('¿Confirmar aprobación técnica de estos resultados?');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfTokenRev, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="id_detalle" value="<?= (int)$sc['id_detalle'] ?>">
                                            <input type="hidden" name="id_hoja" value="<?= (int)$sc['id_hoja'] ?>">
                                            <input type="hidden" name="redirect_to" value="/Cycsa/publico/operaciones?vista=revisiones">
                                            <button type="submit" class="cy-rev-btn cy-rev-btn-approve" <?= !$sc['cc_puede_aprobar'] ? 'disabled title="' . htmlspecialchars($sc['cc_motivo_bloqueo'], ENT_QUOTES, 'UTF-8') . '" style="opacity:0.5;cursor:not-allowed;"' : '' ?>>
                                                <i class="fa-solid fa-check"></i> Aprobar
                                            </button>
                                        </form>
                                        <button type="button" class="cy-rev-btn cy-rev-btn-return" onclick="abrirModalDevolverMatrizOp(<?= (int)$sc['id_detalle'] ?>, <?= (int)$sc['id_hoja'] ?>, '<?= htmlspecialchars(addslashes($sc['codigo_os'] . ' · ' . $sc['descripcion']), ENT_QUOTES, 'UTF-8') ?>')">
                                            <i class="fa-solid fa-rotate-left"></i> Devolver
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php elseif ($vistaActiva === 'devueltas'): ?>
<div class="cy-rev-card">
    <?php if (empty($solicitudesDevueltas)): ?>
        <div class="cy-rev-empty">
            <i class="fa-solid fa-check-double" style="font-size:26px; color:#15803D; display:block; margin-bottom:8px;"></i>
            <strong>Sin solicitudes devueltas u observadas actualmente.</strong>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="cy-rev-table">
                <thead>
                    <tr>
                        <th>Origen</th>
                        <th>O/S · Hoja</th>
                        <th>Detalle / Ensayo</th>
                        <th>Motivo de Devolución</th>
                        <th style="text-align:right;">Seguimiento</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $gruposDevueltas = $agruparSolicitudesMultiEnsayo($solicitudesDevueltas);
                    foreach ($gruposDevueltas as $grpDev):
                        $cntItemsDev = count($grpDev['items']);
                        $esGrupoMultiDev = ($cntItemsDev > 1);
                        $grpIdDev = 'dev_' . (int)$grpDev['id_os'] . '_' . (int)$grpDev['id_hoja'];
                        if ($esGrupoMultiDev):
                            $mapaGruposVentanaOp[$grpIdDev] = [
                                'vista' => 'devueltas',
                                'codigo_os' => $grpDev['codigo_os'],
                                'numero_registro' => $grpDev['numero_registro'],
                                'cliente_nombre' => $grpDev['cliente_nombre'],
                                'nombre_proyecto' => $grpDev['nombre_proyecto'],
                                'estado_recepcion' => $grpDev['estado_recepcion'],
                                'total_ensayos_hoja' => (int)$grpDev['total_ensayos_hoja'],
                                'aprobados_hoja' => (int)$grpDev['aprobados_hoja'],
                                'items' => $grpDev['items'],
                            ];
                            $tieneRecDev = false;
                            $tieneCapDev = false;
                            foreach ($grpDev['items'] as $itD) {
                                if (($itD['tipo'] ?? '') === 'recepcion') $tieneRecDev = true;
                                else $tieneCapDev = true;
                            }
                            $primerDev = $grpDev['items'][0];
                            $lblOrigenDev = ($tieneRecDev && $tieneCapDev) ? 'Recepción / Captura' : ($tieneRecDev ? 'Recepción' : 'Captura Técnica');
                            $clsOrigenDev = ($tieneRecDev && !$tieneCapDev) ? 'cy-pill-warn' : 'cy-pill-danger';
                    ?>
                        <tr class="cy-rev-group-row" onclick="if(!event.target.closest('button,a,form')) abrirSelectorEnsayosOp('<?= htmlspecialchars($grpIdDev, ENT_QUOTES, 'UTF-8') ?>')">
                            <td>
                                <span class="cy-pill <?= $clsOrigenDev ?>"><?= $lblOrigenDev ?></span>
                            </td>
                            <td>
                                <div style="font-family:monospace; font-weight:700; color:#1F3864;"><?= htmlspecialchars($grpDev['codigo_os'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="font-size:12px; color:#475569;">Reg: <strong><?= htmlspecialchars($grpDev['numero_registro'], ENT_QUOTES, 'UTF-8') ?></strong></div>
                            </td>
                            <td>
                                <div style="font-weight:600; color:#0F172A;"><?= $cntItemsDev ?> ensayos devueltos</div>
                                <div style="font-size:11.5px; color:#64748B;"><?= htmlspecialchars($grpDev['cliente_nombre'], ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td style="max-width:340px; font-size:12.5px; color:#991B1B;">
                                <?= htmlspecialchars((string)($primerDev['motivo_devolucion'] ?: 'Devuelta para corrección.'), ENT_QUOTES, 'UTF-8') ?>
                                <?php if ($cntItemsDev > 1): ?>
                                    <span style="color:#64748B; font-size:11.5px;">(+<?= ($cntItemsDev - 1) ?> más)</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right;">
                                <button type="button" class="cy-rev-btn cy-rev-btn-primary" onclick="abrirSelectorEnsayosOp('<?= htmlspecialchars($grpIdDev, ENT_QUOTES, 'UTF-8') ?>')">
                                    <i class="fa-solid fa-layer-group"></i> Ver ensayos (<?= $cntItemsDev ?>)
                                </button>
                            </td>
                        </tr>
                    <?php else:
                        $sd = $grpDev['items'][0];
                        $esRecDev = ($sd['tipo'] === 'recepcion');
                    ?>
                        <tr>
                            <td>
                                <span class="cy-pill <?= $esRecDev ? 'cy-pill-warn' : 'cy-pill-danger' ?>">
                                    <?= $esRecDev ? 'Recepción' : 'Captura Técnica' ?>
                                </span>
                            </td>
                            <td>
                                <div style="font-family:monospace; font-weight:700; color:#1F3864;"><?= htmlspecialchars($sd['codigo_os'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="font-size:12px; color:#475569;">Reg: <strong><?= htmlspecialchars($sd['numero_registro'], ENT_QUOTES, 'UTF-8') ?></strong></div>
                            </td>
                            <td>
                                <div style="font-weight:600; display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                                    <span><?= htmlspecialchars($sd['descripcion'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php if (!empty($sd['es_compactacion'])): ?>
                                        <span class="cy-pill-comp">Compactación</span>
                                    <?php endif; ?>
                                </div>
                                <div style="font-size:11.5px; color:#64748B;"><?= htmlspecialchars($sd['cliente_nombre'], ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td style="max-width:340px; font-size:12.5px; color:#991B1B;">
                                <?= htmlspecialchars($sd['motivo_devolucion'] ?: 'Devuelta para corrección.', ENT_QUOTES, 'UTF-8') ?>
                            </td>
                            <td style="text-align:right;">
                                <?php if ($esRecDev): ?>
                                    <a href="/Cycsa/publico/ordenes-servicio?id_os=<?= (int)$sd['id_os'] ?>&recepcion_hoja=<?= (int)$sd['id_hoja'] ?>" class="cy-rev-btn">
                                        <i class="fa-solid fa-pen-to-square"></i> Corregir en Recepción
                                    </a>
                                <?php else: ?>
                                    <div style="display:inline-flex; gap:6px; flex-wrap:wrap; justify-content:flex-end;">
                                        <a href="/Cycsa/publico/operaciones/documento?id_detalle=<?= (int)$sd['id_detalle'] ?><?= (int)$sd['id_hoja'] > 0 ? '&id_hoja=' . (int)$sd['id_hoja'] : '' ?>" class="cy-rev-btn cy-rev-btn-primary">
                                            <i class="fa-solid fa-file-lines"></i> Ver documento
                                        </a>
                                        <a href="/Cycsa/publico/operaciones/captura-matriz?id_detalle=<?= (int)$sd['id_detalle'] ?><?= (int)$sd['id_hoja'] > 0 ? '&id_hoja=' . (int)$sd['id_hoja'] : '' ?>" class="cy-rev-btn">
                                            <i class="fa-solid fa-flask"></i> Ver matriz
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php elseif ($vistaActiva === 'aprobadas'): ?>
<div class="cy-rev-card">
    <?php if (empty($solicitudesAprobadas)): ?>
        <div class="cy-rev-empty">
            <i class="fa-solid fa-folder-open" style="font-size:26px; color:#64748B; display:block; margin-bottom:8px;"></i>
            <strong>Aún no hay solicitudes aprobadas en esta vista.</strong>
            <div style="margin-top:4px;">Apruebe los datos en las pestañas <em>Recepción por revisar</em> y <em>Captura Técnica por revisar</em> para habilitar Laboratorio e informes oficiales.</div>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="cy-rev-table">
                <thead>
                    <tr>
                        <th>O/S · Hoja</th>
                        <th>Cliente y Ensayo</th>
                        <th>Recepción</th>
                        <th>Captura Técnica</th>
                        <th style="text-align:right;">Laboratorio e Informes</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $gruposAprobadas = $agruparSolicitudesMultiEnsayo($solicitudesAprobadas);
                    foreach ($gruposAprobadas as $grpApr):
                        $cntItemsApr = count($grpApr['items']);
                        $esGrupoMultiApr = ($cntItemsApr > 1);
                        $grpIdApr = 'apr_' . (int)$grpApr['id_os'] . '_' . (int)$grpApr['id_hoja'];
                        if ($esGrupoMultiApr):
                            $mapaGruposVentanaOp[$grpIdApr] = [
                                'vista' => 'aprobadas',
                                'codigo_os' => $grpApr['codigo_os'],
                                'numero_registro' => $grpApr['numero_registro'],
                                'cliente_nombre' => $grpApr['cliente_nombre'],
                                'nombre_proyecto' => $grpApr['nombre_proyecto'],
                                'estado_recepcion' => $grpApr['estado_recepcion'],
                                'total_ensayos_hoja' => (int)$grpApr['total_ensayos_hoja'],
                                'aprobados_hoja' => (int)$grpApr['aprobados_hoja'],
                                'items' => $grpApr['items'],
                            ];
                            $recOkGrp = ($grpApr['estado_recepcion'] === 'aprobada');
                            $totEnsAprGrp = max($cntItemsApr, (int)$grpApr['total_ensayos_hoja']);
                            $cntAprGrp = (int)$grpApr['aprobados_hoja'];
                            $todasCapOkGrp = ($cntAprGrp >= $totEnsAprGrp && $totEnsAprGrp > 0);
                            $nombresAprPreview = array_map(static fn($it) => (string)($it['descripcion'] ?? 'Ensayo'), array_slice($grpApr['items'], 0, 2));
                            $textoPreviewApr = implode(', ', $nombresAprPreview) . ($cntItemsApr > 2 ? (' +' . ($cntItemsApr - 2) . ' más') : '');
                    ?>
                        <tr class="cy-rev-group-row" onclick="if(!event.target.closest('button,a,form')) abrirSelectorEnsayosOp('<?= htmlspecialchars($grpIdApr, ENT_QUOTES, 'UTF-8') ?>')">
                            <td>
                                <div style="font-family:monospace; font-weight:700; color:#1F3864;"><?= htmlspecialchars($grpApr['codigo_os'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="font-size:12px; color:#475569;">Reg: <strong><?= htmlspecialchars($grpApr['numero_registro'], ENT_QUOTES, 'UTF-8') ?></strong></div>
                            </td>
                            <td>
                                <div style="font-weight:600; color:#0F172A;"><?= $cntItemsApr ?> ensayos en esta hoja</div>
                                <div style="font-size:12px; color:#64748B;"><?= htmlspecialchars($grpApr['cliente_nombre'], ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($grpApr['nombre_proyecto'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="font-size:11.5px; color:#64748B; margin-top:2px;"><?= htmlspecialchars($textoPreviewApr, ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td>
                                <span class="cy-pill <?= $recOkGrp ? 'cy-pill-ok' : 'cy-pill-warn' ?>">
                                    <?= $recOkGrp ? 'Aprobada' : 'Pendiente' ?>
                                </span>
                            </td>
                            <td>
                                <span class="cy-pill <?= $todasCapOkGrp ? 'cy-pill-ok' : 'cy-pill-pend' ?>">
                                    <?= $todasCapOkGrp ? 'Aprobada' : ($cntAprGrp . '/' . $totEnsAprGrp . ' aprob.') ?>
                                </span>
                            </td>
                            <td style="text-align:right;">
                                <div style="display:inline-flex; gap:6px; flex-wrap:wrap; justify-content:flex-end;">
                                    <button type="button" class="cy-rev-btn cy-rev-btn-primary" onclick="abrirSelectorEnsayosOp('<?= htmlspecialchars($grpIdApr, ENT_QUOTES, 'UTF-8') ?>')">
                                        <i class="fa-solid fa-layer-group"></i> Ver ensayos (<?= $cntItemsApr ?>)
                                    </button>
                                    <a href="/Cycsa/publico/operaciones/ver?id_os=<?= (int)$grpApr['id_os'] ?>" class="cy-rev-btn">
                                        Detalle O/S
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php else:
                        $sa = $grpApr['items'][0];
                        $recOk = ($sa['estado_recepcion'] === 'aprobada');
                        $capOk = ($sa['estado_matriz'] === 'aprobada');
                        $ambosOk = ($recOk && $capOk);
                        $idH = (int)$sa['id_hoja'];
                        $idD = (int)$sa['id_detalle'];
                    ?>
                        <tr>
                            <td>
                                <div style="font-family:monospace; font-weight:700; color:#1F3864;"><?= htmlspecialchars($sa['codigo_os'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="font-size:12px; color:#475569;">Reg: <strong><?= htmlspecialchars($sa['numero_registro'], ENT_QUOTES, 'UTF-8') ?></strong></div>
                            </td>
                            <td>
                                <div style="font-weight:600; color:#0F172A; display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                                    <span><?= htmlspecialchars($sa['descripcion'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php if (!empty($sa['es_compactacion'])): ?>
                                        <span class="cy-pill-comp">Compactación</span>
                                    <?php endif; ?>
                                </div>
                                <div style="font-size:12px; color:#64748B;"><?= htmlspecialchars($sa['cliente_nombre'], ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($sa['nombre_proyecto'], ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td>
                                <span class="cy-pill <?= $recOk ? 'cy-pill-ok' : 'cy-pill-warn' ?>">
                                    <?= $recOk ? 'Aprobada' : 'Pendiente' ?>
                                </span>
                            </td>
                            <td>
                                <?php if (!empty($sa['es_compactacion'])): ?>
                                    <span class="cy-pill cy-pill-ok">No aplica (Compactación)</span>
                                <?php else: ?>
                                    <span class="cy-pill <?= $capOk ? 'cy-pill-ok' : 'cy-pill-pend' ?>">
                                        <?= $capOk ? 'Aprobada' : 'En proceso' ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right;">
                                <div style="display:inline-flex; gap:6px; flex-wrap:wrap; justify-content:flex-end;">
                                    <?php if (!empty($sa['es_compactacion']) && $idD > 0): ?>
                                        <a href="/Cycsa/publico/operaciones/captura-matriz?id_detalle=<?= $idD ?><?= $idH > 0 ? '&id_hoja=' . $idH : '' ?>" class="cy-rev-btn <?= $recOk ? 'cy-rev-btn-primary' : '' ?>">
                                            <i class="fa-solid fa-eye"></i> Visualizar matriz
                                        </a>
                                    <?php elseif ($idH > 0): ?>
                                        <a href="/Cycsa/publico/laboratorio/detalle-lote?id_hoja=<?= $idH ?><?= $idD > 0 ? '&id_detalle=' . $idD : '' ?>" class="cy-rev-btn <?= $ambosOk ? 'cy-rev-btn-primary' : '' ?>">
                                            <i class="fa-solid fa-flask-vial"></i> Laboratorio (Ensayar / Informes)
                                        </a>
                                    <?php endif; ?>
                                    <?php if (($ambosOk || (!empty($sa['es_compactacion']) && $recOk)) && $idD > 0): ?>
                                        <a href="/Cycsa/publico/operaciones/documento?id_detalle=<?= $idD ?><?= $idH > 0 ? '&id_hoja=' . $idH : '' ?>" class="cy-rev-btn">
                                            <i class="fa-solid fa-file-pdf" style="color:#DC2626;"></i> Documento
                                        </a>
                                    <?php endif; ?>
                                    <a href="/Cycsa/publico/operaciones/ver?id_os=<?= (int)$sa['id_os'] ?>" class="cy-rev-btn">
                                        Detalle O/S
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- MODAL INSPECTOR DE DATOS DE RECEPCIÓN PARA REVISIÓN EN OPERACIONES -->
<div id="modalInspectorRecepcionOp" style="display:none; position:fixed; inset:0; z-index:9999; background:rgba(15,23,42,0.62); backdrop-filter:blur(3px); align-items:center; justify-content:center; padding:18px;" onclick="if(event.target===this)cerrarInspectorRecepcionOp()">
    <div style="background:#FFFFFF; width:min(1360px, 96vw); max-height:92vh; border-radius:12px; display:flex; flex-direction:column; overflow:hidden; box-shadow:0 24px 48px rgba(15,23,42,0.28);">
        <div style="padding:14px 20px; border-bottom:1px solid #E2E8F0; display:flex; justify-content:space-between; align-items:center; gap:10px;">
            <div>
                <h4 style="margin:0; font-size:16px; font-weight:700; color:#1F3864;">Revisión de Datos de Recepción (RT-FM-13)</h4>
                <div id="insp_rec_subtitulo" style="font-size:12.5px; color:#64748B; margin-top:2px;">Cargando...</div>
            </div>
            <button type="button" onclick="cerrarInspectorRecepcionOp()" style="background:#F8FAFC; border:1px solid #CBD5E1; color:#475569; width:34px; height:34px; border-radius:8px; font-size:18px; cursor:pointer;">&times;</button>
        </div>
        <div id="insp_rec_body" style="padding:18px 20px; overflow-y:auto; flex:1; background:#F8FAFC;"></div>
        <div style="padding:12px 20px; border-top:1px solid #E2E8F0; background:#FFFFFF; display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap;">
            <button type="button" onclick="cerrarInspectorRecepcionOp()" class="cy-rev-btn">Cerrar</button>
            <?php if ($puedeAprobarOp): ?>
                <div style="display:flex; gap:8px; flex-wrap:wrap;">
                    <button type="button" id="insp_rec_btn_devolver" class="cy-rev-btn cy-rev-btn-return">
                        <i class="fa-solid fa-rotate-left"></i> Devolver con observación
                    </button>
                    <form id="insp_rec_form_aprobar" method="POST" action="/Cycsa/publico/operaciones/aprobar-recepcion" style="display:inline;">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfTokenRev, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="id_hoja" id="insp_rec_id_hoja_aprobar" value="0">
                        <input type="hidden" name="redirect_to" value="/Cycsa/publico/operaciones?vista=revisiones">
                        <button type="submit" class="cy-rev-btn cy-rev-btn-approve">
                            <i class="fa-solid fa-check"></i> Aprobar Recepción
                        </button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- MODAL DEVOLVER RECEPCIÓN CON OBSERVACIÓN -->
<div id="modalDevolverRecepcionOp" style="display:none; position:fixed; inset:0; z-index:10005; background:rgba(15,23,42,0.62); align-items:center; justify-content:center; padding:18px;">
    <div style="background:#FFFFFF; width:100%; max-width:500px; border-radius:12px; overflow:hidden; box-shadow:0 20px 45px rgba(15,23,42,0.28);">
        <form method="POST" action="/Cycsa/publico/operaciones/devolver-recepcion">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfTokenRev, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="id_hoja" id="dev_rec_id_hoja" value="0">
            <input type="hidden" name="redirect_to" value="/Cycsa/publico/operaciones?vista=revisiones">
            <div style="padding:14px 20px; border-bottom:1px solid #E2E8F0; display:flex; justify-content:space-between; align-items:center;">
                <h5 style="margin:0; font-size:15px; font-weight:700; color:#991B1B;">Devolver Datos de Recepción</h5>
                <button type="button" onclick="document.getElementById('modalDevolverRecepcionOp').style.display='none'" style="background:none; border:none; font-size:20px; color:#64748B; cursor:pointer;">&times;</button>
            </div>
            <div style="padding:16px 20px;">
                <div id="dev_rec_titulo" style="font-size:12.5px; color:#475569; margin-bottom:10px;"></div>
                <label for="dev_rec_motivo" style="display:block; font-size:12px; font-weight:700; color:#334155; margin-bottom:5px;">Motivo de devolución / observación (obligatorio):</label>
                <textarea name="motivo_devolucion" id="dev_rec_motivo" required minlength="5" rows="3" class="form-control" placeholder="Indique exactamente qué dato debe corregir Recepción..."></textarea>
            </div>
            <div style="padding:12px 20px; border-top:1px solid #E2E8F0; display:flex; justify-content:flex-end; gap:8px;">
                <button type="button" onclick="document.getElementById('modalDevolverRecepcionOp').style.display='none'" class="cy-rev-btn">Cancelar</button>
                <button type="submit" class="cy-rev-btn cy-rev-btn-return" style="background:#DC2626; border-color:#DC2626; color:#FFFFFF;">Devolver a Recepción</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL DEVOLVER MATRIZ TÉCNICA CON OBSERVACIÓN -->
<div id="modalDevolverMatrizOp" style="display:none; position:fixed; inset:0; z-index:10005; background:rgba(15,23,42,0.62); align-items:center; justify-content:center; padding:18px;">
    <div style="background:#FFFFFF; width:100%; max-width:500px; border-radius:12px; overflow:hidden; box-shadow:0 20px 45px rgba(15,23,42,0.28);">
        <form method="POST" action="/Cycsa/publico/operaciones/devolver-matriz-producto">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfTokenRev, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="id_detalle" id="dev_mat_id_detalle" value="0">
            <input type="hidden" name="id_hoja" id="dev_mat_id_hoja" value="0">
            <input type="hidden" name="redirect_to" value="/Cycsa/publico/operaciones?vista=revisiones">
            <div style="padding:14px 20px; border-bottom:1px solid #E2E8F0; display:flex; justify-content:space-between; align-items:center;">
                <h5 style="margin:0; font-size:15px; font-weight:700; color:#991B1B;">Devolver Resultados a Captura Técnica</h5>
                <button type="button" onclick="document.getElementById('modalDevolverMatrizOp').style.display='none'" style="background:none; border:none; font-size:20px; color:#64748B; cursor:pointer;">&times;</button>
            </div>
            <div style="padding:16px 20px;">
                <div id="dev_mat_titulo" style="font-size:12.5px; color:#475569; margin-bottom:10px;"></div>
                <label for="dev_mat_motivo" style="display:block; font-size:12px; font-weight:700; color:#334155; margin-bottom:5px;">Observación técnica (obligatoria):</label>
                <textarea name="motivo_devolucion" id="dev_mat_motivo" required minlength="5" rows="3" class="form-control" placeholder="Indique qué lectura o cálculo debe corregir el técnico..."></textarea>
            </div>
            <div style="padding:12px 20px; border-top:1px solid #E2E8F0; display:flex; justify-content:flex-end; gap:8px;">
                <button type="button" onclick="document.getElementById('modalDevolverMatrizOp').style.display='none'" class="cy-rev-btn">Cancelar</button>
                <button type="submit" class="cy-rev-btn cy-rev-btn-return" style="background:#DC2626; border-color:#DC2626; color:#FFFFFF;">Devolver al Técnico</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL VENTANA SELECTOR DE ENSAYOS (MULTI-ENSAYO CON BUSCADOR Y ACCIONES DIRECTAS) -->
<div id="modalSelectorEnsayosOp" style="display:none; position:fixed; inset:0; z-index:10002; background:rgba(15,23,42,0.62); backdrop-filter:blur(3px); align-items:center; justify-content:center; padding:18px;" onclick="if(event.target===this)cerrarSelectorEnsayosOp()">
    <div style="background:#FFFFFF; width:100%; max-width:1080px; max-height:90vh; border-radius:12px; display:flex; flex-direction:column; overflow:hidden; box-shadow:0 24px 52px rgba(15,23,42,0.3);">
        <div style="padding:14px 20px; border-bottom:1px solid #E2E8F0; display:flex; justify-content:space-between; align-items:center; gap:12px; background:#F8FAFC;">
            <div>
                <h4 id="sel_ens_titulo" style="margin:0; font-size:16px; font-weight:800; color:#1F3864;">Ensayos de la Orden de Servicio</h4>
                <div id="sel_ens_subtitulo" style="font-size:12.5px; color:#475569; margin-top:2px;">Seleccione qué ensayo revisar, aprobar o devolver</div>
            </div>
            <button type="button" onclick="cerrarSelectorEnsayosOp()" style="background:#FFFFFF; border:1px solid #CBD5E1; color:#475569; width:34px; height:34px; border-radius:8px; font-size:18px; cursor:pointer;">&times;</button>
        </div>
        <div style="padding:12px 20px; border-bottom:1px solid #E2E8F0; background:#FFFFFF; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
            <input type="text" id="sel_ens_buscar" oninput="renderSelectorEnsayosOp()" placeholder="Buscar ensayo por nombre, código o técnico..." style="flex:1; min-width:240px; max-width:420px; height:36px; padding:6px 12px; border:1px solid #CBD5E1; border-radius:8px; font-size:13px;">
            <div id="sel_ens_filtros" style="display:flex; gap:6px; flex-wrap:wrap; align-items:center;">
                <button type="button" class="cy-rev-btn cy-rev-btn-primary" data-sel-filtro="todos" onclick="setFiltroSelectorEnsayosOp('todos', this)">Todos</button>
                <button type="button" class="cy-rev-btn" data-sel-filtro="compactacion" onclick="setFiltroSelectorEnsayosOp('compactacion', this)">Compactación</button>
                <button type="button" class="cy-rev-btn" data-sel-filtro="cc" onclick="setFiltroSelectorEnsayosOp('cc', this)">Con réplica -CR</button>
            </div>
            <span id="sel_ens_conteo" style="font-size:12px; color:#64748B; font-weight:600;"></span>
        </div>
        <div id="sel_ens_body" style="padding:14px 20px; overflow-y:auto; flex:1; background:#F8FAFC;"></div>
        <div style="padding:11px 20px; border-top:1px solid #E2E8F0; background:#FFFFFF; display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap;">
            <span style="font-size:12px; color:#64748B;"><i class="fa-solid fa-circle-info me-1" style="color:#1F3864;"></i> Puede revisar en esta pestaña o abrir cada matriz en una nueva pestaña para comparar varios ensayos en paralelo.</span>
            <button type="button" onclick="cerrarSelectorEnsayosOp()" class="cy-rev-btn">Cerrar ventana</button>
        </div>
    </div>
</div>

<script>
(function() {
    const MAPA_GRUPOS_ENSAYOS_OP = <?= json_encode($mapaGruposVentanaOp, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const CSRF_REV_OP = <?= json_encode($csrfTokenRev, JSON_UNESCAPED_UNICODE) ?>;
    const PUEDE_APROBAR_OP = <?= $puedeAprobarOp ? 'true' : 'false' ?>;
    let grupoSelectorActivo = null;
    let filtroSelectorActivo = 'todos';

    function escOp(s) {
        return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    window.toggleGrupoEnsayosOp = function(grpId, btn) {
        const filas = document.querySelectorAll('tr[data-grupo-op="' + grpId + '"]');
        if (!filas.length) return;
        const estaOculto = (filas[0].style.display === 'none');
        filas.forEach(tr => { tr.style.display = estaOculto ? '' : 'none'; });
        if (btn) {
            btn.innerHTML = estaOculto
                ? '<i class="fa-solid fa-chevron-up"></i> Plegar'
                : '<i class="fa-solid fa-chevron-down"></i> Desplegar aquí';
        }
    };

    window.cerrarSelectorEnsayosOp = function() {
        const m = document.getElementById('modalSelectorEnsayosOp');
        if (m) m.style.display = 'none';
    };

    window.setFiltroSelectorEnsayosOp = function(filtro, btn) {
        filtroSelectorActivo = filtro || 'todos';
        document.querySelectorAll('#sel_ens_filtros button[data-sel-filtro]').forEach(b => {
            b.classList.remove('cy-rev-btn-primary');
        });
        if (btn) btn.classList.add('cy-rev-btn-primary');
        window.renderSelectorEnsayosOp();
    };

    window.abrirSelectorEnsayosOp = function(grpId) {
        const grp = MAPA_GRUPOS_ENSAYOS_OP[grpId];
        const modal = document.getElementById('modalSelectorEnsayosOp');
        if (!grp || !modal) return;
        grupoSelectorActivo = grp;
        filtroSelectorActivo = 'todos';
        const inp = document.getElementById('sel_ens_buscar');
        if (inp) inp.value = '';
        document.querySelectorAll('#sel_ens_filtros button[data-sel-filtro]').forEach(b => {
            b.classList.toggle('cy-rev-btn-primary', b.getAttribute('data-sel-filtro') === 'todos');
        });
        const tit = document.getElementById('sel_ens_titulo');
        const sub = document.getElementById('sel_ens_subtitulo');
        if (tit) tit.textContent = (grp.codigo_os || 'O/S') + ' · Reg. ' + (grp.numero_registro || '--') + ' (' + (grp.items || []).length + ' ensayos)';
        if (sub) sub.textContent = (grp.cliente_nombre || '--') + (grp.nombre_proyecto ? (' · ' + grp.nombre_proyecto) : '');
        window.renderSelectorEnsayosOp();
        modal.style.display = 'flex';
        if (inp) setTimeout(() => inp.focus(), 60);
    };

    window.renderSelectorEnsayosOp = function() {
        const grp = grupoSelectorActivo;
        const body = document.getElementById('sel_ens_body');
        const conteoEl = document.getElementById('sel_ens_conteo');
        if (!grp || !body) return;

        const q = (document.getElementById('sel_ens_buscar')?.value || '').trim().toLowerCase();
        const todos = Array.isArray(grp.items) ? grp.items : [];
        const filtrados = todos.filter(it => {
            if (filtroSelectorActivo === 'compactacion' && !it.es_compactacion) return false;
            if (filtroSelectorActivo === 'cc' && !(Number(it.cc_total_replicas || 0) > 0)) return false;
            if (q !== '') {
                const hay = (String(it.descripcion || '') + ' ' + String(it.codigo_servicio || '') + ' ' + String(it.enviado_por || '') + ' ' + String(it.motivo_devolucion || '')).toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });

        if (conteoEl) conteoEl.textContent = 'Mostrando ' + filtrados.length + ' de ' + todos.length;
        if (!filtrados.length) {
            body.innerHTML = '<div style="background:#FFFFFF; border:1px dashed #CBD5E1; border-radius:9px; padding:26px; text-align:center; color:#64748B;">No hay ensayos que coincidan con el filtro aplicado.</div>';
            return;
        }

        let html = '<div style="background:#FFFFFF; border:1px solid #E2E8F0; border-radius:9px; overflow:auto;"><table class="cy-rev-table"><thead><tr><th>#</th><th>Ensayo / Producto</th><th>Estado</th><th>Detalle / Técnico</th><th style="text-align:right;">Acciones</th></tr></thead><tbody>';
        filtrados.forEach((it, idx) => {
            const idDet = Number(it.id_detalle || 0);
            const idHoja = Number(it.id_hoja || 0);
            const qsHoja = idHoja > 0 ? '&id_hoja=' + idHoja : '';
            const urlMat = '/Cycsa/publico/operaciones/captura-matriz?id_detalle=' + idDet + qsHoja;
            const urlDoc = '/Cycsa/publico/operaciones/documento?id_detalle=' + idDet + qsHoja;
            const compBadge = it.es_compactacion ? ' <span class="cy-pill-comp">Compactación</span>' : '';
            const codSrv = it.codigo_servicio ? '<div style="font-size:11px; font-family:monospace; color:#1F3864; font-weight:700;">' + escOp(it.codigo_servicio) + '</div>' : '';

            let estadoHtml = '';
            let detalleHtml = '';
            let accionesHtml = '';

            if (grp.vista === 'captura_revision') {
                const ccHtml = Number(it.cc_total_replicas || 0) > 0
                    ? (it.cc_puede_aprobar ? '<div><span class="cy-pill cy-pill-ok" style="font-size:10.5px;">CC -CR conforme</span></div>' : '<div><span class="cy-pill cy-pill-danger" style="font-size:10.5px;">CC -CR pendiente</span></div>')
                    : '';
                estadoHtml = '<span class="cy-pill cy-pill-warn">En revisión</span>' + ccHtml;
                detalleHtml = '<div style="font-weight:600; font-size:12.5px;">' + escOp(it.enviado_por || '--') + '</div><div style="font-size:11.5px; color:#64748B;">' + escOp(it.fecha_envio || '--') + '</div>';
                accionesHtml = '<a href="' + urlDoc + '" class="cy-rev-btn cy-rev-btn-primary"><i class="fa-solid fa-file-lines"></i> Ver documento</a>'
                    + '<a href="' + urlMat + '" class="cy-rev-btn"><i class="fa-solid fa-table-cells"></i> Matriz</a>';
                if (PUEDE_APROBAR_OP) {
                    const disAttr = !it.cc_puede_aprobar ? ' disabled style="opacity:0.5;cursor:not-allowed;" title="' + escOp(it.cc_motivo_bloqueo || '') + '"' : '';
                    accionesHtml += '<form method="POST" action="/Cycsa/publico/operaciones/aprobar-matriz-producto" style="display:inline;" onsubmit="return confirm(\'¿Confirmar aprobación técnica de este ensayo?\');">'
                        + '<input type="hidden" name="csrf_token" value="' + escOp(CSRF_REV_OP) + '">'
                        + '<input type="hidden" name="id_detalle" value="' + idDet + '">'
                        + '<input type="hidden" name="id_hoja" value="' + idHoja + '">'
                        + '<input type="hidden" name="redirect_to" value="/Cycsa/publico/operaciones?vista=revisiones">'
                        + '<button type="submit" class="cy-rev-btn cy-rev-btn-approve"' + disAttr + '><i class="fa-solid fa-check"></i> Aprobar</button></form>'
                        + '<button type="button" class="cy-rev-btn cy-rev-btn-return" onclick="cerrarSelectorEnsayosOp(); abrirModalDevolverMatrizOp(' + idDet + ',' + idHoja + ',\'' + escOp((grp.codigo_os || '') + ' · ' + (it.descripcion || '')).replace(/\'/g, '\\\'') + '\')"><i class="fa-solid fa-rotate-left"></i> Devolver</button>';
                }
            } else if (grp.vista === 'devueltas') {
                const esRec = (it.tipo === 'recepcion');
                estadoHtml = '<span class="cy-pill ' + (esRec ? 'cy-pill-warn' : 'cy-pill-danger') + '">' + (esRec ? 'Recepción' : 'Captura Técnica') + '</span>';
                detalleHtml = '<div style="font-size:12px; color:#991B1B;">' + escOp(it.motivo_devolucion || 'Devuelta para corrección.') + '</div>';
                accionesHtml = esRec
                    ? '<a href="/Cycsa/publico/ordenes-servicio?id_os=' + Number(it.id_os || 0) + '&recepcion_hoja=' + idHoja + '" class="cy-rev-btn"><i class="fa-solid fa-pen-to-square"></i> Corregir Recepción</a>'
                    : '<a href="' + urlMat + '" class="cy-rev-btn"><i class="fa-solid fa-flask"></i> Ver matriz</a><a href="' + urlMat + '" target="_blank" class="cy-rev-btn" title="Abrir en nueva pestaña"><i class="fa-solid fa-arrow-up-right-from-square"></i></a>';
            } else {
                const recOk = (it.estado_recepcion === 'aprobada');
                const esCompModal = !!it.es_compactacion;
                const capOk = esCompModal ? recOk : (it.estado_matriz === 'aprobada');
                const ambosOk = (recOk && capOk);
                estadoHtml = esCompModal
                    ? '<span class="cy-pill cy-pill-ok">No aplica (Compactación)</span>'
                    : '<span class="cy-pill ' + (capOk ? 'cy-pill-ok' : 'cy-pill-pend') + '">' + (capOk ? 'Aprobada' : 'En proceso') + '</span>';
                detalleHtml = '<span style="font-size:12px; color:#475569;">Recepción: <strong>' + (recOk ? 'Aprobada' : 'Pendiente') + '</strong></span>';
                if (esCompModal && idDet > 0) {
                    accionesHtml += '<a href="' + urlMat + '" class="cy-rev-btn ' + (recOk ? 'cy-rev-btn-primary' : '') + '"><i class="fa-solid fa-eye"></i> Visualizar matriz</a>';
                } else if (idHoja > 0) {
                    accionesHtml += '<a href="/Cycsa/publico/laboratorio/detalle-lote?id_hoja=' + idHoja + (idDet > 0 ? '&id_detalle=' + idDet : '') + '" class="cy-rev-btn ' + (ambosOk ? 'cy-rev-btn-primary' : '') + '"><i class="fa-solid fa-flask-vial"></i> Laboratorio</a>';
                }
                if (ambosOk && idDet > 0) {
                    accionesHtml += '<a href="/Cycsa/publico/operaciones/documento?id_detalle=' + idDet + qsHoja + '" target="_blank" class="cy-rev-btn"><i class="fa-solid fa-file-pdf" style="color:#DC2626;"></i> Documento</a>';
                }
                if (!esCompModal && idDet > 0) {
                    accionesHtml += '<a href="' + urlMat + '" target="_blank" class="cy-rev-btn"><i class="fa-solid fa-table-cells"></i> Matriz</a>';
                }
            }

            html += '<tr>'
                + '<td style="font-weight:700; color:#64748B;">' + (idx + 1) + '</td>'
                + '<td><div style="font-weight:600; color:#0F172A;">' + escOp(it.descripcion || 'Ensayo') + compBadge + '</div>' + codSrv + '</td>'
                + '<td>' + estadoHtml + '</td>'
                + '<td>' + detalleHtml + '</td>'
                + '<td style="text-align:right;"><div style="display:inline-flex; gap:6px; flex-wrap:wrap; justify-content:flex-end;">' + accionesHtml + '</div></td>'
                + '</tr>';
        });
        html += '</tbody></table></div>';
        body.innerHTML = html;
    };

    window.cerrarInspectorRecepcionOp = function() {
        const m = document.getElementById('modalInspectorRecepcionOp');
        if (m) m.style.display = 'none';
    };

    let areaFiltroRevUnif = <?= json_encode($filtroAreaRevInicial, JSON_UNESCAPED_UNICODE) ?>;
    window.filtrarTablaRevisionUnificada = function(area, btn) {
        if (typeof area === 'string' && area !== '') {
            areaFiltroRevUnif = area;
            document.querySelectorAll('#rev-unif-filtros button[data-rev-area]').forEach(b => {
                b.classList.toggle('cy-rev-btn-primary', b.getAttribute('data-rev-area') === areaFiltroRevUnif);
            });
        }
        const q = (document.getElementById('rev_unif_buscar')?.value || '').trim().toLowerCase();
        const tbl = document.getElementById('tabla-revisiones-unificada');
        if (!tbl) return;
        tbl.querySelectorAll('tbody tr[data-rev-area]').forEach(tr => {
            const a = tr.getAttribute('data-rev-area') || '';
            const txt = tr.getAttribute('data-rev-busq') || '';
            const okArea = (areaFiltroRevUnif === 'todos' || a === areaFiltroRevUnif);
            const okQ = (q === '' || txt.includes(q));
            tr.style.display = (okArea && okQ) ? '' : 'none';
        });
    };

    window.abrirModalDevolverRecepcionOp = function(idHoja, titulo) {
        document.getElementById('dev_rec_id_hoja').value = String(idHoja || 0);
        document.getElementById('dev_rec_titulo').textContent = titulo || '';
        document.getElementById('dev_rec_motivo').value = '';
        document.getElementById('modalDevolverRecepcionOp').style.display = 'flex';
    };

    window.abrirModalDevolverMatrizOp = function(idDetalle, idHoja, titulo) {
        document.getElementById('dev_mat_id_detalle').value = String(idDetalle || 0);
        document.getElementById('dev_mat_id_hoja').value = String(idHoja || 0);
        document.getElementById('dev_mat_titulo').textContent = titulo || '';
        document.getElementById('dev_mat_motivo').value = '';
        document.getElementById('modalDevolverMatrizOp').style.display = 'flex';
    };

    window.abrirInspectorRecepcionOp = function(idHoja) {
        const modal = document.getElementById('modalInspectorRecepcionOp');
        const body = document.getElementById('insp_rec_body');
        const sub = document.getElementById('insp_rec_subtitulo');
        const inpApr = document.getElementById('insp_rec_id_hoja_aprobar');
        const btnDev = document.getElementById('insp_rec_btn_devolver');
        if (!modal || !body) return;
        modal.style.display = 'flex';
        if (sub) sub.textContent = 'Cargando datos de recepción...';
        body.innerHTML = '<div style="text-align:center; padding:36px; color:#64748B;"><i class="fa-solid fa-spinner fa-spin fa-2x"></i></div>';

        fetch('/Cycsa/publico/operaciones/detalle-recepcion-ajax?id_hoja=' + encodeURIComponent(idHoja), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(r => r.json())
        .then(res => {
            if (res.status !== 'success') {
                body.innerHTML = '<div style="color:#DC2626; padding:16px;">' + escOp(res.message || 'No se pudieron cargar los datos.') + '</div>';
                return;
            }
            const h = res.hoja || {};
            const muestras = Array.isArray(res.muestras) ? res.muestras : [];
            if (sub) sub.textContent = (h.codigo_os || '--') + ' · Reg: ' + (h.numero_registro || '--') + ' · ' + (h.cliente_nombre || '--');
            if (inpApr) inpApr.value = String(h.id || idHoja);
            if (btnDev) {
                btnDev.onclick = function() {
                    cerrarInspectorRecepcionOp();
                    abrirModalDevolverRecepcionOp(h.id || idHoja, (h.codigo_os || '') + ' · Reg ' + (h.numero_registro || ''));
                };
            }

            let html = '<div style="background:#FFFFFF; border:1px solid #E2E8F0; border-radius:9px; overflow:hidden; margin-bottom:14px;">'
                + '<table style="width:100%; border-collapse:collapse; font-size:12.5px;">'
                + '<thead><tr style="background:#F8FAFC; color:#475569; text-transform:uppercase; font-size:11px;">'
                + '<th style="padding:8px 12px; border-bottom:1px solid #E2E8F0; text-align:left;">Proyecto</th>'
                + '<th style="padding:8px 12px; border-bottom:1px solid #E2E8F0; text-align:left;">Llegada al lab</th>'
                + '<th style="padding:8px 12px; border-bottom:1px solid #E2E8F0; text-align:left;">Entrega</th>'
                + '<th style="padding:8px 12px; border-bottom:1px solid #E2E8F0; text-align:left;">Recibe CYCSA</th>'
                + (h.observaciones ? '<th style="padding:8px 12px; border-bottom:1px solid #E2E8F0; text-align:left;">Observaciones</th>' : '')
                + '</tr></thead><tbody><tr>'
                + '<td style="padding:9px 12px; font-weight:600; color:#0F172A;">' + escOp(h.nombre_proyecto || '--') + '</td>'
                + '<td style="padding:9px 12px; color:#334155;">' + escOp(h.fecha_llegada || '--') + '</td>'
                + '<td style="padding:9px 12px; color:#334155;">' + escOp(h.persona_entrega || '--') + '</td>'
                + '<td style="padding:9px 12px; color:#334155;">' + escOp(h.persona_recibe || '--') + '</td>'
                + (h.observaciones ? '<td style="padding:9px 12px; color:#475569;">' + escOp(h.observaciones) + '</td>' : '')
                + '</tr></tbody></table></div>';

            if (muestras.length === 0) {
                html += '<div style="background:#FFFFFF; border:1px dashed #CBD5E1; border-radius:9px; padding:20px; text-align:center; color:#64748B;">Sin muestras registradas en esta hoja.</div>';
            } else {
                // Agrupar por Producto / Ensayo mostrando juntos Recepción + Captura Técnica en una sola tabla tipo matriz
                const gruposMap = new Map();
                muestras.forEach(m => {
                    const keyG = String(m.id_detalle || 0) + '::' + String(m.producto || 'Sin asignar');
                    if (!gruposMap.has(keyG)) {
                        gruposMap.set(keyG, {
                            idDetalle: Number(m.id_detalle || 0),
                            producto: m.producto || 'Sin asignar',
                            esCompactacion: !!m.es_compactacion,
                            estadoCaptura: String(m.estado_captura || 'pendiente'),
                            columnasRecBase: Array.isArray(m.columnas_recepcion) ? m.columnas_recepcion.slice() : [],
                            columnasTecBase: Array.isArray(m.columnas_tecnico) ? m.columnas_tecnico.slice() : [],
                            filas: []
                        });
                    }
                    gruposMap.get(keyG).filas.push(m);
                });

                const clavesIgnoradas = new Set(['codigo_muestra', 'codigo_lab', 'Código laboratorio', 'Codigo Lab', 'Código Lab', 'id_detalle', 'id_detalle_cotizacion', 'N°', 'No.', '#']);
                const estadoCapBadge = (st, esComp) => {
                    if (esComp || st === 'no_aplica') return '<span class="cy-pill cy-pill-ok" style="font-size:10.5px;">No aplica captura (Compactación)</span>';
                    if (st === 'aprobada') return '<span class="cy-pill cy-pill-ok" style="font-size:10.5px;">Captura: Aprobada</span>';
                    if (st === 'en_revision') return '<span class="cy-pill cy-pill-warn" style="font-size:10.5px;">Captura: En revisión</span>';
                    if (st === 'devuelta') return '<span class="cy-pill cy-pill-danger" style="font-size:10.5px;">Captura: Devuelta</span>';
                    return '<span class="cy-pill cy-pill-pend" style="font-size:10.5px;">Captura: Pendiente</span>';
                };

                gruposMap.forEach(grp => {
                    const colsRec = [];
                    const colsTec = [];
                    const seenLower = new Set();
                    const agregarColA = (dest, c) => {
                        const nom = String(c || '').trim();
                        if (!nom || nom.startsWith('_') || clavesIgnoradas.has(nom)) return;
                        const low = nom.toLowerCase();
                        if (!seenLower.has(low)) {
                            seenLower.add(low);
                            dest.push(nom);
                        }
                    };

                    // 1. Columnas de Recepción
                    grp.columnasRecBase.forEach(c => agregarColA(colsRec, c));
                    grp.filas.forEach(m => {
                        const dr = (m.datos_recepcion && typeof m.datos_recepcion === 'object') ? m.datos_recepcion : {};
                        Object.keys(dr).forEach(k => agregarColA(colsRec, k));
                    });

                    // 2. Columnas de Captura Técnica (Laboratorio)
                    if (!grp.esCompactacion) {
                        grp.columnasTecBase.forEach(c => agregarColA(colsTec, c));
                        grp.filas.forEach(m => {
                            const dt = (m.datos_tecnico && typeof m.datos_tecnico === 'object') ? m.datos_tecnico : {};
                            Object.keys(dt).forEach(k => agregarColA(colsTec, k));
                        });
                    }

                    const mostrarColUbic = grp.filas.some(m => String(m.ubicacion || '').trim() !== '')
                        && !seenLower.has('nombre muestra') && !seenLower.has('ubicación') && !seenLower.has('ubicacion');
                    const colsFijasCount = 2 + (mostrarColUbic ? 1 : 0);
                    const urlMatrizGrp = grp.idDetalle > 0
                        ? ('/Cycsa/publico/operaciones/captura-matriz?id_detalle=' + grp.idDetalle + '&id_hoja=' + Number(h.id || idHoja))
                        : '';

                    html += '<div style="background:#FFFFFF; border:1px solid #CBD5E1; border-radius:9px; overflow:hidden; margin-bottom:14px;">'
                        + '<div style="padding:9px 14px; background:#F1F5F9; border-bottom:1px solid #CBD5E1; display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;">'
                        + '<div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">'
                        + '<strong style="font-size:13px; color:#1F3864;"><i class="fa-solid fa-table-cells me-1"></i> ' + escOp(grp.producto) + '</strong>'
                        + '<span style="font-size:11.5px; font-weight:700; color:#475569; background:#FFFFFF; border:1px solid #CBD5E1; padding:2px 8px; border-radius:999px;">' + grp.filas.length + ' muestra(s)</span>'
                        + estadoCapBadge(grp.estadoCaptura, grp.esCompactacion)
                        + '</div>'
                        + (urlMatrizGrp ? '<a href="' + urlMatrizGrp + '" class="cy-rev-btn" style="padding:4px 10px; font-size:11.5px;"><i class="fa-solid fa-arrow-up-right-from-square"></i> Abrir matriz completa</a>' : '')
                        + '</div>'
                        + '<div style="overflow-x:auto;">'
                        + '<table id="tabla-inspector-recepcion-op" style="width:100%; border-collapse:collapse; font-size:12.5px;">'
                        + '<thead>'
                        + '<tr>'
                        + '<th colspan="' + colsFijasCount + '" style="padding:6px 10px; border:1px solid #CBD5E1; background:#F1F5F9; color:#334155; text-align:center; font-size:10.5px; text-transform:uppercase; letter-spacing:0.3px;">Muestra</th>'
                        + (colsRec.length > 0 ? '<th colspan="' + colsRec.length + '" style="padding:6px 10px; border:1px solid #C7D4EA; background:#EEF2F9; color:#1F3864; text-align:center; font-size:10.5px; text-transform:uppercase; letter-spacing:0.3px;"><i class="fa-solid fa-inbox me-1"></i> Datos de Recepción (RT-FM-13)</th>' : '')
                        + (colsTec.length > 0 ? '<th colspan="' + colsTec.length + '" style="padding:6px 10px; border:1px solid #C7D2FE; background:#EEF2FF; color:#3730A3; text-align:center; font-size:10.5px; text-transform:uppercase; letter-spacing:0.3px;"><i class="fa-solid fa-microscope me-1"></i> Captura Técnica (Laboratorio)</th>' : '')
                        + (colsRec.length === 0 && colsTec.length === 0 ? '<th style="padding:6px 10px; border:1px solid #CBD5E1; background:#F1F5F9; color:#334155; text-align:center; font-size:10.5px; text-transform:uppercase;">Datos</th>' : '')
                        + '</tr>'
                        + '<tr style="background:#F8FAFC; color:#334155;">'
                        + '<th style="padding:8px 10px; border:1px solid #E2E8F0; text-align:center; width:42px; font-size:11px; text-transform:uppercase;">N°</th>'
                        + '<th style="padding:8px 10px; border:1px solid #E2E8F0; text-align:left; white-space:nowrap; font-size:11px; text-transform:uppercase;">Código Lab</th>'
                        + (mostrarColUbic ? '<th style="padding:8px 10px; border:1px solid #E2E8F0; text-align:left; white-space:nowrap; font-size:11px; text-transform:uppercase;">Ubicación / Muestra</th>' : '');

                    colsRec.forEach(c => {
                        html += '<th style="padding:8px 10px; border:1px solid #E2E8F0; background:#F8FAFC; color:#1F3864; text-align:left; white-space:nowrap; font-size:11px;">' + escOp(c) + '</th>';
                    });
                    colsTec.forEach(c => {
                        html += '<th style="padding:8px 10px; border:1px solid #E2E8F0; background:#F5F7FF; color:#3730A3; text-align:left; white-space:nowrap; font-size:11px;">' + escOp(c) + '</th>';
                    });
                    if (colsRec.length === 0 && colsTec.length === 0) {
                        html += '<th style="padding:8px 10px; border:1px solid #E2E8F0; text-align:left; font-size:11px; text-transform:uppercase;">Observación</th>';
                    }
                    html += '</tr></thead><tbody>';

                    grp.filas.forEach((m, idxM) => {
                        const dr = (m.datos_recepcion && typeof m.datos_recepcion === 'object') ? m.datos_recepcion : {};
                        const dt = (m.datos_tecnico && typeof m.datos_tecnico === 'object') ? m.datos_tecnico : {};
                        const drByLow = {};
                        const dtByLow = {};
                        Object.keys(dr).forEach(k => { drByLow[k.toLowerCase()] = dr[k]; });
                        Object.keys(dt).forEach(k => { dtByLow[k.toLowerCase()] = dt[k]; });
                        const bgRow = (idxM % 2 === 1) ? '#F8FAFC' : '#FFFFFF';
                        html += '<tr style="background:' + bgRow + ';">'
                            + '<td style="padding:8px 10px; border:1px solid #E2E8F0; text-align:center; font-weight:700; color:#64748B;">' + (idxM + 1) + '</td>'
                            + '<td style="padding:8px 10px; border:1px solid #E2E8F0; font-family:monospace; font-weight:700; color:#1F3864; white-space:nowrap;">' + escOp(m.codigo_muestra || '--') + '</td>'
                            + (mostrarColUbic ? '<td style="padding:8px 10px; border:1px solid #E2E8F0; color:#0F172A;">' + escOp(m.ubicacion || '—') + '</td>' : '');

                        if (colsRec.length === 0 && colsTec.length === 0) {
                            html += '<td style="padding:8px 10px; border:1px solid #E2E8F0; color:#94A3B8; text-align:center;">—</td>';
                        } else {
                            colsRec.forEach(c => {
                                const low = c.toLowerCase();
                                let val = dr[c];
                                if (val === undefined || val === null || String(val).trim() === '') val = drByLow[low];
                                if (val === undefined || val === null || String(val).trim() === '') val = dt[c] !== undefined ? dt[c] : dtByLow[low];
                                if ((val === undefined || val === null || String(val).trim() === '') && low === 'nombre muestra' && m.ubicacion) val = m.ubicacion;
                                const txt = (val !== undefined && val !== null && String(val).trim() !== '') ? String(val).trim() : '';
                                html += '<td style="padding:8px 10px; border:1px solid #E2E8F0; color:' + (txt ? '#0F172A' : '#94A3B8') + '; text-align:' + (txt ? 'left' : 'center') + '; white-space:nowrap;">' + (txt ? escOp(txt) : '—') + '</td>';
                            });
                            colsTec.forEach(c => {
                                const low = c.toLowerCase();
                                let val = dt[c];
                                if (val === undefined || val === null || String(val).trim() === '') val = dtByLow[low];
                                if (val === undefined || val === null || String(val).trim() === '') val = dr[c] !== undefined ? dr[c] : drByLow[low];
                                const txt = (val !== undefined && val !== null && String(val).trim() !== '') ? String(val).trim() : '';
                                html += '<td style="padding:8px 10px; border:1px solid #E2E8F0; background:' + (idxM % 2 === 1 ? '#F8FAFF' : '#FCFDFF') + '; color:' + (txt ? '#0F172A' : '#94A3B8') + '; font-weight:' + (txt ? '600' : '400') + '; text-align:' + (txt ? 'left' : 'center') + '; white-space:nowrap;">' + (txt ? escOp(txt) : '—') + '</td>';
                            });
                        }
                        html += '</tr>';
                    });

                    html += '</tbody></table></div></div>';
                });
            }
            body.innerHTML = html;
        })
        .catch(() => {
            body.innerHTML = '<div style="color:#DC2626; padding:16px;">Error de red al cargar los datos de recepción.</div>';
        });
    };

    window.filtrarTablaProximosOperaciones = function () {
        const input = document.getElementById('prox_op_buscar');
        const tabla = document.getElementById('tabla-proximos-operaciones');
        if (!tabla) return;
        const q = input ? String(input.value || '').trim().toLowerCase() : '';
        tabla.querySelectorAll('tbody tr').forEach(tr => {
            const txt = String(tr.getAttribute('data-prox-busq') || tr.textContent || '').toLowerCase();
            tr.style.display = (!q || txt.includes(q)) ? '' : 'none';
        });
    };
})();
</script>
