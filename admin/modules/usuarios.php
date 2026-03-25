<?php
/**
 * modules/usuarios.php - Gestión de Usuarios
 * MODIFICADO: Integra campos de camarista (turno, sección, color)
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

// Inicializar validador de licencia
$licenseKeyResult = $db->fetchOne(
    "SELECT setting_value FROM system_settings WHERE setting_key = 'license_key'",
    array()
);
$licenseKey = $licenseKeyResult ? $licenseKeyResult['setting_value'] : '';
$licenseValidator = new LicenseValidator($licenseKey, LICENSE_SERVER, $db);

// Obtener datos
$roles = $db->fetchAll("SELECT * FROM roles ORDER BY nombre");
$hoteles = $db->fetchAll("SELECT * FROM hoteles WHERE activo = 1 ORDER BY nombre");




// Obtener ID del rol camarista
$rolCamarista = $db->fetchOne("SELECT id FROM roles WHERE nombre = 'camarista'");
$camaristaRolId = $rolCamarista ? $rolCamarista['id'] : 3;

// Obtener usuarios CON datos de camarista, excluyendo el usuario administrador
$usuarios = $db->fetchAll(
    "SELECT u.*, r.nombre as rol_nombre, h.nombre as hotel_nombre,
            c.turno as camarista_turno, c.seccion as camarista_seccion, c.color as camarista_color, c.id as camarista_id
     FROM usuarios u 
     INNER JOIN roles r ON u.rol_id = r.id 
     LEFT JOIN hoteles h ON u.hotel_id = h.id 
     LEFT JOIN camaristas c ON c.usuario_id = u.id
     WHERE r.nombre != 'admin'
     ORDER BY u.nombre, u.apellido"
);
?>

<style>
/* Campos de camarista - contenedor */
.camarista-fields {
    margin-top: 20px;
    padding: 16px;
    background: linear-gradient(135deg, #e8f5e9, #c8e6c9);
    border-radius: 10px;
    border-left: 4px solid #4caf50;
    display: none;
    box-sizing: border-box;
    width: 100%;
    overflow: hidden;
}
.camarista-fields.visible {
    display: block;
}
.camarista-fields h4 {
    margin: 0 0 16px 0;
    color: #2e7d32;
    font-size: 14px;
    display: flex;
    align-items: center;
    gap: 8px;
}

/* Form rows dentro de camarista-fields */
.camarista-fields .admin-form-row {
    display: flex;
    gap: 12px;
    width: 100%;
    box-sizing: border-box;
}
.camarista-fields .admin-form-group {
    flex: 1;
    min-width: 0;
    box-sizing: border-box;
}
.camarista-fields .admin-form-group input,
.camarista-fields .admin-form-group select {
    width: 100%;
    box-sizing: border-box;
    padding: 10px 12px;
    border: 1px solid #ccc;
    border-radius: 8px;
    font-size: 14px;
    background: #fff;
}
.camarista-fields .admin-form-group label {
    display: block;
    margin-bottom: 6px;
    font-weight: 600;
    font-size: 13px;
    color: #2e7d32;
}
.camarista-fields .admin-form-group small {
    display: block;
    margin-top: 4px;
    font-size: 11px;
    color: #666;
}

/* Color picker */
.color-picker-wrapper {
    display: flex;
    align-items: center;
    gap: 12px;
}
.color-picker {
    width: 50px;
    height: 38px;
    padding: 2px;
    border: 1px solid #ccc;
    border-radius: 8px;
    cursor: pointer;
    background: #fff;
}
.color-preview {
    font-size: 12px;
    color: #555;
    font-family: monospace;
    background: #fff;
    padding: 6px 10px;
    border-radius: 6px;
    border: 1px solid #ccc;
}

/* Badges en tabla */
.turno-badge {
    display: inline-block;
    padding: 2px 8px;
    border-radius: 12px;
    font-size: 11px;
    font-weight: 600;
    background: #e3f2fd;
    color: #1565c0;
}
.seccion-info {
    font-size: 11px;
    color: #666;
}

/* Dark mode */
.dark .camarista-fields {
    background: linear-gradient(135deg, #1b3a1d, #2e4a30);
    border-left-color: #66bb6a;
}
.dark .camarista-fields h4,
.dark .camarista-fields .admin-form-group label {
    color: #81c784;
}
.dark .camarista-fields .admin-form-group input,
.dark .camarista-fields .admin-form-group select {
    background: #2a2a2a;
    border-color: #444;
    color: #e0e0e0;
}
.dark .camarista-fields .admin-form-group small {
    color: #aaa;
}
.dark .color-picker {
    background: #2a2a2a;
    border-color: #444;
}
.dark .color-preview {
    background: #2a2a2a;
    border-color: #444;
    color: #e0e0e0;
}

/* Responsive */
@media (max-width: 500px) {
    .camarista-fields .admin-form-row {
        flex-direction: column;
        gap: 16px;
    }
}
</style>

<div class="admin-card">
    <div class="admin-card-header">
        <h3><i class="fas fa-users-cog"></i> Gestión de Usuarios</h3>
        <button class="admin-btn admin-btn-primary" onclick="openUserModal()">
            <i class="fas fa-plus"></i> Nuevo Usuario
        </button>
    </div>
    <!-- Dashboard de Licencia -->
    <div style="background: linear-gradient(135deg, #e3f2fd, #bbdefb); border-top: 1px solid #90caf9; padding: 20px; border-left: 4px solid #1976d2;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <h4 style="margin: 0; color: #1565c0; display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-certificate" style="font-size: 18px;"></i> Estado de Licencia
            </h4>
        </div>
        <?php 
            $summary = $licenseValidator->getUsageSummary();
            if (!isset($summary['error'])):
                $userUsage = $summary['users'];
                $percentUsers = $userUsage['limit'] > 0 ? round(($userUsage['current'] / $userUsage['limit']) * 100) : 0;
                $statusColor = $percentUsers >= 90 ? '#ff6f00' : ($percentUsers >= 70 ? '#fbc02d' : '#4caf50');
                $statusText = $percentUsers >= 90 ? 'Crítico' : ($percentUsers >= 70 ? 'Advertencia' : 'Normal');
        ?>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px;">
            <!-- Usuarios -->
            <div style="background: white; padding: 16px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
                <div style="font-size: 12px; color: #666; font-weight: 600; margin-bottom: 8px; text-transform: uppercase;">Usuarios</div>
                <div style="display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 8px;">
                    <div style="font-size: 28px; font-weight: bold; color: #1976d2;"><?= $userUsage['current'] ?></div>
                    <div style="font-size: 14px; color: #999;">de <?= $userUsage['unlimited'] ? '∞' : $userUsage['limit'] ?></div>
                </div>
                <div style="height: 6px; background: #e0e0e0; border-radius: 3px; overflow: hidden;">
                    <div style="height: 100%; width: <?= $userUsage['unlimited'] ? 0 : $percentUsers ?>%; background: <?= $statusColor ?>; transition: width 0.3s;"></div>
                </div>
                <div style="margin-top: 8px; font-size: 11px; color: #666;">
                    <span style="color: <?= $statusColor ?>; font-weight: 600;"><?= $userUsage['unlimited'] ? 'Sin límite' : $statusText ?></span> - <?= $userUsage['unlimited'] ? 'Ilimitado' : $percentUsers . '% utilizado' ?>
                </div>
            </div>
            
            
                <div style="margin-bottom: 8px;">
                    
                </div>
               
                
            </div>
        </div>
        <?php else: ?>
        <div style="background: #fff3cd; border-left: 4px solid #ffc107; padding: 12px; border-radius: 4px; color: #856404; font-size: 13px;">
            <i class="fas fa-info-circle"></i> <?= htmlspecialchars($summary['error'] ?? 'No se pudo obtener información de licencia') ?>
        </div>
        <?php endif; ?>
    </div>
    <div class="admin-card-body" style="padding: 0;">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>Usuario</th>
                    <th>Email</th>
                    <th>Rol</th>
                    <th>Hotel</th>
                    <th>Turno</th>
                    <th>Estado</th>
                    <th>Último Acceso</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($usuarios)): ?>
                <tr>
                    <td colspan="8" style="text-align: center; padding: 40px; color: #666;">
                        No hay usuarios registrados
                    </td>
                </tr>
                <?php else: ?>
                <?php foreach ($usuarios as $u): ?>
                <tr>
                    <td>
                        <div style="display: flex; align-items: center; gap: 12px;">
                            <div style="width: 40px; height: 40px; background: <?php echo $u['camarista_color'] ? htmlspecialchars($u['camarista_color']) : 'linear-gradient(135deg, var(--admin-accent), var(--admin-accent-light))'; ?>; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: 600;">
                                <?php echo strtoupper(substr($u['nombre'], 0, 1)); ?>
                            </div>
                            <div>
                                <strong><?php echo htmlspecialchars($u['nombre'] . ' ' . $u['apellido']); ?></strong>
                                <br><small style="color: #999;">@<?php echo htmlspecialchars($u['username']); ?></small>
                            </div>
                        </div>
                    </td>
                    <td><?php echo htmlspecialchars($u['email'] ?: '-'); ?></td>
                    <td>
                        <span class="admin-badge admin-badge-primary"><?php echo ucfirst(htmlspecialchars($u['rol_nombre'])); ?></span>
                    </td>
                    <td><?php echo htmlspecialchars($u['hotel_nombre'] ?: 'Todos'); ?></td>
                    <td>
                        <?php if ($u['rol_nombre'] === 'camarista' && $u['camarista_turno']): ?>
                        <span class="turno-badge"><?php echo htmlspecialchars($u['camarista_turno']); ?></span>
                        <?php if ($u['camarista_seccion']): ?>
                        <br><span class="seccion-info">Pisos: <?php echo htmlspecialchars($u['camarista_seccion']); ?></span>
                        <?php endif; ?>
                        <?php else: ?>
                        <span style="color: #999;">-</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="admin-badge <?php echo $u['activo'] ? 'admin-badge-success' : 'admin-badge-danger'; ?>">
                            <?php echo $u['activo'] ? 'Activo' : 'Inactivo'; ?>
                        </span>
                    </td>
                    <td style="font-size: 12px;">
                        <?php echo $u['ultimo_acceso'] ? date('d/m/Y H:i', strtotime($u['ultimo_acceso'])) : 'Nunca'; ?>
                    </td>
                    <td style="white-space: nowrap;">
                        <button class="admin-btn admin-btn-secondary admin-btn-sm" onclick='editUser(<?php echo json_encode($u); ?>)'>
                            <i class="fas fa-edit"></i>
                        </button>
                        <?php if ($u['id'] != $auth->getUser()['id']): ?>
                        <button class="admin-btn admin-btn-danger admin-btn-sm" onclick="deleteUser(<?php echo $u['id']; ?>, '<?php echo htmlspecialchars($u['username']); ?>')">
                            <i class="fas fa-trash"></i>
                        </button>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Usuario -->
<div class="admin-modal-overlay" id="userModal">
    <div class="admin-modal">
        <div class="admin-modal-header">
            <h3 id="userModalTitle">Nuevo Usuario</h3>
            <button class="admin-modal-close" onclick="closeModal('userModal')">&times;</button>
        </div>
        <div class="admin-modal-body">
            <input type="hidden" id="userId" value="0">
            
            <div class="admin-form-row">
                <div class="admin-form-group">
                    <label>Nombre *</label>
                    <input type="text" id="userNombre" required>
                </div>
                <div class="admin-form-group">
                    <label>Apellido *</label>
                    <input type="text" id="userApellido" required>
                </div>
            </div>
            
            <div class="admin-form-row">
                <div class="admin-form-group">
                    <label>Usuario *</label>
                    <input type="text" id="userUsername" required>
                </div>
                <div class="admin-form-group">
                    <label>Email</label>
                    <input type="email" id="userEmail">
                </div>
            </div>
            
            <div class="admin-form-group">
                <label>Contraseña *</label>
                <input type="password" id="userPassword">
                <small>Dejar vacío para mantener la actual (al editar)</small>
            </div>
            
            <div class="admin-form-row">
                <div class="admin-form-group">
                    <label>Rol *</label>
                    <select id="userRol" required onchange="toggleCamaristaFields()">
                        <?php foreach ($roles as $rol): ?>
                            <?php if ($rol['nombre'] !== 'admin'): ?>
                                <option value="<?php echo $rol['id']; ?>"><?php echo ucfirst(htmlspecialchars($rol['nombre'])); ?></option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="admin-form-group">
                    <label>Hotel</label>
                    <select id="userHotel">
                       <!-- <option value="">Todos los hoteles</option>-->
                        <?php foreach ($hoteles as $h): ?>
                        <option value="<?php echo $h['id']; ?>"><?php echo htmlspecialchars($h['nombre']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            
            <div class="admin-form-group">
                <label><input type="checkbox" id="userActivo" checked> Usuario activo</label>
            </div>

            <!-- Campos de Camarista -->
            <div class="camarista-fields" id="camaristaFields">
                <h4><i class="fas fa-user-tag"></i> Configuración de Camarista</h4>
                <div class="admin-form-row">
                    <div class="admin-form-group">
                        <label>Turno *</label>
                        <select id="userTurno">
                            <option value="AM">Mañana (AM)</option>
                            <option value="PM">Tarde (PM)</option>
                            <option value="NOCHE">Noche</option>
                        </select>
                    </div>
                    <div class="admin-form-group">
                        <label>Sección (Pisos)</label>
                        <input type="text" id="userSeccion" placeholder="Ej: 1,2,3">
                        <small>Pisos asignados separados por coma</small>
                    </div>
                </div>
                <div class="admin-form-group">
                    <label>Color identificador</label>
                    <div class="color-picker-wrapper">
                        <input type="color" id="userColor" value="#3498db" class="color-picker">
                        <span class="color-preview" id="colorPreview">#3498db</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="admin-modal-footer">
            <button class="admin-btn admin-btn-secondary" onclick="closeModal('userModal')">Cancelar</button>
            <button class="admin-btn admin-btn-primary" onclick="saveUser()">
                <i class="fas fa-save"></i> Guardar
            </button>
        </div>
    </div>
</div>

<script>
const CAMARISTA_ROL_ID = <?php echo $camaristaRolId; ?>;

function toggleCamaristaFields() {
    const rolId = parseInt(document.getElementById('userRol').value);
    const fields = document.getElementById('camaristaFields');
    
    if (rolId === CAMARISTA_ROL_ID) {
        fields.classList.add('visible');
    } else {
        fields.classList.remove('visible');
    }
}

function openUserModal() {
    document.getElementById('userModalTitle').textContent = 'Nuevo Usuario';
    document.getElementById('userId').value = 0;
    document.getElementById('userNombre').value = '';
    document.getElementById('userApellido').value = '';
    document.getElementById('userUsername').value = '';
    document.getElementById('userEmail').value = '';
    document.getElementById('userPassword').value = '';
    document.getElementById('userRol').value = '1';
    document.getElementById('userHotel').value = '';
    document.getElementById('userActivo').checked = true;
    
    // Reset campos camarista
    document.getElementById('userTurno').value = 'AM';
    document.getElementById('userSeccion').value = '';
    document.getElementById('userColor').value = '#3498db';
    document.getElementById('colorPreview').textContent = '#3498db';
    
    toggleCamaristaFields();
    openModal('userModal');
}

function editUser(user) {
    document.getElementById('userModalTitle').textContent = 'Editar Usuario';
    document.getElementById('userId').value = user.id;
    document.getElementById('userNombre').value = user.nombre;
    document.getElementById('userApellido').value = user.apellido;
    document.getElementById('userUsername').value = user.username;
    document.getElementById('userEmail').value = user.email || '';
    document.getElementById('userPassword').value = '';
    document.getElementById('userRol').value = user.rol_id;
    document.getElementById('userHotel').value = user.hotel_id || '';
    document.getElementById('userActivo').checked = user.activo == 1;
    
    // Campos de camarista
    document.getElementById('userTurno').value = user.camarista_turno || 'AM';
    document.getElementById('userSeccion').value = user.camarista_seccion || '';
    document.getElementById('userColor').value = user.camarista_color || '#3498db';
    document.getElementById('colorPreview').textContent = user.camarista_color || '#3498db';
    
    toggleCamaristaFields();
    openModal('userModal');
}

function saveUser() {
    const rolId = parseInt(document.getElementById('userRol').value);
    
    const data = {
        id: document.getElementById('userId').value,
        nombre: document.getElementById('userNombre').value.trim(),
        apellido: document.getElementById('userApellido').value.trim(),
        username: document.getElementById('userUsername').value.trim(),
        email: document.getElementById('userEmail').value.trim(),
        password: document.getElementById('userPassword').value,
        rol_id: rolId,
        hotel_id: document.getElementById('userHotel').value || null,
        activo: document.getElementById('userActivo').checked ? 1 : 0
    };
    
    // Agregar campos de camarista si corresponde
    if (rolId === CAMARISTA_ROL_ID) {
        data.turno = document.getElementById('userTurno').value;
        data.seccion = document.getElementById('userSeccion').value.trim();
        data.color = document.getElementById('userColor').value;
    }
    
    if (!data.nombre || !data.apellido || !data.username) {
        showToast('Complete los campos requeridos', 'error');
        return;
    }
    
    if (data.id === '0' && !data.password) {
        showToast('La contraseña es requerida para nuevos usuarios', 'error');
        return;
    }
    
    fetch('../api/admin/usuarios.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify(data)
    })
    .then(r => r.json())
    .then(result => {
        if (result.success) {
            showToast('Usuario guardado correctamente', 'success');
            setTimeout(() => loadModule('usuarios'), 1000);
        } else {
            showToast(result.error || 'Error al guardar', 'error');
        }
    })
    .catch(err => showToast('Error de conexión', 'error'));
}

function deleteUser(id, username) {
    if (!confirm('¿Eliminar el usuario "' + username + '"? Esta acción no se puede deshacer.')) return;

    fetch('../api/admin/usuarios.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: '_method=DELETE&id=' + encodeURIComponent(id)
    })
    .then(r => r.json())
    .then(result => {
        if (result.success) {
            showToast('Usuario eliminado', 'success');
            setTimeout(() => loadModule('usuarios'), 1000);
        } else {
            showToast(result.error || 'Error al eliminar', 'error');
        }
    })
    .catch(() => showToast('Error de conexión', 'error'));
}

// Actualizar preview del color
document.getElementById('userColor').addEventListener('input', function() {
    document.getElementById('colorPreview').textContent = this.value;
});
</script>