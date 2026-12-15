<?php
// Vista de Operaciones: Visualización del Documento Oficial RT-FM-22 ya terminado con TODOS los datos (Recepción + Técnico)
$esSupervisor = function_exists('esSupervisorOperacionesCYCSA')
    ? esSupervisorOperacionesCYCSA()
    : in_array((int)($_SESSION['usuario_rol'] ?? 0), [1, 2, 3], true);

$idDetalleActivo = (int)($detalle['id'] ?? ($idDetalle ?? 0));
$idHojaActivo = (int)($idHoja ?? ($detalle['id_hoja'] ?? ($_GET['id_hoja'] ?? 0)));
$qsHojaDoc = $idHojaActivo > 0 ? ('&id_hoja=' . $idHojaActivo) : '';
$idOsActivo = (int)($detalle['id_os'] ?? 0);
$archivoMd = (string)($detalle['archivo_markdown'] ?? '');
$revisionInfo = obtenerEstadoRevisionMatriz($detalle['resultados_json'] ?? '');
$ccMatrizInfo = obtenerEstadoControlCalidadMatriz($detalle['resultados_json'] ?? '');
$csrfToken = (string)($_SESSION['csrf_token'] ?? '');
$estadoRecepcionDoc = (string)($estadoRecepcionDoc ?? ($idHojaActivo > 0 ? 'borrador' : 'aprobada'));
$motivoDevRecepcionDoc = (string)($motivoDevRecepcionDoc ?? '');
$esCompactacionDoc = !empty($esCompactacionDoc) || (function_exists('esItemCompactacion') && esItemCompactacion($detalle));
$ensayosHojaDoc = is_array($ensayosHojaDoc ?? null) ? $ensayosHojaDoc : [];

$recepcionAprobadaDoc = ($estadoRecepcionDoc === 'aprobada');
$tecnicoAprobadoDoc = ($revisionInfo['estado'] === 'aprobada') || $esCompactacionDoc;
$documentoCompletoAprobado = $recepcionAprobadaDoc && ($revisionInfo['estado'] === 'aprobada' || $esCompactacionDoc);
$puedeAprobarDocumentoFinal = $esSupervisor
    && !$documentoCompletoAprobado
    && ($esCompactacionDoc || !empty($revisionInfo['tiene_resultados']) || !empty($revisionInfo['puede_aprobar']));
$puedeDevolverDocumentoFinal = $esSupervisor && !$documentoCompletoAprobado;

$etiquetaRecDoc = match ($estadoRecepcionDoc) {
    'aprobada' => ['clase' => 'cy-pill-ok', 'texto' => 'Recepción: Aprobada'],
    'en_revision' => ['clase' => 'cy-pill-warn', 'texto' => 'Recepción: En revisión'],
    'devuelta' => ['clase' => 'cy-pill-danger', 'texto' => 'Recepción: Devuelta'],
    default => ['clase' => 'cy-pill-pend', 'texto' => 'Recepción: Pendiente'],
};
$etiquetaTecDoc = $esCompactacionDoc
    ? ['clase' => 'cy-pill-pend', 'texto' => 'Técnico: No aplica (Compactación)']
    : match ((string)($revisionInfo['estado'] ?? 'pendiente')) {
        'aprobada' => ['clase' => 'cy-pill-ok', 'texto' => 'Técnico: Aprobada'],
        'en_revision' => ['clase' => 'cy-pill-warn', 'texto' => 'Técnico: En revisión'],
        'devuelta' => ['clase' => 'cy-pill-danger', 'texto' => 'Técnico: Devuelta'],
        'borrador' => ['clase' => 'cy-pill-warn', 'texto' => 'Técnico: En captura'],
        default => ['clase' => 'cy-pill-pend', 'texto' => 'Técnico: Pendiente'],
    };

$filas = $filasDocumento ?? [];
$columnas = $columnasDocumento ?? [];
$columnMethods = (isset($schemaInfo['column_methods']) && is_array($schemaInfo['column_methods'])) ? $schemaInfo['column_methods'] : [];
$tieneColumnaMetodoIntegradaDoc = false;
foreach ($columnas as $colChkDoc) {
    if (function_exists('normalizarTextoClavePHP') && stripos(normalizarTextoClavePHP((string)$colChkDoc), 'metododeensayo') !== false) {
        $tieneColumnaMetodoIntegradaDoc = true;
        break;
    }
}
$tieneMetodos = !$tieneColumnaMetodoIntegradaDoc && !empty(array_filter($columnMethods, static fn($m) => trim((string)$m) !== ''));
$hasSampleColsDoc = count($columnas) >= 2 && (stripos((string)$columnas[0], 'código') !== false || stripos((string)$columnas[0], 'codigo') !== false || stripos((string)$columnas[0], 'lab') !== false);
$spanMetodoDoc = $hasSampleColsDoc ? 2 : 1;
$startColIdxDoc = $hasSampleColsDoc ? 2 : 1;
$aliases = (isset($schemaInfo['column_aliases']) && is_array($schemaInfo['column_aliases'])) ? $schemaInfo['column_aliases'] : [];

$cliInfNom = (string)($metadatos['cliente_nombre'] ?? ($detalle['cliente_nombre'] ?? ''));
$cliMail = (string)($detalle['cliente_email'] ?? '');
$codOS = (string)($detalle['codigo_os'] ?? '');
$descEns = (string)($detalle['descripcion_ensayo'] ?? '');
$versionActualNum = (int)($versionActual ?? 1);
$disclaimerDefault = (string)($schemaInfo['disclaimer'] ?? 'Consultoría y Construcción SA.CYCSA es responsable únicamente de la exactitud de los resultados realizados en las muestras recibidas y tomadas en campo. No se debe de reproducir este informe de ensayo sin la aprobación formal de Consultoría y Construcción SA. CYCSA. ** Información Proporcionada por el cliente');
$disclaimerOficial = (array_key_exists('disclaimer_personalizado', $metadatos) && $metadatos['disclaimer_personalizado'] !== null)
    ? (string)$metadatos['disclaimer_personalizado']
    : $disclaimerDefault;
$notasDefault = (isset($schemaInfo['notas']) && is_array($schemaInfo['notas'])) ? $schemaInfo['notas'] : [];
$notasOficiales = !empty($metadatos['notas_informe_personalizadas'])
    ? (is_array($metadatos['notas_informe'] ?? null) ? $metadatos['notas_informe'] : [])
    : $notasDefault;
$notasTextoEditable = implode("\n", array_map(static fn($n) => trim((string)$n), $notasOficiales));
$orientacionDoc = !empty($detalle['orientacion'])
    ? strtolower(trim((string)$detalle['orientacion']))
    : (!empty($schemaInfo['orientacion']) ? strtolower(trim((string)$schemaInfo['orientacion'])) : 'horizontal');
$esVerticalDoc = ($orientacionDoc === 'vertical');
$paginasDocOficial = function_exists('paginarFilasInformeOficial')
    ? paginarFilasInformeOficial($filas, $esVerticalDoc, count($notasOficiales))
    : [['pagina' => 1, 'total_paginas' => 1, 'offset_inicio' => 0, 'filas' => $filas, 'es_primera' => true, 'es_ultima' => true]];
$totalPaginasDoc = count($paginasDocOficial);
$mapaAsteriscosDoc = function_exists('resolverMapaAsteriscosColumnas')
    ? resolverMapaAsteriscosColumnas($metadatos)
    : ['mapa' => [], 'mapa_raw' => [], 'legacy' => []];
$mapaAsteriscosInicialDoc = [];
foreach ($columnas as $colAstInit) {
    $colAstBase = (stripos((string)$colAstInit, 'P.V.S') !== false || stripos((string)$colAstInit, 'volum') !== false)
        ? str_replace(['kg/cm²', 'kg/cm2'], 'kg/m³', (string)$colAstInit)
        : (string)$colAstInit;
    $mAstInit = function_exists('obtenerMarcaAsteriscoColumna')
        ? obtenerMarcaAsteriscoColumna($colAstBase, $mapaAsteriscosDoc)
        : ['marca' => '', 'estilo' => 'none'];
    if ($mAstInit['marca'] === '*' || $mAstInit['marca'] === '**') {
        $mapaAsteriscosInicialDoc[$colAstBase] = $mAstInit['marca'];
    }
}
?>
<link rel="stylesheet" href="/Cycsa/publico/css/cycsa-sobrio.css">
<style>
    .doc-term-wrap { width: 100%; max-width: 100%; margin: 0; padding: 0 0 40px 0; box-sizing: border-box; }
    .doc-top-bar {
        position: sticky; top: 0; z-index: 1015;
        background: #ffffff; border-bottom: 1px solid #e2e8f0;
        padding: 12px 18px; margin: 0 0 18px 0; border-radius: 10px;
        display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;
    }
    .doc-sheet {
        background: #ffffff; border: 1px solid #cbd5e1; border-radius: 10px;
        padding: 26px 30px; box-shadow: 0 2px 10px rgba(15, 23, 42, 0.05);
        font-family: Arial, Helvetica, sans-serif;
    }
    .doc-header {
        display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap;
        border-bottom: 5px solid #263f81; padding-bottom: 14px; margin-bottom: 18px;
    }
    .doc-meta-table {
        width: 100%; border-collapse: collapse; margin-bottom: 18px; font-size: 13px; color: #000000;
    }
    .doc-meta-table td { padding: 3px 6px; vertical-align: top; line-height: 1.38; }
    .doc-meta-lbl { font-weight: 700; color: #000000; white-space: nowrap; width: 19%; }
    .doc-meta-v { color: #000000; width: 31%; word-break: break-word; }
    .doc-table-wrap { width: 100%; overflow-x: auto; border: 1px solid #000000; }
    .doc-table { width: 100%; border-collapse: collapse; font-size: 13px; color: #000000; }
    .doc-table thead th {
        background: #ffffff; color: #000000; font-weight: 700; padding: 8px 6px;
        border: 1px solid #000000; text-align: center; vertical-align: middle; white-space: normal; word-wrap: break-word;
    }
    .doc-table thead tr.row-origen th { font-size: 10.5px; padding: 4px 6px; text-transform: uppercase; letter-spacing: 0.03em; border-color: #cbd5e1; }
    .doc-table thead tr.row-metodos th { font-size: 11px; background: #ffffff; color: #000000; font-weight: 400; padding: 5px 6px; }
    .doc-table thead tr.row-metodos th.th-metodo-lbl { font-weight: 700; }
    .doc-table tbody td {
        padding: 7px 6px; border: 1px solid #000000;
        color: #000000; text-align: center; vertical-align: middle; white-space: normal; word-wrap: break-word;
    }
    .doc-col-rec-badge { background: #fff7ed !important; color: #9a3412 !important; }
    .doc-col-tec-badge { background: #eff6ff !important; color: #1e40af !important; }
    .doc-col-id-badge { background: #f1f5f9 !important; color: #334155 !important; }
    .doc-col-ast-bar {
        display: flex; flex-direction: column; gap: 8px;
        margin-bottom: 10px; padding: 10px 14px;
        background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 8px;
    }
    .doc-col-ast-top {
        display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;
    }
    .doc-col-ast-chip {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 2px 8px; border-radius: 999px; font-size: 11.5px; font-weight: 600;
        background: #eff6ff; color: #1e3a8a; border: 1px solid #bfdbfe;
    }
    .doc-col-ast-chip button {
        border: 0; background: transparent; color: #1e3a8a; font-weight: 700;
        cursor: pointer; padding: 0 2px; line-height: 1;
    }
    .doc-col-ast-chip button:hover { color: #b91c1c; }
    .doc-col-selectable { cursor: pointer; user-select: none; transition: background-color 0.12s ease; }
    .doc-table thead th.doc-col-selectable:hover { background-color: #f1f5f9 !important; }
    .doc-table thead th.doc-col-selected {
        background-color: #dbeafe !important;
        box-shadow: inset 0 2px 0 #1d4ed8, inset 0 -2px 0 #1d4ed8;
    }
    .doc-table tbody td.doc-col-selected {
        background-color: #eff6ff !important;
    }
    .doc-footer-notes { margin-top: 16px; font-size: 12px; color: #000000; line-height: 1.45; }
    .doc-barra-azul-pie { height: 5px; background: #263f81; margin-top: 18px; }
    .modal-premium { display: none; position: fixed; z-index: 1060; inset: 0; overflow: auto; background: rgba(17, 24, 39, 0.35); }
    .modal-premium-content { background: #ffffff; margin: 5% auto; padding: 24px 28px; border: 1px solid #e2e8f0; border-radius: 10px; width: min(560px, 94vw); }
    .btn-cerrar { background: none; border: 0; color: #64748b; font-size: 20px; line-height: 1; cursor: pointer; padding: 4px 8px; }
    .doc-dev-option {
        display: flex; align-items: flex-start; gap: 10px; padding: 10px 12px;
        border: 1.5px solid #cbd5e1; border-radius: 8px; cursor: pointer; margin-bottom: 8px;
        background: #ffffff; transition: border-color 0.15s, background-color 0.15s;
    }
    .doc-dev-option:hover { border-color: #1F3864; background: #f8fafc; }
    .doc-dev-option input[type="radio"] { margin-top: 3px; accent-color: #1F3864; }
    .doc-dev-option.opt-rec { border-left: 4px solid #d97706; }
    .doc-dev-option.opt-tec { border-left: 4px solid #1e40af; }
    .doc-dev-option.opt-amb { border-left: 4px solid #b91c1c; }
    .doc-ensayos-bar {
        background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px;
        padding: 8px 14px; margin-bottom: 14px; display: flex; align-items: center; flex-wrap: wrap; gap: 8px;
    }
</style>

<div class="doc-term-wrap">
    <?php if (!empty($exito)): ?>
        <div class="cy-note mb-3 d-flex align-items-center gap-2" role="status">
            <span class="cy-pill cy-pill-ok">Listo</span>
            <span><?= htmlspecialchars((string)$exito, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
    <?php endif; ?>
    <?php if (!empty($error)): ?>
        <div class="cy-note mb-3 d-flex align-items-center gap-2" role="alert">
            <span class="cy-pill cy-pill-danger">Aviso</span>
            <span><?= htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
    <?php endif; ?>

    <!-- Barra superior de acciones sobre el documento terminado -->
    <div class="doc-top-bar">
        <div class="d-flex align-items-center gap-3 flex-wrap">
            <a href="<?= $idOsActivo > 0 ? '/Cycsa/publico/operaciones/ver?id_os=' . $idOsActivo : '/Cycsa/publico/operaciones' ?>" class="btn btn-outline-secondary btn-sm">
                <i class="fa-solid fa-arrow-left me-1"></i> Volver a Operaciones
            </a>
            <div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <strong style="font-size: 16px; color: #111827;"><?= htmlspecialchars($codOS, ENT_QUOTES, 'UTF-8') ?></strong>
                    <span class="cy-pill <?= $etiquetaRecDoc['clase'] ?>"><?= htmlspecialchars($etiquetaRecDoc['texto'], ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="cy-pill <?= $etiquetaTecDoc['clase'] ?>"><?= htmlspecialchars($etiquetaTecDoc['texto'], ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="cy-meta">Documento oficial · <?= count($filas) ?> muestra(s) · <?= $totalPaginasDoc ?> hoja<?= $totalPaginasDoc === 1 ? '' : 's' ?> · v<?= $versionActualNum ?></span>
                </div>
                <div class="cy-meta"><?= htmlspecialchars($descEns, ENT_QUOTES, 'UTF-8') ?></div>
            </div>
        </div>

        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php if ($puedeAprobarDocumentoFinal): ?>
                <?php if ($ccMatrizInfo['tiene_replicas'] && !$ccMatrizInfo['puede_aprobar']): ?>
                    <button type="button" class="btn btn-outline-secondary btn-sm" disabled title="<?= htmlspecialchars((string)$ccMatrizInfo['motivo_bloqueo'], ENT_QUOTES, 'UTF-8') ?>">
                        <i class="fa-solid fa-lock me-1"></i> Aprobar (CC pendiente)
                    </button>
                <?php else: ?>
                    <button type="button" class="btn btn-primary btn-sm" id="btnDocAprobarFinal" onclick="document.getElementById('modalDocAprobar').style.display='block'">
                        <i class="fa-solid fa-circle-check me-1"></i> Aprobar documento
                    </button>
                <?php endif; ?>
            <?php elseif ($esSupervisor && !$recepcionAprobadaDoc && $idHojaActivo > 0): ?>
                <form method="POST" action="/Cycsa/publico/operaciones/aprobar-recepcion" class="m-0 d-inline">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="id_hoja" value="<?= $idHojaActivo ?>">
                    <input type="hidden" name="redirect_to" value="/Cycsa/publico/operaciones/documento?id_detalle=<?= $idDetalleActivo ?><?= $qsHojaDoc ?>">
                    <button type="submit" class="btn btn-outline-secondary btn-sm" title="Aprobar únicamente los datos de Recepción mientras el técnico completa su parte">
                        <i class="fa-solid fa-check me-1"></i> Aprobar solo Recepción
                    </button>
                </form>
            <?php endif; ?>

            <?php if ($puedeDevolverDocumentoFinal): ?>
                <button type="button" class="btn btn-outline-danger btn-sm" id="btnDocDevolverResponsable" onclick="document.getElementById('modalDocDevolver').style.display='block'">
                    <i class="fa-solid fa-rotate-left me-1"></i> Devolver para corregir
                </button>
            <?php endif; ?>

            <a href="/Cycsa/publico/operaciones/imprimir-matriz?id_detalle=<?= $idDetalleActivo ?><?= $qsHojaDoc ?>" target="_blank" class="btn btn-outline-secondary btn-sm">
                <i class="fa-solid fa-print me-1"></i> Imprimir RT-FM-22
            </a>
            <a href="/Cycsa/publico/operaciones/descargar-matriz-pdf?id_detalle=<?= $idDetalleActivo ?><?= $qsHojaDoc ?>" target="_blank" class="btn btn-outline-secondary btn-sm">
                <i class="fa-solid fa-file-pdf me-1"></i> Descargar PDF
            </a>

            <?php if ($revisionInfo['estado'] === 'aprobada' || ($esCompactacionDoc && $recepcionAprobadaDoc)): ?>
                <?php if (isset($pagoAutorizadoEnvio) && !$pagoAutorizadoEnvio): ?>
                    <button type="button" class="btn btn-outline-secondary btn-sm" disabled title="El cliente no ha pagado; no se pueden enviar resultados">
                        <i class="fa-solid fa-lock me-1"></i> Enviar al cliente (Pago pendiente)
                    </button>
                <?php else: ?>
                    <button type="button" class="btn btn-primary btn-sm" onclick="document.getElementById('modalDocEnviar').style.display='block'">
                        <i class="fa-solid fa-paper-plane me-1"></i> Enviar al cliente
                    </button>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ($esSupervisor): ?>
                <a href="/Cycsa/publico/operaciones/captura-matriz?id_detalle=<?= $idDetalleActivo ?><?= $qsHojaDoc ?>" class="btn btn-outline-secondary btn-sm" title="Editar encabezado o ajustes administrativos">
                    <i class="fa-solid fa-sliders me-1"></i> Editar encabezado
                </a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (count($ensayosHojaDoc) > 1): ?>
    <div class="doc-ensayos-bar" id="barra-ensayos-documento">
        <span style="font-size: 12.5px; font-weight: 700; color: #1F3864;">
            <i class="fa-solid fa-layer-group me-1"></i> Ensayos de esta O/S (<?= count($ensayosHojaDoc) ?>):
        </span>
        <?php foreach ($ensayosHojaDoc as $eDoc):
            $esActEDoc = ((int)$eDoc['id'] === $idDetalleActivo);
            $urlEDoc = '/Cycsa/publico/operaciones/documento?id_detalle=' . (int)$eDoc['id'] . $qsHojaDoc;
        ?>
            <a href="<?= htmlspecialchars($urlEDoc, ENT_QUOTES, 'UTF-8') ?>"
               style="padding: 4px 10px; border-radius: 6px; font-size: 12.5px; font-weight: 600; text-decoration: none; border: 1px solid <?= $esActEDoc ? '#1F3864' : '#cbd5e1' ?>; background: <?= $esActEDoc ? '#1F3864' : '#f8fafc' ?>; color: <?= $esActEDoc ? '#ffffff' : '#334155' ?>;">
                <?= htmlspecialchars((string)$eDoc['descripcion'], ENT_QUOTES, 'UTF-8') ?>
            </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if ($estadoRecepcionDoc === 'devuelta' && $motivoDevRecepcionDoc !== ''): ?>
    <div class="cy-note mb-3 d-flex align-items-start gap-2" role="alert" style="border-left: 4px solid #d97706;">
        <span class="cy-pill cy-pill-danger">Devuelto a Recepción</span>
        <span><strong>Observación activa para Recepción (O/S):</strong> <?= htmlspecialchars($motivoDevRecepcionDoc, ENT_QUOTES, 'UTF-8') ?></span>
    </div>
    <?php endif; ?>
    <?php if (($revisionInfo['estado'] ?? '') === 'devuelta' && !empty($revisionInfo['motivo_devolucion'])): ?>
    <div class="cy-note mb-3 d-flex align-items-start gap-2" role="alert" style="border-left: 4px solid #1e40af;">
        <span class="cy-pill cy-pill-danger">Devuelto al Técnico</span>
        <span><strong>Observación activa para Captura Técnica (Lab):</strong> <?= htmlspecialchars((string)$revisionInfo['motivo_devolucion'], ENT_QUOTES, 'UTF-8') ?></span>
    </div>
    <?php endif; ?>

    <!-- Hoja Oficial Completa RT-FM-22 (Visualización fiel al Formato Oficial Unificado CYCSA) -->
    <div class="doc-sheet" id="documento-oficial-terminado">
        <div class="doc-header">
            <div class="d-flex align-items-center gap-3" style="min-width: 165px;">
                <img src="/Cycsa/publico/img/logo.png" alt="CYCSA" style="height: 60px; max-width: 195px; object-fit: contain;">
            </div>
            <div style="text-align: center; flex: 1; min-width: 240px;">
                <h1 style="margin: 0; font-size: 19px; font-weight: 700; color: #000000; text-transform: uppercase; letter-spacing: 0.4px;">
                    <?= htmlspecialchars((string)($schemaInfo['titulo_informe'] ?? 'INFORME DE ENSAYO'), ENT_QUOTES, 'UTF-8') ?>
                </h1>
                <div style="font-size: 14.5px; font-weight: 600; color: #000000; margin-top: 3px;">
                    <?= htmlspecialchars((string)($codigoInformeConsecutivo ?? ''), ENT_QUOTES, 'UTF-8') ?>
                </div>
                <div style="font-size: 11.5px; font-weight: 400; color: #000000; margin-top: 2px;">
                    <?= htmlspecialchars((string)($metadatos['codigo_formato'] ?? 'CYCSA-RT-FM-22'), ENT_QUOTES, 'UTF-8') ?>
                </div>
            </div>
            <div style="text-align: right; min-width: 165px;">
                <?php if (!empty($metadatos['logo_acreditacion'])): ?>
                    <img src="<?= htmlspecialchars((string)$metadatos['logo_acreditacion'], ENT_QUOTES, 'UTF-8') ?>" alt="PJLA Testing Accreditation # 134013" style="height: 68px; max-width: 155px; object-fit: contain;">
                <?php endif; ?>
            </div>
        </div>

        <!-- Metadatos oficiales 2 columnas en el orden exacto de los formatos CYCSA -->
        <table class="doc-meta-table">
            <tr>
                <td class="doc-meta-lbl">** Nombre del cliente:</td>
                <td class="doc-meta-v"><?= htmlspecialchars((string)($metadatos['cliente_nombre'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td>
                <td class="doc-meta-lbl">** Proyecto:</td>
                <td class="doc-meta-v"><?= htmlspecialchars((string)($metadatos['proyecto'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
            <tr>
                <td class="doc-meta-lbl">** Dirección:</td>
                <td class="doc-meta-v"><?= htmlspecialchars((string)($metadatos['cliente_direccion'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td>
                <td class="doc-meta-lbl">** Fecha muestreo:</td>
                <td class="doc-meta-v"><?= htmlspecialchars((string)($metadatos['fecha_muestreo'] ?: '—'), ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
            <tr>
                <td class="doc-meta-lbl">Fecha recepción ítems de ensayo:</td>
                <td class="doc-meta-v"><?= htmlspecialchars((string)($metadatos['fecha_ingreso'] ?: '—'), ENT_QUOTES, 'UTF-8') ?></td>
                <td class="doc-meta-lbl">Fecha de ejecución:</td>
                <td class="doc-meta-v"><?= htmlspecialchars((string)($metadatos['fecha_ejecucion'] ?: '—'), ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
            <tr>
                <td class="doc-meta-lbl">Tipo de muestra:</td>
                <td class="doc-meta-v"><?= htmlspecialchars((string)($metadatos['tipo_muestra'] ?: '—'), ENT_QUOTES, 'UTF-8') ?></td>
                <td class="doc-meta-lbl">Fecha de emisión del informe:</td>
                <td class="doc-meta-v"><?= htmlspecialchars((string)($metadatos['fecha_emision'] ?: '—'), ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
            <tr>
                <td class="doc-meta-lbl">** Procedimiento de muestreo:</td>
                <td class="doc-meta-v"><?= htmlspecialchars((string)($metadatos['procedimiento_muestreo'] ?: '—'), ENT_QUOTES, 'UTF-8') ?></td>
                <td class="doc-meta-lbl">Muestra tomada por:</td>
                <td class="doc-meta-v"><?= htmlspecialchars((string)($metadatos['muestra_tomada_por'] ?: '—'), ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
            <tr>
                <td class="doc-meta-lbl" rowspan="3">Ensayo realizado:</td>
                <td class="doc-meta-v" rowspan="3"><?= nl2br(htmlspecialchars((string)($metadatos['ensayo_realizado'] ?: $descEns), ENT_QUOTES, 'UTF-8')) ?></td>
                <td class="doc-meta-lbl">Ensayado por:</td>
                <td class="doc-meta-v"><?= htmlspecialchars((string)($metadatos['ensayado_por'] ?? 'Personal Técnico de Laboratorio'), ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
            <tr>
                <td class="doc-meta-lbl">** Ubicación:</td>
                <td class="doc-meta-v"><?= htmlspecialchars((string)($metadatos['ubicacion'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
            <tr>
                <td class="doc-meta-lbl">Método de muestreo:</td>
                <td class="doc-meta-v"><?= htmlspecialchars((string)($metadatos['metodo_muestreo'] ?: '—'), ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
        </table>

        <!-- Apartado Editable de Cláusula y Notas del Informe (Arriba de la Tabla) -->
        <div id="panel-notas-documento-arriba" style="margin-bottom: 18px; padding: 14px 18px; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 8px;">
            <form method="POST" action="/Cycsa/publico/operaciones/guardar-notas-documento">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="id_detalle" value="<?= $idDetalleActivo ?>">
                <input type="hidden" name="id_hoja" value="<?= $idHojaActivo ?>">
                <input type="hidden" name="redirect_to" value="/Cycsa/publico/operaciones/documento?id_detalle=<?= $idDetalleActivo ?><?= $qsHojaDoc ?>">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                    <div style="font-size: 13.5px; font-weight: 700; color: #1F3864;">
                        <i class="fa-solid fa-pen-to-square me-1"></i> Notas y Cláusula del Informe (Editable)
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="fa-solid fa-floppy-disk me-1"></i> Guardar notas
                    </button>
                </div>
                <div class="row g-2">
                    <div class="col-12 col-lg-7">
                        <label for="doc_disclaimer_personalizado" class="form-label mb-1" style="font-size: 12.5px; font-weight: 600; color: #334155;">Cláusula oficial / Responsabilidad</label>
                        <textarea id="doc_disclaimer_personalizado" name="disclaimer_personalizado" rows="2" class="form-control form-control-sm" style="font-size: 12.5px;"><?= htmlspecialchars($disclaimerOficial, ENT_QUOTES, 'UTF-8') ?></textarea>
                    </div>
                    <div class="col-12 col-lg-5">
                        <label for="doc_notas_informe" class="form-label mb-1" style="font-size: 12.5px; font-weight: 600; color: #334155;">Notas del ensayo (una por línea)</label>
                        <textarea id="doc_notas_informe" name="notas_informe" rows="2" class="form-control form-control-sm" style="font-size: 12.5px;" placeholder='Ej. Nota: Ensayos realizados in Situ: Ensayo "CYCSA-PE-09" "CYCSA-PE-27"'><?= htmlspecialchars($notasTextoEditable, ENT_QUOTES, 'UTF-8') ?></textarea>
                    </div>
                </div>
                <?php if (!empty($metadatos['equipo_marca']) || !empty($metadatos['equipo_modelo']) || !empty($metadatos['nota_aditivos']) || !empty($metadatos['observaciones_pendientes'])): ?>
                    <div class="mt-2 pt-2 border-top" style="font-size: 12.5px; color: #475569; line-height: 1.5;">
                        <?php if (!empty($metadatos['equipo_marca']) || !empty($metadatos['equipo_modelo'])): ?>
                            <div>
                                <strong>Nota 1:</strong> Muestra tomada con equipo <?= htmlspecialchars((string)($metadatos['equipo_marca'] ?? ''), ENT_QUOTES, 'UTF-8') ?>,
                                Modelo: <?= htmlspecialchars((string)($metadatos['equipo_modelo'] ?? ''), ENT_QUOTES, 'UTF-8') ?>,
                                N/S: <?= htmlspecialchars((string)($metadatos['equipo_serie'] ?? ''), ENT_QUOTES, 'UTF-8') ?> <?= htmlspecialchars((string)($metadatos['equipo_codigo'] ?? ''), ENT_QUOTES, 'UTF-8') ?>.
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($metadatos['nota_aditivos'])): ?>
                            <div><strong>Aditivos:</strong> <?= htmlspecialchars((string)$metadatos['nota_aditivos'], ENT_QUOTES, 'UTF-8') ?></div>
                        <?php endif; ?>
                        <?php if (!empty($metadatos['observaciones_pendientes'])): ?>
                            <div><strong>Observaciones:</strong> <?= htmlspecialchars((string)$metadatos['observaciones_pendientes'], ENT_QUOTES, 'UTF-8') ?></div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </form>
        </div>

        <!-- Tabla Oficial Completa con TODOS los datos unidos (Recepción + Técnico) y Paginación por Hoja Oficial -->
        <?php if ($totalPaginasDoc > 1): ?>
        <div id="barra-paginacion-doc-oficial" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 10px; padding: 9px 14px; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 8px;">
            <div style="font-size: 13px; color: #1F3864; font-weight: 700;">
                <i class="fa-solid fa-copy me-1"></i>
                Distribución automática en <?= $totalPaginasDoc ?> hojas oficiales (<?= count($filas) ?> muestras)
            </div>
            <div class="d-flex align-items-center gap-1 flex-wrap" id="doc-hojas-btns">
                <button type="button" class="btn btn-primary btn-sm" data-doc-hoja="todas" onclick="filtrarHojaDocOficial('todas', this)">
                    Todas (<?= count($filas) ?>)
                </button>
                <?php foreach ($paginasDocOficial as $pgBtn):
                    $pNumBtn = (int)$pgBtn['pagina'];
                    $rIniBtn = (int)$pgBtn['offset_inicio'] + 1;
                    $rFinBtn = (int)$pgBtn['offset_inicio'] + count($pgBtn['filas']);
                ?>
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-doc-hoja="<?= $pNumBtn ?>" onclick="filtrarHojaDocOficial('<?= $pNumBtn ?>', this)">
                        Hoja <?= $pNumBtn ?> (#<?= $rIniBtn ?>–#<?= $rFinBtn ?>)
                    </button>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Selector interactivo de asteriscos por columna (* o **) -->
        <div class="doc-col-ast-bar" id="barra-asteriscos-columnas">
            <div class="doc-col-ast-top">
                <div class="d-flex align-items-center gap-2 flex-wrap" style="font-size: 12.5px; color: #1e293b;">
                    <span style="font-weight: 700; color: #1F3864;">
                        <i class="fa-solid fa-asterisk me-1"></i> Asteriscos por columna:
                    </span>
                    <span id="doc-ast-sel-info" style="color: #475569;">
                        Haz clic en cualquier columna de la tabla para seleccionarla completa y elegir <strong>*</strong> o <strong>**</strong>.
                    </span>
                </div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <div class="btn-group btn-group-sm" role="group" aria-label="Asignar asteriscos a columnas seleccionadas">
                        <button type="button" class="btn btn-outline-secondary" id="btnDocAstNinguno" disabled onclick="aplicarAsteriscoColumnasDoc('')" title="Quitar asteriscos de las columnas seleccionadas">
                            Sin *
                        </button>
                        <button type="button" class="btn btn-outline-primary fw-semibold" id="btnDocAstUno" disabled onclick="aplicarAsteriscoColumnasDoc('*')" title="1 asterisco (*): Fuera del alcance de acreditación">
                            * (1 asterisco)
                        </button>
                        <button type="button" class="btn btn-primary fw-semibold" id="btnDocAstDos" disabled onclick="aplicarAsteriscoColumnasDoc('**')" title="2 asteriscos (**): Información proporcionada por el cliente">
                            ** (2 asteriscos)
                        </button>
                    </div>
                    <button type="button" class="btn btn-outline-secondary btn-sm d-none" id="btnDocAstLimpiarSel" onclick="limpiarSeleccionColumnasDoc()">
                        Deseleccionar
                    </button>
                    <span id="doc-ast-status" style="font-size: 12px; font-weight: 600; color: #047857;"></span>
                </div>
            </div>
            <div id="doc-ast-activas-wrap" class="d-flex align-items-center gap-2 flex-wrap <?= empty($mapaAsteriscosInicialDoc) ? 'd-none' : '' ?>" style="font-size: 12px;">
                <span style="color: #64748b; font-weight: 600;">Columnas marcadas:</span>
                <div id="doc-ast-activas-chips" class="d-flex align-items-center gap-1 flex-wrap"></div>
            </div>
        </div>

        <div class="doc-table-wrap">
            <table class="doc-table" id="tabla-documento-terminado">
                <thead>
                    <tr class="row-origen">
                        <?php foreach ($columnas as $colIdx => $col):
                            $colBase = (stripos((string)$col, 'P.V.S') !== false || stripos((string)$col, 'volum') !== false)
                                ? str_replace(['kg/cm²', 'kg/cm2'], 'kg/m³', (string)$col)
                                : (string)$col;
                            $rolCol = clasificarColumnaRecepcionOTecnico((string)$col, $archivoMd);
                            $clsBadge = $rolCol === 'recepcion' ? 'doc-col-rec-badge' : ($rolCol === 'identidad' ? 'doc-col-id-badge' : 'doc-col-tec-badge');
                            $lblRol = $rolCol === 'recepcion' ? 'Recepción (O/S)' : ($rolCol === 'identidad' ? 'Muestra' : 'Técnico (Lab)');
                        ?>
                            <th class="<?= $clsBadge ?> doc-col-selectable"
                                data-col-idx="<?= (int)$colIdx ?>"
                                data-col-name="<?= htmlspecialchars($colBase, ENT_QUOTES, 'UTF-8') ?>"
                                title="Clic para seleccionar toda esta columna"
                                onclick="toggleSeleccionColumnaDoc(<?= (int)$colIdx ?>)"><?= $lblRol ?></th>
                        <?php endforeach; ?>
                    </tr>
                    <?php if ($tieneMetodos): ?>
                    <tr class="row-metodos">
                        <th colspan="<?= $spanMetodoDoc ?>" class="th-metodo-lbl">Método de ensayo</th>
                        <?php foreach (array_slice($columnas, $startColIdxDoc) as $offsetM => $colM):
                            $idxM = $startColIdxDoc + $offsetM;
                        ?>
                            <th class="doc-col-selectable"
                                data-col-idx="<?= (int)$idxM ?>"
                                onclick="toggleSeleccionColumnaDoc(<?= (int)$idxM ?>)"><?= htmlspecialchars((string)($columnMethods[$colM] ?? ''), ENT_QUOTES, 'UTF-8') ?></th>
                        <?php endforeach; ?>
                    </tr>
                    <?php endif; ?>
                    <tr class="row-col-nombres">
                        <?php foreach ($columnas as $colIdx => $col):
                            $colBase = (stripos((string)$col, 'P.V.S') !== false || stripos((string)$col, 'volum') !== false)
                                ? str_replace(['kg/cm²', 'kg/cm2'], 'kg/m³', (string)$col)
                                : (string)$col;
                            $colMostrar = function_exists('formatearEncabezadoConAsterisco')
                                ? formatearEncabezadoConAsterisco($colBase, $mapaAsteriscosDoc)
                                : $colBase;
                        ?>
                            <th class="doc-col-selectable doc-col-header-name"
                                data-col-idx="<?= (int)$colIdx ?>"
                                data-col-name="<?= htmlspecialchars($colBase, ENT_QUOTES, 'UTF-8') ?>"
                                data-raw-label="<?= htmlspecialchars($colBase, ENT_QUOTES, 'UTF-8') ?>"
                                title="Clic para seleccionar toda esta columna y asignar * o **"
                                onclick="toggleSeleccionColumnaDoc(<?= (int)$colIdx ?>)"><?= htmlspecialchars($colMostrar, ENT_QUOTES, 'UTF-8') ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($filas)): ?>
                    <tr>
                        <td colspan="<?= count($columnas) ?>" style="padding: 28px; color: #64748b;">
                            Aún no se registran filas de resultados para este ensayo.
                        </td>
                    </tr>
                    <?php else: ?>
                        <?php foreach ($paginasDocOficial as $pgDoc):
                            $numPgDoc = (int)$pgDoc['pagina'];
                            $offPgDoc = (int)$pgDoc['offset_inicio'];
                            $filasPgDoc = $pgDoc['filas'];
                            $rIniPgDoc = $offPgDoc + 1;
                            $rFinPgDoc = $offPgDoc + count($filasPgDoc);
                        ?>
                            <?php if ($totalPaginasDoc > 1): ?>
                            <tr class="doc-page-divider-row" data-doc-page="<?= $numPgDoc ?>" style="background: #eef2f9 !important;">
                                <td colspan="<?= count($columnas) ?>" style="text-align: left; font-size: 12px; font-weight: 700; color: #1F3864; padding: 6px 12px; border-top: 1.5px solid #94a3b8; border-bottom: 1px solid #cbd5e1;">
                                    Hoja <?= $numPgDoc ?> de <?= $totalPaginasDoc ?> &middot; Muestras #<?= $rIniPgDoc ?> a #<?= $rFinPgDoc ?>
                                </td>
                            </tr>
                            <?php endif; ?>
                            <?php foreach ($filasPgDoc as $fila): ?>
                            <tr class="doc-sample-row" data-doc-page="<?= $numPgDoc ?>">
                                <?php foreach ($columnas as $colIdx => $col):
                                    $colBase = (stripos((string)$col, 'P.V.S') !== false || stripos((string)$col, 'volum') !== false)
                                        ? str_replace(['kg/cm²', 'kg/cm2'], 'kg/m³', (string)$col)
                                        : (string)$col;
                                    $calcCol = $aliases[$col] ?? $col;
                                    $valRaw = buscarValorEnFilaPHP($fila, (string)$col);
                                    if ($valRaw === '' && $calcCol !== $col) {
                                        $valRaw = buscarValorEnFilaPHP($fila, (string)$calcCol);
                                    }
                                    $esColCodDoc = ($col === 'Código laboratorio' || $col === 'Codigo Lab');
                                    if ($esColCodDoc && $valRaw !== '' && function_exists('formatearCodigoMuestraVersionado')) {
                                        $mapaVerDoc = is_array($mapaVersionesMuestrasDoc ?? null) ? $mapaVersionesMuestrasDoc : [];
                                        $verCeldaDoc = function_exists('resolverVersionMuestraParaCodigo')
                                            ? resolverVersionMuestraParaCodigo((string)$valRaw, $mapaVerDoc, $versionActualNum)
                                            : $versionActualNum;
                                        if ($verCeldaDoc > 1) {
                                            $valRaw = formatearCodigoMuestraVersionado((string)$valRaw, $verCeldaDoc);
                                        }
                                    }
                                    $valMostrar = ($valRaw !== '' && function_exists('formatearValorCeldaConAsterisco'))
                                        ? formatearValorCeldaConAsterisco((string)$valRaw, $colBase, $mapaAsteriscosDoc)
                                        : (string)$valRaw;
                                ?>
                                    <td class="doc-col-selectable"
                                        data-col-idx="<?= (int)$colIdx ?>"
                                        data-col-name="<?= htmlspecialchars($colBase, ENT_QUOTES, 'UTF-8') ?>"
                                        data-raw-val="<?= htmlspecialchars((string)$valRaw, ENT_QUOTES, 'UTF-8') ?>"
                                        onclick="toggleSeleccionColumnaDoc(<?= (int)$colIdx ?>)"
                                        style="<?= $col === 'Código laboratorio' ? 'font-weight: 700;' : '' ?>">
                                        <?= htmlspecialchars($valMostrar !== '' ? $valMostrar : '—', ENT_QUOTES, 'UTF-8') ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <script>
        (function() {
            const columnasDocLista = <?= json_encode(array_values(array_map(static fn($c) => (stripos((string)$c, 'P.V.S') !== false || stripos((string)$c, 'volum') !== false) ? str_replace(['kg/cm²', 'kg/cm2'], 'kg/m³', (string)$c) : (string)$c, $columnas)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
            const mapaAsteriscosDoc = <?= json_encode((object)$mapaAsteriscosInicialDoc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
            const columnasSeleccionadas = new Set();
            const csrfTokenDoc = <?= json_encode($csrfToken, JSON_UNESCAPED_UNICODE) ?>;
            const idDetalleDoc = <?= (int)$idDetalleActivo ?>;
            const idHojaDoc = <?= (int)$idHojaActivo ?>;

            function limpiarPrefijoAst(texto) {
                return String(texto || '').replace(/^\*+\s*/, '').trim();
            }

            function renderizarColumnasAsteriscosDoc() {
                const tabla = document.getElementById('tabla-documento-terminado');
                if (!tabla) return;

                tabla.querySelectorAll('[data-col-idx]').forEach(el => {
                    const idx = Number(el.getAttribute('data-col-idx'));
                    el.classList.toggle('doc-col-selected', columnasSeleccionadas.has(idx));
                });

                tabla.querySelectorAll('th.doc-col-header-name').forEach(th => {
                    const colName = th.getAttribute('data-col-name') || '';
                    const rawLabel = th.getAttribute('data-raw-label') || colName;
                    const marca = mapaAsteriscosDoc[colName] || '';
                    const baseLimpia = limpiarPrefijoAst(rawLabel);
                    th.textContent = marca ? (marca + ' ' + baseLimpia) : baseLimpia;
                });

                tabla.querySelectorAll('tbody td[data-col-name]').forEach(td => {
                    const colName = td.getAttribute('data-col-name') || '';
                    const rawVal = td.getAttribute('data-raw-val') || '';
                    const trimmed = rawVal.trim();
                    const marca = mapaAsteriscosDoc[colName] || '';
                    if (!trimmed || trimmed === '—' || trimmed === '-') {
                        td.textContent = '—';
                        return;
                    }
                    const valLimpio = limpiarPrefijoAst(trimmed);
                    td.textContent = (marca && valLimpio) ? (marca + ' ' + valLimpio) : trimmed;
                });

                const infoEl = document.getElementById('doc-ast-sel-info');
                const btnNing = document.getElementById('btnDocAstNinguno');
                const btnUno = document.getElementById('btnDocAstUno');
                const btnDos = document.getElementById('btnDocAstDos');
                const btnLimpiar = document.getElementById('btnDocAstLimpiarSel');
                const selNombres = Array.from(columnasSeleccionadas)
                    .sort((a, b) => a - b)
                    .map(i => columnasDocLista[i])
                    .filter(Boolean);

                const haySel = selNombres.length > 0;
                if (btnNing) btnNing.disabled = !haySel;
                if (btnUno) btnUno.disabled = !haySel;
                if (btnDos) btnDos.disabled = !haySel;
                if (btnLimpiar) btnLimpiar.classList.toggle('d-none', !haySel);

                if (infoEl) {
                    if (!haySel) {
                        infoEl.innerHTML = 'Haz clic en cualquier columna de la tabla para seleccionarla completa y elegir <strong>*</strong> o <strong>**</strong>.';
                    } else {
                        const etiquetaCols = selNombres.map(n => '<strong>' + n.replace(/</g, '&lt;').replace(/>/g, '&gt;') + '</strong>').join(', ');
                        infoEl.innerHTML = (selNombres.length === 1 ? 'Columna seleccionada: ' : ('Columnas seleccionadas (' + selNombres.length + '): ')) + etiquetaCols;
                    }
                }

                const wrapChips = document.getElementById('doc-ast-activas-wrap');
                const chipsEl = document.getElementById('doc-ast-activas-chips');
                const entradas = Object.entries(mapaAsteriscosDoc).filter(([, m]) => m === '*' || m === '**');
                if (wrapChips && chipsEl) {
                    wrapChips.classList.toggle('d-none', entradas.length === 0);
                    chipsEl.innerHTML = '';
                    entradas.forEach(([colNombre, marca]) => {
                        const chip = document.createElement('span');
                        chip.className = 'doc-col-ast-chip';
                        const txt = document.createElement('span');
                        txt.textContent = marca + ' ' + colNombre;
                        const btnX = document.createElement('button');
                        btnX.type = 'button';
                        btnX.title = 'Quitar asterisco de ' + colNombre;
                        btnX.textContent = '×';
                        btnX.addEventListener('click', function() {
                            delete mapaAsteriscosDoc[colNombre];
                            renderizarColumnasAsteriscosDoc();
                            guardarAsteriscosColumnasDoc();
                        });
                        chip.appendChild(txt);
                        chip.appendChild(btnX);
                        chipsEl.appendChild(chip);
                    });
                }
            }

            async function guardarAsteriscosColumnasDoc() {
                const statusEl = document.getElementById('doc-ast-status');
                if (statusEl) {
                    statusEl.style.color = '#475569';
                    statusEl.textContent = 'Guardando...';
                }
                const formData = new FormData();
                formData.append('csrf_token', csrfTokenDoc);
                formData.append('id_detalle', String(idDetalleDoc));
                formData.append('id_hoja', String(idHojaDoc));
                formData.append('columnas_asteriscos_json', JSON.stringify(mapaAsteriscosDoc));

                try {
                    const resp = await fetch('/Cycsa/publico/operaciones/guardar-asteriscos-documento', {
                        method: 'POST',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json'
                        },
                        body: formData
                    });
                    const data = await resp.json();
                    if (resp.ok && data && data.ok) {
                        if (statusEl) {
                            statusEl.style.color = '#047857';
                            statusEl.textContent = '✓ Guardado';
                        }
                    } else {
                        if (statusEl) {
                            statusEl.style.color = '#b91c1c';
                            statusEl.textContent = (data && data.mensaje) ? data.mensaje : 'No se pudo guardar.';
                        }
                    }
                } catch (err) {
                    if (statusEl) {
                        statusEl.style.color = '#b91c1c';
                        statusEl.textContent = 'Error de conexión al guardar.';
                    }
                }
            }

            window.toggleSeleccionColumnaDoc = function(colIdx) {
                const idx = Number(colIdx);
                if (Number.isNaN(idx)) return;
                if (columnasSeleccionadas.has(idx)) {
                    columnasSeleccionadas.delete(idx);
                } else {
                    columnasSeleccionadas.add(idx);
                }
                renderizarColumnasAsteriscosDoc();
            };

            window.limpiarSeleccionColumnasDoc = function() {
                columnasSeleccionadas.clear();
                renderizarColumnasAsteriscosDoc();
            };

            window.aplicarAsteriscoColumnasDoc = function(marca) {
                if (columnasSeleccionadas.size === 0) return;
                columnasSeleccionadas.forEach(idx => {
                    const colName = columnasDocLista[idx];
                    if (!colName) return;
                    if (marca === '*' || marca === '**') {
                        mapaAsteriscosDoc[colName] = marca;
                    } else {
                        delete mapaAsteriscosDoc[colName];
                    }
                });
                renderizarColumnasAsteriscosDoc();
                guardarAsteriscosColumnasDoc();
            };

            document.addEventListener('DOMContentLoaded', renderizarColumnasAsteriscosDoc);
        })();
        </script>
        <?php if ($totalPaginasDoc > 1): ?>
        <script>
        function filtrarHojaDocOficial(hojaSel, btnEl) {
            const sel = String(hojaSel || 'todas');
            document.querySelectorAll('#doc-hojas-btns button[data-doc-hoja]').forEach(b => {
                const activo = b.getAttribute('data-doc-hoja') === sel;
                b.classList.toggle('btn-primary', activo);
                b.classList.toggle('btn-outline-secondary', !activo);
            });
            document.querySelectorAll('#tabla-documento-terminado tbody tr[data-doc-page]').forEach(tr => {
                const pg = tr.getAttribute('data-doc-page');
                tr.style.display = (sel === 'todas' || pg === sel) ? '' : 'none';
            });
        }
        </script>
        <?php endif; ?>

        <!-- Cláusula, Notas, Última Línea y Firmas Dinámicas (formato oficial CYCSA) -->
        <?php $firmantesDoc = resolverFirmantesInforme($detalle); ?>
        <div class="doc-footer-notes">
            <div style="text-align: justify; margin-bottom: 6px;">
                <?= htmlspecialchars($disclaimerOficial, ENT_QUOTES, 'UTF-8') ?>
            </div>
            <?php foreach ($notasOficiales as $notaDocItem):
                $notaDocStr = (string)$notaDocItem;
                $esNotaAstDoc = (stripos($notaDocStr, 'fuera del alcance de acreditación') !== false && stripos($notaDocStr, 'marcados con *') !== false);
            ?>
                <div style="margin-bottom: 3px;">
                    <?php if ($esNotaAstDoc): ?>
                        Nota: <strong><?= htmlspecialchars((string)preg_replace('/^\s*(?:Nota\s*:\s*|\*\s*)/iu', '', $notaDocStr), ENT_QUOTES, 'UTF-8') ?></strong>
                    <?php else: ?>
                        <?= htmlspecialchars($notaDocStr, ENT_QUOTES, 'UTF-8') ?>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            <div style="text-align: center; margin: 14px 0 18px 0; letter-spacing: 0.4px; color: #000000;">
                -------------------------------- Última Línea ---------------------------------
            </div>
            <div class="d-flex justify-content-between flex-wrap gap-3" style="padding: 0 24px;">
                <div style="text-align: center; min-width: 220px;">
                    <div style="font-weight: 700; font-size: 13px; color: #000000;"><?= htmlspecialchars($firmantesDoc['revisado_nombre'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div style="font-size: 12px; color: #000000;"><?= htmlspecialchars($firmantesDoc['revisado_cargo'], ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <div style="text-align: center; min-width: 220px;">
                    <div style="font-weight: 700; font-size: 13px; color: #000000;"><?= htmlspecialchars($firmantesDoc['aprobado_nombre'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div style="font-size: 12px; color: #000000;"><?= htmlspecialchars($firmantesDoc['aprobado_cargo'], ENT_QUOTES, 'UTF-8') ?><?= !empty($revisionInfo['fecha_revision']) ? ' (' . htmlspecialchars((string)$revisionInfo['fecha_revision'], ENT_QUOTES, 'UTF-8') . ')' : '' ?></div>
                </div>
            </div>
            <div class="doc-barra-azul-pie"></div>
        </div>
    </div>
</div>

<!-- MODALES DE APROBACIÓN / DEVOLUCIÓN / ENVÍO -->
<?php if ($esSupervisor): ?>
<div id="modalDocAprobar" class="modal-premium" onclick="if(event.target===this)this.style.display='none'">
    <div class="modal-premium-content">
        <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
            <h3 class="m-0" style="font-size: 17px; font-weight: 600;">Aprobar documento oficial final</h3>
            <button type="button" onclick="document.getElementById('modalDocAprobar').style.display='none'" class="btn-cerrar">&times;</button>
        </div>
        <form method="POST" action="/Cycsa/publico/operaciones/aprobar-matriz-producto">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="id_detalle" value="<?= $idDetalleActivo ?>">
            <input type="hidden" name="id_hoja" value="<?= $idHojaActivo ?>">
            <input type="hidden" name="aprobar_recepcion_tambien" value="1">
            <input type="hidden" name="redirect_to" value="/Cycsa/publico/operaciones/documento?id_detalle=<?= $idDetalleActivo ?><?= $qsHojaDoc ?>">
            <p class="mb-2" style="font-size: 14px;">¿Confirma la aprobación final del documento oficial para <strong><?= htmlspecialchars($descEns, ENT_QUOTES, 'UTF-8') ?></strong> (<?= count($filas) ?> muestra(s))?</p>
            <?php if (!$recepcionAprobadaDoc && $idHojaActivo > 0): ?>
                <div class="cy-note mb-3" style="font-size: 12.5px;">
                    Al aprobar este documento final, quedarán aprobados automáticamente tanto los datos de <strong>Recepción (RT-FM-13)</strong> como los <strong>Resultados Técnicos</strong>.
                </div>
            <?php endif; ?>
            <div class="mb-3">
                <label class="form-label" style="font-size: 13px; font-weight: 500;">Nota de aprobación (opcional)</label>
                <input type="text" name="nota_aprobacion" class="form-control" placeholder="Conforme con tolerancias y especificaciones ASTM.">
            </div>
            <div class="d-flex justify-content-end gap-2 pt-2 border-top">
                <button type="button" onclick="document.getElementById('modalDocAprobar').style.display='none'" class="btn btn-outline-secondary btn-sm">Cancelar</button>
                <button type="submit" class="btn btn-primary btn-sm">Aprobar documento</button>
            </div>
        </form>
    </div>
</div>

<div id="modalDocDevolver" class="modal-premium" onclick="if(event.target===this)this.style.display='none'">
    <div class="modal-premium-content">
        <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
            <h3 class="m-0" style="font-size: 17px; font-weight: 600;">Devolver documento para corrección</h3>
            <button type="button" onclick="document.getElementById('modalDocDevolver').style.display='none'" class="btn-cerrar">&times;</button>
        </div>
        <form method="POST" action="/Cycsa/publico/operaciones/devolver-matriz-producto" id="formDocDevolverResponsable">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="id_detalle" value="<?= $idDetalleActivo ?>">
            <input type="hidden" name="id_hoja" value="<?= $idHojaActivo ?>">
            <?php if (!empty($informeIdDoc)): ?>
                <input type="hidden" name="informe_id" value="<?= (int)$informeIdDoc ?>">
            <?php endif; ?>
            <input type="hidden" name="redirect_to" value="/Cycsa/publico/operaciones/documento?id_detalle=<?= $idDetalleActivo ?><?= $qsHojaDoc ?>">

            <div class="mb-3">
                <label class="form-label" style="font-size: 13px; font-weight: 700; color: #1F3864;">¿A qué área desea devolver?</label>

                <label class="doc-dev-option opt-rec">
                    <input type="radio" name="destino_devolucion" value="recepcion" onchange="toggleMuestrasDevolverDoc()" <?= ($esCompactacionDoc || empty($revisionInfo['tiene_resultados'])) ? 'checked' : '' ?>>
                    <div>
                        <div style="font-size: 13.5px; font-weight: 700; color: #9a3412;">Recepción (Datos de O/S · RT-FM-13)</div>
                        <div style="font-size: 12px; color: #64748b;">Columnas en naranja: Fecha de fabricación, edad, diseño f'c, ubicación, revenimiento, temperatura, nombre de muestra.</div>
                    </div>
                </label>

                <?php if (!$esCompactacionDoc): ?>
                <label class="doc-dev-option opt-tec">
                    <input type="radio" name="destino_devolucion" value="laboratorio" onchange="toggleMuestrasDevolverDoc()" <?= (!empty($revisionInfo['tiene_resultados'])) ? 'checked' : '' ?>>
                    <div>
                        <div style="font-size: 13.5px; font-weight: 700; color: #1e40af;">Laboratorio (Re-ensayo obligatorio de muestra)</div>
                        <div style="font-size: 12px; color: #64748b;">Devuelve la(s) muestra(s) seleccionada(s) a Laboratorio para volver a ensayar (diámetros, largos, masa, carga, falla) y emitir un nuevo informe.</div>
                    </div>
                </label>

                <label class="doc-dev-option opt-amb">
                    <input type="radio" name="destino_devolucion" value="ambas" onchange="toggleMuestrasDevolverDoc()">
                    <div>
                        <div style="font-size: 13.5px; font-weight: 700; color: #b91c1c;">Ambas áreas (Recepción y Laboratorio)</div>
                        <div style="font-size: 12px; color: #64748b;">Devuelve los datos de Recepción y reabre las muestra(s) en Laboratorio para re-ensayo obligatorio.</div>
                    </div>
                </label>
                <?php endif; ?>
            </div>

            <?php if (!$esCompactacionDoc && !empty($muestrasRecepcionDoc)): ?>
            <div class="mb-3" id="doc_dev_muestras_wrap" style="background:#F8FAFC; border:1px solid #CBD5E1; border-radius:8px; padding:10px 12px;">
                <div style="font-size:12px; font-weight:700; color:#1F3864; margin-bottom:6px;">
                    <i class="fa-solid fa-vials me-1"></i> Seleccione la(s) muestra(s) que deben volver a ensayarse en Laboratorio:
                </div>
                <div style="display:flex; flex-wrap:wrap; gap:8px; max-height:140px; overflow-y:auto;">
                    <?php foreach ($muestrasRecepcionDoc as $mDoc): ?>
                        <label style="display:inline-flex; align-items:center; gap:5px; padding:4px 8px; background:#FFFFFF; border:1px solid #CBD5E1; border-radius:6px; font-size:12px; font-family:monospace; font-weight:700; cursor:pointer; color:#0F172A;">
                            <input type="checkbox" name="muestra_ids[]" value="<?= (int)$mDoc['id'] ?>" checked style="accent-color:#1F3864;">
                            <span><?= htmlspecialchars((string)$mDoc['codigo_muestra'], ENT_QUOTES, 'UTF-8') ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <div style="font-size:11px; color:#64748B; margin-top:5px;">
                    Las muestras marcadas volverán a estado <strong>Programado (Re-ensayo)</strong> en Laboratorio.
                </div>
            </div>
            <?php endif; ?>

            <div class="mb-3">
                <label class="form-label" style="font-size: 13px; font-weight: 600;">Observaciones de corrección (qué debe reparar / re-ensayar) *</label>
                <textarea name="motivo_devolucion" rows="4" required minlength="5" class="form-control" placeholder="Indique exactamente qué muestra(s) y dato(s) deben corregirse o volverse a ensayar..."></textarea>
            </div>
            <div class="d-flex justify-content-end gap-2 pt-2 border-top">
                <button type="button" onclick="document.getElementById('modalDocDevolver').style.display='none'" class="btn btn-outline-secondary btn-sm">Cancelar</button>
                <button type="submit" class="btn btn-primary btn-sm">Devolver para corrección</button>
            </div>
        </form>
        <script>
        function toggleMuestrasDevolverDoc() {
            const sel = document.querySelector('#formDocDevolverResponsable input[name="destino_devolucion"]:checked');
            const wrap = document.getElementById('doc_dev_muestras_wrap');
            if (!wrap || !sel) return;
            wrap.style.display = (sel.value === 'laboratorio' || sel.value === 'ambas') ? 'block' : 'none';
        }
        document.addEventListener('DOMContentLoaded', toggleMuestrasDevolverDoc);
        </script>
    </div>
</div>
<?php endif; ?>

<div id="modalDocEnviar" class="modal-premium" onclick="if(event.target===this)this.style.display='none'">
    <div class="modal-premium-content">
        <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
            <h3 class="m-0" style="font-size: 17px; font-weight: 600;">Enviar informe al cliente</h3>
            <button type="button" onclick="document.getElementById('modalDocEnviar').style.display='none'" class="btn-cerrar">&times;</button>
        </div>
        <form method="POST" action="/Cycsa/publico/operaciones/enviar-matriz-cliente">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="id_detalle" value="<?= $idDetalleActivo ?>">
            <input type="hidden" name="id_hoja" value="<?= $idHojaActivo ?>">
            <input type="hidden" name="redirect_to" value="/Cycsa/publico/operaciones/documento?id_detalle=<?= $idDetalleActivo ?><?= $qsHojaDoc ?>">
            <div class="cy-note mt-0 mb-3">
                <div class="fw-semibold text-dark"><?= htmlspecialchars($descEns, ENT_QUOTES, 'UTF-8') ?></div>
                <div class="cy-meta">Orden: <?= htmlspecialchars($codOS, ENT_QUOTES, 'UTF-8') ?> · Cliente: <?= htmlspecialchars($cliInfNom, ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <div class="mb-3">
                <label class="form-label" style="font-size: 13px; font-weight: 500;">Correo(s) del destinatario *</label>
                <input type="text" name="destinatario" class="form-control" required value="<?= htmlspecialchars($cliMail, ENT_QUOTES, 'UTF-8') ?>" placeholder="cliente@empresa.com, copia@empresa.com">
            </div>
            <div class="mb-3">
                <label class="form-label" style="font-size: 13px; font-weight: 500;">Asunto del correo *</label>
                <input type="text" name="asunto" class="form-control" required value="<?= htmlspecialchars('Informe Oficial de Ensayo CYCSA - ' . $codOS . ' (' . $descEns . ')', ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="d-flex justify-content-end gap-2 pt-2 border-top">
                <button type="button" onclick="document.getElementById('modalDocEnviar').style.display='none'" class="btn btn-outline-secondary btn-sm">Cancelar</button>
                <button type="submit" class="btn btn-primary btn-sm">Enviar por correo</button>
            </div>
        </form>
    </div>
</div>
