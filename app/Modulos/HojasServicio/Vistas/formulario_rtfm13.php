<?php
/**
 * Pantalla Completa Dedicada — Hoja de Solicitud de Servicio (CYCSA-RT-FM-13)
 * Carga todos los datos directamente desde el servidor (sin modal ni petición AJAX inicial).
 */
$csrfToken = (string)($csrfToken ?? ($_SESSION['csrf_token'] ?? ''));
$volverUrl = (string)($volverUrl ?? '/Cycsa/publico/ordenes-servicio');
$datosInicialesJson = json_encode(
    $datosInicialesRtFm13 ?? [],
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);
?>
<link rel="stylesheet" href="/Cycsa/publico/css/cycsa-sobrio.css">
<link rel="stylesheet" href="/Cycsa/publico/css/ordenes-servicio-sobrio.css">
<link rel="stylesheet" href="/Cycsa/publico/css/rtfm13_fullscreen.css">

<div class="cy-os-wrap" style="padding-top: 8px; padding-bottom: 24px;">
    <?php if (!empty($exito)): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert" style="border-radius:10px; font-size:13.5px;">
            <?= $exito ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
        </div>
    <?php endif; ?>
    <?php if (!empty($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert" style="border-radius:10px; font-size:13.5px;">
            <?= htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8') ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
        </div>
    <?php endif; ?>

<div id="modalHojaSolicitud" class="modal-premium rtfm13-page-mode">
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
                <a href="<?= htmlspecialchars($volverUrl, ENT_QUOTES, 'UTF-8') ?>" class="rtfm13-btn-ref-toggle" style="text-decoration:none;" title="Volver a Órdenes de Servicio"><i class="fa-solid fa-arrow-left"></i> Volver a O/S</a>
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

        <div id="wrapper-split-rt-fm-13" class="rtfm13-split-layout ref-collapsed" style="display:grid;">
            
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
                                    Marque cuáles ensayos salen con el <strong>sello de acreditación PJLA #134013</strong> y cuáles salen <strong>sin sello PJLA</strong> (ambos mantienen el mismo formato oficial unificado CYCSA).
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
                            <?php $claseSelectPersonaToma = 'rtfm13-input'; $estiloSelectPersonaToma = ''; include __DIR__ . '/partials/persona_toma_selector_rtfm13.php'; ?>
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

                    <?php include __DIR__ . '/partials/distribuidor_muestras_productos_rtfm13.php'; ?>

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
                    <i class="fa-solid fa-arrow-left"></i> Volver a O/S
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

<?php require __DIR__ . '/partials/modal_ampliar_periodo_productos.php'; ?>

<script>
    window.DATOS_INICIALES_RTFM13 = <?= $datosInicialesJson ?>;
    const modHS = document.getElementById('modalHojaSolicitud');
    const hsLoading = document.getElementById('loading-hoja-solicitud');
    const hsSplit = document.getElementById('wrapper-split-rt-fm-13');

    let idOSModalActual = 0;
    let codigoOSModalActual = '';

    function abrirModalHojaSolicitud(idOS, code, idHoja = 0, esNueva = false, prefijo = '', idDetalle = 0) {
        let url = '/Cycsa/publico/hojas-servicio/formulario?id_os=' + encodeURIComponent(idOS);
        if (idHoja > 0) url += '&id_hoja=' + encodeURIComponent(idHoja);
        if (esNueva) url += '&nueva=1';
        if (prefijo) url += '&prefijo=' + encodeURIComponent(prefijo);
        if (idDetalle > 0) url += '&id_detalle_cotizacion=' + encodeURIComponent(idDetalle);
        window.location.href = url;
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
                    const esIlimRef13 = (esMensRefOs || parseInt(ens.es_incluido_anexo_mensual || 0, 10) === 1)
                        && (ens.cantidad_ilimitada === null || ens.cantidad_ilimitada === undefined || ens.cantidad_ilimitada === '' || parseInt(ens.cantidad_ilimitada, 10) === 1);
                    const cantNumRef13 = parseFloat(ens.cantidad || 1);
                    const cantTxtRef13 = Number.isInteger(cantNumRef13) ? String(cantNumRef13) : cantNumRef13.toFixed(2).replace(/\.?0+$/, '');
                    const cantHtml = esIlimRef13
                        ? '<span title="Cantidad ilimitada (Servicio Mensual)" style="font-size:16px; font-weight:700; color:#1F3864;">&infin;</span>'
                        : cantTxtRef13;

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
                            ${checked ? 'Acreditado · Con sello PJLA' : 'No acreditado · Sin sello PJLA'}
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
                    pill.textContent = on ? 'Acreditado · Con sello PJLA' : 'No acreditado · Sin sello PJLA';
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
        window.location.href = <?= json_encode($volverUrl, JSON_UNESCAPED_SLASHES) ?>;
    }

    // Hidratación síncrona inmediata desde los datos renderizados por el servidor (SIN AJAX)
    document.addEventListener('DOMContentLoaded', function() {
        const dataInit = window.DATOS_INICIALES_RTFM13 || null;
        if (!dataInit || dataInit.status !== 'success') return;
        idOSModalActual = parseInt((dataInit.os && dataInit.os.id) || <?= (int)($idOS ?? 0) ?>, 10) || 0;
        codigoOSModalActual = (dataInit.os && dataInit.os.codigo_os) || <?= json_encode((string)($codigoOS ?? ''), JSON_UNESCAPED_UNICODE) ?>;
        const lblCod = document.getElementById('hs_codigo_os_label');
        if (lblCod) lblCod.innerText = codigoOSModalActual;
        const footCod = document.getElementById('hs_footer_os_code');
        if (footCod) footCod.innerText = codigoOSModalActual;
        if (typeof toggleReferenciaOSRTFM13 === 'function') toggleReferenciaOSRTFM13(false);
        if (typeof cambiarTabRTFM13 === 'function') cambiarTabRTFM13(1);
        llenarModalHojaSolicitud(dataInit);
        rehabilitarBotonesEnvioHoja();
    });

    window.addEventListener('pageshow', function() {
        if (typeof rehabilitarBotonesEnvioHoja === 'function') {
            rehabilitarBotonesEnvioHoja();
        }
    });
</script>
