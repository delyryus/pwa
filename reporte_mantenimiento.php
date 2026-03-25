<?php
/**
 * reporte_mantenimiento.php - Reporte de Mantenimiento Preventivo
 * Análisis de tickets, habitaciones problemáticas y tiempos de resolución
 * REFACTORIZADO: Template system con ob_start() buffer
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
$codigoFilter = isset($_GET['codigo']) ? $_GET['codigo'] : '';
$statusFilter = isset($_GET['status']) ? $_GET['status'] : '';

// Verificar si existe la tabla room_maintenance
$tablaExiste = false;
try {
    $db->fetchOne("SELECT 1 FROM room_maintenance LIMIT 1");
    $tablaExiste = true;
} catch (Exception $e) {
    $tablaExiste = false;
}

if (!$tablaExiste) {
    // Crear tablas necesarias
    $db->execute("
        CREATE TABLE IF NOT EXISTS room_maintenance (
            id INT AUTO_INCREMENT PRIMARY KEY,
            room_number VARCHAR(10) NOT NULL COLLATE utf8mb4_unicode_ci,
            reason_code VARCHAR(50) COLLATE utf8mb4_unicode_ci,
            description TEXT COLLATE utf8mb4_unicode_ci,
            status VARCHAR(20) DEFAULT 'UNRESOLVED' COLLATE utf8mb4_unicode_ci,
            priority INT DEFAULT 5,
            reported_time DATETIME,
            resolved_time DATETIME,
            reported_by VARCHAR(100) COLLATE utf8mb4_unicode_ci,
            resolved_by VARCHAR(100) COLLATE utf8mb4_unicode_ci,
            cost DECIMAL(10,2) DEFAULT 0,
            notes TEXT COLLATE utf8mb4_unicode_ci,
            foto_problema VARCHAR(255) COLLATE utf8mb4_unicode_ci COMMENT 'Nombre del archivo de foto del problema',
            prioridad_texto VARCHAR(20) COLLATE utf8mb4_unicode_ci DEFAULT 'MEDIA',
            tecnico_id INT COMMENT 'ID del técnico asignado',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_room (room_number),
            INDEX idx_status (status),
            INDEX idx_code (reason_code),
            INDEX idx_reported (reported_time),
            INDEX idx_tecnico (tecnico_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    
    $db->execute("
        CREATE TABLE IF NOT EXISTS codigos_mantenimiento (
            id INT AUTO_INCREMENT PRIMARY KEY,
            codigo VARCHAR(50) UNIQUE NOT NULL COLLATE utf8mb4_unicode_ci,
            descripcion VARCHAR(200) COLLATE utf8mb4_unicode_ci,
            categoria VARCHAR(50) COLLATE utf8mb4_unicode_ci,
            tiempo_estimado INT COMMENT 'Minutos estimados de resolución',
            activo TINYINT(1) DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    
    // Insertar códigos de ejemplo
    $codigosEjemplo = array(
        array('PLUMB', 'Problemas de Plomería', 'Plomería', 120),
        array('ELEC', 'Problemas Eléctricos', 'Eléctrico', 90),
        array('HVAC', 'Climatización / A/C', 'Clima', 180),
        array('FURN', 'Mobiliario Dañado', 'Mobiliario', 60),
        array('PAINT', 'Pintura / Paredes', 'Pintura', 240),
        array('CLEAN', 'Limpieza Profunda Requerida', 'Limpieza', 90),
        array('LOCK', 'Cerraduras / Llaves', 'Seguridad', 45),
        array('WINDOW', 'Ventanas / Cortinas', 'Ventanas', 60),
        array('BATH', 'Baño (sanitarios, ducha)', 'Baño', 120),
        array('TV', 'TV / Electrónicos', 'Electrónica', 60),
        array('WIFI', 'Internet / WiFi', 'Tecnología', 30),
        array('NOISE', 'Ruido / Aislamiento', 'Varios', 90),
        array('SMELL', 'Olores', 'Limpieza', 60),
        array('PEST', 'Control de Plagas', 'Plagas', 120),
        array('OTHER', 'Otros', 'Varios', 60)
    );
    
    foreach ($codigosEjemplo as $codigo) {
        try {
            $db->execute(
                "INSERT IGNORE INTO codigos_mantenimiento (codigo, descripcion, categoria, tiempo_estimado) VALUES (?, ?, ?, ?)",
                $codigo
            );
        } catch (Exception $e) {
            // Ignorar duplicados
        }
    }
    
    $tablaExiste = true;
}

// Consultas principales
$whereClause = "WHERE rm.reported_time BETWEEN ? AND ?";
$params = array($fechaInicio . ' 00:00:00', $fechaFin . ' 23:59:59');

if ($codigoFilter) {
    $whereClause .= " AND rm.reason_code = ?";
    $params[] = $codigoFilter;
}

if ($statusFilter) {
    $whereClause .= " AND rm.status = ?";
    $params[] = $statusFilter;
}

// KPIs principales
$totalTickets = $db->fetchColumn("SELECT COUNT(*) FROM room_maintenance rm $whereClause", $params);
$resueltos = $db->fetchColumn("SELECT COUNT(*) FROM room_maintenance rm $whereClause AND rm.status = 'RESOLVED'", $params);
$pendientes = $db->fetchColumn("SELECT COUNT(*) FROM room_maintenance rm $whereClause AND rm.status = 'UNRESOLVED'", $params);
$enProgreso = $db->fetchColumn("SELECT COUNT(*) FROM room_maintenance rm $whereClause AND rm.status = 'IN_PROGRESS'", $params);

$tasaResolucion = $totalTickets > 0 ? round(($resueltos / $totalTickets) * 100, 1) : 0;

// Tiempo promedio de resolución (en horas)
$tiempoPromedio = $db->fetchColumn(
    "SELECT AVG(TIMESTAMPDIFF(MINUTE, rm.reported_time, rm.resolved_time)) / 60
     FROM room_maintenance rm $whereClause AND rm.status = 'RESOLVED'",
    $params
);
$tiempoPromedio = $tiempoPromedio ? round($tiempoPromedio, 1) : 0;

// Costo total
$costoTotal = $db->fetchColumn("SELECT SUM(rm.cost) FROM room_maintenance rm $whereClause", $params);
$costoTotal = $costoTotal ? $costoTotal : 0;

// Tickets urgentes (>24h sin resolver)
$urgentes = $db->fetchColumn(
    "SELECT COUNT(*) FROM room_maintenance rm 
     WHERE rm.status = 'UNRESOLVED' 
     AND TIMESTAMPDIFF(HOUR, rm.reported_time, NOW()) > 24",
    array()
);

// Por código de mantenimiento
$porCodigo = $db->fetchAll(
    "SELECT rm.reason_code, c.descripcion, c.categoria, COUNT(*) as total,
            SUM(CASE WHEN rm.status = 'RESOLVED' THEN 1 ELSE 0 END) as resueltos,
            AVG(CASE WHEN rm.status = 'RESOLVED' THEN TIMESTAMPDIFF(MINUTE, rm.reported_time, rm.resolved_time) END) / 60 as tiempo_promedio,
            SUM(rm.cost) as costo_total
     FROM room_maintenance rm
     LEFT JOIN codigos_mantenimiento c ON rm.reason_code = c.codigo
     $whereClause
     GROUP BY rm.reason_code, c.descripcion, c.categoria
     ORDER BY total DESC",
    $params
);

// Habitaciones con problemas recurrentes
$problematicas = $db->fetchAll(
    "SELECT rm.room_number, COUNT(*) as tickets,
            SUM(CASE WHEN rm.status = 'RESOLVED' THEN 1 ELSE 0 END) as resueltos,
            SUM(CASE WHEN rm.status = 'UNRESOLVED' THEN 1 ELSE 0 END) as pendientes,
            SUM(rm.cost) as costo_total,
            GROUP_CONCAT(DISTINCT c.categoria SEPARATOR ', ') as categorias
     FROM room_maintenance rm
     LEFT JOIN codigos_mantenimiento c ON rm.reason_code = c.codigo
     $whereClause
     GROUP BY rm.room_number
     HAVING tickets >= 2
     ORDER BY tickets DESC, pendientes DESC
     LIMIT 15",
    $params
);

// Tendencia diaria
$tendencia = $db->fetchAll(
    "SELECT DATE(rm.reported_time) as dia,
            COUNT(*) as total,
            SUM(CASE WHEN rm.status = 'RESOLVED' THEN 1 ELSE 0 END) as resueltos
     FROM room_maintenance rm $whereClause
     GROUP BY DATE(rm.reported_time)
     ORDER BY dia",
    $params
);

// Top 5 tickets más caros
$masCostosos = $db->fetchAll(
    "SELECT rm.*, c.descripcion as codigo_desc
     FROM room_maintenance rm
     LEFT JOIN codigos_mantenimiento c ON rm.reason_code = c.codigo
     $whereClause AND rm.cost > 0
     ORDER BY rm.cost DESC
     LIMIT 5",
    $params
);

// Obtener códigos para filtro
$codigos = $db->fetchAll("SELECT codigo, descripcion FROM codigos_mantenimiento WHERE activo = 1 ORDER BY descripcion");

$sistemaNombre = $config->get('sistema_nombre', 'Aureo');

// Start output buffering
ob_start();
?>

<!-- PAGE HEADER -->
<div class="page-header">
    <h1 class="page-title">
        <i class="fas fa-tools"></i>
        Mantenimiento Preventivo
    </h1>
    <div class="header-actions">
        <button class="btn btn-secondary no-print" onclick="window.print()">
            <i class="fas fa-print"></i> Imprimir
        </button>
        <a href="mantenimiento.php" class="btn btn-primary no-print">
            <i class="fas fa-plus"></i> Nuevo Ticket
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
        <label>Código</label>
        <select name="codigo" class="filter-select">
            <option value="">Todos</option>
            <?php foreach ($codigos as $c): ?>
            <option value="<?php echo htmlspecialchars($c['codigo']); ?>" <?php echo $codigoFilter == $c['codigo'] ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($c['codigo'] . ' - ' . $c['descripcion']); ?>
            </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filter-group">
        <label>Estado</label>
        <select name="status" class="filter-select">
            <option value="">Todos</option>
            <option value="UNRESOLVED" <?php echo $statusFilter == 'UNRESOLVED' ? 'selected' : ''; ?>>Pendiente</option>
            <option value="IN_PROGRESS" <?php echo $statusFilter == 'IN_PROGRESS' ? 'selected' : ''; ?>>En Progreso</option>
            <option value="RESOLVED" <?php echo $statusFilter == 'RESOLVED' ? 'selected' : ''; ?>>Resuelto</option>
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
        <div class="kpi-icon"><i class="fas fa-ticket-alt"></i></div>
        <div class="kpi-value"><?php echo $totalTickets; ?></div>
        <div class="kpi-label">Total Tickets</div>
    </div>
    
    <div class="kpi-card success">
        <div class="kpi-icon"><i class="fas fa-check-circle"></i></div>
        <div class="kpi-value"><?php echo $tasaResolucion; ?>%</div>
        <div class="kpi-label">Tasa Resolución</div>
        <div class="kpi-sublabel"><?php echo $resueltos; ?> resueltos</div>
    </div>
    
    <div class="kpi-card warning">
        <div class="kpi-icon"><i class="fas fa-spinner"></i></div>
        <div class="kpi-value"><?php echo $enProgreso; ?></div>
        <div class="kpi-label">En Progreso</div>
        <div class="kpi-sublabel"><?php echo $pendientes; ?> pendientes</div>
    </div>
    
    <div class="kpi-card danger">
        <div class="kpi-icon"><i class="fas fa-exclamation-triangle"></i></div>
        <div class="kpi-value"><?php echo $urgentes; ?></div>
        <div class="kpi-label">Urgentes (>24h)</div>
    </div>
    
    <div class="kpi-card info">
        <div class="kpi-icon"><i class="fas fa-clock"></i></div>
        <div class="kpi-value"><?php echo $tiempoPromedio; ?>h</div>
        <div class="kpi-label">Tiempo Promedio</div>
    </div>
    
    <div class="kpi-card info">
        <div class="kpi-icon"><i class="fas fa-dollar-sign"></i></div>
        <div class="kpi-value">$<?php echo number_format($costoTotal, 2); ?></div>
        <div class="kpi-label">Costo Total</div>
    </div>
</div>

<!-- MAIN SECTIONS -->
<div class="grid-2">
    <!-- TICKETS POR CÓDIGO -->
    <div class="section-card">
        <h3 class="section-title">
            <i class="fas fa-list"></i>
            Tickets por Categoría
        </h3>
        <div class="table-container">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Código</th>
                        <th>Categoría</th>
                        <th>Total</th>
                        <th>Resueltos</th>
                        <th>Tiempo Promedio</th>
                        <th>Costo</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($porCodigo as $item): ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($item['reason_code'] ?? 'N/A'); ?></strong></td>
                        <td><?php echo htmlspecialchars($item['categoria'] ?? 'Sin categoría'); ?></td>
                        <td><?php echo $item['total']; ?></td>
                        <td><span class="badge badge-success"><?php echo $item['resueltos']; ?></span></td>
                        <td><?php echo $item['tiempo_promedio'] ? round($item['tiempo_promedio'], 1) . 'h' : 'N/A'; ?></td>
                        <td>$<?php echo number_format($item['costo_total'] ?? 0, 2); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- HABITACIONES PROBLEMÁTICAS -->
    <div class="section-card">
        <h3 class="section-title">
            <i class="fas fa-exclamation-circle"></i>
            Habitaciones Problemáticas
        </h3>
        <div class="table-container">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Habitación</th>
                        <th>Tickets</th>
                        <th>Resueltos</th>
                        <th>Pendientes</th>
                        <th>Costo</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($problematicas as $item): ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($item['room_number']); ?></strong></td>
                        <td><?php echo $item['tickets']; ?></td>
                        <td><span class="badge badge-success"><?php echo $item['resueltos']; ?></span></td>
                        <td><span class="badge badge-danger"><?php echo $item['pendientes']; ?></span></td>
                        <td>$<?php echo number_format($item['costo_total'] ?? 0, 2); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- TOP TICKETS COSTOSOS -->
<?php if (count($masCostosos) > 0): ?>
<div class="section-card">
    <h3 class="section-title">
        <i class="fas fa-money-bill-wave"></i>
        Top 5 Tickets Más Costosos
    </h3>
    <div class="table-container">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Habitación</th>
                    <th>Código</th>
                    <th>Descripción</th>
                    <th>Estado</th>
                    <th>Costo</th>
                    <th>Fecha Reporte</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($masCostosos as $ticket): ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars($ticket['room_number']); ?></strong></td>
                    <td><?php echo htmlspecialchars($ticket['reason_code'] ?? 'N/A'); ?></td>
                    <td><?php echo htmlspecialchars(substr($ticket['description'] ?? '', 0, 40)); ?></td>
                    <td>
                        <?php 
                        $badge = 'badge-info';
                        if ($ticket['status'] == 'RESOLVED') $badge = 'badge-success';
                        elseif ($ticket['status'] == 'UNRESOLVED') $badge = 'badge-danger';
                        elseif ($ticket['status'] == 'IN_PROGRESS') $badge = 'badge-warning';
                        ?>
                        <span class="badge <?php echo $badge; ?>"><?php echo htmlspecialchars($ticket['status']); ?></span>
                    </td>
                    <td><strong>$<?php echo number_format($ticket['cost'] ?? 0, 2); ?></strong></td>
                    <td><?php echo date('d/m/Y', strtotime($ticket['reported_time'])); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- ANALYSIS BOX -->
<div class="analysis-box">
    <h4>
        <i class="fas fa-chart-line"></i>
        Análisis de Mantenimiento
    </h4>
    <p>
        Durante el período seleccionado se registraron <span class="highlight"><?php echo $totalTickets; ?> tickets</span> 
        con una tasa de resolución del <span class="highlight"><?php echo $tasaResolucion; ?>%</span> 
        (<?php echo $resueltos; ?> resueltos, <?php echo $pendientes; ?> pendientes).
    </p>
    <p>
        El tiempo promedio de resolución fue de <span class="highlight"><?php echo $tiempoPromedio; ?> horas</span>, 
        con un costo total de <span class="highlight">$<?php echo number_format($costoTotal, 2); ?></span>.
    </p>
    <?php if ($urgentes > 0): ?>
    <p>
        <strong>Advertencia:</strong> Hay <span class="highlight"><?php echo $urgentes; ?> ticket(s)</span> que llevan más de 24 horas sin resolver y requieren atención inmediata.
    </p>
    <?php endif; ?>
    <?php if (count($problematicas) > 0): ?>
    <p>
        Se identificaron <span class="highlight"><?php echo count($problematicas); ?> habitación(es)</span> con problemas recurrentes 
        que pueden requerir mantenimiento preventivo integral.
    </p>
    <?php endif; ?>
    <div class="analysis-footer">
        Reporte generado el <?php echo date('d/m/Y H:i:s'); ?>
    </div>
</div>

<?php
$content = ob_get_clean();

TemplateHelper::layout('base', array(
    'pageTitle' => 'Mantenimiento Preventivo',
    'currentPage' => 'mantenimiento',
    'content' => $content,
    'extraCss' => array('assets/css/reportes-base.css?v='.rand(1, 9999), 'assets/css/reporte_mantenimiento.css?v='.rand(1, 9999), 'assets/css/mobile-responsive.css?v='.rand(1, 9999))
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
