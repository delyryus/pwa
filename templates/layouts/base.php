<?php
/**
 * templates/layouts/base.php
 * Layout base para todas las páginas
 * 
 * Variables requeridas:
 * - $pageTitle: Título de la página
 * - $currentPage: Página actual para navegación activa
 * - $auth: Instancia de Auth
 * - $content: Contenido HTML principal
 * 
 * Uso:
 * $content = ob_get_clean(); // Capturar contenido
 * include __DIR__ . '/templates/layouts/base.php';
 */

if (!isset($pageTitle)) $pageTitle = 'Aureo';
if (!isset($currentPage)) $currentPage = '';
if (!isset($auth)) $auth = Auth::getInstance();

// Obtener nombre de página para cargar CSS/JS específicos
$pageName = basename($_SERVER['SCRIPT_FILENAME'], '.php');

?><!DOCTYPE html>
<html lang="es">
<!-- Cache-Buster: <?php echo time(); ?> -->
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle); ?> - Aureo</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet"/>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link rel="manifest" href="manifest.json?v=2.0.0">
    <meta name="theme-color" content="#1a237e">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <link rel="apple-touch-icon" href="assets/icons/icon-192x192.png">
    
    <!-- CSS Global -->
    <link rel="stylesheet" href="assets/css/variables.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="assets/css/global.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="assets/css/responsive.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="assets/css/dark-mode.css?v=<?php echo time(); ?>">
    
    <!-- CSS Mobile Responsive (SOLO MÓVIL) -->
    <link rel="stylesheet" href="assets/css/mobile-responsive.css?v=<?php echo time(); ?>">
    
    <!-- CSS Navbar (Centralizado) -->
    <link rel="stylesheet" href="assets/css/navbar.css?v=<?php echo time(); ?>">
    
    <!-- CSS Dark Mode Overrides (Máxima especificidad para dark mode) -->
    <link rel="stylesheet" href="assets/css/dark-mode-overrides.css?v=<?php echo time(); ?>">
    
    <!-- CSS específica de la página (si existe) -->
    <?php 
    $pageName = basename($_SERVER['SCRIPT_FILENAME'], '.php');
    $pageCssFile = __DIR__ . '/../../assets/css/' . $pageName . '.css';
    if (file_exists($pageCssFile)): ?>
    <link rel="stylesheet" href="assets/css/<?php echo htmlspecialchars($pageName); ?>.css?v=<?php echo time(); ?>">
    <?php endif; ?>
    
    <style>
        /* Estilos inline si es necesario */
        <?php if (isset($inlineStyles)) echo $inlineStyles; ?>
    </style>
</head>
<body>
    <!-- Navbar -->
    <?php include __DIR__ . '/../partials/navbar.php'; ?>
    
    <!-- Contenido Principal -->
    <main class="main-content">
        <?php echo isset($content) ? $content : ''; ?>
    </main>
    
    <!-- Modales (fuera del contenido principal para que sean siempre visibles) -->
    <?php echo isset($modals) ? $modals : ''; ?>
    
    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/app.js"></script>
    <script src="assets/js/notification-poller.js"></script>
    <script src="assets/js/pwa-init.js"></script>
    
    <!-- Script específico de la página (si existe) -->
    <?php 
    $pageJsFile = __DIR__ . '/../../assets/js/' . $pageName . '.js';
    if (file_exists($pageJsFile)): ?>
    <script src="assets/js/<?php echo htmlspecialchars($pageName); ?>.js"></script>
    <?php endif; ?>
    
    <!-- Scripts inline si es necesario -->
    <?php if (isset($inlineScripts)): ?>
    <script>
        <?php echo $inlineScripts; ?>
    </script>
    <?php endif; ?>
</body>

</html>