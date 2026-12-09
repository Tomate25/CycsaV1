<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Cycsa\Nucleo\Conexion;
use Cycsa\Nucleo\Peticion;
use Cycsa\Nucleo\Respuesta;
use Cycsa\Modulos\HojasServicio\Controladores\HojasServicioControlador;
use Cycsa\Modulos\OrdenesServicio\Modelos\OrdenServicioModelo;
use PDO;

class RecepcionAgregarMuestrasProductoTest extends TestCase {

    private PDO $db;
    private OrdenServicioModelo $osModelo;
    private int $idOS = 0;
    private int $idCotizacion = 0;
    private int $idCliente = 0;
    private int $idHoja = 0;
    private int $idDetA = 0;
    private int $idDetB = 0;
    private int $idProdA = 0;
    private int $idProdB = 0;
    private array $secuenciasPrevias = [];

    protected function setUp(): void {
        parent::setUp();
        $this->db = Conexion::obtenerInstancia();
        $this->osModelo = new OrdenServicioModelo();
        try {
            $this->secuenciasPrevias = $this->db->query("SELECT anio, tipo_muestra, ultimo_correlativo FROM secuencias_muestras")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            $this->secuenciasPrevias = [];
        }

        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        $_SESSION['usuario_id'] = 1;
        $_SESSION['usuario_nombre'] = 'Test Recepción';
        $_SESSION['usuario_rol'] = 1;
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        $idCli = (int)$this->db->query("SELECT id FROM clientes LIMIT 1")->fetchColumn();
        if ($idCli <= 0) {
            $this->db->exec("INSERT INTO clientes (nombre_razon_social, numero_ruc, email, telefono) VALUES ('Cliente Test Rec', 'J0310000009999', 'rec@test.com', '22229999')");
            $idCli = (int)$this->db->lastInsertId();
        }
        $this->idCliente = $idCli;

        $idUser = (int)$this->db->query("SELECT id FROM usuarios LIMIT 1")->fetchColumn();
        if ($idUser <= 0) {
            $this->db->exec("INSERT INTO usuarios (nombre, email, password, rol_id, activo) VALUES ('Tester Rec', 'tester_rec@test.com', '123456', 1, 1)");
            $idUser = (int)$this->db->lastInsertId();
        }

        $prods = $this->db->query("SELECT id FROM productos ORDER BY id ASC LIMIT 2")->fetchAll(PDO::FETCH_ASSOC);
        $this->idProdA = !empty($prods[0]['id']) ? (int)$prods[0]['id'] : 1;
        $this->idProdB = !empty($prods[1]['id']) ? (int)$prods[1]['id'] : $this->idProdA;

        $cotCode = 'COT-REC-' . uniqid();
        $this->db->prepare("INSERT INTO cotizaciones (codigo, id_cliente, id_usuario_creador, atencion_a, nombre_proyecto, condicion_pago, estado, subtotal, total) VALUES (:code, :cli, :usr, 'Ing. Calidad', 'Proyecto Recepción Inteligente', 'Contado', 'Aprobada por Cliente', 1000, 1150)")
            ->execute(['code' => $cotCode, 'cli' => $this->idCliente, 'usr' => $idUser]);
        $this->idCotizacion = (int)$this->db->lastInsertId();

        $stmtDet = $this->db->prepare("INSERT INTO cotizacion_detalles (id_cotizacion, id_producto, descripcion_ensayo, codigo_servicio, cantidad, precio_unitario, subtotal) VALUES (:cot, :prod, :desc, :cod, 4, 100, 400)");
        $stmtDet->execute(['cot' => $this->idCotizacion, 'prod' => $this->idProdA, 'desc' => 'Resistencia a la Compresión de Concreto', 'cod' => 'CON-C39']);
        $this->idDetA = (int)$this->db->lastInsertId();

        $stmtDet->execute(['cot' => $this->idCotizacion, 'prod' => $this->idProdB, 'desc' => 'Proctor Estándar / Modificado', 'cod' => 'SUE-PR']);
        $this->idDetB = (int)$this->db->lastInsertId();

        $this->idOS = $this->osModelo->crear([
            'codigo_os' => 'OS-REC-' . uniqid(),
            'id_cotizacion' => $this->idCotizacion,
            'id_cliente' => $this->idCliente,
            'atencion_a' => 'Ing. Calidad',
            'nombre_proyecto' => 'Proyecto Recepción Inteligente',
            'forma_pago' => 'Contado',
            'tipo_contrato' => 'Puntual',
            'es_multimes' => 0,
            'estado' => 'Aprobada',
        ]);

        $anioShort = date('y');
        $muestrasInit = [
            [
                'nombre_muestra' => "MC-9001-{$anioShort}",
                'codigo_muestra' => "MC-9001-{$anioShort}",
                'descripcion' => 'Columna C-1',
                'info_importante' => 'Edad 7 días',
                'id_detalle_cotizacion' => $this->idDetA,
                'ensayo_id' => $this->idProdA,
                'datos_recepcion' => [
                    'Nombre muestra' => 'Columna C-1',
                    'Fecha de Fabricación' => '2026-11-20',
                    'Edad (Días)' => '7',
                ],
            ],
        ];
        $this->db->prepare("
            INSERT INTO hojas_solicitud (
                id_os, numero_registro, codigo_documento, fecha_hora_llegada_laboratorio,
                nombre_empresa_o_cliente, direccion_proyecto, nombre_persona_entrega_muestra,
                procedencia_punto_muestreo, nombre_persona_toma_muestra, fecha_hora_toma_muestra,
                nombre_recibe_cycsa, muestras_json, recepcion_completa, etapa_flujo
            ) VALUES (
                :id_os, :reg, 'CYCSA-RT-FM-13', NOW(),
                'Cliente Test Rec', 'Obra Central', 'Juan Pérez',
                'Frente Norte', 'Técnico CYCSA', NOW(),
                'Recepcionista CYCSA', :mjson, 1, 'recepcion_completa'
            )
        ")->execute([
            'id_os' => $this->idOS,
            'reg' => 'REG-TEST-' . uniqid(),
            'mjson' => json_encode($muestrasInit, JSON_UNESCAPED_UNICODE),
        ]);
        $this->idHoja = (int)$this->db->lastInsertId();

        $idPlt = (int)$this->db->query("SELECT id FROM plantillas ORDER BY id ASC LIMIT 1")->fetchColumn();
        if ($idPlt <= 0) {
            $this->db->exec("INSERT INTO plantillas (codigo, nombre, tipo_ensayo, version_actual, activo) VALUES ('PLT-TEST-REC', 'Plantilla Test Rec', 'Concreto', 1, 1)");
            $idPlt = (int)$this->db->lastInsertId();
        }

        $this->db->prepare("
            INSERT INTO hojas_solicitud_detalles (
                id_hoja_solicitud, id_detalle_cotizacion, orden, codigo_muestra,
                descripcion_ubicacion, observacion_edad, datos_recepcion_json,
                ensayo_id, plantilla_id, bloqueado_recepcion
            ) VALUES (
                :hid, :det, 1, :cod,
                'Columna C-1', 'Edad 7 días', :drec,
                :eid, :pid, 0
            )
        ")->execute([
            'hid' => $this->idHoja,
            'det' => $this->idDetA,
            'cod' => "MC-9001-{$anioShort}",
            'drec' => json_encode($muestrasInit[0]['datos_recepcion'], JSON_UNESCAPED_UNICODE),
            'eid' => $this->idProdA,
            'pid' => $idPlt,
        ]);
    }

    protected function tearDown(): void {
        $_GET = [];
        $_POST = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';

        if ($this->idHoja > 0) {
            try {
                $this->db->prepare("DELETE FROM hojas_solicitud_detalles WHERE id_hoja_solicitud = ?")->execute([$this->idHoja]);
                $this->db->prepare("DELETE FROM hojas_solicitud WHERE id = ?")->execute([$this->idHoja]);
            } catch (\Throwable $e) {
            }
        }
        if ($this->idOS > 0) {
            try {
                $this->db->prepare("DELETE FROM orden_servicio_ensayos_permitidos WHERE id_os = ?")->execute([$this->idOS]);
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

    public function testAgregarMasMuestrasAProductoCompletadoPreservaPreviasYAgregaPendientes(): void {
        $ctrl = new HojasServicioControlador();
        $res = $ctrl->ejecutarAgregarMuestrasAProducto($this->db, $this->idHoja, $this->idDetA, 2, 'MC');

        $this->assertSame('success', $res['status']);
        $this->assertSame(2, $res['cantidad_agregada']);
        $this->assertCount(2, $res['codigos_agregados']);
        $this->assertNotEquals($res['codigos_agregados'][0], $res['codigos_agregados'][1]);

        $anioShort = date('y');
        $stmt = $this->db->prepare("SELECT codigo_muestra, id_detalle_cotizacion, datos_recepcion_json FROM hojas_solicitud_detalles WHERE id_hoja_solicitud = ? ORDER BY orden ASC");
        $stmt->execute([$this->idHoja]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $this->assertCount(3, $rows);
        // La muestra previa completada mantiene intactos sus datos_recepcion_json
        $this->assertSame("MC-9001-{$anioShort}", $rows[0]['codigo_muestra']);
        $prevJson = json_decode((string)$rows[0]['datos_recepcion_json'], true);
        $this->assertSame('Columna C-1', $prevJson['Nombre muestra'] ?? '');
        $this->assertSame('2026-11-20', $prevJson['Fecha de Fabricación'] ?? '');

        // Las 2 muestras nuevas quedan pendientes (sin datos_recepcion_json) y en el mismo producto
        $this->assertSame($this->idDetA, (int)$rows[1]['id_detalle_cotizacion']);
        $this->assertNull($rows[1]['datos_recepcion_json']);
        $this->assertSame($this->idDetA, (int)$rows[2]['id_detalle_cotizacion']);
        $this->assertNull($rows[2]['datos_recepcion_json']);

        // La hoja vuelve a borrador de recepción para completar las muestras nuevas
        $stHoja = $this->db->prepare("SELECT recepcion_completa, etapa_flujo, muestras_json FROM hojas_solicitud WHERE id = ?");
        $stHoja->execute([$this->idHoja]);
        $hojaRow = $stHoja->fetch(PDO::FETCH_ASSOC);
        $this->assertSame(0, (int)$hojaRow['recepcion_completa']);
        $this->assertSame('recepcion_borrador', $hojaRow['etapa_flujo']);
        $mJson = json_decode((string)$hojaRow['muestras_json'], true);
        $this->assertCount(3, $mJson);
    }

    public function testAgregarMuestrasAProductoSinMuestrasYRechazarDesactivado(): void {
        $ctrl = new HojasServicioControlador();

        // Agregar a producto B (que tenía 0 muestras) con prefijo MS
        $resB = $ctrl->ejecutarAgregarMuestrasAProducto($this->db, $this->idHoja, $this->idDetB, 1, 'MS');
        $this->assertSame('success', $resB['status']);
        $this->assertStringStartsWith('MS-', $resB['codigos_agregados'][0]);

        // Desactivar producto B en orden_servicio_ensayos_permitidos (solo permitir A)
        $this->osModelo->guardarEnsayosPermitidos($this->idOS, [$this->idDetA]);
        $resRech = $ctrl->ejecutarAgregarMuestrasAProducto($this->db, $this->idHoja, $this->idDetB, 1, 'MS');
        $this->assertSame('error', $resRech['status']);
        $this->assertSame(409, $resRech['http_code']);

        // Cantidad fuera de rango
        $resCant = $ctrl->ejecutarAgregarMuestrasAProducto($this->db, $this->idHoja, $this->idDetA, 0, 'MC');
        $this->assertSame('error', $resCant['status']);
        $this->assertSame(400, $resCant['http_code']);
    }

    public function testDatosRecepcionAjaxDevuelvePrefijoYMuestrasSeparables(): void {
        $ctrl = new HojasServicioControlador();
        $ctrl->ejecutarAgregarMuestrasAProducto($this->db, $this->idHoja, $this->idDetA, 1, 'MC');

        $_GET = ['id_hoja' => $this->idHoja];
        $respuesta = new class extends Respuesta {
            public ?array $payload = null;
            public int $statusCode = 200;
            public function enviarJson(array $datos, int $codigo = 200): void {
                $this->payload = $datos;
                $this->statusCode = $codigo;
            }
        };

        $ctrl->datosRecepcionAjax(new Peticion(), $respuesta);

        $this->assertSame(200, $respuesta->statusCode);
        $this->assertSame('success', $respuesta->payload['status'] ?? null);
        $this->assertSame('MC', $respuesta->payload['hoja']['prefijo_muestra'] ?? null);
        $this->assertCount(2, $respuesta->payload['muestras'] ?? []);
        // Primera muestra ya tiene datos guardados; segunda es nueva/pendiente
        $this->assertNotEmpty($respuesta->payload['muestras'][0]['datos_recepcion']['Fecha de Fabricación'] ?? '');
        $this->assertEmpty($respuesta->payload['muestras'][1]['datos_recepcion']['Fecha de Fabricación'] ?? '');
    }

    public function testVistaDatosRecepcionIncluyeSelectorRapidoExclusivoFechaFabricacion(): void {
        $rutaVista = __DIR__ . '/../../app/Modulos/OrdenesServicio/Vistas/index.php';
        $html = (string)file_get_contents($rutaVista);

        $this->assertStringContainsString('id="rec_fecha_fab_rapida_bar"', $html);
        $this->assertStringContainsString('id="rec_fecha_fab_masiva"', $html);
        $this->assertStringContainsString("establecerFechaFabRapidaAtajo(0)", $html);
        $this->assertStringContainsString("establecerFechaFabRapidaAtajo(-1)", $html);
        $this->assertStringContainsString("aplicarFechaFabricacionMasiva('todas')", $html);
        $this->assertStringContainsString("aplicarFechaFabricacionMasiva('vacias')", $html);
        $this->assertStringContainsString("aplicarFechaFabricacionMasiva('seleccionadas')", $html);
        $this->assertStringContainsString('class="rec-chk-fila-fab"', $html);
        $this->assertStringContainsString('function aplicarFechaFabricacionMasiva(', $html);
        $this->assertStringContainsString('recalcularFilaDatosRecepcion(tr, inpFab);', $html);
    }

    public function testOrdenesServicioExponeEstadoRecepcionDevueltaYPriorizaHojaDevueltaEnAjax(): void {
        $motivo = 'Corregir temperatura a 31 °C';
        $this->db->prepare("
            UPDATE hojas_solicitud
            SET estado_revision_recepcion = 'devuelta',
                motivo_devolucion_recepcion = :motivo,
                recepcion_completa = 1
            WHERE id = :id_hoja
        ")->execute([
            'motivo' => $motivo,
            'id_hoja' => $this->idHoja,
        ]);

        // Crear una segunda hoja más reciente en borrador (escenario multi-hoja)
        $idHojaNueva = 0;
        try {
            $this->db->prepare("
                INSERT INTO hojas_solicitud (
                    id_os, numero_registro, codigo_documento, fecha_hora_llegada_laboratorio,
                    nombre_empresa_o_cliente, direccion_proyecto, nombre_persona_entrega_muestra,
                    procedencia_punto_muestreo, nombre_persona_toma_muestra, fecha_hora_toma_muestra,
                    nombre_recibe_cycsa, muestras_json, recepcion_completa, etapa_flujo, estado_revision_recepcion
                ) VALUES (
                    :id_os, :reg, 'CYCSA-RT-FM-13', NOW(),
                    'Cliente Test Rec', 'Obra Central', 'Juan Pérez',
                    'Frente Norte', 'Técnico CYCSA', NOW(),
                    'Recepcionista CYCSA', '[]', 0, 'recepcion_borrador', 'borrador'
                )
            ")->execute([
                'id_os' => $this->idOS,
                'reg' => 'REG-BORRADOR-' . uniqid(),
            ]);
            $idHojaNueva = (int)$this->db->lastInsertId();

            // 1) obtenerTodas debe traer estado_revision_recepcion y motivo_devolucion_recepcion
            $lista = $this->osModelo->obtenerTodas('', 'todas', ['id_os' => $this->idOS]);
            $this->assertNotEmpty($lista);
            $hojasTodas = $lista[0]['hojas_servicio'] ?? [];
            $hojaDevLista = null;
            foreach ($hojasTodas as $hRow) {
                if ((int)$hRow['id'] === $this->idHoja) {
                    $hojaDevLista = $hRow;
                    break;
                }
            }
            $this->assertNotNull($hojaDevLista);
            $this->assertSame('devuelta', $hojaDevLista['estado_revision_recepcion'] ?? null);
            $this->assertSame($motivo, $hojaDevLista['motivo_devolucion_recepcion'] ?? null);

            // 2) obtenerPorId también debe incluir estado_revision_recepcion y motivo_devolucion_recepcion
            $detalleOS = $this->osModelo->obtenerPorId($this->idOS);
            $this->assertNotNull($detalleOS);
            $hojaDevDet = null;
            foreach (($detalleOS['hojas_servicio'] ?? []) as $hRowDet) {
                if ((int)$hRowDet['id'] === $this->idHoja) {
                    $hojaDevDet = $hRowDet;
                    break;
                }
            }
            $this->assertNotNull($hojaDevDet);
            $this->assertSame('devuelta', $hojaDevDet['estado_revision_recepcion'] ?? null);
            $this->assertSame($motivo, $hojaDevDet['motivo_devolucion_recepcion'] ?? null);

            // 3) datosRecepcionAjax llamado solo con id_os debe priorizar la hoja devuelta sobre la borrador más nueva
            $_GET = ['id_os' => $this->idOS];
            $respuesta = new class extends Respuesta {
                public ?array $payload = null;
                public int $statusCode = 200;
                public function enviarJson(array $datos, int $codigo = 200): void {
                    $this->payload = $datos;
                    $this->statusCode = $codigo;
                }
            };
            $ctrl = new HojasServicioControlador();
            $ctrl->datosRecepcionAjax(new Peticion(), $respuesta);

            $this->assertSame(200, $respuesta->statusCode);
            $this->assertSame($this->idHoja, (int)($respuesta->payload['hoja']['id'] ?? 0));
            $this->assertSame('devuelta', $respuesta->payload['hoja']['estado_revision_recepcion'] ?? null);
            $this->assertSame($motivo, $respuesta->payload['hoja']['motivo_devolucion_recepcion'] ?? null);
        } finally {
            if ($idHojaNueva > 0) {
                $this->db->prepare("DELETE FROM hojas_solicitud WHERE id = ?")->execute([$idHojaNueva]);
            }
        }
    }

    public function testVistaOrdenesServicioMuestraRecepcionDevueltaYPermiteEditarMuestrasLlenas(): void {
        $rutaVista = __DIR__ . '/../../app/Modulos/OrdenesServicio/Vistas/index.php';
        $html = (string)file_get_contents($rutaVista);

        $this->assertStringContainsString('id="alerta-recepcion-devuelta-os"', $html);
        $this->assertStringContainsString('id="alerta-recepcion-devuelta-vista-unica"', $html);
        $this->assertStringContainsString('Recepción Devuelta', $html);
        $this->assertStringContainsString('Corregir Recepción', $html);
        $this->assertStringContainsString('window.recEstadoRevisionActual = estRevRec;', $html);
        $this->assertStringContainsString("const esModoCorreccionDevuelta = (window.recEstadoRevisionActual === 'devuelta');", $html);
        $this->assertStringContainsString('function abrirPrimerProductoCompletadoRecepcion()', $html);
        $this->assertStringContainsString('Ver y editar muestras llenas', $html);
        $this->assertStringContainsString('window.recRequiereRecargaPaginaAlCerrar = true;', $html);
        $this->assertStringContainsString('id="rec_confirm_parcial_bar"', $html);
        $this->assertStringContainsString('function confirmarEnvioParcialRecepcion()', $html);
        $this->assertStringContainsString('RECEPCION_PARCIAL_CONFIRMAR', $html);
        $this->assertStringContainsString('confirmar_envio_parcial', $html);
    }

    public function testEnvioParcialRecepcionARevisionConConfirmacionYValidacionDeEmpezadas(): void {
        // Asegurar que el producto A usa formato resistencia_de_concreto para ejercer validación real de Fecha de Fabricación
        $idProdConcreto = (int)$this->db->query("
            SELECT p.id
            FROM productos p
            INNER JOIN formatos_ensayos fe ON fe.id = p.formato_id
            WHERE LOWER(COALESCE(fe.archivo_markdown, '')) LIKE '%resistencia_de_concreto%'
              AND LOWER(COALESCE(fe.archivo_markdown, '')) NOT LIKE '%compactacion%'
            ORDER BY p.id ASC
            LIMIT 1
        ")->fetchColumn();
        $this->assertGreaterThan(0, $idProdConcreto, 'Debe existir al menos un producto con formato resistencia_de_concreto.');

        $this->db->prepare("UPDATE cotizacion_detalles SET id_producto = ? WHERE id = ?")->execute([$idProdConcreto, $this->idDetA]);
        $this->db->prepare("UPDATE hojas_solicitud_detalles SET ensayo_id = ? WHERE id_hoja_solicitud = ?")->execute([$idProdConcreto, $this->idHoja]);

        $ctrl = new HojasServicioControlador();
        // Agregar 2 muestras adicionales que quedan en blanco
        $resAdd = $ctrl->ejecutarAgregarMuestrasAProducto($this->db, $this->idHoja, $this->idDetA, 2, 'MC');
        $this->assertSame('success', $resAdd['status']);
        $cod2 = $resAdd['codigos_agregados'][0];
        $cod3 = $resAdd['codigos_agregados'][1];

        $anioShort = date('y');
        $cod1 = "MC-9001-{$anioShort}";

        // Simular que cod2 y cod3 solo tienen Nombre muestra (como cuando se crea la RT-FM-13 y quedan en blanco)
        $this->db->prepare("UPDATE hojas_solicitud_detalles SET datos_recepcion_json = :j WHERE id_hoja_solicitud = :h AND codigo_muestra = :c")
            ->execute(['j' => json_encode(['Nombre muestra' => 'Muestra tomada en campo'], JSON_UNESCAPED_UNICODE), 'h' => $this->idHoja, 'c' => $cod2]);
        $this->db->prepare("UPDATE hojas_solicitud_detalles SET datos_recepcion_json = :j WHERE id_hoja_solicitud = :h AND codigo_muestra = :c")
            ->execute(['j' => json_encode(['Nombre muestra' => 'Muestra tomada en campo'], JSON_UNESCAPED_UNICODE), 'h' => $this->idHoja, 'c' => $cod3]);

        // 1) Sin confirmar_envio_parcial -> debe responder 409 needs_confirmation (1 completa, 2 en blanco)
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        $_SERVER['HTTP_ACCEPT'] = 'application/json';
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'id_hoja' => $this->idHoja,
        ];
        $respConfirm = new class extends Respuesta {
            public ?array $payload = null;
            public int $statusCode = 200;
            public function enviarJson(array $datos, int $codigo = 200): void {
                $this->payload = $datos;
                $this->statusCode = $codigo;
            }
        };
        $ctrl->enviarRecepcionARevision(new Peticion(), $respConfirm);
        $this->assertSame(409, $respConfirm->statusCode);
        $this->assertSame('needs_confirmation', $respConfirm->payload['status'] ?? null);
        $this->assertSame('RECEPCION_PARCIAL_CONFIRMAR', $respConfirm->payload['code'] ?? null);
        $this->assertSame(1, (int)($respConfirm->payload['muestras_completas_count'] ?? 0));
        $this->assertSame(2, (int)($respConfirm->payload['muestras_en_blanco_count'] ?? 0));
        $this->assertSame([$cod2, $cod3], $respConfirm->payload['muestras_en_blanco'] ?? []);

        // 2) Si el usuario empezó a llenar cod2 (ej. Temp. 31) sin Fecha de Fabricación -> 422 bloqueando SOLO cod2 (no cod3 en blanco)
        $this->db->prepare("UPDATE hojas_solicitud_detalles SET datos_recepcion_json = :j WHERE id_hoja_solicitud = :h AND codigo_muestra = :c")
            ->execute(['j' => json_encode(['Nombre muestra' => 'Columna C-2', 'Temp. (°C)' => '31'], JSON_UNESCAPED_UNICODE), 'h' => $this->idHoja, 'c' => $cod2]);
        $respHalf = new class extends Respuesta {
            public ?array $payload = null;
            public int $statusCode = 200;
            public function enviarJson(array $datos, int $codigo = 200): void {
                $this->payload = $datos;
                $this->statusCode = $codigo;
            }
        };
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'id_hoja' => $this->idHoja,
            'confirmar_envio_parcial' => '1',
        ];
        $ctrl->enviarRecepcionARevision(new Peticion(), $respHalf);
        $this->assertSame(422, $respHalf->statusCode);
        $this->assertSame('RECEPCION_INCOMPLETA', $respHalf->payload['code'] ?? null);
        $this->assertSame(["{$cod2}: Fecha de Fabricación"], $respHalf->payload['faltantes'] ?? []);

        // 3) Volver cod2 a blanco y confirmar envío parcial -> 200 success y estado_revision_recepcion = 'en_revision'
        $this->db->prepare("UPDATE hojas_solicitud_detalles SET datos_recepcion_json = :j WHERE id_hoja_solicitud = :h AND codigo_muestra = :c")
            ->execute(['j' => json_encode(['Nombre muestra' => 'Muestra tomada en campo'], JSON_UNESCAPED_UNICODE), 'h' => $this->idHoja, 'c' => $cod2]);
        $respOk = new class extends Respuesta {
            public ?array $payload = null;
            public int $statusCode = 200;
            public function enviarJson(array $datos, int $codigo = 200): void {
                $this->payload = $datos;
                $this->statusCode = $codigo;
            }
        };
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'id_hoja' => $this->idHoja,
            'confirmar_envio_parcial' => '1',
        ];
        $ctrl->enviarRecepcionARevision(new Peticion(), $respOk);
        $this->assertSame(200, $respOk->statusCode);
        $this->assertSame('success', $respOk->payload['status'] ?? null);
        $this->assertTrue((bool)($respOk->payload['envio_parcial'] ?? false));
        $this->assertSame('en_revision', $respOk->payload['estado_revision_recepcion'] ?? null);
        $this->assertSame(1, (int)($respOk->payload['muestras_completas_count'] ?? 0));
        $this->assertSame(2, (int)($respOk->payload['muestras_en_blanco_count'] ?? 0));

        // 4) Si TODAS las muestras están en blanco (0 completas) -> debe bloquear con 422 incluso con confirmar_envio_parcial=1
        $this->db->prepare("UPDATE hojas_solicitud_detalles SET datos_recepcion_json = :j WHERE id_hoja_solicitud = :h AND codigo_muestra = :c")
            ->execute(['j' => json_encode(['Nombre muestra' => 'Muestra tomada en campo'], JSON_UNESCAPED_UNICODE), 'h' => $this->idHoja, 'c' => $cod1]);
        $this->db->prepare("UPDATE hojas_solicitud SET muestras_json = '[]' WHERE id = :h")
            ->execute(['h' => $this->idHoja]);
        $respVacia = new class extends Respuesta {
            public ?array $payload = null;
            public int $statusCode = 200;
            public function enviarJson(array $datos, int $codigo = 200): void {
                $this->payload = $datos;
                $this->statusCode = $codigo;
            }
        };
        $ctrl->enviarRecepcionARevision(new Peticion(), $respVacia);
        $this->assertSame(422, $respVacia->statusCode);
        $this->assertSame('RECEPCION_INCOMPLETA', $respVacia->payload['code'] ?? null);

        unset($_SERVER['HTTP_X_REQUESTED_WITH'], $_SERVER['HTTP_ACCEPT']);
    }
}
