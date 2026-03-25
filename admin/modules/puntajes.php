<?php
/**
 * admin/modules/puntajes.php - Sistema de Puntajes
 * Dos secciones independientes:
 * - Izquierda: Códigos de habitación → Puntos
 * - Derecha: Tipos de limpieza → Puntos
 * 
 * Fórmula final: Puntos código + Puntos tipo limpieza
 */

require_once __DIR__ . '/../../includes/Auth.php';
require_once __DIR__ . '/../../includes/Database.php';

$auth = Auth::getInstance();
if (!$auth->isAuthenticated() || !$auth->isAdmin()) {
    echo '<div class="admin-card"><div class="admin-card-body"><p>Acceso denegado</p></div></div>';
    exit;
}

$db = Database::getInstance();
$hotelId = 1;
$mensaje = '';
$tipoMensaje = '';

// ======================================
// INICIALIZA TABLAS SI NO EXISTEN
// ======================================
try {
    // Verificar si las tablas existen
    $tableCheck = $db->fetchOne(
        "SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'puntajes_codigo_habitacion'",
        ['hk_hotel6']
    );
    
    if (!$tableCheck) {
        // Drop old table if exists
        @$db->query('DROP TABLE IF EXISTS habitacion_puntajes');
        
        // Create puntajes_codigo_habitacion
        $db->query('
            CREATE TABLE puntajes_codigo_habitacion (
                id INT PRIMARY KEY AUTO_INCREMENT,
                hotel_id INT NOT NULL,
                codigo_habitacion VARCHAR(50) NOT NULL,
                puntaje INT NOT NULL DEFAULT 0,
                activo TINYINT NOT NULL DEFAULT 1,
                fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                fecha_actualizacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY unique_codigo (hotel_id, codigo_habitacion),
                INDEX idx_hotel (hotel_id),
                INDEX idx_codigo (codigo_habitacion)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
        
        // Create puntajes_tipo_limpieza
        $db->query('
            CREATE TABLE puntajes_tipo_limpieza (
                id INT PRIMARY KEY AUTO_INCREMENT,
                hotel_id INT NOT NULL,
                tipo_limpieza ENUM("normal", "salida", "profunda", "express") NOT NULL,
                puntaje INT NOT NULL DEFAULT 0,
                activo TINYINT NOT NULL DEFAULT 1,
                fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                fecha_actualizacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY unique_tipo (hotel_id, tipo_limpieza),
                INDEX idx_hotel (hotel_id),
                INDEX idx_tipo (tipo_limpieza)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
        
        // Insert sample codigos
        $codigos_muestra = [
            [1, '101', 8], [1, '102', 8], [1, '201', 10], [1, '202', 10], [1, '203', 10],
            [1, '301', 12], [1, '302', 12], [1, '303', 12], [1, 'SUITE1', 20], [1, 'SUITE2', 20], [1, 'DUPLEX', 15]
        ];
        
        foreach ($codigos_muestra as $codigo) {
            try {
                $db->query('INSERT INTO puntajes_codigo_habitacion (hotel_id, codigo_habitacion, puntaje) VALUES (?, ?, ?)', $codigo);
            } catch (Exception $e) {
                // Ignorar duplicados
            }
        }
        
        // Insert sample tipos
        $tipos_muestra = [
            [1, 'normal', 3], [1, 'salida', 5], [1, 'profunda', 8], [1, 'express', 1]
        ];
        
        foreach ($tipos_muestra as $tipo) {
            try {
                $db->query('INSERT INTO puntajes_tipo_limpieza (hotel_id, tipo_limpieza, puntaje) VALUES (?, ?, ?)', $tipo);
            } catch (Exception $e) {
                // Ignorar duplicados
            }
        }
        
        $mensaje = 'Sistema de puntajes inicializado correctamente.';
        $tipoMensaje = 'success';
    }
} catch (Exception $e) {
    // Tablas ya deben existir, continuar normalmente
}

// ======================================
// PROCESA FORMULARIOS
// ======================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // Crear/Editar código habitación
    if ($action === 'crear_codigo') {
        $codigo = strtoupper(trim($_POST['codigo_habitacion'] ?? ''));
        $puntaje = intval($_POST['puntaje_codigo'] ?? 0);
        
        if (!$codigo || $puntaje <= 0) {
            $mensaje = 'Código y puntaje inválidos.';
            $tipoMensaje = 'error';
        } else {
            try {
                $existing = $db->fetchOne(
                    "SELECT id FROM puntajes_codigo_habitacion WHERE hotel_id = ? AND codigo_habitacion = ?",
                    [$hotelId, $codigo]
                );
                
                if ($existing) {
                    $db->execute(
                        "UPDATE puntajes_codigo_habitacion SET puntaje = ? WHERE hotel_id = ? AND codigo_habitacion = ?",
                        [$puntaje, $hotelId, $codigo]
                    );
                    $mensaje = "Código $codigo actualizado a $puntaje puntos.";
                } else {
                    $db->execute(
                        "INSERT INTO puntajes_codigo_habitacion (hotel_id, codigo_habitacion, puntaje, activo) VALUES (?, ?, ?, 1)",
                        [$hotelId, $codigo, $puntaje]
                    );
                    $mensaje = "Código $codigo creado con $puntaje puntos.";
                }
                $tipoMensaje = 'success';
            } catch (Exception $e) {
                $mensaje = 'Error: ' . $e->getMessage();
                $tipoMensaje = 'error';
            }
        }
    }
    // Eliminar código habitación
    elseif ($action === 'eliminar_codigo') {
        try {
            $id = intval($_POST['id'] ?? 0);
            $codigo = $_POST['codigo_habitacion'] ?? '';
            $db->execute(
                "DELETE FROM puntajes_codigo_habitacion WHERE id = ? AND hotel_id = ?",
                [$id, $hotelId]
            );
            $mensaje = "Código $codigo eliminado.";
            $tipoMensaje = 'success';
        } catch (Exception $e) {
            $mensaje = 'Error: ' . $e->getMessage();
            $tipoMensaje = 'error';
        }
    }
    // Crear/Editar tipo limpieza
    elseif ($action === 'crear_limpieza') {
        $tipoLimpieza = trim($_POST['tipo_limpieza'] ?? '');
        $puntaje = intval($_POST['puntaje_limpieza'] ?? 0);
        
        if (!$tipoLimpieza || $puntaje < 0) {
            $mensaje = 'Tipo de limpieza y puntaje inválidos.';
            $tipoMensaje = 'error';
        } else {
            try {
                $existing = $db->fetchOne(
                    "SELECT id FROM puntajes_tipo_limpieza WHERE hotel_id = ? AND tipo_limpieza = ?",
                    [$hotelId, $tipoLimpieza]
                );
                
                if ($existing) {
                    $db->execute(
                        "UPDATE puntajes_tipo_limpieza SET puntaje = ? WHERE hotel_id = ? AND tipo_limpieza = ?",
                        [$puntaje, $hotelId, $tipoLimpieza]
                    );
                    $mensaje = "Tipo $tipoLimpieza actualizado a $puntaje puntos.";
                } else {
                    $db->execute(
                        "INSERT INTO puntajes_tipo_limpieza (hotel_id, tipo_limpieza, puntaje, activo) VALUES (?, ?, ?, 1)",
                        [$hotelId, $tipoLimpieza, $puntaje]
                    );
                    $mensaje = "Tipo $tipoLimpieza creado con $puntaje puntos.";
                }
                $tipoMensaje = 'success';
            } catch (Exception $e) {
                $mensaje = 'Error: ' . $e->getMessage();
                $tipoMensaje = 'error';
            }
        }
    }
    // Eliminar tipo limpieza
    elseif ($action === 'eliminar_limpieza') {
        try {
            $id = intval($_POST['id'] ?? 0);
            $tipo = $_POST['tipo_limpieza'] ?? '';
            $db->execute(
                "DELETE FROM puntajes_tipo_limpieza WHERE id = ? AND hotel_id = ?",
                [$id, $hotelId]
            );
            $mensaje = "Tipo $tipo eliminado.";
            $tipoMensaje = 'success';
        } catch (Exception $e) {
            $mensaje = 'Error: ' . $e->getMessage();
            $tipoMensaje = 'error';
        }
    }
}

// ======================================
// OBTIENE DATOS ACTUALES
// ======================================

$codigos = $db->fetchAll(
    "SELECT id, codigo_habitacion, puntaje FROM puntajes_codigo_habitacion WHERE hotel_id = ? ORDER BY codigo_habitacion",
    [$hotelId]
);

$tiposLimpieza = $db->fetchAll(
    "SELECT id, tipo_limpieza, puntaje FROM puntajes_tipo_limpieza WHERE hotel_id = ? ORDER BY FIELD(tipo_limpieza, 'normal', 'salida', 'profunda', 'express')",
    [$hotelId]
);

?>
<!-- Estilos del módulo -->
<style>
    .puntajes-wrapper {
        max-width: 1200px;
        margin: 0 auto;
    }

    .header-section {
        background: white;
        padding: 25px;
        border-radius: 8px;
        margin-bottom: 25px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.1);
    }

    .header-section h1 {
        margin: 0 0 8px 0;
        color: #333;
        font-size: 26px;
    }

    .header-section p {
        margin: 0;
        color: #666;
        font-size: 14px;
    }

    .alert-box {
        padding: 15px 20px;
        border-radius: 6px;
        margin-bottom: 20px;
        display: none;
        position: fixed;
        top: 20px;
        right: 20px;
        z-index: 1000;
        min-width: 350px;
        box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    }

    .alert-box.show {
        display: block;
        animation: slideIn 0.3s ease-out;
    }

    @keyframes slideIn {
        from {
            transform: translateX(400px);
            opacity: 0;
        }
        to {
            transform: translateX(0);
            opacity: 1;
        }
    }

    .alert-box.success {
        background: #d4edda;
        color: #155724;
        border: 1px solid #c3e6cb;
    }

    .alert-box.error {
        background: #f8d7da;
        color: #721c24;
        border: 1px solid #f5c6cb;
    }

    .info-box {
        background: #e7f3ff;
        border-left: 4px solid #1976d2;
        padding: 15px 20px;
        border-radius: 6px;
        margin-bottom: 25px;
        color: #333;
        font-size: 14px;
        line-height: 1.6;
    }

    .info-box strong {
        color: #1565c0;
        display: block;
        margin-bottom: 8px;
    }

    .two-column-container {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 25px;
        margin-bottom: 25px;
    }

    .column-card {
        background: white;
        border-radius: 8px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        overflow: hidden;
    }

    .column-header {
        background: #f9f9f9;
        padding: 18px 20px;
        border-bottom: 1px solid #eee;
    }

    .column-header h2 {
        margin: 0;
        color: #333;
        font-size: 16px;
        font-weight: 600;
    }

    .column-body {
        padding: 20px;
    }

    .form-group {
        display: flex;
        flex-direction: column;
        margin-bottom: 15px;
    }

    .form-group:last-child {
        margin-bottom: 0;
    }

    .form-group label {
        font-size: 12px;
        font-weight: 600;
        color: #555;
        margin-bottom: 6px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .form-group input,
    .form-group select {
        padding: 10px 12px;
        border: 1px solid #ddd;
        border-radius: 4px;
        font-size: 14px;
        font-family: inherit;
        transition: border-color 0.2s;
    }

    .form-group input:focus,
    .form-group select:focus {
        outline: none;
        border-color: #1976d2;
        box-shadow: 0 0 0 3px rgba(25, 118, 210, 0.1);
    }

    .form-row {
        display: grid;
        grid-template-columns: 1fr 1fr auto;
        gap: 10px;
        align-items: flex-end;
    }

    .form-row .form-group {
        margin-bottom: 0;
    }

    .admin-btn {
        padding: 10px 18px;
        border: none;
        border-radius: 4px;
        font-size: 14px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s;
    }

    .admin-btn-primary {
        background: #1976d2;
        color: white;
    }

    .admin-btn-primary:hover {
        background: #1565c0;
    }

    .admin-btn-danger {
        background: #dc3545;
        color: white;
        padding: 6px 12px;
        font-size: 12px;
    }

    .admin-btn-danger:hover {
        background: #c82333;
    }

    .items-list {
        margin-top: 20px;
        border-top: 1px solid #eee;
        padding-top: 20px;
        max-height: 400px;
        overflow-y: auto;
    }

    .items-list::-webkit-scrollbar {
        width: 6px;
    }

    .items-list::-webkit-scrollbar-track {
        background: #f1f1f1;
        border-radius: 3px;
    }

    .items-list::-webkit-scrollbar-thumb {
        background: #ddd;
        border-radius: 3px;
    }

    .items-list::-webkit-scrollbar-thumb:hover {
        background: #ccc;
    }

    .item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 12px;
        background: #f9f9f9;
        border-radius: 4px;
        margin-bottom: 10px;
        transition: background 0.2s;
    }

    .item:hover {
        background: #f0f0f0;
    }

    .item-info {
        flex: 1;
    }

    .item-label {
        font-weight: 600;
        color: #333;
        font-size: 14px;
    }

    .item-codigo {
        font-family: 'Courier New', monospace;
        color: #1976d2;
        font-weight: 600;
    }

    .item-type {
        font-weight: 600;
        color: #333;
    }

    .item-badge {
        display: inline-block;
        padding: 3px 10px;
        border-radius: 12px;
        font-size: 11px;
        font-weight: 600;
        margin-left: 8px;
    }

    .item-badge.normal {
        background: #e3f2fd;
        color: #1565c0;
    }

    .item-badge.salida {
        background: #fff3e0;
        color: #e65100;
    }

    .item-badge.profunda {
        background: #fce4ec;
        color: #c2185b;
    }

    .item-badge.express {
        background: #e0f2f1;
        color: #004d40;
    }

    .item-points {
        font-size: 16px;
        font-weight: 700;
        color: #2e7d32;
        margin: 0 15px;
    }

    .empty-message {
        text-align: center;
        padding: 30px 15px;
        color: #999;
        font-size: 14px;
    }

    .empty-message p {
        margin: 0;
    }

    @media (max-width: 768px) {
        .two-column-container {
            grid-template-columns: 1fr;
            gap: 20px;
        }

        .form-row {
            grid-template-columns: 1fr;
        }

        .alert-box {
            min-width: auto;
            left: 10px;
            right: 10px;
        }
    }
</style>

<!-- Contenido del módulo -->
<div class="puntajes-wrapper">
    <!-- Encabezado -->
    <div class="header-section">
        <h1>⚙️ Configuración de Puntajes</h1>
        <p>Gestiona el sistema de puntos para distribución automática de rutas de limpieza</p>
    </div>

    <!-- Información -->
    <div class="info-box">
        <strong>ℹ️ Cómo funciona el sistema:</strong>
        El sistema de puntos tiene dos componentes independientes:<br>
        <strong>Código de Habitación:</strong> Asigna puntos según el número/código de la habitación (101, 201, SUITE1, etc.)<br>
        <strong>Tipo de Limpieza:</strong> Asigna puntos según la naturaleza de la tarea (normal, salida, profunda, express)<br>
        <strong>Total de Puntos:</strong> Se suman ambos valores. Ejemplo: 101 (8pts) + salida (5pts) = 13 pts totales
    </div>

    <!-- Alerta de mensaje -->
    <?php if ($mensaje): ?>
    <div class="alert-box show <?php echo $tipoMensaje; ?>">
        <?php echo htmlspecialchars($mensaje); ?>
    </div>
    <?php endif; ?>

    <!-- Two Column Layout -->
    <div class="two-column-container">
        <!-- LEFT COLUMN: Códigos de Habitación -->
        <div class="column-card">
            <div class="column-header">
                <h2>Códigos de Habitación</h2>
            </div>
            <div class="column-body">
                <form method="POST" id="form-codigo">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="codigo_habitacion">Código (Ej: 101, 201, SUITE1)</label>
                            <input type="text" 
                                   name="codigo_habitacion" 
                                   id="codigo_habitacion" 
                                   placeholder="Ingrese código" 
                                   required
                                   autocomplete="off">
                        </div>
                        <div class="form-group">
                            <label for="puntaje_codigo">Puntos</label>
                            <input type="number" 
                                   name="puntaje_codigo" 
                                   id="puntaje_codigo" 
                                   min="1" 
                                   max="100" 
                                   placeholder="Ej: 10"
                                   required>
                        </div>
                        <input type="hidden" name="action" value="crear_codigo">
                        <button type="submit" class="admin-btn admin-btn-primary">Agregar</button>
                    </div>
                </form>

                <!-- Códigos List -->
                <div class="items-list">
                    <?php if (empty($codigos)): ?>
                    <div class="empty-message">
                        <p>Sin códigos configurados.<br><small>Agregue uno arriba.</small></p>
                    </div>
                    <?php else: ?>
                        <?php foreach ($codigos as $codigo): ?>
                        <div class="item">
                            <div class="item-info">
                                <div class="item-label">
                                    <span class="item-codigo"><?php echo htmlspecialchars($codigo['codigo_habitacion']); ?></span>
                                </div>
                            </div>
                            <div class="item-points"><?php echo $codigo['puntaje']; ?> pts</div>
                            <form method="POST" style="display: inline; margin: 0;">
                                <input type="hidden" name="action" value="eliminar_codigo">
                                <input type="hidden" name="id" value="<?php echo $codigo['id']; ?>">
                                <button type="submit" 
                                        class="admin-btn admin-btn-danger"
                                        onclick="return confirm('¿Eliminar ?')">
                                    Borrar
                                </button>
                            </form>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- RIGHT COLUMN: Tipos de Limpieza -->
        <div class="column-card">
            <div class="column-header">
                <h2>Tipos de Limpieza</h2>
            </div>
            <div class="column-body">
                <form method="POST" id="form-limpieza">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="tipo_limpieza">Tipo</label>
                            <select name="tipo_limpieza" id="tipo_limpieza" required>
                                <option value="">Seleccionar...</option>
                                <option value="normal">Normal</option>
                                <option value="salida">Salida</option>
                                <option value="profunda">Profunda</option>
                                <option value="express">Express</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="puntaje_limpieza">Puntos</label>
                            <input type="number" 
                                   name="puntaje_limpieza" 
                                   id="puntaje_limpieza" 
                                   min="1" 
                                   max="100" 
                                   placeholder="Ej: 5"
                                   required>
                        </div>
                        <input type="hidden" name="action" value="crear_limpieza">
                        <button type="submit" class="admin-btn admin-btn-primary">Agregar</button>
                    </div>
                </form>

                <!-- Tipos List -->
                <div class="items-list">
                    <?php if (empty($tiposLimpieza)): ?>
                    <div class="empty-message">
                        <p>Sin tipos configurados.<br><small>Agregue uno arriba.</small></p>
                    </div>
                    <?php else: ?>
                        <?php foreach ($tiposLimpieza as $tipo): ?>
                        <div class="item">
                            <div class="item-info">
                                <div class="item-label">
                                    <span class="item-type"><?php echo ucfirst(htmlspecialchars($tipo['tipo_limpieza'])); ?></span>
                                    <span class="item-badge <?php echo $tipo['tipo_limpieza']; ?>">
                                        <?php echo htmlspecialchars($tipo['tipo_limpieza']); ?>
                                    </span>
                                </div>
                            </div>
                            <div class="item-points"><?php echo $tipo['puntaje']; ?> pts</div>
                            <form method="POST" style="display: inline; margin: 0;">
                                <input type="hidden" name="action" value="eliminar_limpieza">
                                <input type="hidden" name="id" value="<?php echo $tipo['id']; ?>">
                                <button type="submit" 
                                        class="admin-btn admin-btn-danger"
                                        onclick="return confirm('¿Eliminar ?')">
                                    Borrar
                                </button>
                            </form>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    // Auto-uppercase código input
    document.getElementById('codigo_habitacion').addEventListener('input', function(e) {
        e.target.value = e.target.value.toUpperCase();
    });

    // Auto-clear alerts after 5 seconds
    document.addEventListener('DOMContentLoaded', function() {
        const alert = document.querySelector('.alert-box');
        if (alert && alert.classList.contains('show')) {
            setTimeout(() => {
                alert.classList.remove('show');
                alert.style.display = 'none';
            }, 5000);
        }
    });

    // Form submission confirmation
    document.getElementById('form-codigo').addEventListener('submit', function(e) {
        const codigo = document.getElementById('codigo_habitacion').value.trim();
        if (!codigo) {
            e.preventDefault();
            alert('Por favor ingrese un código');
            return false;
        }
    });

    document.getElementById('form-limpieza').addEventListener('submit', function(e) {
        const tipo = document.getElementById('tipo_limpieza').value;
        if (!tipo) {
            e.preventDefault();
            alert('Por favor seleccione un tipo');
            return false;
        }
    });
</script>
