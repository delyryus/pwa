<?php
/**
 * Clase AuditoriaService
 * Gestiona toda la lógica de auditorías de limpieza
 * Versionado, trazable y no destructivo
 */

require_once __DIR__ . '/Database.php';

class AuditoriaService {
    private $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    /**
     * Obtener inspecciones finalizadas para auditar
     */
    public function obtenerInspeccionesAuditable($auditor_id = null) {
        $query = "
            SELECT 
                i.id,
                i.fecha_inspeccion,
                i.habitacion as habitacion_numero,
                'Estándar' as habitacion_tipo,
                i.camarista_id,
                i.puntuacion as puntaje_final,
                i.resultado,
                i.inspector as responsable_nombre,
                '' as responsable_apellido,
                COUNT(al.id) as auditorias_previas,
                MAX(al.fecha_auditoria) as fecha_ultima_auditoria
            FROM inspecciones_calidad i
            LEFT JOIN auditoria_limpieza al ON i.id = al.inspecciones_id AND al.estado_auditoria = 'completada'
            WHERE i.resultado = 'APROBADA'
            GROUP BY i.id
            ORDER BY i.fecha_inspeccion DESC
        ";
        
        return $this->db->fetchAll($query);
    }

    /**
     * Obtener auditorías de una inspección específica
     */
    public function obtenerAuditoriasPorInspeccion($inspeccion_id) {
        return $this->db->fetchAll("
            SELECT 
                al.*,
                u.nombre as auditor_nombre,
                u.apellido as auditor_apellido,
                u.username as auditor_username
            FROM auditoria_limpieza al
            LEFT JOIN usuarios u ON al.usuario_auditor_id = u.id
            WHERE al.inspecciones_id = ?
            ORDER BY al.fecha_auditoria DESC
        ", [$inspeccion_id]);
    }

    /**
     * Obtener auditorías realizadas por un usuario específico
     */
    public function obtenerAuditoriasPorUsuario($usuario_id) {
        return $this->db->fetchAll("
            SELECT 
                al.id,
                al.fecha_auditoria,
                al.estado_auditoria,
                al.puntaje_original,
                al.puntaje_auditado,
                i.habitacion as habitacion_numero,
                i.inspector as responsable_nombre,
                i.puntuacion,
                COUNT(ai.id) as total_items,
                SUM(CASE WHEN ai.estado_validacion = 'corroborado' THEN 1 ELSE 0 END) as items_corroborados,
                SUM(CASE WHEN ai.estado_validacion = 'corregido' THEN 1 ELSE 0 END) as items_corregidos
            FROM auditoria_limpieza al
            LEFT JOIN inspecciones_calidad i ON al.inspecciones_id = i.id
            LEFT JOIN auditoria_items ai ON al.id = ai.auditoria_id
            WHERE al.usuario_auditor_id = ?
            GROUP BY al.id
            ORDER BY al.fecha_auditoria DESC
        ", [$usuario_id]);
    }

    /**
     * Obtener discrepancias (items corregidos) de auditorías
     */
    public function obtenerDiscrepancias() {
        return $this->db->fetchAll("
            SELECT 
                al.id as auditoria_id,
                al.fecha_auditoria,
                i.habitacion as habitacion_numero,
                i.inspector as responsable_nombre,
                u.nombre as auditor_nombre,
                u.apellido as auditor_apellido,
                ai.id as item_id,
                ai.criterio,
                ai.puntaje_original,
                ai.puntaje_auditado,
                ai.comentario_auditor,
                ai.estado_validacion
            FROM auditoria_items ai
            INNER JOIN auditoria_limpieza al ON ai.auditoria_id = al.id
            LEFT JOIN inspecciones_calidad i ON al.inspecciones_id = i.id
            LEFT JOIN usuarios u ON al.usuario_auditor_id = u.id
            WHERE ai.estado_validacion = 'corregido'
            AND al.estado_auditoria = 'completada'
            ORDER BY al.fecha_auditoria DESC
        ");
    }

    /**
     * Obtener detalles de una auditoría (con todos los ítems)
     */
    public function obtenerDetalleAuditoria($auditoria_id) {
        $auditoria = $this->db->fetchOne("
            SELECT 
                al.*,
                u.nombre as auditor_nombre,
                u.apellido as auditor_apellido,
                i.fecha_inspeccion,
                i.habitacion as habitacion_numero,
                'Estándar' as habitacion_tipo,
                i.camarista_id,
                i.inspector as responsable_nombre,
                '' as responsable_apellido,
                i.puntuacion as puntaje_original_inspeccion,
                i.resultado
            FROM auditoria_limpieza al
            LEFT JOIN usuarios u ON al.usuario_auditor_id = u.id
            LEFT JOIN inspecciones_calidad i ON al.inspecciones_id = i.id
            WHERE al.id = ?
        ", [$auditoria_id]);

        if (!$auditoria) {
            return null;
        }

        // Obtener items de la auditoría CON severidad desde problemas_calidad
        $auditoria['items'] = $this->db->fetchAll("
            SELECT 
                ai.*,
                pc.severidad
            FROM auditoria_items ai
            LEFT JOIN problemas_calidad pc ON ai.criterio = pc.descripcion
            WHERE ai.auditoria_id = ?
            ORDER BY ai.id
        ", [$auditoria_id]);

        // Obtener fotos
        $auditoria['fotos'] = $this->db->fetchAll("
            SELECT *
            FROM auditoria_fotos
            WHERE auditoria_id = ?
            ORDER BY creado_en DESC
        ", [$auditoria_id]);

        return $auditoria;
    }

    /**
     * Crear nueva auditoría para una inspección
     */
    public function crearAuditoria($inspeccion_id, $auditor_id) {
        // Verificar que la inspección existe y está aprobada
        $inspeccion = $this->db->fetchOne("
            SELECT * FROM inspecciones_calidad WHERE id = ? AND resultado = 'APROBADA'
        ", [$inspeccion_id]);

        if (!$inspeccion) {
            return ['error' => 'Inspección no encontrada o no está aprobada'];
        }

        // Verificar si ya existe una auditoría pendiente
        $existe = $this->db->fetchOne("
            SELECT id FROM auditoria_limpieza 
            WHERE inspecciones_id = ? AND estado_auditoria = 'pendiente'
        ", [$inspeccion_id]);

        if ($existe) {
            // Si ya existe auditoría pendiente, retornar su ID para abrirla
            return [
                'success' => true,
                'auditoria_id' => $existe['id'],
                'mensaje' => 'Auditoría pendiente encontrada. Abriendo...'
            ];
        }

        // Crear auditoría
        $this->db->execute("
            INSERT INTO auditoria_limpieza 
            (inspecciones_id, usuario_auditor_id, puntaje_original, estado_auditoria)
            VALUES (?, ?, ?, 'pendiente')
        ", [$inspeccion_id, $auditor_id, $inspeccion['puntuacion']]);

        $auditoria_id = $this->db->getConnection()->lastInsertId();

        // Obtener los problemas de calidad (los mismos criterios que inspecciones.php)
        // Estos son dinámicos de la tabla problemas_calidad
        $problemas = [];
        try {
            $problemas = $this->db->fetchAll("
                SELECT id, codigo, descripcion 
                FROM problemas_calidad 
                WHERE activo = 1 
                ORDER BY categoria, descripcion
            ");
        } catch (Exception $e) {
            // Si tabla no existe, usar criterios por defecto
            $problemas = [
                ['id' => 1, 'codigo' => 'FLOOR_DIRTY', 'descripcion' => 'Pisos limpios y sin manchas'],
                ['id' => 2, 'codigo' => 'BED_UNMADE', 'descripcion' => 'Camas bien tendidas y sábanas limpias'],
                ['id' => 3, 'codigo' => 'BATHROOM_DIRTY', 'descripcion' => 'Baño limpio, sanitizado y abastecido'],
                ['id' => 4, 'codigo' => 'DUST', 'descripcion' => 'Superficies polveadas (mesas, cómodas, TV)'],
                ['id' => 5, 'codigo' => 'TRASH_FULL', 'descripcion' => 'Papeleros vacíos y piso libre de restos'],
                ['id' => 6, 'codigo' => 'WINDOW_DIRTY', 'descripcion' => 'Ventanas, espejos y cristales sin manchas'],
                ['id' => 7, 'codigo' => 'LINEN_STAINED', 'descripcion' => 'Ropa de cama y toallas en buen estado'],
                ['id' => 8, 'codigo' => 'AC_FILTER', 'descripcion' => 'Aire acondicionado y ventilación funcionales']
            ];
        }

        // Crear items de auditoría con el puntaje original de la inspección
        foreach ($problemas as $problema) {
            $this->db->execute("
                INSERT INTO auditoria_items
                (auditoria_id, criterio, puntaje_original, estado_validacion)
                VALUES (?, ?, ?, 'pendiente')
            ", [
                $auditoria_id, 
                $problema['descripcion'],  // Usar la descripción del problema
                $inspeccion['puntuacion']  // Puntaje automático del original
            ]);
        }

        // Registrar en historial
        $this->registrarHistorial($auditoria_id, 'crear_auditoria', $auditor_id, null, [
            'inspeccion_id' => $inspeccion_id,
            'auditor_id' => $auditor_id
        ]);

        return ['success' => true, 'auditoria_id' => $auditoria_id];
    }

    /**
     * Actualizar item de la auditoría (re-evaluación)
     * Soporta tanto sistema antiguo (estado/comentario) como nuevo (calificacion 1-5)
     */
    public function actualizarItemAuditoria($item_auditoria_id, $estado = null, $comentario = null, $calificacion = null) {
        // Obtener item actual
        $item_actual = $this->db->fetchOne("
            SELECT ai.*, pc.severidad 
            FROM auditoria_items ai
            LEFT JOIN problemas_calidad pc ON ai.criterio = pc.descripcion
            WHERE ai.id = ?
        ", [$item_auditoria_id]);

        if (!$item_actual) {
            return ['error' => 'Item de auditoría no encontrado'];
        }

        // Procesar según sistema de calificación
        $puntaje_auditado = null;
        $estado_validation = null;
        
        if ($calificacion !== null) {
            // Sistema nuevo: calificación numérica 1-5
            $calificacion = (int)$calificacion;
            if ($calificacion < 1 || $calificacion > 5) {
                return ['error' => 'Calificación debe estar entre 1 y 5'];
            }
            
            // Convertir 1-5 a puntaje 0-100: 5=100, 4=80, 3=60, 2=40, 1=20
            $puntaje_auditado = ($calificacion / 5) * 100;
            
            // Actualizar con calificación
            $this->db->execute("
                UPDATE auditoria_items
                SET puntaje_auditado = ?, calificacion = ?
                WHERE id = ?
            ", [$puntaje_auditado, $calificacion, $item_auditoria_id]);
        } else {
            // Sistema antiguo: estado (corroborado/corregido)
            if ($estado === 'corregido') {
                // Descontar según severidad
                $descuentos = [
                    'CRITICA' => 20,
                    'ALTA' => 10,
                    'MEDIA' => 5,
                    'BAJA' => 2
                ];
                
                $severidad = strtoupper($item_actual['severidad'] ?? '');
                $descuento = isset($descuentos[$severidad]) ? $descuentos[$severidad] : 0;
                $puntaje_auditado = max(0, 100 - $descuento);
            } else {
                // Si es corroborado, puntaje completo
                $puntaje_auditado = 100;
            }

            // Actualizar con estado antiguo
            $this->db->execute("
                UPDATE auditoria_items
                SET puntaje_auditado = ?, estado_validacion = ?, comentario_auditor = ?
                WHERE id = ?
            ", [$puntaje_auditado, $estado, $comentario, $item_auditoria_id]);
        }

        return ['success' => true];
    }

    /**
     * Guardar foto de auditoría
     */
    public function guardarFotoAuditoria($auditoria_id, $item_id, $ruta_foto, $descripcion, $tipo_foto, $usuario_id) {
        $this->db->execute("
            INSERT INTO auditoria_fotos
            (auditoria_id, auditoria_item_id, ruta_foto, descripcion, tipo_foto, cargado_por_id)
            VALUES (?, ?, ?, ?, ?, ?)
        ", [$auditoria_id, $item_id, $ruta_foto, $descripcion, $tipo_foto, $usuario_id]);

        return ['success' => true, 'foto_id' => $this->db->getConnection()->lastInsertId()];
    }

    /**
     * Completar auditoría
     */
    public function completarAuditoria($auditoria_id, $observaciones_generales, $auditor_id, $puntaje_auditado = null) {
        // Verificar que todos los items están evaluados
        // Buscar items sin calificacion ni estado_validacion
        $pendientes = $this->db->fetchColumn("
            SELECT COUNT(*) FROM auditoria_items 
            WHERE auditoria_id = ? AND (estado_validacion IS NULL OR estado_validacion = 'pendiente') 
            AND (calificacion IS NULL OR calificacion = '')
        ", [$auditoria_id]);

        if ($pendientes > 0) {
            return ['error' => 'Todos los ítems deben estar evaluados antes de completar'];
        }

        // Si no se proporciona puntaje, calcularlo desde los items
        if ($puntaje_auditado === null) {
            // Intentar calcular desde calificaciones (sistema nuevo)
            $resultado = $this->db->fetchOne("
                SELECT 
                    COUNT(*) as total,
                    AVG(COALESCE(puntaje_auditado, 0)) as puntaje_promedio
                FROM auditoria_items
                WHERE auditoria_id = ?
            ", [$auditoria_id]);
            
            $puntaje_auditado = round($resultado['puntaje_promedio'] ?? 0, 2);
        }

        // Actualizar auditoría
        $this->db->execute("
            UPDATE auditoria_limpieza
            SET estado_auditoria = 'completada', puntaje_auditado = ?, observaciones_generales = ?
            WHERE id = ?
        ", [$puntaje_auditado, $observaciones_generales, $auditoria_id]);

        // Registrar en historial
        $this->registrarHistorial($auditoria_id, 'completar_auditoria', $auditor_id, 
            ['estado' => 'pendiente'], 
            ['estado' => 'completada', 'puntaje_auditado' => $puntaje_auditado]
        );

        return ['success' => true, 'puntaje_auditado' => $puntaje_auditado];
    }

    /**
     * Registrar en historial de auditoría (trazabilidad completa)
     */
    private function registrarHistorial($auditoria_id, $accion, $usuario_id, $datos_anteriores = null, $datos_nuevos = null) {
        $this->db->execute("
            INSERT INTO auditoria_historial
            (auditoria_id, accion, usuario_id, datos_anteriores, datos_nuevos, ip_address, user_agent)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ", [
            $auditoria_id,
            $accion,
            $usuario_id,
            $datos_anteriores ? json_encode($datos_anteriores) : null,
            $datos_nuevos ? json_encode($datos_nuevos) : null,
            $_SERVER['REMOTE_ADDR'] ?? null,
            substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500)
        ]);
    }

    /**
     * Obtener estadísticas de auditorías del usuario
     */
    public function obtenerEstadisticas($usuario_id) {
        return $this->db->fetchOne("
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN estado_auditoria = 'completada' THEN 1 ELSE 0 END) as completadas,
                SUM(CASE WHEN estado_auditoria = 'pendiente' THEN 1 ELSE 0 END) as pendientes,
                SUM(CASE WHEN estado_auditoria = 'rechazada' THEN 1 ELSE 0 END) as rechazadas,
                AVG(CASE WHEN estado_auditoria = 'completada' THEN puntaje_auditado ELSE NULL END) as promedio_puntaje
            FROM auditoria_limpieza
            WHERE usuario_auditor_id = ?
        ", [$usuario_id]) ?? [
            'total' => 0,
            'completadas' => 0,
            'pendientes' => 0,
            'rechazadas' => 0,
            'promedio_puntaje' => 0
        ];
    }

    /**
     * Obtener historial de una auditoría
     */
    public function obtenerHistorial($auditoria_id) {
        return $this->db->fetchAll("
            SELECT 
                ah.*,
                u.nombre as usuario_nombre,
                u.apellido as usuario_apellido
            FROM auditoria_historial ah
            LEFT JOIN usuarios u ON ah.usuario_id = u.id
            WHERE ah.auditoria_id = ?
            ORDER BY ah.creado_en DESC
        ", [$auditoria_id]);
    }

}
