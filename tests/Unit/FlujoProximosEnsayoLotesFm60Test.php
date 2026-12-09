<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Cycsa\Nucleo\Conexion;
use Cycsa\Nucleo\Peticion;
use Cycsa\Nucleo\Respuesta;
use Cycsa\Modulos\HojasServicio\Controladores\HojasServicioControlador;
use Cycsa\Modulos\Operaciones\Controladores\LaboratorioControlador;
use Cycsa\Modulos\Operaciones\Servicios\LotesProximosEnsayoServicio;
use Cycsa\Modulos\OrdenesServicio\Modelos\OrdenServicioModelo;
use PDO;

class FlujoProximosEnsayoLotesFm60Test extends TestCase {

    private PDO $db;
    private int $idCliente = 0;
    private int $idCotizacion = 0;
    private int $idOS = 0;
    private int $idDet = 0;
    private int $idProd = 0;
    private array $hojasCreadas = [];
    private array $secuenciasPrevias = [];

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
        $_SESSION['usuario_nombre'] = 'Supervisor Lotes Test';
        $_SESSION['usuario_rol'] = 1;
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['permisos'] = [
            'hojas_servicio' => ['ver' => 1, 'crear_editar' => 1, 'aprobar' => 1],
            'ordenes_servicio' => ['ver' => 1, 'crear_editar' => 1, 'aprobar' => 1],
            'recepcion' => ['ver' => 1, 'crear_editar' => 1, 'aprobar' => 1],
            'operaciones' => ['ver' => 1, 'crear_editar' => 1, 'aprobar' => 1],
            'laboratorio' => ['ver' => 1, 'crear_editar' => 1, 'aprobar' => 1],
        ];
        unset($_SESSION['usuario_permisos'], $_SESSION['exito'], $_SESSION['error']);

        $idCli = (int)$this->db->query("SELECT id FROM clientes LIMIT 1")->fetchColumn();
        if ($idCli <= 0) {
            $this->db->exec("INSERT INTO clientes (nombre_razon_social, numero_ruc, email, telefono) VALUES ('Cliente Lotes FM60', 'J0310000009988', 'lotes@test.com', '22229988')");
            $idCli = (int)$this->db->lastInsertId();
        }
        $this->idCliente = $idCli;

        $idUser = (int)$this->db->query("SELECT id FROM usuarios LIMIT 1")->fetchColumn();
        if ($idUser <= 0) {
            $this->db->exec("INSERT INTO usuarios (nombre, email, password, rol_id, activo) VALUES ('Tester Lotes', 'tester_lotes@test.com', '123456', 1, 1)");
            $idUser = (int)$this->db->lastInsertId();
        }

        // Producto de concreto (no compactación)
        $stmtProd = $this->db->query("
            SELECT id FROM productos
            WHERE LOWER(COALESCE(ensayo_servicio, nombre_comercial, '')) LIKE '%compres%'
              AND LOWER(COALESCE(ensayo_servicio, nombre_comercial, '')) NOT LIKE '%compact%'
            ORDER BY id ASC LIMIT 1
        ");
        $this->idProd = (int)$stmtProd->fetchColumn();
        if ($this->idProd <= 0) {
            $this->idProd = (int)$this->db->query("SELECT id FROM productos ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 1;
        }

        $this->db->prepare("INSERT INTO cotizaciones (codigo, id_cliente, id_usuario_creador, atencion_a, nombre_proyecto, condicion_pago, estado, subtotal, total) VALUES (:code, :cli, :usr, 'Ing. Obra', 'Proyecto 16 Muestras Lotes FM60', 'Contado', 'Aprobada por Cliente', 1600, 1840)")
            ->execute(['code' => 'COT-LFM60-' . uniqid(), 'cli' => $this->idCliente, 'usr' => $idUser]);
        $this->idCotizacion = (int)$this->db->lastInsertId();

        $this->db->prepare("INSERT INTO cotizacion_detalles (id_cotizacion, id_producto, descripcion_ensayo, codigo_servicio, cantidad, precio_unitario, subtotal) VALUES (:cot, :prod, 'Resistencia a Compresión de Cilindros de Concreto', 'CON-C39', 16, 100, 1600)")
            ->execute(['cot' => $this->idCotizacion, 'prod' => $this->idProd]);
        $this->idDet = (int)$this->db->lastInsertId();

        $osMod = new OrdenServicioModelo();
        $this->idOS = $osMod->crear([
            'codigo_os' => 'OS-LFM60-' . uniqid(),
            'id_cotizacion' => $this->idCotizacion,
            'id_cliente' => $this->idCliente,
            'atencion_a' => 'Ing. Obra',
            'nombre_proyecto' => 'Proyecto 16 Muestras Lotes FM60',
            'forma_pago' => 'Contado',
            'tipo_contrato' => 'Puntual',
            'es_multimes' => 0,
            'estado' => 'Aprobada',
        ]);
    }

    protected function tearDown(): void {
        $_GET = [];
        $_POST = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        unset($_SERVER['HTTP_X_REQUESTED_WITH'], $_SERVER['HTTP_ACCEPT']);

        foreach ($this->hojasCreadas as $idH) {
            try {
                $idsRm = $this->db->query("SELECT id FROM recepcion_muestras WHERE id_hoja = " . (int)$idH)->fetchAll(PDO::FETCH_COLUMN);
                if (!empty($idsRm)) {
                    $inRm = implode(',', array_map('intval', $idsRm));
                    $this->db->exec("DELETE pra FROM plan_rotura_asignaciones pra JOIN especimenes e ON pra.especimen_id = e.id WHERE e.muestra_id IN ({$inRm})");
                    $this->db->exec("DELETE pre FROM plan_rotura_edades pre JOIN planes_rotura pr ON pre.plan_rotura_id = pr.id WHERE pr.muestra_id IN ({$inRm})");
                    $this->db->exec("DELETE FROM planes_rotura WHERE muestra_id IN ({$inRm})");
                    $this->db->exec("DELETE FROM especimenes WHERE muestra_id IN ({$inRm})");
                    $this->db->exec("DELETE FROM lotes_muestras WHERE id_recepcion IN ({$inRm})");
                    $this->db->exec("DELETE FROM recepcion_muestras WHERE id IN ({$inRm})");
                }
                $this->db->prepare("DELETE FROM hojas_matrices_resultados WHERE id_hoja = ?")->execute([$idH]);
                $this->db->prepare("DELETE FROM hojas_solicitud_detalles WHERE id_hoja_solicitud = ?")->execute([$idH]);
                $this->db->prepare("DELETE FROM hojas_solicitud WHERE id = ?")->execute([$idH]);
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

    public function testRtFm13Con16MuestrasIngresaInmediatoALabYCreaLotesProximosConFm60Individual(): void {
        $hsCtrl = new HojasServicioControlador();
        $labCtrl = new LaboratorioControlador();
        $idPlt = (int)$this->db->query("SELECT id FROM plantillas ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 1;
        $hoy = date('Y-m-d');
        $anio2 = date('y');

        $mNombre = [];
        $mDesc = [];
        $mInfo = [];
        $mDet = [];
        $mEns = [];
        $mPlt = [];
        for ($i = 1; $i <= 16; $i++) {
            $mNombre[] = sprintf('MC-%04d-%s', 8800 + $i, $anio2);
            $mDesc[] = 'Cilindro C-' . $i;
            $mInfo[] = 'Lote 16 muestras';
            $mDet[] = (string)$this->idDet;
            $mEns[] = (string)$this->idProd;
            $mPlt[] = (string)$idPlt;
        }

        $respStub = new class extends Respuesta {
            public ?array $json = null;
            public string $redir = '';
            public function enviarJson(array $datos, int $codigo = 200): void {
                $this->json = $datos;
            }
            public function redirigir(string $url): void {
                $this->redir = $url;
            }
        };

        // 1. Guardar RT-FM-13 con 16 muestras (sin aprobación previa en Operaciones)
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'id_os' => $this->idOS,
            'id_detalle_cotizacion' => $this->idDet,
            'id_hoja' => 0,
            'numero_registro' => 'FM60-16-' . rand(100, 999),
            'solicitante' => 'Cliente Lotes FM60',
            'proyecto_referencia' => 'Proyecto 16 Muestras Lotes FM60',
            'prefijo_seleccionado' => 'MC',
            'm_nombre' => $mNombre,
            'm_desc' => $mDesc,
            'm_info' => $mInfo,
            'm_detalle_cotizacion' => $mDet,
            'm_ensayo_id' => $mEns,
            'm_plantilla_id' => $mPlt,
        ];
        $hsCtrl->guardarHojaSolicitud(new Peticion(), $respStub);

        $stH = $this->db->prepare("SELECT id, recepcion_completa, etapa_flujo FROM hojas_solicitud WHERE id_os = ? ORDER BY id DESC LIMIT 1");
        $stH->execute([$this->idOS]);
        $hojaRow = $stH->fetch(PDO::FETCH_ASSOC);
        $this->assertNotEmpty($hojaRow);
        $idHoja = (int)$hojaRow['id'];
        $this->hojasCreadas[] = $idHoja;

        // 1A. Verificar que las 16 muestras entraron INMEDIATAMENTE a Laboratorio (recepcion_muestras + v_lab_muestras)
        $stRm = $this->db->prepare("SELECT id, codigo_muestra FROM recepcion_muestras WHERE id_hoja = ? ORDER BY orden_en_lote ASC, id ASC");
        $stRm->execute([$idHoja]);
        $rmRows = $stRm->fetchAll(PDO::FETCH_ASSOC);
        $this->assertCount(16, $rmRows, 'Las 16 muestras del RT-FM-13 deben salir inmediatamente en Laboratorio.');
        $this->assertSame('recepcion_borrador', $hojaRow['etapa_flujo']);

        // 1B. Antes de que Recepción ponga los días, no debe inventar lotes próximos falsos
        $resAntes = LotesProximosEnsayoServicio::obtenerLotesProximosDesdeBD($this->db, [
            'id_hoja' => $idHoja,
            'periodo' => 'todos',
            'hoy' => $hoy,
        ]);
        $this->assertCount(0, $resAntes['lotes'], 'Sin días capturados en Recepción no deben inventarse lotes próximos falsos.');

        // 2. Recepción captura días: 4 a 7 días, 4 a 14 días, 4 a 28 días y 4 a 56 días
        $edadesPorBloque = [7, 14, 28, 56];
        $payloadRec = [];
        $codigosOrdenados = array_column($rmRows, 'codigo_muestra');
        foreach ($codigosOrdenados as $idx => $codM) {
            $edadAsignada = $edadesPorBloque[(int)floor($idx / 4)];
            $payloadRec[$codM] = [
                'Nombre muestra' => 'Cilindro C-' . ($idx + 1),
                'Reven. (in)' => '4',
                'Temp. (°C)' => '28',
                'Diseño de concreto (lb/in²)' => '3500',
                'Fecha de Fabricación' => $hoy,
                'Edad (Días)' => (string)$edadAsignada,
            ];
        }

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        $_SERVER['HTTP_ACCEPT'] = 'application/json';
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'id_hoja' => $idHoja,
            'muestras_recepcion_json' => json_encode($payloadRec, JSON_UNESCAPED_UNICODE),
        ];
        $hsCtrl->guardarDatosRecepcion(new Peticion(), $respStub);
        $this->assertSame('success', $respStub->json['status'] ?? null);

        // 3. Verificar sincronización hacia plan_rotura_edades en Laboratorio
        $stPlan = $this->db->prepare("
            SELECT pre.edad_dias, COUNT(*) AS cnt
            FROM plan_rotura_edades pre
            JOIN planes_rotura pr ON pr.id = pre.plan_rotura_id
            JOIN recepcion_muestras rm ON rm.id = pr.muestra_id
            WHERE rm.id_hoja = ?
            GROUP BY pre.edad_dias
            ORDER BY pre.edad_dias ASC
        ");
        $stPlan->execute([$idHoja]);
        $distEdades = $stPlan->fetchAll(PDO::FETCH_KEY_PAIR);
        $this->assertSame([7 => 4, 14 => 4, 28 => 4, 56 => 4], array_map('intval', $distEdades));

        // 4. Verificar períodos por defecto (7, 14, 28, 56 días) para Operaciones y Laboratorio
        $res7 = LotesProximosEnsayoServicio::obtenerLotesProximosDesdeBD($this->db, ['id_hoja' => $idHoja, 'periodo' => '7', 'hoy' => $hoy]);
        $this->assertCount(1, $res7['lotes'], 'Período 7 días debe mostrar solo el lote de 7 días.');
        $this->assertSame(7, $res7['lotes'][0]['edad_dias']);
        $this->assertSame(4, $res7['lotes'][0]['cantidad_muestras']);
        $this->assertSame(1, $res7['conteos_periodos']['7']);
        $this->assertSame(2, $res7['conteos_periodos']['14']);
        $this->assertSame(3, $res7['conteos_periodos']['28']);
        $this->assertSame(4, $res7['conteos_periodos']['56']);

        $resTodos = LotesProximosEnsayoServicio::obtenerLotesProximosDesdeBD($this->db, ['id_hoja' => $idHoja, 'periodo' => 'todos', 'hoy' => $hoy]);
        $this->assertCount(4, $resTodos['lotes'], 'Las 16 muestras deben formar 4 lotes individuales (7, 14, 28, 56 días).');

        // 5. Verificar que el RT-FM-60 de cada lote muestra ÚNICAMENTE las 4 muestras de ese lote (y nunca las otras 12)
        $lote7 = $resTodos['lotes'][0];
        $lote14 = $resTodos['lotes'][1];
        $lote56 = $resTodos['lotes'][3];

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = [
            'id_hoja' => $idHoja,
            'solo_proximos' => 1,
            'fecha_ensayo' => $lote7['fecha_ensayo'],
            'edad_dias' => 7,
            'id_detalle' => $this->idDet,
        ];
        ob_start();
        $labCtrl->imprimirHojaSolicitud(new Peticion(), $respStub);
        $htmlFm60Lote7 = (string)ob_get_clean();

        foreach ($lote7['codigos_muestras'] as $codOk) {
            $this->assertStringContainsString($codOk, $htmlFm60Lote7, "El FM-60 del lote 7d debe incluir {$codOk}.");
        }
        foreach ($lote14['codigos_muestras'] as $codNo) {
            $this->assertStringNotContainsString($codNo, $htmlFm60Lote7, "El FM-60 del lote 7d NO debe incluir {$codNo} (es de 14 días).");
        }
        foreach ($lote56['codigos_muestras'] as $codNo56) {
            $this->assertStringNotContainsString($codNo56, $htmlFm60Lote7, "El FM-60 del lote 7d NO debe incluir {$codNo56} (es de 56 días).");
        }
        $this->assertStringContainsString('Lote 1/4', $htmlFm60Lote7);
        $this->assertStringContainsString('Edad: 7 días', $htmlFm60Lote7);

        // FM-60 del lote de 56 días debe incluir solo las 4 muestras de 56 días
        $_GET = [
            'id_hoja' => $idHoja,
            'solo_proximos' => 1,
            'fecha_ensayo' => $lote56['fecha_ensayo'],
            'edad_dias' => 56,
            'id_detalle' => $this->idDet,
        ];
        ob_start();
        $labCtrl->imprimirHojaSolicitud(new Peticion(), $respStub);
        $htmlFm60Lote56 = (string)ob_get_clean();
        foreach ($lote56['codigos_muestras'] as $codOk56) {
            $this->assertStringContainsString($codOk56, $htmlFm60Lote56);
        }
        foreach ($lote7['codigos_muestras'] as $codNo7) {
            $this->assertStringNotContainsString($codNo7, $htmlFm60Lote56);
        }
        $this->assertStringContainsString('Lote 4/4', $htmlFm60Lote56);

        // 6. Verificar URLs por lote y que /laboratorio/detalle-lote muestra ÚNICAMENTE las 4 muestras del lote 7d
        $this->assertStringContainsString('fecha_ensayo=' . urlencode($lote7['fecha_ensayo']), (string)$lote7['url_laboratorio']);
        $this->assertStringContainsString('edad_dias=7', (string)$lote7['url_laboratorio']);
        $this->assertStringContainsString('fecha_ensayo=' . urlencode($lote7['fecha_ensayo']), (string)$lote7['url_captura_tecnica']);
        $this->assertStringContainsString('edad_dias=7', (string)$lote7['url_captura_tecnica']);

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = [
            'id_hoja' => $idHoja,
            'id_detalle' => $this->idDet,
            'fecha_ensayo' => $lote7['fecha_ensayo'],
            'edad_dias' => 7,
        ];
        ob_start();
        $labCtrl->detalleLote(new Peticion(), $respStub);
        $htmlDetLote7 = (string)ob_get_clean();
        foreach ($lote7['codigos_muestras'] as $codOkDet) {
            $this->assertStringContainsString($codOkDet, $htmlDetLote7, "Detalle de lote 7d en Lab debe incluir {$codOkDet}.");
        }
        foreach ($lote56['codigos_muestras'] as $codNoDet) {
            $this->assertStringNotContainsString($codNoDet, $htmlDetLote7, "Detalle de lote 7d en Lab NO debe incluir {$codNoDet}.");
        }
        $this->assertStringContainsString('Ver hoja completa (16)', $htmlDetLote7);

        // 7. Verificar que Captura Técnica (/captura-tecnica/llenar) filtrada por lote 7d muestra solo esas 4 muestras
        $opCtrl = new \Cycsa\Modulos\Operaciones\Controladores\OperacionesControlador();
        $_GET = [
            'id_detalle' => $this->idDet,
            'id_hoja' => $idHoja,
            'fecha_ensayo' => $lote7['fecha_ensayo'],
            'edad_dias' => 7,
        ];
        ob_start();
        $opCtrl->capturaMatrizProducto(new Peticion(), $respStub, true);
        $htmlCapLote7 = (string)ob_get_clean();
        foreach ($lote7['codigos_muestras'] as $codOkCap) {
            $this->assertStringContainsString($codOkCap, $htmlCapLote7, "Captura Técnica lote 7d debe incluir {$codOkCap}.");
        }
        foreach ($lote56['codigos_muestras'] as $codNoCap) {
            $this->assertStringNotContainsString($codNoCap, $htmlCapLote7, "Captura Técnica lote 7d NO debe incluir {$codNoCap}.");
        }
        $this->assertStringContainsString('name="lote_codigos_json"', $htmlCapLote7);
        $this->assertStringContainsString('ct-lotes-switcher-bar', $htmlCapLote7);

        // 8. Verificar fusión segura al guardar SOLO las 4 muestras del lote 7d: las otras 12 (14d/28d/56d) permanecen intactas
        $filasLote7Post = [];
        $ctLote7Post = [];
        foreach ($lote7['codigos_muestras'] as $codSave7) {
            $filasLote7Post[] = [
                'Código laboratorio' => $codSave7,
                'Carga (lb)' => '95000',
            ];
            $ctLote7Post[] = [
                'codigo_lab' => $codSave7,
                'd1_cm' => '15.0',
                'd2_cm' => '15.0',
                'l1_cm' => '30.0',
                'l2_cm' => '30.0',
                'masa_kg' => '12.5',
                'carga_lb' => '95000',
                'fecha_ensayo' => $lote7['fecha_ensayo'],
                'tipo_falla' => 'Tipo 1 (Cono bien formado)',
            ];
        }
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'id_detalle' => $this->idDet,
            'id_hoja' => $idHoja,
            'modo_solo_captura' => '1',
            'lote_codigos_json' => json_encode(array_values($lote7['codigos_muestras']), JSON_UNESCAPED_UNICODE),
            'lote_fecha_ensayo' => $lote7['fecha_ensayo'],
            'lote_edad_dias' => '7',
            'redirect_to' => '/Cycsa/publico/captura-tecnica',
            'resultados_json' => json_encode([
                'filas' => $filasLote7Post,
                'captura_tecnica' => $ctLote7Post,
            ], JSON_UNESCAPED_UNICODE),
        ];
        $opCtrl->guardarMatrizProductoPOST(new Peticion(), $respStub);

        $jsonGuardadoPost = obtenerResultadosJsonMatriz($this->db, $this->idDet, $idHoja, null);
        $decGuardado = json_decode((string)$jsonGuardadoPost, true);
        $this->assertIsArray($decGuardado);
        $this->assertCount(16, $decGuardado['filas'] ?? [], 'Al guardar el lote de 7d deben conservarse las 16 filas completas de la hoja.');

        $mapaGuardadas = [];
        foreach (($decGuardado['filas'] ?? []) as $fg) {
            $ckg = strtoupper(trim((string)($fg['Código laboratorio'] ?? '')));
            if ($ckg !== '') $mapaGuardadas[$ckg] = $fg;
        }
        // Las 4 de 7d tienen la nueva carga 95000 y conservan sus datos de recepción (Edad = 7)
        foreach ($lote7['codigos_muestras'] as $c7) {
            $k7 = strtoupper($c7);
            $this->assertArrayHasKey($k7, $mapaGuardadas);
            $this->assertSame('95000', (string)($mapaGuardadas[$k7]['Carga (lb)'] ?? ''));
            $this->assertSame('7', (string)($mapaGuardadas[$k7]['Edad (Días)'] ?? ''));
        }
        // Las 4 de 56d permanecen 100% intactas (sin perder su Edad = 56 ni ser borradas)
        foreach ($lote56['codigos_muestras'] as $c56) {
            $k56 = strtoupper($c56);
            $this->assertArrayHasKey($k56, $mapaGuardadas, "La muestra {$c56} del lote 56d no debe perderse al guardar el lote 7d.");
            $this->assertSame('56', (string)($mapaGuardadas[$k56]['Edad (Días)'] ?? ''));
        }
    }

    public function testSubdivisionAutomaticaCuandoDemasiadasMuestrasSuperanCapacidadFm60(): void {
        $muestras = [];
        for ($i = 1; $i <= 16; $i++) {
            $muestras[] = [
                'id_hoja' => 501,
                'id_os' => 99,
                'codigo_os' => 'OS-2026-0099',
                'numero_registro' => '501',
                'cliente_nombre' => 'Constructora Test',
                'nombre_proyecto' => 'Obra Test',
                'id_detalle_cotizacion' => 10,
                'nombre_ensayo' => 'Compresión Concreto',
                'norma_astm' => 'ASTM C39',
                'codigo_muestra' => sprintf('MC-%04d-26', $i),
                'orden' => $i,
                'muestra_id' => 1000 + $i,
                'fecha_fabricacion' => '2026-12-01',
                'fecha_ensayo' => '2026-12-08',
                'edad_dias' => 7,
                'dias_restantes' => 4,
                'ensayado' => false,
                'estado_recepcion' => 'borrador',
                'estado_captura' => 'pendiente',
                'total_muestras_hoja' => 16,
            ];
        }

        $lotes = LotesProximosEnsayoServicio::construirLotesDeMuestras($muestras, 12);
        $this->assertCount(2, $lotes, '16 muestras en la misma fecha deben subdividirse en 2 lotes individuales para cubrir el FM-60 (12 + 4).');
        $this->assertSame(12, $lotes[0]['cantidad_muestras']);
        $this->assertSame(4, $lotes[1]['cantidad_muestras']);
        $this->assertSame(1, $lotes[0]['lote_parte']);
        $this->assertSame(2, $lotes[0]['total_partes']);
        $this->assertSame(2, $lotes[1]['lote_parte']);
        $this->assertStringContainsString('lote_parte=1', $lotes[0]['url_fm60']);
        $this->assertStringContainsString('lote_parte=2', $lotes[1]['url_fm60']);
    }

    public function testDashboardLaboratorioReorganizadoConSublotesModosAgrupacionYBlindajeIso17025(): void {
        $hsCtrl = new HojasServicioControlador();
        $labCtrl = new LaboratorioControlador();
        $idPlt = (int)$this->db->query("SELECT id FROM plantillas ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 1;
        $hoy = date('Y-m-d');
        $anio2 = date('y');

        $mNombre = [];
        $mDesc = [];
        $mInfo = [];
        $mDet = [];
        $mEns = [];
        $mPlt = [];
        for ($i = 1; $i <= 8; $i++) {
            $mNombre[] = sprintf('MC-%04d-%s', 8900 + $i, $anio2);
            $mDesc[] = 'Cilindro Org-' . $i;
            $mInfo[] = 'Lote reorganizado';
            $mDet[] = (string)$this->idDet;
            $mEns[] = (string)$this->idProd;
            $mPlt[] = (string)$idPlt;
        }

        $respStub = new class extends Respuesta {
            public ?array $json = null;
            public string $redir = '';
            public function enviarJson(array $datos, int $codigo = 200): void { $this->json = $datos; }
            public function redirigir(string $url): void { $this->redir = $url; }
        };

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'id_os' => $this->idOS,
            'id_detalle_cotizacion' => $this->idDet,
            'id_hoja' => 0,
            'numero_registro' => 'ORG-LAB-' . rand(100, 999),
            'solicitante' => 'Cliente Lotes FM60',
            'proyecto_referencia' => 'Proyecto 16 Muestras Lotes FM60',
            'prefijo_seleccionado' => 'MC',
            'm_nombre' => $mNombre,
            'm_desc' => $mDesc,
            'm_info' => $mInfo,
            'm_detalle_cotizacion' => $mDet,
            'm_ensayo_id' => $mEns,
            'm_plantilla_id' => $mPlt,
        ];
        $hsCtrl->guardarHojaSolicitud(new Peticion(), $respStub);
        $idHoja = (int)$this->db->query("SELECT id FROM hojas_solicitud WHERE id_os = " . (int)$this->idOS . " ORDER BY id DESC LIMIT 1")->fetchColumn();
        $this->assertGreaterThan(0, $idHoja);
        $this->hojasCreadas[] = $idHoja;

        // 4 muestras a 7 días y 4 a 28 días
        $rmCods = $this->db->query("SELECT codigo_muestra FROM recepcion_muestras WHERE id_hoja = {$idHoja} ORDER BY orden_en_lote ASC, id ASC")->fetchAll(PDO::FETCH_COLUMN);
        $payloadRec = [];
        foreach ($rmCods as $idx => $codM) {
            $payloadRec[$codM] = [
                'Nombre muestra' => 'Cilindro Org-' . ($idx + 1),
                'Fecha de Fabricación' => $hoy,
                'Edad (Días)' => $idx < 4 ? '7' : '28',
            ];
        }
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        $_SERVER['HTTP_ACCEPT'] = 'application/json';
        $_POST = [
            'csrf_token' => $_SESSION['csrf_token'],
            'id_hoja' => $idHoja,
            'muestras_recepcion_json' => json_encode($payloadRec, JSON_UNESCAPED_UNICODE),
        ];
        $hsCtrl->guardarDatosRecepcion(new Peticion(), $respStub);

        // 1. Renderizar Tab 1 (bandeja): debe mostrar sub-lotes desplegables y blindaje ISO 17025
        $_SERVER['REQUEST_METHOD'] = 'GET';
        unset($_SERVER['HTTP_X_REQUESTED_WITH'], $_SERVER['HTTP_ACCEPT']);
        $_GET = ['tab' => 'bandeja'];
        ob_start();
        $labCtrl->index(new Peticion(), $respStub);
        $htmlBandeja = (string)ob_get_clean();

        $this->assertStringContainsString('/Cycsa/publico/css/cycsa-sobrio.css', $htmlBandeja);
        $this->assertStringContainsString('Lote (8 probetas)', $htmlBandeja);
        $this->assertStringContainsString('2 sub-lotes programados', $htmlBandeja);
        $this->assertStringContainsString('Ensayar Sub-lote', $htmlBandeja);
        $this->assertStringNotContainsString('Proyecto 16 Muestras Lotes FM60', $htmlBandeja, 'ISO 17025: Bandeja de Laboratorio no debe exponer nombre del proyecto.');

        // 2. Renderizar Tab 2 (programadas): debe ofrecer los 4 modos de organización y chips de edad
        $_GET = ['tab' => 'programadas', 'periodo' => 'todos'];
        ob_start();
        $labCtrl->index(new Peticion(), $respStub);
        $htmlProg = (string)ob_get_clean();

        $this->assertStringContainsString('data-group-mode="urgencia"', $htmlProg);
        $this->assertStringContainsString('data-group-mode="hoja"', $htmlProg);
        $this->assertStringContainsString('data-group-mode="edad"', $htmlProg);
        $this->assertStringContainsString('data-group-mode="lista"', $htmlProg);
        $this->assertStringContainsString('data-age-filter="7"', $htmlProg);
        $this->assertStringContainsString('data-age-filter="28"', $htmlProg);
        $this->assertStringContainsString('id="lab-prog-search"', $htmlProg);
        $this->assertStringNotContainsString('Proyecto 16 Muestras Lotes FM60', $htmlProg, 'ISO 17025: Próximos Ensayos no debe exponer nombre del proyecto.');

        // 3. Renderizar detalle-lote: debe incluir el navegador mejorado de sub-lotes
        $lotesTodos = LotesProximosEnsayoServicio::obtenerLotesProximosDesdeBD($this->db, ['id_hoja' => $idHoja, 'periodo' => 'todos', 'hoy' => $hoy])['lotes'];
        $this->assertCount(2, $lotesTodos);
        $_GET = [
            'id_hoja' => $idHoja,
            'id_detalle' => $this->idDet,
            'fecha_ensayo' => $lotesTodos[0]['fecha_ensayo'],
            'edad_dias' => 7,
        ];
        ob_start();
        $labCtrl->detalleLote(new Peticion(), $respStub);
        $htmlDet = (string)ob_get_clean();

        $this->assertStringContainsString('id="lab-lotes-nav-bar"', $htmlDet);
        $this->assertStringContainsString('Siguiente &rarr;', $htmlDet);
        $this->assertStringContainsString('Ver hoja completa (8)', $htmlDet);
    }
}
