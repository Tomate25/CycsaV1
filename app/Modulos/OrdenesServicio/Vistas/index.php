<?php
// Vista principal - Listado Unificado de Órdenes de Servicio & Hojas de Recepción (CYCSA ERP Premium Style)
$csrfToken = (string)($csrfToken ?? ($_SESSION['csrf_token'] ?? ''));
$modoVistaUnicaOS = !empty($modoVistaUnicaOS);
?>
<link rel="stylesheet" href="/Cycsa/publico/css/cycsa-sobrio.css">
<link rel="stylesheet" href="/Cycsa/publico/css/ordenes-servicio-sobrio.css">
<link rel="stylesheet" href="/Cycsa/publico/css/rtfm13_fullscreen.css">
<style>
    :root {
        --cycsa-azul: #103487;
        --cycsa-azul-dark: #0c2766;
        --cycsa-azul-light: #eff6ff;
    }

    /* TOOLBAR Y PESTAÑAS RÁPIDAS (ESTILO LIMS/OPERACIONES) */
    .lims-toolbar-top {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 15px;
        margin-bottom: 20px;
        padding-bottom: 14px;
        border-bottom: 2px solid #f1f5f9;
    }
    .lims-quick-tabs {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
        align-items: center;
    }
    .quick-tab-link {
        padding: 8px 14px;
        min-height: 36px;
        border-radius: 8px;
        font-size: 13px;
        font-weight: 600;
        text-decoration: none;
        color: #475569;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        display: inline-flex;
        align-items: center;
        gap: 7px;
        transition: all 0.2s;
    }
    .quick-tab-link:hover {
        background: #f1f5f9;
        color: #0f172a;
    }
    .quick-tab-link.active {
        background: #103487;
        color: white;
        border-color: #103487;
        box-shadow: 0 2px 6px rgba(16, 52, 135, 0.2);
    }
    .quick-tab-badge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 20px;
        height: 20px;
        padding: 0 6px;
        border-radius: 10px;
        font-size: 11px;
        font-weight: 700;
        background: rgba(0, 0, 0, 0.08);
        color: inherit;
    }
    .quick-tab-link.active .quick-tab-badge {
        background: rgba(255, 255, 255, 0.25);
        color: white;
    }
    .os-table-container {
        overflow-x: auto;
    }
    .os-acciones-menu {
        font-size: 13px;
        min-width: 220px;
        max-height: 380px;
        overflow-y: auto;
        border-radius: 8px;
        border: 1px solid #e2e8f0;
        padding: 6px 0;
        z-index: 1065 !important;
    }

    /* MÓDULO O/S: TOKENS DE DISEÑO Y TIPOGRAFÍA (100% ANCHO DE PANTALLA) */
    .os-modulo-container {
        width: 100%;
        max-width: 100%;
        margin: 0;
        background: white;
        padding: 28px;
        border-radius: 14px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.04);
        margin-bottom: 35px;
    }

    .tabla-cycsa { 
        width: 100%; 
        border-collapse: separate; 
        border-spacing: 0; 
        margin-top: 15px; 
        font-size: 14px; 
        background: white; 
        border-radius: 10px; 
        overflow: visible; 
        border: 1px solid #e2e8f0; 
    }
    .tabla-cycsa th { 
        background-color: #f8fafc; 
        color: #475569; 
        padding: 14px 18px; 
        text-align: left; 
        font-weight: 700; 
        border-bottom: 2px solid #e2e8f0; 
        text-transform: uppercase; 
        font-size: 12px; 
        letter-spacing: 0.5px; 
    }
    .tabla-cycsa td { 
        padding: 16px 18px; 
        border-bottom: 1px solid #f1f5f9; 
        vertical-align: middle; 
        color: #1e293b; 
    }
    
    .fila-principal { cursor: pointer; transition: background-color 0.2s; }
    .fila-principal:hover { background-color: #f8fafc; }
    .fila-principal.expandida { background-color: #f0f7ff !important; }
    
    /* BADGES Y PILLS ESTANDARIZADAS */
    .badge-premium { 
        padding: 6px 12px; 
        border-radius: 6px; 
        font-size: 12px; 
        font-weight: 700; 
        display: inline-flex; 
        align-items: center; 
        gap: 6px; 
        line-height: 1.2;
    }
    .badge-muestreo-no { background-color: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }
    .badge-muestreo-si { background-color: #e0f2fe; color: #0369a1; border: 1px solid #7dd3fc; }
    .badge-muestreo-fin { background-color: #dcfce7; color: #15803d; border: 1px solid #86efac; }
    
    .badge-hoja-sin { background-color: #f1f5f9; color: #64748b; border: 1px solid #cbd5e1; }
    .badge-hoja-borrador { background-color: #fef3c7; color: #92400e; border: 1px solid #fde68a; }
    .badge-hoja-revision { background-color: #e0f2fe; color: #0369a1; border: 1px solid #7dd3fc; }
    .badge-hoja-observada { background-color: #fee2e2; color: #b91c1c; border: 1px solid #fca5a5; }
    .badge-hoja-aprobada { background-color: #dcfce7; color: #15803d; border: 1px solid #86efac; }

    /* BOTONES ESTANDARIZADOS (ALTURA MÍNIMA 38-40PX) */
    .btn-cycsa { 
        display: inline-flex; 
        align-items: center; 
        justify-content: center; 
        gap: 8px; 
        border: 1px solid transparent; 
        min-height: 38px;
        padding: 8px 16px; 
        border-radius: 6px; 
        font-size: 13px; 
        font-weight: 600; 
        font-family: 'Inter', sans-serif; 
        cursor: pointer; 
        transition: all 0.2s; 
        text-decoration: none; 
        box-sizing: border-box;
    }
    .btn-cycsa-primary { background: var(--cycsa-azul); color: white; border-color: var(--cycsa-azul); }
    .btn-cycsa-primary:hover { background: var(--cycsa-azul-dark); color: white; border-color: var(--cycsa-azul-dark); transform: translateY(-1px); }
    .btn-cycsa-secondary { background: #f8fafc; color: #334155; border-color: #cbd5e1; }
    .btn-cycsa-secondary:hover { background: #e2e8f0; color: #0f172a; border-color: #94a3b8; }
    .btn-cycsa-warning { background: #f59e0b; color: white; border-color: #f59e0b; }
    .btn-cycsa-warning:hover { background: #d97706; color: white; border-color: #d97706; }
    .btn-cycsa-success { background: #10b981; color: white; border-color: #10b981; }
    .btn-cycsa-success:hover { background: #059669; color: white; border-color: #059669; }
    .btn-cycsa-danger { background: #ef4444; color: white; border-color: #ef4444; }
    .btn-cycsa-danger:hover { background: #dc2626; color: white; border-color: #dc2626; }

    /* DROPDOWN MENU DE ACCIONES SECUNDARIAS */
    .dropdown-toggle-no-caret::after { display: none !important; }
    .dropdown-btn-mas {
        min-height: 38px;
        min-width: 38px;
        padding: 6px 12px;
        border-radius: 6px;
        border: 1.5px solid #cbd5e1;
        background: #ffffff;
        color: #475569;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: all 0.2s;
    }
    .dropdown-btn-mas:hover, .dropdown-btn-mas:focus {
        background: #f1f5f9;
        color: var(--cycsa-azul);
        border-color: #94a3b8;
    }

    .search-bar-premium { 
        display: flex; 
        gap: 12px; 
        align-items: center; 
        background: #f8fafc; 
        padding: 14px 18px; 
        border-radius: 10px; 
        border: 1px solid #e2e8f0; 
        margin-bottom: 22px; 
        flex-wrap: wrap; 
    }
    .form-control-cycsa { 
        padding: 9px 14px; 
        border: 1px solid #cbd5e1; 
        border-radius: 6px; 
        font-family: 'Inter', sans-serif; 
        font-size: 14px; 
        transition: border-color 0.2s; 
        width: 100%; 
        box-sizing: border-box; 
    }
    .form-control-cycsa:focus { 
        outline: none; 
        border-color: var(--cycsa-azul); 
        box-shadow: 0 0 0 3px rgba(16, 52, 135, 0.08); 
    }

    /* FILA DESPLEGABLE CON ACORDEÓN EN 2 COLUMNAS (CERO DUPLICADOS) */
    .fila-desplegable { display: none; background-color: #f8fafc; }
    .fila-desplegable.mostrar { display: table-row; }
    .acordeon-contenido { padding: 22px 26px; border-bottom: 2px solid #cbd5e1; }
    
    .grid-info-os { 
        display: grid; 
        grid-template-columns: 1fr 1fr; 
        gap: 22px; 
        margin-bottom: 0; 
    }
    @media (max-width: 992px) {
        .grid-info-os { grid-template-columns: 1fr; }
    }

    .tarjeta-detalle-os { 
        background: white; 
        border-radius: 10px; 
        padding: 18px 20px; 
        border: 1px solid #e2e8f0; 
        box-shadow: 0 2px 6px rgba(0,0,0,0.02); 
    }
    .tarjeta-detalle-titulo { 
        font-family: 'Outfit', sans-serif; 
        font-size: 13.5px; 
        font-weight: 700; 
        color: var(--cycsa-azul); 
        border-bottom: 1.5px solid #f1f5f9; 
        padding-bottom: 10px; 
        margin-bottom: 14px; 
        display: flex; 
        align-items: center; 
        gap: 8px; 
        text-transform: uppercase; 
        letter-spacing: 0.5px; 
    }

    .dato-fila { display: flex; font-size: 13px; margin-bottom: 9px; color: #334155; line-height: 1.45; }
    .dato-etiqueta { font-weight: 700; color: #64748b; min-width: 125px; }
    .dato-valor { flex: 1; color: #0f172a; }

    .chevron-icon { transition: transform 0.25s ease; color: #94a3b8; font-size: 13px; }
    .fila-principal.expandida .chevron-icon { transform: rotate(90deg); color: var(--cycsa-azul); }

    /* ESTILOS DE MODAL Y FORMULARIO */
    .modal-premium { display: none; position: fixed; z-index: 9999; left: 0; top: 0; width: 100%; height: 100%; overflow: auto; background-color: rgba(0,0,0,0.5); backdrop-filter: blur(4px); }
    .modal-premium-content { width: 96%; max-width: 1540px; max-height: 92vh; overflow-y: auto; padding: 22px 28px; background: white; margin: 1.5% auto; border-radius: 12px; box-shadow: 0 10px 30px rgba(0,0,0,0.2); }
</style>

<div class="container-fluid px-0 py-0 cy-os-wrap">
<div class="os-modulo-container">
    
    <?php if (!empty($_SESSION['exito'])): ?>
        <div class="cy-note mb-3 d-flex align-items-center justify-content-between gap-2" role="status">
            <div class="d-flex align-items-center gap-2">
                <span class="cy-pill cy-pill-ok">Listo</span>
                <span style="color: var(--cy-text);"><?= $_SESSION['exito'] ?></span>
            </div>
        </div>
        <?php unset($_SESSION['exito']); ?>
    <?php endif; ?>
    <?php if (!empty($_SESSION['error'])): ?>
        <div class="cy-note mb-3 d-flex align-items-center justify-content-between gap-2" role="alert">
            <div class="d-flex align-items-center gap-2">
                <span class="cy-pill cy-pill-danger">Aviso</span>
                <span style="color: var(--cy-text);"><?= htmlspecialchars($_SESSION['error'], ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        </div>
        <?php unset($_SESSION['error']); ?>
    <?php endif; ?>

    <!-- CABECERA SOBRIA + PESTAÑAS SEGMENTADAS (ESTILO CAPTURA TÉCNICA) -->
    <div<?= $modoVistaUnicaOS ? ' style="display:none;"' : '' ?>>
    <div class="cy-os-header lims-toolbar-top">
        <div class="cy-os-header-left">
            <h1 class="cy-page-title">Órdenes de Servicio</h1>
            <div class="cy-meta">
                Gestión integral CYCSA-RG-FM-39 V1R1, muestreo en campo y hojas de recepción CYCSA-RT-FM-13.
            </div>
        </div>
        <div class="cy-os-header-actions">
            <div class="lims-quick-tabs">
                <a href="/Cycsa/publico/ordenes-servicio?tab=activas<?= !empty($busqueda) ? '&q=' . urlencode($busqueda) : '' ?>" class="quick-tab-link <?= ($tabActiva === 'activas') ? 'active' : '' ?>">
                    Órdenes Activas
                    <span class="quick-tab-badge"><?= $conteosTabs['activas'] ?? 0 ?></span>
                </a>
                <a href="/Cycsa/publico/ordenes-servicio?tab=muestreo<?= !empty($busqueda) ? '&q=' . urlencode($busqueda) : '' ?>" class="quick-tab-link <?= ($tabActiva === 'muestreo') ? 'active' : '' ?>">
                    Requiere Muestreo
                    <span class="quick-tab-badge"><?= $conteosTabs['muestreo'] ?? 0 ?></span>
                </a>
                <a href="/Cycsa/publico/ordenes-servicio?tab=historico<?= !empty($busqueda) ? '&q=' . urlencode($busqueda) : '' ?>" class="quick-tab-link <?= ($tabActiva === 'historico') ? 'active' : '' ?>">
                    Histórico / Finalizadas
                    <span class="quick-tab-badge"><?= $conteosTabs['historico'] ?? 0 ?></span>
                </a>
                <a href="/Cycsa/publico/ordenes-servicio?tab=todas<?= !empty($busqueda) ? '&q=' . urlencode($busqueda) : '' ?>" class="quick-tab-link <?= ($tabActiva === 'todas') ? 'active' : '' ?>">
                    Todas
                    <span class="quick-tab-badge"><?= $conteosTabs['todas'] ?? 0 ?></span>
                </a>
            </div>
            <a href="/Cycsa/publico/cotizaciones" class="btn-cycsa btn-cycsa-secondary">
                Ir a Cotizaciones
            </a>
        </div>
    </div>

    <?php if (!empty($notificaciones_os)): ?>
    <div class="mb-3" style="background: #f0f9ff; border: 1.5px solid #0284c7; border-radius: 10px; padding: 12px 16px;">
        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px; margin-bottom: 8px;">
            <strong style="color: #0c4a6e; font-size: 13.5px;">
                <i class="fa-solid fa-bell me-1"></i> Notificaciones pendientes de Órdenes de Servicio (<?= count($notificaciones_os) ?>)
            </strong>
        </div>
        <div style="display: flex; flex-direction: column; gap: 6px;">
            <?php foreach ($notificaciones_os as $notifOs):
                $esAlertaPlazo = (($notifOs['tipo'] ?? '') === 'alerta_vencimiento_mensual');
            ?>
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; background: <?= $esAlertaPlazo ? '#fef2f2' : '#ffffff' ?>; border: 1px solid <?= $esAlertaPlazo ? '#fca5a5' : '#bae6fd' ?>; border-radius: 7px; padding: 8px 12px; font-size: 12.5px;">
                <div>
                    <span class="cy-pill <?= $esAlertaPlazo ? 'cy-pill-danger' : 'cy-pill-ok' ?> me-1"><?= $esAlertaPlazo ? 'Alerta Plazo' : 'Orden Ejecutada' ?></span>
                    <strong style="color: #0f172a;"><?= htmlspecialchars((string)($notifOs['titulo'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong>
                    <div style="color: #475569; margin-top: 2px;"><?= htmlspecialchars((string)($notifOs['mensaje'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <a href="/Cycsa/publico/ordenes-servicio/detalle?id=<?= (int)($notifOs['id_os'] ?? 0) ?>" class="btn-cycsa btn-cycsa-primary" style="font-size: 12px; padding: 5px 12px; white-space: nowrap;">
                    Abrir O/S y Confirmar
                </a>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php
    $hojasDevueltasGlobalOS = [];
    foreach (($ordenes ?? []) as $osCheckDev) {
        foreach (($osCheckDev['hojas_servicio'] ?? []) as $hCheckDev) {
            $estDevTmp = strtolower(trim((string)($hCheckDev['estado_revision_recepcion'] ?? '')));
            if ($estDevTmp === 'devuelta') {
                $hojasDevueltasGlobalOS[] = [
                    'id_os' => (int)($osCheckDev['id'] ?? 0),
                    'codigo_os' => (string)($osCheckDev['codigo_os'] ?? ''),
                    'cliente_nombre' => (string)($osCheckDev['cliente_nombre'] ?? ''),
                    'id_hoja' => (int)($hCheckDev['id'] ?? 0),
                    'numero_registro' => (string)($hCheckDev['numero_registro'] ?? ('#' . (int)($hCheckDev['id'] ?? 0))),
                    'motivo' => trim((string)($hCheckDev['motivo_devolucion_recepcion'] ?? '')),
                ];
            }
        }
    }
    ?>
    <?php if (!empty($hojasDevueltasGlobalOS)): ?>
    <div id="alerta-recepcion-devuelta-os" class="mb-3" style="background: #fef2f2; border: 1.5px solid #fca5a5; border-left: 5px solid #dc2626; border-radius: 10px; padding: 12px 16px;">
        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px; margin-bottom: 8px;">
            <strong style="color: #991b1b; font-size: 13.5px;">
                <i class="fa-solid fa-rotate-left me-1"></i> Recepción devuelta por Operaciones para corrección (<?= count($hojasDevueltasGlobalOS) ?>)
            </strong>
        </div>
        <div style="display: flex; flex-direction: column; gap: 7px;">
            <?php foreach ($hojasDevueltasGlobalOS as $hdAlert): ?>
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; background: #ffffff; border: 1px solid #fecaca; border-radius: 8px; padding: 9px 12px; font-size: 12.5px;">
                <div>
                    <span class="cy-pill cy-pill-danger me-1">Devuelta</span>
                    <strong style="color: #0f172a; font-family: monospace;"><?= htmlspecialchars($hdAlert['codigo_os'], ENT_QUOTES, 'UTF-8') ?></strong>
                    <span style="color: #475569;">· Hoja Reg: <strong><?= htmlspecialchars($hdAlert['numero_registro'], ENT_QUOTES, 'UTF-8') ?></strong> · <?= htmlspecialchars($hdAlert['cliente_nombre'], ENT_QUOTES, 'UTF-8') ?></span>
                    <div style="color: #991b1b; margin-top: 3px;">
                        <strong>Observación:</strong> <?= htmlspecialchars($hdAlert['motivo'] !== '' ? $hdAlert['motivo'] : 'Corregir datos de recepción y reenviar a revisión.', ENT_QUOTES, 'UTF-8') ?>
                    </div>
                </div>
                <button type="button"
                        class="btn-cycsa btn-cycsa-danger"
                        style="font-size: 12px; padding: 6px 13px; white-space: nowrap;"
                        onclick="abrirModalDatosRecepcion(<?= (int)$hdAlert['id_os'] ?>, '<?= htmlspecialchars(addslashes($hdAlert['codigo_os']), ENT_QUOTES, 'UTF-8') ?>', <?= (int)$hdAlert['id_hoja'] ?>)">
                    <i class="fa-solid fa-pen-to-square"></i> Corregir Recepción
                </button>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- BUSCADOR Y FILTROS -->
    <form method="GET" action="/Cycsa/publico/ordenes-servicio" class="search-bar-premium" style="display:flex; flex-direction:column; gap:12px;">
        <input type="hidden" name="tab" value="<?= htmlspecialchars($tabActiva ?? 'activas', ENT_QUOTES, 'UTF-8') ?>">
        <div style="display: flex; gap: 10px; width: 100%; flex-wrap: wrap; align-items: center;">
            <div style="flex: 1; min-width: 260px;">
                <input type="text" name="q" placeholder="Buscar por código O/S, cotización, cliente o proyecto..." value="<?= htmlspecialchars($busqueda ?? '', ENT_QUOTES, 'UTF-8') ?>" class="form-control-cycsa" style="min-height: 38px;" aria-label="Buscar órdenes de servicio">
            </div>
            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                <button type="submit" class="btn-cycsa btn-cycsa-primary" style="min-height: 38px;">Buscar</button>
                <?php if(!empty($busqueda) || !empty($filtros['estado']) || !empty($filtros['desde']) || !empty($filtros['hasta'])): ?>
                    <a href="/Cycsa/publico/ordenes-servicio?tab=<?= urlencode($tabActiva ?? 'activas') ?>" class="btn-cycsa btn-cycsa-secondary" style="min-height: 38px;">Limpiar</a>
                <?php endif; ?>
            </div>
        </div>
        <!-- FILTROS SECUNDARIOS SPRINT F -->
        <div style="display: flex; gap: 14px; width: 100%; flex-wrap: wrap; align-items: center; font-size: 13px; color: #475569; padding-top: 4px;">
            <div style="display:flex; align-items:center; gap:6px;">
                <label for="filtro_estado" style="font-weight:600; white-space:nowrap;"><i class="fa-solid fa-filter me-1 text-secondary"></i> Estado:</label>
                <select name="estado" id="filtro_estado" class="form-control-cycsa" style="width: auto; padding: 6px 12px; min-height: 36px; font-size: 13px;">
                    <option value="">-- Todos los estados --</option>
                    <option value="Pendiente" <?= (($filtros['estado'] ?? '') === 'Pendiente') ? 'selected' : '' ?>>Pendiente / Por Aprobar</option>
                    <option value="En Proceso" <?= (($filtros['estado'] ?? '') === 'En Proceso') ? 'selected' : '' ?>>En Proceso</option>
                    <option value="Ejecutada" <?= (($filtros['estado'] ?? '') === 'Ejecutada') ? 'selected' : '' ?>>Ejecutada</option>
                    <option value="Finalizado" <?= (($filtros['estado'] ?? '') === 'Finalizado') ? 'selected' : '' ?>>Finalizado</option>
                    <option value="Archivado" <?= (($filtros['estado'] ?? '') === 'Archivado') ? 'selected' : '' ?>>Archivado</option>
                </select>
            </div>
            <div style="display:flex; align-items:center; gap:6px;">
                <label for="filtro_desde" style="font-weight:600; white-space:nowrap;"><i class="fa-regular fa-calendar me-1 text-secondary"></i> Desde:</label>
                <input type="date" name="desde" id="filtro_desde" value="<?= htmlspecialchars($filtros['desde'] ?? '', ENT_QUOTES, 'UTF-8') ?>" class="form-control-cycsa" style="width: auto; padding: 6px 10px; min-height: 36px; font-size: 13px;">
            </div>
            <div style="display:flex; align-items:center; gap:6px;">
                <label for="filtro_hasta" style="font-weight:600; white-space:nowrap;">Hasta:</label>
                <input type="date" name="hasta" id="filtro_hasta" value="<?= htmlspecialchars($filtros['hasta'] ?? '', ENT_QUOTES, 'UTF-8') ?>" class="form-control-cycsa" style="width: auto; padding: 6px 10px; min-height: 36px; font-size: 13px;">
            </div>
        </div>
    </form>

    <!-- TABLA DE REGISTROS CON DESPLIEGUE INTELIGENTE (5 COLUMNAS DESDENSIFICADAS) -->
    <div class="os-table-container">
        <table class="tabla-cycsa">
            <thead>
                <tr>
                    <th style="width: 230px;">Código O/S / Cotización</th>
                    <th>Cliente / Proyecto</th>
                    <th style="width: 125px;">Emisión</th>
                    <th style="width: 270px;">Estado Operativo</th>
                    <th style="text-align: right; width: 240px;">Acción</th>
                </tr>
            </thead>
            <tbody>
                <?php $osPanelTemplates = []; ?>
                <?php if (!empty($ordenes)): ?>
                    <?php foreach ($ordenes as $os): 
                        $esFinalizadaOArchivo = in_array($os['estado'] ?? '', ['Finalizado', 'Archivado', 'Cerrado'], true);
                    ?>
                        <?php
                        // Detectar si alguna muestra de las hojas registradas tiene prefijo MC o MS
                        $tieneHojasOS = !empty($os['id_hoja']) || !empty($os['hojas_servicio']);
                        $tieneMuestrasMC = false;
                        $tieneMuestrasMS = false;
                        if (!empty($os['muestras_json'])) {
                            $mArr = json_decode($os['muestras_json'], true) ?: [];
                            foreach ($mArr as $m) {
                                $c = strtoupper(trim($m['nombre_muestra'] ?? ($m['codigo_muestra'] ?? '')));
                                if (str_starts_with($c, 'MC-')) $tieneMuestrasMC = true;
                                if (str_starts_with($c, 'MS-')) $tieneMuestrasMS = true;
                            }
                        }
                        if (!empty($os['hojas_servicio'])) {
                            foreach ($os['hojas_servicio'] as $hServ) {
                                $mArr = json_decode($hServ['muestras_json'] ?? '[]', true) ?: [];
                                foreach ($mArr as $m) {
                                    $c = strtoupper(trim($m['nombre_muestra'] ?? ($m['codigo_muestra'] ?? '')));
                                    if (str_starts_with($c, 'MC-')) $tieneMuestrasMC = true;
                                    if (str_starts_with($c, 'MS-')) $tieneMuestrasMS = true;
                                }
                            }
                        }

                        // Determinar estado de muestreo para Casos A, B y C
                        $estadoMuestreo = 'sin_decidir';
                        if (!empty($os['id_pm'])) {
                            if (in_array($os['estado_muestreo'], ['Programado', 'En Proceso', 'En Campo'])) {
                                $estadoMuestreo = 'en_proceso';
                            } else {
                                $estadoMuestreo = 'muestreo_campo_finalizado';
                            }
                        } elseif ($tieneMuestrasMC || $os['requiere_muestreo'] === 1 || $os['requiere_muestreo'] === '1') {
                            if ($tieneHojasOS) {
                                $estadoMuestreo = 'muestreo_campo_finalizado';
                            } else {
                                $estadoMuestreo = 'pendiente_programar';
                            }
                        } elseif ($tieneMuestrasMS || $os['requiere_muestreo'] === 0 || $os['requiere_muestreo'] === '0') {
                            $estadoMuestreo = 'no_aplica';
                        }

                        // Estado de la Hoja RT-FM-13 y aprobación general
                        $tieneHoja = !empty($os['id_hoja']);
                        $estadoOS = $os['estado'];
                        $cantHojas = count($os['hojas_servicio'] ?? []);
                        $hojasDevueltasFila = [];
                        foreach (($os['hojas_servicio'] ?? []) as $hDevCheck) {
                            if (strtolower(trim((string)($hDevCheck['estado_revision_recepcion'] ?? ''))) === 'devuelta') {
                                $hojasDevueltasFila[] = $hDevCheck;
                            }
                        }
                        $tieneRecepcionDevueltaFila = !empty($hojasDevueltasFila);
                        $primeraHojaDevueltaFila = $hojasDevueltasFila[0] ?? null;

                        // Gate duro: La O/S debe estar formalmente aprobada (o en flujo operativo posterior)
                        $esOSAprobada = esOrdenServicioAprobada($os['estado'] ?? null);

                        $ensayosAprobarModal = [];
                        foreach (($os['items'] ?? []) as $itEns) {
                            $idDetalleEns = (int)($itEns['id'] ?? 0);
                            if ($idDetalleEns <= 0) {
                                continue;
                            }
                            $ensayosAprobarModal[] = [
                                'id' => $idDetalleEns,
                                'nombre' => (string)($itEns['descripcion_ensayo'] ?? 'Ensayo'),
                                'norma' => (string)($itEns['norma_astm'] ?? ''),
                                'codigo' => (string)($itEns['codigo_servicio'] ?? ''),
                            ];
                        }
                        $ensayosAprobarJson = htmlspecialchars(
                            json_encode($ensayosAprobarModal, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
                            ENT_QUOTES,
                            'UTF-8'
                        );
                        ?>
                        <!-- FILA PRINCIPAL -->
                        <tr class="fila-principal" id="fila-os-<?= $os['id'] ?>">
                            
                            <!-- COLUMNA 1: CÓDIGO O/S Y COTIZACIÓN -->
                            <td>
                                <div>
                                    <button type="button" class="cy-os-code-btn" onclick="abrirModalOpcionesOS(<?= (int)$os['id'] ?>)" title="Abrir ventana de detalles y opciones de la Orden de Servicio">
                                        <span><?= htmlspecialchars($os['codigo_os']) ?></span>
                                        <span class="cy-meta" style="font-weight: 500;">v<?= (int)($os['version'] ?? 1) ?></span>
                                    </button>
                                    <div class="cy-meta mt-1">
                                        Cot. <?= htmlspecialchars($os['cotizacion_codigo'] ?? 'N/A') ?>
                                    </div>
                                    <?php
                                    $vigOS = $os['vigencia_contrato'] ?? [];
                                    $esLargoOS = !empty($os['es_multimes']) || !empty($vigOS['es_contrato_largo']);
                                    if ($esLargoOS):
                                        $estVig = $vigOS['estado_vigencia'] ?? 'vigente';
                                        $bgVig = $estVig === 'vencido' ? '#fee2e2' : ($estVig === 'por_vencer' ? '#fef3c7' : '#e0e7ff');
                                        $colVig = $estVig === 'vencido' ? '#991b1b' : ($estVig === 'por_vencer' ? '#92400e' : '#3730a3');
                                        $brdVig = $estVig === 'vencido' ? '#fecaca' : ($estVig === 'por_vencer' ? '#fde68a' : '#c7d2fe');
                                        $txtPlazo = !empty($vigOS['duracion_meses']) ? ((int)$vigOS['duracion_meses'] . 'm') : ($os['periodicidad'] ?? 'Mensual');
                                        $txtFinCorto = !empty($vigOS['fecha_fin']) ? date('d/m/y', strtotime($vigOS['fecha_fin'])) : '';
                                        $diasRest = $vigOS['dias_restantes'] ?? null;
                                    ?>
                                        <button type="button"
                                                onclick="abrirModalPeriodoContrato(<?= $os['id'] ?>)"
                                                class="badge-premium"
                                                style="background: <?= $bgVig ?>; color: <?= $colVig ?>; border: 1px solid <?= $brdVig ?>; font-size: 11px; padding: 2px 8px; margin-top: 4px; display: inline-flex; cursor: pointer;"
                                                title="<?= htmlspecialchars(($vigOS['etiqueta_corta'] ?? 'Contrato Largo') . ($diasRest !== null ? " ({$diasRest} días restantes)" : '')) ?>">
                                            <i class="fa-solid fa-repeat"></i> Contrato <?= htmlspecialchars($txtPlazo) ?><?= $txtFinCorto !== '' ? ' · Fin ' . $txtFinCorto : '' ?>
                                        </button>
                                    <?php elseif (!$esFinalizadaOArchivo): ?>
                                        <button type="button"
                                                onclick="abrirModalPeriodoContrato(<?= $os['id'] ?>)"
                                                style="background: #F9FAFB; color: #374151; border: 1px dashed #9CA3AF; font-size: 11px; font-weight: 600; padding: 2px 7px; border-radius: 6px; margin-top: 4px; display: inline-flex; align-items: center; gap: 4px; cursor: pointer;"
                                                title="Configurar período y activar, desactivar o agregar productos de la O/S">
                                            <i class="fa-solid fa-sliders"></i> Período / Productos
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <!-- COLUMNA 2: CLIENTE Y PROYECTO -->
                            <td>
                                <div style="font-weight: 700; color: #0f172a; font-size: 14px; line-height: 1.3;">
                                    <?= htmlspecialchars($os['cliente_nombre']) ?>
                                </div>
                                <div style="color: #64748b; font-size: 12.5px; margin-top: 4px; display: flex; align-items: center; gap: 6px;">
                                    <i class="fa-solid fa-map-pin" style="color: #94a3b8; font-size: 11px;"></i>
                                    <span><?= htmlspecialchars($os['nombre_proyecto'] ?? 'Sin nombre de proyecto') ?></span>
                                </div>
                            </td>

                            <!-- COLUMNA 3: EMISIÓN -->
                            <td style="color: #334155; font-weight: 600; font-size: 13.5px; white-space: nowrap;">
                                <i class="fa-regular fa-calendar" style="color: #94a3b8; margin-right: 4px;"></i>
                                <?= date('d/m/Y', strtotime($os['fecha_emision'])) ?>
                            </td>

                            <!-- COLUMNA 4: ESTADO OPERATIVO (VISITA + HOJA RT-FM-13) -->
                            <td>
                                <div style="display: flex; flex-direction: column; gap: 6px;">
                                    <!-- Pill 1: Modalidad / Muestreo -->
                                    <div>
                                        <?php if ($estadoMuestreo === 'en_proceso'): ?>
                                            <span class="badge-premium badge-muestreo-si" title="Técnico en campo">
                                                <i class="fa-solid fa-truck-pickup"></i> En Campo
                                            </span>
                                            <?php if (!empty($os['tecnico_nombre'])): ?>
                                                <span style="color: #475569; font-size: 11.5px; font-weight: 500; margin-left: 4px;">(<?= htmlspecialchars($os['tecnico_nombre']) ?>)</span>
                                            <?php endif; ?>
                                        <?php elseif ($estadoMuestreo === 'muestreo_campo_finalizado' || $estadoMuestreo === 'finalizado'): ?>
                                            <span class="badge-premium badge-muestreo-fin" title="Muestreo en obra registrado y recibido en laboratorio">
                                                <i class="fa-solid fa-circle-check"></i> <?= !empty($os['id_pm']) ? 'Muestreo Finalizado' : 'Muestreo en Campo (MC)' ?>
                                            </span>
                                            <?php 
                                            $tecBadge = !empty($os['tecnico_nombre']) ? $os['tecnico_nombre'] : (!empty($os['nombre_persona_toma_muestra']) ? $os['nombre_persona_toma_muestra'] : '');
                                            if (!empty($tecBadge)): ?>
                                                <span style="color: #475569; font-size: 11.5px; font-weight: 500; margin-left: 4px;">(<?= htmlspecialchars($tecBadge) ?>)</span>
                                            <?php endif; ?>
                                        <?php elseif ($estadoMuestreo === 'pendiente_programar'): ?>
                                            <span class="badge-premium badge-hoja-borrador" title="Requiere asignación de salida a campo">
                                                <i class="fa-solid fa-calendar-plus"></i> Requiere Muestreo
                                            </span>
                                        <?php elseif ($estadoMuestreo === 'no_aplica'): ?>
                                            <span class="badge-premium badge-muestreo-no" title="Entrega de muestras directamente en ventanilla (MS)">
                                                <i class="fa-solid fa-flask"></i> Ingreso Directo
                                            </span>
                                        <?php else: ?>
                                            <span class="badge-premium" style="background:#fef3c7; color:#92400e; border:1px solid #fde68a;" title="Modalidad por definir al emitir hoja">
                                                <i class="fa-solid fa-circle-question"></i> Por Definir
                                            </span>
                                        <?php endif; ?>
                                    </div>

                                    <!-- Pill 2: Estado de Hoja RT-FM-13 -->
                                    <div>
                                        <?php if ($esFinalizadaOArchivo): ?>
                                            <?php if ($cantHojas > 0): ?>
                                                <span class="badge-premium badge-hoja-aprobada">
                                                    <i class="fa-solid fa-file-circle-check"></i> <?= $cantHojas ?> Hoja(s) Registrada(s) (<?= htmlspecialchars($os['estado']) ?>)
                                                </span>
                                            <?php else: ?>
                                                <span class="badge-premium badge-hoja-aprobada">
                                                    <i class="fa-solid fa-box-archive"></i> <?= htmlspecialchars($os['estado']) ?>
                                                </span>
                                            <?php endif; ?>
                                        <?php elseif (!$esOSAprobada): ?>
                                            <span class="badge-premium" style="background: #fffbeb; color: #b45309; border: 1px solid #fde68a;">
                                                <i class="fa-solid fa-hourglass-half"></i> O/S Por Aprobar
                                            </span>
                                        <?php elseif ($cantHojas === 0): ?>
                                            <span class="badge-premium badge-hoja-sin">
                                                <i class="fa-solid fa-file-circle-plus"></i> Sin Hoja RT-FM-13
                                            </span>
                                        <?php else: ?>
                                            <span class="badge-premium badge-hoja-aprobada">
                                                <i class="fa-solid fa-file-circle-check"></i> <?= $cantHojas ?> Hoja(s) Registrada(s)
                                            </span>
                                            <?php if ($tieneRecepcionDevueltaFila):
                                                $motDevFila = trim((string)($primeraHojaDevueltaFila['motivo_devolucion_recepcion'] ?? ''));
                                            ?>
                                                <div style="margin-top: 5px;">
                                                    <span class="badge-premium" style="background:#fee2e2; color:#991b1b; border:1px solid #fca5a5;" title="<?= htmlspecialchars($motDevFila ?: 'Devuelta por Operaciones para corrección', ENT_QUOTES, 'UTF-8') ?>">
                                                        <i class="fa-solid fa-rotate-left"></i> Recepción Devuelta (<?= count($hojasDevueltasFila) ?>)
                                                    </span>
                                                    <?php if ($motDevFila !== ''): ?>
                                                        <div style="font-size: 11.5px; color: #991b1b; margin-top: 3px; line-height: 1.3; max-width: 260px;">
                                                            <?= htmlspecialchars(mb_strimwidth($motDevFila, 0, 90, '...'), ENT_QUOTES, 'UTF-8') ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>

                            <!-- COLUMNA 5: ACCIÓN PRIMARIA + BOTÓN ABRIR VENTANA + MENÚ MÁS -->
                            <td style="text-align: right; white-space: nowrap;">
                                <div style="display: inline-flex; gap: 6px; justify-content: flex-end; align-items: center;">
                                    
                                    <!-- BOTÓN PRIMARIO SEGÚN EL SIGUIENTE PASO LÓGICO -->
                                    <?php if ($esFinalizadaOArchivo): ?>
                                        <button type="button" class="btn-cycsa btn-cycsa-secondary" onclick="abrirModalOpcionesOS(<?= (int)$os['id'] ?>)" title="Abrir ventana con detalles, hojas y opciones de esta Orden de Servicio">
                                            Abrir<?= $cantHojas > 0 ? ' (' . $cantHojas . ')' : '' ?>
                                        </button>
                                    <?php elseif (!$esOSAprobada): ?>
                                        <?php if (in_array($_SESSION['usuario_rol'] ?? 0, [1, 3]) || tienePermiso('ordenes_servicio', 'aprobar')): ?>
                                            <a href="/Cycsa/publico/ordenes-servicio/editar?id_os=<?= $os['id'] ?>"
                                               class="btn-cycsa btn-cycsa-primary"
                                               title="Revisar y editar toda la Orden de Servicio antes de aprobarla">
                                                Editar y Aprobar
                                            </a>
                                        <?php else: ?>
                                            <a href="/Cycsa/publico/ordenes-servicio/editar?id_os=<?= $os['id'] ?>"
                                               class="btn-cycsa btn-cycsa-secondary"
                                               title="Revisar o editar antes de la aprobación de supervisión">
                                                Editar O/S
                                            </a>
                                        <?php endif; ?>
                                        <button type="button" class="btn-cycsa btn-cycsa-secondary" onclick="abrirModalOpcionesOS(<?= (int)$os['id'] ?>)" title="Abrir ventana con detalles y otras opciones">
                                            Abrir
                                        </button>
                                    <?php else: ?>
                                        <?php if ($cantHojas === 0): ?>
                                            <button type="button" class="btn-cycsa btn-cycsa-primary"
                                                    data-id-os="<?= $os['id'] ?>"
                                                    data-codigo-os="<?= htmlspecialchars($os['codigo_os']) ?>"
                                                    data-estado-muestreo="<?= $estadoMuestreo ?>"
                                                    onclick="abrirModalHojaSolicitud(<?= $os['id'] ?>, '<?= htmlspecialchars(addslashes($os['codigo_os'])) ?>', 0, true)">
                                                Registrar Hoja
                                            </button>
                                            <button type="button" class="btn-cycsa btn-cycsa-secondary" onclick="abrirModalOpcionesOS(<?= (int)$os['id'] ?>)" title="Abrir ventana con detalles y otras opciones">
                                                Abrir
                                            </button>
                                        <?php else: ?>
                                            <?php if ($tieneRecepcionDevueltaFila && !empty($primeraHojaDevueltaFila['id'])): ?>
                                                <button type="button" class="btn-cycsa btn-cycsa-danger"
                                                        onclick="abrirModalDatosRecepcion(<?= (int)$os['id'] ?>, '<?= htmlspecialchars(addslashes($os['codigo_os']), ENT_QUOTES, 'UTF-8') ?>', <?= (int)$primeraHojaDevueltaFila['id'] ?>)"
                                                        title="Abrir Datos de Recepción para corregir lo devuelto por Operaciones">
                                                    <i class="fa-solid fa-rotate-left"></i> Corregir Recepción
                                                </button>
                                            <?php endif; ?>
                                            <button type="button" class="btn-cycsa btn-cycsa-secondary" onclick="abrirModalOpcionesOS(<?= (int)$os['id'] ?>)" title="Abrir ventana con detalles, hojas RT-FM-13 y otras opciones">
                                                Abrir (<?= $cantHojas ?>)
                                            </button>
                                        <?php endif; ?>
                                    <?php endif; ?>

                                    <!-- MENÚ DESPLEGABLE MÁS ACCIONES (BOOTSTRAP 5 DROPDOWN) -->
                                    <div class="dropdown" style="display: inline-block;">
                                        <button class="dropdown-btn-mas dropdown-toggle-no-caret" type="button" id="dropdownMenuOS<?= $os['id'] ?>" data-bs-toggle="dropdown" data-bs-boundary="viewport" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" title="Más opciones de la Orden de Servicio">
                                            <i class="fa-solid fa-ellipsis-vertical"></i>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end shadow-sm os-acciones-menu" aria-labelledby="dropdownMenuOS<?= $os['id'] ?>">
                                            <?php if (!in_array($os['estado'], ['Finalizado', 'Archivado', 'Cerrado'], true)): ?>
                                                <?php if (!$esOSAprobada && (in_array($_SESSION['usuario_rol'] ?? 0, [1, 3]) || tienePermiso('ordenes_servicio', 'aprobar'))): ?>
                                                <li>
                                                    <button type="button" class="dropdown-item py-2 text-success fw-semibold"
                                                            data-ensayos="<?= $ensayosAprobarJson ?>"
                                                            onclick="abrirModalAprobarOS(<?= $os['id'] ?>, '<?= htmlspecialchars($os['codigo_os']) ?>', '<?= htmlspecialchars(addslashes($os['cliente_nombre'])) ?>', '<?= htmlspecialchars(addslashes($os['nombre_proyecto'] ?? '')) ?>', this)">
                                                        <i class="fa-solid fa-check-double me-2"></i> Aprobación rápida
                                                    </button>
                                                </li>
                                                <?php endif; ?>
                                                <li>
                                                    <a class="dropdown-item py-2" href="/Cycsa/publico/ordenes-servicio/editar?id_os=<?= $os['id'] ?>">
                                                        <i class="fa-solid fa-pen-to-square me-2 text-warning"></i> Editar Orden de Servicio
                                                    </a>
                                                </li>
                                                <li>
                                                    <button type="button" class="dropdown-item py-2" onclick="abrirModalPeriodoContrato(<?= $os['id'] ?>, 'productos')">
                                                        <i class="fa-solid fa-flask-vial me-2 text-primary"></i> Productos (Desactivar / Activar / Agregar)
                                                    </button>
                                                </li>
                                                <li>
                                                    <button type="button" class="dropdown-item py-2" onclick="abrirModalPeriodoContrato(<?= $os['id'] ?>, 'periodo')">
                                                        <i class="fa-solid fa-calendar-days me-2 text-primary"></i> Configurar Período / Contrato Largo
                                                    </button>
                                                </li>
                                            <?php endif; ?>
                                            <li>
                                                <a class="dropdown-item py-2" href="/Cycsa/publico/ordenes-servicio/detalle?id=<?= $os['id'] ?>">
                                                    <i class="fa-solid fa-file-lines me-2" style="color:var(--cycsa-azul);"></i> Ver Documento O/S (FM-39)
                                                </a>
                                            </li>
                                            <li>
                                                <a class="dropdown-item py-2" href="/Cycsa/publico/ordenes-servicio/descargar-pdf?id=<?= $os['id'] ?>" target="_blank">
                                                    <i class="fa-solid fa-file-pdf me-2 text-danger"></i> Descargar PDF O/S (RG-FM-39)
                                                </a>
                                            </li>
                                            <?php if (!empty($os['id_pm'])): ?>
                                                <li>
                                                    <a class="dropdown-item py-2" href="/Cycsa/publico/ordenes-servicio/imprimir-checklist?id=<?= $os['id'] ?>" target="_blank">
                                                        <i class="fa-solid fa-print me-2 text-secondary"></i> Checklist Campo (FM-40 B)
                                                    </a>
                                                </li>
                                                <li>
                                                    <a class="dropdown-item py-2" href="/Cycsa/publico/ordenes-servicio/programar-muestreo?id=<?= $os['id'] ?>">
                                                        <i class="fa-solid fa-pen-to-square me-2 text-secondary"></i> Ver/Editar Datos Muestreo
                                                    </a>
                                                </li>
                                            <?php elseif ($os['requiere_muestreo'] === 1 || $os['requiere_muestreo'] === '1'): ?>
                                                <li>
                                                    <a class="dropdown-item py-2" href="/Cycsa/publico/ordenes-servicio/programar-muestreo?id=<?= $os['id'] ?>">
                                                        <i class="fa-solid fa-truck-pickup me-2 text-primary"></i> Programar Muestreo en Campo
                                                    </a>
                                                </li>
                                            <?php endif; ?>
                                            
                                            <?php if ($esOSAprobada && !$esFinalizadaOArchivo): ?>
                                                <li><hr class="dropdown-divider my-1"></li>
                                                <li>
                                                    <button type="button" class="dropdown-item py-2"
                                                            data-id-os="<?= $os['id'] ?>"
                                                            data-codigo-os="<?= htmlspecialchars($os['codigo_os']) ?>"
                                                            data-estado-muestreo="<?= $estadoMuestreo ?>"
                                                            data-tecnico="<?= htmlspecialchars($os['tecnico_nombre'] ?? '') ?>"
                                                            data-fecha-ida="<?= !empty($os['fecha_ida']) ? date('d/m/Y H:i', strtotime($os['fecha_ida'])) : '' ?>"
                                                            data-fecha-llegada="<?= !empty($os['fecha_llegada']) ? date('d/m/Y H:i', strtotime($os['fecha_llegada'])) : '' ?>"
                                                            onclick="abrirModalHojaSolicitud(<?= $os['id'] ?>, '<?= htmlspecialchars($os['codigo_os']) ?>', 0, true)">
                                                        <i class="fa-solid fa-plus-circle me-2 text-success"></i> + Nueva Hoja RT-FM-13
                                                    </button>
                                                </li>
                                                <?php if ($cantHojas > 0): ?>
                                                    <li>
                                                        <a class="dropdown-item py-2" href="/Cycsa/publico/hojas-servicio/descargar?id_os=<?= $os['id'] ?>" target="_blank">
                                                            <i class="fa-solid fa-file-pdf me-2 text-danger"></i> Descargar PDF Oficial
                                                        </a>
                                                    </li>
                                                    <?php if (!empty($os['id_hoja'])): ?>
                                                    <li>
                                                        <a class="dropdown-item py-2" href="/Cycsa/publico/laboratorio/imprimir-solicitud?id_hoja=<?= (int)$os['id_hoja'] ?>" target="_blank">
                                                            <i class="fa-solid fa-flask me-2" style="color:#7c3aed;"></i> Hoja RT-FM-60 (Laboratorio)
                                                        </a>
                                                    </li>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            <?php elseif ($esFinalizadaOArchivo && $cantHojas > 0): ?>
                                                <li><hr class="dropdown-divider my-1"></li>
                                                <li>
                                                    <a class="dropdown-item py-2" href="/Cycsa/publico/hojas-servicio/descargar?id_os=<?= $os['id'] ?>" target="_blank">
                                                        <i class="fa-solid fa-file-pdf me-2 text-danger"></i> Descargar PDF Oficial
                                                    </a>
                                                </li>
                                            <?php elseif (!$esFinalizadaOArchivo): ?>
                                                <li><hr class="dropdown-divider my-1"></li>
                                                <li>
                                                    <button type="button" class="dropdown-item py-2 text-muted disabled" disabled style="opacity: 0.6; cursor: not-allowed;" title="La Orden de Servicio debe estar en estado Aprobada para registrar Hojas de Solicitud (CYCSA-RT-FM-13)">
                                                        <i class="fa-solid fa-lock me-2 text-muted"></i> + Nueva Hoja RT-FM-13 (Requiere Aprobación)
                                                    </button>
                                                </li>
                                            <?php endif; ?>
                                            
                                            <li><hr class="dropdown-divider my-1"></li>
                                            <li>
                                                <a class="dropdown-item py-2" href="/Cycsa/publico/operaciones/ver?id_os=<?= $os['id'] ?>">
                                                    <i class="fa-solid fa-arrow-up-right-from-square me-2 text-primary"></i> Ver en Operaciones (Página Completa)
                                                </a>
                                            </li>
                                        </ul>
                                    </div>

                                </div>
                            </td>
                        </tr>

                        <!-- CONTENIDO DE LA VENTANA DE OPCIONES (CAPTURADO FUERA DEL TBODY PARA MANTENER TABLA LIMPIA) -->
                        <?php ob_start(); ?>
                        <template id="os-panel-tpl-<?= (int)$os['id'] ?>"
                                  data-codigo="<?= htmlspecialchars((string)$os['codigo_os'], ENT_QUOTES, 'UTF-8') ?>"
                                  data-version="v<?= (int)($os['version'] ?? 1) ?>"
                                  data-cliente="<?= htmlspecialchars((string)$os['cliente_nombre'], ENT_QUOTES, 'UTF-8') ?>"
                                  data-proyecto="<?= htmlspecialchars((string)($os['nombre_proyecto'] ?? 'Sin nombre de proyecto'), ENT_QUOTES, 'UTF-8') ?>"
                                  data-estado="<?= htmlspecialchars((string)$os['estado'], ENT_QUOTES, 'UTF-8') ?>"
                                  data-url-detalle="/Cycsa/publico/ordenes-servicio/detalle?id=<?= (int)$os['id'] ?>"
                                  data-url-pdf="/Cycsa/publico/ordenes-servicio/descargar-pdf?id=<?= (int)$os['id'] ?>"
                                  data-url-editar="<?= !$esFinalizadaOArchivo ? ('/Cycsa/publico/ordenes-servicio/editar?id_os=' . (int)$os['id']) : '' ?>"
                                  data-url-operaciones="/Cycsa/publico/operaciones/ver?id_os=<?= (int)$os['id'] ?>">
                            <div class="grid-info-os">
                                        
                                        <!-- COLUMNA IZQUIERDA: COMERCIAL Y LOGÍSTICA DE MUESTREO -->
                                        <div style="display: flex; flex-direction: column; gap: 20px;">
                                            
                                            <!-- TARJETA 1: DATOS COMERCIALES Y PROYECTO -->
                                            <div class="tarjeta-detalle-os">
                                                <div class="tarjeta-detalle-titulo">
                                                    <i class="fa-solid fa-building"></i> 1. Información Comercial
                                                </div>
                                                <div class="dato-fila">
                                                    <span class="dato-etiqueta">Cliente:</span>
                                                    <span class="dato-valor"><strong><?= htmlspecialchars($os['cliente_nombre']) ?></strong></span>
                                                </div>
                                                <div class="dato-fila">
                                                    <span class="dato-etiqueta">RUC/Cédula:</span>
                                                    <span class="dato-valor" style="font-family:monospace;"><?= htmlspecialchars($os['cliente_rfc'] ?: 'No registrado') ?></span>
                                                </div>
                                                <div class="dato-fila">
                                                    <span class="dato-etiqueta">Atención a:</span>
                                                    <span class="dato-valor"><?= htmlspecialchars($os['atencion_a'] ?: 'N/A') ?></span>
                                                </div>
                                                <div class="dato-fila">
                                                    <span class="dato-etiqueta">Proyecto:</span>
                                                    <span class="dato-valor"><?= htmlspecialchars($os['nombre_proyecto'] ?: 'N/A') ?></span>
                                                </div>
                                                <div class="dato-fila">
                                                    <span class="dato-etiqueta">Cotización:</span>
                                                    <span class="dato-valor"><a href="/Cycsa/publico/cotizaciones" style="color:var(--cycsa-azul); font-weight:700; text-decoration:none; font-family:monospace;"><?= htmlspecialchars($os['cotizacion_codigo'] ?? 'N/A') ?></a></span>
                                                </div>
                                                <div class="dato-fila">
                                                    <span class="dato-etiqueta">Forma Pago:</span>
                                                    <span class="dato-valor"><?= htmlspecialchars($os['forma_pago'] ?? 'Pago contra entrega') ?></span>
                                                </div>
                                                <div class="dato-fila" style="align-items:center;">
                                                    <span class="dato-etiqueta">Vigencia / Período:</span>
                                                    <span class="dato-valor" style="display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap;">
                                                        <?php if (!empty($vigOS['es_contrato_largo'])): ?>
                                                            <span style="font-weight:700; color:#3730a3; font-size:12.5px;">
                                                                <i class="fa-solid fa-repeat me-1"></i><?= htmlspecialchars($vigOS['etiqueta_corta'] ?? 'Contrato Largo') ?>
                                                                <?php if (isset($vigOS['dias_restantes']) && $vigOS['dias_restantes'] !== null): ?>
                                                                    <small style="font-weight:600; color:<?= $vigOS['dias_restantes'] < 0 ? '#dc2626' : ($vigOS['dias_restantes'] <= 15 ? '#d97706' : '#059669') ?>;">
                                                                        (<?= $vigOS['dias_restantes'] >= 0 ? 'Faltan ' . (int)$vigOS['dias_restantes'] . ' días' : 'Vencido hace ' . abs((int)$vigOS['dias_restantes']) . ' días' ?>)
                                                                    </small>
                                                                <?php endif; ?>
                                                            </span>
                                                        <?php else: ?>
                                                            <span style="color:#64748b;">Puntual (Sin período mensual asignado)</span>
                                                        <?php endif; ?>
                                                        <?php if (!$esFinalizadaOArchivo): ?>
                                                            <button type="button" onclick="abrirModalPeriodoContrato(<?= $os['id'] ?>)" class="btn-cycsa btn-cycsa-secondary" style="min-height:28px; padding:3px 9px; font-size:11.5px;">
                                                                <i class="fa-solid fa-sliders text-primary"></i> Período / Productos
                                                            </button>
                                                        <?php endif; ?>
                                                    </span>
                                                </div>
                                            </div>

                                            <!-- TARJETA 2: LOGÍSTICA DE MUESTREO EN CAMPO -->
                                            <div class="tarjeta-detalle-os">
                                                <div class="tarjeta-detalle-titulo" style="display:flex; justify-content:space-between; align-items:center;">
                                                    <span><i class="fa-solid fa-truck-pickup"></i> 2. Logística de Muestreo / Visita</span>
                                                    <?php if (!empty($os['id_pm'])): ?>
                                                        <a href="/Cycsa/publico/ordenes-servicio/imprimir-checklist?id=<?= $os['id'] ?>" target="_blank" class="btn-cycsa btn-cycsa-secondary" style="min-height:30px; padding:4px 10px; font-size:11.5px;" title="Ver Formato CYCSA-RT-FM-40 B">
                                                            <i class="fa-solid fa-print"></i> FM-40 B
                                                        </a>
                                                    <?php endif; ?>
                                                </div>
                                                <?php if (!empty($os['id_pm'])): ?>
                                                    <div class="dato-fila">
                                                        <span class="dato-etiqueta">Estado Visita:</span>
                                                        <span class="dato-valor">
                                                            <?php if ($os['estado_muestreo'] === 'Finalizado'): ?>
                                                                <strong style="color: #15803d; display: inline-flex; align-items: center; gap: 5px;">
                                                                    <i class="fa-solid fa-circle-check" style="color:#10b981;"></i> Finalizado (Retornó al Lab)
                                                                </strong>
                                                            <?php else: ?>
                                                                <strong style="color: #0369a1; display: inline-flex; align-items: center; gap: 5px;">
                                                                    <i class="fa-solid fa-truck-pickup"></i> <?= htmlspecialchars($os['estado_muestreo'] ?? 'En Campo') ?>
                                                                </strong>
                                                            <?php endif; ?>
                                                        </span>
                                                    </div>
                                                    <div class="dato-fila">
                                                        <span class="dato-etiqueta">Técnico Muestreador:</span>
                                                        <span class="dato-valor"><strong><?= htmlspecialchars($os['tecnico_nombre'] ?? 'No asignado') ?></strong></span>
                                                    </div>
                                                    <div class="dato-fila">
                                                        <span class="dato-etiqueta">Vehículo:</span>
                                                        <span class="dato-valor"><?= htmlspecialchars($os['vehiculo_info'] ?? 'No asignado') ?></span>
                                                    </div>
                                                    <div class="dato-fila">
                                                        <span class="dato-etiqueta">Salida a Campo:</span>
                                                        <span class="dato-valor"><?= !empty($os['fecha_ida']) ? date('d/m/Y H:i', strtotime($os['fecha_ida'])) : 'N/A' ?></span>
                                                    </div>
                                                    <div class="dato-fila">
                                                        <span class="dato-etiqueta">Retorno al Lab:</span>
                                                        <span class="dato-valor"><?= !empty($os['fecha_llegada']) ? date('d/m/Y H:i', strtotime($os['fecha_llegada'])) : 'N/A' ?></span>
                                                    </div>
                                                    <?php if (!empty($os['lugar_muestreo'])): ?>
                                                        <div class="dato-fila">
                                                            <span class="dato-etiqueta">Lugar Muestreo:</span>
                                                            <span class="dato-valor"><?= htmlspecialchars($os['lugar_muestreo']) ?></span>
                                                        </div>
                                                    <?php endif; ?>
                                                    <?php if (!empty($os['observaciones_campo'])): ?>
                                                        <div style="font-size: 12px; background: #f8fafc; padding: 8px 12px; border-radius: 6px; border: 1px solid #e2e8f0; margin-top: 8px; color: #475569;">
                                                            <strong>Notas de Campo:</strong> <?= htmlspecialchars($os['observaciones_campo']) ?>
                                                        </div>
                                                    <?php endif; ?>
                                                    <div style="margin-top: 12px; display:flex; gap:8px; flex-wrap:wrap;">
                                                        <button type="button" class="btn-cycsa btn-cycsa-secondary" style="min-height:34px; font-size:12px; padding:6px 14px;"
                                                                onclick="abrirModalFm40B(<?= $os['id'] ?>, '<?= htmlspecialchars(addslashes($os['codigo_os'])) ?>', 0)">
                                                            <i class="fa-solid fa-pen-to-square"></i> Gestionar / Cerrar 40 B
                                                        </button>
                                                        <a href="/Cycsa/publico/ordenes-servicio/imprimir-checklist?id=<?= $os['id'] ?>" target="_blank" class="btn-cycsa btn-cycsa-primary" style="min-height:34px; font-size:12px; padding:6px 12px;">
                                                            <i class="fa-solid fa-print"></i> Imprimir FM-40 B
                                                        </a>
                                                    </div>
                                                <?php elseif ($tieneMuestrasMC || (($os['requiere_muestreo'] === 1 || $os['requiere_muestreo'] === '1') && $tieneHojasOS)): ?>
                                                    <div style="background: #eff6ff; border: 1px solid #bfdbfe; padding: 14px; border-radius: 8px; color: #1e40af; font-size: 13px;">
                                                        <i class="fa-solid fa-truck-pickup me-1"></i> <strong>Muestreo en Obra (Prefijo MC):</strong> Muestras recolectadas en campo y registradas en Hoja CYCSA-RT-FM-13.
                                                        <?php if (!empty($os['nombre_persona_toma_muestra'])): ?>
                                                            <div style="margin-top: 6px; font-size: 12px; color: #1e3a8a;">
                                                                <strong>Muestreador:</strong> <?= htmlspecialchars($os['nombre_persona_toma_muestra']) ?>
                                                            </div>
                                                        <?php endif; ?>
                                                        <div style="margin-top: 10px; display:flex; gap:8px; flex-wrap:wrap;">
                                                            <button type="button" class="btn-cycsa btn-cycsa-primary" style="min-height:32px; padding: 4px 12px; font-size: 12px;"
                                                                    onclick="abrirModalFm40B(<?= $os['id'] ?>, '<?= htmlspecialchars(addslashes($os['codigo_os'])) ?>', 0)">
                                                                <i class="fa-solid fa-truck-pickup"></i> Crear / Cerrar Doc. FM-40 B aquí
                                                            </button>
                                                        </div>
                                                    </div>
                                                <?php elseif ($os['requiere_muestreo'] === 1 || $os['requiere_muestreo'] === '1'): ?>
                                                    <div style="background: #eff6ff; border: 1px solid #bfdbfe; padding: 14px; border-radius: 8px; color: #1e40af; font-size: 13px;">
                                                        <i class="fa-solid fa-calendar-plus me-1"></i> <strong>Requiere salida a campo:</strong> Puede generar el documento FM-40 B aquí mismo y asociarlo a su RT-FM-13.
                                                        <div style="margin-top: 10px;">
                                                            <button type="button" class="btn-cycsa btn-cycsa-primary" style="min-height:36px; padding: 6px 14px; font-size: 12.5px;"
                                                                    onclick="abrirModalFm40B(<?= $os['id'] ?>, '<?= htmlspecialchars(addslashes($os['codigo_os'])) ?>', 0)">
                                                                <i class="fa-solid fa-truck-pickup"></i> Crear Documento FM-40 B
                                                            </button>
                                                        </div>
                                                    </div>
                                                <?php elseif ($tieneMuestrasMS || $os['requiere_muestreo'] === 0 || $os['requiere_muestreo'] === '0'): ?>
                                                    <div style="background: #f0fdf4; border: 1px solid #bbf7d0; padding: 14px; border-radius: 8px; color: #166534; font-size: 13px;">
                                                        <i class="fa-solid fa-flask me-1"></i> <strong>Ingreso Directo (Prefijo MS):</strong> Los especímenes son entregados por el cliente en ventanilla del laboratorio central.
                                                        <div style="margin-top: 8px;">
                                                            <button type="button" class="btn-cycsa btn-cycsa-secondary" style="min-height:30px; padding: 4px 10px; font-size: 11.5px;"
                                                                    onclick="abrirModalFm40B(<?= $os['id'] ?>, '<?= htmlspecialchars(addslashes($os['codigo_os'])) ?>', 0)">
                                                                <i class="fa-solid fa-truck-pickup"></i> Crear Doc. FM-40 B (Opcional)
                                                            </button>
                                                        </div>
                                                    </div>
                                                <?php else: ?>
                                                    <div style="background: #fffbeb; border: 1px solid #fef3c7; padding: 14px; border-radius: 8px; color: #92400e; font-size: 13px;">
                                                        <i class="fa-solid fa-circle-question me-1"></i> <strong>Modalidad Abierta:</strong> Elija MS o MC directamente dentro de cada Hoja RT-FM-13 o cree un documento FM-40 B.
                                                        <div style="margin-top: 8px;">
                                                            <button type="button" class="btn-cycsa btn-cycsa-secondary" style="min-height:30px; padding: 4px 10px; font-size: 11.5px;"
                                                                    onclick="abrirModalFm40B(<?= $os['id'] ?>, '<?= htmlspecialchars(addslashes($os['codigo_os'])) ?>', 0)">
                                                                <i class="fa-solid fa-truck-pickup"></i> Crear Doc. FM-40 B
                                                            </button>
                                                        </div>
                                                    </div>
                                                <?php endif; ?>
                                            </div>

                                        </div>

                                        <!-- COLUMNA DERECHA: HOJAS RT-FM-13 Y MATRIZ TÉCNICA LIMS -->
                                        <div style="display: flex; flex-direction: column; gap: 20px;">
                                            
                                            <!-- TARJETA 3: HOJA TÉCNICA CYCSA-RT-FM-13 -->
                                            <div class="tarjeta-detalle-os">
                                                <div class="tarjeta-detalle-titulo" style="display:flex; justify-content:space-between; align-items:center;">
                                                    <span><i class="fa-solid fa-file-signature"></i> 3. Hojas de Servicio (RT-FM-13)</span>
                                                    <div style="display:flex; align-items:center; gap:8px;">
                                                        <?php if (!empty($os['tipo_contrato']) && in_array($os['tipo_contrato'], ['Marco', 'Contrato Activo', 'Abierto'])): ?>
                                                            <span style="font-size:10.5px; background:#fef3c7; color:#92400e; padding:3px 8px; border-radius:6px; text-transform:uppercase; font-weight:700;">
                                                                <i class="fa-solid fa-calendar-days"></i> Contrato Activo
                                                            </span>
                                                        <?php endif; ?>
                                                        <?php if (($esOSAprobada || $esFinalizadaOArchivo) && $cantHojas > 0): ?>
                                                            <?php if (!$esFinalizadaOArchivo): ?>
                                                                <button type="button" class="btn-cycsa btn-cycsa-success" style="min-height:30px; padding:4px 10px; font-size:11.5px; font-weight:700;"
                                                                        onclick="abrirModalHojaSolicitud(<?= $os['id'] ?>, '<?= htmlspecialchars(addslashes($os['codigo_os'])) ?>', 0, true)">
                                                                    <i class="fa-solid fa-plus"></i> Nueva Hoja
                                                                </button>
                                                            <?php endif; ?>
                                                            <a href="/Cycsa/publico/hojas-servicio/descargar?id_os=<?= $os['id'] ?>" target="_blank" class="btn-cycsa btn-cycsa-secondary" style="min-height:30px; padding:4px 10px; font-size:11.5px;" title="Descargar PDF Oficial">
                                                                <i class="fa-solid fa-file-pdf text-danger"></i> PDF
                                                            </a>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>

                                                <!-- ESTADOS DE REVISIÓN Y OBSERVACIÓN SUPERVISORIA -->
                                                <?php if ($os['estado'] === 'Estado 2: Observada'): ?>
                                                    <div style="background:#fef2f2; border:1px solid #fecaca; border-radius:8px; padding:12px; margin-bottom:12px; display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap;">
                                                        <div style="color:#991b1b; font-size:12.5px; font-weight:600;">
                                                            <i class="fa-solid fa-triangle-exclamation text-danger me-1"></i> Hoja Observada por Supervisión
                                                        </div>
                                                        <div style="display:flex; gap:6px;">
                                                            <button type="button" class="btn-cycsa btn-cycsa-warning" style="min-height:32px; padding:4px 10px; font-size:12px;"
                                                                    data-id-os="<?= $os['id'] ?>"
                                                                    data-codigo-os="<?= htmlspecialchars($os['codigo_os']) ?>"
                                                                    data-estado-muestreo="<?= $estadoMuestreo ?>"
                                                                    data-tecnico="<?= htmlspecialchars($os['tecnico_nombre'] ?? '') ?>"
                                                                    data-fecha-ida="<?= !empty($os['fecha_ida']) ? date('d/m/Y H:i', strtotime($os['fecha_ida'])) : '' ?>"
                                                                    data-fecha-llegada="<?= !empty($os['fecha_llegada']) ? date('d/m/Y H:i', strtotime($os['fecha_llegada'])) : '' ?>"
                                                                    onclick="iniciarRegistroHojaRTFM13(this)">
                                                                <i class="fa-solid fa-pen"></i> Corregir
                                                            </button>
                                                            <form method="POST" action="/Cycsa/publico/hojas-servicio/enviar-revision" style="margin: 0;">
                                                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                                                <input type="hidden" name="id_os" value="<?= $os['id'] ?>">
                                                                <button type="submit" class="btn-cycsa btn-cycsa-primary" style="background:#4f46e5; border-color:#4f46e5; min-height:32px; padding:4px 10px; font-size:12px;">
                                                                    <i class="fa-solid fa-paper-plane"></i> Reenviar a Revisión
                                                                </button>
                                                            </form>
                                                        </div>
                                                    </div>
                                                <?php elseif ($os['estado'] === 'Estado 2: Revision'): ?>
                                                    <div style="background:#eff6ff; border:1px solid #bfdbfe; border-radius:8px; padding:12px; margin-bottom:12px; display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap;">
                                                        <div style="color:#1e40af; font-size:12.5px; font-weight:600;">
                                                            <i class="fa-solid fa-clock me-1"></i> En Revisión por Supervisión
                                                        </div>
                                                        <?php if (in_array($_SESSION['usuario_rol'] ?? 0, [1, 3])): ?>
                                                            <button type="button" class="btn-cycsa btn-cycsa-primary" style="background:#059669; border-color:#059669; min-height:32px; padding:4px 12px; font-size:12px;" onclick="abrirModalRevision(<?= $os['id'] ?>, '<?= $os['codigo_os'] ?>')">
                                                                <i class="fa-solid fa-check-double"></i> Decisión Supervisor
                                                            </button>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>

                                                <?php 
                                                $listaHojas = $os['hojas_servicio'] ?? [];
                                                if (empty($listaHojas) && $tieneHoja) {
                                                    $listaHojas = [[
                                                        'id' => $os['id_hoja'],
                                                        'numero_registro' => '01',
                                                        'codigo_documento' => $os['hoja_codigo'] ?? 'CYCSA-RT-FM-13',
                                                        'nombre_persona_toma_muestra' => $os['nombre_persona_toma_muestra'] ?? 'Cliente',
                                                        'fecha_hora_toma_muestra' => $os['fecha_hora_toma_muestra'] ?? '',
                                                        'total_muestras' => !empty($os['muestras_json']) ? count(json_decode($os['muestras_json'], true) ?: []) : 1
                                                    ]];
                                                }
                                                ?>
                                                <?php if (!$esOSAprobada && !$esFinalizadaOArchivo): ?>
                                                    <div style="background: #fffbeb; border: 1px solid #fde68a; padding: 18px; border-radius: 8px; text-align: center; color: #92400e; font-size: 13px;">
                                                        <i class="fa-solid fa-lock" style="font-size: 26px; margin-bottom: 8px; color: #d97706; display: block;"></i>
                                                        <strong>Aprobación de O/S Requerida</strong><br>
                                                        Esta orden de servicio aún no ha sido aprobada. Debe aprobarse formalmente antes de registrar especímenes RT-FM-13.
                                                        <?php if (in_array($_SESSION['usuario_rol'] ?? 0, [1, 3])): ?>
                                                            <div style="margin-top:12px;">
                                                                <button type="button" class="btn-cycsa btn-cycsa-primary" style="background:#059669; border-color:#059669; font-size:12.5px; padding:6px 16px;"
                                                                        data-ensayos="<?= $ensayosAprobarJson ?>"
                                                                        onclick="abrirModalAprobarOS(<?= $os['id'] ?>, '<?= htmlspecialchars($os['codigo_os']) ?>', '<?= htmlspecialchars(addslashes($os['cliente_nombre'])) ?>', '<?= htmlspecialchars(addslashes($os['nombre_proyecto'] ?? '')) ?>', this)">
                                                                    <i class="fa-solid fa-check-double"></i> Aprobar Orden de Servicio Ahora
                                                                </button>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php elseif (!empty($listaHojas)): ?>
                                                    <div style="display:flex; flex-direction:column; gap:8px; max-height:240px; overflow-y:auto; padding-right:4px;">
                                                        <?php foreach ($listaHojas as $idxH => $hItem): ?>
                                                            <?php
                                                            $reqDatosRecH = array_key_exists('requiere_datos_recepcion', $hItem) ? (bool)$hItem['requiere_datos_recepcion'] : true;
                                                            $totMuestrasH = (int)($hItem['total_muestras'] ?? 0);
                                                            $recCompletasH = (int)($hItem['recepcion_muestras_completas'] ?? 0);
                                                            $recAlDiaH = ($totMuestrasH > 0 && $recCompletasH >= $totMuestrasH);
                                                            $estRevRecH = strtolower(trim((string)($hItem['estado_revision_recepcion'] ?? (!empty($hItem['recepcion_completa']) ? 'aprobada' : 'borrador'))));
                                                            $esDevueltaRecH = ($estRevRecH === 'devuelta');
                                                            $motDevRecH = trim((string)($hItem['motivo_devolucion_recepcion'] ?? ''));
                                                            ?>
                                                            <div style="background:<?= $esDevueltaRecH ? '#fef2f2' : '#f8fafc' ?>; border:1px solid <?= $esDevueltaRecH ? '#fca5a5' : '#e2e8f0' ?>; border-radius:8px; padding:10px 14px; display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;">
                                                                <div>
                                                                    <div style="font-size:13px; font-weight:700; color:var(--cycsa-azul); display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                                                                        <i class="fa-solid fa-file-invoice"></i> <?= htmlspecialchars($hItem['codigo_documento'] ?? 'CYCSA-RT-FM-13') ?> 
                                                                        <span style="font-family:monospace; color:#0f172a; background:#e2e8f0; padding:2px 7px; border-radius:4px; font-size:12px;">Reg: <?= htmlspecialchars($hItem['numero_registro'] ?? ('#' . $hItem['id'])) ?></span>
                                                                        <?php if (!empty($hItem['descripcion_ensayo'])): ?>
                                                                            <span class="badge" style="background:#e0f2fe; color:#0369a1; border:1px solid #bae6fd; font-size:11px; font-weight:600;">
                                                                                <i class="fa-solid fa-flask"></i> <?= htmlspecialchars($hItem['descripcion_ensayo']) ?>
                                                                            </span>
                                                                        <?php endif; ?>
                                                                        <?php if ($esDevueltaRecH): ?>
                                                                            <span class="badge" style="background:#fee2e2; color:#991b1b; border:1px solid #fca5a5; font-size:10.5px; font-weight:700;">
                                                                                <i class="fa-solid fa-rotate-left"></i> Devuelta por Operaciones
                                                                            </span>
                                                                        <?php elseif ($estRevRecH === 'en_revision'): ?>
                                                                            <span class="badge" style="background:#e0e7ff; color:#3730a3; border:1px solid #a5b4fc; font-size:10.5px; font-weight:700;">
                                                                                <i class="fa-solid fa-hourglass-half"></i> En revisión
                                                                            </span>
                                                                        <?php elseif ($estRevRecH === 'aprobada'): ?>
                                                                            <span class="badge" style="background:#dcfce7; color:#166534; border:1px solid #bbf7d0; font-size:10.5px; font-weight:700;">
                                                                                <i class="fa-solid fa-shield-check"></i> Recepción aprobada
                                                                            </span>
                                                                        <?php endif; ?>
                                                                        <?php if ($reqDatosRecH && $totMuestrasH > 0): ?>
                                                                            <span class="badge" style="background:<?= $recAlDiaH ? '#dcfce7' : '#ffedd5' ?>; color:<?= $recAlDiaH ? '#166534' : '#9a3412' ?>; border:1px solid <?= $recAlDiaH ? '#bbf7d0' : '#fed7aa' ?>; font-size:10.5px; font-weight:700;" title="Estado de casillas de Recepción para esta RT-FM-13">
                                                                                <i class="fa-solid <?= $recAlDiaH ? 'fa-circle-check' : 'fa-clipboard-list' ?>"></i> Recepción: <?= $recCompletasH ?>/<?= $totMuestrasH ?>
                                                                            </span>
                                                                        <?php endif; ?>
                                                                        <?php
                                                                        $fm40bH = $hItem['fm40b'] ?? null;
                                                                        $fm40bEstH = $fm40bH['estado_muestreo'] ?? '';
                                                                        ?>
                                                                        <?php if ($fm40bH): ?>
                                                                            <span class="badge" style="background:<?= $fm40bEstH === 'Finalizado' ? '#dcfce7' : '#dbeafe' ?>; color:<?= $fm40bEstH === 'Finalizado' ? '#166534' : '#1e40af' ?>; border:1px solid <?= $fm40bEstH === 'Finalizado' ? '#86efac' : '#93c5fd' ?>; font-size:10.5px; font-weight:700;" title="Estado de documento CYCSA-RT-FM-40 B asociado">
                                                                                <i class="fa-solid fa-truck-pickup"></i> 40 B: <?= htmlspecialchars($fm40bEstH ?: 'Activo') ?>
                                                                            </span>
                                                                        <?php endif; ?>
                                                                    </div>
                                                                    <?php if ($esDevueltaRecH): ?>
                                                                        <div style="font-size:12px; color:#991b1b; background:#ffffff; border:1px solid #fecaca; border-radius:6px; padding:5px 9px; margin-top:5px;">
                                                                            <strong>Motivo de devolución:</strong> <?= htmlspecialchars($motDevRecH !== '' ? $motDevRecH : 'Revise los datos de recepción y reenvíe a revisión.', ENT_QUOTES, 'UTF-8') ?>
                                                                        </div>
                                                                    <?php endif; ?>
                                                                    <div style="font-size:11.5px; color:#64748b; margin-top:3px;">
                                                                        <i class="fa-solid fa-vials"></i> <?= $totMuestrasH ?> espécimen(es) • 
                                                                        <i class="fa-regular fa-clock"></i> <?= !empty($hItem['fecha_hora_toma_muestra']) ? date('d/m/Y H:i', strtotime($hItem['fecha_hora_toma_muestra'])) : (!empty($hItem['fecha_creacion']) ? date('d/m/Y H:i', strtotime($hItem['fecha_creacion'])) : 'N/A') ?>
                                                                    </div>
                                                                </div>
                                                                <div style="display:flex; gap:6px; align-items:center; flex-wrap:wrap;">
                                                                    <?php if ($reqDatosRecH): ?>
                                                                        <button type="button" class="btn-cycsa <?= $esDevueltaRecH ? 'btn-cycsa-danger' : ($recAlDiaH ? 'btn-cycsa-secondary' : 'btn-cycsa-primary') ?>" style="min-height:32px; padding:4px 10px; font-size:12px;"
                                                                                onclick="abrirModalDatosRecepcion(<?= $os['id'] ?>, '<?= htmlspecialchars(addslashes($os['codigo_os'])) ?>', <?= $hItem['id'] ?>)"
                                                                                title="<?= $esDevueltaRecH ? 'Corregir los datos de Recepción devueltos por Operaciones' : 'Llenar / revisar casillas de Recepción de esta RT-FM-13' ?>">
                                                                            <i class="fa-solid <?= $esDevueltaRecH ? 'fa-rotate-left' : 'fa-table-list' ?>"></i> <?= $esDevueltaRecH ? 'Corregir Recepción' : 'Datos Recepción' ?>
                                                                        </button>
                                                                    <?php endif; ?>
                                                                    <?php if (!$esFinalizadaOArchivo): ?>
                                                                        <button type="button" class="btn-cycsa btn-cycsa-secondary" style="min-height:32px; padding:4px 10px; font-size:12px;"
                                                                                onclick="abrirModalFm40B(<?= $os['id'] ?>, '<?= htmlspecialchars(addslashes($os['codigo_os'])) ?>', <?= $hItem['id'] ?>)"
                                                                                title="<?= $fm40bH ? 'Editar o cerrar documento CYCSA-RT-FM-40 B asociado' : 'Crear documento CYCSA-RT-FM-40 B para esta RT-FM-13' ?>">
                                                                            <i class="fa-solid fa-truck-pickup"></i> <?= $fm40bH ? '40 B' : '+ 40 B' ?>
                                                                        </button>
                                                                    <?php endif; ?>
                                                                    <?php if ($fm40bH): ?>
                                                                        <a href="/Cycsa/publico/ordenes-servicio/imprimir-checklist?id=<?= $os['id'] ?>&id_hoja=<?= $hItem['id'] ?>" target="_blank" class="btn-cycsa btn-cycsa-secondary" style="min-height:32px; padding:4px 10px; font-size:12px;" title="Imprimir CYCSA-RT-FM-40 B">
                                                                            <i class="fa-solid fa-print"></i>
                                                                        </a>
                                                                    <?php endif; ?>
                                                                    <button type="button" class="btn-cycsa btn-cycsa-secondary" style="min-height:32px; padding:4px 10px; font-size:12px;"
                                                                            onclick="abrirModalHojaSolicitud(<?= $os['id'] ?>, '<?= htmlspecialchars($os['codigo_os']) ?>', <?= $hItem['id'] ?>, false)"
                                                                            title="Editar Hoja RT-FM-13">
                                                                        <i class="fa-solid fa-pen"></i>
                                                                    </button>
                                                                    <a href="/Cycsa/publico/hojas-servicio/descargar?id_os=<?= $os['id'] ?>&id_hoja=<?= $hItem['id'] ?>" target="_blank" class="btn-cycsa btn-cycsa-secondary" style="min-height:32px; padding:4px 10px; font-size:12px;" title="Descargar PDF Oficial RT-FM-13">
                                                                        <i class="fa-solid fa-file-pdf text-danger"></i> PDF
                                                                    </a>
                                                                    <a href="/Cycsa/publico/laboratorio/imprimir-solicitud?id_hoja=<?= (int)$hItem['id'] ?>" target="_blank" class="btn-cycsa btn-cycsa-secondary" style="min-height:32px; padding:4px 10px; font-size:12px;" title="Ver / Imprimir Hoja RT-FM-60 (Solicitud de Ensayo a Laboratorio)">
                                                                        <i class="fa-solid fa-flask"></i> Hoja RT-FM-60
                                                                    </a>
                                                                </div>
                                                            </div>
                                                        <?php endforeach; ?>
                                                    </div>
                                                <?php elseif ($esFinalizadaOArchivo): ?>
                                                    <div style="background: #f8fafc; border: 1.5px dashed #cbd5e1; padding: 20px; border-radius: 8px; text-align: center; color: #64748b; font-size: 13px;">
                                                        <i class="fa-solid fa-box-archive" style="font-size: 28px; margin-bottom: 8px; color: #94a3b8; display: block;"></i>
                                                        Esta orden de servicio se encuentra finalizada o archivada y no tiene Hojas RT-FM-13 registradas.
                                                    </div>
                                                <?php else: ?>
                                                    <div style="background: #f8fafc; border: 1.5px dashed #cbd5e1; padding: 20px; border-radius: 8px; text-align: center; color: #64748b; font-size: 13px;">
                                                        <i class="fa-solid fa-file-circle-question" style="font-size: 28px; margin-bottom: 8px; color: #94a3b8; display: block;"></i>
                                                        Aún no se ha registrado la primera Hoja de Servicio técnica para esta orden.
                                                        <div style="margin-top:12px;">
                                                            <button type="button" class="btn-cycsa btn-cycsa-success" style="min-height:36px; padding:6px 16px; font-size:12.5px; font-weight:700;"
                                                                    onclick="abrirModalHojaSolicitud(<?= $os['id'] ?>, '<?= htmlspecialchars(addslashes($os['codigo_os'])) ?>', 0, true)">
                                                                <i class="fa-solid fa-file-signature"></i> Registrar Primera Hoja RT-FM-13
                                                            </button>
                                                        </div>
                                                    </div>
                                                <?php endif; ?>
                                            </div>

                                            <!-- TARJETA 4: ENSAYOS E INFORMES PARA CLIENTE (DESACTIVADA EN VISTA DE O/S POR REGLA OPERATIVA) -->
                                            <?php $mostrarTarjetaInformesEnOS = false; ?>
                                            <?php if ($mostrarTarjetaInformesEnOS): ?>
                                            <div class="tarjeta-detalle-os">
                                                <div class="tarjeta-detalle-titulo" style="display:flex; justify-content:space-between; align-items:center;">
                                                    <span><i class="fa-solid fa-file-contract"></i> 4. Ensayos e Informes para Cliente</span>
                                                    <?php if (function_exists('tienePermiso') && tienePermiso('operaciones', 'ver') && !(function_exists('esTecnicoCiegoISO17025') && esTecnicoCiegoISO17025())): ?>
                                                    <a href="/Cycsa/publico/operaciones/ver?id_os=<?= (int)$os['id'] ?>" class="btn-cycsa btn-cycsa-secondary" style="min-height:30px; padding:4px 10px; font-size:11.5px;" title="Ver orden en Operaciones">
                                                        <i class="fa-solid fa-arrow-up-right-from-square"></i> Operaciones
                                                    </a>
                                                    <?php endif; ?>
                                                </div>
                                                <?php 
                                                $itemsEnsayos = $os['items'] ?? [];
                                                $osCliNombre = (string)($os['cliente_informe_nombre'] ?? ($os['cliente_nombre'] ?? 'Cliente'));
                                                $osCliEmail = (string)($os['cliente_email'] ?? '');
                                                $esSupOS = function_exists('esSupervisorOperacionesCYCSA') ? esSupervisorOperacionesCYCSA() : in_array((int)($_SESSION['usuario_rol'] ?? 0), [1, 2, 3], true);
                                                $esTecCiegoOS = function_exists('esTecnicoCiegoISO17025') && esTecnicoCiegoISO17025();
                                                ?>
                                                <?php if (!empty($itemsEnsayos)): ?>
                                                    <div style="display:flex; flex-direction:column; gap:10px; max-height:300px; overflow-y:auto; padding-right:4px;">
                                                        <?php foreach ($itemsEnsayos as $it): ?>
                                                            <?php 
                                                            $idDetOS = (int)($it['id'] ?? 0);
                                                            $tieneMatriz = !empty($it['resultados_json']);
                                                            $revInfo = ($tieneMatriz && function_exists('obtenerEstadoRevisionMatriz')) ? obtenerEstadoRevisionMatriz($it['resultados_json']) : null;
                                                            $estadoRevOS = (string)($revInfo['estado'] ?? '');
                                                            $estaAprobadaOS = ($estadoRevOS === 'aprobada');
                                                            $codInf = ($tieneMatriz && function_exists('generarCodigoInformeEnsayo')) ? generarCodigoInformeEnsayo($it['resultados_json'], $os['fecha_muestreo'] ?? null, $it['descripcion_ensayo']) : null;
                                                            ?>
                                                            <div style="background:#f8fafc; border:1px solid <?= $estaAprobadaOS ? '#bbf7d0' : '#e2e8f0' ?>; border-radius:8px; padding:10px 14px; display:flex; flex-direction:column; gap:8px;">
                                                                <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:8px;">
                                                                    <div style="font-size:13px; font-weight:700; color:#0f172a;">
                                                                        <i class="fa-solid fa-vial-virus" style="color:var(--cycsa-azul);"></i> <?= htmlspecialchars($it['descripcion_ensayo']) ?>
                                                                    </div>
                                                                    <?php if ($tieneMatriz && $revInfo): ?>
                                                                        <span style="font-size:11px; font-weight:700; padding:2px 8px; border-radius:6px; background:<?= $revInfo['badge_bg'] ?>; color:<?= $revInfo['badge_color'] ?>; border:1px solid <?= $revInfo['badge_border'] ?>; white-space:nowrap;">
                                                                            <?= htmlspecialchars($revInfo['estado_label']) ?>
                                                                        </span>
                                                                    <?php elseif ($tieneMatriz): ?>
                                                                        <span style="font-size:11px; font-weight:700; padding:2px 8px; border-radius:6px; background:#dcfce7; color:#15803d; border:1px solid #86efac;">
                                                                            Registrada
                                                                        </span>
                                                                    <?php elseif ($cantHojas === 0): ?>
                                                                        <span style="font-size:11px; font-weight:700; padding:2px 8px; border-radius:6px; background:#fef2f2; color:#991b1b; border:1px solid #fecaca;">
                                                                            <i class="fa-solid fa-lock"></i> Requiere RT-FM-13
                                                                        </span>
                                                                    <?php else: ?>
                                                                        <span style="font-size:11px; font-weight:600; padding:2px 8px; border-radius:6px; background:#f1f5f9; color:#64748b; border:1px solid #cbd5e1;">
                                                                            En Laboratorio
                                                                        </span>
                                                                    <?php endif; ?>
                                                                </div>

                                                                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
                                                                    <?php if ($tieneMatriz && !empty($codInf)): ?>
                                                                        <div style="font-size:11.5px; font-family:monospace; color:#0369a1; background:#e0f2fe; padding:2px 8px; border-radius:4px; border:1px solid #bae6fd;">
                                                                            <i class="fa-solid fa-barcode"></i> <?= htmlspecialchars($codInf) ?>
                                                                        </div>
                                                                    <?php else: ?>
                                                                        <span style="font-size:11.5px; color:#64748b;">Sin código de informe aún</span>
                                                                    <?php endif; ?>

                                                                    <?php if (!$esTecCiegoOS && $idDetOS > 0 && $estaAprobadaOS): ?>
                                                                        <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                                                                            <a href="/Cycsa/publico/operaciones/imprimir-matriz?id_detalle=<?= $idDetOS ?>" target="_blank"
                                                                               class="btn-cycsa btn-cycsa-secondary" style="min-height:28px; padding:3px 9px; font-size:11.5px; font-weight:600;" title="Ver e imprimir hoja oficial RT-FM-22">
                                                                                <i class="fa-solid fa-print"></i> Ver / Imprimir
                                                                            </a>
                                                                            <a href="/Cycsa/publico/operaciones/descargar-matriz-pdf?id_detalle=<?= $idDetOS ?>" target="_blank"
                                                                               class="btn-cycsa btn-cycsa-secondary" style="min-height:28px; padding:3px 9px; font-size:11.5px; font-weight:600;" title="Descargar PDF oficial">
                                                                                <i class="fa-solid fa-file-pdf text-danger"></i> PDF
                                                                            </a>
                                                                            <button type="button"
                                                                                    onclick="abrirModalEnviarInformeOS(<?= $idDetOS ?>, '<?= htmlspecialchars(addslashes((string)$it['descripcion_ensayo']), ENT_QUOTES, 'UTF-8') ?>', '<?= htmlspecialchars(addslashes($osCliNombre), ENT_QUOTES, 'UTF-8') ?>', '<?= htmlspecialchars(addslashes($osCliEmail), ENT_QUOTES, 'UTF-8') ?>', '<?= htmlspecialchars(addslashes((string)$os['codigo_os']), ENT_QUOTES, 'UTF-8') ?>')"
                                                                                    class="btn-cycsa btn-cycsa-primary" style="min-height:28px; padding:3px 10px; font-size:11.5px; font-weight:600;" title="Enviar informe PDF al correo del cliente">
                                                                                <i class="fa-solid fa-paper-plane"></i> Enviar al Cliente
                                                                            </button>
                                                                        </div>
                                                                    <?php elseif (!$esTecCiegoOS && $idDetOS > 0 && $tieneMatriz && $esSupOS): ?>
                                                                        <a href="/Cycsa/publico/operaciones/imprimir-matriz?id_detalle=<?= $idDetOS ?>" target="_blank"
                                                                           class="btn-cycsa btn-cycsa-secondary" style="min-height:28px; padding:3px 9px; font-size:11.5px;" title="Vista previa (pendiente de aprobación)">
                                                                            <i class="fa-solid fa-eye"></i> Vista previa
                                                                        </a>
                                                                    <?php elseif (!$esTecCiegoOS && $tieneMatriz): ?>
                                                                        <span style="font-size:11px; color:#64748b; font-style:italic;">Disponible al aprobar Supervisión</span>
                                                                    <?php endif; ?>
                                                                </div>
                                                            </div>
                                                        <?php endforeach; ?>
                                                    </div>
                                                <?php else: ?>
                                                    <div style="text-align: center; color: #94a3b8; padding: 25px; font-size: 13px;">
                                                        <i class="fa-solid fa-vials" style="font-size: 24px; margin-bottom: 6px; display: block; opacity: 0.5;"></i>
                                                        No hay ensayos registrados para esta cotización/orden.
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                            <?php endif; ?>

                                        </div>

                            </div>
                        </template>
                        <?php $osPanelTemplates[] = ob_get_clean(); ?>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="5" class="text-center py-5">
                            <span class="cy-meta">
                                <?= ($tabActiva === 'historico')
                                    ? 'No hay órdenes de servicio finalizadas o archivadas con los filtros actuales.'
                                    : (($tabActiva === 'muestreo')
                                        ? 'No hay órdenes de servicio pendientes de muestreo.'
                                        : 'No hay órdenes de servicio registradas con los filtros actuales.') ?>
                            </span>
                            <?php if ($tabActiva !== 'todas'): ?>
                                <div class="mt-2">
                                    <a href="/Cycsa/publico/ordenes-servicio?tab=todas" class="cy-action-link">Ver todas las órdenes</a>
                                </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    </div><!-- /oculto en modo vista única O/S -->

    <!-- PLANTILLAS DE PANELES POR O/S (SE CARGAN EN PANTALLA COMPLETA AL ABRIR LA O/S) -->
    <?php foreach ($osPanelTemplates as $tplHtml): ?>
        <?= $tplHtml ?>
    <?php endforeach; ?>

    <?php if ($modoVistaUnicaOS): ?>
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:12px;">
        <a href="/Cycsa/publico/ordenes-servicio" class="btn-cycsa btn-cycsa-secondary" style="display:inline-flex; align-items:center; gap:7px; text-decoration:none;">
            <i class="fa-solid fa-arrow-left"></i> Volver a Órdenes de Servicio
        </a>
        <span class="cy-meta" style="font-size:12.5px;">Gestión integral de la Orden de Servicio · Vista a pantalla completa</span>
    </div>
    <?php if (!empty($hojasDevueltasGlobalOS)): ?>
    <div id="alerta-recepcion-devuelta-vista-unica" class="mb-3" style="background:#fef2f2; border:1.5px solid #fca5a5; border-left:5px solid #dc2626; border-radius:10px; padding:12px 16px;">
        <div style="font-size:13.5px; font-weight:700; color:#991b1b; margin-bottom:8px;">
            <i class="fa-solid fa-rotate-left me-1"></i> Recepción devuelta por Operaciones para corrección (<?= count($hojasDevueltasGlobalOS) ?>)
        </div>
        <div style="display:flex; flex-direction:column; gap:7px;">
            <?php foreach ($hojasDevueltasGlobalOS as $hdAlertUnica): ?>
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; background:#ffffff; border:1px solid #fecaca; border-radius:8px; padding:9px 12px; font-size:12.5px;">
                <div>
                    <span class="cy-pill cy-pill-danger me-1">Devuelta</span>
                    <strong>Hoja Reg: <?= htmlspecialchars($hdAlertUnica['numero_registro'], ENT_QUOTES, 'UTF-8') ?></strong>
                    <div style="color:#991b1b; margin-top:3px;">
                        <strong>Observación:</strong> <?= htmlspecialchars($hdAlertUnica['motivo'] !== '' ? $hdAlertUnica['motivo'] : 'Corregir datos de recepción y reenviar a revisión.', ENT_QUOTES, 'UTF-8') ?>
                    </div>
                </div>
                <button type="button"
                        class="btn-cycsa btn-cycsa-danger"
                        style="font-size:12px; padding:6px 13px; white-space:nowrap;"
                        onclick="abrirModalDatosRecepcion(<?= (int)$hdAlertUnica['id_os'] ?>, '<?= htmlspecialchars(addslashes($hdAlertUnica['codigo_os']), ENT_QUOTES, 'UTF-8') ?>', <?= (int)$hdAlertUnica['id_hoja'] ?>)">
                    <i class="fa-solid fa-pen-to-square"></i> Corregir Recepción
                </button>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
    <?php endif; ?>

    <!-- VENTANA / PANTALLA COMPLETA DE DETALLES Y OPCIONES DE LA ORDEN DE SERVICIO -->
    <div id="modalOpcionesOS" class="cy-os-modal-backdrop<?= $modoVistaUnicaOS ? ' cy-os-page-mode is-open' : '' ?>" role="<?= $modoVistaUnicaOS ? 'region' : 'dialog' ?>" <?= $modoVistaUnicaOS ? '' : 'aria-modal="true" onclick="if (event.target === this) cerrarModalOpcionesOS()"' ?> aria-labelledby="modalOpcionesOSTitulo">
        <div class="cy-os-modal-dialog">
            <div class="cy-os-modal-head">
                <div>
                    <div class="cy-os-modal-title-row">
                        <h2 class="cy-os-modal-title" id="modalOpcionesOSTitulo">Orden de Servicio</h2>
                        <span class="cy-meta" id="modalOpcionesOSVersion"></span>
                        <span class="cy-pill cy-pill-pend" id="modalOpcionesOSEstado"></span>
                    </div>
                    <div class="cy-os-modal-sub" id="modalOpcionesOSSubtitulo"></div>
                </div>
                <div class="cy-os-modal-head-right">
                    <a href="#" id="modalOpcionesOSBtnDetalle" class="btn-cycsa btn-cycsa-secondary">Ver FM-39</a>
                    <a href="#" id="modalOpcionesOSBtnPdf" target="_blank" class="btn-cycsa btn-cycsa-secondary">PDF</a>
                    <button type="button" id="modalOpcionesOSBtnProductos" class="btn-cycsa btn-cycsa-secondary" title="Activar, desactivar o agregar productos y ajustar período de esta O/S">
                        <i class="fa-solid fa-flask-vial"></i> Productos / Período
                    </button>
                    <a href="#" id="modalOpcionesOSBtnEditar" class="btn-cycsa btn-cycsa-secondary">Editar O/S</a>
                    <a href="#" id="modalOpcionesOSBtnOps" class="btn-cycsa btn-cycsa-secondary">Operaciones</a>
                    <?php if (!$modoVistaUnicaOS): ?>
                        <button type="button" class="cy-os-modal-close" onclick="cerrarModalOpcionesOS()" aria-label="Cerrar ventana">&times;</button>
                    <?php endif; ?>
                </div>
            </div>
            <div class="cy-os-modal-body" id="modalOpcionesOSBody"></div>
            <div class="cy-os-modal-foot">
                <div class="cy-meta" id="modalOpcionesOSFootInfo"></div>
                <?php if ($modoVistaUnicaOS): ?>
                    <a href="/Cycsa/publico/ordenes-servicio" class="btn-cycsa btn-cycsa-secondary" style="text-decoration:none;">
                        <i class="fa-solid fa-arrow-left me-1"></i> Volver a Órdenes de Servicio
                    </a>
                <?php else: ?>
                    <button type="button" class="btn-cycsa btn-cycsa-secondary" onclick="cerrarModalOpcionesOS()">Cerrar</button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- =========================================================================
     MODAL DE REGISTRO / EDICIÓN DE HOJA DE SERVICIO (CYCSA-RT-FM-13)
     ========================================================================= -->
<div id="modalHojaSolicitud" class="modal-premium">
    <div class="modal-premium-content modal-rtfm13-content">
        
        <!-- ENCABEZADO STICKY FIJO SUPERIOR (RT-FM-13 VIEWPORT AMPLIO) -->
        <div class="rtfm13-header-sticky">
            <div class="rtfm13-header-left">
                <div class="rtfm13-icon-badge">
                    <i class="fa-solid fa-file-signature"></i>
                </div>
                <div class="rtfm13-title-group">
                    <h3>Hoja de Solicitud de Servicio · CYCSA-RT-FM-13</h3>
                    <div class="rtfm13-badges-row">
                        <span class="badge-rtfm13-doc"><i class="fa-solid fa-certificate"></i> RT-FM-13 V1 · ISO/IEC 17025</span>
                        <span class="badge-rtfm13-os"><i class="fa-solid fa-file-contract"></i> O/S: <strong id="hs_codigo_os_label">--</strong></span>
                        <span id="hs_badge_prefijo_header" class="badge-rtfm13-prefix"><i class="fa-solid fa-tag"></i> Muestras: <strong id="hs_prefijo_indicador">MC</strong></span>
                        <span id="hs_badge_status_hoja" class="badge-rtfm13-status badge-rtfm13-status-borrador"><i class="fa-solid fa-clock-rotate-left"></i> Borrador</span>
                    </div>
                </div>
            </div>
            <div class="rtfm13-header-right">
                <button type="button" id="hs_btn_toggle_ref_os" onclick="toggleReferenciaOSRTFM13()" class="rtfm13-btn-ref-toggle" title="Mostrar u ocultar el panel lateral de Referencia O/S">
                    <i class="fa-solid fa-sidebar"></i> <span id="hs_btn_toggle_ref_os_lbl">Ver Referencia O/S</span>
                </button>
                <button type="button" onclick="cerrarModalHojaSolicitud()" class="rtfm13-btn-close" title="Cerrar modal (Esc)">&times;</button>
            </div>
        </div>

        <!-- BARRA CONTEXTUAL O/S (RESUMEN RÁPIDO + ACCESOS DIRECTOS ANEXO/PDF) -->
        <div id="hs_context_strip" class="rtfm13-context-strip" style="display:none;">
            <div class="rtfm13-context-meta">
                <span class="rtfm13-context-meta-item"><i class="fa-solid fa-building text-muted"></i> <strong id="hs_ctx_cliente">--</strong></span>
                <span class="rtfm13-context-meta-item"><i class="fa-solid fa-helmet-safety text-muted"></i> <span id="hs_ctx_proyecto">--</span></span>
                <span class="rtfm13-context-meta-item"><i class="fa-solid fa-calendar-check text-muted"></i> <span id="hs_ctx_vigencia" style="font-weight:600; color:#1F3864;">--</span></span>
            </div>
            <div class="rtfm13-context-actions">
                <button type="button" id="hs_ctx_btn_anexo" onclick="abrirModalVerAnexoCotizacionHS()" class="rtfm13-mini-btn primary" style="display:none;">
                    <i class="fa-solid fa-file-contract"></i> Ver Anexo Técnico
                </button>
                <a id="hs_ctx_link_pdf" href="#" target="_blank" class="rtfm13-mini-btn" style="display:none;">
                    <i class="fa-solid fa-file-pdf" style="color:#dc2626;"></i> PDF Cotización
                </a>
                <button type="button" onclick="abrirModalAmpliarPeriodoProductosHS()" class="rtfm13-mini-btn">
                    <i class="fa-solid fa-calendar-plus"></i> Período / Productos
                </button>
            </div>
        </div>

        <!-- BARRA DE NAVEGACIÓN POR 3 PESTAÑAS -->
        <div id="hs_stepper_bar" class="rtfm13-stepper-bar" style="display:none;">
            <div class="rtfm13-stepper-nav" role="tablist">
                <button type="button" class="rtfm13-step-btn active" data-step="1" onclick="cambiarTabRTFM13(1)">
                    <span class="rtfm13-step-num">1</span>
                    <span>Datos Generales y Muestra</span>
                </button>
                <button type="button" class="rtfm13-step-btn" data-step="2" onclick="cambiarTabRTFM13(2)">
                    <span class="rtfm13-step-num">2</span>
                    <span>Muestras y Productos</span>
                    <span id="hs_step_muestras_pill" class="rtfm13-step-pill">0</span>
                </button>
                <button type="button" class="rtfm13-step-btn" data-step="3" onclick="cambiarTabRTFM13(3)">
                    <span class="rtfm13-step-num">3</span>
                    <span>Parámetros, Observaciones y Firmas</span>
                </button>
            </div>
            <button type="button" id="hs_btn_vista_completa" onclick="toggleVistaCompletaRTFM13()" class="rtfm13-mini-btn" title="Alternar entre vista por 3 pestañas o todo en una sola página">
                <i class="fa-solid fa-table-rows"></i> <span>Ver todo</span>
            </button>
        </div>

        <!-- CUERPO PRINCIPAL CON SCROLL INDEPENDIENTE (VIEWPORT FLUIDO) -->
        <div class="rtfm13-body-scroll" id="rtfm13_body_scroll">
        
        <div id="loading-hoja-solicitud" style="text-align:center; padding: 60px 20px; display:none;">
            <i class="fa-solid fa-spinner fa-spin" style="font-size:38px; color:var(--rtfm13-azul);"></i>
            <p style="color:#64748b; margin-top:14px; font-size:14px; font-weight:600;">Cargando datos de la O/S y plantilla oficial RT-FM-13...</p>
        </div>

        <!-- SELECTOR DE HOJAS RT-FM-13 (Para Contratos Activos / Múltiples Entregas) -->
        <div id="hs_selector_hojas_container" class="rtfm13-tabs-container" style="display:none;">
            <div class="rtfm13-tabs-left">
                <span class="rtfm13-tabs-title">
                    <i class="fa-solid fa-layer-group" style="color:var(--rtfm13-azul);"></i> Hojas / Entregas:
                </span>
                <div id="hs_lista_tabs_hojas" style="display:flex; gap:6px; flex-wrap:wrap;">
                    <!-- Tabs dinámicos inyectados por JS -->
                </div>
            </div>
            <div>
                <button type="button" id="hs_btn_nueva_entrega" onclick="cargarNuevaHojaEnModal()" class="btn-cycsa btn-cycsa-primary" style="font-size:12px; padding:6px 14px; border-radius:6px; font-weight:600;">
                    <i class="fa-solid fa-plus-circle"></i> + Nueva Hoja RT-FM-13
                </button>
            </div>
        </div>

        <!-- ALERTA DE ALCANCE / VIGENCIA MENSUAL (2.13 / 2.14) -->
        <div id="hs_alerta_alcance_mensual" style="display:none; margin-bottom:14px; padding:12px 16px; border-radius:8px; font-size:13px;"></div>

        <div id="wrapper-split-rt-fm-13" class="rtfm13-split-layout ref-collapsed" style="display:none;">
            
            <!-- PANEL LATERAL IZQUIERDO: REFERENCIA VISUAL DE LA ORDEN DE SERVICIO (SOLO LECTURA) -->
            <div class="rtfm13-sidebar-ref">
                <div class="rtfm13-sidebar-ref-header">
                    <span class="rtfm13-sidebar-ref-title">
                        <i class="fa-solid fa-file-contract"></i> Referencia O/S
                    </span>
                    <span id="ref_os_badge_estado" style="font-size:10px; font-weight:700; background:#e0f2fe; color:#0369a1; padding:2px 8px; border-radius:10px; text-transform:uppercase;">Solo Lectura</span>
                </div>

                <div class="rtfm13-sidebar-data-list">
                    <div class="rtfm13-sidebar-data-item"><span class="label">Cliente:</span> <span class="val" id="ref_os_cliente">--</span></div>
                    <div class="rtfm13-sidebar-data-item"><span class="label">RUC / Cédula:</span> <span class="val font-monospace" id="ref_os_rfc">--</span></div>
                    <div class="rtfm13-sidebar-data-item"><span class="label">Atención a:</span> <span class="val" id="ref_os_atencion">--</span></div>
                    <div class="rtfm13-sidebar-data-item"><span class="label">Proyecto:</span> <span class="val" id="ref_os_proyecto">--</span></div>
                    <div class="rtfm13-sidebar-data-item"><span class="label">Dirección:</span> <span class="val" id="ref_os_direccion">--</span></div>
                    <div class="rtfm13-sidebar-data-item"><span class="label">Cotización:</span> <span class="val font-monospace" id="ref_os_cotizacion">--</span></div>
                    <div class="rtfm13-sidebar-data-item"><span class="label">Forma de Pago:</span> <span class="val" id="ref_os_pago">--</span></div>
                </div>

                <!-- Período / Vigencia de la O/S y Ampliación desde Hoja de Servicio -->
                <div style="background:#ffffff; border:1px solid #cbd5e1; border-radius:8px; padding:10px 12px; margin-top:12px;">
                    <div style="font-size:11px; font-weight:700; color:#1F3864; text-transform:uppercase; display:flex; align-items:center; gap:6px; margin-bottom:4px;">
                        <i class="fa-solid fa-calendar-check"></i> Período / Vigencia O/S
                    </div>
                    <div id="ref_os_periodo_resumen" style="font-size:12px; font-weight:700; color:#1F3864;">--</div>
                    <div id="ref_os_periodo_fechas" style="font-size:11px; color:#64748b; margin-top:2px; display:none;"></div>
                    <button type="button" onclick="abrirModalAmpliarPeriodoProductosHS()" style="margin-top:8px; width:100%; padding:6px 10px; background:#eff6ff; border:1px solid #93c5fd; color:#1F3864; border-radius:6px; font-size:11.5px; font-weight:700; cursor:pointer; display:flex; align-items:center; justify-content:center; gap:6px;">
                        <i class="fa-solid fa-calendar-plus"></i> Ampliar Período / Productos
                    </button>
                </div>

                <!-- Cotización PDF y Anexo Técnico (Consulta rápida al llenar RT-FM-13) -->
                <div id="ref_os_anexo_cot_box" style="display:none; background:#ffffff; border:1px solid #cbd5e1; border-radius:8px; padding:10px 12px; margin-top:10px;">
                    <div style="display:flex; align-items:center; justify-content:space-between; gap:6px; margin-bottom:8px;">
                        <span style="font-size:11px; font-weight:700; color:#1F3864; text-transform:uppercase; display:flex; align-items:center; gap:6px;">
                            <i class="fa-solid fa-file-shield"></i> Cotización y Anexo
                        </span>
                        <span id="ref_os_anexo_badge" style="font-size:10px; font-weight:700; padding:2px 7px; border-radius:10px; background:#e0f2fe; color:#0369a1;">PDF</span>
                    </div>
                    <div style="display:flex; flex-direction:column; gap:6px;">
                        <button type="button" id="ref_os_btn_ver_anexo" onclick="abrirModalVerAnexoCotizacionHS()" style="width:100%; padding:6px 10px; background:#1F3864; border:1px solid #1F3864; color:#ffffff; border-radius:6px; font-size:11.5px; font-weight:700; cursor:pointer; display:none; align-items:center; justify-content:center; gap:6px;">
                            <i class="fa-solid fa-file-contract"></i> Ver Anexo Técnico
                        </button>
                        <div style="display:flex; gap:6px; flex-wrap:wrap;">
                            <a id="ref_os_link_cot_pdf" href="#" target="_blank" style="flex:1; padding:5px 8px; background:#f8fafc; border:1px solid #cbd5e1; color:#1F3864; border-radius:6px; font-size:11px; font-weight:700; text-decoration:none; display:inline-flex; align-items:center; justify-content:center; gap:5px; text-align:center;">
                                <i class="fa-solid fa-file-pdf" style="color:#dc2626;"></i> PDF Cotización
                            </a>
                            <a id="ref_os_link_anexo_tab" href="#" target="_blank" style="flex:1; padding:5px 8px; background:#f8fafc; border:1px solid #cbd5e1; color:#334155; border-radius:6px; font-size:11px; font-weight:600; text-decoration:none; display:none; align-items:center; justify-content:center; gap:5px; text-align:center;">
                                <i class="fa-solid fa-up-right-from-square"></i> Anexo aparte
                            </a>
                        </div>
                        <a id="ref_os_link_cot_adjunto" href="#" target="_blank" style="width:100%; padding:5px 8px; background:#f8fafc; border:1px dashed #94a3b8; color:#334155; border-radius:6px; font-size:11px; font-weight:600; text-decoration:none; display:none; align-items:center; justify-content:center; gap:5px;">
                            <i class="fa-solid fa-paperclip"></i> Ver archivo adjunto de cotización
                        </a>
                    </div>
                </div>

                <!-- Logística de Campo si aplica -->
                <div id="ref_os_logistica_box" class="rtfm13-sidebar-logistica" style="display:none;">
                    <div class="rtfm13-sidebar-logistica-title">
                        <i class="fa-solid fa-truck-pickup"></i> Logística de Muestreo en Campo
                    </div>
                    <div style="font-size:11.5px; color:#1e293b; display:flex; flex-direction:column; gap:4px;">
                        <div><strong>Técnico:</strong> <span id="ref_os_tecnico"></span></div>
                        <div><strong>Vehículo:</strong> <span id="ref_os_vehiculo"></span></div>
                        <div><strong>Fechas:</strong> <span id="ref_os_fechas"></span></div>
                    </div>
                </div>

                <!-- Tabla de Ensayos Solicitados por el Cliente -->
                <div class="rtfm13-sidebar-ensayos-box">
                    <strong style="font-size:11px; color:#0f172a; text-transform:uppercase; display:flex; align-items:center; gap:6px; margin-bottom:6px;">
                        <i class="fa-solid fa-vials" style="color:var(--rtfm13-azul);"></i> Ensayos Solicitados (O/S)
                    </strong>
                    <div style="overflow-x:auto;">
                        <table class="rtfm13-sidebar-ensayos-table">
                            <thead>
                                <tr>
                                    <th style="width:20px; text-align:center;">#</th>
                                    <th>Descripción</th>
                                    <th style="width:38px; text-align:center;">Cant</th>
                                </tr>
                            </thead>
                            <tbody id="ref_os_tbody_ensayos">
                                <!-- Filas inyectadas por JS -->
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- PANEL DERECHO: FORMULARIO EDITABLE RT-FM-13 -->
            <form method="POST" action="/Cycsa/publico/hojas-servicio/guardar" id="form-hoja-solicitud" style="display:block; min-width:0;">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <input type="hidden" name="id_os" id="hs_id_os">
                <input type="hidden" name="id_hoja" id="hs_id_hoja" value="0">
                <input type="hidden" name="id_detalle_cotizacion" id="id_detalle_cotizacion_modal" value="">

                <!-- ===========================================================
                     PESTAÑA 1: DATOS GENERALES, CLIENTE Y DATOS DE LA MUESTRA
                     =========================================================== -->
                <div class="rtfm13-tab-panel active" data-rtfm13-tab="1">

                <!-- 1. METADATOS Y CONTROL INTERNO -->
                <div class="rtfm13-section-card">
                    <div class="rtfm13-section-header">
                        <h4 class="rtfm13-section-title"><i class="fa-solid fa-clipboard-check"></i> Control Interno del Laboratorio</h4>
                        <span class="badge bg-light text-muted border font-monospace" style="font-size:11px;">Trazabilidad Interna</span>
                    </div>
                    <div class="rtfm13-grid-3">
                        <div class="rtfm13-form-group">
                            <label>No. Registro Laboratorio</label>
                            <input type="text" name="numero_registro" id="hs_numero_registro" class="rtfm13-input rtfm13-input-mono" placeholder="Ej: 23896">
                        </div>
                        <div class="rtfm13-form-group">
                            <label>Fecha/Hora de Llegada al Lab</label>
                            <input type="datetime-local" name="fecha_hora_llegada_laboratorio" id="hs_fecha_llegada" required class="rtfm13-input">
                        </div>
                        <div class="rtfm13-form-group">
                            <label>Código del Documento</label>
                            <input type="text" name="codigo_documento" id="hs_codigo_documento" readonly class="rtfm13-input rtfm13-input-mono" value="CYCSA-RT-FM-13">
                        </div>
                    </div>
                </div>

                <!-- 2. DATOS DEL CLIENTE -->
                <div class="rtfm13-section-card">
                    <div class="rtfm13-section-header">
                        <h4 class="rtfm13-section-title"><i class="fa-solid fa-user-tie"></i> 1. Empresa o Cliente que Solicita el Servicio</h4>
                    </div>
                    <div class="rtfm13-grid-3">
                        <div class="rtfm13-form-group">
                            <label>Nombre Empresa / Cliente</label>
                            <input type="text" name="nombre_empresa_o_cliente" id="hs_nombre_empresa" required class="rtfm13-input">
                        </div>
                        <div class="rtfm13-form-group">
                            <label>Razón Social</label>
                            <input type="text" name="razon_social" id="hs_razon_social" class="rtfm13-input" placeholder="Ej: CYCSA S.A. / Persona Natural">
                        </div>
                        <div class="rtfm13-form-group">
                            <label>Dirección Proyecto / Obra</label>
                            <input type="text" name="direccion_proyecto" id="hs_direccion" required class="rtfm13-input">
                        </div>
                    </div>
                    <div class="rtfm13-grid-3">
                        <div class="rtfm13-form-group">
                            <label>Teléfono</label>
                            <input type="text" name="telefono" id="hs_telefono" class="rtfm13-input" placeholder="Teléfono de contacto">
                        </div>
                        <div class="rtfm13-form-group">
                            <label>Correo Electrónico</label>
                            <input type="email" name="correo_electronico" id="hs_email" class="rtfm13-input" placeholder="correo@ejemplo.com">
                        </div>
                        <div class="rtfm13-form-group">
                            <label>Persona que entrega la muestra</label>
                            <input type="text" name="nombre_persona_entrega_muestra" id="hs_persona_entrega" required class="rtfm13-input">
                        </div>
                    </div>
                </div>

                <!-- 3. DATOS DE LA MUESTRA -->
                <div class="rtfm13-section-card">
                    <div class="rtfm13-section-header">
                        <h4 class="rtfm13-section-title"><i class="fa-solid fa-flask-vial"></i> 2. Datos de la Muestra (1.1 y 1.2)</h4>
                    </div>
                    <div class="rtfm13-form-group" style="margin-bottom: 12px;">
                        <label>1.1 Denominación-Descripción e Identificación de la Muestra &mdash; Naturaleza de la muestra:</label>
                        <div class="rtfm13-nat-pills-wrap">
                            <?php foreach (['Concreto', 'Bloques', 'Suelo', 'Adoquines', 'Agregados', 'Otros materiales'] as $nat): ?>
                                <label class="rtfm13-nat-pill-label">
                                    <input type="checkbox" name="naturaleza_muestra[]" value="<?= $nat ?>" class="hs-nat-checkbox"> <?= $nat ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- TIPO DE INFORME POR PRODUCTO/ENSAYO DESDE RT-FM-13: ACREDITADO (PJLA) VS NO ACREDITADO -->
                    <div id="hs_bloque_acreditacion_productos" style="margin-bottom: 14px; padding: 11px 14px; background: #f8fafc; border: 1px solid #cbd5e1; border-left: 4px solid #1F3864; border-radius: 8px;">
                        <input type="hidden" name="acreditacion_productos_json" id="hs_acreditacion_productos_json" value="">
                        <input type="hidden" name="es_acreditado" id="hs_es_acreditado_hidden" value="0">
                        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 8px;">
                            <div>
                                <div style="font-size: 12.5px; font-weight: 700; color: #1F3864;">
                                    <i class="fa-solid fa-certificate me-1"></i> Acreditación PJLA #134013 por Producto / Ensayo (CYCSA-RT-FM-22)
                                </div>
                                <div style="font-size: 11px; color: #475569; margin-top: 2px;">
                                    Marque cuáles ensayos salen con el <strong>formato oficial acreditado (sello PJLA)</strong> y cuáles con el <strong>formato clásico sin logo</strong>.
                                </div>
                            </div>
                            <div id="hs_acred_acciones_rapidas" style="display: none; gap: 6px; flex-wrap: wrap;">
                                <button type="button" onclick="seleccionarTodosAcreditacionHS(true)" style="padding: 3px 9px; font-size: 11px; font-weight: 700; border-radius: 5px; border: 1px solid #86efac; background: #f0fdf4; color: #166534; cursor: pointer;">Marcar todos</button>
                                <button type="button" onclick="seleccionarTodosAcreditacionHS(false)" style="padding: 3px 9px; font-size: 11px; font-weight: 700; border-radius: 5px; border: 1px solid #cbd5e1; background: #ffffff; color: #475569; cursor: pointer;">Ninguno</button>
                            </div>
                        </div>
                        <div id="hs_lista_acreditacion_productos" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 8px;"></div>
                    </div>
                    <div class="rtfm13-grid-3">
                        <div class="rtfm13-form-group">
                            <label title="Describir la ubicación del punto donde se tomó la muestra así como la comarca.">Procedencia / Punto de muestreo:</label>
                            <input type="text" name="procedencia_punto_muestreo" id="hs_procedencia" required class="rtfm13-input" placeholder="Punto de toma y comarca">
                        </div>
                        <div class="rtfm13-form-group">
                            <label>Persona quien tomó la muestra:</label>
                            <?php $claseSelectPersonaToma = 'rtfm13-input'; $estiloSelectPersonaToma = ''; include dirname(__DIR__, 2) . '/HojasServicio/Vistas/partials/persona_toma_selector_rtfm13.php'; ?>
                        </div>
                        <div class="rtfm13-form-group">
                            <label>1.2 Fecha y hora en que se tomó:</label>
                            <input type="datetime-local" name="fecha_hora_toma_muestra" id="hs_fecha_toma" required class="rtfm13-input">
                        </div>
                    </div>
                </div>

                </div><!-- /PESTAÑA 1 -->

                <!-- ===========================================================
                     PESTAÑA 2: MUESTRAS Y PRODUCTOS (ESPACIO AMPLIO)
                     =========================================================== -->
                <div class="rtfm13-tab-panel" data-rtfm13-tab="2">

                <!-- 4. IDENTIFICACIONES PROPIAS (TABLA DINÁMICA DE ESPECÍMENES) -->
                <div class="rtfm13-section-card">
                    <div class="rtfm13-section-header">
                        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                            <h4 class="rtfm13-section-title"><i class="fa-solid fa-list-ol"></i> 3. Identificaciones Propias de la Muestra</h4>
                            <span id="hs_ensayo_muestras_count_pill" class="rtfm13-ensayo-pill">
                                <i class="fa-solid fa-vials"></i> <span id="hs_cnt_especimenes_label">0 especímenes</span>
                            </span>
                        </div>
                        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                            <input type="hidden" name="prefijo_seleccionado" id="hs_prefijo_seleccionado" value="MC">
                            <div class="rtfm13-prefix-segmented">
                                <span class="label"><i class="fa-solid fa-tag me-1"></i>Tipo:</span>
                                <button type="button" id="btn_prefijo_mc" onclick="seleccionarPrefijoMuestraModal('MC')" class="rtfm13-prefix-btn active">
                                    <i class="fa-solid fa-truck-pickup"></i> MC (Campo)
                                </button>
                                <button type="button" id="btn_prefijo_ms" onclick="seleccionarPrefijoMuestraModal('MS')" class="rtfm13-prefix-btn">
                                    <i class="fa-solid fa-flask"></i> MS (Sede/Lab)
                                </button>
                            </div>
                            <button type="button" class="btn-cycsa btn-cycsa-primary" style="padding:6px 14px; font-size:12.5px; background:#1F3864; border-color:#1F3864;" onclick="agregarFilaMuestraModal()">
                                <i class="fa-solid fa-plus"></i> Agregar Muestra
                            </button>
                        </div>
                    </div>

                    <input type="hidden" id="select_plantilla_global" name="plantilla_global_id" value="">

                    <?php include dirname(__DIR__, 2) . '/HojasServicio/Vistas/partials/distribuidor_muestras_productos_rtfm13.php'; ?>

                    <!-- Filtro rápido de la tabla de muestras por producto o texto -->
                    <div class="rtfm13-samples-filterbar">
                        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap; flex:1;">
                            <div style="position:relative; min-width:200px; flex:1; max-width:300px;">
                                <i class="fa-solid fa-magnifying-glass" style="position:absolute; left:10px; top:50%; transform:translateY(-50%); color:#94a3b8; font-size:12px;"></i>
                                <input type="text" id="hs_filtro_texto_muestras" oninput="filtrarTablaMuestrasRTFM13()" placeholder="Filtrar por código o ubicación..." style="width:100%; padding:5px 10px 5px 30px; border:1px solid #cbd5e1; border-radius:6px; font-size:12.5px; background:#fff;">
                            </div>
                            <select id="hs_filtro_prod_muestras" onchange="filtrarTablaMuestrasRTFM13()" style="min-width:220px; max-width:360px; padding:5px 10px; border:1px solid #cbd5e1; border-radius:6px; font-size:12.5px; background:#fff; color:#0f172a;">
                                <option value="">Todos los productos asignados</option>
                            </select>
                        </div>
                        <div id="hs_filtro_muestras_info" style="font-size:12px; color:#64748b; font-weight:600;"></div>
                    </div>

                    <div class="rtfm13-table-wrap">
                        <table class="rtfm13-table-muestras" id="hs-tabla-muestras">
                            <thead>
                                <tr>
                                    <th style="width:36px; text-align:center;">
                                        <input type="checkbox" id="chk_sel_todas_muestras_rtfm13" onchange="toggleSeleccionTodasMuestrasRTFM13(this)" title="Seleccionar todas las muestras para asignar en lote" style="cursor:pointer; width:15px; height:15px;">
                                    </th>
                                    <th style="width:16%;"><i class="fa-solid fa-barcode me-1"></i> # Muestra / Código</th>
                                    <th style="width:20%;"><i class="fa-solid fa-location-dot me-1"></i> Ubicación / Identificación</th>
                                    <th style="width:13%;"><i class="fa-solid fa-calendar-days me-1"></i> Observaciones / Edad</th>
                                    <th style="width:27%;"><i class="fa-solid fa-flask-vial me-1"></i> Producto / Ensayo Destino</th>
                                    <th style="width:82px; text-align:center;" title="Marcar las muestras que llevarán réplica interna de Control de Calidad (-CR)"><i class="fa-solid fa-clone me-1" style="color:#0f766e;"></i> Réplica CR</th>
                                    <th style="width:5%; text-align:center;"><i class="fa-solid fa-trash me-1"></i></th>
                                </tr>
                            </thead>
                            <tbody id="hs-tbody-muestras">
                                <!-- Filas inyectadas dinámicamente -->
                            </tbody>
                        </table>
                    </div>
                </div>

                </div><!-- /PESTAÑA 2 -->

                <!-- ===========================================================
                     PESTAÑA 3: PARÁMETROS, OBSERVACIONES Y FIRMAS
                     =========================================================== -->
                <div class="rtfm13-tab-panel" data-rtfm13-tab="3">

                <!-- 5. ANÁLISIS REQUERIDOS (CHECKBOXES) -->
                <div class="rtfm13-section-card">
                    <div class="rtfm13-section-header">
                        <h4 class="rtfm13-section-title"><i class="fa-solid fa-vial"></i> 4. Parámetros Solicitados</h4>
                    </div>
                    
                    <div class="rtfm13-grid-2">
                        <!-- Columna Concreto -->
                        <div id="hs_col_concreto" class="rtfm13-tests-card">
                            <h4><i class="fa-solid fa-cube text-primary"></i> 3.1 Muestra de Concreto, Adoquines, Bloques</h4>
                            <div style="display:flex; flex-direction:column; gap:8px;">
                                <label class="rtfm13-checkbox-label"><input type="checkbox" name="req_resistencia_concreto" value="1" id="hs_req_concreto"> Resistencia de concreto</label>
                                <label class="rtfm13-checkbox-label"><input type="checkbox" name="req_resistencia_adoquin" value="1" id="hs_req_adoquin"> Resistencia de adoquín</label>
                                <label class="rtfm13-checkbox-label"><input type="checkbox" name="req_resistencia_bloques" value="1" id="hs_req_bloques"> Resistencia bloques</label>
                                <div style="margin-top:8px;">
                                    <label style="font-size:12px; color:var(--rtfm13-slate-600); font-weight:600;">Otros análisis en concreto:</label>
                                    <input type="text" name="req_otros_concreto" id="hs_req_otros_concreto" class="rtfm13-input" style="height:36px; font-size:12.5px;" placeholder="Otros análisis en concreto...">
                                </div>
                            </div>
                        </div>

                        <!-- Columna Suelos -->
                        <div id="hs_col_suelo" class="rtfm13-tests-card">
                            <h4><i class="fa-solid fa-mountain text-primary"></i> 3.2 Muestras de Suelo</h4>
                            <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
                                <label class="rtfm13-checkbox-label"><input type="checkbox" name="req_granulometria" value="1" id="hs_req_granulometria"> Granulometría</label>
                                <label class="rtfm13-checkbox-label"><input type="checkbox" name="req_limites_atterberg" value="1" id="hs_req_limites"> Límites de Atterberg</label>
                                <label class="rtfm13-checkbox-label"><input type="checkbox" name="req_humedad" value="1" id="hs_req_humedad"> Humedad</label>
                                <label class="rtfm13-checkbox-label"><input type="checkbox" name="req_resistencia_corte" value="1" id="hs_req_resistencia_corte"> Resistencia al corte</label>
                                <label class="rtfm13-checkbox-label"><input type="checkbox" name="req_clasificacion_sucs_hr" value="1" id="hs_req_clasificacion_sucs_hr"> Clasificación SUCS/HR</label>
                                <label class="rtfm13-checkbox-label"><input type="checkbox" name="req_proctor_sm" value="1" id="hs_req_proctor"> PROCTOR S/M</label>
                                <label class="rtfm13-checkbox-label"><input type="checkbox" name="req_infiltracion" value="1" id="hs_req_infiltracion"> Infiltración</label>
                                <label class="rtfm13-checkbox-label"><input type="checkbox" name="req_cbr" value="1" id="hs_req_cbr"> CBR</label>
                                <label class="rtfm13-checkbox-label"><input type="checkbox" name="req_densidad" value="1" id="hs_req_densidad"> Densidad</label>
                            </div>
                            <div style="margin-top:8px;">
                                <label style="font-size:12px; color:var(--rtfm13-slate-600); font-weight:600;">Otros análisis en suelos:</label>
                                <input type="text" name="req_otros_suelo" id="hs_req_otros_suelo" class="rtfm13-input" style="height:36px; font-size:12.5px;" placeholder="Otros análisis en suelos...">
                            </div>
                        </div>
                    </div>

                    <!-- 3.3 OTROS MATERIALES -->
                    <div class="rtfm13-tests-card" style="margin-top:16px;">
                        <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #cbd5e1; padding-bottom:6px; margin-bottom:10px;">
                            <label class="rtfm13-checkbox-label" style="font-weight:700; margin:0;">
                                <input type="checkbox" name="req_otros_materiales" value="1" id="hs_req_otros_materiales"> 3.3 Otros Materiales &mdash; Otro
                            </label>
                        </div>
                        <div class="rtfm13-form-group">
                            <label style="font-size:12px; color:var(--rtfm13-slate-600); font-weight:600;">* Si seleccionó la casilla otros, favor indicar qué análisis necesita:</label>
                            <input type="text" name="descripcion_otros_analisis" id="hs_descripcion_otros" class="rtfm13-input" style="height:36px; font-size:12.5px;" placeholder="Detalle el análisis requerido...">
                        </div>
                    </div>
                </div>

                <!-- 6. ANÁLISIS ADICIONALES Y OBSERVACIONES -->
                <div class="rtfm13-section-card">
                    <div class="rtfm13-grid-2">
                        <div class="rtfm13-form-group">
                            <label>Análisis adicionales</label>
                            <textarea name="analisis_adicionales" id="hs_analisis_adicionales" class="rtfm13-input" style="height:76px; resize:vertical;" placeholder="Análisis adicionales requeridos..."></textarea>
                        </div>
                        <div class="rtfm13-form-group">
                            <label>Observaciones</label>
                            <textarea name="observaciones" id="hs_observaciones" class="rtfm13-input" style="height:76px; resize:vertical;" placeholder="Observaciones de recepción de muestra..."></textarea>
                        </div>
                    </div>
                </div>

                <!-- 7. FIRMAS Y RECEPCIÓN CYCSA -->
                <div class="rtfm13-section-card">
                    <div class="rtfm13-section-header">
                        <h4 class="rtfm13-section-title"><i class="fa-solid fa-signature"></i> Recepción y Conformidad</h4>
                    </div>
                    <div class="rtfm13-grid-3" style="align-items:center;">
                        <div class="rtfm13-form-group">
                            <label>Persona de CYCSA quien recibe la muestra</label>
                            <input type="text" name="nombre_recibe_cycsa" id="hs_nombre_recibe" required class="rtfm13-input" placeholder="Nombre completo">
                        </div>
                        <div class="rtfm13-form-group">
                            <label>&nbsp;</label>
                            <label class="rtfm13-checkbox-label" style="margin-top:6px;">
                                <input type="checkbox" name="firma_recibe_cycsa" value="1" id="hs_firma_recibe_cycsa"> ¿Firma digital receptor?
                            </label>
                        </div>
                        <div class="rtfm13-form-group">
                            <label>&nbsp;</label>
                            <label class="rtfm13-checkbox-label" style="margin-top:6px;">
                                <input type="checkbox" name="firma_cliente" value="1" id="hs_firma_cliente"> ¿Firma digital cliente?
                            </label>
                        </div>
                    </div>

                    <!-- ESPACIO DE FIRMA ADICIONAL VINCULADO AL INFORME OFICIAL (ABAJO IZQUIERDA) -->
                    <div style="margin-top:12px; padding:12px 14px; background:#f8fafc; border:1px solid #cbd5e1; border-radius:8px;">
                        <input type="hidden" name="incluir_firma_adicional" id="hs_incluir_firma_adicional" value="0">
                        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
                            <div style="font-size:12.5px; color:#334155;">
                                <strong><i class="fa-solid fa-pen-nib me-1 text-primary"></i> Firma adicional en el informe oficial</strong>
                                <div style="font-size:11.5px; color:#64748b;">Si la activa, al imprimir/PDF se agregará un espacio de firma abajo a la izquierda junto a la firma oficial (abajo a la derecha).</div>
                            </div>
                            <button type="button" id="btn_toggle_firma_adicional_rtfm13" onclick="toggleFirmaAdicionalRTFM13()" class="btn btn-outline-primary btn-sm" style="font-weight:600;">
                                <i class="fa-solid fa-plus me-1"></i> Agregar espacio de firma
                            </button>
                        </div>
                        <div id="panel_firma_adicional_rtfm13" style="display:none; margin-top:10px; padding-top:10px; border-top:1px dashed #cbd5e1;">
                            <div class="rtfm13-grid-2">
                                <div class="rtfm13-form-group">
                                    <label>Nombre firmante adicional (abajo izquierda)</label>
                                    <input type="text" name="firma_adicional_nombre" id="hs_firma_adicional_nombre" class="rtfm13-input" placeholder="Opcional — dejar vacío para línea en blanco">
                                </div>
                                <div class="rtfm13-form-group">
                                    <label>Cargo / Etiqueta de la firma adicional</label>
                                    <input type="text" name="firma_adicional_cargo" id="hs_firma_adicional_cargo" class="rtfm13-input" placeholder="Ej. Revisado por / Supervisor de Obra">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div style="background:#eff6ff; border:1px solid #bfdbfe; border-radius:8px; padding:12px 14px; margin-top:12px; margin-bottom:15px; font-size:12px; color:#1e40af; line-height:1.45;">
                        <strong>*.- Con este documento doy fe</strong>, que todo lo escrito lo he revisado y que he quedado de mutuo acuerdo de los servicios que me ofrecerá CYCSA en la muestra. Cualquier cambio deberá ser notificado previo a CYCSA de cualquier forma escrita para su debido registro.
                    </div>

                    <!-- CONTROL DE RECEPCIÓN FÍSICA Y CONGELAMIENTO ISO 17025 -->
                    <div class="rtfm13-lims-card">
                        <div>
                            <label style="display:flex; align-items:center; gap:8px; font-weight:700; color:#92400e; font-size:13px; cursor:pointer; margin:0;">
                                <input type="checkbox" name="confirmar_recepcion_lims" value="1" id="chk_confirmar_recepcion_lims" style="transform:scale(1.25); accent-color:#d97706;">
                                <span><i class="fa-solid fa-lock text-warning me-1"></i> Confirmar Recepción Física y Congelar Plantillas (LIMS / ISO 17025)</span>
                            </label>
                            <div style="font-size:11.5px; color:#b45309; margin-left:26px; margin-top:3px;">
                                Al marcar esta opción, las plantillas de ensayo seleccionadas quedarán congeladas permanentemente para trazabilidad de auditoría.
                            </div>
                        </div>
                        <span class="badge bg-warning text-dark border border-warning" style="font-size:11px; padding:5px 10px; font-weight:700;">
                            <i class="fa-solid fa-shield-halved me-1"></i> ISO/IEC 17025
                        </span>
                    </div>
                </div>

                </div><!-- /PESTAÑA 3 -->
            </form>
        </div>
        </div>

        <!-- FOOTER STICKY INFERIOR FLOTANTE SIEMPRE VISIBLE -->
        <div class="rtfm13-footer-sticky">
            <div class="rtfm13-footer-left">
                <i class="fa-solid fa-file-invoice" style="font-size:17px; color:#1F3864;"></i>
                <div>
                    <span>Especímenes: <strong id="hs_footer_cant_muestras" class="font-monospace" style="font-size:14px; color:#1F3864;">0</strong></span>
                    <span class="mx-2 text-muted">|</span>
                    <span>O/S: <strong id="hs_footer_os_code" class="font-monospace text-dark">--</strong></span>
                    <span class="mx-2 text-muted">|</span>
                    <span id="hs_footer_step_label" style="font-weight:600; color:#475569;">Paso 1 de 3</span>
                </div>
            </div>
            <div class="rtfm13-footer-right">
                <button type="button" id="hs_btn_step_prev" class="rtfm13-btn-action rtfm13-btn-step" onclick="navegarTabRTFM13(-1)" style="display:none;">
                    <i class="fa-solid fa-arrow-left"></i> Anterior
                </button>
                <button type="button" id="hs_btn_step_next" class="rtfm13-btn-action rtfm13-btn-step" onclick="navegarTabRTFM13(1)">
                    Siguiente <i class="fa-solid fa-arrow-right"></i>
                </button>
                <button type="button" class="rtfm13-btn-action rtfm13-btn-cancel" onclick="cerrarModalHojaSolicitud()">
                    <i class="fa-solid fa-xmark"></i> Cancelar
                </button>
                <button type="button" id="hs_btn_guardar_borrador" class="rtfm13-btn-action rtfm13-btn-draft" onclick="guardarBorradorHoja()">
                    <i class="fa-solid fa-floppy-disk"></i> Guardar Borrador
                </button>
                <button type="button" id="hs_btn_emitir_oficial" class="rtfm13-btn-action rtfm13-btn-submit" onclick="validarYEnviarHojaOficial(event)">
                    <i class="fa-solid fa-circle-check"></i> Emitir Hoja Oficial (RT-FM-13)
                </button>
            </div>
        </div>

    </div>
</div>

<!-- =========================================================================
     MODAL DE CAPTURA DE DATOS DE RECEPCIÓN POR RT-FM-13 Y SUS N MUESTRAS
     ========================================================================= -->
<div id="modalDatosRecepcion" class="modal-premium" style="display:none; position:fixed; z-index:9998; inset:0; width:100vw; height:100vh; overflow:hidden; background:#f8fafc; padding:0;">
    <div class="modal-premium-content" style="width:100%; max-width:none; height:100vh; max-height:100vh; background:#f8fafc; margin:0; border-radius:0; overflow:hidden; box-shadow:none; display:flex; flex-direction:column; border:none;">
        <div class="rec-modal-header">
            <div style="display:flex; align-items:center; gap:12px;">
                <div class="rtfm13-icon-badge">
                    <i class="fa-solid fa-table-list"></i>
                </div>
                <div>
                    <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                        <h4 style="margin:0; font-size:17px; font-weight:700; color:#1F3864; font-family:'Outfit',sans-serif;">Datos de Recepción · Hoja RT-FM-13</h4>
                        <span id="rec_badge_etapa" style="display:inline-flex; align-items:center; gap:5px; padding:3px 10px; border-radius:999px; font-size:12px; font-weight:700; background:#f1f5f9; color:#475569; border:1px solid #cbd5e1;">
                            Recepción en borrador
                        </span>
                    </div>
                    <div style="font-size:13px; color:#475569; margin-top:2px;">
                        O/S: <strong id="rec_os_codigo" style="color:#0f172a; font-family:monospace;">--</strong> · Hoja: <strong id="rec_hoja_reg" style="color:#0f172a; font-family:monospace;">--</strong> · <span id="rec_ensayo_nombre">--</span>
                    </div>
                </div>
            </div>
            <div style="display:flex; align-items:center; gap:8px;">
                <button type="button" id="rec_btn_toggle_add_muestras" onclick="togglePanelAgregarMuestrasRecepcion()" class="rtfm13-mini-btn primary" style="height:36px; padding:0 13px; font-size:12.5px;">
                    <i class="fa-solid fa-plus"></i> Agregar más muestras a un producto
                </button>
                <button type="button" onclick="cerrarModalDatosRecepcion()" class="rtfm13-btn-close" title="Cerrar">&times;</button>
            </div>
        </div>

        <div style="padding:16px 24px; overflow-y:auto; flex:1; width:100%; box-sizing:border-box;">
            <div id="rec_loading" style="display:none; text-align:center; padding:55px 20px; color:#64748b;">
                <i class="fa-solid fa-spinner fa-spin" style="font-size:32px; color:#1F3864;"></i>
                <div style="margin-top:10px; font-weight:600; font-size:13.5px;">Cargando muestras y campos de recepción de la RT-FM-13...</div>
            </div>

            <div id="rec_contenido" style="display:none;">
                <!-- Banner de estado de revisión de Recepción (Enviada a Operaciones / Devuelta con motivo / Aprobada) -->
                <div id="rec_estado_revision_banner" style="display:none; margin-bottom:12px; padding:11px 16px; border-radius:9px; font-size:13px; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap;"></div>

                <!-- Pestañas para navegar entre todas las RT-FM-13 de la O/S -->
                <div id="rec_tabs_hojas_wrap" style="margin-bottom:12px; background:#ffffff; border:1px solid #e2e8f0; border-radius:10px; padding:10px 14px; display:none;">
                    <div style="font-size:12px; font-weight:700; color:#475569; text-transform:uppercase; letter-spacing:0.3px; margin-bottom:7px;">
                        <i class="fa-solid fa-layer-group me-1" style="color:#1F3864;"></i> Hojas RT-FM-13 de esta O/S:
                    </div>
                    <div id="rec_tabs_hojas_list" style="display:flex; gap:8px; flex-wrap:wrap;"></div>
                </div>

                <!-- Panel desplegable: Agregar más muestras a cualquier producto de la O/S (incluso ya completados u ocultos) -->
                <div id="rec_add_muestras_panel" class="rec-add-samples-card" style="display:none;">
                    <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; margin-bottom:10px;">
                        <div>
                            <div style="font-size:13.5px; font-weight:700; color:#1F3864;">
                                <i class="fa-solid fa-flask-vial me-1"></i> Agregar más muestras a un producto de la O/S
                            </div>
                            <div style="font-size:12px; color:#64748b;">
                                Seleccione el producto (aunque ya estuviera completado o sin muestras). El sistema generará sus códigos correlativos y mostrará solo las muestras nuevas pendientes para llenar.
                            </div>
                        </div>
                        <button type="button" onclick="togglePanelAgregarMuestrasRecepcion(false)" style="background:none; border:none; font-size:20px; color:#64748b; cursor:pointer;">&times;</button>
                    </div>
                    <div style="display:grid; grid-template-columns:1fr 120px 130px auto; gap:10px; align-items:end;">
                        <div>
                            <label for="rec_add_producto_select" style="display:block; font-size:11.5px; font-weight:700; color:#475569; margin-bottom:4px;">Producto / Ensayo de la O/S</label>
                            <select id="rec_add_producto_select" class="rtfm13-input" style="height:36px; font-size:13px; padding:4px 10px;"></select>
                        </div>
                        <div>
                            <label for="rec_add_cantidad_input" style="display:block; font-size:11.5px; font-weight:700; color:#475569; margin-bottom:4px;">Cant. nuevas</label>
                            <input type="number" id="rec_add_cantidad_input" min="1" max="100" value="1" class="rtfm13-input" style="height:36px; text-align:center; font-weight:700;">
                        </div>
                        <div>
                            <label for="rec_add_prefijo_select" style="display:block; font-size:11.5px; font-weight:700; color:#475569; margin-bottom:4px;">Tipo / Prefijo</label>
                            <select id="rec_add_prefijo_select" class="rtfm13-input" style="height:36px; font-size:12.5px; padding:4px 8px;">
                                <option value="MC">MC (Campo)</option>
                                <option value="MS">MS (Sede/Lab)</option>
                            </select>
                        </div>
                        <div>
                            <button type="button" id="rec_btn_confirmar_add_muestras" onclick="ejecutarAgregarMuestrasAProductoModal()" class="rtfm13-btn-action rtfm13-btn-submit" style="min-height:36px; padding:6px 14px; font-size:12.5px;">
                                <i class="fa-solid fa-plus-circle"></i> Agregar y llenar
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Barra inteligente de Productos / Ensayos: muestra solo pendientes; completados ocultos en drawer -->
                <div id="rec_tabs_productos_wrap" class="rec-toolbar-bar" style="display:none; flex-direction:column; align-items:stretch;">
                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
                        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                            <span id="rec_titulo_barra_productos" style="font-size:13px; font-weight:700; color:#1F3864;">
                                <i class="fa-solid fa-flask-vial me-1"></i> Productos con muestras pendientes
                            </span>
                            <span id="rec_badge_pendientes_count" class="rec-pill-counter" style="background:#EEF2F9; color:#1F3864; border:1px solid #C7D4EA;">0 pendientes</span>
                        </div>
                        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                            <button type="button" id="rec_btn_toggle_completados" onclick="toggleDrawerCompletadosRecepcion()" class="rtfm13-mini-btn" style="display:none;">
                                <i class="fa-solid fa-circle-check" style="color:#15803d;"></i> <span id="rec_lbl_completados_count">Completados (0)</span>
                            </button>
                            <button type="button" id="rec_btn_siguiente_producto" onclick="irAlSiguienteProductoRecepcion()" class="rtfm13-mini-btn" style="display:none;">
                                Siguiente pendiente <i class="fa-solid fa-arrow-right ms-1"></i>
                            </button>
                        </div>
                    </div>

                    <div id="rec_tabs_productos_list" class="rec-tabs-active-list"></div>

                    <!-- Drawer oculto por defecto con productos ya completados -->
                    <div id="rec_completados_drawer" class="rec-completed-drawer" style="display:none;">
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                            <span style="font-size:12px; font-weight:700; color:#166534;">
                                <i class="fa-solid fa-check-double me-1"></i> Productos con muestras ya completadas (ocultos de la bandeja activa)
                            </span>
                            <button type="button" onclick="toggleDrawerCompletadosRecepcion(false)" style="background:none; border:none; font-size:12px; color:#64748b; cursor:pointer; font-weight:600;">Ocultar</button>
                        </div>
                        <div id="rec_completados_list" style="display:flex; gap:8px; flex-wrap:wrap;"></div>
                    </div>
                </div>

                <!-- Estado limpio cuando todos los productos con muestras ya están completos -->
                <div id="rec_all_done_notice" class="rec-empty-all-done" style="display:none;">
                    <div style="width:48px; height:48px; border-radius:999px; background:#dcfce7; color:#15803d; display:inline-flex; align-items:center; justify-content:center; font-size:22px; margin-bottom:10px;">
                        <i class="fa-solid fa-circle-check"></i>
                    </div>
                    <h4 style="margin:0 0 6px 0; font-size:16px; font-weight:700; color:#0f172a;">Todos los productos con muestras registradas están completos</h4>
                    <p id="rec_all_done_sub" style="margin:0 0 16px 0; font-size:13px; color:#475569;">
                        Los productos ya llenados permanecen ocultos para mantener limpia la recepción. Si desea ingresar más muestras a un producto (completado o sin muestras aún), indíquelo aquí:
                    </p>
                    <div style="display:flex; justify-content:center; gap:10px; flex-wrap:wrap;">
                        <button type="button" onclick="togglePanelAgregarMuestrasRecepcion(true)" class="rtfm13-btn-action rtfm13-btn-submit">
                            <i class="fa-solid fa-plus"></i> Agregar más muestras a un producto
                        </button>
                        <button type="button" id="rec_btn_ver_comp_desde_done" onclick="abrirPrimerProductoCompletadoRecepcion()" class="rtfm13-btn-action rtfm13-btn-cancel" style="display:none; border-color:#1F3864; color:#1F3864; background:#EEF2F9;">
                            <i class="fa-solid fa-pen-to-square"></i> Ver y editar muestras llenas
                        </button>
                    </div>
                </div>

                <div id="rec_sin_campos_notice" style="display:none; background:#ffffff; border:1px dashed #94a3b8; border-radius:10px; padding:22px; text-align:center; color:#475569; font-size:13.5px;">
                    <i class="fa-solid fa-circle-info" style="font-size:24px; color:#1F3864; display:block; margin-bottom:8px;"></i>
                    El formato de ensayo de esta RT-FM-13 no solicita casillas adicionales de Recepción por espécimen; todos sus parámetros se capturan en Operaciones.
                </div>

                <div id="rec_tabla_section">
                    <!-- Banner contextual si se está consultando un producto ya completado o si hay muestras previas ocultas -->
                    <div id="rec_producto_context_banner" style="display:none; margin-bottom:10px; padding:9px 14px; border-radius:8px; font-size:12.5px; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px;"></div>

                    <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:10px;">
                        <div style="font-size:13px; color:#334155;">
                            Mostrando <strong id="rec_total_muestras_lbl">0</strong> muestra(s) en tabla.
                            <span style="color:#1F3864; font-weight:600;">Reven. (cm), Edad (Días) y Compactación (%) se calculan automáticamente.</span>
                        </div>
                        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                            <button type="button" id="rec_btn_toggle_ver_previas" onclick="toggleMostrarCompletadasEnTabRecepcion()" class="rtfm13-mini-btn" style="display:none;">
                                <i class="fa-solid fa-eye"></i> <span id="rec_lbl_toggle_ver_previas">Ver también completadas</span>
                            </button>
                            <button type="button" id="rec_btn_copiar_fila1" onclick="copiarFilaUnoDatosRecepcion()" class="rtfm13-mini-btn" style="height:32px; padding:4px 12px; font-size:12.5px;">
                                <i class="fa-solid fa-copy"></i> Copiar Fila 1 a las pendientes
                            </button>
                        </div>
                    </div>

                    <!-- Barra rápida exclusiva para Fecha de Fabricación (solo afecta esa columna; respeta Edades y demás campos) -->
                    <div id="rec_fecha_fab_rapida_bar" style="display:none; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; margin-bottom:10px; padding:9px 12px; background:#EEF2F9; border:1px solid #C7D4EA; border-radius:8px;">
                        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                            <span style="font-size:12.5px; font-weight:700; color:#1F3864; white-space:nowrap;">
                                <i class="fa-regular fa-calendar-check me-1"></i> Fecha de Fabricación rápida:
                            </span>
                            <input type="date" id="rec_fecha_fab_masiva" class="rtfm13-input"
                                   style="height:34px; width:155px; font-size:13px; padding:4px 8px; background:#ffffff;"
                                   title="Elija una fecha para aplicarla en lote solo a la columna Fecha de Fabricación">
                            <button type="button" onclick="establecerFechaFabRapidaAtajo(0)" class="rtfm13-mini-btn" style="height:32px; padding:3px 10px; font-size:12px;" title="Colocar fecha de hoy">Hoy</button>
                            <button type="button" onclick="establecerFechaFabRapidaAtajo(-1)" class="rtfm13-mini-btn" style="height:32px; padding:3px 10px; font-size:12px;" title="Colocar fecha de ayer">Ayer</button>
                        </div>
                        <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                            <button type="button" id="rec_btn_fab_todas" onclick="aplicarFechaFabricacionMasiva('todas')" class="rtfm13-mini-btn primary" style="height:32px; padding:4px 11px; font-size:12px;" title="Aplicar solo a Fecha de Fabricación en todas las filas visibles (sin tocar Edades)">
                                <i class="fa-solid fa-wand-magic-sparkles"></i> Aplicar a todas
                            </button>
                            <button type="button" id="rec_btn_fab_vacias" onclick="aplicarFechaFabricacionMasiva('vacias')" class="rtfm13-mini-btn" style="height:32px; padding:4px 11px; font-size:12px;" title="Aplicar solo a las filas cuya Fecha de Fabricación esté vacía">
                                <i class="fa-regular fa-calendar-plus"></i> Solo vacías
                            </button>
                            <button type="button" id="rec_btn_fab_sel" onclick="aplicarFechaFabricacionMasiva('seleccionadas')" class="rtfm13-mini-btn" style="height:32px; padding:4px 11px; font-size:12px; display:none; border-color:#1F3864; color:#1F3864; background:#ffffff;" title="Aplicar solo a las filas marcadas (use Shift+Clic para seleccionar un rango)">
                                <i class="fa-solid fa-check-double"></i> A seleccionadas (<span id="rec_fab_sel_count">0</span>)
                            </button>
                            <button type="button" id="rec_btn_fab_limpiar_sel" onclick="limpiarSeleccionFilasFechaFab()" class="rtfm13-mini-btn" style="height:32px; padding:4px 9px; font-size:11.5px; display:none;" title="Quitar selección de filas">
                                Limpiar sel.
                            </button>
                        </div>
                    </div>

                    <!-- Barra interactiva de Asteriscos por columna (* o **) para Atención al Cliente -->
                    <div id="rec_barra_asteriscos_columnas" style="display:none; flex-direction:column; gap:7px; margin-bottom:10px; padding:9px 12px; background:#f8fafc; border:1px solid #cbd5e1; border-radius:8px;">
                        <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap;">
                            <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap; font-size:12.5px; color:#1e293b;">
                                <span style="font-weight:700; color:#1F3864; white-space:nowrap;">
                                    <i class="fa-solid fa-asterisk me-1"></i> Asteriscos por columna:
                                </span>
                                <span id="rec_ast_sel_info" style="color:#475569;">
                                    Haz clic en cualquier encabezado de columna (Recepción o Técnico) para seleccionarla completa y elegir <strong>*</strong> o <strong>**</strong>.
                                </span>
                            </div>
                            <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                                <button type="button" id="rec_btn_ast_ninguno" disabled onclick="aplicarAsteriscoColumnasRec('')" class="rtfm13-mini-btn" style="height:31px; padding:3px 10px; font-size:12px;" title="Quitar asteriscos de las columnas seleccionadas">
                                    Sin *
                                </button>
                                <button type="button" id="rec_btn_ast_uno" disabled onclick="aplicarAsteriscoColumnasRec('*')" class="rtfm13-mini-btn" style="height:31px; padding:3px 10px; font-size:12px; border-color:#2563eb; color:#1d4ed8; font-weight:700;" title="1 asterisco (*): Fuera del alcance de acreditación">
                                    * (1 asterisco)
                                </button>
                                <button type="button" id="rec_btn_ast_dos" disabled onclick="aplicarAsteriscoColumnasRec('**')" class="rtfm13-mini-btn primary" style="height:31px; padding:3px 10px; font-size:12px; font-weight:700;" title="2 asteriscos (**): Información proporcionada por el cliente">
                                    ** (2 asteriscos)
                                </button>
                                <button type="button" id="rec_btn_ast_limpiar" onclick="limpiarSeleccionColumnasRec()" class="rtfm13-mini-btn" style="height:31px; padding:3px 9px; font-size:11.5px; display:none;">
                                    Deseleccionar
                                </button>
                                <span id="rec_ast_status" style="font-size:11.5px; font-weight:700; color:#047857;"></span>
                            </div>
                        </div>
                        <div id="rec_ast_chips_wrap" style="display:none; align-items:center; gap:6px; flex-wrap:wrap; font-size:11.5px;">
                            <span style="color:#64748b; font-weight:600;">Columnas marcadas:</span>
                            <div id="rec_ast_chips_list" style="display:inline-flex; align-items:center; gap:6px; flex-wrap:wrap;"></div>
                        </div>
                    </div>

                    <style>
                        #rec_tabla_muestras th.rec-col-ast-th {
                            cursor: pointer;
                            user-select: none;
                            transition: background-color 0.12s ease, box-shadow 0.12s ease;
                        }
                        #rec_tabla_muestras th.rec-col-ast-th:hover {
                            background: #e2e8f0 !important;
                        }
                        #rec_tabla_muestras th.rec-col-tec-th {
                            background: #eff6ff;
                            color: #1e3a8a;
                        }
                        #rec_tabla_muestras th.rec-col-ast-selected {
                            background: #dbeafe !important;
                            box-shadow: inset 0 2px 0 #1d4ed8, inset 0 -2px 0 #1d4ed8;
                        }
                        #rec_tabla_muestras td.rec-col-ast-selected {
                            background: #eff6ff !important;
                        }
                        #rec_tabla_muestras td.rec-col-tec-td {
                            background: #f8fafc;
                        }
                        #rec_tabla_muestras .rec-campo-tecnico-ro {
                            background: #eff6ff !important;
                            border: 1px dashed #93c5fd !important;
                            color: #1e3a8a !important;
                            cursor: not-allowed !important;
                            font-weight: 600;
                            text-align: center;
                        }
                    </style>

                    <div class="rec-table-container">
                        <table id="rec_tabla_muestras">
                            <thead id="rec_thead_muestras"></thead>
                            <tbody id="rec_tbody_muestras"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Barra de confirmación explícita cuando hay muestras llenas y otras en blanco -->
        <div id="rec_confirm_parcial_bar" style="display:none; padding:12px 24px; background:#fffbeb; border-top:1.5px solid #f59e0b; flex-shrink:0;">
            <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap;">
                <div style="flex:1; min-width:260px;">
                    <div id="rec_confirm_parcial_texto" style="font-size:13px; font-weight:700; color:#92400e;"></div>
                    <div id="rec_confirm_parcial_codigos" style="font-size:11.5px; color:#78350f; margin-top:3px;"></div>
                </div>
                <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                    <button type="button" onclick="ocultarConfirmacionParcialRecepcion()" class="rtfm13-btn-action rtfm13-btn-cancel" style="min-height:36px; padding:6px 12px; font-size:12.5px;">
                        Seguir editando
                    </button>
                    <button type="button" id="rec_btn_confirmar_envio_parcial" onclick="confirmarEnvioParcialRecepcion()" class="rtfm13-btn-action rtfm13-btn-submit" style="min-height:36px; padding:6px 14px; font-size:12.5px; background:#d97706; border-color:#b45309;">
                        <i class="fa-solid fa-paper-plane"></i> Sí, enviar solo las llenas a Operaciones
                    </button>
                </div>
            </div>
        </div>

        <div style="padding:12px 24px; background:#ffffff; border-top:1px solid #e2e8f0; display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; flex-shrink:0;">
            <div id="rec_feedback_msg" style="font-size:13px; font-weight:600; color:#475569;"></div>
            <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                <button type="button" onclick="cerrarModalDatosRecepcion()" class="rtfm13-btn-action rtfm13-btn-cancel">
                    Cerrar
                </button>
                <button type="button" id="rec_btn_reabrir" onclick="reabrirRecepcionModal()" class="rtfm13-btn-action rtfm13-btn-cancel" style="border-color:#b45309; color:#b45309; display:none;">
                    <i class="fa-solid fa-unlock-keyhole"></i> Reabrir Recepción
                </button>
                <button type="button" id="rec_btn_guardar" onclick="guardarDatosRecepcionModal(false)" class="rtfm13-btn-action rtfm13-btn-draft">
                    <i class="fa-solid fa-floppy-disk"></i> Guardar Datos y Programar en Lab
                </button>
                <button type="button" id="rec_btn_completar" onclick="guardarDatosRecepcionModal('enviar_revision')" class="rtfm13-btn-action rtfm13-btn-submit">
                    <i class="fa-solid fa-paper-plane"></i> Guardar y Enviar a Revisión Final (Operaciones)
                </button>
            </div>
        </div>
    </div>
</div>


<!-- MODAL CYCSA-RT-FM-40 B EN LÍNEA ASOCIADO A RT-FM-13 -->
<?php require dirname(__DIR__, 2) . '/HojasServicio/Vistas/partials/modal_ampliar_periodo_productos.php'; ?>
<div id="modalFm40B" class="modal-overlay" style="display:none; z-index:1060; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(15,23,42,0.72); backdrop-filter:blur(4px); align-items:center; justify-content:center; padding:16px;">
    <div style="background:#fff; width:100%; max-width:1100px; max-height:92vh; border-radius:14px; display:flex; flex-direction:column; overflow:hidden; box-shadow:0 25px 50px -12px rgba(0,0,0,0.35);">
        <div style="background:#ffffff; color:#111827; border-bottom:1px solid #E5E7EB; padding:16px 22px; display:flex; justify-content:space-between; align-items:center;">
            <div style="display:flex; align-items:center; gap:12px;">
                <span style="width:38px; height:38px; border-radius:8px; background:#EEF1F7; color:#1F3864; display:flex; align-items:center; justify-content:center; font-size:16px;">
                    <i class="fa-solid fa-clipboard-check"></i>
                </span>
                <div>
                    <div style="font-size:16px; font-weight:600; color:#111827;">
                        CYCSA-RT-FM-40 B · Lista de Chequeo de Muestreo
                    </div>
                    <div id="fm40b_subtitulo" style="font-size:13px; color:#6B7280; font-weight:400;">
                        Asociado a hoja RT-FM-13 dentro de la Orden de Servicio
                    </div>
                </div>
            </div>
            <div style="display:flex; align-items:center; gap:10px;">
                <span id="fm40b_badge_estado" class="cy-pill cy-pill-warn">
                    Pendiente
                </span>
                <button type="button" onclick="cerrarModalFm40B()" style="background:#FFFFFF; border:1px solid #E5E7EB; color:#6B7280; width:34px; height:34px; border-radius:8px; cursor:pointer; font-size:15px;">
                    <i class="fa-solid fa-times"></i>
                </button>
            </div>
        </div>

        <form id="formFm40BModal" style="flex:1; overflow-y:auto; padding:20px 24px; background:#f8fafc;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? $csrfToken), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="id_os" id="fm40b_id_os" value="">

            <div id="fm40b_loader" style="display:none; text-align:center; padding:36px 20px; color:#0369a1; font-weight:600;">
                <i class="fa-solid fa-spinner fa-spin fa-2x mb-2"></i>
                <div>Cargando datos de CYCSA-RT-FM-40 B...</div>
            </div>

            <div id="fm40b_contenido">
                <!-- Selector de Hoja RT-FM-13 y resumen de la OS -->
                <div style="background:#fff; border:1px solid #cbd5e1; border-left:4px solid #0284c7; border-radius:10px; padding:14px 16px; margin-bottom:16px; display:flex; flex-wrap:wrap; gap:14px; align-items:center; justify-content:space-between;">
                    <div style="flex:1; min-width:260px;">
                        <label for="fm40b_id_hoja_solicitud" style="display:block; font-size:11.5px; font-weight:700; color:#475569; text-transform:uppercase; margin-bottom:5px;">
                            <i class="fa-solid fa-link me-1 text-primary"></i> Hoja RT-FM-13 Asociada
                        </label>
                        <select name="id_hoja_solicitud" id="fm40b_id_hoja_solicitud" onchange="cambiarHojaModalFm40B(this.value)" style="width:100%; padding:8px 11px; border:1px solid #cbd5e1; border-radius:8px; font-size:13px; font-weight:600; color:#0f172a; background:#fff;">
                            <option value="">— Sin hoja RT-FM-13 específica (General O/S) —</option>
                        </select>
                    </div>
                    <div style="min-width:220px; font-size:12.5px; color:#334155;">
                        <div><strong>O/S:</strong> <span id="fm40b_info_os">-</span></div>
                        <div><strong>Cliente:</strong> <span id="fm40b_info_cliente">-</span></div>
                        <div><strong>Proyecto:</strong> <span id="fm40b_info_proyecto">-</span></div>
                    </div>
                </div>

                <!-- Datos logísticos de campo -->
                <div style="background:#fff; border:1px solid #e2e8f0; border-radius:10px; padding:16px; margin-bottom:16px;">
                    <div style="font-size:13px; font-weight:800; color:#0f172a; margin-bottom:12px; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">
                        <i class="fa-solid fa-truck-pickup me-1 text-primary"></i> Datos Logísticos y Personal de Campo
                    </div>
                    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(210px, 1fr)); gap:12px;">
                        <div>
                            <label for="fm40b_fecha_ida" style="display:block; font-size:11.5px; font-weight:700; color:#475569; margin-bottom:4px;">Fecha y Hora Salida</label>
                            <input type="datetime-local" name="fecha_ida" id="fm40b_fecha_ida" style="width:100%; padding:7px 10px; border:1px solid #cbd5e1; border-radius:7px; font-size:12.5px;">
                        </div>
                        <div>
                            <label for="fm40b_fecha_llegada" style="display:block; font-size:11.5px; font-weight:700; color:#475569; margin-bottom:4px;">Fecha y Hora Regreso</label>
                            <input type="datetime-local" name="fecha_llegada" id="fm40b_fecha_llegada" style="width:100%; padding:7px 10px; border:1px solid #cbd5e1; border-radius:7px; font-size:12.5px;">
                        </div>
                        <div>
                            <label for="fm40b_id_tecnico" style="display:block; font-size:11.5px; font-weight:700; color:#475569; margin-bottom:4px;">Técnico Responsable *</label>
                            <select name="id_tecnico" id="fm40b_id_tecnico" required style="width:100%; padding:7px 10px; border:1px solid #cbd5e1; border-radius:7px; font-size:12.5px; background:#fff;">
                                <option value="">— Seleccionar técnico —</option>
                            </select>
                        </div>
                        <div>
                            <label for="fm40b_id_vehiculo" style="display:block; font-size:11.5px; font-weight:700; color:#475569; margin-bottom:4px;">Vehículo Asignado *</label>
                            <select name="id_vehiculo" id="fm40b_id_vehiculo" required style="width:100%; padding:7px 10px; border:1px solid #cbd5e1; border-radius:7px; font-size:12.5px; background:#fff;">
                                <option value="">— Seleccionar vehículo —</option>
                            </select>
                        </div>
                        <div style="grid-column:span 2;">
                            <label for="fm40b_lugar_muestreo" style="display:block; font-size:11.5px; font-weight:700; color:#475569; margin-bottom:4px;">Lugar de Muestreo / Dirección</label>
                            <input type="text" name="lugar_muestreo" id="fm40b_lugar_muestreo" placeholder="Ubicación del frente de trabajo..." style="width:100%; padding:7px 10px; border:1px solid #cbd5e1; border-radius:7px; font-size:12.5px;">
                        </div>
                        <div>
                            <label for="fm40b_num_muestreadores" style="display:block; font-size:11.5px; font-weight:700; color:#475569; margin-bottom:4px;">N° Muestreadores</label>
                            <input type="number" name="num_muestreadores" id="fm40b_num_muestreadores" min="1" value="1" style="width:100%; padding:7px 10px; border:1px solid #cbd5e1; border-radius:7px; font-size:12.5px;">
                        </div>
                        <div>
                            <label for="fm40b_cantidad_muestras_est" style="display:block; font-size:11.5px; font-weight:700; color:#475569; margin-bottom:4px;">Cant. Muestras Estimada</label>
                            <input type="number" name="cantidad_muestras_est" id="fm40b_cantidad_muestras_est" min="1" value="1" style="width:100%; padding:7px 10px; border:1px solid #cbd5e1; border-radius:7px; font-size:12.5px;">
                        </div>
                    </div>
                </div>

                <!-- Botón rápido de chequeo -->
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px; flex-wrap:wrap; gap:8px;">
                    <div style="font-size:12.5px; color:#475569; font-weight:600;">
                        <i class="fa-solid fa-list-check me-1 text-primary"></i> Lista de Chequeo de Salida (Antes) y Regreso (Posterior)
                    </div>
                    <button type="button" onclick="marcarTodoFm40bModal()" class="btn-cycsa btn-cycsa-secondary" style="padding:5px 12px; font-size:12px; min-height:30px;">
                        <i class="fa-solid fa-check-double me-1 text-success"></i> Marcar Todo para Salida
                    </button>
                </div>

                <!-- Tablas de Checklist -->
                <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(430px, 1fr)); gap:14px; margin-bottom:16px;">
                    <!-- Equipos de Seguridad -->
                    <div style="background:#fff; border:1px solid #e2e8f0; border-radius:10px; overflow:hidden;">
                        <div style="background:#0f172a; color:#fff; padding:9px 14px; font-size:12.5px; font-weight:700;">
                            <i class="fa-solid fa-hard-hat me-1"></i> Equipos de Protección y Seguridad
                        </div>
                        <table style="width:100%; border-collapse:collapse; font-size:12px;">
                            <thead>
                                <tr style="background:#f1f5f9; color:#334155;">
                                    <th style="padding:7px 10px; text-align:left; border-bottom:1px solid #e2e8f0;">Elemento</th>
                                    <th style="padding:7px 6px; text-align:center; border-bottom:1px solid #e2e8f0; width:64px;">Cant. A</th>
                                    <th style="padding:7px 6px; text-align:center; border-bottom:1px solid #e2e8f0; width:50px;">Sal.</th>
                                    <th style="padding:7px 6px; text-align:center; border-bottom:1px solid #e2e8f0; width:64px;">Cant. P</th>
                                    <th style="padding:7px 6px; text-align:center; border-bottom:1px solid #e2e8f0; width:50px;">Reg.</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $itemsSeguridadModal = [
                                    'Mascarilla', 'Lentes de Seguridad', 'Casco', 'Chaleco',
                                    'Guantes Nitrilo', 'Botas de Cuero', 'Botas de Hule', 'Tapones de oído',
                                    'Documentos de acceso al lugar', 'Carnet de Seguro', 'Colilla de INSS',
                                    'Cuña de vehículo', 'Cinta luminosa de vehículo'
                                ];
                                foreach ($itemsSeguridadModal as $idxSeg => $labelSeg):
                                    $kSeg = 'seg_' . $idxSeg;
                                ?>
                                <tr style="border-bottom:1px solid #f1f5f9;">
                                    <td style="padding:6px 10px; color:#1e293b; font-weight:500;"><?= htmlspecialchars($labelSeg, ENT_QUOTES, 'UTF-8') ?></td>
                                    <td style="padding:4px 6px; text-align:center;"><input type="text" name="chk[<?= $kSeg ?>_cant_a]" id="fm40b_chk_<?= $kSeg ?>_cant_a" style="width:46px; text-align:center; border:1px solid #cbd5e1; border-radius:4px; padding:2px; font-size:11.5px;"></td>
                                    <td style="padding:4px 6px; text-align:center;"><input type="checkbox" class="fm40b-chk-salida" name="chk[<?= $kSeg ?>_chk_a]" id="fm40b_chk_<?= $kSeg ?>_chk_a" value="1"></td>
                                    <td style="padding:4px 6px; text-align:center;"><input type="text" name="chk[<?= $kSeg ?>_cant_p]" id="fm40b_chk_<?= $kSeg ?>_cant_p" style="width:46px; text-align:center; border:1px solid #cbd5e1; border-radius:4px; padding:2px; font-size:11.5px;"></td>
                                    <td style="padding:4px 6px; text-align:center;"><input type="checkbox" class="fm40b-chk-regreso" name="chk[<?= $kSeg ?>_chk_p]" id="fm40b_chk_<?= $kSeg ?>_chk_p" value="1"></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Equipos y Materiales de Muestreo -->
                    <div style="background:#fff; border:1px solid #e2e8f0; border-radius:10px; overflow:hidden;">
                        <div style="background:#0369a1; color:#fff; padding:9px 14px; font-size:12.5px; font-weight:700;">
                            <i class="fa-solid fa-toolbox me-1"></i> Equipos y Materiales para Toma de Muestras
                        </div>
                        <table style="width:100%; border-collapse:collapse; font-size:12px;">
                            <thead>
                                <tr style="background:#f1f5f9; color:#334155;">
                                    <th style="padding:7px 10px; text-align:left; border-bottom:1px solid #e2e8f0;">Equipo / Material</th>
                                    <th style="padding:7px 6px; text-align:center; border-bottom:1px solid #e2e8f0; width:64px;">Cant. A</th>
                                    <th style="padding:7px 6px; text-align:center; border-bottom:1px solid #e2e8f0; width:50px;">Sal.</th>
                                    <th style="padding:7px 6px; text-align:center; border-bottom:1px solid #e2e8f0; width:64px;">Cant. P</th>
                                    <th style="padding:7px 6px; text-align:center; border-bottom:1px solid #e2e8f0; width:50px;">Reg.</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $itemsMuestrasModal = [
                                    'Densímetro Nuclear', 'Base de parafina', 'Placa guía para pin', 'Mazo de hierro',
                                    'Pin de penetración', 'Mariposa para extraer pin', 'Cargador de densímetro', 'Caja de densímetro',
                                    'Mecate para aseguran caja', 'Dosímetro personal', 'Dosímetro de equipo', 'Conos de seguridad',
                                    'Rótulos de advertencia radiación', 'Hoja de campo', 'Tabla de apoyo', 'Proctor a utilizar'
                                ];
                                foreach ($itemsMuestrasModal as $idxMue => $labelMue):
                                    $kMue = 'mue_' . $idxMue;
                                ?>
                                <tr style="border-bottom:1px solid #f1f5f9;">
                                    <td style="padding:6px 10px; color:#1e293b; font-weight:500;"><?= htmlspecialchars($labelMue, ENT_QUOTES, 'UTF-8') ?></td>
                                    <td style="padding:4px 6px; text-align:center;"><input type="text" name="chk[<?= $kMue ?>_cant_a]" id="fm40b_chk_<?= $kMue ?>_cant_a" style="width:46px; text-align:center; border:1px solid #cbd5e1; border-radius:4px; padding:2px; font-size:11.5px;"></td>
                                    <td style="padding:4px 6px; text-align:center;"><input type="checkbox" class="fm40b-chk-salida" name="chk[<?= $kMue ?>_chk_a]" id="fm40b_chk_<?= $kMue ?>_chk_a" value="1"></td>
                                    <td style="padding:4px 6px; text-align:center;"><input type="text" name="chk[<?= $kMue ?>_cant_p]" id="fm40b_chk_<?= $kMue ?>_cant_p" style="width:46px; text-align:center; border:1px solid #cbd5e1; border-radius:4px; padding:2px; font-size:11.5px;"></td>
                                    <td style="padding:4px 6px; text-align:center;"><input type="checkbox" class="fm40b-chk-regreso" name="chk[<?= $kMue ?>_chk_p]" id="fm40b_chk_<?= $kMue ?>_chk_p" value="1"></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Observaciones de campo -->
                <div style="background:#fff; border:1px solid #e2e8f0; border-radius:10px; padding:14px 16px;">
                    <label for="fm40b_observaciones_campo" style="display:block; font-size:12px; font-weight:700; color:#334155; margin-bottom:6px;">
                        Observaciones de Campo / Cierre 40 B
                    </label>
                    <textarea name="observaciones_campo" id="fm40b_observaciones_campo" rows="2" placeholder="Observaciones del técnico, novedades de equipo o cierre del documento 40 B..." style="width:100%; padding:8px 10px; border:1px solid #cbd5e1; border-radius:7px; font-size:12.5px;"></textarea>
                </div>
            </div>
        </form>

        <div style="padding:14px 22px; background:#f8fafc; border-top:1px solid #e2e8f0; display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap;">
            <div id="fm40b_feedback" style="font-size:12.5px; font-weight:600; color:#475569;"></div>
            <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                <a id="fm40b_btn_imprimir" href="#" target="_blank" class="btn-cycsa btn-cycsa-secondary" style="min-height:38px; display:none; text-decoration:none; align-items:center;">
                    <i class="fa-solid fa-print me-1"></i> Imprimir 40 B
                </a>
                <button type="button" onclick="cerrarModalFm40B()" class="btn-cycsa btn-cycsa-secondary" style="min-height:38px;">
                    Cancelar
                </button>
                <button type="button" id="fm40b_btn_guardar" onclick="guardarFm40bModal('guardar')" class="btn-cycsa btn-cycsa-secondary" style="min-height:38px; border-color:#0284c7; color:#0369a1; font-weight:700;">
                    <i class="fa-solid fa-floppy-disk me-1"></i> Guardar (En Campo)
                </button>
                <button type="button" id="fm40b_btn_cerrar_40b" onclick="guardarFm40bModal('finalizar')" class="btn-cycsa btn-cycsa-primary" style="min-height:38px; background:#059669; border-color:#059669; font-weight:700;">
                    <i class="fa-solid fa-lock me-1"></i> Guardar y Cerrar 40 B (Finalizado)
                </button>
            </div>
        </div>
    </div>
</div>


<!-- MODAL PERÍODO MENSUAL / CONTRATO LARGO EN LÍNEA (Sin perder aprobación) -->
<div id="modalPeriodoContrato" class="modal-overlay" style="display:none; z-index:1065; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(15,23,42,0.72); backdrop-filter:blur(4px); align-items:center; justify-content:center; padding:16px;">
    <div style="background:#fff; width:100%; max-width:920px; max-height:92vh; border-radius:14px; overflow:hidden; box-shadow:0 25px 50px -12px rgba(0,0,0,0.35); display:flex; flex-direction:column;">
        <div style="background:#ffffff; color:#111827; border-bottom:1px solid #E5E7EB; padding:16px 22px; display:flex; justify-content:space-between; align-items:center; flex-shrink:0;">
            <div style="display:flex; align-items:center; gap:12px;">
                <span style="width:38px; height:38px; border-radius:8px; background:#EEF1F7; color:#1F3864; display:flex; align-items:center; justify-content:center; font-size:16px;">
                    <i class="fa-solid fa-calendar-days"></i>
                </span>
                <div>
                    <div style="font-size:16px; font-weight:600; color:#111827;">Período y Productos de la Orden de Servicio</div>
                    <div id="pc_subtitulo" style="font-size:13px; color:#6B7280;">Ajustar período y activar, desactivar o agregar productos cuando sea necesario</div>
                </div>
            </div>
            <button type="button" onclick="cerrarModalPeriodoContrato()" style="background:#FFFFFF; border:1px solid #E5E7EB; color:#6B7280; width:34px; height:34px; border-radius:8px; cursor:pointer; font-size:15px;">
                <i class="fa-solid fa-times"></i>
            </button>
        </div>

        <form id="formPeriodoContratoModal" style="padding:18px 22px; background:#f8fafc; overflow-y:auto; flex:1;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? $csrfToken), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="id_os" id="pc_id_os" value="">

            <div id="pc_alerta_aprobada" style="display:none; background:#ecfdf5; border:1px solid #a7f3d0; color:#065f46; border-radius:8px; padding:10px 12px; font-size:12px; font-weight:600; margin-bottom:14px;">
                <i class="fa-solid fa-shield-check me-1"></i> Esta Orden de Servicio ya está aceptada (<span id="pc_estado_actual_lbl"></span>). Ajustar su período y productos conservará su aprobación intacta y los productos pasarán al flujo normal (RT-FM-13, Recepción, Laboratorio).
            </div>

            <div style="background:#fff; border:1px solid #e2e8f0; border-radius:10px; padding:14px 16px; margin-bottom:14px;">
                <label style="display:flex; align-items:center; gap:10px; cursor:pointer; font-weight:700; color:#0f172a; font-size:13.5px; margin:0;">
                    <input type="checkbox" name="es_multimes" id="pc_es_multimes" value="1" onchange="togglePeriodoContratoTipo(this.checked)" style="width:18px; height:18px; accent-color:#3730a3; cursor:pointer;">
                    <span>Activar como Contrato Largo (Período Mensual / Entregas Continuas)</span>
                </label>
                <div style="font-size:12px; color:#64748b; margin-top:4px; padding-left:28px;">
                    Permite definir cuántos meses durará la orden y en qué fecha finaliza.
                </div>
            </div>

            <div id="pc_campos_multimes" style="background:#fff; border:1px solid #e2e8f0; border-radius:10px; padding:16px; margin-bottom:14px;">
                <div style="font-size:11.5px; font-weight:700; color:#475569; text-transform:uppercase; margin-bottom:8px;">
                    Plazo Rápido (Meses)
                </div>
                <div style="display:flex; gap:6px; flex-wrap:wrap; margin-bottom:14px;">
                    <?php foreach ([1, 2, 3, 6, 9, 12, 18, 24] as $mesOpt): ?>
                        <button type="button" onclick="seleccionarDuracionMesesModal(<?= $mesOpt ?>)" class="btn-cycsa btn-cycsa-secondary pc-mes-pill" data-meses="<?= $mesOpt ?>" style="min-height:30px; padding:4px 10px; font-size:12px;">
                            <?= $mesOpt ?> <?= $mesOpt === 1 ? 'mes' : 'meses' ?>
                        </button>
                    <?php endforeach; ?>
                </div>

                <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(175px, 1fr)); gap:12px;">
                    <div>
                        <label for="pc_duracion_meses" style="display:block; font-size:11.5px; font-weight:700; color:#475569; margin-bottom:4px;">Duración (Meses)</label>
                        <input type="number" name="duracion_meses" id="pc_duracion_meses" min="1" max="120" value="3" onchange="recalcularFechaFinPeriodoModal()" style="width:100%; padding:8px 10px; border:1px solid #cbd5e1; border-radius:7px; font-size:13px; font-weight:700;">
                    </div>
                    <div>
                        <label for="pc_periodicidad" style="display:block; font-size:11.5px; font-weight:700; color:#475569; margin-bottom:4px;">Periodicidad</label>
                        <select name="periodicidad" id="pc_periodicidad" onchange="recalcularResumenPeriodoModal()" style="width:100%; padding:8px 10px; border:1px solid #cbd5e1; border-radius:7px; font-size:13px; background:#fff;">
                            <option value="Mensual">Mensual</option>
                            <option value="Quincenal">Quincenal</option>
                            <option value="Bimestral">Bimestral</option>
                            <option value="Trimestral">Trimestral</option>
                            <option value="Semestral">Semestral</option>
                        </select>
                    </div>
                    <div>
                        <label for="pc_fecha_inicio" style="display:block; font-size:11.5px; font-weight:700; color:#475569; margin-bottom:4px;">Fecha Inicio</label>
                        <input type="date" name="fecha_inicio" id="pc_fecha_inicio" onchange="recalcularFechaFinPeriodoModal()" style="width:100%; padding:8px 10px; border:1px solid #cbd5e1; border-radius:7px; font-size:13px;">
                    </div>
                    <div>
                        <label for="pc_fecha_fin" style="display:block; font-size:11.5px; font-weight:700; color:#475569; margin-bottom:4px;">Termina el (Fecha Fin)</label>
                        <input type="date" name="fecha_fin" id="pc_fecha_fin" onchange="recalcularMesesDesdeFechaFinModal()" style="width:100%; padding:8px 10px; border:1px solid #cbd5e1; border-radius:7px; font-size:13px;">
                    </div>
                </div>

                <div id="pc_resumen_vigencia" style="margin-top:12px; padding:10px 12px; border-radius:8px; background:#eef2ff; border:1px solid #c7d2fe; color:#312e81; font-size:12.5px; font-weight:600;">
                    Seleccione la duración en meses para calcular la fecha de cierre.
                </div>
            </div>

            <!-- GESTIÓN DE PRODUCTOS / ENSAYOS DE LA O/S (COMO EN COTIZACIÓN) -->
            <div id="pc_seccion_productos" style="background:#fff; border:1px solid #e2e8f0; border-radius:10px; padding:16px; margin-bottom:14px;">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; border-bottom:1px solid #f1f5f9; padding-bottom:8px; margin-bottom:12px;">
                    <div style="font-size:13px; font-weight:700; color:#1F3864;">
                        <i class="fa-solid fa-flask-vial me-1"></i> Productos / Ensayos de la Orden de Servicio
                    </div>
                    <span id="pc_productos_contador" style="font-size:11.5px; font-weight:700; color:#475569; background:#f1f5f9; padding:3px 9px; border-radius:12px;">0 productos</span>
                </div>

                <div style="overflow-x:auto; max-height:220px; overflow-y:auto; border:1px solid #e2e8f0; border-radius:8px; margin-bottom:12px;">
                    <table style="width:100%; border-collapse:collapse; font-size:12px;">
                        <thead style="position:sticky; top:0; background:#f1f5f9; z-index:1;">
                            <tr style="color:#334155; font-size:11px; text-transform:uppercase;">
                                <th style="padding:7px 8px; text-align:center; width:34px; border-bottom:1px solid #cbd5e1;">#</th>
                                <th style="padding:7px 8px; text-align:left; border-bottom:1px solid #cbd5e1;">Producto / Ensayo</th>
                                <th style="padding:7px 8px; text-align:center; width:82px; border-bottom:1px solid #cbd5e1;">Unidad</th>
                                <th style="padding:7px 8px; text-align:center; width:88px; border-bottom:1px solid #cbd5e1;">Cant.</th>
                                <th style="padding:7px 8px; text-align:center; width:102px; border-bottom:1px solid #cbd5e1;">Precio Unit.</th>
                                <th style="padding:7px 8px; text-align:center; width:140px; border-bottom:1px solid #cbd5e1;">Estado / Acción</th>
                            </tr>
                        </thead>
                        <tbody id="pc_tbody_existentes">
                            <tr><td colspan="6" style="padding:12px; text-align:center; color:#94a3b8;">Cargando productos...</td></tr>
                        </tbody>
                    </table>
                </div>

                <!-- Agregar nuevo producto del catálogo -->
                <div style="background:#f8fafc; border:1px dashed #94a3b8; border-radius:8px; padding:12px;">
                    <div style="font-size:12px; font-weight:700; color:#0f172a; margin-bottom:8px;">
                        <i class="fa-solid fa-plus-circle text-primary me-1"></i> Agregar Nuevo Producto del Catálogo
                    </div>
                    <div style="display:grid; grid-template-columns:1fr 2fr 82px 104px auto; gap:8px; align-items:end;">
                        <div>
                            <label style="display:block; font-size:11px; font-weight:700; color:#475569; margin-bottom:3px;">Buscar</label>
                            <input type="text" id="pc_filtro_cat" oninput="filtrarCatalogoPeriodoOS(this.value)" onkeydown="if(event.key==='Enter'){event.preventDefault();agregarProductoTemporalPeriodoOS();}" placeholder="Nombre, código o norma..." style="width:100%; padding:6px 8px; border:1px solid #cbd5e1; border-radius:6px; font-size:12px; box-sizing:border-box;">
                        </div>
                        <div>
                            <label style="display:block; font-size:11px; font-weight:700; color:#475569; margin-bottom:3px;">Producto del Catálogo</label>
                            <select id="pc_select_cat" onchange="actualizarPrecioSugeridoPeriodoOS()" style="width:100%; padding:6px 8px; border:1px solid #cbd5e1; border-radius:6px; font-size:12px; background:#fff; box-sizing:border-box;">
                                <option value="">-- Seleccionar producto --</option>
                            </select>
                        </div>
                        <div>
                            <label style="display:block; font-size:11px; font-weight:700; color:#475569; margin-bottom:3px;" title="En servicio mensual, dejar vacío para ∞ o escribir cantidad">Cant.</label>
                            <input type="number" id="pc_nueva_cant" min="0.01" step="any" value="" placeholder="∞" style="width:100%; padding:6px 7px; border:1px solid #cbd5e1; border-radius:6px; font-size:12px; text-align:center; font-weight:700; box-sizing:border-box;">
                        </div>
                        <div>
                            <label style="display:block; font-size:11px; font-weight:700; color:#475569; margin-bottom:3px;">Precio Unit.</label>
                            <input type="number" id="pc_nuevo_precio" min="0" step="0.01" value="0" style="width:100%; padding:6px 7px; border:1px solid #cbd5e1; border-radius:6px; font-size:12px; text-align:right; box-sizing:border-box;">
                        </div>
                        <div>
                            <button type="button" onclick="agregarProductoTemporalPeriodoOS()" style="padding:6px 12px; background:#1F3864; color:#fff; border:none; border-radius:6px; font-size:12px; font-weight:700; cursor:pointer; white-space:nowrap; height:32px;">
                                <i class="fa-solid fa-plus"></i> Agregar
                            </button>
                        </div>
                    </div>

                    <div id="pc_nuevos_wrap" style="display:none; margin-top:10px;">
                        <div style="font-size:11.5px; font-weight:700; color:#047857; margin-bottom:5px;">Productos nuevos que se agregarán al guardar (habilitados de inmediato para RT-FM-13):</div>
                        <table style="width:100%; border-collapse:collapse; font-size:12px; border:1px solid #bbf7d0; background:#fff; border-radius:6px;">
                            <thead>
                                <tr style="background:#f0fdf4; color:#065f46; font-size:11px; text-transform:uppercase;">
                                    <th style="padding:5px 8px; text-align:left;">Producto / Ensayo</th>
                                    <th style="padding:5px 8px; text-align:center; width:82px;">Unidad</th>
                                    <th style="padding:5px 8px; text-align:center; width:75px;">Cant.</th>
                                    <th style="padding:5px 8px; text-align:right; width:95px;">Precio</th>
                                    <th style="padding:5px 8px; text-align:center; width:44px;"></th>
                                </tr>
                            </thead>
                            <tbody id="pc_tbody_nuevos"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </form>

        <div style="padding:14px 22px; background:#f8fafc; border-top:1px solid #e2e8f0; display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; flex-shrink:0;">
            <div id="pc_feedback" style="font-size:12.5px; font-weight:600; color:#475569;"></div>
            <div style="display:flex; gap:8px;">
                <button type="button" onclick="cerrarModalPeriodoContrato()" class="btn-cycsa btn-cycsa-secondary" style="min-height:38px;">
                    Cancelar
                </button>
                <button type="button" id="pc_btn_guardar" onclick="guardarPeriodoContratoModal()" class="btn-cycsa btn-cycsa-primary" style="min-height:38px; background:#3730a3; border-color:#3730a3; font-weight:700;">
                    <i class="fa-solid fa-floppy-disk me-1"></i> Guardar Período y Productos
                </button>
            </div>
        </div>
    </div>
</div>


<!-- MODAL MOTIVO CAMBIO DE PLANTILLA SUGERIDA -->
<div id="modalMotivoCambioPlantilla" class="modal-premium" style="display:none; position:fixed; z-index:10000; left:0; top:0; width:100%; height:100%; overflow:auto; background-color:rgba(0,0,0,0.5);">
    <div class="modal-premium-content" style="width: 440px; max-width:90%; background:white; margin:12% auto; padding:22px; border-radius:12px; box-shadow:0 10px 30px rgba(0,0,0,0.25);">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px; border-bottom:1.5px solid #e2e8f0; padding-bottom:8px;">
            <h5 style="margin:0; font-size:15px; font-weight:700; color:#b45309;"><i class="fa-solid fa-triangle-exclamation me-2"></i>Cambio de Plantilla Sugerida</h5>
            <button type="button" onclick="cancelarCambioPlantillaModal()" style="background:none; border:none; font-size:22px; cursor:pointer;">&times;</button>
        </div>
        <p style="font-size:12.5px; color:#334155; margin-bottom:12px;">
            Ha seleccionado una plantilla distinta a la sugerida por defecto. Según las directrices de trazabilidad <strong>ISO/IEC 17025</strong>, debe registrar el motivo técnico del cambio:
        </p>
        <div class="form-group mb-3">
            <textarea id="txtMotivoCambioModal" class="form-control-cycsa" rows="3" style="font-size:12.5px; width:100%;" placeholder="Ej: Cliente solicitó variante con columna de tamiz 1 1/4..."></textarea>
            <div id="errMotivoCambio" class="text-danger small mt-1" style="display:none; font-size:11px; color:#dc2626;">El motivo debe tener al menos 10 caracteres.</div>
        </div>
        <div style="display:flex; justify-content:flex-end; gap:8px;">
            <button type="button" class="btn-cycsa btn-cycsa-secondary" onclick="cancelarCambioPlantillaModal()">Cancelar</button>
            <button type="button" class="btn-cycsa btn-cycsa-primary" onclick="confirmarCambioPlantillaModal()">Confirmar Cambio</button>
        </div>
    </div>
</div>

<!-- MODAL VISTA PREVIA PLANTILLA DE ENSAYO (READ ONLY) -->
<div id="modalVerPlantillaReadOnly" class="modal-premium" style="display:none; position:fixed; z-index:10001; left:0; top:0; width:100%; height:100%; overflow:auto; background-color:rgba(0,0,0,0.6); backdrop-filter:blur(3px);">
    <div class="modal-premium-content" style="width: 1000px; max-width:95%; max-height:90vh; background:white; margin:2% auto; padding:22px; border-radius:12px; box-shadow:0 15px 40px rgba(0,0,0,0.3); display:flex; flex-direction:column;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px; border-bottom:1.5px solid #e2e8f0; padding-bottom:10px;">
            <h5 style="margin:0; font-size:16px; font-weight:800; color:var(--cycsa-azul, #103487); font-family:'Outfit';">
                <i class="fa-solid fa-eye me-2"></i>Maqueta y Formato de Plantilla de Ensayo (ISO/IEC 17025)
            </h5>
            <button type="button" onclick="cerrarVerPlantillaReadOnly()" style="background:none; border:none; font-size:24px; cursor:pointer;">&times;</button>
        </div>
        <div id="contenidoVerPlantillaReadOnly" style="overflow-y:auto; flex:1;">
            <div style="text-align:center; padding:40px;"><i class="fa-solid fa-spinner fa-spin fa-2x text-primary"></i></div>
        </div>
        <div style="display:flex; justify-content:flex-end; border-top:1px solid #e2e8f0; padding-top:10px; margin-top:10px;">
            <button type="button" class="btn-cycsa btn-cycsa-secondary" onclick="cerrarVerPlantillaReadOnly()">Cerrar Vista Previa</button>
        </div>
    </div>
</div>

<!-- =========================================================================
     MODAL DE REVISIÓN Y DECISIÓN DE SUPERVISOR
     ========================================================================= -->
<div id="modalRevision" class="modal-premium">
    <div class="modal-premium-content" style="max-width: 600px;">
        <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:2px solid #e2e8f0; padding-bottom:12px; margin-bottom:18px;">
            <h3 style="margin:0; font-family:'Outfit'; font-size:18px; color:#0f172a;">
                <i class="fa-solid fa-clipboard-check" style="color:var(--cycsa-azul);"></i> Revisión Técnica de Supervisor
            </h3>
            <button onclick="cerrarModalRevision()" class="btn-cerrar" style="font-size:24px; border:none; background:none; cursor:pointer; color:#64748b;">&times;</button>
        </div>

        <form method="POST" action="/Cycsa/publico/hojas-servicio/procesar-revision" id="form-revision-os">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <input type="hidden" name="id_os" id="rev_id_os">
            <input type="hidden" name="estado" id="rev_nuevo_estado">

            <p style="font-size:13.5px; color:#475569; margin-bottom:15px;">
                Orden de Servicio: <strong id="rev_codigo_os" style="color:var(--cycsa-azul); font-family:monospace;"></strong>
            </p>

            <div id="wrapper-observacion" style="display:none; margin-bottom:15px;">
                <label style="font-size:12px; font-weight:700; color:#dc2626; display:block; margin-bottom:4px;">Motivo de la Observación (Se notificará al emisor):</label>
                <textarea name="motivo_observacion" id="rev_motivo" class="form-control-cycsa" rows="3" placeholder="Detalle las correcciones que debe realizar el emisor..."></textarea>
            </div>

            <div style="display:flex; justify-content:flex-end; gap:10px;">
                <button type="button" class="btn-cycsa btn-cycsa-secondary" onclick="cerrarModalRevision()">Cancelar</button>
                <button type="button" class="btn-cycsa btn-cycsa-danger" id="btn-observar-os" onclick="mostrarCampoObservacion()">
                    <i class="fa-solid fa-xmark"></i> Observar Hoja
                </button>
                <button type="button" class="btn-cycsa btn-cycsa-success" id="btn-aprobar-os" onclick="ejecutarAprobacionOS()">
                    <i class="fa-solid fa-check"></i> Aprobar Hoja RT-FM-13
                </button>
            </div>
        </form>
    </div>
</div>

<!-- =========================================================================
     MODAL DE APROBACIÓN DE ORDEN DE SERVICIO (PASO OBLIGATORIO PREVIO A RT-FM-13)
     ========================================================================= -->
<div id="modalAprobarOS" class="modal-premium" style="display:none; z-index:10000; align-items:center; justify-content:center;">
    <div class="modal-premium-content" style="max-width: 550px; border-radius: 12px; padding: 25px 30px; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.2); background:white;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; border-bottom: 2px solid #f1f5f9; padding-bottom: 12px;">
            <div style="font-family: 'Outfit', sans-serif; font-size: 18px; font-weight: 700; color: #0f172a; display:flex; align-items:center; gap:8px;">
                <i class="fa-solid fa-clipboard-check" style="color: #059669;"></i> Aprobación Formal de Orden de Servicio
            </div>
            <button type="button" onclick="cerrarModalAprobarOS()" style="background: none; border: none; font-size: 24px; color: #94a3b8; cursor: pointer; line-height: 1;">&times;</button>
        </div>

        <form method="POST" action="/Cycsa/publico/ordenes-servicio/aprobar" id="form-aprobar-os">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <input type="hidden" name="id_os" id="aprobar_os_id" value="0">

            <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:12px 15px; margin-bottom:15px; font-size:13px; color:#334155;">
                <div style="margin-bottom:6px;"><strong style="color:#0f172a;">Orden de Servicio:</strong> <span id="aprobar_os_codigo" style="font-family:monospace; font-weight:700; color:var(--cycsa-azul);">OS-2026-XXXX</span></div>
                <div style="margin-bottom:6px;"><strong style="color:#0f172a;">Cliente:</strong> <span id="aprobar_os_cliente">--</span></div>
                <div><strong style="color:#0f172a;">Proyecto:</strong> <span id="aprobar_os_proyecto">--</span></div>
            </div>

            <div style="background:#ecfdf5; border:1px solid #a7f3d0; border-radius:8px; padding:12px 15px; margin-bottom:14px; font-size:13px; color:#065f46; line-height:1.5;">
                <i class="fa-solid fa-circle-info" style="margin-right:4px;"></i>
                Al aprobar formalmente esta Orden de Servicio, el equipo técnico y de laboratorio quedará habilitado para registrar las <strong>Hojas de Solicitud CYCSA-RT-FM-13</strong> y proceder con la recepción o muestreo de especímenes.
            </div>

            <div style="margin-bottom:16px;">
                <div style="font-size:12px; font-weight:700; color:#0f172a; margin-bottom:6px;">Ensayos habilitados para recepción</div>
                <p style="font-size:12px; color:#64748b; margin:0 0 8px 0;">Todos vienen marcados. Desmarque los que no se ejecutarán en esta O/S. La selección queda fija al aprobar y exige al menos un ensayo.</p>
                <div id="aprobar_os_ensayos" style="max-height:220px; overflow-y:auto; border:1px solid #e2e8f0; border-radius:8px; padding:8px 10px; background:#fff;"></div>
            </div>

            <div style="display:flex; justify-content:flex-end; gap:10px;">
                <button type="button" onclick="cerrarModalAprobarOS()" class="btn-cycsa btn-cycsa-secondary">
                    Cancelar
                </button>
                <button type="submit" class="btn-cycsa btn-cycsa-primary" style="background:#059669;">
                    <i class="fa-solid fa-check-double"></i> Confirmar y Aprobar O/S
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL ELECCIÓN DE MUESTREO VS INGRESO DIRECTO -->
<div id="modalDecisionMuestreoGlobal" class="modal-premium" style="display:none; z-index:10000; align-items:center; justify-content:center;">
    <div class="modal-premium-content" style="max-width: 740px; border-radius: 14px; padding: 28px 32px; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25); background:white;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; border-bottom: 2px solid #f1f5f9; padding-bottom: 12px;">
            <div style="font-family: 'Outfit', sans-serif; font-size: 19px; font-weight: 700; color: #0f172a; display:flex; align-items:center; gap:10px;">
                <i class="fa-solid fa-circle-question" style="color: var(--cycsa-azul);"></i> <span id="decision_titulo_modal">¿Cómo se Realizará el Muestreo de esta Hoja RT-FM-13?</span>
            </div>
            <button type="button" onclick="cerrarModalDecisionMuestreo()" style="background: none; border: none; font-size: 26px; color: #94a3b8; cursor: pointer; line-height: 1;">&times;</button>
        </div>

        <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:12px 16px; margin-bottom:20px;">
            <span style="font-size:11.5px; text-transform:uppercase; color:#64748b; font-weight:700; display:block; letter-spacing:0.5px;">Orden de Servicio:</span>
            <div id="decision_codigo_os" style="font-size:16.5px; font-weight:700; color:var(--cycsa-azul); font-family:monospace; margin-top:2px;">OS-2026-XXXX</div>
            <div id="decision_subtitulo_entrega" style="font-size:12.5px; color:#64748b; margin-top:4px;"></div>
        </div>

        <p style="font-size: 14px; color: #475569; margin-bottom: 20px; line-height: 1.5;">
            Seleccione la modalidad de recepción o muestreo para esta Hoja de Solicitud de Servicio (CYCSA-RT-FM-13):
        </p>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 18px; margin-bottom: 22px;">
            
            <!-- OPCIÓN 1: MUESTREO DIRECTO (LABORATORIO CENTRAL - PREFIJO MS) -->
            <div style="border: 2px solid #cbd5e1; border-radius: 12px; padding: 22px; display: flex; flex-direction: column; justify-content: space-between; background: white; transition: all 0.2s;" onmouseover="this.style.borderColor='#10b981'; this.style.boxShadow='0 6px 18px rgba(16,185,129,0.12)';" onmouseout="this.style.borderColor='#cbd5e1'; this.style.boxShadow='none';">
                <div>
                    <div style="width: 48px; height: 48px; border-radius: 10px; background: #ecfdf5; color: #059669; display: flex; align-items: center; justify-content: center; font-size: 22px; margin-bottom: 14px;">
                        <i class="fa-solid fa-flask"></i>
                    </div>
                    <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:8px;">
                        <h4 style="margin: 0; font-size: 16px; font-weight: 700; color: #0f172a;">Muestreo Directo</h4>
                        <span class="badge" style="background:#d1fae5; color:#065f46; font-family:monospace; font-weight:700; font-size:12px; padding: 4px 8px;">Prefijo MS</span>
                    </div>
                    <p style="font-size: 13px; color: #64748b; line-height: 1.5; margin: 0 0 20px 0;">
                        Los especímenes fueron entregados directamente por el cliente en el Laboratorio Central de CYCSA (sin requerir salida técnica a obra).
                    </p>
                </div>
                <div>
                    <button type="button" class="btn-cycsa btn-cycsa-success" style="width: 100%; min-height: 42px; font-size: 13.5px; font-weight: 700; display:flex; align-items:center; justify-content:center; gap:8px;" onclick="confirmarDecisionMuestreo('directo')">
                        <i class="fa-solid fa-file-circle-plus"></i> Abrir RT-FM-13 (Directo - MS)
                    </button>
                </div>
            </div>

            <!-- OPCIÓN 2: SE ENVÍA A CAMPO (MUESTREO EN OBRA - PREFIJO MC) -->
            <div style="border: 2px solid #cbd5e1; border-radius: 12px; padding: 22px; display: flex; flex-direction: column; justify-content: space-between; background: white; transition: all 0.2s;" onmouseover="this.style.borderColor='var(--cycsa-azul)'; this.style.boxShadow='0 6px 18px rgba(16,52,135,0.12)';" onmouseout="this.style.borderColor='#cbd5e1'; this.style.boxShadow='none';">
                <div>
                    <div style="width: 48px; height: 48px; border-radius: 10px; background: #eff6ff; color: var(--cycsa-azul); display: flex; align-items: center; justify-content: center; font-size: 22px; margin-bottom: 14px;">
                        <i class="fa-solid fa-truck-pickup"></i>
                    </div>
                    <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:8px;">
                        <h4 style="margin: 0; font-size: 16px; font-weight: 700; color: #0f172a;">Se envía a campo</h4>
                        <span class="badge" style="background:#e0f2fe; color:#0369a1; font-family:monospace; font-weight:700; font-size:12px; padding: 4px 8px;">Prefijo MC</span>
                    </div>
                    <p style="font-size: 13px; color: #64748b; line-height: 1.5; margin: 0 0 20px 0;">
                        El personal técnico de CYCSA sale a obra a tomar las muestras. Abre el <strong>formulario para asignar técnico, vehículo, fechas y la Lista de Chequeo CYCSA-RT-FM-40 B</strong>.
                    </p>
                </div>
                <div style="display:flex; flex-direction:column; gap:10px;">
                    <button type="button" class="btn-cycsa btn-cycsa-primary" style="width: 100%; min-height: 42px; font-size: 13.5px; font-weight: 700; display:flex; align-items:center; justify-content:center; gap:8px;" onclick="confirmarDecisionMuestreo('logistica')">
                        <i class="fa-solid fa-truck-pickup"></i> Asignar Técnicos y FM-40 B
                    </button>
                    <div id="btn_opcion_logistica_campo" style="text-align:center;">
                        <button type="button" class="btn btn-outline-primary" style="width: 100%; min-height: 36px; font-size: 12.5px; font-weight: 600; display: inline-flex; align-items: center; justify-content: center; gap: 6px;" onclick="confirmarDecisionMuestreo('campo')" title="Si las muestras ya fueron tomadas y solo desea registrar la RT-FM-13">
                            <i class="fa-solid fa-file-signature"></i> O abrir RT-FM-13 directo (Prefijo MC)
                        </button>
                    </div>
                </div>
            </div>

        </div>

        <div style="display: flex; justify-content: flex-end;">
            <button type="button" onclick="cerrarModalDecisionMuestreo()" style="background: #f1f5f9; border: 1px solid #cbd5e1; color: #475569; padding: 9px 22px; border-radius: 6px; font-size: 13.5px; font-weight: 600; cursor: pointer; min-height:38px;">
                Cancelar
            </button>
        </div>
    </div>
</div>

<script>
    // =========================================================================
    // 0. APROBACIÓN DE ORDEN DE SERVICIO (PASO PREVIO OBLIGATORIO)
    // =========================================================================
    function abrirModalAprobarOS(idOS, codigoOS, cliente, proyecto, btn) {
        document.getElementById('aprobar_os_id').value = idOS;
        document.getElementById('aprobar_os_codigo').innerText = codigoOS;
        document.getElementById('aprobar_os_cliente').innerText = cliente || '--';
        document.getElementById('aprobar_os_proyecto').innerText = proyecto || '--';
        const cont = document.getElementById('aprobar_os_ensayos');
        if (cont) {
            cont.innerHTML = '';
            let ensayos = [];
            try {
                ensayos = JSON.parse((btn && btn.getAttribute('data-ensayos')) || '[]');
            } catch (e) {
                ensayos = [];
            }
            if (!Array.isArray(ensayos) || ensayos.length === 0) {
                const aviso = document.createElement('div');
                aviso.style.cssText = 'color:#b45309; font-size:12.5px; padding:6px 2px;';
                aviso.textContent = 'Esta O/S no tiene ensayos en la cotización. No se puede aprobar sin al menos un ensayo.';
                cont.appendChild(aviso);
            } else {
                ensayos.forEach(function (ens) {
                    const etiqueta = document.createElement('label');
                    etiqueta.style.cssText = 'display:flex; align-items:flex-start; gap:8px; padding:6px 2px; border-bottom:1px solid #f1f5f9; font-size:13px; color:#0f172a; cursor:pointer;';
                    const chk = document.createElement('input');
                    chk.type = 'checkbox';
                    chk.name = 'ensayos_permitidos[]';
                    chk.value = String(ens.id);
                    chk.checked = true;
                    chk.style.marginTop = '3px';
                    const texto = document.createElement('span');
                    const nombre = ens.nombre || 'Ensayo';
                    const extra = [ens.codigo, ens.norma].filter(Boolean).join(' · ');
                    texto.textContent = extra ? (nombre + ' (' + extra + ')') : nombre;
                    etiqueta.appendChild(chk);
                    etiqueta.appendChild(texto);
                    cont.appendChild(etiqueta);
                });
            }
        }
        const m = document.getElementById('modalAprobarOS');
        if (m) m.style.display = 'flex';
    }

    document.getElementById('form-aprobar-os')?.addEventListener('submit', function (ev) {
        const checks = this.querySelectorAll('input[name="ensayos_permitidos[]"]');
        const alguno = Array.prototype.some.call(checks, function (chk) { return chk.checked; });
        if (!checks.length || !alguno) {
            ev.preventDefault();
            alert('Seleccione al menos un ensayo para habilitar en la Orden de Servicio.');
        }
    });

    function cerrarModalAprobarOS() {
        const m = document.getElementById('modalAprobarOS');
        if (m) m.style.display = 'none';
    }

    // Variables de control para el modal de decisión
    let decisionOSId = null;
    let decisionOSCodigo = '';
    let esSegundaHojaDecision = false;

    function cerrarModalDecisionMuestreo() {
        const m = document.getElementById('modalDecisionMuestreoGlobal');
        if (m) m.style.display = 'none';
    }

    function abrirModalDecisionMuestreo(idOS, codigoOS, esSegundaHoja = false) {
        decisionOSId = idOS;
        decisionOSCodigo = codigoOS;
        esSegundaHojaDecision = !!esSegundaHoja;
        const lbl = document.getElementById('decision_codigo_os');
        if (lbl) lbl.innerText = codigoOS;
        const sub = document.getElementById('decision_subtitulo_entrega');
        if (sub) {
            sub.innerText = esSegundaHoja ? 'Añadiendo una nueva hoja de solicitud (entrega adicional) a esta O/S.' : 'Configuración de ingreso para la Hoja de Solicitud.';
        }
        const m = document.getElementById('modalDecisionMuestreoGlobal');
        if (m) m.style.display = 'flex';
    }

    function confirmarDecisionMuestreo(tipo) {
        if (!decisionOSId) return;
        const idOS = decisionOSId;
        const codigoOS = decisionOSCodigo;
        const esSegunda = esSegundaHojaDecision;
        cerrarModalDecisionMuestreo();

        const csrfVal = document.querySelector('input[name="csrf_token"]')?.value || '<?= $_SESSION['csrf_token'] ?? '' ?>';

        if (tipo === 'logistica') {
            fetch('/Cycsa/publico/ordenes-servicio/marcar-requiere-muestreo', {
                method: 'POST',
                headers: { 
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-CSRF-TOKEN': csrfVal
                },
                body: 'id_os=' + encodeURIComponent(idOS) + '&csrf_token=' + encodeURIComponent(csrfVal)
            }).finally(() => {
                window.location.href = '/Cycsa/publico/ordenes-servicio/programar-muestreo?id=' + encodeURIComponent(idOS);
            });
            return;
        }

        const prefijo = (tipo === 'campo') ? 'MC' : 'MS';

        if (tipo === 'directo') {
            fetch('/Cycsa/publico/ordenes-servicio/marcar-ingreso-directo', {
                method: 'POST',
                headers: { 
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-CSRF-TOKEN': csrfVal
                },
                body: 'id_os=' + encodeURIComponent(idOS) + '&csrf_token=' + encodeURIComponent(csrfVal)
            }).catch(console.error);

            // Actualizar botones en el DOM
            const btns = document.querySelectorAll(`button[data-id-os="${idOS}"]`);
            btns.forEach(b => b.setAttribute('data-estado-muestreo', 'no_aplica'));
        } else if (tipo === 'campo') {
            fetch('/Cycsa/publico/ordenes-servicio/marcar-requiere-muestreo', {
                method: 'POST',
                headers: { 
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-CSRF-TOKEN': csrfVal
                },
                body: 'id_os=' + encodeURIComponent(idOS) + '&csrf_token=' + encodeURIComponent(csrfVal)
            }).catch(console.error);

            // Actualizar botones en el DOM
            const btns = document.querySelectorAll(`button[data-id-os="${idOS}"]`);
            btns.forEach(b => b.setAttribute('data-estado-muestreo', 'pendiente_programar'));
        }

        // Abrir siempre la Hoja RT-FM-13 con el prefijo seleccionado
        abrirModalHojaSolicitud(idOS, codigoOS, 0, true, prefijo);
    }

    // =========================================================================
    // 1. PANTALLA COMPLETA DE DETALLES Y OPCIONES DE LA ORDEN DE SERVICIO
    // =========================================================================
    const MODO_VISTA_UNICA_OS = <?= $modoVistaUnicaOS ? 'true' : 'false' ?>;

    function abrirModalOpcionesOS(idOS) {
        if (!MODO_VISTA_UNICA_OS && !window.__FORZAR_MODAL_OS_LEGACY__) {
            window.location.href = '/Cycsa/publico/ordenes-servicio/ver?id=' + encodeURIComponent(idOS);
            return;
        }
        const tpl = document.getElementById('os-panel-tpl-' + idOS);
        const modal = document.getElementById('modalOpcionesOS');
        const body = document.getElementById('modalOpcionesOSBody');
        if (!tpl || !modal || !body) return;

        const codigo = tpl.getAttribute('data-codigo') || ('O/S #' + idOS);
        const version = tpl.getAttribute('data-version') || 'v1';
        const cliente = tpl.getAttribute('data-cliente') || '';
        const proyecto = tpl.getAttribute('data-proyecto') || '';
        const estado = tpl.getAttribute('data-estado') || '';

        const elTitulo = document.getElementById('modalOpcionesOSTitulo');
        const elVer = document.getElementById('modalOpcionesOSVersion');
        const elEst = document.getElementById('modalOpcionesOSEstado');
        const elSub = document.getElementById('modalOpcionesOSSubtitulo');
        const elFoot = document.getElementById('modalOpcionesOSFootInfo');

        if (elTitulo) elTitulo.textContent = codigo;
        if (elVer) elVer.textContent = version;
        if (elEst) {
            elEst.textContent = estado || 'Activa';
            elEst.className = 'cy-pill ' + (
                /finaliz|aprob|cerrad/i.test(estado) ? 'cy-pill-ok' :
                (/observ|rechaz/i.test(estado) ? 'cy-pill-danger' :
                (/pend|revis|proceso/i.test(estado) ? 'cy-pill-warn' : 'cy-pill-pend'))
            );
        }
        if (elSub) elSub.textContent = [cliente, proyecto].filter(Boolean).join(' · ');
        if (elFoot) elFoot.textContent = 'Estado técnico del flujo: ' + (estado || '—') + ' · Ref: ' + codigo;

        const btnDet = document.getElementById('modalOpcionesOSBtnDetalle');
        const btnPdf = document.getElementById('modalOpcionesOSBtnPdf');
        const btnProdPer = document.getElementById('modalOpcionesOSBtnProductos');
        const btnEd = document.getElementById('modalOpcionesOSBtnEditar');
        const btnOps = document.getElementById('modalOpcionesOSBtnOps');

        if (btnDet) btnDet.href = tpl.getAttribute('data-url-detalle') || '#';
        if (btnPdf) btnPdf.href = tpl.getAttribute('data-url-pdf') || '#';
        const urlEditar = tpl.getAttribute('data-url-editar') || '';
        if (btnProdPer) {
            const esCerradaModal = /finaliz|archiv|cerrad/i.test(estado || '');
            btnProdPer.style.display = esCerradaModal ? 'none' : 'inline-flex';
            btnProdPer.onclick = function() { abrirModalPeriodoContrato(idOS, 'productos'); };
        }
        if (btnEd) {
            if (urlEditar) {
                btnEd.href = urlEditar;
                btnEd.style.display = 'inline-flex';
            } else {
                btnEd.style.display = 'none';
            }
        }
        if (btnOps) btnOps.href = tpl.getAttribute('data-url-operaciones') || '#';

        body.innerHTML = '';
        body.appendChild(tpl.content.cloneNode(true));

        document.querySelectorAll('.fila-principal').forEach(el => el.classList.remove('expandida'));
        const fila = document.getElementById('fila-os-' + idOS);
        if (fila) fila.classList.add('expandida');

        modal.classList.add('is-open');
    }

    function cerrarModalOpcionesOS() {
        if (MODO_VISTA_UNICA_OS) {
            window.location.href = '/Cycsa/publico/ordenes-servicio';
            return;
        }
        const modal = document.getElementById('modalOpcionesOS');
        if (modal) modal.classList.remove('is-open');
        document.querySelectorAll('.fila-principal').forEach(el => el.classList.remove('expandida'));
    }

    function toggleFilaDesplegable(idOS, e) {
        if (e && typeof e.stopPropagation === 'function') e.stopPropagation();
        abrirModalOpcionesOS(idOS);
    }

    document.addEventListener('keydown', function(ev) {
        if (ev.key !== 'Escape') return;
        const modal = document.getElementById('modalOpcionesOS');
        if (!modal || !modal.classList.contains('is-open')) return;
        // Solo cerrar si no hay otro submodal visible encima
        const subModales = ['modalHojaSolicitud', 'modalDatosRecepcion', 'modalFm40B', 'modalPeriodoContrato', 'modalAprobarOS', 'modalRevision', 'modalDecisionMuestreoGlobal', 'modalEnviarInformeOS', 'modalMotivoCambioPlantilla', 'modalVerPlantillaReadOnly'];
        const algunoArriba = subModales.some(function(id) {
            const el = document.getElementById(id);
            return el && el.style.display && el.style.display !== 'none';
        });
        if (!algunoArriba) cerrarModalOpcionesOS();
    });

    // =========================================================================
    // 2. APERTURA DIRECTA DE "REGISTRAR HOJA RT-FM-13" (Sin diálogo previo)
    // =========================================================================
    function iniciarRegistroHojaRTFM13(btnOrId, codeParam, estadoParam, tecParam, idaParam, llegParam) {
        let idOS, codigoOS;

        if (typeof btnOrId === 'object' && btnOrId !== null) {
            idOS = btnOrId.getAttribute('data-id-os');
            codigoOS = btnOrId.getAttribute('data-codigo-os');
        } else {
            idOS = btnOrId;
            codigoOS = codeParam || 'O/S #' + idOS;
        }

        if (!idOS) return;
        abrirModalHojaSolicitud(idOS, codigoOS, 0, true);
    }

    // =========================================================================
    // 3. APERTURA Y CONTROL DEL MODAL HOJA DE SOLICITUD (CYCSA-RT-FM-13)
    // =========================================================================
    const modHS = document.getElementById('modalHojaSolicitud');
    const hsLoading = document.getElementById('loading-hoja-solicitud');
    const hsSplit = document.getElementById('wrapper-split-rt-fm-13');

    let idOSModalActual = 0;
    let codigoOSModalActual = '';

    function abrirModalHojaSolicitud(idOS, code, idHoja = 0, esNueva = false, prefijo = '', idDetalle = 0) {
        // Navegación directa a pantalla completa dedicada RT-FM-13 (sin modal ni carga AJAX)
        if (!window.__FORZAR_MODAL_RTFM13_LEGACY__) {
            let urlPantalla = '/Cycsa/publico/hojas-servicio/formulario?id_os=' + encodeURIComponent(idOS);
            if (idHoja > 0) urlPantalla += '&id_hoja=' + encodeURIComponent(idHoja);
            if (esNueva) urlPantalla += '&nueva=1';
            if (prefijo) urlPantalla += '&prefijo=' + encodeURIComponent(prefijo);
            if (idDetalle > 0) urlPantalla += '&id_detalle_cotizacion=' + encodeURIComponent(idDetalle);
            window.location.href = urlPantalla;
            return;
        }
        rehabilitarBotonesEnvioHoja();
        idOSModalActual = idOS;
        codigoOSModalActual = code;
        document.getElementById('hs_codigo_os_label').innerText = code;
        const elFootCode = document.getElementById('hs_footer_os_code');
        if (elFootCode) elFootCode.innerText = code;
        const elHiddenPlt = document.getElementById('select_plantilla_global');
        if (elHiddenPlt) elHiddenPlt.value = '';
        const triggerTexto = document.getElementById('texto_plantilla_seleccionada');
        if (triggerTexto) {
            triggerTexto.innerHTML = '<span style="color:#64748b; font-size:12px;"><i class="fa-solid fa-layer-group me-1"></i>Seleccionar plantilla para toda la hoja...</span>';
        }
        window.plantillasCache = [];
        modHS.style.display = 'block';
        hsLoading.style.display = 'block';
        hsSplit.style.display = 'none';
        const selCont = document.getElementById('hs_selector_hojas_container');
        if (selCont) selCont.style.display = 'none';
        const ctxStripEl = document.getElementById('hs_context_strip');
        if (ctxStripEl) ctxStripEl.style.display = 'none';
        const stepperBarEl = document.getElementById('hs_stepper_bar');
        if (stepperBarEl) stepperBarEl.style.display = 'none';
        const inpFiltroTxt = document.getElementById('hs_filtro_texto_muestras');
        if (inpFiltroTxt) inpFiltroTxt.value = '';
        const selFiltroProd = document.getElementById('hs_filtro_prod_muestras');
        if (selFiltroProd) selFiltroProd.value = '';
        if (typeof toggleReferenciaOSRTFM13 === 'function') toggleReferenciaOSRTFM13(false);
        if (typeof cambiarTabRTFM13 === 'function') cambiarTabRTFM13(1);

        let url = '/Cycsa/publico/hojas-servicio/datos?id_os=' + encodeURIComponent(idOS);
        if (idHoja > 0) {
            url += '&id_hoja=' + encodeURIComponent(idHoja);
        }
        if (esNueva) {
            url += '&nueva=1';
        }
        if (prefijo) {
            url += '&prefijo=' + encodeURIComponent(prefijo);
        }
        if (idDetalle > 0) {
            url += '&id_detalle_cotizacion=' + encodeURIComponent(idDetalle);
        }

        fetch(url, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(async res => {
                if (!res.ok) {
                    let detail = '';
                    try {
                        const errJson = await res.json();
                        if (errJson && errJson.message) detail = ': ' + errJson.message;
                    } catch (e) {}
                    throw new Error('HTTP ' + res.status + ' (' + res.statusText + ')' + detail);
                }
                return res.json();
            })
            .then(data => {
                hsLoading.style.display = 'none';
                if (data.status === 'success') {
                    hsSplit.style.display = 'grid';
                    llenarModalHojaSolicitud(data);
                } else {
                    alert('Error: ' + (data.message || 'No se pudieron obtener los datos.'));
                    cerrarModalHojaSolicitud();
                }
            })
            .catch(err => {
                console.error('Error al cargar Hoja RT-FM-13:', err);
                alert('Error al comunicarse con el servidor: ' + err.message);
                cerrarModalHojaSolicitud();
            });
    }

    function actualizarInfoProductoSeleccionado() {
        const selProd = document.getElementById('id_detalle_cotizacion_modal');
        const elInfo = document.getElementById('hs_ensayo_info_text');
        if (!selProd || !elInfo) return;
        if (selProd.selectedIndex > 0) {
            elInfo.innerText = selProd.options[selProd.selectedIndex].text;
        } else {
            elInfo.innerText = 'Ítem O/S Vinculado';
        }
    }

    function alCambiarProductoModalRTFM13(idDetalle) {
        actualizarInfoProductoSeleccionado();
        if (!idDetalle || !idOSModalActual) return;
        const elIdHoja = document.getElementById('hs_id_hoja');
        const esNueva = (!elIdHoja || elIdHoja.value == '0' || elIdHoja.value == '');
        if (esNueva) {
            abrirModalHojaSolicitud(idOSModalActual, codigoOSModalActual, 0, true, prefijoMuestraActual, parseInt(idDetalle, 10));
        } else {
            const productos = window.productosPermitidosActuales || [];
            const prod = productos.find(p => String(p.id_detalle_cotizacion) === String(idDetalle));
            if (prod) {
                window.productoHojaIdActual = prod.id_producto || prod.ensayo_id;
                window.esCompactacionHojaActual = !!prod.es_compactacion;
                const elHiddenPlt = document.getElementById('select_plantilla_global');
                if (elHiddenPlt) elHiddenPlt.value = '';
                const triggerTexto = document.getElementById('texto_plantilla_seleccionada');
                if (triggerTexto) {
                    triggerTexto.innerHTML = '<span style="color:#64748b; font-size:12px;"><i class="fa-solid fa-layer-group me-1"></i>Seleccionar plantilla para toda la hoja...</span>';
                }
                poblarSelectorPlantillaGlobal(window.productoHojaIdActual, window.clienteIdActualHoja, null);
            }
        }
    }

    function cambiarPrefijoOficial(prefix) {
        if (prefix !== 'MC' && prefix !== 'MS') return;
        prefijoMuestraActual = prefix;
        const inputPref = document.getElementById('hs_prefijo_seleccionado');
        if (inputPref) inputPref.value = prefix;

        const btnMC = document.getElementById('btn_prefijo_mc');
        const btnMS = document.getElementById('btn_prefijo_ms');
        if (btnMC && btnMS) {
            btnMC.style.display = 'inline-flex';
            btnMS.style.display = 'inline-flex';
            if (prefix === 'MC') {
                btnMC.classList.add('active');
                btnMC.style.background = '#0284c7';
                btnMC.style.color = '#fff';
                btnMC.style.borderColor = '#0284c7';
                btnMS.classList.remove('active');
                btnMS.style.background = '#fff';
                btnMS.style.color = '#475569';
                btnMS.style.borderColor = '#cbd5e1';
            } else {
                btnMS.classList.add('active');
                btnMS.style.background = '#059669';
                btnMS.style.color = '#fff';
                btnMS.style.borderColor = '#059669';
                btnMC.classList.remove('active');
                btnMC.style.background = '#fff';
                btnMC.style.color = '#475569';
                btnMC.style.borderColor = '#cbd5e1';
            }
        }
        const elInd = document.getElementById('hs_prefijo_indicador');
        if (elInd) elInd.innerText = prefix;
    }

    function seleccionarPrefijoMuestraModal(prefix) {
        if (prefix !== 'MC' && prefix !== 'MS') return;
        cambiarPrefijoOficial(prefix);

        const baseInicial = prefix === 'MS' ? siguienteConsecutivoMS : siguienteConsecutivoMC;
        siguienteConsecutivoMuestraInicial = baseInicial;
        siguienteConsecutivoMuestra = baseInicial;

        const idHojaActual = parseInt(document.getElementById('hs_id_hoja')?.value || '0', 10) || 0;
        const tbody = document.getElementById('hs-tbody-muestras');
        if (!tbody) return;

        // En hojas nuevas (sin emitir aún), recodificar filas no bloqueadas al prefijo elegido (manteniendo vinculadas las réplicas -CR)
        if (idHojaActual === 0) {
            let seq = baseInicial;
            const esCompactacion = !!window.esCompactacionHojaActual;
            const mapaRecod = {};
            const filasTabla = Array.from(tbody.querySelectorAll('tr:not(#fila-sin-muestras)'));
            filasTabla.forEach(tr => {
                if (tr.dataset?.esReplica === '1') return;
                const inpBloq = tr.querySelector('input[name="m_bloqueado[]"]');
                if (inpBloq && parseInt(inpBloq.value || '0', 10) === 1) return;

                const inpNom = tr.querySelector('input[name="m_nombre[]"]');
                const badge = tr.querySelector('td:nth-child(2) .badge');
                const inpDesc = tr.querySelector('input[name="m_desc[]"]');
                const inpInfo = tr.querySelector('input[name="m_info[]"]');

                if (inpNom) {
                    const oldCod = (inpNom.value || '').trim().toUpperCase();
                    const consecutiveStr = String(seq).padStart(4, '0');
                    const newCod = `${prefix}-${consecutiveStr}-${anioActual2Digitos}`;
                    inpNom.value = newCod;
                    if (oldCod) mapaRecod[oldCod] = newCod;
                    seq++;
                }
                if (badge) {
                    badge.textContent = prefix;
                    badge.classList.remove('bg-primary', 'bg-secondary', 'bg-success');
                    badge.classList.add(prefix === 'MS' ? 'bg-success' : 'bg-primary');
                }
                if (inpDesc && (inpDesc.value === 'Muestra tomada en campo' || inpDesc.value === 'Muestra entregada en laboratorio')) {
                    inpDesc.value = (prefix === 'MS') ? 'Muestra entregada en laboratorio' : 'Muestra tomada en campo';
                }
                if (inpInfo && (inpInfo.value === 'Recepción Lab Central' || inpInfo.value === 'Ensayo in situ' || inpInfo.value === 'Muestreo en Obra')) {
                    inpInfo.value = (prefix === 'MS') ? 'Recepción Lab Central' : (esCompactacion ? 'Ensayo in situ' : 'Muestreo en Obra');
                }
            });
            filasTabla.forEach(tr => {
                if (tr.dataset?.esReplica !== '1') return;
                const inpBloq = tr.querySelector('input[name="m_bloqueado[]"]');
                if (inpBloq && parseInt(inpBloq.value || '0', 10) === 1) return;
                const origOld = String(tr.dataset.muestraOrigen || (tr.querySelector('input[name="m_nombre[]"]')?.value || '').replace(/-CR$/i, '')).trim().toUpperCase();
                if (origOld && mapaRecod[origOld]) {
                    const nuevoOrig = mapaRecod[origOld];
                    tr.dataset.muestraOrigen = nuevoOrig;
                    const inpNom = tr.querySelector('input[name="m_nombre[]"]');
                    if (inpNom) inpNom.value = nuevoOrig + '-CR';
                    const inpOrig = tr.querySelector('input[name="m_muestra_origen[]"]');
                    if (inpOrig) inpOrig.value = nuevoOrig;
                }
            });
            siguienteConsecutivoMuestra = seq;
            if (typeof sincronizarResumenDistribuidorRTFM13 === 'function') sincronizarResumenDistribuidorRTFM13();
        }
    }

    function actualizarContadorEspecimenes() {
        const tbody = document.getElementById('hs-tbody-muestras');
        const cnt = tbody ? tbody.querySelectorAll('tr:not(#fila-sin-muestras)').length : 0;
        const elLabel = document.getElementById('hs_cnt_especimenes_label');
        if (elLabel) elLabel.innerText = `${cnt} espécimen(es)`;
        const elFoot = document.getElementById('hs_footer_cant_muestras');
        if (elFoot) elFoot.innerText = cnt;
        const elStepPill = document.getElementById('hs_step_muestras_pill');
        if (elStepPill) elStepPill.innerText = cnt;
        if (typeof filtrarTablaMuestrasRTFM13 === 'function') filtrarTablaMuestrasRTFM13();
    }

    let guardandoHojaEnProceso = false;

    function deshabilitarBotonesEnvioHoja(texto) {
        guardandoHojaEnProceso = true;
        const btnEmitir = document.getElementById('hs_btn_emitir_oficial');
        const btnDraft = document.getElementById('hs_btn_guardar_borrador');
        if (btnEmitir) {
            btnEmitir.disabled = true;
            btnEmitir.setAttribute('disabled', 'disabled');
            btnEmitir.innerHTML = `<i class="fa-solid fa-spinner fa-spin me-1"></i> ${texto || 'Emitiendo...'}`;
            btnEmitir.style.opacity = '0.6';
            btnEmitir.style.cursor = 'not-allowed';
        }
        if (btnDraft) {
            btnDraft.disabled = true;
            btnDraft.setAttribute('disabled', 'disabled');
            btnDraft.style.opacity = '0.6';
            btnDraft.style.cursor = 'not-allowed';
        }
        setTimeout(() => {
            if (guardandoHojaEnProceso) {
                rehabilitarBotonesEnvioHoja();
            }
        }, 15000);
    }

    function rehabilitarBotonesEnvioHoja() {
        guardandoHojaEnProceso = false;
        const btnEmitir = document.getElementById('hs_btn_emitir_oficial');
        const btnDraft = document.getElementById('hs_btn_guardar_borrador');
        if (btnEmitir) {
            btnEmitir.disabled = false;
            btnEmitir.removeAttribute('disabled');
            btnEmitir.innerHTML = `<i class="fa-solid fa-circle-check"></i> Emitir Hoja Oficial (RT-FM-13)`;
            btnEmitir.style.opacity = '1';
            btnEmitir.style.cursor = 'pointer';
        }
        if (btnDraft) {
            btnDraft.disabled = false;
            btnDraft.removeAttribute('disabled');
            btnDraft.innerHTML = `<i class="fa-solid fa-floppy-disk"></i> Guardar Borrador`;
            btnDraft.style.opacity = '1';
            btnDraft.style.cursor = 'pointer';
        }
    }

    function guardarBorradorHoja() {
        if (guardandoHojaEnProceso) return;
        const chkRecepcion = document.getElementById('chk_confirmar_recepcion_lims');
        if (chkRecepcion) {
            chkRecepcion.checked = false;
        }
        const form = document.getElementById('form-hoja-solicitud');
        if (form) {
            if (form.checkValidity && !form.checkValidity()) {
                if (typeof enfocarPrimerCampoInvalidoRTFM13 === 'function') enfocarPrimerCampoInvalidoRTFM13(form);
                form.reportValidity();
            } else {
                deshabilitarBotonesEnvioHoja('Guardando Borrador...');
                form.submit();
            }
        }
    }

    function validarYEnviarHojaOficial(e) {
        if (e && e.preventDefault) e.preventDefault();
        if (guardandoHojaEnProceso) {
            return false;
        }
        const form = document.getElementById('form-hoja-solicitud');
        if (!form) return false;
        
        const tbody = document.getElementById('hs-tbody-muestras');
        const muestrasCount = tbody ? tbody.querySelectorAll('tr:not(#fila-sin-muestras)').length : 0;
        if (muestrasCount === 0) {
            if (typeof cambiarTabRTFM13 === 'function') cambiarTabRTFM13(2);
            alert('Atención: Debe agregar al menos una muestra antes de emitir la hoja oficial.');
            return false;
        }

        if (form.checkValidity && !form.checkValidity()) {
            const firstInvalid = (typeof enfocarPrimerCampoInvalidoRTFM13 === 'function')
                ? enfocarPrimerCampoInvalidoRTFM13(form)
                : form.querySelector(':invalid');
            if (firstInvalid) {
                const labelText = firstInvalid.closest('.rtfm13-form-group')?.querySelector('label')?.innerText || firstInvalid.name || 'campo requerido';
                alert('Por favor complete el campo requerido: ' + labelText.replace(/[:*]/g, '').trim());
                firstInvalid.focus();
            } else if (form.reportValidity) {
                form.reportValidity();
            }
            return false;
        }

        const isRecepcion = document.getElementById('chk_confirmar_recepcion_lims')?.checked;
        if (isRecepcion) {
            let faltaPlantilla = false;
            let nombreFaltante = '';
            document.querySelectorAll('#hs-tbody-muestras tr').forEach(tr => {
                const selPlt = tr.querySelector('select[name="m_plantilla_id[]"]');
                const inpNom = tr.querySelector('input[name="m_nombre[]"]');
                if (selPlt && (!selPlt.value || selPlt.value === '0')) {
                    faltaPlantilla = true;
                    nombreFaltante = inpNom ? inpNom.value : 'Espécimen';
                }
            });
            if (faltaPlantilla) {
                alert(`Validación ISO 17025:\n\nLa muestra "${nombreFaltante}" no tiene asignada una plantilla de ensayo aprobada.\nNo se puede admitir la recepción física sin plantilla vinculada.`);
                return false;
            }
        }

        deshabilitarBotonesEnvioHoja('Emitiendo Hoja...');
        form.submit();
        return false;
    }

    function cargarNuevaHojaEnModal() {
        if (!idOSModalActual) return;
        abrirModalHojaSolicitud(idOSModalActual, codigoOSModalActual, 0, true);
    }

    let prefijoMuestraActual = 'MC';
    let siguienteConsecutivoMuestra = 1;
    let siguienteConsecutivoMuestraInicial = 1;
    let siguienteConsecutivoMC = 1;
    let siguienteConsecutivoMS = 1;
    let anioActual2Digitos = String(new Date().getFullYear()).slice(-2);

    function llenarModalHojaSolicitud(data) {
        const h = data.hoja;
        const os = data.os_referencia;
        siguienteConsecutivoMC = parseInt(data.siguiente_consecutivo_mc || 1, 10) || 1;
        siguienteConsecutivoMS = parseInt(data.siguiente_consecutivo_ms || 1, 10) || 1;
        prefijoMuestraActual = data.prefijo_muestra || 'MC';
        if (!data.es_nueva && data.detalles_muestras_relacionales && data.detalles_muestras_relacionales.length > 0) {
            const firstCode = data.detalles_muestras_relacionales[0].codigo_muestra || '';
            if (firstCode.startsWith('MS-')) prefijoMuestraActual = 'MS';
            else if (firstCode.startsWith('MC-')) prefijoMuestraActual = 'MC';
        }
        siguienteConsecutivoMuestra = parseInt(
            data.siguiente_consecutivo_muestra || (prefijoMuestraActual === 'MS' ? siguienteConsecutivoMS : siguienteConsecutivoMC) || 1,
            10
        ) || 1;
        siguienteConsecutivoMuestraInicial = siguienteConsecutivoMuestra;
        cambiarPrefijoOficial(prefijoMuestraActual);

        const badgeStat = document.getElementById('hs_badge_status_hoja');
        if (badgeStat) {
            if (data.es_nueva) {
                badgeStat.className = 'badge-rtfm13-status badge-rtfm13-status-borrador';
                badgeStat.innerHTML = '<i class="fa-solid fa-clock-rotate-left"></i> Borrador';
            } else if (h && (h.congelado_recepcion || h.firma_recibe_cycsa)) {
                badgeStat.className = 'badge-rtfm13-status badge-rtfm13-status-congelada';
                badgeStat.innerHTML = '<i class="fa-solid fa-lock"></i> Congelada ISO 17025';
            } else {
                badgeStat.className = 'badge-rtfm13-status badge-rtfm13-status-emitida';
                badgeStat.innerHTML = '<i class="fa-solid fa-circle-check"></i> Emitida #' + (h.numero_registro || h.id);
            }
        }
        window.ensayosDisponiblesOS = (data.ensayos_disponibles_os || []).filter(function (ens) {
            return ens.permitido !== 0 && ens.permitido !== '0' && ens.permitido !== false;
        });
        window.clienteIdActualHoja = data.cliente_id || '';
        window.productoHojaIdActual = data.producto_hoja_id || (h ? (h.id_producto || h.ensayo_id || 0) : 0);
        window.esCompactacionHojaActual = typeof data.es_compactacion_hoja !== 'undefined' ? !!data.es_compactacion_hoja : false;
        window.plantillaSugeridaHojaActual = data.plantilla_sugerida_hoja || null;
        window.productosPermitidosActuales = data.productos_permitidos_os || data.productos_permitidos || [];
        window.hojasCampoDisponiblesRTFM13 = Array.isArray(data.hojas_campo_disponibles) ? data.hojas_campo_disponibles : [];
        if (typeof window.poblarSelectorLoteHojaCampoRTFM13 === 'function') {
            window.poblarSelectorLoteHojaCampoRTFM13();
        }

        const alertaAlcEl = document.getElementById('hs_alerta_alcance_mensual');
        if (typeof actualizarPanelPeriodoSidebarHS === 'function') {
            actualizarPanelPeriodoSidebarHS(data);
        }
        if (alertaAlcEl) {
            const alc = data.alerta_alcance_mensual || {};
            if (alc.tiene_alerta && Array.isArray(alc.mensajes) && alc.mensajes.length > 0) {
                const esDanger = alc.nivel === 'danger';
                alertaAlcEl.style.display = 'block';
                alertaAlcEl.style.background = esDanger ? '#fef2f2' : '#fffbeb';
                alertaAlcEl.style.border = esDanger ? '1.5px solid #fca5a5' : '1.5px solid #fcd34d';
                alertaAlcEl.style.color = esDanger ? '#991b1b' : '#92400e';
                alertaAlcEl.innerHTML = '<strong><i class="fa-solid fa-triangle-exclamation"></i> Alerta de Alcance Mensual / Vigencia:</strong><ul style="margin:6px 0 0 18px; padding:0;">' +
                    alc.mensajes.map(m => '<li>' + escapeHtml(String(m)) + '</li>').join('') +
                    '</ul>';
            } else {
                alertaAlcEl.style.display = 'none';
                alertaAlcEl.innerHTML = '';
            }
        }

        poblarSelectorPlantillaGlobal(window.productoHojaIdActual, window.clienteIdActualHoja, window.plantillaSugeridaHojaActual);
        aplicarFiltroWhitelistReq(window.ensayosDisponiblesOS, !!data.es_nueva);

        // Set id_hoja hidden field
        const elIdHoja = document.getElementById('hs_id_hoja');
        if (elIdHoja) {
            elIdHoja.value = data.es_nueva ? 0 : (h.id || 0);
        }

        // Guardar lista de productos de la O/S para asignar por muestra (en RT-FM-13 o después en Datos de Recepción)
        window.productosPermitidosActuales = data.productos_permitidos_os || data.productos_permitidos || [];
        const selProd = document.getElementById('id_detalle_cotizacion_modal');
        if (selProd) {
            const idActualProd = parseInt(h.id_detalle_cotizacion || 0, 10) || 0;
            selProd.value = (!data.es_nueva && idActualProd > 0) ? String(idActualProd) : '';
        }

        // Renderizado del Selector de Hojas / Entregas
        const selContainer = document.getElementById('hs_selector_hojas_container');
        const tabsContainer = document.getElementById('hs_lista_tabs_hojas');
        const btnNuevaEntrega = document.getElementById('hs_btn_nueva_entrega');
        if (selContainer && tabsContainer) {
            selContainer.style.display = 'flex';
            tabsContainer.innerHTML = '';

            const listaHojas = data.todas_las_hojas || [];
            const idActual = data.id_hoja_actual || (h ? h.id : 0);
            const esNuevaHoja = !!data.es_nueva;

            if (listaHojas.length > 0) {
                listaHojas.forEach((itemHoja, idx) => {
                    const isSelected = (!esNuevaHoja && itemHoja.id == idActual);
                    const btnTab = document.createElement('button');
                    btnTab.type = 'button';
                    btnTab.style.cssText = `padding: 5px 12px; font-size: 11.5px; font-weight: 600; border-radius: 6px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; border: 1.5px solid ${isSelected ? '#0284c7' : '#cbd5e1'}; background: ${isSelected ? '#e0f2fe' : 'white'}; color: ${isSelected ? '#0369a1' : '#475569'}; transition: all 0.15s;`;
                    let labelProd = itemHoja.descripcion_ensayo ? ` · <span style="font-size:10px; color:#0369a1; font-weight:600;">${escapeHtml(itemHoja.descripcion_ensayo)}</span>` : '';
                    btnTab.innerHTML = `<i class="fa-solid fa-file-lines" style="color:${isSelected ? '#0284c7' : '#94a3b8'};"></i> Hoja #${itemHoja.numero_secuencial || (idx + 1)} <span style="font-size:10px; font-family:monospace; background:${isSelected ? '#bae6fd' : '#f1f5f9'}; padding:1px 5px; border-radius:4px; font-weight:700;">${itemHoja.numero_registro || 'Sin Reg'}</span>${labelProd}`;
                    btnTab.onclick = () => {
                        abrirModalHojaSolicitud(idOSModalActual, codigoOSModalActual, itemHoja.id, false);
                    };
                    tabsContainer.appendChild(btnTab);
                });
            }

            if (esNuevaHoja) {
                const badgeNueva = document.createElement('span');
                badgeNueva.style.cssText = 'padding: 5px 12px; font-size: 11.5px; font-weight: 700; border-radius: 6px; display: inline-flex; align-items: center; gap: 6px; border: 1.5px solid #10b981; background: #d1fae5; color: #065f46;';
                badgeNueva.innerHTML = '<i class="fa-solid fa-plus-circle"></i> Nueva Hoja (Borrador Entrega)';
                tabsContainer.appendChild(badgeNueva);
            }

            if (btnNuevaEntrega) {
                btnNuevaEntrega.style.opacity = esNuevaHoja ? '0.6' : '1';
                btnNuevaEntrega.disabled = esNuevaHoja;
            }
        }

        // Referencia O/S
        if (os) {
            document.getElementById('ref_os_cliente').innerText = os.cliente_nombre || '--';
            document.getElementById('ref_os_rfc').innerText = os.cliente_rfc || '--';
            document.getElementById('ref_os_atencion').innerText = os.atencion_a || '--';
            document.getElementById('ref_os_proyecto').innerText = os.nombre_proyecto || '--';
            const elDirRef = document.getElementById('ref_os_direccion');
            if (elDirRef) {
                elDirRef.innerText = os.direccion_proyecto || os.cliente_direccion || '--';
            }
            document.getElementById('ref_os_cotizacion').innerText = os.cotizacion_codigo || '--';
            document.getElementById('ref_os_pago').innerText = os.forma_pago || '--';
            
            const boxLog = document.getElementById('ref_os_logistica_box');
            if (os.programacion_muestreo) {
                boxLog.style.display = 'block';
                document.getElementById('ref_os_tecnico').innerText = os.programacion_muestreo.tecnico_nombre || 'No asignado';
                document.getElementById('ref_os_vehiculo').innerText = (os.programacion_muestreo.marca ? os.programacion_muestreo.marca + ' ' + os.programacion_muestreo.modelo + ' (' + os.programacion_muestreo.placa + ')' : 'No asignado');
                document.getElementById('ref_os_fechas').innerText = (os.programacion_muestreo.fecha_ida || '') + ' a ' + (os.programacion_muestreo.fecha_llegada || '');
            } else {
                boxLog.style.display = 'none';
            }

            const tbEns = document.getElementById('ref_os_tbody_ensayos');
            tbEns.innerHTML = '';
            const esMensRefOs = !!(parseInt(os.es_multimes || 0, 10) === 1
                || parseInt(os.cotizacion_es_mensual || 0, 10) === 1
                || (data.periodo_actual && parseInt(data.periodo_actual.es_multimes || 0, 10) === 1)
                || (data.cotizacion_anexo && parseInt(data.cotizacion_anexo.es_mensual || 0, 10) === 1));
            if (os.ensayos && os.ensayos.length > 0) {
                let itemNum = 1;
                os.ensayos.forEach(ens => {
                    if (ens.permitido === 0 || ens.permitido === '0' || ens.permitido === false) {
                        return;
                    }
                    const tr = document.createElement('tr');
                    const codCampo = ens.codigo_hoja_campo || ens.codigo_servicio || '';
                    const cond = ens.condiciones_muestra || 'Estándar / Muestra sin alteración';
                    const proc = ens.procedimiento || 'CYCSA-PE-01';
                    const um = ens.unidad_medida || 'Unidad';
                    const esIlimRefOs = (esMensRefOs || parseInt(ens.es_incluido_anexo_mensual || 0, 10) === 1)
                        && (ens.cantidad_ilimitada === null || ens.cantidad_ilimitada === undefined || ens.cantidad_ilimitada === '' || parseInt(ens.cantidad_ilimitada, 10) === 1);
                    const cantNumRefOs = parseFloat(ens.cantidad || 1);
                    const cantTxtRefOs = Number.isInteger(cantNumRefOs) ? String(cantNumRefOs) : cantNumRefOs.toFixed(2).replace(/\.?0+$/, '');
                    const cantHtml = esIlimRefOs
                        ? '<span title="Cantidad ilimitada (Servicio Mensual)" style="font-size:16px; font-weight:700; color:#1F3864;">&infin;</span>'
                        : cantTxtRefOs;

                    tr.innerHTML = `
                        <td style="padding:7px 4px; border-bottom:1px solid #e2e8f0; text-align:center; font-weight:700; color:#64748b; font-size:11px;">${itemNum}</td>
                        <td style="padding:7px 6px; border-bottom:1px solid #e2e8f0;">
                            <div style="font-weight:700; color:#0f172a; font-size:11.5px; line-height:1.25;">${escapeHtml(ens.nombre_ensayo || ens.descripcion_ensayo || '')}</div>
                            <div style="display:flex; flex-wrap:wrap; gap:6px; margin-top:3px; font-size:10px; color:#64748b;">
                                ${codCampo ? `<span style="color:#1F3864; font-weight:700; font-family:monospace;">${escapeHtml(codCampo)}</span>` : ''}
                                ${proc ? `<span style="font-family:monospace;">${escapeHtml(proc)}</span>` : ''}
                                ${um ? `<span>· ${escapeHtml(um)}</span>` : ''}
                            </div>
                        </td>
                        <td style="padding:7px 4px; border-bottom:1px solid #e2e8f0; text-align:center; font-weight:700; font-size:11.5px; color:#0f172a; white-space:nowrap;">
                            ${cantHtml}
                        </td>
                    `;
                    tbEns.appendChild(tr);
                    itemNum++;
                });
            } else {
                tbEns.innerHTML = '<tr><td colspan="3" style="padding:10px; text-align:center; color:#94a3b8; font-size:11px;">Sin ensayos registrados en la O/S</td></tr>';
            }
            if (typeof actualizarFiltroProductosTablaRTFM13 === 'function') {
                actualizarFiltroProductosTablaRTFM13();
            }
        }

        // Formulario RT-FM-13
        const elIdOs = document.getElementById('hs_id_os');
        if (elIdOs) elIdOs.value = h.id_os || '';
        const elReg = document.getElementById('hs_numero_registro');
        if (elReg) elReg.value = h.numero_registro || '';
        const elFechaLlegada = document.getElementById('hs_fecha_llegada');
        if (elFechaLlegada) elFechaLlegada.value = h.fecha_hora_llegada_laboratorio ? h.fecha_hora_llegada_laboratorio.replace(' ', 'T').substring(0, 16) : '';
        const elCodDoc = document.getElementById('hs_codigo_documento');
        if (elCodDoc) elCodDoc.value = h.codigo_documento || 'CYCSA-RT-FM-13';
        const elEmpresa = document.getElementById('hs_nombre_empresa');
        if (elEmpresa) elEmpresa.value = h.nombre_empresa_o_cliente || '';
        const elRazon = document.getElementById('hs_razon_social');
        if (elRazon) elRazon.value = h.razon_social || '';
        const elDir = document.getElementById('hs_direccion');
        if (elDir) elDir.value = h.direccion_proyecto || '';
        const elTel = document.getElementById('hs_telefono');
        if (elTel) elTel.value = h.telefono || '';
        const elEmail = document.getElementById('hs_email');
        if (elEmail) elEmail.value = h.correo_electronico || '';
        const elEntrega = document.getElementById('hs_persona_entrega');
        if (elEntrega) elEntrega.value = h.nombre_persona_entrega_muestra || '';
        const elProcedencia = document.getElementById('hs_procedencia');
        if (elProcedencia) elProcedencia.value = h.procedencia_punto_muestreo || '';
        if (typeof window.seleccionarPersonaTomaRTFM13 === 'function') {
            window.seleccionarPersonaTomaRTFM13(h.nombre_persona_toma_muestra || '');
        } else {
            const elPersonaToma = document.getElementById('hs_persona_toma');
            if (elPersonaToma) elPersonaToma.value = h.nombre_persona_toma_muestra || '';
        }
        const elFechaToma = document.getElementById('hs_fecha_toma');
        if (elFechaToma) elFechaToma.value = h.fecha_hora_toma_muestra ? h.fecha_hora_toma_muestra.replace(' ', 'T').substring(0, 16) : '';

        // Naturaleza Checkboxes
        const natureList = (h.naturaleza_muestra || '').split(',').map(s => s.trim());
        document.querySelectorAll('.hs-nat-checkbox').forEach(cb => {
            cb.checked = natureList.includes(cb.value);
        });

        // Especímenes / Muestras Dinámicas
        const tbodyM = document.getElementById('hs-tbody-muestras');
        if (tbodyM) tbodyM.innerHTML = '';
        let muestrasArr = [];
        try {
            if (h.identificacion_muestras_json) {
                muestrasArr = JSON.parse(h.identificacion_muestras_json);
            } else if (h.muestras_json) {
                muestrasArr = JSON.parse(h.muestras_json);
            }
        } catch(e) { muestrasArr = []; }

        if (data.detalles_muestras_relacionales && Array.isArray(data.detalles_muestras_relacionales) && data.detalles_muestras_relacionales.length > 0) {
            data.detalles_muestras_relacionales.forEach((det) => {
                const nom = det.codigo_muestra || '';
                const tipo = nom.startsWith('MS-') ? 'MS' : (nom.startsWith('MC-') ? 'MC' : prefijoMuestraActual);
                agregarFilaMuestraModal(
                    tipo,
                    nom,
                    det.descripcion_ubicacion || '',
                    det.observacion_edad || '',
                    det.ensayo_id || window.productoHojaIdActual || null,
                    det.plantilla_id || null,
                    parseInt(det.seleccion_manual || 0),
                    det.motivo_cambio || '',
                    parseInt(det.bloqueado_recepcion || 0),
                    det.plantilla_codigo || '',
                    det.plantilla_nombre || '',
                    parseInt(det.id_detalle_cotizacion || h.id_detalle_cotizacion || 0, 10) || 0,
                    det
                );
            });
        } else if (Array.isArray(muestrasArr) && muestrasArr.length > 0) {
            muestrasArr.forEach((m) => {
                const nom = m.nombre_muestra || m.identificacion || '';
                const tipo = nom.startsWith('MS-') ? 'MS' : (nom.startsWith('MC-') ? 'MC' : prefijoMuestraActual);
                agregarFilaMuestraModal(
                    tipo,
                    nom,
                    m.descripcion || m.ubicacion || '',
                    m.info_importante || m.observaciones || '',
                    m.ensayo_id || window.productoHojaIdActual || null,
                    m.plantilla_id || null,
                    parseInt(m.seleccion_manual || 0),
                    m.motivo_cambio || '',
                    parseInt(m.bloqueado || 0),
                    m.plantilla_codigo || '',
                    m.plantilla_nombre || '',
                    parseInt(m.id_detalle_cotizacion || h.id_detalle_cotizacion || 0, 10) || 0
                );
            });
        } else {
            // Pre-poblar al menos 1 espécimen inicial con el correlativo correspondiente
            agregarFilaMuestraModal();
        }
        if (typeof inicializarDistribuidorProductosRTFM13 === 'function') {
            inicializarDistribuidorProductosRTFM13(true);
        }

        // Checkboxes de Análisis con comprobación segura de nulidad
        const elConc = document.getElementById('hs_req_concreto') || document.getElementById('hs_req_resistencia_concreto');
        if (elConc) elConc.checked = (parseInt(h.req_resistencia_concreto) === 1);
        const elAdo = document.getElementById('hs_req_adoquin') || document.getElementById('hs_req_resistencia_adoquin');
        if (elAdo) elAdo.checked = (parseInt(h.req_resistencia_adoquin) === 1);
        const elBlo = document.getElementById('hs_req_bloques') || document.getElementById('hs_req_resistencia_bloques');
        if (elBlo) elBlo.checked = (parseInt(h.req_resistencia_bloques) === 1);
        const elOtCon = document.getElementById('hs_req_otros_concreto');
        if (elOtCon) elOtCon.value = h.req_otros_concreto || '';

        const elGran = document.getElementById('hs_req_granulometria');
        if (elGran) elGran.checked = (parseInt(h.req_granulometria) === 1);
        const elLim = document.getElementById('hs_req_limites') || document.getElementById('hs_req_limites_atterberg');
        if (elLim) elLim.checked = (parseInt(h.req_limites_atterberg) === 1);
        const elHum = document.getElementById('hs_req_humedad');
        if (elHum) elHum.checked = (parseInt(h.req_humedad) === 1);
        const elCorte = document.getElementById('hs_req_resistencia_corte') || document.getElementById('hs_req_corte');
        if (elCorte) elCorte.checked = (parseInt(h.req_resistencia_corte) === 1);
        const elSucs = document.getElementById('hs_req_clasificacion_sucs_hr') || document.getElementById('hs_req_sucs');
        if (elSucs) elSucs.checked = (parseInt(h.req_clasificacion_sucs_hr) === 1);
        const elProc = document.getElementById('hs_req_proctor') || document.getElementById('hs_req_proctor_sm');
        if (elProc) elProc.checked = (parseInt(h.req_proctor_sm) === 1);
        const elInf = document.getElementById('hs_req_infiltracion');
        if (elInf) elInf.checked = (parseInt(h.req_infiltracion) === 1);
        const elCbr = document.getElementById('hs_req_cbr');
        if (elCbr) elCbr.checked = (parseInt(h.req_cbr) === 1);
        const elDens = document.getElementById('hs_req_densidad');
        if (elDens) elDens.checked = (parseInt(h.req_densidad) === 1);
        const elOtSuel = document.getElementById('hs_req_otros_suelo');
        if (elOtSuel) elOtSuel.value = h.req_otros_suelo || '';

        const elOtMat = document.getElementById('hs_req_otros_materiales') || document.getElementById('hs_req_otros_mat');
        if (elOtMat) elOtMat.checked = (parseInt(h.req_otros_materiales) === 1);
        const elDescOt = document.getElementById('hs_descripcion_otros');
        if (elDescOt) elDescOt.value = h.descripcion_otros_analisis || '';
        
        const elAnAd = document.getElementById('hs_analisis_adicionales');
        if (elAnAd) elAnAd.value = h.analisis_adicionales || '';
        const elObs = document.getElementById('hs_observaciones');
        if (elObs) elObs.value = h.observaciones || '';
        
        const elRecibe = document.getElementById('hs_nombre_recibe');
        if (elRecibe) elRecibe.value = h.nombre_recibe_cycsa || '';
        const elFirmaRecibe = document.getElementById('hs_firma_recibe_cycsa');
        if (elFirmaRecibe) elFirmaRecibe.checked = (parseInt(h.firma_recibe_cycsa) === 1);
        const elFirmaCli = document.getElementById('hs_firma_cliente');
        if (elFirmaCli) elFirmaCli.checked = (parseInt(h.firma_cliente) === 1);
        const elFirmaAdNom = document.getElementById('hs_firma_adicional_nombre');
        if (elFirmaAdNom) elFirmaAdNom.value = h.firma_adicional_nombre || '';
        const elFirmaAdCargo = document.getElementById('hs_firma_adicional_cargo');
        if (elFirmaAdCargo) elFirmaAdCargo.value = h.firma_adicional_cargo || '';
        if (typeof toggleFirmaAdicionalRTFM13 === 'function') {
            toggleFirmaAdicionalRTFM13(parseInt(h.incluir_firma_adicional || 0, 10) === 1);
        }

        if (typeof renderizarAcreditacionProductosHS === 'function') {
            renderizarAcreditacionProductosHS(window.ensayosDisponiblesOS || [], h || {});
        }

        actualizarInfoProductoSeleccionado();
        actualizarContadorEspecimenes();
    }

    function renderizarAcreditacionProductosHS(ensayosLista, hojaObj) {
        const cont = document.getElementById('hs_lista_acreditacion_productos');
        const accRap = document.getElementById('hs_acred_acciones_rapidas');
        if (!cont) return;

        let mapaGuardado = {};
        if (hojaObj && hojaObj.acreditacion_productos_json) {
            try {
                const parsed = typeof hojaObj.acreditacion_productos_json === 'string'
                    ? JSON.parse(hojaObj.acreditacion_productos_json)
                    : hojaObj.acreditacion_productos_json;
                if (parsed && typeof parsed === 'object') mapaGuardado = parsed;
            } catch (e) { mapaGuardado = {}; }
        }
        const tieneGlobalGuardado = (hojaObj && hojaObj.es_acreditado !== null && hojaObj.es_acreditado !== undefined && String(hojaObj.es_acreditado) !== '');
        const globalVal = tieneGlobalGuardado ? (parseInt(hojaObj.es_acreditado, 10) === 1) : false;

        const fuente = (Array.isArray(ensayosLista) && ensayosLista.length > 0)
            ? ensayosLista
            : (Array.isArray(window.productosPermitidosActuales) ? window.productosPermitidosActuales : []);
        const vistos = new Set();
        const items = [];
        fuente.forEach(function (it) {
            const idDet = parseInt(it.id_detalle || it.id_detalle_cotizacion || it.id || 0, 10);
            if (idDet <= 0 || vistos.has(idDet)) return;
            vistos.add(idDet);
            items.push({
                id_detalle: idDet,
                nombre: it.nombre || it.nombre_ensayo || it.descripcion_ensayo || ('Ensayo #' + idDet),
                es_acreditable_pjla: parseInt(it.es_acreditable_pjla || 0, 10) === 1
            });
        });

        cont.innerHTML = '';
        if (accRap) accRap.style.display = items.length > 1 ? 'flex' : 'none';

        if (items.length === 0) {
            cont.innerHTML = `
                <label style="display:flex; align-items:center; justify-content:space-between; gap:10px; padding:9px 11px; background:#ffffff; border:1.5px solid ${globalVal ? '#16a34a' : '#cbd5e1'}; border-radius:7px; cursor:pointer; margin:0;">
                    <span style="display:flex; align-items:center; gap:8px;">
                        <input type="checkbox" id="hs_chk_acred_fallback" ${globalVal ? 'checked' : ''} onchange="sincronizarAcreditacionProductosHS()" style="width:16px; height:16px; accent-color:#15803d;">
                        <strong style="font-size:12.5px; color:#0f172a;">Informe Acreditado (PJLA #134013)</strong>
                    </span>
                    <span class="hs-acred-pill" style="font-size:11px; font-weight:700; padding:2px 8px; border-radius:999px; ${globalVal ? 'background:#dcfce7; color:#166534;' : 'background:#f1f5f9; color:#475569;'}">
                        ${globalVal ? 'Con sello PJLA' : 'Formato clásico sin logo'}
                    </span>
                </label>`;
            sincronizarAcreditacionProductosHS();
            return;
        }

        items.forEach(function (item) {
            const keyStr = String(item.id_detalle);
            const checked = Object.prototype.hasOwnProperty.call(mapaGuardado, keyStr)
                ? (parseInt(mapaGuardado[keyStr], 10) === 1)
                : globalVal;
            const label = document.createElement('label');
            label.className = 'hs-acred-prod-card';
            label.style.cssText = 'display:flex; align-items:flex-start; justify-content:space-between; gap:8px; padding:8px 10px; background:#ffffff; border:1.5px solid ' + (checked ? '#16a34a' : '#cbd5e1') + '; border-radius:7px; cursor:pointer; margin:0; transition:border-color 0.15s;';
            label.innerHTML = `
                <span style="display:flex; align-items:flex-start; gap:8px; min-width:0;">
                    <input type="checkbox" class="hs-chk-acred-prod" data-id-detalle="${item.id_detalle}" ${checked ? 'checked' : ''} onchange="sincronizarAcreditacionProductosHS()" style="margin-top:3px; width:16px; height:16px; accent-color:#15803d; flex-shrink:0;">
                    <span style="min-width:0;">
                        <strong style="font-size:12px; color:#0f172a; display:block; line-height:1.25;">${escapeHtml(item.nombre)}</strong>
                        <span class="hs-acred-pill" style="display:inline-block; margin-top:4px; font-size:10.5px; font-weight:700; padding:1px 7px; border-radius:999px; ${checked ? 'background:#dcfce7; color:#166534;' : 'background:#f1f5f9; color:#475569;'}">
                            ${checked ? 'Acreditado · Con sello PJLA' : 'No acreditado · Formato clásico'}
                        </span>
                        ${item.es_acreditable_pjla ? '<span style="display:inline-block; margin-top:4px; margin-left:4px; font-size:10px; font-weight:600; padding:1px 6px; border-radius:999px; background:#eff6ff; color:#1d4ed8;">Alcance PJLA</span>' : ''}
                    </span>
                </span>`;
            cont.appendChild(label);
        });
        sincronizarAcreditacionProductosHS();
    }

    function sincronizarAcreditacionProductosHS() {
        const cont = document.getElementById('hs_lista_acreditacion_productos');
        const hiddenJson = document.getElementById('hs_acreditacion_productos_json');
        const hiddenGlobal = document.getElementById('hs_es_acreditado_hidden');
        if (!cont || !hiddenJson || !hiddenGlobal) return;

        const chks = cont.querySelectorAll('.hs-chk-acred-prod');
        if (chks.length === 0) {
            const fb = document.getElementById('hs_chk_acred_fallback');
            const on = !!(fb && fb.checked);
            hiddenJson.value = '';
            hiddenGlobal.value = on ? '1' : '0';
            const pill = cont.querySelector('.hs-acred-pill');
            if (pill) {
                pill.textContent = on ? 'Con sello PJLA' : 'Formato clásico sin logo';
                pill.style.background = on ? '#dcfce7' : '#f1f5f9';
                pill.style.color = on ? '#166534' : '#475569';
            }
            return;
        }

        const mapa = {};
        let alguno = false;
        chks.forEach(function (chk) {
            const idDet = chk.getAttribute('data-id-detalle');
            const on = !!chk.checked;
            if (idDet) {
                mapa[String(idDet)] = on ? 1 : 0;
            }
            if (on) alguno = true;
            const card = chk.closest('.hs-acred-prod-card');
            if (card) {
                card.style.borderColor = on ? '#16a34a' : '#cbd5e1';
                const pill = card.querySelector('.hs-acred-pill');
                if (pill) {
                    pill.textContent = on ? 'Acreditado · Con sello PJLA' : 'No acreditado · Formato clásico';
                    pill.style.background = on ? '#dcfce7' : '#f1f5f9';
                    pill.style.color = on ? '#166534' : '#475569';
                }
            }
        });
        hiddenJson.value = JSON.stringify(mapa);
        hiddenGlobal.value = alguno ? '1' : '0';
    }

    function seleccionarTodosAcreditacionHS(marcar) {
        const cont = document.getElementById('hs_lista_acreditacion_productos');
        if (!cont) return;
        cont.querySelectorAll('.hs-chk-acred-prod').forEach(function (chk) {
            chk.checked = !!marcar;
        });
        sincronizarAcreditacionProductosHS();
    }

    function toggleFirmaAdicionalRTFM13(forzarEstado) {
        const hiddenEl = document.getElementById('hs_incluir_firma_adicional');
        const panelEl = document.getElementById('panel_firma_adicional_rtfm13');
        const btnEl = document.getElementById('btn_toggle_firma_adicional_rtfm13');
        if (!hiddenEl || !panelEl || !btnEl) return;
        const actual = hiddenEl.value === '1';
        const activar = (typeof forzarEstado === 'boolean') ? forzarEstado : !actual;
        hiddenEl.value = activar ? '1' : '0';
        panelEl.style.display = activar ? 'block' : 'none';
        if (activar) {
            btnEl.classList.remove('btn-outline-primary');
            btnEl.classList.add('btn-primary');
            btnEl.innerHTML = '<i class="fa-solid fa-check me-1"></i> Firma adicional activa (quitar)';
        } else {
            btnEl.classList.remove('btn-primary');
            btnEl.classList.add('btn-outline-primary');
            btnEl.innerHTML = '<i class="fa-solid fa-plus me-1"></i> Agregar espacio de firma';
        }
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function recalcularConsecutivoMuestra(prefix = prefijoMuestraActual) {
        const tbody = document.getElementById('hs-tbody-muestras');
        if (!tbody) return siguienteConsecutivoMuestraInicial;
        let max = 0;
        const regex = new RegExp(`^${prefix}-(\\d+)-(\\d{2}|\\d{4})$`, 'i');
        tbody.querySelectorAll('input[name="m_nombre[]"]').forEach(input => {
            const val = (input.value || '').trim();
            const m = val.match(regex);
            if (m) {
                const num = parseInt(m[1], 10);
                if (num > max) max = num;
            }
        });
        return Math.max(max + 1, siguienteConsecutivoMuestraInicial);
    }

    function mostrarEstadoVacioMuestras() {
        const tbody = document.getElementById('hs-tbody-muestras');
        if (!tbody) return;
        tbody.innerHTML = `
            <tr id="fila-sin-muestras">
                <td colspan="8" style="text-align:center; padding:36px 16px; color:#64748b; background:#f8fafc; border-radius:8px;">
                    <div style="font-size:32px; color:#94a3b8; margin-bottom:8px;"><i class="fa-solid fa-vial-circle-check"></i></div>
                    <div style="font-size:14px; font-weight:700; color:#1e293b;">No hay especímenes registrados en esta hoja</div>
                    <div style="font-size:12px; color:#64748b; margin-top:4px;">Haga clic en el botón azul <strong>"+ Agregar Muestra"</strong> para ingresar los especímenes recibidos o recolectados en campo.</div>
                </td>
            </tr>
        `;
        actualizarContadorEspecimenes();
    }

    function agregarFilaMuestraModal(tipo = null, nom = '', desc = '', info = '', ensayoId = null, plantillaId = null, seleccionManual = 0, motivoCambio = '', bloqueado = 0, codigoPlantillaPrevia = '', nombrePlantillaPrevia = '', idDetalleCot = 0, hojaCampoInfo = null) {
        const tbody = document.getElementById('hs-tbody-muestras');
        if (!tbody) return;

        // Quitar fila de estado vacío si existe
        const filaVacia = document.getElementById('fila-sin-muestras');
        if (filaVacia) filaVacia.remove();

        const esCompactacion = !!window.esCompactacionHojaActual;
        const prefijo = tipo || prefijoMuestraActual || 'MC';

        if (nom === '') {
            const nextNum = recalcularConsecutivoMuestra(prefijo);
            const consecutiveStr = String(nextNum).padStart(4, '0');
            nom = `${prefijo}-${consecutiveStr}-${anioActual2Digitos}`;
            siguienteConsecutivoMuestra = nextNum + 1;
            if (desc === '') {
                desc = (prefijo === 'MS') ? 'Muestra entregada en laboratorio' : 'Muestra tomada en campo';
            }
            if (info === '') {
                info = (prefijo === 'MS') ? 'Recepción Lab Central' : (esCompactacion ? 'Ensayo in situ' : 'Muestreo en Obra');
            }
        }

        // Si no se especificó plantillaId pero hay una seleccionada en el selector general, usarla
        if (!plantillaId) {
            const selGlobal = document.getElementById('select_plantilla_global');
            if (selGlobal && selGlobal.value) {
                plantillaId = selGlobal.value;
            }
        }

        // Obtener datos legibles de la plantilla asignada
        let etiquetaPlantilla = 'Sin plantilla asignada';
        let codigoPlantilla = codigoPlantillaPrevia || '';
        if (codigoPlantillaPrevia || nombrePlantillaPrevia) {
            etiquetaPlantilla = codigoPlantillaPrevia ? `${codigoPlantillaPrevia} · ${nombrePlantillaPrevia}` : nombrePlantillaPrevia;
        }
        if (plantillaId && Array.isArray(window.plantillasCache) && window.plantillasCache.length > 0) {
            const plt = window.plantillasCache.find(p => String(p.id) === String(plantillaId));
            if (plt) {
                codigoPlantilla = plt.codigo || '';
                etiquetaPlantilla = plt.codigo ? `${plt.codigo} · ${plt.nombre}` : plt.nombre;
            }
        }

        const ensayoFinal = ensayoId || window.productoHojaIdActual || 1;
        const productosOSRaw = Array.isArray(window.productosPermitidosActuales) ? window.productosPermitidosActuales : [];
        const productosOSTec = productosOSRaw.filter(p => parseInt(p.id_producto || 0, 10) > 0);
        const productosOS = productosOSTec.length > 0 ? productosOSTec : productosOSRaw;
        const idDetSel = parseInt(idDetalleCot || 0, 10) || 0;
        let optsProdHtml = '<option value="">-- Definir después --</option>';
        productosOS.forEach(p => {
            const pId = parseInt(p.id_detalle_cotizacion || 0, 10);
            const pLbl = (p.codigo_servicio && String(p.codigo_servicio).toUpperCase() !== 'N/A' ? '[' + p.codigo_servicio + '] ' : '') + (p.descripcion_ensayo || 'Ensayo');
            const selAttr = (idDetSel > 0 && pId === idDetSel) ? ' selected' : '';
            optsProdHtml += `<option value="${pId}" data-prod-id="${parseInt(p.id_producto || 0, 10)}"${selAttr}>${escapeHtml(pLbl)}</option>`;
        });

        const esReplica = /-CR$/i.test(String(nom || '').trim());
        const muestraOrigen = esReplica ? String(nom || '').trim().replace(/-CR$/i, '') : '';

        const tr = document.createElement('tr');
        tr.dataset.esReplica = esReplica ? '1' : '0';
        tr.dataset.muestraOrigen = muestraOrigen;
        if (esReplica) {
            tr.style.background = '#f0fdfa';
        }
        tr.innerHTML = `
            <td style="text-align:center; vertical-align:middle;">
                <input type="checkbox" class="chk-sel-muestra-rtfm13" ${bloqueado ? 'disabled' : ''} onchange="if(typeof actualizarBarraSeleccionLoteRTFM13==='function') actualizarBarraSeleccionLoteRTFM13();" style="cursor:pointer; width:15px; height:15px;">
            </td>
            <td style="vertical-align:middle;">
                <div style="display:flex; align-items:center; gap:6px;">
                    ${esReplica
                        ? '<span class="badge" style="background:#0f766e; color:#ffffff; font-size:10px; font-weight:800; padding:4px 6px; border-radius:4px;" title="Réplica interna de Control de Calidad (-CR)">CR</span>'
                        : `<span class="badge ${prefijo === 'MS' ? 'bg-secondary' : 'bg-primary'}" style="font-size:10.5px; font-weight:700; padding:4px 6px; border-radius:4px;">${escapeHtml(prefijo)}</span>`
                    }
                    <input type="text" name="m_nombre[]" value="${nom}" readonly required class="rtfm13-input rtfm13-input-mono" style="padding:6px 10px; font-size:12px; height:36px; color:${esReplica ? '#0f766e' : 'var(--rtfm13-azul)'}; background:${esReplica ? '#ccfbf1' : '#f8fafc'}; cursor:not-allowed;" title="${esReplica ? 'Réplica interna de Control de Calidad (-CR) de ' + escapeHtml(muestraOrigen) : 'Código consecutivo oficial asignado por el sistema'}">
                </div>
                <input type="hidden" name="m_es_replica[]" value="${esReplica ? 1 : 0}">
                <input type="hidden" name="m_muestra_origen[]" value="${escapeHtml(muestraOrigen)}">
                <input type="hidden" name="m_ensayo_id[]" value="${ensayoFinal}" class="input-ensayo-muestra">
                <input type="hidden" name="m_plantilla_id[]" value="${plantillaId || ''}" class="input-plantilla-muestra">
                <input type="hidden" name="m_seleccion_manual[]" value="${seleccionManual}">
                <input type="hidden" name="m_motivo_cambio[]" value="${escapeHtml(motivoCambio)}">
                <input type="hidden" name="m_bloqueado[]" value="${bloqueado}">
            </td>
            <td style="vertical-align:middle;">
                <input type="text" name="m_desc[]" value="${escapeHtml(desc)}" class="rtfm13-input" style="height:36px; font-size:12.5px;" required placeholder="Ubicación o elemento (ej: Columna Eje C-3)">
                ${motivoCambio ? `<div style="font-size:10px; color:#b45309; margin-top:2px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" title="${escapeHtml(motivoCambio)}"><i class="fa-solid fa-triangle-exclamation"></i> ${escapeHtml(motivoCambio)}</div>` : ''}
            </td>
            <td style="vertical-align:middle;">
                <input type="text" name="m_info[]" value="${escapeHtml(info)}" class="rtfm13-input" style="height:36px; font-size:12.5px;" placeholder="Edad / Estado (ej: 7 días, húmeda)">
            </td>
            <td style="vertical-align:middle;">
                <select name="m_detalle_cotizacion[]" class="rtfm13-input select-destino-muestra" style="height:36px; font-size:12px; padding:4px 8px;" ${bloqueado ? 'disabled' : ''} onchange="(function(sel){ const opt = sel.options[sel.selectedIndex]; const prodId = opt ? parseInt(opt.getAttribute('data-prod-id') || '0', 10) : 0; const trCur = sel.closest('tr'); const inpEns = trCur?.querySelector('.input-ensayo-muestra'); if (inpEns && prodId > 0) inpEns.value = String(prodId); if (typeof sincronizarProductoReplicaConOrigenRTFM13 === 'function') sincronizarProductoReplicaConOrigenRTFM13(trCur); if (typeof sincronizarResumenDistribuidorRTFM13 === 'function') sincronizarResumenDistribuidorRTFM13(); })(this)">
                    ${optsProdHtml}
                </select>
            </td>
            <td style="text-align:center; vertical-align:middle;">
                ${esReplica
                    ? '<span style="display:inline-flex; align-items:center; gap:4px; padding:3px 7px; border-radius:10px; background:#ccfbf1; color:#115e59; font-size:10.5px; font-weight:800;" title="Réplica interna de Control de Calidad (-CR)"><i class="fa-solid fa-vials"></i> RÉPLICA</span>'
                    : `<input type="checkbox" class="chk-replica-rtfm13" ${bloqueado ? 'disabled' : ''} onchange="toggleReplicaFilaRTFM13(this)" title="Marcar para generar réplica interna (-CR) de esta muestra" style="width:17px; height:17px; accent-color:#0f766e; cursor:${bloqueado ? 'not-allowed' : 'pointer'};">`
                }
            </td>
            <td style="text-align:center; vertical-align:middle; white-space:nowrap;">
                ${bloqueado ? 
                    '<span class="badge bg-light text-muted border" style="font-size:10px; font-weight:700; padding:4px 8px;"><i class="fa-solid fa-lock me-1"></i>Bloqueado</span>' 
                    : 
                    `<button type="button" class="btn btn-sm btn-outline-danger" style="padding:4px 8px; font-size:12px; border-radius:6px;" onclick="eliminarFilaMuestraModal(this)" title="${esReplica ? 'Eliminar réplica (-CR)' : 'Eliminar muestra'}"><i class="fa-solid fa-trash"></i></button>`
                }
            </td>
        `;
        tbody.appendChild(tr);
        tr.querySelectorAll('input[name="m_desc[]"], input[name="m_info[]"], select[name="m_detalle_cotizacion[]"]').forEach(el => {
            el.addEventListener('keydown', (e) => {
                if (el.tagName === 'SELECT' && (e.key === 'ArrowUp' || e.key === 'ArrowDown') && !e.ctrlKey && !e.altKey) return;
                manejarNavegacionFlechasTabla(e, tbody, 'input[name="m_desc[]"], input[name="m_info[]"], select[name="m_detalle_cotizacion[]"]');
            });
        });
        actualizarContadorEspecimenes();
        if (typeof sincronizarResumenDistribuidorRTFM13 === 'function') sincronizarResumenDistribuidorRTFM13();
    }

    function eliminarFilaMuestraModal(btn) {
        const tr = btn.closest('tr');
        if (tr) {
            const esRep = tr.dataset?.esReplica === '1';
            const codElim = (tr.querySelector('input[name="m_nombre[]"]')?.value || '').trim().toUpperCase();
            if (!esRep && codElim) {
                document.querySelectorAll('#hs-tbody-muestras tr').forEach(r => {
                    const rOrig = String(r.dataset?.muestraOrigen || '').trim().toUpperCase();
                    if (r.dataset?.esReplica === '1' && rOrig === codElim) {
                        r.remove();
                    }
                });
            }
            tr.remove();
        }
        siguienteConsecutivoMuestra = recalcularConsecutivoMuestra();
        actualizarContadorEspecimenes();
        const tbody = document.getElementById('hs-tbody-muestras');
        if (tbody && tbody.querySelectorAll('tr').length === 0) {
            mostrarEstadoVacioMuestras();
        }
        if (typeof sincronizarResumenDistribuidorRTFM13 === 'function') sincronizarResumenDistribuidorRTFM13();
    }

    // Funciones del Desplegable Interactivo AJAX de Plantillas
    window.plantillasCache = [];
    window.plantillaFiltroCategoria = 'todos';

    function escapeJs(str) {
        if (!str) return '';
        return String(str).replace(/\\/g, '\\\\').replace(/'/g, "\\'").replace(/"/g, '&quot;');
    }

    function poblarSelectorPlantillaGlobal(ensayoOProductoId, clienteId, plantillaSugeridaPrevia = null) {
        const hiddenInput = document.getElementById('select_plantilla_global');
        const listaCont = document.getElementById('lista_resultados_plantillas_ajax');
        if (!hiddenInput) return;

        if (listaCont) {
            listaCont.innerHTML = '<div style="padding:15px; text-align:center; color:#64748b; font-size:12px;"><i class="fa-solid fa-spinner fa-spin me-2 text-primary"></i>Cargando plantillas aprobadas...</div>';
        }

        const cid = clienteId || window.clienteIdActualHoja || '';
        let ensayoIdParam = 0;
        if (typeof ensayoOProductoId === 'number' || typeof ensayoOProductoId === 'string') {
            ensayoIdParam = parseInt(ensayoOProductoId, 10) || 0;
        } else if (Array.isArray(ensayoOProductoId) && ensayoOProductoId.length > 0) {
            ensayoIdParam = parseInt(ensayoOProductoId[0].id, 10) || 0;
        }
        if (ensayoIdParam <= 0) {
            ensayoIdParam = window.productoHojaIdActual || 0;
        }

        fetch(`/Cycsa/publico/plantillas/disponibles?ensayo_id=${ensayoIdParam}&cliente_id=${cid}`)
            .then(r => r.json())
            .then(res => {
                if (res.status === 'success' && Array.isArray(res.plantillas) && res.plantillas.length > 0) {
                    window.plantillasCache = res.plantillas;
                    
                    // Actualizar contadores
                    const total = res.plantillas.length;
                    const clienteCount = res.plantillas.filter(p => p.es_variante_cliente == 1).length;
                    const servicioCount = res.plantillas.filter(p => p.es_variante_cliente != 1 && p.es_del_ensayo == 1).length;
                    
                    const elTotal = document.getElementById('cnt_plt_todas');
                    if (elTotal) elTotal.innerText = total;
                    const elCli = document.getElementById('cnt_plt_cliente');
                    if (elCli) elCli.innerText = clienteCount;
                    const elSrv = document.getElementById('cnt_plt_servicio');
                    if (elSrv) elSrv.innerText = servicioCount;

                    // Renderizar lista en el panel desplegable
                    renderizarListaDropdownPlantillas(window.plantillasCache);

                    // Seleccionar plantilla sugerida si no hay una elegida
                    const sugerida = plantillaSugeridaPrevia || res.plantilla_sugerida;
                    if (!hiddenInput.value && sugerida) {
                        seleccionarPlantillaGlobal(sugerida.id, sugerida.codigo, sugerida.nombre, sugerida.norma, false);
                    }
                } else {
                    window.plantillasCache = [];
                    if (listaCont) {
                        listaCont.innerHTML = '<div style="padding:15px; text-align:center; color:#94a3b8; font-size:12px;"><i class="fa-solid fa-circle-exclamation me-2"></i>No hay plantillas aprobadas en el sistema.</div>';
                    }
                }
            })
            .catch(err => {
                console.error(err);
                if (listaCont) {
                    listaCont.innerHTML = '<div style="padding:15px; text-align:center; color:#ef4444; font-size:12px;"><i class="fa-solid fa-triangle-exclamation me-2"></i>Error al cargar plantillas del servidor.</div>';
                }
            });
    }

    function renderizarListaDropdownPlantillas(plantillas) {
        const listaCont = document.getElementById('lista_resultados_plantillas_ajax');
        if (!listaCont) return;

        // Filtrar según pestaña de categoría
        let filtradas = plantillas;
        if (window.plantillaFiltroCategoria === 'cliente') {
            filtradas = plantillas.filter(p => p.es_variante_cliente == 1);
        } else if (window.plantillaFiltroCategoria === 'servicio') {
            filtradas = plantillas.filter(p => p.es_variante_cliente != 1 && p.es_del_ensayo == 1);
        }

        if (filtradas.length === 0) {
            listaCont.innerHTML = '<div style="padding:15px; text-align:center; color:#94a3b8; font-size:12px;"><i class="fa-solid fa-filter me-2"></i>No se encontraron plantillas para esta categoría o búsqueda.</div>';
            return;
        }

        const hiddenVal = document.getElementById('select_plantilla_global')?.value || '';

        let html = '';
        filtradas.forEach(p => {
            const isSelected = String(p.id) === String(hiddenVal);
            const esCliente = p.es_variante_cliente == 1;
            const esServicio = p.es_del_ensayo == 1;

            html += `
                <div class="item-plantilla-ajax" onclick="seleccionarPlantillaGlobal(${p.id}, '${escapeJs(p.codigo)}', '${escapeJs(p.nombre)}', '${escapeJs(p.norma || '')}', true)" 
                     style="padding:8px 10px; border-radius:6px; cursor:pointer; margin-bottom:4px; display:flex; align-items:center; justify-content:space-between; background:${isSelected ? '#f0fdf4' : '#ffffff'}; border:1px solid ${isSelected ? '#86efac' : '#f1f5f9'}; transition:all 0.15s;" 
                     onmouseover="if (!this.classList.contains('selected')) { this.style.background='#f8fafc'; this.style.borderColor='#cbd5e1'; }" 
                     onmouseout="if (!this.classList.contains('selected')) { this.style.background='${isSelected ? '#f0fdf4' : '#ffffff'}'; this.style.borderColor='${isSelected ? '#86efac' : '#f1f5f9'}'; }">
                    <div style="display:flex; align-items:center; gap:9px; flex:1; min-width:0;">
                        <div style="width:32px; height:32px; border-radius:6px; background:${esCliente ? '#fef3c7' : (esServicio ? '#dbeafe' : '#f1f5f9')}; color:${esCliente ? '#d97706' : (esServicio ? '#1d4ed8' : '#475569')}; display:flex; align-items:center; justify-content:center; font-size:13px; flex-shrink:0;">
                            <i class="fa-solid ${esCliente ? 'fa-star' : (esServicio ? 'fa-bullseye' : 'fa-file-lines')}"></i>
                        </div>
                        <div style="overflow:hidden; text-overflow:ellipsis; white-space:nowrap; flex:1;">
                            <div style="display:flex; align-items:center; gap:6px;">
                                <span class="badge" style="background:#0284c7; color:white; font-size:10px; font-weight:700; padding:2px 6px; border-radius:4px;">${escapeHtml(p.codigo)}</span>
                                <span style="font-size:12.5px; font-weight:600; color:#0f172a; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">${escapeHtml(p.nombre)}</span>
                            </div>
                            <div style="font-size:11px; color:#64748b; margin-top:2px; display:flex; align-items:center; gap:6px;">
                                ${p.norma ? `<span><i class="fa-solid fa-bookmark me-1 text-secondary" style="font-size:10px;"></i>${escapeHtml(p.norma)}</span>` : ''}
                                ${esCliente ? '<span class="text-warning font-weight-bold" style="color:#d97706;"><i class="fa-solid fa-star me-1"></i>Variante Cliente</span>' : ''}
                                ${esServicio && !esCliente ? '<span class="text-primary" style="color:#0284c7;"><i class="fa-solid fa-check-circle me-1"></i>Recomendada</span>' : ''}
                            </div>
                        </div>
                    </div>
                    <div style="margin-left:8px; flex-shrink:0;">
                        ${isSelected ? '<span class="badge bg-success" style="background:#16a34a; color:white; font-size:11px; padding:3px 8px; border-radius:4px;"><i class="fa-solid fa-check me-1"></i>Activa</span>' : '<span style="font-size:11px; color:#94a3b8;"><i class="fa-solid fa-arrow-right"></i></span>'}
                    </div>
                </div>
            `;
        });
        listaCont.innerHTML = html;
    }

    function filtrarPlantillasAjax(query) {
        const q = (query || '').toLowerCase().trim();
        if (!q) {
            renderizarListaDropdownPlantillas(window.plantillasCache);
            return;
        }

        const filtradas = window.plantillasCache.filter(p => {
            const cod = (p.codigo || '').toLowerCase();
            const nom = (p.nombre || '').toLowerCase();
            const nrm = (p.norma || '').toLowerCase();
            return cod.includes(q) || nom.includes(q) || nrm.includes(q);
        });
        renderizarListaDropdownPlantillas(filtradas);
    }

    function filtrarCategoriaPlantilla(categoria, btn) {
        window.plantillaFiltroCategoria = categoria;
        document.querySelectorAll('.btn-filtro-plt').forEach(b => {
            b.style.background = '#f8fafc';
            b.style.color = '#475569';
            b.style.borderColor = '#cbd5e1';
        });
        if (btn) {
            btn.style.background = '#0284c7';
            btn.style.color = '#ffffff';
            btn.style.borderColor = '#0284c7';
        }
        const query = document.getElementById('input_buscar_plantilla_ajax')?.value || '';
        filtrarPlantillasAjax(query);
    }

    function seleccionarPlantillaGlobal(id, codigo, nombre, norma, sincronizar = false) {
        const hiddenInput = document.getElementById('select_plantilla_global');
        const triggerTexto = document.getElementById('texto_plantilla_seleccionada');
        if (hiddenInput) hiddenInput.value = id;

        if (triggerTexto) {
            triggerTexto.innerHTML = `
                <span class="badge" style="background:#0284c7; color:white; font-size:10px; font-weight:700; padding:2px 6px; border-radius:4px; margin-right:4px;">${escapeHtml(codigo)}</span>
                <span style="font-size:12px; font-weight:700; color:#0f172a;">${escapeHtml(nombre)}</span>
                ${norma ? `<span style="font-size:11px; color:#64748b; margin-left:4px;">(${escapeHtml(norma)})</span>` : ''}
            `;
        }

        cerrarDropdownPlantillasGlobal();

        // Si se pide sincronizar, auto-asignar a filas existentes que no tengan plantilla
        if (sincronizar) {
            const tbodyAuto = document.getElementById('hs-tbody-muestras');
            if (tbodyAuto) {
                tbodyAuto.querySelectorAll('tr:not(#fila-sin-muestras)').forEach(tr => {
                    const inpPlt = tr.querySelector('input[name="m_plantilla_id[]"]');
                    if (inpPlt && !inpPlt.value) {
                        inpPlt.value = id;
                        const badgePlt = tr.querySelector('.badge-plt-display');
                        if (badgePlt) {
                            badgePlt.innerHTML = `<i class="fa-solid fa-file-waveform me-1"></i>${escapeHtml(codigo || nombre)}`;
                            badgePlt.title = `${codigo} · ${nombre}`;
                            badgePlt.style.background = '#e0f2fe';
                            badgePlt.style.color = '#0369a1';
                            badgePlt.style.borderColor = '#bae6fd';
                        }
                    }
                });
            }
        }
    }

    function toggleDropdownPlantillasGlobal() {
        const panel = document.getElementById('dropdown_plantillas_panel');
        if (!panel) return;
        if (panel.style.display === 'none' || !panel.style.display) {
            panel.style.display = 'block';
            const input = document.getElementById('input_buscar_plantilla_ajax');
            if (input) {
                input.value = '';
                renderizarListaDropdownPlantillas(window.plantillasCache);
                setTimeout(() => input.focus(), 50);
            }
        } else {
            panel.style.display = 'none';
        }
    }

    function cerrarDropdownPlantillasGlobal() {
        const panel = document.getElementById('dropdown_plantillas_panel');
        if (panel) panel.style.display = 'none';
    }

    // Cerrar desplegable interactivo al hacer clic fuera de él
    document.addEventListener('click', function(event) {
        const panel = document.getElementById('dropdown_plantillas_panel');
        const trigger = document.getElementById('trigger_plantilla_global');
        if (panel && panel.style.display === 'block') {
            if (!panel.contains(event.target) && !trigger.contains(event.target)) {
                cerrarDropdownPlantillasGlobal();
            }
        }
    });

    function aplicarPlantillaATodasLasMuestras() {
        const selGlobal = document.getElementById('select_plantilla_global');
        if (!selGlobal || !selGlobal.value) {
            alert('Por favor seleccione primero una plantilla del selector interactivo.');
            return;
        }

        const plantillaId = selGlobal.value;
        const tbody = document.getElementById('hs-tbody-muestras');
        if (!tbody) return;

        const filas = tbody.querySelectorAll('tr:not(#fila-sin-muestras)');
        if (filas.length === 0) {
            alert('No hay muestras en la tabla para asignar la plantilla. Haga clic en "+ Agregar Muestra" primero.');
            return;
        }

        let codigoPlt = '';
        let textoPlt = 'Plantilla asignada';
        if (Array.isArray(window.plantillasCache)) {
            const plt = window.plantillasCache.find(p => String(p.id) === String(plantillaId));
            if (plt) {
                codigoPlt = plt.codigo || '';
                textoPlt = plt.codigo ? `${plt.codigo} · ${plt.nombre}` : plt.nombre;
            }
        }

        let aplicadas = 0;
        let bloqueadas = 0;

        filas.forEach(tr => {
            const inpBloqueado = tr.querySelector('input[name="m_bloqueado[]"]');
            if (inpBloqueado && inpBloqueado.value === '1') {
                bloqueadas++;
                return;
            }

            const inpPlt = tr.querySelector('input[name="m_plantilla_id[]"]');
            if (inpPlt) {
                inpPlt.value = plantillaId;
                aplicadas++;
            }

            const badgePlt = tr.querySelector('.badge-plt-display');
            if (badgePlt) {
                badgePlt.innerHTML = `<i class="fa-solid fa-file-waveform me-1"></i>${escapeHtml(codigoPlt || textoPlt)}`;
                badgePlt.title = textoPlt;
                badgePlt.style.background = '#e0f2fe';
                badgePlt.style.color = '#0369a1';
                badgePlt.style.borderColor = '#bae6fd';
            }

            // Efecto visual de confirmación instantánea (destello verde)
            tr.style.transition = 'background-color 0.4s ease';
            tr.style.backgroundColor = '#dcfce7';
            setTimeout(() => {
                tr.style.backgroundColor = '';
            }, 1200);
        });

        if (bloqueadas > 0) {
            alert(`Se aplicó la plantilla general a ${aplicadas} muestra(s). Nota: ${bloqueadas} muestra(s) ya estaban congeladas por recepción de laboratorio y no se modificaron.`);
        }
    }

    function abrirPreviewPlantillaGlobal() {
        const selGlobal = document.getElementById('select_plantilla_global');
        if (!selGlobal || !selGlobal.value) {
            alert('Seleccione una plantilla del selector general para ver su vista previa.');
            return;
        }
        abrirModalPreviewPlantilla(selGlobal.value);
    }

    function replicarPlantillaFilaATodas(btn) {
        const trOrigen = btn.closest('tr');
        if (!trOrigen) return;
        const selOrigen = trOrigen.querySelector('select[name="m_plantilla_id[]"]');
        if (!selOrigen || !selOrigen.value) {
            alert('Esta fila no tiene una plantilla seleccionada para replicar.');
            return;
        }

        const plantillaId = selOrigen.value;
        const plantillaText = selOrigen.options[selOrigen.selectedIndex]?.text || '';

        // Sincronizar el selector general
        const selGlobal = document.getElementById('select_plantilla_global');
        if (selGlobal) {
            let optExists = false;
            for (let i = 0; i < selGlobal.options.length; i++) {
                if (selGlobal.options[i].value == plantillaId) {
                    selGlobal.selectedIndex = i;
                    optExists = true;
                    break;
                }
            }
            if (!optExists && plantillaText) {
                const newOpt = document.createElement('option');
                newOpt.value = plantillaId;
                newOpt.textContent = plantillaText;
                newOpt.selected = true;
                selGlobal.appendChild(newOpt);
            }
        }

        aplicarPlantillaATodasLasMuestras();
    }

    function actualizarPlantillasDeFila(selectEnsayo) {
        const tr = selectEnsayo.closest('tr');
        const selectPlantilla = tr.querySelector('select[name="m_plantilla_id[]"]');
        if (selectPlantilla) {
            cargarOpcionesPlantillaSelect(selectPlantilla, selectEnsayo.value, null);
        }
    }

    let selectCambiandoActual = null;
    let valorPrevioPlantilla = null;

    function guardarPlantillaPrevia(sel) {
        valorPrevioPlantilla = sel.value;
    }

    function verificarCambioPlantilla(sel) {
        const sugeridaId = sel.dataset.sugeridaId;
        const tr = sel.closest('tr');
        const inpManual = tr.querySelector('input[name="m_seleccion_manual[]"]');

        if (sugeridaId && sel.value !== sugeridaId && inpManual.value !== '1') {
            selectCambiandoActual = sel;
            document.getElementById('txtMotivoCambioModal').value = '';
            document.getElementById('errMotivoCambio').style.display = 'none';
            document.getElementById('modalMotivoCambioPlantilla').style.display = 'block';
        }
    }

    function cancelarCambioPlantillaModal() {
        if (selectCambiandoActual && valorPrevioPlantilla !== null) {
            selectCambiandoActual.value = valorPrevioPlantilla;
        }
        document.getElementById('modalMotivoCambioPlantilla').style.display = 'none';
        selectCambiandoActual = null;
    }

    function confirmarCambioPlantillaModal() {
        const txt = document.getElementById('txtMotivoCambioModal').value.trim();
        if (txt.length < 10) {
            document.getElementById('errMotivoCambio').style.display = 'block';
            return;
        }

        if (selectCambiandoActual) {
            const tr = selectCambiandoActual.closest('tr');
            tr.querySelector('input[name="m_seleccion_manual[]"]').value = '1';
            tr.querySelector('input[name="m_motivo_cambio[]"]').value = txt;
        }
        document.getElementById('modalMotivoCambioPlantilla').style.display = 'none';
        selectCambiandoActual = null;
    }

    function abrirPreviewPlantillaFila(btn) {
        const tr = btn.closest('tr');
        const sel = tr.querySelector('select[name="m_plantilla_id[]"]');
        const pid = sel ? sel.value : null;

        if (!pid) {
            alert('Seleccione primero una plantilla para ver su maqueta.');
            return;
        }

        const contenedor = document.getElementById('contenidoVerPlantillaReadOnly');
        contenedor.innerHTML = '<div style="text-align:center; padding:40px;"><i class="fa-solid fa-spinner fa-spin fa-2x text-primary"></i><div style="color:#64748b; margin-top:8px; font-size:12px;">Cargando formato oficial...</div></div>';
        document.getElementById('modalVerPlantillaReadOnly').style.display = 'block';

        fetch(`/Cycsa/publico/plantillas/preview-modal?id=${pid}`)
            .then(r => r.json())
            .then(data => {
                if (data.status === 'success') {
                    contenedor.innerHTML = data.html;
                } else {
                    contenedor.innerHTML = `<div style="background:#fee2e2; color:#b91c1c; padding:15px; border-radius:8px;">${data.message}</div>`;
                }
            })
            .catch(() => {
                contenedor.innerHTML = `<div style="background:#fee2e2; color:#b91c1c; padding:15px; border-radius:8px;">Error al cargar la plantilla.</div>`;
            });
    }

    function cerrarVerPlantillaReadOnly() {
        document.getElementById('modalVerPlantillaReadOnly').style.display = 'none';
    }

    // Validación obligatoria en el envío del formulario RT-FM-13
    document.addEventListener('DOMContentLoaded', () => {
        // Inicializar dropdowns de acciones con estrategia fixed para evitar clipping por overflow
        if (typeof bootstrap !== 'undefined' && bootstrap.Dropdown) {
            document.querySelectorAll('.dropdown-btn-mas').forEach(function(btn) {
                try {
                    new bootstrap.Dropdown(btn, {
                        boundary: 'viewport',
                        popperConfig: function(defaultBsPopperConfig) {
                            return Object.assign({}, defaultBsPopperConfig, { strategy: 'fixed' });
                        }
                    });
                } catch (e) {}
            });
        }
        const formHS = document.getElementById('form-hoja-solicitud');
        if (formHS) {
            formHS.addEventListener('submit', function(e) {
                const isRecepcion = document.getElementById('chk_confirmar_recepcion_lims')?.checked;
                if (isRecepcion) {
                    let faltaPlantilla = false;
                    let nombreFaltante = '';
                    document.querySelectorAll('#hs-tbody-muestras tr').forEach(tr => {
                        const selPlt = tr.querySelector('select[name="m_plantilla_id[]"]');
                        const inpNom = tr.querySelector('input[name="m_nombre[]"]');
                        if (selPlt && (!selPlt.value || selPlt.value === '0')) {
                            faltaPlantilla = true;
                            nombreFaltante = inpNom ? inpNom.value : 'Espécimen';
                        }
                    });
                    if (faltaPlantilla) {
                        e.preventDefault();
                        rehabilitarBotonesEnvioHoja();
                        alert(`Validación ISO 17025:\n\nLa muestra "${nombreFaltante}" no tiene asignada una plantilla de ensayo aprobada.\nNo se puede admitir la recepción física sin plantilla vinculada.`);
                        return false;
                    }
                }
            });
        }
    });

    
    const BLOQUEAR_REQ_POR_WHITELIST = false;

    function aplicarFiltroWhitelistReq(ensayos, esNueva) {
        const colConc = document.getElementById('hs_col_concreto');
        const colSuel = document.getElementById('hs_col_suelo');

        const mapaCheckboxes = {
            'req_resistencia_concreto': ['hs_req_concreto', 'hs_req_resistencia_concreto'],
            'req_resistencia_adoquin': ['hs_req_adoquin', 'hs_req_resistencia_adoquin'],
            'req_resistencia_bloques': ['hs_req_bloques', 'hs_req_resistencia_bloques'],
            'req_granulometria': ['hs_req_granulometria'],
            'req_limites_atterberg': ['hs_req_limites', 'hs_req_limites_atterberg'],
            'req_humedad': ['hs_req_humedad'],
            'req_resistencia_corte': ['hs_req_resistencia_corte', 'hs_req_corte'],
            'req_clasificacion_sucs_hr': ['hs_req_clasificacion_sucs_hr', 'hs_req_sucs'],
            'req_proctor_sm': ['hs_req_proctor', 'hs_req_proctor_sm'],
            'req_infiltracion': ['hs_req_infiltracion'],
            'req_cbr': ['hs_req_cbr'],
            'req_densidad': ['hs_req_densidad'],
            'req_otros_materiales': ['hs_req_otros_materiales', 'hs_req_otros_mat']
        };

        // Si no hay whitelist o es legado (ensayos vacío/null), permitir todo
        if (!Array.isArray(ensayos) || ensayos.length === 0) {
            Object.values(mapaCheckboxes).flat().forEach(id => {
                const el = document.getElementById(id);
                if (el) {
                    el.disabled = false;
                    if (el.parentElement) el.parentElement.style.opacity = '1';
                }
            });
            if (colConc) { colConc.style.opacity = '1'; colConc.style.border = '1px solid #e2e8f0'; colConc.style.background = '#f8fafc'; }
            if (colSuel) { colSuel.style.opacity = '1'; colSuel.style.border = '1px solid #e2e8f0'; colSuel.style.background = '#f8fafc'; }
            return;
        }

        const textoTotal = ensayos.map(e => ((e.nombre || e.nombre_ensayo || '') + ' ' + (e.norma || '') + ' ' + (e.descripcion_ensayo || '') + ' ' + (e.norma_astm || '') + ' ' + (e.procedimiento || '')).toLowerCase()).join(' ');

        const flagsPermitidos = {
            'req_resistencia_concreto': /compresi|concreto|cilindro|c39|viga|c78|c42/i.test(textoTotal),
            'req_resistencia_adoquin': /adoqu|c936/i.test(textoTotal),
            'req_resistencia_bloques': /bloque|c90|mamposter/i.test(textoTotal),
            'req_granulometria': /granulo|c136|c117/i.test(textoTotal),
            'req_limites_atterberg': /atterberg|consistencia|l[ií]mite|d4318/i.test(textoTotal),
            'req_humedad': /humedad|d2216/i.test(textoTotal),
            'req_resistencia_corte': /corte|triaxial|veleta|d3080/i.test(textoTotal),
            'req_clasificacion_sucs_hr': /sucs|clasificaci|d2487|aashto/i.test(textoTotal),
            'req_proctor_sm': /proctor|compactaci|d698|d1557/i.test(textoTotal),
            'req_infiltracion': /infiltraci|porchet|permeabil/i.test(textoTotal),
            'req_cbr': /cbr|california|d1883/i.test(textoTotal),
            'req_densidad': /densidad|cono|dens[ií]metro|d1556|d6938/i.test(textoTotal),
            'req_otros_materiales': /acero|ferroscan|metal|asfalto|otro/i.test(textoTotal)
        };

        for (const [campo, ids] of Object.entries(mapaCheckboxes)) {
            const estaPermitido = !!flagsPermitidos[campo];
            ids.forEach(id => {
                const el = document.getElementById(id);
                if (el) {
                    // ADDENDUM P0 (Abdia 2026-11-02): Parámetros libres en RT-FM-13.
                    // Los checkboxes de req_* NO se deshabilitan ni se desmarcan automáticamente.
                    // El técnico puede marcar o desmarcar libremente cualquier parámetro.
                    el.disabled = false;
                    if (el.parentElement) {
                        el.parentElement.style.opacity = '1';
                        el.parentElement.title = estaPermitido 
                            ? 'Ensayo sugerido según Orden de Servicio' 
                            : 'Parámetro adicional disponible para selección libre';
                    }
                }
            });
        }

        const tieneConcreto = flagsPermitidos['req_resistencia_concreto'] || flagsPermitidos['req_resistencia_adoquin'] || flagsPermitidos['req_resistencia_bloques'];
        const tieneSuelo = flagsPermitidos['req_granulometria'] || flagsPermitidos['req_limites_atterberg'] || flagsPermitidos['req_humedad'] || flagsPermitidos['req_densidad'] || flagsPermitidos['req_proctor_sm'] || flagsPermitidos['req_cbr'] || flagsPermitidos['req_resistencia_corte'] || flagsPermitidos['req_infiltracion'] || flagsPermitidos['req_clasificacion_sucs_hr'];

        if (colConc) {
            colConc.style.opacity = tieneConcreto ? '1' : '0.5';
            colConc.style.border = tieneConcreto ? '2px solid #0284c7' : '1px solid #e2e8f0';
            colConc.style.background = tieneConcreto ? '#f0f9ff' : '#f8fafc';
        }
        if (colSuel) {
            colSuel.style.opacity = tieneSuelo ? '1' : '0.5';
            colSuel.style.border = tieneSuelo ? '2px solid #0284c7' : '1px solid #e2e8f0';
            colSuel.style.background = tieneSuelo ? '#f0f9ff' : '#f8fafc';
        }
    }

    function cerrarModalHojaSolicitud() {
        rehabilitarBotonesEnvioHoja();
        modHS.style.display = 'none';
    }

    // =========================================================================
    // 3B. MODAL DATOS DE RECEPCIÓN POR RT-FM-13 (N HOJAS x N MUESTRAS)
    // =========================================================================
    const modRec = document.getElementById('modalDatosRecepcion');
    let recHojaActualId = 0;
    let recOsActualId = 0;
    let recCamposActuales = [];
    let recSoloLecturaActual = false;

    function abrirModalDatosRecepcion(idOS, codigoOS, idHoja = 0) {
        if (!modRec) return;
        recOsActualId = parseInt(idOS, 10) || 0;
        recHojaActualId = parseInt(idHoja, 10) || 0;
        document.getElementById('rec_os_codigo').textContent = codigoOS || ('O/S #' + idOS);
        document.getElementById('rec_feedback_msg').textContent = '';
        modRec.style.display = 'block';
        cargarDatosRecepcionHoja(recOsActualId, recHojaActualId);
    }

    function cerrarModalDatosRecepcion() {
        ocultarConfirmacionParcialRecepcion();
        if (modRec) modRec.style.display = 'none';
        if (window.recRequiereRecargaPaginaAlCerrar) {
            window.recRequiereRecargaPaginaAlCerrar = false;
            window.location.reload();
        }
    }

    function normalizarClaveJsRec(txt) {
        return String(txt || '')
            .replace(/²/g, '2')
            .replace(/³/g, '3')
            .toLowerCase()
            .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .replace(/[^a-z0-9]/g, '');
    }

    function cargarDatosRecepcionHoja(idOS, idHoja, productoFoco = null) {
        ocultarConfirmacionParcialRecepcion();
        const loading = document.getElementById('rec_loading');
        const contenido = document.getElementById('rec_contenido');
        loading.style.display = 'block';
        contenido.style.display = 'none';

        const qs = idHoja > 0 ? `id_hoja=${idHoja}` : `id_os=${idOS}`;
        fetch(`/Cycsa/publico/hojas-servicio/datos-recepcion?${qs}`, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(r => r.json())
        .then(data => {
            loading.style.display = 'none';
            if (data.status !== 'success') {
                document.getElementById('rec_feedback_msg').innerHTML = `<span style="color:#dc2626;">${escapeHtml(data.message || 'No se pudieron cargar los datos.')}</span>`;
                return;
            }
            contenido.style.display = 'block';
            renderizarModalDatosRecepcion(data, productoFoco);
        })
        .catch(() => {
            loading.style.display = 'none';
            document.getElementById('rec_feedback_msg').innerHTML = '<span style="color:#dc2626;">Error de red al cargar los datos de recepción.</span>';
        });
    }

    function esMuestraCompletaConDatosRec(datosRec, camposProd) {
        const dr = datosRec || {};
        const camposP = Array.isArray(camposProd) ? camposProd : [];
        const camposNoNombre = camposP.filter(cc => normalizarClaveJsRec(cc.nombre) !== 'nombremuestra');
        if (camposNoNombre.length > 0) {
            return camposNoNombre.some(cc => String(dr[cc.nombre] ?? '').trim() !== '');
        }
        return Object.values(dr).some(v => String(v ?? '').trim() !== '');
    }

    function renderizarModalDatosRecepcion(data, productoFoco = null) {
        const osInfo = data.os || {};
        const hoja = data.hoja || {};
        const todas = Array.isArray(data.todas_las_hojas) ? data.todas_las_hojas : [];
        recHojaActualId = parseInt(hoja.id, 10) || 0;
        recOsActualId = parseInt(osInfo.id, 10) || recOsActualId;
        recCamposActuales = Array.isArray(data.campos_recepcion) ? data.campos_recepcion : [];
        recSoloLecturaActual = !!osInfo.solo_lectura;
        window.recPrefijoHojaActual = (hoja.prefijo_muestra === 'MS') ? 'MS' : 'MC';

        document.getElementById('rec_os_codigo').textContent = osInfo.codigo_os || '--';
        document.getElementById('rec_hoja_reg').textContent = 'Reg: ' + (hoja.numero_registro || ('#' + recHojaActualId));
        document.getElementById('rec_ensayo_nombre').textContent = hoja.descripcion_ensayo || hoja.formato_nombre || '';

        const btnToggleAdd = document.getElementById('rec_btn_toggle_add_muestras');
        if (btnToggleAdd) btnToggleAdd.style.display = recSoloLecturaActual ? 'none' : 'inline-flex';
        const addPanel = document.getElementById('rec_add_muestras_panel');
        if (addPanel) addPanel.style.display = 'none';
        const drawerComp = document.getElementById('rec_completados_drawer');
        if (drawerComp) drawerComp.style.display = 'none';

        const recCompleta = parseInt(hoja.recepcion_completa || 0, 10) === 1;
        const estRevRec = String(hoja.estado_revision_recepcion || (recCompleta ? 'aprobada' : 'borrador')).toLowerCase();
        window.recEstadoRevisionActual = estRevRec;
        const badgeEtapa = document.getElementById('rec_badge_etapa');
        if (badgeEtapa) {
            if (estRevRec === 'aprobada') {
                badgeEtapa.textContent = 'Recepción aprobada';
                badgeEtapa.style.background = '#dcfce7';
                badgeEtapa.style.color = '#166534';
                badgeEtapa.style.borderColor = '#bbf7d0';
            } else if (estRevRec === 'en_revision') {
                badgeEtapa.textContent = 'En revisión (Operaciones)';
                badgeEtapa.style.background = '#e0e7ff';
                badgeEtapa.style.color = '#3730a3';
                badgeEtapa.style.borderColor = '#a5b4fc';
            } else if (estRevRec === 'devuelta') {
                badgeEtapa.textContent = 'Devuelta por Operaciones';
                badgeEtapa.style.background = '#fee2e2';
                badgeEtapa.style.color = '#991b1b';
                badgeEtapa.style.borderColor = '#fca5a5';
            } else {
                badgeEtapa.textContent = 'Recepción en borrador';
                badgeEtapa.style.background = '#f1f5f9';
                badgeEtapa.style.color = '#475569';
                badgeEtapa.style.borderColor = '#cbd5e1';
            }
        }
        const revBanner = document.getElementById('rec_estado_revision_banner');
        if (revBanner) {
            if (estRevRec === 'devuelta') {
                revBanner.style.display = 'flex';
                revBanner.style.background = '#fef2f2';
                revBanner.style.border = '1px solid #fca5a5';
                revBanner.style.color = '#991b1b';
                revBanner.innerHTML = `<div><i class="fa-solid fa-rotate-left me-1"></i> <strong>Devuelta por Operaciones para corrección:</strong> ${escapeHtml(hoja.motivo_devolucion_recepcion || 'Revise los datos de recepción y reenvíe a revisión.')}</div>`;
            } else if (estRevRec === 'en_revision') {
                revBanner.style.display = 'flex';
                revBanner.style.background = '#eef2ff';
                revBanner.style.border = '1px solid #c7d2fe';
                revBanner.style.color = '#3730a3';
                revBanner.innerHTML = `<div><i class="fa-solid fa-hourglass-half me-1"></i> <strong>Pendiente de aprobación en Operaciones:</strong> Los datos de recepción ya fueron enviados a revisión. Una vez aprobados, quedarán liberados para Laboratorio e informes.</div>`;
            } else if (estRevRec === 'aprobada') {
                revBanner.style.display = 'flex';
                revBanner.style.background = '#f0fdf4';
                revBanner.style.border = '1px solid #bbf7d0';
                revBanner.style.color = '#166534';
                const notaApr = hoja.nota_aprobacion_recepcion ? (' · Nota: ' + escapeHtml(hoja.nota_aprobacion_recepcion)) : '';
                revBanner.innerHTML = `<div><i class="fa-solid fa-shield-check me-1"></i> <strong>Datos de Recepción aprobados por Operaciones</strong>${notaApr}</div>`;
            } else {
                revBanner.style.display = 'none';
            }
        }
        const btnReabrir = document.getElementById('rec_btn_reabrir');
        const btnCompletar = document.getElementById('rec_btn_completar');
        const esSupRec = <?= in_array((int)($_SESSION['usuario_rol'] ?? 0), [1, 2, 3], true) || tienePermiso('recepcion', 'aprobar') ? 'true' : 'false' ?>;
        if (btnReabrir) {
            btnReabrir.style.display = (recCompleta && estRevRec === 'aprobada' && esSupRec && !recSoloLecturaActual) ? 'inline-flex' : 'none';
        }
        if (btnCompletar) {
            btnCompletar.style.display = (!recSoloLecturaActual && estRevRec !== 'aprobada') ? 'inline-flex' : 'none';
            btnCompletar.innerHTML = estRevRec === 'devuelta'
                ? '<i class="fa-solid fa-paper-plane"></i> Corregir y Reenviar a Revisión (Operaciones)'
                : (estRevRec === 'en_revision'
                    ? '<i class="fa-solid fa-paper-plane"></i> Actualizar y Reenviar a Revisión'
                    : '<i class="fa-solid fa-paper-plane"></i> Guardar y Enviar a Revisión (Operaciones)');
        }

        // Tabs para cambiar entre todas las RT-FM-13 de la O/S
        const tabsWrap = document.getElementById('rec_tabs_hojas_wrap');
        const tabsList = document.getElementById('rec_tabs_hojas_list');
        if (todas.length > 0) {
            tabsWrap.style.display = 'block';
            tabsList.innerHTML = todas.map(h => {
                const activa = parseInt(h.id, 10) === recHojaActualId;
                const tot = parseInt(h.total_muestras, 10) || 0;
                const comp = parseInt(h.muestras_con_datos, 10) || 0;
                const estH = String(h.estado_revision_recepcion || '').toLowerCase();
                const esDevueltaH = (estH === 'devuelta');
                const completo = !esDevueltaH && (parseInt(h.recepcion_completa || 0, 10) === 1 || (tot > 0 && comp >= tot));
                const bg = activa ? (esDevueltaH ? '#b91c1c' : '#1F3864') : (esDevueltaH ? '#fef2f2' : '#fff');
                const fg = activa ? '#fff' : (esDevueltaH ? '#991b1b' : '#0f172a');
                const br = activa ? (esDevueltaH ? '#b91c1c' : '#1F3864') : (esDevueltaH ? '#fca5a5' : '#cbd5e1');
                const badgeDevH = esDevueltaH
                    ? `<span style="margin-left:6px; padding:1px 6px; border-radius:999px; font-size:10.5px; font-weight:700; background:${activa ? 'rgba(255,255,255,0.22)' : '#fee2e2'}; color:${activa ? '#fff' : '#991b1b'};"><i class="fa-solid fa-rotate-left me-1"></i>Devuelta</span>`
                    : '';
                const badgeCount = h.requiere_datos_recepcion
                    ? `<span style="margin-left:6px; padding:1px 6px; border-radius:999px; font-size:11px; background:${activa ? 'rgba(255,255,255,0.22)' : (completo ? '#dcfce7' : '#f1f5f9')}; color:${activa ? '#fff' : (completo ? '#166534' : '#475569')};">${comp}/${tot}</span>`
                    : '';
                return `<button type="button" onclick="cargarDatosRecepcionHoja(${recOsActualId}, ${h.id})" style="border:1px solid ${br}; background:${bg}; color:${fg}; padding:6px 12px; border-radius:8px; font-size:12.5px; font-weight:600; cursor:pointer;">
                    Reg: ${escapeHtml(h.numero_registro)} · ${escapeHtml((h.descripcion_ensayo || '').substring(0, 34))}${badgeDevH}${badgeCount}
                </button>`;
            }).join('');
        } else {
            tabsWrap.style.display = 'none';
        }

        const productosOSRec = Array.isArray(data.productos_os) ? data.productos_os : [];
        const muestras = Array.isArray(data.muestras) ? data.muestras : [];

        window.recProductosOsActuales = productosOSRec;
        window.recFallbackCamposRecepcion = recCamposActuales;
        window.recFallbackCamposTecnico = Array.isArray(data.campos_tecnico) ? data.campos_tecnico : [];
        window.recAsteriscosPorDetalle = {};
        window.recColsAstSeleccionadas = new Set();
        productosOSRec.forEach(p => {
            const pIdAst = parseInt(p.id_detalle_cotizacion, 10) || 0;
            if (pIdAst > 0) {
                const rawM = (p.columnas_asteriscos_mapa && typeof p.columnas_asteriscos_mapa === 'object') ? p.columnas_asteriscos_mapa : {};
                window.recAsteriscosPorDetalle[pIdAst] = Object.assign({}, rawM);
            }
        });
        window.recEstadoMuestras = {};
        window.recOrdenMuestras = [];
        window.recMuestraGuardadaCompleta = {};
        window.recConsultandoCompletadoId = null;
        window.recMostrarCompletadasEnTab = (estRevRec === 'devuelta');

        const mapaCamposPorDet = {};
        productosOSRec.forEach(p => {
            mapaCamposPorDet[parseInt(p.id_detalle_cotizacion, 10)] = Array.isArray(p.campos_recepcion) ? p.campos_recepcion : [];
        });

        muestras.forEach(m => {
            const cod = m.codigo_muestra || '';
            if (!cod) return;
            window.recOrdenMuestras.push(cod);
            const idDetInit = parseInt(m.id_detalle_cotizacion || 0, 10) || (productosOSRec.length === 1 ? parseInt(productosOSRec[0].id_detalle_cotizacion, 10) : 0);
            const datosInit = Object.assign({}, m.datos_recepcion || {});
            window.recEstadoMuestras[cod] = {
                codigo_muestra: cod,
                descripcion_ubicacion: m.descripcion_ubicacion || '',
                observacion_edad: m.observacion_edad || '',
                id_detalle_cotizacion: idDetInit,
                datos_recepcion: datosInit,
                datos_tecnico: Object.assign({}, m.datos_tecnico || {}),
            };
            const camposDeM = idDetInit > 0 ? (mapaCamposPorDet[idDetInit] || recCamposActuales) : recCamposActuales;
            window.recMuestraGuardadaCompleta[cod] = (idDetInit > 0) && esMuestraCompletaConDatosRec(datosInit, camposDeM);
        });

        poblarSelectorAgregarMuestrasRecepcion(productoFoco);

        // Elegir pestaña inicial:
        // 1) Si viene productoFoco (ej. recién agregamos muestras a ese producto) y tiene pendientes -> abrir ese.
        // 2) Si no, primer producto con muestras pendientes.
        // 3) Si no, pestaña "Sin asignar" (0) si hay muestras sin producto.
        // 4) Si todos los productos con muestras ya están completos -> null (mostrar pantalla limpia "Todos completos").
        const tabsInfo = obtenerListaTabsProductosRecepcion();
        const tabsPendientes = tabsInfo.filter(t => t.visibleEnActivos);
        let tabInicial = null;
        if (productoFoco !== null && parseInt(productoFoco, 10) > 0) {
            const idFoco = parseInt(productoFoco, 10);
            const matchPend = tabsPendientes.find(t => t.id === idFoco);
            if (matchPend) {
                tabInicial = idFoco;
            } else if (tabsInfo.some(t => t.id === idFoco && t.total > 0)) {
                tabInicial = idFoco;
                window.recConsultandoCompletadoId = idFoco;
            }
        }
        if (tabInicial === null) {
            if (tabsPendientes.length > 0) {
                tabInicial = tabsPendientes[0].id;
            } else if (productosOSRec.length === 0 && window.recOrdenMuestras.length > 0) {
                tabInicial = 0;
            } else {
                tabInicial = null;
            }
        }
        window.recProductoTabActivo = tabInicial;
        renderizarPestanaActivaRecepcion();
    }

    function guardarEstadoTabActualEnMemoria() {
        const estado = window.recEstadoMuestras || {};
        document.querySelectorAll('#rec_tbody_muestras tr').forEach(tr => {
            const cod = tr.dataset.codigo || '';
            if (!cod || !estado[cod]) return;
            const selDest = tr.querySelector('.rec-destino-select');
            if (selDest) {
                estado[cod].id_detalle_cotizacion = parseInt(selDest.value || '0', 10) || 0;
            }
            tr.querySelectorAll('.rec-campo-input').forEach(inp => {
                if (!inp.disabled && inp.dataset.campo) {
                    estado[cod].datos_recepcion[inp.dataset.campo] = inp.value.trim();
                }
            });
        });
    }

    function seleccionarTabProductoRecepcion(idDetTab, desdeCompletados = false) {
        guardarEstadoTabActualEnMemoria();
        const idNum = parseInt(idDetTab || 0, 10) || 0;
        const esModoDevuelta = (window.recEstadoRevisionActual === 'devuelta');
        window.recProductoTabActivo = idNum;
        window.recMostrarCompletadasEnTab = desdeCompletados || esModoDevuelta;
        window.recConsultandoCompletadoId = desdeCompletados ? idNum : null;
        if (desdeCompletados) {
            const dr = document.getElementById('rec_completados_drawer');
            if (dr) dr.style.display = 'none';
        }
        renderizarPestanaActivaRecepcion();
    }

    function abrirPrimerProductoCompletadoRecepcion() {
        const tabs = obtenerListaTabsProductosRecepcion();
        const tabsComp = tabs.filter(t => t.esCompletado);
        if (tabsComp.length > 0) {
            seleccionarTabProductoRecepcion(tabsComp[0].id, true);
            return;
        }
        const tabsConMuestras = tabs.filter(t => t.total > 0);
        if (tabsConMuestras.length > 0) {
            seleccionarTabProductoRecepcion(tabsConMuestras[0].id, true);
        }
    }

    function volverAPendientesRecepcion() {
        guardarEstadoTabActualEnMemoria();
        window.recConsultandoCompletadoId = null;
        window.recMostrarCompletadasEnTab = false;
        const tabsPend = obtenerListaTabsProductosRecepcion().filter(t => t.visibleEnActivos);
        window.recProductoTabActivo = tabsPend.length > 0 ? tabsPend[0].id : null;
        renderizarPestanaActivaRecepcion();
    }

    function toggleMostrarCompletadasEnTabRecepcion() {
        guardarEstadoTabActualEnMemoria();
        window.recMostrarCompletadasEnTab = !window.recMostrarCompletadasEnTab;
        renderizarPestanaActivaRecepcion();
    }

    function toggleDrawerCompletadosRecepcion(forceState) {
        const dr = document.getElementById('rec_completados_drawer');
        if (!dr) return;
        const show = (typeof forceState === 'boolean') ? forceState : (dr.style.display === 'none');
        dr.style.display = show ? 'block' : 'none';
    }

    function togglePanelAgregarMuestrasRecepcion(forceState, preselectIdDet = null) {
        if (recSoloLecturaActual) return;
        const panel = document.getElementById('rec_add_muestras_panel');
        if (!panel) return;
        const show = (typeof forceState === 'boolean') ? forceState : (panel.style.display === 'none');
        if (show) {
            poblarSelectorAgregarMuestrasRecepcion(preselectIdDet);
            const prefSel = document.getElementById('rec_add_prefijo_select');
            if (prefSel && window.recPrefijoHojaActual) {
                prefSel.value = window.recPrefijoHojaActual;
            }
            const cantInp = document.getElementById('rec_add_cantidad_input');
            if (cantInp) cantInp.value = '1';
        }
        panel.style.display = show ? 'block' : 'none';
    }

    function poblarSelectorAgregarMuestrasRecepcion(preselectIdDet = null) {
        const sel = document.getElementById('rec_add_producto_select');
        if (!sel) return;
        const tabs = obtenerListaTabsProductosRecepcion().filter(t => t.id > 0);
        const completados = tabs.filter(t => t.esCompletado);
        const pendientes = tabs.filter(t => t.visibleEnActivos && t.id > 0);
        const sinMuestras = tabs.filter(t => t.total === 0);

        let html = '<option value="">— Seleccionar producto / ensayo de la O/S —</option>';
        if (completados.length > 0) {
            html += '<optgroup label="Productos ya completados (ocultos)">';
            completados.forEach(t => {
                html += `<option value="${t.id}">${escapeHtml(t.label)} (${t.guardadas}/${t.total} completas)</option>`;
            });
            html += '</optgroup>';
        }
        if (sinMuestras.length > 0) {
            html += '<optgroup label="Productos sin muestras registradas aún (0)">';
            sinMuestras.forEach(t => {
                html += `<option value="${t.id}">${escapeHtml(t.label)} (0 muestras)</option>`;
            });
            html += '</optgroup>';
        }
        if (pendientes.length > 0) {
            html += '<optgroup label="Productos con muestras pendientes">';
            pendientes.forEach(t => {
                html += `<option value="${t.id}">${escapeHtml(t.label)} (${t.pendientes} pend. de ${t.total})</option>`;
            });
            html += '</optgroup>';
        }
        sel.innerHTML = html;
        if (preselectIdDet && parseInt(preselectIdDet, 10) > 0) {
            sel.value = String(parseInt(preselectIdDet, 10));
        }
    }

    function ejecutarAgregarMuestrasAProductoModal() {
        if (recHojaActualId <= 0 || recSoloLecturaActual) return;
        const sel = document.getElementById('rec_add_producto_select');
        const cantInp = document.getElementById('rec_add_cantidad_input');
        const prefSel = document.getElementById('rec_add_prefijo_select');
        const idDet = parseInt(sel ? sel.value : '0', 10) || 0;
        const cantidad = parseInt(cantInp ? cantInp.value : '0', 10) || 0;
        const prefijo = prefSel ? prefSel.value : (window.recPrefijoHojaActual || 'MC');

        if (idDet <= 0) {
            document.getElementById('rec_feedback_msg').innerHTML = '<span style="color:#dc2626;">Seleccione un producto antes de agregar muestras.</span>';
            if (sel) sel.focus();
            return;
        }
        if (cantidad < 1 || cantidad > 100) {
            document.getElementById('rec_feedback_msg').innerHTML = '<span style="color:#dc2626;">Ingrese una cantidad válida entre 1 y 100 muestras.</span>';
            if (cantInp) cantInp.focus();
            return;
        }

        guardarEstadoTabActualEnMemoria();

        const btn = document.getElementById('rec_btn_confirmar_add_muestras');
        const txtOrig = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Agregando...';
        }

        const csrfInput = document.querySelector('input[name="csrf_token"]');
        const formData = new FormData();
        formData.append('csrf_token', csrfInput ? csrfInput.value : '');
        formData.append('id_hoja', String(recHojaActualId));
        formData.append('id_detalle_cotizacion', String(idDet));
        formData.append('cantidad', String(cantidad));
        formData.append('prefijo', prefijo);

        fetch('/Cycsa/publico/hojas-servicio/agregar-muestras-producto', {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: formData
        })
        .then(r => r.json())
        .then(res => {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = txtOrig;
            }
            if (res.status === 'success') {
                const cods = Array.isArray(res.codigos_agregados) ? res.codigos_agregados.join(', ') : '';
                document.getElementById('rec_feedback_msg').innerHTML = `<span style="color:#15803d;"><i class="fa-solid fa-circle-check me-1"></i>${escapeHtml(res.message || 'Muestras agregadas.')}${cods ? ' (' + escapeHtml(cods) + ')' : ''}</span>`;
                togglePanelAgregarMuestrasRecepcion(false);
                cargarDatosRecepcionHoja(recOsActualId, recHojaActualId, idDet);
            } else {
                document.getElementById('rec_feedback_msg').innerHTML = `<span style="color:#dc2626;"><i class="fa-solid fa-triangle-exclamation me-1"></i>${escapeHtml(res.message || 'No se pudieron agregar las muestras.')}</span>`;
            }
        })
        .catch(() => {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = txtOrig;
            }
            document.getElementById('rec_feedback_msg').innerHTML = '<span style="color:#dc2626;">Error de red al agregar muestras al producto.</span>';
        });
    }

    function irAlSiguienteProductoRecepcion() {
        guardarEstadoTabActualEnMemoria();
        const tabsDisponibles = obtenerListaTabsProductosRecepcion().filter(t => t.visibleEnActivos);
        if (tabsDisponibles.length < 2) return;
        const idxActual = tabsDisponibles.findIndex(t => t.id === window.recProductoTabActivo);
        const nextIdx = (idxActual >= 0 && idxActual + 1 < tabsDisponibles.length) ? idxActual + 1 : 0;
        window.recProductoTabActivo = tabsDisponibles[nextIdx].id;
        window.recConsultandoCompletadoId = null;
        window.recMostrarCompletadasEnTab = (window.recEstadoRevisionActual === 'devuelta');
        renderizarPestanaActivaRecepcion();
    }

    function obtenerListaTabsProductosRecepcion() {
        const productosOSRec = Array.isArray(window.recProductosOsActuales) ? window.recProductosOsActuales : [];
        const orden = Array.isArray(window.recOrdenMuestras) ? window.recOrdenMuestras : [];
        const estado = window.recEstadoMuestras || {};
        const guardadasMap = window.recMuestraGuardadaCompleta || {};
        const esModoCorreccionDevuelta = (window.recEstadoRevisionActual === 'devuelta');
        const tabs = [];

        productosOSRec.forEach((p, idxP) => {
            const pId = parseInt(p.id_detalle_cotizacion, 10);
            const codigosP = orden.filter(c => (estado[c]?.id_detalle_cotizacion || 0) === pId);
            const camposP = Array.isArray(p.campos_recepcion) ? p.campos_recepcion : [];
            let llenasP = 0;
            let guardadasP = 0;
            codigosP.forEach(c => {
                if (esMuestraCompletaConDatosRec(estado[c]?.datos_recepcion, camposP)) {
                    llenasP++;
                }
                if (guardadasMap[c] === true) {
                    guardadasP++;
                }
            });
            const pendientesP = Math.max(0, codigosP.length - guardadasP);
            const esCompletado = !esModoCorreccionDevuelta && codigosP.length > 0 && pendientesP === 0;
            const visibleEnActivos = codigosP.length > 0 && (esModoCorreccionDevuelta || pendientesP > 0);
            tabs.push({
                id: pId,
                orden: idxP + 1,
                label: (p.codigo_servicio ? '[' + p.codigo_servicio + '] ' : '') + (p.descripcion_ensayo || 'Ensayo'),
                producto: p,
                total: codigosP.length,
                llenas: llenasP,
                guardadas: guardadasP,
                pendientes: pendientesP,
                esCompletado: esCompletado,
                visibleEnActivos: visibleEnActivos,
            });
        });

        const sinAsig = orden.filter(c => !(estado[c]?.id_detalle_cotizacion > 0));
        if (sinAsig.length > 0) {
            tabs.push({
                id: 0,
                orden: tabs.length + 1,
                label: 'Sin producto asignado',
                producto: null,
                total: sinAsig.length,
                llenas: 0,
                guardadas: 0,
                pendientes: sinAsig.length,
                esCompletado: false,
                visibleEnActivos: true,
            });
        }
        return tabs;
    }

    function renderizarPestanaActivaRecepcion() {
        const productosOSRec = Array.isArray(window.recProductosOsActuales) ? window.recProductosOsActuales : [];
        const orden = Array.isArray(window.recOrdenMuestras) ? window.recOrdenMuestras : [];
        const estado = window.recEstadoMuestras || {};
        const guardadasMap = window.recMuestraGuardadaCompleta || {};
        const tabs = obtenerListaTabsProductosRecepcion();
        const tabsPendientes = tabs.filter(t => t.visibleEnActivos);
        const tabsCompletados = tabs.filter(t => t.esCompletado);

        // Si el tab activo era 0 ("Sin asignar") y ya se asignaron todas las muestras, saltar al primer pendiente
        if (window.recProductoTabActivo === 0 && !tabs.some(t => t.id === 0)) {
            window.recProductoTabActivo = tabsPendientes.length > 0 ? tabsPendientes[0].id : null;
        }

        // Renderizar barra inteligente de pestañas (en modo devuelta muestra todos los productos para corrección)
        const esModoCorreccionDevuelta = (window.recEstadoRevisionActual === 'devuelta');
        const wrapProd = document.getElementById('rec_tabs_productos_wrap');
        const listProd = document.getElementById('rec_tabs_productos_list');
        const tituloBarraProd = document.getElementById('rec_titulo_barra_productos');
        const btnSig = document.getElementById('rec_btn_siguiente_producto');
        const badgePend = document.getElementById('rec_badge_pendientes_count');
        const btnToggleComp = document.getElementById('rec_btn_toggle_completados');
        const lblCompCount = document.getElementById('rec_lbl_completados_count');
        const listComp = document.getElementById('rec_completados_list');
        const allDoneNotice = document.getElementById('rec_all_done_notice');
        const btnVerCompDesdeDone = document.getElementById('rec_btn_ver_comp_desde_done');

        if (tituloBarraProd) {
            tituloBarraProd.innerHTML = esModoCorreccionDevuelta
                ? '<i class="fa-solid fa-rotate-left me-1" style="color:#dc2626;"></i> Productos de esta hoja (corrección solicitada por Operaciones)'
                : '<i class="fa-solid fa-flask-vial me-1"></i> Productos con muestras pendientes';
        }
        if (badgePend) {
            if (esModoCorreccionDevuelta) {
                badgePend.textContent = tabsPendientes.length === 1
                    ? '1 producto para revisar'
                    : (tabsPendientes.length + ' productos para revisar');
                badgePend.style.background = '#fee2e2';
                badgePend.style.color = '#991b1b';
                badgePend.style.borderColor = '#fca5a5';
            } else {
                badgePend.textContent = tabsPendientes.length === 1
                    ? '1 producto pendiente'
                    : (tabsPendientes.length + ' productos pendientes');
                badgePend.style.background = '#EEF2F9';
                badgePend.style.color = '#1F3864';
                badgePend.style.borderColor = '#C7D4EA';
            }
        }
        if (btnToggleComp && lblCompCount) {
            btnToggleComp.style.display = tabsCompletados.length > 0 ? 'inline-flex' : 'none';
            lblCompCount.textContent = 'Completados (' + tabsCompletados.length + ')';
        }
        if (btnVerCompDesdeDone) {
            btnVerCompDesdeDone.style.display = tabsCompletados.length > 0 ? 'inline-flex' : 'none';
        }
        if (listComp) {
            listComp.innerHTML = tabsCompletados.map(t => {
                const lblCorto = t.label.length > 42 ? t.label.substring(0, 42) + '…' : t.label;
                return `<div style="display:inline-flex; align-items:center; gap:6px; background:#ffffff; border:1px solid #bbf7d0; border-radius:8px; padding:5px 10px; font-size:12px;">
                    <span style="color:#166534; font-weight:700;"><i class="fa-solid fa-check me-1"></i>${escapeHtml(lblCorto)}</span>
                    <span style="background:#dcfce7; color:#166534; font-size:11px; font-weight:700; padding:1px 7px; border-radius:999px;">${t.guardadas}/${t.total}</span>
                    <button type="button" onclick="seleccionarTabProductoRecepcion(${t.id}, true)" style="border:1px solid #cbd5e1; background:#f8fafc; color:#334155; border-radius:6px; padding:2px 8px; font-size:11px; font-weight:600; cursor:pointer;">Ver / Editar</button>
                    ${!recSoloLecturaActual ? `<button type="button" onclick="togglePanelAgregarMuestrasRecepcion(true, ${t.id})" style="border:1px solid #1F3864; background:#EEF2F9; color:#1F3864; border-radius:6px; padding:2px 8px; font-size:11px; font-weight:700; cursor:pointer;">+ Muestras</button>` : ''}
                </div>`;
            }).join('');
        }

        if (wrapProd && listProd) {
            if (productosOSRec.length > 0 || tabsPendientes.length > 0) {
                wrapProd.style.display = 'flex';
                if (btnSig) btnSig.style.display = tabsPendientes.length > 1 ? 'inline-flex' : 'none';
                if (tabsPendientes.length > 0) {
                    listProd.style.display = 'flex';
                    listProd.innerHTML = tabsPendientes.map(t => {
                        const activo = t.id === window.recProductoTabActivo;
                        const clsExtra = (t.id === 0 ? ' sin-asignar' : '') + (activo ? ' active' : '');
                        const pillBg = activo ? 'rgba(255,255,255,0.22)' : (t.id === 0 ? '#fef3c7' : '#EEF2F9');
                        const pillFg = activo ? '#ffffff' : (t.id === 0 ? '#92400e' : '#1F3864');
                        const lblCorto = t.label.length > 46 ? t.label.substring(0, 46) + '…' : t.label;
                        const badgeTxt = t.id > 0
                            ? (esModoCorreccionDevuelta
                                ? (t.pendientes > 0 ? `${t.guardadas}/${t.total} llenas · ${t.pendientes} pend.` : `${t.guardadas}/${t.total} llenas · editar`)
                                : (t.guardadas > 0 ? `${t.pendientes} nueva(s) · ${t.guardadas} listas` : `${t.pendientes} pend.`))
                            : `${t.total} sin asignar`;
                        return `<button type="button" class="rec-tab-producto-btn${clsExtra}" data-id-detalle="${t.id}" onclick="seleccionarTabProductoRecepcion(${t.id}, false)" title="${escapeHtml(t.label)}">
                            <span>${escapeHtml(lblCorto)}</span>
                            <span style="padding:1px 8px; border-radius:999px; font-size:11px; font-weight:700; background:${pillBg}; color:${pillFg};">${badgeTxt}</span>
                        </button>`;
                    }).join('');
                } else {
                    listProd.style.display = 'none';
                    listProd.innerHTML = '';
                }
            } else {
                wrapProd.style.display = 'none';
            }
        }

        const sinNotice = document.getElementById('rec_sin_campos_notice');
        const tablaSec = document.getElementById('rec_tabla_section');
        const btnGuardar = document.getElementById('rec_btn_guardar');
        const ctxBanner = document.getElementById('rec_producto_context_banner');
        const btnTogglePrev = document.getElementById('rec_btn_toggle_ver_previas');
        const lblTogglePrev = document.getElementById('rec_lbl_toggle_ver_previas');

        // Si NO hay ningún producto pendiente y el usuario NO está consultando un producto completado -> mostrar estado limpio "Todos completos"
        if (window.recProductoTabActivo === null && tabsPendientes.length === 0 && productosOSRec.length > 0) {
            if (sinNotice) sinNotice.style.display = 'none';
            if (tablaSec) tablaSec.style.display = 'none';
            if (allDoneNotice) {
                allDoneNotice.style.display = 'block';
                const subEl = document.getElementById('rec_all_done_sub');
                if (subEl) {
                    subEl.textContent = tabsCompletados.length > 0
                        ? `Hay ${tabsCompletados.length} producto(s) ya completado(s) y oculto(s) para mantener la recepción limpia. Si desea agregar más muestras a cualquiera de ellos o a un producto sin muestras aún, indíquelo aquí:`
                        : 'No hay muestras pendientes por llenar en esta hoja RT-FM-13. Puede agregar muestras a cualquier producto habilitado de la O/S:';
                }
            }
            if (btnGuardar) btnGuardar.style.display = 'none';
            return;
        }
        if (allDoneNotice) allDoneNotice.style.display = 'none';

        // Determinar columnas y muestras del producto activo
        const tabObj = tabs.find(t => t.id === window.recProductoTabActivo) || null;
        const prodActivo = tabObj ? tabObj.producto : null;
        const camposTabBase = prodActivo
            ? (Array.isArray(prodActivo.campos_recepcion) ? prodActivo.campos_recepcion.slice() : [])
            : (window.recProductoTabActivo === 0 ? [] : (window.recFallbackCamposRecepcion || []).slice());
        // Si el formato incluye Fecha de Fabricación, Edad (Días) y Fecha de Ensayo, colocar Edad (Días)
        // inmediatamente después de Fecha de Fabricación y dejar Fecha de Ensayo al final (auto-calculada).
        const clavesFab = ['fechadefabricacion', 'fechafabricacion', 'fechademoldeo', 'fechamoldeo', 'fechadecolado', 'fechacolado'];
        const clavesEns = ['fechadeensayo', 'fechaensayo', 'fechaderuptura', 'fecharuptura', 'fechadefinalizacion', 'fechafinalizacion'];
        const clavesEdad = ['edaddias', 'edad'];
        const idxFabOrd = camposTabBase.findIndex(cc => clavesFab.includes(normalizarClaveJsRec(cc.nombre)));
        const idxEnsOrd = camposTabBase.findIndex(cc => clavesEns.includes(normalizarClaveJsRec(cc.nombre)));
        const idxEdadOrd = camposTabBase.findIndex(cc => clavesEdad.includes(normalizarClaveJsRec(cc.nombre)));
        let camposTab = camposTabBase;
        if (idxFabOrd >= 0 && idxEnsOrd >= 0 && idxEdadOrd >= 0 && idxEnsOrd < idxEdadOrd) {
            camposTab = camposTabBase.slice();
            const campoEns = camposTab[idxEnsOrd];
            const campoEdad = camposTab[idxEdadOrd];
            camposTab[idxEnsOrd] = campoEdad;
            camposTab[idxEdadOrd] = campoEns;
        }
        const camposTecTab = prodActivo
            ? (Array.isArray(prodActivo.campos_tecnico) ? prodActivo.campos_tecnico : [])
            : (window.recProductoTabActivo === 0 ? [] : (window.recFallbackCamposTecnico || []));

        if (camposTab.length === 0 && productosOSRec.length === 0) {
            sinNotice.style.display = 'block';
            tablaSec.style.display = 'none';
            btnGuardar.style.display = 'none';
            return;
        }
        sinNotice.style.display = 'none';
        tablaSec.style.display = 'block';
        btnGuardar.style.display = recSoloLecturaActual ? 'none' : 'inline-flex';

        const codigosProductoTodos = productosOSRec.length > 0
            ? orden.filter(c => (estado[c]?.id_detalle_cotizacion || 0) === window.recProductoTabActivo)
            : orden.slice();

        // Filtrado de muestras dentro del producto activo:
        // En modo corrección (devuelta) o al editar un producto completado, mostrar SIEMPRE todas las muestras (incluyendo las ya llenadas).
        const codigosPendientes = codigosProductoTodos.filter(c => guardadasMap[c] !== true);
        const codigosYaCompletados = codigosProductoTodos.filter(c => guardadasMap[c] === true);
        const soloPendientesActivo = (!esModoCorreccionDevuelta && window.recConsultandoCompletadoId === null && window.recProductoTabActivo > 0 && codigosPendientes.length > 0 && codigosYaCompletados.length > 0 && !window.recMostrarCompletadasEnTab);
        const codigosTab = soloPendientesActivo ? codigosPendientes : codigosProductoTodos;

        // Mostrar banner contextual y botón toggle para ver muestras previas completadas si existen
        if (ctxBanner) {
            if (esModoCorreccionDevuelta && tabObj) {
                ctxBanner.style.display = 'flex';
                ctxBanner.style.background = '#fef2f2';
                ctxBanner.style.border = '1px solid #fca5a5';
                ctxBanner.style.color = '#991b1b';
                ctxBanner.innerHTML = `
                    <div><i class="fa-solid fa-pen-to-square me-1"></i> <strong>Modo corrección activo:</strong> Mostrando las <strong>${codigosProductoTodos.length} muestra(s)</strong> de este producto (incluyendo las ya llenadas) para que pueda componer los datos y reenviar a Operaciones.</div>
                `;
            } else if (window.recConsultandoCompletadoId !== null && tabObj && tabObj.esCompletado) {
                ctxBanner.style.display = 'flex';
                ctxBanner.style.background = '#f0fdf4';
                ctxBanner.style.border = '1px solid #bbf7d0';
                ctxBanner.style.color = '#166534';
                ctxBanner.innerHTML = `
                    <div><i class="fa-solid fa-pen-to-square me-1"></i> <strong>Editando producto completado:</strong> ${escapeHtml(tabObj.label)} (${tabObj.guardadas}/${tabObj.total} muestras listas). Puede corregir cualquier dato y guardar.</div>
                    <div style="display:flex; gap:8px; flex-wrap:wrap;">
                        ${!recSoloLecturaActual ? `<button type="button" onclick="togglePanelAgregarMuestrasRecepcion(true, ${tabObj.id})" class="rtfm13-mini-btn primary"><i class="fa-solid fa-plus"></i> Agregar más muestras aquí</button>` : ''}
                        <button type="button" onclick="volverAPendientesRecepcion()" class="rtfm13-mini-btn"><i class="fa-solid fa-arrow-left"></i> Volver a bandeja limpia</button>
                    </div>
                `;
            } else if (codigosPendientes.length > 0 && codigosYaCompletados.length > 0) {
                ctxBanner.style.display = 'flex';
                ctxBanner.style.background = '#EEF2F9';
                ctxBanner.style.border = '1px solid #C7D4EA';
                ctxBanner.style.color = '#1F3864';
                ctxBanner.innerHTML = soloPendientesActivo
                    ? `<div><i class="fa-solid fa-sparkles me-1"></i> Mostrando únicamente las <strong>${codigosPendientes.length} muestra(s) nueva(s)/pendiente(s)</strong> de este producto (${codigosYaCompletados.length} ya completada(s) permanecen ocultas y protegidas).</div>`
                    : `<div><i class="fa-solid fa-list-check me-1"></i> Mostrando todas las muestras del producto (${codigosPendientes.length} pendiente(s) + ${codigosYaCompletados.length} ya completada(s)).</div>`;
            } else {
                ctxBanner.style.display = 'none';
            }
        }

        if (btnTogglePrev && lblTogglePrev) {
            if (!esModoCorreccionDevuelta && window.recProductoTabActivo > 0 && codigosPendientes.length > 0 && codigosYaCompletados.length > 0) {
                btnTogglePrev.style.display = 'inline-flex';
                lblTogglePrev.textContent = window.recMostrarCompletadasEnTab
                    ? 'Ocultar ' + codigosYaCompletados.length + ' ya completada(s)'
                    : 'Ver también ' + codigosYaCompletados.length + ' ya completada(s)';
            } else {
                btnTogglePrev.style.display = 'none';
            }
        }

        document.getElementById('rec_total_muestras_lbl').textContent = codigosTab.length;

        const thead = document.getElementById('rec_thead_muestras');
        const tbody = document.getElementById('rec_tbody_muestras');
        const tieneRevenIn = camposTab.some(cc => ['revenin', 'revenimientoin'].includes(normalizarClaveJsRec(cc.nombre)));
        const tieneFechaFab = camposTab.some(cc => ['fechadefabricacion', 'fechafabricacion', 'fechademoldeo', 'fechamoldeo', 'fechadecolado', 'fechacolado'].includes(normalizarClaveJsRec(cc.nombre)));
        const tieneFechaEns = camposTab.some(cc => ['fechadeensayo', 'fechaensayo', 'fechaderuptura', 'fecharuptura', 'fechadefinalizacion', 'fechafinalizacion'].includes(normalizarClaveJsRec(cc.nombre)));
        const tieneEdadRec = camposTab.some(cc => ['edaddias', 'edad'].includes(normalizarClaveJsRec(cc.nombre)));
        const tieneFabYEdad = tieneFechaFab && tieneEdadRec && tieneFechaEns;
        const tienePvsMax = camposTab.some(cc => normalizarClaveJsRec(cc.nombre).startsWith('pvsmax'));
        const tienePvsSitio = camposTab.some(cc => normalizarClaveJsRec(cc.nombre).startsWith('pvssitio'));
        const tieneAmbosPvs = tienePvsMax && tienePvsSitio;

        const mostrarSelFechaFab = (tieneFechaFab && !recSoloLecturaActual && codigosTab.length > 0);
        const barraFechaFab = document.getElementById('rec_fecha_fab_rapida_bar');
        if (barraFechaFab) {
            barraFechaFab.style.display = mostrarSelFechaFab ? 'flex' : 'none';
        }
        window.recUltimoIdxChkFechaFab = null;

        // Solo mostrar selector "Producto / Ensayo Destino" para muestras que quedaron SIN asignar en RT-FM-13 (tab 0).
        // Si ya fue definido en RT-FM-13, no se permite mover ni cambiar el producto desde Datos de Recepción.
        const mostrarColDestino = (window.recProductoTabActivo === 0);

        // Unificar TODAS las columnas del formato (Recepción editable + Técnico solo lectura) en el orden oficial
        // para que Atención al Cliente visualice todo el formato y pueda asignar asteriscos (* / **) a cualquier columna.
        const mapaRecPorClave = {};
        camposTab.forEach(c => {
            const k = normalizarClaveJsRec(c.nombre);
            if (k && !mapaRecPorClave[k]) mapaRecPorClave[k] = c;
        });
        const listaTecNorm = [];
        const seenAllCols = new Set();
        const columnasVisiblesRec = [];
        const agregarColVisible = (colObj) => {
            const k = normalizarClaveJsRec(colObj.nombre);
            if (!k || seenAllCols.has(k)) return;
            seenAllCols.add(k);
            columnasVisiblesRec.push(colObj);
        };

        const colsOrdenOficial = (prodActivo && Array.isArray(prodActivo.columnas_orden)) ? prodActivo.columnas_orden : [];
        const tecSetPorClave = {};
        camposTecTab.forEach(tNom => {
            const nomStr = (typeof tNom === 'string') ? tNom.trim() : String((tNom && tNom.nombre) || '').trim();
            const k = normalizarClaveJsRec(nomStr);
            if (k && !mapaRecPorClave[k]) {
                tecSetPorClave[k] = nomStr;
                listaTecNorm.push(nomStr);
            }
        });

        // Si tenemos el orden oficial de columnas del formato, respetar ese orden intercalando Recepción y Técnico
        if (colsOrdenOficial.length > 0) {
            colsOrdenOficial.forEach(colNomOf => {
                const kOf = normalizarClaveJsRec(colNomOf);
                if (mapaRecPorClave[kOf]) {
                    agregarColVisible({ nombre: mapaRecPorClave[kOf].nombre, campo: mapaRecPorClave[kOf], rol: 'recepcion' });
                } else if (tecSetPorClave[kOf]) {
                    agregarColVisible({ nombre: tecSetPorClave[kOf], campo: null, rol: 'tecnico' });
                }
            });
        }
        // Asegurar cualquier columna de recepción o técnica restante (incluyendo el orden Fecha Fab -> Edad -> Fecha Ensayo)
        camposTab.forEach(c => agregarColVisible({ nombre: c.nombre, campo: c, rol: 'recepcion' }));
        listaTecNorm.forEach(tNom => agregarColVisible({ nombre: tNom, campo: null, rol: 'tecnico' }));

        // Preservar orden Fecha de Fabricación -> Edad (Días) -> Fecha de Ensayo dentro de columnasVisiblesRec
        const idxFabVis = columnasVisiblesRec.findIndex(cc => clavesFab.includes(normalizarClaveJsRec(cc.nombre)));
        const idxEnsVis = columnasVisiblesRec.findIndex(cc => clavesEns.includes(normalizarClaveJsRec(cc.nombre)));
        const idxEdadVis = columnasVisiblesRec.findIndex(cc => clavesEdad.includes(normalizarClaveJsRec(cc.nombre)));
        if (idxFabVis >= 0 && idxEnsVis >= 0 && idxEdadVis >= 0 && idxEnsVis < idxEdadVis) {
            const tmpEns = columnasVisiblesRec[idxEnsVis];
            columnasVisiblesRec[idxEnsVis] = columnasVisiblesRec[idxEdadVis];
            columnasVisiblesRec[idxEdadVis] = tmpEns;
        }

        const idDetAstActivo = (prodActivo && parseInt(prodActivo.id_detalle_cotizacion, 10) > 0)
            ? parseInt(prodActivo.id_detalle_cotizacion, 10)
            : (productosOSRec.length === 1 ? (parseInt(productosOSRec[0].id_detalle_cotizacion, 10) || 0) : 0);
        window.recIdDetalleAstActivo = idDetAstActivo;
        window.recColumnasVisiblesLista = columnasVisiblesRec.map(c => c.nombre);
        if (!window.recColsAstSeleccionadas) window.recColsAstSeleccionadas = new Set();
        window.recColsAstSeleccionadas.clear();
        const mapaAstTab = (idDetAstActivo > 0 && window.recAsteriscosPorDetalle && window.recAsteriscosPorDetalle[idDetAstActivo])
            ? window.recAsteriscosPorDetalle[idDetAstActivo]
            : {};

        const barraAstRec = document.getElementById('rec_barra_asteriscos_columnas');
        if (barraAstRec) {
            barraAstRec.style.display = (idDetAstActivo > 0 && columnasVisiblesRec.length > 0 && !recSoloLecturaActual) ? 'flex' : 'none';
        }

        const limpiarPrefAstRec = (txt) => String(txt || '').replace(/^\*+\s*/, '').trim();
        const obtenerValorTecnicoCelda = (mObj, colNom) => {
            const dTec = (mObj && mObj.datos_tecnico && typeof mObj.datos_tecnico === 'object') ? mObj.datos_tecnico : {};
            if (dTec[colNom] !== undefined && String(dTec[colNom]).trim() !== '') return String(dTec[colNom]).trim();
            const kBusq = normalizarClaveJsRec(colNom);
            for (const [kT, vT] of Object.entries(dTec)) {
                if (normalizarClaveJsRec(kT) === kBusq && String(vT ?? '').trim() !== '') {
                    return String(vT).trim();
                }
            }
            return '';
        };

        thead.innerHTML = `<tr>
            ${mostrarSelFechaFab ? '<th style="text-align:center; width:36px;" title="Marcar filas para aplicar Fecha de Fabricación rápida (Shift+Clic para rangos)"><input type="checkbox" id="rec_chk_all_fab" onchange="toggleSeleccionTodasFilasFechaFab(this.checked)" style="cursor:pointer; width:15px; height:15px; accent-color:#1F3864;"></th>' : ''}
            <th style="text-align:center; width:42px;">#</th>
            <th style="min-width:130px;">Código Muestra</th>
            ${mostrarColDestino ? '<th style="min-width:210px;">Producto / Ensayo Destino</th>' : ''}
            <th style="min-width:140px;">Identificación / Ubicación</th>
            ${columnasVisiblesRec.map((colObj, cIdx) => {
                const esTecCol = (colObj.rol === 'tecnico');
                const marcaCol = mapaAstTab[colObj.nombre] || '';
                const labelMostrar = marcaCol ? (marcaCol + ' ' + limpiarPrefAstRec(colObj.nombre)) : colObj.nombre;
                const badgeRol = esTecCol
                    ? '<div style="font-size:9.5px; font-weight:700; color:#1d4ed8; text-transform:uppercase; letter-spacing:0.3px; margin-bottom:2px;"><i class="fa-solid fa-lock" style="font-size:8.5px;"></i> Técnico (Lab)</div>'
                    : '<div style="font-size:9.5px; font-weight:700; color:#9a3412; text-transform:uppercase; letter-spacing:0.3px; margin-bottom:2px;">Recepción</div>';
                const clickableAst = (idDetAstActivo > 0 && !recSoloLecturaActual);
                return `<th class="${clickableAst ? 'rec-col-ast-th' : ''} ${esTecCol ? 'rec-col-tec-th' : ''}"
                            data-rec-col-idx="${cIdx}"
                            data-rec-col-name="${escapeHtml(colObj.nombre)}"
                            data-rec-raw-label="${escapeHtml(colObj.nombre)}"
                            style="min-width:128px; vertical-align:middle;"
                            title="${clickableAst ? 'Clic para seleccionar toda esta columna y asignar * o **' : ''}"
                            ${clickableAst ? `onclick="toggleSeleccionColumnaRec(${cIdx})"` : ''}>
                            ${badgeRol}<span class="rec-col-ast-label">${escapeHtml(labelMostrar)}</span>
                        </th>`;
            }).join('')}
        </tr>`;

        tbody.innerHTML = '';
        const totalCols = (mostrarSelFechaFab ? 1 : 0) + (mostrarColDestino ? 4 : 3) + columnasVisiblesRec.length;
        if (codigosTab.length === 0) {
            tbody.innerHTML = `<tr><td colspan="${totalCols}" style="padding:22px; text-align:center; color:#64748b;">No hay muestras pendientes para este producto.</td></tr>`;
            actualizarContadorSeleccionFechaFab();
            if (typeof actualizarBarraAsteriscosRec === 'function') actualizarBarraAsteriscosRec();
            return;
        }

        codigosTab.forEach((cod, idx) => {
            const m = estado[cod];
            const yaGuardada = guardadasMap[cod] === true;
            const tr = document.createElement('tr');
            tr.dataset.codigo = cod;
            tr.dataset.bgBase = yaGuardada ? '#f0fdf4' : ((idx % 2 === 0) ? '#ffffff' : '#f8fafc');
            tr.style.background = tr.dataset.bgBase;

            let colDestHtml = '';
            if (mostrarColDestino) {
                let optsDestRec = '<option value="0">-- Sin asignar (definir producto) --</option>';
                productosOSRec.forEach(p => {
                    const pId = parseInt(p.id_detalle_cotizacion, 10);
                    const pNom = (p.codigo_servicio ? '[' + p.codigo_servicio + '] ' : '') + (p.descripcion_ensayo || 'Ensayo');
                    const selAttr = (pId === (m.id_detalle_cotizacion || 0)) ? ' selected' : '';
                    optsDestRec += `<option value="${pId}"${selAttr}>${escapeHtml(pNom)}</option>`;
                });
                colDestHtml = `<td style="padding:6px 8px; border-bottom:1px solid #f1f5f9;">
                    <select class="rtfm13-input rec-destino-select" style="height:34px; font-size:12px; padding:4px 8px; background:${recSoloLecturaActual ? '#f1f5f9' : '#fff'};" ${recSoloLecturaActual ? 'disabled' : ''}>
                        ${optsDestRec}
                    </select>
                </td>`;
            }

            const badgeEstadoM = yaGuardada
                ? '<span style="margin-left:5px; font-size:10px; font-weight:700; color:#166534; background:#dcfce7; padding:1px 6px; border-radius:999px;">Lista</span>'
                : (codigosYaCompletados.length > 0 ? '<span style="margin-left:5px; font-size:10px; font-weight:700; color:#1F3864; background:#EEF2F9; padding:1px 6px; border-radius:999px;">Nueva</span>' : '');

            let html = `
                ${mostrarSelFechaFab ? `<td style="padding:8px 6px; border-bottom:1px solid #f1f5f9; text-align:center;"><input type="checkbox" class="rec-chk-fila-fab" data-idx="${idx}" style="cursor:pointer; width:15px; height:15px; accent-color:#1F3864;" title="Seleccionar fila (Shift+Clic para seleccionar un rango)"></td>` : ''}
                <td style="padding:8px 10px; border-bottom:1px solid #f1f5f9; text-align:center; font-weight:700; color:#64748b;">${idx + 1}</td>
                <td style="padding:8px 10px; border-bottom:1px solid #f1f5f9; font-family:monospace; font-weight:700; color:#1F3864; white-space:nowrap;">${escapeHtml(cod)}${badgeEstadoM}</td>
                ${colDestHtml}
                <td style="padding:8px 10px; border-bottom:1px solid #f1f5f9; color:#334155; font-size:12px;">${escapeHtml(m.descripcion_ubicacion || m.observacion_edad || '—')}</td>
            `;

            const dRec = m.datos_recepcion || {};
            columnasVisiblesRec.forEach((colObj, cIdx) => {
                if (colObj.rol === 'tecnico') {
                    const valTecRaw = obtenerValorTecnicoCelda(m, colObj.nombre);
                    const marcaTec = mapaAstTab[colObj.nombre] || '';
                    const valTecMostrar = (valTecRaw && marcaTec) ? (marcaTec + ' ' + limpiarPrefAstRec(valTecRaw)) : valTecRaw;
                    html += `<td class="rec-col-tec-td" data-rec-col-idx="${cIdx}" data-rec-col-name="${escapeHtml(colObj.nombre)}" data-rec-tec-raw="${escapeHtml(valTecRaw)}" style="padding:8px 8px; border-bottom:1px solid #f1f5f9;">
                        <input type="text" readonly disabled tabindex="-1"
                               class="rtfm13-input rec-campo-tecnico-ro"
                               style="height:38px; font-size:13px; padding:6px 10px; width:100%; min-width:110px;"
                               placeholder="Solo Laboratorio"
                               title="Columna técnica: llenada exclusivamente por Laboratorio (solo lectura para Atención al Cliente)"
                               value="${escapeHtml(valTecMostrar)}">
                    </td>`;
                    return;
                }
                const c = colObj.campo;
                const val = dRec[c.nombre] !== undefined ? dRec[c.nombre] : '';
                const stepAttr = c.step ? `step="${escapeHtml(c.step)}"` : '';
                const clave = normalizarClaveJsRec(c.nombre);
                const esEdadCampo = ['edaddias', 'edad'].includes(clave);
                const esAutoCalcReven = tieneRevenIn && ['revencm', 'revenimientocm'].includes(clave);
                const esAutoCalcFechaEns = tieneFabYEdad && ['fechadeensayo', 'fechaensayo', 'fechaderuptura', 'fecharuptura', 'fechadefinalizacion', 'fechafinalizacion'].includes(clave);
                const esAutoCalcComp = tieneAmbosPvs && clave.startsWith('compactacion');
                const esAutoCalcRec = esAutoCalcReven || esAutoCalcFechaEns || esAutoCalcComp;
                const titleAuto = esAutoCalcReven
                    ? 'Calculado automáticamente desde Reven. (in)'
                    : (esAutoCalcComp
                        ? 'Calculado automáticamente: (P.V.S.Sitio / P.V.S Max) × 100'
                        : 'Calculado automáticamente: Fecha de Fabricación + Edad (Días)');
                const tipoInput = esEdadCampo ? 'text' : (c.tipo || 'text');
                const extraAttrEdad = esEdadCampo ? 'inputmode="numeric" autocomplete="off" placeholder="Ej. 7, 14, 28"' : '';
                const roAttr = recSoloLecturaActual
                    ? 'readonly disabled'
                    : (esAutoCalcRec ? `readonly tabindex="-1" title="${titleAuto}"` : '');
                const bgInput = (recSoloLecturaActual || esAutoCalcRec) ? '#f1f5f9' : '#fff';
                const cursorCss = esAutoCalcRec ? 'cursor:not-allowed; color:#334155; font-weight:600;' : '';
                html += `<td data-rec-col-idx="${cIdx}" data-rec-col-name="${escapeHtml(c.nombre)}" style="padding:8px 8px; border-bottom:1px solid #f1f5f9;">
                    <input type="${escapeHtml(tipoInput)}" ${esEdadCampo ? '' : stepAttr} ${extraAttrEdad} ${roAttr}
                           class="rtfm13-input rec-campo-input"
                           style="height:38px; font-size:13.5px; padding:6px 10px; width:100%; min-width:110px; background:${bgInput}; ${cursorCss}"
                           data-campo="${escapeHtml(c.nombre)}"
                           data-clave="${escapeHtml(clave)}"
                           data-autocalc="${esAutoCalcRec ? '1' : '0'}"
                           value="${escapeHtml(val)}">
                </td>`;
            });
            tr.innerHTML = html;
            tbody.appendChild(tr);

            // Recalcular valores automáticos iniciales (Reven. cm, Fecha de Ensayo desde Fabricación + Edad, y Compactación %)
            const inpFabInit = tr.querySelector('.rec-campo-input[data-clave="fechadefabricacion"], .rec-campo-input[data-clave="fechafabricacion"], .rec-campo-input[data-clave="fechademoldeo"], .rec-campo-input[data-clave="fechamoldeo"], .rec-campo-input[data-clave="fechadecolado"], .rec-campo-input[data-clave="fechacolado"]');
            const inpEdadInit = tr.querySelector('.rec-campo-input[data-clave="edaddias"], .rec-campo-input[data-clave="edad"]');
            const inpEnsInit = tr.querySelector('.rec-campo-input[data-clave="fechadeensayo"], .rec-campo-input[data-clave="fechaensayo"], .rec-campo-input[data-clave="fechaderuptura"], .rec-campo-input[data-clave="fecharuptura"], .rec-campo-input[data-clave="fechadefinalizacion"], .rec-campo-input[data-clave="fechafinalizacion"]');
            if (inpFabInit && inpFabInit.value) {
                if (inpEdadInit && String(inpEdadInit.value || '').trim() !== '') {
                    recalcularFilaDatosRecepcion(tr, inpEdadInit);
                } else if (inpEnsInit && inpEnsInit.value && inpEdadInit) {
                    // Compatibilidad con registros históricos que solo guardaron Fecha de Fabricación + Fecha de Ensayo
                    const mF = String(inpFabInit.value).match(/^(\d{4})-(\d{2})-(\d{2})/);
                    const mE = String(inpEnsInit.value).match(/^(\d{4})-(\d{2})-(\d{2})/);
                    if (mF && mE) {
                        const dInit = Math.round((Date.UTC(+mE[1], +mE[2] - 1, +mE[3]) - Date.UTC(+mF[1], +mF[2] - 1, +mF[3])) / 86400000);
                        if (dInit >= 0) inpEdadInit.value = String(dInit);
                    }
                }
            }
            const inpPvsInit = Array.from(tr.querySelectorAll('.rec-campo-input')).find(i => (i.dataset.clave || '').startsWith('pvssitio'));
            if (inpPvsInit && inpPvsInit.value) {
                recalcularFilaDatosRecepcion(tr, inpPvsInit);
            }

            const selDestEl = tr.querySelector('.rec-destino-select');
            if (selDestEl) {
                selDestEl.addEventListener('change', () => {
                    guardarEstadoTabActualEnMemoria();
                    renderizarPestanaActivaRecepcion();
                });
            }

            // Auto-cálculo Reven. in <-> Reven. cm y Fechas <-> Edad (Días) + sincronización en memoria + navegación tipo Excel con flechas
            tr.querySelectorAll('.rec-campo-input').forEach(inp => {
                inp.addEventListener('input', () => {
                    recalcularFilaDatosRecepcion(tr, inp);
                    guardarEstadoTabActualEnMemoria();
                });
                inp.addEventListener('change', () => {
                    recalcularFilaDatosRecepcion(tr, inp);
                    guardarEstadoTabActualEnMemoria();
                });
                inp.addEventListener('keydown', (e) => manejarNavegacionFlechasTabla(e, tbody, '.rec-campo-input'));
            });

            const chkFab = tr.querySelector('.rec-chk-fila-fab');
            if (chkFab) {
                chkFab.addEventListener('click', (e) => {
                    const idxActual = parseInt(chkFab.dataset.idx || '0', 10);
                    if (e.shiftKey && window.recUltimoIdxChkFechaFab !== null && window.recUltimoIdxChkFechaFab !== idxActual) {
                        const desde = Math.min(window.recUltimoIdxChkFechaFab, idxActual);
                        const hasta = Math.max(window.recUltimoIdxChkFechaFab, idxActual);
                        const marcado = chkFab.checked;
                        tbody.querySelectorAll('.rec-chk-fila-fab').forEach(c => {
                            const iC = parseInt(c.dataset.idx || '-1', 10);
                            if (iC >= desde && iC <= hasta) c.checked = marcado;
                        });
                    }
                    window.recUltimoIdxChkFechaFab = idxActual;
                    actualizarContadorSeleccionFechaFab();
                });
            }
        });

        // Pre-sincronizar picker masivo con la Fecha de Fabricación de la primera fila si estaba vacío
        if (mostrarSelFechaFab) {
            const inpMasivo = document.getElementById('rec_fecha_fab_masiva');
            if (inpMasivo && !inpMasivo.value) {
                const primeraFab = tbody.querySelector('.rec-campo-input[data-clave="fechadefabricacion"], .rec-campo-input[data-clave="fechafabricacion"], .rec-campo-input[data-clave="fechademoldeo"], .rec-campo-input[data-clave="fechamoldeo"], .rec-campo-input[data-clave="fechadecolado"], .rec-campo-input[data-clave="fechacolado"]');
                if (primeraFab && primeraFab.value) {
                    inpMasivo.value = primeraFab.value;
                }
            }
            actualizarContadorSeleccionFechaFab();
        }
        actualizarBarraAsteriscosRec();
    }

    function actualizarBarraAsteriscosRec() {
        const tabla = document.getElementById('rec_tabla_muestras');
        const idDet = parseInt(window.recIdDetalleAstActivo || 0, 10) || 0;
        const mapaAst = (idDet > 0 && window.recAsteriscosPorDetalle && window.recAsteriscosPorDetalle[idDet])
            ? window.recAsteriscosPorDetalle[idDet]
            : {};
        const selSet = window.recColsAstSeleccionadas || new Set();
        const colsLista = Array.isArray(window.recColumnasVisiblesLista) ? window.recColumnasVisiblesLista : [];
        const limpiarPref = (t) => String(t || '').replace(/^\*+\s*/, '').trim();

        if (tabla) {
            tabla.querySelectorAll('[data-rec-col-idx]').forEach(el => {
                const idx = parseInt(el.getAttribute('data-rec-col-idx') || '-1', 10);
                el.classList.toggle('rec-col-ast-selected', selSet.has(idx));
            });
            tabla.querySelectorAll('th[data-rec-col-name]').forEach(th => {
                const cNom = th.getAttribute('data-rec-col-name') || '';
                const rawLbl = th.getAttribute('data-rec-raw-label') || cNom;
                const marca = mapaAst[cNom] || '';
                const spanLbl = th.querySelector('.rec-col-ast-label');
                if (spanLbl) {
                    spanLbl.textContent = marca ? (marca + ' ' + limpiarPref(rawLbl)) : limpiarPref(rawLbl);
                }
            });
            tabla.querySelectorAll('td.rec-col-tec-td[data-rec-col-name]').forEach(td => {
                const cNom = td.getAttribute('data-rec-col-name') || '';
                const rawVal = td.getAttribute('data-rec-tec-raw') || '';
                const marca = mapaAst[cNom] || '';
                const inpRo = td.querySelector('.rec-campo-tecnico-ro');
                if (inpRo) {
                    inpRo.value = (rawVal && marca) ? (marca + ' ' + limpiarPref(rawVal)) : rawVal;
                }
            });
        }

        const selNombres = Array.from(selSet).sort((a, b) => a - b).map(i => colsLista[i]).filter(Boolean);
        const haySel = selNombres.length > 0;
        const btnN = document.getElementById('rec_btn_ast_ninguno');
        const btn1 = document.getElementById('rec_btn_ast_uno');
        const btn2 = document.getElementById('rec_btn_ast_dos');
        const btnL = document.getElementById('rec_btn_ast_limpiar');
        const infoEl = document.getElementById('rec_ast_sel_info');
        if (btnN) btnN.disabled = !haySel;
        if (btn1) btn1.disabled = !haySel;
        if (btn2) btn2.disabled = !haySel;
        if (btnL) btnL.style.display = haySel ? 'inline-flex' : 'none';
        if (infoEl) {
            if (!haySel) {
                infoEl.innerHTML = 'Haz clic en cualquier encabezado de columna (Recepción o Técnico) para seleccionarla completa y elegir <strong>*</strong> o <strong>**</strong>.';
            } else {
                const lbls = selNombres.map(n => '<strong>' + escapeHtml(n) + '</strong>').join(', ');
                infoEl.innerHTML = (selNombres.length === 1 ? 'Columna seleccionada: ' : ('Columnas seleccionadas (' + selNombres.length + '): ')) + lbls;
            }
        }

        const chipsWrap = document.getElementById('rec_ast_chips_wrap');
        const chipsList = document.getElementById('rec_ast_chips_list');
        const entradas = Object.entries(mapaAst).filter(([, m]) => m === '*' || m === '**');
        if (chipsWrap && chipsList) {
            chipsWrap.style.display = entradas.length > 0 ? 'flex' : 'none';
            chipsList.innerHTML = '';
            entradas.forEach(([colNom, marca]) => {
                const chip = document.createElement('span');
                chip.style.cssText = 'display:inline-flex; align-items:center; gap:5px; padding:2px 8px; border-radius:999px; font-size:11.5px; font-weight:600; background:#eff6ff; color:#1e3a8a; border:1px solid #bfdbfe;';
                const txt = document.createElement('span');
                txt.textContent = marca + ' ' + colNom;
                const btnX = document.createElement('button');
                btnX.type = 'button';
                btnX.textContent = '×';
                btnX.title = 'Quitar asterisco de ' + colNom;
                btnX.style.cssText = 'border:0; background:transparent; color:#1e3a8a; font-weight:700; cursor:pointer; padding:0 2px; line-height:1;';
                btnX.addEventListener('click', () => {
                    delete mapaAst[colNom];
                    actualizarBarraAsteriscosRec();
                    guardarAsteriscosColumnasRecAjax(idDet, mapaAst);
                });
                chip.appendChild(txt);
                chip.appendChild(btnX);
                chipsList.appendChild(chip);
            });
        }
    }

    function toggleSeleccionColumnaRec(colIdx) {
        if (recSoloLecturaActual) return;
        const idx = parseInt(colIdx, 10);
        if (Number.isNaN(idx)) return;
        if (!window.recColsAstSeleccionadas) window.recColsAstSeleccionadas = new Set();
        if (window.recColsAstSeleccionadas.has(idx)) {
            window.recColsAstSeleccionadas.delete(idx);
        } else {
            window.recColsAstSeleccionadas.add(idx);
        }
        actualizarBarraAsteriscosRec();
    }

    function limpiarSeleccionColumnasRec() {
        if (window.recColsAstSeleccionadas) window.recColsAstSeleccionadas.clear();
        actualizarBarraAsteriscosRec();
    }

    function aplicarAsteriscoColumnasRec(marca) {
        const idDet = parseInt(window.recIdDetalleAstActivo || 0, 10) || 0;
        if (idDet <= 0 || !window.recColsAstSeleccionadas || window.recColsAstSeleccionadas.size === 0) return;
        if (!window.recAsteriscosPorDetalle) window.recAsteriscosPorDetalle = {};
        if (!window.recAsteriscosPorDetalle[idDet]) window.recAsteriscosPorDetalle[idDet] = {};
        const mapaAst = window.recAsteriscosPorDetalle[idDet];
        const colsLista = Array.isArray(window.recColumnasVisiblesLista) ? window.recColumnasVisiblesLista : [];
        window.recColsAstSeleccionadas.forEach(idx => {
            const cNom = colsLista[idx];
            if (!cNom) return;
            if (marca === '*' || marca === '**') {
                mapaAst[cNom] = marca;
            } else {
                delete mapaAst[cNom];
            }
        });
        actualizarBarraAsteriscosRec();
        guardarAsteriscosColumnasRecAjax(idDet, mapaAst);
    }

    async function guardarAsteriscosColumnasRecAjax(idDet, mapaAst) {
        const statusEl = document.getElementById('rec_ast_status');
        if (statusEl) {
            statusEl.style.color = '#475569';
            statusEl.textContent = 'Guardando...';
        }
        const csrfInput = document.querySelector('input[name="csrf_token"]');
        const fd = new FormData();
        fd.append('csrf_token', csrfInput ? csrfInput.value : '');
        fd.append('id_detalle', String(idDet));
        fd.append('id_hoja', String(recHojaActualId || 0));
        fd.append('columnas_asteriscos_json', JSON.stringify(mapaAst || {}));
        try {
            const resp = await fetch('/Cycsa/publico/operaciones/guardar-asteriscos-documento', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: fd
            });
            const res = await resp.json();
            if (resp.ok && res && res.ok) {
                if (statusEl) {
                    statusEl.style.color = '#047857';
                    statusEl.textContent = '✓ Guardado';
                }
            } else if (statusEl) {
                statusEl.style.color = '#b91c1c';
                statusEl.textContent = (res && res.mensaje) ? res.mensaje : 'No se pudo guardar.';
            }
        } catch (err) {
            if (statusEl) {
                statusEl.style.color = '#b91c1c';
                statusEl.textContent = 'Error al guardar.';
            }
        }
    }

    function manejarNavegacionFlechasTabla(e, tbody, selectorCampos) {
        const key = e.key;
        if (!['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight', 'Enter'].includes(key)) return;
        const actual = e.target;
        if (!actual) return;
        const trActual = actual.closest('tr');
        if (!trActual || !tbody) return;

        const esEditable = (el) => el && !el.disabled && !el.readOnly && el.offsetParent !== null;
        const filas = Array.from(tbody.querySelectorAll('tr')).filter(r => r.querySelector(selectorCampos));
        const rowIdx = filas.indexOf(trActual);
        if (rowIdx < 0) return;

        const camposFila = Array.from(trActual.querySelectorAll(selectorCampos));
        const colIdx = camposFila.indexOf(actual);
        if (colIdx < 0) return;

        const tipo = (actual.type || 'text').toLowerCase();
        const enfocarCelda = (el) => {
            if (!el) return;
            el.focus();
            if (typeof el.select === 'function' && (el.type === 'text' || el.type === 'number' || el.type === 'search')) {
                try { el.select(); } catch (_) {}
            }
            if (typeof el.scrollIntoView === 'function') {
                el.scrollIntoView({ block: 'nearest', inline: 'nearest' });
            }
        };

        if (key === 'ArrowDown' || key === 'Enter') {
            e.preventDefault();
            for (let r = rowIdx + 1; r < filas.length; r++) {
                const cand = filas[r].querySelectorAll(selectorCampos)[colIdx];
                if (esEditable(cand)) { enfocarCelda(cand); return; }
            }
            return;
        }
        if (key === 'ArrowUp') {
            e.preventDefault();
            for (let r = rowIdx - 1; r >= 0; r--) {
                const cand = filas[r].querySelectorAll(selectorCampos)[colIdx];
                if (esEditable(cand)) { enfocarCelda(cand); return; }
            }
            return;
        }
        if (key === 'ArrowRight' || key === 'ArrowLeft') {
            // En campos date, dejar que el navegador mueva entre día/mes/año salvo con Ctrl/Alt
            if (tipo === 'date' && !e.ctrlKey && !e.altKey) return;
            // En campos text, solo saltar de casilla si el cursor está al borde o todo está seleccionado
            if (tipo === 'text' && !e.ctrlKey && !e.altKey && typeof actual.selectionStart === 'number') {
                const len = (actual.value || '').length;
                const todoSel = (actual.selectionStart === 0 && actual.selectionEnd === len);
                if (key === 'ArrowRight' && !todoSel && actual.selectionEnd < len) return;
                if (key === 'ArrowLeft' && !todoSel && actual.selectionStart > 0) return;
            }
            const paso = (key === 'ArrowRight') ? 1 : -1;
            for (let c = colIdx + paso; c >= 0 && c < camposFila.length; c += paso) {
                if (esEditable(camposFila[c])) {
                    e.preventDefault();
                    enfocarCelda(camposFila[c]);
                    return;
                }
            }
        }
    }

    function recalcularFilaDatosRecepcion(tr, origenInp) {
        const claveOri = origenInp.dataset.clave || '';
        const buscarPorClaves = (lista) => Array.from(tr.querySelectorAll('.rec-campo-input')).find(i => lista.includes(i.dataset.clave || ''));

        const inpIn = buscarPorClaves(['revenin', 'revenimientoin']);
        const inpCm = buscarPorClaves(['revencm', 'revenimientocm']);
        if (inpIn && inpCm) {
            if (origenInp === inpIn) {
                if (inpIn.value !== '' && !isNaN(parseFloat(inpIn.value))) {
                    const cmCalc = Math.round(parseFloat(inpIn.value) * 2.54 * 2) / 2;
                    inpCm.value = Number.isInteger(cmCalc) ? String(cmCalc) : cmCalc.toFixed(1);
                } else {
                    inpCm.value = '';
                }
            } else if (origenInp === inpCm && !inpCm.readOnly && inpCm.value !== '' && !isNaN(parseFloat(inpCm.value))) {
                inpIn.value = (parseFloat(inpCm.value) / 2.54).toFixed(2);
            }
        }

        const parseFechaUtcMs = (str) => {
            const s = String(str || '').trim();
            if (!s) return null;
            let m = s.match(/^(\d{4})-(\d{2})-(\d{2})/);
            if (m) return Date.UTC(parseInt(m[1], 10), parseInt(m[2], 10) - 1, parseInt(m[3], 10));
            m = s.match(/^(\d{2})[\/\-](\d{2})[\/\-](\d{4})/);
            if (m) return Date.UTC(parseInt(m[3], 10), parseInt(m[2], 10) - 1, parseInt(m[1], 10));
            return null;
        };

        const inpFab = buscarPorClaves(['fechadefabricacion', 'fechafabricacion', 'fechademoldeo', 'fechamoldeo', 'fechadecolado', 'fechacolado']);
        const inpEns = buscarPorClaves(['fechadeensayo', 'fechaensayo', 'fechaderuptura', 'fecharuptura', 'fechadefinalizacion', 'fechafinalizacion']);
        const inpEdad = buscarPorClaves(['edaddias', 'edad']);
        if (inpFab && inpEns && inpEdad) {
            const edadRaw = String(inpEdad.value || '').trim();
            const edadNum = /^-?\d+$/.test(edadRaw) ? parseInt(edadRaw, 10) : NaN;
            if (claveOri === inpFab.dataset.clave || claveOri === inpEdad.dataset.clave) {
                const ms1 = parseFechaUtcMs(inpFab.value);
                if (ms1 !== null && !isNaN(edadNum) && edadNum >= 0) {
                    const dCalc = new Date(ms1 + edadNum * 86400000);
                    if (!isNaN(dCalc.getTime())) {
                        inpEns.value = dCalc.toISOString().substring(0, 10);
                    }
                } else if (inpEns.readOnly) {
                    inpEns.value = '';
                }
            } else if (claveOri === inpEns.dataset.clave && !inpEns.readOnly) {
                const ms1 = parseFechaUtcMs(inpFab.value);
                const ms2 = parseFechaUtcMs(inpEns.value);
                if (ms1 !== null && ms2 !== null) {
                    const dias = Math.round((ms2 - ms1) / 86400000);
                    inpEdad.value = dias >= 0 ? String(dias) : '';
                } else {
                    inpEdad.value = '';
                }
            }
        }

        // Cálculo automático de Compactación (%) = (P.V.S.Sitio / P.V.S Max) * 100
        const inpPvsMax = Array.from(tr.querySelectorAll('.rec-campo-input')).find(i => (i.dataset.clave || '').startsWith('pvsmax'));
        const inpPvsSitio = Array.from(tr.querySelectorAll('.rec-campo-input')).find(i => (i.dataset.clave || '').startsWith('pvssitio'));
        const inpComp = Array.from(tr.querySelectorAll('.rec-campo-input')).find(i => (i.dataset.clave || '').startsWith('compactacion'));
        if (inpPvsMax && inpPvsSitio && inpComp && (origenInp === inpPvsMax || origenInp === inpPvsSitio)) {
            const pMax = parseFloat(String(inpPvsMax.value || '').replace(',', '.'));
            const pSit = parseFloat(String(inpPvsSitio.value || '').replace(',', '.'));
            if (!isNaN(pMax) && pMax > 0 && !isNaN(pSit) && pSit > 0) {
                inpComp.value = String(Math.min(100, Math.round((pSit / pMax) * 100)));
            } else {
                inpComp.value = '';
            }
        }
    }

    function copiarFilaUnoDatosRecepcion() {
        const filas = document.querySelectorAll('#rec_tbody_muestras tr');
        if (filas.length < 2) return;
        const valoresFila1 = {};
        filas[0].querySelectorAll('.rec-campo-input').forEach(inp => {
            valoresFila1[inp.dataset.campo] = inp.value;
        });
        for (let i = 1; i < filas.length; i++) {
            filas[i].querySelectorAll('.rec-campo-input').forEach(inp => {
                if (valoresFila1[inp.dataset.campo] !== undefined && valoresFila1[inp.dataset.campo] !== '') {
                    inp.value = valoresFila1[inp.dataset.campo];
                }
            });
            const inpEdadCopy = filas[i].querySelector('.rec-campo-input[data-clave="edaddias"], .rec-campo-input[data-clave="edad"]');
            const inpFabCopy = filas[i].querySelector('.rec-campo-input[data-clave="fechadefabricacion"], .rec-campo-input[data-clave="fechafabricacion"], .rec-campo-input[data-clave="fechademoldeo"], .rec-campo-input[data-clave="fechamoldeo"], .rec-campo-input[data-clave="fechadecolado"], .rec-campo-input[data-clave="fechacolado"]');
            if (inpEdadCopy) recalcularFilaDatosRecepcion(filas[i], inpEdadCopy);
            else if (inpFabCopy) recalcularFilaDatosRecepcion(filas[i], inpFabCopy);
            const inpPvsCopy = Array.from(filas[i].querySelectorAll('.rec-campo-input')).find(el => (el.dataset.clave || '').startsWith('pvssitio'));
            if (inpPvsCopy) recalcularFilaDatosRecepcion(filas[i], inpPvsCopy);
        }
        guardarEstadoTabActualEnMemoria();
        document.getElementById('rec_feedback_msg').innerHTML = '<span style="color:#0369a1;"><i class="fa-solid fa-check me-1"></i>Valores copiados de la fila 1 a las muestras de este producto (revise edades/fechas individuales si varían y guarde).</span>';
    }

    function obtenerInputFechaFabFila(tr) {
        if (!tr) return null;
        return tr.querySelector('.rec-campo-input[data-clave="fechadefabricacion"], .rec-campo-input[data-clave="fechafabricacion"], .rec-campo-input[data-clave="fechademoldeo"], .rec-campo-input[data-clave="fechamoldeo"], .rec-campo-input[data-clave="fechadecolado"], .rec-campo-input[data-clave="fechacolado"]');
    }

    function establecerFechaFabRapidaAtajo(offsetDias = 0) {
        const inp = document.getElementById('rec_fecha_fab_masiva');
        if (!inp) return;
        const d = new Date();
        d.setDate(d.getDate() + (parseInt(offsetDias, 10) || 0));
        const y = d.getFullYear();
        const m = String(d.getMonth() + 1).padStart(2, '0');
        const day = String(d.getDate()).padStart(2, '0');
        inp.value = `${y}-${m}-${day}`;
        inp.focus();
    }

    function actualizarContadorSeleccionFechaFab() {
        const checks = Array.from(document.querySelectorAll('#rec_tbody_muestras .rec-chk-fila-fab'));
        const marcados = checks.filter(c => c.checked);
        const total = checks.length;
        const nSel = marcados.length;

        const chkAll = document.getElementById('rec_chk_all_fab');
        if (chkAll) {
            chkAll.checked = (total > 0 && nSel === total);
            chkAll.indeterminate = (nSel > 0 && nSel < total);
        }
        const lblCount = document.getElementById('rec_fab_sel_count');
        if (lblCount) lblCount.textContent = String(nSel);

        const btnSel = document.getElementById('rec_btn_fab_sel');
        const btnLim = document.getElementById('rec_btn_fab_limpiar_sel');
        if (btnSel) btnSel.style.display = nSel > 0 ? 'inline-flex' : 'none';
        if (btnLim) btnLim.style.display = nSel > 0 ? 'inline-flex' : 'none';

        checks.forEach(c => {
            const tr = c.closest('tr');
            if (!tr) return;
            tr.style.background = c.checked ? '#EFF6FF' : (tr.dataset.bgBase || '#ffffff');
        });
    }

    function toggleSeleccionTodasFilasFechaFab(marcado) {
        document.querySelectorAll('#rec_tbody_muestras .rec-chk-fila-fab').forEach(c => {
            c.checked = !!marcado;
        });
        actualizarContadorSeleccionFechaFab();
    }

    function limpiarSeleccionFilasFechaFab() {
        toggleSeleccionTodasFilasFechaFab(false);
        window.recUltimoIdxChkFechaFab = null;
    }

    function aplicarFechaFabricacionMasiva(modo = 'todas') {
        if (recSoloLecturaActual) return;
        const inpMasivo = document.getElementById('rec_fecha_fab_masiva');
        const filas = Array.from(document.querySelectorAll('#rec_tbody_muestras tr'));
        const fb = document.getElementById('rec_feedback_msg');
        if (filas.length === 0) return;

        let fechaVal = inpMasivo ? String(inpMasivo.value || '').trim() : '';
        if (!fechaVal) {
            // Si el selector rápido está vacío, intentar tomar la fecha escrita en la Fila 1
            const inpFab1 = obtenerInputFechaFabFila(filas[0]);
            if (inpFab1 && String(inpFab1.value || '').trim() !== '') {
                fechaVal = String(inpFab1.value).trim();
                if (inpMasivo) inpMasivo.value = fechaVal;
            }
        }
        if (!fechaVal) {
            if (fb) {
                fb.innerHTML = '<span style="color:#b45309;"><i class="fa-solid fa-calendar-day me-1"></i>Seleccione primero una Fecha de Fabricación en el selector rápido (o pulse Hoy / Ayer).</span>';
            }
            if (inpMasivo) inpMasivo.focus();
            return;
        }

        let aplicadas = 0;
        filas.forEach(tr => {
            const inpFab = obtenerInputFechaFabFila(tr);
            if (!inpFab || inpFab.disabled || inpFab.readOnly) return;

            if (modo === 'vacias' && String(inpFab.value || '').trim() !== '') {
                return;
            }
            if (modo === 'seleccionadas') {
                const chk = tr.querySelector('.rec-chk-fila-fab');
                if (!chk || !chk.checked) return;
            }

            inpFab.value = fechaVal;
            recalcularFilaDatosRecepcion(tr, inpFab);
            aplicadas++;
        });

        guardarEstadoTabActualEnMemoria();

        if (fb) {
            if (aplicadas > 0) {
                const descModo = modo === 'vacias'
                    ? 'en muestras vacías'
                    : (modo === 'seleccionadas' ? 'en muestras seleccionadas' : 'en todas las muestras');
                fb.innerHTML = `<span style="color:#15803d;"><i class="fa-solid fa-calendar-check me-1"></i>Fecha de Fabricación <strong>${escapeHtml(fechaVal)}</strong> aplicada ${descModo} (<strong>${aplicadas}</strong> fila${aplicadas === 1 ? '' : 's'}). Edades y demás campos intactos.</span>`;
            } else {
                const msgCero = modo === 'vacias'
                    ? 'No había filas con Fecha de Fabricación vacía.'
                    : 'Seleccione al menos una fila con su casilla antes de aplicar.';
                fb.innerHTML = `<span style="color:#64748b;"><i class="fa-solid fa-circle-info me-1"></i>${msgCero}</span>`;
            }
        }
    }

    (function initAtajoEnterFechaFabMasiva() {
        const inp = document.getElementById('rec_fecha_fab_masiva');
        if (!inp) return;
        inp.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                const haySel = document.querySelectorAll('#rec_tbody_muestras .rec-chk-fila-fab:checked').length > 0;
                aplicarFechaFabricacionMasiva(haySel ? 'seleccionadas' : 'todas');
            }
        });
    })();

    function ocultarConfirmacionParcialRecepcion() {
        const bar = document.getElementById('rec_confirm_parcial_bar');
        if (bar) bar.style.display = 'none';
    }

    function mostrarConfirmacionParcialRecepcion(res) {
        const bar = document.getElementById('rec_confirm_parcial_bar');
        const txt = document.getElementById('rec_confirm_parcial_texto');
        const cods = document.getElementById('rec_confirm_parcial_codigos');
        const btnConf = document.getElementById('rec_btn_confirmar_envio_parcial');
        if (!bar || !txt || !cods) return;

        const cantComp = parseInt(res.muestras_completas_count || 0, 10);
        const cantBlanco = parseInt(res.muestras_en_blanco_count || 0, 10);
        const listaBlanco = Array.isArray(res.muestras_en_blanco) ? res.muestras_en_blanco : [];
        const preview = listaBlanco.slice(0, 8).join(', ');
        const extra = listaBlanco.length > 8 ? ` ... y ${listaBlanco.length - 8} más` : '';

        txt.innerHTML = `<i class="fa-solid fa-triangle-exclamation me-1"></i> Hay <strong>${cantComp} muestra(s) completa(s)</strong> y <strong>${cantBlanco} muestra(s) en blanco</strong>. ¿Desea enviar a revisión en Operaciones solo las ${cantComp} ya llenas y dejar las otras ${cantBlanco} pendientes?`;
        cods.textContent = listaBlanco.length > 0
            ? `Muestras que quedarán pendientes (en blanco): ${preview}${extra}`
            : 'Las muestras en blanco quedarán guardadas como pendientes para completarse después.';
        if (btnConf) {
            btnConf.innerHTML = `<i class="fa-solid fa-paper-plane"></i> Sí, enviar las ${cantComp} llenas a Operaciones`;
        }
        bar.style.display = 'block';
    }

    function confirmarEnvioParcialRecepcion() {
        guardarDatosRecepcionModal('enviar_revision', true);
    }

    function guardarDatosRecepcionModal(modoAccion = false, confirmarParcial = false) {
        if (recHojaActualId <= 0 || recSoloLecturaActual) return;
        ocultarConfirmacionParcialRecepcion();
        const enviarRevision = (modoAccion === 'enviar_revision');
        const marcarCompleta = (modoAccion === true);
        guardarEstadoTabActualEnMemoria();
        const payloadMuestras = {};
        const payloadDestinos = {};
        const orden = Array.isArray(window.recOrdenMuestras) ? window.recOrdenMuestras : [];
        const estado = window.recEstadoMuestras || {};
        orden.forEach(cod => {
            if (!cod || !estado[cod]) return;
            payloadMuestras[cod] = Object.assign({}, estado[cod].datos_recepcion || {});
            payloadDestinos[cod] = parseInt(estado[cod].id_detalle_cotizacion || 0, 10) || 0;
        });

        const btn = (enviarRevision || marcarCompleta) ? (document.getElementById('rec_btn_completar') || document.getElementById('rec_btn_guardar')) : document.getElementById('rec_btn_guardar');
        const textoOriginal = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i> Procesando...';
        }

        const csrfInput = document.querySelector('input[name="csrf_token"]');
        const formData = new FormData();
        formData.append('csrf_token', csrfInput ? csrfInput.value : '');
        formData.append('id_hoja', String(recHojaActualId));
        formData.append('muestras_recepcion_json', JSON.stringify(payloadMuestras));
        formData.append('muestras_destino_json', JSON.stringify(payloadDestinos));
        if (window.recAsteriscosPorDetalle && typeof window.recAsteriscosPorDetalle === 'object') {
            formData.append('columnas_asteriscos_por_detalle_json', JSON.stringify(window.recAsteriscosPorDetalle));
        }
        if (enviarRevision) {
            formData.append('enviar_recepcion_revision', '1');
            if (confirmarParcial) {
                formData.append('confirmar_envio_parcial', '1');
            }
        } else if (marcarCompleta) {
            formData.append('marcar_recepcion_completa', '1');
        }

        const endpoint = enviarRevision
            ? '/Cycsa/publico/hojas-servicio/enviar-recepcion-revision'
            : (marcarCompleta
                ? '/Cycsa/publico/hojas-servicio/marcar-recepcion-completa'
                : '/Cycsa/publico/hojas-servicio/guardar-datos-recepcion');

        fetch(endpoint, {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: formData
        })
        .then(r => r.json())
        .then(res => {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = textoOriginal;
            }
            if (res.status === 'success') {
                document.getElementById('rec_feedback_msg').innerHTML = `<span style="color:#15803d;"><i class="fa-solid fa-circle-check me-1"></i>${escapeHtml(res.message || 'Guardado correctamente.')}</span>`;
                if (enviarRevision || marcarCompleta) {
                    window.recRequiereRecargaPaginaAlCerrar = true;
                    cargarDatosRecepcionHoja(recOsActualId, recHojaActualId);
                } else {
                    const focoActual = (window.recProductoTabActivo !== null && window.recProductoTabActivo > 0) ? window.recProductoTabActivo : null;
                    cargarDatosRecepcionHoja(recOsActualId, recHojaActualId, focoActual);
                }
            } else if (res.status === 'needs_confirmation' && res.code === 'RECEPCION_PARCIAL_CONFIRMAR') {
                mostrarConfirmacionParcialRecepcion(res);
                document.getElementById('rec_feedback_msg').innerHTML = `<span style="color:#b45309;"><i class="fa-solid fa-circle-info me-1"></i>Datos guardados en borrador. Confirme arriba si desea enviar solo las muestras ya llenas.</span>`;
            } else {
                document.getElementById('rec_feedback_msg').innerHTML = `<span style="color:#dc2626;"><i class="fa-solid fa-triangle-exclamation me-1"></i>${escapeHtml(res.message || 'Error al guardar.')}</span>`;
            }
        })
        .catch(() => {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = textoOriginal;
            }
            document.getElementById('rec_feedback_msg').innerHTML = '<span style="color:#dc2626;">Error de red al guardar los datos de recepción.</span>';
        });
    }

    function reabrirRecepcionModal() {
        if (recHojaActualId <= 0) return;
        const motivo = window.prompt('Indique el motivo obligatorio de reapertura de recepción (mínimo 5 caracteres):', '');
        if (motivo === null) return;
        if (motivo.trim().length < 5) {
            document.getElementById('rec_feedback_msg').innerHTML = '<span style="color:#dc2626;">El motivo de reapertura debe tener al menos 5 caracteres.</span>';
            return;
        }
        const csrfInput = document.querySelector('input[name="csrf_token"]');
        const formData = new FormData();
        formData.append('csrf_token', csrfInput ? csrfInput.value : '');
        formData.append('id_hoja', String(recHojaActualId));
        formData.append('motivo_reapertura', motivo.trim());

        fetch('/Cycsa/publico/hojas-servicio/reabrir-recepcion', {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: formData
        })
        .then(r => r.json())
        .then(res => {
            if (res.status === 'success') {
                document.getElementById('rec_feedback_msg').innerHTML = `<span style="color:#15803d;"><i class="fa-solid fa-circle-check me-1"></i>${escapeHtml(res.message || 'Recepción reabierta.')}</span>`;
                cargarDatosRecepcionHoja(recOsActualId, recHojaActualId);
            } else {
                document.getElementById('rec_feedback_msg').innerHTML = `<span style="color:#dc2626;">${escapeHtml(res.message || 'No se pudo reabrir la recepción.')}</span>`;
            }
        })
        .catch(() => {
            document.getElementById('rec_feedback_msg').innerHTML = '<span style="color:#dc2626;">Error de red al reabrir la recepción.</span>';
        });
    }

    // =========================================================================
    // 4. CONTROL DEL MODAL DE REVISIÓN DEL SUPERVISOR
    // =========================================================================
    const modRev = document.getElementById('modalRevision');

    function abrirModalRevision(idOS, codigoOS) {
        document.getElementById('rev_id_os').value = idOS;
        document.getElementById('rev_codigo_os').innerText = codigoOS;
        document.getElementById('wrapper-observacion').style.display = 'none';
        document.getElementById('btn-observar-os').style.display = 'inline-flex';
        document.getElementById('btn-aprobar-os').style.display = 'inline-flex';
        modRev.style.display = 'block';
    }

    function cerrarModalRevision() {
        modRev.style.display = 'none';
    }

    function mostrarCampoObservacion() {
        const wrap = document.getElementById('wrapper-observacion');
        if (wrap.style.display === 'none') {
            wrap.style.display = 'block';
            document.getElementById('btn-aprobar-os').style.display = 'none';
            document.getElementById('rev_motivo').focus();
        } else {
            const motivo = document.getElementById('rev_motivo').value.trim();
            if (motivo === '') {
                alert('Debe ingresar el motivo de la observación.');
                document.getElementById('rev_motivo').focus();
                return;
            }
            document.getElementById('rev_nuevo_estado').value = 'Estado 2: Observada';
            document.getElementById('form-revision-os').submit();
        }
    }

    function ejecutarAprobacionOS() {
        document.getElementById('rev_nuevo_estado').value = 'Estado 3: Ingreso Directo';
        document.getElementById('form-revision-os').submit();
    }

    // =========================================================================
    // 4B. CONTROLADOR MODAL EN LÍNEA CYCSA-RT-FM-40 B ASOCIADO A RT-FM-13
    // =========================================================================
    let fm40bOsActual = 0;
    let fm40bHojaActual = 0;
    let fm40bCambioGuardado = false;

    function abrirModalFm40B(idOS, idHoja = 0) {
        fm40bOsActual = parseInt(idOS, 10) || 0;
        fm40bHojaActual = parseInt(idHoja, 10) || 0;
        fm40bCambioGuardado = false;
        if (!fm40bOsActual) return;

        const mod = document.getElementById('modalFm40B');
        if (mod) mod.style.display = 'flex';
        document.getElementById('fm40b_id_os').value = fm40bOsActual;
        document.getElementById('fm40b_feedback').innerHTML = '';

        cargarDatosFm40B(fm40bOsActual, fm40bHojaActual);
    }

    function cerrarModalFm40B() {
        const mod = document.getElementById('modalFm40B');
        if (mod) mod.style.display = 'none';
        if (fm40bCambioGuardado && fm40bOsActual > 0) {
            window.location.href = '/Cycsa/publico/ordenes-servicio?id_os=' + fm40bOsActual;
        }
    }

    function cambiarHojaModalFm40B(nuevoIdHoja) {
        fm40bHojaActual = parseInt(nuevoIdHoja || '0', 10) || 0;
        document.getElementById('fm40b_feedback').innerHTML = '';
        cargarDatosFm40B(fm40bOsActual, fm40bHojaActual);
    }

    function cargarDatosFm40B(idOS, idHoja = 0) {
        const loader = document.getElementById('fm40b_loader');
        const cont = document.getElementById('fm40b_contenido');
        if (loader) loader.style.display = 'block';
        if (cont) cont.style.display = 'none';

        fetch(`/Cycsa/publico/ordenes-servicio/fm40b-datos?id_os=${encodeURIComponent(idOS)}&id_hoja=${encodeURIComponent(idHoja)}`)
            .then(r => r.json())
            .then(res => {
                if (loader) loader.style.display = 'none';
                if (cont) cont.style.display = 'block';
                if (res.status !== 'success') {
                    document.getElementById('fm40b_feedback').innerHTML = `<span style="color:#dc2626;">${escapeHtml(res.message || 'No se pudieron cargar los datos del 40 B.')}</span>`;
                    return;
                }

                const os = res.os || {};
                const fm = res.fm40b || {};
                const hojas = Array.isArray(res.hojas) ? res.hojas : [];
                const tecnicos = Array.isArray(res.tecnicos) ? res.tecnicos : [];
                const vehiculos = Array.isArray(res.vehiculos) ? res.vehiculos : [];

                document.getElementById('fm40b_info_os').innerText = os.codigo_os || ('O/S #' + idOS);
                document.getElementById('fm40b_info_cliente').innerText = os.cliente_nombre || '-';
                document.getElementById('fm40b_info_proyecto').innerText = os.nombre_proyecto || '-';

                // Selector de hoja RT-FM-13
                const selHoja = document.getElementById('fm40b_id_hoja_solicitud');
                if (selHoja) {
                    selHoja.innerHTML = '<option value="">— Sin hoja RT-FM-13 específica (General O/S) —</option>';
                    hojas.forEach(h => {
                        const regLabel = h.numero_registro ? ('Reg. ' + h.numero_registro) : ('Hoja #' + h.id);
                        const ensayoLabel = h.ensayo_nombre ? (' · ' + h.ensayo_nombre) : '';
                        const est40b = h.fm40b_estado ? (` [40 B: ${h.fm40b_estado}]`) : ' [Sin 40 B]';
                        const opt = document.createElement('option');
                        opt.value = h.id;
                        opt.textContent = `${regLabel}${ensayoLabel}${est40b}`;
                        if (parseInt(h.id, 10) === parseInt(res.id_hoja_seleccionada || idHoja || 0, 10)) {
                            opt.selected = true;
                        }
                        selHoja.appendChild(opt);
                    });
                }

                // Técnicos y vehículos
                const selTec = document.getElementById('fm40b_id_tecnico');
                if (selTec) {
                    selTec.innerHTML = '<option value="">— Seleccionar técnico —</option>';
                    tecnicos.forEach(t => {
                        const opt = document.createElement('option');
                        opt.value = t.id;
                        opt.textContent = t.nombre_completo || t.nombre || ('Técnico #' + t.id);
                        if (parseInt(t.id, 10) === parseInt(fm.id_tecnico || 0, 10)) opt.selected = true;
                        selTec.appendChild(opt);
                    });
                }

                const selVeh = document.getElementById('fm40b_id_vehiculo');
                if (selVeh) {
                    selVeh.innerHTML = '<option value="">— Seleccionar vehículo —</option>';
                    vehiculos.forEach(v => {
                        const opt = document.createElement('option');
                        opt.value = v.id;
                        const descVeh = [v.placa, v.marca, v.modelo, v.nombre].filter(Boolean).join(' · ');
                        opt.textContent = descVeh || ('Vehículo #' + v.id);
                        if (parseInt(v.id, 10) === parseInt(fm.id_vehiculo || 0, 10)) opt.selected = true;
                        selVeh.appendChild(opt);
                    });
                }

                document.getElementById('fm40b_fecha_ida').value = fm.fecha_ida || '';
                document.getElementById('fm40b_fecha_llegada').value = fm.fecha_llegada || '';
                document.getElementById('fm40b_lugar_muestreo').value = fm.lugar_muestreo || os.nombre_proyecto || '';
                document.getElementById('fm40b_num_muestreadores').value = fm.num_muestreadores || 1;
                document.getElementById('fm40b_cantidad_muestras_est').value = fm.cantidad_muestras_est || '';
                document.getElementById('fm40b_observaciones_campo').value = fm.observaciones_campo || '';

                // Limpiar y llenar checklist
                const chkData = fm.checklist || {};
                const form = document.getElementById('formFm40BModal');
                if (form) {
                    form.querySelectorAll('input[name^="chk["]').forEach(inp => {
                        const m = inp.name.match(/^chk\[(.+)\]$/);
                        const key = m ? m[1] : '';
                        if (inp.type === 'checkbox') {
                            inp.checked = !!(key && chkData[key]);
                        } else {
                            inp.value = (key && typeof chkData[key] !== 'undefined' && chkData[key] !== null) ? chkData[key] : '';
                        }
                    });
                }

                actualizarEstadoVisualFm40B(fm.id > 0 ? (fm.estado_muestreo || 'Programado') : 'Pendiente', fm.id > 0, os.id, res.id_hoja_seleccionada || idHoja, !!os.solo_lectura);
            })
            .catch(err => {
                if (loader) loader.style.display = 'none';
                if (cont) cont.style.display = 'block';
                console.error(err);
                document.getElementById('fm40b_feedback').innerHTML = '<span style="color:#dc2626;">Error de comunicación cargando datos 40 B.</span>';
            });
    }

    function actualizarEstadoVisualFm40B(estado, yaExiste, idOS, idHoja, soloLectura = false) {
        const badge = document.getElementById('fm40b_badge_estado');
        if (badge) {
            badge.innerText = estado || 'Pendiente';
            if (estado === 'Finalizado') {
                badge.style.background = '#10b981';
                badge.style.color = '#fff';
            } else if (estado === 'En Campo' || estado === 'Programado') {
                badge.style.background = '#f59e0b';
                badge.style.color = '#fff';
            } else {
                badge.style.background = 'rgba(255,255,255,0.22)';
                badge.style.color = '#fff';
            }
        }

        const sub = document.getElementById('fm40b_subtitulo');
        if (sub) {
            sub.innerText = idHoja > 0
                ? `Asociado a Hoja RT-FM-13 #${idHoja} en O/S`
                : 'Documento general de la Orden de Servicio';
        }

        const btnImp = document.getElementById('fm40b_btn_imprimir');
        if (btnImp) {
            if (yaExiste) {
                btnImp.href = `/Cycsa/publico/ordenes-servicio/imprimir-checklist?id=${encodeURIComponent(idOS)}${idHoja > 0 ? '&id_hoja=' + encodeURIComponent(idHoja) : ''}`;
                btnImp.style.display = 'inline-flex';
            } else {
                btnImp.style.display = 'none';
            }
        }

        const btnGuardar = document.getElementById('fm40b_btn_guardar');
        const btnCerrar40b = document.getElementById('fm40b_btn_cerrar_40b');
        if (btnGuardar) btnGuardar.style.display = soloLectura ? 'none' : 'inline-flex';
        if (btnCerrar40b) btnCerrar40b.style.display = soloLectura ? 'none' : 'inline-flex';
    }

    function marcarTodoFm40bModal() {
        const form = document.getElementById('formFm40BModal');
        if (!form) return;
        form.querySelectorAll('.fm40b-chk-salida').forEach(cb => {
            cb.checked = true;
            const cantA = document.getElementById(cb.id.replace('_chk_a', '_cant_a'));
            if (cantA && !cantA.value) cantA.value = '1';
        });
    }

    function guardarFm40bModal(accion = 'guardar') {
        const form = document.getElementById('formFm40BModal');
        if (!form) return;

        const idTec = document.getElementById('fm40b_id_tecnico')?.value || '';
        const idVeh = document.getElementById('fm40b_id_vehiculo')?.value || '';
        const fb = document.getElementById('fm40b_feedback');
        if (!idTec || !idVeh) {
            if (fb) fb.innerHTML = '<span style="color:#dc2626;"><i class="fa-solid fa-triangle-exclamation me-1"></i> Seleccione el técnico responsable y el vehículo asignado.</span>';
            if (!idTec) document.getElementById('fm40b_id_tecnico')?.focus();
            else document.getElementById('fm40b_id_vehiculo')?.focus();
            return;
        }

        const btnG = document.getElementById('fm40b_btn_guardar');
        const btnC = document.getElementById('fm40b_btn_cerrar_40b');
        if (btnG) btnG.disabled = true;
        if (btnC) btnC.disabled = true;
        if (fb) fb.innerHTML = '<span style="color:#0369a1;"><i class="fa-solid fa-spinner fa-spin me-1"></i> Guardando documento 40 B...</span>';

        const fd = new FormData(form);
        fd.append('accion_muestreo', accion);

        const csrfVal = form.querySelector('input[name="csrf_token"]')?.value || '<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? $csrfToken), ENT_QUOTES, 'UTF-8') ?>';
        if (csrfVal && !fd.get('csrf_token')) {
            fd.set('csrf_token', csrfVal);
        }
        fetch('/Cycsa/publico/ordenes-servicio/guardar-fm40b', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfVal },
            body: fd
        })
        .then(r => r.json())
        .then(res => {
            if (btnG) btnG.disabled = false;
            if (btnC) btnC.disabled = false;
            if (res.status === 'success') {
                fm40bCambioGuardado = true;
                const idHojaSel = parseInt(res.id_hoja_solicitud || fm40bHojaActual || 0, 10) || 0;
                actualizarEstadoVisualFm40B(res.estado_muestreo || 'En Campo', true, fm40bOsActual, idHojaSel, false);
                if (fb) {
                    fb.innerHTML = `<span style="color:#059669;"><i class="fa-solid fa-circle-check me-1"></i> ${escapeHtml(res.message || 'Guardado correctamente.')}</span>`;
                }
                const selHoja = document.getElementById('fm40b_id_hoja_solicitud');
                if (selHoja && idHojaSel > 0) {
                    const optSel = selHoja.querySelector(`option[value="${idHojaSel}"]`);
                    if (optSel) {
                        optSel.textContent = optSel.textContent.replace(/\s*\[[^\]]+\]\s*$/, '') + ` [40 B: ${res.estado_muestreo}]`;
                    }
                }
            } else {
                if (fb) fb.innerHTML = `<span style="color:#dc2626;">${escapeHtml(res.message || 'Error guardando FM-40 B.')}</span>`;
            }
        })
        .catch(err => {
            if (btnG) btnG.disabled = false;
            if (btnC) btnC.disabled = false;
            console.error(err);
            if (fb) fb.innerHTML = '<span style="color:#dc2626;">Error de comunicación con el servidor.</span>';
        });
    }

    // =========================================================================
    // 4C. CONTROLADOR MODAL PERÍODO MENSUAL / CONTRATO LARGO
    // =========================================================================
    let pcOsActual = 0;

    let pcCatalogoProductos = [];
    let pcDetallesOS = [];
    let pcProductosNuevos = [];
    let pcIdsQuitar = {};
    let pcEstadosActivos = {};
    let pcEstadosIniciales = {};
    let pcEsServicioMensual = false;

    function abrirModalPeriodoContrato(idOS, enfoque = 'periodo') {
        pcOsActual = parseInt(idOS, 10) || 0;
        if (!pcOsActual) return;

        pcCatalogoProductos = [];
        pcDetallesOS = [];
        pcProductosNuevos = [];
        pcIdsQuitar = {};
        pcEstadosActivos = {};
        pcEstadosIniciales = {};
        pcEsServicioMensual = false;

        const mod = document.getElementById('modalPeriodoContrato');
        if (mod) mod.style.display = 'flex';
        document.getElementById('pc_id_os').value = pcOsActual;
        document.getElementById('pc_feedback').innerHTML = '';
        const tbodyEx = document.getElementById('pc_tbody_existentes');
        if (tbodyEx) tbodyEx.innerHTML = '<tr><td colspan="6" style="padding:12px; text-align:center; color:#94a3b8;">Cargando productos...</td></tr>';
        renderProductosNuevosPeriodoOS();

        fetch(`/Cycsa/publico/ordenes-servicio/periodo-contrato-datos?id_os=${encodeURIComponent(pcOsActual)}`)
            .then(r => r.json())
            .then(res => {
                if (res.status !== 'success') {
                    document.getElementById('pc_feedback').innerHTML = `<span style="color:#dc2626;">${escapeHtml(res.message || 'No se pudo cargar el período.')}</span>`;
                    return;
                }
                const os = res.os || {};
                pcEsServicioMensual = !!os.es_servicio_mensual;
                pcDetallesOS = Array.isArray(res.detalles_os) ? res.detalles_os : [];
                pcCatalogoProductos = Array.isArray(res.catalogo_productos) ? res.catalogo_productos : [];
                pcDetallesOS.forEach(d => {
                    const act = (d.activo !== undefined) ? !!d.activo : (parseInt(d.permitido ?? 1, 10) === 1);
                    pcEstadosActivos[d.id] = act;
                    pcEstadosIniciales[d.id] = act;
                });

                document.getElementById('pc_subtitulo').innerText = `${os.codigo_os || ('O/S #' + pcOsActual)} · ${os.cliente_nombre || ''}`;

                const alertaAp = document.getElementById('pc_alerta_aprobada');
                if (alertaAp) {
                    if (os.es_aprobada) {
                        alertaAp.style.display = 'block';
                        document.getElementById('pc_estado_actual_lbl').innerText = os.estado || 'Aprobada';
                    } else {
                        alertaAp.style.display = 'none';
                    }
                }

                const esMult = !!os.es_multimes;
                document.getElementById('pc_es_multimes').checked = esMult;
                document.getElementById('pc_duracion_meses').value = os.duracion_meses || 3;
                document.getElementById('pc_fecha_inicio').value = os.fecha_inicio || new Date().toISOString().slice(0, 10);
                document.getElementById('pc_fecha_fin').value = os.fecha_fin || '';
                document.getElementById('pc_periodicidad').value = os.periodicidad || 'Mensual';

                togglePeriodoContratoTipo(esMult);
                if (esMult && !document.getElementById('pc_fecha_fin').value) {
                    recalcularFechaFinPeriodoModal();
                } else {
                    recalcularResumenPeriodoModal();
                }

                renderProductosExistentesPeriodoOS(!!os.solo_lectura);
                const filtroCat = document.getElementById('pc_filtro_cat');
                if (filtroCat) filtroCat.value = '';
                filtrarCatalogoPeriodoOS('');

                const secProds = document.getElementById('pc_seccion_productos');
                if (secProds) {
                    secProds.style.pointerEvents = os.solo_lectura ? 'none' : 'auto';
                    secProds.style.opacity = os.solo_lectura ? '0.65' : '1';
                    if (enfoque === 'productos') {
                        setTimeout(() => {
                            secProds.scrollIntoView({ behavior: 'smooth', block: 'start' });
                            if (filtroCat && !os.solo_lectura) filtroCat.focus();
                        }, 60);
                    }
                }

                const btnGuardar = document.getElementById('pc_btn_guardar');
                if (btnGuardar) btnGuardar.style.display = os.solo_lectura ? 'none' : 'inline-flex';
            })
            .catch(() => {
                document.getElementById('pc_feedback').innerHTML = '<span style="color:#dc2626;">Error de comunicación cargando período.</span>';
            });
    }

    function renderProductosExistentesPeriodoOS(soloLectura = false) {
        const tbody = document.getElementById('pc_tbody_existentes');
        const cntEl = document.getElementById('pc_productos_contador');
        if (!tbody) return;
        const activosExist = pcDetallesOS.filter(d => !pcIdsQuitar[d.id] && pcEstadosActivos[d.id] !== false).length;
        const desactivadosExist = pcDetallesOS.filter(d => !pcIdsQuitar[d.id] && pcEstadosActivos[d.id] === false).length;
        const activosTotal = activosExist + pcProductosNuevos.length;
        if (cntEl) {
            cntEl.innerText = `${activosTotal} activo(s)` + (desactivadosExist > 0 ? ` · ${desactivadosExist} desactivado(s)` : '');
        }

        if (pcDetallesOS.length === 0) {
            tbody.innerHTML = '<tr><td colspan="6" style="padding:12px; text-align:center; color:#94a3b8;">No hay productos registrados en esta O/S. Agregue desde el catálogo inferior.</td></tr>';
            return;
        }
        const esMensModalPc = !!(pcEsServicioMensual || document.getElementById('pc_es_multimes')?.checked);
        tbody.innerHTML = pcDetallesOS.map((d, idx) => {
            const marcadoQuitar = !!pcIdsQuitar[d.id];
            const estaActivo = !marcadoQuitar && (pcEstadosActivos[d.id] !== false);
            const rowBg = marcadoQuitar ? '#fef2f2' : (!estaActivo ? '#f8fafc' : '#ffffff');
            const txtStyle = marcadoQuitar
                ? 'text-decoration:line-through; color:#991b1b; opacity:0.75;'
                : (!estaActivo ? 'color:#64748b; text-decoration:line-through; opacity:0.8;' : '');
            const badgeEstado = marcadoQuitar
                ? '<span style="display:inline-block; margin-top:2px; font-size:10px; color:#991b1b; background:#fee2e2; border:1px solid #fca5a5; border-radius:4px; padding:1px 5px; font-weight:700;">Por eliminar</span>'
                : (!estaActivo
                    ? '<span style="display:inline-block; margin-top:2px; font-size:10px; color:#92400e; background:#fef3c7; border:1px solid #fde68a; border-radius:4px; padding:1px 5px; font-weight:700;">Desactivado (no aparece en RT-FM-13)</span>'
                    : '<span style="display:inline-block; margin-top:2px; font-size:10px; color:#065f46; background:#dcfce7; border:1px solid #bbf7d0; border-radius:4px; padding:1px 5px; font-weight:700;">Activo</span>');
            const badgeHist = d.tiene_historial
                ? ' <span style="display:inline-block; margin-top:2px; font-size:10px; color:#475569; background:#e2e8f0; border-radius:4px; padding:1px 5px;" title="Tiene muestras/resultados previos registrados">Con muestras</span>'
                : '';
            const esIlimPc = esMensModalPc
                && (d.cantidad_ilimitada === null || d.cantidad_ilimitada === undefined || d.cantidad_ilimitada === '' || parseInt(d.cantidad_ilimitada, 10) === 1);
            const cantNumPc = parseFloat(d.cantidad || 1);
            const cantCleanPc = Number.isInteger(cantNumPc) ? String(cantNumPc) : cantNumPc.toFixed(2).replace(/\.?0+$/, '');
            const cantCellPc = esMensModalPc
                ? `<input type="number" class="pc-ex-cant" min="0.01" step="any" value="${esIlimPc ? '' : cantCleanPc}" placeholder="∞" title="Dejar vacío para cantidad ilimitada (∞) o escribir el número" ${!estaActivo || soloLectura ? 'disabled' : ''} style="width:74px; padding:4px 6px; border:1px solid #cbd5e1; border-radius:5px; font-size:12px; text-align:center; font-weight:700;">`
                : `<input type="number" class="pc-ex-cant" min="0.01" step="any" value="${cantCleanPc}" ${!estaActivo || soloLectura ? 'disabled' : ''} style="width:74px; padding:4px 6px; border:1px solid #cbd5e1; border-radius:5px; font-size:12px; text-align:center; font-weight:700;">`;

            let accionesHtml = '—';
            if (!soloLectura) {
                if (marcadoQuitar) {
                    accionesHtml = `<button type="button" onclick="toggleQuitarProductoPeriodoOS(${d.id})" style="padding:3px 8px; border-radius:5px; border:1px solid #94a3b8; background:#f1f5f9; color:#334155; font-size:11px; font-weight:700; cursor:pointer;">Deshacer</button>`;
                } else {
                    const btnToggle = estaActivo
                        ? `<button type="button" onclick="toggleEstadoProductoPeriodoOS(${d.id})" style="padding:3px 8px; border-radius:5px; border:1px solid #fcd34d; background:#fffbeb; color:#92400e; font-size:11px; font-weight:700; cursor:pointer;" title="Desactivar este producto en la O/S (se conserva su historial y se puede reactivar)">Desactivar</button>`
                        : `<button type="button" onclick="toggleEstadoProductoPeriodoOS(${d.id})" style="padding:3px 8px; border-radius:5px; border:1px solid #86efac; background:#dcfce7; color:#166534; font-size:11px; font-weight:700; cursor:pointer;" title="Reactivar este producto en la O/S">Activar</button>`;
                    const btnDel = !d.tiene_historial
                        ? ` <button type="button" onclick="toggleQuitarProductoPeriodoOS(${d.id})" style="padding:3px 6px; border-radius:5px; border:1px solid #fca5a5; background:#fee2e2; color:#991b1b; font-size:11px; font-weight:700; cursor:pointer;" title="Eliminar definitivamente"><i class="fa-solid fa-trash-can"></i></button>`
                        : '';
                    accionesHtml = `<div style="display:inline-flex; align-items:center; gap:4px; justify-content:center;">${btnToggle}${btnDel}</div>`;
                }
            }

            return `
                <tr data-id-detalle="${d.id}" style="background:${rowBg};">
                    <td style="padding:5px 8px; text-align:center; border-bottom:1px solid #f1f5f9; font-weight:700; color:#64748b;">${idx + 1}</td>
                    <td style="padding:5px 8px; border-bottom:1px solid #f1f5f9;">
                        <input type="text" class="pc-ex-desc" value="${escapeHtml(d.descripcion_ensayo || '')}" ${!estaActivo || soloLectura ? 'disabled' : ''} style="width:100%; padding:4px 7px; border:1px solid #cbd5e1; border-radius:5px; font-size:12px; box-sizing:border-box; ${txtStyle}">
                        <div>${badgeEstado}${badgeHist}</div>
                    </td>
                    <td style="padding:5px 8px; text-align:center; border-bottom:1px solid #f1f5f9; color:#64748b;">${escapeHtml(d.unidad_medida || 'Unidad')}</td>
                    <td style="padding:5px 8px; text-align:center; border-bottom:1px solid #f1f5f9;">
                        ${cantCellPc}
                    </td>
                    <td style="padding:5px 8px; text-align:center; border-bottom:1px solid #f1f5f9;">
                        <input type="number" class="pc-ex-precio" min="0" step="0.01" value="${parseFloat(d.precio_unitario || 0).toFixed(2)}" ${!estaActivo || soloLectura ? 'disabled' : ''} style="width:88px; padding:4px 6px; border:1px solid #cbd5e1; border-radius:5px; font-size:12px; text-align:right;">
                    </td>
                    <td style="padding:5px 8px; text-align:center; border-bottom:1px solid #f1f5f9;">
                        ${accionesHtml}
                    </td>
                </tr>
            `;
        }).join('');
    }

    function toggleEstadoProductoPeriodoOS(idDet) {
        pcEstadosActivos[idDet] = !(pcEstadosActivos[idDet] !== false);
        renderProductosExistentesPeriodoOS(false);
    }

    function toggleQuitarProductoPeriodoOS(idDet) {
        if (pcIdsQuitar[idDet]) {
            delete pcIdsQuitar[idDet];
        } else {
            pcIdsQuitar[idDet] = true;
        }
        renderProductosExistentesPeriodoOS(false);
    }

    function filtrarCatalogoPeriodoOS(q) {
        const sel = document.getElementById('pc_select_cat');
        if (!sel) return;
        const term = String(q || '').toLowerCase().trim();
        sel.innerHTML = '<option value="">-- Seleccionar producto del catálogo --</option>';
        let primerMatch = '';
        pcCatalogoProductos.forEach(p => {
            const nom = (p.nombre_comercial || p.ensayo_servicio || '').trim();
            const cod = (p.codigo_servicio || '').trim();
            const norma = (p.norma_astm || '').trim();
            const texto = (nom + (cod ? ' [' + cod + ']' : '') + (norma ? ' · ' + norma : '')).trim();
            if (term === '' || texto.toLowerCase().includes(term)) {
                const opt = document.createElement('option');
                opt.value = p.id;
                opt.textContent = texto + (p.unidad_medida ? (' (' + p.unidad_medida + ')') : '');
                sel.appendChild(opt);
                if (primerMatch === '') {
                    primerMatch = String(p.id);
                }
            }
        });
        if (term !== '' && primerMatch !== '') {
            sel.value = primerMatch;
            actualizarPrecioSugeridoPeriodoOS();
        }
    }

    function actualizarPrecioSugeridoPeriodoOS() {
        const sel = document.getElementById('pc_select_cat');
        const pEl = document.getElementById('pc_nuevo_precio');
        const idProd = parseInt(sel?.value || '0', 10);
        if (!pEl || idProd <= 0) return;
        const prod = pcCatalogoProductos.find(p => parseInt(p.id, 10) === idProd);
        if (!prod) return;
        pEl.value = pcEsServicioMensual ? '0.00' : parseFloat(prod.precio || 0).toFixed(2);
    }

    function agregarProductoTemporalPeriodoOS() {
        const sel = document.getElementById('pc_select_cat');
        const cantEl = document.getElementById('pc_nueva_cant');
        const precioEl = document.getElementById('pc_nuevo_precio');
        const idProd = parseInt(sel?.value || '0', 10);
        if (idProd <= 0) {
            alert('Seleccione un producto del catálogo para agregar.');
            return;
        }
        const prod = pcCatalogoProductos.find(p => parseInt(p.id, 10) === idProd);
        if (!prod) return;
        const esMensAddPc = !!(pcEsServicioMensual || document.getElementById('pc_es_multimes')?.checked);
        const cantRawStr = String(cantEl?.value ?? '').trim();
        const esIlimNuevo = esMensAddPc && (cantRawStr === '' || parseFloat(cantRawStr) <= 0 || isNaN(parseFloat(cantRawStr)));
        const cant = esIlimNuevo ? 1 : Math.max(0.01, parseFloat(cantRawStr || '1') || 1);
        const precio = Math.max(0, parseFloat(precioEl?.value || '0') || 0);
        pcProductosNuevos.push({
            id_producto: idProd,
            descripcion_ensayo: (prod.nombre_comercial || prod.ensayo_servicio || 'Ensayo').trim(),
            unidad_medida: prod.unidad_medida || 'Unidad',
            cantidad: cant,
            cantidad_ilimitada: esIlimNuevo ? 1 : 0,
            precio_unitario: precio
        });
        if (sel) sel.value = '';
        const filtEl = document.getElementById('pc_filtro_cat');
        if (filtEl && filtEl.value.trim() !== '') {
            filtEl.value = '';
            filtrarCatalogoPeriodoOS('');
        }
        if (cantEl) cantEl.value = esMensAddPc ? '' : '1';
        if (precioEl) precioEl.value = '0';
        renderProductosNuevosPeriodoOS();
        renderProductosExistentesPeriodoOS(false);
    }

    function quitarProductoTemporalPeriodoOS(idx) {
        pcProductosNuevos.splice(idx, 1);
        renderProductosNuevosPeriodoOS();
        renderProductosExistentesPeriodoOS(false);
    }

    function renderProductosNuevosPeriodoOS() {
        const wrap = document.getElementById('pc_nuevos_wrap');
        const tbody = document.getElementById('pc_tbody_nuevos');
        if (!wrap || !tbody) return;
        if (pcProductosNuevos.length === 0) {
            wrap.style.display = 'none';
            tbody.innerHTML = '';
            return;
        }
        wrap.style.display = 'block';
        const esMensNuevosPc = !!(pcEsServicioMensual || document.getElementById('pc_es_multimes')?.checked);
        tbody.innerHTML = pcProductosNuevos.map((p, idx) => {
            const esIlimP = esMensNuevosPc && (parseInt(p.cantidad_ilimitada || 0, 10) === 1);
            const cantNumP = parseFloat(p.cantidad || 1);
            const cantTxtP = Number.isInteger(cantNumP) ? String(cantNumP) : cantNumP.toFixed(2).replace(/\.?0+$/, '');
            return `
            <tr>
                <td style="padding:5px 8px; border-top:1px solid #dcfce7; font-weight:600; color:#0f172a;">${escapeHtml(p.descripcion_ensayo)}</td>
                <td style="padding:5px 8px; border-top:1px solid #dcfce7; text-align:center; color:#475569;">${escapeHtml(p.unidad_medida)}</td>
                <td style="padding:5px 8px; border-top:1px solid #dcfce7; text-align:center; font-weight:700;">${esIlimP ? '<span title="Cantidad ilimitada (Servicio Mensual)" style="font-size:18px; color:#1F3864;">&infin;</span>' : cantTxtP}</td>
                <td style="padding:5px 8px; border-top:1px solid #dcfce7; text-align:right; font-family:monospace;">${parseFloat(p.precio_unitario || 0).toFixed(2)}</td>
                <td style="padding:5px 8px; border-top:1px solid #dcfce7; text-align:center;">
                    <button type="button" onclick="quitarProductoTemporalPeriodoOS(${idx})" style="background:#fee2e2; color:#991b1b; border:none; border-radius:4px; padding:2px 7px; cursor:pointer; font-weight:700;">&times;</button>
                </td>
            </tr>
        `;
        }).join('');
    }

    function cerrarModalPeriodoContrato() {
        const mod = document.getElementById('modalPeriodoContrato');
        if (mod) mod.style.display = 'none';
    }

    function togglePeriodoContratoTipo(activo) {
        const box = document.getElementById('pc_campos_multimes');
        if (!box) return;
        box.style.opacity = activo ? '1' : '0.45';
        box.style.pointerEvents = activo ? 'auto' : 'none';
        if (activo && !document.getElementById('pc_fecha_fin').value) {
            recalcularFechaFinPeriodoModal();
        }
        recalcularResumenPeriodoModal();
        if (pcDetallesOS.length > 0) {
            renderProductosExistentesPeriodoOS(false);
            renderProductosNuevosPeriodoOS();
        }
    }

    function seleccionarDuracionMesesModal(meses) {
        document.getElementById('pc_es_multimes').checked = true;
        togglePeriodoContratoTipo(true);
        document.getElementById('pc_duracion_meses').value = meses;
        recalcularFechaFinPeriodoModal();
    }

    function recalcularFechaFinPeriodoModal() {
        const fi = document.getElementById('pc_fecha_inicio')?.value;
        const m = Math.max(1, parseInt(document.getElementById('pc_duracion_meses')?.value || '3', 10) || 3);
        const ffEl = document.getElementById('pc_fecha_fin');
        if (fi && ffEl) {
            const d = new Date(fi + 'T00:00:00');
            if (!isNaN(d.getTime())) {
                d.setMonth(d.getMonth() + m);
                ffEl.value = d.toISOString().slice(0, 10);
            }
        }
        recalcularResumenPeriodoModal();
    }

    function recalcularMesesDesdeFechaFinModal() {
        const fi = document.getElementById('pc_fecha_inicio')?.value;
        const ff = document.getElementById('pc_fecha_fin')?.value;
        if (fi && ff) {
            const d1 = new Date(fi + 'T00:00:00');
            const d2 = new Date(ff + 'T00:00:00');
            if (!isNaN(d1.getTime()) && !isNaN(d2.getTime()) && d2 >= d1) {
                const diffMonths = Math.max(1, (d2.getFullYear() - d1.getFullYear()) * 12 + (d2.getMonth() - d1.getMonth()));
                document.getElementById('pc_duracion_meses').value = diffMonths;
            }
        }
        recalcularResumenPeriodoModal();
    }

    function recalcularResumenPeriodoModal() {
        const resEl = document.getElementById('pc_resumen_vigencia');
        if (!resEl) return;
        const activo = document.getElementById('pc_es_multimes')?.checked;
        if (!activo) {
            resEl.innerText = 'Modalidad Puntual (sin vigencia mensual extendida).';
            return;
        }
        const m = parseInt(document.getElementById('pc_duracion_meses')?.value || '0', 10) || 0;
        const fi = document.getElementById('pc_fecha_inicio')?.value || '';
        const ff = document.getElementById('pc_fecha_fin')?.value || '';
        const per = document.getElementById('pc_periodicidad')?.value || 'Mensual';

        document.querySelectorAll('.pc-mes-pill').forEach(btn => {
            const bm = parseInt(btn.getAttribute('data-meses') || '0', 10);
            if (bm === m) {
                btn.style.background = '#3730a3';
                btn.style.color = '#fff';
                btn.style.borderColor = '#3730a3';
            } else {
                btn.style.background = '';
                btn.style.color = '';
                btn.style.borderColor = '';
            }
        });

        let diasTxt = '';
        if (ff) {
            const hoy = new Date();
            hoy.setHours(0, 0, 0, 0);
            const dFin = new Date(ff + 'T00:00:00');
            if (!isNaN(dFin.getTime())) {
                const diffDays = Math.round((dFin - hoy) / (1000 * 60 * 60 * 24));
                diasTxt = diffDays >= 0 ? ` · Faltan ${diffDays} días para finalizar` : ` · Vencido hace ${Math.abs(diffDays)} días`;
            }
        }
        resEl.innerText = `Contrato Largo (${per}) · ${m} ${m === 1 ? 'mes' : 'meses'} · Del ${fi || '—'} al ${ff || '—'}${diasTxt}`;
    }

    function guardarPeriodoContratoModal() {
        const form = document.getElementById('formPeriodoContratoModal');
        if (!form) return;

        const btn = document.getElementById('pc_btn_guardar');
        const fb = document.getElementById('pc_feedback');
        if (btn) btn.disabled = true;
        if (fb) fb.innerHTML = '<span style="color:#3730a3;"><i class="fa-solid fa-spinner fa-spin me-1"></i> Guardando período...</span>';

        const fd = new FormData(form);
        const csrfVal = form.querySelector('input[name="csrf_token"]')?.value || '<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? $csrfToken), ENT_QUOTES, 'UTF-8') ?>';
        if (csrfVal && !fd.get('csrf_token')) {
            fd.set('csrf_token', csrfVal);
        }

        // Recolectar cambios de productos (modificados, agregados, desactivados, reactivados y quitados)
        const productosModificar = [];
        const productosDesactivar = [];
        const productosActivar = [];
        let totalActivosResultantes = pcProductosNuevos.length;
        const mapaInicialDets = {};
        pcDetallesOS.forEach(d => { mapaInicialDets[d.id] = d; });

        document.querySelectorAll('#pc_tbody_existentes tr[data-id-detalle]').forEach(tr => {
            const idDet = parseInt(tr.getAttribute('data-id-detalle') || '0', 10);
            if (!idDet || pcIdsQuitar[idDet]) return;

            const eraActivo = pcEstadosIniciales[idDet] !== false;
            const esActivoAhora = pcEstadosActivos[idDet] !== false;
            if (esActivoAhora) {
                totalActivosResultantes++;
            }
            if (eraActivo && !esActivoAhora) {
                productosDesactivar.push(idDet);
            } else if (!eraActivo && esActivoAhora) {
                productosActivar.push(idDet);
            }

            if (esActivoAhora) {
                const orig = mapaInicialDets[idDet] || {};
                const desc = tr.querySelector('.pc-ex-desc')?.value?.trim() || '';
                const esMensGuardarPc = !!(pcEsServicioMensual || document.getElementById('pc_es_multimes')?.checked);
                const cantRawVal = String(tr.querySelector('.pc-ex-cant')?.value ?? '').trim();
                const esIlimAhora = esMensGuardarPc && cantRawVal === '';
                const eraIlimOrig = esMensGuardarPc && (orig.cantidad_ilimitada === null || orig.cantidad_ilimitada === undefined || orig.cantidad_ilimitada === '' || parseInt(orig.cantidad_ilimitada, 10) === 1);
                const cant = esIlimAhora ? 1 : parseFloat(cantRawVal || '1');
                const precio = parseFloat(tr.querySelector('.pc-ex-precio')?.value || '0');
                const cambioDesc = desc !== '' && desc !== String(orig.descripcion_ensayo || '').trim();
                const cambioIlim = esMensGuardarPc && (esIlimAhora !== eraIlimOrig);
                const cambioCant = !esIlimAhora && !isNaN(cant) && Math.abs(cant - parseFloat(orig.cantidad || 1)) > 0.0001;
                const cambioPrecio = !isNaN(precio) && Math.abs(precio - parseFloat(orig.precio_unitario || 0)) > 0.0001;
                if ((esIlimAhora || (!isNaN(cant) && cant > 0)) && (cambioDesc || cambioCant || cambioIlim || cambioPrecio)) {
                    productosModificar.push({
                        id_detalle: idDet,
                        descripcion_ensayo: desc,
                        cantidad: cant,
                        cantidad_ilimitada: esIlimAhora ? 1 : 0,
                        precio_unitario: isNaN(precio) ? 0 : Math.max(0, precio)
                    });
                }
            }
        });

        if (totalActivosResultantes <= 0) {
            if (btn) btn.disabled = false;
            if (fb) fb.innerHTML = '<span style="color:#dc2626;"><i class="fa-solid fa-triangle-exclamation me-1"></i> Debe mantener al menos un producto activo en la Orden de Servicio.</span>';
            return;
        }

        const idsQuitarArr = Object.keys(pcIdsQuitar).map(k => parseInt(k, 10)).filter(n => n > 0);
        if (productosModificar.length > 0) {
            fd.set('productos_modificar', JSON.stringify(productosModificar));
        }
        if (pcProductosNuevos.length > 0) {
            fd.set('productos_agregar', JSON.stringify(pcProductosNuevos));
        }
        if (idsQuitarArr.length > 0) {
            fd.set('productos_quitar', JSON.stringify(idsQuitarArr));
        }
        if (productosDesactivar.length > 0) {
            fd.set('productos_desactivar', JSON.stringify(productosDesactivar));
        }
        if (productosActivar.length > 0) {
            fd.set('productos_activar', JSON.stringify(productosActivar));
        }
        fetch('/Cycsa/publico/ordenes-servicio/guardar-periodo-contrato', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfVal },
            body: fd
        })
        .then(r => r.json())
        .then(res => {
            if (btn) btn.disabled = false;
            if (res.status === 'success') {
                if (fb) fb.innerHTML = `<span style="color:#059669;"><i class="fa-solid fa-circle-check me-1"></i> ${escapeHtml(res.message || 'Guardado.')}</span>`;
                setTimeout(() => {
                    window.location.href = '/Cycsa/publico/ordenes-servicio/ver?id=' + pcOsActual;
                }, 550);
            } else {
                if (fb) fb.innerHTML = `<span style="color:#dc2626;">${escapeHtml(res.message || 'Error guardando período.')}</span>`;
            }
        })
        .catch(() => {
            if (btn) btn.disabled = false;
            if (fb) fb.innerHTML = '<span style="color:#dc2626;">Error de comunicación con el servidor.</span>';
        });
    }

    // =========================================================================
    // 5. AUTO-APERTURA SI SE REDIRIGE CON id_os
    // =========================================================================
    <?php if (!empty($id_os_auto)): ?>
    <?php
    $codigoOSAuto = 'O/S #' . (int)$id_os_auto;
    foreach ($ordenes as $oAuto) {
        if ((int)$oAuto['id'] === (int)$id_os_auto) {
            $codigoOSAuto = $oAuto['codigo_os'];
            break;
        }
    }
    ?>
    document.addEventListener("DOMContentLoaded", function() {
        const idAuto = <?= (int)$id_os_auto ?>;
        const filaPrincipal = document.getElementById('fila-os-' + idAuto);
        if (filaPrincipal) {
            filaPrincipal.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        if (!MODO_VISTA_UNICA_OS) {
            <?php if (!empty($_GET['abrir_hoja'])): ?>
            abrirModalHojaSolicitud(idAuto, '<?= htmlspecialchars($codigoOSAuto, ENT_QUOTES, 'UTF-8') ?>', 0, true, '<?= htmlspecialchars($_GET['prefijo'] ?? 'MC', ENT_QUOTES, 'UTF-8') ?>');
            return;
            <?php elseif (!empty($_GET['recepcion_hoja'])): ?>
            window.location.href = '/Cycsa/publico/ordenes-servicio/ver?id=' + encodeURIComponent(idAuto) + '&recepcion_hoja=<?= (int)$_GET['recepcion_hoja'] ?>';
            return;
            <?php endif; ?>
        }
        if (typeof abrirModalOpcionesOS === 'function') {
            abrirModalOpcionesOS(idAuto);
        }
        <?php if (!empty($_GET['abrir_hoja'])): ?>
        if (typeof abrirModalHojaSolicitud === 'function') {
            abrirModalHojaSolicitud(idAuto, '<?= htmlspecialchars($codigoOSAuto, ENT_QUOTES, 'UTF-8') ?>', 0, true, '<?= htmlspecialchars($_GET['prefijo'] ?? 'MC', ENT_QUOTES, 'UTF-8') ?>');
        }
        <?php elseif (!empty($_GET['recepcion_hoja'])): ?>
        if (typeof abrirModalDatosRecepcion === 'function') {
            abrirModalDatosRecepcion(idAuto, '<?= htmlspecialchars($codigoOSAuto, ENT_QUOTES, 'UTF-8') ?>', <?= (int)$_GET['recepcion_hoja'] ?>);
        }
        <?php endif; ?>
    });
    <?php endif; ?>

    window.addEventListener('pageshow', function() {
        if (typeof rehabilitarBotonesEnvioHoja === 'function') {
            rehabilitarBotonesEnvioHoja();
        }
    });

    function abrirModalEnviarInformeOS(idDetalle, nombreEnsayo, clienteNombre, clienteEmail, codigoOS) {
        const mod = document.getElementById('modalEnviarInformeOS');
        if (!mod) return;
        document.getElementById('env_os_id_detalle').value = idDetalle;
        document.getElementById('env_os_txt_ensayo').textContent = nombreEnsayo || 'Informe de Ensayo';
        document.getElementById('env_os_txt_os').textContent = codigoOS || '';
        document.getElementById('env_os_txt_cliente').textContent = clienteNombre || '';
        document.getElementById('env_os_destinatario').value = clienteEmail || '';
        document.getElementById('env_os_asunto').value = 'Informe Oficial de Ensayo CYCSA - ' + (codigoOS || '') + ' (' + (nombreEnsayo || '') + ')';
        const btnPrev = document.getElementById('env_os_btn_prev_pdf');
        if (btnPrev) {
            btnPrev.href = '/Cycsa/publico/operaciones/descargar-matriz-pdf?id_detalle=' + encodeURIComponent(idDetalle);
        }
        mod.style.display = 'flex';
    }

    function cerrarModalEnviarInformeOS() {
        const mod = document.getElementById('modalEnviarInformeOS');
        if (mod) mod.style.display = 'none';
    }
</script>

<!-- MODAL: ENVIAR INFORME APROBADO AL CLIENTE (ATENCIÓN AL CLIENTE - ÓRDENES DE SERVICIO) -->
<div id="modalEnviarInformeOS" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.55); z-index:10050; align-items:center; justify-content:center; padding:16px;" onclick="if (event.target === this) cerrarModalEnviarInformeOS()">
    <div style="background:#ffffff; border-radius:12px; border:1px solid #cbd5e1; width:min(520px, 95vw); padding:22px 24px; box-shadow:0 20px 40px rgba(15,23,42,0.18);">
        <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #e2e8f0; padding-bottom:12px; margin-bottom:14px;">
            <h3 style="margin:0; font-size:17px; font-weight:700; color:#0f172a;">
                <i class="fa-solid fa-paper-plane" style="color:var(--cycsa-azul);"></i> Enviar Informe al Cliente
            </h3>
            <button type="button" onclick="cerrarModalEnviarInformeOS()" style="background:none; border:none; font-size:22px; color:#64748b; cursor:pointer; line-height:1;">&times;</button>
        </div>
        <form method="POST" action="/Cycsa/publico/operaciones/enviar-matriz-cliente">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="id_detalle" id="env_os_id_detalle" value="">
            <input type="hidden" name="redirect_to" value="/Cycsa/publico/ordenes-servicio">
            <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:10px 12px; margin-bottom:14px;">
                <div id="env_os_txt_ensayo" style="font-weight:700; color:#0f172a; font-size:13.5px;"></div>
                <div style="font-size:12px; color:#475569; margin-top:2px;">
                    Orden: <strong id="env_os_txt_os"></strong> · Cliente: <strong id="env_os_txt_cliente"></strong>
                </div>
            </div>
            <div style="margin-bottom:12px;">
                <label style="display:block; font-size:12.5px; font-weight:700; color:#334155; margin-bottom:5px;">Correo(s) del destinatario *</label>
                <input type="text" name="destinatario" id="env_os_destinatario" required placeholder="cliente@empresa.com, copia@empresa.com"
                       style="width:100%; box-sizing:border-box; padding:8px 10px; border:1px solid #cbd5e1; border-radius:8px; font-size:13.5px;">
                <div style="font-size:11.5px; color:#64748b; margin-top:3px;">Separe múltiples destinatarios con coma.</div>
            </div>
            <div style="margin-bottom:16px;">
                <label style="display:block; font-size:12.5px; font-weight:700; color:#334155; margin-bottom:5px;">Asunto del correo *</label>
                <input type="text" name="asunto" id="env_os_asunto" required
                       style="width:100%; box-sizing:border-box; padding:8px 10px; border:1px solid #cbd5e1; border-radius:8px; font-size:13.5px;">
            </div>
            <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; border-top:1px solid #e2e8f0; padding-top:14px; flex-wrap:wrap;">
                <a href="#" id="env_os_btn_prev_pdf" target="_blank" class="btn-cycsa btn-cycsa-secondary" style="min-height:34px; padding:5px 12px; font-size:12.5px;">
                    <i class="fa-solid fa-file-pdf text-danger"></i> Previsualizar PDF
                </a>
                <div style="display:flex; gap:8px;">
                    <button type="button" onclick="cerrarModalEnviarInformeOS()" class="btn-cycsa btn-cycsa-secondary" style="min-height:34px; padding:5px 12px; font-size:12.5px;">Cancelar</button>
                    <button type="submit" class="btn-cycsa btn-cycsa-primary" style="min-height:34px; padding:5px 14px; font-size:13px;">
                        Enviar por Correo
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
</div>
