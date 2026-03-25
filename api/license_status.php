<?php
/**
 * api/license_status.php
 * Endpoint para obtener estado de licencia desde temp/license_cache.json
 */

header('Content-Type: application/json; charset=utf-8');

try {
    require_once __DIR__ . '/../includes/Auth.php';
    require_once __DIR__ . '/../includes/Config.php';
    require_once __DIR__ . '/../includes/Database.php';
    require_once __DIR__ . '/../includes/LicenseValidator.php';

    $auth = Auth::getInstance();
    
    if (!$auth->isAuthenticated()) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'No autenticado']);
        exit;
    }

    if (!$auth->isAdmin() && !$auth->isSupervisor()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Acceso denegado']);
        exit;
    }

    $db = Database::getInstance();

    // Leer licencia desde temp/license_cache.json
    $licenseJsonPath = __DIR__ . '/../temp/license_cache.json';
    
    if (!file_exists($licenseJsonPath)) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Archivo de licencia no configurado']);
        exit;
    }

    $licenseRawData = @json_decode(file_get_contents($licenseJsonPath), true);
    
    if (!$licenseRawData || !isset($licenseRawData['valid'])) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Licencia inválida']);
        exit;
    }

    // Crear validador para obtener el resumen
    $licenseValidator = new LicenseValidator('', '', $db);

    // Obtener configuración Opera
    $operaConfig = $db->fetchOne("SELECT * FROM canales_opera WHERE activo = 1 LIMIT 1");

    // Obtener resumen de uso
    $summary = $licenseValidator->getUsageSummary($operaConfig);
    
    // Guardar en caché para fetch_data.php
    try {
        $cacheDir = __DIR__ . '/../cache';
        if (!is_dir($cacheDir)) @mkdir($cacheDir, 0777, true);
        
        $cacheData = [
            'success' => true,
            'data' => $summary,
            'timestamp' => date('Y-m-d H:i:s')
        ];
        
        @file_put_contents(
            $cacheDir . '/license_status.json',
            json_encode($cacheData, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
    } catch (Exception $cacheEx) {
        // Ignorar errores de caché
    }

    echo json_encode([
        'success' => true,
        'data' => $summary,
        'timestamp' => date('Y-m-d H:i:s')
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error: ' . $e->getMessage()]);
}
?>
