<?php
/**
 * modules/problemas_calidad.php - Gestión de Problemas de Calidad
 * Administración de categorías y problemas mostrados en inspecciones
 */

require_once __DIR__ . '/../../includes/Auth.php';
require_once __DIR__ . '/../../includes/Database.php';

$auth = Auth::getInstance();
if (!$auth->isAuthenticated() || (!$auth->isAdmin() && !$auth->isSupervisor())) {
    echo '<div class="admin-card"><div class="admin-card-body"><p>Acceso denegado</p></div></div>';
    exit;
}

$db = Database::getInstance();
?>

<div class="admin-card">
    <div class="admin-card-header">
        <h3><i class="fas fa-exclamation-circle"></i> Gestión de Problemas de Calidad</h3>
        <button class="admin-btn admin-btn-primary" onclick="openProblemaModal()">
            <i class="fas fa-plus"></i> Nuevo Problema
        </button>
    </div>
    <div class="admin-card-body" style="padding: 0;">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>Código</th>
                    <th>Descripción</th>
                    <th>Categoría</th>
                    <th>Severidad</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody id="problemasTableBody">
                <tr>
                    <td colspan="6" style="text-align: center; padding: 40px; color: #666;">
                        <i class="fas fa-spinner fa-spin"></i> Cargando...
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Problema -->
<div class="admin-modal-overlay" id="problemaModal">
    <div class="admin-modal">
        <div class="admin-modal-header">
            <h3 id="problemaModalTitle">Nuevo Problema</h3>
            <button class="admin-modal-close" onclick="closeModal('problemaModal')">&times;</button>
        </div>
        <div class="admin-modal-body">
            <input type="hidden" id="problemaId" value="0">
            
            <div class="admin-form-row">
                <div class="admin-form-group">
                    <label>Código *</label>
                    <input type="text" id="problemaCodigo" required placeholder="Ej: P001">
                    <small>Identificador único del problema</small>
                </div>
                <div class="admin-form-group">
                    <label>Categoría *</label>
                    <select id="problemaCategoria" required>
                        <option value="">Seleccionar categoría...</option>
                    </select>
                    <small>Seleccionar o crear nueva categoría</small>
                </div>
            </div>
            
            <div class="admin-form-group">
                <label>Descripción *</label>
                <textarea id="problemaDescripcion" required placeholder="Describe el problema..." style="min-height: 100px; resize: vertical;"></textarea>
            </div>
            
            <div class="admin-form-row">
                <div class="admin-form-group">
                    <label>Severidad *</label>
                    <select id="problemaSeveridad" required>
                        <option value="baja">Baja</option>
                        <option value="media" selected>Media</option>
                        <option value="alta">Alta</option>
                        <option value="critica">Crítica</option>
                    </select>
                </div>
                <div class="admin-form-group">
                    <label><input type="checkbox" id="problemaActivo" checked> Problema activo</label>
                </div>
            </div>
        </div>
        <div class="admin-modal-footer">
            <button class="admin-btn admin-btn-secondary" onclick="closeModal('problemaModal')">Cancelar</button>
            <button class="admin-btn admin-btn-primary" onclick="saveProblema()">
                <i class="fas fa-save"></i> Guardar
            </button>
        </div>
    </div>
</div>

<script>
// Cache de problemas
window._problemasCache = [];
window._categoriasCache = [];

// Cargar problemas al iniciar
loadProblemas();

function loadProblemas() {
    fetch('../api/admin/problemas_calidad.php')
        .then(r => r.json())
        .then(data => {
            const tbody = document.getElementById('problemasTableBody');
            
            if (!data.success || !Array.isArray(data.problemas) || data.problemas.length === 0) {
                window._problemasCache = [];
                window._categoriasCache = [];
                tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;padding:60px;color:#666;"><i class="fas fa-exclamation-circle" style="font-size:36px;opacity:0.3;margin-bottom:12px;display:block;"></i>No hay problemas de calidad configurados</td></tr>';
                return;
            }
            
            window._problemasCache = data.problemas;
            
            // Extraer categorías únicas
            const categoriasSet = new Set();
            data.problemas.forEach(p => {
                if (p.categoria) categoriasSet.add(p.categoria);
            });
            window._categoriasCache = Array.from(categoriasSet).sort();
            
            // Actualizar select de categorías
            const categoriasSelect = document.getElementById('problemaCategoria');
            categoriasSelect.innerHTML = '<option value="">Seleccionar categoría...</option>';
            window._categoriasCache.forEach(cat => {
                const option = document.createElement('option');
                option.value = cat;
                option.textContent = cat;
                categoriasSelect.appendChild(option);
            });
            
            // Generar tabla
            let html = '';
            data.problemas.forEach(p => {
                const severidadClass = 'severidad-' + p.severidad.toLowerCase();
                html += '<tr>';
                html += '<td><code style="background:#e9ecef;padding:4px 8px;border-radius:4px;font-weight:600;">' + escapeHtml(p.codigo) + '</code></td>';
                html += '<td>' + escapeHtml(p.descripcion) + '</td>';
                html += '<td><span class="admin-badge admin-badge-info">' + escapeHtml(p.categoria || 'N/A') + '</span></td>';
                html += '<td><span class="admin-badge ' + severidadClass + '">' + escapeHtml(p.severidad) + '</span></td>';
                html += '<td><span class="admin-badge ' + (p.activo == 1 ? 'admin-badge-success' : 'admin-badge-danger') + '">' + (p.activo == 1 ? 'Activo' : 'Inactivo') + '</span></td>';
                html += '<td style="white-space:nowrap;">';
                html += '<button class="admin-btn admin-btn-secondary admin-btn-sm" onclick="editProblema(' + p.id + ')"><i class="fas fa-edit"></i></button> ';
                html += '<button class="admin-btn admin-btn-danger admin-btn-sm" onclick="deleteProblema(' + p.id + ')"><i class="fas fa-trash"></i></button>';
                html += '</td></tr>';
            });
            
            tbody.innerHTML = html;
        })
        .catch(err => {
            console.error('Error:', err);
            document.getElementById('problemasTableBody').innerHTML = '<tr><td colspan="6" style="text-align:center;padding:40px;color:#e74c3c;"><i class="fas fa-exclamation-triangle"></i> Error al cargar</td></tr>';
        });
}

function openProblemaModal() {
    document.getElementById('problemaModalTitle').textContent = 'Nuevo Problema';
    document.getElementById('problemaId').value = 0;
    document.getElementById('problemaCodigo').value = '';
    document.getElementById('problemaDescripcion').value = '';
    document.getElementById('problemaSeveridad').value = 'media';
    document.getElementById('problemaActivo').checked = true;
    
    // Inicializar select de categorías
    const categoriasSelect = document.getElementById('problemaCategoria');
    categoriasSelect.innerHTML = '<option value="">Seleccionar categoría...</option>';
    window._categoriasCache.forEach(cat => {
        const option = document.createElement('option');
        option.value = cat;
        option.textContent = cat;
        categoriasSelect.appendChild(option);
    });
    categoriasSelect.value = '';
    
    openModal('problemaModal');
}

function editProblema(id) {
    const p = window._problemasCache.find(x => parseInt(x.id) === parseInt(id));
    if (!p) { showToast('Problema no encontrado', 'error'); return; }
    
    document.getElementById('problemaModalTitle').textContent = 'Editar Problema';
    document.getElementById('problemaId').value = p.id;
    document.getElementById('problemaCodigo').value = p.codigo;
    document.getElementById('problemaCategoria').value = p.categoria || '';
    document.getElementById('problemaDescripcion').value = p.descripcion;
    document.getElementById('problemaActivo').checked = p.activo == 1;
    
    // Asegurar que severidad se asigne correctamente
    setTimeout(() => {
        const severidadValue = (p.severidad || 'media').toLowerCase();
        document.getElementById('problemaSeveridad').value = severidadValue;
    }, 0);
    
    openModal('problemaModal');
}

function saveProblema() {
    const id = parseInt(document.getElementById('problemaId').value);
    const data = {
        codigo: document.getElementById('problemaCodigo').value.trim().toUpperCase(),
        categoria: document.getElementById('problemaCategoria').value.trim(),
        descripcion: document.getElementById('problemaDescripcion').value.trim(),
        severidad: document.getElementById('problemaSeveridad').value,
        activo: document.getElementById('problemaActivo').checked ? 1 : 0
    };
    
    if (!data.codigo || !data.categoria || !data.descripcion) {
        showToast('Complete los campos requeridos', 'error');
        return;
    }
    
    // Validar código único (excepto al editar el mismo)
    if (id === 0) {
        const codigoExiste = window._problemasCache.some(p => p.codigo === data.codigo);
        if (codigoExiste) {
            showToast('El código ya existe', 'error');
            return;
        }
    }
    
    if (id > 0) {
        data.id = id;
    }
    
    fetch('../api/admin/problemas_calidad.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify(data)
    })
    .then(r => r.json())
    .then(result => {
        if (result.success) {
            showToast('Problema guardado correctamente', 'success');
            closeModal('problemaModal');
            loadProblemas();
        } else {
            showToast(result.error || 'Error al guardar', 'error');
        }
    })
    .catch(err => {
        console.error('Error:', err);
        showToast('Error de conexión', 'error');
    });
}

function deleteProblema(id, codigo) {
    const p = window._problemasCache.find(x => parseInt(x.id) === parseInt(id));
    const cod = p ? p.codigo : codigo;
    
    if (!confirm('¿Eliminar el problema "' + cod + '"? Esta acción no se puede deshacer.')) return;

    fetch('../api/admin/problemas_calidad.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: '_method=DELETE&id=' + encodeURIComponent(id)
    })
    .then(r => r.json())
    .then(result => {
        if (result.success) {
            showToast('Problema eliminado', 'success');
            loadProblemas();
        } else {
            showToast(result.error || 'Error al eliminar', 'error');
        }
    })
    .catch(() => showToast('Error de conexión', 'error'));
}
</script>
