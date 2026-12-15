<?php
/**
 * Vista de Laboratorio por Lote (Hoja RT-FM-13) - ISO/IEC 17025
 * Muestra todas las N muestras de la hoja y sus réplicas CR en la misma secuencia que la matriz técnica.
 * Cada fila corresponde a una muestra o réplica con su edad y fecha individual de rotura.
 */
use Cycsa\Modulos\Operaciones\Servicios\ConfigCalculoLabServicio;

$divisorKgCm2Lab = ConfigCalculoLabServicio::obtenerFloat('cilindros_divisor_kgcm2', 14.2029);
$redondearPsi10Lab = ConfigCalculoLabServicio::obtenerBool('cilindros_redondear_psi_10', true);
$redondearPv10Lab = ConfigCalculoLabServicio::obtenerBool('cilindros_redondear_pv_10', true);

$edadesAstmEstandar = [1, 3, 7, 14, 28, 56, 90];
$areasNominalesFicticias = ['14.137', '14.1372', '28.274', '28.2743', '12.566', '12.5664'];

$resolverToleranciaAstmReal = static function (int $edadDias, $tolRaw) use ($edadesAstmEstandar): float {
    $edadEfectiva = $edadDias > 0 ? $edadDias : 28;
    $tolFloat = is_numeric($tolRaw) ? (float)$tolRaw : 0.0;
    if ($tolFloat <= 0.0 || (abs($tolFloat - 24.0) < 0.01 && in_array($edadEfectiva, $edadesAstmEstandar, true))) {
        return ConfigCalculoLabServicio::obtenerToleranciaHorasAstmC39($edadEfectiva);
    }
    return $tolFloat;
};

$formatearTolTxt = static function (float $tol): string {
    return rtrim(rtrim(number_format($tol, 2, '.', ''), '0'), '.');
};

$totalMuestrasLote = count($muestrasLote ?? []);
$totalReplicasCr = 0;
$mapaMatrizJs = [];
$probetasPendientesLote = [];
$probetasListasAutoRomper = [];

foreach (($muestrasLote ?? []) as $itemLote) {
    $mRow = $itemLote['muestra'] ?? [];
    $mId = (int)($mRow['muestra_id'] ?? 0);
    $esRep = !empty($mRow['is_qa_qc']) || ($mRow['replica_codigo'] ?? '') === '-CR' || str_ends_with((string)($mRow['codigo_lab'] ?? ''), '-CR');
    if ($esRep) {
        $totalReplicasCr++;
    }
    $dmRow = $itemLote['datos_matriz'] ?? [];
    $dmRow['fecha_moldeo'] = $dmRow['fecha_fabricacion'] ?? ($mRow['fecha_moldeo'] ?? '');

    $esp0Check = $itemLote['especimenes'][0] ?? [];
    $estaEnsayado = (($esp0Check['estado'] ?? '') === 'ensayado');
    $tieneRoturaMatRow = (!empty($dmRow['carga']) && (float)$dmRow['carga'] > 0 && ((!empty($dmRow['resistencia_psi']) && (float)$dmRow['resistencia_psi'] > 0) || (!empty($dmRow['area']) && (float)$dmRow['area'] > 0) || (!empty($dmRow['diametro_1']) && (float)$dmRow['diametro_1'] > 0 && !empty($dmRow['diametro_2']) && (float)$dmRow['diametro_2'] > 0)));
    $d1Check = (!empty($dmRow['diametro_1']) && (float)$dmRow['diametro_1'] > 0) ? (float)$dmRow['diametro_1'] : 0.0;
    $d2Check = (!empty($dmRow['diametro_2']) && (float)$dmRow['diametro_2'] > 0) ? (float)$dmRow['diametro_2'] : 0.0;
    $areaRawStr = isset($dmRow['area']) && $dmRow['area'] !== null && $dmRow['area'] !== ''
        ? rtrim(rtrim(number_format((float)$dmRow['area'], 4, '.', ''), '0'), '.')
        : '';

    // Bug En Vivo #1: si D1 y D2 están vacíos y no hay rotura/datos reales en matriz, forzar $areaPrevia = '' (limpiando 14.137 / 28.274 / 12.566)
    if ($d1Check > 0.0 && $d2Check > 0.0) {
        $areaCalcD = round(ConfigCalculoLabServicio::calcularAreaCilindroIn2($d1Check, $d2Check), 3);
        $dmRow['area'] = $areaCalcD;
        $areaDef = $areaCalcD;
    } elseif ($estaEnsayado && !empty($esp0Check['area']) && (float)$esp0Check['area'] > 0) {
        $areaDef = (float)$esp0Check['area'];
        $dmRow['area'] = $areaDef;
    } elseif (($estaEnsayado || $tieneRoturaMatRow) && !empty($dmRow['area']) && !in_array($areaRawStr, $areasNominalesFicticias, true)) {
        $areaDef = (float)$dmRow['area'];
        $dmRow['area'] = $areaDef;
    } elseif ($tieneRoturaMatRow && !empty($dmRow['resistencia_psi']) && (float)$dmRow['resistencia_psi'] > 0) {
        $areaDef = round((float)$dmRow['carga'] / (float)$dmRow['resistencia_psi'], 3);
        $dmRow['area'] = $areaDef;
    } else {
        $dmRow['area'] = '';
        $areaDef = '';
    }

    $tieneDatosListosMatRow = !$estaEnsayado && $tieneRoturaMatRow && ($areaDef !== '' && (float)$areaDef > 0);
    $mapaMatrizJs[$mId] = $dmRow;

    foreach (($itemLote['especimenes'] ?? []) as $espItem) {
        if (($espItem['estado'] ?? '') !== 'ensayado') {
            $edadItem = (int)($espItem['edad_dias'] ?? ($dmRow['edad_dias'] ?? 0));
            $tolItem = $resolverToleranciaAstmReal($edadItem, $espItem['tolerancia_horas'] ?? null);
            $fProgItem = (string)($espItem['fecha_programada'] ?? ($dmRow['fecha_rotura_programada'] ?? ''));
            $fHoraMatItem = trim((string)($dmRow['fecha_ensayo_hora'] ?? ''));
            $fDiaMatItem = trim((string)($dmRow['fecha_ensayo'] ?? ''));
            if ($fHoraMatItem !== '' && str_contains($fHoraMatItem, 'T')) {
                $fRealPrecItem = substr($fHoraMatItem, 0, 16);
            } elseif ($fHoraMatItem !== '' && preg_match('/^\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}/', $fHoraMatItem)) {
                $fRealPrecItem = str_replace(' ', 'T', substr($fHoraMatItem, 0, 16));
            } elseif ($fDiaMatItem !== '' && preg_match('/^\d{4}-\d{2}-\d{2}/', $fDiaMatItem)) {
                $fRealPrecItem = substr($fDiaMatItem, 0, 10) . 'T08:00';
            } elseif ($fProgItem !== '' && preg_match('/^\d{4}-\d{2}-\d{2}/', $fProgItem)) {
                $fRealPrecItem = substr($fProgItem, 0, 10) . 'T08:00';
            } else {
                $fRealPrecItem = date('Y-m-d\TH:i');
            }
            $itemPendiente = [
                'muestra_id' => $mId,
                'especimen_id' => (int)$espItem['id'],
                'codigo_lab' => (string)$espItem['codigo_lab'],
                'plan_edad_id' => (int)($espItem['plan_edad_id'] ?? 0),
                'edad_dias' => $edadItem,
                'fecha_moldeo' => (string)($dmRow['fecha_fabricacion'] ?? ($mRow['fecha_moldeo'] ?? '')),
                'fecha_programada' => $fProgItem,
                'fecha_real_precargada' => $fRealPrecItem,
                'tolerancia_horas' => $tolItem,
                'area' => $areaDef,
                'diametro_1' => $d1Check > 0.0 ? $d1Check : '',
                'diametro_2' => $d2Check > 0.0 ? $d2Check : '',
                'largo_1' => (!empty($dmRow['largo_1']) && (float)$dmRow['largo_1'] > 0) ? (float)$dmRow['largo_1'] : '',
                'largo_2' => (!empty($dmRow['largo_2']) && (float)$dmRow['largo_2'] > 0) ? (float)$dmRow['largo_2'] : '',
                'masa_kg' => (!empty($dmRow['masa_kg']) && (float)$dmRow['masa_kg'] > 0) ? (float)$dmRow['masa_kg'] : '',
                'carga_precargada' => $tieneDatosListosMatRow ? (float)$dmRow['carga'] : '',
                'tipo_falla_precargada' => !empty($dmRow['tipo_falla']) ? (string)$dmRow['tipo_falla'] : 'Tipo 1 (Cono bien formado)',
                'listo_matriz' => $tieneDatosListosMatRow,
            ];
            $probetasPendientesLote[] = $itemPendiente;
            if ($tieneDatosListosMatRow) {
                $probetasListasAutoRomper[] = $itemPendiente;
            }
        }
    }
}

$numRegHoja = !empty($hoja['numero_registro']) ? $hoja['numero_registro'] : ('#' . (int)($id_hoja ?? 0));
$ensayoTitulo = !empty($detalleCotizacion['descripcion_item'])
    ? $detalleCotizacion['descripcion_item']
    : (!empty($detalleCotizacion['nombre_comercial'])
        ? $detalleCotizacion['nombre_comercial']
        : (!empty($muestrasLote[0]['muestra']['plantilla_nombre']) ? $muestrasLote[0]['muestra']['plantilla_nombre'] : 'Resistencia a Compresión del Concreto'));
$normaTitulo = !empty($detalleCotizacion['norma_astm'])
    ? $detalleCotizacion['norma_astm']
    : (!empty($muestrasLote[0]['muestra']['norma_referencia']) ? $muestrasLote[0]['muestra']['norma_referencia'] : 'ASTM C39');

// Métricas de rompimientos periódicos y estado de consolidación del lote
$devolucionesActivasLote = $devolucionesActivasLote ?? [];
$muestrasDevueltasMapa = $muestrasDevueltasMapa ?? [];
$fechasProgramadasLote = $fechasProgramadasLote ?? [];
$abrirBatchAuto = !empty($abrirBatchAuto);
$totalProbetas = 0;
$totalProbetasPublicas = 0;
$totalEnsayadas = 0;
$totalEnsayadasPublicas = 0;
$totalParcialesAprobados = 0;
$totalParcialesEmitidos = 0;

foreach (($muestrasLote ?? []) as $itemLote) {
    $mIt = $itemLote['muestra'] ?? [];
    $espList = $itemLote['especimenes'] ?? [];
    $esp0 = !empty($espList[0]) ? $espList[0] : null;
    $esAnulL = (strcasecmp((string)($mIt['estado_recepcion'] ?? ($mIt['estado'] ?? '')), 'Anulada') === 0)
        || (strcasecmp((string)($esp0['estado'] ?? ''), 'anulado') === 0);
    $esRepL = !empty($mIt['is_qa_qc']) || ($mIt['replica_codigo'] ?? '') === '-CR' || str_ends_with((string)($mIt['codigo_lab'] ?? ''), '-CR');
    $totalProbetas++;
    if (!$esAnulL && !$esRepL) {
        $totalProbetasPublicas++;
    }
    if (!empty($esp0['estado']) && $esp0['estado'] === 'ensayado') {
        $totalEnsayadas++;
        if (!$esAnulL && !$esRepL) {
            $totalEnsayadasPublicas++;
        }
    }
    foreach (($itemLote['edades'] ?? []) as $edL) {
        if (!empty($edL['informe_parcial_id'])) {
            $totalParcialesEmitidos++;
            if (($edL['informe_parcial_estado'] ?? '') === 'aprobado') {
                $totalParcialesAprobados++;
            }
        }
    }
}
$puedeConsolidarTodoElLote = ($totalProbetasPublicas > 0 && $totalEnsayadasPublicas >= $totalProbetasPublicas);
?>
<style>
    :root {
        --cycsa-azul: #103487;
        --cycsa-azul-hover: #0c2766;
        --cycsa-rojo: #e31837;
    }
    .lab-box { background: #ffffff; padding: 22px; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.03); margin-bottom: 22px; border: 1px solid #e2e8f0; }
    .tabla-lab { width: 100%; border-collapse: collapse; font-size: 13.5px; margin-top: 8px; }
    .tabla-lab th { background: #f8fafc; color: #334155; font-weight: 700; padding: 10px 12px; text-align: left; border-bottom: 2px solid #e2e8f0; text-transform: uppercase; font-size: 12px; white-space: nowrap; }
    .tabla-lab td { padding: 10px 12px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; color: #334155; font-size: 13.5px; }
    .tabla-lab tr:hover td { background-color: #f8fafc; }
    .badge-lab { display: inline-flex; align-items: center; gap: 4px; padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: 700; text-transform: uppercase; }
    .badge-ensayado { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
    .badge-aprobado { background: #dcfce7; color: #15803d; border: 1px solid #86efac; }
    .badge-devuelto { background: #fee2e2; color: #b91c1c; border: 1px solid #fca5a5; }
    .badge-revision { background: #fef3c7; color: #b45309; border: 1px solid #fde68a; }
    .badge-programado { background: #f1f5f9; color: #103487; border: 1px solid #cbd5e1; }
    .badge-curado { background: #fef3c7; color: #92400e; border: 1px solid #fde68a; }
    .badge-vencido { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
    .badge-replica { background: #fef3c7; color: #b45309; border: 1px solid #f59e0b; }
    .btn-accion { border: none; background: none; cursor: pointer; padding: 7px 13px; border-radius: 6px; font-size: 13px; font-weight: 700; transition: all 0.2s; text-decoration: none; display: inline-flex; align-items: center; gap: 5px; }
    .btn-primary-lab { background: #103487; color: white; border: 1px solid #103487; }
    .btn-primary-lab:hover { background: #0c2766; color: white; }
    .btn-success-lab { background: #166534; color: white; border: 1px solid #15803d; }
    .btn-success-lab:hover { background: #14532d; color: white; }
    .btn-warning-lab { background: #b45309; color: white; border: 1px solid #92400e; }
    .btn-warning-lab:hover { background: #92400e; color: white; }
    .btn-secondary-lab { background: #f8fafc; color: #334155; border: 1px solid #cbd5e1; }
    .btn-secondary-lab:hover { background: #e2e8f0; color: #0f172a; }
    .btn-accion[disabled] { opacity: 0.6; cursor: not-allowed; }
    .modal-lab { display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; overflow: auto; background: rgba(15, 23, 42, 0.55); backdrop-filter: blur(3px); }
    .modal-lab-content { background: #ffffff; margin: 3% auto; padding: 25px 30px; border-radius: 12px; width: 92%; max-width: 720px; max-height: 90vh; overflow-y: auto; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.15); border: 1px solid #e2e8f0; box-sizing: border-box; }
    .modal-header-sobrio { background: #ffffff; border-bottom: 1px solid #e2e8f0; color: #0f172a; padding-bottom: 12px; margin-bottom: 16px; display: flex; justify-content: space-between; align-items: center; }
    .input-inline-lab { height: 34px; padding: 4px 7px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px; color: #0f172a; background: #ffffff; box-sizing: border-box; }
    .input-inline-lab:focus { border-color: #103487; outline: none; box-shadow: 0 0 0 2px rgba(16, 52, 135, 0.12); }
    .input-inline-readonly { background: #f8fafc; color: #334155; font-family: monospace; font-weight: 700; }
</style>

<!-- Encabezado del Lote -->
<div style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px;">
    <div>
        <h2 style="margin: 0; color: #0f172a; font-family: 'Outfit', sans-serif; font-size: 22px; font-weight: 800;">
            <i class="fa-solid fa-layer-group" style="color: var(--cycsa-azul); margin-right: 6px;"></i>
            Hoja de Trabajo por Lote &bull; RT-FM-60 Reg: <?= htmlspecialchars((string)$numRegHoja, ENT_QUOTES, 'UTF-8') ?>
        </h2>
        <p style="color: #64748b; margin-top: 4px; font-size: 13.5px;">
            Ensayo: <strong style="color: #1e293b;"><?= htmlspecialchars((string)$ensayoTitulo, ENT_QUOTES, 'UTF-8') ?></strong>
            (<?= htmlspecialchars((string)$normaTitulo, ENT_QUOTES, 'UTF-8') ?>)
            | Total en Lote: <strong style="color: #0369a1;"><?= $totalMuestrasLote ?> muestra(s)</strong>
            <?php if (!empty($loteProximoActivo)): ?>
                <span style="display:inline-flex; align-items:center; gap:5px; margin-left:6px; padding:2px 9px; border-radius:999px; background:#EEF2F9; color:#103487; border:1px solid #C7D4EA; font-size:12px; font-weight:700;">
                    <i class="fa-regular fa-calendar-check"></i>
                    <?= htmlspecialchars((string)($loteProximoActivo['etiqueta_lote'] ?? 'Lote programado'), ENT_QUOTES, 'UTF-8') ?>
                    &middot; <?= htmlspecialchars(date('d/m/Y', strtotime((string)$loteProximoActivo['fecha_ensayo'])), ENT_QUOTES, 'UTF-8') ?>
                    <?php if (!empty($totalMuestrasHojaCompleta) && (int)$totalMuestrasHojaCompleta > $totalMuestrasLote): ?>
                        (de <?= (int)$totalMuestrasHojaCompleta ?> en hoja)
                    <?php endif; ?>
                </span>
            <?php endif; ?>
            <?php if ($totalReplicasCr > 0): ?>
                (<span style="color: #b45309; font-weight: 700;"><?= $totalReplicasCr ?> Réplica(s) CR</span>)
            <?php endif; ?>
        </p>
    </div>
    <?php
        $aprobacionOpCompleta = !isset($aprobacionOperaciones) || !empty($aprobacionOperaciones['aprobado']);
        $motivoBloqueoEnsayo = (string)($aprobacionOperaciones['motivo_bloqueo'] ?? '');
    ?>
    <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
        <?php
            $hcTecLote = $hojasCampoTecnico ?? [];
            $hcDispLote = (int)($hcTecLote['disponibles'] ?? 0);
            $hcUsadLote = (int)($hcTecLote['utilizadas'] ?? 0);
            $hcTecIdLote = (int)($hcTecLote['id_tecnico'] ?? 0);
            $hcTecNomLote = (string)($hcTecLote['tecnico_nombre'] ?? '');
            $hcProxLote = $hcTecLote['proxima_hoja'] ?? null;
            $hcEspIdsCsv = implode(',', array_map('intval', is_array($especimenesIdsVistaLote ?? null) ? $especimenesIdsVistaLote : []));
            $hcLoteKeyVal = (string)($loteKeyHc ?? '');
            $hcFechaLoteVal = (string)($fechaLoteHc ?? '');
            $hcIdDetVal = (int)($idDetHc ?? 0);
            $hcUsadaEsteLote = $hojaCampoUsadaLote ?? null;
        ?>
        <?php if (!empty($probetasListasAutoRomper)): ?>
            <form method="POST" action="/Cycsa/publico/laboratorio/registrar-roturas-lote" style="display: inline-flex; margin: 0;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="id_hoja" value="<?= (int)$id_hoja ?>">
                <input type="hidden" name="id_detalle_lote" value="<?= $hcIdDetVal ?>">
                <input type="hidden" name="lote_key" value="<?= htmlspecialchars($hcLoteKeyVal, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="fecha_lote" value="<?= htmlspecialchars($hcFechaLoteVal, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="especimenes_ids_lote" value="<?= htmlspecialchars($hcEspIdsCsv, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="id_tecnico_hoja" value="<?= $hcTecIdLote ?>">
                <?php foreach ($probetasListasAutoRomper as $aIdx => $aEsp): ?>
                    <input type="hidden" name="roturas[<?= $aIdx ?>][especimen_id]" value="<?= (int)$aEsp['especimen_id'] ?>">
                    <input type="hidden" name="roturas[<?= $aIdx ?>][plan_edad_id]" value="<?= (int)$aEsp['plan_edad_id'] ?>">
                    <input type="hidden" name="roturas[<?= $aIdx ?>][edad_dias]" value="<?= (int)$aEsp['edad_dias'] ?>">
                    <input type="hidden" name="roturas[<?= $aIdx ?>][diametro_1]" value="<?= htmlspecialchars((string)$aEsp['diametro_1'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="roturas[<?= $aIdx ?>][diametro_2]" value="<?= htmlspecialchars((string)$aEsp['diametro_2'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="roturas[<?= $aIdx ?>][largo_1]" value="<?= htmlspecialchars((string)$aEsp['largo_1'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="roturas[<?= $aIdx ?>][largo_2]" value="<?= htmlspecialchars((string)$aEsp['largo_2'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="roturas[<?= $aIdx ?>][masa_kg]" value="<?= htmlspecialchars((string)$aEsp['masa_kg'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="roturas[<?= $aIdx ?>][fecha_real]" value="<?= htmlspecialchars((string)$aEsp['fecha_real_precargada'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="roturas[<?= $aIdx ?>][carga]" value="<?= htmlspecialchars((string)$aEsp['carga_precargada'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="roturas[<?= $aIdx ?>][area]" value="<?= htmlspecialchars((string)$aEsp['area'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="roturas[<?= $aIdx ?>][tipo_falla]" value="<?= htmlspecialchars((string)$aEsp['tipo_falla_precargada'], ENT_QUOTES, 'UTF-8') ?>">
                <?php endforeach; ?>
                <button type="submit" class="btn-accion btn-success-lab" style="font-size: 13px; padding: 7px 14px;" title="Ejecutar el ensayo automático en cualquier momento usando los datos precargados">
                    <i class="fa-solid fa-bolt"></i> Ensayar Listas con Datos (<?= count($probetasListasAutoRomper) ?>)
                </button>
            </form>
        <?php endif; ?>
        <?php if (!empty($probetasPendientesLote)): ?>
            <button type="button" class="btn-accion btn-primary-lab" onclick="abrirModalRoturaLoteBatch()" style="font-size: 13px; padding: 7px 14px;">
                <i class="fa-solid fa-flask-vial"></i> Ensayar Lote en Conjunto (<?= count($probetasPendientesLote) ?>)
            </button>
        <?php endif; ?>
        <?php
            $urlFm60DetalleLote = !empty($loteProximoActivo['url_fm60'])
                ? (string)$loteProximoActivo['url_fm60']
                : ('/Cycsa/publico/laboratorio/imprimir-solicitud?id_hoja=' . (int)$id_hoja);
        ?>
        <a href="<?= htmlspecialchars($urlFm60DetalleLote, ENT_QUOTES, 'UTF-8') ?>" target="_blank" class="btn-accion btn-secondary-lab" style="font-size: 13px; padding: 7px 14px;" title="Ver e imprimir Hoja de Solicitud de Laboratorio CYCSA-RT-FM-60">
            <i class="fa-solid fa-print text-primary"></i> Hoja RT-FM-60<?= !empty($loteProximoActivo) ? ' (Este lote)' : '' ?>
        </a>
        <a href="/Cycsa/publico/laboratorio/ver-informe?id_hoja=<?= (int)$id_hoja ?>" target="_blank" class="btn-accion btn-success-lab" style="font-size: 13px; padding: 7px 14px;" title="Ver/Imprimir Informe Oficial de Ensayo (RT-FM-22) para este lote">
            <i class="fa-solid fa-file-lines"></i> Ver Informe Oficial (RT-FM-22)
        </a>
        <a href="/Cycsa/publico/laboratorio?tab=bandeja" class="btn-accion btn-secondary-lab">
            <i class="fa-solid fa-arrow-left"></i> Volver a Bandeja Anónima
        </a>
    </div>
</div>

<?php
$pendientesLoteCount = max(0, $totalProbetas - $totalEnsayadas);
$pctLoteAvance = $totalProbetas > 0 ? min(100, (int)round(($totalEnsayadas / $totalProbetas) * 100)) : 0;
?>
<!-- Franja de Resumen del Lote Activo -->
<div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:10px; margin-bottom:16px;">
    <div style="background:#ffffff; border:1px solid #e2e8f0; border-radius:10px; padding:11px 14px;">
        <div style="font-size:11.5px; font-weight:700; text-transform:uppercase; color:#64748b;">Probetas en Vista</div>
        <div style="font-size:20px; font-weight:800; color:#1F3864; margin-top:2px;"><?= (int)$totalProbetas ?><?php if ($totalReplicasCr > 0): ?> <span style="font-size:12px; color:#b45309; font-weight:700;">(+<?= (int)$totalReplicasCr ?> CR)</span><?php endif; ?></div>
    </div>
    <div style="background:#ffffff; border:1px solid #e2e8f0; border-radius:10px; padding:11px 14px;">
        <div style="font-size:11.5px; font-weight:700; text-transform:uppercase; color:#64748b;">Ensayadas / Avance</div>
        <div style="font-size:20px; font-weight:800; color:#15803d; margin-top:2px;"><?= (int)$totalEnsayadas ?> <span style="font-size:13px; color:#64748b; font-weight:600;">(<?= $pctLoteAvance ?>%)</span></div>
    </div>
    <div style="background:#ffffff; border:1px solid #e2e8f0; border-radius:10px; padding:11px 14px;">
        <div style="font-size:11.5px; font-weight:700; text-transform:uppercase; color:#64748b;">Pendientes por Romper</div>
        <div style="font-size:20px; font-weight:800; color:<?= $pendientesLoteCount > 0 ? '#b45309' : '#15803d' ?>; margin-top:2px;"><?= (int)$pendientesLoteCount ?></div>
    </div>
    <div style="background:#ffffff; border:1px solid #e2e8f0; border-radius:10px; padding:11px 14px;">
        <div style="font-size:11.5px; font-weight:700; text-transform:uppercase; color:#64748b;">Listas con Datos Técnicos</div>
        <div style="font-size:20px; font-weight:800; color:#1F3864; margin-top:2px;"><?= count($probetasListasAutoRomper) ?></div>
    </div>
    <div id="card-hoja-campo-lote-lab" style="background:<?= !empty($hcUsadaEsteLote) ? '#f0fdf4' : ($hcDispLote > 0 ? '#f8fafc' : '#fffbeb') ?>; border:1px solid <?= !empty($hcUsadaEsteLote) ? '#86efac' : ($hcDispLote > 0 ? '#cbd5e1' : '#fde68a') ?>; border-left:4px solid <?= !empty($hcUsadaEsteLote) ? '#15803d' : ($hcDispLote > 0 ? '#1F3864' : '#d97706') ?>; border-radius:10px; padding:11px 14px;">
        <div style="font-size:11.5px; font-weight:700; text-transform:uppercase; color:#475569; display:flex; align-items:center; justify-content:space-between; gap:6px;">
            <span><i class="fa-solid fa-clipboard-list me-1"></i> Hojas de Campo<?= $hcTecNomLote !== '' ? ' · ' . htmlspecialchars($hcTecNomLote, ENT_QUOTES, 'UTF-8') : '' ?></span>
        </div>
        <?php if (!empty($hcUsadaEsteLote)): ?>
            <div style="font-size:15px; font-weight:800; color:#15803d; margin-top:3px; font-family:monospace;">
                <?= htmlspecialchars((string)$hcUsadaEsteLote['codigo_formato'], ENT_QUOTES, 'UTF-8') ?> #<?= (int)$hcUsadaEsteLote['numero'] ?> ✓
            </div>
            <div style="font-size:11px; color:#166534; margin-top:2px;">
                Hoja descontada en este lote · Quedan <strong><?= $hcDispLote ?></strong> disp.
            </div>
        <?php else: ?>
            <div style="font-size:20px; font-weight:800; color:<?= $hcDispLote > 0 ? '#15803d' : '#b45309' ?>; margin-top:2px;">
                <?= $hcDispLote ?> <span style="font-size:12px; font-weight:600; color:#64748b;">disp.</span>
            </div>
            <div style="font-size:11px; color:#475569; margin-top:2px;">
                <?php if (!empty($hcProxLote)): ?>
                    Al terminar lote se descuenta <strong>#<?= (int)$hcProxLote['numero'] ?></strong> (<?= htmlspecialchars((string)$hcProxLote['codigo_formato'], ENT_QUOTES, 'UTF-8') ?>)
                <?php else: ?>
                    Sin hojas asignadas disponibles
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if (!empty($lotesProximosHoja) && count($lotesProximosHoja) > 1):
    $urlHojaCompletaLab = '/Cycsa/publico/laboratorio/detalle-lote?id_hoja=' . (int)$id_hoja
        . (!empty($idDetalleFiltro) ? ('&id_detalle=' . (int)$idDetalleFiltro) : '')
        . '&todos=1';
    $idxActivoSw = -1;
    foreach ($lotesProximosHoja as $iSw => $ltSwCheck) {
        if (!empty($loteProximoActivo) && ($ltSwCheck['lote_key'] ?? '') === ($loteProximoActivo['lote_key'] ?? '')) {
            $idxActivoSw = (int)$iSw;
            break;
        }
    }
    $lotePrevSw = ($idxActivoSw > 0) ? $lotesProximosHoja[$idxActivoSw - 1] : null;
    $loteNextSw = ($idxActivoSw >= 0 && $idxActivoSw < count($lotesProximosHoja) - 1) ? $lotesProximosHoja[$idxActivoSw + 1] : null;
?>
<div id="lab-lotes-nav-bar" style="background:#ffffff; border:1px solid #cbd5e1; border-radius:10px; padding:12px 16px; margin-bottom:16px;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:10px;">
        <span style="font-size:13px; font-weight:700; color:#1F3864; display:inline-flex; align-items:center; gap:6px;">
            <i class="fa-solid fa-layer-group"></i> Sub-lotes de esta Hoja por Fecha y Edad (<?= count($lotesProximosHoja) ?>)
        </span>
        <div style="display:inline-flex; align-items:center; gap:6px; flex-wrap:wrap;">
            <?php if ($lotePrevSw !== null): ?>
                <a href="<?= htmlspecialchars((string)$lotePrevSw['url_laboratorio'], ENT_QUOTES, 'UTF-8') ?>" style="padding:4px 10px; border-radius:6px; font-size:12px; font-weight:600; text-decoration:none; border:1px solid #cbd5e1; background:#f8fafc; color:#334155;">
                    &larr; Anterior
                </a>
            <?php endif; ?>
            <?php if ($loteNextSw !== null): ?>
                <a href="<?= htmlspecialchars((string)$loteNextSw['url_laboratorio'], ENT_QUOTES, 'UTF-8') ?>" style="padding:4px 10px; border-radius:6px; font-size:12px; font-weight:600; text-decoration:none; border:1px solid #cbd5e1; background:#f8fafc; color:#334155;">
                    Siguiente &rarr;
                </a>
            <?php endif; ?>
            <a href="<?= htmlspecialchars($urlHojaCompletaLab, ENT_QUOTES, 'UTF-8') ?>"
               style="padding:5px 11px; border-radius:6px; font-size:12px; font-weight:700; text-decoration:none; border:1px solid <?= empty($loteProximoActivo) ? '#1F3864' : '#cbd5e1' ?>; background:<?= empty($loteProximoActivo) ? '#1F3864' : '#ffffff' ?>; color:<?= empty($loteProximoActivo) ? '#ffffff' : '#334155' ?>;">
                Ver hoja completa (<?= (int)($totalMuestrasHojaCompleta ?? $totalMuestrasLote) ?>)
            </a>
        </div>
    </div>
    <div style="display:flex; flex-wrap:wrap; gap:8px;">
        <?php foreach ($lotesProximosHoja as $ltSw):
            $esActivoSw = !empty($loteProximoActivo) && ($ltSw['lote_key'] ?? '') === ($loteProximoActivo['lote_key'] ?? '');
            $urgSw = (string)($ltSw['urgencia'] ?? 'programada');
            $ensSw = (int)($ltSw['ensayados_lote'] ?? 0);
            $cantSw = (int)($ltSw['cantidad_muestras'] ?? 0);
            $dotColorSw = ($cantSw > 0 && $ensSw >= $cantSw)
                ? '#15803d'
                : ($urgSw === 'vencida' ? '#b91c1c' : (($urgSw === 'hoy' || $urgSw === 'proxima') ? '#b45309' : '#64748b'));
            $lblSw = 'Lote ' . (int)$ltSw['lote_indice_hoja'] . '/' . (int)$ltSw['total_lotes_hoja']
                . ' · ' . (!empty($ltSw['edad_dias']) ? ((int)$ltSw['edad_dias'] . 'd') : date('d/m', strtotime((string)$ltSw['fecha_ensayo'])))
                . ' (' . $cantSw . ') · ' . date('d/m/Y', strtotime((string)$ltSw['fecha_ensayo']));
        ?>
            <a href="<?= htmlspecialchars((string)$ltSw['url_laboratorio'], ENT_QUOTES, 'UTF-8') ?>"
               style="display:inline-flex; align-items:center; gap:7px; padding:6px 11px; border-radius:7px; font-size:12.5px; font-weight:600; text-decoration:none; border:1px solid <?= $esActivoSw ? '#1F3864' : '#cbd5e1' ?>; background:<?= $esActivoSw ? '#1F3864' : '#f8fafc' ?>; color:<?= $esActivoSw ? '#ffffff' : '#1e293b' ?>;">
                <span style="width:8px; height:8px; border-radius:999px; background:<?= $esActivoSw ? '#ffffff' : $dotColorSw ?>; flex-shrink:0;"></span>
                <span><?= htmlspecialchars($lblSw, ENT_QUOTES, 'UTF-8') ?></span>
                <span style="font-size:11.5px; opacity:<?= $esActivoSw ? '0.9' : '0.75' ?>;">[<?= $ensSw ?>/<?= $cantSw ?>]</span>
            </a>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- Notificaciones Flash y Alertas de Re-ensayo / Fechas del Día -->
<?php
$devPendientesBanner = array_values(array_filter($devolucionesActivasLote, static fn($d) => !empty($d['requiere_reensayo'])));
if (!empty($devPendientesBanner)): ?>
    <div style="background:#FEF2F2; color:#991B1B; padding:13px 16px; border-radius:9px; border:1px solid #FCA5A5; border-left:4px solid #DC2626; margin-bottom:15px; font-size:13px;">
        <div style="font-weight:800; margin-bottom:5px; display:flex; align-items:center; gap:7px;">
            <i class="fa-solid fa-rotate-left"></i>
            Muestra(s) devuelta(s) por Operaciones para Re-ensayo Obligatorio en Laboratorio
        </div>
        <?php foreach ($devPendientesBanner as $devB): ?>
            <div style="margin-top:4px; padding-top:4px; border-top:1px dashed #FECACA;">
                <strong>Informe <?= htmlspecialchars((string)$devB['numero'], ENT_QUOTES, 'UTF-8') ?></strong>
                &bull; Muestra(s): <code style="background:#FEE2E2; color:#991B1B; padding:1px 6px; border-radius:4px; font-weight:800;"><?= htmlspecialchars(implode(', ', $devB['codigos_devueltos'] ?? []), ENT_QUOTES, 'UTF-8') ?></code>
                <br>
                <span><strong>Observación:</strong> <?= htmlspecialchars((string)($devB['motivo_devolucion'] ?: 'Corregir y volver a ensayar.'), ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        <?php endforeach; ?>
        <div style="margin-top:6px; font-size:12px; color:#7F1D1D;">
            Vuelva a ensayar la(s) muestra(s) marcada(s) en rojo y luego emita un nuevo informe individual o consolidado para que regrese a revisión de Operaciones.
        </div>
    </div>
<?php endif; ?>

<?php if (!empty($fechasProgramadasLote)): ?>
    <div style="background:#F8FAFC; border:1px solid #CBD5E1; border-radius:9px; padding:10px 14px; margin-bottom:14px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
        <div style="font-size:12.5px; font-weight:700; color:#103487; display:flex; align-items:center; gap:7px;">
            <i class="fa-solid fa-calendar-day"></i>
            Muestras pendientes agrupadas por fecha de ruptura (ensayar juntas + RT-FM-60):
        </div>
        <div style="display:flex; flex-wrap:wrap; gap:8px;">
            <?php foreach ($fechasProgramadasLote as $fpItem):
                $fIso = (string)$fpItem['fecha'];
                $fTxt = date('d/m/Y', strtotime($fIso));
                $cntFp = (int)$fpItem['cantidad'];
                $urlFm60F = '/Cycsa/publico/laboratorio/imprimir-solicitud?id_hoja=' . (int)$id_hoja . '&fecha_ensayo=' . urlencode($fIso) . '&solo_proximos=1';
                $urlLoteF = '/Cycsa/publico/laboratorio/detalle-lote?id_hoja=' . (int)$id_hoja . (!empty($idDetalleFiltro) ? '&id_detalle=' . (int)$idDetalleFiltro : '') . '&fecha_ensayo=' . urlencode($fIso) . '&abrir_batch=1';
            ?>
                <div style="display:inline-flex; align-items:center; gap:5px; background:#FFFFFF; border:1px solid #CBD5E1; border-radius:7px; padding:4px 8px; font-size:12px;">
                    <strong style="color:#0F172A;"><?= htmlspecialchars($fTxt, ENT_QUOTES, 'UTF-8') ?></strong>
                    <span style="color:#64748B;">(<?= $cntFp ?>)</span>
                    <a href="<?= htmlspecialchars($urlFm60F, ENT_QUOTES, 'UTF-8') ?>" target="_blank" class="btn-accion btn-secondary-lab" style="padding:2px 7px; font-size:11px;" title="Imprimir RT-FM-60 solo de las muestras que se rompen el <?= htmlspecialchars($fTxt, ENT_QUOTES, 'UTF-8') ?>">
                        <i class="fa-solid fa-print"></i> FM-60
                    </a>
                    <a href="<?= htmlspecialchars($urlLoteF, ENT_QUOTES, 'UTF-8') ?>" class="btn-accion btn-primary-lab" style="padding:2px 8px; font-size:11px;" title="Ensayar juntas las <?= $cntFp ?> muestra(s) del <?= htmlspecialchars($fTxt, ENT_QUOTES, 'UTF-8') ?>">
                        <i class="fa-solid fa-flask-vial"></i> Ensayar juntas
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<div style="background-color: #eff6ff; color: #1e40af; padding: 10px 15px; border-radius: 8px; border: 1px solid #bfdbfe; border-left: 4px solid #2563eb; margin-bottom: 15px; font-size: 12.5px; display: flex; align-items: center; gap: 10px;">
    <i class="fa-solid fa-circle-info" style="font-size: 15px;"></i>
    <div>
        <strong>Flujo Laboratorio &rarr; Operaciones:</strong>
        Capture aquí las mediciones y ensaye sus probetas (individualmente o juntas por fecha). <strong>Operaciones revisará únicamente cuando usted emita un Informe Individual/Selección o un Informe Consolidado del lote.</strong>
    </div>
</div>
<?php if (!empty($exito)): ?>
    <div style="background-color: #f0fdf4; color: #166534; padding: 12px 16px; border-radius: 8px; border: 1px solid #bbf7d0; margin-bottom: 15px; font-size: 13.5px; display: flex; align-items: center; gap: 8px;">
        <i class="fa-solid fa-circle-check"></i> <?= htmlspecialchars((string)$exito, ENT_QUOTES, 'UTF-8') ?>
    </div>
<?php endif; ?>
<?php if (!empty($error)): ?>
    <div style="background-color: #fef2f2; color: #991b1b; padding: 12px 16px; border-radius: 8px; border: 1px solid #fecaca; margin-bottom: 15px; font-size: 13.5px; display: flex; align-items: center; gap: 8px;">
        <i class="fa-solid fa-circle-xmark"></i> <?= htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8') ?>
    </div>
<?php endif; ?>

<!-- TABLA ÚNICA DE MUESTRAS DEL LOTE (ORDEN EXACTO DE LA MATRIZ TÉCNICA) -->
<div class="lab-box" style="padding: 16px; overflow-x: auto;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 10px;">
        <h4 style="margin: 0; font-family: 'Outfit', sans-serif; font-size: 15px; font-weight: 800; color: var(--cycsa-azul);">
            <i class="fa-solid fa-list-ol"></i> Probetas y Ensayos Programados del Lote
        </h4>
        <span style="font-size: 12px; color: #64748b;">
            Secuencia definida en Operaciones &bull; Marque las muestras con resultado para emitir informe personalizado
        </span>
    </div>

    <!-- Barra de Selección de Muestras con Resultados para Emitir Informe (Consecutivo / No Consecutivo) -->
    <div id="barraSeleccionInforme" style="background: #f8fafc; border: 1.5px solid #cbd5e1; border-radius: 10px; padding: 12px 16px; margin-bottom: 14px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
        <div style="display: flex; flex-direction: column; gap: 4px; min-width: 240px;">
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <span style="font-size: 13px; font-weight: 800; color: #0f172a;">
                    <i class="fa-solid fa-list-check" style="color: var(--cycsa-azul);"></i>
                    Selección para Informe:
                </span>
                <span id="sel_contador_badge" class="badge-lab badge-programado" style="font-size: 11.5px;">0 seleccionada(s)</span>
                <span id="sel_modo_badge" class="badge-lab" style="display: none; font-size: 11px;"></span>
            </div>
            <div id="sel_preview_codigo_wrap" style="display: none; font-size: 12.5px; color: #334155;">
                Código oficial a emitir:
                <strong id="sel_preview_codigo" style="font-family: monospace; color: #103487; font-size: 13.5px; letter-spacing: 0.3px;"></strong>
                <span id="sel_preview_lista" style="display: block; font-size: 11px; color: #64748b; font-family: monospace; margin-top: 2px;"></span>
            </div>
            <div id="sel_ayuda_vacia" style="font-size: 12px; color: #64748b;">
                Seleccione las muestras que ya tienen resultado (consecutivas o salteadas). Si elige muestras salteadas se aplicará automáticamente el formato <strong>no consecutivo</strong> (separado por comas).
            </div>
        </div>
        <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
            <button type="button" class="btn-accion btn-secondary-lab" onclick="seleccionarTodasEnsayadas()" style="padding: 6px 11px; font-size: 12px;" <?= $totalEnsayadas <= 0 ? 'disabled' : '' ?>>
                <i class="fa-solid fa-check-double"></i> Todas con resultado
            </button>
            <button type="button" class="btn-accion btn-secondary-lab" onclick="limpiarSeleccionInforme()" id="btnLimpiarSeleccionInforme" style="padding: 6px 11px; font-size: 12px;" disabled>
                <i class="fa-solid fa-eraser"></i> Limpiar
            </button>
            <button type="button" class="btn-accion btn-secondary-lab" onclick="abrirPreviewSeleccionInforme()" id="btnPreviewInformeSeleccion" style="padding: 6px 12px; font-size: 12.5px;" disabled title="Previsualizar e imprimir el informe RT-FM-22 solo con las muestras seleccionadas">
                <i class="fa-solid fa-eye"></i> Vista Previa
            </button>
            <form id="formEmitirInformeSeleccion" method="POST" action="/Cycsa/publico/laboratorio/generar-informe-seleccion" style="display: inline-flex; margin: 0;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="id_hoja" value="<?= (int)$id_hoja ?>">
                <?php if (!empty($_GET['id_detalle'])): ?>
                    <input type="hidden" name="id_detalle" value="<?= (int)$_GET['id_detalle'] ?>">
                <?php endif; ?>
                <div id="sel_hidden_inputs"></div>
                <button type="submit" id="btnEmitirInformeSeleccion" class="btn-accion btn-primary-lab" style="padding: 7px 14px; font-size: 12.5px;" disabled title="Generar y registrar el informe oficial con las muestras seleccionadas">
                    <i class="fa-solid fa-file-signature"></i> Emitir Informe de Seleccionadas
                </button>
            </form>
        </div>
    </div>

    <table class="tabla-lab">
        <thead>
            <tr>
                <th style="width: 34px; text-align: center;">
                    <input type="checkbox" id="chkSeleccionarTodasEnsayadas" onchange="toggleSeleccionarTodasEnsayadas(this.checked)" title="Seleccionar todas las muestras con resultados" style="width: 15px; height: 15px; cursor: pointer;" <?= $totalEnsayadas <= 0 ? 'disabled' : '' ?>>
                </th>
                <th style="width: 30px;">#</th>
                <th>Código Muestra / Probeta</th>
                <th>Tipo / Réplica</th>
                <th>Moldeo</th>
                <th>Edad (Matriz)</th>
                <th>Fecha Programada</th>
                <th>Temp (°C)</th>
                <th>Área (in²)</th>
                <th>Tamaño</th>
                <th>Estado</th>
                <th>Ensayo (lb / PSI)</th>
                <th>Informe Parcial</th>
                <th style="text-align: right; width: 140px;">Acciones</th>
            </tr>
        </thead>
        <tbody>
            <?php 
            $hoyStr = date('Y-m-d');
            foreach (($muestrasLote ?? []) as $idxSec => $item): 
                $m = $item['muestra'] ?? [];
                $mId = (int)($m['muestra_id'] ?? 0);
                $especimenes = $item['especimenes'] ?? [];
                $esp = !empty($especimenes[0]) ? $especimenes[0] : null;
                $dm = $item['datos_matriz'] ?? [];
                $esReplica = !empty($m['is_qa_qc']) || ($m['replica_codigo'] ?? '') === '-CR' || str_ends_with((string)($m['codigo_lab'] ?? ''), '-CR');
                
                $codLab = (string)($esp['codigo_lab'] ?? ($m['codigo_lab'] ?? ''));
                $tempMuestra = $dm['temperatura_c'] ?? ($m['temperatura_c'] ?? null);
                
                $tamanoCil = $dm['tamano_cilindro'] ?? (!empty($esp['dimensiones']) ? $esp['dimensiones'] : null);
                $esAnulada = (strcasecmp((string)($m['estado_recepcion'] ?? ($m['estado'] ?? '')), 'Anulada') === 0)
                    || (strcasecmp((string)($esp['estado'] ?? ''), 'anulado') === 0);
                $ensayado = !$esAnulada && (!empty($esp['estado']) && $esp['estado'] === 'ensayado');
                $tieneRoturaEnMatriz = (!empty($dm['carga']) && (float)$dm['carga'] > 0 && ((!empty($dm['resistencia_psi']) && (float)$dm['resistencia_psi'] > 0) || (!empty($dm['area']) && (float)$dm['area'] > 0) || (!empty($dm['diametro_1']) && (float)$dm['diametro_1'] > 0 && !empty($dm['diametro_2']) && (float)$dm['diametro_2'] > 0)));
                $d1Fila = (!empty($dm['diametro_1']) && (float)$dm['diametro_1'] > 0) ? (float)$dm['diametro_1'] : 0.0;
                $d2Fila = (!empty($dm['diametro_2']) && (float)$dm['diametro_2'] > 0) ? (float)$dm['diametro_2'] : 0.0;
                if ($d1Fila > 0.0 && $d2Fila > 0.0) {
                    $areaVal = round(ConfigCalculoLabServicio::calcularAreaCilindroIn2($d1Fila, $d2Fila), 3);
                } elseif ($ensayado && !empty($esp['area']) && (float)$esp['area'] > 0) {
                    $areaVal = (float)$esp['area'];
                } elseif (($ensayado || $tieneRoturaEnMatriz) && !empty($dm['area']) && (float)$dm['area'] > 0) {
                    $areaVal = (float)$dm['area'];
                } elseif ($tieneRoturaEnMatriz && !empty($dm['resistencia_psi']) && (float)$dm['resistencia_psi'] > 0) {
                    $areaVal = round((float)$dm['carga'] / (float)$dm['resistencia_psi'], 3);
                } else {
                    $areaVal = null;
                }
                $tieneDatosListosMatriz = !$ensayado && $tieneRoturaEnMatriz && ($areaVal !== null && $areaVal > 0);
                $cargaMostrar = (!empty($esp['carga']) && (float)$esp['carga'] > 0) ? (float)$esp['carga'] : (float)($dm['carga'] ?? 0);
                $psiMostrar = (!empty($esp['esfuerzo_psi']) && (float)$esp['esfuerzo_psi'] > 0) ? (float)$esp['esfuerzo_psi'] : (float)($dm['resistencia_psi'] ?? 0);
                $kgcm2Mostrar = (!empty($esp['esfuerzo_kgcm2']) && (float)$esp['esfuerzo_kgcm2'] > 0) ? (float)$esp['esfuerzo_kgcm2'] : (float)($dm['resistencia_kgcm2'] ?? 0);
                if ($psiMostrar <= 0 && $cargaMostrar > 0 && $areaVal !== null && $areaVal > 0) {
                    $psiMostrar = round($cargaMostrar / $areaVal, 0);
                }
                if ($kgcm2Mostrar <= 0 && $psiMostrar > 0) {
                    $kgcm2Mostrar = round($psiMostrar / $divisorKgCm2Lab, 1);
                }
                $tipoFallaMostrar = !empty($esp['tipo_falla']) ? (string)$esp['tipo_falla'] : (string)($dm['tipo_falla'] ?? '');
                
                $edadDias = $dm['edad_dias'] ?? (!empty($esp['edad_dias']) ? (int)$esp['edad_dias'] : null);
                $fechaProg = $dm['fecha_rotura_programada'] ?? (!empty($esp['fecha_programada']) ? (string)$esp['fecha_programada'] : null);
                $fechaMoldeo = $dm['fecha_fabricacion'] ?? (!empty($m['fecha_moldeo']) ? (string)$m['fecha_moldeo'] : null);
                
                $planEdadId = !empty($esp['plan_edad_id']) ? (int)$esp['plan_edad_id'] : 0;
                $planId = !empty($item['plan']['id']) ? (int)$item['plan']['id'] : 0;
                $espId = !empty($esp['id']) ? (int)$esp['id'] : 0;
                
                $tieneProgramacion = ($edadDias !== null && $edadDias > 0) || !empty($fechaProg);
                $esVencido = (!$ensayado && !empty($fechaProg) && $fechaProg < $hoyStr);

                // Localizar informe parcial de la muestra/edad
                $infParcial = null;
                foreach (($item['edades'] ?? []) as $edRow) {
                    if ($planEdadId > 0 && (int)$edRow['id'] === $planEdadId) {
                        $infParcial = $edRow;
                        break;
                    }
                }
                if (!$infParcial && !empty($item['edades'][0])) {
                    $infParcial = $item['edades'][0];
                }
                $infParcialId = !empty($infParcial['informe_parcial_id']) ? (int)$infParcial['informe_parcial_id'] : 0;
                $infParcialNum = (string)($infParcial['informe_parcial_numero'] ?? '');
                $infParcialEst = (string)($infParcial['informe_parcial_estado'] ?? '');
                $devInfoMuestra = $muestrasDevueltasMapa[$mId] ?? null;
                $esDevueltaReensayo = (!$ensayado && !$esAnulada && $devInfoMuestra !== null);
            ?>
            <tr style="<?= $esAnulada ? 'background-color: #fef2f2; opacity: 0.78;' : ($esDevueltaReensayo ? 'background-color: #fef2f2; box-shadow: inset 3px 0 0 #dc2626;' : ($esReplica ? 'background-color: #fffdf5;' : '')) ?>" data-muestra-row="<?= $mId ?>">
                <td style="text-align: center;">
                    <?php if ($esAnulada): ?>
                        <input type="checkbox" disabled title="Muestra ANULADA permanentemente: no puede incluirse en informes ni reutilizarse" style="width: 15px; height: 15px; opacity: 0.35; cursor: not-allowed;">
                    <?php elseif ($ensayado && !$esReplica): ?>
                        <input type="checkbox"
                               class="chk-muestra-informe"
                               value="<?= $mId ?>"
                               data-codigo="<?= htmlspecialchars($codLab, ENT_QUOTES, 'UTF-8') ?>"
                               onchange="actualizarBarraSeleccionInforme()"
                               title="Seleccionar <?= htmlspecialchars($codLab, ENT_QUOTES, 'UTF-8') ?> para emitir informe"
                               style="width: 15px; height: 15px; cursor: pointer; accent-color: #103487;">
                    <?php elseif ($esReplica): ?>
                        <input type="checkbox" disabled title="Réplica interna de Control de Calidad (-CR): no se incluye en informes públicos" style="width: 15px; height: 15px; opacity: 0.35; cursor: not-allowed;">
                    <?php else: ?>
                        <input type="checkbox" disabled title="Pendiente de resultados: registre el ensayo para poder incluirla en un informe" style="width: 15px; height: 15px; opacity: 0.35; cursor: not-allowed;">
                    <?php endif; ?>
                </td>
                <td style="font-weight: 800; color: #64748b; font-size: 11px; white-space: nowrap;">
                    #<?= $idxSec + 1 ?> en Matriz
                </td>
                <td style="font-family: monospace; font-size: 13.5px; font-weight: 800; color: #0369a1; white-space: nowrap;">
                    <?php
                        if (!isset($mapaVerMuestrasLoteCache)) {
                            $mapaVerMuestrasLoteCache = [];
                            try {
                                $idHojaLoteCache = (int)($hoja['id'] ?? ($idHoja ?? 0));
                                if ($idHojaLoteCache > 0 && function_exists('obtenerMapaVersionesMuestrasPorHoja')) {
                                    $mapaVerMuestrasLoteCache = obtenerMapaVersionesMuestrasPorHoja(\Cycsa\Nucleo\Conexion::obtenerInstancia(), $idHojaLoteCache, null);
                                }
                            } catch (\Throwable $e) {
                                $mapaVerMuestrasLoteCache = [];
                            }
                        }
                        $verLoteDisplay = function_exists('resolverVersionMuestraParaCodigo')
                            ? resolverVersionMuestraParaCodigo((string)$codLab, $mapaVerMuestrasLoteCache, (int)($versionLoteActiva ?? 1))
                            : (int)($versionLoteActiva ?? 1);
                        $codLabMostrar = ($verLoteDisplay > 1 && !$esAnulada && function_exists('formatearCodigoMuestraVersionado'))
                            ? formatearCodigoMuestraVersionado((string)$codLab, $verLoteDisplay)
                            : (string)$codLab;
                    ?>
                    <i class="fa-solid fa-cube" style="color: #64748b; font-size: 11px;"></i>
                    <?= htmlspecialchars($codLabMostrar, ENT_QUOTES, 'UTF-8') ?>
                    <?php if ($verLoteDisplay > 1 && !$esAnulada): ?>
                        <span style="display: inline-block; margin-left: 4px; padding: 1px 5px; border-radius: 999px; font-size: 9.5px; font-weight: 700; background: #fef3c7; color: #92400e; border: 1px solid #fde68a; vertical-align: middle;" title="Muestra versionada (v<?= $verLoteDisplay ?>)">v<?= $verLoteDisplay ?></span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ($esReplica): ?>
                        <span class="badge-lab badge-replica" title="Réplica Control de Calidad (-CR)"><i class="fa-solid fa-clone"></i> Réplica Control de Calidad (-CR)</span>
                    <?php else: ?>
                        <span style="font-size: 12px; color: #64748b;">Normal</span>
                    <?php endif; ?>
                </td>
                <td style="font-size: 12px;">
                    <?= !empty($fechaMoldeo) ? htmlspecialchars(date('d/m/Y', strtotime($fechaMoldeo))) : '<span style="color:#94a3b8;">--</span>' ?>
                </td>
                <td>
                    <?php if ($edadDias !== null && $edadDias > 0): ?>
                        <strong style="color: #7c3aed; font-size: 13px;"><?= (int)$edadDias ?> días</strong>
                    <?php else: ?>
                        <span style="color: #b45309; font-size: 11.5px; font-weight: 600;"><i class="fa-solid fa-hourglass-start"></i> Pendiente</span>
                    <?php endif; ?>
                </td>
                <td style="font-size: 12.5px;">
                    <?php if (!empty($fechaProg)): ?>
                        <strong style="<?= $esVencido ? 'color:#dc2626;' : 'color:#1e293b;' ?>">
                            <?= htmlspecialchars(date('d/m/Y', strtotime($fechaProg))) ?>
                        </strong>
                    <?php else: ?>
                        <span style="color: #94a3b8; font-style: italic;">Sin programar</span>
                    <?php endif; ?>
                </td>
                <td style="font-size: 12px;">
                    <?= ($tempMuestra !== null && $tempMuestra !== '') ? (htmlspecialchars((string)$tempMuestra) . ' °C') : '<span style="color:#94a3b8;">--</span>' ?>
                </td>
                <td style="font-family: monospace; font-size: 12.5px;">
                    <?= ($areaVal !== null && $areaVal > 0) ? number_format($areaVal, 3) : '<span style="color:#94a3b8;">--</span>' ?>
                </td>
                <td style="font-size: 11.5px; color: #475569;">
                    <?= !empty($tamanoCil) ? htmlspecialchars($tamanoCil) : '<span style="color:#94a3b8;">--</span>' ?>
                </td>
                <td>
                    <?php if ($esAnulada): ?>
                        <span class="badge-lab" style="background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5;" title="Muestra anulada permanentemente (código bloqueado sin reutilización)"><i class="fa-solid fa-ban"></i> Anulada</span>
                    <?php elseif ($esDevueltaReensayo): ?>
                        <span class="badge-lab badge-devuelto" title="Devuelta por Operaciones: <?= htmlspecialchars((string)($devInfoMuestra['motivo'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                            <i class="fa-solid fa-rotate-left"></i> Devuelta · Re-ensayar
                        </span>
                    <?php elseif ($ensayado): ?>
                        <span class="badge-lab badge-ensayado"><i class="fa-solid fa-check"></i> Ensayado</span>
                    <?php elseif ($tieneDatosListosMatriz): ?>
                        <span class="badge-lab" style="background: #e0f2fe; color: #0369a1; border: 1px solid #7dd3fc;" title="Datos de ensayo ya precargados desde la matriz; pulse Ensayar para registrar el ensayo.">
                            <i class="fa-solid fa-flask-vial"></i> Listo para ensayar
                        </span>
                    <?php elseif ($esVencido): ?>
                        <span class="badge-lab badge-vencido"><i class="fa-solid fa-triangle-exclamation"></i> Vencido</span>
                    <?php elseif ($tieneProgramacion): ?>
                        <span class="badge-lab badge-programado">Programado</span>
                    <?php else: ?>
                        <span class="badge-lab badge-curado" title="Pendiente de definir fecha o edad en Operaciones">Pendiente Operaciones</span>
                    <?php endif; ?>
                </td>
                <td style="font-size: 12px; white-space: nowrap;">
                    <?php if ($ensayado): ?>
                        <div style="line-height: 1.35;">
                            <strong style="color: #047857; font-family: monospace; font-size: 13px;">
                                <?= number_format($psiMostrar, 0) ?> PSI
                            </strong>
                            <span style="font-size: 11px; color: #64748b;">(<?= number_format($kgcm2Mostrar, 1) ?> kg/cm²)</span>
                            <div style="font-size: 11px; color: #475569;">
                                Carga: <strong><?= number_format($cargaMostrar, 0) ?> lb</strong>
                                <?php if ($tipoFallaMostrar !== ''): ?>
                                    &bull; <span style="font-size: 10.5px; color: #64748b;" title="<?= htmlspecialchars($tipoFallaMostrar, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(explode('(', $tipoFallaMostrar)[0]) ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php elseif ($tieneDatosListosMatriz): ?>
                        <div style="line-height: 1.35; opacity: 0.9;">
                            <span style="font-size: 10.5px; font-weight: 700; color: #0369a1; text-transform: uppercase;">Precargado matriz:</span>
                            <strong style="color: #334155; font-family: monospace; font-size: 12.5px;">
                                <?= number_format($psiMostrar, 0) ?> PSI
                            </strong>
                            <div style="font-size: 11px; color: #64748b;">
                                Carga: <strong><?= number_format($cargaMostrar, 0) ?> lb</strong> &bull; <em>Pulse Ensayar</em>
                            </div>
                        </div>
                    <?php else: ?>
                        <span style="color:#94a3b8; font-size: 11.5px;">--</span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ($esAnulada): ?>
                        <span style="color:#991b1b; font-style:italic; font-size:11px;">Anulada (bloqueada)</span>
                    <?php elseif ($ensayado): ?>
                        <?php if (!empty($infParcialId)): ?>
                            <div style="display: flex; flex-direction: column; gap: 3px;">
                                <a href="/Cycsa/publico/laboratorio/ver-informe?id=<?= $infParcialId ?>" target="_blank" style="font-family: monospace; font-weight: 800; color: #0369a1; font-size: 12px; white-space: nowrap; text-decoration: underline;" title="Ver/Imprimir Informe Parcial Oficial">
                                    <i class="fa-solid fa-file-lines" style="color: #64748b; font-size: 10.5px;"></i> <?= htmlspecialchars($infParcialNum, ENT_QUOTES, 'UTF-8') ?>
                                </a>
                                <div style="display: flex; gap: 4px; align-items: center; flex-wrap: wrap;">
                                    <?php if ($infParcialEst === 'aprobado'): ?>
                                        <span class="badge-lab badge-aprobado"><i class="fa-solid fa-check"></i> Aprobado</span>
                                    <?php elseif ($infParcialEst === 'devuelto'): ?>
                                        <span class="badge-lab badge-devuelto"><i class="fa-solid fa-xmark"></i> Devuelto</span>
                                    <?php else: ?>
                                        <span class="badge-lab badge-revision"><i class="fa-solid fa-clock"></i> En Revisión</span>
                                    <?php endif; ?>
                                    <a href="/Cycsa/publico/laboratorio/ver-informe?id=<?= $infParcialId ?>" target="_blank" class="btn-accion btn-secondary-lab" style="padding: 2px 6px; font-size: 10px;" title="Ver/Imprimir Informe">
                                        <i class="fa-solid fa-eye"></i> Ver
                                    </a>
                                </div>
                                <?php if ($infParcialEst === 'en_revision' && ($rolUsuario === 1 || $rolUsuario === 3)): ?>
                                    <div style="display: inline-flex; gap: 4px; margin-top: 2px;">
                                        <form method="POST" action="/Cycsa/publico/laboratorio/procesar-revision-informe" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="id_hoja" value="<?= (int)$id_hoja ?>">
                                            <input type="hidden" name="muestra_id" value="<?= $mId ?>">
                                            <input type="hidden" name="informe_id" value="<?= $infParcialId ?>">
                                            <input type="hidden" name="nuevo_estado" value="aprobado">
                                            <button type="submit" class="btn-accion btn-success-lab" style="padding: 2px 7px; font-size: 10px;" title="Aprobar Informe Parcial">
                                                <i class="fa-solid fa-check"></i> Aprobar
                                            </button>
                                        </form>
                                        <button type="button" class="btn-accion btn-warning-lab" style="padding: 2px 7px; font-size: 10px;" onclick="abrirModalDevolverInforme(<?= $infParcialId ?>, '<?= htmlspecialchars($infParcialNum, ENT_QUOTES) ?>')" title="Devolver con observaciones">
                                            <i class="fa-solid fa-rotate-left"></i> Devolver
                                        </button>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <form method="POST" action="/Cycsa/publico/laboratorio/generar-informe-parcial" style="display:inline;">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="id_hoja" value="<?= (int)$id_hoja ?>">
                                <input type="hidden" name="muestra_id" value="<?= $mId ?>">
                                <input type="hidden" name="plan_edad_id" value="<?= $planEdadId ?: (!empty($infParcial['id']) ? (int)$infParcial['id'] : 0) ?>">
                                <button type="submit" class="btn-accion btn-primary-lab" style="padding: 4px 9px; font-size: 11px; white-space: nowrap;" title="Emitir Informe Parcial Ciego según ISO/IEC 17025">
                                    <i class="fa-solid fa-file-circle-plus"></i> Sacar Parcial
                                </button>
                            </form>
                        <?php endif; ?>
                    <?php else: ?>
                        <span style="color:#94a3b8; font-style:italic; font-size:11.5px;">Pendiente ensayo</span>
                    <?php endif; ?>
                </td>
                <td style="text-align: right; white-space: nowrap;">
                    <div style="display: inline-flex; gap: 5px; align-items: center; justify-content: flex-end;">
                        <?php if ($esAnulada): ?>
                            <span style="font-size: 11px; font-weight: 700; color: #991b1b;" title="Código bloqueado permanentemente (ISO 17025)">
                                <i class="fa-solid fa-ban"></i> Código bloqueado
                            </span>
                        <?php elseif ($ensayado): ?>
                            <span style="font-size: 11.5px; font-weight: 700; color: #047857;" title="Ensayo registrado">
                                <i class="fa-solid fa-circle-check"></i> Ensayado
                            </span>
                            <?php if (!empty($infParcialId)): ?>
                                <a href="/Cycsa/publico/laboratorio/ver-informe?id=<?= $infParcialId ?>" target="_blank" class="btn-accion btn-primary-lab" style="padding: 3px 8px; font-size: 11px;" title="Ver/Imprimir Informe Oficial">
                                    <i class="fa-solid fa-eye"></i> Ver Informe
                                </a>
                            <?php else: ?>
                                <a href="/Cycsa/publico/laboratorio/ver-informe?id_hoja=<?= (int)$id_hoja ?>" target="_blank" class="btn-accion btn-secondary-lab" style="padding: 3px 8px; font-size: 11px;" title="Ver Reporte Oficial del Lote">
                                    <i class="fa-solid fa-eye"></i> Ver Lote
                                </a>
                            <?php endif; ?>
                        <?php elseif ($tieneDatosListosMatriz && $espId > 0):
                            $tolEspBtn = $resolverToleranciaAstmReal((int)($edadDias ?: 28), $esp['tolerancia_horas'] ?? null);
                        ?>
                            <button type="button"
                                    class="btn-accion btn-success-lab"
                                    onclick="romperAutomaticoDesdeMatriz(<?= $mId ?>, <?= $espId ?>, '<?= htmlspecialchars($codLab, ENT_QUOTES) ?>', <?= (int)$planEdadId ?>, <?= (int)($edadDias ?: 28) ?>, '<?= htmlspecialchars((string)$fechaProg, ENT_QUOTES) ?>', <?= $tolEspBtn ?>, '<?= htmlspecialchars((string)($fechaMoldeo ?? ''), ENT_QUOTES) ?>', this)"
                                    title="Registrar ensayo automáticamente usando los datos ya cargados">
                                <i class="fa-solid fa-flask-vial"></i> Ensayar
                            </button>
                            <button type="button"
                                    class="btn-accion btn-secondary-lab"
                                    style="padding: 6px 8px;"
                                    onclick="abrirModalRegistrarRoturaLote(<?= $mId ?>, <?= $espId ?>, '<?= htmlspecialchars($codLab, ENT_QUOTES) ?>', <?= (int)$planEdadId ?>, <?= (int)($edadDias ?: 28) ?>, '<?= htmlspecialchars((string)$fechaProg, ENT_QUOTES) ?>', <?= $tolEspBtn ?>, '<?= htmlspecialchars((string)($fechaMoldeo ?? ''), ENT_QUOTES) ?>')"
                                    title="Revisar o editar datos antes de ensayar">
                                <i class="fa-solid fa-sliders"></i>
                            </button>
                        <?php elseif ($espId > 0):
                            $tolEspBtn = $resolverToleranciaAstmReal((int)($edadDias ?: 28), $esp['tolerancia_horas'] ?? null);
                        ?>
                            <button type="button"
                                    class="btn-accion btn-primary-lab"
                                    onclick="abrirModalRegistrarRoturaLote(<?= $mId ?>, <?= $espId ?>, '<?= htmlspecialchars($codLab, ENT_QUOTES) ?>', <?= (int)$planEdadId ?>, <?= (int)($edadDias ?: 28) ?>, '<?= htmlspecialchars((string)$fechaProg, ENT_QUOTES) ?>', <?= $tolEspBtn ?>, '<?= htmlspecialchars((string)($fechaMoldeo ?? ''), ENT_QUOTES) ?>')"
                                    title="Ingresar mediciones y registrar ensayo ahora mismo">
                                <i class="fa-solid fa-flask-vial"></i> Ensayar
                            </button>
                        <?php endif; ?>

                        <?php if ($puedeReidentificar && $planId > 0 && !$ensayado && !$esAnulada): ?>
                            <button type="button" class="btn-accion btn-secondary-lab" onclick="abrirModalOverride(<?= $mId ?>, <?= $planId ?>, '<?= htmlspecialchars($codLab, ENT_QUOTES) ?>', <?= (int)($edadDias ?: 0) ?>, '<?= htmlspecialchars((string)$fechaProg, ENT_QUOTES) ?>')" title="Ajustar fecha o edad bajo autorización">
                                <i class="fa-solid fa-pen-to-square"></i>
                            </button>
                        <?php endif; ?>

                        <?php if (!$esAnulada && in_array((int)$rolUsuario, [1, 2, 3], true)): ?>
                            <button type="button" class="btn-accion" style="background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; padding: 5px 8px;" onclick="abrirModalAnularMuestra(<?= $mId ?>, '<?= htmlspecialchars($codLab, ENT_QUOTES) ?>')" title="Anular muestra permanentemente (el código no podrá reutilizarse)">
                                <i class="fa-solid fa-ban"></i>
                            </button>
                        <?php endif; ?>

                        <a href="/Cycsa/publico/laboratorio/detalle-muestra?muestra_id=<?= $mId ?>" class="btn-accion btn-secondary-lab" title="Detalle individual / auditoría de la muestra">
                            <i class="fa-solid fa-up-right-from-square"></i>
                        </a>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($muestrasLote)): ?>
            <tr>
                <td colspan="14" style="text-align: center; padding: 25px; color: #64748b;">
                    No se encontraron muestras registradas para este lote.
                </td>
            </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- 4. ROMPIMIENTO CONSOLIDADO E INFORMES OFICIALES DEL LOTE (RT-FM-13) -->
<div class="lab-box">
    <div style="display:flex; justify-content:space-between; align-items:center; border-bottom: 2px solid #e2e8f0; padding-bottom: 12px; margin-bottom: 16px; flex-wrap: wrap; gap: 12px;">
        <div>
            <h4 style="margin: 0; font-family: 'Outfit', sans-serif; font-size: 16px; font-weight: 800; color: var(--cycsa-azul); display: flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-file-shield" style="color: #0284c7;"></i>
                Ensayo Consolidado e Informes Oficiales del Lote
            </h4>
            <span style="font-size: 12.5px; color: #64748b;">
                Progreso del lote: <strong><?= $totalEnsayadas ?> de <?= $totalProbetas ?> probetas ensayadas</strong> &bull;
                Al emitir un <strong>Informe Individual/Selección</strong> o un <strong>Informe Consolidado</strong>, este pasa automáticamente a revisión en <strong>Operaciones</strong>.
            </span>
        </div>
        <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
            <a href="/Cycsa/publico/laboratorio/ver-informe?id_hoja=<?= (int)$id_hoja ?>" target="_blank" class="btn-accion btn-primary-lab" style="font-size: 13px; padding: 7px 16px;" title="Ver/Imprimir Expediente Técnico y Matriz Oficial de Resultados">
                <i class="fa-solid fa-eye"></i> Ver Reporte Oficial del Lote
            </a>
            <?php if ($puedeConsolidarTodoElLote): ?>
                <form method="POST" action="/Cycsa/publico/laboratorio/generar-informe-consolidado-lote" style="display:inline;" onsubmit="return confirm('¿Emitir el Informe Consolidado con todas las probetas ensayadas de este lote y enviarlo a revisión de Operaciones?');">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="id_hoja" value="<?= (int)$id_hoja ?>">
                    <?php if (!empty($idDetalleFiltro)): ?>
                        <input type="hidden" name="id_detalle" value="<?= (int)$idDetalleFiltro ?>">
                    <?php endif; ?>
                    <button type="submit" class="btn-accion btn-success-lab" style="font-size: 13px; padding: 7px 16px;">
                        <i class="fa-solid fa-award"></i> Emitir Informe Consolidado (Enviar a Operaciones)
                    </button>
                </form>
            <?php else: ?>
                <button type="button" class="btn-accion btn-secondary-lab" disabled style="opacity: 0.65; cursor: not-allowed; font-size: 12.5px; padding: 7px 14px;" title="Para emitir el Informe Consolidado, todas las probetas activas del lote deben estar ensayadas.">
                    <i class="fa-solid fa-lock"></i> Consolidado Pendiente (<?= max(0, $totalProbetasPublicas - $totalEnsayadasPublicas) ?> probeta(s) por ensayar)
                </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Tabla Unificada de Informes del Lote -->
    <div style="overflow-x: auto;">
        <table class="tabla-lab">
            <thead>
                <tr>
                    <th>Muestra / Probeta</th>
                    <th>Número de Informe</th>
                    <th>Tipo</th>
                    <th>Versión</th>
                    <th>Fecha Emisión</th>
                    <th>Estado Calidad</th>
                    <th>Aprobado Por</th>
                    <th>Observaciones / Motivo</th>
                    <th>Integridad SHA-256</th>
                    <th style="text-align: right; width: 140px;">Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach (($informesLote ?? []) as $inf): 
                    $esConsolidado = ($inf['tipo'] === 'consolidado');
                    $esSeleccionPers = !empty($inf['es_seleccion_personalizada']);
                    $codigosSelInf = is_array($inf['muestras_seleccionadas_codigos'] ?? null) ? $inf['muestras_seleccionadas_codigos'] : [];
                    $modoSecInf = (string)($inf['modo_secuencia'] ?? 'unica');
                ?>
                <tr>
                    <td style="font-family: monospace; font-weight: 800; color: #0369a1; font-size: 12.5px; max-width: 240px;">
                        <?php
                            $verInfFila = (int)($inf['version'] ?? 1);
                            $codigosSelInfMostrar = ($verInfFila > 1 && function_exists('formatearCodigoMuestraVersionado'))
                                ? array_map(static fn($c) => formatearCodigoMuestraVersionado((string)$c, $verInfFila), $codigosSelInf)
                                : $codigosSelInf;
                            $codLabInfMostrar = ($verInfFila > 1 && function_exists('formatearCodigoMuestraVersionado'))
                                ? formatearCodigoMuestraVersionado((string)($inf['codigo_lab'] ?? 'LOTE'), $verInfFila)
                                : (string)($inf['codigo_lab'] ?? 'LOTE');
                        ?>
                        <?php if ($esSeleccionPers && !empty($codigosSelInfMostrar)): ?>
                            <div style="word-break: break-word; line-height: 1.35;">
                                <?= htmlspecialchars(implode(', ', $codigosSelInfMostrar), ENT_QUOTES, 'UTF-8') ?>
                            </div>
                            <div style="margin-top: 3px;">
                                <span style="font-family: sans-serif; font-size: 10px; font-weight: 700; padding: 2px 6px; border-radius: 10px; background: <?= $modoSecInf === 'no_consecutivo' ? '#fef3c7; color: #92400e; border: 1px solid #fde68a;' : '#e0f2fe; color: #0369a1; border: 1px solid #bae6fd;' ?>">
                                    <?= count($codigosSelInfMostrar) ?> muestra(s) &bull; <?= $modoSecInf === 'no_consecutivo' ? 'No consecutivo' : ($modoSecInf === 'consecutivo' ? 'Consecutivo' : 'Única') ?>
                                </span>
                            </div>
                        <?php else: ?>
                            <?= htmlspecialchars($codLabInfMostrar, ENT_QUOTES, 'UTF-8') ?>
                        <?php endif; ?>
                    </td>
                    <td style="font-family: monospace; font-weight: 800; color: #0f172a; font-size: 13px;">
                        <?= htmlspecialchars((string)$inf['numero'], ENT_QUOTES, 'UTF-8') ?>
                    </td>
                    <td>
                        <?php if ($esConsolidado): ?>
                            <span class="badge-lab" style="background:#e0e7ff; color:#3730a3; border:1px solid #c7d2fe;">
                                <i class="fa-solid fa-award"></i> Consolidado Final
                            </span>
                        <?php elseif ($esSeleccionPers): ?>
                            <span class="badge-lab" style="background:#f0f9ff; color:#0369a1; border:1px solid #bae6fd;">
                                <i class="fa-solid fa-list-check"></i> Selección (<?= max(1, count($codigosSelInf)) ?>)
                            </span>
                        <?php else: ?>
                            <span class="badge-lab badge-programado">
                                <i class="fa-solid fa-file-lines"></i> Parcial Periódico
                            </span>
                        <?php endif; ?>
                    </td>
                    <td style="font-weight: 700;">v<?= (int)$inf['version'] ?></td>
                    <td style="font-size: 12px;"><?= htmlspecialchars(date('d/m/Y H:i', strtotime($inf['created_at']))) ?></td>
                    <td>
                        <?php if ($inf['estado'] === 'aprobado'): ?>
                            <span class="badge-lab badge-aprobado"><i class="fa-solid fa-check"></i> Aprobado</span>
                        <?php elseif ($inf['estado'] === 'devuelto'): ?>
                            <span class="badge-lab badge-devuelto"><i class="fa-solid fa-xmark"></i> Devuelto</span>
                        <?php elseif ($inf['estado'] === 'anulado'): ?>
                            <span class="badge-lab badge-devuelto" style="background:#fee2e2; color:#991b1b;"><i class="fa-solid fa-ban"></i> Anulado (Sustituido)</span>
                        <?php else: ?>
                            <span class="badge-lab badge-revision"><i class="fa-solid fa-clock"></i> En Revisión</span>
                        <?php endif; ?>
                    </td>
                    <td style="font-size: 12px;"><?= htmlspecialchars((string)($inf['aprobado_por_nombre'] ?: 'Gerencia de Calidad')) ?></td>
                    <td style="font-size: 11.5px; color: #64748b; max-width: 220px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                        <?= htmlspecialchars((string)($inf['motivo_reemision'] ? ('Sustituido: ' . $inf['motivo_reemision']) : ($inf['motivo_devolucion'] ?: ($inf['observaciones'] ?: '--')))) ?>
                    </td>
                    <td style="font-family: monospace; font-size: 11px; color: #64748b;">
                        <?php if (!empty($inf['sha256'])): ?>
                            <span title="<?= htmlspecialchars((string)$inf['sha256'], ENT_QUOTES, 'UTF-8') ?>">
                                <?= htmlspecialchars(substr((string)$inf['sha256'], 0, 10)) ?>&hellip;
                            </span>
                        <?php else: ?>
                            <span style="color:#94a3b8;">--</span>
                        <?php endif; ?>
                    </td>
                    <td style="text-align: right; white-space: nowrap;">
                        <div style="display: inline-flex; gap: 4px; align-items: center; justify-content: flex-end;">
                            <a href="/Cycsa/publico/laboratorio/ver-informe?id=<?= (int)$inf['id'] ?>" target="_blank" class="btn-accion btn-primary-lab" style="padding: 4px 8px; font-size: 11px;" title="Ver/Imprimir Informe Oficial">
                                <i class="fa-solid fa-eye"></i> Ver Informe
                            </a>
                            <?php if ($inf['estado'] === 'en_revision' && ($rolUsuario === 1 || $rolUsuario === 3)): ?>
                                <form method="POST" action="/Cycsa/publico/laboratorio/procesar-revision-informe" style="display:inline;">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="id_hoja" value="<?= (int)$id_hoja ?>">
                                    <input type="hidden" name="muestra_id" value="<?= (int)$inf['muestra_id'] ?>">
                                    <input type="hidden" name="informe_id" value="<?= (int)$inf['id'] ?>">
                                    <input type="hidden" name="nuevo_estado" value="aprobado">
                                    <button type="submit" class="btn-accion btn-success-lab" style="padding: 4px 8px; font-size: 11px;" title="Aprobar Informe Oficial">
                                        <i class="fa-solid fa-thumbs-up"></i> Aprobar
                                    </button>
                                </form>
                                <button type="button" class="btn-accion btn-warning-lab" style="padding: 4px 8px; font-size: 11px;" onclick="abrirModalDevolverInforme(<?= (int)$inf['id'] ?>, '<?= htmlspecialchars((string)$inf['numero'], ENT_QUOTES) ?>')" title="Devolver con observaciones técnicas">
                                    <i class="fa-solid fa-rotate-left"></i> Devolver
                                </button>
                            <?php elseif ($inf['estado'] === 'aprobado' && ($rolUsuario === 1 || $rolUsuario === 3)): ?>
                                <button type="button" onclick="abrirModalReemitirInforme(<?= (int)$inf['id'] ?>, '<?= htmlspecialchars((string)$inf['numero'], ENT_QUOTES) ?>')" class="btn-accion btn-warning-lab" style="padding: 4px 8px; font-size: 11px;" title="Reemitir informe oficial (N+1) según ISO/IEC 17025">
                                    <i class="fa-solid fa-arrows-rotate"></i> Reemitir
                                </button>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($informesLote)): ?>
                <tr>
                    <td colspan="10" style="text-align: center; padding: 25px; color: #64748b; font-size: 13px;">
                        <i class="fa-solid fa-file-circle-xmark" style="font-size: 24px; color: #94a3b8; display: block; margin-bottom: 6px;"></i>
                        No se han emitido informes para este lote aún. Realice los rompimientos periódicos y emita los informes parciales para iniciar el expediente técnico.
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Captura de Rotura Individual -->
<div id="modalRegistrarRotura" class="modal-lab">
    <div class="modal-lab-content">
        <div class="modal-header-sobrio">
            <h3 style="margin: 0; font-size: 17px; font-weight: 800; color: #0f172a;">
                <i class="fa-solid fa-flask-vial" style="color: var(--cycsa-azul);"></i> Captura de Ensayo: <span id="rot_esp_codigo" style="font-family: monospace; color: var(--cycsa-azul);"></span>
            </h3>
            <button type="button" onclick="cerrarModalRegistrarRotura()" style="border: none; background: none; font-size: 24px; cursor: pointer; color: #64748b;">&times;</button>
        </div>

        <form method="POST" action="/Cycsa/publico/laboratorio/registrar-rotura">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="id_hoja" value="<?= (int)$id_hoja ?>">
            <input type="hidden" name="id_detalle_lote" value="<?= $hcIdDetVal ?>">
            <input type="hidden" name="lote_key" value="<?= htmlspecialchars($hcLoteKeyVal, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="fecha_lote" value="<?= htmlspecialchars($hcFechaLoteVal, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="especimenes_ids_lote" value="<?= htmlspecialchars($hcEspIdsCsv, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="id_tecnico_hoja" value="<?= $hcTecIdLote ?>">
            <input type="hidden" id="rot_muestra_id" name="muestra_id" value="">
            <input type="hidden" id="rot_especimen_id" name="especimen_id" value="">
            <input type="hidden" id="rot_plan_edad_id" name="plan_edad_id" value="">
            <input type="hidden" id="rot_edad_dias" name="edad_dias" value="">
            <input type="hidden" id="rot_fecha_moldeo" value="">
            <input type="hidden" id="rot_fecha_prog" value="">
            <input type="hidden" id="rot_tol_horas" value="20">

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; margin-bottom: 14px;">
                <div>
                    <label style="font-size: 11.5px; font-weight: 700; color: #475569; display: flex; align-items: center; justify-content: space-between; margin-bottom: 4px;">
                        <span>Fecha y Hora de Ensayo:</span>
                        <button type="button" onclick="establecerFechaActualRoturaLote()" style="border: 1px solid #cbd5e1; background: #f8fafc; color: #103487; border-radius: 5px; padding: 1px 8px; font-size: 10.5px; font-weight: 700; cursor: pointer;" title="Colocar fecha y hora actual">
                            <i class="fa-regular fa-clock"></i> Ahora
                        </button>
                    </label>
                    <input type="datetime-local" id="rot_fecha_real" name="fecha_real" class="form-control" style="width: 100%; height: 38px; border: 1px solid #cbd5e1; border-radius: 6px; padding: 4px 8px;" value="<?= date('Y-m-d\TH:i') ?>" onchange="verificarToleranciaTiempoLote(); calcularEsfuerzoLote();" required>
                </div>
                <div>
                    <label style="font-size: 11.5px; font-weight: 700; color: #475569; display: block; margin-bottom: 4px;">Tipo de Falla (ASTM C39):</label>
                    <select name="tipo_falla" class="form-control" style="width: 100%; height: 38px; border: 1px solid #cbd5e1; border-radius: 6px; padding: 4px 8px;">
                        <option value="Tipo 1 (Cono bien formado)">Tipo 1 (Cono bien formado)</option>
                        <option value="Tipo 2 (Cono y división)">Tipo 2 (Cono y división)</option>
                        <option value="Tipo 3 (División columnar)">Tipo 3 (División columnar)</option>
                        <option value="Tipo 4 (Fractura diagonal)">Tipo 4 (Fractura diagonal)</option>
                        <option value="Tipo 5 (Fractura en esquinas)">Tipo 5 (Fractura en esquinas)</option>
                        <option value="Tipo 6 (Extremo en punta)">Tipo 6 (Extremo en punta)</option>
                    </select>
                </div>
            </div>

            <!-- Dimensiones y Masa RT-FM-61 visibles directamente -->
            <div style="background: #f8fafc; border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 12px 14px; margin-bottom: 14px;">
                <div style="font-size: 12px; font-weight: 800; color: #103487; margin-bottom: 10px;">
                    <i class="fa-solid fa-ruler-combined"></i> Mediciones del Espécimen (RT-FM-61)
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(115px, 1fr)); gap: 10px;">
                    <div>
                        <label style="font-size: 11px; font-weight: 700; color: #475569; display: block; margin-bottom: 3px;">D1 (cm):</label>
                        <input type="text" inputmode="decimal" name="datos_crudos[diametro_1]" id="hc_d1" class="form-control" style="width: 100%; height: 36px; border: 1px solid #cbd5e1; border-radius: 6px; padding: 4px 8px;" placeholder="Ej. 10.10" oninput="recalcularAreaLote()">
                    </div>
                    <div>
                        <label style="font-size: 11px; font-weight: 700; color: #475569; display: block; margin-bottom: 3px;">D2 (cm):</label>
                        <input type="text" inputmode="decimal" name="datos_crudos[diametro_2]" id="hc_d2" class="form-control" style="width: 100%; height: 36px; border: 1px solid #cbd5e1; border-radius: 6px; padding: 4px 8px;" placeholder="Ej. 10.10" oninput="recalcularAreaLote()">
                    </div>
                    <div>
                        <label style="font-size: 11px; font-weight: 700; color: #475569; display: block; margin-bottom: 3px;">L1 (cm):</label>
                        <input type="text" inputmode="decimal" name="datos_crudos[largo_1]" id="hc_l1" class="form-control" style="width: 100%; height: 36px; border: 1px solid #cbd5e1; border-radius: 6px; padding: 4px 8px;" placeholder="Ej. 20.20" oninput="calcularEsfuerzoLote()">
                    </div>
                    <div>
                        <label style="font-size: 11px; font-weight: 700; color: #475569; display: block; margin-bottom: 3px;">L2 (cm):</label>
                        <input type="text" inputmode="decimal" name="datos_crudos[largo_2]" id="hc_l2" class="form-control" style="width: 100%; height: 36px; border: 1px solid #cbd5e1; border-radius: 6px; padding: 4px 8px;" placeholder="Ej. 20.20" oninput="calcularEsfuerzoLote()">
                    </div>
                    <div>
                        <label style="font-size: 11px; font-weight: 700; color: #475569; display: block; margin-bottom: 3px;">Masa (kg):</label>
                        <input type="text" inputmode="decimal" name="datos_crudos[masa_kg]" id="hc_masa" class="form-control" style="width: 100%; height: 36px; border: 1px solid #cbd5e1; border-radius: 6px; padding: 4px 8px;" placeholder="Ej. 3.920" oninput="calcularEsfuerzoLote()">
                    </div>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; margin-bottom: 14px;">
                <div>
                    <label style="font-size: 11.5px; font-weight: 700; color: #475569; display: block; margin-bottom: 4px;">Carga Máxima de Ensayo (lb): *</label>
                    <input type="text" inputmode="decimal" id="rot_carga" name="carga" class="form-control" style="width: 100%; height: 38px; font-weight: 800; font-family: monospace; font-size: 15px; border: 1.5px solid #0369a1; border-radius: 6px; padding: 4px 8px;" value="" placeholder="Ej. 44840" oninput="calcularEsfuerzoLote()" required>
                </div>
                <div>
                    <label style="font-size: 11.5px; font-weight: 700; color: #475569; display: block; margin-bottom: 4px;">Área Transversal (in²) [Calculada de D1/D2]: *</label>
                    <input type="text" inputmode="decimal" id="rot_area" name="area" class="form-control" style="width: 100%; height: 38px; border: 1px solid #cbd5e1; border-radius: 6px; padding: 4px 8px; background: #f1f5f9; font-family: monospace; font-weight: 700;" value="" placeholder="Ingrese D1 y D2" readonly required>
                </div>
            </div>

            <div style="background: #f8fafc; border: 1.5px solid #e2e8f0; border-radius: 8px; padding: 10px; margin-bottom: 14px; display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; text-align: center;">
                <div>
                    <span style="font-size: 10.5px; color: #64748b; font-weight: 700;">Área (in²):</span>
                    <div id="calc_area_in2" style="font-size: 14px; font-weight: 800; font-family: monospace; color: #334155;">--</div>
                </div>
                <div>
                    <span style="font-size: 10.5px; color: #64748b; font-weight: 700;">Volumen (m³):</span>
                    <div id="calc_vol_m3" style="font-size: 14px; font-weight: 800; font-family: monospace; color: #334155;">--</div>
                </div>
                <div>
                    <span style="font-size: 10.5px; color: #64748b; font-weight: 700;">Peso Vol. (kg/m³):</span>
                    <div id="calc_pv" style="font-size: 14px; font-weight: 800; font-family: monospace; color: #7c3aed;">--</div>
                </div>
                <div>
                    <span style="font-size: 10.5px; color: #64748b; font-weight: 700;">Edad Real (días):</span>
                    <div id="calc_edad_dias" style="font-size: 14px; font-weight: 800; font-family: monospace; color: #0f172a;">--</div>
                </div>
                <div>
                    <span style="font-size: 10.5px; color: #64748b; font-weight: 700;">R. Compresión (psi):</span>
                    <div id="calc_psi" style="font-size: 17px; font-weight: 800; font-family: monospace; color: #0369a1;">--</div>
                </div>
                <div>
                    <span style="font-size: 10.5px; color: #64748b; font-weight: 700;">R. Compresión (kgf/cm²):</span>
                    <div id="calc_kgcm2" style="font-size: 17px; font-weight: 800; font-family: monospace; color: #047857;">--</div>
                </div>
            </div>

            <!-- Nota informativa de referencia temporal (no bloqueante: se puede ensayar en cualquier momento) -->
            <div id="box_justificacion_tolerancia_lote" style="display: none; background: #fffbeb; border: 1px solid #fcd34d; border-radius: 8px; padding: 10px 14px; margin-bottom: 14px;">
                <div style="font-size: 12.5px; font-weight: 700; color: #92400e; margin-bottom: 4px; display: flex; align-items: center; gap: 6px;">
                    <i class="fa-solid fa-circle-info"></i> Referencia de fecha programada (<span id="rot_alerta_tolerancia">&plusmn;20 hrs</span> ASTM C39)
                </div>
                <div style="font-size: 12px; color: #78350f; margin-bottom: 6px; line-height: 1.35;">
                    La fecha/hora elegida difiere de la programada (&plusmn;<span id="rot_tol_hrs_txt">20</span> hrs). Puede ensayar en cualquier momento; si desea dejar una observación opcional, escríbala aquí:
                </div>
                <textarea id="rot_justificacion" name="justificacion" rows="2" class="form-control" style="width: 100%; box-sizing: border-box; resize: vertical; padding: 6px 8px; font-size: 12.5px; border: 1px solid #fcd34d; border-radius: 6px;" placeholder="Observación opcional (no obligatoria)..."></textarea>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button" class="btn-accion btn-secondary-lab" onclick="cerrarModalRegistrarRotura()">Cancelar</button>
                <button type="submit" class="btn-accion btn-primary-lab">
                    <i class="fa-solid fa-check"></i> Registrar Ensayo
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Override de Plan de Rotura (Roles 1, 2 y 3) -->
<div id="modalOverridePlan" class="modal-lab">
    <div class="modal-lab-content" style="max-width: 520px;">
        <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #e2e8f0; padding-bottom: 12px; margin-bottom: 16px;">
            <h3 style="margin: 0; font-size: 16px; font-weight: 800; color: var(--cycsa-azul);">
                <i class="fa-solid fa-pen-to-square"></i> Ajustar Programación: <span id="over_codigo" style="font-family: monospace; color:#0369a1;"></span>
            </h3>
            <button type="button" onclick="cerrarModalOverride()" style="border: none; background: none; font-size: 24px; cursor: pointer; color: #64748b;">&times;</button>
        </div>

        <form method="POST" action="/Cycsa/publico/laboratorio/modificar-plan-rotura">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="id_hoja" value="<?= (int)$id_hoja ?>">
            <input type="hidden" id="over_muestra_id" name="muestra_id" value="">
            <input type="hidden" id="over_plan_id" name="plan_id" value="">

            <div style="margin-bottom: 12px;">
                <label style="font-size: 12px; font-weight: 700; color: #475569; display: block; margin-bottom: 4px;">Nueva Edad (Días): *</label>
                <input type="number" min="1" max="365" id="over_edad" name="edad_dias" class="form-control" style="width: 100%; height: 38px; border: 1px solid #cbd5e1; border-radius: 6px; padding: 4px 8px; font-weight: 700;" required>
            </div>

            <div style="margin-bottom: 12px;">
                <label style="font-size: 12px; font-weight: 700; color: #475569; display: block; margin-bottom: 4px;">Fecha Programada de Ensayo:</label>
                <input type="date" id="over_fecha" name="fecha_programada" class="form-control" style="width: 100%; height: 38px; border: 1px solid #cbd5e1; border-radius: 6px; padding: 4px 8px;">
            </div>

            <div style="margin-bottom: 16px;">
                <label style="font-size: 12px; font-weight: 700; color: #475569; display: block; margin-bottom: 4px;">Motivo Técnico de Modificación: * (Mín. 10 caracteres)</label>
                <textarea name="motivo_modificacion" id="over_motivo" class="form-control" rows="3" style="width: 100%; border: 1px solid #cbd5e1; border-radius: 6px; padding: 8px; font-size: 12.5px;" placeholder="Explique la causa técnica o solicitud del cliente para la traza de auditoría..." required minlength="10"></textarea>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button" class="btn-accion btn-secondary-lab" onclick="cerrarModalOverride()">Cancelar</button>
                <button type="submit" class="btn-accion btn-primary-lab">
                    <i class="fa-solid fa-check"></i> Guardar Ajuste
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Captura de Rompimientos en Lote (Batch) -->
<div id="modalRoturaLoteBatch" class="modal-lab">
    <div class="modal-lab-content" style="max-width: 1180px;">
        <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #e2e8f0; padding-bottom: 12px; margin-bottom: 16px;">
            <h3 style="margin: 0; font-size: 17px; font-weight: 800; color: var(--cycsa-azul); display: flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-hammer"></i> Captura de Rompimientos del Lote (<?= count($probetasPendientesLote) ?> Probetas Juntas)
            </h3>
            <button type="button" onclick="cerrarModalRoturaLoteBatch()" style="border: none; background: none; font-size: 24px; cursor: pointer; color: #64748b;">&times;</button>
        </div>

        <div style="background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px; padding: 10px 14px; font-size: 12.5px; color: #1e40af; margin-bottom: 15px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
            <div>
                <i class="fa-solid fa-circle-info"></i> Puede ensayar en cualquier momento (no está restringido a la fecha programada). El Área (in²), Peso Volumétrico y Resistencia (psi / kgf/cm²) se calculan automáticamente conforme a RT-FM-61.
            </div>
            <button type="button" onclick="establecerFechaActualBatchLote()" class="btn-accion btn-secondary-lab" style="font-size: 11.5px; padding: 4px 10px; white-space: nowrap;">
                <i class="fa-regular fa-clock"></i> Usar fecha/hora actual en todas
            </button>
        </div>

        <form method="POST" action="/Cycsa/publico/laboratorio/registrar-roturas-lote">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="id_hoja" value="<?= (int)$id_hoja ?>">
            <input type="hidden" name="id_detalle_lote" value="<?= $hcIdDetVal ?>">
            <input type="hidden" name="lote_key" value="<?= htmlspecialchars($hcLoteKeyVal, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="fecha_lote" value="<?= htmlspecialchars($hcFechaLoteVal, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="especimenes_ids_lote" value="<?= htmlspecialchars($hcEspIdsCsv, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="id_tecnico_hoja" value="<?= $hcTecIdLote ?>">
            <div style="background: <?= !empty($hcUsadaEsteLote) ? '#f0fdf4' : ($hcDispLote > 0 ? '#f0fdf4' : '#fffbeb') ?>; border: 1px solid <?= $hcDispLote > 0 || !empty($hcUsadaEsteLote) ? '#bbf7d0' : '#fde68a' ?>; border-radius: 7px; padding: 8px 12px; margin-bottom: 12px; font-size: 12px; color: #1e293b; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
                <div>
                    <i class="fa-solid fa-clipboard-list" style="color: <?= $hcDispLote > 0 || !empty($hcUsadaEsteLote) ? '#15803d' : '#d97706' ?>;"></i>
                    <?php if (!empty($hcUsadaEsteLote)): ?>
                        <strong>Hoja de Campo del lote ya descontada:</strong> <?= htmlspecialchars((string)$hcUsadaEsteLote['codigo_formato'], ENT_QUOTES, 'UTF-8') ?> #<?= (int)$hcUsadaEsteLote['numero'] ?> (no se descontará otra).
                    <?php elseif (!empty($hcProxLote)): ?>
                        <strong>Hoja de Campo (<?= htmlspecialchars($hcTecNomLote, ENT_QUOTES, 'UTF-8') ?>):</strong> tienes <strong><?= $hcDispLote ?> disponible(s)</strong>. Al terminar este lote se descontará automáticamente <strong><?= htmlspecialchars((string)$hcProxLote['codigo_formato'], ENT_QUOTES, 'UTF-8') ?> #<?= (int)$hcProxLote['numero'] ?></strong>.
                    <?php else: ?>
                        <strong>Aviso:</strong> sin hojas de campo asignadas disponibles para descontar al finalizar el lote.
                    <?php endif; ?>
                </div>
            </div>

            <div style="overflow-x: auto; margin-bottom: 16px;">
                <table class="tabla-lab" style="font-size: 11.5px;">
                    <thead>
                        <tr>
                            <th>Probeta</th>
                            <th>D1 (cm)</th>
                            <th>D2 (cm)</th>
                            <th>L1 (cm)</th>
                            <th>L2 (cm)</th>
                            <th>Masa (kg)</th>
                            <th>Fecha Ensayo</th>
                            <th style="width: 105px;">Carga (lb) *</th>
                            <th style="width: 82px;">Área (in²)</th>
                            <th>PV (kg/m³)</th>
                            <th>Edad</th>
                            <th>R (psi)</th>
                            <th>R (kgf/cm²)</th>
                            <th>Tipo Falla</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($probetasPendientesLote as $bIdx => $pEsp): ?>
                        <tr>
                            <td style="font-family: monospace; font-weight: 800; color: #0369a1; white-space: nowrap;">
                                <?= htmlspecialchars($pEsp['codigo_lab'], ENT_QUOTES, 'UTF-8') ?>
                                <input type="hidden" name="roturas[<?= $bIdx ?>][especimen_id]" value="<?= (int)$pEsp['especimen_id'] ?>">
                                <input type="hidden" name="roturas[<?= $bIdx ?>][plan_edad_id]" value="<?= (int)$pEsp['plan_edad_id'] ?>">
                                <input type="hidden" name="roturas[<?= $bIdx ?>][edad_dias]" value="<?= (int)$pEsp['edad_dias'] ?>">
                                <input type="hidden" class="batch-fecha-moldeo" data-idx="<?= $bIdx ?>" value="<?= htmlspecialchars((string)($pEsp['fecha_moldeo'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                            </td>
                            <td><input type="number" step="0.01" min="0.1" name="roturas[<?= $bIdx ?>][diametro_1]" class="form-control batch-d1" data-idx="<?= $bIdx ?>" style="width: 68px; height: 32px; padding: 2px 5px; border: 1px solid #cbd5e1; border-radius: 5px;" value="<?= $pEsp['diametro_1'] !== '' ? $pEsp['diametro_1'] : '' ?>" placeholder="cm" oninput="calcularBatchRow(<?= $bIdx ?>)"></td>
                            <td><input type="number" step="0.01" min="0.1" name="roturas[<?= $bIdx ?>][diametro_2]" class="form-control batch-d2" data-idx="<?= $bIdx ?>" style="width: 68px; height: 32px; padding: 2px 5px; border: 1px solid #cbd5e1; border-radius: 5px;" value="<?= $pEsp['diametro_2'] !== '' ? $pEsp['diametro_2'] : '' ?>" placeholder="cm" oninput="calcularBatchRow(<?= $bIdx ?>)"></td>
                            <td><input type="number" step="0.01" min="0.1" name="roturas[<?= $bIdx ?>][largo_1]" class="form-control batch-l1" data-idx="<?= $bIdx ?>" style="width: 68px; height: 32px; padding: 2px 5px; border: 1px solid #cbd5e1; border-radius: 5px;" value="<?= $pEsp['largo_1'] !== '' ? $pEsp['largo_1'] : '' ?>" placeholder="cm" oninput="calcularBatchRow(<?= $bIdx ?>)"></td>
                            <td><input type="number" step="0.01" min="0.1" name="roturas[<?= $bIdx ?>][largo_2]" class="form-control batch-l2" data-idx="<?= $bIdx ?>" style="width: 68px; height: 32px; padding: 2px 5px; border: 1px solid #cbd5e1; border-radius: 5px;" value="<?= $pEsp['largo_2'] !== '' ? $pEsp['largo_2'] : '' ?>" placeholder="cm" oninput="calcularBatchRow(<?= $bIdx ?>)"></td>
                            <td><input type="number" step="0.001" min="0.01" name="roturas[<?= $bIdx ?>][masa_kg]" class="form-control batch-masa" data-idx="<?= $bIdx ?>" style="width: 72px; height: 32px; padding: 2px 5px; border: 1px solid #cbd5e1; border-radius: 5px;" value="<?= $pEsp['masa_kg'] !== '' ? $pEsp['masa_kg'] : '' ?>" placeholder="kg" oninput="calcularBatchRow(<?= $bIdx ?>)"></td>
                            <td><input type="datetime-local" name="roturas[<?= $bIdx ?>][fecha_real]" class="form-control batch-fecha" data-idx="<?= $bIdx ?>" style="width: 155px; height: 32px; padding: 2px 5px; font-size: 11px; border: 1px solid #cbd5e1; border-radius: 5px;" value="<?= htmlspecialchars((string)($pEsp['fecha_real_precargada'] ?? date('Y-m-d\TH:i')), ENT_QUOTES, 'UTF-8') ?>" onchange="calcularBatchRow(<?= $bIdx ?>)"></td>
                            <td>
                                <input type="number" step="0.1" min="1" name="roturas[<?= $bIdx ?>][carga]" class="form-control batch-carga" data-idx="<?= $bIdx ?>" style="width: 96px; height: 32px; font-weight: 800; font-family: monospace; padding: 3px 6px; border: 1.5px solid #0369a1; border-radius: 5px;" value="<?= $pEsp['carga_precargada'] !== '' ? htmlspecialchars((string)$pEsp['carga_precargada'], ENT_QUOTES, 'UTF-8') : '' ?>" placeholder="lb" oninput="calcularBatchRow(<?= $bIdx ?>)">
                            </td>
                            <td>
                                <input type="number" step="0.001" min="0.01" name="roturas[<?= $bIdx ?>][area]" class="form-control batch-area" data-idx="<?= $bIdx ?>" style="width: 78px; height: 32px; padding: 3px 5px; border: 1px solid #cbd5e1; border-radius: 5px; background: #f1f5f9; font-family: monospace;" value="<?= !empty($pEsp['area']) ? number_format((float)$pEsp['area'], 3, '.', '') : '' ?>" placeholder="D1/D2" readonly>
                            </td>
                            <td><span id="batch_pv_<?= $bIdx ?>" style="font-family: monospace; font-weight: 700; color: #7c3aed;">--</span></td>
                            <td><span id="batch_edad_<?= $bIdx ?>" style="font-family: monospace; font-weight: 700; color: #334155;"><?= (int)$pEsp['edad_dias'] ?>d</span></td>
                            <td><span id="batch_psi_<?= $bIdx ?>" style="font-family: monospace; font-weight: 700; color: #0369a1;">--</span></td>
                            <td><span id="batch_kgcm2_<?= $bIdx ?>" style="font-family: monospace; font-weight: 700; color: #047857;">--</span></td>
                            <td>
                                <?php $tfPrec = (string)($pEsp['tipo_falla_precargada'] ?? 'Tipo 1 (Cono bien formado)'); ?>
                                <select name="roturas[<?= $bIdx ?>][tipo_falla]" class="form-control" style="width: 115px; height: 32px; font-size: 11px; border-radius: 5px;">
                                    <option value="Tipo 1 (Cono bien formado)" <?= $tfPrec === 'Tipo 1 (Cono bien formado)' ? 'selected' : '' ?>>Tipo 1 (Cono)</option>
                                    <option value="Tipo 2 (Cono y división)" <?= $tfPrec === 'Tipo 2 (Cono y división)' ? 'selected' : '' ?>>Tipo 2 (Cono/div)</option>
                                    <option value="Tipo 3 (División columnar)" <?= $tfPrec === 'Tipo 3 (División columnar)' ? 'selected' : '' ?>>Tipo 3 (Columnar)</option>
                                    <option value="Tipo 4 (Fractura diagonal)" <?= $tfPrec === 'Tipo 4 (Fractura diagonal)' ? 'selected' : '' ?>>Tipo 4 (Diagonal)</option>
                                    <option value="Tipo 5 (Fractura en esquinas)" <?= $tfPrec === 'Tipo 5 (Fractura en esquinas)' ? 'selected' : '' ?>>Tipo 5 (Esquinas)</option>
                                    <option value="Tipo 6 (Extremo en punta)" <?= $tfPrec === 'Tipo 6 (Extremo en punta)' ? 'selected' : '' ?>>Tipo 6 (Punta)</option>
                                </select>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button" class="btn-accion btn-secondary-lab" onclick="cerrarModalRoturaLoteBatch()">Cancelar</button>
                <button type="submit" class="btn-accion btn-primary-lab" style="font-size: 13.5px; padding: 8px 20px;">
                    <i class="fa-solid fa-check-double"></i> Guardar Ensayos del Lote
                </button>
            </div>
        </form>
    </div>
</div>

<script>
const MAPA_MATRIZ_LOTE = <?= json_encode($mapaMatrizJs, JSON_UNESCAPED_UNICODE) ?>;
const LAB_DIVISOR_KGCM2 = <?= json_encode($divisorKgCm2Lab) ?>;
const LAB_REDONDEAR_PSI_10 = <?= $redondearPsi10Lab ? 'true' : 'false' ?>;
const LAB_REDONDEAR_PV_10 = <?= $redondearPv10Lab ? 'true' : 'false' ?>;

function calcularAreaDesdeDiametros(d1, d2) {
    if (d1 > 0 && d2 > 0) {
        const dProm = (d1 + d2) / 2.0;
        return (Math.PI * Math.pow(dProm / 2.0, 2)) / 6.4516;
    }
    return 0;
}

function calcularEdadDiasJs(fechaMoldeo, fechaEnsayo) {
    if (!fechaMoldeo || !fechaEnsayo) return null;
    const d1 = new Date(String(fechaMoldeo).slice(0, 10) + 'T00:00:00');
    const d2 = new Date(String(fechaEnsayo).slice(0, 10) + 'T00:00:00');
    if (isNaN(d1.getTime()) || isNaN(d2.getTime())) return null;
    const diff = Math.round((d2.getTime() - d1.getTime()) / 86400000);
    return diff >= 0 ? diff : null;
}

function abrirModalRoturaLoteBatch() {
    document.querySelectorAll('.batch-carga').forEach(input => {
        const idx = input.getAttribute('data-idx');
        if (idx !== null) calcularBatchRow(idx);
    });
    document.getElementById('modalRoturaLoteBatch').style.display = 'block';
}

function cerrarModalRoturaLoteBatch() {
    document.getElementById('modalRoturaLoteBatch').style.display = 'none';
}

function calcularBatchRow(idx) {
    const d1 = parseFloat(document.querySelector(`.batch-d1[data-idx="${idx}"]`)?.value || 0);
    const d2 = parseFloat(document.querySelector(`.batch-d2[data-idx="${idx}"]`)?.value || 0);
    const l1 = parseFloat(document.querySelector(`.batch-l1[data-idx="${idx}"]`)?.value || 0);
    const l2 = parseFloat(document.querySelector(`.batch-l2[data-idx="${idx}"]`)?.value || 0);
    const masa = parseFloat(document.querySelector(`.batch-masa[data-idx="${idx}"]`)?.value || 0);
    const fechaEns = document.querySelector(`.batch-fecha[data-idx="${idx}"]`)?.value || '';
    const fechaMol = document.querySelector(`.batch-fecha-moldeo[data-idx="${idx}"]`)?.value || '';
    const inputCarga = document.querySelector(`.batch-carga[data-idx="${idx}"]`);
    const inputArea = document.querySelector(`.batch-area[data-idx="${idx}"]`);
    if (!inputCarga || !inputArea) return;

    const areaCalc = calcularAreaDesdeDiametros(d1, d2);
    if (areaCalc > 0) {
        inputArea.value = areaCalc.toFixed(3);
        inputArea.readOnly = true;
    } else if (d1 > 0 || d2 > 0) {
        inputArea.value = '';
        inputArea.readOnly = true;
    }

    const c = parseFloat(inputCarga.value || 0);
    const a = parseFloat(inputArea.value || 0);
    const pvSpan = document.getElementById(`batch_pv_${idx}`);
    const edadSpan = document.getElementById(`batch_edad_${idx}`);
    const psiSpan = document.getElementById(`batch_psi_${idx}`);
    const kgcm2Span = document.getElementById(`batch_kgcm2_${idx}`);

    const lProm = (l1 > 0 && l2 > 0) ? ((l1 + l2) / 2.0) : (l1 > 0 ? l1 : l2);
    if (masa > 0 && a > 0 && lProm > 0) {
        const volM3 = (a * 6.4516 * lProm) / 1000000.0;
        const pvRaw = masa / volM3;
        const pv = LAB_REDONDEAR_PV_10 ? (Math.round(pvRaw / 10.0) * 10.0) : Math.round(pvRaw);
        if (pvSpan) pvSpan.innerText = pv.toFixed(0);
    } else if (pvSpan) {
        pvSpan.innerText = '--';
    }

    const edadCalc = calcularEdadDiasJs(fechaMol, fechaEns);
    if (edadSpan && edadCalc !== null) {
        edadSpan.innerText = edadCalc + 'd';
    }

    if (c > 0 && a > 0) {
        const psiBruto = c / a;
        const psi = LAB_REDONDEAR_PSI_10 ? (Math.round(psiBruto / 10.0) * 10.0) : parseFloat(psiBruto.toFixed(2));
        const kgcm2 = Math.round(psi / LAB_DIVISOR_KGCM2);
        if (psiSpan) psiSpan.innerText = psi.toFixed(0) + ' psi';
        if (kgcm2Span) kgcm2Span.innerText = kgcm2.toFixed(0);
    } else {
        if (psiSpan) psiSpan.innerText = '--';
        if (kgcm2Span) kgcm2Span.innerText = '--';
    }
}

async function romperAutomaticoDesdeMatriz(muestraId, espId, codigoLab, planEdadId, edadDias, fechaProg, tolHoras, fechaMoldeo, btnEl) {
    const dm = MAPA_MATRIZ_LOTE[muestraId] || {};
    const d1 = parseFloat(dm.diametro_1 || 0);
    const d2 = parseFloat(dm.diametro_2 || 0);
    const carga = parseFloat(dm.carga || 0);
    let area = (d1 > 0 && d2 > 0) ? calcularAreaDesdeDiametros(d1, d2) : parseFloat(dm.area || 0);

    if (!(carga > 0 && area > 0)) {
        abrirModalRegistrarRoturaLote(muestraId, espId, codigoLab, planEdadId, edadDias, fechaProg, tolHoras, fechaMoldeo);
        return;
    }

    let fechaReal = '';
    const fHoraMat = String(dm.fecha_ensayo_hora || '').trim();
    const fDiaMat = String(dm.fecha_ensayo || fechaProg || '').trim().slice(0, 10);
    if (fHoraMat && fHoraMat.includes('T')) {
        fechaReal = fHoraMat.slice(0, 16);
    } else if (fHoraMat && /^\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}/.test(fHoraMat)) {
        fechaReal = fHoraMat.slice(0, 16).replace(' ', 'T');
    } else if (fDiaMat && /^\d{4}-\d{2}-\d{2}$/.test(fDiaMat)) {
        fechaReal = fDiaMat + 'T08:00';
    } else {
        const now = new Date();
        fechaReal = now.toISOString().slice(0, 16);
    }

    const htmlOrig = btnEl ? btnEl.innerHTML : '';
    if (btnEl) {
        btnEl.disabled = true;
        btnEl.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Rompiendo...';
    }

    try {
        const fd = new FormData();
        fd.append('csrf_token', <?= json_encode((string)($_SESSION['csrf_token'] ?? '')) ?>);
        fd.append('formato_respuesta', 'json');
        fd.append('id_hoja', '<?= (int)$id_hoja ?>');
        fd.append('id_detalle_lote', '<?= $hcIdDetVal ?>');
        fd.append('lote_key', <?= json_encode($hcLoteKeyVal) ?>);
        fd.append('fecha_lote', <?= json_encode($hcFechaLoteVal) ?>);
        fd.append('especimenes_ids_lote', <?= json_encode($hcEspIdsCsv) ?>);
        fd.append('id_tecnico_hoja', '<?= $hcTecIdLote ?>');
        fd.append('muestra_id', String(muestraId));
        fd.append('especimen_id', String(espId));
        fd.append('plan_edad_id', String(planEdadId));
        fd.append('edad_dias', String(edadDias || 28));
        fd.append('fecha_real', fechaReal);
        fd.append('carga', String(carga));
        fd.append('area', area.toFixed(4));
        fd.append('tipo_falla', dm.tipo_falla || 'Tipo 1 (Cono bien formado)');
        if (d1 > 0) fd.append('datos_crudos[diametro_1]', String(d1));
        if (d2 > 0) fd.append('datos_crudos[diametro_2]', String(d2));
        if (dm.largo_1 > 0) fd.append('datos_crudos[largo_1]', String(dm.largo_1));
        if (dm.largo_2 > 0) fd.append('datos_crudos[largo_2]', String(dm.largo_2));
        if (dm.masa_kg > 0) fd.append('datos_crudos[masa_kg]', String(dm.masa_kg));

        const resp = await fetch('/Cycsa/publico/laboratorio/registrar-rotura', {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: fd
        });
        const data = await resp.json();
        if (data && data.status === 'success') {
            window.location.reload();
            return;
        }
        if (btnEl) {
            btnEl.disabled = false;
            btnEl.innerHTML = htmlOrig;
        }
        // Si hay algún dato que revisar, abrir modal ya precargado (sin bloqueo por tolerancia)
        abrirModalRegistrarRoturaLote(muestraId, espId, codigoLab, planEdadId, edadDias, fechaProg, tolHoras, fechaMoldeo);
        if (data && data.message) {
            alert(data.message);
        }
    } catch (err) {
        if (btnEl) {
            btnEl.disabled = false;
            btnEl.innerHTML = htmlOrig;
        }
        abrirModalRegistrarRoturaLote(muestraId, espId, codigoLab, planEdadId, edadDias, fechaProg, tolHoras, fechaMoldeo);
    }
}

function abrirModalRegistrarRoturaLote(muestraId, espId, codigoLab, planEdadId, edadDias, fechaProg, tolHoras, fechaMoldeo) {
    document.getElementById('rot_muestra_id').value = muestraId;
    document.getElementById('rot_especimen_id').value = espId;
    document.getElementById('rot_esp_codigo').innerText = codigoLab;
    document.getElementById('rot_plan_edad_id').value = planEdadId;
    document.getElementById('rot_edad_dias').value = edadDias;
    document.getElementById('rot_fecha_prog').value = fechaProg;
    document.getElementById('rot_tol_horas').value = tolHoras;

    const dm = MAPA_MATRIZ_LOTE[muestraId] || {};
    document.getElementById('rot_fecha_moldeo').value = fechaMoldeo || dm.fecha_moldeo || '';
    document.getElementById('rot_carga').value = (dm.carga && dm.carga > 0) ? dm.carga : '';

    const fechaRealInput = document.getElementById('rot_fecha_real');
    if (fechaRealInput) {
        const fHoraMat = String(dm.fecha_ensayo_hora || '').trim();
        const fDiaMat = String(dm.fecha_ensayo || fechaProg || '').trim().slice(0, 10);
        if (fHoraMat && fHoraMat.includes('T')) {
            fechaRealInput.value = fHoraMat.slice(0, 16);
        } else if (fHoraMat && /^\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}/.test(fHoraMat)) {
            fechaRealInput.value = fHoraMat.slice(0, 16).replace(' ', 'T');
        } else if (fDiaMat && /^\d{4}-\d{2}-\d{2}$/.test(fDiaMat)) {
            fechaRealInput.value = fDiaMat + 'T08:00';
        }
    }
    const selFalla = document.querySelector('#modalRegistrarRotura select[name="tipo_falla"]');
    if (selFalla && dm.tipo_falla) {
        selFalla.value = dm.tipo_falla;
    }

    document.getElementById('hc_d1').value = (dm.diametro_1 && dm.diametro_1 > 0) ? dm.diametro_1 : '';
    document.getElementById('hc_d2').value = (dm.diametro_2 && dm.diametro_2 > 0) ? dm.diametro_2 : '';
    document.getElementById('hc_l1').value = (dm.largo_1 && dm.largo_1 > 0) ? dm.largo_1 : '';
    document.getElementById('hc_l2').value = (dm.largo_2 && dm.largo_2 > 0) ? dm.largo_2 : '';
    document.getElementById('hc_masa').value = (dm.masa_kg && dm.masa_kg > 0) ? dm.masa_kg : '';

    const areaInput = document.getElementById('rot_area');
    if (dm.diametro_1 > 0 && dm.diametro_2 > 0) {
        areaInput.value = calcularAreaDesdeDiametros(parseFloat(dm.diametro_1), parseFloat(dm.diametro_2)).toFixed(3);
        areaInput.readOnly = true;
    } else if (dm.area && parseFloat(dm.area) > 0 && dm.carga && parseFloat(dm.carga) > 0) {
        areaInput.value = parseFloat(dm.area).toFixed(3);
        areaInput.readOnly = true;
    } else {
        areaInput.value = '';
        areaInput.readOnly = true;
    }

    const justElem = document.getElementById('rot_justificacion');
    if (justElem) justElem.value = '';
    const tolNorm = obtenerToleranciaAstmC39Js(edadDias, tolHoras);
    document.getElementById('rot_tol_horas').value = tolNorm;
    const tolTxt = document.getElementById('rot_tol_hrs_txt');
    if (tolTxt) tolTxt.innerText = tolNorm;
    const alertaTol = document.getElementById('rot_alerta_tolerancia');
    if (alertaTol) alertaTol.innerText = '±' + tolNorm + ' hrs';

    calcularEsfuerzoLote();
    verificarToleranciaTiempoLote();
    document.getElementById('modalRegistrarRotura').style.display = 'block';
}

function obtenerToleranciaAstmC39Js(edadDias, tolRaw) {
    const edad = parseInt(edadDias || 28, 10);
    const tabla = {1: 0.5, 3: 2, 7: 6, 14: 12, 28: 20, 56: 36, 90: 48};
    const tol = parseFloat(tolRaw || 0);
    if (!tol || tol <= 0 || (Math.abs(tol - 24) < 0.01 && tabla[edad] !== undefined)) {
        return tabla[edad] !== undefined ? tabla[edad] : Math.max(2, Math.round(edad * 0.75 * 100) / 100);
    }
    return tol;
}

function cerrarModalRegistrarRotura() {
    document.getElementById('modalRegistrarRotura').style.display = 'none';
}

function recalcularAreaLote() {
    const d1 = parseFloat(document.getElementById('hc_d1')?.value || 0);
    const d2 = parseFloat(document.getElementById('hc_d2')?.value || 0);
    const areaInput = document.getElementById('rot_area');
    const areaIn2 = calcularAreaDesdeDiametros(d1, d2);
    if (areaIn2 > 0) {
        areaInput.value = areaIn2.toFixed(3);
        areaInput.readOnly = true;
    } else if (areaInput) {
        areaInput.value = '';
        areaInput.readOnly = true;
    }
    calcularEsfuerzoLote();
}

function obtenerFechaHoraLocalInputLab() {
    const now = new Date();
    const pad = (n) => String(n).padStart(2, '0');
    return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}T${pad(now.getHours())}:${pad(now.getMinutes())}`;
}

function establecerFechaActualRoturaLote() {
    const inp = document.getElementById('rot_fecha_real');
    if (!inp) return;
    inp.value = obtenerFechaHoraLocalInputLab();
    verificarToleranciaTiempoLote();
    calcularEsfuerzoLote();
}

function establecerFechaActualBatchLote() {
    const ahora = obtenerFechaHoraLocalInputLab();
    document.querySelectorAll('.batch-fecha').forEach(inp => {
        inp.value = ahora;
        const idx = inp.getAttribute('data-idx');
        if (idx !== null) calcularBatchRow(idx);
    });
}

function verificarToleranciaTiempoLote() {
    const fechaRealStr = document.getElementById('rot_fecha_real')?.value;
    const fechaProgStr = document.getElementById('rot_fecha_prog')?.value;
    const tolHoras = parseFloat(document.getElementById('rot_tol_horas')?.value || 20);

    const box = document.getElementById('box_justificacion_tolerancia_lote');
    const justArea = document.getElementById('rot_justificacion');
    if (!box || !justArea) return;

    justArea.required = false;
    if (!fechaRealStr || !fechaProgStr) {
        box.style.display = 'none';
        return;
    }

    const tReal = new Date(fechaRealStr).getTime();
    const tProg = new Date(fechaProgStr + 'T08:00:00').getTime();
    const difHoras = Math.abs(tReal - tProg) / (1000 * 3600);

    box.style.display = (difHoras > tolHoras) ? 'block' : 'none';
}

function calcularEsfuerzoLote() {
    const carga = parseFloat(document.getElementById('rot_carga')?.value || 0);
    const area = parseFloat(document.getElementById('rot_area')?.value || 0);
    const l1 = parseFloat(document.getElementById('hc_l1')?.value || 0);
    const l2 = parseFloat(document.getElementById('hc_l2')?.value || 0);
    const masa = parseFloat(document.getElementById('hc_masa')?.value || 0);
    const fechaMol = document.getElementById('rot_fecha_moldeo')?.value || '';
    const fechaReal = document.getElementById('rot_fecha_real')?.value || '';

    const elArea = document.getElementById('calc_area_in2');
    const elVol = document.getElementById('calc_vol_m3');
    const elPv = document.getElementById('calc_pv');
    const elEdad = document.getElementById('calc_edad_dias');
    const elPsi = document.getElementById('calc_psi');
    const elKg = document.getElementById('calc_kgcm2');

    if (elArea) elArea.innerText = area > 0 ? area.toFixed(3) : '--';

    const lProm = (l1 > 0 && l2 > 0) ? ((l1 + l2) / 2.0) : (l1 > 0 ? l1 : l2);
    if (area > 0 && lProm > 0) {
        const volM3 = (area * 6.4516 * lProm) / 1000000.0;
        if (elVol) elVol.innerText = volM3.toFixed(6);
        if (masa > 0) {
            const pvRaw = masa / volM3;
            const pv = LAB_REDONDEAR_PV_10 ? (Math.round(pvRaw / 10.0) * 10.0) : Math.round(pvRaw);
            if (elPv) elPv.innerText = pv.toFixed(0);
        } else if (elPv) {
            elPv.innerText = '--';
        }
    } else {
        if (elVol) elVol.innerText = '--';
        if (elPv) elPv.innerText = '--';
    }

    const edadCalc = calcularEdadDiasJs(fechaMol, fechaReal);
    if (elEdad) elEdad.innerText = edadCalc !== null ? (edadCalc + ' días') : '--';

    if (carga > 0 && area > 0) {
        const psiBruto = carga / area;
        const psi = LAB_REDONDEAR_PSI_10 ? (Math.round(psiBruto / 10.0) * 10.0) : parseFloat(psiBruto.toFixed(2));
        const kgcm2 = Math.round(psi / LAB_DIVISOR_KGCM2);
        if (elPsi) elPsi.innerText = psi.toFixed(0) + ' psi';
        if (elKg) elKg.innerText = kgcm2.toFixed(0) + ' kgf/cm²';
    } else {
        if (elPsi) elPsi.innerText = '--';
        if (elKg) elKg.innerText = '--';
    }
}

function abrirModalOverride(muestraId, planId, codigoLab, edadActual, fechaActual) {
    document.getElementById('over_muestra_id').value = muestraId;
    document.getElementById('over_plan_id').value = planId;
    document.getElementById('over_codigo').innerText = codigoLab;
    document.getElementById('over_edad').value = edadActual > 0 ? edadActual : '';
    document.getElementById('over_fecha').value = fechaActual || '';
    document.getElementById('over_motivo').value = '';
    document.getElementById('modalOverridePlan').style.display = 'block';
}

function cerrarModalOverride() {
    document.getElementById('modalOverridePlan').style.display = 'none';
}

function abrirModalDevolverInforme(informeId, numero) {
    const idElem = document.getElementById('dev_informe_id');
    const numElem = document.getElementById('dev_informe_numero');
    if (idElem) idElem.value = informeId;
    if (numElem) numElem.innerText = numero;
    const modal = document.getElementById('modalDevolverInforme');
    if (modal) modal.style.display = 'block';
}

function cerrarModalDevolverInforme() {
    const modal = document.getElementById('modalDevolverInforme');
    if (modal) modal.style.display = 'none';
}

function abrirModalReemitirInforme(informeId, numero) {
    const idElem = document.getElementById('reem_informe_id');
    const numElem = document.getElementById('reem_informe_numero');
    if (idElem) idElem.value = informeId;
    if (numElem) numElem.innerText = numero;
    const modal = document.getElementById('modalReemitirInforme');
    if (modal) modal.style.display = 'block';
}

function cerrarModalReemitirInforme() {
    const modal = document.getElementById('modalReemitirInforme');
    if (modal) modal.style.display = 'none';
}

function abrirModalAnularMuestra(muestraId, codigo) {
    const idElem = document.getElementById('anul_muestra_id');
    const codElem = document.getElementById('anul_muestra_codigo');
    if (idElem) idElem.value = muestraId;
    if (codElem) codElem.innerText = codigo;
    const modal = document.getElementById('modalAnularMuestra');
    if (modal) modal.style.display = 'block';
}

function cerrarModalAnularMuestra() {
    const modal = document.getElementById('modalAnularMuestra');
    if (modal) modal.style.display = 'none';
}

// =========================================================================
// Selección personalizada de muestras con resultados para emisión de informe
// Regla oficial CYCSA:
// - Muestra única: CYCSA-INF-[PREF]-[NUM]-[AÑO]
// - Consecutivas:  CYCSA-INF-[PREF]-[DESDE]-[HASTA]-[AÑO]
// - No consecutivas (salteadas): CYCSA-INF-[PREF]-[N1], [N2], [N3]-[AÑO]
// =========================================================================
function generarCodigoInformeSeleccionJs(codigos) {
    const anioRef = String((new Date()).getFullYear()).slice(-2);
    const grupos = {};
    (codigos || []).forEach(cod => {
        const raw = String(cod || '').trim();
        if (!raw) return;
        const m = raw.match(/([A-Za-z]{2,3})[-_](\d+)(?:[-_](\d{2,4}))?/);
        if (m) {
            const pref = m[1].toUpperCase();
            const num = parseInt(m[2], 10);
            const anio = m[3] ? m[3].slice(-2) : anioRef;
            if (!grupos[pref]) grupos[pref] = {};
            if (!grupos[pref][anio]) grupos[pref][anio] = [];
            grupos[pref][anio].push(num);
        }
    });

    const bloques = [];
    let totalGrupos = 0;
    let todosConsecutivos = true;
    let totalUnicos = 0;

    Object.keys(grupos).forEach(pref => {
        Object.keys(grupos[pref]).forEach(anio => {
            const nums = Array.from(new Set(grupos[pref][anio])).sort((a, b) => a - b);
            if (nums.length === 0) return;
            totalGrupos++;
            totalUnicos += nums.length;
            if (nums.length === 1) {
                bloques.push(`CYCSA-INF-${pref}-${String(nums[0]).padStart(4, '0')}-${anio}`);
                return;
            }
            let esConsecutivo = true;
            for (let i = 0; i < nums.length - 1; i++) {
                if (nums[i + 1] !== nums[i] + 1) {
                    esConsecutivo = false;
                    break;
                }
            }
            if (esConsecutivo) {
                const desde = String(nums[0]).padStart(4, '0');
                const hasta = String(nums[nums.length - 1]).padStart(4, '0');
                bloques.push(`CYCSA-INF-${pref}-${desde}-${hasta}-${anio}`);
            } else {
                todosConsecutivos = false;
                const lista = nums.map(n => String(n).padStart(4, '0')).join(', ');
                bloques.push(`CYCSA-INF-${pref}-${lista}-${anio}`);
            }
        });
    });

    let modo = 'unica';
    if (totalUnicos > 1) {
        modo = (totalGrupos === 1 && todosConsecutivos) ? 'consecutivo' : 'no_consecutivo';
    }

    return {
        codigo: bloques.join(' / '),
        modo: modo
    };
}

function obtenerMuestrasSeleccionadasInforme() {
    const checks = Array.from(document.querySelectorAll('.chk-muestra-informe:checked'));
    return checks.map(chk => ({
        id: parseInt(chk.value, 10),
        codigo: chk.getAttribute('data-codigo') || ''
    })).filter(it => it.id > 0);
}

function actualizarBarraSeleccionInforme() {
    const todosChecks = Array.from(document.querySelectorAll('.chk-muestra-informe'));
    const seleccionados = obtenerMuestrasSeleccionadasInforme();
    const cant = seleccionados.length;

    const master = document.getElementById('chkSeleccionarTodasEnsayadas');
    if (master) {
        master.checked = (todosChecks.length > 0 && cant === todosChecks.length);
        master.indeterminate = (cant > 0 && cant < todosChecks.length);
    }

    const badgeCant = document.getElementById('sel_contador_badge');
    const badgeModo = document.getElementById('sel_modo_badge');
    const wrapPreview = document.getElementById('sel_preview_codigo_wrap');
    const elCodigo = document.getElementById('sel_preview_codigo');
    const elLista = document.getElementById('sel_preview_lista');
    const elAyuda = document.getElementById('sel_ayuda_vacia');
    const hiddenWrap = document.getElementById('sel_hidden_inputs');
    const btnEmitir = document.getElementById('btnEmitirInformeSeleccion');
    const btnPreview = document.getElementById('btnPreviewInformeSeleccion');
    const btnLimpiar = document.getElementById('btnLimpiarSeleccionInforme');
    const barra = document.getElementById('barraSeleccionInforme');

    if (badgeCant) {
        badgeCant.textContent = cant + ' seleccionada(s)';
        badgeCant.className = cant > 0 ? 'badge-lab badge-ensayado' : 'badge-lab badge-programado';
    }
    if (hiddenWrap) {
        hiddenWrap.innerHTML = '';
        seleccionados.forEach(it => {
            const inp = document.createElement('input');
            inp.type = 'hidden';
            inp.name = 'muestra_ids[]';
            inp.value = String(it.id);
            hiddenWrap.appendChild(inp);
        });
    }

    if (btnEmitir) btnEmitir.disabled = (cant === 0);
    if (btnPreview) btnPreview.disabled = (cant === 0);
    if (btnLimpiar) btnLimpiar.disabled = (cant === 0);

    if (cant === 0) {
        if (badgeModo) badgeModo.style.display = 'none';
        if (wrapPreview) wrapPreview.style.display = 'none';
        if (elAyuda) elAyuda.style.display = 'block';
        if (barra) barra.style.borderColor = '#cbd5e1';
        return;
    }

    const cods = seleccionados.map(s => s.codigo);
    const infoCod = generarCodigoInformeSeleccionJs(cods);

    if (elAyuda) elAyuda.style.display = 'none';
    if (wrapPreview) wrapPreview.style.display = 'block';
    if (elCodigo) elCodigo.textContent = infoCod.codigo;
    if (elLista) elLista.textContent = 'Muestras incluidas: ' + cods.join(', ');

    if (badgeModo) {
        badgeModo.style.display = 'inline-flex';
        if (infoCod.modo === 'no_consecutivo') {
            badgeModo.className = 'badge-lab badge-revision';
            badgeModo.innerHTML = '<i class="fa-solid fa-code-branch"></i> No consecutivo (salteadas)';
            if (barra) barra.style.borderColor = '#f59e0b';
        } else if (infoCod.modo === 'consecutivo') {
            badgeModo.className = 'badge-lab badge-ensayado';
            badgeModo.innerHTML = '<i class="fa-solid fa-arrows-left-right"></i> Consecutivo (rango)';
            if (barra) barra.style.borderColor = '#16a34a';
        } else {
            badgeModo.className = 'badge-lab badge-programado';
            badgeModo.innerHTML = '<i class="fa-solid fa-cube"></i> Muestra única';
            if (barra) barra.style.borderColor = '#103487';
        }
    }
}

function toggleSeleccionarTodasEnsayadas(marcar) {
    document.querySelectorAll('.chk-muestra-informe').forEach(chk => {
        chk.checked = !!marcar;
    });
    actualizarBarraSeleccionInforme();
}

function seleccionarTodasEnsayadas() {
    toggleSeleccionarTodasEnsayadas(true);
}

function limpiarSeleccionInforme() {
    toggleSeleccionarTodasEnsayadas(false);
}

function abrirPreviewSeleccionInforme() {
    const seleccionados = obtenerMuestrasSeleccionadasInforme();
    if (seleccionados.length === 0) return;
    const ids = seleccionados.map(s => s.id).join(',');
    const url = '/Cycsa/publico/laboratorio/ver-informe?id_hoja=<?= (int)$id_hoja ?>&muestra_ids=' + encodeURIComponent(ids);
    window.open(url, '_blank');
}
</script>

<!-- Modal Devolver Informe Parcial (Calidad / Roles 1 y 3) -->
<div id="modalDevolverInforme" class="modal-lab">
    <div class="modal-lab-content" style="max-width: 480px;">
        <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #e2e8f0; padding-bottom: 10px; margin-bottom: 15px;">
            <h3 style="margin: 0; font-size: 15px; font-weight: 800; color: #991b1b;">
                <i class="fa-solid fa-rotate-left"></i> Devolver Informe a Laboratorio
            </h3>
            <button onclick="cerrarModalDevolverInforme()" style="border: none; background: none; font-size: 20px; cursor: pointer; color: #64748b;">&times;</button>
        </div>

        <form method="POST" action="/Cycsa/publico/laboratorio/procesar-revision-informe">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="id_hoja" value="<?= (int)$id_hoja ?>">
            <input type="hidden" id="dev_informe_id" name="informe_id" value="">
            <input type="hidden" name="nuevo_estado" value="devuelto">

            <div style="background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; padding: 10px 14px; border-radius: 6px; font-size: 12.5px; margin-bottom: 12px;">
                <i class="fa-solid fa-circle-exclamation"></i> Devolución del informe <strong id="dev_informe_numero"></strong> para subsanación técnica en laboratorio.
            </div>

            <div style="margin-bottom: 15px;">
                <label style="font-size: 12px; font-weight: 700; color: #475569; display: block; margin-bottom: 4px;">Motivo de Devolución / Observación Técnica: *</label>
                <textarea name="motivo_devolucion" rows="3" class="form-control" style="width: 100%; box-sizing: border-box; border: 1px solid #cbd5e1; border-radius: 6px; padding: 8px; font-size: 12.5px;" placeholder="Especifique el motivo técnico del rechazo o corrección requerida..." required minlength="5"></textarea>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button" class="btn-accion btn-secondary-lab" onclick="cerrarModalDevolverInforme()">Cancelar</button>
                <button type="submit" class="btn-accion btn-warning-lab">
                    <i class="fa-solid fa-paper-plane"></i> Registrar Devolución
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Reemitir Informe (Calidad / Roles 1 y 3 / N+1 ISO 17025) -->
<div id="modalReemitirInforme" class="modal-lab">
    <div class="modal-lab-content" style="max-width: 500px;">
        <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #e2e8f0; padding-bottom: 10px; margin-bottom: 15px;">
            <h3 style="margin: 0; color: #1e293b; font-size: 16px; font-weight: 800;">
                <i class="fa-solid fa-arrows-rotate" style="color:#d97706;"></i> Reemitir Informe Oficial (ISO/IEC 17025)
            </h3>
            <button type="button" onclick="cerrarModalReemitirInforme()" style="border: none; background: none; font-size: 20px; cursor: pointer; color: #64748b;">&times;</button>
        </div>

        <form method="POST" action="/Cycsa/publico/laboratorio/reemitir-informe">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="id_hoja" value="<?= (int)$id_hoja ?>">
            <input type="hidden" id="reem_informe_id" name="informe_id" value="">

            <div style="background:#fffbeb; border:1px solid #fde68a; color:#92400e; padding:10px 14px; border-radius:6px; font-size:12.5px; margin-bottom:12px;">
                <i class="fa-solid fa-triangle-exclamation"></i> El informe actual <strong id="reem_informe_numero"></strong> quedará <strong>ANULADO</strong> y se generará una nueva versión que lo sustituye formalmente en el expediente.
            </div>

            <label style="display: block; font-size: 12px; font-weight: 700; color: #475569; margin-bottom: 5px;">
                Motivo obligatorio de la reemisión: *
            </label>
            <textarea name="motivo_reemision" rows="3" class="form-control" style="width: 100%; box-sizing: border-box; resize: vertical; padding: 8px 10px; font-size: 13px; border: 1px solid #cbd5e1; border-radius: 6px;" placeholder="Detalle la justificación técnica o administrativa..." required minlength="5"></textarea>

            <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 15px;">
                <button type="button" class="btn-accion btn-secondary-lab" onclick="cerrarModalReemitirInforme()">Cancelar</button>
                <button type="submit" class="btn-accion btn-warning-lab">
                    <i class="fa-solid fa-arrows-rotate"></i> Reemitir y Sustituir
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Anular Muestra Permanentemente (ISO/IEC 17025) -->
<div id="modalAnularMuestra" class="modal-lab">
    <div class="modal-lab-content" style="max-width: 500px;">
        <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #e2e8f0; padding-bottom: 10px; margin-bottom: 15px;">
            <h3 style="margin: 0; color: #991b1b; font-size: 16px; font-weight: 800;">
                <i class="fa-solid fa-ban"></i> Anular Muestra Permanentemente
            </h3>
            <button type="button" onclick="cerrarModalAnularMuestra()" style="border: none; background: none; font-size: 20px; cursor: pointer; color: #64748b;">&times;</button>
        </div>

        <form method="POST" action="/Cycsa/publico/laboratorio/anular-muestra">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="id_hoja" value="<?= (int)$id_hoja ?>">
            <input type="hidden" id="anul_muestra_id" name="muestra_id" value="">

            <div style="background:#fef2f2; border:1px solid #fca5a5; color:#991b1b; padding:10px 14px; border-radius:6px; font-size:12.5px; margin-bottom:12px;">
                <i class="fa-solid fa-shield-halved"></i> Al anular la muestra <strong id="anul_muestra_codigo"></strong>, quedará marcada como <strong>ANULADA</strong> y su código quedará <strong>bloqueado definitivamente</strong> (no podrá volver a reutilizarse ni ensayarse).
            </div>

            <label style="display: block; font-size: 12px; font-weight: 700; color: #475569; margin-bottom: 5px;">
                Motivo obligatorio de anulación: *
            </label>
            <textarea name="motivo_anulacion" rows="3" class="form-control" style="width: 100%; box-sizing: border-box; resize: vertical; padding: 8px 10px; font-size: 13px; border: 1px solid #cbd5e1; border-radius: 6px;" placeholder="Ej. Muestra dañada en transporte, error de identificación en recepción, cancelada por cliente..." required minlength="5"></textarea>

            <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 15px;">
                <button type="button" class="btn-accion btn-secondary-lab" onclick="cerrarModalAnularMuestra()">Cancelar</button>
                <button type="submit" class="btn-accion" style="background: #dc2626; color: white; border: 1px solid #b91c1c;">
                    <i class="fa-solid fa-ban"></i> Confirmar Anulación Irreversible
                </button>
            </div>
        </form>
    </div>
</div>
<?php if (!empty($abrirBatchAuto) && !empty($probetasPendientesLote)): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (typeof abrirModalRoturaLoteBatch === 'function') {
        abrirModalRoturaLoteBatch();
    }
});
</script>
<?php endif; ?>
