<?php
/**
 * api/upload_foto_reparacion.php - Subir fotos de reparaciones
 */
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/Auth.php';
require_once __DIR__ . '/../includes/Database.php';

$auth = Auth::getInstance();

if (!$auth->isAuthenticated()) {
    http_response_code(401);
    echo json_encode(array('success' => false, 'error' => 'No autenticado'));
    exit;
}

// Solo técnicos pueden subir
if (!$auth->isMantenimiento()) {
    http_response_code(403);
    echo json_encode(array('success' => false, 'error' => 'Acceso denegado'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(array('success' => false, 'error' => 'Método no permitido'));
    exit;
}

if (!isset($_FILES['foto']) || $_FILES['foto']['error'] !== UPLOAD_ERR_OK) {
    $errorMsg = 'Error al subir archivo';
    if (isset($_FILES['foto']['error'])) {
        $uploadErrors = array(
            UPLOAD_ERR_INI_SIZE => 'El archivo excede el tamaño máximo permitido',
            UPLOAD_ERR_FORM_SIZE => 'El archivo excede el tamaño máximo del formulario',
            UPLOAD_ERR_PARTIAL => 'El archivo se subió parcialmente',
            UPLOAD_ERR_NO_FILE => 'No se seleccionó ningún archivo',
            UPLOAD_ERR_NO_TMP_DIR => 'Falta carpeta temporal',
            UPLOAD_ERR_CANT_WRITE => 'Error al escribir archivo',
            UPLOAD_ERR_EXTENSION => 'Extensión bloqueada'
        );
        $errorMsg = isset($uploadErrors[$_FILES['foto']['error']]) 
            ? $uploadErrors[$_FILES['foto']['error']] 
            : 'Error desconocido';
    }
    echo json_encode(array('success' => false, 'error' => $errorMsg));
    exit;
}

$file = $_FILES['foto'];
$ticketId = isset($_POST['ticket_id']) ? intval($_POST['ticket_id']) : 0;

// Validar tipo de archivo
$allowedTypes = array('image/jpeg', 'image/png', 'image/gif', 'image/webp');
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mimeType = finfo_file($finfo, $file['tmp_name']);
finfo_close($finfo);

if (!in_array($mimeType, $allowedTypes)) {
    echo json_encode(array('success' => false, 'error' => 'Tipo de archivo no permitido. Use JPG, PNG, GIF o WebP.'));
    exit;
}

// Validar tamaño (máximo 10MB)
$maxSize = 10 * 1024 * 1024;
if ($file['size'] > $maxSize) {
    echo json_encode(array('success' => false, 'error' => 'El archivo excede 10MB'));
    exit;
}

// Crear directorio si no existe
$uploadDir = __DIR__ . '/../uploads/reparaciones/';
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0755, true);
}

// Generar nombre único
$extension = pathinfo($file['name'], PATHINFO_EXTENSION);
$filename = 'rep_' . date('Ymd_His') . '_' . uniqid() . '.' . strtolower($extension);
$filepath = $uploadDir . $filename;

// Mover archivo
if (!move_uploaded_file($file['tmp_name'], $filepath)) {
    echo json_encode(array('success' => false, 'error' => 'Error al guardar archivo'));
    exit;
}

// Ruta relativa para guardar en BD
$relativePath = 'uploads/reparaciones/' . $filename;

echo json_encode(array(
    'success' => true,
    'filename' => $filename,
    'path' => $relativePath,
    'url' => $relativePath,
    'size' => $file['size']
));