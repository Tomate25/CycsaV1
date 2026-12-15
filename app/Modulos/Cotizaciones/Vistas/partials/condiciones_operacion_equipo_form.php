<?php
/**
 * Sección editable y opcional para Cotizaciones (crear.php y editar.php):
 * Condiciones de Trabajo del Equipo / Operación.
 * Se almacena en `cotizaciones.configuracion_notas` (JSON) y se imprime en detalle.php y PDF (CYCSA-RG-FM-31 V2R2).
 */
$cfgCondEq = isset($configNotas) && is_array($configNotas) ? $configNotas : [];
$condEqTexto = trim((string)($cfgCondEq['condiciones_equipo_texto'] ?? ''));
$condEqActiva = array_key_exists('condiciones_equipo_activa', $cfgCondEq)
    ? (!empty($cfgCondEq['condiciones_equipo_activa']) && (string)$cfgCondEq['condiciones_equipo_activa'] !== '0')
    : ($condEqTexto !== '');
$condEqTitulo = trim((string)($cfgCondEq['condiciones_equipo_titulo'] ?? ''));
if ($condEqTitulo === '') {
    $condEqTitulo = 'CONDICIONES DE TRABAJO DEL EQUIPO / OPERACIÓN';
}
?>
<!-- SECCIÓN CONDICIONES DE TRABAJO DEL EQUIPO / OPERACIÓN (EDITABLE) -->
<div class="seccion-form" style="margin-top: 20px;">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 10px;">
        <h3 class="seccion-titulo" style="margin-bottom: 0; border-bottom: none; padding-bottom: 0;">
            <i class="fa-solid fa-screwdriver-wrench"></i> Condiciones de Trabajo del Equipo / Operación (Opcional · Para PDF)
        </h3>
        <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer; font-size: 13px; font-weight: 700; color: #1F3864; background: #eff6ff; border: 1px solid #bfdbfe; padding: 6px 12px; border-radius: 8px; margin: 0;">
            <input type="hidden" name="notas[condiciones_equipo_activa]" value="0">
            <input type="checkbox" name="notas[condiciones_equipo_activa]" id="chk_condiciones_equipo_activa" value="1" <?= $condEqActiva ? 'checked' : '' ?> onchange="toggleBloqueCondicionesEquipo(this.checked)" style="width: 16px; height: 16px; accent-color: #103487; cursor: pointer;">
            Incluir en la cotización y PDF
        </label>
    </div>

    <p class="cy-meta mb-3">
        Permite redactar libremente las condiciones de operación del equipo técnico y de campo (jornadas, accesos, resguardo, energía/agua, reprogramaciones, etc.). Cada línea escrita se imprimirá como viñeta en el formato oficial.
    </p>

    <div id="bloque_condiciones_equipo_editor" style="display: <?= $condEqActiva ? 'block' : 'none' ?>; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 10px; padding: 14px 16px;">
        <div class="form-group" style="margin-bottom: 12px;">
            <label for="input_condiciones_equipo_titulo" class="form-label" style="font-weight: 700; color: #1F3864;">Título de la sección en el documento / PDF</label>
            <input type="text"
                   name="notas[condiciones_equipo_titulo]"
                   id="input_condiciones_equipo_titulo"
                   class="form-control"
                   value="<?= htmlspecialchars($condEqTitulo, ENT_QUOTES, 'UTF-8') ?>"
                   placeholder="Ej: CONDICIONES DE TRABAJO DEL EQUIPO / OPERACIÓN">
        </div>

        <div class="form-group" style="margin-bottom: 0;">
            <label for="textarea_condiciones_equipo_texto" class="form-label" style="font-weight: 700; color: #1F3864;">Detalle de condiciones (una condición por línea)</label>
            <textarea name="notas[condiciones_equipo_texto]"
                      id="textarea_condiciones_equipo_texto"
                      rows="5"
                      class="form-control"
                      oninput="autoActivarCondicionesEquipoSiEscribe(this)"
                      placeholder="Escriba aquí las condiciones de cómo trabajará el equipo, requisitos en obra, horarios, seguridad, resguardo, etc. (una línea por punto)..."><?= htmlspecialchars($condEqTexto, ENT_QUOTES, 'UTF-8') ?></textarea>
        </div>
    </div>
</div>

<script>
    function toggleBloqueCondicionesEquipo(activo) {
        const blk = document.getElementById('bloque_condiciones_equipo_editor');
        if (blk) blk.style.display = activo ? 'block' : 'none';
    }

    function autoActivarCondicionesEquipoSiEscribe(el) {
        if (!el) return;
        const chk = document.getElementById('chk_condiciones_equipo_activa');
        if (chk && el.value.trim() !== '' && !chk.checked) {
            chk.checked = true;
            toggleBloqueCondicionesEquipo(true);
        }
    }
</script>
