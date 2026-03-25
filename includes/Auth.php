<?php
/**
 * Clase Auth
 * Maneja autenticacion, sesiones y permisos
 */

require_once __DIR__ . '/Config.php';

class Auth {
    private static $instance = null;
    private $db;
    private $user = null;
    private $sessionTimeout = 3600; // 1 hora por defecto

    private function __construct() {
        $this->db = Database::getInstance();
        
        // Cargar timeout de configuracion
        $timeout = $this->db->fetchColumn("SELECT valor FROM configuracion WHERE clave = 'session_timeout'");
        if ($timeout) {
            $this->sessionTimeout = (int) $timeout;
        }
        
        // Iniciar sesion si no esta iniciada
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        
        // Cargar usuario si hay sesion activa
        $this->loadUserFromSession();
    }

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Cargar usuario desde la sesion
     */
    private function loadUserFromSession() {
        if (isset($_SESSION['user_id'])) {
            // Verificar timeout
            if (isset($_SESSION['last_activity'])) {
                if (time() - $_SESSION['last_activity'] > $this->sessionTimeout) {
                    $this->logout();
                    return;
                }
            }
            
            $_SESSION['last_activity'] = time();
            
            $this->user = $this->db->fetchOne(
                "SELECT u.*, r.nombre as rol_nombre, r.permisos as rol_permisos, h.nombre as hotel_nombre 
                 FROM usuarios u 
                 INNER JOIN roles r ON u.rol_id = r.id 
                 LEFT JOIN hoteles h ON u.hotel_id = h.id 
                 WHERE u.id = ? AND u.activo = 1",
                array($_SESSION['user_id'])
            );
            
            if (!$this->user) {
                $this->logout();
            }
        }
    }

    /**
     * Intentar login
     */
    public function login($username, $password) {
        $user = $this->db->fetchOne(
            "SELECT u.*, r.nombre as rol_nombre, r.permisos as rol_permisos 
             FROM usuarios u 
             INNER JOIN roles r ON u.rol_id = r.id 
             WHERE u.username = ? AND u.activo = 1",
            array($username)
        );
        
        if (!$user) {
            $this->logAction('login_fallido', 'auth', "Intento de login fallido: usuario no encontrado ({$username})");
            return array('success' => false, 'error' => 'Usuario o contraseña incorrectos');
        }
        
        if (!password_verify($password, $user['password_hash'])) {
            $this->logAction('login_fallido', 'auth', "Intento de login fallido: contraseña incorrecta ({$username})");
            return array('success' => false, 'error' => 'Usuario o contraseña incorrectos');
        }
        
        // Login exitoso
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['last_activity'] = time();
        
        // Actualizar ultimo acceso
        $this->db->update('usuarios', array('ultimo_acceso' => date('Y-m-d H:i:s')), 'id = ?', array($user['id']));
        
        // Registrar sesion
        $this->registerSession($user['id']);
        
        $this->user = $user;
        $this->logAction('login', 'auth', "Login exitoso: {$username}");
        
        return array('success' => true, 'user' => $this->getUserPublicData());
    }

    /**
     * Cerrar sesion
     */
    public function logout() {
        if ($this->user) {
            $this->logAction('logout', 'auth', "Logout: {$this->user['username']}");
            
            // Eliminar sesion de la DB
            if (session_id()) {
                $this->db->delete('sesiones', 'id = ?', array(session_id()));
            }
        }
        
        $this->user = null;
        session_destroy();
        
        return array('success' => true);
    }

    /**
     * Verificar si hay usuario autenticado
     */
    public function isAuthenticated() {
        return $this->user !== null;
    }

    /**
     * Obtener usuario actual
     */
    public function getUser() {
        return $this->user;
    }

    /**
     * Obtener datos publicos del usuario
     */
    public function getUserPublicData() {
        if (!$this->user) return null;
        
        return array(
            'id' => $this->user['id'],
            'username' => $this->user['username'],
            'nombre' => $this->user['nombre'],
            'apellido' => $this->user['apellido'],
            'nombre_completo' => $this->user['nombre'] . ' ' . $this->user['apellido'],
            'email' => $this->user['email'],
            'rol_id' => $this->user['rol_id'],
            'rol_nombre' => $this->user['rol_nombre'],
            'hotel_id' => $this->user['hotel_id']
        );
    }

    /**
     * Verificar si tiene un permiso especifico
     */
    public function hasPermission($permission) {
        if (!$this->user) return false;
        
        $permisos = json_decode($this->user['rol_permisos'], true);
        
        if (!$permisos) return false;
        
        // Admin tiene todos los permisos
        if (isset($permisos['all']) && $permisos['all']) return true;
        
        return isset($permisos[$permission]) && $permisos[$permission];
    }

    /**
     * Verificar si es admin
     */
    public function isAdmin() {
        return $this->user && $this->user['rol_nombre'] === 'admin';
    }

    /**
     * Verificar si es supervisor
     */
    public function isSupervisor() {
        return $this->user && in_array($this->user['rol_nombre'], array('admin', 'supervisor'));
    }

    /**
     * Verificar si es camarista
     */
    public function isCamarista() {
        return $this->user && $this->user['rol_nombre'] === 'camarista';
    }

    /**
     * Verificar si es técnico de mantenimiento
     */
    public function isMantenimiento() {
        return $this->user && $this->user['rol_nombre'] === 'mantenimiento';
    }

    /**
     * Verificar si es auditor
     */
    public function isAuditor() {
        return $this->user && $this->user['rol_nombre'] === 'auditor';
    }

    /**
     * Requerir autenticacion (redirigir si no autenticado)
     */
    public function requireAuth($redirectTo = 'login.php') {
        if (!$this->isAuthenticated()) {
            header('Location: ' . $redirectTo);
            exit;
        }
    }

    /**
     * Requerir permiso especifico
     */
    public function requirePermission($permission, $redirectTo = 'index.php') {
        $this->requireAuth();
        
        if (!$this->hasPermission($permission)) {
            header('Location: ' . $redirectTo . '?error=sin_permisos');
            exit;
        }
    }

    /**
     * Cambiar contraseña
     */
    public function changePassword($userId, $currentPassword, $newPassword) {
        $user = $this->db->fetchOne("SELECT password_hash FROM usuarios WHERE id = ?", array($userId));
        
        if (!$user) {
            return array('success' => false, 'error' => 'Usuario no encontrado');
        }
        
        if (!password_verify($currentPassword, $user['password_hash'])) {
            return array('success' => false, 'error' => 'Contraseña actual incorrecta');
        }
        
        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
        $this->db->update('usuarios', array('password_hash' => $newHash), 'id = ?', array($userId));
        
        $this->logAction('cambio_password', 'auth', "Cambio de contraseña para usuario ID: {$userId}");
        
        return array('success' => true);
    }

    /**
     * Crear hash de contraseña
     */
    public function hashPassword($password) {
        return password_hash($password, PASSWORD_DEFAULT);
    }

    /**
     * Registrar sesion en la DB
     */
    private function registerSession($userId) {
        $sessionId = session_id();
        $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
        $userAgent = isset($_SERVER['HTTP_USER_AGENT']) ? substr($_SERVER['HTTP_USER_AGENT'], 0, 500) : '';
        
        // Eliminar sesion anterior si existe
        $this->db->delete('sesiones', 'id = ?', array($sessionId));
        
        // Insertar nueva sesion
        $this->db->insert('sesiones', array(
            'id' => $sessionId,
            'usuario_id' => $userId,
            'ip_address' => $ip,
            'user_agent' => $userAgent,
            'last_activity' => time()
        ));
    }

    /**
     * Registrar accion en log
     */
    private function logAction($accion, $entidad = null, $detalle = null) {
        try {
            $this->db->insert('logs_sistema', array(
                'usuario_id' => $this->user ? $this->user['id'] : null,
                'accion' => $accion,
                'entidad' => $entidad,
                'datos_nuevos' => $detalle ? json_encode(array('detalle' => $detalle)) : null,
                'ip' => isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : null,
                'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? substr($_SERVER['HTTP_USER_AGENT'], 0, 500) : null
            ));
        } catch (Exception $e) {
            error_log('Error logging action: ' . $e->getMessage());
        }
    }
}

/**
 * Funcion helper para obtener instancia de Auth
 */
function auth() {
    return Auth::getInstance();
}