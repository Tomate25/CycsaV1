<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Cycsa\Modulos\Operaciones\Controladores\OperacionesControlador;
use Cycsa\Nucleo\Peticion;
use Cycsa\Nucleo\Respuesta;

/**
 * Prueba de acceso al módulo Operaciones y separación respecto a Laboratorio / Captura Técnica:
 * - Operaciones LIMS aparece en el Cajón de Aplicaciones y barra lateral para usuarios con permiso `operaciones` (no ciegos).
 * - Los técnicos ciegos ISO 17025 (rol 6) siguen canalizados estrictamente a /captura-tecnica.
 * - Usuarios sin permiso `operaciones` son redirigidos a /panel.
 */
class SeparacionOperacionesLaboratorioTest extends TestCase {

    private string $controladorPath;
    private string $panelPath;
    private string $layoutPath;

    protected function setUp(): void {
        parent::setUp();
        $this->controladorPath = dirname(__DIR__, 2) . '/app/Modulos/Operaciones/Controladores/OperacionesControlador.php';
        $this->panelPath = dirname(__DIR__, 2) . '/app/Modulos/Usuarios/Controladores/PanelControlador.php';
        $this->layoutPath = dirname(__DIR__, 2) . '/app/Views/layout.php';
    }

    public function testModuloOperacionesApareceEnPanelYSidebarJuntoALaboratorio(): void {
        $panel = (string)file_get_contents($this->panelPath);
        $layout = (string)file_get_contents($this->layoutPath);

        $this->assertStringContainsString("'/Cycsa/publico/operaciones'", $panel, 'El Cajón de Aplicaciones debe exponer el módulo Operaciones LIMS.');
        $this->assertStringContainsString('href="/Cycsa/publico/operaciones"', $layout, 'La barra lateral debe exponer el enlace al módulo Operaciones.');
        $this->assertStringContainsString("'/Cycsa/publico/laboratorio'", $panel, 'El Cajón de Aplicaciones debe mantener acceso a Laboratorio.');
        $this->assertStringContainsString('href="/Cycsa/publico/laboratorio"', $layout, 'La barra lateral debe mantener acceso a Laboratorio.');
    }

    public function testOperacionesRespetaPermisosRBACYMantieneAislamientoTecnicoCiego(): void {
        $ctrl = new OperacionesControlador();

        // 1. Técnico ciego ISO 17025 (rol 6) -> canalizado estrictamente a /laboratorio (Captura Técnica consolidada en Laboratorio)
        $_SESSION['usuario_id'] = 6;
        $_SESSION['usuario_rol'] = 6;
        $_SESSION['usuario_permisos'] = ['operaciones' => ['ver' => true]];
        $respTec = new class extends Respuesta {
            public ?string $destino = null;
            public function redirigir(string $url): void { $this->destino = $url; }
        };
        $ctrl->index(new Peticion(), $respTec);
        $this->assertSame('/Cycsa/publico/laboratorio', $respTec->destino);

        // 2. Usuario sin permiso de operaciones -> redirigido a /panel
        $_SESSION['usuario_id'] = 4;
        $_SESSION['usuario_rol'] = 4;
        $_SESSION['usuario_permisos'] = [
            'operaciones' => ['ver' => false],
            'laboratorio' => ['ver' => true],
        ];
        $respSinPerm = new class extends Respuesta {
            public ?string $destino = null;
            public function redirigir(string $url): void { $this->destino = $url; }
        };
        $ctrl->index(new Peticion(), $respSinPerm);
        $this->assertSame('/Cycsa/publico/panel', $respSinPerm->destino);

        // 3. El controlador no contiene el bloqueo forzado hacia /laboratorio
        $codigo = (string)file_get_contents($this->controladorPath);
        $this->assertStringNotContainsString('Acceso al módulo Operaciones bloqueado para todos los usuarios', $codigo);
    }
}
