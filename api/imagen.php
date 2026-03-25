<?php
/**
 * api/imagen.php - Servir imágenes de inspecciones
 */

// Obtener ruta de la imagen
$ruta = isset($_GET['f']) ? $_GET['f'] : '';

if (empty($ruta)) {
    http_response_code(400);
    die('Archivo no especificado');
}

// Construir ruta completa
$rutaCompleta = __DIR__ . '/../' . $ruta;

// Verificar que el archivo existe y está dentro de uploads
if (!file_exists($rutaCompleta) || strpos(realpath($rutaCompleta), realpath(__DIR__ . '/../uploads/')) !== 0) {
    http_response_code(404);
    die('Archivo no encontrado');
}

// Obtener tipo MIME
$extension = strtolower(pathinfo($rutaCompleta, PATHINFO_EXTENSION));
$mimeTypes = [
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'gif' => 'image/gif',
    'webp' => 'image/webp'
];

$mimeType = $mimeTypes[$extension] ?? 'application/octet-stream';

// Enviar headers
header('Content-Type: ' . $mimeType);
header('Content-Length: ' . filesize($rutaCompleta));
header('Cache-Control: public, max-age=86400'); // Cache por 1 día
header('Expires: ' . gmdate('D, d M Y H:i:s', time() + 86400) . ' GMT');

// Enviar archivo
readfile($rutaCompleta);
exit;