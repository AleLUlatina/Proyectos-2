<?php
require_once __DIR__ . '/../includes/app.php';

// Verificar el rol administrador
$usuario = require_role('administrador');

// Consultar todos los movimientos registrados en los préstamos
$eventos = database_connection()->query(
  'SELECT ev.creado_en, ev.tipo_evento, ev.detalles, lr.id AS solicitud_id, lr.estado AS estado_solicitud,
          e.nombre AS nombre_equipos, e.codigo_activo, student.nombre_completo AS nombre_estudiante,
          actor.nombre_completo AS nombre_actor
   FROM eventos_prestamo ev
   JOIN solicitudes_prestamo lr ON lr.id = ev.solicitud_prestamo_id
   JOIN equipos e ON e.id = lr.equipo_id
   JOIN usuarios student ON student.id = lr.estudiante_id
   LEFT JOIN usuarios actor ON actor.id = ev.actor_id
   ORDER BY ev.creado_en DESC, ev.id DESC'
)->fetchAll();

panel_start('Historial y trazabilidad', $usuario);
?>
<!-- Tabla general de trazabilidad de préstamos -->
<section class="panel-section">
  <h2>Movimientos de préstamos</h2>
  <?php if (!$eventos): ?><p class="panel-muted">Aún no hay movimientos registrados.</p><?php endif; ?>
  <div class="panel-table-wrap"><table class="panel-table">
    <thead><tr><th>Fecha</th><th>Solicitud</th><th>Estudiante</th><th>Equipo</th><th>Movimiento</th><th>Detalle</th><th>Registrado por</th></tr></thead>
    <tbody><?php foreach ($eventos as $evento): ?><tr>
      <td><?= h($evento['creado_en']) ?></td><td>#<?= (int) $evento['solicitud_id'] ?> · <?= status_badge($evento['estado_solicitud']) ?></td>
      <td><?= h($evento['nombre_estudiante']) ?></td><td><?= h($evento['nombre_equipos']) ?> (<?= h($evento['codigo_activo']) ?>)</td>
      <td><?= h(str_replace('_', ' ', $evento['tipo_evento'])) ?></td><td><?= h($evento['detalles'] ?: '—') ?></td>
      <td><?= h($evento['nombre_actor'] ?: 'Sistema') ?></td>
    </tr><?php endforeach; ?></tbody>
  </table></div>
</section>
<?php panel_end(); ?>




