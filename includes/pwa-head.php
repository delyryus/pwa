<?php
/**
 * includes/pwa-head.php
 * Meta tags y links necesarios para PWA
 * Incluir este archivo en el <head> de todas las páginas
 * 
 * Uso: <?php include __DIR__ . '/includes/pwa-head.php'; ?>
 */

// Obtener el nombre del sistema de la configuración si está disponible
$pwaSistemaNombre = 'Aureo';
$pwaThemeColor = '#1a237e';
$pwaBasePath = '/';

if (class_exists('Config')) {
    $configInstance = Config::getInstance();
    $pwaSistemaNombre = $configInstance->get('sistema_nombre', 'Aureo');
}
?>
    <!-- PWA Meta Tags -->
    <meta name="theme-color" content="<?php echo $pwaThemeColor; ?>">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="<?php echo htmlspecialchars($pwaSistemaNombre); ?>">
    <meta name="application-name" content="<?php echo htmlspecialchars($pwaSistemaNombre); ?>">
    <meta name="msapplication-TileColor" content="<?php echo $pwaThemeColor; ?>">
    <meta name="msapplication-config" content="assets/icons/browserconfig.xml">
    <meta name="format-detection" content="telephone=no">
    
    <!-- Manifest with cache busting -->
    <link rel="manifest" href="manifest-handler.php?v=<?php echo time(); ?>">
    
    <!-- Favicons -->
    <link rel="icon" type="image/png" sizes="32x32" href="assets/icons/icon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="assets/icons/icon-16x16.png">
    <link rel="shortcut icon" href="assets/icons/favicon.ico">
    
    <!-- Apple Touch Icons -->
    <link rel="apple-touch-icon" href="assets/icons/icon-180x180.png">
    <link rel="apple-touch-icon" sizes="152x152" href="assets/icons/icon-152x152.png">
    <link rel="apple-touch-icon" sizes="180x180" href="assets/icons/icon-180x180.png">
    <link rel="apple-touch-icon" sizes="167x167" href="assets/icons/icon-167x167.png">
    
    <!-- Apple Splash Screens -->
    <link rel="apple-touch-startup-image" href="assets/icons/splash-640x1136.png" media="(device-width: 320px) and (device-height: 568px) and (-webkit-device-pixel-ratio: 2)">
    <link rel="apple-touch-startup-image" href="assets/icons/splash-750x1334.png" media="(device-width: 375px) and (device-height: 667px) and (-webkit-device-pixel-ratio: 2)">
    <link rel="apple-touch-startup-image" href="assets/icons/splash-1242x2208.png" media="(device-width: 414px) and (device-height: 736px) and (-webkit-device-pixel-ratio: 3)">
    <link rel="apple-touch-startup-image" href="assets/icons/splash-1125x2436.png" media="(device-width: 375px) and (device-height: 812px) and (-webkit-device-pixel-ratio: 3)">
    
    <!-- Microsoft Tiles -->
    <meta name="msapplication-TileImage" content="<?php echo $pwaBasePath; ?>/assets/icons/icon-144x144.png">
    
    <!-- PWA Styles for offline indicator -->
    <style>
        /* Indicador offline */
        body.offline::before {
            content: "Sin conexión";
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            background: linear-gradient(135deg, #f39c12, #e67e22);
            color: white;
            text-align: center;
            padding: 8px;
            font-size: 13px;
            font-weight: 600;
            z-index: 10001;
        }
        
        body.offline .main-navbar,
        body.offline .main-header {
            margin-top: 36px;
        }
        
        /* Ajuste cuando está en modo standalone - Sin padding que corte contenido */
        body.pwa-standalone {
            padding-bottom: env(safe-area-inset-bottom);
            /* Nota: padding-top removido para no cortar tarjetas, se maneja en navbar */
        }
        
        /* Ocultar elementos específicos en PWA */
        body.pwa-standalone .hide-in-pwa {
            display: none !important;
        }
    </style>
    
    <!-- PWA Update Check - Fuerza actualización de Service Worker y limpia caches antiguos -->
    <script src="assets/js/pwa-update-check.js" async></script>