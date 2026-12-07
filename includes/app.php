<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

// Escapar valores antes de mostrarlos en HTML
function h($valor): string
{
  return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

// Leer y limpiar valores de texto enviados por formularios
function post_value(string $clave): string
{
  $valor = $_POST[$clave] ?? '';
  return is_string($valor) ? trim($valor) : '';
}

// Leer valores sin modificar su formato original
function post_raw_value(string $clave): string
{
  $valor = $_POST[$clave] ?? '';
  return is_string($valor) ? $valor : '';
}

// Validar que una fecha tenga el formato Y-m-d
function valid_date(string $valor): bool
{
  $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
  $errores = DateTimeImmutable::getLastErrors();

  return $fecha !== false &&
    ($errores === false || ($errores['warning_count'] === 0 && $errores['error_count'] === 0)) &&
    $fecha->format('Y-m-d') === $valor;
}

// Comprobar el token CSRF antes de procesar solicitudes POST
function require_post_csrf(): void
{
  $token = $_POST['token_csrf'] ?? null;
  $sessionToken = $_SESSION['token_csrf'] ?? '';

  if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_string($token) ||
      !is_string($sessionToken) || $sessionToken === '' || !hash_equals($sessionToken, $token)) {
    http_response_code(400);
    exit('Solicitud no válida. Recarga la página e intenta de nuevo.');
  }
}

// Guardar un mensaje temporal para mostrar después de una redirección
function set_flash(string $message, string $type = 'success'): void
{
  $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

// Mostrar y eliminar el mensaje temporal de la sesión
function render_flash(): void
{
  $flash = $_SESSION['flash'] ?? null;
  unset($_SESSION['flash']);

  if ($flash) {
    echo '<p class="notice notice-' . h($flash['type']) . '" role="status">' . h($flash['message']) . '</p>';
  }
}

// Convertir un estado en una etiqueta visual con su color
function status_badge(string $status): string
{
  $tone = in_array($status, ['activo', 'disponible', 'aprobada', 'entregada', 'devuelta', 'resuelto'], true)
    ? 'success'
    : (in_array($status, ['atrasado', 'bloqueado', 'rechazada', 'cancelada', 'inactivo'], true)
      ? 'danger'
      : 'warning');
  $loanStateClasses = [
    'pendiente' => 'status-pill-loan-pending',
    'aprobada' => 'status-pill-loan-approved',
    'entregada' => 'status-pill-loan-delivered',
    'devuelta' => 'status-pill-loan-returned',
  ];
  $loanStateClass = isset($loanStateClasses[$status]) ? ' ' . $loanStateClasses[$status] : '';
  $label = $status === 'devuelta' ? 'Devuelto' : ucfirst(str_replace('_', ' ', $status));

  return '<span class="status-pill status-pill-' . $tone . $loanStateClass . '">' . h($label) . '</span>';
}

// Obtener el estado del préstamo correspondiente a un evento histórico
function estado_evento_prestamo(string $tipoEvento, string $estadoActual): string
{
  $estadosPorEvento = [
    'solicitud_creada' => 'pendiente',
    'solicitud_aprobada' => 'aprobada',
    'solicitud_rechazada' => 'rechazada',
    'equipo_entregado' => 'entregada',
    'equipo_devuelto' => 'devuelta',
  ];

  return $estadosPorEvento[$tipoEvento] ?? $estadoActual;
}

// Convertir un estado seleccionable en el evento histórico correspondiente
function tipo_evento_por_estado_prestamo(string $estado): ?string
{
  $tiposPorEstado = [
    'pendiente' => 'solicitud_creada',
    'aprobada' => 'solicitud_aprobada',
    'entregada' => 'equipo_entregado',
    'devuelta' => 'equipo_devuelto',
  ];

  return $tiposPorEstado[$estado] ?? null;
}

// Renderizar el selector tipo toggle de estados del historial
function render_history_status_toggle(string $path, string $selectedStatus): void
{
  $options = [
    '' => 'Todos',
    'pendiente' => 'Pendiente',
    'aprobada' => 'Aprobado',
    'entregada' => 'Entregado',
    'devuelta' => 'Devuelto',
  ];

  echo '<nav class="history-filter-toggle" aria-label="Filtrar por estado">';
  foreach ($options as $status => $label) {
    $url = app_url($path . ($status === '' ? '' : '?estado=' . rawurlencode($status)));
    $current = $status === $selectedStatus;
    echo '<a href="' . h($url) . '"' . ($current ? ' aria-current="page"' : '') . '>' . h($label) . '</a>';
  }
  echo '</nav>';
}

// Registrar en la base de datos un evento relacionado con un préstamo
function registrar_evento_prestamo(PDO $conexion, int $solicitudId, int $actorId, string $tipo, string $detalles = ''): void
{
  $consulta = $conexion->prepare(
    'INSERT INTO eventos_prestamo (solicitud_prestamo_id, actor_id, tipo_evento, detalles) VALUES (:loan_id, :actor_id, :tipo_evento, :detalles)'
  );
  $consulta->execute([
    'loan_id' => $solicitudId,
    'actor_id' => $actorId,
    'tipo_evento' => $tipo,
    'detalles' => $detalles === '' ? null : $detalles,
  ]);
}

// Detectar si las fechas solicitadas se superponen con otro préstamo activo
function existe_conflicto_prestamo(PDO $conexion, int $equipoId, string $fechaInicio, string $fechaDevolucion, ?int $solicitudExceptuadaId = null): bool
{
  $sql = "SELECT id FROM solicitudes_prestamo
          WHERE equipo_id = :equipo_id
            AND estado IN ('pendiente', 'aprobada', 'entregada')
            AND fecha_inicio <= :fecha_devolucion
            AND fecha_devolucion >= :fecha_inicio";
  $parameters = [
    'equipo_id' => $equipoId,
    'fecha_devolucion' => $fechaDevolucion,
    'fecha_inicio' => $fechaInicio,
  ];

  if ($solicitudExceptuadaId !== null) {
    $sql .= ' AND id <> :except_id';
    $parameters['except_id'] = $solicitudExceptuadaId;
  }

  $sql .= ' LIMIT 1';
  $statement = $conexion->prepare($sql);
  $statement->execute($parameters);

  return (bool) $statement->fetchColumn();
}

// Construir el encabezado, navegación y estructura del panel
function panel_start(string $title, array $user): void
{
  $isAdmin = $user['rol'] === 'administrador';
  $links = $isAdmin
    ? [
      'Panel' => 'admin/index.php',
      'Usuarios' => 'admin/usuarios.php',
      'Inventario' => 'admin/equipos.php',
      'Gestión de préstamos' => 'admin/solicitudes.php',
      'Historial' => 'admin/historial.php',
      'Reportes' => 'admin/reportes.php',
      'Mi perfil' => 'profile.php',
    ]
    : [
      'Panel' => 'estudiante/index.php',
      'Catálogo' => 'estudiante/catalogo.php',
      'Mis solicitudes' => 'estudiante/solicitudes.php',
      'Incidencias' => 'estudiante/incidentes.php',
      'Historial' => 'estudiante/historial.php',
      'Mi perfil' => 'profile.php',
    ];
  ?>
  <!doctype html>
  <html lang="es">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($title) ?> | PrestaTech</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= h(app_url('assets/css/styles.css')) ?>">
  </head>
  <body class="panel-page">
    <header class="panel-header">
      <a class="brand" href="<?= h(app_url($isAdmin ? 'admin/index.php' : 'estudiante/index.php')) ?>">
        <span class="brand-mark" aria-hidden="true">P</span><span>Presta<span class="brand-accent">Tech</span></span>
      </a>
      <nav class="panel-nav" aria-label="Navegación del panel">
        <?php foreach ($links as $label => $path): ?>
          <a href="<?= h(app_url($path)) ?>"><?= h($label) ?></a>
        <?php endforeach; ?>
      </nav>
      <div class="panel-account">
        <span><?= h($user['nombre']) ?></span>
        <form action="<?= h(app_url('logout.php')) ?>" method="post">
          <input type="hidden" name="token_csrf" value="<?= h(csrf_token()) ?>">
          <button type="submit" class="auth-text-button">Cerrar sesión</button>
        </form>
      </div>
    </header>
    <main class="container panel-main">
      <p class="eyebrow"><?= $isAdmin ? 'Administración' : 'Espacio de estudiante' ?></p>
      <h1><?= h($title) ?></h1>
      <?php render_flash(); ?>
  <?php
}

  // Cerrar los elementos estructurales del panel
function panel_end(): void
{
  ?>
    </main>
  </body>
  </html>
  <?php
}




