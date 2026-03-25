<?php
/**
 * Configuración del sistema
 * Las constantes DB_* y LICENSE_* se actualizan automáticamente al crear el cliente
 */
// Configuración de Base de Datos
define('DB_HOST', 'localhost');
define('DB_NAME', 'hk_prueba');  // Se actualiza automáticamente
define('DB_USER', 'hk_prueba');  // Se actualiza automáticamente
define('DB_PASS', 'be27c6d1d2d7b2689bc02e5ec124aea0');  // Se actualiza automáticamente

// Configuración de Licencia
define('LICENSE_SERVER', 'https://admin.gnbhconsulting.com.mx/api/license.php');  // Se actualiza automáticamente
define('LICENSE_KEY', '');     // Se actualiza automáticamente

// Configuración del Sitio
define('SITE_URL', 'https://prueba.gnbhconsulting.com.mx');  // Se actualiza automáticamente



require_once __DIR__ . '/Database.php';

/**
 * Clase Config
 * Carga y gestiona la configuracion del sistema desde la base de datos
 */
class Config {
    private static $instance = null;
    private $db;
    private $config = array();
    private $operaConfig = null;
    private $hotelId = null;

    private function __construct() {
        $this->db = Database::getInstance();
        $this->loadConfig();
    }

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Cargar toda la configuracion
     */
    private function loadConfig() {
        $rows = $this->db->fetchAll("SELECT clave, valor, tipo, hotel_id FROM configuracion");
        
        foreach ($rows as $row) {
            $key = $row['clave'];
            $value = $this->castValue($row['valor'], $row['tipo']);
            
            if ($row['hotel_id']) {
                // Configuracion especifica de hotel
                if (!isset($this->config['hotel_' . $row['hotel_id']])) {
                    $this->config['hotel_' . $row['hotel_id']] = array();
                }
                $this->config['hotel_' . $row['hotel_id']][$key] = $value;
            } else {
                // Configuracion global
                $this->config[$key] = $value;
            }
        }
    }

    /**
     * Convertir valor segun tipo
     */
    private function castValue($value, $type) {
        switch ($type) {
            case 'int':
                return (int) $value;
            case 'bool':
                return $value === '1' || $value === 'true' || $value === true;
            case 'json':
                return json_decode($value, true);
            default:
                return $value;
        }
    }

    /**
     * Obtener valor de configuracion
     */
    public function get($key, $default = null, $hotelId = null) {
        // Primero buscar en configuracion de hotel si se especifica
        if ($hotelId && isset($this->config['hotel_' . $hotelId][$key])) {
            return $this->config['hotel_' . $hotelId][$key];
        }
        
        // Buscar en hotel actual si esta seteado
        if ($this->hotelId && isset($this->config['hotel_' . $this->hotelId][$key])) {
            return $this->config['hotel_' . $this->hotelId][$key];
        }
        
        // Buscar en configuracion global
        return isset($this->config[$key]) ? $this->config[$key] : $default;
    }

    /**
     * Establecer valor de configuracion
     */
    public function set($key, $value, $type = 'string', $hotelId = null) {
        $dbValue = $value;
        if ($type === 'bool') {
            $dbValue = $value ? '1' : '0';
        } elseif ($type === 'json') {
            $dbValue = json_encode($value);
        }
        
        // Verificar si existe
        $existing = $this->db->fetchOne(
            "SELECT id FROM configuracion WHERE clave = ? AND (hotel_id = ? OR (hotel_id IS NULL AND ? IS NULL))",
            array($key, $hotelId, $hotelId)
        );
        
        if ($existing) {
            $this->db->update('configuracion', 
                array('valor' => $dbValue, 'tipo' => $type), 
                'id = ?', 
                array($existing['id'])
            );
        } else {
            $this->db->insert('configuracion', array(
                'clave' => $key,
                'valor' => $dbValue,
                'tipo' => $type,
                'hotel_id' => $hotelId
            ));
        }
        
        // Actualizar cache local
        if ($hotelId) {
            if (!isset($this->config['hotel_' . $hotelId])) {
                $this->config['hotel_' . $hotelId] = array();
            }
            $this->config['hotel_' . $hotelId][$key] = $this->castValue($dbValue, $type);
        } else {
            $this->config[$key] = $this->castValue($dbValue, $type);
        }
    }

    /**
     * Establecer hotel actual
     */
    public function setHotel($hotelId) {
        $this->hotelId = $hotelId;
        $this->operaConfig = null; // Reset opera config
    }

    /**
     * Obtener configuracion de OPERA para un hotel
     */
    public function getOperaConfig($hotelId = null) {
        $hid = $hotelId ?: $this->hotelId;
        
        if (!$hid) {
            // Si no hay hotel especificado, buscar el primero activo
            $hotel = $this->db->fetchOne("SELECT id FROM hoteles WHERE activo = 1 LIMIT 1");
            if ($hotel) {
                $hid = $hotel['id'];
            } else {
                return null;
            }
        }
        
        if ($this->operaConfig && $this->operaConfig['hotel_id'] == $hid) {
            return $this->operaConfig;
        }
        
        $canal = $this->db->fetchOne(
            "SELECT * FROM canales_opera WHERE hotel_id = ? AND activo = 1 LIMIT 1",
            array($hid)
        );
        
        if (!$canal) {
            return null;
        }
        
        // Convertir HTTP a HTTPS en endpoint si es necesario
        $endpoint = $canal['endpoint'];
        if (strpos($endpoint, 'http://') === 0) {
            $endpoint = 'https://' . substr($endpoint, 7);
        }
        
        $this->operaConfig = array(
            'hotel_id' => $hid,
            'endpoint' => $endpoint,
            'soap_action_base' => $canal['soap_action_base'],
            'username' => $canal['username'],
            'password' => $canal['password'],
            'domain' => $canal['domain'],
            'chain_code' => $canal['chain_code'],
            'hotel_code' => $canal['hotel_code'],
            'terminal_id' => $canal['terminal_id'],
            'system_type' => $canal['system_type'],
            'destination_system' => $canal['destination_system'],
            'entity_id' => $canal['entity_id'],
            'soap_timeout' => $canal['soap_timeout'],
            'tipo_protocolo' => $canal['tipo_protocolo'] ?? 'OWS',
            'log_path' => dirname(__DIR__) . '/logs/'
        );
        
        return $this->operaConfig;
    }

    /**
     * Obtener lista de hoteles
     */
    public function getHoteles($soloActivos = true) {
        $sql = "SELECT * FROM hoteles";
        if ($soloActivos) {
            $sql .= " WHERE activo = 1";
        }
        $sql .= " ORDER BY nombre";
        
        return $this->db->fetchAll($sql);
    }

    /**
     * Obtener codigos de mantenimiento
     */
    public function getCodigosMantenimiento($hotelId = null) {
        $hid = $hotelId ?: $this->hotelId;
        
        $sql = "SELECT codigo, descripcion FROM codigos_mantenimiento WHERE activo = 1";
        $params = array();
        
        if ($hid) {
            $sql .= " AND (hotel_id = ? OR hotel_id IS NULL)";
            $params[] = $hid;
        }
        
        $sql .= " ORDER BY descripcion";
        
        $rows = $this->db->fetchAll($sql, $params);
        $result = array();
        
        foreach ($rows as $row) {
            $result[$row['codigo']] = $row['descripcion'];
        }
        
        return $result;
    }

    /**
     * Recargar configuracion
     */
    public function reload() {
        $this->config = array();
        $this->operaConfig = null;
        $this->loadConfig();
    }
}

/**
 * Funcion helper para obtener instancia de Config
 */
function config($key = null, $default = null) {
    $cfg = Config::getInstance();
    
    if ($key === null) {
        return $cfg;
    }
    
    return $cfg->get($key, $default);
}


// ============================================
// VERIFICACIÓN DE LICENCIA
// ============================================
if (defined('LICENSE_SERVER') && !empty(LICENSE_SERVER)) {
    require_once __DIR__ . '/LicenseChecker.php';
    $licenseChecker = new LicenseChecker(LICENSE_SERVER);
    $licenseChecker->enforce();
}