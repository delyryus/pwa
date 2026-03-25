<?php
/**
 * reporte_ocupacion.php - Reporte de Ocupación vs Limpieza
 * Ayuda a planificar personal según ocupación real del hotel
 * Rediseño visual manteniendo lógica original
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

// Fecha seleccionada
$fecha = isset($_GET['fecha']) ? $_GET['fecha'] : date('Y-m-d');

// Función para fetch OPERA data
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
            'floor' => ltrim($get(array('Floor','RoomFloor','FloorNumber')),"0"),
        );
    }
    return $rooms;
}

// Fetch habitaciones de OPERA
$raw = null;

// Intentar obtener datos desde el script interno (sin HTTP)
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
    
    // Intentar con curl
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

// Normalizar habitaciones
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
        'floor' => $floor,
    );
}

// Asignaciones del día
$asignaciones = $db->fetchAll(
    "SELECT a.*, c.nombre as camarista_nombre 
     FROM asignaciones a 
     LEFT JOIN camaristas c ON a.camarista_id = c.id 
     WHERE a.fecha = ?",
    array($fecha)
);

// Crear índice de asignaciones por habitación
$asignacionesPorHab = array();
foreach($asignaciones as $a) {
    $asignacionesPorHab[$a['habitacion']] = $a;
}

// Análisis por piso
$pisos = array();
foreach($normalizedRooms as $r) {
    $floor = $r['floor'] ?: '0';
    if (!isset($pisos[$floor])) {
        $pisos[$floor] = array(
            'total' => 0,
            'ocupadas' => 0,
            'vacias' => 0,
            'sucias' => 0,
            'limpias' => 0,
            'en_progreso' => 0,
            'oos' => 0,
            'asignadas' => 0,
            'completadas' => 0,
            'pendientes' => 0,
            'ratio_limpieza' => 0,
            'carga_trabajo' => 0
        );
    }
    
    $pisos[$floor]['total']++;
    
    // Status FO
    if ($r['foStatus'] === 'OCC' || $r['foStatus'] === 'OCCUPIED') {
        $pisos[$floor]['ocupadas']++;
    } elseif ($r['foStatus'] === 'VAC' || $r['foStatus'] === 'VACANT') {
        $pisos[$floor]['vacias']++;
    }
    
    // Status HK
    $hk = $r['roomStatus'] ?: $r['housekeeping'];
    if ($hk === 'DI' || $hk === 'DIRTY') {
        $pisos[$floor]['sucias']++;
    } elseif ($hk === 'CL' || $hk === 'CLEAN') {
        $pisos[$floor]['limpias']++;
    } elseif ($hk === 'IP' || $hk === 'PICKUP') {
        $pisos[$floor]['en_progreso']++;
    } elseif ($hk === 'OO' || $hk === 'OOS' || $hk === 'OUTOFORDER') {
        $pisos[$floor]['oos']++;
    }
    
    // Asignaciones
    if (isset($asignacionesPorHab[$r['roomNumber']])) {
        $pisos[$floor]['asignadas']++;
        $estado = trim(strtolower($asignacionesPorHab[$r['roomNumber']]['estado']));
        if (in_array($estado, ['completada', 'supervisada', 'rechazada'])) {
            $pisos[$floor]['completadas']++;
        } elseif ($estado === 'pendiente') {
            $pisos[$floor]['pendientes']++;
        }
    }
}

// Calcular ratios
foreach($pisos as $floor => &$data) {
    if ($data['ocupadas'] > 0) {
        $data['ratio_limpieza'] = round(($data['asignadas'] / $data['ocupadas']) * 100, 1);
    }
    $data['carga_trabajo'] = $data['sucias'] + $data['en_progreso'];
}
unset($data);

ksort($pisos);

// KPIs globales
$totalHab = count($normalizedRooms);
$totalOcupadas = 0;
$totalVacias = 0;
$totalSucias = 0;
$totalLimpias = 0;
$totalAsignadas = count($asignaciones);
$totalCompletadas = 0;
$totalPendientes = 0;

foreach($normalizedRooms as $r) {
    $fo = $r['foStatus'];
    $hk = $r['roomStatus'] ?: $r['housekeeping'];
    
    if ($fo === 'OCC' || $fo === 'OCCUPIED') $totalOcupadas++;
    elseif ($fo === 'VAC' || $fo === 'VACANT') $totalVacias++;
    
    if ($hk === 'DI' || $hk === 'DIRTY') $totalSucias++;
    elseif ($hk === 'CL' || $hk === 'CLEAN') $totalLimpias++;
}

foreach($asignaciones as $a) {
    $estado = trim(strtolower($a['estado']));
    if (in_array($estado, ['completada', 'supervisada', 'rechazada'])) $totalCompletadas++;
    elseif ($estado === 'pendiente') $totalPendientes++;
}

$ocupacion = $totalHab > 0 ? round(($totalOcupadas / $totalHab) * 100, 1) : 0;
$tasaLimpieza = $totalOcupadas > 0 ? round(($totalAsignadas / $totalOcupadas) * 100, 1) : 0;
$eficiencia = $totalAsignadas > 0 ? round(($totalCompletadas / $totalAsignadas) * 100, 1) : 0;

// Proyección de carga
$proyeccionCheckouts = round($totalOcupadas * 0.3); // Estimar 30% checkout
$proyeccionLimpiezas = $totalSucias + $proyeccionCheckouts;

// Staff requerido (estimación: 1 camarista por 14 habitaciones)
$staffActivo = $db->fetchColumn("SELECT COUNT(*) FROM camaristas WHERE activo = 1");
$staffRequerido = ceil($proyeccionLimpiezas / 14);
$staffBalance = $staffActivo - $staffRequerido;

$sistemaNombre = $config->get('sistema_nombre', 'Aureo');

ob_start();
?>

    <!-- PAGE HEADER -->
        <div class="page-header">
            <h1 class="page-title">
                <i class="fas fa-chart-pie"></i>
                Ocupación vs Limpieza
            </h1>
            <div class="header-actions">
                <button class="btn btn-secondary no-print" onclick="window.print()">
                    <i class="fas fa-print"></i> Imprimir
                </button>
            </div>
        </div>

        <!-- FILTERS -->
        <form method="get" class="filters-card no-print">
            <div class="filter-group">
                <label>Fecha</label>
                <input type="date" name="fecha" value="<?php echo $fecha; ?>">
            </div>
            <button type="submit" class="btn btn-primary filter-btn">
                <i class="fas fa-filter"></i> Filtrar
            </button>
        </form>

        <!-- ALERTS -->
        <?php if ($staffBalance < 0): ?>
        <div class="alert warning no-print">
            <i class="fas fa-exclamation-triangle"></i>
            <div>
                <strong>Personal Insuficiente</strong>
                Se requieren <strong><?php echo abs($staffBalance); ?> camaristas adicionales</strong> para cubrir la carga proyectada de hoy.
            </div>
        </div>
        <?php elseif ($staffBalance > 3): ?>
        <div class="alert info no-print">
            <i class="fas fa-info-circle"></i>
            <div>
                <strong>Personal Disponible</strong>
                Hay <strong><?php echo $staffBalance; ?> camaristas</strong> por encima de lo requerido. Considere asignar tareas adicionales.
            </div>
        </div>
        <?php endif; ?>

        <?php if ($tasaLimpieza < 80): ?>
        <div class="alert warning no-print">
            <i class="fas fa-exclamation-triangle"></i>
            <div>
                <strong>Cobertura de Limpieza Baja</strong>
                Solo <?php echo $tasaLimpieza; ?>% de las habitaciones ocupadas tienen asignación. Objetivo: 100%.
            </div>
        </div>
        <?php endif; ?>

        <!-- KPIs -->
        <div class="kpi-grid">
            <div class="kpi-card">
                <div class="kpi-icon"><i class="fas fa-bed"></i></div>
                <div class="kpi-value"><?php echo $totalHab; ?></div>
                <div class="kpi-label">Total Habitaciones</div>
            </div>
            <div class="kpi-card <?php echo $ocupacion >= 80 ? 'success' : ($ocupacion >= 60 ? 'warning' : 'info'); ?>">
                <div class="kpi-icon"><i class="fas fa-chart-line"></i></div>
                <div class="kpi-value"><?php echo $ocupacion; ?>%</div>
                <div class="kpi-label">Ocupación</div>
                <div class="kpi-sublabel"><?php echo $totalOcupadas; ?> ocupadas</div>
            </div>
            <div class="kpi-card <?php echo $tasaLimpieza >= 100 ? 'success' : ($tasaLimpieza >= 80 ? 'warning' : 'danger'); ?>">
                <div class="kpi-icon"><i class="fas fa-broom"></i></div>
                <div class="kpi-value"><?php echo $tasaLimpieza; ?>%</div>
                <div class="kpi-label">Cobertura Limpieza</div>
                <div class="kpi-sublabel"><?php echo $totalAsignadas; ?> asignadas</div>
            </div>
            <div class="kpi-card <?php echo $eficiencia >= 90 ? 'success' : ($eficiencia >= 70 ? 'warning' : 'danger'); ?>">
                <div class="kpi-icon"><i class="fas fa-check-circle"></i></div>
                <div class="kpi-value"><?php echo $eficiencia; ?>%</div>
                <div class="kpi-label">Eficiencia</div>
                <div class="kpi-sublabel"><?php echo $totalCompletadas; ?> completadas</div>
            </div>
            <div class="kpi-card <?php echo $staffBalance >= 0 ? 'success' : 'danger'; ?>">
                <div class="kpi-icon"><i class="fas fa-users"></i></div>
                <div class="kpi-value"><?php echo $staffActivo; ?> / <?php echo $staffRequerido; ?></div>
                <div class="kpi-label">Staff / Requerido</div>
                <div class="kpi-sublabel"><?php echo $staffBalance >= 0 ? '+' : ''; ?><?php echo $staffBalance; ?> balance</div>
            </div>
        </div>

        <!-- CHARTS -->
        <div class="grid-2">
            <div class="section-card">
                <h3 class="section-title"><i class="fas fa-chart-pie"></i> Distribución de Estados</h3>
                <div class="chart-container">
                    <canvas id="chartEstados"></canvas>
                </div>
            </div>
            <div class="section-card">
                <h3 class="section-title"><i class="fas fa-building"></i> Ocupación por Piso</h3>
                <div class="chart-container">
                    <canvas id="chartPisos"></canvas>
                </div>
            </div>
        </div>

        <!-- TABLE BY FLOOR -->
        <div class="section-card" style="margin-bottom: 24px;">
            <h3 class="section-title"><i class="fas fa-layer-group"></i> Análisis Detallado por Piso</h3>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Piso</th>
                            <th>Total</th>
                            <th>Ocupadas</th>
                            <th>Vacías</th>
                            <th>Sucias</th>
                            <th>Limpias</th>
                            <th>Asignadas</th>
                            <th>Completadas</th>
                            <th>Pendientes</th>
                            <th>Carga</th>
                            <th>Cobertura</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($pisos as $floor => $data): 
                            $coberturaClass = $data['ratio_limpieza'] >= 100 ? 'success' : ($data['ratio_limpieza'] >= 80 ? 'warning' : 'danger');
                        ?>
                        <tr>
                            <td><strong>Piso <?php echo $floor; ?></strong></td>
                            <td><?php echo $data['total']; ?></td>
                            <td><?php echo $data['ocupadas']; ?></td>
                            <td><?php echo $data['vacias']; ?></td>
                            <td><span style="color: var(--warning); font-weight: 600;"><?php echo $data['sucias']; ?></span></td>
                            <td><span style="color: var(--success); font-weight: 600;"><?php echo $data['limpias']; ?></span></td>
                            <td><?php echo $data['asignadas']; ?></td>
                            <td><?php echo $data['completadas']; ?></td>
                            <td><?php echo $data['pendientes']; ?></td>
                            <td><strong><?php echo $data['carga_trabajo']; ?></strong></td>
                            <td>
                                <div class="progress-bar">
                                    <div class="progress-fill <?php echo $coberturaClass; ?>" style="width: <?php echo min($data['ratio_limpieza'], 100); ?>%">
                                        <?php echo $data['ratio_limpieza']; ?>%
                                    </div>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- PROJECTION -->
        <div class="section-card" style="margin-bottom: 24px;">
            <h3 class="section-title"><i class="fas fa-crystal-ball"></i> Proyección de Carga de Trabajo</h3>
            <div class="projection-grid">
                <div class="projection-card">
                    <div class="projection-label">Checkouts Estimados</div>
                    <div class="projection-value"><?php echo $proyeccionCheckouts; ?></div>
                    <div class="projection-detail">~30% de ocupadas</div>
                </div>
                <div class="projection-card">
                    <div class="projection-label">Limpiezas Proyectadas</div>
                    <div class="projection-value"><?php echo $proyeccionLimpiezas; ?></div>
                    <div class="projection-detail">Sucias + Checkouts</div>
                </div>
                <div class="projection-card">
                    <div class="projection-label">Staff Requerido</div>
                    <div class="projection-value"><?php echo $staffRequerido; ?></div>
                    <div class="projection-detail">14 hab/camarista</div>
                </div>
            </div>
        </div>

        <!-- ANALYSIS -->
        <div class="analysis-box">
            <h4><i class="fas fa-clipboard-check"></i> Resumen Ejecutivo</h4>
            <p>
                Con una ocupación del <span class="highlight"><?php echo $ocupacion; ?>%</span> (<?php echo $totalOcupadas; ?> habitaciones), 
                la cobertura de limpieza es del <span class="highlight"><?php echo $tasaLimpieza; ?>%</span> con 
                <span class="highlight"><?php echo $totalAsignadas; ?></span> asignaciones realizadas.
            </p>
            <p>
                Se proyectan aproximadamente <span class="highlight"><?php echo $proyeccionCheckouts; ?> checkouts</span>, lo que sumado a las 
                <span class="highlight"><?php echo $totalSucias; ?> habitaciones sucias</span> actuales, genera una carga de trabajo de 
                <span class="highlight"><?php echo $proyeccionLimpiezas; ?> limpiezas</span>.
            </p>
            <p>
                Con <span class="highlight"><?php echo $staffActivo; ?> camaristas activos</span>, el staff está 
                <?php if($staffBalance >= 0): ?>
                <span style="color: var(--success); font-weight: 600;">adecuadamente dimensionado</span> 
                (<?php echo $staffBalance; ?> por encima de lo requerido).
                <?php else: ?>
                <span style="color: var(--danger); font-weight: 600;">por debajo de lo óptimo</span> 
                (se requieren <?php echo abs($staffBalance); ?> camaristas adicionales).
                <?php endif; ?>
            </p>
            <div class="analysis-footer">
                Reporte generado el <?php echo date('d/m/Y H:i'); ?> por <?php echo htmlspecialchars($user['nombre']); ?>
            </div>
        </div>

    </div>

    <!-- JAVASCRIPT -->
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Chart: Estados
        const ctxEstados = document.getElementById('chartEstados').getContext('2d');
        new Chart(ctxEstados, {
            type: 'doughnut',
            data: {
                labels: ['Ocupadas', 'Vacías', 'Sucias', 'Limpias'],
                datasets: [{
                    data: [<?php echo $totalOcupadas; ?>, <?php echo $totalVacias; ?>, <?php echo $totalSucias; ?>, <?php echo $totalLimpias; ?>],
                    backgroundColor: ['#c0392b', '#28a745', '#f0ad4e', '#17a2b8']
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom' } }
            }
        });

        // Chart: Por Piso
        const pisos = <?php echo json_encode(array_values($pisos)); ?>;
        const pisosLabels = [<?php foreach($pisos as $f => $d): ?>'Piso <?php echo $f; ?>',<?php endforeach; ?>];
        
        const ctxPisos = document.getElementById('chartPisos').getContext('2d');
        new Chart(ctxPisos, {
            type: 'bar',
            data: {
                labels: pisosLabels,
                datasets: [{
                    label: 'Ocupadas',
                    data: pisos.map(p => p.ocupadas),
                    backgroundColor: '#c0392b'
                }, {
                    label: 'Vacías',
                    data: pisos.map(p => p.vacias),
                    backgroundColor: '#28a745'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom' } },
                scales: {
                    x: { stacked: true },
                    y: { stacked: true, beginAtZero: true }
                }
            }
        });

        // Dark Mode
        initDarkMode();
    });

    function initDarkMode() {
        const darkBtn = document.getElementById('darkToggle');
        
        if (localStorage.getItem('dark') === '1') {
            document.body.classList.add('dark');
            darkBtn.querySelector('i').className = 'fas fa-sun';
        }
        
        darkBtn.addEventListener('click', function(e) {
            e.preventDefault();
            document.body.classList.toggle('dark');
            const isDark = document.body.classList.contains('dark');
            localStorage.setItem('dark', isDark ? '1' : '0');
            this.querySelector('i').className = isDark ? 'fas fa-sun' : 'fas fa-moon';
        });
    }
    </script>
    </div><!-- cierre de main-container -->
<?php
$content = ob_get_clean();

TemplateHelper::layout('base', array(
    'pageTitle' => 'Ocupación vs Limpieza',
    'currentPage' => 'reporte-ocupacion',
    'content' => $content,
    'extraCss' => array('assets/css/reportes-base.css', 'assets/css/reporte_ocupacion.css', 'assets/css/mobile-responsive.css')
));