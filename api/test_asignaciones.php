<?php
/**
 * test_asignaciones.php - Debug del filtro por camarista
 */
header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__) . '/includes/Database.php';

$db = Database::getInstance();

$fecha = $_GET['fecha'] ?? date('Y-m-d');
$camaristaId = isset($_GET['camarista_id']) ? $_GET['camarista_id'] : null;

echo "DEBUG:\n";
echo "fecha = $fecha\n";
echo "camarista_id = " . var_export($camaristaId, true) . "\n";
echo "isset = " . var_export(isset($_GET['camarista_id']), true) . "\n";
echo "\n";

$query = "SELECT a.id, a.habitacion, a.camarista_id, c.nombre 
          FROM asignaciones a
          LEFT JOIN camaristas c ON a.camarista_id = c.id
          WHERE DATE(a.fecha) = ?";
$params = [$fecha];

if ($camaristaId !== null && $camaristaId !== '') {
    $query .= " AND a.camarista_id = ?";
    $params[] = $camaristaId;
    echo "FILTRO APLICADO: camarista_id = $camaristaId\n";
} else {
    echo "SIN FILTRO DE CAMARISTA\n";
}

echo "\nQUERY: $query\n";
echo "PARAMS: " . json_encode($params) . "\n\n";

$result = $db->fetchAll($query, $params);
echo "RESULTADOS: " . count($result) . "\n\n";
echo json_encode($result, JSON_PRETTY_PRINT);
