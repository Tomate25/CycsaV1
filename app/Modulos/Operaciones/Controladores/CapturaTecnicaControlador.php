<?php

namespace Cycsa\Modulos\Operaciones\Controladores;

use Cycsa\Nucleo\ControladorBase;
use Cycsa\Nucleo\Peticion;
use Cycsa\Nucleo\Respuesta;
use Cycsa\Nucleo\Conexion;

/**
 * Módulo "Captura Técnica" (/captura-tecnica) deshabilitado temporalmente.
 *
 * Toda la captura técnica, programación por fecha, hoja RT-FM-60 del día,
 * ensayo conjunto de muestras y emisión de informes individuales/consolidados
 * se realiza directamente en el módulo Laboratorio (/laboratorio).
 */
class CapturaTecnicaControlador extends ControladorBase {

    private function verificarAccesoCaptura(Respuesta $respuesta): void {
        if (!isset($_SESSION['usuario_id'])) {
            $respuesta->redirigir('/Cycsa/publico/login');
            exit;
        }
        $puede = tienePermiso('operaciones', 'ver')
            || tienePermiso('operaciones', 'crear_editar')
            || tienePermiso('laboratorio', 'ver')
            || (function_exists('esTecnicoCiegoISO17025') && esTecnicoCiegoISO17025());
        if (!$puede) {
            $respuesta->redirigir('/Cycsa/publico/panel');
            exit;
        }
    }

    /**
     * Redirige limpiamente al módulo Laboratorio.
     */
    public function index(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarAccesoCaptura($respuesta);
        $tabDestino = (($_GET['filtro'] ?? '') === 'devueltas') ? 'devueltas' : 'programadas';
        $_SESSION['exito'] = 'La captura técnica ahora se realiza directamente en el módulo Laboratorio (ensayos en conjunto por fecha, RT-FM-60 del día y emisión de informes).';
        $respuesta->redirigir('/Cycsa/publico/laboratorio?tab=' . $tabDestino);
    }

    /**
     * Compatibilidad retroactiva de /captura-tecnica/llenar: redirige al lote correspondiente en Laboratorio.
     */
    public function llenar(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarAccesoCaptura($respuesta);
        $idHoja = (int)($_GET['id_hoja'] ?? 0);
        $idDetalle = (int)($_GET['id_detalle'] ?? $_GET['id'] ?? 0);
        if ($idHoja <= 0 && $idDetalle > 0) {
            try {
                $db = Conexion::obtenerInstancia();
                $stH = $db->prepare("
                    SELECT hs.id
                    FROM hojas_solicitud hs
                    LEFT JOIN hojas_solicitud_detalles hsd ON hsd.id_hoja_solicitud = hs.id
                    WHERE hs.id_detalle_cotizacion = :d1 OR hsd.id_detalle_cotizacion = :d2
                    ORDER BY hs.id DESC
                    LIMIT 1
                ");
                $stH->execute(['d1' => $idDetalle, 'd2' => $idDetalle]);
                $idHoja = (int)$stH->fetchColumn();
            } catch (\Throwable $e) {
            }
        }
        if ($idHoja > 0) {
            $qs = 'id_hoja=' . $idHoja . ($idDetalle > 0 ? '&id_detalle=' . $idDetalle : '');
            $respuesta->redirigir('/Cycsa/publico/laboratorio/detalle-lote?' . $qs);
            return;
        }
        $respuesta->redirigir('/Cycsa/publico/laboratorio?tab=programadas');
    }
}
