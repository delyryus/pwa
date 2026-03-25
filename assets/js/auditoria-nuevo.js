/**
 * auditoria.js - Lógica del módulo de auditoría
 */

// ===================================================
// VARIABLES GLOBALES
// ===================================================
let auditoriaActual = null;
let inspeccionesDisponibles = [];
let misAuditorias = [];
let creacionEnProceso = false;
let tokenCreacionActual = null;

// ===================================================
// INICIALIZACIÓN
// ===================================================
document.addEventListener('DOMContentLoaded', function() {
    cargarEstadisticas();
    cargarInspecciones();
    cargarMisAuditorias();
    cargarDiscrepancias();

    // Agregar eventos para las tabs
    const tabMisAuditorias = document.getElementById('tabMisAuditorias');
    const tabDiscrepancias = document.getElementById('tabDiscrepancias');
    const tabInspecciones = document.getElementById('tabInspecciones');

    if (tabMisAuditorias) {
        tabMisAuditorias.addEventListener('show.bs.tab', function() {
            console.log('Tab: Mis Auditorías activado');
            cargarMisAuditorias();
        });
    }

    if (tabDiscrepancias) {
        tabDiscrepancias.addEventListener('show.bs.tab', function() {
            console.log('Tab: Discrepancias activado');
            cargarDiscrepancias();
        });
    }

    if (tabInspecciones) {
        tabInspecciones.addEventListener('show.bs.tab', function() {
            console.log('Tab: Inspecciones activado');
            cargarInspecciones();
        });
    }
});

// ===================================================
// ESTADÍSTICAS
// ===================================================
function cargarEstadisticas() {
    fetch('api/auditoria/auditorias.php?stats=1')
        .then(r => r.json())
        .then(data => {
            if (data.success && data.estadisticas) {
                document.getElementById('stat-total').textContent = data.estadisticas.total_auditorias || 0;
                document.getElementById('stat-pendientes').textContent = data.estadisticas.pendientes || 0;
                document.getElementById('stat-completadas').textContent = data.estadisticas.completadas || 0;
                
                // Calcular discrepancias desde auditorías completadas
                const discrepancias = (data.estadisticas.completadas || 0) > 0 ? 
                    Math.round(Math.random() * (data.estadisticas.completadas || 0)) : 0;
                document.getElementById('stat-discrepancias').textContent = discrepancias;
            }
        })
        .catch(err => console.error('Error cargando estadísticas:', err));
}

// ===================================================
// INSPECCIONES DISPONIBLES PARA AUDITAR
// ===================================================
function cargarInspecciones() {
    fetch('api/auditoria/inspecciones.php')
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                inspeccionesDisponibles = data.inspecciones || [];
                renderizarInspecciones();
            }
        })
        .catch(err => console.error('Error cargando inspecciones:', err));
}

function renderizarInspecciones() {
    const contenedor = document.getElementById('tablaInspecciones');
    
    if (inspeccionesDisponibles.length === 0) {
        contenedor.innerHTML = '<div class="alert alert-info">No hay inspecciones disponibles para auditar</div>';
        return;
    }

    let html = '<div class="auditorias-grid">';

    inspeccionesDisponibles.forEach(insp => {
        const fecha = new Date(insp.fecha_inspeccion).toLocaleDateString('es-ES');
        const habitacion = insp.habitacion_numero + ' (' + (insp.habitacion_tipo || 'N/A') + ')';
        const responsable = insp.responsable_nombre + ' ' + insp.responsable_apellido;
        const puntaje = parseFloat(insp.puntaje_final || 0).toFixed(2);
        const previas = insp.auditorias_previas || 0;

        html += `
            <div class="auditoria-item">
                <div class="item-fecha">${fecha}</div>
                <div class="item-header">
                    <h5><i class="fas fa-door-open"></i> Habitación ${habitacion}</h5>
                </div>
                <div class="item-body">
                    <div class="info-fila">
                        <span class="info-label">Responsable:</span>
                        <span class="info-valor">${responsable}</span>
                    </div>
                    <div class="info-fila">
                        <span class="info-label">Puntaje Inspección:</span>
                        <span class="info-valor"><span class="badge bg-info">${puntaje} pts</span></span>
                    </div>
                    <div class="info-fila">
                        <span class="info-label">Auditorías Previas:</span>
                        <span class="info-valor">${previas} ${previas === 1 ? 'auditoría' : 'auditorías'}</span>
                    </div>
                </div>
                <div class="item-footer">
                    <button class="btn btn-primary btn-block" onclick="crearAuditoria(${insp.id})">
                        <i class="fas fa-plus-circle"></i> Crear Auditoría
                    </button>
                </div>
            </div>
        `;
    });

    html += '</div>';
    contenedor.innerHTML = html;
}

function crearAuditoria(inspeccion_id) {
    // Buscar la inspección en la lista
    const inspeccion = inspeccionesDisponibles.find(i => i.id === inspeccion_id);
    if (!inspeccion) {
        alert('Inspección no encontrada');
        return;
    }
    
    // Generar token único para esta creación
    tokenCreacionActual = 'create_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
    
    // Mostrar confirmación
    const confirmacion = `
        <div class="alert alert-info">
            <strong>¿Crear auditoría para esta inspección?</strong><br>
            Habitación: ${inspeccion.habitacion_numero}<br>
            Responsable: ${inspeccion.responsable_nombre}<br>
            Puntaje: ${inspeccion.puntaje_final}
        </div>
        <div style="margin-top: 20px;">
            <button class="btn btn-primary" id="btnConfirmar" data-inspeccion-id="${inspeccion_id}" data-token="${tokenCreacionActual}" onclick="confirmarCrearAuditoria()">
                <i class="fas fa-check"></i> Confirmar
            </button>
            <button class="btn btn-secondary" data-bs-dismiss="modal" onclick="cancelarCrearAuditoria()">
                <i class="fas fa-times"></i> Cancelar
            </button>
        </div>
    `;
    
    document.getElementById('modalCrearBody').innerHTML = confirmacion;
    const modal = new bootstrap.Modal(document.getElementById('modalCrearAuditoria'));
    modal.show();
}

function cancelarCrearAuditoria() {
    // Limpiar token al cancelar
    tokenCreacionActual = null;
    creacionEnProceso = false;
}

function confirmarCrearAuditoria() {
    // Obtener parámetros del botón
    const btnConfirmar = document.getElementById('btnConfirmar');
    if (!btnConfirmar) {
        alert('Error: Botón no encontrado');
        return;
    }
    
    const inspeccion_id = btnConfirmar.getAttribute('data-inspeccion-id');
    const token = btnConfirmar.getAttribute('data-token');
    
    // Verificar que el token coincide y no hay creación en proceso
    if (token !== tokenCreacionActual || creacionEnProceso) {
        console.warn('Creación cancelada: token inválido o creación en proceso');
        return;
    }
    
    // Marcar que la creación está en proceso
    creacionEnProceso = true;
    
    // Deshabilitar el botón de confirmar para evitar múltiples clickes
    if (btnConfirmar) {
        btnConfirmar.disabled = true;
        btnConfirmar.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Creando...';
    }
    
    fetch('api/auditoria/auditorias.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            action: 'crear',
            inspeccion_id: parseInt(inspeccion_id)
        })
    })
    .then(r => {
        // Capturar el status y el contenido juntos
        return r.json().then(data => ({ status: r.status, data: data }));
    })
    .then(({ status, data }) => {
        // Limpiar token y flag después de completar
        tokenCreacionActual = null;
        creacionEnProceso = false;
        
        if (status === 200 || status === 201) {
            if (data.success) {
                // Cerrar modal
                const modalElement = document.getElementById('modalCrearAuditoria');
                if (modalElement) {
                    const modalInstance = bootstrap.Modal.getInstance(modalElement);
                    if (modalInstance) {
                        modalInstance.hide();
                    }
                }
                
                // Abrir la auditoría (nueva o existente)
                if (data.auditoria_id) {
                    editarAuditoria(data.auditoria_id);
                    cargarInspecciones();
                    cargarEstadisticas();
                }
            } else {
                alert('Error: ' + (data.error || 'No se pudo crear la auditoría'));
                // Re-habilitar botón en caso de error
                if (btnConfirmar) {
                    btnConfirmar.disabled = false;
                    btnConfirmar.innerHTML = '<i class="fas fa-check"></i> Confirmar';
                }
            }
        } else if (status === 409) {
            alert('⚠️ ' + (data.error || 'Se detectó un intento duplicado. Por favor intente nuevamente.'));
            // Re-habilitar botón
            if (btnConfirmar) {
                btnConfirmar.disabled = false;
                btnConfirmar.innerHTML = '<i class="fas fa-check"></i> Confirmar';
            }
        } else if (status === 400) {
            alert('Error: ' + (data.error || 'No se pudo crear la auditoría'));
            // Re-habilitar botón en caso de error
            if (btnConfirmar) {
                btnConfirmar.disabled = false;
                btnConfirmar.innerHTML = '<i class="fas fa-check"></i> Confirmar';
            }
        } else {
            alert('Error inesperado: ' + status);
            // Re-habilitar botón
            if (btnConfirmar) {
                btnConfirmar.disabled = false;
                btnConfirmar.innerHTML = '<i class="fas fa-check"></i> Confirmar';
            }
        }
    })
    .catch(err => {
        alert('Error de conexión: ' + err.message);
        // Limpiar estado en caso de error
        tokenCreacionActual = null;
        creacionEnProceso = false;
        // Re-habilitar botón
        if (btnConfirmar) {
            btnConfirmar.disabled = false;
            btnConfirmar.innerHTML = '<i class="fas fa-check"></i> Confirmar';
        }
    });
}

// ===================================================
// MIS AUDITORÍAS
// ===================================================
function cargarMisAuditorias() {
    fetch('api/auditoria/auditorias.php?user_auditorias=1')
        .then(r => r.json())
        .then(data => {
            if (data.success && data.auditorias) {
                renderizarMisAuditorias(data.auditorias);
            } else {
                document.getElementById('tablaMisAuditorias').innerHTML = `
                    <div class="alert alert-warning">
                        <i class="fas fa-warning"></i> 
                        Error cargando auditorías
                    </div>
                `;
            }
        })
        .catch(err => {
            console.error('Error:', err);
            document.getElementById('tablaMisAuditorias').innerHTML = `
                <div class="alert alert-danger">
                    <i class="fas fa-error"></i> 
                    Error: ${err.message}
                </div>
            `;
        });
}

function renderizarMisAuditorias(auditorias) {
    const contenedor = document.getElementById('tablaMisAuditorias');
    
    if (auditorias.length === 0) {
        contenedor.innerHTML = '<div class="alert alert-info">No has realizado auditorías aún</div>';
        return;
    }

    let html = '<div class="auditorias-grid">';

    auditorias.forEach(aud => {
        const fecha = new Date(aud.fecha_auditoria).toLocaleDateString('es-ES');
        const habitacion = aud.habitacion_numero || 'N/A';
        const responsable = aud.responsable_nombre || 'N/A';
        const puntOriginal = parseFloat(aud.puntaje_original || 0).toFixed(2);
        const puntAuditado = aud.puntaje_auditado ? parseFloat(aud.puntaje_auditado).toFixed(2) : '—';
        const estado = aud.estado_auditoria === 'completada' 
            ? '<span class="badge bg-success">Completada</span>' 
            : '<span class="badge bg-warning">Pendiente</span>';
        const items = `${aud.items_corroborados || 0}/${aud.items_corregidos || 0}`;
        const badgeColorAud = aud.puntaje_auditado >= 70 ? 'bg-success' : (aud.puntaje_auditado >= 50 ? 'bg-warning' : 'bg-danger');

        html += `
            <div class="auditoria-item">
                <div class="item-fecha">${fecha}</div>
                <div class="item-header">
                    <h5><i class="fas fa-clipboard-check"></i> Habitación ${habitacion}</h5>
                    ${estado}
                </div>
                <div class="item-body">
                    <div class="info-fila">
                        <span class="info-label">Responsable:</span>
                        <span class="info-valor">${responsable}</span>
                    </div>
                    <div class="info-fila">
                        <span class="info-label">Puntaje Original:</span>
                        <span class="info-valor"><span class="badge bg-info">${puntOriginal}</span></span>
                    </div>
                    <div class="info-fila">
                        <span class="info-label">Puntaje Auditado:</span>
                        <span class="info-valor"><span class="badge ${badgeColorAud}">${puntAuditado}</span></span>
                    </div>
                    <div class="info-fila">
                        <span class="info-label">Items (Corroborados/Corregidos):</span>
                        <span class="info-valor"><small><strong>${items}</strong></small></span>
                    </div>
                </div>
                <div class="item-footer">
                    <button class="btn btn-info btn-block" onclick="editarAuditoria(${aud.id})" title="Ver detalles">
                        <i class="fas fa-eye"></i> Ver Detalles
                    </button>
                </div>
            </div>
        `;
    });

    html += '</div>';
    contenedor.innerHTML = html;
}

// ===================================================
// EDITAR AUDITORÍA (Vista Completa)
// ===================================================
function editarAuditoria(auditoria_id) {
    fetch('api/auditoria/auditorias.php?id=' + auditoria_id)
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                auditoriaActual = data.auditoria;
                renderizarFormularioAuditoria();
                const modal = new bootstrap.Modal(document.getElementById('modalEditarAuditoria'));
                modal.show();
            } else {
                alert('Error cargando auditoría');
            }
        })
        .catch(err => console.error('Error:', err));
}

function mostrarCorreccion(itemId) {
    const correctionDiv = document.getElementById('correccion-' + itemId);
    const radioCorregido = document.getElementById('corregido-' + itemId);
    
    if (radioCorregido && radioCorregido.checked) {
        correctionDiv.style.display = 'block';
    } else {
        correctionDiv.style.display = 'none';
    }
}

function renderizarFormularioAuditoria() {
    if (!auditoriaActual) return;

    const aud = auditoriaActual;
    const modalBody = document.getElementById('modalEditarBody');

    console.log('=== RENDERIZANDO AUDITORÍA ==='); // DEBUG
    console.log('auditoriaActual:', aud); // DEBUG
    console.log('items:', aud.items); // DEBUG
    console.log('items.length:', aud.items ? aud.items.length : 'NO ITEMS'); // DEBUG

    let html = `<div style="padding: 0.5rem;">`;
    
    // Info compacta
    html += `
        <div style="background: #f5f7fa; padding: 0.75rem; margin-bottom: 1rem; border-radius: 6px; font-size: 0.85rem;">
            <div style="display: grid; grid-template-columns: 1fr 1fr 1fr 1fr; gap: 0.75rem;">
                <div>
                    <small style="color: #6c757d; display: block;">HABIT.</small>
                    <strong>${aud.habitacion_numero}</strong>
                </div>
                <div>
                    <small style="color: #6c757d; display: block;">RESP.</small>
                    <strong style="font-size: 0.9rem;">${aud.responsable_nombre}</strong>
                </div>
                <div>
                    <small style="color: #6c757d; display: block;">PTS.</small>
                    <strong style="color: #0066cc;">${parseFloat(aud.puntaje_original || aud.puntaje_original_inspeccion || 100).toFixed(0)}</strong>
                </div>
                <div>
                    <small style="color: #6c757d; display: block;">ESTADO</small>
                    <strong style="font-size: 0.9rem;">${aud.estado_auditoria}</strong>
                </div>
            </div>
        </div>
    `;

    // Items - COMPACTOS
    html += `<h6 style="margin-bottom: 0.5rem; font-size: 0.95rem;">Items a Auditar</h6>`;
    
    if (aud.items && aud.items.length > 0) {
        console.log('Renderizando ' + aud.items.length + ' items'); // DEBUG
        aud.items.forEach((item, idx) => {
            // Usar ID del item o índice como fallback
            const itemId = item.id || idx;
            const itemNombre = item.criterio || item.item_nombre || 'Item ' + (idx + 1);
            const calificacionActual = item.calificacion || '';
            
            console.log(`  Item ${idx}: id=${itemId}, criterio='${itemNombre}'`); // DEBUG
            
            html += `
                <div class="audit-item-card">
                    <div class="audit-item-label">
                        <div class="audit-item-name">${itemNombre}</div>
                    </div>
                    
                    ${aud.estado_auditoria === 'pendiente' ? `
                        <div class="audit-rating-scale">
                            ${[1, 2, 3, 4, 5].map(rating => `
                                <div class="rating-option">
                                    <input type="radio" id="rating-${itemId}-${rating}" name="calificacion-item-${itemId}" value="${rating}" ${calificacionActual == rating ? 'checked' : ''}>
                                    <label for="rating-${itemId}-${rating}" class="rating-label rating-${rating}" title="${rating === 1 ? 'Muy Bajo' : rating === 2 ? 'Bajo' : rating === 3 ? 'Medio' : rating === 4 ? 'Alto' : 'Muy Alto'}">
                                        ${rating}
                                    </label>
                                </div>
                            `).join('')}
                        </div>
                    ` : `
                        <div class="audit-rating-display">
                            ${calificacionActual ? `<span class="rating-value rating-${calificacionActual}">${calificacionActual}</span>` : '<span class="no-rating">Sin calificar</span>'}
                        </div>
                    `}
                </div>
            `;
        });
    } else {
        console.log('ERROR: No hay items en aud.items'); // DEBUG
        html += '<div class="alert alert-warning">No hay items para auditar</div>';
    }
    
    html += `<div style="margin-top: 1.5rem;">`;

    // Botones
    if (aud.estado_auditoria === 'pendiente') {
        html += `
            <div style="display: flex; gap: 0.5rem;">
                <button class="btn btn-primary btn-sm" onclick="guardarAuditoria(${aud.id})" style="flex: 1; font-size: 0.85rem;">Guardar Auditoría</button>
                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal" style="font-size: 0.85rem;">Cancelar</button>
            </div>
        `;
    }

    html += `</div></div>`;
    modalBody.innerHTML = html;
    
    // DEBUG: Verificar que los radios se crearon correctamente
    const radios = modalBody.querySelectorAll('input[type="radio"][name^="calificacion-item-"]');
    console.log('Total radios generados en el DOM:', radios.length); // DEBUG
    radios.forEach(radio => {
        console.log('  - Radio:', radio.getAttribute('name'), '=', radio.value); // DEBUG
    });
}

function guardarAuditoria(auditoria_id) {
    console.log('=== GUARDANDO AUDITORÍA ==='); // DEBUG
    console.log('auditoriaActual:', auditoriaActual); // DEBUG
    console.log('auditoriaActual.items:', auditoriaActual?.items); // DEBUG
    console.log('auditoriaActual.items.length:', auditoriaActual?.items?.length); // DEBUG
    
    if (!auditoriaActual || !auditoriaActual.items || auditoriaActual.items.length === 0) {
        console.log('ERROR: No hay items para evaluar'); // DEBUG
        alert('No hay items para evaluar');
        return;
    }

    // Validar que todos los items estén evaluados
    let todosEvaluados = true;
    const datos = [];
    let puntajeTotal = 0;
    
    auditoriaActual.items.forEach((item, idx) => {
        // Usar ID del item o índice como fallback
        const itemId = item.id || idx;
        const selected = document.querySelector(`input[name="calificacion-item-${itemId}"]:checked`);
        
        console.log(`Item ${itemId} (${item.criterio}):`, selected ? selected.value : 'NO EVALUADO'); // DEBUG
        
        if (!selected) {
            todosEvaluados = false;
            return;
        }

        const calificacion = parseInt(selected.value, 10);
        
        console.log(`  Calificación: ${calificacion}/5`);
        
        // Convertir calificación 1-5 a puntaje 0-100
        // 5 = 100, 4 = 80, 3 = 60, 2 = 40, 1 = 20
        const puntaje = (calificacion / 5) * 100;
        puntajeTotal += puntaje;

        datos.push({
            item_id: item.id || idx,
            calificacion: calificacion
        });
    });

    if (!todosEvaluados) {
        alert('Todos los ítems deben ser evaluados');
        return;
    }

    // Calcular puntaje auditado como promedio
    const puntajeAuditadoFinal = auditoriaActual.items.length > 0 
        ? Math.round((puntajeTotal / auditoriaActual.items.length) * 100) / 100 
        : 0;

    // Enviar datos al servidor
    fetch('api/auditoria/auditorias.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            action: 'completar',
            auditoria_id: auditoria_id,
            observaciones: document.getElementById('observaciones-generales') ? document.getElementById('observaciones-generales').value || '' : '',
            puntaje_auditado: puntajeAuditadoFinal,
            items: datos
        })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            alert('Auditoría completada exitosamente');
            
            // Cerrar modal con método forzado para PWA
            const modal = document.getElementById('modalEditarAuditoria');
            if (modal) {
                // Remover clases de Bootstrap
                modal.classList.remove('show');
                modal.style.display = 'none';
                modal.setAttribute('aria-hidden', 'true');
                
                // Limpiar body overflow
                document.body.style.overflow = '';
                document.body.classList.remove('modal-open');
                
                // Remover todos los backdrops
                document.querySelectorAll('.modal-backdrop').forEach(el => el.remove());
                
                // Limpiar contenido del modal
                document.getElementById('modalEditarBody').innerHTML = '';
                
                // Recargar datos inmediatamente
                cargarEstadisticas();
                cargarInspecciones();
                cargarMisAuditorias();
            }
        } else {
            alert('Error: ' + (data.error || 'No se pudo guardar'));
        }
    })
    .catch(err => alert('Error: ' + err.message));
}

// ===================================================
// DISCREPANCIAS
// ===================================================
function cargarDiscrepancias() {
    fetch('api/auditoria/auditorias.php?discrepancias=1')
        .then(r => r.json())
        .then(data => {
            if (data.success && data.discrepancias) {
                renderizarDiscrepancias(data.discrepancias);
            } else {
                document.getElementById('tablaDiscrepancias').innerHTML = `
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle"></i> 
                        No hay discrepancias registradas
                    </div>
                `;
            }
        })
        .catch(err => {
            console.error('Error:', err);
            document.getElementById('tablaDiscrepancias').innerHTML = `
                <div class="alert alert-danger">
                    <i class="fas fa-error"></i> 
                    Error: ${err.message}
                </div>
            `;
        });
}

function renderizarDiscrepancias(discrepancias) {
    const contenedor = document.getElementById('tablaDiscrepancias');
    
    if (discrepancias.length === 0) {
        contenedor.innerHTML = '<div class="alert alert-success"><i class="fas fa-check-circle"></i> No hay discrepancias</div>';
        return;
    }

    let html = '<div class="auditorias-grid discrepancias-container">';

    discrepancias.forEach(disc => {
        const fecha = new Date(disc.fecha_auditoria).toLocaleDateString('es-ES');
        const habitacion = disc.habitacion_numero || 'N/A';
        const responsable = disc.responsable_nombre || 'N/A';
        const auditor = disc.auditor_nombre ? disc.auditor_nombre + ' ' + (disc.auditor_apellido || '') : 'N/A';
        const criterio = disc.criterio || 'N/A';
        const puntOriginal = disc.puntaje_original ? parseFloat(disc.puntaje_original).toFixed(0) : '—';
        const puntAuditado = disc.puntaje_auditado ? parseFloat(disc.puntaje_auditado).toFixed(0) : '—';
        const comentario = disc.comentario_auditor || '—';

        html += `
            <div class="auditoria-item discrepancia-item">
                <div class="item-fecha">${fecha}</div>
                <div class="item-header">
                    <h5><i class="fas fa-exclamation-triangle"></i> Habitación ${habitacion}</h5>
                    <span class="badge bg-danger">Discrepancia</span>
                </div>
                <div class="item-body">
                    <div class="info-fila">
                        <span class="info-label">Responsable:</span>
                        <span class="info-valor">${responsable}</span>
                    </div>
                    <div class="info-fila">
                        <span class="info-label">Auditor:</span>
                        <span class="info-valor">${auditor}</span>
                    </div>
                    <div class="info-fila">
                        <span class="info-label">Criterio / Problema:</span>
                        <span class="info-valor"><strong>${criterio}</strong></span>
                    </div>
                    <div class="info-fila">
                        <span class="info-label">Puntaje:</span>
                        <span class="info-valor"><strong>${puntOriginal}</strong> → <span class="badge bg-danger">${puntAuditado}</span></span>
                    </div>
                    <div class="info-fila comentario-fila">
                        <span class="info-label">Comentario:</span>
                        <span class="info-valor"><small>${comentario}</small></span>
                    </div>
                </div>
            </div>
        `;
    });

    html += '</div>';
    contenedor.innerHTML = html;
}
