<?php
require_once __DIR__ . '/../includes/app.php';

// Verificar el rol administrador
$usuario = require_role('administrador');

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

// Consultar todos los movimientos registrados en los préstamos
$sqlEventos = 'SELECT ev.creado_en, ev.tipo_evento, ev.detalles, lr.id AS solicitud_id, lr.estado AS estado_solicitud,
          e.nombre AS nombre_equipos, e.codigo_activo, student.nombre_completo AS nombre_estudiante,
          actor.nombre_completo AS nombre_actor
   FROM eventos_prestamo ev
   JOIN solicitudes_prestamo lr ON lr.id = ev.solicitud_prestamo_id
   JOIN equipos e ON e.id = lr.equipo_id
   JOIN usuarios student ON student.id = lr.estudiante_id
   LEFT JOIN usuarios actor ON actor.id = ev.actor_id';
$parametrosEventos = [];
if ($tipoEventoFiltro !== null) {
  $sqlEventos .= ' WHERE ev.tipo_evento = :tipo_evento';
  $parametrosEventos['tipo_evento'] = $tipoEventoFiltro;
}
$sqlEventos .= ' ORDER BY ev.creado_en DESC, ev.id DESC';
$consultaEventos = database_connection()->prepare($sqlEventos);
$consultaEventos->execute($parametrosEventos);
$eventos = $consultaEventos->fetchAll();

panel_start('Historial y trazabilidad', $usuario);
?>
<!-- Tabla general de trazabilidad de préstamos -->
<section class="panel-section">
  <div class="history-section-heading">
    <h2>Movimientos de préstamos</h2>
    <?php render_history_status_toggle('admin/historial.php', $estadoFiltro); ?>
  </div>
  <?php if (!$eventos): ?><p class="panel-muted"><?= $estadoFiltro === '' ? 'Aún no hay movimientos registrados.' : 'No hay movimientos para el estado seleccionado.' ?></p><?php endif; ?>
  <div class="panel-table-wrap"><table class="panel-table">
    <thead><tr><th>Fecha</th><th>Solicitud</th><th>Estudiante</th><th>Equipo</th><th>Estado</th><th>Detalle</th><th>Registrado por</th></tr></thead>
    <tbody><?php foreach ($eventos as $evento): ?><tr>
      <td><?= h($evento['creado_en']) ?></td><td>#<?= (int) $evento['solicitud_id'] ?></td>
      <td><?= h($evento['nombre_estudiante']) ?></td><td><?= h($evento['nombre_equipos']) ?> (<?= h($evento['codigo_activo']) ?>)</td>
      <td><?= status_badge(estado_evento_prestamo($evento['tipo_evento'], $evento['estado_solicitud'])) ?></td><td><?= h($evento['detalles'] ?: '—') ?></td>
      <td><?= h($evento['nombre_actor'] ?: 'Sistema') ?></td>
    </tr><?php endforeach; ?></tbody>
  </table></div>
</section>
<?php panel_end(); ?>




