<?php
/**
 * index.php - Dashboard Housekeeping con info de huésped
 * REFACTORIZADO: Usando template system centralizado (Phase 1)
 * 
 * Cambios:
 * - Usa templates/layouts/base.php como layout principal
 * - Usa includes/TemplateHelper.php para componentes
 * - CSS centralizado en assets/css/ (variables, global, responsive, dark-mode)
 * - Elimina 800+ líneas de CSS duplicado
 */

require_once __DIR__ . '/includes/Auth.php';
require_once __DIR__ . '/includes/Config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/TemplateHelper.php';

// Cargar cache de licencia
$licenseCache = @include __DIR__ . '/api/init_cache.php';
$maxRooms = (is_array($licenseCache) && isset($licenseCache['license']['max_rooms'])) 
    ? intval($licenseCache['license']['max_rooms']) 
    : 100;

if (!$maxRooms || $maxRooms <= 0) {
    $maxRooms = 100;
}

$auth = Auth::getInstance();
$auth->requireAuth('login.php');

// Control de acceso
if ($auth->isCamarista() && !$auth->isSupervisor()) {
    header('Location: mis_tareas.php');
    exit;
} elseif ($auth->isMantenimiento() && !$auth->isSupervisor()) {
    header('Location: mis_tickets.php');
    exit;
} elseif ($auth->isAuditor() && !$auth->isSupervisor()) {
    header('Location: auditoria.php');
    exit;
}

$user = $auth->getUser();
$config = Config::getInstance();
$db = Database::getInstance();

// Función para fetch seguro
function safe_fetch_api($url) {
    $ctx = stream_context_create(array('http' => array('timeout' => 5)));
    $resp = @file_get_contents($url, false, $ctx);
    if ($resp !== false) return $resp;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 6);
        $out = curl_exec($ch);
        curl_close($ch);
        return $out;
    }
    return false;
}

function parse_hk_xml_to_rooms($xmlString) {
    $rooms = array();
    libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    if (!@$dom->loadXML($xmlString)) return $rooms;
    $xp = new DOMXPath($dom);
    $nodes = $xp->query("//*[local-name()='HKRoomStatus' or local-name()='HouseKeepingRoomStatus' or local-name()='HKRoom']");
    foreach ($nodes as $node) {
        if (!($node instanceof DOMElement)) continue;
        $get = function($names) use ($xp, $node) {
            foreach ((array)$names as $n) {
                if ($node->hasAttribute($n)) {
                    $v = trim($node->getAttribute($n));
                    if ($v !== '') return $v;
                }
                $val = $xp->evaluate("string(.//*[local-name()='{$n}'][1])", $node);
                if ($val !== null && trim($val) !== '') return trim($val);
            }
            return '';
        };
        $roomNumber = $get(array('RoomNumber','Room','Number','Code'));
        if ($roomNumber === '') continue;
        $rooms[] = array(
            'roomNumber' => $roomNumber,
            'roomStatus' => strtoupper($get(array('RoomStatus','roomStatus','RoomStatusCode'))),
            'housekeeping' => strtoupper($get(array('HouseKeepingStatus','HousekeepingStatus','HKStatus','Housekeeping'))),
            'foStatus' => strtoupper($get(array('FrontOfficeStatus','FOStatus','FrontOffice','FO'))),
            'roomType' => $get(array('RoomType','Type','RoomTypeCode')),
            'roomClass' => $get(array('RoomClass','Class')),
            'floor' => ltrim($get(array('Floor','RoomFloor','FloorNumber')),"0"),
            'reservationStatus' => $get(array('ReservationStatus','ResStatus','Reservation')),
            'dnd' => $get(array('DND','DoNotDisturb','DoNotDisturbFlag')),
        );
    }
    return $rooms;
}

// Fetch y parse
$raw = null;

try {
    ob_start();
    $rawJson = include __DIR__ . '/api/fetch_data_internal.php';
    ob_end_clean();
    
    if ($rawJson && is_string($rawJson)) {
        $raw = $rawJson;
    }
} catch (Exception $e) {
    ob_end_clean();
    $raw = null;
}

if (!$raw) {
    $apiUrl = 'http://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['SCRIPT_NAME']) . '/api/fetch_data.php';
    $raw = safe_fetch_api($apiUrl);
    if ($raw === false) $raw = @file_get_contents(__DIR__.'/api/fetch_data.php');
}

$rooms = array();
if ($raw !== false && trim($raw) !== '') {
    $maybeJson = @json_decode($raw, true);
    if (is_array($maybeJson)) {
        if (isset($maybeJson['rooms']) && is_array($maybeJson['rooms'])) $rooms = $maybeJson['rooms'];
        elseif (isset($maybeJson[0])) $rooms = $maybeJson;
        else $rooms = parse_hk_xml_to_rooms($raw);
    } else {
        $rooms = parse_hk_xml_to_rooms($raw);
    }
}

// Normalizar datos
$normalizedRooms = array();
foreach($rooms as $r){
    $floor = (string)(isset($r['floor']) ? $r['floor'] : '');
    if ($floor === '' && isset($r['roomNumber'])) {
        if (preg_match('/^0*([0-9]+)/', $r['roomNumber'], $m)) {
            $floor = strlen($m[1]) >= 3 ? substr($m[1], 0, -2) : substr($m[1], 0, 1);
        }
    }
    $normalizedRooms[] = array(
        'roomNumber' => (string)(isset($r['roomNumber']) ? $r['roomNumber'] : ''),
        'roomStatus' => strtoupper(trim(isset($r['roomStatus']) ? $r['roomStatus'] : (isset($r['housekeeping']) ? $r['housekeeping'] : ''))),
        'housekeeping' => strtoupper(trim(isset($r['housekeeping']) ? $r['housekeeping'] : '')),
        'foStatus' => strtoupper(trim(isset($r['foStatus']) ? $r['foStatus'] : '')),
        'roomType' => isset($r['roomType']) ? $r['roomType'] : '',
        'roomClass' => isset($r['roomClass']) ? $r['roomClass'] : '',
        'floor' => $floor,
        'reservationStatus' => isset($r['reservationStatus']) ? $r['reservationStatus'] : '',
        'dnd' => (string)(isset($r['dnd']) ? $r['dnd'] : ''),
        'lastCheckOutDate' => isset($r['lastCheckOutDate']) ? $r['lastCheckOutDate'] : '',
        'nextReservationDate' => isset($r['nextReservationDate']) ? $r['nextReservationDate'] : '',
    );
}

// Contadores
$count = array('VAC'=>0,'OCC'=>0,'DI'=>0,'CL'=>0,'IP'=>0,'PU'=>0,'OO'=>0,'DND'=>0);
foreach($normalizedRooms as $r){
    $fo = $r['foStatus'];
    $rs = $r['roomStatus'] ? $r['roomStatus'] : $r['housekeeping'];
    if ($fo === 'OCC' || $fo === 'OCCUPIED') $count['OCC']++;
    elseif ($fo === 'VAC' || $fo === 'VACANT') $count['VAC']++;
    if ($rs === 'DI' || $rs === 'DIRTY') $count['DI']++;
    if ($rs === 'CL' || $rs === 'CLEAN') $count['CL']++;
    if ($rs === 'IP' || $rs === 'INS' || $rs === 'INSPECTED') $count['IP']++;
    if ($rs === 'PU' || $rs === 'PICKUP') $count['PU']++;
    if ($rs === 'OO' || $rs === 'OOS' || $rs === 'OUTOFORDER' || $rs === 'OUT_OF_ORDER') $count['OO']++;
    if (strtoupper($r['dnd']) === 'Y') $count['DND']++;
}

// Ordenar por piso y número
usort($normalizedRooms, function($a, $b){
    $fa = intval($a['floor']);
    $fb = intval($b['floor']);
    if ($fa != $fb) return $fa - $fb;
    return intval(preg_replace('/\D/', '', $a['roomNumber'])) - intval(preg_replace('/\D/', '', $b['roomNumber']));
});

// Limitar por licencia
if ($maxRooms && count($normalizedRooms) > $maxRooms) {
    $normalizedRooms = array_slice($normalizedRooms, 0, $maxRooms);
}

$sistemaNombre = $config->get('sistema_nombre', 'Aureo');

// ===== INICIAR BUFFER PARA CONTENIDO =====
ob_start();
?>

<div class="main-container">
    <!-- SUMMARY KPIs -->
    <div class="summary-panel" id="summaryPanel">
        <div class="kpi-box kpi-vac" data-type="fo" data-value="VAC">
            <div class="kpi-icon"><i class="fas fa-door-open"></i></div>
            <div class="kpi-value"><?php echo $count['VAC']; ?></div>
            <div class="kpi-title">Vacantes</div>
        </div>
        <div class="kpi-box kpi-occ" data-type="fo" data-value="OCC">
            <div class="kpi-icon"><i class="fas fa-user"></i></div>
            <div class="kpi-value"><?php echo $count['OCC']; ?></div>
            <div class="kpi-title">Ocupadas</div>
        </div>
        <div class="kpi-box kpi-di" data-type="hk" data-value="DI">
            <div class="kpi-icon"><i class="fas fa-broom"></i></div>
            <div class="kpi-value"><?php echo $count['DI']; ?></div>
            <div class="kpi-title">Sucias</div>
        </div>
        <div class="kpi-box kpi-cl" data-type="hk" data-value="CL">
            <div class="kpi-icon"><i class="fas fa-soap"></i></div>
            <div class="kpi-value"><?php echo $count['CL']; ?></div>
            <div class="kpi-title">Limpias</div>
        </div>
        <div class="kpi-box kpi-ip" data-type="hk" data-value="IP">
            <div class="kpi-icon"><i class="fas fa-check-double"></i></div>
            <div class="kpi-value"><?php echo $count['IP']; ?></div>
            <div class="kpi-title">Inspeccionadas</div>
        </div>
        <?php if ($count['PU'] > 0): ?>
        <div class="kpi-box kpi-pu" data-type="hk" data-value="PU">
            <div class="kpi-icon"><i class="fas fa-spinner"></i></div>
            <div class="kpi-value"><?php echo $count['PU']; ?></div>
            <div class="kpi-title">En Progreso</div>
        </div>
        <?php endif; ?>
        <div class="kpi-box kpi-oo" data-type="hk" data-value="OO">
            <div class="kpi-icon"><i class="fas fa-ban"></i></div>
            <div class="kpi-value"><?php echo $count['OO']; ?></div>
            <div class="kpi-title">Fuera Servicio</div>
        </div>
        <?php if ($count['DND'] > 0): ?>
        <div class="kpi-box kpi-dnd" data-type="dnd" data-value="Y">
            <div class="kpi-icon"><i class="fas fa-bell-slash"></i></div>
            <div class="kpi-value"><?php echo $count['DND']; ?></div>
            <div class="kpi-title">No Molestar</div>
        </div>
        <?php endif; ?>
        <div class="kpi-box" style="background: linear-gradient(135deg, #1976d2 0%, #1565c0 100%); color: white; border: 2px solid rgba(255,255,255,0.3);">
            <div class="kpi-icon" style="font-size: 14px; font-weight: bold; opacity: 0.9;">LICENCIA</div>
            <div class="kpi-value"><?php echo count($normalizedRooms); ?>/<?php echo ($maxRooms === 0 || $maxRooms === '0') ? '∞' : htmlspecialchars((string)$maxRooms); ?></div>
            <div class="kpi-title" style="color: white;">Habitaciones Disponibles</div>
        </div>
    </div>

    <!-- FILTERS -->
    <div class="filters-panel">
        <div class="filter-group">
            <label><i class="fas fa-door-closed"></i></label>
            <select id="filterRoom">
                <option value="">Todas las habitaciones</option>
            </select>
        </div>
        <div class="filter-group">
            <label><i class="fas fa-filter"></i></label>
            <select id="filterStatus">
                <option value="">Todos los estados</option>
            </select>
        </div>
        <div class="filter-group">
            <label><i class="fas fa-building"></i></label>
            <select id="filterFloor">
                <option value="">Todos los pisos</option>
            </select>
        </div>
        <button class="btn-refresh" onclick="location.reload()">
            <i class="fas fa-sync-alt"></i> Actualizar
        </button>
    </div>

    <!-- ROOMS GRID -->
    <div class="rooms-grid" id="roomsGrid">
        <?php foreach ($normalizedRooms as $r): 
            $rs = $r['roomStatus'] ? $r['roomStatus'] : $r['housekeeping'];
            $fo = $r['foStatus'];
            $statusClass = '';
            if ($rs === 'DI' || $rs === 'DIRTY') $statusClass = 'status-di';
            elseif ($rs === 'CL' || $rs === 'CLEAN') $statusClass = 'status-cl';
            elseif ($rs === 'IP' || $rs === 'INS' || $rs === 'INSPECTED') $statusClass = 'status-ins';
            elseif ($rs === 'PU' || $rs === 'PICKUP') $statusClass = 'status-pu';
            elseif ($rs === 'OO' || $rs === 'OOS' || $rs === 'OUTOFORDER' || $rs === 'OUT_OF_ORDER') $statusClass = 'status-oo';
            
            $foClass = '';
            if ($fo === 'OCC' || $fo === 'OCCUPIED') $foClass = 'fo-occ';
            elseif ($fo === 'VAC' || $fo === 'VACANT') $foClass = 'fo-vac';
        ?>
        <div class="room-card <?php echo $statusClass; ?> <?php echo $foClass; ?>" 
             data-room="<?php echo htmlspecialchars($r['roomNumber']); ?>"
             data-hk="<?php echo htmlspecialchars($rs); ?>"
             data-fo="<?php echo htmlspecialchars($fo); ?>"
             data-floor="<?php echo htmlspecialchars($r['floor']); ?>"
             onclick="openRoomModal('<?php echo htmlspecialchars($r['roomNumber']); ?>')">
            
            <div class="room-floor">P<?php echo htmlspecialchars($r['floor'] ?: '?'); ?></div>
            <div class="room-number"><?php echo htmlspecialchars($r['roomNumber']); ?></div>
            <div class="room-type"><?php echo htmlspecialchars($r['roomType'] ?: 'STD'); ?></div>
            <div class="room-badges">
                <?php if ($fo === 'OCC' || $fo === 'OCCUPIED'): ?>
                <span class="room-badge badge-fo-occ">OCC</span>
                <?php elseif ($fo === 'VAC' || $fo === 'VACANT'): ?>
                <span class="room-badge badge-fo-vac">VAC</span>
                <?php endif; ?>
                
                <?php if ($rs === 'DI' || $rs === 'DIRTY'): ?>
                <span class="room-badge badge-hk-di">SUCIA</span>
                <?php elseif ($rs === 'CL' || $rs === 'CLEAN'): ?>
                <span class="room-badge badge-hk-cl">LIMPIA</span>
                <?php elseif ($rs === 'IP' || $rs === 'INS' || $rs === 'INSPECTED'): ?>
                <span class="room-badge badge-hk-ins">INSP</span>
                <?php elseif ($rs === 'PU' || $rs === 'PICKUP'): ?>
                <span class="room-badge badge-hk-pu">EN PROG</span>
                <?php elseif ($rs === 'OO' || $rs === 'OOS' || $rs === 'OUTOFORDER' || $rs === 'OUT_OF_ORDER'): ?>
                <span class="room-badge badge-hk-oo">OOS</span>
                <?php endif; ?>
                
                <?php if (strtoupper($r['dnd']) === 'Y'): ?>
                <span class="room-badge badge-dnd">DND</span>
                <?php endif; ?>
            </div>
            <div class="room-dates" id="dates-<?php echo htmlspecialchars($r['roomNumber']); ?>">
                <?php 
                // Para ocupadas: las fechas se cargarán vía JavaScript desde api/room_details.php
                // Para vacantes: mostrar próxima reserva
                if ($fo !== 'OCC' && $fo !== 'OCCUPIED'): 
                    if ($r['nextReservationDate']): ?>
                    <div class="room-date"><i class="fas fa-sign-in-alt"></i> <?php echo date('M d', strtotime($r['nextReservationDate'])); ?></div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- CSS específico para index.php -->
<style>
    /* KPI styles específicos */
    .kpi-box { 
        background: #f8f9fc; 
        padding: 16px 24px; 
        border-radius: 10px; 
        min-width: 120px; 
        text-align: center; 
        cursor: pointer; 
        transition: all 0.25s ease; 
        border: 2px solid transparent; 
    }
    .kpi-box:hover { 
        transform: translateY(-2px); 
        box-shadow: 0 4px 12px rgba(0,0,0,0.1); 
    }
    .kpi-box.active { 
        border-color: var(--primary); 
        background: #e8eaf6; 
    }
    .kpi-icon { font-size: 20px; margin-bottom: 6px; }
    .kpi-value { font-size: 28px; font-weight: 800; color: var(--text-dark); }
    .kpi-title { font-size: 11px; font-weight: 600; color: var(--muted); text-transform: uppercase; letter-spacing: 0.5px; }
    .kpi-vac { border-left: 4px solid var(--success); }
    .kpi-occ { border-left: 4px solid var(--primary); }
    .kpi-di { border-left: 4px solid var(--warning); }
    .kpi-cl { border-left: 4px solid #17a2b8; }
    
    /* Modal override - asegurar que sea siempre visible */
    #roomModal {
        display: none !important;
        position: fixed !important;
        top: 0 !important;
        left: 0 !important;
        right: 0 !important;
        bottom: 0 !important;
        width: 100vw !important;
        height: 100vh !important;
        background: rgba(0, 0, 0, 0.5) !important;
        z-index: 9999 !important;
        align-items: center !important;
        justify-content: center !important;
        overflow: auto !important;
    }
    
    #roomModal.active {
        display: flex !important;
    }
    
    #roomModal .modal {
        position: relative !important;
        background: white !important;
        border-radius: 8px !important;
        width: 90% !important;
        max-width: 600px !important;
        max-height: 80vh !important;
        overflow-y: auto !important;
        box-shadow: 0 10px 40px rgba(0, 0, 0, 0.3) !important;
        z-index: 10000 !important;
    }
    .kpi-ip { border-left: 4px solid var(--success); }
    .kpi-pu { border-left: 4px solid #6f42c1; }
    .kpi-oo { border-left: 4px solid var(--danger); }
    .kpi-dnd { border-left: 4px solid #e83e8c; }

    /* Room card styles específicos */
    .room-card { 
        background: var(--card-bg); 
        border-radius: 12px; 
        padding: 16px; 
        cursor: pointer; 
        transition: all 0.25s ease; 
        box-shadow: 0 2px 8px rgba(0,0,0,0.06); 
        border: 2px solid transparent; 
        position: relative; 
        overflow: hidden; 
    }
    .room-card:hover { 
        transform: translateY(-4px); 
        box-shadow: 0 8px 25px rgba(0,0,0,0.12); 
    }
    .room-card::before { 
        content: ''; 
        position: absolute; 
        top: 0; 
        left: 0; 
        right: 0; 
        height: 4px; 
    }
    .room-card.status-di::before { background: var(--warning); }
    .room-card.status-cl::before { background: #17a2b8; }
    .room-card.status-ins::before { background: var(--success); }
    .room-card.status-pu::before { background: #6f42c1; }
    .room-card.status-oo::before { background: var(--danger); }
    .room-card.fo-occ { border-color: rgba(26, 35, 126, 0.3); }
    .room-card.fo-vac { border-color: rgba(40, 167, 69, 0.3); }

    /* Guest card styles */
    .guest-card { 
        background: linear-gradient(135deg, #e8eaf6, #c5cae9); 
        padding: 16px; 
        border-radius: 10px; 
        margin-bottom: 16px; 
    }
    .guest-card h3 { 
        margin: 0 0 10px; 
        font-size: 16px; 
        color: var(--primary); 
    }
    .guest-details { 
        font-size: 13px; 
        color: #555; 
        line-height: 1.8; 
    }
    .vacant-card { 
        background: #d4edda; 
        color: #155724; 
        padding: 16px; 
        border-radius: 10px; 
        margin-bottom: 16px; 
        text-align: center; 
    }

    /* Responsive */
    @media (max-width: 768px) {
        .summary-panel { 
            flex-direction: column; 
        }
        .filters-panel { 
            flex-direction: column; 
            gap: 12px; 
        }
        .btn-refresh { 
            margin-left: 0; 
        }
        .rooms-grid { 
            grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); 
        }
        .room-number { 
            font-size: 26px; 
        }
    }
</style>

<script>
const rooms = <?php echo json_encode($normalizedRooms, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP); ?>;
let currentRoom = null;
const CACHE_EXPIRY = 10 * 60 * 1000;
let cacheUpdateTimer = null;

// Modal
function openModal(id) {
    var modal = document.getElementById(id);
    if (!modal) return;
    modal.classList.add('active');
}

function closeModal(id) {
    var modal = document.getElementById(id);
    if (modal) {
        modal.classList.remove('active');
    }
}

function openRoomModal(roomNumber) {
    currentRoom = roomNumber;
    var modalNumber = document.getElementById('modalRoomNumber');
    var modalBody = document.getElementById('modalBody');
    
    if (modalNumber) modalNumber.textContent = roomNumber;
    if (modalBody) modalBody.innerHTML = '<div class="loading"><i class="fas fa-spinner fa-spin"></i> Cargando...</div>';
    
    // Abrir modal
    var modal = document.getElementById('roomModal');
    if (modal) {
        modal.classList.add('active');
    }
    
    fetch('api/room_details.php?room=' + encodeURIComponent(roomNumber))
        .then(function(r) { 
            if (!r.ok) throw new Error('HTTP ' + r.status);
            return r.json(); 
        })
        .then(function(data) {
            renderRoomModal(data);
        })
        .catch(function(err) {
            console.error('❌ Error:', err);
            renderRoomModal({ success: false });
        });
}

function renderRoomModal(data) {
    var localRoom = rooms.find(function(r) { return r.roomNumber === currentRoom; });
    var currentHK = localRoom ? (localRoom.roomStatus || localRoom.housekeeping) : '';
    var currentFO = localRoom ? localRoom.foStatus : '';
    
    var estadoHK = currentHK;
    if (currentHK === 'DI' || currentHK === 'DIRTY') estadoHK = 'Sucia';
    else if (currentHK === 'CL' || currentHK === 'CLEAN') estadoHK = 'Limpia';
    else if (currentHK === 'IP' || currentHK === 'INS' || currentHK === 'INSPECTED') estadoHK = 'Inspeccionada';
    else if (currentHK === 'PU' || currentHK === 'PICKUP') estadoHK = 'En Progreso';
    else if (currentHK === 'OO' || currentHK === 'OOS' || currentHK === 'OUT_OF_ORDER') estadoHK = 'Fuera de Servicio';
    
    var estadoFO = currentFO;
    if (currentFO === 'OCC' || currentFO === 'OCCUPIED') estadoFO = 'Ocupada';
    else if (currentFO === 'VAC' || currentFO === 'VACANT') estadoFO = 'Vacante';
    
    var html = '';
    var guestName = (data && data.guest && data.guest.fullName) ? data.guest.fullName : null;
    
    if (currentFO === 'OCC' || currentFO === 'OCCUPIED') {
        html += '<div class="guest-card"><h3><i class="fas fa-user"></i> ' + (guestName ? escapeHtml(guestName) : 'Habitación Ocupada') + '</h3>';
        if (data && data.reservation) {
            html += '<div class="guest-details">';
            if (data.reservation.status) html += '<i class="fas fa-info-circle"></i> Estado: ' + escapeHtml(data.reservation.status) + '<br>';
            if (data.reservation.arrivalDate) html += '<i class="fas fa-calendar-check"></i> Check-in: ' + formatDate(data.reservation.arrivalDate) + '<br>';
            if (data.reservation.departureDate) html += '<i class="fas fa-calendar-xmark"></i> Salida: ' + formatDate(data.reservation.departureDate) + '<br>';
            html += '</div>';
        } else {
            html += '<div class="guest-details"><i class="fas fa-info-circle"></i> Información de reserva no disponible</div>';
        }
        html += '</div>';
    } else {
        html += '<div class="vacant-card"><i class="fas fa-door-open" style="font-size:24px;"></i>';
        html += '<p style="margin:8px 0 0;font-weight:600;">Habitación Disponible</p></div>';
    }
    
    html += '<div class="detail-section"><h4><i class="fas fa-info-circle"></i> Estado Actual</h4>';
    html += '<div class="detail-grid">';
    html += '<div class="detail-item"><div class="label">Front Office</div><div class="value">' + estadoFO + '</div></div>';
    html += '<div class="detail-item"><div class="label">Housekeeping</div><div class="value">' + estadoHK + '</div></div>';
    if (localRoom) {
        html += '<div class="detail-item"><div class="label">Tipo</div><div class="value">' + (localRoom.roomType || 'N/A') + '</div></div>';
        html += '<div class="detail-item"><div class="label">Piso</div><div class="value">' + (localRoom.floor || 'N/A') + '</div></div>';
    }
    html += '</div></div>';
    
    if (localRoom && (localRoom.lastCheckOutDate || localRoom.nextReservationDate)) {
        html += '<div class="detail-section"><h4><i class="fas fa-calendar-alt"></i> Fechas</h4>';
        html += '<div class="detail-grid">';
        if (localRoom.lastCheckOutDate) {
            var checkoutDate = new Date(localRoom.lastCheckOutDate);
            var checkoutFormatted = checkoutDate.toLocaleDateString('es-ES', { day: '2-digit', month: 'short', year: 'numeric' });
            html += '<div class="detail-item"><div class="label"><i class="fas fa-sign-out-alt"></i> Último Checkout</div><div class="value">' + checkoutFormatted + '</div></div>';
        }
        if (localRoom.nextReservationDate) {
            var nextDate = new Date(localRoom.nextReservationDate);
            var nextFormatted = nextDate.toLocaleDateString('es-ES', { day: '2-digit', month: 'short', year: 'numeric' });
            html += '<div class="detail-item"><div class="label"><i class="fas fa-sign-in-alt"></i> Próxima Reserva</div><div class="value">' + nextFormatted + '</div></div>';
        }
        html += '</div></div>';
    }
    
    html += '<div class="detail-section"><h4><i class="fas fa-user-check"></i> Asignación de Hoy</h4>';
    if (data && data.camarista) {
        var estadoAsig = data.asignacion ? data.asignacion.estado : '';
        var estadoTexto = estadoAsig;
        var estadoClase = '';
        if (estadoAsig === 'pendiente') { estadoTexto = 'Pendiente'; estadoClase = 'badge-warning'; }
        else if (estadoAsig === 'en_progreso') { estadoTexto = 'En Progreso'; estadoClase = 'badge-info'; }
        else if (estadoAsig === 'completada') { estadoTexto = 'Completada'; estadoClase = 'badge-primary'; }
        else if (estadoAsig === 'supervisada') { estadoTexto = 'Supervisada'; estadoClase = 'badge-success'; }
        
        html += '<div class="camarista-card">';
        html += '<div class="camarista-avatar">' + (data.camarista.foto ? '<img src="' + escapeHtml(data.camarista.foto) + '" alt="">' : '<i class="fas fa-user"></i>') + '</div>';
        html += '<div class="camarista-info">';
        html += '<div class="camarista-nombre">' + escapeHtml(data.camarista.nombre) + '</div>';
        if (estadoTexto) html += '<span class="asignacion-badge ' + estadoClase + '">' + estadoTexto + '</span>';
        if (data.asignacion && data.asignacion.hora_inicio) html += '<div class="camarista-tiempo"><i class="fas fa-clock"></i> Inicio: ' + data.asignacion.hora_inicio.substring(0, 5) + '</div>';
        if (data.asignacion && data.asignacion.hora_fin) html += '<div class="camarista-tiempo"><i class="fas fa-flag-checkered"></i> Fin: ' + data.asignacion.hora_fin.substring(0, 5) + '</div>';
        html += '</div></div>';
    } else {
        html += '<div class="no-asignacion"><i class="fas fa-user-slash"></i><p>Sin camarista asignada</p><a href="assignments.php" class="btn-asignar"><i class="fas fa-plus"></i> Ir a Asignaciones</a></div>';
    }
    html += '</div>';
    
    var modalBody = document.getElementById('modalBody');
    if (modalBody) {
        modalBody.innerHTML = html;
    }
}

// Utilidades
function escapeHtml(s) {
    if (!s) return '';
    return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

function formatDate(d) {
    if (!d) return '';
    try {
        var date = new Date(d);
        return date.toLocaleDateString('es-AR');
    } catch (e) {
        return d;
    }
}

// === FUNCIONES DE FILTROS ===
function populateFilters() {
    console.log('📋 Poblando filtros...');
    var roomSel = document.getElementById('filterRoom');
    var statusSel = document.getElementById('filterStatus');
    var floorSel = document.getElementById('filterFloor');
    
    if (!roomSel || !statusSel || !floorSel) {
        return;
    }
    
    var roomNums = [], statuses = [], floors = [];
    
    rooms.forEach(function(r) {
        if (roomNums.indexOf(r.roomNumber) === -1) roomNums.push(r.roomNumber);
        var s = (r.roomStatus || r.housekeeping || '').toUpperCase();
        if (s && statuses.indexOf(s) === -1) statuses.push(s);
        if (r.floor && floors.indexOf(r.floor) === -1) floors.push(r.floor);
    });
    
    roomNums.sort(function(a, b) { return parseInt(a) - parseInt(b); });
    floors.sort(function(a, b) { return parseInt(a) - parseInt(b); });
    
    // Limpiar y poblar habitaciones
    roomSel.innerHTML = '<option value="">Todas las habitaciones</option>';
    roomNums.forEach(function(n) {
        var o = document.createElement('option');
        o.value = n;
        o.textContent = n;
        roomSel.appendChild(o);
    });
    
    // Limpiar y poblar estados
    statusSel.innerHTML = '<option value="">Todos los estados</option>';
    statuses.forEach(function(s) {
        var o = document.createElement('option');
        o.value = s;
        o.textContent = s;
        statusSel.appendChild(o);
    });
    
    // Limpiar y poblar pisos
    floorSel.innerHTML = '<option value="">Todos los pisos</option>';
    floors.forEach(function(f) {
        var o = document.createElement('option');
        o.value = f;
        o.textContent = 'Piso ' + f;
        floorSel.appendChild(o);
    });
}

function applyFilters(extraType, extraValue) {
    var roomVal = document.getElementById('filterRoom').value;
    var statusVal = document.getElementById('filterStatus').value;
    var floorVal = document.getElementById('filterFloor').value;
    
    // Si se pasa un tipo y valor extra (desde KPI)
    if (typeof extraType === 'object') {
        extraType = null;
        extraValue = null;
    }
    
    document.querySelectorAll('#roomsGrid .room-card').forEach(function(card) {
        var show = true;
        var cardRoom = card.dataset.room;
        var cardHK = card.dataset.hk || '';
        var cardFO = card.dataset.fo || '';
        var cardFloor = card.dataset.floor || '';
        
        // Filtro por habitación
        if (roomVal && cardRoom !== roomVal) show = false;
        
        // Filtro por estado
        if (statusVal && cardHK !== statusVal && cardFO !== statusVal) show = false;
        
        // Filtro por piso
        if (floorVal && cardFloor !== floorVal) show = false;
        
        // Filtro extra desde KPI
        if (extraType === 'fo' && cardFO !== extraValue) show = false;
        if (extraType === 'hk' && cardHK !== extraValue) show = false;
        if (extraType === 'dnd') {
            var roomData = rooms.find(function(r) { return r.roomNumber === cardRoom; });
            if (!roomData || (roomData.dnd && roomData.dnd.toUpperCase ? roomData.dnd.toUpperCase() : roomData.dnd) !== 'Y') show = false;
        }
        
        card.style.display = show ? '' : 'none';
    });
}

// Inicialización principal
document.addEventListener('DOMContentLoaded', function() {
    // Poblar filtros dinámicamente
    populateFilters();
    
    // Event listeners para filtros dropdown
    var filterRoom = document.getElementById('filterRoom');
    var filterStatus = document.getElementById('filterStatus');
    var filterFloor = document.getElementById('filterFloor');
    
    if (filterRoom) {
        filterRoom.addEventListener('change', function() {
            applyFilters();
        });
    }
    if (filterStatus) {
        filterStatus.addEventListener('change', function() {
            applyFilters();
        });
    }
    if (filterFloor) {
        filterFloor.addEventListener('change', function() {
            applyFilters();
        });
    }
    
    // Event listeners para KPI boxes (filtro por clic)
    document.querySelectorAll('#summaryPanel .kpi-box').forEach(function(box) {
        box.addEventListener('click', function() {
            // Remover clase active de todos
            document.querySelectorAll('#summaryPanel .kpi-box').forEach(function(b) { 
                b.classList.remove('active'); 
            });
            // Añadir a este
            this.classList.add('active');
            
            var dataType = this.dataset.type;
            var dataValue = this.dataset.value;
            applyFilters(dataType, dataValue);
        });
    });
    
    // Cargar fechas de reserva para habitaciones ocupadas
    document.querySelectorAll('#roomsGrid .room-card.fo-occ').forEach(function(card) {
        var roomNumber = card.dataset.room;
        fetch('api/room_details.php?room=' + encodeURIComponent(roomNumber))
            .then(function(r) { return r.ok ? r.json() : null; })
            .then(function(data) {
                if (data && data.reservation) {
                    var datesDiv = document.getElementById('dates-' + roomNumber);
                    if (datesDiv && data.reservation.arrivalDate && data.reservation.departureDate) {
                        var arrivalDate = new Date(data.reservation.arrivalDate);
                        var departureDate = new Date(data.reservation.departureDate);
                        var arrivalStr = arrivalDate.toLocaleDateString('es-ES', { month: 'short', day: '2-digit' });
                        var departureStr = departureDate.toLocaleDateString('es-ES', { month: 'short', day: '2-digit' });
                        datesDiv.innerHTML = '<div class="room-date"><i class="fas fa-sign-in-alt"></i> ' + arrivalStr + '</div>' +
                                           '<div class="room-date"><i class="fas fa-sign-out-alt"></i> ' + departureStr + '</div>';
                    }
                }
            })
            .catch(function() {});
    });
    
    // Cerrar modal con click fuera
    var roomModal = document.getElementById('roomModal');
    if (roomModal) {
        roomModal.addEventListener('click', function(e) {
            if (e.target === this) closeModal('roomModal');
        });
    }
    
    // Cerrar modal con ESC
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') closeModal('roomModal');
    });
    
    // =============================================
    // DARK MODE
    // =============================================
    const darkBtn = document.getElementById('darkToggle');
    
    function updateDarkIcon() {
        const icon = darkBtn.querySelector('i');
        icon.className = document.body.classList.contains('dark') ? 'fas fa-sun' : 'fas fa-moon';
    }
    
    if (localStorage.getItem('dark') === '1') {
        document.body.classList.add('dark');
        updateDarkIcon();
    }
    
    darkBtn.addEventListener('click', function(e) {
        e.preventDefault();
        document.body.classList.toggle('dark');
        localStorage.setItem('dark', document.body.classList.contains('dark') ? '1' : '0');
        updateDarkIcon();
    });
});
</script>

<!-- Modal HTML -->
<div class="modal-overlay" id="roomModal">
    <div class="modal-content">
        <div class="modal-header" style="color: white !important;">
            <h3 style="color: white !important;"><i class="fas fa-door-open" style="color: white !important;"></i> Habitación <span id="modalRoomNumber" style="color: white !important;"></span></h3>
            <button class="modal-close" onclick="closeModal('roomModal')" style="color: white !important;">&times;</button>
        </div>
        <div class="modal-body" id="modalBody">
            <div class="loading"><i class="fas fa-spinner fa-spin"></i> Cargando...</div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" onclick="closeModal('roomModal')">Cerrar</button>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();

// Renderizar con template base
TemplateHelper::layout('base', [
    'pageTitle' => 'Dashboard - ' . htmlspecialchars($sistemaNombre),
    'currentPage' => 'dashboard',
    'auth' => $auth,
    'content' => $content
]);
?>