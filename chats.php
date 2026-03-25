<?php
/**
 * chats.php - Refactorizado con TemplateHelper
 * Usa el layout base centralizado y navbar global
 */

require_once __DIR__ . '/includes/Auth.php';
require_once __DIR__ . '/includes/Config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/TemplateHelper.php';

$auth = Auth::getInstance();
$auth->requireAuth('login.php');

$user = $auth->getUser();
$isAdmin = $auth->isAdmin();
$isSupervisor = $auth->isSupervisor();
$isCamarista = $auth->isCamarista();
$currentPage = 'chats';

// Obtener nombre del sistema
$config = Config::getInstance();
$sistemaNombre = $config->get('sistema_nombre', 'Aureo');

// Iniciar captura de contenido
ob_start();
?>
<div class="chat-container">
    <!-- Sidebar de conversaciones -->
    <div class="chat-sidebar" id="chatSidebar">
        <div class="chat-header">
            <div class="d-flex justify-content-between align-items-center">
                <h5 class="m-0">Mensajes</h5>
                <div>
                    <button class="btn btn-sm btn-light" id="btnNewChat" title="Nuevo chat">
                        <i class="fas fa-pen-square"></i>
                    </button>
                    <?php if ($isAdmin || $isSupervisor): ?>
                    <button class="btn btn-sm btn-warning" id="btnSendMassive" title="Enviar mensaje a todos" style="margin-left:8px;">
                        <i class="fas fa-bullhorn"></i> Enviar a todos
                    </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="chat-search">
            <input type="text" class="form-control" id="searchConversations" placeholder="Buscar...">
        </div>

        <div class="chat-list" id="chatList">
            <div class="empty-state">
                <i class="fas fa-comments"></i>
                <p>No hay conversaciones</p>
            </div>
        </div>
    </div>

    <!-- Área principal de chat -->
    <div class="chat-main">
        <div id="noConversation" class="no-conversation">
            <i class="fas fa-comments"></i>
            <p>Selecciona una conversación para empezar</p>
        </div>

        <div id="chatWindow" style="display: none; flex: 1; display: flex; flex-direction: column;">
            <div class="chat-top">
                <div>
                    <h6 class="m-0"><span id="chatPersonName"></span> <span id="chatPersonRole" class="chat-role"></span></h6>
                </div>
                <button class="btn btn-sm btn-light" id="btnCloseChat" style="display: none;">
                    <i class="fas fa-times"></i>
                </button>
            </div>

            <div class="chat-messages" id="chatMessages"></div>

            <div class="chat-input-area">
                <textarea class="message-input" id="messageInput" placeholder="Escribe un mensaje..." rows="1"></textarea>
                <button class="btn-send" id="btnSendMessage" title="Enviar">
                    <i class="fas fa-paper-plane"></i>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal para nuevos chats -->
<div class="modal fade" id="newChatModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Nuevo mensaje</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="usersListContainer">
                    <div class="text-center">
                        <div class="loading-spinner"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal para mensaje masivo -->
<div class="modal fade" id="massiveMessageModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Enviar mensaje a todos los usuarios activos</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <textarea class="form-control" id="massiveMessageContent" rows="3" placeholder="Escribe el mensaje a enviar..."></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-warning" id="btnSendMassiveConfirm"><i class="fas fa-paper-plane"></i> Enviar</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/chat.js?v=<?php echo time(); ?>"></script>

<script>
// Dark Mode Toggle
document.addEventListener('DOMContentLoaded', function() {
    const darkToggle = document.getElementById('darkToggle');
    if (darkToggle) {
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
    }

    // Mensaje masivo solo para admin/supervisor
    const btnSendMassive = document.getElementById('btnSendMassive');
    const massiveMessageModal = document.getElementById('massiveMessageModal');
    const btnSendMassiveConfirm = document.getElementById('btnSendMassiveConfirm');
    const massiveMessageContent = document.getElementById('massiveMessageContent');
    let bsMassiveModal = null;
    if (btnSendMassive && massiveMessageModal) {
        btnSendMassive.addEventListener('click', function() {
            if (!bsMassiveModal) bsMassiveModal = new bootstrap.Modal(massiveMessageModal);
            massiveMessageContent.value = '';
            bsMassiveModal.show();
        });
    }
    if (btnSendMassiveConfirm) {
        btnSendMassiveConfirm.addEventListener('click', function() {
            const msg = massiveMessageContent.value.trim();
            if (!msg) {
                massiveMessageContent.classList.add('is-invalid');
                return;
            }
            massiveMessageContent.classList.remove('is-invalid');
            btnSendMassiveConfirm.disabled = true;
            btnSendMassiveConfirm.innerHTML = '<span class="loading-spinner"></span> Enviando...';
            fetch('api/chat/enviar_a_todos.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ contenido: msg })
            })
            .then(r => r.json())
            .then(data => {
                btnSendMassiveConfirm.disabled = false;
                btnSendMassiveConfirm.innerHTML = '<i class="fas fa-paper-plane"></i> Enviar';
                if (data.success) {
                    bsMassiveModal.hide();
                    alert('Mensaje enviado a ' + data.enviados + ' usuarios activos.');
                } else {
                    alert('Error: ' + (data.error || 'No se pudo enviar el mensaje.'));
                }
            })
            .catch(() => {
                btnSendMassiveConfirm.disabled = false;
                btnSendMassiveConfirm.innerHTML = '<i class="fas fa-paper-plane"></i> Enviar';
                alert('Error de red al enviar el mensaje.');
            });
        });
    }
});
</script>

<?php
$content = ob_get_clean();

// Establecer ID del usuario actual para el chat
$inlineScripts = 'window.currentUserId = ' . intval($user['id']) . ';';

// Renderizar con template base
TemplateHelper::layout('base', [
    'pageTitle' => 'Mensajes - ' . htmlspecialchars($sistemaNombre),
    'currentPage' => 'chats',
    'auth' => $auth,
    'content' => $content,
    'inlineScripts' => $inlineScripts,
    'userId' => $user['id']
]);
?>
