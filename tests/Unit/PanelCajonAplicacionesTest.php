<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class PanelCajonAplicacionesTest extends TestCase
{
    private function renderPanelConApps(array $apps): string
    {
        $nombre = 'Usuario Prueba';
        $esAdmin = false;
        $cajon_aplicaciones = $apps;
        $kpis = ['total_cotizaciones' => 0, 'total_monto_aprobado' => 0, 'total_en_revision' => 0, 'total_clientes' => 0];
        $tendencia_mensual = [];
        $distribucion_estados = [];
        $distribucion_prioridad = ['Alta' => 0, 'Media' => 0, 'Normal' => 0];
        $top_clientes = [];
        $recientes = [];

        ob_start();
        include dirname(__DIR__, 2) . '/app/Modulos/Usuarios/Vistas/panel.php';
        return (string)ob_get_clean();
    }

    private function crearApps(int $cantidad): array
    {
        $apps = [];
        for ($i = 1; $i <= $cantidad; $i++) {
            $apps[] = [
                'nombre' => "Modulo {$i}",
                'link' => "/Cycsa/publico/modulo-{$i}",
                'icon' => 'fa-solid fa-cube',
                'desc' => "Descripción del módulo {$i}",
                'color' => 'linear-gradient(135deg, #103487, #1e40af)',
            ];
        }
        return $apps;
    }

    public function testHastaCincoModulosSeMuestranDirectosSinCajonAdicional(): void
    {
        $html = $this->renderPanelConApps($this->crearApps(5));

        for ($i = 1; $i <= 5; $i++) {
            $this->assertStringContainsString("Modulo {$i}", $html);
        }
        $this->assertStringNotContainsString('id="btnAbrirCajonApps"', $html, 'Con 5 o menos módulos no debe aparecer botón de Más Aplicaciones.');
        $this->assertStringNotContainsString('id="modalCajonApps"', $html, 'Con 5 o menos módulos no debe renderizarse el modal del cajón.');
    }

    public function testMasDeCincoModulosMuestraCincoPrincipalesYRestantesEnCajonDeAplicaciones(): void
    {
        $html = $this->renderPanelConApps($this->crearApps(9));

        $this->assertStringContainsString('id="btnAbrirCajonApps"', $html);
        $this->assertStringContainsString('+4', $html, 'Debe mostrar badge +4 para los 4 módulos restantes.');
        $this->assertStringContainsString('id="modalCajonApps"', $html);
        $this->assertStringContainsString('id="buscarModuloCajon"', $html);

        // Separar bloque principal (#app-drawer-section) y bloque modal (#modalCajonApps)
        $posModal = strpos($html, 'id="modalCajonApps"');
        $this->assertNotFalse($posModal);
        $partePrincipal = substr($html, 0, (int)$posModal);
        $parteModal = substr($html, (int)$posModal);

        // Los 5 primeros van en el bloque principal y NO en el modal
        for ($i = 1; $i <= 5; $i++) {
            $this->assertStringContainsString("/Cycsa/publico/modulo-{$i}", $partePrincipal);
            $this->assertStringNotContainsString("/Cycsa/publico/modulo-{$i}", $parteModal);
        }

        // Del 6 al 9 van dentro del modal Cajón de Aplicaciones y NO como tarjetas sueltas en el bloque principal
        for ($i = 6; $i <= 9; $i++) {
            $this->assertStringNotContainsString("/Cycsa/publico/modulo-{$i}", $partePrincipal);
            $this->assertStringContainsString("/Cycsa/publico/modulo-{$i}", $parteModal);
        }

        // Debe renderizar el botón y modal para ordenar los módulos
        $this->assertStringContainsString('id="btnOrdenarCajonApps"', $html);
        $this->assertStringContainsString('id="modalOrdenarCajon"', $html);
        $this->assertStringContainsString('id="btnOrdenarDesdeModal"', $html);
    }

    public function testAplicarOrdenPersonalizadoReordenaYConservaModulosNuevosSinRomperRbac(): void
    {
        $apps = [
            ['key' => 'cotizaciones', 'nombre' => 'Cotizaciones'],
            ['key' => 'ordenes_servicio', 'nombre' => 'Órdenes de Servicio'],
            ['key' => 'ventas', 'nombre' => 'Ventas'],
            ['key' => 'laboratorio', 'nombre' => 'Laboratorio'],
            ['key' => 'clientes', 'nombre' => 'Clientes'],
        ];

        // Orden personalizado que sube laboratorio y clientes primero e incluye una clave no permitida ('usuarios')
        $ordenadas = \Cycsa\Modulos\Usuarios\Controladores\PanelControlador::aplicarOrdenPersonalizado(
            $apps,
            ['laboratorio', 'usuarios', 'clientes', 'ordenes_servicio']
        );

        $claves = array_column($ordenadas, 'key');
        $this->assertSame(
            ['laboratorio', 'clientes', 'ordenes_servicio', 'cotizaciones', 'ventas'],
            $claves,
            'Debe respetar el orden guardado, omitir módulos sin permiso y conservar al final los no listados.'
        );
    }

    public function testGuardarYRestablecerOrdenCajonPersistePorUsuarioYGlobalConPrioridad(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        $db = \Cycsa\Nucleo\Conexion::obtenerInstancia();
        \Cycsa\Modulos\Usuarios\Controladores\PanelControlador::asegurarTablaOrdenCajon($db);

        $uidAdmin = 999901;
        $uidNormal = 999902;
        $prevGlobal = $db->query("SELECT orden_json, actualizado_por FROM cajon_aplicaciones_orden WHERE id_usuario = 0")->fetch(\PDO::FETCH_ASSOC);

        try {
            $db->exec("DELETE FROM cajon_aplicaciones_orden WHERE id_usuario IN (0, {$uidAdmin}, {$uidNormal})");

            $ctrl = new \Cycsa\Modulos\Usuarios\Controladores\PanelControlador();
            $respStub = new class extends \Cycsa\Nucleo\Respuesta {
                public ?array $json = null;
                public int $status = 200;
                public function enviarJson(array $datos, int $codigo = 200): void {
                    $this->json = $datos;
                    $this->status = $codigo;
                }
            };

            // 1. Admin guarda orden y lo aplica también como predeterminado global
            $_SESSION['usuario_id'] = $uidAdmin;
            $_SESSION['usuario_rol'] = 1;
            $_SESSION['csrf_token'] = 'csrf_orden_cajon_test';
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_POST = [
                'csrf_token' => 'csrf_orden_cajon_test',
                'accion' => 'guardar',
                'orden' => json_encode(['laboratorio', 'captura_tecnica', 'ordenes_servicio']),
                'aplicar_global' => '1',
            ];
            $ctrl->guardarOrdenCajon(new \Cycsa\Nucleo\Peticion(), $respStub);
            $this->assertSame(200, $respStub->status);
            $this->assertSame('success', $respStub->json['status'] ?? null);
            $this->assertTrue((bool)($respStub->json['global_aplicado'] ?? false));

            // Usuario normal sin orden propio hereda el orden global
            $infoNormal = \Cycsa\Modulos\Usuarios\Controladores\PanelControlador::obtenerOrdenCajonParaUsuario($db, $uidNormal);
            $this->assertFalse($infoNormal['tiene_personal']);
            $this->assertTrue($infoNormal['tiene_global']);
            $this->assertSame(['laboratorio', 'captura_tecnica', 'ordenes_servicio'], $infoNormal['orden']);

            // 2. Usuario normal guarda su propio orden (intentando aplicar_global=1 -> ignorado por seguridad)
            $_SESSION['usuario_id'] = $uidNormal;
            $_SESSION['usuario_rol'] = 4;
            $_POST = [
                'csrf_token' => 'csrf_orden_cajon_test',
                'accion' => 'guardar',
                'orden' => json_encode(['clientes', 'cotizaciones']),
                'aplicar_global' => '1',
            ];
            $ctrl->guardarOrdenCajon(new \Cycsa\Nucleo\Peticion(), $respStub);
            $this->assertSame(200, $respStub->status);
            $this->assertFalse((bool)($respStub->json['global_aplicado'] ?? true));

            $infoNormalPost = \Cycsa\Modulos\Usuarios\Controladores\PanelControlador::obtenerOrdenCajonParaUsuario($db, $uidNormal);
            $this->assertTrue($infoNormalPost['tiene_personal']);
            $this->assertSame(['clientes', 'cotizaciones'], $infoNormalPost['orden'], 'El orden personal debe prevalecer sobre el global.');

            // 3. Restablecer orden personal -> vuelve a heredar el global
            $_POST = [
                'csrf_token' => 'csrf_orden_cajon_test',
                'accion' => 'restablecer',
            ];
            $ctrl->guardarOrdenCajon(new \Cycsa\Nucleo\Peticion(), $respStub);
            $this->assertSame('success', $respStub->json['status'] ?? null);

            $infoTrasReset = \Cycsa\Modulos\Usuarios\Controladores\PanelControlador::obtenerOrdenCajonParaUsuario($db, $uidNormal);
            $this->assertFalse($infoTrasReset['tiene_personal']);
            $this->assertSame(['laboratorio', 'captura_tecnica', 'ordenes_servicio'], $infoTrasReset['orden']);
        } finally {
            $db->exec("DELETE FROM cajon_aplicaciones_orden WHERE id_usuario IN (0, {$uidAdmin}, {$uidNormal})");
            if (is_array($prevGlobal) && !empty($prevGlobal['orden_json'])) {
                $stRest = $db->prepare("INSERT INTO cajon_aplicaciones_orden (id_usuario, orden_json, actualizado_por) VALUES (0, :oj, :ap)");
                $stRest->execute(['oj' => $prevGlobal['orden_json'], 'ap' => $prevGlobal['actualizado_por']]);
            }
            $_POST = [];
        }
    }
}
