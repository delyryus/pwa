<?php
/**
 * license_status_widget.php - Widget de estado de licencia
 * Integrado discretamente en el header
 */

$maxRooms = $maxRooms ?? 100;
$cachedAt = $cachedAt ?? "unknown";
?>
<style>
.license-info-badge {
    display: inline-block;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 8px 16px;
    border-radius: 20px;
    font-size: 12px;
    margin: 0 10px;
    font-weight: 500;
}

.license-info-value {
    font-size: 18px;
    font-weight: bold;
    display: block;
}

.license-info-label {
    font-size: 10px;
    opacity: 0.9;
}

@media (max-width: 768px) {
    .license-info-badge {
        padding: 6px 12px;
        font-size: 11px;
        margin: 0 5px;
    }
    
    .license-info-value {
        font-size: 16px;
    }
}
</style>

<div class="license-info-badge">
    <div class="license-info-label">Limite de habitaciones:</div>
    <div class="license-info-value"><?php echo htmlspecialchars($maxRooms); ?></div>
</div>
