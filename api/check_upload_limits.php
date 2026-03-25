<?php
/**
 * check_upload_limits.php - Diagnóstico de límites de upload
 */

header('Content-Type: application/json; charset=utf-8');

$limits = [
    'post_max_size' => ini_get('post_max_size'),
    'upload_max_filesize' => ini_get('upload_max_filesize'),
    'memory_limit' => ini_get('memory_limit'),
    'max_execution_time' => ini_get('max_execution_time'),
    'max_input_time' => ini_get('max_input_time'),
];

// Convertir a bytes para mejor comprensión
function toBytes($value) {
    $value = trim($value);
    if (is_numeric($value)) return $value;
    
    $last = strtoupper($value[strlen($value)-1]);
    $value = (int)$value;
    
    switch($last) {
        case 'G': $value *= 1024 * 1024 * 1024; break;
        case 'M': $value *= 1024 * 1024; break;
        case 'K': $value *= 1024; break;
    }
    return $value;
}

$limitsBytes = [];
foreach ($limits as $key => $value) {
    if (in_array($key, ['post_max_size', 'upload_max_filesize', 'memory_limit'])) {
        $limitsBytes[$key] = [
            'string' => $value,
            'bytes' => toBytes($value),
            'mb' => round(toBytes($value) / 1024 / 1024, 2)
        ];
    } else {
        $limitsBytes[$key] = $value;
    }
}

echo json_encode([
    'success' => true,
    'limits' => $limitsBytes,
    'message' => 'Límites actuales del servidor'
]);
?>
