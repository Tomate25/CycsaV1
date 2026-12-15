<?php
// Vista imprimible de la Hoja de Solicitud de Laboratorio - Conforme a ISO 17025
$numRegFm60 = !empty($hoja['numero_registro'])
    ? trim((string)$hoja['numero_registro'])
    : (!empty($hoja['id']) ? ('#' . (int)$hoja['id']) : 'S/N');
$loteProximoActivo = $loteProximoActivo ?? null;
$lotesProximosHoja = $lotesProximosHoja ?? [];
$modoLoteProximo = !empty($modoLoteProximo);
$modoDiaCompleto = !empty($modoDiaCompleto);
$fechaDiaFm60 = (string)($fechaDiaFm60 ?? '');
$sufijoLoteFm60 = '';
if ($modoDiaCompleto && $fechaDiaFm60 !== '') {
    $codigoIdFm60 = 'RT-FM-60 · Día ' . date('d/m/Y', strtotime($fechaDiaFm60));
} else {
    if (!empty($loteProximoActivo)) {
        $idxH = (int)($loteProximoActivo['lote_indice_hoja'] ?? 1);
        $totH = (int)($loteProximoActivo['total_lotes_hoja'] ?? 1);
        $sufijoLoteFm60 = ' · Lote ' . $idxH . '/' . $totH;
    }
    $codigoIdFm60 = 'RT-FM-60 · Reg. ' . $numRegFm60 . $sufijoLoteFm60;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hoja de Solicitud de Laboratorio CYCSA-<?= htmlspecialchars($codigoIdFm60, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Outfit:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Inter', Arial, sans-serif;
            background-color: #f1f5f9;
            color: #0f172a;
            padding: 20px;
            font-size: 13px;
        }

        .no-print {
            max-width: 850px;
            margin: 0 auto 15px auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .btn-imprimir {
            background-color: #103487;
            color: white;
            padding: 10px 20px;
            border-radius: 6px;
            text-decoration: none;
            font-weight: 600;
            font-size: 13.5px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            border: none;
            cursor: pointer;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .btn-imprimir:hover { background-color: #0c2766; }

        .btn-volver {
            background-color: #ffffff;
            color: #475569;
            padding: 10px 18px;
            border-radius: 6px;
            text-decoration: none;
            font-weight: 600;
            font-size: 13.5px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            border: 1px solid #cbd5e1;
        }
        .btn-volver:hover { background-color: #f8fafc; }

        .hoja-papel {
            max-width: 850px;
            margin: 0 auto;
            background: white;
            padding: 40px 45px;
            border-radius: 4px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            min-height: 1050px;
            position: relative;
        }

        /* ENCABEZADO */
        .encabezado-lab {
            display: grid;
            grid-template-columns: 120px 1fr 120px;
            align-items: center;
            gap: 15px;
            margin-bottom: 25px;
            border-bottom: 2px solid #0f172a;
            padding-bottom: 15px;
        }

        .logo-box {
            text-align: left;
        }
        .logo-box img {
            max-width: 110px;
            height: auto;
        }

        .titulos-box {
            text-align: center;
        }
        .titulos-box h2 {
            font-family: 'Outfit', sans-serif;
            font-size: 16px;
            color: #e31837;
            font-weight: 800;
            letter-spacing: 0.5px;
            margin-bottom: 3px;
            text-transform: uppercase;
        }
        .titulos-box h3 {
            font-family: 'Outfit', sans-serif;
            font-size: 14px;
            color: #103487;
            font-weight: 700;
            margin-bottom: 4px;
            text-transform: uppercase;
        }
        .titulos-box h1 {
            font-family: 'Outfit', sans-serif;
            font-size: 15px;
            color: #0f172a;
            font-weight: 800;
            text-decoration: underline;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* TABLA DE METADATOS SUPERIOR */
        .tabla-metadatos {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 25px;
            font-size: 12.5px;
        }
        .tabla-metadatos td {
            border: 1px solid #000;
            padding: 8px 12px;
            vertical-align: middle;
        }
        .tabla-metadatos .etiqueta-col {
            font-weight: 700;
            background-color: transparent;
            width: 30%;
        }
        .tabla-metadatos .valor-col {
            width: 70%;
        }

        /* TABLA PRINCIPAL DE DESCRIPCIÓN DE ANÁLISIS */
        .tabla-analisis-titulo {
            background-color: transparent;
            font-weight: 800;
            text-align: center;
            text-transform: uppercase;
            padding: 6px;
            border: 1px solid #000;
            border-bottom: none;
            font-size: 12px;
            letter-spacing: 0.5px;
        }
        .tabla-analisis {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 30px;
            font-size: 12.5px;
        }
        .tabla-analisis th {
            border: 1px solid #000;
            padding: 8px 10px;
            text-align: center;
            font-weight: 700;
            background-color: transparent;
        }
        .tabla-analisis td {
            border: 1px solid #000;
            padding: 10px;
            text-align: center;
            background-color: transparent;
        }
        table, thead, tbody, tr, th, td {
            background: transparent !important;
            background-color: transparent !important;
        }

        /* SECCIÓN OBSERVACIONES */
        .seccion-observaciones {
            margin-bottom: 50px;
            font-size: 12.5px;
            line-height: 1.6;
        }
        .seccion-observaciones strong {
            display: inline-block;
            margin-bottom: 4px;
        }

        /* FIRMAS ISO 17025 */
        .bloque-firmas {
            margin-top: 40px;
        }
        .fila-firmas {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 60px;
            margin-bottom: 45px;
        }
        .linea-firma {
            border-top: 1px solid #000;
            text-align: center;
            padding-top: 6px;
            font-size: 11.5px;
            font-weight: 600;
            color: #0f172a;
        }

        .pie-pagina-doc {
            position: absolute;
            bottom: 25px;
            right: 45px;
            font-size: 11px;
            color: #64748b;
        }

        @media print {
            body {
                background-color: white;
                padding: 0;
            }
            .no-print {
                display: none !important;
            }
            .hoja-papel {
                box-shadow: none;
                padding: 20px 25px;
                max-width: 100%;
                min-height: auto;
            }
        }
    </style>
</head>
<body>

    <div class="no-print" style="flex-wrap: wrap; gap: 10px;">
        <a href="/Cycsa/publico/laboratorio" class="btn-volver">
            <i class="fa-solid fa-arrow-left"></i> Volver a Laboratorio
        </a>
        <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
            <a href="/Cycsa/publico/operaciones?vista=proximos" class="btn-volver">
                <i class="fa-solid fa-calendar-check"></i> Próximos en Operaciones
            </a>
            <button onclick="window.print()" class="btn-imprimir">
                <i class="fa-solid fa-print"></i> Imprimir Hoja de Solicitud
            </button>
        </div>
    </div>

    <?php if (!empty($lotesProximosHoja) && count($lotesProximosHoja) > 1): ?>
    <div class="no-print" style="background:#ffffff; border:1px solid #cbd5e1; border-radius:8px; padding:10px 14px; flex-wrap:wrap; gap:8px; justify-content:flex-start;">
        <span style="font-size:12px; font-weight:700; color:#1e293b; margin-right:6px;">
            <i class="fa-solid fa-layer-group" style="color:#103487;"></i> Lotes individuales RT-FM-60 (<?= count($lotesProximosHoja) ?>):
        </span>
        <?php foreach ($lotesProximosHoja as $ltNav):
            $esActivoNav = !empty($loteProximoActivo) && ($ltNav['lote_key'] ?? '') === ($loteProximoActivo['lote_key'] ?? '');
            $lblNav = 'Lote ' . (int)$ltNav['lote_indice_hoja'] . '/' . (int)$ltNav['total_lotes_hoja']
                . ' · ' . ($ltNav['edad_dias'] > 0 ? ((int)$ltNav['edad_dias'] . 'd') : date('d/m', strtotime((string)$ltNav['fecha_ensayo'])))
                . ' (' . (int)$ltNav['cantidad_muestras'] . ')';
        ?>
            <a href="<?= htmlspecialchars((string)$ltNav['url_fm60'], ENT_QUOTES, 'UTF-8') ?>"
               style="padding:5px 10px; border-radius:6px; font-size:12px; font-weight:700; text-decoration:none; border:1px solid <?= $esActivoNav ? '#103487' : '#cbd5e1' ?>; background:<?= $esActivoNav ? '#103487' : '#f8fafc' ?>; color:<?= $esActivoNav ? '#ffffff' : '#334155' ?>;">
                <?= htmlspecialchars($lblNav, ENT_QUOTES, 'UTF-8') ?>
            </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="hoja-papel">
        <!-- ENCABEZADO FORMAL (CYCSA-RT-FM-60) -->
        <div class="encabezado-lab">
            <div class="logo-box">
                <img src="/Cycsa/publico/img/logo.png" alt="CYCSA" onerror="this.style.display='none'">
            </div>
            <div class="titulos-box">
                <h2>CONSULTORIA Y CONSTRUCCION S.A (CYCSA)</h2>
                <h3>LABORATORIO DE MATERIALES Y SUELO</h3>
                <h1>HOJA DE SOLICITUD</h1>
            </div>
            <div style="text-align: right;">
                <span style="border: 1.5px solid #103487; padding: 4px 8px; font-weight: 800; font-size: 11px; font-family: monospace; color: #103487; border-radius: 4px; display: inline-block; white-space: nowrap;">
                    CYCSA-RT-FM-60
                </span>
                <div style="font-family: monospace; font-size: 11.5px; font-weight: 800; color: #0f172a; margin-top: 4px; white-space: nowrap;">
                    <?= htmlspecialchars($codigoIdFm60, ENT_QUOTES, 'UTF-8') ?>
                </div>
                <div style="font-size: 9.5px; color: #64748b; margin-top: 2px; white-space: nowrap;">Edición 1 / Rev. 0</div>
            </div>
        </div>

        <!-- METADATOS DE RECEPCIÓN Y MUESTREO -->
        <table class="tabla-metadatos">
            <tr>
                <td class="etiqueta-col">Fecha de recepción de muestra:</td>
                <td class="valor-col" style="font-weight: 600;">
                    <?= !empty($recepcion['fecha_recepcion']) ? date('Y-m-d', strtotime($recepcion['fecha_recepcion'])) : date('Y-m-d') ?>
                </td>
            </tr>
            <tr>
                <td class="etiqueta-col">Fecha de muestreo:</td>
                <td class="valor-col">
                    <?= !empty($hoja['fecha_hora_toma_muestra']) ? date('Y-m-d', strtotime($hoja['fecha_hora_toma_muestra'])) : (!empty($os['fecha_muestreo']) ? date('Y-m-d', strtotime($os['fecha_muestreo'])) : date('Y-m-d')) ?>
                </td>
            </tr>
            <tr>
                <td class="etiqueta-col">Ensayo a realizar:</td>
                <td class="valor-col" style="font-weight: 700;">
                    <?php 
                    $ensayosUnicosMuestras = [];
                    foreach (($muestrasLote ?? []) as $mHead) {
                        $nHead = trim((string)($mHead['nombre_ensayo'] ?? ''));
                        if ($nHead !== '' && !(function_exists('esLineaComercialServicioMensual') && esLineaComercialServicioMensual(['descripcion_ensayo' => $nHead]))) {
                            $ensayosUnicosMuestras[$nHead] = $nHead;
                        }
                    }
                    if (!empty($ensayosUnicosMuestras)) {
                        echo htmlspecialchars(implode(' / ', array_values($ensayosUnicosMuestras)), ENT_QUOTES, 'UTF-8');
                    } elseif (!empty($hoja['descripcion_ensayo']) && !(function_exists('esLineaComercialServicioMensual') && esLineaComercialServicioMensual($hoja))) {
                        echo htmlspecialchars($hoja['descripcion_ensayo'], ENT_QUOTES, 'UTF-8');
                    } else {
                        $nombresEnsayos = [];
                        foreach ($ensayos as $e) {
                            if (function_exists('esLineaComercialServicioMensual') && esLineaComercialServicioMensual($e)) {
                                continue;
                            }
                            $nE = trim((string)($e['descripcion_ensayo'] ?? ($e['nombre_ensayo'] ?? '')));
                            if ($nE !== '') {
                                $nombresEnsayos[$nE] = $nE;
                            }
                        }
                        echo htmlspecialchars(implode(' / ', array_values($nombresEnsayos)) ?: 'Ensayos de Laboratorio Solicitados', ENT_QUOTES, 'UTF-8');
                    }
                    ?>
                </td>
            </tr>
            <tr>
                <td class="etiqueta-col">Cantidad de muestras en este lote:</td>
                <td class="valor-col" style="font-weight: 700;">
                    <?= count($muestrasLote) ?>
                    <?php if (!empty($loteProximoActivo) && (int)($loteProximoActivo['total_muestras_hoja'] ?? 0) > count($muestrasLote)): ?>
                        <span style="font-weight: 500; color: #475569;">(Lote <?= (int)$loteProximoActivo['lote_indice_hoja'] ?> de <?= (int)$loteProximoActivo['total_lotes_hoja'] ?> · Total solicitud: <?= (int)$loteProximoActivo['total_muestras_hoja'] ?>)</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php if (!empty($loteProximoActivo)): ?>
            <tr>
                <td class="etiqueta-col"><?= $modoDiaCompleto ? 'Programación diaria (muestras a romper este día):' : 'Programación del lote (Próximo a ensayar):' ?></td>
                <td class="valor-col" style="font-weight: 700;">
                    <?= !empty($loteProximoActivo['edad_dias']) ? ('Edad: ' . (int)$loteProximoActivo['edad_dias'] . ' días · ') : '' ?>
                    Fecha programada de ensayo: <?= htmlspecialchars(date('Y-m-d', strtotime((string)$loteProximoActivo['fecha_ensayo'])), ENT_QUOTES, 'UTF-8') ?>
                    <?php if ($modoDiaCompleto): ?>
                        · <?= (int)($loteProximoActivo['total_lotes_hoja'] ?? 1) ?> lote(s) agrupados
                    <?php elseif ((int)($loteProximoActivo['total_partes'] ?? 1) > 1): ?>
                        · Parte <?= (int)$loteProximoActivo['lote_parte'] ?>/<?= (int)$loteProximoActivo['total_partes'] ?>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endif; ?>
        </table>

        <!-- TABLA DESCRIPCIÓN DE ANÁLISIS -->
        <div class="tabla-analisis-titulo">DESCRIPCIÓN DE ANÁLISIS</div>
        <table class="tabla-analisis">
            <thead>
                <tr>
                    <th style="width: <?= $modoLoteProximo ? '38%' : '45%' ?>;">Ensayo a Realizar</th>
                    <th style="width: <?= $modoLoteProximo ? '20%' : '25%' ?>;">Fecha de Elaboración</th>
                    <?php if ($modoLoteProximo): ?>
                        <th style="width: 18%;">Edad / Fecha Ensayo</th>
                    <?php endif; ?>
                    <th style="width: <?= $modoLoteProximo ? '24%' : '30%' ?>;">Código de la muestra</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($muestrasLote)): ?>
                    <?php foreach ($muestrasLote as $m): ?>
                        <tr>
                            <td style="text-align: left; font-weight: 600; padding-left: 15px;">
                                <?= htmlspecialchars($m['nombre_ensayo'] ?? ($ensayos[0]['descripcion_ensayo'] ?? 'Ensayo Estándar')) ?>
                                <?php if ($modoDiaCompleto && !empty($m['numero_registro'])): ?>
                                    <div style="font-size: 10.5px; color: #475569; font-weight: 500;">Reg. <?= htmlspecialchars((string)$m['numero_registro'], ENT_QUOTES, 'UTF-8') ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= !empty($m['fecha_elaboracion']) ? date('Y-m-d', strtotime($m['fecha_elaboracion'])) : date('Y-m-d') ?>
                            </td>
                            <?php if ($modoLoteProximo): ?>
                                <td style="font-weight: 600;">
                                    <?= !empty($m['edad_dias']) ? ((int)$m['edad_dias'] . 'd · ') : '' ?><?= !empty($m['fecha_ensayo']) ? htmlspecialchars(date('Y-m-d', strtotime((string)$m['fecha_ensayo'])), ENT_QUOTES, 'UTF-8') : '--' ?>
                                </td>
                            <?php endif; ?>
                            <td style="font-family: monospace; font-weight: 800; font-size: 13.5px; color: #0f172a;">
                                <?= htmlspecialchars($m['codigo_muestra'] ?? 'MS-0001-26') ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php elseif ($modoLoteProximo): ?>
                    <tr>
                        <td colspan="4" style="text-align: center; padding: 22px; color: #475569; font-style: italic;">
                            No hay muestras próximas a ensayar programadas para este lote / período.
                        </td>
                    </tr>
                <?php else: ?>
                    <tr>
                        <td style="text-align: left; font-weight: 600; padding-left: 15px;">
                            <?= htmlspecialchars($ensayos[0]['descripcion_ensayo'] ?? 'Ensayo Estándar') ?>
                        </td>
                        <td><?= date('Y-m-d') ?></td>
                        <td style="font-family: monospace; font-weight: 800; font-size: 13.5px;">
                            <?= htmlspecialchars($recepcion['codigo_muestra'] ?? 'MS-0001-26') ?>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- SECCIÓN DE OBSERVACIONES -->
        <div class="seccion-observaciones">
            <strong>OBSERVACIONES:</strong><br>
            <div>
                <?php if (!empty($hoja['codigo_documento'])): ?>
                    <?= htmlspecialchars($hoja['codigo_documento']) ?>
                <?php else: ?>
                    CYCSA-RT-FM-13
                <?php endif; ?>
                <?php if (!empty($recepcion['observaciones'])): ?>
                    - <?= htmlspecialchars($recepcion['observaciones']) ?>
                <?php endif; ?>
                <?php if (!empty($hoja['observaciones'])): ?>
                    - <?= htmlspecialchars($hoja['observaciones']) ?>
                <?php endif; ?>
            </div>
            <div style="margin-top: 4px; color: #475569; font-family: monospace; font-weight: 700;">
                Identificación Laboratorio: <?= htmlspecialchars($codigoIdFm60, ENT_QUOTES, 'UTF-8') ?>
            </div>
        </div>

        <!-- FIRMAS DE CUSTODIA ISO 17025 -->
        <div class="bloque-firmas">
            <!-- Primera Fila: Entrega y Recepción Inicial -->
            <div class="fila-firmas">
                <div>
                    <div style="height: 50px;"></div>
                    <div class="linea-firma">Firma de quien entrega la muestra</div>
                </div>
                <div>
                    <div style="height: 50px;"></div>
                    <div class="linea-firma">Firma de quien recibe la muestra</div>
                </div>
            </div>

            <!-- Segunda Fila: Entrega y Recepción Finalizada -->
            <div class="fila-firmas" style="margin-bottom: 0;">
                <div>
                    <div style="height: 50px;"></div>
                    <div class="linea-firma">Firma de quien entrega la muestra finalizada</div>
                </div>
                <div>
                    <div style="height: 50px;"></div>
                    <div class="linea-firma">Firma de quien recibe la muestra finalizada</div>
                </div>
            </div>
        </div>

        <div class="pie-pagina-doc">
            Página 1 de 1
        </div>
    </div>

</body>
</html>