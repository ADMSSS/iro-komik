<?php

declare(strict_types=1);

function api_test_root(): string
{
    return dirname(__DIR__);
}

function api_test_load_all(): void
{
    $root = api_test_root();
    require_once $root . '/config/database.php';
    require_once $root . '/config/helpers.php';
    require_once $root . '/config/auth.php';

    $endpoints = array(
        'auth.php',
        'search.php',
        'library.php',
        'queue.php',
        'comic_tabs.php',
        'collections.php',
        'community.php',
        'notifications.php',
        'report.php',
    );
    foreach ($endpoints as $file) {
        $path = $root . '/api/' . $file;
        assert_true(is_file($path), 'Missing API endpoint: ' . $path);
        require_once $path;
    }
}

function api_test_reset_session(): void
{
    start_app_session();
    $_SESSION = array();
    unset($_SERVER['HTTP_X_CSRF_TOKEN']);
    reset_auth_cache();
}

function api_test_make_csrf(): string
{
    start_app_session();
    $token = csrf_token();
    return $token;
}

function api_test_create_user(string $suffix, string $role = 'user', string $password = 'Secret123!'): array
{
    $pdo = db();
    $username = 'apitest_' . $suffix;
    $email = $username . '@example.test';
    $hash = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $pdo->prepare(
        'INSERT INTO users (username, display_name, email, password_hash, role, status, iro_xp)
         VALUES (:u, :d, :e, :p, :r, :s, 0)'
    );
    $stmt->bindValue(':u', $username, PDO::PARAM_STR);
    $stmt->bindValue(':d', 'API Test ' . $suffix, PDO::PARAM_STR);
    $stmt->bindValue(':e', $email, PDO::PARAM_STR);
    $stmt->bindValue(':p', $hash, PDO::PARAM_STR);
    $stmt->bindValue(':r', $role, PDO::PARAM_STR);
    $stmt->bindValue(':s', 'active', PDO::PARAM_STR);
    $stmt->execute();

    return array(
        'id' => (int) $pdo->lastInsertId(),
        'username' => $username,
        'display_name' => 'API Test ' . $suffix,
        'email' => $email,
        'password' => $password,
        'role' => $role,
        'status' => 'active',
    );
}

function api_test_create_comic_with_chapters(string $suffix, int $chapterCount = 2): array
{
    $pdo = db();
    $slug = 'apitest-comic-' . $suffix;
    $stmt = $pdo->prepare(
        'INSERT INTO comics (slug, title, alt_titles, synopsis, cover_path, type, status, content_rating, demographic, release_year, author, artist)
         VALUES (:slug, :title, :alt, :syn, :cover, :type, :status, :cr, :demo, :yr, :author, :artist)'
    );
    $stmt->bindValue(':slug', $slug, PDO::PARAM_STR);
    $stmt->bindValue(':title', 'Komik API Test ' . $suffix, PDO::PARAM_STR);
    $stmt->bindValue(':alt', 'Alt API ' . $suffix, PDO::PARAM_STR);
    $stmt->bindValue(':syn', 'Sinopsis komik untuk uji kontrak API.', PDO::PARAM_STR);
    $stmt->bindValue(':cover', 'uploads/covers/test.jpg', PDO::PARAM_STR);
    $stmt->bindValue(':type', 'manhwa', PDO::PARAM_STR);
    $stmt->bindValue(':status', 'releasing', PDO::PARAM_STR);
    $stmt->bindValue(':cr', 'safe', PDO::PARAM_STR);
    $stmt->bindValue(':demo', 'shounen', PDO::PARAM_STR);
    $stmt->bindValue(':yr', 2025, PDO::PARAM_INT);
    $stmt->bindValue(':author', 'Author API', PDO::PARAM_STR);
    $stmt->bindValue(':artist', 'Artist API', PDO::PARAM_STR);
    $stmt->execute();
    $comicId = (int) $pdo->lastInsertId();

    $chapterIds = array();
    $chStmt = $pdo->prepare(
        'INSERT INTO chapters (comic_id, chapter_number, title, views_count, published_at)
         VALUES (:cid, :num, :title, 0, NOW())'
    );
    for ($i = 1; $i <= $chapterCount; $i++) {
        $chStmt->bindValue(':cid', $comicId, PDO::PARAM_INT);
        $chStmt->bindValue(':num', number_format((float) $i, 2, '.', ''), PDO::PARAM_STR);
        $chStmt->bindValue(':title', 'Bab ' . $i, PDO::PARAM_STR);
        $chStmt->execute();
        $chapterIds[] = (int) $pdo->lastInsertId();
    }

    return array(
        'comic_id' => $comicId,
        'slug' => $slug,
        'title' => 'Komik API Test ' . $suffix,
        'chapter_ids' => $chapterIds,
    );
}

function api_test_cleanup_ids(array $userIds, array $comicIds, array $collectionIds = array(), array $postIds = array()): void
{
    $pdo = db();
    foreach ($collectionIds as $colId) {
        $pdo->prepare('DELETE FROM comments WHERE target_type = \'collection\' AND target_id = :id')
            ->execute(array(':id' => (int) $colId));
        $pdo->prepare('DELETE FROM collections WHERE id = :id')->execute(array(':id' => (int) $colId));
    }
    foreach ($postIds as $postId) {
        $pdo->prepare('DELETE FROM comments WHERE target_type = \'post\' AND target_id = :id')
            ->execute(array(':id' => (int) $postId));
        $pdo->prepare('DELETE FROM community_posts WHERE id = :id')->execute(array(':id' => (int) $postId));
    }
    foreach ($comicIds as $comicId) {
        $pdo->prepare('DELETE FROM comments WHERE target_type = \'comic\' AND target_id = :id')
            ->execute(array(':id' => (int) $comicId));
        $pdo->prepare('DELETE FROM comics WHERE id = :id')->execute(array(':id' => (int) $comicId));
    }
    foreach ($userIds as $userId) {
        $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(array(':id' => (int) $userId));
    }
}

function test_api_files_php7_constraints(): void
{
    api_test_load_all();
    $root = api_test_root();

    $files = array(
        $root . '/api/auth.php',
        $root . '/api/search.php',
        $root . '/api/library.php',
        $root . '/api/queue.php',
        $root . '/api/comic_tabs.php',
        $root . '/api/collections.php',
        $root . '/api/community.php',
        $root . '/api/notifications.php',
        $root . '/api/report.php',
    );

    $forbidden = array(
        'closing php tag' => '?' . '>',
        'legacy mysql' => 'mysql' . '_',
        'asp tag' => '<' . '%',
        'short echo tag' => '<' . '?=',
        'str_contains' => 'str_' . 'contains(',
        'str_starts_with' => 'str_' . 'starts_with(',
        'str_ends_with' => 'str_' . 'ends_with(',
        'nullsafe operator' => '?->',
    );

    foreach ($files as $file) {
        $src = file_get_contents($file);
        assert_true(is_string($src), 'Could not read ' . $file);
        assert_same(0, strpos($src, '<?php'), 'Must start with <?php: ' . basename($file));
        foreach ($forbidden as $label => $needle) {
            assert_false(strpos($src, $needle) !== false, 'Forbidden ' . $label . ' in ' . basename($file));
        }
        assert_false(
            preg_match('/(?<![a-zA-Z0-9_])ma' . 'tch\s*\(/', $src) === 1,
            'Forbidden PHP 8 match expression in ' . basename($file)
        );
        assert_contains('SCRIPT_FILENAME', $src, basename($file) . ' must guard direct execution for CLI testability');
        $pdoPos = strpos($src, 'catch (PDOException');
        assert_true($pdoPos !== false, basename($file) . ' must catch PDOException');
        $rtPos = strpos($src, 'catch (RuntimeException');
        if ($rtPos !== false) {
            assert_true($pdoPos < $rtPos, basename($file) . ' must catch PDOException before RuntimeException');
        }
    }

    $commonSrc = file_get_contents($root . '/api/_common.php');
    assert_true(is_string($commonSrc), 'Missing api/_common.php');
    assert_same(0, strpos($commonSrc, '<?php'), 'api/_common.php must start with <?php');
    assert_false(strpos($commonSrc, '?' . '>') !== false, 'api/_common.php must omit closing PHP tag');
}

function test_api_maintenance_mode_returns_503(): void
{
    api_test_load_all();
    api_test_reset_session();

    $pdo = db();
    $prev = $pdo->query("SELECT setting_value FROM site_settings WHERE setting_key = 'maintenance_mode' LIMIT 1")->fetchColumn();

    try {
        $pdo->prepare(
            "INSERT INTO site_settings (setting_key, setting_value) VALUES ('maintenance_mode', '1')
             ON DUPLICATE KEY UPDATE setting_value = '1'"
        )->execute();
        get_all_settings(true);

        $expectedMsg = 'Situs sedang dalam pemeliharaan. Silakan coba lagi nanti.';
        $checks = array(
            'auth' => iro_api_auth_handle('GET', array('action' => 'me')),
            'search' => iro_api_search_handle('GET', array('q' => 'komik')),
            'library' => iro_api_library_handle('POST', array('action' => 'share', 'comic_id' => 1)),
            'queue' => iro_api_queue_handle('GET', array()),
            'comic_tabs' => iro_api_comic_tabs_handle('GET', array('tab' => 'chapters', 'comic_id' => 1)),
            'collections' => iro_api_collections_handle('GET', array('id' => 1)),
            'community' => iro_api_community_handle('POST', array('action' => 'vote_post')),
            'notifications' => iro_api_notifications_handle('GET', array()),
            'report' => iro_api_report_handle('POST', array('comic_id' => 1)),
        );

        foreach ($checks as $name => $res) {
            assert_same(503, $res['status'], 'API ' . $name . ' must return HTTP 503 during maintenance');
            assert_false($res['payload']['ok'], 'API ' . $name . ' payload ok must be false during maintenance');
            assert_same($expectedMsg, (string) ($res['payload']['error'] ?? ''), 'API ' . $name . ' must return maintenance message');
        }
    } finally {
        if ($prev === false) {
            $pdo->prepare("DELETE FROM site_settings WHERE setting_key = 'maintenance_mode'")->execute();
        } else {
            $pdo->prepare("UPDATE site_settings SET setting_value = :v WHERE setting_key = 'maintenance_mode'")
                ->execute(array(':v' => (string) $prev));
        }
        get_all_settings(true);
    }
}

function test_api_auth_contracts(): void
{
    api_test_load_all();
    api_test_reset_session();

    $suffix = bin2hex(random_bytes(4));
    $userIds = array();
    $admin = api_test_create_user('adm_' . $suffix, 'admin', 'AdminPass123!');
    $super = api_test_create_user('sup_' . $suffix, 'super_admin', 'SuperPass123!');
    $userIds[] = $admin['id'];
    $userIds[] = $super['id'];

    // Ensure starter active-account mission exists regardless of test run order
    db()->exec(
        "INSERT IGNORE INTO title_missions (code, label, description, tier, condition_type, condition_target, threshold, is_active)
         VALUES ('early_reader', 'Pembaca Awal', 'Aktif sebagai pembaca terdaftar di Iro Komik.', 'common', 'account_active', '', 1, 1)"
    );

    try {
        $csrf = api_test_make_csrf();

        // Missing CSRF rejected with 403
        $badCsrf = iro_api_auth_handle('POST', array(
            'action' => 'login',
            'identifier' => $admin['username'],
            'password' => $admin['password'],
        ));
        assert_same(403, $badCsrf['status'], 'Missing CSRF must return 403');
        assert_false($badCsrf['payload']['ok']);

        // Empty password_confirm must be rejected (422), not bypassed
        $emptyConfirm = iro_api_auth_handle('POST', array(
            'action' => 'register',
            '_csrf' => $csrf,
            'display_name' => 'Test Mismatch',
            'username' => 'mis_' . $suffix,
            'email' => 'mis_' . $suffix . '@example.test',
            'password' => 'Reader123!',
            'password_confirm' => '',
        ));
        assert_same(422, $emptyConfirm['status'], 'Empty password_confirm must be rejected with 422');

        // Register new user with role spoof attempt -> must force role=user
        $regUsername = 'reg_' . $suffix;
        $regEmail = $regUsername . '@example.test';
        $reg = iro_api_auth_handle('POST', array(
            'action' => 'register',
            '_csrf' => $csrf,
            'display_name' => 'Pembaca Baru',
            'username' => $regUsername,
            'email' => $regEmail,
            'password' => 'Reader123!',
            'role' => 'super_admin',
        ));
        assert_same(201, $reg['status'], 'Register must return 201');
        assert_true($reg['payload']['ok']);
        assert_same('user', $reg['payload']['data']['user']['role'], 'Register must force role=user');
        $regUserId = (int) $reg['payload']['data']['user']['id'];
        $userIds[] = $regUserId;
        assert_true(!empty($reg['payload']['data']['csrf_token']), 'Register must return csrf_token');
        $csrf = (string) $reg['payload']['data']['csrf_token'];

        // Duplicate register must return 409
        $dupReg = iro_api_auth_handle('POST', array(
            'action' => 'register',
            '_csrf' => $csrf,
            'display_name' => 'Duplikat',
            'username' => $regUsername,
            'email' => 'dup_' . $regEmail,
            'password' => 'Reader123!',
        ));
        assert_same(409, $dupReg['status'], 'Duplicate username register must return 409');

        // Initial title unlocked
        $titleCount = (int) db()->query('SELECT COUNT(*) FROM user_titles WHERE user_id = ' . $regUserId)->fetchColumn();
        assert_true($titleCount >= 1, 'Register must unlock initial Gelar');

        // me returns active user + unread_notifications + queue_count
        $me = iro_api_auth_handle('GET', array('action' => 'me'));
        assert_same(200, $me['status']);
        assert_same($regUserId, (int) $me['payload']['data']['user']['id']);
        assert_true(isset($me['payload']['data']['unread_notifications']['total']));
        assert_same(0, (int) $me['payload']['data']['queue_count']);

        // Admin session isolation during user logout
        $_SESSION['admin'] = array('id' => $admin['id'], 'role' => 'admin', 'status' => 'active');
        $logout = iro_api_auth_handle('POST', array('action' => 'logout', '_csrf' => $csrf));
        assert_same(200, $logout['status']);
        assert_null(current_user(), 'User session must be cleared after logout');
        assert_not_null(current_admin(), 'Admin session must stay intact after user logout');
        $csrf = (string) $logout['payload']['data']['csrf_token'];

        // Header X-CSRF-Token support + admin login rejected 403
        $_SERVER['HTTP_X_CSRF_TOKEN'] = $csrf;
        $adminLogin = iro_api_auth_handle('POST', array(
            'action' => 'login',
            'identifier' => $admin['email'],
            'password' => $admin['password'],
        ));
        assert_same(403, $adminLogin['status'], 'Admin login on public api/auth.php must be rejected with 403');
        assert_false($adminLogin['payload']['ok']);
        assert_false(stripos($adminLogin['payload']['error'], 'admin') !== false, '403 message must be generic');
        assert_null(current_user(), 'Admin must not receive public user session');

        $superLogin = iro_api_auth_handle('POST', array(
            'action' => 'login',
            'identifier' => $super['username'],
            'password' => $super['password'],
        ));
        assert_same(403, $superLogin['status'], 'Super admin login on public api/auth.php must be rejected with 403');

        // Normal user login succeeds and rotates CSRF
        $oldCsrf = $csrf;
        $login = iro_api_auth_handle('POST', array(
            'action' => 'login',
            'identifier' => $regEmail,
            'password' => 'Reader123!',
        ));
        assert_same(200, $login['status']);
        assert_true($login['payload']['ok']);
        assert_same($regUserId, (int) $login['payload']['data']['user']['id']);
        assert_true($login['payload']['data']['csrf_token'] !== $oldCsrf, 'Login must rotate CSRF token');
    } finally {
        api_test_reset_session();
        api_test_cleanup_ids($userIds, array());
    }
}

function test_api_search_contract(): void
{
    api_test_load_all();
    $suffix = bin2hex(random_bytes(4));
    $comic = api_test_create_comic_with_chapters('srch_' . $suffix, 1);

    try {
        $badMethod = iro_api_search_handle('POST', array('q' => $comic['title']));
        assert_same(405, $badMethod['status']);

        $empty = iro_api_search_handle('GET', array('q' => '   '));
        assert_same(200, $empty['status']);
        assert_same(0, count($empty['payload']['data']['items']));

        $found = iro_api_search_handle('GET', array('q' => $suffix));
        assert_same(200, $found['status']);
        assert_true($found['payload']['ok']);
        assert_true(count($found['payload']['data']['items']) >= 1);
        assert_same($comic['comic_id'], (int) $found['payload']['data']['items'][0]['id']);
        assert_false(array_key_exists('users', $found['payload']['data']), 'Search must not include Users tab');
    } finally {
        api_test_cleanup_ids(array(), array($comic['comic_id']));
    }
}

function test_api_library_contracts(): void
{
    api_test_load_all();
    api_test_reset_session();
    $suffix = bin2hex(random_bytes(4));
    $user = api_test_create_user('lib_' . $suffix);
    $comic = api_test_create_comic_with_chapters('lib_' . $suffix, 2);

    try {
        $csrf = api_test_make_csrf();

        // CSRF rejected without token
        $noCsrf = iro_api_library_handle('POST', array('action' => 'share', 'comic_id' => $comic['comic_id']));
        assert_same(403, $noCsrf['status']);

        // Share allowed without login (with CSRF)
        $share = iro_api_library_handle('POST', array(
            'action' => 'share',
            '_csrf' => $csrf,
            'comic_id' => $comic['comic_id'],
        ));
        assert_same(200, $share['status']);
        assert_same(1, (int) $share['payload']['data']['shares_count']);

        // Follow requires login
        $guestFollow = iro_api_library_handle('POST', array(
            'action' => 'follow',
            '_csrf' => $csrf,
            'comic_id' => $comic['comic_id'],
            'folder' => 'reading',
        ));
        assert_same(401, $guestFollow['status']);

        login_user_session($user);
        $csrf = api_test_make_csrf();

        $follow = iro_api_library_handle('POST', array(
            'action' => 'follow',
            '_csrf' => $csrf,
            'comic_id' => $comic['comic_id'],
            'folder' => 'marinating',
        ));
        assert_same(200, $follow['status']);
        assert_true($follow['payload']['data']['following']);
        assert_same('marinating', $follow['payload']['data']['folder_status']);

        $notify = iro_api_library_handle('POST', array(
            'action' => 'toggle_notify',
            '_csrf' => $csrf,
            'comic_id' => $comic['comic_id'],
        ));
        assert_same(200, $notify['status']);
        assert_false($notify['payload']['data']['notify_enabled']);

        $badRate = iro_api_library_handle('POST', array(
            'action' => 'rate',
            '_csrf' => $csrf,
            'comic_id' => $comic['comic_id'],
            'score' => 6,
        ));
        assert_same(422, $badRate['status']);

        $rate = iro_api_library_handle('POST', array(
            'action' => 'rate',
            '_csrf' => $csrf,
            'comic_id' => $comic['comic_id'],
            'score' => 5,
        ));
        assert_same(200, $rate['status']);
        assert_equals(10.0, $rate['payload']['data']['avg_rating']);

        $note = iro_api_library_handle('POST', array(
            'action' => 'save_note',
            '_csrf' => $csrf,
            'comic_id' => $comic['comic_id'],
            'note' => 'Lanjut bab 2 besok malam.',
        ));
        assert_same(200, $note['status']);
        assert_true($note['payload']['data']['saved']);

        $prog = iro_api_library_handle('POST', array(
            'action' => 'read_progress',
            '_csrf' => $csrf,
            'comic_id' => $comic['comic_id'],
            'chapter_id' => $comic['chapter_ids'][0],
            'last_page' => 4,
            'completed' => true,
        ));
        assert_same(200, $prog['status']);
        assert_true($prog['payload']['data']['saved']);

        $unfollow = iro_api_library_handle('POST', array(
            'action' => 'follow',
            '_csrf' => $csrf,
            'comic_id' => $comic['comic_id'],
            'folder' => null,
        ));
        assert_same(200, $unfollow['status']);
        assert_false($unfollow['payload']['data']['following']);
    } finally {
        api_test_reset_session();
        api_test_cleanup_ids(array($user['id']), array($comic['comic_id']));
    }
}

function test_api_queue_contracts(): void
{
    api_test_load_all();
    api_test_reset_session();
    $suffix = bin2hex(random_bytes(4));
    $user = api_test_create_user('q_' . $suffix);
    $comic = api_test_create_comic_with_chapters('q_' . $suffix, 32);

    try {
        $csrf = api_test_make_csrf();
        assert_same(401, iro_api_queue_handle('GET', array())['status']);
        assert_same(403, iro_api_queue_handle('POST', array('action' => 'clear'))['status']);

        login_user_session($user);
        $csrf = api_test_make_csrf();

        // Mark first chapter read and add latest chapter
        UserLibraryModel::recordReadProgress($user['id'], $comic['comic_id'], $comic['chapter_ids'][0], 1, true);

        $addLatest = iro_api_queue_handle('POST', array(
            'action' => 'add',
            '_csrf' => $csrf,
            'latest_comic_id' => $comic['comic_id'],
        ));
        assert_same(200, $addLatest['status']);
        assert_same(1, (int) $addLatest['payload']['data']['added']);
        assert_same(29, (int) $addLatest['payload']['data']['remaining_slots']);

        // Modal picker list returns is_read and in_queue flags
        $picker = iro_api_queue_handle('GET', array('comic_id' => $comic['comic_id']));
        assert_same(200, $picker['status']);
        assert_same(32, count($picker['payload']['data']['chapters']));
        assert_true($picker['payload']['data']['chapters'][0]['is_read']);
        assert_true($picker['payload']['data']['chapters'][31]['in_queue']);

        // Add all 32 chapters -> cap at 30
        $addBatch = iro_api_queue_handle('POST', array(
            'action' => 'add',
            '_csrf' => $csrf,
            'chapter_ids' => $comic['chapter_ids'],
        ));
        assert_same(200, $addBatch['status']);
        assert_same(30, (int) $addBatch['payload']['data']['total']);
        assert_same(0, (int) $addBatch['payload']['data']['remaining_slots']);
        assert_true((int) $addBatch['payload']['data']['skipped_cap'] >= 2);

        $remove = iro_api_queue_handle('POST', array(
            'action' => 'remove',
            '_csrf' => $csrf,
            'chapter_id' => $comic['chapter_ids'][0],
        ));
        assert_same(200, $remove['status']);
        assert_true($remove['payload']['data']['removed']);
        assert_same(29, (int) $remove['payload']['data']['total']);

        $next = iro_api_queue_handle('POST', array(
            'action' => 'next',
            '_csrf' => $csrf,
            'current_chapter_id' => $comic['chapter_ids'][1],
        ));
        assert_same(200, $next['status']);
        assert_not_null($next['payload']['data']['next_item']);
        assert_contains('queue=1', (string) $next['payload']['data']['next_url']);

        $clear = iro_api_queue_handle('POST', array('action' => 'clear', '_csrf' => $csrf));
        assert_same(200, $clear['status']);
        assert_same(0, (int) $clear['payload']['data']['total']);
        assert_same(30, (int) $clear['payload']['data']['remaining_slots']);
    } finally {
        api_test_reset_session();
        api_test_cleanup_ids(array($user['id']), array($comic['comic_id']));
    }
}

function test_api_comic_tabs_contracts(): void
{
    api_test_load_all();
    api_test_reset_session();
    $suffix = bin2hex(random_bytes(4));
    $user = api_test_create_user('tab_' . $suffix);
    $comic = api_test_create_comic_with_chapters('tab_' . $suffix, 2);

    try {
        $csrf = api_test_make_csrf();
        assert_same(403, iro_api_comic_tabs_handle('POST', array('action' => 'add_comment'))['status']);

        $chapters = iro_api_comic_tabs_handle('GET', array(
            'tab' => 'chapters',
            'comic_id' => $comic['comic_id'],
            'order' => 'desc',
            'page' => 1,
        ));
        assert_same(200, $chapters['status']);
        assert_same(2, count($chapters['payload']['data']['items']));
        assert_false(array_key_exists('created_by', $chapters['payload']['data']['items'][0]), 'Chapter list must omit uploader');

        login_user_session($user);
        $csrf = api_test_make_csrf();

        $saveRev = iro_api_comic_tabs_handle('POST', array(
            'action' => 'save_review',
            '_csrf' => $csrf,
            'comic_id' => $comic['comic_id'],
            'verdict' => 'recommended',
            'score' => 9,
            'body' => 'Alur cerita solid dan ilustrasi rapi.',
            'praise_tags' => array('Alur Kuat', 'Seni Bagus'),
            'is_spoiler' => false,
        ));
        assert_same(200, $saveRev['status']);
        $reviewId = (int) $saveRev['payload']['data']['review']['id'];
        assert_same(1, (int) $saveRev['payload']['data']['summary']['recommended_count']);

        $voteRev = iro_api_comic_tabs_handle('POST', array(
            'action' => 'vote_review',
            '_csrf' => $csrf,
            'review_id' => $reviewId,
            'is_helpful' => true,
        ));
        assert_same(200, $voteRev['status']);
        assert_same(1, (int) $voteRev['payload']['data']['helpful_yes']);

        $getRevs = iro_api_comic_tabs_handle('GET', array('tab' => 'reviews', 'comic_id' => $comic['comic_id']));
        assert_same(200, $getRevs['status']);
        assert_same(1, (int) $getRevs['payload']['data']['summary']['total']);
        assert_same(1, count($getRevs['payload']['data']['reviews']['items']));

        $addCom = iro_api_comic_tabs_handle('POST', array(
            'action' => 'add_comment',
            '_csrf' => $csrf,
            'target_type' => 'comic',
            'target_id' => $comic['comic_id'],
            'body' => 'Bab pertama mantap ||ada kejutan||.',
        ));
        assert_same(201, $addCom['status']);
        $commentId = (int) $addCom['payload']['data']['comment_id'];
        assert_true($commentId > 0);

        $voteCom = iro_api_comic_tabs_handle('POST', array(
            'action' => 'vote_comment',
            '_csrf' => $csrf,
            'comment_id' => $commentId,
            'vote' => 1,
        ));
        assert_same(200, $voteCom['status']);
        assert_same(1, (int) $voteCom['payload']['data']['likes_count']);

        $getComs = iro_api_comic_tabs_handle('GET', array(
            'tab' => 'comments',
            'target_type' => 'comic',
            'target_id' => $comic['comic_id'],
        ));
        assert_same(200, $getComs['status']);
        assert_same(1, count($getComs['payload']['data']['items']));
    } finally {
        api_test_reset_session();
        api_test_cleanup_ids(array($user['id']), array($comic['comic_id']));
    }
}

function test_api_collections_contracts(): void
{
    api_test_load_all();
    api_test_reset_session();
    $suffix = bin2hex(random_bytes(4));
    $user = api_test_create_user('col_' . $suffix);
    $comic = api_test_create_comic_with_chapters('col_' . $suffix, 1);
    $collectionIds = array();

    try {
        $csrf = api_test_make_csrf();
        assert_same(403, iro_api_collections_handle('POST', array('action' => 'create', 'title' => 'X'))['status']);
        assert_same(401, iro_api_collections_handle('GET', array('comic_id' => $comic['comic_id']))['status']);

        login_user_session($user);
        $csrf = api_test_make_csrf();

        // Create with invalid comic_id must fail 404 and leave NO orphan collection
        $beforeCols = (int) db()->query('SELECT COUNT(*) FROM collections WHERE user_id = ' . $user['id'])->fetchColumn();
        $badCreate = iro_api_collections_handle('POST', array(
            'action' => 'create',
            '_csrf' => $csrf,
            'title' => 'Orphan Check',
            'comic_id' => 999999999,
        ));
        assert_same(404, $badCreate['status'], 'Create collection with invalid comic_id must return 404');
        $afterCols = (int) db()->query('SELECT COUNT(*) FROM collections WHERE user_id = ' . $user['id'])->fetchColumn();
        assert_same($beforeCols, $afterCols, 'Failed collection create must leave no orphan row');

        $create = iro_api_collections_handle('POST', array(
            'action' => 'create',
            '_csrf' => $csrf,
            'title' => 'Favorit Akhir Pekan',
            'description' => 'Daftar bacaan santai',
            'is_public' => false,
        ));
        assert_same(201, $create['status']);
        $colId = (int) $create['payload']['data']['id'];
        $collectionIds[] = $colId;

        // Update omitting is_public must preserve existing private visibility (false)
        $updateKeepPrivate = iro_api_collections_handle('POST', array(
            'action' => 'update',
            '_csrf' => $csrf,
            'collection_id' => $colId,
            'title' => 'Favorit Akhir Pekan Privat',
            'description' => 'Tetap privat',
        ));
        assert_same(200, $updateKeepPrivate['status']);
        assert_false($updateKeepPrivate['payload']['data']['collection']['is_public'], 'Update omitting is_public must preserve false');

        $update = iro_api_collections_handle('POST', array(
            'action' => 'update',
            '_csrf' => $csrf,
            'collection_id' => $colId,
            'title' => 'Favorit Akhir Pekan v2',
            'description' => 'Updated',
            'is_public' => true,
        ));
        assert_same(200, $update['status']);
        assert_true($update['payload']['data']['collection']['is_public']);

        $toggle = iro_api_collections_handle('POST', array(
            'action' => 'toggle_item',
            '_csrf' => $csrf,
            'collection_id' => $colId,
            'comic_id' => $comic['comic_id'],
        ));
        assert_same(200, $toggle['status']);
        assert_true($toggle['payload']['data']['in_collection']);

        $dropdown = iro_api_collections_handle('GET', array('comic_id' => $comic['comic_id']));
        assert_same(200, $dropdown['status']);
        assert_true($dropdown['payload']['data']['collections'][0]['has_comic']);

        $like = iro_api_collections_handle('POST', array(
            'action' => 'toggle_like',
            '_csrf' => $csrf,
            'collection_id' => $colId,
        ));
        assert_same(200, $like['status']);
        assert_true($like['payload']['data']['liked']);

        $del = iro_api_collections_handle('POST', array(
            'action' => 'delete',
            '_csrf' => $csrf,
            'collection_id' => $colId,
        ));
        assert_same(200, $del['status']);
        assert_true($del['payload']['data']['deleted']);
        $collectionIds = array();
    } finally {
        api_test_reset_session();
        api_test_cleanup_ids(array($user['id']), array($comic['comic_id']), $collectionIds);
    }
}

function test_api_community_contracts(): void
{
    api_test_load_all();
    api_test_reset_session();
    $suffix = bin2hex(random_bytes(4));
    $user = api_test_create_user('comm_' . $suffix);
    $comic = api_test_create_comic_with_chapters('comm_' . $suffix, 1);
    $postIds = array();

    try {
        assert_same(405, iro_api_community_handle('GET', array())['status']);
        assert_same(403, iro_api_community_handle('POST', array('action' => 'create_post'))['status']);

        login_user_session($user);
        $csrf = api_test_make_csrf();

        // Announcement MUST be rejected for public users
        $ann = iro_api_community_handle('POST', array(
            'action' => 'create_post',
            '_csrf' => $csrf,
            'category' => 'announcement',
            'title' => 'Coba Announcement',
            'body' => 'Tidak boleh lolos',
        ));
        assert_same(403, $ann['status'], 'Public api/community.php must reject announcement');

        $post = iro_api_community_handle('POST', array(
            'action' => 'create_post',
            '_csrf' => $csrf,
            'category' => 'theory',
            'title' => 'Teori Akhir Musim',
            'body' => 'Bagaimana menurut kalian?',
            'comic_id' => $comic['comic_id'],
            'poll_question' => 'Siapa antagonis utama?',
            'poll_options' => array('Karakter A', 'Karakter B'),
        ));
        assert_same(201, $post['status']);
        $postId = (int) $post['payload']['data']['post_id'];
        $postIds[] = $postId;
        $poll = $post['payload']['data']['post']['poll'];
        assert_not_null($poll);

        $votePost = iro_api_community_handle('POST', array(
            'action' => 'vote_post',
            '_csrf' => $csrf,
            'post_id' => $postId,
            'vote' => 1,
        ));
        assert_same(200, $votePost['status']);
        assert_same(1, (int) $votePost['payload']['data']['upvotes_count']);

        $votePoll = iro_api_community_handle('POST', array(
            'action' => 'vote_poll',
            '_csrf' => $csrf,
            'poll_id' => (int) $poll['poll_id'],
            'option_id' => (int) $poll['options'][0]['id'],
        ));
        assert_same(200, $votePoll['status']);
        assert_same(1, (int) $votePoll['payload']['data']['total_votes']);

        $dupPoll = iro_api_community_handle('POST', array(
            'action' => 'vote_poll',
            '_csrf' => $csrf,
            'poll_id' => (int) $poll['poll_id'],
            'option_id' => (int) $poll['options'][1]['id'],
        ));
        assert_same(409, $dupPoll['status']);
    } finally {
        api_test_reset_session();
        api_test_cleanup_ids(array($user['id']), array($comic['comic_id']), array(), $postIds);
    }
}

function test_api_notifications_and_report_contracts(): void
{
    api_test_load_all();
    api_test_reset_session();
    $suffix = bin2hex(random_bytes(4));
    $user = api_test_create_user('nr_' . $suffix);
    $comic = api_test_create_comic_with_chapters('nr_' . $suffix, 1);

    try {
        assert_same(401, iro_api_notifications_handle('GET', array())['status']);
        assert_same(403, iro_api_notifications_handle('POST', array('action' => 'mark_all_read'))['status']);
        assert_same(403, iro_api_report_handle('POST', array('comic_id' => $comic['comic_id'], 'reason' => 'Rusak'))['status']);

        $n1 = NotificationModel::notifyUser($user['id'], 'comic', 'Update Bab', 'Bab 1 rilis', 'read.php?chapter_id=1');
        $n2 = NotificationModel::notifyUser($user['id'], 'community', 'Balasan', 'Ada balasan baru', 'community.php?post=1');

        login_user_session($user);
        $csrf = api_test_make_csrf();

        $listComic = iro_api_notifications_handle('GET', array('tab' => 'comic', 'unread_only' => '1'));
        assert_same(200, $listComic['status']);
        assert_same(1, count($listComic['payload']['data']['items']));
        assert_same(1, (int) $listComic['payload']['data']['counts']['comic']);

        $markOne = iro_api_notifications_handle('POST', array(
            'action' => 'mark_one_read',
            '_csrf' => $csrf,
            'notification_id' => $n1,
        ));
        assert_same(200, $markOne['status']);
        assert_same(0, (int) $markOne['payload']['data']['counts']['comic']);

        $markAll = iro_api_notifications_handle('POST', array(
            'action' => 'mark_all_read',
            '_csrf' => $csrf,
            'tab' => 'community',
        ));
        assert_same(200, $markAll['status']);
        assert_same(0, (int) $markAll['payload']['data']['counts']['total']);
        assert_true($n2 > 0);

        // Report > 1000 chars rejected
        $tooLong = iro_api_report_handle('POST', array(
            '_csrf' => $csrf,
            'comic_id' => $comic['comic_id'],
            'reason' => 'Gambar rusak',
            'details' => str_repeat('a', 1001),
        ));
        assert_same(422, $tooLong['status']);

        $rep = iro_api_report_handle('POST', array(
            '_csrf' => $csrf,
            'comic_id' => $comic['comic_id'],
            'chapter_id' => $comic['chapter_ids'][0],
            'reason' => 'Halaman terpotong',
            'details' => 'Halaman 3 terpotong di bagian bawah.',
        ));
        assert_same(201, $rep['status']);
        assert_same('open', $rep['payload']['data']['status']);
    } finally {
        api_test_reset_session();
        api_test_cleanup_ids(array($user['id']), array($comic['comic_id']));
    }
}

function test_frontend_assets_budget_and_tokens(): void
{
    $root = api_test_root();
    $cssFiles = array(
        $root . '/assets/css/themes.css',
        $root . '/assets/css/app.css',
        $root . '/assets/css/mobile.css',
    );
    $jsFiles = array(
        $root . '/assets/js/theme.js',
        $root . '/assets/js/app.js',
        $root . '/assets/js/carousel.js',
        $root . '/assets/js/context-queue.js',
        $root . '/assets/js/comic-detail.js',
        $root . '/assets/js/reader.js',
        $root . '/assets/js/mobile-nav.js',
    );

    $combined = '';
    foreach (array_merge($cssFiles, $jsFiles) as $file) {
        assert_true(is_file($file), 'Missing asset file: ' . $file);
        $content = file_get_contents($file);
        assert_true(is_string($content) && strlen($content) > 50, 'Asset file too small/empty: ' . basename($file));
        $combined .= $content . "\n";
    }

    $gzipped = gzencode($combined, 9);
    assert_true(is_string($gzipped), 'gzencode failed');
    $gzipBytes = strlen($gzipped);
    assert_true(
        $gzipBytes < 51200,
        'Combined CSS+JS gzip payload exceeds 50 KB budget: ' . $gzipBytes . ' bytes'
    );

    $themesCss = (string) file_get_contents($root . '/assets/css/themes.css');
    assert_contains('data-mode="dark"', $themesCss);
    assert_contains('data-mode="light"', $themesCss);
    $presets = array('main', 'dark', 'midnight', 'nord', 'dusk', 'plum', 'rose', 'mocha', 'gruvbox', 'moss', 'forest', 'deep-teal');
    foreach ($presets as $preset) {
        assert_contains('data-theme="' . $preset . '"', $themesCss, 'Missing theme preset: ' . $preset);
    }
    $tokens = array('#111114', '#17171c', '#1d1d24', '#2a2a34', '#f3f3f6', '#a1a1af', '#ff5c77', '#d41e41');
    foreach ($tokens as $hex) {
        assert_contains($hex, strtolower($themesCss), 'Missing Canon Main token: ' . $hex);
    }

    $mobileNavJs = (string) file_get_contents($root . '/assets/js/mobile-nav.js');
    assert_contains('is-collapsed', $mobileNavJs);
    assert_contains('2000', $mobileNavJs);

    $carouselJs = (string) file_get_contents($root . '/assets/js/carousel.js');
    assert_contains('coverflow', $carouselJs);
    assert_contains('row', $carouselJs);

    $appJs = (string) file_get_contents($root . '/assets/js/app.js');
    assert_contains('popTab', $appJs);
    assert_contains('iro_theme', (string) file_get_contents($root . '/assets/js/theme.js'));
}
