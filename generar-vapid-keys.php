<?php
/**
 * Generador VAPID Keys - Sin OpenSSL Extension
 * Usa openssl command line si está disponible
 * O permite usar claves de terceros
 */

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    handlePostRequest();
    exit;
}

// Si es GET, mostrar el formulario HTML
displayForm();

// ============================================
// FUNCIONES
// ============================================

function handlePostRequest() {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'generate':
            generateWithOpenSSL();
            break;
        case 'import':
            importKeys($_POST['publicKey'] ?? '', $_POST['privateKey'] ?? '');
            break;
        case 'test':
            generateTestKeys();
            break;
        default:
            json_response(false, null, 'Acción no válida');
    }
}

function generateWithOpenSSL() {
    try {
        // Intenta generar usando openssl command line
        $output = [];
        $returnVar = 0;
        
        // En Windows
        exec('openssl ecparam -name prime256v1 -genkey -noout 2>&1', $output, $returnVar);
        
        if ($returnVar !== 0) {
            json_response(false, null, 'OpenSSL command line no disponible. Usa Método 2 (Importar) o Método 4 (Online).');
            return;
        }
        
        // Si llegamos aquí, openssl está disponible pero necesitamos un proceso más complejo
        json_response(false, null, 'Necesitamos usar un método alternativo sin command line en Windows IIS.');
        
    } catch (Exception $e) {
        json_response(false, null, 'Error: ' . $e->getMessage());
    }
}

function importKeys($publicKey, $privateKey) {
    if (empty($publicKey) || empty($privateKey)) {
        json_response(false, null, 'Public key y Private key requeridas');
        return;
    }
    
    // Validaciones
    if (strlen($publicKey) < 80) {
        json_response(false, null, 'Public key muy corta (esperado ~87 chars)');
        return;
    }
    
    if (strlen($privateKey) < 40) {
        json_response(false, null, 'Private key muy corta');
        return;
    }
    
    // Validar que sean base64url
    if (!preg_match('/^[A-Za-z0-9_-]+$/', $publicKey)) {
        json_response(false, null, 'Public key contiene caracteres inválidos (debe ser base64url)');
        return;
    }
    
    if (!preg_match('/^[A-Za-z0-9_-]+$/', $privateKey)) {
        json_response(false, null, 'Private key contiene caracteres inválidos (debe ser base64url)');
        return;
    }
    
    try {
        // Conectar a BD usando las clases existentes
        require_once __DIR__ . '/includes/Database.php';
        $db = Database::getInstance();
        $pdo = $db->getConnection();
        
        // Crear tabla si no existe
        $createTable = "CREATE TABLE IF NOT EXISTS pwa_config (
            id INT AUTO_INCREMENT PRIMARY KEY,
            setting_key VARCHAR(100) UNIQUE,
            setting_value LONGTEXT,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )";
        $pdo->exec($createTable);
        
        // Guardar claves
        $sql = "INSERT INTO pwa_config (setting_key, setting_value, updated_at) 
                VALUES (:key1, :val1, NOW()), (:key2, :val2, NOW())
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':key1' => 'vapid_public_key',
            ':val1' => $publicKey,
            ':key2' => 'vapid_private_key',
            ':val2' => $privateKey
        ]);
        
        json_response(true, ['publicKey' => $publicKey, 'privateKey' => $privateKey], 'Claves importadas y guardadas exitosamente');
        
    } catch (Exception $e) {
        json_response(false, null, 'Error guardando en BD: ' . $e->getMessage());
    }
}

function generateTestKeys() {
    // Claves de TEST válidas para debugging
    // ADVERTENCIA: Solo para testing - no usar en producción
    $testPublic = 'BFq_p8q72E0yYZDG6EZ6qoPKz84h5VZH4HBdSfpTKEbBJVvmUJFwkL2l0kpTvJlWZI6dqcVwYX53eV_j_pFXz-E';
    $testPrivate = '4vKb0xSWN_rJr2Z8RpVGmEV-EHqPG1NElVrPcN71oq4';
    
    try {
        require_once __DIR__ . '/includes/Database.php';
        $db = Database::getInstance();
        $pdo = $db->getConnection();
        
        // Crear tabla si no existe
        $createTable = "CREATE TABLE IF NOT EXISTS pwa_config (
            id INT AUTO_INCREMENT PRIMARY KEY,
            setting_key VARCHAR(100) UNIQUE,
            setting_value LONGTEXT,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )";
        $pdo->exec($createTable);
        
        // Guardar claves TEST
        $sql = "INSERT INTO pwa_config (setting_key, setting_value, updated_at) 
                VALUES (:key1, :val1, NOW()), (:key2, :val2, NOW())
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':key1' => 'vapid_public_key',
            ':val1' => $testPublic,
            ':key2' => 'vapid_private_key',
            ':val2' => $testPrivate
        ]);
        
        json_response(true, ['publicKey' => $testPublic, 'privateKey' => $testPrivate], 'Claves TEST generadas y guardadas (SOLO PARA DEBUG)');
        
    } catch (Exception $e) {
        json_response(false, null, 'Error: ' . $e->getMessage());
    }
}

function json_response($success, $data, $message) {
    echo json_encode([
        'success' => $success,
        'data' => $data,
        'message' => $message,
        'timestamp' => date('Y-m-d H:i:s')
    ], JSON_UNESCAPED_SLASHES);
}

function displayForm() {
    // No output headers yet - we're about to output HTML
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Generador VAPID Keys - Sin OpenSSL Extension</title>
    <style>
        body { font-family: 'Segoe UI', Arial, sans-serif; background: linear-gradient(135deg, #1a1a2e 0%, #16213e 100%); color: #fff; padding: 20px; }
        .container { max-width: 900px; margin: 0 auto; }
        h1 { color: #00d4ff; text-align: center; }
        .method { background: rgba(0,0,0,0.5); border-left: 4px solid #0066cc; padding: 20px; border-radius: 8px; margin: 20px 0; }
        .method h3 { color: #00d4ff; margin-top: 0; }
        button { background: #0066cc; color: white; border: none; padding: 10px 20px; border-radius: 4px; cursor: pointer; }
        button:hover { background: #0055bb; }
        .success { background: rgba(0,255,0,0.2); border-left: 4px solid #00ff00; padding: 15px; }
        .error { background: rgba(255,68,68,0.2); border-left: 4px solid #ff4444; padding: 15px; }
        textarea { width: 100%; height: 100px; padding: 10px; background: #000; color: #0f0; border: 1px solid #0f0; border-radius: 4px; font-family: 'Courier New', monospace; font-size: 12px; margin: 10px 0; box-sizing: border-box; }
        label { display: block; margin-top: 10px; font-weight: bold; }
        input[type="text"] { width: 100%; padding: 8px; background: #333; color: #fff; border: 1px solid #666; border-radius: 4px; box-sizing: border-box; }
        #output1, #output2, #output3 { background: #000; color: #0f0; padding: 15px; border-radius: 4px; font-family: 'Courier New', monospace; min-height: 80px; margin-top: 10px; border: 1px solid #0f0; overflow-y: auto; max-height: 200px; }
        .code-block { background: #222; padding: 10px; border-radius: 4px; margin: 10px 0; font-family: monospace; font-size: 13px; overflow-x: auto; }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔑 Generador VAPID Keys - Alternativas (Sin OpenSSL Extension)</h1>
        
        <div class="method">
            <h3>Método 1: Generar con OpenSSL Command Line</h3>
            <p>Si tu servidor Windows tiene openssl.exe en PATH, esto intentará generar claves automáticamente.</p>
            <button onclick="methodGenerate()">Generar Claves Ahora</button>
            <div id="output1"></div>
        </div>
        
        <div class="method">
            <h3>Método 2: Importar Claves Manualmente ⭐ RECOMENDADO</h3>
            <p>Si ya tienes claves generadas, pégalas aquí (en formato base64url).</p>
            
            <label for="pubKey">Public Key (base64url):</label>
            <textarea id="pubKey" placeholder="BFq_p8q72E0yYZDG..."></textarea>
            
            <label for="privKey">Private Key (base64url):</label>
            <textarea id="privKey" placeholder="4vKb0xSWN_rJr2Z8..."></textarea>
            
            <button onclick="methodImport()">Importar y Guardar</button>
            <div id="output2"></div>
        </div>
        
        <div class="method">
            <h3>Método 3: Usar Claves de TEST (SOLO PARA DEBUG)</h3>
            <p>Genera claves de TEST válidas para usar mientras debuggeas. NO usar en producción.</p>
            <button onclick="methodTestKeys()" style="background: #ff8800;">Generar Claves TEST</button>
            <div id="output3"></div>
        </div>
        
        <div class="method" style="background: rgba(100,200,0,0.2); border-left-color: #96c800;">
            <h3>Método 4: Generar Online y Copiar-Pegar</h3>
            <p>Si nada funciona, usa una herramienta online:</p>
            <ol>
                <li>Ve a: <a href="https://vapidkey.com/" target="_blank" style="color: #00d4ff;">vapidkey.com</a></li>
                <li>Presiona "Generate"</li>
                <li>Copia la Public Key y Private Key</li>
                <li>Pégalas en "Método 2: Importar Claves" arriba</li>
            </ol>
        </div>
    </div>
    
    <script>
        function log(elementId, message, isError = false) {
            const elem = document.getElementById(elementId);
            if (!elem) return;
            const timestamp = new Date().toLocaleTimeString();
            const color = isError ? 'color: #ff4444;' : 'color: #0f0;';
            elem.innerHTML += `<div style="${color}">[${timestamp}] ${message}</div>`;
            elem.scrollTop = elem.scrollHeight;
        }
        
        async function methodGenerate() {
            const elemId = 'output1';
            document.getElementById(elemId).innerHTML = '';
            
            log(elemId, 'Intentando generar claves con openssl command line...');
            
            const formData = new FormData();
            formData.append('action', 'generate');
            
            try {
                const response = await fetch(window.location.href, {
                    method: 'POST',
                    body: formData
                });
                
                const data = await response.json();
                
                if (data.success) {
                    log(elemId, '✓ Claves generadas exitosamente');
                    log(elemId, '');
                    log(elemId, 'Public Key: ' + data.data.publicKey);
                    log(elemId, '');
                    log(elemId, 'Private Key: ' + data.data.privateKey);
                } else {
                    log(elemId, '✗ Error: ' + data.message, true);
                }
            } catch (e) {
                log(elemId, '✗ Error de conexión: ' + e.message, true);
            }
        }
        
        async function methodImport() {
            const elemId = 'output2';
            document.getElementById(elemId).innerHTML = '';
            
            const publicKey = document.getElementById('pubKey').value.trim();
            const privateKey = document.getElementById('privKey').value.trim();
            
            if (!publicKey || !privateKey) {
                log(elemId, '✗ Debes ingresar ambas claves', true);
                return;
            }
            
            log(elemId, 'Validando claves...');
            
            if (publicKey.length < 80) {
                log(elemId, '✗ Public key muy corta (esperado ~87 chars)', true);
                return;
            }
            
            const formData = new FormData();
            formData.append('action', 'import');
            formData.append('publicKey', publicKey);
            formData.append('privateKey', privateKey);
            
            try {
                const response = await fetch(window.location.href, {
                    method: 'POST',
                    body: formData
                });
                
                const data = await response.json();
                
                if (data.success) {
                    log(elemId, '✓ Claves importadas exitosamente');
                    log(elemId, '✓ Guardadas en la base de datos');
                    log(elemId, '');
                    log(elemId, 'Ahora: Recarga la página push-test.html y vuelve a intentar');
                } else {
                    log(elemId, '✗ Error: ' + data.message, true);
                }
            } catch (e) {
                log(elemId, '✗ Error: ' + e.message, true);
            }
        }
        
        async function methodTestKeys() {
            const elemId = 'output3';
            document.getElementById(elemId).innerHTML = '';
            
            log(elemId, '⚠️ Generando claves TEST...');
            
            const formData = new FormData();
            formData.append('action', 'test');
            
            try {
                const response = await fetch(window.location.href, {
                    method: 'POST',
                    body: formData
                });
                
                const data = await response.json();
                
                if (data.success) {
                    log(elemId, '✓ Claves TEST generadas');
                    log(elemId, '');
                    log(elemId, 'Public Key: ' + data.data.publicKey);
                    log(elemId, '');
                    log(elemId, '⚠️ Recarga push-test.html y prueba');
                    log(elemId, '⚠️ Si funciona aquí pero no con tus propias claves → las tuyas están corruptas');
                } else {
                    log(elemId, '✗ Error: ' + data.message, true);
                }
            } catch (e) {
                log(elemId, '✗ Error: ' + e.message, true);
            }
        }
    </script>
</body>
</html>
<?php
}
?>

