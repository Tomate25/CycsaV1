<?php

namespace Tests\Unit;

use Cycsa\Modulos\Operaciones\Controladores\CapturaTecnicaControlador;
use Cycsa\Modulos\Operaciones\Controladores\LaboratorioControlador;
use Cycsa\Modulos\Operaciones\Controladores\OperacionesControlador;
use Cycsa\Modulos\Operaciones\Modelos\RoturasModelo;
use Cycsa\Nucleo\Conexion;
use Cycsa\Nucleo\Peticion;
use Cycsa\Nucleo\Respuesta;
use PDO;
use PHPUnit\Framework\TestCase;

class RespuestaStubFlujoLabOps extends Respuesta {
    public string $url = '';
    public ?array $json = null;
    public int $status = 200;

    public function redirigir(string $url): void {
        $this->url = $url;
    }

    public function enviarJson(array $datos, int $codigoHttp = 200): void {
        $this->json = $datos;
        $this->status = $codigoHttp;
    }
}

/**
 * Cobertura integral del nuevo flujo consolidado Laboratorio -> Operaciones:
 * 1. Captura Técnica deshabilitada en menú/panel y redirigida limpiamente a Laboratorio.
 * 2. Laboratorio: agrupación por fecha (mismo día), RT-FM-60 diario, ensayo conjunto y emisión de informes
 *    individual/selección y consolidado SIN bloqueo por Captura Técnica.
 * 3. Operaciones: revisa únicamente informes emitidos (individuales y consolidados) por Laboratorio.
 * 4. Devolución a Laboratorio: reabre únicamente la(s) muestra(s) seleccionada(s) para re-ensayo obligatorio,
 *    preserva trazabilidad de roturas y permite re-ensayar, re-emitir y aprobar.
 */
class FlujoLaboratorioConsolidadoYDevolucionReensayoTest extends TestCase {
    private PDO $db;
    private array $cleanup = [
        'informes' => [],
        'roturas' => [],
        'asignaciones' => [],
        'edades' => [],
        'planes' => [],
        'especimenes' => [],
        'lotes' => [],
        'muestras' => [],
        'hojas' => [],
        'os' => [],
        'detalles' => [],
        'cotizaciones' => [],
    ];

    protected function setUp(): void {
        parent::setUp();
        $this->db = Conexion::obtenerInstancia();
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        $_SESSION['usuario_id'] = 1;
        $_SESSION['usuario_rol'] = 1;
        $_SESSION['usuario_nombre'] = 'Supervisor QA LabOps';
        $_SESSION['csrf_token'] = 'csrf_lab_ops_consolidado_2026';
        unset($_SESSION['usuario_permisos'], $_SESSION['error'], $_SESSION['exito']);
        $_POST = [];
        $_GET = [];
    }

    protected function tearDown(): void {
        try {
            foreach ($this->cleanup['informes'] as $id) {
                $this->db->prepare("DELETE FROM informes_rotura WHERE id = ?")->execute([$id]);
            }
            foreach ($this->cleanup['roturas'] as $id) {
                $this->db->prepare("DELETE FROM roturas WHERE id = ?")->execute([$id]);
            }
            foreach ($this->cleanup['muestras'] as $mid) {
                $this->db->prepare("DELETE FROM informes_rotura WHERE muestra_id = ?")->execute([$mid]);
                $this->db->prepare("DELETE r FROM roturas r JOIN especimenes e ON r.especimen_id = e.id WHERE e.muestra_id = ?")->execute([$mid]);
                $this->db->prepare("DELETE pra FROM plan_rotura_asignaciones pra JOIN especimenes e ON pra.especimen_id = e.id WHERE e.muestra_id = ?")->execute([$mid]);
                $this->db->prepare("DELETE pre FROM plan_rotura_edades pre JOIN planes_rotura pr ON pre.plan_rotura_id = pr.id WHERE pr.muestra_id = ?")->execute([$mid]);
                $this->db->prepare("DELETE FROM planes_rotura WHERE muestra_id = ?")->execute([$mid]);
                $this->db->prepare("DELETE FROM especimenes WHERE muestra_id = ?")->execute([$mid]);
                $this->db->prepare("DELETE FROM lotes_muestras WHERE id_recepcion = ?")->execute([$mid]);
                $this->db->prepare("DELETE FROM recepcion_muestras WHERE id = ?")->execute([$mid]);
            }
            foreach ($this->cleanup['hojas'] as $hid) {
                $this->db->prepare("DELETE FROM hojas_solicitud_detalles WHERE id_hoja_solicitud = ?")->execute([$hid]);
                $this->db->prepare("DELETE FROM hojas_solicitud WHERE id = ?")->execute([$hid]);
            }
            foreach ($this->cleanup['os'] as $oid) {
                $this->db->prepare("DELETE FROM ordenes_servicio WHERE id = ?")->execute([$oid]);
            }
            foreach ($this->cleanup['detalles'] as $did) {
                $this->db->prepare("DELETE FROM cotizacion_detalles WHERE id = ?")->execute([$did]);
            }
            foreach ($this->cleanup['cotizaciones'] as $cid) {
                $this->db->prepare("DELETE FROM cotizaciones WHERE id = ?")->execute([$cid]);
            }
        } catch (\Throwable $e) {
        }
        $_POST = [];
        $_GET = [];
        unset($_SESSION['error'], $_SESSION['exito'], $_SESSION['usuario_permisos']);
        parent::tearDown();
    }

    private function crearLoteConDosMuestrasMismaFecha(string $fechaRotura): array {
        $idCliente = (int)$this->db->query("SELECT id FROM clientes LIMIT 1")->fetchColumn();
        if ($idCliente <= 0) {
            $this->db->exec("INSERT INTO clientes (nombre_razon_social, email) VALUES ('Cliente Test LabOps', 'labops@cycsa.test')");
            $idCliente = (int)$this->db->lastInsertId();
        }
        $idUsuario = (int)$this->db->query("SELECT id FROM usuarios LIMIT 1")->fetchColumn() ?: 1;
        $uid = substr(uniqid('', true), -6);
        $numA = random_int(8100, 8990);
        $numB = $numA + 1;
        $codA = sprintf('MC-%04d-26', $numA);
        $codB = sprintf('MC-%04d-26', $numB);

        $this->db->prepare("INSERT INTO cotizaciones (codigo, id_cliente, id_usuario_creador, nombre_proyecto, estado, subtotal, impuesto, total) VALUES (:c, :cli, :u, 'Proyecto Flujo LabOps', 'Aprobada por Cliente', 1000, 150, 1150)")
            ->execute(['c' => 'COT-LO-' . $uid, 'cli' => $idCliente, 'u' => $idUsuario]);
        $idCot = (int)$this->db->lastInsertId();
        $this->cleanup['cotizaciones'][] = $idCot;

        $this->db->prepare("INSERT INTO cotizacion_detalles (id_cotizacion, descripcion_ensayo, norma_astm, cantidad, precio_unitario, subtotal, resultados_json) VALUES (:cot, 'Resistencia a Compresión de Concreto', 'ASTM C39', 2, 500, 1000, :j)")
            ->execute([
                'cot' => $idCot,
                'j' => json_encode(['version_actual' => 1, 'filas' => []], JSON_UNESCAPED_UNICODE),
            ]);
        $idDet = (int)$this->db->lastInsertId();
        $this->cleanup['detalles'][] = $idDet;

        $this->db->prepare("INSERT INTO ordenes_servicio (codigo_os, id_cotizacion, id_cliente, nombre_proyecto, estado, fecha_emision) VALUES (:os, :cot, :cli, 'Proyecto Flujo LabOps', 'En Proceso', CURRENT_DATE)")
            ->execute(['os' => 'OS-LO-' . $uid, 'cot' => $idCot, 'cli' => $idCliente]);
        $idOs = (int)$this->db->lastInsertId();
        $this->cleanup['os'][] = $idOs;

        $this->db->prepare("INSERT INTO hojas_solicitud (id_os, id_detalle_cotizacion, numero_registro, etapa_flujo, recepcion_completa, muestras_json) VALUES (:os, :det, :reg, 'recepcion_completa', 1, :mj)")
            ->execute([
                'os' => $idOs,
                'det' => $idDet,
                'reg' => 'REG-LO-' . $uid,
                'mj' => json_encode([
                    ['nombre_muestra' => $codA, 'fecha_fabricacion' => '2026-12-01', 'edad_dias' => 7, 'fecha_ensayo' => $fechaRotura],
                    ['nombre_muestra' => $codB, 'fecha_fabricacion' => '2026-12-01', 'edad_dias' => 7, 'fecha_ensayo' => $fechaRotura],
                ], JSON_UNESCAPED_UNICODE),
            ]);
        $idHoja = (int)$this->db->lastInsertId();
        $this->cleanup['hojas'][] = $idHoja;

        $rotMod = new RoturasModelo();
        $muestras = [];
        foreach ([$codA, $codB] as $idx => $cod) {
            $this->db->prepare("INSERT INTO recepcion_muestras (id_os, id_hoja, id_detalle_cotizacion, codigo_muestra, codigo_campo, fecha_recepcion, recibido_por, estado, orden_en_lote) VALUES (:os, :h, :d, :cm, :cc, CURRENT_DATE, :rec, 'Recibida', :ord)")
                ->execute(['os' => $idOs, 'h' => $idHoja, 'd' => $idDet, 'cm' => $cod, 'cc' => 'Campo-' . ($idx + 1), 'rec' => $idUsuario, 'ord' => $idx + 1]);
            $mId = (int)$this->db->lastInsertId();
            $this->cleanup['muestras'][] = $mId;

            $this->db->prepare("INSERT INTO lotes_muestras (id_recepcion, fecha_moldeo, diseno_resistencia) VALUES (:r, '2026-12-01', '4000 PSI')")
                ->execute(['r' => $mId]);

            $this->db->prepare("INSERT INTO especimenes (muestra_id, codigo_lab, tipo, dimensiones, fecha_moldeo, estado) VALUES (:m, :c, 'cilindro_concreto', '15 x 30 cm', '2026-12-01', 'programado')")
                ->execute(['m' => $mId, 'c' => $cod]);
            $espId = (int)$this->db->lastInsertId();

            $this->db->prepare("INSERT INTO planes_rotura (muestra_id, estado, creado_por) VALUES (:m, 'activo', :u)")
                ->execute(['m' => $mId, 'u' => $idUsuario]);
            $planId = (int)$this->db->lastInsertId();

            $this->db->prepare("INSERT INTO plan_rotura_edades (plan_rotura_id, edad_dias, cantidad, fecha_programada, tolerancia_horas, estado) VALUES (:p, 7, 1, :fp, 6, 'pendiente')")
                ->execute(['p' => $planId, 'fp' => $fechaRotura]);
            $peId = (int)$this->db->lastInsertId();

            $this->db->prepare("INSERT INTO plan_rotura_asignaciones (plan_edad_id, especimen_id) VALUES (:pe, :e)")
                ->execute(['pe' => $peId, 'e' => $espId]);

            $muestras[] = [
                'muestra_id' => $mId,
                'especimen_id' => $espId,
                'plan_id' => $planId,
                'plan_edad_id' => $peId,
                'codigo' => $cod,
            ];
        }

        return [
            'id_os' => $idOs,
            'id_hoja' => $idHoja,
            'id_detalle' => $idDet,
            'muestras' => $muestras,
            'fecha_rotura' => $fechaRotura,
        ];
    }

    public function testCapturaTecnicaDeshabilitadaYRedirigidaALaboratorio(): void {
        $layout = (string)file_get_contents(dirname(__DIR__, 2) . '/app/Views/layout.php');
        $panel = (string)file_get_contents(dirname(__DIR__, 2) . '/app/Modulos/Usuarios/Controladores/PanelControlador.php');

        $this->assertStringNotContainsString('href="/Cycsa/publico/captura-tecnica"', $layout);
        $this->assertStringNotContainsString("'key' => 'captura_tecnica'", $panel);

        $ctCtrl = new CapturaTecnicaControlador();
        $respIdx = new RespuestaStubFlujoLabOps();
        $ctCtrl->index(new Peticion(), $respIdx);
        $this->assertSame('/Cycsa/publico/laboratorio?tab=programadas', $respIdx->url);

        $_GET = ['id_hoja' => 55, 'id_detalle' => 88];
        $respLlenar = new RespuestaStubFlujoLabOps();
        $ctCtrl->llenar(new Peticion(), $respLlenar);
        $this->assertSame('/Cycsa/publico/laboratorio/detalle-lote?id_hoja=55&id_detalle=88', $respLlenar->url);
    }

    public function testVistasLaboratorioYOperacionesReflejanNuevoFlujo(): void {
        $labDash = (string)file_get_contents(dirname(__DIR__, 2) . '/app/Modulos/Operaciones/Vistas/laboratorio_dashboard.php');
        $labLote = (string)file_get_contents(dirname(__DIR__, 2) . '/app/Modulos/Operaciones/Vistas/laboratorio_lote.php');
        $opBandeja = (string)file_get_contents(dirname(__DIR__, 2) . '/app/Modulos/Operaciones/Vistas/parciales/bandeja_revision_operaciones.php');

        $this->assertStringContainsString('data-group-mode="fecha"', $labDash);
        $this->assertStringContainsString('RT-FM-60 del Día', $labDash);
        $this->assertStringContainsString('3. Devueltas para Re-ensayo', $labDash);

        $this->assertStringContainsString('Emitir Informe Consolidado (Enviar a Operaciones)', $labLote);
        $this->assertStringContainsString('Devuelta · Re-ensayar', $labLote);

        $this->assertStringContainsString('Informes de Laboratorio', $opBandeja);
        $this->assertStringContainsString('/operaciones/aprobar-informe-laboratorio', $opBandeja);
        $this->assertStringContainsString('/operaciones/devolver-informe-laboratorio', $opBandeja);
        $this->assertStringContainsString('Laboratorio (Re-ensayo obligatorio de muestra)', $opBandeja);
        $this->assertStringNotContainsString('Próximos a Ensayar (Lotes FM-60)', $opBandeja);
    }

    public function testCicloCompletoEnsayoConjuntoEmisionConsolidadoDevolucionReensayoYAprobacion(): void {
        $fechaHoy = date('Y-m-d');
        $fx = $this->crearLoteConDosMuestrasMismaFecha($fechaHoy);
        $m1 = $fx['muestras'][0];
        $m2 = $fx['muestras'][1];

        $labCtrl = new LaboratorioControlador();
        $opCtrl = new OperacionesControlador();
        $rotMod = new RoturasModelo();

        // 1. Ensayar ambas muestras juntas en Laboratorio (mismo día) mediante registrarRoturasLote
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'formato_respuesta' => 'json',
            'id_hoja' => $fx['id_hoja'],
            'roturas' => [
                [
                    'especimen_id' => $m1['especimen_id'],
                    'plan_edad_id' => $m1['plan_edad_id'],
                    'edad_dias' => 7,
                    'diametro_1' => 15.0,
                    'diametro_2' => 15.0,
                    'largo_1' => 30.0,
                    'largo_2' => 30.0,
                    'masa_kg' => 12.6,
                    'fecha_real' => $fechaHoy . ' 09:00:00',
                    'carga' => 95000,
                    'tipo_falla' => 'Tipo 1 (Cono bien formado)',
                ],
                [
                    'especimen_id' => $m2['especimen_id'],
                    'plan_edad_id' => $m2['plan_edad_id'],
                    'edad_dias' => 7,
                    'diametro_1' => 15.0,
                    'diametro_2' => 15.0,
                    'largo_1' => 30.0,
                    'largo_2' => 30.0,
                    'masa_kg' => 12.7,
                    'fecha_real' => $fechaHoy . ' 09:05:00',
                    'carga' => 98000,
                    'tipo_falla' => 'Tipo 1 (Cono bien formado)',
                ],
            ],
        ];
        $respBatch = new RespuestaStubFlujoLabOps();
        $labCtrl->registrarRoturasLote(new Peticion(), $respBatch);
        $this->assertSame('success', $respBatch->json['status'] ?? null);
        $this->assertSame(2, (int)($respBatch->json['exitosas'] ?? 0));

        // 2. Emitir Informe Consolidado del lote desde Laboratorio (SIN aprobación previa de Captura Técnica)
        unset($_SERVER['HTTP_X_REQUESTED_WITH']);
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'id_hoja' => $fx['id_hoja'],
            'id_detalle' => $fx['id_detalle'],
        ];
        $respCons = new RespuestaStubFlujoLabOps();
        $labCtrl->generarInformeConsolidadoLote(new Peticion(), $respCons);
        $this->assertEmpty($_SESSION['error'] ?? null, 'No debe bloquear la emisión consolidada: ' . (string)($_SESSION['error'] ?? ''));

        // 3. Verificar que Operaciones ahora ve el informe consolidado en su bandeja de revisión
        $enRevisionOp = $rotMod->obtenerInformesParaRevisionOperaciones('en_revision');
        $infConsRow = null;
        foreach ($enRevisionOp as $rowInf) {
            if ((int)$rowInf['id_hoja'] === $fx['id_hoja'] && $rowInf['tipo'] === 'consolidado') {
                $infConsRow = $rowInf;
                break;
            }
        }
        $this->assertNotNull($infConsRow, 'El informe consolidado emitido en Laboratorio debe aparecer en revisión de Operaciones.');
        $this->assertSame('Consolidado', $infConsRow['etiqueta_tipo']);
        $informeIdV1 = (int)$infConsRow['id'];
        $this->cleanup['informes'][] = $informeIdV1;

        // 4. Operaciones devuelve SOLO la muestra 1 (M1) a Laboratorio para re-ensayo obligatorio
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'informe_id' => $informeIdV1,
            'id_hoja' => $fx['id_hoja'],
            'destino_devolucion' => 'laboratorio',
            'muestra_ids' => [$m1['muestra_id']],
            'motivo_devolucion' => 'Revisar carga y repetir ensayo de la primera probeta.',
            'redirect_to' => '/Cycsa/publico/operaciones?vista=devueltas',
        ];
        $respDev = new RespuestaStubFlujoLabOps();
        $opCtrl->devolverInformeLaboratorio(new Peticion(), $respDev);
        $this->assertEmpty($_SESSION['error'] ?? null, 'Error al devolver a Laboratorio: ' . (string)($_SESSION['error'] ?? ''));

        // Verificar que M1 fue reabierta a 'programado', M2 sigue 'ensayado', e informe v1 quedó 'devuelto'
        $estInfV1 = (string)$this->db->query("SELECT estado FROM informes_rotura WHERE id = {$informeIdV1}")->fetchColumn();
        $estEsp1 = (string)$this->db->query("SELECT estado FROM especimenes WHERE id = {$m1['especimen_id']}")->fetchColumn();
        $estEsp2 = (string)$this->db->query("SELECT estado FROM especimenes WHERE id = {$m2['especimen_id']}")->fetchColumn();
        $this->assertSame('devuelto', $estInfV1);
        $this->assertSame('programado', $estEsp1, 'La muestra devuelta a Laboratorio debe volver a estado programado para re-ensayo.');
        $this->assertSame('ensayado', $estEsp2, 'La muestra NO devuelta debe permanecer ensayada.');

        // Verificar que Laboratorio ve la devolución pendiente de re-ensayo
        $devLab = $rotMod->obtenerInformesDevueltosParaLaboratorio($fx['id_hoja']);
        $this->assertNotEmpty($devLab);
        $this->assertTrue($devLab[0]['requiere_reensayo']);
        $this->assertSame([$m1['muestra_id']], $devLab[0]['muestra_ids_devueltas']);

        // 5. Laboratorio vuelve a ensayar M1 con carga corregida (102,000 lb)
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'formato_respuesta' => 'json',
            'id_hoja' => $fx['id_hoja'],
            'muestra_id' => $m1['muestra_id'],
            'especimen_id' => $m1['especimen_id'],
            'plan_edad_id' => $m1['plan_edad_id'],
            'edad_dias' => 7,
            'diametro_1' => 15.0,
            'diametro_2' => 15.0,
            'largo_1' => 30.0,
            'largo_2' => 30.0,
            'masa_kg' => 12.6,
            'fecha_real' => $fechaHoy . ' 11:30:00',
            'carga' => 102000,
            'tipo_falla' => 'Tipo 1 (Cono bien formado)',
        ];
        $respRe = new RespuestaStubFlujoLabOps();
        $labCtrl->registrarRotura(new Peticion(), $respRe);
        $this->assertSame('success', $respRe->json['status'] ?? null);

        // Confirmar que obtenerDetalleMuestraAnonima() devuelve 1 espécimen sin duplicar y con la carga nueva
        $detM1 = $rotMod->obtenerDetalleMuestraAnonima($m1['muestra_id']);
        $this->assertCount(1, $detM1['especimenes']);
        $this->assertSame('ensayado', $detM1['especimenes'][0]['estado']);
        $this->assertEquals(102000.0, (float)$detM1['especimenes'][0]['carga']);

        // 6. Laboratorio emite el nuevo Informe Consolidado v2 y Operaciones lo aprueba
        unset($_SERVER['HTTP_X_REQUESTED_WITH'], $_SESSION['error'], $_SESSION['exito']);
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'id_hoja' => $fx['id_hoja'],
            'id_detalle' => $fx['id_detalle'],
        ];
        $respCons2 = new RespuestaStubFlujoLabOps();
        $labCtrl->generarInformeConsolidadoLote(new Peticion(), $respCons2);
        $this->assertEmpty($_SESSION['error'] ?? null);

        $enRevV2 = $rotMod->obtenerInformesParaRevisionOperaciones('en_revision');
        $infV2 = null;
        foreach ($enRevV2 as $r2) {
            if ((int)$r2['id_hoja'] === $fx['id_hoja'] && (int)$r2['version'] === 2) {
                $infV2 = $r2;
                break;
            }
        }
        $this->assertNotNull($infV2, 'El nuevo consolidado v2 debe aparecer en revisión de Operaciones.');
        $informeIdV2 = (int)$infV2['id'];
        $this->cleanup['informes'][] = $informeIdV2;

        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'informe_id' => $informeIdV2,
            'redirect_to' => '/Cycsa/publico/operaciones?vista=revisiones',
        ];
        $respApr = new RespuestaStubFlujoLabOps();
        $opCtrl->aprobarInformeLaboratorio(new Peticion(), $respApr);
        $this->assertEmpty($_SESSION['error'] ?? null);

        $estInfV2 = (string)$this->db->query("SELECT estado FROM informes_rotura WHERE id = {$informeIdV2}")->fetchColumn();
        $this->assertSame('aprobado', $estInfV2);
    }
}
