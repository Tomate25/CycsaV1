<?php

declare(strict_types=1);

namespace Tests\Unit;

use Cycsa\Modulos\Cotizaciones\Modelos\CotizacionModelo;
use Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio;
use Cycsa\Modulos\Cotizaciones\Servicios\DocumentoCotizacionRgFm31Servicio;
use Cycsa\Modulos\Productos\Modelos\ProductoModelo;
use Cycsa\Nucleo\Conexion;
use PDO;
use PHPUnit\Framework\TestCase;

class CotizacionAnexoPuntualCatalogoTest extends TestCase
{
    private PDO $db;
    private int $idCliente = 0;
    private int $idUsuario = 0;
    /** @var array<int, array<string, mixed>> */
    private array $productosCatalogo = [];
    /** @var array<int> */
    private array $cotizacionesCreadas = [];
    /** @var array<int> */
    private array $ordenesCreadas = [];
    /** @var array<string> */
    private array $facturasCreadas = [];

    protected function setUp(): void
    {
        parent::setUp();
        require_once dirname(__DIR__, 2) . '/app/Helpers/funciones.php';
        $this->db = Conexion::obtenerInstancia();

        $this->idCliente = (int)$this->db->query("SELECT id FROM clientes ORDER BY id ASC LIMIT 1")->fetchColumn();
        $this->idUsuario = (int)$this->db->query("SELECT id FROM usuarios ORDER BY id ASC LIMIT 1")->fetchColumn();
        $this->productosCatalogo = (new ProductoModelo())->obtenerTodos();

        if ($this->idCliente <= 0 || $this->idUsuario <= 0 || count($this->productosCatalogo) < 3) {
            $this->markTestSkipped('Se requiere al menos 1 cliente, 1 usuario y 3 productos activos en cycsa_test.');
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->ordenesCreadas as $idOs) {
            $this->db->prepare("DELETE FROM orden_servicio_ensayos_permitidos WHERE id_os = ?")->execute([$idOs]);
            $this->db->prepare("DELETE FROM ordenes_servicio WHERE id = ?")->execute([$idOs]);
        }
        foreach ($this->facturasCreadas as $fac) {
            $this->db->prepare("DELETE FROM cuentas_por_cobrar WHERE factura_numero = ?")->execute([$fac]);
        }
        foreach ($this->cotizacionesCreadas as $idCot) {
            $this->db->prepare("DELETE FROM ordenes_servicio WHERE id_cotizacion = ?")->execute([$idCot]);
            $this->db->prepare("DELETE FROM cotizacion_detalles WHERE id_cotizacion = ?")->execute([$idCot]);
            $this->db->prepare("DELETE FROM cotizaciones WHERE id = ?")->execute([$idCot]);
        }
        parent::tearDown();
    }

    public function testConstruirAnexoPuntualDesdePostConClavesNoContiguasYProductosDeCatalogo(): void
    {
        $p1 = $this->productosCatalogo[0];
        $p2 = $this->productosCatalogo[1];

        // Simula que el usuario agregó 3 productos y quitó el intermedio (claves no contiguas: 0 y 15)
        $post = [
            'es_mensual' => '0',
            'incluir_anexo_tecnico' => '1',
            'anexo_mensual' => [
                'modalidad' => 'puntual',
                'titulo' => 'CYCSA  |  ANEXO TÉCNICO – ALCANCE PUNTUAL',
                'descripcion_servicio' => 'Servicio puntual con productos del catálogo.',
                'ensayos_presente' => '1',
                'condiciones_presente' => '1',
                'cond_label' => ['Alcance:'],
                'cond_valor' => ['Solo productos listados en este anexo.'],
                'ensayo_incluido' => [0 => '1', 15 => '1'],
                'ensayo_id_producto' => [0 => (string)$p1['id'], 15 => (string)$p2['id']],
                'ensayo_categoria' => [0 => (string)($p1['matriz_tipo'] ?? 'Suelo'), 15 => (string)($p2['matriz_tipo'] ?? 'Concreto')],
                'ensayo_nombre' => [
                    0 => (string)($p1['nombre_comercial'] ?: $p1['ensayo_servicio']),
                    15 => (string)($p2['nombre_comercial'] ?: $p2['ensayo_servicio']),
                ],
                'ensayo_codigo' => [0 => (string)($p1['codigo_servicio'] ?? ''), 15 => (string)($p2['codigo_servicio'] ?? '')],
                'ensayo_norma' => [0 => (string)($p1['norma_astm'] ?? ''), 15 => (string)($p2['norma_astm'] ?? '')],
                'incluir_seguridad_radiologica' => '0',
            ],
        ];

        $anexo = AnexoServicioMensualServicio::construirDesdePost($post, false);
        $this->assertSame(AnexoServicioMensualServicio::TIPO_ANEXO_PUNTUAL, $anexo['tipo']);
        $this->assertSame('puntual', $anexo['modalidad']);
        $this->assertCount(2, $anexo['ensayos'], 'Debe conservar exactamente los 2 productos aun con claves no contiguas.');
        $this->assertSame((int)$p1['id'], (int)$anexo['ensayos'][0]['id_producto']);
        $this->assertSame((int)$p2['id'], (int)$anexo['ensayos'][1]['id_producto']);

        $json = AnexoServicioMensualServicio::codificar($anexo);
        $this->assertTrue(AnexoServicioMensualServicio::esAnexoMensualJson($json));
        $this->assertTrue(AnexoServicioMensualServicio::esAnexoPuntualJson($json));

        $html = AnexoServicioMensualServicio::renderDesdeCotizacion([
            'es_mensual' => 0,
            'incluir_anexo_tecnico' => 1,
            'anexo_tecnico' => $json,
        ], false);
        $this->assertStringContainsString('ALCANCE PUNTUAL', $html);
        $this->assertStringContainsString((string)($p1['nombre_comercial'] ?: $p1['ensayo_servicio']), $html);
        $this->assertStringContainsString((string)($p2['nombre_comercial'] ?: $p2['ensayo_servicio']), $html);
    }

    public function testVincularEnsayosExistentesConCatalogoProductos(): void
    {
        $anexoMensual = AnexoServicioMensualServicio::plantillaPorDefecto();
        $vinculado = AnexoServicioMensualServicio::vincularEnsayosConCatalogo($anexoMensual, $this->productosCatalogo);

        $conIdCatalogo = array_filter(
            $vinculado['ensayos'],
            static fn($e): bool => !empty($e['id_producto']) && (int)$e['id_producto'] > 0
        );
        $this->assertNotEmpty($conIdCatalogo, 'Los ensayos existentes del anexo deben vincularse automáticamente con productos reales del catálogo.');
    }

    public function testCotizacionPuntualConAnexoSincronizaProductosDeCatalogoAlAprobarOS(): void
    {
        $pPrincipal = $this->productosCatalogo[0];
        $pAnexoExtra1 = $this->productosCatalogo[1];
        $pAnexoExtra2 = $this->productosCatalogo[2];

        $anexo = AnexoServicioMensualServicio::plantillaPorDefectoPuntual();
        $anexo['ensayos'] = [
            [
                'id_producto' => (int)$pAnexoExtra1['id'],
                'categoria' => (string)($pAnexoExtra1['matriz_tipo'] ?? 'General'),
                'ensayo' => (string)($pAnexoExtra1['nombre_comercial'] ?: $pAnexoExtra1['ensayo_servicio']),
                'incluido' => true,
            ],
            [
                'id_producto' => (int)$pAnexoExtra2['id'],
                'categoria' => (string)($pAnexoExtra2['matriz_tipo'] ?? 'General'),
                'ensayo' => (string)($pAnexoExtra2['nombre_comercial'] ?: $pAnexoExtra2['ensayo_servicio']),
                'incluido' => true,
            ],
        ];
        $anexoJson = AnexoServicioMensualServicio::codificar($anexo);

        $cotModelo = new CotizacionModelo();
        $codigo = 'COT-PNT-ANX-' . substr(uniqid('', true), -5);
        $cabecera = [
            'codigo' => $codigo,
            'id_cliente' => $this->idCliente,
            'id_cliente_factura' => $this->idCliente,
            'id_cliente_informe' => $this->idCliente,
            'condicion_comercial' => 'contado',
            'tipo_moneda' => 1,
            'id_usuario_creador' => $this->idUsuario,
            'id_responsable_interno' => $this->idUsuario,
            'atencion_a' => 'Ing. Prueba Puntual',
            'direccion_cliente' => 'Managua',
            'nombre_proyecto' => 'Proyecto Puntual Anexo Catálogo',
            'direccion_proyecto' => 'Managua',
            'prioridad' => 'Normal',
            'fecha_limite' => null,
            'condicion_pago' => 'Contado',
            'tiempo_entrega' => '3 días hábiles',
            'vigencia_oferta' => '15 días calendario',
            'es_mensual' => 0,
            'duracion_meses' => null,
            'fecha_inicio_periodo' => null,
            'fecha_fin_periodo' => null,
            'periodicidad' => 'Mensual',
            'configuracion_notas' => json_encode(['digital_pdf' => 1]),
            'contactos' => json_encode([]),
            'incluir_anexo_tecnico' => 1,
            'anexo_tecnico' => $anexoJson,
            'archivo_adjunto' => null,
            'subtotal' => 1500.00,
            'descuento' => 0.00,
            'exonerado' => 0,
            'exoneracion_no' => null,
            'impuesto' => 225.00,
            'total' => 1725.00,
            'fecha_entrega' => null,
            'fecha_seguimiento' => null,
        ];
        $detalles = [[
            'id_producto' => (int)$pPrincipal['id'],
            'descripcion' => (string)($pPrincipal['nombre_comercial'] ?: $pPrincipal['ensayo_servicio']),
            'procedimiento' => (string)($pPrincipal['norma_astm'] ?? 'ASTM'),
            'unidad_medida' => 'Unidad',
            'cantidad' => 1,
            'precio' => 1500.00,
            'subtotal' => 1500.00,
        ]];

        $this->assertTrue($cotModelo->guardarCotizacionCompleta($cabecera, $detalles));

        $stmt = $this->db->prepare("SELECT id FROM cotizaciones WHERE codigo = :cod LIMIT 1");
        $stmt->execute(['cod' => $codigo]);
        $idCot = (int)$stmt->fetchColumn();
        $this->assertGreaterThan(0, $idCot);
        $this->cotizacionesCreadas[] = $idCot;
        $this->facturasCreadas[] = 'FAC-' . $codigo;

        // Verificar nota "-Ver el alcance" en RG-FM-31 para Puntual con anexo incluido
        $cot = $cotModelo->obtenerPorId($idCot);
        $htmlRg = DocumentoCotizacionRgFm31Servicio::renderCuerpo($cot, $cotModelo->obtenerDetalles($idCot, false), false);
        $this->assertStringContainsString('-Ver el alcance', $htmlRg);

        // Al aprobar cliente, debe crear O/S y sincronizar los 2 productos del anexo al flujo operativo sin alterar los comerciales
        $this->assertTrue($cotModelo->registrarDecisionCliente($idCot, 'Aprobada por Cliente'));
        $stmtOs = $this->db->prepare("SELECT id FROM ordenes_servicio WHERE id_cotizacion = :id LIMIT 1");
        $stmtOs->execute(['id' => $idCot]);
        $idOs = (int)$stmtOs->fetchColumn();
        $this->assertGreaterThan(0, $idOs);
        $this->ordenesCreadas[] = $idOs;

        $detComerciales = $cotModelo->obtenerDetalles($idCot, false);
        $detOperativos = $cotModelo->obtenerDetalles($idCot, true);

        $this->assertCount(1, $detComerciales, 'La cotización comercial debe conservar únicamente su línea facturable.');
        $this->assertCount(3, $detOperativos, 'Operativamente deben quedar disponibles el producto principal + los 2 productos del anexo puntual.');

        $idsOperativos = array_map(static fn($d): int => (int)$d['id_producto'], $detOperativos);
        $this->assertContains((int)$pPrincipal['id'], $idsOperativos);
        $this->assertContains((int)$pAnexoExtra1['id'], $idsOperativos);
        $this->assertContains((int)$pAnexoExtra2['id'], $idsOperativos);
    }

    public function testVistaFormularioAnexoExponeSelectorDeCatalogoEnModalidadPuntualYMensual(): void
    {
        $partial = file_get_contents(dirname(__DIR__, 2) . '/app/Modulos/Cotizaciones/Vistas/partials/anexo_servicio_mensual_form.php');
        $crear = file_get_contents(dirname(__DIR__, 2) . '/app/Modulos/Cotizaciones/Vistas/crear.php');
        $editar = file_get_contents(dirname(__DIR__, 2) . '/app/Modulos/Cotizaciones/Vistas/editar.php');

        $this->assertIsString($partial);
        $this->assertIsString($crear);
        $this->assertIsString($editar);

        $this->assertStringContainsString('ANX_CATALOGO_PRODUCTOS', $partial);
        $this->assertStringContainsString('abrirModalCatalogoAnexo()', $partial);
        $this->assertStringContainsString('anx_select_rapido_cat', $partial);
        $this->assertStringContainsString('quitarFilaEnsayoAnexo(this)', $partial);
        $this->assertStringContainsString('anexo_mensual[ensayo_id_producto]', $partial);
        $this->assertStringContainsString('ALCANCE DEL SERVICIO PUNTUAL', $partial);
        $this->assertStringContainsString('agregarServicioAlAnexoDesdeTabla', $partial);
        $this->assertStringContainsString('autoActivar: false, origenTabla: true', $partial, 'En cotizaciones normales no debe auto-activarse el anexo al agregar productos a la tabla.');
        $this->assertStringContainsString('quitarServicioDelAnexoDesdeTabla', $partial);
        $this->assertStringContainsString('anx_chips_resumen', $partial);

        $this->assertStringContainsString('plantillaPorDefectoPuntual()', $crear);
        $this->assertStringContainsString('aplicarPlantillaAnexoSegunModalidad(!!esMensual)', $crear);
        $this->assertStringContainsString('agregarServicioAlAnexoDesdeTabla', $crear);
        $this->assertStringContainsString('quitarServicioDelAnexoDesdeTabla', $crear);
        $this->assertStringContainsString('aplicarPlantillaAnexoSegunModalidad(!!esMensual)', $editar);
        $this->assertStringContainsString('agregarServicioAlAnexoDesdeTabla', $editar);
        $this->assertStringContainsString('quitarServicioDelAnexoDesdeTabla', $editar);
    }
}
