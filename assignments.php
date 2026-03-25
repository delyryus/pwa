<?php
/**
 * assignments.php - Dashboard de asignaciones con vista Gantt diaria + AUTO-ASIGNACIÓN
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

$user = $auth->getUser();
$config = Config::getInstance();
$db = Database::getInstance();

$sistemaNombre = $config->get('sistema_nombre', 'Aureo');
$isAdmin = $auth->isAdmin();
$isSupervisor = $auth->isSupervisor();

// Start buffering content
ob_start();
?>
    <!-- JAVASCRIPT PRIMERO (antes del HTML para que las funciones estén disponibles) -->
    <script type="text/javascript">
    'use strict';
    console.log('🚀 JavaScript iniciado en assignments.php');
    

    
let currentDate = new Date();
let camaristas = [];
let asignaciones = [];
let rutas = [];  // NUEVO: almacenar rutas agrupadas
let currentTaskId = null;
const HOUR_WIDTH = 66.67;
const HOURS = Array.from({ length: 24 }, (_, i) => i);

// CONFIGURACIÓN DE TURNOS: Inyectada desde PHP
<?php
$turnoAmInicio = $config->get('turno_am_inicio', '06:00');
$turnoAmFin = $config->get('turno_am_fin', '14:00');
$turnoAmInicioParts = explode(':', $turnoAmInicio);
$turnoAmIniciohoras = intval($turnoAmInicioParts[0]) + intval($turnoAmInicioParts[1]) / 60;
?>
let TURNO_OFFSET = <?php echo json_encode($turnoAmIniciohoras); ?>; // Hora de inicio del turno en formato decimal
let TURNO_INICIO = "<?php echo htmlspecialchars($turnoAmInicio); ?>";  // Formato HH:MM
let TURNO_FIN = "<?php echo htmlspecialchars($turnoAmFin); ?>";      // Formato HH:MM
console.log('⚙️ Configuración cargada - TURNO_OFFSET:', TURNO_OFFSET, 'TURNO_INICIO:', TURNO_INICIO, 'TURNO_FIN:', TURNO_FIN);

    // =============================================
    // INICIALIZACIÓN
    // =============================================
    document.addEventListener('DOMContentLoaded', function() {
        console.log('📰 DOMContentLoaded triggered');
        initDatePicker();
        renderHoursHeader();
        loadCamaristas();
        updateCurrentTimeLine();
        setInterval(updateCurrentTimeLine, 60000);
        
        // Cerrar modales con click fuera
        document.querySelectorAll('.modal-overlay').forEach(m => {
            m.addEventListener('click', function(e) {
                if (e.target === this) closeModal(this.id);
            });
        });
        
        // Dark mode
        initDarkMode();
    });

    // =============================================
    // FECHA Y NAVEGACIÓN
    // =============================================
    function initDatePicker() {
        document.getElementById('datePicker').value = formatDateISO(currentDate);
        document.getElementById('autoAsignarFecha').value = formatDateISO(currentDate);
        updateDateLabel();
    }

    function formatDateISO(d) {
        return d.toISOString().split('T')[0];
    }

    function formatDateDisplay(d) {
        return d.toLocaleDateString('es-ES', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' });
    }

    function updateDateLabel() {
        document.getElementById('currentDateLabel').textContent = formatDateDisplay(currentDate);
        document.getElementById('datePicker').value = formatDateISO(currentDate);
        document.getElementById('autoAsignarFecha').value = formatDateISO(currentDate);
    }

    function changeDate(delta) {
        currentDate.setDate(currentDate.getDate() + delta);
        updateDateLabel();
        loadData();
    }

    function loadDate(dateStr) {
        currentDate = new Date(dateStr + 'T00:00:00');
        updateDateLabel();
        loadData();
    }

    function goToday() {
        currentDate = new Date();
        updateDateLabel();
        loadData();
    }

    // =============================================
    // GANTT HEADER
    // =============================================
    function renderHoursHeader() {
        const header = document.getElementById('hoursHeader');
        header.innerHTML = '';
        const now = new Date();
        const currentHour = now.getHours() + now.getMinutes() / 60;
        const isToday = formatDateISO(currentDate) === formatDateISO(now);
        
        // Generar horas a partir de TURNO_OFFSET (inicio del turno)
        // Mostrar 16 horas comenzando desde TURNO_OFFSET (cubre AM 06:00-14:00, PM 14:00-22:00, etc)
        const startHour = Math.floor(TURNO_OFFSET);
        const numHoras = 16; // Mostrar 16 horas (suficiente para cualquier turno)
        
        for (let i = 0; i < numHoras; i++) {
            const h = (startHour + i) % 24; // Maneja el pase de medianoche
            const div = document.createElement('div');
            
            // Aplicar clase 'current' si esta es la hora actual
            const isCurrentHour = isToday && Math.floor(currentHour) === h && currentHour >= TURNO_OFFSET && currentHour < TURNO_OFFSET + numHoras;
            div.className = 'gantt-hour' + (isCurrentHour ? ' current' : '');
            div.textContent = h.toString().padStart(2, '0') + ':00';
            header.appendChild(div);
        }
    }

    // =============================================
    // CARGA DE DATOS
    // =============================================
    function loadCamaristas() {
        fetch('api/camaristas.php')
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    camaristas = data.camaristas;
                    // PRIMERO: Crear estructura base (antes de cargar asignaciones)
                    renderCamaristasColumn();
                    renderGanttRows();
                    populateCamaristaSelect();
                    // LUEGO: Cargar datos y tareas
                    loadData();
                }
            })
            .catch(err => console.error('Error:', err));
    }

    function loadHabitacionesSucias() {
        // Obtener habitaciones ya asignadas para hoy
        const habitacionesAsignadas = asignaciones
            .filter(a => !['cancelada', 'rechazada', 'completada', 'supervisada'].includes(a.estado))
            .map(a => a.habitacion);
        
        fetch('api/fetch_data.php')
            .then(r => r.json())
            .then(data => {
                if (data.success && data.rooms) {
                    const habitacionesSucias = data.rooms
                        .filter(r => {
                            const roomStatus = (r.roomStatus || '').toUpperCase();
                            const esSucia = roomStatus === 'DIRTY' || roomStatus === 'DI';
                            const noAsignada = !habitacionesAsignadas.includes(r.roomNumber);
                            return esSucia && noAsignada;
                        })
                        .sort((a, b) => parseInt(a.roomNumber) - parseInt(b.roomNumber));
                    
                    const select = document.getElementById('taskHabitacion');
                    select.innerHTML = '<option value="">Seleccionar habitación...</option>';
                    
                    habitacionesSucias.forEach(h => {
                        const opt = document.createElement('option');
                        opt.value = h.roomNumber;
                        const fo = h.foStatus === 'OCC' || h.foStatus === 'OCCUPIED' ? 'Ocupada' : 'Libre';
                        opt.textContent = `${h.roomNumber} - ${h.roomType || 'N/A'} (${fo})`;
                        select.appendChild(opt);
                    });
                    
                    if (habitacionesSucias.length === 0) {
                        select.innerHTML = '<option value="">No hay habitaciones disponibles</option>';
                    }
                }
            })
            .catch(err => {
                document.getElementById('taskHabitacion').innerHTML = '<option value="">Error al cargar</option>';
            });
    }

    function loadData() {
        const fecha = formatDateISO(currentDate);
        fetch(`api/asignaciones.php?fecha=${fecha}`)
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    asignaciones = data.asignaciones;
                    console.log('📊 asignaciones cargadas:', asignaciones.length);
                    console.log('   - Sin camarista:', asignaciones.filter(a => !a.camarista_id).length);
                    console.log('   - Con camarista:', asignaciones.filter(a => a.camarista_id).length);
                    
                    // Verificar si hay asignaciones sin camarista (modo hojas de ruta)
                    if (asignaciones.some(a => !a.camarista_id)) {
                        console.log('✅ Modo HOJAS DE RUTA activado');
                        loadRutas(fecha);
                    } else {
                        console.log('📋 Modo CLÁSICO (solo camaristas)');
                        rutas = [];
                        renderCamaristasColumn();
                        renderGanttRows();
                        renderTasks();
                    }
                    updateSummary();
                    updateCurrentTimeLine();
                    loadHabitacionesSucias();
                }
            })
            .catch(err => console.error('Error:', err));
    }
    
    // Cargar hojas de ruta (construidas desde asignaciones sin camarista)
    function loadRutas(fecha) {
        // Construir rutas desde asignaciones sin camarista
        const asignacionesSinCamarista = asignaciones.filter(a => !a.camarista_id);
        
        if (asignacionesSinCamarista.length === 0) {
            rutas = [];
            renderCamaristasColumn();
            renderGanttRows();
            renderTasks();
            return;
        }
        
        // Agrupar por ruta_id (si existe) o crear una ruta general
        const rutasMap = {};
        
        asignacionesSinCamarista.forEach(a => {
            const rutaId = a.ruta_id || 'sin-asignar-general';
            
            if (!rutasMap[rutaId]) {
                rutasMap[rutaId] = {
                    ruta_id: rutaId,
                    camarista_id: null,
                    camarista_nombre: 'Sin asignar',
                    camarista_color: '#FF6B6B',
                    cantidad_habitaciones: 0,
                    habitaciones: [],
                    hora_inicio: a.hora_inicio,
                    hora_fin: a.hora_fin,
                    total_puntaje: 0
                };
            }
            
            rutasMap[rutaId].cantidad_habitaciones++;
            rutasMap[rutaId].habitaciones.push(a.habitacion);
            rutasMap[rutaId].total_puntaje += (a.puntaje || 12);
            
            // Actualizar horarios
            if (a.hora_inicio < rutasMap[rutaId].hora_inicio) {
                rutasMap[rutaId].hora_inicio = a.hora_inicio;
            }
            if (a.hora_fin > rutasMap[rutaId].hora_fin) {
                rutasMap[rutaId].hora_fin = a.hora_fin;
            }
        });
        
        rutas = Object.values(rutasMap);
        
        // IMPORTANTE: Actualizar la sidebar DESPUÉS de construir rutas
        renderCamaristasColumn();
        renderGanttRows();
        renderTasks();
    }

    // =============================================
    // RENDERIZADO
    // =============================================
    function renderCamaristasColumn() {
        const col = document.getElementById('camaristasColumn');
        col.innerHTML = '';
        
        // Check if there are routes without camarista assigned
        const hayRutasSinAsignar = rutas && rutas.length > 0 && rutas.some(r => !r.camarista_id);
        
        // Si hay rutas sin camarista, mostrar sin agrupar
        if (hayRutasSinAsignar) {
            rutas.forEach((r) => {
                if (!r.camarista_id) {
                    const rutaRow = document.createElement('div');
                    rutaRow.className = 'gantt-sidebar-row sin-asignar';
                    rutaRow.dataset.rutaId = r.ruta_id;
                    
                    const contenido = document.createElement('div');
                    contenido.style.flex = '1';
                    contenido.style.display = 'flex';
                    contenido.style.alignItems = 'center';
                    contenido.style.gap = '12px';
                    contenido.style.minWidth = '0';
                    contenido.style.cursor = 'pointer';
                    
                    const avatar = document.createElement('div');
                    avatar.className = 'camarista-avatar';
                    avatar.style.background = '#FF6B6B';
                    avatar.style.border = '2px dashed #cccccc';
                    avatar.innerHTML = '<i class="fas fa-route"></i>';
                    
                    const info = document.createElement('div');
                    info.className = 'camarista-info';
                    info.innerHTML = `
                        <div class="camarista-name">${r.ruta_id}</div>
                        <div class="camarista-turno">${r.cantidad_habitaciones} hab</div>`;
                    
                    contenido.appendChild(avatar);
                    contenido.appendChild(info);
                    
                    const btnEliminar = document.createElement('button');
                    btnEliminar.className = 'btn-icon-small';
                    btnEliminar.title = 'Eliminar ruta';
                    btnEliminar.style.cssText = `
                        background: #FF6B6B;
                        color: white;
                        border: none;
                        border-radius: 4px;
                        padding: 6px 10px;
                        cursor: pointer;
                        font-size: 14px;
                        flex-shrink: 0;
                        transition: all 0.2s;
                    `;
                    btnEliminar.innerHTML = '<i class="fas fa-trash"></i>';
                    btnEliminar.addEventListener('mouseover', () => {
                        btnEliminar.style.background = '#e55555';
                        btnEliminar.style.transform = 'scale(1.1)';
                    });
                    btnEliminar.addEventListener('mouseout', () => {
                        btnEliminar.style.background = '#FF6B6B';
                        btnEliminar.style.transform = 'scale(1)';
                    });
                    btnEliminar.addEventListener('click', (e) => {
                        e.stopPropagation();
                        if (confirm(`¿Eliminar ruta ${r.ruta_id}?`)) {
                            eliminarRuta(r.ruta_id);
                        }
                    });
                    
                    rutaRow.appendChild(contenido);
                    rutaRow.appendChild(btnEliminar);
                    
                    // Click en el sidebar para abrir modal (pero no en el botón)
                    contenido.addEventListener('click', () => {
                        const rutaId = rutaRow.dataset.rutaId;
                        const ruta = rutas.find(x => x.ruta_id === rutaId);
                        if (ruta) {
                            abrirModalAsignacionRuta(ruta);
                        }
                    });
                    
                    col.appendChild(rutaRow);
                }
            });
        }
        
        // Mostrar camaristas SIEMPRE (incluso si hay rutas sin asignar)
        camaristas.forEach(c => {
            const row = document.createElement('div');
            row.className = 'gantt-sidebar-row';
            row.dataset.camaristaId = c.id;
            row.innerHTML = `
                <div class="camarista-avatar" style="background: ${c.color || '#3498db'}">
                    ${(c.nombre || '?').charAt(0).toUpperCase()}
                </div>
                <div class="camarista-info">
                    <div class="camarista-name">${escapeHtml(c.nombre)} ${escapeHtml(c.apellido || '')}</div>
                    <div class="camarista-turno">Turno ${c.turno || 'AM'}</div>
                </div>`;
            col.appendChild(row);
        });
    }
    
    
    function renderGanttRows() {
        const body = document.getElementById('ganttBody');
        body.innerHTML = '';
        
        // Check if there are routes without camarista assigned
        const hayRutasSinAsignar = rutas && rutas.length > 0 && rutas.some(r => !r.camarista_id);
        
        // Si hay rutas sin asignar, mostrar AMBAS (rutas + camaristas)
        if (hayRutasSinAsignar) {
            // Crear filas para rutas sin camarista
            rutas.forEach((r, idx) => {
                if (!r.camarista_id) {
                    console.log(`   ✅ Creando fila gantt para Ruta ${idx + 1}: ${r.ruta_id}`);
                    const rutaRow = document.createElement('div');
                    rutaRow.className = 'gantt-row sin-asignar-row';
                    rutaRow.dataset.rutaId = r.ruta_id;
                    rutaRow.style.position = 'relative';
                    rutaRow.style.borderTop = '2px dashed #FF6B6B';
                    rutaRow.style.borderBottom = '2px dashed #FF6B6B';
                    rutaRow.style.backgroundColor = '#FFF5F5';
                    
                    body.appendChild(rutaRow);
                }
            });
            
            // TAMBIÉN mostrar camaristas
            camaristas.forEach(c => {
                const row = document.createElement('div');
                row.className = 'gantt-row';
                row.dataset.camaristaId = c.id;
                row.style.position = 'relative';
                body.appendChild(row);
            });
        } else {
            // Si NO hay rutas sin asignar, mostrar SOLO camaristas
            camaristas.forEach(c => {
                const row = document.createElement('div');
                row.className = 'gantt-row';
                row.dataset.camaristaId = c.id;
                row.style.position = 'relative';
                body.appendChild(row);
            });
        }
        
        // Configurar drop zones en las filas
        setUpGanttDropZones();
    }
    
    // Configurar drag & drop en filas del Gantt
    function setUpGanttDropZones() {
        const body = document.getElementById('ganttBody');
        const rows = body.querySelectorAll('.gantt-row');  // Solo filas de camaristas
        
        console.log('🔧 setUpGanttDropZones - filas de camarista disponibles:', rows.length);
        
        rows.forEach(row => {
            const camaristaId = row.dataset.camaristaId;
            console.log(`  ➕ Event listeners agregados a camarista ID:`, camaristaId);
            
            // dragover: permitir drop
            row.addEventListener('dragover', (e) => {
                e.preventDefault();
                e.dataTransfer.dropEffect = 'move';
                row.style.backgroundColor = 'rgba(100, 200, 100, 0.1)';
            });
            
            // dragleave: restaurar estilo
            row.addEventListener('dragleave', (e) => {
                e.preventDefault();
                if (e.target === row) {
                    row.style.backgroundColor = '';
                }
            });
            
            // drop: cambiar camarista (funciona desde cualquier origen)
            row.addEventListener('drop', (e) => {
                e.preventDefault();
                row.style.backgroundColor = '';
                
                const asignacionId = e.dataTransfer.getData('asignacionId');
                const camaristaId = row.dataset.camaristaId;  // ID de camarista destino
                
                console.log('📥 DROP EVENT - asignacionId:', asignacionId, 'camaristaId:', camaristaId);
                
                if (asignacionId && camaristaId) {
                    cambiarCamaristaAsignacion(parseInt(asignacionId), parseInt(camaristaId));
                } else {
                    console.warn('⚠️ DROP: datos incompletos - asignacionId:', asignacionId, 'camaristaId:', camaristaId);
                }
            });
        });
    }
    
    // Cambiar camarista de una asignación
    function cambiarCamaristaAsignacion(asignacionId, nuevosCamaristaId) {
        console.log('🔄 cambiarCamaristaAsignacion:', asignacionId, '->', nuevosCamaristaId);
        const asignacion = asignaciones.find(a => a.id == asignacionId);
        if (!asignacion) {
            console.warn('⚠️ Asignación no encontrada:', asignacionId);
            return;
        }
        
        console.log('📊 Asignación encontrada:', asignacion.habitacion, 'de ruta', asignacion.ruta_id);
        
        const fecha = formatDateISO(currentDate);
        
        // Duraciones por tipo de limpieza (en minutos)
        const duracionesPorTipo = {
            'express': 15,
            'normal': 25,
            'salida': 30,
            'profunda': 45
        };
        
        const duracionMinutos = duracionesPorTipo[asignacion.tipo_limpieza] || 25;
        console.log('⏱️ Duración:', duracionMinutos, 'minutos');
        
        // Encontrar todas las asignaciones del camarista destino para hoy
        const asignacionesDelCamarista = asignaciones.filter(a => 
            a.camarista_id == nuevosCamaristaId && 
            a.id != asignacionId  // No incluir la que estamos moviendo
        );
        
        console.log('👥 Asignaciones del camarista destino:', asignacionesDelCamarista.length);
        
        // Encontrar la última hora_fin - comenzar desde TURNO_OFFSET (hora de inicio del turno AM)
        let ultimaHoraFin = TURNO_OFFSET;  // Comenzar desde inicio del turno AM, no hardcodeado a 06:00
        asignacionesDelCamarista.forEach(a => {
            const horaFin = parseTime(a.hora_fin);
            if (horaFin > ultimaHoraFin) {
                ultimaHoraFin = horaFin;
            }
        });
        
        console.log('🕐 Última hora fin (o TURNO_OFFSET si sin asignaciones):', ultimaHoraFin);
        
        // Nueva hora inicio = última hora fin
        // Nueva hora fin = nueva hora inicio + duración
        const nuevoHoraInicioDecimal = ultimaHoraFin;
        const nuevoHoraFinDecimal = nuevoHoraInicioDecimal + (duracionMinutos / 60);
        
        // Convertir a formato HH:MM
        const hh1 = String(Math.floor(nuevoHoraInicioDecimal)).padStart(2, '0');
        const mm1 = String(Math.round((nuevoHoraInicioDecimal % 1) * 60)).padStart(2, '0');
        const nuevoHoraInicio = `${hh1}:${mm1}`;
        
        const hh2 = String(Math.floor(nuevoHoraFinDecimal)).padStart(2, '0');
        const mm2 = String(Math.round((nuevoHoraFinDecimal % 1) * 60)).padStart(2, '0');
        const nuevoHoraFin = `${hh2}:${mm2}`;
        
        console.log('✅ Nuevo horario:', nuevoHoraInicio, '-', nuevoHoraFin);
        
        // Usar la API para actualizar con horarios ajustados
        fetch('api/asignaciones.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                id: asignacionId,
                camarista_id: nuevosCamaristaId,
                habitacion: asignacion.habitacion,
                fecha: fecha,
                hora_inicio: nuevoHoraInicio,
                hora_fin: nuevoHoraFin,
                tipo_limpieza: asignacion.tipo_limpieza,
                notas: asignacion.notas || '',
                comentarios_internos: asignacion.comentarios_internos || ''
            })
        })
        .then(r => r.json())
        .then(result => {
            console.log('📡 Respuesta del API:', result);
            if (result.success) {
                showToast('Asignación reasignada correctamente', 'success');
                loadDate(fecha);  // Recargar
            } else {
                console.error('❌ Error en API:', result.error);
                showToast('Error al reasignar: ' + (result.error || 'desconocido'), 'error');
            }
        })
        .catch(err => {
            console.error('❌ Error en cambiarCamaristaAsignacion:', err);
            showToast('Error de conexión', 'error');
        });
    }

    // =============================================
    // RUTAS - Nuevo Sistema (Funciones Interactivas)
    // =============================================
    
    // Abrir modal para asignar camarista a una ruta
    function abrirModalAsignacionRuta(ruta) {
        document.getElementById('modalRutaId').value = ruta.ruta_id;
        document.getElementById('modalRutaIdDisplay').textContent = ruta.ruta_id;
        document.getElementById('modalRutaCantidadHab').textContent = ruta.cantidad_habitaciones;
        document.getElementById('modalRutaHabitaciones').textContent = (ruta.habitaciones || []).join(', ');
        document.getElementById('modalRutaHora').textContent = `${ruta.hora_inicio} - ${ruta.hora_fin}`;
        
        const selectCamarista = document.getElementById('modalRutaCamaristaSelect');
        selectCamarista.disabled = false;
        selectCamarista.innerHTML = '<option value="">-- Seleccionar camarista --</option>';
        
        // Obtener IDs de camaristas que ya tienen 1 ruta asignada
        const camaristasConRuta = new Set(
            asignaciones
                .filter(a => a.camarista_id && a.ruta_id)
                .map(a => a.camarista_id)
        );
        
        // Mostrar camaristas que NO tienen ruta (máximo 1 ruta por camarista)
        camaristas.forEach(c => {
            if (!camaristasConRuta.has(c.id)) {
                const opt = document.createElement('option');
                opt.value = c.id;
                opt.textContent = `${c.nombre} ${c.apellido || ''} (${c.turno})`;
                selectCamarista.appendChild(opt);
            }
        });
        
        selectCamarista.onchange = null;
        selectCamarista.onchange = function() {
            if (this.value) {
                asignarCamaristaARuta();
            }
        };
        
        openModal('rutaAsignacionModal');
    }
    
    // Eliminar una ruta
    function eliminarRuta(rutaId) {
        const fecha = formatDateISO(currentDate);
        
        fetch('api/auto_asignar.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'eliminar_ruta',
                ruta_id: rutaId,
                fecha: fecha
            })
        })
        .then(r => r.json())
        .then(result => {
            if (result.success) {
                showToast(`✓ Ruta ${rutaId} eliminada`, 'success');
                loadData();
            } else {
                showToast(result.error || 'Error al eliminar ruta', 'error');
            }
        })
        .catch(err => {
            showToast('Error de conexión', 'error');
            console.error(err);
        });
    }
    
    // Eliminar TODAS las rutas del día
    function eliminarTodasRutas() {
        const fecha = formatDateISO(currentDate);
        
        if (!confirm(`¿Eliminar TODAS las rutas de ${fecha}? Esta acción no se puede deshacer.`)) {
            return;
        }
        
        fetch('api/auto_asignar.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'eliminar_todas_rutas',
                fecha: fecha
            })
        })
        .then(r => r.json())
        .then(result => {
            if (result.success) {
                showToast(`✓ Todas las rutas fueron eliminadas`, 'success');
                loadData();
            } else {
                showToast(result.error || 'Error al eliminar rutas', 'error');
            }
        })
        .catch(err => {
            showToast('Error de conexión', 'error');
            console.error(err);
        });
    }
    
    // Asignar camarista a ruta (AUTO - se llama desde onchange del select)
    function asignarCamaristaARuta() {
        const rutaId = document.getElementById('modalRutaId').value;
        const camaristaId = document.getElementById('modalRutaCamaristaSelect').value;
        
        if (!rutaId || !camaristaId) {
            return;
        }
        
        const fecha = formatDateISO(currentDate);
        const select = document.getElementById('modalRutaCamaristaSelect');
        select.disabled = true;
        
        fetch('api/asignaciones.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'asignar_ruta',
                ruta_id: rutaId,
                camarista_id: parseInt(camaristaId),
                fecha: fecha
            })
        })
        .then(r => r.json())
        .then(result => {
            if (result.success) {
                const nombreCamarista = camaristas.find(c => c.id == camaristaId)?.nombre || 'camarista';
                const ruta = rutas.find(r => r.ruta_id === rutaId);
                const cantidadHabitaciones = ruta ? ruta.cantidad_habitaciones : 0;
                
                showToast(`✓ Ruta asignada a ${nombreCamarista}`, 'success');
                
                // Enviar notificación push a la camarista
                notificarAsignacionRuta(parseInt(camaristaId), rutaId, cantidadHabitaciones);
                
                closeModal('rutaAsignacionModal');
                loadData();
            } else {
                showToast(result.error || 'Error al asignar', 'error');
                select.disabled = false;
                select.value = '';
            }
        })
        .catch(err => {
            showToast('Error de conexión', 'error');
            console.error(err);
            select.disabled = false;
            select.value = '';
        });
    }
    
    // Mostrar detalle de ruta (cuando ya tiene camarista)
    function mostrarDetalleRuta(ruta) {
        const camarista = camaristas.find(c => c.id == ruta.camarista_id);
        const nombreCamarista = camarista ? `${camarista.nombre} ${camarista.apellido || ''}` : 'Sin asignar';
        
        let html = `
            <div style="padding: 16px;">
                <h4 style="margin: 0 0 16px;"><i class="fas fa-route"></i> ${ruta.ruta_id}</h4>
                
                <div style="margin-bottom: 16px; padding: 12px; background: #f5f5f5; border-radius: 8px;">
                    <div><strong>Camarista:</strong> ${nombreCamarista}</div>
                    <div><strong>Habitaciones:</strong> ${ruta.cantidad_habitaciones}</div>
                    <div><strong>Horario:</strong> ${ruta.hora_inicio} - ${ruta.hora_fin}</div>
                    <div><strong>Carga de Puntos:</strong> ${ruta.total_puntaje} créditos</div>
                </div>
                
                <div>
                    <strong>Habitaciones:</strong>
                    <div style="margin-top: 8px; padding: 12px; background: #e8f5e9; border-radius: 8px;">
                        ${(ruta.habitaciones || []).map(h => `
                            <span style="display: inline-block; margin: 4px; padding: 6px 12px; background: #4caf50; color: white; border-radius: 20px; font-size: 12px;">
                                ${h}
                            </span>
                        `).join('')}
                    </div>
                </div>
                
                <div style="margin-top: 16px;">
                    <button onclick="abrirModalCambiarCamarista('${ruta.ruta_id}')" class="btn btn-sm" style="background: #2196f3; color: white; border: none; padding: 8px 16px; border-radius: 4px; cursor: pointer;">
                        <i class="fas fa-exchange-alt"></i> Cambiar camarista
                    </button>
                </div>
            </div>`;
        
        document.getElementById('rutaDetalleBody').innerHTML = html;
        openModal('rutaDetalleModal');
    }
    
    // Abrir modal para cambiar camarista de una ruta
    function abrirModalCambiarCamarista(rutaId) {
        document.getElementById('modalCambiarRutaId').value = rutaId;
        
        const selectCamarista = document.getElementById('modalCambiarCamaristaSelect');
        selectCamarista.innerHTML = '<option value="">-- Seleccionar camarista --</option>';
        
        camaristas.forEach(c => {
            const opt = document.createElement('option');
            opt.value = c.id;
            opt.textContent = `${c.nombre} ${c.apellido || ''} (${c.turno})`;
            selectCamarista.appendChild(opt);
        });
        
        closeModal('rutaDetalleModal');
        openModal('rutaCambiarCamaristaModal');
    }
    
    // Cambiar camarista de una ruta
    function cambiarCamaristaRuta() {
        const rutaId = document.getElementById('modalCambiarRutaId').value;
        const camaristaId = document.getElementById('modalCambiarCamaristaSelect').value;
        
        if (!rutaId || !camaristaId) {
            showToast('Selecciona una camarista', 'error');
            return;
        }
        
        const fecha = formatDateISO(currentDate);
        const btn = document.getElementById('btnCambiarCamarista');
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Actualizando...';
        
        fetch('api/asignaciones.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'cambiar_camarista_ruta',
                ruta_id: rutaId,
                camarista_id_nueva: parseInt(camaristaId),
                fecha: fecha
            })
        })
        .then(r => r.json())
        .then(result => {
            if (result.success) {
                showToast('Camarista actualizado', 'success');
                closeModal('rutaCambiarCamaristaModal');
                loadData();
            } else {
                showToast(result.error || 'Error', 'error');
            }
        })
        .catch(err => {
            showToast('Error de conexión', 'error');
            console.error(err);
        })
        .finally(() => {
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-check"></i> Cambiar';
        });
    }
    
    // Mover habitación entre rutas
    async function moverHabitacionEntreRutas(asignacionId, rutaIdNueva) {
        if (!asignacionId || !rutaIdNueva) return;
        
        const fecha = formatDateISO(currentDate);
        
        try {
            const response = await fetch('api/asignaciones.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'mover_habitacion',
                    id: asignacionId,
                    ruta_id_nueva: rutaIdNueva,
                    fecha: fecha
                })
            });
            
            const result = await response.json();
            
            if (result.success) {
                showToast('Habitación movida', 'success');
                loadData();
            } else {
                showToast(result.error || 'Error', 'error');
            }
        } catch (err) {
            showToast('Error de conexión', 'error');
            console.error(err);
        }
    }
    
    
    // Renderizar tareas en modo RUTAS (agrupadas)
    function renderTasksConRutas(body) {
        // Simplemente renderizar TODAS las tareas en su ruta correspondiente
        asignaciones.forEach(a => {
            // Buscar la fila apropiada por ruta_id
            let row;
            if (!a.camarista_id) {
                // Sin camarista: buscar por ruta_id exacto
                row = body.querySelector(`[data-ruta-id="${a.ruta_id}"]`);
            } else {
                // Con camarista: buscar por camarista_id
                row = body.querySelector(`[data-camarista-id="${a.camarista_id}"]`);
            }
            
            if (!row) return;
            
            const horaInicio = parseTime(a.hora_inicio);
            const horaFin = parseTime(a.hora_fin);
            // Restar TURNO_OFFSET para posicionar correctamente en el Gantt que comienza en TURNO_OFFSET
            const left = Math.max((horaInicio - TURNO_OFFSET) * HOUR_WIDTH, 0);
            const width = Math.max((horaFin - horaInicio) * HOUR_WIDTH - 4, 30);
            
            // Preferir color del task code, sino del camarista, sino rojo para sin camarista
            const color = a.task_code_color || (camaristas.find(c => c.id == a.camarista_id)?.color || '#FF6B6B');
            
            const task = document.createElement('div');
            task.className = `gantt-task estado-${a.estado}`;
            task.style.left = left + 'px';
            task.style.width = width + 'px';
            task.style.background = `linear-gradient(135deg, ${color}, ${adjustColor(color, -20)})`;
            task.style.borderWidth = !a.camarista_id ? '2px' : '1px';
            task.style.borderColor = !a.camarista_id ? '#FF6B6B' : 'rgba(0,0,0,0.1)';
            task.style.borderStyle = 'solid';
            task.dataset.id = a.id;
            task.draggable = true;
            
            const tipoLabel = { normal: 'Normal', salida: 'Checkout', profunda: 'Profunda', express: 'Express' }[a.tipo_limpieza] || '';
            
            // Mostrar solo número de habitación (sin ceros a la izquierda), detalles en tooltip
            const habNum = String(a.habitacion).replace(/^0+/, '') || a.habitacion;
            task.innerHTML = `<div class="task-room">${escapeHtml(habNum)}</div>`;
            task.title = `Hab. ${a.habitacion} | ${a.hora_inicio}-${a.hora_fin} | ${tipoLabel}`;
            
            task.onclick = () => showTaskDetail(a);
            
            task.addEventListener('dragstart', (e) => {
                console.log('🎯 DRAGSTART desde renderTasksConRutas - Hab:', a.habitacion, 'ID:', a.id, 'Camarista:', a.camarista_id);
                e.dataTransfer.effectAllowed = 'move';
                e.dataTransfer.setData('asignacionId', a.id);
                e.dataTransfer.setData('rutaId', a.ruta_id || null);
                console.log('✅ Data transferida - asignacionId:', a.id, 'rutaId:', a.ruta_id);
            });
            
            row.appendChild(task);
        });
    }

    function renderTasksClasico(body) {
        asignaciones.forEach(a => {
            const row = body.querySelector(`[data-camarista-id="${a.camarista_id}"]`);
            if (!row) return;
            
            const horaInicio = parseTime(a.hora_inicio);
            const horaFin = parseTime(a.hora_fin);
            // Restar TURNO_OFFSET para posicionar correctamente en el Gantt que comienza en TURNO_OFFSET
            const left = Math.max((horaInicio - TURNO_OFFSET) * HOUR_WIDTH, 0);
            const width = Math.max((horaFin - horaInicio) * HOUR_WIDTH - 4, 30);
            
            // Preferir color del task code, sino del camarista
            const color = a.task_code_color || (camaristas.find(c => c.id == a.camarista_id)?.color || '#3498db');
            
            const task = document.createElement('div');
            task.className = `gantt-task estado-${a.estado}`;
            task.style.left = left + 'px';
            task.style.width = width + 'px';
            task.style.background = `linear-gradient(135deg, ${color}, ${adjustColor(color, -20)})`;
            task.dataset.id = a.id;
            task.draggable = true;
            
            const tipoLabel = { normal: 'Normal', salida: 'Checkout', profunda: 'Profunda', express: 'Express' }[a.tipo_limpieza] || '';
            // Mostrar solo número de habitación (sin ceros a la izquierda), detalles en tooltip
            const habNum = String(a.habitacion).replace(/^0+/, '') || a.habitacion;
            task.innerHTML = `<div class="task-room">${escapeHtml(habNum)}</div>`;
            task.title = `Hab. ${a.habitacion} | ${a.hora_inicio}-${a.hora_fin} | ${tipoLabel}`;
            
            task.onclick = () => showTaskDetail(a);
            
            task.addEventListener('dragstart', (e) => {
                console.log('🎯 DRAGSTART desde renderTasksClasico - Hab:', a.habitacion, 'ID:', a.id, 'Camarista:', a.camarista_id);
                e.dataTransfer.effectAllowed = 'move';
                e.dataTransfer.setData('asignacionId', a.id);
                console.log('✅ Data transferida - asignacionId:', a.id);
            });
            
            row.appendChild(task);
        });
    }

    function renderTasks() {
        // Limpiar solo las tareas, no la estructura base
        document.querySelectorAll('.gantt-task').forEach(t => t.remove());
        document.querySelectorAll('.ruta-container').forEach(r => r.remove());
        
        const body = document.getElementById('ganttBody');
        
        // Detectar si hay asignaciones sin camarista (modo hojas de ruta)
        const tieneRutas = asignaciones.some(a => !a.camarista_id);
        
        if (tieneRutas) {
            // Renderizar en modo RUTAS
            renderTasksConRutas(body);
        } else {
            // Renderizar en modo CLÁSICO
            renderTasksClasico(body);
        }
    }

    function updateSummary() {
        const total = asignaciones.length;
        const pendientes = asignaciones.filter(a => a.estado === 'pendiente').length;
        const enProgreso = asignaciones.filter(a => a.estado === 'en_progreso').length;
        const completadas = asignaciones.filter(a => a.estado === 'completada').length;
        
        document.getElementById('totalTareas').textContent = total;
        document.getElementById('totalPendientes').textContent = pendientes;
        document.getElementById('totalEnProgreso').textContent = enProgreso;
        document.getElementById('totalCompletadas').textContent = completadas;
    }

    function updateCurrentTimeLine() {
        const line = document.getElementById('currentTimeLine');
        const now = new Date();
        const isToday = formatDateISO(currentDate) === formatDateISO(now);
        
        if (!isToday) {
            line.style.display = 'none';
            return;
        }
        
        const hours = now.getHours() + now.getMinutes() / 60;
        
        // Solo mostrar la línea si está dentro del rango visible del Gantt (TURNO_OFFSET a TURNO_OFFSET + 16)
        if (hours >= TURNO_OFFSET && hours < TURNO_OFFSET + 16) {
            // Restar TURNO_OFFSET para posicionar correctamente
            const left = (hours - TURNO_OFFSET) * HOUR_WIDTH;
            line.style.display = 'block';
            line.style.left = left + 'px';
        } else {
            line.style.display = 'none';
        }
        
        renderHoursHeader();
    }

    // =============================================
    // MODALES Y FORMULARIOS
    // =============================================
    function openModal(id) {
        const modal = document.getElementById(id);
        if (modal) {
            modal.classList.add('active');
        }
    }

    function closeModal(id) {
        const modal = document.getElementById(id);
        if (modal) {
            modal.classList.remove('active');
        }
    }

    function populateCamaristaSelect() {
        const select = document.getElementById('taskCamarista');
        select.innerHTML = '<option value="">Seleccionar camarista...</option>';
        camaristas.forEach(c => {
            const opt = document.createElement('option');
            opt.value = c.id;
            opt.textContent = `${c.nombre} ${c.apellido || ''} (${c.turno || 'AM'})`;
            select.appendChild(opt);
        });
    }

    function openNewTaskModal() {
        try {
            console.log('🟢 openNewTaskModal iniciado');
            document.getElementById('modalTitle').textContent = 'Nueva Asignación';
            document.getElementById('taskId').value = '';
            document.getElementById('taskCamarista').value = '';
            document.getElementById('taskHabitacion').value = '';
            document.getElementById('taskHoraInicio').value = '08:00';
            document.getElementById('taskHoraFin').value = '08:30';
            document.getElementById('taskTipo').value = '';  // Vacío hasta que cargue los task codes
            document.getElementById('taskNotas').value = '';
            document.getElementById('taskComentariosInternos').value = '';
            
            // Mostrar select, ocultar fijo
            document.getElementById('habitacionSelectGroup').style.display = 'block';
            document.getElementById('habitacionFixedGroup').style.display = 'none';
            
            currentTaskId = null;
            console.log('📋 Cargando habitaciones sucias...');
            loadHabitacionesSucias();
            console.log('🎯 Cargando task codes para taskTipo...');
            cargarTaskCodesEnSelect('taskTipo');  // Cargar task codes dinámicamente
            console.log('🪟 Abriendo modal taskModal...');
            openModal('taskModal');
            console.log('✅ openNewTaskModal completado');
        } catch(e) {
            console.error('ERROR en openNewTaskModal:', e.message, e.stack);
        }
    }

    function showTaskDetail(a) {
        currentTaskId = a.id;
        document.getElementById('detailRoom').textContent = a.habitacion;
        
        const camarista = camaristas.find(c => c.id == a.camarista_id);
        const camNombre = camarista ? `${camarista.nombre} ${camarista.apellido || ''}` : 'N/A';
        
        const estadoColors = {
            pendiente: '#f39c12',
            en_progreso: '#17a2b8',
            completada: '#28a745',
            cancelada: '#dc3545'
        };
        
        const tipoLabels = { normal: 'Normal', salida: 'Checkout', profunda: 'Profunda', express: 'Express' };
        
        document.getElementById('taskDetailBody').innerHTML = `
            <div style="display: grid; gap: 16px;">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                    <div style="background: #f8f9fc; padding: 14px; border-radius: 10px;">
                        <div style="font-size: 11px; color: var(--muted); margin-bottom: 4px;">CAMARISTA</div>
                        <div style="font-weight: 600;">${escapeHtml(camNombre)}</div>
                    </div>
                    <div style="background: #f8f9fc; padding: 14px; border-radius: 10px;">
                        <div style="font-size: 11px; color: var(--muted); margin-bottom: 4px;">ESTADO</div>
                        <div style="font-weight: 600; color: ${estadoColors[a.estado] || '#666'}">${a.estado.toUpperCase()}</div>
                    </div>
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                    <div style="background: #f8f9fc; padding: 14px; border-radius: 10px;">
                        <div style="font-size: 11px; color: var(--muted); margin-bottom: 4px;">HORARIO</div>
                        <div style="font-weight: 600;">${formatTimeShort(a.hora_inicio)} - ${formatTimeShort(a.hora_fin)}</div>
                    </div>
                    <div style="background: #f8f9fc; padding: 14px; border-radius: 10px;">
                        <div style="font-size: 11px; color: var(--muted); margin-bottom: 4px;">TIPO</div>
                        <div style="font-weight: 600;">${tipoLabels[a.tipo_limpieza] || 'Normal'}</div>
                    </div>
                </div>
                ${a.notas ? `<div style="background: #fff3cd; padding: 14px; border-radius: 10px; border-left: 4px solid #ffc107;">
                    <div style="font-size: 11px; color: #856404; margin-bottom: 4px;">NOTAS</div>
                    <div>${escapeHtml(a.notas)}</div>
                </div>` : ''}
                ${a.comentarios_internos ? `<div style="background: #e8f4f8; padding: 14px; border-radius: 10px; border-left: 4px solid #17a2b8;">
                    <div style="font-size: 11px; color: #0c5460; margin-bottom: 4px;"><i class="fas fa-lock"></i> COMENTARIOS INTERNOS</div>
                    <div>${escapeHtml(a.comentarios_internos)}</div>
                </div>` : ''}
            </div>`;
        
        openModal('taskDetailModal');
    }

    function editCurrentTask() {
        console.log('🟡 editCurrentTask iniciado');
        if (!currentTaskId) {
            console.warn('⚠️ currentTaskId no existe');
            return;
        }
        const a = asignaciones.find(x => x.id == currentTaskId);
        if (!a) {
            console.warn('⚠️ Asignación no encontrada:', currentTaskId);
            return;
        }
        
        console.log('🔍 Tareas encontrada:', a);
        closeModal('taskDetailModal');
        
        document.getElementById('modalTitle').textContent = 'Reasignar Habitación ' + a.habitacion;
        document.getElementById('taskId').value = a.id;
        document.getElementById('taskCamarista').value = a.camarista_id;
        
        // Ocultar select, mostrar habitación fija
        document.getElementById('habitacionSelectGroup').style.display = 'none';
        document.getElementById('habitacionFixedGroup').style.display = 'block';
        document.getElementById('habitacionFixed').textContent = a.habitacion;
        document.getElementById('taskHabitacionFixed').value = a.habitacion;
        
        document.getElementById('taskHoraInicio').value = a.hora_inicio.substring(0, 5);
        document.getElementById('taskHoraFin').value = a.hora_fin.substring(0, 5);
        document.getElementById('taskTipo').value = a.tipo_limpieza || '';  // Vacío si no existe
        document.getElementById('taskNotas').value = a.notas || '';
        document.getElementById('taskComentariosInternos').value = a.comentarios_internos || '';
        
        console.log('🎯 Cargando task codes...');
        cargarTaskCodesEnSelect('taskTipo');  // Cargar task codes dinámicamente
        // Restaurar tipo_limpieza después de cargar
        setTimeout(() => {
            document.getElementById('taskTipo').value = a.tipo_limpieza || '';
            console.log('⏰ Task code restaurado a:', a.tipo_limpieza);
            console.log('🪟 Abriendo modal...');
            openModal('taskModal');
            console.log('✅ editCurrentTask completado');
        }, 100);
    }

    function saveTask() {
        console.log('saveTask llamado');
        const taskId = document.getElementById('taskId').value;
        const isEditing = taskId && taskId !== '';
        
        // Usar campo fijo si es edición, select si es nueva
        const habitacion = isEditing 
            ? document.getElementById('taskHabitacionFixed').value 
            : document.getElementById('taskHabitacion').value;
        
        const data = {
            id: taskId || null,
            fecha: formatDateISO(currentDate),
            camarista_id: document.getElementById('taskCamarista').value,
            habitacion: habitacion,
            hora_inicio: document.getElementById('taskHoraInicio').value,
            hora_fin: document.getElementById('taskHoraFin').value,
            tipo_limpieza: document.getElementById('taskTipo').value,
            notas: document.getElementById('taskNotas').value,
            comentarios_internos: document.getElementById('taskComentariosInternos').value
        };
        
        console.log('Datos:', data);
        console.log('camarista_id:', data.camarista_id, 'habitacion:', data.habitacion, 'hora_inicio:', data.hora_inicio, 'hora_fin:', data.hora_fin);
        
        if (!data.camarista_id || !data.habitacion || !data.hora_inicio || !data.hora_fin) {
            console.error('Validación fallida');
            showToast('Complete los campos requeridos', 'error');
            return;
        }
        
        console.log('Validación OK, enviando fetch...');
        
        fetch('api/asignaciones.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(data)
        })
        .then(r => r.json())
        .then(result => {
            console.log('Respuesta del servidor:', result);
            if (result.success) {
                showToast(isEditing ? 'Asignación reasignada' : 'Asignación guardada', 'success');
                closeModal('taskModal');
                loadData();
                
                // Enviar notificación push al camarista (comentado temporalmente)
                // notificarAsignacionIndividual(data.camarista_id, data.habitacion);
            } else {
                showToast(result.error || 'Error al guardar', 'error');
            }
        })
        .catch(e => {
            console.error('Error en fetch:', e);
            showToast('Error de conexión', 'error');
        });
    }

    // =============================================
    // AUTO-ASIGNACIÓN
    // =============================================
    function cargarTaskCodesEnSelect(selectId) {
        // Cargar task codes desde la BD para un select específico
        const selectEl = document.getElementById(selectId);
        console.log('🎯 cargarTaskCodesEnSelect para:', selectId, 'elemento:', selectEl);
        if (!selectEl) {
            console.error('❌ Element not found:', selectId);
            return;
        }
        
        console.log('🌐 Fetching api/get_task_codes.php...');
        fetch('api/get_task_codes.php')
            .then(r => {
                console.log('📡 Status:', r.status);
                return r.json();
            })
            .then(result => {
                console.log('✅ Result recibido:', result);
                if (result.success && result.task_codes && result.task_codes.length > 0) {
                    console.log('📝 Encontrados', result.task_codes.length, 'task codes');
                    // Guardar el valor actual (si existe)
                    const valorActual = selectEl.value;
                    
                    // Limpiar opciones excepto la primera (-- Seleccionar -- o lo que esté ahí)
                    const primeraOpcion = selectEl.options[0].text;
                    while (selectEl.options.length > 1) {
                        selectEl.remove(1);
                    }
                    
                    // Agregar task codes
                    result.task_codes.forEach(tc => {
                        console.log('➕ Agregando:', tc.nombre);
                        const option = document.createElement('option');
                        option.value = tc.tipo_limpieza;
                        option.textContent = tc.nombre;
                        option.title = tc.descripcion;
                        selectEl.appendChild(option);
                    });
                    
                    // Restaurar valor si es válido
                    if (valorActual) {
                        selectEl.value = valorActual;
                    }
                    console.log('✅ Task codes cargados correctamente');
                } else {
                    console.warn('⚠️ Sin task codes o error:', result);
                }
            })
            .catch(err => {
                console.error('❌ Error cargando task codes en ' + selectId + ':', err);
            });
    }
    
    function autoAsignar() {
        console.log('🔵 autoAsignar iniciado');
        document.getElementById('autoAsignarResultado').style.display = 'none';
        document.getElementById('autoAsignarExistentes').style.display = 'none';
        console.log('📱 Cargando task codes...');
        cargarTaskCodesEnSelect('autoAsignarTipoLimpieza');  // Cargar task codes cuando abre el modal
        console.log('📂 Abriendo modal...');
        openModal('autoAsignarModal');
        console.log('✅ autoAsignar terminado');
    }

     function ejecutarAutoAsignacion() {
        const fecha = document.getElementById('autoAsignarFecha').value;
        const btn = document.getElementById('btnConfirmarAutoAsignar');
        const resultDiv = document.getElementById('autoAsignarResultado');
        
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Procesando...';
        resultDiv.style.display = 'none';
        
        fetch('api/auto_asignar.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ fecha: fecha, forzar: true })
        })
        .then(r => r.json())
        .then(result => {
            if (result.success) {
                const stats = result.estadisticas || {};
                const totalAsignadas = stats.total_asignadas || 0;
                const checkouts = stats.checkouts || 0;
                const stayovers = stats.stayovers || 0;
                const dnd = stats.dnd || 0;
                
                resultDiv.style.display = 'block';
                resultDiv.innerHTML = `
                    <div style="background: #d4edda; padding: 16px; border-radius: 10px; border-left: 4px solid #28a745;">
                        <h4 style="margin: 0 0 12px; color: #155724;"><i class="fas fa-check-circle"></i> Auto-asignación completada</h4>
                        <p style="margin: 0 0 8px; color: #155724;">Se crearon <strong>${totalAsignadas}</strong> asignaciones.</p>
                        <div style="font-size: 13px; color: #155724; margin-top: 10px; padding-top: 10px; border-top: 1px solid rgba(0,0,0,0.1);">
                            <div><i class="fas fa-sign-out-alt"></i> Checkouts: <strong>${checkouts}</strong></div>
                            <div><i class="fas fa-bed"></i> Stayovers: <strong>${stayovers}</strong></div>
                            ${dnd > 0 ? `<div><i class="fas fa-moon"></i> DND: <strong>${dnd}</strong></div>` : ''}
                        </div>
                        <button onclick="closeModal('autoAsignarModal'); loadDate('${fecha}');" class="btn" style="margin-top: 16px; background: #28a745; color: white; border: none; padding: 10px 20px; border-radius: 8px; cursor: pointer;">
                            <i class="fas fa-check"></i> Cerrar y ver asignaciones
                        </button>
                    </div>`;
                showToast('Auto-asignación completada', 'success');
                
                // Enviar notificaciones push a las camaristas
                if (result.distribucion && result.distribucion.length > 0) {
                    notificarAsignaciones(result.distribucion);
                }
                
                // Ya no cierra automáticamente - el usuario debe hacer clic en el botón
            } else {
                resultDiv.style.display = 'block';
                resultDiv.innerHTML = `
                    <div style="background: #f8d7da; padding: 16px; border-radius: 10px; border-left: 4px solid #dc3545;">
                        <h4 style="margin: 0 0 10px; color: #721c24;"><i class="fas fa-times-circle"></i> Error</h4>
                        <p style="margin: 0; color: #721c24;">${escapeHtml(result.error)}</p>
                    </div>`;
            }
        })
        .catch(err => {
            resultDiv.style.display = 'block';
            resultDiv.innerHTML = `
                <div style="background: #f8d7da; padding: 16px; border-radius: 10px; border-left: 4px solid #dc3545;">
                    <p style="margin: 0; color: #721c24;">Error de conexión</p>
                </div>`;
        })
        .finally(() => {
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-magic"></i> Ejecutar Auto-asignación';
        });
    }

    // =============================================
    // ASIGNACIÓN PERSONALIZADA (NUEVO)
    // =============================================
    function abrirAsignacionPersonalizada() {
        try {
            console.log('🔵 abrirAsignacionPersonalizada iniciado');
            // Abrir modal INMEDIATAMENTE sin esperar a fetch
            console.log('🪟 Abriendo modal asignacionPersonalizadaModal...');
            openModal('asignacionPersonalizadaModal');
            
            // Cargar task codes dinámicamente
            console.log('🎯 Cargando task codes para asignPersonTipo...');
            cargarTaskCodesEnSelect('asignPersonTipo');
            
            // Llenar select de camaristas (datos ya cargados)
            const selectCam = document.getElementById('asignPersonCamarista');
            if (selectCam) {
                console.log('👥 Cargando camaristas en select...');
                while (selectCam.options.length > 1) {
                    selectCam.remove(1);
                }
                camaristas.forEach(c => {
                    const opt = document.createElement('option');
                    opt.value = c.id;
                    opt.textContent = `${c.nombre} ${c.apellido || ''} (${c.turno})`;
                    selectCam.appendChild(opt);
                });
                console.log('✅ Camaristas cargados');
            }
            
            // Llenar tabla con texto "Cargando..."
            const tbody = document.getElementById('habitacionesPersonalizadasTbody');
            tbody.innerHTML = '<tr><td colspan="5" style="text-align: center; padding: 20px;"><i class="fas fa-spinner fa-spin"></i> Cargando habitaciones...</td></tr>';
            
            // Cargar habitaciones EN BACKGROUND
            console.log('📂 Cargando habitaciones desde API...');
            fetch('api/fetch_data.php')
                .then(r => r.json())
                .then(data => {
                    console.log('📡 Respuesta API recibida');
                    if (data.success && data.rooms) {
                        console.log('🏨 Habitaciones recibidas:', data.rooms.length);
                        const habitacionesAsignadas = asignaciones
                            .filter(a => !['cancelada', 'rechazada', 'completada', 'supervisada'].includes(a.estado))
                            .map(a => a.habitacion);
                        
                        const habitacionesSucias = data.rooms
                            .filter(r => {
                                const roomStatus = (r.roomStatus || '').toUpperCase();
                                const esSucia = roomStatus === 'DIRTY' || roomStatus === 'DI';
                                const noAsignada = !habitacionesAsignadas.includes(r.roomNumber);
                                return esSucia && noAsignada;
                            })
                            .sort((a, b) => parseInt(a.roomNumber) - parseInt(b.roomNumber));
                        
                        console.log('🧹 Habitaciones sucias disponibles:', habitacionesSucias.length);
                        
                        // Guardar en variable global
                        window.habitacionesDisponibles = habitacionesSucias;
                        
                        // Actualizar tabla con datos reales
                        llenarTablaHabitacionesPersonalizadas(habitacionesSucias);
                        
                        // Agregar event listener para select all
                        const selectAllCheckbox = document.getElementById('selectAllHabs');
                        if (selectAllCheckbox) {
                            selectAllCheckbox.onchange = function() {
                                document.querySelectorAll('.hab-checkbox').forEach(cb => cb.checked = this.checked);
                            };
                        }
                    } else {
                        console.warn('⚠️ Sin habitaciones o error en respuesta');
                        tbody.innerHTML = '<tr><td colspan="5" style="text-align: center; padding: 20px; color: #999;">No hay habitaciones disponibles</td></tr>';
                    }
                })
                .catch(err => {
                    console.error('❌ Error cargando habitaciones:', err);
                    tbody.innerHTML = '<tr><td colspan="5" style="text-align: center; padding: 20px; color: red;">Error al cargar</td></tr>';
                });
            console.log('✅ abrirAsignacionPersonalizada completado');
        } catch (err) {
            console.error('❌ Error en abrirAsignacionPersonalizada:', err);
            showToast('Error: ' + err.message, 'error');
        }
    }
    
    function llenarTablaHabitacionesPersonalizadas(habitaciones) {
        const tbody = document.getElementById('habitacionesPersonalizadasTbody');
        tbody.innerHTML = '';
        
        habitaciones.forEach(h => {
            const tr = document.createElement('tr');
            const fo = h.foStatus === 'OCC' || h.foStatus === 'OCCUPIED' ? 'Ocupada' : 'Libre';
            const piso = h.floor || 'N/A';
            
            tr.innerHTML = `
                <td style="text-align: center;">
                    <input type="checkbox" class="hab-checkbox" data-room="${h.roomNumber}" data-floor="${piso}">
                </td>
                <td><strong>${h.roomNumber}</strong></td>
                <td>${h.roomType || 'N/A'}</td>
                <td>${piso}</td>
                <td>${fo}</td>
            `;
            tbody.appendChild(tr);
        });
    }
    
    function selectPorRango() {
        const desde = parseInt(document.getElementById('rangoDesde').value || 0);
        const hasta = parseInt(document.getElementById('rangoHasta').value || 0);
        
        if (desde <= 0 || hasta <= 0 || desde > hasta) {
            showToast('Ingresa un rango válido', 'error');
            return;
        }
        
        // Limpiar selecciones previas
        document.querySelectorAll('.hab-checkbox').forEach(cb => {
            const room = parseInt(cb.dataset.room);
            cb.checked = (room >= desde && room <= hasta);
        });
    }
    
    function limpiarSeleccion() {
        document.querySelectorAll('.hab-checkbox').forEach(cb => cb.checked = false);
    }
    
    function guardarAsignacionPersonalizada() {
        try {
            const checkboxes = document.querySelectorAll('.hab-checkbox:checked');
            const habitacionesSeleccionadas = Array.from(checkboxes)
                .map(cb => cb.dataset.room);
            
            if (habitacionesSeleccionadas.length === 0) {
                showToast('Selecciona al menos una habitación', 'error');
                return;
            }
            
            const camaristaId = document.getElementById('asignPersonCamarista').value || null;
            const tipoLimpieza = document.getElementById('asignPersonTipo').value;
            const horaInicio = document.getElementById('asignPersonHoraInicio').value;
            
            if (!tipoLimpieza || !horaInicio) {
                showToast('Completa los campos requeridos', 'error');
                return;
            }
            
            const fecha = formatDateISO(currentDate);
            const btn = document.getElementById('btnGuardarAsignPersonalizada');
            
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Procesando...';
            
            const payload = {
                action: 'asignacion_personalizada',
                fecha: fecha,
                habitaciones: habitacionesSeleccionadas,
                camarista_id: camaristaId,
                tipo_limpieza: tipoLimpieza,
                hora_inicio: horaInicio
            };
            
            fetch('api/asignaciones.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            })
            .then(r => r.json())
            .then(result => {
                if (result.success) {
                    const mensaje = result.creadas 
                        ? `${result.creadas} asignación(es) creada(s)`
                        : 'Sin asignaciones creadas';
                    const errorMsg = result.errores && result.errores.length > 0
                        ? ` (${result.errores.length} error/es)`
                        : '';
                    
                    showToast(mensaje + errorMsg, result.creadas > 0 ? 'success' : 'warning');
                    
                    if (result.creadas > 0) {
                        closeModal('asignacionPersonalizadaModal');
                        setTimeout(() => loadData(), 500);
                    }
                } else {
                    showToast(result.error || 'Error al guardar', 'error');
                }
            })
            .catch(err => {
                showToast('Error de conexión', 'error');
            })
            .finally(() => {
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-save"></i> Crear Asignaciones';
            });
            
        } catch (err) {
            showToast('Error: ' + err.message, 'error');
        }
    }

    // =============================================
    // AUTO-ASIGNACIÓN CON HOJAS DE RUTA (NUEVO)
    // =============================================
    function ejecutarAutoAsignacionRutas() {
        console.log('🔵 ejecutarAutoAsignacionRutas iniciado');
        const fecha = document.getElementById('autoAsignarFecha').value;
        const numRutas = parseInt(document.getElementById('autoAsignarNumRutas').value || 1);
        const tipoLimpieza = document.getElementById('autoAsignarTipoLimpieza').value;
        
        console.log('📅 fecha:', fecha);
        console.log('📊 numRutas:', numRutas);
        console.log('🧹 tipoLimpieza:', tipoLimpieza || '(vacío - usará lógica vieja)');
        
        if (!fecha) {
            console.warn('❌ No hay fecha seleccionada');
            showToast('Selecciona una fecha', 'error');
            return;
        }
        
        if (numRutas < 1 || isNaN(numRutas)) {
            console.warn('❌ numRutas inválido:', numRutas);
            showToast('Número de rutas debe ser mayor que 0', 'error');
            return;
        }
        
        // tipoLimpieza es OPCIONAL: si está vacío, usa lógica vieja sin tipo_limpieza
        if (tipoLimpieza) {
            console.log('ℹ️ Usando tipo de limpieza específico:', tipoLimpieza);
        } else {
            console.log('ℹ️ tipoLimpieza no seleccionado - usará lógica vieja de auto-asignación');
        }
        
        console.log('✅ Todas las validaciones pasaron');
        
        const btn = document.getElementById('btnConfirmarAutoAsignar');
        const resultDiv = document.getElementById('autoAsignarResultado');
        
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Generando rutas...';
        resultDiv.style.display = 'none';
        
        // Construir payload: tipo_limpieza es OPCIONAL
        const payload = { 
            fecha: fecha, 
            num_rutas: numRutas,
            forzar: true 
        };
        
        if (tipoLimpieza) {
            payload.tipo_limpieza = tipoLimpieza;
            console.log('📦 Payload con tipo_limpieza:', tipoLimpieza);
        } else {
            console.log('📦 Payload sin tipo_limpieza (lógica vieja)');
        }
        
        console.log('🚀 Enviando fetch a api/auto_asignar.php...');
        fetch('api/auto_asignar.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        })
        .then(r => {
            console.log('📡 Respuesta recibida, status:', r.status);
            return r.json();
        })
        .then(result => {
            console.log('✅ JSON parseado:', result);
            if (result.success) {
                const stats = result.estadisticas || {};
                const totalAsignadas = stats.total_asignadas || 0;
                const rutasCreadas = stats.total_rutas || numRutas;
                const checkouts = stats.checkouts || 0;
                const stayovers = stats.stayovers || 0;
                const dnd = stats.dnd || 0;
                
                let rutasHtml = '<div style="margin-top: 12px; padding-top: 12px; border-top: 1px solid rgba(0,0,0,0.1);">';
                if (result.rutas && result.rutas.length > 0) {
                    result.rutas.forEach((ruta, idx) => {
                        // Asegurar que habitaciones es array de strings
                        let habList = [];
                        if (Array.isArray(ruta.habitaciones)) {
                            habList = ruta.habitaciones.map(h => {
                                // Si es objeto, extrae la propiedad 'habitacion', si es string lo usa directo
                                return typeof h === 'object' ? h.habitacion : h;
                            });
                        }
                        
                        // Obtener nombre del tipo de limpieza
                        const tiposMap = { normal: 'Normal', salida: 'Checkout', profunda: 'Profunda', express: 'Express' };
                        let tipoNombre = '';
                        if (ruta.tipo_limpieza_seleccionado) {
                            tipoNombre = tiposMap[ruta.tipo_limpieza_seleccionado] || ruta.tipo_limpieza_seleccionado;
                        } else if (ruta.tipos_limpieza && ruta.tipos_limpieza.length > 0) {
                            tipoNombre = ruta.tipos_limpieza.map(t => tiposMap[t] || t).join(' / ');
                        } else {
                            tipoNombre = 'Automático';
                        }
                        
                        rutasHtml += `
                            <div style="padding: 12px; margin: 8px 0; background: rgba(255,255,255,0.5); border-radius: 6px; border-left: 3px solid var(--success);">
                                <strong style="font-size: 14px;">Ruta ${idx + 1}</strong> <span style="color: #666; font-size: 12px;">(${ruta.cantidad_habitaciones} hab, ${ruta.total_puntaje} pts) - <i class="fas fa-broom"></i> ${tipoNombre}</span>
                                <div style="margin-top: 6px; font-size: 12px; color: #666;">
                                    <i class="fas fa-clock"></i> ${ruta.hora_inicio} - ${ruta.hora_fin}
                                </div>
                                <div style="margin-top: 8px; padding: 8px; background: white; border-radius: 4px; font-size: 13px; font-weight: 500; letter-spacing: 1px;">
                                    ${habList.length > 0 ? habList.join(', ') : 'Sin habitaciones'}
                                </div>
                            </div>`;
                    });
                }
                rutasHtml += '</div>';
                
                resultDiv.style.display = 'block';
                resultDiv.innerHTML = `
                    <div style="background: #d4edda; padding: 16px; border-radius: 10px; border-left: 4px solid #28a745;">
                        <h4 style="margin: 0 0 12px; color: #155724;"><i class="fas fa-check-circle"></i> Hojas de Ruta Generadas</h4>
                        <p style="margin: 0 0 8px; color: #155724;">Se crearon <strong>${rutasCreadas} rutas</strong> con <strong>${totalAsignadas} habitaciones</strong>.</p>
                        <div style="font-size: 13px; color: #155724; margin-top: 10px; padding-top: 10px; border-top: 1px solid rgba(0,0,0,0.1);">
                            <div><i class="fas fa-sign-out-alt"></i> Checkouts: <strong>${checkouts}</strong></div>
                            <div><i class="fas fa-bed"></i> Stayovers: <strong>${stayovers}</strong></div>
                            ${dnd > 0 ? `<div><i class="fas fa-ban"></i> DND: <strong>${dnd}</strong></div>` : ''}
                        </div>
                        ${rutasHtml}
                        <button onclick="closeModal('autoAsignarModal'); loadDate('${fecha}');" 
                                style="margin-top: 16px; background: #28a745; color: white; border: none; padding: 10px 20px; border-radius: 8px; cursor: pointer;">
                            <i class="fas fa-check"></i> Ver Hojas de Ruta
                        </button>
                    </div>`;
                
                showToast('Hojas de ruta generadas correctamente', 'success');
            } else {
                console.error('❌ Error en respuesta:', result.error);
                resultDiv.style.display = 'block';
                resultDiv.innerHTML = `
                    <div style="background: #f8d7da; padding: 16px; border-radius: 10px; border-left: 4px solid #dc3545;">
                        <h4 style="margin: 0 0 10px; color: #721c24;"><i class="fas fa-times-circle"></i> Error</h4>
                        <p style="margin: 0; color: #721c24;">${escapeHtml(result.error)}</p>
                    </div>`;
            }
        })
        .catch(err => {
            console.error('❌ Error de conexión:', err);
            resultDiv.style.display = 'block';
            resultDiv.innerHTML = `
                <div style="background: #f8d7da; padding: 16px; border-radius: 10px; border-left: 4px solid #dc3545;">
                    <p style="margin: 0; color: #721c24;">Error de conexión: ${err.message}</p>
                </div>`;
        })
        .finally(() => {
            console.log('✅ Finalmente: reseteando botón');
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-magic"></i> Generar Hojas de Ruta';
        });
    }

    // =============================================
    // NOTIFICACIONES PUSH
    // =============================================
    async function notificarAsignaciones(distribucion) {
        if (!distribucion || distribucion.length === 0) {
            console.log('[Polling] No hay distribución para notificar');
            return;
        }
        
        console.log('[Polling] Enviando notificaciones a', distribucion.length, 'camaristas');
        
        for (const dist of distribucion) {
            const camaristaId = dist.camarista_id;
            
            if (!camaristaId) {
                console.warn('[Polling] Sin camarista_id para:', dist.camarista);
                continue;
            }
            
            try {
                const response = await fetch('/api/send-notification-polling.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        type: 'auto_assignment',
                        camarista_id: camaristaId,
                        title: '🔔 Nuevas Asignaciones',
                        body: (dist.cantidad || dist.habitaciones.length) + ' habitación(es) asignadas para hoy',
                        data: {
                            type: 'auto_assignment',
                            cantidad_habitaciones: dist.cantidad || dist.habitaciones.length,
                            habitaciones: dist.habitaciones,
                            url: '/mis_tareas.php'
                        }
                    })
                });
                
                const result = await response.json();
                if (result.success) {
                    console.log('[Polling] ✓ Notificación enqueued para:', dist.camarista);
                }
            } catch (error) {
                console.error('[Polling] Error enviando a', dist.camarista, ':', error);
            }
        }
    }

    async function notificarAsignacionIndividual(camaristaId, habitacion) {
        if (!camaristaId) return;
        
        const camarista = camaristas.find(c => c.id == camaristaId);
        const nombre = camarista ? (camarista.nombre + ' ' + (camarista.apellido || '')).trim() : 'Camarista';
        
        console.log('[Polling] Notificando asignación individual a:', nombre);
        
        try {
            const response = await fetch('/api/send-notification-polling.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    type: 'individual_assignment',
                    camarista_id: camaristaId,
                    title: '🔔 Nueva Asignación',
                    body: 'Habitación ' + habitacion + ' asignada',
                    data: {
                        type: 'individual_assignment',
                        habitacion: habitacion,
                        url: '/mis_tareas.php'
                    }
                })
            });
            
            const result = await response.json();
            if (result.success) {
                console.log('[Polling] ✓ Notificación enqueued');
            }
        } catch (error) {
            console.error('[Polling] Error:', error);
        }
    }

    async function notificarAsignacionRuta(camaristaId, rutaId, cantidadHabitaciones) {
        if (!camaristaId || !rutaId) return;
        
        const camarista = camaristas.find(c => c.id == camaristaId);
        const nombre = camarista ? (camarista.nombre + ' ' + (camarista.apellido || '')).trim() : 'Camarista';
        
        console.log('[Polling] Notificando asignación de ruta a:', nombre, '- Ruta:', rutaId);
        
        try {
            const response = await fetch('/api/send-notification-polling.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    type: 'route_assignment',
                    camarista_id: camaristaId,
                    title: '🚀 Nueva Hoja de Ruta Asignada',
                    body: cantidadHabitaciones + ' habitación(es) en la ruta ' + rutaId,
                    data: {
                        type: 'route_assignment',
                        ruta_id: rutaId,
                        cantidad_habitaciones: cantidadHabitaciones,
                        url: '/mis_tareas.php'
                    }
                })
            });
            
            const result = await response.json();
            if (result.success) {
                console.log('[Polling] ✓ Notificación de ruta enqueued para:', nombre);
            }
        } catch (error) {
            console.error('[Polling] Error enviando notificación de ruta:', error.message);
        }
    }

    // =============================================
    // UTILIDADES
    // =============================================
    function parseTime(timeStr) {
        if (!timeStr) return 0;
        const parts = timeStr.split(':');
        return parseInt(parts[0]) + (parseInt(parts[1] || 0) / 60);
    }

    function formatTimeShort(timeStr) {
        return timeStr ? timeStr.substring(0, 5) : '';
    }

    function adjustColor(color, amount) {
        const num = parseInt(color.replace('#', ''), 16);
        const r = Math.min(255, Math.max(0, (num >> 16) + amount));
        const g = Math.min(255, Math.max(0, ((num >> 8) & 0x00FF) + amount));
        const b = Math.min(255, Math.max(0, (num & 0x0000FF) + amount));
        return '#' + (0x1000000 + r * 0x10000 + g * 0x100 + b).toString(16).slice(1);
    }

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

    // Cerrar modales con ESC
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('.modal-overlay.active').forEach(m => m.classList.remove('active'));
        }
    });
    </script>

    <!-- NAVBAR (provided by template via pwa-nav.php) -->
    
    <!-- TOOLBAR -->
    <div class="toolbar">
        <div class="date-nav">
            <button onclick="changeDate(-1)"><i class="fas fa-chevron-left"></i></button>
            <input type="date" id="datePicker" onchange="loadDate(this.value)">
            <button onclick="changeDate(1)"><i class="fas fa-chevron-right"></i></button>
            <button onclick="goToday()" style="margin-left: 8px;">Hoy</button>
        </div>
        <div class="current-date" id="currentDateLabel"></div>
        <div class="toolbar-actions">
            <button class="btn btn-auto-asignar" onclick="autoAsignar()">
                <i class="fas fa-wand-magic-sparkles"></i> Auto-asignar
            </button>
            <button class="btn btn-secondary" onclick="abrirAsignacionPersonalizada()">
                <i class="fas fa-hand-holding"></i> Asignación Personalizada
            </button>
            <button class="btn btn-secondary" onclick="loadData()">
                <i class="fas fa-sync-alt"></i> Actualizar
            </button>
            <button class="btn btn-primary" onclick="openNewTaskModal()">
                <i class="fas fa-plus"></i> Nueva Asignación
            </button>
        </div>
    </div>

    <!-- SUMMARY CARDS -->
    <div class="summary-cards">
        <div class="summary-card">
            <div class="label">Total Tareas</div>
            <div class="value" id="totalTareas">0</div>
        </div>
        <div class="summary-card pendientes">
            <div class="label">Pendientes</div>
            <div class="value" id="totalPendientes">0</div>
        </div>
        <div class="summary-card en-progreso">
            <div class="label">En Progreso</div>
            <div class="value" id="totalEnProgreso">0</div>
        </div>
        <div class="summary-card completadas">
            <div class="label">Completadas</div>
            <div class="value" id="totalCompletadas">0</div>
        </div>
    </div>

    <!-- GANTT -->
    <div class="gantt-wrapper">
        <div class="gantt-container">
            <div class="gantt-sidebar">
                <div class="gantt-sidebar-header">
                    <i class="fas fa-users"></i> Camaristas
                </div>
                <div id="camaristasColumn"></div>
            </div>
            <div class="gantt-timeline">
                <div class="gantt-header" id="hoursHeader"></div>
                <div class="gantt-body" id="ganttBody"></div>
                <div class="current-time-line" id="currentTimeLine" style="display:none;"></div>
            </div>
        </div>
    </div>

    <!-- MODALES (DENTRO DEL CONTENIDO RENDERIZADO) -->
    <div class="modal-overlay" id="taskModal">
        <div class="modal">
            <div class="modal-header">
                <h3><i class="fas fa-clipboard-list"></i> <span id="modalTitle">Nueva Asignación</span></h3>
                <button class="modal-close" onclick="closeModal('taskModal')">&times;</button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="taskId">
                <div class="form-group">
                    <label>Camarista *</label>
                    <select id="taskCamarista" required></select>
                </div>
                <div class="form-group" id="habitacionSelectGroup">
                    <label>Habitación *</label>
                    <select id="taskHabitacion" required>
                        <option value="">Cargando habitaciones...</option>
                    </select>
                    <div style="font-size: 11px; color: var(--muted); margin-top: 6px;">
                        <i class="fas fa-info-circle"></i> Solo habitaciones sucias de OPERA
                    </div>
                </div>
                <div class="form-group" id="habitacionFixedGroup" style="display: none;">
                    <label>Habitación</label>
                    <div id="habitacionFixed" style="padding: 12px 14px; background: #e3f2fd; border-radius: 8px; font-weight: 600; font-size: 18px; color: var(--primary);"></div>
                    <input type="hidden" id="taskHabitacionFixed">
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Hora Inicio *</label>
                        <input type="time" id="taskHoraInicio" required>
                    </div>
                    <div class="form-group">
                        <label>Hora Fin *</label>
                        <input type="time" id="taskHoraFin" required>
                    </div>
                </div>
                <div class="form-group">
                    <label>Tipo de Limpieza</label>
                    <select id="taskTipo">
                        <option value="">-- Seleccionar --</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Notas</label>
                    <textarea id="taskNotas" rows="2" placeholder="Notas adicionales..."></textarea>
                </div>
                <div class="form-group">
                    <label><i class="fas fa-lock"></i> Comentarios Internos</label>
                    <textarea id="taskComentariosInternos" rows="2" placeholder="Solo visible para camaristas y supervisores..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal('taskModal')">Cancelar</button>
                <button class="btn btn-primary" onclick="saveTask()">
                    <i class="fas fa-save"></i> Guardar
                </button>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="taskDetailModal">
        <div class="modal">
            <div class="modal-header">
                <h3><i class="fas fa-door-open"></i> Habitación <span id="detailRoom"></span></h3>
                <button class="modal-close" onclick="closeModal('taskDetailModal')">&times;</button>
            </div>
            <div class="modal-body" id="taskDetailBody"></div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal('taskDetailModal')">Cerrar</button>
                <button class="btn btn-primary" onclick="editCurrentTask()">
                    <i class="fas fa-edit"></i> Editar
                </button>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="autoAsignarModal">
        <div class="modal" style="max-width: 600px;">
            <div class="modal-header">
                <h3><i class="fas fa-wand-magic-sparkles"></i> Auto-asignación con Hojas de Ruta</h3>
                <button class="modal-close" onclick="closeModal('autoAsignarModal')">&times;</button>
            </div>
            <div class="modal-body">
                <div style="background: #e8f5e9; padding: 16px; border-radius: 10px; margin-bottom: 20px; border-left: 4px solid #4caf50;">
                    <h4 style="margin: 0 0 10px; color: #2e7d32;"><i class="fas fa-info-circle"></i> Nuevo Sistema - Hojas de Ruta</h4>
                    <ul style="margin: 10px 0; padding-left: 20px; font-size: 13px; line-height: 1.8; color: #1b5e20;">
                        <li>Define cuántas hojas de ruta crear (no camaristas)</li>
                        <li>El sistema distribuye habitaciones en esas rutas</li>
                        <li>Luego asignas camaristas a cada ruta desde el Gantt</li>
                        <li>Permite reorganizar habitaciones entre rutas</li>
                        <li>Balance automático de carga entre rutas</li>
                    </ul>
                </div>

                <div style="background: #d4edda; padding: 14px; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #28a745;">
                    <p style="margin: 0; font-size: 13px; color: #155724;">
                        <i class="fas fa-info-circle"></i>
                        <strong>Información:</strong> Las nuevas hojas de ruta se <strong>agregarán</strong> a las existentes. Se pueden crear múltiples lotes en el mismo día sin afectar los anteriores.
                    </p>
                </div>

                <div class="form-group">
                    <label><strong>Fecha a auto-asignar:</strong></label>
                    <input type="date" id="autoAsignarFecha" style="max-width: 200px;">
                </div>

                <div class="form-group">
                    <label><strong>Número de Hojas de Ruta: *</strong></label>
                    <input type="number" id="autoAsignarNumRutas" min="1" max="20" value="3" style="max-width: 100px; font-size: 16px; padding: 10px;" required>
                    <div style="font-size: 11px; color: var(--muted); margin-top: 6px;">
                        <i class="fas fa-info-circle"></i> Especifica cuántas rutas independientes crear (ej: 3)
                    </div>
                </div>

                <div class="form-group">
                    <label><strong>Tipo de Limpieza: *</strong></label>
                    <select id="autoAsignarTipoLimpieza" style="max-width: 100%; font-size: 14px; padding: 10px;" required>
                        <option value="">-- Seleccionar --</option>
                    </select>
                    <div style="font-size: 11px; color: var(--muted); margin-top: 6px;">
                        <i class="fas fa-info-circle"></i> Tipo de limpieza para todas las habitaciones
                    </div>
                </div>

                <div id="autoAsignarExistentes" style="display: none; background: #f8d7da; padding: 14px; border-radius: 8px; margin-bottom: 16px; border-left: 4px solid #dc3545;">
                    <p style="margin: 0; font-size: 13px; color: #721c24;">
                        <i class="fas fa-exclamation-circle"></i>
                        Ya existen <strong id="cantidadExistentes">0</strong> asignaciones para esta fecha.
                    </p>
                </div>

                <div id="autoAsignarResultado" style="display: none;"></div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal('autoAsignarModal')">Cancelar</button>
                <button class="btn btn-primary" id="btnConfirmarAutoAsignar" onclick="ejecutarAutoAsignacionRutas()">
                    <i class="fas fa-magic"></i> Generar Hojas de Ruta
                </button>
            </div>
        </div>
    </div>

    <!-- Modal para Asignación Personalizada -->
    <div class="modal-overlay" id="asignacionPersonalizadaModal">
        <div class="modal" style="max-width: 900px;">
            <div class="modal-header">
                <h3><i class="fas fa-hand-holding"></i> Asignación Personalizada</h3>
                <button class="modal-close" onclick="closeModal('asignacionPersonalizadaModal')">&times;</button>
            </div>
            <div class="modal-body">
                <div style="background: #e3f2fd; padding: 14px; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #2196f3;">
                    <p style="margin: 0; font-size: 13px; color: #1565c0;">
                        <i class="fas fa-info-circle"></i>
                        <strong>Selecciona múltiples habitaciones por checkbox o ingresa un rango.</strong> Luego configura el tipo de limpieza, horario y camarista.
                    </p>
                </div>

                <!-- OPCIONES DE SELECCIÓN -->
                <div style="background: #f5f5f5; padding: 16px; border-radius: 8px; margin-bottom: 20px;">
                    <h4 style="margin: 0 0 12px; font-size: 14px;"><i class="fas fa-filter"></i> Seleccionar Habitaciones</h4>
                    
                    <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 12px; margin-bottom: 12px;">
                        <div style="display: flex; gap: 8px; align-items: flex-end;">
                            <input type="number" id="rangoDesde" placeholder="Desde" style="flex: 1; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                            <input type="number" id="rangoHasta" placeholder="Hasta" style="flex: 1; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                            <button onclick="selectPorRango()" class="btn" style="background: #2196f3; color: white; padding: 8px 12px; font-size: 12px;">
                                <i class="fas fa-arrow-right"></i> Aplicar
                            </button>
                        </div>
                        <div></div>
                        <button onclick="limpiarSeleccion()" class="btn" style="background: #f44336; color: white; padding: 8px 12px; font-size: 12px;">
                            <i class="fas fa-times"></i> Limpiar Selección
                        </button>
                    </div>
                </div>

                <!-- TABLA DE HABITACIONES -->
                <div style="border: 1px solid #ddd; border-radius: 8px; margin-bottom: 20px; max-height: 300px; overflow-y: auto;">
                    <table style="width: 100%; border-collapse: collapse; font-size: 13px;">
                        <thead style="background: #f5f5f5; position: sticky; top: 0;">
                            <tr>
                                <th style="padding: 10px; text-align: center; width: 40px;"><input type="checkbox" id="selectAllHabs"></th>
                                <th style="padding: 10px; text-align: left;">Hab.</th>
                                <th style="padding: 10px; text-align: left;">Tipo</th>
                                <th style="padding: 10px; text-align: center;">Piso</th>
                                <th style="padding: 10px; text-align: left;">Estado</th>
                            </tr>
                        </thead>
                        <tbody id="habitacionesPersonalizadasTbody">
                            <tr><td colspan="5" style="text-align: center; padding: 20px; color: #999;">Cargando habitaciones...</td></tr>
                        </tbody>
                    </table>
                </div>

                <!-- CONFIGURACIÓN DE ASIGNACIÓN -->
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 20px;">
                    <div class="form-group">
                        <label>Tipo de Limpieza *</label>
                        <select id="asignPersonTipo" required>
                            <option value="">-- Seleccionar --</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>Camarista (Opcional)</label>
                        <select id="asignPersonCamarista">
                            <option value="">-- Sin Asignar (Crear Ruta) --</option>
                        </select>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr; gap: 15px;">
                    <div class="form-group">
                        <label>Hora Inicio *</label>
                        <input type="time" id="asignPersonHoraInicio" value="08:00" required>
                        <small style="display: block; margin-top: 6px; color: var(--muted); font-size: 12px;">
                            <i class="fas fa-info-circle"></i> Los horarios se distribuyen automáticamente
                        </small>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal('asignacionPersonalizadaModal')">Cancelar</button>
                <button class="btn btn-primary" id="btnGuardarAsignPersonalizada" onclick="guardarAsignacionPersonalizada()">
                    <i class="fas fa-save"></i> Crear Asignaciones
                </button>
            </div>
        </div>
    </div>

    <!-- Modal para Asignar Camarista a una Ruta -->
    <div class="modal-overlay" id="rutaAsignacionModal">
        <div class="modal" style="max-width: 500px;">
            <div class="modal-header">
                <h3><i class="fas fa-route"></i> Asignar Camarista a Ruta</h3>
                <button class="modal-close" onclick="closeModal('rutaAsignacionModal')">&times;</button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="modalRutaId">
                
                <div style="background: #f5f5f5; padding: 12px; border-radius: 8px; margin-bottom: 16px;">
                    <div style="margin-bottom: 8px;">
                        <strong style="color: #666;">Ruta ID:</strong> <span id="modalRutaIdDisplay" style="font-family: monospace; color: #333;"></span>
                    </div>
                    <div style="margin-bottom: 8px;">
                        <strong style="color: #666;">Habitaciones:</strong> <span id="modalRutaCantidadHab" style="color: #d32f2f; font-weight: bold;">0</span>
                    </div>
                    <div style="margin-bottom: 8px;">
                        <strong style="color: #666;">Horario:</strong> <span id="modalRutaHora" style="color: #333;">00:00 - 23:59</span>
                    </div>
                    <div>
                        <strong style="color: #666;">Habitaciones:</strong>
                        <div id="modalRutaHabitaciones" style="font-size: 12px; color: #666; margin-top: 4px; max-height: 120px; overflow-y: auto;"></div>
                    </div>
                </div>

                <div class="form-group">
                    <label>Seleccionar Camarista *</label>
                    <select id="modalRutaCamaristaSelect" required style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 6px; font-size: 14px;">
                        <option value="">-- Cargando camaristas --</option>
                    </select>
                    <div style="font-size: 12px; color: #999; margin-top: 6px;">
                        <i class="fas fa-info-circle"></i> La asignación se realiza automáticamente
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal('rutaAsignacionModal')">Cancelar</button>
            </div>
        </div>
    </div>
    </div>

<?php
$content = ob_get_clean();

// Renderizar con template base
TemplateHelper::layout('base', [
    'pageTitle' => 'Asignaciones - ' . htmlspecialchars($sistemaNombre),
    'currentPage' => 'assignments',
    'auth' => $auth,
    'content' => $content
]);
?>
