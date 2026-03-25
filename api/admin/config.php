<?php
/**
 * API para configuracion del sistema
 */

header("Content-Type: application/json; charset=utf-8");

require_once __DIR__ . '/../../includes/Auth.php';
require_once __DIR__ . '/../../includes/Database.php';

$auth = Auth::getInstance();

if (!$auth->isAuthenticated() || !$auth->isAdmin()) {
    http_response_code(403);
    echo json_encode(array('success' => false, 'error' => 'Sin permisos'));
    exit;
}

$db = Database::getInstance();
$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        
        foreach ($input as $clave => $valor) {
            // Determinar tipo
            $tipo = 'string';
            if (in_array($clave, array('session_timeout', 'items_por_pagina'))) {
                $tipo = 'int';
            } elseif (in_array($clave, array('log_enabled', 'debug_mode'))) {
                $tipo = 'bool';
            }
            
            // Verificar si existe
            $existing = $db->fetchOne("SELECT id FROM configuracion WHERE clave = ? AND hotel_id IS NULL", array($clave));
            
            if ($existing) {
                $db->update('configuracion', array('valor' => $valor, 'tipo' => $tipo), 'id = ?', array($existing['id']));
            } else {
                $db->insert('configuracion', array('clave' => $clave, 'valor' => $valor, 'tipo' => $tipo));
            }
        }
        
        echo json_encode(array('success' => true, 'message' => 'Configuracion guardada'));
    } else {
        http_response_code(405);
        echo json_encode(array('success' => false, 'error' => 'Metodo no permitido'));
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(array('success' => false, 'error' => $e->getMessage()));
}