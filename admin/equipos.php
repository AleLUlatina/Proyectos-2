<?php
require_once __DIR__ . '/../includes/app.php';

// Verificar el acceso administrativo y preparar la conexión
$usuario = require_role('administrador');
$conexion = database_connection();

// Procesar el alta, edición o retirada de equipos
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  require_post_csrf();
  $accion = post_value('accion');
  $equiposId = filter_var(post_value('equipo_id'), FILTER_VALIDATE_INT);

  try {
    if ($accion === 'guardar') {
      $codigoActivo = trim(post_value('codigo_activo'));
      $nombreEquipo = trim(post_value('nombre'));
      $categoriaEquipo = trim(post_value('categoria'));
      $descripcionEquipo = trim(post_value('descripcion'));
      $estadoEquipo = post_value('estado');

      if ($codigoActivo === '' || strlen($codigoActivo) > 64 || $nombreEquipo === '' || strlen($nombreEquipo) > 150 ||
          $categoriaEquipo === '' || strlen($categoriaEquipo) > 100 || strlen($descripcionEquipo) > 5000 ||
          !in_array($estadoEquipo, ['disponible', 'mantenimiento', 'inactivo'], true)) {
        throw new InvalidArgumentException('Completa los datos del equipo con valores válidos.');
      }

      if ($equiposId) {
        if ($estadoEquipo === 'inactivo') {
          $consultaActiva = $conexion->prepare(
            "SELECT id FROM solicitudes_prestamo WHERE equipo_id = :equipo_id AND estado IN ('pendiente', 'aprobada', 'entregada') LIMIT 1"
          );
          $consultaActiva->execute(['equipo_id' => $equiposId]);
          if ($consultaActiva->fetchColumn()) {
            throw new InvalidArgumentException('No puedes retirar el equipo mientras tenga una solicitud o préstamo activo.');
          }
        }
        $consulta = $conexion->prepare(
          'UPDATE equipos SET codigo_activo = :codigo_activo, nombre = :nombre, categoria = :categoria, descripcion = :descripcion, estado = :estado WHERE id = :id'
        );
        $consulta->execute([
          'codigo_activo' => $codigoActivo,
          'nombre' => $nombreEquipo,
          'categoria' => $categoriaEquipo,
          'descripcion' => $descripcionEquipo === '' ? null : $descripcionEquipo,
          'estado' => $estadoEquipo,
          'id' => $equiposId,
        ]);
      } else {
        $consulta = $conexion->prepare(
          'INSERT INTO equipos (codigo_activo, nombre, categoria, descripcion, estado, creado_por) VALUES (:codigo_activo, :nombre, :categoria, :descripcion, :estado, :creado_por)'
        );
        $consulta->execute([
          'codigo_activo' => $codigoActivo,
          'nombre' => $nombreEquipo,
          'categoria' => $categoriaEquipo,
          'descripcion' => $descripcionEquipo === '' ? null : $descripcionEquipo,
          'estado' => $estadoEquipo,
          'creado_por' => $usuario['id'],
        ]);
      }

      set_flash($equiposId ? 'Equipo actualizado.' : 'Equipo agregado al inventario.');
    } elseif ($accion === 'retirar' && $equiposId) {
      $consultaActiva = $conexion->prepare(
        "SELECT id FROM solicitudes_prestamo WHERE equipo_id = :equipo_id AND estado IN ('pendiente', 'aprobada', 'entregada') LIMIT 1"
      );
      $consultaActiva->execute(['equipo_id' => $equiposId]);
      if ($consultaActiva->fetchColumn()) {
        throw new InvalidArgumentException('No puedes retirar el equipo mientras tenga una solicitud o préstamo activo.');
      }
      $consulta = $conexion->prepare("UPDATE equipos SET estado = 'inactivo' WHERE id = :id");
      $consulta->execute(['id' => $equiposId]);
      set_flash('El equipo fue retirado del catálogo; su historial se conserva.');
    } else {
      throw new InvalidArgumentException('La acción solicitada no es válida.');
    }
  } catch (InvalidArgumentException $exception) {
    set_flash($exception->getMessage(), 'error');
  } catch (PDOException $exception) {
    if ($exception->getCode() === '23000') {
      set_flash('El código de inventario ya está registrado.', 'error');
    } else {
      throw $exception;
    }
  }

  redirect_to('admin/equipos.php');
}

// Consultar el inventario y determinar si tiene préstamos activos
$equipos = $conexion->query(
  "SELECT e.*,
          EXISTS(SELECT 1 FROM solicitudes_prestamo lr WHERE lr.equipo_id = e.id AND lr.estado IN ('pendiente', 'aprobada', 'entregada')) AS has_active_loan
   FROM equipos e
   ORDER BY e.creado_en DESC"
)->fetchAll();

panel_start('Gestión de inventario', $usuario);
?>
<!-- Formulario para registrar un equipo nuevo -->
<section class="panel-section">
  <h2>Registrar equipo</h2>
  <form class="panel-form" method="post">
    <input type="hidden" name="token_csrf" value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="accion" value="guardar">
    <div class="form-field"><label for="new-tag">Código de inventario</label><input id="new-tag" name="codigo_activo" maxlength="64" required></div>
    <div class="form-field"><label for="new-name">Nombre del equipo</label><input id="new-name" name="nombre" maxlength="150" required></div>
    <div class="form-field"><label for="new-category">Categoría</label><input id="new-category" name="categoria" maxlength="100" required></div>
    <div class="form-field"><label for="new-description">Descripción</label><textarea id="new-description" name="descripcion" maxlength="5000"></textarea></div>
    <div class="form-field"><label for="new-status">Estado del inventario</label><select id="new-status" name="estado"><option value="disponible">Disponible</option><option value="mantenimiento">En mantenimiento</option></select></div>
    <button class="button" type="submit">Agregar equipo</button>
  </form>
</section>

<!-- Tabla y formularios para editar o retirar equipos -->
<section class="panel-section">
  <h2>Equipos registrados</h2>
  <?php if (!$equipos): ?><p class="panel-muted">Aún no hay equipos en el inventario.</p><?php endif; ?>
  <div class="panel-table-wrap">
    <table class="panel-table">
      <thead><tr><th>Código</th><th>Equipo</th><th>Categoría</th><th>Estado</th><th>Préstamo activo</th><th>Acciones</th></tr></thead>
      <tbody>
        <?php foreach ($equipos as $item): ?>
          <tr>
            <td><?= h($item['codigo_activo']) ?></td>
            <td><?= h($item['nombre']) ?><br><span class="panel-muted"><?= h($item['descripcion'] ?: '') ?></span></td>
            <td><?= h($item['categoria']) ?></td>
            <td><?= status_badge($item['estado']) ?></td>
            <td><?= $item['has_active_loan'] ? 'Sí' : 'No' ?></td>
            <td>
              <form class="panel-inline-form" method="post">
                <input type="hidden" name="token_csrf" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="accion" value="guardar">
                <input type="hidden" name="equipo_id" value="<?= (int) $item['id'] ?>">
                <input name="codigo_activo" aria-label="Código" value="<?= h($item['codigo_activo']) ?>" maxlength="64" required>
                <input name="nombre" aria-label="Nombre" value="<?= h($item['nombre']) ?>" maxlength="150" required>
                <input name="categoria" aria-label="Categoría" value="<?= h($item['categoria']) ?>" maxlength="100" required>
                <input name="descripcion" aria-label="Descripción" value="<?= h($item['descripcion']) ?>" maxlength="5000">
                <select name="estado" aria-label="Estado">
                  <?php foreach (['disponible' => 'Disponible', 'mantenimiento' => 'Mantenimiento', 'inactivo' => 'Retirado'] as $value => $label): ?>
                    <option value="<?= h($value) ?>" <?= $item['estado'] === $value ? 'selected' : '' ?>><?= h($label) ?></option>
                  <?php endforeach; ?>
                </select>
                <button class="button button-small" type="submit">Guardar cambios</button>
              </form>
              <?php if ($item['estado'] !== 'inactivo'): ?>
                <form method="post" class="panel-actions">
                  <input type="hidden" name="token_csrf" value="<?= h(csrf_token()) ?>">
                  <input type="hidden" name="accion" value="retirar">
                  <input type="hidden" name="equipo_id" value="<?= (int) $item['id'] ?>">
                  <button class="button button-small button-outline" type="submit">Retirar</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php panel_end(); ?>




