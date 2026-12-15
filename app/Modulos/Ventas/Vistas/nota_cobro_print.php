<?php
/**
 * Impresión / PDF Oficial de Nota de Cobro CYCSA (formato #202612008)
 * + Anexo: Reporte de Finalización de Resultados del Período.
 */
$rutaLogo = dirname(__DIR__, 4) . '/publico/img/logo_cycsa_completo.png';
if (!file_exists($rutaLogo)) {
    $rutaLogo = dirname(__DIR__, 4) . '/publico/img/logo.png';
}
$logoBase64 = file_exists($rutaLogo) ? 'data:image/png;base64,' . base64_encode((string)file_get_contents($rutaLogo)) : '';
$totalEnLetras = function_exists('numeroALetras') ? numeroALetras((float)$nota['total'], 'C$') : (number_format((float)$nota['total'], 2) . ' CÓRDOBAS');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Nota de Cobro #<?= htmlspecialchars($nota['numero']) ?> - CYCSA</title>
    <style>
        @page { size: letter portrait; margin: 12mm; }
        body { font-family: Arial, Helvetica, sans-serif; color: #0f172a; background: #f1f5f9; margin: 0; padding: 16px; font-size: 11.5px; }
        .hoja { max-width: 800px; margin: 0 auto 20px auto; background: #fff; padding: 28px 34px; border: 1px solid #cbd5e1; border-radius: 8px; }
        .encabezado { display:flex; justify-content:space-between; align-items:flex-start; border-bottom:2px solid #1F3864; padding-bottom:14px; margin-bottom:16px; }
        .tbl { width:100%; border-collapse:collapse; margin-top:12px; }
        .tbl th { background:#1F3864; color:#fff; padding:7px 8px; font-size:10.5px; text-transform:uppercase; border:1px solid #1F3864; }
        .tbl td { padding:7px 8px; border:1px solid #cbd5e1; }
        .totales { width:260px; margin-left:auto; margin-top:12px; border-collapse:collapse; }
        .totales td { padding:5px 8px; border:1px solid #cbd5e1; }
        .page-break { page-break-before: always; }
        @media print {
            body { background:#fff; padding:0; }
            .no-print { display:none !important; }
            .hoja { border:none; box-shadow:none; padding:0; max-width:100%; }
        }
    </style>
</head>
<body>
    <div class="no-print" style="max-width:800px;margin:0 auto 12px auto;display:flex;justify-content:space-between;">
        <a href="/Cycsa/publico/ventas/notas-cobro" style="text-decoration:none;background:#fff;border:1px solid #cbd5e1;padding:7px 14px;border-radius:6px;color:#1e293b;font-weight:700;">← Volver a Notas de Cobro</a>
        <button onclick="window.print()" style="background:#1F3864;color:#fff;border:0;padding:7px 16px;border-radius:6px;font-weight:700;cursor:pointer;">Imprimir / Guardar PDF</button>
    </div>

    <div class="hoja">
        <div class="encabezado">
            <div style="display:flex;gap:12px;align-items:center;">
                <?php if ($logoBase64): ?><img src="<?= $logoBase64 ?>" alt="CYCSA" style="max-height:60px;"><?php endif; ?>
                <div>
                    <div style="font-size:16px;font-weight:800;color:#1F3864;">Consultoría y Construcción, S.A. (CYCSA)</div>
                    <div>RUC: <strong>J0310000073465</strong> · Km 83.5 Carretera León-Managua</div>
                    <div>Tel: +505 2310-3988 / 8851-6377 · facturacion@cycsanic.com</div>
                </div>
            </div>
            <div style="text-align:right;border:1.5px solid #1F3864;padding:8px 14px;border-radius:6px;">
                <div style="font-weight:800;color:#1F3864;font-size:13px;">NOTA DE COBRO</div>
                <div style="font-family:monospace;font-size:16px;font-weight:800;color:#b91c1c;">#<?= htmlspecialchars($nota['numero']) ?></div>
                <div style="font-size:10.5px;">Emisión: <strong><?= date('d/m/Y', strtotime($nota['fecha_emision'])) ?></strong></div>
                <?php if (!empty($nota['fecha_limite'])): ?>
                    <div style="font-size:10.5px;">Fecha límite: <strong><?= date('d/m/Y', strtotime($nota['fecha_limite'])) ?></strong></div>
                <?php endif; ?>
            </div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;background:#f8fafc;border:1px solid #e2e8f0;padding:10px 14px;border-radius:6px;margin-bottom:14px;">
            <div>
                <div><strong>Cliente:</strong> <?= htmlspecialchars($nota['cliente_nombre']) ?></div>
                <div><strong>RUC:</strong> <?= htmlspecialchars($nota['cliente_ruc'] ?? 'S/R') ?></div>
                <div><strong>Dirección:</strong> <?= htmlspecialchars($nota['cliente_direccion'] ?? '') ?></div>
            </div>
            <div>
                <div><strong>Período:</strong> <?= !empty($nota['periodo_desde']) ? (date('d/m/Y', strtotime($nota['periodo_desde'])) . ' al ' . date('d/m/Y', strtotime($nota['periodo_hasta'] ?: $nota['periodo_desde']))) : 'Servicios prestados' ?></div>
                <div><strong>O/S / Cotización:</strong> <?= htmlspecialchars(($nota['codigo_os'] ?? '-') . ' / ' . ($nota['cot_codigo'] ?? '-')) ?></div>
                <div><strong>Tasa de Cambio Ref.:</strong> C$ <?= number_format((float)$nota['tasa_cambio'], 4) ?></div>
                <?php if (!empty($nota['exonerada'])): ?>
                    <div style="color:#0369a1;"><strong>Exoneración N°:</strong> <?= htmlspecialchars($nota['numero_exoneracion'] ?: 'EXONERADO') ?></div>
                <?php endif; ?>
            </div>
        </div>

        <table class="tbl">
            <thead>
                <tr>
                    <th style="width:36px;text-align:center;">#</th>
                    <th>Descripción del Servicio / Ensayo</th>
                    <th style="width:76px;text-align:center;">Unidad</th>
                    <th style="width:58px;text-align:center;">Cant.</th>
                    <th style="width:95px;text-align:right;">Precio Unit.</th>
                    <th style="width:105px;text-align:right;">Subtotal (C$)</th>
                </tr>
            </thead>
            <tbody>
                <?php $i = 1; foreach ($detalles as $d): ?>
                <tr>
                    <td style="text-align:center;"><?= $i++ ?></td>
                    <td><?= htmlspecialchars($d['descripcion']) ?></td>
                    <td style="text-align:center;"><?= htmlspecialchars($d['unidad_medida'] ?: 'Unidad') ?></td>
                    <td style="text-align:center;"><?= htmlspecialchars(function_exists('formatearCantidadDetalleLimpia') ? formatearCantidadDetalleLimpia($d['cantidad']) : number_format((float)$d['cantidad'], 0)) ?></td>
                    <td style="text-align:right;">C$ <?= number_format((float)$d['precio_unitario'], 2) ?></td>
                    <td style="text-align:right;font-weight:700;">C$ <?= number_format((float)$d['subtotal'], 2) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <table class="totales">
            <tr><td><strong>SUBTOTAL</strong></td><td style="text-align:right;">C$ <?= number_format((float)$nota['subtotal'], 2) ?></td></tr>
            <tr><td><strong><?= !empty($nota['exonerada']) ? 'IVA (EXONERADO)' : 'IVA (15%)' ?></strong></td><td style="text-align:right;">C$ <?= number_format((float)$nota['iva'], 2) ?></td></tr>
            <tr style="background:#1F3864;color:#fff;"><td><strong>TOTAL A COBRAR</strong></td><td style="text-align:right;"><strong>C$ <?= number_format((float)$nota['total'], 2) ?></strong></td></tr>
        </table>

        <div style="margin-top:12px;font-size:11px;"><strong>SON:</strong> <?= htmlspecialchars($totalEnLetras) ?></div>
        <div style="margin-top:10px;font-size:10.5px;color:#475569;border-top:1px dashed #cbd5e1;padding-top:8px;">
            <em>Documento informativo de cobro (prefactura). No sustituye factura fiscal ni genera registro contable definitivo hasta su emisión oficial.</em>
            <?php if (!empty($nota['factura_codigo'])): ?>
                <br><strong>Convertida a Factura Oficial: <?= htmlspecialchars($nota['factura_codigo']) ?></strong>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!empty($reporteFinalizacion)): ?>
    <div class="hoja page-break">
        <h3 style="color:#1F3864;margin-top:0;">Anexo · Reporte de Finalización de Resultados del Período</h3>
        <p style="margin:0 0 10px 0;color:#475569;font-size:11px;">Cliente: <strong><?= htmlspecialchars($nota['cliente_nombre']) ?></strong> · Referencia Nota de Cobro #<?= htmlspecialchars($nota['numero']) ?></p>
        <table class="tbl">
            <thead>
                <tr>
                    <th>Fecha Ingreso</th>
                    <th>Hoja Servicio</th>
                    <th>Hoja Campo</th>
                    <th>Código MS</th>
                    <th>Análisis / Ensayo</th>
                    <th>Fecha Fin</th>
                    <th>RLAB</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($reporteFinalizacion as $rf): ?>
                <tr>
                    <td><?= !empty($rf['fecha_ingreso']) ? date('d/m/Y', strtotime($rf['fecha_ingreso'])) : '-' ?></td>
                    <td><?= htmlspecialchars((string)($rf['hoja_servicio'] ?? '-')) ?></td>
                    <td><?= htmlspecialchars((string)($rf['hoja_campo_ref'] ?: 'N/A')) ?></td>
                    <td style="font-family:monospace;"><?= htmlspecialchars((string)($rf['codigo_muestra'] ?? '-')) ?></td>
                    <td><?= htmlspecialchars((string)($rf['analisis'] ?? '-')) ?></td>
                    <td><?= !empty($rf['fecha_fin']) ? date('d/m/Y', strtotime($rf['fecha_fin'])) : '-' ?></td>
                    <td style="font-family:monospace;"><?= htmlspecialchars((string)($rf['rlab'] ?: '-')) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</body>
</html>
