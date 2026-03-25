/**
 * chat.js - Lógica de chats para web y PWA
 */

class ChatApp {
    constructor() {
        this.currentConversation = null;
        this.conversations = [];
        this.messageRefreshInterval = null;
        this.conversationRefreshInterval = null;
        this.pollInterval = 3000; // 3 segundos
        this.init();
    }

    init() {
        this.setupEventListeners();
        this.loadConversations();
        this.setupPolling();
        this.registerServiceWorkerUpdates();
    }

    setupEventListeners() {
        // Botones principales
        document.getElementById('btnNewChat').addEventListener('click', () => this.showNewChatModal());
        document.getElementById('btnSendMessage').addEventListener('click', () => this.sendMessage());
        document.getElementById('btnCloseChat').addEventListener('click', () => this.closeChat());

        // Entrada de mensajes
        const messageInput = document.getElementById('messageInput');
        messageInput.addEventListener('keypress', (e) => {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                this.sendMessage();
            }
        });

        // Auto-ajustar altura del textarea
        messageInput.addEventListener('input', () => {
            messageInput.style.height = 'auto';
            messageInput.style.height = Math.min(messageInput.scrollHeight, 120) + 'px';
        });

        // Búsqueda de conversaciones
        document.getElementById('searchConversations').addEventListener('input', (e) => {
            this.filterConversations(e.target.value);
        });
    }

    async loadConversations() {
        try {
            const response = await fetch('api/chat/conversaciones.php');
            const data = await response.json();

            if (data.success) {
                this.conversations = data.conversaciones;
                this.renderConversations();
                this.updateBadge(data.estadisticas);
            }
        } catch (error) {
            console.error('Error cargando conversaciones:', error);
        }
    }

    renderConversations() {
        const chatList = document.getElementById('chatList');
        const searchTerm = document.getElementById('searchConversations').value.toLowerCase();

        const filtered = this.conversations.filter(conv =>
            `${conv.otro_nombre} ${conv.otro_apellido}`.toLowerCase().includes(searchTerm)
        );

        if (filtered.length === 0) {
            chatList.innerHTML = `
                <div class="empty-state">
                    <i class="fas fa-comments"></i>
                    <p>${searchTerm ? 'No encontrado' : 'No hay conversaciones'}</p>
                </div>
            `;
            return;
        }

        chatList.innerHTML = filtered.map(conv => `
            <div class="chat-item ${this.currentConversation?.id === conv.id ? 'active' : ''}" 
                 data-id="${conv.id}" onclick="chatApp.selectConversation(${conv.id})">
                <div class="chat-item-header">
                    <div class="chat-item-name">${this.escapeHtml(conv.otro_nombre)} ${this.escapeHtml(conv.otro_apellido)}</div>
                    ${conv.no_leidos > 0 ? `<span class="chat-item-unread">${conv.no_leidos}</span>` : ''}
                </div>
                <div class="chat-role">${this.formatRole(conv.otro_rol)}</div>
                <div class="chat-item-preview">${this.escapeHtml(conv.ultimo_mensaje || '(sin mensajes)')}</div>
                ${conv.fecha_ultimo_mensaje ? `<div class="chat-item-time">${this.formatTime(conv.fecha_ultimo_mensaje)}</div>` : ''}
            </div>
        `).join('');
    }

    filterConversations(searchTerm) {
        this.renderConversations();
    }

    async selectConversation(conversacionId) {
        try {
            console.log('Buscando conversación:', conversacionId);
            console.log('Conversaciones disponibles:', this.conversations.map(c => c.id));
            
            const conversacion = this.conversations.find(c => c.id === conversacionId);
            if (!conversacion) {
                console.warn('Conversación no encontrada. ID buscado:', conversacionId);
                console.warn('Conversaciones en lista:', this.conversations);
                return;
            }

            this.currentConversation = conversacion;
            document.getElementById('noConversation').style.display = 'none';
            document.getElementById('chatWindow').style.display = 'flex';

            // Actualizar header
            document.getElementById('chatPersonName').textContent = 
                `${this.escapeHtml(conversacion.otro_nombre)} ${this.escapeHtml(conversacion.otro_apellido)}`;
            document.getElementById('chatPersonRole').textContent = this.formatRole(conversacion.otro_rol);

            console.log('Conversación seleccionada:', conversacion.id);
            this.renderConversations();
            await this.loadMessages();

            // Auto-refresh de mensajes
            clearInterval(this.messageRefreshInterval);
            this.messageRefreshInterval = setInterval(() => this.loadMessages(), this.pollInterval);
        } catch (error) {
            console.error('Error seleccionando conversación:', error);
        }
    }

    async loadMessages() {
        if (!this.currentConversation) return;

        try {
            const url = `api/chat/mensajes.php?conversacion_id=${this.currentConversation.id}&limit=50`;
            const response = await fetch(url);
            const data = await response.json();

            if (data.success) {
                this.renderMessages(data.mensajes);
                this.scrollToBottom();
            }
        } catch (error) {
            console.error('Error cargando mensajes:', error);
        }
    }

    renderMessages(mensajes) {
        const chatMessages = document.getElementById('chatMessages');
        
        if (mensajes.length === 0) {
            chatMessages.innerHTML = `
                <div class="empty-state">
                    <p>No hay mensajes en esta conversación</p>
                </div>
            `;
            return;
        }

        const userId = this.getUserId();
        
        chatMessages.innerHTML = mensajes.map((msg, index) => {
            const isOwn = msg.remitente_id == userId;
            const showTime = index === 0 || 
                this.formatTime(mensajes[index - 1].fecha_envio) !== this.formatTime(msg.fecha_envio);
            
            // Nombre completo del remitente
            const senderName = `${this.escapeHtml(msg.nombre || '')} ${this.escapeHtml(msg.apellido || '')}`.trim();

            return `
                <div class="message-group">
                    ${showTime ? `<div class="message-date">${this.formatDateTime(msg.fecha_envio)}</div>` : ''}
                    <div class="message-wrapper ${isOwn ? 'own' : 'other'}">
                        <div class="message-sender">${senderName}</div>
                        <div class="message ${isOwn ? 'own' : 'other'}">
                            <div class="message-bubble">${this.escapeHtml(msg.contenido)}</div>
                            <div class="message-time">${this.formatTime(msg.fecha_envio)}</div>
                        </div>
                    </div>
                </div>
            `;
        }).join('');
        
        // Scroll al final
        setTimeout(() => this.scrollToBottom(), 0);
    }

    async sendMessage() {
        const input = document.getElementById('messageInput');
        const contenido = input.value.trim();

        if (!contenido || !this.currentConversation) return;

        const button = document.getElementById('btnSendMessage');
        button.disabled = true;
        const originalContent = button.innerHTML;

        try {
            button.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
            
            const response = await fetch('api/chat/enviar.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    conversacion_id: this.currentConversation.id,
                    contenido: contenido
                })
            });

            const data = await response.json();

            if (data.success) {
                input.value = '';
                input.style.height = 'auto';
                // Cargar mensajes y conversaciones inmediatamente
                await Promise.all([
                    this.loadMessages(),
                    this.loadConversations()
                ]);
            } else {
                console.error('Error enviando mensaje:', data.error);
                alert('Error: ' + (data.error || 'No se pudo enviar el mensaje'));
            }
        } catch (error) {
            console.error('Error enviando mensaje:', error);
            alert('Error al enviar el mensaje. Verifica tu conexión.');
        } finally {
            button.disabled = false;
            button.innerHTML = originalContent;
        }
    }

    async showNewChatModal() {
        const modal = new bootstrap.Modal(document.getElementById('newChatModal'));
        await this.loadUsersList();
        modal.show();
    }

    async loadUsersList() {
        const container = document.getElementById('usersListContainer');
        container.innerHTML = '<div class="text-center"><div class="loading-spinner"></div></div>';

        try {
            const response = await fetch('api/chat/usuarios.php');
            const data = await response.json();

            if (data.success) {
                const users = data.usuarios;
                const hasConversation = (id) => users.find(u => u.id === id)?.tiene_conversacion > 0;

                container.innerHTML = `
                    <div class="list-group">
                        ${users.map(user => `
                            <div class="list-group-item">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="m-0">${this.escapeHtml(user.nombre)} ${this.escapeHtml(user.apellido)}</h6>
                                        <small class="text-muted">${this.formatRole(user.rol)}</small>
                                    </div>
                                    <button class="btn btn-sm btn-primary" onclick="chatApp.openChat(${user.id})">
                                        ${hasConversation(user.id) ? 'Abrir' : 'Iniciar'}
                                    </button>
                                </div>
                            </div>
                        `).join('')}
                    </div>
                `;
            }
        } catch (error) {
            console.error('Error cargando usuarios:', error);
            container.innerHTML = '<div class="alert alert-danger">Error al cargar usuarios</div>';
        }
    }

    async openChat(userId) {
        try {
            const response = await fetch('api/chat/abrir.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ usuario_id: userId })
            });

            // Validar que la respuesta sea OK
            if (!response.ok) {
                console.error('Response status:', response.status, response.statusText);
                const errorText = await response.text();
                console.error('Response body:', errorText);
                alert('Error del servidor: ' + response.status);
                return;
            }

            const data = await response.json();
            console.log('Chat abierto exitosamente:', data);

            if (data.success) {
                // Cerrar modal de nuevo chat
                const modal = bootstrap.Modal.getInstance(document.getElementById('newChatModal'));
                if (modal) modal.hide();
                
                // Recargar conversaciones
                console.log('Cargando conversaciones...');
                await this.loadConversations();
                
                // Esperar un poco para asegurar que se cargó
                await new Promise(resolve => setTimeout(resolve, 500));
                
                // Verificar que la conversación está en la lista
                const conversacionEncontrada = this.conversations.find(c => c.id === data.conversacion_id);
                if (conversacionEncontrada) {
                    console.log('Conversación encontrada, seleccionando:', data.conversacion_id);
                    this.selectConversation(data.conversacion_id);
                } else {
                    console.warn('Conversación no encontrada en lista, recargando en 1 segundo...');
                    // Si no está en la lista, esperar un poco más y volver a intentar
                    await new Promise(resolve => setTimeout(resolve, 1000));
                    await this.loadConversations();
                    const conversacionEncontrada2 = this.conversations.find(c => c.id === data.conversacion_id);
                    if (conversacionEncontrada2) {
                        this.selectConversation(data.conversacion_id);
                    } else {
                        console.error('Conversación no encontrada después de reintentar');
                        alert('Error: No se pudo cargar la conversación creada');
                    }
                }
            } else {
                alert('Error: ' + (data.error || 'Error desconocido al abrir chat'));
                console.error('Error response:', data);
            }
        } catch (error) {
            console.error('Error abriendo chat:', error);
            alert('Error al abrir chat: ' + error.message);
        }
    }

    closeChat() {
        this.currentConversation = null;
        document.getElementById('chatWindow').style.display = 'none';
        document.getElementById('noConversation').style.display = 'flex';
        clearInterval(this.messageRefreshInterval);
    }

    scrollToBottom() {
        const messagesContainer = document.getElementById('chatMessages');
        messagesContainer.scrollTop = messagesContainer.scrollHeight;
    }

    setupPolling() {
        // Refrescar conversaciones cada 5 segundos
        setInterval(() => this.loadConversations(), 5000);
    }

    registerServiceWorkerUpdates() {
        // Si estamos en PWA, registrar para actualizar chats
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.addEventListener('message', (event) => {
                if (event.data.type === 'NEW_CHAT_MESSAGE') {
                    this.loadConversations();
                    if (this.currentConversation?.id === event.data.conversacion_id) {
                        this.loadMessages();
                    } else {
                        // Mostrar notificación
                        this.showNotification(event.data);
                    }
                }
            });
        }
    }

    showNotification(data) {
        if ('Notification' in window && Notification.permission === 'granted') {
            new Notification('Nuevo mensaje', {
                body: data.preview,
                icon: 'assets/icons/icon-192x192.png',
                tag: 'chat-' + data.conversacion_id
            });
        }
    }

    updateBadge(estadisticas) {
        // Actualizar PWA Badge
        if ('setAppBadge' in navigator) {
            if (estadisticas.mensajes_sin_leer > 0) {
                navigator.setAppBadge(estadisticas.mensajes_sin_leer);
            } else {
                navigator.clearAppBadge();
            }
        }

        // Actualizar badge en navbar - link Mensajes
        const navBadge = document.getElementById('chatNotificationBadge');
        if (navBadge) {
            if (estadisticas.mensajes_sin_leer > 0) {
                navBadge.textContent = estadisticas.mensajes_sin_leer;
                navBadge.style.display = 'inline-flex';
            } else {
                navBadge.style.display = 'none';
            }
        }

        // Actualizar badge en campanita
        const bellBadge = document.getElementById('notificationBadge');
        if (bellBadge) {
            if (estadisticas.mensajes_sin_leer > 0) {
                bellBadge.textContent = estadisticas.mensajes_sin_leer;
                bellBadge.style.display = 'inline-flex';
            } else {
                bellBadge.style.display = 'none';
            }
        }
    }

    // Utilidades
    getUserId() {
        // Obtener del data attribute en el body o desde variable global
        return window.currentUserId || 
               document.body.getAttribute('data-user-id') || 
               document.querySelector('[data-user-id]')?.getAttribute('data-user-id');
    }

    formatRole(role) {
        const roleMap = {
            'admin': 'Administrador',
            'supervisor': 'Supervisor',
            'camarista': 'Camarista',
            'mantenimiento': 'Mantenimiento',
            'recepcion': 'Recepción'
        };
        return roleMap[role] || role;
    }

    formatTime(dateString) {
        const date = new Date(dateString);
        const now = new Date();
        const diff = now - date;
        const minutes = Math.floor(diff / 60000);
        const hours = Math.floor(diff / 3600000);
        const days = Math.floor(diff / 86400000);

        if (minutes < 1) return 'Ahora';
        if (minutes < 60) return `${minutes}m`;
        if (hours < 24) return `${hours}h`;
        if (days < 7) return date.toLocaleDateString('es-AR', { weekday: 'short' });

        return date.toLocaleDateString('es-AR', { month: 'short', day: 'numeric' });
    }

    formatDateTime(dateString) {
        const date = new Date(dateString);
        return date.toLocaleDateString('es-AR', { 
            weekday: 'long', 
            year: 'numeric', 
            month: 'long', 
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        });
    }

    escapeHtml(text) {
        // Handle null, undefined, or non-string values
        if (!text || typeof text !== 'string') {
            return '';
        }
        const map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        };
        return text.replace(/[&<>"']/g, m => map[m]);
    }
}

// Inicializar cuando el DOM esté listo
document.addEventListener('DOMContentLoaded', () => {
    window.chatApp = new ChatApp();
});
