<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Cycsa\Modulos\Operaciones\Controladores\OperacionesControlador;
use Cycsa\Nucleo\Peticion;
use Cycsa\Nucleo\Respuesta;

/**
 * Prueba de restricción de acceso al módulo Operaciones:
 * Ningún usuario (incluyendo Admin / Supervisor) puede entrar a /operaciones ni /operaciones/ver;
 * todo el acceso se canaliza exclusivamente hacia el módulo de Laboratorio (/laboratorio)
 * o Captura Técnica (/captura-tecnica) en el caso de técnicos ciegos ISO 17025.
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

    public function testModuloOperacionesNoApareceEnPanelNiSidebar(): void {
        $panel = (string)file_get_contents($this->panelPath);
        $layout = (string)file_get_contents($this->layoutPath);

        $this->assertStringNotContainsString("'/Cycsa/publico/operaciones'", $panel, 'El Cajón de Aplicaciones no debe exponer el módulo Operaciones.');
        $this->assertStringNotContainsString('href="/Cycsa/publico/operaciones"', $layout, 'La barra lateral no debe exponer el enlace al módulo Operaciones.');
        $this->assertStringContainsString("'/Cycsa/publico/laboratorio'", $panel, 'El Cajón de Aplicaciones debe mantener acceso a Laboratorio.');
        $this->assertStringContainsString('href="/Cycsa/publico/laboratorio"', $layout, 'La barra lateral debe mantener acceso a Laboratorio.');
    }

    public function testOperacionesIndexYVerBloqueanATodosLosUsuariosYRedirigenALaboratorio(): void {
        $ctrl = new OperacionesControlador();

        // 1. Superadmin / Admin (rol 1) intentando entrar a /operaciones -> redirigido a /laboratorio
        $_SESSION['usuario_id'] = 1;
        $_SESSION['usuario_rol'] = 1;
        $_SESSION['usuario_permisos'] = [
            'operaciones' => ['ver' => true, 'crear_editar' => true],
            'laboratorio' => ['ver' => true, 'crear_editar' => true],
        ];

        $respIdx = new class extends Respuesta {
            public ?string $destino = null;
            public function redirigir(string $url): void { $this->destino = $url; }
        };
        $ctrl->index(new Peticion(), $respIdx);
        $this->assertSame('/Cycsa/publico/laboratorio', $respIdx->destino);

        // 2. Superadmin / Admin intentando entrar a /operaciones/ver -> redirigido a /laboratorio
        $respVer = new class extends Respuesta {
            public ?string $destino = null;
            public function redirigir(string $url): void { $this->destino = $url; }
        };
        $ctrl->ver(new Peticion(), $respVer);
        $this->assertSame('/Cycsa/publico/laboratorio', $respVer->destino);

        // 3. Usuario sin permiso de laboratorio intentando entrar a /operaciones -> redirigido a /panel
        $_SESSION['usuario_rol'] = 4;
        $_SESSION['usuario_permisos'] = [
            'operaciones' => ['ver' => true],
            'laboratorio' => ['ver' => false],
        ];
        $respSinLab = new class extends Respuesta {
            public ?string $destino = null;
            public function redirigir(string $url): void { $this->destino = $url; }
        };
        $ctrl->index(new Peticion(), $respSinLab);
        $this->assertSame('/Cycsa/publico/panel', $respSinLab->destino);

        // 4. Técnico ciego ISO 17025 (rol 6) -> redirigido a /captura-tecnica
        $_SESSION['usuario_rol'] = 6;
        $_SESSION['usuario_permisos'] = ['operaciones' => ['ver' => true]];
        $respTec = new class extends Respuesta {
            public ?string $destino = null;
            public function redirigir(string $url): void { $this->destino = $url; }
        };
        $ctrl->index(new Peticion(), $respTec);
        $this->assertSame('/Cycsa/publico/captura-tecnica', $respTec->destino);
    }
}
