<?php
require_once __DIR__ . '/../includes/app.php';
require_once __DIR__ . '/../includes/pdf.php';

// Verificar el acceso administrativo
$usuario = require_role('administrador');
$conexion = database_connection();

$tipoReporte = $_GET['tipo'] ?? 'prestamos';
if (!is_string($tipoReporte) || !in_array($tipoReporte, ['prestamos', 'incidencias'], true)) {
  http_response_code(400);
  exit('Tipo de reporte no válido.');
}

// Obtener los registros usados por las vistas y las exportaciones
$filasPrestamos = $conexion->query(
  'SELECT lr.id, lr.fecha_inicio, lr.fecha_devolucion, lr.estado, lr.creado_en,
          student.nombre_completo AS nombre_estudiante, student.correo,
          e.nombre AS nombre_equipos, e.codigo_activo
   FROM solicitudes_prestamo lr
   JOIN usuarios student ON student.id = lr.estudiante_id
   JOIN equipos e ON e.id = lr.equipo_id
   ORDER BY lr.creado_en DESC'
)->fetchAll();

$filasIncidentes = $conexion->query(
  'SELECT i.id, i.creado_en, i.descripcion, i.estado, i.solicitud_prestamo_id,
          student.nombre_completo AS nombre_estudiante, student.correo,
          e.nombre AS nombre_equipo, e.codigo_activo
   FROM incidentes i
   JOIN usuarios student ON student.id = i.estudiante_id
   JOIN equipos e ON e.id = i.equipo_id
   ORDER BY i.creado_en DESC, i.id DESC'
)->fetchAll();

$formato = $_GET['formato'] ?? '';
if ($formato === 'pdf') {
  if ($tipoReporte === 'incidencias') {
    $filasReporte = array_map(static function (array $fila): array {
      $fila['id_reporte'] = '#' . $fila['id'];
      $fila['equipo_reporte'] = $fila['nombre_equipo'] . ' (' . $fila['codigo_activo'] . ')';
      $fila['solicitud_reporte'] = $fila['solicitud_prestamo_id'] === null ? '—' : '#' . $fila['solicitud_prestamo_id'];
      return $fila;
    }, $filasIncidentes);
    $tituloReporte = 'PrestaTech - Reporte de incidencias';
    $nombreArchivo = 'prestatech-incidencias.pdf';
    $columnasReporte = [
      ['label' => 'ID', 'key' => 'id_reporte'],
      ['label' => 'Fecha', 'key' => 'creado_en'],
      ['label' => 'Estudiante', 'key' => 'nombre_estudiante'],
      ['label' => 'Correo', 'key' => 'correo'],
      ['label' => 'Equipo', 'key' => 'equipo_reporte'],
      ['label' => 'Solicitud', 'key' => 'solicitud_reporte'],
      ['label' => 'Incidencia', 'key' => 'descripcion'],
      ['label' => 'Estado', 'key' => 'estado'],
    ];
  } else {
    $filasReporte = array_map(static function (array $fila): array {
      $fila['id_reporte'] = '#' . $fila['id'];
      $fila['equipo_reporte'] = $fila['nombre_equipos'] . ' (' . $fila['codigo_activo'] . ')';
      $fila['periodo_reporte'] = $fila['fecha_inicio'] . ' a ' . $fila['fecha_devolucion'];
      return $fila;
    }, $filasPrestamos);
    $tituloReporte = 'PrestaTech - Reporte de solicitudes y prestamos';
    $nombreArchivo = 'prestatech-prestamos.pdf';
    $columnasReporte = [
      ['label' => 'ID', 'key' => 'id_reporte'],
      ['label' => 'Estudiante', 'key' => 'nombre_estudiante'],
      ['label' => 'Correo', 'key' => 'correo'],
      ['label' => 'Equipo', 'key' => 'equipo_reporte'],
      ['label' => 'Periodo', 'key' => 'periodo_reporte'],
      ['label' => 'Estado', 'key' => 'estado'],
    ];
  }

  $pdf = create_report_pdf($filasReporte, $tituloReporte, $columnasReporte);
  header('Content-Type: application/pdf');
  header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
  header('Content-Length: ' . strlen($pdf));
  echo $pdf;
  exit;
}

panel_start('Exportar reportes', $usuario);
?>
<section class="panel-section report-download-panel">
  <h2><?= $tipoReporte === 'incidencias' ? 'Reporte de incidencias' : 'Reporte de solicitudes y préstamos' ?></h2>
  <nav class="panel-tabs report-type-toggle" aria-label="Tipo de reporte">
    <?php foreach (['prestamos' => 'Solicitudes y préstamos', 'incidencias' => 'Incidencias'] as $tipo => $etiqueta): ?>
      <a class="panel-tab" href="<?= h(app_url('admin/reportes.php?tipo=' . rawurlencode($tipo))) ?>"<?= $tipoReporte === $tipo ? ' aria-current="page"' : '' ?>><?= h($etiqueta) ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="panel-actions report-download-actions">
    <a class="button button-pdf button-small" href="<?= h(app_url('admin/reportes.php?formato=pdf&tipo=' . rawurlencode($tipoReporte))) ?>">
      <i class="bi bi-file-earmark-pdf-fill" aria-hidden="true"></i>
      Descargar PDF
    </a>
  </div>
</section>
<section class="panel-section">
  <h2>Vista previa</h2>
  <?php if ($tipoReporte === 'incidencias'): ?>
    <div class="panel-table-wrap"><table class="panel-table">
      <thead><tr><th>ID</th><th>Fecha</th><th>Estudiante</th><th>Correo</th><th>Equipo</th><th>Solicitud</th><th>Incidencia</th><th>Estado</th></tr></thead>
      <tbody><?php foreach (array_slice($filasIncidentes, 0, 100) as $incidencia): ?><tr>
        <td>#<?= (int) $incidencia['id'] ?></td><td><?= h($incidencia['creado_en']) ?></td>
        <td><?= h($incidencia['nombre_estudiante']) ?></td><td><?= h($incidencia['correo']) ?></td>
        <td><?= h($incidencia['nombre_equipo']) ?> (<?= h($incidencia['codigo_activo']) ?>)</td>
        <td><?= $incidencia['solicitud_prestamo_id'] === null ? '—' : '#' . (int) $incidencia['solicitud_prestamo_id'] ?></td>
        <td><?= h($incidencia['descripcion']) ?></td><td><?= status_badge($incidencia['estado']) ?></td>
      </tr><?php endforeach; ?></tbody>
    </table></div>
    <?php if (!$filasIncidentes): ?><p class="panel-muted">Aún no hay incidencias reportadas.</p><?php endif; ?>
  <?php else: ?>
    <div class="panel-table-wrap"><table class="panel-table">
      <thead><tr><th>ID</th><th>Estudiante</th><th>Correo</th><th>Equipo</th><th>Periodo</th><th>Estado</th></tr></thead>
      <tbody><?php foreach (array_slice($filasPrestamos, 0, 100) as $fila): ?><tr>
        <td>#<?= (int) $fila['id'] ?></td><td><?= h($fila['nombre_estudiante']) ?></td><td><?= h($fila['correo']) ?></td>
        <td><?= h($fila['nombre_equipos']) ?> (<?= h($fila['codigo_activo']) ?>)</td>
        <td><?= h($fila['fecha_inicio']) ?> – <?= h($fila['fecha_devolucion']) ?></td><td><?= status_badge($fila['estado']) ?></td>
      </tr><?php endforeach; ?></tbody>
    </table></div>
    <?php if (!$filasPrestamos): ?><p class="panel-muted">Aún no hay solicitudes ni préstamos registrados.</p><?php endif; ?>
  <?php endif; ?>
</section>
<?php panel_end(); ?>
