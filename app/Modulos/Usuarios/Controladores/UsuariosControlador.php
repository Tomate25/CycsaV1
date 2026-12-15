<?php

namespace Cycsa\Modulos\Usuarios\Controladores;

use Cycsa\Nucleo\ControladorBase;
use Cycsa\Nucleo\Peticion;
use Cycsa\Nucleo\Respuesta;
use Cycsa\Modulos\Usuarios\Modelos\UsuarioModelo;

class UsuariosControlador extends ControladorBase {
    
    // 🛡️ REGLA DE ORO: Verificamos sesión y que sea estrictamente Administrador (Rol 1)
    private function verificarSesionAdmin(Respuesta $respuesta): void {
        if (!isset($_SESSION['usuario_id'])) {
            $respuesta->redirigir('/Cycsa/publico/login');
            exit;
        }
        if ($_SESSION['usuario_rol'] != 1) {
            $respuesta->redirigir('/Cycsa/publico/panel');
            exit;
        }
    }

    // 🔍 INDEX CON BUSCADOR
    public function index(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesionAdmin($respuesta);
        
        $modelo = new UsuarioModelo();
        $busqueda = $_GET['q'] ?? ''; // Capturamos la búsqueda
        
        $bitacora_logs = obtenerBitacoraModulo('usuarios');

        $exito = $_SESSION['exito'] ?? null;
        $error = $_SESSION['error'] ?? null;
        unset($_SESSION['exito'], $_SESSION['error']);

        $this->renderizar('usuarios/vistas/index', [
            'titulo' => 'Gestión de Usuarios - Cycsa',
            'usuarios' => $modelo->obtenerTodos($busqueda),
            'busqueda' => $busqueda,
            'exito' => $exito,
            'error' => $error,
            'bitacora_logs' => $bitacora_logs
        ]);
    }

    // ➕ FORMULARIO CREAR
    public function crear(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesionAdmin($respuesta);
        
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        
        $modelo = new UsuarioModelo();
        $this->renderizar('usuarios/vistas/crear', [
            'titulo' => 'Nuevo Usuario - Cycsa',
            'roles' => $modelo->obtenerRoles()
        ]);
    }

    // 💾 PROCESAR CREACIÓN CON VALIDACIONES ESTRICTAS
    public function guardar(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesionAdmin($respuesta);
        
        if ($peticion->esPost()) {
            $datos = $peticion->obtenerDatos();
            $modelo = new UsuarioModelo();
            
            $email = isset($datos['email']) ? trim($datos['email']) : '';
            $nombre = isset($datos['nombre']) ? trim($datos['nombre']) : '';
            $password = isset($datos['password']) ? $datos['password'] : '';
            $id_rol = isset($datos['id_rol']) ? (int)$datos['id_rol'] : 0;
            
            // Validación CSRF
            if (!isset($datos['csrf_token']) || $datos['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
                $this->renderizar('usuarios/vistas/crear', ['titulo' => 'Nuevo Usuario', 'roles' => $modelo->obtenerRoles(), 'error' => 'Token de seguridad inválido. Intenta de nuevo.']); return;
            }
            
            // Validación formato de email
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->renderizar('usuarios/vistas/crear', ['titulo' => 'Nuevo Usuario', 'roles' => $modelo->obtenerRoles(), 'error' => 'El correo electrónico no es válido.']); return;
            }
            
            // Validación longitud de contraseña
            if (strlen(trim($password)) < 6) {
                $this->renderizar('usuarios/vistas/crear', ['titulo' => 'Nuevo Usuario', 'roles' => $modelo->obtenerRoles(), 'error' => 'La contraseña debe tener al menos 6 caracteres.']); return;
            }
            
            // Verificación duplicados
            if ($modelo->emailExiste($email)) {
                $this->renderizar('usuarios/vistas/crear', ['titulo' => 'Nuevo Usuario', 'roles' => $modelo->obtenerRoles(), 'error' => 'Este correo electrónico ya está registrado.']); return;
            }
            // Procesamiento de permisos dinámicos
            $permisosJson = null;
            if ($id_rol != 1) {
                if (isset($datos['personalizar_permisos']) && empty($datos['personalizar_permisos'])) {
                    $permisosJson = null;
                } else {
                    $permisosInput = $datos['permisos'] ?? [];
                    $permisos = $this->normalizarPermisos($permisosInput);
                    $permisosJson = !empty($permisos) ? json_encode($permisos, JSON_UNESCAPED_UNICODE) : null;
                }
            }
            
            if ($modelo->guardarUsuario($nombre, $email, $password, $id_rol, $permisosJson)) {
                $db = \Cycsa\Nucleo\Conexion::obtenerInstancia();
                $lastId = $db->lastInsertId();
                if (class_exists(\Cycsa\Modulos\HojasCampo\Modelos\HojasCampoModelo::class)) {
                    \Cycsa\Modulos\HojasCampo\Modelos\HojasCampoModelo::sincronizarTecnicosRealesDesdeUsuarios($db);
                }
                registrarBitacora('usuarios', 'crear', 'Creado usuario: ' . $nombre . ' (correo: ' . $email . ')', $lastId);
                $_SESSION['exito'] = "Usuario '$nombre' ($email) registrado exitosamente en el sistema.";
            } else {
                $_SESSION['error'] = "Error al registrar el usuario en la base de datos.";
            }
            $respuesta->redirigir('/Cycsa/publico/usuarios');
            return;
        }
    }

    // ✏️ MOSTRAR FORMULARIO DE EDICIÓN
    public function editar(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesionAdmin($respuesta);
        
        $id = $_GET['id'] ?? null;
        if (!$id) { $respuesta->redirigir('/Cycsa/publico/usuarios'); return; }

        $modelo = new UsuarioModelo();
        $usuario = $modelo->obtenerPorId((int)$id);

        if (!$usuario) { $respuesta->redirigir('/Cycsa/publico/usuarios'); return; }
        if (empty($_SESSION['csrf_token'])) { $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); }

        $this->renderizar('usuarios/vistas/editar', [
            'titulo' => 'Editar Usuario - Cycsa',
            'usuario' => $usuario,
            'roles' => $modelo->obtenerRoles()
        ]);
    }

    // ✏️ GUARDAR LOS CAMBIOS DE EDICIÓN
    public function actualizar(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesionAdmin($respuesta);
        
        $id = $_GET['id'] ?? null;
        if (!$id || !$peticion->esPost()) { $respuesta->redirigir('/Cycsa/publico/usuarios'); return; }

        $datos = $peticion->obtenerDatos();
        $modelo = new UsuarioModelo();

        $email = isset($datos['email']) ? trim($datos['email']) : '';
        $nombre = isset($datos['nombre']) ? trim($datos['nombre']) : '';
        $password = isset($datos['password']) ? $datos['password'] : '';
        $id_rol = isset($datos['id_rol']) ? (int)$datos['id_rol'] : 0;
        $activo = isset($datos['activo']) ? (int)$datos['activo'] : 1;

        // Validación CSRF
        if (!isset($datos['csrf_token']) || $datos['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
            $this->renderizar('usuarios/vistas/editar', ['titulo' => 'Editar Usuario', 'error' => 'Token CSRF inválido.', 'usuario' => $datos, 'roles' => $modelo->obtenerRoles()]); return;
        }

        // Validación formato de email
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->renderizar('usuarios/vistas/editar', ['titulo' => 'Editar Usuario', 'error' => 'El correo electrónico no es válido.', 'usuario' => $datos, 'roles' => $modelo->obtenerRoles()]); return;
        }

        // Si digitó una clave nueva, validamos la longitud
        if (!empty(trim($password)) && strlen(trim($password)) < 6) {
            $this->renderizar('usuarios/vistas/editar', ['titulo' => 'Editar Usuario', 'error' => 'La nueva contraseña debe tener al menos 6 caracteres.', 'usuario' => $datos, 'roles' => $modelo->obtenerRoles()]); return;
        }
        
        // Verificación duplicados (excluyendo el usuario actual)
        if ($modelo->emailExiste($email, (int)$id)) {
            $this->renderizar('usuarios/vistas/editar', ['titulo' => 'Editar Usuario', 'error' => 'El correo ya pertenece a otro usuario.', 'usuario' => $datos, 'roles' => $modelo->obtenerRoles()]); return;
        }
        // Procesamiento de permisos dinámicos
        $permisosJson = null;
        if ($id_rol != 1) {
            if (isset($datos['personalizar_permisos']) && empty($datos['personalizar_permisos'])) {
                $permisosJson = null;
            } else {
                $permisosInput = $datos['permisos'] ?? [];
                $permisos = $this->normalizarPermisos($permisosInput);
                $permisosJson = !empty($permisos) ? json_encode($permisos, JSON_UNESCAPED_UNICODE) : null;
            }
        }

        $datosActualizados = [
            'nombre' => $nombre,
            'email' => $email,
            'id_rol' => $id_rol,
            'activo' => $activo,
            'permisos' => $permisosJson
        ];
        if (!empty(trim($password))) {
            $datosActualizados['password'] = $password;
        }

        $modelo->actualizar((int)$id, $datosActualizados);
        if (class_exists(\Cycsa\Modulos\HojasCampo\Modelos\HojasCampoModelo::class)) {
            \Cycsa\Modulos\HojasCampo\Modelos\HojasCampoModelo::sincronizarTecnicosRealesDesdeUsuarios(\Cycsa\Nucleo\Conexion::obtenerInstancia());
        }
        registrarBitacora('usuarios', 'editar', 'Actualizado usuario: ' . $nombre . ' (correo: ' . $email . ')', (int)$id);
        $respuesta->redirigir('/Cycsa/publico/usuarios');
        return;
    }

    // 🗑️ DESACTIVAR USUARIO (ELIMINAR ACCESO)
    public function eliminar(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesionAdmin($respuesta);
        
        if (!$peticion->esPost()) {
            $respuesta->redirigir('/Cycsa/publico/usuarios');
            return;
        }

        $csrfToken = $_POST['csrf_token'] ?? '';
        if (empty($csrfToken) || !hash_equals($_SESSION['csrf_token'] ?? '', $csrfToken)) {
            $_SESSION['usuarios_error'] = 'Token CSRF inválido o faltante.';
            $respuesta->redirigir('/Cycsa/publico/usuarios');
            return;
        }

        $id = decodificarId($_POST['id'] ?? $_GET['id'] ?? '');
        if ($id) {
            $modelo = new UsuarioModelo();
            $usuario = $modelo->obtenerPorId((int)$id);
            $modelo->desactivar((int)$id);
            if ($usuario) {
                registrarBitacora('usuarios', 'desactivar', 'Desactivado/Eliminado usuario: ' . $usuario['nombre'] . ' (correo: ' . $usuario['email'] . ')', (int)$id);
            }
        }
        
        $respuesta->redirigir('/Cycsa/publico/usuarios');
        return;
    }

    // 🔓 DESBLOQUEAR USUARIO, GENERAR CLAVE TEMPORAL Y FORZAR CAMBIO
    public function desbloquear(Peticion $peticion, Respuesta $respuesta): void {
        $this->verificarSesionAdmin($respuesta);
        
        if (!$peticion->esPost()) {
            $respuesta->redirigir('/Cycsa/publico/usuarios');
            return;
        }

        $csrfToken = $_POST['csrf_token'] ?? '';
        if (empty($csrfToken) || !hash_equals($_SESSION['csrf_token'] ?? '', $csrfToken)) {
            $_SESSION['usuarios_error'] = 'Token CSRF inválido o faltante.';
            $respuesta->redirigir('/Cycsa/publico/usuarios');
            return;
        }

        $id = decodificarId($_POST['id'] ?? $_GET['id'] ?? '');
        if ($id) {
            $modelo = new UsuarioModelo();
            $usuario = $modelo->obtenerPorId((int)$id);
            if ($usuario) {
                // Generar contraseña temporal aleatoria segura (Ej: CYC-8F92A1)
                $tempPassword = 'CYC-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
                $hashedTemp = password_hash($tempPassword, PASSWORD_DEFAULT);

                // Guardar el hash en la BD y marcar debe_cambiar_password = 1
                $db = \Cycsa\Nucleo\Conexion::obtenerInstancia();
                $stmt = $db->prepare("UPDATE usuarios SET password = :password, debe_cambiar_password = 1, intentos_fallidos = 0, bloqueado = 0 WHERE id = :id");
                $stmt->execute([
                    'password' => $hashedTemp,
                    'id' => (int)$id
                ]);
                
                // Guardar mensaje flash para notificar al administrador la contraseña temporal generada
                $_SESSION['temp_password_info'] = [
                    'nombre' => $usuario['nombre'],
                    'email' => $usuario['email'],
                    'temp_pass' => $tempPassword
                ];

                registrarBitacora('usuarios', 'desbloquear', 'Desbloqueado usuario: ' . $usuario['nombre'] . ' (' . $usuario['email'] . ') y generada contraseña temporal.', (int)$id);
            }
        }
        
        $respuesta->redirigir('/Cycsa/publico/usuarios');
        return;
    }

    /**
     * Normaliza y valida de forma segura los permisos recibidos del formulario.
     */
    private function normalizarPermisos(array $permisosInput): array {
        $permisos = [];
        foreach ($permisosInput as $modulo => $acciones) {
            if (!is_array($acciones)) {
                continue;
            }
            $modSanitizado = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$modulo);
            if ($modSanitizado === '') {
                continue;
            }
            foreach ($acciones as $accion => $valor) {
                $accSanitizada = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$accion);
                if ($accSanitizada !== '' && !empty($valor)) {
                    $permisos[$modSanitizado][$accSanitizada] = 1;
                }
            }
        }
        return $permisos;
    }
}
