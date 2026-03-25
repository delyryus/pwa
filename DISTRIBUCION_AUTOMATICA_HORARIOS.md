# Distribución Automática de Horarios en Asignación Personalizada

## ¿Qué cambió?

Cuando creas una **asignación personalizada** con múltiples habitaciones, ahora el sistema **distribuye automáticamente los horarios** según el tipo de limpieza.

## Duraciones por Tipo de Limpieza

| Tipo de Limpieza | Duración |
|---|---|
| **Express** | 15 minutos |
| **Normal** (Stayover) | 25 minutos |
| **Salida** (Checkout) | 30 minutos |
| **Profunda** | 45 minutos |

## Ejemplo de Distribución

**Scenario:** Asignas 3 habitaciones con tipo "Normal" a las 08:00

### Resultado:
```
Habitación 301: 08:00 - 08:25 (25 min)
Habitación 302: 08:25 - 08:50 (25 min)
Habitación 303: 08:50 - 09:15 (25 min)
```

En el **Gantt** podrás ver:
- Las 3 habitaciones distribuidas horizontalmente
- Cada una ocupa 25 minutos en la línea de tiempo
- **NO se superponen** (a diferencia de antes)

## Proceso

1. **Selecciona** múltiples habitaciones (checkbox)
2. **Ingresa** el tipo de limpieza y hora de inicio
3. **El sistema calcula** automáticamente:
   - La duración según el tipo
   - La hora de fin para cada habitación
   - Distribuye secuencialmente

## API Backend

El endpoint `/api/asignaciones.php` con action `asignacion_personalizada`:

```json
{
  "action": "asignacion_personalizada",
  "habitaciones": ["301", "302", "303"],
  "tipo_limpieza": "normal",
  "hora_inicio": "08:00",
  "camarista_id": 5,
  "fecha": "2026-03-18"
}
```

**Respuesta:**
```json
{
  "success": true,
  "creadas": 3,
  "mensaje": "3 habitaciones asignadas exitosamente (25 min c/u)"
}
```

## Cálculo de Horarios

El backend calcula:
1. Minutos desde medianoche = `hora_inicio` → minutos
2. Para cada habitación (índice 0, 1, 2...):
   - `inicio = minutos_base + (índice × duracion)`
   - `fin = inicio + duracion`
3. Convierte minutos → HH:MM

**Ejemplo con "Normal" (25 min), inicio 08:00:**
- Minutos base = 8 × 60 = 480
- Hab 1 (índice 0): 480 + (0 × 25) = 480 → 08:00 a 08:25
- Hab 2 (índice 1): 480 + (1 × 25) = 505 → 08:25 a 08:50
- Hab 3 (índice 2): 480 + (2 × 25) = 530 → 08:50 a 09:15

## Ventajas

✅ **No más superposición** visual en el Gantt
✅ **Cálculos automáticos** - sin errores manuales
✅ **Realista** - refleja el tiempo real de limpieza
✅ **Flexible** - cambia automáticamente según tipo
✅ **Intuitivo** - los usuarios entienden fácilmente

---

**Última actualización: 2026-03-18**
