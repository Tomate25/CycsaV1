<?php
// Vista para llenar la Hoja de Solicitud de Servicio CYCSA-RT-FM-13 (Premium Design)
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($titulo ?? 'Hoja de Solicitud CYCSA-RT-FM-13', ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="shortcut icon" href="/Cycsa/publico/img/logo.png" type="image/png">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        :root {
            --primary: #103487;
            --primary-hover: #0c2766;
            --primary-light: #e6eefc;
            --secondary: #475569;
            --bg: #f8fafc;
            --card-bg: #ffffff;
            --text-main: #1e293b;
            --text-muted: #64748b;
            --border: #e2e8f0;
            --radius-md: 10px;
            --radius-sm: 6px;
            --cycsa-azul: #103487;
        }

        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--bg);
            color: var(--text-main);
            margin: 0;
            padding: 30px;
        }

        .container {
            max-width: 1000px;
            margin: 0 auto;
        }

        .header-flex {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
        }

        .btn-back {
            text-decoration: none;
            background: #fff;
            border: 1px solid #cbd5e1;
            font-weight: 600;
            color: #475569;
            padding: 10px 18px;
            border-radius: var(--radius-sm);
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 14px;
            transition: all 0.2s;
        }
        .btn-back:hover {
            background: #f1f5f9;
        }

        .form-card {
            background: var(--card-bg);
            border-radius: var(--radius-md);
            border: 1px solid var(--border);
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02), 0 10px 15px -3px rgba(0,0,0,0.03);
            padding: 35px;
            margin-bottom: 30px;
        }

        .section-title {
            font-family: 'Outfit', sans-serif;
            font-size: 16px;
            font-weight: 700;
            color: var(--primary);
            border-bottom: 2px solid var(--primary-light);
            padding-bottom: 8px;
            margin-top: 25px;
            margin-bottom: 18px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .section-title:first-of-type {
            margin-top: 0;
        }

        .grid-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        .grid-3 {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
        }

        .form-group {
            margin-bottom: 16px;
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .form-group > label {
            font-size: 13px;
            font-weight: 600;
            color: #334155;
            min-height: 32px;
            display: flex;
            align-items: flex-end;
            margin-bottom: 2px;
        }

        .form-control {
            padding: 10px 14px;
            border: 1px solid #cbd5e1;
            border-radius: var(--radius-sm);
            font-family: 'Inter', sans-serif;
            font-size: 14px;
            outline: none;
            color: var(--text-main);
            transition: all 0.2s;
        }
        .form-control:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(16, 52, 135, 0.1);
        }

        /* Checkbox grid style */
        .check-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
            gap: 12px;
            margin-bottom: 15px;
        }

        .check-item {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 13.5px;
            color: #334155;
            background: #f8fafc;
            padding: 10px;
            border-radius: 6px;
            border: 1px solid #e2e8f0;
            cursor: pointer;
            user-select: none;
            transition: all 0.2s;
        }
        .check-item:hover {
            border-color: var(--primary);
            background: var(--primary-light);
        }

        .check-item input[type="checkbox"] {
            width: 16px;
            height: 16px;
            cursor: pointer;
        }

        /* Specimen Table */
        .spec-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        .spec-table th {
            background-color: #f1f5f9;
            color: #475569;
            padding: 10px;
            font-size: 12px;
            font-weight: 600;
            text-align: left;
            border: 1px solid var(--border);
        }
        .spec-table td {
            padding: 8px;
            border: 1px solid var(--border);
        }

        .btn-action {
            border: none;
            background: none;
            cursor: pointer;
            padding: 8px 16px;
            border-radius: var(--radius-sm);
            font-size: 13px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s;
            text-decoration: none;
        }
        .btn-primary {
            background-color: var(--primary);
            color: white;
        }
        .btn-primary:hover {
            background-color: var(--primary-hover);
        }
        .btn-secondary {
            background-color: #cbd5e1;
            color: #334155;
        }
        .btn-secondary:hover {
            background-color: #94a3b8;
        }

        .btn-mini {
            padding: 5px 10px;
            font-size: 11px;
        }
    </style>
</head>
<body>

<div class="container">
    <div class="header-flex">
        <div>
            <h2 style="margin: 0; color: #0f172a; font-family: 'Outfit', sans-serif; font-size: 24px; font-weight: 700;">Hoja de Solicitud de Servicio (Ingreso)</h2>
            <p style="color: #64748b; margin-top: 5px; font-size: 14px;">Formulario CYCSA-RT-FM-13 vinculado a la O/S: <strong style="color: var(--primary); font-family: monospace;"><?= htmlspecialchars($os['codigo_os'], ENT_QUOTES, 'UTF-8') ?></strong></p>
        </div>
        <a href="/Cycsa/publico/operaciones" class="btn-back"><i class="fa-solid fa-arrow-left"></i> Volver</a>
    </div>

    <form method="POST" action="/Cycsa/publico/operaciones/guardar-hoja-solicitud">
        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
        <input type="hidden" name="id_os" value="<?= $os['id'] ?>">

        <div class="form-card">
            <!-- 1. METADATOS Y CONTROL INTERNO -->
            <div class="section-title">
                <i class="fa-solid fa-clipboard-check"></i> 1. Metadatos y Control Interno
            </div>
            <div class="grid-2">
                <div class="form-group">
                    <label>Fecha y Hora de Llegada al Laboratorio</label>
                    <input type="datetime-local" name="fecha_hora_llegada_laboratorio" required class="form-control" value="<?= date('Y-m-d\TH:i', strtotime($hoja['fecha_hora_llegada_laboratorio'])) ?>">
                </div>
                <div class="form-group">
                    <label>Código del Documento de Solicitud</label>
                    <input type="text" name="codigo_documento" readonly class="form-control" style="background-color:#f1f5f9; font-weight:700;" value="CYCSA-RT-FM-13">
                </div>
            </div>

            <!-- DATALIST DE TÉCNICOS REGISTRADOS DE CYCSA -->
            <datalist id="lista-tecnicos-cycsa">
                <?php if (!empty($tecnicos)): ?>
                    <?php foreach ($tecnicos as $tec): ?>
                        <option value="<?= htmlspecialchars($tec['nombre'], ENT_QUOTES, 'UTF-8') ?>">Técnico Registrado CYCSA</option>
                    <?php endforeach; ?>
                <?php endif; ?>
            </datalist>

            <!-- 2. DATOS DEL CLIENTE -->
            <div class="section-title">
                <i class="fa-solid fa-user-tie"></i> 1. Empresa o Cliente que Solicita el Servicio
            </div>

            <div style="background-color: #eff6ff; border: 1px solid #bfdbfe; color: #1e40af; padding: 10px 14px; border-radius: 6px; font-size: 12.5px; font-weight: 500; margin-bottom: 15px; display: flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-wand-magic-sparkles"></i>
                <span><strong>DATOS DE CLIENTE AUTOCAPTURADOS:</strong> Nombre, dirección, teléfono y correo precargados desde la Orden de Servicio. Los campos de técnicos permiten seleccionar de nuestro personal registrado en CYCSA.</span>
            </div>

            <div class="grid-2">
                <div class="form-group">
                    <label>Nombre de la Empresa o Cliente</label>
                    <input type="text" name="nombre_empresa_o_cliente" required class="form-control" value="<?= htmlspecialchars($hoja['nombre_empresa_o_cliente'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="form-group">
                    <label>Dirección del Proyecto / Obra</label>
                    <input type="text" name="direccion_proyecto" required class="form-control" value="<?= htmlspecialchars($hoja['direccion_proyecto'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                </div>
            </div>
            <div class="grid-3">
                <div class="form-group">
                    <label>Teléfono de Contacto</label>
                    <input type="text" name="telefono" required class="form-control" value="<?= htmlspecialchars($hoja['telefono'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="form-group">
                    <label>Correo Electrónico para Informes</label>
                    <input type="email" name="correo_electronico" required class="form-control" placeholder="cliente@correo.com" value="<?= htmlspecialchars($hoja['correo_electronico'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="form-group">
                    <label>Nombre de la Persona quien trae la muestra</label>
                    <input type="text" name="nombre_persona_entrega_muestra" list="lista-tecnicos-cycsa" required class="form-control" placeholder="Seleccione técnico o escriba nombre del cliente" value="<?= htmlspecialchars($hoja['nombre_persona_entrega_muestra'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                </div>
            </div>

            <!-- 3. DATOS DE LA MUESTRA -->
            <div class="section-title">
                <i class="fa-solid fa-flask-vial"></i> 1. Datos de la Muestra (Sección 1.1)
            </div>
            <div class="form-group">
                <label style="margin-bottom: 5px;">Naturaleza de la Muestra</label>
                <?php $naturalezas = explode(',', $hoja['naturaleza_muestra'] ?? ''); ?>
                <div class="check-grid">
                    <?php foreach (['Concreto', 'Bloques', 'Suelo', 'Adoquines', 'Agregados', 'Otros materiales'] as $nat): ?>
                        <label class="check-item">
                            <input type="checkbox" name="naturaleza_muestra[]" value="<?= $nat ?>" <?= in_array($nat, $naturalezas) ? 'checked' : '' ?>>
                            <?= $nat ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="grid-3">
                <div class="form-group">
                    <label>Procedencia/ Punto de muestreo</label>
                    <input type="text" name="procedencia_punto_muestreo" required class="form-control" placeholder="Ej: Eje A-1" value="<?= htmlspecialchars($hoja['procedencia_punto_muestreo'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="form-group">
                    <label>Persona quien tomó la muestra (Técnico CYCSA o Cliente)</label>
                    <input type="text" name="nombre_persona_toma_muestra" list="lista-tecnicos-cycsa" required class="form-control" placeholder="Seleccione técnico o escriba nombre" value="<?= htmlspecialchars($hoja['nombre_persona_toma_muestra'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="form-group">
                    <label>1.2 Fecha y hora en que se tomó la muestra</label>
                    <input type="datetime-local" name="fecha_hora_toma_muestra" required class="form-control" value="<?= !empty($hoja['fecha_hora_toma_muestra']) ? date('Y-m-d\TH:i', strtotime($hoja['fecha_hora_toma_muestra'])) : '' ?>">
                </div>
            </div>

            <div class="form-group" style="margin-top: 15px;">
                <label style="font-weight: 700; color: #0f172a;"><i class="fa-solid fa-clipboard-check"></i> Condición de Muestreo y Datos (Normativo Paso 7)</label>
                <select name="condicion_muestreo_datos" class="form-control" style="background: #ffffff;">
                    <option value="Muestra tomada y entregada por el cliente" <?= ($hoja['condicion_muestreo_datos'] ?? '') === 'Muestra tomada y entregada por el cliente' ? 'selected' : '' ?>>Muestra tomada y entregada por el cliente</option>
                    <option value="Muestra tomada por el cliente y trasladada por CYCSA" <?= ($hoja['condicion_muestreo_datos'] ?? '') === 'Muestra tomada por el cliente y trasladada por CYCSA' ? 'selected' : '' ?>>Muestra tomada por el cliente y trasladada por CYCSA</option>
                    <option value="Datos proporcionados por el cliente" <?= ($hoja['condicion_muestreo_datos'] ?? '') === 'Datos proporcionados por el cliente' ? 'selected' : '' ?>>Datos proporcionados por el cliente</option>
                    <option value="Datos obtenidos por CYCSA durante el muestreo o la actividad de campo" <?= ($hoja['condicion_muestreo_datos'] ?? '') === 'Datos obtenidos por CYCSA durante el muestreo o la actividad de campo' ? 'selected' : '' ?>>Datos obtenidos por CYCSA durante el muestreo o la actividad de campo</option>
                </select>
            </div>

            <!-- 4. IDENTIFICACIÓN PROPIA DE LA MUESTRA (TABLA DINÁMICA) -->
            <div class="section-title" style="display:flex; justify-content:space-between; align-items:center;">
                <span><i class="fa-solid fa-list-ol"></i> 2. Identificaciones Propias de la Muestra</span>
                <button type="button" class="btn-action btn-secondary btn-mini" onclick="agregarFilaMuestra()"><i class="fa-solid fa-plus"></i> Agregar Muestra</button>
            </div>
            
            <table class="spec-table" id="tabla-muestras-dinamica">
                <thead>
                    <tr>
                        <th style="width: 30%;">Nombre de la muestra</th>
                        <th style="width: 40%;">Descripción</th>
                        <th style="width: 25%;">Informaciones importantes</th>
                        <th style="width: 5%; text-align: center;"></th>
                    </tr>
                </thead>
                <tbody id="tbody-muestras-dinamica">
                    <!-- Filas dinámicas -->
                    <?php
                    $identMuestras = json_decode($hoja['muestras_json'] ?? '[]', true) ?: [];
                    $prefijo = $prefijoMuestraOS ?? determinarPrefijoMuestraOS($os);
                    $esCampo = ($prefijo === 'MC');
                    if (empty($identMuestras)) {
                        $cantMuestras = max(1, (int)($os['cantidad_muestras_est'] ?? 1));
                        $anio2Dig = substr((string)$anioActual, -2);
                        for ($i = 0; $i < $cantMuestras; $i++) {
                            $nombreDefecto = $prefijo . '-' . sprintf("%04d", $siguienteConsecutivo) . '-' . $anio2Dig;
                            $identMuestras[] = [
                                'nombre_muestra' => $nombreDefecto, 
                                'descripcion' => $esCampo ? 'Muestra tomada en campo' : 'Muestra entregada en laboratorio', 
                                'info_importante' => $esCampo ? (!empty($hoja['procedencia_punto_muestreo']) ? 'Ubicación: ' . $hoja['procedencia_punto_muestreo'] : 'Muestreo en Obra') : 'Recepción Lab Central'
                            ];
                            $siguienteConsecutivo++;
                        }
                    }
                    foreach ($identMuestras as $idx => $m):
                    ?>
                    <tr>
                        <td><input type="text" name="m_nombre[]" readonly class="form-control" style="width:100%; box-sizing:border-box; background:#f1f5f9; cursor:not-allowed;" value="<?= htmlspecialchars($m['nombre_muestra'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></td>
                        <td><input type="text" name="m_desc[]" required class="form-control" style="width:100%; box-sizing:border-box;" value="<?= htmlspecialchars($m['descripcion'] ?: 'Cilindros de concreto', ENT_QUOTES, 'UTF-8') ?>"></td>
                        <td><input type="text" name="m_info[]" class="form-control" style="width:100%; box-sizing:border-box;" value="<?= htmlspecialchars($m['info_importante'] ?: 'Estándar', ENT_QUOTES, 'UTF-8') ?>"></td>
                        <td style="text-align: center;"><button type="button" class="btn-action btn-secondary btn-mini" style="background:#fee2e2; color:#b91c1c; border-color:#fecaca;" onclick="eliminarFilaMuestra(this)"><i class="fa-solid fa-trash"></i></button></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <!-- 5. PARÁMETROS SOLICITADOS -->
            <div class="section-title">
                <i class="fa-solid fa-vials"></i> 3. Parámetros Solicitados
            </div>
            
            <h5 style="margin: 0 0 10px 0; font-family:'Outfit'; font-size:14px; color:var(--cycsa-azul);">3.1 Muestra de Concreto, Adoquines, Bloques</h5>
            <div class="check-grid">
                <label class="check-item">
                    <input type="checkbox" name="req_resistencia_concreto" value="1" <?= $hoja['req_resistencia_concreto'] ? 'checked' : '' ?>>
                    Resistencia de conc
                </label>
                <label class="check-item">
                    <input type="checkbox" name="req_resistencia_adoquin" value="1" <?= $hoja['req_resistencia_adoquin'] ? 'checked' : '' ?>>
                    Resistencia de adoquin
                </label>
                <label class="check-item">
                    <input type="checkbox" name="req_resistencia_bloques" value="1" <?= $hoja['req_resistencia_bloques'] ? 'checked' : '' ?>>
                    Resistencia bloques
                </label>
            </div>
            <div class="form-group" style="margin-top: 10px;">
                <label>Otros (Especificar)</label>
                <input type="text" name="req_otros_concreto" class="form-control" placeholder="Especifique otros ensayos de concreto..." value="<?= htmlspecialchars($hoja['req_otros_concreto'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
            </div>

            <h5 style="margin: 20px 0 10px 0; font-family:'Outfit'; font-size:14px; color:var(--cycsa-azul);">3.2 Muestras de Suelo</h5>
            <div class="check-grid">
                <label class="check-item">
                    <input type="checkbox" name="req_granulometria" value="1" <?= $hoja['req_granulometria'] ? 'checked' : '' ?>>
                    Granulometría
                </label>
                <label class="check-item">
                    <input type="checkbox" name="req_limites_atterberg" value="1" <?= $hoja['req_limites_atterberg'] ? 'checked' : '' ?>>
                    Límites de atterberg
                </label>
                <label class="check-item">
                    <input type="checkbox" name="req_humedad" value="1" <?= $hoja['req_humedad'] ? 'checked' : '' ?>>
                    Humedad
                </label>
                <label class="check-item">
                    <input type="checkbox" name="req_resistencia_corte" value="1" <?= $hoja['req_resistencia_corte'] ? 'checked' : '' ?>>
                    Resistencia al corte
                </label>
                <label class="check-item">
                    <input type="checkbox" name="req_clasificacion_sucs_hr" value="1" <?= $hoja['req_clasificacion_sucs_hr'] ? 'checked' : '' ?>>
                    Clasificación SUCS/HR
                </label>
                <label class="check-item">
                    <input type="checkbox" name="req_proctor_sm" value="1" <?= $hoja['req_proctor_sm'] ? 'checked' : '' ?>>
                    PROCTOR S/M
                </label>
                <label class="check-item">
                    <input type="checkbox" name="req_infiltracion" value="1" <?= $hoja['req_infiltracion'] ? 'checked' : '' ?>>
                    Infiltración
                </label>
                <label class="check-item">
                    <input type="checkbox" name="req_cbr" value="1" <?= $hoja['req_cbr'] ? 'checked' : '' ?>>
                    CBR
                </label>
                <label class="check-item">
                    <input type="checkbox" name="req_densidad" value="1" <?= $hoja['req_densidad'] ? 'checked' : '' ?>>
                    Densidad
                </label>
            </div>
            <div class="form-group" style="margin-top: 10px;">
                <label>Otros (Especificar)</label>
                <input type="text" name="req_otros_suelo" class="form-control" placeholder="Especifique otros ensayos de suelos..." value="<?= htmlspecialchars($hoja['req_otros_suelo'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
            </div>

            <h5 style="margin: 20px 0 10px 0; font-family:'Outfit'; font-size:14px; color:var(--cycsa-azul);">3.3 Otros Materiales</h5>
            <div class="check-grid">
                <label class="check-item">
                    <input type="checkbox" name="req_otros_materiales" value="1" <?= $hoja['req_otros_materiales'] ? 'checked' : '' ?>>
                    Otro
                </label>
            </div>
            <div class="form-group" style="margin-top: 10px;">
                <label>Si seleccionó la casilla otros, favor decir qué análisis necesita</label>
                <textarea name="descripcion_otros_analisis" class="form-control" rows="2" placeholder="Detalle los análisis solicitados..."><?= htmlspecialchars($hoja['descripcion_otros_analisis'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
            </div>

            <!-- 6. CIERRE, OBSERVACIONES Y FIRMAS -->
            <div class="section-title">
                <i class="fa-solid fa-signature"></i> Campos Finales / Pie de página
            </div>

            <div class="form-group">
                <label>Análisis adicionales</label>
                <textarea name="analisis_adicionales" class="form-control" rows="2" placeholder="Ej: Ensayos especiales solicitados..."><?= htmlspecialchars($hoja['analisis_adicionales'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
            </div>

            <div class="form-group">
                <label>Observaciones</label>
                <textarea name="observaciones" class="form-control" rows="2" placeholder="Observaciones generales..."><?= htmlspecialchars($hoja['observaciones'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
            </div>
            
            <div class="grid-3" style="margin-top: 15px;">
                <div class="form-group">
                    <label>PERSONA DE CYCSA QUIEN RECIBE LA MUESTRA</label>
                    <input type="text" name="nombre_recibe_cycsa" list="lista-tecnicos-cycsa" required class="form-control" placeholder="Seleccione técnico receptor o escriba nombre" value="<?= htmlspecialchars($hoja['nombre_recibe_cycsa'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="form-group">
                    <label>&nbsp;</label>
                    <div style="display:flex; align-items:center; height:42px; box-sizing:border-box; width:100%;">
                        <label class="check-item" style="margin:0; width:100%; box-sizing:border-box;">
                            <input type="checkbox" name="firma_recibe_cycsa" value="1" <?= $hoja['firma_recibe_cycsa'] ? 'checked' : '' ?>>
                            ¿Firma Digitalizada Receptor?
                        </label>
                    </div>
                </div>
                <div class="form-group">
                    <label>&nbsp;</label>
                    <div style="display:flex; align-items:center; height:42px; box-sizing:border-box; width:100%;">
                        <label class="check-item" style="margin:0; width:100%; box-sizing:border-box;">
                            <input type="checkbox" name="firma_cliente" value="1" <?= $hoja['firma_cliente'] ? 'checked' : '' ?>>
                            ¿Firma Digitalizada Cliente?
                        </label>
                    </div>
                </div>
            </div>

            <?php
                $esAcredFormGlobal = (isset($hoja['es_acreditado']) && (int)$hoja['es_acreditado'] === 1);
                $mapaAcredForm = [];
                if (!empty($hoja['acreditacion_productos_json'])) {
                    $decAcredF = json_decode((string)$hoja['acreditacion_productos_json'], true);
                    if (is_array($decAcredF)) {
                        $mapaAcredForm = $decAcredF;
                    }
                }
                $detallesFormAcred = isset($detalles) && is_array($detalles) ? $detalles : [];
            ?>
            <div style="margin-top:14px; padding:12px 14px; background:#f8fafc; border:1px solid #cbd5e1; border-left:4px solid #1F3864; border-radius:8px;">
                <div style="font-size:12.5px; font-weight:700; color:#1F3864; margin-bottom:4px;">
                    <i class="fa-solid fa-certificate"></i> Acreditación PJLA #134013 por Producto / Ensayo (CYCSA-RT-FM-22)
                </div>
                <div style="font-size:11.5px; color:#475569; margin-bottom:9px;">
                    Marque cuáles ensayos salen con el <strong>formato oficial acreditado (con sello PJLA)</strong> y cuáles con el <strong>formato clásico sin logo</strong>.
                </div>
                <?php if (!empty($detallesFormAcred)): ?>
                    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(260px, 1fr)); gap:8px;">
                        <?php foreach ($detallesFormAcred as $detA):
                            $idDetA = (int)($detA['id'] ?? 0);
                            if ($idDetA <= 0) continue;
                            $nomDetA = (string)($detA['descripcion_ensayo'] ?? ($detA['nombre_comercial'] ?? ('Ensayo #' . $idDetA)));
                            $checkedDetA = array_key_exists((string)$idDetA, $mapaAcredForm)
                                ? ((int)$mapaAcredForm[(string)$idDetA] === 1)
                                : $esAcredFormGlobal;
                            $esAcredAlcance = function_exists('esEnsayoAcreditadoPorDefecto') ? esEnsayoAcreditadoPorDefecto($detA, []) : false;
                        ?>
                            <label style="display:flex; align-items:flex-start; gap:8px; padding:8px 10px; background:#fff; border:1.5px solid <?= $checkedDetA ? '#16a34a' : '#cbd5e1' ?>; border-radius:6px; cursor:pointer; margin:0;">
                                <input type="hidden" name="acreditacion_producto[<?= $idDetA ?>]" value="0">
                                <input type="checkbox" name="acreditacion_producto[<?= $idDetA ?>]" value="1" <?= $checkedDetA ? 'checked' : '' ?> style="margin-top:3px; width:16px; height:16px; accent-color:#15803d;">
                                <span>
                                    <strong style="font-size:12px; color:#0f172a; display:block;"><?= htmlspecialchars($nomDetA, ENT_QUOTES, 'UTF-8') ?></strong>
                                    <small style="color:<?= $checkedDetA ? '#166534' : '#475569' ?>; font-weight:600;"><?= $checkedDetA ? 'Acreditado · Con sello PJLA' : 'No acreditado · Formato clásico sin logo' ?></small>
                                    <?php if ($esAcredAlcance): ?>
                                        <span style="display:inline-block; margin-left:4px; font-size:10px; font-weight:600; padding:1px 6px; border-radius:999px; background:#eff6ff; color:#1d4ed8;">Alcance PJLA</span>
                                    <?php endif; ?>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                        <label style="display:flex; align-items:flex-start; gap:8px; padding:8px 10px; background:#fff; border:1px solid #cbd5e1; border-radius:6px; cursor:pointer;">
                            <input type="radio" name="es_acreditado" value="1" <?= $esAcredFormGlobal ? 'checked' : '' ?> style="margin-top:3px;">
                            <span><strong style="font-size:12.5px; color:#166534;">Acreditado (PJLA #134013)</strong><br><small style="color:#475569;">Formato oficial acreditado con sello PJLA.</small></span>
                        </label>
                        <label style="display:flex; align-items:flex-start; gap:8px; padding:8px 10px; background:#fff; border:1px solid #cbd5e1; border-radius:6px; cursor:pointer;">
                            <input type="radio" name="es_acreditado" value="0" <?= !$esAcredFormGlobal ? 'checked' : '' ?> style="margin-top:3px;">
                            <span><strong style="font-size:12.5px; color:#1e293b;">No Acreditado</strong><br><small style="color:#475569;">Formato estándar anterior sin sello PJLA.</small></span>
                        </label>
                    </div>
                <?php endif; ?>
            </div>

            <?php $incFirmaAdForm = !empty($hoja['incluir_firma_adicional']); ?>
            <div style="margin-top:14px; padding:12px 14px; background:#f8fafc; border:1px solid #cbd5e1; border-radius:8px;">
                <input type="hidden" name="incluir_firma_adicional" id="hs_form_incluir_firma_adicional" value="<?= $incFirmaAdForm ? '1' : '0' ?>">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
                    <div style="font-size:12.5px; color:#334155;">
                        <strong><i class="fa-solid fa-pen-nib"></i> Firma adicional en el informe oficial</strong>
                        <div style="font-size:11.5px; color:#64748b;">Al activarla, se agregará un espacio de firma abajo a la izquierda al imprimir/PDF.</div>
                    </div>
                    <button type="button" id="btn_toggle_firma_adicional_form" onclick="(function(){var h=document.getElementById('hs_form_incluir_firma_adicional'),p=document.getElementById('panel_firma_adicional_form'),b=document.getElementById('btn_toggle_firma_adicional_form'),on=h.value!=='1';h.value=on?'1':'0';p.style.display=on?'grid':'none';b.textContent=on?'Firma adicional activa (quitar)':'+ Agregar espacio de firma';})()" style="padding:6px 12px; border-radius:6px; border:1px solid #103487; background:<?= $incFirmaAdForm ? '#103487' : '#fff' ?>; color:<?= $incFirmaAdForm ? '#fff' : '#103487' ?>; font-weight:600; cursor:pointer; font-size:12.5px;">
                        <?= $incFirmaAdForm ? 'Firma adicional activa (quitar)' : '+ Agregar espacio de firma' ?>
                    </button>
                </div>
                <div id="panel_firma_adicional_form" style="display:<?= $incFirmaAdForm ? 'grid' : 'none' ?>; grid-template-columns:1fr 1fr; gap:12px; margin-top:10px; padding-top:10px; border-top:1px dashed #cbd5e1;">
                    <div class="form-group">
                        <label>Nombre firmante adicional (abajo izquierda)</label>
                        <input type="text" name="firma_adicional_nombre" class="form-control" value="<?= htmlspecialchars((string)($hoja['firma_adicional_nombre'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="Opcional — dejar vacío para línea en blanco">
                    </div>
                    <div class="form-group">
                        <label>Cargo / Etiqueta de la firma adicional</label>
                        <input type="text" name="firma_adicional_cargo" class="form-control" value="<?= htmlspecialchars((string)($hoja['firma_adicional_cargo'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="Ej. Revisado por / Supervisor de Obra">
                    </div>
                </div>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 15px; margin-top: 30px;">
                <a href="/Cycsa/publico/operaciones" class="btn-back" style="padding: 12px 24px;">Cancelar</a>
                <button type="submit" class="btn-action btn-primary" style="padding: 12px 28px;"><i class="fa-solid fa-save"></i> Registrar y Generar CYCSA-RT-FM-13</button>
            </div>
        </div>
    </form>
</div>

<script>
    let siguienteConsecutivoMuestra = <?= (int)$siguienteConsecutivo ?>;
    const anioActualMuestra = <?= (int)$anioActual ?>;
    const anioActual2Dig = '<?= substr((string)$anioActual, -2) ?>';
    const prefijoMuestraActual = '<?= $prefijo ?>';

    function agregarFilaMuestra() {
        const tbody = document.getElementById('tbody-muestras-dinamica');
        const tr = document.createElement('tr');
        const nextCode = prefijoMuestraActual + '-' + String(siguienteConsecutivoMuestra).padStart(4, '0') + '-' + anioActual2Dig;
        siguienteConsecutivoMuestra++;
        const defaultDesc = (prefijoMuestraActual === 'MC') ? 'Muestra tomada en campo' : 'Muestra entregada en laboratorio';
        const defaultInfo = (prefijoMuestraActual === 'MC') ? 'Muestreo en Obra' : 'Recepción Lab Central';

        tr.innerHTML = `
            <td><input type="text" name="m_nombre[]" readonly class="form-control" style="width:100%; box-sizing:border-box; background:#f1f5f9; cursor:not-allowed;" value="${nextCode}"></td>
            <td><input type="text" name="m_desc[]" required class="form-control" style="width:100%; box-sizing:border-box;" value="${defaultDesc}"></td>
            <td><input type="text" name="m_info[]" class="form-control" style="width:100%; box-sizing:border-box;" value="${defaultInfo}"></td>
            <td style="text-align: center;"><button type="button" class="btn-action btn-secondary btn-mini" style="background:#fee2e2; color:#b91c1c; border-color:#fecaca;" onclick="eliminarFilaMuestra(this)"><i class="fa-solid fa-trash"></i></button></td>
        `;
        tbody.appendChild(tr);
    }

    function eliminarFilaMuestra(btn) {
        const tbody = document.getElementById('tbody-muestras-dinamica');
        if (tbody.children.length > 1) {
            btn.closest('tr').remove();
        } else {
            alert('Debe registrar al menos un espécimen en la tabla de identificación.');
        }
    }
</script>

</body>
</html>
