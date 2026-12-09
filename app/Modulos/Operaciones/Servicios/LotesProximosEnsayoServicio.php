<?php

namespace Cycsa\Modulos\Operaciones\Servicios;

use PDO;

/**
 * Servicio centralizado para determinar las muestras próximas a ensayar según
 * los días (Edad en Días / Fecha de Fabricación / Fecha de Ensayo) capturados
 * por Recepción, agruparlas en lotes individuales y alimentar tanto el módulo
 * de Operaciones (Visualizaciones), el Portal de Laboratorio y la impresión
 * individual de CYCSA-RT-FM-60.
 */
class LotesProximosEnsayoServicio {

    public const PERIODOS_DEFECTO = [7, 14, 28, 56];
    public const MAX_MUESTRAS_POR_FM60 = 12;

    /**
     * Normaliza una clave de texto para comparar encabezados de recepción sin acentos ni puntuación.
     */
    private static function normKey(string $texto): string {
        if (function_exists('normalizarTextoClavePHP')) {
            return normalizarTextoClavePHP($texto);
        }
        $s = mb_strtolower(trim($texto), 'UTF-8');
        $s = strtr($s, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
            'ü' => 'u', 'ñ' => 'n', '°' => '', '²' => '2',
        ]);
        return preg_replace('/[^a-z0-9]/', '', $s) ?? $s;
    }

    /**
     * Normaliza una fecha a formato YYYY-MM-DD si es válida.
     */
    public static function normalizarFecha(?string $valor): ?string {
        $v = trim((string)$valor);
        if ($v === '' || $v === '0000-00-00' || $v === '0000-00-00 00:00:00') {
            return null;
        }
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $v, $m)) {
            $v = "{$m[3]}-{$m[2]}-{$m[1]}";
        }
        $ts = strtotime($v);
        if ($ts === false) {
            return null;
        }
        return date('Y-m-d', $ts);
    }

    /**
     * Extrae la programación (fecha de fabricación, edad en días y fecha de ensayo)
     * priorizando los días / fechas ingresados por Recepción y usando el plan de rotura como respaldo.
     */
    public static function extraerProgramacionMuestra(
        array $datosRecepcion,
        ?string $fechaMoldeoFallback = null,
        ?string $fechaPlan = null,
        ?int $edadPlan = null,
        ?string $hoy = null
    ): array {
        $hoyRef = self::normalizarFecha($hoy) ?? date('Y-m-d');
        $fechaFab = null;
        $edadDias = null;
        $fechaEnsayo = null;
        $origen = 'sin_programar';

        foreach ($datosRecepcion as $k => $v) {
            $val = trim((string)$v);
            if ($val === '') {
                continue;
            }
            $kn = self::normKey((string)$k);
            if ($fechaFab === null && in_array($kn, ['fechadefabricacion', 'fechafabricacion', 'fechademoldeo', 'fechamoldeo', 'fechadecolado', 'fechacolado', 'fechadeelaboracion', 'fechaelaboracion'], true)) {
                $fechaFab = self::normalizarFecha($val);
            } elseif ($edadDias === null && in_array($kn, ['edaddias', 'edad', 'dias', 'diasensayo', 'edadensayo'], true)) {
                if (preg_match('/(\d+)/', $val, $mEdad)) {
                    $numEdad = (int)$mEdad[1];
                    if ($numEdad > 0) {
                        $edadDias = $numEdad;
                        $origen = 'recepcion';
                    }
                }
            } elseif ($fechaEnsayo === null && in_array($kn, ['fechadeensayo', 'fechaensayo', 'fechaderotura', 'fecharotura', 'fechaprogramada', 'fechadeprueba'], true)) {
                $fTmp = self::normalizarFecha($val);
                if ($fTmp !== null) {
                    $fechaEnsayo = $fTmp;
                    $origen = 'recepcion';
                }
            }
        }

        if ($fechaFab === null) {
            $fechaFab = self::normalizarFecha($fechaMoldeoFallback);
        }

        // Regla de Recepción: Fecha de Fabricación + Edad (Días) -> Fecha de Ensayo programada
        if ($fechaFab !== null && $edadDias !== null && $edadDias > 0) {
            $fechaEnsayo = date('Y-m-d', strtotime($fechaFab . " + {$edadDias} days"));
            $origen = 'recepcion';
        } elseif ($fechaEnsayo !== null && $fechaFab !== null && ($edadDias === null || $edadDias <= 0)) {
            $diff = (int)round((strtotime($fechaEnsayo) - strtotime($fechaFab)) / 86400);
            if ($diff >= 0) {
                $edadDias = $diff;
            }
        }

        // Respaldo: plan_rotura_edades en Laboratorio si Recepción aún no registró edad/fecha
        $fechaPlanNorm = self::normalizarFecha($fechaPlan);
        if ($fechaEnsayo === null && $fechaPlanNorm !== null) {
            $fechaEnsayo = $fechaPlanNorm;
            $origen = 'plan_laboratorio';
        }
        if (($edadDias === null || $edadDias <= 0) && $edadPlan !== null && $edadPlan > 0) {
            $edadDias = $edadPlan;
            if ($origen === 'sin_programar') {
                $origen = 'plan_laboratorio';
            }
            if ($fechaEnsayo === null && $fechaFab !== null) {
                $fechaEnsayo = date('Y-m-d', strtotime($fechaFab . " + {$edadDias} days"));
            }
        }

        $diasRestantes = null;
        if ($fechaEnsayo !== null) {
            $diasRestantes = (int)round((strtotime($fechaEnsayo) - strtotime($hoyRef)) / 86400);
        }

        return [
            'fecha_fabricacion' => $fechaFab,
            'edad_dias' => $edadDias,
            'fecha_ensayo' => $fechaEnsayo,
            'dias_restantes' => $diasRestantes,
            'tiene_programacion' => ($fechaEnsayo !== null),
            'origen_programacion' => $origen,
        ];
    }

    /**
     * Evalúa si una programación pertenece a la ventana de período solicitada:
     * '7', '14', '28', '56', 'vencidas', 'todos'.
     */
    public static function perteneceAPeriodo(array $prog, string $periodo): bool {
        if (empty($prog['tiene_programacion']) || $prog['dias_restantes'] === null) {
            return false;
        }
        $p = strtolower(trim($periodo));
        $dias = (int)$prog['dias_restantes'];
        if ($p === '' || $p === 'todos' || $p === 'todas') {
            return true;
        }
        if ($p === 'vencidas' || $p === 'hoy') {
            return $dias <= 0;
        }
        if (ctype_digit($p)) {
            $limite = max(1, (int)$p);
            return $dias <= $limite;
        }
        return true;
    }

    /**
     * Construye los lotes individuales de muestras próximas a ensayar.
     * Agrupa por (id_hoja × id_detalle_cotizacion × fecha_ensayo × edad_dias)
     * y subdivide en sub-lotes de máximo $maxPorFm60 muestras para que cada lote
     * tenga su propia hoja CYCSA-RT-FM-60 limpia e individual.
     *
     * @param array<int, array<string, mixed>> $muestras
     * @return array<int, array<string, mixed>>
     */
    public static function construirLotesDeMuestras(array $muestras, int $maxPorFm60 = self::MAX_MUESTRAS_POR_FM60): array {
        $maxPorFm60 = max(1, $maxPorFm60);
        $grupos = [];

        foreach ($muestras as $m) {
            if (empty($m['fecha_ensayo'])) {
                continue;
            }
            $idHoja = (int)($m['id_hoja'] ?? 0);
            $idDet = (int)($m['id_detalle_cotizacion'] ?? 0);
            $fechaEns = (string)$m['fecha_ensayo'];
            $edadD = (int)($m['edad_dias'] ?? 0);

            $clave = $idHoja . '|' . $idDet . '|' . $fechaEns . '|' . $edadD;
            if (!isset($grupos[$clave])) {
                $grupos[$clave] = [
                    'clave_base' => $clave,
                    'id_hoja' => $idHoja,
                    'id_os' => (int)($m['id_os'] ?? 0),
                    'codigo_os' => (string)($m['codigo_os'] ?? ''),
                    'numero_registro' => (string)($m['numero_registro'] ?? ($idHoja > 0 ? ('#' . $idHoja) : 'S/N')),
                    'cliente_nombre' => (string)($m['cliente_nombre'] ?? ''),
                    'nombre_proyecto' => (string)($m['nombre_proyecto'] ?? ''),
                    'id_detalle_cotizacion' => $idDet,
                    'nombre_ensayo' => (string)($m['nombre_ensayo'] ?? 'Ensayo de Laboratorio'),
                    'norma_astm' => (string)($m['norma_astm'] ?? ''),
                    'fecha_ensayo' => $fechaEns,
                    'edad_dias' => $edadD,
                    'dias_restantes' => (int)($m['dias_restantes'] ?? 0),
                    'fecha_fabricacion' => (string)($m['fecha_fabricacion'] ?? ''),
                    'estado_recepcion' => (string)($m['estado_recepcion'] ?? 'borrador'),
                    'estado_captura' => (string)($m['estado_captura'] ?? 'pendiente'),
                    'total_muestras_hoja' => (int)($m['total_muestras_hoja'] ?? 0),
                    'muestras' => [],
                ];
            }
            $grupos[$clave]['muestras'][] = $m;
        }

        // Ordenar grupos por fecha más próxima, luego edad, luego hoja y ensayo
        uasort($grupos, static function (array $a, array $b): int {
            $cmpF = strcmp($a['fecha_ensayo'], $b['fecha_ensayo']);
            if ($cmpF !== 0) return $cmpF;
            $cmpE = $a['edad_dias'] <=> $b['edad_dias'];
            if ($cmpE !== 0) return $cmpE;
            $cmpH = $a['id_hoja'] <=> $b['id_hoja'];
            if ($cmpH !== 0) return $cmpH;
            return $a['id_detalle_cotizacion'] <=> $b['id_detalle_cotizacion'];
        });

        $lotes = [];
        $conteoLotesPorHoja = [];

        foreach ($grupos as $g) {
            // Orden natural por código de muestra dentro del grupo
            $listaM = $g['muestras'];
            usort($listaM, static function (array $x, array $y): int {
                $ox = (int)($x['orden'] ?? 0);
                $oy = (int)($y['orden'] ?? 0);
                if ($ox > 0 && $oy > 0 && $ox !== $oy) {
                    return $ox <=> $oy;
                }
                return strnatcasecmp((string)($x['codigo_muestra'] ?? ''), (string)($y['codigo_muestra'] ?? ''));
            });

            $chunks = array_chunk($listaM, $maxPorFm60);
            $totalPartes = count($chunks);

            foreach ($chunks as $idxParte => $chunkMuestras) {
                $parteNum = $idxParte + 1;
                $codigos = array_values(array_map(static fn(array $it): string => (string)($it['codigo_muestra'] ?? ''), $chunkMuestras));
                $cant = count($codigos);
                $rango = $cant > 1 ? ($codigos[0] . ' al ' . $codigos[$cant - 1]) : ($codigos[0] ?? 'S/C');

                $diasRest = (int)$g['dias_restantes'];
                if ($diasRest < 0) {
                    $urgencia = 'vencida';
                    $etiquetaUrg = 'Vencida (' . abs($diasRest) . 'd)';
                } elseif ($diasRest === 0) {
                    $urgencia = 'hoy';
                    $etiquetaUrg = 'Hoy';
                } elseif ($diasRest <= 7) {
                    $urgencia = 'proxima';
                    $etiquetaUrg = 'En ' . $diasRest . ' día' . ($diasRest === 1 ? '' : 's');
                } else {
                    $urgencia = 'programada';
                    $etiquetaUrg = 'En ' . $diasRest . ' días';
                }

                $ensayadosLote = 0;
                $primerMuestraId = 0;
                foreach ($chunkMuestras as $cm) {
                    if ($primerMuestraId <= 0 && !empty($cm['muestra_id'])) {
                        $primerMuestraId = (int)$cm['muestra_id'];
                    }
                    if (!empty($cm['ensayado'])) {
                        $ensayadosLote++;
                    }
                }

                $idH = (int)$g['id_hoja'];
                $conteoLotesPorHoja[$idH] = ($conteoLotesPorHoja[$idH] ?? 0) + 1;
                $indiceHoja = $conteoLotesPorHoja[$idH];

                $queryFm60 = [
                    'id_hoja' => $idH,
                    'solo_proximos' => 1,
                    'fecha_ensayo' => $g['fecha_ensayo'],
                ];
                if ($g['edad_dias'] > 0) {
                    $queryFm60['edad_dias'] = $g['edad_dias'];
                }
                if ($g['id_detalle_cotizacion'] > 0) {
                    $queryFm60['id_detalle'] = $g['id_detalle_cotizacion'];
                }
                if ($totalPartes > 1 || $parteNum > 1) {
                    $queryFm60['lote_parte'] = $parteNum;
                }
                if ($primerMuestraId > 0) {
                    $queryFm60['muestra_id'] = $primerMuestraId;
                }

                $urlFm60 = '/Cycsa/publico/laboratorio/imprimir-solicitud?' . http_build_query($queryFm60);

                $queryLabLote = ['id_hoja' => $idH];
                if ($g['id_detalle_cotizacion'] > 0) {
                    $queryLabLote['id_detalle'] = $g['id_detalle_cotizacion'];
                }
                $queryLabLote['fecha_ensayo'] = $g['fecha_ensayo'];
                if ($g['edad_dias'] > 0) {
                    $queryLabLote['edad_dias'] = $g['edad_dias'];
                }
                if ($totalPartes > 1 || $parteNum > 1) {
                    $queryLabLote['lote_parte'] = $parteNum;
                }
                $urlLab = '/Cycsa/publico/laboratorio/detalle-lote?' . http_build_query($queryLabLote);

                $queryCapTec = [];
                if ($g['id_detalle_cotizacion'] > 0) {
                    $queryCapTec['id_detalle'] = $g['id_detalle_cotizacion'];
                }
                if ($idH > 0) {
                    $queryCapTec['id_hoja'] = $idH;
                }
                $queryCapTec['fecha_ensayo'] = $g['fecha_ensayo'];
                if ($g['edad_dias'] > 0) {
                    $queryCapTec['edad_dias'] = $g['edad_dias'];
                }
                if ($totalPartes > 1 || $parteNum > 1) {
                    $queryCapTec['lote_parte'] = $parteNum;
                }
                $urlCapturaTecnica = '/Cycsa/publico/captura-tecnica/llenar?' . http_build_query($queryCapTec);

                $edadTexto = $g['edad_dias'] > 0 ? ($g['edad_dias'] . ' días') : 'Programada';
                $etiquetaLote = 'Lote ' . $edadTexto . ($totalPartes > 1 ? " (Parte {$parteNum}/{$totalPartes})" : '');

                $lotes[] = [
                    'lote_key' => $g['clave_base'] . '|p' . $parteNum,
                    'id_hoja' => $idH,
                    'id_os' => $g['id_os'],
                    'codigo_os' => $g['codigo_os'],
                    'numero_registro' => $g['numero_registro'],
                    'cliente_nombre' => $g['cliente_nombre'],
                    'nombre_proyecto' => $g['nombre_proyecto'],
                    'id_detalle_cotizacion' => $g['id_detalle_cotizacion'],
                    'nombre_ensayo' => $g['nombre_ensayo'],
                    'norma_astm' => $g['norma_astm'],
                    'fecha_fabricacion' => $g['fecha_fabricacion'],
                    'fecha_ensayo' => $g['fecha_ensayo'],
                    'edad_dias' => $g['edad_dias'],
                    'edad_texto' => $edadTexto,
                    'dias_restantes' => $diasRest,
                    'urgencia' => $urgencia,
                    'etiqueta_urgencia' => $etiquetaUrg,
                    'lote_parte' => $parteNum,
                    'total_partes' => $totalPartes,
                    'lote_indice_hoja' => $indiceHoja,
                    'total_lotes_hoja' => 1, // completado abajo
                    'etiqueta_lote' => $etiquetaLote,
                    'cantidad_muestras' => $cant,
                    'total_muestras_hoja' => max($cant, (int)$g['total_muestras_hoja']),
                    'ensayados_lote' => $ensayadosLote,
                    'codigos_muestras' => $codigos,
                    'codigo_rango' => $rango,
                    'estado_recepcion' => $g['estado_recepcion'],
                    'estado_captura' => $g['estado_captura'],
                    'muestra_id_principal' => $primerMuestraId,
                    'url_fm60' => $urlFm60,
                    'url_laboratorio' => $urlLab,
                    'url_captura_tecnica' => $urlCapturaTecnica,
                    'muestras' => $chunkMuestras,
                ];
            }
        }

        foreach ($lotes as &$lt) {
            $idH = (int)$lt['id_hoja'];
            $lt['total_lotes_hoja'] = $conteoLotesPorHoja[$idH] ?? 1;
        }
        unset($lt);

        return $lotes;
    }

    /**
     * Consulta en BD todas las muestras con programación activa (días/fechas de Recepción o plan de Laboratorio)
     * y retorna los lotes individuales listos para Operaciones, Laboratorio y RT-FM-60.
     */
    public static function obtenerLotesProximosDesdeBD(PDO $db, array $opciones = []): array {
        $idHojaFiltro = (int)($opciones['id_hoja'] ?? 0);
        $idOsFiltro = (int)($opciones['id_os'] ?? 0);
        $idDetalleFiltro = (int)($opciones['id_detalle'] ?? 0);
        $periodo = strtolower(trim((string)($opciones['periodo'] ?? '7')));
        if ($periodo === '') {
            $periodo = '7';
        }
        $busqueda = trim((string)($opciones['busqueda'] ?? ''));
        $hoy = self::normalizarFecha($opciones['hoy'] ?? null) ?? date('Y-m-d');
        $incluirEnsayados = !empty($opciones['incluir_ensayados']);
        $modoCiego = !empty($opciones['modo_ciego']);
        $maxPorFm60 = (int)($opciones['max_por_fm60'] ?? self::MAX_MUESTRAS_POR_FM60);

        // 1. Obtener hojas de órdenes activas (o la hoja puntual solicitada)
        $where = [];
        $params = [];
        if ($idHojaFiltro > 0) {
            $where[] = "hs.id = :id_hoja";
            $params['id_hoja'] = $idHojaFiltro;
        } else {
            $where[] = "os.estado NOT IN ('Finalizado', 'Archivado', 'Cerrado', 'Cancelada', 'Rechazada')";
        }
        if ($idOsFiltro > 0) {
            $where[] = "hs.id_os = :id_os";
            $params['id_os'] = $idOsFiltro;
        }

        $sqlHojas = "
            SELECT hs.id, hs.id_os, hs.id_detalle_cotizacion, hs.id_producto, hs.numero_registro,
                   hs.fecha_hora_toma_muestra, hs.fecha_hora_llegada_laboratorio, hs.muestras_json,
                   hs.recepcion_completa, hs.estado_revision_recepcion, hs.etapa_flujo,
                   os.codigo_os, os.nombre_proyecto, os.id_cotizacion, os.estado AS estado_os,
                   COALESCE(c.nombre_razon_social, '') AS cliente_nombre
            FROM hojas_solicitud hs
            JOIN ordenes_servicio os ON os.id = hs.id_os
            LEFT JOIN clientes c ON c.id = os.id_cliente
            WHERE " . implode(' AND ', $where) . "
            ORDER BY hs.id DESC
        ";
        try {
            $stmtH = $db->prepare($sqlHojas);
            $stmtH->execute($params);
            $hojas = $stmtH->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            return self::respuestaVacia($periodo);
        }

        if (empty($hojas)) {
            return self::respuestaVacia($periodo);
        }

        $hojaIds = array_values(array_unique(array_map(static fn($h) => (int)$h['id'], $hojas)));
        $cotIds = array_values(array_unique(array_filter(array_map(static fn($h) => (int)($h['id_cotizacion'] ?? 0), $hojas))));
        $phH = implode(',', array_fill(0, count($hojaIds), '?'));

        // 2. Precargar detalles de cotización + productos + formatos para resolver nombres y excluir compactación/línea mensual
        $mapaDetalles = [];
        if (!empty($cotIds)) {
            $phC = implode(',', array_fill(0, count($cotIds), '?'));
            try {
                $stmtD = $db->prepare("
                    SELECT cd.id, cd.id_cotizacion, cd.id_producto, cd.descripcion_ensayo, cd.observaciones,
                           cd.codigo_servicio, cd.norma_astm, cd.resultados_json,
                           p.nombre_comercial, p.ensayo_servicio, p.norma_astm AS prod_norma,
                           fe.archivo_markdown, fe.nombre AS formato_nombre
                    FROM cotizacion_detalles cd
                    LEFT JOIN productos p ON p.id = cd.id_producto
                    LEFT JOIN formatos_ensayos fe ON fe.id = p.formato_id
                    WHERE cd.id_cotizacion IN ({$phC})
                ");
                $stmtD->execute($cotIds);
                foreach ($stmtD->fetchAll(PDO::FETCH_ASSOC) ?: [] as $dRow) {
                    $mapaDetalles[(int)$dRow['id']] = $dRow;
                }
            } catch (\Throwable $e) {
            }
        }

        // 3. Precargar hojas_solicitud_detalles
        $hsdPorHoja = [];
        try {
            $stmtHsd = $db->prepare("
                SELECT id, id_hoja_solicitud, id_detalle_cotizacion, orden, codigo_muestra,
                       descripcion_ubicacion, observacion_edad, datos_recepcion_json, ensayo_id
                FROM hojas_solicitud_detalles
                WHERE id_hoja_solicitud IN ({$phH})
                ORDER BY orden ASC, id ASC
            ");
            $stmtHsd->execute($hojaIds);
            foreach ($stmtHsd->fetchAll(PDO::FETCH_ASSOC) ?: [] as $rowHsd) {
                $hsdPorHoja[(int)$rowHsd['id_hoja_solicitud']][] = $rowHsd;
            }
        } catch (\Throwable $e) {
        }

        // 4. Precargar recepcion_muestras + lotes_muestras + especímenes + plan_rotura_edades
        $rmPorHojaYCodigo = [];
        try {
            $tieneColDetRm = false;
            try {
                $chk = $db->query("SHOW COLUMNS FROM recepcion_muestras LIKE 'id_detalle_cotizacion'");
                $tieneColDetRm = (bool)($chk && $chk->fetch(PDO::FETCH_ASSOC));
            } catch (\Throwable $e) {
                $tieneColDetRm = false;
            }
            $selDet = $tieneColDetRm ? "COALESCE(rm.id_detalle_cotizacion, 0) AS id_detalle_cotizacion," : "0 AS id_detalle_cotizacion,";
            $stmtRm = $db->prepare("
                SELECT rm.id AS muestra_id, rm.id_hoja, {$selDet} rm.codigo_muestra, rm.codigo_campo,
                       rm.fecha_recepcion, rm.orden_en_lote, lm.fecha_moldeo,
                       (SELECT esp.estado FROM especimenes esp WHERE esp.muestra_id = rm.id ORDER BY esp.id ASC LIMIT 1) AS especimen_estado,
                       (SELECT pr.estado FROM planes_rotura pr WHERE pr.muestra_id = rm.id ORDER BY pr.id DESC LIMIT 1) AS estado_plan,
                       (SELECT pre.edad_dias FROM plan_rotura_edades pre JOIN planes_rotura pr ON pr.id = pre.plan_rotura_id
                        WHERE pr.muestra_id = rm.id AND pre.estado IN ('pendiente', 'en_proceso')
                        ORDER BY pre.fecha_programada ASC, pre.id ASC LIMIT 1) AS plan_edad_dias,
                       (SELECT pre.fecha_programada FROM plan_rotura_edades pre JOIN planes_rotura pr ON pr.id = pre.plan_rotura_id
                        WHERE pr.muestra_id = rm.id AND pre.estado IN ('pendiente', 'en_proceso')
                        ORDER BY pre.fecha_programada ASC, pre.id ASC LIMIT 1) AS plan_fecha_programada
                FROM recepcion_muestras rm
                LEFT JOIN lotes_muestras lm ON lm.id_recepcion = rm.id
                WHERE rm.id_hoja IN ({$phH})
                ORDER BY rm.orden_en_lote ASC, rm.id ASC
            ");
            $stmtRm->execute($hojaIds);
            foreach ($stmtRm->fetchAll(PDO::FETCH_ASSOC) ?: [] as $rmRow) {
                $hidR = (int)$rmRow['id_hoja'];
                $codK = strtoupper(trim((string)($rmRow['codigo_muestra'] ?? '')));
                if ($codK !== '') {
                    $rmPorHojaYCodigo[$hidR][$codK] = $rmRow;
                }
            }
        } catch (\Throwable $e) {
        }

        // 5. Precargar estado de captura técnica por (id_hoja, id_detalle) desde hojas_matrices_resultados
        $estadoMatrizPorHojaDet = [];
        try {
            $stmtHmr = $db->prepare("SELECT id_hoja, id_detalle_cotizacion, resultados_json FROM hojas_matrices_resultados WHERE id_hoja IN ({$phH})");
            $stmtHmr->execute($hojaIds);
            foreach ($stmtHmr->fetchAll(PDO::FETCH_ASSOC) ?: [] as $hmr) {
                $rev = function_exists('obtenerEstadoRevisionMatriz')
                    ? obtenerEstadoRevisionMatriz($hmr['resultados_json'] ?? null)
                    : ['estado' => 'pendiente'];
                $estadoMatrizPorHojaDet[(int)$hmr['id_hoja'] . ':' . (int)$hmr['id_detalle_cotizacion']] = (string)($rev['estado'] ?? 'pendiente');
            }
        } catch (\Throwable $e) {
        }

        // 6. Construir listado plano de muestras programadas
        $muestrasProgramadas = [];
        foreach ($hojas as $h) {
            $idHoja = (int)$h['id'];
            $idOs = (int)$h['id_os'];
            $detHojaDefault = (int)($h['id_detalle_cotizacion'] ?? 0);
            $estadoRecHoja = function_exists('obtenerEstadoRevisionRecepcionHoja')
                ? obtenerEstadoRevisionRecepcionHoja($h)
                : (((int)($h['recepcion_completa'] ?? 0) === 1) ? 'aprobada' : 'borrador');
            $fechaTomaFallback = self::normalizarFecha($h['fecha_hora_toma_muestra'] ?? null)
                ?? self::normalizarFecha($h['fecha_hora_llegada_laboratorio'] ?? null);

            $mJsonArr = json_decode((string)($h['muestras_json'] ?? '[]'), true) ?: [];
            $mJsonPorCod = [];
            foreach ($mJsonArr as $mj) {
                if (!is_array($mj)) continue;
                $cMj = strtoupper(trim((string)($mj['nombre_muestra'] ?? ($mj['codigo_muestra'] ?? ''))));
                if ($cMj !== '') {
                    $mJsonPorCod[$cMj] = $mj;
                }
            }

            $listaBase = [];
            $vistosCod = [];
            if (!empty($hsdPorHoja[$idHoja])) {
                foreach ($hsdPorHoja[$idHoja] as $hsd) {
                    $codOrig = trim((string)($hsd['codigo_muestra'] ?? ''));
                    $codK = strtoupper($codOrig);
                    if ($codK === '' || isset($vistosCod[$codK])) continue;
                    $vistosCod[$codK] = true;
                    $dr = !empty($hsd['datos_recepcion_json']) ? (json_decode((string)$hsd['datos_recepcion_json'], true) ?: []) : [];
                    if (empty($dr) && !empty($mJsonPorCod[$codK]['datos_recepcion']) && is_array($mJsonPorCod[$codK]['datos_recepcion'])) {
                        $dr = $mJsonPorCod[$codK]['datos_recepcion'];
                    }
                    $detId = (int)($hsd['id_detalle_cotizacion'] ?? 0);
                    if ($detId <= 0 && !empty($mJsonPorCod[$codK]['id_detalle_cotizacion'])) {
                        $detId = (int)$mJsonPorCod[$codK]['id_detalle_cotizacion'];
                    }
                    if ($detId <= 0) {
                        $detId = $detHojaDefault;
                    }
                    $listaBase[] = [
                        'codigo_muestra' => $codOrig,
                        'orden' => (int)($hsd['orden'] ?? 0),
                        'id_detalle_cotizacion' => $detId,
                        'datos_recepcion' => $dr,
                        'descripcion' => (string)($hsd['descripcion_ubicacion'] ?? ($mJsonPorCod[$codK]['descripcion'] ?? '')),
                    ];
                }
            } else {
                $ordIdx = 1;
                foreach ($mJsonArr as $mj) {
                    if (!is_array($mj)) continue;
                    $codOrig = trim((string)($mj['nombre_muestra'] ?? ($mj['codigo_muestra'] ?? '')));
                    $codK = strtoupper($codOrig);
                    if ($codK === '' || isset($vistosCod[$codK])) continue;
                    $vistosCod[$codK] = true;
                    $listaBase[] = [
                        'codigo_muestra' => $codOrig,
                        'orden' => $ordIdx++,
                        'id_detalle_cotizacion' => (int)($mj['id_detalle_cotizacion'] ?? $detHojaDefault),
                        'datos_recepcion' => is_array($mj['datos_recepcion'] ?? null) ? $mj['datos_recepcion'] : [],
                        'descripcion' => (string)($mj['descripcion'] ?? ''),
                    ];
                }
            }

            // Incorporar muestras que existan solo en recepcion_muestras (ej. ingreso directo/réplicas)
            foreach ($rmPorHojaYCodigo[$idHoja] ?? [] as $codK => $rmRow) {
                if (isset($vistosCod[$codK])) continue;
                $vistosCod[$codK] = true;
                $listaBase[] = [
                    'codigo_muestra' => (string)$rmRow['codigo_muestra'],
                    'orden' => (int)($rmRow['orden_en_lote'] ?? 999),
                    'id_detalle_cotizacion' => (int)($rmRow['id_detalle_cotizacion'] ?? $detHojaDefault),
                    'datos_recepcion' => [],
                    'descripcion' => (string)($rmRow['codigo_campo'] ?? ''),
                ];
            }

            $totalMuestrasHoja = count($listaBase);

            foreach ($listaBase as $mBase) {
                $detId = (int)$mBase['id_detalle_cotizacion'];
                if ($idDetalleFiltro > 0 && $detId !== $idDetalleFiltro) {
                    continue;
                }
                $detInfo = $mapaDetalles[$detId] ?? null;
                if ($detInfo) {
                    if (function_exists('esLineaComercialServicioMensual') && esLineaComercialServicioMensual($detInfo)) {
                        continue;
                    }
                    if (function_exists('esItemCompactacion') && esItemCompactacion($detInfo)) {
                        continue;
                    }
                }

                $codOrig = (string)$mBase['codigo_muestra'];
                $codK = strtoupper($codOrig);
                $rmInfo = $rmPorHojaYCodigo[$idHoja][$codK] ?? null;

                $ensayado = (($rmInfo['especimen_estado'] ?? '') === 'ensayado')
                    || (($rmInfo['estado_plan'] ?? '') === 'cerrado');
                if ($ensayado && !$incluirEnsayados) {
                    continue;
                }

                $fMoldeoFallback = !empty($rmInfo['fecha_moldeo']) ? (string)$rmInfo['fecha_moldeo'] : $fechaTomaFallback;
                $fechaPlan = !empty($rmInfo['plan_fecha_programada']) ? (string)$rmInfo['plan_fecha_programada'] : null;
                $edadPlan = !empty($rmInfo['plan_edad_dias']) ? (int)$rmInfo['plan_edad_dias'] : null;

                $prog = self::extraerProgramacionMuestra(
                    $mBase['datos_recepcion'],
                    $fMoldeoFallback,
                    $fechaPlan,
                    $edadPlan,
                    $hoy
                );
                if (!$prog['tiene_programacion']) {
                    continue;
                }

                $nomEnsayo = 'Ensayo de Laboratorio';
                $normaAstm = '';
                if ($detInfo) {
                    $nomEnsayo = trim((string)($detInfo['descripcion_ensayo'] ?: ($detInfo['ensayo_servicio'] ?: ($detInfo['nombre_comercial'] ?: 'Ensayo de Laboratorio'))));
                    $normaAstm = trim((string)($detInfo['norma_astm'] ?: ($detInfo['prod_norma'] ?? '')));
                }

                $estCaptura = $estadoMatrizPorHojaDet[$idHoja . ':' . $detId] ?? 'pendiente';
                if ($estCaptura === 'pendiente' && $detInfo && !empty($detInfo['resultados_json'])) {
                    $revD = function_exists('obtenerEstadoRevisionMatriz')
                        ? obtenerEstadoRevisionMatriz($detInfo['resultados_json'])
                        : ['estado' => 'pendiente'];
                    $estCaptura = (string)($revD['estado'] ?? 'pendiente');
                }

                $muestrasProgramadas[] = [
                    'id_hoja' => $idHoja,
                    'id_os' => $idOs,
                    'codigo_os' => $modoCiego ? '' : (string)($h['codigo_os'] ?? ''),
                    'numero_registro' => (string)($h['numero_registro'] ?? ('#' . $idHoja)),
                    'cliente_nombre' => $modoCiego ? '' : (string)($h['cliente_nombre'] ?? ''),
                    'nombre_proyecto' => $modoCiego ? '' : (string)($h['nombre_proyecto'] ?? ''),
                    'id_detalle_cotizacion' => $detId,
                    'nombre_ensayo' => $nomEnsayo,
                    'norma_astm' => $normaAstm,
                    'codigo_muestra' => $codOrig,
                    'codigo_campo' => (string)($rmInfo['codigo_campo'] ?? $codOrig),
                    'descripcion' => (string)$mBase['descripcion'],
                    'orden' => (int)$mBase['orden'],
                    'muestra_id' => (int)($rmInfo['muestra_id'] ?? 0),
                    'fecha_recepcion' => (string)($rmInfo['fecha_recepcion'] ?? ($h['fecha_hora_llegada_laboratorio'] ?? '')),
                    'fecha_fabricacion' => $prog['fecha_fabricacion'],
                    'fecha_elaboracion' => $prog['fecha_fabricacion'],
                    'edad_dias' => (int)($prog['edad_dias'] ?? 0),
                    'fecha_ensayo' => $prog['fecha_ensayo'],
                    'dias_restantes' => $prog['dias_restantes'],
                    'origen_programacion' => $prog['origen_programacion'],
                    'ensayado' => $ensayado,
                    'estado_recepcion' => $estadoRecHoja,
                    'estado_captura' => $estCaptura,
                    'total_muestras_hoja' => $totalMuestrasHoja,
                ];
            }
        }

        // 7. Construir TODOS los lotes primero (para numeración consistente y conteos por período)
        $todosLotes = self::construirLotesDeMuestras($muestrasProgramadas, $maxPorFm60);

        $conteosPeriodos = ['vencidas' => 0, '7' => 0, '14' => 0, '28' => 0, '56' => 0, 'todos' => 0];
        $muestrasPorPeriodo = ['vencidas' => 0, '7' => 0, '14' => 0, '28' => 0, '56' => 0, 'todos' => 0];
        $busqLower = mb_strtolower($busqueda, 'UTF-8');

        $lotesFiltrados = [];
        foreach ($todosLotes as $lote) {
            if ($busqLower !== '') {
                $haystack = mb_strtolower(
                    $lote['codigo_os'] . ' ' . $lote['numero_registro'] . ' ' . $lote['cliente_nombre']
                    . ' ' . $lote['nombre_proyecto'] . ' ' . $lote['nombre_ensayo']
                    . ' ' . implode(' ', $lote['codigos_muestras']),
                    'UTF-8'
                );
                if (!str_contains($haystack, $busqLower)) {
                    continue;
                }
            }

            $progLote = [
                'tiene_programacion' => true,
                'dias_restantes' => (int)$lote['dias_restantes'],
            ];
            $cantM = (int)$lote['cantidad_muestras'];

            $conteosPeriodos['todos']++;
            $muestrasPorPeriodo['todos'] += $cantM;
            foreach (['vencidas', '7', '14', '28', '56'] as $pKey) {
                if (self::perteneceAPeriodo($progLote, $pKey)) {
                    $conteosPeriodos[$pKey]++;
                    $muestrasPorPeriodo[$pKey] += $cantM;
                }
            }

            if (self::perteneceAPeriodo($progLote, $periodo)) {
                $lotesFiltrados[] = $lote;
            }
        }

        return [
            'lotes' => $lotesFiltrados,
            'todos_lotes' => $todosLotes,
            'conteos_periodos' => $conteosPeriodos,
            'muestras_por_periodo' => $muestrasPorPeriodo,
            'periodo_activo' => $periodo,
            'hoy' => $hoy,
        ];
    }

    /**
     * Resuelve los lotes programados de una hoja (y opcionalmente un producto/detalle) y selecciona
     * el lote activo cuando se solicita filtrar por fecha_ensayo / edad_dias / lote_parte.
     *
     * @param array<string, mixed> $filtros Claves: id_detalle, fecha_ensayo, edad_dias, lote_parte, todos, incluir_ensayados
     * @return array{lotes_hoja: array<int, array<string, mixed>>, lote_activo: ?array<string, mixed>, codigos_lote_set: array<string, bool>, filtro_activo: bool}
     */
    public static function resolverLoteActivoDeHoja(PDO $db, int $idHoja, array $filtros = []): array {
        if ($idHoja <= 0) {
            return [
                'lotes_hoja' => [],
                'lote_activo' => null,
                'codigos_lote_set' => [],
                'filtro_activo' => false,
            ];
        }

        $idDetalle = (int)($filtros['id_detalle'] ?? 0);
        $fechaEnsayo = self::normalizarFecha($filtros['fecha_ensayo'] ?? null);
        $edadDias = isset($filtros['edad_dias']) && is_numeric($filtros['edad_dias']) ? (int)$filtros['edad_dias'] : 0;
        $loteParte = isset($filtros['lote_parte']) && is_numeric($filtros['lote_parte']) ? max(1, (int)$filtros['lote_parte']) : 0;
        $forzarTodos = !empty($filtros['todos']);
        $incluirEnsayados = array_key_exists('incluir_ensayados', $filtros) ? (bool)$filtros['incluir_ensayados'] : true;

        $res = self::obtenerLotesProximosDesdeBD($db, [
            'id_hoja' => $idHoja,
            'id_detalle' => $idDetalle,
            'periodo' => 'todos',
            'incluir_ensayados' => $incluirEnsayados,
            'modo_ciego' => true,
        ]);
        $lotesHoja = $res['todos_lotes'] ?? [];

        $solicitaLote = !$forzarTodos && ($fechaEnsayo !== null || $edadDias > 0 || $loteParte > 0);
        $loteActivo = null;
        if ($solicitaLote && !empty($lotesHoja)) {
            $candidatos = array_values(array_filter($lotesHoja, static function (array $lt) use ($fechaEnsayo, $edadDias, $loteParte): bool {
                if ($fechaEnsayo !== null && (string)($lt['fecha_ensayo'] ?? '') !== $fechaEnsayo) {
                    return false;
                }
                if ($edadDias > 0 && (int)($lt['edad_dias'] ?? 0) !== $edadDias) {
                    return false;
                }
                if ($loteParte > 0 && (int)($lt['lote_parte'] ?? 1) !== $loteParte) {
                    return false;
                }
                return true;
            }));
            $loteActivo = $candidatos[0] ?? null;
        }

        $codigosSet = [];
        if ($loteActivo !== null) {
            foreach (($loteActivo['codigos_muestras'] ?? []) as $cm) {
                $k = strtoupper(trim((string)$cm));
                if ($k !== '') {
                    $codigosSet[$k] = true;
                }
            }
        }

        return [
            'lotes_hoja' => $lotesHoja,
            'lote_activo' => $loteActivo,
            'codigos_lote_set' => $codigosSet,
            'filtro_activo' => ($loteActivo !== null && !empty($codigosSet)),
        ];
    }

    /**
     * Evalúa si un código de muestra (incluyendo su réplica -CR) pertenece al conjunto de códigos del lote activo.
     *
     * @param array<string, bool> $codigosLoteSet
     */
    public static function coincideCodigoConLote(string $codigo, array $codigosLoteSet): bool {
        $k = strtoupper(trim($codigo));
        if ($k === '' || empty($codigosLoteSet)) {
            return false;
        }
        if (isset($codigosLoteSet[$k])) {
            return true;
        }
        if (str_ends_with($k, '-CR')) {
            $base = trim((string)preg_replace('/-CR$/i', '', $k));
            if ($base !== '' && isset($codigosLoteSet[$base])) {
                return true;
            }
        }
        return false;
    }

    private static function respuestaVacia(string $periodo): array {
        return [
            'lotes' => [],
            'todos_lotes' => [],
            'conteos_periodos' => ['vencidas' => 0, '7' => 0, '14' => 0, '28' => 0, '56' => 0, 'todos' => 0],
            'muestras_por_periodo' => ['vencidas' => 0, '7' => 0, '14' => 0, '28' => 0, '56' => 0, 'todos' => 0],
            'periodo_activo' => $periodo,
            'hoy' => date('Y-m-d'),
        ];
    }
}
