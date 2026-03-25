<?php
/**
 * includes/pwa-nav.php
 * Navegación moderna con control de permisos por rol
 * Centralizado para todos los archivos raíz
 * 
 * Uso: <?php include __DIR__ . '/includes/pwa-nav.php'; ?>
 * 
 * Requiere que $auth esté definido antes de incluir este archivo
 */

// Verificar que Auth esté disponible
if (!isset($auth)) {
    $auth = Auth::getInstance();
}

$navUser = $auth->getUser();
$navIsAdmin = $auth->isAdmin();
$navIsSupervisor = $auth->isSupervisor();
$navIsCamarista = $auth->isCamarista();
$navIsMantenimiento = $auth->isMantenimiento();
// Obtener nombre del sistema
$navSistemaNombre = 'Aureo';
if (class_exists('Config')) {
    $navConfig = Config::getInstance();
    $navSistemaNombre = $navConfig->get('sistema_nombre', 'Aureo');
}

// Página actual para marcar como activa
// Si no está definida $currentPage, detectar automáticamente del nombre del archivo
if (!isset($currentPage)) {
    $scriptName = basename($_SERVER['SCRIPT_FILENAME'], '.php');
    $currentPageMap = array(
        'index' => 'dashboard',
        'assignments' => 'assignments',
        'inspecciones' => 'inspecciones',
        'chats' => 'chats',
        'mis_tareas' => 'mis_tareas',
        'mis_tickets' => 'mis_tickets',
        'auditoria' => 'auditoria',
        'reportes_centro' => 'reportes',
        'attendants' => 'attendants',
        'maintenance' => 'mantenimiento',
        'admin' => 'admin'
    );
    $navCurrentPage = isset($currentPageMap[$scriptName]) ? $currentPageMap[$scriptName] : '';
} else {
    $navCurrentPage = $currentPage;
}
?>
<!-- NAVBAR PWA -->
<nav class="main-navbar">
    <div class="navbar-brand">
        <img src="assets/aureo.png?v=<?php echo time(); ?>" alt="Logo" class="navbar-logo">
        <span><?php echo htmlspecialchars($navSistemaNombre); ?></span>
    </div>

    <div class="navbar-menu">
        <?php if ($navIsCamarista or $navIsMantenimiento && !$navIsSupervisor): ?>
            <!-- MENÚ CAMARISTA: Solo acceso a sus tareas -->
            <a href="mis_tareas.php" class="<?php echo $navCurrentPage === 'mis_tareas' ? 'active' : ''; ?>">
                <i class="fas fa-tasks"></i> Mis Tareas
            </a>
        <?php else: ?>
            <!-- MENÚ SUPERVISOR/ADMIN -->
            <a href="index.php" class="<?php echo $navCurrentPage === 'dashboard' ? 'active' : ''; ?>">
                <i class="fas fa-th-large"></i> Dashboard
            </a>
            <a href="assignments.php" class="<?php echo $navCurrentPage === 'assignments' ? 'active' : ''; ?>">
                <i class="fas fa-clipboard-list"></i> Asignaciones
            </a>
            <a href="inspecciones.php" class="<?php echo $navCurrentPage === 'inspecciones' ? 'active' : ''; ?>">
                <i class="fas fa-clipboard-check"></i> Inspecciones
            </a>
            <a href="attendants.php" class="<?php echo $navCurrentPage === 'attendants' ? 'active' : ''; ?>">
                <i class="fas fa-user-tie"></i> Camaristas
            </a>
            <a href="maintenance.php" class="<?php echo $navCurrentPage === 'mantenimiento' ? 'active' : ''; ?>">
                <i class="fas fa-wrench"></i> Mantenimiento
            </a>
            <a href="reportes_centro.php" class="<?php echo $navCurrentPage === 'reportes' ? 'active' : ''; ?>">
                <i class="fas fa-chart-bar"></i> Reportes
            </a>
            <a href="chats.php" class="<?php echo $navCurrentPage === 'chats' ? 'active' : ''; ?> nav-link-with-badge" id="navChatsLink">
                <i class="fas fa-comments"></i> Mensajes
                <span class="nav-badge" id="chatNotificationBadge" style="display: none;">0</span>
            </a>
        <?php endif; ?>
        
        <?php if ($navIsAdmin | $navIsSupervisor): ?>
            <!-- MENÚ ADMIN EXTRA -->
            <a href="admin/" class="<?php echo $navCurrentPage === 'admin' ? 'active' : ''; ?>">
                <i class="fas fa-cog"></i> Admin
            </a>
        <?php endif; ?>
    </div>

    <div class="navbar-user">
        <div class="user-info">
            <div class="user-avatar"><?php echo strtoupper(substr($navUser['nombre'], 0, 1)); ?></div>
            <span class="user-name"><?php echo htmlspecialchars($navUser['nombre']); ?></span>
            <span class="user-role"><?php echo htmlspecialchars($navUser['rol_nombre']); ?></span>
        </div>
        <a href="chats.php" class="btn-icon btn-notifications" id="btnNotifications" title="Notificaciones">
            <i class="fas fa-bell"></i>
            <span class="notification-badge" id="notificationBadge" style="display: none;">0</span>
        </a>
        <button class="btn-icon" id="darkToggle" title="Modo oscuro">
            <i class="fas fa-moon"></i>
        </button>
        <a href="api/logout.php" class="btn-icon" title="Cerrar sesión">
            <i class="fas fa-sign-out-alt"></i>
        </a>
    </div>
</nav>

<!-- MENÚ MÓVIL (Bottom Navigation para camaristas y mantenimiento) -->
<?php if (($navIsCamarista || $navIsMantenimiento) && !$navIsSupervisor): ?>
<nav class="bottom-nav">
    <?php if ($navIsCamarista): ?>
    <a href="mis_tareas.php" class="<?php echo $navCurrentPage === 'mis_tareas' ? 'active' : ''; ?>">
        <i class="fas fa-tasks"></i>
        <span>Tareas</span>
    </a>
    <?php endif; ?>
    <?php if ($navIsMantenimiento): ?>
    <a href="mis_tickets.php" class="<?php echo $navCurrentPage === 'mis_tickets' ? 'active' : ''; ?>">
        <i class="fas fa-tools"></i>
        <span>Tickets</span>
    </a>
    <?php endif; ?>

    <a href="api/logout.php">
        <i class="fas fa-sign-out-alt"></i>
        <span>Salir</span>
    </a>
</nav>
<?php endif; ?>

<!-- MENÚ MÓVIL (Bottom Navigation para supervisor/admin) -->
<?php if ($navIsSupervisor || $navIsAdmin): ?>
<nav class="bottom-nav">
    <a href="index.php" class="<?php echo $navCurrentPage === 'dashboard' ? 'active' : ''; ?>">
        <i class="fas fa-th-large"></i>
        <span>Dashboard</span>
    </a>
    <a href="assignments.php" class="<?php echo $navCurrentPage === 'assignments' ? 'active' : ''; ?>">
        <i class="fas fa-clipboard-list"></i>
        <span>Asignar</span>
    </a>
    <a href="inspecciones.php" class="<?php echo $navCurrentPage === 'inspecciones' ? 'active' : ''; ?>">
        <i class="fas fa-clipboard-check"></i>
        <span>Inspección</span>
    </a>
    <a href="chats.php" class="<?php echo $navCurrentPage === 'chats' ? 'active' : ''; ?>">
        <i class="fas fa-comments"></i>
        <span>Mensajes</span>
    </a>
    <a href="maintenance.php" class="<?php echo $navCurrentPage === 'mantenimiento' ? 'active' : ''; ?>">
        <i class="fas fa-wrench"></i>
        <span>Manten.</span>
    </a>
    <?php if ($navIsAdmin): ?>
    <a href="admin/" class="<?php echo $navCurrentPage === 'admin' ? 'active' : ''; ?>">
        <i class="fas fa-cog"></i>
        <span>Admin</span>
    </a>
    <?php else: ?>
    <a href="reportes_centro.php" class="<?php echo $navCurrentPage === 'reportes' ? 'active' : ''; ?>">
        <i class="fas fa-chart-bar"></i>
        <span>Reportes</span>
    </a>
    <?php endif; ?>
</nav>
<?php endif; ?>

<style>
<!-- Navbar styles moved to assets/css/navbar.css -->
body.dark .bottom-nav {
    background: var(--card-bg, #1e1e1e);
    border-top-color: var(--border, #333);
}

body.dark .bottom-nav a {
    color: var(--text-muted, #9e9e9e);
}

body.dark .bottom-nav a.active {
    color: #7986cb;
    background: rgba(121, 134, 203, 0.15);
}

/* =========================================
   NOTIFICATION BADGES
   ========================================= */
.nav-link-with-badge {
    position: relative;
}

.nav-badge {
    position: absolute;
    top: 2px;
    right: 6px;
    background: #ef5350;
    color: white;
    border-radius: 50%;
    width: 20px;
    height: 20px;
    font-size: 11px;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 2px 4px rgba(0,0,0,0.2);
    animation: badgePulse 2s infinite;
}

@keyframes badgePulse {
    0%, 100% { transform: scale(1); }
    50% { transform: scale(1.1); }
}

body.dark .nav-badge {
    background: #ef5350;
    color: white;
}

/* =========================================
   PUSH NOTIFICATIONS BUTTON
   ========================================= */
.btn-notifications {
    position: relative;
}

.btn-notifications .notification-dot {
    position: absolute;
    top: 6px;
    right: 6px;
    width: 10px;
    height: 10px;
    border-radius: 50%;
    background: #ef5350;
    border: 2px solid rgba(255,255,255,0.3);
    display: none;
}

.btn-notifications.subscribed .notification-dot {
    background: #4caf50;
    display: block;
}

.btn-notifications.pending .notification-dot {
    background: #ff9800;
    display: block;
    animation: dotPulse 1.5s infinite;
}

@keyframes dotPulse {
    0%, 100% { opacity: 1; transform: scale(1); }
    50% { opacity: 0.5; transform: scale(0.8); }
}
</style>

<script>
// Dark Mode Toggle
document.addEventListener('DOMContentLoaded', function() {
    const darkToggle = document.getElementById('darkToggle');
    if (!darkToggle) return;
    
    // Verificar estado guardado
    if (localStorage.getItem('dark') === '1') {
        document.body.classList.add('dark');
        darkToggle.querySelector('i').className = 'fas fa-sun';
    }
    
    darkToggle.addEventListener('click', function(e) {
        e.preventDefault();
        document.body.classList.toggle('dark');
        const isDark = document.body.classList.contains('dark');
        localStorage.setItem('dark', isDark ? '1' : '0');
        this.querySelector('i').className = isDark ? 'fas fa-sun' : 'fas fa-moon';
    });
});

// Notification Badge Polling
function actualizarBadgeNotificaciones() {
    fetch('api/chat/notificaciones-no-leidas.php')
        .then(response => {
            if (!response.ok) return null;
            return response.json();
        })
        .then(data => {
            if (!data || !data.success) {
                // Ocultar badges si hay error
                const badgeDesktop = document.getElementById('chatNotificationBadge');
                if (badgeDesktop) badgeDesktop.style.display = 'none';
                return;
            }
            
            if (data.count > 0) {
                // Badge Desktop
                const badgeDesktop = document.getElementById('chatNotificationBadge');
                if (badgeDesktop) {
                    badgeDesktop.textContent = data.count > 99 ? '99+' : data.count;
                    badgeDesktop.style.display = 'block';
                }
            } else {
                // Ocultar badges si no hay notificaciones
                const badgeDesktop = document.getElementById('chatNotificationBadge');
                if (badgeDesktop) badgeDesktop.style.display = 'none';
            }
        })
        .catch(error => {
            // Silenciosamente ignorar errores de conexión
        });
}

// Actualizar badges cada 3 segundos
document.addEventListener('DOMContentLoaded', function() {
    // Llamada inicial
    actualizarBadgeNotificaciones();
    
    // Polling cada 3 segundos
    setInterval(actualizarBadgeNotificaciones, 3000);
});

</script>
