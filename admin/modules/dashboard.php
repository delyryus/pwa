<?php
/**
 * modules/dashboard.php - Dashboard del Panel de Administración
 */

require_once __DIR__ . '/../../includes/Auth.php';
require_once __DIR__ . '/../../includes/Database.php';
require_once __DIR__ . '/../../includes/Config.php';
require_once __DIR__ . '/../../includes/LicenseValidator.php';

$auth = Auth::getInstance();
if (!$auth->isAuthenticated() || (!$auth->isAdmin() && !$auth->isSupervisor())) {
    echo '<div class="admin-card"><div class="admin-card-body"><p>Acceso denegado</p></div></div>';
    exit;
}

$db = Database::getInstance();
$config = Config::getInstance();

// Inicializar validador de licencia
$licenseKeyResult = $db->fetchOne(
    "SELECT setting_value FROM system_settings WHERE setting_key = 'license_key'",
    array()
);
$licenseKey = $licenseKeyResult ? $licenseKeyResult['setting_value'] : '';
$licenseValidator = new LicenseValidator($licenseKey, LICENSE_SERVER, $db);

// Estadísticas
try {
    $totalUsuarios = $db->fetchColumn("SELECT COUNT(*) FROM usuarios WHERE activo = 1");
    $totalHoteles = $db->fetchColumn("SELECT COUNT(*) FROM hoteles WHERE activo = 1");
    $totalCanales = $db->fetchColumn("SELECT COUNT(*) FROM canales_opera WHERE activo = 1");
    $totalCamaristas = $db->fetchColumn("SELECT COUNT(*) FROM camaristas WHERE activo = 1");
    $totalCodigos = $db->fetchColumn("SELECT COUNT(*) FROM codigos_mantenimiento WHERE activo = 1");
    
    // Asignaciones de hoy
    $asignacionesHoy = $db->fetchOne("
        SELECT 
            COUNT(*) as total,
            SUM(estado = 'completada') as completadas,
            SUM(estado = 'pendiente') as pendientes,
            SUM(estado = 'en_progreso') as en_progreso
        FROM asignaciones 
        WHERE fecha = CURDATE()
    ");
    
    // Últimos logs
    $ultimosLogs = $db->fetchAll("
        SELECT l.*, u.nombre, u.apellido 
        FROM logs_sistema l 
        LEFT JOIN usuarios u ON l.usuario_id = u.id 
        ORDER BY l.fecha DESC 
        LIMIT 10
    ");
    
} catch (Exception $e) {
    $totalUsuarios = $totalHoteles = $totalCanales = $totalCamaristas = $totalCodigos = 0;
    $asignacionesHoy = ['total' => 0, 'completadas' => 0, 'pendientes' => 0, 'en_progreso' => 0];
    $ultimosLogs = [];
}

$sistemaNombre = $config->get('sistema_nombre', 'Aureo');
$sistemaVersion = $config->get('sistema_version', '2.0.0');
?>

<!-- Header del Dashboard -->
<div class="admin-card" style="background: linear-gradient(135deg, var(--admin-primary), var(--admin-primary-light)); color: white; margin-bottom: 24px;">
    <div class="admin-card-body">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 20px;">
            <div>
                <h2 style="margin: 0 0 8px; font-size: 28px;">
                    <i class="fas fa-tachometer-alt"></i> Dashboard de Administración
                </h2>
                <p style="margin: 0; opacity: 0.9;">
                    Bienvenido al panel de control de <?php echo htmlspecialchars($sistemaNombre); ?>
                </p>
            </div>
            <div style="text-align: right;">
                <div style="font-size: 14px; opacity: 0.8;">Versión del Sistema</div>
                <div style="font-size: 24px; font-weight: 700;"><?php echo htmlspecialchars($sistemaVersion); ?></div>
            </div>
        </div>
    </div>
</div>

<!-- KPIs -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 24px;">
    
    <div class="admin-card" style="border-left: 4px solid #3498db;">
        <div class="admin-card-body" style="display: flex; align-items: center; gap: 16px;">
            <div style="width: 50px; height: 50px; background: rgba(52, 152, 219, 0.1); border-radius: 12px; display: flex; align-items: center; justify-content: center;">
                <i class="fas fa-users" style="font-size: 24px; color: #3498db;"></i>
            </div>
            <div>
                <div style="font-size: 28px; font-weight: 700; color: #2c3e50;"><?php echo $totalUsuarios; ?></div>
                <div style="font-size: 13px; color: #666;">Usuarios Activos</div>
            </div>
        </div>
    </div>
    
    <div class="admin-card" style="border-left: 4px solid #9b59b6;">
        <div class="admin-card-body" style="display: flex; align-items: center; gap: 16px;">
            <div style="width: 50px; height: 50px; background: rgba(155, 89, 182, 0.1); border-radius: 12px; display: flex; align-items: center; justify-content: center;">
                <i class="fas fa-hotel" style="font-size: 24px; color: #9b59b6;"></i>
            </div>
            <div>
                <div style="font-size: 28px; font-weight: 700; color: #2c3e50;"><?php echo $totalHoteles; ?></div>
                <div style="font-size: 13px; color: #666;">Hoteles</div>
            </div>
        </div>
    </div>
    
    <div class="admin-card" style="border-left: 4px solid #27ae60;">
        <div class="admin-card-body" style="display: flex; align-items: center; gap: 16px;">
            <div style="width: 50px; height: 50px; background: rgba(39, 174, 96, 0.1); border-radius: 12px; display: flex; align-items: center; justify-content: center;">
                <i class="fas fa-plug" style="font-size: 24px; color: #27ae60;"></i>
            </div>
            <div>
                <div style="font-size: 28px; font-weight: 700; color: #2c3e50;"><?php echo $totalCanales; ?></div>
                <div style="font-size: 13px; color: #666;">Conexiones OPERA</div>
            </div>
        </div>
    </div>
    
    <div class="admin-card" style="border-left: 4px solid #e67e22;">
        <div class="admin-card-body" style="display: flex; align-items: center; gap: 16px;">
            <div style="width: 50px; height: 50px; background: rgba(230, 126, 34, 0.1); border-radius: 12px; display: flex; align-items: center; justify-content: center;">
                <i class="fas fa-user-tie" style="font-size: 24px; color: #e67e22;"></i>
            </div>
            <div>
                <div style="font-size: 28px; font-weight: 700; color: #2c3e50;"><?php echo $totalCamaristas; ?></div>
                <div style="font-size: 13px; color: #666;">Camaristas</div>
            </div>
        </div>
    </div>
</div>

<!-- Estado de Licencia -->
<div class="admin-card" style="background: linear-gradient(135deg, #e3f2fd, #bbdefb); border-left: 4px solid #1976d2; margin-bottom: 24px;">
    <div class="admin-card-header" style="padding: 16px 20px; border-bottom: 1px solid #90caf9;">
        <h3 style="margin: 0; color: #1565c0; display: flex; align-items: center; gap: 8px;">
            <i class="fas fa-certificate"></i> Estado de Licencia
        </h3>
    </div>
    <div class="admin-card-body">
        <?php 
            $summary = $licenseValidator->getUsageSummary();
            if (!isset($summary['error'])):
                $userUsage = $summary['users'];
                $percentUsers = $userUsage['limit'] > 0 ? round(($userUsage['current'] / $userUsage['limit']) * 100) : 0;
                $statusColor = $percentUsers >= 90 ? '#ff6f00' : ($percentUsers >= 70 ? '#fbc02d' : '#4caf50');
                $statusText = $percentUsers >= 90 ? 'Crítico' : ($percentUsers >= 70 ? 'Advertencia' : 'Normal');
        ?>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px;">
            <!-- Usuarios -->
            <div style="background: white; padding: 16px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
                <div style="font-size: 12px; color: #666; font-weight: 600; margin-bottom: 10px; text-transform: uppercase;">Usuarios</div>
                <div style="display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 10px;">
                    <div style="font-size: 32px; font-weight: bold; color: #1976d2;"><?= $userUsage['current'] ?></div>
                    <div style="font-size: 14px; color: #999;">de <?= $userUsage['unlimited'] ? '∞' : $userUsage['limit'] ?></div>
                </div>
                <div style="height: 6px; background: #e0e0e0; border-radius: 3px; overflow: hidden; margin-bottom: 8px;">
                    <div style="height: 100%; width: <?= $userUsage['unlimited'] ? 0 : $percentUsers ?>%; background: <?= $statusColor ?>; transition: width 0.3s;"></div>
                </div>
                <div style="font-size: 11px; color: #666;">
                    <span style="color: <?= $statusColor ?>; font-weight: 600;"><?= $userUsage['unlimited'] ? 'Sin límite' : $statusText ?></span> - <?= $userUsage['unlimited'] ? 'Ilimitado' : $percentUsers . '% utilizado' ?>
                </div>
            </div>
            
            <!-- Información de Licencia -->
            <div style="background: white; padding: 16px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
                <div style="font-size: 12px; color: #666; font-weight: 600; margin-bottom: 10px; text-transform: uppercase;">Licencia Activa</div>
                <div style="margin-bottom: 10px;">
                    <div style="font-size: 18px; font-weight: bold; color: #1976d2;">
                        <?= ucfirst($summary['license_type'] ?? 'N/A') ?>
                    </div>
                </div>
                <div style="font-size: 12px; color: #666; line-height: 1.6;">
                    <div><strong>Vencimiento:</strong> <?= date('d/m/Y', strtotime($summary['expiry_date'] ?? 'now')) ?></div>
                    <?php if (!empty($summary['grace_period_days']) && $summary['grace_period_days'] > 0): ?>
                    <div style="margin-top: 6px; padding: 6px; background: #fff3cd; border-radius: 4px; color: #856404; font-size: 11px;">
                        <i class="fas fa-exclamation-triangle" style="margin-right: 4px;"></i> Período de gracia: <?= $summary['grace_period_days'] ?> días
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php else: ?>
        <div style="background: #fff3cd; border-left: 4px solid #ffc107; padding: 12px; border-radius: 4px; color: #856404; font-size: 13px;">
            <i class="fas fa-info-circle"></i> <?= htmlspecialchars($summary['error'] ?? 'No se pudo obtener información de licencia') ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Asignaciones de Hoy + Accesos Rápidos -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(350px, 1fr)); gap: 24px; margin-bottom: 24px;">
    
    <!-- Asignaciones de Hoy -->
    <div class="admin-card">
        <div class="admin-card-header">
            <h3><i class="fas fa-calendar-day"></i> Asignaciones de Hoy</h3>
        </div>
        <div class="admin-card-body">
            <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; text-align: center;">
                <div style="padding: 20px; background: #f8f9fa; border-radius: 10px;">
                    <div style="font-size: 32px; font-weight: 700; color: #f39c12;"><?php echo $asignacionesHoy['pendientes'] ?? 0; ?></div>
                    <div style="font-size: 12px; color: #666; margin-top: 4px;">Pendientes</div>
                </div>
                <div style="padding: 20px; background: #f8f9fa; border-radius: 10px;">
                    <div style="font-size: 32px; font-weight: 700; color: #3498db;"><?php echo $asignacionesHoy['en_progreso'] ?? 0; ?></div>
                    <div style="font-size: 12px; color: #666; margin-top: 4px;">En Progreso</div>
                </div>
                <div style="padding: 20px; background: #f8f9fa; border-radius: 10px;">
                    <div style="font-size: 32px; font-weight: 700; color: #27ae60;"><?php echo $asignacionesHoy['completadas'] ?? 0; ?></div>
                    <div style="font-size: 12px; color: #666; margin-top: 4px;">Completadas</div>
                </div>
            </div>
            <div style="margin-top: 20px; text-align: center;">
                <a href="../assignments.php" class="admin-btn admin-btn-primary">
                    <i class="fas fa-external-link-alt"></i> Ver Asignaciones
                </a>
            </div>
        </div>
    </div>
    
    <!-- Accesos Rápidos -->
    <div class="admin-card">
        <div class="admin-card-header">
            <h3><i class="fas fa-bolt"></i> Accesos Rápidos</h3>
        </div>
        <div class="admin-card-body">
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px;">
                <button onclick="loadModule('usuarios')" class="admin-btn admin-btn-outline" style="justify-content: flex-start; padding: 16px;">
                    <i class="fas fa-user-plus"></i> Nuevo Usuario
                </button>
                <?php if ($auth->isAdmin()): ?>
                <button onclick="loadModule('hoteles')" class="admin-btn admin-btn-outline" style="justify-content: flex-start; padding: 16px;">
                    <i class="fas fa-plus"></i> Nuevo Hotel
                </button>
                <button onclick="loadModule('opera')" class="admin-btn admin-btn-outline" style="justify-content: flex-start; padding: 16px;">
                    <i class="fas fa-plug"></i> Config. OPERA
                </button>
                <?php endif; ?>
                <button onclick="loadModule('mantenimiento')" class="admin-btn admin-btn-outline" style="justify-content: flex-start; padding: 16px;">
                    <i class="fas fa-wrench"></i> Cód. Mant.
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Actividad Reciente -->
<div class="admin-card">
    <div class="admin-card-header">
        <h3><i class="fas fa-history"></i> Actividad Reciente</h3>
    </div>
    <div class="admin-card-body" style="padding: 0;">
        <?php if (empty($ultimosLogs)): ?>
        <div style="padding: 40px; text-align: center; color: #666;">
            <i class="fas fa-inbox" style="font-size: 36px; opacity: 0.3; margin-bottom: 12px;"></i>
            <p>No hay actividad registrada</p>
        </div>
        <?php else: ?>
        <table class="admin-table">
            <thead>
                <tr>
                    <th>Fecha</th>
                    <th>Usuario</th>
                    <th>Acción</th>
                    <th>Entidad</th>
                    <th>IP</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($ultimosLogs as $log): ?>
                <tr>
                    <td style="white-space: nowrap; font-size: 12px;">
                        <?php echo date('d/m/Y H:i', strtotime($log['fecha'])); ?>
                    </td>
                    <td>
                        <?php echo htmlspecialchars(($log['nombre'] ?? '') . ' ' . ($log['apellido'] ?? '')); ?>
                    </td>
                    <td>
                        <span class="admin-badge admin-badge-info"><?php echo htmlspecialchars($log['accion']); ?></span>
                    </td>
                    <td><?php echo htmlspecialchars($log['entidad'] ?? '-'); ?></td>
                    <td style="font-size: 12px; color: #666;"><?php echo htmlspecialchars($log['ip'] ?? '-'); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>