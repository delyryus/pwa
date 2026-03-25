-- Migración: Agregar columna foto_problema a room_maintenance
-- Fecha: 2025-01-15
-- Descripción: Agregar soporte para fotos de problema en tickets de mantenimiento

-- Agregar columna foto_problema si no existe
ALTER TABLE room_maintenance
ADD COLUMN IF NOT EXISTS foto_problema VARCHAR(255) COLLATE utf8mb4_unicode_ci 
COMMENT 'Nombre del archivo de foto del problema' AFTER cost;

-- Agregar columna prioridad_texto si no existe
ALTER TABLE room_maintenance
ADD COLUMN IF NOT EXISTS prioridad_texto VARCHAR(20) COLLATE utf8mb4_unicode_ci 
DEFAULT 'MEDIA' AFTER foto_problema;

-- Agregar columna tecnico_id si no existe
ALTER TABLE room_maintenance
ADD COLUMN IF NOT EXISTS tecnico_id INT COMMENT 'ID del técnico asignado' AFTER prioridad_texto;

-- Crear índice para tecnico_id si no existe
ALTER TABLE room_maintenance
ADD INDEX IF NOT EXISTS idx_tecnico (tecnico_id);
