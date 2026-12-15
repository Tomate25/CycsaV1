<link rel="stylesheet" href="/Cycsa/publico/css/cycsa-sobrio.css">
<link rel="stylesheet" href="/Cycsa/publico/css/cotizaciones-sobrio.css?v=20261127">
<style>
    .seccion-form { background: white; padding: 25px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.03); margin-bottom: 20px; border-top: 4px solid var(--cycsa-azul); }
    .seccion-titulo { margin: 0 0 20px 0; color: #333; font-size: 18px; display: flex; align-items: center; gap: 10px; border-bottom: 1px solid #eee; padding-bottom: 10px; }
    .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
    .grid-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 20px; }
    
    .form-group { margin-bottom: 15px; }
    .form-label { display: block; margin-bottom: 8px; color: #495057; font-weight: 600; font-size: 13px; text-transform: uppercase; letter-spacing: 0.5px; }
    .form-control { width: 100%; padding: 10px 15px; border: 1px solid #ced4da; border-radius: 4px; font-family: 'Inter', sans-serif; font-size: 14px; transition: border-color 0.2s; }
    .form-control:focus { outline: none; border-color: var(--cycsa-azul); box-shadow: 0 0 0 3px rgba(16, 52, 135, 0.1); }
    textarea.spec-desc-adicional { resize: vertical; min-height: 64px; font-size: 12px; white-space: pre-wrap; overflow-wrap: anywhere; word-wrap: break-word; margin-top: 4px; }
    
    .tabla-detalles { width: 100%; border-collapse: collapse; margin-bottom: 15px; }
    .tabla-detalles th { background: #f8f9fa; padding: 10px; text-align: left; font-size: 12px; color: #6c757d; text-transform: uppercase; border-bottom: 2px solid #dee2e6; }
    .tabla-detalles td { padding: 10px; border-bottom: 1px solid #e9ecef; vertical-align: top; }
    
    .btn-remover { color: #dc3545; background: none; border: none; cursor: pointer; font-size: 16px; padding: 5px; transition: color 0.2s; }
    .btn-remover:hover { color: #a71d2a; }
    
    .caja-totales { background: white; padding: 22px; border-radius: 12px; border: 1px solid #e2e8f0; width: 320px; margin-left: auto; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05), 0 2px 4px -1px rgba(0,0,0,0.025); }
    .fila-total { display: flex; justify-content: space-between; margin-bottom: 12px; font-size: 14.5px; color: #334155; }
    .fila-total.gran-total { font-size: 19px; font-weight: 700; color: var(--cycsa-azul); border-top: 2px solid #e2e8f0; padding-top: 14px; margin-top: 14px; margin-bottom: 0; }

    /* Switch Toggle Slider */
    .switch-toggle {
        position: relative;
        display: inline-block;
        width: 44px;
        height: 22px;
    }
    .switch-toggle input {
        opacity: 0;
        width: 0;
        height: 0;
    }
    .slider-toggle {
        position: absolute;
        cursor: pointer;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background-color: #cbd5e1;
        transition: .3s;
        border-radius: 22px;
    }
    .slider-toggle:before {
        position: absolute;
        content: "";
        height: 16px;
        width: 16px;
        left: 3px;
        bottom: 3px;
        background-color: white;
        transition: .3s;
        border-radius: 50%;
    }
    .switch-toggle input:checked + .slider-toggle {
        background-color: var(--cycsa-azul);
    }
    .switch-toggle input:checked + .slider-toggle:before {
        transform: translateX(22px);
    }

    /* Moneda Toggle buttons */
    .moneda-toggle-group {
        display: flex;
        background: #f1f5f9;
        padding: 3px;
        border-radius: 6px;
        border: 1px solid #e2e8f0;
    }
    .btn-toggle-moneda {
        border: none;
        background: none;
        padding: 5px 12px;
        font-size: 12.5px;
        font-weight: 600;
        color: #64748b;
        border-radius: 4px;
        cursor: pointer;
        transition: all 0.2s;
    }
    .btn-toggle-moneda.active {
        background: white;
        color: var(--cycsa-azul);
        box-shadow: 0 1px 3px rgba(0,0,0,0.08);
    }


    /* Modal Estilos Premium */
    .modal-premium-bg { display: none; position: fixed; z-index: 2000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); backdrop-filter: blur(4px); justify-content: center; align-items: center; }
    .modal-premium-content { background-color: white; padding: 25px; border-radius: 10px; width: 90%; max-width: 850px; max-height: 85vh; overflow: hidden; display: flex; flex-direction: column; box-shadow: 0 10px 25px rgba(0,0,0,0.15); animation: modalSlideIn 0.25s ease; }
    @keyframes modalSlideIn { from { transform: translateY(-20px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
    .modal-header { display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #edf2f7; padding-bottom: 15px; margin-bottom: 15px; }
    .modal-title { font-size: 18px; font-weight: 700; color: #2d3748; margin: 0; }
    .modal-close { background: none; border: none; font-size: 24px; color: #a0aec0; cursor: pointer; transition: color 0.2s; line-height: 1; }
    .modal-close:hover { color: #4a5568; }
    .modal-search-wrapper { display: flex; gap: 15px; margin-bottom: 15px; }
    .modal-tabla-container { flex: 1; overflow-y: auto; border: 1px solid #e2e8f0; border-radius: 6px; margin-bottom: 20px; }
    .modal-tabla { width: 100%; border-collapse: collapse; font-size: 13px; text-align: left; }
    .modal-tabla th { position: sticky; top: 0; background: #f8fafc; padding: 12px 15px; text-align: left; color: #718096; border-bottom: 2px solid #e2e8f0; z-index: 10; font-weight: 700; text-transform: uppercase; }
    .modal-tabla td { padding: 12px 15px; border-bottom: 1px solid #edf2f7; color: #4a5568; vertical-align: middle; }
    .modal-tabla tr:hover { background-color: #f7fafc; }
    .modal-footer { display: flex; justify-content: flex-end; gap: 15px; border-top: 1px solid #edf2f7; padding-top: 15px; }
    .modal-tabla tr.selected-row { background-color: #e6f6ff !important; }
    
    /* Estilos AJAX Cliente */
    .cliente-ajax-wrapper { position: relative; }
    .cliente-item-card { padding: 10px 15px; display: flex; align-items: center; gap: 12px; cursor: pointer; transition: all 0.2s ease; border-bottom: 1px solid #f1f5f9; }
    .cliente-item-card:last-child { border-bottom: none; }
    .cliente-item-card:hover { background-color: #f8fafc; }
    .cliente-avatar-mini { width: 32px; height: 32px; border-radius: 50%; background: #e0f2fe; color: #0369a1; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 12px; flex-shrink: 0; transition: all 0.2s; }
    .cliente-item-card:hover .cliente-avatar-mini { background: var(--cycsa-azul); color: white; }
    .cliente-info-mini { display: flex; flex-direction: column; min-width: 0; }
    .cliente-nombre-mini { font-weight: 600; color: #1e293b; font-size: 13.5px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .cliente-ruc-mini { font-size: 11px; color: #64748b; margin-top: 1px; }
    .cliente-no-results { padding: 12px 15px; color: #94a3b8; font-size: 13.5px; text-align: center; }
    #cliente-clear:hover { color: #dc3545 !important; }
    #btn-cambiar-cliente:hover { background: #f1f5f9 !important; border-color: #cbd5e1 !important; color: #0f172a !important; }
</style>

<div class="container-fluid px-0 py-0 cy-cot-wrap">
    <a href="/Cycsa/publico/cotizaciones/detalle?id=<?= codificarId($cotizacion['id']) ?>" class="cy-back-link"><i class="fa-solid fa-arrow-left"></i> Volver al Detalle</a>

    <div class="cy-cot-header">
        <div class="cy-cot-header-left">
            <h1 class="cy-page-title">Editar Cotización <?= htmlspecialchars($cotizacion['codigo'], ENT_QUOTES, 'UTF-8') ?></h1>
            <div class="cy-meta">Actualiza cliente, condiciones comerciales, ensayos y notas de la propuesta.</div>
        </div>
        <div class="cy-cot-header-actions">
            <?php
                $estEdit = (string)($cotizacion['estado'] ?? 'Borrador');
                $pillEditClase = match ($estEdit) {
                    'Aprobada por Cliente', 'Aprobada Internamente' => 'cy-pill-ok',
                    'En Revision', 'Enviada al Cliente' => 'cy-pill-warn',
                    'Observada', 'Rechazada por Cliente' => 'cy-pill-danger',
                    default => 'cy-pill-pend',
                };
            ?>
            <span class="cy-pill <?= $pillEditClase ?>"><?= htmlspecialchars($estEdit, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
    </div>

<?php if (isset($_SESSION['error'])): ?>
    <div class="cy-note mb-3 d-flex align-items-center gap-2" role="alert">
        <span class="cy-pill cy-pill-danger">Aviso</span>
        <span style="color: var(--cy-text);"><?= htmlspecialchars($_SESSION['error'], ENT_QUOTES, 'UTF-8') ?></span>
    </div>
    <?php unset($_SESSION['error']); ?>
<?php endif; ?>

<?php if ($cotizacion['estado'] === 'Observada' && !empty($cotizacion['motivo_observacion'])): ?>
    <div class="cy-cot-workflow-box is-warn mb-3 mt-0">
        <div class="d-flex align-items-center gap-2 mb-1">
            <span class="cy-pill cy-pill-warn">Devuelta por Gerencia</span>
        </div>
        <div style="font-size: 14px; color: var(--cy-text);"><?= htmlspecialchars($cotizacion['motivo_observacion'], ENT_QUOTES, 'UTF-8') ?></div>
    </div>
<?php elseif ($cotizacion['estado'] === 'Rechazada por Cliente' && !empty($cotizacion['motivo_rechazo_cliente'])): ?>
    <div class="cy-cot-workflow-box is-danger mb-3 mt-0">
        <div class="d-flex align-items-center gap-2 mb-1">
            <span class="cy-pill cy-pill-danger">Devuelta por el Cliente</span>
        </div>
        <div style="font-size: 14px; color: var(--cy-text);"><?= htmlspecialchars($cotizacion['motivo_rechazo_cliente'], ENT_QUOTES, 'UTF-8') ?></div>
    </div>
<?php endif; ?>

<form action="/Cycsa/publico/cotizaciones/editar?id=<?= codificarId($cotizacion['id']) ?>" method="POST" id="form-cotizacion" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="id" value="<?= codificarId($cotizacion['id']) ?>">

    <div class="seccion-form">
        <h3 class="seccion-titulo"><i class="fa-solid fa-address-card"></i> Datos Generales</h3>
        
        <div class="grid-2">
            <div class="form-group">
                <label class="form-label">Cliente *</label>
                <div class="cliente-ajax-wrapper">
                    <!-- Contenedor del Buscador -->
                    <div id="cliente-search-container" style="position: relative; cursor: pointer;" onclick="abrirModalClientes()">
                        <i class="fa-solid fa-magnifying-glass" style="position: absolute; left: 15px; top: 50%; transform: translateY(-50%); color: #94a3b8;"></i>
                        <input type="text" id="cliente-search-placeholder" class="form-control" placeholder="Haga clic aquí para buscar cliente..." readonly style="cursor: pointer; padding-left: 40px; background: white;" required>
                    </div>
                    
                    <!-- Tarjeta de Cliente Seleccionado (Layout Premium) -->
                    <div id="cliente-seleccionado-card" style="display: none; align-items: center; justify-content: space-between; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 6px; padding: 12px 18px; margin-top: 5px; box-shadow: 0 4px 12px rgba(0,0,0,0.03); border-left: 4px solid var(--cycsa-azul);">
                        <div style="display: flex; align-items: center; gap: 15px; min-width: 0;">
                            <div id="cliente-card-avatar" style="width: 38px; height: 38px; border-radius: 50%; background: var(--cycsa-azul); color: white; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 14px; flex-shrink: 0;">CL</div>
                            <div style="min-width: 0;">
                                <div id="cliente-card-nombre" style="font-weight: 700; color: #1e293b; font-size: 14.5px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">Nombre Cliente</div>
                                <div id="cliente-card-ruc" style="font-size: 11.5px; color: #64748b; margin-top: 2px;"><i class="fa-solid fa-id-card"></i> RUC: 123456</div>
                            </div>
                        </div>
                        <button type="button" id="btn-cambiar-cliente" style="background: white; border: 1px solid #cbd5e1; color: #475569; padding: 6px 12px; border-radius: 6px; cursor: pointer; font-size: 12px; font-weight: 600; transition: all 0.2s; display: flex; align-items: center; gap: 6px; flex-shrink: 0;">
                            <i class="fa-solid fa-arrows-rotate"></i> Cambiar
                        </button>
                    </div>

                    <input type="hidden" name="id_cliente" id="id_cliente" value="<?= $cotizacion['id_cliente'] ?>" required>
                </div>
            </div>
            
            <div class="form-group">
                <label class="form-label">Atención a (Contacto) *</label>
                <input type="text" name="atencion_a" class="form-control" value="<?= htmlspecialchars($cotizacion['atencion_a'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required>
            </div>
        </div>

        <div class="form-group">
            <label class="form-label">Dirección del Cliente</label>
            <input type="text" name="direccion_cliente" id="input_direccion_cliente" class="form-control" value="<?= htmlspecialchars($cotizacion['direccion_cliente'] ?? ($cotizacion['cliente_direccion'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="Dirección física o fiscal del cliente" autocomplete="off">
        </div>

        <div class="grid-2">
            <div class="form-group">
                <label class="form-label">Nombre del Proyecto *</label>
                <input type="text" name="nombre_proyecto" class="form-control" value="<?= htmlspecialchars($cotizacion['nombre_proyecto'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required>
            </div>
            
            <div class="form-group">
                <label class="form-label">Ubicación del Proyecto *</label>
                <input type="text" name="direccion_proyecto" class="form-control" value="<?= htmlspecialchars($cotizacion['direccion_proyecto'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required>
            </div>
        </div>
    </div>

    <div class="seccion-form">
        <h3 class="seccion-titulo"><i class="fa-solid fa-handshake"></i> Condiciones Comerciales</h3>
        
        <div class="grid-3">
            <div class="form-group">
                <label class="form-label">Condición de Pago *</label>
                <div style="position: relative; display: flex; align-items: center;">
                    <input type="text" name="condicion_pago" id="input_condicion_pago" class="form-control" value="<?= htmlspecialchars($cotizacion['condicion_pago'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required placeholder="Seleccionar condición de pago..." autocomplete="off" readonly onclick="abrirModalCondiciones('pago')" style="cursor: pointer; padding-right: 42px; background-color: #ffffff; font-weight: 500;">
                    <button type="button" onclick="abrirModalCondiciones('pago')" style="position: absolute; right: 5px; background: #ebf8ff; border: 1px solid #cbd5e1; color: var(--cycsa-azul); width: 32px; height: 32px; border-radius: 6px; cursor: pointer; display: flex; align-items: center; justify-content: center; font-size: 14px;" title="Seleccionar condición de pago">
                        <i class="fa-solid fa-list-check"></i>
                    </button>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Tiempo de Entrega *</label>
                <div style="position: relative; display: flex; align-items: center;">
                    <input type="text" name="tiempo_entrega" id="input_tiempo_entrega" class="form-control" value="<?= htmlspecialchars($cotizacion['tiempo_entrega'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required placeholder="Ej: 5 a 7 días hábiles" autocomplete="off" readonly onclick="abrirModalCondiciones('entrega')" style="cursor: pointer; padding-right: 42px; background-color: #ffffff; font-weight: 500;">
                    <button type="button" onclick="abrirModalCondiciones('entrega')" style="position: absolute; right: 5px; background: #ebf8ff; border: 1px solid #cbd5e1; color: var(--cycsa-azul); width: 32px; height: 32px; border-radius: 6px; cursor: pointer; display: flex; align-items: center; justify-content: center; font-size: 14px;" title="Seleccionar tiempo de entrega">
                        <i class="fa-solid fa-clock"></i>
                    </button>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Vigencia de la Oferta *</label>
                <div style="position: relative; display: flex; align-items: center;">
                    <input type="text" name="vigencia_oferta" id="input_vigencia_oferta" class="form-control" value="<?= htmlspecialchars($cotizacion['vigencia_oferta'] ?? '15 días calendario', ENT_QUOTES, 'UTF-8') ?>" required placeholder="Ej: 15 días calendario" autocomplete="off" readonly onclick="abrirModalCondiciones('vigencia')" style="cursor: pointer; padding-right: 42px; background-color: #ffffff; font-weight: 500;">
                    <button type="button" onclick="abrirModalCondiciones('vigencia')" style="position: absolute; right: 5px; background: #ebf8ff; border: 1px solid #cbd5e1; color: var(--cycsa-azul); width: 32px; height: 32px; border-radius: 6px; cursor: pointer; display: flex; align-items: center; justify-content: center; font-size: 14px;" title="Seleccionar vigencia de la oferta">
                        <i class="fa-solid fa-calendar-check"></i>
                    </button>
                </div>
            </div>
        </div>

        <?php
        $cotEsMensualEdit = !empty($cotizacion['es_mensual']) && (int)$cotizacion['es_mensual'] === 1;
        $cotDuracionEdit = !empty($cotizacion['duracion_meses']) ? (int)$cotizacion['duracion_meses'] : 3;
        $cotFechaIniEdit = !empty($cotizacion['fecha_inicio_periodo']) ? (string)$cotizacion['fecha_inicio_periodo'] : date('Y-m-d');
        $cotFechaFinEdit = !empty($cotizacion['fecha_fin_periodo']) ? (string)$cotizacion['fecha_fin_periodo'] : date('Y-m-d', strtotime("+{$cotDuracionEdit} months", strtotime($cotFechaIniEdit)));
        $cotPeriodicidadEdit = !empty($cotizacion['periodicidad']) ? (string)$cotizacion['periodicidad'] : 'Mensual';
        ?>
        <!-- MODALIDAD Y PERÍODO DE HABILITACIÓN (Puntual vs Mensual) -->
        <div style="margin-top: 14px; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 8px; padding: 14px 16px;">
            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
                <div>
                    <div style="font-size: 13px; font-weight: 700; color: #1F3864;">
                        <i class="fa-solid fa-calendar-days"></i> Modalidad del Servicio y Período de Habilitación
                    </div>
                    <div style="font-size: 11.5px; color: #64748b; margin-top: 2px;">
                        Define si la cotización será puntual o mensual/por período. Esta configuración se heredará automáticamente a la Orden de Servicio.
                    </div>
                </div>
                <div style="display: inline-flex; gap: 10px; flex-wrap: wrap;">
                    <label style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border: 1px solid #cbd5e1; border-radius: 6px; background: #ffffff; font-size: 12.5px; font-weight: 600; color: #334155; cursor: pointer;">
                        <input type="radio" name="es_mensual" value="0" <?= !$cotEsMensualEdit ? 'checked' : '' ?> onchange="togglePeriodoCotizacion(false)">
                        Puntual
                    </label>
                    <label style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border: 1px solid #cbd5e1; border-radius: 6px; background: #ffffff; font-size: 12.5px; font-weight: 600; color: #1F3864; cursor: pointer;">
                        <input type="radio" name="es_mensual" value="1" <?= $cotEsMensualEdit ? 'checked' : '' ?> onchange="togglePeriodoCotizacion(true)">
                        Mensual / Por Período
                    </label>
                </div>
            </div>

            <div id="cot_periodo_campos" style="display: <?= $cotEsMensualEdit ? 'grid' : 'none' ?>; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 14px; margin-top: 14px; padding-top: 12px; border-top: 1px dashed #cbd5e1;">
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label">Duración Habilitada (Meses)</label>
                    <input type="number" name="duracion_meses" id="cot_duracion_meses" class="form-control" min="1" max="120" value="<?= $cotDuracionEdit ?>" oninput="recalcularFechaFinCotizacion(true)" onchange="recalcularFechaFinCotizacion(true)">
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label">Periodicidad</label>
                    <select name="periodicidad" id="cot_periodicidad" class="form-control">
                        <?php foreach (['Mensual', 'Quincenal', 'Bimestral', 'Trimestral', 'Semestral'] as $optPer): ?>
                            <option value="<?= $optPer ?>" <?= $cotPeriodicidadEdit === $optPer ? 'selected' : '' ?>><?= $optPer ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label">Fecha Inicio Período</label>
                    <input type="date" name="fecha_inicio_periodo" id="cot_fecha_inicio_periodo" class="form-control" value="<?= htmlspecialchars($cotFechaIniEdit, ENT_QUOTES, 'UTF-8') ?>" onchange="recalcularFechaFinCotizacion(true)">
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label">Fecha Fin Período</label>
                    <input type="date" name="fecha_fin_periodo" id="cot_fecha_fin_periodo" class="form-control" value="<?= htmlspecialchars($cotFechaFinEdit, ENT_QUOTES, 'UTF-8') ?>" onchange="actualizarTextosServicioMensual(true)">
                </div>
            </div>
        </div>

        <?php
        $cotEsMensualForm = $cotEsMensualEdit;
        $anexoMensualData = \Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::decodificar($cotizacion['anexo_tecnico'] ?? null, $cotEsMensualEdit);
        $anexoMensualIncluido = $cotEsMensualEdit
            ? (!isset($cotizacion['incluir_anexo_tecnico']) || (int)$cotizacion['incluir_anexo_tecnico'] === 1 || empty(trim((string)($cotizacion['anexo_tecnico'] ?? ''))))
            : (!empty($cotizacion['incluir_anexo_tecnico']) && (int)$cotizacion['incluir_anexo_tecnico'] === 1);
        include __DIR__ . '/partials/anexo_servicio_mensual_form.php';
        ?>
    </div>

    <div class="seccion-form">
        <h3 class="seccion-titulo"><i class="fa-solid fa-flask"></i> Detalle de Ensayos / Servicios</h3>
        
        <div style="overflow-x: auto; width: 100%; margin-bottom: 15px;">
            <table class="tabla-detalles" id="tabla-ensayos" style="min-width: 1050px;">
                <thead>
                    <tr>
                        <th style="width: 45px; text-align: center;">Línea</th>
                        <th style="width: 25%;">Descripción (Nombre comercial)</th>
                        <th style="width: 23%;">Condiciones de muestra</th>
                        <th style="width: 14%;">Procedimiento</th>
                        <th style="width: 9%;">Unidad de medida</th>
                        <th style="width: 7%; text-align: center;">Cantidad</th>
                        <th style="width: 9%; text-align: right;" id="th-precio-header">Costo (C$)</th>
                        <th style="width: 10%; text-align: right;" id="th-subtotal-header">Monto (C$)</th>
                        <th style="width: 40px; text-align: center;"><i class="fa-solid fa-trash"></i></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($detalles as $idx => $det): ?>
                    <?php 
                    $isCatalogo = !empty($det['id_producto']);
                    ?>
                    <tr>
                        <td style="text-align: center; vertical-align: middle; font-weight: 700; color: #0f172a;">
                            <span class="linea-num"><?= $idx + 1 ?></span>
                        </td>
                        <td>
                            <input type="hidden" name="ensayo_codigo[]" class="form-control spec-codigo" placeholder="Ej: CYC-01" value="<?= htmlspecialchars($det['codigo_servicio'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="ensayo_norma[]" class="form-control spec-norma" placeholder="Ej: ASTM C39" value="<?= htmlspecialchars($det['norma_astm'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="ensayo_formato[]" class="form-control spec-formato" placeholder="Ej: FR-CONC-01" value="<?= htmlspecialchars($det['formato_reporte'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="ensayo_obs[]" class="form-control spec-obs" placeholder="Tiempo entrega..." value="<?= htmlspecialchars($det['observaciones'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="ensayo_id_producto[]" value="<?= htmlspecialchars($det['id_producto'] ?? '', ENT_QUOTES, 'UTF-8') ?>" class="prod-id-input">
                            <input type="text" name="ensayo_desc[]" class="form-control spec-desc" value="<?= htmlspecialchars($det['descripcion_ensayo'], ENT_QUOTES, 'UTF-8') ?>" required placeholder="Nombre comercial / Ensayo..." autocomplete="off" list="productos-datalist" onchange="completarPrecio(this)" <?= $isCatalogo ? 'readonly style="background-color: #f1f5f9; color: #1e293b; font-weight: 600; cursor: not-allowed; border-color: #cbd5e1;"' : '' ?>>
                            <div style="margin-top: 3px; font-size: 10px;">
                                <span class="badge-tipo-row" style="font-weight: bold; padding: 1px 4px; border-radius: 3px; background: <?= $isCatalogo ? '#e0f2fe' : '#fef3c7' ?>; color: <?= $isCatalogo ? '#0369a1' : '#d97706' ?>; transition: all 0.2s;">
                                    <?= $isCatalogo ? '<i class="fa-solid fa-lock"></i> Catálogo (Bloqueado)' : '<i class="fa-solid fa-pen-fancy"></i> Campo Libre' ?>
                                </span>
                            </div>
                            <label style="display:block; margin-top:6px; margin-bottom:3px; font-size:10px; font-weight:700; color:#64748b; text-transform:uppercase; letter-spacing:0.3px;">Descripción adicional</label>
                            <textarea name="ensayo_descripcion_adicional[]" class="form-control spec-desc-adicional" rows="3" placeholder="Descripción larga del ítem. Admite varias líneas." style="resize: vertical; min-height: 64px; font-size: 12px; white-space: pre-wrap; overflow-wrap: anywhere; word-wrap: break-word;"><?= htmlspecialchars($det['descripcion_adicional'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                        </td>
                        <td>
                            <textarea name="ensayo_condiciones[]" class="form-control spec-condiciones" rows="2" placeholder="Condiciones de muestra / empaque..." style="resize: vertical; font-size: 12px;"><?= htmlspecialchars($det['condiciones_muestra'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                        </td>
                        <td>
                            <input type="text" name="ensayo_procedimiento[]" class="form-control spec-procedimiento" placeholder="CYCSA-PE / ASTM..." style="font-size: 12px; font-family: monospace;" value="<?= htmlspecialchars($det['procedimiento'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                        </td>
                        <td>
                            <input type="text" name="ensayo_unidad[]" class="form-control spec-unidad" placeholder="Unidad" value="<?= htmlspecialchars($det['unidad_medida'] ?? 'Unidad', ENT_QUOTES, 'UTF-8') ?>" style="font-size: 12.5px;">
                        </td>
                        <?php
                        $cantLimpiaEdit = function_exists('formatearCantidadDetalleLimpia')
                            ? formatearCantidadDetalleLimpia($det['cantidad'] ?? 1)
                            : rtrim(rtrim(number_format((float)($det['cantidad'] ?? 1), 2, '.', ''), '0'), '.');
                        ?>
                        <td><input type="text" inputmode="numeric" pattern="[0-9]+(\.[0-9]+)?" autocomplete="off" name="ensayo_cant[]" class="form-control cant-input" min="1" value="<?= htmlspecialchars($cantLimpiaEdit, ENT_QUOTES, 'UTF-8') ?>" required oninput="calcularFila(this)" style="text-align: center;"></td>
                        <td><input type="text" inputmode="decimal" pattern="[0-9]+([.,][0-9]+)?" autocomplete="off" name="ensayo_precio[]" class="form-control precio-input" min="0" value="<?= $det['precio_unitario'] ?>" required oninput="calcularFila(this)" style="text-align: right;" <?= $isCatalogo ? 'readonly style="background-color: #f1f5f9; color: #1e293b; font-weight: 600; cursor: not-allowed; border-color: #cbd5e1; text-align: right;"' : '' ?>></td>
                        <td style="vertical-align: middle; font-weight: 700; text-align: right; color: #0f172a;" class="subtotal-texto">C$ <?= number_format($det['subtotal'], 2, '.', ',') ?></td>
                        <td style="text-align: center; vertical-align: middle;">
                            <button type="button" class="btn-remover" onclick="eliminarFila(this)"><i class="fa-solid fa-xmark"></i></button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Datalist para autocompletado en escritura directa -->
        <datalist id="productos-datalist">
            <?php foreach ($productos as $prod): ?>
                <?php
                $nomComercial = !empty($prod['nombre_comercial']) ? trim($prod['nombre_comercial']) : trim($prod['ensayo_servicio']);
                $ensayoTecnico = trim($prod['ensayo_servicio']);
                $proc = !empty($prod['procedimiento_muestreo']) ? $prod['procedimiento_muestreo'] : ($prod['norma_astm'] ?? '');
                $cond = $prod['condiciones_muestra'] ?? '';
                $unidad = $prod['unidad_medida'] ?? 'Unidad';
                ?>
                <option value="<?= htmlspecialchars($nomComercial, ENT_QUOTES, 'UTF-8') ?>"
                        data-id="<?= $prod['id'] ?>"
                        data-nombre="<?= htmlspecialchars($nomComercial, ENT_QUOTES, 'UTF-8') ?>"
                        data-ensayo-servicio="<?= htmlspecialchars($ensayoTecnico, ENT_QUOTES, 'UTF-8') ?>"
                        data-condiciones="<?= htmlspecialchars($cond, ENT_QUOTES, 'UTF-8') ?>"
                        data-procedimiento="<?= htmlspecialchars($proc, ENT_QUOTES, 'UTF-8') ?>"
                        data-unidad="<?= htmlspecialchars($unidad, ENT_QUOTES, 'UTF-8') ?>"
                        data-precio="<?= $prod['precio'] ?>"
                        data-codigo="<?= htmlspecialchars($prod['codigo_servicio'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        data-norma="<?= htmlspecialchars($prod['norma_astm'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        data-formato="<?= htmlspecialchars($prod['formato_reporte'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        data-obs="<?= htmlspecialchars($prod['observaciones'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    <?= htmlspecialchars($nomComercial . ' (' . $proc . ') - C$ ' . number_format($prod['precio'], 2), ENT_QUOTES, 'UTF-8') ?>
                </option>
            <?php endforeach; ?>
        </datalist>

        <div class="d-flex flex-wrap gap-2">
            <button type="button" onclick="abrirModalCatalogo()" class="btn btn-primary btn-sm">
                Buscar en Catálogo
            </button>
            <button type="button" onclick="agregarFilaPersonalizada()" class="btn btn-outline-secondary btn-sm">
                + Ensayo Personalizado (Campo Libre)
            </button>
            <button type="button" id="btn-insertar-linea-mensual" onclick="aplicarLineaServicioMensual(true)" class="btn btn-outline-secondary btn-sm" style="display: <?= $cotEsMensualEdit ? 'inline-block' : 'none' ?>; border-color: #1F3864; color: #1F3864; font-weight: 600;">
                + Insertar Línea Servicio Mensual (Precio Libre)
            </button>
        </div>

        <div style="display: flex; justify-content: flex-end; margin-top: 20px;">
            <input type="hidden" name="tipo_moneda" id="input-tipo-moneda" value="1">
            <div class="caja-totales">

                <!-- Subtotal (Precio Base) -->
                <div class="fila-total" style="display: flex; justify-content: space-between; margin-bottom: 12px; font-size: 14.5px; color: #334155;">
                    <span style="font-weight: 500;">Precio Base (Subtotal):</span>
                    <span id="txt-subtotal" style="font-weight: 600; color: #0f172a;">C$ 0.00</span>
                </div>

                <!-- Descuento -->
                <div class="fila-total" style="align-items: center; justify-content: space-between; margin-bottom: 12px; padding-bottom: 12px; border-bottom: 1px dashed #e2e8f0;">
                    <span style="font-weight: 500; color: #334155; font-size: 14.5px;">Descuento:</span>
                    <div style="display: flex; gap: 6px; align-items: center;">
                        <input type="text" inputmode="decimal" pattern="[0-9]+([.,][0-9]+)?" autocomplete="off" id="input-descuento-val" min="0" value="<?= number_format($cotizacion['descuento'] ?? 0, 2, '.', '') ?>" style="width: 80px; text-align: right; border: 1px solid #cbd5e1; border-radius: 6px; padding: 6px 10px; font-family: inherit; font-size: 13.5px; font-weight: 500; color: #1e293b;">
                        <select id="input-descuento-tipo" style="width: 70px; padding: 6px 10px; border-radius: 6px; border: 1px solid #cbd5e1; font-family: inherit; font-size: 13px; font-weight: 600; color: #475569; cursor: pointer; background-color: white;">
                            <option value="monto" selected>C$</option>
                            <option value="porcentaje">%</option>
                        </select>
                    </div>
                </div>

                <!-- Descuento Calculado (Monto restado) -->
                <div class="fila-total" style="display: flex; justify-content: space-between; margin-bottom: 12px; font-size: 13.5px; color: #dc2626;">
                    <span style="font-weight: 500;">Monto Descontado:</span>
                    <span id="txt-descuento-calculado" style="font-weight: 600;">-C$ 0.00</span>
                </div>

                <!-- Indicador de Política de Descuento (Inciso 6.7 e) -->
                <div id="indicador-politica-descuento" style="display: none; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 6px; padding: 6px 10px; margin-bottom: 12px; font-size: 12px; color: #1e40af; justify-content: space-between; align-items: center; gap: 6px;">
                    <div style="display: flex; align-items: center; gap: 5px;">
                        <i class="fa-solid fa-stamp" style="color: #0284c7;"></i>
                        <span><strong>Política 6.7 e:</strong> Aprobado por <strong id="txt-autorizador-descuento">Gerencia Administrativa</strong></span>
                    </div>
                    <a href="#item-nota-politica-descuento" style="color: #2563eb; font-weight: 600; text-decoration: underline; font-size: 11.5px; white-space: nowrap;">Ver en Notas</a>
                </div>

                <!-- Precio con Descuento -->
                <div class="fila-total" style="display: flex; justify-content: space-between; margin-bottom: 12px; font-size: 14.5px; color: #334155; background-color: #f8fafc; padding: 6px 10px; border-radius: 6px; border: 1px solid #e2e8f0;">
                    <span style="font-weight: 600;">Precio con Descuento:</span>
                    <span id="txt-neto" style="font-weight: 700; color: #0f172a;">C$ 0.00</span>
                </div>

                <!-- Exonerado Toggle -->
                <div class="fila-total" style="align-items: center; justify-content: space-between; border-bottom: 1px solid #f1f5f9; padding-bottom: 12px; margin-bottom: 12px;">
                    <span style="font-weight: 500; color: #334155; font-size: 14.5px;">¿Exonerado de IVA?</span>
                    <label class="switch-toggle">
                        <input type="checkbox" name="exonerado" id="chk-exonerado" value="1" <?= ($cotizacion['exonerado'] ?? 0) ? 'checked' : '' ?>>
                        <span class="slider-toggle"></span>
                    </label>
                </div>

                <!-- IVA -->
                <div class="fila-total" style="display: flex; justify-content: space-between; margin-bottom: 12px; font-size: 14.5px; color: #334155;">
                    <span style="font-weight: 500;">IVA (15%):</span>
                    <span id="txt-iva" style="font-weight: 600; color: #0f172a;">C$ 0.00</span>
                </div>

                <!-- TOTAL -->
                <div class="fila-total gran-total">
                    <span>TOTAL:</span>
                    <span id="txt-total">C$ 0.00</span>
                </div>
                
                <input type="hidden" name="subtotal_general" id="input-subtotal" value="<?= $cotizacion['subtotal'] ?>">
                <input type="hidden" name="descuento" id="input-descuento-final" value="<?= number_format($cotizacion['descuento'] ?? 0, 2, '.', '') ?>">
                <input type="hidden" name="impuesto_general" id="input-iva" value="<?= $cotizacion['impuesto'] ?>">
                <input type="hidden" name="total_general" id="input-total" value="<?= $cotizacion['total'] ?>">
            </div>
        </div>
    </div>

    <?php
    $configNotas = json_decode($cotizacion['configuracion_notas'] ?? '', true) ?: [];
    // Si no hay configuración previa, activar las 3 notas estándar por defecto
    $notaPdf = isset($configNotas['digital_pdf']) ? (bool)$configNotas['digital_pdf'] : true;
    $notaMov = isset($configNotas['no_movilizacion']) ? (bool)$configNotas['no_movilizacion'] : true;
    $notaLab = isset($configNotas['entrega_laboratorio']) ? (bool)$configNotas['entrega_laboratorio'] : true;
    $notaConcreto = !empty($configNotas['concreto']);
    $notaLleno = !empty($configNotas['laboratorio_lleno']);
    $notaDescuento = !empty($configNotas['politica_descuento']) || ((float)($cotizacion['descuento'] ?? 0) > 0 && (!isset($configNotas['politica_descuento']) || (string)$configNotas['politica_descuento'] === '1'));

    $autorizadorVal = !empty($configNotas['descuento_autorizado_por']) 
        ? (string)$configNotas['descuento_autorizado_por'] 
        : '';
    if (empty($autorizadorVal)) {
        $montoDescVal = (float)($cotizacion['descuento'] ?? 0);
        $subtotalVal = (float)($cotizacion['subtotal'] ?? 0);
        $pctVal = ($subtotalVal > 0) ? ($montoDescVal / $subtotalVal) * 100 : 0;
        if ($pctVal > 10) {
            $autorizadorVal = 'Gerencia General';
        } elseif ($pctVal > 5) {
            $autorizadorVal = 'Gerencia Administrativa';
        } else {
            $autorizadorVal = 'Política Comercial (Automático)';
        }
    }
    $autorizadorOtroVal = $configNotas['descuento_autorizado_otro'] ?? '';

    $incluirAnexo = $cotEsMensualEdit
        ? (!isset($cotizacion['incluir_anexo_tecnico']) || (int)$cotizacion['incluir_anexo_tecnico'] === 1 || empty(trim((string)($cotizacion['anexo_tecnico'] ?? ''))))
        : (!empty($cotizacion['incluir_anexo_tecnico']) && (int)$cotizacion['incluir_anexo_tecnico'] === 1);
    $archivoAdjunto = $cotizacion['archivo_adjunto'] ?? '';
    ?>

    <div class="seccion-form" style="margin-top: 20px;">
        <h3 class="seccion-titulo"><i class="fa-solid fa-clipboard-list"></i> Notas y Condiciones de la Cotización (Para PDF)</h3>
        
        <label class="leyenda-item">
            <input type="checkbox" name="notas[digital_pdf]" value="1" <?= $notaPdf ? 'checked' : '' ?>>
            <span class="leyenda-texto">
                <span class="leyenda-titulo">*** Informes Digitales en PDF</span>
                Los informes de ensayo se entregan únicamente en formato digital (.PDF). Serán enviados al correo del contacto designado por el cliente.
            </span>
        </label>

        <label class="leyenda-item">
            <input type="checkbox" name="notas[no_movilizacion]" value="1" <?= $notaMov ? 'checked' : '' ?>>
            <span class="leyenda-texto">
                <span class="leyenda-titulo">*** Sin Movilización</span>
                No incluye movilización por traslado de muestras.
            </span>
        </label>

        <label class="leyenda-item">
            <input type="checkbox" name="notas[entrega_laboratorio]" value="1" <?= $notaLab ? 'checked' : '' ?>>
            <span class="leyenda-texto">
                <span class="leyenda-titulo">* Entrega en Laboratorio CYCSA</span>
                Cliente toma las muestras y las entrega en Laboratorio CYCSA ubicado Km 83.5 Carretera León Managua.
            </span>
        </label>

        <label class="leyenda-item">
            <input type="checkbox" name="notas[concreto]" value="1" <?= $notaConcreto ? 'checked' : '' ?>>
            <span class="leyenda-texto">
                <span class="leyenda-titulo">Muestreo de Concreto (Cilindros)</span>
                Añade: "El cliente deberá entregar los cilindros debidamente identificados (Nombre, Ubicación, Resistencia, Revenimiento) y de dimensiones estándar CYCSA-PE-07..."
            </span>
        </label>

        <label class="leyenda-item">
            <input type="checkbox" name="notas[laboratorio_lleno]" value="1" <?= $notaLleno ? 'checked' : '' ?>>
            <span class="leyenda-texto">
                <span class="leyenda-titulo">Condicionante de Tiempo (Laboratorio lleno)</span>
                Añade: "Los tiempos aplican a partir del ingreso... La disponibilidad deberá ser consultada al momento de la entrega."
            </span>
        </label>

        <!-- Política de Descuento (Inciso 6.7 e) -->
        <div id="item-nota-politica-descuento" style="display: block; padding: 12px 14px; border: 1.5px solid #cbd5e1; border-radius: 8px; background: #f8fafc; margin-top: 8px; transition: all 0.2s ease;">
            <label style="display: flex; align-items: flex-start; gap: 10px; cursor: pointer; margin-bottom: 0;">
                <input type="hidden" name="notas[politica_descuento]" value="0">
                <input type="checkbox" name="notas[politica_descuento]" id="chk-politica-descuento" value="1" <?= $notaDescuento ? 'checked' : '' ?> style="margin-top: 4px; accent-color: var(--cycsa-azul); cursor: pointer; transform: scale(1.15);">
                <span class="leyenda-texto" style="width: 100%;">
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 4px;">
                        <span class="leyenda-titulo" style="margin-bottom: 0; color: #103487; display: flex; align-items: center; gap: 6px; font-weight: 700; font-size: 13px;">
                            <i class="fa-solid fa-stamp" style="color: #0284c7;"></i> Política de Descuento (Inciso 6.7 e)
                        </span>
                        <div style="display: inline-flex; align-items: center; gap: 6px;" onclick="event.stopPropagation();">
                            <label for="select-descuento-autorizado" style="font-size: 11.5px; font-weight: 600; color: #475569; margin: 0;">Autorizado por:</label>
                            <select name="notas[descuento_autorizado_por]" id="select-descuento-autorizado" style="padding: 4px 8px; border-radius: 4px; border: 1px solid #cbd5e1; font-size: 12px; font-weight: 600; color: #1e3a8a; background: #ffffff; cursor: pointer;">
                                <option value="Gerencia Administrativa" <?= $autorizadorVal === 'Gerencia Administrativa' ? 'selected' : '' ?>>Gerencia Administrativa (5% - 10%)</option>
                                <option value="Gerencia General" <?= $autorizadorVal === 'Gerencia General' ? 'selected' : '' ?>>Gerencia General (> 10%)</option>
                                <option value="Política Comercial (Automático)" <?= $autorizadorVal === 'Política Comercial (Automático)' ? 'selected' : '' ?>>Política Comercial (Automático 3% - 5%)</option>
                                <option value="Dirección Técnica" <?= $autorizadorVal === 'Dirección Técnica' ? 'selected' : '' ?>>Dirección Técnica</option>
                                <option value="Presidencia Ejecutiva" <?= $autorizadorVal === 'Presidencia Ejecutiva' ? 'selected' : '' ?>>Presidencia Ejecutiva</option>
                                <option value="Otro" <?= $autorizadorVal === 'Otro' ? 'selected' : '' ?>>Otro (Especificar)</option>
                            </select>
                            <input type="text" name="notas[descuento_autorizado_otro]" id="input-descuento-autorizado-otro" value="<?= htmlspecialchars($autorizadorOtroVal, ENT_QUOTES, 'UTF-8') ?>" placeholder="Especificar área/cargo..." style="display: <?= $autorizadorVal === 'Otro' ? 'inline-block' : 'none' ?>; width: 160px; padding: 4px 8px; font-size: 11.5px; border: 1px solid #cbd5e1; border-radius: 4px; background: white;">
                        </div>
                    </div>
                    <span style="font-size: 12px; color: #64748b; display: block; line-height: 1.4;">
                        En toda cotización deberá expresarse claramente el descuento autorizado, indicando el área responsable de su aprobación (Inciso e, Sección 6.7).
                    </span>
                </span>
            </label>

            <!-- Previsualización en Vivo de la Nota Oficial que va a la Cotización y PDF -->
            <div id="contenedor-preview-politica-descuento" style="margin-top: 10px; background: #f0fdf4; border: 1.5px solid #86efac; border-radius: 6px; padding: 12px 14px; font-size: 12px; color: #166534; display: <?= $notaDescuento ? 'block' : 'none' ?>;">
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 8px; flex-wrap: wrap;">
                    <span style="font-weight: 700; display: inline-flex; align-items: center; gap: 6px; color: #15803d; font-size: 12.5px;">
                        <i class="fa-solid fa-file-contract"></i> Texto oficial que se imprimirá en la cotización (PDF y Detalle):
                    </span>
                    <span id="badge-escala-politica" style="background: #dcfce7; border: 1px solid #bbf7d0; color: #166534; font-size: 11px; font-weight: 600; padding: 3px 10px; border-radius: 12px;">
                        <i class="fa-solid fa-shield-halved"></i> Escala Política 6.7
                    </span>
                </div>
                
                <div style="background: #ffffff; border: 1px dashed #86efac; border-radius: 6px; padding: 10px 14px; font-family: 'Inter', system-ui, sans-serif; font-size: 13px; color: #1f2937; line-height: 1.5; box-shadow: inset 0 1px 2px rgba(0,0,0,0.03);">
                    <i class="fa-solid fa-quote-left" style="color: #10b981; margin-right: 6px;"></i>
                    <strong style="color: #065f46;">Política de Descuento (Inciso 6.7 e):</strong> El descuento aplicado en la presente cotización cuenta con la debida aprobación y ha sido formalmente autorizado por: <strong id="preview-autorizador-texto" style="color: #103487; text-decoration: underline;"><?= htmlspecialchars($autorizadorVal === 'Otro' ? ($autorizadorOtroVal ?: 'Otro') : ($autorizadorVal ?: 'Gerencia Administrativa'), ENT_QUOTES, 'UTF-8') ?></strong>.
                </div>

                <div id="detalle-escala-politica-info" style="margin-top: 8px; font-size: 11.5px; color: #166534; display: flex; flex-wrap: wrap; gap: 16px; align-items: center; border-top: 1px solid #dcfce7; padding-top: 8px;">
                    <span><i class="fa-solid fa-percent"></i> Descuento aplicado: <strong id="preview-descuento-monto">C$ 0.00 (0.0%)</strong></span>
                    <span><i class="fa-solid fa-scale-balanced"></i> Condición normativa: <span id="preview-regla-texto">Aprobación según porcentaje</span></span>
                </div>
            </div>
        </div>

        <div class="cy-note mt-3">
            <strong style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px; font-size: 13.5px; color: var(--cy-brand);">
                <i class="fa-solid fa-building-columns"></i> Cuentas Bancarias Oficiales para Pago (Impresas en la Cotización y PDF):
            </strong>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 8px; font-size: 13px; line-height: 1.45; color: var(--cy-text);">
                <div><strong>BANPRO:</strong> C$ 10010207085164 / $ 10010210874512</div>
                <div><strong>BAC:</strong> C$ 357-02445-4 / $ 363259490</div>
                <div><strong>LAFISE:</strong> C$ 550-2000-11</div>
            </div>
            <div style="margin-top: 8px; font-size: 13px; color: var(--cy-muted); border-top: 1px solid var(--cy-border); padding-top: 8px;">
                Pago a nombre de <strong>CYC.S.A</strong> &bull; RUC: <strong>J0310000073465</strong> &bull; Validez de oferta: <strong>30 días</strong>.
            </div>
        </div>

        <?php
            $contactosForm = [];
            if (!empty(trim((string)($cotizacion['contactos'] ?? '')))) {
                $contactosForm = \Cycsa\Modulos\Cotizaciones\Servicios\DocumentoCotizacionRgFm31Servicio::normalizarContactos($cotizacion);
            }
            if ($contactosForm === []) {
                $contactosForm = [['nombre' => '', 'telefono' => '', 'correo' => '']];
            }
        ?>
        <div style="margin-top: 18px;">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                <label class="form-label mb-0"><i class="fa-solid fa-address-book"></i> Contactos del Cliente para Seguimiento (Formato CYCSA-RG-FM-31)</label>
                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="agregarFilaContacto()">
                    + Agregar contacto
                </button>
            </div>
            <div style="overflow-x: auto; width: 100%;">
                <table class="tabla-detalles" id="tabla-contactos-seguimiento" style="margin-bottom: 0; min-width: 600px;">
                    <thead>
                        <tr>
                            <th style="width: 38%;">Nombre</th>
                            <th style="width: 24%;">Teléfono</th>
                            <th style="width: 32%;">Correo electrónico</th>
                            <th style="width: 6%; text-align: center;"><i class="fa-solid fa-trash"></i></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($contactosForm as $cf): ?>
                            <?php
                                $cfNom = ($cf['nombre'] ?? '') === '—' ? '' : (string)($cf['nombre'] ?? '');
                                $cfTel = ($cf['telefono'] ?? '') === '—' ? '' : (string)($cf['telefono'] ?? '');
                                $cfCor = ($cf['correo'] ?? '') === '—' ? '' : (string)($cf['correo'] ?? '');
                            ?>
                            <tr>
                                <td><input type="text" name="contacto_nombre[]" class="form-control" value="<?= htmlspecialchars($cfNom, ENT_QUOTES, 'UTF-8') ?>" placeholder="Ej: Ing. Juan Pérez" autocomplete="off"></td>
                                <td><input type="text" name="contacto_telefono[]" class="form-control" value="<?= htmlspecialchars($cfTel, ENT_QUOTES, 'UTF-8') ?>" placeholder="Ej: +505 8888-9999" autocomplete="off"></td>
                                <td><input type="email" name="contacto_correo[]" class="form-control" value="<?= htmlspecialchars($cfCor, ENT_QUOTES, 'UTF-8') ?>" placeholder="Ej: contacto@empresa.com" autocomplete="off"></td>
                                <td style="text-align: center; vertical-align: middle;">
                                    <button type="button" class="btn-remover" onclick="eliminarFilaContacto(this)" title="Eliminar contacto"><i class="fa-solid fa-xmark"></i></button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/partials/condiciones_operacion_equipo_form.php'; ?>

    <!-- SECCIÓN DOCUMENTOS ADJUNTOS / ARCHIVO COMPLEMENTARIO -->
    <div class="seccion-form">
        <h3 class="seccion-titulo"><i class="fa-solid fa-paperclip"></i> Documentos Adjuntos / Archivo Complementario</h3>
        <p class="cy-meta mb-3">
            Permite asociar y archivar un documento complementario (especificaciones, términos o anexos del cliente) a la cotización.
        </p>

        <div>
            <label class="form-label"><i class="fa-solid fa-file-arrow-up"></i> Adjuntar Archivo Digital Adicional (Opcional - Cualquier documento)</label>
            <?php 
                $adjuntoActual = $archivoAdjunto ?? $cotizacion['archivo_adjunto'] ?? '';
                if (!empty($adjuntoActual)): 
            ?>
                <div class="mb-2 d-inline-flex align-items-center flex-wrap gap-3" style="font-size: 13px; background: var(--cy-brand-soft); padding: 6px 12px; border-radius: 6px; border: 1px solid var(--cy-border);">
                    <span><i class="fa-solid fa-file-arrow-down" style="color: var(--cy-brand);"></i> Archivo actual: <a href="/Cycsa/publico/<?= htmlspecialchars($adjuntoActual, ENT_QUOTES, 'UTF-8') ?>" target="_blank" class="cy-action-link">Ver adjunto actual</a></span>
                    <label style="display: inline-flex; align-items: center; gap: 5px; margin: 0; font-size: 12px; color: #b91c1c; cursor: pointer;">
                        <input type="checkbox" name="eliminar_archivo_adjunto" value="1">
                        Quitar adjunto
                    </label>
                </div>
            <?php endif; ?>
            <input type="file" name="archivo_adjunto" id="archivo_adjunto" class="form-control">
            <span class="cy-meta mt-1 d-block">Formatos aceptados: PDF, Word, Excel, PowerPoint, CSV, TXT, Imágenes, ZIP, CAD y otros documentos (Máx. 25MB).</span>
        </div>
    </div>

    <div class="cy-cot-form-footer">
        <a href="/Cycsa/publico/cotizaciones/detalle?id=<?= codificarId($cotizacion['id']) ?>" class="btn btn-outline-secondary">Cancelar</a>
        <button type="submit" class="btn btn-primary">
            <?= ($cotizacion['estado'] === 'Borrador') ? 'Guardar Cambios' : 'Guardar Cambios y Re-enviar' ?>
        </button>
    </div>
</form>

<script>
    // Normalizador de texto para búsqueda flexible (remueve tildes, mayúsculas y diacríticos)
    function normalizarTextoBusqueda(str) {
        if (!str) return '';
        return str
            .toString()
            .toLowerCase()
            .normalize("NFD")
            .replace(/[\u0300-\u036f]/g, "")
            .trim();
    }

    // Gestión del Modal de Clientes y Selección Premium y Pre-llenado en Edición
    function abrirModalClientes() {
        document.getElementById('modal-clientes').style.display = 'flex';
        setTimeout(() => {
            const input = document.getElementById('modal-cliente-search-input');
            if (input) { input.focus(); input.select(); }
        }, 50);
    }

    function cerrarModalClientes() {
        document.getElementById('modal-clientes').style.display = 'none';
        document.getElementById('modal-cliente-search-input').value = '';
        filtrarClientesModal();
    }

    function filtrarClientesModal() {
        const inputEl = document.getElementById('modal-cliente-search-input');
        const queryRaw = inputEl ? inputEl.value : '';
        const queryNorm = normalizarTextoBusqueda(queryRaw);
        const queryCompact = queryNorm.replace(/[^a-z0-9]/g, '');
        const tokens = queryNorm.replace(/[-_/.,;:()+*]/g, ' ').split(/\s+/).filter(t => t.length > 0);
        const rows = document.querySelectorAll('#modal-tabla-clientes tbody tr');

        rows.forEach(row => {
            if (!row._normText) {
                const raw = (row.getAttribute('data-text') || '') + ' ' + (row.innerText || '');
                const norm = normalizarTextoBusqueda(raw);
                row._normText = norm;
                row._spacedText = norm.replace(/[-_/.,;:()+*]/g, ' ');
                row._compactText = norm.replace(/[^a-z0-9]/g, '');
            }

            let matches = true;
            if (queryNorm !== '') {
                const matchesCompact = (queryCompact.length >= 2 && row._compactText.includes(queryCompact));
                const matchesTokens = tokens.length > 0 && tokens.every(tok => {
                    const tokCompact = tok.replace(/[^a-z0-9]/g, '');
                    return row._spacedText.includes(tok) || 
                           row._normText.includes(tok) || 
                           (tokCompact.length >= 2 && row._compactText.includes(tokCompact));
                });
                matches = matchesCompact || matchesTokens;
            }

            row.style.display = matches ? '' : 'none';
        });
    }

    function seleccionarClienteDesdeModal(id, nombre, ruc, moneda, exonerado, descAuto, porcentajeDesc) {
        const idInput = document.getElementById('id_cliente');
        const searchContainer = document.getElementById('cliente-search-container');
        const selectedCard = document.getElementById('cliente-seleccionado-card');
        const cardNombre = document.getElementById('cliente-card-nombre');
        const cardRuc = document.getElementById('cliente-card-ruc');
        const cardAvatar = document.getElementById('cliente-card-avatar');

        function getInitials(name) {
            return name
                .split(' ')
                .filter(n => n.length > 0)
                .map(n => n[0])
                .join('')
                .substring(0, 2)
                .toUpperCase();
        }

        idInput.value = id;
        cardNombre.textContent = nombre;
        cardRuc.innerHTML = `<i class="fa-solid fa-id-card"></i> RUC/ID: ${ruc}`;
        cardAvatar.textContent = getInitials(nombre);

        // Auto-completar dirección del cliente desde el catálogo de clientes
        const filaCliente = document.querySelector(`#modal-tabla-clientes tr[data-cliente-id="${id}"]`);
        const dirClienteInput = document.getElementById('input_direccion_cliente');
        if (filaCliente && dirClienteInput) {
            const dirVal = filaCliente.getAttribute('data-direccion') || '';
            if (dirVal.trim() !== '') {
                dirClienteInput.value = dirVal.trim();
            }
        }
        
        searchContainer.style.display = 'none';
        selectedCard.style.display = 'flex';

        // Auto-seleccionar Moneda asignada al cliente
        cambiarMoneda(moneda || 1);

        // Auto-seleccionar Exoneración de IVA si el cliente está exonerado
        const chkExonerado = document.getElementById('chk-exonerado');
        if (chkExonerado) {
            chkExonerado.checked = (exonerado === 1);
            // Disparar evento change para recalcular e invocar efectos de la vista
            const eventChange = new Event('change');
            chkExonerado.dispatchEvent(eventChange);
        }

        // Auto-aplicar Descuento si está activado
        const inputDescVal = document.getElementById('input-descuento-val');
        const inputDescTipo = document.getElementById('input-descuento-tipo');
        if (inputDescVal && inputDescTipo) {
            if (descAuto === 1 && porcentajeDesc > 0) {
                inputDescTipo.value = 'porcentaje';
                inputDescVal.value = parseFloat(porcentajeDesc).toFixed(2);
            } else {
                inputDescVal.value = '0.00';
                inputDescTipo.value = 'monto';
            }
            // Disparar evento input para recalcular
            const eventInput = new Event('input');
            inputDescVal.dispatchEvent(eventInput);
        }

        // Recalcular totales
        calcularTotalesGenerales();
        
        cerrarModalClientes();
    }


    document.addEventListener('DOMContentLoaded', function() {
        const btnCambiar = document.getElementById('btn-cambiar-cliente');
        const idInput = document.getElementById('id_cliente');
        const searchContainer = document.getElementById('cliente-search-container');
        const selectedCard = document.getElementById('cliente-seleccionado-card');

        // Inicializar el cliente existente sin sobreescribir descuento actual
        const nombreInicial = "<?= htmlspecialchars($cotizacion['cliente_nombre'] ?? '', ENT_QUOTES, 'UTF-8') ?>";
        const idInicial = "<?= htmlspecialchars($cotizacion['id_cliente'] ?? '', ENT_QUOTES, 'UTF-8') ?>";
        const rucInicial = "<?= htmlspecialchars($cotizacion['cliente_ruc'] ?? 'Sin RUC', ENT_QUOTES, 'UTF-8') ?>";
        if (idInicial && nombreInicial) {
            idInput.value = idInicial;
            document.getElementById('cliente-card-nombre').textContent = nombreInicial;
            document.getElementById('cliente-card-ruc').innerHTML = `<i class="fa-solid fa-id-card"></i> RUC/ID: ${rucInicial}`;
            
            const initials = nombreInicial.split(' ').filter(n => n.length > 0).map(n => n[0]).join('').substring(0, 2).toUpperCase();
            document.getElementById('cliente-card-avatar').textContent = initials;
            
            searchContainer.style.display = 'none';
            selectedCard.style.display = 'flex';
        }

        // Inicializar la moneda del formulario al cargar
        cambiarMoneda(parseInt(document.getElementById('input-tipo-moneda').value || '1'));

        btnCambiar.addEventListener('click', function() {
            idInput.value = '';
            selectedCard.style.display = 'none';
            searchContainer.style.display = 'block';
        });

        // Event listeners para descuentos y exoneración de IVA
        const inputDesc = document.getElementById('input-descuento-val');
        const inputDescTipo = document.getElementById('input-descuento-tipo');
        if (inputDesc) {
            inputDesc.addEventListener('focus', function() {
                if (parseFloat(this.value) === 0) {
                    this.value = '';
                }
            });
            inputDesc.addEventListener('blur', function() {
                if (this.value.trim() === '') {
                    this.value = '0.00';
                } else {
                    this.value = parseFloat(this.value).toFixed(2);
                }
            });
            inputDesc.addEventListener('input', function() {
                calcularTotalesGenerales();
            });
        }
        if (inputDescTipo) {
            inputDescTipo.addEventListener('change', function() {
                calcularTotalesGenerales();
            });
        }

        const chkExonerado = document.getElementById('chk-exonerado');
        if (chkExonerado) {
            chkExonerado.addEventListener('change', function() {
                calcularTotalesGenerales();
            });
        }

        // Event listeners para Política de Descuentos (Inciso 6.7 e)
        const chkPolitica = document.getElementById('chk-politica-descuento');
        const selectAutorizado = document.getElementById('select-descuento-autorizado');
        const inputOtro = document.getElementById('input-descuento-autorizado-otro');
        const txtAutorizador = document.getElementById('txt-autorizador-descuento');

        if (chkPolitica) {
            chkPolitica.addEventListener('change', function() {
                if (this.checked) {
                    this.dataset.manualCheck = '1';
                    delete this.dataset.manualUncheck;
                } else {
                    this.dataset.manualUncheck = '1';
                    delete this.dataset.manualCheck;
                }
                actualizarPreviewPoliticaDescuento();
            });
        }

        if (selectAutorizado) {
            selectAutorizado.addEventListener('change', function() {
                this.dataset.manualChoice = '1';
                if (this.value === 'Otro') {
                    if (inputOtro) {
                        inputOtro.style.display = 'inline-block';
                        inputOtro.focus();
                    }
                } else {
                    if (inputOtro) inputOtro.style.display = 'none';
                }
                if (txtAutorizador) {
                    txtAutorizador.textContent = (this.value === 'Otro' && inputOtro && inputOtro.value) ? inputOtro.value : this.value;
                }
                actualizarPreviewPoliticaDescuento();
            });
        }

        if (inputOtro) {
            inputOtro.addEventListener('input', function() {
                if (txtAutorizador && selectAutorizado && selectAutorizado.value === 'Otro') {
                    txtAutorizador.textContent = this.value || 'Otro';
                }
                actualizarPreviewPoliticaDescuento();
            });
        }

        // Inicializar previsualización en vivo de la política de descuentos
        actualizarPreviewPoliticaDescuento();
    });

    // Formateador de moneda nicaragüense (C$) e Internacional ($)
    const formatoMoneda = new Intl.NumberFormat('es-NI', { style: 'currency', currency: 'NIO' });
    function formatearMonto(monto) {
        const tipoMoneda = parseInt(document.getElementById('input-tipo-moneda').value || '1');
        if (tipoMoneda === 2) {
            const formatter = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' });
            return formatter.format(monto).replace('USD', '$');
        } else {
            return formatoMoneda.format(monto).replace('NIO', 'C$');
        }
    }

    function cambiarMoneda(tipo) {
        tipo = 1; // Forzar siempre C$ (Córdobas)
        document.getElementById('input-tipo-moneda').value = tipo;
        
        // Actualizar clase activa en los botones de moneda
        document.querySelectorAll('.btn-toggle-moneda').forEach(btn => {
            if (parseInt(btn.getAttribute('data-value')) === tipo) {
                btn.classList.add('active');
            } else {
                btn.classList.remove('active');
            }
        });
        
        // Cambiar leyenda de la opción fija de descuento
        const discountSelect = document.getElementById('input-descuento-tipo');
        if (discountSelect) {
            const fixedOption = discountSelect.querySelector('option[value="monto"]');
            if (fixedOption) {
                fixedOption.textContent = (tipo === 2) ? '$' : 'C$';
            }
        }

        // Cambiar símbolos de las columnas
        const symbol = (tipo === 2) ? '$' : 'C$';
        const thPrecio = document.getElementById('th-precio-header');
        if (thPrecio) thPrecio.textContent = `Precio Unit. (${symbol})`;
        const thSubtotal = document.getElementById('th-subtotal-header');
        if (thSubtotal) thSubtotal.textContent = `Subtotal (${symbol})`;
        
        // Recalcular todos los subtotales de fila existentes
        const filas = document.querySelectorAll('#tabla-ensayos tbody tr');
        filas.forEach(fila => {
            const precioInput = fila.querySelector('.precio-input');
            if (precioInput) {
                calcularFila(precioInput);
            }
        });
        
        // Recalcular totales generales
        calcularTotalesGenerales();
    }

    function actualizarNumerosLinea() {
        const filas = document.querySelectorAll('#tabla-ensayos tbody tr');
        filas.forEach((fila, idx) => {
            const numSpan = fila.querySelector('.linea-num');
            if (numSpan) {
                numSpan.textContent = idx + 1;
            }
        });
    }

    function agregarFila(expandTechDetails = false) {
        const tbody = document.querySelector('#tabla-ensayos tbody');
        const nuevaFila = document.createElement('tr');
        
        nuevaFila.innerHTML = `
            <td style="text-align: center; vertical-align: middle; font-weight: 700; color: #0f172a;">
                <span class="linea-num">1</span>
            </td>
            <td>
                <input type="hidden" name="ensayo_codigo[]" class="form-control spec-codigo" placeholder="Ej: CYC-01">
                <input type="hidden" name="ensayo_norma[]" class="form-control spec-norma" placeholder="Ej: ASTM C39">
                <input type="hidden" name="ensayo_formato[]" class="form-control spec-formato" placeholder="Ej: FR-CONC-01">
                <input type="hidden" name="ensayo_obs[]" class="form-control spec-obs" placeholder="Tiempo entrega...">
                <input type="hidden" name="ensayo_id_producto[]" value="" class="prod-id-input">
                <input type="text" name="ensayo_desc[]" class="form-control spec-desc" required placeholder="Nombre comercial / Ensayo..." autocomplete="off" list="productos-datalist" onchange="completarPrecio(this)">
                <div style="margin-top: 3px; font-size: 10px;">
                    <span class="badge-tipo-row" style="font-weight: bold; padding: 1px 4px; border-radius: 3px; background: #fef3c7; color: #d97706; transition: all 0.2s;">
                        <i class="fa-solid fa-pen-fancy"></i> Campo Libre
                    </span>
                </div>
                <label style="display:block; margin-top:6px; margin-bottom:3px; font-size:10px; font-weight:700; color:#64748b; text-transform:uppercase; letter-spacing:0.3px;">Descripción adicional</label>
                <textarea name="ensayo_descripcion_adicional[]" class="form-control spec-desc-adicional" rows="3" placeholder="Descripción larga del ítem. Admite varias líneas." style="resize: vertical; min-height: 64px; font-size: 12px; white-space: pre-wrap; overflow-wrap: anywhere; word-wrap: break-word;"></textarea>
            </td>
            <td>
                <textarea name="ensayo_condiciones[]" class="form-control spec-condiciones" rows="2" placeholder="Condiciones de muestra / empaque..." style="resize: vertical; font-size: 12px;"></textarea>
            </td>
            <td>
                <input type="text" name="ensayo_procedimiento[]" class="form-control spec-procedimiento" placeholder="CYCSA-PE / ASTM..." style="font-size: 12px; font-family: monospace;">
            </td>
            <td>
                <input type="text" name="ensayo_unidad[]" class="form-control spec-unidad" placeholder="Unidad" value="Unidad" style="font-size: 12.5px;">
            </td>
            <td>
                <input type="text" inputmode="numeric" pattern="[0-9]+" autocomplete="off" name="ensayo_cant[]" class="form-control cant-input" min="1" value="1" required oninput="calcularFila(this)" style="text-align: center;">
            </td>
            <td>
                <input type="text" inputmode="decimal" pattern="[0-9]+([.,][0-9]+)?" autocomplete="off" name="ensayo_precio[]" class="form-control precio-input" min="0" value="0.00" required oninput="calcularFila(this)" style="text-align: right;">
            </td>
            <td style="vertical-align: middle; font-weight: 700; text-align: right; color: #0f172a;" class="subtotal-texto">C$ 0.00</td>
            <td style="text-align: center; vertical-align: middle;">
                <button type="button" class="btn-remover" onclick="eliminarFila(this)"><i class="fa-solid fa-xmark"></i></button>
            </td>
        `;
        tbody.appendChild(nuevaFila);
        actualizarBotonesRemover();
        actualizarNumerosLinea();

        if (expandTechDetails) {
            setTimeout(() => {
                const descInput = nuevaFila.querySelector('input[name="ensayo_desc[]"]');
                if (descInput) descInput.focus();
            }, 50);
        }
    }

    function agregarFilaPersonalizada() {
        agregarFila(true);
    }

    function eliminarFila(boton) {
        const tbody = document.querySelector('#tabla-ensayos tbody');
        const filas = tbody.querySelectorAll('tr');
        const filaObj = boton ? boton.closest('tr') : filas[0];
        const pidEliminado = filaObj ? (filaObj.querySelector('.prod-id-input')?.value || '') : '';
        const descEliminada = filaObj ? (filaObj.querySelector('input[name="ensayo_desc[]"]')?.value || '') : '';
        if (filas.length === 1) {
            // Si es la única fila, reseteamos todos sus valores
            const fila = filas[0];
            const idInput = fila.querySelector('.prod-id-input');
            const descInput = fila.querySelector('input[name="ensayo_desc[]"]');
            const condicionesInput = fila.querySelector('.spec-condiciones');
            const procedimientoInput = fila.querySelector('.spec-procedimiento');
            const unidadInput = fila.querySelector('.spec-unidad');
            const precioInput = fila.querySelector('input[name="ensayo_precio[]"]');
            const cantInput = fila.querySelector('.cant-input');
            const codigoInput = fila.querySelector('.spec-codigo');
            const normaInput = fila.querySelector('.spec-norma');
            const formatoInput = fila.querySelector('.spec-formato');
            const obsInput = fila.querySelector('.spec-obs');
            const descAdicionalInput = fila.querySelector('.spec-desc-adicional');
            const subtotalTexto = fila.querySelector('.subtotal-texto');
            const badge = fila.querySelector('.badge-tipo-row');

            if (idInput) idInput.value = '';
            if (descInput) {
                descInput.value = '';
                descInput.removeAttribute('readonly');
                descInput.style.backgroundColor = '#ffffff';
                descInput.style.color = 'inherit';
                descInput.style.fontWeight = 'normal';
                descInput.style.cursor = 'text';
            }
            if (condicionesInput) condicionesInput.value = '';
            if (procedimientoInput) procedimientoInput.value = '';
            if (unidadInput) unidadInput.value = 'Unidad';
            if (precioInput) {
                precioInput.value = '0.00';
                precioInput.removeAttribute('readonly');
                precioInput.style.backgroundColor = '#ffffff';
                precioInput.style.color = 'inherit';
                precioInput.style.cursor = 'text';
            }
            if (cantInput) cantInput.value = '1';
            if (codigoInput) codigoInput.value = '';
            if (normaInput) normaInput.value = '';
            if (formatoInput) formatoInput.value = '';
            if (obsInput) obsInput.value = '';
            if (descAdicionalInput) descAdicionalInput.value = '';
            if (subtotalTexto) subtotalTexto.textContent = 'C$ 0.00';
            if (badge) {
                badge.style.background = '#fef3c7';
                badge.style.color = '#d97706';
                badge.innerHTML = '<i class="fa-solid fa-pen-fancy"></i> Campo Libre';
            }
        } else {
            const fila = boton.closest('tr');
            fila.remove();
        }
        actualizarBotonesRemover();
        actualizarNumerosLinea();
        calcularTotalesGenerales();
        if (typeof quitarServicioDelAnexoDesdeTabla === 'function') {
            quitarServicioDelAnexoDesdeTabla(pidEliminado, descEliminada);
        }
    }

    function actualizarBotonesRemover() {
        const botones = document.querySelectorAll('.btn-remover');
        botones.forEach(btn => {
            btn.disabled = false;
            btn.style.opacity = '1';
        });
    }

    function calcularFila(input) {
        const fila = input.closest('tr');
        const cant = parseFloat(fila.querySelector('.cant-input').value) || 0;
        const precio = parseFloat(fila.querySelector('.precio-input').value) || 0;
        const subtotal = cant * precio;
        
        // Mostrar el subtotal en la fila actual
        fila.querySelector('.subtotal-texto').textContent = formatearMonto(subtotal);
        
        // Actualizar la caja fuerte final
        calcularTotalesGenerales();
    }

    function calcularTotalesGenerales() {
        let subtotalGeneral = 0;
        
        // Sumar todas las filas
        const filas = document.querySelectorAll('#tabla-ensayos tbody tr');
        filas.forEach(fila => {
            const cant = parseFloat(fila.querySelector('.cant-input').value) || 0;
            const precio = parseFloat(fila.querySelector('.precio-input').value) || 0;
            subtotalGeneral += (cant * precio);
        });

        // Obtener descuento
        const descInput = document.getElementById('input-descuento-val');
        const descTipo = document.getElementById('input-descuento-tipo').value;
        const descValor = parseFloat(descInput.value) || 0;
        let descuentoCalculado = 0;

        if (descTipo === 'porcentaje') {
            descuentoCalculado = subtotalGeneral * (descValor / 100);
        } else {
            descuentoCalculado = descValor;
        }

        // Asegurar que el descuento no supere el subtotal
        descuentoCalculado = Math.min(subtotalGeneral, descuentoCalculado);
        const netoSubtotal = Math.max(0, subtotalGeneral - descuentoCalculado);

        // Impuesto (15% IVA estándar si no es exonerado)
        const exonerado = document.getElementById('chk-exonerado').checked;
        const iva = exonerado ? 0.00 : netoSubtotal * 0.15;
        const totalFinal = netoSubtotal + iva;

        // Mostrar en pantalla (Visual)
        document.getElementById('txt-subtotal').textContent = formatearMonto(subtotalGeneral);
        document.getElementById('txt-descuento-calculado').textContent = '- ' + formatearMonto(descuentoCalculado);
        document.getElementById('txt-neto').textContent = formatearMonto(netoSubtotal);
        document.getElementById('txt-iva').textContent = formatearMonto(iva);
        document.getElementById('txt-total').textContent = formatearMonto(totalFinal);

        // Guardar en campos ocultos para mandarlos por POST a PHP
        document.getElementById('input-subtotal').value = subtotalGeneral.toFixed(2);
        document.getElementById('input-descuento-final').value = descuentoCalculado.toFixed(2);
        document.getElementById('input-iva').value = iva.toFixed(2);
        document.getElementById('input-total').value = totalFinal.toFixed(2);

        // Sincronizar Política de Descuentos (Inciso 6.7 e)
        sincronizarPoliticaDescuento(subtotalGeneral, descuentoCalculado);
    }

    function sincronizarPoliticaDescuento(subtotalGeneral, descuentoCalculado) {
        const chkPolitica = document.getElementById('chk-politica-descuento');
        const selectAutorizado = document.getElementById('select-descuento-autorizado');
        const inputOtro = document.getElementById('input-descuento-autorizado-otro');
        const indicador = document.getElementById('indicador-politica-descuento');
        const txtAutorizador = document.getElementById('txt-autorizador-descuento');

        if (!chkPolitica || !selectAutorizado) return;

        if (descuentoCalculado > 0) {
            if (!chkPolitica.dataset.manualUncheck) {
                chkPolitica.checked = true;
            }

            if (!selectAutorizado.dataset.manualChoice) {
                const pct = (subtotalGeneral > 0) ? (descuentoCalculado / subtotalGeneral) * 100 : 0;
                if (pct > 10.01) {
                    selectAutorizado.value = 'Gerencia General';
                } else if (pct > 5.01) {
                    selectAutorizado.value = 'Gerencia Administrativa';
                } else {
                    selectAutorizado.value = 'Política Comercial (Automático)';
                }
            }

            if (indicador) indicador.style.display = 'flex';
            if (txtAutorizador) {
                const autorizadorFinal = (selectAutorizado.value === 'Otro' && inputOtro && inputOtro.value)
                    ? inputOtro.value
                    : selectAutorizado.value;
                txtAutorizador.textContent = autorizadorFinal;
            }
        } else {
            if (!chkPolitica.dataset.manualCheck) {
                chkPolitica.checked = false;
            }
            if (indicador) indicador.style.display = 'none';
        }

        // Actualizar la previsualización en vivo del texto oficial y la escala
        actualizarPreviewPoliticaDescuento();
    }

    function actualizarPreviewPoliticaDescuento() {
        const chkPolitica = document.getElementById('chk-politica-descuento');
        const contenedor = document.getElementById('contenedor-preview-politica-descuento');
        const selectAutorizado = document.getElementById('select-descuento-autorizado');
        const inputOtro = document.getElementById('input-descuento-autorizado-otro');
        const previewAutorizador = document.getElementById('preview-autorizador-texto');
        const previewDescuento = document.getElementById('preview-descuento-monto');
        const previewRegla = document.getElementById('preview-regla-texto');
        const badgeEscala = document.getElementById('badge-escala-politica');
        const txtAutorizador = document.getElementById('txt-autorizador-descuento');
        const itemContenedor = document.getElementById('item-nota-politica-descuento');

        if (!chkPolitica || !contenedor) return;

        // Mostrar u ocultar la previsualización según esté seleccionada la política
        if (chkPolitica.checked) {
            contenedor.style.display = 'block';
            if (itemContenedor) {
                itemContenedor.style.borderColor = '#38bdf8';
                itemContenedor.style.background = '#f0f9ff';
            }
        } else {
            contenedor.style.display = 'none';
            if (itemContenedor) {
                itemContenedor.style.borderColor = '#cbd5e1';
                itemContenedor.style.background = '#f8fafc';
            }
            return;
        }

        // Resolver autorizador actual
        let autorizador = selectAutorizado ? selectAutorizado.value : 'Gerencia Administrativa';
        if (autorizador === 'Otro') {
            const otroVal = inputOtro ? inputOtro.value.trim() : '';
            autorizador = otroVal !== '' ? otroVal : 'Otro (Sin especificar)';
        }

        if (previewAutorizador) {
            previewAutorizador.textContent = autorizador;
        }
        if (txtAutorizador) {
            txtAutorizador.textContent = autorizador;
        }

        // Calcular porcentaje y escala normativa
        const subtotal = parseFloat(document.getElementById('input-subtotal')?.value || 0);
        const descuento = parseFloat(document.getElementById('input-descuento-final')?.value || 0);
        const tipoMoneda = parseInt(document.getElementById('input-tipo-moneda')?.value || 1);
        const simbolo = (tipoMoneda === 2) ? '$' : 'C$';
        const pct = (subtotal > 0) ? (descuento / subtotal) * 100 : 0;

        if (previewDescuento) {
            previewDescuento.textContent = `${simbolo} ${descuento.toLocaleString('es-NI', {minimumFractionDigits: 2, maximumFractionDigits: 2})} (${pct.toFixed(1)}%)`;
        }

        if (pct > 10.01) {
            if (previewRegla) {
                previewRegla.innerHTML = `<strong style="color: #b91c1c;">Requiere Gerencia General</strong> (Descuento > 10%)`;
            }
            if (badgeEscala) {
                badgeEscala.style.background = '#fee2e2';
                badgeEscala.style.borderColor = '#fca5a5';
                badgeEscala.style.color = '#991b1b';
                badgeEscala.innerHTML = '<i class="fa-solid fa-triangle-exclamation"></i> Escala > 10% (Gerencia General)';
            }
        } else if (pct > 5.01) {
            if (previewRegla) {
                previewRegla.innerHTML = `<strong style="color: #0369a1;">Aprobado por Gerencia Administrativa</strong> (5% a 10%)`;
            }
            if (badgeEscala) {
                badgeEscala.style.background = '#e0f2fe';
                badgeEscala.style.borderColor = '#bae6fd';
                badgeEscala.style.color = '#0369a1';
                badgeEscala.innerHTML = '<i class="fa-solid fa-shield-halved"></i> Escala 5% – 10% (Gerencia Adm.)';
            }
        } else if (pct > 0) {
            if (previewRegla) {
                previewRegla.innerHTML = `<strong style="color: #15803d;">Política Comercial Estándar</strong> (≤ 5% por compras > C$ 4,500)`;
            }
            if (badgeEscala) {
                badgeEscala.style.background = '#dcfce7';
                badgeEscala.style.borderColor = '#bbf7d0';
                badgeEscala.style.color = '#166534';
                badgeEscala.innerHTML = '<i class="fa-solid fa-check-circle"></i> Escala ≤ 5% (Comercial Automático)';
            }
        } else {
            if (previewRegla) {
                previewRegla.textContent = 'Sin descuento registrado en totales (0%)';
            }
            if (badgeEscala) {
                badgeEscala.style.background = '#f1f5f9';
                badgeEscala.style.borderColor = '#cbd5e1';
                badgeEscala.style.color = '#475569';
                badgeEscala.innerHTML = '<i class="fa-solid fa-circle-info"></i> Nota Informativa';
            }
        }
    }

    function normalizarTexto(txt) {
        if (!txt) return '';
        return txt.toLowerCase()
            .normalize("NFD").replace(/[\u0300-\u036f]/g, "") // Quitar acentos
            .replace(/[–—−-]/g, '-') // Normalizar guiones
            .replace(/\s+/g, ' ') // Normalizar espacios
            .trim();
    }

    function completarPrecio(input) {
        const fila = input.closest('tr');
        const valor = input.value.trim();
        const datalist = document.getElementById('productos-datalist');
        if (!datalist) return;
        
        const valorNorm = normalizarTexto(valor);
        
        // Intentar match exacto primero
        let opcion = Array.from(datalist.options).find(opt => {
            const valNorm = normalizarTexto(opt.value);
            const textNorm = normalizarTexto(opt.textContent);
            const labelNorm = normalizarTexto(opt.getAttribute('label') || '');
            const ensayoNorm = normalizarTexto(opt.getAttribute('data-ensayo-servicio') || '');
            return valNorm === valorNorm || textNorm === valorNorm || labelNorm === valorNorm || ensayoNorm === valorNorm;
        });
        
        // Si no hay match exacto, buscar si coincide parcialmente (ej: si escribe "CYCSA-PE-10")
        if (!opcion && valorNorm.length >= 4) {
            opcion = Array.from(datalist.options).find(opt => {
                const valNorm = normalizarTexto(opt.value);
                const textNorm = normalizarTexto(opt.textContent);
                const ensayoNorm = normalizarTexto(opt.getAttribute('data-ensayo-servicio') || '');
                return valNorm.includes(valorNorm) || textNorm.includes(valorNorm) || ensayoNorm.includes(valorNorm);
            });
        }
        
        const idInput = fila.querySelector('.prod-id-input');
        const condicionesInput = fila.querySelector('.spec-condiciones');
        const procedimientoInput = fila.querySelector('.spec-procedimiento');
        const unidadInput = fila.querySelector('.spec-unidad');
        const codigoInput = fila.querySelector('.spec-codigo');
        const normaInput = fila.querySelector('.spec-norma');
        const formatoInput = fila.querySelector('.spec-formato');
        const obsInput = fila.querySelector('.spec-obs');
        const badge = fila.querySelector('.badge-tipo-row');

        if (opcion) {
            const idProd = opcion.getAttribute('data-id') || '';
            if (idInput) idInput.value = idProd;
            
            const precio = parseFloat(opcion.getAttribute('data-precio')) || 0;
            const precioInput = fila.querySelector('.precio-input');
            precioInput.value = precio.toFixed(2);
            
            // Reemplazar la descripción con el nombre comercial o ensayo técnico seleccionado
            input.value = opcion.getAttribute('data-nombre') || opcion.getAttribute('data-ensayo-servicio') || opcion.value;
            
            // Auto-rellenar info técnica y condiciones
            const condiciones = opcion.getAttribute('data-condiciones') || '';
            const procedimiento = opcion.getAttribute('data-procedimiento') || '';
            const unidad = opcion.getAttribute('data-unidad') || 'Unidad';
            const codigo = opcion.getAttribute('data-codigo') || '';
            const norma = opcion.getAttribute('data-norma') || '';
            const formato = opcion.getAttribute('data-formato') || '';
            const obs = opcion.getAttribute('data-obs') || '';
            
            if (condicionesInput) condicionesInput.value = condiciones;
            if (procedimientoInput) procedimientoInput.value = procedimiento;
            if (unidadInput) unidadInput.value = unidad;
            if (codigoInput) codigoInput.value = codigo;
            if (normaInput) normaInput.value = norma;
            if (formatoInput) formatoInput.value = formato;
            if (obsInput) obsInput.value = obs;
            
            if (idProd) {
                input.setAttribute('readonly', 'readonly');
                input.style.backgroundColor = '#f1f5f9';
                input.style.color = '#1e293b';
                input.style.fontWeight = '600';
                input.style.cursor = 'not-allowed';
                input.style.borderColor = '#cbd5e1';
                if (badge) {
                    badge.style.background = '#e0f2fe';
                    badge.style.color = '#0369a1';
                    badge.innerHTML = '<i class="fa-solid fa-lock"></i> Catálogo (Bloqueado)';
                }
            } else {
                input.removeAttribute('readonly');
                input.style.backgroundColor = '#ffffff';
                input.style.color = 'inherit';
                input.style.fontWeight = 'normal';
                input.style.cursor = 'text';
                if (badge) {
                    badge.style.background = '#fef3c7';
                    badge.style.color = '#d97706';
                    badge.innerHTML = '<i class="fa-solid fa-pen-fancy"></i> Campo Libre';
                }
            }
            
            calcularFila(precioInput);
            if (typeof agregarServicioAlAnexoDesdeTabla === 'function') {
                agregarServicioAlAnexoDesdeTabla({
                    id_producto: idProd,
                    descripcion: input.value,
                    codigo: codigo,
                    norma: norma
                });
            }
        } else {
            if (idInput) idInput.value = '';
            input.removeAttribute('readonly');
            input.style.backgroundColor = '#ffffff';
            input.style.color = 'inherit';
            input.style.fontWeight = 'normal';
            input.style.cursor = 'text';
            
            // Cambiar el badge a Campo Libre
            if (badge) {
                badge.style.background = '#fef3c7';
                badge.style.color = '#d97706';
                badge.innerHTML = '<i class="fa-solid fa-pen-fancy"></i> Campo Libre';
            }
            if (valor !== '' && typeof agregarServicioAlAnexoDesdeTabla === 'function') {
                agregarServicioAlAnexoDesdeTabla({
                    id_producto: '',
                    descripcion: valor,
                    codigo: '',
                    norma: ''
                });
            }
        }
    }

    // --- FUNCIONALIDADES DEL MODAL PREMIUM ---
    function abrirModalCatalogo() {
        document.getElementById('modal-catalogo').style.display = 'flex';
        actualizarContadorModal();
        filtrarProductosModal();
        setTimeout(() => {
            const input = document.getElementById('modal-search-input');
            if (input) {
                input.focus();
                input.select();
            }
        }, 50);
    }

    function cerrarModalCatalogo() {
        document.getElementById('modal-catalogo').style.display = 'none';
        // Limpiar búsquedas
        document.getElementById('modal-search-input').value = '';
        document.getElementById('modal-filter-cat').value = '';
        filtrarProductosModal();
    }

    function limpiarBusquedaProductosModal() {
        const input = document.getElementById('modal-search-input');
        if (input) {
            input.value = '';
            input.focus();
        }
        filtrarProductosModal();
    }

    function filtrarProductosModal() {
        const inputEl = document.getElementById('modal-search-input');
        const queryRaw = inputEl ? inputEl.value : '';
        const catSelect = document.getElementById('modal-filter-cat');
        const cat = catSelect ? normalizarTextoBusqueda(catSelect.value) : '';
        const rows = document.querySelectorAll('#modal-tabla-productos tbody tr:not(#modal-no-results-row)');
        const noResultsRow = document.getElementById('modal-no-results-row');
        const counterEl = document.getElementById('modal-product-counter');
        const btnClear = document.getElementById('btn-clear-product-search');

        if (btnClear) {
            btnClear.style.display = queryRaw.trim().length > 0 ? 'inline-block' : 'none';
        }

        const queryNorm = normalizarTextoBusqueda(queryRaw);
        // Versión compacta: solo letras y números (ej: "pe-25" o "pe 25" -> "pe25", "astm d6938" -> "astmd6938")
        const queryCompact = queryNorm.replace(/[^a-z0-9]/g, '');
        
        // Tokens de búsqueda separados por espacios, guiones o cualquier signo
        const tokens = queryNorm
            .replace(/[-_/.,;:()+*]/g, ' ')
            .split(/\s+/)
            .filter(t => t.length > 0);

        let visibles = 0;

        rows.forEach(row => {
            if (!row._normText) {
                const raw = (row.getAttribute('data-text') || '') + ' ' + (row.innerText || '');
                const norm = normalizarTextoBusqueda(raw);
                row._normText = norm;
                row._spacedText = norm.replace(/[-_/.,;:()+*]/g, ' ');
                row._compactText = norm.replace(/[^a-z0-9]/g, '');
            }

            const rowCat = normalizarTextoBusqueda(row.getAttribute('data-cat') || '');
            const matchesCat = (cat === '' || rowCat === cat || rowCat.includes(cat));

            let matchesQuery = true;

            if (queryNorm !== '') {
                // 1. Coincidencia compacta directa (ej: "pe25", "pe-25", "d6938", "c39")
                const matchesCompact = (queryCompact.length >= 2 && row._compactText.includes(queryCompact));

                // 2. Coincidencia multi-token (todas las palabras buscadas deben encontrarse en el ensayo)
                const matchesAllTokens = tokens.length > 0 && tokens.every(token => {
                    const tokenCompact = token.replace(/[^a-z0-9]/g, '');
                    return row._spacedText.includes(token) || 
                           row._normText.includes(token) || 
                           (tokenCompact.length >= 2 && row._compactText.includes(tokenCompact));
                });

                matchesQuery = matchesCompact || matchesAllTokens;
            }

            if (matchesQuery && matchesCat) {
                row.style.display = '';
                visibles++;
            } else {
                row.style.display = 'none';
            }
        });

        if (noResultsRow) {
            noResultsRow.style.display = (visibles === 0) ? '' : 'none';
        }
        if (counterEl) {
            if (queryNorm !== '' || cat !== '') {
                counterEl.innerHTML = `<i class="fa-solid fa-filter" style="color:var(--cycsa-azul);"></i> Mostrando <strong>${visibles}</strong> de ${rows.length} ensayos`;
            } else {
                counterEl.innerHTML = `Mostrando todos los ensayos (<strong>${rows.length}</strong>)`;
            }
        }
    }

    function seleccionarTodosModal(masterCb) {
        const visibleCheckboxes = document.querySelectorAll('#modal-tabla-productos tbody tr:not([style*="display: none"]) .modal-prod-checkbox');
        visibleCheckboxes.forEach(cb => {
            cb.checked = masterCb.checked;
        });
        actualizarContadorModal();
    }

    function toggleFilaCheck(row, event) {
        // Si el usuario hace clic directo en el checkbox, no interferimos
        if (event.target.classList.contains('modal-prod-checkbox')) {
            actualizarContadorModal();
            return;
        }
        const cb = row.querySelector('.modal-prod-checkbox');
        if (cb) {
            cb.checked = !cb.checked;
            actualizarContadorModal();
        }
    }

    function actualizarFilasSeleccionadas() {
        const rows = document.querySelectorAll('#modal-tabla-productos tbody tr');
        rows.forEach(row => {
            const cb = row.querySelector('.modal-prod-checkbox');
            if (cb && cb.checked) {
                row.classList.add('selected-row');
            } else {
                row.classList.remove('selected-row');
            }
        });
    }

    function actualizarContadorModal() {
        const count = document.querySelectorAll('.modal-prod-checkbox:checked').length;
        document.getElementById('modal-btn-add').textContent = `Añadir Seleccionados (${count})`;
        actualizarFilasSeleccionadas();
    }

    function escapeHtml(text) {
        if (!text) return '';
        return text.toString()
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }

    function agregarFilaConDatos(descripcion, condiciones, procedimiento, unidad, precio, idProducto = '', codigo = '', norma = '', formato = '', obs = '', descAdicional = '') {
        const tbody = document.querySelector('#tabla-ensayos tbody');
        const isCatalogo = (idProducto !== '' && idProducto !== null && idProducto !== undefined);
        
        // Si solo hay una fila y está vacía, la sobrescribimos
        const filas = tbody.querySelectorAll('tr');
        if (filas.length === 1) {
            const idInput = filas[0].querySelector('.prod-id-input');
            const descInput = filas[0].querySelector('input[name="ensayo_desc[]"]');
            const condicionesInput = filas[0].querySelector('.spec-condiciones');
            const procedimientoInput = filas[0].querySelector('.spec-procedimiento');
            const unidadInput = filas[0].querySelector('.spec-unidad');
            const obsInput = filas[0].querySelector('.spec-obs');
            const precioInput = filas[0].querySelector('input[name="ensayo_precio[]"]');
            const codigoInput = filas[0].querySelector('.spec-codigo');
            const normaInput = filas[0].querySelector('.spec-norma');
            const formatoInput = filas[0].querySelector('.spec-formato');
            const descAdicionalInput = filas[0].querySelector('.spec-desc-adicional');
            const badge = filas[0].querySelector('.badge-tipo-row');

            if (descInput && descInput.value.trim() === "" && (parseFloat(precioInput.value) || 0) === 0) {
                if (idInput) idInput.value = idProducto;
                descInput.value = descripcion;
                if (condicionesInput) condicionesInput.value = condiciones;
                if (procedimientoInput) procedimientoInput.value = procedimiento;
                if (unidadInput) unidadInput.value = unidad || 'Unidad';
                precioInput.value = precio.toFixed(2);
                
                if (codigoInput) codigoInput.value = codigo;
                if (normaInput) normaInput.value = norma;
                if (formatoInput) formatoInput.value = formato;
                if (obsInput) obsInput.value = obs;
                if (descAdicionalInput) descAdicionalInput.value = descAdicional;
                
                if (isCatalogo) {
                    descInput.setAttribute('readonly', 'readonly');
                    descInput.style.backgroundColor = '#f1f5f9';
                    descInput.style.color = '#1e293b';
                    descInput.style.fontWeight = '600';
                    descInput.style.cursor = 'not-allowed';

                    if (badge) {
                        badge.style.background = '#e0f2fe';
                        badge.style.color = '#0369a1';
                        badge.innerHTML = '<i class="fa-solid fa-lock"></i> Catálogo (Bloqueado)';
                    }
                } else {
                    descInput.removeAttribute('readonly');
                    descInput.style.backgroundColor = '#ffffff';
                    descInput.style.color = 'inherit';
                    descInput.style.fontWeight = 'normal';
                    descInput.style.cursor = 'text';

                    if (badge) {
                        badge.style.background = '#fef3c7';
                        badge.style.color = '#d97706';
                        badge.innerHTML = '<i class="fa-solid fa-pen-fancy"></i> Campo Libre';
                    }
                }
                
                actualizarNumerosLinea();
                calcularFila(precioInput);
                if (typeof agregarServicioAlAnexoDesdeTabla === 'function') {
                    agregarServicioAlAnexoDesdeTabla({
                        id_producto: idProducto,
                        descripcion: descripcion,
                        codigo: codigo,
                        norma: norma
                    });
                }
                return;
            }
        }
        
        const nuevaFila = document.createElement('tr');
        nuevaFila.innerHTML = `
            <td style="text-align: center; vertical-align: middle; font-weight: 700; color: #0f172a;">
                <span class="linea-num">1</span>
            </td>
            <td>
                <input type="hidden" name="ensayo_codigo[]" class="form-control spec-codigo" value="${escapeHtml(codigo)}">
                <input type="hidden" name="ensayo_norma[]" class="form-control spec-norma" value="${escapeHtml(norma)}">
                <input type="hidden" name="ensayo_formato[]" class="form-control spec-formato" value="${escapeHtml(formato)}">
                <input type="hidden" name="ensayo_obs[]" class="form-control spec-obs" value="${escapeHtml(obs)}">
                <input type="hidden" name="ensayo_id_producto[]" value="${escapeHtml(idProducto.toString())}" class="prod-id-input">
                <input type="text" name="ensayo_desc[]" class="form-control spec-desc" required placeholder="Nombre comercial / Ensayo..." autocomplete="off" list="productos-datalist" onchange="completarPrecio(this)" value="${escapeHtml(descripcion)}" ${isCatalogo ? 'readonly style="background-color: #f1f5f9; color: #1e293b; font-weight: 600; cursor: not-allowed; border-color: #cbd5e1;"' : ''}>
                <div style="margin-top: 3px; font-size: 10px;">
                    <span class="badge-tipo-row" style="font-weight: bold; padding: 1px 4px; border-radius: 3px; background: ${isCatalogo ? '#e0f2fe' : '#fef3c7'}; color: ${isCatalogo ? '#0369a1' : '#d97706'}; transition: all 0.2s;">
                        ${isCatalogo ? '<i class="fa-solid fa-lock"></i> Catálogo (Bloqueado)' : '<i class="fa-solid fa-pen-fancy"></i> Campo Libre'}
                    </span>
                </div>
                <label style="display:block; margin-top:6px; margin-bottom:3px; font-size:10px; font-weight:700; color:#64748b; text-transform:uppercase; letter-spacing:0.3px;">Descripción adicional</label>
                <textarea name="ensayo_descripcion_adicional[]" class="form-control spec-desc-adicional" rows="3" placeholder="Descripción larga del ítem. Admite varias líneas." style="resize: vertical; min-height: 64px; font-size: 12px; white-space: pre-wrap; overflow-wrap: anywhere; word-wrap: break-word;">${escapeHtml(descAdicional)}</textarea>
            </td>
            <td>
                <textarea name="ensayo_condiciones[]" class="form-control spec-condiciones" rows="2" placeholder="Condiciones de muestra / empaque..." style="resize: vertical; font-size: 12px;">${escapeHtml(condiciones)}</textarea>
            </td>
            <td>
                <input type="text" name="ensayo_procedimiento[]" class="form-control spec-procedimiento" placeholder="CYCSA-PE / ASTM..." style="font-size: 12px; font-family: monospace;" value="${escapeHtml(procedimiento)}">
            </td>
            <td>
                <input type="text" name="ensayo_unidad[]" class="form-control spec-unidad" placeholder="Unidad" value="${escapeHtml(unidad || 'Unidad')}" style="font-size: 12.5px;">
            </td>
            <td><input type="text" inputmode="numeric" pattern="[0-9]+" autocomplete="off" name="ensayo_cant[]" class="form-control cant-input" min="1" value="1" required oninput="calcularFila(this)" style="text-align: center;"></td>
            <td><input type="text" inputmode="decimal" pattern="[0-9]+([.,][0-9]+)?" autocomplete="off" name="ensayo_precio[]" class="form-control precio-input" min="0" value="${precio.toFixed(2)}" required oninput="calcularFila(this)" style="text-align: right;"></td>
            <td style="vertical-align: middle; font-weight: 700; text-align: right; color: #0f172a;" class="subtotal-texto">${formatearMonto(precio)}</td>
            <td style="text-align: center; vertical-align: middle;">
                <button type="button" class="btn-remover" onclick="eliminarFila(this)"><i class="fa-solid fa-xmark"></i></button>
            </td>
        `;
        tbody.appendChild(nuevaFila);
        actualizarBotonesRemover();
        actualizarNumerosLinea();
        
        // Ejecutar los cálculos de fila
        const nuevoPrecioInput = nuevaFila.querySelector('.precio-input');
        calcularFila(nuevoPrecioInput);
        if (typeof agregarServicioAlAnexoDesdeTabla === 'function') {
            agregarServicioAlAnexoDesdeTabla({
                id_producto: idProducto,
                descripcion: descripcion,
                codigo: codigo,
                norma: norma
            });
        }
    }

    function agregarSeleccionados() {
        const checkboxes = document.querySelectorAll('.modal-prod-checkbox:checked');
        if (checkboxes.length === 0) {
            cerrarModalCatalogo();
            return;
        }
        
        checkboxes.forEach(cb => {
            const id = cb.getAttribute('data-id') || '';
            const nombre = cb.getAttribute('data-nombre') || '';
            const condiciones = cb.getAttribute('data-condiciones') || '';
            const procedimiento = cb.getAttribute('data-procedimiento') || '';
            const unidad = cb.getAttribute('data-unidad') || 'Unidad';
            const precio = parseFloat(cb.getAttribute('data-precio')) || 0;
            const codigo = cb.getAttribute('data-codigo') || '';
            const norma = cb.getAttribute('data-norma') || '';
            const formato = cb.getAttribute('data-formato') || '';
            const obs = cb.getAttribute('data-obs') || '';
            agregarFilaConDatos(nombre, condiciones, procedimiento, unidad, precio, id, codigo, norma, formato, obs);
            cb.checked = false; // reset
        });
        
        document.getElementById('modal-select-all').checked = false;
        actualizarContadorModal();
        cerrarModalCatalogo();
    }

    // Inicializar los cálculos al cargar
    document.addEventListener('DOMContentLoaded', () => {
        actualizarBotonesRemover();
        actualizarNumerosLinea();
        calcularTotalesGenerales();
    });
</script>

<!-- MODAL DE BÚSQUEDA Y SELECCIÓN DE ENSAYOS -->
<div class="modal-premium-bg" id="modal-catalogo" style="display:none;">
    <div class="modal-premium-content" style="max-width: 950px;">
        <div class="modal-header">
            <h4 class="modal-title"><i class="fa-solid fa-flask"></i> Buscar Ensayos y Servicios</h4>
            <button type="button" class="modal-close" onclick="cerrarModalCatalogo()">&times;</button>
        </div>
        <div class="modal-search-wrapper" style="display: flex; flex-direction: column; gap: 8px; margin-bottom: 15px;">
            <div style="display: flex; gap: 12px; align-items: center;">
                <div style="position: relative; flex: 1;">
                    <i class="fa-solid fa-magnifying-glass" style="position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 14px; pointer-events: none;"></i>
                    <input type="text" id="modal-search-input" class="form-control" placeholder="Escribe para buscar al instante: ej. 'pe 25', 'pe25', 'densimetro', 'astm 6938'..." style="padding-left: 38px; padding-right: 36px; height: 42px; font-size: 14px;" oninput="filtrarProductosModal()" autocomplete="off">
                    <button type="button" id="btn-clear-product-search" onclick="limpiarBusquedaProductosModal()" style="display: none; position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: none; border: none; color: #94a3b8; font-size: 18px; cursor: pointer; padding: 4px; line-height: 1;" title="Limpiar búsqueda">&times;</button>
                </div>
                <select id="modal-filter-cat" class="form-control" style="max-width: 250px; height: 42px;" onchange="filtrarProductosModal()">
                    <option value="">Todas las Matrices</option>
                    <?php foreach ($categorias as $cat): ?>
                        <option value="<?= htmlspecialchars($cat, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($cat, ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div id="modal-product-counter" style="font-size: 12px; color: #64748b; padding: 0 4px; display: flex; align-items: center; gap: 6px;">
                Mostrando todos los ensayos (<strong><?= count($productos) ?></strong>)
            </div>
        </div>
        <div class="modal-tabla-container">
            <table class="modal-tabla" id="modal-tabla-productos">
                <thead>
                    <tr>
                        <th style="width: 5%; text-align: center;"><input type="checkbox" id="modal-select-all" onchange="seleccionarTodosModal(this)"></th>
                        <th style="width: 44%;">Descripción / Nombre Comercial</th>
                        <th style="width: 27%;">Condiciones de Muestra</th>
                        <th style="width: 12%;">Procedimiento</th>
                        <th style="width: 12%; text-align: right;">Costo (C$)</th>
                    </tr>
                </thead>
                <tbody>
                    <tr id="modal-no-results-row" style="display: none;">
                        <td colspan="5" style="text-align: center; padding: 35px 20px; color: #64748b; background: #f8fafc;">
                            <i class="fa-solid fa-flask-vial" style="font-size: 32px; color: #cbd5e1; margin-bottom: 10px; display: block;"></i>
                            <div style="font-weight: 600; font-size: 14px; color: #334155; margin-bottom: 4px;">No se encontraron ensayos coincidentes</div>
                            <div style="font-size: 12px; color: #64748b;">Prueba buscando sin guiones, con números o palabras clave (ej: "pe 25", "densidad", "nuclear", "astm").</div>
                            <button type="button" class="btn-premium-azul" style="margin-top: 12px; font-size: 12px; padding: 6px 14px; display: inline-flex; align-items: center; gap: 6px;" onclick="limpiarBusquedaProductosModal()">
                                <i class="fa-solid fa-arrow-rotate-left"></i> Restablecer búsqueda
                            </button>
                        </td>
                    </tr>
                    <?php foreach ($productos as $prod): ?>
                        <?php 
                        $nom_comercial = !empty($prod['nombre_comercial']) ? trim($prod['nombre_comercial']) : trim($prod['ensayo_servicio']);
                        $ensayo_tecnico = trim($prod['ensayo_servicio']);
                        $procedimiento_val = !empty($prod['procedimiento_muestreo']) ? $prod['procedimiento_muestreo'] : ($prod['norma_astm'] ?? '');
                        $condiciones_val = $prod['condiciones_muestra'] ?? '';
                        $unidad_val = $prod['unidad_medida'] ?? 'Unidad';
                        
                        $codigo_opcion = $prod['codigo_servicio'] ?? '';
                        $formato_opcion = (!empty($prod['codigo_servicio']) && strpos($prod['codigo_servicio'], 'CYCSA-RT-') !== false) ? $prod['codigo_servicio'] : ($prod['formato_reporte'] ?? '');
                        $norma_astm_val = $prod['norma_astm'] ?? '';
                        $matriz_val = $prod['matriz_tipo'] ?? '';
                        
                        // Generar variantes con espacios y sin guiones para acelerar y asegurar coincidencia
                        $procedimiento_spaced = str_replace(['-', '_', '/', '.'], ' ', $procedimiento_val);
                        $codigo_spaced = str_replace(['-', '_', '/', '.'], ' ', $codigo_opcion);
                        $norma_spaced = str_replace(['-', '_', '/', '.'], ' ', $norma_astm_val);
                        
                        $busqueda_val = strtolower($nom_comercial . ' ' . $ensayo_tecnico . ' ' . $codigo_opcion . ' ' . $codigo_spaced . ' ' . $formato_opcion . ' ' . $norma_astm_val . ' ' . $norma_spaced . ' ' . $matriz_val . ' ' . $condiciones_val . ' ' . $procedimiento_val . ' ' . $procedimiento_spaced);
                        ?>
                        <tr style="cursor: pointer;" onclick="toggleFilaCheck(this, event)" data-text="<?= htmlspecialchars($busqueda_val, ENT_QUOTES, 'UTF-8') ?>" data-cat="<?= htmlspecialchars(strtolower($prod['matriz_tipo'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                            <td style="text-align: center;">
                                <input type="checkbox" class="modal-prod-checkbox" 
                                       data-id="<?= $prod['id'] ?>" 
                                       data-nombre="<?= htmlspecialchars($nom_comercial, ENT_QUOTES, 'UTF-8') ?>" 
                                       data-ensayo-servicio="<?= htmlspecialchars($ensayo_tecnico, ENT_QUOTES, 'UTF-8') ?>" 
                                       data-condiciones="<?= htmlspecialchars($condiciones_val, ENT_QUOTES, 'UTF-8') ?>" 
                                       data-procedimiento="<?= htmlspecialchars($procedimiento_val, ENT_QUOTES, 'UTF-8') ?>" 
                                       data-unidad="<?= htmlspecialchars($unidad_val, ENT_QUOTES, 'UTF-8') ?>" 
                                       data-precio="<?= $prod['precio'] ?>" 
                                       data-codigo="<?= htmlspecialchars($codigo_opcion, ENT_QUOTES, 'UTF-8') ?>" 
                                       data-norma="<?= htmlspecialchars($prod['norma_astm'] ?? '', ENT_QUOTES, 'UTF-8') ?>" 
                                       data-formato="<?= htmlspecialchars($formato_opcion, ENT_QUOTES, 'UTF-8') ?>" 
                                       data-obs="<?= htmlspecialchars($prod['observaciones'] ?? '', ENT_QUOTES, 'UTF-8') ?>" 
                                       onchange="actualizarContadorModal()">
                            </td>
                            <td>
                                <strong style="color: #0f172a; line-height: 1.3; font-size: 13px; display: block;"><?= htmlspecialchars($nom_comercial, ENT_QUOTES, 'UTF-8') ?></strong>
                                <?php if ($nom_comercial !== $ensayo_tecnico): ?>
                                    <div style="font-size: 11px; color: #64748b; margin-top: 2px;"><i class="fa-solid fa-microscope"></i> <?= htmlspecialchars($ensayo_tecnico, ENT_QUOTES, 'UTF-8') ?></div>
                                <?php endif; ?>
                                <span style="background: #e0f2fe; color: #0369a1; padding: 2px 6px; border-radius: 4px; font-size: 10.5px; font-weight: 600; display: inline-block; margin-top: 3px;"><?= htmlspecialchars($prod['matriz_tipo'] ?? 'Otros', ENT_QUOTES, 'UTF-8') ?></span>
                            </td>
                            <td style="font-size: 11px; color: #78350f; background: #fffbeb; padding: 6px 8px; border-radius: 4px;">
                                <?= !empty($condiciones_val) ? htmlspecialchars($condiciones_val, ENT_QUOTES, 'UTF-8') : '<em style="color:#94a3b8;">Sin condición especial</em>' ?>
                            </td>
                            <td style="font-size: 11.5px; font-family: monospace; color: #1e40af; font-weight: 600;">
                                <?= htmlspecialchars($procedimiento_val ?: 'N/A', ENT_QUOTES, 'UTF-8') ?>
                            </td>
                            <td style="text-align: right; font-weight: 800; color: #0f172a; white-space: nowrap;">
                                C$ <?= number_format($prod['precio'], 2, '.', ',') ?>
                                <span style="font-size: 10px; color: #64748b; display: block; font-weight: normal;">/ <?= htmlspecialchars($unidad_val, ENT_QUOTES, 'UTF-8') ?></span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="modal-footer">
            <button type="button" class="form-control" style="background: #f8f9fa; border: 1px solid #ddd; padding: 10px 20px; border-radius: 4px; color: #4a5568; font-size: 14px; font-weight: 600; width: auto; cursor: pointer;" onclick="cerrarModalCatalogo()">Cancelar</button>
            <button type="button" id="modal-btn-add" class="btn-premium-azul" style="padding: 10px 20px; font-size: 14px;" onclick="agregarSeleccionados()">Añadir Seleccionados (0)</button>
        </div>
    </div>
</div>

<!-- MODAL DE BÚSQUEDA Y SELECCIÓN DE CLIENTES -->
<div class="modal-premium-bg" id="modal-clientes" style="display:none;">
    <div class="modal-premium-content" style="max-width: 750px;">
        <div class="modal-header">
            <h4 class="modal-title"><i class="fa-solid fa-address-book"></i> Buscar y Seleccionar Cliente</h4>
            <button type="button" class="modal-close" onclick="cerrarModalClientes()">&times;</button>
        </div>
        <div class="modal-search-wrapper" style="position: relative;">
            <i class="fa-solid fa-magnifying-glass" style="position: absolute; left: 15px; top: 50%; transform: translateY(-50%); color: #94a3b8;"></i>
            <input type="text" id="modal-cliente-search-input" class="form-control" placeholder="Buscar por nombre, RUC, correo o teléfono..." style="padding-left: 40px;" oninput="filtrarClientesModal()">
        </div>
        <div class="modal-tabla-container" style="margin-top: 15px;">
            <table class="modal-tabla" id="modal-tabla-clientes">
                <thead>
                    <tr>
                        <th style="width: 50%;">Nombre / Razón Social</th>
                        <th style="width: 25%;">Identificación (RUC)</th>
                        <th style="width: 25%;">Contacto</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($clientes as $cli): ?>
                        <?php if (($cli['activo'] ?? 1) == 1): ?>
                            <?php 
                            $busqueda_val = strtolower($cli['nombre_razon_social'] . ' ' . ($cli['identificacion'] ?? '') . ' ' . ($cli['email'] ?? '') . ' ' . ($cli['telefono'] ?? ''));
                            ?>
                            <tr style="cursor: pointer;" data-cliente-id="<?= (int)$cli['id'] ?>" data-direccion="<?= htmlspecialchars($cli['direccion'] ?? '', ENT_QUOTES, 'UTF-8') ?>" onclick="seleccionarClienteDesdeModal(<?= $cli['id'] ?>, '<?= htmlspecialchars($cli['nombre_razon_social'], ENT_QUOTES, 'UTF-8') ?>', '<?= htmlspecialchars($cli['identificacion'] ?? 'Sin RUC', ENT_QUOTES, 'UTF-8') ?>', <?= (int)($cli['exonerado_impuestos'] ?? 0) ?>, <?= (int)($cli['descuento_automatico'] ?? 0) ?>, <?= (float)($cli['porcentaje_descuento'] ?? 0.00) ?>)" data-text="<?= htmlspecialchars($busqueda_val, ENT_QUOTES, 'UTF-8') ?>">
                                <td>
                                    <strong style="color: #2d3748;"><?= htmlspecialchars($cli['nombre_razon_social'], ENT_QUOTES, 'UTF-8') ?></strong>
                                </td>
                                <td style="font-family: monospace; font-weight: bold; color: #4a5568;">
                                    <?= htmlspecialchars($cli['identificacion'] ?? 'Sin RUC', ENT_QUOTES, 'UTF-8') ?>
                                </td>
                                <td style="font-size: 12px; color: #718096;">
                                    <?php if (!empty($cli['email'])): ?>
                                        <div><i class="fa-regular fa-envelope"></i> <?= htmlspecialchars($cli['email'], ENT_QUOTES, 'UTF-8') ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty($cli['telefono'])): ?>
                                        <div style="margin-top: 2px;"><i class="fa-solid fa-phone"></i> <?= htmlspecialchars($cli['telefono'], ENT_QUOTES, 'UTF-8') ?></div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="modal-footer">
            <button type="button" class="form-control" style="background: #f8f9fa; border: 1px solid #ddd; padding: 10px 20px; border-radius: 4px; color: #4a5568; font-size: 14px; font-weight: 600; width: auto; cursor: pointer;" onclick="cerrarModalClientes()">Cerrar</button>
        </div>
    </div>
</div>

<!-- MODAL DE SELECCIÓN DE CONDICIONES COMERCIALES (PAGO, TIEMPO ENTREGA, VIGENCIA) -->
<div class="modal-premium-bg" id="modal-condiciones" style="display:none;">
    <div class="modal-premium-content" style="max-width: 600px;">
        <div class="modal-header">
            <h4 class="modal-title" id="modal-condiciones-titulo"><i class="fa-solid fa-list-check"></i> Seleccionar Opción</h4>
            <button type="button" class="modal-close" onclick="cerrarModalCondiciones()">&times;</button>
        </div>
        
        <div style="padding: 20px;">
            <div class="modal-search-wrapper" style="position: relative; margin-bottom: 15px;">
                <i class="fa-solid fa-magnifying-glass" style="position: absolute; left: 15px; top: 50%; transform: translateY(-50%); color: #94a3b8;"></i>
                <input type="text" id="modal-condicion-search-input" class="form-control" placeholder="Buscar opción..." style="padding-left: 40px;" oninput="filtrarCondicionesModal()" autocomplete="off">
            </div>
            
            <div id="modal-condiciones-lista" style="max-height: 260px; overflow-y: auto; display: flex; flex-direction: column; gap: 8px; padding-right: 4px;">
                <!-- Lista interactiva -->
            </div>

            <div style="margin-top: 18px; padding-top: 15px; border-top: 1px dashed #cbd5e1;">
                <label style="font-size: 12.5px; font-weight: 600; color: #475569; margin-bottom: 6px; display: block;">
                    <i class="fa-solid fa-pen-to-square"></i> Escribir opción personalizada:
                </label>
                <div style="display: flex; gap: 10px;">
                    <input type="text" id="modal-condicion-custom-input" class="form-control" placeholder="Ej: Crédito 60 días..." autocomplete="off">
                    <button type="button" class="btn-premium-azul" style="padding: 8px 18px; white-space: nowrap; font-size: 13px; font-weight: 600;" onclick="aplicarCondicionCustom()">
                        <i class="fa-solid fa-check"></i> Usar esta
                    </button>
                </div>
            </div>
        </div>

        <div class="modal-footer" style="margin-top: 10px;">
            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="cerrarModalCondiciones()">Cancelar</button>
        </div>
    </div>
</div>
</div>

<script>
    let condicionTipoActual = '';
    const opcionesComerciales = {
        pago: <?= json_encode(array_values(array_filter(array_map(function($i){ return $i['valor'] ?? ''; }, $condiciones_pago ?? [])))) ?>,
        entrega: <?= json_encode(array_values(array_filter(array_map(function($i){ return $i['valor'] ?? ''; }, $tiempos_entrega ?? [])))) ?>,
        vigencia: <?= json_encode(array_values(array_filter(array_map(function($i){ return $i['valor'] ?? ''; }, $vigencias_oferta ?? [])))) ?>
    };

    const titulosCondiciones = {
        pago: '<i class="fa-solid fa-credit-card"></i> Seleccionar Condición de Pago',
        entrega: '<i class="fa-solid fa-clock"></i> Seleccionar Tiempo de Entrega',
        vigencia: '<i class="fa-solid fa-calendar-check"></i> Seleccionar Vigencia de la Oferta'
    };

    function abrirModalCondiciones(tipo) {
        condicionTipoActual = tipo;
        document.getElementById('modal-condiciones-titulo').innerHTML = titulosCondiciones[tipo] || 'Seleccionar Opción';
        document.getElementById('modal-condicion-search-input').value = '';
        document.getElementById('modal-condicion-custom-input').value = '';
        
        renderizarListaCondiciones(opcionesComerciales[tipo] || []);
        document.getElementById('modal-condiciones').style.display = 'flex';
        document.getElementById('modal-condicion-search-input').focus();
    }

    function cerrarModalCondiciones() {
        document.getElementById('modal-condiciones').style.display = 'none';
    }

    function renderizarListaCondiciones(lista) {
        const contenedor = document.getElementById('modal-condiciones-lista');
        contenedor.innerHTML = '';
        
        const targetId = 'input_' + (condicionTipoActual === 'pago' ? 'condicion_pago' : (condicionTipoActual === 'entrega' ? 'tiempo_entrega' : 'vigencia_oferta'));
        const valorActualInput = document.getElementById(targetId) ? document.getElementById(targetId).value : '';

        if (lista.length === 0) {
            contenedor.innerHTML = '<div style="text-align:center; padding: 15px; color:#94a3b8; font-size:13px;">No hay opciones predefinidas. Ingresa un valor personalizado abajo.</div>';
            return;
        }

        lista.forEach(item => {
            const div = document.createElement('div');
            const esSeleccionado = (item === valorActualInput);
            div.className = 'item-condicion-option';
            div.setAttribute('data-val', item.toLowerCase());
            div.style.cssText = `
                padding: 10px 14px;
                border-radius: 6px;
                border: 1px solid ${esSeleccionado ? 'var(--cycsa-azul)' : '#cbd5e1'};
                background: ${esSeleccionado ? '#eff6ff' : '#f8fafc'};
                cursor: pointer;
                display: flex;
                align-items: center;
                justify-content: space-between;
                font-size: 13.5px;
                font-weight: 500;
                color: #1e293b;
                transition: all 0.15s ease;
            `;
            
            div.onmouseover = function() { if(!esSeleccionado) this.style.background = '#f1f5f9'; };
            div.onmouseout = function() { if(!esSeleccionado) this.style.background = '#f8fafc'; };
            div.onclick = function() { seleccionarCondicion(item); };

            div.innerHTML = `
                <span>${escapeHtml(item)}</span>
                <i class="fa-solid fa-circle-check" style="color: ${esSeleccionado ? 'var(--cycsa-azul)' : '#cbd5e1'}; font-size: 16px;"></i>
            `;
            contenedor.appendChild(div);
        });
    }

    function filtrarCondicionesModal() {
        const q = document.getElementById('modal-condicion-search-input').value.toLowerCase().trim();
        const items = document.querySelectorAll('.item-condicion-option');
        items.forEach(it => {
            const val = it.getAttribute('data-val') || '';
            it.style.display = val.includes(q) ? 'flex' : 'none';
        });
    }

    function seleccionarCondicion(valor) {
        const targetId = 'input_' + (condicionTipoActual === 'pago' ? 'condicion_pago' : (condicionTipoActual === 'entrega' ? 'tiempo_entrega' : 'vigencia_oferta'));
        const inputEl = document.getElementById(targetId);
        if (inputEl) {
            inputEl.value = valor;
        }
        cerrarModalCondiciones();
    }

    function aplicarCondicionCustom() {
        const val = document.getElementById('modal-condicion-custom-input').value.trim();
        if (val !== '') {
            seleccionarCondicion(val);
        }
    }

    function agregarFilaContacto() {
        const tbody = document.querySelector('#tabla-contactos-seguimiento tbody');
        if (!tbody) return;
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td><input type="text" name="contacto_nombre[]" class="form-control" placeholder="Ej: Ing. Juan Pérez" autocomplete="off"></td>
            <td><input type="text" name="contacto_telefono[]" class="form-control" placeholder="Ej: +505 8888-9999" autocomplete="off"></td>
            <td><input type="email" name="contacto_correo[]" class="form-control" placeholder="Ej: contacto@empresa.com" autocomplete="off"></td>
            <td style="text-align: center; vertical-align: middle;">
                <button type="button" class="btn-remover" onclick="eliminarFilaContacto(this)" title="Eliminar contacto"><i class="fa-solid fa-xmark"></i></button>
            </td>
        `;
        tbody.appendChild(tr);
    }

    function eliminarFilaContacto(btn) {
        const tbody = document.querySelector('#tabla-contactos-seguimiento tbody');
        if (!tbody) return;
        const filas = tbody.querySelectorAll('tr');
        if (filas.length <= 1) {
            filas[0].querySelectorAll('input').forEach(inp => { inp.value = ''; });
            return;
        }
        const fila = btn.closest('tr');
        if (fila) fila.remove();
    }

    function calcularDiasPeriodoCotizacion(desdeFechasManual = false) {
        const durEl = document.getElementById('cot_duracion_meses');
        const fiEl = document.getElementById('cot_fecha_inicio_periodo');
        const ffEl = document.getElementById('cot_fecha_fin_periodo');
        const meses = Math.max(1, parseInt((durEl && durEl.value) ? durEl.value : '1', 10) || 1);
        if (desdeFechasManual && fiEl && ffEl && fiEl.value && ffEl.value) {
            const dtIni = new Date(fiEl.value + 'T00:00:00');
            const dtFin = new Date(ffEl.value + 'T00:00:00');
            if (!isNaN(dtIni.getTime()) && !isNaN(dtFin.getTime()) && dtFin > dtIni) {
                return Math.max(1, Math.round((dtFin.getTime() - dtIni.getTime()) / 86400000));
            }
        }
        return meses * 30;
    }

    function construirTextoLineaMensual(dias) {
        return `Servicio mensual de laboratorio in situ (${dias} días) para muestreo, ejecución de ensayos de suelos, concreto y emisión de informes de ensayos para el control de calidad, conforme al alcance de servicio establecido en la oferta.`;
    }

    function actualizarTextosServicioMensual(desdeFechasManual = false) {
        const dias = calcularDiasPeriodoCotizacion(desdeFechasManual);
        const durEl = document.getElementById('cot_duracion_meses');
        const meses = Math.max(1, parseInt((durEl && durEl.value) ? durEl.value : '1', 10) || 1);

        const txtAnx = document.querySelector('textarea[name="anexo_mensual[descripcion_servicio]"]');
        if (txtAnx && txtAnx.value) {
            txtAnx.value = txtAnx.value.replace(/\(\s*\d+\s*d[ií]as?\s*\)/i, `(${dias} días)`);
        }

        document.querySelectorAll('#tabla-ensayos tbody tr').forEach(tr => {
            const descInp = tr.querySelector('.spec-desc');
            if (!descInp) return;
            const esAutoMensual = tr.dataset.autoMensual === '1'
                || /servicio mensual de laboratorio in situ\s*\(\s*\d+\s*d[ií]as?\s*\)/i.test(descInp.value || '');
            if (esAutoMensual) {
                tr.dataset.autoMensual = '1';
                if (/\(\s*\d+\s*d[ií]as?\s*\)/i.test(descInp.value || '')) {
                    descInp.value = descInp.value.replace(/\(\s*\d+\s*d[ií]as?\s*\)/i, `(${dias} días)`);
                } else {
                    descInp.value = construirTextoLineaMensual(dias);
                }
                const cantInp = tr.querySelector('.cant-input');
                if (cantInp && !desdeFechasManual) {
                    cantInp.value = String(meses);
                    if (typeof calcularFila === 'function') calcularFila(cantInp);
                }
            }
        });
    }

    function aplicarLineaServicioMensual(forzarNueva = false) {
        const dias = calcularDiasPeriodoCotizacion(false);
        const durEl = document.getElementById('cot_duracion_meses');
        const meses = Math.max(1, parseInt((durEl && durEl.value) ? durEl.value : '1', 10) || 1);
        const tbody = document.querySelector('#tabla-ensayos tbody');
        if (!tbody) return;

        let targetRow = tbody.querySelector('tr[data-auto-mensual="1"]');
        if (!targetRow) {
            const primera = tbody.querySelector('tr');
            const primDesc = primera ? (primera.querySelector('.spec-desc')?.value || '').trim() : '';
            if (primera && (primDesc === '' || /servicio mensual de laboratorio in situ/i.test(primDesc))) {
                targetRow = primera;
            } else if (forzarNueva && typeof agregarFilaPersonalizada === 'function') {
                agregarFilaPersonalizada();
                targetRow = tbody.querySelector('tr:last-child');
            }
        }
        if (!targetRow) return;

        targetRow.dataset.autoMensual = '1';
        const prodIdInp = targetRow.querySelector('.prod-id-input');
        const descInp = targetRow.querySelector('.spec-desc');
        const condInp = targetRow.querySelector('.spec-condiciones');
        const procInp = targetRow.querySelector('.spec-procedimiento');
        const uniInp = targetRow.querySelector('.spec-unidad');
        const cantInp = targetRow.querySelector('.cant-input');
        const precioInp = targetRow.querySelector('.precio-input');
        const badge = targetRow.querySelector('.badge-tipo-row');

        if (prodIdInp) prodIdInp.value = '';
        if (descInp) {
            descInp.readOnly = false;
            descInp.style.backgroundColor = '';
            descInp.style.cursor = '';
            descInp.value = construirTextoLineaMensual(dias);
        }
        if (condInp && !condInp.value.trim()) condInp.value = 'Ver Anexo Técnico – Alcance Mensual';
        if (procInp && !procInp.value.trim()) procInp.value = 'ASTM / AASHTO';
        if (uniInp) uniInp.value = 'Mes';
        if (cantInp) cantInp.value = String(meses);
        if (precioInp) {
            precioInp.readOnly = false;
            precioInp.placeholder = 'Precio mensual...';
            if (typeof calcularFila === 'function') calcularFila(precioInp);
        }
        if (badge) {
            badge.style.background = '#e0e7ff';
            badge.style.color = '#1F3864';
            badge.innerHTML = '<i class="fa-solid fa-calendar-days"></i> Servicio Mensual (Precio Libre)';
        }
    }

    function togglePeriodoCotizacion(esMensual) {
        const box = document.getElementById('cot_periodo_campos');
        if (box) {
            box.style.display = esMensual ? 'grid' : 'none';
        }
        const anxBox = document.getElementById('cot_anexo_mensual_bloque');
        const btnMens = document.getElementById('btn-insertar-linea-mensual');
        if (anxBox) {
            anxBox.style.display = 'block';
        }
        if (typeof aplicarPlantillaAnexoSegunModalidad === 'function') {
            aplicarPlantillaAnexoSegunModalidad(!!esMensual);
        }
        if (btnMens) {
            btnMens.style.display = esMensual ? 'inline-block' : 'none';
        }
        if (esMensual) {
            recalcularFechaFinCotizacion(false);
            aplicarLineaServicioMensual(false);
            actualizarTextosServicioMensual(false);
        }
    }

    function recalcularFechaFinCotizacion(actualizarTextos = true) {
        const fiEl = document.getElementById('cot_fecha_inicio_periodo');
        const durEl = document.getElementById('cot_duracion_meses');
        const ffEl = document.getElementById('cot_fecha_fin_periodo');
        if (fiEl && durEl && ffEl && fiEl.value) {
            const meses = Math.max(1, parseInt(durEl.value || '1', 10) || 1);
            const dt = new Date(fiEl.value + 'T00:00:00');
            if (!isNaN(dt.getTime())) {
                dt.setMonth(dt.getMonth() + meses);
                ffEl.value = dt.toISOString().slice(0, 10);
            }
        }
        if (actualizarTextos) {
            actualizarTextosServicioMensual(false);
        }
    }

    (function initLimpiarCeroCosto() {
        const tabla = document.getElementById('tabla-ensayos');
        if (!tabla) return;
        tabla.addEventListener('focusin', function (e) {
            const inp = e.target;
            if (!inp || !inp.classList || !inp.classList.contains('precio-input') || inp.readOnly) return;
            const raw = (inp.value || '').trim().replace(',', '.');
            if (raw === '' || parseFloat(raw) === 0) {
                inp.value = '';
            }
        });
        tabla.addEventListener('focusout', function (e) {
            const inp = e.target;
            if (!inp || !inp.classList || !inp.classList.contains('precio-input') || inp.readOnly) return;
            if ((inp.value || '').trim() === '') {
                inp.value = '0.00';
                if (typeof calcularFila === 'function') calcularFila(inp);
            }
        });
    })();
</script>