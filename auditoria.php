<?php
/**
 * auditoria.php - Módulo de Auditoría de Limpieza
 * Solo accesible para AUDITORES y ADMINS
 */

// Prevenir cache de la página PHP
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

require_once __DIR__ . '/includes/Auth.php';
require_once __DIR__ . '/includes/Config.php';

$auth = Auth::getInstance();

if (!$auth->isAuthenticated()) {
    header('Location: login.php');
    exit;
}

$user = $auth->getUser();
$isAuditor = $user['rol_nombre'] === 'auditor';
$isAdmin = $auth->isAdmin();

// Solo auditores y admins
if (!$isAuditor && !$isAdmin) {
    header('Location: index.php?error=sin_permisos');
    exit;
}

$config = Config::getInstance();
$sistemaNombre = $config->get('sistema_nombre', 'Aureo');
$currentPage = 'auditoria';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, user-scalable=no, maximum-scale=1">
    <title>Auditoría - <?php echo htmlspecialchars($sistemaNombre); ?></title>
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="theme-color" content="#1a237e">
    <link rel="manifest" href="manifest.json">
    <link rel="icon" type="image/png" href="assets/icons/icon-192x192.png">
    <link rel="apple-touch-icon" href="assets/icons/icon-192x192.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
    <link rel="stylesheet" href="assets/css/auditoria-mejorado.css?v=<?php echo time(); ?>"/>
    <style>
        /* =========================================
           MOBILE FIRST - Estilos críticos para móvil
           ========================================= */
        * {
            -webkit-tap-highlight-color: transparent;
            -webkit-touch-callout: none;
        }
        
        html, body {
            width: 100% !important;
            height: 100% !important;
            margin: 0 !important;
            padding: 0 !important;
            overflow-x: hidden !important;
        }
        
        /* Asegurar que los inputs sean tocables (44x44px mínimo) */
        input[type="radio"],
        input[type="checkbox"],
        input[type="button"],
        input[type="submit"],
        button, .btn {
            min-width: 44px !important;
            min-height: 44px !important;
            font-size: 16px !important;
            cursor: pointer;
        }
        
        input, textarea, select {
            font-size: 16px !important;
            padding: 10px 12px !important;
            min-height: 44px !important;
        }
        
        label {
            cursor: pointer;
            user-select: none;
        }
        
        /* Safe area insets para notch */
        @supports (padding: max(0px)) {
            body {
                padding-top: max(12px, env(safe-area-inset-top)) !important;
                padding-left: max(12px, env(safe-area-inset-left)) !important;
                padding-right: max(12px, env(safe-area-inset-right)) !important;
                padding-bottom: max(12px, env(safe-area-inset-bottom)) !important;
            }
        }
        
        /* =========================================
           VARIABLES
           ========================================= */
        :root {
            --primary: #1a237e;
            --primary-light: #3949ab;
            --accent: #64b5f6;
            --accent-light: #bbdefb;
            --success: #28a745;
            --warning: #f39c12;
            --danger: #e74c3c;
            --muted: #6c757d;
            --border: #e1e5e9;
            --card-bg: #fff;
            --body-bg: #f5f7fa;
            --text-dark: #2c3e50;
            --navbar-height: 70px;
        }

        /* =========================================
           BASE
           ========================================= */
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, var(--body-bg) 0%, #e4e8f0 100%);
            min-height: 100vh;
            color: var(--text-dark);
        }

        /* =========================================
           NAVBAR - Estilo azul consistente
           ========================================= */
        .main-navbar {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            padding: 0 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            height: 64px;
            box-shadow: 0 4px 20px rgba(26, 35, 126, 0.3);
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 1000;
        }

        .navbar-brand {
            display: flex;
            align-items: center;
            gap: 12px;
            color: white;
            font-weight: 700;
            font-size: 18px;
        }

        .navbar-brand i {
            font-size: 24px;
            opacity: 0.9;
        }

        .navbar-menu {
            display: flex;
            align-items: center;
            gap: 8px;
            flex: 1;
            justify-content: center;
        }

        .navbar-menu a {
            color: rgba(255,255,255,0.85);
            text-decoration: none;
            padding: 8px 16px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 500;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .navbar-menu a:hover {
            background: rgba(255,255,255,0.15);
            color: white;
        }

        .navbar-menu a.active {
            background: rgba(255,255,255,0.2);
            color: white;
        }

        .navbar-user {
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .navbar-user .user-info {
            color: rgba(255,255,255,0.9);
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .navbar-user .user-avatar {
            width: 36px;
            height: 36px;
            background: rgba(255,255,255,0.2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            color: white;
        }

        .btn-icon {
            background: rgba(255,255,255,0.15);
            border: none;
            color: white;
            width: 40px;
            height: 40px;
            border-radius: 10px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s;
            text-decoration: none;
        }

        .btn-icon:hover {
            background: rgba(255,255,255,0.25);
            transform: translateY(-2px);
        }

        /* =========================================
           MAIN CONTAINER
           ========================================= */
        .main-container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 24px;
            padding-top: 88px;
        }

        .content-wrapper {
            margin-top: 20px;
        }

        /* =========================================
           CARDS
           ========================================= */
        .card {
            background: var(--card-bg);
            border: 1px solid var(--border);
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            transition: all 0.3s;
            margin-bottom: 20px;
        }

        .card:hover {
            box-shadow: 0 4px 16px rgba(0,0,0,0.1);
        }

        .card-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            border-radius: 12px 12px 0 0;
            padding: 20px;
            border-bottom: none;
        }

        .card-header h5, .card-header h6 {
            margin: 0;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .card-body {
            padding: 24px;
        }

        /* =========================================
           TABS
           ========================================= */
        .nav-tabs {
            border-bottom: 2px solid var(--border);
            gap: 8px;
        }

        .nav-tabs .nav-link {
            color: var(--text-dark);
            border: none;
            border-bottom: 3px solid transparent;
            border-radius: 8px 8px 0 0;
            padding: 12px 16px;
            font-weight: 500;
            transition: all 0.2s;
        }

        .nav-tabs .nav-link:hover {
            background: rgba(26,35,126,0.05);
            border-bottom-color: var(--accent);
        }

        .nav-tabs .nav-link.active {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            border-bottom: 3px solid var(--accent);
        }

        /* =========================================
           FORMS
           ========================================= */
        .form-control, .form-select {
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 10px 12px;
            font-size: 14px;
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px rgba(100,181,246,0.1);
        }

        /* =========================================
           BUTTONS
           ========================================= */
        .btn {
            border-radius: 8px;
            font-weight: 500;
            padding: 10px 20px;
            border: none;
            transition: all 0.2s;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(26,35,126,0.3);
        }

        .btn-success {
            background: var(--success);
            color: white;
        }

        .btn-success:hover {
            background: #218838;
        }

        .btn-danger {
            background: var(--danger);
            color: white;
        }

        .btn-danger:hover {
            background: #c82333;
        }

        /* =========================================
           TABLE
           ========================================= */
        .table {
            margin-bottom: 0;
        }

        .table thead {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
        }

        .table tbody tr {
            border-bottom: 1px solid var(--border);
        }

        .table tbody tr:hover {
            background: rgba(26,35,126,0.02);
        }

        .table-responsive {
            border-radius: 8px;
            overflow: hidden;
        }

        /* =========================================
           MODAL
           ========================================= */
        .modal-content {
            border: 1px solid var(--border);
            border-radius: 12px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.15);
        }

        .modal-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            border-radius: 12px 12px 0 0;
            border: none;
        }

        .modal-header .btn-close {
            filter: brightness(0) invert(1);
        }

        /* =========================================
           BADGES
           ========================================= */
        .badge {
            padding: 6px 12px;
            border-radius: 6px;
            font-weight: 500;
            font-size: 12px;
        }

        .badge-success {
            background: var(--success);
        }

        .badge-warning {
            background: var(--warning);
            color: white;
        }

        .badge-danger {
            background: var(--danger);
        }

        .badge-primary {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
        }

        /* =========================================
           ALERTS
           ========================================= */
        .alert {
            border-radius: 8px;
            border: 1px solid transparent;
        }

        .alert-info {
            background: rgba(100,181,246,0.1);
            border-color: var(--accent);
            color: #0c3d7b;
        }

        .alert-success {
            background: rgba(40,167,69,0.1);
            border-color: var(--success);
            color: #0b3818;
        }

        .alert-warning {
            background: rgba(243,156,18,0.1);
            border-color: var(--warning);
            color: #664d03;
        }

        .alert-danger {
            background: rgba(231,76,60,0.1);
            border-color: var(--danger);
            color: #721c24;
        }

        /* =========================================
           SPINNER
           ========================================= */
        .spinner-border {
            color: var(--primary);
        }

        /* =========================================
           DARK MODE
           ========================================= */
        body.dark {
            background: linear-gradient(135deg, #1a1a2e 0%, #16213e 100%);
            color: #e0e0e0;
        }

        body.dark .main-navbar {
            background: linear-gradient(135deg, #0f3460 0%, #16213e 100%);
        }

        body.dark .card {
            background: #1a1a2e;
            border-color: #2d3561;
        }

        body.dark .card-header {
            background: linear-gradient(135deg, #0f3460 0%, #16213e 100%);
        }

        body.dark .form-control, body.dark .form-select {
            background: #2a2a3e;
            border-color: #3d3d5c;
            color: #e0e0e0;
        }

        body.dark .form-control:focus, body.dark .form-select:focus {
            background: #2a2a3e;
            border-color: var(--accent);
            color: #e0e0e0;
        }

        body.dark .table {
            color: #e0e0e0;
        }

        body.dark .table thead {
            background: linear-gradient(135deg, #0f3460 0%, #16213e 100%);
        }

        body.dark .table tbody tr {
            border-bottom-color: #3d3d5c;
        }

        body.dark .table tbody tr:hover {
            background: rgba(100,181,246,0.1);
        }

        body.dark .nav-tabs {
            border-bottom-color: #3d3d5c;
        }

        body.dark .nav-tabs .nav-link {
            color: #b0b0b0;
        }

        body.dark .modal-content {
            background: #1a1a2e;
            border-color: #3d3d5c;
            color: #e0e0e0;
        }

        body.dark .modal-header {
            background: linear-gradient(135deg, #0f3460 0%, #16213e 100%);
            border-color: #3d3d5c;
        }

        /* =========================================
           AUDIT ITEM STYLES
           ========================================= */
        .audit-item-card {
            background: white;
            border: 1px solid var(--border);
            padding: 16px;
            margin-bottom: 12px;
            border-radius: 8px;
            transition: all 0.2s;
            display: block;
        }

        .audit-item-card:hover {
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
        }

        .audit-item-label {
            margin-bottom: 16px;
        }

        .audit-item-name {
            font-weight: 600;
            color: var(--text-dark);
            font-size: 14px;
            line-height: 1.4;
        }

        /* Rating Scale - Radiobuttons compactos */
        .audit-rating-scale {
            display: inline-flex;
            gap: 4px;
            align-items: center;
            flex-wrap: wrap;
            width: auto;
            flex: none;
        }

        .rating-option {
            display: inline-flex;
            align-items: center;
            gap: 1px;
            white-space: nowrap;
            flex: none;
        }

        .rating-option input[type="radio"] {
            cursor: pointer;
            width: 12px;
            height: 12px;
            accent-color: #1a237e;
            flex-shrink: 0;
            margin: 0;
            padding: 0;
            flex: none;
        }

        .rating-option input[value="1"] {
            accent-color: #e74c3c;
        }

        .rating-option input[value="2"] {
            accent-color: #f39c12;
        }

        .rating-option input[value="3"] {
            accent-color: #f1c40f;
        }

        .rating-option input[value="4"] {
            accent-color: #27ae60;
        }

        .rating-option input[value="5"] {
            accent-color: #16a085;
        }

        .rating-label {
            font-weight: 600;
            font-size: 11px;
            cursor: pointer;
            user-select: none;
            padding: 1px 2px;
            border-radius: 2px;
            transition: background 0.2s;
            line-height: 1;
            margin: 0;
        }

        .rating-option input[type="radio"]:checked + .rating-label {
            background: rgba(0, 0, 0, 0.08);
        }

        .rating-1 {
            color: #e74c3c;
        }

        .rating-2 {
            color: #f39c12;
        }

        .rating-3 {
            color: #f1c40f;
        }

        .rating-4 {
            color: #27ae60;
        }

        .rating-5 {
            color: #16a085;
        }

        .audit-rating-display {
            display: flex;
            justify-content: center;
            padding: 8px;
        }

        .rating-value {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            font-weight: 700;
            font-size: 18px;
            color: white;
        }

        .rating-value.rating-1 {
            background: #e74c3c;
        }

        .rating-value.rating-2 {
            background: #f39c12;
        }

        .rating-value.rating-3 {
            background: #f1c40f;
            color: #333;
        }

        .rating-value.rating-4 {
            background: #27ae60;
        }

        .rating-value.rating-5 {
            background: #16a085;
        }

        .no-rating {
            color: var(--muted);
            font-size: 13px;
        }

        /* Modal responsive y compatible con PWA */
        #modalEditarAuditoria {
            display: none !important;
            visibility: hidden !important;
            pointer-events: none !important;
        }

        #modalEditarAuditoria.show {
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            visibility: visible !important;
            pointer-events: auto !important;
        }

        #modalEditarAuditoria:not(.show) {
            display: none !important;
            visibility: hidden !important;
            pointer-events: none !important;
        }

        #modalCrearAuditoria {
            display: none !important;
            visibility: hidden !important;
            pointer-events: none !important;
        }

        #modalCrearAuditoria.show {
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            visibility: visible !important;
            pointer-events: auto !important;
        }

        #modalCrearAuditoria:not(.show) {
            display: none !important;
            visibility: hidden !important;
            pointer-events: none !important;
        }

        #modalEditarAuditoria .modal-dialog,
        #modalCrearAuditoria .modal-dialog {
            margin: auto !important;
            width: 90% !important;
            max-width: 600px !important;
            max-height: 85vh !important;
        }

        #modalEditarAuditoria .modal-content,
        #modalCrearAuditoria .modal-content {
            max-height: 85vh !important;
            display: flex;
            flex-direction: column;
        }

        #modalEditarBody,
        #modalCrearBody {
            flex: 1;
            overflow-y: auto;
            overflow-x: hidden;
        }

        .modal-dialog-centered {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: calc(100% - 1rem);
        }

        .modal {
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .modal-content {
            border-radius: 12px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);
        }

        .modal-header {
            border-bottom: 1px solid var(--border);
            padding: 16px;
        }

        .modal-body {
            padding: 16px;
        }

        /* Mobile responsive */
        @media (max-width: 768px) {
            #modalEditarAuditoria .modal-dialog {
                width: 95% !important;
                max-width: none !important;
                max-height: 90vh !important;
                margin: auto !important;
            }

            #modalEditarAuditoria .modal-content {
                max-height: 90vh !important;
                border-radius: 8px;
            }

            .modal-dialog {
                margin: 0.5rem;
                max-width: calc(100% - 1rem) !important;
            }

            .modal-content {
                border-radius: 8px;
            }

            .audit-item-card {
                padding: 12px;
            }

            .rating-label {
                font-size: 10px;
                padding: 1px 2px;
            }
        }

        /* PWA fullscreen compatibility */
        @media (display-mode: fullscreen) {
            #modalEditarAuditoria .modal-dialog {
                max-width: 90vw;
            }
        }

        @media (display-mode: standalone) {
            #modalEditarAuditoria .modal-dialog {
                max-width: 90vw;
            }

            #modalEditarAuditoria .modal-content {
                max-height: calc(100vh - 40px);
            }
        }

        /* =========================================
           RESPONSIVE
           ========================================= */
        @media (max-width: 768px) {
            .main-navbar {
                padding: 0 16px;
            }

            .navbar-menu {
                justify-content: flex-start;
            }

            .navbar-user {
                gap: 8px;
            }

            .navbar-user .user-info {
                display: none;
            }

            .main-container {
                padding: 16px;
                padding-top: 80px;
            }

            .card-body {
                padding: 16px;
            }
        }

        /* =========================================
           CHAT WIDGET STYLES
           ========================================= */
        .chat-widget {
            position: fixed;
            bottom: 20px;
            right: 20px;
            z-index: 999;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .chat-toggle {
            width: 56px;
            height: 56px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            border: none;
            cursor: pointer;
            box-shadow: 0 4px 12px rgba(26, 35, 126, 0.3);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            transition: all 0.3s ease;
            position: relative;
        }

        .chat-toggle:hover {
            transform: scale(1.1);
            box-shadow: 0 6px 20px rgba(26, 35, 126, 0.4);
        }

        .chat-notification-badge {
            position: absolute;
            top: -5px;
            right: -5px;
            background: #e74c3c;
            color: white;
            border-radius: 50%;
            width: 24px;
            height: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            font-weight: 700;
        }

        .chat-panel {
            position: absolute;
            bottom: 80px;
            right: 0;
            width: 380px;
            max-width: 95vw;
            background: white;
            border-radius: 12px;
            box-shadow: 0 5px 40px rgba(0,0,0,0.16);
            display: none;
            flex-direction: column;
            max-height: 500px;
            overflow: hidden;
            animation: slideUp 0.3s ease;
        }

        .chat-panel.show {
            display: flex;
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .chat-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            padding: 16px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-radius: 12px 12px 0 0;
        }

        .chat-header-title {
            font-weight: 600;
            font-size: 14px;
        }

        .chat-header-buttons {
            display: flex;
            gap: 8px;
        }

        .chat-header-btn {
            background: rgba(255,255,255,0.2);
            border: none;
            color: white;
            width: 32px;
            height: 32px;
            border-radius: 6px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            transition: all 0.2s;
        }

        .chat-header-btn:hover {
            background: rgba(255,255,255,0.3);
        }

        .chat-supervisor-selector {
            padding: 16px;
            border-bottom: 1px solid var(--border);
            flex-shrink: 0;
        }

        .chat-supervisor-label {
            font-size: 12px;
            color: var(--muted);
            margin-bottom: 8px;
            font-weight: 600;
        }

        .chat-supervisor-dropdown {
            width: 100%;
            padding: 8px 12px;
            border: 1px solid var(--border);
            border-radius: 6px;
            font-size: 14px;
            cursor: pointer;
            background: white;
            color: var(--text-dark);
        }

        .chat-supervisor-dropdown:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(26, 35, 126, 0.1);
        }

        .chat-messages {
            flex: 1;
            overflow-y: auto;
            padding: 12px;
            background: #fafbfc;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .chat-message {
            padding: 10px 12px;
            border-radius: 8px;
            font-size: 13px;
            line-height: 1.4;
            word-break: break-word;
        }

        .chat-message.sent {
            background: var(--primary);
            color: white;
            align-self: flex-end;
            max-width: 85%;
        }

        .chat-message.received {
            background: white;
            color: var(--text-dark);
            align-self: flex-start;
            max-width: 85%;
            border: 1px solid var(--border);
        }

        .chat-input-area {
            padding: 12px;
            border-top: 1px solid var(--border);
            display: flex;
            gap: 8px;
            flex-shrink: 0;
        }

        .chat-message-input {
            flex: 1;
            padding: 8px 12px;
            border: 1px solid var(--border);
            border-radius: 6px;
            font-size: 13px;
            resize: none;
            min-height: 36px;
            max-height: 100px;
            font-family: inherit;
        }

        .chat-message-input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(26, 35, 126, 0.1);
        }

        .chat-send-btn {
            width: 36px;
            height: 36px;
            background: var(--primary);
            color: white;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            transition: all 0.2s;
            flex-shrink: 0;
        }

        .chat-send-btn:hover {
            background: var(--primary-light);
            transform: translateY(-1px);
        }

        .chat-send-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .chat-empty {
            padding: 24px;
            text-align: center;
            color: var(--muted);
            font-size: 13px;
        }

        /* Selectores y conversaciones */
        .chat-conversations {
            flex: 1;
            overflow-y: auto;
            padding: 12px;
            background: #fafbfc;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .chat-conversation {
            padding: 12px;
            background: white;
            border: 1px solid var(--border);
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.2s;
        }

        .chat-conversation:hover {
            border-color: var(--primary);
            box-shadow: 0 2px 8px rgba(26, 35, 126, 0.1);
        }

        .chat-conversation-name {
            font-weight: 600;
            font-size: 14px;
            color: var(--text-dark);
        }

        .chat-conversation-preview {
            font-size: 12px;
            color: var(--muted);
            margin-top: 4px;
        }

        .chat-conversation-container {
            display: flex;
            flex-direction: column;
            flex: 1;
        }

        .chat-header-back {
            padding: 12px;
            border-bottom: 1px solid var(--border);
            background: white;
        }

        .chat-header-back button {
            background: none;
            border: none;
            color: var(--primary);
            cursor: pointer;
            font-size: 14px;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 6px;
            padding: 0;
        }

        .chat-header-back button:hover {
            opacity: 0.8;
        }

        .chat-messages {
            flex: 1;
            overflow-y: auto;
            padding: 12px;
            background: #fafbfc;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .chat-message-wrapper {
            display: flex;
            flex-direction: column;
            gap: 2px;
            margin-bottom: 4px;
        }

        .chat-message-wrapper.own {
            align-items: flex-end;
        }

        .chat-message-wrapper.other {
            align-items: flex-start;
        }

        .chat-message-sender {
            font-size: 11px;
            color: var(--muted);
            padding: 0 12px;
        }

        .chat-message-wrapper.own .chat-message-sender {
            text-align: right;
        }

        .chat-message {
            padding: 10px 12px;
            border-radius: 8px;
            font-size: 13px;
            line-height: 1.4;
            word-break: break-word;
            max-width: 85%;
        }

        .chat-message-wrapper.sent .chat-message,
        .chat-message-wrapper.own .chat-message {
            background: var(--primary);
            color: white;
        }

        .chat-message-wrapper.received .chat-message,
        .chat-message-wrapper.other .chat-message {
            background: white;
            color: var(--text-dark);
            border: 1px solid var(--border);
        }

        .chat-input-section {
            padding: 12px;
            border-top: 1px solid var(--border);
            display: flex;
            gap: 8px;
            flex-shrink: 0;
            background: white;
        }

        #chatInput {
            flex: 1;
            padding: 8px 12px;
            border: 1px solid var(--border);
            border-radius: 6px;
            font-size: 13px;
            resize: none;
            min-height: 36px;
            max-height: 100px;
            font-family: inherit;
        }

        #chatInput:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(26, 35, 126, 0.1);
        }

        #chatSend {
            width: 36px;
            height: 36px;
            background: var(--primary);
            color: white;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            transition: all 0.2s;
            flex-shrink: 0;
        }

        #chatSend:hover:not(:disabled) {
            background: var(--primary-light);
            transform: translateY(-1px);
        }

        #chatSend:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }
    </style>
</head>
<body>
    <!-- NAVBAR -->
    <nav class="main-navbar">
        <div class="navbar-brand">
            <i class="fas fa-clipboard-check"></i>
            <span>Auditoría de Limpieza</span>
        </div>
        <div class="navbar-menu">
        </div>
        <div class="navbar-user">
            <div class="user-info">
                <div class="user-avatar"><?php echo strtoupper(substr($user['nombre'] ?? 'U', 0, 1)); ?></div>
                <span><?php echo htmlspecialchars($user['nombre']); ?></span>
            </div>
            <button class="btn-icon" id="darkToggle" title="Modo oscuro"><i class="fas fa-moon"></i></button>
            <a href="api/logout.php" class="btn-icon" title="Cerrar sesión"><i class="fas fa-sign-out-alt"></i></a>
        </div>
    </nav>

    <!-- MAIN CONTAINER -->
    <div class="main-container">
        <!-- Cabecera -->
        <div style="margin-bottom: 24px;">
            <h1 style="margin: 0; color: var(--primary); font-size: 32px; font-weight: 700;">
                <i class="fas fa-clipboard-check"></i> Auditoría de Limpieza
            </h1>
            <p style="margin: 8px 0 0 0; color: var(--muted); font-size: 14px;">
                Revisa y valida inspecciones finalizadas
            </p>
        </div>

        <!-- Estadísticas -->
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 24px;" id="estadisticas">
            <div class="card">
                <div class="card-body" style="text-align: center;">
                    <div style="font-size: 32px; font-weight: 700; color: var(--primary);" id="stat-total">0</div>
                    <div style="color: var(--muted); font-size: 14px; margin-top: 8px;">Total Auditorías</div>
                </div>
            </div>
            <div class="card">
                <div class="card-body" style="text-align: center;">
                    <div style="font-size: 32px; font-weight: 700; color: var(--warning);" id="stat-pendientes">0</div>
                    <div style="color: var(--muted); font-size: 14px; margin-top: 8px;">Pendientes</div>
                </div>
            </div>
            <div class="card">
                <div class="card-body" style="text-align: center;">
                    <div style="font-size: 32px; font-weight: 700; color: var(--success);" id="stat-completadas">0</div>
                    <div style="color: var(--muted); font-size: 14px; margin-top: 8px;">Completadas</div>
                </div>
            </div>
            <div class="card">
                <div class="card-body" style="text-align: center;">
                    <div style="font-size: 32px; font-weight: 700; color: var(--danger);" id="stat-discrepancias">0</div>
                    <div style="color: var(--muted); font-size: 14px; margin-top: 8px;">Discrepancias</div>
                </div>
            </div>
        </div>

        <!-- Tabs -->
        <ul class="nav-tabs" role="tablist" style="display: flex; gap: 8px; border-bottom: 2px solid var(--border); margin-bottom: 24px;">
            <li style="list-style: none;">
                <a class="nav-link active" data-bs-toggle="tab" href="#tabInspecciones" style="cursor: pointer;">
                    <i class="fas fa-list"></i> Inspecciones para Auditar
                </a>
            </li>
         
        </ul>

        <!-- TAB 1: Inspecciones para Auditar -->
        <div class="tab-content">
            <div class="tab-pane fade show active" id="tabInspecciones">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-search"></i> Inspecciones Finalizadas Disponibles</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive" id="tablaInspecciones">
                            <div class="text-center py-5">
                                <div class="spinner-border" role="status"></div>
                                <p class="mt-3">Cargando...</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB 2: Mis Auditorías -->
            <div class="tab-pane fade" id="tabMisAuditorias">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-user-check"></i> Auditorías Realizadas</h5>
                    </div>
                    <div class="card-body">
                        <div id="tablaMisAuditorias">
                            <div class="text-center py-5">
                                <div class="spinner-border" role="status"></div>
                                <p class="mt-3">Cargando...</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB 3: Discrepancias -->
            <div class="tab-pane fade" id="tabDiscrepancias">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-chart-bar"></i> Resumen de Discrepancias</h5>
                    </div>
                    <div class="card-body">
                        <div id="tablaDiscrepancias">
                            <div class="text-center py-5">
                                <div class="spinner-border" role="status"></div>
                                <p class="mt-3">Cargando...</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal: Crear Auditoría -->
    <div class="modal fade" id="modalCrearAuditoria" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Nueva Auditoría</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="modalCrearBody">
                    <!-- Contenido dinámico -->
                </div>
            </div>
        </div>
    </div>

    <!-- Modal: Auditoría -->
    <div class="modal fade" id="modalEditarAuditoria" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-arrow-left"></i> Volver
                    </button>
                    
                </div>
                <div class="modal-body" id="modalEditarBody">
                    <!-- Contenido dinámico -->
                </div>
            </div>
        </div>
    </div>

    <!-- WIDGET CHATS -->
    <div class="chat-widget" id="chatWidget">
        <button id="chatToggle" class="chat-toggle" title="Mensajes">
            <i class="fas fa-comments"></i>
            <span id="chatWidgetBadge" class="chat-notification-badge" style="display: none;">0</span>
        </button>
        <div id="chatPanel" class="chat-panel">
            <div class="chat-header">
                <div class="chat-header-title">Mensajes</div>
                <div class="chat-header-buttons">
                    <button class="chat-header-btn" id="chatRefresh" title="Actualizar"><i class="fas fa-sync-alt"></i></button>
                    <button class="chat-header-btn" id="chatClose" title="Cerrar">&times;</button>
                </div>
            </div>
            
            <!-- VISTA DE SELECCIÓN DE SUPERVISOR -->
            <div id="chatSupervisorSelector" class="chat-conversations">
                <div class="chat-empty">Cargando supervisores...</div>
            </div>
            
            <!-- VISTA DE CONVERSACIÓN -->
            <div id="chatConversationView" class="chat-conversation-container" style="display: none;">
                <div class="chat-header-back">
                    <button id="chatBackBtn"><i class="fas fa-arrow-left"></i> Atrás</button>
                </div>
                <div class="chat-messages" id="chatMessages">
                    <div class="chat-empty">Cargando mensajes...</div>
                </div>
                <div class="chat-input-section">
                    <input type="text" id="chatInput" placeholder="Escribe un mensaje..." autocomplete="off" />
                    <button id="chatSend">Enviar</button>
                </div>
            </div>
        </div>
    </div>

    <!-- SCRIPTS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/auditoria-nuevo.js?v=<?php echo time(); ?>"></script>
    <script>
        // Variables globales para chat widget
        window.LOGGED_USER_ID = <?php echo intval($user['id'] ?? 0); ?>;
    </script>
    <script src="assets/js/chat-widget.js?v=<?php echo time(); ?>"></script>
    <script>
        // Dark mode toggle
        const darkToggle = document.getElementById('darkToggle');
        if (darkToggle) {
            const isDark = localStorage.getItem('darkMode') === 'true';
            if (isDark) document.body.classList.add('dark');
            
            darkToggle.addEventListener('click', () => {
                document.body.classList.toggle('dark');
                localStorage.setItem('darkMode', document.body.classList.contains('dark'));
            });
        }

        // Registrar Service Worker para PWA
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register('sw.js?v=1.0.4', { scope: '/' })
                .then(reg => {
                    console.log('✓ Service Worker registrado:', reg.scope);
                    // Verificar actualizaciones inmediatamente
                    reg.update();
                    // Verificar cada 5 minutos
                    setInterval(() => {
                        reg.update();
                    }, 5 * 60 * 1000);
                })
                .catch(err => console.log('✗ SW error:', err));
        }

        // Inicializar chat widget
        if (typeof initChatWidget === 'function') {
            initChatWidget();
        }
    </script>
</body>
</html>
