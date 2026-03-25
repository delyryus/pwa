/**
 * Función mejorada para renderizar el formulario de auditoría
 * Inserta esta función en auditoria.js reemplazando renderizarFormularioAuditoria()
 */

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

    let html = `
        <!-- HEADER CON INFORMACIÓN DE LA INSPECCIÓN -->
        <div class="card mb-4 border-0 bg-light">
            <div class="card-body">
                <div class="row g-4">
                    <div class="col-md-6">
                        <div>
                            <small class="text-muted d-block">HABITACIÓN</small>
                            <h5 class="mb-0">
                                <i class="fas fa-door-open text-primary"></i> 
                                ${aud.habitacion_numero}
                            </h5>
                            <small class="text-muted">${aud.habitacion_tipo}</small>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div>
                            <small class="text-muted d-block">RESPONSABLE</small>
                            <h5 class="mb-0">
                                <i class="fas fa-user text-info"></i> 
                                ${aud.responsable_nombre}
                            </h5>
                            <small class="text-muted">${new Date(aud.fecha_inspeccion).toLocaleDateString('es-ES')}</small>
                        </div>
                    </div>
                </div>
                
                <div class="row g-4 mt-2">
                    <div class="col-md-4">
                        <div class="text-center">
                            <small class="text-muted d-block"><i class="fas fa-chart-line"></i> Puntaje Original</small>
                            <h3 class="mb-0" style="color: #0066cc;">
                                <strong>${parseFloat(aud.puntaje_original).toFixed(2)}</strong>
                            </h3>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="text-center">
                            <small class="text-muted d-block"><i class="fas fa-pencil-alt"></i> Puntaje Auditado</small>
                            <h3 class="mb-0" style="color: #f39c12;">
                                ${aud.puntaje_auditado ? '<strong>' + parseFloat(aud.puntaje_auditado).toFixed(2) + '</strong>' : '<span class="text-muted">-</span>'}
                            </h3>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="text-center">
                            <small class="text-muted d-block"><i class="fas fa-info-circle"></i> Estado</small>
                            <span class="badge bg-${aud.estado_auditoria === 'completada' ? 'success' : (aud.estado_auditoria === 'pendiente' ? 'warning' : 'danger')} p-2" style="font-size: 12px;">
                                <i class="fas fa-${aud.estado_auditoria === 'completada' ? 'check-circle' : (aud.estado_auditoria === 'pendiente' ? 'hourglass-half' : 'times-circle')}"></i>
                                ${aud.estado_auditoria.toUpperCase()}
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ITEMS DE AUDITORÍA -->
        <div class="mb-4">
            <h6 class="mb-3">
                <i class="fas fa-clipboard-list"></i> <strong>Items de Auditoría</strong> <span class="badge bg-secondary">${aud.items ? aud.items.length : 0}</span>
            </h6>
            <div id="itemsAuditoria" class="audit-items-container">
    `;

    if (aud.items && aud.items.length > 0) {
        aud.items.forEach((item, idx) => {
            const estadoClass = item.estado_validacion === 'corroborado' ? 'corroborado' : 
                               item.estado_validacion === 'corregido' ? 'corregido' : 'pendiente';
            
            const estadoBadgeColor = item.estado_validacion === 'corroborado' ? 'success' :
                                    item.estado_validacion === 'corregido' ? 'danger' : 'secondary';
            
            const iconoEstado = item.estado_validacion === 'corroborado' ? 'check-circle' :
                               item.estado_validacion === 'corregido' ? 'exclamation-circle' : 'question-circle';
            
            html += `
                <div class="card mb-3 audit-item-card ${estadoClass}">
                    <div class="card-header" style="background: ${
                        item.estado_validacion === 'corroborado' ? '#d4edda' :
                        item.estado_validacion === 'corregido' ? '#f8d7da' : '#f8f9fa'
                    }">
                        <div class="row align-items-center g-2">
                            <div class="col-auto">
                                <span class="badge bg-${estadoBadgeColor}">
                                    <i class="fas fa-${iconoEstado}"></i>
                                    ${item.estado_validacion ? item.estado_validacion.charAt(0).toUpperCase() + item.estado_validacion.slice(1) : 'PENDIENTE'}
                                </span>
                            </div>
                            <div class="col">
                                <h6 class="mb-0">
                                    <strong>Item ${idx + 1}:</strong> ${item.item_nombre || 'Sin nombre'}
                                </h6>
                                <small class="text-muted">${item.item_descripcion || ''}</small>
                            </div>
                        </div>
                    </div>
                    
                    <div class="card-body">
                        <!-- COMPARATIVA DE PUNTAJES -->
                        <div class="row mb-3 g-2">
                            <div class="col-md-6">
                                <div class="p-3" style="background: #e3f2fd; border-radius: 8px; text-align: center; border-left: 4px solid #0066cc;">
                                    <small class="text-muted d-block mb-1">
                                        <i class="fas fa-check"></i> Puntaje Original
                                    </small>
                                    <h4 class="mb-0" style="color: #0066cc;">
                                        <strong>${item.puntaje_original !== null ? parseFloat(item.puntaje_original).toFixed(2) : (aud.puntaje_original_inspeccion || '100')}</strong>
                                    </h4>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="p-3" style="background: #fff3cd; border-radius: 8px; text-align: center; border-left: 4px solid #f39c12;">
                                    <small class="text-muted d-block mb-1">
                                        <i class="fas fa-edit"></i> Puntaje Auditado
                                    </small>
                                    <h4 class="mb-0" style="color: #f39c12;">
                                        <strong>${item.puntaje_auditado ? parseFloat(item.puntaje_auditado).toFixed(2) : '-'}</strong>
                                    </h4>
                                </div>
                            </div>
                        </div>

                        ${aud.estado_auditoria === 'pendiente' ? `
                            <!-- OPCIONES DE VALIDACIÓN -->
                            <div class="mb-3">
                                <label class="form-label mb-2">
                                    <i class="fas fa-check-double"></i> <strong>Validar Item</strong>
                                </label>
                                <div class="btn-group w-100" role="group">
                                    <input type="radio" class="btn-check" name="estado-item-${item.id}" id="corroborado-${item.id}" value="corroborado" data-item-id="${item.id}" onchange="mostrarCorreccion(${item.id})">
                                    <label class="btn btn-outline-success fw-bold" for="corroborado-${item.id}">
                                        <i class="fas fa-thumbs-up"></i> Corroborado
                                    </label>

                                    <input type="radio" class="btn-check" name="estado-item-${item.id}" id="corregido-${item.id}" value="corregido" data-item-id="${item.id}" onchange="mostrarCorreccion(${item.id})">
                                    <label class="btn btn-outline-danger fw-bold" for="corregido-${item.id}">
                                        <i class="fas fa-wrench"></i> Corregido
                                    </label>
                                </div>
                            </div>

                            <!-- SECCIÓN DE CORRECCIÓN (OCULTA INICIALMENTE) -->
                            <div id="correccion-${item.id}" class="correccion-section" style="display:none; background: #f8f9fa; padding: 15px; border-radius: 8px; border-left: 4px solid #dc3545;">
                                <h6 class="mb-3">
                                    <i class="fas fa-tools"></i> <strong>Detalles de la Corrección</strong>
                                </h6>
                                <div class="mb-3">
                                    <label class="form-label fw-bold">Nuevo Puntaje</label>
                                    <div class="input-group">
                                        <input type="number" class="form-control" id="puntaje-${item.id}" step="0.1" min="0" max="100" placeholder="0.00">
                                        <span class="input-group-text">/100</span>
                                    </div>
                                </div>
                                
                                <div class="mb-0">
                                    <label class="form-label fw-bold">Comentario del Auditor</label>
                                    <textarea class="form-control" id="comentario-${item.id}" rows="2" placeholder="¿Qué se corrigió y por qué?"></textarea>
                                    <small class="text-muted d-block mt-1">Sé específico para mejorar la calidad</small>
                                </div>
                            </div>
                        ` : ''}

                        ${item.comentario_auditor ? `
                            <div class="alert alert-info mb-0 mt-2">
                                <i class="fas fa-comment"></i>
                                <strong>Comentario del Auditor:</strong><br>
                                <small>${item.comentario_auditor}</small>
                            </div>
                        ` : ''}
                    </div>
                </div>
            `;
        });
    } else {
        html += '<p class="text-muted text-center py-4"><i class="fas fa-inbox"></i> Sin items</p>';
    }

    html += `
            </div>
        </div>

        <!-- FOTOS -->
        <div class="mb-4">
            <h6 class="mb-3">
                <i class="fas fa-images"></i> <strong>Fotos de Auditoría</strong> <span class="badge bg-secondary">${aud.fotos ? aud.fotos.length : 0}</span>
            </h6>
            <div class="foto-gallery">
    `;

    if (aud.fotos && aud.fotos.length > 0) {
        aud.fotos.forEach(foto => {
            html += `
                <div class="foto-item">
                    <img src="${foto.ruta_foto}" alt="Foto auditoría">
                    <span class="badge bg-primary position-absolute top-0 start-0 m-2">
                        <i class="fas fa-camera"></i> ${foto.tipo_foto}
                    </span>
                </div>
            `;
        });
    } else {
        html += '<p class="text-muted text-center py-4"><i class="fas fa-image"></i> Sin fotos</p>';
    }

    html += `
            </div>
        </div>

        <!-- OBSERVACIONES GENERALES -->
        ${aud.estado_auditoria === 'pendiente' ? `
            <div class="mb-4">
                <div class="card border-0 bg-light">
                    <div class="card-body">
                        <label class="form-label fw-bold">
                            <i class="fas fa-pen-fancy"></i> Observaciones Generales
                        </label>
                        <textarea class="form-control" id="observaciones-generales" rows="3" placeholder="Observaciones finales de la auditoría..."></textarea>
                    </div>
                </div>
            </div>
        ` : ''}

        <!-- HISTORIAL -->
        <div class="mb-4">
            <h6 class="mb-3">
                <i class="fas fa-history"></i> <strong>Historial de Cambios</strong>
            </h6>
            <div class="timeline" id="historialAuditoria">
    `;

    if (aud.historial && aud.historial.length > 0) {
        aud.historial.forEach(h => {
            const fecha = new Date(h.creado_en).toLocaleString('es-ES');
            html += `
                <div class="timeline-item">
                    <div class="timeline-marker">
                        <i class="fas fa-circle"></i>
                    </div>
                    <div class="timeline-content">
                        <small class="text-muted"><i class="fas fa-clock"></i> ${fecha}</small><br>
                        <strong>${h.accion}</strong>
                        ${h.detalles ? '<br><small>' + h.detalles + '</small>' : ''}
                    </div>
                </div>
            `;
        });
    } else {
        html += '<p class="text-muted"><i class="fas fa-inbox"></i> Sin cambios registrados</p>';
    }

    html += `
            </div>
        </div>
    `;

    // Botones de acción
    if (aud.estado_auditoria === 'pendiente') {
        html += `
            <div class="mt-4 d-flex gap-2">
                <button class="btn btn-lg btn-primary flex-grow-1" onclick="guardarAuditoria(${aud.id})">
                    <i class="fas fa-save"></i> Guardar y Completar
                </button>
                <button class="btn btn-lg btn-secondary" data-bs-dismiss="modal">
                    <i class="fas fa-times"></i> Cancelar
                </button>
            </div>
        `;
    } else {
        html += `
            <div class="mt-4">
                <button class="btn btn-lg btn-secondary w-100" data-bs-dismiss="modal">
                    <i class="fas fa-check"></i> Cerrar
                </button>
            </div>
        `;
    }

    modalBody.innerHTML = html;
}
