<?php
/**
 * reportes.php - Reportes de Productividad y Rendimiento
 * Rediseño visual manteniendo lógica original
 */

require_once __DIR__ . '/includes/Auth.php';
require_once __DIR__ . '/includes/Config.php';
require_once __DIR__ . '/includes/Database.php';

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
$camaristaId = isset($_GET['camarista_id']) ? $_GET['camarista_id'] : '';

// Obtener camaristas para filtro
$camaristas = $db->fetchAll("SELECT id, nombre, apellido FROM camaristas WHERE activo = 1 ORDER BY nombre, apellido");

// Consultas de datos
$whereClause = "WHERE a.fecha BETWEEN ? AND ?";
$params = array($fechaInicio, $fechaFin);

if ($camaristaId) {
    $whereClause .= " AND a.camarista_id = ?";
    $params[] = $camaristaId;
}

// KPIs principales
$totalTareas = $db->fetchColumn("SELECT COUNT(*) FROM asignaciones a $whereClause", $params);
$completadas = $db->fetchColumn("SELECT COUNT(*) FROM asignaciones a $whereClause AND TRIM(LOWER(a.estado)) IN ('completada', 'supervisada', 'rechazada')", $params);
$enProgreso = $db->fetchColumn("SELECT COUNT(*) FROM asignaciones a $whereClause AND TRIM(LOWER(a.estado)) = 'en_progreso'", $params);
$canceladas = $db->fetchColumn("SELECT COUNT(*) FROM asignaciones a $whereClause AND TRIM(LOWER(a.estado)) = 'cancelada'", $params);
$pendientes = $db->fetchColumn("SELECT COUNT(*) FROM asignaciones a $whereClause AND TRIM(LOWER(a.estado)) = 'pendiente'", $params);

$tasaCumplimiento = $totalTareas > 0 ? round(($completadas / $totalTareas) * 100, 1) : 0;

// Tiempo promedio
$tiempoPromedio = $db->fetchColumn(
    "SELECT AVG(TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real)) 
     FROM asignaciones a $whereClause AND TRIM(LOWER(a.estado)) IN ('completada', 'supervisada', 'rechazada') AND hora_inicio_real IS NOT NULL AND hora_fin_real IS NOT NULL",
    $params
);
$tiempoPromedio = $tiempoPromedio ? round($tiempoPromedio) : 0;

// Eficiencia temporal
$eficiencia = $db->fetchColumn(
    "SELECT COUNT(*) FROM asignaciones a $whereClause AND TRIM(LOWER(a.estado)) IN ('completada', 'supervisada', 'rechazada') 
     AND TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real) <= TIMESTAMPDIFF(MINUTE, hora_inicio, hora_fin)",
    $params
);
$eficienciaPct = $completadas > 0 ? round(($eficiencia / $completadas) * 100, 1) : 0;

// Rendimiento por camarista
if ($camaristaId) {
    $rendimiento = $db->fetchAll(
        "SELECT c.nombre, c.apellido, c.id,
                COUNT(a.id) as asignadas,
                SUM(CASE WHEN TRIM(LOWER(a.estado)) IN ('completada', 'supervisada', 'rechazada') THEN 1 ELSE 0 END) as completadas,
                AVG(CASE WHEN TRIM(LOWER(a.estado)) IN ('completada', 'supervisada', 'rechazada') AND a.hora_inicio_real IS NOT NULL AND a.hora_fin_real IS NOT NULL 
                    THEN TIMESTAMPDIFF(MINUTE, a.hora_inicio_real, a.hora_fin_real) ELSE NULL END) as tiempo_promedio
         FROM camaristas c
         LEFT JOIN asignaciones a ON c.id = a.camarista_id AND a.fecha BETWEEN ? AND ?
         WHERE c.activo = 1 AND c.id = ?
         GROUP BY c.id, c.nombre, c.apellido
         ORDER BY completadas DESC",
        array($fechaInicio, $fechaFin, $camaristaId)
    );
    
    // Obtener datos del camarista seleccionado
    $camaristaSeleccionado = $db->fetchOne("SELECT * FROM camaristas WHERE id = ?", array($camaristaId));
} else {
    $rendimiento = $db->fetchAll(
        "SELECT c.nombre, c.apellido, c.id,
                COUNT(a.id) as asignadas,
                SUM(CASE WHEN TRIM(LOWER(a.estado)) IN ('completada', 'supervisada', 'rechazada') THEN 1 ELSE 0 END) as completadas,
                AVG(CASE WHEN TRIM(LOWER(a.estado)) IN ('completada', 'supervisada', 'rechazada') AND a.hora_inicio_real IS NOT NULL AND a.hora_fin_real IS NOT NULL 
                    THEN TIMESTAMPDIFF(MINUTE, a.hora_inicio_real, a.hora_fin_real) ELSE NULL END) as tiempo_promedio
         FROM camaristas c
         LEFT JOIN asignaciones a ON c.id = a.camarista_id AND a.fecha BETWEEN ? AND ?
         WHERE c.activo = 1
         GROUP BY c.id, c.nombre, c.apellido
         ORDER BY completadas DESC",
        array($fechaInicio, $fechaFin)
    );
}

// Por tipo de limpieza
$porTipo = $db->fetchAll(
    "SELECT tipo_limpieza, COUNT(*) as total,
            SUM(CASE WHEN TRIM(LOWER(estado)) IN ('completada', 'supervisada', 'rechazada') THEN 1 ELSE 0 END) as completadas,
            AVG(CASE WHEN TRIM(LOWER(estado)) IN ('completada', 'supervisada', 'rechazada') AND hora_inicio_real IS NOT NULL AND hora_fin_real IS NOT NULL 
                THEN TIMESTAMPDIFF(MINUTE, hora_inicio_real, hora_fin_real) ELSE NULL END) as tiempo_promedio
     FROM asignaciones a $whereClause
     GROUP BY tipo_limpieza
     ORDER BY total DESC",
    $params
);

// Tendencia diaria
$tendencia = $db->fetchAll(
    "SELECT DATE(a.fecha) as dia, 
            COUNT(*) as total,
            SUM(CASE WHEN TRIM(LOWER(a.estado)) IN ('completada', 'supervisada', 'rechazada') THEN 1 ELSE 0 END) as completadas
     FROM asignaciones a $whereClause
     GROUP BY DATE(a.fecha)
     ORDER BY dia",
    $params
);

$sistemaNombre = $config->get('sistema_nombre', 'Aureo');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Reportes - <?php echo htmlspecialchars($sistemaNombre); ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root {
            --primary: #1a237e;
            --primary-light: #3949ab;
            --primary-dark: #0d1642;
            --accent: #64b5f6;
            --success: #28a745;
            --warning: #f39c12;
            --danger: #dc3545;
            --info: #17a2b8;
            --text-dark: #212529;
            --text-muted: #6c757d;
            --border: #e0e0e0;
            --card-bg: #ffffff;
            --body-bg: #f5f7fa;
            --light: #f8f9fc;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            background: var(--body-bg);
            color: var(--text-dark);
            min-height: 100vh;
        }

        /* =========================================
           NAVBAR
           ========================================= */
        .main-navbar {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            padding: 0 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            height: 64px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.15);
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        .navbar-brand {
            display: flex;
            align-items: center;
            gap: 12px;
            color: white;
            font-weight: 700;
            font-size: 18px;
        }

        .navbar-brand i {
            font-size: 24px;
        }

        .navbar-menu {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .navbar-menu a {
            color: rgba(255,255,255,0.85);
            text-decoration: none;
            padding: 8px 16px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 500;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .navbar-menu a:hover {
            background: rgba(255,255,255,0.15);
            color: white;
        }

        .navbar-menu a.active {
            background: rgba(255,255,255,0.2);
            color: white;
        }

        .navbar-user {
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .navbar-user .user-info {
            color: rgba(255,255,255,0.9);
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .navbar-user .user-avatar {
            width: 36px;
            height: 36px;
            background: rgba(255,255,255,0.2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
        }

        .btn-icon {
            background: rgba(255,255,255,0.15);
            border: none;
            color: white;
            width: 40px;
            height: 40px;
            border-radius: 8px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s;
        }

        .btn-icon:hover {
            background: rgba(255,255,255,0.25);
        }

        /* =========================================
           MAIN CONTAINER
           ========================================= */
        .main-container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 24px;
        }

        /* =========================================
           PAGE HEADER
           ========================================= */
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
            flex-wrap: wrap;
            gap: 16px;
        }

        .page-title {
            font-size: 28px;
            font-weight: 700;
            color: var(--text-dark);
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .page-title i {
            color: var(--primary);
        }

        .header-actions {
            display: flex;
            gap: 12px;
            align-items: center;
        }

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.25s;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary), var(--primary-light));
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(26, 35, 126, 0.3);
        }

        .btn-secondary {
            background: #6c757d;
            color: white;
        }

        .btn-secondary:hover {
            background: #5a6268;
        }

        /* =========================================
           CAMARISTA BANNER
           ========================================= */
        .camarista-banner {
            background: linear-gradient(135deg, var(--primary), var(--primary-light));
            color: white;
            padding: 20px 24px;
            border-radius: 12px;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 16px;
            box-shadow: 0 4px 15px rgba(26, 35, 126, 0.2);
        }

        .camarista-banner .avatar {
            width: 60px;
            height: 60px;
            background: rgba(255,255,255,0.2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
        }

        .camarista-banner .info h3 {
            margin: 0 0 4px;
            font-size: 20px;
        }

        .camarista-banner .info p {
            margin: 0;
            opacity: 0.9;
            font-size: 14px;
        }

        /* =========================================
           FILTERS
           ========================================= */
        .filters-card {
            background: var(--card-bg);
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 24px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
        }

        .filters-form {
            display: flex;
            gap: 16px;
            align-items: flex-end;
            flex-wrap: wrap;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .form-group label {
            font-size: 12px;
            font-weight: 600;
            color: var(--text-muted);
            text-transform: uppercase;
        }

        .form-group input,
        .form-group select {
            padding: 10px 14px;
            border: 2px solid var(--border);
            border-radius: 8px;
            font-size: 14px;
            min-width: 160px;
            transition: all 0.2s;
            background: white;
        }

        .form-group input:focus,
        .form-group select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(26, 35, 126, 0.1);
        }

        /* =========================================
           KPI CARDS
           ========================================= */
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }

        .kpi-card {
            background: var(--card-bg);
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            border-left: 4px solid var(--primary);
            transition: all 0.3s;
        }

        .kpi-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.1);
        }

        .kpi-card.success { border-left-color: var(--success); }
        .kpi-card.warning { border-left-color: var(--warning); }
        .kpi-card.danger { border-left-color: var(--danger); }
        .kpi-card.info { border-left-color: var(--info); }

        .kpi-icon {
            width: 44px;
            height: 44px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            margin-bottom: 12px;
            background: rgba(26, 35, 126, 0.1);
            color: var(--primary);
        }

        .kpi-card.success .kpi-icon { background: rgba(40, 167, 69, 0.1); color: var(--success); }
        .kpi-card.warning .kpi-icon { background: rgba(243, 156, 18, 0.1); color: var(--warning); }
        .kpi-card.danger .kpi-icon { background: rgba(220, 53, 69, 0.1); color: var(--danger); }
        .kpi-card.info .kpi-icon { background: rgba(23, 162, 184, 0.1); color: var(--info); }

        .kpi-value {
            font-size: 28px;
            font-weight: 800;
            color: var(--text-dark);
            line-height: 1;
            margin-bottom: 4px;
        }

        .kpi-label {
            font-size: 12px;
            color: var(--text-muted);
            font-weight: 600;
            text-transform: uppercase;
        }

        .kpi-detail {
            font-size: 11px;
            color: var(--text-muted);
            margin-top: 4px;
        }

        /* =========================================
           SECTIONS
           ========================================= */
        .section-header {
            background: linear-gradient(135deg, var(--primary), var(--primary-light));
            padding: 14px 20px;
            border-radius: 10px;
            margin-bottom: 16px;
        }

        .section-header h3 {
            margin: 0;
            font-size: 16px;
            font-weight: 700;
            color: white;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .grid-2 {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 24px;
            margin-bottom: 24px;
        }

        .section-card {
            background: var(--card-bg);
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
        }

        .section-title {
            font-size: 16px;
            font-weight: 700;
            color: var(--text-dark);
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 10px;
            padding-bottom: 12px;
            border-bottom: 2px solid var(--border);
        }

        .section-title i {
            color: var(--primary);
        }

        /* =========================================
           CHART
           ========================================= */
        .chart-container {
            position: relative;
            height: 280px;
        }

        /* =========================================
           TABLE
           ========================================= */
        .table-container {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th, td {
            padding: 12px 16px;
            text-align: left;
            border-bottom: 1px solid var(--border);
        }

        th {
            background: var(--light);
            font-size: 11px;
            font-weight: 700;
            color: var(--text-muted);
            text-transform: uppercase;
        }

        td {
            font-size: 14px;
        }

        tr:hover {
            background: var(--light);
        }

        .badge {
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
        }

        .badge-success { background: rgba(40, 167, 69, 0.15); color: #28a745; }
        .badge-warning { background: rgba(243, 156, 18, 0.15); color: #f39c12; }
        .badge-danger { background: rgba(220, 53, 69, 0.15); color: #dc3545; }

        /* =========================================
           ANALYSIS BOX
           ========================================= */
        .analysis-box {
            background: linear-gradient(135deg, #e8f5e9, #c8e6c9);
            border-left: 4px solid var(--success);
            border-radius: 10px;
            padding: 20px;
            margin-top: 24px;
        }

        .analysis-box h4 {
            margin: 0 0 12px;
            font-size: 16px;
            color: #2e7d32;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .analysis-box p {
            margin: 0 0 10px;
            font-size: 14px;
            color: #1b5e20;
            line-height: 1.6;
        }

        .analysis-box p:last-child {
            margin-bottom: 0;
        }

        .analysis-box .highlight {
            font-weight: 700;
        }

        .analysis-footer {
            font-size: 11px;
            color: var(--text-muted);
            margin-top: 12px;
            padding-top: 12px;
            border-top: 1px dashed rgba(0,0,0,0.2);
        }

        /* =========================================
           DARK MODE
           ========================================= */
        body.dark {
            --text-dark: #e0e0e0;
            --text-muted: #9e9e9e;
            --border: #333;
            --card-bg: #1e1e1e;
            --body-bg: #121212;
            --light: #2d2d2d;
        }

        body.dark .main-navbar {
            background: linear-gradient(135deg, #0d1642 0%, #1a237e 100%);
        }

        body.dark .page-title {
            color: #fff;
        }

        body.dark .kpi-value {
            color: #fff;
        }

        body.dark .section-title {
            color: #fff;
        }

        body.dark th {
            background: #2d2d2d;
            color: #9e9e9e;
        }

        body.dark .form-group input,
        body.dark .form-group select {
            background: #2d2d2d;
            border-color: #444;
            color: #e0e0e0;
        }

        body.dark .analysis-box {
            background: linear-gradient(135deg, #1b3a1d, #2d4a2f);
            border-left-color: #4caf50;
        }

        body.dark .analysis-box h4 {
            color: #81c784;
        }

        body.dark .analysis-box p {
            color: #a5d6a7;
        }

        /* =========================================
           PRINT STYLES
           ========================================= */
        @media print {
            @page { margin: 1.5cm; size: A4; }
            
            body { background: #fff !important; color: #000 !important; font-size: 10pt; }
            
            .main-navbar, .btn, .no-print { display: none !important; }
            
            .main-container { padding: 0 !important; max-width: 100% !important; }
            
            .main-container::before {
                content: "REPORTE DE PRODUCTIVIDAD - HOUSEKEEPING";
                display: block;
                font-size: 16pt;
                font-weight: bold;
                text-align: center;
                margin-bottom: 10pt;
                padding-bottom: 8pt;
                border-bottom: 2pt solid #1a237e;
            }
            
            .kpi-grid {
                grid-template-columns: repeat(6, 1fr) !important;
                gap: 8pt !important;
            }
            
            .kpi-card {
                padding: 8pt !important;
                border: 1pt solid #dee2e6 !important;
                box-shadow: none !important;
            }
            
            .kpi-icon { display: none !important; }
            .kpi-value { font-size: 16pt !important; }
            
            .grid-2 { grid-template-columns: 1fr 1fr !important; gap: 16pt !important; }
            
            .section-card {
                border: 1pt solid #dee2e6 !important;
                box-shadow: none !important;
            }
            
            .chart-container { height: 150pt !important; }
            
            table { font-size: 9pt !important; }
            th, td { padding: 6pt !important; border: 1pt solid #dee2e6 !important; }
        }

        /* =========================================
           RESPONSIVE
           ========================================= */
        @media (max-width: 992px) {
            .navbar-menu { display: none; }
            .grid-2 { grid-template-columns: 1fr; }
        }

        @media (max-width: 768px) {
            .main-container { padding: 16px; }
            .page-header { flex-direction: column; align-items: flex-start; }
            .filters-form { flex-direction: column; }
            .form-group { width: 100%; }
            .form-group input, .form-group select { width: 100%; }
            .kpi-grid { grid-template-columns: repeat(2, 1fr); }
        }

        @keyframes slideIn {
            from { transform: translateX(100%); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }
    </style>
</head>
<body>

    <!-- NAVBAR -->
    <nav class="main-navbar">
        <div class="navbar-brand">
            <i class="fas fa-concierge-bell"></i>
            <span><?php echo htmlspecialchars($sistemaNombre); ?></span>
        </div>

        <div class="navbar-menu">
            <a href="index.php"><i class="fas fa-th-large"></i> Dashboard</a>
            <a href="assignments.php"><i class="fas fa-tasks"></i> Asignaciones</a>
			<a href="attendants.php" class="navbar-link"><i class="fas fa-users"></i> Camaristas</a>
            <a href="inspecciones.php"><i class="fas fa-clipboard-check"></i> Inspecciones</a>
            <a href="maintenance.php"><i class="fas fa-tools"></i> Mantenimiento</a>
            <a href="reportes_centro.php" class="active"><i class="fas fa-chart-bar"></i> Reportes</a>
            <a href="chats.php"><i class="fas fa-comments"></i> Mensajes</a>
             <?php if ($isAdmin || $isSupervisor): ?>
            <a href="admin/index.php"><i class="fas fa-cog"></i> Admin</a>
            <?php endif; ?>
        </div>

        <div class="navbar-user">
            <div class="user-info">
                <div class="user-avatar"><?php echo strtoupper(substr($user['nombre'], 0, 1)); ?></div>
                <span><?php echo htmlspecialchars($user['nombre']); ?></span>
            </div>
            <button class="btn-icon" id="darkToggle" title="Modo oscuro">
                <i class="fas fa-moon"></i>
            </button>
            <a href="api/logout.php" class="btn-icon" title="Cerrar sesión">
                <i class="fas fa-sign-out-alt"></i>
            </a>
        </div>
    </nav>

    <!-- MAIN CONTAINER -->
    <div class="main-container">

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

        <!-- CAMARISTA BANNER -->
        <?php if ($camaristaId && isset($camaristaSeleccionado)): ?>
        <div class="camarista-banner">
            <div class="avatar">
                <i class="fas fa-user"></i>
            </div>
            <div class="info">
                <h3><?php echo htmlspecialchars($camaristaSeleccionado['nombre'] . ' ' . $camaristaSeleccionado['apellido']); ?></h3>
                <p>Reporte individual del período <?php echo date('d/m/Y', strtotime($fechaInicio)); ?> al <?php echo date('d/m/Y', strtotime($fechaFin)); ?></p>
            </div>
        </div>
        <?php endif; ?>

        <!-- FILTERS -->
        <div class="filters-card no-print">
            <form method="get" class="filters-form">
                <div class="form-group">
                    <label>Fecha Inicio</label>
                    <input type="date" name="fecha_inicio" value="<?php echo $fechaInicio; ?>">
                </div>
                <div class="form-group">
                    <label>Fecha Fin</label>
                    <input type="date" name="fecha_fin" value="<?php echo $fechaFin; ?>">
                </div>
                <div class="form-group">
                    <label>Camarista</label>
                    <select name="camarista_id">
                        <option value="">Todos</option>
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
                                <td><strong><?php echo htmlspecialchars($r['nombre'] . ' ' . ($r['apellido'] ?? '')); ?></strong></td>
                                <td><?php echo $r['asignadas']; ?></td>
                                <td><?php echo $r['completadas']; ?></td>
                                <td><span class="badge <?php echo $badgeClass; ?>"><?php echo $cumpl; ?>%</span></td>
                                <td><?php echo $r['tiempo_promedio'] ? round($r['tiempo_promedio']) . ' min' : '-'; ?></td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($rendimiento)): ?>
                            <tr>
                                <td colspan="5" style="text-align: center; color: var(--text-muted);">No hay datos para el período seleccionado</td>
                            </tr>
                            <?php endif; ?>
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
                            <td><strong><?php echo htmlspecialchars($t['tipo_limpieza'] ?: 'Sin especificar'); ?></strong></td>
                            <td><?php echo $t['total']; ?></td>
                            <td><?php echo $t['completadas']; ?></td>
                            <td><span class="badge <?php echo $badgeClass; ?>"><?php echo $tasa; ?>%</span></td>
                            <td><?php echo $t['tiempo_promedio'] ? round($t['tiempo_promedio']) . ' min' : '-'; ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($porTipo)): ?>
                        <tr>
                            <td colspan="5" style="text-align: center; color: var(--text-muted);">No hay datos para el período seleccionado</td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Análisis Ejecutivo -->
        <div class="analysis-box">
            <h4><i class="fas fa-lightbulb"></i> Análisis Ejecutivo</h4>
            
            <?php if ($totalTareas > 0): ?>
            <p>
                Durante el período analizado se registraron <span class="highlight"><?php echo $totalTareas; ?> tareas</span>, 
                de las cuales <span class="highlight"><?php echo $completadas; ?> (<?php echo $tasaCumplimiento; ?>%)</span> fueron completadas.
                <?php if ($tasaCumplimiento >= 90): ?>
                El rendimiento es <span class="highlight">excelente</span>.
                <?php elseif ($tasaCumplimiento >= 70): ?>
                El rendimiento es <span class="highlight">aceptable</span> pero puede mejorar.
                <?php else: ?>
                El rendimiento <span class="highlight">requiere atención</span> urgente.
                <?php endif; ?>
            </p>
            
            <?php if ($tiempoPromedio > 0): ?>
            <p>
                El tiempo promedio de ejecución es de <span class="highlight"><?php echo $tiempoPromedio; ?> minutos</span>, 
                con una eficiencia temporal del <span class="highlight"><?php echo $eficienciaPct; ?>%</span> 
                (tareas completadas dentro del tiempo estimado).
            </p>
            <?php endif; ?>
            
            <?php if (count($rendimiento) > 0): 
                $mejorCamarista = $rendimiento[0];
                $mejorCumpl = $mejorCamarista['asignadas'] > 0 ? round(($mejorCamarista['completadas'] / $mejorCamarista['asignadas']) * 100) : 0;
            ?>
            <p>
                El camarista con mejor rendimiento es <span class="highlight"><?php echo htmlspecialchars($mejorCamarista['nombre'] . ' ' . ($mejorCamarista['apellido'] ?? '')); ?></span> 
                con <?php echo $mejorCamarista['completadas']; ?> tareas completadas (<?php echo $mejorCumpl; ?>% de cumplimiento).
            </p>
            <?php endif; ?>
            
            <?php else: ?>
            <p>No hay datos suficientes para el período seleccionado.</p>
            <?php endif; ?>
            
            <div class="analysis-footer">
                Reporte generado el <?php echo date('d/m/Y H:i'); ?> por <?php echo htmlspecialchars($user['nombre']); ?>
            </div>
        </div>

    </div>

    <!-- JAVASCRIPT -->
    <script>
    // =============================================
    // CHART.JS - Tendencia
    // =============================================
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
        
        // Dark mode
        initDarkMode();
    });

    // =============================================
    // DARK MODE
    // =============================================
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
</body>
</html>