<?php
/**
 * admin/vapid-config.php
 * Panel de configuración de VAPID Keys para Push Notifications
 */

session_start();

// Verificar autenticación
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

require_once __DIR__ . '/../includes/Database.php';
require_once __DIR__ . '/../includes/Auth.php';

$db = Database::getInstance();
$message = '';
$error = '';

// Procesar formulario
if ($_POST['action'] ?? null) {
    switch ($_POST['action']) {
        case 'generate':
            try {
                $keys = generateVAPIDKeys();
                $message = '✅ VAPID Keys generadas correctamente';
            } catch (Exception $e) {
                $error = '❌ Error al generar keys: ' . $e->getMessage();
            }
            break;

        case 'save':
            try {
                $publicKey = trim($_POST['public_key'] ?? '');
                $privateKey = trim($_POST['private_key'] ?? '');
                $subject = trim($_POST['subject'] ?? 'mailto:admin@hotel.local');

                if (!$publicKey || !$privateKey) {
                    throw new Exception('Las claves pública y privada son requeridas');
                }

                // Guardar en base de datos
                saveVAPIDKeys($publicKey, $privateKey, $subject);
                $message = '✅ VAPID Keys guardadas correctamente';
            } catch (Exception $e) {
                $error = '❌ Error al guardar: ' . $e->getMessage();
            }
            break;

        case 'toggle':
            try {
                $enabled = $_POST['push_enabled'] ?? '0';
                $db->query(
                    "INSERT INTO pwa_config (clave, valor) VALUES ('push_enabled', ?) 
                     ON DUPLICATE KEY UPDATE valor = VALUES(valor)",
                    [$enabled]
                );
                $message = $enabled === '1' ? '✅ Push notifications habilitadas' : '✅ Push notifications deshabilitadas';
            } catch (Exception $e) {
                $error = '❌ Error: ' . $e->getMessage();
            }
            break;

        case 'test':
            try {
                testVAPIDConfiguration();
                $message = '✅ Configuración VAPID válida';
            } catch (Exception $e) {
                $error = '❌ Error en configuración: ' . $e->getMessage();
            }
            break;
    }
}

// Obtener configuración actual
$currentConfig = getCurrentVAPIDConfig();

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configuración VAPID - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #1a237e 0%, #283593 100%);
            min-height: 100vh;
            padding: 20px 0;
        }
        .container {
            max-width: 900px;
        }
        .card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        .card-header {
            background: linear-gradient(135deg, #1a237e 0%, #283593 100%);
            color: white;
            border-radius: 10px 10px 0 0;
            border: none;
            padding: 20px;
        }
        .card-header h5 {
            margin: 0;
            font-weight: 600;
        }
        .btn-primary {
            background: linear-gradient(135deg, #1a237e 0%, #283593 100%);
            border: none;
        }
        .btn-primary:hover {
            background: linear-gradient(135deg, #0d1a52 0%, #1a237e 100%);
            transform: translateY(-2px);
        }
        .btn-success {
            background: #4caf50;
            border: none;
        }
        .btn-danger {
            background: #f44336;
            border: none;
        }
        .alert {
            border-radius: 8px;
            border: none;
        }
        .key-display {
            background: #f5f5f5;
            border: 1px solid #ddd;
            border-radius: 8px;
            padding: 15px;
            font-family: monospace;
            font-size: 12px;
            word-break: break-all;
            margin: 10px 0;
        }
        .badge-status {
            display: inline-block;
            padding: 8px 12px;
            border-radius: 5px;
            font-weight: 600;
        }
        .badge-enabled {
            background: #4caf50;
            color: white;
        }
        .badge-disabled {
            background: #f44336;
            color: white;
        }
        .info-box {
            background: #e3f2fd;
            border-left: 4px solid #1a237e;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
        }
        .info-box i {
            color: #1a237e;
            margin-right: 10px;
        }
        textarea {
            font-family: monospace;
            font-size: 13px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="row">
            <div class="col-12">
                <!-- Botón volver -->
                <a href="index.php" class="btn btn-light mb-4">
                    <i class="fas fa-arrow-left"></i> Volver al Admin
                </a>

                <!-- Mensajes -->
                <?php if ($message): ?>
                    <div class="alert alert-success alert-dismissible fade show">
                        <i class="fas fa-check-circle"></i> <?php echo $message; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="alert alert-danger alert-dismissible fade show">
                        <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <!-- Estado Actual -->
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-cog"></i> Estado Actual de VAPID</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <p><strong>Push Notifications:</strong></p>
                                <p>
                                    <?php if ($currentConfig['push_enabled']): ?>
                                        <span class="badge-status badge-enabled"><i class="fas fa-check"></i> Habilitado</span>
                                    <?php else: ?>
                                        <span class="badge-status badge-disabled"><i class="fas fa-times"></i> Deshabilitado</span>
                                    <?php endif; ?>
                                </p>
                            </div>
                            <div class="col-md-6">
                                <p><strong>Claves Configuradas:</strong></p>
                                <p>
                                    <?php if ($currentConfig['public_key']): ?>
                                        <span class="badge bg-success"><i class="fas fa-check"></i> Sí</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning"><i class="fas fa-times"></i> No</span>
                                    <?php endif; ?>
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Generar Nuevas Claves -->
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-key"></i> Generar VAPID Keys</h5>
                    </div>
                    <div class="card-body">
                        <div class="info-box">
                            <i class="fas fa-info-circle"></i>
                            <strong>Nota:</strong> Este proceso generará nuevas claves criptográficas de forma segura.
                            Puedes hacerlo en cualquier momento y guardarlas directamente.
                        </div>

                        <form method="POST" id="generateForm">
                            <input type="hidden" name="action" value="generate">
                            <button type="submit" class="btn btn-primary btn-lg">
                                <i class="fas fa-magic"></i> Generar VAPID Keys
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Formulario de Configuración -->
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-edit"></i> Configurar Claves Manualmente</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <input type="hidden" name="action" value="save">

                            <div class="mb-3">
                                <label class="form-label"><strong>Clave Pública VAPID</strong></label>
                                <textarea class="form-control" name="public_key" rows="4" placeholder="Pega aquí tu clave pública" required><?php echo htmlspecialchars($currentConfig['public_key'] ?? ''); ?></textarea>
                                <small class="text-muted">Esta clave se envía al cliente de forma segura</small>
                            </div>

                            <div class="mb-3">
                                <label class="form-label"><strong>Clave Privada VAPID</strong></label>
                                <textarea class="form-control" name="private_key" rows="4" placeholder="Pega aquí tu clave privada" required><?php echo htmlspecialchars($currentConfig['private_key'] ?? ''); ?></textarea>
                                <small class="text-muted d-block text-danger"><i class="fas fa-warning"></i> <strong>Confidencial:</strong> Nunca compartas esta clave</small>
                            </div>

                            <div class="mb-3">
                                <label class="form-label"><strong>Email de Contacto (VAPID Subject)</strong></label>
                                <input type="email" class="form-control" name="subject" placeholder="mailto:admin@hotel.com" value="<?php echo htmlspecialchars($currentConfig['subject'] ?? 'mailto:admin@hotel.local'); ?>" required>
                                <small class="text-muted">El navegador usa esto para contactarte en caso de problemas</small>
                            </div>

                            <button type="submit" class="btn btn-success btn-lg">
                                <i class="fas fa-save"></i> Guardar Configuración
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Controles -->
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-sliders-h"></i> Controles</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <form method="POST" class="d-inline">
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="push_enabled" value="<?php echo $currentConfig['push_enabled'] ? '0' : '1'; ?>">
                                    <button type="submit" class="btn <?php echo $currentConfig['push_enabled'] ? 'btn-danger' : 'btn-success'; ?> btn-lg w-100">
                                        <i class="fas fa-bell"></i>
                                        <?php echo $currentConfig['push_enabled'] ? 'Deshabilitar Push' : 'Habilitar Push'; ?>
                                    </button>
                                </form>
                            </div>
                            <div class="col-md-6 mb-3">
                                <form method="POST" class="d-inline">
                                    <input type="hidden" name="action" value="test">
                                    <button type="submit" class="btn btn-info btn-lg w-100">
                                        <i class="fas fa-flask"></i> Probar Configuración
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Información -->
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-question-circle"></i> ¿Necesitas Ayuda?</h5>
                    </div>
                    <div class="card-body">
                        <ul>
                            <li><strong>¿Qué son VAPID Keys?</strong> Son claves criptográficas que autentican tu servidor para enviar notificaciones push.</li>
                            <li><strong>¿Cómo se generan?</strong> Este panel las genera automáticamente usando algoritmos seguros (OpenSSL).</li>
                            <li><strong>¿Son seguras?</strong> Sí, se generan usando estándares criptográficos modernos. La clave privada nunca se expone.</li>
                            <li><strong>¿Puedo cambiarlas?</strong> Sí, puedes generar nuevas claves en cualquier momento.</li>
                            <li><strong>¿Qué pasa si las pierdo?</strong> Simplemente genera nuevas. Los usuarios se resuscribirán automáticamente.</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto-dismiss alerts después de 5 segundos
        document.querySelectorAll('.alert').forEach(alert => {
            setTimeout(() => {
                alert.style.display = 'none';
            }, 5000);
        });

        // Confirmar antes de toggle
        document.querySelectorAll('form input[name="action"][value="toggle"]').forEach(input => {
            input.parentElement.onsubmit = function(e) {
                const enabled = document.querySelector('input[name="push_enabled"]').value === '1';
                return confirm(enabled ? 
                    '¿Estás seguro de que quieres deshabilitar las notificaciones push?' :
                    '¿Estás seguro de que quieres habilitar las notificaciones push?'
                );
            };
        });
    </script>
</body>
</html>

<?php

/**
 * Generar VAPID Keys usando OpenSSL
 */
function generateVAPIDKeys() {
    // Generar claves ECDSA P-256
    $privateKeyConfig = [
        'curve_name' => 'prime256v1',
        'private_key_bits' => 256,
        'private_key_type' => OPENSSL_KEYTYPE_EC,
    ];

    // Generar clave privada
    $res = openssl_pkey_new($privateKeyConfig);
    if (!$res) {
        throw new Exception('No se pudo generar la clave privada. OpenSSL no disponible.');
    }

    // Extraer clave privada en formato PEM
    openssl_pkey_export($res, $privKey);

    // Extraer clave pública
    $details = openssl_pkey_get_details($res);
    $pubKey = $details['key'];

    // Extraer los valores raw (sin encabezados PEM)
    $privateKeyRaw = extractKeyBytes($privKey, 'EC PRIVATE KEY');
    $publicKeyRaw = extractKeyBytes($pubKey, 'PUBLIC KEY');

    // Codificar en base64url para VAPID
    $publicKeyBase64 = base64urlEncode($publicKeyRaw);
    $privateKeyBase64 = base64urlEncode($privateKeyRaw);

    // Guardar automáticamente
    saveVAPIDKeys($publicKeyBase64, $privateKeyBase64);

    return [
        'public' => $publicKeyBase64,
        'private' => $privateKeyBase64
    ];
}

/**
 * Extraer bytes de clave
 */
function extractKeyBytes($key, $keyType) {
    $begin = "-----BEGIN $keyType-----";
    $end = "-----END $keyType-----";

    $start = strpos($key, $begin) + strlen($begin);
    $stop = strpos($key, $end);

    $b64 = substr($key, $start, $stop - $start);
    $b64 = preg_replace('/\s+/', '', $b64);

    return base64_decode($b64);
}

/**
 * Codificación Base64 URL-safe (para VAPID)
 */
function base64urlEncode($data) {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

/**
 * Guardar VAPID Keys en la BD
 */
function saveVAPIDKeys($publicKey, $privateKey, $subject = 'mailto:admin@hotel.local') {
    $db = Database::getInstance();

    try {
        $db->query(
            "INSERT INTO pwa_config (clave, valor) VALUES 
             ('vapid_public_key', ?),
             ('vapid_private_key', ?),
             ('vapid_subject', ?)
             ON DUPLICATE KEY UPDATE valor = VALUES(valor)",
            [$publicKey, $privateKey, $subject]
        );
    } catch (Exception $e) {
        // Intentar crear tabla si no existe
        createPwaConfigTable();
        $db->query(
            "INSERT INTO pwa_config (clave, valor) VALUES 
             ('vapid_public_key', ?),
             ('vapid_private_key', ?),
             ('vapid_subject', ?)
             ON DUPLICATE KEY UPDATE valor = VALUES(valor)",
            [$publicKey, $privateKey, $subject]
        );
    }
}

/**
 * Obtener configuración actual
 */
function getCurrentVAPIDConfig() {
    $db = Database::getInstance();

    try {
        $config = $db->fetchAll("SELECT clave, valor FROM pwa_config WHERE clave LIKE 'vapid%' OR clave = 'push_enabled'");
        
        $result = [
            'public_key' => '',
            'private_key' => '',
            'subject' => 'mailto:admin@hotel.local',
            'push_enabled' => true
        ];

        foreach ($config as $item) {
            if ($item['clave'] === 'vapid_public_key') {
                $result['public_key'] = $item['valor'];
            } elseif ($item['clave'] === 'vapid_private_key') {
                $result['private_key'] = $item['valor'];
            } elseif ($item['clave'] === 'vapid_subject') {
                $result['subject'] = $item['valor'];
            } elseif ($item['clave'] === 'push_enabled') {
                $result['push_enabled'] = $item['valor'] === '1';
            }
        }

        return $result;
    } catch (Exception $e) {
        return [
            'public_key' => defined('VAPID_PUBLIC_KEY') ? VAPID_PUBLIC_KEY : '',
            'private_key' => defined('VAPID_PRIVATE_KEY') ? VAPID_PRIVATE_KEY : '',
            'subject' => defined('VAPID_SUBJECT') ? VAPID_SUBJECT : 'mailto:admin@hotel.local',
            'push_enabled' => !defined('VAPID_DISABLED')
        ];
    }
}

/**
 * Probar configuración VAPID
 */
function testVAPIDConfiguration() {
    $config = getCurrentVAPIDConfig();

    if (!$config['public_key'] || !$config['private_key']) {
        throw new Exception('VAPID Keys no están configuradas');
    }

    // Verificar formato base64url
    if (!isValidBase64Url($config['public_key'])) {
        throw new Exception('Clave pública inválida (no es base64url válido)');
    }

    if (!isValidBase64Url($config['private_key'])) {
        throw new Exception('Clave privada inválida (no es base64url válido)');
    }

    // Verificar longitud de claves (ECDSA P-256 = 65 bytes pública, 32 bytes privada)
    $pubBytes = strlen(base64_decode(str_pad(strtr($config['public_key'], '-_', '+/'), strlen($config['public_key']) % 4, '=', STR_PAD_RIGHT)));
    $privBytes = strlen(base64_decode(str_pad(strtr($config['private_key'], '-_', '+/'), strlen($config['private_key']) % 4, '=', STR_PAD_RIGHT)));

    if ($pubBytes !== 65 && $pubBytes !== 64) { // P-256 puede ser 64 o 65 bytes
        throw new Exception("Clave pública tiene $pubBytes bytes, se espera 64-65");
    }

    if ($privBytes !== 32) {
        throw new Exception("Clave privada tiene $privBytes bytes, se espera 32");
    }

    return true;
}

/**
 * Validar base64url
 */
function isValidBase64Url($str) {
    return preg_match('/^[A-Za-z0-9_-]+$/', $str) === 1;
}

/**
 * Crear tabla pwa_config si no existe
 */
function createPwaConfigTable() {
    $db = Database::getInstance();

    $sql = "CREATE TABLE IF NOT EXISTS `pwa_config` (
        `id` INT PRIMARY KEY AUTO_INCREMENT,
        `clave` VARCHAR(100) UNIQUE NOT NULL,
        `valor` LONGTEXT NOT NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX `idx_clave` (`clave`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    $db->exec($sql);
}
?>
