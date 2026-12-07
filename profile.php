<?php
require_once __DIR__ . '/includes/app.php';

// Verificar que el usuario haya iniciado sesión y tenga un rol permitido
$sessionUser = $_SESSION['user'] ?? null;
if (!$sessionUser || !in_array($sessionUser['rol'] ?? '', ['administrador', 'estudiante'], true)) {
  redirect_to('login.php');
}
$user = require_role($sessionUser['rol']);
$connection = database_connection();

// Procesar los formularios enviados desde la página de perfil
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  require_post_csrf();
  $accion = post_value('accion');

  try {
    // Validar y actualizar los datos básicos del perfil
    if ($accion === 'perfil') {
      $name = post_value('nombre_completo');
      $correo = strtolower(post_value('correo'));
      $phone = post_value('telefono');
      if (strlen($name) < 2 || strlen($name) > 120 ||
          !filter_var($correo, FILTER_VALIDATE_EMAIL) || strlen($correo) > 254 ||
          strlen($phone) > 30) {
        throw new InvalidArgumentException('Revisa el nombre, correo y número telefónico.');
      }

      $connection->beginTransaction();
      $update = $connection->prepare('UPDATE usuarios SET nombre_completo = :nombre, correo = :correo WHERE id = :id');
      $update->execute(['nombre' => $name, 'correo' => $correo, 'id' => $user['id']]);
      $profile = $connection->prepare(
        'INSERT INTO perfiles_usuario (usuario_id, telefono) VALUES (:usuario_id, :telefono)
         ON DUPLICATE KEY UPDATE telefono = VALUES(telefono)'
      );
      $profile->execute(['usuario_id' => $user['id'], 'telefono' => $phone === '' ? null : $phone]);
      $connection->commit();
      $_SESSION['user']['nombre'] = $name;
      set_flash('Tu perfil fue actualizado.');
    // Validar la contraseña actual y actualizarla por una nueva
    } elseif ($accion === 'contrasena') {
      $currentPassword = post_raw_value('current_password');
      $newPassword = post_raw_value('new_password');
      $confirmation = post_raw_value('password_confirmation');
      $statement = $connection->prepare('SELECT hash_contrasena FROM usuarios WHERE id = :id');
      $statement->execute(['id' => $user['id']]);
      $hash = $statement->fetchColumn();

      if (!$hash || !password_verify($currentPassword, $hash)) {
        throw new InvalidArgumentException('La contraseña actual no es correcta.');
      }
      if (strlen($newPassword) < 8 || strlen($newPassword) > 72 ||
          !hash_equals($newPassword, $confirmation)) {
        throw new InvalidArgumentException('La nueva contraseña debe tener entre 8 y 72 caracteres y coincidir con la confirmación.');
      }

      $update = $connection->prepare('UPDATE usuarios SET hash_contrasena = :hash_contrasena WHERE id = :id');
      $update->execute(['hash_contrasena' => password_hash($newPassword, PASSWORD_DEFAULT), 'id' => $user['id']]);
      set_flash('Tu contraseña fue actualizada.');
    } else {
      throw new InvalidArgumentException('La acción solicitada no es válida.');
    }
  // Mostrar mensajes de validación y deshacer cambios incompletos
  } catch (InvalidArgumentException $exception) {
    if ($connection->inTransaction()) {
      $connection->rollBack();
    }
    set_flash($exception->getMessage(), 'error');
  // Manejar errores de base de datos y notificar correos duplicados
  } catch (PDOException $exception) {
    if ($connection->inTransaction()) {
      $connection->rollBack();
    }
    if ($exception->getCode() === '23000') {
      set_flash('Ese correo ya está asociado a otra cuenta.', 'error');
    } else {
      throw $exception;
    }
  }

  redirect_to('profile.php');
}

// Obtener los datos actuales del usuario para mostrarlos en los formularios
$statement = $connection->prepare(
  'SELECT u.nombre_completo, u.correo, p.telefono FROM usuarios u LEFT JOIN perfiles_usuario p ON p.usuario_id = u.id WHERE u.id = :id'
);
$statement->execute(['id' => $user['id']]);
$profile = $statement->fetch();

panel_start('Mi perfil y contraseña', $user);
?>
<!-- Sección para consultar y actualizar los datos personales del usuario -->
<section class="panel-section">
  <h2>Datos del perfil</h2>
  <form class="panel-form" method="post">
    <input type="hidden" name="token_csrf" value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="accion" value="perfil">
    <div class="form-field"><label for="profile-name">Nombre completo</label><input id="profile-name" name="nombre_completo" value="<?= h($profile['nombre_completo']) ?>" maxlength="120" required></div>
    <div class="form-field"><label for="profile-correo">Correo electrónico</label><input id="profile-correo" name="correo" type="email" value="<?= h($profile['correo']) ?>" maxlength="254" required></div>
    <div class="form-field"><label for="profile-phone">Teléfono</label><input id="profile-phone" name="telefono" type="tel" value="<?= h($profile['telefono']) ?>" maxlength="30"></div>
    <button class="button" type="submit">Guardar perfil</button>
  </form>
</section>
<!-- Sección para cambiar la contraseña mediante los datos de seguridad -->
<section class="panel-section">
  <h2>Cambiar contraseña</h2>
  <form class="panel-form" method="post">
    <input type="hidden" name="token_csrf" value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="accion" value="contrasena">
    <div class="form-field"><label for="current-password">Contraseña actual</label><input id="current-password" name="current_password" type="password" autocomplete="current-password" required></div>
    <div class="form-field"><label for="new-password">Nueva contraseña</label><input id="new-password" name="new_password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required></div>
    <div class="form-field"><label for="password-confirmation">Confirma la nueva contraseña</label><input id="password-confirmation" name="password_confirmation" type="password" minlength="8" maxlength="72" autocomplete="new-password" required></div>
    <button class="button" type="submit">Actualizar contraseña</button>
  </form>
</section>
<?php panel_end(); ?>




