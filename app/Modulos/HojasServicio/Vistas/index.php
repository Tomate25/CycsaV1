<?php
// Vista Premium del Módulo de Hojas de Servicio (CYCSA-RT-FM-13)
?>

<!-- Estilos Específicos Premium para Hojas de Servicio -->
<link rel="stylesheet" href="/Cycsa/publico/css/rtfm13_fullscreen.css">
<style>
    .hs-card {
        background: white;
        border-radius: 12px;
        border: 1px solid #e2e8f0;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.03);
        padding: 24px;
        margin-bottom: 25px;
    }

    .badge-hs {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 5px 10px;
        border-radius: 9999px;
        font-size: 11px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    
    .badge-nuevo { background: #eff6ff; color: #1e90ff; border: 1px solid #bfdbfe; }
    .badge-borrador { background: #f8fafc; color: #64748b; border: 1px solid #e2e8f0; }
    .badge-revision { background: #fef3c7; color: #d97706; border: 1px solid #fde68a; }
    .badge-observada { background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; }
    .badge-aprobado { background: #ecfdf5; color: #10b981; border: 1px solid #a7f3d0; }

    /* Estilos de pestañas (Tabs) */
    .hs-tabs {
        display: flex;
        gap: 10px;
        border-bottom: 2px solid #e2e8f0;
        padding-bottom: 1px;
        margin-bottom: 20px;
    }

    .hs-tab-btn {
        background: none;
        border: none;
        padding: 12px 20px;
        font-size: 14.5px;
        font-weight: 600;
        color: #64748b;
        cursor: pointer;
        border-bottom: 3px solid transparent;
        transition: all 0.2s;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .hs-tab-btn:hover {
        color: var(--cycsa-azul);
    }

    .hs-tab-btn.active {
        color: var(--cycsa-azul);
        border-bottom-color: var(--cycsa-azul);
    }

    .hs-tab-pane {
        display: none;
    }

    .hs-tab-pane.active {
        display: block;
    }

    /* Tabla Estilizada */
    .hs-table {
        width: 100%;
        border-collapse: collapse;
        text-align: left;
    }

    .hs-table th {
        background: #f8fafc;
        padding: 14px 16px;
        font-size: 11.5px;
        font-weight: 700;
        text-transform: uppercase;
        color: #475569;
        border-bottom: 1.5px solid #e2e8f0;
        letter-spacing: 0.5px;
    }

    .hs-table td {
        padding: 16px;
        font-size: 13.5px;
        color: #1e293b;
        border-bottom: 1px solid #f1f5f9;
        vertical-align: middle;
    }

    .hs-table tr:hover td {
        background: #f8fafc;
    }

    /* Botonera */
    .btn-accion-hs {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 7px 12px;
        font-size: 12.5px;
        font-weight: 600;
        border-radius: 6px;
        border: 1px solid transparent;
        cursor: pointer;
        transition: all 0.2s;
        text-decoration: none;
    }

    .btn-registrar { background: var(--cycsa-azul); color: white; }
    .btn-registrar:hover { background: var(--cycsa-azul-hover); }
    
    .btn-editar { background: #f1f5f9; color: #475569; border-color: #cbd5e1; }
    .btn-editar:hover { background: #e2e8f0; }

    .btn-enviar { background: #3b82f6; color: white; }
    .btn-enviar:hover { background: #2563eb; }

    .btn-aprobar { background: #10b981; color: white; }
    .btn-aprobar:hover { background: #059669; }

    .btn-pdf { background: #ef4444; color: white; }
    .btn-pdf:hover { background: #dc2626; }

    /* Estilos del Formulario Modal */
    .form-group {
        margin-bottom: 15px;
    }
    .form-group label {
        display: block;
        font-weight: 600;
        font-size: 12.5px;
        color: #475569;
        margin-bottom: 6px;
    }
    .form-control {
        width: 100%;
        padding: 9px 12px;
        border: 1px solid #cbd5e1;
        border-radius: 6px;
        font-size: 13.5px;
        outline: none;
        color: #1e293b;
        transition: border-color 0.2s;
    }
    .form-control:focus {
        border-color: var(--cycsa-azul);
        box-shadow: 0 0 0 3px rgba(16, 52, 135, 0.1);
    }
    .btn-cerrar {
        background: none;
        border: none;
        font-size: 24px;
        cursor: pointer;
        color: #64748b;
        transition: color 0.2s;
    }
    .btn-cerrar:hover {
        color: #ef4444;
    }
</style>

<!-- Cabecera del Módulo -->
<div class="header-flex" style="margin-bottom: 25px;">
    <div>
        <h2 style="font-family:'Outfit'; font-size:24px; font-weight:800; color:var(--cycsa-azul); margin:0;">
            <i class="fa-solid fa-file-signature"></i> Control de Hojas de Servicio (CYCSA-RT-FM-13)
        </h2>
        <p style="color:#64748b; margin-top:5px; font-size:14px;">
            Gestione el registro, revisión de datos comerciales/muestras y aprobación por parte de la supervisión antes del ingreso a laboratorio.
        </p>
    </div>
    
    <!-- Barra de Búsqueda -->
    <div class="filtro-barra">
        <form method="GET" action="/Cycsa/publico/hojas-servicio" style="display:flex; gap:10px;">
            <div class="search-input-wrapper" style="position:relative; width: 300px;">
                <i class="fa-solid fa-magnifying-glass" style="position:absolute; left:12px; top:12px; color:#94a3b8;"></i>
                <input type="text" name="buscar" value="<?= htmlspecialchars($busqueda) ?>" placeholder="Buscar por O/S, proyecto o cliente..." class="form-control" style="padding-left:35px; height: 40px;">
            </div>
            <button type="submit" class="btn-accion-hs btn-registrar" style="height: 40px; padding: 0 18px;"><i class="fa-solid fa-search"></i> Buscar</button>
            <?php if (!empty($busqueda)): ?>
                <a href="/Cycsa/publico/hojas-servicio" class="btn-accion-hs btn-editar" style="height: 40px; display:inline-flex; align-items:center;"><i class="fa-solid fa-circle-xmark"></i> Limpiar</a>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- Alertas de Sesión -->
<?php if (isset($_SESSION['exito'])): ?>
    <div style="background:#f0fdf4; border:1px solid #bbf7d0; color:#166534; padding:12px 18px; border-radius:8px; margin-bottom:20px; font-size:14px; font-weight:500;">
        <i class="fa-solid fa-circle-check" style="margin-right:8px;"></i> <?= $_SESSION['exito'] ?>
    </div>
    <?php unset($_SESSION['exito']); ?>
<?php endif; ?>
<?php if (isset($_SESSION['error'])): ?>
    <div style="background:#fef2f2; border:1px solid #fecaca; color:#991b1b; padding:12px 18px; border-radius:8px; margin-bottom:20px; font-size:14px; font-weight:500;">
        <i class="fa-solid fa-circle-xmark" style="margin-right:8px;"></i> <?= $_SESSION['error'] ?>
    </div>
    <?php unset($_SESSION['error']); ?>
<?php endif; ?>

<!-- Tabs de Navegación -->
<div class="hs-tabs">
    <button class="hs-tab-btn active" onclick="switchTab('tab-nuevas', this)">
        <i class="fa-solid fa-file-circle-plus"></i> Nuevas O/S <span style="background:#3b82f6; color:white; font-size:10px; padding:2px 6px; border-radius:10px; margin-left:4px;"><?= count($nuevas) ?></span>
    </button>
    <button class="hs-tab-btn" onclick="switchTab('tab-proceso', this)">
        <i class="fa-solid fa-hourglass-half"></i> En Proceso / Revisión <span style="background:#d97706; color:white; font-size:10px; padding:2px 6px; border-radius:10px; margin-left:4px;"><?= count($proceso) ?></span>
    </button>
    <button class="hs-tab-btn" onclick="switchTab('tab-aprobadas', this)">
        <i class="fa-solid fa-circle-check"></i> Hojas Aprobadas <span style="background:#10b981; color:white; font-size:10px; padding:2px 6px; border-radius:10px; margin-left:4px;"><?= count($aprobadas) ?></span>
    </button>
</div>

<!-- CONTENEDORES DE CONTENIDO (PANELES) -->

<!-- 1. TAB: NUEVAS (PENDIENTES) -->
<div id="tab-nuevas" class="hs-tab-pane active hs-card">
    <?php if (empty($nuevas)): ?>
        <div style="text-align:center; padding:40px 0; color:#64748b;">
            <i class="fa-solid fa-circle-info" style="font-size:32px; color:#94a3b8; margin-bottom:12px;"></i>
            <p style="font-size:14px; font-weight:500;">No hay nuevas Órdenes de Servicio pendientes de registrar Hoja de Solicitud.</p>
        </div>
    <?php else: ?>
        <div style="overflow-x:auto;">
            <table class="hs-table">
                <thead>
                    <tr>
                        <th>Código O/S</th>
                        <th>Cotización</th>
                        <th>Cliente / Empresa</th>
                        <th>Proyecto</th>
                        <th>Fecha Creación</th>
                        <th>Estado O/S</th>
                        <th style="text-align:right;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($nuevas as $n): ?>
                        <?php
                        // Determinar estado de muestreo para Casos A, B y C
                        $tieneHojasN = !empty($n['id_hoja']);
                        $tieneMuestrasMCN = false;
                        $tieneMuestrasMSN = false;
                        if (!empty($n['muestras_json'])) {
                            $mArrN = json_decode($n['muestras_json'], true) ?: [];
                            foreach ($mArrN as $m) {
                                $c = strtoupper(trim($m['nombre_muestra'] ?? ($m['codigo_muestra'] ?? '')));
                                if (str_starts_with($c, 'MC-')) $tieneMuestrasMCN = true;
                                if (str_starts_with($c, 'MS-')) $tieneMuestrasMSN = true;
                            }
                        }
                        $estadoMuestreo = 'sin_decidir';
                        
                        if (!empty($n['id_pm'])) {
                            if (in_array($n['estado_muestreo'], ['Programado', 'En Proceso', 'En Campo'])) {
                                $estadoMuestreo = 'en_proceso'; // Caso B: Técnico asignado en campo
                            } else {
                                $estadoMuestreo = 'muestreo_campo_finalizado'; // Caso C: Muestreo completado
                            }
                        } elseif ($tieneMuestrasMCN || $n['requiere_muestreo'] === 1 || $n['requiere_muestreo'] === '1') {
                            $estadoMuestreo = $tieneHojasN ? 'muestreo_campo_finalizado' : 'pendiente_programar';
                        } elseif ($tieneMuestrasMSN || $n['requiere_muestreo'] === 0 || $n['requiere_muestreo'] === '0') {
                            $estadoMuestreo = 'no_aplica';
                        }
                        ?>
                        <tr>
                            <td><strong style="color:var(--cycsa-azul); font-family:monospace;"><?= htmlspecialchars($n['codigo_os']) ?></strong></td>
                            <td><span style="font-family:monospace;"><?= htmlspecialchars($n['cot_codigo']) ?></span></td>
                            <td><strong><?= htmlspecialchars($n['cliente_nombre']) ?></strong></td>
                            <td><?= htmlspecialchars($n['nombre_proyecto']) ?></td>
                            <td><?= date('d/m/Y', strtotime($n['fecha_emision'])) ?></td>
                            <td>
                                <?php if (empty($n['id_hoja'])): ?>
                                    <?php if ($estadoMuestreo === 'en_proceso'): ?>
                                        <span class="badge-hs" style="background:#fef3c7; color:#92400e; border:1px solid #fde68a;">
                                            <i class="fa-solid fa-truck-pickup"></i> Muestreo en Campo
                                        </span>
                                        <?php if (!empty($n['tecnico_muestreo_nombre'])): ?>
                                            <div style="font-size:11px; color:#64748b; margin-top:2px;">Téc: <?= htmlspecialchars($n['tecnico_muestreo_nombre']) ?></div>
                                        <?php endif; ?>
                                    <?php elseif ($estadoMuestreo === 'muestreo_campo_finalizado' || $estadoMuestreo === 'finalizado'): ?>
                                        <span class="badge-hs" style="background:#dcfce7; color:#15803d; border:1px solid #86efac;">
                                            <i class="fa-solid fa-check-circle"></i> Muestreo Finalizado
                                        </span>
                                    <?php elseif ($estadoMuestreo === 'pendiente_programar'): ?>
                                        <span class="badge-hs" style="background:#e0f2fe; color:#0369a1; border:1px solid #7dd3fc;">
                                            <i class="fa-solid fa-truck-pickup"></i> Requiere Muestreo
                                        </span>
                                    <?php elseif ($estadoMuestreo === 'no_aplica'): ?>
                                        <span class="badge-hs" style="background:#f1f5f9; color:#475569; border:1px solid #cbd5e1;">
                                            <i class="fa-solid fa-flask"></i> Ingreso Directo
                                        </span>
                                    <?php else: ?>
                                        <span class="badge-hs badge-nuevo"><i class="fa-solid fa-circle-question"></i> Por Definir</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="badge-hs badge-borrador"><i class="fa-solid fa-pen-to-square"></i> Borrador</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right; display:flex; justify-content:flex-end; gap:8px;">
                                <?php if (tienePermiso('operaciones', 'crear_editar')): ?>
                                    <?php if (empty($n['id_hoja'])): ?>
                                        <button type="button" class="btn-accion-hs btn-registrar"
                                                data-id-os="<?= $n['id'] ?>"
                                                data-codigo-os="<?= htmlspecialchars($n['codigo_os']) ?>"
                                                data-estado-muestreo="<?= $estadoMuestreo ?>"
                                                data-tecnico="<?= htmlspecialchars($n['tecnico_muestreo_nombre'] ?? '') ?>"
                                                data-fecha-ida="<?= !empty($n['fecha_ida']) ? date('d/m/Y H:i', strtotime($n['fecha_ida'])) : '' ?>"
                                                data-fecha-llegada="<?= !empty($n['fecha_llegada']) ? date('d/m/Y H:i', strtotime($n['fecha_llegada'])) : '' ?>"
                                                onclick="iniciarRegistroHojaRTFM13(this)">
                                            <i class="fa-solid fa-file-circle-plus"></i> Registrar Hoja RT-FM-13
                                        </button>
                                    <?php else: ?>
                                        <a href="/Cycsa/publico/hojas-servicio/descargar?id_os=<?= $n['id'] ?>" target="_blank" class="btn-accion-hs btn-pdf" title="Ver PDF preliminar de la Hoja de Servicio">
                                            <i class="fa-solid fa-file-pdf"></i> Ver PDF
                                        </a>
                                        <a href="/Cycsa/publico/laboratorio/imprimir-solicitud?id_hoja=<?= (int)$n['id_hoja'] ?>" target="_blank" class="btn-accion-hs" style="background:#7c3aed; color:white;" title="Ver / Imprimir Hoja RT-FM-60">
                                            <i class="fa-solid fa-flask"></i> Hoja RT-FM-60
                                        </a>
                                        <button type="button" class="btn-accion-hs btn-editar" onclick="abrirModalHojaSolicitud(<?= $n['id'] ?>, '<?= $n['codigo_os'] ?>')">
                                            <i class="fa-solid fa-edit"></i> Editar
                                        </button>
                                        <form method="POST" action="/Cycsa/publico/hojas-servicio/enviar-revision" style="margin:0;">
                                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                            <input type="hidden" name="id_os" value="<?= $n['id'] ?>">
                                            <button type="submit" class="btn-accion-hs btn-enviar">
                                                <i class="fa-solid fa-paper-plane"></i> Enviar a Revisión
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- 2. TAB: EN PROCESO / REVISIÓN -->
<div id="tab-proceso" class="hs-tab-pane hs-card">
    <?php if (empty($proceso)): ?>
        <div style="text-align:center; padding:40px 0; color:#64748b;">
            <i class="fa-solid fa-circle-info" style="font-size:32px; color:#94a3b8; margin-bottom:12px;"></i>
            <p style="font-size:14px; font-weight:500;">No hay Hojas de Servicio en proceso de edición o revisión.</p>
        </div>
    <?php else: ?>
        <div style="overflow-x:auto;">
            <table class="hs-table">
                <thead>
                    <tr>
                        <th>Código O/S</th>
                        <th>Código Hoja</th>
                        <th>Cliente / Empresa</th>
                        <th>Proyecto</th>
                        <th>Fase Actual / Estado</th>
                        <th style="text-align:right;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($proceso as $p): ?>
                        <tr>
                            <td><strong style="color:var(--cycsa-azul); font-family:monospace;"><?= htmlspecialchars($p['codigo_os']) ?></strong></td>
                            <td><span style="font-family:monospace; font-weight:600; color:#475569;"><?= htmlspecialchars($p['codigo_documento']) ?></span></td>
                            <td><strong><?= htmlspecialchars($p['cliente_nombre']) ?></strong></td>
                            <td><?= htmlspecialchars($p['nombre_proyecto']) ?></td>
                            <td>
                                <?php if ($p['estado'] === 'Estado 1: Recepcion'): ?>
                                    <span class="badge-hs badge-borrador"><i class="fa-solid fa-pen-to-square"></i> Borrador</span>
                                <?php elseif ($p['estado'] === 'Estado 2: Revision'): ?>
                                    <span class="badge-hs badge-revision"><i class="fa-solid fa-hourglass-half"></i> En Revisión Supervisor</span>
                                <?php elseif ($p['estado'] === 'Estado 2: Observada'): ?>
                                    <span class="badge-hs badge-observada"><i class="fa-solid fa-triangle-exclamation"></i> Observada</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right; display:flex; justify-content:flex-end; gap:8px;">
                                <!-- PDF Oficial Previo -->
                                <a href="/Cycsa/publico/hojas-servicio/descargar?id_os=<?= $p['id'] ?>" target="_blank" class="btn-accion-hs btn-pdf" title="Ver PDF preliminar de la Hoja de Servicio">
                                    <i class="fa-solid fa-file-pdf"></i> Ver PDF
                                </a>
                                <?php if (!empty($p['id_hoja'])): ?>
                                <a href="/Cycsa/publico/laboratorio/imprimir-solicitud?id_hoja=<?= (int)$p['id_hoja'] ?>" target="_blank" class="btn-accion-hs" style="background:#7c3aed; color:white;" title="Ver / Imprimir Hoja RT-FM-60">
                                    <i class="fa-solid fa-flask"></i> Hoja RT-FM-60
                                </a>
                                <?php endif; ?>

                                <?php if ($p['estado'] === 'Estado 1: Recepcion' || $p['estado'] === 'Estado 2: Observada'): ?>
                                    <!-- Editar Borrador u Observada -->
                                    <?php if (tienePermiso('operaciones', 'crear_editar')): ?>
                                        <button type="button" class="btn-accion-hs btn-editar" onclick="abrirModalHojaSolicitud(<?= $p['id'] ?>, '<?= $p['codigo_os'] ?>')">
                                            <i class="fa-solid fa-edit"></i> Editar
                                        </button>
                                        
                                        <!-- Enviar a Revisión de Supervisor -->
                                        <form method="POST" action="/Cycsa/publico/hojas-servicio/enviar-revision" style="margin:0;">
                                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                            <input type="hidden" name="id_os" value="<?= $p['id'] ?>">
                                            <button type="submit" class="btn-accion-hs btn-enviar">
                                                <i class="fa-solid fa-paper-plane"></i> Enviar a Revisión
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                <?php elseif ($p['estado'] === 'Estado 2: Revision'): ?>
                                    <!-- Decisión Supervisor (Solo Rol 1 o 3) -->
                                    <?php if (in_array($_SESSION['usuario_rol'] ?? 0, [1, 3])): ?>
                                        <button type="button" class="btn-accion-hs btn-aprobar" onclick="abrirModalRevision(<?= $p['id'] ?>, '<?= $p['codigo_os'] ?>')">
                                            <i class="fa-solid fa-check"></i> Decisión Supervisor
                                        </button>
                                    <?php else: ?>
                                        <span style="font-size:12.5px; color:#64748b; font-style:italic;"><i class="fa-solid fa-lock"></i> Bloqueado en revisión</span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </tr>
                            <?php if ($p['estado'] === 'Estado 2: Observada' && !empty($p['motivo_observacion'])): ?>
                                <!-- Fila Expandida de Observación -->
                                <tr>
                                    <td colspan="6" style="background:#fff5f5; border-left:4px solid #ef4444; padding: 10px 16px; font-size:12.5px; color:#b91c1c;">
                                        <strong><i class="fa-solid fa-comment-dots"></i> Observaciones del Supervisor:</strong> <?= htmlspecialchars($p['motivo_observacion']) ?>
                                    </td>
                                </tr>
                            <?php endif; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- 3. TAB: HOJAS APROBADAS (FLUJO EN CURSO / FINALIZADO) -->
<div id="tab-aprobadas" class="hs-tab-pane hs-card">
    <?php if (empty($aprobadas)): ?>
        <div style="text-align:center; padding:40px 0; color:#64748b;">
            <i class="fa-solid fa-circle-info" style="font-size:32px; color:#94a3b8; margin-bottom:12px;"></i>
            <p style="font-size:14px; font-weight:500;">No hay Hojas de Servicio aprobadas todavía.</p>
        </div>
    <?php else: ?>
        <div style="overflow-x:auto;">
            <table class="hs-table">
                <thead>
                    <tr>
                        <th>Código O/S</th>
                        <th>Código Hoja</th>
                        <th>Cliente / Empresa</th>
                        <th>Proyecto</th>
                        <th>Estado Operativo O/S</th>
                        <th style="text-align:right;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($aprobadas as $a): ?>
                        <tr>
                            <td><strong style="color:var(--cycsa-azul); font-family:monospace;"><?= htmlspecialchars($a['codigo_os']) ?></strong></td>
                            <td><span style="font-family:monospace; font-weight:600; color:#475569;"><?= htmlspecialchars($a['codigo_documento']) ?></span></td>
                            <td><strong><?= htmlspecialchars($a['cliente_nombre']) ?></strong></td>
                            <td><?= htmlspecialchars($a['nombre_proyecto']) ?></td>
                            <td>
                                <span class="badge-hs badge-aprobado"><i class="fa-solid fa-circle-check"></i> <?= htmlspecialchars($a['estado']) ?></span>
                            </td>
                            <td style="text-align:right; display:flex; justify-content:flex-end; gap:8px;">
                                <a href="/Cycsa/publico/hojas-servicio/descargar?id_os=<?= $a['id'] ?>" target="_blank" class="btn-accion-hs btn-pdf">
                                    <i class="fa-solid fa-file-pdf"></i> PDF Oficial
                                </a>
                                <?php if (!empty($a['id_hoja'])): ?>
                                <a href="/Cycsa/publico/laboratorio/imprimir-solicitud?id_hoja=<?= (int)$a['id_hoja'] ?>" target="_blank" class="btn-accion-hs" style="background:#7c3aed; color:white;" title="Ver / Imprimir Hoja RT-FM-60">
                                    <i class="fa-solid fa-flask"></i> Hoja RT-FM-60
                                </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- ==========================================
     MODALES DENTRO DEL MÓDULO DE HOJAS
     ========================================== -->

<!-- MODAL REGISTRAR/EDITAR HOJA DE SOLICITUD DE SERVICIO (CYCSA-RT-FM-13) CON REFERENCIA O/S -->
<div id="modalHojaSolicitud" class="modal-premium">
    <div class="modal-premium-content modal-rtfm13-content">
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
                    </div>
                </div>
            </div>
            <div class="rtfm13-header-right">
                <button type="button" id="hs_btn_toggle_ref_os" onclick="toggleReferenciaOSRTFM13()" class="rtfm13-btn-ref-toggle" title="Mostrar u ocultar el panel lateral de Referencia O/S">
                    <i class="fa-solid fa-sidebar"></i> <span id="hs_btn_toggle_ref_os_lbl">Ver Referencia O/S</span>
                </button>
                <button type="button" onclick="cerrarModalHojaSolicitud()" class="rtfm13-btn-close" title="Cerrar modal">&times;</button>
            </div>
        </div>

        <!-- BARRA CONTEXTUAL O/S -->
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

        <div class="rtfm13-body-scroll" id="rtfm13_body_scroll">
        <div id="loading-hoja-solicitud" style="text-align:center; padding: 50px; display:none;">
            <i class="fa-solid fa-spinner fa-spin" style="font-size:36px; color:var(--rtfm13-azul);"></i>
            <p style="color:#64748b; margin-top:12px; font-size:14px; font-weight:600;">Cargando datos de la O/S y plantilla RT-FM-13...</p>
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

        <div id="wrapper-split-rt-fm-13" class="rtfm13-split-layout ref-collapsed" style="display:none;">
            
            <!-- PANEL LATERAL IZQUIERDO: REFERENCIA VISUAL DE LA ORDEN DE SERVICIO (SOLO LECTURA) -->
            <div class="rtfm13-sidebar-ref">
                <div style="display:flex; align-items:center; justify-content:space-between; border-bottom: 1.5px solid #cbd5e1; padding-bottom: 8px; margin-bottom: 12px;">
                    <span style="font-family:'Outfit'; font-weight:700; color:var(--cycsa-azul); font-size:12.5px; text-transform:uppercase; display:flex; align-items:center; gap:6px;">
                        <i class="fa-solid fa-file-contract"></i> Referencia O/S
                    </span>
                    <span id="ref_os_badge_estado" style="font-size:10px; font-weight:700; background:#e0f2fe; color:#0369a1; padding:2px 8px; border-radius:10px; text-transform:uppercase;">Solo Lectura</span>
                </div>

                <div style="font-size: 12px; color: #334155; display: flex; flex-direction: column; gap: 7px;">
                    <div><strong style="color:#0f172a;">Cliente:</strong> <span id="ref_os_cliente">--</span></div>
                    <div><strong style="color:#0f172a;">RUC / Cédula:</strong> <span id="ref_os_rfc" style="font-family:monospace;">--</span></div>
                    <div><strong style="color:#0f172a;">Atención a:</strong> <span id="ref_os_atencion">--</span></div>
                    <div><strong style="color:#0f172a;">Proyecto:</strong> <span id="ref_os_proyecto">--</span></div>
                    <div><strong style="color:#0f172a;">Dirección:</strong> <span id="ref_os_direccion">--</span></div>
                    <div><strong style="color:#0f172a;">Cotización:</strong> <span id="ref_os_cotizacion" style="font-family:monospace;">--</span></div>
                    <div><strong style="color:#0f172a;">Forma de Pago:</strong> <span id="ref_os_pago">--</span></div>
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
                <div id="ref_os_logistica_box" style="display:none; background:white; border:1px solid #93c5fd; border-radius:8px; padding:10px; margin-top:12px;">
                    <strong style="font-size:11px; color:#0369a1; text-transform:uppercase; display:block; margin-bottom:4px;">
                        <i class="fa-solid fa-truck-pickup"></i> Logística de Muestreo en Campo
                    </strong>
                    <div style="font-size:11.5px; color:#1e293b;">
                        <div><strong>Técnico:</strong> <span id="ref_os_tecnico"></span></div>
                        <div><strong>Vehículo:</strong> <span id="ref_os_vehiculo"></span></div>
                        <div><strong>Fechas:</strong> <span id="ref_os_fechas"></span></div>
                    </div>
                </div>

                <!-- Tabla de Ensayos Solicitados por el Cliente -->
                <div style="margin-top: 15px;">
                    <strong style="font-size:11px; color:#0f172a; text-transform:uppercase; display:flex; align-items:center; gap:6px; margin-bottom:6px;">
                        <i class="fa-solid fa-vials" style="color:var(--cycsa-azul);"></i> Ensayos Solicitados (O/S)
                    </strong>
                    <div style="overflow-x:auto; border:1px solid #cbd5e1; border-radius:6px; background:white;">
                        <table style="width:100%; border-collapse:collapse; font-size:11px;">
                            <thead>
                                <tr style="background:#f1f5f9; font-size:10px; text-transform:uppercase; color:#475569;">
                                    <th style="padding:6px 4px; text-align:center; border-bottom:1px solid #cbd5e1; width:20px;">#</th>
                                    <th style="padding:6px; text-align:left; border-bottom:1px solid #cbd5e1;">Descripción</th>
                                    <th style="padding:6px; text-align:center; border-bottom:1px solid #cbd5e1; width:35px;">Cant</th>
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

            <div class="rtfm13-tab-panel active" data-rtfm13-tab="1">
            <div class="rtfm13-section-card">
            <!-- 1. METADATOS Y CONTROL INTERNO -->
            <div style="font-family:'Outfit'; font-size:14px; font-weight:700; color:var(--rtfm13-azul); border-bottom:1px solid #e2e8f0; padding-bottom:6px; margin-bottom:12px;"><i class="fa-solid fa-clipboard-check"></i> Control Interno del Laboratorio</div>
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(210px, 1fr)); gap:14px; margin-bottom: 15px; align-items:flex-end;">
                <div class="form-group" style="display:flex; flex-direction:column; width:100%;">
                    <label style="font-size:12px; font-weight:700; color:#475569; margin-bottom:4px; white-space:nowrap;">No. Registro Laboratorio</label>
                    <input type="text" name="numero_registro" id="hs_numero_registro" class="form-control" style="font-size:13px; font-weight:700; height:38px; box-sizing:border-box;" placeholder="Ej: 23896">
                </div>
                <div class="form-group" style="display:flex; flex-direction:column; width:100%;">
                    <label style="font-size:12px; font-weight:700; color:#475569; margin-bottom:4px; white-space:nowrap;">Fecha/Hora de Llegada al Lab</label>
                    <input type="datetime-local" name="fecha_hora_llegada_laboratorio" id="hs_fecha_llegada" required class="form-control" style="font-size:13px; height:38px; box-sizing:border-box;">
                </div>
                <div class="form-group" style="display:flex; flex-direction:column; width:100%;">
                    <label style="font-size:12px; font-weight:700; color:#475569; margin-bottom:4px; white-space:nowrap;">Código del Documento</label>
                    <input type="text" name="codigo_documento" id="hs_codigo_documento" readonly class="form-control" style="background:#f1f5f9; font-weight:700; font-size:13px; height:38px; box-sizing:border-box;" value="CYCSA-RT-FM-13">
                </div>
            </div>

            <!-- 2. DATOS DEL CLIENTE -->
            <div style="font-family:'Outfit'; font-size:14px; font-weight:700; color:var(--cycsa-azul); border-bottom:1.5px solid #e2e8f0; padding-bottom:4px; margin-bottom:12px;"><i class="fa-solid fa-user-tie"></i> 1. Empresa o Cliente que Solicita el Servicio</div>
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(210px, 1fr)); gap:14px; margin-bottom: 12px; align-items:flex-end;">
                <div class="form-group" style="display:flex; flex-direction:column; width:100%;">
                    <label style="font-size:12px; font-weight:700; color:#475569; margin-bottom:4px; white-space:nowrap;">Nombre Empresa/Cliente</label>
                    <input type="text" name="nombre_empresa_o_cliente" id="hs_nombre_empresa" required class="form-control" style="font-size:13px; height:38px; box-sizing:border-box;">
                </div>
                <div class="form-group" style="display:flex; flex-direction:column; width:100%;">
                    <label style="font-size:12px; font-weight:700; color:#475569; margin-bottom:4px; white-space:nowrap;">Razón Social</label>
                    <input type="text" name="razon_social" id="hs_razon_social" class="form-control" style="font-size:13px; height:38px; box-sizing:border-box;" placeholder="Ej: CYCSA S.A. / Persona Natural">
                </div>
                <div class="form-group" style="display:flex; flex-direction:column; width:100%;">
                    <label style="font-size:12px; font-weight:700; color:#475569; margin-bottom:4px; white-space:nowrap;">Dirección Proyecto/Obra</label>
                    <input type="text" name="direccion_proyecto" id="hs_direccion" required class="form-control" style="font-size:13px; height:38px; box-sizing:border-box;">
                </div>
            </div>
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(210px, 1fr)); gap:14px; margin-bottom: 15px; align-items:flex-end;">
                <div class="form-group" style="display:flex; flex-direction:column; width:100%;">
                    <label style="font-size:12px; font-weight:700; color:#475569; margin-bottom:4px; white-space:nowrap;">Teléfono</label>
                    <input type="text" name="telefono" id="hs_telefono" required class="form-control" style="font-size:13px; height:38px; box-sizing:border-box;">
                </div>
                <div class="form-group" style="display:flex; flex-direction:column; width:100%;">
                    <label style="font-size:12px; font-weight:700; color:#475569; margin-bottom:4px; white-space:nowrap;">Correo Electrónico</label>
                    <input type="email" name="correo_electronico" id="hs_email" required class="form-control" style="font-size:13px; height:38px; box-sizing:border-box;">
                </div>
                <div class="form-group" style="display:flex; flex-direction:column; width:100%;">
                    <label style="font-size:12px; font-weight:700; color:#475569; margin-bottom:4px; white-space:nowrap;">Persona que entrega la muestra</label>
                    <input type="text" name="nombre_persona_entrega_muestra" id="hs_persona_entrega" required class="form-control" style="font-size:13px; height:38px; box-sizing:border-box;">
                </div>
            </div>

            <!-- 3. DATOS DE LA MUESTRA -->
            <div style="font-family:'Outfit'; font-size:14px; font-weight:700; color:var(--cycsa-azul); border-bottom:1.5px solid #e2e8f0; padding-bottom:4px; margin-bottom:12px;"><i class="fa-solid fa-flask-vial"></i> 1. Datos de la Muestra (1.1 y 1.2)</div>
            <div class="form-group" style="margin-bottom: 12px;">
                <label style="font-size:12px; font-weight:700; color:#475569; display:block; margin-bottom:4px;">1.1 Denominación-Descripción e Identificación de la Muestra &mdash; Naturaleza de la muestra:</label>
                <div style="display:flex; flex-wrap:wrap; gap:10px; margin-top:5px;">
                    <?php foreach (['Concreto', 'Bloques', 'Suelo', 'Adoquines', 'Agregados', 'Otros materiales'] as $nat): ?>
                        <label style="display:flex; align-items:center; gap:6px; background:#f8fafc; border:1px solid #cbd5e1; border-radius:6px; padding:6px 12px; font-size:13px; cursor:pointer;">
                            <input type="checkbox" name="naturaleza_muestra[]" value="<?= $nat ?>" class="hs-nat-checkbox"> <?= $nat ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div id="hs_bloque_acreditacion_productos" class="form-group" style="margin-bottom: 14px; background:#f8fafc; border:1px solid #cbd5e1; border-left:4px solid var(--cycsa-azul); border-radius:8px; padding:10px 14px;">
                <input type="hidden" name="acreditacion_productos_json" id="hs_acreditacion_productos_json" value="">
                <input type="hidden" name="es_acreditado" id="hs_es_acreditado_hidden" value="0">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:8px;">
                    <div>
                        <label style="font-size:12.5px; font-weight:700; color:#1F3864; display:block; margin:0;">
                            <i class="fa-solid fa-certificate"></i> Acreditación PJLA #134013 por Producto / Ensayo (CYCSA-RT-FM-22)
                        </label>
                        <div style="font-size:11px; color:#475569; margin-top:2px;">
                            Marque cuáles ensayos salen con el <strong>formato oficial acreditado (sello PJLA)</strong> y cuáles con el <strong>formato clásico sin logo</strong>.
                        </div>
                    </div>
                    <div id="hs_acred_acciones_rapidas" style="display:none; gap:6px; flex-wrap:wrap;">
                        <button type="button" onclick="seleccionarTodosAcreditacionHS(true)" style="padding:3px 9px; font-size:11px; font-weight:700; border-radius:5px; border:1px solid #86efac; background:#f0fdf4; color:#166534; cursor:pointer;">Marcar todos</button>
                        <button type="button" onclick="seleccionarTodosAcreditacionHS(false)" style="padding:3px 9px; font-size:11px; font-weight:700; border-radius:5px; border:1px solid #cbd5e1; background:#ffffff; color:#475569; cursor:pointer;">Ninguno</button>
                    </div>
                </div>
                <div id="hs_lista_acreditacion_productos" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(250px, 1fr)); gap:8px;"></div>
            </div>
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(210px, 1fr)); gap:14px; margin-bottom: 15px; align-items:flex-end;">
                <div class="form-group" style="display:flex; flex-direction:column; width:100%;">
                    <label style="font-size:12px; font-weight:700; color:#475569; margin-bottom:4px; white-space:nowrap;" title="Describir la ubicación del punto donde se tomó la muestra así como la comarca.">Procedencia/ Punto de muestreo:</label>
                    <input type="text" name="procedencia_punto_muestreo" id="hs_procedencia" required class="form-control" placeholder="Punto de toma y comarca" style="font-size:13px; height:38px; box-sizing:border-box;">
                </div>
                <div class="form-group" style="display:flex; flex-direction:column; width:100%;">
                    <label style="font-size:12px; font-weight:700; color:#475569; margin-bottom:4px; white-space:nowrap;">Persona quien tomó la muestra:</label>
                    <?php $claseSelectPersonaToma = 'form-control'; $estiloSelectPersonaToma = 'font-size:13px; height:38px; box-sizing:border-box;'; include __DIR__ . '/partials/persona_toma_selector_rtfm13.php'; ?>
                </div>
                <div class="form-group" style="display:flex; flex-direction:column; width:100%;">
                    <label style="font-size:12px; font-weight:700; color:#475569; margin-bottom:4px; white-space:nowrap;">1.2 Fecha y hora en que se tomó:</label>
                    <input type="datetime-local" name="fecha_hora_toma_muestra" id="hs_fecha_toma" required class="form-control" style="font-size:13px; height:38px; box-sizing:border-box;">
                </div>
            </div>

            </div>
            </div><!-- /PESTAÑA 1 -->

            <div class="rtfm13-tab-panel" data-rtfm13-tab="2">
            <div class="rtfm13-section-card">
            <!-- 4. IDENTIFICACIONES PROPIAS (TABLA DINÁMICA) -->
            <div style="display:flex; justify-content:space-between; align-items:center; font-family:'Outfit'; font-size:14px; font-weight:700; color:var(--rtfm13-azul); border-bottom:1px solid #e2e8f0; padding-bottom:8px; margin-bottom:12px; flex-wrap:wrap; gap:10px;">
                <span><i class="fa-solid fa-list-ol"></i> 3. Identificaciones Propias de la Muestra</span>
                <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                    <div style="background:#f8fafc; border:1.5px solid #cbd5e1; padding:3px 8px; border-radius:8px; display:inline-flex; align-items:center; gap:6px; font-size:12px;">
                        <span style="font-size:11px; font-weight:700; color:#64748b;"><i class="fa-solid fa-tag me-1"></i>Prefijo Asignado:</span>
                        <span id="hs_badge_prefijo_mc" style="cursor:default; background:#ffffff; color:#0369a1; border:1px solid #bae6fd; font-weight:700; padding:2px 8px; border-radius:6px; display:inline-flex; align-items:center; gap:5px; box-shadow:0 1px 3px rgba(3,105,161,0.08);">
                            <i class="fa-solid fa-truck-pickup text-primary"></i> MC (Campo) <i class="fa-solid fa-lock text-muted" style="font-size:10px; opacity:0.8;" title="Prefijo fijado por la modalidad de muestreo seleccionada"></i>
                        </span>
                        <span id="hs_badge_prefijo_ms" style="cursor:default; background:#ffffff; color:#065f46; border:1px solid #a7f3d0; font-weight:700; padding:2px 8px; border-radius:6px; display:none; align-items:center; gap:5px; box-shadow:0 1px 3px rgba(6,95,70,0.08);">
                            <i class="fa-solid fa-flask text-success"></i> MS (Sede/Lab) <i class="fa-solid fa-lock text-muted" style="font-size:10px; opacity:0.8;" title="Prefijo fijado por la modalidad de muestreo seleccionada"></i>
                        </span>
                    </div>
                    <button type="button" class="btn-accion-hs btn-registrar" style="padding:6px 14px; font-size:12.5px; cursor:pointer;" onclick="agregarFilaMuestraModal()">
                        <i class="fa-solid fa-plus"></i> Agregar Muestra
                    </button>
                </div>
            </div>

            <!-- BARRA DE ASIGNACIÓN GENERAL DE PLANTILLA (SELECTOR INTERACTIVO AJAX AMPLIADO) -->
            <div style="background:#f0fdf4; border:1.5px solid #86efac; border-radius:10px; padding:12px 16px; margin-bottom:15px; position:relative;">
                <input type="hidden" id="select_plantilla_global" name="plantilla_global_id" value="">
                
                <!-- Fila Superior: Encabezado y Acciones -->
                <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:10px;">
                    <div style="display:flex; align-items:center; gap:8px;">
                        <i class="fa-solid fa-layer-group text-success" style="font-size:18px;"></i>
                        <span style="font-size:13px; font-weight:700; color:#166534;">Plantilla de Ensayo Predeterminada:</span>
                        <span style="font-size:11.5px; color:#15803d; font-weight:500;">(Se asigna automáticamente a especímenes nuevos)</span>
                    </div>
                    <div style="display:flex; align-items:center; gap:8px;">
                        <button type="button" class="btn btn-success btn-sm" onclick="aplicarPlantillaATodasLasMuestras()" style="font-size:12px; font-weight:700; display:inline-flex; align-items:center; gap:6px; box-shadow:0 1px 3px rgba(0,0,0,0.06);">
                            <i class="fa-solid fa-check-double"></i> Aplicar a todas las muestras
                        </button>
                        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="abrirPreviewPlantillaGlobal()" style="font-size:12px; display:inline-flex; align-items:center; gap:5px;" title="Ver maqueta de la plantilla seleccionada">
                            <i class="fa-solid fa-eye"></i> Vista Previa
                        </button>
                    </div>
                </div>

                <!-- Fila Principal: Desplegable AJAX Full-Width -->
                <div style="position:relative; width:100%;">
                    <div id="trigger_plantilla_global" onclick="toggleDropdownPlantillasGlobal()" style="background:white; border:1.5px solid #86efac; border-radius:8px; padding:8px 14px; display:flex; align-items:center; justify-content:space-between; cursor:pointer; min-height:42px; transition:all 0.2s;" onmouseover="this.style.borderColor='#16a34a'; this.style.boxShadow='0 3px 8px rgba(22,163,74,0.12)';" onmouseout="this.style.borderColor='#86efac'; this.style.boxShadow='none';">
                        <div id="texto_plantilla_seleccionada" style="display:flex; align-items:center; gap:10px; font-size:12.5px; color:#334155; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">
                            <i class="fa-solid fa-file-waveform text-success" style="font-size:15px;"></i>
                            <span style="font-weight:600;">-- Seleccionar Plantilla General --</span>
                        </div>
                        <i class="fa-solid fa-chevron-down" style="color:#64748b; font-size:12px; margin-left:8px;"></i>
                    </div>

                    <!-- Panel Flotante Desplegable AJAX Espacioso -->
                    <div id="dropdown_plantillas_panel" style="display:none; position:absolute; top:calc(100% + 6px); left:0; width:100%; background:white; border:1.5px solid #cbd5e1; border-radius:10px; box-shadow:0 16px 36px rgba(0,0,0,0.2); z-index:99999; padding:14px; box-sizing:border-box;">
                        <div style="display:flex; align-items:center; gap:10px; margin-bottom:12px;">
                            <div style="position:relative; flex:1;">
                                <i class="fa-solid fa-magnifying-glass" style="position:absolute; left:12px; top:50%; transform:translateY(-50%); color:#94a3b8; font-size:13px;"></i>
                                <input type="text" id="input_buscar_plantilla_ajax" placeholder="Buscar por código (ej: FM-22, FM-61, FM-35), nombre o norma técnica..." oninput="filtrarPlantillasAjax(this.value)" style="width:100%; padding:8px 12px 8px 34px; font-size:13px; border:1.5px solid #cbd5e1; border-radius:6px; box-sizing:border-box; outline:none;" autocomplete="off">
                            </div>
                            <button type="button" onclick="cerrarDropdownPlantillasGlobal()" class="btn btn-sm btn-outline-secondary" style="padding:6px 10px; font-size:14px; line-height:1; cursor:pointer;" title="Cerrar">&times;</button>
                        </div>

                        <div style="display:flex; gap:8px; margin-bottom:10px; flex-wrap:wrap;">
                            <button type="button" class="btn-filtro-plt active" onclick="filtrarCategoriaPlantilla('todos', this)" style="padding:4px 12px; font-size:11.5px; font-weight:600; border-radius:14px; border:1px solid #0284c7; background:#0284c7; color:white; cursor:pointer;">Todas (<span id="cnt_plt_todas">0</span>)</button>
                            <button type="button" class="btn-filtro-plt" onclick="filtrarCategoriaPlantilla('cliente', this)" style="padding:4px 12px; font-size:11.5px; font-weight:600; border-radius:14px; border:1px solid #cbd5e1; background:#f8fafc; color:#475569; cursor:pointer;">⭐ Del Cliente (<span id="cnt_plt_cliente">0</span>)</button>
                            <button type="button" class="btn-filtro-plt" onclick="filtrarCategoriaPlantilla('servicio', this)" style="padding:4px 12px; font-size:11.5px; font-weight:600; border-radius:14px; border:1px solid #cbd5e1; background:#f8fafc; color:#475569; cursor:pointer;">🎯 Recomendadas (<span id="cnt_plt_servicio">0</span>)</button>
                        </div>

                        <div id="lista_resultados_plantillas_ajax" style="max-height:280px; overflow-y:auto; border:1px solid #e2e8f0; border-radius:6px; padding:6px;">
                            <!-- Inyectado dinámicamente por AJAX -->
                        </div>
                    </div>
                </div>
            </div>

            <?php include __DIR__ . '/partials/distribuidor_muestras_productos_rtfm13.php'; ?>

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
            <table class="rtfm13-table-muestras hs-table" style="width:100%; border-collapse:collapse;" id="hs-tabla-muestras">
                <thead>
                    <tr style="background:#f8fafc; font-size:11.5px; color:#475569; text-transform:uppercase;">
                        <th style="width:36px; padding:8px; border-bottom:1px solid #e2e8f0; text-align:center;">
                            <input type="checkbox" id="chk_sel_todas_muestras_rtfm13" onchange="toggleSeleccionTodasMuestrasRTFM13(this)" title="Seleccionar todas para asignar en lote" style="cursor:pointer; width:15px; height:15px;">
                        </th>
                        <th style="width:15%; padding:8px; border-bottom:1px solid #e2e8f0; text-align:left;">Identificación Espécimen</th>
                        <th style="width:22%; padding:8px; border-bottom:1px solid #e2e8f0; text-align:left;">Descripción de la Muestra / Elemento</th>
                        <th style="width:27%; padding:8px; border-bottom:1px solid #e2e8f0; text-align:left;">Producto / Ensayo Destino</th>
                        <th style="width:15%; padding:8px; border-bottom:1px solid #e2e8f0; text-align:left;">Plantilla</th>
                        <th style="width:76px; padding:8px; border-bottom:1px solid #e2e8f0; text-align:center;" title="Marcar las muestras que llevarán réplica interna (-CR)">Réplica CR</th>
                        <th style="width:6%; padding:8px; border-bottom:1px solid #e2e8f0; text-align:center;">Acción</th>
                    </tr>
                </thead>
                <tbody id="hs-tbody-muestras">
                    <!-- Filas inyectadas por JS -->
                </tbody>
            </table>
            </div>
            </div>
            </div><!-- /PESTAÑA 2 -->

            <div class="rtfm13-tab-panel" data-rtfm13-tab="3">
            <div class="rtfm13-section-card">
            <!-- 5. ANÁLISIS REQUERIDOS (CHECKBOXES) -->
            <div style="font-family:'Outfit'; font-size:14px; font-weight:700; color:var(--rtfm13-azul); border-bottom:1px solid #e2e8f0; padding-bottom:6px; margin-bottom:12px;"><i class="fa-solid fa-vial"></i> 4. Análisis Solicitados (Marcar todos los que apliquen)</div>
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:20px; margin-bottom:15px;">
                <!-- Sección Concreto -->
                <div style="background:#f8fafc; border:1px solid #e2e8f0; padding:12px; border-radius:8px;">
                    <strong style="font-size:13px; color:#1e293b; display:block; margin-bottom:8px; border-bottom:1px solid #cbd5e1; padding-bottom:4px;"><i class="fa-solid fa-cubes"></i> 3.1 Matrices Cementicias (Concreto)</strong>
                    <div style="display:flex; flex-direction:column; gap:6px;">
                        <label style="display:flex; align-items:center; gap:8px; font-size:13px; cursor:pointer;">
                            <input type="checkbox" name="req_resistencia_concreto" value="1" id="hs_req_resistencia_concreto"> Resistencia a Compresión (Cilindros/Núcleos)
                        </label>
                        <label style="display:flex; align-items:center; gap:8px; font-size:13px; cursor:pointer;">
                            <input type="checkbox" name="req_resistencia_adoquin" value="1" id="hs_req_resistencia_adoquin"> Resistencia a Compresión Adoquines
                        </label>
                        <label style="display:flex; align-items:center; gap:8px; font-size:13px; cursor:pointer;">
                            <input type="checkbox" name="req_resistencia_bloques" value="1" id="hs_req_resistencia_bloques"> Resistencia a Compresión de Bloques
                        </label>
                        <div class="form-group" style="margin-top:5px; margin-bottom:0;">
                            <label style="font-size:11px; font-weight:600; margin-bottom:2px;">Otros Ensayos de Concreto</label>
                            <input type="text" name="req_otros_concreto" id="hs_req_otros_concreto" class="form-control" style="font-size:12px; padding:6px 10px;" placeholder="Ej: Revenimiento adicional, flexión...">
                        </div>
                    </div>
                </div>

                <!-- Sección Suelo -->
                <div style="background:#f8fafc; border:1px solid #e2e8f0; padding:12px; border-radius:8px;">
                    <strong style="font-size:13px; color:#1e293b; display:block; margin-bottom:8px; border-bottom:1px solid #cbd5e1; padding-bottom:4px;"><i class="fa-solid fa-mountain"></i> 3.2 Geotecnia y Mecánica de Suelos</strong>
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:6px 10px;">
                        <label style="display:flex; align-items:center; gap:8px; font-size:12.5px; cursor:pointer;">
                            <input type="checkbox" name="req_granulometria" value="1" id="hs_req_granulometria"> Granulometría
                        </label>
                        <label style="display:flex; align-items:center; gap:8px; font-size:12.5px; cursor:pointer;">
                            <input type="checkbox" name="req_limites_atterberg" value="1" id="hs_req_limites_atterberg"> Límites Atterberg
                        </label>
                        <label style="display:flex; align-items:center; gap:8px; font-size:12.5px; cursor:pointer;">
                            <input type="checkbox" name="req_humedad" value="1" id="hs_req_humedad"> Contenido Humedad
                        </label>
                        <label style="display:flex; align-items:center; gap:8px; font-size:12.5px; cursor:pointer;">
                            <input type="checkbox" name="req_resistencia_corte" value="1" id="hs_req_resistencia_corte"> Resistencia Corte
                        </label>
                        <label style="display:flex; align-items:center; gap:8px; font-size:12.5px; cursor:pointer;">
                            <input type="checkbox" name="req_clasificacion_sucs_hr" value="1" id="hs_req_clasificacion_sucs_hr"> Clasificación SUCS/HR
                        </label>
                        <label style="display:flex; align-items:center; gap:8px; font-size:12.5px; cursor:pointer;">
                            <input type="checkbox" name="req_proctor_sm" value="1" id="hs_req_proctor_sm"> Proctor SM
                        </label>
                        <label style="display:flex; align-items:center; gap:8px; font-size:12.5px; cursor:pointer;">
                            <input type="checkbox" name="req_infiltracion" value="1" id="hs_req_infiltracion"> Ensayo Infiltración
                        </label>
                        <label style="display:flex; align-items:center; gap:8px; font-size:12.5px; cursor:pointer;">
                            <input type="checkbox" name="req_cbr" value="1" id="hs_req_cbr"> CBR Completo
                        </label>
                        <label style="display:flex; align-items:center; gap:8px; font-size:12.5px; cursor:pointer;">
                            <input type="checkbox" name="req_densidad" value="1" id="hs_req_densidad"> Densidad de Campo
                        </label>
                    </div>
                    <div class="form-group" style="margin-top:8px; margin-bottom:0;">
                        <label style="font-size:11px; font-weight:600; margin-bottom:2px;">Otros Suelos</label>
                        <input type="text" name="req_otros_suelo" id="hs_req_otros_suelo" class="form-control" style="font-size:12px; padding:6px 10px;" placeholder="Ej: Expansión libre, permeabilidad...">
                    </div>
                </div>
            </div>

            <!-- Sección Otros Materiales -->
            <div style="background:#f8fafc; border:1px solid #e2e8f0; padding:12px; border-radius:8px; margin-bottom:15px;">
                <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #cbd5e1; padding-bottom:4px; margin-bottom:8px;">
                    <label style="display:flex; align-items:center; gap:8px; font-size:13px; font-weight:700; color:#1e293b; cursor:pointer; margin:0;">
                        <input type="checkbox" name="req_otros_materiales" value="1" id="hs_req_otros_materiales"> 3.3 Ensayos Especiales / Otros Materiales (Acero, Asfalto, etc.)
                    </label>
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <textarea name="descripcion_otros_analisis" id="hs_descripcion_otros" class="form-control" rows="2" style="font-size:13px;" placeholder="Describa el ensayo especial solicitado..."></textarea>
                </div>
            </div>

            <!-- 6. CIERRE, OBSERVACIONES Y FIRMAS -->
            <div style="font-family:'Outfit'; font-size:14px; font-weight:700; color:var(--cycsa-azul); border-bottom:1.5px solid #e2e8f0; padding-bottom:4px; margin-bottom:12px;"><i class="fa-solid fa-signature"></i> Campos Finales / Cierre</div>
            <div class="form-group" style="margin-bottom:12px;">
                <label>Análisis adicionales</label>
                <textarea name="analisis_adicionales" id="hs_analisis_adicionales" class="form-control" rows="2" style="font-size:13px;" placeholder="Instrucciones adicionales para el laboratorio..."></textarea>
            </div>
            <div class="form-group" style="margin-bottom:15px;">
                <label>Observaciones</label>
                <textarea name="observaciones" id="hs_observaciones" class="form-control" rows="2" style="font-size:13px;" placeholder="Novedades observadas en la recepción..."></textarea>
            </div>
            <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:15px; margin-bottom:15px;">
                <div class="form-group">
                    <label>Persona CYCSA que Recibe</label>
                    <input type="text" name="nombre_recibe_cycsa" id="hs_nombre_recibe" required class="form-control" style="font-size:13px; padding:8px 12px;" placeholder="Nombre completo">
                </div>
                <div class="form-group">
                    <label>&nbsp;</label>
                    <div style="display:flex; align-items:center; height:38px;">
                        <label style="display:flex; align-items:center; gap:6px; font-size:13px; cursor:pointer; margin:0;">
                            <input type="checkbox" name="firma_recibe_cycsa" value="1" id="hs_firma_recibe_cycsa"> ¿Firma digitalizada receptor?
                        </label>
                    </div>
                </div>
                <div class="form-group">
                    <label>&nbsp;</label>
                    <div style="display:flex; align-items:center; height:38px;">
                        <label style="display:flex; align-items:center; gap:6px; font-size:13px; cursor:pointer; margin:0;">
                            <input type="checkbox" name="firma_cliente" value="1" id="hs_firma_cliente"> ¿Firma digitalizada cliente?
                        </label>
                    </div>
                </div>
            </div>

            <!-- ESPACIO DE FIRMA ADICIONAL VINCULADO AL INFORME OFICIAL (ABAJO IZQUIERDA) -->
            <div style="margin-bottom:15px; padding:12px 14px; background:#f8fafc; border:1px solid #cbd5e1; border-radius:8px;">
                <input type="hidden" name="incluir_firma_adicional" id="hs_incluir_firma_adicional" value="0">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
                    <div style="font-size:12.5px; color:#334155;">
                        <strong><i class="fa-solid fa-pen-nib me-1 text-primary"></i> Firma adicional en el informe oficial</strong>
                        <div style="font-size:11.5px; color:#64748b;">Si la activa, al imprimir/PDF se agregará un espacio de firma abajo a la izquierda junto a la firma oficial (abajo a la derecha).</div>
                    </div>
                    <button type="button" id="btn_toggle_firma_adicional_hs" onclick="toggleFirmaAdicionalHS()" class="btn btn-outline-primary btn-sm" style="font-weight:600;">
                        <i class="fa-solid fa-plus me-1"></i> Agregar espacio de firma
                    </button>
                </div>
                <div id="panel_firma_adicional_hs" style="display:none; margin-top:10px; padding-top:10px; border-top:1px dashed #cbd5e1; grid-template-columns:1fr 1fr; gap:12px;">
                    <div class="form-group">
                        <label>Nombre firmante adicional (abajo izquierda)</label>
                        <input type="text" name="firma_adicional_nombre" id="hs_firma_adicional_nombre" class="form-control" style="font-size:13px; padding:8px 12px;" placeholder="Opcional — dejar vacío para línea en blanco">
                    </div>
                    <div class="form-group">
                        <label>Cargo / Etiqueta de la firma adicional</label>
                        <input type="text" name="firma_adicional_cargo" id="hs_firma_adicional_cargo" class="form-control" style="font-size:13px; padding:8px 12px;" placeholder="Ej. Revisado por / Supervisor de Obra">
                    </div>
                </div>
            </div>

            <!-- CONTROL DE RECEPCIÓN FÍSICA Y CONGELAMIENTO ISO 17025 -->
            <div style="background:#fef3c7; border:1.5px solid #f59e0b; border-radius:8px; padding:12px 16px; margin-top:20px; display:flex; justify-content:space-between; align-items:center;">
                <div>
                    <label style="display:flex; align-items:center; gap:8px; font-weight:700; color:#92400e; font-size:13px; cursor:pointer; margin:0;">
                        <input type="checkbox" name="confirmar_recepcion_lims" value="1" id="chk_confirmar_recepcion_lims" style="transform:scale(1.2);">
                        <span><i class="fa-solid fa-lock text-warning me-1"></i>Confirmar Recepción Física y Congelar Plantillas (LIMS / ISO 17025)</span>
                    </label>
                    <div style="font-size:11px; color:#b45309; margin-left:26px; margin-top:2px;">
                        Al marcar esta opción, las plantillas de ensayo seleccionadas quedarán congeladas permanentemente para trazabilidad de auditoría.
                    </div>
                </div>
                <span class="badge bg-warning text-dark border border-warning" style="font-size:10.5px;">Trazabilidad ISO 17025</span>
            </div>

            </div>
            </div><!-- /PESTAÑA 3 -->
        </form>
        </div>
        </div>

        <div class="rtfm13-footer-sticky">
            <div class="rtfm13-footer-left">
                <i class="fa-solid fa-file-invoice" style="font-size:17px; color:#1F3864;"></i>
                <div>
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
                <button type="button" onclick="cerrarModalHojaSolicitud()" class="rtfm13-btn-action rtfm13-btn-cancel">
                    <i class="fa-solid fa-xmark"></i> Cancelar
                </button>
                <button type="button" onclick="enviarFormHojaServicioModulo()" class="rtfm13-btn-action rtfm13-btn-submit">
                    <i class="fa-solid fa-save"></i> Guardar y Generar PDF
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
            <textarea id="txtMotivoCambioModal" class="form-control" rows="3" style="font-size:12.5px;" placeholder="Ej: Cliente solicitó variante con columna de tamiz 1 1/4..."></textarea>
            <div id="errMotivoCambio" class="text-danger small mt-1" style="display:none; font-size:11px;">El motivo debe tener al menos 10 caracteres.</div>
        </div>
        <div style="display:flex; justify-content:flex-end; gap:8px;">
            <button type="button" class="btn btn-secondary btn-sm" onclick="cancelarCambioPlantillaModal()">Cancelar</button>
            <button type="button" class="btn btn-primary btn-sm" onclick="confirmarCambioPlantillaModal()" style="background:var(--cycsa-azul, #103487);">Confirmar Cambio</button>
        </div>
    </div>
</div>

<!-- MODAL VER PLANTILLA READONLY -->
<div id="modalVerPlantillaReadOnly" class="modal-premium" style="display:none; position:fixed; z-index:10001; left:0; top:0; width:100%; height:100%; overflow:auto; background-color:rgba(0,0,0,0.6);">
    <div class="modal-premium-content" style="width: 85%; max-width:1100px; background:white; margin:3% auto; border-radius:12px; box-shadow:0 15px 40px rgba(0,0,0,0.3); overflow:hidden;">
        <div style="display:flex; justify-content:space-between; align-items:center; background:#0f172a; color:white; padding:12px 20px;">
            <h5 style="margin:0; font-size:15px; font-weight:700;"><i class="fa-solid fa-file-invoice text-info me-2"></i>Maqueta y Formato de Informe de Ensayo</h5>
            <button type="button" onclick="cerrarVerPlantillaReadOnly()" style="background:none; border:none; color:white; font-size:24px; cursor:pointer;">&times;</button>
        </div>
        <div id="contenidoVerPlantillaReadOnly" style="max-height:80vh; overflow-y:auto; padding:0;">
            <div class="text-center py-5"><div class="spinner-border text-primary"></div></div>
        </div>
    </div>
</div>

<!-- MODAL DECISIÓN SUPERVISOR (Aprobar o Rehusar la Hoja de Servicio) -->
<div id="modalRevision" class="modal-premium" style="display:none; position:fixed; z-index:9999; left:0; top:0; width:100%; height:100%; overflow:auto; background-color:rgba(0,0,0,0.4);">
    <div class="modal-premium-content" style="width: 40%; max-width:500px; background:white; margin:10% auto; padding:25px; border-radius:12px; box-shadow:0 4px 20px rgba(0,0,0,0.15);">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h3 style="margin: 0; color: #1e293b; font-family: 'Outfit', sans-serif; font-size: 17px; font-weight: 700;">Revisión de Hoja de Servicio: <span id="rev_codigo_os" style="color:var(--cycsa-azul);"></span></h3>
            <button onclick="cerrarModalRevision()" class="btn-cerrar">&times;</button>
        </div>
        
        <form method="POST" action="/Cycsa/publico/hojas-servicio/procesar-revision" id="form-revision-os">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <input type="hidden" name="id_os" id="rev_id_os">
            <input type="hidden" name="estado" id="rev_nuevo_estado" value="">
            
            <div class="form-group" id="group-muestreo-check">
                <label style="font-weight: 700; font-size: 13px; color: #1e293b; margin-bottom: 8px;">¿Requiere Muestreo en Campo?</label>
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:15px;">
                    <label style="border: 2px solid #cbd5e1; border-radius: 8px; padding: 12px; cursor: pointer; text-align: center; display: block; background: white;" id="card-muestreo-si" onclick="setRequiereMuestreo(1)">
                        <input type="radio" name="requiere_muestreo" value="1" style="display:none;" id="radio-muestreo-si">
                        <div style="font-weight: 700; font-size: 14px; color: #1e293b;">SÍ REQUIERE</div>
                        <div style="font-size: 10px; color: #64748b; margin-top: 2px;">Ruta de Campo (Estado 3A)</div>
                    </label>
                    <label style="border: 2px solid #cbd5e1; border-radius: 8px; padding: 12px; cursor: pointer; text-align: center; display: block; background: white;" id="card-muestreo-no" onclick="setRequiereMuestreo(0)">
                        <input type="radio" name="requiere_muestreo" value="0" style="display:none;" id="radio-muestreo-no">
                        <div style="font-weight: 700; font-size: 14px; color: #1e293b;">NO REQUIERE</div>
                        <div style="font-size: 10px; color: #64748b; margin-top: 2px;">Ingreso Directo (Estado 3)</div>
                    </label>
                </div>
            </div>

            <div class="form-group" id="group-motivo-obs" style="display:none; margin-top: 15px;">
                <label style="font-weight: 700; font-size: 13px; color: #b91c1c; display: block; margin-bottom: 5px;">Indique el Motivo de Observación / Corrección (Requerido)</label>
                <textarea name="motivo_observacion" id="rev_motivo" class="form-control" rows="3" placeholder="Ej: Los diámetros de vigas son incorrectos en la descripción, corregir..."></textarea>
            </div>

            <div style="display: flex; justify-content: space-between; gap: 15px; margin-top: 25px; border-top:1px solid #cbd5e1; padding-top:15px;">
                <button type="button" onclick="ejecutarObservacionOS()" class="btn-accion-hs btn-pdf" style="cursor:pointer;"><i class="fa-solid fa-triangle-exclamation"></i> Observar / Rechazar</button>
                <div style="display:flex; gap:10px;">
                    <button type="button" onclick="cerrarModalRevision()" class="btn-accion-hs btn-editar" style="cursor:pointer;">Cancelar</button>
                    <button type="button" onclick="ejecutarAprobacionOS()" class="btn-accion-hs btn-registrar" id="btn-aprobar-submit" style="display:none; cursor:pointer;"><i class="fa-solid fa-circle-check"></i> Aprobar y Enviar</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- MODAL ELECCIÓN DE MUESTREO VS INGRESO DIRECTO -->
<div id="modalDecisionMuestreoGlobal" class="modal-hs" style="display:none; z-index:10000; align-items:center; justify-content:center;">
    <div class="modal-hs-content" style="max-width: 650px; border-radius: 12px; padding: 25px 30px; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.2); background:white;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; border-bottom: 2px solid #f1f5f9; padding-bottom: 12px;">
            <div style="font-family: 'Outfit', sans-serif; font-size: 18px; font-weight: 700; color: #0f172a; display:flex; align-items:center; gap:8px;">
                <i class="fa-solid fa-circle-question" style="color: var(--cycsa-azul);"></i> <span id="decision_titulo_modal">¿Cómo se Realizará el Muestreo de esta Hoja RT-FM-13?</span>
            </div>
            <button type="button" onclick="cerrarModalDecisionMuestreo()" style="background: none; border: none; font-size: 24px; color: #94a3b8; cursor: pointer; line-height: 1;">&times;</button>
        </div>

        <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:12px 15px; margin-bottom:20px;">
            <span style="font-size:11px; text-transform:uppercase; color:#64748b; font-weight:700; display:block;">Orden de Servicio:</span>
            <div id="decision_codigo_os" style="font-size:16px; font-weight:700; color:var(--cycsa-azul); font-family:monospace; margin-top:2px;">OS-2026-XXXX</div>
            <div id="decision_subtitulo_entrega" style="font-size:12px; color:#64748b; margin-top:4px;"></div>
        </div>

        <p style="font-size: 13.5px; color: #475569; margin-bottom: 20px; line-height: 1.5;">
            Seleccione el tipo de ingreso para esta Hoja de Solicitud de Servicio (CYCSA-RT-FM-13):
        </p>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 20px;">
            
            <!-- OPCIÓN 1: MUESTREO DIRECTO (LABORATORIO CENTRAL - PREFIJO MS) -->
            <div style="border: 2px solid #cbd5e1; border-radius: 10px; padding: 18px; display: flex; flex-direction: column; justify-content: space-between; background: white; transition: all 0.2s;" onmouseover="this.style.borderColor='#10b981'; this.style.boxShadow='0 4px 12px rgba(16,185,129,0.08)';" onmouseout="this.style.borderColor='#cbd5e1'; this.style.boxShadow='none';">
                <div>
                    <div style="width: 44px; height: 44px; border-radius: 8px; background: #ecfdf5; color: #059669; display: flex; align-items: center; justify-content: center; font-size: 20px; margin-bottom: 12px;">
                        <i class="fa-solid fa-flask"></i>
                    </div>
                    <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:6px;">
                        <h4 style="margin: 0; font-size: 15px; font-weight: 700; color: #0f172a;">Muestreo Directo</h4>
                        <span class="badge" style="background:#d1fae5; color:#065f46; font-family:monospace; font-weight:700; font-size:11px;">Prefijo MS</span>
                    </div>
                    <p style="font-size: 12px; color: #64748b; line-height: 1.4; margin: 0 0 15px 0;">
                        Los especímenes fueron entregados directamente por el cliente en el Laboratorio Central de CYCSA (sin salida de personal técnico).
                    </p>
                </div>
                <button type="button" class="btn-accion-hs" style="background: #10b981; color: white; width: 100%; padding: 10px; font-size: 13px; font-weight: 600; border-radius: 6px; border:none; cursor:pointer;" onclick="confirmarDecisionMuestreo('directo')">
                    <i class="fa-solid fa-file-circle-plus"></i> Abrir RT-FM-13 (Directo - MS)
                </button>
            </div>

            <!-- OPCIÓN 2: SE ENVÍA A CAMPO (MUESTREO EN OBRA - PREFIJO MC) -->
            <div style="border: 2px solid #cbd5e1; border-radius: 10px; padding: 18px; display: flex; flex-direction: column; justify-content: space-between; background: white; transition: all 0.2s;" onmouseover="this.style.borderColor='var(--cycsa-azul)'; this.style.boxShadow='0 4px 12px rgba(16,52,135,0.08)';" onmouseout="this.style.borderColor='#cbd5e1'; this.style.boxShadow='none';">
                <div>
                    <div style="width: 44px; height: 44px; border-radius: 8px; background: #eff6ff; color: var(--cycsa-azul); display: flex; align-items: center; justify-content: center; font-size: 20px; margin-bottom: 12px;">
                        <i class="fa-solid fa-truck-pickup"></i>
                    </div>
                    <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:6px;">
                        <h4 style="margin: 0; font-size: 15px; font-weight: 700; color: #0f172a;">Se envía a campo</h4>
                        <span class="badge" style="background:#e0f2fe; color:#0369a1; font-family:monospace; font-weight:700; font-size:11px;">Prefijo MC</span>
                    </div>
                    <p style="font-size: 12px; color: #64748b; line-height: 1.4; margin: 0 0 15px 0;">
                        Los técnicos de CYCSA van a obra a tomar las muestras. Abre el <strong>formulario para asignar técnico, vehículo, fechas y la Lista de Chequeo CYCSA-RT-FM-40 B</strong>.
                    </p>
                </div>
                <div style="display:flex; flex-direction:column; gap:8px;">
                    <button type="button" class="btn-accion-hs" style="background: var(--cycsa-azul); color: white; width: 100%; padding: 10px; font-size: 13px; font-weight: 600; border-radius: 6px; border:none; cursor:pointer;" onclick="confirmarDecisionMuestreo('logistica')">
                        <i class="fa-solid fa-truck-pickup"></i> Asignar Técnicos y Salida a Campo (FM-40 B)
                    </button>
                    <div id="btn_opcion_logistica_campo" style="text-align:center;">
                        <button type="button" onclick="confirmarDecisionMuestreo('campo')" style="background:none; border:none; color:#0284c7; font-size:11.5px; cursor:pointer; text-decoration:underline; padding:4px;" title="Si las muestras ya fueron tomadas y solo desea registrar la RT-FM-13">
                            <i class="fa-solid fa-file-signature"></i> O abrir RT-FM-13 directamente (Prefijo MC)
                        </button>
                    </div>
                </div>
            </div>

        </div>

        <div style="display: flex; justify-content: flex-end;">
            <button type="button" onclick="cerrarModalDecisionMuestreo()" style="background: #f1f5f9; border: 1px solid #cbd5e1; color: #64748b; padding: 8px 16px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer;">
                Cancelar
            </button>
        </div>
    </div>
</div>

<script>
    // Navegación entre pestañas (Tabs)
    function switchTab(tabId, btn) {
        document.querySelectorAll('.hs-tab-pane').forEach(p => p.classList.remove('active'));
        document.querySelectorAll('.hs-tab-btn').forEach(b => b.classList.remove('active'));
        
        document.getElementById(tabId).classList.add('active');
        btn.classList.add('active');
    }

    // Modal de Hoja de Solicitud (CYCSA-RT-FM-13)
    const modHS = document.getElementById('modalHojaSolicitud');
    const hsLoading = document.getElementById('loading-hoja-solicitud');
    const hsForm = document.getElementById('form-hoja-solicitud');

    let siguienteConsecutivoMuestra = 1;
    let siguienteConsecutivoMuestraInicial = 1;
    let anioActualMuestra = new Date().getFullYear();
    let prefijoMuestraActual = 'MC';
    let anioActual2Digitos = String(new Date().getFullYear()).slice(-2);

    // Detecta el máximo consecutivo usado en las filas actuales del tbody en cualquier prefijo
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

            const btns = document.querySelectorAll(`button[data-id-os="${idOS}"]`);
            btns.forEach(b => b.setAttribute('data-estado-muestreo', 'pendiente_programar'));
        }

        // Abrir siempre la Hoja RT-FM-13 con el prefijo seleccionado
        abrirModalHojaSolicitud(idOS, codigoOS, 0, true, prefijo);
    }

    // Intercepción Inteligente del clic en "Registrar Hoja RT-FM-13" (Casos A, B y C)
    function iniciarRegistroHojaRTFM13(btnOrId, codeParam, estadoParam, tecParam, idaParam, llegParam) {
        let idOS, codigoOS, estadoMuestreo, tecnico, fechaIda, fechaLlegada;

        if (typeof btnOrId === 'object' && btnOrId !== null) {
            idOS = btnOrId.getAttribute('data-id-os');
            codigoOS = btnOrId.getAttribute('data-codigo-os');
            estadoMuestreo = btnOrId.getAttribute('data-estado-muestreo') || 'sin_decidir';
            tecnico = btnOrId.getAttribute('data-tecnico') || '';
            fechaIda = btnOrId.getAttribute('data-fecha-ida') || '';
            fechaLlegada = btnOrId.getAttribute('data-fecha-llegada') || '';
        } else {
            idOS = btnOrId;
            codigoOS = codeParam || 'O/S #' + idOS;
            estadoMuestreo = estadoParam || 'sin_decidir';
            tecnico = tecParam || '';
            fechaIda = idaParam || '';
            fechaLlegada = llegParam || '';
        }

        // CASO B: MUESTREO EN PROCESO (El técnico se encuentra en campo)
        if (estadoMuestreo === 'en_proceso') {
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    title: 'Muestreo en campo en proceso',
                    html: `
                        <div style="text-align:left; font-size:13.5px; color:#475569; margin-top:8px; line-height:1.5;">
                            <div style="background:#fef3c7; border:1px solid #fde68a; border-radius:8px; padding:12px; margin-bottom:14px;">
                                <strong style="color:#92400e; display:block; margin-bottom:4px;"><i class="fa-solid fa-truck-pickup"></i> Estado: Técnico en Campo</strong>
                                <div style="font-size:12.5px; color:#78350f;">
                                    ${tecnico ? `<div><strong>Técnico:</strong> ${tecnico}</div>` : ''}
                                    ${fechaIda ? `<div><strong>Salida:</strong> ${fechaIda}</div>` : ''}
                                    ${fechaLlegada ? `<div><strong>Retorno estimado:</strong> ${fechaLlegada}</div>` : ''}
                                </div>
                            </div>
                            <p style="font-size:14px; font-weight:700; color:#0f172a; margin-bottom:6px;">¿El técnico ya regresó al laboratorio con los especímenes?</p>
                            <p style="font-size:12px; color:#64748b; margin:0;">Al confirmar, la orden se marcará como finalizada y podrá ingresar la Hoja RT-FM-13 inmediatamente.</p>
                        </div>
                    `,
                    icon: 'info',
                    showCancelButton: true,
                    showDenyButton: true,
                    confirmButtonText: '<i class="fa-solid fa-circle-check"></i> Sí, finalizar muestreo',
                    confirmButtonColor: '#10b981',
                    denyButtonText: '<i class="fa-solid fa-pen-to-square"></i> Ver / Editar Logística',
                    denyButtonColor: '#103487',
                    cancelButtonText: 'Aún en campo (Cerrar)',
                    cancelButtonColor: '#94a3b8',
                    reverseButtons: false,
                    focusConfirm: true
                }).then((result) => {
                    if (result.isConfirmed) {
                        Swal.fire({
                            title: 'Finalizando muestreo...',
                            allowOutsideClick: false,
                            didOpen: () => { Swal.showLoading(); }
                        });

                        const csrfVal = document.querySelector('input[name="csrf_token"]')?.value || '<?= $_SESSION['csrf_token'] ?? '' ?>';
                        const formData = new FormData();
                        formData.append('id_os', idOS);
                        formData.append('ajax', '1');
                        formData.append('csrf_token', csrfVal);

                        fetch('/Cycsa/publico/ordenes-servicio/finalizar-muestreo', {
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': csrfVal
                            },
                            body: formData
                        })
                        .then(r => r.json())
                        .then(res => {
                            if (res.status === 'success') {
                                Swal.close();
                                if (typeof btnOrId === 'object' && btnOrId !== null) {
                                    btnOrId.setAttribute('data-estado-muestreo', 'finalizado');
                                }
                                abrirModalDecisionMuestreo(idOS, codigoOS, false);
                            } else {
                                Swal.fire('Error', res.message || 'No se pudo finalizar el muestreo.', 'error');
                            }
                        })
                        .catch(err => {
                            console.error(err);
                            Swal.fire('Error', 'Error de comunicación con el servidor.', 'error');
                        });
                    } else if (result.isDenied) {
                        window.location.href = '/Cycsa/publico/ordenes-servicio/programar-muestreo?id=' + idOS;
                    }
                });
            } else {
                if (confirm("El técnico está en campo.\n\n¿El técnico ya regresó y desea FINALIZAR el muestreo para abrir la Hoja RT-FM-13?")) {
                    window.location.href = '/Cycsa/publico/ordenes-servicio/programar-muestreo?id=' + idOS;
                }
            }
            return;
        }

        // SIEMPRE preguntar si es muestreo directo o se envía a campo al generar RT-FM-13
        abrirModalDecisionMuestreo(idOS, codigoOS, false);
    }

    let idOSModalActual = 0;
    let codigoOSModalActual = '';

    function abrirModalHojaSolicitud(idOS, code, idHoja = 0, esNueva = false, prefijo = '') {
        // Navegación directa a pantalla completa dedicada RT-FM-13 (sin modal ni carga AJAX)
        if (!window.__FORZAR_MODAL_RTFM13_LEGACY__) {
            let urlPantalla = '/Cycsa/publico/hojas-servicio/formulario?id_os=' + encodeURIComponent(idOS);
            if (idHoja > 0) urlPantalla += '&id_hoja=' + encodeURIComponent(idHoja);
            if (esNueva) urlPantalla += '&nueva=1';
            if (prefijo) urlPantalla += '&prefijo=' + encodeURIComponent(prefijo);
            window.location.href = urlPantalla;
            return;
        }
        idOSModalActual = idOS;
        codigoOSModalActual = code;
        document.getElementById('hs_codigo_os_label').innerText = code;
        modHS.style.display = 'block';
        hsLoading.style.display = 'block';
        const splitWrapper = document.getElementById('wrapper-split-rt-fm-13');
        if (splitWrapper) splitWrapper.style.display = 'none';
        const selCont = document.getElementById('hs_selector_hojas_container');
        if (selCont) selCont.style.display = 'none';
        const ctxStripEl = document.getElementById('hs_context_strip');
        if (ctxStripEl) ctxStripEl.style.display = 'none';
        const stepperBarEl = document.getElementById('hs_stepper_bar');
        if (stepperBarEl) stepperBarEl.style.display = 'none';
        if (typeof toggleReferenciaOSRTFM13 === 'function') toggleReferenciaOSRTFM13(false);
        if (typeof cambiarTabRTFM13 === 'function') cambiarTabRTFM13(1);

        // Limpiar especímenes y resetear contador
        document.getElementById('hs-tbody-muestras').innerHTML = '';
        siguienteConsecutivoMuestra = 1;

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

        fetch(url)
            .then(res => {
                if (!res.ok) {
                    throw new Error('Respuesta HTTP ' + res.status + ' (' + res.statusText + ')');
                }
                return res.json();
            })
            .then(data => {
                if (data.status === 'error') {
                    alert(data.message || 'Error al obtener datos.');
                    cerrarModalHojaSolicitud();
                    return;
                }
                
                const hoja = data.hoja;

                // 0. Set id_hoja hidden field
                const elIdHoja = document.getElementById('hs_id_hoja');
                if (elIdHoja) {
                    elIdHoja.value = data.es_nueva ? 0 : (hoja.id || 0);
                }

                // 0.1 Render Selector de Hojas / Entregas
                const selContainer = document.getElementById('hs_selector_hojas_container');
                const tabsContainer = document.getElementById('hs_lista_tabs_hojas');
                const btnNuevaEntrega = document.getElementById('hs_btn_nueva_entrega');
                if (selContainer && tabsContainer) {
                    selContainer.style.display = 'flex';
                    tabsContainer.innerHTML = '';

                    const listaHojas = data.todas_las_hojas || [];
                    const idActual = data.id_hoja_actual || (hoja ? hoja.id : 0);
                    const esNuevaHoja = !!data.es_nueva;

                    if (listaHojas.length > 0) {
                        listaHojas.forEach((itemHoja, idx) => {
                            const isSelected = (!esNuevaHoja && itemHoja.id == idActual);
                            const btnTab = document.createElement('button');
                            btnTab.type = 'button';
                            btnTab.style.cssText = `padding: 5px 12px; font-size: 11.5px; font-weight: 600; border-radius: 6px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; border: 1.5px solid ${isSelected ? '#0284c7' : '#cbd5e1'}; background: ${isSelected ? '#e0f2fe' : 'white'}; color: ${isSelected ? '#0369a1' : '#475569'}; transition: all 0.15s;`;
                            btnTab.innerHTML = `<i class="fa-solid fa-file-lines" style="color:${isSelected ? '#0284c7' : '#94a3b8'};"></i> Hoja #${itemHoja.numero_secuencial || (idx + 1)} <span style="font-size:10px; font-family:monospace; background:${isSelected ? '#bae6fd' : '#f1f5f9'}; padding:1px 5px; border-radius:4px; font-weight:700;">${itemHoja.numero_registro || 'Sin Reg'}</span>`;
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

                // 1. POBLAR PANEL LATERAL DE REFERENCIA VISUAL O/S (CYCSA-RG-FM-39)
                if (typeof actualizarPanelPeriodoSidebarHS === 'function') {
                    actualizarPanelPeriodoSidebarHS(data);
                }
                if (data.os_referencia) {
                    const osRef = data.os_referencia;
                    document.getElementById('ref_os_cliente').innerText = osRef.cliente_nombre || '--';
                    document.getElementById('ref_os_rfc').innerText = osRef.cliente_rfc || '--';
                    document.getElementById('ref_os_atencion').innerText = osRef.atencion_a || '--';
                    document.getElementById('ref_os_proyecto').innerText = osRef.nombre_proyecto || '--';
                    const elDirRef = document.getElementById('ref_os_direccion');
                    if (elDirRef) {
                        elDirRef.innerText = osRef.direccion_proyecto || osRef.cliente_direccion || '--';
                    }
                    document.getElementById('ref_os_cotizacion').innerText = (osRef.cotizacion_codigo || '--') + (osRef.cotizacion_version ? ' (v' + osRef.cotizacion_version + ')' : '');
                    document.getElementById('ref_os_pago').innerText = osRef.forma_pago || 'Pago contra entrega';
                    
                    const badgeEst = document.getElementById('ref_os_badge_estado');
                    if (badgeEst) badgeEst.innerText = osRef.estado || 'Solo Lectura';

                    // Logística de Muestreo en Campo
                    const logBox = document.getElementById('ref_os_logistica_box');
                    if (osRef.programacion_muestreo) {
                        logBox.style.display = 'block';
                        document.getElementById('ref_os_tecnico').innerText = osRef.programacion_muestreo.tecnico_nombre || 'Asignado';
                        document.getElementById('ref_os_vehiculo').innerText = ((osRef.programacion_muestreo.marca || '') + ' ' + (osRef.programacion_muestreo.modelo || '') + ' (' + (osRef.programacion_muestreo.placa || '') + ')').trim() || 'N/A';
                        document.getElementById('ref_os_fechas').innerText = (osRef.programacion_muestreo.fecha_ida ? osRef.programacion_muestreo.fecha_ida.substring(0, 16) : '') + ' a ' + (osRef.programacion_muestreo.fecha_llegada ? osRef.programacion_muestreo.fecha_llegada.substring(0, 16) : '');
                    } else {
                        logBox.style.display = 'none';
                    }

                    // Ensayos Solicitados por el Cliente en la O/S
                    const tbodyEns = document.getElementById('ref_os_tbody_ensayos');
                    tbodyEns.innerHTML = '';
                    const esMensRefHs = !!(parseInt(osRef.es_multimes || 0, 10) === 1
                        || parseInt(osRef.cotizacion_es_mensual || 0, 10) === 1
                        || (data.periodo_actual && parseInt(data.periodo_actual.es_multimes || 0, 10) === 1)
                        || (data.cotizacion_anexo && parseInt(data.cotizacion_anexo.es_mensual || 0, 10) === 1));
                    if (osRef.ensayos && osRef.ensayos.length > 0) {
                        let itemNum = 1;
                        osRef.ensayos.forEach(ens => {
                            if (ens.permitido === 0 || ens.permitido === '0' || ens.permitido === false) {
                                return;
                            }
                            const tr = document.createElement('tr');
                            const codCampo = ens.codigo_hoja_campo || ens.codigo_servicio || '';
                            const cond = ens.condiciones_muestra || 'Estándar / Muestra sin alteración';
                            const proc = ens.procedimiento || 'CYCSA-PE-01';
                            const um = ens.unidad_medida || 'Unidad';
                            const esIlimRefHs = (esMensRefHs || parseInt(ens.es_incluido_anexo_mensual || 0, 10) === 1)
                                && (ens.cantidad_ilimitada === null || ens.cantidad_ilimitada === undefined || ens.cantidad_ilimitada === '' || parseInt(ens.cantidad_ilimitada, 10) === 1);
                            const cantNumRefHs = parseFloat(ens.cantidad || 1);
                            const cantTxtRefHs = Number.isInteger(cantNumRefHs) ? String(cantNumRefHs) : cantNumRefHs.toFixed(2).replace(/\.?0+$/, '');
                            const cantHtml = esIlimRefHs
                                ? '<span title="Cantidad ilimitada (Servicio Mensual)" style="font-size:16px; font-weight:700; color:#1F3864;">&infin;</span>'
                                : cantTxtRefHs;

                            tr.innerHTML = `
                                <td style="padding:7px 4px; border-bottom:1px solid #e2e8f0; text-align:center; font-weight:700; color:#64748b; font-size:11px;">${itemNum}</td>
                                <td style="padding:7px 6px; border-bottom:1px solid #e2e8f0;">
                                    <div style="font-weight:700; color:#0f172a; font-size:11.5px; line-height:1.25;">${ens.nombre_ensayo || ens.descripcion_ensayo || ''}</div>
                                    <div style="display:flex; flex-wrap:wrap; gap:6px; margin-top:3px; font-size:10px; color:#64748b;">
                                        ${codCampo ? `<span style="color:#1F3864; font-weight:700; font-family:monospace;">${codCampo}</span>` : ''}
                                        ${proc ? `<span style="font-family:monospace;">${proc}</span>` : ''}
                                        ${um ? `<span>· ${um}</span>` : ''}
                                    </div>
                                </td>
                                <td style="padding:7px 4px; border-bottom:1px solid #e2e8f0; text-align:center; font-weight:700; font-size:11.5px; color:#0f172a; white-space:nowrap;">
                                    ${cantHtml}
                                </td>
                            `;
                            tbodyEns.appendChild(tr);
                            itemNum++;
                        });
                    } else {
                        tbodyEns.innerHTML = '<tr><td colspan="3" style="text-align:center; color:#64748b; font-size:11px; padding:10px;">Sin ensayos registrados</td></tr>';
                    }
                    if (typeof actualizarFiltroProductosTablaRTFM13 === 'function') {
                        actualizarFiltroProductosTablaRTFM13();
                    }
                }

                // 2. LLENAR FORMULARIO EDITABLE CYCSA-RT-FM-13
                const elIdOs = document.getElementById('hs_id_os');
                if (elIdOs) elIdOs.value = hoja.id_os || '';
                const elCodDoc = document.getElementById('hs_codigo_documento');
                if (elCodDoc) elCodDoc.value = hoja.codigo_documento || 'CYCSA-RT-FM-13';
                const elReg = document.getElementById('hs_numero_registro');
                if (elReg) elReg.value = hoja.numero_registro || '';
                const elFechaLlegada = document.getElementById('hs_fecha_llegada');
                if (elFechaLlegada) elFechaLlegada.value = hoja.fecha_hora_llegada_laboratorio ? hoja.fecha_hora_llegada_laboratorio.replace(' ', 'T') : '';
                const elEmpresa = document.getElementById('hs_nombre_empresa');
                if (elEmpresa) elEmpresa.value = hoja.nombre_empresa_o_cliente || '';
                const elRazon = document.getElementById('hs_razon_social');
                if (elRazon) elRazon.value = hoja.razon_social || '';
                const elDir = document.getElementById('hs_direccion');
                if (elDir) elDir.value = hoja.direccion_proyecto || '';
                const elTel = document.getElementById('hs_telefono');
                if (elTel) elTel.value = hoja.telefono || '';
                const elEmail = document.getElementById('hs_email');
                if (elEmail) elEmail.value = hoja.correo_electronico || '';
                const elEntrega = document.getElementById('hs_persona_entrega');
                if (elEntrega) elEntrega.value = hoja.nombre_persona_entrega_muestra || '';
                const elProcedencia = document.getElementById('hs_procedencia');
                if (elProcedencia) elProcedencia.value = hoja.procedencia_punto_muestreo || '';
                const valToma = hoja.nombre_persona_toma_muestra || '';
                if (typeof window.seleccionarPersonaTomaRTFM13 === 'function') {
                    window.seleccionarPersonaTomaRTFM13(valToma);
                } else {
                    const elPersonaToma = document.getElementById('hs_persona_toma');
                    if (elPersonaToma) elPersonaToma.value = valToma || '';
                }
                const elFechaToma = document.getElementById('hs_fecha_toma');
                if (elFechaToma) elFechaToma.value = hoja.fecha_hora_toma_muestra ? hoja.fecha_hora_toma_muestra.replace(' ', 'T') : '';
                
                // Naturalezas
                const natureList = (hoja.naturaleza_muestra || '').split(',').map(s => s.trim());
                document.querySelectorAll('.hs-nat-checkbox').forEach(cb => {
                    cb.checked = natureList.includes(cb.value);
                });

                // Parámetros Concreto
                const elConc = document.getElementById('hs_req_resistencia_concreto') || document.getElementById('hs_req_concreto');
                if (elConc) elConc.checked = parseInt(hoja.req_resistencia_concreto) === 1;
                const elAdo = document.getElementById('hs_req_resistencia_adoquin') || document.getElementById('hs_req_adoquin');
                if (elAdo) elAdo.checked = parseInt(hoja.req_resistencia_adoquin) === 1;
                const elBlo = document.getElementById('hs_req_resistencia_bloques') || document.getElementById('hs_req_bloques');
                if (elBlo) elBlo.checked = parseInt(hoja.req_resistencia_bloques) === 1;
                const elOtCon = document.getElementById('hs_req_otros_concreto');
                if (elOtCon) elOtCon.value = hoja.req_otros_concreto || '';

                // Parámetros Suelo
                const elGran = document.getElementById('hs_req_granulometria');
                if (elGran) elGran.checked = parseInt(hoja.req_granulometria) === 1;
                const elLim = document.getElementById('hs_req_limites_atterberg') || document.getElementById('hs_req_limites');
                if (elLim) elLim.checked = parseInt(hoja.req_limites_atterberg) === 1;
                const elHum = document.getElementById('hs_req_humedad');
                if (elHum) elHum.checked = parseInt(hoja.req_humedad) === 1;
                const elCorte = document.getElementById('hs_req_resistencia_corte') || document.getElementById('hs_req_corte');
                if (elCorte) elCorte.checked = parseInt(hoja.req_resistencia_corte) === 1;
                const elSucs = document.getElementById('hs_req_clasificacion_sucs_hr') || document.getElementById('hs_req_sucs');
                if (elSucs) elSucs.checked = parseInt(hoja.req_clasificacion_sucs_hr) === 1;
                const elProc = document.getElementById('hs_req_proctor_sm') || document.getElementById('hs_req_proctor');
                if (elProc) elProc.checked = parseInt(hoja.req_proctor_sm) === 1;
                const elInf = document.getElementById('hs_req_infiltracion');
                if (elInf) elInf.checked = parseInt(hoja.req_infiltracion) === 1;
                const elCbr = document.getElementById('hs_req_cbr');
                if (elCbr) elCbr.checked = parseInt(hoja.req_cbr) === 1;
                const elDens = document.getElementById('hs_req_densidad');
                if (elDens) elDens.checked = parseInt(hoja.req_densidad) === 1;
                const elOtSuel = document.getElementById('hs_req_otros_suelo');
                if (elOtSuel) elOtSuel.value = hoja.req_otros_suelo || '';

                // Otros
                const elOtMat = document.getElementById('hs_req_otros_materiales') || document.getElementById('hs_req_otros_mat');
                if (elOtMat) elOtMat.checked = parseInt(hoja.req_otros_materiales) === 1;
                const elDescOt = document.getElementById('hs_descripcion_otros');
                if (elDescOt) elDescOt.value = hoja.descripcion_otros_analisis || '';

                // Footer
                const elAnAd = document.getElementById('hs_analisis_adicionales');
                if (elAnAd) elAnAd.value = hoja.analisis_adicionales || '';
                const elObs = document.getElementById('hs_observaciones');
                if (elObs) elObs.value = hoja.observaciones || '';
                const elRecibe = document.getElementById('hs_nombre_recibe');
                if (elRecibe) elRecibe.value = hoja.nombre_recibe_cycsa || '';
                const elFirmaRecibe = document.getElementById('hs_firma_recibe_cycsa');
                if (elFirmaRecibe) elFirmaRecibe.checked = parseInt(hoja.firma_recibe_cycsa) === 1;
                const elFirmaCli = document.getElementById('hs_firma_cliente');
                if (elFirmaCli) elFirmaCli.checked = parseInt(hoja.firma_cliente) === 1;
                const elFirmaAdNom = document.getElementById('hs_firma_adicional_nombre');
                if (elFirmaAdNom) elFirmaAdNom.value = hoja.firma_adicional_nombre || '';
                const elFirmaAdCargo = document.getElementById('hs_firma_adicional_cargo');
                if (elFirmaAdCargo) elFirmaAdCargo.value = hoja.firma_adicional_cargo || '';
                if (typeof toggleFirmaAdicionalHS === 'function') {
                    toggleFirmaAdicionalHS(parseInt(hoja.incluir_firma_adicional || 0, 10) === 1);
                }
                // Establecer variables globales de cliente y ensayos
                window.clienteIdActualHoja = data.cliente_id || null;
                window.ensayosDisponiblesOS = (data.ensayos_disponibles_os || []).filter(function (ens) {
                    return ens.permitido !== 0 && ens.permitido !== '0' && ens.permitido !== false;
                });
                window.detallesRelacionales = data.detalles_muestras_relacionales || [];
                window.productosPermitidosActuales = data.productos_permitidos_os || data.productos_permitidos || [];
                window.hojasCampoDisponiblesRTFM13 = Array.isArray(data.hojas_campo_disponibles) ? data.hojas_campo_disponibles : [];
                if (typeof window.poblarSelectorLoteHojaCampoRTFM13 === 'function') {
                    window.poblarSelectorLoteHojaCampoRTFM13();
                }

                if (typeof renderizarAcreditacionProductosHS === 'function') {
                    renderizarAcreditacionProductosHS(window.ensayosDisponiblesOS, hoja || {});
                }

                poblarSelectorPlantillaGlobal(window.ensayosDisponiblesOS, window.clienteIdActualHoja);

                // Especímenes / muestras
                let muestras = [];
                try {
                    muestras = JSON.parse(hoja.muestras_json || '[]');
                } catch(e) {
                    muestras = [];
                }

                // Establecer prefijo automático: MC para campo, MS para laboratorio central
                prefijoMuestraActual = data.prefijo_muestra || 'MC';
                siguienteConsecutivoMuestra = parseInt(data.siguiente_consecutivo_muestra || 1, 10) || 1;
                siguienteConsecutivoMuestraInicial = siguienteConsecutivoMuestra;

                const hsBadgeMC = document.getElementById('hs_badge_prefijo_mc');
                const hsBadgeMS = document.getElementById('hs_badge_prefijo_ms');
                if (hsBadgeMC && hsBadgeMS) {
                    if (prefijoMuestraActual === 'MS') {
                        hsBadgeMS.style.display = 'inline-flex';
                        hsBadgeMC.style.display = 'none';
                    } else {
                        hsBadgeMC.style.display = 'inline-flex';
                        hsBadgeMS.style.display = 'none';
                    }
                }

                // Limpiar filas anteriores
                const tbody = document.getElementById('hs-tbody-muestras');
                if (tbody) tbody.innerHTML = '';

                // Si ya existen detalles relacionales guardados en hojas_solicitud_detalles, cargarlos prioritariamente
                if (window.detallesRelacionales && window.detallesRelacionales.length > 0) {
                    window.detallesRelacionales.forEach(det => {
                        const nom = det.codigo_muestra || '';
                        const tipo = nom.startsWith('MS-') ? 'MS' : (nom.startsWith('MC-') ? 'MC' : prefijoMuestraActual);
                        agregarFilaMuestraModal(tipo, nom, det.descripcion_ubicacion || '', det.observacion_edad || '', det.ensayo_id, det.plantilla_id, det.seleccion_manual, det.motivo_cambio, det.bloqueado_recepcion, parseInt(det.id_detalle_cotizacion || hoja.id_detalle_cotizacion || 0, 10) || 0, det);
                    });
                } else if (Array.isArray(muestras) && muestras.length > 0) {
                    muestras.forEach(m => {
                        const nom = m.nombre_muestra || m.identificacion || '';
                        const tipo = nom.startsWith('MS-') ? 'MS' : (nom.startsWith('MC-') ? 'MC' : prefijoMuestraActual);
                        agregarFilaMuestraModal(tipo, nom, m.descripcion || m.ubicacion || '', m.info_importante || m.observaciones || '', m.ensayo_id, m.plantilla_id, 0, '', 0, parseInt(m.id_detalle_cotizacion || hoja.id_detalle_cotizacion || 0, 10) || 0);
                    });
                } else {
                    // No pre-poblar automáticamente especímenes; el usuario los agregará manualmente
                    mostrarEstadoVacioMuestras();
                }
                if (typeof inicializarDistribuidorProductosRTFM13 === 'function') {
                    inicializarDistribuidorProductosRTFM13(true);
                }

                hsLoading.style.display = 'none';
                if (splitWrapper) splitWrapper.style.display = 'grid';
            })
            .catch(err => {
                console.error(err);
                alert('Error al obtener datos del servidor.');
                cerrarModalHojaSolicitud();
            });
    }

    function cargarNuevaHojaEnModal() {
        if (!idOSModalActual) return;
        cerrarModalHojaSolicitud();
        abrirModalDecisionMuestreo(idOSModalActual, codigoOSModalActual, true);
    }

    function cerrarModalHojaSolicitud() {
        modHS.style.display = 'none';
    }

    function enviarFormHojaServicioModulo() {
        const form = document.getElementById('form-hoja-solicitud');
        if (!form) return;
        if (form.checkValidity && !form.checkValidity()) {
            const inv = (typeof enfocarPrimerCampoInvalidoRTFM13 === 'function')
                ? enfocarPrimerCampoInvalidoRTFM13(form)
                : form.querySelector(':invalid');
            if (inv) {
                inv.focus();
            }
            if (form.reportValidity) form.reportValidity();
            return;
        }
        form.submit();
    }

    function mostrarEstadoVacioMuestras() {
        const tbody = document.getElementById('hs-tbody-muestras');
        if (!tbody) return;
        tbody.innerHTML = `
            <tr id="fila-sin-muestras">
                <td colspan="8" style="text-align:center; padding:32px 16px; color:#64748b; background:#f8fafc; border-radius:6px;">
                    <div style="font-size:26px; color:#94a3b8; margin-bottom:6px;"><i class="fa-solid fa-vial-circle-check"></i></div>
                    <div style="font-size:13px; font-weight:700; color:#334155;">No hay muestras registradas en esta hoja</div>
                    <div style="font-size:11.5px; color:#64748b; margin-top:3px;">Use el panel superior <strong>"Distribución de Muestras por Producto"</strong> para generar y repartir en lote, o haga clic en <strong>"+ Agregar Muestra"</strong>.</div>
                </td>
            </tr>
        `;
    }

    function agregarFilaMuestraModal(tipo = null, nombre = '', desc = '', info = '', ensayoId = null, plantillaId = null, seleccionManual = 0, motivoCambio = '', bloqueado = 0, idDetalleCot = 0, hojaCampoInfo = null) {
        const tbody = document.getElementById('hs-tbody-muestras');
        if (!tbody) return;

        // Quitar fila de estado vacío si existe
        const filaVacia = document.getElementById('fila-sin-muestras');
        if (filaVacia) filaVacia.remove();

        const prefijo = tipo || prefijoMuestraActual || 'MC';

        if (nombre === '') {
            const nextNum = recalcularConsecutivoMuestra(prefijo);
            const consecutiveStr = String(nextNum).padStart(4, '0');
            nombre = `${prefijo}-${consecutiveStr}-${anioActual2Digitos}`;
            siguienteConsecutivoMuestra = nextNum + 1;
            if (desc === '') {
                desc = (prefijo === 'MS') ? 'Muestra entregada en laboratorio' : 'Muestra tomada en campo';
            }
            if (info === '') {
                info = (prefijo === 'MS') ? 'Recepción Lab Central' : 'Muestreo en Obra';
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
        let codigoPlantilla = '';
        if (plantillaId && Array.isArray(window.plantillasCache)) {
            const plt = window.plantillasCache.find(p => String(p.id) === String(plantillaId));
            if (plt) {
                codigoPlantilla = plt.codigo || '';
                etiquetaPlantilla = plt.codigo ? `${plt.codigo} · ${plt.nombre}` : plt.nombre;
            }
        }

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

        const esReplica = /-CR$/i.test(String(nombre || '').trim());
        const muestraOrigen = esReplica ? String(nombre || '').trim().replace(/-CR$/i, '') : '';

        const tr = document.createElement('tr');
        tr.dataset.esReplica = esReplica ? '1' : '0';
        tr.dataset.muestraOrigen = muestraOrigen;
        if (esReplica) {
            tr.style.background = '#f0fdfa';
        }
        tr.innerHTML = `
            <td style="padding:6px; text-align:center; vertical-align:middle;">
                <input type="checkbox" class="chk-sel-muestra-rtfm13" ${bloqueado ? 'disabled' : ''} onchange="if(typeof actualizarBarraSeleccionLoteRTFM13==='function') actualizarBarraSeleccionLoteRTFM13();" style="cursor:pointer; width:15px; height:15px;">
            </td>
            <td style="padding:6px 8px; vertical-align:middle;">
                <div style="display:flex; align-items:center; gap:5px;">
                    ${esReplica ? '<span class="badge" style="background:#0f766e; color:#ffffff; font-size:10px; font-weight:800; padding:3px 5px; border-radius:4px;" title="Réplica interna de Control de Calidad (-CR)">CR</span>' : ''}
                    <input type="text" name="m_nombre[]" value="${nombre}" readonly required class="form-control" style="font-size:12px; padding:5px 8px; font-weight:700; font-family:monospace; color:${esReplica ? '#0f766e' : 'var(--cycsa-azul)'}; background:${esReplica ? '#ccfbf1' : '#f8fafc'}; cursor:not-allowed; border-color:${esReplica ? '#5eead4' : '#cbd5e1'};" title="${esReplica ? 'Réplica interna (-CR) de ' + escapeHtml(muestraOrigen) : 'Código consecutivo asignado por el sistema'}">
                </div>
                <input type="hidden" name="m_es_replica[]" value="${esReplica ? 1 : 0}">
                <input type="hidden" name="m_muestra_origen[]" value="${escapeHtml(muestraOrigen)}">
                <input type="hidden" name="m_info[]" value="${escapeHtml(info)}">
                <input type="hidden" name="m_ensayo_id[]" value="${ensayoId || 1}" class="input-ensayo-muestra">
                <input type="hidden" name="m_plantilla_id[]" value="${plantillaId || ''}" class="input-plantilla-muestra">
                <input type="hidden" name="m_seleccion_manual[]" value="${seleccionManual}">
                <input type="hidden" name="m_motivo_cambio[]" value="${escapeHtml(motivoCambio)}">
                <input type="hidden" name="m_bloqueado[]" value="${bloqueado}">
            </td>
            <td style="padding:6px 8px; vertical-align:middle;">
                <input type="text" name="m_desc[]" value="${escapeHtml(desc)}" class="form-control" style="font-size:12.5px; padding:6px 10px;" required placeholder="Descripción de la muestra (ej: Concreto F'c 210 kg/cm² - Columnas Eje C-3 / Sub-base)">
                ${motivoCambio ? `<div class="text-warning small text-truncate mt-1" style="font-size:10px;" title="${escapeHtml(motivoCambio)}"><i class="fa-solid fa-triangle-exclamation me-1"></i>${escapeHtml(motivoCambio)}</div>` : ''}
            </td>
            <td style="padding:6px 8px; vertical-align:middle;">
                <select name="m_detalle_cotizacion[]" class="form-control select-destino-muestra" style="font-size:12px; padding:5px 8px;" ${bloqueado ? 'disabled' : ''} onchange="(function(sel){ const opt = sel.options[sel.selectedIndex]; const prodId = opt ? parseInt(opt.getAttribute('data-prod-id') || '0', 10) : 0; const trCur = sel.closest('tr'); const inpEns = trCur?.querySelector('.input-ensayo-muestra'); if (inpEns && prodId > 0) inpEns.value = String(prodId); if (typeof sincronizarProductoReplicaConOrigenRTFM13 === 'function') sincronizarProductoReplicaConOrigenRTFM13(trCur); if (typeof sincronizarResumenDistribuidorRTFM13 === 'function') sincronizarResumenDistribuidorRTFM13(); })(this)">
                    ${optsProdHtml}
                </select>
            </td>
            <td style="padding:6px 8px; vertical-align:middle;">
                <div class="col-plantilla-badge" style="display:flex; align-items:center; gap:6px;">
                    <span class="badge badge-plt-display" style="background:${plantillaId ? '#e0f2fe' : '#f8fafc'}; color:${plantillaId ? '#0369a1' : '#64748b'}; border:1px solid ${plantillaId ? '#bae6fd' : '#cbd5e1'}; font-size:11px; padding:5px 8px; border-radius:6px; max-width:140px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; display:inline-block;" title="${escapeHtml(etiquetaPlantilla)}">
                        <i class="fa-solid fa-file-waveform me-1"></i>${escapeHtml(codigoPlantilla ? codigoPlantilla : etiquetaPlantilla)}
                    </span>
                </div>
            </td>
            <td style="padding:6px 8px; text-align:center; vertical-align:middle;">
                ${esReplica
                    ? '<span style="display:inline-flex; align-items:center; gap:4px; padding:3px 7px; border-radius:10px; background:#ccfbf1; color:#115e59; font-size:10.5px; font-weight:800;" title="Réplica interna de Control de Calidad (-CR)"><i class="fa-solid fa-vials"></i> RÉPLICA</span>'
                    : `<input type="checkbox" class="chk-replica-rtfm13" ${bloqueado ? 'disabled' : ''} onchange="toggleReplicaFilaRTFM13(this)" title="Marcar para generar réplica interna (-CR) de esta muestra" style="width:17px; height:17px; accent-color:#0f766e; cursor:${bloqueado ? 'not-allowed' : 'pointer'};">`
                }
            </td>
            <td style="padding:6px 8px; text-align:center; vertical-align:middle; white-space:nowrap;">
                ${bloqueado ? 
                    '<span class="badge bg-secondary" style="font-size:10px;">Congelado</span>' 
                    : 
                    `<button type="button" class="btn-accion-hs btn-pdf" style="padding:5px 8px; font-size:11px;" onclick="eliminarFilaMuestraModal(this)" title="${esReplica ? 'Eliminar réplica (-CR)' : 'Eliminar muestra'}"><i class="fa-solid fa-trash"></i></button>`
                }
            </td>
        `;
        tbody.appendChild(tr);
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

    function poblarSelectorPlantillaGlobal(ensayos, clienteId) {
        const hiddenInput = document.getElementById('select_plantilla_global');
        const listaCont = document.getElementById('lista_resultados_plantillas_ajax');
        if (!hiddenInput) return;

        if (listaCont) {
            listaCont.innerHTML = '<div style="padding:15px; text-align:center; color:#64748b; font-size:12px;"><i class="fa-solid fa-spinner fa-spin me-2 text-primary"></i>Cargando plantillas aprobadas...</div>';
        }

        const cid = clienteId || window.clienteIdActualHoja || '';
        const primerEnsayoId = (ensayos && ensayos.length > 0) ? ensayos[0].id : 0;

        fetch(`/Cycsa/publico/plantillas/disponibles?ensayo_id=${primerEnsayoId}&cliente_id=${cid}`)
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
                    if (!hiddenInput.value && res.plantilla_sugerida) {
                        seleccionarPlantillaGlobal(res.plantilla_sugerida.id, res.plantilla_sugerida.codigo, res.plantilla_sugerida.nombre, res.plantilla_sugerida.norma, false);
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
                                ${esCliente ? '<span class="text-warning font-weight-bold"><i class="fa-solid fa-star me-1"></i>Variante Cliente</span>' : ''}
                                ${esServicio && !esCliente ? '<span class="text-primary"><i class="fa-solid fa-check-circle me-1"></i>Recomendada</span>' : ''}
                            </div>
                        </div>
                    </div>
                    <div style="margin-left:8px; flex-shrink:0;">
                        ${isSelected ? '<span class="badge bg-success" style="font-size:11px; padding:3px 8px;"><i class="fa-solid fa-check me-1"></i>Activa</span>' : '<span style="font-size:11px; color:#94a3b8;"><i class="fa-solid fa-arrow-right"></i></span>'}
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
        contenedor.innerHTML = '<div class="text-center py-5"><div class="spinner-border text-primary"></div><div class="text-muted mt-2 small">Cargando formato oficial...</div></div>';
        document.getElementById('modalVerPlantillaReadOnly').style.display = 'block';

        fetch(`/Cycsa/publico/plantillas/preview-modal?id=${pid}`)
            .then(r => r.json())
            .then(data => {
                if (data.status === 'success') {
                    contenedor.innerHTML = data.html;
                } else {
                    contenedor.innerHTML = `<div class="alert alert-danger m-3">${data.message}</div>`;
                }
            })
            .catch(() => {
                contenedor.innerHTML = `<div class="alert alert-danger m-3">Error al cargar la plantilla.</div>`;
            });
    }

    function cerrarVerPlantillaReadOnly() {
        document.getElementById('modalVerPlantillaReadOnly').style.display = 'none';
    }

    // Validación obligatoria en el envío del formulario RT-FM-13
    document.addEventListener('DOMContentLoaded', () => {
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
                        alert('Validación ISO/IEC 17025:\nNo se puede confirmar la recepción física en laboratorio porque la muestra "' + nombreFaltante + '" no tiene una plantilla de ensayo asignada.');
                        return false;
                    }
                }
            });
        }
    });

    function eliminarFilaMuestraModal(btn) {
        btn.closest('tr').remove();
        siguienteConsecutivoMuestra = recalcularConsecutivoMuestra();
    }

    // Modal de Revisión por Supervisor
    const modRev = document.getElementById('modalRevision');

    function abrirModalRevision(id, code) {
        const elRevId = document.getElementById('rev_id_os');
        if (elRevId) elRevId.value = id;
        const elRevCod = document.getElementById('rev_codigo_os');
        if (elRevCod) elRevCod.innerText = code;
        const elRadSi = document.getElementById('radio-muestreo-si');
        if (elRadSi) elRadSi.checked = false;
        const elRadNo = document.getElementById('radio-muestreo-no');
        if (elRadNo) elRadNo.checked = false;
        const elCardSi = document.getElementById('card-muestreo-si');
        if (elCardSi) {
            elCardSi.style.borderColor = '#cbd5e1';
            elCardSi.style.background = 'white';
        }
        const elCardNo = document.getElementById('card-muestreo-no');
        if (elCardNo) {
            elCardNo.style.borderColor = '#cbd5e1';
            elCardNo.style.background = 'white';
        }
        
        const elBtnAprobar = document.getElementById('btn-aprobar-submit');
        if (elBtnAprobar) elBtnAprobar.style.display = 'none';
        const elGroupMotivo = document.getElementById('group-motivo-obs');
        if (elGroupMotivo) elGroupMotivo.style.display = 'none';
        const elRevMotivo = document.getElementById('rev_motivo');
        if (elRevMotivo) elRevMotivo.value = '';
        if (modRev) modRev.style.display = 'block';

        // Pre-seleccionar SÍ o NO requiere muestreo según lo indicado en la Hoja de Servicio
        fetch('/Cycsa/publico/hojas-servicio/datos?id_os=' + id)
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success' && data.hoja) {
                    const pToma = data.hoja.nombre_persona_toma_muestra || '';
                    if (pToma.toLowerCase().includes('cliente')) {
                        setRequiereMuestreo(0);
                    } else if (pToma.trim() !== '') {
                        setRequiereMuestreo(1);
                    }
                }
            })
            .catch(e => console.error(e));
    }

    function cerrarModalRevision() {
        modRev.style.display = 'none';
    }

    function setRequiereMuestreo(val) {
        document.getElementById('group-motivo-obs').style.display = 'none';
        document.getElementById('btn-aprobar-submit').style.display = 'inline-flex';
        
        if (val === 1) {
            document.getElementById('radio-muestreo-si').checked = true;
            document.getElementById('card-muestreo-si').style.borderColor = 'var(--cycsa-azul)';
            document.getElementById('card-muestreo-si').style.background = '#eff6ff';
            document.getElementById('card-muestreo-no').style.borderColor = '#cbd5e1';
            document.getElementById('card-muestreo-no').style.background = 'white';
            
            // Si requiere, irá a Programación de Muestreo (Estado 3A)
            document.getElementById('rev_nuevo_estado').value = 'Estado 3A: Programacion Muestreo';
        } else {
            document.getElementById('radio-muestreo-no').checked = true;
            document.getElementById('card-muestreo-no').style.borderColor = 'var(--cycsa-azul)';
            document.getElementById('card-muestreo-no').style.background = '#eff6ff';
            document.getElementById('card-muestreo-si').style.borderColor = '#cbd5e1';
            document.getElementById('card-muestreo-si').style.background = 'white';
            
            // Si no requiere, irá a Ingreso Directo (Estado 3)
            document.getElementById('rev_nuevo_estado').value = 'Estado 3: Ingreso Directo';
        }
    }

    function ejecutarObservacionOS() {
        const groupObs = document.getElementById('group-motivo-obs');
        if (groupObs.style.display === 'none') {
            groupObs.style.display = 'block';
            document.getElementById('rev_motivo').focus();
            document.getElementById('btn-aprobar-submit').style.display = 'none';
            
            document.getElementById('card-muestreo-si').style.borderColor = '#cbd5e1';
            document.getElementById('card-muestreo-si').style.background = 'white';
            document.getElementById('card-muestreo-no').style.borderColor = '#cbd5e1';
            document.getElementById('card-muestreo-no').style.background = 'white';
        } else {
            const motivo = document.getElementById('rev_motivo').value.trim();
            if (motivo === '') {
                alert('Por favor, indique la razón de la observación.');
                document.getElementById('rev_motivo').focus();
                return;
            }
            document.getElementById('rev_nuevo_estado').value = 'Estado 2: Observada';
            document.getElementById('form-revision-os').submit();
        }
    }

    function ejecutarAprobacionOS() {
        document.getElementById('form-revision-os').submit();
    }

    function toggleFirmaAdicionalHS(forzarEstado) {
        const hiddenEl = document.getElementById('hs_incluir_firma_adicional');
        const panelEl = document.getElementById('panel_firma_adicional_hs');
        const btnEl = document.getElementById('btn_toggle_firma_adicional_hs');
        if (!hiddenEl || !panelEl || !btnEl) return;
        const actual = hiddenEl.value === '1';
        const activar = (typeof forzarEstado === 'boolean') ? forzarEstado : !actual;
        hiddenEl.value = activar ? '1' : '0';
        panelEl.style.display = activar ? 'grid' : 'none';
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

    function escHtmlAcredHS(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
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
                        <strong style="font-size:12px; color:#0f172a; display:block; line-height:1.25;">${escHtmlAcredHS(item.nombre)}</strong>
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

    <?php if (!empty($id_os_auto)): ?>
    document.addEventListener("DOMContentLoaded", function() {
        if (typeof abrirModalHojaSolicitud === 'function') {
            abrirModalHojaSolicitud(<?= (int)$id_os_auto ?>, 'O/S #<?= (int)$id_os_auto ?>');
        }
    });
    <?php endif; ?>
</script>

<?php require __DIR__ . '/partials/modal_ampliar_periodo_productos.php'; ?>
