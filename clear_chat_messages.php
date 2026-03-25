<?php
/**
 * Script para limpiar todos los mensajes del sistema de chats
 * ADVERTENCIA: Esta acción es irreversible
 */

require_once __DIR__ . '/includes/Auth.php';
require_once __DIR__ . '/includes/Database.php';

$auth = Auth::getInstance();
$auth->requireAuth('login.php');

// Solo admins pueden ejecutar esta acción
if (!$auth->isAdmin()) {
    header('Location: index.php');
    exit;
}

$db = Database::getInstance();

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Limpiar Mensajes de Chat</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet"/>
    <style>
        :root {
            --primary: #1a237e;
            --primary-light: #3949ab;
            --danger: #dc3545;
            --success: #28a745;
            --border: #e0e0e0;
        }
        
        body {
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            background: #f5f7fa;
            padding: 20px;
            min-height: 100vh;
        }
        
        .container {
            max-width: 600px;
            margin: 40px auto;
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            padding: 30px;
        }
        
        .header {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 2px solid var(--border);
        }
        
        .header i {
            font-size: 32px;
            color: var(--danger);
        }
        
        .header h1 {
            margin: 0;
            font-size: 24px;
            color: var(--primary);
        }
        
        .warning-box {
            background: #fff3cd;
            border: 1px solid #ffc107;
            border-radius: 6px;
            padding: 15px;
            margin-bottom: 20px;
            color: #856404;
        }
        
        .warning-box strong {
            display: block;
            margin-bottom: 8px;
        }
        
        .stats {
            background: #f8f9fc;
            border-radius: 6px;
            padding: 15px;
            margin-bottom: 20px;
        }
        
        .stat-item {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            border-bottom: 1px solid var(--border);
        }
        
        .stat-item:last-child {
            border-bottom: none;
        }
        
        .stat-label {
            color: #666;
            font-weight: 500;
        }
        
        .stat-value {
            color: var(--primary);
            font-weight: bold;
        }
        
        .button-group {
            display: flex;
            gap: 10px;
            margin-top: 20px;
        }
        
        button {
            flex: 1;
            padding: 12px;
            border: none;
            border-radius: 6px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .btn-cancel {
            background: #6c757d;
            color: white;
        }
        
        .btn-cancel:hover {
            background: #5a6268;
        }
        
        .btn-delete {
            background: var(--danger);
            color: white;
        }
        
        .btn-delete:hover {
            background: #c82333;
        }
        
        .alert {
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 20px;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <i class="fas fa-trash-alt"></i>
            <h1>Limpiar Sistema de Chats</h1>
        </div>
        
        <?php if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm'])): ?>
            <?php
            try {
                // Comenzar transacción
                $db->query("START TRANSACTION");
                
                // Contar registros antes de eliminar
                $countMensajes = $db->fetchOne("SELECT COUNT(*) as total FROM mensajes")['total'];
                $countConversaciones = $db->fetchOne("SELECT COUNT(*) as total FROM conversaciones")['total'];
                $countNotificaciones = $db->fetchOne("SELECT COUNT(*) as total FROM notificaciones_chat")['total'];
                
                // Eliminar en orden de dependencias
                $db->query("DELETE FROM notificaciones_chat");
                $db->query("DELETE FROM mensajes");
                $db->query("DELETE FROM conversaciones");
                
                // Confirmar transacción
                $db->query("COMMIT");
            ?>
                <div class="alert alert-success">
                    <strong><i class="fas fa-check-circle"></i> ¡Operación completada exitosamente!</strong>
                    <br><br>
                    Se han eliminado:
                    <ul style="margin: 10px 0 0 20px;">
                        <li><?php echo $countMensajes; ?> mensajes</li>
                        <li><?php echo $countConversaciones; ?> conversaciones</li>
                        <li><?php echo $countNotificaciones; ?> notificaciones de chat</li>
                    </ul>
                </div>
            <?php } catch (Throwable $e) { 
                $db->query("ROLLBACK");
            ?>
                <div class="alert alert-error">
                    <strong><i class="fas fa-exclamation-circle"></i> Error al limpiar los mensajes:</strong>
                    <br><?php echo htmlspecialchars($e->getMessage()); ?>
                </div>
            <?php } ?>
            
            <div class="button-group">
                <a href="chats.php" class="btn-cancel" style="text-decoration: none; display: flex; align-items: center; justify-content: center;">
                    <i class="fas fa-comments" style="margin-right: 8px;"></i> Volver a Chats
                </a>
            </div>
        <?php else: ?>
            <div class="warning-box">
                <strong><i class="fas fa-exclamation-triangle"></i> Advertencia importante</strong>
                Esta acción eliminará TODOS los mensajes, conversaciones y notificaciones del sistema de chats.
                <br><br>
                <strong style="color: var(--danger);">Esta operación es IRREVERSIBLE.</strong>
            </div>
            
            <div class="stats">
                <?php
                $countMensajes = $db->fetchOne("SELECT COUNT(*) as total FROM mensajes")['total'];
                $countConversaciones = $db->fetchOne("SELECT COUNT(*) as total FROM conversaciones")['total'];
                $countNotificaciones = $db->fetchOne("SELECT COUNT(*) as total FROM notificaciones_chat")['total'];
                ?>
                <div class="stat-item">
                    <span class="stat-label"><i class="fas fa-envelope"></i> Mensajes:</span>
                    <span class="stat-value"><?php echo $countMensajes; ?></span>
                </div>
                <div class="stat-item">
                    <span class="stat-label"><i class="fas fa-comments"></i> Conversaciones:</span>
                    <span class="stat-value"><?php echo $countConversaciones; ?></span>
                </div>
                <div class="stat-item">
                    <span class="stat-label"><i class="fas fa-bell"></i> Notificaciones:</span>
                    <span class="stat-value"><?php echo $countNotificaciones; ?></span>
                </div>
            </div>
            
            <form method="POST">
                <div class="button-group">
                    <a href="chats.php" class="btn-cancel" style="text-decoration: none; display: flex; align-items: center; justify-content: center;">
                        <i class="fas fa-times" style="margin-right: 8px;"></i> Cancelar
                    </a>
                    <button type="submit" name="confirm" value="1" class="btn-delete">
                        <i class="fas fa-trash-alt" style="margin-right: 8px;"></i> Limpiar Todo
                    </button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</body>
</html>
