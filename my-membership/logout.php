<?php

declare(strict_types=1);
require_once __DIR__ . '/../members/lib/memberAuth.php';
memberAuthSessionStart();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}
memberAuthCsrfCheck($_POST);
$_SESSION = [];
$params = session_get_cookie_params();
setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $params['path'], 'secure' => $params['secure'], 'httponly' => true, 'samesite' => 'Lax']);
session_destroy();
header('Location: /my-membership/', true, 303);
exit;
