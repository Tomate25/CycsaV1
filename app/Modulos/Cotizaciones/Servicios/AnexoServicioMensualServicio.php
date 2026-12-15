<?php

declare(strict_types=1);

namespace Cycsa\Modulos\Cotizaciones\Servicios;

/**
 * Anexo Técnico – Alcance del Servicio Mensual (CYCSA).
 * Basado en el formato oficial "ANEXO ALCANCE DEL SERVICIO MENSUAL".
 * Se almacena estructurado en JSON dentro de cotizaciones.anexo_tecnico
 * y se renderiza de forma idéntica en vista web (detalle.php) y PDF oficial (RG-FM-31).
 */
class AnexoServicioMensualServicio
{
    public const TIPO_ANEXO = 'anexo_alcance_mensual';
    public const TIPO_ANEXO_PUNTUAL = 'anexo_alcance_puntual';
    public const MARCADOR_OBSERVACION_INCLUIDO = 'Incluido en Servicio Mensual';

    public static function construirDescripcionComercialPorDias(int $dias): string
    {
        $d = max(1, $dias);
        return "Servicio mensual de laboratorio in situ ({$d} días) para muestreo, ejecución de ensayos de suelos, concreto y emisión de informes de ensayos para el control de calidad, conforme al alcance de servicio establecido en la oferta.";
    }

    public static function construirDescripcionAnexoPorDias(int $dias): string
    {
        $d = max(1, $dias);
        return "Servicio mensual de laboratorio in situ ({$d} días) para muestreo, ejecución de ensayos de suelos, concreto y emisión de informes de ensayos para el control de calidad del proyecto.";
    }

    private static function normalizarClaveBusqueda(string $texto): string
    {
        $t = mb_strtolower(trim($texto), 'UTF-8');
        $t = strtr($t, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
            '–' => ' ', '—' => ' ', '−' => ' ', '-' => ' ', '/' => ' ', ',' => ' ', '.' => ' ', '(' => ' ', ')' => ' ',
        ]);
        $t = (string)preg_replace('/\s+/', ' ', $t);
        return trim($t);
    }

    /**
     * Habilita operativamente en `cotizacion_detalles` (con precio_unitario = 0.00 y es_incluido_anexo_mensual = 1)
     * todos los ensayos marcados en la Sección 3 del Anexo Mensual, vinculándolos con su producto real del catálogo.
     * De este modo la cotización comercial y la facturación conservan solo la línea mensual con precio libre,
     * mientras que la Orden de Servicio, Hojas RT-FM-13, Operaciones y Laboratorio disponen de los ensayos y matrices.
     */
    public static function sincronizarEnsayosOperativosEnCotizacion(\PDO $db, int $idCotizacion, ?int $idOs = null): int
    {
        if ($idCotizacion <= 0) {
            return 0;
        }
        $stmtCot = $db->prepare("SELECT id, es_mensual, incluir_anexo_tecnico, anexo_tecnico FROM cotizaciones WHERE id = :id LIMIT 1");
        $stmtCot->execute(['id' => $idCotizacion]);
        $cot = $stmtCot->fetch(\PDO::FETCH_ASSOC);
        if (!$cot) {
            return 0;
        }
        $esMensualCot = !empty($cot['es_mensual']) && (int)$cot['es_mensual'] === 1;
        $rawAnexo = (string)($cot['anexo_tecnico'] ?? '');
        $tieneAnexoEstructurado = !empty($cot['incluir_anexo_tecnico']) && self::esAnexoMensualJson($rawAnexo);
        if (!$esMensualCot && !$tieneAnexoEstructurado) {
            return 0;
        }

        $anexo = self::esAnexoMensualJson($rawAnexo)
            ? self::decodificar($rawAnexo, $esMensualCot)
            : ($esMensualCot ? self::plantillaPorDefecto() : self::plantillaPorDefectoPuntual());
        $ensayosAll = is_array($anexo['ensayos'] ?? null) ? $anexo['ensayos'] : [];
        $ensayosActivos = array_values(array_filter(
            $ensayosAll,
            static fn($e): bool => is_array($e) && (!array_key_exists('incluido', $e) || !empty($e['incluido'])) && trim((string)($e['ensayo'] ?? '')) !== ''
        ));
        if (empty($ensayosActivos)) {
            return 0;
        }

        // Verificar si existen columnas es_incluido_anexo_mensual y cantidad_ilimitada
        $tieneColFlag = false;
        $tieneColIlimitada = false;
        try {
            $chk = $db->query("SHOW COLUMNS FROM cotizacion_detalles LIKE 'es_incluido_anexo_mensual'");
            $tieneColFlag = (bool)($chk && $chk->fetch(\PDO::FETCH_ASSOC));
            $chkIlim = $db->query("SHOW COLUMNS FROM cotizacion_detalles LIKE 'cantidad_ilimitada'");
            $tieneColIlimitada = (bool)($chkIlim && $chkIlim->fetch(\PDO::FETCH_ASSOC));
        } catch (\Throwable $e) {
            $tieneColFlag = false;
            $tieneColIlimitada = false;
        }

        // Productos ya presentes en cotizacion_detalles (para idempotencia y sync de cantidad)
        $selColsEx = $tieneColFlag
            ? "SELECT id, id_producto, descripcion_ensayo, es_incluido_anexo_mensual, cantidad, unidad_medida, precio_unitario" . ($tieneColIlimitada ? ", cantidad_ilimitada" : "") . " FROM cotizacion_detalles WHERE id_cotizacion = :id_cot"
            : "SELECT id, id_producto, descripcion_ensayo, cantidad, unidad_medida, precio_unitario" . ($tieneColIlimitada ? ", cantidad_ilimitada" : "") . " FROM cotizacion_detalles WHERE id_cotizacion = :id_cot";
        $stmtExist = $db->prepare($selColsEx);
        $stmtExist->execute(['id_cot' => $idCotizacion]);
        $existProdIds = [];
        $existDescNorm = [];
        $existByProdId = [];
        $existByDescNorm = [];
        foreach ($stmtExist->fetchAll(\PDO::FETCH_ASSOC) as $exRow) {
            if (!empty($exRow['id_producto'])) {
                $pidEx = (int)$exRow['id_producto'];
                $existProdIds[$pidEx] = true;
                $existByProdId[$pidEx] = $exRow;
            }
            $dn = self::normalizarClaveBusqueda((string)($exRow['descripcion_ensayo'] ?? ''));
            if ($dn !== '') {
                $existDescNorm[$dn] = true;
                $existByDescNorm[$dn] = $exRow;
            }
        }

        // Cargar catálogo activo de productos para emparejar cada ensayo con su producto real (y formato_id)
        $productos = $db->query("
            SELECT id, nombre_comercial, ensayo_servicio, condiciones_muestra, procedimiento_muestreo,
                   unidad_medida, codigo_servicio, norma_astm
            FROM productos
            WHERE activo = 1
            ORDER BY id ASC
        ")->fetchAll(\PDO::FETCH_ASSOC);

        $indexById = [];
        $indexNombre = [];
        $prodsNorm = [];
        foreach ($productos as $p) {
            $indexById[(int)$p['id']] = $p;
            $nc = self::normalizarClaveBusqueda((string)($p['nombre_comercial'] ?? ''));
            $es = self::normalizarClaveBusqueda((string)($p['ensayo_servicio'] ?? ''));
            if ($nc !== '' && !isset($indexNombre[$nc])) {
                $indexNombre[$nc] = $p;
            }
            if ($es !== '' && !isset($indexNombre[$es])) {
                $indexNombre[$es] = $p;
            }
            $prodsNorm[] = [
                'prod' => $p,
                'nc' => $nc,
                'es' => $es,
                'norma' => self::normalizarClaveBusqueda((string)($p['norma_astm'] ?? '')),
            ];
        }

        if ($tieneColFlag && $tieneColIlimitada) {
            $sqlIns = "INSERT INTO cotizacion_detalles (id_cotizacion, id_producto, descripcion_ensayo, condiciones_muestra, procedimiento, unidad_medida, codigo_servicio, norma_astm, observaciones, es_incluido_anexo_mensual, cantidad_ilimitada, cantidad, precio_unitario, subtotal)
               VALUES (:id_cot, :id_prod, :desc, :cond, :proc, :um, :cod, :norma, :obs, 1, :cant_ilim, :cant, 0.00, 0.00)";
        } elseif ($tieneColFlag) {
            $sqlIns = "INSERT INTO cotizacion_detalles (id_cotizacion, id_producto, descripcion_ensayo, condiciones_muestra, procedimiento, unidad_medida, codigo_servicio, norma_astm, observaciones, es_incluido_anexo_mensual, cantidad, precio_unitario, subtotal)
               VALUES (:id_cot, :id_prod, :desc, :cond, :proc, :um, :cod, :norma, :obs, 1, :cant, 0.00, 0.00)";
        } elseif ($tieneColIlimitada) {
            $sqlIns = "INSERT INTO cotizacion_detalles (id_cotizacion, id_producto, descripcion_ensayo, condiciones_muestra, procedimiento, unidad_medida, codigo_servicio, norma_astm, observaciones, cantidad_ilimitada, cantidad, precio_unitario, subtotal)
               VALUES (:id_cot, :id_prod, :desc, :cond, :proc, :um, :cod, :norma, :obs, :cant_ilim, :cant, 0.00, 0.00)";
        } else {
            $sqlIns = "INSERT INTO cotizacion_detalles (id_cotizacion, id_producto, descripcion_ensayo, condiciones_muestra, procedimiento, unidad_medida, codigo_servicio, norma_astm, observaciones, cantidad, precio_unitario, subtotal)
               VALUES (:id_cot, :id_prod, :desc, :cond, :proc, :um, :cod, :norma, :obs, :cant, 0.00, 0.00)";
        }
        $stmtIns = $db->prepare($sqlIns);
        $stmtUpdCantAnx = $tieneColIlimitada
            ? $db->prepare("UPDATE cotizacion_detalles SET cantidad = :cant, cantidad_ilimitada = :cant_ilim, unidad_medida = COALESCE(NULLIF(:um, ''), unidad_medida), subtotal = :sub WHERE id = :id")
            : $db->prepare("UPDATE cotizacion_detalles SET cantidad = :cant, unidad_medida = COALESCE(NULLIF(:um, ''), unidad_medida), subtotal = :sub WHERE id = :id");

        $sincronizarFilaExistente = static function (array $exRowMatch, bool $tieneCantFija, float $cantEnsVal, int $cantIlimVal, string $umEns) use ($stmtUpdCantAnx, $tieneColIlimitada): void {
            $esAnxRow = !empty($exRowMatch['es_incluido_anexo_mensual']) && (int)$exRowMatch['es_incluido_anexo_mensual'] === 1;
            $precioUnit = (float)($exRowMatch['precio_unitario'] ?? 0);
            $cantActual = (float)($exRowMatch['cantidad'] ?? 1);
            $ilimActual = array_key_exists('cantidad_ilimitada', $exRowMatch) && $exRowMatch['cantidad_ilimitada'] !== null
                ? (int)$exRowMatch['cantidad_ilimitada']
                : null;

            if ($esAnxRow) {
                $paramsU = [
                    'cant' => $cantEnsVal,
                    'um' => $umEns,
                    'sub' => round($cantEnsVal * $precioUnit, 2),
                    'id' => (int)$exRowMatch['id'],
                ];
                if ($tieneColIlimitada) {
                    $paramsU['cant_ilim'] = $cantIlimVal;
                }
                $stmtUpdCantAnx->execute($paramsU);
                return;
            }

            // Fila proveniente de la tabla comercial de la cotización (es_incluido_anexo_mensual = 0):
            // - Si el anexo define cantidad fija explícita, sincronizarla (y marcar cantidad_ilimitada = 0).
            // - Si el anexo viene vacío (∞) pero la fila ya tiene cantidad numérica > 0 sin bandera, marcar cantidad_ilimitada = 0 para no perder el dígito de cotización.
            if ($tieneCantFija) {
                $paramsU = [
                    'cant' => $cantEnsVal,
                    'um' => $umEns,
                    'sub' => round($cantEnsVal * $precioUnit, 2),
                    'id' => (int)$exRowMatch['id'],
                ];
                if ($tieneColIlimitada) {
                    $paramsU['cant_ilim'] = 0;
                }
                $stmtUpdCantAnx->execute($paramsU);
            } elseif ($tieneColIlimitada && $ilimActual === null && $cantActual > 0) {
                $stmtUpdCantAnx->execute([
                    'cant' => $cantActual,
                    'cant_ilim' => 0,
                    'um' => '',
                    'sub' => round($cantActual * $precioUnit, 2),
                    'id' => (int)$exRowMatch['id'],
                ]);
            }
        };

        // Si existe whitelist fija activa en la O/S (tabla singular orden_servicio_ensayos_permitidos), también registrar los detalles incluidos
        $tieneWhitelistActiva = false;
        if ($idOs !== null && $idOs > 0) {
            try {
                $stWl = $db->prepare("SELECT COUNT(*) FROM orden_servicio_ensayos_permitidos WHERE id_os = :id_os");
                $stWl->execute(['id_os' => $idOs]);
                $tieneWhitelistActiva = ((int)$stWl->fetchColumn() > 0);
            } catch (\Throwable $e) {
                $tieneWhitelistActiva = false;
            }
        }
        $stmtInsWl = $tieneWhitelistActiva
            ? $db->prepare("INSERT IGNORE INTO orden_servicio_ensayos_permitidos (id_os, id_cotizacion_detalle, creado_por) VALUES (:id_os, :id_det, :usr)")
            : null;
        $uidWl = (int)($_SESSION['usuario_id'] ?? 1);

        $insertados = 0;
        foreach ($ensayosActivos as $ens) {
            $ensNombre = trim((string)($ens['ensayo'] ?? ''));
            $ensNorm = self::normalizarClaveBusqueda($ensNombre);
            $idProdDirecto = !empty($ens['id_producto']) ? (int)$ens['id_producto'] : 0;
            $tieneCantFija = isset($ens['cantidad']) && $ens['cantidad'] !== '' && $ens['cantidad'] !== null && is_numeric($ens['cantidad']) && (float)$ens['cantidad'] > 0;
            $cantEnsVal = $tieneCantFija ? (float)$ens['cantidad'] : 1.0;
            $cantIlimVal = $tieneCantFija ? 0 : 1;
            $umEnsSync = !empty($ens['unidad_medida']) ? trim((string)$ens['unidad_medida']) : '';

            if ($idProdDirecto > 0 && isset($existProdIds[$idProdDirecto])) {
                $exRowMatch = $existByProdId[$idProdDirecto] ?? null;
                if ($exRowMatch) {
                    $sincronizarFilaExistente($exRowMatch, $tieneCantFija, $cantEnsVal, $cantIlimVal, $umEnsSync);
                }
                continue;
            }
            if ($idProdDirecto <= 0 && ($ensNorm === '' || isset($existDescNorm[$ensNorm]))) {
                $exRowMatch = $existByDescNorm[$ensNorm] ?? null;
                if ($exRowMatch) {
                    $sincronizarFilaExistente($exRowMatch, $tieneCantFija, $cantEnsVal, $cantIlimVal, $umEnsSync);
                }
                continue;
            }

            // 0. Coincidencia directa por ID del catálogo de productos
            $prodMatch = ($idProdDirecto > 0 && isset($indexById[$idProdDirecto]))
                ? $indexById[$idProdDirecto]
                : null;

            // 1. Coincidencia exacta normalizada
            if ($prodMatch === null) {
                $prodMatch = $indexNombre[$ensNorm] ?? null;
            }

            // 2. Coincidencia parcial / por prefijo o norma ASTM (ej. "ASTM C39", "ASTM D6938")
            if ($prodMatch === null) {
                $astmTokens = [];
                if (preg_match_all('/astm\s+[a-z]\s*\d+/i', $ensNorm, $mAstm)) {
                    foreach ($mAstm[0] as $tok) {
                        $astmTokens[] = (string)preg_replace('/\s+/', ' ', strtolower(trim($tok)));
                    }
                }
                $mejorScore = 0;
                foreach ($prodsNorm as $pn) {
                    $score = 0;
                    if ($pn['nc'] !== '' && (str_contains($pn['nc'], $ensNorm) || str_contains($ensNorm, $pn['nc']))) {
                        $score += 100;
                    }
                    foreach ($astmTokens as $tk) {
                        $tkCompact = str_replace(' ', '', $tk);
                        $hay = str_replace(' ', '', $pn['nc'] . ' ' . $pn['norma']);
                        if ($tkCompact !== '' && str_contains($hay, $tkCompact)) {
                            $score += 40;
                        }
                    }
                    // Penalizar paquetes compuestos ("considerando X cilindros", "por día", "puntual") cuando buscamos ensayo unitario
                    if (str_contains($pn['nc'], 'considerando') || str_contains($pn['nc'], 'laboratorio por dia') || str_contains($pn['nc'], 'laboratorio puntual')) {
                        $score -= 50;
                    }
                    if ($score > $mejorScore) {
                        $mejorScore = $score;
                        $prodMatch = $pn['prod'];
                    }
                }
                if ($mejorScore < 40) {
                    $prodMatch = null;
                }
            }

            $idProdMatch = $prodMatch ? (int)$prodMatch['id'] : null;
            if ($idProdMatch !== null && isset($existProdIds[$idProdMatch])) {
                $exRowMatch = $existByProdId[$idProdMatch] ?? null;
                if ($exRowMatch) {
                    $sincronizarFilaExistente($exRowMatch, $tieneCantFija, $cantEnsVal, $cantIlimVal, $umEnsSync);
                }
                continue;
            }

            $descFinal = $prodMatch && !empty($prodMatch['nombre_comercial'])
                ? trim((string)$prodMatch['nombre_comercial'])
                : $ensNombre;
            $normaFinal = $prodMatch && !empty($prodMatch['norma_astm'])
                ? trim((string)$prodMatch['norma_astm'])
                : (preg_match('/(ASTM\s+[A-Z0-9\/\-\s\(\)]+)/i', $ensNombre, $mN) ? trim($mN[1]) : 'N/A');

            $stmtIns->execute([
                'id_cot' => $idCotizacion,
                'id_prod' => $idProdMatch,
                'desc' => $descFinal,
                'cond' => $prodMatch['condiciones_muestra'] ?? null,
                'proc' => $prodMatch['procedimiento_muestreo'] ?? $normaFinal,
                'um' => !empty($ens['unidad_medida']) ? trim((string)$ens['unidad_medida']) : (!empty($prodMatch['unidad_medida']) ? $prodMatch['unidad_medida'] : 'Unidad'),
                'cod' => $prodMatch['codigo_servicio'] ?? null,
                'norma' => $normaFinal,
                'obs' => self::MARCADOR_OBSERVACION_INCLUIDO,
                'cant' => $cantEnsVal,
            ] + ($tieneColIlimitada ? ['cant_ilim' => $cantIlimVal] : []));
            $nuevoDetId = (int)$db->lastInsertId();
            if ($idProdMatch !== null) {
                $existProdIds[$idProdMatch] = true;
            }
            $existDescNorm[$ensNorm] = true;
            $insertados++;

            if ($stmtInsWl !== null && $nuevoDetId > 0) {
                $stmtInsWl->execute(['id_os' => $idOs, 'id_det' => $nuevoDetId, 'usr' => $uidWl]);
            }
        }

        // Asegurar también que cualquier ensayo del Anexo ya existente en cotizacion_detalles esté habilitado en la whitelist de la O/S
        if ($stmtInsWl !== null) {
            try {
                $sqlAnxExist = $tieneColFlag
                    ? "SELECT id FROM cotizacion_detalles WHERE id_cotizacion = :id_cot AND (es_incluido_anexo_mensual = 1 OR observaciones = :obs)"
                    : "SELECT id FROM cotizacion_detalles WHERE id_cotizacion = :id_cot AND observaciones = :obs";
                $stEx = $db->prepare($sqlAnxExist);
                $stEx->execute(['id_cot' => $idCotizacion, 'obs' => self::MARCADOR_OBSERVACION_INCLUIDO]);
                foreach ($stEx->fetchAll(\PDO::FETCH_COLUMN) as $detIdAnx) {
                    $stmtInsWl->execute(['id_os' => $idOs, 'id_det' => (int)$detIdAnx, 'usr' => $uidWl]);
                }
            } catch (\Throwable $e) {
            }
        }

        return $insertados;
    }

    /**
     * Retorna la estructura oficial por defecto del Anexo de Servicio Mensual.
     *
     * @return array<string, mixed>
     */
    public static function plantillaPorDefecto(): array
    {
        return [
            'tipo' => self::TIPO_ANEXO,
            'modalidad' => 'mensual',
            'titulo' => 'CYCSA  |  ANEXO TÉCNICO – ALCANCE MENSUAL',
            'descripcion_servicio' => 'Servicio mensual de laboratorio in situ (30 días) para muestreo, ejecución de ensayos de suelos, concreto y emisión de informes de ensayos para el control de calidad del proyecto.',
            'condiciones' => [
                ['label' => 'Personal:', 'valor' => 'Un técnico analista de laboratorio tipo B'],
                ['label' => 'Jornada:', 'valor' => 'Jornada de 63 horas diurnas semanales, con régimen de salidas catorcenales y autorización de una (1) hora extra por día. El servicio no incluye técnico de reemplazo durante los días de descanso correspondientes a la rotación del personal.'],
                ['label' => 'Alimentación y viáticos del técnico:', 'valor' => 'Incluida.'],
                ['label' => 'Hospedaje:', 'valor' => 'Incluido'],
                ['label' => 'Traslado de muestras:', 'valor' => 'Incluye traslado de muestras una vez por semana.'],
                ['label' => 'Horas extras', 'valor' => 'Las horas que excedan la jornada semanal contemplada en el servicio mensual tendrán un costo adicional de C$250.00 por hora, previa autorización del cliente y presentación del registro de asistencia debidamente firmado. La hora extra diaria contemplada en el servicio contratado no generará cobros adicionales.'],
                ['label' => 'Cancelación anticipada:', 'valor' => 'El servicio es mensual, mínimo C$ 7,400 por día.'],
                ['label' => 'Procesamiento posterior al retiro:', 'valor' => '50 % del valor mensual o costo unitario de ensayos de resistencia posterior a la finalización.'],
                ['label' => 'Exclusiones', 'valor' => 'Diseños de mezcla y ensayos fuera de los detallados en lista de ensayos.'],
                ['label' => 'Movilizaciones adicionales', 'valor' => 'Las movilizaciones adicionales solicitadas tendrán un costo de C$ 2,300.00 más IVA.'],
            ],
            'ensayos_intro' => 'Incluye realizar los siguientes ensayos in situ y ensayos de resistencia a compresión en el Laboratorio CYCSA.',
            'ensayos' => [
                ['categoria' => 'Agregados', 'ensayo' => 'Humedad en agregados, ASTM C566-25', 'incluido' => true],
                ['categoria' => 'Agregados', 'ensayo' => 'Absorción de Agregado Grueso – ASTM C127-25', 'incluido' => true],
                ['categoria' => 'Agregados', 'ensayo' => 'Absorción de Agregado Fino – ASTM C128-25', 'incluido' => true],
                ['categoria' => 'Agregados', 'ensayo' => 'Densidad relativa (gravedad específica) y absorción de agregado grueso – ASTM C127-25', 'incluido' => true],
                ['categoria' => 'Agregados', 'ensayo' => 'Densidad relativa (gravedad específica) y absorción de agregado fino ASTM C128-25', 'incluido' => true],
                ['categoria' => 'Agregados', 'ensayo' => 'Peso unitario PVSS, PVSC ASTM C29', 'incluido' => true],
                ['categoria' => 'Agregados', 'ensayo' => 'Granulometría y contenido de finos de agregados ASTM C136/C136M-25 ASTM C117-23', 'incluido' => true],
                ['categoria' => 'Concreto/Cilindro', 'ensayo' => 'Resistencia a Compresión del Concreto – ASTM C39/C39M-26', 'incluido' => true],
                ['categoria' => 'Concreto', 'ensayo' => 'Revenimiento del Concreto – ASTM C143/C143M-26b', 'incluido' => true],
                ['categoria' => 'Suelo', 'ensayo' => 'Contenido de Humedad en Suelos – ASTM D2216-19', 'incluido' => true],
                ['categoria' => 'Suelo', 'ensayo' => 'Gravedad Específica de Suelos (Picnómetro) – ASTM D854-23', 'incluido' => true],
                ['categoria' => 'Suelo', 'ensayo' => 'Granulometría de Suelos – ASTM D6913/D6913M-17 (2025)', 'incluido' => true],
                ['categoria' => 'Suelo', 'ensayo' => 'Límites de Atterberg de Suelos – ASTM D4318-26', 'incluido' => true],
                ['categoria' => 'Suelo', 'ensayo' => 'Compactación de Suelos (Proctor Estándar) – ASTM D698-12 (2021)', 'incluido' => true],
                ['categoria' => 'Suelo', 'ensayo' => 'Compactación de Suelos (Proctor Modificado) – ASTM D1557-12 (2021)', 'incluido' => true],
                ['categoria' => 'Suelo', 'ensayo' => 'Densidad y Humedad In Situ (Densímetro Nuclear) – ASTM D6938-23', 'incluido' => true],
                ['categoria' => 'Concreto', 'ensayo' => 'Temperatura del Concreto Fresco – ASTM C1064/C1064M-23', 'incluido' => true],
                ['categoria' => 'Viguetas', 'ensayo' => 'Resistencia a Flexión del Concreto (Tercer Punto) – ASTM C78/C78M-22', 'incluido' => true],
                ['categoria' => 'Mortero', 'ensayo' => 'Resistencia a Compresión de Morteros – ASTM C109/C109M-26a', 'incluido' => true],
                ['categoria' => 'Suelo', 'ensayo' => 'Resistencia a Compresión de Suelo-Cemento – ASTM D1633-17', 'incluido' => true],
            ],
            'recursos_entrega' => "Informe de ensayos en formato digital.\nCYCSA proporcionará en el sitio del proyecto todos los equipos y materiales necesarios para la realización de los ensayos.\nEl técnico analista de laboratorio presentará en el campo al representante autorizado por EL CLIENTE un informe preliminar inmediato a la realización de las pruebas y posteriormente se enviará informe formal de ensayos en formato pdf al correo designado por el cliente, pudiendo establecer cortes, semanales, quincenales o mensuales.",
            'responsabilidades_cliente' => 'El servicio no incluye vehículo para la movilización dentro del proyecto, área para la instalación del laboratorio ni vigilancia de las instalaciones. EL CLIENTE deberá proporcionar el vehículo, un espacio adecuado para la instalación de los equipos y herramientas de laboratorio, así como garantizar la vigilancia las 24 horas del día para la protección y seguridad de las instalaciones, equipos y materiales asignados por CYCSA al proyecto.',
            'incluir_seguridad_radiologica' => true,
            'seguridad_radiologica_intro' => 'Densímetro nuclear: El Cliente deberá suministrar un lugar adecuado para el almacenaje del densímetro nuclear; el lugar debe tener condiciones de seguridad física y de protección radiológica. A continuación, se detallan las condiciones mínimas que el operador y/o Técnico Analista de Laboratorio deberá verificar e informar a CYCSA que se cumpla con los siguientes:',
            'seguridad_radiologica_puntos' => [
                '1. No existirán personas que duerman o trabajen en los locales contiguos al área donde se almacenará temporalmente el equipo.',
                '2. Para el almacenamiento temporal de densímetros en la obra el cliente deberá asignar un bunker exclusivo mínimo 3mx3m la que deberá contar con suficientes medidas de seguridad física y de protección radiológica como son candados en las puertas, control de llaves, puertas con suficiente seguridad estructural, etc.',
                '3. Se requerirá la existencia de una persona de seguridad física (guardia de seguridad) que controle este local mientras los equipos se encuentren almacenados en el mismo.',
                '4. Se colocará temporalmente señalización de peligro radiactivo en la puerta del local seleccionado.',
            ],
            'seguridad_radiologica_cierre' => 'El equipo debe ser utilizado únicamente en el proyecto para el cuál ha sido contratado, de haber cambios el cliente deberá notificar a CYCSA con anticipación.',
        ];
    }

    /**
     * Retorna la estructura oficial por defecto del Anexo de Servicio Puntual.
     * Los productos/ensayos se agregan y quitan directamente desde el Catálogo de Productos.
     *
     * @return array<string, mixed>
     */
    public static function plantillaPorDefectoPuntual(): array
    {
        return [
            'tipo' => self::TIPO_ANEXO_PUNTUAL,
            'modalidad' => 'puntual',
            'titulo' => 'CYCSA  |  ANEXO TÉCNICO – ALCANCE PUNTUAL',
            'descripcion_servicio' => 'Servicio puntual de laboratorio y/o campo para muestreo, ejecución de ensayos y emisión de informes de resultados conforme a las normas ASTM/AASHTO aplicables y al alcance detallado en la presente oferta.',
            'condiciones' => [
                ['label' => 'Alcance:', 'valor' => 'Aplica únicamente a los productos y ensayos detallados en la lista de ensayos del presente anexo y/o en la tabla económica de la cotización.'],
                ['label' => 'Recepción de muestras:', 'valor' => 'Las muestras deberán entregarse debidamente identificadas conforme a los requisitos de cada norma técnica aplicable.'],
                ['label' => 'Emisión de informes:', 'valor' => 'Los informes de ensayo se entregan en formato digital (.PDF) al correo electrónico designado por el cliente.'],
                ['label' => 'Exclusiones:', 'valor' => 'Ensayos, muestreos o movilizaciones adicionales no contemplados en esta oferta se cotizarán por separado.'],
            ],
            'ensayos_intro' => 'Incluye la ejecución de los siguientes productos y ensayos del catálogo CYCSA:',
            'ensayos' => [],
            'recursos_entrega' => "Informe de ensayos en formato digital (.PDF).\nCYCSA ejecutará los ensayos incluidos bajo controles de calidad y trazabilidad metrológica conforme a ISO/IEC 17025.",
            'responsabilidades_cliente' => 'El cliente deberá suministrar la información técnica completa del proyecto, identificación correcta de muestras y acceso seguro al sitio en caso de ensayos o muestreos en campo.',
            'incluir_seguridad_radiologica' => false,
            'seguridad_radiologica_intro' => 'Densímetro nuclear: En caso de incluir ensayos con densímetro nuclear, el Cliente deberá garantizar condiciones adecuadas de seguridad física y protección radiológica durante la ejecución o resguardo temporal del equipo:',
            'seguridad_radiologica_puntos' => [
                '1. Mantener el perímetro despejado de personal ajeno durante las mediciones en campo.',
                '2. En caso de resguardo temporal en obra, asignar un espacio seguro con control de llaves y señalización radiológica.',
            ],
            'seguridad_radiologica_cierre' => 'El equipo debe ser utilizado únicamente en el proyecto para el cual ha sido contratado.',
        ];
    }

    /**
     * Vincula automáticamente los ensayos del anexo con el catálogo activo de productos (`productos`),
     * enriqueciendo cada ítem con `id_producto`, `codigo_servicio` y `norma_astm` cuando existe coincidencia.
     *
     * @param array<string, mixed> $anexo
     * @param array<int, array<string, mixed>> $productos
     * @return array<string, mixed>
     */
    public static function vincularEnsayosConCatalogo(array $anexo, array $productos): array
    {
        if (empty($anexo['ensayos']) || !is_array($anexo['ensayos']) || empty($productos)) {
            return $anexo;
        }

        $indexById = [];
        $indexNombre = [];
        $prodsNorm = [];
        foreach ($productos as $p) {
            if (!is_array($p) || empty($p['id'])) {
                continue;
            }
            $idP = (int)$p['id'];
            $indexById[$idP] = $p;
            $nc = self::normalizarClaveBusqueda((string)($p['nombre_comercial'] ?? ''));
            $es = self::normalizarClaveBusqueda((string)($p['ensayo_servicio'] ?? ''));
            if ($nc !== '' && !isset($indexNombre[$nc])) {
                $indexNombre[$nc] = $p;
            }
            if ($es !== '' && !isset($indexNombre[$es])) {
                $indexNombre[$es] = $p;
            }
            $prodsNorm[] = [
                'prod' => $p,
                'nc' => $nc,
                'es' => $es,
                'norma' => self::normalizarClaveBusqueda((string)($p['norma_astm'] ?? '')),
            ];
        }

        foreach ($anexo['ensayos'] as &$ens) {
            if (!is_array($ens)) {
                continue;
            }
            $idActual = !empty($ens['id_producto']) ? (int)$ens['id_producto'] : 0;
            $prodMatch = ($idActual > 0 && isset($indexById[$idActual])) ? $indexById[$idActual] : null;

            if ($prodMatch === null) {
                $ensNorm = self::normalizarClaveBusqueda((string)($ens['ensayo'] ?? ''));
                if ($ensNorm !== '') {
                    $prodMatch = $indexNombre[$ensNorm] ?? null;
                    if ($prodMatch === null) {
                        $astmTokens = [];
                        if (preg_match_all('/astm\s+[a-z]\s*\d+/i', $ensNorm, $mAstm)) {
                            foreach ($mAstm[0] as $tok) {
                                $astmTokens[] = (string)preg_replace('/\s+/', ' ', strtolower(trim($tok)));
                            }
                        }
                        $mejorScore = 0;
                        foreach ($prodsNorm as $pn) {
                            $score = 0;
                            if ($pn['nc'] !== '' && (str_contains($pn['nc'], $ensNorm) || str_contains($ensNorm, $pn['nc']))) {
                                $score += 100;
                            }
                            foreach ($astmTokens as $tk) {
                                $tkCompact = str_replace(' ', '', $tk);
                                $hay = str_replace(' ', '', $pn['nc'] . ' ' . $pn['norma']);
                                if ($tkCompact !== '' && str_contains($hay, $tkCompact)) {
                                    $score += 40;
                                }
                            }
                            if (str_contains($pn['nc'], 'considerando') || str_contains($pn['nc'], 'laboratorio por dia') || str_contains($pn['nc'], 'laboratorio puntual')) {
                                $score -= 50;
                            }
                            if ($score > $mejorScore) {
                                $mejorScore = $score;
                                $prodMatch = $pn['prod'];
                            }
                        }
                        if ($mejorScore < 40) {
                            $prodMatch = null;
                        }
                    }
                }
            }

            if ($prodMatch !== null) {
                $ens['id_producto'] = (int)$prodMatch['id'];
                if (empty($ens['codigo_servicio']) && !empty($prodMatch['codigo_servicio'])) {
                    $ens['codigo_servicio'] = trim((string)$prodMatch['codigo_servicio']);
                }
                if (empty($ens['norma_astm']) && !empty($prodMatch['norma_astm'])) {
                    $ens['norma_astm'] = trim((string)$prodMatch['norma_astm']);
                }
                if (empty($ens['categoria']) && !empty($prodMatch['matriz_tipo'])) {
                    $ens['categoria'] = trim((string)$prodMatch['matriz_tipo']);
                }
                if (empty($ens['unidad_medida']) && !empty($prodMatch['unidad_medida'])) {
                    $ens['unidad_medida'] = trim((string)$prodMatch['unidad_medida']);
                }
            }
        }
        unset($ens);

        return $anexo;
    }

    public static function esAnexoPuntualJson(?string $raw): bool
    {
        if ($raw === null) {
            return false;
        }
        $trim = trim($raw);
        if ($trim === '' || $trim[0] !== '{') {
            return false;
        }
        $dec = json_decode($trim, true);
        if (!is_array($dec)) {
            return false;
        }
        $tipo = (string)($dec['tipo'] ?? '');
        return $tipo === self::TIPO_ANEXO_PUNTUAL
            || ($tipo === self::TIPO_ANEXO && (($dec['modalidad'] ?? '') === 'puntual'));
    }

    public static function esAnexoMensualJson(?string $raw): bool
    {
        if ($raw === null) {
            return false;
        }
        $trim = trim($raw);
        if ($trim === '' || $trim[0] !== '{') {
            return false;
        }
        $dec = json_decode($trim, true);
        return is_array($dec) && in_array(($dec['tipo'] ?? ''), [self::TIPO_ANEXO, self::TIPO_ANEXO_PUNTUAL], true);
    }

    /**
     * Decodifica el JSON del Anexo Técnico (Mensual o Puntual) o devuelve la plantilla por defecto según modalidad.
     *
     * @return array<string, mixed>
     */
    public static function decodificar(?string $raw, bool $esMensual = true): array
    {
        $esPuntualRaw = self::esAnexoPuntualJson($raw);
        $def = ($esPuntualRaw || !$esMensual)
            ? self::plantillaPorDefectoPuntual()
            : self::plantillaPorDefecto();
        if (!self::esAnexoMensualJson($raw)) {
            return $def;
        }
        $dec = json_decode((string)$raw, true);
        if (!is_array($dec)) {
            return $def;
        }
        return array_merge($def, $dec);
    }

    /**
     * Construye la estructura normalizada del Anexo Técnico (Mensual o Puntual) desde los campos POST del formulario.
     *
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    public static function construirDesdePost(array $datos, ?bool $esMensual = null): array
    {
        $am = isset($datos['anexo_mensual']) && is_array($datos['anexo_mensual']) ? $datos['anexo_mensual'] : [];
        if ($esMensual === null) {
            if (array_key_exists('es_mensual', $datos)) {
                $rawM = $datos['es_mensual'];
                $esMensual = ($rawM === 1 || $rawM === '1' || $rawM === 'on' || $rawM === true);
            } else {
                $esMensual = (($am['modalidad'] ?? 'mensual') !== 'puntual');
            }
        }
        $def = $esMensual ? self::plantillaPorDefecto() : self::plantillaPorDefectoPuntual();
        if (empty($am)) {
            return $def;
        }

        $titulo = trim((string)($am['titulo'] ?? $def['titulo']));
        $desc = trim((string)($am['descripcion_servicio'] ?? $def['descripcion_servicio']));
        $ensIntro = trim((string)($am['ensayos_intro'] ?? $def['ensayos_intro']));
        $recEnt = trim((string)($am['recursos_entrega'] ?? $def['recursos_entrega']));
        $respCli = trim((string)($am['responsabilidades_cliente'] ?? $def['responsabilidades_cliente']));
        $incRad = !empty($am['incluir_seguridad_radiologica']);
        $radIntro = trim((string)($am['seguridad_radiologica_intro'] ?? $def['seguridad_radiologica_intro']));
        $radCierre = trim((string)($am['seguridad_radiologica_cierre'] ?? $def['seguridad_radiologica_cierre']));

        // Condiciones (pares etiqueta/valor) — iterando por claves reales para soportar eliminaciones intermedias
        $condiciones = [];
        $condLabels = is_array($am['cond_label'] ?? null) ? $am['cond_label'] : [];
        $condValores = is_array($am['cond_valor'] ?? null) ? $am['cond_valor'] : [];
        $keysC = array_values(array_unique(array_merge(array_keys($condLabels), array_keys($condValores))));
        foreach ($keysC as $kc) {
            $lbl = trim((string)($condLabels[$kc] ?? ''));
            $val = trim((string)($condValores[$kc] ?? ''));
            if ($lbl !== '' || $val !== '') {
                $condiciones[] = ['label' => $lbl, 'valor' => $val];
            }
        }
        if (empty($condiciones) && empty($am['condiciones_presente'])) {
            $condiciones = $def['condiciones'];
        }

        // Ensayos / Productos incluidos (soporta id_producto del catálogo y claves no contiguas tras agregar/quitar)
        $ensayos = [];
        $ensCats = is_array($am['ensayo_categoria'] ?? null) ? $am['ensayo_categoria'] : [];
        $ensNoms = is_array($am['ensayo_nombre'] ?? null) ? $am['ensayo_nombre'] : [];
        $ensActivos = is_array($am['ensayo_incluido'] ?? null) ? $am['ensayo_incluido'] : [];
        $ensProdIds = is_array($am['ensayo_id_producto'] ?? null) ? $am['ensayo_id_producto'] : [];
        $ensCodigos = is_array($am['ensayo_codigo'] ?? null) ? $am['ensayo_codigo'] : [];
        $ensNormas = is_array($am['ensayo_norma'] ?? null) ? $am['ensayo_norma'] : [];
        $ensCants = is_array($am['ensayo_cantidad'] ?? null) ? $am['ensayo_cantidad'] : [];
        $ensUnidades = is_array($am['ensayo_unidad'] ?? null) ? $am['ensayo_unidad'] : [];
        $keysE = array_values(array_unique(array_merge(
            array_keys($ensCats),
            array_keys($ensNoms),
            array_keys($ensProdIds)
        )));
        foreach ($keysE as $ke) {
            $cat = trim((string)($ensCats[$ke] ?? ''));
            $nom = trim((string)($ensNoms[$ke] ?? ''));
            if ($cat === '' && $nom === '') {
                continue;
            }
            $activo = !array_key_exists($ke, $ensActivos)
                ? true
                : (!empty($ensActivos[$ke]) && (string)$ensActivos[$ke] !== '0');
            $prodId = !empty($ensProdIds[$ke]) ? (int)$ensProdIds[$ke] : 0;
            $cod = trim((string)($ensCodigos[$ke] ?? ''));
            $nor = trim((string)($ensNormas[$ke] ?? ''));
            $uni = trim((string)($ensUnidades[$ke] ?? ''));
            $rawCant = trim((string)($ensCants[$ke] ?? ''));
            $cantVal = ($rawCant !== '' && is_numeric($rawCant) && (float)$rawCant > 0)
                ? (float)$rawCant
                : null;
            $item = [
                'categoria' => $cat !== '' ? $cat : 'General',
                'ensayo' => $nom,
                'incluido' => $activo,
                'cantidad' => $cantVal,
            ];
            if ($uni !== '') {
                $item['unidad_medida'] = $uni;
            }
            if ($prodId > 0) {
                $item['id_producto'] = $prodId;
            }
            if ($cod !== '') {
                $item['codigo_servicio'] = $cod;
            }
            if ($nor !== '') {
                $item['norma_astm'] = $nor;
            }
            $ensayos[] = $item;
        }
        if (empty($ensayos) && empty($am['ensayos_presente']) && $esMensual) {
            $ensayos = $def['ensayos'];
        }

        // Puntos de seguridad radiológica (1 por línea en textarea)
        $radPuntosRaw = (string)($am['seguridad_radiologica_puntos_texto'] ?? '');
        $radPuntos = [];
        if (trim($radPuntosRaw) !== '') {
            foreach (preg_split('/\r\n|\r|\n/', $radPuntosRaw) ?: [] as $linea) {
                $l = trim($linea);
                if ($l !== '') {
                    $radPuntos[] = $l;
                }
            }
        }
        if (empty($radPuntos)) {
            $radPuntos = $def['seguridad_radiologica_puntos'];
        }

        return [
            'tipo' => $esMensual ? self::TIPO_ANEXO : self::TIPO_ANEXO_PUNTUAL,
            'modalidad' => $esMensual ? 'mensual' : 'puntual',
            'titulo' => $titulo !== '' ? $titulo : $def['titulo'],
            'descripcion_servicio' => $desc !== '' ? $desc : $def['descripcion_servicio'],
            'condiciones' => $condiciones,
            'ensayos_intro' => $ensIntro !== '' ? $ensIntro : $def['ensayos_intro'],
            'ensayos' => $ensayos,
            'recursos_entrega' => $recEnt !== '' ? $recEnt : $def['recursos_entrega'],
            'responsabilidades_cliente' => $respCli !== '' ? $respCli : $def['responsabilidades_cliente'],
            'incluir_seguridad_radiologica' => $incRad,
            'seguridad_radiologica_intro' => $radIntro !== '' ? $radIntro : $def['seguridad_radiologica_intro'],
            'seguridad_radiologica_puntos' => $radPuntos,
            'seguridad_radiologica_cierre' => $radCierre !== '' ? $radCierre : $def['seguridad_radiologica_cierre'],
        ];
    }

    /**
     * @param array<string, mixed> $anexo
     */
    public static function codificar(array $anexo): string
    {
        $esPuntual = (($anexo['modalidad'] ?? '') === 'puntual')
            || (($anexo['tipo'] ?? '') === self::TIPO_ANEXO_PUNTUAL);
        $anexo['tipo'] = $esPuntual ? self::TIPO_ANEXO_PUNTUAL : self::TIPO_ANEXO;
        $anexo['modalidad'] = $esPuntual ? 'puntual' : 'mensual';
        return (string)json_encode($anexo, JSON_UNESCAPED_UNICODE);
    }

    public static function renderEstilos(bool $esPdf = false): string
    {
        $fontSize = $esPdf ? '8.4px' : '12.5px';
        $titleSize = $esPdf ? '10.5px' : '15px';
        $secSize = $esPdf ? '9px' : '13px';
        $padCell = $esPdf ? '4px 6px' : '7px 11px';

        return "
        .anx-mensual-doc {
            font-family: 'DejaVu Sans', 'Inter', Arial, sans-serif;
            font-size: {$fontSize};
            color: #111827;
            line-height: 1.42;
            width: 100%;
            background: transparent;
        }
        .anx-mensual-banner {
            background: rgba(31, 56, 100, 0.92);
            color: #ffffff;
            font-weight: 700;
            font-size: {$titleSize};
            padding: " . ($esPdf ? '6px 9px' : '10px 14px') . ";
            letter-spacing: 0.4px;
            text-transform: uppercase;
            border: 1px solid #1F3864;
        }
        .anx-mensual-sec {
            background: rgba(232, 238, 247, 0.55);
            color: #1F3864;
            font-weight: 700;
            font-size: {$secSize};
            padding: " . ($esPdf ? '4.5px 8px' : '7px 12px') . ";
            border: 1px solid #94a3b8;
            border-top: none;
        }
        .anx-mensual-body {
            border: 1px solid #94a3b8;
            border-top: none;
            padding: " . ($esPdf ? '5px 8px' : '9px 12px') . ";
            background: transparent;
        }
        .anx-mensual-body p {
            margin: 0 0 5px 0;
        }
        .anx-mensual-body p:last-child {
            margin-bottom: 0;
        }
        .anx-mensual-table {
            width: 100%;
            border-collapse: collapse;
            background: transparent;
        }
        .anx-mensual-table th,
        .anx-mensual-table td {
            border: 1px solid #94a3b8;
            padding: {$padCell};
            vertical-align: top;
            text-align: left;
            background: transparent;
        }
        .anx-mensual-table thead th {
            background: rgba(241, 245, 249, 0.55);
            color: #1F3864;
            font-weight: 700;
        }
        .anx-mensual-k {
            width: 28%;
            font-weight: 700;
            background: rgba(248, 250, 252, 0.45) !important;
            color: #1e293b;
        }
        .anx-mensual-num {
            width: 7%;
            text-align: center !important;
            font-weight: 600;
            color: #334155;
        }
        .anx-mensual-cat {
            width: 23%;
            font-weight: 600;
            color: #1F3864;
        }
        .anx-mensual-rad-list {
            margin: 4px 0 6px 0;
            padding-left: 14px;
            list-style: none;
        }
        .anx-mensual-rad-list li {
            margin-bottom: 3px;
        }
        ";
    }

    /**
     * Renderiza el Anexo Técnico – Alcance Mensual con la estructura exacta del documento oficial.
     *
     * @param array<string, mixed> $anexo
     */
    public static function renderHtml(array $anexo, bool $esPdf = false): string
    {
        $esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        $titulo = trim((string)($anexo['titulo'] ?? 'CYCSA  |  ANEXO TÉCNICO – ALCANCE MENSUAL'));
        $desc = trim((string)($anexo['descripcion_servicio'] ?? ''));
        $condiciones = is_array($anexo['condiciones'] ?? null) ? $anexo['condiciones'] : [];
        $ensIntro = trim((string)($anexo['ensayos_intro'] ?? ''));
        $ensayosAll = is_array($anexo['ensayos'] ?? null) ? $anexo['ensayos'] : [];
        $ensayosIncluidos = array_values(array_filter($ensayosAll, static fn($e): bool => is_array($e) && (!array_key_exists('incluido', $e) || !empty($e['incluido']))));
        $recEnt = trim((string)($anexo['recursos_entrega'] ?? ''));
        $respCli = trim((string)($anexo['responsabilidades_cliente'] ?? ''));
        $incRad = !array_key_exists('incluir_seguridad_radiologica', $anexo) || !empty($anexo['incluir_seguridad_radiologica']);
        $radIntro = trim((string)($anexo['seguridad_radiologica_intro'] ?? ''));
        $radPuntos = is_array($anexo['seguridad_radiologica_puntos'] ?? null) ? $anexo['seguridad_radiologica_puntos'] : [];
        $radCierre = trim((string)($anexo['seguridad_radiologica_cierre'] ?? ''));

        $html = '<div class="anx-mensual-doc">';
        $html .= '<div class="anx-mensual-banner">' . $esc($titulo) . '</div>';

        // 1. Descripción del servicio
        $html .= '<div class="anx-mensual-sec">1. Descripción del servicio.</div>';
        $html .= '<div class="anx-mensual-body"><p>' . nl2br($esc($desc)) . '</p></div>';

        // 2. Condiciones del servicio
        $html .= '<div class="anx-mensual-sec">2. Condiciones del servicio.</div>';
        $html .= '<table class="anx-mensual-table" style="border-top: none;">';
        foreach ($condiciones as $c) {
            if (!is_array($c)) {
                continue;
            }
            $lbl = trim((string)($c['label'] ?? ''));
            $val = trim((string)($c['valor'] ?? ''));
            if ($lbl === '' && $val === '') {
                continue;
            }
            $html .= '<tr>';
            $html .= '<td class="anx-mensual-k">' . $esc($lbl) . '</td>';
            $html .= '<td>' . nl2br($esc($val)) . '</td>';
            $html .= '</tr>';
        }
        $html .= '</table>';

        // 3. Ensayos incluidos en el servicio
        $html .= '<div class="anx-mensual-sec">3. Productos y ensayos incluidos en el servicio.</div>';
        if ($ensIntro !== '') {
            $html .= '<div class="anx-mensual-body"><p>' . nl2br($esc($ensIntro)) . '</p></div>';
        }
        $html .= '<table class="anx-mensual-table">';
        $html .= '<thead><tr><th class="anx-mensual-num">N.º</th><th class="anx-mensual-cat">Categoría</th><th>Producto / Ensayo incluido.</th><th style="width: 18%; text-align: center;">Cantidad</th></tr></thead>';
        $html .= '<tbody>';
        $n = 1;
        $fontInfin = $esPdf ? '11.5px' : '15px';
        foreach ($ensayosIncluidos as $ens) {
            $cat = trim((string)($ens['categoria'] ?? ''));
            $nom = trim((string)($ens['ensayo'] ?? ''));
            if ($cat === '' && $nom === '') {
                continue;
            }
            $tieneCant = isset($ens['cantidad']) && $ens['cantidad'] !== '' && $ens['cantidad'] !== null && is_numeric($ens['cantidad']) && (float)$ens['cantidad'] > 0;
            if ($tieneCant) {
                $valC = (float)$ens['cantidad'];
                $cantDisplay = (abs($valC - round($valC)) < 0.0001)
                    ? number_format(round($valC), 0, '.', '')
                    : rtrim(rtrim(number_format($valC, 2, '.', ''), '0'), '.');
                $uniDisplay = trim((string)($ens['unidad_medida'] ?? '')) ?: 'Unidad';
                $cantHtml = '<strong>' . $esc($cantDisplay) . '</strong> <span style="font-weight:600; color:#334155;">' . $esc($uniDisplay) . '</span>';
            } else {
                $cantHtml = '<span title="Cantidad ilimitada" style="font-size:' . $fontInfin . '; font-weight:700; color:#1F3864;">&infin;</span>';
            }
            $html .= '<tr>';
            $html .= '<td class="anx-mensual-num">' . $n++ . '</td>';
            $html .= '<td class="anx-mensual-cat">' . $esc($cat) . '</td>';
            $html .= '<td>' . $esc($nom) . '</td>';
            $html .= '<td style="text-align:center; font-weight:700;">' . $cantHtml . '</td>';
            $html .= '</tr>';
        }
        if ($n === 1) {
            $html .= '<tr><td colspan="4" style="text-align:center; color:#64748b;">Según detalle de productos y servicios de la oferta económica.</td></tr>';
        }
        $html .= '</tbody></table>';

        // 4. Recursos asignados y entrega de informes de ensayos
        $html .= '<div class="anx-mensual-sec">4. Recursos asignados y entrega de informes de ensayos.</div>';
        $html .= '<div class="anx-mensual-body">';
        $parrafosRec = array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $recEnt) ?: []));
        foreach ($parrafosRec as $pRec) {
            $html .= '<p>' . $esc($pRec) . '</p>';
        }
        $html .= '</div>';

        // 5. Recursos y responsabilidades del cliente
        $html .= '<div class="anx-mensual-sec">5. Recursos y responsabilidades del cliente.</div>';
        $html .= '<div class="anx-mensual-body"><p>' . nl2br($esc($respCli)) . '</p></div>';

        // 6. Condiciones de seguridad radiológica
        if ($incRad) {
            $html .= '<div class="anx-mensual-sec">6. Condiciones de seguridad radiológica.</div>';
            $html .= '<div class="anx-mensual-body">';
            if ($radIntro !== '') {
                $html .= '<p>' . nl2br($esc($radIntro)) . '</p>';
            }
            if (!empty($radPuntos)) {
                $html .= '<ul class="anx-mensual-rad-list">';
                foreach ($radPuntos as $pt) {
                    $html .= '<li>' . $esc((string)$pt) . '</li>';
                }
                $html .= '</ul>';
            }
            if ($radCierre !== '') {
                $html .= '<p><strong>' . nl2br($esc($radCierre)) . '</strong></p>';
            }
            $html .= '</div>';
        }

        $html .= '</div>';
        return $html;
    }

    /**
     * Renderiza el anexo técnico de una cotización (soporta Anexo Mensual estructurado o texto/HTML legado).
     *
     * @param array<string, mixed> $cotizacion
     */
    public static function renderDesdeCotizacion(array $cotizacion, bool $esPdf = false): string
    {
        $raw = trim((string)($cotizacion['anexo_tecnico'] ?? ''));
        $esMensual = !empty($cotizacion['es_mensual']) && (int)$cotizacion['es_mensual'] === 1;
        $incluir = !empty($cotizacion['incluir_anexo_tecnico']);

        if (self::esAnexoMensualJson($raw)) {
            if (!$incluir) {
                return '';
            }
            $anexo = self::decodificar($raw, $esMensual);
            return '<style>' . self::renderEstilos($esPdf) . '</style>' . self::renderHtml($anexo, $esPdf);
        }

        // Si es servicio mensual y se solicitó incluir anexo pero aún no tiene texto guardado, renderizar plantilla oficial
        if ($esMensual && $incluir && $raw === '') {
            return '<style>' . self::renderEstilos($esPdf) . '</style>' . self::renderHtml(self::plantillaPorDefecto(), $esPdf);
        }

        // Retrocompatibilidad: cotizaciones anteriores con anexo HTML/texto plano
        if ($incluir && $raw !== '') {
            return $raw;
        }

        return '';
    }
}
