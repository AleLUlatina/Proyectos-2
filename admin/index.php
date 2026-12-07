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
<!-- Tarjetas con los totales principales del sistema -->
<section class="panel-grid">
  <article class="panel-card"><h2>Estudiantes activos</h2><p><?= $totales['estudiantes'] ?></p><a class="text-link" href="<?= h(app_url('admin/usuarios.php')) ?>">Administrar cuentas →</a></article>
  <article class="panel-card"><h2>Cuentas bloqueadas</h2><p><?= $totales['bloqueados'] ?></p></article>
  <article class="panel-card"><h2>Equipos en inventario</h2><p><?= $totales['equipos'] ?></p><a class="text-link" href="<?= h(app_url('admin/equipos.php')) ?>">Gestionar inventario →</a></article>
  <article class="panel-card"><h2>Solicitudes pendientes</h2><p><?= $totales['pendientes'] ?></p><a class="text-link" href="<?= h(app_url('admin/solicitudes.php')) ?>">Revisar solicitudes →</a></article>
  <article class="panel-card"><h2>Incidencias abiertas</h2><p><?= $totales['incidentes'] ?></p><a class="text-link" href="<?= h(app_url('admin/solicitudes.php#incidencias')) ?>">Revisar incidencias →</a></article>
</section>
<!-- Accesos rápidos a las secciones administrativas -->
<section class="panel-section">
  <h2>Administración del sistema</h2>
  <div class="panel-actions">
    <a class="button button-small" href="<?= h(app_url('admin/usuarios.php')) ?>">Cuentas de estudiantes</a>
    <a class="button button-small" href="<?= h(app_url('admin/equipos.php')) ?>">Inventario</a>
    <a class="button button-small" href="<?= h(app_url('admin/solicitudes.php')) ?>">Préstamos y entregas</a>
    <a class="button button-small" href="<?= h(app_url('admin/historial.php')) ?>">Trazabilidad</a>
    <a class="button button-small" href="<?= h(app_url('admin/reportes.php')) ?>">Exportar reportes</a>
  </div>
</section>
<?php panel_end(); ?>




