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
}
