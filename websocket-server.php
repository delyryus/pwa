<?php
/**
 * WebSocket Server para notificaciones push
 * Ejecutar: php websocket-server.php
 * Usado por camaristas para recibir notificaciones en tiempo real
 */

require 'vendor/autoload.php';

use Ratchet\MessageComponentInterface;
use Ratchet\ConnectionInterface;
use Ratchet\Server\IoServer;
use Ratchet\Http\HttpServer;
use Ratchet\WebSocket\WsServer;

class NotificationServer implements MessageComponentInterface {
    protected $clients;
    protected $clientData = []; // [connectionId => ['camarista_id' => X, 'dominio' => 'viaggio', ...]]
    
    public function __construct() {
        $this->clients = new \SplObjectStorage;
        echo "[WebSocket] Servidor iniciado\n";
    }
    
    public function onOpen(ConnectionInterface $conn) {
        $this->clients->attach($conn);
        $connId = $conn->resourceId;
        
        echo "[CONNECT] Camarista conectado. ID conexión: {$connId}\n";
        
        // Dar la bienvenida
        $conn->send(json_encode([
            'type' => 'connect',
            'message' => 'Conectado al servidor de notificaciones',
            'timestamp' => date('Y-m-d H:i:s')
        ]));
    }
    
    public function onMessage(ConnectionInterface $from, $msg) {
        try {
            $data = json_decode($msg, true);
            
            if (!$data || !isset($data['type'])) {
                $from->send(json_encode(['error' => 'Mensaje inválido']));
                return;
            }
            
            switch ($data['type']) {
                case 'register':
                    // Camarista se registra: { "type": "register", "camarista_id": 5, "dominio": "viaggio" }
                    $this->handleRegister($from, $data);
                    break;
                    
                case 'ping':
                    // Mantener conexión viva
                    $from->send(json_encode(['type' => 'pong', 'timestamp' => date('Y-m-d H:i:s')]));
                    break;
                    
                case 'notify':
                    // Servidor envía notificación (uso interno)
                    $this->handleNotify($from, $data);
                    break;
                    
                default:
                    $from->send(json_encode(['error' => 'Tipo desconocido: ' . $data['type']]));
            }
        } catch (Exception $e) {
            echo "[ERROR] {$e->getMessage()}\n";
            $from->send(json_encode(['error' => $e->getMessage()]));
        }
    }
    
    protected function handleRegister(ConnectionInterface $conn, $data) {
        $connId = $conn->resourceId;
        $camarista_id = $data['camarista_id'] ?? null;
        $dominio = $data['dominio'] ?? 'default';
        
        if (!$camarista_id) {
            $conn->send(json_encode(['error' => 'camarista_id requerido']));
            return;
        }
        
        // Guardar datos de la conexión
        $this->clientData[$connId] = [
            'camarista_id' => $camarista_id,
            'dominio' => $dominio,
            'connected_at' => date('Y-m-d H:i:s'),
            'connection' => $conn
        ];
        
        echo "[REGISTER] Camarista {$camarista_id} del dominio '{$dominio}' registrado en conexión {$connId}\n";
        
        // Confirmar registro
        $conn->send(json_encode([
            'type' => 'registered',
            'camarista_id' => $camarista_id,
            'dominio' => $dominio,
            'message' => 'Registrado correctamente - recibirás notificaciones'
        ]));
    }
    
    protected function handleNotify(ConnectionInterface $from, $data) {
        // Endpoint interno para enviar notificaciones
        // { "type": "notify", "camarista_id": 5, "title": "...", "body": "..." }
        
        $camarista_id = $data['camarista_id'] ?? null;
        $dominio = $data['dominio'] ?? 'default';
        $title = $data['title'] ?? 'Notificación';
        $body = $data['body'] ?? '';
        
        if (!$camarista_id) {
            $from->send(json_encode(['error' => 'camarista_id requerido']));
            return;
        }
        
        $sent = 0;
        foreach ($this->clientData as $connId => $client) {
            if ($client['camarista_id'] == $camarista_id && 
                $client['dominio'] == $dominio &&
                $client['connection'] != $from) {
                
                $client['connection']->send(json_encode([
                    'type' => 'notification',
                    'title' => $title,
                    'body' => $body,
                    'timestamp' => date('Y-m-d H:i:s')
                ]));
                $sent++;
            }
        }
        
        echo "[NOTIFY] Enviada notificación a {$sent} cliente(s) del camarista {$camarista_id}\n";
        
        $from->send(json_encode([
            'type' => 'notify_status',
            'sent' => $sent,
            'camarista_id' => $camarista_id
        ]));
    }
    
    public function onClose(ConnectionInterface $conn) {
        $connId = $conn->resourceId;
        
        if (isset($this->clientData[$connId])) {
            $camarista_id = $this->clientData[$connId]['camarista_id'];
            unset($this->clientData[$connId]);
            echo "[DISCONNECT] Camarista {$camarista_id} desconectado (conexión {$connId})\n";
        }
        
        $this->clients->detach($conn);
    }
    
    public function onError(ConnectionInterface $conn, Exception $e) {
        echo "[ERROR] {$e->getMessage()}\n";
        $conn->close();
    }
}

// ===== CONFIGURACIÓN DEL SERVIDOR =====
$port = 8080;
$host = '0.0.0.0';

echo "========================================\n";
echo "WebSocket Server iniciando...\n";
echo "Host: {$host}:{$port}\n";
echo "========================================\n";

$server = IoServer::factory(
    new HttpServer(
        new WsServer(
            new NotificationServer()
        )
    ),
    $port,
    $host
);

$server->run();
?>
