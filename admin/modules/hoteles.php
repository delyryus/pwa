<?php
/**
 * modules/hoteles.php - Gestión de Hoteles
 */

require_once __DIR__ . '/../../includes/Auth.php';
require_once __DIR__ . '/../../includes/Database.php';

$auth = Auth::getInstance();
if (!$auth->isAuthenticated() || !$auth->isAdmin()) {
    echo '<div class="admin-card"><div class="admin-card-body"><p>Acceso denegado</p></div></div>';
    exit;
}

$db = Database::getInstance();

// Obtener hoteles con sus canales
$hoteles = $db->fetchAll("SELECT * FROM hoteles ORDER BY nombre");
$canales = $db->fetchAll("SELECT * FROM canales_opera ORDER BY hotel_id, nombre_canal");
?>

<div class="admin-card">
    <div class="admin-card-header">
        <h3><i class="fas fa-hotel"></i> Gestión de Hoteles</h3>
        <button class="admin-btn admin-btn-primary" onclick="openHotelModal()">
            <i class="fas fa-plus"></i> Nuevo Hotel
        </button>
    </div>
    <div class="admin-card-body">
        <?php if (empty($hoteles)): ?>
        <div style="text-align: center; padding: 60px; color: #666;">
            <i class="fas fa-building" style="font-size: 48px; opacity: 0.3; margin-bottom: 16px;"></i>
            <p>No hay hoteles configurados</p>
            <button class="admin-btn admin-btn-primary" onclick="openHotelModal()" style="margin-top: 16px;">
                <i class="fas fa-plus"></i> Agregar Hotel
            </button>
        </div>
        <?php else: ?>
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(400px, 1fr)); gap: 20px;">
            <?php foreach ($hoteles as $hotel): ?>
            <div class="hotel-card">
                <h4>
                    <i class="fas fa-building"></i>
                    <?php echo htmlspecialchars($hotel['nombre']); ?>
                    <span class="admin-badge <?php echo $hotel['activo'] ? 'admin-badge-success' : 'admin-badge-danger'; ?>">
                        <?php echo $hotel['activo'] ? 'Activo' : 'Inactivo'; ?>
                    </span>
                </h4>
                <div class="hotel-info">
                    <div><strong>Código:</strong> <?php echo htmlspecialchars($hotel['codigo']); ?></div>
                    <div><strong>Teléfono:</strong> <?php echo htmlspecialchars($hotel['telefono'] ?: '-'); ?></div>
                    <div><strong>Email:</strong> <?php echo htmlspecialchars($hotel['email'] ?: '-'); ?></div>
                </div>
                
                <?php 
                $hotelCanales = array_filter($canales, function($c) use ($hotel) { return $c['hotel_id'] == $hotel['id']; });
                if (!empty($hotelCanales)):
                ?>
                <div style="margin-top: 12px;">
                    <strong style="font-size: 12px; color: #666;">CONEXIONES OPERA:</strong>
                    <?php foreach ($hotelCanales as $canal): ?>
                    <div class="canal-item">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <span>
                                <i class="fas fa-plug"></i> 
                                <?php echo htmlspecialchars($canal['nombre_canal']); ?>
                            </span>
                            <span class="admin-badge <?php echo $canal['activo'] ? 'admin-badge-success' : 'admin-badge-danger'; ?>" style="font-size: 10px;">
                                <?php echo $canal['activo'] ? 'Activo' : 'Inactivo'; ?>
                            </span>
                        </div>
                        <div class="endpoint"><?php echo htmlspecialchars($canal['endpoint']); ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                
                <div style="margin-top: 16px; display: flex; gap: 10px;">
                    <button class="admin-btn admin-btn-secondary admin-btn-sm" onclick='editHotel(<?php echo json_encode($hotel); ?>)'>
                        <i class="fas fa-edit"></i> Editar
                    </button>
                    <button class="admin-btn admin-btn-primary admin-btn-sm" onclick="loadModule('opera')">
                        <i class="fas fa-plug"></i> Configurar OPERA
                    </button>
                    <button class="admin-btn admin-btn-danger admin-btn-sm" onclick="deleteHotel(<?php echo $hotel['id']; ?>, '<?php echo htmlspecialchars($hotel['nombre']); ?>')">
                        <i class="fas fa-trash"></i>
                    </button>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal Hotel -->
<div class="admin-modal-overlay" id="hotelModal">
    <div class="admin-modal">
        <div class="admin-modal-header">
            <h3 id="hotelModalTitle">Nuevo Hotel</h3>
            <button class="admin-modal-close" onclick="closeModal('hotelModal')">&times;</button>
        </div>
        <div class="admin-modal-body">
            <input type="hidden" id="hotelId" value="0">
            
            <div class="admin-form-row">
                <div class="admin-form-group">
                    <label>Código *</label>
                    <input type="text" id="hotelCodigo" placeholder="Ej: MZTRS" required>
                </div>
                <div class="admin-form-group">
                    <label>Nombre *</label>
                    <input type="text" id="hotelNombre" placeholder="Nombre del hotel" required>
                </div>
            </div>
            
            <div class="admin-form-group">
                <label>Dirección</label>
                <textarea id="hotelDireccion" rows="2"></textarea>
            </div>
            
            <div class="admin-form-row">
                <div class="admin-form-group">
                    <label>Teléfono</label>
                    <input type="text" id="hotelTelefono">
                </div>
                <div class="admin-form-group">
                    <label>Email</label>
                    <input type="email" id="hotelEmail">
                </div>
            </div>
            
            <div class="admin-form-group">
                <label><input type="checkbox" id="hotelActivo" checked> Hotel activo</label>
            </div>
        </div>
        <div class="admin-modal-footer">
            <button class="admin-btn admin-btn-secondary" onclick="closeModal('hotelModal')">Cancelar</button>
            <button class="admin-btn admin-btn-primary" onclick="saveHotel()">
                <i class="fas fa-save"></i> Guardar
            </button>
        </div>
    </div>
</div>

<script>
function openHotelModal() {
    document.getElementById('hotelModalTitle').textContent = 'Nuevo Hotel';
    document.getElementById('hotelId').value = 0;
    document.getElementById('hotelCodigo').value = '';
    document.getElementById('hotelNombre').value = '';
    document.getElementById('hotelDireccion').value = '';
    document.getElementById('hotelTelefono').value = '';
    document.getElementById('hotelEmail').value = '';
    document.getElementById('hotelActivo').checked = true;
    openModal('hotelModal');
}

function editHotel(hotel) {
    document.getElementById('hotelModalTitle').textContent = 'Editar Hotel';
    document.getElementById('hotelId').value = hotel.id;
    document.getElementById('hotelCodigo').value = hotel.codigo;
    document.getElementById('hotelNombre').value = hotel.nombre;
    document.getElementById('hotelDireccion').value = hotel.direccion || '';
    document.getElementById('hotelTelefono').value = hotel.telefono || '';
    document.getElementById('hotelEmail').value = hotel.email || '';
    document.getElementById('hotelActivo').checked = hotel.activo == 1;
    openModal('hotelModal');
}

function saveHotel() {
    const data = {
        id: document.getElementById('hotelId').value,
        codigo: document.getElementById('hotelCodigo').value.trim(),
        nombre: document.getElementById('hotelNombre').value.trim(),
        direccion: document.getElementById('hotelDireccion').value.trim(),
        telefono: document.getElementById('hotelTelefono').value.trim(),
        email: document.getElementById('hotelEmail').value.trim(),
        activo: document.getElementById('hotelActivo').checked ? 1 : 0
    };
    
    if (!data.codigo || !data.nombre) {
        showToast('Complete los campos requeridos', 'error');
        return;
    }
    
    fetch('../api/admin/hoteles.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify(data)
    })
    .then(r => r.json())
    .then(result => {
        if (result.success) {
            showToast('Hotel guardado', 'success');
            setTimeout(() => loadModule('hoteles'), 1000);
        } else {
            showToast(result.error || 'Error', 'error');
        }
    });
}

function deleteHotel(id, nombre) {
    if (!confirm('¿Eliminar el hotel "' + nombre + '"? Esto también eliminará sus conexiones OPERA.')) return;
    
    fetch('../api/admin/hoteles.php?id=' + id, { method: 'DELETE' })
        .then(r => r.json())
        .then(result => {
            if (result.success) {
                showToast('Hotel eliminado', 'success');
                setTimeout(() => loadModule('hoteles'), 1000);
            } else {
                showToast(result.error || 'Error', 'error');
            }
        });
}
</script>