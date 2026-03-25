<?php
/**
 * Clase ChatService
 * Gestiona toda la lógica de chats y mensajes
 */

require_once __DIR__ . '/Database.php';

class ChatService {
    private $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    /**
     * Verificar si dos usuarios pueden chatear
     * Supervisores/Admins pueden chatear con cualquiera
     * Camaristas/Mantenimiento solo pueden chatear con Supervisores/Admins
     */
    public function puedeChat($usuario1_id, $usuario2_id) {
        $user1 = $this->db->fetchOne("
            SELECT u.id, r.nombre as rol 
            FROM usuarios u 
            JOIN roles r ON u.rol_id = r.id 
            WHERE u.id = ?
        ", [$usuario1_id]);

        $user2 = $this->db->fetchOne("
            SELECT u.id, r.nombre as rol 
            FROM usuarios u 
            JOIN roles r ON u.rol_id = r.id 
            WHERE u.id = ?
        ", [$usuario2_id]);

        if (!$user1 || !$user2) {
            return false;
        }

        $rolesPermitidos = ['admin', 'supervisor'];
        
        // Si ambos son admin/supervisor, pueden chatear
        if (in_array($user1['rol'], $rolesPermitidos) && in_array($user2['rol'], $rolesPermitidos)) {
            return true;
        }

        // Si uno es admin/supervisor y el otro no, pueden chatear
        if ((in_array($user1['rol'], $rolesPermitidos) && !in_array($user2['rol'], $rolesPermitidos)) ||
            (in_array($user2['rol'], $rolesPermitidos) && !in_array($user1['rol'], $rolesPermitidos))) {
            return true;
        }

        // Camaristas y mantenimiento no pueden chatear entre sí
        return false;
    }

    /**
     * Obtener o crear conversación
     */
    public function obtenerOCrearConversacion($usuario1_id, $usuario2_id, $hotel_id) {
        if (!$this->puedeChat($usuario1_id, $usuario2_id)) {
            return null;
        }

        // Validar hotel_id
        if (empty($hotel_id)) {
            throw new Exception("Hotel ID es requerido para crear conversación");
        }

        // Normalizar IDs (el menor va primero)
        $id1 = min($usuario1_id, $usuario2_id);
        $id2 = max($usuario1_id, $usuario2_id);

        $conversacion = $this->db->fetchOne("
            SELECT * FROM conversaciones 
            WHERE usuario1_id = ? AND usuario2_id = ? AND hotel_id = ?
            LIMIT 1
        ", [$id1, $id2, $hotel_id]);

        if ($conversacion) {
            return $conversacion;
        }

        // Crear nueva conversación
        try {
            $this->db->execute("
                INSERT INTO conversaciones (usuario1_id, usuario2_id, hotel_id, fecha_creacion, ultima_actividad, activa)
                VALUES (?, ?, ?, NOW(), NOW(), 1)
            ", [$id1, $id2, $hotel_id]);
        } catch (Exception $e) {
            throw new Exception("Error al crear conversación: " . $e->getMessage());
        }

        return $this->db->fetchOne("
            SELECT * FROM conversaciones 
            WHERE usuario1_id = ? AND usuario2_id = ? AND hotel_id = ?
            LIMIT 1
        ", [$id1, $id2, $hotel_id]);
    }

    /**
     * Enviar mensaje
     */
    public function enviarMensaje($conversacion_id, $remitente_id, $contenido, $tipo = 'texto', $ruta_archivo = null) {
        // Verificar que el remitente está en la conversación
        $conversacion = $this->db->fetchOne("
            SELECT * FROM conversaciones WHERE id = ?
        ", [$conversacion_id]);

        if (!$conversacion || 
            ($conversacion['usuario1_id'] != $remitente_id && $conversacion['usuario2_id'] != $remitente_id)) {
            return ['error' => 'No autorizado'];
        }

        // Insertar mensaje y obtener el ID
        $this->db->execute("
            INSERT INTO mensajes (conversacion_id, remitente_id, contenido, tipo, ruta_archivo, fecha_envio, leido)
            VALUES (?, ?, ?, ?, ?, NOW(), 0)
        ", [$conversacion_id, $remitente_id, $contenido, $tipo, $ruta_archivo]);

        // Obtener el último ID insertado usando PDO
        $mensaje_id = $this->db->getConnection()->lastInsertId();

        // Actualizar fecha de última actividad
        $this->db->execute("
            UPDATE conversaciones SET ultima_actividad = NOW() WHERE id = ?
        ", [$conversacion_id]);

        // Crear notificación para el otro usuario
        $otro_usuario_id = ($conversacion['usuario1_id'] == $remitente_id) 
            ? $conversacion['usuario2_id'] 
            : $conversacion['usuario1_id'];

        $this->db->execute("
            INSERT INTO notificaciones_chat (usuario_id, conversacion_id, mensaje_id, tipo, leida)
            VALUES (?, ?, ?, 'nuevo_mensaje', 0)
        ", [$otro_usuario_id, $conversacion_id, $mensaje_id]);

        $mensaje = $this->db->fetchOne("
            SELECT m.*, u.nombre, u.apellido 
            FROM mensajes m
            JOIN usuarios u ON m.remitente_id = u.id
            WHERE m.id = ?
        ", [$mensaje_id]);

        // Enviar notificación push asincronamente
        $this->enviarNotificacionPush($otro_usuario_id, $conversacion_id, $contenido, $remitente_id);

        return $mensaje;
    }

    /**
     * Enviar notificación push cuando hay nuevo mensaje
     */
    private function enviarNotificacionPush($usuario_id, $conversacion_id, $contenido, $remitente_id) {
        try {
            // Obtener datos del remitente
            $remitente = $this->db->fetchOne("
                SELECT u.nombre, u.apellido FROM usuarios u WHERE u.id = ?
            ", [$remitente_id]);

            if (!$remitente) return;

            $from = $remitente['nombre'] . ' ' . $remitente['apellido'];
            $preview = substr($contenido, 0, 100);

            // Enviar push notification de forma asincronizada (no bloqueante)
            // En versión de producción, usar una cola de mensajes (RabbitMQ, Redis, etc)
            // Por ahora, llamar la API de forma no bloqueante
            $this->enviarPushAsincrono($usuario_id, $conversacion_id, $contenido, $from);
        } catch (Exception $e) {
            // Log de error pero no detener la operación
            error_log('Error enviando notificación push: ' . $e->getMessage());
        }
    }

    /**
     * Enviar push de forma asincronizada (sin bloquear)
     */
    private function enviarPushAsincrono($usuario_id, $conversacion_id, $contenido, $from) {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => 'http://localhost/housekeepingv2/api/chat/send-push-notification.php',
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode([
                'usuario_id' => $usuario_id,
                'conversacion_id' => $conversacion_id,
                'contenido' => $contenido,
                'from' => $from
            ]),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_CONNECTTIMEOUT => 5
        ]);

        // Ejecutar y loguear resultado para debug
        $result = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        // curl_close() no es necesario en PHP 8.0+

        // Log para debug
        if ($error || $httpCode != 200) {
            error_log("Push notification error: HTTP $httpCode, Error: $error, Response: $result");
        }
    }

    /**
     * Obtener mensajes de una conversación
     */
    public function obtenerMensajes($conversacion_id, $limit = 50, $offset = 0) {
        $mensajes = $this->db->fetchAll("
            SELECT m.*, u.nombre, u.apellido, u.rol_id
            FROM mensajes m
            JOIN usuarios u ON m.remitente_id = u.id
            WHERE m.conversacion_id = ?
            ORDER BY m.fecha_envio DESC
            LIMIT ? OFFSET ?
        ", [$conversacion_id, $limit, $offset]);

        return array_reverse($mensajes); // Retornar en orden ascendente
    }

    /**
     * Obtener conversaciones de un usuario
     */
    public function obtenerConversaciones($usuario_id, $hotel_id = null) {
        $query = "
            SELECT c.*, 
                   CASE 
                       WHEN c.usuario1_id = ? THEN u2.nombre 
                       ELSE u1.nombre 
                   END as otro_nombre,
                   CASE 
                       WHEN c.usuario1_id = ? THEN u2.apellido 
                       ELSE u1.apellido 
                   END as otro_apellido,
                   CASE 
                       WHEN c.usuario1_id = ? THEN u2.id 
                       ELSE u1.id 
                   END as otro_usuario_id,
                   CASE 
                       WHEN c.usuario1_id = ? THEN r2.nombre 
                       ELSE r1.nombre 
                   END as otro_rol,
                   (SELECT COUNT(*) FROM mensajes WHERE conversacion_id = c.id AND leido = 0 AND remitente_id != ?) as no_leidos,
                   (SELECT contenido FROM mensajes WHERE conversacion_id = c.id ORDER BY fecha_envio DESC LIMIT 1) as ultimo_mensaje,
                   (SELECT fecha_envio FROM mensajes WHERE conversacion_id = c.id ORDER BY fecha_envio DESC LIMIT 1) as fecha_ultimo_mensaje
            FROM conversaciones c
            JOIN usuarios u1 ON c.usuario1_id = u1.id
            JOIN usuarios u2 ON c.usuario2_id = u2.id
            JOIN roles r1 ON u1.rol_id = r1.id
            JOIN roles r2 ON u2.rol_id = r2.id
            WHERE (c.usuario1_id = ? OR c.usuario2_id = ?)
                AND c.activa = 1";
        
        $params = [$usuario_id, $usuario_id, $usuario_id, $usuario_id, $usuario_id, $usuario_id, $usuario_id];
        
        $query .= " ORDER BY c.ultima_actividad DESC";
        
        return $this->db->fetchAll($query, $params);
    }

    /**
     * Marcar mensaje como leído
     */
    public function marcarComoLeido($conversacion_id, $usuario_id) {
        // Marcar mensajes como leídos
        $this->db->execute("
            UPDATE mensajes 
            SET leido = 1, fecha_lectura = NOW()
            WHERE conversacion_id = ? AND remitente_id != ? AND leido = 0
        ", [$conversacion_id, $usuario_id]);

        // Marcar notificaciones como leídas
        $this->db->execute("
            UPDATE notificaciones_chat 
            SET leida = 1
            WHERE usuario_id = ? AND conversacion_id = ? AND leida = 0
        ", [$usuario_id, $conversacion_id]);

        return true;
    }

    /**
     * Obtener usuarios disponibles para chatear
     */
    public function obtenerUsuariosDisponibles($usuario_id, $hotel_id) {
        $usuario = $this->db->fetchOne("
            SELECT rol_id FROM usuarios WHERE id = ?
        ", [$usuario_id]);

        if (!$usuario) {
            return [];
        }

        $rol = $this->db->fetchOne("
            SELECT nombre FROM roles WHERE id = ?
        ", [$usuario['rol_id']]);

        $usuarios = [];

        if (in_array($rol['nombre'], ['admin', 'supervisor'])) {
            // Supervisores y admins pueden chatear con todos excepto admin
            if ($hotel_id) {
                $usuarios = $this->db->fetchAll("
                    SELECT u.id, u.nombre, u.apellido, r.nombre as rol, 
                           (SELECT COUNT(*) FROM conversaciones WHERE 
                            ((usuario1_id = ? AND usuario2_id = u.id) OR 
                             (usuario1_id = u.id AND usuario2_id = ?)) 
                            AND hotel_id = ?) as tiene_conversacion
                    FROM usuarios u
                    JOIN roles r ON u.rol_id = r.id
                    WHERE u.id != ? AND u.activo = 1 AND r.nombre != 'admin'
                    ORDER BY u.nombre
                ", [$usuario_id, $usuario_id, $hotel_id, $usuario_id]);
            } else {
                // Si no hay hotel_id, obtener sin filtro de hotel
                $usuarios = $this->db->fetchAll("
                    SELECT u.id, u.nombre, u.apellido, r.nombre as rol, 0 as tiene_conversacion
                    FROM usuarios u
                    JOIN roles r ON u.rol_id = r.id
                    WHERE u.id != ? AND u.activo = 1 AND r.nombre != 'admin'
                    ORDER BY u.nombre
                ", [$usuario_id]);
            }
        } else {
            // Camaristas y mantenimiento solo ven supervisores y admins
            if ($hotel_id) {
                $usuarios = $this->db->fetchAll("
                    SELECT u.id, u.nombre, u.apellido, r.nombre as rol,
                           (SELECT COUNT(*) FROM conversaciones WHERE 
                            ((usuario1_id = ? AND usuario2_id = u.id) OR 
                             (usuario1_id = u.id AND usuario2_id = ?)) 
                            AND hotel_id = ?) as tiene_conversacion
                    FROM usuarios u
                    JOIN roles r ON u.rol_id = r.id
                    WHERE u.id != ? AND u.activo = 1 
                    AND r.nombre IN ('admin', 'supervisor')
                    ORDER BY u.nombre
                ", [$usuario_id, $usuario_id, $hotel_id, $usuario_id]);
            } else {
                // Si no hay hotel_id, obtener sin filtro de hotel
                $usuarios = $this->db->fetchAll("
                    SELECT u.id, u.nombre, u.apellido, r.nombre as rol, 0 as tiene_conversacion
                    FROM usuarios u
                    JOIN roles r ON u.rol_id = r.id
                    WHERE u.id != ? AND u.activo = 1 
                    AND r.nombre IN ('admin', 'supervisor')
                    ORDER BY u.nombre
                ", [$usuario_id]);
            }
        }

        return $usuarios;
    }

    /**
     * Obtener notificaciones no leídas
     */
    public function obtenerNotificacionesNoLeidas($usuario_id) {
        return $this->db->fetchAll("
            SELECT nc.*, c.usuario1_id, c.usuario2_id, m.contenido, m.fecha_envio
            FROM notificaciones_chat nc
            JOIN conversaciones c ON nc.conversacion_id = c.id
            JOIN mensajes m ON nc.mensaje_id = m.id
            WHERE nc.usuario_id = ? AND nc.leida = 0
            ORDER BY m.fecha_envio DESC
        ", [$usuario_id]);
    }

    /**
     * Obtener estadísticas
     */
    public function obtenerEstadisticas($usuario_id, $hotel_id = null) {
        $query1 = "SELECT COUNT(*) FROM conversaciones WHERE (usuario1_id = ? OR usuario2_id = ?) AND activa = 1";
        $params1 = [$usuario_id, $usuario_id];
        
        $total_conversaciones = $this->db->fetchColumn($query1, $params1);

        $query2 = "
            SELECT COUNT(*) FROM mensajes m
            JOIN conversaciones c ON m.conversacion_id = c.id
            WHERE (c.usuario1_id = ? OR c.usuario2_id = ?) 
            AND m.remitente_id != ? 
            AND m.leido = 0";
        
        $params2 = [$usuario_id, $usuario_id, $usuario_id];
        
        $sin_leer = $this->db->fetchColumn($query2, $params2);

        return [
            'total_conversaciones' => (int)$total_conversaciones,
            'mensajes_sin_leer' => (int)$sin_leer
        ];
    }
}
