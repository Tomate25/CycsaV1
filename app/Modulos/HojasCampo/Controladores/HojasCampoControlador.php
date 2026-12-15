<?php

declare(strict_types=1);

namespace Cycsa\Modulos\HojasCampo\Controladores;

use Cycsa\Nucleo\ControladorBase;
use Cycsa\Nucleo\Peticion;
use Cycsa\Nucleo\Respuesta;
use Cycsa\Nucleo\Conexion;
use Cycsa\Modulos\HojasCampo\Modelos\HojasCampoModelo;
use Cycsa\Modulos\Reportes\Servicios\ExportadorExcelXlsx;
use PDO;

/**
 * Controlador del módulo de Hojas de Campo (F5: HDC-01 a HDC-04).
 */
class HojasCampoControlador extends ControladorBase
{
    private function autorizar(Respuesta $respuesta, string $accion = 'ver'): void
    {
        if (!isset($_SESSION['usuario_id'])) {
            $respuesta->redirigir('/Cycsa/publico/login');
            exit;
        }
        $ok = tienePermiso('hojas_campo', $accion) || tienePermiso('operaciones', $accion) || tienePermiso('recepcion', $accion);
        if (!$ok) {
            $respuesta->redirigir('/Cycsa/publico/panel');
            exit;
        }
    }

    public function index(Peticion $peticion, Respuesta $respuesta): void
    {
        $this->autorizar($respuesta);
        $modelo = new HojasCampoModelo();
        $db = $modelo->obtenerDb();

        $filtros = [
            'codigo_formato' => trim((string)($_GET['codigo_formato'] ?? '')),
            'estado' => trim((string)($_GET['estado'] ?? '')),
            'id_tecnico' => (int)($_GET['id_tecnico'] ?? 0),
            'desde' => trim((string)($_GET['desde'] ?? '')),
            'hasta' => trim((string)($_GET['hasta'] ?? '')),
        ];

        $tecnicos = HojasCampoModelo::sincronizarTecnicosRealesDesdeUsuarios($db);
        $resumenTecnicos = $modelo->obtenerResumenPorTecnico();
        $bodegas = $db->query("SELECT id, codigo, nombre FROM equipos_bodegas WHERE activo = 1 ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $ordenes = $db->query("SELECT id, codigo_os, nombre_proyecto FROM ordenes_servicio ORDER BY id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $this->renderizar('hojas_campo/vistas/index', [
            'titulo' => 'Control de Hojas de Campo - CYCSA',
            'resumen' => $modelo->obtenerResumenPorFormato(),
            'resumenTecnicos' => $resumenTecnicos,
            'alertas' => $modelo->detectarAlertasYConsecutivosFaltantes(15),
            'hojas' => $modelo->listarHojas($filtros),
            'tecnicos' => $tecnicos,
            'bodegas' => $bodegas,
            'ordenes' => $ordenes,
            'filtros' => $filtros,
            'exito' => $_SESSION['exito'] ?? null,
            'error' => $_SESSION['error'] ?? null,
        ]);
        unset($_SESSION['exito'], $_SESSION['error']);
    }

    public function ingresarTalonario(Peticion $peticion, Respuesta $respuesta): void
    {
        $this->autorizar($respuesta, 'crear_editar');
        $d = $peticion->obtenerDatos();
        try {
            $modelo = new HojasCampoModelo();
            $res = $modelo->ingresarTalonario(
                (string)($d['codigo_formato'] ?? ''),
                (int)($d['numero_inicio'] ?? 0),
                (int)($d['numero_fin'] ?? 0),
                !empty($d['id_bodega']) ? (int)$d['id_bodega'] : null,
                (string)($d['nombre_formato'] ?? ''),
                (string)($d['observaciones'] ?? ''),
                (int)($_SESSION['usuario_id'] ?? 0)
            );
            $_SESSION['exito'] = "Talonario {$res['codigo_formato']} ingresado con {$res['cantidad']} hojas disponibles.";
        } catch (\Throwable $e) {
            $_SESSION['error'] = $e->getMessage();
        }
        $respuesta->redirigir('/Cycsa/publico/hojas-campo');
    }

    public function asignarRango(Peticion $peticion, Respuesta $respuesta): void
    {
        $this->autorizar($respuesta, 'crear_editar');
        $d = $peticion->obtenerDatos();
        try {
            $modelo = new HojasCampoModelo();
            $cant = $modelo->asignarRangoATecnico(
                (string)($d['codigo_formato'] ?? ''),
                (int)($d['numero_inicio'] ?? 0),
                (int)($d['numero_fin'] ?? 0),
                (int)($d['id_tecnico'] ?? 0),
                !empty($d['id_proyecto']) ? (int)$d['id_proyecto'] : null,
                !empty($d['id_os']) ? (int)$d['id_os'] : null,
                (string)($d['observaciones'] ?? ''),
                (int)($_SESSION['usuario_id'] ?? 0)
            );
            $_SESSION['exito'] = "{$cant} hoja(s) asignadas correctamente al técnico.";
        } catch (\Throwable $e) {
            $_SESSION['error'] = $e->getMessage();
        }
        $respuesta->redirigir('/Cycsa/publico/hojas-campo');
    }

    public function devolverHoja(Peticion $peticion, Respuesta $respuesta): void
    {
        $this->autorizar($respuesta, 'crear_editar');
        $d = $peticion->obtenerDatos();
        try {
            (new HojasCampoModelo())->devolverABodega(
                (int)($d['id_hoja_campo'] ?? 0),
                !empty($d['id_bodega']) ? (int)$d['id_bodega'] : null,
                (string)($d['observaciones'] ?? ''),
                (int)($_SESSION['usuario_id'] ?? 0)
            );
            $_SESSION['exito'] = 'Hoja devuelta a bodega central y disponible para reasignación.';
        } catch (\Throwable $e) {
            $_SESSION['error'] = $e->getMessage();
        }
        $respuesta->redirigir('/Cycsa/publico/hojas-campo');
    }

    public function anularHoja(Peticion $peticion, Respuesta $respuesta): void
    {
        $this->autorizar($respuesta, 'crear_editar');
        $d = $peticion->obtenerDatos();
        try {
            (new HojasCampoModelo())->anularHoja(
                (int)($d['id_hoja_campo'] ?? 0),
                (string)($d['motivo_anulacion'] ?? ''),
                (int)($_SESSION['usuario_id'] ?? 0)
            );
            $_SESSION['exito'] = 'Hoja de campo anulada formalmente.';
        } catch (\Throwable $e) {
            $_SESSION['error'] = $e->getMessage();
        }
        $respuesta->redirigir('/Cycsa/publico/hojas-campo');
    }

    public function vincularUsuario(Peticion $peticion, Respuesta $respuesta): void
    {
        $this->autorizar($respuesta, 'crear_editar');
        $d = $peticion->obtenerDatos();
        try {
            (new HojasCampoModelo())->vincularUsuarioATecnico(
                (int)($d['id_tecnico'] ?? 0),
                !empty($d['id_usuario']) ? (int)$d['id_usuario'] : null
            );
            $_SESSION['exito'] = 'Vínculo técnico-usuario actualizado correctamente.';
        } catch (\Throwable $e) {
            $_SESSION['error'] = $e->getMessage();
        }
        $respuesta->redirigir('/Cycsa/publico/hojas-campo');
    }

    public function disponiblesAjax(Peticion $peticion, Respuesta $respuesta): void
    {
        if (!isset($_SESSION['usuario_id'])) {
            $respuesta->enviarJson(['ok' => false, 'hojas' => []], 401);
            return;
        }
        $ok = tienePermiso('hojas_campo', 'ver')
            || tienePermiso('operaciones', 'ver')
            || tienePermiso('recepcion', 'ver')
            || tienePermiso('ordenes_servicio', 'ver')
            || tienePermiso('hojas_servicio', 'ver');
        if (!$ok) {
            $respuesta->enviarJson(['ok' => false, 'hojas' => []], 403);
            return;
        }
        $idTecnico = (int)($_GET['id_tecnico'] ?? 0);
        $modelo = new HojasCampoModelo();
        $respuesta->enviarJson([
            'ok' => true,
            'hojas' => $modelo->obtenerDisponiblesParaTecnico($idTecnico > 0 ? $idTecnico : null),
        ]);
    }

    public function exportarXlsx(Peticion $peticion, Respuesta $respuesta): void
    {
        $this->autorizar($respuesta);
        $modelo = new HojasCampoModelo();
        $hojas = $modelo->listarHojas([
            'codigo_formato' => trim((string)($_GET['codigo_formato'] ?? '')),
            'estado' => trim((string)($_GET['estado'] ?? '')),
            'id_tecnico' => (int)($_GET['id_tecnico'] ?? 0),
            'desde' => trim((string)($_GET['desde'] ?? '')),
            'hasta' => trim((string)($_GET['hasta'] ?? '')),
        ]);

        $filas = [];
        foreach ($hojas as $h) {
            $filas[] = [
                'formato' => (string)$h['codigo_formato'],
                'numero' => (int)$h['numero'],
                'estado' => ucfirst((string)$h['estado']),
                'tecnico' => (string)($h['tecnico_nombre'] ?? 'Bodega Central'),
                'bodega' => (string)($h['bodega_nombre'] ?? ''),
                'os' => (string)($h['codigo_os'] ?? '-'),
                'proyecto' => (string)($h['nombre_proyecto'] ?? '-'),
                'rtfm13' => (string)($h['rtfm13_numero'] ?? '-'),
                'muestra' => (string)($h['codigo_muestra'] ?? '-'),
                'fecha_asignacion' => (string)($h['fecha_asignacion'] ?? ''),
                'fecha_uso' => (string)($h['fecha_uso'] ?? ''),
            ];
        }
        $columnas = [
            ['key' => 'formato', 'label' => 'Formato', 'type' => 'text'],
            ['key' => 'numero', 'label' => 'Consecutivo', 'type' => 'number'],
            ['key' => 'estado', 'label' => 'Estado', 'type' => 'text'],
            ['key' => 'tecnico', 'label' => 'Técnico', 'type' => 'text'],
            ['key' => 'bodega', 'label' => 'Bodega', 'type' => 'text'],
            ['key' => 'os', 'label' => 'O/S', 'type' => 'text'],
            ['key' => 'proyecto', 'label' => 'Proyecto', 'type' => 'text'],
            ['key' => 'rtfm13', 'label' => 'RT-FM-13', 'type' => 'text'],
            ['key' => 'muestra', 'label' => 'Código MS', 'type' => 'text'],
            ['key' => 'fecha_asignacion', 'label' => 'Fecha Asignación', 'type' => 'text'],
            ['key' => 'fecha_uso', 'label' => 'Fecha Uso', 'type' => 'text'],
        ];
        $bin = ExportadorExcelXlsx::generar(
            'Hojas de Campo',
            'Inventario y Trazabilidad de Hojas de Campo CYCSA (' . date('Y-m-d') . ')',
            $columnas,
            $filas
        );

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="reporte_hojas_campo_' . date('Ymd') . '.xlsx"');
        header('Content-Length: ' . strlen($bin));
        echo $bin;
        exit;
    }
}
