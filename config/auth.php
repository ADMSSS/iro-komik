<?php

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

function start_app_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $sentFile = '';
    $sentLine = 0;
    if (headers_sent($sentFile, $sentLine)) {
        if (PHP_SAPI === 'cli') {
            if (!isset($_SESSION) || !is_array($_SESSION)) {
                $_SESSION = array();
            }
            return;
        }

        error_log(sprintf(
            'Iro Komik: start_app_session() called after headers were already sent at %s:%d',
            $sentFile,
            $sentLine
        ));
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_name('IROKOMIKSESSID');
    session_set_cookie_params(array(
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ));

    session_start();
}

function regenerate_session_safely(): void
{
    if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
        session_regenerate_id(true);
    }
}

function sanitize_session_account(array $account): array
{
    return array(
        'id' => (int) ($account['id'] ?? 0),
        'username' => (string) ($account['username'] ?? ''),
        'display_name' => (string) ($account['display_name'] ?? ($account['username'] ?? '')),
        'email' => (string) ($account['email'] ?? ''),
        'role' => (string) ($account['role'] ?? ''),
        'status' => (string) ($account['status'] ?? ''),
        'avatar_path' => (string) ($account['avatar_path'] ?? ''),
        'banner_path' => (string) ($account['banner_path'] ?? ''),
        'iro_xp' => (int) ($account['iro_xp'] ?? 0),
    );
}

function &_auth_account_cache(): array
{
    static $cache = array();

    return $cache;
}

function reset_auth_cache(): void
{
    $cache = &_auth_account_cache();
    $cache = array();
}

function _fetch_live_auth_status(int $accountId): ?array
{
    $dbName = (string) (iro_config()['db_name'] ?? '');
    $cacheKey = $dbName . ':' . $accountId;
    $cache = &_auth_account_cache();

    if (array_key_exists($cacheKey, $cache)) {
        return $cache[$cacheKey];
    }

    try {
        $stmt = db()->prepare('SELECT role, status FROM users WHERE id = :id LIMIT 1');
        $stmt->bindValue(':id', $accountId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $cache[$cacheKey] = is_array($row) ? array(
            'role' => (string) ($row['role'] ?? ''),
            'status' => (string) ($row['status'] ?? ''),
        ) : null;
    } catch (PDOException $e) {
        error_log('Iro Komik auth status lookup failed: ' . $e->getMessage());
        return null;
    }

    return $cache[$cacheKey];
}

function rotate_csrf_token(): string
{
    start_app_session();
    $token = bin2hex(random_bytes(32));
    $_SESSION['_csrf_token'] = $token;

    return $token;
}

function csrf_token(): string
{
    start_app_session();

    $existing = $_SESSION['_csrf_token'] ?? '';
    if (!is_string($existing) || strlen($existing) < 32) {
        return rotate_csrf_token();
    }

    return $existing;
}

function verify_csrf(?string $token): bool
{
    start_app_session();

    if ($token === null || $token === '') {
        return false;
    }

    $stored = $_SESSION['_csrf_token'] ?? '';
    if (!is_string($stored) || $stored === '') {
        return false;
    }

    return hash_equals($stored, $token);
}

function current_user(): ?array
{
    start_app_session();

    $user = $_SESSION['user'] ?? null;
    if (!is_array($user)) {
        return null;
    }

    $userId = (int) ($user['id'] ?? 0);
    if ($userId <= 0 || ($user['role'] ?? '') !== 'user' || ($user['status'] ?? '') !== 'active') {
        unset($_SESSION['user']);
        return null;
    }

    $live = _fetch_live_auth_status($userId);
    if ($live === null || $live['status'] !== 'active' || $live['role'] !== 'user') {
        unset($_SESSION['user']);
        return null;
    }

    return $user;
}

function current_admin(): ?array
{
    start_app_session();

    $admin = $_SESSION['admin'] ?? null;
    if (!is_array($admin)) {
        return null;
    }

    $adminId = (int) ($admin['id'] ?? 0);
    $sessionRole = (string) ($admin['role'] ?? '');
    if (
        $adminId <= 0
        || !in_array($sessionRole, array('admin', 'super_admin'), true)
        || ($admin['status'] ?? '') !== 'active'
    ) {
        unset($_SESSION['admin']);
        return null;
    }

    $live = _fetch_live_auth_status($adminId);
    if (
        $live === null
        || $live['status'] !== 'active'
        || !in_array($live['role'], array('admin', 'super_admin'), true)
        || $live['role'] !== $sessionRole
    ) {
        unset($_SESSION['admin']);
        return null;
    }

    return $admin;
}

function login_user_session(array $user): bool
{
    if ((int) ($user['id'] ?? 0) <= 0 || ($user['role'] ?? '') !== 'user' || ($user['status'] ?? '') !== 'active') {
        return false;
    }

    start_app_session();
    regenerate_session_safely();
    reset_auth_cache();
    rotate_csrf_token();
    $_SESSION['user'] = sanitize_session_account($user);

    return true;
}

function login_admin_session(array $admin): bool
{
    $role = (string) ($admin['role'] ?? '');
    if ((int) ($admin['id'] ?? 0) <= 0 || !in_array($role, array('admin', 'super_admin'), true) || ($admin['status'] ?? '') !== 'active') {
        return false;
    }

    start_app_session();
    regenerate_session_safely();
    reset_auth_cache();
    rotate_csrf_token();
    $_SESSION['admin'] = sanitize_session_account($admin);

    return true;
}

function logout_user_session(): void
{
    start_app_session();
    unset($_SESSION['user']);
    regenerate_session_safely();
    reset_auth_cache();
    rotate_csrf_token();
}

function logout_admin_session(): void
{
    start_app_session();
    unset($_SESSION['admin']);
    regenerate_session_safely();
    reset_auth_cache();
    rotate_csrf_token();
}

function require_user_api(): array
{
    $user = current_user();
    if ($user === null) {
        json_response(array(
            'ok' => false,
            'error' => 'Silakan masuk terlebih dahulu.',
        ), 401);
    }

    return $user;
}

function can_access_admin(?array $admin, bool $superOnly = false): bool
{
    if ($admin === null) {
        return false;
    }

    if ((int) ($admin['id'] ?? 0) <= 0 || ($admin['status'] ?? '') !== 'active') {
        return false;
    }

    $role = (string) ($admin['role'] ?? '');
    if ($superOnly) {
        return $role === 'super_admin';
    }

    return in_array($role, array('admin', 'super_admin'), true);
}

function check_admin_access(bool $superOnly = false): ?array
{
    $admin = current_admin();

    return can_access_admin($admin, $superOnly) ? $admin : null;
}

function require_admin(bool $superOnly = false): array
{
    $admin = current_admin();
    if ($admin === null) {
        if (!headers_sent()) {
            header('Location: ' . base_url('admin/login.php'));
        }
        exit;
    }

    if (!can_access_admin($admin, $superOnly)) {
        if (!headers_sent()) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
        }
        echo '403 Forbidden: Akses khusus Super Admin.';
        exit;
    }

    return $admin;
}

function is_maintenance_active(): bool
{
    return get_setting('maintenance_mode', '0') === '1';
}
