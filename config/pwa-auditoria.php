<?php
/**
 * PWA CONFIG para Auditoría
 * Configuración específica para modo offline del módulo de auditoría
 */

return [
    'module' => 'auditoria',
    'name' => 'Auditoría de Limpieza',
    'description' => 'Sistema de auditoría de inspecciones de limpieza',
    
    'features' => [
        'offline_mode' => true,
        'local_storage' => true,
        'service_worker' => true,
        'push_notifications' => false,
        'background_sync' => true,
    ],
    
    'offline_capabilities' => [
        'view_completed_auditorias' => 'Ver auditorías completadas (datos locales)',
        'view_discrepancies' => 'Ver discrepancias encontradas (datos locales)',
        'draft_auditorias' => 'Guardar auditorías como borradores (sincronizar cuando haya conexión)',
    ],
    
    'cache_strategy' => [
        'pages' => 'network-first', // auditoria.php siempre intenta cargar desde red
        'api_endpoints' => 'network-first', // APIs intenta red primero, fallback a cache
        'assets' => 'cache-first', // JS, CSS, iconos primero desde cache
    ],
    
    'sync_queues' => [
        'completed_auditorias' => 'Cola de auditorías completadas para sincronizar',
        'discrepancies_logged' => 'Cola de discrepancias para sincronizar',
    ],
];
?>
