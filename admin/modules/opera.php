<?php
/**
 * modules/opera.php - Gestión de Conexiones OPERA PMS
 */

require_once __DIR__ . '/../../includes/Auth.php';
require_once __DIR__ . '/../../includes/Database.php';

$auth = Auth::getInstance();
if (!$auth->isAuthenticated() || !$auth->isAdmin()) {
    echo '<div class="admin-card"><div class="admin-card-body"><p>Acceso denegado</p></div></div>';
    exit;
}

$db = Database::getInstance();

// Obtener datos
$hoteles = $db->fetchAll("SELECT * FROM hoteles WHERE activo = 1 ORDER BY nombre");
$canales = $db->fetchAll(
    "SELECT c.*, h.nombre as hotel_nombre 
     FROM canales_opera c 
     INNER JOIN hoteles h ON c.hotel_id = h.id 
     ORDER BY h.nombre, c.nombre_canal"
);
?>

<div class="admin-card" >
    <div class="admin-card-header">
        <h3><i class="fas fa-plug"></i> Conexiones OPERA PMS</h3>
        <button class="admin-btn admin-btn-primary" onclick="openCanalModal()">
            <i class="fas fa-plus"></i> Nueva Conexión
        </button>
    </div>
    <div class="admin-card-body" style="padding: 0;">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>Hotel</th>
                    <th>Canal</th>
                    <th>Protocolo</th>
                    <th>Endpoint</th>
                    <th>Hotel Code</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($canales)): ?>
                <tr>
                    <td colspan="7" style="text-align: center; padding: 60px; color: #666;">
                        <i class="fas fa-plug" style="font-size: 36px; opacity: 0.3; margin-bottom: 12px; display: block;"></i>
                        No hay conexiones OPERA configuradas
                    </td>
                </tr>
                <?php else: ?>
                <?php foreach ($canales as $canal): ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars($canal['hotel_nombre']); ?></strong></td>
                    <td><?php echo htmlspecialchars($canal['nombre_canal']); ?></td>
                    <td>
                        <span style="padding: 4px 8px; border-radius: 3px; font-weight: bold; font-size: 11px; 
                            <?php echo ($canal['tipo_protocolo'] ?? 'OWS') === 'HTNG' ? 'background: #d4edda; color: #155724;' : 'background: #cfe2ff; color: #084298;'; ?>">
                            <?php echo htmlspecialchars($canal['tipo_protocolo'] ?? 'OWS'); ?>
                        </span>
                    </td>
                    <td style="font-size: 11px; max-width: 250px; overflow: hidden; text-overflow: ellipsis;">
                        <?php echo htmlspecialchars($canal['endpoint']); ?>
                    </td>
                    <td><code><?php echo htmlspecialchars($canal['hotel_code']); ?></code></td>
                    <td>
                        <span class="admin-badge <?php echo $canal['activo'] ? 'admin-badge-success' : 'admin-badge-danger'; ?>">
                            <?php echo $canal['activo'] ? 'Activo' : 'Inactivo'; ?>
                        </span>
                    </td>
                    <td style="white-space: nowrap;">
                        <button class="admin-btn admin-btn-warning admin-btn-sm" onclick="testConnection(<?php echo $canal['id']; ?>)" title="Probar conexión">
                            <i class="fas fa-vial"></i>
                        </button>
                        <button class="admin-btn admin-btn-secondary admin-btn-sm" onclick='editCanal(<?php echo json_encode($canal); ?>)' title="Editar">
                            <i class="fas fa-edit"></i>
                        </button>
                        <button class="admin-btn admin-btn-danger admin-btn-sm" onclick="deleteCanal(<?php echo $canal['id']; ?>)" title="Eliminar">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Canal OPERA -->
<div class="admin-modal-overlay" id="canalModal">
    <div class="admin-modal admin-modal-lg">
        <div class="admin-modal-header">
            <h3 id="canalModalTitle">Nueva Conexión OPERA</h3>
            <button class="admin-modal-close" onclick="closeModal('canalModal')">&times;</button>
        </div>
        <div class="admin-modal-body">
            <input type="hidden" id="canalId" value="0">
            
            <!-- SELECTOR DE PROTOCOLO (NUEVO) -->
            <div class="admin-form-group" style="padding: 15px; background: #f0f8ff; border-radius: 5px; border-left: 4px solid #007bff; margin-bottom: 20px;">
                <label style="display: block; margin-bottom: 10px; font-weight: 600;">
                    <i class="fas fa-plug"></i> Tipo de Protocolo
                </label>
                <div style="display: flex; gap: 20px;">
                    <label style="flex: 1; cursor: pointer;">
                        <input type="radio" name="canalTipo" value="OWS" checked onchange="updateProtocolUI()">
                        <strong>OWS</strong>
                        <div style="font-size: 12px; color: #666; margin-top: 4px;">
                            Oracle Web Services (Recomendado)
                        </div>
                    </label>
                    <label style="flex: 1; cursor: pointer;">
                        <input type="radio" name="canalTipo" value="HTNG" onchange="updateProtocolUI()">
                        <strong>HTNG</strong>
                        <div style="font-size: 12px; color: #666; margin-top: 4px;">
                            Hotel Technology Next Generation
                        </div>
                    </label>
                </div>
            </div>

            <!-- CONFIG COMÚN -->
            <div class="admin-form-row">
                <div class="admin-form-group">
                    <label>Hotel *</label>
                    <select id="canalHotelId" required>
                        <option value="">Seleccione un hotel</option>
                        <?php foreach ($hoteles as $h): ?>
                        <option value="<?php echo $h['id']; ?>"><?php echo htmlspecialchars($h['nombre']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="admin-form-group">
                    <label>Nombre del Canal</label>
                    <input type="text" id="canalNombre" value="OWS Principal">
                </div>
            </div>

            <div class="admin-form-group">
                <label>Endpoint *</label>
                <input type="text" id="canalEndpoint" placeholder="http://servidor/OWS_WS_51/HouseKeeping.asmx">
                <small style="color: #666; display: block; margin-top: 4px;">
                    <span id="endpointHelp">Ej: http://servidor:8080/OWS_WS_51/HouseKeeping.asmx</span>
                </small>
            </div>

            <div class="admin-form-row">
                <div class="admin-form-group">
                    <label>Usuario OPERA *</label>
                    <input type="text" id="canalUsername">
                </div>
                <div class="admin-form-group">
                    <label>Contraseña *</label>
                    <input type="password" id="canalPassword">
                </div>
                <div class="admin-form-group">
                    <label>Dominio *</label>
                    <input type="text" id="canalDomain">
                </div>
            </div>

            <div class="admin-form-row">
                <div class="admin-form-group">
                    <label>Chain Code *</label>
                    <input type="text" id="canalChainCode" placeholder="CHAIN01">
                </div>
                <div class="admin-form-group">
                    <label>Hotel Code *</label>
                    <input type="text" id="canalHotelCode" placeholder="HOTEL01">
                </div>
                <div class="admin-form-group">
                    <label>Entity ID</label>
                    <input type="text" id="canalEntityId" placeholder="(Opcional)">
                </div>
            </div>

            <div class="admin-form-row">
                <div class="admin-form-group">
                    <label>Terminal ID</label>
                    <input type="text" id="canalTerminalId" value="CHAWEB">
                </div>
                <div class="admin-form-group">
                    <label>Timeout (segundos)</label>
                    <input type="number" id="canalTimeout" value="30" min="10" max="120">
                </div>
            </div>

            <!-- CONFIG ESPECÍFICA OWS -->
            <div id="owsConfig" style="display: block; padding: 15px; background: #f9f9f9; border-radius: 5px; margin-bottom: 15px;">
                <h4 style="margin-top: 0;"><i class="fas fa-info-circle"></i> Configuración OWS</h4>
                <p style="margin: 0; color: #666; font-size: 13px;">
                    Usa autenticación OGHeader (Domain/User/Password). La configuración SOAP es automática.
                </p>
                <div class="admin-form-group" style="margin-top: 12px;">
                    <label>SoapAction Base</label>
                    <input type="text" id="canalSoapActionBase" 
                           value="http://webservices.micros.com/ows/5.1/HouseKeeping.wsdl#" 
                           readonly 
                           style="background: #f0f0f0;">
                    <small style="color: #999;">Auto-configurado para OWS</small>
                </div>
            </div>

            <!-- CONFIG ESPECÍFICA HTNG -->
            <div id="htngConfig" style="display: none; padding: 15px; background: #fff8f0; border-radius: 5px; border-left: 4px solid #ff9800; margin-bottom: 15px;">
                <h4 style="margin-top: 0; color: #ff9800;"><i class="fas fa-info-circle"></i> Configuración HTNG</h4>
                <p style="margin: 0; color: #666; font-size: 13px;">
                    Especifica el namespace y action base para HTNG. Estos valores pueden variar según tu versión de Opera. (Valores por defecto aplicados)
                </p>
                <div class="admin-form-group" style="margin-top: 12px;">
                    <label>HTNG Namespace *</label>
                    <input type="text" id="canalHtngNamespace" 
                           placeholder="http://htng.org/PWS/2008B/SingleGuestItinerary/Reservation/Types"
                           value="http://htng.org/PWS/2008B/SingleGuestItinerary/Reservation/Types">
                    <small style="color: #666;">Namespace WSDL del servidor HTNG</small>
                </div>
                <div class="admin-form-group">
                    <label>HTNG SoapAction Base</label>
                    <input type="text" id="canalHtngSoapAction" 
                           placeholder="http://htng.org/PWS/2008B/SingleGuestItinerary#"
                           value="http://htng.org/PWS/2008B/SingleGuestItinerary#">
                    <small style="color: #666;">Action base (termina con #)</small>
                </div>
            </div>

            <div class="admin-form-group">
                <label><input type="checkbox" id="canalActivo" checked> Canal activo</label>
            </div>

            <div id="testResult"></div>
        </div>
        <div class="admin-modal-footer">
            <button class="admin-btn admin-btn-warning" onclick="testConnectionFromModal()">
                <i class="fas fa-vial"></i> Probar Conexión
            </button>
            <button class="admin-btn admin-btn-secondary" onclick="closeModal('canalModal')">Cancelar</button>
            <button class="admin-btn admin-btn-primary" onclick="saveCanal()">
                <i class="fas fa-save"></i> Guardar
            </button>
        </div>
    </div>
</div>

<script>
function openCanalModal() {
    document.getElementById('canalModalTitle').textContent = 'Nueva Conexión OPERA';
    document.getElementById('canalId').value = 0;
    document.getElementById('canalHotelId').value = '';
    document.getElementById('canalNombre').value = 'OWS Principal';
    document.getElementById('canalEndpoint').value = '';
    document.getElementById('canalUsername').value = '';
    document.getElementById('canalPassword').value = '';
    document.getElementById('canalDomain').value = '';
    document.getElementById('canalChainCode').value = '';
    document.getElementById('canalHotelCode').value = '';
    document.getElementById('canalEntityId').value = '';
    document.getElementById('canalTerminalId').value = 'CHAWEB';
    document.getElementById('canalTimeout').value = 30;
    document.getElementById('canalActivo').checked = true;
    document.getElementById('testResult').innerHTML = '';
    document.querySelector('input[name="canalTipo"][value="OWS"]').checked = true;
    updateProtocolUI();
    openModal('canalModal');
}

function updateProtocolUI() {
    const selectedProtocol = document.querySelector('input[name="canalTipo"]:checked').value;
    const owsConfig = document.getElementById('owsConfig');
    const htngConfig = document.getElementById('htngConfig');
    
    if (selectedProtocol === 'OWS') {
        owsConfig.style.display = 'block';
        htngConfig.style.display = 'none';
    } else {
        owsConfig.style.display = 'none';
        htngConfig.style.display = 'block';
    }
}

function editCanal(canal) {
    document.getElementById('canalModalTitle').textContent = 'Editar Conexión OPERA';
    document.getElementById('canalId').value = canal.id;
    document.getElementById('canalHotelId').value = canal.hotel_id;
    document.getElementById('canalNombre').value = canal.nombre_canal;
    document.getElementById('canalEndpoint').value = canal.endpoint;
    document.getElementById('canalUsername').value = canal.username;
    document.getElementById('canalPassword').value = canal.password;
    document.getElementById('canalDomain').value = canal.domain;
    document.getElementById('canalChainCode').value = canal.chain_code;
    document.getElementById('canalHotelCode').value = canal.hotel_code;
    document.getElementById('canalEntityId').value = canal.entity_id || '';
    document.getElementById('canalTerminalId').value = canal.terminal_id || 'CHAWEB';
    document.getElementById('canalTimeout').value = canal.soap_timeout || 30;
    document.getElementById('canalActivo').checked = canal.activo == 1;
    document.getElementById('testResult').innerHTML = '';
    
    // Cargar tipo de protocolo
    const protocolType = canal.tipo_protocolo || 'OWS';
    document.querySelector('input[name="canalTipo"][value="' + protocolType + '"]').checked = true;
    
    // Cargar campos HTNG si corresponde
    if (protocolType === 'HTNG') {
        document.getElementById('canalHtngNamespace').value = canal.htng_namespace || '';
        document.getElementById('canalHtngSoapAction').value = canal.htng_soap_action || '';
    } else {
        document.getElementById('canalHtngNamespace').value = '';
        document.getElementById('canalHtngSoapAction').value = '';
    }
    
    updateProtocolUI();
    openModal('canalModal');
}

function saveCanal() {
    const protocolType = document.querySelector('input[name="canalTipo"]:checked').value;
    
    const data = {
        id: document.getElementById('canalId').value,
        hotel_id: document.getElementById('canalHotelId').value,
        nombre_canal: document.getElementById('canalNombre').value.trim(),
        endpoint: document.getElementById('canalEndpoint').value.trim(),
        username: document.getElementById('canalUsername').value.trim(),
        password: document.getElementById('canalPassword').value,
        domain: document.getElementById('canalDomain').value.trim(),
        chain_code: document.getElementById('canalChainCode').value.trim().toUpperCase(),
        hotel_code: document.getElementById('canalHotelCode').value.trim().toUpperCase(),
        entity_id: document.getElementById('canalEntityId').value.trim(),
        terminal_id: document.getElementById('canalTerminalId').value.trim(),
        soap_timeout: document.getElementById('canalTimeout').value,
        activo: document.getElementById('canalActivo').checked ? 1 : 0,
        tipo_protocolo: protocolType
    };
    
    // Validación de campos comunes
    if (!data.hotel_id || !data.endpoint || !data.username || !data.password || !data.domain || !data.chain_code || !data.hotel_code) {
        showToast('Complete los campos requeridos', 'error');
        return;
    }
    
    // Campos específicos de HTNG
    if (protocolType === 'HTNG') {
        data.htng_namespace = document.getElementById('canalHtngNamespace').value.trim();
        data.htng_soap_action = document.getElementById('canalHtngSoapAction').value.trim();
        
        if (!data.htng_namespace || !data.htng_soap_action) {
            showToast('Complete los campos HTNG requeridos', 'error');
            return;
        }
    }
    
    fetch('../api/admin/canales.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify(data)
    })
    .then(r => r.json())
    .then(result => {
        if (result.success) {
            showToast('Conexión guardada', 'success');
            setTimeout(() => loadModule('opera'), 1000);
        } else {
            showToast(result.error || 'Error', 'error');
        }
    });
}

function deleteCanal(id) {
    if (!confirm('¿Eliminar esta conexión OPERA?')) return;
    
    fetch('../api/admin/canales.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: '_method=DELETE&id=' + id
    })
    .then(r => r.json())
    .then(result => {
        if (result.success) {
            showToast('Conexión eliminada', 'success');
            setTimeout(() => loadModule('opera'), 1000);
        } else {
            showToast(result.error || 'Error', 'error');
        }
    });
}

function testConnection(id) {
    showToast('Probando conexión...', 'warning');
    
    fetch('../api/admin/test_opera.php?canal_id=' + id)
        .then(r => r.json())
        .then(result => {
            if (result.success) {
                showToast('✓ Conexión exitosa - ' + result.rooms + ' habitaciones', 'success');
            } else {
                showToast('✗ Error: ' + (result.error || 'Desconocido'), 'error');
            }
        })
        .catch(() => showToast('Error de conexión', 'error'));
}

function testConnectionFromModal() {
    const testDiv = document.getElementById('testResult');
    testDiv.innerHTML = '<div class="test-result" style="background:#fff3cd;color:#856404;"><i class="fas fa-spinner fa-spin"></i> Probando conexión...</div>';
    
    const protocolType = document.querySelector('input[name="canalTipo"]:checked').value;
    
    const data = {
        endpoint: document.getElementById('canalEndpoint').value,
        username: document.getElementById('canalUsername').value,
        password: document.getElementById('canalPassword').value,
        domain: document.getElementById('canalDomain').value,
        chain_code: document.getElementById('canalChainCode').value,
        hotel_code: document.getElementById('canalHotelCode').value,
        entity_id: document.getElementById('canalEntityId').value,
        terminal_id: document.getElementById('canalTerminalId').value,
        tipo_protocolo: protocolType
    };
    
    // Agregar campos HTNG si es necesario
    if (protocolType === 'HTNG') {
        data.htng_namespace = document.getElementById('canalHtngNamespace').value;
        data.htng_soap_action = document.getElementById('canalHtngSoapAction').value;
    }
    
    fetch('../api/admin/test_opera.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify(data)
    })
    .then(r => r.json())
    .then(result => {
        if (result.success) {
            const countText = result.count ? result.count + ' ' + (result.countLabel || 'elementos') + ' encontrados' : 'Conexión exitosa';
            testDiv.innerHTML = '<div class="test-result success"><i class="fas fa-check-circle"></i> Conexión exitosa - ' + countText + '</div>';
        } else {
            testDiv.innerHTML = '<div class="test-result error"><i class="fas fa-times-circle"></i> Error: ' + (result.error || 'Desconocido') + '</div>';
        }
    })
    .catch(err => {
        testDiv.innerHTML = '<div class="test-result error"><i class="fas fa-times-circle"></i> Error de conexión al servidor</div>';
    });
}
</script>