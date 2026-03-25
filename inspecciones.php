<?php
/**
 * inspecciones.php - Sistema de Inspecciones de Calidad
 * REDISEÑO VISUAL - Lógica intacta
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

$user = $auth->getUser();
$config = Config::getInstance();
$db = Database::getInstance();

$sistemaNombre = $config->get('sistema_nombre', 'Aureo');
$isAdmin = $auth->isAdmin();
$isSupervisor = $auth->isSupervisor();

// Obtener camaristas para el select
$camaristas = $db->fetchAll("SELECT id, nombre, apellido FROM camaristas WHERE activo = 1 ORDER BY nombre");

// Obtener problemas de calidad agrupados por categoría
$problemas = array();
try {
    $problemas = $db->fetchAll("SELECT * FROM problemas_calidad WHERE activo = 1 ORDER BY categoria, descripcion");
} catch (Exception $e) {
    // Tabla puede no existir todavía
}

$problemasPorCategoria = array();
foreach ($problemas as $p) {
    $cat = $p['categoria'] ?: 'General';
    if (!isset($problemasPorCategoria[$cat])) {
        $problemasPorCategoria[$cat] = array();
    }
    $problemasPorCategoria[$cat][] = $p;
}

// Start buffering content
ob_start();
?>
    <!-- MAIN CONTAINER -->
    <div class="main-container">

        <!-- PAGE HEADER -->
        <div class="page-header">
            <h1 class="page-title">
                <i class="fas fa-clipboard-check"></i> Inspecciones de Calidad
            </h1>
            <div class="header-actions">
                <div class="filter-group">
                    <label><i class="fas fa-filter"></i></label>
                    <select id="filterFecha">
                        <option value="hoy">Hoy</option>
                        <option value="ayer">Ayer</option>
                        <option value="semana">Esta Semana</option>
                        <option value="mes">Este Mes</option>
                    </select>
                </div>
                <button class="btn btn-primary" onclick="openNuevaInspeccion()">
                    <i class="fas fa-plus"></i> Nueva Inspección
                </button>
            </div>
        </div>

        <!-- SUMMARY STATS -->
        <div class="summary-stats" id="statsContainer">
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-clipboard-list"></i></div>
                <div class="stat-value" id="statTotal">0</div>
                <div class="stat-label">Total Inspecciones</div>
            </div>
            <div class="stat-card success">
                <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
                <div class="stat-value" id="statAprobadas">0</div>
                <div class="stat-label">Aprobadas</div>
            </div>
            <div class="stat-card danger">
                <div class="stat-icon"><i class="fas fa-times-circle"></i></div>
                <div class="stat-value" id="statRechazadas">0</div>
                <div class="stat-label">Rechazadas</div>
            </div>
            <div class="stat-card info">
                <div class="stat-icon"><i class="fas fa-star"></i></div>
                <div class="stat-value" id="statPromedio">0</div>
                <div class="stat-label">Puntuación Promedio</div>
            </div>
        </div>

        <!-- PENDIENTES -->
        <div class="section-header">
            <i class="fas fa-hourglass-half"></i> Pendientes de Inspección
        </div>
        <div class="section-content">
            <div class="pendientes-grid" id="pendientesContainer">
                <div class="empty-state">
                    <i class="fas fa-spinner fa-spin"></i>
                    <div>Cargando...</div>
                </div>
            </div>
        </div>

        <!-- INSPECCIONES REALIZADAS -->
        <div class="section-header">
            <i class="fas fa-list-check"></i> Inspecciones Realizadas
        </div>
        <div class="section-content">
            <div class="inspection-grid" id="inspeccionesContainer">
                <div class="empty-state">
                    <i class="fas fa-clipboard-check"></i>
                    <div>Cargando inspecciones...</div>
                </div>
            </div>
        </div>
    </div>
    <script>
    let inspecciones = [];
    let camaristas = [];
    let pendientes = [];
    
    // Variables para fotos
    let uploadedPhotos = [];
    let currentInspeccionId = null;
    const MAX_PHOTOS = 5;
    
    // Variables para lightbox
    let currentInspectionPhotos = [];
    let currentPhotoIndex = 0;

    // =============================================
    // INICIALIZACIÓN
    // =============================================
    document.addEventListener('DOMContentLoaded', function() {
        loadPendientes();
        loadInspecciones();
        
        document.getElementById('filterFecha').addEventListener('change', function() {
            loadPendientes();
            loadInspecciones();
        });
        
        document.getElementById('scoreRange').addEventListener('input', updateScoreDisplay);
        
        // Listener para checkboxes de problemas
        document.querySelectorAll('input[name="problemas"]').forEach(function(checkbox) {
            checkbox.addEventListener('change', calcularPuntuacionAutomatica);
        });
        
        // Listener para input de fotos
        document.getElementById('photoInput').addEventListener('change', handlePhotoSelect);
        
        // ESC para cerrar modal de foto camarista
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                cerrarFotoCamaristaModal();
            }
        });
        
        // Dark mode
        initDarkMode();
        
        // Inicializar listeners de modales (se ejecuta aquí después de que se cargan)
        initializeModalListeners();
    });

    // =============================================
    // MODAL FUNCIONES
    // =============================================
    function openModal(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.classList.add('active');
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
    }

    // =============================================
    // CARGA DE DATOS
    // =============================================
    function loadPendientes() {
        const filtro = document.getElementById('filterFecha').value;
        
        fetch(`api/fetch_pendientes_inspeccion.php?filtro=${filtro}`)
            .then(r => r.json())
            .then(data => {
                const container = document.getElementById('pendientesContainer');
                
                if (!data.success || !data.pendientes || data.pendientes.length === 0) {
                    container.innerHTML = `
                        <div class="empty-state">
                            <i class="fas fa-check-circle"></i>
                            <div>No hay inspecciones pendientes</div>
                        </div>`;
                    return;
                }
                
                pendientes = data.pendientes;
                let html = '';
                
                pendientes.forEach(p => {
                    html += `
                        <div class="pendiente-card" onclick="inspeccionarDesdeAsignacion(${p.id}, '${escapeHtml(p.habitacion)}', ${p.camarista_id || 'null'})">
                            <div class="pendiente-room">${escapeHtml(p.habitacion)}</div>
                            <div class="pendiente-info"><i class="fas fa-calendar"></i> ${p.fecha}</div>
                            <div class="pendiente-info"><i class="fas fa-clock"></i> ${p.hora_inicio} - ${p.hora_fin}</div>
                            ${p.camarista ? `
                            <div class="pendiente-camarista">
                                <div class="pendiente-avatar">${p.camarista.charAt(0).toUpperCase()}</div>
                                <span>${escapeHtml(p.camarista)}</span>
                            </div>` : ''}
                        </div>`;
                });
                
                container.innerHTML = html;
            })
            .catch(err => {
                document.getElementById('pendientesContainer').innerHTML = `
                    <div class="empty-state">
                        <i class="fas fa-check-circle"></i>
                        <div>No hay inspecciones pendientes</div>
                    </div>`;
            });
    }

    function loadInspecciones() {
        const filtro = document.getElementById('filterFecha').value;
        
        fetch(`api/fetch_inspecciones.php?filtro=${filtro}`)
            .then(r => r.json())
            .then(data => {
                const container = document.getElementById('inspeccionesContainer');
                
                // Actualizar stats
                if (data.stats) {
                    document.getElementById('statTotal').textContent = data.stats.total || 0;
                    document.getElementById('statAprobadas').textContent = data.stats.aprobadas || 0;
                    document.getElementById('statRechazadas').textContent = data.stats.rechazadas || 0;
                    document.getElementById('statPromedio').textContent = data.stats.promedio || 0;
                }
                
                if (!data.success || !data.inspecciones || data.inspecciones.length === 0) {
                    container.innerHTML = `
                        <div class="empty-state">
                            <i class="fas fa-clipboard-check"></i>
                            <div>No hay inspecciones realizadas</div>
                        </div>`;
                    return;
                }
                
                inspecciones = data.inspecciones;
                let html = '';
                
                inspecciones.forEach(i => {
                    const isRechazada = i.resultado === 'RECHAZADA';
                    const scoreColor = i.puntuacion >= 70 ? '#28a745' : (i.puntuacion >= 50 ? '#f39c12' : '#dc3545');
                    
                    html += `
                        <div class="inspection-card ${isRechazada ? 'rechazada' : ''}" onclick="verDetalleInspeccion(${i.id})" style="cursor:pointer;">
                            <div class="inspection-header">
                                <div class="inspection-room">Hab. ${escapeHtml(i.habitacion)}</div>
                                <span class="inspection-badge ${isRechazada ? 'badge-rechazada' : 'badge-aprobada'}">
                                    ${i.resultado}
                                </span>
                            </div>
                            <div class="inspection-score" style="color: ${scoreColor}">
                                ${i.puntuacion}<small>/100</small>
                            </div>
                            <div class="inspection-meta">
                                ${i.camarista ? `<span><i class="fas fa-user"></i> ${escapeHtml(i.camarista)}</span>` : ''}
                                <span><i class="fas fa-user-tie"></i> ${escapeHtml(i.inspector || 'N/A')}</span>
                                <span><i class="fas fa-clock"></i> ${i.fecha}</span>
                            </div>
                        </div>`;
                });
                
                container.innerHTML = html;
            })
            .catch(err => {
                document.getElementById('inspeccionesContainer').innerHTML = `
                    <div class="empty-state">
                        <i class="fas fa-clipboard-check"></i>
                        <div>No hay inspecciones realizadas</div>
                    </div>`;
            });
    }

    // =============================================
    // MODAL Y FORMULARIO
    // =============================================
    function openModal(id) {
        document.getElementById(id).classList.add('active');
    }

    function closeModal(id) {
        document.getElementById(id).classList.remove('active');
    }

    function openNuevaInspeccion() {
        resetForm();
        resetPhotos();
        cargarHabitacionesEnInspeccion();
        openModal('nuevaInspeccion');
    }
    
    // Cargar lista de habitaciones en el dropdown
    function cargarHabitacionesEnInspeccion() {
        const select = document.getElementById('inspeccionHabitacion');
        select.innerHTML = '<option value="">-- Cargando habitaciones --</option>';
        
        return fetch('api/get_rooms.php')
            .then(r => r.json())
            .then(data => {
                if (data.success && data.rooms && data.rooms.length > 0) {
                    select.innerHTML = '<option value="">-- Seleccionar habitación --</option>';
                    
                    // Ordenar por número de habitación
                    const rooms = data.rooms.sort((a, b) => {
                        const numA = parseInt(a.roomNumber || a);
                        const numB = parseInt(b.roomNumber || b);
                        return numA - numB;
                    });
                    
                    // Agregar todas las opciones en orden
                    rooms.forEach(room => {
                        const roomNum = String(room.roomNumber || room).trim();
                        if (!roomNum) return;
                        
                        const status = room.roomStatus || 'Sin estado';
                        const opt = document.createElement('option');
                        opt.value = roomNum;
                        opt.textContent = roomNum + ' - ' + status;
                        select.appendChild(opt);
                    });
                    return true;
                } else {
                    select.innerHTML = '<option value="">Error: No se pudieron cargar las habitaciones</option>';
                    return false;
                }
            })
            .catch(err => {
                console.error('Error cargando habitaciones:', err);
                select.innerHTML = '<option value="">Error al cargar habitaciones</option>';
                return false;
            });
    }

    function inspeccionarDesdeAsignacion(asignacionId, habitacion, camaristaId) {
        document.getElementById('inspeccionHabitacion').value = habitacion;
        document.getElementById('inspeccionCamarista').value = camaristaId || '';
        document.getElementById('inspeccionAsignacionId').value = asignacionId;
        
        document.getElementById('scoreRange').value = '100';
        updateScoreDisplay();
        document.getElementById('inspeccionObservaciones').value = '';
        document.getElementById('requiereReentrenamiento').checked = false;
        document.querySelectorAll('input[name="problemas"]').forEach(cb => cb.checked = false);
        
        // Buscar info de camarista (comentarios y fotos) en pendientes
        mostrarInfoCamarista(asignacionId);
        
        resetPhotos();
        
        // Cargar habitaciones y luego abrir el modal
        cargarHabitacionesEnInspeccion().then(() => {
            document.getElementById('inspeccionHabitacion').value = habitacion;
            openModal('nuevaInspeccion');
        });
    }
    
    function mostrarInfoCamarista(asignacionId) {
        const container = document.getElementById('camaristaInfoContainer');
        const pendiente = pendientes.find(p => p.id == asignacionId);
        
        if (!pendiente) {
            container.style.display = 'none';
            return;
        }
        
        const tieneComentario = pendiente.comentario_camarista && pendiente.comentario_camarista.trim() !== '';
        const tieneFotos = pendiente.fotos_limpieza && pendiente.fotos_limpieza.length > 0;
        
        // Siempre mostrar la sección de información de la camarista
        let html = '<div class="camarista-info-section">';
        html += '<h4><i class="fas fa-broom"></i> Información de la Camarista</h4>';
        
        // Comentario
        if (tieneComentario) {
            html += '<div class="camarista-comment">' + escapeHtml(pendiente.comentario_camarista) + '</div>';
        } else {
            html += '<div class="camarista-comment empty">Sin comentarios</div>';
        }
        
        // Fotos
        if (tieneFotos) {
            html += '<div style="margin-top:12px;"><strong style="font-size:12px;color:#1565c0;"><i class="fas fa-camera"></i> Fotos del trabajo (' + pendiente.fotos_limpieza.length + ')</strong></div>';
            html += '<div class="camarista-fotos-grid" style="margin-top:8px;">';
            pendiente.fotos_limpieza.forEach(function(foto) {
                const fotoUrl = 'api/imagen.php?f=' + encodeURIComponent(foto);
                html += '<div class="camarista-foto-thumb" onclick="abrirFotoCamaristaModal(\'' + fotoUrl + '\')">';
                html += '<img src="' + fotoUrl + '" alt="Foto limpieza">';
                html += '</div>';
            });
            html += '</div>';
        } else {
            html += '<div class="camarista-no-fotos"><i class="fas fa-image"></i> Sin fotos adjuntas</div>';
        }
        
        html += '</div>';
        
        container.innerHTML = html;
        container.style.display = 'block';
    }
    
    function abrirFotoCamaristaModal(fotoUrl) {
        event.stopPropagation();
        document.getElementById('fotoCamaristaModalImg').src = fotoUrl;
        document.getElementById('fotoCamaristaModal').classList.add('active');
    }
    
    function cerrarFotoCamaristaModal() {
        document.getElementById('fotoCamaristaModal').classList.remove('active');
    }

    function resetForm() {
        document.getElementById('inspeccionHabitacion').value = '';
        document.getElementById('inspeccionCamarista').value = '';
        document.getElementById('inspeccionAsignacionId').value = '';
        document.getElementById('scoreRange').value = '100';
        document.getElementById('scoreDisplay').textContent = '100';
        document.getElementById('scoreDisplay').style.color = '#28a745';
        document.getElementById('inspeccionObservaciones').value = '';
        document.getElementById('inspeccionEstadoHab').value = '';
        document.getElementById('requiereReentrenamiento').checked = false;
        document.querySelectorAll('input[name="problemas"]').forEach(cb => cb.checked = false);
        
        // Ocultar info de camarista
        document.getElementById('camaristaInfoContainer').style.display = 'none';
        document.getElementById('camaristaInfoContainer').innerHTML = '';
    }

    function updateScoreDisplay() {
        const score = document.getElementById('scoreRange').value;
        const display = document.getElementById('scoreDisplay');
        display.textContent = score;
        
        if (score >= 70) {
            display.style.color = '#28a745';
        } else if (score >= 50) {
            display.style.color = '#f39c12';
        } else {
            display.style.color = '#dc3545';
        }
    }

    function calcularPuntuacionAutomatica() {
        let puntuacion = 100;
        const checkboxes = document.querySelectorAll('input[name="problemas"]:checked');
        
        checkboxes.forEach(function(cb) {
            const item = cb.closest('.checklist-item');
            const severidad = item.querySelector('.severity').textContent.trim();
            
            switch (severidad) {
                case 'CRITICA': puntuacion -= 20; break;
                case 'ALTA': puntuacion -= 10; break;
                case 'MEDIA': puntuacion -= 5; break;
                case 'BAJA': puntuacion -= 2; break;
            }
        });
        
        if (puntuacion < 0) puntuacion = 0;
        
        document.getElementById('scoreRange').value = puntuacion;
        updateScoreDisplay();
        
        // Sugerir reentrenamiento si puntuación < 50
        if (puntuacion < 50) {
            document.getElementById('requiereReentrenamiento').checked = true;
        }
    }

    function guardarInspeccion() {
        const habitacion = document.getElementById('inspeccionHabitacion').value.trim();
        const camaristaId = document.getElementById('inspeccionCamarista').value;
        const asignacionId = document.getElementById('inspeccionAsignacionId').value;
        const puntuacion = parseInt(document.getElementById('scoreRange').value);
        const observaciones = document.getElementById('inspeccionObservaciones').value.trim();
        const requiereReentrenamiento = document.getElementById('requiereReentrenamiento').checked;
        const estadoHabNew = document.getElementById('inspeccionEstadoHab').value;
        
        if (!habitacion) {
            showToast('Ingrese la habitación', 'error');
            return;
        }
        
        const problemasChecked = Array.from(document.querySelectorAll('input[name="problemas"]:checked')).map(cb => cb.value);
        const resultado = puntuacion >= 70 ? 'APROBADA' : 'RECHAZADA';
        
        fetch('api/guardar_inspeccion.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                asignacion_id: asignacionId || null,
                habitacion: habitacion,
                camarista_id: camaristaId || null,
                puntuacion: puntuacion,
                resultado: resultado,
                problemas: problemasChecked,
                observaciones: observaciones,
                requiere_reentrenamiento: requiereReentrenamiento ? 1 : 0
            })
        })
        .then(r => r.json())
        .then(async data => {
            if (data.success) {
                const inspeccionId = data.inspeccion_id;
                
                // Cambiar estado de habitación si fue seleccionado
                if (estadoHabNew) {
                    try {
                        await cambiarEstadoHabitacion(habitacion, estadoHabNew);
                    } catch (err) {
                        console.error('Error al cambiar estado:', err);
                    }
                }
                
                // Subir fotos si hay
                if (uploadedPhotos.length > 0) {
                    const fotosSubidas = await uploadPhotos(inspeccionId);
                    if (!fotosSubidas) {
                        showToast('Inspección guardada pero hubo error al subir algunas fotos', 'warning');
                    } else {
                        showToast('Inspección guardada exitosamente', 'success');
                    }
                } else {
                    showToast('Inspección guardada exitosamente', 'success');
                }
                
                closeModal('nuevaInspeccion');
                resetForm();
                resetPhotos();
                loadPendientes();
                loadInspecciones();
            } else {
                showToast(data.error || 'Error al guardar', 'error');
            }
        })
        .catch(() => showToast('Error de conexión', 'error'));
    }
    
    // Cambiar estado de habitación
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
        .catch(err => {
            console.error('✗ Error de conexión:', err.message);
            return false;
        });
    }

    // =============================================
    // UTILIDADES
    // =============================================
    function escapeHtml(s) {
        if (!s) return '';
        return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function showToast(msg, type) {
        const toast = document.createElement('div');
        toast.style.cssText = 'position:fixed;bottom:24px;right:24px;padding:16px 24px;border-radius:10px;color:white;font-weight:600;z-index:3000;animation:slideIn 0.4s ease;box-shadow:0 8px 25px rgba(0,0,0,0.2);';
        toast.style.background = type === 'success' ? 'linear-gradient(135deg, #28a745, #20c997)' : 'linear-gradient(135deg, #e74c3c, #c0392b)';
        toast.textContent = msg;
        document.body.appendChild(toast);
        setTimeout(() => toast.remove(), 3500);
    }

    // =============================================
    // DARK MODE
    // =============================================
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
    // MANEJO DE FOTOS
    // =============================================
    function handlePhotoSelect(e) {
        const files = Array.from(e.target.files);
        
        // Límite máximo basado en php.ini (2MB en este servidor)
        const MAX_FILE_SIZE = 2 * 1024 * 1024; // 2MB - límite del servidor
        
        if (uploadedPhotos.length + files.length > MAX_PHOTOS) {
            showToast(`Máximo ${MAX_PHOTOS} fotos permitidas`, 'error');
            return;
        }
        
        files.forEach(file => {
            if (!file.type.startsWith('image/')) {
                showToast('Solo se permiten imágenes', 'error');
                return;
            }
            
            // NO validar tamaño aquí - compressImage() lo reducirá automáticamente
            // if (file.size > MAX_FILE_SIZE) {
            //     showToast(`La imagen es muy grande (máx ${MAX_FILE_SIZE / 1024 / 1024}MB)`, 'error');
            //     return;
            // }
            
            addPhotoPreview(file);
        });
        
        e.target.value = '';
    }

    function addPhotoPreview(file) {
        // Comprimir imagen antes de procesar
        compressImage(file, (compressedFile) => {
            const reader = new FileReader();
            
            reader.onload = function(e) {
                const photoId = 'temp_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
                
                const photo = {
                    id: photoId,
                    file: compressedFile, // Usar archivo comprimido
                    preview: e.target.result,
                    uploaded: false,
                    uploading: false,
                    comentario: ''
                };
                
                uploadedPhotos.push(photo);
                renderPhotoGrid();
            };
            
            reader.readAsDataURL(compressedFile);
        });
    }
    
    // Función para comprimir imágenes
    function compressImage(file, callback) {
        const reader = new FileReader();
        
        reader.onload = function(e) {
            const img = new Image();
            img.onload = function() {
                const canvas = document.createElement('canvas');
                let width = img.width;
                let height = img.height;
                
                // Redimensionar si es muy grande
                const maxDimension = 1920;
                if (width > maxDimension || height > maxDimension) {
                    const ratio = width > height ? maxDimension / width : maxDimension / height;
                    width = Math.round(width * ratio);
                    height = Math.round(height * ratio);
                }
                
                canvas.width = width;
                canvas.height = height;
                
                const ctx = canvas.getContext('2d');
                ctx.drawImage(img, 0, 0, width, height);
                
                // Convertir a blob con compresión
                canvas.toBlob((blob) => {
                    // Si la compresión fue efectiva, usar el blob comprimido
                    if (blob.size < file.size) {
                        console.log(`Imagen comprimida: ${(file.size / 1024 / 1024).toFixed(2)}MB → ${(blob.size / 1024 / 1024).toFixed(2)}MB`);
                        const compressedFile = new File([blob], file.name, { type: 'image/jpeg' });
                        callback(compressedFile);
                    } else {
                        // Si no se comprime bien, usar original
                        console.log('Imagen original es más pequeña, usando original');
                        callback(file);
                    }
                }, 'image/jpeg', 0.85); // 85% de calidad
            };
            img.src = e.target.result;
        };
        
        reader.readAsDataURL(file);
    }

    function renderPhotoGrid() {
        const grid = document.getElementById('photoGrid');
        grid.innerHTML = '';
        
        uploadedPhotos.forEach((photo, index) => {
            const photoItem = document.createElement('div');
            photoItem.className = 'photo-item';
            
            let statusHtml = '';
            if (photo.uploading) {
                statusHtml = '<div class="photo-status"><i class="fas fa-spinner fa-spin"></i></div>';
            } else if (!photo.uploaded) {
                statusHtml = '<div class="photo-status" style="background:rgba(40,167,69,0.9);"><i class="fas fa-check"></i></div>';
            }
            
            photoItem.innerHTML = `
                <img src="${photo.preview || photo.ruta}" alt="Foto ${index + 1}">
                <div class="photo-overlay">
                    <div class="photo-actions">
                        <button onclick="event.stopPropagation(); addCommentToPhoto('${photo.id}')">
                            <i class="fas fa-comment"></i>
                        </button>
                        <button class="btn-delete" onclick="event.stopPropagation(); removePhoto('${photo.id}')">
                            <i class="fas fa-trash"></i>
                        </button>
                    </div>
                </div>
                ${photo.comentario ? `<div class="photo-comment">${escapeHtml(photo.comentario)}</div>` : ''}
                ${statusHtml}
            `;
            
            grid.appendChild(photoItem);
        });
        
        updatePhotoCounter();
    }

    function updatePhotoCounter() {
        document.getElementById('photoCounter').textContent = `${uploadedPhotos.length}/${MAX_PHOTOS}`;
    }

    function addCommentToPhoto(photoId) {
        const photo = uploadedPhotos.find(p => p.id === photoId);
        if (!photo) return;
        
        document.getElementById('commentPhotoId').value = photoId;
        document.getElementById('commentText').value = photo.comentario || '';
        openModal('photoCommentModal');
    }

    function savePhotoComment() {
        const photoId = document.getElementById('commentPhotoId').value;
        const comentario = document.getElementById('commentText').value;
        
        const photo = uploadedPhotos.find(p => p.id === photoId);
        if (photo) {
            photo.comentario = comentario;
            renderPhotoGrid();
            closeModal('photoCommentModal');
        }
    }

    function removePhoto(photoId) {
        if (!confirm('¿Eliminar esta foto?')) return;
        
        const photoIndex = uploadedPhotos.findIndex(p => p.id === photoId);
        if (photoIndex !== -1) {
            uploadedPhotos.splice(photoIndex, 1);
            renderPhotoGrid();
        }
    }

    async function uploadPhotos(inspeccionId) {
        const photosToUpload = uploadedPhotos.filter(p => !p.uploaded);
        
        if (photosToUpload.length === 0) return true;
        
        showToast(`Subiendo ${photosToUpload.length} foto(s)...`, 'info');
        
        for (let i = 0; i < photosToUpload.length; i++) {
            const photo = photosToUpload[i];
            
            const photoIndex = uploadedPhotos.findIndex(p => p.id === photo.id);
            if (photoIndex !== -1) {
                uploadedPhotos[photoIndex].uploading = true;
            }
            renderPhotoGrid();
            
            const formData = new FormData();
            formData.append('foto', photo.file);
            formData.append('inspeccion_id', inspeccionId);
            formData.append('tipo', 'evidencia');
            formData.append('comentario', photo.comentario || '');
            formData.append('orden', i + 1);
            
            try {
                const response = await fetch('api/subir_foto_inspeccion.php', {
                    method: 'POST',
                    body: formData,
                    credentials: 'same-origin',
                    mode: 'same-origin'
                });
                
                let data;
                try {
                    data = await response.json();
                } catch (parseError) {
                    console.error('Parse error:', parseError);
                    throw new Error(`Error al procesar respuesta (HTTP ${response.status}): ${response.statusText}`);
                }
                
                if (data.success) {
                    photo.uploaded = true;
                    photo.uploading = false;
                } else {
                    throw new Error(data.error || 'Error al subir foto');
                }
            } catch (error) {
                console.error('Error uploading photo:', error);
                console.error('Photo file:', photo.file);
                console.error('Photo file size:', photo.file.size);
                console.error('Photo file type:', photo.file.type);
                showToast(`Error al subir foto ${i + 1}: ${error.message}`, 'error');
                photo.uploading = false;
                renderPhotoGrid();
                return false;
            }
        }
        
        renderPhotoGrid();
        return true;
    }

    function resetPhotos() {
        uploadedPhotos = [];
        renderPhotoGrid();
    }

    // =============================================
    // VER DETALLE DE INSPECCIÓN
    // =============================================
    function verDetalleInspeccion(inspeccionId) {
        const inspeccion = inspecciones.find(i => i.id === inspeccionId);
        if (!inspeccion) {
            showToast('Inspección no encontrada', 'error');
            return;
        }
        
        const scoreColor = inspeccion.puntuacion >= 70 ? '#28a745' : (inspeccion.puntuacion >= 50 ? '#f39c12' : '#dc3545');
        
        let html = `
            <div class="detail-section">
                <div style="text-align:center; margin-bottom:20px;">
                    <div style="font-size:64px; font-weight:800; color:${scoreColor};">
                        ${inspeccion.puntuacion}<small style="font-size:24px;">/100</small>
                    </div>
                    <span class="inspection-badge ${inspeccion.resultado === 'RECHAZADA' ? 'badge-rechazada' : 'badge-aprobada'}" style="font-size:14px; padding:8px 20px;">
                        ${inspeccion.resultado}
                    </span>
                </div>
            </div>
            
            <div class="detail-section">
                <h4><i class="fas fa-info-circle"></i> Información General</h4>
                <div class="detail-grid">
                    <div class="detail-item">
                        <span class="detail-label">Habitación:</span>
                        <span class="detail-value">${escapeHtml(inspeccion.habitacion)}</span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Camarista:</span>
                        <span class="detail-value">${escapeHtml(inspeccion.camarista || 'N/A')}</span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Inspector:</span>
                        <span class="detail-value">${escapeHtml(inspeccion.inspector || 'N/A')}</span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Fecha:</span>
                        <span class="detail-value">${inspeccion.fecha}</span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Re-entrenamiento:</span>
                        <span class="detail-value">${inspeccion.requiere_reentrenamiento ? 'Sí' : 'No'}</span>
                    </div>
                </div>
            </div>
        `;
        
        // INFO DE LA CAMARISTA (comentarios y fotos de limpieza)
        const tieneComentarioCamarista = inspeccion.comentario_camarista && inspeccion.comentario_camarista.trim() !== '';
        const tieneFotosLimpieza = inspeccion.fotos_limpieza && inspeccion.fotos_limpieza.length > 0;
        
        if (tieneComentarioCamarista || tieneFotosLimpieza) {
            html += `<div class="camarista-info-section">
                <h4><i class="fas fa-broom"></i> Reporte de la Camarista</h4>`;
            
            if (tieneComentarioCamarista) {
                html += `<div class="camarista-comment">${escapeHtml(inspeccion.comentario_camarista)}</div>`;
            } else {
                html += `<div class="camarista-comment empty">Sin comentarios</div>`;
            }
            
            if (tieneFotosLimpieza) {
                html += `<div style="margin-top:12px;"><strong style="font-size:12px;color:#1565c0;"><i class="fas fa-camera"></i> Fotos del trabajo (${inspeccion.fotos_limpieza.length})</strong></div>`;
                html += `<div class="camarista-fotos-grid" style="margin-top:8px;">`;
                inspeccion.fotos_limpieza.forEach(function(foto) {
                    const fotoUrl = 'api/imagen.php?f=' + encodeURIComponent(foto);
                    html += `<div class="camarista-foto-thumb" onclick="abrirFotoCamaristaModal('${fotoUrl}')">
                        <img src="${fotoUrl}" alt="Foto limpieza">
                    </div>`;
                });
                html += `</div>`;
            }
            
            html += `</div>`;
        }
        
        // Problemas encontrados
        if (inspeccion.problemas && inspeccion.problemas.length > 0) {
            html += `
                <div class="detail-section">
                    <h4><i class="fas fa-exclamation-triangle"></i> Problemas Encontrados</h4>
                    <div>`;
            inspeccion.problemas.forEach(p => {
                html += `<span class="problem-tag">${escapeHtml(p)}</span>`;
            });
            html += `</div></div>`;
        }
        
        // Observaciones del inspector
        if (inspeccion.observaciones) {
            html += `
                <div class="detail-section">
                    <h4><i class="fas fa-comment"></i> Observaciones del Inspector</h4>
                    <div style="font-size:13px; line-height:1.6;">
                        ${escapeHtml(inspeccion.observaciones)}
                    </div>
                </div>
            `;
        }
        
        // Fotos de evidencia del inspector
        html += `
            <div class="detail-section">
                <h4><i class="fas fa-images"></i> Fotos de Evidencia (Inspector)</h4>
                <div id="inspectionPhotosGallery">
                    <div style="text-align:center; padding:20px; color:var(--muted);">
                        <i class="fas fa-spinner fa-spin"></i> Cargando fotos...
                    </div>
                </div>
            </div>
        `;
        
        document.getElementById('detalleInspeccionContent').innerHTML = html;
        openModal('detalleInspeccionModal');
        
        // Cargar fotos
        cargarFotosInspeccion(inspeccionId);
    }

    function cargarFotosInspeccion(inspeccionId) {
        fetch(`api/fotos_inspeccion.php?inspeccion_id=${inspeccionId}`)
            .then(r => r.json())
            .then(data => {
                if (data.success && data.fotos && data.fotos.length > 0) {
                    currentInspectionPhotos = data.fotos;
                    renderFotosGaleria();
                } else {
                    document.getElementById('inspectionPhotosGallery').innerHTML = `
                        <div class="no-photos">
                            <i class="fas fa-camera"></i>
                            <div>No hay fotos para esta inspección</div>
                        </div>
                    `;
                }
            })
            .catch(err => {
                document.getElementById('inspectionPhotosGallery').innerHTML = `
                    <div class="no-photos">
                        <i class="fas fa-camera"></i>
                        <div>No hay fotos para esta inspección</div>
                    </div>
                `;
            });
    }

    function renderFotosGaleria() {
        const gallery = document.getElementById('inspectionPhotosGallery');
        
        if (currentInspectionPhotos.length === 0) {
            gallery.innerHTML = `
                <div class="no-photos">
                    <i class="fas fa-camera"></i>
                    <div>No hay fotos para esta inspección</div>
                </div>
            `;
            return;
        }
        
        let html = '<div class="photo-gallery">';
        currentInspectionPhotos.forEach((foto, index) => {
            // Usar proxy PHP para servir imágenes (evita problemas de autenticación)
            const imgUrl = 'api/imagen.php?f=' + encodeURIComponent(foto.ruta);
            html += `
                <div class="photo-gallery-item" onclick="openLightbox(${index})">
                    <img src="${imgUrl}" alt="Foto ${index + 1}">
                    ${foto.comentario ? `<div class="photo-caption">${escapeHtml(foto.comentario)}</div>` : ''}
                </div>
            `;
        });
        html += '</div>';
        
        gallery.innerHTML = html;
    }

    // =============================================
    // LIGHTBOX
    // =============================================
    function openLightbox(index) {
        currentPhotoIndex = index;
        updateLightbox();
        document.getElementById('photoLightbox').classList.add('active');
    }

    function closeLightbox() {
        document.getElementById('photoLightbox').classList.remove('active');
    }

    function navigateLightbox(direction) {
        currentPhotoIndex += direction;
        if (currentPhotoIndex < 0) currentPhotoIndex = currentInspectionPhotos.length - 1;
        if (currentPhotoIndex >= currentInspectionPhotos.length) currentPhotoIndex = 0;
        updateLightbox();
    }

    function updateLightbox() {
        const foto = currentInspectionPhotos[currentPhotoIndex];
        if (!foto) return;
        
        // Usar proxy PHP para servir imágenes
        const imgUrl = 'api/imagen.php?f=' + encodeURIComponent(foto.ruta);
        document.getElementById('lightboxImage').src = imgUrl;
        document.getElementById('lightboxCaption').textContent = foto.comentario || `Foto ${currentPhotoIndex + 1} de ${currentInspectionPhotos.length}`;
    }

    // Cerrar modales/lightbox con ESC
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            if (document.getElementById('photoLightbox').classList.contains('active')) {
                closeLightbox();
            } else {
                document.querySelectorAll('.modal-overlay.active').forEach(m => m.classList.remove('active'));
            }
        }
        // Navegación lightbox con flechas
        if (document.getElementById('photoLightbox').classList.contains('active')) {
            if (e.key === 'ArrowLeft') navigateLightbox(-1);
            if (e.key === 'ArrowRight') navigateLightbox(1);
        }
    });
    </script>

<?php
$content = ob_get_clean();

// Renderizar con template base
TemplateHelper::layout('base', [
    'pageTitle' => 'Inspecciones - ' . htmlspecialchars($sistemaNombre),
    'currentPage' => 'inspecciones',
    'auth' => $auth,
    'content' => $content
]);
?>

<!-- MODAL: Nueva Inspección -->
<div class="modal-overlay" id="nuevaInspeccion">
    <div class="modal">
        <div class="modal-header">
            <h3><i class="fas fa-clipboard-check"></i> Nueva Inspección de Calidad</h3>
            <button class="modal-close" onclick="closeModal('nuevaInspeccion')">&times;</button>
        </div>
        <div class="modal-body">
            <input type="hidden" id="inspeccionAsignacionId" value="">
            
            <!-- Info de la camarista (comentarios y fotos) -->
            <div id="camaristaInfoContainer" style="display:none;"></div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Habitación *</label>
                    <select id="inspeccionHabitacion" required style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 8px; font-size: 14px;">
                        <option value="">-- Cargando habitaciones --</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Camarista</label>
                    <select id="inspeccionCamarista">
                        <option value="">Seleccionar...</option>
                        <?php foreach ($camaristas as $c): ?>
                        <option value="<?php echo $c['id']; ?>"><?php echo htmlspecialchars($c['nombre'] . ' ' . $c['apellido']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="score-slider">
                <label style="font-weight: 600; display: block; margin-bottom: 8px;">Puntuación General</label>
                <div style="background: #e3f2fd; border-left: 4px solid #2196f3; padding: 12px; border-radius: 8px; margin-bottom: 16px; font-size: 12px; color: #1565c0;">
                    <i class="fas fa-info-circle"></i> <strong>Descuento automático:</strong> 
                    La puntuación se ajusta al marcar problemas (Crítica: -20pts, Alta: -10pts, Media: -5pts, Baja: -2pts)
                </div>
                <div class="score-display" id="scoreDisplay">100</div>
                <input type="range" id="scoreRange" min="0" max="100" value="100" step="5">
                <div style="display: flex; justify-content: space-between; font-size: 11px; color: var(--muted); margin-top: 6px;">
                    <span>0 - Deficiente</span>
                    <span>100 - Excelente</span>
                </div>
            </div>

            <div class="form-group">
                <label style="font-weight: 600; margin-bottom: 12px; display: block;">Problemas Encontrados</label>
                <?php foreach ($problemasPorCategoria as $categoria => $items): ?>
                <div class="checklist-group">
                    <h4><i class="fas fa-folder"></i> <?php echo htmlspecialchars($categoria); ?></h4>
                    <div class="checklist-items">
                        <?php foreach ($items as $p): ?>
                        <div class="checklist-item">
                            <input type="checkbox" id="prob_<?php echo $p['codigo']; ?>" value="<?php echo $p['codigo']; ?>" name="problemas">
                            <label for="prob_<?php echo $p['codigo']; ?>"><?php echo htmlspecialchars($p['descripcion']); ?></label>
                            <span class="severity <?php echo $p['severidad']; ?>"><?php echo $p['severidad']; ?></span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="form-group">
                <label>Estado de Habitación <small style="color: #999;">(Actualizar en Front Office)</small></label>
                <select id="inspeccionEstadoHab" style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 8px; font-size: 14px;">
                    <option value="">-- Sin cambio --</option>
                    <option value="disponible">✓ Vacante</option>
                    <option value="ocupada">🏠 Ocupada</option>
                </select>
            </div>

            <div class="form-group">
                <label>Observaciones</label>
                <textarea id="inspeccionObservaciones" rows="3" placeholder="Comentarios adicionales..."></textarea>
            </div>

            <!-- Sección de fotos -->
            <div class="photo-upload-section" id="photoUploadSection">
                <div class="photo-upload-header">
                    <h4><i class="fas fa-camera"></i> Fotos de evidencia</h4>
                    <span class="photo-counter" id="photoCounter">0/5</span>
                </div>
                <div class="photo-grid" id="photoGrid"></div>
                <input type="file" id="photoInput" class="photo-input" accept="image/*" multiple>
                <div class="upload-placeholder" onclick="document.getElementById('photoInput').click()">
                    <i class="fas fa-cloud-upload-alt"></i>
                    <span>Click para subir fotos<br>(Máximo 5 fotos, 10MB c/u)</span>
                </div>
            </div>

            <div class="form-group">
                <label style="display: flex; align-items: center; gap: 10px; cursor: pointer;">
                    <input type="checkbox" id="requiereReentrenamiento" style="width: 18px; height: 18px;">
                    <span>Requiere re-entrenamiento</span>
                </label>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" onclick="closeModal('nuevaInspeccion')">Cancelar</button>
            <button class="btn btn-success" onclick="guardarInspeccion()">
                <i class="fas fa-save"></i> Guardar Inspección
            </button>
        </div>
    </div>
</div>

<!-- MODAL: Detalle de Inspección -->
<div class="modal-overlay" id="detalleInspeccionModal">
    <div class="modal" style="max-width: 700px;">
        <div class="modal-header">
            <h3><i class="fas fa-clipboard-check"></i> Detalle de Inspección</h3>
            <button class="modal-close" onclick="closeModal('detalleInspeccionModal')">&times;</button>
        </div>
        <div class="modal-body" id="detalleInspeccionContent">
            <!-- Contenido dinámico -->
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" onclick="closeModal('detalleInspeccionModal')">Cerrar</button>
        </div>
    </div>
</div>

<!-- MODAL: Comentario de foto -->
<div class="modal-overlay" id="photoCommentModal">
    <div class="modal">
        <div class="modal-header">
            <h3><i class="fas fa-comment"></i> Comentario de Foto</h3>
            <button class="modal-close" onclick="closeModal('photoCommentModal')">&times;</button>
        </div>
        <div class="modal-body">
            <input type="hidden" id="commentPhotoId">
            <div class="form-group">
                <label>Comentario</label>
                <textarea id="commentText" rows="3" placeholder="Agregar comentario a la foto..."></textarea>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" onclick="closeModal('photoCommentModal')">Cancelar</button>
            <button class="btn btn-primary" onclick="savePhotoComment()">
                <i class="fas fa-save"></i> Guardar
            </button>
        </div>
    </div>
</div>

<!-- LIGHTBOX para fotos -->
<div class="lightbox" id="photoLightbox">
    <button class="lightbox-close" onclick="closeLightbox()">&times;</button>
    <button class="lightbox-nav prev" onclick="navigateLightbox(-1)"><i class="fas fa-chevron-left"></i></button>
    <div class="lightbox-content">
        <img src="" alt="Foto" id="lightboxImage">
    </div>
    <button class="lightbox-nav next" onclick="navigateLightbox(1)"><i class="fas fa-chevron-right"></i></button>
    <div class="lightbox-caption" id="lightboxCaption"></div>
</div>

<!-- Modal Foto Camarista Fullscreen -->
<div class="foto-camarista-modal" id="fotoCamaristaModal" onclick="cerrarFotoCamaristaModal()">
    <button class="foto-camarista-modal-close" onclick="cerrarFotoCamaristaModal()">&times;</button>
    <img id="fotoCamaristaModalImg" src="" alt="Foto limpieza">
</div>

<script>
    // Inicializar listeners de modales después de que se cargan
    document.addEventListener('DOMContentLoaded', initializeModalListeners);
</script>