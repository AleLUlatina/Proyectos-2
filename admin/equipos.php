<?php
require_once __DIR__ . '/../includes/app.php';

// Verificar el acceso administrativo y preparar la conexión
$usuario = require_role('administrador');
$conexion = database_connection();
$prefijosCodigoEquipo = [
  'computadora' => 'COMP',
  'laptop' => 'LAP',
  'calculadora' => 'CALC',
];
$generarCodigoEquipo = static function (string $categoria) use ($conexion, $prefijosCodigoEquipo): string {
  if (!isset($prefijosCodigoEquipo[$categoria])) {
    throw new InvalidArgumentException('Selecciona una categoría válida para generar el código del equipo.');
  }

  $prefijo = $prefijosCodigoEquipo[$categoria];
  $consulta = $conexion->prepare('SELECT codigo_activo FROM equipos WHERE codigo_activo LIKE :patron');
  $consulta->execute(['patron' => $prefijo . '-%']);
  $siguiente = 1;
  foreach ($consulta->fetchAll(PDO::FETCH_COLUMN) as $codigoExistente) {
    if (preg_match('/^' . preg_quote($prefijo, '/') . '-(\d+)$/i', $codigoExistente, $coincidencias)) {
      $siguiente = max($siguiente, (int) $coincidencias[1] + 1);
    }
  }

  return sprintf('%s-%04d', $prefijo, $siguiente);
};

// Procesar el alta, edición o retirada de equipos
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  require_post_csrf();
  $accion = post_value('accion');
  $equiposId = filter_var(post_value('equipo_id'), FILTER_VALIDATE_INT);

  try {
    if ($accion === 'guardar') {
      $nombreEquipo = trim(post_value('nombre'));
      $categoriaEquipo = trim(post_value('categoria'));
      $descripcionEquipo = trim(post_value('descripcion'));
      $estadoEquipo = post_value('estado');

      if ($nombreEquipo === '' || strlen($nombreEquipo) > 150 ||
          !isset($prefijosCodigoEquipo[$categoriaEquipo]) || strlen($descripcionEquipo) > 5000 ||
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
          'UPDATE equipos SET nombre = :nombre, categoria = :categoria, descripcion = :descripcion, estado = :estado WHERE id = :id'
        );
        $consulta->execute([
          'nombre' => $nombreEquipo,
          'categoria' => $categoriaEquipo,
          'descripcion' => $descripcionEquipo === '' ? null : $descripcionEquipo,
          'estado' => $estadoEquipo,
          'id' => $equiposId,
        ]);
      } else {
        for ($intento = 0; $intento < 3; $intento++) {
          $codigoActivo = $generarCodigoEquipo($categoriaEquipo);
          $consulta = $conexion->prepare(
            'INSERT INTO equipos (codigo_activo, nombre, categoria, descripcion, estado, creado_por) VALUES (:codigo_activo, :nombre, :categoria, :descripcion, :estado, :creado_por)'
          );
          try {
            $consulta->execute([
              'codigo_activo' => $codigoActivo,
              'nombre' => $nombreEquipo,
              'categoria' => $categoriaEquipo,
              'descripcion' => $descripcionEquipo === '' ? null : $descripcionEquipo,
              'estado' => $estadoEquipo,
              'creado_por' => $usuario['id'],
            ]);
            break;
          } catch (PDOException $exception) {
            $codigoDuplicado = $exception->getCode() === '23000' &&
              strpos($exception->getMessage(), 'uq_equipos_codigo_activo') !== false;
            if (!$codigoDuplicado || $intento === 2) {
              throw $exception;
            }
          }
        }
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
      set_flash('No se pudo generar un código de inventario único. Inténtalo de nuevo.', 'error');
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
$codigosSugeridos = [];
foreach ($prefijosCodigoEquipo as $categoria => $_prefijo) {
  $codigosSugeridos[$categoria] = $generarCodigoEquipo($categoria);
}

panel_start('Gestión de inventario', $usuario);
?>
<!-- Registro, edición y retirada de equipos -->
<section class="panel-section">
  <div class="equipment-section-heading">
    <h2>Equipos registrados</h2>
    <button class="button button-small equipment-register-toggle" type="button" aria-expanded="false" aria-controls="equipment-register-panel" data-equipment-register-toggle>
      <span data-register-closed>Registrar equipo</span>
      <span data-register-open hidden>Cerrar formulario</span>
    </button>
  </div>
  <div class="equipment-register-panel" id="equipment-register-panel" hidden>
    <h3 data-equipment-form-title>Registrar equipo</h3>
    <form class="panel-form" method="post" data-equipment-form>
      <input type="hidden" name="token_csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="accion" value="guardar">
      <input type="hidden" name="equipo_id" value="">
      <div class="form-field"><label for="new-name">Nombre del equipo</label><input id="new-name" name="nombre" maxlength="150" required></div>
      <div class="form-field">
        <label for="new-category">Categoría</label>
        <select id="new-category" name="categoria" required>
          <option value="">Selecciona una categoría</option>
          <option value="computadora" data-code-preview="<?= h($codigosSugeridos['computadora']) ?>">Computadora</option>
          <option value="laptop" data-code-preview="<?= h($codigosSugeridos['laptop']) ?>">Laptop</option>
          <option value="calculadora" data-code-preview="<?= h($codigosSugeridos['calculadora']) ?>">Calculadora</option>
        </select>
      </div>
      <div class="form-field"><label for="codigo"></label><input type="hidden" id="equipment-code-preview" value="" readonly></div>
      <div class="form-field"><label for="new-description">Descripción</label><textarea id="new-description" name="descripcion" maxlength="5000"></textarea></div>
      <div class="form-field">
        <label for="new-status">Estado del inventario</label>
        <select id="new-status" name="estado">
          <option value="disponible">Disponible</option>
          <option value="mantenimiento">En mantenimiento</option>
          <option value="inactivo" data-equipment-retired-option hidden disabled>Retirado</option>
        </select>
      </div>
      <div class="equipment-form-actions">
        <button class="button" type="submit" data-equipment-submit>Agregar equipo</button>
        <button class="button button-outline" type="button" data-equipment-cancel-edit hidden>Cancelar edición</button>
      </div>
    </form>
  </div>
  <?php if (!$equipos): ?><p class="panel-muted">Aún no hay equipos en el inventario.</p><?php endif; ?>
  <div class="panel-table-wrap">
    <table class="panel-table">
      <thead><tr><th>Código</th><th>Equipo</th><th>Categoría</th><th>Estado</th><th>Préstamo activo</th><th>Acciones</th></tr></thead>
      <tbody>
        <?php foreach ($equipos as $item): ?>
          <tr>
            <td><?= h($item['codigo_activo']) ?></td>
            <td><?= h($item['nombre']) ?><br><span class="panel-muted"><?= h($item['descripcion'] ?: '') ?></span></td>
            <td><?= h(ucfirst($item['categoria'])) ?></td>
            <td><?= status_badge($item['estado']) ?></td>
            <td><?= $item['has_active_loan'] ? 'Sí' : 'No' ?></td>
            <td>
              <div class="equipment-row-actions">
                <button class="button button-small button-outline" type="button" data-equipment-edit
                  data-equipment-id="<?= (int) $item['id'] ?>"
                  data-equipment-code="<?= h($item['codigo_activo']) ?>"
                  data-equipment-name="<?= h($item['nombre']) ?>"
                  data-equipment-category="<?= h($item['categoria']) ?>"
                  data-equipment-description="<?= h($item['descripcion'] ?: '') ?>"
                  data-equipment-status="<?= h($item['estado']) ?>">Editar</button>
              <?php if ($item['estado'] !== 'inactivo'): ?>
                <form method="post" class="panel-actions equipment-row-retire">
                  <input type="hidden" name="token_csrf" value="<?= h(csrf_token()) ?>">
                  <input type="hidden" name="accion" value="retirar">
                  <input type="hidden" name="equipo_id" value="<?= (int) $item['id'] ?>">
                  <button class="button button-small button-danger" type="submit">Retirar</button>
                </form>
              <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<script src="<?= h(app_url('assets/js/main.js')) ?>"></script>
<?php panel_end(); ?>




