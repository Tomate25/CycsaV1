<?php
/**
 * Migración 047: Formatos acreditados oficiales PJLA (# 134013)
 * - Inserta de forma idempotente los 3 formatos acreditados dedicados faltantes:
 *   1) Gravedad Específica y Absorción de Agregado Fino (CYCSA-PE-02 / ASTM C128-25)
 *   2) Gravedad Específica y Absorción de Agregado Grueso (CYCSA-PE-02 / ASTM C127-25)
 *   3) Proctor Modificado (CYCSA-PE-18 / ASTM D1557-12)
 * - Marca `es_acreditado` en `formatos_ensayos.configuracion_json` para todos los formatos.
 * - Corrige vínculos `productos.formato_id` para los ensayos acreditados correspondientes.
 */

if (!function_exists('ejecutarMigracion047')) {
    function ejecutarMigracion047(PDO $db): void {
        try {
            $stmtTabla = $db->query("SHOW TABLES LIKE 'formatos_ensayos'");
            if (!$stmtTabla || !$stmtTabla->fetch(PDO::FETCH_NUM)) {
                return;
            }

            $rutaSchema = dirname(__DIR__) . '/ensayos/formatos_schema.json';
            $schemas = is_file($rutaSchema) ? (json_decode((string)file_get_contents($rutaSchema), true) ?: []) : [];

            $nuevosFormatos = [
                'formato_ge_absorcion_agregado_fino.md' => [
                    'nombre' => 'Gravedad Específica y Absorción de Agregado Fino (ASTM C128)',
                    'codigo_formato' => 'CYCSA-RT-FM-22 G V1R2',
                    'procedimientos' => 'CYCSA-PE-02',
                ],
                'formato_ge_absorcion_agregado_grueso.md' => [
                    'nombre' => 'Gravedad Específica y Absorción de Agregado Grueso (ASTM C127)',
                    'codigo_formato' => 'CYCSA-RT-FM-22 G V1R2',
                    'procedimientos' => 'CYCSA-PE-02',
                ],
                'proctor_modificado.md' => [
                    'nombre' => 'Proctor Modificado (ASTM D1557)',
                    'codigo_formato' => 'CYCSA-RT-FM-22 C V1R2',
                    'procedimientos' => 'CYCSA-PE-13,CYCSA-PE-18',
                ],
            ];

            $stmtExiste = $db->prepare('SELECT id FROM formatos_ensayos WHERE archivo_markdown = :arch LIMIT 1');
            $stmtInsert = $db->prepare(
                'INSERT INTO formatos_ensayos (nombre, codigo_formato, procedimientos, archivo_markdown, configuracion_json, version_formato, fecha_creacion, fecha_actualizacion)
                 VALUES (:nombre, :codigo, :proc, :arch, :json, :ver, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)'
            );

            foreach ($nuevosFormatos as $arch => $meta) {
                $stmtExiste->execute(['arch' => $arch]);
                if (!$stmtExiste->fetchColumn()) {
                    $cfg = $schemas[$arch] ?? [
                        'codigo_formato' => $meta['codigo_formato'],
                        'version_documento' => 'V1R2',
                        'titulo_informe' => 'INFORME DE ENSAYO',
                        'ensayo_titulo' => $meta['nombre'],
                        'es_acreditado' => true,
                    ];
                    $cfg['es_acreditado'] = true;
                    $stmtInsert->execute([
                        'nombre' => $meta['nombre'],
                        'codigo' => $meta['codigo_formato'],
                        'proc' => $meta['procedimientos'],
                        'arch' => $arch,
                        'json' => json_encode($cfg, JSON_UNESCAPED_UNICODE),
                        'ver' => 'V1R2',
                    ]);
                }
            }

            $acreditados = [
                'compactacion_densimetro_nuclear.md',
                'compactación_densimetro_nuclear.md',
                'formato_de_granulometria_de_suelo.md',
                'formato_de_resistencia_de_a_la_flexion.md',
                'formato_de_resistencia_de_a_la_flexión.md',
                'formato_de_resistencia_de_bloques.md',
                'formato_de_reveniemiento_y_temperatura.md',
                'formato_ge_absorcion_agregado_fino.md',
                'formato_ge_absorcion_agregado_grueso.md',
                'granulomnetria_de_agregados.md',
                'proctor_estandar.md',
                'proctor_modificado.md',
                'resistencia_de_adoquines.md',
                'resistencia_de_concreto.md',
            ];

            $rows = $db->query('SELECT id, archivo_markdown, configuracion_json FROM formatos_ensayos')->fetchAll(PDO::FETCH_ASSOC);
            $stmtUpd = $db->prepare('UPDATE formatos_ensayos SET configuracion_json = :json WHERE id = :id');
            foreach ($rows as $row) {
                $dec = json_decode((string)($row['configuracion_json'] ?? ''), true);
                if (!is_array($dec)) {
                    $dec = [];
                }
                $arch = (string)($row['archivo_markdown'] ?? '');
                $esAcred = in_array($arch, $acreditados, true);
                if (!array_key_exists('es_acreditado', $dec) || ($esAcred && empty($dec['es_acreditado']))) {
                    $dec['es_acreditado'] = $esAcred;
                    $stmtUpd->execute([
                        'json' => json_encode($dec, JSON_UNESCAPED_UNICODE),
                        'id' => (int)$row['id'],
                    ]);
                }
            }

            // Corregir vínculos productos.formato_id únicamente si apuntaban al formato erróneo por defecto (21) o compartido (15)
            $mapId = [];
            foreach ($db->query('SELECT id, archivo_markdown FROM formatos_ensayos')->fetchAll(PDO::FETCH_ASSOC) as $fRow) {
                $mapId[(string)$fRow['archivo_markdown']] = (int)$fRow['id'];
            }

            if (!empty($mapId['formato_ge_absorcion_agregado_grueso.md'])) {
                $db->prepare("UPDATE productos SET formato_id = :fid WHERE id IN (2, 4) AND codigo_agn LIKE '%CYCSA-PE-02%' AND (formato_id IS NULL OR formato_id = 21)")
                   ->execute(['fid' => $mapId['formato_ge_absorcion_agregado_grueso.md']]);
            }
            if (!empty($mapId['formato_ge_absorcion_agregado_fino.md'])) {
                $db->prepare("UPDATE productos SET formato_id = :fid WHERE id IN (3, 5) AND codigo_agn LIKE '%CYCSA-PE-02%' AND (formato_id IS NULL OR formato_id = 21)")
                   ->execute(['fid' => $mapId['formato_ge_absorcion_agregado_fino.md']]);
            }
            if (!empty($mapId['proctor_modificado.md'])) {
                $db->prepare("UPDATE productos SET formato_id = :fid WHERE id = 23 AND codigo_agn LIKE '%CYCSA-PE-18%' AND (formato_id IS NULL OR formato_id = 15)")
                   ->execute(['fid' => $mapId['proctor_modificado.md']]);
            }
            if (!empty($mapId['formato_de_reveniemiento_y_temperatura.md'])) {
                $db->prepare("UPDATE productos SET formato_id = :fid WHERE id = 30 AND codigo_agn LIKE '%CYCSA-PE-27%' AND (formato_id IS NULL OR formato_id = 21)")
                   ->execute(['fid' => $mapId['formato_de_reveniemiento_y_temperatura.md']]);
            }
            if (!empty($mapId['formato_de_granulometria_de_suelo.md'])) {
                $db->prepare("UPDATE productos SET formato_id = :fid WHERE id = 21 AND codigo_agn LIKE '%CYCSA-PE-17%' AND (formato_id IS NULL OR formato_id = 21)")
                   ->execute(['fid' => $mapId['formato_de_granulometria_de_suelo.md']]);
            }
        } catch (Throwable $e) {
            error_log('Migracion 047 error: ' . $e->getMessage());
        }
    }
}
