<?php
/**
 * reset-asignaciones.php
 * Script para limpiar completamente el circuito de asignaciones e inspecciones
 * Limpia: Asignaciones, Inspecciones
 * NO limpia: Problemas de Calidad (tabla de parametrización)
 * Resetea todos los IDs a 1
 * ADVERTENCIA: Esto elimina TODOS los registros de asignaciones e inspecciones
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

// Si es POST, ejecutar el reset
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm']) && $_POST['confirm'] === 'yes') {
    try {
        // Tabla de asignaciones - verificar si existe
        $asignacionesExists = false;
        try {
            $countBefore = $db->fetchOne("SELECT COUNT(*) as total FROM asignaciones");
            $asignacionesExists = true;
            $asignacionesBefore = $countBefore['total'] ?? 0;
        } catch (Exception $e) {
            $asignacionesBefore = 0;
        }
        
        // Tabla de inspecciones - verificar si existe
        $inspeccionesExists = false;
        try {
            $countIns = $db->fetchOne("SELECT COUNT(*) as total FROM inspecciones_calidad");
            $inspeccionesExists = true;
            $inspeccionesBefore = $countIns['total'] ?? 0;
        } catch (Exception $e) {
            $inspeccionesBefore = 0;
        }
        
        // Tabla de problemas de calidad - NO se limpia (es parametrización)
        $problemasExists = false;
        $problemasBefore = 0;
        
        // ==============================
        // ELIMINAR REGISTROS
        // ==============================
        
        // Nota: problemas_calidad NO se elimina (es tabla de parametrización)
        
        // Luego eliminar inspecciones (que puede referenciar asignaciones)
        if ($inspeccionesExists) {
            @$db->execute("DELETE FROM inspecciones_calidad");
        }
        
        // Finalmente eliminar asignaciones
        if ($asignacionesExists) {
            @$db->execute("DELETE FROM asignaciones");
        }
        
        // ==============================
        // RESETEAR AUTO_INCREMENT
        // ==============================
        
        if ($asignacionesExists) {
            @$db->execute("ALTER TABLE asignaciones AUTO_INCREMENT = 1");
        }
        if ($inspeccionesExists) {
            @$db->execute("ALTER TABLE inspecciones_calidad AUTO_INCREMENT = 1");
        }
        
        // ==============================
        // CONFIRMAR RESULTADOS
        // ==============================
        
        $asignacionesAfter = 0;
        $inspeccionesAfter = 0;
        
        if ($asignacionesExists) {
            $result = $db->fetchOne("SELECT COUNT(*) as total FROM asignaciones");
            $asignacionesAfter = $result['total'] ?? 0;
        }
        
        if ($inspeccionesExists) {
            $result = $db->fetchOne("SELECT COUNT(*) as total FROM inspecciones_calidad");
            $inspeccionesAfter = $result['total'] ?? 0;
        }
        
        // ==============================
        // LOG
        // ==============================
        
        $logMessage = "[" . date('Y-m-d H:i:s') . "] Reset del circuito (asignaciones e inspecciones):\n";
        if ($asignacionesExists) {
            $logMessage .= "  - Asignaciones: {$asignacionesBefore} eliminadas, ID reseteado\n";
        }
        if ($inspeccionesExists) {
            $logMessage .= "  - Inspecciones: {$inspeccionesBefore} eliminadas, ID reseteado\n";
        }
        $logMessage .= "  - Problemas de calidad: NO se modifica (tabla de parametrización)\n";
        
        @file_put_contents(__DIR__ . '/logs/reset-operations.log', $logMessage, FILE_APPEND);
        
        $success = true;
        $totalEliminados = $asignacionesBefore + $inspeccionesBefore;
        $message = "✅ Reset completado: se eliminaron {$totalEliminados} registros. IDs reseteados. Parametrización intacta.";
        
        $resetStats = array(
            'asignaciones_eliminadas' => $asignacionesBefore,
            'inspecciones_eliminadas' => $inspeccionesBefore,
            'total_eliminados' => $totalEliminados
        );
        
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
    <title>Limpiar Circuito - Asignaciones</title>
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
            color: #d32f2f; 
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
        .warning-box {
            background: #f8d7da;
            border-left: 4px solid #dc3545;
            padding: 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            color: #721c24;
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
        .table-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 12px;
            background: #f5f5f5;
            border-radius: 6px;
            margin-bottom: 10px;
            font-size: 14px;
        }
        .table-name {
            display: flex;
            align-items: center;
            gap: 8px;
            font-weight: 600;
            color: #333;
        }
        .table-count {
            background: #ff9800;
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        .table-count.zero {
            background: #ccc;
        }
        form { margin-top: 20px; }
        .form-group { margin-bottom: 16px; }
        label { 
            display: block; 
            margin-bottom: 8px; 
            font-weight: 600;
            color: #333;
        }
        input[type="checkbox"] { 
            width: 18px; 
            height: 18px;
            cursor: pointer;
            margin-right: 8px;
        }
        .checkbox-label {
            display: flex;
            align-items: center;
            cursor: pointer;
            color: #333;
            padding: 8px;
            border-radius: 6px;
            transition: background 0.2s;
        }
        .checkbox-label:hover {
            background: #f0f0f0;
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
        .btn-reset {
            background: #dc3545;
            color: white;
        }
        .btn-reset:hover:not(:disabled) {
            background: #c82333;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(220, 53, 69, 0.3);
        }
        .btn-reset:disabled {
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
            color: #667eea;
            text-decoration: none;
            font-weight: 600;
        }
        .back-link:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1><i class="fas fa-broom"></i> Limpiar Circuito (Asignaciones e Inspecciones)</h1>

        <?php if (isset($success)): ?>
            <?php if ($success): ?>
                <div class="success-box">
                    <i class="fas fa-check-circle"></i> <?php echo $message; ?>
                </div>
                
                <h2>📊 Resumen de Limpieza</h2>
                <div class="stats">
                    <?php if ($resetStats['asignaciones_eliminadas'] > 0): ?>
                        <div class="row">
                            <span><i class="fas fa-clipboard-list"></i> Asignaciones eliminadas:</span>
                            <strong><?php echo $resetStats['asignaciones_eliminadas']; ?></strong>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($resetStats['inspecciones_eliminadas'] > 0): ?>
                        <div class="row">
                            <span><i class="fas fa-magnifying-glass"></i> Inspecciones eliminadas:</span>
                            <strong><?php echo $resetStats['inspecciones_eliminadas']; ?></strong>
                        </div>
                    <?php endif; ?>
                    
                    <div class="row" style="border-top: 2px solid #1565c0; margin-top: 10px; padding-top: 10px;">
                        <span><strong><i class="fas fa-sum"></i> Total eliminado:</strong></span>
                        <strong style="font-size: 16px;"><?php echo $resetStats['total_eliminados']; ?></strong>
                    </div>
                </div>
                
                <div class="info-box">
                    ✅ Asignaciones e Inspecciones: eliminadas y reseteadas<br>
                    ✅ Problemas de Calidad: preservado (parametrización)<br>
                    ✅ El circuito está listo para empezar nuevamente
                </div>
                
                <a href="assignments.php" class="back-link"><i class="fas fa-arrow-left"></i> Volver a Asignaciones</a>
            <?php else: ?>
                <div class="error-box">
                    <i class="fas fa-times-circle"></i> <?php echo $message; ?>
                </div>
                <a href="javascript:history.back()" class="back-link"><i class="fas fa-arrow-left"></i> Volver</a>
            <?php endif; ?>
        <?php else: ?>
            <div class="warning-box">
                <i class="fas fa-exclamation-triangle"></i>
                <strong>⚠️ ADVERTENCIA</strong><br>
                Esta acción <strong>ELIMINARÁ PERMANENTEMENTE</strong> asignaciones e inspecciones.<br>
                <strong>NO elimina</strong> la tabla de parametrización (Problemas de Calidad).<br>
                <strong>NO SE PUEDE DESHACER.</strong>
            </div>

            <h2>📋 Estado Actual del Sistema</h2>
            <div class="stats">
                <?php
                // Obtener conteos
                $countAsg = 0;
                $countInsp = 0;
                $countProb = 0;
                
                try {
                    $result = $db->fetchOne("SELECT COUNT(*) as total FROM asignaciones");
                    $countAsg = $result['total'] ?? 0;
                } catch (Exception $e) {}
                
                try {
                    $result = $db->fetchOne("SELECT COUNT(*) as total FROM inspecciones_calidad");
                    $countInsp = $result['total'] ?? 0;
                } catch (Exception $e) {}
                
                try {
                    $result = $db->fetchOne("SELECT COUNT(*) as total FROM problemas_calidad");
                    $countProb = $result['total'] ?? 0;
                } catch (Exception $e) {}
                
                $totalRecords = $countAsg + $countInsp;
                ?>
                
                <div class="table-item">
                    <div class="table-name">
                        <i class="fas fa-clipboard-list"></i> Asignaciones
                    </div>
                    <div class="table-count <?php echo $countAsg === 0 ? 'zero' : ''; ?>">
                        <?php echo $countAsg; ?> registros
                    </div>
                </div>
                
                <div class="table-item">
                    <div class="table-name">
                        <i class="fas fa-magnifying-glass"></i> Inspecciones de Calidad
                    </div>
                    <div class="table-count <?php echo $countInsp === 0 ? 'zero' : ''; ?>">
                        <?php echo $countInsp; ?> registros
                    </div>
                </div>
                
                <div class="table-item">
                    <div class="table-name">
                        <i class="fas fa-lock"></i> Problemas de Calidad (Parametrización)
                    </div>
                    <div class="table-count" style="background: #4caf50;">
                        <?php echo $countProb; ?> registros (PROTEGIDO)
                    </div>
                </div>
                
                <div style="text-align: center; margin-top: 12px; padding-top: 12px; border-top: 2px solid #bbdefb;">
                    <strong style="font-size: 16px; color: #d32f2f;">
                        A eliminar: <?php echo $totalRecords; ?> registros
                    </strong>
                </div>
            </div>

            <form method="POST">
                <h2>🔐 Confirmación de Seguridad</h2>
                
                <div class="form-group">
                    <label class="checkbox-label">
                        <input type="checkbox" id="confirmCheckbox" name="understand" value="yes" 
                               onchange="updateButtonState()">
                        <span>Entiendo que se eliminarán <strong>TODOS</strong> los registros</span>
                    </label>
                </div>

                <div class="form-group">
                    <label class="checkbox-label">
                        <input type="checkbox" id="confirmRealCheckbox" name="really" value="yes"
                               onchange="updateButtonState()">
                        <span>Realmente quiero <strong>BORRAR TODO Y RESETEAR IDS</strong></span>
                    </label>
                </div>
                
                <div class="form-group">
                    <label class="checkbox-label">
                        <input type="checkbox" id="confirmFinalCheckbox" name="final" value="yes"
                               onchange="updateButtonState()">
                        <span>Confirmo que he hecho backup de los datos importantes</span>
                    </label>
                </div>

                <button type="submit" id="confirmBtn" class="btn-reset" disabled 
                        onclick="return confirm('⚠️ ÚLTIMA OPORTUNIDAD: ¿Estás 100% seguro? Esta acción NO SE PUEDE DESHACER.')">
                    <i class="fas fa-trash-alt"></i> Ejecutar Limpieza Completa
                </button>

                <input type="hidden" name="confirm" value="yes">

                <a href="assignments.php" class="btn-cancel" style="display: block; text-align: center; text-decoration: none;">
                    <i class="fas fa-times"></i> Cancelar
                </a>
            </form>
            
            <script>
                function updateButtonState() {
                    const confirm1 = document.getElementById('confirmCheckbox').checked;
                    const confirm2 = document.getElementById('confirmRealCheckbox').checked;
                    const confirm3 = document.getElementById('confirmFinalCheckbox').checked;
                    document.getElementById('confirmBtn').disabled = !(confirm1 && confirm2 && confirm3);
                }
            </script>
        <?php endif; ?>
    </div>
</body>
</html>

