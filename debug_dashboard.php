<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Debug Dashboard</title>
<style>
body{font-family:monospace;padding:20px;background:#1a1a1a;color:#0f0;}
.section{background:#000;padding:15px;margin:10px 0;border:1px solid #0f0;border-radius:5px;}
h3{color:#0ff;margin:0 0 10px;}
pre{white-space:pre-wrap;word-wrap:break-word;}
.error{color:#f00;}
.ok{color:#0f0;}
</style>
</head>
<body>
<h1>🔍 Dashboard Debug</h1>

<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

function safe_fetch_api($url) {
    $ctx = stream_context_create(['http' => ['timeout' => 5]]);
    $resp = @file_get_contents($url, false, $ctx);
    if ($resp !== false) return $resp;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 6);
        $out = curl_exec($ch);
        curl_close($ch);
        return $out;
    }
    return false;
}

echo '<div class="section">';
echo '<h3>1. API URL</h3>';
$apiUrl = 'http://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['SCRIPT_NAME']) . '/api/fetch_data.php';
echo '<pre>' . htmlspecialchars($apiUrl) . '</pre>';
echo '</div>';

echo '<div class="section">';
echo '<h3>2. Llamar API</h3>';
$raw = safe_fetch_api($apiUrl);
if ($raw === false) {
    echo '<p class="error">✗ Error llamando API</p>';
    echo '<p>Intentando leer directo...</p>';
    $raw = @file_get_contents(__DIR__ . '/api/fetch_data.php');
}
echo $raw !== false ? '<p class="ok">✓ Respuesta obtenida (' . strlen($raw) . ' bytes)</p>' : '<p class="error">✗ No se obtuvo respuesta</p>';
echo '</div>';

if ($raw !== false) {
    echo '<div class="section">';
    echo '<h3>3. Respuesta RAW (primeros 2000 chars)</h3>';
    echo '<pre>' . htmlspecialchars(substr($raw, 0, 2000)) . '</pre>';
    echo '</div>';
    
    echo '<div class="section">';
    echo '<h3>4. Parsear JSON</h3>';
    $json = @json_decode($raw, true);
    if ($json === null) {
        echo '<p class="error">✗ No es JSON válido. Error: ' . json_last_error_msg() . '</p>';
    } else {
        echo '<p class="ok">✓ JSON válido</p>';
        echo '<pre>' . print_r($json, true) . '</pre>';
        
        if (isset($json['rooms'])) {
            echo '<p class="ok">✓ Contiene array "rooms" con ' . count($json['rooms']) . ' habitaciones</p>';
            
            if (!empty($json['rooms'])) {
                echo '<h4>Primera habitación:</h4>';
                echo '<pre>' . print_r($json['rooms'][0], true) . '</pre>';
            } else {
                echo '<p class="error">✗ Array "rooms" está vacío</p>';
            }
        } else {
            echo '<p class="error">✗ No contiene array "rooms"</p>';
        }
    }
    echo '</div>';
}

echo '<div class="section">';
echo '<h3>5. Verificar logs</h3>';
$logDir = __DIR__ . '/logs/';
$files = [
    'last_response.xml' => 'Última respuesta OPERA',
    'last_response_fail.xml' => 'Última respuesta fallida',
    'parse_debug.json' => 'Debug parsing',
    'xml_error.log' => 'Errores XML'
];

foreach ($files as $file => $desc) {
    $path = $logDir . $file;
    if (file_exists($path)) {
        $size = filesize($path);
        echo '<p class="ok">✓ ' . $desc . ' (' . $file . '): ' . $size . ' bytes</p>';
        if ($size > 0 && $size < 5000) {
            echo '<details><summary>Ver contenido</summary><pre>' . htmlspecialchars(file_get_contents($path)) . '</pre></details>';
        }
    } else {
        echo '<p class="error">✗ ' . $desc . ' no existe</p>';
    }
}
echo '</div>';

echo '<div class="section">';
echo '<h3>6. Test SOAP directo</h3>';
$soapClient = __DIR__ . '/ops/soap_client.php';
if (file_exists($soapClient)) {
    echo '<p class="ok">✓ soap_client.php existe</p>';
    require_once $soapClient;
    
    if (function_exists('sendSoapRequestOpera')) {
        echo '<p class="ok">✓ Función sendSoapRequestOpera disponible</p>';
        echo '<p>Llamando OPERA...</p>';
        $resp = sendSoapRequestOpera('FetchHouseKeepingRoomStatus');
        echo '<pre>' . print_r($resp, true) . '</pre>';
    } else {
        echo '<p class="error">✗ Función sendSoapRequestOpera no encontrada</p>';
    }
} else {
    echo '<p class="error">✗ soap_client.php no encontrado</p>';
}
echo '</div>';
?>

</body>
</html>