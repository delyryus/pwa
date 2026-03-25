<?php
/**
 * modules/configuracion.php - Configuración General del Sistema
 */

require_once __DIR__ . '/../../includes/Auth.php';
require_once __DIR__ . '/../../includes/Database.php';

$auth = Auth::getInstance();
if (!$auth->isAuthenticated() || !$auth->isAdmin()) {
    echo '<div class="admin-card"><div class="admin-card-body"><p>Acceso denegado</p></div></div>';
    exit;
}

$db = Database::getInstance();

// Obtener configuraciones
$sistemaNombre = $db->fetchColumn("SELECT valor FROM configuracion WHERE clave = 'sistema_nombre'") ?: 'Aureo';
$sistemaVersion = $db->fetchColumn("SELECT valor FROM configuracion WHERE clave = 'sistema_version'") ?: '2.0.0';
$itemsPorPagina = $db->fetchColumn("SELECT valor FROM configuracion WHERE clave = 'items_por_pagina'") ?: '20';
$sessionTimeout = $db->fetchColumn("SELECT valor FROM configuracion WHERE clave = 'session_timeout'") ?: '3600';
$turnoAmInicio = $db->fetchColumn("SELECT valor FROM configuracion WHERE clave = 'turno_am_inicio'") ?: '06:00';
$turnoAmFin = $db->fetchColumn("SELECT valor FROM configuracion WHERE clave = 'turno_am_fin'") ?: '14:00';
$turnoPmInicio = $db->fetchColumn("SELECT valor FROM configuracion WHERE clave = 'turno_pm_inicio'") ?: '14:00';
$turnoPmFin = $db->fetchColumn("SELECT valor FROM configuracion WHERE clave = 'turno_pm_fin'") ?: '22:00';
$turnoNocheInicio = $db->fetchColumn("SELECT valor FROM configuracion WHERE clave = 'turno_noche_inicio'") ?: '22:00';
$turnoNocheFin = $db->fetchColumn("SELECT valor FROM configuracion WHERE clave = 'turno_noche_fin'") ?: '06:00';
$horarioCheckout = $db->fetchColumn("SELECT valor FROM configuracion WHERE clave = 'horario_checkout'") ?: '14:00';
$horaInicioLimpiezaCheckout = $db->fetchColumn("SELECT valor FROM configuracion WHERE clave = 'hora_inicio_limpieza_checkout'") ?: '14:00';
$logEnabled = $db->fetchColumn("SELECT valor FROM configuracion WHERE clave = 'log_enabled'") == '1';
$debugMode = $db->fetchColumn("SELECT valor FROM configuracion WHERE clave = 'debug_mode'") == '1';
?>

<div class="admin-card">
    <div class="admin-card-header">
        <h3><i class="fas fa-sliders-h"></i> Configuración General del Sistema</h3>
    </div>
    <div class="admin-card-body">
        <form id="configForm">
            
            <!-- Información del Sistema -->
            <div style="background: #f8f9fa; padding: 20px; border-radius: 10px; margin-bottom: 24px;">
                <h4 style="margin: 0 0 16px; color: #2c3e50; font-size: 16px;">
                    <i class="fas fa-info-circle"></i> Información del Sistema
                </h4>
                <div class="admin-form-row">
                    <div class="admin-form-group">
                        <label>Nombre del Sistema</label>
                        <input type="text" name="sistema_nombre" value="<?php echo htmlspecialchars($sistemaNombre); ?>">
                    </div>
                    <div class="admin-form-group">
                        <label>Versión</label>
                        <input type="text" name="sistema_version" value="<?php echo htmlspecialchars($sistemaVersion); ?>" readonly style="background: #e9ecef;">
                    </div>
                </div>
            </div>
            
            <!-- Configuración de Sesión -->
            <div style="background: #f8f9fa; padding: 20px; border-radius: 10px; margin-bottom: 24px;">
                <h4 style="margin: 0 0 16px; color: #2c3e50; font-size: 16px;">
                    <i class="fas fa-clock"></i> Configuración de Sesión
                </h4>
                <div class="admin-form-row">
                    <div class="admin-form-group">
                        <label>Timeout de Sesión (segundos)</label>
                        <input type="number" name="session_timeout" value="<?php echo htmlspecialchars($sessionTimeout); ?>">
                        <small>Tiempo de inactividad antes de cerrar sesión automáticamente</small>
                    </div>
                    <div class="admin-form-group">
                        <label>Items por Página</label>
                        <input type="number" name="items_por_pagina" value="<?php echo htmlspecialchars($itemsPorPagina); ?>">
                        <small>Cantidad de registros a mostrar en listados</small>
                    </div>
                </div>
            </div>
            
            <!-- Configuración de Turnos -->
            <div style="background: #f8f9fa; padding: 20px; border-radius: 10px; margin-bottom: 24px;">
                <h4 style="margin: 0 0 16px; color: #2c3e50; font-size: 16px;">
                    <i class="fas fa-business-time"></i> Configuración de Turnos
                </h4>
                <div class="admin-form-row">
                    <div class="admin-form-group">
                        <label>Turno AM - Inicio</label>
                        <input type="time" name="turno_am_inicio" value="<?php echo htmlspecialchars($turnoAmInicio); ?>">
                    </div>
                    <div class="admin-form-group">
                        <label>Turno AM - Fin</label>
                        <input type="time" name="turno_am_fin" value="<?php echo htmlspecialchars($turnoAmFin); ?>">
                    </div>
                </div>
                <div class="admin-form-row">
                    <div class="admin-form-group">
                        <label>Turno PM - Inicio</label>
                        <input type="time" name="turno_pm_inicio" value="<?php echo htmlspecialchars($turnoPmInicio); ?>">
                    </div>
                    <div class="admin-form-group">
                        <label>Turno PM - Fin</label>
                        <input type="time" name="turno_pm_fin" value="<?php echo htmlspecialchars($turnoPmFin); ?>">
                    </div>
                </div>
                <div class="admin-form-row">
                    <div class="admin-form-group">
                        <label>Turno NOCHE - Inicio</label>
                        <input type="time" name="turno_noche_inicio" value="<?php echo htmlspecialchars($turnoNocheInicio); ?>">
                    </div>
                    <div class="admin-form-group">
                        <label>Turno NOCHE - Fin</label>
                        <input type="time" name="turno_noche_fin" value="<?php echo htmlspecialchars($turnoNocheFin); ?>">
                    </div>
                </div>
            </div>
            
            <!-- Configuración de Checkout -->
            <div style="background: #f8f9fa; padding: 20px; border-radius: 10px; margin-bottom: 24px; border-left: 4px solid #17a2b8;">
                <h4 style="margin: 0 0 16px; color: #2c3e50; font-size: 16px;">
                    <i class="fas fa-door-open"></i> Configuración de Checkout
                </h4>
                <div class="admin-form-row">
                    <div class="admin-form-group">
                        <label>⏰ Horario de Checkout (referencia)</label>
                        <input type="time" name="horario_checkout" value="<?php echo htmlspecialchars($horarioCheckout); ?>">
                        <small>Hora en la que los huéspedes deben dejar la habitación</small>
                    </div>
                    <div class="admin-form-group">
                        <label>📋 Hora de Inicio Limpieza Checkout</label>
                        <input type="time" name="hora_inicio_limpieza_checkout" value="<?php echo htmlspecialchars($horaInicioLimpiezaCheckout); ?>">
                        <small>Hora a partir de la cual se asignan tareas de checkout</small>
                    </div>
                </div>
            </div>
            
            <!-- Opciones de Desarrollo -->
            <div style="background: #fff3cd; padding: 20px; border-radius: 10px; margin-bottom: 24px; border: 1px solid #ffc107;">
                <h4 style="margin: 0 0 16px; color: #856404; font-size: 16px;">
                    <i class="fas fa-code"></i> Opciones de Desarrollo
                </h4>
                <div class="admin-form-row">
                    <div class="admin-form-group">
                        <label>
                            <input type="checkbox" name="log_enabled" <?php echo $logEnabled ? 'checked' : ''; ?>>
                            Habilitar Logs del Sistema
                        </label>
                        <small>Registra acciones y eventos en la base de datos</small>
                    </div>
                    <div class="admin-form-group">
                        <label>
                            <input type="checkbox" name="debug_mode" <?php echo $debugMode ? 'checked' : ''; ?>>
                            Modo Debug
                        </label>
                        <small style="color: #856404;">⚠️ Solo activar en desarrollo</small>
                    </div>
                </div>
            </div>
            
            <div style="display: flex; gap: 12px;">
                <button type="button" class="admin-btn admin-btn-primary" onclick="saveConfig()">
                    <i class="fas fa-save"></i> Guardar Configuración
                </button>
                <button type="button" class="admin-btn admin-btn-secondary" onclick="loadModule('configuracion')">
                    <i class="fas fa-undo"></i> Restaurar
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Info Card -->
<div class="admin-card" style="background: linear-gradient(135deg, #e3f2fd, #bbdefb); border: none;">
    <div class="admin-card-body">
        <div style="display: flex; align-items: center; gap: 16px;">
            <div style="width: 50px; height: 50px; background: white; border-radius: 50%; display: flex; align-items: center; justify-content: center;">
                <i class="fas fa-lightbulb" style="font-size: 24px; color: #1976d2;"></i>
            </div>
            <div>
                <strong style="color: #1565c0;">Consejo</strong>
                <p style="margin: 4px 0 0; color: #1976d2; font-size: 14px;">
                    Los cambios en la configuración se aplican inmediatamente. El timeout de sesión 
                    afectará a los usuarios en su próximo inicio de sesión.
                </p>
            </div>
        </div>
    </div>
</div>

<script>
function saveConfig() {
    const form = document.getElementById('configForm');
    const data = {
        sistema_nombre: form.sistema_nombre.value,
        session_timeout: form.session_timeout.value,
        items_por_pagina: form.items_por_pagina.value,
        turno_am_inicio: form.turno_am_inicio.value,
        turno_am_fin: form.turno_am_fin.value,
        turno_pm_inicio: form.turno_pm_inicio.value,
        turno_pm_fin: form.turno_pm_fin.value,
        turno_noche_inicio: form.turno_noche_inicio.value,
        turno_noche_fin: form.turno_noche_fin.value,
        horario_checkout: form.horario_checkout.value,
        hora_inicio_limpieza_checkout: form.hora_inicio_limpieza_checkout.value,
        log_enabled: form.log_enabled.checked ? '1' : '0',
        debug_mode: form.debug_mode.checked ? '1' : '0'
    };
    
    fetch('../api/admin/config.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify(data)
    })
    .then(r => r.json())
    .then(result => {
        if (result.success) {
            showToast('Configuración guardada correctamente', 'success');
        } else {
            showToast(result.error || 'Error al guardar', 'error');
        }
    })
    .catch(() => showToast('Error de conexión', 'error'));
}
</script>