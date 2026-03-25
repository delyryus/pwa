<?php
header('Content-Type: application/json; charset=utf-8');

$logDir = __DIR__ . '/../logs/';

if (!is_dir($logDir)) {
    echo json_encode(['success' => false, 'message' => 'Carpeta logs no existe']);
    exit;
}

$files = [
    'last_response.xml',
    'fetch_error.log',
    'fetch_success.log',
    'xml_error.log',
    'parse_debug.json',
    'request_body.xml',
    'last_response_fail.xml',
    'xml_error.log'
];

$deleted = 0;
foreach ($files as $file) {
    $path = $logDir . $file;
    if (file_exists($path)) {
        @unlink($path);
        $deleted++;
    }
}

echo json_encode([
    'success' => true,
    'message' => "Se eliminaron $deleted archivos de log"
]);
?>
