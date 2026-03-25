/**
 * assets/js/app.js - JavaScript unificado del sistema Housekeeping
 */

// ==================== DARK MODE ====================
function initDarkMode() {
    const darkBtn = document.getElementById('darkToggle');
    if (!darkBtn) return;
    
    function updateDarkIcon() {
        const icon = darkBtn.querySelector('i');
        if (icon) {
            icon.className = document.body.classList.contains('dark') 
                ? 'fa-solid fa-sun' 
                : 'fa-solid fa-moon';
        }
    }
    
    // Aplicar estado guardado
    if (localStorage.getItem('dark') === '1') {
        document.body.classList.add('dark');
    }
    updateDarkIcon();
    
    // Toggle
    darkBtn.addEventListener('click', function(e) {
        e.preventDefault();
        document.body.classList.toggle('dark');
        localStorage.setItem('dark', document.body.classList.contains('dark') ? '1' : '0');
        updateDarkIcon();
    });
}

// ==================== MODALS ====================
function openModal(id) {
    const modal = document.getElementById(id);
    if (modal) modal.classList.add('active');
}

function closeModal(id) {
    const modal = document.getElementById(id);
    if (modal) modal.classList.remove('active');
}

// Cerrar modales al hacer clic fuera
function initModals() {
    document.querySelectorAll('.modal-overlay').forEach(function(m) {
        m.addEventListener('click', function(e) {
            if (e.target === m) {
                closeModal(m.id);
            }
        });
    });
    
    // Cerrar con ESC
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('.modal-overlay.active').forEach(function(m) {
                closeModal(m.id);
            });
        }
    });
}

// ==================== TOASTS ====================
function showToast(message, type) {
    type = type || 'success';
    const toast = document.createElement('div');
    toast.className = 'toast ' + type;
    toast.textContent = message;
    document.body.appendChild(toast);
    
    setTimeout(function() {
        toast.style.animation = 'slideOutRight 0.3s ease forwards';
        setTimeout(function() {
            toast.remove();
        }, 300);
    }, 3000);
}

// Agregar animación de salida
if (!document.getElementById('toast-animation-style')) {
    const style = document.createElement('style');
    style.id = 'toast-animation-style';
    style.textContent = '@keyframes slideOutRight{to{transform:translateX(100%);opacity:0;}}';
    document.head.appendChild(style);
}

// ==================== TABS ====================
function showTab(tabName) {
    document.querySelectorAll('.tab').forEach(function(t) {
        t.classList.remove('active');
    });
    document.querySelectorAll('.tab-content').forEach(function(c) {
        c.classList.remove('active');
    });
    
    const tabBtn = document.querySelector('.tab[onclick*="' + tabName + '"]');
    const tabContent = document.getElementById('tab-' + tabName);
    
    if (tabBtn) tabBtn.classList.add('active');
    if (tabContent) tabContent.classList.add('active');
}

// ==================== UTILITIES ====================
function escapeHtml(text) {
    if (text === null || text === undefined) return '';
    const div = document.createElement('div');
    div.textContent = String(text);
    return div.innerHTML;
}

function formatDate(dateStr) {
    if (!dateStr) return '';
    const date = new Date(dateStr);
    return date.toLocaleDateString('es-ES', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric'
    });
}

function formatTime(timeStr) {
    if (!timeStr) return '';
    return timeStr.substring(0, 5);
}

function formatDateTime(dateTimeStr) {
    if (!dateTimeStr) return '';
    const date = new Date(dateTimeStr);
    return date.toLocaleDateString('es-ES', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
		hour12: false
    });
}

// ==================== API HELPERS ====================
function apiGet(url) {
    return fetch(url)
        .then(function(response) {
            if (!response.ok) throw new Error('Error de red');
            return response.json();
        });
}

function apiPost(url, data) {
    return fetch(url, {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify(data)
    })
    .then(function(response) {
        if (!response.ok) throw new Error('Error de red');
        return response.json();
    });
}

function apiPut(url, data) {
    data._method = 'PUT';
    return apiPost(url, data);
}

function apiDelete(url, id) {
    return fetch(url, {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: '_method=DELETE&id=' + id
    })
    .then(function(response) {
        if (!response.ok) throw new Error('Error de red');
        return response.json();
    });
}

// ==================== INITIALIZATION ====================
document.addEventListener('DOMContentLoaded', function() {
    initDarkMode();
    initModals();
});

// Export for use in other scripts
window.HK = {
    openModal: openModal,
    closeModal: closeModal,
    showToast: showToast,
    showTab: showTab,
    escapeHtml: escapeHtml,
    formatDate: formatDate,
    formatTime: formatTime,
    formatDateTime: formatDateTime,
    apiGet: apiGet,
    apiPost: apiPost,
    apiPut: apiPut,
    apiDelete: apiDelete
};