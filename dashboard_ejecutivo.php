<?php
/**
 * dashboard_ejecutivo.php - Dashboard Ejecutivo Diario
 * REFACTORIZADO: Template system con ob_start() buffer
 * Snapshot del estado del hotel para decisiones rápidas matutinas
 */

require_once __DIR__ . '/includes/Auth.php';
require_once __DIR__ . '/includes/Config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/TemplateHelper.php';

$auth = Auth::getInstance();
$auth->requireAuth('login.php');

if (!$auth->isSupervisor() && !$auth->isAdmin()) {
    header('Location: index.php');
    exit;
}

$config = Config::getInstance();
$db = Database::getInstance();
$user = $auth->getUser();
$isAdmin = $auth->isAdmin();
$isSupervisor = $auth->isSupervisor();

$hoy = date('Y-m-d');
$horaActual = date('H:i');

// Función para fetch OPERA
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
            'reservationStatus' => $get(array('ReservationStatus','ResStatus','Reservation')),
            'dnd' => $get(array('DND','DoNotDisturb','DoNotDisturbFlag')),
        );
    }
    return $rooms;
}

// Fetch habitaciones
$raw = null;

// Intentar obtener datos desde el script interno
try {
    $rawJson = include __DIR__ . '/api/fetch_data_internal.php';
    if ($rawJson && is_string($rawJson)) {
        $raw = $rawJson;
    }
} catch (Exception $e) {
    $raw = null;
}

// Si falla, intentar con HTTP
if (!$raw) {
    $apiUrl = 'http://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['SCRIPT_NAME']) . '/api/fetch_data.php';
    if (function_exists('curl_init')) {
        $ch = curl_init($apiUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        $raw = @curl_exec($ch);
        curl_close($ch);
    }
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

// Análisis de habitaciones
$totalHab = count($rooms);
$ocupadas = 0;
$vacias = 0;
$sucias = 0;
$limpias = 0;
$enProgreso = 0;
$oos = 0;
$dnd = 0;
$vip = array();
$earlyCheckins = array();
$checkouts = array();

foreach($rooms as $r) {
    $fo = isset($r['foStatus']) ? $r['foStatus'] : '';
    $hk = isset($r['roomStatus']) ? $r['roomStatus'] : (isset($r['housekeeping']) ? $r['housekeeping'] : '');
    $resStatus = isset($r['reservationStatus']) ? strtoupper($r['reservationStatus']) : '';
    $roomClass = isset($r['roomClass']) ? strtoupper($r['roomClass']) : '';
    
    if ($fo === 'OCC' || $fo === 'OCCUPIED') $ocupadas++;
    elseif ($fo === 'VAC' || $fo === 'VACANT') $vacias++;
    
    if ($hk === 'DI' || $hk === 'DIRTY') $sucias++;
    elseif ($hk === 'CL' || $hk === 'CLEAN') $limpias++;
    elseif ($hk === 'IP' || $hk === 'PICKUP') $enProgreso++;
    elseif ($hk === 'OO' || $hk === 'OOS' || $hk === 'OUTOFORDER') $oos++;
    
    if (isset($r['dnd']) && strtoupper($r['dnd']) === 'Y') $dnd++;
    
    // VIP rooms
    if (strpos($roomClass, 'VIP') !== false || strpos($roomClass, 'SUITE') !== false) {
        $vip[] = $r;
    }
    
    // Checkouts proyectados
    if ($fo === 'OCC' && ($resStatus === '' || $resStatus === 'DEPARTURE' || $resStatus === 'CHECKOUT')) {
        $checkouts[] = $r;
    }
    
    // Early check-ins
    if ($resStatus === 'DUEIN' || $resStatus === 'ARRIVAL') {
        $earlyCheckins[] = $r;
    }
}

$ocupacion = $totalHab > 0 ? round(($ocupadas / $totalHab) * 100, 1) : 0;
$proyeccionCheckouts = count($checkouts);
$proyeccionLimpiezas = $sucias + $proyeccionCheckouts;

// Asignaciones de hoy
$asignaciones = $db->fetchAll(
    "SELECT * FROM asignaciones WHERE fecha = ? ORDER BY hora_inicio",
    array($hoy)
);

$asigPendientes = 0;
$asigEnProgreso = 0;
$asigCompletadas = 0;
$asigCanceladas = 0;

foreach($asignaciones as $a) {
    $estado = trim(strtolower($a['estado']));
    if ($estado === 'pendiente') $asigPendientes++;
    elseif ($estado === 'en_progreso') $asigEnProgreso++;
    elseif ($estado === 'cancelada') $asigCanceladas++;
    elseif (in_array($estado, ['completada', 'supervisada', 'rechazada'])) $asigCompletadas++;
}

$progresoHoy = count($asignaciones) > 0 ? round(($asigCompletadas / count($asignaciones)) * 100, 1) : 0;

// Staff activo hoy
$staffHoy = $db->fetchAll(
    "SELECT DISTINCT c.*, COUNT(a.id) as asignaciones_hoy
     FROM camaristas c
     LEFT JOIN asignaciones a ON c.id = a.camarista_id AND a.fecha = ?
     WHERE c.activo = 1
     GROUP BY c.id
     ORDER BY asignaciones_hoy DESC",
    array($hoy)
);

$staffActivo = count($staffHoy);
$staffConAsignaciones = 0;
foreach($staffHoy as $s) {
    if ($s['asignaciones_hoy'] > 0) $staffConAsignaciones++;
}

// Mantenimiento urgente y estadísticas
$mantUrgente = array();
$totalTickets = 0;
$ticketsPendientes = 0;
$ticketsResueltos = 0;

try {
    $totalTickets = $db->fetchColumn("SELECT COUNT(*) FROM room_maintenance");
    $ticketsPendientes = $db->fetchColumn("SELECT COUNT(*) FROM room_maintenance WHERE status = 'UNRESOLVED'");
    $ticketsResueltos = $db->fetchColumn("SELECT COUNT(*) FROM room_maintenance WHERE status = 'RESOLVED' AND DATE(resolved_time) = CURDATE()");
    
    $mantUrgente = $db->fetchAll(
        "SELECT rm.*, c.descripcion as codigo_desc
         FROM room_maintenance rm
         LEFT JOIN codigos_mantenimiento c ON rm.reason_code = c.codigo
         WHERE rm.status = 'UNRESOLVED'
         AND TIMESTAMPDIFF(HOUR, rm.reported_time, NOW()) > 24
         ORDER BY rm.reported_time
         LIMIT 5"
    );
} catch (Exception $e) {
    // Tabla no existe o error
}

// Discrepancias FO vs HK
$discrepancias = array();
foreach($rooms as $r) {
    $fo = isset($r['foStatus']) ? $r['foStatus'] : '';
    $hk = isset($r['roomStatus']) ? $r['roomStatus'] : (isset($r['housekeeping']) ? $r['housekeeping'] : '');
    
    if (($fo === 'OCC' || $fo === 'OCCUPIED') && ($hk === 'CL' || $hk === 'CLEAN')) {
        $roomNum = $r['roomNumber'];
        $tieneAsignacion = false;
        foreach($asignaciones as $a) {
            if ($a['habitacion'] === $roomNum) {
                $tieneAsignacion = true;
                break;
            }
        }
        if (!$tieneAsignacion) {
            $discrepancias[] = array('room' => $roomNum, 'issue' => 'Ocupada y limpia sin asignación hoy');
        }
    }
}

// Comparativa con ayer
$ayer = date('Y-m-d', strtotime('-1 day'));
$asignacionesAyer = $db->fetchColumn("SELECT COUNT(*) FROM asignaciones WHERE fecha = ?", array($ayer));
$completadasAyer = $db->fetchColumn(
    "SELECT COUNT(*) FROM asignaciones WHERE fecha = ? AND TRIM(LOWER(estado)) IN ('completada', 'supervisada', 'rechazada')", 
    array($ayer)
);
$progresoAyer = $asignacionesAyer > 0 ? round(($completadasAyer / $asignacionesAyer) * 100, 1) : 0;
$difProgreso = $progresoHoy - $progresoAyer;

$sistemaNombre = $config->get('sistema_nombre', 'Aureo');

// Start output buffering
ob_start();
?>

<!-- PAGE HEADER -->
<div class="page-header">
    <h1 class="page-title">
        <i class="fas fa-tachometer-alt"></i>
        Dashboard Ejecutivo
    </h1>
    <div class="time-info">
        <div><?php echo date('l, j \d\e F \d\e Y'); ?></div>
        <div><?php echo $horaActual; ?> hrs</div>
    </div>
</div>

<!-- KPI GRID -->
<div class="kpi-grid">
    <div class="kpi-card success">
        <div class="kpi-icon"><i class="fas fa-door-open"></i></div>
        <div class="kpi-value"><?php echo $ocupadas; ?></div>
        <div class="kpi-label">Ocupadas</div>
        <div class="kpi-sublabel">de <?php echo $totalHab; ?></div>
    </div>

    <div class="kpi-card info">
        <div class="kpi-icon"><i class="fas fa-bed"></i></div>
        <div class="kpi-value"><?php echo $vacias; ?></div>
        <div class="kpi-label">Vacías</div>
        <div class="kpi-sublabel"><?php echo $ocupacion; ?>% ocupación</div>
    </div>

    <div class="kpi-card warning">
        <div class="kpi-icon"><i class="fas fa-broom"></i></div>
        <div class="kpi-value"><?php echo $sucias; ?></div>
        <div class="kpi-label">Para Limpiar</div>
        <div class="kpi-sublabel">Pendientes</div>
    </div>

    <div class="kpi-card success">
        <div class="kpi-icon"><i class="fas fa-check-circle"></i></div>
        <div class="kpi-value"><?php echo $limpias; ?></div>
        <div class="kpi-label">Limpias</div>
        <div class="kpi-sublabel">Listas</div>
    </div>

    <div class="kpi-card info">
        <div class="kpi-icon"><i class="fas fa-spinner"></i></div>
        <div class="kpi-value"><?php echo $enProgreso; ?></div>
        <div class="kpi-label">En Progreso</div>
        <div class="kpi-sublabel">Asignadas</div>
    </div>
</div>

<!-- ASIGNACIONES SECTION -->
<div class="section-card">
    <h3 class="section-title">
        <i class="fas fa-tasks"></i>
        Asignaciones del Día
    </h3>
    <div class="grid-3">
        <div>
            <div class="kpi-card danger">
                <div class="kpi-icon"><i class="fas fa-clock"></i></div>
                <div class="kpi-value"><?php echo $asigPendientes; ?></div>
                <div class="kpi-label">Pendientes</div>
            </div>
        </div>
        <div>
            <div class="kpi-card info">
                <div class="kpi-icon"><i class="fas fa-play-circle"></i></div>
                <div class="kpi-value"><?php echo $asigEnProgreso; ?></div>
                <div class="kpi-label">En Progreso</div>
            </div>
        </div>
        <div>
            <div class="kpi-card success">
                <div class="kpi-icon"><i class="fas fa-check-square"></i></div>
                <div class="kpi-value"><?php echo $asigCompletadas; ?></div>
                <div class="kpi-label">Completadas</div>
            </div>
        </div>
    </div>

    <div style="margin-top: 20px;">
        <div style="font-size: 13px; color: var(--text-muted); margin-bottom: 10px; font-weight: 600;">Progreso del Día</div>
        <div style="background: var(--light); border-radius: 10px; height: 32px; overflow: hidden; display: flex; align-items: center; padding: 0 12px; font-size: 12px; font-weight: 700; color: white;">
            <div style="background: linear-gradient(90deg, #10b981, #06b6d4); width: <?php echo $progresoHoy; ?>%; height: 100%; border-radius: 8px; display: flex; align-items: center; justify-content: center; min-width: fit-content;">
                <?php echo $progresoHoy; ?>%
            </div>
        </div>
        <div style="display: flex; justify-content: space-between; font-size: 11px; color: var(--text-muted); margin-top: 8px; font-weight: 600;">
            <span>Hoy: <?php echo $progresoHoy; ?>%</span>
            <span>Ayer: <?php echo $progresoAyer; ?>%</span>
            <span class="<?php echo $difProgreso >= 0 ? 'success' : 'danger'; ?>" style="color: <?php echo $difProgreso >= 0 ? '#10b981' : '#ef4444'; ?>;">
                <?php echo ($difProgreso > 0 ? '+' : '') . $difProgreso; ?>pp
            </span>
        </div>
    </div>
</div>

<!-- STAFF SECTION -->
<div class="section-card">
    <h3 class="section-title">
        <i class="fas fa-users"></i>
        Staff Activo (<?php echo $staffActivo; ?>)
    </h3>
    <p style="font-size: 13px; color: var(--text-muted); margin-bottom: 16px;">
        <?php echo $staffConAsignaciones; ?> camarista(s) con asignaciones
    </p>
</div>

<!-- MAINTENANCE SECTION -->
<div class="section-card">
    <h3 class="section-title">
        <i class="fas fa-tools"></i>
        Mantenimiento
    </h3>
    <div class="grid-3">
        <div>
            <div class="kpi-card info">
                <div class="kpi-icon"><i class="fas fa-list"></i></div>
                <div class="kpi-value"><?php echo $totalTickets; ?></div>
                <div class="kpi-label">Total Tickets</div>
            </div>
        </div>
        <div>
            <div class="kpi-card danger">
                <div class="kpi-icon"><i class="fas fa-exclamation"></i></div>
                <div class="kpi-value"><?php echo $ticketsPendientes; ?></div>
                <div class="kpi-label">Pendientes</div>
            </div>
        </div>
        <div>
            <div class="kpi-card success">
                <div class="kpi-icon"><i class="fas fa-check"></i></div>
                <div class="kpi-value"><?php echo $ticketsResueltos; ?></div>
                <div class="kpi-label">Resueltos Hoy</div>
            </div>
        </div>
    </div>
</div>

<!-- ANALYSIS BOX -->
<div class="analysis-box">
    <h4>
        <i class="fas fa-chart-line"></i>
        Análisis del Dashboard
    </h4>
    <p>
        Habitaciones: <strong><?php echo $ocupadas; ?> ocupadas</strong>, <strong><?php echo $vacias; ?> vacías</strong> 
        (<?php echo $ocupacion; ?>% ocupación). 
        <strong><?php echo $sucias; ?> para limpiar</strong>, <strong><?php echo $limpias; ?> limpias</strong>.
    </p>
    <p>
        Asignaciones: <strong><?php echo count($asignaciones); ?> totales</strong> con 
        <strong><?php echo $progresoHoy; ?>% completadas</strong>.
    </p>
    <?php if (count($vip) > 0): ?>
    <p>
        <strong><?php echo count($vip); ?> habitación(es) VIP/Suite</strong> requieren atención prioritaria en limpieza.
    </p>
    <?php endif; ?>
    <div class="analysis-footer">
        Dashboard generado el <?php echo date('d/m/Y H:i:s'); ?>
    </div>
</div>

<?php
$content = ob_get_clean();

TemplateHelper::layout('base', array(
    'pageTitle' => 'Dashboard Ejecutivo',
    'currentPage' => 'dashboard-ejecutivo',
    'content' => $content,
    'extraCss' => array('assets/css/reportes-base.css?v='.rand(1, 9999), 'assets/css/dashboard_ejecutivo.css?v='.rand(1, 9999), 'assets/css/mobile-responsive.css?v='.rand(1, 9999))
));
?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    initDarkMode();
});

function initDarkMode() {
    const darkBtn = document.getElementById('darkToggle');
    
    if (localStorage.getItem('dark') === '1') {
        document.body.classList.add('dark');
        if (darkBtn) darkBtn.querySelector('i').className = 'fas fa-sun';
    }
    
    if (darkBtn) {
        darkBtn.addEventListener('click', function(e) {
            e.preventDefault();
            document.body.classList.toggle('dark');
            const isDark = document.body.classList.contains('dark');
            localStorage.setItem('dark', isDark ? '1' : '0');
            this.querySelector('i').className = isDark ? 'fas fa-sun' : 'fas fa-moon';
        });
    }
}
</script>
