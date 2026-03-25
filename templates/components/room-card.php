<?php
/**
 * templates/components/room-card.php
 * Card de habitación reutilizable
 * 
 * Parámetros:
 * - $room: Array con datos de la habitación
 * - $onclick: Función onclick (opcional)
 * - $clickable: true/false para permitir click (default: true)
 */

$room = $room ?? array();
$roomNumber = htmlspecialchars($room['roomNumber'] ?? '');
$roomType = htmlspecialchars($room['roomType'] ?? '');
$housekeeping = strtoupper($room['housekeeping'] ?? '');
$foStatus = strtoupper($room['foStatus'] ?? '');
$floor = htmlspecialchars($room['floor'] ?? '');
$onclick = $onclick ?? '';
$clickable = $clickable ?? true;

// Determinar clase de status
$statusClass = '';
if ($housekeeping === 'DI' || $housekeeping === 'DIRTY') $statusClass = 'status-di';
elseif ($housekeeping === 'CL' || $housekeeping === 'CLEAN') $statusClass = 'status-cl';
elseif ($housekeeping === 'INS' || $housekeeping === 'IP' || $housekeeping === 'INSPECTED') $statusClass = 'status-ins';
elseif ($housekeeping === 'PU' || $housekeeping === 'PICKUP') $statusClass = 'status-pu';
elseif ($housekeeping === 'OO' || $housekeeping === 'OOS') $statusClass = 'status-oo';

// Clase por FO status
$foClass = '';
if ($foStatus === 'OCC' || $foStatus === 'OCCUPIED') $foClass = 'fo-occ';
elseif ($foStatus === 'VAC' || $foStatus === 'VACANT') $foClass = 'fo-vac';

$cardClass = $clickable ? 'room-card ' : 'room-card ';
$cardClass .= $statusClass . ' ' . $foClass;
$style = $clickable ? 'cursor: pointer;' : '';
?>

<div class="<?php echo trim($cardClass); ?>" style="<?php echo $style; ?>" <?php echo $clickable && $onclick ? 'onclick="' . $onclick . '"' : ''; ?>>
    <div class="room-number"><?php echo $roomNumber; ?></div>
    <div class="room-type"><?php echo $roomType; ?></div>
    
    <div class="room-badges">
        <?php if ($foStatus): ?>
        <span class="room-badge badge-fo-<?php echo strtolower($foStatus); ?>">
            <?php echo $foStatus === 'OCC' || $foStatus === 'OCCUPIED' ? 'OCC' : 'VAC'; ?>
        </span>
        <?php endif; ?>
        
        <?php if ($housekeeping): ?>
        <span class="room-badge badge-hk-<?php echo strtolower($housekeeping); ?>">
            <?php echo substr($housekeeping, 0, 3); ?>
        </span>
        <?php endif; ?>
    </div>
    
    <?php if ($floor): ?>
    <div class="room-floor"><?php echo $floor; ?></div>
    <?php endif; ?>
</div>
