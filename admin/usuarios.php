<?php
/**
 * admin/usuarios.php - Gestion de usuarios
 */

require_once __DIR__ . '/../includes/Auth.php';
require_once __DIR__ . '/../includes/Database.php';

$auth = Auth::getInstance();
$auth->requireAuth('../login.php');

// Solo admin puede acceder
if (!$auth->isAdmin()) {
    header('Location: ../index.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();

// Obtener roles
$roles = $db->fetchAll("SELECT * FROM roles ORDER BY nombre");

// Obtener hoteles
$hoteles = $db->fetchAll("SELECT * FROM hoteles WHERE activo = 1 ORDER BY nombre");

// Obtener usuarios
$usuarios = $db->fetchAll(
    "SELECT u.*, r.nombre as rol_nombre, h.nombre as hotel_nombre 
     FROM usuarios u 
     INNER JOIN roles r ON u.rol_id = r.id 
     LEFT JOIN hoteles h ON u.hotel_id = h.id 
     ORDER BY u.nombre, u.apellido"
);
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Usuarios - Admin</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
<style>
:root{--ihg-green:#0f8f39;--ihg-dark:#123b2a;--card-bg:#fff;--muted:#6b7280;--danger:#dc3545;--success:#28a745;}
*{box-sizing:border-box;}
body{font-family:"Segoe UI",Arial,sans-serif;background:#f4f7f6;margin:0;color:#223;}
header{background:linear-gradient(90deg,var(--ihg-dark),#145c3c);color:#fff;padding:18px 24px;display:flex;justify-content:space-between;align-items:center;}
header h1{margin:0;font-size:20px;display:flex;align-items:center;gap:10px;}
header nav{display:flex;gap:16px;align-items:center;}
header nav a{color:#fff;text-decoration:none;opacity:0.9;font-size:14px;display:flex;align-items:center;gap:6px;}
header nav a:hover{opacity:1;}
.container{max-width:1400px;margin:0 auto;padding:24px;}
.page-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:24px;}
.page-header h2{margin:0;font-size:24px;color:var(--ihg-dark);}
.card{background:var(--card-bg);border-radius:12px;box-shadow:0 4px 12px rgba(0,0,0,.04);overflow:hidden;}
.btn{padding:10px 18px;border:none;border-radius:8px;font-size:14px;font-weight:600;cursor:pointer;display:inline-flex;align-items:center;gap:8px;transition:all 0.2s;}
.btn-primary{background:var(--ihg-green);color:#fff;}
.btn-primary:hover{background:#0d7a30;}
.btn-secondary{background:#6c757d;color:#fff;}
.btn-danger{background:var(--danger);color:#fff;}
.btn-sm{padding:6px 12px;font-size:12px;}
table{width:100%;border-collapse:collapse;}
th,td{padding:14px 16px;text-align:left;border-bottom:1px solid #eee;}
th{background:#f8f9fa;font-weight:600;color:#555;font-size:13px;}
td{font-size:14px;}
tr:hover{background:#f8f9fa;}
.badge{display:inline-block;padding:4px 10px;border-radius:20px;font-size:11px;font-weight:600;}
.badge-admin{background:#dc3545;color:#fff;}
.badge-supervisor{background:#17a2b8;color:#fff;}
.badge-camarista{background:#28a745;color:#fff;}
.badge-recepcion{background:#ffc107;color:#333;}
.badge-activo{background:#d4edda;color:#155724;}
.badge-inactivo{background:#f8d7da;color:#721c24;}
.modal-overlay{display:none;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.5);z-index:1000;align-items:center;justify-content:center;}
.modal-overlay.active{display:flex;}
.modal{background:#fff;border-radius:16px;width:100%;max-width:500px;max-height:90vh;overflow-y:auto;margin:20px;}
.modal-header{padding:20px;border-bottom:1px solid #eee;display:flex;justify-content:space-between;align-items:center;}
.modal-header h3{margin:0;font-size:18px;}
.modal-body{padding:20px;}
.modal-footer{padding:16px 20px;border-top:1px solid #eee;display:flex;justify-content:flex-end;gap:10px;}
.form-group{margin-bottom:16px;}
.form-group label{display:block;font-size:13px;font-weight:600;margin-bottom:6px;}
.form-group input,.form-group select{width:100%;padding:10px 12px;border:1px solid #ddd;border-radius:8px;font-size:14px;}
.form-group input:focus,.form-group select:focus{outline:none;border-color:var(--ihg-green);}
.form-row{display:grid;grid-template-columns:1fr 1fr;gap:16px;}
.close-btn{background:none;border:none;font-size:24px;cursor:pointer;color:#999;}
.toast{position:fixed;bottom:20px;right:20px;padding:16px 24px;border-radius:8px;color:#fff;font-weight:600;z-index:2000;animation:slideIn 0.3s ease;}
.toast.success{background:var(--success);}
.toast.error{background:var(--danger);}
@keyframes slideIn{from{transform:translateX(100%);opacity:0;}to{transform:translateX(0);opacity:1;}}
.user-info{display:flex;align-items:center;gap:12px;}
.user-avatar{width:40px;height:40px;border-radius:50%;background:var(--ihg-green);color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700;}
.empty-state{text-align:center;padding:60px;color:var(--muted);}

/* Dark Mode */
body.dark{background:#0f171a;color:#e0e0e0;}
body.dark header{background:linear-gradient(90deg,#062815,#0b432b);}
body.dark .card,.dark .modal{background:#122423;box-shadow:0 4px 16px rgba(0,0,0,0.2);}
body.dark .page-header h2{color:#fff;}
body.dark table th{background:#1a2f2d;color:#aaa;}
body.dark table td{border-color:#2a3f3d;color:#ddd;}
body.dark tr:hover{background:#1a2f2d;}
body.dark .form-group label{color:#ccc;}
body.dark .form-group input,.dark .form-group select{background:#1a2f2d;border-color:#2a3f3d;color:#fff;}
body.dark .modal-header,.dark .modal-footer{border-color:#2a3f3d;}
body.dark .modal-header h3{color:#fff;}
body.dark .modal-overlay{background:rgba(0,0,0,0.7);}
body.dark .close-btn{color:#aaa;}
</style>
</head>
<body>

<header>
<h1><i class="fa-solid fa-shield-halved"></i> Panel de Administraci&oacute;n</h1>
<nav>
<a href="../index.php"><i class="fa-solid fa-home"></i> Dashboard</a>
<a href="../assignments.php"><i class="fa-solid fa-calendar-check"></i> Asignaciones</a>
<a href="../reportes.php"><i class="fa-solid fa-chart-line"></i> Reportes</a>
<a href="configuracion.php"><i class="fa-solid fa-cog"></i> Configuraci&oacute;n</a>
<a href="#" id="darkToggle"><i class="fa-solid fa-moon"></i></a>
<a href="../api/logout.php"><i class="fa-solid fa-sign-out-alt"></i> Salir</a>
</nav>
</header>

<div class="container">
<div class="page-header">
<h2><i class="fa-solid fa-users"></i> Gesti&oacute;n de Usuarios</h2>
<button class="btn btn-primary" onclick="openModal('userModal', 'new')">
<i class="fa-solid fa-user-plus"></i> Nuevo Usuario
</button>
</div>

<div class="card">
<table>
<thead>
<tr>
<th>Usuario</th>
<th>Email</th>
<th>Rol</th>
<th>Hotel</th>
<th>Estado</th>
<th>&Uacute;ltimo Acceso</th>
<th>Acciones</th>
</tr>
</thead>
<tbody>
<?php if (empty($usuarios)): ?>
<tr><td colspan="7" class="empty-state">No hay usuarios registrados</td></tr>
<?php else: ?>
<?php foreach ($usuarios as $u): ?>
<tr>
<td>
<div class="user-info">
<div class="user-avatar"><?php echo strtoupper(substr($u['nombre'], 0, 1) . substr($u['apellido'], 0, 1)); ?></div>
<div>
<strong><?php echo htmlspecialchars($u['nombre'] . ' ' . $u['apellido']); ?></strong>
<br><small style="color:#999;">@<?php echo htmlspecialchars($u['username']); ?></small>
</div>
</div>
</td>
<td><?php echo htmlspecialchars($u['email'] ?: '-'); ?></td>
<td><span class="badge badge-<?php echo $u['rol_nombre']; ?>"><?php echo ucfirst($u['rol_nombre']); ?></span></td>
<td><?php echo htmlspecialchars($u['hotel_nombre'] ?: 'Todos'); ?></td>
<td><span class="badge badge-<?php echo $u['activo'] ? 'activo' : 'inactivo'; ?>"><?php echo $u['activo'] ? 'Activo' : 'Inactivo'; ?></span></td>
<td><?php echo $u['ultimo_acceso'] ? date('d/m/Y H:i', strtotime($u['ultimo_acceso'])) : 'Nunca'; ?></td>
<td>
<button class="btn btn-secondary btn-sm" onclick='editUser(<?php echo json_encode($u); ?>)'>
<i class="fa-solid fa-edit"></i>
</button>
<?php if ($u['id'] != $auth->getUser()['id']): ?>
<button class="btn btn-danger btn-sm" onclick="deleteUser(<?php echo $u['id']; ?>, '<?php echo htmlspecialchars($u['username']); ?>')">
<i class="fa-solid fa-trash"></i>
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
<div class="modal-overlay" id="userModal">
<div class="modal">
<div class="modal-header">
<h3 id="modalTitle">Nuevo Usuario</h3>
<button class="close-btn" onclick="closeModal('userModal')">&times;</button>
</div>
<div class="modal-body">
<form id="userForm">
<input type="hidden" id="userId" value="0">

<div class="form-row">
<div class="form-group">
<label>Nombre *</label>
<input type="text" id="userNombre" required>
</div>
<div class="form-group">
<label>Apellido *</label>
<input type="text" id="userApellido" required>
</div>
</div>

<div class="form-row">
<div class="form-group">
<label>Usuario *</label>
<input type="text" id="userUsername" required>
</div>
<div class="form-group">
<label>Email</label>
<input type="email" id="userEmail">
</div>
</div>

<div class="form-group" id="passwordGroup">
<label>Contrase&ntilde;a *</label>
<input type="password" id="userPassword">
<small style="color:#666;font-size:11px;">Dejar vac&iacute;o para mantener la actual (al editar)</small>
</div>

<div class="form-row">
<div class="form-group">
<label>Rol *</label>
<select id="userRol" required>
<?php foreach ($roles as $rol): ?>
<option value="<?php echo $rol['id']; ?>"><?php echo ucfirst($rol['nombre']); ?></option>
<?php endforeach; ?>
</select>
</div>
<div class="form-group">
<label>Hotel</label>
<select id="userHotel">
<option value="">Todos los hoteles</option>
<?php foreach ($hoteles as $hotel): ?>
<option value="<?php echo $hotel['id']; ?>"><?php echo htmlspecialchars($hotel['nombre']); ?></option>
<?php endforeach; ?>
</select>
</div>
</div>

<div class="form-group">
<label>
<input type="checkbox" id="userActivo" checked> Usuario activo
</label>
</div>
</form>
</div>
<div class="modal-footer">
<button class="btn btn-secondary" onclick="closeModal('userModal')">Cancelar</button>
<button class="btn btn-primary" onclick="saveUser()">
<i class="fa-solid fa-save"></i> Guardar
</button>
</div>
</div>
</div>

<script>
function openModal(id, mode) {
    if (mode === 'new') {
        document.getElementById('modalTitle').textContent = 'Nuevo Usuario';
        document.getElementById('userId').value = '0';
        document.getElementById('userForm').reset();
        document.getElementById('userActivo').checked = true;
    }
    document.getElementById(id).classList.add('active');
}

function closeModal(id) {
    document.getElementById(id).classList.remove('active');
}

function editUser(user) {
    document.getElementById('modalTitle').textContent = 'Editar Usuario';
    document.getElementById('userId').value = user.id;
    document.getElementById('userNombre').value = user.nombre;
    document.getElementById('userApellido').value = user.apellido;
    document.getElementById('userUsername').value = user.username;
    document.getElementById('userEmail').value = user.email || '';
    document.getElementById('userPassword').value = '';
    document.getElementById('userRol').value = user.rol_id;
    document.getElementById('userHotel').value = user.hotel_id || '';
    document.getElementById('userActivo').checked = user.activo == 1;
    openModal('userModal');
}

function saveUser() {
    const data = {
        id: document.getElementById('userId').value,
        nombre: document.getElementById('userNombre').value.trim(),
        apellido: document.getElementById('userApellido').value.trim(),
        username: document.getElementById('userUsername').value.trim(),
        email: document.getElementById('userEmail').value.trim(),
        password: document.getElementById('userPassword').value,
        rol_id: document.getElementById('userRol').value,
        hotel_id: document.getElementById('userHotel').value || null,
        activo: document.getElementById('userActivo').checked ? 1 : 0
    };
    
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
            setTimeout(() => location.reload(), 1000);
        } else {
            showToast(result.error || 'Error al guardar', 'error');
        }
    })
    .catch(err => showToast('Error de conexión', 'error'));
}

function deleteUser(id, username) {
    if (!confirm('¿Eliminar el usuario "' + username + '"? Esta acción no se puede deshacer.')) return;
    
    fetch('../api/admin/usuarios.php?id=' + id, {method: 'DELETE'})
        .then(r => r.json())
        .then(result => {
            if (result.success) {
                showToast('Usuario eliminado', 'success');
                setTimeout(() => location.reload(), 1000);
            } else {
                showToast(result.error || 'Error al eliminar', 'error');
            }
        });
}

function showToast(msg, type) {
    const toast = document.createElement('div');
    toast.className = 'toast ' + type;
    toast.textContent = msg;
    document.body.appendChild(toast);
    setTimeout(() => toast.remove(), 3000);
}

// Cerrar modal al hacer clic fuera
document.querySelectorAll('.modal-overlay').forEach(m => {
    m.addEventListener('click', e => { if (e.target === m) closeModal(m.id); });
});

// Dark Mode Toggle
const darkBtn = document.getElementById('darkToggle');
function updateDarkIcon() {
    darkBtn.querySelector('i').className = document.body.classList.contains('dark') ? 'fa-solid fa-sun' : 'fa-solid fa-moon';
}
if (localStorage.getItem('dark') === '1') {
    document.body.classList.add('dark');
    updateDarkIcon();
}
darkBtn.addEventListener('click', function(e) {
    e.preventDefault();
    document.body.classList.toggle('dark');
    localStorage.setItem('dark', document.body.classList.contains('dark') ? '1' : '0');
    updateDarkIcon();
});
</script>
</body>
</html>