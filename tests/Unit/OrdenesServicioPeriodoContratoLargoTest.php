<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Cycsa\Nucleo\Conexion;
use Cycsa\Nucleo\Peticion;
use Cycsa\Nucleo\Respuesta;
use Cycsa\Modulos\OrdenesServicio\Controladores\OrdenesServicioControlador;
use Cycsa\Modulos\OrdenesServicio\Modelos\OrdenServicioModelo;
use Cycsa\Modulos\Reportes\Modelos\ReporteModelo;
use PDO;

class OrdenesServicioPeriodoContratoLargoTest extends TestCase {

    private PDO $db;
    private OrdenServicioModelo $osModelo;
    private int $idOSPrueba = 0;
    private string $codigoOSPrueba = '';
    private int $idCotizacionPrueba = 0;
    private int $idClientePrueba = 0;

    protected function setUp(): void {
        parent::setUp();
        $this->db = Conexion::obtenerInstancia();
        $this->osModelo = new OrdenServicioModelo();

        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        $_SESSION['usuario_id'] = 1;
        $_SESSION['usuario_nombre'] = 'Test Runner';
        $_SESSION['usuario_rol'] = 1;
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        $idCli = (int)$this->db->query("SELECT id FROM clientes LIMIT 1")->fetchColumn();
        if ($idCli <= 0) {
            $this->db->exec("INSERT INTO clientes (nombre_razon_social, numero_ruc, email, telefono) VALUES ('Cliente Test Contrato Largo', 'J0310000008888', 'contrato@test.com', '22228888')");
            $idCli = (int)$this->db->lastInsertId();
        }
        $this->idClientePrueba = $idCli;

        $idUser = (int)$this->db->query("SELECT id FROM usuarios LIMIT 1")->fetchColumn();
        if ($idUser <= 0) {
            $this->db->exec("INSERT INTO usuarios (nombre, email, password, rol_id, activo) VALUES ('Tester', 'tester_contrato@test.com', '123456', 1, 1)");
            $idUser = (int)$this->db->lastInsertId();
        }

        $cotCode = 'COT-PC-' . uniqid();
        $stmtCot = $this->db->prepare("INSERT INTO cotizaciones (codigo, id_cliente, id_usuario_creador, atencion_a, nombre_proyecto, condicion_pago, estado, subtotal, total) VALUES (:code, :cli, :usr, 'Ing. Supervisor', 'Proyecto Contrato Largo Mensual', 'Crédito 30 días', 'Aprobada por Cliente', 5000.00, 5750.00)");
        $stmtCot->execute(['code' => $cotCode, 'cli' => $this->idClientePrueba, 'usr' => $idUser]);
        $this->idCotizacionPrueba = (int)$this->db->lastInsertId();

        $this->codigoOSPrueba = 'OS-PC-' . uniqid();
        $this->idOSPrueba = $this->osModelo->crear([
            'codigo_os' => $this->codigoOSPrueba,
            'id_cotizacion' => $this->idCotizacionPrueba,
            'id_cliente' => $this->idClientePrueba,
            'atencion_a' => 'Ing. Supervisor',
            'nombre_proyecto' => 'Proyecto Contrato Largo Mensual',
            'forma_pago' => 'Crédito 30 días',
            'tipo_contrato' => 'Puntual',
            'es_multimes' => 0,
            'estado' => 'Aprobada',
        ]);
    }

    protected function tearDown(): void {
        $_GET = [];
        $_POST = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';

        if ($this->idOSPrueba > 0) {
            try {
                $this->db->prepare("DELETE FROM ordenes_servicio_ampliaciones WHERE id_os = ?")->execute([$this->idOSPrueba]);
                $this->db->prepare("DELETE FROM orden_servicio_ensayos_permitidos WHERE id_os = ?")->execute([$this->idOSPrueba]);
                $this->db->prepare("DELETE FROM ordenes_servicio WHERE id = ?")->execute([$this->idOSPrueba]);
            } catch (\Throwable $e) {
            }
        }
        if ($this->idCotizacionPrueba > 0) {
            try {
                $this->db->prepare("DELETE FROM cotizacion_detalles WHERE id_cotizacion = ?")->execute([$this->idCotizacionPrueba]);
                $this->db->prepare("DELETE FROM cotizaciones WHERE id = ?")->execute([$this->idCotizacionPrueba]);
            } catch (\Throwable $e) {
            }
        }
        parent::tearDown();
    }

    public function testHelpersVigenciaContratoYFechaFinPorMeses(): void {
        $fin6 = calcularFechaFinPorMesesOS('2026-11-16', 6);
        $this->assertSame('2027-05-16', $fin6);

        $vigVigente = calcularVigenciaContratoOS([
            'tipo_contrato' => 'Marco',
            'es_multimes' => 1,
            'duracion_meses' => 6,
            'fecha_inicio' => '2026-11-16',
            'fecha_fin' => '2027-05-16',
            'periodicidad' => 'Mensual',
        ], '2026-11-16');

        $this->assertTrue($vigVigente['es_contrato_largo']);
        $this->assertSame(6, $vigVigente['duracion_meses']);
        $this->assertSame('vigente', $vigVigente['estado_vigencia']);
        $this->assertSame(181, $vigVigente['dias_restantes']);
        $this->assertStringContainsString('6 meses', $vigVigente['etiqueta_corta']);

        $vigPorVencer = calcularVigenciaContratoOS([
            'es_multimes' => 1,
            'fecha_inicio' => '2026-10-01',
            'fecha_fin' => '2026-11-26',
        ], '2026-11-16');
        $this->assertSame('por_vencer', $vigPorVencer['estado_vigencia']);
        $this->assertSame(10, $vigPorVencer['dias_restantes']);

        $vigVencida = calcularVigenciaContratoOS([
            'es_multimes' => 1,
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => '2026-11-01',
        ], '2026-11-16');
        $this->assertSame('vencido', $vigVencida['estado_vigencia']);
        $this->assertLessThan(0, $vigVencida['dias_restantes']);
    }

    public function testConfigurarPeriodoMensualEnOSAceptadaConservaEstadoSinReaprobacion(): void {
        $ctrl = new OrdenesServicioControlador();

        foreach (['Aprobada', 'En Proceso', 'Estado 4: Ingreso Laboratorio'] as $estadoAceptado) {
            $this->db->prepare("UPDATE ordenes_servicio SET estado = ? WHERE id = ?")->execute([$estadoAceptado, $this->idOSPrueba]);

            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_POST = [
                'csrf_token' => $_SESSION['csrf_token'],
                'id_os' => $this->idOSPrueba,
                'es_multimes' => '1',
                'duracion_meses' => '6',
                'fecha_inicio' => '2026-11-16',
                'fecha_fin' => '',
                'periodicidad' => 'Mensual',
            ];

            ob_start();
            $ctrl->guardarPeriodoContratoAjax(new Peticion(), new Respuesta());
            $res = json_decode(ob_get_clean(), true);

            $this->assertSame('success', $res['status'] ?? null);
            $this->assertSame($estadoAceptado, $res['estado_conservado'] ?? null, "La O/S en estado '{$estadoAceptado}' NO debe perder su aprobación ni volver a Revisión.");

            $osActual = $this->osModelo->obtenerPorId($this->idOSPrueba);
            $this->assertSame($estadoAceptado, $osActual['estado']);
            $this->assertSame('Marco', $osActual['tipo_contrato']);
            $this->assertSame(1, (int)$osActual['es_multimes']);
            $this->assertSame(6, (int)$osActual['duracion_meses']);
            $this->assertSame('2027-05-16', $osActual['fecha_fin']);
        }

        // Consultar periodo-contrato-datos via GET AJAX
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = ['id_os' => $this->idOSPrueba];
        ob_start();
        $ctrl->periodoContratoDatosAjax(new Peticion(), new Respuesta());
        $resGet = json_decode(ob_get_clean(), true);
        $this->assertSame('success', $resGet['status'] ?? null);
        $this->assertTrue((bool)($resGet['os']['es_aprobada'] ?? false));
        $this->assertSame(6, (int)($resGet['os']['duracion_meses'] ?? 0));
        $this->assertSame('2027-05-16', $resGet['os']['fecha_fin'] ?? null);

        // Validar rechazo si fecha_fin < fecha_inicio
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'id_os' => $this->idOSPrueba,
            'es_multimes' => '1',
            'duracion_meses' => '6',
            'fecha_inicio' => '2026-11-16',
            'fecha_fin' => '2026-10-01',
            'periodicidad' => 'Mensual',
        ];
        ob_start();
        $ctrl->guardarPeriodoContratoAjax(new Peticion(), new Respuesta());
        $resErr = json_decode(ob_get_clean(), true);
        $this->assertSame('error', $resErr['status'] ?? null);

        // Verificar que ReporteModelo reporteOrdenesServicio muestra el período configurado
        $rep = (new ReporteModelo())->generarReporteModulo('ordenes_servicio', ['q' => $this->codigoOSPrueba]);
        $this->assertCount(1, $rep['rows']);
        $this->assertStringContainsString('Contrato Largo', $rep['rows'][0]['vigencia']);
        $this->assertStringContainsString('6 meses', $rep['rows'][0]['vigencia']);

        // Verificar que editar vía OrdenesServicioControlador::actualizar cambiando solo duración NO retrocede a Estado 2: Revision
        $this->db->prepare("UPDATE ordenes_servicio SET estado = 'Aprobada' WHERE id = ?")->execute([$this->idOSPrueba]);
        $osSnap = $this->osModelo->obtenerPorId($this->idOSPrueba);
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'id_os' => $this->idOSPrueba,
            'atencion_a' => $osSnap['atencion_a'],
            'nombre_proyecto' => $osSnap['nombre_proyecto'],
            'forma_pago' => $osSnap['forma_pago'],
            'condicion_comercial' => $osSnap['condicion_comercial'],
            'id_cliente_factura' => $osSnap['id_cliente_factura'],
            'id_cliente_informe' => $osSnap['id_cliente_informe'],
            'notas_condiciones' => $osSnap['notas_condiciones'] ?? '',
            'tipo_contrato' => 'Marco',
            'es_multimes' => '1',
            'duracion_meses' => '12',
            'fecha_inicio' => '2026-11-16',
            'fecha_fin' => '2027-11-16',
            'periodicidad' => 'Mensual',
        ];
        ob_start();
        $ctrl->actualizar(new Peticion(), new Respuesta());
        ob_end_clean();

        $osTrasEditarSoloPeriodo = $this->osModelo->obtenerPorId($this->idOSPrueba);
        $this->assertSame('Aprobada', $osTrasEditarSoloPeriodo['estado']);
        $this->assertSame(12, (int)$osTrasEditarSoloPeriodo['duracion_meses']);
        $this->assertSame('2027-11-16', $osTrasEditarSoloPeriodo['fecha_fin']);
    }

    public function testBloqueaCambiosEnOrdenFinalizada(): void {
        $this->db->prepare("UPDATE ordenes_servicio SET estado = 'Finalizado' WHERE id = ?")->execute([$this->idOSPrueba]);

        $ctrl = new OrdenesServicioControlador();
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'id_os' => $this->idOSPrueba,
            'es_multimes' => '1',
            'duracion_meses' => '6',
            'fecha_inicio' => '2026-11-16',
            'periodicidad' => 'Mensual',
        ];
        ob_start();
        $ctrl->guardarPeriodoContratoAjax(new Peticion(), new Respuesta());
        $res = json_decode(ob_get_clean(), true);

        $this->assertSame('error', $res['status'] ?? null);
    }

    public function testVistaOrdenesServicioIncluyeCsrfValidoEnModalPeriodoMensualYHeaderFallback(): void {
        $_SESSION['csrf_token'] = 'token_prueba_mensual_xyz_999';
        $ordenes = [];
        $tecnicos = [];
        $vehiculos = [];
        $busqueda = '';
        $tabActiva = 'activas';
        $conteosTabs = ['activas' => 0, 'muestreo' => 0, 'historico' => 0, 'todas' => 0];
        $filtros = ['estado' => '', 'desde' => '', 'hasta' => ''];
        $id_os_auto = 0;

        ob_start();
        include dirname(__DIR__, 2) . '/app/Modulos/OrdenesServicio/Vistas/index.php';
        $html = (string)ob_get_clean();

        $this->assertMatchesRegularExpression(
            '/id="formPeriodoContratoModal"[\s\S]{0,250}name="csrf_token"\s+value="token_prueba_mensual_xyz_999"/',
            $html,
            'El formulario modal de Período Mensual debe incluir el token CSRF real de sesión (no vacío).'
        );
        $this->assertMatchesRegularExpression(
            '/id="formFm40BModal"[\s\S]{0,250}name="csrf_token"\s+value="token_prueba_mensual_xyz_999"/',
            $html,
            'El formulario modal de FM-40 B debe incluir el token CSRF real de sesión (no vacío).'
        );

        // También aceptar header X-CSRF-TOKEN si el body no trae csrf_token
        $ctrl = new OrdenesServicioControlador();
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['HTTP_X_CSRF_TOKEN'] = 'token_prueba_mensual_xyz_999';
        $_POST = [
            'id_os' => $this->idOSPrueba,
            'es_multimes' => '1',
            'duracion_meses' => '6',
            'fecha_inicio' => '2026-11-16',
            'periodicidad' => 'Mensual',
        ];
        ob_start();
        $ctrl->guardarPeriodoContratoAjax(new Peticion(), new Respuesta());
        $res = json_decode(ob_get_clean(), true);
        unset($_SERVER['HTTP_X_CSRF_TOKEN']);

        $this->assertSame('success', $res['status'] ?? null);
    }

    public function testAgregarModificarYQuitarProductosAlConfigurarPeriodoDesdeOSFluyeARtFm13(): void {
        $prods = $this->db->query("SELECT id, nombre_comercial, precio FROM productos WHERE activo = 1 ORDER BY id ASC LIMIT 3")->fetchAll(PDO::FETCH_ASSOC);
        $this->assertCount(3, $prods, 'Se requieren al menos 3 productos activos en cycsa_test.');

        // Insertar 2 productos iniciales en la cotización y habilitarlos en whitelist de la O/S
        $stmtIns = $this->db->prepare("INSERT INTO cotizacion_detalles (id_cotizacion, id_producto, descripcion_ensayo, cantidad, precio_unitario, subtotal) VALUES (?, ?, ?, ?, ?, ?)");
        $stmtIns->execute([$this->idCotizacionPrueba, (int)$prods[0]['id'], 'Ensayo Inicial A', 2, 100.00, 200.00]);
        $idDetA = (int)$this->db->lastInsertId();
        $stmtIns->execute([$this->idCotizacionPrueba, (int)$prods[1]['id'], 'Ensayo Inicial B (a quitar)', 1, 150.00, 150.00]);
        $idDetB = (int)$this->db->lastInsertId();

        $this->osModelo->guardarEnsayosPermitidos($this->idOSPrueba, [$idDetA, $idDetB], 1);

        // 1. Verificar que periodo-contrato-datos expone detalles_os y catalogo_productos
        $ctrl = new OrdenesServicioControlador();
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = ['id_os' => $this->idOSPrueba];
        ob_start();
        $ctrl->periodoContratoDatosAjax(new Peticion(), new Respuesta());
        $resGet = json_decode(ob_get_clean(), true);
        $this->assertSame('success', $resGet['status'] ?? null);
        $this->assertCount(2, $resGet['detalles_os'] ?? []);
        $this->assertNotEmpty($resGet['catalogo_productos'] ?? []);

        // 2. Cambiar período a 6 meses + modificar A (cant 5) + quitar B + agregar producto C desde el catálogo
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'id_os' => $this->idOSPrueba,
            'es_multimes' => '1',
            'duracion_meses' => '6',
            'fecha_inicio' => '2026-11-16',
            'fecha_fin' => '',
            'periodicidad' => 'Mensual',
            'productos_modificar' => json_encode([
                ['id_detalle' => $idDetA, 'descripcion_ensayo' => 'Ensayo Inicial A Ampliado', 'cantidad' => 5, 'precio_unitario' => 100.00],
            ]),
            'productos_quitar' => json_encode([$idDetB]),
            'productos_agregar' => json_encode([
                ['id_producto' => (int)$prods[2]['id'], 'descripcion_ensayo' => 'Ensayo Nuevo C', 'cantidad' => 3, 'precio_unitario' => 200.00],
            ]),
        ];
        ob_start();
        $ctrl->guardarPeriodoContratoAjax(new Peticion(), new Respuesta());
        $resSave = json_decode(ob_get_clean(), true);

        $this->assertSame('success', $resSave['status'] ?? null, 'Error al guardar período y productos: ' . (string)($resSave['message'] ?? ''));
        $this->assertSame('Aprobada', $resSave['estado_conservado'] ?? null);
        $this->assertCount(1, $resSave['resumen_cambios']['modificados'] ?? []);
        $this->assertCount(1, $resSave['resumen_cambios']['agregados'] ?? []);
        $this->assertCount(1, $resSave['resumen_cambios']['quitados'] ?? []);
        $idDetC = (int)($resSave['resumen_cambios']['agregados'][0]['id_detalle'] ?? 0);
        $this->assertGreaterThan(0, $idDetC);

        // 3. Verificar que los nuevos productos fluyen inmediatamente a RT-FM-13 (hojaSolicitudDatosAjax) y el quitado desaparece
        $_SESSION['permisos'] = ['recepcion' => ['ver' => 1, 'crear_editar' => 1], 'ordenes_servicio' => ['ver' => 1, 'crear_editar' => 1]];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = ['id_os' => $this->idOSPrueba, 'nueva' => '1'];
        $hsCtrl = new \Cycsa\Modulos\HojasServicio\Controladores\HojasServicioControlador();
        ob_start();
        $hsCtrl->hojaSolicitudDatosAjax(new Peticion(), new Respuesta());
        $resHs = json_decode(ob_get_clean(), true);
        $this->assertSame('success', $resHs['status'] ?? null);
        $detIdsRtfm13 = array_map(static fn($p) => (int)($p['id_detalle_cotizacion'] ?? 0), $resHs['productos_permitidos_os'] ?? []);
        $this->assertContains($idDetA, $detIdsRtfm13);
        $this->assertContains($idDetC, $detIdsRtfm13, 'El producto agregado al cambiar período debe quedar habilitado en RT-FM-13.');
        $this->assertNotContains($idDetB, $detIdsRtfm13, 'El producto quitado no debe aparecer en RT-FM-13.');

        // 4. Verificar que totales de la cotización se recalcularon (5*100 + 3*200 = 1100 subtotal)
        $subCot = (float)$this->db->query("SELECT subtotal FROM cotizaciones WHERE id = {$this->idCotizacionPrueba}")->fetchColumn();
        $this->assertEqualsWithDelta(1100.0, $subCot, 0.01);

        // 5. Rechazar intento de quitar TODOS los productos sin dejar ninguno
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'id_os' => $this->idOSPrueba,
            'es_multimes' => '1',
            'duracion_meses' => '6',
            'fecha_inicio' => '2026-11-16',
            'periodicidad' => 'Mensual',
            'productos_quitar' => json_encode([$idDetA, $idDetC]),
        ];
        ob_start();
        $ctrl->guardarPeriodoContratoAjax(new Peticion(), new Respuesta());
        $resVacio = json_decode(ob_get_clean(), true);
        $this->assertSame('error', $resVacio['status'] ?? null);
        $this->assertStringContainsString('al menos un producto', (string)($resVacio['message'] ?? ''));
    }

    public function testDesactivarReactivarYAgregarProductosEnOSConOSinCambioDePeriodo(): void {
        $prods = $this->db->query("SELECT id, nombre_comercial, precio FROM productos WHERE activo = 1 ORDER BY id ASC LIMIT 3")->fetchAll(PDO::FETCH_ASSOC);
        $this->assertCount(3, $prods, 'Se requieren al menos 3 productos activos en cycsa_test.');

        $stmtIns = $this->db->prepare("INSERT INTO cotizacion_detalles (id_cotizacion, id_producto, descripcion_ensayo, cantidad, precio_unitario, subtotal) VALUES (?, ?, ?, ?, ?, ?)");
        $stmtIns->execute([$this->idCotizacionPrueba, (int)$prods[0]['id'], 'Ensayo Puntual 1', 1, 100.00, 100.00]);
        $idDet1 = (int)$this->db->lastInsertId();
        $stmtIns->execute([$this->idCotizacionPrueba, (int)$prods[1]['id'], 'Ensayo Puntual 2', 1, 150.00, 150.00]);
        $idDet2 = (int)$this->db->lastInsertId();

        $ctrl = new OrdenesServicioControlador();

        // 1. Sin activar período mensual (modalidad Puntual): desactivar Ensayo 2 y agregar Ensayo 3
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'id_os' => $this->idOSPrueba,
            'es_multimes' => '0',
            'productos_desactivar' => json_encode([$idDet2]),
            'productos_agregar' => json_encode([
                ['id_producto' => (int)$prods[2]['id'], 'descripcion_ensayo' => 'Ensayo Adicional 3', 'cantidad' => 2, 'precio_unitario' => 200.00],
            ]),
        ];
        ob_start();
        $ctrl->guardarPeriodoContratoAjax(new Peticion(), new Respuesta());
        $res1 = json_decode(ob_get_clean(), true);

        $this->assertSame('success', $res1['status'] ?? null, 'Error al desactivar y agregar productos en O/S: ' . (string)($res1['message'] ?? ''));
        $this->assertSame('Aprobada', $res1['estado_conservado'] ?? null);
        $this->assertCount(1, $res1['resumen_cambios']['desactivados'] ?? []);
        $this->assertCount(1, $res1['resumen_cambios']['agregados'] ?? []);
        $idDet3 = (int)($res1['resumen_cambios']['agregados'][0]['id_detalle'] ?? 0);
        $this->assertGreaterThan(0, $idDet3);

        // Verificar que Ensayo 2 NO se borró de cotizacion_detalles, desaparece de ensayos activos, pero sigue visible como desactivado en periodo-contrato-datos
        $existeEnBd = (int)$this->db->query("SELECT COUNT(*) FROM cotizacion_detalles WHERE id = {$idDet2}")->fetchColumn();
        $this->assertSame(1, $existeEnBd, 'Desactivar un producto no debe eliminarlo de cotizacion_detalles.');

        $osDespues = $this->osModelo->obtenerPorId($this->idOSPrueba);
        $idsActivos = array_map(static fn($e) => (int)$e['id'], $osDespues['ensayos'] ?? []);
        $this->assertContains($idDet1, $idsActivos);
        $this->assertContains($idDet3, $idsActivos);
        $this->assertNotContains($idDet2, $idsActivos, 'El producto desactivado no debe aparecer en ensayos activos.');

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = ['id_os' => $this->idOSPrueba];
        ob_start();
        $ctrl->periodoContratoDatosAjax(new Peticion(), new Respuesta());
        $resDatos = json_decode(ob_get_clean(), true);
        $this->assertSame('success', $resDatos['status'] ?? null);
        $mapaPorId = [];
        foreach ($resDatos['detalles_os'] ?? [] as $dRow) {
            $mapaPorId[(int)$dRow['id']] = $dRow;
        }
        $this->assertArrayHasKey($idDet2, $mapaPorId, 'El producto desactivado debe seguir listado en el modal para poder reactivarlo.');
        $this->assertFalse((bool)$mapaPorId[$idDet2]['activo']);
        $this->assertTrue((bool)$mapaPorId[$idDet1]['activo']);
        $this->assertTrue((bool)$mapaPorId[$idDet3]['activo']);

        // 2. Reactivar Ensayo 2 mientras se cambia el período a 3 meses
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'id_os' => $this->idOSPrueba,
            'es_multimes' => '1',
            'duracion_meses' => '3',
            'fecha_inicio' => '2026-12-01',
            'periodicidad' => 'Mensual',
            'productos_activar' => json_encode([$idDet2]),
        ];
        ob_start();
        $ctrl->guardarPeriodoContratoAjax(new Peticion(), new Respuesta());
        $res2 = json_decode(ob_get_clean(), true);
        $this->assertSame('success', $res2['status'] ?? null);
        $this->assertCount(1, $res2['resumen_cambios']['reactivados'] ?? []);

        $osReactivada = $this->osModelo->obtenerPorId($this->idOSPrueba);
        $idsActivosTrasReactivar = array_map(static fn($e) => (int)$e['id'], $osReactivada['ensayos'] ?? []);
        $this->assertContains($idDet2, $idsActivosTrasReactivar, 'El producto reactivado debe volver a aparecer en ensayos activos.');

        // 3. No permitir desactivar TODOS los productos sin dejar al menos uno activo
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'id_os' => $this->idOSPrueba,
            'es_multimes' => '1',
            'duracion_meses' => '3',
            'fecha_inicio' => '2026-12-01',
            'periodicidad' => 'Mensual',
            'productos_desactivar' => json_encode([$idDet1, $idDet2, $idDet3]),
        ];
        ob_start();
        $ctrl->guardarPeriodoContratoAjax(new Peticion(), new Respuesta());
        $resBloq = json_decode(ob_get_clean(), true);
        $this->assertSame('error', $resBloq['status'] ?? null);
        $this->assertStringContainsString('al menos un producto', (string)($resBloq['message'] ?? ''));
    }

    public function testEditarYAprobarOSPermiteDesactivarYAgregarProductosDelCatalogo(): void {
        $prods = $this->db->query("SELECT id, nombre_comercial, precio FROM productos WHERE activo = 1 ORDER BY id ASC LIMIT 3")->fetchAll(PDO::FETCH_ASSOC);
        $this->assertCount(3, $prods, 'Se requieren al menos 3 productos activos en cycsa_test.');

        // Poner O/S en Revisión para probar flujo completo de "Editar y Aprobar"
        $this->db->prepare("UPDATE ordenes_servicio SET estado = 'Estado 2: Revision' WHERE id = ?")->execute([$this->idOSPrueba]);

        $stmtIns = $this->db->prepare("INSERT INTO cotizacion_detalles (id_cotizacion, id_producto, descripcion_ensayo, cantidad, precio_unitario, subtotal) VALUES (?, ?, ?, ?, ?, ?)");
        $stmtIns->execute([$this->idCotizacionPrueba, (int)$prods[0]['id'], 'Ensayo Base A', 1, 100.00, 100.00]);
        $idDetA = (int)$this->db->lastInsertId();
        $stmtIns->execute([$this->idCotizacionPrueba, (int)$prods[1]['id'], 'Ensayo Base B (desactivar al aprobar)', 1, 150.00, 150.00]);
        $idDetB = (int)$this->db->lastInsertId();

        $osSnap = $this->osModelo->obtenerPorId($this->idOSPrueba);
        $ctrl = new OrdenesServicioControlador();

        // 1. Guardar y Aprobar desactivando B y agregando producto nuevo C del catálogo
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'id_os' => $this->idOSPrueba,
            'atencion_a' => $osSnap['atencion_a'],
            'nombre_proyecto' => $osSnap['nombre_proyecto'],
            'forma_pago' => $osSnap['forma_pago'],
            'condicion_comercial' => $osSnap['condicion_comercial'],
            'id_cliente_factura' => $osSnap['id_cliente_factura'],
            'id_cliente_informe' => $osSnap['id_cliente_informe'],
            'notas_condiciones' => $osSnap['notas_condiciones'] ?? '',
            'tipo_contrato' => 'Marco',
            'es_multimes' => '1',
            'duracion_meses' => '6',
            'fecha_inicio' => '2026-12-01',
            'fecha_fin' => '2027-06-01',
            'periodicidad' => 'Mensual',
            'ensayos_edit_presente' => '1',
            'ensayos_permitidos' => [$idDetA], // B desmarcado explícitamente
            'productos_agregar_json' => json_encode([
                ['id_producto' => (int)$prods[2]['id'], 'descripcion_ensayo' => 'Ensayo Nuevo Al Aprobar C', 'cantidad' => 2, 'precio_unitario' => 250.00],
            ]),
            'aprobar_al_guardar' => '1',
        ];
        ob_start();
        $ctrl->actualizar(new Peticion(), new Respuesta());
        ob_end_clean();

        $osAprobada = $this->osModelo->obtenerPorId($this->idOSPrueba);
        $this->assertSame('Aprobada', $osAprobada['estado']);
        $idsActivos = array_map(static fn($e) => (int)$e['id'], $osAprobada['ensayos'] ?? []);
        $this->assertContains($idDetA, $idsActivos);
        $this->assertNotContains($idDetB, $idsActivos, 'El producto B desmarcado en Editar y Aprobar debe quedar desactivado.');
        $this->assertCount(1, $idsActivos, 'No debe agregar productos nuevos desde Editar/Aprobar O/S; solo debe quedar activo A.');

        // Verificar que B sigue en ensayos_todos con permitido = 0 (no borrado)
        $encontradoB = null;
        foreach (($osAprobada['ensayos_todos'] ?? []) as $et) {
            if ((int)$et['id'] === $idDetB) {
                $encontradoB = $et;
                break;
            }
        }
        $this->assertIsArray($encontradoB, 'El producto desactivado debe conservarse en ensayos_todos.');
        $this->assertSame(0, (int)$encontradoB['permitido']);

        // 2. Desde "Guardar Cambios" (sin re-aprobar) en O/S ya aprobada: reactivar B conservando estado Aprobada
        $_POST['ensayos_permitidos'] = [$idDetA, $idDetB];
        unset($_POST['productos_agregar_json'], $_POST['aprobar_al_guardar']);

        ob_start();
        $ctrl->actualizar(new Peticion(), new Respuesta());
        ob_end_clean();

        $osReactivada = $this->osModelo->obtenerPorId($this->idOSPrueba);
        $this->assertSame('Aprobada', $osReactivada['estado'], 'Reactivar productos sin cambios comerciales debe conservar estado Aprobada.');
        $idsTrasReactivar = array_map(static fn($e) => (int)$e['id'], $osReactivada['ensayos'] ?? []);
        $this->assertContains($idDetB, $idsTrasReactivar, 'El producto B reactivado desde Editar O/S debe quedar activo.');
    }

    public function testSimboloInfinitoEnCantidadesMensualesYAnexoCotizacionEnRtFm13(): void {
        // Configurar cotización vinculada como mensual con anexo técnico incluido
        $anexo = \Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::plantillaPorDefecto();
        $anexoJson = \Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::codificar($anexo);
        $this->db->prepare("UPDATE cotizaciones SET es_mensual = 1, incluir_anexo_tecnico = 1, anexo_tecnico = ? WHERE id = ?")
            ->execute([$anexoJson, $this->idCotizacionPrueba]);
        $this->db->prepare("UPDATE ordenes_servicio SET es_multimes = 1, tipo_contrato = 'Marco', duracion_meses = 3 WHERE id = ?")
            ->execute([$this->idOSPrueba]);

        $prod = $this->db->query("SELECT id, nombre_comercial FROM productos WHERE activo = 1 ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        $this->db->prepare("INSERT INTO cotizacion_detalles (id_cotizacion, id_producto, descripcion_ensayo, cantidad, precio_unitario, subtotal) VALUES (?, ?, ?, 1, 0, 0)")
            ->execute([$this->idCotizacionPrueba, (int)$prod['id'], (string)$prod['nombre_comercial']]);

        // 1. Verificar símbolo ∞ en FM-39 (detalle.php) cuando es mensual
        $os = $this->osModelo->obtenerPorId($this->idOSPrueba);
        $this->assertSame(1, (int)($os['cotizacion_es_mensual'] ?? 0));
        $esModoPdfRgFm39 = false;
        $hojasServicioOs = [];
        $mostrar_bitacora = false;
        ob_start();
        include dirname(__DIR__, 2) . '/app/Modulos/OrdenesServicio/Vistas/detalle.php';
        $htmlDetalleOs = (string)ob_get_clean();
        $this->assertStringContainsString('&infin;', $htmlDetalleOs, 'FM-39 debe mostrar símbolo de infinito en cantidades cuando es servicio mensual.');

        // 2. Verificar que hojaSolicitudDatosAjax entrega cotizacion_anexo con URLs y HTML del anexo
        $_SESSION['usuario_rol'] = 4; // Rol no admin (Recepción) sin permiso en cotizaciones
        $_SESSION['usuario_permisos'] = ['recepcion' => ['ver' => 1, 'crear_editar' => 1]];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = ['id_os' => $this->idOSPrueba, 'nueva' => '1'];
        $hsCtrl = new \Cycsa\Modulos\HojasServicio\Controladores\HojasServicioControlador();
        ob_start();
        $hsCtrl->hojaSolicitudDatosAjax(new Peticion(), new Respuesta());
        $resHs = json_decode((string)ob_get_clean(), true);
        $this->assertSame('success', $resHs['status'] ?? null);
        $this->assertTrue((bool)($resHs['cotizacion_anexo']['tiene_anexo'] ?? false));
        $this->assertStringContainsString('ANEXO TÉCNICO', (string)($resHs['cotizacion_anexo']['anexo_html'] ?? ''));
        $this->assertStringContainsString('/hojas-servicio/ver-anexo-cotizacion?id_os=' . $this->idOSPrueba, (string)($resHs['cotizacion_anexo']['url_anexo_web'] ?? ''));
        $this->assertStringContainsString('/hojas-servicio/ver-cotizacion-pdf?id_os=' . $this->idOSPrueba, (string)($resHs['cotizacion_anexo']['url_cotizacion_pdf'] ?? ''));

        // 3. Verificar que Recepción puede abrir directamente /hojas-servicio/ver-anexo-cotizacion sin permiso comercial
        $_GET = ['id_os' => $this->idOSPrueba];
        ob_start();
        $hsCtrl->verAnexoCotizacion(new Peticion(), new Respuesta());
        $htmlAnexo = (string)ob_get_clean();
        $this->assertStringContainsString('ANEXO TÉCNICO', $htmlAnexo);
        $this->assertStringContainsString('Abrir PDF Cotización', $htmlAnexo);

        $_SESSION['usuario_rol'] = 1;
    }

    public function testServicioMensualPermiteCantidadFijaEnAlgunosProductosEInfinitoEnLosDemas(): void {
        $prods = $this->db->query("SELECT id, nombre_comercial FROM productos WHERE activo = 1 ORDER BY id ASC LIMIT 3")->fetchAll(PDO::FETCH_ASSOC);
        $this->assertCount(3, $prods, 'Se requieren al menos 3 productos activos en cycsa_test.');

        // 1. Construir Anexo Mensual desde POST con 1 ensayo sin cantidad (∞) y 1 con cantidad fija (15)
        $postAnexo = [
            'es_mensual' => '1',
            'incluir_anexo_tecnico' => '1',
            'anexo_mensual' => [
                'modalidad' => 'mensual',
                'ensayos_presente' => '1',
                'condiciones_presente' => '1',
                'ensayo_incluido' => [0 => '1', 1 => '1'],
                'ensayo_id_producto' => [0 => (string)$prods[0]['id'], 1 => (string)$prods[1]['id']],
                'ensayo_categoria' => [0 => 'Suelo', 1 => 'Concreto'],
                'ensayo_nombre' => [0 => (string)$prods[0]['nombre_comercial'], 1 => (string)$prods[1]['nombre_comercial']],
                'ensayo_cantidad' => [0 => '', 1 => '15'],
                'ensayo_unidad' => [0 => 'Ensayo', 1 => 'Cilindro'],
            ],
        ];
        $anexo = \Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::construirDesdePost($postAnexo, true);
        $this->assertNull($anexo['ensayos'][0]['cantidad'], 'El ensayo sin cantidad debe quedar en null (∞).');
        $this->assertSame(15.0, (float)$anexo['ensayos'][1]['cantidad'], 'El ensayo con cantidad debe conservar el dígito 15.');
        $this->assertSame('Cilindro', (string)$anexo['ensayos'][1]['unidad_medida']);

        // 2. Renderizar Anexo HTML (pantalla y PDF): debe mostrar ∞ para el primero y "15 Cilindro" para el segundo
        $htmlAnexo = \Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::renderHtml($anexo, true);
        $this->assertStringContainsString('&infin;', $htmlAnexo);
        $this->assertStringContainsString('<strong>15</strong>', $htmlAnexo);
        $this->assertStringContainsString('Cilindro', $htmlAnexo);

        // 3. Guardar anexo en cotización mensual y sincronizar ensayos operativos en cotizacion_detalles
        $anexoJson = \Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::codificar($anexo);
        $this->db->prepare("UPDATE cotizaciones SET es_mensual = 1, incluir_anexo_tecnico = 1, anexo_tecnico = ? WHERE id = ?")
            ->execute([$anexoJson, $this->idCotizacionPrueba]);
        $this->db->prepare("UPDATE ordenes_servicio SET es_multimes = 1, tipo_contrato = 'Marco', duracion_meses = 3 WHERE id = ?")
            ->execute([$this->idOSPrueba]);

        $insertados = \Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::sincronizarEnsayosOperativosEnCotizacion(
            $this->db,
            $this->idCotizacionPrueba,
            $this->idOSPrueba
        );
        $this->assertSame(2, $insertados);

        $stDets = $this->db->prepare("SELECT id, id_producto, cantidad, cantidad_ilimitada FROM cotizacion_detalles WHERE id_cotizacion = ? ORDER BY id ASC");
        $stDets->execute([$this->idCotizacionPrueba]);
        $dets = $stDets->fetchAll(PDO::FETCH_ASSOC);
        $this->assertCount(2, $dets);
        $this->assertSame(1, (int)$dets[0]['cantidad_ilimitada'], 'El ensayo sin cantidad debe marcarse cantidad_ilimitada = 1.');
        $this->assertSame(0, (int)$dets[1]['cantidad_ilimitada'], 'El ensayo con cantidad 15 debe marcarse cantidad_ilimitada = 0.');
        $this->assertSame(15.0, (float)$dets[1]['cantidad']);

        // 4. Verificar FM-39 (OrdenesServicio/Vistas/detalle.php): muestra ∞ en fila 1 y 15 en fila 2
        $os = $this->osModelo->obtenerPorId($this->idOSPrueba);
        $esModoPdfRgFm39 = false;
        $hojasServicioOs = [];
        $mostrar_bitacora = false;
        ob_start();
        include dirname(__DIR__, 2) . '/app/Modulos/OrdenesServicio/Vistas/detalle.php';
        $htmlFm39 = (string)ob_get_clean();
        $this->assertStringContainsString('&infin;', $htmlFm39);
        $this->assertMatchesRegularExpression('/<td[^>]*>\s*15\s*<\/td>/', $htmlFm39, 'FM-39 debe mostrar el dígito 15 para el ensayo con cantidad fija.');

        // 5. Cambiar vía ejecutarAmpliacionPeriodoYProductos: fila 1 pasa a cantidad fija 8 y fila 2 pasa a ∞,
        //    y agregar producto 3 con cantidad fija 4
        $hsCtrl = new \Cycsa\Modulos\HojasServicio\Controladores\HojasServicioControlador();
        $resAmp = $hsCtrl->ejecutarAmpliacionPeriodoYProductos(
            $this->idOSPrueba,
            [
                'omitir_actualizacion_periodo' => true,
                'productos_modificar' => [
                    ['id_detalle' => (int)$dets[0]['id'], 'cantidad' => 8, 'cantidad_ilimitada' => 0],
                    ['id_detalle' => (int)$dets[1]['id'], 'cantidad' => 1, 'cantidad_ilimitada' => 1],
                ],
                'productos_agregar' => [
                    ['id_producto' => (int)$prods[2]['id'], 'descripcion_ensayo' => (string)$prods[2]['nombre_comercial'], 'cantidad' => 4, 'cantidad_ilimitada' => 0],
                ],
            ],
            1,
            'Tester'
        );
        $this->assertTrue((bool)($resAmp['ok'] ?? false));

        $stDets->execute([$this->idCotizacionPrueba]);
        $detsPost = $stDets->fetchAll(PDO::FETCH_ASSOC);
        $this->assertCount(3, $detsPost);
        $this->assertSame(0, (int)$detsPost[0]['cantidad_ilimitada']);
        $this->assertSame(8.0, (float)$detsPost[0]['cantidad']);
        $this->assertSame(1, (int)$detsPost[1]['cantidad_ilimitada']);
        $this->assertSame(0, (int)$detsPost[2]['cantidad_ilimitada']);
        $this->assertSame(4.0, (float)$detsPost[2]['cantidad']);
    }

    public function testAprobarOSRegistraAutomaticamenteFirmaCapturandoUsuario(): void {
        $prod = $this->db->query("SELECT id, nombre_comercial FROM productos WHERE activo = 1 ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        $this->assertIsArray($prod);
        $this->db->prepare("INSERT INTO cotizacion_detalles (id_cotizacion, id_producto, descripcion_ensayo, cantidad, precio_unitario, subtotal) VALUES (?, ?, ?, 2, 100, 200)")
            ->execute([$this->idCotizacionPrueba, (int)$prod['id'], (string)$prod['nombre_comercial']]);
        $idDet = (int)$this->db->lastInsertId();

        // Tomar un usuario real de cycsa_test
        $uRow = $this->db->query("SELECT id, nombre, id_rol FROM usuarios WHERE activo = 1 ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        $this->assertIsArray($uRow);
        $uid = (int)$uRow['id'];
        $uNombre = trim((string)$uRow['nombre']);

        $this->db->prepare("UPDATE ordenes_servicio SET estado = 'Estado 2: Revision', autorizado_admin_usuario_id = NULL, autorizado_admin_nombre = NULL, autorizado_admin_fecha = NULL WHERE id = ?")
            ->execute([$this->idOSPrueba]);

        $_SESSION['usuario_id'] = $uid;
        $_SESSION['usuario_rol'] = 1;
        $_SESSION['usuario_nombre'] = $uNombre;
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'id_os' => $this->idOSPrueba,
            'ensayos_permitidos' => [$idDet],
        ];

        $ctrl = new OrdenesServicioControlador();
        ob_start();
        $ctrl->aprobarOS(new Peticion(), new Respuesta());
        ob_end_clean();

        $osPost = $this->osModelo->obtenerPorId($this->idOSPrueba);
        $this->assertSame('Aprobada', (string)($osPost['estado'] ?? ''));
        $this->assertSame($uid, (int)($osPost['autorizado_admin_usuario_id'] ?? 0), 'Debe capturar el ID del usuario que aprobó la O/S.');
        $this->assertSame($uNombre, (string)($osPost['autorizado_admin_nombre'] ?? ''), 'Debe capturar el nombre real del usuario que aprobó la O/S.');
        $this->assertNotEmpty($osPost['autorizado_admin_fecha'] ?? null, 'Debe sellar fecha y hora automática al aprobar la O/S.');

        $historial = \Cycsa\Modulos\OrdenesServicio\Servicios\ValidacionOrdenServicioServicio::obtenerHistorial($this->db, $this->idOSPrueba);
        $firmaHist = array_values(array_filter(
            $historial,
            static fn(array $h): bool => ($h['campo_validacion'] ?? '') === 'autorizado_admin' && ($h['accion'] ?? '') === 'validar'
        ));
        $this->assertNotEmpty($firmaHist, 'Debe quedar registro inmutable en el historial de validaciones/firmas.');
        $this->assertSame($uNombre, (string)($firmaHist[0]['usuario_nombre'] ?? ''));
    }

    public function testCotizacionMensualPropagaCantidadDirectaAOSYEditarOSPermiteAumentarYAgregarProductos(): void {
        $prods = $this->db->query("SELECT id, nombre_comercial, COALESCE(unidad_medida, 'Unidad') AS unidad_medida FROM productos WHERE activo = 1 ORDER BY id ASC LIMIT 4")->fetchAll(PDO::FETCH_ASSOC);
        $this->assertCount(4, $prods, 'Se requieren al menos 4 productos activos en cycsa_test.');

        $idUser = (int)$this->db->query("SELECT id FROM usuarios ORDER BY id ASC LIMIT 1")->fetchColumn();
        $cotModelo = new \Cycsa\Modulos\Cotizaciones\Modelos\CotizacionModelo();
        $codCotMens = 'COT-MP-' . substr(uniqid(), -6);
        $anexoPost = \Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::construirDesdePost([
            'es_mensual' => '1',
            'incluir_anexo_tecnico' => '1',
            'anexo_mensual' => [
                'modalidad' => 'mensual',
                'ensayos_presente' => '1',
                'condiciones_presente' => '1',
                'ensayo_incluido' => [0 => '1', 1 => '1', 2 => '1'],
                'ensayo_id_producto' => [
                    0 => (string)$prods[0]['id'],
                    1 => (string)$prods[1]['id'],
                    2 => (string)$prods[2]['id'],
                ],
                'ensayo_categoria' => [0 => 'Concreto', 1 => 'Concreto', 2 => 'Suelo'],
                'ensayo_nombre' => [
                    0 => (string)$prods[0]['nombre_comercial'],
                    1 => (string)$prods[1]['nombre_comercial'],
                    2 => (string)$prods[2]['nombre_comercial'],
                ],
                // Producto 0 viene también en tabla comercial con cantidad 12 y vacío en anexo (no debe perder 12).
                // Producto 1 tiene cantidad fija 16 en anexo mensual.
                // Producto 2 queda vacío (∞).
                'ensayo_cantidad' => [0 => '', 1 => '16', 2 => ''],
                'ensayo_unidad' => [0 => 'Unidad', 1 => 'Cilindro', 2 => 'Ensayo'],
            ],
        ], true);

        $idCotNueva = 0;
        $idOsAuto = 0;
        try {
            $okSave = $cotModelo->guardarCotizacionCompleta([
                'codigo' => $codCotMens,
                'id_cliente' => $this->idClientePrueba,
                'id_cliente_factura' => $this->idClientePrueba,
                'id_cliente_informe' => $this->idClientePrueba,
                'condicion_comercial' => 'credito',
                'tipo_moneda' => 1,
                'id_usuario_creador' => $idUser,
                'id_responsable_interno' => $idUser,
                'atencion_a' => 'Ing. Obra',
                'direccion_cliente' => 'Managua',
                'nombre_proyecto' => 'Proyecto Propagación Mensual',
                'direccion_proyecto' => 'Km 10',
                'prioridad' => 'Normal',
                'fecha_limite' => null,
                'condicion_pago' => 'Crédito 30 días',
                'tiempo_entrega' => 'Mensual',
                'vigencia_oferta' => '15 días',
                'es_mensual' => 1,
                'duracion_meses' => 3,
                'fecha_inicio_periodo' => '2026-12-01',
                'fecha_fin_periodo' => '2027-03-01',
                'periodicidad' => 'Mensual',
                'configuracion_notas' => '{}',
                'contactos' => '[]',
                'incluir_anexo_tecnico' => 1,
                'anexo_tecnico' => \Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::codificar($anexoPost),
                'archivo_adjunto' => null,
                'subtotal' => 1200.00,
                'descuento' => 0.00,
                'exonerado' => 0,
                'exoneracion_no' => null,
                'impuesto' => 180.00,
                'total' => 1380.00,
                'fecha_entrega' => null,
                'fecha_seguimiento' => null,
            ], [
                [
                    'id_producto' => null,
                    'descripcion' => 'Servicio mensual de laboratorio in situ (90 días)',
                    'unidad_medida' => 'Mes',
                    'cantidad' => 3,
                    'precio' => 0.00,
                    'subtotal' => 0.00,
                ],
                [
                    'id_producto' => (int)$prods[0]['id'],
                    'descripcion' => (string)$prods[0]['nombre_comercial'],
                    'unidad_medida' => (string)$prods[0]['unidad_medida'],
                    'cantidad' => 12,
                    'precio' => 100.00,
                    'subtotal' => 1200.00,
                ],
            ]);
            $this->assertTrue($okSave);

            $stIdCot = $this->db->prepare("SELECT id FROM cotizaciones WHERE codigo = ? LIMIT 1");
            $stIdCot->execute([$codCotMens]);
            $idCotNueva = (int)$stIdCot->fetchColumn();
            $this->assertGreaterThan(0, $idCotNueva);

            // Aprobar por cliente -> crea O/S y sincroniza ensayos y cantidades del anexo mensual
            $okApr = $cotModelo->registrarDecisionCliente($idCotNueva, 'Aprobada por Cliente');
            $this->assertTrue($okApr);

            $stOs = $this->db->prepare("SELECT id FROM ordenes_servicio WHERE id_cotizacion = ? LIMIT 1");
            $stOs->execute([$idCotNueva]);
            $idOsAuto = (int)$stOs->fetchColumn();
            $this->assertGreaterThan(0, $idOsAuto);

            $osAuto = $this->osModelo->obtenerPorId($idOsAuto);
            $this->assertIsArray($osAuto);
            $ensByProd = [];
            foreach (($osAuto['ensayos'] ?? []) as $eRow) {
                $ensByProd[(int)($eRow['id_producto'] ?? 0)] = $eRow;
            }

            $p0 = $ensByProd[(int)$prods[0]['id']] ?? null;
            $p1 = $ensByProd[(int)$prods[1]['id']] ?? null;
            $p2 = $ensByProd[(int)$prods[2]['id']] ?? null;
            $this->assertIsArray($p0, 'Producto 0 (tabla comercial mensual) debe llegar a la O/S.');
            $this->assertIsArray($p1, 'Producto 1 (anexo mensual con cantidad 16) debe llegar a la O/S.');
            $this->assertIsArray($p2, 'Producto 2 (anexo mensual ilimitado) debe llegar a la O/S.');

            $this->assertSame(12.0, (float)$p0['cantidad']);
            $this->assertFalse(esDetalleCantidadIlimitada($p0, true), 'Producto 0 con cantidad 12 en cotización mensual NO debe convertirse en ∞.');
            $this->assertSame(16.0, (float)$p1['cantidad']);
            $this->assertFalse(esDetalleCantidadIlimitada($p1, true), 'Producto 1 con cantidad 16 en anexo mensual debe llegar con dígito 16 a la O/S.');
            $this->assertSame('Cilindro', (string)$p1['unidad_medida']);
            $this->assertTrue(esDetalleCantidadIlimitada($p2, true), 'Producto 2 sin cantidad en anexo mensual debe quedar ilimitado (∞).');

            // Verificar que editar.php muestra cantidades en solo lectura (heredadas de cotización) y NO permite agregar productos ni aumentar cantidades
            $os = $osAuto;
            $cotizacion = $cotModelo->obtenerPorId($idCotNueva);
            $detalles = $osAuto['ensayos'];
            $clientes = [];
            $productos_catalogo = $prods;
            $es_servicio_mensual = true;
            $ensayosPermitidosActuales = [];
            ob_start();
            include dirname(__DIR__, 2) . '/app/Modulos/OrdenesServicio/Vistas/editar.php';
            $htmlEditarOs = (string)ob_get_clean();
            $this->assertStringNotContainsString('name="productos_agregar_json"', $htmlEditarOs);
            $this->assertStringNotContainsString('id="os_edit_select_cat"', $htmlEditarOs);
            $this->assertStringNotContainsString('name="ensayos_cantidad[', $htmlEditarOs);
            $this->assertStringContainsString('16', $htmlEditarOs);
            $this->assertStringContainsString('&infin;', $htmlEditarOs);

            // Enviar POST forjado con ensayos_cantidad y productos_agregar_json -> actualizar() debe IGNORAR ambos y conservar las cantidades originales de la cotización
            $this->db->prepare("UPDATE ordenes_servicio SET estado = 'Aprobada' WHERE id = ?")->execute([$idOsAuto]);
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_POST = [
                'csrf_token' => $_SESSION['csrf_token'],
                'id_os' => $idOsAuto,
                'atencion_a' => (string)($osAuto['atencion_a'] ?? ''),
                'nombre_proyecto' => (string)($osAuto['nombre_proyecto'] ?? ''),
                'forma_pago' => (string)($osAuto['forma_pago'] ?? ''),
                'condicion_comercial' => (string)($osAuto['condicion_comercial'] ?? 'credito'),
                'id_cliente_factura' => (int)($osAuto['id_cliente_factura'] ?? $this->idClientePrueba),
                'id_cliente_informe' => (int)($osAuto['id_cliente_informe'] ?? $this->idClientePrueba),
                'notas_condiciones' => (string)($osAuto['notas_condiciones'] ?? ''),
                'es_multimes' => '1',
                'duracion_meses' => '3',
                'fecha_inicio' => '2026-12-01',
                'fecha_fin' => '2027-03-01',
                'periodicidad' => 'Mensual',
                'ensayos_edit_presente' => '1',
                'ensayos_permitidos' => [(int)$p0['id'], (int)$p1['id'], (int)$p2['id']],
                'ensayos_cantidad' => [
                    (int)$p0['id'] => '99',
                    (int)$p1['id'] => '99',
                    (int)$p2['id'] => '99',
                ],
                'productos_agregar_json' => json_encode([[
                    'id_producto' => (int)$prods[3]['id'],
                    'descripcion_ensayo' => (string)$prods[3]['nombre_comercial'],
                    'unidad_medida' => (string)$prods[3]['unidad_medida'],
                    'cantidad' => 5,
                    'cantidad_ilimitada' => 0,
                ]], JSON_UNESCAPED_UNICODE),
            ];

            $ctrl = new OrdenesServicioControlador();
            ob_start();
            $ctrl->actualizar(new Peticion(), new Respuesta());
            ob_end_clean();

            $osPost = $this->osModelo->obtenerPorId($idOsAuto);
            $this->assertSame('Aprobada', (string)($osPost['estado'] ?? ''));
            $postByProd = [];
            foreach (($osPost['ensayos'] ?? []) as $ePost) {
                $postByProd[(int)($ePost['id_producto'] ?? 0)] = $ePost;
            }
            $this->assertSame(12.0, (float)($postByProd[(int)$prods[0]['id']]['cantidad'] ?? 0), 'No debe permitir aumentar cantidad de P0 desde Editar O/S.');
            $this->assertSame(16.0, (float)($postByProd[(int)$prods[1]['id']]['cantidad'] ?? 0), 'No debe permitir aumentar cantidad de P1 desde Editar O/S.');
            $this->assertTrue(esDetalleCantidadIlimitada($postByProd[(int)$prods[2]['id']], true), 'P2 debe mantenerse ilimitado (∞).');
            $this->assertArrayNotHasKey((int)$prods[3]['id'], $postByProd, 'No debe permitir agregar productos nuevos desde Editar O/S.');
        } finally {
            if ($idOsAuto > 0) {
                $this->db->prepare("DELETE FROM ordenes_servicio_ampliaciones WHERE id_os = ?")->execute([$idOsAuto]);
                $this->db->prepare("DELETE FROM orden_servicio_ensayos_permitidos WHERE id_os = ?")->execute([$idOsAuto]);
                $this->db->prepare("DELETE FROM ordenes_servicio WHERE id = ?")->execute([$idOsAuto]);
            }
            if ($idCotNueva > 0) {
                $this->db->prepare("DELETE FROM cuentas_por_cobrar WHERE factura_numero = ?")->execute(['FAC-' . $codCotMens]);
                $this->db->prepare("DELETE FROM cotizacion_detalles WHERE id_cotizacion = ?")->execute([$idCotNueva]);
                $this->db->prepare("DELETE FROM cotizaciones WHERE id = ?")->execute([$idCotNueva]);
            }
        }
    }
}
