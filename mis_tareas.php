<?php
/**
 * mis_tareas.php - Portal de Camarista
 * Solo ve sus tareas asignadas del dÃ­a
 * Incluye modal para completar con comentarios y fotos
 */

require_once __DIR__ . '/includes/Auth.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/Config.php';
require_once __DIR__ . '/includes/TemplateHelper.php';

$auth = Auth::getInstance();
$auth->requireAuth('login.php');

$user = $auth->getUser();
$db = Database::getInstance();
$config = Config::getInstance();

if (!$auth->isCamarista()) {
    header('Location: index.php');
    exit;
}

$camarista = $db->fetchOne(
    "SELECT * FROM camaristas WHERE usuario_id = ? AND activo = 1",
    array($user['id'])
);

if (!$camarista) {
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Error</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
    body{font-family:"Segoe UI",system-ui,sans-serif;background:#f5f7fa;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;}
    .error-box{background:#fff;padding:40px;border-radius:16px;text-align:center;box-shadow:0 4px 20px rgba(0,0,0,0.1);max-width:400px;}
    .error-box i{font-size:48px;color:#f39c12;margin-bottom:16px;}
    .error-box h2{margin:0 0 12px;color:#333;}
    .error-box p{color:#666;margin:0 0 20px;}
    .error-box a{display:inline-block;background:#1a237e;color:#fff;padding:12px 24px;border-radius:8px;text-decoration:none;}
    </style></head><body>';
    echo '<div class="error-box">';
    echo '<i class="fas fa-user-slash"></i>';
    echo '<h2>Perfil no asignado</h2>';
    echo '<p>No tienes asignado un perfil de camarista. Contacta al supervisor.</p>';
    echo '<a href="./api/logout.php"><i class="fas fa-sign-out-alt"></i> Cerrar sesiÃ³n</a>';
    echo '</div></body></html>';
    exit;
}

$sistemaNombre = $config->get('sistema_nombre', 'Aureo');
$currentPage = 'mis_tareas';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Mis Tareas - <?php echo htmlspecialchars($sistemaNombre); ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    
    <!-- IMPORTANTE: Definir variables globales ANTES de cualquier script de notificaciones -->
    <script>
    window.LOGGED_USER_ID = <?php echo intval($user['id']); ?>;
    window.CAMARISTA_ID = <?php echo intval($camarista['id']); ?>;
    // Guardar en localStorage para acceso desde otras páginas
    localStorage.setItem('camarista_id', window.CAMARISTA_ID);
    console.log('[HEAD] Variables globales definidas: CAMARISTA_ID =', window.CAMARISTA_ID);
    </script>
    
    <?php if (file_exists(__DIR__ . '/includes/pwa-head.php')): ?>
    <?php include __DIR__ . '/includes/pwa-head.php'; ?>
    <?php endif; ?>
    
    <!-- CSS Navbar Global -->
    <link rel="stylesheet" href="assets/css/variables.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="assets/css/navbar.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="assets/css/global.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="assets/css/dark-mode.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="assets/css/dark-mode-overrides.css?v=<?php echo time(); ?>">
    
    <style>
:root{--primary:#1a237e;--primary-light:#3949ab;--primary-dark:#0d1642;--success:#28a745;--warning:#f39c12;--danger:#dc3545;--info:#17a2b8;--text-dark:#212529;--text-muted:#6c757d;--border:#e0e0e0;--card-bg:#ffffff;--body-bg:#f5f7fa;--light:#f8f9fc;--safe-top:0px;}
*{box-sizing:border-box;margin:0;padding:0;}
body{font-family:'Segoe UI',system-ui,-apple-system,sans-serif;background:var(--body-bg);color:var(--text-dark);min-height:100vh;padding-top:calc(56px + var(--safe-top));padding-bottom:20px;}
.date-nav{background:white;padding:12px 20px;border-bottom:1px solid var(--border);position:sticky;top:calc(56px + var(--safe-top));z-index:99;}
.date-nav-content{max-width:600px;margin:0 auto;display:flex;justify-content:space-between;align-items:center;}
.date-nav button{background:var(--light);border:none;width:40px;height:40px;border-radius:10px;font-size:18px;color:var(--primary);cursor:pointer;transition:all 0.2s;}
.date-nav button:hover{background:var(--border);}
.current-date{font-size:16px;font-weight:600;color:var(--text-dark);}
.summary{max-width:600px;margin:16px auto;padding:0 16px;display:grid;grid-template-columns:repeat(3,1fr);gap:12px;}
.summary-card{background:white;border-radius:12px;padding:16px;text-align:center;box-shadow:0 2px 8px rgba(0,0,0,0.06);}
.summary-card .number{font-size:28px;font-weight:700;line-height:1;}
.summary-card .label{font-size:12px;color:var(--text-muted);margin-top:4px;}
.summary-card.pending .number{color:var(--warning);}
.summary-card.progress .number{color:var(--info);}
.summary-card.done .number{color:var(--success);}
.tasks-container{max-width:600px;margin:0 auto;padding:0 16px 20px;}
.task-card{background:white;border-radius:16px;margin-bottom:12px;overflow:hidden;box-shadow:0 2px 12px rgba(0,0,0,0.06);border-left:4px solid var(--border);transition:all 0.2s;}
.task-card:hover{box-shadow:0 4px 20px rgba(0,0,0,0.1);}
.task-card.pendiente{border-left-color:var(--warning);}
.task-card.en_progreso{border-left-color:var(--info);}
.task-card.completada{border-left-color:var(--success);}
.task-header{padding:16px;display:flex;justify-content:space-between;align-items:flex-start;}
.task-room{font-size:24px;font-weight:700;color:var(--text-dark);}
.task-type{display:inline-block;background:var(--light);color:var(--text-muted);padding:4px 10px;border-radius:20px;font-size:12px;font-weight:500;margin-top:4px;}
.task-time{text-align:right;}
.task-time .scheduled{font-weight:600;color:var(--text-dark);}
.task-time .duration{font-size:12px;color:var(--text-muted);}
.task-status{padding:0 16px 12px;}
.status-badge{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border-radius:20px;font-size:13px;font-weight:600;}
.status-badge.pendiente{background:#fff3cd;color:#856404;}
.status-badge.en_progreso{background:#cce5ff;color:#004085;}
.status-badge.completada{background:#d4edda;color:#155724;}
.task-real-time{padding:10px 16px;background:#e8f5e9;font-size:13px;color:#2e7d32;}
.task-real-time i{margin-right:6px;}
.task-actions{padding:12px 16px;border-top:1px solid var(--border);}
.task-actions .btn{width:100%;padding:14px;border:none;border-radius:10px;font-size:15px;font-weight:600;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:8px;transition:all 0.2s;}
.btn-start{background:var(--primary);color:white;}
.btn-start:hover{background:var(--primary-dark);}
.btn-complete{background:var(--success);color:white;}
.btn-complete:hover{background:#218838;}
.btn-disabled{background:#e9ecef;color:var(--text-muted);cursor:not-allowed;}
.no-tasks-today{background:white;border-radius:16px;padding:50px 20px;text-align:center;}
.no-tasks-today i{font-size:60px;color:var(--success);margin-bottom:16px;}
.no-tasks-today h3{color:var(--text-dark);margin-bottom:8px;}
.no-tasks-today p{color:var(--text-muted);font-size:14px;}
.loading{text-align:center;padding:60px 20px;}
.loading i{font-size:40px;color:var(--primary);animation:spin 1s linear infinite;}
@keyframes spin{to{transform:rotate(360deg);}}
.toast{position:fixed;bottom:100px;left:50%;transform:translateX(-50%);padding:14px 24px;border-radius:12px;color:white;font-weight:600;z-index:2000;animation:slideUp 0.3s ease;}
.toast.success{background:var(--success);}
.toast.error{background:var(--danger);}
.toast.info{background:var(--info);}
@keyframes slideUp{from{transform:translateX(-50%) translateY(100%);opacity:0;}to{transform:translateX(-50%) translateY(0);opacity:1;}}
.notification-modal{position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.5);display:none;align-items:center;justify-content:center;z-index:9999;padding:20px;}
.notification-modal.show{display:flex;}
.notification-modal-content{background:var(--card-bg);border-radius:20px;padding:28px;max-width:360px;width:100%;text-align:center;}
.notification-modal-content .icon-circle{width:70px;height:70px;background:linear-gradient(135deg,var(--primary) 0%,var(--primary-light) 100%);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 20px;}
.notification-modal-content .icon-circle i{font-size:32px;color:white;}
.notification-modal-content h3{margin:0 0 8px;font-size:20px;color:var(--text-dark);}
.notification-status{display:flex;align-items:center;justify-content:center;gap:8px;padding:12px;border-radius:10px;margin:16px 0;font-size:14px;font-weight:500;}
.notification-status.enabled{background:rgba(40,167,69,0.1);color:var(--success);}
.notification-status.disabled{background:rgba(108,117,125,0.1);color:var(--text-muted);}
.notification-modal-content p{margin:0 0 24px;color:var(--text-muted);font-size:14px;line-height:1.5;}
.notification-modal .btn-group{display:flex;gap:12px;}
.notification-modal .btn{flex:1;padding:14px 20px;border:none;border-radius:10px;font-size:15px;font-weight:600;cursor:pointer;transition:all 0.2s;}
.notification-modal .btn-primary{background:var(--primary);color:white;}
.notification-modal .btn-primary:hover{background:var(--primary-dark);}
.notification-modal .btn-secondary{background:var(--light);color:var(--text-dark);}
/* MODAL COMPLETAR */
.modal-overlay{display:none;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.6);z-index:9999;align-items:center;justify-content:center;padding:20px;}
.modal-overlay.active{display:flex;}
.modal{background:var(--card-bg);border-radius:20px;width:100%;max-width:500px;max-height:90vh;overflow:hidden;animation:modalIn 0.3s ease;}
@keyframes modalIn{from{opacity:0;transform:translateY(-30px) scale(0.95);}to{opacity:1;transform:translateY(0) scale(1);}}
.modal-header{background:linear-gradient(135deg,var(--success),#20c997);color:white;padding:20px;display:flex;justify-content:space-between;align-items:center;}
.modal-header h3{margin:0;font-size:18px;font-weight:700;display:flex;align-items:center;gap:10px;}
.modal-close{background:rgba(255,255,255,0.2);border:none;color:white;width:36px;height:36px;border-radius:50%;font-size:20px;cursor:pointer;transition:all 0.2s;}
.modal-close:hover{background:rgba(255,255,255,0.3);transform:rotate(90deg);}
.modal-body{padding:20px;max-height:60vh;overflow-y:auto;}
.modal-footer{padding:16px 20px;background:var(--light);display:flex;gap:12px;border-top:1px solid var(--border);}
.modal-footer .btn{flex:1;padding:14px;border:none;border-radius:10px;font-size:15px;font-weight:600;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:8px;transition:all 0.2s;}
.modal-footer .btn:disabled{opacity:0.6;cursor:not-allowed;}
.modal-footer .btn-secondary{background:#e9ecef;color:var(--text-dark);}
.modal-footer .btn-secondary:hover:not(:disabled){background:#d9d9d9;}
.modal-footer .btn-primary{background:var(--success);color:white;}
.modal-footer .btn-primary:hover:not(:disabled){background:#20c997;transform:translateY(-2px);box-shadow:0 4px 12px rgba(40,167,69,0.3);}
.form-group{margin-bottom:20px;}
.form-group label{display:block;font-size:14px;font-weight:600;color:var(--text-dark);margin-bottom:8px;}
.form-group textarea{width:100%;padding:12px;border:2px solid var(--border);border-radius:10px;font-size:15px;resize:vertical;min-height:100px;font-family:inherit;}
.form-group textarea:focus{outline:none;border-color:var(--primary);}
.photo-upload-area{border:2px dashed var(--border);border-radius:12px;padding:24px;text-align:center;cursor:pointer;transition:all 0.2s;background:var(--light);}
.photo-upload-area:hover{border-color:var(--primary);background:#e8eaf6;}
.photo-upload-area i{font-size:32px;color:var(--primary);margin-bottom:8px;}
.photo-upload-area p{margin:0;color:var(--text-muted);font-size:14px;}
.photo-preview-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-top:12px;}
.photo-preview{position:relative;aspect-ratio:1;border-radius:10px;overflow:hidden;background:#f0f0f0;}
.photo-preview img{width:100%;height:100%;object-fit:cover;}
.photo-preview .remove-photo{position:absolute;top:4px;right:4px;width:24px;height:24px;background:rgba(220,53,69,0.9);border:none;border-radius:50%;color:white;cursor:pointer;font-size:12px;display:flex;align-items:center;justify-content:center;}
.photo-preview .upload-progress{position:absolute;bottom:0;left:0;right:0;height:4px;background:rgba(0,0,0,0.3);}
.photo-preview .upload-progress-bar{height:100%;background:var(--success);transition:width 0.3s;}
body.dark{--body-bg:#121212;--card-bg:#1e1e1e;--text-dark:#e0e0e0;--text-muted:#9e9e9e;--border:#333;--light:#2d2d2d;}
body.dark .main-header{background:linear-gradient(135deg,#0d1642 0%,#1a237e 100%);}
body.dark .date-nav{background:var(--card-bg);}
body.dark .task-card{background:var(--card-bg);}
body.dark .summary-card{background:var(--card-bg);}
body.dark .no-tasks-today{background:var(--card-bg);}
body.dark .notification-modal-content{background:var(--card-bg);}
body.dark .modal{background:var(--card-bg);}
body.dark .modal-footer{background:#2d2d2d;}
body.dark .form-group textarea{background:#2d2d2d;border-color:#444;color:var(--text-dark);}
body.dark .photo-upload-area{background:#2d2d2d;border-color:#444;}
    </style>
</head>
<body>

<?php 
// Incluir la barra de navegación PWA para camaristas/mantenimiento
include __DIR__ . '/includes/pwa-nav-mobile.php';
?>

<nav class="date-nav">
    <div class="date-nav-content">
        <button id="btnPrevDay"><i class="fas fa-chevron-left"></i></button>
        <span class="current-date" id="currentDateLabel">Hoy</span>
        <button id="btnNextDay"><i class="fas fa-chevron-right"></i></button>
    </div>
</nav>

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
        <div class="label">Completadas</div>
    </div>
</div>

<div class="tasks-container" id="tasksContainer">
    <div class="loading"><i class="fas fa-spinner"></i></div>
</div>

<!-- MODAL COMPLETAR TAREA -->
<div class="modal-overlay" id="completeModal">
    <div class="modal">
        <div class="modal-header">
            <h3><i class="fas fa-check-circle"></i> Finalizar Limpieza</h3>
            <button class="modal-close" onclick="closeCompleteModal()">&times;</button>
        </div>
        <div class="modal-body">
            <input type="hidden" id="completeTaskId">
            <div class="form-group">
                <label><i class="fas fa-comment"></i> Comentarios (opcional)</label>
                <textarea id="comentarioLimpieza" placeholder="Observaciones sobre la limpieza realizada..."></textarea>
            </div>
            <div class="form-group">
                <label><i class="fas fa-camera"></i> Fotos del trabajo (opcional)</label>
                <div class="photo-upload-area" onclick="document.getElementById('photoInput').click()">
                    <i class="fas fa-cloud-upload-alt"></i>
                    <p>Toca para agregar fotos</p>
                </div>
                <input type="file" id="photoInput" accept="image/*" multiple style="display:none" onchange="handlePhotoSelect(event)">
                <div class="photo-preview-grid" id="photoPreviewGrid"></div>
                <div id="photoUploadStatus" style="margin-top:8px; font-size:12px; color:#999; display:none;"></div>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" type="button" onclick="closeCompleteModal()">Cancelar</button>
            <button class="btn btn-primary" id="btnSubmitComplete" type="button" onclick="submitComplete()"><i class="fas fa-check"></i> Completar</button>
        </div>
    </div>
</div>

<!-- NOTIFICATION MODAL -->
<div class="notification-modal" id="notificationModal">
    <div class="notification-modal-content">
        <div class="icon-circle">
            <i class="fas fa-bell"></i>
        </div>
        <h3>Notificaciones</h3>
        <div class="notification-status disabled" id="notificationStatus">
            <i class="fas fa-bell-slash"></i>
            <span>Verificando...</span>
        </div>
        <p id="notificationMessage">Activa las notificaciones para recibir alertas cuando te asignen nuevas tareas.</p>
        <div class="btn-group">
            <button class="btn btn-secondary" onclick="closeNotificationModal()">Cerrar</button>
            <button class="btn btn-primary" id="btnToggleNotifications" onclick="toggleNotifications()">
                <i class="fas fa-bell"></i> Activar
            </button>
        </div>
    </div>
</div>

<?php if (file_exists(__DIR__ . '/includes/pwa-scripts.php')): ?>
<?php include __DIR__ . '/includes/pwa-scripts.php'; ?>
<?php endif; ?>

<script>
// Detectar el basePath automáticamente (sin hardcodear /housekeepingv2)
window.APP_BASE_PATH = window.location.pathname.split('/').slice(0, -1).join('/');

// Las safe areas se manejan automáticamente en CSS con env(safe-area-inset-*)
// Solo necesitamos inicializar la variable CSS
document.documentElement.style.setProperty('--safe-top', '0px');
</script>

<script src="assets/js/push-notifications.js?v=<?php echo time(); ?>"></script>

<script>
const CAMARISTA_ID = <?php echo intval($camarista['id']); ?>;
let currentDate = new Date();
let tasks = [];
let uploadedPhotos = [];
let photosBeingUploaded = {}; // Track fotos en proceso de subida
let modalOpen = false; // Flag para saber si el modal está abierto

document.addEventListener('DOMContentLoaded', function() {
    loadTasks();
    document.getElementById('btnPrevDay').addEventListener('click', () => changeDate(-1));
    document.getElementById('btnNextDay').addEventListener('click', () => changeDate(1));
    
    // Agregar listener al input de fotos
    const photoInput = document.getElementById('photoInput');
    if (photoInput) {
        photoInput.addEventListener('change', function(e) {
            console.log('Photo input changed, files:', e.target.files.length);
            handlePhotoSelect(e);
        });
        
        // Agregar listener adicional para asegurar que no se quede deshabilitado
        document.addEventListener('change', function(e) {
            if (e.target.id === 'photoInput') {
                // Después de seleccionar fotos, el botón debe estar habilitado
                setTimeout(() => {
                    const submitBtn = document.getElementById('btnSubmitComplete');
                    if (submitBtn && submitBtn.disabled) {
                        console.log('Detectado botón deshabilitado, habilitando...');
                        submitBtn.disabled = false;
                    }
                }, 100);
            }
        });
        
        // IMPORTANTE: Verificar periódicamente que el botón esté habilitado si hay fotos
        // Esto es crítico para PWA móvil donde el DOM puede tener comportamiento impredecible
        setInterval(() => {
            // Solo si el modal está abierto
            if (!modalOpen) return;
            
            const modal = document.getElementById('completeModal');
            if (!modal || !modal.classList.contains('active')) {
                modalOpen = false;
                return;
            }
            
            const preview = document.querySelectorAll('.photo-preview').length;
            const submitBtn = document.getElementById('btnSubmitComplete');
            
            if (preview > 0 && submitBtn) {
                // IMPORTANTE: Si hay fotos en preview, el botón SIEMPRE debe estar habilitado
                if (submitBtn.disabled) {
                    console.log('⚠️ CORRIGIENDO: Botón deshabilitado pero hay ' + preview + ' foto(s) en preview');
                    submitBtn.disabled = false;
                    submitBtn.style.opacity = '1';
                    submitBtn.style.pointerEvents = 'auto';
                    submitBtn.style.cursor = 'pointer';
                }
            }
        }, 200); // Verificar cada 200ms cuando modal está abierto
;
    }
    
    initDarkMode();
    setTimeout(initNotificationsUI, 1000);
});

function changeDate(days) {
    currentDate.setDate(currentDate.getDate() + days);
    loadTasks();
}

function formatDateISO(date) {
    return date.toISOString().split('T')[0];
}

function formatDateDisplay(date) {
    const today = new Date();
    const tomorrow = new Date(today);
    tomorrow.setDate(tomorrow.getDate() + 1);
    const yesterday = new Date(today);
    yesterday.setDate(yesterday.getDate() - 1);
    if (formatDateISO(date) === formatDateISO(today)) return 'Hoy';
    if (formatDateISO(date) === formatDateISO(tomorrow)) return 'MaÃ±ana';
    if (formatDateISO(date) === formatDateISO(yesterday)) return 'Ayer';
    return date.toLocaleDateString('es-ES', { weekday: 'long', day: 'numeric', month: 'long' });
}

function loadTasks() {
    const container = document.getElementById('tasksContainer');
    container.innerHTML = '<div class="loading"><i class="fas fa-spinner"></i></div>';
    document.getElementById('currentDateLabel').textContent = formatDateDisplay(currentDate);
    const fecha = formatDateISO(currentDate);
    
    fetch(`api/asignaciones.php?fecha=${fecha}&camarista_id=${CAMARISTA_ID}`)
        .then(r => r.json())
        .then(data => {
            if (!data.success) {
                container.innerHTML = '<div class="no-tasks-today"><i class="fas fa-exclamation-triangle"></i><h3>Error al cargar</h3><p>' + (data.error || '') + '</p></div>';
                return;
            }
            tasks = data.asignaciones || [];
            renderTasks();
            updateSummary();
        })
        .catch(err => {
            container.innerHTML = '<div class="no-tasks-today"><i class="fas fa-wifi"></i><h3>Error de conexiÃ³n</h3><p>No se pudo conectar al servidor</p></div>';
        });
}

function renderTasks() {
    const container = document.getElementById('tasksContainer');
    const activeTasks = tasks.filter(t => t.estado !== 'cancelada');
    
    if (activeTasks.length === 0) {
        container.innerHTML = '<div class="no-tasks-today"><i class="fas fa-calendar-check"></i><h3>Sin tareas asignadas</h3><p>No tienes habitaciones asignadas para ' + formatDateDisplay(currentDate).toLowerCase() + '</p></div>';
        return;
    }
    
    activeTasks.sort(function(a, b) {
        var order = {'en_progreso': 0, 'pendiente': 1, 'completada': 2};
        var orderA = order.hasOwnProperty(a.estado) ? order[a.estado] : 9;
        var orderB = order.hasOwnProperty(b.estado) ? order[b.estado] : 9;
        if (orderA !== orderB) return orderA - orderB;
        return (a.hora_inicio || '').localeCompare(b.hora_inicio || '');
    });
    
    let html = '';
    activeTasks.forEach(task => {
        const tipoLabel = {'normal':'Limpieza Normal','salida':'Checkout','profunda':'Limpieza Profunda','express':'Express'}[task.tipo_limpieza] || task.tipo_limpieza || 'Normal';
        
        html += '<div class="task-card ' + task.estado + '">';
        html += '<div class="task-header"><div>';
        html += '<div class="task-room">' + escapeHtml(task.habitacion) + '</div>';
        html += '<span class="task-type">' + escapeHtml(tipoLabel) + '</span>';
        html += '</div><div class="task-time">';
        html += '<div class="scheduled">' + formatTime(task.hora_inicio) + ' - ' + formatTime(task.hora_fin) + '</div>';
        html += '<div class="duration">' + calcDuration(task.hora_inicio, task.hora_fin) + '</div>';
        html += '</div></div>';
        html += '<div class="task-status"><span class="status-badge ' + task.estado + '">' + getStatusLabel(task.estado) + '</span></div>';
        
        if (task.hora_inicio_real) {
            html += '<div class="task-real-time"><i class="fas fa-play"></i> Iniciado: ' + formatTime(task.hora_inicio_real);
            if (task.hora_fin_real) html += ' | <i class="fas fa-check"></i> Finalizado: ' + formatTime(task.hora_fin_real);
            html += '</div>';
        }
        
        // Mostrar todos los comentarios/notas arriba del botÃ³n de acciÃ³n
        let hasComments = false;
        if (task.notas || task.comentario_camarista || task.comentarios_internos) {
            html += '<div style="margin: 12px 16px 0;">';
            
            if (task.notas) {
                html += '<div style="background: #fff3cd; padding: 12px; border-left: 3px solid #ffc107; margin-bottom: 8px; border-radius: 4px;">';
                html += '<div style="font-size: 11px; color: #856404; margin-bottom: 6px; font-weight: 600;"><i class="fas fa-clipboard"></i> NOTAS</div>';
                html += '<div style="font-size: 13px; color: #856404;">' + escapeHtml(task.notas) + '</div>';
                html += '</div>';
                hasComments = true;
            }
            
            if (task.comentario_camarista) {
                html += '<div style="background: #d4edda; padding: 12px; border-left: 3px solid #28a745; margin-bottom: 8px; border-radius: 4px;">';
                html += '<div style="font-size: 11px; color: #155724; margin-bottom: 6px; font-weight: 600;"><i class="fas fa-user-check"></i> COMENTARIO DE CAMARISTA</div>';
                html += '<div style="font-size: 13px; color: #155724;">' + escapeHtml(task.comentario_camarista) + '</div>';
                html += '</div>';
                hasComments = true;
            }
            
            if (task.comentarios_internos) {
                html += '<div style="background: #e8f4f8; padding: 12px; border-left: 3px solid #17a2b8; margin-bottom: 8px; border-radius: 4px;">';
                html += '<div style="font-size: 11px; color: #0c5460; margin-bottom: 6px; font-weight: 600;"><i class="fas fa-lock"></i> COMENTARIOS INTERNOS</div>';
                html += '<div style="font-size: 13px; color: #0c5460;">' + escapeHtml(task.comentarios_internos) + '</div>';
                html += '</div>';
                hasComments = true;
            }
            
            if (hasComments) html += '</div>';
        }
        
        html += '<div class="task-actions">' + getActionButtons(task) + '</div>';
        html += '</div>';
    });
    
    container.innerHTML = html;
}

function getStatusLabel(estado) {
    const labels = {'pendiente':'<i class="fas fa-clock"></i> Pendiente','en_progreso':'<i class="fas fa-spinner fa-spin"></i> En Progreso','completada':'<i class="fas fa-check"></i> Completada','cancelada':'<i class="fas fa-ban"></i> Cancelada'};
    return labels[estado] || estado;
}

function getActionButtons(task) {
    if (task.estado === 'pendiente') return '<button class="btn btn-start" onclick="startTask(' + task.id + ')"><i class="fas fa-play"></i> Iniciar Limpieza</button>';
    if (task.estado === 'en_progreso') return '<button class="btn btn-complete" onclick="openCompleteModal(' + task.id + ')"><i class="fas fa-check"></i> Finalizar</button>';
    if (task.estado === 'completada') return '<button class="btn btn-disabled" disabled><i class="fas fa-check-double"></i> Completada</button>';
    return '';
}

function startTask(id) {
    fetch('api/asignaciones.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({_method: 'PUT', id: id, estado: 'en_progreso'})
    })
    .then(r => r.json())
    .then(result => {
        if (result.success) { showToast('Tarea iniciada', 'success'); loadTasks(); }
        else showToast(result.error || 'Error', 'error');
    })
    .catch(() => showToast('Error de conexiÃ³n', 'error'));
}

// MODAL COMPLETAR
function openCompleteModal(taskId) {
    document.getElementById('completeTaskId').value = taskId;
    document.getElementById('comentarioLimpieza').value = '';
    document.getElementById('photoPreviewGrid').innerHTML = '';
    uploadedPhotos = [];
    photosBeingUploaded = {}; // Reset fotos en proceso
    
    // Resetear el estado del botón
    const submitBtn = document.getElementById('btnSubmitComplete');
    if (submitBtn) {
        submitBtn.disabled = false;
        submitBtn.innerHTML = '<i class="fas fa-check"></i> Completar';
    }
    
    modalOpen = true;
    document.getElementById('completeModal').classList.add('active');
}

function closeCompleteModal() {
    modalOpen = false;
    document.getElementById('completeModal').classList.remove('active');
}

function handlePhotoSelect(event) {
    console.log('handlePhotoSelect called');
    const files = event.target.files;
    
    // Prevenir que el evento se propague (para evitar cerrar modal)
    if (event.stopPropagation) event.stopPropagation();
    event.preventDefault?.();
    
    console.log('Files selected:', files.length);
    
    if (!files || files.length === 0) {
        console.log('No files selected');
        return;
    }
    
    // Mantener el modal activo
    const modal = document.getElementById('completeModal');
    const wasActive = modal.classList.contains('active');
    
    // HABILITAR BOTÓN INMEDIATAMENTE
    const submitBtn = document.getElementById('btnSubmitComplete');
    if (submitBtn) {
        console.log('handlePhotoSelect: Habilitando botón inmediatamente');
        submitBtn.disabled = false;
        submitBtn.style.opacity = '1';
        submitBtn.style.pointerEvents = 'auto';
        submitBtn.style.cursor = 'pointer';
    }
    
    // Procesar cada archivo
    for (let i = 0; i < files.length; i++) {
        console.log('Processing file:', files[i].name);
        uploadPhoto(files[i]);
    }
    
    // Restaurar estado del modal
    if (wasActive) {
        modal.classList.add('active');
    }
    
    // Limpiar el input
    event.target.value = '';
    console.log('Input cleared');
}

function uploadPhoto(file) {
    console.log('uploadPhoto called with file:', file.name, file.size);
    
    // Validar que sea una imagen
    if (!file.type.startsWith('image/')) {
        console.warn('Invalid file type:', file.type);
        showToast('Solo se permiten imágenes', 'error');
        return;
    }
    
    const photoId = 'photo_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
    console.log('Photo ID:', photoId);
    
    // Marcar como en proceso
    photosBeingUploaded[photoId] = { name: file.name, state: 'processing' };
    
    const reader = new FileReader();
    
    reader.onload = function(e) {
        console.log('FileReader loaded, displaying image');
        const grid = document.getElementById('photoPreviewGrid');
        const div = document.createElement('div');
        div.className = 'photo-preview';
        div.id = photoId;
        div.innerHTML = '<img src="' + e.target.result + '"><button class="remove-photo" onclick="removePhoto(\'' + photoId + '\')"><i class="fas fa-times"></i></button><div class="upload-progress"><div class="upload-progress-bar" style="width:30%"></div></div>';
        grid.appendChild(div);
        
        console.log('Image preview added to DOM');
        
        // *** IMPORTANTE: Habilitar botón INMEDIATAMENTE al mostrar la previsualización ***
        const submitBtn = document.getElementById('btnSubmitComplete');
        if (submitBtn) {
            console.log('Habilitando botón inmediatamente al mostrar preview');
            submitBtn.disabled = false;
            submitBtn.style.opacity = '1';
            submitBtn.style.pointerEvents = 'auto';
        }
        
        const formData = new FormData();
        formData.append('foto', file);
        formData.append('tipo', 'limpieza');
        
        console.log('Iniciando upload a api/upload_foto_limpieza.php');
        photosBeingUploaded[photoId].state = 'uploading';
        updatePhotoUploadStatus();
        
        // Timeout: si no responde en 30 segundos, marcar como completada de todas formas
        const uploadTimeout = setTimeout(() => {
            console.warn('Upload timeout para foto:', photoId);
            const progressBar = div.querySelector('.upload-progress-bar');
            if (progressBar) {
                progressBar.style.width = '100%';
                progressBar.style.backgroundColor = '#ffc107'; // Amarillo para timeout
            }
            
            // Marcar como completada aunque no se haya confirmado
            if (!uploadedPhotos.find(p => p.id === photoId)) {
                uploadedPhotos.push({ id: photoId, path: 'uploads/limpieza/' + photoId + '.jpg', isLocal: true });
                photosBeingUploaded[photoId].state = 'timeout';
                console.log('Foto marcada como completada por timeout');
                updatePhotoUploadStatus();
            }
            
            // Ocultar barra de progreso
            setTimeout(() => {
                const progress = div.querySelector('.upload-progress');
                if (progress) progress.style.display = 'none';
            }, 500);
        }, 30000); // 30 segundos
        
        // Intento de upload
        fetch('api/upload_foto_limpieza.php', {
            method: 'POST',
            body: formData,
            credentials: 'same-origin',
            mode: 'same-origin'
        })
        .then(r => {
            clearTimeout(uploadTimeout);
            console.log('Response status:', r.status, r.statusText);
            if (!r.ok) {
                throw new Error('HTTP ' + r.status + ': ' + r.statusText);
            }
            return r.json();
        })
        .then(result => {
            console.log('Upload response:', result);
            updatePhotoUploadStatus();
            const progressBar = div.querySelector('.upload-progress-bar');
            
            if (result && result.success) {
                console.log('Upload successful, path:', result.path);
                progressBar.style.width = '100%';
                progressBar.style.backgroundColor = '#28a745'; // Verde para éxito
                
                setTimeout(() => { 
                    const progress = div.querySelector('.upload-progress');
                    if (progress) {
                        progress.style.display = 'none'; 
                    }
                }, 500);
                
                uploadedPhotos = uploadedPhotos.filter(p => p.id !== photoId); // Limpiar duplicados
                uploadedPhotos.push({ id: photoId, path: result.path, isLocal: false });
                photosBeingUploaded[photoId].state = 'completed';
                console.log('Total fotos en uploadedPhotos:', uploadedPhotos.length);
                updatePhotoUploadStatus();
            } else {
                console.error('Upload failed:', result ? result.error : 'No response');
                photosBeingUploaded[photoId].state = 'failed';
                
                // FALLBACK: Mantener la foto aunque falle
                if (!uploadedPhotos.find(p => p.id === photoId)) {
                    uploadedPhotos.push({ id: photoId, path: 'uploads/limpieza/' + photoId + '.jpg', isLocal: true });
                    console.log('Foto guardada como fallback (local)');
                    updatePhotoUploadStatus();
                }
                
                progressBar.style.width = '100%';
                progressBar.style.backgroundColor = '#ffc107'; // Amarillo para error
                showToast('Foto agregada (sin confirmar en servidor)', 'warning');
            }
        })
        .catch(err => {
            clearTimeout(uploadTimeout);
            console.error('Fetch error:', err.message, err);
            photosBeingUploaded[photoId].state = 'failed';
            
            // FALLBACK: Mantener la foto aunque falle el fetch
            if (!uploadedPhotos.find(p => p.id === photoId)) {
                uploadedPhotos.push({ id: photoId, path: 'uploads/limpieza/' + photoId + '.jpg', isLocal: true });
                console.log('Foto guardada como fallback (error en fetch)');
                updatePhotoUploadStatus();
            }
            
            const progressBar = div.querySelector('.upload-progress-bar');
            if (progressBar) {
                progressBar.style.width = '100%';
                progressBar.style.backgroundColor = '#ffc107'; // Amarillo para error
            }
            showToast('Foto agregada sin confirmar', 'warning');
        });
    };
    
    reader.onerror = function(err) {
        console.error('FileReader error:', err);
        photosBeingUploaded[photoId].state = 'failed';
        showToast('Error al leer archivo', 'error');
    };
    
    console.log('Starting FileReader.readAsDataURL');
    reader.readAsDataURL(file);
}

function removePhoto(photoId) {
    const el = document.getElementById(photoId);
    if (el) el.remove();
    uploadedPhotos = uploadedPhotos.filter(p => p.id !== photoId);
    delete photosBeingUploaded[photoId]; // Limpiar tracking
}

function submitComplete() {
    console.log('submitComplete called');
    const taskId = document.getElementById('completeTaskId').value;
    const comentario = document.getElementById('comentarioLimpieza').value.trim();
    const submitBtn = document.getElementById('btnSubmitComplete');
    
    if (!taskId) {
        console.error('No task ID found');
        showToast('Error: No se encontró el ID de tarea', 'error');
        return;
    }
    
    // Obtener fotos (incluyendo las que están en proceso o fallaron)
    const fotos = uploadedPhotos.map(p => p.path);
    console.log('Task ID:', taskId, 'Fotos count:', fotos.length);
    console.log('Fotos:', fotos);
    
    // NO esperar más - permitir envío inmediato si hay fotos en preview
    const previewPhotos = document.querySelectorAll('.photo-preview').length;
    if (previewPhotos > fotos.length) {
        // Hay fotos que todavía se están procesando, pero enviar de todas formas
        console.log('Enviando con ' + fotos.length + ' fotos confirmadas de ' + previewPhotos + ' en preview');
    }
    
    // Deshabilitar botón mientras se procesa
    if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Procesando...';
    }
    
    fetch('api/asignaciones.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        credentials: 'same-origin',
        body: JSON.stringify({
            action: 'complete_with_details',
            id: taskId,
            estado: 'completada',
            comentario_camarista: comentario,
            fotos_limpieza: fotos
        })
    })
    .then(r => {
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json();
    })
    .then(result => {
        console.log('Complete response:', result);
        if (result.success) {
            showToast('Tarea completada!', 'success');
            closeCompleteModal();
            loadTasks();
        } else {
            showToast(result.error || 'Error al completar tarea', 'error');
            // Re-habilitar botón en caso de error
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="fas fa-check"></i> Completar';
            }
        }
    })
    .catch(err => {
        console.error('Error:', err);
        showToast('Error de conexión: ' + err.message, 'error');
        // Re-habilitar botón en caso de error
        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<i class="fas fa-check"></i> Completar';
        }
    });
}

function updatePhotoUploadStatus() {
    const uploaded = uploadedPhotos.length;
    const preview = document.querySelectorAll('.photo-preview').length;
    const uploading = Object.values(photosBeingUploaded).filter(p => p.state === 'uploading').length;
    
    const statusDiv = document.getElementById('photoUploadStatus');
    const submitBtn = document.getElementById('btnSubmitComplete');
    
    if (!statusDiv) return;
    
    // HABILITAR BOTÓN si hay fotos en preview (NO esperar a que se suban)
    if (preview > 0 && submitBtn) {
        console.log('Habilitando botón - hay ' + preview + ' foto(s) en preview');
        submitBtn.disabled = false;
        submitBtn.style.opacity = '1';
        submitBtn.style.pointerEvents = 'auto';
    }
    
    if (preview === 0) {
        statusDiv.style.display = 'none';
        // Deshabilitar botón si no hay fotos
        if (submitBtn) {
            submitBtn.disabled = true;
        }
        return;
    }
    
    statusDiv.style.display = 'block';
    
    if (uploading > 0) {
        statusDiv.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Cargando ' + uploading + ' foto(s)...';
        statusDiv.style.color = '#f39c12';
    } else if (uploaded === preview) {
        statusDiv.innerHTML = '<i class="fas fa-check-circle"></i> ' + uploaded + ' foto(s) cargada(s)';
        statusDiv.style.color = '#28a745';
    } else if (uploaded > 0) {
        statusDiv.innerHTML = '<i class="fas fa-check-circle"></i> ' + uploaded + '/' + preview + ' foto(s) cargada(s)';
        statusDiv.style.color = '#ffc107';
    } else {
        statusDiv.innerHTML = '<i class="fas fa-clock"></i> Cargando ' + preview + ' foto(s)...';
        statusDiv.style.color = '#999';
    }
}

function updateSummary() {
    const pending = tasks.filter(t => t.estado === 'pendiente').length;
    const progress = tasks.filter(t => t.estado === 'en_progreso').length;
    const done = tasks.filter(t => t.estado === 'completada').length;
    document.getElementById('countPending').textContent = pending;
    document.getElementById('countProgress').textContent = progress;
    document.getElementById('countDone').textContent = done;
}

function formatTime(timeStr) {
    if (!timeStr) return '';
    return timeStr.substring(0, 5);
}

function calcDuration(start, end) {
    if (!start || !end) return '';
    const [sh, sm] = start.split(':').map(Number);
    const [eh, em] = end.split(':').map(Number);
    const mins = (eh * 60 + em) - (sh * 60 + sm);
    if (mins <= 0) return '';
    if (mins < 60) return mins + ' min';
    const h = Math.floor(mins / 60);
    const m = mins % 60;
    return h + 'h' + (m > 0 ? ' ' + m + 'm' : '');
}

function escapeHtml(text) {
    if (!text) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function showToast(message, type) {
    const toast = document.createElement('div');
    toast.className = 'toast ' + (type || 'info');
    toast.innerHTML = message;
    document.body.appendChild(toast);
    setTimeout(() => toast.remove(), 3000);
}

function initDarkMode() {
    const darkToggle = document.getElementById('darkToggle');
    if (!darkToggle) {
        // darkToggle no existe en esta página
        return;
    }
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
    
    if (!window.PushNotifications) {
        if (btn) btn.style.display = 'none';
        return;
    }
    
    const isSubscribed = window.PushNotifications.isSubscribed;
    
    if (btn) {
        if (isSubscribed) { btn.classList.add('active'); btn.classList.remove('pending'); }
        else { btn.classList.remove('active'); btn.classList.add('pending'); }
    }
    
    if (status) {
        if (isSubscribed) {
            status.className = 'notification-status enabled';
            status.innerHTML = '<i class="fas fa-check-circle"></i><span>Notificaciones activadas</span>';
        } else {
            status.className = 'notification-status disabled';
            status.innerHTML = '<i class="fas fa-bell-slash"></i><span>Notificaciones desactivadas</span>';
        }
    }
    
    if (message) {
        message.textContent = isSubscribed ? 'RecibirÃ¡s alertas cuando te asignen nuevas tareas.' : 'Activa las notificaciones para recibir alertas cuando te asignen nuevas tareas.';
    }
    
    if (toggleBtn) {
        if (isSubscribed) {
            toggleBtn.innerHTML = '<i class="fas fa-bell-slash"></i> Desactivar';
            toggleBtn.className = 'btn btn-secondary';
        } else {
            toggleBtn.innerHTML = '<i class="fas fa-bell"></i> Activar';
            toggleBtn.className = 'btn btn-primary';
        }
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
        showToast('Error al cambiar notificaciones', 'error');
    } finally {
        if (toggleBtn) { toggleBtn.disabled = false; updateNotificationUI(); }
    }
}

document.addEventListener('click', function(e) {
    // Solo cerrar si haces click DIRECTAMENTE en el overlay, no en el contenido
    if (e.target.id === 'completeModal' && e.target.classList.contains('modal-overlay')) closeCompleteModal();
    if (e.target.id === 'notificationModal' && e.target.classList.contains('notification-modal')) closeNotificationModal();
});

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') { closeCompleteModal(); closeNotificationModal(); }
});
</script>

<!-- Chat Widget HTML & Styles -->
<style>
.chat-widget { position: fixed; right: 18px; bottom: 90px; z-index: 2200; font-family: inherit; width: 360px; max-width: calc(100vw - 40px); }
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
        <div id="chatSupervisorSelector" class="chat-conversations">
            <div class="chat-empty">Cargando supervisores...</div>
        </div>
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

<script src="assets/js/chat-widget.js?v=<?php echo time(); ?>"></script>

<!-- 🔔 Real-time Task Notifications via HTTP Polling -->
<script src="assets/js/notification-client-polling.js?v=<?php echo time(); ?>"></script>
<script src="assets/js/task-notifications.js?v=<?php echo time(); ?>"></script>

<script>
// Debug: Verificar estado de notificaciones
window.debugNotifications = function() {
    console.group('[DEBUG] Estado de Notificaciones');
    console.log('CAMARISTA_ID:', window.CAMARISTA_ID);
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

console.log('[mis_tareas.php] ✓ Scripts cargados');
console.log('💡 Ejecuta window.debugNotifications() en la consola para ver el estado');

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
        indicator.textContent = '⚠️ Conectando notificaciones... (ID: ' + window.CAMARISTA_ID + ')';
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