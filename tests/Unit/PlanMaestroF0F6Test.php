<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Cycsa\Nucleo\Conexion;
use Cycsa\Nucleo\SecuenciasServicio;
use Cycsa\App\Middleware\RateLimitMiddleware;
use Cycsa\Modulos\Configuracion\Servicios\MigradorServicio;
use Cycsa\Modulos\Configuracion\Servicios\PlantillaRolCapturaServicio;
use Cycsa\Modulos\Ventas\Servicios\FacturacionServicio;
use Cycsa\Modulos\Ventas\Servicios\NotasCobroServicio;
use Cycsa\Modulos\Contabilidad\Servicios\CarteraServicio;
use Cycsa\Modulos\HojasCampo\Modelos\HojasCampoModelo;
use PDO;

/**
 * Suite de verificación integral del Plan Maestro CYCSA ERP/LIMS (F0 a F6).
 */
class PlanMaestroF0F6Test extends TestCase
{
    private PDO $db;
    private array $cleanupFacturas = [];
    private array $cleanupNotas = [];
    private array $cleanupCxc = [];
    private array $cleanupClientes = [];
    private array $cleanupTalonarios = [];
    private array $cleanupTecnicos = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = Conexion::obtenerInstancia();
        MigradorServicio::asegurarTablas($this->db);
        require_once dirname(__DIR__, 2) . '/app/Helpers/funciones.php';
    }

    protected function tearDown(): void
    {
        foreach ($this->cleanupFacturas as $idFac) {
            try {
                $this->db->exec("DELETE FROM cxc_abonos WHERE id_factura = " . (int)$idFac);
                $this->db->exec("DELETE FROM cuentas_por_cobrar WHERE id_factura = " . (int)$idFac);
                $this->db->exec("DELETE FROM factura_detalles WHERE id_factura = " . (int)$idFac);
                $this->db->exec("DELETE FROM facturas WHERE id = " . (int)$idFac);
            } catch (\Throwable $e) {}
        }
        foreach ($this->cleanupCxc as $idCxc) {
            try {
                $this->db->exec("DELETE FROM cxc_abonos WHERE id_cxc = " . (int)$idCxc);
                $this->db->exec("DELETE FROM cuentas_por_cobrar WHERE id = " . (int)$idCxc);
            } catch (\Throwable $e) {}
        }
        foreach ($this->cleanupNotas as $idNdc) {
            try {
                $this->db->exec("DELETE FROM nota_cobro_detalles WHERE id_nota_cobro = " . (int)$idNdc);
                $this->db->exec("DELETE FROM notas_cobro WHERE id = " . (int)$idNdc);
            } catch (\Throwable $e) {}
        }
        foreach ($this->cleanupTalonarios as $idTal) {
            try {
                $idsHc = $this->db->query("SELECT id FROM hojas_campo WHERE id_talonario = " . (int)$idTal)->fetchAll(PDO::FETCH_COLUMN);
                if (!empty($idsHc)) {
                    $in = implode(',', array_map('intval', $idsHc));
                    $this->db->exec("DELETE FROM hojas_campo_movimientos WHERE id_hoja_campo IN ({$in})");
                }
                $this->db->exec("DELETE FROM hojas_campo WHERE id_talonario = " . (int)$idTal);
                $this->db->exec("DELETE FROM hojas_campo_talonarios WHERE id = " . (int)$idTal);
            } catch (\Throwable $e) {}
        }
        foreach ($this->cleanupTecnicos as $idTec) {
            try {
                $this->db->exec("DELETE FROM tecnicos WHERE id = " . (int)$idTec);
            } catch (\Throwable $e) {}
        }
        foreach ($this->cleanupClientes as $idCli) {
            try {
                $this->db->exec("DELETE FROM clientes WHERE id = " . (int)$idCli);
            } catch (\Throwable $e) {}
        }
        parent::tearDown();
    }

    public function testF0SeguridadRutasMigracionesDebugYPdfHelper(): void
    {
        $root = dirname(__DIR__, 2);
        $web = (string)file_get_contents($root . '/rutas/web.php');
        $index = (string)file_get_contents($root . '/publico/index.php');
        $migCtrl = (string)file_get_contents($root . '/app/Modulos/Configuracion/Controladores/MigracionesControlador.php');
        $pdfHelper = (string)file_get_contents($root . '/app/Helpers/PdfHelper.php');

        // 0 rutas POST sin CsrfMiddleware en rutas/web.php
        preg_match_all('/\$app->enrutador->post\([^\n;]+;/', $web, $mPost);
        $this->assertGreaterThanOrEqual(167, count($mPost[0]));
        foreach ($mPost[0] as $lineaPost) {
            $this->assertStringContainsString('CsrfMiddleware::class', $lineaPost, "Ruta POST sin CSRF: {$lineaPost}");
        }

        // /migraciones solo AdminMiddleware, sin token fijo, sin ?debug=cycsa
        $this->assertStringContainsString("'/migraciones'", $web);
        $this->assertMatchesRegularExpression("/'\/migraciones'.*AdminMiddleware::class/", $web);
        $this->assertStringNotContainsString('cycsa_deploy_2026', $migCtrl);
        $this->assertStringNotContainsString("debug'] === 'cycsa'", $index);

        // RateLimitMiddleware en búsqueda pública de clientes + cuota deslizante funcional
        $this->assertMatchesRegularExpression("/buscar-por-identificacion.*RateLimitMiddleware::class/", $web);
        $ipPrueba = '198.51.100.' . random_int(1, 250);
        $this->assertTrue(RateLimitMiddleware::consumirCuotaVentana($ipPrueba, '/api/test-limit', 2, 60));
        $this->assertTrue(RateLimitMiddleware::consumirCuotaVentana($ipPrueba, '/api/test-limit', 2, 60));
        $this->assertFalse(RateLimitMiddleware::consumirCuotaVentana($ipPrueba, '/api/test-limit', 2, 60));

        // PdfHelper endurecido contra SSRF
        $this->assertStringContainsString("'isRemoteEnabled', false", $pdfHelper);
        $this->assertStringContainsString('setChroot', $pdfHelper);

        // Archivos sensibles y muertos retirados de htdocs
        $this->assertDirectoryDoesNotExist($root . '/scratch');
        $this->assertFileDoesNotExist($root . '/rutas/api.php');
        $this->assertDirectoryDoesNotExist($root . '/prisma');
    }

    public function testF1SecuenciasForUpdateYOrdenMigraciones(): void
    {
        $clave = 'test_seq_' . uniqid();
        $n1 = SecuenciasServicio::siguiente($this->db, $clave, 100);
        $n2 = SecuenciasServicio::siguiente($this->db, $clave, 100);
        $this->assertSame(101, $n1);
        $this->assertSame(102, $n2);
        $this->db->prepare("DELETE FROM secuencias_documentos WHERE clave = :c")->execute(['c' => $clave]);

        // Verificar que 038 corre ANTES de 047 en MigradorServicio
        $migSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/app/Modulos/Configuracion/Servicios/MigradorServicio.php');
        $pos038 = strpos($migSrc, '038_catalogo_productos_v42_y_codigo_agn.php');
        $pos047 = strpos($migSrc, '047_formatos_acreditados_pjla.php');
        $this->assertNotFalse($pos038);
        $this->assertNotFalse($pos047);
        $this->assertLessThan($pos047, $pos038, 'Migración 038 debe ejecutarse antes de 047.');
    }

    public function testF2F3F4FacturacionNotasCobroCarteraYCredito(): void
    {
        // Crear cliente de prueba con límite de crédito y días de crédito
        $this->db->exec("
            INSERT INTO clientes (nombre_razon_social, numero_ruc, email, telefono, vendedor, limite_credito, dias_credito, activo)
            VALUES ('Constructora Plan Maestro S.A.', 'J0310000999001', 'pm@test.local', '22220000', 'Ana Ríos', 5000.00, 30, 1)
        ");
        $idCli = (int)$this->db->lastInsertId();
        $this->cleanupClientes[] = $idCli;

        // 1. F3: Crear Nota de Cobro sin asiento contable
        $asientosAntes = (int)$this->db->query("SELECT COUNT(*) FROM partidas_diario")->fetchColumn();
        $ndc = NotasCobroServicio::crearNotaCobro($this->db, [
            'id_cliente' => $idCli,
            'fecha_emision' => '2026-12-05',
            'fecha_limite' => '2026-12-20',
            'periodo_desde' => '2026-11-01',
            'periodo_hasta' => '2026-11-30',
            'exonerada' => 1,
            'numero_exoneracion' => 'EXO-2026-009',
            'items' => [
                ['descripcion' => 'Compresión cilindros ASTM C39', 'unidad_medida' => 'Cilindro', 'cantidad' => 10, 'precio_unitario' => 250.00],
            ],
        ]);
        $this->cleanupNotas[] = (int)$ndc['id_nota_cobro'];
        $this->assertSame('abierta', $ndc['estado']);
        $this->assertSame(0.0, $ndc['iva']);
        $this->assertSame(2500.0, $ndc['total']);
        $this->assertSame($asientosAntes, (int)$this->db->query("SELECT COUNT(*) FROM partidas_diario")->fetchColumn(), 'Nota de cobro no debe crear asiento contable.');

        // 2. F3 + F2: Facturar la Nota de Cobro en un paso (crédito 30 días heredado, exonerada, cierra nota)
        $conv = NotasCobroServicio::facturarNotaCobro($this->db, (int)$ndc['id_nota_cobro'], [
            'serie' => 'T',
            'fecha_emision' => '2026-12-10',
            'metodo_pago' => 'credito',
            'omitir_asiento' => true,
        ]);
        $idFac = (int)$conv['factura']['id_factura'];
        $idCxc = (int)$conv['factura']['id_cxc'];
        $this->cleanupFacturas[] = $idFac;
        $this->cleanupCxc[] = $idCxc;

        $this->assertSame('2027-01-09', $conv['factura']['fecha_vencimiento']);
        $estadoNotaPost = (string)$this->db->query("SELECT estado FROM notas_cobro WHERE id = " . (int)$ndc['id_nota_cobro'])->fetchColumn();
        $this->assertSame('facturada', $estadoNotaPost);

        // 3. Bug B4: Abono parcial NO altera fecha_vencimiento y queda registrado en cxc_abonos
        $ab = FacturacionServicio::registrarAbono($this->db, $idCxc, [
            'monto' => 1000.00,
            'metodo_pago' => 'efectivo',
            'fecha_abono' => '2026-12-12',
            'omitir_asiento' => true,
        ]);
        $this->assertSame(1500.0, $ab['saldo_nuevo']);
        $this->assertSame('2027-01-09', $ab['fecha_vencimiento_preservada']);
        $vencReal = (string)$this->db->query("SELECT fecha_vencimiento FROM cuentas_por_cobrar WHERE id = {$idCxc}")->fetchColumn();
        $this->assertSame('2027-01-09', $vencReal);

        // 4. F4 CAR-03: Bloqueo por exceso de límite de crédito (saldo 1500 + nueva 4000 = 5500 > 5000)
        $evalBloqueo = FacturacionServicio::evaluarCreditoCliente($this->db, $idCli, 4000.00, false);
        $this->assertFalse($evalBloqueo['permitido']);
        $evalOverride = FacturacionServicio::evaluarCreditoCliente($this->db, $idCli, 4000.00, true);
        $this->assertTrue($evalOverride['permitido']);
        $this->assertTrue($evalOverride['requiere_override']);

        // 5. F4 CAR-02: Informe de Cartera por fecha de corte (al 11 dic saldo=2500; al 14 dic saldo=1500; solo C$, XLSX válido)
        $infAntesAbono = CarteraServicio::construirInforme($this->db, '2026-12-11', 'Ana Ríos');
        $infDespuesAbono = CarteraServicio::construirInforme($this->db, '2026-12-14', 'Ana Ríos');
        $this->assertArrayHasKey('Ana Ríos', $infAntesAbono['grupos_vendedor']);
        $this->assertEqualsWithDelta(2500.0, (float)$infAntesAbono['grupos_vendedor']['Ana Ríos']['subtotal_saldo'], 0.01);
        $this->assertEqualsWithDelta(1500.0, (float)$infDespuesAbono['grupos_vendedor']['Ana Ríos']['subtotal_saldo'], 0.01);
        $xlsx = CarteraServicio::generarXlsx($infDespuesAbono);
        $this->assertStringStartsWith('PK', $xlsx);

        // 6. Bug B6 y Preimpreso 6399
        $facPrint = (string)file_get_contents(dirname(__DIR__, 2) . '/app/Modulos/Ventas/Vistas/factura_print.php');
        $facPre = (string)file_get_contents(dirname(__DIR__, 2) . '/app/Modulos/Ventas/Vistas/factura_preimpreso.php');
        $this->assertStringContainsString('Consultoría y Construcción, S.A.', $facPrint);
        $this->assertStringContainsString('J0310000073465', $facPrint);
        $this->assertStringContainsString('215.9mm', $facPre);
    }

    public function testF5ModuloHojasCampoYAlertasConsecutivos(): void
    {
        $this->db->exec("INSERT INTO tecnicos (nombre, activo) VALUES ('Técnico Campo Test', 1)");
        $idTec = (int)$this->db->lastInsertId();
        $this->cleanupTecnicos[] = $idTec;

        $modelo = new HojasCampoModelo();
        $fmt = strtoupper('TEST-FM55-' . substr(uniqid(), -4));
        $tal = $modelo->ingresarTalonario($fmt, 101, 105, null, 'Cono de Arena Test', 'Prueba F5', 1);
        $this->cleanupTalonarios[] = (int)$tal['id_talonario'];
        $this->assertSame(5, $tal['cantidad']);

        // Asignar rango 101..103 al técnico
        $asig = $modelo->asignarRangoATecnico($fmt, 101, 103, $idTec, null, null, 'Salida obra', 1);
        $this->assertSame(3, $asig);

        // Utilizar hoja #103 dejando #101 y #102 saltadas -> debe disparar alerta de huecos
        $idHc103 = (int)$this->db->query("SELECT id FROM hojas_campo WHERE codigo_formato = " . $this->db->quote($fmt) . " AND numero = 103")->fetchColumn();
        $deb = HojasCampoModelo::debitarHojaParaMuestra($this->db, $idHc103, 0, 99999, 0, $idTec, 1);
        $this->assertSame(103, $deb['numero']);

        $alertas = $modelo->detectarAlertasYConsecutivosFaltantes(15);
        $huecosFmt = array_values(array_filter($alertas['huecos'], static fn($h) => $h['codigo_formato'] === $fmt));
        $this->assertCount(2, $huecosFmt, 'Debe detectar consecutivos saltados #101 y #102.');

        // Devolver hoja #101 a bodega central -> vuelve a estado disponible para reasignar
        $idHc101 = (int)$this->db->query("SELECT id FROM hojas_campo WHERE codigo_formato = " . $this->db->quote($fmt) . " AND numero = 101")->fetchColumn();
        $modelo->devolverABodega($idHc101, null, 'Cierre proyecto', 1);
        $est101 = (string)$this->db->query("SELECT estado FROM hojas_campo WHERE id = {$idHc101}")->fetchColumn();
        $this->assertSame('disponible', $est101);

        // Verificar que obtenerDisponiblesParaTecnico incluye hojas disponibles/asignadas con tecnico_nombre y excluye la utilizada (#103)
        $dispAll = $modelo->obtenerDisponiblesParaTecnico(null);
        $dispFmt = array_values(array_filter($dispAll, static fn($r) => ($r['codigo_formato'] ?? '') === $fmt));
        $numsDisp = array_map(static fn($r) => (int)$r['numero'], $dispFmt);
        $this->assertContains(101, $numsDisp);
        $this->assertContains(102, $numsDisp);
        $this->assertNotContains(103, $numsDisp, 'La hoja #103 ya utilizada no debe aparecer en disponibles.');
        $this->assertArrayHasKey('tecnico_nombre', $dispFmt[0]);

        // Verificar que RT-FM-13 ya NO asigna/debita Hojas de Campo y que el control vive en Laboratorio
        $root = dirname(__DIR__, 2);
        foreach ([
            '/app/Modulos/HojasServicio/Vistas/formulario_rtfm13.php',
            '/app/Modulos/OrdenesServicio/Vistas/index.php',
            '/app/Modulos/HojasServicio/Vistas/index.php',
        ] as $relVista) {
            $vSrc = (string)file_get_contents($root . $relVista);
            $this->assertStringNotContainsString('hoja_campo_selector_rtfm13.php', $vSrc, "{$relVista} ya no debe asignar Hojas de Campo en RT-FM-13.");
        }
        $labDashSrc = (string)file_get_contents($root . '/app/Modulos/Operaciones/Vistas/laboratorio_dashboard.php');
        $labLoteSrc = (string)file_get_contents($root . '/app/Modulos/Operaciones/Vistas/laboratorio_lote.php');
        $this->assertStringContainsString('panel-hojas-campo-tecnico-lab', $labDashSrc);
        $this->assertStringContainsString('card-hoja-campo-lote-lab', $labLoteSrc);
    }

    public function testF6RolCapturaYVersionadoSelectivo(): void
    {
        $cols = $this->db->query("SHOW COLUMNS FROM plantilla_campos")->fetchAll(PDO::FETCH_COLUMN);
        $this->assertContains('rol_captura', $cols);
        $this->assertContains('servicio_cliente', PlantillaRolCapturaServicio::ROLES_VALIDOS);

        // Versionado selectivo: solo códigos afectados reciben -1
        $filas = [
            ['Código laboratorio' => 'MS-0001-26', 'Carga' => '1000'],
            ['Código laboratorio' => 'MS-0002-26', 'Carga' => '2000'],
        ];
        $res = aplicarVersionadoACodigosMuestrasFilas($filas, 2, ['MS-0002-26']);
        $this->assertSame('MS-0001-26', $res[0]['Código laboratorio']);
        $this->assertSame('MS-0002-26-1', $res[1]['Código laboratorio']);
    }
}
