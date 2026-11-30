<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class ControlCalidadReplicasTest extends TestCase {
    public function testNormalizaSufijoRelacionYEvitaDuplicados(): void {
        $filas = [
            ['Código laboratorio' => 'MC-0001-26', 'Carga (lb)' => '100'],
            ['Código laboratorio' => 'MC-0002-26', 'Carga (lb)' => '200'],
            ['Código laboratorio' => 'codigo-manipulado', '_es_replica' => true, '_muestra_origen' => 'MC-0001-26', 'Carga (lb)' => '102'],
            ['Código laboratorio' => 'MC-0001-26-CR', '_es_replica' => true, '_muestra_origen' => 'MC-0001-26', 'Carga (lb)' => '999'],
            ['Código laboratorio' => 'MC-9999-26-CR', '_es_replica' => true, '_muestra_origen' => 'MC-9999-26'],
        ];

        $normalizadas = normalizarReplicasMatriz($filas);

        $this->assertCount(3, $normalizadas);
        $this->assertSame('MC-0001-26-CR', $normalizadas[2]['Código laboratorio']);
        $this->assertTrue($normalizadas[2]['_es_replica']);
        $this->assertSame('MC-0001-26', $normalizadas[2]['_muestra_origen']);
        $this->assertSame('102', $normalizadas[2]['Carga (lb)']);
    }

    public function testAgrupaOriginalReplicaYCalculaDiferenciasNumericas(): void {
        $pares = obtenerParesControlCalidad([
            ['Código laboratorio' => 'MS-0042-26', 'Carga (lb)' => '100', 'Observación' => 'Original'],
            ['Código laboratorio' => 'MS-0042-26-CR', '_es_replica' => true, '_muestra_origen' => 'MS-0042-26', 'Carga (lb)' => '105', 'Observación' => 'Réplica'],
        ]);

        $this->assertCount(1, $pares);
        $this->assertSame('MS-0042-26', $pares[0]['codigo_original']);
        $this->assertSame('MS-0042-26-CR', $pares[0]['codigo_replica']);
        $this->assertSame(5.0, $pares[0]['diferencias']['Carga (lb)']['diferencia']);
        $this->assertSame(5.0, $pares[0]['diferencias']['Carga (lb)']['diferencia_porcentual']);
        $this->assertArrayNotHasKey('Observación', $pares[0]['diferencias']);
    }

    public function testReplicaEsExcluidaDeImpresionPdfYEnvioAlCliente(): void {
        $filasPublicas = filtrarFilasPublicasMatriz([
            ['Código laboratorio' => 'MC-0001-26', 'Resultado' => '98.5'],
            ['Código laboratorio' => 'MC-0001-26-CR', '_es_replica' => true, '_muestra_origen' => 'MC-0001-26', 'Resultado' => '99.1'],
            ['Código laboratorio' => 'MC-0002-26', 'Resultado' => '101.0'],
            ['Código laboratorio' => 'MC-0002-26-CR', 'Resultado' => '100.8'],
        ]);

        $this->assertCount(2, $filasPublicas);
        $this->assertSame(['MC-0001-26', 'MC-0002-26'], array_column($filasPublicas, 'Código laboratorio'));

        $vistaImpresion = file_get_contents(dirname(__DIR__, 2) . '/app/Modulos/Operaciones/Vistas/matriz_print.php');
        $helpers = file_get_contents(dirname(__DIR__, 2) . '/app/Helpers/funciones.php');
        $controlador = file_get_contents(dirname(__DIR__, 2) . '/app/Modulos/Operaciones/Controladores/OperacionesControlador.php');
        $this->assertStringContainsString('filtrarFilasPublicasMatriz($resultados)', $vistaImpresion);
        $this->assertGreaterThanOrEqual(2, substr_count($helpers, 'filtrarFilasPublicasMatriz($resultados)'));
        $this->assertStringContainsString('filtrarFilasPublicasMatriz(is_array($resultados)', $controlador);
    }

    public function testVistaMatrizIncluyeSelectorYPersistenciaDeRelacion(): void {
        $vista = file_get_contents(dirname(__DIR__, 2) . '/app/Modulos/Operaciones/Vistas/captura_matriz.php');
        $vistaOS = file_get_contents(dirname(__DIR__, 2) . '/app/Modulos/OrdenesServicio/Vistas/index.php');
        $vistaHS = file_get_contents(dirname(__DIR__, 2) . '/app/Modulos/HojasServicio/Vistas/index.php');
        $partialDist = file_get_contents(dirname(__DIR__, 2) . '/app/Modulos/HojasServicio/Vistas/partials/distribuidor_muestras_productos_rtfm13.php');
        $controlador = file_get_contents(dirname(__DIR__, 2) . '/app/Modulos/Operaciones/Controladores/OperacionesControlador.php');
        $rutas = file_get_contents(dirname(__DIR__, 2) . '/rutas/web.php');

        // La selección de réplicas (-CR) se realiza desde el RT-FM-13 al agregar muestras (no desde Captura Técnica)
        $this->assertStringContainsString('chk-replica-rtfm13', $vistaOS);
        $this->assertStringContainsString('chk-replica-rtfm13', $vistaHS);
        $this->assertStringContainsString('toggleReplicaFilaRTFM13', $partialDist);
        $this->assertStringContainsString('aplicarCantidadReplicasRTFM13', $partialDist);
        $this->assertStringNotContainsString('className = \'replica-selector\'', $vista, 'Captura Técnica no debe permitir elegir/crear réplicas; las hereda del RT-FM-13.');
        $this->assertStringContainsString('_muestra_origen', $vista);
        $this->assertStringContainsString('normalizarReplicasMatriz', $controlador);
        $this->assertStringContainsString("'/control-calidad'", $rutas);
        $this->assertStringContainsString("'/control-calidad/ver'", $rutas);
        $this->assertStringContainsString("'/control-calidad/evaluar-replica'", $rutas);
    }

    public function testVistaControlCalidadRenderizaComparacionInterna(): void {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        $_SESSION['csrf_token'] = 'csrf-prueba';
        $detalle = [
            'id' => 10,
            'codigo_os' => 'OS-2026-001',
            'descripcion_ensayo' => 'Compresión',
            'norma_astm' => 'ASTM C39',
        ];
        $metaOficial = [
            'cliente_nombre' => 'Cliente Prueba',
            'proyecto' => 'Proyecto Interno',
            'ensayo_realizado' => 'Compresión',
            'codigo_formato' => 'CYCSA-RT-FM-22'
        ];
        $codigoInformeConsecutivo = 'CYCSA-INF-MC-0001-26';
        $columnas = ['Código laboratorio', 'Carga (lb)'];
        $filas = [
            ['Código laboratorio' => 'MC-0001-26', 'Carga (lb)' => '100.0'],
            ['Código laboratorio' => 'MC-0001-26-CR', '_es_replica' => true, '_muestra_origen' => 'MC-0001-26', 'Carga (lb)' => '102.0']
        ];
        $pares = [[
            'id' => 10,
            'codigo_original' => 'MC-0001-26',
            'codigo_replica' => 'MC-0001-26-CR',
            'diferencias' => [
                'Carga (lb)' => ['original' => 100.0, 'replica' => 102.0, 'diferencia' => 2.0, 'diferencia_porcentual' => 2.0],
            ],
            'evaluacion' => ['estado' => 'pendiente', 'observaciones' => '', 'usuario' => '', 'fecha' => ''],
        ]];

        ob_start();
        include dirname(__DIR__, 2) . '/app/Modulos/Operaciones/Vistas/control_calidad_detalle.php';
        $html = ob_get_clean();

        $this->assertStringContainsString('MC-0001-26-CR', $html);
        $this->assertStringContainsString('Carga (lb)', $html);
        $this->assertStringContainsString('Guardar evaluación', $html);
        $this->assertStringContainsString('csrf-prueba', $html);
        $this->assertStringContainsString('Volver a la Lista de Controles', $html);
    }

    public function testVistaControlCalidadRenderizaInformeCompletoConMatrizYMetadatos(): void {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        $_SESSION['csrf_token'] = 'csrf-token-123';
        $informes = [[
            'detalle' => [
                'id' => 45,
                'codigo_os' => 'OS-2026-0099',
                'descripcion_ensayo' => 'Compresión de Cilindros ASTM C39',
                'norma_astm' => 'ASTM C39'
            ],
            'schemaInfo' => [],
            'metaOficial' => [
                'cliente_nombre' => 'CEMEX Nicaragua S.A.',
                'proyecto' => 'Planta San Rafael',
                'cliente_direccion' => 'Carretera Norte Km 11',
                'ubicacion' => 'Punto A-10',
                'fecha_muestreo' => '2026-09-29',
                'fecha_ingreso' => '2026-09-29',
                'fecha_ejecucion' => '2026-09-30',
                'fecha_emision' => '2026-09-30',
                'tipo_muestra' => 'Cilindros de Concreto 6x12',
                'procedimiento_muestreo' => 'CYCSA-PE-05',
                'muestra_tomada_por' => 'Personal CYCSA',
                'metodo_muestreo' => 'ASTM C39',
                'codigo_formato' => 'CYCSA-RT-FM-22 A',
                'ensayo_realizado' => 'Compresión de Cilindros de Concreto'
            ],
            'codigoInformeConsecutivo' => 'CYCSA-INF-MC-0001-0002-26',
            'columnas' => ['Código laboratorio', 'Nombre muestra', 'Carga (lb)', 'R. Compresión (lb/in²)'],
            'filas' => [
                ['Código laboratorio' => 'MC-0001-26', 'Nombre muestra' => 'Cilindro 1', 'Carga (lb)' => '95000', 'R. Compresión (lb/in²)' => '3360'],
                ['Código laboratorio' => 'MC-0001-26-CR', 'Nombre muestra' => 'Cilindro 1 (Réplica CR)', '_es_replica' => true, '_muestra_origen' => 'MC-0001-26', 'Carga (lb)' => '95800', 'R. Compresión (lb/in²)' => '3388'],
                ['Código laboratorio' => 'MC-0002-26', 'Nombre muestra' => 'Cilindro 2', 'Carga (lb)' => '98000', 'R. Compresión (lb/in²)' => '3466'],
            ],
            'pares' => [[
                'id' => 45,
                'codigo_original' => 'MC-0001-26',
                'codigo_replica' => 'MC-0001-26-CR',
                'diferencias' => [
                    'Carga (lb)' => ['original' => 95000.0, 'replica' => 95800.0, 'diferencia' => 800.0, 'diferencia_porcentual' => 0.84],
                ],
                'evaluacion' => ['estado' => 'conforme', 'observaciones' => 'Dentro de tolerancia de repetibilidad ASTM', 'usuario' => 'Ing. Supervisor', 'fecha' => '2026-09-30 13:00:00']
            ]]
        ]];

        // 1. Probar que el listado maestro de controles renderiza la tabla y los enlaces de redirección
        ob_start();
        include dirname(__DIR__, 2) . '/app/Modulos/Operaciones/Vistas/control_calidad_replicas.php';
        $htmlLista = ob_get_clean();

        $this->assertStringContainsString('CEMEX Nicaragua S.A.', $htmlLista);
        $this->assertStringContainsString('Planta San Rafael', $htmlLista);
        $this->assertStringContainsString('CYCSA-INF-MC-0001-0002-26', $htmlLista);
        $this->assertStringContainsString('OS-2026-0099', $htmlLista);
        $this->assertStringContainsString('CYCSA-RT-FM-22 A', $htmlLista);
        $this->assertStringContainsString('tablaMaestraControles', $htmlLista);
        $this->assertStringContainsString('row-control-45', $htmlLista);
        $this->assertStringContainsString('/control-calidad/ver?id_detalle=45', $htmlLista);
        $this->assertStringContainsString('filtroTextoControles', $htmlLista);

        // 2. Probar que la vista dedicada de detalle renderiza la matriz técnica oficial completa con réplicas
        $detalle = $informes[0]['detalle'];
        $metaOficial = $informes[0]['metaOficial'];
        $codigoInformeConsecutivo = $informes[0]['codigoInformeConsecutivo'];
        $columnas = $informes[0]['columnas'];
        $filas = $informes[0]['filas'];
        $pares = $informes[0]['pares'];

        ob_start();
        include dirname(__DIR__, 2) . '/app/Modulos/Operaciones/Vistas/control_calidad_detalle.php';
        $htmlDetalle = ob_get_clean();

        $this->assertStringContainsString('CEMEX Nicaragua S.A.', $htmlDetalle);
        $this->assertStringContainsString('MC-0001-26-CR', $htmlDetalle);
        $this->assertStringContainsString('MC-0002-26', $htmlDetalle);
        $this->assertStringContainsString('RÉPLICA', $htmlDetalle);
        $this->assertStringContainsString('Volver a la Lista de Controles', $htmlDetalle);
        $this->assertStringContainsString('Guardar evaluación', $htmlDetalle);
    }

    public function testConsultaControlCalidadEjecutaSinErroresDeColumna(): void {
        try {
            $db = \Cycsa\Nucleo\Conexion::obtenerInstancia();
            $stmt = $db->query("
                SELECT cd.id, cd.descripcion_ensayo, cd.norma_astm, cd.resultados_json, cd.formato_reporte,
                       cd.procedimiento, cd.condiciones_muestra,
                       p.formato_id, p.nombre_comercial, p.ensayo_servicio, p.tipo_muestra AS prod_tipo_muestra, p.procedimiento_muestreo AS prod_procedimiento, p.norma_astm AS prod_norma_astm,
                       fe.archivo_markdown, fe.nombre AS formato_nombre, fe.codigo_formato AS codigo_documento, fe.procedimientos AS formato_procedimiento,
                       os.id AS id_os, os.codigo_os, os.created_at AS os_created_at, os.fecha_muestreo, os.fecha_emision AS os_fecha_emision,
                       cot.nombre_proyecto, cot.direccion_proyecto, cot.id_cliente, cot.atencion_a,
                       cli.nombre_razon_social AS cliente_nombre, cli.direccion AS cliente_direccion
                FROM cotizacion_detalles cd
                LEFT JOIN productos p ON p.id = cd.id_producto
                LEFT JOIN formatos_ensayos fe ON p.formato_id = fe.id
                JOIN cotizaciones cot ON cot.id = cd.id_cotizacion
                JOIN ordenes_servicio os ON os.id_cotizacion = cot.id
                JOIN clientes cli ON cli.id = cot.id_cliente
                WHERE cd.resultados_json LIKE '%-CR%'
                ORDER BY cd.id DESC
                LIMIT 5
            ");
            $this->assertNotNull($stmt);
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            $this->assertIsArray($rows);
        } catch (\PDOException $e) {
            $this->fail("La consulta SQL de controlCalidadReplicas falló con error: " . $e->getMessage());
        }
    }

    public function testPeticionObtenerParametroResuelveClavesCorrectamente(): void {
        $_GET['test_param_1'] = 'valor_get';
        $_POST['test_param_2'] = 'valor_post';
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $peticion = new \Cycsa\Nucleo\Peticion();
        $this->assertSame('valor_get', $peticion->obtenerParametro('test_param_1'));
        $this->assertSame('default_val', $peticion->obtenerParametro('clave_inexistente', 'default_val'));

        unset($_GET['test_param_1'], $_POST['test_param_2']);
    }

    public function testObtenerEstadoControlCalidadMatriz(): void {
        // 1. Sin réplicas
        $jsonSin = json_encode(['filas' => [['Código laboratorio' => 'MS-0001-26', 'Carga' => 100]]]);
        $stSin = obtenerEstadoControlCalidadMatriz($jsonSin);
        $this->assertFalse($stSin['tiene_replicas']);
        $this->assertTrue($stSin['puede_aprobar']);

        // 2. Con réplica pendiente
        $jsonPend = json_encode([
            'filas' => [
                ['Código laboratorio' => 'MS-0001-26', 'Carga' => 100],
                ['Código laboratorio' => 'MS-0001-26-CR', '_es_replica' => true, '_muestra_origen' => 'MS-0001-26', 'Carga' => 105],
            ],
            'control_calidad' => ['replicas' => []]
        ]);
        $stPend = obtenerEstadoControlCalidadMatriz($jsonPend);
        $this->assertTrue($stPend['tiene_replicas']);
        $this->assertSame('pendiente', $stPend['estado']);
        $this->assertFalse($stPend['puede_aprobar']);
        $this->assertNotNull($stPend['motivo_bloqueo']);

        // 3. Con réplica no conforme
        $jsonNoConf = json_encode([
            'filas' => [
                ['Código laboratorio' => 'MS-0001-26', 'Carga' => 100],
                ['Código laboratorio' => 'MS-0001-26-CR', '_es_replica' => true, '_muestra_origen' => 'MS-0001-26', 'Carga' => 150],
            ],
            'control_calidad' => [
                'replicas' => [
                    'MS-0001-26' => ['estado' => 'no_conforme']
                ]
            ]
        ]);
        $stNoConf = obtenerEstadoControlCalidadMatriz($jsonNoConf);
        $this->assertSame('no_conforme', $stNoConf['estado']);
        $this->assertFalse($stNoConf['puede_aprobar']);

        // 4. Con réplica conforme
        $jsonConf = json_encode([
            'filas' => [
                ['Código laboratorio' => 'MS-0001-26', 'Carga' => 100],
                ['Código laboratorio' => 'MS-0001-26-CR', '_es_replica' => true, '_muestra_origen' => 'MS-0001-26', 'Carga' => 101],
            ],
            'control_calidad' => [
                'replicas' => [
                    'MS-0001-26' => ['estado' => 'conforme']
                ]
            ]
        ]);
        $stConf = obtenerEstadoControlCalidadMatriz($jsonConf);
        $this->assertSame('conforme', $stConf['estado']);
        $this->assertTrue($stConf['puede_aprobar']);
        $this->assertNull($stConf['motivo_bloqueo']);
    }

    public function testDetectarCambiosNumericosEnParesCC(): void {
        $previos = obtenerParesControlCalidad([
            ['Código laboratorio' => 'MS-0001-26', 'Carga (lb)' => '100'],
            ['Código laboratorio' => 'MS-0001-26-CR', '_es_replica' => true, '_muestra_origen' => 'MS-0001-26', 'Carga (lb)' => '102'],
        ]);

        // Sin cambios
        $iguales = obtenerParesControlCalidad([
            ['Código laboratorio' => 'MS-0001-26', 'Carga (lb)' => '100'],
            ['Código laboratorio' => 'MS-0001-26-CR', '_es_replica' => true, '_muestra_origen' => 'MS-0001-26', 'Carga (lb)' => '102'],
        ]);
        $this->assertEmpty(detectarCambiosNumericosEnParesCC($previos, $iguales));

        // Con cambio en réplica
        $cambiados = obtenerParesControlCalidad([
            ['Código laboratorio' => 'MS-0001-26', 'Carga (lb)' => '100'],
            ['Código laboratorio' => 'MS-0001-26-CR', '_es_replica' => true, '_muestra_origen' => 'MS-0001-26', 'Carga (lb)' => '108'],
        ]);
        $mod = detectarCambiosNumericosEnParesCC($previos, $cambiados);
        $this->assertSame(['MS-0001-26'], $mod);
    }

    public function testVistaCapturaMatrizNoTieneInputsDuplicadosResultadosJson(): void {
        $vista = file_get_contents(dirname(__DIR__, 2) . '/app/Modulos/Operaciones/Vistas/captura_matriz.php');
        $this->assertSame(1, substr_count($vista, 'name="resultados_json"'), 'Solo debe existir un input name="resultados_json" en captura_matriz');
        $this->assertSame(1, substr_count($vista, 'id="input_resultados_json"'), 'Solo debe existir un elemento con id="input_resultados_json"');
        $this->assertStringContainsString('prepararEnvioMatriz();', $vista, 'guardarMatrizFullSubmit debe invocar prepararEnvioMatriz antes de hacer submit');
    }

    public function testGuardarMatrizConDosFilasYUnaReplicaPersisteJSONCompletoYCC(): void {
        $filas = [
            ['Código laboratorio' => 'MS-0001-26', 'Carga (lb)' => '100', 'Edad (días)' => '28'],
            ['Código laboratorio' => 'MS-0002-26', 'Carga (lb)' => '102', 'Edad (días)' => '28'],
            [
                'Código laboratorio' => 'MS-0001-26-CR',
                '_es_replica' => true,
                '_muestra_origen' => 'MS-0001-26',
                'Carga (lb)' => '101',
                'Edad (días)' => '28'
            ]
        ];

        // Normalizar filas y simular guardado de payload
        $normalizadas = normalizarReplicasMatriz($filas);
        $this->assertCount(3, $normalizadas, 'Deben persistirse exactamente las 3 filas');
        $this->assertTrue($normalizadas[2]['_es_replica']);
        $this->assertSame('MS-0001-26', $normalizadas[2]['_muestra_origen']);

        $payload = [
            'version_actual' => 1,
            'filas' => $normalizadas,
            'metadatos' => ['proyecto' => 'Test Hotfix CC'],
            'revision' => ['estado' => 'en_revision']
        ];
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);

        // Recargar JSON
        $recargado = json_decode($json, true);
        $this->assertCount(3, $recargado['filas']);
        $this->assertTrue($recargado['filas'][2]['_es_replica']);
        $this->assertSame('MS-0001-26', $recargado['filas'][2]['_muestra_origen']);

        // CC debe listar la réplica y bloquear aprobación
        $stCC = obtenerEstadoControlCalidadMatriz($json);
        $this->assertTrue($stCC['tiene_replicas'], 'Debe registrar que tiene réplicas');
        $this->assertSame('pendiente', $stCC['estado']);
        $this->assertFalse($stCC['puede_aprobar'], 'La aprobación debe estar bloqueada con réplica pendiente');
        $this->assertNotNull($stCC['motivo_bloqueo']);
        $this->assertStringContainsString('pendiente', $stCC['motivo_bloqueo']);
    }

    public function testChipControlCalidadEnCapturaMatrizTieneIdDetalle(): void {
        $vista = file_get_contents(dirname(__DIR__, 2) . '/app/Modulos/Operaciones/Vistas/captura_matriz.php');
        $this->assertStringContainsString('/control-calidad/ver?id_detalle=<?= (int)($detalle[\'id\'] ?? ($idDetalle ?? 0)) ?>', $vista, 'El chip de CC debe tener id_detalle vinculado al detalle actual');
        $this->assertStringNotContainsString('/control-calidad/ver?id_detalle=<?= $idDetalle ?>', $vista, 'No debe existir el link con variable indefinida');

        $controlador = file_get_contents(dirname(__DIR__, 2) . '/app/Modulos/Operaciones/Controladores/OperacionesControlador.php');
        $this->assertStringContainsString("'idDetalle' => \$idDetalle", $controlador, 'El controlador debe inyectar idDetalle a la vista');
    }

    public function testRoundTripMedicionesYReplicasConSinonimos(): void {
        $vista = file_get_contents(dirname(__DIR__, 2) . '/app/Modulos/Operaciones/Vistas/captura_matriz.php');
        $this->assertStringContainsString('buscarValorEnFila', $vista, 'La vista debe usar buscarValorEnFila para round-trip de valores');
        $this->assertStringContainsString('sincronizarSinonimosFila', $vista, 'La vista debe sincronizar sinónimos al serializar el payload');
        $this->assertStringContainsString('DICCIONARIO_SINONIMOS', $vista);

        // Simular round-trip de mediciones de OS-2026-0006 (id_detalle=20)
        $filasGuardadas = [
            [
                'Código laboratorio' => 'MS-9994-26',
                'Fecha de moldeo' => '2026-10-01',
                'Fecha de ensayo' => '2026-10-29',
                'Edad (días)' => '28',
                'Diámetro (cm)' => '15.0',
                'Área (cm²)' => '176.71',
                'Carga (kg)' => '37110',
                'Resistencia (kg/cm²)' => '210.0',
                'f\'c especificado' => '210.0',
                '% Resistencia' => '100.0%',
                'Tipo de fractura' => 'Cono'
            ],
            [
                'Código laboratorio' => 'MS-9995-26',
                'Fecha de moldeo' => '2026-10-01',
                'Fecha de ensayo' => '2026-10-29',
                'Edad (días)' => '28',
                'Diámetro (cm)' => '15.0',
                'Área (cm²)' => '176.71',
                'Carga (kg)' => '37500',
                'Resistencia (kg/cm²)' => '212.2',
                'f\'c especificado' => '210.0',
                '% Resistencia' => '101.0%',
                'Tipo de fractura' => 'Cono'
            ],
            [
                'Código laboratorio' => 'MS-9994-26-CR',
                '_es_replica' => true,
                '_muestra_origen' => 'MS-9994-26',
                'Fecha de moldeo' => '2026-10-01',
                'Fecha de ensayo' => '2026-10-29',
                'Edad (días)' => '28',
                'Diámetro (cm)' => '15.0',
                'Área (cm²)' => '176.71',
                'Carga (kg)' => '37300',
                'Resistencia (kg/cm²)' => '211.1',
                'f\'c especificado' => '210.0',
                '% Resistencia' => '100.5%',
                'Tipo de fractura' => 'Cono'
            ]
        ];

        // Normalización y obtención de pares CC con mediciones
        $normalizadas = normalizarReplicasMatriz($filasGuardadas);
        $this->assertCount(3, $normalizadas);

        $pares = obtenerParesControlCalidad($normalizadas);
        $this->assertCount(1, $pares);
        $this->assertSame('MS-9994-26', $pares[0]['codigo_original']);
        $this->assertSame('MS-9994-26-CR', $pares[0]['codigo_replica']);

        // Verificar que detectó diferencias numéricas en Carga y Resistencia
        $difs = $pares[0]['diferencias'];
        $this->assertArrayHasKey('Carga (kg)', $difs);
        $this->assertSame(37110.0, $difs['Carga (kg)']['original']);
        $this->assertSame(37300.0, $difs['Carga (kg)']['replica']);
        $this->assertSame(190.0, $difs['Carga (kg)']['diferencia']);

        $this->assertArrayHasKey('Resistencia (kg/cm²)', $difs);
        $this->assertSame(210.0, $difs['Resistencia (kg/cm²)']['original']);
        $this->assertSame(211.1, $difs['Resistencia (kg/cm²)']['replica']);
    }

    public function testCapturaMatrizMapeoSinonimosYChipHref(): void {
        $capturaContenido = file_get_contents(dirname(__DIR__, 2) . '/app/Modulos/Operaciones/Vistas/captura_matriz.php');

        // 1. Chip CC incluye id_detalle correctamente (no vacío)
        $this->assertStringContainsString('control-calidad/ver?id_detalle=<?= (int)($detalle[\'id\'] ?? ($idDetalle ?? 0)) ?>', $capturaContenido);

        // 2. Normalización de superíndices ² y ³ en JS
        $this->assertStringContainsString('.replace(/²/g, \'2\')', $capturaContenido);
        $this->assertStringContainsString('.replace(/³/g, \'3\')', $capturaContenido);

        // 3. Diccionario contiene los sinónimos requeridos para Área y Resistencia
        $this->assertStringContainsString('areain2', $capturaContenido);
        $this->assertStringContainsString('areacm2', $capturaContenido);
        $this->assertStringContainsString('rcompresionkgcm2', $capturaContenido);
        $this->assertStringContainsString('rcompresionlbin2', $capturaContenido);
        $this->assertStringContainsString('convertirUnidadMedicion', $capturaContenido);
    }
}
