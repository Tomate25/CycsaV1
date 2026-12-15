<?php
/**
 * Selector buscable oficial de "Persona quien tomó la muestra" para RT-FM-13:
 * - Si fue tomada por el cliente: UNA sola opción fija ("Cliente / Entregada por Cliente").
 * - Si fue tomada por un técnico: buscador instantáneo filtrado exclusivamente con los técnicos reales (rol Técnico / Laboratorio).
 */
$claseSelectPersonaToma = $claseSelectPersonaToma ?? 'rtfm13-input';
$estiloSelectPersonaToma = $estiloSelectPersonaToma ?? '';
$tecnicosListaOpt = [];
if (!empty($tecnicos) && is_array($tecnicos)) {
    foreach ($tecnicos as $tItem) {
        $nomTecItem = trim((string)($tItem['nombre'] ?? ($tItem['nombre_tecnico'] ?? '')));
        if ($nomTecItem !== '') {
            $tecnicosListaOpt[] = $nomTecItem;
        }
    }
}
?>
<div class="rtfm13-persona-toma-wrap" style="position:relative; width:100%;">
    <input type="text"
           id="hs_persona_toma_buscador"
           class="<?= htmlspecialchars($claseSelectPersonaToma, ENT_QUOTES, 'UTF-8') ?>"
           style="padding-right:30px; <?= htmlspecialchars($estiloSelectPersonaToma, ENT_QUOTES, 'UTF-8') ?>"
           placeholder="Buscar técnico o seleccionar Cliente..."
           autocomplete="off"
           onfocus="abrirListaPersonaTomaRTFM13()"
           oninput="filtrarListaPersonaTomaRTFM13(this.value)">
    <i class="fa-solid fa-chevron-down" onclick="abrirListaPersonaTomaRTFM13(true)" style="position:absolute; right:10px; top:50%; transform:translateY(-50%); color:#64748b; font-size:11px; cursor:pointer;"></i>
    <input type="hidden" name="nombre_persona_toma_muestra" id="hs_persona_toma" value="" required>

    <div id="hs_persona_toma_dropdown" style="display:none; position:absolute; left:0; right:0; top:calc(100% + 4px); z-index:1090; background:#ffffff; border:1px solid #cbd5e1; border-radius:8px; box-shadow:0 10px 24px rgba(15,23,42,0.14); max-height:240px; overflow-y:auto;">
        <div style="padding:6px 10px 4px; font-size:10.5px; font-weight:800; text-transform:uppercase; letter-spacing:0.04em; color:#64748b; background:#f8fafc; border-bottom:1px solid #e2e8f0;">
            Cliente
        </div>
        <button type="button"
                class="rtfm13-pt-opt"
                data-pt-tipo="cliente"
                data-pt-val="Cliente / Entregada por Cliente"
                data-pt-label="Cliente (Entregada por el Cliente)"
                onmousedown="event.preventDefault(); seleccionarPersonaTomaRTFM13('Cliente / Entregada por Cliente', true);"
                style="width:100%; text-align:left; border:0; background:#ffffff; padding:8px 12px; font-size:12.5px; color:#0f172a; cursor:pointer; display:flex; align-items:center; gap:8px; border-bottom:1px solid #f1f5f9;">
            <i class="fa-solid fa-building-user" style="color:#0369a1;"></i>
            <span><strong>Cliente</strong> (Entregada por el Cliente)</span>
        </button>

        <div id="hs_pt_header_tecnicos" style="padding:6px 10px 4px; font-size:10.5px; font-weight:800; text-transform:uppercase; letter-spacing:0.04em; color:#64748b; background:#f8fafc; border-bottom:1px solid #e2e8f0;">
            Técnicos CYCSA (Rol Técnico / Laboratorio)
        </div>
        <?php if (!empty($tecnicosListaOpt)): ?>
            <?php foreach ($tecnicosListaOpt as $nomTecOpt): ?>
                <button type="button"
                        class="rtfm13-pt-opt"
                        data-pt-tipo="tecnico"
                        data-pt-val="<?= htmlspecialchars($nomTecOpt, ENT_QUOTES, 'UTF-8') ?>"
                        data-pt-label="<?= htmlspecialchars($nomTecOpt, ENT_QUOTES, 'UTF-8') ?>"
                        onmousedown="event.preventDefault(); seleccionarPersonaTomaRTFM13(this.getAttribute('data-pt-val'), true);"
                        style="width:100%; text-align:left; border:0; background:#ffffff; padding:8px 12px; font-size:12.5px; color:#0f172a; cursor:pointer; display:flex; align-items:center; gap:8px; border-bottom:1px solid #f1f5f9;">
                    <i class="fa-solid fa-user-check" style="color:#15803d;"></i>
                    <span><?= htmlspecialchars($nomTecOpt, ENT_QUOTES, 'UTF-8') ?></span>
                </button>
            <?php endforeach; ?>
        <?php else: ?>
            <div style="padding:8px 12px; font-size:12px; color:#64748b;">No hay usuarios activos con rol Técnico / Laboratorio.</div>
        <?php endif; ?>
        <div id="hs_pt_sin_resultados" style="display:none; padding:8px 12px; font-size:12px; color:#64748b;">
            Sin coincidencias. Seleccione un técnico o <strong>Cliente</strong>.
        </div>
    </div>
</div>
<script>
    if (typeof window.seleccionarPersonaTomaRTFM13 !== 'function') {
        window.abrirListaPersonaTomaRTFM13 = function (toggle) {
            const dd = document.getElementById('hs_persona_toma_dropdown');
            const inp = document.getElementById('hs_persona_toma_buscador');
            if (!dd) return;
            if (toggle && dd.style.display === 'block') {
                dd.style.display = 'none';
                return;
            }
            dd.style.display = 'block';
            window.filtrarListaPersonaTomaRTFM13('');
            if (inp) inp.focus();
        };

        window.filtrarListaPersonaTomaRTFM13 = function (qRaw) {
            const dd = document.getElementById('hs_persona_toma_dropdown');
            const hidden = document.getElementById('hs_persona_toma');
            if (!dd) return;
            dd.style.display = 'block';
            const q = String(qRaw || '').trim().toLowerCase();
            if (qRaw !== '' && hidden && hidden.value && hidden.value.toLowerCase() !== q) {
                hidden.value = '';
            }
            let visibles = 0;
            let tecVisibles = 0;
            dd.querySelectorAll('.rtfm13-pt-opt').forEach(btn => {
                const val = String(btn.getAttribute('data-pt-val') || '').toLowerCase();
                const lbl = String(btn.getAttribute('data-pt-label') || '').toLowerCase();
                const match = (q === '' || val.includes(q) || lbl.includes(q));
                btn.style.display = match ? 'flex' : 'none';
                if (match) {
                    visibles++;
                    if (btn.getAttribute('data-pt-tipo') === 'tecnico') tecVisibles++;
                }
            });
            const hdrTec = document.getElementById('hs_pt_header_tecnicos');
            if (hdrTec) hdrTec.style.display = (tecVisibles > 0 || q === '') ? 'block' : 'none';
            const sinRes = document.getElementById('hs_pt_sin_resultados');
            if (sinRes) sinRes.style.display = visibles === 0 ? 'block' : 'none';
        };

        window.seleccionarPersonaTomaRTFM13 = function (valorRaw, cerrar) {
            const hidden = document.getElementById('hs_persona_toma');
            const inp = document.getElementById('hs_persona_toma_buscador');
            const dd = document.getElementById('hs_persona_toma_dropdown');
            if (!hidden || !inp) return;
            const val = String(valorRaw || '').trim();
            if (!val) {
                hidden.value = '';
                inp.value = '';
                if (cerrar && dd) dd.style.display = 'none';
                return;
            }
            const valLower = val.toLowerCase();
            if (valLower.includes('cliente')) {
                hidden.value = 'Cliente / Entregada por Cliente';
                inp.value = 'Cliente (Entregada por el Cliente)';
            } else {
                let matchedVal = val;
                if (dd) {
                    dd.querySelectorAll('.rtfm13-pt-opt[data-pt-tipo="tecnico"]').forEach(btn => {
                        const optVal = String(btn.getAttribute('data-pt-val') || '').trim();
                        if (optVal.toLowerCase() === valLower) {
                            matchedVal = optVal;
                        }
                    });
                }
                hidden.value = matchedVal;
                inp.value = matchedVal;
            }
            inp.setCustomValidity('');
            if (cerrar && dd) dd.style.display = 'none';
        };

        document.addEventListener('click', function (ev) {
            const dd = document.getElementById('hs_persona_toma_dropdown');
            if (!dd || dd.style.display !== 'block') return;
            const wrap = dd.closest('.rtfm13-persona-toma-wrap');
            if (wrap && !wrap.contains(ev.target)) {
                dd.style.display = 'none';
                const hidden = document.getElementById('hs_persona_toma');
                const inp = document.getElementById('hs_persona_toma_buscador');
                if (hidden && inp && !hidden.value) {
                    inp.value = '';
                }
            }
        });

        // Validar al enviar el formulario que se haya seleccionado un técnico real o Cliente
        document.addEventListener('submit', function (ev) {
            const hidden = document.getElementById('hs_persona_toma');
            const inp = document.getElementById('hs_persona_toma_buscador');
            if (!hidden || !inp || !ev.target || !ev.target.contains(hidden)) return;
            if (!String(hidden.value || '').trim()) {
                ev.preventDefault();
                inp.setCustomValidity('Seleccione un técnico registrado o la opción Cliente.');
                inp.reportValidity();
                window.abrirListaPersonaTomaRTFM13();
            } else {
                inp.setCustomValidity('');
            }
        }, true);
    }
</script>
