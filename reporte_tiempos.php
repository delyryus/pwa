<?php
/**
 * reporte_tiempos.php - Reporte de Tiempos y Eficiencia
 * Análisis de tiempos de limpieza, eficiencia y productividad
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

// Tiempos promedio por tipo de limpieza
$tiemposPorTipo = $db->fetchAll(
    "SELECT 
        tipo_limpieza,
        COUNT(*) as total,
        AVG(TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real)) as tiempo_promedio,
        MIN(TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real)) as tiempo_minimo,
        MAX(TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real)) as tiempo_maximo
     FROM asignaciones
     WHERE fecha BETWEEN ? AND ?
       AND TRIM(LOWER(estado)) IN ('completada', 'supervisada', 'rechazada')
       AND hora_inicio_real IS NOT NULL 
       AND hora_fin_real IS NOT NULL
       AND TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real) >= 0
       AND TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real) < 180
     GROUP BY tipo_limpieza
     ORDER BY tiempo_promedio DESC",
    [$fechaInicio, $fechaFin]
);

// Tiempos estándar esperados por tipo
$tiemposEstandar = [
    'salida' => 45,
    'checkout' => 45,
    'normal' => 25,
    'ocupada' => 25,
    'stayover' => 25,
    'profunda' => 60,
    'vip' => 35
];

// Rendimiento por camarista
$rendimientoCamaristas = $db->fetchAll(
    "SELECT 
        c.id,
        c.nombre,
        c.apellido,
        UPPER(COALESCE(c.turno, 'AM')) as turno,
        COUNT(a.id) as total_tareas,
        SUM(CASE WHEN TRIM(LOWER(a.estado)) IN ('completada', 'supervisada', 'rechazada') THEN 1 ELSE 0 END) as completadas,
        AVG(CASE WHEN TRIM(LOWER(a.estado)) IN ('completada', 'supervisada', 'rechazada') AND a.hora_inicio_real IS NOT NULL AND a.hora_fin_real IS NOT NULL 
            AND TIMESTAMPDIFF(MINUTE, a.hora_inicio_real, a.hora_fin_real) >= 0
            AND TIMESTAMPDIFF(MINUTE, a.hora_inicio_real, a.hora_fin_real) < 180
            THEN TIMESTAMPDIFF(MINUTE, a.hora_inicio_real, a.hora_fin_real) ELSE NULL END) as tiempo_promedio,
        MIN(CASE WHEN TRIM(LOWER(a.estado)) IN ('completada', 'supervisada', 'rechazada') AND a.hora_inicio_real IS NOT NULL AND a.hora_fin_real IS NOT NULL 
            AND TIMESTAMPDIFF(MINUTE, a.hora_inicio_real, a.hora_fin_real) >= 0
            THEN TIMESTAMPDIFF(MINUTE, a.hora_inicio_real, a.hora_fin_real) ELSE NULL END) as tiempo_minimo,
        MAX(CASE WHEN TRIM(LOWER(a.estado)) IN ('completada', 'supervisada', 'rechazada') AND a.hora_inicio_real IS NOT NULL AND a.hora_fin_real IS NOT NULL 
            AND TIMESTAMPDIFF(MINUTE, a.hora_inicio_real, a.hora_fin_real) < 180
            THEN TIMESTAMPDIFF(MINUTE, a.hora_inicio_real, a.hora_fin_real) ELSE NULL END) as tiempo_maximo,
        SUM(CASE WHEN TRIM(LOWER(a.estado)) IN ('completada', 'supervisada', 'rechazada') AND a.hora_inicio_real IS NOT NULL AND a.hora_fin_real IS NOT NULL 
            THEN TIMESTAMPDIFF(MINUTE, a.hora_inicio_real, a.hora_fin_real) ELSE 0 END) as tiempo_total
     FROM camaristas c
     LEFT JOIN asignaciones a ON c.id = a.camarista_id AND a.fecha BETWEEN ? AND ?
     WHERE c.activo = 1
     GROUP BY c.id, c.nombre, c.apellido, c.turno
     HAVING completadas > 0
     ORDER BY tiempo_promedio ASC",
    [$fechaInicio, $fechaFin]
);

// Distribución por hora del día (cuándo se completan más tareas)
$distribucionHoraria = $db->fetchAll(
    "SELECT 
        HOUR(hora_fin_real) as hora,
        COUNT(*) as total_completadas,
        AVG(TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real)) as tiempo_promedio
     FROM asignaciones
     WHERE fecha BETWEEN ? AND ?
       AND TRIM(LOWER(estado)) IN ('completada', 'supervisada', 'rechazada')
       AND hora_fin_real IS NOT NULL
       AND hora_inicio_real IS NOT NULL
       AND TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real) >= 0
       AND TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real) < 180
     GROUP BY HOUR(hora_fin_real)
     ORDER BY hora",
    [$fechaInicio, $fechaFin]
);

// Habitaciones más lentas (que toman más tiempo)
$habitacionesLentas = $db->fetchAll(
    "SELECT 
        habitacion,
        COUNT(*) as veces_limpiada,
        AVG(TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real)) as tiempo_promedio,
        MAX(TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real)) as tiempo_maximo
     FROM asignaciones
     WHERE fecha BETWEEN ? AND ?
       AND TRIM(LOWER(estado)) IN ('completada', 'supervisada', 'rechazada')
       AND hora_inicio_real IS NOT NULL 
       AND hora_fin_real IS NOT NULL
       AND TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real) >= 0
       AND TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real) < 180
     GROUP BY habitacion
     HAVING veces_limpiada >= 2
     ORDER BY tiempo_promedio DESC
     LIMIT 10",
    [$fechaInicio, $fechaFin]
);

// Tiempo de respuesta (desde asignación programada hasta inicio real)
$tiempoRespuesta = $db->fetchAll(
    "SELECT 
        DATE(fecha) as dia,
        AVG(TIMESTAMPDIFF(MINUTE, 
            CONCAT(fecha, ' ', hora_inicio), 
            CONCAT(fecha, ' ', hora_inicio_real)
        )) as respuesta_promedio,
        COUNT(*) as total
     FROM asignaciones
     WHERE fecha BETWEEN ? AND ?
       AND TRIM(LOWER(estado)) IN ('completada', 'supervisada', 'rechazada')
       AND hora_inicio_real IS NOT NULL
       AND hora_inicio IS NOT NULL
     GROUP BY DATE(fecha)
     ORDER BY dia",
    [$fechaInicio, $fechaFin]
);

// Tendencia diaria de tiempos
$tendenciaDiaria = $db->fetchAll(
    "SELECT 
        DATE(fecha) as dia,
        COUNT(*) as total_completadas,
        AVG(TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real)) as tiempo_promedio
     FROM asignaciones
     WHERE fecha BETWEEN ? AND ?
       AND TRIM(LOWER(estado)) IN ('completada', 'supervisada', 'rechazada')
       AND hora_inicio_real IS NOT NULL 
       AND hora_fin_real IS NOT NULL
       AND TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real) >= 0
       AND TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real) < 180
     GROUP BY DATE(fecha)
     ORDER BY dia",
    [$fechaInicio, $fechaFin]
);

// KPIs globales
$kpisGlobalesResult = $db->fetchAll(
    "SELECT 
        COUNT(*) as total_completadas,
        AVG(TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real)) as tiempo_promedio_global,
        MIN(TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real)) as tiempo_minimo_global,
        MAX(TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real)) as tiempo_maximo_global,
        SUM(TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real)) as tiempo_total_trabajado
     FROM asignaciones
     WHERE fecha BETWEEN ? AND ?
       AND TRIM(LOWER(estado)) IN ('completada', 'supervisada', 'rechazada')
       AND hora_inicio_real IS NOT NULL 
       AND hora_fin_real IS NOT NULL
       AND TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real) >= 0
       AND TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real) < 180",
    [$fechaInicio, $fechaFin]
);
$kpisGlobales = $kpisGlobalesResult[0] ?? [];

$totalCompletadas = intval($kpisGlobales['total_completadas'] ?? 0);
$tiempoPromedioGlobal = round(floatval($kpisGlobales['tiempo_promedio_global'] ?? 0));
$tiempoTotalTrabajado = intval($kpisGlobales['tiempo_total_trabajado'] ?? 0);
$horasTrabajadas = round($tiempoTotalTrabajado / 60, 1);

// Calcular eficiencia vs estándar
$eficienciaGlobal = 0;
$totalTiempoEstandar = 0;
$totalTiempoReal = 0;

foreach ($tiemposPorTipo as $tipo) {
    $tipoNombre = strtolower($tipo['tipo_limpieza']);
    $estandar = $tiemposEstandar[$tipoNombre] ?? 30;
    $totalTiempoEstandar += $estandar * $tipo['total'];
    $totalTiempoReal += $tipo['tiempo_promedio'] * $tipo['total'];
}

if ($totalTiempoReal > 0) {
    $eficienciaGlobal = round(($totalTiempoEstandar / $totalTiempoReal) * 100);
}

// Camarista más rápido y más lento
$camaristaMasRapido = null;
$camaristaMasLento = null;
if (count($rendimientoCamaristas) > 0) {
    $camaristaMasRapido = $rendimientoCamaristas[0];
    $camaristaMasLento = $rendimientoCamaristas[count($rendimientoCamaristas) - 1];
}

// Hora pico
$horaPico = null;
$maxCompletadas = 0;
foreach ($distribucionHoraria as $h) {
    if ($h['total_completadas'] > $maxCompletadas) {
        $maxCompletadas = $h['total_completadas'];
        $horaPico = $h['hora'];
    }
}

$sistemaNombre = $config->get('sistema_nombre', 'Aureo');

// Start buffering content
ob_start();
?>
<link rel="stylesheet" href="assets/css/reporte_tiempos.css">
<link rel="stylesheet" href="assets/css/mobile-responsive.css">

        <!-- PAGE HEADER -->
        <div class="page-header">
            <h1 class="page-title">
                <i class="fas fa-stopwatch"></i>
                Tiempos y Eficiencia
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

        <!-- KPIs -->
        <div class="kpi-grid">
            <div class="kpi-card">
                <div class="kpi-icon"><i class="fas fa-check-double"></i></div>
                <div class="kpi-value"><?php echo $totalCompletadas; ?></div>
                <div class="kpi-label">Tareas Completadas</div>
            </div>
            <div class="kpi-card info">
                <div class="kpi-icon"><i class="fas fa-stopwatch"></i></div>
                <div class="kpi-value"><?php echo $tiempoPromedioGlobal; ?> <small>min</small></div>
                <div class="kpi-label">Tiempo Promedio</div>
            </div>
            <div class="kpi-card <?php echo $eficienciaGlobal >= 100 ? 'success' : ($eficienciaGlobal >= 80 ? 'warning' : 'danger'); ?>">
                <div class="kpi-icon"><i class="fas fa-tachometer-alt"></i></div>
                <div class="kpi-value"><?php echo $eficienciaGlobal; ?>%</div>
                <div class="kpi-label">Eficiencia vs Estándar</div>
            </div>
            <div class="kpi-card warning">
                <div class="kpi-icon"><i class="fas fa-clock"></i></div>
                <div class="kpi-value"><?php echo $horasTrabajadas; ?>h</div>
                <div class="kpi-label">Horas Trabajadas</div>
            </div>
            <div class="kpi-card">
                <div class="kpi-icon"><i class="fas fa-fire"></i></div>
                <div class="kpi-value"><?php echo $horaPico !== null ? $horaPico . ':00' : '-'; ?></div>
                <div class="kpi-label">Hora Pico</div>
                <div class="kpi-sublabel"><?php echo $maxCompletadas; ?> completadas</div>
            </div>
        </div>

        <!-- TIEMPOS POR TIPO -->
        <div class="section-card" style="margin-bottom: 24px;">
            <h3 class="section-title"><i class="fas fa-layer-group"></i> Tiempo Promedio por Tipo de Limpieza</h3>
            <div class="tipo-grid">
                <?php foreach ($tiemposPorTipo as $tipo): 
                    $tipoNombre = strtolower($tipo['tipo_limpieza']);
                    $estandar = $tiemposEstandar[$tipoNombre] ?? 30;
                    $diferencia = round($tipo['tiempo_promedio']) - $estandar;
                    $claseComparativa = $diferencia < 0 ? 'mejor' : ($diferencia > 5 ? 'peor' : 'igual');
                    $textoComparativa = $diferencia < 0 ? abs($diferencia) . ' min más rápido' : ($diferencia > 0 ? '+' . $diferencia . ' min vs estándar' : 'En estándar');
                ?>
                <div class="tipo-card <?php echo $tipoNombre; ?>">
                    <div class="tipo-nombre"><?php echo ucfirst($tipo['tipo_limpieza']); ?></div>
                    <div class="tipo-tiempo"><?php echo round($tipo['tiempo_promedio']); ?> <small>min</small></div>
                    <div class="tipo-comparativa <?php echo $claseComparativa; ?>">
                        <?php echo $textoComparativa; ?>
                    </div>
                    <div style="font-size: 11px; color: var(--text-muted); margin-top: 8px;">
                        <?php echo $tipo['total']; ?> tareas | Estándar: <?php echo $estandar; ?> min
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- CHARTS -->
        <div class="grid-2">
            <div class="section-card">
                <h3 class="section-title"><i class="fas fa-chart-area"></i> Tendencia de Tiempos</h3>
                <div class="chart-container">
                    <canvas id="chartTendencia"></canvas>
                </div>
            </div>
            <div class="section-card">
                <h3 class="section-title"><i class="fas fa-chart-bar"></i> Distribución Horaria</h3>
                <div class="chart-container">
                    <canvas id="chartHoraria"></canvas>
                </div>
            </div>
        </div>

        <!-- RANKINGS -->
        <div class="grid-2">
            <!-- Top Camaristas más rápidos -->
            <div class="section-card">
                <h3 class="section-title"><i class="fas fa-trophy"></i> Camaristas Más Eficientes</h3>
                <?php 
                $posiciones = ['gold', 'silver', 'bronze', 'normal', 'normal'];
                $i = 0;
                foreach (array_slice($rendimientoCamaristas, 0, 5) as $c): 
                    $posClass = $posiciones[$i] ?? 'normal';
                    $i++;
                ?>
                <div class="ranking-item">
                    <div class="ranking-position <?php echo $posClass; ?>"><?php echo $i; ?></div>
                    <div class="ranking-info">
                        <div class="ranking-name"><?php echo htmlspecialchars($c['nombre'] . ' ' . ($c['apellido'] ?? '')); ?></div>
                        <div class="ranking-detail"><?php echo $c['completadas']; ?> tareas completadas</div>
                    </div>
                    <div class="ranking-value"><?php echo $c['tiempo_promedio'] ? round($c['tiempo_promedio']) : 0; ?> min</div>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- Habitaciones más lentas -->
            <div class="section-card">
                <h3 class="section-title"><i class="fas fa-exclamation-triangle"></i> Habitaciones que Requieren Más Tiempo</h3>
                <?php if (count($habitacionesLentas) > 0): ?>
                    <?php foreach (array_slice($habitacionesLentas, 0, 5) as $hab): ?>
                    <div class="ranking-item">
                        <div class="ranking-position normal">
                            <i class="fas fa-door-open"></i>
                        </div>
                        <div class="ranking-info">
                            <div class="ranking-name">Habitación <?php echo htmlspecialchars($hab['habitacion']); ?></div>
                            <div class="ranking-detail">Limpiada <?php echo $hab['veces_limpiada']; ?> veces | Máx: <?php echo round($hab['tiempo_maximo']); ?> min</div>
                        </div>
                        <div class="ranking-value"><?php echo round($hab['tiempo_promedio']); ?> min</div>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="color: var(--text-muted); text-align: center; padding: 20px;">
                        No hay datos suficientes para este período.
                    </p>
                <?php endif; ?>
            </div>
        </div>

        <!-- TABLA DETALLADA -->
        <div class="section-card" style="margin-bottom: 24px;">
            <h3 class="section-title"><i class="fas fa-users"></i> Rendimiento Detallado por Camarista</h3>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Camarista</th>
                            <th>Turno</th>
                            <th>Completadas</th>
                            <th>Tiempo Prom.</th>
                            <th>Tiempo Mín.</th>
                            <th>Tiempo Máx.</th>
                            <th>Horas Totales</th>
                            <th>Eficiencia</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rendimientoCamaristas as $c): 
                            $tiempoProm = floatval($c['tiempo_promedio']) ?: 0;
                            $eficiencia = ($tiempoPromedioGlobal > 0 && $tiempoProm > 0) ? round(($tiempoPromedioGlobal / $tiempoProm) * 100) : 0;
                            $eficienciaClass = $eficiencia >= 110 ? 'badge-success' : ($eficiencia >= 90 ? 'badge-warning' : 'badge-danger');
                            $horasCamarista = round(floatval($c['tiempo_total']) / 60, 1);
                        ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($c['nombre'] . ' ' . ($c['apellido'] ?? '')); ?></strong></td>
                            <td><span class="badge badge-info"><?php echo $c['turno']; ?></span></td>
                            <td><?php echo $c['completadas']; ?></td>
                            <td><strong><?php echo $tiempoProm > 0 ? round($tiempoProm) : 0; ?> min</strong></td>
                            <td><?php echo $c['tiempo_minimo'] ? round($c['tiempo_minimo']) . ' min' : '-'; ?></td>
                            <td><?php echo $c['tiempo_maximo'] ? round($c['tiempo_maximo']) . ' min' : '-'; ?></td>
                            <td><?php echo $horasCamarista; ?>h</td>
                            <td><span class="badge <?php echo $eficienciaClass; ?>"><?php echo $eficiencia; ?>%</span></td>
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
                <span class="highlight"><?php echo date('d/m/Y', strtotime($fechaFin)); ?></span>, se completaron 
                <span class="highlight"><?php echo $totalCompletadas; ?> tareas</span> con un tiempo promedio de 
                <span class="highlight"><?php echo $tiempoPromedioGlobal; ?> minutos</span> por limpieza.
            </p>
            <p>
                La eficiencia global respecto a los tiempos estándar es del <span class="highlight"><?php echo $eficienciaGlobal; ?>%</span>.
                <?php if ($eficienciaGlobal >= 100): ?>
                El equipo está trabajando por encima del estándar esperado.
                <?php elseif ($eficienciaGlobal >= 80): ?>
                El rendimiento está dentro de parámetros aceptables con oportunidad de mejora.
                <?php else: ?>
                Se recomienda revisar los procesos de limpieza y capacitación del personal.
                <?php endif; ?>
            </p>
            <?php if ($camaristaMasRapido): ?>
            <p>
                <i class="fas fa-trophy" style="color: #f1c40f;"></i>
                El camarista más eficiente es <span class="highlight"><?php echo htmlspecialchars($camaristaMasRapido['nombre']); ?></span> 
                con un promedio de <span class="highlight"><?php echo $camaristaMasRapido['tiempo_promedio'] ? round($camaristaMasRapido['tiempo_promedio']) : 0; ?> minutos</span> por tarea.
            </p>
            <?php endif; ?>
            <?php if ($horaPico !== null): ?>
            <p>
                La mayor productividad se concentra a las <span class="highlight"><?php echo $horaPico; ?>:00 hrs</span> 
                con <span class="highlight"><?php echo $maxCompletadas; ?> tareas completadas</span> en ese horario.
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
    'pageTitle' => 'Tiempos y Eficiencia',
    'currentPage' => 'reportes',
    'auth' => $auth,
    'content' => $content
]);
?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Chart: Tendencia diaria
    const tendenciaData = <?php echo json_encode($tendenciaDiaria); ?>;
    const diasLabels = tendenciaData.map(d => {
        const fecha = new Date(d.dia);
        return fecha.toLocaleDateString('es-AR', { day: '2-digit', month: '2-digit' });
    });
    const tiemposData = tendenciaData.map(d => Math.round(d.tiempo_promedio));
    const completadasData = tendenciaData.map(d => d.total_completadas);

    const ctxTendencia = document.getElementById('chartTendencia').getContext('2d');
    new Chart(ctxTendencia, {
        type: 'line',
        data: {
            labels: diasLabels,
            datasets: [{
                label: 'Tiempo Promedio (min)',
                data: tiemposData,
                borderColor: '#1a237e',
                backgroundColor: 'rgba(26, 35, 126, 0.1)',
                fill: true,
                tension: 0.3,
                yAxisID: 'y'
            }, {
                label: 'Tareas Completadas',
                data: completadasData,
                borderColor: '#28a745',
                backgroundColor: 'rgba(40, 167, 69, 0.1)',
                fill: false,
                tension: 0.3,
                yAxisID: 'y1'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'bottom' } },
            scales: {
                y: {
                    type: 'linear',
                    position: 'left',
                    title: { display: true, text: 'Minutos' }
                },
                y1: {
                    type: 'linear',
                    position: 'right',
                    title: { display: true, text: 'Tareas' },
                    grid: { drawOnChartArea: false }
                }
            }
        }
    });

    // Chart: Distribución horaria
    const horariaData = <?php echo json_encode($distribucionHoraria); ?>;
    const horasLabels = horariaData.map(h => h.hora + ':00');
    const completadasHora = horariaData.map(h => h.total_completadas);

    const ctxHoraria = document.getElementById('chartHoraria').getContext('2d');
    new Chart(ctxHoraria, {
        type: 'bar',
        data: {
            labels: horasLabels,
            datasets: [{
                label: 'Tareas Completadas',
                data: completadasHora,
                backgroundColor: completadasHora.map((v, i) => {
                    const maxVal = Math.max(...completadasHora);
                    return v === maxVal ? '#f39c12' : 'rgba(26, 35, 126, 0.7)';
                }),
                borderRadius: 4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true }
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
