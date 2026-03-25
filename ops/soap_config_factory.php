<?php
/**
 * ops/soap_config_factory.php
 * 
 * Factory para crear configuraciones SOAP según el tipo de protocolo
 * Soporta OWS y HTNG
 */

class SoapConfigFactory {
    
    /**
     * Crear configuración SOAP basada en tipo de protocolo
     * 
     * @param array $cfg Configuración desde BD (canales_opera)
     * @return array Configuración SOAP lista para usar
     */
    public static function createSoapConfig($cfg) {
        $tipoProtocolo = $cfg['tipo_protocolo'] ?? 'OWS';
        
        switch ($tipoProtocolo) {
            case 'HTNG':
                return self::createHtngConfig($cfg);
            case 'OWS':
            default:
                return self::createOwsConfig($cfg);
        }
    }
    
    /**
     * Configuración OWS (Oracle Web Services)
     */
    private static function createOwsConfig($cfg) {
        return array(
            'protocol' => 'OWS',
            'endpoint' => $cfg['endpoint'],
            'soap_action_base' => $cfg['soap_action_base'] ?? 'http://webservices.micros.com/ows/5.1/HouseKeeping.wsdl#',
            'namespace' => 'http://webservices.micros.com/ows/5.1/HouseKeeping.wsdl',
            'request_namespace' => 'http://webservices.micros.com/og/4.3/HouseKeeping/',
            'header_namespace' => 'http://webservices.micros.com/og/4.3/Core/',
            'auth_type' => 'og_header',  // Usa OGHeader
            'username' => $cfg['username'],
            'password' => $cfg['password'],
            'domain' => $cfg['domain'],
            'chain_code' => $cfg['chain_code'],
            'hotel_code' => $cfg['hotel_code'],
            'terminal_id' => $cfg['terminal_id'],
            'system_type' => $cfg['system_type'] ?? 'WEB',
            'destination_system' => $cfg['destination_system'] ?? 'PMS',
            'entity_id' => $cfg['entity_id'],
            'timeout' => $cfg['soap_timeout'] ?? 30,
            'version' => '5.1'
        );
    }
    
    /**
     * Configuración HTNG (Hotel Technology Next Generation)
     */
    private static function createHtngConfig($cfg) {
        $result = array(
            'protocol' => 'HTNG',
            'endpoint' => $cfg['endpoint'],
            'soap_action_base' => $cfg['htng_soap_action'] ?? 'http://htng.org/PWS/2008B/SingleGuestItinerary#',
            'namespace' => $cfg['htng_namespace'] ?? 'http://htng.org/PWS/2008B/SingleGuestItinerary/Reservation/Types',
            'request_namespace' => 'http://webservices.micros.com/og/4.3/HouseKeeping/',  // Pueden compartir
            'header_namespace' => 'http://webservices.micros.com/og/4.3/Core/',
            'auth_type' => 'ws_security',  // HTNG típicamente usa WS-Security
            'username' => $cfg['username'],
            'password' => $cfg['password'],
            'domain' => $cfg['domain'],
            'chain_code' => $cfg['chain_code'],
            'hotel_code' => $cfg['hotel_code'],
            'terminal_id' => $cfg['terminal_id'],
            'system_type' => $cfg['system_type'] ?? 'WEB',
            'destination_system' => $cfg['destination_system'] ?? 'PMS',
            'entity_id' => $cfg['entity_id'],
            'timeout' => $cfg['soap_timeout'] ?? 30,
            'version' => '5.1'
        );
        
        // Preservar valores de configuración que no sean sobrescritos (especialmente para operaciones específicas)
        // Esto permite pasar htng_namespace y htng_soap_action específicos para ReservationLookup, etc.
        foreach (['htng_namespace', 'htng_soap_action', 'tipo_protocolo'] as $key) {
            if (isset($cfg[$key])) {
                $result[$key] = $cfg[$key];
            }
        }
        
        return $result;
    }
    
    /**
     * Obtener lista de protocolos soportados
     */
    public static function getSupportedProtocols() {
        return array(
            'OWS' => array(
                'name' => 'Oracle Web Services',
                'description' => 'Protocolo estándar de Oracle Opera (recomendado)',
                'auth' => 'OGHeader (Domain/User/Password)',
                'version' => '5.1',
                'endpoint_example' => 'http://servidor:puerto/OWS_WS_51/HouseKeeping.asmx'
            ),
            'HTNG' => array(
                'name' => 'Hotel Technology Next Generation',
                'description' => 'Protocolo HTNG para Opera (alternativo)',
                'auth' => 'WS-Security (Username Token)',
                'version' => '5.1',
                'endpoint_example' => 'http://servidor:puerto/HTNG_WS/HouseKeeping.asmx'
            )
        );
    }
}

// ============================================
// FUNCIONES AUXILIARES DE VALIDACIÓN
// ============================================

/**
 * Validar configuración según tipo de protocolo
 * 
 * @param string $protocolo OWS, HTNG, etc
 * @param array $datos Datos del formulario
 * @return array ['valid' => bool, 'errors' => array]
 */
function validateProtocolConfig($protocolo, $datos) {
    $errors = array();
    
    // Campos requeridos comunes
    $camposComunes = ['hotel_id', 'nombre_canal', 'endpoint', 'username', 'password', 'domain', 'chain_code', 'hotel_code'];
    
    foreach ($camposComunes as $campo) {
        if (empty($datos[$campo])) {
            $errors[] = "Campo requerido: $campo";
        }
    }
    
    // Validaciones específicas por protocolo
    if ($protocolo === 'HTNG') {
        // HTNG requiere namespace específico
        if (empty($datos['htng_namespace']) && empty($datos['htng_soap_action'])) {
            $errors[] = 'HTNG requiere al menos Namespace o SoapAction específico';
        }
        
        // Validar formato de namespace
        if (!empty($datos['htng_namespace'])) {
            if (!filter_var($datos['htng_namespace'], FILTER_VALIDATE_URL) && !preg_match('/^http:\/\/.+/', $datos['htng_namespace'])) {
                $errors[] = 'HTNG Namespace debe ser una URL válida';
            }
        }
    }
    
    // Validar endpoint es URL
    if (!filter_var($datos['endpoint'], FILTER_VALIDATE_URL)) {
        $errors[] = 'Endpoint debe ser una URL válida';
    }
    
    // Validar códigos (no pueden estar vacíos)
    if (strlen($datos['chain_code']) > 20) {
        $errors[] = 'Chain Code no puede exceder 20 caracteres';
    }
    
    if (strlen($datos['hotel_code']) > 20) {
        $errors[] = 'Hotel Code no puede exceder 20 caracteres';
    }
    
    return array(
        'valid' => empty($errors),
        'errors' => $errors
    );
}

/**
 * Obtener configuración predefinida para protocolo
 * (plantillas para setup rápido)
 */
function getProtocolTemplate($protocolo) {
    $templates = array(
        'OWS' => array(
            'nombre_canal' => 'OWS Principal',
            'endpoint' => '',  // Usuario debe ingresar
            'soap_action_base' => 'http://webservices.micros.com/ows/5.1/HouseKeeping.wsdl#',
            'terminal_id' => 'CHAWEB',
            'system_type' => 'WEB',
            'destination_system' => 'PMS',
            'soap_timeout' => 30,
            'help_text' => 'Configuración estándar de Oracle Web Services (OWS). Requiere credenciales OPERA y códigos de cadena/hotel.'
        ),
        'HTNG' => array(
            'nombre_canal' => 'HTNG Principal',
            'endpoint' => '',  // Usuario debe ingresar
            'htng_namespace' => 'http://webservices.micros.com/htng/5.1/HouseKeeping.wsdl',
            'htng_soap_action' => 'http://webservices.micros.com/htng/5.1/HouseKeeping.wsdl#',
            'terminal_id' => 'CHAWEB',
            'system_type' => 'WEB',
            'destination_system' => 'PMS',
            'soap_timeout' => 30,
            'help_text' => 'Configuración HTNG (Hotel Technology Next Generation). Alternativamente a OWS.'
        )
    );
    
    return $templates[$protocolo] ?? $templates['OWS'];
}

?>
