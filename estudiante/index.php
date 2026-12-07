<?php
require_once __DIR__ . '/../includes/app.php';

// Verificar que la sesión pertenezca a un estudiante
$usuario = require_role('estudiante');
$conexion = database_connection();

// Consultar préstamos próximos a vencer o ya vencidos
$consulta = $conexion->prepare(
  "SELECT lr.id, lr.fecha_devolucion, e.nombre AS nombre_equipos, e.codigo_activo
   FROM solicitudes_prestamo lr
   JOIN equipos e ON e.id = lr.equipo_id
   WHERE lr.estudiante_id = :estudiante_id
     AND lr.estado = 'entregada'
     AND lr.fecha_devolucion <= DATE_ADD(CURDATE(), INTERVAL 3 DAY)
   ORDER BY lr.fecha_devolucion ASC"
);
$consulta->execute(['estudiante_id' => $usuario['id']]);
$alertas = $consulta->fetchAll();

// Consultar las solicitudes recientes del estudiante
$consulta = $conexion->prepare(
  'SELECT lr.id, lr.estado, lr.fecha_inicio, lr.fecha_devolucion, e.nombre AS nombre_equipos
   FROM solicitudes_prestamo lr
   JOIN equipos e ON e.id = lr.equipo_id
   WHERE lr.estudiante_id = :estudiante_id
   ORDER BY lr.creado_en DESC
   LIMIT 5'
);
$consulta->execute(['estudiante_id' => $usuario['id']]);
$solicitudesRecientes = $consulta->fetchAll();

panel_start('Panel de estudiante', $usuario);
?>
<!-- Accesos rápidos a las funciones principales del estudiante -->
<section class="panel-grid">
  <article class="panel-card"><h2>Solicitar equipo</h2><p>Consulta disponibilidad y solicita un equipo para tus estudios.</p><a class="button button-small" href="<?= h(app_url('estudiante/catalogo.php')) ?>">Abrir catálogo</a></article>
  <article class="panel-card"><h2>Mis datos</h2><p>Actualiza tu correo, teléfono o contraseña.</p><a class="text-link" href="<?= h(app_url('estudiante/profile.php')) ?>">Editar perfil &nearr;</a></article>
  <article class="panel-card"><h2>Reportar un problema</h2><p>Informa una falla o incidente con el equipo prestado.</p><a class="text-link" href="<?= h(app_url('estudiante/incidentes.php')) ?>">Crear reporte &nearr;</a></article>
</section>

<!-- Tabla de alertas de vencimiento -->
<section class="panel-section">
  <h2>Alertas de vencimiento</h2>
  <?php if (!$alertas): ?>
    <p class="panel-muted">No tienes préstamos por vencer o atrasados.</p>
  <?php else: ?>
    <div class="panel-table-wrap">
      <table class="panel-table">
        <thead><tr><th>Equipo</th><th>Vencimiento</th><th>Estado</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($alertas as $alerta): ?>
            <?php $atrasado = $alerta['fecha_devolucion'] < date('Y-m-d'); ?>
            <tr>
              <td><?= h($alerta['nombre_equipos']) ?> (<?= h($alerta['codigo_activo']) ?>)</td>
              <td><?= h($alerta['fecha_devolucion']) ?></td>
              <td><?= $atrasado ? status_badge('atrasado') : status_badge('por vencer') ?></td>
              <td><a href="<?= h(app_url('estudiante/solicitudes.php')) ?>">Ver préstamo</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<!-- Tabla con las solicitudes enviadas recientemente -->
<section class="panel-section">
  <h2>Solicitudes recientes</h2>
  <?php if (!$solicitudesRecientes): ?>
    <p class="panel-muted">Todavía no has enviado solicitudes.</p>
  <?php else: ?>
    <div class="panel-table-wrap">
      <table class="panel-table">
        <thead><tr><th>Equipo</th><th>Desde</th><th>Hasta</th><th>Estado</th></tr></thead>
        <tbody>
          <?php foreach ($solicitudesRecientes as $solicitud): ?>
            <tr>
              <td>#<?= (int) $solicitud['id'] ?> · <?= h($solicitud['nombre_equipos']) ?></td>
              <td><?= h($solicitud['fecha_inicio']) ?></td>
              <td><?= h($solicitud['fecha_devolucion']) ?></td>
              <td><?= status_badge($solicitud['estado']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
<?php panel_end(); ?>




