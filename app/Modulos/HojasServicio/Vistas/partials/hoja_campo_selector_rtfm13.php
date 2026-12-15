<?php
/**
 * Selector de Hoja de Campo (y opción "No aplica") compartido para las 3 vistas RT-FM-13:
 * - HojasServicio/Vistas/formulario_rtfm13.php
 * - OrdenesServicio/Vistas/index.php
 * - HojasServicio/Vistas/index.php
 *
 * Al guardar la Hoja de Solicitud RT-FM-13, HojasServicioControlador::guardarHojaSolicitud()
 * debita atómicamente (FOR UPDATE) cada hoja seleccionada en `hojas_campo` (estado = 'utilizada').
 */
?>
<div id="hs_barra_lote_hoja_campo" style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:8px; margin-bottom:10px; padding:8px 12px; background:#f0fdf4; border:1px solid #bbf7d0; border-radius:8px;">
    <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap; flex:1; min-width:260px;">
        <span style="font-size:12px; font-weight:700; color:#166534; white-space:nowrap;">
            <i class="fa-solid fa-clipboard-list me-1"></i> Hoja de Campo (en lote):
        </span>
        <select id="hs_lote_hoja_campo" style="min-width:230px; max-width:340px; padding:5px 9px; border:1px solid #86efac; border-radius:6px; font-size:12px; background:#fff; color:#0f172a;">
            <option value="">-- Seleccionar Hoja de Campo --</option>
            <option value="NA">No aplica (sin hoja física)</option>
        </select>
        <button type="button" onclick="aplicarHojaCampoEnLoteRTFM13()" style="padding:5px 11px; border:1px solid #16a34a; background:#16a34a; color:#fff; border-radius:6px; font-size:12px; font-weight:700; cursor:pointer; white-space:nowrap;">
            <i class="fa-solid fa-check-double me-1"></i> Aplicar a muestras
        </button>
    </div>
    <div id="hs_lote_hoja_campo_info" style="font-size:11.5px; color:#166534; font-weight:600;">
        Al guardar la RT-FM-13 la hoja seleccionada pasará a estado <strong>Utilizada</strong>.
    </div>
</div>

<script>
    if (typeof window.escHcHtmlRTFM13 !== 'function') {
        window.escHcHtmlRTFM13 = function (str) {
            return String(str == null ? '' : str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        };
    }

    if (typeof window.etiquetaHojaCampoRTFM13 !== 'function') {
        window.etiquetaHojaCampoRTFM13 = function (h) {
            if (!h) return '';
            const fmt = String(h.codigo_formato || h.hoja_campo_codigo_formato || 'HC').trim();
            const num = h.numero != null ? h.numero : (h.hoja_campo_numero != null ? h.hoja_campo_numero : '');
            const est = String(h.estado || h.hoja_campo_estado || '').toLowerCase();
            const tec = String(h.tecnico_nombre || '').trim();
            if (est === 'utilizada') {
                return `${fmt} #${num} (Utilizada ✓)`;
            }
            if (est === 'asignada' && tec !== '' && tec !== 'Bodega') {
                return `${fmt} #${num} (${tec})`;
            }
            return `${fmt} #${num} (${est === 'disponible' || est === 'devuelta' ? 'Bodega' : (est || 'Disp.')})`;
        };
    }

    if (typeof window.poblarSelectorLoteHojaCampoRTFM13 !== 'function') {
        window.poblarSelectorLoteHojaCampoRTFM13 = function () {
            const sel = document.getElementById('hs_lote_hoja_campo');
            if (!sel) return;
            const hojas = Array.isArray(window.hojasCampoDisponiblesRTFM13) ? window.hojasCampoDisponiblesRTFM13 : [];
            let html = '<option value="">-- Seleccionar Hoja de Campo --</option>';
            html += '<option value="NA">No aplica (sin hoja física)</option>';
            hojas.forEach(h => {
                html += `<option value="${parseInt(h.id || 0, 10)}">${window.escHcHtmlRTFM13(window.etiquetaHojaCampoRTFM13(h))}</option>`;
            });
            sel.innerHTML = html;

            const infoEl = document.getElementById('hs_lote_hoja_campo_info');
            if (infoEl) {
                infoEl.innerHTML = hojas.length > 0
                    ? `${hojas.length} hoja(s) disponible(s)/asignada(s) · Al guardar pasa a <strong>Utilizada</strong>.`
                    : `Sin talonarios cargados en <a href="/Cycsa/publico/hojas-campo" target="_blank" style="color:#15803d; text-decoration:underline;">Hojas de Campo</a> (puede marcar <strong>No aplica</strong>).`;
            }
        };
    }

    if (typeof window.construirCeldaHojaCampoRTFM13 !== 'function') {
        window.construirCeldaHojaCampoRTFM13 = function (hcInfo, bloqueado) {
            const info = (hcInfo && typeof hcInfo === 'object') ? hcInfo : {};
            const idSel = parseInt(info.id_hoja_campo || info.id || 0, 10) || 0;
            const noAplica = (parseInt(info.hoja_campo_no_aplica || info.no_aplica || 0, 10) === 1) && idSel <= 0;
            const hojas = Array.isArray(window.hojasCampoDisponiblesRTFM13) ? window.hojasCampoDisponiblesRTFM13 : [];

            let opts = `<option value=""${(!noAplica && idSel <= 0) ? ' selected' : ''}>-- Sin asignar --</option>`;
            opts += `<option value="NA"${noAplica ? ' selected' : ''}>No aplica</option>`;

            let yaEnLista = false;
            hojas.forEach(h => {
                const hid = parseInt(h.id || 0, 10);
                if (hid <= 0) return;
                if (hid === idSel) yaEnLista = true;
                opts += `<option value="${hid}"${hid === idSel ? ' selected' : ''}>${window.escHcHtmlRTFM13(window.etiquetaHojaCampoRTFM13(h))}</option>`;
            });

            if (idSel > 0 && !yaEnLista) {
                const lblGuardada = window.etiquetaHojaCampoRTFM13({
                    codigo_formato: info.hoja_campo_codigo_formato || info.codigo_formato || 'HC',
                    numero: info.hoja_campo_numero != null ? info.hoja_campo_numero : (info.numero != null ? info.numero : idSel),
                    estado: info.hoja_campo_estado || 'utilizada',
                });
                opts += `<option value="${idSel}" selected>${window.escHcHtmlRTFM13(lblGuardada)}</option>`;
            }

            const disAttr = bloqueado ? ' disabled' : '';
            return `
                <input type="hidden" name="hoja_campo_id[]" class="inp-hoja-campo-id" value="${idSel > 0 ? idSel : ''}">
                <input type="hidden" name="hoja_campo_no_aplica[]" class="inp-hoja-campo-no-aplica" value="${noAplica ? '1' : '0'}">
                <select class="rtfm13-input sel-hoja-campo-rtfm13" style="height:36px; font-size:11.5px; padding:4px 6px;"${disAttr} onchange="sincronizarHojaCampoFilaRTFM13(this)" title="Seleccione la Hoja de Campo física utilizada o marque No aplica">
                    ${opts}
                </select>
            `;
        };
    }

    if (typeof window.sincronizarHojaCampoFilaRTFM13 !== 'function') {
        window.sincronizarHojaCampoFilaRTFM13 = function (sel) {
            if (!sel) return;
            const td = sel.closest('td');
            if (!td) return;
            const inpId = td.querySelector('.inp-hoja-campo-id');
            const inpNa = td.querySelector('.inp-hoja-campo-no-aplica');
            const val = String(sel.value || '').trim();
            if (val === 'NA') {
                if (inpId) inpId.value = '';
                if (inpNa) inpNa.value = '1';
            } else if (val !== '' && parseInt(val, 10) > 0) {
                if (inpId) inpId.value = String(parseInt(val, 10));
                if (inpNa) inpNa.value = '0';
            } else {
                if (inpId) inpId.value = '';
                if (inpNa) inpNa.value = '0';
            }
        };
    }

    if (typeof window.aplicarHojaCampoEnLoteRTFM13 !== 'function') {
        window.aplicarHojaCampoEnLoteRTFM13 = function () {
            const selLote = document.getElementById('hs_lote_hoja_campo');
            const tbody = document.getElementById('hs-tbody-muestras');
            if (!selLote || !tbody) return;
            const val = String(selLote.value || '').trim();
            const marcadas = Array.from(tbody.querySelectorAll('tr:not(#fila-sin-muestras) .chk-sel-muestra-rtfm13:checked'))
                .map(c => c.closest('tr'))
                .filter(Boolean);
            const filasObjetivo = marcadas.length > 0
                ? marcadas
                : Array.from(tbody.querySelectorAll('tr:not(#fila-sin-muestras)'));

            let aplicadas = 0;
            filasObjetivo.forEach(tr => {
                const selFila = tr.querySelector('.sel-hoja-campo-rtfm13');
                if (!selFila || selFila.disabled) return;
                selFila.value = val;
                window.sincronizarHojaCampoFilaRTFM13(selFila);
                aplicadas++;
            });

            const infoEl = document.getElementById('hs_lote_hoja_campo_info');
            if (infoEl && aplicadas > 0) {
                const lbl = selLote.options[selLote.selectedIndex]?.text || 'Sin asignar';
                infoEl.innerHTML = `<i class="fa-solid fa-circle-check"></i> Aplicado <strong>${window.escHcHtmlRTFM13(lbl)}</strong> a ${aplicadas} muestra(s).`;
            }
        };
    }
</script>
