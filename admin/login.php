<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/helpers.php';
require_once dirname(__DIR__) . '/config/auth.php';

start_app_session();

$requiredKey = trim((string) (iro_config()['admin_login_key'] ?? ''));
$providedKey = isset($_GET['key']) && is_string($_GET['key'])
    ? trim($_GET['key'])
    : (isset($_POST['key']) && is_string($_POST['key']) ? trim($_POST['key']) : '');

if ($requiredKey !== '' && ($providedKey === '' || !hash_equals($requiredKey, $providedKey))) {
    if (!headers_sent()) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
    }
    echo '403 Forbidden: Kunci akses panel admin tidak valid.';
    exit;
}

if (current_admin() !== null) {
    header('Location: ' . base_url('admin/index.php'));
    exit;
}

$error = '';
$identifier = '';

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    $csrf = isset($_POST['_csrf']) && is_string($_POST['_csrf']) ? $_POST['_csrf'] : '';
    $identifier = trim((string) ($_POST['identifier'] ?? ''));
    $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';

    if (!verify_csrf($csrf)) {
        http_response_code(403);
        $error = 'Token keamanan CSRF tidak valid. Muat ulang halaman.';
    } elseif ($identifier === '' || $password === '') {
        http_response_code(422);
        $error = 'Username/email dan password wajib diisi.';
    } else {
        $stmt = db()->prepare(
            'SELECT id, username, display_name, email, password_hash, role, status, avatar_path, banner_path, iro_xp'
            . ' FROM users'
            . ' WHERE username = :id_user OR email = :id_email'
            . ' LIMIT 1'
        );
        $stmt->bindValue(':id_user', $identifier, PDO::PARAM_STR);
        $stmt->bindValue(':id_email', strtolower($identifier), PDO::PARAM_STR);
        $stmt->execute();
        $account = $stmt->fetch(PDO::FETCH_ASSOC);

        $isValidStaff = is_array($account)
            && password_verify($password, (string) ($account['password_hash'] ?? ''))
            && in_array((string) ($account['role'] ?? ''), array('admin', 'super_admin'), true)
            && (string) ($account['status'] ?? '') === 'active';

        if (!$isValidStaff || !login_admin_session($account)) {
            http_response_code(403);
            $error = 'Kredensial tidak valid atau akun tidak memiliki izin panel admin.';
        } else {
            header('Location: ' . base_url('admin/index.php'));
            exit;
        }
    }
}

if (!headers_sent()) {
    header('Content-Type: text/html; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
}
?><!doctype html>
<html lang="id" data-mode="dark" data-theme="main">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <meta name="theme-color" content="#13171b">
  <title>Login Panel Admin | Iro Komik</title>
  <link rel="icon" type="image/png" href="<?php echo e(asset_url('assets/img/favicon.png')); ?>">
  <link rel="stylesheet" href="<?php echo e(asset_url('assets/css/themes.css')); ?>">
  <link rel="stylesheet" href="<?php echo e(asset_url('assets/css/app.css')); ?>">
  <link rel="stylesheet" href="<?php echo e(asset_url('assets/css/admin.css')); ?>">
</head>
<body class="admin-body">
  <main class="login-shell">
    <section class="login-card" aria-labelledby="adminLoginHeading">
      <div style="margin-bottom:18px;">
        <img src="<?php echo e(asset_url('assets/img/logo-dark.png')); ?>" alt="Iro Komik" style="height:32px;width:auto;display:block;margin-bottom:10px;" width="133" height="32">
        <h1 id="adminLoginHeading" style="margin:0;font-size:1.18rem;">Login Panel Admin</h1>
        <div class="muted" style="font-size:0.8rem;margin-top:2px;">Akses terisolasi khusus Admin &amp; Super Admin</div>
      </div>

      <?php if ($error !== ''): ?>
        <div class="admin-alert is-error" role="alert"><?php echo e($error); ?></div>
      <?php endif; ?>

      <form method="post" action="<?php echo e(base_url('admin/login.php')); ?>">
        <input type="hidden" name="_csrf" value="<?php echo e(csrf_token()); ?>">
        <?php if ($requiredKey !== ''): ?>
          <input type="hidden" name="key" value="<?php echo e($providedKey); ?>">
        <?php endif; ?>
        <div class="field">
          <label for="adminIdentifier">Username atau Email</label>
          <input class="input" type="text" id="adminIdentifier" name="identifier" value="<?php echo e($identifier); ?>" autocomplete="username" required>
        </div>
        <div class="field">
          <label for="adminPassword">Password</label>
          <input class="input" type="password" id="adminPassword" name="password" autocomplete="current-password" required>
        </div>
        <button type="submit" class="btn btn-primary btn-block" style="margin-top:8px;">Masuk ke Panel Admin</button>
      </form>
    </section>
  </main>
</body>
</html>
