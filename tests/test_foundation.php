<?php

declare(strict_types=1);

function foundation_root(): string
{
    return dirname(__DIR__);
}

function load_foundation_files(): void
{
    $root = foundation_root();
    $required = array(
        $root . '/config/env.example.php',
        $root . '/config/env.php',
        $root . '/config/database.php',
        $root . '/config/helpers.php',
        $root . '/config/auth.php',
    );
    foreach ($required as $path) {
        assert_true(is_file($path), 'Missing required file: ' . $path);
    }

    require_once $root . '/config/database.php';
    require_once $root . '/config/helpers.php';
    require_once $root . '/config/auth.php';
}

function test_php7_constraints_and_config_loading(): void
{
    load_foundation_files();
    $root = foundation_root();

    $purePhpFiles = array(
        $root . '/config/env.example.php',
        $root . '/config/env.php',
        $root . '/config/database.php',
        $root . '/config/helpers.php',
        $root . '/config/auth.php',
        $root . '/tests/run_tests.php',
    );

    $forbiddenPatterns = array(
        'closing php tag' => '?' . '>',
        'legacy mysql extension' => 'mysql' . '_',
        'asp tag' => '<' . '%',
        'short echo tag' => '<' . '?=',
        'php8 str_contains' => 'str_' . 'contains(',
        'php8 str_starts_with' => 'str_' . 'starts_with(',
        'php8 str_ends_with' => 'str_' . 'ends_with(',
        'php8 match expr' => 'ma' . 'tch (',
        'php8 match expr tight' => 'ma' . 'tch(',
    );

    foreach ($purePhpFiles as $file) {
        $src = file_get_contents($file);
        assert_true(is_string($src), 'Could not read ' . $file);
        assert_same(0, strpos($src, '<?php'), 'File must start with <?php: ' . basename($file));
        foreach ($forbiddenPatterns as $label => $needle) {
            assert_false(
                strpos($src, $needle) !== false,
                'Forbidden ' . $label . ' found in ' . basename($file)
            );
        }
    }

    $cfg = iro_config();
    $expectedKeys = array(
        'db_host',
        'db_port',
        'db_name',
        'db_test_name',
        'db_user',
        'db_pass',
        'base_url',
        'admin_login_key',
        'app_env',
    );
    foreach ($expectedKeys as $key) {
        assert_true(array_key_exists($key, $cfg), 'Config missing key: ' . $key);
    }

    $pdo1 = db();
    $pdo2 = db();
    assert_true($pdo1 instanceof PDO, 'db() must return PDO');
    assert_same($pdo1, $pdo2, 'db() should reuse singleton connection');
    assert_same(PDO::ERRMODE_EXCEPTION, $pdo1->getAttribute(PDO::ATTR_ERRMODE));
    assert_same(PDO::FETCH_ASSOC, $pdo1->getAttribute(PDO::ATTR_DEFAULT_FETCH_MODE));
    assert_false((bool) $pdo1->getAttribute(PDO::ATTR_EMULATE_PREPARES), 'PDO::ATTR_EMULATE_PREPARES must be disabled');
    $nativeCheck = $pdo1->prepare('SELECT ? + 1 AS val');
    $nativeCheck->execute(array(41));
    assert_equals(42, $nativeCheck->fetchColumn());
    $intStmt = $pdo1->prepare('SELECT CAST(1 AS SIGNED)');
    $intStmt->execute();
    assert_same(1, $intStmt->fetchColumn(), 'Native prepares should return integer column as int');

    $pdo3 = db(true);
    assert_true($pdo1 !== $pdo3, 'db(true) should reset connection');

    $dbName = (string) $pdo3->query('SELECT DATABASE()')->fetchColumn();
    assert_same('iro_komik_test', $dbName, 'IRO_DB_NAME override must route to iro_komik_test');

    $charset = (string) $pdo3->query("SHOW VARIABLES LIKE 'character_set_client'")->fetchColumn(1);
    assert_contains('utf8mb4', $charset, 'PDO connection charset must be utf8mb4');

    $authSrc = file_get_contents($root . '/config/auth.php');
    assert_true(is_string($authSrc), 'Could not read config/auth.php');
    assert_contains("base_url('admin/login.php')", $authSrc, 'require_admin must redirect via base_url');
    assert_contains("PHP_SAPI === 'cli'", $authSrc, 'headers_sent fallback must be scoped to CLI');
    assert_contains('error_log(', $authSrc, 'Non-CLI headers_sent must log diagnostic error');
}

function test_helpers_escaping_slug_and_formatters(): void
{
    load_foundation_files();

    assert_same('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;', e('<script>alert("x")</script>'));
    assert_same('', e(null));
    assert_same('Iro&#039;s Komik', e("Iro's Komik"));

    assert_same('ichi-si-penyihir', slugify('Ichi si Penyihir!'));
    assert_same('solo-leveling-ragnarok', slugify('  Solo   Leveling: Ragnarok  '));
    assert_same('re-zero-starting-life', slugify('Re:Zero - Starting Life'));
    assert_same('untitled', slugify('!!!'));

    assert_same(1, compare_chapter_numbers(10.5, 10.0));
    assert_same(-1, compare_chapter_numbers(10.0, 10.5));
    assert_same(0, compare_chapter_numbers(10.0, 10.0));

    $chapters = array(10.5, 2.0, 10.0, 1.5, 100.0);
    usort($chapters, 'compare_chapter_numbers');
    assert_same(array(1.5, 2.0, 10.0, 10.5, 100.0), $chapters);

    assert_same('10', format_chapter_number(10.00));
    assert_same('10.5', format_chapter_number(10.50));
    assert_same('10.25', format_chapter_number(10.25));
    assert_same('0', format_chapter_number(0.0));

    assert_same('950', format_compact_number(950));
    assert_same('1.7K', format_compact_number(1700));
    assert_same('124.4K', format_compact_number(124400));
    assert_same('1M', format_compact_number(1000000));
    assert_same('1.5M', format_compact_number(1500000));

    assert_contains('Baru saja', time_ago_id(date('Y-m-d H:i:s', time() - 10)));
    assert_contains('menit yang lalu', time_ago_id(date('Y-m-d H:i:s', time() - 300)));
    assert_contains('jam yang lalu', time_ago_id(date('Y-m-d H:i:s', time() - 7200)));
    assert_contains('hari yang lalu', time_ago_id(date('Y-m-d H:i:s', time() - 172800)));

    $rootUrl = rtrim(base_url(''), '/');
    assert_same($rootUrl . '/browse.php?sort=latest', base_url('/browse.php?sort=latest'));
    assert_same($rootUrl . '/comic.php', base_url('comic.php'));

    $tmpDir = sys_get_temp_dir();
    $fakeFile = tempnam($tmpDir, 'iro_fake_');
    $realPngFile = tempnam($tmpDir, 'iro_png_');
    assert_true($fakeFile !== false && $realPngFile !== false, 'Could not create temp files');

    file_put_contents($fakeFile, '<?php echo "evil";');
    $tinyPng = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
        true
    );
    assert_true(is_string($tinyPng), 'Failed to decode PNG fixture');
    file_put_contents($realPngFile, $tinyPng);

    try {
        $noFileRes = validate_image_upload(array('error' => UPLOAD_ERR_NO_FILE), 1024 * 1024);
        assert_false($noFileRes['ok'], 'Missing file must fail validation');

        $fakeRes = validate_image_upload(
            array(
                'name' => 'cover.jpg',
                'tmp_name' => $fakeFile,
                'size' => filesize($fakeFile),
                'error' => UPLOAD_ERR_OK,
            ),
            1024 * 1024
        );
        assert_false($fakeRes['ok'], 'PHP file disguised as .jpg must fail MIME check');

        $badExtRes = validate_image_upload(
            array(
                'name' => 'shell.php',
                'tmp_name' => $realPngFile,
                'size' => filesize($realPngFile),
                'error' => UPLOAD_ERR_OK,
            ),
            1024 * 1024
        );
        assert_false($badExtRes['ok'], 'Disallowed extension must fail validation');

        $oversizeRes = validate_image_upload(
            array(
                'name' => 'cover.png',
                'tmp_name' => $realPngFile,
                'size' => 5000,
                'error' => UPLOAD_ERR_OK,
            ),
            100
        );
        assert_false($oversizeRes['ok'], 'Oversized image must fail validation');

        $validRes = validate_image_upload(
            array(
                'name' => 'cover.png',
                'tmp_name' => $realPngFile,
                'size' => filesize($realPngFile),
                'error' => UPLOAD_ERR_OK,
            ),
            1024 * 1024
        );
        assert_true($validRes['ok'], 'Valid PNG image must pass validation');
        assert_same('image/png', $validRes['mime']);
        assert_same('png', $validRes['ext']);

        $malformedRes = validate_image_upload(
            array(
                'name' => array('a.png'),
                'tmp_name' => array($realPngFile),
                'size' => array(10),
                'error' => UPLOAD_ERR_OK,
            ),
            1024 * 1024
        );
        assert_false($malformedRes['ok'], 'Malformed array file fields must fail cleanly');

        $nonNumericSizeRes = validate_image_upload(
            array(
                'name' => 'cover.png',
                'tmp_name' => $realPngFile,
                'size' => array(10),
                'error' => UPLOAD_ERR_OK,
            ),
            1024 * 1024
        );
        assert_false($nonNumericSizeRes['ok'], 'Malformed array size must fail cleanly');

        $notUploadedRes = validate_image_upload(
            array(
                'name' => 'cover.png',
                'tmp_name' => $realPngFile,
                'size' => filesize($realPngFile),
                'error' => UPLOAD_ERR_OK,
            ),
            1024 * 1024,
            true
        );
        assert_false($notUploadedRes['ok'], 'Strict uploaded-file check must reject non-POST temp file');
    } finally {
        @unlink($fakeFile);
        @unlink($realPngFile);
    }
}

function test_csrf_generation_and_verification(): void
{
    load_foundation_files();
    start_app_session();
    unset($_SESSION['_csrf_token']);

    $token1 = csrf_token();
    $token2 = csrf_token();
    assert_true(strlen($token1) >= 64, 'CSRF token must be at least 64 hex chars');
    assert_same($token1, $token2, 'CSRF token should remain stable within session');

    assert_true(verify_csrf($token1), 'Valid CSRF token must verify');
    assert_false(verify_csrf('invalid-token'), 'Wrong CSRF token must fail');
    assert_false(verify_csrf(''), 'Empty CSRF token must fail');
    assert_false(verify_csrf(null), 'Null CSRF token must fail');
}

function test_role_session_isolation_and_super_admin_gate(): void
{
    load_foundation_files();
    start_app_session();
    unset($_SESSION['user'], $_SESSION['admin']);
    reset_auth_cache();

    $pdo = db();
    $sfx = bin2hex(random_bytes(4));
    $insertedIds = array();

    $insertAccount = static function (string $prefix, string $role, string $status = 'active') use ($pdo, $sfx, &$insertedIds): array {
        $username = 'fnd_' . $prefix . '_' . $sfx;
        $email = $username . '@example.test';
        $stmt = $pdo->prepare(
            'INSERT INTO users (username, display_name, email, password_hash, role, status, iro_xp)
             VALUES (:u, :d, :e, :p, :r, :s, 50)'
        );
        $stmt->execute(array(
            ':u' => $username,
            ':d' => 'Display ' . $prefix,
            ':e' => $email,
            ':p' => password_hash('TestPass123!', PASSWORD_DEFAULT),
            ':r' => $role,
            ':s' => $status,
        ));
        $id = (int) $pdo->lastInsertId();
        $insertedIds[] = $id;

        return array(
            'id' => $id,
            'username' => $username,
            'display_name' => 'Display ' . $prefix,
            'email' => $email,
            'password_hash' => 'secret-hash',
            'role' => $role,
            'status' => $status,
            'avatar_path' => '',
            'banner_path' => '',
            'iro_xp' => 50,
        );
    };

    try {
        $regularUser = $insertAccount('reader', 'user', 'active');
        $bannedUser = $insertAccount('banned_u', 'user', 'banned');
        $adminUser = $insertAccount('mod', 'admin', 'active');
        $bannedAdmin = $insertAccount('banned_a', 'admin', 'banned');
        $superAdmin = $insertAccount('super', 'super_admin', 'active');

        assert_false(login_user_session($adminUser), 'login_user_session must reject admin role');
        assert_false(login_user_session($superAdmin), 'login_user_session must reject super_admin role');
        assert_false(login_user_session($bannedUser), 'login_user_session must reject banned user');
        assert_false(login_user_session(array_merge($regularUser, array('id' => 0))), 'login_user_session must reject id <= 0');
        assert_false(login_admin_session(array_merge($adminUser, array('id' => 0))), 'login_admin_session must reject id <= 0');
        assert_null(current_user(), 'current_user must stay null after rejected logins');

        $_SESSION['user'] = array_merge($regularUser, array('id' => 0));
        assert_null(current_user(), 'current_user must reject tampered id <= 0');
        $_SESSION['admin'] = array_merge($adminUser, array('id' => 0));
        assert_null(current_admin(), 'current_admin must reject tampered id <= 0');
        unset($_SESSION['user'], $_SESSION['admin']);

        $csrfBeforeUserLogin = csrf_token();
        assert_true(login_user_session($regularUser), 'login_user_session must accept active user');
        $csrfAfterUserLogin = csrf_token();
        assert_true($csrfAfterUserLogin !== $csrfBeforeUserLogin, 'login_user_session must rotate CSRF token');

        $curUser = current_user();
        assert_not_null($curUser);
        assert_same($regularUser['username'], $curUser['username']);
        assert_false(array_key_exists('password_hash', $curUser), 'Session user must omit password_hash');
        assert_null(current_admin(), 'User login must not populate admin session');

        assert_false(login_admin_session($regularUser), 'login_admin_session must reject regular user');
        assert_false(login_admin_session($bannedAdmin), 'login_admin_session must reject banned admin');
        assert_not_null(current_user(), 'Rejected admin login must not erase user session');

        $csrfBeforeAdminLogin = csrf_token();
        assert_true(login_admin_session($adminUser), 'login_admin_session must accept active admin');
        $csrfAfterAdminLogin = csrf_token();
        assert_true($csrfAfterAdminLogin !== $csrfBeforeAdminLogin, 'login_admin_session must rotate CSRF token');

        $curAdmin = current_admin();
        assert_not_null($curAdmin);
        assert_same('admin', $curAdmin['role']);
        assert_false(array_key_exists('password_hash', $curAdmin), 'Session admin must omit password_hash');

        $csrfBeforeUserLogout = csrf_token();
        logout_user_session();
        assert_true(csrf_token() !== $csrfBeforeUserLogout, 'logout_user_session must rotate CSRF token');
        assert_null(current_user(), 'Admin session must never bleed into current_user()');
        assert_not_null(current_admin(), 'logout_user_session must preserve admin session');

        assert_false(can_access_admin(null, false));
        assert_false(can_access_admin($regularUser, false));
        assert_false(can_access_admin($bannedAdmin, false));
        assert_true(can_access_admin($adminUser, false));
        assert_false(can_access_admin($adminUser, true), 'Admin must be denied super_admin gate');
        assert_true(can_access_admin($superAdmin, true), 'Super admin must pass super_admin gate');

        assert_not_null(check_admin_access(false), 'Admin passes non-super check');
        assert_null(check_admin_access(true), 'Admin fails super-only check');

        assert_true(login_admin_session($superAdmin), 'login_admin_session must accept active super_admin');
        assert_not_null(check_admin_access(true), 'Super admin passes super-only check');

        assert_true(login_user_session($regularUser));
        $csrfBeforeAdminLogout = csrf_token();
        logout_admin_session();
        assert_true(csrf_token() !== $csrfBeforeAdminLogout, 'logout_admin_session must rotate CSRF token');
        assert_null(current_admin(), 'logout_admin_session must clear admin session');
        assert_not_null(current_user(), 'logout_admin_session must preserve user session');

        logout_user_session();
        assert_null(current_user());
    } finally {
        unset($_SESSION['user'], $_SESSION['admin']);
        reset_auth_cache();
        foreach ($insertedIds as $uid) {
            $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(array(':id' => $uid));
        }
    }
}

function test_banned_session_revocation(): void
{
    load_foundation_files();
    start_app_session();
    unset($_SESSION['user'], $_SESSION['admin']);
    reset_auth_cache();

    $pdo = db();
    $sfx = bin2hex(random_bytes(4));
    $ids = array();

    try {
        $ins = $pdo->prepare(
            'INSERT INTO users (username, display_name, email, password_hash, role, status, iro_xp)
             VALUES (:u, :d, :e, :p, :r, \'active\', 0)'
        );
        $ins->execute(array(
            ':u' => 'rev_u_' . $sfx,
            ':d' => 'Revoke User',
            ':e' => 'rev_u_' . $sfx . '@example.test',
            ':p' => password_hash('RevPass123!', PASSWORD_DEFAULT),
            ':r' => 'user',
        ));
        $userId = (int) $pdo->lastInsertId();
        $ids[] = $userId;

        $ins->execute(array(
            ':u' => 'rev_a_' . $sfx,
            ':d' => 'Revoke Admin',
            ':e' => 'rev_a_' . $sfx . '@example.test',
            ':p' => password_hash('RevPass123!', PASSWORD_DEFAULT),
            ':r' => 'super_admin',
        ));
        $adminId = (int) $pdo->lastInsertId();
        $ids[] = $adminId;

        assert_true(login_user_session(array(
            'id' => $userId,
            'username' => 'rev_u_' . $sfx,
            'display_name' => 'Revoke User',
            'email' => 'rev_u_' . $sfx . '@example.test',
            'role' => 'user',
            'status' => 'active',
        )));
        assert_true(login_admin_session(array(
            'id' => $adminId,
            'username' => 'rev_a_' . $sfx,
            'display_name' => 'Revoke Admin',
            'email' => 'rev_a_' . $sfx . '@example.test',
            'role' => 'super_admin',
            'status' => 'active',
        )));
        assert_not_null(current_user(), 'Active user session must be valid before ban');
        assert_not_null(current_admin(), 'Active admin session must be valid before ban');

        // Ban user -> next request (fresh auth cache) must immediately revoke $_SESSION['user']
        $pdo->prepare("UPDATE users SET status = 'banned' WHERE id = :id")->execute(array(':id' => $userId));
        reset_auth_cache();
        assert_null(current_user(), 'Banning user must immediately invalidate current_user()');
        assert_false(isset($_SESSION['user']), 'Invalidated user session must unset $_SESSION[user]');
        assert_not_null(current_admin(), 'Banning user must not affect active admin session');

        // Ban admin -> must immediately revoke $_SESSION['admin']
        $pdo->prepare("UPDATE users SET status = 'banned' WHERE id = :id")->execute(array(':id' => $adminId));
        reset_auth_cache();
        assert_null(current_admin(), 'Banning admin must immediately invalidate current_admin()');
        assert_false(isset($_SESSION['admin']), 'Invalidated admin session must unset $_SESSION[admin]');

        // Reactivate admin, log in as super_admin, then demote role in DB -> must invalidate stale super_admin session
        $pdo->prepare("UPDATE users SET status = 'active' WHERE id = :id")->execute(array(':id' => $adminId));
        assert_true(login_admin_session(array(
            'id' => $adminId,
            'username' => 'rev_a_' . $sfx,
            'display_name' => 'Revoke Admin',
            'email' => 'rev_a_' . $sfx . '@example.test',
            'role' => 'super_admin',
            'status' => 'active',
        )));
        assert_not_null(current_admin());
        $pdo->prepare("UPDATE users SET role = 'admin' WHERE id = :id")->execute(array(':id' => $adminId));
        reset_auth_cache();
        assert_null(current_admin(), 'Demoting super_admin role in DB must invalidate stale super_admin session');
        assert_false(isset($_SESSION['admin']), 'Demoted admin session must unset $_SESSION[admin]');
    } finally {
        unset($_SESSION['user'], $_SESSION['admin']);
        reset_auth_cache();
        foreach ($ids as $uid) {
            $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(array(':id' => $uid));
        }
    }
}

function test_schema_tables_constraints_and_settings(): void
{
    load_foundation_files();
    $pdo = db();

    $expectedTables = array(
        'users',
        'user_titles',
        'title_missions',
        'genres',
        'tags',
        'formats',
        'comics',
        'comic_genres',
        'comic_tags',
        'comic_formats',
        'comic_trackers',
        'chapters',
        'chapter_pages',
        'user_follows',
        'user_ratings',
        'reading_history',
        'reading_queue',
        'user_comic_notes',
        'comic_views_log',
        'collections',
        'collection_items',
        'collection_likes',
        'reviews',
        'review_votes',
        'comments',
        'comment_votes',
        'community_posts',
        'community_post_votes',
        'community_polls',
        'community_poll_options',
        'community_poll_votes',
        'notifications',
        'announcement_reads',
        'reports',
        'contact_messages',
        'site_settings',
    );

    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    assert_same(36, count($tables), 'Schema must define exactly 36 tables');
    foreach ($expectedTables as $tableName) {
        assert_true(in_array($tableName, $tables, true), 'Missing table: ' . $tableName);
    }

    $contentRatingCol = $pdo->query(
        "SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'comics' AND COLUMN_NAME = 'content_rating'"
    )->fetchColumn();
    assert_same("enum('safe','suggestive','erotica')", (string) $contentRatingCol);

    $roleCol = $pdo->query(
        "SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'role'"
    )->fetchColumn();
    assert_same("enum('user','admin','super_admin')", (string) $roleCol);

    $viewsIndexes = $pdo->query('SHOW INDEX FROM comic_views_log')->fetchAll(PDO::FETCH_ASSOC);
    $indexCols = array();
    foreach ($viewsIndexes as $idx) {
        $indexCols[$idx['Key_name']][(int) $idx['Seq_in_index']] = $idx['Column_name'];
    }
    $hasComicViewed = false;
    $hasUserViewed = false;
    foreach ($indexCols as $cols) {
        ksort($cols);
        $list = array_values($cols);
        if ($list === array('comic_id', 'viewed_at')) {
            $hasComicViewed = true;
        }
        if ($list === array('user_id', 'viewed_at')) {
            $hasUserViewed = true;
        }
    }
    assert_true($hasComicViewed, 'comic_views_log needs index (comic_id, viewed_at)');
    assert_true($hasUserViewed, 'comic_views_log needs index (user_id, viewed_at)');

    $stmt = $pdo->prepare(
        'INSERT INTO site_settings (setting_key, setting_value) VALUES (:k, :v) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    $stmt->execute(array(':k' => 'maintenance_mode', ':v' => '1'));
    get_all_settings(true);
    assert_same('1', get_setting('maintenance_mode', '0'));
    assert_true(is_maintenance_active(), 'is_maintenance_active must return true when maintenance_mode=1');

    $stmt->execute(array(':k' => 'maintenance_mode', ':v' => '0'));
    get_all_settings(true);
    assert_false(is_maintenance_active(), 'is_maintenance_active must return false when maintenance_mode=0');
    assert_same('fallback', get_setting('__nonexistent_key__', 'fallback'));

    $pdo->prepare('DELETE FROM site_settings WHERE setting_key = :k')->execute(array(':k' => 'maintenance_mode'));
    get_all_settings(true);

    $uploadsRoot = foundation_root() . '/uploads';
    foreach (array('comics', 'covers', 'avatars', 'banners', 'ads', 'seed') as $dir) {
        assert_true(is_file($uploadsRoot . '/' . $dir . '/.gitkeep'), 'Missing uploads/' . $dir . '/.gitkeep');
    }
}
