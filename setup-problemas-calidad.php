<?php
/**
 * setup-problemas-calidad.php
 * Script para cargar los datos de parametrización de problemas de calidad
 * Solo administradores pueden ejecutar este script
 */

require_once __DIR__ . '/includes/Auth.php';
require_once __DIR__ . '/includes/Database.php';

// Verificar que el usuario es admin
$auth = Auth::getInstance();
$auth->requireAuth('login.php');
$user = $auth->getUser();

if (!$auth->isAdmin() && !isset($user['admin'])) {
    http_response_code(403);
    echo '<h1>❌ Acceso Denegado</h1>';
    echo '<p>Solo administradores pueden ejecutar este script.</p>';
    echo '<a href="index.php">Volver</a>';
    exit;
}

$db = Database::getInstance();

// Datos de parametrización a cargar
$problemasCalidad = [
    ['id' => 1, 'codigo' => 'BED_UNMADE', 'descripcion' => 'Cama sin hacer correctamente', 'categoria' => 'Dormitorio', 'severidad' => 'CRITICA', 'activo' => 1, 'created_at' => '2025-12-13 10:53:43'],
    ['id' => 2, 'codigo' => 'BATHROOM_DIRTY', 'descripcion' => 'Baño sucio', 'categoria' => 'Baño', 'severidad' => 'ALTA', 'activo' => 1, 'created_at' => '2025-12-13 10:53:43'],
    ['id' => 3, 'codigo' => 'DUST', 'descripcion' => 'Polvo visible', 'categoria' => 'General', 'severidad' => 'MEDIA', 'activo' => 1, 'created_at' => '2025-12-13 10:53:43'],
    ['id' => 4, 'codigo' => 'TRASH_FULL', 'descripcion' => 'Papeleras sin vaciar', 'categoria' => 'General', 'severidad' => 'MEDIA', 'activo' => 1, 'created_at' => '2025-12-13 10:53:43'],
    ['id' => 5, 'codigo' => 'TOWELS_MISSING', 'descripcion' => 'Toallas faltantes', 'categoria' => 'Baño', 'severidad' => 'ALTA', 'activo' => 1, 'created_at' => '2025-12-13 10:53:43'],
    ['id' => 6, 'codigo' => 'AMENITIES_MISSING', 'descripcion' => 'Amenidades faltantes', 'categoria' => 'Baño', 'severidad' => 'MEDIA', 'activo' => 1, 'created_at' => '2025-12-13 10:53:43'],
    ['id' => 7, 'codigo' => 'STAINS', 'descripcion' => 'Manchas visibles', 'categoria' => 'General', 'severidad' => 'ALTA', 'activo' => 1, 'created_at' => '2025-12-13 10:53:43'],
    ['id' => 8, 'codigo' => 'FLOOR_DIRTY', 'descripcion' => 'Piso sucio', 'categoria' => 'General', 'severidad' => 'MEDIA', 'activo' => 1, 'created_at' => '2025-12-13 10:53:43'],
    ['id' => 9, 'codigo' => 'MIRROR_DIRTY', 'descripcion' => 'Espejos sucios', 'categoria' => 'Baño', 'severidad' => 'BAJA', 'activo' => 1, 'created_at' => '2025-12-13 10:53:43'],
    ['id' => 10, 'codigo' => 'WINDOW_DIRTY', 'descripcion' => 'Ventanas sucias', 'categoria' => 'Dormitorio', 'severidad' => 'BAJA', 'activo' => 1, 'created_at' => '2025-12-13 10:53:43'],
    ['id' => 11, 'codigo' => 'ODOR', 'descripcion' => 'Mal olor', 'categoria' => 'General', 'severidad' => 'ALTA', 'activo' => 1, 'created_at' => '2025-12-13 10:53:43'],
    ['id' => 12, 'codigo' => 'FURNITURE_DUSTY', 'descripcion' => 'Muebles con polvo', 'categoria' => 'Dormitorio', 'severidad' => 'MEDIA', 'activo' => 1, 'created_at' => '2025-12-13 10:53:43'],
    ['id' => 13, 'codigo' => 'LINEN_STAINED', 'descripcion' => 'Ropa de cama manchada', 'categoria' => 'Dormitorio', 'severidad' => 'CRITICA', 'activo' => 1, 'created_at' => '2025-12-13 10:53:43'],
    ['id' => 14, 'codigo' => 'AC_FILTER', 'descripcion' => 'Filtro A/C sucio', 'categoria' => 'Técnico', 'severidad' => 'BAJA', 'activo' => 1, 'created_at' => '2025-12-13 10:53:43'],
    ['id' => 15, 'codigo' => 'SUPPLIES_LOW', 'descripcion' => 'Suministros bajos', 'categoria' => 'General', 'severidad' => 'BAJA', 'activo' => 1, 'created_at' => '2025-12-13 10:53:43'],
];

// Procesar si es POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm']) && $_POST['confirm'] === 'yes') {
    try {
        // Verificar tabla
        $countBefore = $db->fetchOne("SELECT COUNT(*) as total FROM problemas_calidad");
        $totalBefore = $countBefore['total'] ?? 0;
        
        // Limpiar y resetear (opcional)
        if (!empty($_POST['clean_first'])) {
            @$db->execute("DELETE FROM problemas_calidad");
            @$db->execute("ALTER TABLE problemas_calidad AUTO_INCREMENT = 1");
            $totalBefore = 0;
        }
        
        // Insertar datos
        $inserted = 0;
        $skipped = 0;
        $errors = [];
        
        foreach ($problemasCalidad as $problema) {
            try {
                // Verificar si ya existe
                $exists = $db->fetchOne(
                    "SELECT id FROM problemas_calidad WHERE codigo = ?",
                    [$problema['codigo']]
                );
                
                if ($exists) {
                    // Actualizar
                    $db->execute(
                        "UPDATE problemas_calidad SET 
                         descripcion = ?, categoria = ?, severidad = ?, activo = ?, created_at = ?
                         WHERE codigo = ?",
                        [
                            $problema['descripcion'],
                            $problema['categoria'],
                            $problema['severidad'],
                            $problema['activo'],
                            $problema['created_at'],
                            $problema['codigo']
                        ]
                    );
                    $skipped++;
                } else {
                    // Insertar
                    $db->execute(
                        "INSERT INTO problemas_calidad (id, codigo, descripcion, categoria, severidad, activo, created_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?)",
                        [
                            $problema['id'],
                            $problema['codigo'],
                            $problema['descripcion'],
                            $problema['categoria'],
                            $problema['severidad'],
                            $problema['activo'],
                            $problema['created_at']
                        ]
                    );
                    $inserted++;
                }
            } catch (Exception $e) {
                $errors[] = "Error en {$problema['codigo']}: " . $e->getMessage();
            }
        }
        
        // Verificar resultado
        $countAfter = $db->fetchOne("SELECT COUNT(*) as total FROM problemas_calidad");
        $totalAfter = $countAfter['total'] ?? 0;
        
        // Log
        $logMessage = "[" . date('Y-m-d H:i:s') . "] Setup de Problemas de Calidad:\n";
        $logMessage .= "  - Insertados: {$inserted}\n";
        $logMessage .= "  - Actualizados/Saltados: {$skipped}\n";
        $logMessage .= "  - Total en tabla: {$totalAfter}\n";
        if (!empty($errors)) {
            $logMessage .= "  - Errores: " . count($errors) . "\n";
        }
        
        @file_put_contents(__DIR__ . '/logs/reset-operations.log', $logMessage, FILE_APPEND);
        
        $success = true;
        $message = "✅ Parametrización cargada exitosamente";
        
        $setupStats = [
            'total_before' => $totalBefore,
            'inserted' => $inserted,
            'skipped' => $skipped,
            'total_after' => $totalAfter,
            'errors' => $errors
        ];
        
    } catch (Exception $e) {
        $success = false;
        $message = "❌ Error: " . $e->getMessage();
    }
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Setup - Problemas de Calidad</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { 
            font-family: 'Segoe UI', sans-serif; 
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .container { 
            background: white; 
            border-radius: 16px; 
            padding: 40px;
            max-width: 600px;
            width: 100%;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
        }
        h1 { 
            color: #1976d2; 
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 24px;
        }
        h2 {
            color: #333;
            font-size: 16px;
            margin-top: 20px;
            margin-bottom: 12px;
        }
        .info-box {
            background: #d1ecf1;
            border-left: 4px solid #17a2b8;
            padding: 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            color: #0c5460;
        }
        .success-box {
            background: #d4edda;
            border-left: 4px solid #28a745;
            padding: 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            color: #155724;
        }
        .error-box {
            background: #f8d7da;
            border-left: 4px solid #dc3545;
            padding: 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            color: #721c24;
        }
        .stats {
            background: #e3f2fd;
            padding: 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
            line-height: 1.8;
        }
        .stats strong { color: #1565c0; }
        .stats .row {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            border-bottom: 1px solid #bbdefb;
        }
        .stats .row:last-child {
            border-bottom: none;
        }
        .problema-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 8px 12px;
            background: #f5f5f5;
            border-radius: 6px;
            margin-bottom: 6px;
            font-size: 13px;
            border-left: 4px solid #1976d2;
        }
        .problema-codigo {
            font-weight: 600;
            color: #333;
            max-width: 150px;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .problema-categoria {
            background: #e0e0e0;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 12px;
        }
        .problema-severidad {
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
        }
        .severidad-CRITICA { background: #ffcdd2; color: #b71c1c; }
        .severidad-ALTA { background: #ffe0b2; color: #e65100; }
        .severidad-MEDIA { background: #fff9c4; color: #f57f17; }
        .severidad-BAJA { background: #c8e6c9; color: #1b5e20; }
        form { margin-top: 20px; }
        .form-group { margin-bottom: 16px; }
        label { 
            display: flex;
            align-items: center;
            cursor: pointer;
            color: #333;
            padding: 8px;
            border-radius: 6px;
            transition: background 0.2s;
            margin-bottom: 8px;
        }
        label:hover {
            background: #f0f0f0;
        }
        input[type="checkbox"] { 
            width: 18px; 
            height: 18px;
            cursor: pointer;
            margin-right: 8px;
        }
        button {
            width: 100%;
            padding: 12px;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
        }
        .btn-load {
            background: #1976d2;
            color: white;
        }
        .btn-load:hover:not(:disabled) {
            background: #1565c0;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(25, 118, 210, 0.3);
        }
        .btn-load:disabled {
            background: #ccc;
            cursor: not-allowed;
            opacity: 0.6;
        }
        .btn-cancel {
            background: #6c757d;
            color: white;
            margin-top: 10px;
        }
        .btn-cancel:hover {
            background: #5a6268;
        }
        .back-link {
            display: inline-block;
            margin-top: 20px;
            color: #1976d2;
            text-decoration: none;
            font-weight: 600;
        }
        .back-link:hover {
            text-decoration: underline;
        }
        .problema-list {
            max-height: 250px;
            overflow-y: auto;
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            padding: 10px;
            background: white;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1><i class="fas fa-cogs"></i> Setup - Problemas de Calidad</h1>

        <?php if (isset($success)): ?>
            <?php if ($success): ?>
                <div class="success-box">
                    <i class="fas fa-check-circle"></i> <?php echo $message; ?>
                </div>
                
                <h2>📊 Resumen de Carga</h2>
                <div class="stats">
                    <div class="row">
                        <span><i class="fas fa-plus-circle"></i> Insertados:</span>
                        <strong><?php echo $setupStats['inserted']; ?></strong>
                    </div>
                    <div class="row">
                        <span><i class="fas fa-sync"></i> Actualizados:</span>
                        <strong><?php echo $setupStats['skipped']; ?></strong>
                    </div>
                    <div class="row">
                        <span><i class="fas fa-database"></i> Total en BD:</span>
                        <strong style="font-size: 16px; color: #1565c0;"><?php echo $setupStats['total_after']; ?></strong>
                    </div>
                    <?php if (!empty($setupStats['errors'])): ?>
                        <div class="row" style="color: #d32f2f;">
                            <span><i class="fas fa-exclamation-triangle"></i> Errores:</span>
                            <strong><?php echo count($setupStats['errors']); ?></strong>
                        </div>
                    <?php endif; ?>
                </div>
                
                <?php if (!empty($setupStats['errors'])): ?>
                    <div class="error-box">
                        <strong>Errores encontrados:</strong>
                        <ul style="margin-left: 20px; margin-top: 8px;">
                            <?php foreach ($setupStats['errors'] as $error): ?>
                                <li style="margin-bottom: 4px;"><?php echo htmlspecialchars($error); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
                
                <a href="reporte_calidad.php" class="back-link"><i class="fas fa-arrow-left"></i> Volver a Reportes</a>
            <?php else: ?>
                <div class="error-box">
                    <i class="fas fa-times-circle"></i> <?php echo $message; ?>
                </div>
                <a href="javascript:history.back()" class="back-link"><i class="fas fa-arrow-left"></i> Volver</a>
            <?php endif; ?>
        <?php else: ?>
            <div class="info-box">
                <i class="fas fa-info-circle"></i>
                <strong>ℹ️ Este script carga la parametrización de Problemas de Calidad</strong><br>
                Total de problemas a cargar: <strong>15</strong>
            </div>

            <h2>📋 Problemas a Cargar</h2>
            <div class="problema-list">
                <?php foreach ($problemasCalidad as $p): ?>
                    <div class="problema-item">
                        <div class="problema-codigo"><?php echo $p['codigo']; ?></div>
                        <div class="problema-categoria"><?php echo $p['categoria']; ?></div>
                        <div class="problema-severidad severidad-<?php echo $p['severidad']; ?>">
                            <?php echo $p['severidad']; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <form method="POST">
                <h2>⚙️ Opciones</h2>
                
                <div class="form-group">
                    <label>
                        <input type="checkbox" id="cleanCheckbox" name="clean_first" value="yes">
                        <span>Limpiar tabla primero (DELETE y resetear ID)</span>
                    </label>
                </div>

                <div class="form-group">
                    <label>
                        <input type="checkbox" id="confirmCheckbox" name="confirm" value="yes" onchange="updateButtonState()">
                        <span>Confirmo que quiero <strong>CARGAR la parametrización</strong></span>
                    </label>
                </div>

                <button type="submit" id="loadBtn" class="btn-load" disabled 
                        onclick="return confirm('¿Estás seguro? Se cargarán 15 problemas de calidad.')">
                    <i class="fas fa-upload"></i> Cargar Parametrización
                </button>

                <a href="reporte_calidad.php" class="btn-cancel" style="display: block; text-align: center; text-decoration: none;">
                    <i class="fas fa-times"></i> Cancelar
                </a>
            </form>
            
            <script>
                function updateButtonState() {
                    const confirm1 = document.getElementById('confirmCheckbox').checked;
                    document.getElementById('loadBtn').disabled = !confirm1;
                }
            </script>
        <?php endif; ?>
    </div>
</body>
</html>
