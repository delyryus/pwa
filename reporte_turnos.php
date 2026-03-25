<?php
/**
 * reporte_turnos.php - Reporte de Distribución por Turnos
 * REFACTORIZADO: Template system con ob_start() buffer
 * Análisis de carga de trabajo por turno (AM/PM/NOCHE)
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

// Filtros
$fechaInicio = isset($_GET['fecha_inicio']) ? $_GET['fecha_inicio'] : date('Y-m-01');
$fechaFin = isset($_GET['fecha_fin']) ? $_GET['fecha_fin'] : date('Y-m-d');

// ========================================
// CONSULTAS DE DATOS
// ========================================

// Camaristas por turno (compatible con only_full_group_by)
$camaristasPorTurno = $db->fetchAll(
    "SELECT 
        turno_normalizado as turno,
        COUNT(*) as total,
        SUM(CASE WHEN activo = 1 THEN 1 ELSE 0 END) as activos
     FROM (
         SELECT UPPER(COALESCE(turno, 'AM')) as turno_normalizado, activo
         FROM camaristas
     ) as subq
     GROUP BY turno_normalizado"
);

// Convertir a array asociativo
$turnosData = [
    'AM' => ['camaristas' => 0, 'activos' => 0, 'asignaciones' => 0, 'completadas' => 0, 'tiempo_total' => 0, 'pendientes' => 0, 'en_progreso' => 0, 'tiempo_promedio' => 0],
    'PM' => ['camaristas' => 0, 'activos' => 0, 'asignaciones' => 0, 'completadas' => 0, 'tiempo_total' => 0, 'pendientes' => 0, 'en_progreso' => 0, 'tiempo_promedio' => 0],
    'NOCHE' => ['camaristas' => 0, 'activos' => 0, 'asignaciones' => 0, 'completadas' => 0, 'tiempo_total' => 0, 'pendientes' => 0, 'en_progreso' => 0, 'tiempo_promedio' => 0]
];

foreach ($camaristasPorTurno as $t) {
    $turno = $t['turno'] ?: 'AM';
    if (isset($turnosData[$turno])) {
        $turnosData[$turno]['camaristas'] = intval($t['total']);
        $turnosData[$turno]['activos'] = intval($t['activos']);
    }
}

// Asignaciones por turno de camarista
$asignacionesPorTurno = $db->fetchAll(
    "SELECT 
        turno_grupo as turno,
        COUNT(*) as total_asignaciones,
        SUM(CASE WHEN TRIM(LOWER(estado)) IN ('completada', 'supervisada', 'rechazada') THEN 1 ELSE 0 END) as completadas,
        SUM(CASE WHEN TRIM(LOWER(estado)) = 'pendiente' THEN 1 ELSE 0 END) as pendientes,
        SUM(CASE WHEN TRIM(LOWER(estado)) = 'en_progreso' THEN 1 ELSE 0 END) as en_progreso,
        AVG(CASE WHEN TRIM(LOWER(estado)) IN ('completada', 'supervisada', 'rechazada') AND hora_inicio_real IS NOT NULL AND hora_fin_real IS NOT NULL 
            THEN TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real) ELSE NULL END) as tiempo_promedio,
        SUM(CASE WHEN TRIM(LOWER(estado)) IN ('completada', 'supervisada', 'rechazada') AND hora_inicio_real IS NOT NULL AND hora_fin_real IS NOT NULL 
            THEN TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real) ELSE 0 END) as tiempo_total
     FROM (
         SELECT a.id, a.estado, a.hora_inicio_real, a.hora_fin_real, UPPER(COALESCE(c.turno, 'AM')) as turno_grupo
         FROM asignaciones a
         INNER JOIN camaristas c ON a.camarista_id = c.id
         WHERE a.fecha BETWEEN ? AND ?
     ) as subq
     GROUP BY turno_grupo",
    [$fechaInicio, $fechaFin]
);

foreach ($asignacionesPorTurno as $a) {
    $turno = $a['turno'] ?: 'AM';
    if (isset($turnosData[$turno])) {
        $turnosData[$turno]['asignaciones'] = intval($a['total_asignaciones']);
        $turnosData[$turno]['completadas'] = intval($a['completadas']);
        $turnosData[$turno]['pendientes'] = intval($a['pendientes']);
        $turnosData[$turno]['en_progreso'] = intval($a['en_progreso']);
        $turnosData[$turno]['tiempo_promedio'] = round(floatval($a['tiempo_promedio']));
        $turnosData[$turno]['tiempo_total'] = intval($a['tiempo_total']);
    }
}

// Rendimiento por camarista y turno
$rendimientoCamaristas = $db->fetchAll(
    "SELECT 
        c.id,
        c.nombre,
        c.apellido,
        UPPER(COALESCE(c.turno, 'AM')) as turno,
        c.seccion,
        COUNT(a.id) as asignadas,
        SUM(CASE WHEN TRIM(LOWER(a.estado)) IN ('completada', 'supervisada', 'rechazada') THEN 1 ELSE 0 END) as completadas,
        AVG(CASE WHEN TRIM(LOWER(a.estado)) IN ('completada', 'supervisada', 'rechazada') AND a.hora_inicio_real IS NOT NULL AND a.hora_fin_real IS NOT NULL 
            THEN TIMESTAMPDIFF(MINUTE, a.hora_inicio_real, a.hora_fin_real) ELSE NULL END) as tiempo_promedio
     FROM camaristas c
     LEFT JOIN asignaciones a ON c.id = a.camarista_id AND a.fecha BETWEEN ? AND ?
     WHERE c.activo = 1
     GROUP BY c.id, c.nombre, c.apellido, c.turno, c.seccion
     ORDER BY CASE UPPER(COALESCE(c.turno, 'AM')) WHEN 'AM' THEN 1 WHEN 'PM' THEN 2 WHEN 'NOCHE' THEN 3 ELSE 4 END, completadas DESC",
    [$fechaInicio, $fechaFin]
);

// Tendencia diaria por turno
$tendenciaDiaria = $db->fetchAll(
    "SELECT 
        dia,
        turno_grupo as turno,
        COUNT(*) as total,
        SUM(CASE WHEN TRIM(LOWER(estado)) IN ('completada', 'supervisada', 'rechazada') THEN 1 ELSE 0 END) as completadas
     FROM (
         SELECT DATE(a.fecha) as dia, a.estado, UPPER(COALESCE(c.turno, 'AM')) as turno_grupo
         FROM asignaciones a
         INNER JOIN camaristas c ON a.camarista_id = c.id
         WHERE a.fecha BETWEEN ? AND ?
     ) as subq
     GROUP BY dia, turno_grupo
     ORDER BY dia",
    [$fechaInicio, $fechaFin]
);

// Procesar tendencia para gráfico
$diasUnicos = [];
$tendenciaPorTurno = ['AM' => [], 'PM' => [], 'NOCHE' => []];
foreach ($tendenciaDiaria as $t) {
    $dia = $t['dia'];
    $turno = $t['turno'] ?: 'AM';
    if (!in_array($dia, $diasUnicos)) {
        $diasUnicos[] = $dia;
    }
    $tendenciaPorTurno[$turno][$dia] = intval($t['completadas']);
}

// KPIs totales
$totalAsignaciones = array_sum(array_column($turnosData, 'asignaciones'));
$totalCompletadas = array_sum(array_column($turnosData, 'completadas'));
$totalCamaristas = array_sum(array_column($turnosData, 'activos'));
$tasaCumplimiento = $totalAsignaciones > 0 ? round(($totalCompletadas / $totalAsignaciones) * 100, 1) : 0;

// Calcular balance de carga
$promedioAsignaciones = $totalCamaristas > 0 ? round($totalAsignaciones / $totalCamaristas, 1) : 0;

// Determinar turno más cargado y menos cargado
$turnoMasCargado = '';
$turnoMenosCargado = '';
$maxCarga = 0;
$minCarga = PHP_INT_MAX;

foreach ($turnosData as $turno => $data) {
    if ($data['activos'] > 0) {
        $cargaPromedio = $data['asignaciones'] / $data['activos'];
        if ($cargaPromedio > $maxCarga) {
            $maxCarga = $cargaPromedio;
            $turnoMasCargado = $turno;
        }
        if ($cargaPromedio < $minCarga) {
            $minCarga = $cargaPromedio;
            $turnoMenosCargado = $turno;
        }
    }
}

// Turno con mayor asignaciones
$turnoMayorAsignaciones = '';
$maxAsig = 0;
foreach ($turnosData as $t => $d) {
    if ($d['asignaciones'] > $maxAsig) {
        $maxAsig = $d['asignaciones'];
        $turnoMayorAsignaciones = $t;
    }
}

$sistemaNombre = $config->get('sistema_nombre', 'Aureo');

// Start buffering content
ob_start();
?>
<link rel="stylesheet" href="assets/css/reporte_turnos.css">
<link rel="stylesheet" href="assets/css/mobile-responsive.css">

<!-- PAGE HEADER -->
<div class="page-header">
    <h1 class="page-title">
        <i class="fas fa-clock"></i>
        Distribución por Turnos
    </h1>
    <div class="header-actions">
        <button class="btn btn-secondary no-print" onclick="window.print()">
            <i class="fas fa-print"></i> Imprimir
        </button>
    </div>
</div>

<!-- FILTERS -->
<form class="filters-card no-print" method="GET">
    <div class="filter-group">
        <label>FECHA INICIO</label>
        <input type="date" name="fecha_inicio" value="<?php echo $fechaInicio; ?>">
    </div>
    <div class="filter-group">
        <label>FECHA FIN</label>
        <input type="date" name="fecha_fin" value="<?php echo $fechaFin; ?>">
    </div>
    <button type="submit" class="btn btn-primary filter-btn"><i class="fas fa-filter"></i> Filtrar</button>
</form>

<!-- ALERTS -->
<?php if ($turnoMasCargado && $turnoMenosCargado && $turnoMasCargado !== $turnoMenosCargado): 
$diferenciaCarga = round($maxCarga - $minCarga, 1);
if ($diferenciaCarga > 5):
?>
<div class="alert warning no-print">
    <i class="fas fa-exclamation-triangle"></i>
    <div>
        <strong>Desbalance de Carga Detectado</strong>
        El turno <strong><?php echo $turnoMasCargado; ?></strong> tiene ~<?php echo round($maxCarga, 1); ?> hab/camarista mientras que 
        <strong><?php echo $turnoMenosCargado; ?></strong> tiene ~<?php echo round($minCarga, 1); ?> hab/camarista. 
        Considere redistribuir personal.
    </div>
</div>
<?php endif; endif; ?>

<!-- KPIs -->
<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-icon"><i class="fas fa-clipboard-list"></i></div>
        <div class="kpi-value"><?php echo $totalAsignaciones; ?></div>
        <div class="kpi-label">Total Asignaciones</div>
    </div>
    <div class="kpi-card <?php echo $tasaCumplimiento >= 90 ? 'success' : ($tasaCumplimiento >= 70 ? 'warning' : 'danger'); ?>">
        <div class="kpi-icon"><i class="fas fa-check-circle"></i></div>
        <div class="kpi-value"><?php echo $tasaCumplimiento; ?>%</div>
        <div class="kpi-label">Cumplimiento</div>
        <div class="kpi-sublabel"><?php echo $totalCompletadas; ?> completadas</div>
    </div>
    <div class="kpi-card info">
        <div class="kpi-icon"><i class="fas fa-users"></i></div>
        <div class="kpi-value"><?php echo $totalCamaristas; ?></div>
        <div class="kpi-label">Camaristas Activos</div>
    </div>
    <div class="kpi-card warning">
        <div class="kpi-icon"><i class="fas fa-tasks"></i></div>
        <div class="kpi-value"><?php echo $promedioAsignaciones; ?></div>
        <div class="kpi-label">Promedio/Camarista</div>
    </div>
</div>

<!-- TURNO CARDS -->
<div class="turno-grid">
    <?php 
    $turnoIcons = ['AM' => 'fa-sun', 'PM' => 'fa-cloud-sun', 'NOCHE' => 'fa-moon'];
    $turnoHorarios = ['AM' => '08:00 - 14:00', 'PM' => '14:00 - 22:00', 'NOCHE' => '22:00 - 06:00'];

    foreach (['AM', 'PM', 'NOCHE'] as $turno): 
    $data = $turnosData[$turno];
    $cumplimiento = $data['asignaciones'] > 0 ? round(($data['completadas'] / $data['asignaciones']) * 100) : 0;
    $cargaPromedio = $data['activos'] > 0 ? round($data['asignaciones'] / $data['activos'], 1) : 0;
    $turnoClass = strtolower($turno);
    ?>
    <div class="turno-card <?php echo $turnoClass; ?>">
        <div class="turno-header">
            <div class="turno-title <?php echo $turnoClass; ?>">
                <i class="fas <?php echo $turnoIcons[$turno]; ?>"></i>
                Turno <?php echo $turno; ?>
            </div>
            <span class="turno-badge <?php echo $turnoClass; ?>"><?php echo $turnoHorarios[$turno]; ?></span>
        </div>

        <div class="turno-stats">
            <div class="turno-stat">
                <div class="turno-stat-value"><?php echo $data['activos']; ?></div>
                <div class="turno-stat-label">Camaristas</div>
            </div>
            <div class="turno-stat">
                <div class="turno-stat-value"><?php echo $data['asignaciones']; ?></div>
                <div class="turno-stat-label">Asignaciones</div>
            </div>
            <div class="turno-stat">
                <div class="turno-stat-value"><?php echo $data['completadas']; ?></div>
                <div class="turno-stat-label">Completadas</div>
            </div>
            <div class="turno-stat">
                <div class="turno-stat-value"><?php echo $cargaPromedio; ?></div>
                <div class="turno-stat-label">Hab/Cam</div>
            </div>
        </div>

        <div class="turno-progress">
            <div class="turno-progress-label">
                <span>Cumplimiento</span>
                <span><?php echo $cumplimiento; ?>%</span>
            </div>
            <div class="turno-progress-bar">
                <div class="turno-progress-fill <?php echo $turnoClass; ?>" style="width: <?php echo $cumplimiento; ?>%"></div>
            </div>
        </div>

        <?php if ($data['tiempo_promedio'] > 0): ?>
        <div class="turno-footer">
            <i class="fas fa-clock"></i> Tiempo promedio: <strong><?php echo $data['tiempo_promedio']; ?> min</strong>
        </div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>

<!-- CHARTS -->
<div class="grid-2">
    <div class="section-card">
        <h3 class="section-title"><i class="fas fa-chart-pie"></i> Distribución de Asignaciones</h3>
        <div class="chart-container">
            <canvas id="chartDistribucion"></canvas>
        </div>
    </div>
    <div class="section-card">
        <h3 class="section-title"><i class="fas fa-chart-line"></i> Tendencia por Turno</h3>
        <div class="chart-container">
            <canvas id="chartTendencia"></canvas>
        </div>
    </div>
</div>

<!-- TABLE -->
<div class="section-card" style="margin-bottom: 24px;">
    <h3 class="section-title"><i class="fas fa-users"></i> Rendimiento por Camarista</h3>
    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>Camarista</th>
                    <th>Turno</th>
                    <th>Pisos</th>
                    <th>Asignadas</th>
                    <th>Completadas</th>
                    <th>Cumplimiento</th>
                    <th>Tiempo Prom.</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rendimientoCamaristas as $c): 
                $cumpl = $c['asignadas'] > 0 ? round(($c['completadas'] / $c['asignadas']) * 100) : 0;
                $badgeClass = $cumpl >= 90 ? 'badge-success' : ($cumpl >= 70 ? 'badge-warning' : 'badge-danger');
                $turnoClass = 'badge-' . strtolower($c['turno'] ?: 'am');
                ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars($c['nombre'] . ' ' . ($c['apellido'] ?? '')); ?></strong></td>
                    <td><span class="badge <?php echo $turnoClass; ?>"><?php echo $c['turno'] ?: 'AM'; ?></span></td>
                    <td><?php echo $c['seccion'] ?: '-'; ?></td>
                    <td><?php echo $c['asignadas']; ?></td>
                    <td><?php echo $c['completadas']; ?></td>
                    <td><span class="badge <?php echo $badgeClass; ?>"><?php echo $cumpl; ?>%</span></td>
                    <td><?php echo $c['tiempo_promedio'] ? round($c['tiempo_promedio']) . ' min' : '-'; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ANALYSIS -->
<div class="analysis-box">
    <h4><i class="fas fa-clipboard-check"></i> Resumen Ejecutivo</h4>
    <p>
        Durante el período <span class="highlight"><?php echo date('d/m/Y', strtotime($fechaInicio)); ?></span> al 
        <span class="highlight"><?php echo date('d/m/Y', strtotime($fechaFin)); ?></span>, se procesaron 
        <span class="highlight"><?php echo $totalAsignaciones; ?> asignaciones</span> con una tasa de cumplimiento del 
        <span class="highlight"><?php echo $tasaCumplimiento; ?>%</span>.
    </p>
    <p>
        El turno <span class="highlight"><?php echo $turnoMayorAsignaciones; ?></span> concentra la mayor carga de trabajo con 
        <span class="highlight"><?php echo $maxAsig; ?> asignaciones</span> (<?php echo $totalAsignaciones > 0 ? round(($maxAsig / $totalAsignaciones) * 100) : 0; ?>% del total).
    </p>
    <?php if ($turnoMasCargado && $turnoMenosCargado && $maxCarga - $minCarga > 3): ?>
    <p>
        <i class="fas fa-exclamation-triangle" style="color: var(--warning);"></i>
        Se detecta un desbalance de carga: el turno <span class="highlight"><?php echo $turnoMasCargado; ?></span> tiene 
        ~<?php echo round($maxCarga, 1); ?> habitaciones por camarista, mientras que <span class="highlight"><?php echo $turnoMenosCargado; ?></span> 
        tiene ~<?php echo round($minCarga, 1); ?>. Se recomienda evaluar la redistribución de personal entre turnos.
    </p>
    <?php endif; ?>
    <div class="analysis-footer">
        Reporte generado el <?php echo date('d/m/Y H:i'); ?> por <?php echo htmlspecialchars($user['nombre']); ?>
    </div>
</div>

<?php
$content = ob_get_clean();

// Renderizar con layout base  
TemplateHelper::layout('base', [
    'pageTitle' => 'Reporte de Turnos',
    'currentPage' => 'reportes',
    'auth' => $auth,
    'content' => $content
]);
?>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Colores por turno
    const colores = {
        AM: { bg: 'rgba(52, 152, 219, 0.8)', border: '#3498db' },
        PM: { bg: 'rgba(230, 126, 34, 0.8)', border: '#e67e22' },
        NOCHE: { bg: 'rgba(155, 89, 182, 0.8)', border: '#9b59b6' }
    };

    // Chart: Distribución
    const ctxDistribucion = document.getElementById('chartDistribucion').getContext('2d');
    new Chart(ctxDistribucion, {
        type: 'doughnut',
        data: {
            labels: ['Turno AM', 'Turno PM', 'Turno Noche'],
            datasets: [{
                data: [<?php echo $turnosData['AM']['asignaciones']; ?>, <?php echo $turnosData['PM']['asignaciones']; ?>, <?php echo $turnosData['NOCHE']['asignaciones']; ?>],
                backgroundColor: [colores.AM.bg, colores.PM.bg, colores.NOCHE.bg],
                borderColor: [colores.AM.border, colores.PM.border, colores.NOCHE.border],
                borderWidth: 2
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'bottom' } }
        }
    });

    // Chart: Tendencia
    const dias = <?php echo json_encode($diasUnicos); ?>;
    const diasFormateados = dias.map(d => {
        const fecha = new Date(d);
        return fecha.toLocaleDateString('es-AR', { day: '2-digit', month: '2-digit' });
    });

    const dataAM = <?php echo json_encode($tendenciaPorTurno['AM']); ?>;
    const dataPM = <?php echo json_encode($tendenciaPorTurno['PM']); ?>;
    const dataNoche = <?php echo json_encode($tendenciaPorTurno['NOCHE']); ?>;

    const ctxTendencia = document.getElementById('chartTendencia').getContext('2d');
    new Chart(ctxTendencia, {
        type: 'line',
        data: {
            labels: diasFormateados,
            datasets: [{
                label: 'AM',
                data: dias.map(d => dataAM[d] || 0),
                borderColor: colores.AM.border,
                backgroundColor: 'rgba(52, 152, 219, 0.1)',
                fill: true,
                tension: 0.3
            }, {
                label: 'PM',
                data: dias.map(d => dataPM[d] || 0),
                borderColor: colores.PM.border,
                backgroundColor: 'rgba(230, 126, 34, 0.1)',
                fill: true,
                tension: 0.3
            }, {
                label: 'Noche',
                data: dias.map(d => dataNoche[d] || 0),
                borderColor: colores.NOCHE.border,
                backgroundColor: 'rgba(155, 89, 182, 0.1)',
                fill: true,
                tension: 0.3
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'bottom' } },
            scales: { y: { beginAtZero: true } }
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