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
  "SELECT e.*
   FROM equipos e
   WHERE e.estado = 'disponible'
     AND NOT EXISTS (
       SELECT 1 FROM solicitudes_prestamo lr
       WHERE lr.equipo_id = e.id
         AND lr.estado IN ('pendiente', 'aprobada', 'entregada')
         AND lr.fecha_inicio <= CURDATE() AND lr.fecha_devolucion >= CURDATE()
     )
   ORDER BY e.categoria, e.nombre"
)->fetchAll();

panel_start('Catálogo y disponibilidad', $usuario);
?>
<!-- Mostrar el catálogo y permitir solicitar equipos disponibles -->
<section class="panel-section">
  <div class="equipment-catalog-controls">
    <p class="panel-muted">Elige un equipo y las fechas. No se aceptan solicitudes si existe otra asignación que se cruce con el periodo.</p>
    <div class="panel-tabs equipment-category-toggle" role="group" aria-label="Filtrar equipos por categoría">
      <button class="panel-tab" type="button" data-equipment-filter="all" aria-pressed="true">Todos</button>
      <button class="panel-tab" type="button" data-equipment-filter="computadora" aria-pressed="false">Computadoras</button>
      <button class="panel-tab" type="button" data-equipment-filter="laptop" aria-pressed="false">Laptops</button>
      <button class="panel-tab" type="button" data-equipment-filter="calculadora" aria-pressed="false">Calculadoras</button>
    </div>
  </div>
  <div class="panel-grid">
    <?php foreach ($equipos as $item): ?>
      <article class="panel-card equipment-category-card" data-equipment-category="<?= h(strtolower($item['categoria'])) ?>">
        <p class="eyebrow"><?= h(ucfirst($item['categoria'])) ?> · <?= h($item['codigo_activo']) ?></p>
        <h2><?= h($item['nombre']) ?></h2>
        <p><?= h($item['descripcion'] ?: 'Sin descripción disponible.') ?></p>
        <p><?= status_badge('disponible') ?></p>
        <button class="button button-small" type="button" data-loan-form-toggle aria-expanded="false" aria-controls="loan-request-form-<?= (int) $item['id'] ?>">Solicitar préstamo</button>
        <?php if ($item['estado'] === 'disponible'): ?>
          <form class="equipment-loan-request-form" id="loan-request-form-<?= (int) $item['id'] ?>" method="post" data-loan-request-form hidden>
            <input type="hidden" name="token_csrf" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="equipo_id" value="<?= (int) $item['id'] ?>">
            <div class="form-field"><label for="start-<?= (int) $item['id'] ?>">Fecha de inicio</label><input id="start-<?= (int) $item['id'] ?>" type="date" name="fecha_inicio" min="<?= h(date('Y-m-d')) ?>" value="<?= h(date('Y-m-d')) ?>" required></div>
            <div class="form-field"><label for="due-<?= (int) $item['id'] ?>">Fecha de devolución</label><input id="due-<?= (int) $item['id'] ?>" type="date" name="fecha_devolucion" min="<?= h(date('Y-m-d', strtotime('+1 day'))) ?>" value="<?= h(date('Y-m-d', strtotime('+7 days'))) ?>" required></div>
            <div class="form-field"><label for="note-<?= (int) $item['id'] ?>">Nota (opcional)</label><textarea id="note-<?= (int) $item['id'] ?>" name="nota_solicitud" maxlength="500"></textarea></div>
            <div class="equipment-loan-request-actions">
              <button class="button button-small" type="submit">Enviar solicitud</button>
              <button class="button button-small button-outline" type="button" data-loan-form-cancel>Cancelar</button>
            </div>
          </form>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
  </div>
  <?php if ($equipos): ?><p class="panel-muted equipment-filter-empty" data-equipment-filter-empty hidden>No hay equipos en esta categoría.</p><?php endif; ?>
  <?php if (!$equipos): ?><p class="panel-muted">No hay equipos disponibles en este momento.</p><?php endif; ?>
</section>
<script src="<?= h(app_url('assets/js/main.js')) ?>"></script>
<?php panel_end(); ?>




