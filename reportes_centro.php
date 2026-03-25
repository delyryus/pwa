<?php
/**
 * reportes_centro.php - Centro de Reportes
 * REFACTORIZADO: Template system con ob_start() buffer
 */

require_once __DIR__ . '/includes/Auth.php';
require_once __DIR__ . '/includes/Config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/TemplateHelper.php';

$auth = Auth::getInstance();
$auth->requireAuth('login.php');

if (!$auth->isSupervisor() && !$auth->isAdmin()) {
    header('Location: index.php');
    exit;
}

$config = Config::getInstance();
$db = Database::getInstance();
$user = $auth->getUser();
$isAdmin = $auth->isAdmin();
$isSupervisor = $auth->isSupervisor();
$sistemaNombre = $config->get('sistema_nombre', 'Aureo');

// Start buffering content
ob_start();
?>

<style>
/* Modales y estilos específicos de esta página */
</style>

<!-- MAIN CONTAINER -->
    <div class="main-container">

        <!-- HERO SECTION -->
        <div class="hero">
            <h1>
                <i class="fas fa-chart-line"></i>
                Centro de Reportes
            </h1>
            <p>Accede a todos los reportes analíticos del sistema de Housekeeping</p>
        </div>

        <!-- STATS BANNER -->
        <div class="stats-banner">
            <div class="stat-box">
                <div class="stat-value">8</div>
                <div class="stat-label">Reportes Disponibles</div>
            </div>
            <div class="stat-box">
                <div class="stat-value"><i class="fas fa-chart-pie"></i></div>
                <div class="stat-label">Análisis Visual</div>
            </div>
            <div class="stat-box">
                <div class="stat-value"><i class="fas fa-print"></i></div>
                <div class="stat-label">Impresión Profesional</div>
            </div>
            <div class="stat-box">
                <div class="stat-value"><i class="fas fa-filter"></i></div>
                <div class="stat-label">Filtros Avanzados</div>
            </div>
        </div>

        <!-- INFO SECTION -->
        <div class="info-section">
            <h3><i class="fas fa-info-circle"></i> ¿Qué son los reportes?</h3>
            <p>
                Los reportes son herramientas analíticas que te permiten visualizar datos históricos y en tiempo real 
                sobre el desempeño de tu equipo de housekeeping. Cada reporte está diseñado para responder preguntas 
                específicas del negocio y ayudarte a tomar decisiones informadas.
            </p>
            <p>
                <strong>Todos los reportes incluyen:</strong> Gráficos interactivos, filtros por fecha, 
                exportación para imprimir en formato profesional, y análisis ejecutivo con recomendaciones.
            </p>
        </div>

        <!-- REPORTS GRID -->
        <div class="reports-grid">

            <!-- Reporte 1: Productividad -->
            <a href="reporte_productividad.php" class="report-card">
                <div class="report-icon productivity">
                    <i class="fas fa-chart-line"></i>
                </div>
                <div class="report-content">
                    <h3 class="report-title">
                        Productividad y Rendimiento
                        <span class="report-badge">Activo</span>
                    </h3>
                    <p class="report-description">
                        Análisis completo del desempeño del equipo de housekeeping con métricas de eficiencia, 
                        cumplimiento y tiempos de ejecución.
                    </p>
                    <ul class="report-features">
                        <li><i class="fas fa-check-circle"></i> Tasa de cumplimiento por período</li>
                        <li><i class="fas fa-check-circle"></i> Rendimiento individual por camarista</li>
                        <li><i class="fas fa-check-circle"></i> Análisis por tipo de limpieza</li>
                        <li><i class="fas fa-check-circle"></i> Tendencia diaria de completadas</li>
                        <li><i class="fas fa-check-circle"></i> Tiempo promedio de ejecución</li>
                    </ul>
                    <div class="report-footer">
                        <div class="report-meta">
                            <i class="fas fa-clock"></i> Actualizado en tiempo real
                        </div>
                        <span class="report-button">
                            Ver Reporte <i class="fas fa-arrow-right"></i>
                        </span>
                    </div>
                </div>
            </a>

            <!-- Reporte 2: Ocupación -->
            <a href="reporte_ocupacion.php" class="report-card">
                <div class="report-icon occupancy">
                    <i class="fas fa-chart-pie"></i>
                </div>
                <div class="report-content">
                    <h3 class="report-title">
                        Ocupación vs Limpieza
                        <span class="report-badge new">Nuevo</span>
                    </h3>
                    <p class="report-description">
                        Correlación entre la ocupación del hotel y las operaciones de limpieza. 
                        Optimiza la asignación de personal según la demanda real.
                    </p>
                    <ul class="report-features">
                        <li><i class="fas fa-check-circle"></i> Análisis detallado por piso</li>
                        <li><i class="fas fa-check-circle"></i> Proyección de carga de trabajo</li>
                        <li><i class="fas fa-check-circle"></i> Staff requerido vs disponible</li>
                        <li><i class="fas fa-check-circle"></i> Cobertura de limpieza en tiempo real</li>
                        <li><i class="fas fa-check-circle"></i> Alertas de planificación</li>
                    </ul>
                    <div class="report-footer">
                        <div class="report-meta">
                            <i class="fas fa-sync"></i> Integrado con OPERA
                        </div>
                        <span class="report-button">
                            Ver Reporte <i class="fas fa-arrow-right"></i>
                        </span>
                    </div>
                </div>
            </a>

            <!-- Reporte: Distribución por Turnos -->
            <a href="reporte_turnos.php" class="report-card">
                <div class="report-icon turnos">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="report-content">
                    <h3 class="report-title">
                        Distribución por Turnos
                        <span class="report-badge new">Nuevo</span>
                    </h3>
                    <p class="report-description">
                        Análisis de carga de trabajo por turno (AM/PM/NOCHE). Identifica desbalances 
                        y optimiza la distribución del personal.
                    </p>
                    <ul class="report-features">
                        <li><i class="fas fa-check-circle"></i> Asignaciones por turno</li>
                        <li><i class="fas fa-check-circle"></i> Balance de carga entre turnos</li>
                        <li><i class="fas fa-check-circle"></i> Rendimiento por camarista y turno</li>
                        <li><i class="fas fa-check-circle"></i> Tendencia diaria por turno</li>
                        <li><i class="fas fa-check-circle"></i> Alertas de desbalance</li>
                    </ul>
                    <div class="report-footer">
                        <div class="report-meta">
                            <i class="fas fa-users-cog"></i> Optimización de turnos
                        </div>
                        <span class="report-button">
                            Ver Reporte <i class="fas fa-arrow-right"></i>
                        </span>
                    </div>
                </div>
            </a>

            <!-- Reporte: Tiempos y Eficiencia -->
            <a href="reporte_tiempos.php" class="report-card">
                <div class="report-icon tiempos">
                    <i class="fas fa-stopwatch"></i>
                </div>
                <div class="report-content">
                    <h3 class="report-title">
                        Tiempos y Eficiencia
                        <span class="report-badge new">Nuevo</span>
                    </h3>
                    <p class="report-description">
                        Análisis de tiempos de limpieza por tipo, camarista y habitación. 
                        Identifica oportunidades de mejora y cuellos de botella.
                    </p>
                    <ul class="report-features">
                        <li><i class="fas fa-check-circle"></i> Tiempo promedio por tipo de limpieza</li>
                        <li><i class="fas fa-check-circle"></i> Ranking de camaristas más eficientes</li>
                        <li><i class="fas fa-check-circle"></i> Habitaciones que requieren más tiempo</li>
                        <li><i class="fas fa-check-circle"></i> Distribución horaria de productividad</li>
                        <li><i class="fas fa-check-circle"></i> Eficiencia vs tiempos estándar</li>
                    </ul>
                    <div class="report-footer">
                        <div class="report-meta">
                            <i class="fas fa-tachometer-alt"></i> Optimización de tiempos
                        </div>
                        <span class="report-button">
                            Ver Reporte <i class="fas fa-arrow-right"></i>
                        </span>
                    </div>
                </div>
            </a>

            <!-- Reporte: Comparativo Semanal/Mensual -->
            <a href="reporte_comparativo.php" class="report-card">
                <div class="report-icon comparativo">
                    <i class="fas fa-balance-scale"></i>
                </div>
                <div class="report-content">
                    <h3 class="report-title">
                        Comparativo Semanal/Mensual
                        <span class="report-badge new">Nuevo</span>
                    </h3>
                    <p class="report-description">
                        Compara el rendimiento entre períodos para identificar tendencias, 
                        mejoras o áreas que requieren atención.
                    </p>
                    <ul class="report-features">
                        <li><i class="fas fa-check-circle"></i> Comparativa semana vs semana anterior</li>
                        <li><i class="fas fa-check-circle"></i> Comparativa mes vs mes anterior</li>
                        <li><i class="fas fa-check-circle"></i> Variaciones porcentuales automáticas</li>
                        <li><i class="fas fa-check-circle"></i> Histórico de 8 semanas o 6 meses</li>
                        <li><i class="fas fa-check-circle"></i> Análisis de tendencias</li>
                    </ul>
                    <div class="report-footer">
                        <div class="report-meta">
                            <i class="fas fa-chart-line"></i> Análisis de tendencias
                        </div>
                        <span class="report-button">
                            Ver Reporte <i class="fas fa-arrow-right"></i>
                        </span>
                    </div>
                </div>
            </a>

            <!-- Reporte 3: Dashboard Ejecutivo -->
            <a href="dashboard_ejecutivo.php" class="report-card">
                <div class="report-icon executive">
                    <i class="fas fa-tachometer-alt"></i>
                </div>
                <div class="report-content">
                    <h3 class="report-title">
                        Dashboard Ejecutivo Diario
                        <span class="report-badge new">Nuevo</span>
                    </h3>
                    <p class="report-description">
                        Snapshot del estado del hotel para decisiones rápidas matutinas. 
                        Vista ejecutiva con alertas prioritarias y proyecciones del día.
                    </p>
                    <ul class="report-features">
                        <li><i class="fas fa-check-circle"></i> Estado general del hotel</li>
                        <li><i class="fas fa-check-circle"></i> Alertas y prioridades del día</li>
                        <li><i class="fas fa-check-circle"></i> Métricas clave de un vistazo</li>
                        <li><i class="fas fa-check-circle"></i> Comparativa vs día anterior</li>
                        <li><i class="fas fa-check-circle"></i> Proyección de carga de trabajo</li>
                    </ul>
                    <div class="report-footer">
                        <div class="report-meta">
                            <i class="fas fa-bolt"></i> Acceso rápido
                        </div>
                        <span class="report-button">
                            Ver Reporte <i class="fas fa-arrow-right"></i>
                        </span>
                    </div>
                </div>
            </a>

            <!-- Reporte 4: Mantenimiento -->
            <a href="reporte_mantenimiento.php" class="report-card">
                <div class="report-icon maintenance">
                    <i class="fas fa-tools"></i>
                </div>
                <div class="report-content">
                    <h3 class="report-title">
                        Mantenimiento Preventivo
                        <span class="report-badge">Activo</span>
                    </h3>
                    <p class="report-description">
                        Seguimiento de tickets de mantenimiento, costos asociados y análisis 
                        de habitaciones con problemas recurrentes.
                    </p>
                    <ul class="report-features">
                        <li><i class="fas fa-check-circle"></i> Tickets por estado y código</li>
                        <li><i class="fas fa-check-circle"></i> Tiempo promedio de resolución</li>
                        <li><i class="fas fa-check-circle"></i> Análisis de costos</li>
                        <li><i class="fas fa-check-circle"></i> Habitaciones problemáticas</li>
                        <li><i class="fas fa-check-circle"></i> Tendencia de tickets</li>
                    </ul>
                    <div class="report-footer">
                        <div class="report-meta">
                            <i class="fas fa-wrench"></i> Mantenimiento preventivo
                        </div>
                        <span class="report-button">
                            Ver Reporte <i class="fas fa-arrow-right"></i>
                        </span>
                    </div>
                </div>
            </a>

            <!-- Reporte 5: Control de Calidad -->
            <a href="reporte_calidad.php" class="report-card">
                <div class="report-icon quality">
                    <i class="fas fa-star"></i>
                </div>
                <div class="report-content">
                    <h3 class="report-title">
                        Control de Calidad
                        <span class="report-badge">Activo</span>
                    </h3>
                    <p class="report-description">
                        Análisis de inspecciones de calidad, tasas de aprobación/rechazo 
                        y seguimiento de problemas comunes por camarista.
                    </p>
                    <ul class="report-features">
                        <li><i class="fas fa-check-circle"></i> Tasa de inspección vs completadas</li>
                        <li><i class="fas fa-check-circle"></i> Rechazos por camarista</li>
                        <li><i class="fas fa-check-circle"></i> Problemas más comunes</li>
                        <li><i class="fas fa-check-circle"></i> Tendencia de calidad mensual</li>
                        <li><i class="fas fa-check-circle"></i> Necesidad de re-entrenamiento</li>
                    </ul>
                    <div class="report-footer">
                        <div class="report-meta">
                            <i class="fas fa-clipboard-check"></i> Sistema de inspecciones
                        </div>
                        <span class="report-button">
                            Ver Reporte <i class="fas fa-arrow-right"></i>
                        </span>
                    </div>
                </div>
            </a>

        </div>

        <!-- TIPS SECTION -->
        <div class="tips-section">
            <h3><i class="fas fa-lightbulb"></i> Consejos para usar los reportes</h3>
            <p>
                <strong>1. Filtros de fecha:</strong> Utiliza rangos de fechas específicos para análisis mensuales, semanales o diarios.
            </p>
            <p>
                <strong>2. Filtros por personal:</strong> Compara el desempeño individual seleccionando un camarista específico.
            </p>
            <p>
                <strong>3. Impresión profesional:</strong> Usa el botón "Imprimir" para generar PDFs listos para reuniones ejecutivas.
            </p>
            <p>
                <strong>4. Actualización automática:</strong> Los reportes se actualizan en tiempo real con datos de OPERA y del sistema.
            </p>
            <p>
                <strong>5. Gráficos interactivos:</strong> Pasa el cursor sobre los gráficos para ver datos detallados de cada punto.
            </p>
        </div>

        <!-- FOOTER -->
        <div class="page-footer">
            <p><i class="fas fa-shield-alt"></i> Sistema de Housekeeping Management</p>
            <p class="small">Desarrollado para optimizar las operaciones hoteleras</p>
        </div>

    </div>
<?php
$content = ob_get_clean();

// Renderizar con layout
TemplateHelper::layout('base', array(
    'pageTitle' => 'Centro de Reportes',
    'currentPage' => 'reportes-centro',
    'content' => $content
));
?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    initDarkMode();
});

function initDarkMode() {
    const darkBtn = document.getElementById('darkToggle');
    
    if (!darkBtn) return; // Si no existe el botón, salir
    
    if (localStorage.getItem('dark') === '1') {
        document.body.classList.add('dark');
        darkBtn.querySelector('i').className = 'fas fa-sun';
    }
    
    darkBtn.addEventListener('click', function(e) {
        e.preventDefault();
        document.body.classList.toggle('dark');
        const isDark = document.body.classList.contains('dark');
        localStorage.setItem('dark', isDark ? '1' : '0');
        this.querySelector('i').className = isDark ? 'fas fa-sun' : 'fas fa-moon';
    });
}
</script>
