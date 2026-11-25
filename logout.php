<?php
require_once 'includes/functions.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
  header('Allow: POST');
  http_response_code(405);
  exit('Use the sign-out form to log out.');
}

$_SESSION = [];
$params = session_get_cookie_params();
setcookie(session_name(), '', [
  'expires' => time() - 42000,
  'path' => $params['path'],
  'domain' => $params['domain'],
  'secure' => $params['secure'],
  'httponly' => $params['httponly'],
  'samesite' => $params['samesite'] ?? 'Lax',
]);
session_destroy();
header('Location: index.php');
exit;
