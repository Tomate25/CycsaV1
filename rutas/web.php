<?php

use Cycsa\Nucleo\Aplicacion;
use Cycsa\Modulos\Autenticacion\Controladores\AutenticacionControlador;
use Cycsa\Modulos\Usuarios\Controladores\PanelControlador;
use Cycsa\Modulos\Usuarios\Controladores\UsuariosControlador;
use Cycsa\Modulos\Usuarios\Controladores\RolesControlador;
use Cycsa\Modulos\Cotizaciones\Controladores\CotizacionesControlador;
use Cycsa\Modulos\Clientes\Controladores\ClientesControlador;
use Cycsa\Modulos\Productos\Controladores\ProductosControlador;
use Cycsa\Modulos\Contabilidad\Controladores\ContabilidadControlador;
use Cycsa\Modulos\Operaciones\Controladores\OperacionesControlador;
use Cycsa\Modulos\Operaciones\Controladores\CapturaTecnicaControlador;
use Cycsa\Modulos\Operaciones\Controladores\LaboratorioControlador;
use Cycsa\Modulos\HojasServicio\Controladores\HojasServicioControlador;
use Cycsa\Modulos\HojasCampo\Controladores\HojasCampoControlador;
use Cycsa\Modulos\OrdenesServicio\Controladores\OrdenesServicioControlador;
use Cycsa\Modulos\Ventas\Controladores\VentasControlador;
use Cycsa\Modulos\Ventas\Controladores\NotasCobroControlador;
use Cycsa\Modulos\Inventario\Controladores\InventarioControlador;
use Cycsa\Modulos\Compras\Controladores\ComprasControlador;
use Cycsa\Modulos\Nomina\Controladores\NominaControlador;
use Cycsa\Modulos\Prestamos\Controladores\PrestamosControlador;
use Cycsa\Modulos\Proyectos\Controladores\ProyectosControlador;
use Cycsa\Modulos\ActivosFijos\Controladores\ActivosFijosControlador;
use Cycsa\Modulos\EquiposBodegas\Controladores\EquiposBodegasControlador;
use Cycsa\Modulos\Reportes\Controladores\ReportesControlador;
use Cycsa\Modulos\Remisiones\Controladores\RemisionesControlador;

// Importar Middlewares
use Cycsa\App\Middleware\AuthMiddleware;
use Cycsa\App\Middleware\AdminMiddleware;
use Cycsa\App\Middleware\ContabilidadMiddleware;
use Cycsa\App\Middleware\CsrfMiddleware;
use Cycsa\App\Middleware\RateLimitMiddleware;

$app = Aplicacion::$app;

// 🌐 RUTAS PÚBLICAS DE AUTENTICACIÓN
$app->enrutador->get('/', [AutenticacionControlador::class, 'mostrarLogin']);
$app->enrutador->post('/', [AutenticacionControlador::class, 'procesarLogin'], [CsrfMiddleware::class]);
$app->enrutador->get('/login', [AutenticacionControlador::class, 'mostrarLogin']);
$app->enrutador->post('/login', [AutenticacionControlador::class, 'procesarLogin'], [CsrfMiddleware::class]);
$app->enrutador->get('/index.php', [AutenticacionControlador::class, 'mostrarLogin']);
$app->enrutador->post('/index.php', [AutenticacionControlador::class, 'procesarLogin'], [CsrfMiddleware::class]);
$app->enrutador->get('/logout', [AutenticacionControlador::class, 'cerrarSesion']);
$app->enrutador->get('/verificar-sesion-activa', [AutenticacionControlador::class, 'verificarSesionActiva']);
$app->enrutador->get('/cambiar-password-obligatorio', [AutenticacionControlador::class, 'mostrarCambiarPasswordObligatorio']);
$app->enrutador->post('/cambiar-password-obligatorio', [AutenticacionControlador::class, 'procesarCambiarPasswordObligatorio'], [CsrfMiddleware::class]);
$app->enrutador->get('/recuperar-password', [AutenticacionControlador::class, 'mostrarRecuperarPassword']);
$app->enrutador->post('/recuperar-password', [AutenticacionControlador::class, 'procesarRecuperarPassword'], [CsrfMiddleware::class]);
$app->enrutador->get('/restablecer-password', [AutenticacionControlador::class, 'mostrarRestablecerPassword']);
$app->enrutador->post('/restablecer-password', [AutenticacionControlador::class, 'procesarRestablecerPassword'], [CsrfMiddleware::class]);

// 🌐 RUTAS PÚBLICAS DE CLIENTES (SIN LOGIN)
$app->enrutador->get('/solicitar-cotizacion', [CotizacionesControlador::class, 'mostrarSolicitudPublica']);
$app->enrutador->post('/solicitar-cotizacion', [CotizacionesControlador::class, 'procesarSolicitudPublica'], [CsrfMiddleware::class]);
$app->enrutador->get('/api/clientes/buscar-por-identificacion', [ClientesControlador::class, 'buscarPorIdentificacionPublico'], [RateLimitMiddleware::class]);
$app->enrutador->get('/cotizaciones/decision-cliente', [CotizacionesControlador::class, 'decisionCliente']);
$app->enrutador->post('/cotizaciones/decision-cliente', [CotizacionesControlador::class, 'procesarDecisionCliente'], [CsrfMiddleware::class]);

// 🔒 RUTA SEGURA DEL PANEL DE CONTROL
$app->enrutador->get('/panel', [PanelControlador::class, 'index'], [AuthMiddleware::class]);
$app->enrutador->post('/panel/guardar-orden-cajon', [PanelControlador::class, 'guardarOrdenCajon'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/panel/bitacora', [PanelControlador::class, 'bitacora'], [AuthMiddleware::class]);

// 🔒 RUTAS DE USUARIOS (REQUERIDO: SESIÓN Y ROL ADMINISTRADOR)
$app->enrutador->get('/usuarios', [UsuariosControlador::class, 'index'], [AuthMiddleware::class, AdminMiddleware::class]);
$app->enrutador->get('/usuarios/crear', [UsuariosControlador::class, 'crear'], [AuthMiddleware::class, AdminMiddleware::class]);
$app->enrutador->post('/usuarios/crear', [UsuariosControlador::class, 'guardar'], [AuthMiddleware::class, AdminMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/usuarios/editar', [UsuariosControlador::class, 'editar'], [AuthMiddleware::class, AdminMiddleware::class]);
$app->enrutador->post('/usuarios/editar', [UsuariosControlador::class, 'actualizar'], [AuthMiddleware::class, AdminMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/usuarios/eliminar', [UsuariosControlador::class, 'eliminar'], [AuthMiddleware::class, AdminMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/usuarios/desbloquear', [UsuariosControlador::class, 'desbloquear'], [AuthMiddleware::class, AdminMiddleware::class, CsrfMiddleware::class]);

// 🔒 RUTAS DE ROLES Y PERMISOS (REQUERIDO: SESIÓN Y ROL ADMINISTRADOR)
$app->enrutador->get('/roles', [RolesControlador::class, 'index'], [AuthMiddleware::class, AdminMiddleware::class]);
$app->enrutador->get('/roles/crear', [RolesControlador::class, 'crear'], [AuthMiddleware::class, AdminMiddleware::class]);
$app->enrutador->post('/roles/crear', [RolesControlador::class, 'guardar'], [AuthMiddleware::class, AdminMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/roles/editar', [RolesControlador::class, 'editar'], [AuthMiddleware::class, AdminMiddleware::class]);
$app->enrutador->post('/roles/editar', [RolesControlador::class, 'actualizar'], [AuthMiddleware::class, AdminMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/roles/eliminar', [RolesControlador::class, 'eliminar'], [AuthMiddleware::class, AdminMiddleware::class, CsrfMiddleware::class]);

// 🔒 RUTAS DE CONFIGURACIÓN COMERCIAL (REQUERIDO: SESIÓN Y ROL ADMINISTRADOR)
$app->enrutador->get('/configuracion', [\Cycsa\Modulos\Configuracion\Controladores\ConfiguracionControlador::class, 'index'], [AuthMiddleware::class, AdminMiddleware::class]);
$app->enrutador->post('/configuracion/agregar-ajax', [\Cycsa\Modulos\Configuracion\Controladores\ConfiguracionControlador::class, 'agregarAjax'], [AuthMiddleware::class, AdminMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/configuracion/actualizar-ajax', [\Cycsa\Modulos\Configuracion\Controladores\ConfiguracionControlador::class, 'actualizarAjax'], [AuthMiddleware::class, AdminMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/configuracion/eliminar-ajax', [\Cycsa\Modulos\Configuracion\Controladores\ConfiguracionControlador::class, 'eliminarAjax'], [AuthMiddleware::class, AdminMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/configuracion/agregar-tecnico-ajax', [\Cycsa\Modulos\Configuracion\Controladores\ConfiguracionControlador::class, 'agregarTecnicoAjax'], [AuthMiddleware::class, AdminMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/configuracion/actualizar-tecnico-ajax', [\Cycsa\Modulos\Configuracion\Controladores\ConfiguracionControlador::class, 'actualizarTecnicoAjax'], [AuthMiddleware::class, AdminMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/configuracion/eliminar-tecnico-ajax', [\Cycsa\Modulos\Configuracion\Controladores\ConfiguracionControlador::class, 'eliminarTecnicoAjax'], [AuthMiddleware::class, AdminMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/configuracion/agregar-vehiculo-ajax', [\Cycsa\Modulos\Configuracion\Controladores\ConfiguracionControlador::class, 'agregarVehiculoAjax'], [AuthMiddleware::class, AdminMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/configuracion/actualizar-vehiculo-ajax', [\Cycsa\Modulos\Configuracion\Controladores\ConfiguracionControlador::class, 'actualizarVehiculoAjax'], [AuthMiddleware::class, AdminMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/configuracion/eliminar-vehiculo-ajax', [\Cycsa\Modulos\Configuracion\Controladores\ConfiguracionControlador::class, 'eliminarVehiculoAjax'], [AuthMiddleware::class, AdminMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/configuracion/plantillas-ensayos', [\Cycsa\Modulos\Configuracion\Controladores\ConfiguracionControlador::class, 'plantillasEnsayos'], [AuthMiddleware::class, AdminMiddleware::class]);
$app->enrutador->get('/configuracion/plantillas-ensayos/obtener-ajax', [\Cycsa\Modulos\Configuracion\Controladores\ConfiguracionControlador::class, 'obtenerPlantillaAjax'], [AuthMiddleware::class, AdminMiddleware::class]);
$app->enrutador->post('/configuracion/plantillas-ensayos/guardar', [\Cycsa\Modulos\Configuracion\Controladores\ConfiguracionControlador::class, 'guardarPlantillaEnsayo'], [AuthMiddleware::class, AdminMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/configuracion/plantillas-ensayos/crear', [\Cycsa\Modulos\Configuracion\Controladores\ConfiguracionControlador::class, 'crearPlantillaEnsayo'], [AuthMiddleware::class, AdminMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/configuracion/plantillas-ensayos/duplicar', [\Cycsa\Modulos\Configuracion\Controladores\ConfiguracionControlador::class, 'duplicarPlantillaEnsayo'], [AuthMiddleware::class, AdminMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/configuracion/plantillas-ensayos/preview-pdf', [\Cycsa\Modulos\Configuracion\Controladores\ConfiguracionControlador::class, 'previewPdfPlantillaEnsayo'], [AuthMiddleware::class, AdminMiddleware::class]);
$app->enrutador->post('/configuracion/plantillas-ensayos/restablecer', [\Cycsa\Modulos\Configuracion\Controladores\ConfiguracionControlador::class, 'restablecerPlantillaEnsayo'], [AuthMiddleware::class, AdminMiddleware::class, CsrfMiddleware::class]);

// ⚙️ RUTA DE MIGRACIÓN Y MANTENIMIENTO DE BASE DE DATOS
$app->enrutador->get('/migraciones', [\Cycsa\Modulos\Configuracion\Controladores\MigracionesControlador::class, 'ejecutar'], [AuthMiddleware::class, AdminMiddleware::class]);

// 🔬 RUTAS DE PLANTILLAS DINÁMICAS (ISO/IEC 17025)
$app->enrutador->get('/plantillas', [\Cycsa\Modulos\Configuracion\Controladores\PlantillasControlador::class, 'index'], [AuthMiddleware::class]);
$app->enrutador->get('/plantillas/estudio', [\Cycsa\Modulos\Configuracion\Controladores\PlantillasControlador::class, 'estudio'], [AuthMiddleware::class]);
$app->enrutador->post('/plantillas/guardar', [\Cycsa\Modulos\Configuracion\Controladores\PlantillasControlador::class, 'guardar'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/plantillas/duplicar-variante', [\Cycsa\Modulos\Configuracion\Controladores\PlantillasControlador::class, 'duplicarVariante'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/plantillas/cambiar-estado', [\Cycsa\Modulos\Configuracion\Controladores\PlantillasControlador::class, 'cambiarEstado'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/plantillas/validar-formula', [\Cycsa\Modulos\Configuracion\Controladores\PlantillasControlador::class, 'validarFormula'], [AuthMiddleware::class]);
$app->enrutador->post('/plantillas/subir-sello-acreditacion', [\Cycsa\Modulos\Configuracion\Controladores\PlantillasControlador::class, 'subirSelloAcreditacion'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/plantillas/disponibles', [\Cycsa\Modulos\Configuracion\Controladores\PlantillasControlador::class, 'disponibles'], [AuthMiddleware::class]);
$app->enrutador->get('/plantillas/preview-modal', [\Cycsa\Modulos\Configuracion\Controladores\PlantillasControlador::class, 'previewModal'], [AuthMiddleware::class]);
$app->enrutador->post('/plantillas/crear-variable-ajax', [\Cycsa\Modulos\Configuracion\Controladores\PlantillasControlador::class, 'crearVariableAjax'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/plantillas/crear-unidad-ajax', [\Cycsa\Modulos\Configuracion\Controladores\PlantillasControlador::class, 'crearUnidadAjax'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/plantillas/cambiar-plantilla-muestra', [\Cycsa\Modulos\Configuracion\Controladores\PlantillasControlador::class, 'cambiarPlantillaMuestra'], [AuthMiddleware::class, CsrfMiddleware::class]);

// 🔒 RUTAS DE CLIENTES (REQUERIDO: SESIÓN ACTIVA)
$app->enrutador->get('/clientes', [ClientesControlador::class, 'index'], [AuthMiddleware::class]);
$app->enrutador->get('/clientes/crear', [ClientesControlador::class, 'crear'], [AuthMiddleware::class]);
$app->enrutador->post('/clientes/crear', [ClientesControlador::class, 'guardar'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/clientes/editar', [ClientesControlador::class, 'editar'], [AuthMiddleware::class]);
$app->enrutador->post('/clientes/editar', [ClientesControlador::class, 'actualizar'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/clientes/buscar-ajax', [ClientesControlador::class, 'buscarAjax'], [AuthMiddleware::class]);

// 🔒 RUTAS DE PRODUCTOS / ENSAYOS (REQUERIDO: SESIÓN ACTIVA)
$app->enrutador->get('/productos', [ProductosControlador::class, 'index'], [AuthMiddleware::class]);
$app->enrutador->get('/productos/crear', [ProductosControlador::class, 'crear'], [AuthMiddleware::class]);
$app->enrutador->post('/productos/crear', [ProductosControlador::class, 'guardar'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/productos/editar', [ProductosControlador::class, 'editar'], [AuthMiddleware::class]);
$app->enrutador->post('/productos/editar', [ProductosControlador::class, 'actualizar'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/productos/eliminar', [ProductosControlador::class, 'eliminar'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/productos/descargar-plantilla', [ProductosControlador::class, 'descargarPlantilla'], [AuthMiddleware::class]);
$app->enrutador->get('/productos/exportar-catalogo-csv', [ProductosControlador::class, 'exportarCatalogoCsv'], [AuthMiddleware::class]);
$app->enrutador->post('/productos/previsualizar-carga', [ProductosControlador::class, 'previsualizarCarga'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/productos/confirmar-carga', [ProductosControlador::class, 'confirmarCarga'], [AuthMiddleware::class, CsrfMiddleware::class]);

// 🔒 RUTAS DE COTIZACIONES (REQUERIDO: SESIÓN ACTIVA)
$app->enrutador->get('/cotizaciones', [CotizacionesControlador::class, 'index'], [AuthMiddleware::class]);
$app->enrutador->get('/cotizaciones/crear', [CotizacionesControlador::class, 'crear'], [AuthMiddleware::class]);
$app->enrutador->post('/cotizaciones/crear', [CotizacionesControlador::class, 'guardar'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/cotizaciones/detalle', [CotizacionesControlador::class, 'detalle'], [AuthMiddleware::class]);
$app->enrutador->get('/cotizaciones/duplicar', [CotizacionesControlador::class, 'duplicar'], [AuthMiddleware::class]);
$app->enrutador->post('/cotizaciones/duplicar', [CotizacionesControlador::class, 'duplicar'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/cotizaciones/bitacora-ajax', [CotizacionesControlador::class, 'obtenerBitacoraAjax'], [AuthMiddleware::class]);
$app->enrutador->post('/cotizaciones/revision', [CotizacionesControlador::class, 'procesarRevision'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/cotizaciones/editar', [CotizacionesControlador::class, 'editar'], [AuthMiddleware::class]);
$app->enrutador->post('/cotizaciones/editar', [CotizacionesControlador::class, 'actualizar'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/cotizaciones/enviar', [CotizacionesControlador::class, 'enviarCliente'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/cotizaciones/enviar-revision', [CotizacionesControlador::class, 'enviarRevision'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/cotizaciones/decision-administrativa', [CotizacionesControlador::class, 'procesarDecisionAdministrativa'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/cotizaciones/imprimir', [CotizacionesControlador::class, 'imprimir'], [AuthMiddleware::class]);
$app->enrutador->post('/cotizaciones/guardar-resultados-item', [CotizacionesControlador::class, 'guardarResultadosItem'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/cotizaciones/imprimir-reporte-item', [CotizacionesControlador::class, 'imprimirReporteItem'], [AuthMiddleware::class]);

// 🔒 RUTAS DEL MÓDULO DE ÓRDENES DE SERVICIO (CYCSA-RG-FM-39 V1)
$app->enrutador->get('/ordenes-servicio', [OrdenesServicioControlador::class, 'index'], [AuthMiddleware::class]);
$app->enrutador->get('/ordenes-servicio/ver', [OrdenesServicioControlador::class, 'ver'], [AuthMiddleware::class]);
$app->enrutador->get('/ordenes-servicio/crear', [OrdenesServicioControlador::class, 'crear'], [AuthMiddleware::class]);
$app->enrutador->post('/ordenes-servicio/guardar', [OrdenesServicioControlador::class, 'guardar'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/ordenes-servicio/editar', [OrdenesServicioControlador::class, 'editar'], [AuthMiddleware::class]);
$app->enrutador->post('/ordenes-servicio/actualizar', [OrdenesServicioControlador::class, 'actualizar'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/ordenes-servicio/detalle', [OrdenesServicioControlador::class, 'detalle'], [AuthMiddleware::class]);
$app->enrutador->get('/ordenes-servicio/bitacora', [OrdenesServicioControlador::class, 'bitacora'], [AuthMiddleware::class]);
$app->enrutador->get('/ordenes-servicio/descargar-pdf', [OrdenesServicioControlador::class, 'descargarPdf'], [AuthMiddleware::class]);
$app->enrutador->get('/ordenes-servicio/programar-muestreo', [OrdenesServicioControlador::class, 'programarMuestreo'], [AuthMiddleware::class]);
$app->enrutador->post('/ordenes-servicio/guardar-muestreo', [OrdenesServicioControlador::class, 'guardarProgramacionMuestreo'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/ordenes-servicio/imprimir-checklist', [OrdenesServicioControlador::class, 'imprimirListaChequeo'], [AuthMiddleware::class]);
$app->enrutador->get('/ordenes-servicio/fm40b-datos', [OrdenesServicioControlador::class, 'fm40bDatosAjax'], [AuthMiddleware::class]);
$app->enrutador->post('/ordenes-servicio/guardar-fm40b', [OrdenesServicioControlador::class, 'guardarFm40bAjax'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/ordenes-servicio/finalizar-muestreo', [OrdenesServicioControlador::class, 'finalizarMuestreo'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/ordenes-servicio/marcar-ingreso-directo', [OrdenesServicioControlador::class, 'marcarIngresoDirectoAjax'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/ordenes-servicio/marcar-requiere-muestreo', [OrdenesServicioControlador::class, 'marcarRequiereMuestreoAjax'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/ordenes-servicio/aprobar', [OrdenesServicioControlador::class, 'aprobarOS'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/ordenes-servicio/periodo-contrato-datos', [OrdenesServicioControlador::class, 'periodoContratoDatosAjax'], [AuthMiddleware::class]);
$app->enrutador->post('/ordenes-servicio/guardar-periodo-contrato', [OrdenesServicioControlador::class, 'guardarPeriodoContratoAjax'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/ordenes-servicio/autorizar-admin', [OrdenesServicioControlador::class, 'autorizarAdmin'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/ordenes-servicio/recibir-laboratorio', [OrdenesServicioControlador::class, 'recibirLaboratorio'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/ordenes-servicio/recibir-admin-final', [OrdenesServicioControlador::class, 'recibirAdminFinal'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/ordenes-servicio/corregir-validacion', [OrdenesServicioControlador::class, 'corregirValidacionAutorizada'], [AuthMiddleware::class, CsrfMiddleware::class]);

// 🔒 RUTAS DEL MÓDULO CONTABLE (REQUERIDO: SESIÓN Y PERMISO DE CONTABILIDAD)
$app->enrutador->get('/contabilidad', function($peticion, $respuesta) {
    $respuesta->redirigir('/Cycsa/publico/contabilidad/cuentas');
}, [AuthMiddleware::class, ContabilidadMiddleware::class]);
$app->enrutador->get('/contabilidad/cuentas', [ContabilidadControlador::class, 'cuentas'], [AuthMiddleware::class, ContabilidadMiddleware::class]);
$app->enrutador->post('/contabilidad/guardar-cuenta', [ContabilidadControlador::class, 'guardarCuenta'], [AuthMiddleware::class, ContabilidadMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/contabilidad/cxc', [ContabilidadControlador::class, 'cxc'], [AuthMiddleware::class, ContabilidadMiddleware::class]);
$app->enrutador->get('/contabilidad/cartera', [ContabilidadControlador::class, 'cartera'], [AuthMiddleware::class, ContabilidadMiddleware::class]);
$app->enrutador->get('/contabilidad/cartera/exportar-xlsx', [ContabilidadControlador::class, 'exportarCarteraXlsx'], [AuthMiddleware::class, ContabilidadMiddleware::class]);
$app->enrutador->get('/contabilidad/cxc/exportar', [ContabilidadControlador::class, 'exportarCxcCsv'], [AuthMiddleware::class, ContabilidadMiddleware::class]);
$app->enrutador->post('/contabilidad/guardar-cxc', [ContabilidadControlador::class, 'guardarCxc'], [AuthMiddleware::class, ContabilidadMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/contabilidad/pagar-cxc', [ContabilidadControlador::class, 'pagarCxc'], [AuthMiddleware::class, ContabilidadMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/contabilidad/cxp', [ContabilidadControlador::class, 'cxp'], [AuthMiddleware::class, ContabilidadMiddleware::class]);
$app->enrutador->get('/contabilidad/cxp/exportar', [ContabilidadControlador::class, 'exportarCxpCsv'], [AuthMiddleware::class, ContabilidadMiddleware::class]);
$app->enrutador->get('/contabilidad/cxp/detalle', [ContabilidadControlador::class, 'detalleCxp'], [AuthMiddleware::class, ContabilidadMiddleware::class]);
$app->enrutador->post('/contabilidad/guardar-cxp', [ContabilidadControlador::class, 'guardarCxp'], [AuthMiddleware::class, ContabilidadMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/contabilidad/pagar-cxp', [ContabilidadControlador::class, 'pagarCxp'], [AuthMiddleware::class, ContabilidadMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/contabilidad/anticipo-proveedor', [ContabilidadControlador::class, 'anticipoProveedor'], [AuthMiddleware::class, ContabilidadMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/contabilidad/bancos', [ContabilidadControlador::class, 'bancos'], [AuthMiddleware::class, ContabilidadMiddleware::class]);
$app->enrutador->post('/contabilidad/guardar-banco', [ContabilidadControlador::class, 'guardarBanco'], [AuthMiddleware::class, ContabilidadMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/contabilidad/guardar-transaccion', [ContabilidadControlador::class, 'guardarTransaccion'], [AuthMiddleware::class, ContabilidadMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/contabilidad/diario', [ContabilidadControlador::class, 'diario'], [AuthMiddleware::class, ContabilidadMiddleware::class]);
$app->enrutador->get('/contabilidad/diario/exportar', [ContabilidadControlador::class, 'exportarDiarioCsv'], [AuthMiddleware::class, ContabilidadMiddleware::class]);
$app->enrutador->post('/contabilidad/guardar-partida', [ContabilidadControlador::class, 'guardarPartida'], [AuthMiddleware::class, ContabilidadMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/contabilidad/sincronizar-diario', [ContabilidadControlador::class, 'sincronizarDiario'], [AuthMiddleware::class, ContabilidadMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/contabilidad/balance', [ContabilidadControlador::class, 'balance'], [AuthMiddleware::class, ContabilidadMiddleware::class]);
$app->enrutador->get('/contabilidad/resultados', [ContabilidadControlador::class, 'resultados'], [AuthMiddleware::class, ContabilidadMiddleware::class]);

// 🔒 RUTAS DEL MÓDULO DE CAPTURA TÉCNICA (SOLO LLENADO TÉCNICO — 100% CIEGO ISO/IEC 17025)
$app->enrutador->get('/captura-tecnica', [CapturaTecnicaControlador::class, 'index'], [AuthMiddleware::class]);
$app->enrutador->get('/captura-tecnica/llenar', [CapturaTecnicaControlador::class, 'llenar'], [AuthMiddleware::class]);

// 🔒 RUTAS DEL MÓDULO DE OPERACIONES (VISUALIZACIÓN DE DOCUMENTO TERMINADO Y REVISIÓN)
$app->enrutador->get('/operaciones', [OperacionesControlador::class, 'index'], [AuthMiddleware::class]);
$app->enrutador->get('/operaciones/ver', [OperacionesControlador::class, 'ver'], [AuthMiddleware::class]);
$app->enrutador->get('/operaciones/documento', [OperacionesControlador::class, 'verDocumentoTerminado'], [AuthMiddleware::class]);
$app->enrutador->post('/operaciones/guardar-notas-documento', [OperacionesControlador::class, 'guardarNotasDocumentoPOST'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/operaciones/guardar-asteriscos-documento', [OperacionesControlador::class, 'guardarAsteriscosDocumentoPOST'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/operaciones/crear-os', [OperacionesControlador::class, 'crearOS'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/operaciones/recepcion', [OperacionesControlador::class, 'recepcionForm'], [AuthMiddleware::class]);
$app->enrutador->post('/operaciones/guardar-recepcion', [OperacionesControlador::class, 'guardarRecepcion'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/operaciones/detalle-lote', [OperacionesControlador::class, 'detalleLote'], [AuthMiddleware::class]);
$app->enrutador->post('/operaciones/guardar-ruptura', [OperacionesControlador::class, 'guardarRuptura'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/operaciones/detalle-ajax', [OperacionesControlador::class, 'detalleAjax'], [AuthMiddleware::class]);
$app->enrutador->get('/operaciones/calendario', [OperacionesControlador::class, 'calendario'], [AuthMiddleware::class]);
$app->enrutador->post('/operaciones/generar-informe', [OperacionesControlador::class, 'generarInforme'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/operaciones/cambiar-estado-informe', [OperacionesControlador::class, 'cambiarEstadoInforme'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/informes/descargar', [OperacionesControlador::class, 'descargarInforme'], [AuthMiddleware::class]);
$app->enrutador->post('/operaciones/actualizar-estado', [OperacionesControlador::class, 'actualizarEstado'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/operaciones/programar-muestreo', [OperacionesControlador::class, 'procesarProgramarMuestreo'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/operaciones/obtener-matriz-os', [OperacionesControlador::class, 'obtenerMatrizOSAjax'], [AuthMiddleware::class]);
$app->enrutador->get('/operaciones/captura-matriz', [OperacionesControlador::class, 'capturaMatrizProducto'], [AuthMiddleware::class]);
$app->enrutador->get('/control-calidad', [OperacionesControlador::class, 'controlCalidadReplicas'], [AuthMiddleware::class]);
$app->enrutador->get('/control-calidad/calibracion', [\Cycsa\Modulos\Configuracion\Controladores\EquiposCalibracionControlador::class, 'index'], [AuthMiddleware::class]);
$app->enrutador->post('/control-calidad/calibracion/guardar-constante', [\Cycsa\Modulos\Configuracion\Controladores\EquiposCalibracionControlador::class, 'guardarConstante'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/control-calidad/calibracion/guardar-picnometro', [\Cycsa\Modulos\Configuracion\Controladores\EquiposCalibracionControlador::class, 'guardarPicnometro'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/control-calidad/calibracion/actualizar-correccion', [\Cycsa\Modulos\Configuracion\Controladores\EquiposCalibracionControlador::class, 'actualizarCorreccion'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/control-calidad/ver', [OperacionesControlador::class, 'controlCalidadDetalle'], [AuthMiddleware::class]);
$app->enrutador->get('/control-calidad/detalle', [OperacionesControlador::class, 'controlCalidadDetalle'], [AuthMiddleware::class]);
$app->enrutador->post('/control-calidad/evaluar-replica', [OperacionesControlador::class, 'evaluarReplicaControlCalidad'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/operaciones/imprimir-matriz', [OperacionesControlador::class, 'imprimirMatrizProducto'], [AuthMiddleware::class]);
$app->enrutador->get('/operaciones/descargar-matriz-pdf', [OperacionesControlador::class, 'descargarMatrizPDF'], [AuthMiddleware::class]);
$app->enrutador->post('/operaciones/enviar-matriz-cliente', [OperacionesControlador::class, 'enviarMatrizCliente'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/operaciones/enviar-matriz-cliente', [OperacionesControlador::class, 'enviarMatrizCliente'], [AuthMiddleware::class]);
$app->enrutador->post('/operaciones/guardar-matriz-producto', [OperacionesControlador::class, 'guardarMatrizProductoPOST'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/operaciones/aprobar-matriz-producto', [OperacionesControlador::class, 'aprobarMatrizProducto'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/operaciones/devolver-matriz-producto', [OperacionesControlador::class, 'devolverMatrizProducto'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/operaciones/aprobar-informe-laboratorio', [OperacionesControlador::class, 'aprobarInformeLaboratorio'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/operaciones/devolver-informe-laboratorio', [OperacionesControlador::class, 'devolverInformeLaboratorio'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/operaciones/solicitar-correccion-admin', [OperacionesControlador::class, 'solicitarCorreccionAdminPOST'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/operaciones/guardar-hoja-campo', [OperacionesControlador::class, 'guardarHojaCampo'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/operaciones/subir-logo-acreditacion', [OperacionesControlador::class, 'subirLogoAcreditacionAjax'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/operaciones/eliminar-logo-acreditacion', [OperacionesControlador::class, 'eliminarLogoAcreditacionAjax'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/operaciones/omitir-espera', [OperacionesControlador::class, 'omitirEsperaMuestreo'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/operaciones/cerrar-operacion', [OperacionesControlador::class, 'cerrarOperacion'], [AuthMiddleware::class, CsrfMiddleware::class]);

// 🔒 RUTAS DEL MÓDULO DE VENTAS (FACTURACIÓN, NOTAS DE COBRO Y COBRO)
$app->enrutador->get('/ventas', [VentasControlador::class, 'index'], [AuthMiddleware::class]);
$app->enrutador->post('/ventas/procesar-facturacion', [VentasControlador::class, 'procesarFacturacion'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/ventas/anular-factura', [VentasControlador::class, 'anularFactura'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/ventas/imprimir-factura', [VentasControlador::class, 'imprimirFactura'], [AuthMiddleware::class]);
$app->enrutador->get('/ventas/notas-cobro', [NotasCobroControlador::class, 'index'], [AuthMiddleware::class]);
$app->enrutador->post('/ventas/notas-cobro/guardar', [NotasCobroControlador::class, 'guardar'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/ventas/notas-cobro/facturar', [NotasCobroControlador::class, 'facturar'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/ventas/notas-cobro/imprimir', [NotasCobroControlador::class, 'imprimir'], [AuthMiddleware::class]);
    // 🔒 RUTAS DEL MÓDULO NUEVO HOJAS DE SERVICIO (CYCSA-RT-FM-13)
    $app->enrutador->get('/hojas-servicio', [HojasServicioControlador::class, 'index'], [AuthMiddleware::class]);
    $app->enrutador->get('/hojas-servicio/formulario', [HojasServicioControlador::class, 'formulario'], [AuthMiddleware::class]);
    $app->enrutador->get('/hojas-servicio/datos', [HojasServicioControlador::class, 'hojaSolicitudDatosAjax'], [AuthMiddleware::class]);
    $app->enrutador->get('/hojas-servicio/datos-ajax', [HojasServicioControlador::class, 'hojaSolicitudDatosAjax'], [AuthMiddleware::class]);
    $app->enrutador->post('/hojas-servicio/guardar', [HojasServicioControlador::class, 'guardarHojaSolicitud'], [AuthMiddleware::class, CsrfMiddleware::class]);
    $app->enrutador->post('/hojas-servicio/ampliar-periodo-productos', [HojasServicioControlador::class, 'ampliarPeriodoYProductos'], [AuthMiddleware::class, CsrfMiddleware::class]);
    $app->enrutador->get('/hojas-servicio/datos-recepcion', [HojasServicioControlador::class, 'datosRecepcionAjax'], [AuthMiddleware::class]);
    $app->enrutador->post('/hojas-servicio/guardar-datos-recepcion', [HojasServicioControlador::class, 'guardarDatosRecepcion'], [AuthMiddleware::class, CsrfMiddleware::class]);
    $app->enrutador->post('/hojas-servicio/enviar-recepcion-revision', [HojasServicioControlador::class, 'enviarRecepcionARevision'], [AuthMiddleware::class, CsrfMiddleware::class]);
    $app->enrutador->post('/hojas-servicio/agregar-muestras-producto', [HojasServicioControlador::class, 'agregarMuestrasProducto'], [AuthMiddleware::class, CsrfMiddleware::class]);
    $app->enrutador->post('/hojas-servicio/marcar-recepcion-completa', [HojasServicioControlador::class, 'marcarRecepcionCompleta'], [AuthMiddleware::class, CsrfMiddleware::class]);
    $app->enrutador->post('/hojas-servicio/reabrir-recepcion', [HojasServicioControlador::class, 'reabrirRecepcion'], [AuthMiddleware::class, CsrfMiddleware::class]);
    $app->enrutador->post('/operaciones/enviar-matriz-revision', [OperacionesControlador::class, 'enviarMatrizARevision'], [AuthMiddleware::class, CsrfMiddleware::class]);
    $app->enrutador->post('/operaciones/aprobar-recepcion', [OperacionesControlador::class, 'aprobarRecepcionHoja'], [AuthMiddleware::class, CsrfMiddleware::class]);
    $app->enrutador->post('/operaciones/devolver-recepcion', [OperacionesControlador::class, 'devolverRecepcionHoja'], [AuthMiddleware::class, CsrfMiddleware::class]);
    $app->enrutador->get('/operaciones/detalle-recepcion-ajax', [OperacionesControlador::class, 'detalleRecepcionRevisionAjax'], [AuthMiddleware::class]);
    $app->enrutador->post('/hojas-servicio/enviar-revision', [HojasServicioControlador::class, 'enviarRevision'], [AuthMiddleware::class, CsrfMiddleware::class]);
    $app->enrutador->post('/hojas-servicio/procesar-revision', [HojasServicioControlador::class, 'procesarRevision'], [AuthMiddleware::class, CsrfMiddleware::class]);
    $app->enrutador->get('/hojas-servicio/descargar', [HojasServicioControlador::class, 'descargarSolicitudPDF'], [AuthMiddleware::class]);
    $app->enrutador->get('/hojas-servicio/ver-anexo-cotizacion', [HojasServicioControlador::class, 'verAnexoCotizacion'], [AuthMiddleware::class]);
    $app->enrutador->get('/hojas-servicio/ver-cotizacion-pdf', [HojasServicioControlador::class, 'verCotizacionPdf'], [AuthMiddleware::class]);
    $app->enrutador->get('/hojas-servicio/crear', [HojasServicioControlador::class, 'crearRedirect'], [AuthMiddleware::class]);
    $app->enrutador->get('/hojas-servicio/detalle', [HojasServicioControlador::class, 'detalleRedirect'], [AuthMiddleware::class]);
    $app->enrutador->post('/operaciones/guardar-matriz-resultados', [OperacionesControlador::class, 'guardarMatrizProductoPOST'], [AuthMiddleware::class, CsrfMiddleware::class]);

    $app->enrutador->post('/operaciones/emitir-solicitud', [OperacionesControlador::class, 'emitirSolicitud'], [AuthMiddleware::class, CsrfMiddleware::class]);
    $app->enrutador->post('/operaciones/enviar-revision-resultados', [OperacionesControlador::class, 'enviarRevisionResultados'], [AuthMiddleware::class, CsrfMiddleware::class]);
    $app->enrutador->post('/operaciones/procesar-revision-resultados', [OperacionesControlador::class, 'procesarRevisionResultados'], [AuthMiddleware::class, CsrfMiddleware::class]);

// 🔒 MÓDULO DE LABORATORIO AISLADO E IMPARCIAL (ISO 17025)
$app->enrutador->get('/laboratorio', [LaboratorioControlador::class, 'index'], [AuthMiddleware::class]);
$app->enrutador->get('/laboratorio/muestras-datos-ajax', [LaboratorioControlador::class, 'muestrasAjax'], [AuthMiddleware::class]);
$app->enrutador->get('/laboratorio/detalle-muestra', [LaboratorioControlador::class, 'detalleMuestra'], [AuthMiddleware::class]);
$app->enrutador->get('/laboratorio/detalle-lote', [LaboratorioControlador::class, 'detalleLote'], [AuthMiddleware::class]);
$app->enrutador->get('/laboratorio/ensayos-hoja', [LaboratorioControlador::class, 'detalleLote'], [AuthMiddleware::class]);
$app->enrutador->post('/laboratorio/reidentificar', [LaboratorioControlador::class, 'reidentificarMuestra'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/laboratorio/anular-muestra', [LaboratorioControlador::class, 'anularMuestra'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/operaciones/anular-muestra', [LaboratorioControlador::class, 'anularMuestra'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/laboratorio/etiqueta-probeta', [LaboratorioControlador::class, 'imprimirEtiqueta'], [AuthMiddleware::class]);

// Programa de Roturas Periódicas y Ejecución
$app->enrutador->post('/laboratorio/guardar-plan-rotura', [LaboratorioControlador::class, 'guardarPlanRotura'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/laboratorio/guardar-plan-rotura-lote', [LaboratorioControlador::class, 'guardarPlanRoturaLote'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/laboratorio/modificar-plan-rotura', [LaboratorioControlador::class, 'modificarPlanRotura'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/laboratorio/registrar-rotura', [LaboratorioControlador::class, 'registrarRotura'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/laboratorio/registrar-roturas-lote', [LaboratorioControlador::class, 'registrarRoturasLote'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/laboratorio/seleccionar-tecnico-hojas', [LaboratorioControlador::class, 'seleccionarTecnicoHojas'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/laboratorio/guardar-ruptura', [LaboratorioControlador::class, 'guardarRuptura'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/laboratorio/generar-informe-parcial', [LaboratorioControlador::class, 'generarInformeParcial'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/laboratorio/generar-informe-seleccion', [LaboratorioControlador::class, 'generarInformeSeleccion'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/laboratorio/procesar-revision-informe', [LaboratorioControlador::class, 'procesarRevisionInforme'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/laboratorio/generar-informe-consolidado', [LaboratorioControlador::class, 'generarInformeConsolidado'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/laboratorio/generar-informe-consolidado-lote', [LaboratorioControlador::class, 'generarInformeConsolidadoLote'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/laboratorio/reemitir-informe', [LaboratorioControlador::class, 'reemitirInforme'], [AuthMiddleware::class, CsrfMiddleware::class]);

// Operaciones de Recepción Técnica y Kanban
$app->enrutador->post('/laboratorio/aceptar-muestra', [LaboratorioControlador::class, 'aceptarMuestraRapida'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/laboratorio/cambiar-estado', [LaboratorioControlador::class, 'cambiarEstadoKanban'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/laboratorio/imprimir-solicitud', [LaboratorioControlador::class, 'imprimirHojaSolicitud'], [AuthMiddleware::class]);
$app->enrutador->post('/laboratorio/calcular-hc-ajax', [LaboratorioControlador::class, 'calcularHcAjax'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/laboratorio/registrar-hoja-campo-hc', [LaboratorioControlador::class, 'registrarHojaCampoHc'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/laboratorio/imprimir-reporte-hc', [LaboratorioControlador::class, 'imprimirReporteHcNuevo'], [AuthMiddleware::class]);
$app->enrutador->get('/laboratorio/ver-informe', [LaboratorioControlador::class, 'verInforme'], [AuthMiddleware::class]);
$app->enrutador->get('/laboratorio/imprimir-informe', [LaboratorioControlador::class, 'verInforme'], [AuthMiddleware::class]);

// ⚖️ MÓDULO DE EQUIPOS, CALIBRACIÓN Y PARÁMETROS NORMATIVOS (ISO/IEC 17025)
$app->enrutador->get('/equipos-calibracion', [\Cycsa\Modulos\Configuracion\Controladores\EquiposCalibracionControlador::class, 'index'], [AuthMiddleware::class]);
$app->enrutador->post('/equipos-calibracion/guardar-constante', [\Cycsa\Modulos\Configuracion\Controladores\EquiposCalibracionControlador::class, 'guardarConstante'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/equipos-calibracion/guardar-picnometro', [\Cycsa\Modulos\Configuracion\Controladores\EquiposCalibracionControlador::class, 'guardarPicnometro'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/equipos-calibracion/actualizar-correccion', [\Cycsa\Modulos\Configuracion\Controladores\EquiposCalibracionControlador::class, 'actualizarCorreccion'], [AuthMiddleware::class, CsrfMiddleware::class]);

// Bodegas y traslados de equipos de laboratorio (Sprint C.4)
$app->enrutador->get('/equipos-bodegas', [EquiposBodegasControlador::class, 'index'], [AuthMiddleware::class]);
$app->enrutador->get('/equipos-bodegas/bodega', [EquiposBodegasControlador::class, 'bodega'], [AuthMiddleware::class]);
$app->enrutador->get('/equipos-bodegas/equipo', [EquiposBodegasControlador::class, 'equipo'], [AuthMiddleware::class]);
$app->enrutador->post('/equipos-bodegas/guardar-bodega', [EquiposBodegasControlador::class, 'guardarBodega'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/equipos-bodegas/trasladar', [EquiposBodegasControlador::class, 'trasladar'], [AuthMiddleware::class, CsrfMiddleware::class]);

// 📦 MÓDULO DE INVENTARIO Y KARDEX (TAREA-048)
$app->enrutador->get('/inventario', [InventarioControlador::class, 'index'], [AuthMiddleware::class]);
$app->enrutador->get('/inventario/lotes', [InventarioControlador::class, 'lotes'], [AuthMiddleware::class]);
$app->enrutador->get('/inventario/kardex', [InventarioControlador::class, 'kardex'], [AuthMiddleware::class]);
$app->enrutador->post('/inventario/ajuste', [InventarioControlador::class, 'registrarAjuste'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/inventario/consumo-ensayo', [InventarioControlador::class, 'registrarConsumoEnsayo'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/inventario/alertas-ajax', [InventarioControlador::class, 'alertasJson'], [AuthMiddleware::class]);

// 🛒 MÓDULO DE COMPRAS, PROVEEDORES Y RECEPCIONES (TAREA-047)
$app->enrutador->get('/compras', function($peticion, $respuesta) {
    $respuesta->redirigir('/Cycsa/publico/compras/ordenes');
}, [AuthMiddleware::class]);

// Proveedores (ISO/IEC 17025 §6.6)
$app->enrutador->get('/compras/proveedores', [ComprasControlador::class, 'proveedoresIndex'], [AuthMiddleware::class]);
$app->enrutador->post('/compras/proveedores/guardar', [ComprasControlador::class, 'proveedoresGuardar'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/compras/proveedores/evaluar', [ComprasControlador::class, 'proveedoresEvaluar'], [AuthMiddleware::class, CsrfMiddleware::class]);

// Órdenes de Compra
$app->enrutador->get('/compras/ordenes', [ComprasControlador::class, 'ordenesIndex'], [AuthMiddleware::class]);
$app->enrutador->get('/compras/ordenes/crear', [ComprasControlador::class, 'ordenesCrear'], [AuthMiddleware::class]);
$app->enrutador->post('/compras/ordenes/guardar', [ComprasControlador::class, 'ordenesGuardar'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/compras/ordenes/detalle', [ComprasControlador::class, 'ordenesDetalle'], [AuthMiddleware::class]);
$app->enrutador->post('/compras/ordenes/aprobar', [ComprasControlador::class, 'ordenesAprobar'], [AuthMiddleware::class, CsrfMiddleware::class]);

// Recepciones de Compra
$app->enrutador->get('/compras/recepciones', [ComprasControlador::class, 'recepcionesIndex'], [AuthMiddleware::class]);
$app->enrutador->get('/compras/recepciones/crear', [ComprasControlador::class, 'recepcionesCrear'], [AuthMiddleware::class]);
$app->enrutador->post('/compras/recepciones/guardar', [ComprasControlador::class, 'recepcionesGuardar'], [AuthMiddleware::class, CsrfMiddleware::class]);

// 👥 MÓDULO DE NÓMINA, ANTICIPOS Y RRHH (TAREA-050)
$app->enrutador->get('/nomina', [NominaControlador::class, 'index'], [AuthMiddleware::class]);
$app->enrutador->get('/nomina/empleados', [NominaControlador::class, 'empleados'], [AuthMiddleware::class]);
$app->enrutador->post('/nomina/empleados/guardar', [NominaControlador::class, 'guardarEmpleado'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/nomina/empleados/cambiar-estado', [NominaControlador::class, 'cambiarEstadoEmpleado'], [AuthMiddleware::class, CsrfMiddleware::class]);

$app->enrutador->get('/nomina/anticipos', [NominaControlador::class, 'anticipos'], [AuthMiddleware::class]);
$app->enrutador->post('/nomina/anticipos/guardar', [NominaControlador::class, 'guardarAnticipo'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/nomina/anticipos/anular', [NominaControlador::class, 'anularAnticipo'], [AuthMiddleware::class, CsrfMiddleware::class]);

$app->enrutador->get('/nomina/crear', [NominaControlador::class, 'crear'], [AuthMiddleware::class]);
$app->enrutador->post('/nomina/simular-ajax', [NominaControlador::class, 'simularAjax'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/nomina/procesar', [NominaControlador::class, 'procesar'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/nomina/detalle', [NominaControlador::class, 'detalle'], [AuthMiddleware::class]);
$app->enrutador->post('/nomina/anular', [NominaControlador::class, 'anular'], [AuthMiddleware::class, CsrfMiddleware::class]);

// 🏦 MÓDULO DE PRÉSTAMOS BANCARIOS (TAREA-052)
$app->enrutador->get('/prestamos', [PrestamosControlador::class, 'index'], [AuthMiddleware::class]);
$app->enrutador->get('/prestamos/crear', [PrestamosControlador::class, 'crear'], [AuthMiddleware::class]);
$app->enrutador->post('/prestamos/simular-ajax', [PrestamosControlador::class, 'simularAjax'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/prestamos/guardar', [PrestamosControlador::class, 'guardar'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/prestamos/detalle', [PrestamosControlador::class, 'detalle'], [AuthMiddleware::class]);
$app->enrutador->post('/prestamos/pagar-cuota', [PrestamosControlador::class, 'pagarCuota'], [AuthMiddleware::class, CsrfMiddleware::class]);

// 🏗️ MÓDULO DE PROYECTOS Y ÓRDENES DE OBRA (TAREA-053)
$app->enrutador->get('/proyectos', [ProyectosControlador::class, 'index'], [AuthMiddleware::class]);
$app->enrutador->get('/proyectos/crear', [ProyectosControlador::class, 'crear'], [AuthMiddleware::class]);
$app->enrutador->post('/proyectos/guardar', [ProyectosControlador::class, 'guardar'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/proyectos/detalle', [ProyectosControlador::class, 'detalle'], [AuthMiddleware::class]);
$app->enrutador->get('/proyectos/editar', [ProyectosControlador::class, 'editar'], [AuthMiddleware::class]);
$app->enrutador->post('/proyectos/actualizar', [ProyectosControlador::class, 'actualizar'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/proyectos/cambiar-estado', [ProyectosControlador::class, 'cambiarEstado'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/api/proyectos/costos', [ProyectosControlador::class, 'apiCostos'], [AuthMiddleware::class]);

// 📦 MÓDULO DE ACTIVOS FIJOS Y DEPRECIACIÓN MENSUAL (TAREA-051)
$app->enrutador->get('/activos-fijos', [ActivosFijosControlador::class, 'index'], [AuthMiddleware::class]);
$app->enrutador->get('/activos-fijos/crear', [ActivosFijosControlador::class, 'crear'], [AuthMiddleware::class]);
$app->enrutador->post('/activos-fijos/guardar', [ActivosFijosControlador::class, 'guardar'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/activos-fijos/editar', [ActivosFijosControlador::class, 'editar'], [AuthMiddleware::class]);
$app->enrutador->post('/activos-fijos/actualizar', [ActivosFijosControlador::class, 'actualizar'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/activos-fijos/eliminar', [ActivosFijosControlador::class, 'eliminar'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/activos-fijos/detalle', [ActivosFijosControlador::class, 'detalle'], [AuthMiddleware::class]);
$app->enrutador->get('/activos-fijos/depreciacion', [ActivosFijosControlador::class, 'depreciacion'], [AuthMiddleware::class]);
$app->enrutador->post('/activos-fijos/depreciacion/simular-ajax', [ActivosFijosControlador::class, 'simularDepreciacionAjax'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/activos-fijos/depreciacion/ejecutar', [ActivosFijosControlador::class, 'ejecutarDepreciacion'], [AuthMiddleware::class, CsrfMiddleware::class]);

// 📋 MÓDULO DE CONTROL DE HOJAS DE CAMPO (F5: HDC-01 a HDC-04)
$app->enrutador->get('/hojas-campo', [HojasCampoControlador::class, 'index'], [AuthMiddleware::class]);
$app->enrutador->post('/hojas-campo/ingresar-talonario', [HojasCampoControlador::class, 'ingresarTalonario'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/hojas-campo/asignar-rango', [HojasCampoControlador::class, 'asignarRango'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/hojas-campo/devolver', [HojasCampoControlador::class, 'devolverHoja'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/hojas-campo/anular', [HojasCampoControlador::class, 'anularHoja'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/hojas-campo/vincular-usuario', [HojasCampoControlador::class, 'vincularUsuario'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/hojas-campo/disponibles-ajax', [HojasCampoControlador::class, 'disponiblesAjax'], [AuthMiddleware::class]);
$app->enrutador->get('/hojas-campo/exportar-xlsx', [HojasCampoControlador::class, 'exportarXlsx'], [AuthMiddleware::class]);

// 📊 MÓDULO CENTRAL DE REPORTES Y EXPORTACIÓN EXCEL (TAREA-093)
$app->enrutador->get('/reportes', [ReportesControlador::class, 'index'], [AuthMiddleware::class]);
$app->enrutador->get('/reportes/ver', [ReportesControlador::class, 'ver'], [AuthMiddleware::class]);
$app->enrutador->get('/reportes/exportar-excel', [ReportesControlador::class, 'exportarExcel'], [AuthMiddleware::class]);

// 📋 MÓDULO DE REMISIONES DE ENTREGA DE INFORMES (CYCSA-RG-FM-41 / RLAB) Y CONTROL PT-13 Ver. 5 Rev. 2
$app->enrutador->get('/remisiones', [RemisionesControlador::class, 'index'], [AuthMiddleware::class]);
$app->enrutador->get('/remisiones/crear', [RemisionesControlador::class, 'crear'], [AuthMiddleware::class]);
$app->enrutador->post('/remisiones/guardar', [RemisionesControlador::class, 'guardar'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/remisiones/detalle', [RemisionesControlador::class, 'detalle'], [AuthMiddleware::class]);
$app->enrutador->get('/remisiones/pdf', [RemisionesControlador::class, 'descargarPdf'], [AuthMiddleware::class]);
$app->enrutador->post('/remisiones/marcar-entregada', [RemisionesControlador::class, 'marcarEntregada'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/remisiones/anular', [RemisionesControlador::class, 'anular'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->get('/remisiones/api-informes-os', [RemisionesControlador::class, 'apiInformesPorOs'], [AuthMiddleware::class]);
$app->enrutador->get('/remisiones/revision-pt13', [RemisionesControlador::class, 'revisionPt13'], [AuthMiddleware::class]);
$app->enrutador->post('/remisiones/revision-pt13/guardar', [RemisionesControlador::class, 'guardarRevisionPt13'], [AuthMiddleware::class, CsrfMiddleware::class]);
$app->enrutador->post('/remisiones/anular-informe', [RemisionesControlador::class, 'anularInforme'], [AuthMiddleware::class, CsrfMiddleware::class]);






