<?php
/**
 * Vista de Impresión Calibrada en Milímetros sobre Talonario Preimpreso Carta CYCSA (Serie / Factura 6399)
 * Base lista para futura autorización DGI (inmutabilidad, anulación con motivo, marca ORIGINAL/COPIA).
 */
$montoTotal = isset($factura['total']) ? (float)$factura['total'] : (float)($os['cot_total'] ?? 0.0);
$esExonerada = !empty($factura['exonerada']) || !empty($cxc['exonerada']);
$numExoneracion = trim((string)($factura['numero_exoneracion'] ?? ($cxc['numero_exoneracion'] ?? '')));
$subtotal = isset($factura['subtotal']) ? (float)$factura['subtotal'] : (float)($os['cot_subtotal'] ?? ($esExonerada ? $montoTotal : ($montoTotal / 1.15)));
$iva = $esExonerada ? 0.00 : (isset($factura['iva']) ? (float)$factura['iva'] : (float)($os['cot_iva'] ?? ($montoTotal - $subtotal)));
$fechaEm = $factura['fecha_emision'] ?? ($cxc['fecha_emision'] ?? ($os['fecha_emision'] ?? date('Y-m-d')));
$tsEm = strtotime($fechaEm) ?: time();
$esCredito = (strtolower((string)($factura['tipo_pago'] ?? '')) === 'credito') || stripos((string)($os['condicion_pago'] ?? ''), 'crédito') !== false;
$estaAnulada = !empty($factura['estado']) && $factura['estado'] === 'anulada';
$esCopia = !empty($factura['es_copia_actual']) || !empty($factura['es_copia']);
$refNotaCobro = trim((string)($factura['referencia_nota_cobro'] ?? ''));
$totalEnLetras = function_exists('numeroALetras') ? numeroALetras($montoTotal, 'C$') : (number_format($montoTotal, 2) . ' CÓRDOBAS');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Factura Preimpreso 6399 · <?= htmlspecialchars($facturaNum) ?></title>
    <style>
        @page {
            size: 215.9mm 279.4mm;
            margin: 0;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 12px;
            background: #e2e8f0;
            font-family: Arial, Helvetica, sans-serif;
            color: #000;
        }
        .barra-calibracion {
            max-width: 215.9mm;
            margin: 0 auto 10px auto;
            background: #fff;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 10px 14px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            font-size: 12px;
        }
        .barra-calibracion input[type="number"] {
            width: 58px;
            padding: 3px 6px;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            text-align: center;
        }
        .hoja-preimpreso {
            position: relative;
            width: 215.9mm;
            height: 279.4mm;
            margin: 0 auto;
            background: #fff;
            box-shadow: 0 8px 24px rgba(15, 23, 42, .18);
            overflow: hidden;
        }
        .guia-fondo {
            position: absolute;
            inset: 0;
            pointer-events: none;
            border: 1px dashed #94a3b8;
        }
        .capa-datos {
            position: absolute;
            inset: 0;
            transform: translate(var(--off-x, 0mm), var(--off-y, 0mm));
        }
        .campo {
            position: absolute;
            font-size: 9.5pt;
            line-height: 1.25;
            white-space: nowrap;
        }
        .campo-multi {
            position: absolute;
            font-size: 9pt;
            line-height: 1.25;
            white-space: normal;
        }
        .tabla-detalle-pre {
            position: absolute;
            top: 94mm;
            left: 12mm;
            width: 192mm;
            border-collapse: collapse;
            font-size: 8.8pt;
        }
        .tabla-detalle-pre td {
            padding: 1.8mm 1.5mm;
            vertical-align: top;
        }
        .watermark-estado {
            position: absolute;
            top: 125mm;
            left: 35mm;
            font-size: 42pt;
            font-weight: 800;
            color: rgba(185, 28, 28, 0.22);
            transform: rotate(-22deg);
            letter-spacing: 4px;
            pointer-events: none;
        }
        @media print {
            body { background: #fff; padding: 0; }
            .barra-calibracion, .guia-fondo { display: none !important; }
            .hoja-preimpreso { box-shadow: none; margin: 0; }
        }
    </style>
</head>
<body>
    <div class="barra-calibracion">
        <div>
            <strong>Talonario Preimpreso Carta CYCSA (Ref. 6399)</strong>
            &bull; Consultoría y Construcción, S.A. · RUC J0310000073465
        </div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <label>Ajuste X (mm): <input type="number" id="calX" step="0.5" value="0" oninput="aplicarCalibracion()"></label>
            <label>Ajuste Y (mm): <input type="number" id="calY" step="0.5" value="0" oninput="aplicarCalibracion()"></label>
            <button type="button" onclick="window.print()" style="background:#103487;color:#fff;border:0;padding:6px 14px;border-radius:6px;font-weight:700;cursor:pointer;">Imprimir Preimpreso</button>
        </div>
    </div>

    <div class="hoja-preimpreso">
        <div class="guia-fondo"></div>
        <?php if ($estaAnulada): ?>
            <div class="watermark-estado">ANULADA</div>
        <?php elseif ($esCopia): ?>
            <div class="watermark-estado" style="color:rgba(15,59,104,0.14);">COPIA</div>
        <?php endif; ?>

        <div class="capa-datos" id="capaDatosPre">
            <!-- Número y Fecha (cuadrante superior derecho del talonario 6399) -->
            <div class="campo" style="top: 24mm; left: 162mm; font-weight: 700; font-size: 11pt;"><?= htmlspecialchars($facturaNum) ?></div>
            <div class="campo" style="top: 38mm; left: 152mm;"><?= date('d', $tsEm) ?></div>
            <div class="campo" style="top: 38mm; left: 168mm;"><?= date('m', $tsEm) ?></div>
            <div class="campo" style="top: 38mm; left: 184mm;"><?= date('Y', $tsEm) ?></div>

            <!-- Condición Contado / Crédito (marca X) -->
            <div class="campo" style="top: 47mm; left: <?= $esCredito ? '184mm' : '156mm' ?>; font-weight: 800;">X</div>

            <!-- Datos del Cliente -->
            <div class="campo" style="top: 52mm; left: 32mm; width: 120mm; overflow: hidden; font-weight: 700;"><?= htmlspecialchars((string)($os['cliente_nombre'] ?? '')) ?></div>
            <div class="campo" style="top: 60mm; left: 32mm; width: 110mm; overflow: hidden;"><?= htmlspecialchars((string)($os['cliente_direccion'] ?? '')) ?></div>
            <div class="campo" style="top: 68mm; left: 32mm;"><?= htmlspecialchars((string)($os['cliente_ruc'] ?? '')) ?></div>
            <div class="campo" style="top: 68mm; left: 115mm;">O/S: <?= htmlspecialchars((string)($os['codigo_os'] ?? '')) ?><?= $refNotaCobro !== '' ? (' · NDC #' . htmlspecialchars($refNotaCobro)) : '' ?></div>

            <?php if ($esExonerada): ?>
                <div class="campo" style="top: 76mm; left: 32mm; font-weight: 700;">EXONERACIÓN N°: <?= htmlspecialchars($numExoneracion ?: 'EXONERADO') ?></div>
            <?php endif; ?>

            <!-- Detalle de servicios con Unidad de Medida -->
            <table class="tabla-detalle-pre">
                <tbody>
                    <?php foreach ($items as $it):
                        $cantIt = (float)($it['cantidad'] ?? 1);
                        $uniIt = trim((string)($it['unidad_medida'] ?? '')) ?: 'Unidad';
                        $descIt = trim((string)($it['descripcion_ensayo'] ?? $it['descripcion'] ?? ''));
                        $precIt = (float)($it['precio_unitario'] ?? 0);
                        $subIt = (float)($it['subtotal'] ?? ($cantIt * $precIt));
                    ?>
                    <tr>
                        <td style="width: 16mm; text-align: center;"><?= htmlspecialchars(function_exists('formatearCantidadDetalleLimpia') ? formatearCantidadDetalleLimpia($cantIt) : number_format($cantIt, 0)) ?></td>
                        <td style="width: 24mm; text-align: center;"><?= htmlspecialchars($uniIt) ?></td>
                        <td style="width: 96mm;"><?= htmlspecialchars($descIt) ?></td>
                        <td style="width: 28mm; text-align: right;"><?= number_format($precIt, 2) ?></td>
                        <td style="width: 28mm; text-align: right; font-weight: 700;"><?= number_format($subIt, 2) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <!-- Monto en letras -->
            <div class="campo-multi" style="top: 222mm; left: 16mm; width: 120mm; font-weight: 600;">
                SON: <?= htmlspecialchars($totalEnLetras) ?>
            </div>

            <!-- Bloque de Totales (esquina inferior derecha) -->
            <div class="campo" style="top: 220mm; left: 170mm; width: 32mm; text-align: right; font-weight: 700;">C$ <?= number_format($subtotal, 2) ?></div>
            <div class="campo" style="top: 229mm; left: 170mm; width: 32mm; text-align: right; font-weight: 700;">C$ <?= number_format($iva, 2) ?></div>
            <div class="campo" style="top: 239mm; left: 170mm; width: 32mm; text-align: right; font-weight: 800; font-size: 10.5pt;">C$ <?= number_format($montoTotal, 2) ?></div>

            <!-- Marca de control DGI / copia -->
            <div class="campo" style="top: 263mm; left: 16mm; font-size: 7.5pt; color: #334155;">
                Consultoría y Construcción, S.A. · RUC J0310000073465 · <?= $esCopia ? 'COPIA' : 'ORIGINAL' ?>
                <?= !empty($factura['dgi_autorizacion']) ? (' · DGI: ' . htmlspecialchars((string)$factura['dgi_autorizacion'])) : '' ?>
            </div>
        </div>
    </div>

    <script>
        (function () {
            const x = localStorage.getItem('cycsa_pre6399_x') || '0';
            const y = localStorage.getItem('cycsa_pre6399_y') || '0';
            document.getElementById('calX').value = x;
            document.getElementById('calY').value = y;
            aplicarCalibracion();
        })();
        function aplicarCalibracion() {
            const x = parseFloat(document.getElementById('calX').value || '0') || 0;
            const y = parseFloat(document.getElementById('calY').value || '0') || 0;
            localStorage.setItem('cycsa_pre6399_x', String(x));
            localStorage.setItem('cycsa_pre6399_y', String(y));
            const capa = document.getElementById('capaDatosPre');
            capa.style.setProperty('--off-x', x + 'mm');
            capa.style.setProperty('--off-y', y + 'mm');
        }
    </script>
</body>
</html>
