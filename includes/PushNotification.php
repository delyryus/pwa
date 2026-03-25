<?php
/**
 * includes/PushNotification.php
 * Clase para enviar notificaciones push a los usuarios
 * 
 * Usa implementación nativa SIN librerías externas
 * Compatible con Windows/IIS
 */

class PushNotification {
    private $db;
    private $vapidPublicKey;
    private $vapidPrivateKey;
    private $vapidSubject;
    private $pushEnabled;
    
    public function __construct() {
        $this->db = Database::getInstance();
        $this->loadConfig();
    }
    
    /**
     * Cargar configuración desde pwa_config
     */
    private function loadConfig() {
        $this->vapidPublicKey = $this->getConfig('vapid_public_key');
        $this->vapidPrivateKey = $this->getConfig('vapid_private_key');
        $this->vapidSubject = $this->getConfig('vapid_subject', 'mailto:admin@tuhotel.com');
        $this->pushEnabled = $this->getConfig('push_enabled', '1') === '1';
        
        if (!$this->vapidPublicKey && defined('VAPID_PUBLIC_KEY')) {
            $this->vapidPublicKey = VAPID_PUBLIC_KEY;
        }
        if (!$this->vapidPrivateKey && defined('VAPID_PRIVATE_KEY')) {
            $this->vapidPrivateKey = VAPID_PRIVATE_KEY;
        }
    }
    
    /**
     * Obtener valor de configuración
     */
    private function getConfig($clave, $default = null) {
        try {
            $valor = $this->db->fetchColumn(
                "SELECT valor FROM pwa_config WHERE clave = ?",
                [$clave]
            );
            return $valor !== false ? $valor : $default;
        } catch (Exception $e) {
            return $default;
        }
    }
    
    /**
     * Enviar notificación a un usuario específico
     */
    public function sendToUser($userId, $title, $body, $data = []) {
        if (!$this->pushEnabled) {
            return [['status' => 'disabled', 'message' => 'Push notifications deshabilitadas']];
        }
        
        if (!$this->vapidPublicKey || !$this->vapidPrivateKey) {
            return [['status' => 'error', 'message' => 'VAPID keys no configuradas']];
        }
        
        $subscriptions = $this->db->fetchAll(
            "SELECT * FROM push_subscriptions WHERE user_id = ?",
            [$userId]
        );
        
        if (empty($subscriptions)) {
            return [['status' => 'no_subscription', 'message' => 'Usuario sin suscripción push']];
        }
        
        // Guardar notificación pendiente para que el SW la obtenga
        $notificationId = $this->guardarNotificacionPendiente($userId, $title, $body, $data['url'] ?? '/housekeepingv2/');
        
        $results = [];
        foreach ($subscriptions as $sub) {
            $result = $this->enviarPushSimple($sub['endpoint'], $notificationId);
            $results[] = $result;
            
            // Si la suscripción expiró, eliminarla
            if (in_array($result['status'], [404, 410])) {
                $this->db->execute(
                    "DELETE FROM push_subscriptions WHERE id = ?",
                    [$sub['id']]
                );
                $result['status'] = 'expired';
            }
            
            // Registrar en log
            $this->logNotification($userId, $data['type'] ?? 'general', $title, $body, $data, $result);
        }
        
        return $results;
    }
    
    /**
     * Guardar notificación pendiente para que el SW la obtenga
     */
    private function guardarNotificacionPendiente($userId, $title, $body, $url) {
        // Verificar si existe la tabla
        try {
            $this->db->fetchOne("SELECT 1 FROM push_notifications LIMIT 1");
        } catch (Exception $e) {
            // Crear tabla si no existe
            $this->db->execute("
                CREATE TABLE IF NOT EXISTS push_notifications (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    user_id INT,
                    title VARCHAR(255),
                    body TEXT,
                    url VARCHAR(500),
                    data JSON,
                    leida TINYINT(1) DEFAULT 0,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_user (user_id),
                    INDEX idx_leida (leida)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }
        
        $this->db->execute(
            "INSERT INTO push_notifications (user_id, title, body, url, data) VALUES (?, ?, ?, ?, ?)",
            [$userId, $title, $body, $url, json_encode(['timestamp' => time()])]
        );
        
        $result = $this->db->fetchOne("SELECT LAST_INSERT_ID() as id");
        return $result['id'] ?? null;
    }
    
    /**
     * Enviar push sin payload (solo despertar al SW)
     * El SW luego llama a get_pending_notification.php para obtener los datos
     */
    private function enviarPushSimple($endpoint, $notificationId) {
        // Crear JWT VAPID
        $url = parse_url($endpoint);
        $audience = $url['scheme'] . '://' . $url['host'];
        
        $header = $this->base64UrlEncode(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $payload = $this->base64UrlEncode(json_encode([
            'aud' => $audience,
            'exp' => time() + 3600,
            'sub' => $this->vapidSubject
        ]));
        
        $dataToSign = $header . '.' . $payload;
        
        // Firmar con ES256
        $privateKeyRaw = $this->base64UrlDecode($this->vapidPrivateKey);
        $privateKeyPem = $this->createPrivateKeyPem($privateKeyRaw, $this->vapidPublicKey);
        
        $key = openssl_pkey_get_private($privateKeyPem);
        if (!$key) {
            return ['success' => false, 'status' => 0, 'error' => 'Clave privada inválida'];
        }
        
        $signature = '';
        if (!openssl_sign($dataToSign, $signature, $key, OPENSSL_ALGO_SHA256)) {
            return ['success' => false, 'status' => 0, 'error' => 'Error firmando'];
        }
        
        $signatureRaw = $this->derToRaw($signature);
        $jwt = $dataToSign . '.' . $this->base64UrlEncode($signatureRaw);
        
        // Enviar push SIN body
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => '',
            CURLOPT_HTTPHEADER => [
                'Authorization: vapid t=' . $jwt . ', k=' . $this->vapidPublicKey,
                'TTL: 86400',
                'Content-Length: 0',
                'Urgency: high'
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => true
        ]);
        
        $response = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        // curl_close() es deprecado en PHP 8.5+, se cierra automáticamente
        
        if ($error) {
            return ['success' => false, 'status' => 0, 'error' => 'cURL: ' . $error];
        }
        
        if ($status >= 200 && $status < 300) {
            return ['success' => true, 'status' => 'success', 'error' => null];
        }
        
        return ['success' => false, 'status' => $status, 'error' => "HTTP $status: $response"];
    }
    
    /**
     * Registrar notificación en log
     */
    private function logNotification($userId, $tipo, $titulo, $mensaje, $datos, $resultado) {
        try {
            $estado = ($resultado['success'] ?? false) ? 'enviado' : 
                     (($resultado['status'] ?? '') === 'expired' ? 'expirado' : 'fallido');
            
            $this->db->insert('push_notifications_log', [
                'usuario_id' => $userId,
                'tipo' => $tipo,
                'titulo' => $titulo,
                'mensaje' => $mensaje,
                'datos' => json_encode($datos),
                'estado' => $estado,
                'error_mensaje' => isset($resultado['error']) ? $resultado['error'] : null
            ]);
        } catch (Exception $e) {
            // Ignorar errores de log
        }
    }
    
    /**
     * Enviar notificación a un camarista por su ID
     */
    public function sendToCamarista($camaristaId, $title, $body, $data = []) {
        try {
            $camarista = $this->db->fetchOne(
                "SELECT * FROM camaristas WHERE id = ?",
                [$camaristaId]
            );
            
            if (!$camarista) {
                return ['success' => false, 'error' => 'Camarista no encontrada'];
            }
            
            $usuarioId = isset($camarista['usuario_id']) ? $camarista['usuario_id'] : null;
            
            if (!$usuarioId) {
                return ['success' => false, 'error' => 'Camarista no tiene usuario vinculado'];
            }
            
            return $this->sendToUser($usuarioId, $title, $body, $data);
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
    
    /**
     * Enviar notificación a un técnico de mantenimiento por su ID
     */
    public function sendToTecnico($tecnicoId, $title, $body, $data = []) {
        try {
            $tecnico = $this->db->fetchOne(
                "SELECT * FROM tecnicos_mantenimiento WHERE id = ?",
                [$tecnicoId]
            );
            
            if (!$tecnico) {
                return ['success' => false, 'error' => 'Tecnico no encontrado'];
            }
            
            $usuarioId = isset($tecnico['usuario_id']) ? $tecnico['usuario_id'] : null;
            
            if (!$usuarioId) {
                return ['success' => false, 'error' => 'Tecnico no tiene usuario vinculado'];
            }
            
            return $this->sendToUser($usuarioId, $title, $body, $data);
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
    
    /**
     * Enviar notificación a supervisores
     */
    public function sendToSupervisors($title, $body, $data = []) {
        $supervisors = $this->db->fetchAll(
            "SELECT u.id FROM usuarios u 
             INNER JOIN roles r ON u.rol_id = r.id 
             WHERE r.nombre IN ('admin', 'supervisor') AND u.activo = 1"
        );
        
        $results = [];
        foreach ($supervisors as $sup) {
            $results[$sup['id']] = $this->sendToUser($sup['id'], $title, $body, $data);
        }
        
        return $results;
    }
    
    /**
     * Obtener la clave pública VAPID
     */
    public function getPublicKey() {
        return $this->vapidPublicKey;
    }
    
    // ============ FUNCIONES AUXILIARES VAPID ============
    
    private function base64UrlEncode($data) {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
    
    private function base64UrlDecode($data) {
        return base64_decode(str_pad(strtr($data, '-_', '+/'), strlen($data) + (4 - strlen($data) % 4) % 4, '='));
    }
    
    private function createPrivateKeyPem($rawKey, $publicKeyB64) {
        $rawKey = str_pad($rawKey, 32, chr(0), STR_PAD_LEFT);
        $pubKeyRaw = $this->base64UrlDecode($publicKeyB64);
        
        if (strlen($pubKeyRaw) === 64) {
            $pubKeyRaw = chr(4) . $pubKeyRaw;
        }
        
        $content = "\x02\x01\x01";
        $content .= "\x04\x20" . $rawKey;
        $content .= "\xa0\x0a" . hex2bin('06082a8648ce3d030107');
        $content .= "\xa1\x44\x03\x42\x00" . $pubKeyRaw;
        
        $der = "\x30" . chr(strlen($content)) . $content;
        
        return "-----BEGIN EC PRIVATE KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END EC PRIVATE KEY-----\n";
    }
    
    private function derToRaw($der) {
        $pos = 2;
        if (ord($der[1]) > 127) $pos += (ord($der[1]) - 128);
        
        $pos++;
        $rLen = ord($der[$pos++]);
        $r = substr($der, $pos, $rLen);
        $pos += $rLen;
        
        $pos++;
        $sLen = ord($der[$pos++]);
        $s = substr($der, $pos, $sLen);
        
        $r = str_pad(ltrim($r, "\x00"), 32, "\x00", STR_PAD_LEFT);
        $s = str_pad(ltrim($s, "\x00"), 32, "\x00", STR_PAD_LEFT);
        
        return $r . $s;
    }
}

/**
 * Funciones helper
 */
function sendPushNotification($userId, $title, $body, $data = []) {
    $push = new PushNotification();
    return $push->sendToUser($userId, $title, $body, $data);
}

function sendPushToCamarista($camaristaId, $title, $body, $data = []) {
    $push = new PushNotification();
    return $push->sendToCamarista($camaristaId, $title, $body, $data);
}

function sendPushToTecnico($tecnicoId, $title, $body, $data = []) {
    $push = new PushNotification();
    return $push->sendToTecnico($tecnicoId, $title, $body, $data);
}