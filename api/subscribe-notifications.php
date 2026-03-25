<?php
/**
 * api/subscribe-notifications.php
 * Server-Sent Events (SSE) endpoint para notificaciones en tiempo real
 * El cliente mantiene una conexión HTTP abierta para recibir eventos
 */

// Deshabilitar todo tipo de buffering
@ini_set('zlib.output_compression', 0);
@ini_set('output_buffering', 0);
if (function_exists('apache_setenv')) {
    @apache_setenv('no-gzip', 1);
}

// Headers para SSE
header('Content-Type: text/event-stream; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');
header('Connection: keep-alive');
header('Access-Control-Allow-Origin: *');
header('X-Accel-Buffering: no'); // Para nginx

// Limpiar cualquier buffer anterior
while (@ob_get_level() > 0) {
    @ob_end_clean();
}

$camaristId = isset($_GET['camarista_id']) ? (int)$_GET['camarista_id'] : null;
$dominio = isset($_GET['dominio']) ? $_GET['dominio'] : 'viaggio';

if (!$camaristId) {
    echo "event: error\n";
    echo "data: {\"error\": \"camarista_id requerido\"}\n\n";
    @flush();
    exit;
}

// Archivo de almacenamiento de notificaciones pendientes
$notifDir = __DIR__ . '/../temp/notifications';
if (!is_dir($notifDir)) {
    @mkdir($notifDir, 0755, true);
}

$notifFile = $notifDir . '/camarista_' . $camaristId . '.json';

// Enviar confirmación de conexión INMEDIATAMENTE
echo "event: connected\n";
echo "data: {\"camarista_id\": {$camaristId}, \"dominio\": \"{$dominio}\", \"timestamp\": \"" . date('Y-m-d H:i:s') . "\"}\n\n";
@flush();
@ob_flush();

// Log de conexión
$logLine = "[" . date('Y-m-d H:i:s') . "] Camarista {$camaristId} conectado (SSE)\n";
@file_put_contents(__DIR__ . '/../logs/sse-connections.log', $logLine, FILE_APPEND);

$lastCheck = time();
$maxDuration = 30 * 60; // 30 minutos máximo de conexión

// Mantener conexión abierta y enviar notificaciones
while (true) {
    // Verificar si la notificación está lista
    if (file_exists($notifFile)) {
        $notifications = json_decode(file_get_contents($notifFile), true);
        
        if (is_array($notifications) && !empty($notifications)) {
            // Enviar primera notificación
            $notification = array_shift($notifications);
            
            echo "event: notification\n";
            echo "data: " . json_encode($notification) . "\n\n";
            @flush();
            @ob_flush();
            
            // Actualizar archivo (quitar la notificación enviada)
            if (!empty($notifications)) {
                file_put_contents($notifFile, json_encode($notifications));
            } else {
                @unlink($notifFile);
            }
            
            $logLine = "[" . date('Y-m-d H:i:s') . "] Notificación enviada a camarista {$camaristId}: " . $notification['title'] . "\n";
            @file_put_contents(__DIR__ . '/../logs/sse-notifications.log', $logLine, FILE_APPEND);
        }
    }
    
    // Enviar keepalive ping cada 20 segundos
    if (time() - $lastCheck > 20) {
        echo "event: ping\n";
        echo "data: {\"timestamp\": \"" . date('Y-m-d H:i:s') . "\"}\n\n";
        @flush();
        @ob_flush();
        $lastCheck = time();
    }
    
    // Verificar si la conexión del cliente se cerró
    if (connection_aborted()) {
        break;
    }
    
    // Limitar duración de la conexión (30 minutos)
    if (time() - $lastCheck > $maxDuration) {
        echo "event: timeout\n";
        echo "data: {\"message\": \"Conexión expirada\"}\n\n";
        @flush();
        break;
    }
    
    // Esperar antes de siguiente chequeo
    usleep(500000); // 500ms para no saturar CPU
}

// Log de desconexión
$logLine = "[" . date('Y-m-d H:i:s') . "] Camarista {$camaristId} desconectado (SSE)\n";
@file_put_contents(__DIR__ . '/../logs/sse-connections.log', $logLine, FILE_APPEND);
