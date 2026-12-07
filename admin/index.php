<?php
require_once __DIR__ . '/../includes/app.php';

// Verificar que la sesión pertenezca a un administrador
$usuario = require_role('administrador');
$conexion = database_connection();

// Contar indicadores generales para mostrar en el panel
$totales = [
  'estudiantes' => (int) $conexion->query("SELECT COUNT(*) FROM usuarios WHERE rol = 'estudiante' AND estado = 'activo'")->fetchColumn(),
  'bloqueados' => (int) $conexion->query("SELECT COUNT(*) FROM usuarios WHERE rol = 'estudiante' AND estado = 'bloqueado'")->fetchColumn(),
  'equipos' => (int) $conexion->query("SELECT COUNT(*) FROM equipos WHERE estado <> 'inactivo'")->fetchColumn(),
  'pendientes' => (int) $conexion->query("SELECT COUNT(*) FROM solicitudes_prestamo WHERE estado = 'pendiente'")->fetchColumn(),
  'incidentes' => (int) $conexion->query("SELECT COUNT(*) FROM incidentes WHERE estado <> 'resuelto'")->fetchColumn(),
];

panel_start('Panel de administración', $usuario);
?>
<div class="admin-dashboard">
  <div class="dashboard-intro">
    <div>
      <h2>Resumen del sistema</h2>
      <p>Consulta el estado general y accede rápidamente a las herramientas de administración.</p>
    </div>
    <span class="dashboard-role"><i class="bi bi-shield-check" aria-hidden="true"></i> Panel de administrador</span>
  </div>

  <section class="dashboard-metrics" aria-label="Indicadores del sistema">
    <article class="dashboard-card">
      <p class="dashboard-value"><?= $totales['estudiantes'] ?></p>
      <h2>Estudiantes activos</h2>
      <a class="dashboard-link" href="<?= h(app_url('admin/usuarios.php')) ?>">Administrar cuentas <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
    </article>
    <article class="dashboard-card">
      <p class="dashboard-value"><?= $totales['bloqueados'] ?></p>
      <h2>Cuentas bloqueadas</h2>
      <span class="dashboard-card-note">Estudiantes sin acceso</span>
    </article>
    <article class="dashboard-card">
      <p class="dashboard-value"><?= $totales['equipos'] ?></p>
      <h2>Equipos en inventario</h2>
      <a class="dashboard-link" href="<?= h(app_url('admin/equipos.php')) ?>">Gestionar inventario <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
    </article>
    <article class="dashboard-card">
      <p class="dashboard-value"><?= $totales['pendientes'] ?></p>
      <h2>Solicitudes pendientes</h2>
      <a class="dashboard-link" href="<?= h(app_url('admin/solicitudes.php')) ?>">Revisar solicitudes <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
    </article>
    <article class="dashboard-card">
      <p class="dashboard-value"><?= $totales['incidentes'] ?></p>
      <h2>Incidencias abiertas</h2>
      <a class="dashboard-link" href="<?= h(app_url('admin/solicitudes.php#incidencias')) ?>">Revisar incidencias <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
    </article>
  </section>

  <section class="dashboard-shortcuts" aria-labelledby="dashboard-shortcuts-title">
    <div class="dashboard-section-heading">
      <div>
        <p class="dashboard-kicker">Accesos rápidos</p>
        <h2 id="dashboard-shortcuts-title">Administración del sistema</h2>
      </div>
      <span>Elige una sección para continuar</span>
    </div>
    <div class="dashboard-shortcut-grid">
      <a class="dashboard-shortcut" href="<?= h(app_url('admin/usuarios.php')) ?>">
        <span class="dashboard-shortcut-icon dashboard-shortcut-icon-users"><i class="bi bi-person-gear" aria-hidden="true"></i></span>
        <span><strong>Cuentas de estudiantes</strong><small>Gestiona el acceso de usuarios</small></span>
        <i class="bi bi-arrow-up-right dashboard-shortcut-arrow" aria-hidden="true"></i>
      </a>
      <a class="dashboard-shortcut" href="<?= h(app_url('admin/equipos.php')) ?>">
        <span class="dashboard-shortcut-icon dashboard-shortcut-icon-inventory"><i class="bi bi-pc-display-horizontal" aria-hidden="true"></i></span>
        <span><strong>Inventario</strong><small>Administra los equipos</small></span>
        <i class="bi bi-arrow-up-right dashboard-shortcut-arrow" aria-hidden="true"></i>
      </a>
      <a class="dashboard-shortcut" href="<?= h(app_url('admin/solicitudes.php')) ?>">
        <span class="dashboard-shortcut-icon dashboard-shortcut-icon-loans"><i class="bi bi-arrow-left-right" aria-hidden="true"></i></span>
        <span><strong>Gestión de préstamos</strong><small>Revisa solicitudes y entregas</small></span>
        <i class="bi bi-arrow-up-right dashboard-shortcut-arrow" aria-hidden="true"></i>
      </a>
      <a class="dashboard-shortcut" href="<?= h(app_url('admin/historial.php')) ?>">
        <span class="dashboard-shortcut-icon dashboard-shortcut-icon-history"><i class="bi bi-clock-history" aria-hidden="true"></i></span>
        <span><strong>Trazabilidad</strong><small>Consulta el historial del sistema</small></span>
        <i class="bi bi-arrow-up-right dashboard-shortcut-arrow" aria-hidden="true"></i>
      </a>
      <a class="dashboard-shortcut" href="<?= h(app_url('admin/reportes.php')) ?>">
        <span class="dashboard-shortcut-icon dashboard-shortcut-icon-reports"><i class="bi bi-file-earmark-bar-graph" aria-hidden="true"></i></span>
        <span><strong>Exportar reportes</strong><small>Descarga reportes en PDF</small></span>
        <i class="bi bi-arrow-up-right dashboard-shortcut-arrow" aria-hidden="true"></i>
      </a>
    </div>
  </section>
</div>
<?php panel_end(); ?>




