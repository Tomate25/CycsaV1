<?php
/**
 * Migración 049: Normalización estricta de acreditación PJLA #134013
 * exclusivamente a los 11 formatos oficialmente acreditados en CYCSA:
 *  1. CYCSA-PE-02 Gravedad Específica y Absorción Agregado Fino   (formato_ge_absorcion_agregado_fino.md)
 *  2. CYCSA-PE-02 Gravedad Específica y Absorción Agregado Grueso (formato_ge_absorcion_agregado_grueso.md)
 *  3. CYCSA-PE-06 Granulometría de Agregados                      (granulomnetria_de_agregados.md)
 *  4. CYCSA-PE-07 Resistencia a Compresión de Cilindros           (resistencia_de_concreto.md)
 *  5. CYCSA-PE-09 Revenimiento y Temperatura                      (formato_de_reveniemiento_y_temperatura.md)
 *  6. CYCSA-PE-16 Granulometría de Suelos                         (formato_de_granulometria_de_suelo.md)
 *  7. CYCSA-PE-18 Proctor Estándar                                (proctor_estandar.md)
 *  8. CYCSA-PE-18 Proctor Modificado                              (proctor_modificado.md)
 *  9. CYCSA-PE-25 Compactación Densímetro Nuclear                 (compactacion_densimetro_nuclear.md)
 * 10. CYCSA-PE-30 Resistencia a la Flexión de Viguetas            (formato_de_resistencia_de_a_la_flexion.md)
 * 11. CYCSA-PE-32 Resistencia de Adoquines                        (resistencia_de_adoquines.md)
 *
 * Idempotente: actualiza `formatos_ensayos.configuracion_json` y `plantillas.incluir_sello_acreditacion`.
 */

function ejecutarMigracion049(PDO $db): array {
    $acreditadosMd = [
        'compactacion_densimetro_nuclear.md',
        'formato_de_granulometria_de_suelo.md',
        'formato_de_resistencia_de_a_la_flexion.md',
        'formato_de_reveniemiento_y_temperatura.md',
        'formato_ge_absorcion_agregado_fino.md',
        'formato_ge_absorcion_agregado_grueso.md',
        'granulomnetria_de_agregados.md',
        'proctor_estandar.md',
        'proctor_modificado.md',
        'resistencia_de_adoquines.md',
        'resistencia_de_concreto.md',
    ];

    $actualizadosFormatos = 0;
    try {
        $stmtFmt = $db->query("SELECT id, archivo_markdown, configuracion_json FROM formatos_ensayos");
        $updFmt = $db->prepare("UPDATE formatos_ensayos SET configuracion_json = :cfg WHERE id = :id");
        foreach ($stmtFmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $md = strtolower(trim((string)($row['archivo_markdown'] ?? '')));
            $esAcred = in_array($md, $acreditadosMd, true);
            $cfg = [];
            if (!empty($row['configuracion_json'])) {
                $dec = json_decode((string)$row['configuracion_json'], true);
                if (is_array($dec)) {
                    $cfg = $dec;
                }
            }
            $prev = array_key_exists('es_acreditado', $cfg) ? (bool)$cfg['es_acreditado'] : null;
            if ($prev !== $esAcred) {
                $cfg['es_acreditado'] = $esAcred;
                $updFmt->execute([
                    'cfg' => json_encode($cfg, JSON_UNESCAPED_UNICODE),
                    'id' => (int)$row['id'],
                ]);
                $actualizadosFormatos++;
            }
        }
    } catch (Throwable $e) {
        error_log('Migracion 049 formatos_ensayos: ' . $e->getMessage());
    }

    // Normalizar `plantillas.incluir_sello_acreditacion` solo para las plantillas de los 11 formatos oficiales
    $codigosPlantillasAcreditadas = [
        'PL-CYCSA-RT-FM-22-1',  // Compactación Densímetro Nuclear
        'PL-CYCSA-RT-FM-22-6',  // Granulometría de Suelo
        'PL-CYCSA-RT-FM-22-9',  // Resistencia a la Flexión
        'PL-CYCSA-RT-FM-22-11', // Revenimiento y Temperatura
        'PL-CYCSA-RT-FM-22-13', // Granulometría de Agregados
        'PL-CYCSA-RT-FM-22-15', // Proctor Estándar
        'PL-CYCSA-RT-FM-22-16', // Resistencia de Adoquines
        'PL-CYCSA-RT-FM-22-17', // Resistencia de Concreto (Cilindros)
        'HC-CYCSA-RT-FM-61',    // Cilindros de concreto
        'HC-CYCSA-RT-FM-38',    // Flexión viguetas
        'HC-CYCSA-RT-FM-63',    // Adoquines
        'HC-CYCSA-RT-FM-27',    // Proctor estándar y modificado
        'HC-CYCSA-RT-FM-25',    // Granulometría
        'HC-CYCSA-RT-FM-35',    // Gravedad específica y absorción fino/grueso
    ];

    $actualizadasPlantillas = 0;
    try {
        $colsPlt = $db->query("SHOW COLUMNS FROM plantillas LIKE 'incluir_sello_acreditacion'")->fetchAll();
        if (!empty($colsPlt)) {
            $ph = implode(',', array_fill(0, count($codigosPlantillasAcreditadas), '?'));
            $stmtOff = $db->prepare("
                UPDATE plantillas
                SET incluir_sello_acreditacion = 0
                WHERE codigo NOT IN ({$ph})
                  AND incluir_sello_acreditacion = 1
            ");
            $stmtOff->execute($codigosPlantillasAcreditadas);
            $actualizadasPlantillas += $stmtOff->rowCount();

            $stmtOn = $db->prepare("
                UPDATE plantillas
                SET incluir_sello_acreditacion = 1,
                    sello_acreditacion_url = 'publico/img/sello_acreditacion_pjla_134013.png'
                WHERE codigo IN ({$ph})
            ");
            $stmtOn->execute($codigosPlantillasAcreditadas);
            $actualizadasPlantillas += $stmtOn->rowCount();
        }
    } catch (Throwable $e) {
        error_log('Migracion 049 plantillas: ' . $e->getMessage());
    }

    // Agregar columnas `es_acreditado` y `acreditacion_productos_json` en `hojas_solicitud`
    // para decidir desde el RT-FM-13 (global o por producto/ensayo) si cada informe sale
    // como Acreditado (1, con sello PJLA #134013) o No Acreditado (0, formato clásico sin logo).
    $colHojaAgregada = false;
    $colMapaProductosAgregada = false;
    try {
        $chkCol = $db->query("SHOW COLUMNS FROM hojas_solicitud LIKE 'es_acreditado'")->fetchAll();
        if (empty($chkCol)) {
            $db->exec("ALTER TABLE hojas_solicitud ADD COLUMN es_acreditado TINYINT(1) NULL DEFAULT NULL COMMENT 'Decisión en RT-FM-13: 1=Acreditado (PJLA), 0=No acreditado, NULL=automático'");
            $colHojaAgregada = true;
        }
        $chkColMapa = $db->query("SHOW COLUMNS FROM hojas_solicitud LIKE 'acreditacion_productos_json'")->fetchAll();
        if (empty($chkColMapa)) {
            $db->exec("ALTER TABLE hojas_solicitud ADD COLUMN acreditacion_productos_json TEXT NULL DEFAULT NULL COMMENT 'Mapa JSON {id_detalle: 1|0} elegido en RT-FM-13 para decidir acreditación PJLA por producto/ensayo'");
            $colMapaProductosAgregada = true;
        }
    } catch (Throwable $e) {
        error_log('Migracion 049 hojas_solicitud acreditacion: ' . $e->getMessage());
    }

    return [
        'formatos_actualizados' => $actualizadosFormatos,
        'plantillas_actualizadas' => $actualizadasPlantillas,
        'hojas_solicitud_es_acreditado' => $colHojaAgregada,
        'hojas_solicitud_acreditacion_productos_json' => $colMapaProductosAgregada,
    ];
}
