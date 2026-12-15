<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Cycsa\Nucleo\Conexion;
use Cycsa\Nucleo\Peticion;
use Cycsa\Nucleo\Respuesta;
use Cycsa\Modulos\HojasServicio\Controladores\HojasServicioControlador;
use Cycsa\Modulos\Operaciones\Controladores\OperacionesControlador;
use Cycsa\Modulos\Operaciones\Controladores\LaboratorioControlador;
use Cycsa\Modulos\OrdenesServicio\Modelos\OrdenServicioModelo;
use PDO;

class FlujoRevisionOperacionesRecepcionCapturaTest extends TestCase {

    private PDO $db;
    private OrdenServicioModelo $osModelo;
    private int $idOS = 0;
    private int $idCotizacion = 0;
    private int $idCliente = 0;
    private int $idHoja = 0;
    private int $idDet = 0;
    private int $idProd = 0;
    private array $secuenciasPrevias = [];

    protected function setUp(): void {
        parent::setUp();
        $this->db = Conexion::obtenerInstancia();
        $this->osModelo = new OrdenServicioModelo();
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
        $_SESSION['usuario_nombre'] = 'Supervisor Test';
        $_SESSION['usuario_rol'] = 1;
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        unset($_SESSION['usuario_permisos']);

        $idCli = (int)$this->db->query("SELECT id FROM clientes LIMIT 1")->fetchColumn();
        if ($idCli <= 0) {
            $this->db->exec("INSERT INTO clientes (nombre_razon_social, numero_ruc, email, telefono) VALUES ('Cliente Rev Op', 'J0310000007777', 'rev@test.com', '22227777')");
            $idCli = (int)$this->db->lastInsertId();
        }
        $this->idCliente = $idCli;

        $idUser = (int)$this->db->query("SELECT id FROM usuarios LIMIT 1")->fetchColumn();
        if ($idUser <= 0) {
            $this->db->exec("INSERT INTO usuarios (nombre, email, password, rol_id, activo) VALUES ('Tester Rev', 'tester_rev@test.com', '123456', 1, 1)");
            $idUser = (int)$this->db->lastInsertId();
        }

        $this->idProd = (int)$this->db->query("SELECT id FROM productos ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 1;
        $idPlt = (int)$this->db->query("SELECT id FROM plantillas ORDER BY id ASC LIMIT 1")->fetchColumn();
        if ($idPlt <= 0) {
            $this->db->exec("INSERT INTO plantillas (codigo, nombre, tipo_ensayo, version_actual, activo) VALUES ('PLT-REV-TEST', 'Plantilla Rev Test', 'Concreto', 1, 1)");
            $idPlt = (int)$this->db->lastInsertId();
        }

        $this->db->prepare("INSERT INTO cotizaciones (codigo, id_cliente, id_usuario_creador, atencion_a, nombre_proyecto, condicion_pago, estado, subtotal, total) VALUES (:code, :cli, :usr, 'Ing. Calidad', 'Proyecto Revisión Unificada', 'Contado', 'Aprobada por Cliente', 500, 575)")
            ->execute(['code' => 'COT-REV-' . uniqid(), 'cli' => $this->idCliente, 'usr' => $idUser]);
        $this->idCotizacion = (int)$this->db->lastInsertId();

        $matrizEnRev = [
            'filas' => [
                ['Código laboratorio' => 'MC-7701-26', 'Carga Máxima (lb)' => '44800'],
            ],
            'revision' => [
                'estado' => 'en_revision',
                'fecha_envio_revision' => date('Y-m-d H:i:s'),
                'usuario_envio' => 'Técnico Ciego',
            ],
        ];
        $this->db->prepare("INSERT INTO cotizacion_detalles (id_cotizacion, id_producto, descripcion_ensayo, codigo_servicio, cantidad, precio_unitario, subtotal, resultados_json) VALUES (:cot, :prod, 'Resistencia a Compresión de Concreto', 'CON-C39', 1, 500, 500, :rjson)")
            ->execute([
                'cot' => $this->idCotizacion,
                'prod' => $this->idProd,
                'rjson' => json_encode($matrizEnRev, JSON_UNESCAPED_UNICODE),
            ]);
        $this->idDet = (int)$this->db->lastInsertId();

        $this->idOS = $this->osModelo->crear([
            'codigo_os' => 'OS-REV-' . uniqid(),
            'id_cotizacion' => $this->idCotizacion,
            'id_cliente' => $this->idCliente,
            'atencion_a' => 'Ing. Calidad',
            'nombre_proyecto' => 'Proyecto Revisión Unificada',
            'forma_pago' => 'Contado',
            'tipo_contrato' => 'Puntual',
            'es_multimes' => 0,
            'estado' => 'Aprobada',
        ]);

        $muestrasJson = [
            [
                'nombre_muestra' => 'MC-7701-26',
                'codigo_muestra' => 'MC-7701-26',
                'descripcion' => 'Viga V-1',
                'id_detalle_cotizacion' => $this->idDet,
                'ensayo_id' => $this->idProd,
                'datos_recepcion' => [
                    'Nombre muestra' => 'Viga V-1',
                    'Fecha de Fabricación' => '2026-11-15',
                    'Edad (Días)' => '7',
                    'Fecha de Ensayo' => '2026-11-22',
                ],
            ],
        ];
        $this->db->prepare("
            INSERT INTO hojas_solicitud (
                id_os, id_detalle_cotizacion, id_producto, numero_registro, codigo_documento,
                fecha_hora_llegada_laboratorio, nombre_empresa_o_cliente, direccion_proyecto,
                nombre_persona_entrega_muestra, procedencia_punto_muestreo, nombre_persona_toma_muestra,
                fecha_hora_toma_muestra, nombre_recibe_cycsa, muestras_json,
                recepcion_completa, estado_revision_recepcion, etapa_flujo
            ) VALUES (
                :id_os, :id_det, :id_prod, :reg, 'CYCSA-RT-FM-13',
                NOW(), 'Cliente Rev Op', 'Obra Sur',
                'Carlos', 'Frente 1', 'Técnico',
                NOW(), 'Recepcionista', :mjson,
                0, 'borrador', 'recepcion_borrador'
            )
        ")->execute([
            'id_os' => $this->idOS,
            'id_det' => $this->idDet,
            'id_prod' => $this->idProd,
            'reg' => 'REG-REV-' . uniqid(),
            'mjson' => json_encode($muestrasJson, JSON_UNESCAPED_UNICODE),
        ]);
        $this->idHoja = (int)$this->db->lastInsertId();

        $this->db->prepare("
            INSERT INTO hojas_solicitud_detalles (
                id_hoja_solicitud, id_detalle_cotizacion, orden, codigo_muestra,
                descripcion_ubicacion, datos_recepcion_json, ensayo_id, plantilla_id, bloqueado_recepcion
            ) VALUES (
                :hid, :det, 1, 'MC-7701-26', 'Viga V-1', :drec, :eid, :pid, 0
            )
        ")->execute([
            'hid' => $this->idHoja,
            'det' => $this->idDet,
            'drec' => json_encode($muestrasJson[0]['datos_recepcion'], JSON_UNESCAPED_UNICODE),
            'eid' => $this->idProd,
            'pid' => $idPlt,
        ]);
    }

    protected function tearDown(): void {
        $_GET = [];
        $_POST = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        unset($_SERVER['HTTP_X_REQUESTED_WITH'], $_SERVER['HTTP_ACCEPT']);

        if ($this->idHoja > 0) {
            try {
                $stMids = $this->db->prepare("SELECT id FROM recepcion_muestras WHERE id_hoja = ?");
                $stMids->execute([$this->idHoja]);
                $mids = $stMids->fetchAll(PDO::FETCH_COLUMN) ?: [];
                foreach ($mids as $midDel) {
                    $midDel = (int)$midDel;
                    if ($midDel <= 0) continue;
                    $this->db->exec("DELETE FROM roturas WHERE especimen_id IN (SELECT id FROM especimenes WHERE muestra_id = {$midDel})");
                    $this->db->exec("DELETE FROM plan_rotura_asignaciones WHERE especimen_id IN (SELECT id FROM especimenes WHERE muestra_id = {$midDel})");
                    $this->db->exec("DELETE FROM plan_rotura_edades WHERE plan_rotura_id IN (SELECT id FROM planes_rotura WHERE muestra_id = {$midDel})");
                    $this->db->exec("DELETE FROM planes_rotura WHERE muestra_id = {$midDel}");
                    $this->db->exec("DELETE FROM especimenes WHERE muestra_id = {$midDel}");
                }
                $this->db->prepare("DELETE FROM recepcion_muestras WHERE id_hoja = ?")->execute([$this->idHoja]);
                $this->db->prepare("DELETE FROM hojas_solicitud_matrices WHERE id_hoja = ?")->execute([$this->idHoja]);
                $this->db->prepare("DELETE FROM hojas_solicitud_detalles WHERE id_hoja_solicitud = ?")->execute([$this->idHoja]);
                $this->db->prepare("DELETE FROM hojas_solicitud WHERE id = ?")->execute([$this->idHoja]);
            } catch (\Throwable $e) {
            }
        }
        if ($this->idOS > 0) {
            try {
                $this->db->prepare("DELETE FROM ordenes_servicio WHERE id = ?")->execute([$this->idOS]);
            } catch (\Throwable $e) {
            }
        }
        if ($this->idCotizacion > 0) {
            try {
                $this->db->prepare("DELETE FROM cotizacion_detalles WHERE id_cotizacion = ?")->execute([$this->idCotizacion]);
                $this->db->prepare("DELETE FROM cotizaciones WHERE id = ?")->execute([$this->idCotizacion]);
            } catch (\Throwable $e) {
            }
        }
        if (!empty($this->secuenciasPrevias)) {
            try {
                $stRest = $this->db->prepare("UPDATE secuencias_muestras SET ultimo_correlativo = :corr WHERE anio = :anio AND tipo_muestra = :tipo");
                foreach ($this->secuenciasPrevias as $sp) {
                    $stRest->execute([
                        'corr' => (int)$sp['ultimo_correlativo'],
                        'anio' => (int)$sp['anio'],
                        'tipo' => (string)$sp['tipo_muestra'],
                    ]);
                }
            } catch (\Throwable $e) {
            }
        }
        parent::tearDown();
    }

    public function testFlujoCompletoEnvioDevolucionYAprobacionDobleParaInformes(): void {
        $hsCtrl = new HojasServicioControlador();
        $opCtrl = new OperacionesControlador();

        // 1. Recepción envía datos a revisión en Operaciones
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        $_SERVER['HTTP_ACCEPT'] = 'application/json';
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'id_hoja' => $this->idHoja,
        ];
        $resp = new class extends Respuesta {
            public ?array $payload = null;
            public int $code = 200;
            public function enviarJson(array $datos, int $codigo = 200): void {
                $this->payload = $datos;
                $this->code = $codigo;
            }
        };
        $hsCtrl->enviarRecepcionARevision(new Peticion(), $resp);
        $this->assertSame(200, $resp->code);
        $this->assertSame('en_revision', $resp->payload['estado_revision_recepcion'] ?? null);

        // Candado bloquea emisión mientras Recepción y Captura Técnica no estén ambos aprobados
        $gate1 = verificarAprobacionCompletaParaInformes($this->db, $this->idHoja, $this->idDet);
        $this->assertFalse($gate1['aprobado']);
        $this->assertFalse($gate1['recepcion_aprobada']);
        $this->assertFalse($gate1['captura_aprobada']);
        $this->assertSame('en_revision', $gate1['estado_recepcion']);
        $this->assertSame('en_revision', $gate1['estado_captura']);

        // 2. Operaciones valida motivo obligatorio y devuelve Recepción
        $resDevCorto = $opCtrl->ejecutarDevolucionRecepcionHoja($this->db, $this->idHoja, 1, 'Mal');
        $this->assertSame('error', $resDevCorto['status']);
        $this->assertSame(422, $resDevCorto['http_code']);

        $resDevOk = $opCtrl->ejecutarDevolucionRecepcionHoja($this->db, $this->idHoja, 1, 'Corregir fecha de fabricación de MC-7701-26');
        $this->assertSame('success', $resDevOk['status']);
        $this->assertSame('devuelta', $resDevOk['estado_revision_recepcion']);

        // 3. Operaciones aprueba Recepción (pero Captura Técnica aún está en_revision)
        $resAprRec = $opCtrl->ejecutarAprobacionRecepcionHoja($this->db, $this->idHoja, 1, 'Recepción verificada OK');
        $this->assertSame('success', $resAprRec['status']);
        $this->assertSame('aprobada', $resAprRec['estado_revision_recepcion']);

        $gate2 = verificarAprobacionCompletaParaInformes($this->db, $this->idHoja, $this->idDet);
        $this->assertTrue($gate2['recepcion_aprobada']);
        $this->assertFalse($gate2['captura_aprobada']);
        $this->assertFalse($gate2['aprobado']);

        // 4. Al aprobarse también la matriz de Captura Técnica, el candado se abre al 100%
        $matrizApr = [
            'filas' => [
                ['Código laboratorio' => 'MC-7701-26', 'Carga Máxima (lb)' => '44800'],
            ],
            'revision' => [
                'estado' => 'aprobada',
                'fecha_aprobacion' => date('Y-m-d H:i:s'),
                'usuario_aprobador' => 'Supervisor Test',
            ],
        ];
        guardarResultadosJsonMatriz($this->db, $this->idOS, $this->idDet, $this->idHoja, json_encode($matrizApr, JSON_UNESCAPED_UNICODE));

        $gate3 = verificarAprobacionCompletaParaInformes($this->db, $this->idHoja, $this->idDet);
        $this->assertTrue($gate3['recepcion_aprobada']);
        $this->assertTrue($gate3['captura_aprobada']);
        $this->assertTrue($gate3['aprobado']);
        $this->assertSame('', $gate3['motivo_bloqueo']);
    }

    public function testLaboratorioBloqueaEmisionInformeSiFaltaAprobacionOperaciones(): void {
        $labCtrl = new LaboratorioControlador();
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        $_SERVER['HTTP_ACCEPT'] = 'application/json';
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'id_hoja' => $this->idHoja,
            'id_detalle' => $this->idDet,
            'muestra_ids' => [1],
        ];
        $resp = new class extends Respuesta {
            public ?array $payload = null;
            public int $code = 200;
            public function enviarJson(array $datos, int $codigo = 200): void {
                $this->payload = $datos;
                $this->code = $codigo;
            }
        };

        $labCtrl->generarInformeSeleccion(new Peticion(), $resp);

        $this->assertSame(409, $resp->code);
        $this->assertSame('error', $resp->payload['status'] ?? null);
        $this->assertStringContainsString('borrador', (string)($resp->payload['message'] ?? ''));
    }

    public function testDevolverDesdeMatrizDirigidoARecepcionOAmbasAreas(): void {
        $opCtrl = new OperacionesControlador();
        $respStub = new class extends Respuesta {
            public string $redirigidoA = '';
            public function redirigir(string $url): void {
                $this->redirigidoA = $url;
            }
        };

        // 1. Devolver SOLO a Recepción desde la vista de revisión de matriz (Captura Técnica queda intacta en_revision)
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'id_detalle' => $this->idDet,
            'id_hoja' => $this->idHoja,
            'destino_devolucion' => 'recepcion',
            'motivo_devolucion' => 'Corregir edad y fecha de fabricación en Recepción',
            'redirect_to' => '/Cycsa/publico/operaciones?vista=devueltas',
        ];
        $opCtrl->devolverMatrizProducto(new Peticion(), $respStub);

        $gateSoloRec = verificarAprobacionCompletaParaInformes($this->db, $this->idHoja, $this->idDet);
        $this->assertSame('devuelta', $gateSoloRec['estado_recepcion']);
        $this->assertSame('en_revision', $gateSoloRec['estado_captura']);

        // 2. Devolver a AMBAS áreas (Recepción + Captura Técnica)
        $_POST['destino_devolucion'] = 'ambas';
        $_POST['motivo_devolucion'] = 'Revisar datos de recepción y volver a verificar carga en prensa';
        $opCtrl->devolverMatrizProducto(new Peticion(), $respStub);

        $gateAmbas = verificarAprobacionCompletaParaInformes($this->db, $this->idHoja, $this->idDet);
        $this->assertSame('devuelta', $gateAmbas['estado_recepcion']);
        $this->assertSame('devuelta', $gateAmbas['estado_captura']);
    }

    public function testVistaRevisionMatrizBloqueaEdicionTecnicaYRecepcionParaSupervisor(): void {
        $view = (string)file_get_contents(__DIR__ . '/../../app/Modulos/Operaciones/Vistas/captura_matriz.php');
        $this->assertStringContainsString('$esModoRevisionSoloLectura = ($esSupervisor && !$modoSoloCapturaTecnica);', $view);
        $this->assertStringContainsString('const ES_MODO_REVISION_SOLO_LECTURA =', $view);
        $this->assertStringContainsString('if (ES_MODO_REVISION_SOLO_LECTURA)', $view);
        $this->assertStringContainsString('ht-ro-val', $view);
        $this->assertStringContainsString('matriz-input-review-ro', $view);
        $this->assertStringContainsString('Modo Revisión (Solo lectura · ISO/IEC 17025)', $view);
        $this->assertStringContainsString('id="barra-multi-ensayos"', $view);
        $this->assertStringNotContainsString('$esSoloRecepcionCompactacion', $view);

        $ctCtrl = (string)file_get_contents(__DIR__ . '/../../app/Modulos/Operaciones/Controladores/CapturaTecnicaControlador.php');
        $this->assertStringContainsString('/Cycsa/publico/laboratorio', $ctCtrl);
        $this->assertStringContainsString('<?php if (!$esCompactacionVista): ?>', $view);
        $this->assertStringContainsString('Visualización de Matriz de Compactación', $view);

        $bandeja = (string)file_get_contents(__DIR__ . '/../../app/Modulos/Operaciones/Vistas/parciales/bandeja_revision_operaciones.php');
        $this->assertStringContainsString('modalDevolverInformeOp', $bandeja);
        $this->assertStringContainsString('id="tabla-revisiones-unificada"', $bandeja);
        $this->assertStringContainsString('filtrarTablaRevisionUnificada', $bandeja);
        $this->assertStringContainsString('modalSelectorEnsayosMatriz', $view);
    }

    public function testAcreditacionEstricta11FormatosYFirmasDinamicasUsuarioSinNoel(): void {
        // 1. Exactamente los 11 formatos oficialmente acreditados (sin Bloques)
        $oficiales = obtenerArchivosFormatosAcreditadosOficiales();
        $this->assertCount(11, $oficiales);
        $this->assertNotContains('formato_de_resistencia_de_bloques.md', $oficiales);

        foreach ($oficiales as $mdAcred) {
            $this->assertTrue(
                esEnsayoAcreditadoPorDefecto(['archivo_markdown' => $mdAcred]),
                "El formato {$mdAcred} debe estar acreditado."
            );
        }

        // Formatos NO acreditados NO muestran logo aunque el producto tenga estatus obsoleto
        foreach ([
            'formato_de_resistencia_de_bloques.md',
            'resistencia_de_mortero.md',
            'formato_de_compactacion_por_cono_de_arena.md',
            'formato_de_compactacion_por_reemplazo_de_agua_no_acreditado.md',
            'resistencia_de_martillo_suizo.md',
            'resistencia_de_nucleo_de_concreto.md',
        ] as $mdNoAcred) {
            $this->assertFalse(
                esEnsayoAcreditadoPorDefecto(['archivo_markdown' => $mdNoAcred, 'producto_estatus' => 'Acreditado']),
                "El formato {$mdNoAcred} NO debe acreditarse por defecto."
            );
        }

        // 2. Firmas dinámicas capturadas del usuario (Revisó y Aprobó) sin Noel Quintana Lira
        $detalleSim = [
            'id' => 9981,
            'codigo_os' => 'OS-2026-FIRMA',
            'descripcion_ensayo' => 'Resistencia a Compresión del Concreto',
            'archivo_markdown' => 'resistencia_de_concreto.md',
            'resultados_json' => json_encode([
                'filas' => [],
                'revision' => [
                    'estado' => 'aprobada',
                    'usuario_revisor' => 'María Fernanda Flores',
                    'cargo_revisor' => 'Coordinadora de Laboratorio',
                    'usuario_aprobador' => 'Jorge Luis Quintana',
                    'cargo_aprobador' => 'Responsable de Calidad',
                ],
            ], JSON_UNESCAPED_UNICODE),
        ];
        $firmantes = resolverFirmantesInforme($detalleSim);
        $this->assertSame('María Fernanda Flores', $firmantes['revisado_nombre']);
        $this->assertSame('Jorge Luis Quintana', $firmantes['aprobado_nombre']);
        $this->assertStringContainsString('Revisado por', $firmantes['revisado_cargo']);
        $this->assertStringContainsString('Aprobado por', $firmantes['aprobado_cargo']);

        // 3. Renderizado de matriz_print.php: logo PJLA arriba a la derecha + 2 firmas dinámicas sin Noel
        $detalle = $detalleSim;
        $schemaInfo = obtenerEsquemaPlantillaEnsayo('resistencia_de_concreto.md');
        $metadatos = resolverMetadatosEnsayo($detalle, $schemaInfo, []);
        $sinLogo = false;
        $sinLogoAcreditacion = false;
        $columnas = ['Código laboratorio', 'Nombre muestra', 'R. Compresión (lb/in²)'];
        $muestrasSeteadas = [];
        ob_start();
        include __DIR__ . '/../../app/Modulos/Operaciones/Vistas/matriz_print.php';
        $htmlPrint = (string)ob_get_clean();

        $this->assertStringContainsString('right: 9.5mm', $htmlPrint);
        $this->assertStringContainsString('linea-azul-superior', $htmlPrint);
        $this->assertStringContainsString('sello_acreditacion_pjla_134013.png', $htmlPrint);
        $this->assertStringContainsString('María Fernanda Flores', $htmlPrint);
        $this->assertStringContainsString('Jorge Luis Quintana', $htmlPrint);
        $this->assertStringNotContainsString('Noel Quintana', $htmlPrint);
    }

    public function testLaboratorioPermiteEnsayarSinAprobacionPreviaYAutoCreaPlanEnCurado(): void {
        // Insertar una muestra y espécimen en_curado (SIN plan_edad_id, SIN aprobación de Operaciones, SIN datos previos en matriz)
        $this->db->prepare("
            INSERT INTO recepcion_muestras (id_os, id_hoja, id_detalle_cotizacion, correlativo_anual, anio, codigo_muestra, codigo_campo, fecha_recepcion, recibido_por, estado)
            VALUES (:os, :hid, :det, 7701, 2026, 'MC-7701-26', 'MC-7701-26', NOW(), 1, 'En Laboratorio')
        ")->execute(['os' => $this->idOS, 'hid' => $this->idHoja, 'det' => $this->idDet]);
        $muestraIdTest = (int)$this->db->lastInsertId();

        $rotMod = new \Cycsa\Modulos\Operaciones\Modelos\RoturasModelo();
        $rotMod->crearEspecimenesParaMuestra($muestraIdTest, 1, date('Y-m-d'));
        $stEsp = $this->db->prepare("SELECT id FROM especimenes WHERE muestra_id = ? LIMIT 1");
        $stEsp->execute([$muestraIdTest]);
        $espIdTest = (int)$stEsp->fetchColumn();
        $this->assertGreaterThan(0, $espIdTest);

        // Completar recepción de la hoja (sin aprobación de Operaciones) para habilitar ensayo directo en Laboratorio
        $this->db->prepare("UPDATE hojas_solicitud SET recepcion_completa = 1, etapa_flujo = 'recepcion_completa' WHERE id = ?")->execute([$this->idHoja]);

        // Confirmar que Operaciones aún NO aprobó Recepción ni Captura Técnica
        $checkAntes = verificarAprobacionCompletaParaInformes($this->db, $this->idHoja, $this->idDet);
        $this->assertFalse($checkAntes['aprobado']);

        // 1. Ensayar ahora mismo sin plan_edad_id y sin aprobación previa -> DEBE PERMITIRLO (200 success)
        $labCtrl = new LaboratorioControlador();
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        $_SERVER['HTTP_ACCEPT'] = 'application/json';
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'formato_respuesta' => 'json',
            'id_hoja' => $this->idHoja,
            'muestra_id' => $muestraIdTest,
            'id_detalle' => $this->idDet,
            'especimen_id' => $espIdTest,
            'plan_edad_id' => 0,
            'fecha_real' => date('Y-m-d\TH:i'),
            'carga' => 45000,
            'area' => 12.5664,
            'tipo_falla' => 'Tipo 1 (Cono bien formado)',
        ];

        $resp1 = new class extends Respuesta {
            public ?array $payload = null;
            public int $code = 200;
            public function enviarJson(array $datos, int $codigo = 200): void {
                $this->payload = $datos;
                $this->code = $codigo;
            }
        };
        $labCtrl->registrarRotura(new Peticion(), $resp1);

        $this->assertSame(200, $resp1->code);
        $this->assertSame('success', $resp1->payload['status'] ?? null, 'Laboratorio debe permitir ensayar en cualquier momento: ' . ($resp1->payload['message'] ?? ''));

        // Verificar que auto-creó el plan_edad_id y marcó el espécimen como ensayado
        $stEstadoEsp = $this->db->prepare("SELECT estado FROM especimenes WHERE id = ?");
        $stEstadoEsp->execute([$espIdTest]);
        $this->assertSame('ensayado', (string)$stEstadoEsp->fetchColumn());

        // 2. Verificar que las vistas ya no muestran bloqueo de ensayo por aprobación o falta de datos previos
        $htmlLote = (string)file_get_contents(__DIR__ . '/../../app/Modulos/Operaciones/Vistas/laboratorio_lote.php');
        $htmlDet = (string)file_get_contents(__DIR__ . '/../../app/Modulos/Operaciones/Vistas/laboratorio_detalle.php');
        $this->assertStringNotContainsString('Ensayo bloqueado hasta completar registro y aprobación', $htmlLote);
        $this->assertStringContainsString('Flujo Laboratorio', $htmlLote);
        $this->assertStringNotContainsString('Sin datos registrados', $htmlLote);
        $this->assertStringNotContainsString('Requiere aprobación de Recepción y Captura Técnica en Operaciones antes de ensayar', $htmlDet);
    }

    public function testDecisionAcreditacionDesdeRtFm13CambiaFormatoImpresion(): void {
        $modelo = new \Cycsa\Modulos\Operaciones\Modelos\OperacionModelo();
        $this->db->prepare("UPDATE hojas_solicitud SET es_acreditado = 0, acreditacion_productos_json = NULL WHERE id = ?")->execute([$this->idHoja]);

        // 1. Cuando RT-FM-13 marca No Acreditado (0): aunque el ensayo sea uno de los 11 formatos acreditados,
        //    debe salir con el formato clásico anterior SIN logo PJLA.
        $detalleNoAcred = [
            'id' => $this->idDet,
            'id_detalle' => $this->idDet,
            'id_os' => $this->idOS,
            'id_hoja' => $this->idHoja,
            'codigo_os' => 'OS-NO-ACRED-TEST',
            'descripcion_ensayo' => 'Resistencia a la compresión de cilindros de concreto',
            'archivo_markdown' => 'resistencia_de_concreto.md',
            'hoja_es_acreditado' => 0,
            'hoja_acreditacion_productos_json' => null,
            'resultados_json' => json_encode([
                'filas' => [['Código laboratorio' => 'MC-9001-26', 'Carga (lb)' => '45000']],
                'metadatos' => [
                    'logo_acreditacion' => obtenerLogoAcreditacionOficialUrl(),
                ],
                'revision' => [
                    'estado' => 'aprobada',
                    'usuario_revisor' => 'Ana Revisora',
                    'usuario_aprobador' => 'Carlos Aprobador',
                ],
            ], JSON_UNESCAPED_UNICODE),
        ];

        $metaNoAcred = resolverMetadatosEnsayo($detalleNoAcred, ['archivo' => 'resistencia_de_concreto.md'], [
            'logo_acreditacion' => obtenerLogoAcreditacionOficialUrl(),
        ]);
        $this->assertSame('', $metaNoAcred['logo_acreditacion'], 'RT-FM-13 = No Acreditado debe suprimir el sello PJLA.');
        $this->assertFalse($metaNoAcred['acreditacion_activa']);

        $renderPrint = static function (array $detalle): string {
            $columnas = ['Código laboratorio', 'Carga (lb)'];
            $muestrasSeteadas = [];
            $metadatos = null;
            $sinLogo = false;
            $sinLogoAcreditacion = false;
            $esDocumentoInterno = false;
            $pagoAutorizadoEnvio = true;
            $infoVersionImpresion = ['version' => 1, 'es_actual' => true];
            ob_start();
            require __DIR__ . '/../../app/Modulos/Operaciones/Vistas/matriz_print.php';
            return (string)ob_get_clean();
        };

        $htmlNoAcred = $renderPrint($detalleNoAcred);
        $this->assertStringNotContainsString('sello_acreditacion_pjla_134013.png', $htmlNoAcred);
        $this->assertStringNotContainsString('class="logo-acreditacion-print"', $htmlNoAcred);
        $this->assertStringNotContainsString('class="badge-doc-oficial"', $htmlNoAcred);
        $this->assertStringContainsString('class="linea-azul-superior"', $htmlNoAcred);
        $this->assertStringContainsString('class="codigo-formato-sub"', $htmlNoAcred);

        // 2. Selección por producto en la MISMA Hoja RT-FM-13 (varios ensayos):
        //    Producto A = Acreditado (1) -> formato oficial PJLA; Producto B = No Acreditado (0) -> formato clásico sin logo.
        $idDetB = $this->idDet + 999;
        $mapaPorProducto = json_encode([(string)$this->idDet => 1, (string)$idDetB => 0], JSON_UNESCAPED_UNICODE);

        $detalleProdA = $detalleNoAcred;
        $detalleProdA['id'] = $this->idDet;
        $detalleProdA['id_detalle'] = $this->idDet;
        $detalleProdA['hoja_es_acreditado'] = 1;
        $detalleProdA['hoja_acreditacion_productos_json'] = $mapaPorProducto;

        $detalleProdB = $detalleProdA;
        $detalleProdB['id'] = $idDetB;
        $detalleProdB['id_detalle'] = $idDetB;

        $metaProdA = resolverMetadatosEnsayo($detalleProdA, ['archivo' => 'resistencia_de_concreto.md'], []);
        $this->assertSame(obtenerLogoAcreditacionOficialUrl(), $metaProdA['logo_acreditacion']);
        $this->assertTrue($metaProdA['acreditacion_activa']);

        $metaProdB = resolverMetadatosEnsayo($detalleProdB, ['archivo' => 'resistencia_de_concreto.md'], [
            'logo_acreditacion' => obtenerLogoAcreditacionOficialUrl(),
        ]);
        $this->assertSame('', $metaProdB['logo_acreditacion'], 'Producto B marcado No Acreditado en la misma hoja RT-FM-13 debe salir sin logo.');
        $this->assertFalse($metaProdB['acreditacion_activa']);

        $htmlProdA = $renderPrint($detalleProdA);
        $this->assertStringContainsString('sello_acreditacion_pjla_134013.png', $htmlProdA);
        $this->assertStringContainsString('class="logo-acreditacion-print"', $htmlProdA);
        $this->assertStringContainsString('class="linea-azul-superior"', $htmlProdA);
        $this->assertStringNotContainsString('class="badge-doc-oficial"', $htmlProdA);

        $htmlProdB = $renderPrint($detalleProdB);
        $this->assertStringNotContainsString('sello_acreditacion_pjla_134013.png', $htmlProdB);
        $this->assertStringNotContainsString('class="logo-acreditacion-print"', $htmlProdB);
        $this->assertStringContainsString('class="linea-azul-superior"', $htmlProdB);
        $this->assertStringNotContainsString('class="badge-doc-oficial"', $htmlProdB);

        // 3. Verificar persistencia por producto desde OperacionModelo::guardarHojaSolicitud
        $hojaAntes = $this->db->query("SELECT * FROM hojas_solicitud WHERE id = {$this->idHoja}")->fetch(\PDO::FETCH_ASSOC);
        $this->assertIsArray($hojaAntes);
        $modelo->guardarHojaSolicitud([
            'id_hoja' => $this->idHoja,
            'id_os' => $this->idOS,
            'numero_registro' => $hojaAntes['numero_registro'] ?? 'HS-TEST-ACRED',
            'acreditacion_productos_json' => $mapaPorProducto,
            'muestras_json' => $hojaAntes['muestras_json'] ?? '[]',
        ]);
        $rowGuardada = $this->db->query("SELECT es_acreditado, acreditacion_productos_json FROM hojas_solicitud WHERE id = {$this->idHoja}")->fetch(\PDO::FETCH_ASSOC);
        $this->assertSame('1', (string)($rowGuardada['es_acreditado'] ?? ''));
        $decGuardado = json_decode((string)($rowGuardada['acreditacion_productos_json'] ?? ''), true);
        $this->assertSame(1, $decGuardado[(string)$this->idDet] ?? null);
        $this->assertSame(0, $decGuardado[(string)$idDetB] ?? null);
    }

    public function testRtFm13AbreEnPantallaCompletaSinAjax(): void {
        $rutas = (string)file_get_contents(__DIR__ . '/../../rutas/web.php');
        $this->assertStringContainsString("'/hojas-servicio/formulario'", $rutas);
        $this->assertStringContainsString("[HojasServicioControlador::class, 'formulario']", $rutas);

        $vistaFull = (string)file_get_contents(__DIR__ . '/../../app/Modulos/HojasServicio/Vistas/formulario_rtfm13.php');
        $this->assertStringContainsString('rtfm13-page-mode', $vistaFull);
        $this->assertStringContainsString('window.DATOS_INICIALES_RTFM13', $vistaFull);
        $this->assertStringContainsString('Volver a O/S', $vistaFull);
        $this->assertStringNotContainsString("fetch(url", $vistaFull, 'La pantalla completa RT-FM-13 no debe hacer fetch AJAX inicial.');

        $vistaOs = (string)file_get_contents(__DIR__ . '/../../app/Modulos/OrdenesServicio/Vistas/index.php');
        $this->assertStringContainsString("'/Cycsa/publico/hojas-servicio/formulario?id_os='", $vistaOs);
        $this->assertStringContainsString("'/ordenes-servicio/ver'", $rutas);
        $this->assertStringContainsString("[OrdenesServicioControlador::class, 'ver']", $rutas);
        $this->assertStringContainsString('cy-os-page-mode', $vistaOs);
        $this->assertStringContainsString("'/Cycsa/publico/ordenes-servicio/ver?id='", $vistaOs);
    }

    public function testDocumentoOficialOperacionesPermiteAprobarUnificadoYDevolverPorResponsable(): void {
        $opCtrl = new OperacionesControlador();
        $respStub = new class extends Respuesta {
            public string $url = '';
            public function redirigir(string $url): void { $this->url = $url; }
        };

        // Preparar matriz con resultados en revisión y hoja con recepción aún en revisión
        $this->db->prepare("UPDATE hojas_solicitud SET estado_revision_recepcion = 'en_revision', recepcion_completa = 0 WHERE id = ?")->execute([$this->idHoja]);
        $payloadMatriz = [
            'version_actual' => 1,
            'filas' => [
                [
                    'Código laboratorio' => 'MC-9001-26',
                    'Nombre muestra' => 'Cilindro Final 1',
                    'Carga (lb)' => '95000',
                    'R. Compresión (lb/in²)' => '3500',
                ],
            ],
            'revision' => ['estado' => 'en_revision'],
        ];
        guardarResultadosJsonMatriz($this->db, $this->idOS, $this->idDet, $this->idHoja, json_encode($payloadMatriz, JSON_UNESCAPED_UNICODE));

        // 1. Verificar que /operaciones/documento renderiza las dos partes, aprobación unificada y selector de responsable de devolución
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = ['id_detalle' => $this->idDet, 'id_hoja' => $this->idHoja];
        ob_start();
        $opCtrl->verDocumentoTerminado(new Peticion(), $respStub);
        $htmlDoc = (string)ob_get_clean();

        $this->assertStringContainsString('Recepción: En revisión', $htmlDoc);
        $this->assertStringContainsString('Técnico: En revisión', $htmlDoc);
        $this->assertStringContainsString('name="aprobar_recepcion_tambien" value="1"', $htmlDoc);
        $this->assertStringContainsString('¿A qué área desea devolver?', $htmlDoc);
        $this->assertStringContainsString('name="destino_devolucion" value="recepcion"', $htmlDoc);
        $this->assertStringContainsString('name="destino_devolucion" value="laboratorio"', $htmlDoc);
        $this->assertStringContainsString('name="destino_devolucion" value="ambas"', $htmlDoc);

        // 2. Devolver SOLO a Recepción desde el documento: Recepción queda devuelta y Técnico sigue en_revision
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'id_detalle' => $this->idDet,
            'id_hoja' => $this->idHoja,
            'destino_devolucion' => 'recepcion',
            'motivo_devolucion' => 'Corregir fecha de fabricación en Recepción.',
            'redirect_to' => '/Cycsa/publico/operaciones/documento?id_detalle=' . $this->idDet . '&id_hoja=' . $this->idHoja,
        ];
        $opCtrl->devolverMatrizProducto(new Peticion(), $respStub);

        $estRecPostDev = (string)$this->db->query("SELECT estado_revision_recepcion FROM hojas_solicitud WHERE id = {$this->idHoja}")->fetchColumn();
        $revTecPostDev = obtenerEstadoRevisionMatriz(obtenerResultadosJsonMatriz($this->db, $this->idDet, $this->idHoja, null));
        $this->assertSame('devuelta', $estRecPostDev, 'Devolver a Recepción debe marcar Recepción como devuelta.');
        $this->assertSame('en_revision', $revTecPostDev['estado'], 'Devolver solo a Recepción NO debe alterar el estado del Técnico.');

        // 3. Aprobar documento final unificado (aprobar_recepcion_tambien=1): aprueba Recepción y Técnico juntos
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'id_detalle' => $this->idDet,
            'id_hoja' => $this->idHoja,
            'aprobar_recepcion_tambien' => '1',
            'nota_aprobacion' => 'Aprobado al final en documento oficial.',
            'redirect_to' => '/Cycsa/publico/operaciones/documento?id_detalle=' . $this->idDet . '&id_hoja=' . $this->idHoja,
        ];
        $opCtrl->aprobarMatrizProducto(new Peticion(), $respStub);

        $estRecPostApr = (string)$this->db->query("SELECT estado_revision_recepcion FROM hojas_solicitud WHERE id = {$this->idHoja}")->fetchColumn();
        $revTecPostApr = obtenerEstadoRevisionMatriz(obtenerResultadosJsonMatriz($this->db, $this->idDet, $this->idHoja, null));
        $this->assertSame('aprobada', $estRecPostApr, 'La aprobación final unificada debe aprobar Recepción automáticamente.');
        $this->assertSame('aprobada', $revTecPostApr['estado'], 'La aprobación final unificada debe aprobar el documento técnico.');

        // 4. Bandeja de Operaciones promueve Ver documento como acción principal
        $bandejaSrc = (string)file_get_contents(__DIR__ . '/../../app/Modulos/Operaciones/Vistas/parciales/bandeja_revision_operaciones.php');
        $this->assertStringContainsString('Ver documento', $bandejaSrc);
        $this->assertStringContainsString('/Cycsa/publico/operaciones/documento?id_detalle=', $bandejaSrc);
    }

    public function testPaginacionAutomaticaMultiHojaEnDocumentoPrintYPdfConMuchasMuestras(): void {
        // 1. Prueba unitaria de paginarFilasInformeOficial (pocas vs muchas muestras, horizontal y vertical)
        $filas8 = [];
        for ($i = 1; $i <= 8; $i++) {
            $filas8[] = ['Código laboratorio' => sprintf('MC-%04d-26', $i), 'Nombre muestra' => 'Cilindro ' . $i, 'Carga (lb)' => (string)(80000 + $i * 100)];
        }
        $pags8 = paginarFilasInformeOficial($filas8, false, 2);
        $this->assertCount(1, $pags8, '8 muestras en horizontal deben caber en 1 sola hoja.');

        $filas30 = [];
        for ($i = 1; $i <= 30; $i++) {
            $filas30[] = [
                'Código laboratorio' => sprintf('MC-%04d-26', 7000 + $i),
                'Nombre muestra' => 'Cilindro M-' . $i,
                'Carga (lb)' => (string)(90000 + $i * 50),
                'R. Compresión (lb/in²)' => '3500',
            ];
        }
        $pags30 = paginarFilasInformeOficial($filas30, false, 2);
        $this->assertGreaterThanOrEqual(3, count($pags30), '30 muestras en horizontal deben dividirse en al menos 3 hojas oficiales.');
        $totalReconstruido = 0;
        foreach ($pags30 as $idxP => $pg) {
            $this->assertSame($idxP + 1, $pg['pagina']);
            $this->assertSame(count($pags30), $pg['total_paginas']);
            $this->assertSame($totalReconstruido, $pg['offset_inicio']);
            $totalReconstruido += count($pg['filas']);
        }
        $this->assertSame(30, $totalReconstruido, 'No debe perderse ni duplicarse ninguna muestra al paginar.');

        // 2. Renderizar matriz_print.php con 30 muestras: múltiples .pagina-hoja, Página X de N y firmas solo al final
        $detalle30 = [
            'id' => $this->idDet,
            'codigo_os' => 'OS-MULTI-30',
            'descripcion_ensayo' => 'Resistencia a Compresión del Concreto',
            'archivo_markdown' => 'resistencia_de_concreto.md',
            'cliente_nombre' => 'Constructora 30 Muestras S.A.',
            'nombre_proyecto' => 'Torre Multi Hoja',
            'resultados_json' => json_encode(['filas' => $filas30, 'revision' => ['estado' => 'aprobada']], JSON_UNESCAPED_UNICODE),
        ];
        $detalle = $detalle30;
        $schemaInfo = obtenerEsquemaPlantillaEnsayo('resistencia_de_concreto.md');
        $metadatos = resolverMetadatosEnsayo($detalle, $schemaInfo, []);
        $columnas = $schemaInfo['columns'] ?? ['Código laboratorio', 'Nombre muestra', 'Carga (lb)', 'R. Compresión (lb/in²)'];
        $muestrasSeteadas = [];
        $sinLogo = true;
        $sinLogoAcreditacion = true;
        ob_start();
        include __DIR__ . '/../../app/Modulos/Operaciones/Vistas/matriz_print.php';
        $htmlPrint30 = (string)ob_get_clean();

        $totalPagsEsp = count($pags30);
        $this->assertSame($totalPagsEsp, substr_count($htmlPrint30, 'class="pagina-hoja '), 'Debe renderizar exactamente una .pagina-hoja por página.');
        $this->assertStringContainsString("Página 1 de {$totalPagsEsp}", $htmlPrint30);
        $this->assertStringContainsString("Página {$totalPagsEsp} de {$totalPagsEsp}", $htmlPrint30);
        $this->assertStringContainsString('MC-7001-26', $htmlPrint30);
        $this->assertStringContainsString('MC-7030-26', $htmlPrint30);
        $this->assertSame(1, substr_count($htmlPrint30, 'Última Línea'), 'La Última Línea debe aparecer únicamente en la última hoja.');
        $this->assertSame(1, substr_count($htmlPrint30, 'class="zona-firmas-pie"'), 'Las firmas oficiales deben aparecer únicamente en la última hoja.');

        // 3. Generar PDF real con Dompdf para 30 muestras: debe producir múltiples páginas reales
        $pdfBytes = generarMatrizTecnicaPDF($detalle30, [], $columnas, '', ['sin_logo' => true, 'sin_logo_acreditacion' => true]);
        $this->assertStringStartsWith('%PDF-', $pdfBytes);
        $this->assertMatchesRegularExpression('/\/Count\s+[3-9]\b/', $pdfBytes, 'El PDF generado con 30 muestras debe contener 3 o más páginas reales.');

        // 4. Visualizador documento_terminado.php con 30 muestras: muestra barra de paginación por hoja oficial
        guardarResultadosJsonMatriz($this->db, $this->idOS, $this->idDet, $this->idHoja, json_encode(['filas' => $filas30, 'revision' => ['estado' => 'en_revision']], JSON_UNESCAPED_UNICODE));
        $opCtrl = new OperacionesControlador();
        $respStub = new class extends Respuesta {
            public string $url = '';
            public function redirigir(string $url): void { $this->url = $url; }
        };
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = ['id_detalle' => $this->idDet, 'id_hoja' => $this->idHoja];
        ob_start();
        $opCtrl->verDocumentoTerminado(new Peticion(), $respStub);
        $htmlDoc30 = (string)ob_get_clean();

        $this->assertStringContainsString('id="barra-paginacion-doc-oficial"', $htmlDoc30);
        $this->assertStringContainsString('Hoja 1 (#1', $htmlDoc30);
        $this->assertStringContainsString('Hoja 2 (#', $htmlDoc30);
        $this->assertStringContainsString('MC-7030-26', $htmlDoc30);
    }

    public function testLaboratorioPermiteEnsayarEnCualquierMomentoSinBloqueoPorFechaProgramada(): void {
        // 1. Aprobar Recepción y registrar datos técnicos aprobados en la matriz
        $opCtrl = new OperacionesControlador();
        $opCtrl->ejecutarAprobacionRecepcionHoja($this->db, $this->idHoja, 1, 'Recepción OK');

        $fechaMoldeo = date('Y-m-d');
        $fechaFutura56 = date('Y-m-d', strtotime('+56 days'));
        $matrizLista = [
            'filas' => [
                [
                    'Código laboratorio' => 'MC-7701-26',
                    'Nombre muestra' => 'Columna C-1',
                    'Carga (lb)' => '45000',
                    'Área (in²)' => '12.566',
                    'R. Compresión (lb/in²)' => '3580',
                    'Fecha de Fabricación' => $fechaMoldeo,
                    'Fecha de Ensayo' => $fechaFutura56,
                    'Edad (Días)' => '56',
                ],
            ],
            'revision' => [
                'estado' => 'aprobada',
                'usuario_revisor' => 'Supervisor Test',
                'usuario_aprobador' => 'Supervisor Test',
                'fecha_aprobacion' => date('Y-m-d H:i:s'),
            ],
        ];
        guardarResultadosJsonMatriz($this->db, $this->idOS, $this->idDet, $this->idHoja, json_encode($matrizLista, JSON_UNESCAPED_UNICODE));

        // 2. Ingresar muestra y programar edad a 56 días en el futuro (muy fuera de la ventana ASTM de hoy)
        $opMod = new \Cycsa\Modulos\Operaciones\Modelos\OperacionModelo();
        $opMod->ingresarMuestrasHojaALaboratorio($this->idOS, $this->idHoja);
        $stM = $this->db->prepare("SELECT id FROM recepcion_muestras WHERE id_hoja = ? LIMIT 1");
        $stM->execute([$this->idHoja]);
        $muestraId = (int)$stM->fetchColumn();
        $this->assertGreaterThan(0, $muestraId);

        $rotMod = new \Cycsa\Modulos\Operaciones\Modelos\RoturasModelo();
        $rotMod->crearEspecimenesParaMuestra($muestraId, 1, $fechaMoldeo);
        $rotMod->guardarPlanRotura($muestraId, null, [['edad_dias' => 56, 'cantidad' => 1]], 1);

        $stEsp = $this->db->prepare("
            SELECT esp.id AS esp_id, pra.plan_edad_id
            FROM especimenes esp
            JOIN plan_rotura_asignaciones pra ON pra.especimen_id = esp.id
            WHERE esp.muestra_id = ?
            LIMIT 1
        ");
        $stEsp->execute([$muestraId]);
        $espInfo = $stEsp->fetch(PDO::FETCH_ASSOC);
        $this->assertNotEmpty($espInfo);

        // Garantizar explícitamente que la fecha programada de ese plan está 56 días en el futuro
        $this->db->prepare("UPDATE plan_rotura_edades SET fecha_programada = :fp, edad_dias = 56, tolerancia_horas = 36 WHERE id = :peid")
            ->execute(['fp' => $fechaFutura56, 'peid' => (int)$espInfo['plan_edad_id']]);

        // 3. Ensayar HOY una probeta programada para dentro de 56 días y SIN justificación -> debe pasar (status = success)
        $labCtrl = new \Cycsa\Modulos\Operaciones\Controladores\LaboratorioControlador();
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'formato_respuesta' => 'json',
            'id_hoja' => $this->idHoja,
            'id_detalle' => $this->idDet,
            'muestra_id' => $muestraId,
            'especimen_id' => (int)$espInfo['esp_id'],
            'plan_edad_id' => (int)$espInfo['plan_edad_id'],
            'fecha_real' => date('Y-m-d\TH:i'),
            'carga' => 45000,
            'area' => 12.566,
            'tipo_falla' => 'Tipo 1 (Cono bien formado)',
            'justificacion' => '',
        ];

        $resp = new class extends Respuesta {
            public ?array $payload = null;
            public int $code = 200;
            public function enviarJson(array $datos, int $codigo = 200): void {
                $this->payload = $datos;
                $this->code = $codigo;
            }
        };
        $labCtrl->registrarRotura(new Peticion(), $resp);

        $this->assertSame(200, $resp->code);
        $this->assertSame('success', $resp->payload['status'] ?? null, 'Laboratorio debe permitir ensayar en cualquier momento sin bloqueo por fecha programada: ' . ($resp->payload['message'] ?? ''));
        $this->assertSame(1, (int)($resp->payload['datos']['fuera_tolerancia'] ?? 0), 'Debe conservar la marca informativa fuera_tolerancia para trazabilidad ISO 17025.');
        $stRotCheck = $this->db->prepare("SELECT fuera_tolerancia FROM roturas WHERE especimen_id = ? LIMIT 1");
        $stRotCheck->execute([(int)$espInfo['esp_id']]);
        $this->assertSame(1, (int)$stRotCheck->fetchColumn(), 'La tabla roturas debe registrar fuera_tolerancia=1.');

        // 4. Vistas de Laboratorio muestran aviso informativo no bloqueante y atajos 'Ahora'
        $htmlLote = (string)file_get_contents(__DIR__ . '/../../app/Modulos/Operaciones/Vistas/laboratorio_lote.php');
        $htmlDet = (string)file_get_contents(__DIR__ . '/../../app/Modulos/Operaciones/Vistas/laboratorio_detalle.php');
        $this->assertStringContainsString('function establecerFechaActualRoturaLote()', $htmlLote);
        $this->assertStringContainsString('function establecerFechaActualBatchLote()', $htmlLote);
        $this->assertStringNotContainsString('justArea.required = true;', $htmlLote);
        $this->assertStringContainsString('function establecerFechaActualRoturaDetalle()', $htmlDet);
        $this->assertStringNotContainsString("document.getElementById('rot_justificacion').required = true;", $htmlDet);
    }
}
