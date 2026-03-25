<?php
/**
 * api/upload_foto_limpieza.php - Subir fotos de limpieza
 */
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

// Headers CORS para PWA
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json; charset=utf-8');

// Manejar preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once dirname(__DIR__) . '/includes/Auth.php';

$auth = Auth::getInstance();
if (!$auth->isAuthenticated()) {
    http_response_code(401);
    echo json_encode(array('success' => false, 'error' => 'No autenticado'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(array('success' => false, 'error' => 'Método no permitido'));
    exit;
}

if (!isset($_FILES['foto']) || $_FILES['foto']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(array('success' => false, 'error' => 'No se recibió archivo'));
    exit;
}

$file = $_FILES['foto'];
$maxSize = 10 * 1024 * 1024;

if ($file['size'] > $maxSize) {
    echo json_encode(array('success' => false, 'error' => 'Archivo demasiado grande (máx 10MB)'));
    exit;
}

$allowedTypes = array('image/jpeg', 'image/png', 'image/gif', 'image/webp');
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mimeType = finfo_file($finfo, $file['tmp_name']);
finfo_close($finfo);

if (!in_array($mimeType, $allowedTypes)) {
    echo json_encode(array('success' => false, 'error' => 'Tipo de archivo no permitido'));
    exit;
}

$extensions = array('image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp');
$ext = $extensions[$mimeType];

$uploadDir = dirname(__DIR__) . '/uploads/limpieza/';
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0755, true);
}

$filename = 'lim_' . date('Ymd_His') . '_' . uniqid() . '.' . $ext;
$filepath = $uploadDir . $filename;

if (move_uploaded_file($file['tmp_name'], $filepath)) {
    echo json_encode(array(
        'success' => true,
        'path' => 'uploads/limpieza/' . $filename,
        'filename' => $filename
    ));
} else {
    echo json_encode(array('success' => false, 'error' => 'Error al guardar archivo'));
}