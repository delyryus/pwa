<?php
/**
 * LicenseValidator.php
 * 
 * Valida que las acciones del usuario cumplan con los límites de licencia:
 * - Cantidad máxima de usuarios
 * - Cantidad máxima de habitaciones (desde Opera)
 * 
 * Se integra transparentemente en el flujo de la aplicación cliente.
 * Cachea la licencia por 1 hora para reducir llamadas al servidor admin.
 */

class LicenseValidator {
    private $licenseKey;
    private $licenseServer;
    private $db;
    private $cacheFile;
    private $cacheDuration = 3600; // 1 hora
    private $cachedLicense = null;
    private $loaded = false;

    /**
     * Constructor
     * @param string $licenseKey - Clave de licencia (desde system_settings)
     * @param string $licenseServer - URL del servidor de licencias admin
     * @param PDO $db - Conexión a base de datos del cliente
     */
    public function __construct($licenseKey, $licenseServer, $db) {
        $this->licenseKey = $licenseKey;
        $this->licenseServer = $licenseServer;
        $this->db = $db;
        
        // Usar temp/license_cache.json directamente
        $this->cacheFile = __DIR__ . '/../temp/license_cache.json';
    }

    /**
     * Obtiene la licencia desde el archivo JSON local en temp/
     * 
     * @return array|null Array con información de licencia o null si no es válida
     */
    public function getLicense() {
        if ($this->loaded) {
            return $this->cachedLicense;
        }

        // Leer directamente del archivo JSON en temp/
        $license = $this->loadLicenseFromJson();
        
        if ($license !== null) {
            $this->cachedLicense = $license;
            $this->loaded = true;
            return $license;
        }

        $this->loaded = true;
        return null;
    }

    /**
     * Valida que se pueda crear un nuevo usuario
     * 
     * @return array ['valid' => bool, 'message' => string, 'current' => int, 'limit' => int]
     */
    public function validateUserCount() {
        $license = $this->getLicense();
        
        // Si no hay licencia, permitir (fallback)
        if ($license === null) {
            return [
                'valid' => true,
                'message' => 'No se pudo validar licencia, operación permitida',
                'current' => 0,
                'limit' => 0
            ];
        }

        // Contar usuarios activos (excluyendo administradores - rol_id = 1)
        $currentUsers = 0;
        try {
            if ($this->db instanceof PDO) {
                // Si es una conexión PDO directa (cliente)
                $stmt = $this->db->prepare("SELECT COUNT(*) as count FROM usuarios WHERE activo = 1 AND rol_id != 1");
                $stmt->execute();
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
            } elseif (method_exists($this->db, 'fetchOne')) {
                // Si es la clase Database del cliente (tiene fetchOne)
                $result = $this->db->fetchOne("SELECT COUNT(*) as count FROM usuarios WHERE activo = 1 AND rol_id != 1");
            } else {
                // Si es la clase Database del admin (tiene fetch)
                $result = $this->db->fetch("SELECT COUNT(*) as count FROM usuarios WHERE activo = 1 AND rol_id != 1");
            }
            $currentUsers = (int)$result['count'];
        } catch (Exception $e) {
            error_log("Error contando usuarios: " . $e->getMessage());
            return [
                'valid' => true,
                'message' => 'No se pudo contar usuarios, operación permitida',
                'current' => 0,
                'limit' => $license['max_users']
            ];
        }

        // Enterprise: sin límite
        if ($license['max_users'] == 0) {
            return [
                'valid' => true,
                'message' => 'Licencia Enterprise: sin límite de usuarios',
                'current' => $currentUsers,
                'limit' => 0
            ];
        }

        $maxUsers = (int)$license['max_users'];
        $isValid = $currentUsers < $maxUsers;

        return [
            'valid' => $isValid,
            'message' => $isValid 
                ? "Usuarios activos: $currentUsers/$maxUsers"
                : "Límite de usuarios alcanzado: $currentUsers/$maxUsers",
            'current' => $currentUsers,
            'limit' => $maxUsers,
            'remaining' => max(0, $maxUsers - $currentUsers)
        ];
    }

    /**
     * Valida que se pueda operar con habitaciones según Opera
     * Consulta Opera a través de la API interna
     * 
     * @param array $operaConfig - Configuración de Opera desde base de datos
     * @return array ['valid' => bool, 'message' => string, 'current' => int, 'limit' => int]
     */
    public function validateRoomCount($operaConfig) {
        $license = $this->getLicense();
        
        // Si no hay licencia, permitir
        if ($license === null) {
            return [
                'valid' => true,
                'message' => 'No se pudo validar licencia, operación permitida',
                'current' => 0,
                'limit' => 0
            ];
        }

        // Enterprise: sin límite
        if ($license['max_rooms'] == 0) {
            return [
                'valid' => true,
                'message' => 'Licencia Enterprise: sin límite de habitaciones',
                'current' => 0,
                'limit' => 0
            ];
        }

        // Obtener conteo de habitaciones desde Opera
        $roomCount = 0;
        try {
            $roomCount = $this->getRoomCountFromOpera($operaConfig);
        } catch (Exception $e) {
            error_log("Error obteniendo habitaciones de Opera: " . $e->getMessage());
            // Si falla Opera, permitir (prudencia)
            return [
                'valid' => true,
                'message' => 'No se pudo consultar Opera, operación permitida',
                'current' => 0,
                'limit' => $license['max_rooms']
            ];
        }

        $maxRooms = (int)$license['max_rooms'];
        $isValid = $roomCount < $maxRooms;

        return [
            'valid' => $isValid,
            'message' => $isValid 
                ? "Habitaciones en Opera: $roomCount/$maxRooms"
                : "Límite de habitaciones alcanzado: $roomCount/$maxRooms",
            'current' => $roomCount,
            'limit' => $maxRooms,
            'remaining' => max(0, $maxRooms - $roomCount)
        ];
    }

    /**
     * Obtiene resumen de uso actual de la licencia
     * 
     * @param array $operaConfig - Configuración de Opera
     * @return array Resumen de usuarios y habitaciones
     */
    public function getUsageSummary($operaConfig = null) {
        $license = $this->getLicense();
        
        if ($license === null) {
            return [
                'error' => 'Licencia no disponible',
                'license_valid' => false
            ];
        }

        $userValidation = $this->validateUserCount();
        
        $roomValidation = null;
        if ($operaConfig) {
            $roomValidation = $this->validateRoomCount($operaConfig);
        }

        $summary = [
            'license_type' => $license['license_type'],
            'license_valid' => true,
            'expiry_date' => $license['expiry_date'],
            'days_remaining' => (int)$license['days_remaining'],
            'users' => [
                'current' => $userValidation['current'],
                'limit' => $userValidation['limit'],
                'remaining' => $userValidation['remaining'] ?? 0,
                'unlimited' => $userValidation['limit'] == 0
            ]
        ];

        if ($roomValidation) {
            $summary['rooms'] = [
                'current' => $roomValidation['current'],
                'limit' => $roomValidation['limit'],
                'remaining' => $roomValidation['remaining'] ?? 0,
                'unlimited' => $roomValidation['limit'] == 0
            ];
        }

        return $summary;
    }

    /**
     * PRIVADO: Obtiene habitaciones desde Opera vía API interna
     */
    private function getRoomCountFromOpera($operaConfig) {
        // Llamar a fetch_data_internal.php para obtener habitaciones sin HTTP
        try {
            // Incluir directamente el módulo que obtiene datos de Opera
            // Este módulo retorna JSON con array de habitaciones
            ob_start();
            $result = include __DIR__ . '/../api/fetch_data_internal.php';
            $output = ob_get_clean();
            
            // Si fetch_data_internal no existe, intentar fetch_data.php vía HTTP
            if (!$result && !$output) {
                return $this->getRoomCountFromOperaHttp($operaConfig);
            }

            // Parsear JSON
            $data = @json_decode($result ?: $output, true);
            
            if (is_array($data) && isset($data['rooms'])) {
                return count($data['rooms']);
            } elseif (is_array($data) && isset($data[0])) {
                return count($data);
            } else {
                return 0;
            }
        } catch (Exception $e) {
            error_log("Error en getRoomCountFromOpera: " . $e->getMessage());
            return $this->getRoomCountFromOperaHttp($operaConfig);
        }
    }

    /**
     * PRIVADO: Obtiene habitaciones desde Opera vía HTTP
     */
    private function getRoomCountFromOperaHttp($operaConfig) {
        $apiUrl = 'http://' . $_SERVER['HTTP_HOST'] . '/api/fetch_data.php';
        
        if (function_exists('curl_init')) {
            $ch = curl_init($apiUrl);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 5,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => false
            ]);
            
            $response = @curl_exec($ch);
            curl_close($ch);
            
            if ($response) {
                $data = @json_decode($response, true);
                if (is_array($data) && isset($data['rooms'])) {
                    return count($data['rooms']);
                }
            }
        }
        
        return 0;
    }

    /**
     * PRIVADO: Lee el archivo JSON de licencia desde temp/license_cache.json
     */
    private function loadLicenseFromJson() {
        $jsonFile = __DIR__ . '/../temp/license_cache.json';
        
        if (!file_exists($jsonFile)) {
            error_log("Archivo de licencia no encontrado: $jsonFile");
            return null;
        }

        try {
            $content = @file_get_contents($jsonFile);
            if (!$content) return null;

            $data = @json_decode($content, true);
            if (!$data) return null;

            // Estructura actual: {"valid", "blocked", "days_remaining", "license_type", "limits", "checked_at"}
            // Transformar a estructura esperada por getUsageSummary
            if (isset($data['valid']) && $data['valid']) {
                return [
                    'valid' => $data['valid'] ?? true,
                    'license_type' => $data['license_type'] ?? 'standard',
                    'max_users' => $data['limits']['max_users'] ?? 0,
                    'max_rooms' => $data['limits']['max_rooms'] ?? 0,
                    'expiry_date' => $this->calculateExpiryDate($data['checked_at'] ?? 0, $data['days_remaining'] ?? 0),
                    'days_remaining' => $data['days_remaining'] ?? 0,
                    'is_active' => !($data['blocked'] ?? false) ? 1 : 0,
                    'client_status' => !($data['blocked'] ?? false) ? 'active' : 'blocked'
                ];
            }

            return null;
        } catch (Exception $e) {
            error_log("Error leyendo licencia desde JSON: " . $e->getMessage());
            return null;
        }
    }

    /**
     * PRIVADO: Calcula la fecha de expiración
     */
    private function calculateExpiryDate($checkedAt, $daysRemaining) {
        if ($checkedAt <= 0 || $daysRemaining <= 0) {
            return date('Y-m-d', strtotime('+1 year'));
        }
        return date('Y-m-d', $checkedAt + ($daysRemaining * 86400));
    }
}
?>
