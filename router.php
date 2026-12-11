<?php

declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

$privatePrefixes = [
    '/config',
    '/orders',
    '/members/lib',
    '/members/bin',
    '/members/data',
    '/admin/lib',
];

foreach ($privatePrefixes as $prefix) {
    if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
        http_response_code(404);
        exit;
    }
}

// PHP's development server otherwise falls back to the nearest index.php for
// missing script URLs. Preserve a real 404 for removed or mistyped endpoints.
$root = rtrim((string) ($_SERVER['DOCUMENT_ROOT'] ?? __DIR__), '/');
if (preg_match('/\.php$/iD', $path) && !is_file($root . $path)) {
    http_response_code(404);
    exit('Not Found');
}

return false;
