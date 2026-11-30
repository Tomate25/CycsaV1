<?php

declare(strict_types=1);

namespace Tests\Unit;

use Cycsa\Nucleo\Conexion;
use Cycsa\Nucleo\Peticion;
use Cycsa\Nucleo\Respuesta;
use Cycsa\Modulos\HojasServicio\Controladores\HojasServicioControlador;
use Cycsa\Modulos\Operaciones\Modelos\OperacionModelo;
use Cycsa\Modulos\OrdenesServicio\Modelos\OrdenServicioModelo;
use PDO;
use PHPUnit\Framework\TestCase;

class RespuestaCapturaDistribuidor extends Respuesta {
    public ?array $jsonRespuesta = null;
    public int $codigoHttp = 200;
    public ?string $redireccion = null;

    public function enviarJson(array $datos, int $codigo = 200): void {
        $this->jsonRespuesta = $datos;
        $this->codigoHttp = $codigo;
    }

    public function redirigir(string $url): void {
        $this->redireccion = $url;
    }
}

class DistribuidorMuestrasRtfm13Test extends TestCase {
    private PDO $db;
    private HojasServicioControlador $controlador;
    private OperacionModelo $opModelo;
    private int $idCliente = 0;
    private int $idCot = 0;
    private int $idOS = 0;
    private int $idDetComercial = 0;
    private int $idDetProd1 = 0;
    private int $idDetProd2 = 0;
    private int $idDetProd3 = 0;
    private int $idProd1 = 0;
    private int $idProd2 = 0;
    private int $idProd3 = 0;
    private array $secuenciasBackup = [];

    protected function setUp(): void {
        $this->db = Conexion::obtenerInstancia();
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->controlador = new HojasServicioControlador();
        $this->opModelo = new OperacionModelo();

        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        $_SESSION['usuario_id'] = 1;
        $_SESSION['usuario_nombre'] = 'Admin Test';
        $_SESSION['usuario_rol'] = 1;
        $_SESSION['permisos'] = [
            'recepcion' => ['ver' => 1, 'crear_editar' => 1, 'eliminar' => 1],
            'ordenes_servicio' => ['ver' => 1, 'crear_editar' => 1, 'eliminar' => 1],
            'operaciones' => ['ver' => 1, 'crear_editar' => 1, 'eliminar' => 1],
        ];
        $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['SCRIPT_NAME'] = '/Cycsa/publico/index.php';
        unset($_SESSION['error'], $_SESSION['exito']);

        try {
            $this->secuenciasBackup = $this->db->query("SELECT anio, tipo_muestra, ultimo_correlativo FROM secuencias_muestras")->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            $this->secuenciasBackup = [];
        }

        $prods = $this->db->query("SELECT id, nombre_comercial FROM productos WHERE activo = 1 ORDER BY id ASC LIMIT 3")->fetchAll(PDO::FETCH_ASSOC);
        $this->assertCount(3, $prods, 'Se requieren al menos 3 productos activos en cycsa_test');
        $this->idProd1 = (int)$prods[0]['id'];
        $this->idProd2 = (int)$prods[1]['id'];
        $this->idProd3 = (int)$prods[2]['id'];

        $this->db->exec("INSERT INTO clientes (nombre_razon_social, numero_ruc, email, telefono) VALUES ('Cliente Distribuidor 16 Muestras', 'J0310000999991', 'dist16@test.local', '22224444')");
        $this->idCliente = (int)$this->db->lastInsertId();

        $uniq = substr(bin2hex(random_bytes(4)), 0, 8);
        $codCot = 'CD-' . $uniq;
        $stmtCot = $this->db->prepare("INSERT INTO cotizaciones (codigo, id_cliente, id_usuario_creador, atencion_a, nombre_proyecto, condicion_pago, estado, subtotal, total) VALUES (?, ?, 1, 'Ing. Obra', 'Proyecto Distribución 16', 'Contado', 'Aprobada por Cliente', 1000, 1000)");
        $stmtCot->execute([$codCot, $this->idCliente]);
        $this->idCot = (int)$this->db->lastInsertId();

        // Línea comercial genérica (id_producto NULL) + 3 productos técnicos del anexo mensual
        $stmtDet = $this->db->prepare("INSERT INTO cotizacion_detalles (id_cotizacion, id_producto, descripcion_ensayo, cantidad, precio_unitario, subtotal, es_incluido_anexo_mensual) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmtDet->execute([$this->idCot, null, 'Servicio mensual de laboratorio in situ (30 días)', 1, 1000, 1000, 0]);
        $this->idDetComercial = (int)$this->db->lastInsertId();

        $stmtDet->execute([$this->idCot, $this->idProd1, 'Producto Técnico A (Concreto)', 1, 0, 0, 1]);
        $this->idDetProd1 = (int)$this->db->lastInsertId();

        $stmtDet->execute([$this->idCot, $this->idProd2, 'Producto Técnico B (Compactación)', 1, 0, 0, 1]);
        $this->idDetProd2 = (int)$this->db->lastInsertId();

        $stmtDet->execute([$this->idCot, $this->idProd3, 'Producto Técnico C (Granulometría)', 1, 0, 0, 1]);
        $this->idDetProd3 = (int)$this->db->lastInsertId();

        $codOS = 'OS-D-' . $uniq;
        $osModelo = new OrdenServicioModelo();
        $this->idOS = $osModelo->crear([
            'codigo_os' => $codOS,
            'id_cotizacion' => $this->idCot,
            'id_cliente' => $this->idCliente,
            'id_cliente_factura' => $this->idCliente,
            'id_cliente_informe' => $this->idCliente,
            'atencion_a' => 'Ing. Obra',
            'nombre_proyecto' => 'Proyecto Distribución 16',
            'forma_pago' => 'Contado',
            'condicion_comercial' => 'contado',
            'tipo_contrato' => 'Mensual',
            'es_multimes' => 1,
            'duracion_meses' => 1,
            'fecha_inicio' => date('Y-m-d'),
            'fecha_fin' => date('Y-m-d', strtotime('+30 days')),
            'estado' => 'Aprobada',
        ]);

        $stmtPerm = $this->db->prepare("INSERT INTO orden_servicio_ensayos_permitidos (id_os, id_cotizacion_detalle) VALUES (?, ?)");
        foreach ([$this->idDetComercial, $this->idDetProd1, $this->idDetProd2, $this->idDetProd3] as $detId) {
            $stmtPerm->execute([$this->idOS, $detId]);
        }
    }

    protected function tearDown(): void {
        if ($this->idOS > 0) {
            $this->db->prepare("DELETE FROM hojas_matrices_resultados WHERE id_os = ?")->execute([$this->idOS]);
            $this->db->prepare("DELETE FROM recepcion_muestras WHERE id_os = ?")->execute([$this->idOS]);
            $this->db->prepare("DELETE hsd FROM hojas_solicitud_detalles hsd INNER JOIN hojas_solicitud hs ON hs.id = hsd.id_hoja_solicitud WHERE hs.id_os = ?")->execute([$this->idOS]);
            $this->db->prepare("DELETE FROM hojas_solicitud WHERE id_os = ?")->execute([$this->idOS]);
            $this->db->prepare("DELETE FROM orden_servicio_ensayos_permitidos WHERE id_os = ?")->execute([$this->idOS]);
            $this->db->prepare("DELETE FROM ordenes_servicio WHERE id = ?")->execute([$this->idOS]);
        }
        if ($this->idCot > 0) {
            $this->db->prepare("DELETE FROM cotizacion_detalles WHERE id_cotizacion = ?")->execute([$this->idCot]);
            $this->db->prepare("DELETE FROM cotizaciones WHERE id = ?")->execute([$this->idCot]);
        }
        if ($this->idCliente > 0) {
            $this->db->prepare("DELETE FROM clientes WHERE id = ?")->execute([$this->idCliente]);
        }
        if (!empty($this->secuenciasBackup)) {
            $stmtRest = $this->db->prepare("UPDATE secuencias_muestras SET ultimo_correlativo = ? WHERE anio = ? AND tipo_muestra = ?");
            foreach ($this->secuenciasBackup as $row) {
                $stmtRest->execute([(int)$row['ultimo_correlativo'], (int)$row['anio'], (string)$row['tipo_muestra']]);
            }
        }
        $_POST = [];
        $_GET = [];
    }

    public function testPartialDistribuidorIncluidoEnAmbosModalesRtfm13(): void {
        $partial = __DIR__ . '/../../app/Modulos/HojasServicio/Vistas/partials/distribuidor_muestras_productos_rtfm13.php';
        $vistaOS = file_get_contents(__DIR__ . '/../../app/Modulos/OrdenesServicio/Vistas/index.php');
        $vistaHS = file_get_contents(__DIR__ . '/../../app/Modulos/HojasServicio/Vistas/index.php');

        $this->assertFileExists($partial);
        $this->assertStringContainsString('distribuidor_muestras_productos_rtfm13.php', (string)$vistaOS);
        $this->assertStringContainsString('distribuidor_muestras_productos_rtfm13.php', (string)$vistaHS);
        $this->assertStringContainsString('inicializarDistribuidorProductosRTFM13(true)', (string)$vistaOS);
        $this->assertStringContainsString('inicializarDistribuidorProductosRTFM13(true)', (string)$vistaHS);
        $this->assertStringContainsString('chk_sel_todas_muestras_rtfm13', (string)$vistaOS);
        $this->assertStringContainsString('chk_sel_todas_muestras_rtfm13', (string)$vistaHS);
    }

    public function testHojaSolicitudDatosAjaxExcluyeLineaComercialMensualSiHayProductosTecnicos(): void {
        $_GET = ['id_os' => $this->idOS, 'nueva' => '1'];
        $resp = new RespuestaCapturaDistribuidor();
        $this->controlador->hojaSolicitudDatosAjax(new Peticion(), $resp);

        $this->assertSame('success', $resp->jsonRespuesta['status'] ?? null);
        $prods = $resp->jsonRespuesta['productos_permitidos_os'] ?? [];
        $this->assertCount(3, $prods, 'Solo deben mostrarse los 3 productos técnicos, excluyendo la línea comercial genérica mensual.');
        $detIds = array_map(static fn($p) => (int)($p['id_detalle_cotizacion'] ?? 0), $prods);
        $this->assertNotContains($this->idDetComercial, $detIds);
        $this->assertContains($this->idDetProd1, $detIds);
        $this->assertContains($this->idDetProd2, $detIds);
        $this->assertContains($this->idDetProd3, $detIds);

        // Tampoco debe aparecer ni contarse en os_referencia.ensayos, ensayos_disponibles_os, detalles_cotizacion_os ni total_contratado
        $osRefEns = $resp->jsonRespuesta['os_referencia']['ensayos'] ?? [];
        $this->assertCount(3, $osRefEns, 'os_referencia.ensayos en RT-FM-13 no debe incluir la línea comercial mensual.');
        $this->assertNotContains($this->idDetComercial, array_map(static fn($e) => (int)($e['id'] ?? 0), $osRefEns));

        $ensDisp = $resp->jsonRespuesta['ensayos_disponibles_os'] ?? [];
        $this->assertCount(3, $ensDisp, 'ensayos_disponibles_os no debe incluir la línea comercial mensual.');
        $this->assertNotContains($this->idDetComercial, array_map(static fn($e) => (int)($e['id_detalle'] ?? 0), $ensDisp));

        $detsCotOs = $resp->jsonRespuesta['detalles_cotizacion_os'] ?? [];
        $this->assertCount(3, $detsCotOs, 'detalles_cotizacion_os no debe incluir la línea comercial mensual.');
        $this->assertNotContains($this->idDetComercial, array_map(static fn($e) => (int)($e['id'] ?? 0), $detsCotOs));

        $this->assertEquals(3, $resp->jsonRespuesta['total_contratado'] ?? 0, 'total_contratado no debe sumar la línea comercial mensual.');
        $this->assertStringNotContainsStringIgnoringCase(
            'Servicio mensual de laboratorio',
            (string)($resp->jsonRespuesta['hoja']['descripcion_ensayo'] ?? ''),
            'hoja.descripcion_ensayo en RT-FM-13 no debe tomar la línea comercial mensual.'
        );
    }

    public function testDistribuir16MuestrasEn3ProductosPropagaATodoElFlujo(): void {
        // Simula la distribución 16 muestras: 6 -> Prod1, 6 -> Prod2, 4 -> Prod3 desde el Distribuidor RT-FM-13
        $mNombre = [];
        $mDesc = [];
        $mInfo = [];
        $mDetalle = [];
        $mEnsayo = [];
        for ($i = 1; $i <= 16; $i++) {
            $mNombre[] = sprintf('MS-%04d-26', 9000 + $i);
            $mDesc[] = 'Muestra #' . $i;
            $mInfo[] = 'Lote distribución 16';
            if ($i <= 6) {
                $mDetalle[] = (string)$this->idDetProd1;
                $mEnsayo[] = (string)$this->idProd1;
            } elseif ($i <= 12) {
                $mDetalle[] = (string)$this->idDetProd2;
                $mEnsayo[] = (string)$this->idProd2;
            } else {
                $mDetalle[] = (string)$this->idDetProd3;
                $mEnsayo[] = (string)$this->idProd3;
            }
        }

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'id_os' => $this->idOS,
            'id_hoja' => 0,
            'id_detalle_cotizacion' => '',
            'numero_registro' => '9916',
            'fecha_hora_llegada_laboratorio' => date('Y-m-d\TH:i'),
            'nombre_empresa_o_cliente' => 'Cliente Distribuidor 16 Muestras',
            'direccion_proyecto' => 'Proyecto 16 Muestras',
            'nombre_persona_entrega_muestra' => 'Ingeniero Obra',
            'procedencia_punto_muestreo' => 'Frente Norte',
            'nombre_persona_toma_muestra' => 'Brigada 1',
            'fecha_hora_toma_muestra' => date('Y-m-d H:i'),
            'nombre_recibe_cycsa' => 'Recepción CYCSA',
            'm_nombre' => $mNombre,
            'm_desc' => $mDesc,
            'm_info' => $mInfo,
            'm_detalle_cotizacion' => $mDetalle,
            'm_ensayo_id' => $mEnsayo,
        ];

        $resp = new RespuestaCapturaDistribuidor();
        $this->controlador->guardarHojaSolicitud(new Peticion(), $resp);
        $this->assertEmpty($_SESSION['error'] ?? null, 'Error guardando hoja con 16 muestras: ' . (string)($_SESSION['error'] ?? ''));

        $hojas = $this->opModelo->obtenerHojasSolicitudPorOS($this->idOS);
        $this->assertCount(1, $hojas);
        $idHoja = (int)$hojas[0]['id'];

        // 1. Verificar distribución exacta por producto en la capa compartida (Recepción / Técnico / Operaciones / Lab)
        $mP1 = obtenerMuestrasHojaParaDetalle($this->db, $this->idOS, $this->idDetProd1, $hojas[0]);
        $mP2 = obtenerMuestrasHojaParaDetalle($this->db, $this->idOS, $this->idDetProd2, $hojas[0]);
        $mP3 = obtenerMuestrasHojaParaDetalle($this->db, $this->idOS, $this->idDetProd3, $hojas[0]);

        $this->assertCount(6, $mP1, 'Producto 1 debe recibir exactamente 6 muestras');
        $this->assertCount(6, $mP2, 'Producto 2 debe recibir exactamente 6 muestras');
        $this->assertCount(4, $mP3, 'Producto 3 debe recibir exactamente 4 muestras');

        // 2. Verificar que se crearon automáticamente las 3 matrices aisladas (Hoja × Producto) en hojas_matrices_resultados
        $stmtMat = $this->db->prepare("SELECT id_detalle_cotizacion FROM hojas_matrices_resultados WHERE id_hoja = ? ORDER BY id_detalle_cotizacion ASC");
        $stmtMat->execute([$idHoja]);
        $matDets = array_map('intval', $stmtMat->fetchAll(PDO::FETCH_COLUMN));
        $this->assertCount(3, $matDets);
        $this->assertContains($this->idDetProd1, $matDets);
        $this->assertContains($this->idDetProd2, $matDets);
        $this->assertContains($this->idDetProd3, $matDets);

        // 3. Verificar que Datos de Recepción excluye la línea comercial mensual de productos_os
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = ['id_hoja' => $idHoja, 'id_os' => $this->idOS];
        $respRec = new RespuestaCapturaDistribuidor();
        $this->controlador->datosRecepcionAjax(new Peticion(), $respRec);
        $this->assertSame('success', $respRec->jsonRespuesta['status'] ?? null);
        $prodsRec = $respRec->jsonRespuesta['productos_os'] ?? [];
        $this->assertCount(3, $prodsRec);
        $this->assertNotContains($this->idDetComercial, array_map(static fn($p) => (int)($p['id_detalle_cotizacion'] ?? 0), $prodsRec));

        // 4. Verificar que OperacionModelo::obtenerItemsOS excluye la línea comercial mensual
        $itemsOp = $this->opModelo->obtenerItemsOS($this->idOS);
        $this->assertCount(3, $itemsOp);
        $this->assertNotContains($this->idDetComercial, array_map(static fn($i) => (int)($i['id'] ?? 0), $itemsOp));

        // 5. Verificar que la Hoja RT-FM-60 muestra los ensayos reales asignados por muestra y NUNCA el texto de servicio mensual
        $_SESSION['permisos']['laboratorio'] = ['ver' => 1, 'crear_editar' => 1];
        $_GET = ['id_hoja' => $idHoja];
        $labCtrl = new \Cycsa\Modulos\Operaciones\Controladores\LaboratorioControlador();
        ob_start();
        $labCtrl->imprimirHojaSolicitud(new Peticion(), new RespuestaCapturaDistribuidor());
        $htmlFm60 = (string)ob_get_clean();

        $this->assertStringNotContainsStringIgnoringCase('Servicio mensual de laboratorio', $htmlFm60, 'RT-FM-60 no debe mostrar la línea comercial de servicio mensual.');
        $this->assertStringContainsString('Producto Técnico A (Concreto)', $htmlFm60);
        $this->assertStringContainsString('Producto Técnico B (Compactación)', $htmlFm60);
        $this->assertStringContainsString('Producto Técnico C (Granulometría)', $htmlFm60);
        $muestrasGuardadasHoja = json_decode((string)($hojas[0]['muestras_json'] ?? '[]'), true) ?: [];
        $this->assertCount(16, $muestrasGuardadasHoja);
        $this->assertStringContainsString((string)$muestrasGuardadasHoja[0]['nombre_muestra'], $htmlFm60);
        $this->assertStringContainsString((string)$muestrasGuardadasHoja[15]['nombre_muestra'], $htmlFm60);
    }

    public function testReplicasDesdeRtfm13SeGuardanSinConsumirCorrelativoYSePropaganALabYFm60(): void {
        // Verificar que los controles de cantidad y toggle de réplicas (-CR) estén en el distribuidor y ambos modales RT-FM-13
        $partial = (string)file_get_contents(__DIR__ . '/../../app/Modulos/HojasServicio/Vistas/partials/distribuidor_muestras_productos_rtfm13.php');
        $vistaOS = (string)file_get_contents(__DIR__ . '/../../app/Modulos/OrdenesServicio/Vistas/index.php');
        $vistaHS = (string)file_get_contents(__DIR__ . '/../../app/Modulos/HojasServicio/Vistas/index.php');
        $this->assertStringContainsString('dist_total_replicas_input', $partial);
        $this->assertStringContainsString('aplicarCantidadReplicasRTFM13', $partial);
        $this->assertStringContainsString('toggleReplicaFilaRTFM13', $vistaOS);
        $this->assertStringContainsString('toggleReplicaFilaRTFM13', $vistaHS);

        // Enviar 4 muestras normales + 2 réplicas (-CR) definidas desde el RT-FM-13
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'id_os' => $this->idOS,
            'id_hoja' => 0,
            'id_detalle_cotizacion' => '',
            'numero_registro' => '9917',
            'fecha_hora_llegada_laboratorio' => date('Y-m-d\TH:i'),
            'nombre_empresa_o_cliente' => 'Cliente Distribuidor 16 Muestras',
            'direccion_proyecto' => 'Proyecto Réplicas RT-FM-13',
            'nombre_persona_entrega_muestra' => 'Ingeniero Obra',
            'procedencia_punto_muestreo' => 'Frente Sur',
            'nombre_persona_toma_muestra' => 'Brigada 2',
            'fecha_hora_toma_muestra' => date('Y-m-d H:i'),
            'nombre_recibe_cycsa' => 'Recepción CYCSA',
            'm_nombre' => ['MS-8101-26', 'MS-8101-26-CR', 'MS-8102-26', 'MS-8103-26', 'MS-8103-26-CR', 'MS-8104-26'],
            'm_es_replica' => ['0', '1', '0', '0', '1', '0'],
            'm_muestra_origen' => ['', 'MS-8101-26', '', '', 'MS-8103-26', ''],
            'm_desc' => ['Columna 1', 'Columna 1', 'Columna 2', 'Viga 1', 'Viga 1', 'Viga 2'],
            'm_info' => ['7 días', '7 días', '7 días', '14 días', '14 días', '14 días'],
            'm_detalle_cotizacion' => [
                (string)$this->idDetProd1, (string)$this->idDetProd1,
                (string)$this->idDetProd1, (string)$this->idDetProd3,
                (string)$this->idDetProd3, (string)$this->idDetProd3,
            ],
            'm_ensayo_id' => [
                (string)$this->idProd1, (string)$this->idProd1,
                (string)$this->idProd1, (string)$this->idProd3,
                (string)$this->idProd3, (string)$this->idProd3,
            ],
        ];

        $resp = new RespuestaCapturaDistribuidor();
        $this->controlador->guardarHojaSolicitud(new Peticion(), $resp);
        $this->assertEmpty($_SESSION['error'] ?? null, 'Error guardando hoja con réplicas: ' . (string)($_SESSION['error'] ?? ''));

        $hojas = $this->opModelo->obtenerHojasSolicitudPorOS($this->idOS);
        $this->assertCount(1, $hojas);
        $hoja = $hojas[0];
        $idHoja = (int)$hoja['id'];

        $muestrasJson = json_decode((string)($hoja['muestras_json'] ?? '[]'), true) ?: [];
        $this->assertCount(6, $muestrasJson, 'Deben persistirse las 4 muestras normales y las 2 réplicas (-CR).');

        $normales = array_values(array_filter($muestrasJson, static fn($m) => empty($m['es_replica'])));
        $replicas = array_values(array_filter($muestrasJson, static fn($m) => !empty($m['es_replica'])));
        $this->assertCount(4, $normales);
        $this->assertCount(2, $replicas);
        $this->assertSame($normales[0]['nombre_muestra'] . '-CR', $replicas[0]['nombre_muestra']);
        $this->assertSame($normales[2]['nombre_muestra'] . '-CR', $replicas[1]['nombre_muestra']);

        // Verificar que hojas_solicitud_detalles guardó las 6 filas incluyendo las 2 -CR con su producto real
        $stmtHsd = $this->db->prepare("SELECT codigo_muestra, id_detalle_cotizacion FROM hojas_solicitud_detalles WHERE id_hoja_solicitud = ? ORDER BY orden ASC, id ASC");
        $stmtHsd->execute([$idHoja]);
        $hsdRows = $stmtHsd->fetchAll(PDO::FETCH_ASSOC);
        $this->assertCount(6, $hsdRows);
        $this->assertSame($replicas[0]['nombre_muestra'], $hsdRows[1]['codigo_muestra']);
        $this->assertSame($this->idDetProd1, (int)$hsdRows[1]['id_detalle_cotizacion']);
        $this->assertSame($replicas[1]['nombre_muestra'], $hsdRows[4]['codigo_muestra']);
        $this->assertSame($this->idDetProd3, (int)$hsdRows[4]['id_detalle_cotizacion']);

        // Verificar Hoja RT-FM-60 incluye las réplicas -CR con su ensayo real
        $_SESSION['permisos']['laboratorio'] = ['ver' => 1, 'crear_editar' => 1];
        $_GET = ['id_hoja' => $idHoja];
        $labCtrl = new \Cycsa\Modulos\Operaciones\Controladores\LaboratorioControlador();
        ob_start();
        $labCtrl->imprimirHojaSolicitud(new Peticion(), new RespuestaCapturaDistribuidor());
        $htmlFm60 = (string)ob_get_clean();
        $this->assertStringContainsString((string)$replicas[0]['nombre_muestra'], $htmlFm60);
        $this->assertStringContainsString((string)$replicas[1]['nombre_muestra'], $htmlFm60);
        $this->assertStringNotContainsStringIgnoringCase('Servicio mensual de laboratorio', $htmlFm60);

        // Verificar ingreso a Laboratorio crea filas con is_qa_qc = 1 y replica_codigo = '-CR'
        $resIng = $this->opModelo->ingresarMuestrasHojaALaboratorio($this->idOS, $idHoja, 1, false);
        $this->assertTrue((bool)($resIng['ok'] ?? false), 'Ingreso a laboratorio con réplicas debe completarse.');
        $stmtRm = $this->db->prepare("SELECT codigo_muestra, is_qa_qc, replica_codigo FROM recepcion_muestras WHERE id_hoja = ? ORDER BY id ASC");
        $stmtRm->execute([$idHoja]);
        $rmRows = $stmtRm->fetchAll(PDO::FETCH_ASSOC);
        $rmReplicas = array_values(array_filter($rmRows, static fn($r) => (int)($r['is_qa_qc'] ?? 0) === 1 && ($r['replica_codigo'] ?? '') === '-CR'));
        $this->assertCount(2, $rmReplicas, 'Laboratorio debe recibir exactamente 2 réplicas marcadas como is_qa_qc=1 y replica_codigo=-CR.');
    }
}
