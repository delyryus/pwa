<?php
/**
 * mis_tickets.php - Portal de TÃ©cnico de Mantenimiento
 * Solo ve sus tickets asignados del dÃ­a
 * Incluye modal para completar con comentarios, costo y fotos
 */

require_once __DIR__ . '/includes/Auth.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/Config.php';

$auth = Auth::getInstance();
$auth->requireAuth('login.php');

$user = $auth->getUser();
$db = Database::getInstance();
$config = Config::getInstance();

if (!$auth->isMantenimiento()) {
    header('Location: index.php');
    exit;
}

// Obtener o crear técnico en tabla tecnicos_mantenimiento
$tecnico = $db->fetchOne(
    "SELECT * FROM tecnicos_mantenimiento WHERE usuario_id = ? AND activo = 1",
    array($user['id'])
);

if (!$tecnico) {
    // Crear automáticamente si no existe
    $db->execute(
        "INSERT INTO tecnicos_mantenimiento (usuario_id, nombre, apellido, email, hotel_id, activo) 
         VALUES (?, ?, ?, ?, ?, 1)",
        array($user['id'], $user['nombre'], $user['apellido'], $user['email'], $user['hotel_id'] ?: 1)
    );
    
    // Obtener nuevamente
    $tecnico = $db->fetchOne(
        "SELECT * FROM tecnicos_mantenimiento WHERE usuario_id = ? AND activo = 1",
        array($user['id'])
    );
}

$sistemaNombre = $config->get('sistema_nombre', 'Aureo');
$navCurrentPage = 'mis_tickets';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Mis Tickets - <?php echo htmlspecialchars($sistemaNombre); ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    
    <!-- CSS Navbar Global -->
    <link rel="stylesheet" href="assets/css/variables.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="assets/css/navbar.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="assets/css/global.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="assets/css/dark-mode.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="assets/css/dark-mode-overrides.css?v=<?php echo time(); ?>">
    
    <style>
:root{--primary:#1a237e;--primary-light:#3949ab;--primary-dark:#0d1642;--success:#28a745;--warning:#f39c12;--danger:#dc3545;--info:#17a2b8;--text-dark:#212529;--text-muted:#6c757d;--border:#e0e0e0;--card-bg:#fff;--body-bg:#f5f7fa;--light:#f8f9fc;}
*{box-sizing:border-box;margin:0;padding:0;}
body{font-family:'Segoe UI',system-ui,-apple-system,sans-serif;background:var(--body-bg);color:var(--text-dark);min-height:100vh;padding-top:56px;padding-bottom:20px;}
.date-nav{background:#fff;padding:12px 20px;border-bottom:1px solid var(--border);position:sticky;top:56px;z-index:99;}
.date-nav-content{max-width:600px;margin:0 auto;display:flex;justify-content:space-between;align-items:center;}
.date-nav button{background:var(--light);border:none;width:40px;height:40px;border-radius:10px;font-size:18px;color:var(--primary);cursor:pointer;transition:all 0.2s;}
.date-nav button:hover{background:var(--border);}
.current-date{font-size:16px;font-weight:600;color:var(--text-dark);}
.summary{max-width:600px;margin:16px auto;padding:0 16px;display:grid;grid-template-columns:repeat(3,1fr);gap:12px;}
.summary-card{background:#fff;border-radius:12px;padding:16px;text-align:center;box-shadow:0 2px 8px rgba(0,0,0,0.06);}
.summary-card .number{font-size:28px;font-weight:700;line-height:1;}
.summary-card .label{font-size:12px;color:var(--text-muted);margin-top:4px;}
.summary-card.pending .number{color:var(--warning);}
.summary-card.progress .number{color:var(--info);}
.summary-card.done .number{color:var(--success);}
.tickets-container{max-width:600px;margin:0 auto;padding:0 16px 20px;}
.ticket-card{background:#fff;border-radius:16px;margin-bottom:12px;overflow:hidden;box-shadow:0 2px 12px rgba(0,0,0,0.06);border-left:4px solid var(--border);transition:all 0.2s;}
.ticket-card:hover{box-shadow:0 4px 20px rgba(0,0,0,0.1);}
.ticket-card.pendiente{border-left-color:var(--warning);}
.ticket-card.en_progreso{border-left-color:var(--info);}
.ticket-card.completado{border-left-color:var(--success);}
.ticket-card.URGENTE{border-left-color:var(--danger);border-left-width:6px;}
.ticket-card.ALTA{border-left-color:#ff5722;}
.ticket-header{padding:16px;display:flex;justify-content:space-between;align-items:flex-start;}
.ticket-room{font-size:24px;font-weight:700;color:var(--text-dark);}
.ticket-code{display:inline-block;background:var(--light);color:var(--text-muted);padding:4px 10px;border-radius:20px;font-size:12px;font-weight:500;margin-top:4px;}
.ticket-priority{text-align:right;}
.priority-badge{display:inline-block;padding:4px 10px;border-radius:20px;font-size:11px;font-weight:600;text-transform:uppercase;}
.priority-badge.BAJA{background:#e8f5e9;color:#2e7d32;}
.priority-badge.MEDIA{background:#fff3e0;color:#ef6c00;}
.priority-badge.ALTA{background:#ffebee;color:#c62828;}
.priority-badge.URGENTE{background:#c62828;color:#fff;}
.ticket-description{padding:0 16px 12px;font-size:14px;color:var(--text-muted);}
.ticket-status{padding:0 16px 12px;}
.status-badge{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border-radius:20px;font-size:13px;font-weight:600;}
.status-badge.pendiente{background:#fff3cd;color:#856404;}
.status-badge.en_progreso{background:#cce5ff;color:#004085;}
.status-badge.completado{background:#d4edda;color:#155724;}
.ticket-times{padding:12px 16px;background:#f8f9fc;border-top:1px solid var(--border);font-size:13px;}
.ticket-times .time-row{display:flex;justify-content:space-between;align-items:center;padding:4px 0;}
.ticket-times .time-label{color:var(--text-muted);display:flex;align-items:center;gap:6px;}
.ticket-times .time-value{font-weight:600;color:var(--text-dark);}
.ticket-times .time-value.active{color:var(--info);}
.ticket-times .time-value.done{color:var(--success);}
.ticket-actions{padding:12px 16px;border-top:1px solid var(--border);}
.ticket-actions .btn{width:100%;padding:14px;border:none;border-radius:10px;font-size:15px;font-weight:600;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:8px;transition:all 0.2s;}
.btn-start{background:var(--primary);color:#fff;}
.btn-start:hover{background:var(--primary-dark);}
.btn-complete{background:var(--success);color:#fff;}
.btn-complete:hover{background:#218838;}
.btn-disabled{background:#e9ecef;color:var(--text-muted);cursor:not-allowed;}
.no-tickets-today{background:#fff;border-radius:16px;padding:50px 20px;text-align:center;}
.no-tickets-today i{font-size:60px;color:var(--success);margin-bottom:16px;}
.no-tickets-today h3{color:var(--text-dark);margin-bottom:8px;}
.no-tickets-today p{color:var(--text-muted);font-size:14px;}
.loading{text-align:center;padding:60px 20px;}
.loading i{font-size:40px;color:var(--primary);animation:spin 1s linear infinite;}
@keyframes spin{to{transform:rotate(360deg);}}
.toast{position:fixed;bottom:100px;left:50%;transform:translateX(-50%);padding:14px 24px;border-radius:12px;color:#fff;font-weight:600;z-index:2000;animation:slideUp 0.3s ease;}
.toast.success{background:var(--success);}
.toast.error{background:var(--danger);}
.toast.info{background:var(--info);}
@keyframes slideUp{from{transform:translateX(-50%) translateY(100%);opacity:0;}to{transform:translateX(-50%) translateY(0);opacity:1;}}
/* MODAL */
.modal{position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.6);display:none;align-items:center;justify-content:center;z-index:2000;padding:20px;}
.modal.show{display:flex;}
.modal-content{background:var(--card-bg);border-radius:20px;width:100%;max-width:500px;max-height:90vh;overflow-y:auto;}
.modal-header{padding:20px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center;}
.modal-header h3{margin:0;font-size:18px;color:var(--text-dark);}
.modal-close{background:none;border:none;font-size:24px;color:var(--text-muted);cursor:pointer;}
.modal-body{padding:20px;}
.form-group{margin-bottom:20px;}
.form-group label{display:block;margin-bottom:8px;font-weight:600;color:var(--text-dark);font-size:14px;}
.form-group input,.form-group textarea{width:100%;padding:12px 14px;border:2px solid var(--border);border-radius:10px;font-size:15px;transition:border-color 0.2s;background:var(--card-bg);color:var(--text-dark);}
.form-group input:focus,.form-group textarea:focus{outline:none;border-color:var(--primary);}
.form-group textarea{resize:vertical;min-height:100px;}
.form-group .input-group{display:flex;align-items:center;}
.form-group .input-prefix{padding:12px 14px;background:var(--light);border:2px solid var(--border);border-right:none;border-radius:10px 0 0 10px;font-weight:600;color:var(--text-muted);}
.form-group .input-group input{border-radius:0 10px 10px 0;}
.photo-upload-area{border:2px dashed var(--border);border-radius:12px;padding:24px;text-align:center;cursor:pointer;transition:all 0.2s;}
.photo-upload-area:hover{border-color:var(--primary);background:rgba(26,35,126,0.05);}
.photo-upload-area i{font-size:40px;color:var(--text-muted);margin-bottom:12px;display:block;}
.photo-upload-area p{color:var(--text-muted);font-size:14px;margin:0;}
.photo-preview-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-top:16px;}
.photo-preview{position:relative;aspect-ratio:1;border-radius:10px;overflow:hidden;}
.photo-preview img{width:100%;height:100%;object-fit:cover;}
.photo-preview .remove-photo{position:absolute;top:4px;right:4px;width:24px;height:24px;background:rgba(220,53,69,0.9);border:none;border-radius:50%;color:#fff;cursor:pointer;font-size:12px;display:flex;align-items:center;justify-content:center;}
.modal-footer{padding:16px 20px;border-top:1px solid var(--border);display:flex;gap:12px;}
.modal-footer .btn{flex:1;padding:14px;border:none;border-radius:10px;font-size:15px;font-weight:600;cursor:pointer;}
.btn-secondary{background:var(--light);color:var(--text-dark);}
.btn-primary{background:var(--success);color:#fff;}
.btn-primary:disabled{opacity:0.6;cursor:not-allowed;}
/* NOTIFICATION MODAL */
.notification-modal{position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.5);display:none;align-items:center;justify-content:center;z-index:2000;padding:20px;}
.notification-modal.show{display:flex;}
.notification-modal-content{background:var(--card-bg);border-radius:20px;padding:28px;max-width:360px;width:100%;text-align:center;}
.notification-modal-content .icon-circle{width:70px;height:70px;background:linear-gradient(135deg,var(--primary) 0%,var(--primary-light) 100%);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 20px;}
.notification-modal-content .icon-circle i{font-size:32px;color:#fff;}
.notification-modal-content h3{margin:0 0 8px;font-size:20px;color:var(--text-dark);}
.notification-status{display:flex;align-items:center;justify-content:center;gap:8px;padding:12px;border-radius:10px;margin:16px 0;font-size:14px;font-weight:500;}
.notification-status.enabled{background:rgba(40,167,69,0.1);color:var(--success);}
.notification-status.disabled{background:rgba(108,117,125,0.1);color:var(--text-muted);}
.notification-modal-content p{margin:0 0 24px;color:var(--text-muted);font-size:14px;line-height:1.5;}
.notification-modal .btn-group{display:flex;gap:12px;}
.notification-modal .btn{flex:1;padding:14px 20px;border:none;border-radius:10px;font-size:15px;font-weight:600;cursor:pointer;transition:all 0.2s;}
.notification-modal .btn-primary{background:var(--primary);color:#fff;}
.notification-modal .btn-primary:hover{background:var(--primary-dark);}
.notification-modal .btn-secondary{background:var(--light);color:var(--text-dark);}
/* DARK MODE */
body.dark{--card-bg:#1e1e2f;--body-bg:#151521;--text-dark:#e4e4e7;--text-muted:#9ca3af;--border:#2d2d3a;--light:#252536;}
body.dark .main-header{background:linear-gradient(135deg,#0d1642 0%,#1a237e 100%);}
body.dark .date-nav,body.dark .summary-card,body.dark .ticket-card,body.dark .no-tickets-today{background:var(--card-bg);}
body.dark .ticket-times{background:var(--light);}
    </style>
    
    <!-- IMPORTANTE: Definir variables globales ANTES de cualquier script de notificaciones -->
    <script>
    window.LOGGED_USER_ID = <?php echo intval($user['id']); ?>;
    window.TECNICO_ID = <?php echo intval($tecnico['id']); ?>;
    // Guardar en localStorage para acceso desde otras páginas
    localStorage.setItem('tecnico_id', window.TECNICO_ID);
    console.log('[HEAD] Variables globales definidas: TECNICO_ID =', window.TECNICO_ID);
    </script>
</head>
<body>

<?php 
// Incluir la barra de navegación PWA para técnicos de mantenimiento
include __DIR__ . '/includes/pwa-nav-mobile.php';
?>

    <!-- DATE NAVIGATION -->
    <div class="date-nav">
        <div class="date-nav-content">
            <button id="btnPrevDay"><i class="fas fa-chevron-left"></i></button>
            <div class="current-date" id="currentDateLabel">Hoy</div>
            <button id="btnNextDay"><i class="fas fa-chevron-right"></i></button>
        </div>
    </div>

    <!-- SUMMARY -->
    <div class="summary">
        <div class="summary-card pending">
            <div class="number" id="countPending">0</div>
            <div class="label">Pendientes</div>
        </div>
        <div class="summary-card progress">
            <div class="number" id="countProgress">0</div>
            <div class="label">En Progreso</div>
        </div>
        <div class="summary-card done">
            <div class="number" id="countDone">0</div>
            <div class="label">Completados</div>
        </div>
    </div>

    <!-- TICKETS -->
    <div class="tickets-container" id="ticketsContainer">
        <div class="loading"><i class="fas fa-spinner"></i></div>
    </div>

    <!-- MODAL COMPLETAR TICKET -->
    <div class="modal" id="completeModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-check-circle"></i> Completar Trabajo</h3>
                <button class="modal-close" onclick="closeCompleteModal()">&times;</button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="completeTicketId">
                
                <div class="form-group">
                    <label><i class="fas fa-comment"></i> Comentarios del trabajo realizado</label>
                    <textarea id="comentarioTrabajo" placeholder="Describe el trabajo realizado, materiales usados, observaciones..." rows="4"></textarea>
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-dollar-sign"></i> Costo de la reparaciÃ³n</label>
                    <div class="input-group">
                        <span class="input-prefix">$</span>
                        <input type="number" id="costoReparacion" placeholder="0.00" step="0.01" min="0">
                    </div>
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-camera"></i> Fotos del trabajo (opcional)</label>
                    <div class="photo-upload-area" onclick="document.getElementById('photoInput').click()">
                        <i class="fas fa-cloud-upload-alt"></i>
                        <p>Toca para agregar fotos</p>
                    </div>
                    <input type="file" id="photoInput" accept="image/*" multiple style="display:none" onchange="handlePhotoSelect(event)">
                    <div class="photo-preview-grid" id="photoPreviewGrid"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeCompleteModal()">Cancelar</button>
                <button class="btn btn-primary" id="btnSubmitComplete" onclick="submitComplete()">
                    <i class="fas fa-check"></i> Completar
                </button>
            </div>
        </div>
    </div>

    <!-- NOTIFICATION MODAL -->
    <div class="notification-modal" id="notificationModal">
        <div class="notification-modal-content">
            <div class="icon-circle"><i class="fas fa-bell"></i></div>
            <h3>Notificaciones</h3>
            <div class="notification-status disabled" id="notificationStatus">
                <i class="fas fa-bell-slash"></i><span>Verificando...</span>
            </div>
            <p id="notificationMessage">Activa las notificaciones para recibir alertas cuando te asignen nuevos tickets.</p>
            <div class="btn-group">
                <button class="btn btn-secondary" onclick="closeNotificationModal()">Cerrar</button>
                <button class="btn btn-primary" id="btnToggleNotifications" onclick="toggleNotifications()">
                    <i class="fas fa-bell"></i> Activar
                </button>
            </div>
        </div>
    </div>

    <!-- MODAL VER FOTO EN GRANDE -->
    <div class="modal" id="photoModal" style="display:none;position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.9);z-index:1000;align-items:center;justify-content:center;">
        <div style="position:relative;max-width:90%;max-height:90%;">
            <button onclick="closePhotoModal()" style="position:absolute;top:10px;right:10px;background:white;border:none;width:40px;height:40px;border-radius:50%;cursor:pointer;font-size:24px;z-index:1001;">✕</button>
            <img id="photoModalImage" src="" alt="Foto" style="max-width:100%;max-height:90vh;border-radius:8px;">
        </div>
    </div>

    <?php if (file_exists(__DIR__ . '/includes/pwa-scripts.php')): ?>
    <?php include __DIR__ . '/includes/pwa-scripts.php'; ?>
    <?php endif; ?>
    
    <script>
    // Detectar el basePath automáticamente (sin hardcodear /housekeepingv2)
    window.APP_BASE_PATH = window.location.pathname.split('/').slice(0, -1).join('/');
    </script>
    
    <script src="assets/js/push-notifications.js?v=<?php echo time(); ?>"></script>
<script>
const TECNICO_ID = <?php echo intval($tecnico['id']); ?>;
let currentDate = new Date();
let tickets = [];
let uploadedPhotos = [];

document.addEventListener('DOMContentLoaded', function() {
    loadTickets();
    document.getElementById('btnPrevDay').addEventListener('click', () => changeDate(-1));
    document.getElementById('btnNextDay').addEventListener('click', () => changeDate(1));
    initDarkMode();
    setTimeout(initNotificationsUI, 1000);
});

function changeDate(days) {
    currentDate.setDate(currentDate.getDate() + days);
    loadTickets();
}

function formatDateISO(date) {
    return date.toISOString().split('T')[0];
}

function formatDateDisplay(date) {
    const today = new Date();
    const tomorrow = new Date(today); tomorrow.setDate(tomorrow.getDate() + 1);
    const yesterday = new Date(today); yesterday.setDate(yesterday.getDate() - 1);
    if (formatDateISO(date) === formatDateISO(today)) return 'Hoy';
    if (formatDateISO(date) === formatDateISO(tomorrow)) return 'MaÃ±ana';
    if (formatDateISO(date) === formatDateISO(yesterday)) return 'Ayer';
    return date.toLocaleDateString('es-ES', { weekday: 'long', day: 'numeric', month: 'long' });
}

function loadTickets() {
    const container = document.getElementById('ticketsContainer');
    container.innerHTML = '<div class="loading"><i class="fas fa-spinner"></i></div>';
    document.getElementById('currentDateLabel').textContent = formatDateDisplay(currentDate);
    const fecha = formatDateISO(currentDate);
    
    fetch(`api/mis_tickets.php?fecha=${fecha}&tecnico_id=${TECNICO_ID}`)
        .then(r => r.json())
        .then(data => {
            if (!data.success) {
                container.innerHTML = '<div class="no-tickets-today"><i class="fas fa-exclamation-triangle"></i><h3>Error</h3><p>' + (data.error || '') + '</p></div>';
                return;
            }
            tickets = data.tickets || [];
            renderTickets();
            updateSummary();
        })
        .catch(() => {
            container.innerHTML = '<div class="no-tickets-today"><i class="fas fa-wifi"></i><h3>Error de conexiÃ³n</h3></div>';
        });
}

function renderTickets() {
    const container = document.getElementById('ticketsContainer');
    const activeTickets = tickets.filter(t => t.estado !== 'cancelado');
    
    if (activeTickets.length === 0) {
        container.innerHTML = '<div class="no-tickets-today"><i class="fas fa-tools"></i><h3>Sin tickets asignados</h3><p>No tienes tickets para ' + formatDateDisplay(currentDate).toLowerCase() + '</p></div>';
        return;
    }
    
    // Ordenar: en_progreso primero, luego pendiente, luego completado
    activeTickets.sort(function(a, b) {
        var estadoOrder = {'en_progreso': 0, 'pendiente': 1, 'completado': 2};
        var prioridadOrder = {'URGENTE': 0, 'ALTA': 1, 'MEDIA': 2, 'BAJA': 3};
        
        var estadoA = estadoOrder.hasOwnProperty(a.estado) ? estadoOrder[a.estado] : 9;
        var estadoB = estadoOrder.hasOwnProperty(b.estado) ? estadoOrder[b.estado] : 9;
        
        if (estadoA !== estadoB) return estadoA - estadoB;
        
        var prioridadA = prioridadOrder.hasOwnProperty(a.prioridad) ? prioridadOrder[a.prioridad] : 9;
        var prioridadB = prioridadOrder.hasOwnProperty(b.prioridad) ? prioridadOrder[b.prioridad] : 9;
        
        return prioridadA - prioridadB;
    });
    
    let html = '';
    activeTickets.forEach(ticket => {
        html += `<div class="ticket-card ${ticket.estado} ${ticket.prioridad}">
            <div class="ticket-header">
                <div>
                    <div class="ticket-room">Hab. ${escapeHtml(ticket.habitacion)}</div>
                    <span class="ticket-code"><i class="fas fa-tag"></i> ${escapeHtml(ticket.codigo)}</span>
                </div>
                <div class="ticket-priority">
                    <span class="priority-badge ${ticket.prioridad}">${ticket.prioridad}</span>
                </div>
            </div>
            ${ticket.descripcion ? `<div class="ticket-description">${escapeHtml(ticket.descripcion)}</div>` : ''}
            ${ticket.foto_problema ? `<div class="ticket-photo-problema" onclick="openPhotoModal('api/imagen.php?f=uploads/mantenimiento/${escapeHtml(ticket.foto_problema)}')" style="cursor:pointer;"><img src="api/imagen.php?f=uploads/mantenimiento/${escapeHtml(ticket.foto_problema)}" alt="Foto del problema" style="width:120px;height:120px;object-fit:cover;border-radius:8px;margin-top:8px;transition:transform 0.2s;display:block;" onmouseover="this.style.transform='scale(1.1)'" onmouseout="this.style.transform='scale(1)'"></div>` : ''}
            <div class="ticket-status">
                <span class="status-badge ${ticket.estado}">${getStatusLabel(ticket.estado)}</span>
            </div>
            <div class="ticket-times">
                <div class="time-row"><span class="time-label"><i class="fas fa-calendar-plus"></i> Creado</span><span class="time-value">${formatDateTime(ticket.fecha_creacion)}</span></div>
                <div class="time-row"><span class="time-label"><i class="fas fa-play"></i> Inicio</span><span class="time-value ${ticket.hora_inicio_real ? 'active' : ''}">${ticket.hora_inicio_real ? formatDateTime(ticket.hora_inicio_real) : 'â€”'}</span></div>
                <div class="time-row"><span class="time-label"><i class="fas fa-check"></i> Fin</span><span class="time-value ${ticket.hora_fin_real ? 'done' : ''}">${ticket.hora_fin_real ? formatDateTime(ticket.hora_fin_real) : 'â€”'}</span></div>
            </div>
            <div class="ticket-actions">${getActionButtons(ticket)}</div>
        </div>`;
    });
    container.innerHTML = html;
}

function getStatusLabel(estado) {
    const labels = {'pendiente': '<i class="fas fa-clock"></i> Pendiente', 'en_progreso': '<i class="fas fa-spinner fa-spin"></i> En Progreso', 'completado': '<i class="fas fa-check"></i> Completado', 'cancelado': '<i class="fas fa-ban"></i> Cancelado'};
    return labels[estado] || estado;
}

function getActionButtons(ticket) {
    if (ticket.estado === 'pendiente') return `<button class="btn btn-start" onclick="startTicket(${ticket.id})"><i class="fas fa-play"></i> Iniciar Trabajo</button>`;
    if (ticket.estado === 'en_progreso') return `<button class="btn btn-complete" onclick="openCompleteModal(${ticket.id})"><i class="fas fa-check"></i> Finalizar Trabajo</button>`;
    if (ticket.estado === 'completado') return `<button class="btn btn-disabled" disabled><i class="fas fa-check-double"></i> Completado</button>`;
    return '';
}

function startTicket(id) {
    fetch('api/mis_tickets.php', {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({action: 'update_status', id: id, estado: 'en_progreso'})})
    .then(r => r.json())
    .then(result => {
        if (result.success) { showToast('Trabajo iniciado', 'success'); loadTickets(); }
        else showToast(result.error || 'Error', 'error');
    })
    .catch(() => showToast('Error de conexiÃ³n', 'error'));
}

// MODAL COMPLETAR TRABAJO
function openCompleteModal(ticketId) {
    document.getElementById('completeTicketId').value = ticketId;
    document.getElementById('comentarioTrabajo').value = '';
    document.getElementById('costoReparacion').value = '';
    
    // Buscar el ticket para mostrar la foto del problema si existe
    const grid = document.getElementById('photoPreviewGrid');
    grid.innerHTML = '';
    
    const ticket = tickets.find(t => t.id == ticketId);
    if (ticket && ticket.foto_problema) {
        // Mostrar foto del problema al inicio
        const div = document.createElement('div');
        div.className = 'photo-preview foto-problema';
        div.style.cursor = 'pointer';
        div.innerHTML = `
            <div style="position:relative;width:120px;">
                <img src="api/imagen.php?f=uploads/mantenimiento/${escapeHtml(ticket.foto_problema)}" alt="Foto del problema" style="width:120px;height:120px;object-fit:cover;border-radius:6px;transition:transform 0.2s;display:block;" onmouseover="this.style.transform='scale(1.1)'" onmouseout="this.style.transform='scale(1)'">
                <div style="position:absolute;top:4px;left:4px;background:rgba(255,193,7,0.9);color:black;padding:4px 8px;border-radius:4px;font-size:12px;font-weight:bold;">📸</div>
            </div>
        `;
        div.onclick = () => openPhotoModal('api/imagen.php?f=uploads/mantenimiento/${escapeHtml(ticket.foto_problema)}');
        grid.appendChild(div);
    }
    
    uploadedPhotos = [];
    document.getElementById('completeModal').classList.add('show');
}

function closeCompleteModal() {
    document.getElementById('completeModal').classList.remove('show');
}

function openPhotoModal(photoUrl) {
    document.getElementById('photoModal').style.display = 'flex';
    document.getElementById('photoModalImage').src = photoUrl;
}

function closePhotoModal() {
    document.getElementById('photoModal').style.display = 'none';
}

// Cerrar modal de foto si se hace clic fuera de la imagen
document.addEventListener('DOMContentLoaded', function() {
    document.getElementById('photoModal').addEventListener('click', function(e) {
        if (e.target === this) {
            closePhotoModal();
        }
    });
});

function handlePhotoSelect(event) {
    const files = event.target.files;
    const grid = document.getElementById('photoPreviewGrid');
    
    for (let i = 0; i < files.length; i++) {
        const file = files[i];
        if (!file.type.startsWith('image/')) continue;
        
        const reader = new FileReader();
        reader.onload = function(e) {
            const photoId = 'photo_' + Date.now() + '_' + i;
            const div = document.createElement('div');
            div.className = 'photo-preview';
            div.id = photoId;
            div.innerHTML = `<img src="${e.target.result}" alt="Foto"><button class="remove-photo" onclick="removePhoto('${photoId}')">&times;</button>`;
            grid.appendChild(div);
            uploadPhoto(file, photoId);
        };
        reader.readAsDataURL(file);
    }
    event.target.value = '';
}

function uploadPhoto(file, photoId) {
    const formData = new FormData();
    formData.append('foto', file);
    formData.append('ticket_id', document.getElementById('completeTicketId').value);
    
    fetch('api/upload_foto_reparacion.php', {method: 'POST', body: formData})
    .then(r => r.json())
    .then(result => {
        if (result.success) {
            uploadedPhotos.push({id: photoId, path: result.path, filename: result.filename});
        } else {
            removePhoto(photoId);
            showToast('Error al subir foto: ' + (result.error || ''), 'error');
        }
    })
    .catch(() => { removePhoto(photoId); showToast('Error al subir foto', 'error'); });
}

function removePhoto(photoId) {
    const element = document.getElementById(photoId);
    if (element) element.remove();
    uploadedPhotos = uploadedPhotos.filter(p => p.id !== photoId);
}

function submitComplete() {
    const ticketId = document.getElementById('completeTicketId').value;
    const comentario = document.getElementById('comentarioTrabajo').value.trim();
    const costo = parseFloat(document.getElementById('costoReparacion').value) || 0;
    
    const btn = document.getElementById('btnSubmitComplete');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Guardando...';
    
    const fotos = uploadedPhotos.map(p => p.path);
    
    fetch('api/mis_tickets.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({action: 'complete_with_details', id: parseInt(ticketId), comentario: comentario, costo: costo, fotos: fotos})
    })
    .then(r => r.json())
    .then(result => {
        if (result.success) {
            showToast('Â¡Trabajo completado!', 'success');
            closeCompleteModal();
            loadTickets();
        } else {
            showToast(result.error || 'Error al completar', 'error');
        }
    })
    .catch(() => showToast('Error de conexiÃ³n', 'error'))
    .finally(() => { btn.disabled = false; btn.innerHTML = '<i class="fas fa-check"></i> Completar'; });
}

function updateSummary() {
    document.getElementById('countPending').textContent = tickets.filter(t => t.estado === 'pendiente').length;
    document.getElementById('countProgress').textContent = tickets.filter(t => t.estado === 'en_progreso').length;
    document.getElementById('countDone').textContent = tickets.filter(t => t.estado === 'completado').length;
}

// HELPERS
function formatDateTime(dateStr) {
    if (!dateStr) return '';
    const d = new Date(dateStr);
    return d.toLocaleString('es-ES', {day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit'});
}

function escapeHtml(text) {
    if (!text) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function showToast(message, type = 'info') {
    const toast = document.createElement('div');
    toast.className = 'toast ' + type;
    toast.innerHTML = message;
    document.body.appendChild(toast);
    setTimeout(() => toast.remove(), 3000);
}

// DARK MODE
function initDarkMode() {
    const darkToggle = document.getElementById('darkToggle');
    if (localStorage.getItem('dark') === '1') {
        document.body.classList.add('dark');
        darkToggle.querySelector('i').className = 'fas fa-sun';
    }
    darkToggle.addEventListener('click', function() {
        document.body.classList.toggle('dark');
        const isDark = document.body.classList.contains('dark');
        localStorage.setItem('dark', isDark ? '1' : '0');
        this.querySelector('i').className = isDark ? 'fas fa-sun' : 'fas fa-moon';
    });
}

// NOTIFICACIONES PUSH
function initNotificationsUI() {
    const btn = document.getElementById('btnNotifications');
    if (!btn) return;
    btn.addEventListener('click', openNotificationModal);
    updateNotificationUI();
    window.addEventListener('push-status-changed', updateNotificationUI);
}

function updateNotificationUI() {
    const btn = document.getElementById('btnNotifications');
    const status = document.getElementById('notificationStatus');
    const message = document.getElementById('notificationMessage');
    const toggleBtn = document.getElementById('btnToggleNotifications');
    
    if (!window.PushNotifications) { if (btn) btn.style.display = 'none'; return; }
    
    const isSubscribed = window.PushNotifications.isSubscribed;
    
    if (btn) {
        if (isSubscribed) { btn.classList.add('active'); btn.classList.remove('pending'); }
        else { btn.classList.remove('active'); btn.classList.add('pending'); }
    }
    
    if (status) {
        if (isSubscribed) { status.className = 'notification-status enabled'; status.innerHTML = '<i class="fas fa-check-circle"></i><span>Notificaciones activadas</span>'; }
        else { status.className = 'notification-status disabled'; status.innerHTML = '<i class="fas fa-bell-slash"></i><span>Notificaciones desactivadas</span>'; }
    }
    
    if (message) {
        message.textContent = isSubscribed ? 'RecibirÃ¡s alertas cuando te asignen nuevos tickets.' : 'Activa las notificaciones para recibir alertas de nuevos tickets.';
    }
    
    if (toggleBtn) {
        if (isSubscribed) { toggleBtn.innerHTML = '<i class="fas fa-bell-slash"></i> Desactivar'; toggleBtn.className = 'btn btn-secondary'; }
        else { toggleBtn.innerHTML = '<i class="fas fa-bell"></i> Activar'; toggleBtn.className = 'btn btn-primary'; }
    }
}

function openNotificationModal() {
    const modal = document.getElementById('notificationModal');
    if (modal) { modal.classList.add('show'); updateNotificationUI(); }
}

function closeNotificationModal() {
    const modal = document.getElementById('notificationModal');
    if (modal) modal.classList.remove('show');
}

async function toggleNotifications() {
    if (!window.PushNotifications) { showToast('Tu navegador no soporta notificaciones', 'error'); return; }
    
    const toggleBtn = document.getElementById('btnToggleNotifications');
    if (toggleBtn) { toggleBtn.disabled = true; toggleBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Procesando...'; }
    
    try {
        await window.PushNotifications.toggle();
        updateNotificationUI();
        showToast(window.PushNotifications.isSubscribed ? 'Â¡Notificaciones activadas!' : 'Notificaciones desactivadas', window.PushNotifications.isSubscribed ? 'success' : 'info');
    } catch (e) {
        console.error('Error:', e);
        showToast('Error al cambiar notificaciones', 'error');
    } finally {
        if (toggleBtn) { toggleBtn.disabled = false; updateNotificationUI(); }
    }
}

// Cerrar modales al hacer clic fuera
document.addEventListener('click', function(e) {
    if (e.target === document.getElementById('notificationModal')) closeNotificationModal();
    if (e.target === document.getElementById('completeModal')) closeCompleteModal();
});
</script>

<!-- Widget de Chat Mejorado -->
<style>
.chat-widget { position: fixed; right: 18px; bottom: 90px; z-index: 999; font-family: inherit; width: 360px; max-width: calc(100vw - 40px); }
.chat-toggle { background: var(--primary); color: #fff; width: 56px; height: 56px; border-radius: 50%; border: none; box-shadow: 0 6px 18px rgba(0,0,0,0.2); cursor: pointer; font-size: 22px; display: flex; align-items: center; justify-content: center; position: relative; }
.chat-toggle:hover { transform: scale(1.1); }
.chat-notification-badge { position: absolute; top: -8px; right: -8px; background: #e74c3c; color: white; border-radius: 50%; width: 28px; height: 28px; display: flex; align-items: center; justify-content: center; font-size: 11px; font-weight: bold; box-shadow: 0 2px 5px rgba(0,0,0,0.3); }
.chat-panel { height: 520px; background: var(--card-bg); border-radius: 12px; box-shadow: 0 8px 30px rgba(0,0,0,0.25); overflow: hidden; display: none; flex-direction: column; margin-bottom: 10px; }
.chat-panel.show { display: flex; }
.chat-header { background: linear-gradient(135deg, var(--primary), var(--primary-light)); color: #fff; padding: 12px 16px; display: flex; align-items: center; justify-content: space-between; flex-shrink: 0; }
.chat-header-title { font-size: 14px; font-weight: 600; }
.chat-header-buttons { display: flex; gap: 8px; }
.chat-header-btn { background: transparent; border: none; color: #fff; cursor: pointer; font-size: 16px; padding: 4px; }
.chat-conversations { flex: 1; overflow-y: auto; border-bottom: 1px solid var(--border); flex-shrink: 0; }
.chat-conversation { padding: 10px 12px; border-bottom: 1px solid rgba(0,0,0,0.05); cursor: pointer; transition: all 0.2s; }
.chat-conversation:hover { background: var(--light); }
.chat-conversation-name { font-weight: 600; font-size: 13px; }
.chat-conversation-preview { font-size: 12px; color: var(--text-muted); margin-top: 2px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.chat-header-back { padding: 8px 12px; border-bottom: 1px solid var(--border); flex-shrink: 0; }
.chat-header-back button { background: transparent; border: none; color: var(--primary); cursor: pointer; font-size: 13px; font-weight: 600; padding: 6px 8px; }
.chat-messages { flex: 1; overflow-y: auto; padding: 12px; display: flex; flex-direction: column; gap: 8px; background: var(--light); }
.chat-message-wrapper { display: flex; flex-direction: column; margin-bottom: 8px; }
.chat-message-wrapper.own { align-items: flex-end; }
.chat-message-wrapper.other { align-items: flex-start; }
.chat-message-sender { font-size: 11px; font-weight: 600; margin-bottom: 3px; }
.chat-message-wrapper.own .chat-message-sender { color: var(--text-light); text-align: right; }
.chat-message-wrapper.other .chat-message-sender { color: var(--text-muted); text-align: left; }
.chat-message { max-width: 70%; padding: 9px 12px; border-radius: 12px; font-size: 13px; line-height: 1.4; word-wrap: break-word; }
.chat-message-wrapper.own .chat-message { background: var(--primary); color: #fff; border-bottom-right-radius: 4px; }
.chat-message-wrapper.other .chat-message { background: #fff; border: 1px solid var(--border); color: var(--text-dark); border-bottom-left-radius: 4px; }
.chat-empty { padding: 20px; text-align: center; color: var(--text-muted); font-size: 13px; }
.chat-input-section { display: flex; gap: 8px; padding: 10px; border-top: 1px solid var(--border); background: var(--card-bg); flex-shrink: 0; }
.chat-input-section input { flex: 1; padding: 8px 12px; border: 1px solid var(--border); border-radius: 8px; font-size: 12px; }
.chat-input-section button { background: var(--primary); color: #fff; border: none; padding: 8px 12px; border-radius: 8px; cursor: pointer; font-weight: 600; font-size: 11px; }
.chat-input-section button:hover { opacity: 0.9; }
@media (max-width: 480px) {
  .chat-widget { width: calc(100vw - 30px); height: auto; }
  .chat-panel { height: 60vh; }
  .chat-message { max-width: 85%; font-size: 12px; }
  .chat-input-section { padding: 8px; gap: 6px; }
  .chat-input-section input { padding: 6px 10px; font-size: 12px; }
}
body.dark .chat-panel { background: var(--card-bg); }
body.dark .chat-header { background: linear-gradient(135deg, #0d1642, #1a237e); }
body.dark .chat-messages { background: var(--light); }
body.dark .chat-message-wrapper.other .chat-message { background: var(--light); border-color: var(--border); color: var(--text-dark); }
.chat-conversation-container { display: flex; flex-direction: column; flex: 1; min-height: 0; }
</style>

<div class="chat-widget" id="chatWidget">
    <button id="chatToggle" class="chat-toggle" title="Mensajes">
        <i class="fas fa-comments"></i>
        <span id="chatWidgetBadge" class="chat-notification-badge" style="display: none;">0</span>
    </button>
    <div id="chatPanel" class="chat-panel">
        <div class="chat-header">
            <div class="chat-header-title">Mensajes</div>
            <div class="chat-header-buttons">
                <button class="chat-header-btn" id="chatRefresh" title="Actualizar"><i class="fas fa-sync-alt"></i></button>
                <button class="chat-header-btn" id="chatClose" title="Cerrar">&times;</button>
            </div>
        </div>
        
        <!-- VISTA DE SELECCIÓN DE SUPERVISOR -->
        <div id="chatSupervisorSelector" class="chat-conversations">
            <div class="chat-empty">Cargando supervisores...</div>
        </div>
        
        <!-- VISTA DE CONVERSACIÓN -->
        <div id="chatConversationView" class="chat-conversation-container" style="display: none;">
            <div class="chat-header-back">
                <button id="chatBackBtn"><i class="fas fa-arrow-left"></i> Atrás</button>
            </div>
            <div class="chat-messages" id="chatMessages">
                <div class="chat-empty">Cargando mensajes...</div>
            </div>
            <div class="chat-input-section">
                <input type="text" id="chatInput" placeholder="Escribe un mensaje..." autocomplete="off" />
                <button id="chatSend">Enviar</button>
            </div>
        </div>
    </div>
</div>

<script>
const CHAT_API = 'api/chat';
const LOGGED_USER_ID = <?php echo intval($user['id']); ?>;
const LOGGED_USER_NAME = '<?php echo addslashes($user["nombre"] . " " . ($user["apellido"] ?? "")); ?>';

let chatState = {
    open: false,
    currentConversationId: null,
    currentSupervisorId: null,
    conversations: [],
    supervisors: [],
    messageRefreshInterval: null
};

function initChatWidget() {
    document.getElementById('chatToggle').addEventListener('click', toggleChat);
    document.getElementById('chatClose').addEventListener('click', () => toggleChat(false));
    document.getElementById('chatRefresh').addEventListener('click', () => {
        if (chatState.currentConversationId) loadMessages(chatState.currentConversationId);
    });
    document.getElementById('chatBackBtn').addEventListener('click', backToSupervisors);
    document.getElementById('chatSend').addEventListener('click', sendMessage);
    document.getElementById('chatInput').addEventListener('keypress', (e) => {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            sendMessage();
        }
    });
    loadSupervisors();
    
    // Polling de mensajes cuando hay conversación abierta
    setInterval(() => {
        if (chatState.currentConversationId) loadMessages(chatState.currentConversationId);
    }, 3000);
    
    // Polling de notificaciones (cada 2 segundos)
    setInterval(() => {
        updateNotificationBadge();
    }, 2000);
    
    // Cargar estado inicial de notificaciones
    updateNotificationBadge();
}

function updateNotificationBadge() {
    fetch(CHAT_API + '/notificaciones-no-leidas.php')
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const count = data.count || 0;
                // Actualizar badge del widget flotante
                const widgetBadge = document.getElementById('chatWidgetBadge');
                if (widgetBadge) {
                    if (count > 0) {
                        widgetBadge.textContent = count > 99 ? '99+' : count;
                        widgetBadge.style.display = 'flex';
                    } else {
                        widgetBadge.style.display = 'none';
                    }
                }
                // También actualizar badge de navegación si existe
                const navBadge = document.getElementById('chatNotificationBadge');
                if (navBadge) {
                    if (count > 0) {
                        navBadge.textContent = count > 99 ? '99+' : count;
                        navBadge.style.display = 'flex';
                    } else {
                        navBadge.style.display = 'none';
                    }
                }
            }
        })
        .catch(e => console.error('Error actualizando notificaciones:', e));
}

function toggleChat(open) {
    const panel = document.getElementById('chatPanel');
    chatState.open = open !== undefined ? open : !chatState.open;
    panel.classList.toggle('show', chatState.open);
    if (chatState.open) loadSupervisors();
}

function loadSupervisors() {
    fetch(CHAT_API + '/usuarios.php')
        .then(r => {
            if (!r.ok) return null;
            return r.json();
        })
        .then(data => {
            if (!data || !data.success) return;
            // Filtrar solo supervisores
            const supervisors = (data.usuarios || []).filter(u => 
                u.rol && u.rol === 'supervisor'
            );
            chatState.supervisors = supervisors;
            const selector = document.getElementById('chatSupervisorSelector');
            if (!supervisors.length) {
                selector.innerHTML = '<div class="chat-empty">No hay supervisores disponibles</div>';
                return;
            }
            selector.innerHTML = supervisors.map(s => `
                <div class="chat-conversation" data-supervisor-id="${s.id}" data-supervisor-name="${escapeHtml(s.nombre + ' ' + (s.apellido || ''))}">
                    <div class="chat-conversation-name">${escapeHtml(s.nombre + ' ' + (s.apellido || ''))}</div>
                    <div class="chat-conversation-preview">${escapeHtml(s.rol)}</div>
                </div>
            `).join('');
            // Agregar event listeners
            document.querySelectorAll('#chatSupervisorSelector .chat-conversation').forEach(el => {
                el.addEventListener('click', function() {
                    const id = parseInt(this.getAttribute('data-supervisor-id'));
                    const name = this.getAttribute('data-supervisor-name');
                    openSupervisorChat(id, name);
                });
            });
        }).catch(e => {
            // Silenciosamente ignorar errores
        });
}

function openSupervisorChat(supervisorId, supervisorName) {
    chatState.currentSupervisorId = supervisorId;
    // Obtener o crear conversación con el supervisor
    fetch(CHAT_API + '/abrir.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ usuario_id: supervisorId })
    })
    .then(r => {
        if (!r.ok) return null;
        return r.json();
    })
    .then(data => {
        if (!data || !data.success) return;
        if (data.conversacion_id) {
            chatState.currentConversationId = data.conversacion_id;
            document.querySelector('.chat-header-title').textContent = supervisorName || 'Chat';
            document.getElementById('chatSupervisorSelector').style.display = 'none';
            const convView = document.getElementById('chatConversationView');
            convView.style.display = 'flex';
            loadMessages(chatState.currentConversationId);
            
            // Marcar notificaciones de esta conversación como leídas
            markConversationAsRead(data.conversacion_id);
        }
    }).catch(e => {
        // Silenciosamente ignorar errores
    });
}

function markConversationAsRead(conversacionId) {
    fetch(CHAT_API + '/marcar-notificaciones-leidas.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ conversacion_id: conversacionId })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            // Actualizar badge
            updateNotificationBadge();
        }
    })
    .catch(e => console.error('Error marcando notificaciones como leídas:', e));
}

function backToSupervisors() {
    chatState.currentConversationId = null;
    chatState.currentSupervisorId = null;
    document.getElementById('chatSupervisorSelector').style.display = 'block';
    document.getElementById('chatConversationView').style.display = 'none';
    document.querySelector('.chat-header-title').textContent = 'Mensajes';
    loadSupervisors();
}

function loadMessages(conversacionId) {
    fetch(CHAT_API + '/mensajes.php?conversacion_id=' + conversacionId)
        .then(r => r.json())
        .then(data => {
            if (!data.success) return;
            const box = document.getElementById('chatMessages');
            const msgs = data.mensajes || [];
            if (!msgs.length) {
                box.innerHTML = '<div class="chat-empty">Sin mensajes</div>';
                return;
            }
            box.innerHTML = msgs.map(m => {
                const isOwn = m.remitente_id == LOGGED_USER_ID;
                const senderName = (m.nombre || '') + ' ' + (m.apellido || '');
                return `
                    <div class="chat-message-wrapper ${isOwn ? 'own' : 'other'}">
                        <div class="chat-message-sender">${escapeHtml(senderName.trim())}</div>
                        <div class="chat-message">${escapeHtml(m.contenido)}</div>
                    </div>
                `;
            }).join('');
            box.scrollTop = box.scrollHeight;
        }).catch(e => console.error('Error cargando mensajes:', e));
}

function sendMessage() {
    const input = document.getElementById('chatInput');
    const text = (input.value || '').trim();
    if (!text || !chatState.currentConversationId) return;

    const btn = document.getElementById('chatSend');
    btn.disabled = true;

    fetch(CHAT_API + '/enviar.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            conversacion_id: chatState.currentConversationId,
            contenido: text
        })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            input.value = '';
            loadMessages(chatState.currentConversationId);
        }
    })
    .catch(e => console.error('Error enviando:', e))
    .finally(() => btn.disabled = false);
}

function escapeHtml(s) {
    if (!s) return '';
    const map = {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'};
    return String(s).replace(/[&<>"']/g, m => map[m]);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initChatWidget);
} else {
    initChatWidget();
}
</script>

<!-- 🔔 Real-time Ticket Notifications via HTTP Polling -->
<script src="assets/js/notification-client-polling.js?v=<?php echo time(); ?>"></script>
<script src="assets/js/task-notifications.js?v=<?php echo time(); ?>"></script>

<script>
// Debug: Verificar estado de notificaciones
window.debugNotifications = function() {
    console.group('[DEBUG] Estado de Notificaciones');
    console.log('TECNICO_ID:', window.TECNICO_ID);
    console.log('NotificationClient cargado:', typeof wsNotificationClient !== 'undefined');
    console.log('NotificationClient conectado:', typeof wsNotificationClient !== 'undefined' ? wsNotificationClient.getStatus().connected : 'N/A');
    if (typeof wsNotificationClient !== 'undefined') {
        console.log('Estado completo:', wsNotificationClient.getStatus());
    }
    console.log('Notification API soportada:', 'Notification' in window);
    if ('Notification' in window) {
        console.log('Permiso de notificaciones:', Notification.permission);
    }
    console.groupEnd();
};

console.log('[mis_tickets.php] ✓ Scripts cargados');
console.log('💡 Ejecuta window.debugNotifications() en la consola para ver el estado');

// Escuchar notificaciones de nuevos tickets
window.addEventListener('notification-notification', (event) => {
    const notification = event.detail;
    console.log('📬 Nueva notificación recibida:', notification);
    
    // Si es un ticket asignado, recargar la lista
    if (notification.type === 'ticket_assigned' || notification.data?.type === 'ticket_assigned') {
        console.log('🎫 Nuevo ticket detectado! Recargando lista...');
        setTimeout(() => {
            loadTickets();
            showToast('¡Nuevo ticket asignado! 🎫', 'success');
        }, 500);
    }
});

setTimeout(() => {
    if (typeof wsNotificationClient !== 'undefined') {
        const status = wsNotificationClient.getStatus();
        console.log('[AUTO-DEBUG] NotificationClient status:', status);
        if (status.connected) {
            console.log('[AUTO-DEBUG] ✅ Cliente CONECTADO y haciendo polling');
        } else {
            console.warn('[AUTO-DEBUG] ⚠️ Cliente NO está conectado');
        }
    } else {
        console.warn('[AUTO-DEBUG] wsNotificationClient no disponible');
    }
}, 2000);

// Indicador visual de conexión en la página
window.showNotificationStatus = function() {
    if (typeof wsNotificationClient === 'undefined') {
        console.warn('NotificationClient no disponible');
        return;
    }
    
    const status = wsNotificationClient.getStatus();
    const indicator = document.createElement('div');
    indicator.style.cssText = 'position:fixed;bottom:110px;left:20px;padding:12px 16px;border-radius:8px;font-size:13px;z-index:9999;font-weight:600;';
    
    if (status.connected) {
        indicator.style.background = '#28a745';
        indicator.style.color = 'white';
        indicator.textContent = '✅ Notificaciones activas (ID: ' + status.camaristId + ')';
    } else {
        indicator.style.background = '#f39c12';
        indicator.style.color = 'white';
        indicator.textContent = '⚠️ Conectando notificaciones... (ID: ' + window.TECNICO_ID + ')';
    }
    
    // Remover el indicador antiguo si existe
    const old = document.getElementById('notificationIndicator');
    if (old) old.remove();
    
    indicator.id = 'notificationIndicator';
    document.body.appendChild(indicator);
};

// Mostrar indicador si hay ?debug=1
if (location.search.includes('debug=1')) {
    setTimeout(() => {
        window.showNotificationStatus();
        setInterval(window.showNotificationStatus, 2000);
    }, 500);
}
</script>

</body>
</html>