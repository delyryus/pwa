<?php
/**
 * websocket-server-pure.php
 * Servidor WebSocket en PHP PURO (sin dependencias externas)
 * Escucha en puerto 8080
 * Ejecutar con: php websocket-server-pure.php
 */

set_time_limit(0);
error_reporting(E_ALL);
ini_set('display_errors', 1);

class WebSocketServer {
    private $host = '0.0.0.0';
    private $port = 8080;
    private $socket = null;
    private $clients = []; // [resourceId => connection_info]
    private $clientData = []; // [resourceId => ['camarista_id' => X, 'dominio' => 'viaggio']]
    
    public function __construct($port = 8080) {
        $this->port = $port;
    }
    
    public function start() {
        $this->socket = socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
        
        if (!$this->socket) {
            die("Error al crear socket: " . socket_strerror(socket_last_error()) . "\n");
        }
        
        socket_set_option($this->socket, SOL_SOCKET, SO_REUSEADDR, 1);
        
        if (!socket_bind($this->socket, $this->host, $this->port)) {
            die("Error al hacer bind: " . socket_strerror(socket_last_error()) . "\n");
        }
        
        if (!socket_listen($this->socket, 100)) {
            die("Error al escuchar: " . socket_strerror(socket_last_error()) . "\n");
        }
        
        echo "==============================================\n";
        echo "WebSocket Server iniciando\n";
        echo "Escuchando en: ws://localhost:{$this->port}\n";
        echo "==============================================\n\n";
        
        socket_set_nonblock($this->socket);
        
        while (true) {
            $this->handleConnections();
            $this->handleMessages();
            usleep(100000); // 100ms delay para no saturar CPU
        }
    }
    
    private function handleConnections() {
        $newSocket = @socket_accept($this->socket);
        
        if ($newSocket !== false) {
            $resourceId = (int)$newSocket;
            $this->clients[$resourceId] = [
                'socket' => $newSocket,
                'handshake' => false,
                'buffer' => ''
            ];
            
            echo "[NUEVA CONEXIÓN] ID: {$resourceId}\n";
        }
    }
    
    private function handleMessages() {
        foreach ($this->clients as $resourceId => $clientInfo) {
            $socket = $clientInfo['socket'];
            $buffer = $clientInfo['buffer'];
            
            $data = @socket_read($socket, 4096, PHP_NORMAL_READ);
            
            if ($data === false) {
                continue;
            }
            
            if (empty($data)) {
                // Conexión cerrada
                $this->closeConnection($resourceId);
                continue;
            }
            
            $buffer .= $data;
            
            if (!$clientInfo['handshake']) {
                // Realizar handshake WebSocket
                if ($this->performHandshake($resourceId, $buffer)) {
                    $this->clients[$resourceId]['handshake'] = true;
                    $this->clients[$resourceId]['buffer'] = '';
                    echo "[HANDSHAKE] Completado para ID: {$resourceId}\n";
                }
            } else {
                // Procesar mensajes WebSocket
                $this->processFrames($resourceId, $buffer);
                $this->clients[$resourceId]['buffer'] = '';
            }
        }
    }
    
    private function performHandshake($resourceId, $buffer) {
        if (strpos($buffer, "\r\n\r\n") === false) {
            return false;
        }
        
        if (!preg_match('/Sec-WebSocket-Key: (.*)\r\n/', $buffer, $matches)) {
            return false;
        }
        
        $key = trim($matches[1]);
        $acceptKey = base64_encode(pack('H*', sha1($key . '258EAFA5-E914-47DA-95CA-C5AB0DC85B11')));
        
        $response = "HTTP/1.1 101 Switching Protocols\r\n";
        $response .= "Upgrade: websocket\r\n";
        $response .= "Connection: Upgrade\r\n";
        $response .= "Sec-WebSocket-Accept: {$acceptKey}\r\n";
        $response .= "\r\n";
        
        socket_write($this->clients[$resourceId]['socket'], $response, strlen($response));
        
        return true;
    }
    
    private function processFrames($resourceId, &$buffer) {
        while (strlen($buffer) >= 2) {
            $fin = (ord($buffer[0]) & 0x80) >> 7;
            $opcode = ord($buffer[0]) & 0x0f;
            $masked = (ord($buffer[1]) & 0x80) >> 7;
            $payloadLength = ord($buffer[1]) & 0x7f;
            
            $headerLength = 2;
            
            if ($payloadLength == 126) {
                if (strlen($buffer) < 4) break;
                $payloadLength = unpack('n', substr($buffer, 2, 2))[1];
                $headerLength = 4;
            } elseif ($payloadLength == 127) {
                if (strlen($buffer) < 10) break;
                $payloadLength = unpack('J', substr($buffer, 2, 8))[1];
                $headerLength = 10;
            }
            
            if ($masked) {
                $headerLength += 4;
            }
            
            $frameLength = $headerLength + $payloadLength;
            
            if (strlen($buffer) < $frameLength) {
                break;
            }
            
            $payload = substr($buffer, $headerLength, $payloadLength);
            
            if ($masked) {
                $maskingKey = substr($buffer, $headerLength - 4, 4);
                $payload = $this->unmask($payload, $maskingKey);
            }
            
            $buffer = substr($buffer, $frameLength);
            
            // Procesar mensaje
            if ($opcode == 1) { // TEXT frame
                $this->handleMessage($resourceId, $payload);
            } elseif ($opcode == 8) { // CLOSE frame
                $this->closeConnection($resourceId);
                return;
            }
        }
    }
    
    private function unmask($payload, $maskingKey) {
        $unmasked = '';
        for ($i = 0; $i < strlen($payload); $i++) {
            $unmasked .= chr(ord($payload[$i]) ^ ord($maskingKey[$i % 4]));
        }
        return $unmasked;
    }
    
    private function handleMessage($resourceId, $msg) {
        $data = json_decode($msg, true);
        
        if (!$data || !isset($data['type'])) {
            echo "[ERROR] Mensaje JSON inválido del cliente {$resourceId}\n";
            return;
        }
        
        $type = $data['type'];
        
        switch ($type) {
            case 'register':
                $this->handleRegister($resourceId, $data);
                break;
            case 'notify':
                $this->handleNotify($resourceId, $data);
                break;
            case 'ping':
                $this->handlePing($resourceId);
                break;
            default:
                echo "[ERROR] Tipo desconocido: {$type}\n";
        }
    }
    
    private function handleRegister($resourceId, $data) {
        $camaristaId = $data['camarista_id'] ?? null;
        $dominio = $data['dominio'] ?? 'viaggio';
        
        if (!$camaristaId) {
            echo "[REGISTER] Error: camarista_id requerido\n";
            return;
        }
        
        $this->clientData[$resourceId] = [
            'camarista_id' => $camaristaId,
            'dominio' => $dominio,
            'registered_at' => date('Y-m-d H:i:s')
        ];
        
        echo "[REGISTER] Camarista {$camaristaId} (dominio: {$dominio}) registrado\n";
        
        // Confirmar registro
        $response = [
            'type' => 'registered',
            'camarista_id' => $camaristaId,
            'timestamp' => date('Y-m-d H:i:s')
        ];
        
        $this->sendMessage($resourceId, json_encode($response));
    }
    
    private function handleNotify($resourceId, $data) {
        $camaristaId = $data['camarista_id'] ?? null;
        $title = $data['title'] ?? 'Notificación';
        $body = $data['body'] ?? '';
        
        if (!$camaristaId) {
            echo "[NOTIFY] Error: camarista_id requerido\n";
            return;
        }
        
        $count = 0;
        foreach ($this->clientData as $cId => $clientInfo) {
            if ($clientInfo['camarista_id'] == $camaristaId) {
                $notification = [
                    'type' => 'notification',
                    'title' => $title,
                    'body' => $body,
                    'data' => $data['data'] ?? [],
                    'timestamp' => date('Y-m-d H:i:s')
                ];
                
                if ($this->sendMessage($cId, json_encode($notification))) {
                    $count++;
                    echo "[NOTIFY] Enviado a camarista {$camaristaId} (conexión {$cId})\n";
                }
            }
        }
        
        if ($count == 0) {
            echo "[NOTIFY] Camarista {$camaristaId} no conectado\n";
        }
    }
    
    private function handlePing($resourceId) {
        $response = ['type' => 'pong', 'timestamp' => date('Y-m-d H:i:s')];
        $this->sendMessage($resourceId, json_encode($response));
    }
    
    private function sendMessage($resourceId, $message) {
        if (!isset($this->clients[$resourceId])) {
            return false;
        }
        
        $socket = $this->clients[$resourceId]['socket'];
        
        // Construir frame WebSocket
        $frame = chr(0x81); // FIN + TEXT opcode
        
        $length = strlen($message);
        
        if ($length < 126) {
            $frame .= chr($length);
        } elseif ($length < 65536) {
            $frame .= chr(126) . pack('n', $length);
        } else {
            $frame .= chr(127) . pack('J', $length);
        }
        
        $frame .= $message;
        
        $written = @socket_write($socket, $frame, strlen($frame));
        
        if ($written === false) {
            $this->closeConnection($resourceId);
            return false;
        }
        
        return true;
    }
    
    private function closeConnection($resourceId) {
        if (isset($this->clients[$resourceId])) {
            $socket = $this->clients[$resourceId]['socket'];
            @socket_close($socket);
            unset($this->clients[$resourceId]);
        }
        
        if (isset($this->clientData[$resourceId])) {
            $camaristaId = $this->clientData[$resourceId]['camarista_id'];
            unset($this->clientData[$resourceId]);
            echo "[DESCONEXIÓN] Camarista {$camaristaId} desconectado\n";
        }
    }
}

// Iniciar servidor
$server = new WebSocketServer(8080);
$server->start();
