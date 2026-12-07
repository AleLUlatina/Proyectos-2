<?php
require_once __DIR__ . '/../includes/app.php';

// Verificar el acceso del administrador y preparar la base de datos
$usuario = require_role('administrador');
$conexion = database_connection();

// Procesar decisiones sobre solicitudes, préstamos, prórrogas e incidencias
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  require_post_csrf();
  $accion = post_value('accion');
  $solicitudId = filter_var(post_value('solicitud_id'), FILTER_VALIDATE_INT);

  try {
    if ($accion === 'revisar_solicitud' && $solicitudId) {
      $decision = post_value('decision_administrador');
      $motivo = post_value('motivo');
      if (!in_array($decision, ['aprobar', 'rechazar'], true) ||
          ($decision === 'rechazar' && strlen($motivo) < 3)) {
        throw new InvalidArgumentException('Indica si apruebas o rechazas; el rechazo necesita un motivo.');
      }

      $conexion->beginTransaction();
      $consulta = $conexion->prepare('SELECT equipo_id, fecha_inicio, fecha_devolucion, estado FROM solicitudes_prestamo WHERE id = :id FOR UPDATE');
      $consulta->execute(['id' => $solicitudId]);
      $solicitud = $consulta->fetch();
      if (!$solicitud || $solicitud['estado'] !== 'pendiente') {
        throw new InvalidArgumentException('La solicitud ya fue atendida o no existe.');
      }
      $bloqueoEquipo = $conexion->prepare('SELECT estado FROM equipos WHERE id = :id FOR UPDATE');
      $bloqueoEquipo->execute(['id' => $solicitud['equipo_id']]);
      if ($bloqueoEquipo->fetchColumn() !== 'disponible') {
        throw new InvalidArgumentException('El equipo no está disponible para aprobarse.');
      }
      if ($decision === 'aprobar' &&
          existe_conflicto_prestamo($conexion, (int) $solicitud['equipo_id'], $solicitud['fecha_inicio'], $solicitud['fecha_devolucion'], $solicitudId)) {
        throw new InvalidArgumentException('Existe otra solicitud o préstamo en el mismo periodo. Resuélvelo antes de aprobar.');
      }

      $nuevoEstado = $decision === 'aprobar' ? 'aprobada' : 'rechazada';
      $actualizar = $conexion->prepare(
        'UPDATE solicitudes_prestamo SET estado = :estado, motivo_rechazo = :motivo, revisado_por = :revisor, revisado_en = NOW() WHERE id = :id'
      );
      $actualizar->execute([
        'estado' => $nuevoEstado,
        'motivo' => $decision === 'rechazar' ? $motivo : null,
        'revisor' => $usuario['id'],
        'id' => $solicitudId,
      ]);
      registrar_evento_prestamo(
        $conexion,
        (int) $solicitudId,
        (int) $usuario['id'],
        $decision === 'aprobar' ? 'solicitud_aprobada' : 'solicitud_rechazada',
        $decision === 'rechazar' ? $motivo : 'Solicitud aprobada por el administrador.'
      );
      $conexion->commit();
      set_flash($decision === 'aprobar' ? 'Solicitud aprobada.' : 'Solicitud rechazada.');
    } elseif (in_array($accion, ['entregar', 'devolver'], true) && $solicitudId) {
      $conexion->beginTransaction();
      $consulta = $conexion->prepare('SELECT equipo_id, fecha_inicio, fecha_devolucion, estado FROM solicitudes_prestamo WHERE id = :id FOR UPDATE');
      $consulta->execute(['id' => $solicitudId]);
      $solicitud = $consulta->fetch();
      $estadoEsperado = $accion === 'entregar' ? 'aprobada' : 'entregada';
      if (!$solicitud || $solicitud['estado'] !== $estadoEsperado) {
        throw new InvalidArgumentException('El préstamo no está en el estado requerido para esta operación.');
      }
      $bloqueoEquipo = $conexion->prepare('SELECT estado FROM equipos WHERE id = :id FOR UPDATE');
      $bloqueoEquipo->execute(['id' => $solicitud['equipo_id']]);
      if ($bloqueoEquipo->fetchColumn() !== 'disponible') {
        throw new InvalidArgumentException('El equipo no está disponible para esta operación.');
      }
      if ($accion === 'entregar' &&
          ($solicitud['fecha_inicio'] > date('Y-m-d') || $solicitud['fecha_devolucion'] < date('Y-m-d'))) {
        throw new InvalidArgumentException('La entrega solo puede registrarse durante el periodo aprobado.');
      }
      if ($accion === 'entregar' &&
          existe_conflicto_prestamo($conexion, (int) $solicitud['equipo_id'], $solicitud['fecha_inicio'], $solicitud['fecha_devolucion'], $solicitudId)) {
        throw new InvalidArgumentException('Hay otra asignación incompatible; no se puede registrar la entrega.');
      }

      $nuevoEstado = $accion === 'entregar' ? 'entregada' : 'devuelta';
      $columnaFecha = $accion === 'entregar' ? 'entregado_en' : 'devuelto_en';
      $actualizar = $conexion->prepare(
        "UPDATE solicitudes_prestamo SET estado = :estado, {$columnaFecha} = NOW() WHERE id = :id"
      );
      $actualizar->execute(['estado' => $nuevoEstado, 'id' => $solicitudId]);
      registrar_evento_prestamo(
        $conexion,
        (int) $solicitudId,
        (int) $usuario['id'],
        $accion === 'entregar' ? 'equipo_entregado' : 'equipo_devuelto',
        $accion === 'entregar' ? 'Entrega física registrada.' : 'Devolución física registrada.'
      );
      $conexion->commit();
      set_flash($accion === 'entregar' ? 'Entrega del equipo registrada.' : 'Devolución registrada; el equipo vuelve a estar disponible.');
    } elseif ($accion === 'revisar_extension' && $solicitudId) {
      $decision = post_value('decision_administrador');
      if (!in_array($decision, ['aprobar', 'rechazar'], true)) {
        throw new InvalidArgumentException('La decisión para la prórroga no es válida.');
      }

      $conexion->beginTransaction();
      $consulta = $conexion->prepare(
        'SELECT er.solicitud_prestamo_id, er.fecha_devolucion_solicitada, er.estado, lr.equipo_id, lr.fecha_inicio, lr.fecha_devolucion, lr.estado AS estado_prestamo
         FROM solicitudes_extension er
         JOIN solicitudes_prestamo lr ON lr.id = er.solicitud_prestamo_id
         WHERE er.id = :id
         FOR UPDATE'
      );
      $consulta->execute(['id' => $solicitudId]);
      $prorroga = $consulta->fetch();
      if (!$prorroga || $prorroga['estado'] !== 'pendiente' || $prorroga['estado_prestamo'] !== 'entregada') {
        throw new InvalidArgumentException('La prórroga ya fue atendida o el préstamo no está activo.');
      }
      $bloqueoEquipo = $conexion->prepare('SELECT id FROM equipos WHERE id = :id FOR UPDATE');
      $bloqueoEquipo->execute(['id' => $prorroga['equipo_id']]);
      if ($decision === 'aprobar' &&
          ($prorroga['fecha_devolucion_solicitada'] <= $prorroga['fecha_devolucion'] ||
           existe_conflicto_prestamo(
             $conexion,
             (int) $prorroga['equipo_id'],
             $prorroga['fecha_inicio'],
             $prorroga['fecha_devolucion_solicitada'],
             (int) $prorroga['solicitud_prestamo_id']
           ))) {
        throw new InvalidArgumentException('La nueva fecha no es válida o se cruza con otra asignación.');
      }

      $actualizar = $conexion->prepare(
        'UPDATE solicitudes_extension SET estado = :estado, revisado_por = :revisor, revisado_en = NOW() WHERE id = :id'
      );
      $actualizar->execute([
        'estado' => $decision === 'aprobar' ? 'aprobada' : 'rechazada',
        'revisor' => $usuario['id'],
        'id' => $solicitudId,
      ]);
      if ($decision === 'aprobar') {
        $actualizarPrestamo = $conexion->prepare('UPDATE solicitudes_prestamo SET fecha_devolucion = :fecha_devolucion WHERE id = :id');
        $actualizarPrestamo->execute([
          'fecha_devolucion' => $prorroga['fecha_devolucion_solicitada'],
          'id' => $prorroga['solicitud_prestamo_id'],
        ]);
      }
      registrar_evento_prestamo(
        $conexion,
        (int) $prorroga['solicitud_prestamo_id'],
        (int) $usuario['id'],
        $decision === 'aprobar' ? 'prorroga_aprobada' : 'prorroga_rechazada',
        $decision === 'aprobar' ? 'Nueva fecha de devolución: ' . $prorroga['fecha_devolucion_solicitada'] : 'Prórroga rechazada.'
      );
      $conexion->commit();
      set_flash($decision === 'aprobar' ? 'Prórroga aprobada y fecha actualizada.' : 'Prórroga rechazada.');
    } elseif ($accion === 'actualizar_incidencia') {
      $incidenciaId = filter_var(post_value('incidencia_id'), FILTER_VALIDATE_INT);
      $estadoIncidencia = post_value('estado');
      if (!$incidenciaId || !in_array($estadoIncidencia, ['en_revision', 'resuelto'], true)) {
        throw new InvalidArgumentException('Selecciona una incidencia y un estado válidos.');
      }
      $actualizar = $conexion->prepare(
        "UPDATE incidentes SET estado = :estado, revisado_por = :revisor, revisado_en = NOW()
         WHERE id = :id AND estado <> 'resuelto'"
      );
      $actualizar->execute(['estado' => $estadoIncidencia, 'revisor' => $usuario['id'], 'id' => $incidenciaId]);
      set_flash($actualizar->rowCount() ? 'Estado de la incidencia actualizado.' : 'La incidencia ya estaba resuelta o no existe.', 'warning');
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

  $pestanaPorAccion = [
    'revisar_solicitud' => 'solicitudes',
    'entregar' => 'prestamos',
    'devolver' => 'prestamos',
    'revisar_extension' => 'prorrogas',
    'actualizar_incidencia' => 'incidencias',
  ];
  redirect_to('admin/solicitudes.php#' . ($pestanaPorAccion[$accion] ?? 'solicitudes'));
}

// Consultar solicitudes pendientes de revisión
$pendientes = $conexion->query(
  "SELECT lr.*, u.nombre_completo AS nombre_estudiante, e.nombre AS nombre_equipos, e.codigo_activo
   FROM solicitudes_prestamo lr JOIN usuarios u ON u.id = lr.estudiante_id JOIN equipos e ON e.id = lr.equipo_id
   WHERE lr.estado = 'pendiente' ORDER BY lr.creado_en ASC"
)->fetchAll();
// Consultar préstamos aprobados o ya entregados
$activos = $conexion->query(
  "SELECT lr.*, u.nombre_completo AS nombre_estudiante, e.nombre AS nombre_equipos, e.codigo_activo
   FROM solicitudes_prestamo lr JOIN usuarios u ON u.id = lr.estudiante_id JOIN equipos e ON e.id = lr.equipo_id
   WHERE lr.estado IN ('aprobada', 'entregada') ORDER BY lr.fecha_inicio ASC"
)->fetchAll();
// Consultar prórrogas pendientes
$prorrogas = $conexion->query(
  "SELECT er.*, lr.estudiante_id, lr.fecha_devolucion, u.nombre_completo AS nombre_estudiante, e.nombre AS nombre_equipos
   FROM solicitudes_extension er
   JOIN solicitudes_prestamo lr ON lr.id = er.solicitud_prestamo_id
   JOIN usuarios u ON u.id = lr.estudiante_id
   JOIN equipos e ON e.id = lr.equipo_id
   WHERE er.estado = 'pendiente'
   ORDER BY er.creado_en ASC"
)->fetchAll();
// Consultar incidencias que aún no están resueltas
$incidentes = $conexion->query(
  "SELECT i.*, u.nombre_completo AS nombre_estudiante, e.nombre AS nombre_equipos
   FROM incidentes i JOIN usuarios u ON u.id = i.estudiante_id JOIN equipos e ON e.id = i.equipo_id
   WHERE i.estado <> 'resuelto' ORDER BY i.creado_en ASC"
)->fetchAll();

panel_start('Gestión de préstamos', $usuario);
?>
<section class="panel-section management-content">
  <div class="history-section-heading management-section-heading">
    <h2 data-management-heading>Solicitudes pendientes</h2>
    <div class="panel-tabs" role="tablist" aria-label="Secciones de préstamos">
      <button class="panel-tab" id="tab-solicitudes" type="button" role="tab" aria-controls="solicitudes" data-management-tab="solicitudes" data-management-title="Solicitudes pendientes">Solicitudes</button>
      <button class="panel-tab" id="tab-prestamos" type="button" role="tab" aria-controls="prestamos" data-management-tab="prestamos" data-management-title="Préstamos">Préstamos</button>
      <button class="panel-tab" id="tab-prorrogas" type="button" role="tab" aria-controls="prorrogas" data-management-tab="prorrogas" data-management-title="Solicitudes de prórroga">Prórrogas</button>
      <button class="panel-tab" id="tab-incidencias" type="button" role="tab" aria-controls="incidencias" data-management-tab="incidencias" data-management-title="Incidencias reportadas">Incidencias</button>
    </div>
  </div>
<!-- Sección para aprobar o rechazar solicitudes -->
<section id="solicitudes" role="tabpanel" aria-labelledby="tab-solicitudes" tabindex="0" data-management-panel="solicitudes">
  <?php if (!$pendientes): ?><p class="panel-muted">No hay solicitudes por revisar.</p><?php endif; ?>
  <div class="panel-table-wrap"><table class="panel-table">
    <thead><tr><th>Estudiante</th><th>Equipo</th><th>Periodo</th><th>Nota</th><th>Decisión</th></tr></thead>
    <tbody><?php foreach ($pendientes as $solicitud): ?><tr>
      <td><?= h($solicitud['nombre_estudiante']) ?></td>
      <td><?= h($solicitud['nombre_equipos']) ?> (<?= h($solicitud['codigo_activo']) ?>)</td>
      <td><?= h($solicitud['fecha_inicio']) ?> – <?= h($solicitud['fecha_devolucion']) ?></td>
      <td><?= h($solicitud['nota_solicitud'] ?: '—') ?></td>
      <td><form method="post" class="panel-inline-form rejection-review-form">
        <input type="hidden" name="token_csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="accion" value="revisar_solicitud">
        <input type="hidden" name="solicitud_id" value="<?= (int) $solicitud['id'] ?>">
        <div class="rejection-review-actions" data-rejection-actions>
          <button class="button button-small" name="decision_administrador" value="aprobar" type="submit">Aprobar</button>
          <button class="button button-small button-outline" type="button" data-rejection-toggle aria-expanded="false" aria-controls="rejection-reason-<?= (int) $solicitud['id'] ?>">Rechazar</button>
        </div>
        <div class="rejection-reason-fields" id="rejection-reason-<?= (int) $solicitud['id'] ?>" data-rejection-panel hidden>
          <input name="motivo" placeholder="Motivo de rechazo" aria-label="Motivo de rechazo" minlength="3" required disabled>
          <button class="button button-small button-outline" name="decision_administrador" value="rechazar" type="submit">Confirmar rechazo</button>
          <button class="button button-small button-outline" type="button" data-rejection-cancel>Cancelar</button>
        </div>
      </form></td>
    </tr><?php endforeach; ?></tbody>
  </table></div>
</section>

<!-- Sección para registrar entregas y devoluciones -->
<section id="prestamos" role="tabpanel" aria-labelledby="tab-prestamos" tabindex="0" data-management-panel="prestamos">
  <?php if (!$activos): ?><p class="panel-muted">No hay préstamos activos.</p><?php endif; ?>
  <div class="panel-table-wrap"><table class="panel-table">
    <thead><tr><th>Estudiante</th><th>Equipo</th><th>Estado</th><th>Vence</th><th>Registro físico</th></tr></thead>
    <tbody><?php foreach ($activos as $solicitud): ?><tr>
      <td><?= h($solicitud['nombre_estudiante']) ?></td>
      <td><?= h($solicitud['nombre_equipos']) ?> (<?= h($solicitud['codigo_activo']) ?>)</td>
      <td><?= status_badge($solicitud['estado']) ?></td>
      <td><?= h($solicitud['fecha_devolucion']) ?></td>
      <td>
        <?php if ($solicitud['estado'] === 'aprobada'): ?>
          <form method="post"><input type="hidden" name="token_csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="accion" value="entregar"><input type="hidden" name="solicitud_id" value="<?= (int) $solicitud['id'] ?>"><button class="button button-small" type="submit">Registrar entrega</button></form>
        <?php else: ?>
          <form method="post"><input type="hidden" name="token_csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="accion" value="devolver"><input type="hidden" name="solicitud_id" value="<?= (int) $solicitud['id'] ?>"><button class="button button-small" type="submit">Registrar devolución</button></form>
        <?php endif; ?>
      </td>
    </tr><?php endforeach; ?></tbody>
  </table></div>
</section>

<!-- Sección para aprobar o rechazar prórrogas -->
<section id="prorrogas" role="tabpanel" aria-labelledby="tab-prorrogas" tabindex="0" data-management-panel="prorrogas">
  <?php if (!$prorrogas): ?><p class="panel-muted">No hay prórrogas pendientes.</p><?php endif; ?>
  <div class="panel-table-wrap"><table class="panel-table">
    <thead><tr><th>Estudiante</th><th>Equipo</th><th>Vence actualmente</th><th>Nueva fecha</th><th>Motivo</th><th>Decisión</th></tr></thead>
    <tbody><?php foreach ($prorrogas as $prorroga): ?><tr>
      <td><?= h($prorroga['nombre_estudiante']) ?></td><td><?= h($prorroga['nombre_equipos']) ?></td>
      <td><?= h($prorroga['fecha_devolucion']) ?></td><td><?= h($prorroga['fecha_devolucion_solicitada']) ?></td>
      <td><?= h($prorroga['motivo']) ?></td>
      <td><form method="post" class="panel-inline-form">
        <input type="hidden" name="token_csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="accion" value="revisar_extension">
        <input type="hidden" name="solicitud_id" value="<?= (int) $prorroga['id'] ?>">
        <button class="button button-small" name="decision_administrador" value="aprobar" type="submit">Aprobar</button>
        <button class="button button-small button-outline" name="decision_administrador" value="rechazar" type="submit">Rechazar</button>
      </form></td>
    </tr><?php endforeach; ?></tbody>
  </table></div>
</section>

<!-- Sección para actualizar el estado de las incidencias -->
<section id="incidencias" role="tabpanel" aria-labelledby="tab-incidencias" tabindex="0" data-management-panel="incidencias">
  <?php if (!$incidentes): ?><p class="panel-muted">No hay incidencias abiertas.</p><?php endif; ?>
  <div class="panel-table-wrap"><table class="panel-table">
    <thead><tr><th>Estudiante</th><th>Equipo</th><th>Descripción</th><th>Estado</th><th>Actualizar</th></tr></thead>
    <tbody><?php foreach ($incidentes as $incidencia): ?><tr>
      <td><?= h($incidencia['nombre_estudiante']) ?></td><td><?= h($incidencia['nombre_equipos']) ?></td>
      <td><?= h($incidencia['descripcion']) ?></td><td><?= status_badge($incidencia['estado']) ?></td>
      <td><form method="post" class="panel-inline-form">
        <input type="hidden" name="token_csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="accion" value="actualizar_incidencia">
        <input type="hidden" name="incidencia_id" value="<?= (int) $incidencia['id'] ?>">
        <select name="estado"><option value="en_revision">En revisión</option><option value="resuelto">Resuelta</option></select>
        <button class="button button-small" type="submit">Guardar</button>
      </form></td>
    </tr><?php endforeach; ?></tbody>
  </table></div>
</section>
  </section>
<script src="<?= h(app_url('assets/js/main.js')) ?>"></script>
<?php panel_end(); ?>




