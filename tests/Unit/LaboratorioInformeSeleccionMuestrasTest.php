<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Cycsa\Nucleo\Conexion;
use Cycsa\Nucleo\Peticion;
use Cycsa\Nucleo\Respuesta;
use Cycsa\Modulos\Operaciones\Modelos\RoturasModelo;
use Cycsa\Modulos\Operaciones\Controladores\LaboratorioControlador;
use PDO;

require_once dirname(__DIR__, 2) . '/app/Helpers/funciones.php';
require_once dirname(__DIR__, 2) . '/database/migrations/031_lab_lotes_y_replicas_sync.php';
require_once dirname(__DIR__, 2) . '/database/migrations/046_informes_rotura_seleccion_muestras.php';

class LaboratorioInformeSeleccionMuestrasTest extends TestCase
{
    private PDO $db;
    private array $idsCreados = [
        'recepcion_muestras' => [],
        'hojas_solicitud' => [],
        'ordenes_servicio' => [],
        'cotizacion_detalles' => [],
        'cotizaciones' => [],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        $_SESSION = [
            'usuario_id' => 1,
            'usuario_rol' => 1,
            'usuario_nombre' => 'Admin Test',
            'csrf_token' => 'test_csrf_sel_123',
        ];
        $_POST = [];
        $_GET = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/Cycsa/publico/laboratorio/detalle-lote';
        unset($_SERVER['HTTP_X_REQUESTED_WITH'], $_SERVER['HTTP_ACCEPT']);

        $this->db = Conexion::obtenerInstancia();
        ejecutarMigracion031($this->db);
        ejecutarMigracion046($this->db);
    }

    protected function tearDown(): void
    {
        $_POST = [];
        $_GET = [];
        unset($_SESSION['error'], $_SESSION['exito'], $_SERVER['HTTP_X_REQUESTED_WITH'], $_SERVER['HTTP_ACCEPT']);

        foreach ($this->idsCreados['recepcion_muestras'] as $rmId) {
            $this->db->prepare("DELETE FROM informes_rotura WHERE muestra_id = ?")->execute([$rmId]);
            $this->db->prepare("DELETE FROM roturas WHERE especimen_id IN (SELECT id FROM especimenes WHERE muestra_id = ?)")->execute([$rmId]);
            $this->db->prepare("DELETE FROM plan_rotura_asignaciones WHERE especimen_id IN (SELECT id FROM especimenes WHERE muestra_id = ?)")->execute([$rmId]);
            $this->db->prepare("DELETE FROM plan_rotura_edades WHERE plan_rotura_id IN (SELECT id FROM planes_rotura WHERE muestra_id = ?)")->execute([$rmId]);
            $this->db->prepare("DELETE FROM planes_rotura WHERE muestra_id = ?")->execute([$rmId]);
            $this->db->prepare("DELETE FROM especimenes WHERE muestra_id = ?")->execute([$rmId]);
            $this->db->prepare("DELETE FROM ensayo_edades WHERE id_lote IN (SELECT id FROM lotes_muestras WHERE id_recepcion = ?)")->execute([$rmId]);
            $this->db->prepare("DELETE FROM lotes_muestras WHERE id_recepcion = ?")->execute([$rmId]);
        }
        foreach ($this->idsCreados['hojas_solicitud'] as $idHoja) {
            $this->db->prepare("DELETE FROM recepcion_muestras WHERE id_hoja = ?")->execute([$idHoja]);
            $this->db->prepare("DELETE FROM hojas_solicitud_detalles WHERE id_hoja_solicitud = ?")->execute([$idHoja]);
            $this->db->prepare("DELETE FROM hojas_solicitud WHERE id = ?")->execute([$idHoja]);
        }
        foreach ($this->idsCreados['ordenes_servicio'] as $idOs) {
            $this->db->prepare("DELETE FROM recepcion_muestras WHERE id_os = ?")->execute([$idOs]);
            $this->db->prepare("DELETE FROM ordenes_servicio WHERE id = ?")->execute([$idOs]);
        }
        foreach ($this->idsCreados['cotizacion_detalles'] as $idDet) {
            $this->db->prepare("DELETE FROM cotizacion_detalles WHERE id = ?")->execute([$idDet]);
        }
        foreach ($this->idsCreados['cotizaciones'] as $idCot) {
            $this->db->prepare("DELETE FROM cotizaciones WHERE id = ?")->execute([$idCot]);
        }
        parent::tearDown();
    }

    /**
     * Crea un lote con 5 muestras numeradas MC-9501-26 .. MC-9505-26 + 1 réplica -CR opcional.
     * Las primeras 4 quedan ensayadas (rotura registrada) y la 5ta queda pendiente.
     */
    private function crearLoteConMuestras(int $baseNum = 9501): array
    {
        $idCliente = (int)($this->db->query("SELECT id FROM clientes ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 1);
        $idUsuario = (int)($this->db->query("SELECT id FROM usuarios ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 1);
        $idProd = (int)($this->db->query("SELECT id FROM productos WHERE norma_astm LIKE '%C39%' OR nombre_comercial LIKE '%Compresi%' ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 2);
        $plantillaId = (int)($this->db->query("SELECT id FROM plantillas WHERE (norma LIKE '%C39%' OR nombre LIKE '%Compresi%') AND id != 21 ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 1);
        $plantillaVerId = (int)($this->db->query("SELECT id FROM plantilla_versiones WHERE plantilla_id = {$plantillaId} ORDER BY id DESC LIMIT 1")->fetchColumn() ?: 1);

        $uniq = uniqid('SEL_');
        $this->db->prepare("
            INSERT INTO cotizaciones (codigo, id_cliente, id_usuario_creador, atencion_a, nombre_proyecto, condicion_pago, estado, subtotal, total, fecha_creacion)
            VALUES (?, ?, ?, 'Ing. Seleccion', 'Proyecto Seleccion Lab', 'Contado', 'Aprobada por Cliente', 500, 500, NOW())
        ")->execute(['COT-' . $uniq, $idCliente, $idUsuario]);
        $idCot = (int)$this->db->lastInsertId();
        $this->idsCreados['cotizaciones'][] = $idCot;

        $this->db->prepare("
            INSERT INTO cotizacion_detalles (id_cotizacion, id_producto, descripcion_ensayo, codigo_servicio, norma_astm, cantidad, precio_unitario, subtotal)
            VALUES (?, ?, 'Resistencia a Compresión de Cilindros ASTM C39', 'CYCSA-RT-FM-22 A', 'ASTM C39', 5, 100, 500)
        ")->execute([$idCot, $idProd]);
        $idDet = (int)$this->db->lastInsertId();
        $this->idsCreados['cotizacion_detalles'][] = $idDet;

        $this->db->prepare("
            INSERT INTO ordenes_servicio (codigo_os, id_cotizacion, id_cliente, fecha_emision, estado, requiere_muestreo)
            VALUES (?, ?, ?, CURDATE(), 'En Proceso', 1)
        ")->execute(['OS-' . $uniq, $idCot, $idCliente]);
        $idOs = (int)$this->db->lastInsertId();
        $this->idsCreados['ordenes_servicio'][] = $idOs;

        $this->db->prepare("
            INSERT INTO hojas_solicitud (id_os, id_detalle_cotizacion, id_producto, codigo_documento, numero_registro, naturaleza_muestra, muestras_json, fecha_hora_toma_muestra, recepcion_completa, etapa_flujo)
            VALUES (?, ?, ?, ?, 'REG-SEL-01', 'Concreto Hidráulico', '[]', NOW(), 1, 'en_ejecucion')
        ")->execute([$idOs, $idDet, $idProd, 'HS-' . $uniq]);
        $idHoja = (int)$this->db->lastInsertId();
        $this->idsCreados['hojas_solicitud'][] = $idHoja;

        $muestras = [];
        $filasJson = [];
        $fechaMoldeo = date('Y-m-d', strtotime('-7 days'));
        $fechaEnsayo = date('Y-m-d');

        for ($i = 0; $i < 5; $i++) {
            $num = $baseNum + $i;
            $cod = sprintf('MC-%04d-26', $num);
            $ensayada = ($i < 4); // 0,1,2,3 ensayadas; 4 pendiente

            $this->db->prepare("
                INSERT INTO recepcion_muestras (id_os, id_hoja, id_detalle_cotizacion, correlativo_anual, anio, tipo_muestra, codigo_muestra, codigo_campo, plantilla_id, plantilla_version_id, fecha_recepcion, recibido_por, estado, orden_en_lote, is_qa_qc)
                VALUES (?, ?, ?, ?, 2026, 'Campo', ?, ?, ?, ?, NOW(), ?, 'En Laboratorio', ?, 0)
            ")->execute([$idOs, $idHoja, $idDet, $num, $cod, 'Cilindro ' . ($i + 1), $plantillaId, $plantillaVerId, $idUsuario, $i + 1]);
            $mId = (int)$this->db->lastInsertId();
            $this->idsCreados['recepcion_muestras'][] = $mId;

            $this->db->prepare("
                INSERT INTO lotes_muestras (id_recepcion, nombre_lote, fecha_moldeo, diseno_resistencia, temperatura_c)
                VALUES (?, ?, ?, '3000 psi', 28.5)
            ")->execute([$mId, 'Colado #' . ($i + 1), $fechaMoldeo]);

            $this->db->prepare("
                INSERT INTO planes_rotura (muestra_id, plantilla_version_id, estado, creado_por)
                VALUES (?, ?, ?, ?)
            ")->execute([$mId, $plantillaVerId, $ensayada ? 'cerrado' : 'activo', $idUsuario]);
            $planId = (int)$this->db->lastInsertId();

            $this->db->prepare("
                INSERT INTO plan_rotura_edades (plan_rotura_id, edad_dias, cantidad, fecha_programada, tolerancia_horas, estado)
                VALUES (?, 7, 1, ?, 6.00, ?)
            ")->execute([$planId, $fechaEnsayo, $ensayada ? 'completado' : 'pendiente']);
            $planEdadId = (int)$this->db->lastInsertId();

            $this->db->prepare("
                INSERT INTO especimenes (muestra_id, codigo_lab, dimensiones, fecha_moldeo, estado)
                VALUES (?, ?, '4x8 in', ?, ?)
            ")->execute([$mId, $cod, $fechaMoldeo, $ensayada ? 'ensayado' : 'programado']);
            $espId = (int)$this->db->lastInsertId();

            $this->db->prepare("
                INSERT INTO plan_rotura_asignaciones (plan_edad_id, especimen_id)
                VALUES (?, ?)
            ")->execute([$planEdadId, $espId]);

            if ($ensayada) {
                $carga = 44000 + ($i * 500);
                $area = 12.566;
                $psi = round(($carga / $area) / 10) * 10;
                $kgcm2 = round($psi / 14.2029, 0);
                $this->db->prepare("
                    INSERT INTO roturas (especimen_id, plan_edad_id, fecha_real, edad_calculada, carga, area, peso_volumetrico, esfuerzo_psi, esfuerzo_kgcm2, porcentaje_fc, tipo_falla, tecnico_id)
                    VALUES (?, ?, NOW(), 7, ?, ?, 2380, ?, ?, 110, 'Tipo 1 (Cono bien formado)', ?)
                ")->execute([$espId, $planEdadId, $carga, $area, $psi, $kgcm2, $idUsuario]);

                $filasJson[] = [
                    'Código laboratorio' => $cod,
                    'Nombre muestra' => 'Colado #' . ($i + 1),
                    'Área (in²)' => $area,
                    'Carga (lb)' => $carga,
                    'R. Compresión (lb/in²)' => $psi,
                    'R. Compresión (kg/cm²)' => $kgcm2,
                    'Fecha de Fabricación' => $fechaMoldeo,
                    'Fecha de Ensayo' => $fechaEnsayo,
                    'Edad (Días)' => 7,
                ];
            } else {
                $filasJson[] = [
                    'Código laboratorio' => $cod,
                    'Nombre muestra' => 'Colado #' . ($i + 1),
                    'Área (in²)' => '',
                    'Carga (lb)' => '',
                    'R. Compresión (lb/in²)' => '',
                    'R. Compresión (kg/cm²)' => '',
                    'Fecha de Fabricación' => $fechaMoldeo,
                    'Fecha de Ensayo' => '',
                    'Edad (Días)' => 7,
                ];
            }

            $muestras[$i] = [
                'id' => $mId,
                'codigo' => $cod,
                'ensayada' => $ensayada,
            ];
        }

        // Agregar réplica -CR (ensayada) para validar bloqueo de inclusión en informe público
        $codReplica = sprintf('MC-%04d-26-CR', $baseNum);
        $this->db->prepare("
            INSERT INTO recepcion_muestras (id_os, id_hoja, id_detalle_cotizacion, correlativo_anual, anio, tipo_muestra, codigo_muestra, codigo_campo, plantilla_id, plantilla_version_id, fecha_recepcion, recibido_por, estado, orden_en_lote, is_qa_qc, replica_codigo)
            VALUES (?, ?, ?, ?, 2026, 'Campo', ?, 'Replica CR', ?, ?, NOW(), ?, 'En Laboratorio', 6, 1, '-CR')
        ")->execute([$idOs, $idHoja, $idDet, $baseNum + 90, $codReplica, $plantillaId, $plantillaVerId, $idUsuario]);
        $repId = (int)$this->db->lastInsertId();
        $this->idsCreados['recepcion_muestras'][] = $repId;

        $this->db->prepare("UPDATE cotizacion_detalles SET resultados_json = ? WHERE id = ?")
            ->execute([json_encode(['filas' => $filasJson, 'metadatos' => []], JSON_UNESCAPED_UNICODE), $idDet]);

        return [
            'id_os' => $idOs,
            'id_hoja' => $idHoja,
            'id_detalle' => $idDet,
            'id_usuario' => $idUsuario,
            'muestras' => $muestras,
            'replica_id' => $repId,
            'replica_codigo' => $codReplica,
        ];
    }

    public function testSeleccionNoConsecutivaGeneraCodigoConComasYFiltraInforme(): void
    {
        $fx = $this->crearLoteConMuestras(9501);
        $roturasMod = new RoturasModelo($this->db);

        // Seleccionar muestras salteadas: MC-9501-26 y MC-9503-26 y MC-9504-26 (saltando MC-9502-26)
        $selIds = [$fx['muestras'][0]['id'], $fx['muestras'][2]['id'], $fx['muestras'][3]['id']];
        $res = $roturasMod->generarInformeSeleccionMuestras($fx['id_hoja'], $selIds, $fx['id_usuario']);

        $this->assertTrue($res['exito'], $res['mensaje'] ?? '');
        $this->assertSame('no_consecutivo', $res['modo_secuencia']);
        $this->assertSame('CYCSA-INF-MC-9501, 9503, 9504-26', $res['numero']);
        $this->assertSame($selIds, $res['muestra_ids']);

        // Verificar que verInforme(?id=X) muestre el código con comas y SOLO las 3 muestras seleccionadas
        $_GET = ['id' => (int)$res['informe_id']];
        $ctrl = new LaboratorioControlador();
        $peticion = new Peticion();
        $respuesta = new Respuesta();

        ob_start();
        $ctrl->verInforme($peticion, $respuesta);
        $html = (string)ob_get_clean();

        $this->assertStringContainsString('CYCSA-INF-MC-9501, 9503, 9504-26', $html);
        $this->assertStringContainsString('MC-9501-26', $html);
        $this->assertStringContainsString('MC-9503-26', $html);
        $this->assertStringContainsString('MC-9504-26', $html);
        $this->assertStringNotContainsString('MC-9502-26', $html, 'La muestra saltada no debe aparecer en el informe');
        $this->assertStringNotContainsString('MC-9505-26', $html, 'La muestra pendiente no debe aparecer en el informe');
        $this->assertStringContainsString('informe_id=' . (int)$res['informe_id'], $html);
    }

    public function testSeleccionConsecutivaGeneraCodigoConRangoGuion(): void
    {
        $fx = $this->crearLoteConMuestras(9521);
        $roturasMod = new RoturasModelo($this->db);

        // Seleccionar muestras consecutivas: MC-9521-26, MC-9522-26, MC-9523-26
        $selIds = [$fx['muestras'][0]['id'], $fx['muestras'][1]['id'], $fx['muestras'][2]['id']];
        $res = $roturasMod->generarInformeSeleccionMuestras($fx['id_hoja'], $selIds, $fx['id_usuario']);

        $this->assertTrue($res['exito'], $res['mensaje'] ?? '');
        $this->assertSame('consecutivo', $res['modo_secuencia']);
        $this->assertSame('CYCSA-INF-MC-9521-9523-26', $res['numero']);
    }

    public function testRechazaMuestrasSinResultadosYReplicasCr(): void
    {
        $fx = $this->crearLoteConMuestras(9541);
        $roturasMod = new RoturasModelo($this->db);

        // Intentar incluir la 5ta muestra que aún no tiene resultados
        $resPend = $roturasMod->generarInformeSeleccionMuestras(
            $fx['id_hoja'],
            [$fx['muestras'][0]['id'], $fx['muestras'][4]['id']],
            $fx['id_usuario']
        );
        $this->assertFalse($resPend['exito']);
        $this->assertStringContainsString('MC-9545-26', $resPend['mensaje']);

        // Intentar incluir la réplica interna -CR
        $resRep = $roturasMod->generarInformeSeleccionMuestras(
            $fx['id_hoja'],
            [$fx['muestras'][0]['id'], $fx['replica_id']],
            $fx['id_usuario']
        );
        $this->assertFalse($resRep['exito']);
        $this->assertStringContainsString('-CR', $resRep['mensaje']);
    }

    public function testVistaPreviaQueryMuestraIdsYReemisionDeSeleccionNoConsecutiva(): void
    {
        $fx = $this->crearLoteConMuestras(9561);
        $roturasMod = new RoturasModelo($this->db);

        // 1. Vista previa directa por ?id_hoja=X&muestra_ids=id1,id4 (salteadas: 9561 y 9564)
        $selIds = [$fx['muestras'][0]['id'], $fx['muestras'][3]['id']];
        $_GET = [
            'id_hoja' => $fx['id_hoja'],
            'muestra_ids' => implode(',', $selIds),
        ];
        $ctrl = new LaboratorioControlador();
        ob_start();
        $ctrl->verInforme(new Peticion(), new Respuesta());
        $htmlPreview = (string)ob_get_clean();

        $this->assertStringContainsString('CYCSA-INF-MC-9561, 9564-26', $htmlPreview);
        $this->assertStringContainsString('MC-9561-26', $htmlPreview);
        $this->assertStringContainsString('MC-9564-26', $htmlPreview);
        $this->assertStringNotContainsString('MC-9562-26', $htmlPreview);
        $this->assertStringNotContainsString('MC-9563-26', $htmlPreview);

        // 2. Emitir, aprobar y reemitir: debe conservar muestras_ids_json y anexar sufijo -1
        $resEmit = $roturasMod->generarInformeSeleccionMuestras($fx['id_hoja'], $selIds, $fx['id_usuario']);
        $this->assertTrue($resEmit['exito']);
        $this->assertSame('CYCSA-INF-MC-9561, 9564-26', $resEmit['numero']);

        $resAprob = $roturasMod->procesarRevisionInforme((int)$resEmit['informe_id'], 'aprobado', null, $fx['id_usuario'], 1);
        $this->assertTrue($resAprob['exito']);

        $resReem = $roturasMod->reemitirInforme((int)$resEmit['informe_id'], 'Corrección de encabezado solicitada por cliente', $fx['id_usuario']);
        $this->assertTrue($resReem['exito'], $resReem['mensaje'] ?? '');
        $this->assertSame('CYCSA-INF-MC-9561, 9564-26-1', $resReem['nuevo_numero']);
        $this->assertSame(2, $resReem['nueva_version']);

        $stmtCheck = $this->db->prepare("SELECT muestras_ids_json FROM informes_rotura WHERE id = ?");
        $stmtCheck->execute([(int)$resReem['nuevo_informe_id']]);
        $this->assertSame(json_encode($selIds), $stmtCheck->fetchColumn());
    }

    public function testControladorGenerarInformeSeleccionPostAjaxYDetalleLoteUi(): void
    {
        $fx = $this->crearLoteConMuestras(9581);

        // 1. Verificar POST AJAX a generarInformeSeleccion con muestras salteadas (9581 y 9583)
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        $_POST = [
            'csrf_token' => 'test_csrf_sel_123',
            'id_hoja' => $fx['id_hoja'],
            'muestra_ids' => [$fx['muestras'][0]['id'], $fx['muestras'][2]['id']],
        ];

        $capturador = new class extends Respuesta {
            public array $jsonPayload = [];
            public int $jsonStatus = 0;
            public function enviarJson($datos, int $codigoHttp = 200): void {
                $this->jsonPayload = is_array($datos) ? $datos : [];
                $this->jsonStatus = $codigoHttp;
            }
            public function redirigir(string $url, int $codigoHttp = 302): void {
            }
        };

        $ctrl = new LaboratorioControlador();
        $ctrl->generarInformeSeleccion(new Peticion(), $capturador);

        $this->assertSame(200, $capturador->jsonStatus);
        $this->assertSame('success', $capturador->jsonPayload['status'] ?? '');
        $this->assertSame('CYCSA-INF-MC-9581, 9583-26', $capturador->jsonPayload['numero'] ?? '');
        $this->assertSame('no_consecutivo', $capturador->jsonPayload['modo_secuencia'] ?? '');

        // 2. Verificar que la vista detalleLote renderice la barra de selección y el informe recién creado
        $_SERVER['REQUEST_METHOD'] = 'GET';
        unset($_SERVER['HTTP_X_REQUESTED_WITH']);
        $_POST = [];
        $_GET = ['id_hoja' => $fx['id_hoja']];

        ob_start();
        $ctrl->detalleLote(new Peticion(), new Respuesta());
        $htmlLote = (string)ob_get_clean();

        $this->assertStringContainsString('barraSeleccionInforme', $htmlLote);
        $this->assertStringContainsString('Emitir Informe de Seleccionadas', $htmlLote);
        $this->assertStringContainsString('chk-muestra-informe', $htmlLote);
        $this->assertStringContainsString('CYCSA-INF-MC-9581, 9583-26', $htmlLote);
        $this->assertStringContainsString('No consecutivo', $htmlLote);
    }
}
