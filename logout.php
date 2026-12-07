<?php
require_once __DIR__ . '/includes/auth.php';

// Validar que el cierre de sesión sea una solicitud POST con token CSRF
if ($_SERVER['REQUEST_METHOD'] !== 'POST' ||
    !isset($_SESSION['token_csrf']) ||
    !is_string($_POST['token_csrf'] ?? null) ||
    !hash_equals($_SESSION['token_csrf'], $_POST['token_csrf'])) {
  http_response_code(400);
  exit('Solicitud no válida.');
}

// Vaciar los datos de sesión y eliminar la cookie de autenticación
$_SESSION = [];
$cookie = session_get_cookie_params();
setcookie(session_name(), '', [
  'expires' => time() - 42000,
  'path' => $cookie['path'],
  'domain' => $cookie['domain'],
  'secure' => $cookie['secure'],
  'httponly' => $cookie['httponly'],
  'samesite' => $cookie['samesite'],
]);
session_destroy();
redirect_to('login.php');




