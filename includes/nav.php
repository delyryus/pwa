<?php
$user = isset($auth) ? $auth->getUser() : ['nombre' => 'Usuario'];
$isAdmin = isset($auth) ? $auth->isAdmin() : false;
$isSupervisor = isset($auth) ? $auth->isSupervisor() : false;
$currentPage = isset($currentPage) ? $currentPage : '';
?>
<header>
<div class="header-content">
<h1><i class="fa-solid fa-hotel"></i> Housekeeping System</h1>
<nav>
<a href="index.php" class="<?php echo $currentPage === 'dashboard' ? 'active' : ''; ?>">
<i class="fa-solid fa-home"></i> Dashboard
</a>
<?php if ($isSupervisor || $isAdmin): ?>
<a href="assignments.php" class="<?php echo $currentPage === 'assignments' ? 'active' : ''; ?>">
<i class="fa-solid fa-calendar-check"></i> Asignaciones
</a>

<a href="inspecciones.php" class="<?php echo $currentPage === 'inspecciones' ? 'active' : ''; ?>">
<i class="fa-solid fa-clipboard-check"></i> Inspecciones
</a>
<!-- <a href="attendants.php" class="<?php echo $currentPage === 'attendants' ? 'active' : ''; ?>">
 <i class="fa-solid fa-user-group"></i> Camaristas
 </a>-->
<?php endif; ?>
<a href="maintenance.php" class="<?php echo $currentPage === 'maintenance' ? 'active' : ''; ?>">
<i class="fa-solid fa-wrench"></i> Mantenimiento
</a>

<a href="reportes_centro.php" class="<?php echo $currentPage === 'reportes' ? 'active' : ''; ?>">
<i class="fa-solid fa-chart-line"></i> Reportes
</a>
<?php if ($isAdmin): ?>
<a href="admin/usuarios.php" class="<?php echo $currentPage === 'usuarios' ? 'active' : ''; ?>">
<i class="fa-solid fa-users-cog"></i> Usuarios
</a>
<a href="admin/configuracion.php" class="<?php echo $currentPage === 'configuracion' ? 'active' : ''; ?>">
<i class="fa-solid fa-users-cog"></i> Configuracion
</a>

<?php endif; ?>
<div class="user-badge">
<i class="fa-solid fa-user"></i> <?php echo htmlspecialchars($user['nombre']); ?>
</div>
<a href="api/logout.php" title="Cerrar sesión">
<i class="fa-solid fa-sign-out-alt"></i>
</a>
<a href="#" id="darkToggle"><i class="fa-solid fa-moon"></i></a>
</nav>
</div>
</header>