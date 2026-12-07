<?php
require_once __DIR__ . '/../includes/app.php';

// Verificar el rol administrador y preparar la base de datos
$usuario = require_role('administrador');
$conexion = database_connection();

// Validar el filtro por estado de cuenta
$estadoFiltro = $_GET['estado'] ?? '';
if (!is_string($estadoFiltro) || !in_array($estadoFiltro, ['', 'activo', 'bloqueado'], true)) {
  http_response_code(400);
  exit('Filtro de estado no válido.');
}

// Procesar el cambio de estado de una cuenta estudiantil
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  require_post_csrf();
  $estudianteId = filter_var(post_value('estudiante_id'), FILTER_VALIDATE_INT);
  $estadoCuenta = post_value('estado');

  if (!$estudianteId || !in_array($estadoCuenta, ['activo', 'bloqueado'], true)) {
    set_flash('Selecciona una cuenta y un estado válidos.', 'error');
  } else {
    $consulta = $conexion->prepare("UPDATE usuarios SET estado = :estado WHERE id = :id AND rol = 'estudiante'");
    $consulta->execute(['estado' => $estadoCuenta, 'id' => $estudianteId]);
    set_flash($consulta->rowCount() ? 'Estado de la cuenta actualizado.' : 'La cuenta ya tenía ese estado o no existe.', 'warning');
  }

  redirect_to('admin/usuarios.php' . ($estadoFiltro === '' ? '' : '?estado=' . rawurlencode($estadoFiltro)));
}

// Consultar las cuentas de estudiantes según el filtro seleccionado
$sqlEstudiantes = "SELECT u.id, u.nombre_completo, u.correo, u.estado, u.creado_en, p.telefono
   FROM usuarios u
   LEFT JOIN perfiles_usuario p ON p.usuario_id = u.id
   WHERE u.rol = 'estudiante'";
$parametrosEstudiantes = [];
if ($estadoFiltro !== '') {
  $sqlEstudiantes .= ' AND u.estado = :estado';
  $parametrosEstudiantes['estado'] = $estadoFiltro;
}
$sqlEstudiantes .= ' ORDER BY u.creado_en DESC';
$consultaEstudiantes = $conexion->prepare($sqlEstudiantes);
$consultaEstudiantes->execute($parametrosEstudiantes);
$estudiantes = $consultaEstudiantes->fetchAll();

panel_start('Cuentas de estudiantes', $usuario);
?>
<!-- Tabla para activar o bloquear las cuentas estudiantiles -->
<section class="panel-section">
  <div class="history-section-heading">
    <h2>Activar o bloquear cuentas</h2>
    <nav class="history-filter-toggle" aria-label="Filtrar por estado de cuenta">
      <?php
      $filtrosEstado = [
        '' => 'Todos',
        'activo' => 'Activos',
        'bloqueado' => 'Bloqueados',
      ];
      foreach ($filtrosEstado as $estado => $etiqueta):
        $urlFiltro = app_url('admin/usuarios.php' . ($estado === '' ? '' : '?estado=' . rawurlencode($estado)));
      ?>
        <a href="<?= h($urlFiltro) ?>"<?= $estado === $estadoFiltro ? ' aria-current="page"' : '' ?>><?= h($etiqueta) ?></a>
      <?php endforeach; ?>
    </nav>
  </div>
  <p class="panel-muted">Las cuentas bloqueadas perderán acceso al realizar su siguiente solicitud. No se eliminan los datos ni el historial.</p>
  <?php if (!$estudiantes): ?><p class="panel-muted"><?= $estadoFiltro === '' ? 'Aún no hay cuentas de estudiantes.' : 'No hay cuentas para el estado seleccionado.' ?></p><?php endif; ?>
  <div class="panel-table-wrap">
    <table class="panel-table">
      <thead><tr><th>Nombre</th><th>Correo</th><th>Teléfono</th><th>Registro</th><th>Estado</th><th class="account-toggle-heading">Cambiar estado</th></tr></thead>
      <tbody>
        <?php foreach ($estudiantes as $estudiante): ?>
          <tr>
            <td><?= h($estudiante['nombre_completo']) ?></td>
            <td><?= h($estudiante['correo']) ?></td>
            <td><?= h($estudiante['telefono'] ?: '—') ?></td>
            <td><?= h($estudiante['creado_en']) ?></td>
            <td><?= status_badge($estudiante['estado']) ?></td>
            <td class="account-toggle-cell">
              <form class="panel-inline-form account-toggle-form" method="post">
                <input type="hidden" name="token_csrf" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="estudiante_id" value="<?= (int) $estudiante['id'] ?>">
                <input type="hidden" name="estado" value="<?= $estudiante['estado'] === 'activo' ? 'bloqueado' : 'activo' ?>">
                <button
                  class="account-toggle <?= $estudiante['estado'] === 'activo' ? 'is-active' : 'is-blocked' ?>"
                  type="submit"
                  role="switch"
                  aria-checked="<?= $estudiante['estado'] === 'activo' ? 'true' : 'false' ?>"
                  aria-label="Estado de cuenta de <?= h($estudiante['nombre_completo']) ?>"
                >
                  <span class="account-toggle-track" aria-hidden="true"><span></span></span>
                </button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php panel_end(); ?>




