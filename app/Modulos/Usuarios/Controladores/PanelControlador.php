<?php

namespace Cycsa\Modulos\Usuarios\Controladores;

use Cycsa\Nucleo\ControladorBase;
use Cycsa\Nucleo\Peticion;
use Cycsa\Nucleo\Respuesta;
use Cycsa\Nucleo\Conexion;
use PDO;

class PanelControlador extends ControladorBase {
    
    public function index(Peticion $peticion, Respuesta $respuesta) {
        // 🔒 BARRERA DE SEGURIDAD: Si no hay sesión, lo mandamos al login
        if (!isset($_SESSION['usuario_id'])) {
            $respuesta->redirigir('/Cycsa/publico/login');
            return;
        }

        $esAdmin = (($_SESSION['usuario_rol'] ?? 0) == 1);
        
        // Construir cajón de aplicaciones según los permisos del usuario
        $cajon_aplicaciones = [];
        
        // 1. Cotizaciones y Gestión Comercial
        if (tienePermiso('cotizaciones', 'ver')) {
            $cajon_aplicaciones[] = [
                'key' => 'cotizaciones',
                'nombre' => 'Cotizaciones',
                'link' => '/Cycsa/publico/cotizaciones',
                'icon' => 'fa-solid fa-file-invoice-dollar',
                'desc' => 'Creación y seguimiento de propuestas comerciales.',
                'color' => 'linear-gradient(135deg, #d97706, #b45309)', // Naranja
            ];
        }
        if (tienePermiso('ordenes_servicio', 'ver')) {
            $cajon_aplicaciones[] = [
                'key' => 'ordenes_servicio',
                'nombre' => 'Órdenes de Servicio',
                'link' => '/Cycsa/publico/ordenes-servicio',
                'icon' => 'fa-solid fa-file-contract',
                'desc' => 'Gestión de órdenes CYCSA-RG-FM-39 V1, logística de campo y registro de Hojas RT-FM-13.',
                'color' => 'linear-gradient(135deg, #103487, #1e40af)', // Azul CYCSA
            ];
        }
        if (tienePermiso('ventas', 'ver')) {
            $cajon_aplicaciones[] = [
                'key' => 'ventas',
                'nombre' => 'Ventas',
                'link' => '/Cycsa/publico/ventas',
                'icon' => 'fa-solid fa-cash-register',
                'desc' => 'Facturación, cobros, preimpreso 6399 y seguimiento de saldos de órdenes de servicio.',
                'color' => 'linear-gradient(135deg, #059669, #047857)',
            ];
            $cajon_aplicaciones[] = [
                'key' => 'notas_cobro',
                'nombre' => 'Notas de Cobro',
                'link' => '/Cycsa/publico/ventas/notas-cobro',
                'icon' => 'fa-solid fa-file-invoice',
                'desc' => 'Prefacturas mensuales y exoneradas (#AAAAMMNNN) sin asiento contable y conversión a factura.',
                'color' => 'linear-gradient(135deg, #0d9488, #0f766e)',
            ];
        }
        // 2. Captura Técnica deshabilitada temporalmente (consolidada dentro del módulo Laboratorio)
        $esTecCiegoPanel = function_exists('esTecnicoCiegoISO17025') && esTecnicoCiegoISO17025();
        // 2.1 Operaciones LIMS (Revisión de informes emitidos por Laboratorio y aprobación final)
        if (tienePermiso('operaciones', 'ver') && !$esTecCiegoPanel) {
            $cajon_aplicaciones[] = [
                'key' => 'operaciones',
                'nombre' => 'Operaciones LIMS',
                'link' => '/Cycsa/publico/operaciones',
                'icon' => 'fa-solid fa-gears',
                'desc' => 'Revisión y aprobación de informes individuales y consolidados emitidos por Laboratorio.',
                'color' => 'linear-gradient(135deg, #0284c7, #0369a1)',
            ];
        }
        if (tienePermiso('control_calidad', 'ver')) {
            $cajon_aplicaciones[] = [
                'key' => 'control_calidad',
                'nombre' => 'Control de Calidad',
                'link' => '/Cycsa/publico/control-calidad',
                'icon' => 'fa-solid fa-code-compare',
                'desc' => 'Comparación y dictamen de muestras originales contra sus réplicas -CR y metrología.',
                'color' => 'linear-gradient(135deg, #0f766e, #115e59)',
            ];
        }
        // 4. Laboratorio (Captura Técnica, Ensayos, Rupturas e Informes)
        if (tienePermiso('laboratorio', 'ver') || $esTecCiegoPanel) {
            $cajon_aplicaciones[] = [
                'key' => 'laboratorio',
                'nombre' => 'Laboratorio',
                'link' => '/Cycsa/publico/laboratorio',
                'icon' => 'fa-solid fa-flask',
                'desc' => 'Captura técnica, ensayo conjunto por fecha, hoja RT-FM-60 y emisión de informes individuales o consolidados.',
                'color' => 'linear-gradient(135deg, #7c3aed, #5b21b6)', // Morado
            ];
        }
        if (tienePermiso('equipos_bodegas', 'ver')) {
            $cajon_aplicaciones[] = [
                'key' => 'equipos_bodegas',
                'nombre' => 'Bodegas y Traslados',
                'link' => '/Cycsa/publico/equipos-bodegas',
                'icon' => 'fa-solid fa-warehouse',
                'desc' => 'Ubicación de equipos de laboratorio y traslados entre obra y central.',
                'color' => 'linear-gradient(135deg, #0369a1, #0c4a6e)',
            ];
        }
        if (tienePermiso('hojas_campo', 'ver') || tienePermiso('operaciones', 'ver') || tienePermiso('recepcion', 'ver')) {
            $cajon_aplicaciones[] = [
                'key' => 'hojas_campo',
                'nombre' => 'Hojas de Campo',
                'link' => '/Cycsa/publico/hojas-campo',
                'icon' => 'fa-solid fa-clipboard-list',
                'desc' => 'Inventario de talonarios, asignación a técnicos, devoluciones a bodega y alertas de consecutivos.',
                'color' => 'linear-gradient(135deg, #1F3864, #0f172a)',
            ];
        }

        // 4.1 Compras y Proveedores
        if (tienePermiso('compras', 'ver')) {
            $cajon_aplicaciones[] = [
                'key' => 'compras',
                'nombre' => 'Compras y Proveedores',
                'link' => '/Cycsa/publico/compras/proveedores',
                'icon' => 'fa-solid fa-cart-shopping',
                'desc' => 'Gestión de proveedores calificados ISO 17025, órdenes de compra y recepciones.',
                'color' => 'linear-gradient(135deg, #ea580c, #c2410c)',
            ];
        }

        // 4.2 Inventario y Kárdex
        if (tienePermiso('inventario', 'ver')) {
            $cajon_aplicaciones[] = [
                'key' => 'inventario',
                'nombre' => 'Inventario y Kárdex',
                'link' => '/Cycsa/publico/inventario',
                'icon' => 'fa-solid fa-boxes-stacked',
                'desc' => 'Control de existencias, lotes, caducidades y consumos PEPS/FIFO por ensayo.',
                'color' => 'linear-gradient(135deg, #0d9488, #0f766e)',
            ];
        }
        // 5. Contabilidad ERP
        if (tienePermiso('contabilidad', 'ver')) {
            $cajon_aplicaciones[] = [
                'key' => 'contabilidad',
                'nombre' => 'Contabilidad ERP',
                'link' => '/Cycsa/publico/contabilidad/cuentas',
                'icon' => 'fa-solid fa-calculator',
                'desc' => 'Catálogo de cuentas, diario y estados contables.',
                'color' => 'linear-gradient(135deg, #db2777, #be185d)', // Rosado
            ];
            $cajon_aplicaciones[] = [
                'key' => 'cartera',
                'nombre' => 'Informe de Cartera (C$)',
                'link' => '/Cycsa/publico/contabilidad/cartera',
                'icon' => 'fa-solid fa-briefcase',
                'desc' => 'Cartera en Córdobas por fecha de corte, agrupación por vendedor, abonos reales y exportación XLSX.',
                'color' => 'linear-gradient(135deg, #9d174d, #831843)',
            ];
        }
        // 5.1 Nómina & RRHH
        if (tienePermiso('nomina', 'ver')) {
            $cajon_aplicaciones[] = [
                'key' => 'nomina',
                'nombre' => 'Nómina & RRHH',
                'link' => '/Cycsa/publico/nomina',
                'icon' => 'fa-solid fa-file-invoice-dollar',
                'desc' => 'Colaboradores, anticipos, nómina y provisiones laborales.',
                'color' => 'linear-gradient(135deg, #0284c7, #0369a1)',
            ];
        }

        // 5.2 Activos Fijos
        if (tienePermiso('activos_fijos', 'ver')) {
            $cajon_aplicaciones[] = [
                'key' => 'activos_fijos',
                'nombre' => 'Activos Fijos',
                'link' => '/Cycsa/publico/activos-fijos',
                'icon' => 'fa-solid fa-truck-ramp-box',
                'desc' => 'Inventario de activos, vida útil y depreciación en línea recta.',
                'color' => 'linear-gradient(135deg, #4f46e5, #3730a3)',
            ];
        }

        // 5.3 Préstamos Bancarios
        if (tienePermiso('prestamos', 'ver')) {
            $cajon_aplicaciones[] = [
                'key' => 'prestamos',
                'nombre' => 'Préstamos Bancarios',
                'link' => '/Cycsa/publico/prestamos',
                'icon' => 'fa-solid fa-building-columns',
                'desc' => 'Control de financiamiento, amortización francesa (cuota nivelada) y pagos.',
                'color' => 'linear-gradient(135deg, #6366f1, #4f46e5)',
            ];
        }

        // 5.4 Proyectos y Obras
        if (tienePermiso('proyectos', 'ver')) {
            $cajon_aplicaciones[] = [
                'key' => 'proyectos',
                'nombre' => 'Proyectos y Obras',
                'link' => '/Cycsa/publico/proyectos',
                'icon' => 'fa-solid fa-helmet-safety',
                'desc' => 'Órdenes de obra, presupuestos y agregación transversal de costos directos.',
                'color' => 'linear-gradient(135deg, #334155, #1e293b)',
            ];
        }

        // 6. Centro de Reportes CYCSA
        if (tienePermiso('reportes', 'ver')) {
            $cajon_aplicaciones[] = [
                'key' => 'reportes',
                'nombre' => 'Centro de Reportes',
                'link' => '/Cycsa/publico/reportes',
                'icon' => 'fa-solid fa-chart-pie',
                'desc' => 'Mini-módulos de seguimiento con KPIs, PDFs oficiales (RT-FM-13, 40 B, 60) y Excel (.xlsx).',
                'color' => 'linear-gradient(135deg, #0f172a, #103487)',
            ];
        }

        // 6.1 Remisiones de Informes (RG-FM-41 / RLAB) y Control PT-13 ISO 17025
        if (tienePermiso('ordenes_servicio', 'ver') || tienePermiso('operaciones', 'ver') || tienePermiso('recepcion', 'ver')) {
            $cajon_aplicaciones[] = [
                'key' => 'remisiones',
                'nombre' => 'Remisiones y PT-13',
                'link' => '/Cycsa/publico/remisiones',
                'icon' => 'fa-solid fa-file-export',
                'desc' => 'Remisiones de entrega RG-FM-41 (RLAB), checklist RT-FM-65 y control de informes PT-13.',
                'color' => 'linear-gradient(135deg, #0f766e, #103487)',
            ];
        }

        // 6. Productos / Ensayos
        if (tienePermiso('productos', 'ver')) {
            $cajon_aplicaciones[] = [
                'key' => 'productos',
                'nombre' => 'Productos / Ensayos',
                'link' => '/Cycsa/publico/productos',
                'icon' => 'fa-solid fa-flask-vial',
                'desc' => 'Catálogo de ensayos de laboratorio y tarifas.',
                'color' => 'linear-gradient(135deg, #059669, #047857)', // Verde
            ];
        }
        // 7. Clientes
        if (tienePermiso('clientes', 'ver')) {
            $cajon_aplicaciones[] = [
                'key' => 'clientes',
                'nombre' => 'Clientes',
                'link' => '/Cycsa/publico/clientes',
                'icon' => 'fa-solid fa-address-book',
                'desc' => 'Gestión y catálogo de clientes comerciales.',
                'color' => 'linear-gradient(135deg, #2563eb, #1d4ed8)', // Azul
            ];
        }
        // 8. Usuarios (solo para administradores)
        if ($esAdmin) {
            $cajon_aplicaciones[] = [
                'key' => 'usuarios',
                'nombre' => 'Gestión de Usuarios',
                'link' => '/Cycsa/publico/usuarios',
                'icon' => 'fa-solid fa-users',
                'desc' => 'Administración de usuarios, roles y accesos.',
                'color' => 'linear-gradient(135deg, #475569, #334155)', // Slate
            ];
        }
        
        // 9. Ajustes y Bitácora solo para administradores
        if ($esAdmin) {
            $cajon_aplicaciones[] = [
                'key' => 'configuracion',
                'nombre' => 'Condiciones Comerciales',
                'link' => '/Cycsa/publico/configuracion',
                'icon' => 'fa-solid fa-sliders',
                'desc' => 'Parámetros del sistema, vehículos y técnicos.',
                'color' => 'linear-gradient(135deg, #0d9488, #0f766e)', // Teal
            ];
            $cajon_aplicaciones[] = [
                'key' => 'bitacora',
                'nombre' => 'Bitácora de Auditoría',
                'link' => '/Cycsa/publico/panel/bitacora',
                'icon' => 'fa-solid fa-list-check',
                'desc' => 'Historial de auditoría interna de actividades.',
                'color' => 'linear-gradient(135deg, #e11d48, #be123c)', // Rojo
            ];
        }

        // 10. Plantillas y Formatos ISO 17025
        if (tienePermiso('plantillas', 'ver')) {
            $cajon_aplicaciones[] = [
                'key' => 'plantillas',
                'nombre' => 'Plantillas de Ensayos',
                'link' => '/Cycsa/publico/plantillas',
                'icon' => 'fa-solid fa-shapes',
                'desc' => 'Configurador dinámico ISO 17025, lienzo visual, fórmulas y versiones.',
                'color' => 'linear-gradient(135deg, #103487, #2563eb)',
            ];
            $cajon_aplicaciones[] = [
                'key' => 'formatos_pdf',
                'nombre' => 'Formatos e Informes PDF',
                'link' => '/Cycsa/publico/configuracion/plantillas-ensayos',
                'icon' => 'fa-solid fa-file-pdf',
                'desc' => 'Live Studio RT-FM-22, orientación, reordenamiento y métodos ASTM.',
                'color' => 'linear-gradient(135deg, #b91c1c, #991b1b)',
            ];
        }

        // Aplicar orden personalizado del Cajón de Aplicaciones (preferencia personal > orden global > defecto)
        $tieneOrdenPersonalizado = false;
        $tieneOrdenGlobal = false;
        try {
            $dbOrden = Conexion::obtenerInstancia();
            $infoOrden = self::obtenerOrdenCajonParaUsuario($dbOrden, (int)($_SESSION['usuario_id'] ?? 0));
            $tieneOrdenPersonalizado = !empty($infoOrden['tiene_personal']);
            $tieneOrdenGlobal = !empty($infoOrden['tiene_global']);
            if (!empty($infoOrden['orden'])) {
                $cajon_aplicaciones = self::aplicarOrdenPersonalizado($cajon_aplicaciones, $infoOrden['orden']);
            }
        } catch (\Throwable $e) {
            error_log("PanelControlador orden cajón: " . $e->getMessage());
        }

        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        // Si no tiene aplicaciones habilitadas, permitimos cargar el panel informando la falta de módulos asignados.

        // Valores por defecto
        $total_cotizaciones = 0;
        $total_clientes = 0;
        $total_monto_aprobado = 0.0;
        $total_en_revision = 0;
        $distribucion_estados = [];
        $tendencia_mensual = [];
        $top_clientes = [];
        $prioridades_dist = [
            'Alta' => 0,
            'Media' => 0,
            'Normal' => 0
        ];
        $recientes = [];

        // Consultas exclusivas para el Administrador (Analíticas del Dashboard)
        if ($esAdmin) {
            try {
                $db = Conexion::obtenerInstancia();
                
                // 1. KPI metrics
                $stmt = $db->query("SELECT COUNT(*) FROM cotizaciones");
                $total_cotizaciones = (int) $stmt->fetchColumn();
                
                $stmt = $db->query("SELECT COUNT(DISTINCT id_cliente) FROM cotizaciones");
                $total_clientes = (int) $stmt->fetchColumn();
                
                $stmt = $db->query("SELECT SUM(total) FROM cotizaciones WHERE estado IN ('Aprobada por Cliente', 'Aprobada Internamente', 'Enviada al Cliente')");
                $total_monto_aprobado = (float) ($stmt->fetchColumn() ?? 0.0);
                
                $stmt = $db->query("SELECT COUNT(*) FROM cotizaciones WHERE estado = 'En Revision'");
                $total_en_revision = (int) $stmt->fetchColumn();
                
                // 2. Status Distribution
                $stmt = $db->query("SELECT estado, COUNT(*) as cantidad FROM cotizaciones GROUP BY estado");
                $distribucion_estados = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                // 3. Monthly Trend (last 6 months)
                $meses_es = [
                    '01' => 'Ene', '02' => 'Feb', '03' => 'Mar', '04' => 'Abr', '05' => 'May', '06' => 'Jun',
                    '07' => 'Jul', '08' => 'Ago', '09' => 'Sep', '10' => 'Oct', '11' => 'Nov', '12' => 'Dic'
                ];
                
                for ($i = 5; $i >= 0; $i--) {
                    $timestamp = strtotime("-$i months");
                    $mes_key = date('Y-m', $timestamp);
                    $num_mes = date('m', $timestamp);
                    $tendencia_mensual[$mes_key] = [
                        'mes' => $mes_key,
                        'nombre_mes' => $meses_es[$num_mes] ?? date('M', $timestamp),
                        'total' => 0.0,
                        'cantidad' => 0
                    ];
                }
                
                $fecha_limite = date('Y-m-01', strtotime('-5 months')) . ' 00:00:00';
                $sql_trend = "SELECT DATE_FORMAT(fecha_creacion, '%Y-%m') as mes, SUM(total) as total, COUNT(*) as cantidad 
                              FROM cotizaciones 
                              WHERE fecha_creacion >= :fecha_limite
                              GROUP BY DATE_FORMAT(fecha_creacion, '%Y-%m')";
                $stmt = $db->prepare($sql_trend);
                $stmt->execute(['fecha_limite' => $fecha_limite]);
                $resultados_trend = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                foreach ($resultados_trend as $row) {
                    $mes = $row['mes'];
                    if (isset($tendencia_mensual[$mes])) {
                        $tendencia_mensual[$mes]['total'] = (float)$row['total'];
                        $tendencia_mensual[$mes]['cantidad'] = (int)$row['cantidad'];
                    }
                }
                $tendencia_mensual = array_values($tendencia_mensual);
                
                // 4. Top Clients (Top 5 clients)
                $sql_top_clients = "SELECT cl.nombre_razon_social as cliente, SUM(c.total) as total_monto, COUNT(c.id) as cantidad_cotizaciones
                                    FROM cotizaciones c
                                    INNER JOIN clientes cl ON c.id_cliente = cl.id
                                    GROUP BY c.id_cliente, cl.nombre_razon_social
                                    ORDER BY total_monto DESC
                                    LIMIT 5";
                $stmt = $db->query($sql_top_clients);
                $top_clientes = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                // 5. Priority Distribution
                $stmt = $db->query("SELECT prioridad, COUNT(*) as cantidad FROM cotizaciones GROUP BY prioridad");
                $resultados_prioridad = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                foreach ($resultados_prioridad as $row) {
                    $prio = $row['prioridad'];
                    if (isset($prioridades_dist[$prio])) {
                        $prioridades_dist[$prio] = (int)$row['cantidad'];
                    }
                }
                
                // 6. Recent Activity
                $sql_recent = "SELECT c.codigo, c.total, c.estado, c.fecha_creacion, cl.nombre_razon_social as cliente
                               FROM cotizaciones c
                               INNER JOIN clientes cl ON c.id_cliente = cl.id
                               ORDER BY c.fecha_creacion DESC, c.id DESC
                               LIMIT 5";
                $stmt = $db->query($sql_recent);
                $recientes = $stmt->fetchAll(PDO::FETCH_ASSOC);
            } catch (\Exception $e) {
                error_log("Error al cargar KPIs del dashboard: " . $e->getMessage());
            }
        }
        
        // Mostramos la vista del panel y le pasamos los datos del usuario y del dashboard
        $this->renderizar('usuarios/vistas/panel', [
            'titulo' => 'Panel de Control - Cycsa',
            'nombre' => $_SESSION['usuario_nombre'],
            'rol_id' => $_SESSION['usuario_rol'],
            'esAdmin' => $esAdmin,
            'cajon_aplicaciones' => $cajon_aplicaciones,
            'tiene_orden_personalizado' => $tieneOrdenPersonalizado,
            'tiene_orden_global' => $tieneOrdenGlobal,
            'csrf_token' => $_SESSION['csrf_token'] ?? '',
            'kpis' => [
                'total_cotizaciones' => $total_cotizaciones,
                'total_clientes' => $total_clientes,
                'total_monto_aprobado' => $total_monto_aprobado,
                'total_en_revision' => $total_en_revision
            ],
            'distribucion_estados' => $distribucion_estados,
            'tendencia_mensual' => $tendencia_mensual,
            'top_clientes' => $top_clientes,
            'distribucion_prioridad' => $prioridades_dist,
            'recientes' => $recientes
        ]);
    }

    /**
     * Garantiza la existencia de la tabla de orden del Cajón de Aplicaciones.
     * id_usuario = 0 almacena el orden global predeterminado; id_usuario > 0 almacena la preferencia personal.
     */
    public static function asegurarTablaOrdenCajon(PDO $db): void {
        $db->exec("
            CREATE TABLE IF NOT EXISTS `cajon_aplicaciones_orden` (
                `id_usuario` INT NOT NULL,
                `orden_json` TEXT NOT NULL,
                `actualizado_por` INT NULL,
                `actualizado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id_usuario`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    /**
     * Normaliza una lista de claves de módulo (solo slugs válidos, sin duplicados).
     *
     * @param mixed $raw
     * @return array<int, string>
     */
    public static function normalizarOrdenClaves($raw): array {
        if (is_string($raw)) {
            $dec = json_decode($raw, true);
            $raw = is_array($dec) ? $dec : [];
        }
        if (!is_array($raw)) {
            return [];
        }
        $limpias = [];
        $vistos = [];
        foreach ($raw as $item) {
            if (!is_string($item) && !is_int($item)) {
                continue;
            }
            $slug = strtolower(trim((string)$item));
            if ($slug === '' || !preg_match('/^[a-z0-9_-]{1,64}$/', $slug)) {
                continue;
            }
            if (!isset($vistos[$slug])) {
                $vistos[$slug] = true;
                $limpias[] = $slug;
            }
        }
        return $limpias;
    }

    /**
     * Aplica un orden personalizado sobre la lista de aplicaciones permitidas del usuario.
     * Respeta RBAC (nunca agrega módulos no permitidos) y conserva al final cualquier módulo nuevo.
     *
     * @param array<int, array<string, mixed>> $apps
     * @param array<int, string> $ordenGuardado
     * @return array<int, array<string, mixed>>
     */
    public static function aplicarOrdenPersonalizado(array $apps, array $ordenGuardado): array {
        $clavesOrden = self::normalizarOrdenClaves($ordenGuardado);
        if (empty($clavesOrden) || count($apps) <= 1) {
            return array_values($apps);
        }

        $porClave = [];
        $sinClave = [];
        foreach ($apps as $app) {
            $k = strtolower(trim((string)($app['key'] ?? '')));
            if ($k === '') {
                $sinClave[] = $app;
            } else {
                $porClave[$k] = $app;
            }
        }

        $resultado = [];
        $usados = [];
        foreach ($clavesOrden as $k) {
            if (isset($porClave[$k]) && !isset($usados[$k])) {
                $resultado[] = $porClave[$k];
                $usados[$k] = true;
            }
        }
        foreach ($apps as $app) {
            $k = strtolower(trim((string)($app['key'] ?? '')));
            if ($k !== '' && !isset($usados[$k])) {
                $resultado[] = $app;
                $usados[$k] = true;
            }
        }
        foreach ($sinClave as $app) {
            $resultado[] = $app;
        }
        return $resultado;
    }

    /**
     * Consulta el orden vigente para el usuario (prioridad: personal > global > defecto).
     *
     * @return array{orden: array<int, string>, tiene_personal: bool, tiene_global: bool}
     */
    public static function obtenerOrdenCajonParaUsuario(PDO $db, int $idUsuario): array {
        $res = ['orden' => [], 'tiene_personal' => false, 'tiene_global' => false];
        try {
            $chk = $db->query("SHOW TABLES LIKE 'cajon_aplicaciones_orden'");
            if (!$chk || !$chk->fetch(PDO::FETCH_COLUMN)) {
                return $res;
            }
            $stmt = $db->prepare("SELECT id_usuario, orden_json FROM cajon_aplicaciones_orden WHERE id_usuario IN (0, :uid)");
            $stmt->execute(['uid' => max(0, $idUsuario)]);
            $filas = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $ordenPersonal = [];
            $ordenGlobal = [];
            foreach ($filas as $f) {
                $uidRow = (int)($f['id_usuario'] ?? -1);
                $arr = self::normalizarOrdenClaves($f['orden_json'] ?? '');
                if ($uidRow === $idUsuario && $idUsuario > 0 && !empty($arr)) {
                    $ordenPersonal = $arr;
                    $res['tiene_personal'] = true;
                } elseif ($uidRow === 0 && !empty($arr)) {
                    $ordenGlobal = $arr;
                    $res['tiene_global'] = true;
                }
            }
            $res['orden'] = !empty($ordenPersonal) ? $ordenPersonal : $ordenGlobal;
        } catch (\Throwable $e) {
            return $res;
        }
        return $res;
    }

    /**
     * Endpoint AJAX (POST /panel/guardar-orden-cajon) para guardar o restablecer el orden de módulos.
     */
    public function guardarOrdenCajon(Peticion $peticion, Respuesta $respuesta): void {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        $idUsuario = (int)($_SESSION['usuario_id'] ?? 0);
        if ($idUsuario <= 0) {
            $respuesta->enviarJson(['status' => 'error', 'message' => 'Sesión no autenticada o expirada.'], 401);
            return;
        }

        $datos = $peticion->obtenerDatos();
        $csrfRecibido = (string)($datos['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
        $csrfSesion = (string)($_SESSION['csrf_token'] ?? '');
        if ($csrfSesion === '' || $csrfRecibido === '' || !hash_equals($csrfSesion, $csrfRecibido)) {
            $respuesta->enviarJson(['status' => 'error', 'message' => 'Token CSRF inválido o sesión expirada.'], 403);
            return;
        }

        $esAdmin = ((int)($_SESSION['usuario_rol'] ?? 0) === 1);
        $accion = strtolower(trim((string)($datos['accion'] ?? 'guardar')));
        $aplicarGlobal = $esAdmin && !empty($datos['aplicar_global']) && (string)$datos['aplicar_global'] !== '0';

        try {
            $db = Conexion::obtenerInstancia();
            self::asegurarTablaOrdenCajon($db);

            if ($accion === 'restablecer') {
                $stmtDel = $db->prepare("DELETE FROM cajon_aplicaciones_orden WHERE id_usuario = :uid");
                $stmtDel->execute(['uid' => $idUsuario]);
                if ($aplicarGlobal) {
                    $db->exec("DELETE FROM cajon_aplicaciones_orden WHERE id_usuario = 0");
                }
                $respuesta->enviarJson([
                    'status' => 'success',
                    'message' => $aplicarGlobal
                        ? 'Orden del Cajón de Aplicaciones restablecido para todos los usuarios.'
                        : 'Orden personal del Cajón de Aplicaciones restablecido al valor predeterminado.',
                ]);
                return;
            }

            $ordenLimpio = self::normalizarOrdenClaves($datos['orden'] ?? ($datos['orden_json'] ?? []));
            if (empty($ordenLimpio)) {
                $respuesta->enviarJson(['status' => 'error', 'message' => 'Debe proporcionar al menos un módulo para guardar el orden.'], 422);
                return;
            }

            $jsonOrden = json_encode($ordenLimpio, JSON_UNESCAPED_UNICODE);
            $sqlUpsert = "
                INSERT INTO cajon_aplicaciones_orden (id_usuario, orden_json, actualizado_por)
                VALUES (:uid, :orden_json, :por)
                ON DUPLICATE KEY UPDATE orden_json = VALUES(orden_json), actualizado_por = VALUES(actualizado_por)
            ";
            $stmtUp = $db->prepare($sqlUpsert);
            $stmtUp->execute([
                'uid' => $idUsuario,
                'orden_json' => $jsonOrden,
                'por' => $idUsuario,
            ]);

            if ($aplicarGlobal) {
                $stmtUp->execute([
                    'uid' => 0,
                    'orden_json' => $jsonOrden,
                    'por' => $idUsuario,
                ]);
            }

            $respuesta->enviarJson([
                'status' => 'success',
                'orden' => $ordenLimpio,
                'global_aplicado' => $aplicarGlobal,
                'message' => $aplicarGlobal
                    ? 'Orden guardado para tu cuenta y aplicado como predeterminado para todos los usuarios.'
                    : 'Orden del Cajón de Aplicaciones guardado correctamente.',
            ]);
        } catch (\Throwable $e) {
            error_log("PanelControlador guardarOrdenCajon: " . $e->getMessage());
            $respuesta->enviarJson(['status' => 'error', 'message' => 'No se pudo guardar el orden del Cajón de Aplicaciones.'], 500);
        }
    }

    public function bitacora(Peticion $peticion, Respuesta $respuesta) {
        // 🔒 BARRERA DE SEGURIDAD: Solo Administradores (rol 1)
        if (!isset($_SESSION['usuario_id']) || ($_SESSION['usuario_rol'] ?? 0) != 1) {
            $respuesta->redirigir('/Cycsa/publico/panel');
            return;
        }
        
        $db = Conexion::obtenerInstancia();
        
        // Obtener filtros de la URL
        $busqueda = $_GET['q'] ?? '';
        $modulo_sel = $_GET['modulo'] ?? '';
        $usuario_sel = $_GET['usuario'] ?? '';
        $entidad_sel = trim((string)($_GET['entidad_tipo'] ?? ''));
        $accion_sel = trim((string)($_GET['accion'] ?? ''));
        $fecha_desde = trim((string)($_GET['desde'] ?? ''));
        $fecha_hasta = trim((string)($_GET['hasta'] ?? ''));
        $id_os_sel = (int)($_GET['id_os'] ?? 0);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha_desde)) {
            $fecha_desde = '';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha_hasta)) {
            $fecha_hasta = '';
        }
        $columnasEntidad = function_exists('bitacoraColumnasEntidadDisponibles') && bitacoraColumnasEntidadDisponibles($db);
        
        // Construir la consulta con filtros. Solo lectura: no hay UPDATE/DELETE de bitácora.
        $sql = "SELECT b.* 
                FROM bitacora b
                WHERE 1=1";
        
        $params = [];
        
        if (!empty($busqueda)) {
            $sql .= " AND (b.descripcion LIKE :q_desc OR b.usuario_nombre LIKE :q_nom OR b.accion LIKE :q_acc OR b.ip LIKE :q_ip)";
            $like = '%' . trim($busqueda) . '%';
            $params['q_desc'] = $like;
            $params['q_nom'] = $like;
            $params['q_acc'] = $like;
            $params['q_ip'] = $like;
        }
        
        if (!empty($modulo_sel)) {
            $sql .= " AND b.modulo = :modulo";
            $params['modulo'] = $modulo_sel;
        }
        
        if (!empty($usuario_sel)) {
            $sql .= " AND b.id_usuario = :usuario";
            $params['usuario'] = (int)$usuario_sel;
        }

        if ($accion_sel !== '') {
            $sql .= " AND b.accion = :accion";
            $params['accion'] = $accion_sel;
        }

        if ($fecha_desde !== '') {
            $sql .= " AND DATE(b.fecha_creacion) >= :desde";
            $params['desde'] = $fecha_desde;
        }

        if ($fecha_hasta !== '') {
            $sql .= " AND DATE(b.fecha_creacion) <= :hasta";
            $params['hasta'] = $fecha_hasta;
        }

        if ($columnasEntidad && $entidad_sel !== '') {
            $sql .= " AND b.entidad_tipo = :entidad_tipo";
            $params['entidad_tipo'] = $entidad_sel;
        }

        if ($columnasEntidad && $id_os_sel > 0) {
            $sql .= " AND b.id_os = :id_os";
            $params['id_os'] = $id_os_sel;
        }
        
        $entidad_id_sel = (int)($_GET['entidad_id'] ?? 0);
        if ($columnasEntidad && $entidad_id_sel > 0) {
            $sql .= " AND b.entidad_id = :entidad_id";
            $params['entidad_id'] = $entidad_id_sel;
        }

        // Paginación en SQL
        $porPagina = 50;
        $paginaActual = max(1, (int)($_GET['p'] ?? ($_GET['pagina'] ?? 1)));
        $offset = ($paginaActual - 1) * $porPagina;

        // Conteo total filtrado
        $sqlCount = "SELECT COUNT(*) FROM bitacora b WHERE 1=1" . substr($sql, strpos($sql, "WHERE 1=1") + 9);
        $stmtCount = $db->prepare($sqlCount);
        $stmtCount->execute($params);
        $totalFiltrados = (int)$stmtCount->fetchColumn();
        $totalPaginas = max(1, (int)ceil($totalFiltrados / $porPagina));

        $sql .= " ORDER BY b.id DESC LIMIT {$porPagina} OFFSET {$offset}";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Obtener lista de módulos únicos para el filtro
        $stmtMod = $db->query("SELECT DISTINCT modulo FROM bitacora ORDER BY modulo ASC");
        $modulos = $stmtMod->fetchAll(PDO::FETCH_COLUMN);
        
        // Obtener lista de usuarios para el filtro
        $stmtUsr = $db->query("SELECT id, nombre FROM usuarios ORDER BY nombre ASC");
        $usuarios = $stmtUsr->fetchAll(PDO::FETCH_ASSOC);

        // Calcular estadísticas rápidas para la bitacora
        $totalLogsStmt = $db->query("SELECT COUNT(*) FROM bitacora");
        $total_logs = (int) $totalLogsStmt->fetchColumn();
        
        $hoyStmt = $db->query("SELECT COUNT(*) FROM bitacora WHERE DATE(fecha_creacion) = CURDATE()");
        $logs_hoy = (int) $hoyStmt->fetchColumn();

        $usuariosActivosStmt = $db->query("SELECT COUNT(DISTINCT id_usuario) FROM bitacora WHERE id_usuario IS NOT NULL");
        $usuarios_activos = (int) $usuariosActivosStmt->fetchColumn();

        $alertasStmt = $db->query("SELECT COUNT(*) FROM bitacora WHERE accion LIKE '%rechazar%' OR accion LIKE '%devolver%' OR accion LIKE '%observar%'");
        $criticos = (int) $alertasStmt->fetchColumn();
        
        $this->renderizar('usuarios/vistas/bitacora', [
            'titulo' => 'Bitácora de Auditoría - Cycsa',
            'logs' => $logs,
            'modulos_disponibles' => $modulos,
            'usuarios_disponibles' => $usuarios,
            'busqueda' => $busqueda,
            'modulo_seleccionado' => $modulo_sel,
            'usuario_seleccionado' => $usuario_sel,
            'entidad_seleccionada' => $entidad_sel,
            'accion_seleccionada' => $accion_sel,
            'fecha_desde' => $fecha_desde,
            'fecha_hasta' => $fecha_hasta,
            'id_os_seleccionado' => $id_os_sel > 0 ? $id_os_sel : '',
            'columnas_entidad' => $columnasEntidad,
            'paginacion' => [
                'pagina' => $paginaActual,
                'por_pagina' => $porPagina,
                'total' => $totalFiltrados,
                'total_paginas' => $totalPaginas
            ],
            'stats' => [
                'total' => $total_logs,
                'hoy' => $logs_hoy,
                'usuarios_activos' => $usuarios_activos,
                'criticos' => $criticos
            ]
        ]);
    }
}
