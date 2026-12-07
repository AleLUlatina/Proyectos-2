<?php
require_once __DIR__ . '/../includes/app.php';

// Verificar el rol del estudiante
$usuario = require_role('estudiante');

// Validar el filtro por estado del historial
$estadoFiltro = $_GET['estado'] ?? '';
if (!is_string($estadoFiltro)) {
  http_response_code(400);
  exit('Filtro de estado no válido.');
}
$tipoEventoFiltro = $estadoFiltro === '' ? null : tipo_evento_por_estado_prestamo($estadoFiltro);
if ($estadoFiltro !== '' && $tipoEventoFiltro === null) {
  http_response_code(400);
  exit('Filtro de estado no válido.');
}

// Consultar los movimientos registrados en sus solicitudes
$sqlEventos = 'SELECT ev.creado_en, ev.tipo_evento, ev.detalles, lr.id AS solicitud_id, lr.estado AS estado_solicitud,
          e.nombre AS nombre_equipos, e.codigo_activo, actor.nombre_completo AS nombre_actor
   FROM eventos_prestamo ev
   JOIN solicitudes_prestamo lr ON lr.id = ev.solicitud_prestamo_id
   JOIN equipos e ON e.id = lr.equipo_id
   LEFT JOIN usuarios actor ON actor.id = ev.actor_id';
$sqlEventos .= ' WHERE lr.estudiante_id = :estudiante_id';
$parametrosEventos = ['estudiante_id' => $usuario['id']];
if ($tipoEventoFiltro !== null) {
  $sqlEventos .= ' AND ev.tipo_evento = :tipo_evento';
  $parametrosEventos['tipo_evento'] = $tipoEventoFiltro;
}
$sqlEventos .= ' ORDER BY ev.creado_en DESC, ev.id DESC';
$consulta = database_connection()->prepare($sqlEventos);
$consulta->execute($parametrosEventos);
$eventos = $consulta->fetchAll();

panel_start('Historial de solicitudes', $usuario);
?>
<!-- Mostrar la trazabilidad de los movimientos del estudiante -->
<section class="panel-section">
  <div class="history-section-heading">
    <h2>Movimientos y trazabilidad</h2>
    <?php render_history_status_toggle('estudiante/historial.php', $estadoFiltro); ?>
  </div>
  <?php if (!isset($eventos) || !$eventos): ?><p class="panel-muted"><?= $estadoFiltro === '' ? 'Aún no tienes movimientos registrados.' : 'No hay movimientos para el estado seleccionado.' ?></p><?php endif; ?>
  <div class="panel-table-wrap"><table class="panel-table">
    <thead><tr><th>Fecha</th><th>Solicitud</th><th>Equipo</th><th>Estado</th><th>Detalle</th><th>Registrado por</th></tr></thead>
    <tbody><?php foreach ($eventos as $evento): ?><tr>
      <td><?= h($evento['creado_en']) ?></td><td>#<?= (int) $evento['solicitud_id'] ?></td>
      <td><?= h($evento['nombre_equipos']) ?> (<?= h($evento['codigo_activo']) ?>)</td>
      <td><?= status_badge(estado_evento_prestamo($evento['tipo_evento'], $evento['estado_solicitud'])) ?></td><td><?= h($evento['detalles'] ?: '—') ?></td>
      <td><?= h($evento['nombre_actor'] ?: 'Sistema') ?></td>
    </tr><?php endforeach; ?></tbody>
  </table></div>
</section>
<?php panel_end(); ?>




