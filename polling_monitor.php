<?php
/**
 * polling_monitor.php
 * Dashboard para monitorear estado del polling automático
 */

require_once __DIR__ . '/includes/Auth.php';
require_once __DIR__ . '/includes/Config.php';
require_once __DIR__ . '/includes/Database.php';

$auth = Auth::getInstance();
if (!$auth->isAuthenticated() || (!$auth->isSupervisor() && !$auth->isAdmin())) {
    http_response_code(403);
    die('No autorizado');
}

$db = Database::getInstance();

// Obtener estadísticas
$stats = $db->fetchOne(
    "SELECT 
        COUNT(*) as total_pollings,
        MAX(fecha_consulta) as ultima_consulta,
        MIN(fecha_consulta) as primera_consulta,
        SUM(habitaciones_nuevas) as total_habitaciones_nuevas,
        SUM(tickets_nuevos) as total_tickets_nuevos,
        AVG(duracion_ms) as duracion_promedio
    FROM polling_log"
);

$ultimosPollings = $db->fetchAll(
    "SELECT * FROM polling_log ORDER BY fecha_consulta DESC LIMIT 20"
);

$estadoPolling = $db->fetchOne(
    "SELECT * FROM polling_estado WHERE id = 1"
);

$eventosRecientes = $db->fetchAll(
    "SELECT * FROM polling_eventos ORDER BY fecha_evento DESC LIMIT 10"
);

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monitor de Polling - Aureo</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
            background: #f5f5f5;
            color: #333;
        }
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }
        header {
            background: white;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        h1 {
            font-size: 24px;
            margin-bottom: 10px;
        }
        .header-info {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
            margin-top: 15px;
        }
        .info-box {
            background: #f9f9f9;
            padding: 15px;
            border-left: 4px solid #007bff;
            border-radius: 4px;
        }
        .info-label {
            font-size: 12px;
            color: #666;
            text-transform: uppercase;
            margin-bottom: 5px;
        }
        .info-value {
            font-size: 18px;
            font-weight: bold;
            color: #333;
        }
        .status-badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            margin-top: 10px;
        }
        .status-active { background: #d4edda; color: #155724; }
        .status-paused { background: #fff3cd; color: #856404; }
        .status-error { background: #f8d7da; color: #721c24; }
        
        section {
            background: white;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        h2 {
            font-size: 18px;
            margin-bottom: 15px;
            color: #333;
            border-bottom: 2px solid #007bff;
            padding-bottom: 10px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        thead {
            background: #f9f9f9;
            border-bottom: 2px solid #ddd;
        }
        th, td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }
        th {
            font-weight: 600;
            color: #555;
        }
        tr:hover { background: #f9f9f9; }
        
        .badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: bold;
        }
        .badge-success { background: #d4edda; color: #155724; }
        .badge-warning { background: #fff3cd; color: #856404; }
        .badge-danger { background: #f8d7da; color: #721c24; }
        .badge-info { background: #d1ecf1; color: #0c5460; }
        
        .actions {
            display: flex;
            gap: 10px;
            margin-top: 15px;
        }
        button {
            padding: 10px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 600;
            transition: all 0.3s;
        }
        .btn-primary {
            background: #007bff;
            color: white;
        }
        .btn-primary:hover {
            background: #0056b3;
        }
        .btn-danger {
            background: #dc3545;
            color: white;
        }
        .btn-danger:hover {
            background: #c82333;
        }
        
        .chart-container {
            margin-top: 20px;
            height: 300px;
            position: relative;
        }
        
        .empty-state {
            text-align: center;
            padding: 40px;
            color: #999;
        }
        .empty-state svg {
            width: 80px;
            height: 80px;
            margin-bottom: 20px;
            opacity: 0.5;
        }
        
        @media (max-width: 768px) {
            .container {
                padding: 10px;
            }
            section {
                padding: 15px;
            }
            th, td {
                padding: 8px;
                font-size: 12px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <header>
            <h1>📊 Monitor de Polling Automático</h1>
            <div class="header-info">
                <div class="info-box">
                    <div class="info-label">Estado</div>
                    <div class="info-value">
                        <?php 
                        $statusClass = 'status-' . strtolower($estadoPolling['estado'] ?? 'ACTIVO');
                        ?>
                        <span class="status-badge <?php echo $statusClass; ?>">
                            <?php echo ucfirst($estadoPolling['estado'] ?? 'ACTIVO'); ?>
                        </span>
                    </div>
                </div>
                <div class="info-box">
                    <div class="info-label">Última Consulta</div>
                    <div class="info-value">
                        <?php 
                        if ($stats && $stats['ultima_consulta']) {
                            echo date('H:i:s', strtotime($stats['ultima_consulta']));
                            echo '<br><small style="font-size: 12px; color: #666;">';
                            echo date('d/m/Y', strtotime($stats['ultima_consulta']));
                            echo '</small>';
                        } else {
                            echo 'Sin consultas';
                        }
                        ?>
                    </div>
                </div>
                <div class="info-box">
                    <div class="info-label">Total Pollings</div>
                    <div class="info-value"><?php echo $stats['total_pollings'] ?? 0; ?></div>
                </div>
                <div class="info-box">
                    <div class="info-label">Habitaciones Nuevas (Total)</div>
                    <div class="info-value" style="color: #28a745;">
                        <?php echo $stats['total_habitaciones_nuevas'] ?? 0; ?>
                    </div>
                </div>
                <div class="info-box">
                    <div class="info-label">Tickets Nuevos (Total)</div>
                    <div class="info-value" style="color: #ffc107;">
                        <?php echo $stats['total_tickets_nuevos'] ?? 0; ?>
                    </div>
                </div>
                <div class="info-box">
                    <div class="info-label">Duración Promedio</div>
                    <div class="info-value">
                        <?php echo isset($stats['duracion_promedio']) ? round($stats['duracion_promedio']) . ' ms' : '—'; ?>
                    </div>
                </div>
            </div>
        </header>

        <!-- Últimos Pollings -->
        <section>
            <h2>📋 Últimas Consultas (Últimas 20)</h2>
            <?php if (!empty($ultimosPollings)): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Hora</th>
                            <th>Hab. Totales</th>
                            <th>Hab. Nuevas</th>
                            <th>Tickets Totales</th>
                            <th>Tickets Nuevos</th>
                            <th>Duración (ms)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($ultimosPollings as $poll): ?>
                            <tr>
                                <td>
                                    <strong><?php echo date('H:i:s', strtotime($poll['fecha_consulta'])); ?></strong><br>
                                    <small style="color: #999;"><?php echo date('d/m/Y', strtotime($poll['fecha_consulta'])); ?></small>
                                </td>
                                <td><?php echo $poll['habitaciones_count']; ?></td>
                                <td>
                                    <?php if ($poll['habitaciones_nuevas'] > 0): ?>
                                        <span class="badge badge-success"><?php echo $poll['habitaciones_nuevas']; ?></span>
                                    <?php else: ?>
                                        <span style="color: #999;">—</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $poll['tickets_count']; ?></td>
                                <td>
                                    <?php if ($poll['tickets_nuevos'] > 0): ?>
                                        <span class="badge badge-warning"><?php echo $poll['tickets_nuevos']; ?></span>
                                    <?php else: ?>
                                        <span style="color: #999;">—</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $poll['duracion_ms'] ?? '—'; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <div class="empty-state">
                    <p>Sin consultas registradas aún</p>
                </div>
            <?php endif; ?>
        </section>

        <!-- Eventos Recientes -->
        <?php if (!empty($eventosRecientes)): ?>
            <section>
                <h2>⚡ Eventos Recientes</h2>
                <table>
                    <thead>
                        <tr>
                            <th>Tipo</th>
                            <th>Nivel</th>
                            <th>Descripción</th>
                            <th>Hora</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($eventosRecientes as $evento): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($evento['tipo_evento']); ?></td>
                                <td>
                                    <span class="badge badge-<?php echo strtolower($evento['nivel']); ?>">
                                        <?php echo $evento['nivel']; ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars($evento['descripcion']); ?></td>
                                <td><?php echo date('H:i:s', strtotime($evento['fecha_evento'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </section>
        <?php endif; ?>

        <!-- Acciones -->
        <section>
            <h2>⚙️ Acciones</h2>
            <div class="actions">
                <button class="btn-primary" onclick="ejecutarPollingManual()">
                    🔄 Ejecutar Polling Ahora
                </button>
                <button class="btn-primary" onclick="pausarPolling()">
                    ⏸️ Pausar Polling
                </button>
                <button class="btn-primary" onclick="reanudarPolling()">
                    ▶️ Reanudar Polling
                </button>
                <button class="btn-danger" onclick="limpiarLogs()">
                    🗑️ Limpiar Histórico
                </button>
            </div>
        </section>
    </div>

    <script>
        function ejecutarPollingManual() {
            if (!confirm('¿Ejecutar polling ahora?')) return;
            
            fetch('/housekeepingv2/api/polling_opera_http.php')
                .then(r => r.json())
                .then(data => {
                    alert('Polling ejecutado:\n' +
                        'Habitaciones nuevas: ' + data.data.habitaciones_nuevas + '\n' +
                        'Tickets nuevos: ' + data.data.tickets_nuevos);
                    location.reload();
                })
                .catch(e => alert('Error: ' + e.message));
        }
        
        function pausarPolling() {
            if (!confirm('¿Pausar polling automático?')) return;
            fetch('/housekeepingv2/api/polling_control.php?action=pause', { method: 'POST' })
                .then(() => {
                    alert('Polling pausado');
                    location.reload();
                })
                .catch(e => alert('Error: ' + e.message));
        }
        
        function reanudarPolling() {
            if (!confirm('¿Reanudar polling automático?')) return;
            fetch('/housekeepingv2/api/polling_control.php?action=resume', { method: 'POST' })
                .then(() => {
                    alert('Polling reanudado');
                    location.reload();
                })
                .catch(e => alert('Error: ' + e.message));
        }
        
        function limpiarLogs() {
            if (!confirm('¿Limpiar histórico de pollings? Esta acción no se puede deshacer.')) return;
            fetch('/housekeepingv2/api/polling_control.php?action=clear', { method: 'POST' })
                .then(() => {
                    alert('Histórico limpiado');
                    location.reload();
                })
                .catch(e => alert('Error: ' + e.message));
        }
        
        // Auto-refresh cada 30 segundos
        setTimeout(() => location.reload(), 30000);
    </script>
</body>
</html>
