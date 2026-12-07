<?php
require_once __DIR__ . '/../includes/app.php';

// Verificar que el usuario sea estudiante y preparar la base de datos
$usuario = require_role('estudiante');
$conexion = database_connection();

// Procesar una nueva solicitud de préstamo
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  require_post_csrf();
  $equipoId = filter_var(post_value('equipo_id'), FILTER_VALIDATE_INT);
  $fechaInicio = post_value('fecha_inicio');
  $fechaDevolucion = post_value('fecha_devolucion');
  $nota = post_value('nota_solicitud');

  try {
    if (!$equipoId || !valid_date($fechaInicio) || !valid_date($fechaDevolucion) ||
        $fechaInicio < date('Y-m-d') || $fechaDevolucion <= $fechaInicio || strlen($nota) > 500) {
      throw new InvalidArgumentException('Selecciona un equipo y un periodo de préstamo válido.');
    }

    $conexion->beginTransaction();
    $bloqueo = $conexion->prepare('SELECT estado FROM equipos WHERE id = :id FOR UPDATE');
    $bloqueo->execute(['id' => $equipoId]);
    $estadoEquipo = $bloqueo->fetchColumn();

    if ($estadoEquipo !== 'disponible') {
      throw new InvalidArgumentException('Ese equipo no está disponible para solicitarse.');
    }
    if (existe_conflicto_prestamo($conexion, $equipoId, $fechaInicio, $fechaDevolucion)) {
      throw new InvalidArgumentException('El equipo ya tiene una solicitud o préstamo en ese periodo.');
    }

    $insertar = $conexion->prepare(
      'INSERT INTO solicitudes_prestamo (estudiante_id, equipo_id, fecha_inicio, fecha_devolucion, nota_solicitud)
       VALUES (:estudiante_id, :equipo_id, :fecha_inicio, :fecha_devolucion, :nota_solicitud)'
    );
    $insertar->execute([
      'estudiante_id' => $usuario['id'],
      'equipo_id' => $equipoId,
      'fecha_inicio' => $fechaInicio,
      'fecha_devolucion' => $fechaDevolucion,
      'nota_solicitud' => $nota === '' ? null : $nota,
    ]);
    $solicitudId = (int) $conexion->lastInsertId();
    registrar_evento_prestamo($conexion, $solicitudId, $usuario['id'], 'solicitud_creada', 'Solicitud enviada por el estudiante.');
    $conexion->commit();
    set_flash('Solicitud enviada. El administrador revisará la disponibilidad.');
    redirect_to('estudiante/solicitudes.php');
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
}

// Cargar los equipos disponibles y su estado actual
$equipos = $conexion->query(
  "SELECT e.*,
          CASE WHEN e.estado = 'disponible' AND NOT EXISTS (
            SELECT 1 FROM solicitudes_prestamo lr
            WHERE lr.equipo_id = e.id
              AND lr.estado IN ('pendiente', 'aprobada', 'entregada')
              AND lr.fecha_inicio <= CURDATE() AND lr.fecha_devolucion >= CURDATE()
          ) THEN 1 ELSE 0 END AS disponible_actualmente
   FROM equipos e
   WHERE e.estado <> 'inactivo'
   ORDER BY e.categoria, e.nombre"
)->fetchAll();

panel_start('Catálogo y disponibilidad', $usuario);
?>
<!-- Mostrar el catálogo y permitir solicitar equipos disponibles -->
<section class="panel-section">
  <p class="panel-muted">Elige un equipo y las fechas. No se aceptan solicitudes si existe otra asignación que se cruce con el periodo.</p>
  <div class="panel-grid">
    <?php foreach ($equipos as $item): ?>
      <?php $estadoVisible = $item['estado'] === 'disponible' && !$item['disponible_actualmente'] ? 'ocupado' : $item['estado']; ?>
      <article class="panel-card">
        <p class="eyebrow"><?= h($item['categoria']) ?> · <?= h($item['codigo_activo']) ?></p>
        <h2><?= h($item['nombre']) ?></h2>
        <p><?= h($item['descripcion'] ?: 'Sin descripción disponible.') ?></p>
        <p><?= status_badge($estadoVisible) ?></p>
        <?php if ($item['estado'] === 'disponible'): ?>
          <form method="post">
            <input type="hidden" name="token_csrf" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="equipo_id" value="<?= (int) $item['id'] ?>">
            <div class="form-field"><label for="start-<?= (int) $item['id'] ?>">Fecha de inicio</label><input id="start-<?= (int) $item['id'] ?>" type="date" name="fecha_inicio" min="<?= h(date('Y-m-d')) ?>" value="<?= h(date('Y-m-d')) ?>" required></div>
            <div class="form-field"><label for="due-<?= (int) $item['id'] ?>">Fecha de devolución</label><input id="due-<?= (int) $item['id'] ?>" type="date" name="fecha_devolucion" min="<?= h(date('Y-m-d', strtotime('+1 day'))) ?>" value="<?= h(date('Y-m-d', strtotime('+7 days'))) ?>" required></div>
            <div class="form-field"><label for="note-<?= (int) $item['id'] ?>">Nota (opcional)</label><textarea id="note-<?= (int) $item['id'] ?>" name="nota_solicitud" maxlength="500"></textarea></div>
            <button class="button button-small" type="submit">Solicitar préstamo</button>
          </form>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
  </div>
  <?php if (!$equipos): ?><p class="panel-muted">No hay equipos publicados en el catálogo por ahora.</p><?php endif; ?>
</section>
<?php panel_end(); ?>




