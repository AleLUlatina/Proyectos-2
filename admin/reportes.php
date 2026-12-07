<?php
require_once __DIR__ . '/../includes/app.php';
require_once __DIR__ . '/../includes/pdf.php';

// Verificar el acceso administrativo
$usuario = require_role('administrador');
$conexion = database_connection();

// Obtener los registros usados por la vista y las exportaciones
$filas = $conexion->query(
  'SELECT lr.id, lr.fecha_inicio, lr.fecha_devolucion, lr.estado, lr.creado_en,
          student.nombre_completo AS nombre_estudiante, student.correo,
          e.nombre AS nombre_equipos, e.codigo_activo
   FROM solicitudes_prestamo lr
   JOIN usuarios student ON student.id = lr.estudiante_id
   JOIN equipos e ON e.id = lr.equipo_id
   ORDER BY lr.creado_en DESC'
)->fetchAll();

// Generar y descargar el reporte solicitado en CSV
$formato = $_GET['formato'] ?? '';
if ($formato === 'csv') {
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="prestatech-prestamos.csv"');
  $archivoSalida = fopen('php://output', 'w');
  fwrite($archivoSalida, "\xEF\xBB\xBF");
  fputcsv($archivoSalida, ['ID', 'Estudiante', 'Correo', 'Equipo', 'Código', 'Inicio', 'Vencimiento', 'Estado', 'Solicitud creada'], ';', '"', '');
  foreach ($filas as $fila) {
    $valores = [
      $fila['id'], $fila['nombre_estudiante'], $fila['correo'], $fila['nombre_equipos'],
      $fila['codigo_activo'], $fila['fecha_inicio'], $fila['fecha_devolucion'], $fila['estado'], $fila['creado_en'],
    ];
    $valores = array_map(static function ($valor): string {
      $valor = (string) $valor;
      return preg_match('/^[=+\-@\t\r]/', $valor) ? "'" . $valor : $valor;
    }, $valores);
    fputcsv($archivoSalida, $valores, ';', '"', '');
  }
  fclose($archivoSalida);
  exit;
}

// Generar y descargar el reporte solicitado en PDF
if ($formato === 'pdf') {
  $pdf = create_report_pdf($filas);
  header('Content-Type: application/pdf');
  header('Content-Disposition: attachment; filename="prestatech-prestamos.pdf"');
  header('Content-Length: ' . strlen($pdf));
  echo $pdf;
  exit;
}

panel_start('Exportar reportes', $usuario);
?>
<!-- Opciones de descarga y resumen del reporte -->
<section class="panel-section">
  <h2>Reporte de solicitudes y préstamos</h2>
  <p class="panel-muted">Incluye estudiantes, equipo, fechas solicitadas, estado y fecha de creación. Registros incluidos: <?= count($filas) ?>.</p>
  <div class="panel-actions">
    <a class="button" href="<?= h(app_url('admin/reportes.php?formato=csv')) ?>">Descargar CSV</a>
    <a class="button button-outline" href="<?= h(app_url('admin/reportes.php?formato=pdf')) ?>">Descargar PDF</a>
  </div>
</section>
<!-- Vista previa de los primeros registros -->
<section class="panel-section">
  <h2>Vista previa</h2>
  <div class="panel-table-wrap"><table class="panel-table">
    <thead><tr><th>ID</th><th>Estudiante</th><th>Correo</th><th>Equipo</th><th>Periodo</th><th>Estado</th></tr></thead>
    <tbody><?php foreach (array_slice($filas, 0, 100) as $fila): ?><tr>
      <td>#<?= (int) $fila['id'] ?></td><td><?= h($fila['nombre_estudiante']) ?></td><td><?= h($fila['correo']) ?></td>
      <td><?= h($fila['nombre_equipos']) ?> (<?= h($fila['codigo_activo']) ?>)</td>
      <td><?= h($fila['fecha_inicio']) ?> – <?= h($fila['fecha_devolucion']) ?></td><td><?= status_badge($fila['estado']) ?></td>
    </tr><?php endforeach; ?></tbody>
  </table></div>
</section>
<?php panel_end(); ?>




