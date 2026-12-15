<?php
// Vista para crear Orden de Servicio CYCSA-RG-FM-39 V1 (CYCSA ERP Premium Style)
?>
<link rel="stylesheet" href="/Cycsa/publico/css/cycsa-sobrio.css">
<link rel="stylesheet" href="/Cycsa/publico/css/ordenes-servicio-sobrio.css">
<style>
    .cycsa-card { background: white; border-radius: 12px; border: 1px solid #e2e8f0; box-shadow: 0 4px 15px rgba(0,0,0,0.03); padding: 25px; margin-bottom: 25px; }
    .cycsa-card-title { font-family: 'Outfit', sans-serif; font-size: 16px; font-weight: 700; color: var(--cycsa-azul); border-bottom: 2px solid #f1f5f9; padding-bottom: 12px; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; }
    
    .form-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
    .form-grid-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 20px; }
    .form-group-cycsa { margin-bottom: 15px; }
    .form-group-cycsa label { font-size: 12px; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: 0.5px; display: block; margin-bottom: 6px; }
    .form-control-cycsa { width: 100%; padding: 10px 14px; border: 1px solid #cbd5e1; border-radius: 6px; font-family: 'Inter', sans-serif; font-size: 13.5px; box-sizing: border-box; transition: all 0.2s; }
    .form-control-cycsa:focus { outline: none; border-color: var(--cycsa-azul); box-shadow: 0 0 0 3px rgba(16, 52, 135, 0.08); }
    .form-control-readonly { background-color: #f8fafc; font-weight: 600; color: #1e293b; }

    .tabla-cycsa { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 13.5px; background: white; border-radius: 8px; overflow: hidden; border: 1px solid #e2e8f0; }
    .tabla-cycsa th { background-color: #f8fafc; color: #475569; padding: 12px 16px; text-align: left; font-weight: 600; border-bottom: 2px solid #e2e8f0; text-transform: uppercase; font-size: 11px; }
    .tabla-cycsa td { padding: 12px 16px; border-bottom: 1px solid #f1f5f9; color: #1e293b; }

    .btn-cycsa { display: inline-flex; align-items: center; justify-content: center; gap: 8px; border: 1px solid transparent; padding: 10px 20px; border-radius: 6px; font-size: 14px; font-weight: 600; font-family: 'Inter', sans-serif; cursor: pointer; transition: all 0.2s; text-decoration: none; }
    .btn-cycsa-primary { background: var(--cycsa-azul); color: white; }
    .btn-cycsa-primary:hover { background: #0c2766; color: white; }
    .btn-cycsa-secondary { background: #f1f5f9; color: #475569; border-color: #cbd5e1; }
    .btn-cycsa-secondary:hover { background: #cbd5e1; color: #0f172a; }

    /* Estilo de la tarjeta de decisión */
    .bifurcacion-box { background: #f0f9ff; border: 2px solid #0284c7; border-radius: 12px; padding: 25px; margin-bottom: 30px; }
    .radio-option-card { background: white; border: 2px solid #cbd5e1; border-radius: 8px; padding: 16px 20px; cursor: pointer; display: flex; align-items: center; gap: 12px; font-weight: 700; font-size: 14.5px; transition: all 0.2s; }
    .radio-option-card:hover { border-color: var(--cycsa-azul); background: #f8fafc; }
    .radio-option-card.selected-no { border-color: #ef4444; background: #fff5f5; color: #991b1b; }
    .radio-option-card.selected-si { border-color: #10b981; background: #f0fdf4; color: #065f46; }
</style>

<div class="container-fluid px-0 py-0 cy-os-wrap" style="padding-bottom: 32px;">
    <a href="/Cycsa/publico/cotizaciones/detalle?id=<?= codificarId($cotizacion['id']) ?>" class="cy-back-link"><i class="fa-solid fa-arrow-left"></i> Volver a Cotización</a>
    <div class="cy-os-header">
        <div class="cy-os-header-left">
            <h1 class="cy-page-title">Generar Orden de Servicio</h1>
            <div class="cy-meta">Formato Oficial CYCSA-RG-FM-39 V1</div>
        </div>
    </div>

    <form action="/Cycsa/publico/ordenes-servicio/guardar" method="POST">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="id_cotizacion" value="<?= $cotizacion['id'] ?>">
        <input type="hidden" name="id_cliente" value="<?= $cotizacion['id_cliente'] ?>">
        <input type="hidden" name="cotizacion_version" value="<?= (int)($cotizacion['version'] ?? 1) ?>">

        <!-- DATOS PRINCIPALES DE LA O/S -->
        <div class="cycsa-card">
            <div class="cycsa-card-title">
                <i class="fa-solid fa-circle-info"></i> 1. Encabezado de la Orden de Servicio
            </div>
            
            <div class="form-grid-3">
                <div class="form-group-cycsa">
                    <label>Doc. Número (Código O/S):</label>
                    <input type="text" name="codigo_os" class="form-control-cycsa form-control-readonly" value="<?= htmlspecialchars($codigo_os) ?>" readonly style="color: var(--cycsa-azul);">
                </div>
                <div class="form-group-cycsa">
                    <label>Fecha de Emisión:</label>
                    <input type="date" name="fecha_emision" class="form-control-cycsa" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="form-group-cycsa">
                    <label>Cotización Origen:</label>
                    <input type="text" class="form-control-cycsa form-control-readonly" value="<?= htmlspecialchars($cotizacion['codigo']) ?> (v<?= $cotizacion['version'] ?>)" readonly>
                </div>
            </div>

            <?php
            $idClienteFacturaActual = (int)($cotizacion['id_cliente_factura'] ?? $cotizacion['id_cliente'] ?? 0);
            $idClienteInformeActual = (int)($cotizacion['id_cliente_informe'] ?? $cotizacion['id_cliente'] ?? 0);
            $listaClientes = $clientes ?? [];
            ?>
            <div class="form-grid-2">
                <div class="form-group-cycsa">
                    <label style="font-weight: 700; color: #103487;">
                        <i class="fa-solid fa-file-invoice-dollar"></i> Cliente que Paga (Facturación / CxC):
                    </label>
                    <?php if (!empty($listaClientes)): ?>
                        <select name="id_cliente_factura" class="form-control-cycsa" style="font-weight: 600;">
                            <?php foreach ($listaClientes as $c): ?>
                                <option value="<?= $c['id'] ?>" <?= ((int)$c['id'] === $idClienteFacturaActual) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($c['nombre_razon_social']) ?> (<?= htmlspecialchars($c['numero_ruc'] ?? 'S/R') ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php else: ?>
                        <input type="hidden" name="id_cliente_factura" value="<?= $idClienteFacturaActual ?>">
                        <input type="text" class="form-control-cycsa form-control-readonly" value="<?= htmlspecialchars($cotizacion['cliente_nombre']) ?>" readonly>
                    <?php endif; ?>
                </div>
                <div class="form-group-cycsa">
                    <label style="font-weight: 700; color: #047857;">
                        <i class="fa-solid fa-flask-vial"></i> Cliente del Informe (Destinatario Técnico / ISO 17025):
                    </label>
                    <?php if (!empty($listaClientes)): ?>
                        <select name="id_cliente_informe" class="form-control-cycsa" style="font-weight: 600;">
                            <?php foreach ($listaClientes as $c): ?>
                                <option value="<?= $c['id'] ?>" <?= ((int)$c['id'] === $idClienteInformeActual) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($c['nombre_razon_social']) ?> (<?= htmlspecialchars($c['numero_ruc'] ?? 'S/R') ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php else: ?>
                        <input type="hidden" name="id_cliente_informe" value="<?= $idClienteInformeActual ?>">
                        <input type="text" class="form-control-cycsa form-control-readonly" value="<?= htmlspecialchars($cotizacion['cliente_nombre']) ?>" readonly>
                    <?php endif; ?>
                </div>
            </div>

            <?php
            $cotEsMensualOs = !empty($cotizacion['es_mensual']) && (int)$cotizacion['es_mensual'] === 1;
            $cotDuracionOs = !empty($cotizacion['duracion_meses']) ? max(1, (int)$cotizacion['duracion_meses']) : 3;
            $cotFechaIniOs = !empty($cotizacion['fecha_inicio_periodo']) ? (string)$cotizacion['fecha_inicio_periodo'] : date('Y-m-d');
            $cotFechaFinOs = !empty($cotizacion['fecha_fin_periodo'])
                ? (string)$cotizacion['fecha_fin_periodo']
                : date('Y-m-d', strtotime("+{$cotDuracionOs} months", strtotime($cotFechaIniOs)));
            $cotPeriodicidadOs = !empty($cotizacion['periodicidad']) ? (string)$cotizacion['periodicidad'] : 'Mensual';
            ?>
            <div class="form-grid-3">
                <div class="form-group-cycsa">
                    <label>Atención a (Contacto Principal):</label>
                    <input type="text" name="atencion_a" class="form-control-cycsa" value="<?= htmlspecialchars($cotizacion['atencion_a'] ?? '') ?>" required>
                </div>
                <div class="form-group-cycsa">
                    <label>Forma de Pago:</label>
                    <input type="text" name="forma_pago" class="form-control-cycsa" value="<?= htmlspecialchars($cotizacion['condicion_pago'] ?? 'Pago contra entrega') ?>">
                </div>
                <div class="form-group-cycsa">
                    <label>Modalidad de Contrato / Servicio:</label>
                    <select name="tipo_contrato" id="select_tipo_contrato_os" class="form-control-cycsa" style="font-weight: 600;">
                        <option value="Puntual" <?= !$cotEsMensualOs ? 'selected' : '' ?>>Puntual (Un solo evento/entrega)</option>
                        <option value="Marco" <?= $cotEsMensualOs ? 'selected' : '' ?>>Marco / Contrato Activo (Meses, entregas continuas)</option>
                    </select>
                </div>
            </div>

                        <!-- SECCIÓN MULTI-MES (Heredada desde Cotización) -->
            <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 15px 18px; margin-bottom: 18px;">
                <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px;">
                    <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-weight: 700; color: #1e293b; font-size: 14px; margin: 0;">
                        <input type="checkbox" name="es_multimes" id="chk_es_multimes" value="1" <?= $cotEsMensualOs ? 'checked' : '' ?> onchange="toggleMultiMes(this.checked)" style="width: 18px; height: 18px; accent-color: var(--cycsa-azul); cursor: pointer;">
                        <span><i class="fa-solid fa-repeat" style="color: var(--cycsa-azul);"></i> Contrato Multi-mes / Período Habilitado<?= $cotEsMensualOs ? ' (Definido en Cotización)' : '' ?></span>
                    </label>
                    <span id="multimes_badge" style="display: <?= $cotEsMensualOs ? 'inline-block' : 'none' ?>; background: #e0e7ff; color: #3730a3; font-size: 11.5px; font-weight: 700; padding: 3px 9px; border-radius: 6px; border: 1px solid #c7d2fe;">
                        <i class="fa-solid fa-check"></i> Activo
                    </span>
                </div>
                <div id="seccion_multimes_campos" style="display: <?= $cotEsMensualOs ? 'grid' : 'none' ?>; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 15px; margin-top: 12px; padding-top: 12px; border-top: 1px dashed #cbd5e1;">
                    <div class="form-group-cycsa" style="margin-bottom: 0;">
                        <label>Duración (Meses):</label>
                        <input type="number" name="duracion_meses" id="duracion_meses" min="1" max="120" value="<?= $cotDuracionOs ?>" onchange="recalcularFechaFinDesdeMeses()" class="form-control-cycsa">
                    </div>
                    <div class="form-group-cycsa" style="margin-bottom: 0;">
                        <label>Fecha de Inicio del Contrato:</label>
                        <input type="date" name="fecha_inicio" id="fecha_inicio" class="form-control-cycsa" onchange="recalcularFechaFinDesdeMeses()" value="<?= htmlspecialchars($cotFechaIniOs, ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="form-group-cycsa" style="margin-bottom: 0;">
                        <label>Fecha de Finalización:</label>
                        <input type="date" name="fecha_fin" id="fecha_fin" class="form-control-cycsa" value="<?= htmlspecialchars($cotFechaFinOs, ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="form-group-cycsa" style="margin-bottom: 0;">
                        <label>Periodicidad de Entregas:</label>
                        <select name="periodicidad" id="periodicidad" class="form-control-cycsa" style="font-weight: 600;">
                            <?php foreach (['Mensual', 'Quincenal', 'Bimestral', 'Trimestral', 'Semestral'] as $optPerOs): ?>
                                <option value="<?= $optPerOs ?>" <?= $cotPeriodicidadOs === $optPerOs ? 'selected' : '' ?>><?= $optPerOs ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
            <div class="form-grid-2">
                <div class="form-group-cycsa">
                    <label>Dirección del Cliente:</label>
                    <input type="text" name="direccion_cliente" class="form-control-cycsa" value="<?= htmlspecialchars((string)($cotizacion['direccion_cliente'] ?? ($cotizacion['cliente_direccion'] ?? '')), ENT_QUOTES, 'UTF-8') ?>" placeholder="Dirección fiscal o domicilio del cliente">
                </div>
                <div class="form-group-cycsa">
                    <label>Ubicación del Proyecto:</label>
                    <input type="text" name="ubicacion_proyecto" class="form-control-cycsa" value="<?= htmlspecialchars((string)($cotizacion['direccion_proyecto'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="Ej. Corinto, Managua, León...">
                </div>
            </div>

            <div class="form-group-cycsa">
                <label>Proyecto:</label>
                <textarea name="nombre_proyecto" class="form-control-cycsa" rows="2" required><?= htmlspecialchars($cotizacion['nombre_proyecto'] ?? '') ?></textarea>
            </div>

            <div class="form-grid-2">
                <div class="form-group-cycsa" style="margin-bottom: 0;">
                    <label>Solicitud / Autorización del Cliente (Ref.):</label>
                    <input type="text" name="doc_solicitud_cliente" class="form-control-cycsa" placeholder="Ej. Correo de aprobación / OC del cliente">
                </div>
                <div class="form-group-cycsa" style="margin-bottom: 0;">
                    <label>Otros Anexos / Registros Técnicos:</label>
                    <input type="text" name="doc_otros_anexos" class="form-control-cycsa" placeholder="Ej. Planos, especificaciones, anexo técnico">
                </div>
            </div>
        </div>

        <?php
        $contactosInitOs = [];
        if (!empty($cotizacion['contactos'])) {
            $decC = json_decode((string)$cotizacion['contactos'], true);
            if (is_array($decC)) {
                foreach ($decC as $cc) {
                    if (is_array($cc)) {
                        $contactosInitOs[] = [
                            'nombre' => (string)($cc['nombre'] ?? ''),
                            'telefono' => (string)($cc['telefono'] ?? ''),
                            'correo' => (string)($cc['correo'] ?? ($cc['email'] ?? '')),
                        ];
                    } elseif (is_string($cc) && trim($cc) !== '') {
                        $contactosInitOs[] = ['nombre' => trim($cc), 'telefono' => '', 'correo' => ''];
                    }
                }
            } else {
                foreach (array_filter(array_map('trim', preg_split('/\r?\n/', (string)$cotizacion['contactos']) ?: [])) as $lnC) {
                    $pC = array_map('trim', explode('|', $lnC));
                    $contactosInitOs[] = ['nombre' => $pC[0] ?? $lnC, 'telefono' => $pC[1] ?? '', 'correo' => $pC[2] ?? ''];
                }
            }
        }
        if (empty($contactosInitOs)) {
            $contactosInitOs[] = [
                'nombre' => (string)($cotizacion['atencion_a'] ?? ''),
                'telefono' => (string)($cotizacion['cliente_tel'] ?? ''),
                'correo' => (string)($cotizacion['cliente_email'] ?? ''),
            ];
        }
        ?>
        <!-- CONTACTOS DEL CLIENTE -->
        <div class="cycsa-card">
            <div class="cycsa-card-title" style="justify-content: space-between;">
                <span><i class="fa-solid fa-address-book"></i> Contactos del Cliente</span>
                <button type="button" class="btn-cycsa btn-cycsa-secondary" style="min-height: 32px; padding: 4px 12px; font-size: 12.5px;" onclick="agregarContactoOs()">
                    + Agregar contacto
                </button>
            </div>
            <table class="tabla-cycsa" id="tabla-contactos-os">
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th style="width: 24%;">Teléfono</th>
                        <th style="width: 34%;">Correo electrónico</th>
                        <th style="width: 60px; text-align: center;"></th>
                    </tr>
                </thead>
                <tbody id="tbody-contactos-os">
                    <?php foreach ($contactosInitOs as $cRow): ?>
                    <tr>
                        <td><input type="text" name="contacto_nombre[]" class="form-control-cycsa" value="<?= htmlspecialchars($cRow['nombre'], ENT_QUOTES, 'UTF-8') ?>" placeholder="Nombre completo"></td>
                        <td><input type="text" name="contacto_telefono[]" class="form-control-cycsa" value="<?= htmlspecialchars($cRow['telefono'], ENT_QUOTES, 'UTF-8') ?>" placeholder="Ej. 8888-8888"></td>
                        <td><input type="email" name="contacto_correo[]" class="form-control-cycsa" value="<?= htmlspecialchars($cRow['correo'], ENT_QUOTES, 'UTF-8') ?>" placeholder="correo@empresa.com"></td>
                        <td style="text-align: center;"><button type="button" class="btn-cycsa btn-cycsa-danger" style="min-height: 32px; padding: 4px 10px;" onclick="this.closest('tr').remove()" title="Quitar">&times;</button></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- TABLA DE ENSAYOS INCLUIDOS -->
        <div class="cycsa-card">
            <div class="cycsa-card-title">
                <i class="fa-solid fa-vial"></i> 2. Detalle de Servicios Contratados
            </div>
            
            <table class="tabla-cycsa">
                <thead>
                    <tr>
                        <th style="width: 65px; text-align: center;">Línea</th>
                        <th>Descripción del servicio</th>
                        <th style="width: 180px;">Método de ensayo</th>
                        <th style="width: 120px; text-align: center;">Unidad de medida</th>
                        <th style="width: 90px; text-align: center;">Cant.</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($detalles)): ?>
                        <?php $esMensCrearOs = !empty($cotizacion['es_mensual']) && (int)$cotizacion['es_mensual'] === 1; ?>
                        <?php foreach ($detalles as $index => $det):
                            $esIlimCrearOs = function_exists('esDetalleCantidadIlimitada')
                                ? esDetalleCantidadIlimitada($det, $esMensCrearOs)
                                : ($esMensCrearOs || (!empty($det['es_incluido_anexo_mensual']) && (int)$det['es_incluido_anexo_mensual'] === 1));
                            $cantCleanCrearOs = function_exists('formatearCantidadDetalleLimpia')
                                ? formatearCantidadDetalleLimpia($det['cantidad'] ?? 1)
                                : number_format((float)($det['cantidad'] ?? 1), 1);
                        ?>
                            <tr>
                                <td style="text-align: center; font-weight: 700; color: #64748b;"><?= $index + 1 ?></td>
                                <td><?= htmlspecialchars($det['descripcion_ensayo'] ?? $det['nombre_ensayo'] ?? '') ?></td>
                                <td style="font-size: 12.5px; color: #334155;"><?= htmlspecialchars((string)(!empty($det['procedimiento']) ? $det['procedimiento'] : (!empty($det['norma_astm']) ? $det['norma_astm'] : 'Pendiente de verificar'))) ?></td>
                                <td style="text-align: center; font-size: 12.5px;"><?= htmlspecialchars((string)($det['unidad_medida'] ?? 'Unidad')) ?></td>
                                <td style="text-align: center; font-weight: 700; color: #0f172a;">
                                    <?php if ($esIlimCrearOs): ?>
                                        <span title="Cantidad ilimitada (Servicio Mensual)" style="font-size: 16px; color: #1F3864;">&infin;</span>
                                    <?php else: ?>
                                        <?= htmlspecialchars($cantCleanCrearOs, ENT_QUOTES, 'UTF-8') ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" style="text-align: center; color: #64748b; padding: 20px;">No hay ensayos registrados en la cotización.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- BIFURCACIÓN DE DECISIÓN (PASO 2) -->
        <div class="bifurcacion-box">
            <h3 style="margin: 0 0 10px 0; font-family: 'Outfit', sans-serif; font-size: 18px; color: #0369a1; display: flex; align-items: center; gap: 10px;">
                <i class="fa-solid fa-route"></i> 3. Decisión de Logística (Bifurcación del Flujo)
            </h3>
            <p style="color: #475569; font-size: 13.5px; margin-bottom: 20px;">
                Defina si el laboratorio requiere enviar técnicos a realizar la toma o recolección de muestras en campo.
            </p>

            <label style="font-size: 14px; font-weight: 700; color: #0f172a; display: block; margin-bottom: 12px;">
                ¿Se requiere muestreo en campo?
            </label>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                <label class="radio-option-card selected-no" id="lbl-no">
                    <input type="radio" name="requiere_muestreo" value="0" checked onchange="actualizarBifurcacion(0)">
                    <i class="fa-solid fa-flask" style="font-size: 18px;"></i>
                    <div>
                        <div>NO (El cliente trae las muestras)</div>
                        <div style="font-weight: 400; font-size: 12px; opacity: 0.8; margin-top: 2px;">Redirige a la Hoja de Servicio inmediatamente</div>
                    </div>
                </label>

                <label class="radio-option-card" id="lbl-si">
                    <input type="radio" name="requiere_muestreo" value="1" onchange="actualizarBifurcacion(1)">
                    <i class="fa-solid fa-truck-pickup" style="font-size: 18px;"></i>
                    <div>
                        <div>SÍ (Requiere salida de campo)</div>
                        <div style="font-weight: 400; font-size: 12px; opacity: 0.8; margin-top: 2px;">Redirige a la vista de Programación de Muestreo</div>
                    </div>
                </label>
            </div>
        </div>

        <div class="cy-os-form-footer">
            <a href="/Cycsa/publico/cotizaciones/detalle?id=<?= codificarId($cotizacion['id']) ?>" class="btn-cycsa btn-cycsa-secondary">
                Cancelar
            </a>
            <button type="submit" class="btn-cycsa btn-cycsa-primary">
                Guardar Orden de Servicio y Continuar
            </button>
        </div>
    </form>
</div>

<script>
    function recalcularFechaFinDesdeMeses() {
        const fi = document.getElementById('fecha_inicio')?.value;
        const m = parseInt(document.getElementById('duracion_meses')?.value || '3', 10) || 3;
        const ffEl = document.getElementById('fecha_fin');
        if (fi && ffEl) {
            const d = new Date(fi + 'T00:00:00');
            if (!isNaN(d.getTime())) {
                d.setMonth(d.getMonth() + m);
                ffEl.value = d.toISOString().slice(0, 10);
            }
        }
    }

    function toggleMultiMes(activo) {
        const contenedor = document.getElementById('seccion_multimes_campos');
        const badge = document.getElementById('multimes_badge');
        if (activo) {
            contenedor.style.display = 'grid';
            if (badge) badge.style.display = 'inline-block';
        } else {
            contenedor.style.display = 'none';
            if (badge) badge.style.display = 'none';
        }
    }

    function agregarContactoOs() {
        const tbody = document.getElementById('tbody-contactos-os');
        if (!tbody) return;
        const tr = document.createElement('tr');
        tr.innerHTML = '<td><input type="text" name="contacto_nombre[]" class="form-control-cycsa" placeholder="Nombre completo"></td>'
            + '<td><input type="text" name="contacto_telefono[]" class="form-control-cycsa" placeholder="Ej. 8888-8888"></td>'
            + '<td><input type="email" name="contacto_correo[]" class="form-control-cycsa" placeholder="correo@empresa.com"></td>'
            + '<td style="text-align:center;"><button type="button" class="btn-cycsa btn-cycsa-danger" style="min-height:32px; padding:4px 10px;" onclick="this.closest(\'tr\').remove()" title="Quitar">&times;</button></td>';
        tbody.appendChild(tr);
    }

    function actualizarBifurcacion(val) {
        const lblNo = document.getElementById('lbl-no');
        const lblSi = document.getElementById('lbl-si');
        if (val === 1) {
            lblSi.className = 'radio-option-card selected-si';
            lblNo.className = 'radio-option-card';
        } else {
            lblNo.className = 'radio-option-card selected-no';
            lblSi.className = 'radio-option-card';
        }
    }
</script>
