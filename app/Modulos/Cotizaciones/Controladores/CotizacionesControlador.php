<?php

namespace Cycsa\Modulos\Cotizaciones\Controladores;

use Cycsa\Nucleo\ControladorBase;
use Cycsa\Nucleo\Peticion;
use Cycsa\Nucleo\Respuesta;
use Cycsa\Modulos\Cotizaciones\Modelos\CotizacionModelo;
use Cycsa\Modulos\Clientes\Modelos\ClienteModelo;
use Cycsa\Modulos\Productos\Modelos\ProductoModelo;
use Cycsa\Modulos\Configuracion\Modelos\ConfiguracionModelo;
use Cycsa\Modulos\Operaciones\Servicios\ConfigCalculoLabServicio;
use PDO;

class CotizacionesControlador extends ControladorBase {
    
    private function verificarSesion(Respuesta $respuesta): void {
        if (!isset($_SESSION['usuario_id'])) { $respuesta->redirigir('/Cycsa/publico/login'); exit; }
    }

    /**
     * 2.11 & Sección 10 Riesgo #4: Determina si el usuario actual puede emitir aprobación interna / devolver observaciones.
     * Blindaje anti-autoaprobación: El creador de la cotización (si no es Admin rol 1) no puede autoaprobar su propia
     * cotización a menos que haya sido designado explícitamente como responsable interno o responsable global.
     */
    public static function puedeAprobarInternamente(array $cotizacion, ?int $usuarioId = null, ?int $usuarioRol = null): bool {
        $uid = $usuarioId ?? (int)($_SESSION['usuario_id'] ?? 0);
        $rol = $usuarioRol ?? (int)($_SESSION['usuario_rol'] ?? 0);

        if ($rol === 1) {
            return true;
        }

        $creadorId = (int)($cotizacion['id_usuario_creador'] ?? ($cotizacion['id_usuario'] ?? 0));
        $respInternoId = !empty($cotizacion['id_responsable_interno']) ? (int)$cotizacion['id_responsable_interno'] : 0;
        $respGlobal = (int)ConfigCalculoLabServicio::obtener('cotizacion_responsable_interno_id', '');

        if ($uid > 0 && $creadorId > 0 && $creadorId === $uid && $rol !== 1) {
            if ($respInternoId > 0 && $respInternoId === $uid && empty($cotizacion['autoasignado_por_creador'])) {
                return true;
            }
            if ($respGlobal > 0 && $respGlobal === $uid) {
                return true;
            }
            return false;
        }

        if ($usuarioRol === null && function_exists('tienePermiso') && tienePermiso('cotizaciones', 'aprobar')) {
            return true;
        }
        if (!empty($_SESSION['usuario_permisos']['cotizaciones']['aprobar'])) {
            return true;
        }
        if ($uid > 0 && $respInternoId > 0 && $respInternoId === $uid) {
            return true;
        }
        if ($uid > 0 && $respGlobal > 0 && $respGlobal === $uid) {
            return true;
        }
        return false;
    }

    private function obtenerUsuariosInternosActivos(): array {
        try {
            $db = \Cycsa\Nucleo\Conexion::obtenerInstancia();
            return $db->query("SELECT id, nombre, email FROM usuarios WHERE activo = 1 ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function index(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        if (!tienePermiso('cotizaciones', 'ver')) {
            $respuesta->redirigir('/Cycsa/publico/panel');
            exit;
        }
        $modelo = new CotizacionModelo();
        
        $busqueda = trim((string)($_GET['q'] ?? ''));
        $tab = trim((string)($_GET['tab'] ?? ''));
        
        // Tab por defecto: siempre 'todas'
        if (empty($tab)) {
            $tab = 'todas';
        }
        $tabsPermitidos = ['todas', 'borradores', 'revision', 'observadas', 'aprobadas'];
        if (!in_array($tab, $tabsPermitidos, true)) {
            $tab = 'todas';
        }
        
        $filtros = [
            'fecha_desde' => $this->normalizarFechaFiltro($_GET['fecha_desde'] ?? ''),
            'fecha_hasta' => $this->normalizarFechaFiltro($_GET['fecha_hasta'] ?? ''),
            'id_cliente' => max(0, (int)($_GET['id_cliente'] ?? 0)),
            'estado' => trim((string)($_GET['estado'] ?? '')),
        ];

        $estadosPermitidos = ['', 'borradores', 'revision', 'observadas', 'aprobadas', 'rechazadas'];
        if (!in_array($filtros['estado'], $estadosPermitidos, true)) {
            $filtros['estado'] = '';
        }

        if ($filtros['fecha_desde'] !== '' && $filtros['fecha_hasta'] !== '' && $filtros['fecha_desde'] > $filtros['fecha_hasta']) {
            [$filtros['fecha_desde'], $filtros['fecha_hasta']] = [$filtros['fecha_hasta'], $filtros['fecha_desde']];
        }

        $todas = $modelo->obtenerTodas($busqueda, $filtros);
        $cotizaciones = [];
        
        foreach ($todas as $cot) {
            $esPropietario = ($cot['id_usuario_creador'] == $_SESSION['usuario_id']);
            $esAdmin = ($_SESSION['usuario_rol'] == 1);
            
            // Si es la pestaña 'todas', se listan todas las cotizaciones de la base de datos
            if ($tab === 'todas') {
                $cotizaciones[] = $cot;
                continue;
            }
            
            // Para pestañas específicas, si no es admin y no es propietario, no se incluye
            if (!$esAdmin && !$esPropietario) {
                continue;
            }
            
            if ($tab === 'borradores') {
                if ($cot['estado'] === 'Borrador') {
                    $cotizaciones[] = $cot;
                }
            } elseif ($tab === 'revision') {
                if ($cot['estado'] === 'En Revision') {
                    $cotizaciones[] = $cot;
                }
            } elseif ($tab === 'observadas') {
                if ($cot['estado'] === 'Observada') {
                    $cotizaciones[] = $cot;
                }
            } elseif ($tab === 'aprobadas') {
                $estadosAprobados = ['Aprobada Internamente', 'Enviada al Cliente', 'Aprobada por Cliente', 'Rechazada por Cliente'];
                if (in_array($cot['estado'], $estadosAprobados)) {
                    $cotizaciones[] = $cot;
                }
            }
        }
        
        $bitacora_logs = obtenerBitacoraModulo('cotizaciones');

        $this->renderizar('cotizaciones/vistas/index', [
            'titulo' => 'Cotizaciones - Cycsa',
            'cotizaciones' => $cotizaciones,
            'busqueda' => $busqueda,
            'tabActual' => $tab,
            'filtros' => $filtros,
            'clientes' => (new ClienteModelo())->obtenerTodos(),
            'bitacora_logs' => $bitacora_logs
        ]);
    }

    private function normalizarFechaFiltro(mixed $valor): string {
        $fecha = trim((string)$valor);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) !== 1) {
            return '';
        }

        [$anio, $mes, $dia] = array_map('intval', explode('-', $fecha));
        return checkdate($mes, $dia, $anio) ? $fecha : '';
    }

    public function crear(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        if (!tienePermiso('cotizaciones', 'crear_editar')) {
            $respuesta->redirigir('/Cycsa/publico/cotizaciones');
            exit;
        }
        if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $prodModelo = new ProductoModelo();
        $configModelo = new ConfiguracionModelo();
        $this->renderizar('cotizaciones/vistas/crear', [
            'titulo' => 'Nueva Cotización', 
            'clientes' => (new ClienteModelo())->obtenerTodos(),
            'productos' => $prodModelo->obtenerTodos(),
            'categorias' => $prodModelo->obtenerCategorias(),
            'condiciones_pago' => $configModelo->obtenerPorTipo('condicion_pago'),
            'tiempos_entrega' => $configModelo->obtenerPorTipo('tiempo_entrega'),
            'vigencias_oferta' => $configModelo->obtenerPorTipo('vigencia_oferta'),
            'usuarios_internos' => $this->obtenerUsuariosInternosActivos(),
            'responsable_interno_default' => ConfigCalculoLabServicio::obtener('cotizacion_responsable_interno_id', ''),
        ]);
    }

    private function construirContactosDesdePost(array $datos): ?string {
        $tieneArrays = isset($datos['contacto_nombre']) || isset($datos['contacto_telefono']) || isset($datos['contacto_correo']);
        if ($tieneArrays) {
            $nombres = is_array($datos['contacto_nombre'] ?? null) ? array_values($datos['contacto_nombre']) : [];
            $telefonos = is_array($datos['contacto_telefono'] ?? null) ? array_values($datos['contacto_telefono']) : [];
            $correos = is_array($datos['contacto_correo'] ?? null) ? array_values($datos['contacto_correo']) : [];
            $totalFilas = max(count($nombres), count($telefonos), count($correos));
            $contactos = [];
            for ($i = 0; $i < $totalFilas; $i++) {
                $n = trim((string)($nombres[$i] ?? ''));
                $t = trim((string)($telefonos[$i] ?? ''));
                $c = trim((string)($correos[$i] ?? ''));
                if ($n !== '' || $t !== '' || $c !== '') {
                    $contactos[] = [
                        'nombre' => $n,
                        'telefono' => $t,
                        'correo' => $c,
                    ];
                }
            }
            if ($contactos !== []) {
                return json_encode($contactos, JSON_UNESCAPED_UNICODE);
            }
        }

        if (isset($datos['contactos']) && trim((string)$datos['contactos']) !== '') {
            return trim((string)$datos['contactos']);
        }

        return null;
    }

    /**
     * Extrae y normaliza la modalidad (Puntual vs Mensual/Período) enviada desde el formulario de Cotización.
     *
     * @param array<string, mixed> $datos
     * @param array<string, mixed> $fallback
     * @return array{es_mensual: int, duracion_meses: ?int, fecha_inicio_periodo: ?string, fecha_fin_periodo: ?string, periodicidad: string}
     */
    private function extraerPeriodoDesdePost(array $datos, array $fallback = []): array {
        $esMensualRaw = array_key_exists('es_mensual', $datos)
            ? $datos['es_mensual']
            : ($fallback['es_mensual'] ?? 0);
        $esMensual = ($esMensualRaw === 1 || $esMensualRaw === '1' || $esMensualRaw === 'on' || $esMensualRaw === true) ? 1 : 0;

        if ($esMensual !== 1) {
            return [
                'es_mensual' => 0,
                'duracion_meses' => null,
                'fecha_inicio_periodo' => null,
                'fecha_fin_periodo' => null,
                'periodicidad' => 'Mensual',
            ];
        }

        $duracionMeses = !empty($datos['duracion_meses'])
            ? max(1, min(120, (int)$datos['duracion_meses']))
            : (!empty($fallback['duracion_meses']) ? max(1, min(120, (int)$fallback['duracion_meses'])) : 3);

        $fechaInicio = $this->normalizarFechaFiltro($datos['fecha_inicio_periodo'] ?? '');
        if ($fechaInicio === '') {
            $fechaInicio = $this->normalizarFechaFiltro($fallback['fecha_inicio_periodo'] ?? '');
        }
        if ($fechaInicio === '') {
            $fechaInicio = date('Y-m-d');
        }

        $fechaFin = $this->normalizarFechaFiltro($datos['fecha_fin_periodo'] ?? '');
        if ($fechaFin === '') {
            $fechaFin = function_exists('calcularFechaFinPorMesesOS')
                ? calcularFechaFinPorMesesOS($fechaInicio, $duracionMeses)
                : date('Y-m-d', strtotime("+{$duracionMeses} months", strtotime($fechaInicio)));
        }

        $periodicidad = trim((string)($datos['periodicidad'] ?? ($fallback['periodicidad'] ?? 'Mensual')));
        $periodicidadesValidas = ['Mensual', 'Quincenal', 'Bimestral', 'Trimestral', 'Semestral'];
        if (!in_array($periodicidad, $periodicidadesValidas, true)) {
            $periodicidad = 'Mensual';
        }

        return [
            'es_mensual' => 1,
            'duracion_meses' => $duracionMeses,
            'fecha_inicio_periodo' => $fechaInicio,
            'fecha_fin_periodo' => $fechaFin,
            'periodicidad' => $periodicidad,
        ];
    }

    public function guardar(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        if (!tienePermiso('cotizaciones', 'crear_editar')) {
            $respuesta->redirigir('/Cycsa/publico/cotizaciones');
            exit;
        }
        if ($peticion->esPost()) {
            $datos = $peticion->obtenerDatos();
            if (!isset($datos['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $datos['csrf_token'])) { $respuesta->redirigir('/Cycsa/publico/cotizaciones/crear'); return; }
            $modelo = new CotizacionModelo();
            $notasJson = isset($datos['notas']) ? json_encode($datos['notas'], JSON_UNESCAPED_UNICODE) : null;

            // Procesar archivo adjunto de forma segura
            $archivoAdjunto = null;
            $errorAdjunto = null;
            if (isset($_FILES['archivo_adjunto'])) {
                $archivoAdjunto = $this->procesarArchivoAdjuntoSeguro($_FILES['archivo_adjunto'], $errorAdjunto);
                if ($errorAdjunto !== null) {
                    $_SESSION['error'] = $errorAdjunto;
                }
            }

            $periodoCot = $this->extraerPeriodoDesdePost($datos);
            $esMensualGuardar = ((int)$periodoCot['es_mensual'] === 1);
            if ($esMensualGuardar) {
                $incluirAnexo = isset($datos['anexo_mensual'])
                    ? (!empty($datos['incluir_anexo_tecnico']) ? 1 : 0)
                    : 1;
                $anexoTecnico = $incluirAnexo === 1
                    ? \Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::codificar(
                        \Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::construirDesdePost($datos, true)
                    )
                    : null;
            } else {
                $incluirAnexo = !empty($datos['incluir_anexo_tecnico']) ? 1 : 0;
                if ($incluirAnexo === 1 && isset($datos['anexo_mensual']) && is_array($datos['anexo_mensual'])) {
                    $anexoTecnico = \Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::codificar(
                        \Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::construirDesdePost($datos, false)
                    );
                } else {
                    $anexoTecnico = ($incluirAnexo === 1 && !empty(trim((string)($datos['anexo_tecnico'] ?? ''))))
                        ? trim((string)$datos['anexo_tecnico'])
                        : null;
                }
            }

            $cabecera = array_merge([
                'codigo' => $modelo->generarCodigoUnico(),
                'id_cliente' => $datos['id_cliente'],
                'id_cliente_factura' => !empty($datos['id_cliente_factura']) ? (int)$datos['id_cliente_factura'] : (int)$datos['id_cliente'],
                'id_cliente_informe' => !empty($datos['id_cliente_informe']) ? (int)$datos['id_cliente_informe'] : (int)$datos['id_cliente'],
                'condicion_comercial' => !empty($datos['condicion_comercial']) ? trim($datos['condicion_comercial']) : (str_contains(strtolower($datos['condicion_pago'] ?? ''), 'credito') ? 'credito' : 'contado'),
                'tipo_moneda' => isset($datos['tipo_moneda']) ? (int)$datos['tipo_moneda'] : 1,
                'id_usuario_creador' => $_SESSION['usuario_id'],
                'id_responsable_interno' => !empty($datos['id_responsable_interno']) ? (int)$datos['id_responsable_interno'] : null,
                'atencion_a' => trim((string)($datos['atencion_a'] ?? '')),
                'direccion_cliente' => trim((string)($datos['direccion_cliente'] ?? '')) !== '' ? trim((string)$datos['direccion_cliente']) : null,
                'nombre_proyecto' => trim((string)($datos['nombre_proyecto'] ?? '')),
                'direccion_proyecto' => trim((string)($datos['direccion_proyecto'] ?? '')),
                'prioridad' => $datos['prioridad'] ?? 'Normal',
                'fecha_limite' => null,
                'condicion_pago' => trim((string)($datos['condicion_pago'] ?? '')),
                'tiempo_entrega' => trim((string)($datos['tiempo_entrega'] ?? '')),
                'vigencia_oferta' => trim((string)($datos['vigencia_oferta'] ?? '')),
                'configuracion_notas' => $notasJson,
                'contactos' => $this->construirContactosDesdePost($datos),
                'incluir_anexo_tecnico' => $incluirAnexo,
                'anexo_tecnico' => $anexoTecnico,
                'archivo_adjunto' => $archivoAdjunto,
                'subtotal' => (float)$datos['subtotal_general'],
                'descuento' => isset($datos['descuento']) ? (float)$datos['descuento'] : 0.00,
                'exonerado' => isset($datos['exonerado']) ? (int)$datos['exonerado'] : 0,
                'exoneracion_no' => !empty($datos['exoneracion_no']) ? trim($datos['exoneracion_no']) : null,
                'impuesto' => (float)$datos['impuesto_general'],
                'total' => (float)$datos['total_general'],
                'fecha_entrega' => null,
                'fecha_seguimiento' => null
            ], $periodoCot);
            $detalles = $this->procesarDetalles($datos);
            if ($modelo->guardarCotizacionCompleta($cabecera, $detalles)) {
                registrarBitacora('cotizaciones', 'crear', 'Creada cotización borrador: ' . $cabecera['codigo']);
                $respuesta->redirigir('/Cycsa/publico/cotizaciones');
            } else {
                $respuesta->redirigir('/Cycsa/publico/cotizaciones/crear');
            }
        }
    }

    public function duplicar(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        if (!tienePermiso('cotizaciones', 'crear_editar')) {
            $_SESSION['error'] = 'No tiene permisos para crear o duplicar cotizaciones.';
            $respuesta->redirigir('/Cycsa/publico/cotizaciones');
            if (!defined('PHPUNIT_RUNNING')) { exit; }
            return;
        }

        $idParam = $_POST['id'] ?? ($_GET['id'] ?? '');
        $id = decodificarId($idParam) ?? (int)$idParam;

        if ($id <= 0) {
            $_SESSION['error'] = 'Identificador de cotización no válido.';
            $respuesta->redirigir('/Cycsa/publico/cotizaciones');
            if (!defined('PHPUNIT_RUNNING')) { exit; }
            return;
        }

        $modelo = new CotizacionModelo();
        $cotOrigen = $modelo->obtenerPorId($id);
        if (!$cotOrigen) {
            $_SESSION['error'] = 'La cotización que intenta duplicar no existe.';
            $respuesta->redirigir('/Cycsa/publico/cotizaciones');
            if (!defined('PHPUNIT_RUNNING')) { exit; }
            return;
        }

        $usuarioId = (int)($_SESSION['usuario_id'] ?? 1);
        $nuevoId = $modelo->duplicarCotizacion($id, $usuarioId);

        if ($nuevoId > 0) {
            $nuevaCot = $modelo->obtenerPorId($nuevoId);
            $nuevoCodigo = $nuevaCot['codigo'] ?? "ID #{$nuevoId}";
            $codigoOrigen = $cotOrigen['codigo'] ?? "ID #{$id}";

            registrarBitacora('cotizaciones', 'duplicar', "Cotización {$codigoOrigen} duplicada exitosamente como {$nuevoCodigo}", $nuevoId);

            $_SESSION['exito'] = "¡Cotización {$nuevoCodigo} creada con éxito al duplicar {$codigoOrigen}! Toda la información, ítems cotizados, notas y opciones seleccionadas fueron copiadas. Puede revisarla y modificarla a continuación.";

            if (!empty($_POST['ajax']) || !empty($_GET['ajax'])) {
                $respuesta->enviarJson([
                    'success' => true,
                    'message' => "Cotización {$nuevoCodigo} creada con éxito a partir de {$codigoOrigen}.",
                    'nuevo_id' => $nuevoId,
                    'nuevo_codigo' => $nuevoCodigo,
                    'redirect' => '/Cycsa/publico/cotizaciones/detalle?id=' . codificarId($nuevoId)
                ]);
                return;
            }

            $respuesta->redirigir('/Cycsa/publico/cotizaciones/detalle?id=' . codificarId($nuevoId));
        } else {
            $_SESSION['error'] = 'Ocurrió un error al intentar duplicar la cotización.';
            if (!empty($_POST['ajax']) || !empty($_GET['ajax'])) {
                $respuesta->enviarJson(['success' => false, 'error' => 'No se pudo duplicar la cotización.'], 500);
                return;
            }
            $respuesta->redirigir('/Cycsa/publico/cotizaciones/detalle?id=' . codificarId($id));
        }
        if (!defined('PHPUNIT_RUNNING')) { exit; }
    }

    public function detalle(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        if (!tienePermiso('cotizaciones', 'ver')) {
            $respuesta->redirigir('/Cycsa/publico/panel');
            exit;
        }
        $id = decodificarId($_GET['id'] ?? '') ?? (int)($_GET['id'] ?? 0);
        $modelo = new CotizacionModelo();
        $cotizacion = $modelo->obtenerPorId($id);
        if (!$cotizacion) { $respuesta->redirigir('/Cycsa/publico/cotizaciones'); return; }
        
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        $modeloContabilidad = new \Cycsa\Modulos\Contabilidad\Modelos\ContabilidadModelo();
        $bancos = $modeloContabilidad->obtenerCuentasBancarias();

        $this->renderizar('cotizaciones/vistas/detalle', [
            'titulo' => 'Detalle', 
            'cotizacion' => $cotizacion, 
            'detalles' => $modelo->obtenerDetalles($id),
            'versiones' => $modelo->obtenerVersiones($id),
            'bancos' => $bancos,
            'puede_aprobar_internamente' => self::puedeAprobarInternamente($cotizacion),
        ]);
    }

    public function editar(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        if (!tienePermiso('cotizaciones', 'crear_editar')) {
            $respuesta->redirigir('/Cycsa/publico/cotizaciones');
            if (!defined('PHPUNIT_RUNNING')) { exit; }
            return;
        }
        $id = decodificarId($_GET['id'] ?? '') ?? (int)($_GET['id'] ?? 0);
        $modelo = new CotizacionModelo();
        $cot = $modelo->obtenerPorId($id);
        $estadosPermitidos = ['Borrador', 'Observada', 'Rechazada por Cliente'];
        if (!in_array($cot['estado'], $estadosPermitidos, true)) {
            $respuesta->redirigir('/Cycsa/publico/cotizaciones/detalle?id=' . codificarId($id));
            return;
        }

        // Para Borrador: mismo criterio de permiso que en detalle (creador o rol admin)
        if ($cot['estado'] === 'Borrador') {
            $esCreador = (($_SESSION['usuario_id'] ?? 0) == ($cot['id_usuario_creador'] ?? 0));
            $esAdmin = (($_SESSION['usuario_rol'] ?? 0) == 1);
            if (!$esCreador && !$esAdmin) {
                $_SESSION['error'] = 'No tienes permiso para editar este borrador de cotización.';
                $respuesta->redirigir('/Cycsa/publico/cotizaciones/detalle?id=' . codificarId($id));
                return;
            }
        }
        $prodModelo = new ProductoModelo();
        $configModelo = new ConfiguracionModelo();
        $this->renderizar('cotizaciones/vistas/editar', [
            'cotizacion' => $cot, 
            'detalles' => $modelo->obtenerDetalles($id), 
            'clientes' => (new ClienteModelo())->obtenerTodos(),
            'productos' => $prodModelo->obtenerTodos(),
            'categorias' => $prodModelo->obtenerCategorias(),
            'condiciones_pago' => $configModelo->obtenerPorTipo('condicion_pago'),
            'tiempos_entrega' => $configModelo->obtenerPorTipo('tiempo_entrega'),
            'vigencias_oferta' => $configModelo->obtenerPorTipo('vigencia_oferta'),
            'usuarios_internos' => $this->obtenerUsuariosInternosActivos(),
            'responsable_interno_default' => ConfigCalculoLabServicio::obtener('cotizacion_responsable_interno_id', ''),
        ]);
    }

    public function actualizar(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        if (!tienePermiso('cotizaciones', 'crear_editar')) {
            $respuesta->redirigir('/Cycsa/publico/cotizaciones');
            if (!defined('PHPUNIT_RUNNING')) { exit; }
            return;
        }
        $datos = $peticion->obtenerDatos();
        $id = decodificarId($datos['id'] ?? '') ?? (int)($datos['id'] ?? 0);

        // 🔒 Validar CSRF
        $csrfToken = $datos['csrf_token'] ?? '';
        if (empty($csrfToken) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
            $_SESSION['error'] = 'Token de seguridad inválido o sesión expirada.';
            $respuesta->redirigir('/Cycsa/publico/cotizaciones/detalle?id=' . codificarId($id));
            return;
        }

        $modelo = new CotizacionModelo();

        // 1. Obtener estado previo para saber si era rechazada por el cliente o si estaba observada
        $cotizacionPrev = $modelo->obtenerPorId($id);
        if (!$cotizacionPrev) {
            $_SESSION['error'] = 'La cotización solicitada no existe o fue eliminada.';
            $respuesta->redirigir('/Cycsa/publico/cotizaciones');
            return;
        }
        $estadosEditables = ['Borrador', 'Observada', 'Rechazada por Cliente'];
        if (!in_array($cotizacionPrev['estado'], $estadosEditables, true)) {
            $_SESSION['error'] = 'No se puede editar una cotización en estado ' . htmlspecialchars($cotizacionPrev['estado'], ENT_QUOTES, 'UTF-8') . '.';
            $respuesta->redirigir('/Cycsa/publico/cotizaciones/detalle?id=' . codificarId($id));
            return;
        }

        if ($cotizacionPrev['estado'] === 'Borrador') {
            $esCreador = (($_SESSION['usuario_id'] ?? 0) == ($cotizacionPrev['id_usuario_creador'] ?? 0));
            $esAdmin = (($_SESSION['usuario_rol'] ?? 0) == 1);
            if (!$esCreador && !$esAdmin) {
                $_SESSION['error'] = 'No tienes permiso para editar este borrador de cotización.';
                $respuesta->redirigir('/Cycsa/publico/cotizaciones/detalle?id=' . codificarId($id));
                return;
            }
        }

        $eraRechazada = ($cotizacionPrev['estado'] === 'Rechazada por Cliente');
        $eraObservada = ($cotizacionPrev['estado'] === 'Observada');
        $eraBorrador = ($cotizacionPrev['estado'] === 'Borrador');

        $notasJson = isset($datos['notas']) ? json_encode($datos['notas'], JSON_UNESCAPED_UNICODE) : null;

        // Procesar archivo adjunto de forma segura si fue subido o eliminado
        $archivoAdjunto = $cotizacionPrev['archivo_adjunto'] ?? null;
        if (!empty($datos['eliminar_archivo_adjunto'])) {
            $archivoAdjunto = null;
        }
        $errorAdjunto = null;
        if (isset($_FILES['archivo_adjunto'])) {
            $nuevoAdjunto = $this->procesarArchivoAdjuntoSeguro($_FILES['archivo_adjunto'], $errorAdjunto);
            if ($nuevoAdjunto !== null) {
                $archivoAdjunto = $nuevoAdjunto;
            } elseif ($errorAdjunto !== null) {
                $_SESSION['error'] = $errorAdjunto;
            }
        }

        $periodoCot = $this->extraerPeriodoDesdePost($datos, $cotizacionPrev);
        $esMensualAct = ((int)$periodoCot['es_mensual'] === 1);
        if ($esMensualAct) {
            $incluirAnexo = isset($datos['anexo_mensual'])
                ? (!empty($datos['incluir_anexo_tecnico']) ? 1 : 0)
                : (!isset($cotizacionPrev['incluir_anexo_tecnico']) ? 1 : ((int)$cotizacionPrev['incluir_anexo_tecnico'] === 1 ? 1 : 0));
            $anexoTecnico = $incluirAnexo === 1
                ? \Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::codificar(
                    \Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::construirDesdePost($datos, true)
                )
                : null;
        } else {
            $incluirAnexo = !empty($datos['incluir_anexo_tecnico']) ? 1 : 0;
            if ($incluirAnexo === 1 && isset($datos['anexo_mensual']) && is_array($datos['anexo_mensual'])) {
                $anexoTecnico = \Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::codificar(
                    \Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::construirDesdePost($datos, false)
                );
            } else {
                $anexoTecnico = ($incluirAnexo === 1 && !empty(trim((string)($datos['anexo_tecnico'] ?? ''))))
                    ? trim((string)$datos['anexo_tecnico'])
                    : null;
            }
        }

        $cabecera = array_merge([
            'id_cliente' => $datos['id_cliente'],
            'id_cliente_factura' => !empty($datos['id_cliente_factura']) ? (int)$datos['id_cliente_factura'] : (int)$datos['id_cliente'],
            'id_cliente_informe' => !empty($datos['id_cliente_informe']) ? (int)$datos['id_cliente_informe'] : (int)$datos['id_cliente'],
            'condicion_comercial' => !empty($datos['condicion_comercial']) ? trim($datos['condicion_comercial']) : (str_contains(strtolower($datos['condicion_pago'] ?? ''), 'credito') ? 'credito' : 'contado'),
            'tipo_moneda' => isset($datos['tipo_moneda']) ? (int)$datos['tipo_moneda'] : 1,
            'id_responsable_interno' => array_key_exists('id_responsable_interno', $datos)
                ? (!empty($datos['id_responsable_interno']) ? (int)$datos['id_responsable_interno'] : null)
                : (!empty($cotizacionPrev['id_responsable_interno']) ? (int)$cotizacionPrev['id_responsable_interno'] : null),
            'atencion_a' => trim((string)($datos['atencion_a'] ?? '')),
            'direccion_cliente' => trim((string)($datos['direccion_cliente'] ?? '')) !== '' ? trim((string)$datos['direccion_cliente']) : null,
            'nombre_proyecto' => trim((string)($datos['nombre_proyecto'] ?? '')),
            'direccion_proyecto' => trim((string)($datos['direccion_proyecto'] ?? '')),
            'condicion_pago' => trim((string)($datos['condicion_pago'] ?? '')),
            'tiempo_entrega' => trim((string)($datos['tiempo_entrega'] ?? '')),
            'vigencia_oferta' => trim((string)($datos['vigencia_oferta'] ?? '')),
            'configuracion_notas' => $notasJson,
            'contactos' => $this->construirContactosDesdePost($datos),
            'incluir_anexo_tecnico' => $incluirAnexo,
            'anexo_tecnico' => $anexoTecnico,
            'archivo_adjunto' => $archivoAdjunto,
            'subtotal' => (float)$datos['subtotal_general'],
            'descuento' => isset($datos['descuento']) ? (float)$datos['descuento'] : 0.00,
            'exonerado' => isset($datos['exonerado']) ? (int)$datos['exonerado'] : 0,
            'exoneracion_no' => !empty($datos['exoneracion_no']) ? trim($datos['exoneracion_no']) : null,
            'impuesto' => (float)$datos['impuesto_general'],
            'total' => (float)$datos['total_general'],
            'fecha_entrega' => null,
            'fecha_seguimiento' => null
        ], $periodoCot);
        if ($modelo->actualizarCotizacionCompleta($id, $cabecera, $this->procesarDetalles($datos))) {
            $cot = $modelo->obtenerPorId($id);

            if ($eraRechazada) {
                // Regla P0.1 / 2.9: Al editar una cotizacion rechazada por el cliente, pasa obligatoriamente a En Revision (la nueva versión se asigna al enviarla al cliente)
                registrarBitacora('cotizaciones', 'editar_reenviar', 'Corregida cotizacion rechazada y enviada a revision interna: ' . $cot['codigo'], $id);
                $_SESSION['envio_exitoso'] = "¡Cotizacion " . $cot['codigo'] . " corregida exitosamente y enviada a revision interna (requiere aprobacion interna previa al envio al cliente)!";
            } elseif ($eraObservada) {
                // Regla 2.9: Corrección de observación interna no incrementa versión PDF
                registrarBitacora('cotizaciones', 'editar_reenviar', 'Corregida cotización observada internamente y re-enviada a revisión: ' . $cot['codigo'], $id);
                $_SESSION['envio_exitoso'] = "¡Cotización " . $cot['codigo'] . " corregida exitosamente y re-enviada a revisión interna!";
            } else {
                if ($eraBorrador) {
                    registrarBitacora('cotizaciones', 'editar', 'Modificada cotización en borrador: ' . $cot['codigo'], $id);
                } else {
                    registrarBitacora('cotizaciones', 'editar', 'Modificada/Corregida cotización: ' . $cot['codigo'] . ' (estado: En Revision)', $id);
                }
                $_SESSION['envio_exitoso'] = "¡Cotización " . $cot['codigo'] . " actualizada exitosamente!";
            }
            $respuesta->redirigir('/Cycsa/publico/cotizaciones/detalle?id=' . codificarId($id));
            return;
        } else {
            if (empty($_SESSION['error'])) {
                $_SESSION['error'] = 'Ocurrió un error al guardar los cambios de la cotización. Por favor intente nuevamente.';
            }
            $respuesta->redirigir('/Cycsa/publico/cotizaciones/detalle?id=' . codificarId($id));
            return;
        }
    }

    public function procesarRevision(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        $datos = $peticion->obtenerDatos();
        $id = decodificarId($datos['id'] ?? '') ?? (int)($datos['id'] ?? 0);

        // 🔒 Validar CSRF
        $csrfToken = $datos['csrf_token'] ?? '';
        if (empty($csrfToken) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
            $_SESSION['error'] = 'Token de seguridad inválido o sesión expirada.';
            $respuesta->redirigir('/Cycsa/publico/cotizaciones/detalle?id=' . codificarId($id));
            return;
        }

        $modelo = new CotizacionModelo();
        $cotizacionActual = $modelo->obtenerPorId($id);
        if (!$cotizacionActual) {
            $_SESSION['error'] = 'La cotización solicitada no existe.';
            $respuesta->redirigir('/Cycsa/publico/cotizaciones');
            return;
        }

        // 2.11: Autorización por Admin, permiso aprobar, responsable interno de la cotización o responsable global
        if (!self::puedeAprobarInternamente($cotizacionActual)) {
            $_SESSION['error'] = 'No cuenta con autorización como Responsable de Aprobación Interna para procesar esta revisión.';
            $respuesta->redirigir('/Cycsa/publico/cotizaciones/detalle?id=' . codificarId($id));
            if (!defined('PHPUNIT_RUNNING')) { exit; }
            return;
        }

        $accion = trim((string)($datos['accion'] ?? ''));
        $usuarioId = (int)($_SESSION['usuario_id'] ?? 0);

        if ($accion === 'aprobar') {
            // 2.10: Aprobación Interna -> 'Aprobada Internamente' con sello interno (sin subir versión PDF aún)
            $modelo->registrarAprobacionInterna($id, $usuarioId);
            $cotizacion = $modelo->obtenerPorId($id);

            $enviarDirecto = !empty($datos['enviar_cliente_directo']) && (string)$datos['enviar_cliente_directo'] === '1';
            if ($enviarDirecto) {
                $token = bin2hex(random_bytes(32));
                $modelo->marcarEnviadaAlCliente($id, $usuarioId, $token);
                $cotizacion = $modelo->obtenerPorId($id);
                if ($cotizacion) {
                    registrarBitacora('cotizaciones', 'aprobar_gerencia', 'Aprobada internamente y enviada al cliente: ' . $cotizacion['codigo'] . ' (v' . $cotizacion['version'] . ')', $id);
                    $detalles = $modelo->obtenerDetalles($id);
                    $pdfContenido = generarCotizacionPDF($cotizacion, $detalles);
                    $destinatario = !empty($cotizacion['cliente_email']) ? $cotizacion['cliente_email'] : '';
                    $titulo_correo = "Cotización Oficial - CYCSA - " . $cotizacion['codigo'] . " (V" . max(1, (int)$cotizacion['version']) . ")";
                    $urlDecision = obtenerBaseUrl() . "/cotizaciones/decision-cliente?id=" . codificarId($id) . "&token={$cotizacion['token_seguridad']}";
                    $mensaje = "<html><body style=\"font-family: Arial, sans-serif;\"><p>Estimado Cliente <strong>" . htmlspecialchars($cotizacion['cliente_nombre'], ENT_QUOTES, 'UTF-8') . "</strong>, adjuntamos la cotización oficial <strong>" . htmlspecialchars($cotizacion['codigo'], ENT_QUOTES, 'UTF-8') . "</strong>.</p><p><a href=\"" . htmlspecialchars($urlDecision, ENT_QUOTES, 'UTF-8') . "\">Revisar y Decidir en Línea</a></p></body></html>";
                    $adjuntos = [['contenido' => $pdfContenido, 'nombre' => "Cotizacion_{$cotizacion['codigo']}_V{$cotizacion['version']}.pdf"]];
                    if (!empty($destinatario)) {
                        enviarCorreo($destinatario, $titulo_correo, $mensaje, '', $adjuntos);
                    }
                    $_SESSION['envio_exitoso'] = "Aprobación interna registrada y cotización {$cotizacion['codigo']} (v{$cotizacion['version']}) enviada al cliente.";
                }
            } else {
                if ($cotizacion) {
                    registrarBitacora('cotizaciones', 'aprobar_interna', 'Aprobación interna otorgada para cotización: ' . $cotizacion['codigo'], $id);
                    $_SESSION['envio_exitoso'] = "Aprobación interna registrada para {$cotizacion['codigo']}. Ya puede enviarla formalmente al cliente.";
                }
            }
        } elseif ($accion === 'observar') {
            $motivoObs = trim((string)($datos['motivo_observacion'] ?? ''));
            $modelo->actualizarEstado($id, 'Observada', $usuarioId, $motivoObs, null);
            $cot = $modelo->obtenerPorId($id);
            registrarBitacora('cotizaciones', 'devolver_gerencia', 'Devuelta cotización con observaciones internas: ' . ($cot['codigo'] ?? $id) . ' - Motivo: ' . $motivoObs, $id);
            $_SESSION['envio_exitoso'] = 'Cotización devuelta con observaciones internas (sin incrementar versión PDF).';
        }
        
        $respuesta->redirigir('/Cycsa/publico/cotizaciones/detalle?id='.codificarId($id));
    }

    public function enviarCliente(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        if (!tienePermiso('cotizaciones', 'crear_editar')) {
            $respuesta->redirigir('/Cycsa/publico/cotizaciones');
            if (!defined('PHPUNIT_RUNNING')) { exit; }
            return;
        }
        
        if ($peticion->esPost()) {
            $datos = $peticion->obtenerDatos();
            $id = decodificarId($datos['id'] ?? '') ?? (int)($datos['id'] ?? 0);

            // 🔒 Validar CSRF
            $csrfToken = $datos['csrf_token'] ?? '';
            if (empty($csrfToken) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
                $_SESSION['error'] = 'Token de seguridad inválido o sesión expirada.';
                $respuesta->redirigir('/Cycsa/publico/cotizaciones/detalle?id=' . codificarId($id));
                return;
            }

            $modelo = new CotizacionModelo();
            $cotizacion = $modelo->obtenerPorId($id);
            
            if (!$cotizacion) {
                $respuesta->redirigir('/Cycsa/publico/cotizaciones');
                return;
            }
            
            $esRechazada = ($cotizacion['estado'] === 'Rechazada por Cliente');
            if ($esRechazada) {
                // Regla P0.1: Bloquear envio directo al cliente si la cotizacion esta rechazada. Requiere edicion y aprobacion interna previa.
                $_SESSION['error'] = "La cotizacion " . htmlspecialchars($cotizacion['codigo']) . " se encuentra rechazada por el cliente. Debe editarse y pasar por aprobacion interna antes de poder enviarse nuevamente.";
                $respuesta->redirigir('/Cycsa/publico/cotizaciones/detalle?id=' . codificarId($id));
                return;
            }

            // 2.9: Solo al salir hacia el cliente se marca 'Enviada al Cliente' y se asigna/incrementa la versión PDF oficial
            $usuarioId = (int)($_SESSION['usuario_id'] ?? 0);
            $modelo->marcarEnviadaAlCliente($id, $usuarioId);
            
            // Obtener datos actualizados y detalles para generar el PDF
            $cotizacion = $modelo->obtenerPorId($id);
            $token = $cotizacion['token_seguridad'] ?? '';
            $detalles = $modelo->obtenerDetalles($id);
            $pdfContenido = generarCotizacionPDF($cotizacion, $detalles);
            
            $destinatario = !empty($cotizacion['cliente_email']) ? $cotizacion['cliente_email'] : '';
            $titulo_correo = "Cotización Oficial - CYCSA - " . $cotizacion['codigo'];
            if ($cotizacion['version'] > 0) {
                $titulo_correo .= " (V" . $cotizacion['version'] . ")";
            }
            
            $urlDecision = obtenerBaseUrl() . "/cotizaciones/decision-cliente?id=" . codificarId($id) . "&token={$token}";
            
            $mensaje = "
            <html>
            <head>
              <title>Cotización Oficial CYCSA</title>
            </head>
            <body style=\"font-family: Arial, sans-serif; line-height: 1.6; color: #333;\">
              <div style=\"max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #e2e8f0; border-radius: 8px;\">
                <h2 style=\"color: #103487; border-bottom: 2px solid #103487; padding-bottom: 10px;\">Envío de Cotización Oficial</h2>
                <p>Estimado Cliente <strong>" . htmlspecialchars($cotizacion['cliente_nombre'], ENT_QUOTES, 'UTF-8') . "</strong>,</p>
                <p>Adjunto a este mensaje le hacemos llegar la propuesta económica formalizada bajo el código de cotización <strong>" . htmlspecialchars($cotizacion['codigo'], ENT_QUOTES, 'UTF-8') . "</strong>" . ($cotizacion['version'] > 0 ? " (Versión " . $cotizacion['version'] . ")" : "") . ".</p>
                
                <div style=\"background: #f8f9fa; padding: 15px; border-radius: 6px; margin: 20px 0; border: 1px solid #e9ecef;\">
                    <p style=\"margin: 5px 0;\"><strong>Código de Oferta:</strong> " . htmlspecialchars($cotizacion['codigo'], ENT_QUOTES, 'UTF-8') . "</p>
                    " . ($cotizacion['version'] > 0 ? "<p style=\"margin: 5px 0;\"><strong>Versión:</strong> " . $cotizacion['version'] . "</p>" : "") . "
                    <p style=\"margin: 5px 0;\"><strong>Proyecto:</strong> " . htmlspecialchars($cotizacion['nombre_proyecto'], ENT_QUOTES, 'UTF-8') . "</p>
                    <p style=\"margin: 5px 0;\"><strong>Monto Total:</strong> C$ " . number_format($cotizacion['total'], 2) . "</p>
                    <p style=\"margin: 5px 0;\"><strong>Condición de Pago:</strong> " . htmlspecialchars($cotizacion['condicion_pago'], ENT_QUOTES, 'UTF-8') . "</p>
                    <p style=\"margin: 5px 0;\"><strong>Tiempo de Entrega:</strong> " . htmlspecialchars($cotizacion['tiempo_entrega'], ENT_QUOTES, 'UTF-8') . "</p>
                    <p style=\"margin: 5px 0;\"><strong>Vigencia de Oferta:</strong> " . htmlspecialchars($cotizacion['vigencia_oferta'], ENT_QUOTES, 'UTF-8') . "</p>
                </div>
                
                <div style=\"background-color: #f8fafc; border: 1px solid #e2e8f0; padding: 25px; border-radius: 8px; margin: 25px 0; text-align: center;\">
                    <h3 style=\"margin-top: 0; color: #1e293b; font-family: Arial, sans-serif;\">¿Desea aceptar o rechazar esta propuesta?</h3>
                    <p style=\"color: #64748b; font-size: 14px; margin-bottom: 20px;\">Puede revisar los detalles completos de la cotización y registrar su decisión en línea de forma segura haciendo clic en el siguiente botón:</p>
                    <a href=\"" . htmlspecialchars($urlDecision, ENT_QUOTES, 'UTF-8') . "\" style=\"background-color: #103487; color: #ffffff; padding: 12px 28px; text-decoration: none; border-radius: 6px; font-weight: 600; display: inline-block; box-shadow: 0 4px 6px -1px rgba(16, 52, 135, 0.2);\">Revisar y Decidir en Línea</a>
                    <p style=\"font-size: 12px; color: #94a3b8; margin-top: 15px; margin-bottom: 0;\">Si el botón no funciona, copie y pegue este enlace en su navegador:<br><a href=\"" . htmlspecialchars($urlDecision, ENT_QUOTES, 'UTF-8') . "\" style=\"color: #103487; text-decoration: underline;\">" . htmlspecialchars($urlDecision, ENT_QUOTES, 'UTF-8') . "</a></p>
                </div>
                
                <p>Por favor revise las condiciones. Quedamos a la espera de su confirmación para proceder con la orden.</p>
                <hr style=\"border: none; border-top: 1px solid #e2e8f0; margin: 20px 0;\">
                <p style=\"font-size: 14px; font-weight: bold; color: #103487;\">CYCSA Laboratorio de Ensayos</p>
              </div>
            </body>
            </html>
            ";
            
            $nombrePdf = "Cotizacion_{$cotizacion['codigo']}";
            if ($cotizacion['version'] > 0) {
                $nombrePdf .= "_V{$cotizacion['version']}";
            }
            $nombrePdf .= ".pdf";
            
            $adjuntos = [
                [
                    'contenido' => $pdfContenido,
                    'nombre' => $nombrePdf
                ]
            ];
            
            if (!empty($destinatario)) {
                // Envío real mediante PHPMailer con adjunto PDF
                enviarCorreo($destinatario, $titulo_correo, $mensaje, '', $adjuntos);
                
                if ($esRechazada) {
                    registrarBitacora('cotizaciones', 'volver_enviar_rechazada', 'Re-enviada cotización al cliente (Nueva Versión: ' . $cotizacion['version'] . '): ' . $cotizacion['codigo'], $id);
                    $_SESSION['envio_exitoso'] = "¡Cotización re-enviada con éxito al cliente (Versión " . $cotizacion['version'] . ")!";
                } else {
                    registrarBitacora('cotizaciones', 'enviar_cliente', 'Enviada cotización al cliente: ' . $cotizacion['codigo'] . ' (correo: ' . $destinatario . ')', $id);
                    $_SESSION['envio_exitoso'] = "¡Cotización enviada con éxito al correo del cliente ({$destinatario})!";
                }
                
                // Registro local
                $rutaLog = dirname(__DIR__, 4) . '/storage/logs/cotizaciones_emails.log';
                if (!file_exists(dirname($rutaLog))) {
                    @mkdir(dirname($rutaLog), 0777, true);
                }
                $logMsg = "[" . date('Y-m-d H:i:s') . "] Cotización ENVIADA al Cliente. Destinatario: {$destinatario} | Cotización: {$cotizacion['codigo']} | Versión: {$cotizacion['version']} | Monto: C$ " . number_format($cotizacion['total'], 2) . "\n";
                @file_put_contents($rutaLog, $logMsg, FILE_APPEND);
            } else {
                if ($esRechazada) {
                    registrarBitacora('cotizaciones', 'volver_enviar_rechazada', 'Re-enviada cotización al cliente (Entrega Manual - Sin correo): ' . $cotizacion['codigo'], $id);
                    $_SESSION['envio_exitoso'] = "¡Cotización marcada como re-enviada para Entrega Manual (Sin correo registrado)!";
                } else {
                    registrarBitacora('cotizaciones', 'enviar_cliente', 'Marcada cotización como enviada (Entrega Manual - Sin correo): ' . $cotizacion['codigo'], $id);
                    $_SESSION['envio_exitoso'] = "¡Cotización marcada como Enviada para Entrega Manual (Sin correo registrado)!";
                }
                
                // Registro local
                $rutaLog = dirname(__DIR__, 4) . '/storage/logs/cotizaciones_emails.log';
                if (!file_exists(dirname($rutaLog))) {
                    @mkdir(dirname($rutaLog), 0777, true);
                }
                $logMsg = "[" . date('Y-m-d H:i:s') . "] Cotización Marcada como Enviada (Entrega Manual - Sin correo). Cotización: {$cotizacion['codigo']} | Versión: {$cotizacion['version']} | Monto: C$ " . number_format($cotizacion['total'], 2) . "\n";
                @file_put_contents($rutaLog, $logMsg, FILE_APPEND);
            }
            
            $respuesta->redirigir('/Cycsa/publico/cotizaciones/detalle?id=' . codificarId($id));
            return;
        }
    }

    public function decisionCliente(Peticion $peticion, Respuesta $respuesta): void {
        $id = decodificarId($_GET['id'] ?? '') ?? (int)($_GET['id'] ?? 0);
        $token = $_GET['token'] ?? '';
        
        $modelo = new CotizacionModelo();
        $cotizacion = $modelo->obtenerPorId($id);
        
        // Validaciones de seguridad
        if (!$cotizacion || empty($token) || empty($cotizacion['token_seguridad']) || !hash_equals($cotizacion['token_seguridad'], $token)) {
            $respuesta->establecerCodigoEstado(403);
            $this->renderizarSinLayout('cotizaciones/vistas/decision_cliente', [
                'titulo' => 'Acceso Denegado - CYCSA',
                'error' => 'El enlace de decisión no es válido, ha expirado o no cuenta con los permisos necesarios.'
            ]);
            return;
        }
        
        $modeloContabilidad = new \Cycsa\Modulos\Contabilidad\Modelos\ContabilidadModelo();
        $bancos = $modeloContabilidad->obtenerCuentasBancarias();

        // Si el estado ya es 'Aprobada por Cliente' o 'Rechazada por Cliente'
        if ($cotizacion['estado'] === 'Aprobada por Cliente' || $cotizacion['estado'] === 'Rechazada por Cliente') {
            $detalles = $modelo->obtenerDetalles($id);
            $this->renderizarSinLayout('cotizaciones/vistas/decision_cliente', [
                'titulo' => 'Cotización Procesada - CYCSA',
                'cotizacion' => $cotizacion,
                'detalles' => $detalles,
                'soloLectura' => true,
                'token' => $token,
                'bancos' => $bancos
            ]);
            return;
        }
        
        // Generar CSRF token
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $_SESSION['client_csrf_token'] = bin2hex(random_bytes(32));
        
        $detalles = $modelo->obtenerDetalles($id);
        $this->renderizarSinLayout('cotizaciones/vistas/decision_cliente', [
            'titulo' => 'Decisión de Cotización - CYCSA',
            'cotizacion' => $cotizacion,
            'detalles' => $detalles,
            'soloLectura' => false,
            'csrf_token' => $_SESSION['client_csrf_token'],
            'token' => $token,
            'bancos' => $bancos
        ]);
    }

    public function procesarDecisionCliente(Peticion $peticion, Respuesta $respuesta): void {
        if ($peticion->esPost()) {
            $datos = $peticion->obtenerDatos();
            $id = (int)($datos['id'] ?? 0);
            $token = $datos['token'] ?? '';
            $accion = $datos['accion'] ?? '';
            $motivo_rechazo = trim($datos['motivo_rechazo'] ?? '');
            $csrf_token = $datos['csrf_token'] ?? '';
            
            // 1. Validar CSRF
            $sessionCsrf = $_SESSION['client_csrf_token'] ?? '';
            if (empty($csrf_token) || empty($sessionCsrf) || !hash_equals($sessionCsrf, $csrf_token)) {
                $respuesta->establecerCodigoEstado(403);
                $this->renderizarSinLayout('cotizaciones/vistas/decision_cliente', [
                    'titulo' => 'Error de Validación - CYCSA',
                    'error' => 'Falló la validación de seguridad (CSRF). Por favor, refresque la página e intente nuevamente.'
                ]);
                return;
            }
            
            // 2. Validar Cotización y Token
            $modelo = new CotizacionModelo();
            $cotizacion = $modelo->obtenerPorId($id);
            
            if (!$cotizacion || empty($token) || empty($cotizacion['token_seguridad']) || !hash_equals($cotizacion['token_seguridad'], $token)) {
                $respuesta->establecerCodigoEstado(403);
                $this->renderizarSinLayout('cotizaciones/vistas/decision_cliente', [
                    'titulo' => 'Acceso Denegado - CYCSA',
                    'error' => 'El enlace de decisión no es válido, ha expirado o no cuenta con los permisos necesarios.'
                ]);
                return;
            }
            
            // Si el estado ya es 'Aprobada por Cliente' o 'Rechazada por Cliente'
            if ($cotizacion['estado'] === 'Aprobada por Cliente' || $cotizacion['estado'] === 'Rechazada por Cliente') {
                $respuesta->redirigir("/Cycsa/publico/cotizaciones/decision-cliente?id=" . codificarId($id) . "&token={$token}");
                return;
            }
            
            // 3. Ejecutar Acción
            $nuevoEstado = '';
            $motivo = null;
            $metodo_pago = $datos['metodo_pago'] ?? null;
            $id_banco_cuenta = !empty($datos['id_banco_cuenta']) ? (int)$datos['id_banco_cuenta'] : null;
            $referencia_pago = !empty($datos['referencia_pago']) ? trim($datos['referencia_pago']) : null;
            $porcentaje_pago_inmediato = isset($datos['porcentaje_pago_inmediato']) ? (float)$datos['porcentaje_pago_inmediato'] : 100.00;
            $monto_pago_inmediato = isset($datos['monto_pago_inmediato']) ? (float)$datos['monto_pago_inmediato'] : 0.00;
            $monto_credito = isset($datos['monto_credito']) ? (float)$datos['monto_credito'] : 0.00;
            $efectivo_recibido = !empty($datos['efectivo_recibido']) ? (float)$datos['efectivo_recibido'] : null;
            $efectivo_vuelto = !empty($datos['efectivo_vuelto']) ? (float)$datos['efectivo_vuelto'] : null;
            $dias_credito = !empty($datos['dias_credito']) ? (int)$datos['dias_credito'] : 30;

            if ($accion === 'aceptar') {
                $nuevoEstado = 'Aprobada por Cliente';
            } elseif ($accion === 'rechazar') {
                $nuevoEstado = 'Rechazada por Cliente';
                if (empty($motivo_rechazo)) {
                    $modeloContabilidad = new \Cycsa\Modulos\Contabilidad\Modelos\ContabilidadModelo();
                    $bancos = $modeloContabilidad->obtenerCuentasBancarias();
                    
                    $this->renderizarSinLayout('cotizaciones/vistas/decision_cliente', [
                        'titulo' => 'Error - CYCSA',
                        'cotizacion' => $cotizacion,
                        'detalles' => $modelo->obtenerDetalles($id),
                        'soloLectura' => false,
                        'csrf_token' => $_SESSION['client_csrf_token'],
                        'token' => $token,
                        'bancos' => $bancos,
                        'error' => 'Debe especificar el motivo del rechazo para poder procesar la solicitud.'
                    ]);
                    return;
                }
                $motivo = $motivo_rechazo;
            } else {
                $respuesta->establecerCodigoEstado(400);
                die("Acción no válida.");
            }
            
            $exito = $modelo->registrarDecisionCliente(
                $id, 
                $nuevoEstado, 
                $motivo, 
                $metodo_pago, 
                $id_banco_cuenta, 
                $referencia_pago,
                $porcentaje_pago_inmediato,
                $monto_pago_inmediato,
                $monto_credito,
                $efectivo_recibido,
                $efectivo_vuelto,
                $dias_credito
            );
            
            if ($exito) {
                // Registrar en la bitácora de base de datos
                $descAccion = ($accion === 'aceptar') 
                    ? 'Cotización aprobada en línea por el cliente' 
                    : 'Cotización rechazada en línea por el cliente (Motivo: ' . $motivo . ')';
                registrarBitacora('cotizaciones', ($accion === 'aceptar' ? 'aprobar_cliente' : 'rechazar_cliente'), $descAccion . ': ' . $cotizacion['codigo'], $id);
                
                // 4. Registrar auditoría en log
                $rutaLog = dirname(__DIR__, 4) . '/storage/logs/cotizaciones_auditoria.log';
                if (!file_exists(dirname($rutaLog))) {
                    @mkdir(dirname($rutaLog), 0777, true);
                }
                $ip = $_SERVER['REMOTE_ADDR'] ?? 'Desconocida';
                $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'Desconocido';
                $fecha = date('Y-m-d H:i:s');
                $logMsg = "[{$fecha}] Cotización ID: {$id} | Código: {$cotizacion['codigo']} | Acción: {$nuevoEstado} | Motivo: " . ($motivo ?? 'N/A') . " | IP: {$ip} | UA: {$userAgent}\n";
                @file_put_contents($rutaLog, $logMsg, FILE_APPEND);
                
                // 5. Enviar correo de notificación al creador de la cotización
                $destinatarioCreador = !empty($cotizacion['creador_email']) ? $cotizacion['creador_email'] : '';
                $tituloNotificacion = "Decisión del Cliente: Cotización " . $cotizacion['codigo'] . " - " . $nuevoEstado;
                $motivoHtml = '';
                if ($accion === 'rechazar') {
                    $motivoHtml = "
                    <div style=\"background: #fff5f5; padding: 15px; border-radius: 6px; border-left: 4px solid #e53e3e; margin-top: 15px;\">
                        <p style=\"margin: 0; font-weight: bold; color: #c53030;\">Motivo del rechazo:</p>
                        <p style=\"margin: 5px 0 0 0; color: #2d3748;\">" . htmlspecialchars($motivo, ENT_QUOTES, 'UTF-8') . "</p>
                    </div>";
                }
                
                $badgeColor = ($accion === 'aceptar') ? '#10b981' : '#ef4444';
                $badgeText = ($accion === 'aceptar') ? 'APROBADA POR EL CLIENTE' : 'RECHAZADA POR EL CLIENTE';
                
                $mensajeCreador = "
                <html>
                <head>
                  <title>Decisión del Cliente</title>
                </head>
                <body style=\"font-family: Arial, sans-serif; line-height: 1.6; color: #333;\">
                  <div style=\"max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #e2e8f0; border-radius: 8px;\">
                    <h2 style=\"color: #103487; border-bottom: 2px solid #103487; padding-bottom: 10px;\">Decisión del Cliente</h2>
                    <p>Estimado <strong>" . htmlspecialchars($cotizacion['creador_nombre'], ENT_QUOTES, 'UTF-8') . "</strong>,</p>
                    <p>Le notificamos que el cliente ha registrado su decisión sobre la cotización <strong>" . htmlspecialchars($cotizacion['codigo'], ENT_QUOTES, 'UTF-8') . "</strong>.</p>
                    
                    <div style=\"text-align: center; margin: 25px 0;\">
                        <span style=\"background-color: {$badgeColor}; color: white; padding: 10px 20px; border-radius: 30px; font-weight: bold; font-size: 14px; display: inline-block; text-transform: uppercase;\">
                            {$badgeText}
                        </span>
                    </div>
                    
                    <div style=\"background: #f8f9fa; padding: 15px; border-radius: 6px; margin: 20px 0; border: 1px solid #e9ecef;\">
                        <p style=\"margin: 5px 0;\"><strong>Código:</strong> " . htmlspecialchars($cotizacion['codigo'], ENT_QUOTES, 'UTF-8') . "</p>
                        <p style=\"margin: 5px 0;\"><strong>Cliente:</strong> " . htmlspecialchars($cotizacion['cliente_nombre'], ENT_QUOTES, 'UTF-8') . "</p>
                        <p style=\"margin: 5px 0;\"><strong>Proyecto:</strong> " . htmlspecialchars($cotizacion['nombre_proyecto'], ENT_QUOTES, 'UTF-8') . "</p>
                        <p style=\"margin: 5px 0;\"><strong>Total:</strong> C$ " . number_format($cotizacion['total'], 2) . "</p>
                        <p style=\"margin: 5px 0;\"><strong>Fecha y Hora:</strong> {$fecha}</p>
                    </div>
                    {$motivoHtml}
                    
                    <p>Puede ver el detalle completo en el panel administrativo de CYCSA.</p>
                    <hr style=\"border: none; border-top: 1px solid #e2e8f0; margin: 20px 0;\">
                    <p style=\"font-size: 14px; font-weight: bold; color: #103487;\">CYCSA Laboratorio de Ensayos</p>
                  </div>
                </body>
                </html>
                ";
                
                if (!empty($destinatarioCreador)) {
                    enviarCorreo($destinatarioCreador, $tituloNotificacion, $mensajeCreador);
                }
                
                // 6. Renderizar pantalla de confirmación exitosa
                $this->renderizarSinLayout('cotizaciones/vistas/decision_cliente', [
                    'titulo' => 'Decisión Registrada con Éxito - CYCSA',
                    'cotizacion' => $cotizacion,
                    'confirmacionExito' => true,
                    'accion_exitosa' => $accion,
                    'motivo' => $motivo
                ]);
            } else {
                $respuesta->establecerCodigoEstado(500);
                die("Error interno al registrar la decisión.");
            }
        }
    }

    public function enviarRevision(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        if (!tienePermiso('cotizaciones', 'crear_editar')) {
            $respuesta->redirigir('/Cycsa/publico/cotizaciones');
            if (!defined('PHPUNIT_RUNNING')) { exit; }
            return;
        }
        if ($peticion->esPost()) {
            $datos = $peticion->obtenerDatos();
            $id = decodificarId($datos['id'] ?? '') ?? (int)($datos['id'] ?? 0);
            
            // CSRF Check
            if (!isset($datos['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $datos['csrf_token'])) {
                $respuesta->redirigir('/Cycsa/publico/cotizaciones/detalle?id=' . codificarId($id));
                return;
            }
            
            $modelo = new CotizacionModelo();
            $cot = $modelo->obtenerPorId($id);
            if ($cot && $cot['estado'] === 'Borrador') {
                $modelo->actualizarEstado($id, 'En Revision', $cot['id_usuario_revisor'] ?? $_SESSION['usuario_id'], $cot['motivo_observacion'], $cot['token_seguridad']);
                registrarBitacora('cotizaciones', 'enviar_revision', 'Cotización enviada a revisión de Gerencia: ' . $cot['codigo'], $id);
                $_SESSION['envio_exitoso'] = "¡Cotización " . $cot['codigo'] . " enviada a revisión de Gerencia exitosamente!";
            }
             $respuesta->redirigir('/Cycsa/publico/cotizaciones/detalle?id=' . codificarId($id));
        }
    }

    public function procesarDecisionAdministrativa(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        if (!tienePermiso('cotizaciones', 'crear_editar')) {
            $respuesta->redirigir('/Cycsa/publico/cotizaciones');
            exit;
        }

        if ($peticion->esPost()) {
            $datos = $peticion->obtenerDatos();
            $id = (int)($datos['id'] ?? 0);
            $accion = $datos['accion'] ?? '';
            $motivo_rechazo = trim($datos['motivo_rechazo'] ?? '');
            
            // Validar CSRF
            if (!isset($datos['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $datos['csrf_token'])) {
                $respuesta->redirigir('/Cycsa/publico/cotizaciones/detalle?id=' . codificarId($id));
                return;
            }

            $modelo = new CotizacionModelo();
            $cotizacion = $modelo->obtenerPorId($id);

            if (!$cotizacion || $cotizacion['estado'] !== 'Enviada al Cliente') {
                $respuesta->redirigir('/Cycsa/publico/cotizaciones/detalle?id=' . codificarId($id));
                return;
            }

            $nuevoEstado = '';
            $motivo = null;
            $metodo_pago = $datos['metodo_pago'] ?? null;
            $id_banco_cuenta = !empty($datos['id_banco_cuenta']) ? (int)$datos['id_banco_cuenta'] : null;
            $referencia_pago = !empty($datos['referencia_pago']) ? trim($datos['referencia_pago']) : null;
            $porcentaje_pago_inmediato = isset($datos['porcentaje_pago_inmediato']) ? (float)$datos['porcentaje_pago_inmediato'] : 100.00;
            $monto_pago_inmediato = isset($datos['monto_pago_inmediato']) ? (float)$datos['monto_pago_inmediato'] : 0.00;
            $monto_credito = isset($datos['monto_credito']) ? (float)$datos['monto_credito'] : 0.00;
            $efectivo_recibido = !empty($datos['efectivo_recibido']) ? (float)$datos['efectivo_recibido'] : null;
            $efectivo_vuelto = !empty($datos['efectivo_vuelto']) ? (float)$datos['efectivo_vuelto'] : null;
            $dias_credito = !empty($datos['dias_credito']) ? (int)$datos['dias_credito'] : 30;

            if ($accion === 'aceptar') {
                $nuevoEstado = 'Aprobada por Cliente';
            } elseif ($accion === 'rechazar') {
                $nuevoEstado = 'Rechazada por Cliente';
                if (empty($motivo_rechazo)) {
                    $_SESSION['envio_exitoso'] = 'Error: Debe especificar el motivo del rechazo.';
                    $respuesta->redirigir('/Cycsa/publico/cotizaciones/detalle?id=' . codificarId($id));
                    return;
                }
                $motivo = $motivo_rechazo;
            } else {
                $respuesta->establecerCodigoEstado(400);
                die("Acción no válida.");
            }

            $exito = $modelo->registrarDecisionCliente(
                $id, 
                $nuevoEstado, 
                $motivo, 
                $metodo_pago, 
                $id_banco_cuenta, 
                $referencia_pago,
                $porcentaje_pago_inmediato,
                $monto_pago_inmediato,
                $monto_credito,
                $efectivo_recibido,
                $efectivo_vuelto,
                $dias_credito
            );

            if ($exito) {
                // Registrar en la bitácora de base de datos
                $descAccion = ($accion === 'aceptar') 
                    ? 'Cotización aprobada por el Administrador en nombre del cliente' 
                    : 'Cotización rechazada por el Administrador en nombre del cliente (Motivo: ' . $motivo . ')';
                registrarBitacora('cotizaciones', ($accion === 'aceptar' ? 'aprobar_admin_cliente' : 'rechazar_admin_cliente'), $descAccion . ': ' . $cotizacion['codigo'], $id);

                // Registrar auditoría en log
                $rutaLog = dirname(__DIR__, 4) . '/storage/logs/cotizaciones_auditoria.log';
                if (!file_exists(dirname($rutaLog))) {
                    @mkdir(dirname($rutaLog), 0777, true);
                }
                $ip = $_SERVER['REMOTE_ADDR'] ?? 'Desconocida';
                $fecha = date('Y-m-d H:i:s');
                $usuarioNombre = $_SESSION['usuario_nombre'] ?? 'Administrador/Vendedor';
                $usuarioId = $_SESSION['usuario_id'] ?? 0;
                
                $logMsg = "[{$fecha}] Cotización ID: {$id} | Código: {$cotizacion['codigo']} | Acción: {$nuevoEstado} (APROBADO EN NOMBRE DEL CLIENTE por {$usuarioNombre} ID: {$usuarioId}) | Motivo: " . ($motivo ?? 'N/A') . " | IP Admin: {$ip}\n";
                @file_put_contents($rutaLog, $logMsg, FILE_APPEND);

                $_SESSION['envio_exitoso'] = "¡Se ha registrado la decisión del cliente ({$nuevoEstado}) correctamente!";
            } else {
                $_SESSION['envio_exitoso'] = "Error al intentar actualizar la decisión de la cotización.";
            }

            $respuesta->redirigir('/Cycsa/publico/cotizaciones/detalle?id=' . codificarId($id));
        }
    }

    public function obtenerBitacoraAjax(Peticion $peticion, Respuesta $respuesta): void {
        if (!isset($_SESSION['usuario_id'])) {
            $respuesta->enviarJson(['error' => 'No autorizado'], 403);
            return;
        }
        $id = decodificarId($_GET['id'] ?? '') ?? (int)($_GET['id'] ?? 0);
        if ($id <= 0) {
            $respuesta->enviarJson([]);
            return;
        }
        $db = \Cycsa\Nucleo\Conexion::obtenerInstancia();
        $stmt = $db->prepare("SELECT id, usuario_nombre, accion, descripcion, ip, fecha_creacion FROM bitacora WHERE modulo = 'cotizaciones' AND id_referencia = :id ORDER BY id ASC");
        $stmt->execute(['id' => $id]);
        $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($logs as &$log) {
            $log['fecha_amigable'] = date('d/m/Y h:i A', strtotime($log['fecha_creacion']));
        }
        
        $respuesta->enviarJson($logs);
    }

    public function imprimir(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        if (!tienePermiso('cotizaciones', 'ver')) {
            $respuesta->redirigir('/Cycsa/publico/panel');
            exit;
        }
        $id = decodificarId($_GET['id'] ?? '') ?? (int)($_GET['id'] ?? 0);
        $completo = (int)($_GET['completo'] ?? 0);
        $versionSolicitada = isset($_GET['version']) ? (int)$_GET['version'] : null;

        $modelo = new CotizacionModelo();
        $cotizacion = $modelo->obtenerPorId($id);
        if (!$cotizacion) { 
            $respuesta->redirigir('/Cycsa/publico/cotizaciones'); 
            return; 
        }

        $versionActual = max(1, (int)($cotizacion['version'] ?? 1));
        $versionImpresa = $versionActual;

        if ($versionSolicitada !== null && $versionSolicitada < $versionActual) {
            $versionRow = $modelo->obtenerVersionHistorica($id, $versionSolicitada);
            if ($versionRow && !empty($versionRow['datos_json'])) {
                $snapshot = json_decode($versionRow['datos_json'], true) ?: [];
                $detalles = $snapshot['detalles'] ?? [];
                // Unir datos de snapshot con la cotización base para preservar todos los campos
                $cotizacion = array_merge($cotizacion, $snapshot);
                $cotizacion['version'] = $versionSolicitada;
                $cotizacion['fecha_creacion'] = $versionRow['fecha_creacion'] ?? $cotizacion['fecha_creacion'];
                $versionImpresa = $versionSolicitada;
            } else {
                $detalles = $modelo->obtenerDetalles($id);
            }
        } else {
            $detalles = $modelo->obtenerDetalles($id);
        }
        
        if ($completo === 1) {
            $pdfContenido = generarCotizacionCompletaPDF($cotizacion, $detalles);
        } else {
            $pdfContenido = generarCotizacionPDF($cotizacion, $detalles);
        }
        
        $sufijoVersion = "_V{$versionImpresa}";
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="Cotizacion_' . $cotizacion['codigo'] . $sufijoVersion . ($completo ? '_Completa' : '') . '.pdf"');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
        echo $pdfContenido;
        exit;
    }

    private function procesarDetalles($datos): array {
        $detalles = [];
        $prodModelo = new ProductoModelo();
        for ($i = 0; $i < count($datos['ensayo_desc'] ?? []); $i++) {
            if (!empty(trim($datos['ensayo_desc'][$i]))) {
                $id_prod = !empty($datos['ensayo_id_producto'][$i]) ? (int)$datos['ensayo_id_producto'][$i] : null;
                $cant = (float)$datos['ensayo_cant'][$i]; 
                $prec = (float)$datos['ensayo_precio'][$i];

                // Obtener datos del formulario
                $condiciones = !empty(trim($datos['ensayo_condiciones'][$i] ?? '')) ? trim($datos['ensayo_condiciones'][$i]) : null;
                $procedimiento = !empty(trim($datos['ensayo_procedimiento'][$i] ?? '')) ? trim($datos['ensayo_procedimiento'][$i]) : null;
                $unidad = !empty(trim($datos['ensayo_unidad'][$i] ?? '')) ? trim($datos['ensayo_unidad'][$i]) : 'Unidad';
                $codigo = !empty(trim($datos['ensayo_codigo'][$i] ?? '')) ? trim($datos['ensayo_codigo'][$i]) : null;
                $norma = !empty(trim($datos['ensayo_norma'][$i] ?? '')) ? trim($datos['ensayo_norma'][$i]) : null;
                $formato = !empty(trim($datos['ensayo_formato'][$i] ?? '')) ? trim($datos['ensayo_formato'][$i]) : null;
                $obs = !empty(trim($datos['ensayo_obs'][$i] ?? '')) ? trim($datos['ensayo_obs'][$i]) : null;
                $descAdicional = !empty(trim($datos['ensayo_descripcion_adicional'][$i] ?? '')) ? trim($datos['ensayo_descripcion_adicional'][$i]) : null;

                // Si hay un producto del catálogo, completar datos faltantes desde la BD
                if ($id_prod) {
                    $producto = $prodModelo->obtenerPorId($id_prod);
                    if ($producto) {
                        if (empty($condiciones)) {
                            $condiciones = $producto['condiciones_muestra'] ?? null;
                        }
                        if (empty($procedimiento)) {
                            $procedimiento = $producto['procedimiento_muestreo'] ?: ($producto['norma_astm'] ?? null);
                        }
                        if (empty($unidad) || $unidad === 'Unidad') {
                            $unidad = $producto['unidad_medida'] ?? 'Unidad';
                        }
                        if (empty($codigo)) {
                            $codigo = $producto['codigo_servicio'] ?? null;
                        }
                        if (empty($norma)) {
                            $norma = $producto['norma_astm'] ?? null;
                        }
                        if (empty($formato)) {
                            $formato = $producto['formato_reporte'] ?? null;
                        }
                        if (empty($obs)) {
                            $obs = $producto['observaciones'] ?? null;
                        }
                    }
                }

                $detalles[] = [
                    'id_producto' => $id_prod,
                    'descripcion' => trim($datos['ensayo_desc'][$i]), 
                    'condiciones_muestra' => $condiciones,
                    'procedimiento' => $procedimiento,
                    'unidad_medida' => $unidad,
                    'codigo_servicio' => $codigo,
                    'norma_astm' => $norma,
                    'formato_reporte' => $formato,
                    'observaciones' => $obs,
                    'descripcion_adicional' => $descAdicional,
                    'cantidad' => $cant, 
                    'precio' => $prec, 
                    'subtotal' => $cant * $prec
                ];
            }
        }
        return $detalles;
    }

    public function guardarResultadosItem(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        if (!tienePermiso('cotizaciones', 'crear_editar')) {
            $respuesta->redirigir('/Cycsa/publico/cotizaciones');
            exit;
        }

        if ($peticion->esPost()) {
            $datos = $peticion->obtenerDatos();
            $id_detalle = (int)($datos['id_detalle'] ?? 0);
            $id_cotizacion = (int)($datos['id_cotizacion'] ?? 0);
            $resultados_json = $datos['resultados_json'] ?? '';

            $redir = !empty($datos['redireccionar_a']) ? $datos['redireccionar_a'] : '/Cycsa/publico/cotizaciones/detalle?id=' . codificarId($id_cotizacion);

            if ($id_detalle <= 0) {
                $_SESSION['error'] = 'Detalle inválido.';
                $respuesta->redirigir($redir);
                return;
            }

            // CSRF
            if (!isset($datos['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $datos['csrf_token'])) {
                $_SESSION['error'] = 'Token CSRF inválido.';
                $respuesta->redirigir($redir);
                return;
            }

            // Update database
            $db = \Cycsa\Nucleo\Conexion::obtenerInstancia();
            $stmt = $db->prepare("UPDATE cotizacion_detalles SET resultados_json = :json WHERE id = :id");
            $exito = $stmt->execute(['json' => $resultados_json, 'id' => $id_detalle]);

            if ($exito) {
                $_SESSION['exito'] = 'Resultados de ensayo guardados exitosamente.';
            } else {
                $_SESSION['error'] = 'Error al guardar los resultados de ensayo.';
            }

            $respuesta->redirigir($redir);
        }
    }

    public function imprimirReporteItem(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesion($respuesta);
        if (!tienePermiso('cotizaciones', 'ver')) {
            $respuesta->redirigir('/Cycsa/publico/panel');
            exit;
        }

        $id_detalle = (int)($_GET['id_detalle'] ?? 0);
        if ($id_detalle <= 0) {
            $respuesta->redirigir('/Cycsa/publico/cotizaciones');
            return;
        }

        $modelo = new CotizacionModelo();
        $detalle = $modelo->obtenerDetallePorId($id_detalle);
        if (!$detalle) {
            $respuesta->redirigir('/Cycsa/publico/cotizaciones');
            return;
        }

        $cotizacion = $modelo->obtenerPorId((int)$detalle['id_cotizacion']);
        if (!$cotizacion) {
            $respuesta->redirigir('/Cycsa/publico/cotizaciones');
            return;
        }

        // Get format columns
        $columnas = $this->obtenerColumnasFormato($detalle['archivo_markdown']);
        if (empty($columnas)) {
            $columnas = ["Código laboratorio", "Nombre muestra", "Resultado"];
        }

        // Parse saved rows
        $db = \Cycsa\Nucleo\Conexion::obtenerInstancia();
        $formatosEdades = [
            'resistencia_de_concreto.md',
            'resistencia_de_mortero.md',
            'resistencia_de_nucleo_de_concreto.md',
            'formato_de_resistencia_de_a_la_flexion.md',
            'formato_de_resistencia_de_bloques.md',
            'resistencia_de_adoquines.md',
            'resistencia_de_ladrillo.md',
            'resistencia_de_martillo_suizo.md',
            'formato_de_lodo_concreto.md',
            'formato_de_reveniemiento_y_temperatura.md'
        ];
        $archivoMd = $detalle['archivo_markdown'] ?? '';
        $esEnsayoEdades = false;
        if (in_array($archivoMd, $formatosEdades)) {
            $stmtCount = $db->prepare("SELECT COUNT(*) FROM ensayo_edades WHERE id_detalle_cotizacion = :id_detalle AND identificador_especimen != 'Muestra' AND edad_dias > 0");
            $stmtCount->execute(['id_detalle' => $id_detalle]);
            $esEnsayoEdades = ((int)$stmtCount->fetchColumn() > 0);
        }

        if ($esEnsayoEdades) {
            $columnas = [
                "Cilindro",
                "Edad Evaluada",
                "Fecha Programada",
                "Fecha de Ensayo",
                "Carga Última (Lbs)",
                "Área Transversal (in²)",
                "Esfuerzo PSI",
                "Esfuerzo Kg/cm²",
                "% Diseño",
                "Estado / Alerta"
            ];
            $stmtLoteId = $db->prepare("SELECT id_lote FROM ensayo_edades WHERE id_detalle_cotizacion = :id_detalle LIMIT 1");
            $stmtLoteId->execute(['id_detalle' => $id_detalle]);
            $idLote = (int)$stmtLoteId->fetchColumn();

            $stmtLote = $db->prepare("SELECT lm.*, rm.codigo_muestra, rm.codigo_campo 
                                      FROM lotes_muestras lm
                                      JOIN recepcion_muestras rm ON lm.id_recepcion = rm.id
                                      WHERE lm.id = :id_lote");
            $stmtLote->execute(['id_lote' => $idLote]);
            $loteData = $stmtLote->fetch(PDO::FETCH_ASSOC) ?: [];

            $stmtEsp = $db->prepare("SELECT * FROM ensayo_edades WHERE id_detalle_cotizacion = :id_detalle ORDER BY edad_dias ASC, identificador_especimen ASC");
            $stmtEsp->execute(['id_detalle' => $id_detalle]);
            $especimenesList = $stmtEsp->fetchAll(PDO::FETCH_ASSOC);

            $filas = [];
            foreach ($especimenesList as $esp) {
                $fila = [];
                foreach ($columnas as $col) {
                    $colLower = mb_strtolower(trim($col));
                    $val = '';
                    
                    if (strpos($colLower, 'código') !== false || strpos($colLower, 'codigo') !== false) {
                        $val = $loteData['codigo_muestra'] ?? '';
                    } elseif (strpos($colLower, 'nombre muestra') !== false || strpos($colLower, 'elemento') !== false || strpos($colLower, 'descripción') !== false || strpos($colLower, 'descripcion') !== false) {
                        $val = ($loteData['nombre_lote'] ?? '') . ' (' . ($esp['identificador_especimen'] ?? '') . ')';
                    } elseif (strpos($colLower, 'cilindro') !== false || strpos($colLower, 'especímen') !== false || strpos($colLower, 'especimen') !== false) {
                        $val = $esp['identificador_especimen'] ?? '';
                    } elseif (strpos($colLower, 'edad') !== false) {
                        $val = ($esp['edad_dias'] ?? '0') . ' días';
                    } elseif (strpos($colLower, 'fecha de fabricación') !== false || strpos($colLower, 'fabricacion') !== false || strpos($colLower, 'moldeo') !== false) {
                        $val = !empty($loteData['fecha_moldeo']) ? date('d/m/Y', strtotime($loteData['fecha_moldeo'])) : '';
                    } elseif (strpos($colLower, 'fecha programada') !== false || strpos($colLower, 'programada') !== false) {
                        $val = !empty($esp['fecha_programada']) ? date('d/m/Y', strtotime($esp['fecha_programada'])) : '—';
                    } elseif (strpos($colLower, 'fecha de ensayo') !== false || strpos($colLower, 'fecha de ruptura') !== false || strpos($colLower, 'ruptura') !== false || strpos($colLower, 'fecha ensaye') !== false || strpos($colLower, 'fecha de ensaye') !== false || strpos($colLower, 'ensaye real') !== false) {
                        $val = !empty($esp['fecha_ensaye_real']) ? date('d/m/Y', strtotime($esp['fecha_ensaye_real'])) : '—';
                    } elseif (strpos($colLower, 'carga') !== false) {
                        $val = $esp['carga_lbs'] ? number_format($esp['carga_lbs'], 1) : '—';
                    } elseif (strpos($colLower, 'área') !== false || strpos($colLower, 'area') !== false) {
                        $val = $esp['area_in2'] ? number_format($esp['area_in2'], 3) : '—';
                    } elseif (strpos($colLower, 'compresión (lb/in²)') !== false || strpos($colLower, 'compresión (psi)') !== false || strpos($colLower, 'psi') !== false || strpos($colLower, 'r. compresión') !== false || strpos($colLower, 'esfuerzo psi') !== false) {
                        $val = $esp['resistencia_psi'] ? number_format($esp['resistencia_psi'], 0) : '—';
                    } elseif (strpos($colLower, 'compresión (kg/cm²)') !== false || strpos($colLower, 'kg/cm²') !== false || strpos($colLower, 'resistencia.') !== false || strpos($colLower, 'compresión.') !== false || strpos($colLower, 'esfuerzo kg') !== false) {
                        $val = $esp['resistencia_kgcm2'] ? number_format($esp['resistencia_kgcm2'], 1) : '—';
                    } elseif (strpos($colLower, '%') !== false || strpos($colLower, 'porcentaje') !== false) {
                        $val = $esp['porcentaje_diseno'] ? number_format($esp['porcentaje_diseno'], 1) . '%' : '—';
                    } elseif (strpos($colLower, 'diseño') !== false || strpos($colLower, 'diseno') !== false) {
                        $val = $loteData['diseno_resistencia'] ?? '';
                    } elseif (strpos($colLower, 'reven.') !== false || strpos($colLower, 'slump') !== false) {
                        if (strpos($colLower, 'in') !== false) {
                            $val = $loteData['revenimiento_in'] ? $loteData['revenimiento_in'] . ' in' : '—';
                        } else {
                            $val = $loteData['revenimiento_cm'] ? $loteData['revenimiento_cm'] . ' cm' : '—';
                        }
                    } elseif (strpos($colLower, 'temp') !== false) {
                        $val = $loteData['temperatura_c'] ? $loteData['temperatura_c'] . ' °C' : '—';
                    } elseif (strpos($colLower, 'estado') !== false || strpos($colLower, 'cumple') !== false || strpos($colLower, 'alerta') !== false) {
                        if (($esp['estado'] ?? '') === 'Completado') {
                            $val = ($esp['cumple_norma'] ?? 0) ? 'Cumple' : 'Alerta';
                        } else {
                            $val = 'Pendiente';
                        }
                    }
                    
                    $fila[$col] = $val;
                }
                $filas[] = $fila;
            }
        } else {
            $resultados = json_decode($detalle['resultados_json'] ?? '', true) ?: [];
            $filas = isset($resultados['filas']) && is_array($resultados['filas'])
                ? $resultados['filas']
                : (array_is_list($resultados) ? $resultados : []);
            $filas = filtrarFilasPublicasMatriz($filas);
        }

        $pdfContenido = generarReporteEnsayoPDF($cotizacion, $detalle, $columnas, $filas);

        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="Reporte_' . str_replace(' ', '_', $detalle['formato_nombre']) . '_' . $cotizacion['codigo'] . '.pdf"');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
        echo $pdfContenido;
        exit;
    }

    private function obtenerColumnasFormato(?string $archivo_markdown): array {
        if (empty($archivo_markdown)) return [];
        $rutaJson = dirname(__DIR__, 4) . '/database/ensayos/formatos_schema.json';
        if (file_exists($rutaJson)) {
            $data = json_decode(file_get_contents($rutaJson), true);
            return $data[$archivo_markdown]['columns'] ?? [];
        }
        return [];
    }

    // 🌐 VISTA PÚBLICA PARA SOLICITUD DE COTIZACIÓN POR PARTE DEL CLIENTE
    public function mostrarSolicitudPublica(Peticion $peticion, Respuesta $respuesta): void {
        $exitoCodigo = null;
        if (isset($_GET['exito'])) {
            if (isset($_SESSION['solicitud_publica_exito'])) {
                $exitoCodigo = $_SESSION['solicitud_publica_exito'];
                // Unset to make it a one-time load
                unset($_SESSION['solicitud_publica_exito']);
            } else {
                // Manual url query tampering detected. Redirect back to form.
                $respuesta->redirigir('/Cycsa/publico/solicitar-cotizacion');
                return;
            }
        }

        $prodModelo = new ProductoModelo();
        $todosProductos = $prodModelo->obtenerTodos('', '', 1); // Solo productos activos
        
        // Excluir productos de tipo Movilización o que contengan "movilizac"
        $productos = [];
        foreach ($todosProductos as $p) {
            $tipoMatriz = strtolower($p['matriz_tipo'] ?? '');
            $ensServicio = strtolower($p['ensayo_servicio'] ?? '');
            $nomComercial = strtolower($p['nombre_comercial'] ?? '');
            
            if ($tipoMatriz === 'movilización' || $tipoMatriz === 'movilizacion' 
                || strpos($ensServicio, 'movilizac') !== false 
                || strpos($nomComercial, 'movilizac') !== false) {
                continue;
            }
            $productos[] = $p;
        }

        // Obtener categorías y excluir 'Movilización'
        $rawCategorias = $prodModelo->obtenerCategorias();
        $categorias = [];
        foreach ($rawCategorias as $cat) {
            $catLower = strtolower($cat);
            if ($catLower === 'movilización' || $catLower === 'movilizacion') {
                continue;
            }
            $categorias[] = $cat;
        }

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        $this->renderizarSinLayout('cotizaciones/vistas/solicitar_publica', [
            'titulo' => 'Solicitud de Cotización - CYCSA',
            'productos' => $productos,
            'categorias' => $categorias,
            'exitoCodigo' => $exitoCodigo,
            'csrf_token' => $_SESSION['csrf_token']
        ]);
    }

    // 💾 PROCESAR LA SOLICITUD DE COTIZACIÓN PÚBLICA (Genera Borrador en ERP)
    public function procesarSolicitudPublica(Peticion $peticion, Respuesta $respuesta): void {
        if ($peticion->esPost()) {
            $datos = $peticion->obtenerDatos();

            // 🔒 Validación de Token Anti-CSRF
            $tokenPost = $datos['csrf_token'] ?? '';
            if (empty($tokenPost) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $tokenPost)) {
                $respuesta->redirigir('/Cycsa/publico/solicitar-cotizacion?error=' . urlencode('Token de seguridad inválido o expirado. Por favor, recargue el formulario.'));
                return;
            }

            $cliModelo = new ClienteModelo();
            $cotModelo = new CotizacionModelo();

            // 1. Obtener o registrar el cliente
            $idCliente = null;
            $identificacion = trim($datos['identificacion'] ?? '');

            if ($datos['id_cliente'] === 'new') {
                // Verificar si ya existe un cliente con esa identificación para no duplicarlo
                $existingClient = $cliModelo->obtenerPorIdentificacion($identificacion);
                if ($existingClient) {
                    $idCliente = (int)$existingClient['id'];
                } else {
                    $tipoCliente = trim($datos['tipo_cliente'] ?? 'Jurídico');
                    $nombreCliente = trim($datos['nombre_cliente'] ?? '');
                    
                    $datosCliente = [
                        'tipo_cliente' => $tipoCliente,
                        'nombre_cliente' => $nombreCliente,
                        'primer_apellido' => trim($datos['primer_apellido'] ?? ''),
                        'segundo_apellido' => trim($datos['segundo_apellido'] ?? ''),
                        'numero_ruc' => ($tipoCliente === 'Jurídico') ? $identificacion : null,
                        'numero_cedula' => ($tipoCliente === 'Natural') ? $identificacion : null,
                        'identificacion' => $identificacion,
                        'email' => trim($datos['email'] ?? ''),
                        'telefono' => trim($datos['telefono'] ?? ''),
                        'direccion' => trim($datos['direccion'] ?? ''),
                        'contacto_nombre' => trim($datos['contacto_nombre'] ?? ''),
                        'contacto_apellido' => trim($datos['contacto_apellido'] ?? ''),
                        'contacto_cargo' => trim($datos['contacto_cargo'] ?? ''),
                        'activo' => 1
                    ];

                    if ($cliModelo->guardar($datosCliente)) {
                        $db = \Cycsa\Nucleo\Conexion::obtenerInstancia();
                        $idCliente = (int)$db->lastInsertId();
                        registrarBitacora('clientes', 'crear_publico', 'Cliente registrado desde portal público: ' . $nombreCliente, $idCliente);
                    } else {
                        // Error de BD
                        $respuesta->redirigir('/Cycsa/publico/solicitar-cotizacion?error=' . urlencode('Error al registrar los datos del cliente.'));
                        return;
                    }
                }
            } else {
                $idCliente = (int)$datos['id_cliente'];
            }

            // 2. Procesar detalles de los ensayos seleccionados
            $detalles = [];
            $subtotalGeneral = 0.00;
            $prodModelo = new ProductoModelo();

            if (!empty($datos['productos']) && is_array($datos['productos'])) {
                foreach ($datos['productos'] as $idProd => $item) {
                    $cantidad = (int)($item['cantidad'] ?? 0);
                    if ($cantidad <= 0) {
                        continue;
                    }

                    $producto = $prodModelo->obtenerPorId((int)$idProd);
                    if ($producto) {
                        $precio = (float)($producto['precio'] ?? 0.00);
                        $subtotal = $precio * $cantidad;
                        $subtotalGeneral += $subtotal;

                        $detalles[] = [
                            'id_producto' => $producto['id'],
                            'descripcion' => $producto['ensayo_servicio'],
                            'codigo_servicio' => $producto['codigo_servicio'] ?? null,
                            'norma_astm' => $producto['norma_astm'] ?? null,
                            'formato_reporte' => $producto['formato_reporte'] ?? null,
                            'observaciones' => trim($item['observaciones'] ?? ''),
                            'cantidad' => $cantidad,
                            'precio' => $precio,
                            'subtotal' => $subtotal
                        ];
                    }
                }
            }

            if (empty($detalles)) {
                $respuesta->redirigir('/Cycsa/publico/solicitar-cotizacion?error=' . urlencode('Debe seleccionar al menos un producto/ensayo para solicitar la cotización.'));
                return;
            }

            // Calcular impuestos (15% IVA estándar)
            $impuestoGeneral = $subtotalGeneral * 0.15;
            $totalGeneral = $subtotalGeneral + $impuestoGeneral;

            // 3. Generar cabecera de cotización
            $codigo = $cotModelo->generarCodigoUnico();
            
            // Obtener el ID del primer usuario administrador activo
            $db = \Cycsa\Nucleo\Conexion::obtenerInstancia();
            $stmtAdmin = $db->query("SELECT id FROM usuarios WHERE id_rol = 1 AND activo = 1 LIMIT 1");
            $adminId = (int)$stmtAdmin->fetchColumn();
            if (!$adminId) {
                $adminId = 1; // Fallback
            }

            $cabecera = [
                'codigo' => $codigo,
                'id_cliente' => $idCliente,
                'tipo_moneda' => 1, // Córdoba (C$) por defecto
                'id_usuario_creador' => $adminId,
                'atencion_a' => trim($datos['atencion_a'] ?? ''),
                'nombre_proyecto' => trim($datos['nombre_proyecto'] ?? ''),
                'direccion_proyecto' => trim($datos['direccion_proyecto'] ?? ''),
                'prioridad' => $datos['prioridad'] ?? 'Normal',
                'fecha_limite' => null,
                'condicion_pago' => 'Por definir',
                'tiempo_entrega' => 'Por definir',
                'vigencia_oferta' => 'Por definir',
                'configuracion_notas' => null,
                'contactos' => trim($datos['contactos'] ?? ''),
                'subtotal' => $subtotalGeneral,
                'descuento' => 0.00,
                'exonerado' => 0,
                'exoneracion_no' => null,
                'impuesto' => $impuestoGeneral,
                'total' => $totalGeneral,
                'fecha_entrega' => null,
                'fecha_seguimiento' => null
            ];

            if ($cotModelo->guardarCotizacionCompleta($cabecera, $detalles)) {
                registrarBitacora('cotizaciones', 'crear_publico', 'Nueva solicitud de cotización recibida vía Web: ' . $codigo);
                $_SESSION['solicitud_publica_exito'] = $codigo;
                $respuesta->redirigir('/Cycsa/publico/solicitar-cotizacion?exito=1');
            } else {
                $respuesta->redirigir('/Cycsa/publico/solicitar-cotizacion?error=' . urlencode('No se pudo guardar la solicitud de cotización.'));
            }
        }
    }

    private function obtenerPlantillaAnexoDefecto(): string {
        return '<h3>1. Objeto</h3>
<p>CYCSA presenta el presente Anexo Técnico correspondiente al servicio de <strong>Diseño de Mezclas de Concreto para Planta Concentradora – Proyecto Porvenir</strong>, desarrollado conforme a los requerimientos establecidos en el Pliego de Condiciones y aplicando el Método ACI 211 para diseño de mezclas de concreto. El objetivo del servicio es determinar diseños de mezcla que permitan la colocación mediante bombeo y el cumplimiento de las resistencias requeridas para el proyecto.</p>

<h4>1.1 Forma de pago</h4>
<p>La forma de pago del Servicio cotizado es <strong>30% anticipo</strong> del monto total del contrato y <strong>70% contra entrega</strong> con trámite de pago de factura 15 días.</p>

<h3>2. Alcance del Servicio</h3>
<p>El alcance contempla la ejecución de ensayos de laboratorio para caracterización de materiales, elaboración de diseños de mezcla y emisión de informe técnico. No incluye movilización por traslado de muestra; el cliente las entrega en KM 83.5 Carretera León Managua.</p>

<h4>2.1 Ensayos en agregados</h4>
<p>Aplicables a materiales provenientes de las canteras: <em>Pioneer; Cantera Norte; Cantera No. 5</em>.<br>
<strong>Incluye:</strong></p>
<ul>
    <li>Granulometría – ASTM C136 / ASTM C117</li>
    <li>Peso específico y absorción – ASTM C127 / ASTM C128</li>
    <li>Material que pasa tamiz No. 200 – ASTM C117</li>
    <li>Terrones de arcilla y partículas friables – ASTM C142</li>
    <li>Desgaste Los Ángeles – ASTM C131 / ASTM C535</li>
    <li>Forma de partículas – ASTM D4791</li>
    <li>Reactividad potencial a los álcalis de los agregados (Método de barras de mortero) ASTM C1260, INTE C167: tercerizado por CYCSA en Laboratorio LanammeUCR COSTA RICA.</li>
    <li>Sanidad con sulfatos – ASTM C88</li>
    <li>Trituración y preparación de muestras conforme cantidades requeridas para ensayo.</li>
</ul>
<p><em>Adicionalmente incluye:</em> toma y preparación de muestra de agregado fino y cemento para evaluación ASR bajo ASTM C1260; embalaje y entrega para retiro por parte del cliente.</p>

<h4>2.2 Ensayos para diseño de concreto</h4>
<p>Aplicables a los diseños correspondientes al agregado proveniente de cantera Pioneer.<br>
<strong>Incluye:</strong></p>
<ul>
    <li>Muestreo de concreto recién mezclado – ASTM C172</li>
    <li>Asentamiento (Slump) – ASTM C143</li>
    <li>Peso unitario – ASTM C138</li>
    <li>Contenido de aire – ASTM C231 / ASTM C173</li>
    <li>Resistencia a compresión – ASTM C39</li>
    <li>Ensayos de durabilidad y absorción (ASTM C642)</li>
</ul>
<p><strong>Diseños contemplados:</strong></p>
<ul>
    <li>Diseño de mezcla para 100 kg/cm²</li>
    <li>Diseño de mezcla para 210 kg/cm²</li>
    <li>Diseño de mezcla para 280 kg/cm² (sin aditivo)</li>
</ul>

<h4>2.3 Evaluación de calidad de agua</h4>
<p>Se consideran los siguientes parámetros:</p>
<ul>
    <li>Contenido de cloruros (Cl)</li>
    <li>Contenido de sulfatos (SO₄)</li>
    <li>Sólidos Totales Disueltos (TDS)</li>
    <li>Demanda Química de Oxígeno (DQO)</li>
    <li>pH</li>
    <li>Interpretación conforme ASTM C1602</li>
</ul>

<h3>3. Metodología de Trabajo</h3>
<ol>
    <li>Recepción y verificación de muestras.</li>
    <li>Preparación y acondicionamiento del material.</li>
    <li>Ejecución de ensayos conforme normas ASTM aplicables.</li>
    <li>Análisis e interpretación de resultados.</li>
    <li>Desarrollo de diseños de mezcla mediante método ACI 211.</li>
    <li>Elaboración y entrega de informe técnico.</li>
</ol>

<h3>4. Entregables</h3>
<p>CYCSA entregará:</p>
<ul>
    <li>Resultados de laboratorio de materiales evaluados.</li>
    <li>Diseño de mezcla para cada resistencia solicitada.</li>
    <li>Recomendaciones técnicas para fabricación del concreto.</li>
    <li>Informe técnico consolidado en formato digital (PDF).</li>
</ul>

<h4>4.1 Tiempos de entrega</h4>
<ul>
    <li><strong>Diseños de mezcla de concreto:</strong> Tiempo estimado de entrega de resultados: 20 días hábiles a partir del ingreso de las muestras.</li>
    <li><strong>Ensayo ASR:</strong> Servicio sujeto a programación del LanammeUCR. Actualmente existe disponibilidad a partir de finales de junio; puede variar dependiendo de la carga de trabajo del laboratorio al momento de la solicitud. El plazo de ejecución y entrega de resultados será confirmado por el laboratorio al momento de la aceptación de la solicitud, estimando un plazo de 60 días hábiles.</li>
</ul>

<h3>5. Exclusiones</h3>
<p>No se considera dentro del alcance económico ofertado:</p>
<ul>
    <li>Ensayo Descripción Petrográfica de Agregados para Concreto – ASTM C295.</li>
    <li>Actividades adicionales no descritas en el presente anexo.</li>
    <li>Rediseños derivados por cambio de materiales, especificaciones o criterios posteriores a la aprobación.</li>
</ul>

<h3>7. Condiciones Generales</h3>
<ul>
    <li>El servicio será ejecutado en las instalaciones del laboratorio de CYCSA.</li>
    <li>El cliente garantizará el suministro oportuno de muestras conforme cantidades requeridas.</li>
    <li>Los tiempos de ejecución iniciarán una vez recibidas las muestras y aprobación de la orden de servicio.</li>
    <li>Cualquier modificación al alcance deberá formalizarse mediante aprobación escrita.</li>
</ul>';
    }

    /**
     * Valida y almacena de forma segura cualquier documento adjunto a cotizaciones.
     * Previene ataques de ejecución remota de código (RCE) bloqueando scripts y ejecutables,
     * permitiendo cualquier formato de documento legítimo hasta 25 MB.
     */
    private function procesarArchivoAdjuntoSeguro(array $file, ?string &$errorMsg = null): ?string {
        $errorCode = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errorCode === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        if ($errorCode !== UPLOAD_ERR_OK) {
            $errorMsg = match ($errorCode) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'El archivo adjunto supera el tamaño máximo permitido por el servidor (25 MB).',
                UPLOAD_ERR_PARTIAL => 'El archivo adjunto se subió de forma incompleta. Intenta nuevamente.',
                default => 'No se pudo cargar el archivo adjunto (código de error ' . $errorCode . ').',
            };
            error_log("Archivo adjunto rechazado: error de carga PHP ({$errorCode})");
            return null;
        }

        $maxBytes = 25 * 1024 * 1024; // 25 MB
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0) {
            $errorMsg = 'El archivo adjunto está vacío.';
            error_log('Archivo adjunto rechazado: archivo vacío.');
            return null;
        }
        if ($size > $maxBytes) {
            $mb = number_format($size / 1048576, 1);
            $errorMsg = "El archivo adjunto ({$mb} MB) supera el límite máximo permitido de 25 MB.";
            error_log("Archivo adjunto rechazado: supera 25 MB ({$size} bytes)");
            return null;
        }

        $nombreOriginal = (string)($file['name'] ?? '');
        $ext = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));
        if ($ext === '' || preg_match('/^[a-z0-9]{1,10}$/', $ext) !== 1) {
            $errorMsg = 'El archivo adjunto debe tener una extensión válida.';
            error_log("Archivo adjunto rechazado: extensión inválida '{$ext}'");
            return null;
        }

        $extensionesBloqueadas = [
            'php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'php8', 'phps', 'phar', 'pht',
            'exe', 'bat', 'cmd', 'com', 'msi', 'dll', 'scr', 'vbs', 'vbe',
            'js', 'jse', 'mjs', 'cjs', 'wsf', 'wsh', 'ps1', 'psm1',
            'sh', 'bash', 'zsh', 'cgi', 'pl', 'py', 'rb', 'asp', 'aspx', 'jsp', 'jspx',
            'hta', 'htaccess', 'htpasswd', 'ini', 'html', 'htm', 'xhtml', 'shtml',
            'svg', 'svgz', 'swf', 'lnk', 'reg', 'inf', 'jar',
        ];
        if (in_array($ext, $extensionesBloqueadas, true) || preg_match('/\.(php|phtml|phar)\./i', $nombreOriginal) === 1) {
            $errorMsg = "Por seguridad no se permiten archivos ejecutables o scripts (.{$ext}).";
            error_log("Archivo adjunto rechazado: extensión bloqueada '{$ext}' en '{$nombreOriginal}'");
            return null;
        }

        $tmpName = (string)($file['tmp_name'] ?? '');
        if ($tmpName === '' || !is_file($tmpName)) {
            $errorMsg = 'No se encontró el archivo temporal subido.';
            error_log('Archivo adjunto rechazado: archivo temporal inexistente.');
            return null;
        }

        // Inspeccionar MIME real para bloquear scripts/ejecutables disfrazados sin rechazar documentos legítimos
        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $mime = strtolower((string)@finfo_file($finfo, $tmpName));
                @finfo_close($finfo);
                $mimesBloqueados = [
                    'text/x-php',
                    'application/x-httpd-php',
                    'application/x-php',
                    'application/x-executable',
                    'application/x-dosexec',
                    'application/x-msdownload',
                    'application/x-sh',
                    'application/x-shellscript',
                    'text/html',
                    'application/xhtml+xml',
                    'image/svg+xml',
                    'text/javascript',
                    'application/javascript',
                ];
                if ($mime !== '' && in_array($mime, $mimesBloqueados, true)) {
                    $errorMsg = 'El contenido del archivo no está permitido por seguridad.';
                    error_log("Archivo adjunto rechazado: MIME bloqueado '{$mime}' para '{$nombreOriginal}'");
                    return null;
                }
            }
        }

        $directorio = dirname(__DIR__, 4) . '/publico/uploads/cotizaciones';
        if (!is_dir($directorio)) {
            @mkdir($directorio, 0755, true);
        }

        $nombreArchivo = 'anexo_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $rutaDestino = $directorio . '/' . $nombreArchivo;

        if (move_uploaded_file($tmpName, $rutaDestino) || (defined('PHPUNIT_RUNNING') && @copy($tmpName, $rutaDestino))) {
            return 'uploads/cotizaciones/' . $nombreArchivo;
        }

        $errorMsg = 'No se pudo guardar el archivo adjunto en el servidor.';
        error_log("Archivo adjunto rechazado: falló move_uploaded_file hacia '{$rutaDestino}'");
        return null;
    }
}
