<?php

declare(strict_types=1);

namespace Cycsa\Modulos\Ventas\Controladores;

use Cycsa\Nucleo\ControladorBase;
use Cycsa\Nucleo\Peticion;
use Cycsa\Nucleo\Respuesta;
use Cycsa\Nucleo\Conexion;
use Cycsa\Modulos\Ventas\Servicios\NotasCobroServicio;
use Cycsa\Modulos\Ventas\Modelos\VentaModelo;
use PDO;

/**
 * Controlador del módulo de Notas de Cobro (F3: NDC-01 y NDC-02).
 * Prefacturas mensuales / exoneradas sin asiento contable, con PDF tipo #202612008
 * y conversión en un paso a Factura real.
 */
class NotasCobroControlador extends ControladorBase
{
    private function autorizar(Respuesta $respuesta, string $accion = 'ver'): void
    {
        if (!isset($_SESSION['usuario_id'])) {
            $respuesta->redirigir('/Cycsa/publico/login');
            exit;
        }
        if (!tienePermiso('ventas', $accion)) {
            $respuesta->redirigir('/Cycsa/publico/panel');
            exit;
        }
    }

    public function index(Peticion $peticion, Respuesta $respuesta): void
    {
        $this->autorizar($respuesta);
        $db = Conexion::obtenerInstancia();
        $estado = trim((string)($_GET['estado'] ?? 'todas'));
        $busqueda = trim((string)($_GET['q'] ?? ''));

        $sql = "SELECT n.*, cli.nombre_razon_social AS cliente_nombre, cli.numero_ruc AS cliente_ruc,
                       os.codigo_os, f.codigo_completo AS factura_codigo
                FROM notas_cobro n
                JOIN clientes cli ON cli.id = n.id_cliente
                LEFT JOIN ordenes_servicio os ON os.id = n.id_os
                LEFT JOIN facturas f ON f.id = n.id_factura_generada";
        $where = [];
        $params = [];
        if (in_array($estado, ['abierta', 'facturada', 'anulada'], true)) {
            $where[] = "n.estado = :est";
            $params['est'] = $estado;
        }
        if ($busqueda !== '') {
            $where[] = "(n.numero LIKE :q1 OR cli.nombre_razon_social LIKE :q2 OR os.codigo_os LIKE :q3)";
            $term = '%' . $busqueda . '%';
            $params['q1'] = $term;
            $params['q2'] = $term;
            $params['q3'] = $term;
        }
        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY n.id DESC LIMIT 200';
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $notas = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $clientes = $db->query("SELECT id, nombre_razon_social, exonerado_impuestos, dias_credito, vendedor FROM clientes WHERE activo = 1 ORDER BY nombre_razon_social ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $ordenes = $db->query("SELECT os.id, os.codigo_os, os.id_cotizacion, COALESCE(os.id_cliente_factura, cot.id_cliente) AS id_cliente, cli.nombre_razon_social AS cliente_nombre, os.nombre_proyecto FROM ordenes_servicio os JOIN cotizaciones cot ON cot.id = os.id_cotizacion JOIN clientes cli ON cli.id = COALESCE(os.id_cliente_factura, cot.id_cliente) ORDER BY os.id DESC LIMIT 150")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $bancos = (new VentaModelo())->obtenerBancosActivos();

        $this->renderizar('ventas/vistas/notas_cobro_index', [
            'titulo' => 'Notas de Cobro (Prefacturas) - CYCSA',
            'notas' => $notas,
            'clientes' => $clientes,
            'ordenes' => $ordenes,
            'bancos' => $bancos,
            'estado' => $estado,
            'busqueda' => $busqueda,
            'exito' => $_SESSION['exito'] ?? null,
            'error' => $_SESSION['error'] ?? null,
        ]);
        unset($_SESSION['exito'], $_SESSION['error']);
    }

    public function guardar(Peticion $peticion, Respuesta $respuesta): void
    {
        $this->autorizar($respuesta, 'crear_editar');
        $datos = $peticion->obtenerDatos();
        $db = Conexion::obtenerInstancia();

        try {
            $idCliente = (int)($datos['id_cliente'] ?? 0);
            $idOs = !empty($datos['id_os']) ? (int)$datos['id_os'] : null;
            $idCot = null;

            $items = [];
            $descs = $datos['item_descripcion'] ?? [];
            $unis = $datos['item_unidad'] ?? [];
            $cants = $datos['item_cantidad'] ?? [];
            $precs = $datos['item_precio'] ?? [];

            if (is_array($descs)) {
                foreach ($descs as $i => $desc) {
                    $desc = trim((string)$desc);
                    if ($desc === '') continue;
                    $cant = max(0.01, (float)str_replace(',', '.', (string)($cants[$i] ?? 1)));
                    $prec = max(0.0, (float)str_replace(',', '.', (string)($precs[$i] ?? 0)));
                    $items[] = [
                        'descripcion' => $desc,
                        'unidad_medida' => trim((string)($unis[$i] ?? 'Unidad')) ?: 'Unidad',
                        'cantidad' => $cant,
                        'precio_unitario' => $prec,
                        'subtotal' => round($cant * $prec, 2),
                    ];
                }
            }

            // Si se vinculó una O/S y no se escribieron ítems manuales, cargar detalles de la cotización
            if ($idOs) {
                $stOs = $db->prepare("SELECT os.id_cotizacion, COALESCE(os.id_cliente_factura, cot.id_cliente) AS id_cli FROM ordenes_servicio os JOIN cotizaciones cot ON cot.id = os.id_cotizacion WHERE os.id = :id LIMIT 1");
                $stOs->execute(['id' => $idOs]);
                $osRow = $stOs->fetch(PDO::FETCH_ASSOC);
                if ($osRow) {
                    $idCot = (int)$osRow['id_cotizacion'];
                    if ($idCliente <= 0) {
                        $idCliente = (int)$osRow['id_cli'];
                    }
                    if ($items === []) {
                        $stDet = $db->prepare("SELECT cd.id AS id_detalle_cotizacion, cd.descripcion_ensayo AS descripcion, COALESCE(NULLIF(cd.unidad_medida,''), p.unidad_medida, 'Unidad') AS unidad_medida, cd.cantidad, cd.precio_unitario, cd.subtotal FROM cotizacion_detalles cd LEFT JOIN productos p ON p.id = cd.id_producto WHERE cd.id_cotizacion = :id ORDER BY cd.id ASC");
                        $stDet->execute(['id' => $idCot]);
                        $items = $stDet->fetchAll(PDO::FETCH_ASSOC) ?: [];
                    }
                }
            }

            $res = NotasCobroServicio::crearNotaCobro($db, [
                'id_cliente' => $idCliente,
                'id_os' => $idOs,
                'id_cotizacion' => $idCot,
                'fecha_emision' => trim((string)($datos['fecha_emision'] ?? date('Y-m-d'))),
                'fecha_limite' => trim((string)($datos['fecha_limite'] ?? '')),
                'periodo_desde' => trim((string)($datos['periodo_desde'] ?? '')),
                'periodo_hasta' => trim((string)($datos['periodo_hasta'] ?? '')),
                'tasa_cambio' => (float)str_replace(',', '.', (string)($datos['tasa_cambio'] ?? 36.6243)),
                'exonerada' => !empty($datos['exonerada']) ? 1 : 0,
                'numero_exoneracion' => trim((string)($datos['numero_exoneracion'] ?? '')),
                'observaciones' => trim((string)($datos['observaciones'] ?? '')),
                'items' => $items,
            ]);

            $_SESSION['exito'] = "Nota de Cobro #{$res['numero']} generada sin impacto contable (C$ " . number_format((float)$res['total'], 2) . ').';
        } catch (\Throwable $e) {
            $_SESSION['error'] = 'Error al crear Nota de Cobro: ' . $e->getMessage();
        }

        $respuesta->redirigir('/Cycsa/publico/ventas/notas-cobro');
    }

    public function facturar(Peticion $peticion, Respuesta $respuesta): void
    {
        $this->autorizar($respuesta, 'crear_editar');
        $datos = $peticion->obtenerDatos();
        $idNota = (int)($datos['id_nota_cobro'] ?? 0);

        try {
            $db = Conexion::obtenerInstancia();
            $res = NotasCobroServicio::facturarNotaCobro($db, $idNota, [
                'serie' => strtoupper(trim((string)($datos['serie'] ?? 'A'))) ?: 'A',
                'codigo_completo' => trim((string)($datos['factura_numero'] ?? '')),
                'fecha_emision' => trim((string)($datos['fecha_emision'] ?? date('Y-m-d'))),
                'metodo_pago' => strtolower(trim((string)($datos['metodo_pago'] ?? 'credito'))),
                'dias_credito' => isset($datos['dias_credito']) && $datos['dias_credito'] !== '' ? (int)$datos['dias_credito'] : null,
                'id_banco_cuenta' => (int)($datos['id_banco_cuenta'] ?? 0),
                'referencia' => trim((string)($datos['referencia'] ?? '')),
            ]);
            $_SESSION['exito'] = "Nota de Cobro #{$res['nota_numero']} convertida a Factura {$res['factura']['codigo_completo']} y cerrada correctamente.";
        } catch (\Throwable $e) {
            $_SESSION['error'] = 'No se pudo facturar la nota de cobro: ' . $e->getMessage();
        }

        $respuesta->redirigir('/Cycsa/publico/ventas/notas-cobro');
    }

    public function imprimir(Peticion $peticion, Respuesta $respuesta): void
    {
        $this->autorizar($respuesta);
        $idNota = (int)($_GET['id'] ?? 0);
        $db = Conexion::obtenerInstancia();

        $st = $db->prepare("
            SELECT n.*, cli.nombre_razon_social AS cliente_nombre, cli.numero_ruc AS cliente_ruc,
                   cli.direccion AS cliente_direccion, cli.telefono AS cliente_telefono, cli.email AS cliente_email,
                   os.codigo_os, os.nombre_proyecto, cot.codigo AS cot_codigo,
                   f.codigo_completo AS factura_codigo
            FROM notas_cobro n
            JOIN clientes cli ON cli.id = n.id_cliente
            LEFT JOIN ordenes_servicio os ON os.id = n.id_os
            LEFT JOIN cotizaciones cot ON cot.id = n.id_cotizacion
            LEFT JOIN facturas f ON f.id = n.id_factura_generada
            WHERE n.id = :id LIMIT 1
        ");
        $st->execute(['id' => $idNota]);
        $nota = $st->fetch(PDO::FETCH_ASSOC);
        if (!$nota) {
            $_SESSION['error'] = 'Nota de cobro no encontrada.';
            $respuesta->redirigir('/Cycsa/publico/ventas/notas-cobro');
            return;
        }

        $stDet = $db->prepare("SELECT * FROM nota_cobro_detalles WHERE id_nota_cobro = :id ORDER BY orden ASC, id ASC");
        $stDet->execute(['id' => $idNota]);
        $detalles = $stDet->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $reporteFinalizacion = NotasCobroServicio::obtenerReporteFinalizacionResultados(
            $db,
            (int)$nota['id_cliente'],
            $nota['periodo_desde'] ?: date('Y-m-01', strtotime($nota['fecha_emision'])),
            $nota['periodo_hasta'] ?: date('Y-m-t', strtotime($nota['fecha_emision']))
        );

        require dirname(__DIR__) . '/Vistas/nota_cobro_print.php';
        exit;
    }
}
