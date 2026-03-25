<?php
/**
 * init_cache.php - Cargar datos de licencia desde temp/license_cache.json
 * Retorna array con datos de licencia o valores por defecto
 */

$cacheFile = __DIR__ . '/../temp/license_cache.json';

if (file_exists($cacheFile)) {
    $cacheContent = @file_get_contents($cacheFile);
    if ($cacheContent) {
        $cache = @json_decode($cacheContent, true);
        if (is_array($cache)) {
            return array(
                'valid' => $cache['valid'] ?? false,
                'blocked' => $cache['blocked'] ?? false,
                'days_remaining' => $cache['days_remaining'] ?? 0,
                'license_type' => $cache['license_type'] ?? 'free',
                'license' => array(
                    'max_rooms' => $cache['limits']['max_rooms'] ?? 100,
                    'max_users' => $cache['limits']['max_users'] ?? 0
                ),
                'checked_at' => $cache['checked_at'] ?? time()
            );
        }
    }
}

// Valor por defecto si no existe cache
return array(
    'valid' => false,
    'blocked' => false,
    'days_remaining' => 0,
    'license_type' => 'free',
    'license' => array(
        'max_rooms' => 100,
        'max_users' => 0
    ),
    'checked_at' => time()
);
