<?php
require_once __DIR__ . '/includes/auth.php';

// Procesar el inicio de sesión o el registro enviado por el formulario
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $accionInput = $_POST['accion'] ?? '';
  $accion = is_string($accionInput) ? $accionInput : '';
  $vista = $accion === 'registrar' ? 'crear-cuenta' : 'acceso';
  $postedToken = $_POST['token_csrf'] ?? '';

  if (!is_string($postedToken) || !hash_equals(csrf_token(), $postedToken)) {
    $_SESSION['flash'] = ['view' => $vista, 'message' => 'La sesión expiró. Intenta de nuevo.'];
    redirect_to('login.php#' . $vista);
  }

  try {
    // Validar las credenciales y iniciar la sesión del usuario
    if ($accion === 'iniciar_sesion') {
      $connection = database_connection();
      $correoInput = $_POST['correo'] ?? '';
      $passwordInput = $_POST['password'] ?? '';
      $correo = is_string($correoInput) ? strtolower(trim($correoInput)) : '';
      $password = is_string($passwordInput) ? $passwordInput : '';
      $statement = $connection->prepare(
        'SELECT id, nombre_completo, correo, hash_contrasena, rol FROM usuarios WHERE correo = :correo AND estado = :estado LIMIT 1'
      );
      $statement->execute(['correo' => $correo, 'estado' => 'activo']);
      $user = $statement->fetch();

      if (!$user || !password_verify($password, $user['hash_contrasena'])) {
        $_SESSION['flash'] = ['view' => 'acceso', 'message' => 'Correo o contraseña incorrectos, o cuenta bloqueada.'];
        redirect_to('login.php#acceso');
      }

      authenticate_user($user);
      redirect_to($user['rol'] === 'administrador' ? 'admin/index.php' : 'estudiante/index.php');
    }

    // Validar los datos y registrar una cuenta nueva de estudiante
    if ($accion === 'registrar') {
      $nameInput = $_POST['nombre'] ?? '';
      $correoInput = $_POST['correo'] ?? '';
      $passwordInput = $_POST['password'] ?? '';
      $confirmationInput = $_POST['password-confirm'] ?? '';
      $name = is_string($nameInput) ? trim($nameInput) : '';
      $correo = is_string($correoInput) ? strtolower(trim($correoInput)) : '';
      $password = is_string($passwordInput) ? $passwordInput : '';
      $confirmation = is_string($confirmationInput) ? $confirmationInput : '';

      if (strlen($name) < 2 || strlen($name) > 120 ||
          !filter_var($correo, FILTER_VALIDATE_EMAIL) || strlen($correo) > 254 ||
          strlen($password) < 8 || strlen($password) > 72 ||
          !hash_equals($password, $confirmation) || !isset($_POST['consent'])) {
        $_SESSION['flash'] = ['view' => 'crear-cuenta', 'message' => 'Revisa tus datos: verifica el correo, usa una contraseña de 8 a 72 caracteres y confirma el consentimiento.'];
        redirect_to('login.php#crear-cuenta');
      }

      $connection = database_connection();
      $statement = $connection->prepare(
        'INSERT INTO usuarios (nombre_completo, correo, hash_contrasena, rol, estado) VALUES (:nombre, :correo, :hash_contrasena, :rol, :estado)'
      );
      $statement->execute([
        'nombre' => $name,
        'correo' => $correo,
        'hash_contrasena' => password_hash($password, PASSWORD_DEFAULT),
        'rol' => 'estudiante',
        'estado' => 'activo',
      ]);

      authenticate_user([
        'id' => $connection->lastInsertId(),
        'nombre_completo' => $name,
        'rol' => 'estudiante',
      ]);
      redirect_to('estudiante/index.php');
    }

    // Mostrar un mensaje cuando la acción recibida no es reconocida
    $_SESSION['flash'] = ['view' => 'acceso', 'message' => 'No se pudo procesar la solicitud. Intenta de nuevo.'];
    redirect_to('login.php');
  // Controlar errores de base de datos y correos ya registrados
  } catch (PDOException $exception) {
    if ($exception->getCode() === '23000' && $accion === 'registrar') {
      $_SESSION['flash'] = ['view' => 'crear-cuenta', 'message' => 'Ya existe una cuenta con ese correo electrónico.'];
      redirect_to('login.php#crear-cuenta');
    }

    error_log('PrestaTech database error: ' . $exception->getMessage());
    $_SESSION['flash'] = [
      'view' => $vista,
      'message' => 'No se pudo completar la operación. Verifica que la base de datos esté configurada e intenta de nuevo.',
    ];
    redirect_to('login.php#' . $vista);
  }
}

// Redirigir automáticamente a usuarios que ya iniciaron sesión
if (isset($_SESSION['user'])) {
  redirect_to($_SESSION['user']['rol'] === 'administrador' ? 'admin/index.php' : 'estudiante/index.php');
}

// Recuperar mensajes temporales y generar el token CSRF
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$csrfToken = csrf_token();
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#ffffff">
  <meta name="descripcion" content="Inicia sesión o crea una cuenta de PrestaTech para consultar préstamos universitarios.">
  <title>Iniciar sesión | PrestaTech</title>
  <link rel="stylesheet" href="assets/css/styles.css">
  <script src="assets/js/main.js" defer></script>
</head>
<body class="auth-page">
  <!-- Encabezado público con enlace de regreso -->
  <a class="skip-link" href="#contenido">Saltar al contenido</a>
  <header class="site-header">
    <div class="container nav-wrap">
      <a class="brand" href="index.html" aria-label="PrestaTech, inicio"><span class="brand-mark" aria-hidden="true">P</span><span>Presta<span class="brand-accent">Tech</span></span></a>
      <a class="auth-back-link" href="catalogo.html">Volver al catálogo <span aria-hidden="true">â†—</span></a>
    </div>
  </header>
  <main id="contenido" class="auth-main">
    <!-- Introducción visual y beneficios de la plataforma -->
    <div class="auth-decoration auth-decoration-one" aria-hidden="true"></div>
    <div class="auth-decoration auth-decoration-two" aria-hidden="true"></div>
    <div class="container auth-layout">
      <section class="auth-intro">
        <p class="eyebrow">Tu próximo paso comienza aquí</p>
        <h1>Accede a las herramientas que impulsan <span class="text-blue">tus ideas.</span></h1>
        <p>Inicia sesión o crea una cuenta para consultar disponibilidad y continuar con tu solicitud de préstamo.</p>
        <div class="auth-perks">
          <div><span aria-hidden="true">âœ“</span><p>Consulta equipos para tus estudios</p></div>
          <div><span aria-hidden="true">âœ“</span><p>Continúa tu solicitud desde tu cuenta</p></div>
          <div><span aria-hidden="true">âœ“</span><p>Recibe orientación de tu universidad</p></div>
        </div>
        <div class="auth-support">¿Necesitas ayuda? <a href="contacto.html">Contacta al equipo PrestaTech</a></div>
      </section>

      <!-- Tarjetas de inicio de sesión, registro y recuperación -->
      <section class="auth-card" aria-label="Acceso a PrestaTech">
        <div class="auth-tabs" role="tablist" aria-label="Opciones de acceso">
          <button class="auth-tab is-active" type="button" role="tab" id="tab-acceso" aria-selected="true" aria-controls="panel-acceso" data-auth-view="acceso">Iniciar sesión</button>
          <button class="auth-tab" type="button" role="tab" id="tab-crear-cuenta" aria-selected="false" aria-controls="panel-crear-cuenta" data-auth-view="crear-cuenta">Crear cuenta</button>
        </div>

        <section class="auth-panel" id="panel-acceso" role="tabpanel" aria-labelledby="tab-acceso" data-auth-panel="acceso">
          <div class="auth-panel-heading"><h2>Qué bueno tenerte de vuelta.</h2><p>Ingresa tus datos para continuar.</p></div>
          <form class="auth-form" action="login.php" method="post" data-auth-form="acceso">
            <input type="hidden" name="token_csrf" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="accion" value="iniciar_sesion">
            <div class="form-field"><label for="login-correo">Correo electrónico</label><input id="login-correo" name="correo" type="email" autocomplete="email" required placeholder="nombre@universidad.edu"></div>
            <div class="form-field"><label for="login-password">Contraseña</label><input id="login-password" name="password" type="password" autocomplete="current-password" required minlength="8" placeholder="Tu contraseña"></div>
            <div class="auth-form-options"><button class="auth-text-button" type="button" data-auth-view="recuperar-contrasena">¿Olvidaste tu contraseña?</button></div>
            <button class="button auth-submit" type="submit">Iniciar sesión <span aria-hidden="true">â†’</span></button>
            <p class="auth-status" role="status" aria-live="polite"><?= $flash && $flash['view'] === 'acceso' ? htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8') : '' ?></p>
          </form>
          <p class="auth-switch-copy">¿Aún no tienes cuenta? <button class="auth-text-button" type="button" data-auth-view="crear-cuenta">Crear una cuenta</button></p>
        </section>

        <section class="auth-panel" id="panel-crear-cuenta" role="tabpanel" aria-labelledby="tab-crear-cuenta" data-auth-panel="crear-cuenta" hidden>
          <div class="auth-panel-heading"><h2>Crea tu cuenta PrestaTech.</h2><p>Regístrate con tu correo universitario.</p></div>
          <form class="auth-form" action="login.php" method="post" data-auth-form="crear-cuenta">
            <input type="hidden" name="token_csrf" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="accion" value="registrar">
            <div class="form-field"><label for="register-name">Nombre completo</label><input id="register-name" name="nombre" type="text" autocomplete="nombre" required minlength="2" placeholder="Tu nombre"></div>
            <div class="form-field"><label for="register-correo">Correo universitario</label><input id="register-correo" name="correo" type="email" autocomplete="email" required placeholder="nombre@universidad.edu"></div>
            <div class="form-field"><label for="register-password">Crea una contraseña</label><input id="register-password" name="password" type="password" autocomplete="new-password" required minlength="8" placeholder="Mínimo 8 caracteres"></div>
            <div class="form-field"><label for="register-confirm">Confirma tu contraseña</label><input id="register-confirm" name="password-confirm" type="password" autocomplete="new-password" required minlength="8" placeholder="Escribe de nuevo tu contraseña"><span class="field-error" id="register-password-error"></span></div>
            <label class="checkbox-field auth-consent"><input type="checkbox" name="consent" required><span>Acepto que se utilicen mis datos para gestionar mi cuenta y mis solicitudes.</span></label>
            <button class="button auth-submit" type="submit">Crear cuenta <span aria-hidden="true">â†’</span></button>
            <p class="auth-status" role="status" aria-live="polite"><?= $flash && $flash['view'] === 'crear-cuenta' ? htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8') : '' ?></p>
          </form>
          <p class="auth-switch-copy">¿Ya tienes una cuenta? <button class="auth-text-button" type="button" data-auth-view="acceso">Inicia sesión</button></p>
        </section>

        <section class="auth-panel" id="panel-recuperar-contrasena" role="region" aria-labelledby="recovery-heading" data-auth-panel="recuperar-contrasena" hidden>
          <div class="auth-panel-heading"><span class="auth-back-icon" aria-hidden="true">â†</span><h2 id="recovery-heading">Recupera el acceso.</h2><p>Escribe el correo asociado a tu cuenta y te indicaremos cómo restablecer tu contraseña.</p></div>
          <form class="auth-form" data-auth-form="recuperar-contrasena">
            <div class="form-field"><label for="recovery-correo">Correo electrónico</label><input id="recovery-correo" name="correo" type="email" autocomplete="email" required placeholder="nombre@universidad.edu"></div>
            <button class="button auth-submit" type="submit">Solicitar instrucciones <span aria-hidden="true">â†’</span></button>
            <p class="auth-status" role="status" aria-live="polite"></p>
          </form>
          <p class="auth-switch-copy"><button class="auth-text-button" type="button" data-auth-view="acceso">â† Volver a iniciar sesión</button></p>
        </section>
        <p class="auth-demo-note"><strong>Protección de cuenta:</strong> las contraseñas se almacenan como hashes y el sistema dirige cada cuenta al panel correspondiente a su rol. La recuperación de contraseña debe configurarse por separado.</p>
      </section>
    </div>
  </main>
  <footer class="site-footer"><div class="container footer-inner"><a class="brand footer-brand" href="index.html"><span class="brand-mark" aria-hidden="true">P</span><span>Presta<span class="brand-accent">Tech</span></span></a><p>© <span data-year></span> PrestaTech · Una iniciativa para aprender juntos.</p><div class="footer-links"><a href="contacto.html">Contacto</a><a href="como-funciona.html#faq">Preguntas frecuentes</a></div></div></footer>
</body>
</html>





