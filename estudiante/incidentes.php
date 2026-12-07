<?php
require_once __DIR__ . '/../includes/app.php';

// Verificar el acceso del estudiante y preparar la base de datos
$usuario = require_role('estudiante');
$conexion = database_connection();

// Registrar un reporte de falla asociado a un préstamo
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  require_post_csrf();
  $solicitudId = filter_var(post_value('solicitud_id'), FILTER_VALIDATE_INT);
  $descripcion = post_value('descripcion');

  if (!$solicitudId || strlen($descripcion) < 10 || strlen($descripcion) > 2000) {
    set_flash('Selecciona un préstamo y describe el incidente (10 a 2000 caracteres).', 'error');
  } else {
    $consulta = $conexion->prepare(
      "SELECT equipo_id FROM solicitudes_prestamo
       WHERE id = :id AND estudiante_id = :estudiante_id AND estado IN ('entregada', 'devuelta')"
    );
    $consulta->execute(['id' => $solicitudId, 'estudiante_id' => $usuario['id']]);
    $equipoId = $consulta->fetchColumn();
    if (!$equipoId) {
      set_flash('Solo puedes reportar equipos asociados a tus préstamos.', 'error');
    } else {
      $insertar = $conexion->prepare(
        'INSERT INTO incidentes (estudiante_id, equipo_id, solicitud_prestamo_id, descripcion) VALUES (:estudiante_id, :equipo_id, :solicitud_id, :descripcion)'
      );
      $insertar->execute([
        'estudiante_id' => $usuario['id'],
        'equipo_id' => $equipoId,
        'solicitud_id' => $solicitudId,
        'descripcion' => $descripcion,
      ]);
      set_flash('El reporte fue enviado al administrador.');
    }
  }

  redirect_to('estudiante/incidentes.php');
}

// Obtener préstamos que pueden tener incidentes asociados
$consulta = $conexion->prepare(
  "SELECT lr.id, e.nombre AS nombre_equipos, e.codigo_activo
   FROM solicitudes_prestamo lr JOIN equipos e ON e.id = lr.equipo_id
   WHERE lr.estudiante_id = :estudiante_id AND lr.estado IN ('entregada', 'devuelta')
   ORDER BY lr.creado_en DESC"
);
$consulta->execute(['estudiante_id' => $usuario['id']]);
$prestamos = $consulta->fetchAll();

// Obtener los reportes enviados por el estudiante
$consulta = $conexion->prepare(
  'SELECT i.*, e.nombre AS nombre_equipos
   FROM incidentes i JOIN equipos e ON e.id = i.equipo_id
   WHERE i.estudiante_id = :estudiante_id ORDER BY i.creado_en DESC'
);
$consulta->execute(['estudiante_id' => $usuario['id']]);
$incidentes = $consulta->fetchAll();

panel_start('Reportar fallos o incidentes', $usuario);
?>
<!-- Formulario para crear un nuevo reporte de incidente -->
<section class="panel-section">
  <h2>Nuevo reporte</h2>
  <?php if (!$prestamos): ?>
    <p class="panel-muted">Podrás reportar equipos después de tener un préstamo aprobado y registrado.</p>
  <?php else: ?>
    <form class="panel-form" method="post">
      <input type="hidden" name="token_csrf" value="<?= h(csrf_token()) ?>">
      <div class="form-field"><label for="incidente-prestamo">Equipo relacionado</label><select id="incidente-prestamo" name="solicitud_id" required><option value="">Selecciona un préstamo</option>
        <?php foreach ($prestamos as $prestamo): ?><option value="<?= (int) $prestamo['id'] ?>">#<?= (int) $prestamo['id'] ?> · <?= h($prestamo['nombre_equipos']) ?> (<?= h($prestamo['codigo_activo']) ?>)</option><?php endforeach; ?>
      </select></div>
      <div class="form-field"><label for="incident-description">Describe la falla o incidente</label><textarea id="incident-description" name="descripcion" minlength="10" maxlength="2000" required></textarea></div>
      <button class="button" type="submit">Enviar reporte</button>
    </form>
  <?php endif; ?>
</section>
<!-- Tabla con los reportes enviados y su estado -->
<section class="panel-section">
  <h2>Mis reportes</h2>
  <?php if (!$incidentes): ?><p class="panel-muted">No has enviado reportes.</p><?php endif; ?>
  <div class="panel-table-wrap"><table class="panel-table">
    <thead><tr><th>Fecha</th><th>Equipo</th><th>Descripción</th><th>Estado</th></tr></thead>
    <tbody><?php foreach ($incidentes as $incidencia): ?><tr>
      <td><?= h($incidencia['creado_en']) ?></td><td><?= h($incidencia['nombre_equipos']) ?></td>
      <td><?= h($incidencia['descripcion']) ?></td><td><?= status_badge($incidencia['estado']) ?></td>
    </tr><?php endforeach; ?></tbody>
  </table></div>
</section>
<?php panel_end(); ?>




