<?php
/**
 * reporte_productividad.php - Reporte de Productividad y Rendimiento
 * VERSIÓN SIMPLIFICADA PARA PRUEBAS
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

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

// Filtros
$fechaInicio = isset($_GET['fecha_inicio']) ? $_GET['fecha_inicio'] : date('Y-m-01');
$fechaFin = isset($_GET['fecha_fin']) ? $_GET['fecha_fin'] : date('Y-m-d');
$camaristaId = isset($_GET['camarista_id']) ? $_GET['camarista_id'] : '';

// Obtener camaristas para filtro
$camaristas = $db->fetchAll("SELECT id, nombre, apellido FROM camaristas WHERE activo = 1 ORDER BY nombre, apellido");

// KPIs principales
$baseQuery = "SELECT COUNT(*) FROM asignaciones a WHERE a.fecha BETWEEN ? AND ?";
$params = array($fechaInicio, $fechaFin);
$totalTareas = $db->fetchColumn($baseQuery, $params);

$completadasQuery = "SELECT COUNT(*) FROM asignaciones a WHERE a.fecha BETWEEN ? AND ? AND TRIM(LOWER(a.estado)) IN ('completada', 'supervisada', 'rechazada')";
$completadas = $db->fetchColumn($completadasQuery, $params);

$enProgresoQuery = "SELECT COUNT(*) FROM asignaciones a WHERE a.fecha BETWEEN ? AND ? AND a.estado = 'en_progreso'";
$enProgreso = $db->fetchColumn($enProgresoQuery, $params);

$canceladasQuery = "SELECT COUNT(*) FROM asignaciones a WHERE a.fecha BETWEEN ? AND ? AND a.estado = 'cancelada'";
$canceladas = $db->fetchColumn($canceladasQuery, $params);

$pendientesQuery = "SELECT COUNT(*) FROM asignaciones a WHERE a.fecha BETWEEN ? AND ? AND a.estado = 'pendiente'";
$pendientes = $db->fetchColumn($pendientesQuery, $params);

$tasaCumplimiento = $totalTareas > 0 ? round(($completadas / $totalTareas) * 100, 1) : 0;

// Tiempo promedio
$tiempoPromedioQuery = "SELECT AVG(TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real)) 
     FROM asignaciones a WHERE a.fecha BETWEEN ? AND ? AND TRIM(LOWER(a.estado)) IN ('completada', 'supervisada', 'rechazada') AND hora_inicio_real IS NOT NULL AND hora_fin_real IS NOT NULL AND TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real) >= 0 AND TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real) < 180";
$tiempoPromedio = $db->fetchColumn($tiempoPromedioQuery, $params);
$tiempoPromedio = $tiempoPromedio ? round($tiempoPromedio) : 0;

// Eficiencia temporal
$eficienciaQuery = "SELECT COUNT(*) FROM asignaciones a WHERE a.fecha BETWEEN ? AND ? AND TRIM(LOWER(a.estado)) IN ('completada', 'supervisada', 'rechazada') 
     AND TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real) >= 0 AND TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real) < 180 AND TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real) <= TIMESTAMPDIFF(MINUTE, hora_inicio, hora_fin)";
$eficiencia = $db->fetchColumn($eficienciaQuery, $params);
$eficienciaPct = $completadas > 0 ? round(($eficiencia / $completadas) * 100, 1) : 0;

// Rendimiento por camarista
$rendimientoQuery = "SELECT c.nombre, c.apellido, c.id,
        COUNT(a.id) as asignadas,
        SUM(CASE WHEN TRIM(LOWER(a.estado)) IN ('completada', 'supervisada', 'rechazada') THEN 1 ELSE 0 END) as completadas,
        AVG(CASE WHEN TRIM(LOWER(a.estado)) IN ('completada', 'supervisada', 'rechazada') AND a.hora_inicio_real IS NOT NULL AND a.hora_fin_real IS NOT NULL AND TIMESTAMPDIFF(MINUTE, a.hora_inicio_real, a.hora_fin_real) >= 0 AND TIMESTAMPDIFF(MINUTE, a.hora_inicio_real, a.hora_fin_real) < 180
            THEN TIMESTAMPDIFF(MINUTE, a.hora_inicio_real, a.hora_fin_real) ELSE NULL END) as tiempo_promedio
 FROM camaristas c
 LEFT JOIN asignaciones a ON c.id = a.camarista_id AND a.fecha BETWEEN ? AND ?
 WHERE c.activo = 1
 GROUP BY c.id, c.nombre, c.apellido
 ORDER BY completadas DESC";
$rendimiento = $db->fetchAll($rendimientoQuery, array($fechaInicio, $fechaFin));

// Por tipo de limpieza
$porTipoQuery = "SELECT tipo_limpieza, COUNT(*) as total,
        SUM(CASE WHEN TRIM(LOWER(estado)) IN ('completada', 'supervisada', 'rechazada') THEN 1 ELSE 0 END) as completadas,
        AVG(CASE WHEN TRIM(LOWER(estado)) IN ('completada', 'supervisada', 'rechazada') AND hora_inicio_real IS NOT NULL AND hora_fin_real IS NOT NULL AND TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real) >= 0 AND TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real) < 180
            THEN TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real) ELSE NULL END) as tiempo_promedio
 FROM asignaciones a WHERE a.fecha BETWEEN ? AND ?
 GROUP BY tipo_limpieza
 ORDER BY total DESC";
$porTipo = $db->fetchAll($porTipoQuery, $params);

// Tendencia diaria
$tendenciaQuery = "SELECT DATE(a.fecha) as dia, 
        COUNT(*) as total,
        SUM(CASE WHEN TRIM(LOWER(a.estado)) IN ('completada', 'supervisada', 'rechazada') THEN 1 ELSE 0 END) as completadas
 FROM asignaciones a WHERE a.fecha BETWEEN ? AND ?
 GROUP BY DATE(a.fecha)
 ORDER BY dia";
$tendencia = $db->fetchAll($tendenciaQuery, $params);

ob_start();
?>
<!-- PAGE HEADER -->
<div class="page-header">
    <h1 class="page-title">
        <i class="fas fa-chart-line"></i>
        Productividad y Rendimiento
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
        <label>Fecha Inicio</label>
        <input type="date" name="fecha_inicio" value="2026-01-01">
    </div>
    <div class="filter-group">
        <label>Fecha Fin</label>
        <input type="date" name="fecha_fin" value="<?php echo date('Y-m-d'); ?>">
    </div>
    <div class="filter-group">
        <label>Camarista</label>
        <select name="camarista_id" class="filter-select">
            <option value="">Todos</option>
            <?php foreach ($camaristas as $c): ?>
            <option value="<?php echo $c['id']; ?>">
                <?php echo htmlspecialchars($c['nombre'] . ' ' . $c['apellido']); ?>
            </option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn btn-primary filter-btn">
        <i class="fas fa-filter"></i> Filtrar
    </button>
</form>

<!-- KPIs -->
<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-icon"><i class="fas fa-clipboard-list"></i></div>
        <div class="kpi-value"><?php echo $totalTareas; ?></div>
        <div class="kpi-label">Total Tareas</div>
    </div>
    <div class="kpi-card success">
        <div class="kpi-icon"><i class="fas fa-check-circle"></i></div>
        <div class="kpi-value"><?php echo $tasaCumplimiento; ?>%</div>
        <div class="kpi-label">Cumplimiento</div>
        <div class="kpi-detail"><?php echo $completadas; ?> completadas</div>
    </div>
    <div class="kpi-card info">
        <div class="kpi-icon"><i class="fas fa-clock"></i></div>
        <div class="kpi-value"><?php echo $tiempoPromedio; ?> min</div>
        <div class="kpi-label">Tiempo Promedio</div>
    </div>
    <div class="kpi-card warning">
        <div class="kpi-icon"><i class="fas fa-bolt"></i></div>
        <div class="kpi-value"><?php echo $eficienciaPct; ?>%</div>
        <div class="kpi-label">Eficiencia</div>
        <div class="kpi-detail">Dentro del tiempo</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon"><i class="fas fa-spinner"></i></div>
        <div class="kpi-value"><?php echo $enProgreso; ?></div>
        <div class="kpi-label">En Progreso</div>
    </div>
    <div class="kpi-card danger">
        <div class="kpi-icon"><i class="fas fa-times-circle"></i></div>
        <div class="kpi-value"><?php echo $canceladas; ?></div>
        <div class="kpi-label">Canceladas</div>
    </div>
</div>

<!-- GRID: Chart + Table -->
<div class="grid-2">
    <!-- Tendencia -->
    <div class="section-card">
        <h3 class="section-title"><i class="fas fa-chart-area"></i> Tendencia Diaria</h3>
        <div class="chart-container">
            <canvas id="chartTendencia"></canvas>
        </div>
    </div>

    <!-- Rendimiento por Camarista -->
    <div class="section-card">
        <h3 class="section-title"><i class="fas fa-users"></i> Rendimiento por Camarista</h3>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Camarista</th>
                        <th>Asignadas</th>
                        <th>Completadas</th>
                        <th>Cumpl.</th>
                        <th>Tiempo</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rendimiento as $r): 
                        $cumpl = $r['asignadas'] > 0 ? round(($r['completadas'] / $r['asignadas']) * 100) : 0;
                        $badgeClass = $cumpl >= 90 ? 'badge-success' : ($cumpl >= 70 ? 'badge-warning' : 'badge-danger');
                    ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($r['nombre'] . ' ' . $r['apellido']); ?></strong></td>
                        <td><?php echo $r['asignadas']; ?></td>
                        <td><?php echo $r['completadas']; ?></td>
                        <td><span class="badge <?php echo $badgeClass; ?>"><?php echo $cumpl; ?>%</span></td>
                        <td><?php echo $r['tiempo_promedio'] . ' min'; ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Por Tipo de Limpieza -->
<div class="section-card" style="margin-bottom: 24px;">
    <h3 class="section-title"><i class="fas fa-broom"></i> Por Tipo de Limpieza</h3>
    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>Tipo</th>
                    <th>Total</th>
                    <th>Completadas</th>
                    <th>Tasa</th>
                    <th>Tiempo Promedio</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($porTipo as $t): 
                    $tasa = $t['total'] > 0 ? round(($t['completadas'] / $t['total']) * 100) : 0;
                    $badgeClass = $tasa >= 90 ? 'badge-success' : ($tasa >= 70 ? 'badge-warning' : 'badge-danger');
                ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars($t['tipo_limpieza']); ?></strong></td>
                    <td><?php echo $t['total']; ?></td>
                    <td><?php echo $t['completadas']; ?></td>
                    <td><span class="badge <?php echo $badgeClass; ?>"><?php echo $tasa; ?>%</span></td>
                    <td><?php echo $t['tiempo_promedio'] . ' min'; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Análisis Ejecutivo -->
<div class="analysis-box">
    <h4><i class="fas fa-lightbulb"></i> Análisis Ejecutivo</h4>
    <p>
        Durante el período analizado se registraron <span class="highlight"><?php echo $totalTareas; ?> tareas</span>, 
        de las cuales <span class="highlight"><?php echo $completadas; ?> (<?php echo $tasaCumplimiento; ?>%)</span> fueron completadas.
        El rendimiento es <span class="highlight">aceptable</span> pero puede mejorar.
    </p>
    <p>
        El tiempo promedio de ejecución es de <span class="highlight"><?php echo $tiempoPromedio; ?> minutos</span>, 
        con una eficiencia temporal del <span class="highlight"><?php echo $eficienciaPct; ?>%</span>.
    </p>
    <div class="analysis-footer">
        Reporte generado el <?php echo date('d/m/Y H:i'); ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const tendencia = <?php echo json_encode($tendencia); ?>;
    
    if (tendencia.length > 0) {
        const ctx = document.getElementById('chartTendencia').getContext('2d');
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: tendencia.map(t => t.dia),
                datasets: [{
                    label: 'Completadas',
                    data: tendencia.map(t => t.completadas),
                    borderColor: '#28a745',
                    backgroundColor: 'rgba(40, 167, 69, 0.1)',
                    fill: true,
                    tension: 0.3
                }, {
                    label: 'Total',
                    data: tendencia.map(t => t.total),
                    borderColor: '#6c757d',
                    backgroundColor: 'transparent',
                    borderDash: [5, 5],
                    tension: 0.3
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom' }
                },
                scales: {
                    y: { beginAtZero: true }
                }
            }
        });
    }

    // Dark Mode
    initDarkMode();
});

function initDarkMode() {
    const darkBtn = document.getElementById('darkToggle');
    
    if (!darkBtn) return;
    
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

<?php
$content = ob_get_clean();

TemplateHelper::layout('base', array(
    'pageTitle' => 'Reporte de Productividad',
    'currentPage' => 'reporte-productividad',
    'content' => $content
));
