<?php
/**
 * Logout API
 */

require_once __DIR__ . '/../includes/Auth.php';

$auth = Auth::getInstance();
$auth->logout();

// Si es AJAX, responder JSON
if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    header('Content-Type: application/json');
    echo json_encode(array('success' => true));
    exit;
}

// Si es peticion normal, redirigir al login
header('Location: ../login.php');
exit;