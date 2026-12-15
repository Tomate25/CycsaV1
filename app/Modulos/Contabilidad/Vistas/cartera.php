<?php
$subnavActiva = 'cartera';
require __DIR__ . '/parciales/subnav_contabilidad.php';
?>
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3">
        <div>
            <h2 class="mb-1" style="color:#1F3864;font-family:'Outfit';font-weight:700;"><i class="fa-solid fa-briefcase me-2"></i>Informe de Cartera (Solo Córdobas C$)</h2>
            <p class="text-muted mb-0" style="font-size:13px;">Corte al <strong><?= htmlspecialchars($informe['fecha_corte']) ?></strong> · Agrupado por vendedor · Incluye sección independiente de Notas de Cobro abiertas.</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="/Cycsa/publico/ventas/notas-cobro" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-file-invoice-dollar"></i> Notas de Cobro</a>
            <a href="/Cycsa/publico/contabilidad/cartera/exportar-xlsx?fecha_corte=<?= urlencode($informe['fecha_corte']) ?>&vendedor=<?= urlencode($informe['vendedor_filtro']) ?>" class="btn btn-success btn-sm"><i class="fa-solid fa-file-excel"></i> Exportar XLSX</a>
        </div>
    </div>

    <form method="GET" action="/Cycsa/publico/contabilidad/cartera" class="card card-body mb-3 border shadow-sm">
        <div class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-bold">Fecha de Corte</label>
                <input type="date" name="fecha_corte" class="form-control form-control-sm" value="<?= htmlspecialchars($informe['fecha_corte']) ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-bold">Vendedor</label>
                <select name="vendedor" class="form-select form-select-sm">
                    <option value="">Todos los vendedores</option>
                    <?php foreach ($informe['vendedores'] as $v): ?>
                        <option value="<?= htmlspecialchars($v) ?>" <?= strcasecmp($informe['vendedor_filtro'], $v) === 0 ? 'selected' : '' ?>><?= htmlspecialchars($v) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-filter"></i> Aplicar corte</button>
            </div>
        </div>
    </form>

    <div class="row g-3 mb-4">
        <div class="col-md-3"><div class="card card-body border"><small class="text-muted">Cartera Total al Corte (C$)</small><h4 class="mb-0 fw-bold text-primary">C$ <?= number_format((float)$informe['totales']['saldo'], 2) ?></h4><small class="text-muted"><?= (int)$informe['totales']['documentos'] ?> documentos</small></div></div>
        <div class="col-md-3"><div class="card card-body border"><small class="text-muted">Al Día / Corriente (C$)</small><h4 class="mb-0 fw-bold text-success">C$ <?= number_format((float)$informe['totales']['corriente'], 2) ?></h4></div></div>
        <div class="col-md-3"><div class="card card-body border"><small class="text-muted">Cartera Vencida (C$)</small><h4 class="mb-0 fw-bold text-danger">C$ <?= number_format((float)$informe['totales']['vencido'], 2) ?></h4></div></div>
        <div class="col-md-3"><div class="card card-body border"><small class="text-muted">Notas de Cobro Abiertas (C$)</small><h4 class="mb-0 fw-bold text-warning">C$ <?= number_format((float)$informe['totales']['notas_cobro_total'], 2) ?></h4><small class="text-muted"><?= (int)$informe['totales']['notas_cobro_cantidad'] ?> prefacturas sin asiento</small></div></div>
    </div>

    <?php if (empty($informe['grupos_vendedor'])): ?>
        <div class="alert alert-light border text-center">No hay facturas con saldo pendiente al <?= htmlspecialchars($informe['fecha_corte']) ?>.</div>
    <?php else: ?>
        <?php foreach ($informe['grupos_vendedor'] as $g): ?>
            <div class="card mb-3 border shadow-sm">
                <div class="card-header bg-light d-flex justify-content-between align-items-center">
                    <strong><i class="fa-solid fa-user-tie me-2"></i>Vendedor: <?= htmlspecialchars($g['vendedor']) ?></strong>
                    <span class="badge bg-primary">Saldo: C$ <?= number_format((float)$g['subtotal_saldo'], 2) ?></span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0" style="font-size:12.5px;">
                        <thead class="table-light">
                            <tr>
                                <th>Serie</th>
                                <th>Factura</th>
                                <th>Cliente</th>
                                <th>Emisión</th>
                                <th class="text-center">Plazo</th>
                                <th>Vencimiento</th>
                                <th class="text-center">Días Venc.</th>
                                <th class="text-end">Monto (C$)</th>
                                <th class="text-end">Abonos (C$)</th>
                                <th class="text-end">Saldo (C$)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($g['filas'] as $f): ?>
                            <tr>
                                <td><?= htmlspecialchars($f['serie']) ?></td>
                                <td style="font-family:monospace;font-weight:700;"><?= htmlspecialchars($f['factura_numero']) ?></td>
                                <td><?= htmlspecialchars($f['cliente_nombre']) ?></td>
                                <td><?= date('d/m/Y', strtotime($f['fecha_emision'])) ?></td>
                                <td class="text-center"><?= (int)$f['plazo_dias'] ?>d</td>
                                <td><?= date('d/m/Y', strtotime($f['fecha_vencimiento'])) ?></td>
                                <td class="text-center"><?= $f['dias_vencidos'] > 0 ? '<span class="badge bg-danger">' . (int)$f['dias_vencidos'] . 'd</span>' : '<span class="badge bg-success">0d</span>' ?></td>
                                <td class="text-end">C$ <?= number_format((float)$f['monto'], 2) ?></td>
                                <td class="text-end">C$ <?= number_format((float)$f['abonos_al_corte'], 2) ?></td>
                                <td class="text-end fw-bold">C$ <?= number_format((float)$f['saldo_al_corte'], 2) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot class="table-light fw-bold">
                            <tr>
                                <td colspan="7" class="text-end">Subtotal <?= htmlspecialchars($g['vendedor']) ?>:</td>
                                <td class="text-end">C$ <?= number_format((float)$g['subtotal_monto'], 2) ?></td>
                                <td class="text-end">C$ <?= number_format((float)$g['subtotal_abonos'], 2) ?></td>
                                <td class="text-end">C$ <?= number_format((float)$g['subtotal_saldo'], 2) ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <?php if (!empty($informe['notas_cobro_pendientes'])): ?>
        <div class="card border shadow-sm mt-4">
            <div class="card-header bg-warning bg-opacity-10">
                <strong><i class="fa-solid fa-file-invoice me-2"></i>Notas de Cobro Abiertas al Corte (Informativo — No duplicado en CxC)</strong>
            </div>
            <div class="table-responsive">
                <table class="table table-sm mb-0" style="font-size:12.5px;">
                    <thead class="table-light">
                        <tr><th>N° Nota</th><th>Vendedor</th><th>Cliente</th><th>Emisión</th><th>Fecha Límite</th><th class="text-end">Total (C$)</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($informe['notas_cobro_pendientes'] as $n): ?>
                        <tr>
                            <td style="font-family:monospace;font-weight:700;">#<?= htmlspecialchars($n['numero']) ?></td>
                            <td><?= htmlspecialchars($n['vendedor']) ?></td>
                            <td><?= htmlspecialchars($n['cliente_nombre']) ?></td>
                            <td><?= date('d/m/Y', strtotime($n['fecha_emision'])) ?></td>
                            <td><?= !empty($n['fecha_limite']) ? date('d/m/Y', strtotime($n['fecha_limite'])) : '-' ?></td>
                            <td class="text-end fw-bold">C$ <?= number_format((float)$n['total'], 2) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>
