<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3">
        <div>
            <h2 class="mb-1" style="color:#1F3864;font-family:'Outfit';font-weight:700;"><i class="fa-solid fa-clipboard-list me-2"></i>Control de Hojas de Campo (Inventario & Trazabilidad)</h2>
            <p class="text-muted mb-0" style="font-size:13px;">Talonarios por formato y consecutivo, custodia por técnico real (rol Técnico/Laboratorio), débito automático de 1 hoja al completar cada lote en Laboratorio y alertas de consecutivos faltantes.</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalIngresarTalonario"><i class="fa-solid fa-plus"></i> Ingresar Talonario</button>
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalAsignarRango"><i class="fa-solid fa-user-tag"></i> Asignar Rango a Técnico</button>
            <a href="/Cycsa/publico/hojas-campo/exportar-xlsx" class="btn btn-success btn-sm"><i class="fa-solid fa-file-excel"></i> Exportar XLSX</a>
        </div>
    </div>

    <?php if (!empty($exito)): ?><div class="alert alert-success"><?= htmlspecialchars($exito) ?></div><?php endif; ?>
    <?php if (!empty($error)): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <?php if (!empty($alertas['total_alertas'])): ?>
    <div class="alert alert-warning border mb-3">
        <strong><i class="fa-solid fa-triangle-exclamation me-1"></i> Tablero de Alertas Documentales (<?= (int)$alertas['total_alertas'] ?>):</strong>
        <ul class="mb-0 mt-1 small">
            <?php if (!empty($alertas['huecos'])): ?>
                <li><strong><?= count($alertas['huecos']) ?> consecutivo(s) faltante(s)/saltado(s):</strong>
                    <?php foreach (array_slice($alertas['huecos'], 0, 5) as $h): ?>
                        <span class="badge bg-danger me-1"><?= htmlspecialchars($h['codigo_formato'] . ' #' . $h['numero'] . ' (' . $h['tecnico_nombre'] . ')') ?></span>
                    <?php endforeach; ?>
                </li>
            <?php endif; ?>
            <?php if (!empty($alertas['sin_uso'])): ?>
                <li><strong><?= count($alertas['sin_uso']) ?> hoja(s) asignada(s) sin uso &gt; 15 días</strong></li>
            <?php endif; ?>
            <?php if (!empty($alertas['retenidas_proyecto_cerrado'])): ?>
                <li><strong><?= count($alertas['retenidas_proyecto_cerrado']) ?> hoja(s) retenida(s) en proyectos/O/S cerrados</strong> (devolver a bodega central para reasignación)</li>
            <?php endif; ?>
        </ul>
    </div>
    <?php endif; ?>

    <!-- Resumen por Formato -->
    <div class="row g-3 mb-3">
        <?php foreach ($resumen as $r): ?>
        <div class="col-md-3">
            <div class="card card-body border">
                <div class="fw-bold" style="color:#1F3864;"><?= htmlspecialchars($r['codigo_formato']) ?></div>
                <div class="small text-muted mt-1">
                    Disponibles: <strong class="text-success"><?= (int)$r['disponibles'] ?></strong> ·
                    Asignadas: <strong class="text-primary"><?= (int)$r['asignadas'] ?></strong> ·
                    Utilizadas: <strong class="text-dark"><?= (int)$r['utilizadas'] ?></strong> ·
                    Anuladas: <strong class="text-danger"><?= (int)$r['anuladas'] ?></strong>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
        <?php if (empty($resumen)): ?>
        <div class="col-12"><div class="alert alert-light border mb-0">Aún no hay talonarios ingresados. Usa <strong>+ Ingresar Talonario</strong> para registrar el inventario inicial.</div></div>
        <?php endif; ?>
    </div>

    <?php if (!empty($resumenTecnicos)): ?>
    <!-- Custodia y Saldo por Técnico Real -->
    <div class="card border mb-4">
        <div class="card-header bg-light py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <strong style="font-size:13px; color:#1F3864;"><i class="fa-solid fa-user-helmet-safety me-1"></i> Hojas Asignadas por Técnico (Rol Técnico / Laboratorio)</strong>
            <span class="small text-muted">Se descuenta 1 hoja automáticamente cada vez que el técnico completa un lote en Laboratorio.</span>
        </div>
        <div class="card-body py-2">
            <div class="row g-2">
                <?php foreach ($resumenTecnicos as $rt): ?>
                <div class="col-md-3 col-sm-6">
                    <div class="border rounded p-2 h-100" style="background: <?= (int)$rt['disponibles'] > 0 ? '#f0fdf4' : '#ffffff' ?>; border-color: <?= (int)$rt['disponibles'] > 0 ? '#86efac' : '#e2e8f0' ?> !important;">
                        <div class="fw-bold text-truncate" style="font-size:13px; color:#0f172a;"><?= htmlspecialchars((string)$rt['nombre']) ?></div>
                        <div class="small mt-1">
                            <span class="badge bg-<?= (int)$rt['disponibles'] > 0 ? 'success' : 'secondary' ?>"><?= (int)$rt['disponibles'] ?> disponibles</span>
                            <span class="badge bg-light text-dark border"><?= (int)$rt['utilizadas'] ?> usadas</span>
                            <?php if (!empty($rt['proximo_numero'])): ?>
                                <span class="badge bg-primary-subtle text-primary border">Próx. #<?= (int)$rt['proximo_numero'] ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Tabla de Trazabilidad -->
    <div class="card border shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0" style="font-size:12.5px;">
                <thead class="table-light">
                    <tr>
                        <th>Formato</th>
                        <th>Consecutivo</th>
                        <th>Estado</th>
                        <th>Custodia / Técnico</th>
                        <th>O/S · RT-FM-13 · Muestra MS</th>
                        <th>Fechas</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($hojas as $h): ?>
                    <tr>
                        <td class="fw-bold"><?= htmlspecialchars($h['codigo_formato']) ?></td>
                        <td style="font-family:monospace;font-weight:700;">#<?= (int)$h['numero'] ?></td>
                        <td><span class="badge bg-<?= $h['estado'] === 'disponible' ? 'success' : ($h['estado'] === 'asignada' ? 'primary' : ($h['estado'] === 'utilizada' ? 'secondary' : 'danger')) ?>"><?= ucfirst($h['estado']) ?></span></td>
                        <td><?= htmlspecialchars($h['tecnico_nombre']) ?><br><small class="text-muted"><?= htmlspecialchars($h['bodega_nombre']) ?></small></td>
                        <td>
                            <?= htmlspecialchars($h['codigo_os'] ?: '-') ?>
                            <?= !empty($h['rtfm13_numero']) ? (' · RT-FM-13 #' . htmlspecialchars($h['rtfm13_numero'])) : '' ?>
                            <?= !empty($h['codigo_muestra']) ? (' · <code>' . htmlspecialchars($h['codigo_muestra']) . '</code>') : '' ?>
                        </td>
                        <td class="small text-muted">
                            <?= !empty($h['fecha_asignacion']) ? ('Asig: ' . date('d/m/Y', strtotime($h['fecha_asignacion']))) : '' ?>
                            <?= !empty($h['fecha_uso']) ? ('<br>Uso: ' . date('d/m/Y', strtotime($h['fecha_uso']))) : '' ?>
                        </td>
                        <td class="text-end" style="white-space:nowrap;">
                            <?php if ($h['estado'] === 'asignada'): ?>
                            <form method="POST" action="/Cycsa/publico/hojas-campo/devolver" class="d-inline">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
                                <input type="hidden" name="id_hoja_campo" value="<?= (int)$h['id'] ?>">
                                <button type="submit" class="btn btn-outline-secondary btn-sm">Devolver a Bodega</button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Ingresar Talonario -->
<div class="modal fade" id="modalIngresarTalonario" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" method="POST" action="/Cycsa/publico/hojas-campo/ingresar-talonario">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
            <div class="modal-header"><h5 class="modal-title">Ingresar Talonario de Hojas de Campo</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-2"><label class="form-label fw-bold">Código de Formato *</label><input name="codigo_formato" class="form-control" placeholder="Ej. CYCSA-RT-FM-55" required></div>
                <div class="row g-2 mb-2">
                    <div class="col-6"><label class="form-label fw-bold">Consecutivo Inicio *</label><input type="number" name="numero_inicio" class="form-control" min="1" required></div>
                    <div class="col-6"><label class="form-label fw-bold">Consecutivo Fin *</label><input type="number" name="numero_fin" class="form-control" min="1" required></div>
                </div>
                <div class="mb-2"><label class="form-label">Bodega de Custodia</label><select name="id_bodega" class="form-select"><?php foreach ($bodegas as $b): ?><option value="<?= (int)$b['id'] ?>"><?= htmlspecialchars($b['nombre']) ?></option><?php endforeach; ?></select></div>
                <div class="mb-2"><label class="form-label">Observaciones</label><input name="observaciones" class="form-control"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-primary">Ingresar Talonario</button></div>
        </form>
    </div>
</div>

<!-- Modal Asignar Rango -->
<div class="modal fade" id="modalAsignarRango" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" method="POST" action="/Cycsa/publico/hojas-campo/asignar-rango">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
            <div class="modal-header"><h5 class="modal-title">Asignar Rango de Hojas a Técnico</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-2"><label class="form-label fw-bold">Código de Formato *</label><input name="codigo_formato" class="form-control" placeholder="Ej. CYCSA-RT-FM-55" required></div>
                <div class="row g-2 mb-2">
                    <div class="col-6"><label class="form-label fw-bold">Desde *</label><input type="number" name="numero_inicio" class="form-control" min="1" required></div>
                    <div class="col-6"><label class="form-label fw-bold">Hasta *</label><input type="number" name="numero_fin" class="form-control" min="1" required></div>
                </div>
                <div class="mb-2"><label class="form-label fw-bold">Técnico *</label><select name="id_tecnico" class="form-select" required><option value="">Seleccione...</option><?php foreach ($tecnicos as $t): ?><option value="<?= (int)$t['id'] ?>"><?= htmlspecialchars($t['nombre']) ?></option><?php endforeach; ?></select></div>
                <div class="mb-2"><label class="form-label">Orden de Servicio (opcional)</label><select name="id_os" class="form-select"><option value="">— Sin O/S fija —</option><?php foreach ($ordenes as $o): ?><option value="<?= (int)$o['id'] ?>"><?= htmlspecialchars($o['codigo_os'] . ' · ' . $o['nombre_proyecto']) ?></option><?php endforeach; ?></select></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-primary">Asignar Rango</button></div>
        </form>
    </div>
</div>
