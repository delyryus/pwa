<?php
/**
 * login.php - Página de inicio de sesión
 * REDISEÑO VISUAL: Mismo estilo que panel de administración
 */

require_once __DIR__ . '/includes/Auth.php';
require_once __DIR__ . '/includes/Config.php';
require_once __DIR__ . '/includes/LicenseChecker.php';
$auth = Auth::getInstance();
$config = Config::getInstance();
$licenseChecker = new LicenseChecker(LICENSE_SERVER);
$licenseChecker->enforce(); // Bloquea si licencia inválida
// Si ya está logueado, redirigir
if ($auth->isAuthenticated()) {
    if ($auth->isCamarista()) {
        header('Location: mis_tareas.php');
    } elseif ($auth->isMantenimiento()) {
        header('Location: mis_tickets.php');
    } 
    elseif ($auth->isAuditor()) {
        header('Location: auditoria.php');
    }
    else {
        header('Location: index.php');
    }
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = isset($_POST['username']) ? trim($_POST['username']) : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';
    
    $result = $auth->login($username, $password);
    
    if ($result['success']) {
        if ($auth->isCamarista()) {
            header('Location: mis_tareas.php');
        } elseif ($auth->isMantenimiento()) {
            header('Location: mis_tickets.php');
        } else {
            header('Location: index.php');
        }
        exit;
    } else {
        $error = $result['error'];
    }
}

$sistemaNombre = $config->get('sistema_nombre', 'Aureo');
?>
<!DOCTYPE html>
<html lang="es">
<head>
<?php include __DIR__ . '/includes/pwa-head.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar Sesión - <?php echo htmlspecialchars($sistemaNombre); ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
    <style>
        /* =========================================
           VARIABLES
           ========================================= */
        :root {
            --primary: #1a237e;
            --primary-light: #283593;
            --accent: #64b5f6;
            --accent-light: #bbdefb;
            --success: #28a745;
            --danger: #e74c3c;
            --muted: #6c757d;
            --border: #e1e5e9;
        }

        /* =========================================
           BASE
           ========================================= */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #1a237e 0%, #283593 50%, #3949ab 100%);
            padding: 20px;
            position: relative;
            overflow: hidden;
        }

        /* Efecto de fondo decorativo */
        body::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(100, 181, 246, 0.1) 0%, transparent 50%);
            animation: pulse 15s ease-in-out infinite;
        }

        @keyframes pulse {
            0%, 100% { transform: scale(1); opacity: 0.5; }
            50% { transform: scale(1.1); opacity: 0.3; }
        }

        /* =========================================
           LOGIN CONTAINER
           ========================================= */
        .login-container {
            width: 100%;
            max-width: 420px;
            position: relative;
            z-index: 1;
        }

        .login-card {
            background: white;
            border-radius: 20px;
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.4);
            overflow: hidden;
            animation: slideUp 0.6s ease-out;
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* =========================================
           HEADER
           ========================================= */
        .login-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            padding: 40px 30px;
            text-align: center;
            position: relative;
        }

        .login-header::after {
            content: '';
            position: absolute;
            bottom: -20px;
            left: 50%;
            transform: translateX(-50%);
            width: 40px;
            height: 40px;
            background: white;
            border-radius: 50%;
            box-shadow: 0 -5px 15px rgba(0,0,0,0.1);
        }

        .logo-icon {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, var(--accent), var(--accent-light));
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            font-size: 36px;
            color: white;
            box-shadow: 0 10px 30px rgba(100, 181, 246, 0.4);
        }

        .login-header h1 {
            color: white;
            font-size: 24px;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .login-header p {
            color: var(--accent-light);
            font-size: 14px;
            opacity: 0.9;
        }

        /* =========================================
           BODY / FORM
           ========================================= */
        .login-body {
            padding: 50px 35px 35px;
        }

        .error-message {
            background: linear-gradient(135deg, #fee2e2, #fecaca);
            border: 1px solid #fca5a5;
            color: #b91c1c;
            padding: 14px 18px;
            border-radius: 10px;
            margin-bottom: 24px;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 12px;
            animation: shake 0.5s ease-in-out;
        }

        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-5px); }
            75% { transform: translateX(5px); }
        }

        .error-message i {
            font-size: 18px;
        }

        .form-group {
            margin-bottom: 24px;
        }

        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: #374151;
            margin-bottom: 10px;
            letter-spacing: 0.3px;
        }

        .input-wrapper {
            position: relative;
        }

        .input-wrapper i {
            position: absolute;
            left: 16px;
            top: 50%;
            transform: translateY(-50%);
            color: #9ca3af;
            font-size: 16px;
            transition: color 0.3s ease;
        }

        .form-group input {
            width: 100%;
            padding: 16px 16px 16px 50px;
            border: 2px solid var(--border);
            border-radius: 12px;
            font-size: 15px;
            transition: all 0.3s ease;
            background: #f9fafb;
        }

        .form-group input:focus {
            outline: none;
            border-color: var(--accent);
            background: white;
            box-shadow: 0 0 0 4px rgba(100, 181, 246, 0.15);
        }

        .form-group input:focus + i {
            color: var(--primary);
        }

        .form-group input::placeholder {
            color: #9ca3af;
        }

        /* =========================================
           BUTTON
           ========================================= */
        .btn-login {
            width: 100%;
            padding: 16px;
            background: linear-gradient(135deg, var(--primary), var(--primary-light));
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(26, 35, 126, 0.3);
        }

        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(26, 35, 126, 0.4);
        }

        .btn-login:active {
            transform: translateY(0);
        }

        /* =========================================
           FOOTER
           ========================================= */
        .login-footer {
            text-align: center;
            padding: 20px 35px 30px;
            border-top: 1px solid #f3f4f6;
        }

        .login-footer p {
            color: var(--muted);
            font-size: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .login-footer i {
            color: var(--accent);
        }

        /* =========================================
           DARK MODE
           ========================================= */
        body.dark {
            background: linear-gradient(135deg, #0d1117 0%, #161b22 50%, #21262d 100%);
        }

        body.dark .login-card {
            background: #161b22;
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.6);
        }

        body.dark .login-header {
            background: linear-gradient(135deg, #21262d 0%, #30363d 100%);
        }

        body.dark .login-header::after {
            background: #161b22;
        }

        body.dark .login-header h1 {
            color: #e6edf3;
        }

        body.dark .form-group label {
            color: #c9d1d9;
        }

        body.dark .form-group input {
            background: #0d1117;
            border-color: #30363d;
            color: #e6edf3;
        }

        body.dark .form-group input:focus {
            border-color: var(--accent);
            background: #21262d;
        }

        body.dark .input-wrapper i {
            color: #6e7681;
        }

        body.dark .login-footer {
            border-top-color: #30363d;
        }

        body.dark .login-footer p {
            color: #8b949e;
        }

        /* =========================================
           RESPONSIVE
           ========================================= */
        @media (max-width: 480px) {
            .login-container {
                max-width: 100%;
            }

            .login-card {
                border-radius: 16px;
            }

            .login-header {
                padding: 30px 20px;
            }

            .login-body {
                padding: 40px 25px 25px;
            }

            .logo-icon {
                width: 70px;
                height: 70px;
                font-size: 30px;
            }

            .login-header h1 {
                font-size: 20px;
            }
        }
    </style>
</head>

<body>

    <div class="login-container">
        <div class="login-card">
            
            <!-- Header -->
            <div class="login-header">
                <div class="logo-icon">
                    <i class="fas fa-hotel"></i>
                </div>
                <h1><?php echo htmlspecialchars($sistemaNombre); ?></h1>
                <p>Sistema de Gestión de Housekeeping</p>
            </div>
            
            <!-- Body -->
            <div class="login-body">
                
                <?php if ($error): ?>
                <div class="error-message">
                    <i class="fas fa-exclamation-circle"></i>
                    <span><?php echo htmlspecialchars($error); ?></span>
                </div>
                <?php endif; ?>
                
                <form method="POST" action="">
                    <div class="form-group">
                        <label>Usuario</label>
                        <div class="input-wrapper">
                            <input type="text" name="username" placeholder="Ingrese su usuario" required autofocus>
                            <i class="fas fa-user"></i>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Contraseña</label>
                        <div class="input-wrapper">
                            <input type="password" name="password" placeholder="Ingrese su contraseña" required>
                            <i class="fas fa-lock"></i>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn-login">
                        <i class="fas fa-sign-in-alt"></i>
                        Iniciar Sesión
                    </button>
                </form>
            </div>
            
            <!-- Footer -->
            <div class="login-footer">
                <p>
                    <i class="fas fa-shield-halved"></i>
                    Acceso seguro · © <?php echo date('Y'); ?> Aureo
                </p>
            </div>
            
        </div>
    </div>

    <script>
        // Dark mode
        if (localStorage.getItem('dark') === '1') {
            document.body.classList.add('dark');
        }
    </script>
	 <?php include __DIR__ . '/includes/pwa-scripts.php'; ?>
</body>
</html>