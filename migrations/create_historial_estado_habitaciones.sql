-- Tabla para mantener historial de cambios de estado de habitaciones
CREATE TABLE IF NOT EXISTS historial_estado_habitaciones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    habitacion VARCHAR(10) NOT NULL,
    estado_anterior VARCHAR(50),
    estado_nuevo VARCHAR(50) NOT NULL,
    usuario_id INT,
    usuario_nombre VARCHAR(255),
    fecha_cambio TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    razon VARCHAR(255),
    opera_sync BOOLEAN DEFAULT FALSE,
    opera_response TEXT,
    
    INDEX idx_habitacion (habitacion),
    INDEX idx_fecha (fecha_cambio),
    INDEX idx_usuario (usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Agregar columnas a asignaciones si no existen (para vincular con inspecciones)
ALTER TABLE asignaciones 
ADD COLUMN IF NOT EXISTS estado_habitacion_actual VARCHAR(50) DEFAULT NULL AFTER estado,
ADD COLUMN IF NOT EXISTS ultima_actualizacion_estado TIMESTAMP NULL AFTER estado_habitacion_actual;
