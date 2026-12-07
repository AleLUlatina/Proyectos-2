<?php
require_once __DIR__ . '/../includes/app.php';

// Verificar el rol administrador y preparar la base de datos
$usuario = require_role('administrador');
$conexion = database_connection();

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

  redirect_to('admin/usuarios.php');
}

// Consultar todas las cuentas de estudiantes
$estudiantes = $conexion->query(
  "SELECT u.id, u.nombre_completo, u.correo, u.estado, u.creado_en, p.telefono
   FROM usuarios u
   LEFT JOIN perfiles_usuario p ON p.usuario_id = u.id
   WHERE u.rol = 'estudiante'
   ORDER BY u.creado_en DESC"
)->fetchAll();

panel_start('Cuentas de estudiantes', $usuario);
?>
<!-- Tabla para activar o bloquear las cuentas estudiantiles -->
<section class="panel-section">
  <h2>Activar o bloquear cuentas</h2>
  <p class="panel-muted">Las cuentas bloqueadas perderán acceso al realizar su siguiente solicitud. No se eliminan los datos ni el historial.</p>
  <div class="panel-table-wrap">
    <table class="panel-table">
      <thead><tr><th>Nombre</th><th>Correo</th><th>Teléfono</th><th>Registro</th><th>Estado</th><th>Acción</th></tr></thead>
      <tbody>
        <?php foreach ($estudiantes as $estudiante): ?>
          <tr>
            <td><?= h($estudiante['nombre_completo']) ?></td>
            <td><?= h($estudiante['correo']) ?></td>
            <td><?= h($estudiante['telefono'] ?: '—') ?></td>
            <td><?= h($estudiante['creado_en']) ?></td>
            <td><?= status_badge($estudiante['estado']) ?></td>
            <td>
              <form class="panel-inline-form" method="post">
                <input type="hidden" name="token_csrf" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="estudiante_id" value="<?= (int) $estudiante['id'] ?>">
                <select name="estado" aria-label="Estado de <?= h($estudiante['nombre_completo']) ?>">
                  <option value="activo" <?= $estudiante['estado'] === 'activo' ? 'selected' : '' ?>>Activa</option>
                  <option value="bloqueado" <?= $estudiante['estado'] === 'bloqueado' ? 'selected' : '' ?>>Bloqueada</option>
                </select>
                <button class="button button-small" type="submit">Guardar</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php panel_end(); ?>




