<?php
require_once __DIR__ . '/../includes/app.php';

// Verificar el rol del estudiante
$usuario = require_role('estudiante');

// Consultar los movimientos registrados en sus solicitudes
$consulta = database_connection()->prepare(
  'SELECT ev.creado_en, ev.tipo_evento, ev.detalles, lr.id AS solicitud_id, lr.estado AS estado_solicitud,
          e.nombre AS nombre_equipos, e.codigo_activo, actor.nombre_completo AS nombre_actor
   FROM eventos_prestamo ev
   JOIN solicitudes_prestamo lr ON lr.id = ev.solicitud_prestamo_id
   JOIN equipos e ON e.id = lr.equipo_id
   LEFT JOIN usuarios actor ON actor.id = ev.actor_id
   WHERE lr.estudiante_id = :estudiante_id
   ORDER BY ev.creado_en DESC, ev.id DESC'
);
$consulta->execute(['estudiante_id' => $usuario['id']]);
$eventos = $consulta->fetchAll();

panel_start('Historial de solicitudes', $usuario);
?>
<!-- Mostrar la trazabilidad de los movimientos del estudiante -->
<section class="panel-section">
  <h2>Movimientos y trazabilidad</h2>
  <?php if (!isset($eventos) || !$eventos): ?><p class="panel-muted">Aún no tienes movimientos registrados.</p><?php endif; ?>
  <div class="panel-table-wrap"><table class="panel-table">
    <thead><tr><th>Fecha</th><th>Solicitud</th><th>Equipo</th><th>Movimiento</th><th>Detalle</th><th>Registrado por</th></tr></thead>
    <tbody><?php foreach ($eventos as $evento): ?><tr>
      <td><?= h($evento['creado_en']) ?></td><td>#<?= (int) $evento['solicitud_id'] ?> · <?= status_badge($evento['estado_solicitud']) ?></td>
      <td><?= h($evento['nombre_equipos']) ?> (<?= h($evento['codigo_activo']) ?>)</td>
      <td><?= h(str_replace('_', ' ', $evento['tipo_evento'])) ?></td><td><?= h($evento['detalles'] ?: '—') ?></td>
      <td><?= h($evento['nombre_actor'] ?: 'Sistema') ?></td>
    </tr><?php endforeach; ?></tbody>
  </table></div>
</section>
<?php panel_end(); ?>




