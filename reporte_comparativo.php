<?php
/**
 * reporte_comparativo.php - Reporte Comparativo Semanal/Mensual
 * REFACTORIZADO: Template system con ob_start() buffer
 * Tendencias, comparativas y análisis de evolución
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

// Tipo de comparación: semanal o mensual
$tipoComparacion = isset($_GET['tipo']) ? $_GET['tipo'] : 'semanal';

// Calcular períodos según tipo
if ($tipoComparacion === 'mensual') {
    $inicioActual = date('Y-m-01');
    $finActual = date('Y-m-t');
    $inicioAnterior = date('Y-m-01', strtotime('-1 month'));
    $finAnterior = date('Y-m-t', strtotime('-1 month'));
    $labelActual = date('F Y');
    $labelAnterior = date('F Y', strtotime('-1 month'));
} else {
    $inicioActual = date('Y-m-d', strtotime('monday this week'));
    $finActual = date('Y-m-d', strtotime('sunday this week'));
    $inicioAnterior = date('Y-m-d', strtotime('monday last week'));
    $finAnterior = date('Y-m-d', strtotime('sunday last week'));
    $labelActual = 'Semana Actual';
    $labelAnterior = 'Semana Anterior';
}

// ========================================
// FUNCIÓN PARA OBTENER MÉTRICAS DE UN PERÍODO
// ========================================
function obtenerMetricasPeriodo($db, $fechaInicio, $fechaFin) {
    // Total asignaciones y completadas
    $resultAsig = $db->fetchAll(
        "SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN TRIM(LOWER(estado)) IN ('completada', 'supervisada', 'rechazada') THEN 1 ELSE 0 END) as completadas,
            SUM(CASE WHEN TRIM(LOWER(estado)) = 'pendiente' THEN 1 ELSE 0 END) as pendientes,
            SUM(CASE WHEN TRIM(LOWER(estado)) = 'en_progreso' THEN 1 ELSE 0 END) as en_progreso
         FROM asignaciones 
         WHERE fecha BETWEEN ? AND ?",
        [$fechaInicio, $fechaFin]
    );
    $asig = $resultAsig[0] ?? ['total' => 0, 'completadas' => 0, 'pendientes' => 0, 'en_progreso' => 0];
    
    // Tiempo promedio
    $resultTiempo = $db->fetchAll(
        "SELECT 
            AVG(TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real)) as tiempo_promedio,
            SUM(TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real)) as tiempo_total
         FROM asignaciones 
         WHERE fecha BETWEEN ? AND ?
           AND TRIM(LOWER(estado)) IN ('completada', 'supervisada', 'rechazada')
           AND hora_inicio_real IS NOT NULL 
           AND hora_fin_real IS NOT NULL
           AND TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real) >= 0
           AND TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real) < 180",
        [$fechaInicio, $fechaFin]
    );
    $tiempo = $resultTiempo[0] ?? ['tiempo_promedio' => 0, 'tiempo_total' => 0];
    
    // Por tipo de limpieza
    $porTipo = $db->fetchAll(
        "SELECT 
            tipo_limpieza,
            COUNT(*) as total,
            SUM(CASE WHEN TRIM(LOWER(estado)) IN ('completada', 'supervisada', 'rechazada') THEN 1 ELSE 0 END) as completadas
         FROM asignaciones 
         WHERE fecha BETWEEN ? AND ?
         GROUP BY tipo_limpieza",
        [$fechaInicio, $fechaFin]
    );
    
    // Por turno
    $porTurno = $db->fetchAll(
        "SELECT 
            UPPER(COALESCE(c.turno, 'AM')) as turno,
            COUNT(a.id) as total,
            SUM(CASE WHEN TRIM(LOWER(a.estado)) IN ('completada', 'supervisada', 'rechazada') THEN 1 ELSE 0 END) as completadas
         FROM asignaciones a
         INNER JOIN camaristas c ON a.camarista_id = c.id
         WHERE a.fecha BETWEEN ? AND ?
         GROUP BY UPPER(COALESCE(c.turno, 'AM'))",
        [$fechaInicio, $fechaFin]
    );
    
    // Camaristas activos
    $resultCamaristas = $db->fetchAll(
        "SELECT COUNT(DISTINCT camarista_id) as activos
         FROM asignaciones 
         WHERE fecha BETWEEN ? AND ?",
        [$fechaInicio, $fechaFin]
    );
    $camaristasActivos = intval($resultCamaristas[0]['activos'] ?? 0);
    
    // Días trabajados
    $resultDias = $db->fetchAll(
        "SELECT COUNT(DISTINCT fecha) as dias
         FROM asignaciones 
         WHERE fecha BETWEEN ? AND ?",
        [$fechaInicio, $fechaFin]
    );
    $diasTrabajados = intval($resultDias[0]['dias'] ?? 0);
    
    return [
        'total' => intval($asig['total']),
        'completadas' => intval($asig['completadas']),
        'pendientes' => intval($asig['pendientes']),
        'en_progreso' => intval($asig['en_progreso']),
        'cumplimiento' => $asig['total'] > 0 ? round(($asig['completadas'] / $asig['total']) * 100, 1) : 0,
        'tiempo_promedio' => round(floatval($tiempo['tiempo_promedio']) ?: 0),
        'tiempo_total' => intval($tiempo['tiempo_total'] ?: 0),
        'horas_trabajadas' => round((floatval($tiempo['tiempo_total']) ?: 0) / 60, 1),
        'por_tipo' => $porTipo,
        'por_turno' => $porTurno,
        'camaristas_activos' => $camaristasActivos,
        'dias_trabajados' => $diasTrabajados,
        'promedio_diario' => $diasTrabajados > 0 ? round($asig['completadas'] / $diasTrabajados, 1) : 0
    ];
}

// Obtener métricas de ambos períodos
$metricasActual = obtenerMetricasPeriodo($db, $inicioActual, $finActual);
$metricasAnterior = obtenerMetricasPeriodo($db, $inicioAnterior, $finAnterior);

// Calcular variaciones
function calcularVariacion($actual, $anterior) {
    if ($anterior == 0) return $actual > 0 ? 100 : 0;
    return round((($actual - $anterior) / $anterior) * 100, 1);
}

$variaciones = [
    'total' => calcularVariacion($metricasActual['total'], $metricasAnterior['total']),
    'completadas' => calcularVariacion($metricasActual['completadas'], $metricasAnterior['completadas']),
    'cumplimiento' => round($metricasActual['cumplimiento'] - $metricasAnterior['cumplimiento'], 1),
    'tiempo_promedio' => calcularVariacion($metricasActual['tiempo_promedio'], $metricasAnterior['tiempo_promedio']),
    'promedio_diario' => calcularVariacion($metricasActual['promedio_diario'], $metricasAnterior['promedio_diario'])
];

// Tendencia diaria del período actual
$tendenciaDiaria = $db->fetchAll(
    "SELECT 
        DATE(fecha) as dia,
        COUNT(*) as total,
        SUM(CASE WHEN TRIM(LOWER(estado)) IN ('completada', 'supervisada', 'rechazada') THEN 1 ELSE 0 END) as completadas,
        AVG(CASE WHEN TRIM(LOWER(estado)) IN ('completada', 'supervisada', 'rechazada') AND hora_inicio_real IS NOT NULL AND hora_fin_real IS NOT NULL 
            AND TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real) >= 0
            AND TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real) < 180
            THEN TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real) ELSE NULL END) as tiempo_promedio
     FROM asignaciones
     WHERE fecha BETWEEN ? AND ?
     GROUP BY DATE(fecha)
     ORDER BY dia",
    [$inicioActual, $finActual]
);

// Tendencia diaria del período anterior (para comparar)
$tendenciaAnterior = $db->fetchAll(
    "SELECT 
        DATE(fecha) as dia,
        COUNT(*) as total,
        SUM(CASE WHEN TRIM(LOWER(estado)) IN ('completada', 'supervisada', 'rechazada') THEN 1 ELSE 0 END) as completadas
     FROM asignaciones
     WHERE fecha BETWEEN ? AND ?
     GROUP BY DATE(fecha)
     ORDER BY dia",
    [$inicioAnterior, $finAnterior]
);

// Top camaristas período actual
$topCamaristas = $db->fetchAll(
    "SELECT 
        c.id,
        c.nombre,
        c.apellido,
        COUNT(a.id) as total_tareas,
        SUM(CASE WHEN TRIM(LOWER(a.estado)) IN ('completada', 'supervisada', 'rechazada') THEN 1 ELSE 0 END) as completadas,
        AVG(CASE WHEN TRIM(LOWER(a.estado)) IN ('completada', 'supervisada', 'rechazada') AND a.hora_inicio_real IS NOT NULL AND a.hora_fin_real IS NOT NULL 
            AND TIMESTAMPDIFF(MINUTE, a.hora_inicio_real, a.hora_fin_real) >= 0
            AND TIMESTAMPDIFF(MINUTE, a.hora_inicio_real, a.hora_fin_real) < 180
            THEN TIMESTAMPDIFF(MINUTE, a.hora_inicio_real, a.hora_fin_real) ELSE NULL END) as tiempo_promedio
     FROM camaristas c
     INNER JOIN asignaciones a ON c.id = a.camarista_id
     WHERE a.fecha BETWEEN ? AND ?
     GROUP BY c.id, c.nombre, c.apellido
     HAVING completadas > 0
     ORDER BY completadas DESC
     LIMIT 5",
    [$inicioActual, $finActual]
);

// Histórico últimas 8 semanas o 6 meses según tipo
if ($tipoComparacion === 'mensual') {
    $historicoQuery = $db->fetchAll(
        "SELECT 
            periodo,
            label,
            SUM(total) as total,
            SUM(completadas) as completadas
         FROM (
             SELECT 
                 DATE_FORMAT(fecha, '%Y-%m') as periodo,
                 DATE_FORMAT(fecha, '%b %Y') as label,
                 1 as total,
                 CASE WHEN TRIM(LOWER(estado)) IN ('completada', 'supervisada', 'rechazada') THEN 1 ELSE 0 END as completadas
             FROM asignaciones
             WHERE fecha >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
         ) as subq
         GROUP BY periodo, label
         ORDER BY periodo"
    );
} else {
    $historicoQuery = $db->fetchAll(
        "SELECT 
            periodo,
            label,
            SUM(total) as total,
            SUM(completadas) as completadas
         FROM (
             SELECT 
                 YEARWEEK(fecha, 1) as periodo,
                 CONCAT('Sem ', WEEK(fecha, 1)) as label,
                 1 as total,
                 CASE WHEN TRIM(LOWER(estado)) IN ('completada', 'supervisada', 'rechazada') THEN 1 ELSE 0 END as completadas
             FROM asignaciones
             WHERE fecha >= DATE_SUB(CURDATE(), INTERVAL 8 WEEK)
         ) as subq
         GROUP BY periodo, label
         ORDER BY periodo"
    );
}

$sistemaNombre = $config->get('sistema_nombre', 'Aureo');

// Start buffering content
ob_start();
?>

<!-- PAGE HEADER -->
<div class="page-header">
    <h1 class="page-title">
        <i class="fas fa-chart-line"></i>
        Reporte Comparativo <?php echo ucfirst($tipoComparacion); ?>
    </h1>
    <div class="header-actions">
        <div class="toggle-group">
            <a href="?tipo=semanal" class="toggle-btn <?php echo $tipoComparacion === 'semanal' ? 'active' : ''; ?>">
                <i class="fas fa-calendar-week"></i> Semanal
            </a>
            <a href="?tipo=mensual" class="toggle-btn <?php echo $tipoComparacion === 'mensual' ? 'active' : ''; ?>">
                <i class="fas fa-calendar-alt"></i> Mensual
            </a>
        </div>
        <button class="btn btn-secondary no-print" onclick="window.print()">
            <i class="fas fa-print"></i> Imprimir
        </button>
    </div>
</div>

<!-- PERIOD INFO -->
<div class="period-info">
    <div class="period-box">
        <div class="period-label">Período Actual</div>
        <div class="period-dates"><?php echo $labelActual; ?></div>
    </div>
    <div class="period-vs">VS</div>
    <div class="period-box">
        <div class="period-label">Período Anterior</div>
        <div class="period-dates"><?php echo $labelAnterior; ?></div>
    </div>
</div>

<!-- COMPARISON CARDS -->
<div class="comparison-grid">
    <!-- Total Tareas -->
    <div class="comparison-card <?php echo $variaciones['total'] > 0 ? 'up' : ($variaciones['total'] < 0 ? 'down' : 'neutral'); ?>">
        <div class="comparison-header">
            <span class="comparison-title">Total de Tareas</span>
            <span class="comparison-variation <?php echo $variaciones['total'] > 0 ? 'up' : ($variaciones['total'] < 0 ? 'down' : 'neutral'); ?>">
                <?php if ($variaciones['total'] > 0): ?>
                    <i class="fas fa-arrow-up"></i> <?php echo $variaciones['total']; ?>%
                <?php elseif ($variaciones['total'] < 0): ?>
                    <i class="fas fa-arrow-down"></i> <?php echo abs($variaciones['total']); ?>%
                <?php else: ?>
                    <i class="fas fa-minus"></i> Sin cambio
                <?php endif; ?>
            </span>
        </div>
        <div class="comparison-values">
            <div class="comparison-value">
                <div class="comparison-value-label">Actual</div>
                <div class="comparison-current-value"><?php echo $metricasActual['total']; ?></div>
            </div>
            <div class="comparison-value">
                <div class="comparison-value-label">Anterior</div>
                <div class="comparison-previous-value"><?php echo $metricasAnterior['total']; ?></div>
            </div>
        </div>
    </div>

    <!-- Tareas Completadas -->
    <div class="comparison-card <?php echo $variaciones['completadas'] > 0 ? 'up' : ($variaciones['completadas'] < 0 ? 'down' : 'neutral'); ?>">
        <div class="comparison-header">
            <span class="comparison-title">Tareas Completadas</span>
            <span class="comparison-variation <?php echo $variaciones['completadas'] > 0 ? 'up' : ($variaciones['completadas'] < 0 ? 'down' : 'neutral'); ?>">
                <?php if ($variaciones['completadas'] > 0): ?>
                    <i class="fas fa-arrow-up"></i> <?php echo $variaciones['completadas']; ?>%
                <?php elseif ($variaciones['completadas'] < 0): ?>
                    <i class="fas fa-arrow-down"></i> <?php echo abs($variaciones['completadas']); ?>%
                <?php else: ?>
                    <i class="fas fa-minus"></i> Sin cambio
                <?php endif; ?>
            </span>
        </div>
        <div class="comparison-values">
            <div class="comparison-value">
                <div class="comparison-value-label">Actual</div>
                <div class="comparison-current-value"><?php echo $metricasActual['completadas']; ?></div>
            </div>
            <div class="comparison-value">
                <div class="comparison-value-label">Anterior</div>
                <div class="comparison-previous-value"><?php echo $metricasAnterior['completadas']; ?></div>
            </div>
        </div>
    </div>

    <!-- Cumplimiento -->
    <div class="comparison-card <?php echo $variaciones['cumplimiento'] > 0 ? 'up' : ($variaciones['cumplimiento'] < 0 ? 'down' : 'neutral'); ?>">
        <div class="comparison-header">
            <span class="comparison-title">Tasa de Cumplimiento</span>
            <span class="comparison-variation <?php echo $variaciones['cumplimiento'] > 0 ? 'up' : ($variaciones['cumplimiento'] < 0 ? 'down' : 'neutral'); ?>">
                <?php if ($variaciones['cumplimiento'] > 0): ?>
                    <i class="fas fa-arrow-up"></i> +<?php echo $variaciones['cumplimiento']; ?>pp
                <?php elseif ($variaciones['cumplimiento'] < 0): ?>
                    <i class="fas fa-arrow-down"></i> <?php echo $variaciones['cumplimiento']; ?>pp
                <?php else: ?>
                    <i class="fas fa-minus"></i> Sin cambio
                <?php endif; ?>
            </span>
        </div>
        <div class="comparison-values">
            <div class="comparison-value">
                <div class="comparison-value-label">Actual</div>
                <div class="comparison-current-value"><?php echo $metricasActual['cumplimiento']; ?>%</div>
            </div>
            <div class="comparison-value">
                <div class="comparison-value-label">Anterior</div>
                <div class="comparison-previous-value"><?php echo $metricasAnterior['cumplimiento']; ?>%</div>
            </div>
        </div>
    </div>

    <!-- Tiempo Promedio -->
    <div class="comparison-card <?php echo $variaciones['tiempo_promedio'] < 0 ? 'up' : ($variaciones['tiempo_promedio'] > 0 ? 'down' : 'neutral'); ?>">
        <div class="comparison-header">
            <span class="comparison-title">Tiempo Promedio</span>
            <span class="comparison-variation <?php echo $variaciones['tiempo_promedio'] < 0 ? 'up' : ($variaciones['tiempo_promedio'] > 0 ? 'down' : 'neutral'); ?>">
                <?php if ($variaciones['tiempo_promedio'] < 0): ?>
                    <i class="fas fa-arrow-down"></i> <?php echo abs($variaciones['tiempo_promedio']); ?>% (Mejor)
                <?php elseif ($variaciones['tiempo_promedio'] > 0): ?>
                    <i class="fas fa-arrow-up"></i> <?php echo $variaciones['tiempo_promedio']; ?>% (Peor)
                <?php else: ?>
                    <i class="fas fa-minus"></i> Sin cambio
                <?php endif; ?>
            </span>
        </div>
        <div class="comparison-values">
            <div class="comparison-value">
                <div class="comparison-value-label">Actual</div>
                <div class="comparison-current-value"><?php echo $metricasActual['tiempo_promedio']; ?>m</div>
            </div>
            <div class="comparison-value">
                <div class="comparison-value-label">Anterior</div>
                <div class="comparison-previous-value"><?php echo $metricasAnterior['tiempo_promedio']; ?>m</div>
            </div>
        </div>
    </div>

    <!-- Promedio Diario -->
    <div class="comparison-card <?php echo $variaciones['promedio_diario'] > 0 ? 'up' : ($variaciones['promedio_diario'] < 0 ? 'down' : 'neutral'); ?>">
        <div class="comparison-header">
            <span class="comparison-title">Promedio Diario</span>
            <span class="comparison-variation <?php echo $variaciones['promedio_diario'] > 0 ? 'up' : ($variaciones['promedio_diario'] < 0 ? 'down' : 'neutral'); ?>">
                <?php if ($variaciones['promedio_diario'] > 0): ?>
                    <i class="fas fa-arrow-up"></i> <?php echo $variaciones['promedio_diario']; ?>%
                <?php elseif ($variaciones['promedio_diario'] < 0): ?>
                    <i class="fas fa-arrow-down"></i> <?php echo abs($variaciones['promedio_diario']); ?>%
                <?php else: ?>
                    <i class="fas fa-minus"></i> Sin cambio
                <?php endif; ?>
            </span>
        </div>
        <div class="comparison-values">
            <div class="comparison-value">
                <div class="comparison-value-label">Actual</div>
                <div class="comparison-current-value"><?php echo $metricasActual['promedio_diario']; ?></div>
            </div>
            <div class="comparison-value">
                <div class="comparison-value-label">Anterior</div>
                <div class="comparison-previous-value"><?php echo $metricasAnterior['promedio_diario']; ?></div>
            </div>
        </div>
    </div>
</div>

<!-- CHARTS SECTION -->
<div class="section-card">
    <h3 class="section-title">
        <i class="fas fa-chart-line"></i>
        Tendencia Diaria
    </h3>
    <div class="grid-2">
        <div>
            <div class="chart-container">
                <canvas id="chartTendencia"></canvas>
            </div>
        </div>
        <div>
            <div class="chart-container">
                <canvas id="chartHistorico"></canvas>
            </div>
        </div>
    </div>
</div>

<!-- TOP CAMARISTAS -->
<div class="section-card">
    <h3 class="section-title">
        <i class="fas fa-star"></i>
        Top 5 Camaristas
    </h3>
    <div class="table-wrapper">
        <table>
            <thead>
                <tr>
                    <th>Camarista</th>
                    <th>Tareas</th>
                    <th>Completadas</th>
                    <th>Tiempo Prom.</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($topCamaristas as $camarista): ?>
                <tr>
                    <td><?php echo htmlspecialchars($camarista['nombre'] . ' ' . $camarista['apellido']); ?></td>
                    <td><?php echo $camarista['total_tareas']; ?></td>
                    <td><span class="badge badge-success"><?php echo $camarista['completadas']; ?></span></td>
                    <td><?php echo round($camarista['tiempo_promedio'] ?? 0); ?> min</td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- BY TYPE & SHIFT -->
<div class="section-card">
    <h3 class="section-title">
        <i class="fas fa-list"></i>
        Desglose Actual
    </h3>
    <div class="grid-2">
        <div>
            <h4 style="margin-bottom: 12px; color: var(--text-dark);">Por Tipo de Limpieza</h4>
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Tipo</th>
                            <th>Total</th>
                            <th>Completadas</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($metricasActual['por_tipo'] as $tipo): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($tipo['tipo_limpieza'] ?: 'General'); ?></td>
                            <td><?php echo $tipo['total']; ?></td>
                            <td><span class="badge badge-info"><?php echo $tipo['completadas']; ?></span></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div>
            <h4 style="margin-bottom: 12px; color: var(--text-dark);">Por Turno</h4>
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Turno</th>
                            <th>Total</th>
                            <th>Completadas</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($metricasActual['por_turno'] as $turno): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($turno['turno']); ?></td>
                            <td><?php echo $turno['total']; ?></td>
                            <td><span class="badge badge-success"><?php echo $turno['completadas']; ?></span></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- SUMMARY STATS -->
<div class="section-card">
    <h3 class="section-title">
        <i class="fas fa-info-circle"></i>
        Resumen General
    </h3>
    <div class="grid-2">
        <div>
            <h4 style="margin-bottom: 12px; color: var(--text-dark);">Período Actual</h4>
            <div class="mini-stats">
                <div class="mini-stat">
                    <div class="mini-stat-value"><?php echo $metricasActual['total']; ?></div>
                    <div class="mini-stat-label">Total</div>
                </div>
                <div class="mini-stat">
                    <div class="mini-stat-value"><?php echo $metricasActual['cumplimiento']; ?>%</div>
                    <div class="mini-stat-label">Cumplimiento</div>
                </div>
                <div class="mini-stat">
                    <div class="mini-stat-value"><?php echo $metricasActual['camaristas_activos']; ?></div>
                    <div class="mini-stat-label">Camaristas</div>
                </div>
                <div class="mini-stat">
                    <div class="mini-stat-value"><?php echo $metricasActual['dias_trabajados']; ?></div>
                    <div class="mini-stat-label">Días</div>
                </div>
                <div class="mini-stat">
                    <div class="mini-stat-value"><?php echo $metricasActual['pendientes']; ?></div>
                    <div class="mini-stat-label">Pendientes</div>
                </div>
            </div>
        </div>
        <div>
            <h4 style="margin-bottom: 12px; color: var(--text-dark);">Período Anterior</h4>
            <div class="mini-stats">
                <div class="mini-stat">
                    <div class="mini-stat-value"><?php echo $metricasAnterior['total']; ?></div>
                    <div class="mini-stat-label">Total</div>
                </div>
                <div class="mini-stat">
                    <div class="mini-stat-value"><?php echo $metricasAnterior['cumplimiento']; ?>%</div>
                    <div class="mini-stat-label">Cumplimiento</div>
                </div>
                <div class="mini-stat">
                    <div class="mini-stat-value"><?php echo $metricasAnterior['camaristas_activos']; ?></div>
                    <div class="mini-stat-label">Camaristas</div>
                </div>
                <div class="mini-stat">
                    <div class="mini-stat-value"><?php echo $metricasAnterior['dias_trabajados']; ?></div>
                    <div class="mini-stat-label">Días</div>
                </div>
                <div class="mini-stat">
                    <div class="mini-stat-value"><?php echo $metricasAnterior['pendientes']; ?></div>
                    <div class="mini-stat-label">Pendientes</div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ANALYSIS -->
<div class="analysis-box">
    <h4><i class="fas fa-clipboard-check"></i> Análisis Comparativo</h4>
    <p>
        Comparando <span class="highlight"><?php echo $labelActual; ?></span> vs <span class="highlight"><?php echo $labelAnterior; ?></span>:
    </p>
    <p>
        <?php if ($variaciones['completadas'] > 0): ?>
        <i class="fas fa-arrow-up trend-up"></i> Las tareas completadas <span class="highlight trend-up">aumentaron un <?php echo $variaciones['completadas']; ?>%</span>
        <?php elseif ($variaciones['completadas'] < 0): ?>
        <i class="fas fa-arrow-down trend-down"></i> Las tareas completadas <span class="highlight trend-down">disminuyeron un <?php echo abs($variaciones['completadas']); ?>%</span>
        <?php else: ?>
        <i class="fas fa-minus"></i> Las tareas completadas se <span class="highlight">mantuvieron estables</span>
        <?php endif; ?>
        (<?php echo $metricasActual['completadas']; ?> vs <?php echo $metricasAnterior['completadas']; ?>).
    </p>
    <p>
        <?php if ($variaciones['cumplimiento'] > 0): ?>
        La tasa de cumplimiento <span class="highlight trend-up">mejoró <?php echo $variaciones['cumplimiento']; ?> puntos</span>
        <?php elseif ($variaciones['cumplimiento'] < 0): ?>
        La tasa de cumplimiento <span class="highlight trend-down">bajó <?php echo abs($variaciones['cumplimiento']); ?> puntos</span>
        <?php else: ?>
        La tasa de cumplimiento se <span class="highlight">mantuvo igual</span>
        <?php endif; ?>
        alcanzando <span class="highlight"><?php echo $metricasActual['cumplimiento']; ?>%</span>.
    </p>
    <p>
        <?php if ($variaciones['tiempo_promedio'] < 0): ?>
        <i class="fas fa-bolt trend-up"></i> El tiempo promedio de limpieza <span class="highlight trend-up">mejoró un <?php echo abs($variaciones['tiempo_promedio']); ?>%</span>, 
        pasando de <?php echo $metricasAnterior['tiempo_promedio']; ?> a <?php echo $metricasActual['tiempo_promedio']; ?> minutos.
        <?php elseif ($variaciones['tiempo_promedio'] > 0): ?>
        <i class="fas fa-clock trend-down"></i> El tiempo promedio de limpieza <span class="highlight trend-down">aumentó un <?php echo $variaciones['tiempo_promedio']; ?>%</span>.
        Se recomienda revisar los procesos.
        <?php else: ?>
        El tiempo promedio de limpieza se mantuvo en <span class="highlight"><?php echo $metricasActual['tiempo_promedio']; ?> minutos</span>.
        <?php endif; ?>
    </p>
    <div class="analysis-footer">
        Reporte generado el <?php echo date('d/m/Y H:i'); ?> por <?php echo htmlspecialchars($user['nombre']); ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Chart: Tendencia diaria
    const tendenciaData = <?php echo json_encode($tendenciaDiaria); ?>;
    const diasLabels = tendenciaData.map(d => {
        const fecha = new Date(d.dia);
        return fecha.toLocaleDateString('es-AR', { weekday: 'short', day: '2-digit' });
    });
    const completadasData = tendenciaData.map(d => parseInt(d.completadas));
    const tiemposData = tendenciaData.map(d => d.tiempo_promedio ? Math.round(d.tiempo_promedio) : 0);

    const ctxTendencia = document.getElementById('chartTendencia').getContext('2d');
    new Chart(ctxTendencia, {
        type: 'line',
        data: {
            labels: diasLabels,
            datasets: [{
                label: 'Completadas',
                data: completadasData,
                borderColor: '#1a237e',
                backgroundColor: 'rgba(26, 35, 126, 0.1)',
                fill: true,
                tension: 0.3,
                yAxisID: 'y'
            }, {
                label: 'Tiempo Prom. (min)',
                data: tiemposData,
                borderColor: '#f39c12',
                backgroundColor: 'transparent',
                borderDash: [5, 5],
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
                    beginAtZero: true,
                    title: { display: true, text: 'Completadas' }
                },
                y1: {
                    type: 'linear',
                    position: 'right',
                    beginAtZero: true,
                    title: { display: true, text: 'Minutos' },
                    grid: { drawOnChartArea: false }
                }
            }
        }
    });

    // Chart: Histórico
    const historicoData = <?php echo json_encode($historicoQuery); ?>;
    const historicoLabels = historicoData.map(h => h.label);
    const historicoCompletadas = historicoData.map(h => parseInt(h.completadas));
    const historicoTotal = historicoData.map(h => parseInt(h.total));

    const ctxHistorico = document.getElementById('chartHistorico').getContext('2d');
    new Chart(ctxHistorico, {
        type: 'bar',
        data: {
            labels: historicoLabels,
            datasets: [{
                label: 'Completadas',
                data: historicoCompletadas,
                backgroundColor: 'rgba(40, 167, 69, 0.8)',
                borderRadius: 4
            }, {
                label: 'Total',
                data: historicoTotal,
                backgroundColor: 'rgba(26, 35, 126, 0.3)',
                borderRadius: 4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'bottom' } },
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
<?php
$content = ob_get_clean();

TemplateHelper::layout('base', array(
    'pageTitle' => 'Reporte Comparativo ' . ucfirst($tipoComparacion),
    'currentPage' => 'reporte-comparativo',
    'content' => $content,
    'extraCss' => array('assets/css/reportes-base.css?v='.rand(1, 9999), 'assets/css/reporte_comparativo.css?v='.rand(1, 9999), 'assets/css/mobile-responsive.css?v='.rand(1, 9999))
));
