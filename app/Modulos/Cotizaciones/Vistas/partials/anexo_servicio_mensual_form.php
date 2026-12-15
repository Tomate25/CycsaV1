<?php
/**
 * Partial reutilizable: Editor del Anexo Técnico (Modalidad Mensual y Puntual)
 * Variables esperadas:
 *  - bool $cotEsMensualForm (true si la cotización está en modalidad mensual)
 *  - array $anexoMensualData (salida de AnexoServicioMensualServicio::decodificar())
 *  - bool $anexoMensualIncluido (true si incluir_anexo_tecnico está activo)
 *  - array $productos (catálogo de productos/ensayos activos de la tabla `productos`)
 *  - array $categorias (categorías/matrices del catálogo de productos)
 */
$cotEsMensualForm = !empty($cotEsMensualForm);
$productosCatalogoAnexo = is_array($productos ?? null) ? $productos : [];
$categoriasCatalogoAnexo = is_array($categorias ?? null) ? $categorias : [];

$anexoMensualData = is_array($anexoMensualData ?? null)
    ? $anexoMensualData
    : ($cotEsMensualForm
        ? \Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::plantillaPorDefecto()
        : \Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::plantillaPorDefectoPuntual());

// Vincular automáticamente los ensayos existentes del anexo con el Catálogo de Productos
if (!empty($productosCatalogoAnexo)) {
    $anexoMensualData = \Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::vincularEnsayosConCatalogo(
        $anexoMensualData,
        $productosCatalogoAnexo
    );
}

$anexoMensualIncluido = isset($anexoMensualIncluido) ? (bool)$anexoMensualIncluido : $cotEsMensualForm;
$radPuntosTexto = implode("\n", is_array($anexoMensualData['seguridad_radiologica_puntos'] ?? null)
    ? $anexoMensualData['seguridad_radiologica_puntos']
    : []);
$ensayosLista = is_array($anexoMensualData['ensayos'] ?? null) ? $anexoMensualData['ensayos'] : [];
$totalEnsActivos = count(array_filter($ensayosLista, static fn($e): bool => is_array($e) && (!array_key_exists('incluido', $e) || !empty($e['incluido']))));

// Preparar catálogo compacto para JS (extraído directamente del Catálogo de Productos)
$catalogoAnexoJs = [];
foreach ($productosCatalogoAnexo as $pCat) {
    $nomCom = !empty($pCat['nombre_comercial']) ? trim((string)$pCat['nombre_comercial']) : trim((string)($pCat['ensayo_servicio'] ?? ''));
    $ensTec = trim((string)($pCat['ensayo_servicio'] ?? ''));
    $norma = trim((string)($pCat['norma_astm'] ?? ''));
    $codServ = trim((string)($pCat['codigo_servicio'] ?? ''));
    $proc = !empty($pCat['procedimiento_muestreo']) ? trim((string)$pCat['procedimiento_muestreo']) : $norma;
    $catMat = trim((string)($pCat['matriz_tipo'] ?? '')) ?: 'General';
    $catalogoAnexoJs[] = [
        'id' => (int)($pCat['id'] ?? 0),
        'nombre' => $nomCom,
        'ensayo' => $ensTec,
        'categoria' => $catMat,
        'codigo' => $codServ,
        'norma' => $norma,
        'procedimiento' => $proc,
        'precio' => (float)($pCat['precio'] ?? 0),
        'unidad' => trim((string)($pCat['unidad_medida'] ?? 'Unidad')) ?: 'Unidad',
    ];
}

$plantillaMensualDefJs = \Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::vincularEnsayosConCatalogo(
    \Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::plantillaPorDefecto(),
    $productosCatalogoAnexo
);
$plantillaPuntualDefJs = \Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::plantillaPorDefectoPuntual();

$tituloBannerHeader = $cotEsMensualForm
    ? 'ANEXO TÉCNICO – ALCANCE DEL SERVICIO MENSUAL'
    : 'ANEXO TÉCNICO – ALCANCE DEL SERVICIO PUNTUAL';
$subtituloBannerHeader = $cotEsMensualForm
    ? 'Se adjunta automáticamente en la vista oficial y en el PDF de la cotización mensual.'
    : 'Opcional en cotizaciones normales (desactivado por defecto). Solo se incluye si marcas "Incluir Anexo".';
?>
<!-- ANEXO TÉCNICO – ALCANCE DEL SERVICIO (Disponible en Modalidad Puntual y Mensual) -->
<div id="cot_anexo_mensual_bloque" style="display: block; margin-top: 16px; background: #ffffff; border: 1.5px solid #1F3864; border-radius: 10px; overflow: hidden;">
    <div style="background: #1F3864; color: #ffffff; padding: 12px 16px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
            <i class="fa-solid fa-file-contract" style="font-size: 16px;"></i>
            <div>
                <div id="anx_banner_titulo_ui" style="font-weight: 700; font-size: 13.5px; letter-spacing: 0.3px;"><?= htmlspecialchars($tituloBannerHeader, ENT_QUOTES, 'UTF-8') ?></div>
                <div id="anx_banner_subtitulo_ui" style="font-size: 11.5px; color: #dbeafe;"><?= htmlspecialchars($subtituloBannerHeader, ENT_QUOTES, 'UTF-8') ?></div>
            </div>
        </div>
        <div style="display: inline-flex; align-items: center; gap: 10px; flex-wrap: wrap;">
            <label style="display: inline-flex; align-items: center; gap: 6px; margin: 0; font-size: 12px; font-weight: 600; background: rgba(255,255,255,0.14); padding: 5px 10px; border-radius: 6px; cursor: pointer;">
                <input type="checkbox" name="incluir_anexo_tecnico" id="chk_incluir_anexo_mensual" value="1" <?= $anexoMensualIncluido ? 'checked' : '' ?> style="cursor: pointer;">
                Incluir Anexo en Cotización y PDF
            </label>
            <button type="button" id="btn_toggle_editor_anexo" onclick="toggleEditorAnexoMensual()" style="background: #ffffff; color: #1F3864; border: none; padding: 5px 12px; border-radius: 6px; font-size: 12px; font-weight: 600; cursor: pointer;">
                <i class="fa-solid fa-pen-to-square"></i> Personalizar / Ver detalle
            </button>
        </div>
    </div>

    <div id="cot_anexo_mensual_resumen" style="padding: 10px 16px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; display: flex; flex-direction: column; gap: 8px; font-size: 12.5px; color: #334155;">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
            <div>
                <strong>Anexo Técnico:</strong>
                Condiciones (<span id="cnt_anx_cond"><?= count($anexoMensualData['condiciones'] ?? []) ?></span>) ·
                Productos / Ensayos incluidos (<span id="cnt_anx_ens"><?= $totalEnsActivos ?></span>/<span id="cnt_anx_ens_total"><?= count($ensayosLista) ?></span> activos)
            </div>
            <div style="display: inline-flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <button type="button" class="btn btn-primary btn-sm" onclick="abrirModalCatalogoAnexo()" style="font-size: 12px; padding: 4px 10px;">
                    <i class="fa-solid fa-plus"></i> Agregar productos del Catálogo al Anexo
                </button>
                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="sincronizarDetalleHaciaAnexo()" style="font-size: 12px; padding: 4px 10px;" title="Copia al anexo los productos ya agregados en la tabla de detalles de la cotización">
                    <i class="fa-solid fa-arrows-rotate"></i> Traer de tabla de detalles
                </button>
            </div>
        </div>
        <div id="anx_chips_resumen" style="display: flex; flex-wrap: wrap; gap: 6px; align-items: center;"></div>
        <div id="anx_feedback_inline" style="display: none; font-size: 12px; font-weight: 600; padding: 5px 10px; border-radius: 6px;"></div>
    </div>

    <div id="cot_anexo_mensual_editor" style="display: <?= (!$cotEsMensualForm && $anexoMensualIncluido) ? 'block' : 'none' ?>; padding: 18px 18px 14px 18px;">
        <input type="hidden" name="anexo_mensual[modalidad]" id="anx_modalidad_input" value="<?= $cotEsMensualForm ? 'mensual' : 'puntual' ?>">
        <input type="hidden" name="anexo_mensual[titulo]" id="anx_titulo_input" value="<?= htmlspecialchars((string)($anexoMensualData['titulo'] ?? ($cotEsMensualForm ? 'CYCSA  |  ANEXO TÉCNICO – ALCANCE MENSUAL' : 'CYCSA  |  ANEXO TÉCNICO – ALCANCE PUNTUAL')), ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="anexo_mensual[ensayos_presente]" value="1">
        <input type="hidden" name="anexo_mensual[condiciones_presente]" value="1">

        <!-- 3. Productos / Ensayos incluidos en el anexo (Extraídos del Catálogo de Productos) -->
        <div class="form-group" style="background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 8px; padding: 14px; margin-bottom: 18px;">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 10px;">
                <div>
                    <label class="form-label" style="margin: 0; color: #1F3864; font-weight: 700;">3. Productos y ensayos incluidos en el anexo (Catálogo de Productos)</label>
                    <div style="font-size: 11.5px; color: #64748b; margin-top: 2px;">Agrega productos directamente desde el Catálogo o quita los que no apliquen. En <strong>Cantidad</strong>, deja vacío para <strong>&infin; (ilimitado)</strong> o escribe el número específico.</div>
                </div>
                <div style="display: inline-flex; gap: 6px; flex-wrap: wrap;">
                    <button type="button" class="btn btn-primary btn-sm" onclick="abrirModalCatalogoAnexo()">
                        <i class="fa-solid fa-magnifying-glass"></i> Buscar en Catálogo (Múltiple)
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="marcarTodosEnsayosAnexo(true)">Marcar todos</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="agregarEnsayoAnexoMensual()">+ Campo libre</button>
                </div>
            </div>

            <!-- Barra de agregado rápido desde Catálogo de Productos -->
            <div style="display: grid; grid-template-columns: 1fr 2fr auto; gap: 8px; align-items: end; margin-bottom: 10px; background: #ffffff; border: 1px dashed #94a3b8; border-radius: 6px; padding: 10px;">
                <div>
                    <label style="display: block; font-size: 11px; font-weight: 700; color: #475569; margin-bottom: 4px;">Filtrar catálogo</label>
                    <input type="text" id="anx_filtro_rapido_cat" class="form-control" oninput="filtrarSelectCatalogoAnexo(this.value)" onkeydown="if(event.key==='Enter'){event.preventDefault();agregarDesdeSelectRapidoAnexo();}" placeholder="Ej: ASTM C39, Proctor, PE-07..." style="padding: 6px 10px; font-size: 12.5px;" autocomplete="off">
                </div>
                <div>
                    <label style="display: block; font-size: 11px; font-weight: 700; color: #475569; margin-bottom: 4px;">Producto / Ensayo del Catálogo</label>
                    <select id="anx_select_rapido_cat" class="form-control" style="padding: 6px 10px; font-size: 12.5px;">
                        <option value="">-- Seleccionar producto del catálogo --</option>
                    </select>
                </div>
                <div>
                    <button type="button" class="btn btn-primary btn-sm" onclick="agregarDesdeSelectRapidoAnexo()" style="height: 36px; white-space: nowrap; padding: 0 14px;">
                        <i class="fa-solid fa-plus"></i> Agregar
                    </button>
                </div>
            </div>

            <input type="text" name="anexo_mensual[ensayos_intro]" id="anx_ensayos_intro" class="form-control mb-2" value="<?= htmlspecialchars((string)($anexoMensualData['ensayos_intro'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            <div style="overflow-x: auto; max-height: 360px; overflow-y: auto; border: 1px solid #e2e8f0; border-radius: 6px; background: #ffffff;">
                <table class="tabla-detalles" id="tabla-anexo-ensayos" style="margin-bottom: 0;">
                    <thead>
                        <tr>
                            <th style="width: 52px; text-align: center;">Incl.</th>
                            <th style="width: 20%;">Categoría</th>
                            <th>Producto / Ensayo incluido</th>
                            <th style="width: 165px; text-align: center;" title="Dejar vacío para cantidad ilimitada (∞) o escribir una cantidad específica con su unidad de medida">Cantidad / Unidad <span style="font-weight:400; color:#64748b;">(Vacío=&infin;)</span></th>
                            <th style="width: 66px; text-align: center;">Quitar</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($ensayosLista)): ?>
                            <tr class="anx-empty-row">
                                <td colspan="5" style="text-align: center; padding: 16px; color: #64748b; font-size: 12.5px;">
                                    Aún no hay productos agregados en este anexo. Usa <strong>"Buscar en Catálogo"</strong> o el selector superior para agregar productos.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($ensayosLista as $idxE => $ens):
                                $incE = !array_key_exists('incluido', $ens) || !empty($ens['incluido']);
                                $idProdE = !empty($ens['id_producto']) ? (int)$ens['id_producto'] : 0;
                                $codE = trim((string)($ens['codigo_servicio'] ?? ''));
                                $norE = trim((string)($ens['norma_astm'] ?? ''));
                                $cantE = (isset($ens['cantidad']) && $ens['cantidad'] !== '' && $ens['cantidad'] !== null && is_numeric($ens['cantidad']) && (float)$ens['cantidad'] > 0)
                                    ? ((abs((float)$ens['cantidad'] - round((float)$ens['cantidad'])) < 0.0001)
                                        ? (string)(int)round((float)$ens['cantidad'])
                                        : rtrim(rtrim(number_format((float)$ens['cantidad'], 2, '.', ''), '0'), '.'))
                                    : '';
                                $uniE = trim((string)($ens['unidad_medida'] ?? '')) ?: 'Unidad';
                            ?>
                            <tr data-anx-prod-id="<?= $idProdE > 0 ? $idProdE : '' ?>">
                                <td style="text-align: center; vertical-align: middle;">
                                    <input type="hidden" name="anexo_mensual[ensayo_incluido][<?= (int)$idxE ?>]" value="0">
                                    <input type="checkbox" class="chk-ensayo-anexo" name="anexo_mensual[ensayo_incluido][<?= (int)$idxE ?>]" value="1" <?= $incE ? 'checked' : '' ?> onchange="marcarAnexoEditado(); actualizarContadoresAnexoMensual();" style="cursor: pointer; width: 16px; height: 16px;">
                                </td>
                                <td>
                                    <input type="text" name="anexo_mensual[ensayo_categoria][<?= (int)$idxE ?>]" class="form-control" value="<?= htmlspecialchars((string)($ens['categoria'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" onchange="marcarAnexoEditado()">
                                </td>
                                <td>
                                    <input type="hidden" name="anexo_mensual[ensayo_id_producto][<?= (int)$idxE ?>]" class="anx-prod-id" value="<?= $idProdE > 0 ? $idProdE : '' ?>">
                                    <input type="hidden" name="anexo_mensual[ensayo_codigo][<?= (int)$idxE ?>]" value="<?= htmlspecialchars($codE, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="anexo_mensual[ensayo_norma][<?= (int)$idxE ?>]" value="<?= htmlspecialchars($norE, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="text" name="anexo_mensual[ensayo_nombre][<?= (int)$idxE ?>]" class="form-control" value="<?= htmlspecialchars((string)($ens['ensayo'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" onchange="marcarAnexoEditado()">
                                    <div style="margin-top: 3px; font-size: 10.5px;">
                                        <?php if ($idProdE > 0): ?>
                                            <span style="display:inline-block; background:#e0f2fe; color:#0369a1; padding:1px 6px; border-radius:4px; font-weight:600;">
                                                <i class="fa-solid fa-box-open"></i> Catálogo<?= $codE !== '' ? ' · ' . htmlspecialchars($codE, ENT_QUOTES, 'UTF-8') : '' ?><?= $norE !== '' ? ' · ' . htmlspecialchars($norE, ENT_QUOTES, 'UTF-8') : '' ?>
                                            </span>
                                        <?php else: ?>
                                            <span style="display:inline-block; background:#fef3c7; color:#b45309; padding:1px 6px; border-radius:4px; font-weight:600;">
                                                <i class="fa-solid fa-pen-fancy"></i> Texto personalizado
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td style="text-align: center; vertical-align: middle;">
                                    <div style="display: flex; align-items: center; gap: 4px; justify-content: center;">
                                        <input type="number" name="anexo_mensual[ensayo_cantidad][<?= (int)$idxE ?>]" class="form-control anx-cant-input" min="1" step="any" value="<?= htmlspecialchars($cantE, ENT_QUOTES, 'UTF-8') ?>" placeholder="∞" title="Dejar vacío para cantidad ilimitada (∞) o escribir el número" oninput="toggleUnidadCantidadAnexo(this)" onchange="marcarAnexoEditado(); toggleUnidadCantidadAnexo(this);" style="width: 68px; text-align: center; font-weight: 700; padding: 5px 5px;">
                                        <input type="text" name="anexo_mensual[ensayo_unidad][<?= (int)$idxE ?>]" class="form-control anx-uni-input" value="<?= htmlspecialchars($uniE, ENT_QUOTES, 'UTF-8') ?>" placeholder="Unidad" title="Unidad de medida" onchange="marcarAnexoEditado()" style="display: <?= $cantE !== '' ? 'block' : 'none' ?>; width: 82px; font-size: 11.5px; padding: 5px 6px;">
                                    </div>
                                </td>
                                <td style="text-align: center; vertical-align: middle;">
                                    <button type="button" class="btn-remover" onclick="quitarFilaEnsayoAnexo(this)" title="Quitar del anexo"><i class="fa-solid fa-xmark"></i></button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 1. Descripción del servicio -->
        <div class="form-group">
            <label class="form-label" style="color: #1F3864; font-weight: 700;">1. Descripción del servicio</label>
            <textarea name="anexo_mensual[descripcion_servicio]" id="anx_descripcion_servicio" rows="2" class="form-control" onchange="marcarAnexoEditado()"><?= htmlspecialchars((string)($anexoMensualData['descripcion_servicio'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
        </div>

        <!-- 2. Condiciones del servicio -->
        <div class="form-group">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                <label class="form-label" style="margin: 0; color: #1F3864; font-weight: 700;">2. Condiciones del servicio</label>
                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="agregarCondicionAnexoMensual()">+ Agregar condición</button>
            </div>
            <div style="overflow-x: auto;">
                <table class="tabla-detalles" id="tabla-anexo-condiciones" style="margin-bottom: 6px;">
                    <thead>
                        <tr>
                            <th style="width: 28%;">Concepto</th>
                            <th>Detalle / Condición</th>
                            <th style="width: 46px; text-align: center;"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (($anexoMensualData['condiciones'] ?? []) as $cond): ?>
                        <tr>
                            <td><input type="text" name="anexo_mensual[cond_label][]" class="form-control" value="<?= htmlspecialchars((string)($cond['label'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" onchange="marcarAnexoEditado()"></td>
                            <td><textarea name="anexo_mensual[cond_valor][]" rows="2" class="form-control" onchange="marcarAnexoEditado()"><?= htmlspecialchars((string)($cond['valor'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea></td>
                            <td style="text-align: center; vertical-align: middle;">
                                <button type="button" class="btn-remover" onclick="this.closest('tr').remove(); marcarAnexoEditado(); actualizarContadoresAnexoMensual();" title="Eliminar"><i class="fa-solid fa-xmark"></i></button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 4. Recursos asignados y entrega de informes -->
        <div class="form-group">
            <label class="form-label" style="color: #1F3864; font-weight: 700;">4. Recursos asignados y entrega de informes de ensayos</label>
            <textarea name="anexo_mensual[recursos_entrega]" id="anx_recursos_entrega" rows="4" class="form-control" onchange="marcarAnexoEditado()"><?= htmlspecialchars((string)($anexoMensualData['recursos_entrega'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
        </div>

        <!-- 5. Recursos y responsabilidades del cliente -->
        <div class="form-group">
            <label class="form-label" style="color: #1F3864; font-weight: 700;">5. Recursos y responsabilidades del cliente</label>
            <textarea name="anexo_mensual[responsabilidades_cliente]" id="anx_responsabilidades_cliente" rows="3" class="form-control" onchange="marcarAnexoEditado()"><?= htmlspecialchars((string)($anexoMensualData['responsabilidades_cliente'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
        </div>

        <!-- 6. Condiciones de seguridad radiológica -->
        <div class="form-group" style="margin-bottom: 0; padding: 12px 14px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px;">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 8px;">
                <label class="form-label" style="margin: 0; color: #1F3864; font-weight: 700;">6. Condiciones de seguridad radiológica (Densímetro nuclear)</label>
                <label style="display: inline-flex; align-items: center; gap: 6px; margin: 0; font-size: 12.5px; font-weight: 600; color: #334155; cursor: pointer;">
                    <input type="hidden" name="anexo_mensual[incluir_seguridad_radiologica]" value="0">
                    <input type="checkbox" id="anx_chk_seg_rad" name="anexo_mensual[incluir_seguridad_radiologica]" value="1" <?= (!array_key_exists('incluir_seguridad_radiologica', $anexoMensualData) || !empty($anexoMensualData['incluir_seguridad_radiologica'])) ? 'checked' : '' ?> onchange="marcarAnexoEditado()">
                    Incluir cláusula de seguridad radiológica
                </label>
            </div>
            <textarea name="anexo_mensual[seguridad_radiologica_intro]" id="anx_rad_intro" rows="2" class="form-control mb-2" onchange="marcarAnexoEditado()"><?= htmlspecialchars((string)($anexoMensualData['seguridad_radiologica_intro'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
            <label class="form-label" style="font-size: 11.5px; color: #64748b;">Condiciones mínimas (una por línea)</label>
            <textarea name="anexo_mensual[seguridad_radiologica_puntos_texto]" id="anx_rad_puntos" rows="4" class="form-control mb-2" onchange="marcarAnexoEditado()"><?= htmlspecialchars($radPuntosTexto, ENT_QUOTES, 'UTF-8') ?></textarea>
            <input type="text" name="anexo_mensual[seguridad_radiologica_cierre]" id="anx_rad_cierre" class="form-control" value="<?= htmlspecialchars((string)($anexoMensualData['seguridad_radiologica_cierre'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" onchange="marcarAnexoEditado()">
        </div>
    </div>
</div>

<!-- MODAL MULTI-SELECCIÓN DEL CATÁLOGO DE PRODUCTOS PARA EL ANEXO -->
<div class="modal-premium-bg" id="modal-catalogo-anexo" style="display:none; z-index: 2100;">
    <div class="modal-premium-content" style="max-width: 920px;">
        <div class="modal-header">
            <h4 class="modal-title"><i class="fa-solid fa-boxes-stacked"></i> Agregar Productos del Catálogo al Anexo</h4>
            <button type="button" class="modal-close" onclick="cerrarModalCatalogoAnexo()">&times;</button>
        </div>
        <div class="modal-search-wrapper" style="display: flex; flex-direction: column; gap: 8px; margin-bottom: 12px;">
            <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                <div style="position: relative; flex: 1; min-width: 220px;">
                    <i class="fa-solid fa-magnifying-glass" style="position: absolute; left: 13px; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 14px; pointer-events: none;"></i>
                    <input type="text" id="anx-modal-search" class="form-control" placeholder="Buscar producto/ensayo por nombre, código o norma ASTM..." style="padding-left: 36px; height: 40px; font-size: 13.5px;" oninput="filtrarModalCatalogoAnexo()" autocomplete="off">
                </div>
                <select id="anx-modal-cat" class="form-control" style="max-width: 240px; height: 40px;" onchange="filtrarModalCatalogoAnexo()">
                    <option value="">Todas las categorías</option>
                    <?php foreach ($categoriasCatalogoAnexo as $catAnx): ?>
                        <option value="<?= htmlspecialchars((string)$catAnx, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)$catAnx, ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div id="anx-modal-counter" style="font-size: 12px; color: #64748b;">
                Mostrando todos los productos del catálogo (<strong><?= count($catalogoAnexoJs) ?></strong>)
            </div>
        </div>
        <div class="modal-tabla-container">
            <table class="modal-tabla" id="anx-modal-tabla">
                <thead>
                    <tr>
                        <th style="width: 44px; text-align: center;"><input type="checkbox" id="anx-modal-select-all" onchange="seleccionarTodosModalAnexo(this)"></th>
                        <th style="width: 52%;">Producto / Ensayo</th>
                        <th style="width: 20%;">Categoría</th>
                        <th style="width: 18%;">Norma / Código</th>
                        <th style="width: 10%; text-align: center;">Estado</th>
                    </tr>
                </thead>
                <tbody id="anx-modal-tbody"></tbody>
            </table>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="cerrarModalCatalogoAnexo()">Cerrar</button>
            <button type="button" id="anx-modal-btn-add" class="btn btn-primary btn-sm" onclick="agregarSeleccionadosAlAnexo()">Agregar al Anexo (0)</button>
        </div>
    </div>
</div>

<script>
    const ANX_CATALOGO_PRODUCTOS = <?= json_encode($catalogoAnexoJs, JSON_UNESCAPED_UNICODE) ?>;
    const ANX_PLANTILLA_MENSUAL = <?= json_encode($plantillaMensualDefJs, JSON_UNESCAPED_UNICODE) ?>;
    const ANX_PLANTILLA_PUNTUAL = <?= json_encode($plantillaPuntualDefJs, JSON_UNESCAPED_UNICODE) ?>;

    let _anxEnsayoSeq = <?= count($ensayosLista) + 10 ?>;
    let _anxUsuarioEdito = <?= (!empty($cotizacion['anexo_tecnico']) && \Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::esAnexoMensualJson((string)$cotizacion['anexo_tecnico'])) ? 'true' : 'false' ?>;

    function marcarAnexoEditado() {
        _anxUsuarioEdito = true;
    }

    function toggleUnidadCantidadAnexo(inpCant) {
        if (!inpCant) return;
        const wrap = inpCant.parentElement;
        const inpUni = wrap ? wrap.querySelector('.anx-uni-input') : null;
        if (!inpUni) return;
        const tieneCant = String(inpCant.value || '').trim() !== '' && parseFloat(inpCant.value) > 0;
        inpUni.style.display = tieneCant ? 'block' : 'none';
    }

    function escAnxHtml(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function normAnxTxt(str) {
        return String(str || '')
            .toLowerCase()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .trim();
    }

    function toggleEditorAnexoMensual(forzarAbrir = null) {
        const ed = document.getElementById('cot_anexo_mensual_editor');
        const btn = document.getElementById('btn_toggle_editor_anexo');
        if (!ed) return;
        const abrir = forzarAbrir === null
            ? (ed.style.display === 'none' || ed.style.display === '')
            : !!forzarAbrir;
        ed.style.display = abrir ? 'block' : 'none';
        if (btn) {
            btn.innerHTML = abrir
                ? '<i class="fa-solid fa-chevron-up"></i> Ocultar editor'
                : '<i class="fa-solid fa-pen-to-square"></i> Personalizar / Ver detalle';
        }
    }

    function obtenerIdsProductosEnAnexo() {
        const set = new Set();
        document.querySelectorAll('#tabla-anexo-ensayos tbody tr:not(.anx-empty-row)').forEach(tr => {
            const pid = parseInt(tr.getAttribute('data-anx-prod-id') || tr.querySelector('.anx-prod-id')?.value || '0', 10);
            if (pid > 0) set.add(pid);
        });
        return set;
    }

    let _anxFeedbackTimer = null;
    function mostrarFeedbackAnexo(mensaje, tipo = 'ok') {
        const el = document.getElementById('anx_feedback_inline');
        if (!el) return;
        el.style.display = 'block';
        if (tipo === 'warn') {
            el.style.background = '#fef3c7';
            el.style.border = '1px solid #fde68a';
            el.style.color = '#92400e';
        } else {
            el.style.background = '#dcfce7';
            el.style.border = '1px solid #86efac';
            el.style.color = '#166534';
        }
        el.innerHTML = mensaje;
        if (_anxFeedbackTimer) clearTimeout(_anxFeedbackTimer);
        _anxFeedbackTimer = setTimeout(() => {
            el.style.display = 'none';
        }, 3500);
    }

    function renderizarChipsResumenAnexo() {
        const cont = document.getElementById('anx_chips_resumen');
        if (!cont) return;
        const filas = Array.from(document.querySelectorAll('#tabla-anexo-ensayos tbody tr:not(.anx-empty-row)'));
        const activos = [];
        filas.forEach(tr => {
            const chk = tr.querySelector('.chk-ensayo-anexo');
            if (chk && !chk.checked) return;
            const nom = (tr.querySelector('input[name^="anexo_mensual[ensayo_nombre]"]')?.value || '').trim();
            if (!nom) return;
            activos.push({ tr, nom });
        });
        if (activos.length === 0) {
            cont.innerHTML = '<span style="font-size:11.5px; color:#64748b;">Sin productos/ensayos en el anexo todavía. Agrega un servicio en la cotización o desde el catálogo.</span>';
            return;
        }
        const maxMostrar = 10;
        const visibles = activos.slice(0, maxMostrar);
        cont.innerHTML = '';
        visibles.forEach(item => {
            const chip = document.createElement('span');
            chip.style.cssText = 'display:inline-flex; align-items:center; gap:6px; background:#eff6ff; border:1px solid #bfdbfe; color:#1e3a8a; border-radius:999px; padding:3px 10px; font-size:11.5px; font-weight:600; max-width:340px;';
            const txt = document.createElement('span');
            txt.style.cssText = 'white-space:nowrap; overflow:hidden; text-overflow:ellipsis;';
            txt.title = item.nom;
            txt.textContent = item.nom;
            const btnX = document.createElement('button');
            btnX.type = 'button';
            btnX.title = 'Quitar del anexo';
            btnX.style.cssText = 'background:none; border:none; color:#991b1b; cursor:pointer; font-size:12px; font-weight:700; padding:0; line-height:1;';
            btnX.innerHTML = '&times;';
            btnX.onclick = function () {
                item.tr.remove();
                marcarAnexoEditado();
                asegurarPlaceholderVacioAnexo();
                actualizarContadoresAnexoMensual();
            };
            chip.appendChild(txt);
            chip.appendChild(btnX);
            cont.appendChild(chip);
        });
        if (activos.length > maxMostrar) {
            const mas = document.createElement('button');
            mas.type = 'button';
            mas.style.cssText = 'background:#e2e8f0; border:none; color:#334155; border-radius:999px; padding:3px 10px; font-size:11.5px; font-weight:700; cursor:pointer;';
            mas.textContent = `+${activos.length - maxMostrar} más (ver lista)`;
            mas.onclick = function () { toggleEditorAnexoMensual(true); };
            cont.appendChild(mas);
        }
    }

    function actualizarContadoresAnexoMensual() {
        const cEl = document.getElementById('cnt_anx_cond');
        const eEl = document.getElementById('cnt_anx_ens');
        const tEl = document.getElementById('cnt_anx_ens_total');
        if (cEl) cEl.innerText = document.querySelectorAll('#tabla-anexo-condiciones tbody tr').length;
        const filasEns = document.querySelectorAll('#tabla-anexo-ensayos tbody tr:not(.anx-empty-row)');
        if (eEl) eEl.innerText = document.querySelectorAll('#tabla-anexo-ensayos tbody .chk-ensayo-anexo:checked').length;
        if (tEl) tEl.innerText = filasEns.length;
        renderizarChipsResumenAnexo();
    }

    function asegurarPlaceholderVacioAnexo() {
        const tbody = document.querySelector('#tabla-anexo-ensayos tbody');
        if (!tbody) return;
        const filasReales = tbody.querySelectorAll('tr:not(.anx-empty-row)');
        const emptyRow = tbody.querySelector('tr.anx-empty-row');
        if (filasReales.length === 0 && !emptyRow) {
            const tr = document.createElement('tr');
            tr.className = 'anx-empty-row';
            tr.innerHTML = `<td colspan="5" style="text-align: center; padding: 16px; color: #64748b; font-size: 12.5px;">Aún no hay productos agregados en este anexo. Usa <strong>"Buscar en Catálogo"</strong> o el selector superior para agregar productos.</td>`;
            tbody.appendChild(tr);
        } else if (filasReales.length > 0 && emptyRow) {
            emptyRow.remove();
        }
    }

    function quitarFilaEnsayoAnexo(btn) {
        const tr = btn.closest('tr');
        if (tr) tr.remove();
        marcarAnexoEditado();
        asegurarPlaceholderVacioAnexo();
        actualizarContadoresAnexoMensual();
    }

    function agregarCondicionAnexoMensual(label = '', valor = '') {
        const tbody = document.querySelector('#tabla-anexo-condiciones tbody');
        if (!tbody) return;
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td><input type="text" name="anexo_mensual[cond_label][]" class="form-control" value="${escAnxHtml(label)}" placeholder="Ej: Condición adicional:" onchange="marcarAnexoEditado()"></td>
            <td><textarea name="anexo_mensual[cond_valor][]" rows="2" class="form-control" placeholder="Detalle..." onchange="marcarAnexoEditado()">${escAnxHtml(valor)}</textarea></td>
            <td style="text-align: center; vertical-align: middle;">
                <button type="button" class="btn-remover" onclick="this.closest('tr').remove(); marcarAnexoEditado(); actualizarContadoresAnexoMensual();" title="Eliminar"><i class="fa-solid fa-xmark"></i></button>
            </td>
        `;
        tbody.appendChild(tr);
        actualizarContadoresAnexoMensual();
    }

    function agregarFilaEnsayoAnexo(item, opciones = {}) {
        const tbody = document.querySelector('#tabla-anexo-ensayos tbody');
        if (!tbody) return false;

        const prodId = parseInt(item?.id_producto || item?.id || 0, 10) || 0;
        const categoria = (item?.categoria || 'General').trim();
        const nombre = (item?.ensayo || item?.nombre || '').trim();
        const codigo = (item?.codigo_servicio || item?.codigo || '').trim();
        const norma = (item?.norma_astm || item?.norma || '').trim();
        const unidad = (item?.unidad_medida || item?.unidad || 'Unidad').trim() || 'Unidad';
        const cantRaw = item?.cantidad;
        const cantVal = (cantRaw !== undefined && cantRaw !== null && String(cantRaw).trim() !== '' && parseFloat(cantRaw) > 0)
            ? String(cantRaw).trim()
            : '';
        const incluido = (item && Object.prototype.hasOwnProperty.call(item, 'incluido')) ? !!item.incluido : true;
        const evitarDuplicado = opciones.evitarDuplicado !== false;

        if (evitarDuplicado) {
            let yaExiste = null;
            if (prodId > 0) {
                yaExiste = tbody.querySelector(`tr[data-anx-prod-id="${prodId}"]`);
            }
            if (!yaExiste && nombre !== '') {
                const nomNormBusq = normAnxTxt(nombre);
                tbody.querySelectorAll('tr:not(.anx-empty-row)').forEach(r => {
                    if (yaExiste) return;
                    const rNom = normAnxTxt(r.querySelector('input[name^="anexo_mensual[ensayo_nombre]"]')?.value || '');
                    if (rNom !== '' && rNom === nomNormBusq) {
                        yaExiste = r;
                    }
                });
            }
            if (yaExiste) {
                const chkExist = yaExiste.querySelector('.chk-ensayo-anexo');
                if (chkExist && !chkExist.checked) {
                    chkExist.checked = true;
                    actualizarContadoresAnexoMensual();
                }
                if (cantVal !== '') {
                    const inpCantEx = yaExiste.querySelector('.anx-cant-input');
                    if (inpCantEx && inpCantEx.value.trim() === '') {
                        inpCantEx.value = cantVal;
                        if (typeof toggleUnidadCantidadAnexo === 'function') {
                            toggleUnidadCantidadAnexo(inpCantEx);
                        }
                    }
                }
                if (opciones.notificarSiExiste) {
                    yaExiste.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    yaExiste.style.backgroundColor = '#fef3c7';
                    setTimeout(() => { yaExiste.style.backgroundColor = ''; }, 1500);
                    mostrarFeedbackAnexo(`<i class="fa-solid fa-circle-info"></i> "${escAnxHtml(nombre)}" ya está incluido en el anexo.`, 'warn');
                }
                return false;
            }
        }

        const emptyRow = tbody.querySelector('tr.anx-empty-row');
        if (emptyRow) emptyRow.remove();

        const idx = _anxEnsayoSeq++;
        const tr = document.createElement('tr');
        tr.setAttribute('data-anx-prod-id', prodId > 0 ? String(prodId) : '');
        if (opciones.origenTabla) {
            tr.dataset.origenTabla = '1';
        }
        const badgeHtml = prodId > 0
            ? `<span style="display:inline-block; background:#e0f2fe; color:#0369a1; padding:1px 6px; border-radius:4px; font-weight:600;"><i class="fa-solid fa-box-open"></i> Catálogo${codigo ? ' · ' + escAnxHtml(codigo) : ''}${norma ? ' · ' + escAnxHtml(norma) : ''}</span>`
            : `<span style="display:inline-block; background:#fef3c7; color:#b45309; padding:1px 6px; border-radius:4px; font-weight:600;"><i class="fa-solid fa-pen-fancy"></i> Texto personalizado</span>`;

        tr.innerHTML = `
            <td style="text-align: center; vertical-align: middle;">
                <input type="hidden" name="anexo_mensual[ensayo_incluido][${idx}]" value="0">
                <input type="checkbox" class="chk-ensayo-anexo" name="anexo_mensual[ensayo_incluido][${idx}]" value="1" ${incluido ? 'checked' : ''} onchange="marcarAnexoEditado(); actualizarContadoresAnexoMensual();" style="cursor: pointer; width: 16px; height: 16px;">
            </td>
            <td><input type="text" name="anexo_mensual[ensayo_categoria][${idx}]" class="form-control" value="${escAnxHtml(categoria)}" placeholder="Ej: Suelo / Concreto" onchange="marcarAnexoEditado()"></td>
            <td>
                <input type="hidden" name="anexo_mensual[ensayo_id_producto][${idx}]" class="anx-prod-id" value="${prodId > 0 ? prodId : ''}">
                <input type="hidden" name="anexo_mensual[ensayo_codigo][${idx}]" value="${escAnxHtml(codigo)}">
                <input type="hidden" name="anexo_mensual[ensayo_norma][${idx}]" value="${escAnxHtml(norma)}">
                <input type="text" name="anexo_mensual[ensayo_nombre][${idx}]" class="form-control" value="${escAnxHtml(nombre)}" placeholder="Nombre del ensayo y norma ASTM..." onchange="marcarAnexoEditado(); renderizarChipsResumenAnexo();">
                <div style="margin-top: 3px; font-size: 10.5px;">${badgeHtml}</div>
            </td>
            <td style="text-align: center; vertical-align: middle;">
                <div style="display: flex; align-items: center; gap: 4px; justify-content: center;">
                    <input type="number" name="anexo_mensual[ensayo_cantidad][${idx}]" class="form-control anx-cant-input" min="1" step="any" value="${escAnxHtml(cantVal)}" placeholder="∞" title="Dejar vacío para cantidad ilimitada (∞) o escribir el número" oninput="toggleUnidadCantidadAnexo(this)" onchange="marcarAnexoEditado(); toggleUnidadCantidadAnexo(this);" style="width: 68px; text-align: center; font-weight: 700; padding: 5px 5px;">
                    <input type="text" name="anexo_mensual[ensayo_unidad][${idx}]" class="form-control anx-uni-input" value="${escAnxHtml(unidad)}" placeholder="Unidad" title="Unidad de medida" onchange="marcarAnexoEditado()" style="display: ${cantVal !== '' ? 'block' : 'none'}; width: 82px; font-size: 11.5px; padding: 5px 6px;">
                </div>
            </td>
            <td style="text-align: center; vertical-align: middle;">
                <button type="button" class="btn-remover" onclick="quitarFilaEnsayoAnexo(this)" title="Quitar del anexo"><i class="fa-solid fa-xmark"></i></button>
            </td>
        `;
        tbody.appendChild(tr);

        if (opciones.autoActivar !== false) {
            const chkAnx = document.getElementById('chk_incluir_anexo_mensual');
            if (chkAnx) chkAnx.checked = true;
            marcarAnexoEditado();
        }
        actualizarContadoresAnexoMensual();
        if (opciones.resaltar !== false && opciones.autoActivar !== false) {
            tr.style.backgroundColor = '#dcfce7';
            setTimeout(() => { tr.style.backgroundColor = ''; }, 1600);
            if (opciones.scroll !== false) {
                tr.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        }
        return true;
    }

    function agregarServicioAlAnexoDesdeTabla(info) {
        if (!info) return false;
        const desc = String(info.descripcion || info.nombre || '').trim();
        const pidRaw = parseInt(info.id_producto || info.id || 0, 10) || 0;
        if (!desc && pidRaw <= 0) return false;
        if (/servicio mensual de laboratorio in situ/i.test(desc)) return false;

        let prod = pidRaw > 0 ? ANX_CATALOGO_PRODUCTOS.find(p => p.id === pidRaw) : null;
        if (!prod && desc !== '') {
            const dNorm = normAnxTxt(desc);
            prod = ANX_CATALOGO_PRODUCTOS.find(p => normAnxTxt(p.nombre) === dNorm || normAnxTxt(p.ensayo) === dNorm) || null;
        }

        const nombreFinal = prod
            ? (prod.nombre + (prod.norma && !normAnxTxt(prod.nombre).includes(normAnxTxt(prod.norma)) ? ` – ${prod.norma}` : ''))
            : desc;

        const cantTablaNum = parseFloat(info.cantidad || '');
        const cantTablaVal = (!isNaN(cantTablaNum) && cantTablaNum > 0)
            ? (Number.isInteger(cantTablaNum) ? String(cantTablaNum) : cantTablaNum.toFixed(2).replace(/\.?0+$/, ''))
            : '';

        const agregado = agregarFilaEnsayoAnexo({
            id_producto: prod ? prod.id : pidRaw,
            categoria: prod ? (prod.categoria || 'General') : 'General',
            ensayo: nombreFinal,
            codigo_servicio: prod ? prod.codigo : String(info.codigo || ''),
            norma_astm: prod ? prod.norma : String(info.norma || ''),
            unidad_medida: prod ? (prod.unidad || 'Unidad') : String(info.unidad || 'Unidad'),
            cantidad: cantTablaVal,
            incluido: true
        }, { evitarDuplicado: true, autoActivar: false, origenTabla: true, scroll: false, resaltar: false });

        const chkAnx = document.getElementById('chk_incluir_anexo_mensual');
        if (agregado && chkAnx && chkAnx.checked) {
            mostrarFeedbackAnexo(`<i class="fa-solid fa-circle-check"></i> Servicio agregado automáticamente al anexo: <strong>${escAnxHtml(nombreFinal)}</strong>`);
        }
        return agregado;
    }

    function quitarServicioDelAnexoDesdeTabla(idProducto, descripcion) {
        const pid = parseInt(idProducto || 0, 10) || 0;
        const dNorm = normAnxTxt(descripcion || '');
        if (pid <= 0 && dNorm === '') return;

        // Verificar si todavía existe otro renglón en #tabla-ensayos con el mismo servicio
        let sigueEnTabla = false;
        document.querySelectorAll('#tabla-ensayos tbody tr').forEach(tr => {
            const rPid = parseInt(tr.querySelector('.prod-id-input')?.value || '0', 10) || 0;
            const rDesc = normAnxTxt(tr.querySelector('.spec-desc')?.value || '');
            if ((pid > 0 && rPid === pid) || (dNorm !== '' && rDesc === dNorm)) {
                sigueEnTabla = true;
            }
        });
        if (sigueEnTabla) return;

        const modInp = document.getElementById('anx_modalidad_input');
        const esPuntual = !modInp || modInp.value === 'puntual';
        document.querySelectorAll('#tabla-anexo-ensayos tbody tr:not(.anx-empty-row)').forEach(tr => {
            const tPid = parseInt(tr.getAttribute('data-anx-prod-id') || tr.querySelector('.anx-prod-id')?.value || '0', 10) || 0;
            const tNom = normAnxTxt(tr.querySelector('input[name^="anexo_mensual[ensayo_nombre]"]')?.value || '');
            const coincide = (pid > 0 && tPid === pid) || (dNorm !== '' && (tNom === dNorm || tNom.startsWith(dNorm + ' ')));
            if (coincide && (tr.dataset.origenTabla === '1' || esPuntual)) {
                tr.remove();
            }
        });
        asegurarPlaceholderVacioAnexo();
        actualizarContadoresAnexoMensual();
    }

    function agregarEnsayoAnexoMensual() {
        toggleEditorAnexoMensual(true);
        agregarFilaEnsayoAnexo({ id_producto: 0, categoria: '', ensayo: '', incluido: true }, { evitarDuplicado: false, autoActivar: true });
    }

    function marcarTodosEnsayosAnexo(estado) {
        document.querySelectorAll('#tabla-anexo-ensayos tbody .chk-ensayo-anexo').forEach(chk => {
            chk.checked = !!estado;
        });
        marcarAnexoEditado();
        actualizarContadoresAnexoMensual();
    }

    function filtrarSelectCatalogoAnexo(query) {
        const sel = document.getElementById('anx_select_rapido_cat');
        if (!sel) return;
        const q = normAnxTxt(query);
        const tokens = q.replace(/[-_/.,;:()+*]/g, ' ').split(/\s+/).filter(Boolean);
        sel.innerHTML = '<option value="">-- Seleccionar producto del catálogo --</option>';
        let primerMatchId = '';
        ANX_CATALOGO_PRODUCTOS.forEach(p => {
            const hay = normAnxTxt(`${p.nombre} ${p.ensayo} ${p.codigo} ${p.norma} ${p.categoria}`);
            const hayCompact = hay.replace(/[^a-z0-9]/g, '');
            const qCompact = q.replace(/[^a-z0-9]/g, '');
            const match = q === ''
                || (qCompact.length >= 2 && hayCompact.includes(qCompact))
                || tokens.every(t => hay.includes(t) || hayCompact.includes(t.replace(/[^a-z0-9]/g, '')));
            if (match) {
                const opt = document.createElement('option');
                opt.value = String(p.id);
                const extra = [p.categoria, p.norma || p.codigo].filter(Boolean).join(' · ');
                opt.textContent = p.nombre + (extra ? ` [${extra}]` : '');
                sel.appendChild(opt);
                if (primerMatchId === '') {
                    primerMatchId = String(p.id);
                }
            }
        });
        if (q !== '' && primerMatchId !== '') {
            sel.value = primerMatchId;
        }
    }

    function agregarDesdeSelectRapidoAnexo() {
        const sel = document.getElementById('anx_select_rapido_cat');
        if (!sel) return;
        const pid = parseInt(sel.value || '0', 10);
        if (pid <= 0) {
            mostrarFeedbackAnexo('<i class="fa-solid fa-triangle-exclamation"></i> Selecciona un producto del catálogo para agregarlo al anexo.', 'warn');
            sel.focus();
            return;
        }
        const prod = ANX_CATALOGO_PRODUCTOS.find(p => p.id === pid);
        if (!prod) return;
        toggleEditorAnexoMensual(true);
        const nombreFinal = prod.nombre + (prod.norma && !normAnxTxt(prod.nombre).includes(normAnxTxt(prod.norma)) ? ` – ${prod.norma}` : '');
        const ok = agregarFilaEnsayoAnexo({
            id_producto: prod.id,
            categoria: prod.categoria || 'General',
            ensayo: nombreFinal,
            codigo_servicio: prod.codigo,
            norma_astm: prod.norma,
            unidad_medida: prod.unidad || 'Unidad',
            incluido: true
        }, { evitarDuplicado: true, autoActivar: true, notificarSiExiste: true });
        if (ok) {
            mostrarFeedbackAnexo(`<i class="fa-solid fa-circle-check"></i> Agregado al anexo: <strong>${escAnxHtml(nombreFinal)}</strong>`);
            const filt = document.getElementById('anx_filtro_rapido_cat');
            if (filt) filt.value = '';
            filtrarSelectCatalogoAnexo('');
        }
        sel.value = '';
    }

    function abrirModalCatalogoAnexo() {
        const modal = document.getElementById('modal-catalogo-anexo');
        if (!modal) return;
        renderizarTablaModalCatalogoAnexo();
        modal.style.display = 'flex';
        const inp = document.getElementById('anx-modal-search');
        if (inp) {
            inp.value = '';
            setTimeout(() => inp.focus(), 40);
        }
        const catSel = document.getElementById('anx-modal-cat');
        if (catSel) catSel.value = '';
        filtrarModalCatalogoAnexo();
    }

    function cerrarModalCatalogoAnexo() {
        const modal = document.getElementById('modal-catalogo-anexo');
        if (modal) modal.style.display = 'none';
    }

    function renderizarTablaModalCatalogoAnexo() {
        const tbody = document.getElementById('anx-modal-tbody');
        if (!tbody) return;
        const idsEnAnexo = obtenerIdsProductosEnAnexo();
        tbody.innerHTML = ANX_CATALOGO_PRODUCTOS.map(p => {
            const yaEsta = idsEnAnexo.has(p.id);
            const textoBusq = normAnxTxt(`${p.nombre} ${p.ensayo} ${p.codigo} ${p.norma} ${p.categoria}`);
            return `
                <tr data-prod-id="${p.id}" data-cat="${escAnxHtml(normAnxTxt(p.categoria))}" data-busq="${escAnxHtml(textoBusq)}" style="cursor:pointer;" onclick="toggleFilaModalAnexo(this, event)">
                    <td style="text-align:center;">
                        <input type="checkbox" class="anx-modal-cb" data-id="${p.id}" ${yaEsta ? 'disabled' : ''} onchange="actualizarContadorModalAnexo()">
                    </td>
                    <td>
                        <strong style="color:#0f172a; font-size:13px; display:block;">${escAnxHtml(p.nombre)}</strong>
                        ${p.ensayo && p.ensayo !== p.nombre ? `<div style="font-size:11px; color:#64748b;">${escAnxHtml(p.ensayo)}</div>` : ''}
                    </td>
                    <td><span style="background:#e0f2fe; color:#0369a1; padding:2px 7px; border-radius:4px; font-size:11px; font-weight:600;">${escAnxHtml(p.categoria)}</span></td>
                    <td style="font-family:monospace; font-size:11.5px; color:#1e40af;">${escAnxHtml(p.norma || p.codigo || 'N/A')}</td>
                    <td style="text-align:center;">
                        ${yaEsta
                            ? `<button type="button" onclick="event.stopPropagation(); quitarProductoPorIdDesdeModalAnexo(${p.id});" style="background:#fee2e2; color:#991b1b; border:1px solid #fca5a5; border-radius:4px; padding:2px 7px; font-size:11px; font-weight:600; cursor:pointer;" title="Quitar del anexo">Quitar</button>`
                            : `<span style="font-size:11px; color:#64748b;">Disponible</span>`}
                    </td>
                </tr>
            `;
        }).join('');
        const master = document.getElementById('anx-modal-select-all');
        if (master) master.checked = false;
        actualizarContadorModalAnexo();
    }

    function quitarProductoPorIdDesdeModalAnexo(prodId) {
        const tr = document.querySelector(`#tabla-anexo-ensayos tbody tr[data-anx-prod-id="${prodId}"]`);
        if (tr) tr.remove();
        marcarAnexoEditado();
        asegurarPlaceholderVacioAnexo();
        actualizarContadoresAnexoMensual();
        renderizarTablaModalCatalogoAnexo();
        filtrarModalCatalogoAnexo();
    }

    function toggleFilaModalAnexo(tr, ev) {
        if (ev && (ev.target.tagName === 'INPUT' || ev.target.tagName === 'BUTTON')) return;
        const cb = tr.querySelector('.anx-modal-cb');
        if (cb && !cb.disabled) {
            cb.checked = !cb.checked;
            actualizarContadorModalAnexo();
        }
    }

    function seleccionarTodosModalAnexo(master) {
        document.querySelectorAll('#anx-modal-tbody tr').forEach(tr => {
            if (tr.style.display === 'none') return;
            const cb = tr.querySelector('.anx-modal-cb');
            if (cb && !cb.disabled) cb.checked = !!master.checked;
        });
        actualizarContadorModalAnexo();
    }

    function actualizarContadorModalAnexo() {
        const cbs = document.querySelectorAll('#anx-modal-tbody .anx-modal-cb:checked');
        const btn = document.getElementById('anx-modal-btn-add');
        if (btn) btn.textContent = `Agregar al Anexo (${cbs.length})`;
        document.querySelectorAll('#anx-modal-tbody tr').forEach(tr => {
            const cb = tr.querySelector('.anx-modal-cb');
            tr.classList.toggle('selected-row', !!(cb && cb.checked));
        });
    }

    function filtrarModalCatalogoAnexo() {
        const q = normAnxTxt(document.getElementById('anx-modal-search')?.value || '');
        const qCompact = q.replace(/[^a-z0-9]/g, '');
        const tokens = q.replace(/[-_/.,;:()+*]/g, ' ').split(/\s+/).filter(Boolean);
        const cat = normAnxTxt(document.getElementById('anx-modal-cat')?.value || '');
        const rows = document.querySelectorAll('#anx-modal-tbody tr');
        let vis = 0;
        rows.forEach(tr => {
            const rBusq = tr.getAttribute('data-busq') || '';
            const rCompact = rBusq.replace(/[^a-z0-9]/g, '');
            const rCat = tr.getAttribute('data-cat') || '';
            const okCat = cat === '' || rCat === cat || rCat.includes(cat);
            const okQ = q === ''
                || (qCompact.length >= 2 && rCompact.includes(qCompact))
                || tokens.every(t => rBusq.includes(t) || rCompact.includes(t.replace(/[^a-z0-9]/g, '')));
            const show = okCat && okQ;
            tr.style.display = show ? '' : 'none';
            if (show) vis++;
        });
        const cnt = document.getElementById('anx-modal-counter');
        if (cnt) cnt.innerHTML = `Mostrando <strong>${vis}</strong> de ${rows.length} productos del catálogo`;
    }

    function agregarSeleccionadosAlAnexo() {
        const cbs = document.querySelectorAll('#anx-modal-tbody .anx-modal-cb:checked');
        if (cbs.length === 0) {
            cerrarModalCatalogoAnexo();
            return;
        }
        toggleEditorAnexoMensual(true);
        let agregadosCount = 0;
        cbs.forEach(cb => {
            const pid = parseInt(cb.getAttribute('data-id') || '0', 10);
            const prod = ANX_CATALOGO_PRODUCTOS.find(p => p.id === pid);
            if (!prod) return;
            const ok = agregarFilaEnsayoAnexo({
                id_producto: prod.id,
                categoria: prod.categoria || 'General',
                ensayo: prod.nombre + (prod.norma && !normAnxTxt(prod.nombre).includes(normAnxTxt(prod.norma)) ? ` – ${prod.norma}` : ''),
                codigo_servicio: prod.codigo,
                norma_astm: prod.norma,
                unidad_medida: prod.unidad || 'Unidad',
                incluido: true
            }, { evitarDuplicado: true, autoActivar: true });
            if (ok) agregadosCount++;
        });
        if (agregadosCount > 0) {
            mostrarFeedbackAnexo(`<i class="fa-solid fa-circle-check"></i> Se agregaron <strong>${agregadosCount}</strong> producto(s) del catálogo al anexo.`);
        }
        cerrarModalCatalogoAnexo();
    }

    function sincronizarDetalleHaciaAnexo() {
        const filas = document.querySelectorAll('#tabla-ensayos tbody tr');
        let agregados = 0;
        filas.forEach(tr => {
            const pid = parseInt(tr.querySelector('.prod-id-input')?.value || '0', 10) || 0;
            const desc = (tr.querySelector('.spec-desc')?.value || '').trim();
            if (!desc) return;
            if (/servicio mensual de laboratorio in situ/i.test(desc)) return;
            const prod = pid > 0 ? ANX_CATALOGO_PRODUCTOS.find(p => p.id === pid) : null;
            const ok = agregarFilaEnsayoAnexo({
                id_producto: prod ? prod.id : pid,
                categoria: prod ? prod.categoria : 'General',
                ensayo: prod
                    ? (prod.nombre + (prod.norma && !normAnxTxt(prod.nombre).includes(normAnxTxt(prod.norma)) ? ` – ${prod.norma}` : ''))
                    : desc,
                codigo_servicio: prod ? prod.codigo : (tr.querySelector('.spec-codigo')?.value || ''),
                norma_astm: prod ? prod.norma : (tr.querySelector('.spec-norma')?.value || ''),
                unidad_medida: prod ? (prod.unidad || 'Unidad') : (tr.querySelector('.spec-unidad')?.value || 'Unidad'),
                incluido: true
            }, { evitarDuplicado: true, autoActivar: true });
            if (ok) agregados++;
        });
        toggleEditorAnexoMensual(true);
        if (agregados === 0 && typeof Swal !== 'undefined') {
            Swal.fire({ icon: 'info', title: 'Sin productos nuevos', text: 'Todos los productos de la tabla de detalles ya están en el anexo (o la tabla aún está vacía).', timer: 2200, showConfirmButton: false });
        }
    }

    function aplicarPlantillaAnexoSegunModalidad(esMensual) {
        const bannerTit = document.getElementById('anx_banner_titulo_ui');
        const bannerSub = document.getElementById('anx_banner_subtitulo_ui');
        const modInp = document.getElementById('anx_modalidad_input');
        const titInp = document.getElementById('anx_titulo_input');
        const anxChk = document.getElementById('chk_incluir_anexo_mensual');

        const plantilla = esMensual ? ANX_PLANTILLA_MENSUAL : ANX_PLANTILLA_PUNTUAL;

        if (bannerTit) {
            bannerTit.textContent = esMensual
                ? 'ANEXO TÉCNICO – ALCANCE DEL SERVICIO MENSUAL'
                : 'ANEXO TÉCNICO – ALCANCE DEL SERVICIO PUNTUAL';
        }
        if (bannerSub) {
            bannerSub.textContent = esMensual
                ? 'Se adjunta automáticamente en la vista oficial y en el PDF de la cotización mensual.'
                : 'Opcional en cotizaciones normales (desactivado por defecto). Solo se incluye si marcas "Incluir Anexo".';
        }
        if (modInp) modInp.value = esMensual ? 'mensual' : 'puntual';
        if (titInp) titInp.value = plantilla.titulo;

        // Solo sustituir contenido por plantilla por defecto si el usuario aún no editó manualmente el anexo
        if (!_anxUsuarioEdito) {
            const descEl = document.getElementById('anx_descripcion_servicio');
            const introEl = document.getElementById('anx_ensayos_intro');
            const recEl = document.getElementById('anx_recursos_entrega');
            const respEl = document.getElementById('anx_responsabilidades_cliente');
            const chkRad = document.getElementById('anx_chk_seg_rad');
            const radIntro = document.getElementById('anx_rad_intro');
            const radPuntos = document.getElementById('anx_rad_puntos');
            const radCierre = document.getElementById('anx_rad_cierre');

            if (descEl) descEl.value = plantilla.descripcion_servicio || '';
            if (introEl) introEl.value = plantilla.ensayos_intro || '';
            if (recEl) recEl.value = plantilla.recursos_entrega || '';
            if (respEl) respEl.value = plantilla.responsabilidades_cliente || '';
            if (chkRad) chkRad.checked = !!plantilla.incluir_seguridad_radiologica;
            if (radIntro) radIntro.value = plantilla.seguridad_radiologica_intro || '';
            if (radPuntos) radPuntos.value = Array.isArray(plantilla.seguridad_radiologica_puntos) ? plantilla.seguridad_radiologica_puntos.join('\n') : '';
            if (radCierre) radCierre.value = plantilla.seguridad_radiologica_cierre || '';

            const tbodyCond = document.querySelector('#tabla-anexo-condiciones tbody');
            if (tbodyCond) {
                tbodyCond.innerHTML = '';
                (plantilla.condiciones || []).forEach(c => agregarCondicionAnexoMensual(c.label || '', c.valor || ''));
            }

            const tbodyEns = document.querySelector('#tabla-anexo-ensayos tbody');
            if (tbodyEns) {
                tbodyEns.innerHTML = '';
                (plantilla.ensayos || []).forEach(e => agregarFilaEnsayoAnexo(e, { evitarDuplicado: false, autoActivar: false }));
                asegurarPlaceholderVacioAnexo();
            }

            if (anxChk) anxChk.checked = !!esMensual;
            actualizarContadoresAnexoMensual();
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        filtrarSelectCatalogoAnexo('');
        asegurarPlaceholderVacioAnexo();
        actualizarContadoresAnexoMensual();
    });
</script>
