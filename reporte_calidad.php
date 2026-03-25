<?php
/**
 * reporte_calidad.php - Reporte de Control de Calidad
 * Inspecciones, rechazos y seguimiento de estándares de limpieza
 * REFACTORIZADO: Template system con ob_start() buffer
 */

require_once __DIR__ . '/includes/Auth.php';
require_once __DIR__ . '/includes/Config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/TemplateHelper.php';

$auth = Auth::getInstance();
$auth->requireAuth('login.php');
$isAdmin = $auth->isAdmin();
$isSupervisor = $auth->isSupervisor();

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

// Verificar si existe la tabla de inspecciones
$tablaExiste = false;
try {
    $db->fetchOne("SELECT 1 FROM inspecciones_calidad LIMIT 1");
    $tablaExiste = true;
} catch (Exception $e) {
    $tablaExiste = false;
}

if (!$tablaExiste) {
    // Crear tabla de inspecciones
    $db->execute("
        CREATE TABLE IF NOT EXISTS inspecciones_calidad (
            id INT AUTO_INCREMENT PRIMARY KEY,
            asignacion_id INT,
            habitacion VARCHAR(10) NOT NULL,
            camarista_id INT,
            inspector VARCHAR(100),
            fecha_inspeccion DATETIME,
            resultado ENUM('APROBADA','RECHAZADA') DEFAULT 'APROBADA',
            puntuacion INT DEFAULT 100,
            observaciones TEXT,
            problemas_encontrados TEXT,
            requiere_reentrenamiento TINYINT(1) DEFAULT 0,
            tiempo_inspeccion INT COMMENT 'Minutos',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_asignacion (asignacion_id),
            INDEX idx_habitacion (habitacion),
            INDEX idx_camarista (camarista_id),
            INDEX idx_fecha (fecha_inspeccion),
            INDEX idx_resultado (resultado),
            FOREIGN KEY (camarista_id) REFERENCES camaristas(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    
    // Crear tabla de problemas de calidad
    $db->execute("
        CREATE TABLE IF NOT EXISTS problemas_calidad (
            id INT AUTO_INCREMENT PRIMARY KEY,
            codigo VARCHAR(50) UNIQUE NOT NULL,
            descripcion VARCHAR(200),
            categoria VARCHAR(50),
            severidad ENUM('BAJA','MEDIA','ALTA','CRITICA') DEFAULT 'MEDIA',
            activo TINYINT(1) DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    
    // Insertar problemas de ejemplo
    $problemasEjemplo = array(
        array('BED_UNMADE', 'Cama sin hacer correctamente', 'Dormitorio', 'CRITICA'),
        array('BATHROOM_DIRTY', 'Baño sucio', 'Baño', 'ALTA'),
        array('DUST', 'Polvo visible', 'General', 'MEDIA'),
        array('TRASH_FULL', 'Papeleras sin vaciar', 'General', 'MEDIA'),
        array('TOWELS_MISSING', 'Toallas faltantes', 'Baño', 'ALTA'),
        array('AMENITIES_MISSING', 'Amenidades faltantes', 'Baño', 'MEDIA'),
        array('STAINS', 'Manchas visibles', 'General', 'ALTA'),
        array('FLOOR_DIRTY', 'Piso sucio', 'General', 'MEDIA'),
        array('MIRROR_DIRTY', 'Espejos sucios', 'Baño', 'BAJA'),
        array('WINDOW_DIRTY', 'Ventanas sucias', 'Dormitorio', 'BAJA'),
        array('ODOR', 'Mal olor', 'General', 'ALTA'),
        array('FURNITURE_DUSTY', 'Muebles con polvo', 'Dormitorio', 'MEDIA'),
        array('LINEN_STAINED', 'Ropa de cama manchada', 'Dormitorio', 'CRITICA'),
        array('AC_FILTER', 'Filtro A/C sucio', 'Técnico', 'BAJA'),
        array('SUPPLIES_LOW', 'Suministros bajos', 'General', 'BAJA')
    );
    
    foreach ($problemasEjemplo as $p) {
        try {
            $db->execute(
                "INSERT IGNORE INTO problemas_calidad (codigo, descripcion, categoria, severidad) VALUES (?, ?, ?, ?)",
                $p
            );
        } catch (Exception $e) {
            // Ignorar duplicados
        }
    }
    
    $tablaExiste = true;
}

// Obtener camaristas para filtro
$camaristas = $db->fetchAll("SELECT id, nombre, apellido FROM camaristas WHERE activo = 1 ORDER BY nombre");

// Parámetros de consulta
$whereClause = "WHERE i.fecha_inspeccion BETWEEN ? AND ?";
$params = array($fechaInicio . ' 00:00:00', $fechaFin . ' 23:59:59');

if ($camaristaId) {
    $whereClause .= " AND i.camarista_id = ?";
    $params[] = $camaristaId;
}

// KPIs principales
$totalInspecciones = $db->fetchColumn("SELECT COUNT(*) FROM inspecciones_calidad i $whereClause", $params);
$aprobadas = $db->fetchColumn("SELECT COUNT(*) FROM inspecciones_calidad i $whereClause AND i.resultado = 'APROBADA'", $params);
$rechazadas = $db->fetchColumn("SELECT COUNT(*) FROM inspecciones_calidad i $whereClause AND i.resultado = 'RECHAZADA'", $params);

$tasaAprobacion = $totalInspecciones > 0 ? round(($aprobadas / $totalInspecciones) * 100, 1) : 0;
$tasaRechazo = $totalInspecciones > 0 ? round(($rechazadas / $totalInspecciones) * 100, 1) : 0;

// Puntuación promedio
$puntuacionPromedio = $db->fetchColumn("SELECT AVG(i.puntuacion) FROM inspecciones_calidad i $whereClause", $params);
$puntuacionPromedio = $puntuacionPromedio ? round($puntuacionPromedio, 1) : 0;

// Total de asignaciones completadas en el período
$totalCompletadas = $db->fetchColumn(
    "SELECT COUNT(*) FROM asignaciones WHERE TRIM(LOWER(estado)) IN ('completada', 'supervisada', 'rechazada') AND fecha BETWEEN ? AND ?",
    array($fechaInicio, $fechaFin)
);

$tasaInspeccion = $totalCompletadas > 0 ? round(($totalInspecciones / $totalCompletadas) * 100, 1) : 0;

// Rendimiento por camarista
$porCamarista = $db->fetchAll(
    "SELECT c.nombre, c.apellido, c.id,
            COUNT(i.id) as total_inspecciones,
            SUM(CASE WHEN i.resultado = 'APROBADA' THEN 1 ELSE 0 END) as aprobadas,
            SUM(CASE WHEN i.resultado = 'RECHAZADA' THEN 1 ELSE 0 END) as rechazadas,
            AVG(i.puntuacion) as puntuacion_promedio,
            SUM(i.requiere_reentrenamiento) as veces_reentrenamiento
     FROM camaristas c
     LEFT JOIN inspecciones_calidad i ON c.id = i.camarista_id AND i.fecha_inspeccion BETWEEN ? AND ?
     WHERE c.activo = 1 " . ($camaristaId ? "AND c.id = $camaristaId" : "") . "
     GROUP BY c.id, c.nombre, c.apellido
     HAVING total_inspecciones > 0
     ORDER BY puntuacion_promedio DESC",
    array($fechaInicio . ' 00:00:00', $fechaFin . ' 23:59:59')
);

// Problemas más comunes
$problemasComunes = $db->fetchAll(
    "SELECT p.codigo, p.descripcion, p.categoria, p.severidad, COUNT(*) as frecuencia
     FROM inspecciones_calidad i
     INNER JOIN problemas_calidad p ON FIND_IN_SET(p.codigo, i.problemas_encontrados) > 0
     $whereClause
     GROUP BY p.codigo, p.descripcion, p.categoria, p.severidad
     ORDER BY frecuencia DESC
     LIMIT 10",
    $params
);

// Tendencia mensual
$tendenciaMensual = $db->fetchAll(
    "SELECT DATE_FORMAT(i.fecha_inspeccion, '%Y-%m') as mes,
            COUNT(*) as total,
            SUM(CASE WHEN i.resultado = 'APROBADA' THEN 1 ELSE 0 END) as aprobadas,
            AVG(i.puntuacion) as puntuacion_promedio
     FROM inspecciones_calidad i
     WHERE i.fecha_inspeccion >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
     GROUP BY DATE_FORMAT(i.fecha_inspeccion, '%Y-%m')
     ORDER BY mes",
    array()
);

// Problemas por categoría
$porCategoria = $db->fetchAll(
    "SELECT p.categoria, COUNT(*) as total, p.severidad
     FROM inspecciones_calidad i
     INNER JOIN problemas_calidad p ON FIND_IN_SET(p.codigo, i.problemas_encontrados) > 0
     $whereClause
     GROUP BY p.categoria, p.severidad
     ORDER BY total DESC",
    $params
);

$sistemaNombre = $config->get('sistema_nombre', 'Aureo');

// Start output buffering
ob_start();
?>

<!-- PAGE HEADER -->
<div class="page-header">
    <h1 class="page-title">
        <i class="fas fa-check-circle"></i>
        Control de Calidad
    </h1>
    <div class="header-actions">
        <button class="btn btn-secondary no-print" onclick="window.print()">
            <i class="fas fa-print"></i> Imprimir
        </button>
        <a href="inspecciones.php" class="btn btn-primary no-print">
            <i class="fas fa-plus"></i> Nueva Inspección
        </a>
    </div>
</div>

<!-- FILTERS -->
<div class="filters-card no-print">
    <div class="filter-group">
        <label>Fecha Inicio</label>
        <form method="get" style="display: contents;">
            <input type="date" name="fecha_inicio" value="<?php echo $fechaInicio; ?>">
    </div>
    <div class="filter-group">
        <label>Fecha Fin</label>
        <input type="date" name="fecha_fin" value="<?php echo $fechaFin; ?>">
    </div>
    <div class="filter-group">
        <label>Camarista</label>
        <select name="camarista_id" class="filter-select">
            <option value="">Todas</option>
            <?php foreach ($camaristas as $c): ?>
            <option value="<?php echo $c['id']; ?>" <?php echo $camaristaId == $c['id'] ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($c['nombre'] . ' ' . $c['apellido']); ?>
            </option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn btn-primary">
        <i class="fas fa-filter"></i> Filtrar
    </button>
        </form>
</div>

<!-- KPI GRID -->
<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-icon"><i class="fas fa-file-alt"></i></div>
        <div class="kpi-value"><?php echo $totalInspecciones; ?></div>
        <div class="kpi-label">Total Inspecciones</div>
    </div>
    
    <div class="kpi-card success">
        <div class="kpi-icon"><i class="fas fa-check"></i></div>
        <div class="kpi-value"><?php echo $tasaAprobacion; ?>%</div>
        <div class="kpi-label">Tasa Aprobación</div>
        <div class="kpi-sublabel"><?php echo $aprobadas; ?> aprobadas</div>
    </div>
    
    <div class="kpi-card danger">
        <div class="kpi-icon"><i class="fas fa-times"></i></div>
        <div class="kpi-value"><?php echo $tasaRechazo; ?>%</div>
        <div class="kpi-label">Tasa Rechazo</div>
        <div class="kpi-sublabel"><?php echo $rechazadas; ?> rechazadas</div>
    </div>
    
    <div class="kpi-card info">
        <div class="kpi-icon"><i class="fas fa-star"></i></div>
        <div class="kpi-value"><?php echo $puntuacionPromedio; ?></div>
        <div class="kpi-label">Puntuación Promedio</div>
        <div class="kpi-sublabel">de 100</div>
    </div>
    
    <div class="kpi-card warning">
        <div class="kpi-icon"><i class="fas fa-search"></i></div>
        <div class="kpi-value"><?php echo $tasaInspeccion; ?>%</div>
        <div class="kpi-label">Tasa Inspección</div>
        <div class="kpi-sublabel">de completadas</div>
    </div>
</div>

<!-- PERFORMANCE BY CAMARISTA -->
<div class="section-card">
    <h3 class="section-title">
        <i class="fas fa-users"></i>
        Rendimiento por Camarista
    </h3>
    <div class="table-container">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Camarista</th>
                    <th>Inspecciones</th>
                    <th>Aprobadas</th>
                    <th>Rechazadas</th>
                    <th>Puntuación</th>
                    <th>Reentrenamiento</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($porCamarista as $camarista): ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars($camarista['nombre'] . ' ' . $camarista['apellido']); ?></strong></td>
                    <td><?php echo $camarista['total_inspecciones']; ?></td>
                    <td><span class="badge badge-success"><?php echo $camarista['aprobadas']; ?></span></td>
                    <td><span class="badge badge-danger"><?php echo $camarista['rechazadas']; ?></span></td>
                    <td>
                        <strong><?php echo round($camarista['puntuacion_promedio'] ?? 0); ?>/100</strong>
                    </td>
                    <td><?php echo $camarista['veces_reentrenamiento'] ?? 0; ?> veces</td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- PROBLEMAS COMUNES -->
<div class="section-card">
    <h3 class="section-title">
        <i class="fas fa-exclamation-circle"></i>
        Problemas Más Comunes
    </h3>
    <div class="table-container">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Problema</th>
                    <th>Categoría</th>
                    <th>Severidad</th>
                    <th>Frecuencia</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($problemasComunes as $problema): ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars($problema['descripcion']); ?></strong></td>
                    <td><?php echo htmlspecialchars($problema['categoria']); ?></td>
                    <td>
                        <?php 
                        $badgeClass = 'badge-info';
                        if ($problema['severidad'] == 'CRITICA') $badgeClass = 'badge-danger';
                        elseif ($problema['severidad'] == 'ALTA') $badgeClass = 'badge-warning';
                        elseif ($problema['severidad'] == 'MEDIA') $badgeClass = 'badge-warning';
                        ?>
                        <span class="badge <?php echo $badgeClass; ?>"><?php echo htmlspecialchars($problema['severidad']); ?></span>
                    </td>
                    <td><?php echo $problema['frecuencia']; ?> veces</td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ANALYSIS BOX -->
<div class="analysis-box">
    <h4>
        <i class="fas fa-chart-pie"></i>
        Análisis de Calidad
    </h4>
    <p>
        Se realizaron <span class="highlight"><?php echo $totalInspecciones; ?> inspecciones</span> con una tasa de aprobación del 
        <span class="highlight"><?php echo $tasaAprobacion; ?>%</span> (<?php echo $aprobadas; ?> aprobadas, <?php echo $rechazadas; ?> rechazadas).
    </p>
    <p>
        La puntuación promedio alcanzó <span class="highlight"><?php echo $puntuacionPromedio; ?> de 100 puntos</span>, 
        representando <span class="highlight"><?php echo $tasaInspeccion; ?>%</span> de las asignaciones completadas en el período.
    </p>
    <?php if (count($problemasComunes) > 0): ?>
    <p>
        El problema más frecuente identificado fue <span class="highlight"><?php echo htmlspecialchars($problemasComunes[0]['descripcion']); ?></span>
        (<?php echo $problemasComunes[0]['frecuencia']; ?> veces), requiriendo enfoque en capacitación y supervisión.
    </p>
    <?php endif; ?>
    <div class="analysis-footer">
        Reporte generado el <?php echo date('d/m/Y H:i:s'); ?>
    </div>
</div>

<?php
$content = ob_get_clean();

TemplateHelper::layout('base', array(
    'pageTitle' => 'Control de Calidad',
    'currentPage' => 'calidad',
    'content' => $content,
    'extraCss' => array('assets/css/reportes-base.css?v='.rand(1, 9999), 'assets/css/reporte_calidad.css?v='.rand(1, 9999), 'assets/css/mobile-responsive.css?v='.rand(1, 9999))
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
