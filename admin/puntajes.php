<?php
/**
 * admin/puntajes.php - Configuración de Puntajes de Limpieza
 * Sistema de créditos/puntos para distribución de rutas
 * 
 * Acceso: admin/index.php?module=puntajes
 * Roles: Admin
 */

require_once __DIR__ . '/../includes/Auth.php';
require_once __DIR__ . '/../includes/Database.php';

$auth = Auth::getInstance();
$auth->requireAuth('../login.php');

if (!$auth->isAdmin()) {
    header('Location: ../index.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();
$user = $auth->getUser();
$hotelId = 1;

// Procesar acciones
$mensaje = '';
$tipoMensaje = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'crear' || $action === 'editar') {
        $roomType = trim($_POST['room_type'] ?? '');
        $tipoLimpieza = trim($_POST['tipo_limpieza'] ?? '');
        $puntaje = intval($_POST['puntaje'] ?? 0);
        
        if (!$roomType || !$tipoLimpieza || $puntaje <= 0) {
            $mensaje = 'Por favor complete todos los campos correctamente.';
            $tipoMensaje = 'error';
        } else {
            try {
                if ($action === 'crear') {
                    // Verificar que no existe
                    $existing = $db->fetchOne(
                        "SELECT id FROM habitacion_puntajes 
                         WHERE hotel_id = ? AND room_type = ? AND tipo_limpieza = ?",
                        [$hotelId, $roomType, $tipoLimpieza]
                    );
                    
                    if ($existing) {
                        $mensaje = 'Esta combinación de tipo de habitación y limpieza ya existe.';
                        $tipoMensaje = 'error';
                    } else {
                        $db->execute(
                            "INSERT INTO habitacion_puntajes 
                             (hotel_id, room_type, tipo_limpieza, puntaje, activo) 
                             VALUES (?, ?, ?, ?, 1)",
                            [$hotelId, $roomType, $tipoLimpieza, $puntaje]
                        );
                        $mensaje = 'Puntaje creado exitosamente.';
                        $tipoMensaje = 'success';
                    }
                } else {
                    // Editar
                    $id = intval($_POST['id'] ?? 0);
                    $db->execute(
                        "UPDATE habitacion_puntajes SET puntaje = ? WHERE id = ? AND hotel_id = ?",
                        [$puntaje, $id, $hotelId]
                    );
                    $mensaje = 'Puntaje actualizado exitosamente.';
                    $tipoMensaje = 'success';
                }
            } catch (Exception $e) {
                $mensaje = 'Error: ' . $e->getMessage();
                $tipoMensaje = 'error';
            }
        }
    } elseif ($action === 'eliminar') {
        try {
            $id = intval($_POST['id'] ?? 0);
            $db->execute(
                "DELETE FROM habitacion_puntajes WHERE id = ? AND hotel_id = ?",
                [$id, $hotelId]
            );
            $mensaje = 'Puntaje eliminado exitosamente.';
            $tipoMensaje = 'success';
        } catch (Exception $e) {
            $mensaje = 'Error al eliminar: ' . $e->getMessage();
            $tipoMensaje = 'error';
        }
    }
}

// Obtener datos actuales
$puntajes = $db->fetchAll(
    "SELECT id, room_type, tipo_limpieza, puntaje, activo, fecha_creacion 
     FROM habitacion_puntajes 
     WHERE hotel_id = ? 
     ORDER BY room_type, tipo_limpieza",
    [$hotelId]
);

// Estadísticas
$statsTotal = count($puntajes);
$statsTipos = count(array_unique(array_column($puntajes ?: [], 'room_type')));
$statsPromedio = $statsTotal > 0 ? round(array_sum(array_column($puntajes, 'puntaje')) / $statsTotal) : 0;

// Tipos de limpieza disponibles
$tiposLimpieza = ['normal', 'salida', 'profunda', 'express'];

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configuración de Puntajes - Panel de Administración</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <style>
        .puntajes-container {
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
            border-left: 4px solid #1976d2;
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
            color: #1976d2;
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
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr 1fr auto;
            gap: 15px;
            align-items: end;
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
            padding: 9px 12px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
            font-family: inherit;
        }

        .form-group input:focus,
        .form-group select:focus {
            outline: none;
            border-color: #1976d2;
            box-shadow: 0 0 0 3px rgba(25, 118, 210, 0.1);
        }

        .btn {
            padding: 9px 18px;
            border: none;
            border-radius: 4px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
        }

        .btn-primary {
            background: #1976d2;
            color: white;
        }

        .btn-primary:hover {
            background: #1565c0;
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

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        thead {
            background: #f9f9f9;
            border-bottom: 2px solid #ddd;
        }

        th {
            padding: 15px;
            text-align: left;
            font-weight: 600;
            color: #555;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        td {
            padding: 15px;
            border-bottom: 1px solid #eee;
        }

        tbody tr:hover {
            background: #f9f9f9;
        }

        .room-type {
            font-weight: 600;
            color: #1976d2;
        }

        .tipo-limpieza {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
            text-transform: capitalize;
        }

        .tipo-limpieza.normal {
            background: #e3f2fd;
            color: #1565c0;
        }

        .tipo-limpieza.salida {
            background: #fff3e0;
            color: #e65100;
        }

        .tipo-limpieza.profunda {
            background: #fce4ec;
            color: #c2185b;
        }

        .tipo-limpieza.express {
            background: #e0f2f1;
            color: #004d40;
        }

        .puntaje {
            font-weight: 600;
            font-size: 18px;
            color: #2e7d32;
        }

        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 3px;
            font-size: 11px;
            font-weight: 600;
        }

        .badge.active {
            background: #d4edda;
            color: #155724;
        }

        .badge.inactive {
            background: #f8d7da;
            color: #721c24;
        }

        .empty-message {
            padding: 40px 20px;
            text-align: center;
            color: #999;
        }

        .actions {
            display: flex;
            gap: 8px;
        }

        .info-box {
            background: #f0f7ff;
            border-left: 4px solid #1976d2;
            padding: 15px;
            border-radius: 4px;
            margin-bottom: 20px;
            color: #555;
            font-size: 14px;
            line-height: 1.6;
        }

        .info-box strong {
            color: #1565c0;
        }
    </style>
</head>
<body class="admin-body">
    
    <!-- NAVBAR PRINCIPAL -->
    <nav class="admin-navbar">
        <div class="admin-brand">
            <i class="fas fa-shield-alt"></i>
            <h1>Panel de Administración</h1>
        </div>
        
        <div class="admin-actions">
            <div class="nav-links">
                <a href="../index.php" class="nav-link">
                    <i class="fas fa-home"></i> Dashboard Principal
                </a>
                <a href="index.php" class="nav-link">
                    <i class="fas fa-cogs"></i> Administración
                </a>
            </div>
            
            <div class="admin-user">
                <div class="user-avatar">
                    <?php echo strtoupper(substr($user['nombre'] ?? 'A', 0, 1)); ?>
                </div>
                <div class="user-info">
                    <div class="user-name"><?php echo htmlspecialchars($user['nombre'] . ' ' . $user['apellido']); ?></div>
                    <div class="user-role">Administrador</div>
                </div>
            </div>
        </div>
    </nav>

    <!-- CONTENIDO PRINCIPAL -->
    <div class="admin-container">
        <div class="puntajes-container">
            
            <!-- Encabezado -->
            <div class="header-section">
                <div class="header-title">
                    <h1>⚙️ Configuración de Puntajes</h1>
                    <div class="header-subtitle">Gestiona el sistema de créditos para distribución de rutas</div>
                </div>
            </div>

            <!-- Estadísticas -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-label">Total de Puntajes</div>
                    <div class="stat-value"><?php echo $statsTotal; ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Tipos de Habitación</div>
                    <div class="stat-value"><?php echo $statsTipos; ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Puntaje Promedio</div>
                    <div class="stat-value"><?php echo $statsPromedio; ?></div>
                </div>
            </div>

            <!-- Alerta de mensaje -->
            <?php if ($mensaje): ?>
            <div class="alert show <?php echo $tipoMensaje; ?>">
                <?php echo htmlspecialchars($mensaje); ?>
            </div>
            <?php endif; ?>

            <!-- Información del sistema -->
            <div class="info-box">
                <strong>ℹ️ Cómo funciona:</strong> El sistema de puntajes reemplaza el cálculo basado en minutos. 
                Para cada combinación de tipo de habitación + tipo de limpieza se asigna un puntaje (crédito). 
                El sistema distribuye automáticamente habitaciones en rutas balanceando los créditos totales.
            </div>

            <!-- Formulario de creación/edición -->
            <div class="form-card">
                <h2>Crear Nuevo Puntaje</h2>
                <form method="POST" class="form">
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="room_type">Tipo de Habitación</label>
                            <select name="room_type" id="room_type" required>
                                <option value="">Seleccionar...</option>
                                <option value="Single">Single</option>
                                <option value="Double">Double</option>
                                <option value="Twin">Twin</option>
                                <option value="Suite">Suite</option>
                                <option value="Deluxe">Deluxe</option>
                                <option value="Studio">Studio</option>
                                <option value="Presidential">Presidential</option>
                                <option value="Penthouse">Penthouse</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="tipo_limpieza">Tipo de Limpieza</label>
                            <select name="tipo_limpieza" id="tipo_limpieza" required>
                                <option value="">Seleccionar...</option>
                                <option value="normal">Normal (Ocupada)</option>
                                <option value="salida">Salida (Checkout)</option>
                                <option value="profunda">Profunda (Deep Clean)</option>
                                <option value="express">Express (Quick)</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="puntaje">Puntaje (Créditos)</label>
                            <input type="number" name="puntaje" id="puntaje" min="1" max="100" required placeholder="Ej: 15">
                        </div>
                        
                        <input type="hidden" name="action" value="crear">
                        
                        <div class="form-group">
                            <button type="submit" class="btn btn-primary">Guardar Puntaje</button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Tabla de puntajes -->
            <div class="table-card">
                <div class="table-header">
                    <h2>Puntajes Configurados</h2>
                </div>
                <?php if (empty($puntajes)): ?>
                    <div class="empty-message">
                        <p>No hay puntajes configurados aún.</p>
                    </div>
                <?php else: ?>
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>Tipo de Habitación</th>
                                <th>Tipo de Limpieza</th>
                                <th>Puntaje (Créditos)</th>
                                <th>Estado</th>
                                <th>Creado</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($puntajes as $p): ?>
                            <tr>
                                <td><span class="room-type"><?php echo htmlspecialchars($p['room_type']); ?></span></td>
                                <td><span class="tipo-limpieza <?php echo $p['tipo_limpieza']; ?>"><?php echo ucfirst($p['tipo_limpieza']); ?></span></td>
                                <td><span class="puntaje"><?php echo $p['puntaje']; ?></span></td>
                                <td><span class="badge <?php echo $p['activo'] ? 'active' : 'inactive'; ?>"><?php echo $p['activo'] ? 'Activo' : 'Inactivo'; ?></span></td>
                                <td style="font-size: 12px; color: #999;"><?php echo date('d/m/Y', strtotime($p['fecha_creacion'])); ?></td>
                                <td>
                                    <div class="actions">
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="action" value="eliminar">
                                            <input type="hidden" name="id" value="<?php echo $p['id']; ?>">
                                            <button type="submit" class="btn btn-danger" onclick="return confirm('¿Eliminar este puntaje?');">Eliminar</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>

        </div>
    </div>

    <script>
        // Auto-clear alerts after 5 seconds
        const alerts = document.querySelectorAll('.alert');
        alerts.forEach(alert => {
            setTimeout(() => {
                alert.style.display = 'none';
            }, 5000);
        });
    </script>
</body>
</html>
