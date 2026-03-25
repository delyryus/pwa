<?php
/**
 * Script de diagnóstico detallado para fetch_data.php
 */
header('Content-Type: text/plain; charset=utf-8');

echo "=== DIAGNÓSTICO DE FETCH_DATA.PHP ===\n\n";

// Test 1: Incluye básicos
echo "1. PROBANDO INCLUYES...\n";
try {
    require_once __DIR__ . '/../includes/Database.php';
    echo "   ✓ Database.php cargado\n";
} catch (Exception $e) {
    echo "   ✗ Error en Database.php: " . $e->getMessage() . "\n";
    exit;
}

try {
    require_once __DIR__ . '/../includes/Config.php';
    echo "   ✓ Config.php cargado\n";
} catch (Exception $e) {
    echo "   ✗ Error en Config.php: " . $e->getMessage() . "\n";
    exit;
}

echo "\n2. PROBANDO CARPETA LOGS...\n";
$logDir = __DIR__ . '/../logs/';
if (is_dir($logDir)) {
    echo "   ✓ Carpeta logs existe\n";
    $testFile = $logDir . 'test_write_' . time() . '.txt';
    if (@file_put_contents($testFile, 'test')) {
        echo "   ✓ Se puede escribir en logs\n";
        @unlink($testFile);
    } else {
        echo "   ✗ NO se puede escribir en logs - PERMISOS INSUFICIENTES\n";
    }
} else {
    echo "   ✗ Carpeta logs NO existe\n";
}

echo "\n3. PROBANDO INSTANCIAS...\n";
try {
    $db = Database::getInstance();
    echo "   ✓ Database instanciado\n";
} catch (Exception $e) {
    echo "   ✗ Error al instanciar Database: " . $e->getMessage() . "\n";
    exit;
}

try {
    $config = Config::getInstance();
    echo "   ✓ Config instanciado\n";
} catch (Exception $e) {
    echo "   ✗ Error al instanciar Config: " . $e->getMessage() . "\n";
    exit;
}

echo "\n4. PROBANDO OPERA CONFIG...\n";
$operaConfig = $config->getOperaConfig();
if (!$operaConfig) {
    echo "   ✗ NO HAY CONFIGURACIÓN OPERA EN LA BASE DE DATOS\n";
    echo "   Revisa la tabla: canales_opera\n\n";
    
    // Verificar hoteles
    $hoteles = $db->fetchAll("SELECT id, nombre, activo FROM hoteles");
    echo "   Hoteles registrados:\n";
    foreach ($hoteles as $h) {
        echo "     - ID {$h['id']}: {$h['nombre']} (activo: {$h['activo']})\n";
    }
    echo "\n";
    
    // Verificar canales
    $canales = $db->fetchAll("SELECT id, hotel_id, endpoint, activo FROM canales_opera");
    echo "   Canales OPERA registrados:\n";
    if (empty($canales)) {
        echo "     ¡NO HAY CANALES! Debes crear uno en admin\n";
    } else {
        foreach ($canales as $c) {
            echo "     - ID {$c['id']}: Hotel {$c['hotel_id']}, Activo: {$c['activo']}\n";
            echo "       Endpoint: {$c['endpoint']}\n";
        }
    }
    exit;
}

echo "   ✓ Configuración OPERA cargada:\n";
echo "     Endpoint: " . $operaConfig['endpoint'] . "\n";
echo "     Hotel Code: " . $operaConfig['hotel_code'] . "\n";
echo "     Usuario: " . $operaConfig['username'] . "\n";

echo "\n5. PROBANDO CONEXIÓN A OPERA...\n";

// Función de test
function buildFetchHouseKeepingRoomStatusRequest($cfg) {
    $chain = htmlspecialchars($cfg['chain_code'], ENT_XML1);
    $hotel = htmlspecialchars($cfg['hotel_code'], ENT_XML1);
    
    $body = '<FetchHouseKeepingRoomStatusRequest xmlns="http://webservices.micros.com/ows/5.1/HouseKeeping.wsdl">';
    $body .= "<HotelReference chainCode=\"{$chain}\" hotelCode=\"{$hotel}\" />";
    $body .= '<Criteria/>';
    $body .= '</FetchHouseKeepingRoomStatusRequest>';
    
    return $body;
}

function guidv4() {
    $data = random_bytes(16);
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
    return vsprintf('%02x%02x%02x%02x-%02x%02x-%02x%02x-%02x%02x-%02x%02x%02x%02x%02x%02x', str_split(bin2hex($data), 2));
}

try {
    $bodyXml = buildFetchHouseKeepingRoomStatusRequest($operaConfig);
    echo "   ✓ XML Request generado\n";
    
    $endpoint = $operaConfig['endpoint'];
    $soapAction = rtrim($operaConfig['soap_action_base'], '#') . '#FetchHouseKeepingRoomStatus';
    $messageId = "urn:uuid:" . guidv4();
    date_default_timezone_set('America/Mexico_City');
    $timestamp = date("Y-m-d\TH:i:s") . "-06:00";
    $transactionID = guidv4();
    
    $ogHeader = <<<XML
<OGHeader xmlns="http://webservices.micros.com/og/4.3/Core/" 
    transactionID="{$transactionID}" 
    timeStamp="{$timestamp}" 
    primaryLangID="EN" 
    terminalID="{$operaConfig['terminal_id']}">
    <Origin systemType="{$operaConfig['system_type']}" />
    <Destination systemType="{$operaConfig['destination_system']}" />
    <Authentication>
        <UserCredentials>
            <UserName>{$operaConfig['username']}</UserName>
            <UserPassword>{$operaConfig['password']}</UserPassword>
            <Domain>{$operaConfig['domain']}</Domain>
        </UserCredentials>
    </Authentication>
</OGHeader>
XML;
    
    $envelope = '<?xml version="1.0" encoding="UTF-8"?>'
        . '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/" xmlns:wsa="http://schemas.xmlsoap.org/ws/2004/08/addressing">'
        . '<soap:Header>'
        . '<wsa:Action>' . htmlspecialchars($soapAction, ENT_XML1) . '</wsa:Action>'
        . '<wsa:MessageID>' . $messageId . '</wsa:MessageID>'
        . '<wsa:To>' . htmlspecialchars($endpoint, ENT_XML1) . '</wsa:To>'
        . $ogHeader
        . '</soap:Header>'
        . '<soap:Body>'
        . $bodyXml
        . '</soap:Body>'
        . '</soap:Envelope>';
    
    echo "   ✓ SOAP Envelope creado (" . strlen($envelope) . " bytes)\n";
    
    // Test conexión con CURL
    echo "   Conectando a: " . $endpoint . "\n";
    
    $ch = curl_init($endpoint);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $envelope);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Content-Type: text/xml; charset=utf-8",
        "SOAPAction: \"{$soapAction}\"",
        "Accept: text/xml"
    ]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    
    echo "   HTTP Code: $httpCode\n";
    
    if ($error) {
        echo "   ✗ Error CURL: $error\n";
    } else {
        echo "   ✓ Respuesta recibida (" . strlen($response) . " bytes)\n";
        
        if ($httpCode === 200) {
            echo "   ✓ Status 200 OK\n";
            
            // Intentar parsear XML
            libxml_use_internal_errors(true);
            $dom = new DOMDocument();
            if (@$dom->loadXML($response)) {
                echo "   ✓ XML válido\n";
                
                // Buscar habitaciones
                $xp = new DOMXPath($dom);
                $nodes = $xp->query("//*[local-name()='HKRoomStatus' or local-name()='HouseKeepingRoomStatus']");
                echo "   ✓ Habitaciones encontradas: " . $nodes->length . "\n";
                
                if ($nodes->length > 0) {
                    echo "\n   ÉXITO: fetch_data.php debería funcionar correctamente\n";
                } else {
                    echo "\n   ⚠ No se encontraron habitaciones en la respuesta\n";
                    echo "   Primeros 500 chars de respuesta:\n";
                    echo "   " . substr($response, 0, 500) . "\n";
                }
            } else {
                echo "   ✗ XML inválido\n";
                $errors = libxml_get_errors();
                foreach ($errors as $err) {
                    echo "     Error: " . trim($err->message) . "\n";
                }
                echo "\n   Primeros 500 chars:\n";
                echo "   " . substr($response, 0, 500) . "\n";
            }
        } else {
            echo "   ✗ Status HTTP $httpCode (esperaba 200)\n";
            echo "   Respuesta:\n";
            echo "   " . substr($response, 0, 500) . "\n";
        }
    }
    
} catch (Exception $e) {
    echo "   ✗ Excepción: " . $e->getMessage() . "\n";
}

echo "\n=== FIN DEL DIAGNÓSTICO ===\n";
?>
