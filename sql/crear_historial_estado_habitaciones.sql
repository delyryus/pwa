-- Tabla para guardar histórico de cambios de estado de habitaciones
CREATE TABLE IF NOT EXISTS historial_estado_habitaciones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    habitacion VARCHAR(10) NOT NULL,
    estado_anterior VARCHAR(50),
    estado_nuevo VARCHAR(50) NOT NULL,
    usuario_id INT,
    usuario_nombre VARCHAR(255),
    fecha_cambio DATETIME DEFAULT CURRENT_TIMESTAMP,
    razon TEXT COMMENT 'Motivo del cambio (inspección, mantenimiento, etc)',
    INDEX idx_habitacion (habitacion),
    INDEX idx_fecha (fecha_cambio),
    INDEX idx_usuario (usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Histórico de cambios de estado de housekeeping para habitaciones';
