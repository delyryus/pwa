<?php
// Test script for cambiar_estado_habitacion.php

header('Content-Type: application/json');

// Simulate request
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['CONTENT_TYPE'] = 'application/json';

// Create a test JSON payload
$testPayload = json_encode([
    'habitacion' => '101',
    'estado' => 'disponible'
]);

// Create a temporary file to mock php://input
$tempFile = tempnam(sys_get_temp_dir(), 'test_');
file_put_contents($tempFile, $testPayload);

// Mock file_get_contents to read from our temp file
$originalGetContents = 'file_get_contents';
$mockFn = function($path) use ($tempFile, $originalGetContents) {
    if ($path === 'php://input') {
        return file_get_contents($tempFile);
    }
    return $originalGetContents($path);
};

// Test parsing
$input = file_get_contents($tempFile);
$data = json_decode($input, true);

echo "Input received: " . $input . "\n";
echo "Parsed data: " . print_r($data, true) . "\n";
echo "Status OK\n";

// Cleanup
unlink($tempFile);
?>
