<?php
/**
 * admin/task_codes.php - Gestión de Códigos de Tarea (Task Codes)
 * Sistema de códigos parametrizables para tipos de limpieza
 * 
 * Acceso: admin/index.php?module=task_codes (admin + supervisor)
 * Roles: Admin, Supervisor
 */

require_once __DIR__ . '/../includes/Auth.php';
require_once __DIR__ . '/../includes/Database.php';

$auth = Auth::getInstance();
$auth->requireAuth('../login.php');

// Solo admin y supervisores pueden acceder
if (!$auth->isAdmin() && !$auth->isSupervisor()) {
    header('Location: ../index.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();
$user = $auth->getUser();
$isAdmin = $auth->isAdmin();

// Crear tabla si no existe
try {
    $db->execute("
        CREATE TABLE IF NOT EXISTS task_codes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            codigo VARCHAR(50) UNIQUE NOT NULL,
            nombre VARCHAR(100) NOT NULL,
            descripcion TEXT,
            tipo_limpieza ENUM('normal', 'salida', 'profunda', 'express') NOT NULL,
            color VARCHAR(7) DEFAULT '#3498db',
            icono VARCHAR(50) DEFAULT 'fas fa-broom',
            activo TINYINT(1) DEFAULT 1,
            orden INT DEFAULT 0,
            fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            fecha_actualizacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX (tipo_limpieza),
            INDEX (activo)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    
    // Crear task codes predeterminados si la tabla está vacía
    $countExisting = $db->fetchColumn("SELECT COUNT(*) FROM task_codes");
    if ($countExisting == 0) {
        $defaultCodes = [
            ['codigo' => 'CLEAN_NORMAL', 'nombre' => 'Limpieza Normal', 'descripcion' => 'Limpieza estándar de habitación ocupada', 'tipo' => 'normal', 'color' => '#4caf50', 'icon' => 'fas fa-broom'],
            ['codigo' => 'CLEAN_EXPRESS', 'nombre' => 'Limpieza Express', 'descripcion' => 'Limpieza rápida de habitación', 'tipo' => 'express', 'color' => '#2196f3', 'icon' => 'fas fa-clock'],
            ['codigo' => 'CLEAN_PROFUNDA', 'nombre' => 'Limpieza Profunda', 'descripcion' => 'Limpieza a fondo con detalle', 'tipo' => 'profunda', 'color' => '#f44336', 'icon' => 'fas fa-fire'],
            ['codigo' => 'CHECKOUT_STD', 'nombre' => 'Checkout Estándar', 'descripcion' => 'Limpieza de salida de habitación', 'tipo' => 'salida', 'color' => '#ff9800', 'icon' => 'fas fa-door-open'],
        ];
        
        foreach ($defaultCodes as $code) {
            try {
                $db->execute(
                    "INSERT INTO task_codes (codigo, nombre, descripcion, tipo_limpieza, color, icono, activo) VALUES (?, ?, ?, ?, ?, ?, 1)",
                    [$code['codigo'], $code['nombre'], $code['descripcion'], $code['tipo'], $code['color'], $code['icon']]
                );
            } catch (Exception $e) {
                // Ignorar duplicados
            }
        }
    }
} catch (Exception $e) {
    // Tabla ya existe, ignorar
}

// Procesar acciones POST
$mensaje = '';
$tipoMensaje = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'crear' || $action === 'editar') {
        $codigo = trim($_POST['codigo'] ?? '');
        $nombre = trim($_POST['nombre'] ?? '');
        $descripcion = trim($_POST['descripcion'] ?? '');
        $tipoLimpieza = trim($_POST['tipo_limpieza'] ?? '');
        $color = trim($_POST['color'] ?? '#3498db');
        $icono = trim($_POST['icono'] ?? 'fas fa-broom');
        
        if (!$codigo || !$nombre || !$tipoLimpieza) {
            $mensaje = 'Por favor complete los campos: Código, Nombre y Tipo de Limpieza.';
            $tipoMensaje = 'error';
        } else {
            try {
                if ($action === 'crear') {
                    // Verificar que no existe
                    $existing = $db->fetchOne(
                        "SELECT id FROM task_codes WHERE codigo = ?",
                        [$codigo]
                    );
                    
                    if ($existing) {
                        $mensaje = 'Este código de tarea ya existe. Usa otro.';
                        $tipoMensaje = 'error';
                    } else {
                        $db->execute(
                            "INSERT INTO task_codes 
                             (codigo, nombre, descripcion, tipo_limpieza, color, icono, activo) 
                             VALUES (?, ?, ?, ?, ?, ?, 1)",
                            [$codigo, $nombre, $descripcion, $tipoLimpieza, $color, $icono]
                        );
                        $mensaje = 'Task Code creado exitosamente.';
                        $tipoMensaje = 'success';
                    }
                } else {
                    // Editar
                    $id = intval($_POST['id'] ?? 0);
                    
                    // Verificar que el código no esté duplicado (si cambió)
                    $existing = $db->fetchOne(
                        "SELECT id FROM task_codes WHERE codigo = ? AND id != ?",
                        [$codigo, $id]
                    );
                    
                    if ($existing) {
                        $mensaje = 'Este código ya está en uso en otro Task Code.';
                        $tipoMensaje = 'error';
                    } else {
                        $db->execute(
                            "UPDATE task_codes SET nombre = ?, descripcion = ?, tipo_limpieza = ?, color = ?, icono = ? WHERE id = ?",
                            [$nombre, $descripcion, $tipoLimpieza, $color, $icono, $id]
                        );
                        $mensaje = 'Task Code actualizado exitosamente.';
                        $tipoMensaje = 'success';
                    }
                }
            } catch (Exception $e) {
                $mensaje = 'Error: ' . $e->getMessage();
                $tipoMensaje = 'error';
            }
        }
    } elseif ($action === 'eliminar') {
        try {
            $id = intval($_POST['id'] ?? 0);
            $db->execute("DELETE FROM task_codes WHERE id = ?", [$id]);
            $mensaje = 'Task Code eliminado exitosamente.';
            $tipoMensaje = 'success';
        } catch (Exception $e) {
            $mensaje = 'Error al eliminar: ' . $e->getMessage();
            $tipoMensaje = 'error';
        }
    } elseif ($action === 'toggle_activo') {
        try {
            $id = intval($_POST['id'] ?? 0);
            $activo = intval($_POST['activo'] ?? 0);
            $db->execute("UPDATE task_codes SET activo = ? WHERE id = ?", [$activo, $id]);
            echo json_encode(['success' => true, 'activo' => $activo]);
            exit;
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            exit;
        }
    }
}

// Obtener datos actuales
$taskCodes = $db->fetchAll(
    "SELECT id, codigo, nombre, descripcion, tipo_limpieza, color, icono, activo, fecha_creacion 
     FROM task_codes 
     ORDER BY tipo_limpieza, orden, nombre"
);

// Estadísticas
$statsTotal = count($taskCodes);
$statsActivos = count(array_filter($taskCodes, function($t) { return $t['activo'] == 1; }));
$statsPorTipo = [];
foreach ($taskCodes as $tc) {
    if (!isset($statsPorTipo[$tc['tipo_limpieza']])) {
        $statsPorTipo[$tc['tipo_limpieza']] = 0;
    }
    $statsPorTipo[$tc['tipo_limpieza']]++;
}

// Tipos de limpieza disponibles
$tiposLimpieza = ['normal' => 'Limpieza Normal', 'salida' => 'Checkout', 'profunda' => 'Limpieza Profunda', 'express' => 'Express'];

// Iconos sugeridos
$iconosSugeridos = [
    'fas fa-broom' => 'Escoba',
    'fas fa-spray-can' => 'Spray',
    'fas fa-sponge' => 'Esponja',
    'fas fa-water' => 'Agua',
    'fas fa-fire' => 'Profunda',
    'fas fa-clock' => 'Express',
    'fas fa-door-open' => 'Salida',
    'fas fa-star' => 'Premium'
];

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Task Codes - Panel de Administración</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <style>
        .task-codes-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }

        .header-section {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 2px solid #eee;
        }

        .header-title h1 {
            margin: 0;
            color: #333;
            font-size: 28px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .header-subtitle {
            color: #666;
            font-size: 14px;
            margin-top: 5px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 8px;
            border-left: 4px solid #2196f3;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }

        .stat-label {
            font-size: 12px;
            color: #999;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 8px;
        }

        .stat-value {
            font-size: 28px;
            font-weight: 600;
            color: #2196f3;
        }

        .alert {
            padding: 15px;
            border-radius: 4px;
            margin-bottom: 20px;
            display: none;
        }

        .alert.show { display: block; }

        .alert.success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .alert.error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .form-card {
            background: white;
            padding: 25px;
            border-radius: 8px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }

        .form-card h2 {
            color: #333;
            margin-top: 0;
            margin-bottom: 20px;
            font-size: 18px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr 1fr auto;
            gap: 15px;
            align-items: end;
        }

        @media (max-width: 1024px) {
            .form-grid {
                grid-template-columns: 1fr 1fr;
            }
        }

        .form-group {
            display: flex;
            flex-direction: column;
        }

        .form-group label {
            font-size: 13px;
            font-weight: 600;
            color: #555;
            margin-bottom: 5px;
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
        }

        .form-group input:focus,
        .form-group select:focus {
            outline: none;
            border-color: #2196f3;
            box-shadow: 0 0 0 3px rgba(33, 150, 243, 0.1);
        }

        .color-picker-wrapper {
            display: flex;
            gap: 8px;
            align-items: center;
        }

        .color-picker-wrapper input[type="color"] {
            width: 50px;
            height: 38px;
            border: 1px solid #ddd;
            border-radius: 4px;
            cursor: pointer;
        }

        .color-preview {
            width: 30px;
            height: 30px;
            border-radius: 4px;
            border: 1px solid #ddd;
        }

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 4px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
        }

        .btn-primary {
            background: #2196f3;
            color: white;
        }

        .btn-primary:hover {
            background: #1976d2;
        }

        .btn-danger {
            background: #dc3545;
            color: white;
            padding: 6px 12px;
            font-size: 12px;
        }

        .btn-danger:hover {
            background: #c82333;
        }

        .btn-small {
            padding: 6px 12px;
            font-size: 13px;
        }

        .table-card {
            background: white;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }

        .table-header {
            background: #f9f9f9;
            padding: 20px;
            border-bottom: 1px solid #eee;
        }

        .table-header h2 {
            margin: 0;
            color: #333;
            font-size: 18px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th {
            background: #f5f5f5;
            padding: 12px;
            text-align: left;
            font-weight: 600;
            color: #555;
            border-bottom: 1px solid #ddd;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        td {
            padding: 12px;
            border-bottom: 1px solid #eee;
            font-size: 14px;
        }

        tr:hover {
            background: #f9f9f9;
        }

        .code-badge {
            display: inline-block;
            background: #f0f0f0;
            padding: 4px 8px;
            border-radius: 3px;
            font-family: monospace;
            font-size: 12px;
            color: #333;
        }

        .tipo-badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 3px;
            font-size: 12px;
            font-weight: 600;
            color: white;
        }

        .tipo-badge.normal { background: #4caf50; }
        .tipo-badge.salida { background: #ff9800; }
        .tipo-badge.profunda { background: #f44336; }
        .tipo-badge.express { background: #2196f3; }

        .color-sample {
            display: inline-block;
            width: 20px;
            height: 20px;
            border-radius: 3px;
            border: 1px solid #ddd;
            vertical-align: middle;
        }

        .icon-sample {
            font-size: 18px;
            vertical-align: middle;
        }

        .toggle-switch {
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .switch {
            position: relative;
            display: inline-block;
            width: 50px;
            height: 24px;
        }

        .switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }

        .slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #ccc;
            transition: 0.4s;
            border-radius: 24px;
        }

        .slider:before {
            position: absolute;
            content: "";
            height: 18px;
            width: 18px;
            left: 3px;
            bottom: 3px;
            background-color: white;
            transition: 0.4s;
            border-radius: 50%;
        }

        input:checked + .slider {
            background-color: #4caf50;
        }

        input:checked + .slider:before {
            transform: translateX(26px);
        }

        .actions {
            display: flex;
            gap: 5px;
            justify-content: center;
        }

        .btn-edit {
            padding: 5px 10px;
            background: #2196f3;
            color: white;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            font-size: 12px;
        }

        .btn-edit:hover {
            background: #1976d2;
        }

        .btn-delete {
            padding: 5px 10px;
            background: #dc3545;
            color: white;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            font-size: 12px;
        }

        .btn-delete:hover {
            background: #c82333;
        }

        .no-data {
            text-align: center;
            padding: 40px;
            color: #999;
        }

        .back-link {
            display: inline-block;
            margin-bottom: 20px;
            color: #2196f3;
            text-decoration: none;
            font-weight: 500;
        }

        .back-link:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body class="admin-body">
    
    <div class="task-codes-container">
        
        <div class="header-section">
            <div class="header-title">
                <i class="fas fa-tag"></i>
                Task Codes - Códigos de Tarea
                <div class="header-subtitle" style="margin-left: 10px; margin-top: 0; font-size: 14px;">Gestión de códigos parametrizables para tipos de limpieza</div>
            </div>
        </div>

        <!-- ALERTA -->
        <?php if ($mensaje): ?>
            <div class="alert <?php echo $tipoMensaje; ?> show">
                <strong><?php echo $tipoMensaje === 'success' ? '✓' : '✗'; ?></strong>
                <?php echo htmlspecialchars($mensaje); ?>
            </div>
        <?php endif; ?>

        <!-- ESTADÍSTICAS -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-label">Total de Task Codes</div>
                <div class="stat-value"><?php echo $statsTotal; ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Activos</div>
                <div class="stat-value"><?php echo $statsActivos; ?></div>
            </div>
            <?php foreach ($statsPorTipo as $tipo => $count): ?>
                <div class="stat-card">
                    <div class="stat-label"><?php echo htmlspecialchars($tiposLimpieza[$tipo] ?? $tipo); ?></div>
                    <div class="stat-value"><?php echo $count; ?></div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- FORMULARIO -->
        <div class="form-card">
            <h2><i class="fas fa-plus-circle"></i> Crear/Editar Task Code</h2>
            
            <form method="POST" id="taskCodeForm">
                <input type="hidden" name="id" id="formId" value="">
                <input type="hidden" name="action" id="formAction" value="crear">
                
                <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 15px; margin-bottom: 15px;">
                    <div class="form-group">
                        <label>Código *</label>
                        <input type="text" name="codigo" id="codigo" placeholder="ej: CLEAN_NORMAL" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Nombre *</label>
                        <input type="text" name="nombre" id="nombre" placeholder="ej: Limpieza Estándar" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Tipo de Limpieza *</label>
                        <select name="tipo_limpieza" id="tipoLimpieza" required>
                            <option value="">-- Seleccionar --</option>
                            <?php foreach ($tiposLimpieza as $val => $label): ?>
                                <option value="<?php echo $val; ?>"><?php echo htmlspecialchars($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 15px; margin-bottom: 15px;">
                    <div class="form-group">
                        <label>Descripción</label>
                        <input type="text" name="descripcion" id="descripcion" placeholder="Descripción breve">
                    </div>
                    
                    <div class="form-group">
                        <label>Color</label>
                        <div class="color-picker-wrapper">
                            <input type="color" name="color" id="color" value="#3498db">
                            <div class="color-preview" id="colorPreview" style="background: #3498db;"></div>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Ícono</label>
                        <select name="icono" id="icono">
                            <?php foreach ($iconosSugeridos as $value => $label): ?>
                                <option value="<?php echo $value; ?>" <?php echo $value === 'fas fa-broom' ? 'selected' : ''; ?>>
                                    <i class="<?php echo $value; ?>"></i> <?php echo htmlspecialchars($label); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div style="display: flex; gap: 10px;">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Guardar Task Code
                    </button>
                    <button type="reset" class="btn" style="background: #f0f0f0; color: #333;">
                        <i class="fas fa-redo"></i> Limpiar
                    </button>
                    <button type="button" class="btn" style="background: #f0f0f0; color: #333;" id="btnCancelarEdicion" style="display: none;">
                        <i class="fas fa-times"></i> Cancelar Edición
                    </button>
                </div>
            </form>
        </div>

        <!-- TABLA DE TASK CODES -->
        <div class="table-card">
            <div class="table-header">
                <h2><i class="fas fa-list"></i> Task Codes Registrados</h2>
            </div>
            
            <?php if (empty($taskCodes)): ?>
                <div class="no-data">
                    <i class="fas fa-inbox" style="font-size: 40px; color: #ccc; margin-bottom: 10px; display: block;"></i>
                    No hay Task Codes registrados. Crea uno para comenzar.
                </div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th style="width: 15%;">Código</th>
                            <th style="width: 25%;">Nombre</th>
                            <th style="width: 20%;">Tipo</th>
                            <th style="width: 15%;">Diseño</th>
                            <th style="width: 10%;">Activo</th>
                            <th style="width: 15%;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($taskCodes as $tc): ?>
                            <tr>
                                <td>
                                    <span class="code-badge"><?php echo htmlspecialchars($tc['codigo']); ?></span>
                                </td>
                                <td>
                                    <strong><?php echo htmlspecialchars($tc['nombre']); ?></strong>
                                    <?php if ($tc['descripcion']): ?>
                                        <br><small style="color: #999;">
                                            <?php echo htmlspecialchars(substr($tc['descripcion'], 0, 60)); ?>
                                        </small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="tipo-badge <?php echo $tc['tipo_limpieza']; ?>">
                                        <?php echo htmlspecialchars($tiposLimpieza[$tc['tipo_limpieza']] ?? $tc['tipo_limpieza']); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="color-sample" style="background: <?php echo htmlspecialchars($tc['color']); ?>;"></span>
                                    <span class="icon-sample"><i class="<?php echo htmlspecialchars($tc['icono']); ?>"></i></span>
                                </td>
                                <td>
                                    <label class="switch">
                                        <input type="checkbox" class="toggle-activo" data-id="<?php echo $tc['id']; ?>" 
                                            <?php echo $tc['activo'] ? 'checked' : ''; ?> <?php echo !$isAdmin ? 'disabled' : ''; ?>>
                                        <span class="slider"></span>
                                    </label>
                                </td>
                                <td>
                                    <div class="actions">
                                        <button class="btn-edit" onclick="editarTaskCode(<?php echo htmlspecialchars(json_encode($tc)); ?>)">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <?php if ($isAdmin): ?>
                                            <form method="POST" style="display: inline;" onsubmit="return confirm('¿Confirmar eliminación?');">
                                                <input type="hidden" name="action" value="eliminar">
                                                <input type="hidden" name="id" value="<?php echo $tc['id']; ?>">
                                                <button type="submit" class="btn-delete">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

    </div>

    <script>
        // Color picker preview
        const colorInput = document.getElementById('color');
        const colorPreview = document.getElementById('colorPreview');
        colorInput.addEventListener('change', function() {
            colorPreview.style.background = this.value;
        });

        // Editar Task Code
        function editarTaskCode(taskCode) {
            document.getElementById('formId').value = taskCode.id;
            document.getElementById('codigo').value = taskCode.codigo;
            document.getElementById('nombre').value = taskCode.nombre;
            document.getElementById('descripcion').value = taskCode.descripcion || '';
            document.getElementById('tipoLimpieza').value = taskCode.tipo_limpieza;
            document.getElementById('color').value = taskCode.color;
            document.getElementById('colorPreview').style.background = taskCode.color;
            document.getElementById('icono').value = taskCode.icono;
            document.getElementById('formAction').value = 'editar';
            document.getElementById('taskCodeForm').querySelector('button[type="submit"]').innerHTML = 
                '<i class="fas fa-check"></i> Actualizar Task Code';
            
            // Desplazarse al formulario
            document.querySelector('.form-card').scrollIntoView({ behavior: 'smooth' });
        }

        // Toggle activo
        document.querySelectorAll('.toggle-activo').forEach(el => {
            el.addEventListener('change', function() {
                const id = this.dataset.id;
                const activo = this.checked ? 1 : 0;
                
                fetch('', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'action=toggle_activo&id=' + id + '&activo=' + activo
                })
                .then(r => r.json())
                .then(data => {
                    if (!data.success) {
                        alert('Error al actualizar');
                        this.checked = !this.checked;
                    }
                })
                .catch(err => {
                    alert('Error de conexión');
                    this.checked = !this.checked;
                });
            });
        });

        // Cancelar edición
        document.getElementById('taskCodeForm').addEventListener('reset', function() {
            document.getElementById('formId').value = '';
            document.getElementById('formAction').value = 'crear';
            document.querySelector('button[type="submit"]').innerHTML = 
                '<i class="fas fa-save"></i> Guardar Task Code';
        });

        // Auto-hide alert after 5 seconds
        document.querySelectorAll('.alert').forEach(alert => {
            setTimeout(() => alert.classList.remove('show'), 5000);
        });
    </script>

</body>
</html>
