<?php

declare(strict_types=1);

/*
 * REQ-003 administrator authentication: username and password, following the niwff
 * website pattern (ADR-003). Accounts live in the protected member database and are
 * created with scripts/createAdmin.php. Every /admin/ page calls hwfcRequireAdmin().
 */

require_once __DIR__ . '/../../members/lib/memberDb.php';

const HWFC_ADMIN_IDLE_SECONDS = 1800;
const HWFC_ADMIN_FAILURE_WINDOW_SECONDS = 900;
const HWFC_ADMIN_MAX_FAILURES_PER_USERNAME = 5;
const HWFC_ADMIN_MAX_FAILURES_PER_IP = 20;

function hwfcAdminClientIp(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
}

function hwfcAdminIsLoopback(): bool
{
    return in_array(hwfcAdminClientIp(), ['127.0.0.1', '::1'], true);
}

/** Local-only bypass for development and automated tests (REQ-006); never available remotely. */
function hwfcAdminDevelopmentBypass(): bool
{
    return getenv('HWFC_ADMIN_DEV_MODE') === '1' && hwfcAdminIsLoopback();
}

function hwfcAdminSessionStart(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('hwfc_admin');
    // Secure everywhere except plain-HTTP loopback requests used for local development and tests.
    $https = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
    session_set_cookie_params(['lifetime' => 0, 'path' => '/admin/', 'secure' => $https || !hwfcAdminIsLoopback(), 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
    if (isset($_SESSION['admin_id']) && time() - (int) ($_SESSION['last_seen'] ?? 0) > HWFC_ADMIN_IDLE_SECONDS) {
        $_SESSION = ['admin_timed_out' => true];
        session_regenerate_id(true);
    }
    $_SESSION['last_seen'] = time();
    if (empty($_SESSION['admin_csrf'])) {
        $_SESSION['admin_csrf'] = bin2hex(random_bytes(24));
    }
}

/** The signed-in, still-active administrator, or null. */
function hwfcAdmin(): ?array
{
    static $admin = false;
    if ($admin !== false) {
        return $admin;
    }
    $admin = null;
    if (!empty($_SESSION['admin_id'])) {
        $q = hwfcMemberDb()->prepare('SELECT id, username FROM admins WHERE id = ? AND active = 1');
        $q->execute([(int) $_SESSION['admin_id']]);
        $admin = $q->fetch() ?: null;
        if ($admin === null) {
            $_SESSION = [];
            session_regenerate_id(true);
        }
    }
    return $admin;
}

/** Name recorded against audited admin changes. */
function hwfcAdminActor(): string
{
    $admin = hwfcAdmin();
    return $admin !== null ? (string) $admin['username'] : 'local-development-admin';
}

function hwfcRequireAdmin(): void
{
    hwfcAdminSessionStart();
    if (hwfcAdminDevelopmentBypass()) {
        return;
    }
    try {
        $admin = hwfcAdmin();
    } catch (Throwable $e) {
        error_log('Admin authentication check failed: ' . $e->getMessage());
        http_response_code(503);
        exit('Administration is temporarily unavailable.');
    }
    if ($admin !== null) {
        return;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        http_response_code(403);
        exit('Administrator login required.');
    }
    $next = (string) ($_SERVER['REQUEST_URI'] ?? '/admin/');
    header('Location: /admin/login.php?next=' . rawurlencode($next));
    exit;
}

/** Only same-site admin paths may be used as a post-login destination. */
function hwfcAdminSafeNext(string $next): string
{
    return preg_match('#^/admin/(?!/)[^\\\\\s]*$#', $next) && !str_starts_with($next, '/admin/login.php') ? $next : '/admin/';
}

/** Sign-in and account events. $actor is who made an account change; $ip defaults to the request address ('cli' for the script). */
function hwfcAdminLog(PDO $db, string $username, string $event, ?string $actor = null, ?string $ip = null): void
{
    $db->prepare('INSERT INTO admin_login_log (event_at, username, ip, event_type, actor) VALUES (?, ?, ?, ?, ?)')
        ->execute([gmdate('c'), substr($username, 0, 100), $ip ?? (PHP_SAPI === 'cli' ? 'cli' : hwfcAdminClientIp()), $event, $actor]);
}

/*
 * Account management used by scripts/createAdmin.php.
 * Validation failures throw InvalidArgumentException with a message safe to show.
 */

function hwfcAdminValidateUsername(string $username): void
{
    if (!preg_match('/^[a-zA-Z0-9_.@-]{3,100}$/', $username)) {
        throw new InvalidArgumentException('Usernames are 3–100 letters, digits or . _ @ -');
    }
}

function hwfcAdminValidatePassword(string $password): void
{
    if (strlen($password) < 14 || strlen($password) > 200) {
        throw new InvalidArgumentException('Password must be 14–200 characters.');
    }
}

/**
 * A random password for a new or reset account at the 14-character minimum: 12 characters
 * from an alphabet without look-alikes (0/O, 1/l/I) in three groups of four, about 69 bits.
 */
function hwfcAdminGeneratePassword(): string
{
    $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    $groups = [];
    for ($g = 0; $g < 3; $g++) {
        $group = '';
        for ($i = 0; $i < 4; $i++) {
            $group .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $groups[] = $group;
    }
    return implode('-', $groups);
}

function hwfcAdminFindAccount(PDO $db, string $username): ?array
{
    $q = $db->prepare('SELECT id, username, active, created_at AS createdAt, password_changed_at AS passwordChangedAt, last_login_at AS lastLoginAt FROM admins WHERE username = ? COLLATE NOCASE');
    $q->execute([$username]);
    return $q->fetch() ?: null;
}

function hwfcAdminListAccounts(PDO $db): array
{
    return $db->query('SELECT id, username, active, created_at AS createdAt, password_changed_at AS passwordChangedAt, last_login_at AS lastLoginAt FROM admins ORDER BY username COLLATE NOCASE')->fetchAll();
}

function hwfcAdminCreateAccount(PDO $db, string $username, string $password, string $actor): void
{
    hwfcAdminValidateUsername($username);
    hwfcAdminValidatePassword($password);
    if (hwfcAdminFindAccount($db, $username) !== null) {
        throw new InvalidArgumentException('That username already exists.');
    }
    $now = gmdate('c');
    $db->prepare('INSERT INTO admins (username, password_hash, active, created_at, password_changed_at) VALUES (?, ?, 1, ?, ?)')
        ->execute([$username, password_hash($password, PASSWORD_DEFAULT), $now, $now]);
    hwfcAdminLog($db, $username, 'account_created', $actor);
}

function hwfcAdminSetPassword(PDO $db, string $username, string $password, string $actor): void
{
    hwfcAdminValidatePassword($password);
    $account = hwfcAdminFindAccount($db, $username) ?? throw new InvalidArgumentException('No administrator has that username.');
    $db->prepare('UPDATE admins SET password_hash = ?, password_changed_at = ? WHERE id = ?')
        ->execute([password_hash($password, PASSWORD_DEFAULT), gmdate('c'), $account['id']]);
    hwfcAdminLog($db, (string) $account['username'], 'password_reset', $actor);
}

function hwfcAdminSetActive(PDO $db, string $username, bool $active, string $actor): void
{
    $account = hwfcAdminFindAccount($db, $username) ?? throw new InvalidArgumentException('No administrator has that username.');
    $db->prepare('UPDATE admins SET active = ? WHERE id = ?')->execute([$active ? 1 : 0, $account['id']]);
    hwfcAdminLog($db, (string) $account['username'], $active ? 'account_enabled' : 'account_disabled', $actor);
}

function hwfcAdminLoginBlocked(PDO $db, string $username): bool
{
    $since = gmdate('c', time() - HWFC_ADMIN_FAILURE_WINDOW_SECONDS);
    $q = $db->prepare("SELECT
        SUM(CASE WHEN username = ? COLLATE NOCASE THEN 1 ELSE 0 END) AS byUser,
        SUM(CASE WHEN ip = ? THEN 1 ELSE 0 END) AS byIp
        FROM admin_login_log WHERE event_type = 'login_failed' AND event_at >= ?");
    $q->execute([$username, hwfcAdminClientIp(), $since]);
    $row = $q->fetch() ?: [];
    return (int) ($row['byUser'] ?? 0) >= HWFC_ADMIN_MAX_FAILURES_PER_USERNAME
        || (int) ($row['byIp'] ?? 0) >= HWFC_ADMIN_MAX_FAILURES_PER_IP;
}

/**
 * Returns the admin id on success, or null. Failures give one generic outcome whether the
 * username is unknown, disabled, mistyped or rate-limited; a hash is always verified so
 * response time does not reveal which usernames exist.
 */
function hwfcAdminAuthenticate(string $username, string $password): ?int
{
    $db = hwfcMemberDb();
    $username = substr(trim($username), 0, 100);
    $password = substr($password, 0, 1000);
    $blocked = hwfcAdminLoginBlocked($db, $username);
    $q = $db->prepare('SELECT id, password_hash FROM admins WHERE username = ? COLLATE NOCASE AND active = 1');
    $q->execute([$username]);
    $account = $q->fetch() ?: null;
    $hash = $account['password_hash'] ?? password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
    $valid = password_verify($password, $hash) && $account !== null && !$blocked;
    if (!$valid) {
        hwfcAdminLog($db, $username, $blocked ? 'login_blocked' : 'login_failed');
        return null;
    }
    $now = gmdate('c');
    if (password_needs_rehash($account['password_hash'], PASSWORD_DEFAULT)) {
        $db->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $account['id']]);
    }
    $db->prepare('UPDATE admins SET last_login_at = ? WHERE id = ?')->execute([$now, $account['id']]);
    hwfcAdminLog($db, $username, 'login_success');
    return (int) $account['id'];
}

function hwfcAdminSiteVersion(): string
{
    $css = (string) @file_get_contents(__DIR__ . '/../../version.css');
    return preg_match('/--siteVersion:\s*"([^"]+)"/', $css, $m) ? $m[1] : '';
}

/** Header status: environment, version and the signed-in user with a sign-out button. */
function hwfcAdminHeaderStatus(): string
{
    $esc = fn(string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    $parts = [];
    if (hwfcAdminDevelopmentBypass()) {
        $parts[] = 'Local Development';
    } elseif (getenv('HWFC_ENV') === 'staging') {
        $parts[] = 'Staging';
    }
    $version = hwfcAdminSiteVersion();
    if ($version !== '') {
        $parts[] = 'Version ' . $version;
    }
    $html = '<div class="adminMode">' . $esc(implode(' · ', $parts));
    $admin = hwfcAdmin();
    if ($admin !== null) {
        $html .= ' · Signed in as ' . $esc((string) $admin['username'])
            . ' <form method="post" action="/admin/logout.php" class="adminSignOut"><input type="hidden" name="csrf" value="' . $esc((string) $_SESSION['admin_csrf']) . '">'
            . '<button type="submit">Sign Out</button></form>';
    }
    return $html . '</div>';
}
