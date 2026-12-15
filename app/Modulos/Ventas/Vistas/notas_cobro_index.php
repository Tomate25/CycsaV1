<style>
    .ndc-wrap { max-width: 1500px; margin: 0 auto; }
    .ndc-head { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:18px; }
    .ndc-card { background:#fff; border:1px solid #e2e8f0; border-radius:12px; padding:18px; margin-bottom:18px; }
    .ndc-table { width:100%; border-collapse:collapse; font-size:12.5px; }
    .ndc-table th { background:#f8fafc; color:#475569; font-size:11px; text-transform:uppercase; padding:10px 12px; border-bottom:1px solid #e2e8f0; text-align:left; }
    .ndc-table td { padding:11px 12px; border-bottom:1px solid #f1f5f9; vertical-align:middle; }
    .ndc-badge { display:inline-block; padding:3px 9px; border-radius:999px; font-size:11px; font-weight:700; }
    .ndc-abierta { background:#fef3c7; color:#92400e; border:1px solid #fde68a; }
    .ndc-facturada { background:#dcfce7; color:#166534; border:1px solid #bbf7d0; }
    .ndc-anulada { background:#fee2e2; color:#991b1b; border:1px solid #fecaca; }
</style>

<div class="ndc-wrap">
    <div class="ndc-head">
        <div>
            <h2 style="margin:0;color:#1F3864;font-family:'Outfit';"><i class="fa-solid fa-file-invoice-dollar"></i> Notas de Cobro (Prefacturas sin Asiento Contable)</h2>
            <p style="margin:4px 0 0;color:#64748b;font-size:13px;">Gestión de prefacturas mensuales y exoneradas (#AAAAMMNNN) con conversión directa a Factura Oficial.</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <a href="/Cycsa/publico/ventas" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-arrow-left"></i> Volver a Ventas</a>
            <a href="/Cycsa/publico/contabilidad/cartera" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-table-list"></i> Informe de Cartera</a>
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalNuevaNotaCobro"><i class="fa-solid fa-plus"></i> Nueva Nota de Cobro</button>
        </div>
    </div>

    <?php if (!empty($exito)): ?><div class="alert alert-success"><?= htmlspecialchars($exito) ?></div><?php endif; ?>
    <?php if (!empty($error)): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <div class="ndc-card" style="padding:0;overflow-x:auto;">
        <table class="ndc-table">
            <thead>
                <tr>
                    <th>N° Nota</th>
                    <th>Cliente / O/S</th>
                    <th>Período</th>
                    <th>Emisión / Límite</th>
                    <th style="text-align:right;">Total (C$)</th>
                    <th>Estado</th>
                    <th style="text-align:right;">Acciones</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($notas as $n): ?>
                <tr>
                    <td><strong style="font-family:monospace;color:#1F3864;">#<?= htmlspecialchars($n['numero']) ?></strong><?php if (!empty($n['exonerada'])): ?><br><span class="badge bg-info text-dark">Exonerada</span><?php endif; ?></td>
                    <td><strong><?= htmlspecialchars($n['cliente_nombre']) ?></strong><br><small class="text-muted"><?= htmlspecialchars($n['codigo_os'] ?? 'Sin O/S') ?></small></td>
                    <td><?= !empty($n['periodo_desde']) ? (date('d/m/Y', strtotime($n['periodo_desde'])) . ' – ' . date('d/m/Y', strtotime($n['periodo_hasta'] ?: $n['periodo_desde']))) : 'Puntual' ?></td>
                    <td><?= date('d/m/Y', strtotime($n['fecha_emision'])) ?><br><small class="text-muted">Límite: <?= !empty($n['fecha_limite']) ? date('d/m/Y', strtotime($n['fecha_limite'])) : '-' ?></small></td>
                    <td style="text-align:right;font-weight:700;">C$ <?= number_format((float)$n['total'], 2) ?></td>
                    <td>
                        <span class="ndc-badge ndc-<?= htmlspecialchars($n['estado']) ?>"><?= ucfirst($n['estado']) ?></span>
                        <?php if (!empty($n['factura_codigo'])): ?>
                            <div style="font-size:11px;color:#166534;font-family:monospace;margin-top:2px;">Fac: <?= htmlspecialchars($n['factura_codigo']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td style="text-align:right;white-space:nowrap;">
                        <a class="btn btn-outline-secondary btn-sm" target="_blank" href="/Cycsa/publico/ventas/notas-cobro/imprimir?id=<?= (int)$n['id'] ?>"><i class="fa-solid fa-print"></i> PDF</a>
                        <?php if ($n['estado'] === 'abierta'): ?>
                            <button type="button" class="btn btn-primary btn-sm" onclick='abrirModalFacturarNota(<?= json_encode(['id'=>(int)$n['id'], 'numero'=>$n['numero'], 'cliente'=>$n['cliente_nombre'], 'total'=>(float)$n['total']], JSON_HEX_APOS|JSON_HEX_QUOT) ?>)'>
                                <i class="fa-solid fa-file-invoice"></i> Facturar nota
                            </button>
                        <?php elseif (!empty($n['id_factura_generada'])): ?>
                            <a class="btn btn-outline-success btn-sm" target="_blank" href="/Cycsa/publico/ventas/imprimir-factura?id_factura=<?= (int)$n['id_factura_generada'] ?>"><i class="fa-solid fa-receipt"></i> Ver Factura</a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($notas)): ?>
                <tr><td colspan="7" style="text-align:center;padding:32px;color:#64748b;">No hay notas de cobro registradas.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Nueva Nota de Cobro -->
<div class="modal fade" id="modalNuevaNotaCobro" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form class="modal-content" method="POST" action="/Cycsa/publico/ventas/notas-cobro/guardar">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
            <div class="modal-header">
                <h5 class="modal-title">Nueva Nota de Cobro (Sin Asiento Contable)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-bold">Cliente *</label>
                        <select name="id_cliente" class="form-select" required>
                            <option value="">Seleccione cliente...</option>
                            <?php foreach ($clientes as $c): ?>
                                <option value="<?= (int)$c['id'] ?>"><?= htmlspecialchars($c['nombre_razon_social']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-bold">Orden de Servicio (opcional)</label>
                        <select name="id_os" class="form-select">
                            <option value="">— Manual / Varias —</option>
                            <?php foreach ($ordenes as $o): ?>
                                <option value="<?= (int)$o['id'] ?>"><?= htmlspecialchars($o['codigo_os'] . ' · ' . $o['cliente_nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3"><label class="form-label">Emisión</label><input type="date" name="fecha_emision" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
                    <div class="col-md-3"><label class="form-label">Fecha límite</label><input type="date" name="fecha_limite" class="form-control" value="<?= date('Y-m-d', strtotime('+15 days')) ?>"></div>
                    <div class="col-md-3"><label class="form-label">Período desde</label><input type="date" name="periodo_desde" class="form-control" value="<?= date('Y-m-01') ?>"></div>
                    <div class="col-md-3"><label class="form-label">Período hasta</label><input type="date" name="periodo_hasta" class="form-control" value="<?= date('Y-m-t') ?>"></div>
                    <div class="col-md-4"><label class="form-label">Tasa de cambio BCN</label><input type="text" name="tasa_cambio" class="form-control" value="36.6243"></div>
                    <div class="col-md-4 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" name="exonerada" value="1" id="ndcExon"><label class="form-check-label" for="ndcExon">Exonerada de IVA (0%)</label></div></div>
                    <div class="col-md-4"><label class="form-label">N° Exoneración</label><input type="text" name="numero_exoneracion" class="form-control" placeholder="Opcional"></div>
                </div>
                <hr>
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <strong>Detalle de servicios (dejar vacío para importar desde la O/S)</strong>
                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="agregarFilaNotaCobro()">+ Agregar línea</button>
                </div>
                <table class="table table-sm" id="tblItemsNdc">
                    <thead><tr><th>Descripción</th><th style="width:110px;">Unidad</th><th style="width:90px;">Cant.</th><th style="width:120px;">Precio (C$)</th><th style="width:40px;"></th></tr></thead>
                    <tbody>
                        <tr>
                            <td><input name="item_descripcion[]" class="form-control form-control-sm" placeholder="Servicios de laboratorio del período..."></td>
                            <td><input name="item_unidad[]" class="form-control form-control-sm" value="Servicio"></td>
                            <td><input name="item_cantidad[]" class="form-control form-control-sm" value="1"></td>
                            <td><input name="item_precio[]" class="form-control form-control-sm" value="0.00"></td>
                            <td></td>
                        </tr>
                    </tbody>
                </table>
                <div class="mt-2"><label class="form-label">Observaciones</label><textarea name="observaciones" class="form-control" rows="2"></textarea></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary">Guardar Nota de Cobro</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Facturar Nota de Cobro -->
<div class="modal fade" id="modalFacturarNota" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" method="POST" action="/Cycsa/publico/ventas/notas-cobro/facturar">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
            <input type="hidden" name="id_nota_cobro" id="facNdcId">
            <div class="modal-header">
                <h5 class="modal-title">Facturar Nota de Cobro <span id="facNdcNum"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p id="facNdcResumen" class="small text-muted"></p>
                <div class="row g-3">
                    <div class="col-md-4"><label class="form-label">Serie</label><input name="serie" class="form-control" value="A"></div>
                    <div class="col-md-8"><label class="form-label">Fecha de Factura</label><input type="date" name="fecha_emision" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
                    <div class="col-md-6"><label class="form-label">Condición</label><select name="metodo_pago" class="form-select"><option value="credito">Crédito</option><option value="efectivo">Contado (Efectivo)</option><option value="transferencia">Transferencia</option></select></div>
                    <div class="col-md-6"><label class="form-label">Plazo crédito (días)</label><input name="dias_credito" class="form-control" placeholder="Hereda del cliente"></div>
                    <div class="col-md-12"><label class="form-label">Cuenta bancaria (si es transferencia)</label><select name="id_banco_cuenta" class="form-select"><option value="">—</option><?php foreach ($bancos as $b): ?><option value="<?= (int)$b['id'] ?>"><?= htmlspecialchars($b['banco_nombre'] . ' - ' . $b['numero_cuenta']) ?></option><?php endforeach; ?></select></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary">Emitir Factura y Cerrar Nota</button>
            </div>
        </form>
    </div>
</div>

<script>
function agregarFilaNotaCobro() {
    const tbody = document.querySelector('#tblItemsNdc tbody');
    const tr = document.createElement('tr');
    tr.innerHTML = '<td><input name="item_descripcion[]" class="form-control form-control-sm"></td><td><input name="item_unidad[]" class="form-control form-control-sm" value="Unidad"></td><td><input name="item_cantidad[]" class="form-control form-control-sm" value="1"></td><td><input name="item_precio[]" class="form-control form-control-sm" value="0.00"></td><td><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest(\'tr\').remove()">&times;</button></td>';
    tbody.appendChild(tr);
}
function abrirModalFacturarNota(d) {
    document.getElementById('facNdcId').value = d.id;
    document.getElementById('facNdcNum').textContent = '#' + d.numero;
    document.getElementById('facNdcResumen').textContent = d.cliente + ' · Total: C$ ' + Number(d.total || 0).toFixed(2) + ' (al facturar se cerrará la nota y se generará el asiento contable).';
    new bootstrap.Modal(document.getElementById('modalFacturarNota')).show();
}
</script>
