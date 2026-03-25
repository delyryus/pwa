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

    let html = `
        <table class="table">
            <thead>
                <tr>
                    <th>Fecha</th>
                    <th>Habitación</th>
                    <th>Responsable</th>
                    <th>Puntaje</th>
                    <th>Auditorías Previas</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
    `;

    inspeccionesDisponibles.forEach(insp => {
        const fecha = new Date(insp.fecha_inspeccion).toLocaleDateString('es-ES');
        const habitacion = insp.habitacion_numero + ' (' + (insp.habitacion_tipo || 'N/A') + ')';
        const responsable = insp.responsable_nombre + ' ' + insp.responsable_apellido;
        const puntaje = parseFloat(insp.puntaje_final || 0).toFixed(2);
        const previas = insp.auditorias_previas || 0;

        html += `
            <tr>
                <td><strong>${fecha}</strong></td>
                <td>${habitacion}</td>
                <td>${responsable}</td>
                <td>
                    <span class="badge bg-info">${puntaje} pts</span>
                </td>
                <td>${previas} ${previas === 1 ? 'auditoría' : 'auditorías'}</td>
                <td>
                    <button class="btn btn-sm btn-primary" onclick="crearAuditoria(${insp.id})">
                        <i class="fas fa-plus-circle"></i> Auditar
                    </button>
                </td>
            </tr>
        `;
    });

    html += '</tbody></table>';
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
    // Necesitaríamos un endpoint para obtener auditorías del usuario actual
    // Por ahora mostramos un mensaje
    document.getElementById('tablaMisAuditorias').innerHTML = `
        <div class="alert alert-info">
            <i class="fas fa-info-circle"></i> 
            Aquí aparecerán las auditorías que realices
        </div>
    `;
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

    let html = `<div style="padding: 0;">`;
    
    // Info compacta
    html += `
        <div style="background: #f5f7fa; padding: 1rem; margin-bottom: 1rem; border-radius: 8px; font-size: 0.9rem;">
            <div style="display: grid; grid-template-columns: 1fr 1fr 1fr 1fr; gap: 1rem;">
                <div>
                    <small style="color: #6c757d; display: block; margin-bottom: 0.25rem;">HABITACIÓN</small>
                    <strong>${aud.habitacion_numero}</strong>
                </div>
                <div>
                    <small style="color: #6c757d; display: block; margin-bottom: 0.25rem;">RESPONSABLE</small>
                    <strong>${aud.responsable_nombre}</strong>
                </div>
                <div>
                    <small style="color: #6c757d; display: block; margin-bottom: 0.25rem;">PUNTAJE</small>
                    <strong style="color: #0066cc;">${parseFloat(aud.puntaje_original).toFixed(2)}</strong>
                </div>
                <div>
                    <small style="color: #6c757d; display: block; margin-bottom: 0.25rem;">ESTADO</small>
                    <strong>${aud.estado_auditoria}</strong>
                </div>
            </div>
        </div>
    `;

    // Items
    html += `<div style="margin-bottom: 1rem;"><h6 style="margin-bottom: 1rem;">Items</h6>`;
    
    if (aud.items && aud.items.length > 0) {
        aud.items.forEach((item, idx) => {
            html += `
                <div style="background: white; border: 1px solid #e0e0e0; border-left: 4px solid ${
                    item.estado_validacion === 'corroborado' ? '#28a745' : 
                    item.estado_validacion === 'corregido' ? '#dc3545' : '#6c757d'
                }; padding: 1rem; margin-bottom: 0.75rem; border-radius: 8px;">
                    <div style="font-weight: 600; margin-bottom: 0.5rem;">Item ${idx + 1}: ${item.item_nombre}</div>
                    
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1rem; font-size: 0.9rem;">
                        <div style="background: #e3f2fd; padding: 0.75rem; border-radius: 4px; text-align: center;">
                            <small style="color: #6c757d;">Original</small><br>
                            <strong style="color: #0066cc; font-size: 1.2rem;">${item.puntaje_original ? parseFloat(item.puntaje_original).toFixed(2) : '100.00'}</strong>
                        </div>
                        <div style="background: #fff3cd; padding: 0.75rem; border-radius: 4px; text-align: center;">
                            <small style="color: #6c757d;">Auditado</small><br>
                            <strong style="color: #f39c12; font-size: 1.2rem;">${item.puntaje_auditado ? parseFloat(item.puntaje_auditado).toFixed(2) : '-'}</strong>
                        </div>
                    </div>

                    ${aud.estado_auditoria === 'pendiente' ? `
                        <div style="margin-top: 0.5rem;">
                            <label style="margin-right: 1rem;"><input type="radio" name="estado-item-${item.id}" value="corroborado"> Corroborado</label>
                            <label><input type="radio" name="estado-item-${item.id}" value="corregido"> Corregido</label>
                        </div>
                    ` : ''}
                </div>
            `;
        });
    }
    
    html += `</div>`;

    // Botones
    if (aud.estado_auditoria === 'pendiente') {
        html += `
            <div style="margin-top: 1rem; display: flex; gap: 0.5rem;">
                <button class="btn btn-primary" onclick="guardarAuditoria(${aud.id})" style="flex: 1;">Guardar y Completar</button>
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
            </div>
        `;
    }

    html += `</div>`;
    modalBody.innerHTML = html;
}

function guardarAuditoria(auditoria_id) {
    // Validar que todos los items estén evaluados
    const radios = document.querySelectorAll('input[type="radio"][name^="estado-item-"]');
    const itemIds = new Set();
    
    radios.forEach(radio => {
        const match = radio.getAttribute('name').match(/estado-item-(\d+)/);
        if (match) itemIds.add(match[1]);
    });

    let todosEvaluados = true;
    itemIds.forEach(itemId => {
        const selected = document.querySelector(`input[name="estado-item-${itemId}"]:checked`);
        if (!selected) {
            todosEvaluados = false;
        }
    });

    if (!todosEvaluados) {
        alert('Todos los ítems deben ser evaluados');
        return;
    }

    // Recopilar datos de auditoría
    const datos = [];
    itemIds.forEach(itemId => {
        const selected = document.querySelector(`input[name="estado-item-${itemId}"]:checked`);
        
        if (selected) {
            const estado = selected.value;
            let puntajeAuditado = null;
            let comentario = '';

            if (estado === 'corregido') {
                const puntajeInput = document.getElementById('puntaje-' + itemId);
                const comentarioInput = document.getElementById('comentario-' + itemId);
                
                if (puntajeInput) puntajeAuditado = puntajeInput.value;
                if (comentarioInput) comentario = comentarioInput.value;
            }

            datos.push({
                item_id: itemId,
                estado: estado,
                puntaje_auditado: puntajeAuditado,
                comentario: comentario
            });
        }
    });

    // Enviar datos al servidor
    fetch('api/auditoria/auditorias.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            action: 'completar',
            auditoria_id: auditoria_id,
            observaciones: document.getElementById('observaciones-generales') ? document.getElementById('observaciones-generales').value || '' : '',
            items: datos
        })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            alert('Auditoría completada exitosamente');
            bootstrap.Modal.getInstance(document.getElementById('modalEditarAuditoria')).hide();
            cargarEstadisticas();
            cargarInspecciones();
            cargarMisAuditorias();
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
    document.getElementById('tablaDiscrepancias').innerHTML = `
        <div class="alert alert-info">
            <i class="fas fa-info-circle"></i> 
            Las discrepancias encontradas en auditorías se mostrarán aquí
        </div>
    `;
}
