<?php
/**
 * attendants.php - Consulta de Camaristas (SOLO LECTURA)
 * La gestión se realiza desde admin → Usuarios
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

$user = $auth->getUser();
$config = Config::getInstance();
$db = Database::getInstance();

$sistemaNombre = $config->get('sistema_nombre', 'Aureo');
$isAdmin = $auth->isAdmin();
$isSupervisor = $auth->isSupervisor();

// Obtener camaristas con información de usuario
$camaristas = $db->fetchAll(
    "SELECT c.*, 
            u.nombre as usuario_nombre, 
            u.apellido as usuario_apellido,
            u.email as usuario_email,
            u.username as usuario_username,
            u.activo as usuario_activo
     FROM camaristas c 
     LEFT JOIN usuarios u ON c.usuario_id = u.id 
     ORDER BY c.activo DESC, c.nombre ASC"
);

// Estadísticas
$totalCamaristas = count($camaristas);
$camaristasActivos = count(array_filter($camaristas, function($c) { return $c['activo'] == 1; }));
$camaristasInactivos = $totalCamaristas - $camaristasActivos;

// Start buffering content
ob_start();
?>

    <!-- MAIN CONTAINER -->
    <div class="main-container">
        <!-- PAGE HEADER -->
        <div class="page-header">
            <h1 class="page-title">
                <i class="fas fa-users"></i>
                Camaristas
                <span class="page-subtitle">(Solo consulta)</span>
            </h1>
            <?php if ($isAdmin): ?>
            <div class="header-actions">
                <a href="admin/index.php?module=usuarios" class="btn btn-primary">
                    <i class="fas fa-user-plus"></i>
                    Gestionar en Usuarios
                </a>
            </div>
            <?php endif; ?>
        </div>

        <!-- INFO BANNER -->
        <div class="info-banner">
            <i class="fas fa-info-circle"></i>
            <p>
                <strong>Nota:</strong> La gestión de camaristas se realiza desde 
                <a href="admin/index.php?module=usuarios">Administración → Usuarios</a>.
                Al crear un usuario con rol "Camarista" y asignarle turno/sección, se sincroniza automáticamente aquí.
            </p>
        </div>

        <!-- STATS -->
        <div class="stats-row">
            <div class="stat-card">
                <div class="stat-value"><?php echo $totalCamaristas; ?></div>
                <div class="stat-label">Total Camaristas</div>
            </div>
            <div class="stat-card success">
                <div class="stat-value"><?php echo $camaristasActivos; ?></div>
                <div class="stat-label">Activos</div>
            </div>
            <div class="stat-card danger">
                <div class="stat-value"><?php echo $camaristasInactivos; ?></div>
                <div class="stat-label">Inactivos</div>
            </div>
        </div>

        <!-- TABLE CARD -->
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-list"></i> Listado de Camaristas</h3>
            </div>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Camarista</th>
                        <th>Turno</th>
                        <th>Sección</th>
                        <th>Contacto</th>
                        <th>Usuario</th>
                        <th>Estado</th>
                        <?php if ($isAdmin): ?>
                        <th>Acciones</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($camaristas)): ?>
                    <tr>
                        <td colspan="<?php echo $isAdmin ? '7' : '6'; ?>">
                            <div class="empty-state">
                                <i class="fas fa-users-slash"></i>
                                <p>No hay camaristas registrados</p>
                                <?php if ($isAdmin): ?>
                                <a href="admin/index.php?module=usuarios" class="btn btn-primary">
                                    <i class="fas fa-user-plus"></i> Crear Camarista
                                </a>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php else: ?>
                        <?php foreach ($camaristas as $c): ?>
                        <tr>
                            <td>
                                <strong><?php echo htmlspecialchars($c['nombre']); ?></strong>
                                <?php if ($c['apellido']): ?>
                                <br><span style="font-size: 12px; color: var(--muted);"><?php echo htmlspecialchars($c['apellido']); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($c['turno']): ?>
                                <span class="badge badge-turno">
                                    <i class="fas fa-clock"></i> <?php echo htmlspecialchars($c['turno']); ?>
                                </span>
                                <?php else: ?>
                                <span class="badge badge-warning"><i class="fas fa-minus"></i> Sin turno</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($c['seccion']): ?>
                                <span><?php echo htmlspecialchars($c['seccion']); ?></span>
                                <div class="seccion-info"><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($c['piso'] ?? 'Piso -'); ?></div>
                                <?php else: ?>
                                <span class="badge badge-info"><i class="fas fa-minus"></i> Sin sección</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($c['telefono']): ?>
                                <strong><?php echo htmlspecialchars($c['telefono']); ?></strong>
                                <?php endif; ?>
                                <?php if ($c['email']): ?>
                                <br><a href="mailto:<?php echo htmlspecialchars($c['email']); ?>" style="font-size: 12px; color: var(--primary); text-decoration: none;">
                                    <?php echo htmlspecialchars($c['email']); ?>
                                </a>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($c['usuario_id']): ?>
                                <span class="badge badge-success">
                                    <i class="fas fa-link"></i> Vinculado
                                </span>
                                <?php else: ?>
                                <span class="badge badge-warning">
                                    <i class="fas fa-unlink"></i> Sin usuario
                                </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($c['activo']): ?>
                                <span class="badge badge-success">Activo</span>
                                <?php else: ?>
                                <span class="badge badge-danger">Inactivo</span>
                                <?php endif; ?>
                            </td>
                            <?php if ($isAdmin): ?>
                            <td>
                                <a href="admin/index.php?module=usuarios" class="btn btn-secondary btn-sm" title="Editar en Usuarios">
                                    <i class="fas fa-external-link-alt"></i>
                                </a>
                            </td>
                            <?php endif; ?>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <script>
    function initDarkMode() {
        const darkBtn = document.getElementById('darkToggle');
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

    document.addEventListener('DOMContentLoaded', function() {
        initDarkMode();
    });
    </script>

<?php
$content = ob_get_clean();
TemplateHelper::layout('base', [
    'pageTitle' => 'Camaristas - ' . htmlspecialchars($sistemaNombre),
    'currentPage' => 'attendants',
    'auth' => $auth,
    'content' => $content
]);
?>
