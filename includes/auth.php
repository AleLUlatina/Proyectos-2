<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

// Calcular la ruta base de la aplicación según la carpeta pública
$scriptDirectory = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
$basePath = preg_replace('#/(admin|estudiante)$#', '', $scriptDirectory);
define('APP_BASE_PATH', $basePath === '/' || $basePath === '.' ? '' : rtrim($basePath, '/'));

// Configurar una sesión segura antes de iniciarla
session_set_cookie_params([
  'httponly' => true,
  'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
  'samesite' => 'Lax',
]);
ini_set('session.use_strict_mode', '1');
session_start();

// Construir una URL relativa al directorio base de la aplicación
function app_url(string $path): string
{
  return APP_BASE_PATH . '/' . ltrim($path, '/');
}

// Redirigir al usuario a otra página de forma segura
function redirect_to(string $path): void
{
  header('Location: ' . app_url($path), true, 303);
  exit;
}

// Crear o recuperar el token CSRF almacenado en la sesión
function csrf_token(): string
{
  if (empty($_SESSION['token_csrf'])) {
    $_SESSION['token_csrf'] = bin2hex(random_bytes(32));
  }

  return $_SESSION['token_csrf'];
}

// Verificar el acceso y comprobar que el usuario conserve su rol activo
function require_role(string $rol): array
{
  $usuario = $_SESSION['user'] ?? null;

  if (!$usuario) {
    redirect_to('login.php');
  }

  $consulta = database_connection()->prepare('SELECT nombre_completo, rol, estado FROM usuarios WHERE id = :id LIMIT 1');
  $consulta->execute(['id' => $usuario['id']]);
  $cuenta = $consulta->fetch();

  if (!$cuenta || $cuenta['estado'] !== 'activo') {
    $_SESSION = [];
    session_destroy();
    redirect_to('login.php');
  }

  $_SESSION['user']['nombre'] = $cuenta['nombre_completo'];
  $_SESSION['user']['rol'] = $cuenta['rol'];

  if ($cuenta['rol'] !== $rol) {
    redirect_to($cuenta['rol'] === 'administrador' ? 'admin/index.php' : 'estudiante/index.php');
  }

  $usuario['nombre'] = $cuenta['nombre_completo'];
  $usuario['rol'] = $cuenta['rol'];
  return $usuario;
}

// Guardar en la sesión los datos básicos después de iniciar sesión
function authenticate_user(array $usuario): void
{
  session_regenerate_id(true);
  $_SESSION['user'] = [
    'id' => (int) $usuario['id'],
    'nombre' => $usuario['nombre_completo'],
    'rol' => $usuario['rol'],
  ];
}




