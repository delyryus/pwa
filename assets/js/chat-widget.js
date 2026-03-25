/**
 * Chat Widget - Sistema de mensajería flotante
 * Se integra en cualquier página para permitir chat con supervisores
 */

// Variables globales
const CHAT_API = 'api/chat';
const LOGGED_USER_ID = typeof window.LOGGED_USER_ID !== 'undefined' ? window.LOGGED_USER_ID : 0;

let chatState = {
    open: false,
    currentConversationId: null,
    currentSupervisorId: null,
    conversations: [],
    supervisors: [],
    messageRefreshInterval: null
};

function initChatWidget() {
    // Verificar que los elementos existan
    const toggleBtn = document.getElementById('chatToggle');
    const closeBtn = document.getElementById('chatClose');
    const refreshBtn = document.getElementById('chatRefresh');
    const sendBtn = document.getElementById('chatSend');
    const input = document.getElementById('chatInput');
    
    if (!toggleBtn || !closeBtn || !refreshBtn) {
        console.warn('Chat widget: elementos no encontrados');
        return;
    }

    // Event listeners
    toggleBtn.addEventListener('click', toggleChat);
    closeBtn.addEventListener('click', () => toggleChat(false));
    refreshBtn.addEventListener('click', () => {
        if (chatState.currentConversationId) loadMessages(chatState.currentConversationId);
    });
    
    // Botón de volver a supervisores (si existe)
    const backBtn = document.getElementById('chatBackBtn');
    if (backBtn) {
        backBtn.addEventListener('click', backToSupervisors);
    }
    
    // Enviar mensaje
    if (sendBtn && input) {
        sendBtn.addEventListener('click', sendMessage);
        input.addEventListener('keypress', (e) => {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                sendMessage();
            }
        });
    }
    
    loadSupervisors();
    
    // Polling de mensajes cuando hay conversación abierta
    setInterval(() => {
        if (chatState.currentConversationId) {
            loadMessages(chatState.currentConversationId);
        }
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
        .then(r => {
            if (!r.ok) {
                // Silenciosamente ignorar errores 404 u otros
                return null;
            }
            return r.json();
        })
        .then(data => {
            if (!data || !data.success) return;
            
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
        })
        .catch(e => {
            // Silenciosamente ignorar errores de conexión
            // console.error('Error actualizando notificaciones:', e);
        });
}

function toggleChat(open) {
    const panel = document.getElementById('chatPanel');
    if (!panel) return;
    
    chatState.open = open !== undefined ? open : !chatState.open;
    panel.classList.toggle('show', chatState.open);
    
    if (chatState.open) {
        loadSupervisors();
    }
}

function loadSupervisors() {
    const selector = document.getElementById('chatSupervisorSelector');
    if (!selector) return;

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
            
            // Agregar event listeners a los supervisores
            document.querySelectorAll('#chatSupervisorSelector .chat-conversation').forEach(el => {
                el.addEventListener('click', function() {
                    const id = parseInt(this.getAttribute('data-supervisor-id'));
                    const name = this.getAttribute('data-supervisor-name');
                    openSupervisorChat(id, name);
                });
            });
        })
        .catch(e => {
            // Silenciosamente ignorar errores
            // console.error('Error cargando supervisores:', e);
        });
}

function openSupervisorChat(supervisorId, supervisorName) {
    chatState.currentSupervisorId = supervisorId;
    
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
        if (!data || !data.success || !data.conversacion_id) return;
        
        chatState.currentConversationId = data.conversacion_id;
        
        const headerTitle = document.querySelector('.chat-header-title');
        if (headerTitle) {
            headerTitle.textContent = supervisorName || 'Chat';
        }
        
        const selectorView = document.getElementById('chatSupervisorSelector');
        const convView = document.getElementById('chatConversationView');
        
        if (selectorView) selectorView.style.display = 'none';
        if (convView) convView.style.display = 'flex';
        
        loadMessages(chatState.currentConversationId);
        markConversationAsRead(data.conversacion_id);
    })
    .catch(e => {
        // Silenciosamente ignorar errores
        // console.error('Error abriendo conversación:', e);
    });
}

function markConversationAsRead(conversacionId) {
    fetch(CHAT_API + '/marcar-notificaciones-leidas.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ conversacion_id: conversacionId })
    })
    .then(r => {
        if (!r.ok) return null;
        return r.json();
    })
    .then(data => {
        if (data && data.success) {
            updateNotificationBadge();
        }
    })
    .catch(e => {
        // Silenciosamente ignorar errores
        // console.error('Error marcando notificaciones como leídas:', e);
    });
}

function backToSupervisors() {
    chatState.currentConversationId = null;
    chatState.currentSupervisorId = null;
    
    const selectorView = document.getElementById('chatSupervisorSelector');
    const convView = document.getElementById('chatConversationView');
    const headerTitle = document.querySelector('.chat-header-title');
    
    if (selectorView) selectorView.style.display = 'block';
    if (convView) convView.style.display = 'none';
    if (headerTitle) headerTitle.textContent = 'Mensajes';
    
    loadSupervisors();
}

function loadMessages(conversacionId) {
    const box = document.getElementById('chatMessages');
    if (!box) return;

    fetch(CHAT_API + '/mensajes.php?conversacion_id=' + conversacionId)
        .then(r => {
            if (!r.ok) return null;
            return r.json();
        })
        .then(data => {
            if (!data || !data.success) {
                box.innerHTML = '<div class="chat-empty">Sin mensajes</div>';
                return;
            }
            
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
        })
        .catch(e => {
            // Silenciosamente ignorar errores
            // console.error('Error cargando mensajes:', e);
        });
}

function sendMessage() {
    const input = document.getElementById('chatInput');
    if (!input) return;
    
    const text = (input.value || '').trim();
    if (!text || !chatState.currentConversationId) return;

    const btn = document.getElementById('chatSend');
    if (btn) btn.disabled = true;

    fetch(CHAT_API + '/enviar.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            conversacion_id: chatState.currentConversationId,
            contenido: text
        })
    })
    .then(r => {
        if (!r.ok) return null;
        return r.json();
    })
    .then(data => {
        if (data && data.success) {
            input.value = '';
            loadMessages(chatState.currentConversationId);
        }
    })
    .catch(e => {
        // Silenciosamente ignorar errores
        // console.error('Error enviando:', e);
    })
    .finally(() => {
        if (btn) btn.disabled = false;
    });
}

function escapeHtml(s) {
    if (!s) return '';
    const map = {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'};
    return String(s).replace(/[&<>"']/g, m => map[m]);
}

// Inicializar cuando el DOM esté listo
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initChatWidget);
} else {
    initChatWidget();
}
