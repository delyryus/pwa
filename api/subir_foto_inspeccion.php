<?php
/**
 * subir_foto_inspeccion.php - Upload de fotos para inspecciones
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

require_once __DIR__ . '/../includes/Auth.php';
require_once __DIR__ . '/../includes/Database.php';

$auth = Auth::getInstance();
if (!$auth->isAuthenticated()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'No autenticado']);
    exit;
}

$db = Database::getInstance();

// Verificar que sea POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

try {
    // DEBUG: Registrar lo que recibimos
    error_log('DEBUG subir_foto_inspeccion.php - POST: ' . json_encode($_POST));
    error_log('DEBUG subir_foto_inspeccion.php - FILES: ' . json_encode(array_keys($_FILES)));
    if (isset($_FILES['foto'])) {
        error_log('DEBUG subir_foto_inspeccion.php - FILE error code: ' . $_FILES['foto']['error']);
        error_log('DEBUG subir_foto_inspeccion.php - FILE size: ' . $_FILES['foto']['size']);
        error_log('DEBUG subir_foto_inspeccion.php - FILE type: ' . $_FILES['foto']['type']);
        error_log('DEBUG subir_foto_inspeccion.php - FILE name: ' . $_FILES['foto']['name']);
    }
    
    $inspeccionId = isset($_POST['inspeccion_id']) ? intval($_POST['inspeccion_id']) : 0;
    $tipo = isset($_POST['tipo']) ? $_POST['tipo'] : 'evidencia';
    $comentario = isset($_POST['comentario']) ? trim($_POST['comentario']) : '';
    $orden = isset($_POST['orden']) ? intval($_POST['orden']) : 1;
    
    if (!$inspeccionId) {
        throw new Exception('ID de inspección requerido');
    }
    
    // Verificar que existe la inspección
    $inspeccion = $db->fetchOne("SELECT id FROM inspecciones_calidad WHERE id = ?", [$inspeccionId]);
    if (!$inspeccion) {
        throw new Exception('Inspección no encontrada');
    }
    
    // Verificar límite de 5 fotos
    $countFotos = $db->fetchOne("SELECT COUNT(*) as total FROM inspeccion_fotos WHERE inspeccion_id = ?", [$inspeccionId]);
    if ($countFotos && $countFotos['total'] >= 5) {
        throw new Exception('Máximo 5 fotos por inspección');
    }
    
    // Verificar que se subió archivo
    if (!isset($_FILES['foto'])) {
        throw new Exception('No se recibió archivo');
    }
    
    // Detallar error de upload si existe
    if ($_FILES['foto']['error'] !== UPLOAD_ERR_OK) {
        $errorMessages = [
            UPLOAD_ERR_INI_SIZE => 'El archivo supera el tamaño máximo permitido por el servidor (php.ini)',
            UPLOAD_ERR_FORM_SIZE => 'El archivo supera el tamaño máximo permitido en el formulario',
            UPLOAD_ERR_PARTIAL => 'El archivo se subió parcialmente',
            UPLOAD_ERR_NO_FILE => 'No se subió ningún archivo',
            UPLOAD_ERR_NO_TMP_DIR => 'No hay directorio temporal',
            UPLOAD_ERR_CANT_WRITE => 'No se puede escribir en el directorio temporal'
        ];
        $errorCode = $_FILES['foto']['error'];
        $errorMsg = $errorMessages[$errorCode] ?? "Error desconocido ($errorCode)";
        throw new Exception('Error al subir archivo: ' . $errorMsg);
    }
    
    $file = $_FILES['foto'];
    
    // Validar tipo de archivo usando mime_content_type o extensión
    $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
    
    // Intentar detectar MIME type
    $mimeType = '';
    if (function_exists('mime_content_type')) {
        $mimeType = mime_content_type($file['tmp_name']);
    } elseif (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
    } else {
        // Fallback: usar extensión
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $extensionToMime = [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp'
        ];
        $mimeType = $extensionToMime[$extension] ?? '';
    }
    
    if (!in_array($mimeType, $allowedTypes)) {
        throw new Exception('Tipo de archivo no permitido. Solo imágenes JPG, PNG, GIF o WEBP');
    }
    
    // Validar tamaño (máximo 2MB - límite del servidor)
    if ($file['size'] > 2 * 1024 * 1024) {
        throw new Exception('El archivo es demasiado grande. Máximo 2MB (límite del servidor)');
    }
    
    // Crear directorio si no existe
    $uploadDir = __DIR__ . '/../uploads/inspecciones/';
    if (!is_dir($uploadDir)) {
        if (!@mkdir($uploadDir, 0755, true)) {
            throw new Exception('No se pudo crear directorio de uploads');
        }
    }
    
    // Generar nombre único
    $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
    $nombreArchivo = 'insp_' . $inspeccionId . '_' . time() . '_' . mt_rand(1000, 9999) . '.' . $extension;
    $rutaCompleta = $uploadDir . $nombreArchivo;
    $rutaRelativa = 'uploads/inspecciones/' . $nombreArchivo;
    
    // Comprimir y guardar imagen (o copiar directo si GD no disponible)
    $comprimido = comprimirImagen($file['tmp_name'], $rutaCompleta, $mimeType);
    
    if (!$comprimido) {
        // Si falla compresión, copiar archivo original
        if (!move_uploaded_file($file['tmp_name'], $rutaCompleta)) {
            throw new Exception('Error al guardar imagen');
        }
    }
    
    // Guardar en base de datos
    $db->execute(
        "INSERT INTO inspeccion_fotos (inspeccion_id, tipo, ruta, nombre_original, tamano, comentario, orden, fecha_subida)
         VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
        [$inspeccionId, $tipo, $rutaRelativa, $file['name'], filesize($rutaCompleta), $comentario, $orden]
    );
    
    // Obtener ID insertado (compatible con diferentes implementaciones)
    $fotoId = null;
    if (method_exists($db, 'lastInsertId')) {
        $fotoId = $db->lastInsertId();
    } elseif (method_exists($db, 'getLastInsertId')) {
        $fotoId = $db->getLastInsertId();
    } elseif (method_exists($db, 'insertId')) {
        $fotoId = $db->insertId();
    } else {
        // Fallback: obtener por query
        $result = $db->fetchOne("SELECT LAST_INSERT_ID() as id");
        $fotoId = $result ? $result['id'] : null;
    }
    
    echo json_encode([
        'success' => true,
        'foto' => [
            'id' => $fotoId,
            'ruta' => $rutaRelativa,
            'nombre' => $nombreArchivo,
            'tipo' => $tipo,
            'comentario' => $comentario,
            'orden' => $orden
        ]
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}

/**
 * Comprimir imagen manteniendo calidad aceptable
 */
function comprimirImagen($origen, $destino, $mimeType) {
    // Verificar si GD está disponible
    if (!extension_loaded('gd')) {
        return false; // Fallback a copiar original
    }
    
    // Cargar imagen según tipo
    switch ($mimeType) {
        case 'image/jpeg':
        case 'image/jpg':
            $imagen = @imagecreatefromjpeg($origen);
            break;
        case 'image/png':
            $imagen = @imagecreatefrompng($origen);
            break;
        case 'image/gif':
            $imagen = @imagecreatefromgif($origen);
            break;
        case 'image/webp':
            $imagen = @imagecreatefromwebp($origen);
            break;
        default:
            return false;
    }
    
    if (!$imagen) {
        return false;
    }
    
    // Obtener dimensiones
    $anchoOriginal = imagesx($imagen);
    $altoOriginal = imagesy($imagen);
    
    // Redimensionar si es muy grande (máximo 1920px en el lado más largo)
    $maxDimension = 1920;
    
    if ($anchoOriginal > $maxDimension || $altoOriginal > $maxDimension) {
        if ($anchoOriginal > $altoOriginal) {
            $nuevoAncho = $maxDimension;
            $nuevoAlto = intval(($altoOriginal / $anchoOriginal) * $maxDimension);
        } else {
            $nuevoAlto = $maxDimension;
            $nuevoAncho = intval(($anchoOriginal / $altoOriginal) * $maxDimension);
        }
        
        $imagenRedimensionada = imagecreatetruecolor($nuevoAncho, $nuevoAlto);
        
        // Preservar transparencia para PNG
        if ($mimeType === 'image/png') {
            imagealphablending($imagenRedimensionada, false);
            imagesavealpha($imagenRedimensionada, true);
        }
        
        imagecopyresampled($imagenRedimensionada, $imagen, 0, 0, 0, 0, $nuevoAncho, $nuevoAlto, $anchoOriginal, $altoOriginal);
        imagedestroy($imagen);
        $imagen = $imagenRedimensionada;
    }
    
    // Guardar con compresión
    $result = false;
    switch ($mimeType) {
        case 'image/jpeg':
        case 'image/jpg':
            $result = imagejpeg($imagen, $destino, 85); // Calidad 85%
            break;
        case 'image/png':
            $result = imagepng($imagen, $destino, 8); // Compresión nivel 8
            break;
        case 'image/gif':
            $result = imagegif($imagen, $destino);
            break;
        case 'image/webp':
            $result = imagewebp($imagen, $destino, 85);
            break;
    }
    
    imagedestroy($imagen);
    return $result;
}