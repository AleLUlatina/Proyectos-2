<?php
require_once __DIR__ . '/../includes/app.php';

// Verificar el rol del estudiante y preparar la conexión
$usuario = require_role('estudiante');
$conexion = database_connection();

// Procesar cancelaciones y solicitudes de prórroga
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  require_post_csrf();
  $accion = post_value('accion');
  $solicitudId = filter_var(post_value('solicitud_id'), FILTER_VALIDATE_INT);

  try {
    if ($accion === 'cancelar' && $solicitudId) {
      $conexion->beginTransaction();
      $consulta = $conexion->prepare(
        'SELECT estado FROM solicitudes_prestamo WHERE id = :id AND estudiante_id = :estudiante_id FOR UPDATE'
      );
      $consulta->execute(['id' => $solicitudId, 'estudiante_id' => $usuario['id']]);
      if ($consulta->fetchColumn() !== 'pendiente') {
        throw new InvalidArgumentException('Solo puedes cancelar tus propias solicitudes pendientes.');
      }
      $actualizar = $conexion->prepare("UPDATE solicitudes_prestamo SET estado = 'cancelada' WHERE id = :id");
      $actualizar->execute(['id' => $solicitudId]);
      registrar_evento_prestamo($conexion, (int) $solicitudId, (int) $usuario['id'], 'solicitud_cancelada', 'Cancelada por el estudiante.');
      $conexion->commit();
      set_flash('Solicitud cancelada.');
    } elseif ($accion === 'solicitar_extension' && $solicitudId) {
      $nuevaFechaDevolucion = post_value('fecha_devolucion_solicitada');
      $motivo = post_value('motivo');
      if (!valid_date($nuevaFechaDevolucion) || strlen($motivo) < 5 || strlen($motivo) > 500) {
        throw new InvalidArgumentException('Indica una fecha nueva válida y explica el motivo de la prórroga.');
      }

      $conexion->beginTransaction();
      $consulta = $conexion->prepare(
        "SELECT id, fecha_devolucion, estado FROM solicitudes_prestamo
         WHERE id = :id AND estudiante_id = :estudiante_id FOR UPDATE"
      );
      $consulta->execute(['id' => $solicitudId, 'estudiante_id' => $usuario['id']]);
      $prestamo = $consulta->fetch();
      if (!$prestamo || $prestamo['estado'] !== 'entregada' || $nuevaFechaDevolucion <= $prestamo['fecha_devolucion']) {
        throw new InvalidArgumentException('La prórroga requiere un préstamo activo y una fecha posterior al vencimiento actual.');
      }
      $extensionPendiente = $conexion->prepare(
        "SELECT id FROM solicitudes_extension WHERE solicitud_prestamo_id = :solicitud_id AND estado = 'pendiente' LIMIT 1"
      );
      $extensionPendiente->execute(['solicitud_id' => $solicitudId]);
      if ($extensionPendiente->fetchColumn()) {
        throw new InvalidArgumentException('Ya tienes una prórroga pendiente para este préstamo.');
      }

      $insertar = $conexion->prepare(
        'INSERT INTO solicitudes_extension (solicitud_prestamo_id, fecha_devolucion_solicitada, motivo) VALUES (:solicitud_id, :fecha_devolucion, :motivo)'
      );
      $insertar->execute(['solicitud_id' => $solicitudId, 'fecha_devolucion' => $nuevaFechaDevolucion, 'motivo' => $motivo]);
      registrar_evento_prestamo($conexion, (int) $solicitudId, (int) $usuario['id'], 'prorroga_solicitada', 'Fecha solicitada: ' . $nuevaFechaDevolucion);
      $conexion->commit();
      set_flash('Solicitud de prórroga enviada al administrador.');
    } else {
      throw new InvalidArgumentException('La acción solicitada no es válida.');
    }
  } catch (InvalidArgumentException $exception) {
    if ($conexion->inTransaction()) {
      $conexion->rollBack();
    }
    set_flash($exception->getMessage(), 'error');
  } catch (PDOException $exception) {
    if ($conexion->inTransaction()) {
      $conexion->rollBack();
    }
    throw $exception;
  }

  redirect_to('estudiante/solicitudes.php');
}

// Obtener todas las solicitudes y préstamos del estudiante
$consulta = $conexion->prepare(
  'SELECT lr.*, e.nombre AS nombre_equipos, e.codigo_activo
   FROM solicitudes_prestamo lr JOIN equipos e ON e.id = lr.equipo_id
   WHERE lr.estudiante_id = :estudiante_id
   ORDER BY lr.creado_en DESC'
);
$consulta->execute(['estudiante_id' => $usuario['id']]);
$solicitudes = $consulta->fetchAll();

// Obtener las prórrogas asociadas a los préstamos del estudiante
$consulta = $conexion->prepare(
  'SELECT er.*, lr.equipo_id, e.nombre AS nombre_equipos
   FROM solicitudes_extension er
   JOIN solicitudes_prestamo lr ON lr.id = er.solicitud_prestamo_id
   JOIN equipos e ON e.id = lr.equipo_id
   WHERE lr.estudiante_id = :estudiante_id
   ORDER BY er.creado_en DESC'
);
$consulta->execute(['estudiante_id' => $usuario['id']]);
$extensiones = $consulta->fetchAll();

panel_start('Mis solicitudes y préstamos', $usuario);
?>
<!-- Tabla de solicitudes, estados y acciones disponibles -->
<section class="panel-section">
  <h2>Solicitudes</h2>
  <?php if (!$solicitudes): ?><p class="panel-muted">Aún no tienes solicitudes. Explora el <a href="<?= h(app_url('estudiante/catalogo.php')) ?>">catálogo</a>.</p><?php endif; ?>
  <div class="panel-table-wrap"><table class="panel-table">
    <thead><tr><th>Equipo</th><th>Periodo</th><th>Estado</th><th>Información</th><th>Acción</th></tr></thead>
    <tbody><?php foreach ($solicitudes as $solicitud): ?><tr>
      <td><?= h($solicitud['nombre_equipos']) ?> (<?= h($solicitud['codigo_activo']) ?>)</td>
      <td><?= h($solicitud['fecha_inicio']) ?> – <?= h($solicitud['fecha_devolucion']) ?></td>
      <td><?= status_badge($solicitud['estado']) ?></td>
      <td><?= h($solicitud['motivo_rechazo'] ?: $solicitud['nota_solicitud'] ?: '—') ?></td>
      <td>
        <?php if ($solicitud['estado'] === 'pendiente'): ?>
          <form method="post"><input type="hidden" name="token_csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="accion" value="cancelar"><input type="hidden" name="solicitud_id" value="<?= (int) $solicitud['id'] ?>"><button class="button button-small button-outline" type="submit">Cancelar</button></form>
        <?php elseif ($solicitud['estado'] === 'entregada'): ?>
          <form method="post" class="panel-inline-form">
            <input type="hidden" name="token_csrf" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="accion" value="solicitar_extension">
            <input type="hidden" name="solicitud_id" value="<?= (int) $solicitud['id'] ?>">
            <input type="date" name="fecha_devolucion_solicitada" min="<?= h(date('Y-m-d', strtotime($solicitud['fecha_devolucion'] . ' +1 day'))) ?>" required aria-label="Nueva fecha de devolución">
            <input name="motivo" maxlength="500" required placeholder="Motivo de prórroga" aria-label="Motivo de prórroga">
            <button class="button button-small" type="submit">Solicitar prórroga</button>
          </form>
        <?php else: ?>—<?php endif; ?>
      </td>
    </tr><?php endforeach; ?></tbody>
  </table></div>
</section>
<!-- Tabla con el historial de prórrogas solicitadas -->
<section class="panel-section">
  <h2>Prórrogas solicitadas</h2>
  <?php if (!$extensiones): ?><p class="panel-muted">No has solicitado prórrogas.</p><?php endif; ?>
  <div class="panel-table-wrap"><table class="panel-table">
    <thead><tr><th>Equipo</th><th>Nueva fecha</th><th>Motivo</th><th>Estado</th><th>Enviado</th></tr></thead>
    <tbody><?php foreach ($extensiones as $extension): ?><tr>
      <td><?= h($extension['nombre_equipos']) ?></td><td><?= h($extension['fecha_devolucion_solicitada']) ?></td>
      <td><?= h($extension['motivo']) ?></td><td><?= status_badge($extension['estado']) ?></td>
      <td><?= h($extension['creado_en']) ?></td>
    </tr><?php endforeach; ?></tbody>
  </table></div>
</section>
<?php panel_end(); ?>




