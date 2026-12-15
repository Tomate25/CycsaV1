<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Cycsa\Nucleo\Conexion;
use Cycsa\Modulos\Operaciones\Modelos\OperacionModelo;
use Cycsa\Modulos\Operaciones\Modelos\RoturasModelo;
use PDO;

class AnulacionFormatoVersionadoMuestrasTest extends TestCase {

    private PDO $db;
    private array $secuenciasPrevias = [];
    private array $idsOsCreadas = [];
    private array $idsCotCreadas = [];
    private array $idsCliCreadas = [];
    private array $codigosAnuladosCreados = [];

    protected function setUp(): void {
        parent::setUp();
        $this->db = Conexion::obtenerInstancia();
        \Cycsa\Modulos\Configuracion\Servicios\MigradorServicio::asegurarTablas($this->db);

        try {
            $this->secuenciasPrevias = $this->db->query("SELECT anio, tipo_muestra, ultimo_correlativo FROM secuencias_muestras")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            $this->secuenciasPrevias = [];
        }

        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        $_SESSION['usuario_id'] = 1;
        $_SESSION['usuario_nombre'] = 'Supervisor Calidad Test';
        $_SESSION['usuario_rol'] = 1;
        $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
    }

    protected function tearDown(): void {
        try {
            foreach ($this->codigosAnuladosCreados as $cod) {
                $this->db->prepare("DELETE FROM muestras_anuladas WHERE codigo_muestra = ? OR codigo_base = ?")->execute([$cod, $cod]);
            }
            foreach ($this->idsOsCreadas as $idOs) {
                $this->db->prepare("DELETE FROM informes_rotura WHERE muestra_id IN (SELECT id FROM recepcion_muestras WHERE id_os = ?)")->execute([$idOs]);
                $this->db->prepare("DELETE FROM roturas WHERE especimen_id IN (SELECT e.id FROM especimenes e JOIN recepcion_muestras rm ON rm.id = e.muestra_id WHERE rm.id_os = ?)")->execute([$idOs]);
                $this->db->prepare("DELETE FROM especimenes WHERE muestra_id IN (SELECT id FROM recepcion_muestras WHERE id_os = ?)")->execute([$idOs]);
                $this->db->prepare("DELETE FROM lotes_muestras WHERE id_recepcion IN (SELECT id FROM recepcion_muestras WHERE id_os = ?)")->execute([$idOs]);
                $this->db->prepare("DELETE FROM recepcion_muestras WHERE id_os = ?")->execute([$idOs]);
                $this->db->prepare("DELETE FROM hojas_solicitud WHERE id_os = ?")->execute([$idOs]);
                $this->db->prepare("DELETE FROM ordenes_servicio WHERE id = ?")->execute([$idOs]);
            }
            foreach ($this->idsCotCreadas as $idCot) {
                $this->db->prepare("DELETE FROM cotizacion_detalles WHERE id_cotizacion = ?")->execute([$idCot]);
                $this->db->prepare("DELETE FROM cotizaciones WHERE id = ?")->execute([$idCot]);
            }
            foreach ($this->idsCliCreadas as $idCli) {
                $this->db->prepare("DELETE FROM clientes WHERE id = ?")->execute([$idCli]);
            }
            if (!empty($this->secuenciasPrevias)) {
                $this->db->exec("DELETE FROM secuencias_muestras");
                $stRest = $this->db->prepare("INSERT INTO secuencias_muestras (anio, tipo_muestra, ultimo_correlativo) VALUES (?, ?, ?)");
                foreach ($this->secuenciasPrevias as $sp) {
                    $stRest->execute([(int)$sp['anio'], $sp['tipo_muestra'], (int)$sp['ultimo_correlativo']]);
                }
            }
        } catch (\Throwable $e) {
        }
        parent::tearDown();
    }

    private function crearContextoOsConMuestra(string $codigoMuestra, int $correlativo): array {
        $uniq = uniqid();
        $this->db->prepare("INSERT INTO clientes (nombre_razon_social, numero_ruc, direccion, email) VALUES (?, ?, 'Managua', 'test@cycsa.local')")
            ->execute(["Cliente Test {$uniq}", "J031" . substr(md5($uniq), 0, 10)]);
        $idCli = (int)$this->db->lastInsertId();
        $this->idsCliCreadas[] = $idCli;

        $this->db->prepare("INSERT INTO cotizaciones (codigo, id_cliente, id_usuario_creador, atencion_a, nombre_proyecto, condicion_pago, estado, subtotal, total) VALUES (?, ?, 1, 'Ing. Test', 'Proyecto Test', 'Contado', 'Aprobada por Cliente', 200, 230)")
            ->execute(["COT-T-{$uniq}", $idCli]);
        $idCot = (int)$this->db->lastInsertId();
        $this->idsCotCreadas[] = $idCot;

        $resultadosJson = json_encode([
            'version_actual' => 1,
            'filas' => [
                [
                    'Código laboratorio' => $codigoMuestra,
                    'Nombre muestra' => 'Columna Eje A1',
                    'Área (in²)' => '12.566',
                    'Carga (lb)' => '45000',
                    'R. Compresión (lb/in²)' => '3580',
                    'R. Compresión (kg/cm²)' => '252',
                ],
                [
                    'Código laboratorio' => 'MC-' . sprintf('%04d', $correlativo + 1) . '-26',
                    'Nombre muestra' => 'Columna Eje A2',
                    'Área (in²)' => '12.566',
                    'Carga (lb)' => '46500',
                    'R. Compresión (lb/in²)' => '3700',
                    'R. Compresión (kg/cm²)' => '260',
                ],
            ],
            'metadatos' => [
                'cliente_nombre' => "Cliente Test {$uniq}",
                'proyecto' => 'Proyecto Test',
            ],
        ], JSON_UNESCAPED_UNICODE);

        $this->db->prepare("INSERT INTO cotizacion_detalles (id_cotizacion, descripcion_ensayo, cantidad, precio_unitario, subtotal, resultados_json) VALUES (?, 'Resistencia a Compresión de Cilindros', 2, 100, 200, ?)")
            ->execute([$idCot, $resultadosJson]);
        $idDet = (int)$this->db->lastInsertId();

        $this->db->prepare("INSERT INTO ordenes_servicio (codigo_os, id_cotizacion, estado, fecha_emision) VALUES (?, ?, 'En Proceso', NOW())")
            ->execute(["OS-T-{$uniq}", $idCot]);
        $idOs = (int)$this->db->lastInsertId();
        $this->idsOsCreadas[] = $idOs;

        $this->db->prepare("INSERT INTO hojas_solicitud (id_os, id_detalle_cotizacion, numero_registro, muestras_json) VALUES (?, ?, ?, '[]')")
            ->execute([$idOs, $idDet, "REG-{$uniq}"]);
        $idHoja = (int)$this->db->lastInsertId();

        $this->db->prepare("
            INSERT INTO recepcion_muestras (id_os, id_hoja, id_detalle_cotizacion, correlativo_anual, anio, tipo_muestra, codigo_muestra, codigo_campo, fecha_recepcion, recibido_por, estado)
            VALUES (?, ?, ?, ?, 2026, 'Campo', ?, ?, NOW(), 1, 'En Laboratorio')
        ")->execute([$idOs, $idHoja, $idDet, $correlativo, $codigoMuestra, $codigoMuestra]);
        $muestraId = (int)$this->db->lastInsertId();

        $this->db->prepare("INSERT INTO lotes_muestras (id_recepcion, nombre_lote, fecha_moldeo) VALUES (?, 'Columna Eje A1', '2026-11-01')")
            ->execute([$muestraId]);

        $rotMod = new RoturasModelo();
        $rotMod->crearEspecimenesParaMuestra($muestraId, 1, '2026-11-01');

        return [
            'id_os' => $idOs,
            'id_cot' => $idCot,
            'id_det' => $idDet,
            'id_hoja' => $idHoja,
            'muestra_id' => $muestraId,
            'codigo_muestra' => $codigoMuestra,
        ];
    }

    public function testAnulacionMuestraEsIrreversibleYBloqueaReutilizacionCodigo(): void {
        $correlativo = 8842;
        $codigo = 'MC-8842-26';
        $this->codigosAnuladosCreados[] = $codigo;
        $ctx = $this->crearContextoOsConMuestra($codigo, $correlativo);

        $opMod = new OperacionModelo();

        // 1. Motivo vacío debe ser rechazado
        $resVacio = $opMod->anularMuestra($ctx['muestra_id'], '   ', 1, 'Supervisor Test');
        $this->assertFalse($resVacio['exito']);

        // 2. Anulación válida
        $resOk = $opMod->anularMuestra($ctx['muestra_id'], 'Probeta fracturada en traslado a laboratorio', 1, 'Supervisor Test');
        $this->assertTrue($resOk['exito'], $resOk['mensaje'] ?? '');
        $this->assertSame($codigo, $resOk['codigo_muestra']);

        // 3. Doble anulación rechazada
        $resDup = $opMod->anularMuestra($ctx['muestra_id'], 'Intento duplicado', 1, 'Supervisor Test');
        $this->assertFalse($resDup['exito']);

        // 4. Estado en BD: recepcion_muestras = 'Anulada' y especimenes = 'anulado'
        $stRm = $this->db->prepare("SELECT estado, motivo_anulacion FROM recepcion_muestras WHERE id = ?");
        $stRm->execute([$ctx['muestra_id']]);
        $rmRow = $stRm->fetch(PDO::FETCH_ASSOC);
        $this->assertSame('Anulada', $rmRow['estado']);
        $this->assertStringContainsString('fracturada', $rmRow['motivo_anulacion']);

        $stEsp = $this->db->prepare("SELECT estado FROM especimenes WHERE muestra_id = ?");
        $stEsp->execute([$ctx['muestra_id']]);
        $this->assertSame('anulado', $stEsp->fetchColumn());

        // 5. Código bloqueado permanentemente (exacto y con sufijo de versión)
        $this->assertTrue($opMod->esCodigoMuestraAnulado($codigo));
        $this->assertTrue($opMod->esCodigoMuestraAnulado('MC-8842-26-1'));

        // 6. El número correlativo 8842 está en usados y el siguiente consecutivo es > 8842
        $usados = $opMod->obtenerNumerosMuestrasUsados(2026, 'MC');
        $this->assertContains($correlativo, $usados);
        $siguiente = $opMod->obtenerSiguienteConsecutivoMuestra(2026, 'MC');
        $this->assertGreaterThan($correlativo, $siguiente);

        // 7. La fila de la muestra anulada en resultados_json queda marcada `_anulada` y filtrada en informes públicos
        $stDet = $this->db->prepare("SELECT resultados_json FROM cotizacion_detalles WHERE id = ?");
        $stDet->execute([$ctx['id_det']]);
        $dec = json_decode((string)$stDet->fetchColumn(), true);
        $publicas = filtrarFilasPublicasMatriz($dec['filas'] ?? []);
        $this->assertCount(1, $publicas);
        $this->assertSame('MC-8843-26', $publicas[0]['Código laboratorio']);
    }

    public function testFormatoMatrizCentraTodasLasCasillasYAprovechaHoja(): void {
        $detalle = [
            'id' => 901,
            'codigo_os' => 'OS-2026-FMT',
            'descripcion_ensayo' => 'Resistencia a Compresión de Cilindros',
            'norma_astm' => 'ASTM C39',
            'archivo_markdown' => 'resistencia_de_concreto.md',
            'tipo_muestra' => 'Cilindros de Concreto',
            'resultados_json' => json_encode([
                'version_actual' => 1,
                'filas' => [
                    [
                        'Código laboratorio' => 'MC-0010-26',
                        'Nombre muestra' => 'Viga Principal Nivel 2 Eje B-C Sector Norte',
                        'Área (in²)' => '12.566',
                        'Reven. (in)' => '4.5',
                        'Reven. (cm)' => '11.5',
                        'Temp. (°C)' => '28.5',
                        'Carga (lb)' => '54320',
                        'Peso Volumétrico (kg/m³)' => '2380',
                        'Diseño de concreto (lb/in²)' => '4000',
                        'R. Compresión (lb/in²)' => '4320',
                        'R. Compresión (kg/cm²)' => '304',
                        'Fecha de Fabricación' => '2026-10-01',
                        'Fecha de Ensayo' => '2026-10-29',
                        'Edad (Días)' => '28',
                    ],
                ],
                'metadatos' => [
                    'cliente_nombre' => 'Constructora Ejemplo S.A.',
                    'proyecto' => 'Torre Corporativa',
                ],
            ], JSON_UNESCAPED_UNICODE),
        ];

        // 1. Verificar HTML de impresión (matriz_print.php)
        $schemaInfo = obtenerEsquemaPlantillaEnsayo('resistencia_de_concreto.md');
        $columnas = $schemaInfo['columns'];
        $muestrasSeteadas = [];
        $sinLogo = false;
        ob_start();
        include dirname(__DIR__, 2) . '/app/Modulos/Operaciones/Vistas/matriz_print.php';
        $htmlPrint = (string)ob_get_clean();

        // Todas las casillas centradas (td-num y td-left también centrados, nunca right/left)
        $this->assertStringContainsString(".td-num {\n            text-align: center !important;", $htmlPrint);
        $this->assertStringContainsString(".td-left {\n            text-align: center !important;", $htmlPrint);
        $this->assertStringNotContainsString('text-align: right !important;', $htmlPrint);

        // Posicionamiento equilibrado debajo del membrete/logo superior y márgenes laterales 8mm
        $this->assertStringContainsString('top: 8mm;', $htmlPrint);
        $this->assertStringContainsString('top: 42mm;', $htmlPrint);
        $this->assertStringContainsString('left: 8mm;', $htmlPrint);
        $this->assertStringContainsString('right: 8mm;', $htmlPrint);

        // Todos los datos presentes
        $this->assertStringContainsString('Viga Principal Nivel 2 Eje B-C Sector Norte', $htmlPrint);
        $this->assertStringContainsString('54320', $htmlPrint);
        $this->assertStringContainsString('4320', $htmlPrint);

        // 2. Verificar PDF Dompdf generado sin errores y con datos centrados
        $pdfBytes = generarMatrizTecnicaPDF($detalle, [], $columnas);
        $this->assertStringStartsWith('%PDF-', $pdfBytes);

        // Verificar que en funciones.php el alineamiento de celdas de matriz es 'center'
        $funcionesSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/app/Helpers/funciones.php');
        $this->assertStringContainsString("\$align = 'center';", $funcionesSrc);
    }

    public function testVersionadoMuestrasMxXxxx26XEnHelpersImpresionPdfYReemisionLab(): void {
        // 1. Helpers puros
        $this->assertSame('MC-0001-26', formatearCodigoMuestraVersionado('MC-0001-26', 1));
        $this->assertSame('MC-0001-26-1', formatearCodigoMuestraVersionado('MC-0001-26', 2));
        $this->assertSame('MS-0045-26-2', formatearCodigoMuestraVersionado('MS-0045-26-1', 3));
        $this->assertSame('MC-0001-26-1-CR', formatearCodigoMuestraVersionado('MC-0001-26-CR', 2));

        $filasV1 = [
            ['Código laboratorio' => 'MC-0001-26', 'Carga (lb)' => '45000'],
            ['Código laboratorio' => 'MC-0002-26', 'Carga (lb)' => '47000'],
        ];
        $filasV2 = aplicarVersionadoACodigosMuestrasFilas($filasV1, 2);
        $this->assertSame('MC-0001-26-1', $filasV2[0]['Código laboratorio']);
        $this->assertSame('MC-0002-26-1', $filasV2[1]['Código laboratorio']);

        $filasV3 = aplicarVersionadoACodigosMuestrasFilas($filasV2, 3);
        $this->assertSame('MC-0001-26-2', $filasV3[0]['Código laboratorio']);
        $this->assertSame('MC-0002-26-2', $filasV3[1]['Código laboratorio']);

        // Búsqueda en matriz por código base debe seguir encontrando la fila versionada
        $match = obtenerDatosMuestraDesdeMatriz($filasV2, 'MC-0001-26');
        $this->assertTrue($match['encontrada']);
        $this->assertEquals(45000.0, (float)$match['carga']);

        // 2. Renderizado en matriz_print.php para versión 2 (reemitido / devuelto)
        $detalle = [
            'id' => 902,
            'codigo_os' => 'OS-2026-VER',
            'descripcion_ensayo' => 'Resistencia a Compresión de Cilindros',
            'archivo_markdown' => 'resistencia_de_concreto.md',
            'resultados_json' => json_encode([
                'version_actual' => 2,
                'reemision' => [
                    'version' => 2,
                    'sustituye_a' => 'CYCSA-INF-MC-0001-0002-26',
                    'motivo' => 'Cambio solicitado por cliente en nombre de proyecto',
                ],
                'filas' => $filasV1,
                'metadatos' => ['cliente_nombre' => 'Cliente Versionado', 'proyecto' => 'Proyecto Corregido'],
            ], JSON_UNESCAPED_UNICODE),
        ];

        $schemaInfo = obtenerEsquemaPlantillaEnsayo('resistencia_de_concreto.md');
        $columnas = $schemaInfo['columns'];
        $muestrasSeteadas = [];
        $versionActual = 2;
        $infoVersionImpresion = ['version' => 2, 'es_actual' => true];
        ob_start();
        include dirname(__DIR__, 2) . '/app/Modulos/Operaciones/Vistas/matriz_print.php';
        $htmlV2 = (string)ob_get_clean();

        $this->assertStringContainsString('MC-0001-26-1', $htmlV2);
        $this->assertStringContainsString('MC-0002-26-1', $htmlV2);
        $this->assertStringContainsString('CYCSA-INF-MC-0001-0002-26-1', $htmlV2);

        // 3. Reemisión real en Laboratorio (RoturasModelo::reemitirInforme) debe propagar -1 a todas las muestras de la matriz
        $ctx = $this->crearContextoOsConMuestra('MC-8891-26', 8891);
        $this->db->prepare("
            INSERT INTO informes_rotura (tipo, muestra_id, numero, version, estado)
            VALUES ('parcial', ?, 'CYCSA-INF-MC-8891-8892-26', 1, 'devuelto')
        ")->execute([$ctx['muestra_id']]);
        $infId = (int)$this->db->lastInsertId();

        $rotMod = new RoturasModelo();
        $resReem = $rotMod->reemitirInforme($infId, 'Cliente solicitó ajuste de identificación de elemento', 1);
        $this->assertTrue($resReem['exito'], $resReem['mensaje'] ?? '');
        $this->assertSame(2, (int)$resReem['nueva_version']);
        $this->assertSame('CYCSA-INF-MC-8891-8892-26-1', $resReem['nuevo_numero']);

        $stDet = $this->db->prepare("SELECT resultados_json FROM cotizacion_detalles WHERE id = ?");
        $stDet->execute([$ctx['id_det']]);
        $decPost = json_decode((string)$stDet->fetchColumn(), true);
        $this->assertSame(2, (int)($decPost['version_actual'] ?? 0));
        $this->assertSame('MC-8891-26-1', $decPost['filas'][0]['Código laboratorio']);
        $this->assertSame('MC-8892-26-1', $decPost['filas'][1]['Código laboratorio']);
    }
}
