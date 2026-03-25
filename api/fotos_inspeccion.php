<?php
/**
 * fotos_inspeccion.php - CRUD de fotos de inspecciones
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/Auth.php';
require_once __DIR__ . '/../includes/Database.php';

$auth = Auth::getInstance();
if (!$auth->isAuthenticated()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'No autenticado']);
    exit;
}

$db = Database::getInstance();
$method = $_SERVER['REQUEST_METHOD'];

// GET - Obtener fotos de una inspección
if ($method === 'GET') {
    $inspeccionId = isset($_GET['inspeccion_id']) ? intval($_GET['inspeccion_id']) : 0;
    
    if (!$inspeccionId) {
        echo json_encode(['success' => false, 'error' => 'ID de inspección requerido']);
        exit;
    }
    
    $fotos = $db->fetchAll(
        "SELECT id, tipo, ruta, nombre_original, tamano, comentario, orden, fecha_subida
         FROM inspeccion_fotos
         WHERE inspeccion_id = ?
         ORDER BY orden, fecha_subida",
        [$inspeccionId]
    );
    
    echo json_encode([
        'success' => true,
        'fotos' => $fotos
    ]);
    exit;
}

// DELETE - Eliminar foto
if ($method === 'POST') {
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);
    
    if (isset($data['_method']) && $data['_method'] === 'DELETE') {
        $fotoId = isset($data['id']) ? intval($data['id']) : 0;
        
        if (!$fotoId) {
            echo json_encode(['success' => false, 'error' => 'ID de foto requerido']);
            exit;
        }
        
        try {
            // Obtener ruta del archivo
            $foto = $db->fetchOne("SELECT ruta FROM inspeccion_fotos WHERE id = ?", [$fotoId]);
            
            if ($foto) {
                // Eliminar archivo físico
                $rutaCompleta = __DIR__ . '/../' . $foto['ruta'];
                if (file_exists($rutaCompleta)) {
                    @unlink($rutaCompleta);
                }
                
                // Eliminar de BD
                $db->execute("DELETE FROM inspeccion_fotos WHERE id = ?", [$fotoId]);
                
                echo json_encode(['success' => true, 'message' => 'Foto eliminada']);
            } else {
                echo json_encode(['success' => false, 'error' => 'Foto no encontrada']);
            }
            
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        
        exit;
    }
    
    // PUT - Actualizar comentario
    if (isset($data['_method']) && $data['_method'] === 'PUT') {
        $fotoId = isset($data['id']) ? intval($data['id']) : 0;
        $comentario = isset($data['comentario']) ? trim($data['comentario']) : '';
        
        if (!$fotoId) {
            echo json_encode(['success' => false, 'error' => 'ID de foto requerido']);
            exit;
        }
        
        try {
            $db->execute(
                "UPDATE inspeccion_fotos SET comentario = ? WHERE id = ?",
                [$comentario, $fotoId]
            );
            
            echo json_encode(['success' => true, 'message' => 'Comentario actualizado']);
            
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        
        exit;
    }
}

http_response_code(405);
echo json_encode(['success' => false, 'error' => 'Método no permitido']);