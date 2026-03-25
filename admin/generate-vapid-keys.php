<?php
/**
 * admin/generate-vapid-keys.php
 * Script para generar y almacenar claves VAPID válidas para Web Push
 * Solo accesible para administradores
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/Auth.php';
require_once __DIR__ . '/../includes/Database.php';

$auth = Auth::getInstance();
$db = Database::getInstance();

// Verificar autenticación y permisos
if (!$auth->isAuthenticated() || !$auth->isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Acceso denegado']);
    exit;
}

$action = $_GET['action'] ?? $_POST['action'] ?? 'status';

try {
    switch ($action) {
        case 'status':
            // Ver estado de claves VAPID
            $status = checkVapidStatus();
            http_response_code(200);
            echo json_encode($status);
            break;
            
        case 'generate':
            // Generar nuevas claves VAPID
            $keys = generateVapidKeys();
            
            // Guardar en BD
            ensureTableExists();
            saveVapidKeys($keys);
            
            http_response_code(200);
            echo json_encode([
                'success' => true,
                'message' => 'Claves VAPID generadas y guardadas',
                'public_key_preview' => substr($keys['public'], 0, 30) . '...',
                'private_key_preview' => substr($keys['private'], 0, 30) . '...'
            ]);
            break;
            
        case 'validate':
            // Validar claves existentes
            $validation = validateVapidKeys();
            http_response_code(200);
            echo json_encode($validation);
            break;
            
        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Acción desconocida']);
    }
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}

// ============================================
// FUNCIONES DE AYUDA
// ============================================

function checkVapidStatus() {
    global $db;
    
    $status = [
        'vapid_configured' => false,
        'public_key_length' => 0,
        'private_key_exists' => false,
        'table_exists' => false
    ];
    
    try {
        // Verificar tabla
        $db->fetchOne("SELECT 1 FROM pwa_config LIMIT 1");
        $status['table_exists'] = true;
        
        // Obtener claves
        $publicKey = $db->fetchColumn("SELECT valor FROM pwa_config WHERE clave = 'vapid_public_key'");
        $privateKey = $db->fetchColumn("SELECT valor FROM pwa_config WHERE clave = 'vapid_private_key'");
        
        if ($publicKey) {
            $status['vapid_configured'] = true;
            $status['public_key_length'] = strlen($publicKey);
            $status['public_key_preview'] = substr($publicKey, 0, 40) . '...';
        }
        
        if ($privateKey) {
            $status['private_key_exists'] = true;
        }
    } catch (Exception $e) {
        $status['error'] = $e->getMessage();
    }
    
    return $status;
}

function generateVapidKeys() {
    // Generar claves VAPID válidas en formato base64url
    // Las claves VAPID son curvas EC P-256
    
    // Verificar si openssl está disponible
    if (!extension_loaded('openssl')) {
        throw new Exception('Extensión openssl no disponible. Web Push requiere OpenSSL.');
    }
    
    // Generar keypair EC P-256
    $config = array(
        'curve_name' => 'prime256v1',
        'private_key_type' => OPENSSL_KEYTYPE_EC,
    );
    
    $res = openssl_pkey_new($config);
    if (!$res) {
        throw new Exception('Error generando keypair: ' . openssl_error_string());
    }
    
    // Obtener detalles de la clave
    $details = openssl_pkey_get_details($res);
    if (!$details) {
        throw new Exception('Error obteniendo detalles de clave: ' . openssl_error_string());
    }
    
    // Extraer coordenadas X y Y del public key
    $publicKey = $details['ec']['pub_key'];
    
    // Extraer private key
    $privKeyDetails = openssl_pkey_get_details($res);
    $privateKey = $privKeyDetails['ec']['d'];
    
    // Convertir a base64url (para Web Push)
    $publicKeyB64 = base64url_encode($publicKey);
    $privateKeyB64 = base64url_encode($privateKey);
    
    return [
        'public' => $publicKeyB64,
        'private' => $privateKeyB64
    ];
}

function base64url_encode($data) {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function saveVapidKeys($keys) {
    global $db;
    
    // Eliminar claves antiguas
    try {
        $db->execute("DELETE FROM pwa_config WHERE clave IN ('vapid_public_key', 'vapid_private_key')");
    } catch (Exception $e) {
        // Tabla podría no existir
    }
    
    // Guardar nuevas claves
    $db->execute(
        "INSERT INTO pwa_config (clave, valor) VALUES (?, ?)",
        ['vapid_public_key', $keys['public']]
    );
    
    $db->execute(
        "INSERT INTO pwa_config (clave, valor) VALUES (?, ?)",
        ['vapid_private_key', $keys['private']]
    );
    
    // Habilitar push
    try {
        $db->execute("DELETE FROM pwa_config WHERE clave = 'push_enabled'");
    } catch (Exception $e) {}
    
    $db->execute(
        "INSERT INTO pwa_config (clave, valor) VALUES (?, ?)",
        ['push_enabled', '1']
    );
}

function ensureTableExists() {
    global $db;
    
    try {
        $db->fetchOne("SELECT 1 FROM pwa_config LIMIT 1");
        return;
    } catch (Exception $e) {
        // Crear tabla
        $db->execute("
            CREATE TABLE IF NOT EXISTS pwa_config (
                id INT AUTO_INCREMENT PRIMARY KEY,
                clave VARCHAR(255) NOT NULL UNIQUE,
                valor LONGTEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_clave (clave)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }
}

function validateVapidKeys() {
    global $db;
    
    $validation = [
        'valid' => false,
        'issues' => []
    ];
    
    try {
        $publicKey = $db->fetchColumn("SELECT valor FROM pwa_config WHERE clave = 'vapid_public_key'");
        $privateKey = $db->fetchColumn("SELECT valor FROM pwa_config WHERE clave = 'vapid_private_key'");
        
        if (!$publicKey) {
            $validation['issues'][] = 'No public key found';
            return $validation;
        }
        
        if (!$privateKey) {
            $validation['issues'][] = 'No private key found';
            return $validation;
        }
        
        // Validar formato base64url
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $publicKey)) {
            $validation['issues'][] = 'Public key has invalid base64url format';
            return $validation;
        }
        
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $privateKey)) {
            $validation['issues'][] = 'Private key has invalid base64url format';
            return $validation;
        }
        
        // Verificar longitudes (P-256 produce keys de cierta longitud)
        if (strlen($publicKey) < 80) {
            $validation['issues'][] = 'Public key seems too short (expected ~87 chars)';
        }
        
        if (strlen($privateKey) < 40) {
            $validation['issues'][] = 'Private key seems too short (expected ~44 chars)';
        }
        
        if (empty($validation['issues'])) {
            $validation['valid'] = true;
            $validation['message'] = 'VAPID keys are valid';
        }
        
    } catch (Exception $e) {
        $validation['issues'][] = $e->getMessage();
    }
    
    return $validation;
}
?>
