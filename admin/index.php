<?php
/**
 * admin/index.php - Panel de Administración con Sistema de Módulos
 * Carga dinámica de módulos vía AJAX
 * MODIFICADO: Agregado módulo 'attendants' (Camaristas)
 */

require_once __DIR__ . '/../includes/Auth.php';
require_once __DIR__ . '/../includes/Database.php';
require_once __DIR__ . '/../includes/Config.php';

$auth = Auth::getInstance();
$auth->requireAuth('../login.php');

// Solo administradores

// Solo administradores y supervisores pueden acceder
if (!$auth->isAdmin() && !$auth->isSupervisor()) {
    header('Location: ../index.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();
$config = Config::getInstance();
$user = $auth->getUser();

// ========== ESTADÍSTICAS PARA EL SIDEBAR ==========
try {
    // Usuarios
    $usersStats = $db->fetchOne("
        SELECT 
            COUNT(*) as total,
            SUM(activo = 1) as activos
        FROM usuarios
    ");
    
    // Hoteles
    $hotelesStats = $db->fetchOne("
        SELECT 
            COUNT(*) as total,
            SUM(activo = 1) as activos
        FROM hoteles
    ");
    
    // Canales OPERA
    $operaStats = $db->fetchOne("
        SELECT 
            COUNT(*) as total,
            SUM(activo = 1) as activos
        FROM canales_opera
    ");
    
    // Códigos mantenimiento
    $codigosStats = $db->fetchOne("
        SELECT COUNT(*) as total FROM codigos_mantenimiento WHERE activo = 1
    ");
    
    // Problemas de calidad
    $problemasStats = $db->fetchOne("
        SELECT COUNT(*) as total FROM problemas_calidad WHERE activo = 1
    ");
    
    // Camaristas activas
    $camaristasStats = $db->fetchOne("
        SELECT COUNT(*) as total FROM camaristas WHERE activo = 1
    ");
    
    // Asignaciones de hoy
    $asignacionesHoy = $db->fetchOne("
        SELECT 
            COUNT(*) as total,
            SUM(estado = 'completada') as completadas,
            SUM(estado = 'pendiente') as pendientes
        FROM asignaciones 
        WHERE fecha = CURDATE()
    ");
    
} catch (Exception $e) {
    $usersStats = ['total' => 0, 'activos' => 0];
    $hotelesStats = ['total' => 0, 'activos' => 0];
    $operaStats = ['total' => 0, 'activos' => 0];
    $codigosStats = ['total' => 0];
    $problemasStats = ['total' => 0];
    $camaristasStats = ['total' => 0];
    $asignacionesHoy = ['total' => 0, 'completadas' => 0, 'pendientes' => 0];
}


// Definir módulos permitidos según rol
if ($auth->isAdmin()) {
    $validModules = ['dashboard', 'usuarios', 'attendants', 'hoteles', 'opera', 'configuracion', 'puntajes', 'task_codes', 'mantenimiento', 'problemas_calidad'];
} elseif ($auth->isSupervisor()) {
    $validModules = ['dashboard', 'usuarios', 'task_codes', 'mantenimiento', 'problemas_calidad'];
}
$module = isset($_GET['module']) ? $_GET['module'] : 'dashboard';
if (!in_array($module, $validModules)) {
    $module = 'dashboard';
}

$sistemaNombre = $config->get('sistema_nombre', 'Aureo');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de Administración - <?php echo htmlspecialchars($sistemaNombre); ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="../assets/css/mobile-responsive.css">
</head>
<body class="admin-body">
    
    <!-- NAVBAR PRINCIPAL -->
    <nav class="admin-navbar">
        <div class="admin-brand">
            <i class="fas fa-shield-alt"></i>
            <h1>Panel de Administración</h1>
        </div>
        
        <div class="admin-actions">
            <div class="nav-links">
                <a href="../index.php" class="nav-link">
                    <i class="fas fa-home"></i> Dashboard Principal
                </a>
                <a href="index.php" class="nav-link active">
                    <i class="fas fa-cogs"></i> Administración
                </a>
                <a href="#" class="nav-link" id="darkToggle" title="Modo oscuro">
                    <i class="fas fa-moon"></i>
                </a>
            </div>
            
            <div class="admin-user">
                <div class="user-avatar">
                    <?php echo strtoupper(substr($user['nombre'] ?? 'A', 0, 1)); ?>
                </div>
                <div class="user-info">
                    <div class="user-name"><?php echo htmlspecialchars($user['nombre'] . ' ' . $user['apellido']); ?></div>
                    <div class="user-role"><?php echo htmlspecialchars(ucfirst($user['rol_nombre'] ?? 'Administrador')); ?></div>
                </div>
            </div>
        </div>
    </nav>
    
    <!-- LOADING OVERLAY -->
    <div class="admin-loading-overlay" id="loadingOverlay">
        <div class="admin-spinner"></div>
        <div style="color: var(--admin-primary); font-weight: 600;">Cargando módulo...</div>
    </div>
    
    <!-- CONTENEDOR PRINCIPAL -->
    <div class="admin-container">
        
        <!-- SIDEBAR -->
        <div class="admin-sidebar">
            <?php if ($auth->isAdmin()): ?>
                <!-- Sidebar completo para administradores -->
                <div class="sidebar-section">
                    <h3>General</h3>
                    <ul class="sidebar-menu">
                        <li class="sidebar-item">
                            <a href="index.php?module=dashboard" class="sidebar-link <?php echo $module == 'dashboard' ? 'active' : ''; ?>" onclick="loadModule('dashboard'); return false;">
                                <i class="fas fa-tachometer-alt"></i>
                                Dashboard
                                <span class="sidebar-badge">🏠</span>
                            </a>
                        </li>
                        <li class="sidebar-item">
                            <a href="../index.php" class="sidebar-link">
                                <i class="fas fa-door-open"></i>
                                Ir a Habitaciones
                                <span class="sidebar-badge">→</span>
                            </a>
                        </li>
                    </ul>
                </div>

                <div class="sidebar-section">
                    <h3>Usuarios</h3>
                    <ul class="sidebar-menu">
                        <li class="sidebar-item">
                            <a href="index.php?module=usuarios" class="sidebar-link <?php echo $module == 'usuarios' ? 'active' : ''; ?>" onclick="loadModule('usuarios'); return false;">
                                <i class="fas fa-users-cog"></i>
                                Gestión de Usuarios
                                <span class="sidebar-badge"><?php echo $usersStats['total'] ?? 0; ?></span>
                            </a>
                        </li>
                        <li class="sidebar-item">
                            <a href="index.php?module=attendants" class="sidebar-link <?php echo $module == 'attendants' ? 'active' : ''; ?>" onclick="loadModule('attendants'); return false;">
                                <i class="fas fa-user-tag"></i>
                                Camaristas
                                <span class="sidebar-badge"><?php echo $camaristasStats['total'] ?? 0; ?></span>
                            </a>
                        </li>
                    </ul>
                </div>

                <div class="sidebar-section">
                    <h3>Hoteles & OPERA</h3>
                    <ul class="sidebar-menu">
                        <li class="sidebar-item">
                            <a href="index.php?module=hoteles" class="sidebar-link <?php echo $module == 'hoteles' ? 'active' : ''; ?>" onclick="loadModule('hoteles'); return false;">
                                <i class="fas fa-hotel"></i>
                                Hoteles
                                <span class="sidebar-badge"><?php echo $hotelesStats['activos'] ?? 0; ?></span>
                            </a>
                        </li>
                        <li class="sidebar-item">
                            <a href="index.php?module=opera" class="sidebar-link <?php echo $module == 'opera' ? 'active' : ''; ?>" onclick="loadModule('opera'); return false;">
                                <i class="fas fa-plug"></i>
                                Conexiones OPERA
                                <span class="sidebar-badge"><?php echo $operaStats['activos'] ?? 0; ?>/<?php echo $operaStats['total'] ?? 0; ?></span>
                            </a>
                        </li>
                    </ul>
                </div>

                <div class="sidebar-section">
                    <h3>Configuración</h3>
                    <ul class="sidebar-menu">
                        <li class="sidebar-item">
                            <a href="index.php?module=configuracion" class="sidebar-link <?php echo $module == 'configuracion' ? 'active' : ''; ?>" onclick="loadModule('configuracion'); return false;">
                                <i class="fas fa-sliders-h"></i>
                                Configuración General
                            </a>
                        </li>
                        <li class="sidebar-item">
                            <a href="index.php?module=puntajes" class="sidebar-link <?php echo $module == 'puntajes' ? 'active' : ''; ?>" onclick="loadModule('puntajes'); return false;">
                                <i class="fas fa-coins"></i>
                                Puntajes de Limpieza
                                <span class="sidebar-badge">⭐</span>
                            </a>
                        </li>
                        <li class="sidebar-item">
                            <a href="index.php?module=task_codes" class="sidebar-link <?php echo $module == 'task_codes' ? 'active' : ''; ?>" onclick="loadModule('task_codes'); return false;">
                                <i class="fas fa-tag"></i>
                                Task Codes
                                <span class="sidebar-badge">🏷️</span>
                            </a>
                        </li>
                        <li class="sidebar-item">
                            <a href="vapid-config.php" class="sidebar-link" target="_blank">
                                <i class="fas fa-key"></i>
                                VAPID Keys (Push)
                                <span class="sidebar-badge">⚙️</span>
                            </a>
                        </li>
                        <li class="sidebar-item">
                            <a href="index.php?module=mantenimiento" class="sidebar-link <?php echo $module == 'mantenimiento' ? 'active' : ''; ?>" onclick="loadModule('mantenimiento'); return false;">
                                <i class="fas fa-tools"></i>
                                Códigos Mantenimiento
                                <span class="sidebar-badge"><?php echo $codigosStats['total'] ?? 0; ?></span>
                            </a>
                        </li>
                        <li class="sidebar-item">
                            <a href="index.php?module=problemas_calidad" class="sidebar-link <?php echo $module == 'problemas_calidad' ? 'active' : ''; ?>" onclick="loadModule('problemas_calidad'); return false;">
                                <i class="fas fa-exclamation-circle"></i>
                                Problemas de Calidad
                                <span class="sidebar-badge"><?php echo $problemasStats['total'] ?? 0; ?></span>
                            </a>
                        </li>
                    </ul>
                </div>

                <div class="sidebar-section">
                    <h3>Sesión</h3>
                    <ul class="sidebar-menu">
                        <li class="sidebar-item">
                            <a href="../api/logout.php" class="sidebar-link" style="color: #e74c3c;">
                                <i class="fas fa-sign-out-alt"></i>
                                Cerrar Sesión
                            </a>
                        </li>
                    </ul>
                </div>
            <?php else: ?>
                <!-- Sidebar limitado para supervisores -->
                <div class="sidebar-section">
                    <h3>General</h3>
                    <ul class="sidebar-menu">
                        <li class="sidebar-item">
                            <a href="index.php?module=dashboard" class="sidebar-link <?php echo $module == 'dashboard' ? 'active' : ''; ?>" onclick="loadModule('dashboard'); return false;">
                                <i class="fas fa-tachometer-alt"></i>
                                Dashboard
                                <span class="sidebar-badge">🏠</span>
                            </a>
                        </li>
                        <li class="sidebar-item">
                            <a href="../index.php" class="sidebar-link">
                                <i class="fas fa-door-open"></i>
                                Ir a Habitaciones
                                <span class="sidebar-badge">→</span>
                            </a>
                        </li>
                    </ul>
                </div>

                <div class="sidebar-section">
                    <h3>Usuarios</h3>
                    <ul class="sidebar-menu">
                        <li class="sidebar-item">
                            <a href="index.php?module=usuarios" class="sidebar-link <?php echo $module == 'usuarios' ? 'active' : ''; ?>" onclick="loadModule('usuarios'); return false;">
                                <i class="fas fa-users-cog"></i>
                                Gestión de Usuarios
                                <span class="sidebar-badge"><?php echo $usersStats['total'] ?? 0; ?></span>
                            </a>
                        </li>
                    </ul>
                </div>

                <div class="sidebar-section">
                    <h3>Limpieza</h3>
                    <ul class="sidebar-menu">
                        <li class="sidebar-item">
                            <a href="index.php?module=task_codes" class="sidebar-link <?php echo $module == 'task_codes' ? 'active' : ''; ?>" onclick="loadModule('task_codes'); return false;">
                                <i class="fas fa-tag"></i>
                                Task Codes
                                <span class="sidebar-badge">🏷️</span>
                            </a>
                        </li>
                    </ul>
                </div>

                <div class="sidebar-section">
                    <h3>Mantenimiento</h3>
                    <ul class="sidebar-menu">
                        <li class="sidebar-item">
                            <a href="index.php?module=mantenimiento" class="sidebar-link <?php echo $module == 'mantenimiento' ? 'active' : ''; ?>" onclick="loadModule('mantenimiento'); return false;">
                                <i class="fas fa-tools"></i>
                                Códigos Mantenimiento
                                <span class="sidebar-badge"><?php echo $codigosStats['total'] ?? 0; ?></span>
                            </a>
                        </li>
                        <li class="sidebar-item">
                            <a href="index.php?module=problemas_calidad" class="sidebar-link <?php echo $module == 'problemas_calidad' ? 'active' : ''; ?>" onclick="loadModule('problemas_calidad'); return false;">
                                <i class="fas fa-exclamation-circle"></i>
                                Problemas de Calidad
                                <span class="sidebar-badge"><?php echo $problemasStats['total'] ?? 0; ?></span>
                            </a>
                        </li>
                    </ul>
                </div>

                <div class="sidebar-section">
                    <h3>Sesión</h3>
                    <ul class="sidebar-menu">
                        <li class="sidebar-item">
                            <a href="../api/logout.php" class="sidebar-link" style="color: #e74c3c;">
                                <i class="fas fa-sign-out-alt"></i>
                                Cerrar Sesión
                            </a>
                        </li>
                    </ul>
                </div>
            <?php endif; ?>
        </div>
        
        <!-- CONTENIDO PRINCIPAL -->
        <div class="admin-main" id="admin-content">
            <?php
            // Cargar módulo inicial
            // Primero buscar directamente en /admin/, luego en modules/
            $modulePath = __DIR__ . '/' . $module . '.php';
            if (!file_exists($modulePath)) {
                $modulePath = __DIR__ . '/modules/' . $module . '.php';
            }
            
            if (file_exists($modulePath)) {
                include $modulePath;
            } else {
                include __DIR__ . '/modules/dashboard.php';
            }
            ?>
        </div>
    </div>
    
    <!-- JAVASCRIPT -->
    <script>
    // =============================================
    // CARGA DE MÓDULOS
    // =============================================
    async function loadModule(moduleName, params = '') {
        console.log('Cargando módulo:', moduleName);
        
        const loadingOverlay = document.getElementById('loadingOverlay');
        const contentArea = document.getElementById('admin-content');
        
        // Mostrar loading
        if (loadingOverlay) {
            loadingOverlay.classList.add('active');
        }
        
        // Actualizar URL
        const url = params ? `index.php?module=${moduleName}&${params}` : `index.php?module=${moduleName}`;
        history.pushState({ module: moduleName }, '', url);
        
        // Actualizar sidebar
        document.querySelectorAll('.sidebar-link').forEach(link => {
            const onclick = link.getAttribute('onclick');
            if (onclick && onclick.includes('loadModule')) {
                link.classList.remove('active');
                if (onclick.includes(`'${moduleName}'`)) {
                    link.classList.add('active');
                }
            }
        });
        
        try {
            // Módulos especiales que están en /admin/ directamente
            const specialModules = ['puntajes', 'task_codes', 'configuracion'];
            const modulePath = specialModules.includes(moduleName) ? 
                `${moduleName}.php${params ? '?' + params : ''}` :
                `modules/${moduleName}.php${params ? '?' + params : ''}`;
                
            const response = await fetch(modulePath, {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'text/html',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });
            
            if (!response.ok) {
                throw new Error(`Error HTTP: ${response.status}`);
            }
            
            const html = await response.text();
            
            // Insertar HTML sin scripts primero
            const tempDiv = document.createElement('div');
            tempDiv.innerHTML = html;
            
            // Extraer scripts
            const scripts = tempDiv.querySelectorAll('script');
            const scriptContents = [];
            scripts.forEach(script => {
                scriptContents.push(script.textContent);
                script.remove();
            });
            
            // Insertar HTML limpio
            contentArea.innerHTML = tempDiv.innerHTML;
            
            // Ejecutar scripts en el contexto global
            scriptContents.forEach(code => {
                try {
                    const scriptEl = document.createElement('script');
                    scriptEl.textContent = code;
                    document.body.appendChild(scriptEl);
                    document.body.removeChild(scriptEl);
                } catch (e) {
                    console.error('Error ejecutando script del módulo:', e);
                }
            });
            
        } catch (error) {
            console.error('Error cargando módulo:', error);
            contentArea.innerHTML = `
                <div class="admin-card">
                    <div class="admin-card-body" style="text-align: center; padding: 60px;">
                        <i class="fas fa-exclamation-triangle" style="font-size: 48px; color: #e74c3c; margin-bottom: 20px;"></i>
                        <h3 style="color: #e74c3c; margin-bottom: 10px;">Error al cargar el módulo</h3>
                        <p style="color: #666; margin-bottom: 20px;">${error.message}</p>
                        <button onclick="location.reload()" class="admin-btn admin-btn-primary">
                            <i class="fas fa-refresh"></i> Recargar página
                        </button>
                    </div>
                </div>`;
        } finally {
            if (loadingOverlay) {
                loadingOverlay.classList.remove('active');
            }
        }
    }
    
    // Manejar navegación del historial
    window.addEventListener('popstate', function(e) {
        const urlParams = new URLSearchParams(window.location.search);
        const module = urlParams.get('module') || 'dashboard';
        loadModule(module);
    });
    
    // =============================================
    // DARK MODE
    // =============================================
    const darkBtn = document.getElementById('darkToggle');
    
    function updateDarkIcon() {
        const icon = darkBtn.querySelector('i');
        icon.className = document.body.classList.contains('dark') ? 'fas fa-sun' : 'fas fa-moon';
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
    
    // =============================================
    // UTILIDADES GLOBALES
    // =============================================
    function showToast(msg, type = 'success') {
        const toast = document.createElement('div');
        toast.className = 'admin-toast ' + type;
        toast.textContent = msg;
        document.body.appendChild(toast);
        setTimeout(() => toast.remove(), 3500);
    }
    
    function openModal(id) {
        document.getElementById(id).classList.add('active');
    }
    
    function closeModal(id) {
        document.getElementById(id).classList.remove('active');
    }
    
    function escapeHtml(s) {
        if (s === null || s === undefined) return '';
        return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }
    
    // Cerrar modales con click fuera
    document.addEventListener('click', function(e) {
        if (e.target.classList.contains('admin-modal-overlay')) {
            e.target.classList.remove('active');
        }
    });
    
    // Cerrar modales con ESC
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('.admin-modal-overlay.active').forEach(m => m.classList.remove('active'));
        }
    });
    
    // =============================================
    // INICIALIZACIÓN
    // =============================================
    document.addEventListener('DOMContentLoaded', function() {
        console.log('✅ Panel de Administración cargado correctamente');
    });
    </script>
   
    
</body>
</html>