<?php
/**
 * modules/attendants.php - Consulta de Camaristas (SOLO LECTURA)
 * Módulo para cargar en el dashboard de admin
 */

require_once __DIR__ . '/../../includes/Auth.php';
require_once __DIR__ . '/../../includes/Database.php';

$auth = Auth::getInstance();
if (!$auth->isAuthenticated() || (!$auth->isAdmin() && !$auth->isSupervisor())) {
    echo '<div class="admin-card"><div class="admin-card-body"><p>Acceso denegado</p></div></div>';
    exit;
}

$db = Database::getInstance();

// Obtener camaristas con información de usuario
$camaristas = $db->fetchAll(
    "SELECT c.*, 
            u.nombre as usuario_nombre, 
            u.apellido as usuario_apellido,
            u.email as usuario_email,
            u.username as usuario_username,
            u.activo as usuario_activo
     FROM camaristas c 
     LEFT JOIN usuarios u ON c.usuario_id = u.id 
     ORDER BY c.activo DESC, c.nombre ASC"
);

// Estadísticas
$totalCamaristas = count($camaristas);
$camaristasActivos = count(array_filter($camaristas, function($c) { return $c['activo'] == 1; }));
$camaristasInactivos = $totalCamaristas - $camaristasActivos;
?>

<style>
/* Stats Row */
.attendants-stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}

.attendants-stat-card {
    background: linear-gradient(135deg, #f8f9fc, #fff);
    padding: 20px;
    border-radius: 12px;
    border-left: 4px solid var(--admin-accent, #1a237e);
    box-shadow: 0 2px 8px rgba(0,0,0,0.05);
}

.attendants-stat-card.success { border-left-color: #28a745; }
.attendants-stat-card.danger { border-left-color: #dc3545; }

.attendants-stat-value {
    font-size: 32px;
    font-weight: 800;
    color: #2c3e50;
    line-height: 1;
}

.attendants-stat-label {
    font-size: 12px;
    color: #6c757d;
    text-transform: uppercase;
    margin-top: 6px;
    font-weight: 600;
}

/* Info Banner */
.attendants-info-banner {
    background: linear-gradient(135deg, #e3f2fd, #bbdefb);
    padding: 14px 20px;
    border-radius: 10px;
    margin-bottom: 20px;
    border-left: 4px solid #64b5f6;
    display: flex;
    align-items: center;
    gap: 14px;
    font-size: 13px;
}

.attendants-info-banner i {
    font-size: 20px;
    color: #1a237e;
}

.attendants-info-banner p {
    margin: 0;
    color: #1a237e;
}

.attendants-info-banner a {
    color: #1a237e;
    font-weight: 600;
    text-decoration: none;
}

.attendants-info-banner a:hover {
    text-decoration: underline;
}

/* Camarista Avatar */
.camarista-avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-weight: 700;
    font-size: 14px;
    flex-shrink: 0;
}

/* Badges */
.badge-turno {
    display: inline-block;
    padding: 4px 10px;
    border-radius: 12px;
    font-size: 11px;
    font-weight: 700;
    background: linear-gradient(135deg, #e3f2fd, #bbdefb);
    color: #1a237e;
}

.badge-vinculado {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 4px 10px;
    border-radius: 12px;
    font-size: 11px;
    font-weight: 600;
    background: rgba(40, 167, 69, 0.15);
    color: #1e7e34;
}

.badge-sin-usuario {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 4px 10px;
    border-radius: 12px;
    font-size: 11px;
    font-weight: 600;
    background: rgba(255, 193, 7, 0.2);
    color: #856404;
}

.seccion-text {
    font-size: 12px;
    color: #666;
}

/* Empty State */
.attendants-empty {
    text-align: center;
    padding: 50px 20px;
    color: #6c757d;
}

.attendants-empty i {
    font-size: 48px;
    margin-bottom: 16px;
    opacity: 0.3;
}

.attendants-empty p {
    margin-bottom: 16px;
}

/* Dark mode */
.dark .attendants-stat-card {
    background: linear-gradient(135deg, #2a2a2a, #1e1e1e);
}

.dark .attendants-stat-value {
    color: #e0e0e0;
}

.dark .attendants-info-banner {
    background: linear-gradient(135deg, #1a2f3d, #1e3a4f);
    border-left-color: #64b5f6;
}

.dark .attendants-info-banner p,
.dark .attendants-info-banner a,
.dark .attendants-info-banner i {
    color: #90caf9;
}
</style>

<!-- Info Banner -->
<div class="attendants-info-banner">
    <i class="fas fa-info-circle"></i>
    <p>
        <strong>Nota:</strong> La gestión de camaristas se realiza desde 
        <a href="#" onclick="loadModule('usuarios'); return false;">Usuarios</a>.
        Al crear un usuario con rol "Camarista" y asignarle turno/sección, se sincroniza automáticamente aquí.
    </p>
</div>

<!-- Stats -->
<div class="attendants-stats">
    <div class="attendants-stat-card">
        <div class="attendants-stat-value"><?php echo $totalCamaristas; ?></div>
        <div class="attendants-stat-label">Total Camaristas</div>
    </div>
    <div class="attendants-stat-card success">
        <div class="attendants-stat-value"><?php echo $camaristasActivos; ?></div>
        <div class="attendants-stat-label">Activos</div>
    </div>
    <div class="attendants-stat-card danger">
        <div class="attendants-stat-value"><?php echo $camaristasInactivos; ?></div>
        <div class="attendants-stat-label">Inactivos</div>
    </div>
</div>

<!-- Card con tabla -->
<div class="admin-card">
    <div class="admin-card-header">
        <h3><i class="fas fa-users"></i> Listado de Camaristas <small style="font-weight:normal; color:#999;">(Solo consulta)</small></h3>
        <button class="admin-btn admin-btn-primary" onclick="loadModule('usuarios')">
            <i class="fas fa-user-plus"></i> Gestionar en Usuarios
        </button>
    </div>
    <div class="admin-card-body" style="padding: 0;">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>Camarista</th>
                    <th>Turno</th>
                    <th>Sección</th>
                    <th>Contacto</th>
                    <th>Usuario</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($camaristas)): ?>
                <tr>
                    <td colspan="7">
                        <div class="attendants-empty">
                            <i class="fas fa-users-slash"></i>
                            <p>No hay camaristas registrados</p>
                            <button class="admin-btn admin-btn-primary" onclick="loadModule('usuarios')">
                                <i class="fas fa-user-plus"></i> Crear usuario camarista
                            </button>
                        </div>
                    </td>
                </tr>
                <?php else: ?>
                <?php foreach ($camaristas as $c): ?>
                <tr>
                    <td>
                        <div style="display: flex; align-items: center; gap: 12px;">
                            <div class="camarista-avatar" style="background: <?php echo htmlspecialchars($c['color'] ?? '#3498db'); ?>">
                                <?php echo strtoupper(substr($c['nombre'], 0, 1) . substr($c['apellido'] ?? '', 0, 1)); ?>
                            </div>
                            <div>
                                <strong><?php echo htmlspecialchars($c['nombre'] . ' ' . ($c['apellido'] ?? '')); ?></strong>
                                <?php if ($c['usuario_username']): ?>
                                <br><small style="color: #999;">@<?php echo htmlspecialchars($c['usuario_username']); ?></small>
                                <?php endif; ?>
                            </div>
                        </div>
                    </td>
                    <td>
                        <span class="badge-turno"><?php echo htmlspecialchars($c['turno'] ?? 'AM'); ?></span>
                    </td>
                    <td>
                        <?php if ($c['seccion']): ?>
                        <span class="seccion-text">Pisos: <?php echo htmlspecialchars($c['seccion']); ?></span>
                        <?php else: ?>
                        <span style="color: #999;">-</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($c['email'] || $c['telefono']): ?>
                            <?php if ($c['email']): ?>
                            <div style="font-size: 12px;"><i class="fas fa-envelope" style="width: 16px; color: #999;"></i> <?php echo htmlspecialchars($c['email']); ?></div>
                            <?php endif; ?>
                            <?php if ($c['telefono']): ?>
                            <div style="font-size: 12px;"><i class="fas fa-phone" style="width: 16px; color: #999;"></i> <?php echo htmlspecialchars($c['telefono']); ?></div>
                            <?php endif; ?>
                        <?php else: ?>
                        <span style="color: #999;">-</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($c['usuario_id']): ?>
                        <span class="badge-vinculado">
                            <i class="fas fa-link"></i> Vinculado
                        </span>
                        <?php else: ?>
                        <span class="badge-sin-usuario">
                            <i class="fas fa-unlink"></i> Sin usuario
                        </span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($c['activo']): ?>
                        <span class="admin-badge admin-badge-success">Activo</span>
                        <?php else: ?>
                        <span class="admin-badge admin-badge-danger">Inactivo</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <button class="admin-btn admin-btn-secondary admin-btn-sm" onclick="loadModule('usuarios')" title="Editar en Usuarios">
                            <i class="fas fa-external-link-alt"></i>
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>