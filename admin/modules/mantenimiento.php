<?php
/**
 * modules/mantenimiento.php - Gestión de Códigos de Mantenimiento
 */

require_once __DIR__ . '/../../includes/Auth.php';
require_once __DIR__ . '/../../includes/Database.php';

$auth = Auth::getInstance();
if (!$auth->isAuthenticated() || (!$auth->isAdmin() && !$auth->isSupervisor())) {
    echo '<div class="admin-card"><div class="admin-card-body"><p>Acceso denegado</p></div></div>';
    exit;
}

$db = Database::getInstance();

// Obtener hoteles para el select
$hoteles = $db->fetchAll("SELECT * FROM hoteles WHERE activo = 1 ORDER BY nombre");
?>

<div class="admin-card">
    <div class="admin-card-header">
        <h3><i class="fas fa-wrench"></i> Códigos de Mantenimiento</h3>
        <button class="admin-btn admin-btn-primary" onclick="openCodigoModal()">
            <i class="fas fa-plus"></i> Nuevo Código
        </button>
    </div>
    <div class="admin-card-body" style="padding: 0;">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>Código</th>
                    <th>Descripción</th>
                    <th>Categoría</th>
					<th>Tiempo Estimado</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody id="codigosTableBody">
                <tr>
                    <td colspan="6" style="text-align: center; padding: 40px; color: #666;">
                        <i class="fas fa-spinner fa-spin"></i> Cargando...
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Código -->
<div class="admin-modal-overlay" id="codigoModal">
    <div class="admin-modal">
        <div class="admin-modal-header">
            <h3 id="codigoModalTitle">Nuevo Código</h3>
            <button class="admin-modal-close" onclick="closeModal('codigoModal')">&times;</button>
        </div>
        <div class="admin-modal-body">
            <input type="hidden" id="codigoId" value="0">
            
            <div class="admin-form-row">
                <div class="admin-form-group">
                    <label>Código *</label>
                    <input type="text" id="codigoCodigo" maxlength="20" placeholder="Ej: PLUMB, ELECT" required>
                    <small>Código corto identificador (máx 20 caracteres)</small>
                </div>
                <div class="admin-form-group">
                    <label>Categoría</label>
                    <select id="codigoCategoria">
                        <option value="general">General</option>
                        <option value="instalaciones">Instalaciones</option>
                        <option value="habitacion">Habitación</option>
                        <option value="bano">Baño</option>
                        <option value="electricidad">Electricidad</option>
                        <option value="climatizacion">Climatización</option>
                        <option value="plomeria">Plomería</option>
                        <option value="estructura">Estructura</option>
                        <option value="electronicos">Electrónicos</option>
                        <option value="seguridad">Seguridad</option>
                        <option value="housekeeping">Housekeeping</option>
                        <option value="otros">Otros</option>
                    </select>
                </div>
            </div>
            
            <div class="admin-form-group">
                <label>Descripción *</label>
                <textarea id="codigoDescripcion" rows="3" placeholder="Descripción detallada del código" required></textarea>
            </div>
            <div class="admin-form-group">
                <label>Tiempo estimado *</label>
                <textarea id="codigoTiempo" rows="1" placeholder="tiempo estimado" required></textarea>
            </div>
            <div class="admin-form-group">
                <label>Hotel</label>
                <select id="codigoHotelId">
                    <option value="">— Todos los hoteles —</option>
                    <?php foreach ($hoteles as $h): ?>
                    <option value="<?php echo $h['id']; ?>"><?php echo htmlspecialchars($h['nombre']); ?></option>
                    <?php endforeach; ?>
                </select>
                <small>Dejar vacío para que aplique a todos los hoteles</small>
            </div>
            
            <div class="admin-form-group">
                <label><input type="checkbox" id="codigoActivo" checked> Código activo</label>
            </div>
        </div>
        <div class="admin-modal-footer">
            <button class="admin-btn admin-btn-secondary" onclick="closeModal('codigoModal')">Cancelar</button>
            <button class="admin-btn admin-btn-primary" onclick="saveCodigo()">
                <i class="fas fa-save"></i> Guardar
            </button>
        </div>
    </div>
</div>

<script>
// Cache de códigos
window._codigosCache = [];

// Cargar códigos al iniciar
loadCodigos();

function loadCodigos() {
    fetch('../api/admin/codigos_mant.php')
        .then(r => r.json())
        .then(data => {
            const tbody = document.getElementById('codigosTableBody');
            
            if (!data.success || !Array.isArray(data.codigos) || data.codigos.length === 0) {
                window._codigosCache = [];
                tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;padding:60px;color:#666;"><i class="fas fa-tools" style="font-size:36px;opacity:0.3;margin-bottom:12px;display:block;"></i>No hay códigos configurados</td></tr>';
                return;
            }
            
            window._codigosCache = data.codigos;
            let html = '';
            
            data.codigos.forEach(c => {
                html += '<tr>';
                html += '<td><code style="background:#e9ecef;padding:4px 8px;border-radius:4px;font-weight:600;">' + escapeHtml(c.codigo) + '</code></td>';
                html += '<td>' + escapeHtml(c.descripcion) + '</td>';
                html += '<td><span class="admin-badge admin-badge-info">' + escapeHtml(c.categoria || 'general') + '</span></td>';
                html += '<td>' + escapeHtml(c.tiempo_estimado ) + '</td>';
                html += '<td><span class="admin-badge ' + (c.activo == 1 ? 'admin-badge-success' : 'admin-badge-danger') + '">' + (c.activo == 1 ? 'Activo' : 'Inactivo') + '</span></td>';
                html += '<td style="white-space:nowrap;">';
                html += '<button class="admin-btn admin-btn-secondary admin-btn-sm" onclick="editCodigo(' + c.id + ')"><i class="fas fa-edit"></i></button> ';
                html += '<button class="admin-btn admin-btn-danger admin-btn-sm" onclick="deleteCodigo(' + c.id + ')"><i class="fas fa-trash"></i></button>';
                html += '</td></tr>';
            });
            
            tbody.innerHTML = html;
        })
        .catch(err => {
            document.getElementById('codigosTableBody').innerHTML = '<tr><td colspan="6" style="text-align:center;padding:40px;color:#e74c3c;"><i class="fas fa-exclamation-triangle"></i> Error al cargar</td></tr>';
        });
}

function openCodigoModal() {
    document.getElementById('codigoModalTitle').textContent = 'Nuevo Código';
    document.getElementById('codigoId').value = 0;
    document.getElementById('codigoCodigo').value = '';
    document.getElementById('codigoDescripcion').value = '';
    document.getElementById('codigoCategoria').value = 'general';
    document.getElementById('codigoTiempo').value = '30';
    document.getElementById('codigoActivo').checked = true;
    openModal('codigoModal');
}

function editCodigo(id) {
    const c = window._codigosCache.find(x => parseInt(x.id) === parseInt(id));
    if (!c) { showToast('Código no encontrado', 'error'); return; }
    
    document.getElementById('codigoModalTitle').textContent = 'Editar Código';
    document.getElementById('codigoId').value = c.id;
    document.getElementById('codigoCodigo').value = c.codigo;
    document.getElementById('codigoDescripcion').value = c.descripcion;
    document.getElementById('codigoCategoria').value = c.categoria || 'general';
    document.getElementById('codigoTiempo').value = c.tiempo_estimado || '30' ;
    document.getElementById('codigoActivo').checked = c.activo == 1;
    openModal('codigoModal');
}

function saveCodigo() {
    const id = parseInt(document.getElementById('codigoId').value);
    const data = {
        codigo: document.getElementById('codigoCodigo').value.trim().toUpperCase(),
        descripcion: document.getElementById('codigoDescripcion').value.trim(),
        categoria: document.getElementById('codigoCategoria').value,
		tiempo_estimado: document.getElementById('codigoTiempo').value,
       // hotel_id: document.getElementById('codigoHotelId').value || null,
        activo: document.getElementById('codigoActivo').checked ? 1 : 0
    };
    
    if (!data.codigo || !data.descripcion) {
        showToast('Complete los campos requeridos', 'error');
        return;
    }
    
    if (id > 0) {
        data.id = id;
        data._method = 'PUT';
    }
    
    fetch('../api/admin/codigos_mant.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify(data)
    })
    .then(r => r.json())
    .then(result => {
        if (result.success) {
            showToast('Código guardado', 'success');
            closeModal('codigoModal');
            loadCodigos();
        } else {
            showToast(result.error || 'Error', 'error');
        }
    });
}

function deleteCodigo(id) {
    if (!confirm('¿Eliminar este código?')) return;
    
    fetch('../api/admin/codigos_mant.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: '_method=DELETE&id=' + id
    })
    .then(r => r.json())
    .then(result => {
        if (result.success) {
            showToast('Código eliminado', 'success');
            loadCodigos();
        } else {
            showToast(result.error || 'Error', 'error');
        }
    });
}

function initMantenimientoModule() {
    loadCodigos();
}
</script>