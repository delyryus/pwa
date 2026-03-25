<?php
/**
 * manifest-handler.php
 * Sirve manifest.json con headers que previenen cache
 * Incluir rewrite rule en .htaccess: RewriteRule ^manifest.json$ manifest-handler.php [L]
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
header('Date: ' . gmdate('D, d M Y H:i:s') . ' GMT');
header('Last-Modified: ' . gmdate('D, d M Y H:i:s') . ' GMT');
header('ETag: "' . md5(time()) . '"');

// Leer y servir el manifest.json con versión actualizada y timestamp
$manifest = array(
    'name' => 'Aureo',
    'short_name' => 'Aureo',
    'description' => 'Sistema de gestión de housekeeping para hoteles - Control de habitaciones, asignaciones y mantenimiento',
    'start_url' => '/index.php?v=' . time(),
    'scope' => '/',
    'display' => 'standalone',
    'orientation' => 'portrait-primary',
    'background_color' => '#1a237e',
    'theme_color' => '#1a237e',
    'categories' => array('business', 'productivity'),
    'lang' => 'es',
    'dir' => 'ltr',
    'version' => '1.4.' . substr(time(), -3), // Versión con timestamp
    'icons' => array(
        array(
            'src' => 'assets/icons/icon-72x72.png',
            'sizes' => '72x72',
            'type' => 'image/png',
            'purpose' => 'maskable any'
        ),
        array(
            'src' => 'assets/icons/icon-96x96.png',
            'sizes' => '96x96',
            'type' => 'image/png',
            'purpose' => 'maskable any'
        ),
        array(
            'src' => 'assets/icons/icon-128x128.png',
            'sizes' => '128x128',
            'type' => 'image/png',
            'purpose' => 'maskable any'
        ),
        array(
            'src' => 'assets/icons/icon-144x144.png',
            'sizes' => '144x144',
            'type' => 'image/png',
            'purpose' => 'maskable any'
        ),
        array(
            'src' => 'assets/icons/icon-152x152.png',
            'sizes' => '152x152',
            'type' => 'image/png',
            'purpose' => 'maskable any'
        ),
        array(
            'src' => 'assets/icons/icon-192x192.png',
            'sizes' => '192x192',
            'type' => 'image/png',
            'purpose' => 'maskable any'
        ),
        array(
            'src' => 'assets/icons/icon-384x384.png',
            'sizes' => '384x384',
            'type' => 'image/png',
            'purpose' => 'maskable any'
        ),
        array(
            'src' => 'assets/icons/icon-512x512.png',
            'sizes' => '512x512',
            'type' => 'image/png',
            'purpose' => 'maskable any'
        )
    ),
    'shortcuts' => array(
        array(
            'name' => 'Mis Tareas',
            'short_name' => 'Tareas',
            'description' => 'Ver mis tareas de limpieza',
            'url' => '/mis_tareas.php',
            'icons' => array(
                array(
                    'src' => 'assets/icons/icon-192x192.png',
                    'sizes' => '192x192'
                )
            )
        ),
        array(
            'name' => 'Asignaciones',
            'short_name' => 'Asignaciones',
            'description' => 'Ver asignaciones de habitaciones',
            'url' => '/assignments.php',
            'icons' => array(
                array(
                    'src' => 'assets/icons/icon-192x192.png',
                    'sizes' => '192x192'
                )
            )
        ),
        array(
            'name' => 'Inspecciones',
            'short_name' => 'Inspecciones',
            'description' => 'Ver inspecciones de calidad',
            'url' => '/inspecciones.php',
            'icons' => array(
                array(
                    'src' => 'assets/icons/icon-192x192.png',
                    'sizes' => '192x192'
                )
            )
        )
    ),
    'screenshots' => array(
        array(
            'src' => 'assets/icons/screenshot-540x720.png',
            'sizes' => '540x720',
            'type' => 'image/png'
        ),
        array(
            'src' => 'assets/icons/screenshot-1080x1920.png',
            'sizes' => '1080x1920',
            'type' => 'image/png'
        )
    )
);

echo json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
?>
