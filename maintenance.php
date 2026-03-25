<?php
/**
 * maintenance.php - Gestión de Tickets de Mantenimiento
 * REFACTORIZADO: Template system con ob_start() buffer
 */

require_once __DIR__ . '/includes/Auth.php';
require_once __DIR__ . '/includes/Config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/TemplateHelper.php';

$auth = Auth::getInstance();
$auth->requireAuth('login.php');

if (!$auth->isSupervisor() && !$auth->isAdmin()) {
    header('Location: index.php');
    exit;
}

$config = Config::getInstance();
$db = Database::getInstance();
$user = $auth->getUser();

// Obtener códigos de mantenimiento
$codigos = $db->fetchAll(
    "SELECT id, codigo, descripcion, categoria, tiempo_estimado, activo 
     FROM codigos_mantenimiento 
     WHERE activo = 1 
     ORDER BY categoria, codigo"
);

// Obtener técnicos desde la tabla tecnicos_mantenimiento
$tecnicos = $db->fetchAll(
    "SELECT id, nombre, apellido, email, activo 
     FROM tecnicos_mantenimiento 
     WHERE activo = 1 
     ORDER BY nombre, apellido"
);

$sistemaNombre = $config->get('sistema_nombre', 'Aureo');
$isAdmin = $auth->isAdmin();
$isSupervisor = $auth->isSupervisor();

// Start buffering content
ob_start();
?>

    <!-- MAIN CONTAINER -->
    <div class="main-container">
        <div class="page-header">
            <h1 class="page-title"><i class="fas fa-wrench"></i> Mantenimiento</h1>
            <div class="header-actions">
                <select id="filterStatus" class="filter-select">
                    <option value="">Todos los estados</option>
                    <option value="UNRESOLVED">Pendientes</option>
                    <option value="RESOLVED">Resueltos</option>
                </select>
                <input type="text" id="filterRoom" class="filter-input" placeholder="Buscar habitación...">
                <button class="btn btn-primary" onclick="openModal('createModal')"><i class="fas fa-plus"></i> Nuevo Ticket</button>
                <button class="btn btn-secondary" onclick="loadTickets()"><i class="fas fa-sync-alt"></i></button>
            </div>
        </div>

        <div class="summary-stats">
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-clipboard-list"></i></div>
                <div class="stat-content">
                    <div class="stat-value" id="statTotal">0</div>
                    <div class="stat-label">Total Tickets</div>
                </div>
            </div>
            <div class="stat-card warning">
                <div class="stat-icon"><i class="fas fa-clock"></i></div>
                <div class="stat-content">
                    <div class="stat-value" id="statPending">0</div>
                    <div class="stat-label">Pendientes</div>
                </div>
            </div>
            <div class="stat-card info">
                <div class="stat-icon"><i class="fas fa-spinner"></i></div>
                <div class="stat-content">
                    <div class="stat-value" id="statInProgress">0</div>
                    <div class="stat-label">En Progreso</div>
                </div>
            </div>
            <div class="stat-card success">
                <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
                <div class="stat-content">
                    <div class="stat-value" id="statResolved">0</div>
                    <div class="stat-label">Resueltos</div>
                </div>
            </div>
        </div>

        <div class="section-header">
            <h3><i class="fas fa-exclamation-circle"></i> Tickets Pendientes</h3>
            <span class="section-badge" id="pendingCount">0</span>
        </div>
        <div class="tickets-grid" id="pendingContainer">
            <div class="loading-state"><i class="fas fa-spinner"></i><div>Cargando tickets...</div></div>
        </div>

        <div class="section-header resolved">
            <h3><i class="fas fa-check-circle"></i> Historial de Resueltos</h3>
            <span class="section-badge" id="resolvedCount">0</span>
        </div>
        <div class="tickets-grid" id="resolvedContainer">
            <div class="loading-state"><i class="fas fa-spinner"></i><div>Cargando historial...</div></div>
        </div>
    </div>
    </div>

    <script>
    let allTickets = [];
    let pendingTickets = [];
    let resolvedTickets = [];
    
    // Datos precargados desde PHP
    const codigosData = <?php echo json_encode($codigos ?? []); ?>;
    const tecnicosData = <?php echo json_encode($tecnicos ?? []); ?>;
        // Variable para rastrear si está cargando datos
    let isLoadingFormData = false;
        console.log('📋 Códigos cargados:', codigosData.length);
    console.log('👷 Técnicos cargados:', tecnicosData.length);
    console.log('📋 Códigos completos:', codigosData);
    console.log('👷 Técnicos completos:', tecnicosData);

    document.addEventListener('DOMContentLoaded', function() {
        loadTickets();
        loadRoomsDropdown();
        document.getElementById('filterStatus').addEventListener('change', filterAndRender);
        document.getElementById('filterRoom').addEventListener('input', filterAndRender);
        initDarkMode();
        initializeModalListeners();
    });

    // =============================================
    // MODAL FUNCIONES
    // =============================================
    function openModal(modalId) {
        console.log(`📱 Abriendo modal: ${modalId}`);
        const modal = document.getElementById(modalId);
        console.log('Modal encontrado:', !!modal);
        
        if (modal) {
            modal.classList.add('active');
            
            // Si es el modal de crear ticket, cargar datos inmediatamente
            if (modalId === 'createModal') {
                console.log('🔄 Intentando cargar datos del modal...');
                isLoadingFormData = true;
                const btn = document.querySelector('#createModal button.btn-success');
                if (btn) btn.disabled = true;
                
                // Ejecutar inmediatamente sin setTimeout
                console.log('⏱️ Ejecutando loadRoomsDropdown...');
                loadRoomsDropdown();
                console.log('⏱️ Ejecutando loadCodigosDropdown...');
                loadCodigosDropdown();
                console.log('⏱️ Ejecutando loadTecnicosDropdown...');
                loadTecnicosDropdown();
                console.log('✅ Todas las funciones de carga ejecutadas');
            }
        } else {
            console.error('❌ Modal no encontrado:', modalId);
        }
    }

    function closeModal(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.classList.remove('active');
        }
    }

    function initializeModalListeners() {
        // Cerrar modales con click fuera
        document.querySelectorAll('.modal-overlay').forEach(m => {
            m.addEventListener('click', function(e) {
                if (e.target === this) closeModal(this.id);
            });
        });
        
        // Observar cuando la clase 'active' se agrega al modal de crear ticket
        const createModal = document.getElementById('createModal');
        if (createModal) {
            const observer = new MutationObserver((mutations) => {
                mutations.forEach((mutation) => {
                    if (mutation.attributeName === 'class') {
                        if (createModal.classList.contains('active')) {
                            console.log('📱 Modal createModal activado - cargando datos...');
                            // Cargar datos con pequeño delay para asegurar DOM renderizado
                            setTimeout(() => {
                                loadRoomsDropdown();
                                loadCodigosDropdown();
                                loadTecnicosDropdown();
                            }, 50);
                        }
                    }
                });
            });
            
            observer.observe(createModal, { attributes: true, attributeFilter: ['class'] });
        }
    }

    function loadTickets() {
        document.getElementById('pendingContainer').innerHTML = '<div class="loading-state"><i class="fas fa-spinner"></i><div>Cargando...</div></div>';
        document.getElementById('resolvedContainer').innerHTML = '<div class="loading-state"><i class="fas fa-spinner"></i><div>Cargando...</div></div>';
        fetch('api/fetch_maintenance.php')
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    allTickets = data.tickets || [];
                    updateStats(data.stats || {});
                    filterAndRender();
                } else {
                    showError('pendingContainer', data.error || 'Error al cargar');
                    showError('resolvedContainer', data.error || 'Error al cargar');
                }
            })
            .catch(() => {
                showError('pendingContainer', 'Error de conexión');
                showError('resolvedContainer', 'Error de conexión');
            });
    }

    function filterAndRender() {
        const statusFilter = document.getElementById('filterStatus').value;
        const roomFilter = document.getElementById('filterRoom').value.trim().toLowerCase();

        pendingTickets = allTickets.filter(t => t.status !== 'RESOLVED');
        resolvedTickets = allTickets.filter(t => t.status === 'RESOLVED');

        if (statusFilter) {
            if (statusFilter === 'UNRESOLVED') resolvedTickets = [];
            else if (statusFilter === 'RESOLVED') pendingTickets = [];
        }

        if (roomFilter) {
            pendingTickets = pendingTickets.filter(t => (t.roomNumber || t.room || '').toLowerCase().includes(roomFilter));
            resolvedTickets = resolvedTickets.filter(t => (t.roomNumber || t.room || '').toLowerCase().includes(roomFilter));
        }

        document.getElementById('pendingCount').textContent = pendingTickets.length;
        document.getElementById('resolvedCount').textContent = resolvedTickets.length;

        renderPending();
        renderResolved();
    }

    function renderPending() {
        const container = document.getElementById('pendingContainer');
        if (pendingTickets.length === 0) {
            container.innerHTML = '<div class="empty-state"><i class="fas fa-check-circle"></i><h3>Sin tickets pendientes</h3><p>¡Excelente! No hay problemas por resolver.</p></div>';
            return;
        }
        let html = '';
        pendingTickets.forEach(t => { html += renderTicket(t); });
        container.innerHTML = html;
    }

    function renderResolved() {
        const container = document.getElementById('resolvedContainer');
        if (resolvedTickets.length === 0) {
            container.innerHTML = '<div class="empty-state"><i class="fas fa-clipboard-check"></i><h3>Sin historial</h3><p>Los tickets resueltos aparecerán aquí.</p></div>';
            return;
        }
        let html = '';
        resolvedTickets.forEach(t => { html += renderTicket(t); });
        container.innerHTML = html;
    }

    function renderTicket(t) {
        const isResolved = t.status === 'RESOLVED';
        const isInProgress = t.status === 'IN_PROGRESS';
        const roomNum = escapeHtml(t.roomNumber || t.room);
        const code = escapeHtml(t.reasonCode || t.code);
        const desc = escapeHtml(t.description || t.remarks || 'Sin descripción');
        console.log(`Rendering ticket ${t.id}: status="${t.status}", isResolved=${isResolved}`);
        const clickHandler = isResolved ? `onclick="verDetalleTicket(${t.id})" style="cursor:pointer;"` : '';

        let cardClass = 'ticket-card';
        if (isResolved) cardClass += ' resolved';
        if (isInProgress) cardClass += ' in-progress';

        let html = `<div class="${cardClass}" ${clickHandler}>
            <div class="ticket-header">
                <div class="ticket-room">${roomNum}</div>
                <span class="ticket-code">${code}</span>
            </div>
            <div class="ticket-desc">${desc}</div>
            <div class="ticket-meta">`;

        if (t.prioridadTexto && !isResolved) {
            let pClass = 'priority-medium';
            if (t.prioridadTexto === 'ALTA') pClass = 'priority-high';
            else if (t.prioridadTexto === 'URGENTE') pClass = 'priority-urgente';
            else if (t.prioridadTexto === 'BAJA') pClass = 'priority-low';
            html += `<span class="priority-badge ${pClass}">${t.prioridadTexto}</span>`;
        }

        if (t.tecnicoNombre) html += `<span><i class="fas fa-user-cog"></i> ${escapeHtml(t.tecnicoNombre)}</span>`;
        if (t.reportedTime) html += `<span><i class="fas fa-calendar-alt"></i> ${t.reportedTime}</span>`;
        if (t.resolvedTime) html += `<span><i class="fas fa-check"></i> ${t.resolvedTime}</span>`;

        // Indicador de foto del problema (clickeable)
        if (t.foto_problema) {
            html += `<span style="color:var(--warning);cursor:pointer;" onclick="verFotoProblema('api/imagen.php?f=uploads/mantenimiento/${escapeHtml(t.foto_problema)}')"><i class="fas fa-camera"></i> 📸 Problema</span>`;
        }

        // Indicador de fotos de reparación
        if (t.fotosReparacion && t.fotosReparacion.length > 0) {
            html += `<span><i class="fas fa-camera"></i> ${t.fotosReparacion.length} foto(s)</span>`;
        }

        html += `</div>`;

        if (!isResolved) {
            html += `<div class="ticket-actions">
                <button class="btn btn-success btn-sm" onclick="resolveTicket('${escapeHtml(t.room || t.roomNumber)}', '${escapeHtml(t.code || t.reasonCode)}')">
                    <i class="fas fa-check"></i> Marcar Resuelto
                </button>
            </div>`;
        } else {
            html += `<div class="ticket-actions" style="justify-content:flex-end;">
                <span style="font-size:12px;color:var(--text-muted);"><i class="fas fa-eye"></i> Click para ver detalle</span>
            </div>`;
        }

        html += `</div>`;
        return html;
    }

    function updateStats(stats) {
        document.getElementById('statTotal').textContent = stats.total || 0;
        document.getElementById('statPending').textContent = stats.pending || 0;
        document.getElementById('statInProgress').textContent = stats.in_progress || 0;
        document.getElementById('statResolved').textContent = stats.resolved || 0;
    }

    // Cargar habitaciones desde la API
    function loadRoomsDropdown() {
        const roomSelect = document.getElementById('ticketRoom');
        if (!roomSelect) return;

        fetch('/api/get_rooms.php')
            .then(r => r.json())
            .then(data => {
                if (data.success && data.rooms && Array.isArray(data.rooms)) {
                    roomSelect.innerHTML = '<option value="">Seleccionar habitación...</option>';
                    data.rooms.forEach(room => {
                        const opt = document.createElement('option');
                        // Manejar tanto strings como objetos con roomNumber
                        const roomNum = typeof room === 'string' ? room : (room.roomNumber || '');
                        opt.value = roomNum;
                        opt.textContent = 'Habitación ' + roomNum;
                        roomSelect.appendChild(opt);
                    });
                    console.log('✅ Habitaciones cargadas:', data.rooms.length);
                    enableCreateButtonIfReady();
                } else {
                    roomSelect.innerHTML = '<option value="">Error al cargar habitaciones</option>';
                }
            })
            .catch(e => {
                console.error('Error cargando habitaciones:', e);
                roomSelect.innerHTML = '<option value="">Error al cargar habitaciones</option>';
            });
    }

    function enableCreateButtonIfReady() {
        // Verificar si todos los selects tienen opciones
        const roomSelect = document.getElementById('ticketRoom');
        const codeSelect = document.getElementById('ticketCode');
        const techSelect = document.getElementById('ticketTecnico');
        
        if (roomSelect && roomSelect.options.length > 1 &&
            codeSelect && codeSelect.options.length > 1 &&
            techSelect && techSelect.options.length > 0) {
            isLoadingFormData = false;
            const btn = document.querySelector('#createModal button.btn-success');
            if (btn) {
                btn.disabled = false;
                console.log('✅ Botón "Crear Ticket" habilitado');
            }
        }
    }

    // Cargar códigos de mantenimiento (desde datos precargados)
    function loadCodigosDropdown() {
        const codeSelect = document.getElementById('ticketCode');
        console.log('🔧 loadCodigosDropdown() - select:', codeSelect);
        console.log('🔧 codigosData:', codigosData);
        
        if (!codeSelect) {
            console.error('❌ No se encontró elemento ticketCode');
            return;
        }

        if (!codigosData || codigosData.length === 0) {
            console.warn('⚠️ codigosData vacío');
            codeSelect.innerHTML = '<option value="">Sin códigos disponibles</option>';
            return;
        }

        codeSelect.innerHTML = '<option value="">Seleccionar código...</option>';
        codigosData.forEach(cod => {
            const opt = document.createElement('option');
            opt.value = cod.codigo;
            opt.textContent = `${cod.codigo} - ${cod.descripcion || ''}`;
            opt.dataset.id = cod.id;
            opt.dataset.categoria = cod.categoria || '';
            opt.dataset.tiempo = cod.tiempo_estimado || 0;
            codeSelect.appendChild(opt);
        });
        console.log(`✅ Códigos cargados en select: ${codigosData.length}`);
        enableCreateButtonIfReady();
    }

    // Cargar técnicos de mantenimiento (desde datos precargados)
    function loadTecnicosDropdown() {
        const tecnicoSelect = document.getElementById('ticketTecnico');
        console.log('🔧 loadTecnicosDropdown() - select:', tecnicoSelect);
        console.log('🔧 tecnicosData:', tecnicosData);
        
        if (!tecnicoSelect) {
            console.error('❌ No se encontró elemento ticketTecnico');
            return;
        }

        if (!tecnicosData || tecnicosData.length === 0) {
            console.warn('⚠️ tecnicosData vacío');
            tecnicoSelect.innerHTML = '<option value="">Sin técnicos disponibles</option>';
            return;
        }

        tecnicoSelect.innerHTML = '<option value="">Sin asignar</option>';
        tecnicosData.forEach(tec => {
            const opt = document.createElement('option');
            opt.value = tec.id;
            opt.textContent = `${tec.nombre} ${tec.apellido || ''}`;
            tecnicoSelect.appendChild(opt);
        });
        console.log(`✅ Técnicos cargados en select: ${tecnicosData.length}`);
        enableCreateButtonIfReady();
    }

    function createTicket() {
        // Validar que los datos estén cargados
        if (isLoadingFormData) {
            showToast('⏳ Por favor espere a que se carguen los datos...', 'warning');
            return;
        }

        const habitacion = document.getElementById('ticketRoom').value.trim();
        const codigo = document.getElementById('ticketCode').value;
        const remarks = document.getElementById('ticketRemarks').value.trim();
        const tecnico = document.getElementById('ticketTecnico').value || null;
        const prioridad = document.getElementById('ticketPrioridad').value;
        const estadoHab = document.getElementById('ticketEstadoHab').value;
        const fotoFile = document.getElementById('ticketFoto').files[0];

        console.log('🎫 createTicket() ejecutado:');
        console.log('  - Habitación:', habitacion);
        console.log('  - Código:', codigo);
        console.log('  - Remarks:', remarks);
        console.log('  - Técnico:', tecnico);

        if (!habitacion) {
            showToast('Debe seleccionar una habitación', 'error');
            return;
        }
        
        if (!codigo) {
            showToast('Debe seleccionar un código de mantenimiento', 'error');
            return;
        }

        // Usar FormData para soportar foto
        const formData = new FormData();
        formData.append('action', 'create');
        formData.append('room', habitacion);
        formData.append('code', codigo);
        formData.append('remarks', remarks);
        formData.append('tecnico_id', tecnico);
        formData.append('prioridad', prioridad);
        
        if (fotoFile) {
            formData.append('foto', fotoFile);
        }

        console.log('📤 Enviando ticket...');
        fetch('api/maintenance_action.php', {
            method: 'POST',
            body: formData
        })
        .then(r => {
            console.log('📥 Respuesta HTTP:', r.status, r.statusText);
            return r.text(); // Usar text() para capturar cualquier respuesta
        })
        .then(async responseText => {
            // Intentar parsear como JSON
            let result;
            try {
                result = JSON.parse(responseText);
            } catch(parseErr) {
                console.error('❌ Error parseando JSON:', parseErr);
                console.error('Respuesta recibida:', responseText.substring(0, 300));
                showToast('Error del servidor (respuesta inválida)', 'error');
                return;
            }
            
            console.log('✅ Resultado:', result);
            if (result.success) {
                // Cerrar modal
                const modal = document.getElementById('createModal');
                if (modal) {
                    modal.classList.remove('active');
                }
                
                // Si seleccionó estado, cambiar en OPERA
                if (estadoHab && estadoHab !== '') {
                    try {
                        console.log('🔄 Cambiando estado a:', estadoHab);
                        
                        // Mantenimiento usa RoomStatus (OO, CL, DI, etc)
                        if (estadoHab.toLowerCase() === 'out_of_order' || estadoHab.toLowerCase() === 'oo') {
                            console.log('  → Usando cambiarRoomStatus para OO');
                            await cambiarRoomStatus(habitacion, 'OO');
                        } else {
                            // Inspecciones usan HouseKeepingStatus (disponible, ocupada, etc)
                            console.log('  → Usando cambiarEstadoHabitacion');
                            await cambiarEstadoHabitacion(habitacion, estadoHab);
                        }
                        console.log('✓ Estado cambiado');
                    } catch (err) {
                        console.error('⚠️ Error al cambiar estado:', err);
                    }
                }
                
                showToast('Ticket creado exitosamente', 'success');
                
                // Limpiar formulario
                document.getElementById('ticketRoom').value = '';
                document.getElementById('ticketCode').value = '';
                document.getElementById('ticketRemarks').value = '';
                document.getElementById('ticketTecnico').value = '';
                document.getElementById('ticketPrioridad').value = 'MEDIA';
                document.getElementById('ticketEstadoHab').value = '';
                document.getElementById('ticketFoto').value = '';
                document.getElementById('ticketFotoPreview').innerHTML = '';
                
                loadTickets();
            } else {
                console.error('❌ Error en respuesta:', result.error);
                showToast(result.error || 'Error al crear ticket', 'error');
            }
        })
        .catch(err => {
            console.error('❌ Error en createTicket:', err);
            showToast('Error: ' + err.message, 'error');
        });
    }
    
    // Cambiar estado de habitación (igual que inspecciones)
    function cambiarEstadoHabitacion(habitacion, estado) {
        return fetch('api/cambiar_estado_habitacion.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                habitacion: habitacion,
                estado: estado
            })
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                console.log('✓ HouseKeepingStatus actualizado:', data.message);
                if (data.opera_sync) {
                    console.log('  ✓ Sincronizado con OPERA (HouseKeepingStatus: ' + data.hk_status + ')');
                    console.log('  ℹ ' + data.note);
                } else if (data.note) {
                    console.log('  ⚠ ' + data.note);
                }
                return true;
            } else {
                console.error('✗ Error:', data.error);
                return false;
            }
        })
    }

    // Cambiar RoomStatus (para mantenimiento - OO, CL, DI, etc)
    function cambiarRoomStatus(habitacion, status) {
        return fetch('api/cambiar_room_status.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                habitacion: habitacion,
                status: status
            })
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                console.log('✓ RoomStatus actualizado:', data.message);
                console.log('  - Status anterior:', data.old_status);
                console.log('  - Status nuevo:', data.new_status);
                return true;
            } else {
                console.error('✗ Error:', data.error);
                return false;
            }
        })
        .catch(err => {
            console.error('❌ Error en cambiarRoomStatus:', err);
            return false;
        });
    }
    
    // Preview de foto (agregar después de loadTecnicosDropdown)
    document.addEventListener('DOMContentLoaded', function() {
        const fotoInput = document.getElementById('ticketFoto');
        if (fotoInput) {
            fotoInput.addEventListener('change', function(e) {
                const file = e.target.files[0];
                const preview = document.getElementById('ticketFotoPreview');
                
                if (file) {
                    const reader = new FileReader();
                    reader.onload = function(event) {
                        preview.innerHTML = `<img src="${event.target.result}" style="max-width:200px;max-height:200px;border-radius:4px;">`;
                    };
                    reader.readAsDataURL(file);
                } else {
                    preview.innerHTML = '';
                }
            });
        }
    });

    function resolveTicket(room, code) {
        if (!confirm('¿Marcar este ticket como resuelto?')) return;

        const notes = prompt('Comentarios (opcional):') || '';
        const cost = parseFloat(prompt('Costo de reparación (opcional):') || '0');

        fetch('api/maintenance_action.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'resolve', room: room, code: code, notes: notes, cost: cost })
        })
        .then(r => r.json())
        .then(result => {
            if (result.success) {
                showToast('Ticket resuelto', 'success');
                loadTickets();
            } else {
                showToast(result.error || 'Error', 'error');
            }
        })
        .catch(() => showToast('Error de conexión', 'error'));
    }

    function escapeHtml(s) {
        if (!s) return '';
        return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    function showError(containerId, msg) {
        document.getElementById(containerId).innerHTML = `<div class="empty-state"><i class="fas fa-exclamation-triangle"></i><h3>Error</h3><p>${msg}</p></div>`;
    }

    function verFotoProblema(fotoUrl) {
        document.getElementById('fotoGrandeImg').src = fotoUrl;
        openModal('fotoGrandeModal');
    }

    function showToast(msg, type) {
        const toast = document.createElement('div');
        toast.className = 'toast ' + (type || 'success');
        toast.textContent = msg;
        document.body.appendChild(toast);
        setTimeout(() => toast.remove(), 3500);
    }

    function initDarkMode() {
        const darkBtn = document.getElementById('darkToggle');
        if (localStorage.getItem('dark') === '1') {
            document.body.classList.add('dark');
            darkBtn.querySelector('i').className = 'fas fa-sun';
        }
        darkBtn.addEventListener('click', function(e) {
            e.preventDefault();
            document.body.classList.toggle('dark');
            const isDark = document.body.classList.contains('dark');
            localStorage.setItem('dark', isDark ? '1' : '0');
            this.querySelector('i').className = isDark ? 'fas fa-sun' : 'fas fa-moon';
        });
    }

    // =============================================
    // VER DETALLE DE TICKET (CON FOTOS)
    // =============================================
    function verDetalleTicket(ticketId) {
        console.log('verDetalleTicket called with ID:', ticketId);
        console.log('allTickets:', allTickets);
        const ticket = allTickets.find(t => t.id === ticketId);
        console.log('Found ticket:', ticket);
        if (!ticket) { 
            console.log('Ticket not found!');
            showToast('Ticket no encontrado', 'error'); 
            return; 
        }

        const isResolved = ticket.status === 'RESOLVED';
        const isInProgress = ticket.status === 'IN_PROGRESS';

        let statusClass = 'pending', statusLabel = 'Pendiente', statusIcon = 'clock';
        if (isResolved) { statusClass = 'resolved'; statusLabel = 'Resuelto'; statusIcon = 'check-circle'; }
        else if (isInProgress) { statusClass = 'in-progress'; statusLabel = 'En Progreso'; statusIcon = 'spinner'; }
        let html = `
            <div class="detail-header-info">
                <div class="detail-room-large">${escapeHtml(ticket.roomNumber || ticket.room)}</div>
                <span class="status-badge-large ${statusClass}"><i class="fas fa-${statusIcon}"></i> ${statusLabel}</span>
            </div>

            <div class="detail-section">
                <h4><i class="fas fa-info-circle"></i> Información del Ticket</h4>
                <div class="detail-grid">
                    <div class="detail-item"><span class="detail-label">Código</span><span class="detail-value">${escapeHtml(ticket.reasonCode || ticket.code)}</span></div>
                    <div class="detail-item"><span class="detail-label">Descripción</span><span class="detail-value">${escapeHtml(ticket.codeDescription || '-')}</span></div>
                    <div class="detail-item"><span class="detail-label">Prioridad</span><span class="detail-value">${escapeHtml(ticket.prioridadTexto || 'MEDIA')}</span></div>
                    <div class="detail-item"><span class="detail-label">Reportado</span><span class="detail-value">${ticket.reportedTime || '-'}</span></div>
                    <div class="detail-item"><span class="detail-label">Reportado por</span><span class="detail-value">${escapeHtml(ticket.reportedBy || '-')}</span></div>
                    <div class="detail-item"><span class="detail-label">Técnico</span><span class="detail-value">${escapeHtml(ticket.tecnicoNombre || 'Sin asignar')}</span></div>
                </div>
            </div>`;

        if (ticket.description || ticket.remarks) {
            html += `<div class="detail-section"><h4><i class="fas fa-exclamation-triangle"></i> Problema Reportado</h4><div class="detail-notes">${escapeHtml(ticket.description || ticket.remarks)}</div></div>`;
        }

        if (ticket.foto_problema) {
            html += `<div class="detail-section"><h4><i class="fas fa-camera"></i> Foto del Problema</h4><div style="text-align:center;"><img src="api/imagen.php?f=uploads/mantenimiento/${escapeHtml(ticket.foto_problema)}" alt="Foto del problema" style="max-width:100%;max-height:300px;border-radius:8px;cursor:pointer;" onclick="verFotoProblema('api/imagen.php?f=uploads/mantenimiento/${escapeHtml(ticket.foto_problema)}')"></div></div>`;
        }

        if (isResolved || isInProgress) {
            html += `<div class="detail-section"><h4><i class="fas fa-clock"></i> Tiempos de Trabajo</h4>
                <div class="detail-grid">
                    <div class="detail-item"><span class="detail-label">Creado</span><span class="detail-value">${ticket.reportedTime || '-'}</span></div>
                    <div class="detail-item"><span class="detail-label">Inicio Trabajo</span><span class="detail-value">${ticket.hora_inicio_real || '-'}</span></div>
                    <div class="detail-item"><span class="detail-label">Finalizado</span><span class="detail-value">${ticket.resolvedTime || '-'}</span></div>
                    <div class="detail-item"><span class="detail-label">Resuelto por</span><span class="detail-value">${escapeHtml(ticket.resolvedBy || '-')}</span></div>
                </div>
            </div>`;

            if (ticket.comentarioTecnico || ticket.notes) {
                html += `<div class="detail-section"><h4><i class="fas fa-comment"></i> Comentarios del Técnico</h4><div class="detail-notes">${escapeHtml(ticket.comentarioTecnico || ticket.notes)}</div></div>`;
            }

            if (ticket.cost && parseFloat(ticket.cost) > 0) {
                html += `<div class="detail-section"><h4><i class="fas fa-dollar-sign"></i> Costo de Reparación</h4><div class="detail-cost"><i class="fas fa-receipt"></i> $${parseFloat(ticket.cost).toFixed(2)}</div></div>`;
            }

            // FOTOS DE REPARACIÓN
            if (ticket.fotosReparacion && ticket.fotosReparacion.length > 0) {
                html += `<div class="detail-section"><h4><i class="fas fa-camera"></i> Fotos de la Reparación</h4><div class="fotos-gallery">`;
                ticket.fotosReparacion.forEach((foto, index) => {
                    let fotoPath = typeof foto === 'string' ? foto : foto.path;
                    // Usar el proxy para servir la imagen
                    const fotoUrl = 'api/imagen.php?f=' + encodeURIComponent(fotoPath);
                    html += `<div class="foto-thumb" onclick="abrirFotoModal('${escapeHtml(fotoUrl)}')">
                        <img src="${escapeHtml(fotoUrl)}" alt="Foto ${index + 1}" onerror="this.parentElement.style.display='none'">
                        <div class="foto-overlay"><i class="fas fa-search-plus"></i></div>
                    </div>`;
                });
                html += `</div><div style="font-size:12px;color:var(--text-muted);margin-top:8px;"><i class="fas fa-info-circle"></i> Click en una foto para ampliar</div></div>`;
            }
        }

        document.getElementById('ticketDetailContent').innerHTML = html;

        const header = document.getElementById('ticketDetailHeader');
        if (isResolved) header.style.background = 'linear-gradient(135deg, #28a745, #20c997)';
        else if (isInProgress) header.style.background = 'linear-gradient(135deg, #17a2b8, #138496)';
        else header.style.background = 'linear-gradient(135deg, #f39c12, #e67e22)';

        document.getElementById('ticketDetailModal').classList.add('active');
    }

    // MODAL PARA VER FOTO EN GRANDE
    function abrirFotoModal(fotoUrl) {
        let modal = document.getElementById('fotoModal');
        if (!modal) {
            modal = document.createElement('div');
            modal.id = 'fotoModal';
            modal.className = 'foto-modal';
            modal.innerHTML = `<div class="foto-modal-content"><button class="foto-modal-close" onclick="cerrarFotoModal()">&times;</button><img id="fotoModalImg" src="" alt="Foto ampliada"></div>`;
            document.body.appendChild(modal);
            modal.addEventListener('click', function(e) { if (e.target === modal) cerrarFotoModal(); });
        }
        document.getElementById('fotoModalImg').src = fotoUrl;
        modal.classList.add('active');
    }

    function cerrarFotoModal() {
        const modal = document.getElementById('fotoModal');
        if (modal) modal.classList.remove('active');
    }

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            cerrarFotoModal();
            document.querySelectorAll('.modal-overlay.active').forEach(m => m.classList.remove('active'));
        }
    });
    </script>

    <style>
        /* Modal de detalle 5% más grande */
        #ticketDetailModal .modal {
            width: 105% !important;
            max-height: 90vh !important;
            height: 90vh !important;
        }

        #ticketDetailModal .modal-body {
            font-size: 1.05rem !important;
            max-height: 75vh !important;
            overflow-y: auto !important;
        }
    </style>

    <!-- MODAL: Crear Ticket -->
    <div class="modal-overlay" id="createModal">
        <div class="modal">
            <div class="modal-header">
                <h3><i class="fas fa-plus-circle"></i> Nuevo Ticket de Mantenimiento</h3>
                <button class="modal-close" onclick="closeModal('createModal')">&times;</button>
            </div>
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group">
                        <label><i class="fas fa-door-open"></i> Habitación *</label>
                        <select id="ticketRoom">
                            <option value="">Cargando habitaciones...</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label><i class="fas fa-tag"></i> Código *</label>
                        <select id="ticketCode">
                            <option value="">Seleccionar código...</option>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label><i class="fas fa-user-cog"></i> Asignar a Técnico</label>
                        <select id="ticketTecnico">
                            <option value="">Sin asignar</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label><i class="fas fa-exclamation-triangle"></i> Prioridad</label>
                        <select id="ticketPrioridad">
                            <option value="BAJA">Baja</option>
                            <option value="MEDIA" selected>Media</option>
                            <option value="ALTA">Alta</option>
                            <option value="URGENTE">Urgente</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label><i class="fas fa-align-left"></i> Descripción del problema</label>
                    <textarea id="ticketRemarks" rows="4" placeholder="Describe el problema encontrado..."></textarea>
                </div>
                <div class="form-group" style="display:none;">
                    <label><i class="fas fa-tools"></i> Marcar Habitación como Out Of Order</label>
                    <select id="ticketEstadoHab" style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 8px; font-size: 14px;">
                        <option value="">-- Sin cambio --</option>
                        <option value="out_of_order">⚠️ Out Of Order (OOO)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label><i class="fas fa-camera"></i> Foto del Problema (opcional)</label>
                    <input type="file" id="ticketFoto" accept="image/*" capture="environment" style="display:block;margin-top:8px;">
                    <div id="ticketFotoPreview" style="margin-top:10px;"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal('createModal')">Cancelar</button>
                <button class="btn btn-success" onclick="createTicket()" disabled><i class="fas fa-save"></i> Crear Ticket</button>
            </div>
        </div>
    </div>

    <!-- MODAL: Detalle de Ticket -->
    <div class="modal-overlay" id="ticketDetailModal">
        <div class="modal">
            <div class="modal-header" id="ticketDetailHeader">
                <h3><i class="fas fa-clipboard-check"></i> Detalle del Ticket</h3>
                <button class="modal-close" onclick="closeModal('ticketDetailModal')">&times;</button>
            </div>
            <div class="modal-body" id="ticketDetailContent"></div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal('ticketDetailModal')">Cerrar</button>
            </div>
        </div>
    </div>

    <!-- MODAL: Ver Foto en Grande -->
    <div class="modal-overlay" id="fotoGrandeModal">
        <div class="modal" style="max-width:90%;margin:auto;">
            <div class="modal-header">
                <h3><i class="fas fa-image"></i> Foto</h3>
                <button class="modal-close" onclick="closeModal('fotoGrandeModal')">&times;</button>
            </div>
            <div class="modal-body" style="text-align:center;padding:20px;">
                <img id="fotoGrandeImg" src="" alt="Foto ampliada" style="max-width:100%;max-height:70vh;border-radius:8px;">
            </div>
        </div>
    </div>

<?php
$content = ob_get_clean();
TemplateHelper::layout('base', [
    'pageTitle' => 'Mantenimiento - ' . htmlspecialchars($sistemaNombre),
    'currentPage' => 'mantenimiento',
    'auth' => $auth,
    'content' => $content
]);
?>