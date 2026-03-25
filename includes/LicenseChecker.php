<?php
class LicenseChecker {
    private $licenseServer;
    private $checkInterval;
    private $cacheFile;
    
    public function __construct(string $licenseServer, int $checkInterval = 300) {
        $this->licenseServer = $licenseServer;
        $this->checkInterval = $checkInterval; // 5 minutos por defecto
        $this->cacheFile = __DIR__ . '/../temp/license_cache.json';
    }
    
    public function check(): array {
        $cached = $this->getCachedStatus();
        
        // Si hay cache válido y no ha expirado, usarlo
        // Pero si el cache dice que está bloqueado, verificar más frecuentemente (cada 60 seg)
        if ($cached) {
            $cacheAge = time() - ($cached['checked_at'] ?? 0);
            $maxAge = (!empty($cached['blocked']) || empty($cached['valid'])) ? 60 : $this->checkInterval;
            
            if ($cacheAge < $maxAge) {
                return $cached;
            }
        }
        
        $licenseKey = $this->getLicenseKey();
        
        if (!$licenseKey) {
            return $this->blockAccess('No license key configured');
        }
        
        $result = $this->validateWithServer($licenseKey);
        
        if ($result === null) {
            // Si no se puede conectar al servidor, usar cache si existe y es reciente (< 24h)
            if ($cached && (time() - ($cached['checked_at'] ?? 0)) < 86400) {
                return $cached;
            }
            return $this->blockAccess('Unable to verify license');
        }
        
        $this->cacheStatus($result);
        
        return $result;
    }
    
    private function getLicenseKey(): ?string {
        // Intentar con Database::getInstance() (patrón usado en la app)
        if (class_exists('Database')) {
            try {
                $db = Database::getInstance();
                $setting = $db->fetchOne("SELECT setting_value FROM system_settings WHERE setting_key = 'license_key'");
                if ($setting && !empty($setting['setting_value'])) {
                    return $setting['setting_value'];
                }
            } catch (Exception $e) {
                // Continuar con otros métodos
            }
        }
        
        // Intentar con variable global $db
        global $db;
        if (isset($db) && is_object($db)) {
            try {
                if (method_exists($db, 'fetchOne')) {
                    $setting = $db->fetchOne("SELECT setting_value FROM system_settings WHERE setting_key = 'license_key'");
                } elseif (method_exists($db, 'fetch')) {
                    $setting = $db->fetch("SELECT setting_value FROM system_settings WHERE setting_key = 'license_key'");
                }
                if ($setting && !empty($setting['setting_value'])) {
                    return $setting['setting_value'];
                }
            } catch (Exception $e) {
                // Continuar con otros métodos
            }
        }
        
        // Intentar con constante definida
        if (defined('LICENSE_KEY') && !empty(LICENSE_KEY)) {
            return LICENSE_KEY;
        }
        
        return null;
    }
    
    private function validateWithServer(string $licenseKey): ?array {
        $url = $this->licenseServer . '?action=check&key=' . urlencode($licenseKey);
        
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
     
        
        // Aceptar 200 (válido) y 403 (bloqueado/inválido)
        if ($response === false || ($httpCode !== 200 && $httpCode !== 403)) {
            return null;
        }
        
        $data = json_decode($response, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            return null;
        }
        
        $data['checked_at'] = time();
        
        return $data;
    }
    
    private function getCachedStatus(): ?array {
        if (!file_exists($this->cacheFile)) {
            return null;
        }
        
        $content = file_get_contents($this->cacheFile);
        $data = json_decode($content, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            return null;
        }
        
        return $data;
    }
    
    private function cacheStatus(array $status): void {
        $dir = dirname($this->cacheFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        
        @file_put_contents($this->cacheFile, json_encode($status));
    }
    
    private function blockAccess(string $reason): array {
        return [
            'valid' => false,
            'blocked' => true,
            'message' => $reason,
            'checked_at' => time()
        ];
    }
    
    public function isBlocked(): bool {
        $status = $this->check();
        return isset($status['blocked']) && $status['blocked'] === true;
    }
    
    public function enforce(): void {
        if ($this->isBlocked()) {
            $status = $this->check();
            http_response_code(403);
            die($this->getBlockedHtml($status['message'] ?? 'Licencia no válida'));
        }
    }
    
    private function getBlockedHtml(string $message): string {
        return '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Acceso Bloqueado</title>
        <style>body{font-family:Arial,sans-serif;background:#e74c3c;color:#fff;display:flex;
        align-items:center;justify-content:center;min-height:100vh;margin:0}
        .box{text-align:center;padding:40px;max-width:500px}
        h1{font-size:48px;margin-bottom:20px}p{font-size:18px;opacity:0.9}</style></head>
        <body><div class="box"><h1>🔒</h1><h2>Acceso Bloqueado</h2>
        <p>' . htmlspecialchars($message) . '</p>
        <p>Contacte con el administrador para renovar su licencia.</p></div></body></html>';
    }
    
    public function getLimits(): array {
        $status = $this->check();
        return $status['limits'] ?? ['max_users' => 0, 'max_rooms' => 0];
    }
    
    public function getDaysRemaining(): int {
        $status = $this->check();
        return $status['days_remaining'] ?? 0;
    }

}