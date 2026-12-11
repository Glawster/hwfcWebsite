<?php

declare(strict_types=1);

/*
 * REQ-003 administrator authentication: username and password, following the niwff
 * website pattern (ADR-003). Accounts live in the protected member database and are
 * created with scripts/createAdmin.php. Every /admin/ page calls hwfcRequireAdmin().
 */

require_once __DIR__ . '/../../members/lib/memberDb.php';
require_once __DIR__ . '/../../members/lib/memberMail.php';

const HWFC_ADMIN_IDLE_SECONDS = 1800;
const HWFC_ADMIN_FAILURE_WINDOW_SECONDS = 900;
const HWFC_ADMIN_MAX_FAILURES_PER_USERNAME = 5;
const HWFC_ADMIN_MAX_FAILURES_PER_IP = 20;
/** Emailed or generated passwords are temporary: they must be changed at first sign-in and stop working after this. */
const HWFC_ADMIN_TEMPORARY_PASSWORD_DAYS = 7;
const HWFC_ADMIN_PASSWORD_PAGE = '/admin/password.php';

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
        $q = hwfcMemberDb()->prepare('SELECT id, username, email, must_change_password AS mustChangePassword FROM admins WHERE id = ? AND active = 1');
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
        // A temporary password must be replaced before anything else in the admin area can be used.
        $page = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        if (!empty($admin['mustChangePassword']) && $page !== HWFC_ADMIN_PASSWORD_PAGE) {
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
                http_response_code(403);
                exit('Please choose a new password first.');
            }
            header('Location: ' . HWFC_ADMIN_PASSWORD_PAGE);
            exit;
        }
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

/** Club convention: firstname.lastname in lower case, hyphens allowed within names, optional number for a duplicate name. */
function hwfcAdminUsernameFollowsConvention(string $username): bool
{
    return (bool) preg_match('/^[a-z]+(?:-[a-z]+)*\.[a-z]+(?:-[a-z]+)*\d*$/', $username);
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

function hwfcAdminValidateEmail(string $email): void
{
    if (strlen($email) > 200 || filter_var($email, FILTER_VALIDATE_EMAIL) === false || preg_match('/[\r\n]/', $email)) {
        throw new InvalidArgumentException('That is not a valid email address.');
    }
}

const HWFC_ADMIN_ACCOUNT_COLUMNS = 'id, username, email, active, must_change_password AS mustChangePassword, temporary_expires_at AS temporaryExpiresAt,
    created_at AS createdAt, password_changed_at AS passwordChangedAt, last_login_at AS lastLoginAt';

function hwfcAdminFindAccount(PDO $db, string $username): ?array
{
    $q = $db->prepare('SELECT ' . HWFC_ADMIN_ACCOUNT_COLUMNS . ' FROM admins WHERE username = ? COLLATE NOCASE');
    $q->execute([$username]);
    return $q->fetch() ?: null;
}

function hwfcAdminListAccounts(PDO $db): array
{
    return $db->query('SELECT ' . HWFC_ADMIN_ACCOUNT_COLUMNS . ' FROM admins ORDER BY username COLLATE NOCASE')->fetchAll();
}

/** When a temporary password set now stops working. */
function hwfcAdminTemporaryExpiry(): string
{
    return gmdate('c', time() + HWFC_ADMIN_TEMPORARY_PASSWORD_DAYS * 86400);
}

/** A temporary password must be changed at the next sign-in and expires after HWFC_ADMIN_TEMPORARY_PASSWORD_DAYS. */
function hwfcAdminCreateAccount(PDO $db, string $username, string $password, string $actor, ?string $email = null, bool $temporary = false): void
{
    hwfcAdminValidateUsername($username);
    hwfcAdminValidatePassword($password);
    if ($email !== null) {
        hwfcAdminValidateEmail($email);
    }
    if (hwfcAdminFindAccount($db, $username) !== null) {
        throw new InvalidArgumentException('That username already exists.');
    }
    $now = gmdate('c');
    $db->prepare('INSERT INTO admins (username, email, password_hash, active, must_change_password, temporary_expires_at, created_at, password_changed_at) VALUES (?, ?, ?, 1, ?, ?, ?, ?)')
        ->execute([$username, $email, password_hash($password, PASSWORD_DEFAULT), $temporary ? 1 : 0, $temporary ? hwfcAdminTemporaryExpiry() : null, $now, $now]);
    hwfcAdminLog($db, $username, 'account_created', $actor);
}

function hwfcAdminSetPassword(PDO $db, string $username, string $password, string $actor, bool $temporary = false): void
{
    hwfcAdminValidatePassword($password);
    $account = hwfcAdminFindAccount($db, $username) ?? throw new InvalidArgumentException('No administrator has that username.');
    $db->prepare('UPDATE admins SET password_hash = ?, password_changed_at = ?, must_change_password = ?, temporary_expires_at = ? WHERE id = ?')
        ->execute([password_hash($password, PASSWORD_DEFAULT), gmdate('c'), $temporary ? 1 : 0, $temporary ? hwfcAdminTemporaryExpiry() : null, $account['id']]);
    hwfcAdminLog($db, (string) $account['username'], 'password_reset', $actor);
}

function hwfcAdminSetActive(PDO $db, string $username, bool $active, string $actor): void
{
    $account = hwfcAdminFindAccount($db, $username) ?? throw new InvalidArgumentException('No administrator has that username.');
    $db->prepare('UPDATE admins SET active = ? WHERE id = ?')->execute([$active ? 1 : 0, $account['id']]);
    hwfcAdminLog($db, (string) $account['username'], $active ? 'account_enabled' : 'account_disabled', $actor);
}

function hwfcAdminSetEmail(PDO $db, string $username, string $email, string $actor): void
{
    hwfcAdminValidateEmail($email);
    $account = hwfcAdminFindAccount($db, $username) ?? throw new InvalidArgumentException('No administrator has that username.');
    $db->prepare('UPDATE admins SET email = ? WHERE id = ?')->execute([$email, $account['id']]);
    hwfcAdminLog($db, (string) $account['username'], 'email_changed', $actor);
}

/**
 * The signed-in administrator replaces their own password, proving the current one.
 * Clears any temporary-password requirement.
 */
function hwfcAdminChangeOwnPassword(PDO $db, int $adminId, string $current, string $new, string $repeat): void
{
    $q = $db->prepare('SELECT username, password_hash FROM admins WHERE id = ? AND active = 1');
    $q->execute([$adminId]);
    $account = $q->fetch() ?: throw new InvalidArgumentException('Your account is no longer active.');
    if (!password_verify(substr($current, 0, 1000), (string) $account['password_hash'])) {
        hwfcAdminLog($db, (string) $account['username'], 'password_change_failed', (string) $account['username']);
        throw new InvalidArgumentException('Your current password is not correct.');
    }
    if (!hash_equals($new, $repeat)) {
        throw new InvalidArgumentException('The new passwords do not match.');
    }
    hwfcAdminValidatePassword($new);
    if (hash_equals($current, $new)) {
        throw new InvalidArgumentException('Choose a password different from your current one.');
    }
    if (stripos($new, (string) $account['username']) !== false) {
        throw new InvalidArgumentException('Your password must not contain your username.');
    }
    $db->prepare('UPDATE admins SET password_hash = ?, password_changed_at = ?, must_change_password = 0, temporary_expires_at = NULL WHERE id = ?')
        ->execute([password_hash($new, PASSWORD_DEFAULT), gmdate('c'), $adminId]);
    hwfcAdminLog($db, (string) $account['username'], 'password_changed', (string) $account['username']);
}

function hwfcAdminSiteUrl(): string
{
    $url = rtrim(trim((string) (getenv('HWFC_SITE_URL') ?: 'https://hillsboroughwalkingfootball.com')), '/');
    return preg_match('#^https?://[^\s/]+$#', $url) ? $url : 'https://hillsboroughwalkingfootball.com';
}

function hwfcAdminFromEmail(): string
{
    try {
        $from = trim((string) (kitLoadConfig()['fromEmail'] ?? ''));
    } catch (Throwable $e) {
        $from = '';
    }
    return filter_var($from, FILTER_VALIDATE_EMAIL) ? $from : 'info@hillsboroughwalkingfootball.com';
}

/** The email that gives an administrator their temporary password. $reset is true for a lost-password reset. */
function hwfcAdminPasswordMessage(array $account, string $password, bool $reset): array
{
    $loginUrl = hwfcAdminSiteUrl() . '/admin/login.php';
    $expires = (new DateTimeImmutable((string) $account['temporaryExpiresAt']))->setTimezone(new DateTimeZone('Europe/London'))->format('j F Y, H:i');
    $opening = $reset
        ? 'Your password for the Hillsborough Walking Football Club website administration area has been reset.'
        : 'An administrator account has been set up for you on the Hillsborough Walking Football Club website.';
    $body = implode("\n", [
        'Hello,',
        '',
        $opening,
        '',
        'Sign in at: ' . $loginUrl,
        'Username: ' . $account['username'],
        'Temporary password: ' . $password,
        '',
        'This temporary password works until ' . $expires . ' (UK time). When you sign in you will be asked to choose your own password of at least 14 characters before you can continue. Please do not reuse a password from another website.',
        '',
        'If you were not expecting this email, do not use the password and contact the club at info@hillsboroughwalkingfootball.com.',
        '',
        'Hillsborough Walking Football Club',
        '',
    ]);
    return [
        'to' => (string) $account['email'],
        'from' => hwfcAdminFromEmail(),
        'subject' => $reset ? 'HWFC website: your administrator password has been reset' : 'HWFC website: your administrator account',
        'body' => $body,
    ];
}

/**
 * Sends (or, with HWFC_MAIL_MODE=log, logs) the temporary-password email.
 * Returns 'sent' or 'logged'; throws RuntimeException if the mail service refuses it.
 */
function hwfcAdminSendPasswordEmail(array $account, string $password, bool $reset): string
{
    $message = hwfcAdminPasswordMessage($account, $password, $reset);
    if (hwfcMembershipMailMode() === 'log') {
        $path = hwfcMembershipMailLogPath();
        $entry = implode("\n", ['--- ' . gmdate('c') . ' ---', 'To: ' . $message['to'], 'From: ' . $message['from'], 'Subject: ' . $message['subject'], '', $message['body'], '']);
        if (!is_dir(dirname($path)) || file_put_contents($path, $entry, FILE_APPEND | LOCK_EX) === false) {
            throw new RuntimeException('Unable to write the mail log.');
        }
        @chmod($path, 0o600);
        return 'logged';
    }
    $headers = ['From: Hillsborough Walking Football Club <' . $message['from'] . '>', 'Content-Type: text/plain; charset=UTF-8'];
    if (!mail($message['to'], $message['subject'], $message['body'], implode("\r\n", kitMailHeadersWithBcc($headers, $message['to'])))) {
        throw new RuntimeException('The mail service did not accept the email.');
    }
    return 'sent';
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

/** A correct but expired temporary password; only reported after the password has been verified. */
final class HwfcAdminTemporaryPasswordExpired extends RuntimeException
{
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
    $q = $db->prepare('SELECT id, password_hash, must_change_password, temporary_expires_at FROM admins WHERE username = ? COLLATE NOCASE AND active = 1');
    $q->execute([$username]);
    $account = $q->fetch() ?: null;
    $hash = $account['password_hash'] ?? password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
    $valid = password_verify($password, $hash) && $account !== null && !$blocked;
    if (!$valid) {
        hwfcAdminLog($db, $username, $blocked ? 'login_blocked' : 'login_failed');
        return null;
    }
    if (!empty($account['must_change_password']) && $account['temporary_expires_at'] !== null && strtotime((string) $account['temporary_expires_at']) < time()) {
        hwfcAdminLog($db, $username, 'login_expired');
        throw new HwfcAdminTemporaryPasswordExpired();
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
    $esc = fn (string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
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
            . ' · <a href="' . HWFC_ADMIN_PASSWORD_PAGE . '">Change Password</a>'
            . ' <form method="post" action="/admin/logout.php" class="adminSignOut"><input type="hidden" name="csrf" value="' . $esc((string) $_SESSION['admin_csrf']) . '">'
            . '<button type="submit">Sign Out</button></form>';
    }
    return $html . '</div>';
}
