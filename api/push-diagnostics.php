<?php
/**
 * api/push-diagnostics.php
 * Diagnóstico del sistema de notificaciones push
 * Solo accesible para administradores
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/Auth.php';
require_once __DIR__ . '/../includes/Database.php';

$auth = Auth::getInstance();
$db = Database::getInstance();

$diagnostics = [
    'timestamp' => date('Y-m-d H:i:s'),
    'authenticated' => $auth->isAuthenticated(),
    'user' => null,
    'tables' => [],
    'vapid_key' => null,
    'push_subscriptions' => [],
    'push_notifications' => []
];

if (!$auth->isAuthenticated()) {
    http_response_code(401);
    $diagnostics['error'] = 'Not authenticated';
    echo json_encode($diagnostics);
    exit;
}

if (!$auth->isAdmin()) {
    http_response_code(403);
    $diagnostics['error'] = 'Admin access required';
    echo json_encode($diagnostics);
    exit;
}

$user = $auth->getUser();
$diagnostics['user'] = [
    'id' => $user['id'],
    'nombre' => $user['nombre'] ?? $user['email'] ?? 'Unknown'
];

// Verificar tabla push_subscriptions
try {
    $count = $db->fetchColumn("SELECT COUNT(*) FROM push_subscriptions");
    $diagnostics['tables']['push_subscriptions'] = [
        'exists' => true,
        'count' => (int)$count,
        'sample' => $db->fetchOne("SELECT id, user_id, endpoint, created_at FROM push_subscriptions LIMIT 1")
    ];
} catch (Exception $e) {
    $diagnostics['tables']['push_subscriptions'] = [
        'exists' => false,
        'error' => $e->getMessage()
    ];
}

// Verificar tabla push_notifications
try {
    $count = $db->fetchColumn("SELECT COUNT(*) FROM push_notifications");
    $diagnostics['tables']['push_notifications'] = [
        'exists' => true,
        'count' => (int)$count,
        'recent' => $db->fetchAll("SELECT id, user_id, title, leida, created_at FROM push_notifications ORDER BY created_at DESC LIMIT 3")
    ];
} catch (Exception $e) {
    $diagnostics['tables']['push_notifications'] = [
        'exists' => false,
        'error' => $e->getMessage()
    ];
}

// Verificar clave VAPID
try {
    $vapidKey = $db->fetchColumn("SELECT valor FROM pwa_config WHERE clave = 'vapid_public_key'");
    $diagnostics['vapid_key'] = [
        'configured' => !empty($vapidKey),
        'preview' => $vapidKey ? substr($vapidKey, 0, 20) . '...' : 'NOT CONFIGURED'
    ];
} catch (Exception $e) {
    $diagnostics['vapid_key'] = [
        'configured' => false,
        'error' => 'pwa_config table not found'
    ];
}

// Contar suscripciones por usuario
try {
    $subscriptions = $db->fetchAll("
        SELECT user_id, COUNT(*) as count 
        FROM push_subscriptions 
        GROUP BY user_id 
        ORDER BY count DESC 
        LIMIT 10
    ");
    $diagnostics['top_users_subscribed'] = $subscriptions;
} catch (Exception $e) {
    $diagnostics['top_users_subscribed'] = [];
}

// Verificar logs
$logFile = __DIR__ . '/../logs/push_errors.log';
if (file_exists($logFile)) {
    $diagnostics['logs'] = [
        'file_exists' => true,
        'size_kb' => round(filesize($logFile) / 1024, 2),
        'last_lines' => array_slice(array_filter(file($logFile)), -5)
    ];
} else {
    $diagnostics['logs'] = [
        'file_exists' => false,
        'path' => $logFile
    ];
}

http_response_code(200);
echo json_encode($diagnostics, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
?>
