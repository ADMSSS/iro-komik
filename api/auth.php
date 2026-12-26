<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/helpers.php';
require_once dirname(__DIR__) . '/config/auth.php';
require_once dirname(__DIR__) . '/models/GamificationModel.php';
require_once dirname(__DIR__) . '/models/NotificationModel.php';
require_once dirname(__DIR__) . '/models/UserLibraryModel.php';

if (!function_exists('iro_api_result')) {
    function iro_api_result(int $status, bool $ok, array $data = array(), string $error = ''): array
    {
        $payload = $ok
            ? array('ok' => true, 'data' => $data)
            : array('ok' => false, 'error' => $error);

        return array('status' => $status, 'payload' => $payload);
    }
}

if (!function_exists('iro_api_read_input')) {
    function iro_api_read_input(string $method): array
    {
        if ($method === 'GET') {
            return is_array($_GET) ? $_GET : array();
        }

        $input = is_array($_POST) ? $_POST : array();
        $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
        $rawBody = file_get_contents('php://input');
        if (is_string($rawBody) && trim($rawBody) !== '') {
            if (strpos($contentType, 'application/json') !== false || substr(ltrim($rawBody), 0, 1) === '{') {
                $decoded = json_decode($rawBody, true);
                if (is_array($decoded)) {
                    $input = array_merge($input, $decoded);
                }
            }
        }

        return $input;
    }
}

if (!function_exists('iro_api_extract_csrf')) {
    function iro_api_extract_csrf(array $input): string
    {
        if (isset($input['_csrf']) && is_string($input['_csrf']) && $input['_csrf'] !== '') {
            return $input['_csrf'];
        }
        if (isset($input['_csrf_token']) && is_string($input['_csrf_token']) && $input['_csrf_token'] !== '') {
            return $input['_csrf_token'];
        }
        $header = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

        return is_string($header) ? trim($header) : '';
    }
}

if (!function_exists('iro_api_strlen')) {
    function iro_api_strlen(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    }
}

function iro_api_rotate_csrf(): string
{
    start_app_session();
    $token = bin2hex(random_bytes(32));
    $_SESSION['_csrf_token'] = $token;

    return $token;
}

function iro_api_auth_session_summary(?array $user): array
{
    if ($user === null) {
        return array(
            'user' => null,
            'unread_notifications' => array('comic' => 0, 'community' => 0, 'total' => 0),
            'queue_count' => 0,
        );
    }

    $uid = (int) ($user['id'] ?? 0);
    $unread = NotificationModel::getUnreadCounts($uid);
    $queue = UserLibraryModel::getQueue($uid);

    return array(
        'user' => sanitize_session_account($user),
        'unread_notifications' => $unread,
        'queue_count' => count($queue),
    );
}

function iro_api_auth_handle(string $method, array $input): array
{
    $method = strtoupper(trim($method));
    if (!in_array($method, array('GET', 'POST'), true)) {
        return iro_api_result(405, false, array(), 'Metode HTTP tidak diizinkan.');
    }

    $action = strtolower(trim((string) ($input['action'] ?? ($method === 'GET' ? 'me' : ''))));

    try {
        if ($method === 'GET') {
            if ($action !== 'me') {
                return iro_api_result(400, false, array(), 'Aksi tidak valid.');
            }

            $summary = iro_api_auth_session_summary(current_user());
            $summary['csrf_token'] = csrf_token();

            return iro_api_result(200, true, $summary);
        }

        if (!verify_csrf(iro_api_extract_csrf($input))) {
            return iro_api_result(403, false, array(), 'Token keamanan CSRF tidak valid.');
        }

        if ($action === 'me') {
            $summary = iro_api_auth_session_summary(current_user());
            $summary['csrf_token'] = csrf_token();

            return iro_api_result(200, true, $summary);
        }

        if ($action === 'logout') {
            logout_user_session();
            $newCsrf = iro_api_rotate_csrf();

            return iro_api_result(200, true, array(
                'logged_out' => true,
                'csrf_token' => $newCsrf,
            ));
        }

        if ($action === 'login') {
            $identifier = trim((string) ($input['identifier'] ?? ($input['email'] ?? ($input['username'] ?? ''))));
            $password = (string) ($input['password'] ?? '');

            if ($identifier === '' || $password === '') {
                return iro_api_result(422, false, array(), 'Email/username dan kata sandi wajib diisi.');
            }

            $stmt = db()->prepare(
                'SELECT id, username, display_name, email, password_hash, role, status, avatar_path, banner_path, iro_xp
                 FROM users
                 WHERE email = :id_email OR username = :id_user
                 LIMIT 1'
            );
            $stmt->bindValue(':id_email', $identifier, PDO::PARAM_STR);
            $stmt->bindValue(':id_user', $identifier, PDO::PARAM_STR);
            $stmt->execute();
            $account = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($account === false || !password_verify($password, (string) $account['password_hash'])) {
                return iro_api_result(401, false, array(), 'Email/username atau kata sandi salah.');
            }

            if ((string) $account['role'] !== 'user') {
                return iro_api_result(403, false, array(), 'Akun ini tidak dapat masuk melalui portal publik.');
            }

            if ((string) $account['status'] !== 'active') {
                return iro_api_result(403, false, array(), 'Akun Anda sedang dinonaktifkan.');
            }

            if (!login_user_session($account)) {
                return iro_api_result(403, false, array(), 'Tidak dapat membuat sesi untuk akun ini.');
            }

            $newCsrf = iro_api_rotate_csrf();
            $summary = iro_api_auth_session_summary(current_user());
            $summary['csrf_token'] = $newCsrf;

            return iro_api_result(200, true, $summary);
        }

        if ($action === 'register') {
            $displayName = trim((string) ($input['display_name'] ?? ''));
            $username = trim((string) ($input['username'] ?? ''));
            $email = strtolower(trim((string) ($input['email'] ?? '')));
            $password = (string) ($input['password'] ?? '');

            $nameLen = iro_api_strlen($displayName);
            if ($nameLen < 2 || $nameLen > 100) {
                return iro_api_result(422, false, array(), 'Nama tampilan harus terdiri dari 2 sampai 100 karakter.');
            }

            if (preg_match('/^[a-zA-Z0-9_.-]{3,30}$/', $username) !== 1) {
                return iro_api_result(422, false, array(), 'Username harus 3–30 karakter (huruf, angka, _, ., atau -).');
            }

            if ($email === '' || strlen($email) > 180 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                return iro_api_result(422, false, array(), 'Alamat email tidak valid.');
            }

            $pwLen = strlen($password);
            if ($pwLen < 6 || $pwLen > 255) {
                return iro_api_result(422, false, array(), 'Kata sandi minimal 6 karakter.');
            }

            if (
                array_key_exists('password_confirm', $input)
                && $input['password_confirm'] !== null
                && !hash_equals($password, (string) $input['password_confirm'])
            ) {
                return iro_api_result(422, false, array(), 'Konfirmasi kata sandi tidak cocok.');
            }

            $pdo = db();
            $chk = $pdo->prepare('SELECT id, username, email FROM users WHERE username = :u OR email = :e LIMIT 1');
            $chk->bindValue(':u', $username, PDO::PARAM_STR);
            $chk->bindValue(':e', $email, PDO::PARAM_STR);
            $chk->execute();
            $existing = $chk->fetch(PDO::FETCH_ASSOC);

            if ($existing !== false) {
                if (strtolower((string) $existing['username']) === strtolower($username)) {
                    return iro_api_result(409, false, array(), 'Username sudah digunakan.');
                }
                return iro_api_result(409, false, array(), 'Email sudah terdaftar.');
            }

            $hash = password_hash($password, PASSWORD_DEFAULT);
            $ins = $pdo->prepare(
                'INSERT INTO users (username, display_name, email, password_hash, role, status, iro_xp)
                 VALUES (:u, :d, :e, :p, :r, :s, 0)'
            );
            $ins->bindValue(':u', $username, PDO::PARAM_STR);
            $ins->bindValue(':d', $displayName, PDO::PARAM_STR);
            $ins->bindValue(':e', $email, PDO::PARAM_STR);
            $ins->bindValue(':p', $hash, PDO::PARAM_STR);
            $ins->bindValue(':r', 'user', PDO::PARAM_STR);
            $ins->bindValue(':s', 'active', PDO::PARAM_STR);
            $ins->execute();

            $newUserId = (int) $pdo->lastInsertId();
            $titles = GamificationModel::syncTitles($newUserId);

            $account = array(
                'id' => $newUserId,
                'username' => $username,
                'display_name' => $displayName,
                'email' => $email,
                'role' => 'user',
                'status' => 'active',
                'avatar_path' => '',
                'banner_path' => '',
                'iro_xp' => 0,
            );
            login_user_session($account);

            $newCsrf = iro_api_rotate_csrf();
            $summary = iro_api_auth_session_summary(current_user());
            $summary['csrf_token'] = $newCsrf;
            $summary['titles'] = $titles;

            return iro_api_result(201, true, $summary);
        }
    } catch (PDOException $e) {
        if ($action === 'register' && (string) $e->getCode() === '23000') {
            return iro_api_result(409, false, array(), 'Username atau email sudah terdaftar.');
        }
        error_log('Iro Komik API [auth]: ' . $e->getMessage());
        return iro_api_result(500, false, array(), 'Terjadi kesalahan pada server.');
    }

    return iro_api_result(400, false, array(), 'Aksi autentikasi tidak dikenal.');
}

$scriptFilename = isset($_SERVER['SCRIPT_FILENAME']) ? (string) $_SERVER['SCRIPT_FILENAME'] : '';
if ($scriptFilename !== '' && realpath(__FILE__) === realpath($scriptFilename)) {
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $input = iro_api_read_input($method);
    $result = iro_api_auth_handle($method, $input);
    json_response($result['payload'], $result['status']);
}
