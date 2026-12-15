<?php
/**
 * Partial: Centro de Revisión y Aprobación de Informes LIMS (Módulo Operaciones)
 * Flujo actualizado:
 *  - Operaciones revisa únicamente cuando Laboratorio emite un informe Individual/Selección o Consolidado
 *    (además de hojas de Recepción RT-FM-13 pendientes de revisión).
 *  - Al devolver a Laboratorio, la(s) muestra(s) seleccionada(s) se reabren para re-ensayo obligatorio.
 * Pestañas:
 *  - revisiones : Informes de Laboratorio (Individual / Consolidado) + Recepción RT-FM-13 por revisar
 *  - devueltas  : Devoluciones activas hacia Laboratorio (Re-ensayo) y Recepción
 *  - aprobadas  : Informes aprobados listos para entrega
 *  - todas      : Vista general de todas las Órdenes de Servicio
 */
$vistaActiva = $vistaActiva ?? 'revisiones';
$solicitudesRecepcionRevision = $solicitudesRecepcionRevision ?? [];
$solicitudesDevueltas = $solicitudesDevueltas ?? [];
$solicitudesAprobadas = $solicitudesAprobadas ?? [];
$informesLabRevision = $informesLabRevision ?? [];
$informesLabDevueltos = $informesLabDevueltos ?? [];
$informesLabAprobados = $informesLabAprobados ?? [];
$csrfTokenRev = (string)($csrfToken ?? ($_SESSION['csrf_token'] ?? ''));
$puedeAprobarOp = !empty($esSupervisor) || tienePermiso('operaciones', 'aprobar') || tienePermiso('recepcion', 'aprobar');

$solicitudesRecDevueltas = array_values(array_filter($solicitudesDevueltas, static fn($x) => (($x['tipo'] ?? '') === 'recepcion')));
$informesCompactacionAprobados = array_values(array_filter($solicitudesAprobadas, static fn($x) => !empty($x['es_compactacion']) && (int)($x['id_detalle'] ?? 0) > 0));
$cntInfLabRev = count($informesLabRevision);
$cntRecRev = count($solicitudesRecepcionRevision);
$cntRevTotal = $cntInfLabRev + $cntRecRev;
$cntInfLabDev = count($informesLabDevueltos);
$cntRecDev = count($solicitudesRecDevueltas);
$cntDev = $cntInfLabDev + $cntRecDev;
$cntInfLabApr = count($informesLabAprobados) + count($informesCompactacionAprobados);
$cntTodasOS = (int)($conteoBandejas['todas'] ?? count($ordenes ?? []));
$esVistaRevisionUnificada = in_array($vistaActiva, ['revisiones', 'recepcion_revision'], true);
$filtroAreaRevInicial = ($vistaActiva === 'recepcion_revision') ? 'recepcion' : 'todos';

// Mapa JS de informes emitidos para poblar checkboxes de muestras en el modal de devolución
$mapaInformesRevJs = [];
foreach ($informesLabRevision as $infJs) {
    $mapaInformesRevJs[(int)$infJs['id']] = [
        'id' => (int)$infJs['id'],
        'id_hoja' => (int)($infJs['id_hoja'] ?? 0),
        'numero' => (string)($infJs['numero'] ?? ''),
        'codigo_os' => (string)($infJs['codigo_os'] ?? ''),
        'numero_registro' => (string)($infJs['numero_registro'] ?? '--'),
        'etiqueta_tipo' => (string)($infJs['etiqueta_tipo'] ?? 'Individual'),
        'descripcion_ensayo' => (string)($infJs['descripcion_ensayo'] ?? ''),
        'muestras' => array_values(array_map(static fn($m) => [
            'id' => (int)($m['id'] ?? 0),
            'codigo' => (string)($m['codigo_muestra'] ?? ''),
        ], $infJs['muestras_detalle'] ?? [])),
    ];
}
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
        grid-template-columns: repeat(4, minmax(0, 1fr));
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
        <h1 class="cy-page-title" style="margin-bottom:4px;">Operaciones · Revisión y Aprobación de Informes</h1>
        <p style="margin:0; font-size:13px; color:#64748B;">
            Revisión final de <strong>Informes Individuales y Consolidados</strong> emitidos por Laboratorio. Al devolver una muestra a <strong>Laboratorio</strong>, se reabre automáticamente para volver a ensayarse.
        </p>
    </div>
    <div style="display:flex; gap:8px; flex-wrap:wrap;">
        <a href="/Cycsa/publico/laboratorio?tab=programadas" class="cy-rev-btn">
            <i class="fa-solid fa-flask-vial" style="color:#1F3864;"></i> Ir a Laboratorio
        </a>
        <a href="/Cycsa/publico/operaciones/calendario" class="cy-rev-btn">
            <i class="fa-solid fa-calendar-days" style="color:#1F3864;"></i> Calendario
        </a>
    </div>
</div>

<!-- Tarjetas KPI de Operaciones -->
<div class="cy-rev-kpis">
    <a href="/Cycsa/publico/operaciones?vista=revisiones" class="cy-rev-kpi <?= $esVistaRevisionUnificada ? 'is-active' : '' ?>">
        <div>
            <div class="cy-rev-kpi-lbl">Informes por revisar</div>
            <div class="cy-rev-kpi-val"><?= $cntRevTotal ?></div>
            <div style="font-size:11px; color:#64748B; margin-top:2px;"><?= $cntInfLabRev ?> Lab (Ind/Cons) · <?= $cntRecRev ?> Recepción</div>
        </div>
        <div class="cy-rev-kpi-icon" style="background:#EEF2F9; color:#1F3864;">
            <i class="fa-solid fa-clipboard-check"></i>
        </div>
    </a>
    <a href="/Cycsa/publico/operaciones?vista=devueltas" class="cy-rev-kpi <?= $vistaActiva === 'devueltas' ? 'is-active' : '' ?>">
        <div>
            <div class="cy-rev-kpi-lbl">Devueltas</div>
            <div class="cy-rev-kpi-val"><?= $cntDev ?></div>
            <div style="font-size:11px; color:#64748B; margin-top:2px;"><?= $cntInfLabDev ?> Lab (Re-ensayo) · <?= $cntRecDev ?> Recepción</div>
        </div>
        <div class="cy-rev-kpi-icon" style="background:#FEE2E2; color:#B91C1C;">
            <i class="fa-solid fa-rotate-left"></i>
        </div>
    </a>
    <a href="/Cycsa/publico/operaciones?vista=aprobadas" class="cy-rev-kpi <?= $vistaActiva === 'aprobadas' ? 'is-active' : '' ?>">
        <div>
            <div class="cy-rev-kpi-lbl">Informes Aprobados</div>
            <div class="cy-rev-kpi-val"><?= $cntInfLabApr ?></div>
            <div style="font-size:11px; color:#64748B; margin-top:2px;">Listos para entrega</div>
        </div>
        <div class="cy-rev-kpi-icon" style="background:#DCFCE7; color:#15803D;">
            <i class="fa-solid fa-circle-check"></i>
        </div>
    </a>
    <a href="/Cycsa/publico/operaciones?vista=todas" class="cy-rev-kpi <?= $vistaActiva === 'todas' ? 'is-active' : '' ?>">
        <div>
            <div class="cy-rev-kpi-lbl">Todas las O/S</div>
            <div class="cy-rev-kpi-val"><?= $cntTodasOS ?></div>
            <div style="font-size:11px; color:#64748B; margin-top:2px;">Expedientes activos</div>
        </div>
        <div class="cy-rev-kpi-icon" style="background:#F1F5F9; color:#334155;">
            <i class="fa-solid fa-list"></i>
        </div>
    </a>
</div>

<!-- Pestañas principales del módulo Operaciones -->
<nav class="cy-rev-tabs" aria-label="Bandejas de revisión y aprobación">
    <a href="/Cycsa/publico/operaciones?vista=revisiones" class="cy-rev-tab <?= $esVistaRevisionUnificada ? 'is-active' : '' ?>">
        <i class="fa-solid fa-clipboard-check"></i> Informes por Revisar
        <span class="cy-rev-badge"><?= $cntRevTotal ?></span>
    </a>
    <a href="/Cycsa/publico/operaciones?vista=devueltas" class="cy-rev-tab <?= $vistaActiva === 'devueltas' ? 'is-active' : '' ?>">
        <i class="fa-solid fa-rotate-left"></i> Devueltas (Laboratorio / Recepción)
        <span class="cy-rev-badge"><?= $cntDev ?></span>
    </a>
    <a href="/Cycsa/publico/operaciones?vista=aprobadas" class="cy-rev-tab <?= $vistaActiva === 'aprobadas' ? 'is-active' : '' ?>">
        <i class="fa-solid fa-shield-check"></i> Informes Aprobados
        <span class="cy-rev-badge"><?= $cntInfLabApr ?></span>
    </a>
    <a href="/Cycsa/publico/operaciones?vista=todas" class="cy-rev-tab <?= $vistaActiva === 'todas' ? 'is-active' : '' ?>">
        <i class="fa-solid fa-list"></i> Todas las O/S
        <span class="cy-rev-badge"><?= $cntTodasOS ?></span>
    </a>
</nav>

<?php if ($esVistaRevisionUnificada): ?>
<div class="cy-rev-card">
    <div style="padding:12px 16px; border-bottom:1px solid #E2E8F0; background:#F8FAFC; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
        <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;" id="rev-unif-filtros">
            <button type="button" class="cy-rev-btn <?= $filtroAreaRevInicial === 'todos' ? 'cy-rev-btn-primary' : '' ?>" data-rev-area="todos" onclick="filtrarTablaRevisionUnificada('todos', this)">
                Todos (<?= $cntRevTotal ?>)
            </button>
            <button type="button" class="cy-rev-btn" data-rev-area="laboratorio" onclick="filtrarTablaRevisionUnificada('laboratorio', this)">
                <i class="fa-solid fa-flask-vial"></i> Informes de Laboratorio (<?= $cntInfLabRev ?>)
            </button>
            <?php if ($cntRecRev > 0): ?>
            <button type="button" class="cy-rev-btn <?= $filtroAreaRevInicial === 'recepcion' ? 'cy-rev-btn-primary' : '' ?>" data-rev-area="recepcion" onclick="filtrarTablaRevisionUnificada('recepcion', this)">
                <i class="fa-solid fa-inbox"></i> Recepción RT-FM-13 (<?= $cntRecRev ?>)
            </button>
            <?php endif; ?>
        </div>
        <input type="text" id="rev_unif_buscar" oninput="filtrarTablaRevisionUnificada()" placeholder="Buscar por informe, O/S, Reg., cliente o muestra..." style="height:34px; padding:5px 12px; border:1px solid #CBD5E1; border-radius:8px; font-size:12.5px; min-width:240px; max-width:340px; width:100%;">
    </div>

    <?php if (empty($informesLabRevision) && empty($solicitudesRecepcionRevision)): ?>
        <div class="cy-rev-empty">
            <i class="fa-solid fa-circle-check" style="font-size:28px; color:#15803D; display:block; margin-bottom:8px;"></i>
            <strong>No hay informes de Laboratorio pendientes de revisión.</strong>
            <div style="margin-top:4px;">Un expediente aparecerá aquí automáticamente cuando el personal de <strong>Laboratorio</strong> emita un <strong>Informe Individual/Selección</strong> o un <strong>Informe Consolidado</strong>.</div>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="cy-rev-table" id="tabla-revisiones-unificada">
                <thead>
                    <tr>
                        <th>Origen / Tipo</th>
                        <th>Informe · O/S · Hoja</th>
                        <th>Ensayo y Muestras Incluidas</th>
                        <th>Emitido</th>
                        <th style="text-align:right;">Acciones de Revisión</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($informesLabRevision as $infRev):
                        $esConsRev = (($infRev['tipo'] ?? '') === 'consolidado');
                        $codsRev = is_array($infRev['codigos_muestras'] ?? null) ? $infRev['codigos_muestras'] : [];
                        $busqInfRow = mb_strtolower(trim(
                            ($infRev['numero'] ?? '') . ' ' . ($infRev['codigo_os'] ?? '') . ' ' . ($infRev['numero_registro'] ?? '')
                            . ' ' . ($infRev['cliente_nombre'] ?? '') . ' ' . ($infRev['nombre_proyecto'] ?? '')
                            . ' ' . ($infRev['descripcion_ensayo'] ?? '') . ' ' . implode(' ', $codsRev)
                        ), 'UTF-8');
                        $urlVerInfLab = '/Cycsa/publico/laboratorio/ver-informe?id=' . (int)$infRev['id'];
                        $urlVerDocInf = ((int)($infRev['id_detalle'] ?? 0) > 0)
                            ? ('/Cycsa/publico/operaciones/documento?id_detalle=' . (int)$infRev['id_detalle'] . ((int)($infRev['id_hoja'] ?? 0) > 0 ? '&id_hoja=' . (int)$infRev['id_hoja'] : '') . '&informe_id=' . (int)$infRev['id'])
                            : '';
                    ?>
                        <tr data-rev-area="laboratorio" data-rev-busq="<?= htmlspecialchars($busqInfRow, ENT_QUOTES, 'UTF-8') ?>" <?= $filtroAreaRevInicial === 'recepcion' ? 'style="display:none;"' : '' ?>>
                            <td style="white-space:nowrap;">
                                <?php if ($esConsRev): ?>
                                    <span class="cy-pill" style="background:#E0E7FF; color:#3730A3; border:1px solid #C7D2FE;">
                                        <i class="fa-solid fa-award"></i> Consolidado
                                    </span>
                                <?php else: ?>
                                    <span class="cy-pill" style="background:#E0F2FE; color:#0369A1; border:1px solid #BAE6FD;">
                                        <i class="fa-solid fa-file-lines"></i> <?= htmlspecialchars((string)$infRev['etiqueta_tipo'], ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                <?php endif; ?>
                                <div style="font-size:11px; color:#64748B; margin-top:3px;">Versión v<?= (int)($infRev['version'] ?? 1) ?></div>
                            </td>
                            <td>
                                <div style="font-family:monospace; font-weight:800; color:#0F172A; font-size:13px;"><?= htmlspecialchars((string)$infRev['numero'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="font-family:monospace; font-size:12px; font-weight:700; color:#1F3864;">
                                    <?= htmlspecialchars((string)($infRev['codigo_os'] ?: '--'), ENT_QUOTES, 'UTF-8') ?> · Reg: <?= htmlspecialchars((string)($infRev['numero_registro'] ?: '--'), ENT_QUOTES, 'UTF-8') ?>
                                </div>
                                <div style="font-size:11.5px; color:#64748B;"><?= htmlspecialchars((string)($infRev['cliente_nombre'] ?: '--'), ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td>
                                <div style="font-weight:600; color:#0F172A;"><?= htmlspecialchars((string)($infRev['descripcion_ensayo'] ?? 'Ensayo de Laboratorio'), ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="font-size:11.5px; color:#475569; font-family:monospace; margin-top:3px;">
                                    <strong><?= count($codsRev) ?> muestra(s):</strong>
                                    <?= htmlspecialchars(implode(', ', array_slice($codsRev, 0, 6)), ENT_QUOTES, 'UTF-8') ?><?= count($codsRev) > 6 ? (' (+' . (count($codsRev) - 6) . ' más)') : '' ?>
                                </div>
                            </td>
                            <td style="white-space:nowrap;">
                                <div style="font-size:12px; font-weight:600; color:#334155;">
                                    <?= !empty($infRev['created_at']) ? htmlspecialchars(date('d/m/Y H:i', strtotime((string)$infRev['created_at'])), ENT_QUOTES, 'UTF-8') : '--' ?>
                                </div>
                                <div style="margin-top:3px;"><span class="cy-pill cy-pill-warn" style="font-size:10.5px;">En revisión</span></div>
                            </td>
                            <td style="text-align:right; white-space:nowrap;">
                                <div style="display:inline-flex; gap:6px; flex-wrap:wrap; justify-content:flex-end;">
                                    <a href="<?= htmlspecialchars($urlVerInfLab, ENT_QUOTES, 'UTF-8') ?>" target="_blank" class="cy-rev-btn cy-rev-btn-primary" title="Ver/Imprimir el informe emitido por Laboratorio">
                                        <i class="fa-solid fa-eye"></i> Ver Informe
                                    </a>
                                    <?php if ($urlVerDocInf !== ''): ?>
                                        <a href="<?= htmlspecialchars($urlVerDocInf, ENT_QUOTES, 'UTF-8') ?>" class="cy-rev-btn" title="Ver documento oficial completo con datos de Recepción y Laboratorio">
                                            <i class="fa-solid fa-file-lines"></i> Documento
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($puedeAprobarOp): ?>
                                        <form method="POST" action="/Cycsa/publico/operaciones/aprobar-informe-laboratorio" style="display:inline;" onsubmit="return confirm('¿Confirmar aprobación oficial del informe <?= htmlspecialchars(addslashes((string)$infRev['numero']), ENT_QUOTES, 'UTF-8') ?>?');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfTokenRev, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="informe_id" value="<?= (int)$infRev['id'] ?>">
                                            <input type="hidden" name="redirect_to" value="/Cycsa/publico/operaciones?vista=revisiones">
                                            <button type="submit" class="cy-rev-btn cy-rev-btn-approve">
                                                <i class="fa-solid fa-check"></i> Aprobar
                                            </button>
                                        </form>
                                        <button type="button" class="cy-rev-btn cy-rev-btn-return" onclick="abrirModalDevolverInformeOp(<?= (int)$infRev['id'] ?>)">
                                            <i class="fa-solid fa-rotate-left"></i> Devolver
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                    <?php foreach ($solicitudesRecepcionRevision as $sr):
                        $busqRecRow = mb_strtolower(trim($sr['codigo_os'] . ' ' . $sr['numero_registro'] . ' ' . $sr['cliente_nombre'] . ' ' . $sr['nombre_proyecto'] . ' ' . $sr['descripcion']), 'UTF-8');
                        $idDetRecSr = (int)($sr['id_detalle_principal'] ?? 0);
                        $idHojaRecSr = (int)($sr['id_hoja'] ?? 0);
                        $esCompRecSr = !empty($sr['es_compactacion']);
                        $urlDocRecSr = ($idDetRecSr > 0)
                            ? ('/Cycsa/publico/operaciones/documento?id_detalle=' . $idDetRecSr . ($idHojaRecSr > 0 ? '&id_hoja=' . $idHojaRecSr : ''))
                            : '';
                        $urlPrintRecSr = ($idDetRecSr > 0)
                            ? ('/Cycsa/publico/operaciones/imprimir-matriz?id_detalle=' . $idDetRecSr . ($idHojaRecSr > 0 ? '&id_hoja=' . $idHojaRecSr : ''))
                            : '';
                    ?>
                        <tr data-rev-area="recepcion" data-rev-busq="<?= htmlspecialchars($busqRecRow, ENT_QUOTES, 'UTF-8') ?>">
                            <td>
                                <?php if ($esCompRecSr): ?>
                                    <span class="cy-pill" style="background:#FFF7ED; color:#9A3412; border:1px solid #FED7AA;">
                                        <i class="fa-solid fa-layer-group"></i> Compactación
                                    </span>
                                    <div style="font-size:11px; color:#64748B; margin-top:3px;">Recepción directa</div>
                                <?php else: ?>
                                    <span class="cy-pill" style="background:#EEF2F9; color:#1F3864; border:1px solid #C7D4EA;">
                                        <i class="fa-solid fa-inbox"></i> Recepción
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div style="font-family:monospace; font-weight:700; color:#1F3864;"><?= htmlspecialchars($sr['codigo_os'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="font-size:12px; color:#475569;">Reg: <strong><?= htmlspecialchars($sr['numero_registro'], ENT_QUOTES, 'UTF-8') ?></strong></div>
                                <div style="font-size:11.5px; color:#64748B;"><?= htmlspecialchars($sr['cliente_nombre'], ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td>
                                <div style="font-weight:600; color:#0F172A; display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                                    <span><?= htmlspecialchars(($sr['descripcion_ensayo_principal'] ?? '') ?: ($sr['nombre_proyecto'] ?: $sr['descripcion']), ENT_QUOTES, 'UTF-8') ?></span>
                                    <span class="cy-pill cy-pill-pend" style="font-size:10.5px;"><?= (int)$sr['total_muestras'] ?> muestra(s)</span>
                                </div>
                                <div style="font-size:11.5px; color:#64748B; margin-top:2px;"><?= htmlspecialchars($sr['descripcion'], ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td>
                                <div style="font-size:12.5px; font-weight:600;"><?= htmlspecialchars($sr['enviado_por'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="font-size:11.5px; color:#64748B;"><?= htmlspecialchars($sr['fecha_envio'] ?: '--', ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td style="text-align:right; white-space:nowrap;">
                                <div style="display:inline-flex; gap:6px; flex-wrap:wrap; justify-content:flex-end;">
                                    <?php if ($esCompRecSr && $urlPrintRecSr !== ''): ?>
                                        <a href="<?= htmlspecialchars($urlPrintRecSr, ENT_QUOTES, 'UTF-8') ?>" target="_blank" class="cy-rev-btn cy-rev-btn-primary" title="Ver/Imprimir el informe oficial de Compactación">
                                            <i class="fa-solid fa-eye"></i> Ver Informe
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($urlDocRecSr !== ''): ?>
                                        <a href="<?= htmlspecialchars($urlDocRecSr, ENT_QUOTES, 'UTF-8') ?>" class="cy-rev-btn" title="Abrir documento oficial completo para configurar notas, asteriscos (* / **) y aprobar">
                                            <i class="fa-solid fa-file-lines"></i> Documento
                                        </a>
                                    <?php endif; ?>
                                    <button type="button" class="cy-rev-btn" onclick="abrirInspectorRecepcionOp(<?= (int)$sr['id_hoja'] ?>)">
                                        <i class="fa-solid fa-table-list"></i> Revisar datos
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
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php elseif ($vistaActiva === 'devueltas'): ?>
<div class="cy-rev-card">
    <?php if (empty($informesLabDevueltos) && empty($solicitudesRecDevueltas)): ?>
        <div class="cy-rev-empty">
            <i class="fa-solid fa-check-double" style="font-size:26px; color:#15803D; display:block; margin-bottom:8px;"></i>
            <strong>Sin devoluciones activas hacia Laboratorio o Recepción.</strong>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="cy-rev-table">
                <thead>
                    <tr>
                        <th>Área Destino</th>
                        <th>Informe / O/S · Hoja</th>
                        <th>Ensayo y Muestras Devueltas</th>
                        <th>Observación / Motivo</th>
                        <th style="text-align:right;">Seguimiento</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($informesLabDevueltos as $infDev):
                        $codsDevOp = is_array($infDev['codigos_devueltos'] ?? null) ? $infDev['codigos_devueltos'] : [];
                        $idHojaDevOp = (int)($infDev['id_hoja'] ?? 0);
                        $idDetDevOp = (int)($infDev['id_detalle'] ?? 0);
                    ?>
                        <tr>
                            <td style="white-space:nowrap;">
                                <span class="cy-pill cy-pill-danger">
                                    <i class="fa-solid fa-flask-vial"></i> Laboratorio · Re-ensayo
                                </span>
                                <div style="font-size:11px; color:#64748B; margin-top:3px;"><?= htmlspecialchars((string)($infDev['etiqueta_tipo'] ?? 'Individual'), ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td>
                                <div style="font-family:monospace; font-weight:800; color:#991B1B;"><?= htmlspecialchars((string)$infDev['numero'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="font-family:monospace; font-size:12px; font-weight:700; color:#1F3864;">
                                    <?= htmlspecialchars((string)($infDev['codigo_os'] ?: '--'), ENT_QUOTES, 'UTF-8') ?> · Reg: <?= htmlspecialchars((string)($infDev['numero_registro'] ?: '--'), ENT_QUOTES, 'UTF-8') ?>
                                </div>
                                <div style="font-size:11.5px; color:#64748B;"><?= htmlspecialchars((string)($infDev['cliente_nombre'] ?: '--'), ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td>
                                <div style="font-weight:600; color:#0F172A;"><?= htmlspecialchars((string)($infDev['descripcion_ensayo'] ?? 'Ensayo'), ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="font-size:11.5px; color:#991B1B; font-family:monospace; font-weight:700; margin-top:3px;">
                                    Muestras a re-ensayar: <?= htmlspecialchars(implode(', ', $codsDevOp), ENT_QUOTES, 'UTF-8') ?>
                                </div>
                            </td>
                            <td style="max-width:340px; font-size:12.5px; color:#991B1B;">
                                <?= htmlspecialchars((string)($infDev['motivo_devolucion'] ?: 'Devuelto a Laboratorio para re-ensayo.'), ENT_QUOTES, 'UTF-8') ?>
                                <?php if (!empty($infDev['fecha_revision'])): ?>
                                    <div style="font-size:11px; color:#64748B; margin-top:2px;"><?= htmlspecialchars(date('d/m/Y H:i', strtotime((string)$infDev['fecha_revision'])), ENT_QUOTES, 'UTF-8') ?></div>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right; white-space:nowrap;">
                                <?php if ($idHojaDevOp > 0): ?>
                                    <a href="/Cycsa/publico/laboratorio/detalle-lote?id_hoja=<?= $idHojaDevOp ?><?= $idDetDevOp > 0 ? '&id_detalle=' . $idDetDevOp : '' ?>&todos=1" class="cy-rev-btn cy-rev-btn-primary">
                                        <i class="fa-solid fa-flask-vial"></i> Ver en Laboratorio
                                    </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                    <?php foreach ($solicitudesRecDevueltas as $sd): ?>
                        <tr>
                            <td style="white-space:nowrap;">
                                <span class="cy-pill cy-pill-warn"><i class="fa-solid fa-inbox"></i> Recepción</span>
                            </td>
                            <td>
                                <div style="font-family:monospace; font-weight:700; color:#1F3864;"><?= htmlspecialchars($sd['codigo_os'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="font-size:12px; color:#475569;">Reg: <strong><?= htmlspecialchars($sd['numero_registro'], ENT_QUOTES, 'UTF-8') ?></strong></div>
                            </td>
                            <td>
                                <div style="font-weight:600;"><?= htmlspecialchars($sd['descripcion'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="font-size:11.5px; color:#64748B;"><?= htmlspecialchars($sd['cliente_nombre'], ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td style="max-width:340px; font-size:12.5px; color:#991B1B;">
                                <?= htmlspecialchars($sd['motivo_devolucion'] ?: 'Devuelta para corrección en Recepción.', ENT_QUOTES, 'UTF-8') ?>
                            </td>
                            <td style="text-align:right; white-space:nowrap;">
                                <a href="/Cycsa/publico/ordenes-servicio?id_os=<?= (int)$sd['id_os'] ?>&recepcion_hoja=<?= (int)$sd['id_hoja'] ?>" class="cy-rev-btn">
                                    <i class="fa-solid fa-pen-to-square"></i> Corregir en Recepción
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php elseif ($vistaActiva === 'aprobadas'): ?>
<div class="cy-rev-card">
    <?php if (empty($informesLabAprobados) && empty($informesCompactacionAprobados)): ?>
        <div class="cy-rev-empty">
            <i class="fa-solid fa-folder-open" style="font-size:26px; color:#64748B; display:block; margin-bottom:8px;"></i>
            <strong>Aún no hay informes aprobados.</strong>
            <div style="margin-top:4px;">Cuando apruebe un informe de Laboratorio o de Compactación, aparecerá aquí listo para impresión y entrega al cliente.</div>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="cy-rev-table">
                <thead>
                    <tr>
                        <th>Tipo</th>
                        <th>Informe · O/S · Hoja</th>
                        <th>Cliente y Muestras</th>
                        <th>Aprobación</th>
                        <th style="text-align:right;">Documentos</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($informesLabAprobados as $infApr):
                        $esConsApr = (($infApr['tipo'] ?? '') === 'consolidado');
                        $codsApr = is_array($infApr['codigos_muestras'] ?? null) ? $infApr['codigos_muestras'] : [];
                        $idDetApr = (int)($infApr['id_detalle'] ?? 0);
                        $idHojaApr = (int)($infApr['id_hoja'] ?? 0);
                    ?>
                        <tr>
                            <td style="white-space:nowrap;">
                                <?php if ($esConsApr): ?>
                                    <span class="cy-pill" style="background:#E0E7FF; color:#3730A3; border:1px solid #C7D2FE;">
                                        <i class="fa-solid fa-award"></i> Consolidado
                                    </span>
                                <?php else: ?>
                                    <span class="cy-pill" style="background:#E0F2FE; color:#0369A1; border:1px solid #BAE6FD;">
                                        <i class="fa-solid fa-file-lines"></i> <?= htmlspecialchars((string)$infApr['etiqueta_tipo'], ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                <?php endif; ?>
                                <div style="font-size:11px; color:#64748B; margin-top:3px;">v<?= (int)($infApr['version'] ?? 1) ?></div>
                            </td>
                            <td>
                                <div style="font-family:monospace; font-weight:800; color:#15803D;"><?= htmlspecialchars((string)$infApr['numero'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="font-family:monospace; font-size:12px; font-weight:700; color:#1F3864;">
                                    <?= htmlspecialchars((string)($infApr['codigo_os'] ?: '--'), ENT_QUOTES, 'UTF-8') ?> · Reg: <?= htmlspecialchars((string)($infApr['numero_registro'] ?: '--'), ENT_QUOTES, 'UTF-8') ?>
                                </div>
                            </td>
                            <td>
                                <div style="font-weight:600; color:#0F172A;"><?= htmlspecialchars((string)($infApr['descripcion_ensayo'] ?? 'Ensayo'), ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="font-size:12px; color:#64748B;"><?= htmlspecialchars((string)($infApr['cliente_nombre'] ?: '--'), ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="font-size:11px; color:#475569; font-family:monospace; margin-top:2px;">
                                    <?= htmlspecialchars(implode(', ', array_slice($codsApr, 0, 6)), ENT_QUOTES, 'UTF-8') ?><?= count($codsApr) > 6 ? (' (+' . (count($codsApr) - 6) . ')') : '' ?>
                                </div>
                            </td>
                            <td style="white-space:nowrap;">
                                <span class="cy-pill cy-pill-ok"><i class="fa-solid fa-check"></i> Aprobado</span>
                                <div style="font-size:11.5px; color:#475569; margin-top:3px;"><?= htmlspecialchars((string)($infApr['aprobado_por_nombre'] ?: 'Calidad / Operaciones'), ENT_QUOTES, 'UTF-8') ?></div>
                                <?php if (!empty($infApr['fecha_aprobacion'])): ?>
                                    <div style="font-size:11px; color:#64748B;"><?= htmlspecialchars(date('d/m/Y H:i', strtotime((string)$infApr['fecha_aprobacion'])), ENT_QUOTES, 'UTF-8') ?></div>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right; white-space:nowrap;">
                                <div style="display:inline-flex; gap:6px; flex-wrap:wrap; justify-content:flex-end;">
                                    <a href="/Cycsa/publico/laboratorio/ver-informe?id=<?= (int)$infApr['id'] ?>" target="_blank" class="cy-rev-btn cy-rev-btn-primary">
                                        <i class="fa-solid fa-file-pdf"></i> Ver / Imprimir Informe
                                    </a>
                                    <?php if ($idDetApr > 0): ?>
                                        <a href="/Cycsa/publico/operaciones/documento?id_detalle=<?= $idDetApr ?><?= $idHojaApr > 0 ? '&id_hoja=' . $idHojaApr : '' ?>&informe_id=<?= (int)$infApr['id'] ?>" class="cy-rev-btn">
                                            <i class="fa-solid fa-file-lines"></i> Documento
                                        </a>
                                    <?php endif; ?>
                                    <?php if (!empty($infApr['id_os'])): ?>
                                        <a href="/Cycsa/publico/operaciones/ver?id_os=<?= (int)$infApr['id_os'] ?>" class="cy-rev-btn">
                                            Detalle O/S
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php foreach ($informesCompactacionAprobados as $compApr):
                        $idDetCompApr = (int)($compApr['id_detalle'] ?? 0);
                        $idHojaCompApr = (int)($compApr['id_hoja'] ?? 0);
                        $qsHojaCompApr = $idHojaCompApr > 0 ? ('&id_hoja=' . $idHojaCompApr) : '';
                    ?>
                        <tr>
                            <td style="white-space:nowrap;">
                                <span class="cy-pill" style="background:#FFF7ED; color:#9A3412; border:1px solid #FED7AA;">
                                    <i class="fa-solid fa-layer-group"></i> Compactación
                                </span>
                                <div style="font-size:11px; color:#64748B; margin-top:3px;">RT-FM-22 B</div>
                            </td>
                            <td>
                                <div style="font-family:monospace; font-weight:800; color:#15803D;"><?= htmlspecialchars((string)($compApr['codigo_os'] ?: '--'), ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="font-family:monospace; font-size:12px; font-weight:700; color:#1F3864;">
                                    Reg: <?= htmlspecialchars((string)($compApr['numero_registro'] ?: '--'), ENT_QUOTES, 'UTF-8') ?>
                                </div>
                            </td>
                            <td>
                                <div style="font-weight:600; color:#0F172A;"><?= htmlspecialchars((string)($compApr['descripcion'] ?? 'Compactación'), ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="font-size:12px; color:#64748B;"><?= htmlspecialchars((string)($compApr['cliente_nombre'] ?: '--'), ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td style="white-space:nowrap;">
                                <span class="cy-pill cy-pill-ok"><i class="fa-solid fa-check"></i> Aprobado</span>
                                <?php if (!empty($compApr['fecha_aprobacion'])): ?>
                                    <div style="font-size:11px; color:#64748B; margin-top:3px;"><?= htmlspecialchars((string)$compApr['fecha_aprobacion'], ENT_QUOTES, 'UTF-8') ?></div>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right; white-space:nowrap;">
                                <div style="display:inline-flex; gap:6px; flex-wrap:wrap; justify-content:flex-end;">
                                    <a href="/Cycsa/publico/operaciones/imprimir-matriz?id_detalle=<?= $idDetCompApr ?><?= $qsHojaCompApr ?>" target="_blank" class="cy-rev-btn cy-rev-btn-primary">
                                        <i class="fa-solid fa-file-pdf"></i> Ver / Imprimir Informe
                                    </a>
                                    <a href="/Cycsa/publico/operaciones/documento?id_detalle=<?= $idDetCompApr ?><?= $qsHojaCompApr ?>" class="cy-rev-btn">
                                        <i class="fa-solid fa-file-lines"></i> Documento
                                    </a>
                                    <?php if (!empty($compApr['id_os'])): ?>
                                        <a href="/Cycsa/publico/operaciones/ver?id_os=<?= (int)$compApr['id_os'] ?>" class="cy-rev-btn">
                                            Detalle O/S
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- MODAL DEVOLVER INFORME DE LABORATORIO (RECEPCIÓN vs LABORATORIO CON RE-ENSAYO OBLIGATORIO) -->
<div id="modalDevolverInformeOp" style="display:none; position:fixed; inset:0; z-index:10006; background:rgba(15,23,42,0.62); backdrop-filter:blur(2px); align-items:center; justify-content:center; padding:18px;" onclick="if(event.target===this)this.style.display='none'">
    <div style="background:#FFFFFF; width:100%; max-width:560px; border-radius:12px; overflow:hidden; box-shadow:0 20px 45px rgba(15,23,42,0.28);">
        <form method="POST" action="/Cycsa/publico/operaciones/devolver-informe-laboratorio" id="formDevolverInformeOp">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfTokenRev, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="informe_id" id="dev_inf_id" value="0">
            <input type="hidden" name="id_hoja" id="dev_inf_id_hoja" value="0">
            <input type="hidden" name="redirect_to" value="/Cycsa/publico/operaciones?vista=devueltas">

            <div style="padding:14px 20px; border-bottom:1px solid #E2E8F0; display:flex; justify-content:space-between; align-items:center;">
                <div>
                    <h5 style="margin:0; font-size:15.5px; font-weight:700; color:#991B1B;">Devolver Informe con Observaciones</h5>
                    <div id="dev_inf_subtitulo" style="font-size:12px; color:#64748B; margin-top:2px;"></div>
                </div>
                <button type="button" onclick="document.getElementById('modalDevolverInformeOp').style.display='none'" style="background:none; border:none; font-size:20px; color:#64748B; cursor:pointer;">&times;</button>
            </div>

            <div style="padding:16px 20px;">
                <div style="font-size:12.5px; font-weight:700; color:#1F3864; margin-bottom:8px;">¿A qué área se devuelve?</div>

                <label style="display:flex; align-items:flex-start; gap:10px; padding:10px 12px; border:1.5px solid #FED7AA; background:#FFF7ED; border-radius:8px; cursor:pointer; margin-bottom:8px;">
                    <input type="radio" name="destino_devolucion" value="recepcion" onchange="toggleMuestrasDevolverInformeOp()" style="margin-top:3px; accent-color:#C2410C;">
                    <div>
                        <div style="font-size:13px; font-weight:700; color:#9A3412;">Recepción (Datos de O/S · RT-FM-13)</div>
                        <div style="font-size:11.5px; color:#64748B;">Corrige datos de ingreso/recepción (fechas, diseño f'c, ubicación, nombres) sin borrar los ensayos.</div>
                    </div>
                </label>

                <label style="display:flex; align-items:flex-start; gap:10px; padding:10px 12px; border:1.5px solid #BFDBFE; background:#EFF6FF; border-radius:8px; cursor:pointer; margin-bottom:8px;">
                    <input type="radio" name="destino_devolucion" value="laboratorio" checked onchange="toggleMuestrasDevolverInformeOp()" style="margin-top:3px; accent-color:#1F3864;">
                    <div>
                        <div style="font-size:13px; font-weight:700; color:#1E40AF;">Laboratorio (Re-ensayo obligatorio de muestra)</div>
                        <div style="font-size:11.5px; color:#64748B;">Devuelve la(s) muestra(s) seleccionada(s) a Laboratorio: se reabren para volver a ensayar y emitir un nuevo informe.</div>
                    </div>
                </label>

                <label style="display:flex; align-items:flex-start; gap:10px; padding:10px 12px; border:1.5px solid #FECACA; background:#FEF2F2; border-radius:8px; cursor:pointer; margin-bottom:12px;">
                    <input type="radio" name="destino_devolucion" value="ambas" onchange="toggleMuestrasDevolverInformeOp()" style="margin-top:3px; accent-color:#B91C1C;">
                    <div>
                        <div style="font-size:13px; font-weight:700; color:#B91C1C;">Ambas áreas (Recepción y Laboratorio)</div>
                        <div style="font-size:11.5px; color:#64748B;">Devuelve Recepción y reabre las muestra(s) en Laboratorio para re-ensayo.</div>
                    </div>
                </label>

                <div id="dev_inf_muestras_wrap" style="background:#F8FAFC; border:1px solid #CBD5E1; border-radius:8px; padding:10px 12px; margin-bottom:12px;">
                    <div style="font-size:12px; font-weight:700; color:#1F3864; margin-bottom:6px;">
                        <i class="fa-solid fa-vials me-1"></i> Muestras a devolver para re-ensayo en Laboratorio:
                    </div>
                    <div id="dev_inf_muestras_lista" style="display:flex; flex-wrap:wrap; gap:7px; max-height:130px; overflow-y:auto;"></div>
                </div>

                <label for="dev_inf_motivo" style="display:block; font-size:12px; font-weight:700; color:#334155; margin-bottom:5px;">Observación / Motivo de devolución (obligatorio):</label>
                <textarea name="motivo_devolucion" id="dev_inf_motivo" required minlength="5" rows="3" class="form-control" placeholder="Indique exactamente qué cambio o corrección requiere la muestra..."></textarea>
            </div>

            <div style="padding:12px 20px; border-top:1px solid #E2E8F0; display:flex; justify-content:flex-end; gap:8px;">
                <button type="button" onclick="document.getElementById('modalDevolverInformeOp').style.display='none'" class="cy-rev-btn">Cancelar</button>
                <button type="submit" class="cy-rev-btn cy-rev-btn-return" style="background:#DC2626; border-color:#DC2626; color:#FFFFFF;">
                    <i class="fa-solid fa-rotate-left"></i> Confirmar Devolución
                </button>
            </div>
        </form>
    </div>
</div>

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
    const MAPA_INFORMES_REV_OP = <?= json_encode($mapaInformesRevJs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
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

    window.toggleMuestrasDevolverInformeOp = function() {
        const sel = document.querySelector('#formDevolverInformeOp input[name="destino_devolucion"]:checked');
        const wrap = document.getElementById('dev_inf_muestras_wrap');
        if (!wrap || !sel) return;
        wrap.style.display = (sel.value === 'laboratorio' || sel.value === 'ambas') ? 'block' : 'none';
    };

    window.abrirModalDevolverInformeOp = function(informeId) {
        const inf = MAPA_INFORMES_REV_OP[informeId];
        const modal = document.getElementById('modalDevolverInformeOp');
        if (!inf || !modal) return;
        document.getElementById('dev_inf_id').value = String(inf.id || 0);
        document.getElementById('dev_inf_id_hoja').value = String(inf.id_hoja || 0);
        const sub = document.getElementById('dev_inf_subtitulo');
        if (sub) {
            sub.textContent = (inf.numero || '') + ' (' + (inf.etiqueta_tipo || 'Individual') + ') · ' + (inf.codigo_os || '--') + ' · Reg ' + (inf.numero_registro || '--');
        }
        const mot = document.getElementById('dev_inf_motivo');
        if (mot) mot.value = '';

        const radLab = document.querySelector('#formDevolverInformeOp input[name="destino_devolucion"][value="laboratorio"]');
        if (radLab) radLab.checked = true;

        const lista = document.getElementById('dev_inf_muestras_lista');
        if (lista) {
            const muestras = Array.isArray(inf.muestras) ? inf.muestras : [];
            if (muestras.length === 0) {
                lista.innerHTML = '<span style="font-size:12px; color:#64748B;">Se reabrirán las muestras asociadas a este informe.</span>';
            } else {
                lista.innerHTML = muestras.map(m =>
                    '<label style="display:inline-flex; align-items:center; gap:5px; padding:4px 8px; background:#FFFFFF; border:1px solid #CBD5E1; border-radius:6px; font-size:12px; font-family:monospace; font-weight:700; cursor:pointer; color:#0F172A;">'
                    + '<input type="checkbox" name="muestra_ids[]" value="' + Number(m.id || 0) + '" checked style="accent-color:#1F3864;">'
                    + '<span>' + escOp(m.codigo || ('#' + m.id)) + '</span></label>'
                ).join('');
            }
        }
        window.toggleMuestrasDevolverInformeOp();
        modal.style.display = 'flex';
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
                    const urlDocGrp = grp.idDetalle > 0
                        ? ('/Cycsa/publico/operaciones/documento?id_detalle=' + grp.idDetalle + '&id_hoja=' + Number(h.id || idHoja))
                        : '';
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
                        + '<div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">'
                        + (urlDocGrp ? '<a href="' + urlDocGrp + '" class="cy-rev-btn cy-rev-btn-primary" style="padding:4px 10px; font-size:11.5px;"><i class="fa-solid fa-file-lines"></i> Documento (Asteriscos / PDF)</a>' : '')
                        + (urlMatrizGrp ? '<a href="' + urlMatrizGrp + '" class="cy-rev-btn" style="padding:4px 10px; font-size:11.5px;"><i class="fa-solid fa-arrow-up-right-from-square"></i> Abrir matriz completa</a>' : '')
                        + '</div>'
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
