<?php
/**
 * admin/configuracion.php - Configuracion del sistema
 * REDISEÑO VISUAL: Sidebar + Navbar (sin cambios en lógica)
 */

require_once __DIR__ . '/../includes/Auth.php';
require_once __DIR__ . '/../includes/Database.php';

$auth = Auth::getInstance();
$auth->requireAuth('../login.php');

if (!$auth->isAdmin()) {
    header('Location: ../index.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();
$user = $auth->getUser();

// Obtener hoteles con sus canales
$hoteles = $db->fetchAll("SELECT * FROM hoteles ORDER BY nombre");
$canales = $db->fetchAll("SELECT * FROM canales_opera ORDER BY hotel_id, nombre_canal");

// Obtener configuraciones globales
$configs = $db->fetchAll("SELECT * FROM configuracion WHERE hotel_id IS NULL ORDER BY clave");

// Estadísticas para badges del sidebar
$totalHoteles = count($hoteles);
$totalCanales = count(array_filter($canales, function($c) { return $c['activo'] == 1; }));
$totalCodigos = $db->fetchColumn("SELECT COUNT(*) FROM codigos_mantenimiento WHERE activo = 1");

$pageTitle = 'Configuración';
$currentPage = 'admin';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle); ?> - Panel de Administración</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
    <link rel="stylesheet" href="../assets/css/admin.css">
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
                <a href="#" class="nav-link active">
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
                    <div class="user-role"><?php echo htmlspecialchars($user['rol_nombre'] ?? 'Administrador'); ?></div>
                </div>
            </div>
        </div>
    </nav>
    
    <!-- CONTENIDO PRINCIPAL -->
    <div class="admin-container">
        
        <!-- SIDEBAR -->
        <div class="admin-sidebar">
            <!-- Sección: Sistema -->
            <div class="sidebar-section">
                <h3>Sistema</h3>
                <ul class="sidebar-menu">
                    <li class="sidebar-item">
                        <a href="../index.php" class="sidebar-link">
                            <i class="fas fa-tachometer-alt"></i>
                            Dashboard
                            <span class="sidebar-badge">🏠</span>
                        </a>
                    </li>
                    <li class="sidebar-item">
                        <a href="usuarios.php" class="sidebar-link">
                            <i class="fas fa-users-cog"></i>
                            Gestión de Usuarios
                        </a>
                    </li>
                </ul>
            </div>
            
            <!-- Sección: Hoteles & Opera -->
            <div class="sidebar-section">
                <h3>Hoteles & OPERA</h3>
                <ul class="sidebar-menu">
                    <li class="sidebar-item">
                        <a href="#" class="sidebar-link active" onclick="showTab('hoteles'); return false;">
                            <i class="fas fa-hotel"></i>
                            Hoteles
                            <span class="sidebar-badge"><?php echo $totalHoteles; ?></span>
                        </a>
                    </li>
                    <li class="sidebar-item">
                        <a href="#" class="sidebar-link" onclick="showTab('opera'); return false;">
                            <i class="fas fa-sync-alt"></i>
                            Conexiones OPERA
                            <span class="sidebar-badge"><?php echo $totalCanales; ?></span>
                        </a>
                    </li>
                </ul>
            </div>
            
            <!-- Sección: Configuración -->
            <div class="sidebar-section">
                <h3>Ajustes</h3>
                <ul class="sidebar-menu">
                    <li class="sidebar-item">
                        <a href="#" class="sidebar-link" onclick="showTab('general'); return false;">
                            <i class="fas fa-sliders-h"></i>
                            Configuración General
                        </a>
                    </li>
                    <li class="sidebar-item">
                        <a href="#" class="sidebar-link" onclick="showTab('mantenimiento'); return false;">
                            <i class="fas fa-wrench"></i>
                            Códigos Mantenimiento
                            <span class="sidebar-badge"><?php echo $totalCodigos; ?></span>
                        </a>
                    </li>
                </ul>
            </div>
            
            <!-- Sección: Acciones -->
            <div class="sidebar-section">
                <h3>Acciones</h3>
                <ul class="sidebar-menu">
                    <li class="sidebar-item">
                        <a href="../api/logout.php" class="sidebar-link" style="color: #e74c3c;">
                            <i class="fas fa-sign-out-alt"></i>
                            Cerrar Sesión
                        </a>
                    </li>
                </ul>
            </div>
        </div>
        
        <!-- CONTENIDO PRINCIPAL -->
        <div class="admin-main">
            
            <!-- Tab: Hoteles -->
            <div class="admin-tab-content active" id="tab-hoteles">
                <div class="admin-card">
                    <div class="admin-card-header">
                        <h3><i class="fas fa-hotel"></i> Hoteles Registrados</h3>
                        <button class="admin-btn admin-btn-primary" onclick="openHotelModal()">
                            <i class="fas fa-plus"></i> Nuevo Hotel
                        </button>
                    </div>
                    <div class="admin-card-body">
                        <?php if (empty($hoteles)): ?>
                            <p style="text-align:center; color: var(--admin-muted); padding: 40px;">
                                No hay hoteles configurados
                            </p>
                        <?php else: ?>
                            <?php foreach ($hoteles as $hotel): ?>
                            <div class="hotel-card">
                                <h4>
                                    <i class="fas fa-building"></i>
                                    <?php echo htmlspecialchars($hotel['nombre']); ?>
                                    <span class="admin-badge <?php echo $hotel['activo'] ? 'admin-badge-success' : 'admin-badge-danger'; ?>">
                                        <?php echo $hotel['activo'] ? 'Activo' : 'Inactivo'; ?>
                                    </span>
                                </h4>
                                <div class="hotel-info">
                                    <div><strong>Código:</strong> <?php echo htmlspecialchars($hotel['codigo']); ?></div>
                                    <div><strong>Teléfono:</strong> <?php echo htmlspecialchars($hotel['telefono'] ?: '-'); ?></div>
                                    <div><strong>Email:</strong> <?php echo htmlspecialchars($hotel['email'] ?: '-'); ?></div>
                                </div>
                                <?php 
                                $hotelCanales = array_filter($canales, function($c) use ($hotel) { return $c['hotel_id'] == $hotel['id']; });
                                if (!empty($hotelCanales)):
                                    foreach ($hotelCanales as $canal):
                                ?>
                                <div class="canal-item">
                                    <strong><i class="fas fa-plug"></i> <?php echo htmlspecialchars($canal['nombre_canal']); ?></strong>
                                    <span class="admin-badge <?php echo $canal['activo'] ? 'admin-badge-success' : 'admin-badge-danger'; ?>" style="margin-left:8px;">
                                        <?php echo $canal['activo'] ? 'Activo' : 'Inactivo'; ?>
                                    </span>
                                    <div class="endpoint"><?php echo htmlspecialchars($canal['endpoint']); ?></div>
                                </div>
                                <?php endforeach; endif; ?>
                                <div style="margin-top:16px; display:flex; gap:10px;">
                                    <button class="admin-btn admin-btn-secondary admin-btn-sm" onclick='editHotel(<?php echo json_encode($hotel); ?>)'>
                                        <i class="fas fa-edit"></i> Editar
                                    </button>
                                    <button class="admin-btn admin-btn-primary admin-btn-sm" onclick="openCanalModal(<?php echo $hotel['id']; ?>, '<?php echo htmlspecialchars($hotel['nombre']); ?>')">
                                        <i class="fas fa-plug"></i> Configurar OPERA
                                    </button>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Tab: OPERA -->
            <div class="admin-tab-content" id="tab-opera">
                <div class="admin-card">
                    <div class="admin-card-header">
                        <h3><i class="fas fa-plug"></i> Canales OPERA Configurados</h3>
                    </div>
                    <div class="admin-card-body">
                        <table class="admin-table">
                            <thead>
                                <tr>
                                    <th>Hotel</th>
                                    <th>Canal</th>
                                    <th>Endpoint</th>
                                    <th>Hotel Code</th>
                                    <th>Estado</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($canales)): ?>
                                <tr>
                                    <td colspan="6" style="text-align:center; color: var(--admin-muted); padding: 40px;">
                                        No hay canales configurados
                                    </td>
                                </tr>
                                <?php else: ?>
                                <?php foreach ($canales as $canal): 
                                    $hotelNombre = '';
                                    foreach ($hoteles as $h) { 
                                        if ($h['id'] == $canal['hotel_id']) { 
                                            $hotelNombre = $h['nombre']; 
                                            break; 
                                        } 
                                    }
                                ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($hotelNombre); ?></td>
                                    <td><?php echo htmlspecialchars($canal['nombre_canal']); ?></td>
                                    <td style="font-size:12px; max-width:250px; overflow:hidden; text-overflow:ellipsis;">
                                        <?php echo htmlspecialchars($canal['endpoint']); ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($canal['hotel_code']); ?></td>
                                    <td>
                                        <span class="admin-badge <?php echo $canal['activo'] ? 'admin-badge-success' : 'admin-badge-danger'; ?>">
                                            <?php echo $canal['activo'] ? 'Activo' : 'Inactivo'; ?>
                                        </span>
                                    </td>
                                    <td style="white-space:nowrap;">
                                        <button class="admin-btn admin-btn-warning admin-btn-sm" onclick="testConnection(<?php echo $canal['id']; ?>)">
                                            <i class="fas fa-vial"></i>
                                        </button>
                                        <button class="admin-btn admin-btn-secondary admin-btn-sm" onclick='editCanal(<?php echo json_encode($canal); ?>)'>
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <button class="admin-btn admin-btn-danger admin-btn-sm" onclick="deleteCanal(<?php echo $canal['id']; ?>)">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            
            <!-- Tab: General -->
            <div class="admin-tab-content" id="tab-general">
                <div class="admin-card">
                    <div class="admin-card-header">
                        <h3><i class="fas fa-sliders-h"></i> Configuración General</h3>
                    </div>
                    <div class="admin-card-body">
                        <form id="configForm">
                            <div class="admin-form-row">
                                <div class="admin-form-group">
                                    <label>Nombre del Sistema</label>
                                    <input type="text" name="sistema_nombre" value="<?php echo htmlspecialchars($db->fetchColumn("SELECT valor FROM configuracion WHERE clave = 'sistema_nombre'") ?: 'Aureo'); ?>">
                                </div>
                                <div class="admin-form-group">
                                    <label>Items por Página</label>
                                    <input type="number" name="items_por_pagina" value="<?php echo htmlspecialchars($db->fetchColumn("SELECT valor FROM configuracion WHERE clave = 'items_por_pagina'") ?: '20'); ?>">
                                </div>
                            </div>
                            <div class="admin-form-row">
                                <div class="admin-form-group">
                                    <label>Turno AM - Inicio</label>
                                    <input type="time" name="turno_am_inicio" value="<?php echo htmlspecialchars($db->fetchColumn("SELECT valor FROM configuracion WHERE clave = 'turno_am_inicio'") ?: '06:00'); ?>">
                                </div>
                                <div class="admin-form-group">
                                    <label>Turno AM - Fin</label>
                                    <input type="time" name="turno_am_fin" value="<?php echo htmlspecialchars($db->fetchColumn("SELECT valor FROM configuracion WHERE clave = 'turno_am_fin'") ?: '14:00'); ?>">
                                </div>
                            </div>
                            <div class="admin-form-row">
                                <div class="admin-form-group">
                                    <label>Turno PM - Inicio</label>
                                    <input type="time" name="turno_pm_inicio" value="<?php echo htmlspecialchars($db->fetchColumn("SELECT valor FROM configuracion WHERE clave = 'turno_pm_inicio'") ?: '14:00'); ?>">
                                </div>
                                <div class="admin-form-group">
                                    <label>Turno PM - Fin</label>
                                    <input type="time" name="turno_pm_fin" value="<?php echo htmlspecialchars($db->fetchColumn("SELECT valor FROM configuracion WHERE clave = 'turno_pm_fin'") ?: '22:00'); ?>">
                                </div>
                            </div>
                            <div class="admin-form-row">
                                <div class="admin-form-group">
                                    <label>⏰ Horario de Checkout</label>
                                    <input type="time" name="horario_checkout" value="<?php echo htmlspecialchars($db->fetchColumn("SELECT valor FROM configuracion WHERE clave = 'horario_checkout'") ?: '14:00'); ?>" title="Hora en la que los huéspedes deben dejar la habitación">
                                </div>
                                <div class="admin-form-group">
                                    <label>📋 Hora de Inicio Limpieza Checkout</label>
                                    <input type="time" name="hora_inicio_limpieza_checkout" value="<?php echo htmlspecialchars($db->fetchColumn("SELECT valor FROM configuracion WHERE clave = 'hora_inicio_limpieza_checkout'") ?: '14:00'); ?>" title="Hora a partir de la cual se puede asignar limpiezas de checkout">
                                </div>
                            </div>
                            <div class="admin-form-row">
                                <div class="admin-form-group">
                                    <label>
                                        <input type="checkbox" name="log_enabled" <?php echo $db->fetchColumn("SELECT valor FROM configuracion WHERE clave = 'log_enabled'") == '1' ? 'checked' : ''; ?>>
                                        Habilitar Logs
                                    </label>
                                </div>
                                <div class="admin-form-group">
                                    <label>
                                        <input type="checkbox" name="debug_mode" <?php echo $db->fetchColumn("SELECT valor FROM configuracion WHERE clave = 'debug_mode'") == '1' ? 'checked' : ''; ?>>
                                        Modo Debug
                                    </label>
                                </div>
                            </div>
                            <button type="button" class="admin-btn admin-btn-primary" onclick="saveConfig()">
                                <i class="fas fa-save"></i> Guardar Configuración
                            </button>
                        </form>
                    </div>
                </div>
            </div>
            
            <!-- Tab: Códigos Mantenimiento -->
            <div class="admin-tab-content" id="tab-mantenimiento">
                <div class="admin-card">
                    <div class="admin-card-header">
                        <h3><i class="fas fa-wrench"></i> Códigos de Mantenimiento</h3>
                        <button class="admin-btn admin-btn-primary" onclick="openCodigoModal()">
                            <i class="fas fa-plus"></i> Nuevo Código
                        </button>
                    </div>
                    <div class="admin-card-body">
                        <table class="admin-table">
                            <thead>
                                <tr>
                                    <th>Código</th>
                                    <th>Descripción</th>
                                    <th>Hotel</th>
                                    <th>Estado</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody id="codigosTableBody">
                                <tr>
                                    <td colspan="5" style="text-align:center; color: var(--admin-muted);">Cargando...</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            
        </div>
    </div>
    
    <!-- ============================================ -->
    <!-- MODALES (sin cambios en estructura) -->
    <!-- ============================================ -->
    
    <!-- Modal: Hotel -->
    <div class="admin-modal-overlay" id="hotelModal">
        <div class="admin-modal">
            <div class="admin-modal-header">
                <h3 id="hotelModalTitle">Nuevo Hotel</h3>
                <button class="admin-modal-close" onclick="closeModal('hotelModal')">&times;</button>
            </div>
            <div class="admin-modal-body">
                <input type="hidden" id="hotelId" value="0">
                <div class="admin-form-row">
                    <div class="admin-form-group">
                        <label>Código *</label>
                        <input type="text" id="hotelCodigo" placeholder="Ej: MZTRS" required>
                    </div>
                    <div class="admin-form-group">
                        <label>Nombre *</label>
                        <input type="text" id="hotelNombre" placeholder="Nombre del hotel" required>
                    </div>
                </div>
                <div class="admin-form-group">
                    <label>Dirección</label>
                    <textarea id="hotelDireccion" rows="2"></textarea>
                </div>
                <div class="admin-form-row">
                    <div class="admin-form-group">
                        <label>Teléfono</label>
                        <input type="text" id="hotelTelefono">
                    </div>
                    <div class="admin-form-group">
                        <label>Email</label>
                        <input type="email" id="hotelEmail">
                    </div>
                </div>
                <div class="admin-form-group">
                    <label><input type="checkbox" id="hotelActivo" checked> Hotel activo</label>
                </div>
            </div>
            <div class="admin-modal-footer">
                <button class="admin-btn admin-btn-secondary" onclick="closeModal('hotelModal')">Cancelar</button>
                <button class="admin-btn admin-btn-primary" onclick="saveHotel()">
                    <i class="fas fa-save"></i> Guardar
                </button>
            </div>
        </div>
    </div>
    
    <!-- Modal: Canal OPERA -->
    <div class="admin-modal-overlay" id="canalModal">
        <div class="admin-modal admin-modal-lg">
            <div class="admin-modal-header">
                <h3 id="canalModalTitle">Configurar Conexión OPERA</h3>
                <button class="admin-modal-close" onclick="closeModal('canalModal')">&times;</button>
            </div>
            <div class="admin-modal-body">
                <input type="hidden" id="canalId" value="0">
                <input type="hidden" id="canalHotelId" value="0">
                <div class="admin-form-row">
                    <div class="admin-form-group">
                        <label>Nombre del Canal</label>
                        <input type="text" id="canalNombre" value="OWS Principal">
                    </div>
                    <div class="admin-form-group">
                        <label>Endpoint *</label>
                        <input type="text" id="canalEndpoint" placeholder="http://localhost/OWS_WS_51/HouseKeeping.asmx">
                    </div>
                </div>
                <div class="admin-form-row">
                    <div class="admin-form-group">
                        <label>Usuario OPERA *</label>
                        <input type="text" id="canalUsername">
                    </div>
                    <div class="admin-form-group">
                        <label>Contraseña *</label>
                        <input type="password" id="canalPassword">
                    </div>
                    <div class="admin-form-group">
                        <label>Dominio *</label>
                        <input type="text" id="canalDomain">
                    </div>
                </div>
                <div class="admin-form-row">
                    <div class="admin-form-group">
                        <label>Chain Code *</label>
                        <input type="text" id="canalChainCode">
                    </div>
                    <div class="admin-form-group">
                        <label>Hotel Code *</label>
                        <input type="text" id="canalHotelCode">
                    </div>
                    <div class="admin-form-group">
                        <label>Entity ID</label>
                        <input type="text" id="canalEntityId">
                    </div>
                </div>
                <div class="admin-form-row">
                    <div class="admin-form-group">
                        <label>Terminal ID</label>
                        <input type="text" id="canalTerminalId" value="CHAWEB">
                    </div>
                    <div class="admin-form-group">
                        <label>Timeout (seg)</label>
                        <input type="number" id="canalTimeout" value="30">
                    </div>
                </div>
                <div class="admin-form-group">
                    <label><input type="checkbox" id="canalActivo" checked> Canal activo</label>
                </div>
                <div id="testResult"></div>
            </div>
            <div class="admin-modal-footer">
                <button class="admin-btn admin-btn-warning" onclick="testConnectionFromModal()">
                    <i class="fas fa-vial"></i> Probar Conexión
                </button>
                <button class="admin-btn admin-btn-secondary" onclick="closeModal('canalModal')">Cancelar</button>
                <button class="admin-btn admin-btn-primary" onclick="saveCanal()">
                    <i class="fas fa-save"></i> Guardar
                </button>
            </div>
        </div>
    </div>
    
    <!-- Modal: Código Mantenimiento -->
    <div class="admin-modal-overlay" id="codigoModal">
        <div class="admin-modal">
            <div class="admin-modal-header">
                <h3 id="codigoModalTitle">Nuevo Código</h3>
                <button class="admin-modal-close" onclick="closeModal('codigoModal')">&times;</button>
            </div>
            <div class="admin-modal-body">
                <input type="hidden" id="codigoId" value="0">
                <div class="admin-form-row">
                    <div class="admin-form-group">
                        <label>Código *</label>
                        <input type="text" id="codigoCodigo" maxlength="20" required>
                    </div>
                    <div class="admin-form-group">
                        <label>Categoría</label>
                        <select id="codigoCategoria">
                            <option value="general">General</option>
                            <option value="habitacion">Habitación</option>
                            <option value="bano">Baño</option>
                            <option value="electricidad">Electricidad</option>
                            <option value="aire">Aire Acondicionado</option>
                            <option value="plomeria">Plomería</option>
                            <option value="otros">Otros</option>
                        </select>
                    </div>
                </div>
                <div class="admin-form-group">
                    <label>Descripción *</label>
                    <textarea id="codigoDescripcion" rows="3" required></textarea>
                </div>
                <div class="admin-form-group">
                    <label>Hotel</label>
                    <select id="codigoHotelId">
                        <option value="">— Todos los hoteles —</option>
                        <?php foreach ($hoteles as $h): ?>
                        <option value="<?php echo $h['id']; ?>"><?php echo htmlspecialchars($h['nombre']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="admin-form-group">
                    <label><input type="checkbox" id="codigoActivo" checked> Código activo</label>
                </div>
            </div>
            <div class="admin-modal-footer">
                <button class="admin-btn admin-btn-secondary" onclick="closeModal('codigoModal')">Cancelar</button>
                <button class="admin-btn admin-btn-primary" onclick="saveCodigo()">
                    <i class="fas fa-save"></i> Guardar
                </button>
            </div>
        </div>
    </div>

    <!-- ============================================ -->
    <!-- JAVASCRIPT (sin cambios en lógica) -->
    <!-- ============================================ -->
    <script>
    // =============================================
    // TABS (navegación desde sidebar)
    // =============================================
    function showTab(tab) {
        // Ocultar todos los contenidos
        document.querySelectorAll('.admin-tab-content').forEach(c => c.classList.remove('active'));
        
        // Mostrar el contenido seleccionado
        const tabContent = document.getElementById('tab-' + tab);
        if (tabContent) {
            tabContent.classList.add('active');
        }
        
        // Actualizar sidebar - quitar active de todos los links
        document.querySelectorAll('.sidebar-link').forEach(link => {
            // Solo quitar active de los links que son tabs (tienen onclick)
            if (link.getAttribute('onclick') && link.getAttribute('onclick').includes('showTab')) {
                link.classList.remove('active');
            }
        });
        
        // Marcar como activo el link del sidebar correspondiente
        document.querySelectorAll('.sidebar-link').forEach(link => {
            const onclick = link.getAttribute('onclick');
            if (onclick && onclick.includes("showTab('" + tab + "')")) {
                link.classList.add('active');
            }
        });
        
        // Cargar códigos si es la tab de mantenimiento
        if (tab === 'mantenimiento') {
            loadCodigos();
        }
    }
    
    // =============================================
    // MODALES
    // =============================================
    function openModal(id) {
        document.getElementById(id).classList.add('active');
    }
    
    function closeModal(id) {
        document.getElementById(id).classList.remove('active');
    }
    
    // =============================================
    // HOTELES
    // =============================================
    function openHotelModal() {
        document.getElementById('hotelModalTitle').textContent = 'Nuevo Hotel';
        document.getElementById('hotelId').value = 0;
        document.getElementById('hotelCodigo').value = '';
        document.getElementById('hotelNombre').value = '';
        document.getElementById('hotelDireccion').value = '';
        document.getElementById('hotelTelefono').value = '';
        document.getElementById('hotelEmail').value = '';
        document.getElementById('hotelActivo').checked = true;
        openModal('hotelModal');
    }
    
    function editHotel(hotel) {
        document.getElementById('hotelModalTitle').textContent = 'Editar Hotel';
        document.getElementById('hotelId').value = hotel.id;
        document.getElementById('hotelCodigo').value = hotel.codigo;
        document.getElementById('hotelNombre').value = hotel.nombre;
        document.getElementById('hotelDireccion').value = hotel.direccion || '';
        document.getElementById('hotelTelefono').value = hotel.telefono || '';
        document.getElementById('hotelEmail').value = hotel.email || '';
        document.getElementById('hotelActivo').checked = hotel.activo == 1;
        openModal('hotelModal');
    }
    
    function saveHotel() {
        const id = document.getElementById('hotelId').value;
        const data = {
            id: id,
            codigo: document.getElementById('hotelCodigo').value,
            nombre: document.getElementById('hotelNombre').value,
            direccion: document.getElementById('hotelDireccion').value,
            telefono: document.getElementById('hotelTelefono').value,
            email: document.getElementById('hotelEmail').value,
            activo: document.getElementById('hotelActivo').checked ? 1 : 0
        };
        
        fetch('../api/admin/hoteles.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(data)
        })
        .then(r => r.json())
        .then(result => {
            if (result.success) {
                showToast('Hotel guardado', 'success');
                setTimeout(() => location.reload(), 1000);
            } else {
                showToast(result.error || 'Error', 'error');
            }
        });
    }
    
    // =============================================
    // CANALES OPERA
    // =============================================
    function openCanalModal(hotelId, hotelNombre) {
        document.getElementById('canalModalTitle').textContent = 'Configurar OPERA - ' + hotelNombre;
        document.getElementById('canalId').value = 0;
        document.getElementById('canalHotelId').value = hotelId;
        document.getElementById('canalNombre').value = 'OWS Principal';
        document.getElementById('canalEndpoint').value = '';
        document.getElementById('canalUsername').value = '';
        document.getElementById('canalPassword').value = '';
        document.getElementById('canalDomain').value = '';
        document.getElementById('canalChainCode').value = '';
        document.getElementById('canalHotelCode').value = '';
        document.getElementById('canalEntityId').value = '';
        document.getElementById('canalTerminalId').value = 'CHAWEB';
        document.getElementById('canalTimeout').value = 30;
        document.getElementById('canalActivo').checked = true;
        document.getElementById('testResult').innerHTML = '';
        openModal('canalModal');
    }
    
    function editCanal(canal) {
        document.getElementById('canalModalTitle').textContent = 'Editar Canal OPERA';
        document.getElementById('canalId').value = canal.id;
        document.getElementById('canalHotelId').value = canal.hotel_id;
        document.getElementById('canalNombre').value = canal.nombre_canal;
        document.getElementById('canalEndpoint').value = canal.endpoint;
        document.getElementById('canalUsername').value = canal.username;
        document.getElementById('canalPassword').value = canal.password;
        document.getElementById('canalDomain').value = canal.domain;
        document.getElementById('canalChainCode').value = canal.chain_code;
        document.getElementById('canalHotelCode').value = canal.hotel_code;
        document.getElementById('canalEntityId').value = canal.entity_id || '';
        document.getElementById('canalTerminalId').value = canal.terminal_id || 'CHAWEB';
        document.getElementById('canalTimeout').value = canal.soap_timeout || 30;
        document.getElementById('canalActivo').checked = canal.activo == 1;
        document.getElementById('testResult').innerHTML = '';
        openModal('canalModal');
    }
    
    function saveCanal() {
        const data = {
            id: document.getElementById('canalId').value,
            hotel_id: document.getElementById('canalHotelId').value,
            nombre_canal: document.getElementById('canalNombre').value,
            endpoint: document.getElementById('canalEndpoint').value,
            username: document.getElementById('canalUsername').value,
            password: document.getElementById('canalPassword').value,
            domain: document.getElementById('canalDomain').value,
            chain_code: document.getElementById('canalChainCode').value,
            hotel_code: document.getElementById('canalHotelCode').value,
            entity_id: document.getElementById('canalEntityId').value,
            terminal_id: document.getElementById('canalTerminalId').value,
            soap_timeout: document.getElementById('canalTimeout').value,
            activo: document.getElementById('canalActivo').checked ? 1 : 0
        };
        
        fetch('../api/admin/canales.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(data)
        })
        .then(r => r.json())
        .then(result => {
            if (result.success) {
                showToast('Canal guardado', 'success');
                setTimeout(() => location.reload(), 1000);
            } else {
                showToast(result.error || 'Error', 'error');
            }
        });
    }
    
    function deleteCanal(id) {
        if (!confirm('¿Eliminar este canal?')) return;
        
        fetch('../api/admin/canales.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: '_method=DELETE&id=' + id
        })
        .then(r => r.json())
        .then(result => {
            if (result.success) {
                showToast('Canal eliminado', 'success');
                setTimeout(() => location.reload(), 1000);
            } else {
                showToast(result.error || 'Error', 'error');
            }
        });
    }
    
    function testConnection(id) {
        showToast('Probando conexión...', 'warning');
        
        fetch('../api/admin/test_opera.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({canal_id: id})
        })
        .then(r => r.json())
        .then(result => {
            if (result.success) {
                showToast('Conexión exitosa - ' + result.rooms + ' habitaciones', 'success');
            } else {
                showToast('Error: ' + (result.error || 'Desconocido'), 'error');
            }
        });
    }
    
    function testConnectionFromModal() {
        const testDiv = document.getElementById('testResult');
        testDiv.innerHTML = '<div class="test-result" style="background:#fff3cd;color:#856404;">Probando conexión...</div>';
        
        const data = {
            endpoint: document.getElementById('canalEndpoint').value,
            username: document.getElementById('canalUsername').value,
            password: document.getElementById('canalPassword').value,
            domain: document.getElementById('canalDomain').value,
            chain_code: document.getElementById('canalChainCode').value,
            hotel_code: document.getElementById('canalHotelCode').value,
            entity_id: document.getElementById('canalEntityId').value,
            terminal_id: document.getElementById('canalTerminalId').value
        };
        
        fetch('../api/admin/test_opera.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(data)
        })
        .then(r => r.json())
        .then(result => {
            if (result.success) {
                testDiv.innerHTML = '<div class="test-result success"><i class="fas fa-check-circle"></i> Conexión exitosa - ' + result.rooms + ' habitaciones encontradas</div>';
            } else {
                testDiv.innerHTML = '<div class="test-result error"><i class="fas fa-times-circle"></i> Error: ' + (result.error || 'Desconocido') + '</div>';
            }
        })
        .catch(err => {
            testDiv.innerHTML = '<div class="test-result error"><i class="fas fa-times-circle"></i> Error de conexión</div>';
        });
    }
    
    // =============================================
    // CONFIGURACIÓN GENERAL
    // =============================================
    function saveConfig() {
        const form = document.getElementById('configForm');
        const data = {
            sistema_nombre: form.sistema_nombre.value,
            items_por_pagina: form.items_por_pagina.value,
            turno_am_inicio: form.turno_am_inicio.value,
            turno_am_fin: form.turno_am_fin.value,
            turno_pm_inicio: form.turno_pm_inicio.value,
            turno_pm_fin: form.turno_pm_fin.value,
            horario_checkout: form.horario_checkout.value,
            hora_inicio_limpieza_checkout: form.hora_inicio_limpieza_checkout.value,
            log_enabled: form.log_enabled.checked ? '1' : '0',
            debug_mode: form.debug_mode.checked ? '1' : '0'
        };
        
        fetch('../api/admin/config.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(data)
        })
        .then(r => r.json())
        .then(result => {
            if (result.success) {
                showToast('Configuración guardada', 'success');
            } else {
                showToast(result.error || 'Error', 'error');
            }
        });
    }
    
    // =============================================
    // CÓDIGOS MANTENIMIENTO
    // =============================================
    window._codigosCache = [];
    
    function loadCodigos() {
        fetch('../api/admin/codigos_mant.php')
            .then(r => r.json())
            .then(data => {
                const tbody = document.getElementById('codigosTableBody');
                if (!data.success || !Array.isArray(data.codigos) || data.codigos.length === 0) {
                    window._codigosCache = [];
                    tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;color:var(--admin-muted);">No hay códigos configurados</td></tr>';
                    return;
                }
                window._codigosCache = data.codigos;
                let html = '';
                data.codigos.forEach(c => {
                    html += '<tr>';
                    html += '<td><strong>' + escapeHtml(c.codigo) + '</strong></td>';
                    html += '<td>' + escapeHtml(c.descripcion) + '</td>';
                    html += '<td>' + escapeHtml(c.hotel_nombre || 'Todos') + '</td>';
                    html += '<td><span class="admin-badge ' + (c.activo == 1 ? 'admin-badge-success' : 'admin-badge-danger') + '">' + (c.activo == 1 ? 'Activo' : 'Inactivo') + '</span></td>';
                    html += '<td style="white-space:nowrap;">';
                    html += '<button class="admin-btn admin-btn-secondary admin-btn-sm" onclick="editCodigo(' + c.id + ')"><i class="fas fa-edit"></i></button> ';
                    html += '<button class="admin-btn admin-btn-danger admin-btn-sm" onclick="deleteCodigo(' + c.id + ')"><i class="fas fa-trash"></i></button>';
                    html += '</td>';
                    html += '</tr>';
                });
                tbody.innerHTML = html;
            });
    }
    
    function openCodigoModal() {
        document.getElementById('codigoModalTitle').textContent = 'Nuevo Código';
        document.getElementById('codigoId').value = 0;
        document.getElementById('codigoCodigo').value = '';
        document.getElementById('codigoDescripcion').value = '';
        document.getElementById('codigoCategoria').value = 'general';
        document.getElementById('codigoHotelId').value = '';
        document.getElementById('codigoActivo').checked = true;
        openModal('codigoModal');
    }
    
    function editCodigo(id) {
        const c = window._codigosCache.find(x => parseInt(x.id) === parseInt(id));
        if (!c) { showToast('Código no encontrado', 'error'); return; }
        document.getElementById('codigoModalTitle').textContent = 'Editar Código';
        document.getElementById('codigoId').value = c.id;
        document.getElementById('codigoCodigo').value = c.codigo;
        document.getElementById('codigoDescripcion').value = c.descripcion;
        document.getElementById('codigoCategoria').value = c.categoria || 'general';
        document.getElementById('codigoHotelId').value = c.hotel_id || '';
        document.getElementById('codigoActivo').checked = c.activo == 1;
        openModal('codigoModal');
    }
    
    function saveCodigo() {
        const id = parseInt(document.getElementById('codigoId').value);
        const data = {
            codigo: document.getElementById('codigoCodigo').value.trim(),
            descripcion: document.getElementById('codigoDescripcion').value.trim(),
            categoria: document.getElementById('codigoCategoria').value,
            hotel_id: document.getElementById('codigoHotelId').value || null,
            activo: document.getElementById('codigoActivo').checked ? 1 : 0
        };
        
        if (id > 0) {
            data.id = id;
            data._method = 'PUT';
        }
        
        fetch('../api/admin/codigos_mant.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(data)
        })
        .then(r => r.json())
        .then(result => {
            if (result.success) {
                showToast('Código guardado', 'success');
                closeModal('codigoModal');
                loadCodigos();
            } else {
                showToast(result.error || 'Error', 'error');
            }
        });
    }
    
    function deleteCodigo(id) {
        if (!confirm('¿Eliminar este código?')) return;
        
        const params = new URLSearchParams();
        params.append('_method', 'DELETE');
        params.append('id', id);
        
        fetch('../api/admin/codigos_mant.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: params.toString()
        })
        .then(r => r.json())
        .then(result => {
            if (result.success) {
                showToast('Código eliminado', 'success');
                loadCodigos();
            } else {
                showToast(result.error || 'Error', 'error');
            }
        });
    }
    
    // =============================================
    // UTILIDADES
    // =============================================
    function escapeHtml(s) {
        if (s === null || s === undefined) return '';
        return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }
    
    function showToast(msg, type) {
        const toast = document.createElement('div');
        toast.className = 'admin-toast ' + type;
        toast.textContent = msg;
        document.body.appendChild(toast);
        setTimeout(() => toast.remove(), 3500);
    }
    
    // Cerrar modales al hacer clic fuera
    document.querySelectorAll('.admin-modal-overlay').forEach(m => {
        m.addEventListener('click', e => { 
            if (e.target === m) closeModal(m.id); 
        });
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
    // INICIALIZACIÓN
    // =============================================
    document.addEventListener('DOMContentLoaded', function() {
        console.log('✅ Panel de Administración cargado correctamente');
    });
    </script>
</body>
</html>