<?php

declare(strict_types=1);

function admin_test_root(): string
{
    return dirname(__DIR__);
}

function admin_test_load_models(): void
{
    $root = admin_test_root();
    require_once $root . '/config/database.php';
    require_once $root . '/config/helpers.php';
    require_once $root . '/config/auth.php';
    require_once $root . '/models/ComicModel.php';
    require_once $root . '/models/ChapterModel.php';
    require_once $root . '/models/CommunityModel.php';
    require_once $root . '/models/NotificationModel.php';

    assert_true(is_file($root . '/models/AdminSystemModel.php'), 'Missing models/AdminSystemModel.php');
    assert_true(is_file($root . '/models/ExternalTrackerService.php'), 'Missing models/ExternalTrackerService.php');

    require_once $root . '/models/AdminSystemModel.php';
    require_once $root . '/models/ExternalTrackerService.php';
}

function admin_test_create_account(string $suffix, string $role, string $password = 'Pass12345!'): array
{
    $pdo = db();
    $username = 'admtest_' . $suffix;
    $email = $username . '@example.test';
    $hash = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $pdo->prepare(
        'INSERT INTO users (username, display_name, email, password_hash, role, status, iro_xp)
         VALUES (:u, :d, :e, :p, :r, :s, 0)'
    );
    $stmt->bindValue(':u', $username, PDO::PARAM_STR);
    $stmt->bindValue(':d', 'Test ' . $role . ' ' . $suffix, PDO::PARAM_STR);
    $stmt->bindValue(':e', $email, PDO::PARAM_STR);
    $stmt->bindValue(':p', $hash, PDO::PARAM_STR);
    $stmt->bindValue(':r', $role, PDO::PARAM_STR);
    $stmt->bindValue(':s', 'active', PDO::PARAM_STR);
    $stmt->execute();

    return array(
        'id' => (int) $pdo->lastInsertId(),
        'username' => $username,
        'display_name' => 'Test ' . $role . ' ' . $suffix,
        'email' => $email,
        'password' => $password,
        'role' => $role,
        'status' => 'active',
    );
}

function admin_test_snapshot_settings(array $keys): array
{
    $pdo = db();
    $snap = array();
    $stmt = $pdo->prepare('SELECT setting_value FROM site_settings WHERE setting_key = :k LIMIT 1');
    foreach ($keys as $key) {
        $stmt->bindValue(':k', $key, PDO::PARAM_STR);
        $stmt->execute();
        $val = $stmt->fetchColumn();
        $snap[$key] = $val === false ? null : (string) $val;
    }

    return $snap;
}

function admin_test_restore_settings(array $snap): void
{
    $pdo = db();
    $del = $pdo->prepare('DELETE FROM site_settings WHERE setting_key = :k');
    $ins = $pdo->prepare(
        'INSERT INTO site_settings (setting_key, setting_value) VALUES (:k, :v)
         ON DUPLICATE KEY UPDATE setting_value = :v2'
    );
    foreach ($snap as $key => $val) {
        if ($val === null) {
            $del->bindValue(':k', $key, PDO::PARAM_STR);
            $del->execute();
        } else {
            $ins->bindValue(':k', $key, PDO::PARAM_STR);
            $ins->bindValue(':v', $val, PDO::PARAM_STR);
            $ins->bindValue(':v2', $val, PDO::PARAM_STR);
            $ins->execute();
        }
    }
    get_all_settings(true);
}

function admin_test_http_request(string $method, string $url, string $cookie = '', ?array $form = null): array
{
    $headers = array();
    if ($cookie !== '') {
        $headers[] = 'Cookie: ' . $cookie;
    }
    $httpOpts = array(
        'method' => $method,
        'ignore_errors' => true,
        'timeout' => 8,
        'follow_location' => 0,
    );
    if ($form !== null) {
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        $httpOpts['content'] = http_build_query($form);
    }
    $httpOpts['header'] = implode("\r\n", $headers);

    $body = @file_get_contents($url, false, stream_context_create(array('http' => $httpOpts)));
    $respHeaders = isset($http_response_header) && is_array($http_response_header) ? $http_response_header : array();
    $status = 0;
    if (isset($respHeaders[0]) && preg_match('/\s(\d{3})\s/', $respHeaders[0], $m) === 1) {
        $status = (int) $m[1];
    }

    $nextCookie = $cookie;
    $location = '';
    foreach ($respHeaders as $h) {
        if (stripos($h, 'Set-Cookie:') === 0) {
            $raw = trim(substr($h, strlen('Set-Cookie:')));
            $pair = explode(';', $raw)[0];
            if (strpos($pair, 'IROKOMIKSESSID=') === 0) {
                $nextCookie = $pair;
            }
        } elseif (stripos($h, 'Location:') === 0) {
            $location = trim(substr($h, strlen('Location:')));
        }
    }

    return array(
        'status' => $status,
        'body' => is_string($body) ? $body : '',
        'headers' => $respHeaders,
        'cookie' => $nextCookie,
        'location' => $location,
    );
}

function admin_test_extract_csrf(string $html): string
{
    if (preg_match('/name="_csrf"\s+value="([^"]+)"/', $html, $m) === 1) {
        return html_entity_decode($m[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    return '';
}

function admin_test_assert_html5_clean(string $html, string $label): void
{
    $trimmed = ltrim($html);
    assert_true(stripos($trimmed, '<!doctype html>') === 0, $label . ': must start with <!doctype html>');
    assert_contains('<html lang="id"', $html, $label . ': missing <html lang="id"');
    assert_true(
        preg_match('/<title>(.+?)<\/title>/is', $html, $tm) === 1 && trim(strip_tags($tm[1])) !== '',
        $label . ': missing non-empty <title>'
    );

    foreach (array('Warning:', 'Notice:', 'Fatal error:', 'Parse error:', 'Deprecated:', 'Uncaught ') as $err) {
        assert_false(strpos($html, $err) !== false, $label . ': PHP error leaked: ' . $err);
    }

    assert_false(stripos($html, 'ad-banner') !== false, $label . ': admin must NOT render ad banners');
    assert_false(stripos($html, 'window.IRO_CONFIG') !== false, $label . ': admin must NOT inject public pop-tab config');
    assert_false(stripos($html, 'assets/js/app.js') !== false, $label . ': admin must NOT load public app.js (pop-tab script)');
    assert_false(stripos($html, 'ad_banner.php') !== false, $label . ': admin must NOT reference ad_banner.php');

    $noScripts = preg_replace('/<script\b[^>]*>[\s\S]*?<\/script>/i', '', $html);
    if (!is_string($noScripts)) {
        $noScripts = $html;
    }
    preg_match_all('/\sid="([^"]+)"/', $noScripts, $idMatches);
    $seen = array();
    foreach ($idMatches[1] as $id) {
        assert_false(isset($seen[$id]), $label . ': duplicate id="' . $id . '"');
        $seen[$id] = true;
    }
    preg_match_all('/<img\b[^>]*>/i', $noScripts, $imgMatches);
    foreach ($imgMatches[0] as $tag) {
        assert_true(preg_match('/\balt\s*=/i', $tag) === 1, $label . ': <img> missing alt: ' . $tag);
    }
}

function admin_test_find_free_port(): int
{
    $sock = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    assert_true($sock !== false, 'Failed to allocate TCP port: ' . $errstr);
    $name = stream_socket_get_name($sock, false);
    fclose($sock);
    assert_true(is_string($name) && strpos($name, ':') !== false, 'Invalid socket name');
    $parts = explode(':', $name);

    return (int) end($parts);
}

function admin_test_start_server(int $port): array
{
    $root = admin_test_root();
    $cmd = sprintf('"%s" -S 127.0.0.1:%d -t "%s"', PHP_BINARY, $port, $root);
    $out = tempnam(sys_get_temp_dir(), 'iro_adm_out_');
    $err = tempnam(sys_get_temp_dir(), 'iro_adm_err_');
    assert_true($out !== false && $err !== false, 'Temp log creation failed');

    $env = getenv();
    if (!is_array($env)) {
        $env = array();
    }
    $env['IRO_DB_NAME'] = (string) (getenv('IRO_DB_NAME') ?: 'iro_komik_test');

    $proc = proc_open(
        $cmd,
        array(
            0 => array('pipe', 'r'),
            1 => array('file', $out, 'w'),
            2 => array('file', $err, 'w'),
        ),
        $pipes,
        $root,
        $env
    );
    assert_true(is_resource($proc), 'Failed to start built-in PHP server');

    $ready = false;
    for ($i = 0; $i < 40; $i++) {
        $fp = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
        if (is_resource($fp)) {
            fclose($fp);
            $ready = true;
            break;
        }
        usleep(100000);
    }
    if (!$ready) {
        admin_test_stop_server($proc, $pipes, array($out, $err));
        assert_true(false, 'Built-in PHP server did not become ready');
    }

    return array('proc' => $proc, 'pipes' => $pipes, 'logs' => array($out, $err));
}

function admin_test_stop_server($proc, array $pipes, array $logs): void
{
    foreach ($pipes as $p) {
        if (is_resource($p)) {
            @fclose($p);
        }
    }
    if (is_resource($proc)) {
        @proc_terminate($proc);
        @proc_close($proc);
    }
    foreach ($logs as $f) {
        if (is_string($f) && is_file($f)) {
            @unlink($f);
        }
    }
}

function test_admin_files_compat_security_and_htaccess(): void
{
    admin_test_load_models();
    $root = admin_test_root();

    $rootHt = $root . '/.htaccess';
    assert_true(is_file($rootHt), 'Missing root .htaccess');
    $rootHtContent = (string) file_get_contents($rootHt);
    assert_contains('includes|cache', $rootHtContent, 'Root .htaccess must block includes and cache');

    $htaccess = $root . '/uploads/.htaccess';
    assert_true(is_file($htaccess), 'Missing uploads/.htaccess');
    $htContent = strtolower((string) file_get_contents($htaccess));
    assert_contains('php_flag engine off', $htContent, 'uploads/.htaccess must disable PHP engine');
    assert_contains('require all denied', $htContent, 'uploads/.htaccess must deny PHP script files');
    foreach (array('pht', 'phps', 'shtml', 'inc') as $ext) {
        assert_contains($ext, $htContent, 'uploads/.htaccess must block .' . $ext);
    }

    foreach (array('config', 'database', 'models', 'includes', 'tests', 'admin/includes') as $denyDir) {
        $denyHt = $root . '/' . $denyDir . '/.htaccess';
        assert_true(is_file($denyHt), 'Missing defense-in-depth .htaccess in ' . $denyDir);
        $denyBody = strtolower((string) file_get_contents($denyHt));
        assert_contains('require all denied', $denyBody, $denyDir . '/.htaccess must include Apache 2.4 deny');
        assert_contains('deny from all', $denyBody, $denyDir . '/.htaccess must include Apache 2.2 deny');
    }

    $purePhpFiles = array(
        $root . '/models/AdminSystemModel.php',
        $root . '/models/ExternalTrackerService.php',
        $root . '/admin/api_tracker.php',
        $root . '/admin/logout.php',
        $root . '/tests/test_admin_tracker.php',
    );
    $viewFiles = array(
        $root . '/admin/includes/admin_layout.php',
        $root . '/admin/login.php',
        $root . '/admin/index.php',
        $root . '/admin/comics.php',
        $root . '/admin/chapters.php',
        $root . '/admin/moderation.php',
        $root . '/admin/announcements.php',
        $root . '/admin/ads_banner.php',
        $root . '/admin/titles.php',
        $root . '/admin/users.php',
        $root . '/admin/settings.php',
    );

    $forbiddenCommon = array(
        'legacy mysql' => 'mysql' . '_',
        'asp tag' => '<' . '%',
        'short echo' => '<' . '?=',
        'str_contains' => 'str_' . 'contains(',
        'str_starts_with' => 'str_' . 'starts_with(',
        'str_ends_with' => 'str_' . 'ends_with(',
        'nullsafe' => '?' . '->',
    );

    foreach (array_merge($purePhpFiles, $viewFiles) as $file) {
        assert_true(is_file($file), 'Missing file: ' . $file);
        $src = (string) file_get_contents($file);
        assert_same(0, strpos($src, '<?php'), 'Must start with <?php: ' . basename($file));
        foreach ($forbiddenCommon as $label => $needle) {
            assert_false(strpos($src, $needle) !== false, 'Forbidden ' . $label . ' in ' . basename($file));
        }
        assert_false(
            preg_match('/(?<![a-zA-Z0-9_])ma' . 'tch\s*\(/', $src) === 1,
            'Forbidden PHP 8 ma' . 'tch expression in ' . basename($file)
        );
    }

    foreach ($purePhpFiles as $file) {
        if (basename($file) === 'test_admin_tracker.php') {
            continue;
        }
        $src = (string) file_get_contents($file);
        assert_false(strpos($src, '?' . '>') !== false, 'Pure PHP file must omit closing tag: ' . basename($file));
    }

    $superOnlyViews = array(
        'announcements.php',
        'ads_banner.php',
        'users.php',
        'settings.php',
    );
    foreach ($superOnlyViews as $view) {
        $src = (string) file_get_contents($root . '/admin/' . $view);
        assert_contains('require_admin(true)', $src, $view . ' must enforce require_admin(true)');
    }

    $chaptersSrc = (string) file_get_contents($root . '/admin/chapters.php');
    assert_contains('NotificationModel::notifyChapterPublished', $chaptersSrc, 'chapters.php must wire notifyChapterPublished');
    assert_contains('ChapterModel::createFromUploadedFiles', $chaptersSrc, 'chapters.php must wire multi-file upload');
    assert_contains('ChapterModel::createFromZip', $chaptersSrc, 'chapters.php must wire ZIP upload');
    assert_contains('ChapterModel::createFromUrlList', $chaptersSrc, 'chapters.php must wire URL list upload');

    foreach (array_merge($viewFiles, array($root . '/admin/api_tracker.php')) as $file) {
        $src = (string) file_get_contents($file);
        assert_false(stripos($src, 'ad_banner.php') !== false, basename($file) . ' must not include ad_banner.php');
        if (basename($file) !== 'ads_banner.php' && basename($file) !== 'admin_layout.php') {
            assert_false(stripos($src, 'window.IRO_CONFIG') !== false, basename($file) . ' must not inject public pop-tab config');
        }
    }

    // Check total gzip size across ALL CSS and JS files in assets/
    $cssFiles = glob($root . '/assets/css/*.css') ?: array();
    $jsFiles = glob($root . '/assets/js/*.js') ?: array();
    assert_true(is_file($root . '/assets/css/admin.css'), 'Missing assets/css/admin.css');
    assert_true(is_file($root . '/assets/js/admin.js'), 'Missing assets/js/admin.js');

    $combined = '';
    foreach (array_merge($cssFiles, $jsFiles) as $asset) {
        $content = file_get_contents($asset);
        assert_true(is_string($content) && strlen($content) > 50, 'Empty asset: ' . basename($asset));
        $combined .= $content . "\n";
    }
    $gzipBytes = strlen((string) gzencode($combined, 9));
    assert_true($gzipBytes < 51200, 'Total CSS+JS gzip exceeds 51200 B: ' . $gzipBytes . ' B');
}

function test_admin_rbac_and_super_admin_controls(): void
{
    admin_test_load_models();
    $pdo = db();
    $sfx = bin2hex(random_bytes(4));

    $settingKeys = array(
        'emergency_strip_enabled',
        'emergency_strip_text',
        'emergency_strip_link',
        'ad_top_enabled',
        'ad_top_image',
        'ad_top_url',
        'ad_top_alt',
        'ad_bottom_enabled',
        'ad_bottom_image',
        'ad_bottom_url',
        'ad_bottom_alt',
        'poptab_enabled',
        'poptab_url',
        'poptab_cooldown_min',
        'maintenance_mode',
        'maintenance_message',
        'maintenance_eta',
        'social_telegram',
        'social_discord',
        'social_instagram',
        'tracker_anilist_enabled',
        'tracker_mal_enabled',
        'tracker_mangaupdates_enabled',
        'tracker_cache_ttl_min',
        'site_name',
        'site_tagline',
    );
    $snap = admin_test_snapshot_settings($settingKeys);
    $userIds = array();
    $comicIds = array();
    $postIds = array();
    $prevHero = array();

    try {
        $prevHeroRows = $pdo->query('SELECT id, is_featured_hero, hero_order FROM comics WHERE is_featured_hero = 1')->fetchAll(PDO::FETCH_ASSOC);
        $prevHero = is_array($prevHeroRows) ? $prevHeroRows : array();

        $user = admin_test_create_account('u_' . $sfx, 'user');
        $admin = admin_test_create_account('a_' . $sfx, 'admin');
        $super = admin_test_create_account('s_' . $sfx, 'super_admin');
        $userIds = array($user['id'], $admin['id'], $super['id']);

        // Create announcement by super_admin first
        $annId = AdminSystemModel::saveAnnouncement($super, 'Pengumuman Test ' . $sfx, 'Isi pengumuman resmi.', true);
        assert_true($annId > 0, 'Super Admin must be able to create announcement');
        $postIds[] = $annId;

        // Create regular community post by user
        $regularPostId = CommunityModel::createPost($user['id'], 'general', 'Diskusi Biasa ' . $sfx, 'Isi diskusi biasa.');
        $postIds[] = $regularPostId;

        // Plain admin MUST be rejected on ALL Super Admin methods
        assert_throws(RuntimeException::class, static function () use ($admin, $sfx): void {
            AdminSystemModel::saveAnnouncement($admin, 'Illegal ' . $sfx, 'Body');
        }, 'admin must not saveAnnouncement');
        assert_throws(RuntimeException::class, static function () use ($admin, $annId): void {
            AdminSystemModel::saveAnnouncement($admin, 'Edit Illegal', 'Body', true, $annId);
        }, 'admin must not edit announcement');
        assert_throws(RuntimeException::class, static function () use ($admin): void {
            AdminSystemModel::saveEmergencyStrip($admin, true, 'Alert', 'https://example.com');
        }, 'admin must not saveEmergencyStrip');
        assert_throws(RuntimeException::class, static function () use ($admin): void {
            AdminSystemModel::saveHeroSpotlight($admin, array());
        }, 'admin must not saveHeroSpotlight');
        assert_throws(RuntimeException::class, static function () use ($admin): void {
            AdminSystemModel::saveAdsConfig($admin, array('poptab_cooldown_min' => 4));
        }, 'admin must not saveAdsConfig');
        assert_throws(RuntimeException::class, static function () use ($admin): void {
            AdminSystemModel::saveMaintenanceConfig($admin, true, 'Maint', '1 jam', array());
        }, 'admin must not saveMaintenanceConfig');
        assert_throws(RuntimeException::class, static function () use ($admin): void {
            AdminSystemModel::saveApiSettings($admin, array('tracker_anilist_enabled' => false));
        }, 'admin must not saveApiSettings');
        assert_throws(RuntimeException::class, static function () use ($admin, $sfx): void {
            AdminSystemModel::createAdminAccount($admin, 'newadm_' . $sfx, 'New Adm', 'new_' . $sfx . '@example.test', 'StrongPass1!');
        }, 'admin must not createAdminAccount');
        assert_throws(RuntimeException::class, static function () use ($admin, $user): void {
            AdminSystemModel::updateAccountStatus($admin, $user['id'], 'banned');
        }, 'admin must not updateAccountStatus');

        // Plain admin MUST be rejected moderating announcement posts (lock/unlock/delete)
        foreach (array('lock', 'unlock', 'delete') as $act) {
            assert_throws(RuntimeException::class, static function () use ($admin, $annId, $act): void {
                AdminSystemModel::moderateCommunityPost($annId, $act, $admin);
            }, 'admin must not ' . $act . ' announcement post');
        }

        // Fail-closed status check: actor arrays missing 'status' or banned MUST be rejected
        assert_throws(RuntimeException::class, static function () use ($super, $sfx): void {
            AdminSystemModel::saveAnnouncement(array('id' => $super['id'], 'role' => 'super_admin'), 'NoStatus ' . $sfx, 'Body');
        }, 'assertSuperAdmin must fail closed when status key is missing');
        assert_throws(RuntimeException::class, static function () use ($super, $sfx): void {
            AdminSystemModel::saveAnnouncement(array('id' => $super['id'], 'role' => 'super_admin', 'status' => 'banned'), 'Banned ' . $sfx, 'Body');
        }, 'assertSuperAdmin must reject banned actor');
        assert_throws(RuntimeException::class, static function () use ($admin, $regularPostId): void {
            AdminSystemModel::moderateCommunityPost($regularPostId, 'lock', array('id' => $admin['id'], 'role' => 'admin'));
        }, 'assertAnyAdmin must fail closed when status key is missing');

        // Plain admin CAN moderate non-announcement post + delete comment
        assert_true(AdminSystemModel::moderateCommunityPost($regularPostId, 'lock', $admin), 'admin can lock regular post');
        assert_same(1, (int) $pdo->query('SELECT is_locked FROM community_posts WHERE id = ' . $regularPostId)->fetchColumn());
        assert_true(AdminSystemModel::moderateCommunityPost($regularPostId, 'unlock', $admin), 'admin can unlock regular post');
        assert_same(0, (int) $pdo->query('SELECT is_locked FROM community_posts WHERE id = ' . $regularPostId)->fetchColumn());

        $pdo->prepare("INSERT INTO comments (user_id, target_type, target_id, body) VALUES (:u, 'post', :pid, 'Test komentar moderasi')")
            ->execute(array(':u' => $user['id'], ':pid' => $regularPostId));
        $commentId = (int) $pdo->lastInsertId();
        $pdo->prepare('UPDATE community_posts SET comments_count = 1 WHERE id = :pid')->execute(array(':pid' => $regularPostId));
        assert_true(AdminSystemModel::deleteComment($commentId), 'admin can delete comment');
        assert_same(0, (int) $pdo->query('SELECT comments_count FROM community_posts WHERE id = ' . $regularPostId)->fetchColumn());

        assert_true(AdminSystemModel::moderateCommunityPost($regularPostId, 'delete', $admin), 'admin can delete regular post');
        assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM community_posts WHERE id = ' . $regularPostId)->fetchColumn());

        // Super Admin succeeds on announcement edit & lock/unlock
        $updatedAnnId = AdminSystemModel::saveAnnouncement($super, 'Pengumuman Edit ' . $sfx, 'Isi revisi.', false, $annId);
        assert_same($annId, $updatedAnnId);
        assert_true(AdminSystemModel::moderateCommunityPost($annId, 'lock', $super), 'super_admin can lock announcement');
        assert_true(AdminSystemModel::moderateCommunityPost($annId, 'unlock', $super), 'super_admin can unlock announcement');

        // Emergency strip
        AdminSystemModel::saveEmergencyStrip($super, true, 'Pemeliharaan malam ini', 'community.php');
        assert_same('1', get_setting('emergency_strip_enabled', '0'));
        assert_same('Pemeliharaan malam ini', get_setting('emergency_strip_text', ''));
        assert_same('community.php', get_setting('emergency_strip_link', ''));

        // Ads config strictly clamps poptab_cooldown_min to 3..5
        AdminSystemModel::saveAdsConfig($super, array(
            'ad_top_enabled' => true,
            'ad_top_image' => 'uploads/ads/top.png',
            'ad_top_url' => 'https://example.com/top',
            'ad_top_alt' => 'Banner Atas',
            'ad_bottom_enabled' => false,
            'ad_bottom_image' => '',
            'ad_bottom_url' => 'javascript:alert(1)',
            'ad_bottom_alt' => 'Banner Bawah',
            'poptab_enabled' => true,
            'poptab_url' => 'https://example.com/pop',
            'poptab_cooldown_min' => 1,
        ));
        assert_same('3', get_setting('poptab_cooldown_min', '0'), 'Cooldown < 3 must clamp to 3');
        assert_same('', get_setting('ad_bottom_url', 'bad'), 'javascript: ad URL must be stripped');

        AdminSystemModel::saveAdsConfig($super, array('poptab_cooldown_min' => 12));
        assert_same('5', get_setting('poptab_cooldown_min', '0'), 'Cooldown > 5 must clamp to 5');

        AdminSystemModel::saveAdsConfig($super, array('poptab_cooldown_min' => 4));
        assert_same('4', get_setting('poptab_cooldown_min', '0'), 'Cooldown 4 stays 4');

        // Maintenance config
        AdminSystemModel::saveMaintenanceConfig(
            $super,
            true,
            'Sedang upgrade server.',
            '30 menit',
            array(
                'telegram' => 'https://t.me/irokomik',
                'discord' => 'https://discord.gg/irokomik',
                'instagram' => 'https://instagram.com/irokomik',
            )
        );
        assert_true(is_maintenance_active());
        assert_same('Sedang upgrade server.', get_setting('maintenance_message', ''));
        assert_same('https://t.me/irokomik', get_setting('social_telegram', ''));

        // API settings
        AdminSystemModel::saveApiSettings($super, array(
            'tracker_anilist_enabled' => true,
            'tracker_mal_enabled' => false,
            'tracker_mangaupdates_enabled' => true,
            'tracker_cache_ttl_min' => 0,
            'site_name' => 'Iro Komik Test',
        ));
        assert_same('0', get_setting('tracker_mal_enabled', '1'));
        assert_same('1', get_setting('tracker_cache_ttl_min', '0'), 'Cache TTL < 1 must clamp to 1');

        // Hero Spotlight capped at 10
        for ($i = 1; $i <= 12; $i++) {
            $comicIds[] = AdminSystemModel::saveComic(array(
                'title' => 'Hero Komik ' . $sfx . ' ' . $i,
                'type' => 'manga',
                'status' => 'releasing',
                'content_rating' => 'safe',
            ), $super['id']);
        }
        AdminSystemModel::saveHeroSpotlight($super, $comicIds);
        $heroRows = $pdo->query('SELECT id, hero_order FROM comics WHERE is_featured_hero = 1 ORDER BY hero_order ASC')->fetchAll(PDO::FETCH_ASSOC);
        assert_same(10, count($heroRows), 'Hero spotlight must cap strictly at 10 comics');
        assert_same($comicIds[0], (int) $heroRows[0]['id']);
        assert_same($comicIds[9], (int) $heroRows[9]['id']);

        // Fix #1: Editing a featured comic without hero fields must preserve is_featured_hero and hero_order
        AdminSystemModel::saveComic(array(
            'title' => 'Hero Komik Revisi ' . $sfx,
            'type' => 'manhwa',
            'status' => 'releasing',
            'content_rating' => 'safe',
        ), $admin['id'], $comicIds[2]);
        $heroCheck = $pdo->query('SELECT is_featured_hero, hero_order FROM comics WHERE id = ' . $comicIds[2])->fetch(PDO::FETCH_ASSOC);
        assert_same(1, (int) $heroCheck['is_featured_hero'], 'saveComic update must preserve is_featured_hero');
        assert_same(3, (int) $heroCheck['hero_order'], 'saveComic update must preserve hero_order');

        // Create Admin & listUsersAndStaff without password_hash
        $newAdminId = AdminSystemModel::createAdminAccount($super, 'staff_' . $sfx, 'Staf Baru', 'staff_' . $sfx . '@example.test', 'StaffPass123!');
        $userIds[] = $newAdminId;
        assert_true($newAdminId > 0);
        assert_throws(InvalidArgumentException::class, static function () use ($super, $sfx): void {
            AdminSystemModel::createAdminAccount($super, 'staff_' . $sfx, 'Dup', 'dup_' . $sfx . '@example.test', 'StaffPass123!');
        }, 'Duplicate admin username must throw InvalidArgumentException');
        $staffRow = $pdo->query('SELECT role, status, password_hash FROM users WHERE id = ' . $newAdminId)->fetch(PDO::FETCH_ASSOC);
        assert_same('admin', (string) $staffRow['role']);
        assert_same('active', (string) $staffRow['status']);
        assert_true(password_verify('StaffPass123!', (string) $staffRow['password_hash']));

        $staffList = AdminSystemModel::listUsersAndStaff('admin', 'staff_' . $sfx);
        assert_same(1, count($staffList));
        assert_false(array_key_exists('password_hash', $staffList[0]), 'listUsersAndStaff must omit password_hash');

        // Super Admin CANNOT self-ban
        assert_throws(RuntimeException::class, static function () use ($super): void {
            AdminSystemModel::updateAccountStatus($super, $super['id'], 'banned');
        }, 'Super Admin must not self-ban');
        assert_true(AdminSystemModel::updateAccountStatus($super, $user['id'], 'banned'));
        assert_same('banned', (string) $pdo->query('SELECT status FROM users WHERE id = ' . $user['id'])->fetchColumn());
        assert_true(AdminSystemModel::updateAccountStatus($super, $user['id'], 'active'));

        // Super Admin can delete announcement
        assert_true(AdminSystemModel::moderateCommunityPost($annId, 'delete', $super), 'super_admin can delete announcement');
    } finally {
        $pdo->exec('UPDATE comics SET is_featured_hero = 0, hero_order = 0');
        foreach ($prevHero as $ph) {
            $pdo->prepare('UPDATE comics SET is_featured_hero = :f, hero_order = :o WHERE id = :id')
                ->execute(array(':f' => (int) $ph['is_featured_hero'], ':o' => (int) $ph['hero_order'], ':id' => (int) $ph['id']));
        }
        foreach ($postIds as $pid) {
            $pdo->prepare('DELETE FROM community_posts WHERE id = :id')->execute(array(':id' => (int) $pid));
        }
        foreach ($comicIds as $cid) {
            $pdo->prepare('DELETE FROM comics WHERE id = :id')->execute(array(':id' => (int) $cid));
        }
        foreach ($userIds as $uid) {
            $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(array(':id' => (int) $uid));
        }
        admin_test_restore_settings($snap);
    }
}

function test_admin_comic_crud_reports_contacts_and_metrics(): void
{
    admin_test_load_models();
    $pdo = db();
    $sfx = bin2hex(random_bytes(4));

    $userId = 0;
    $adminId = 0;
    $comicId = 0;
    $genreIds = array();
    $tagIds = array();
    $formatIds = array();

    try {
        $user = admin_test_create_account('crud_u_' . $sfx, 'user');
        $admin = admin_test_create_account('crud_a_' . $sfx, 'admin');
        $userId = $user['id'];
        $adminId = $admin['id'];

        $pdo->prepare('INSERT INTO genres (name, slug) VALUES (:n, :s)')->execute(array(':n' => 'Action ' . $sfx, ':s' => 'action-' . $sfx));
        $genreIds[] = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO tags (name, slug) VALUES (:n, :s)')->execute(array(':n' => 'Sistem ' . $sfx, ':s' => 'sistem-' . $sfx));
        $tagIds[] = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO formats (name, slug) VALUES (:n, :s)')->execute(array(':n' => 'Full Color ' . $sfx, ':s' => 'full-color-' . $sfx));
        $formatIds[] = (int) $pdo->lastInsertId();

        $before = AdminSystemModel::getDashboardMetrics();

        $comicId = AdminSystemModel::saveComic(array(
            'title' => 'Komik CRUD ' . $sfx,
            'alt_titles' => 'CRUD Alt',
            'synopsis' => 'Sinopsis asli Indonesia.',
            'cover_path' => 'https://cdn.example.test/cover.jpg',
            'type' => 'manhwa',
            'status' => 'releasing',
            'content_rating' => 'safe',
            'demographic' => 'shounen',
            'release_year' => 2025,
            'author' => 'Penulis ID',
            'artist' => 'Ilustrator ID',
            'external_score' => 8.4,
            'genre_ids' => $genreIds,
            'tag_ids' => $tagIds,
            'format_ids' => $formatIds,
            'trackers' => array(
                array(
                    'provider' => 'anilist',
                    'external_id' => '123456',
                    'external_url' => 'https://anilist.co/manga/123456',
                    'external_score' => 8.4,
                ),
                array(
                    'provider' => 'mal',
                    'external_id' => '654321',
                    'external_url' => 'https://myanimelist.net/manga/654321',
                    'external_score' => 8.2,
                ),
            ),
        ), $adminId);
        assert_true($comicId > 0);

        $saved = ComicModel::getById($comicId);
        assert_not_null($saved);
        assert_same('Komik CRUD ' . $sfx, $saved['title']);
        assert_same(1, count($saved['genres']));
        assert_same(1, count($saved['tags']));
        assert_same(1, count($saved['formats']));
        assert_same(2, count($saved['trackers']));

        // Update comic + replace trackers
        AdminSystemModel::saveComic(array(
            'title' => 'Komik CRUD Revisi ' . $sfx,
            'synopsis' => 'Sinopsis revisi.',
            'type' => 'manga',
            'status' => 'finished',
            'content_rating' => 'safe',
            'genre_ids' => $genreIds,
            'tag_ids' => array(),
            'format_ids' => $formatIds,
            'trackers' => array(
                array(
                    'provider' => 'anilist',
                    'external_id' => '999999',
                    'external_url' => 'https://anilist.co/manga/999999',
                    'external_score' => 9.0,
                ),
            ),
        ), $adminId, $comicId);

        $updated = ComicModel::getById($comicId);
        assert_same('Komik CRUD Revisi ' . $sfx, $updated['title']);
        assert_same('finished', $updated['status']);
        assert_same(0, count($updated['tags']));
        assert_same(1, count($updated['trackers']));
        assert_same('999999', $updated['trackers'][0]['external_id']);

        // Pre-existing mangadex & other trackers must be preserved when syncing managed providers
        $pdo->prepare(
            'INSERT INTO comic_trackers (comic_id, provider, external_id, external_url, external_score)
             VALUES (:c, :p, :eid, :eurl, :es)'
        )->execute(array(
            ':c' => $comicId,
            ':p' => 'mangadex',
            ':eid' => 'md-uuid-123',
            ':eurl' => 'https://mangadex.org/title/md-uuid-123',
            ':es' => '8.80',
        ));
        $pdo->prepare(
            'INSERT INTO comic_trackers (comic_id, provider, external_id, external_url, external_score)
             VALUES (:c, :p, :eid, :eurl, :es)'
        )->execute(array(
            ':c' => $comicId,
            ':p' => 'other',
            ':eid' => 'custom-42',
            ':eurl' => 'https://tracker.example.test/42',
            ':es' => null,
        ));

        AdminSystemModel::saveComic(array(
            'title' => 'Komik CRUD Revisi ' . $sfx,
            'synopsis' => 'Sinopsis revisi.',
            'type' => 'manga',
            'status' => 'finished',
            'content_rating' => 'safe',
            'trackers' => array(
                array(
                    'provider' => 'mangaupdates',
                    'external_id' => '77777',
                    'external_url' => 'https://www.mangaupdates.com/series/77777',
                    'external_score' => 8.5,
                ),
            ),
            'managed_tracker_providers' => array('anilist', 'mal', 'mangaupdates'),
        ), $adminId, $comicId);

        $preserved = ComicModel::getById($comicId);
        $byProvider = array();
        foreach ($preserved['trackers'] as $trRow) {
            $byProvider[(string) $trRow['provider']] = $trRow;
        }
        assert_false(isset($byProvider['anilist']), 'Cleared managed anilist tracker should be removed');
        assert_true(isset($byProvider['mangaupdates']), 'Updated managed mangaupdates tracker should exist');
        assert_true(isset($byProvider['mangadex']), 'Unmanaged mangadex tracker must be preserved');
        assert_same('md-uuid-123', (string) $byProvider['mangadex']['external_id']);
        assert_true(isset($byProvider['other']), 'Unmanaged other tracker must be preserved');
        assert_same('custom-42', (string) $byProvider['other']['external_id']);

        // Reports & Contacts
        $pdo->prepare("INSERT INTO reports (user_id, comic_id, reason, details, status) VALUES (:u, :c, 'Gambar rusak', 'Hal 2 error', 'open')")
            ->execute(array(':u' => $userId, ':c' => $comicId));
        $reportId = (int) $pdo->lastInsertId();

        $pdo->prepare("INSERT INTO contact_messages (email, subject, message, status) VALUES (:e, 'Saran', 'Tambah genre baru', 'unread')")
            ->execute(array(':e' => 'guest_' . $sfx . '@example.test'));
        $msgId = (int) $pdo->lastInsertId();

        $after = AdminSystemModel::getDashboardMetrics();
        assert_same($before['total_comics'] + 1, $after['total_comics']);
        assert_same($before['open_reports'] + 1, $after['open_reports']);
        assert_same($before['unread_contacts'] + 1, $after['unread_contacts']);

        $openReports = AdminSystemModel::listReports('open');
        assert_true(count($openReports) >= 1);
        assert_true(AdminSystemModel::updateReportStatus($reportId, 'resolved', $adminId));
        assert_same('resolved', (string) $pdo->query('SELECT status FROM reports WHERE id = ' . $reportId)->fetchColumn());
        assert_same($adminId, (int) $pdo->query('SELECT handled_by FROM reports WHERE id = ' . $reportId)->fetchColumn());

        $unreadContacts = AdminSystemModel::listContactMessages('unread');
        assert_true(count($unreadContacts) >= 1);
        assert_true(AdminSystemModel::updateContactStatus($msgId, 'replied'));
        assert_same('replied', (string) $pdo->query('SELECT status FROM contact_messages WHERE id = ' . $msgId)->fetchColumn());
        $pdo->prepare('DELETE FROM contact_messages WHERE id = :id')->execute(array(':id' => $msgId));

        assert_true(AdminSystemModel::deleteComic($comicId));
        assert_null(ComicModel::getById($comicId));
        $comicId = 0;
    } finally {
        if ($comicId > 0) {
            $pdo->prepare('DELETE FROM comics WHERE id = :id')->execute(array(':id' => $comicId));
        }
        foreach ($genreIds as $gid) {
            $pdo->prepare('DELETE FROM genres WHERE id = :id')->execute(array(':id' => $gid));
        }
        foreach ($tagIds as $tid) {
            $pdo->prepare('DELETE FROM tags WHERE id = :id')->execute(array(':id' => $tid));
        }
        foreach ($formatIds as $fid) {
            $pdo->prepare('DELETE FROM formats WHERE id = :id')->execute(array(':id' => $fid));
        }
        if ($userId > 0) {
            $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(array(':id' => $userId));
        }
        if ($adminId > 0) {
            $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(array(':id' => $adminId));
        }
    }
}

function test_external_tracker_resilience_parsing_and_merge(): void
{
    admin_test_load_models();
    $pdo = db();
    $insertedGenreIds = array();

    try {
        // Ensure Action & Fantasy exist in genres for mapping test
        foreach (array('Action' => 'action', 'Fantasy' => 'fantasy') as $name => $slug) {
            $chk = $pdo->prepare('SELECT id FROM genres WHERE slug = :s LIMIT 1');
            $chk->execute(array(':s' => $slug));
            if ($chk->fetchColumn() === false) {
                $pdo->prepare('INSERT INTO genres (name, slug) VALUES (:n, :s)')->execute(array(':n' => $name, ':s' => $slug));
                $insertedGenreIds[] = (int) $pdo->lastInsertId();
            }
        }

        // URL / ID parsing
        assert_same('105778', ExternalTrackerService::parseExternalId('anilist', 'https://anilist.co/manga/105778/Chainsaw-Man/'));
        assert_same('105778', ExternalTrackerService::parseExternalId('anilist', '105778'));
        assert_same('116778', ExternalTrackerService::parseExternalId('mal', 'https://myanimelist.net/manga/116778/Chainsaw_Man'));
        assert_same('12345', ExternalTrackerService::parseExternalId('mangaupdates', 'https://www.mangaupdates.com/series.html?id=12345'));
        assert_same('12345', ExternalTrackerService::parseExternalId('mangaupdates', '12345'));

        // Mock HTTP fetcher failures: timeout, 429, 500, invalid JSON, thrown exception
        $timeoutFetcher = static function (string $url, array $opts): array {
            return array('status' => 0, 'body' => '', 'error' => 'Operation timed out after 8000 milliseconds');
        };
        $resTimeout = ExternalTrackerService::fetchByIdOrUrl('anilist', '105778', $timeoutFetcher);
        assert_false($resTimeout['ok'], 'Timeout must return ok=false');
        assert_true($resTimeout['error'] !== '', 'Timeout must include error message');

        $rateLimitFetcher = static function (string $url, array $opts): array {
            return array('status' => 429, 'body' => '{"message":"Too Many Requests"}', 'error' => '');
        };
        $res429 = ExternalTrackerService::search('mal', 'Solo Leveling', $rateLimitFetcher);
        assert_false($res429['ok'], 'HTTP 429 must return ok=false');
        assert_contains('429', $res429['error']);

        $serverErrFetcher = static function (string $url, array $opts): array {
            return array('status' => 500, 'body' => 'Internal Server Error', 'error' => '');
        };
        $res500 = ExternalTrackerService::fetchByIdOrUrl('mangaupdates', '12345', $serverErrFetcher);
        assert_false($res500['ok'], 'HTTP 500 must return ok=false');
        assert_contains('500', $res500['error']);

        $throwFetcher = static function (string $url, array $opts): array {
            throw new RuntimeException('Socket reset');
        };
        $resThrow = ExternalTrackerService::search('anilist', 'Test', $throwFetcher);
        assert_false($resThrow['ok'], 'Fetcher exception must return ok=false');
        assert_contains('Socket reset', $resThrow['error']);

        $badJsonFetcher = static function (string $url, array $opts): array {
            return array('status' => 200, 'body' => '{broken json', 'error' => '');
        };
        $resBadJson = ExternalTrackerService::fetchByIdOrUrl('mal', '11', $badJsonFetcher);
        assert_false($resBadJson['ok'], 'Invalid JSON must return ok=false');

        // Successful AniList GraphQL normalization
        $aniFetcher = static function (string $url, array $opts): array {
            $payload = array(
                'data' => array(
                    'Media' => array(
                        'id' => 105398,
                        'siteUrl' => 'https://anilist.co/manga/105398',
                        'title' => array('romaji' => 'Na Honjaman Level Up', 'english' => 'Solo Leveling', 'native' => '나 혼자만 레벨업'),
                        'description' => '<p>In a world of <b>hunters</b> &amp; gates.</p>',
                        'averageScore' => 86,
                        'countryOfOrigin' => 'KR',
                        'status' => 'FINISHED',
                        'startDate' => array('year' => 2018),
                        'genres' => array('Action', 'Aksi', 'Fantasy'),
                        'coverImage' => array('large' => 'https://s4.anilist.co/cover.jpg'),
                        'staff' => array(
                            'edges' => array(
                                array('role' => 'Story', 'node' => array('name' => array('full' => 'Chugong'))),
                                array('role' => 'Art', 'node' => array('name' => array('full' => 'DUBU'))),
                            ),
                        ),
                    ),
                ),
            );
            return array('status' => 200, 'body' => (string) json_encode($payload), 'error' => '');
        };
        $aniRes = ExternalTrackerService::fetchByIdOrUrl('anilist', 'https://anilist.co/manga/105398/Solo-Leveling', $aniFetcher);
        assert_true($aniRes['ok'], 'AniList mock fetch must succeed');
        assert_same('Solo Leveling', $aniRes['data']['title']);
        assert_same('manhwa', $aniRes['data']['type']);
        assert_same('finished', $aniRes['data']['status']);
        assert_equals(8.6, $aniRes['data']['external_score']);
        assert_same('Chugong', $aniRes['data']['author']);
        assert_same('DUBU', $aniRes['data']['artist']);
        assert_false(strpos($aniRes['data']['synopsis'], '<b>') !== false, 'Synopsis must strip HTML tags');
        assert_same(2, count($aniRes['data']['genres']), 'Genres must deduplicate Action/Aksi');

        // Successful Jikan v4 normalization
        $malFetcher = static function (string $url, array $opts): array {
            $payload = array(
                'data' => array(
                    'mal_id' => 11,
                    'url' => 'https://myanimelist.net/manga/11/Naruto',
                    'title' => 'Naruto',
                    'titles' => array(array('title' => 'NARUTO')),
                    'synopsis' => 'Ninja muda dari Konoha.',
                    'score' => 8.1,
                    'type' => 'Manga',
                    'status' => 'Finished',
                    'published' => array('prop' => array('from' => array('year' => 1999))),
                    'images' => array('jpg' => array('large_image_url' => 'https://cdn.myanimelist.net/naruto.jpg')),
                    'authors' => array(array('name' => 'Kishimoto, Masashi')),
                    'genres' => array(array('name' => 'Action')),
                    'demographics' => array(array('name' => 'Shounen')),
                ),
            );
            return array('status' => 200, 'body' => (string) json_encode($payload), 'error' => '');
        };
        $malRes = ExternalTrackerService::fetchByIdOrUrl('mal', '11', $malFetcher);
        assert_true($malRes['ok'], 'MAL mock fetch must succeed');
        assert_same('manga', $malRes['data']['type']);
        assert_same('shounen', $malRes['data']['demographic']);
        assert_same(1999, $malRes['data']['release_year']);

        // Successful MangaUpdates v1 normalization
        $muFetcher = static function (string $url, array $opts): array {
            $payload = array(
                'series_id' => 555,
                'title' => 'Ksatria Iro',
                'url' => 'https://www.mangaupdates.com/series/555/ksatria-iro',
                'description' => 'Kisah petualangan <i>hebat</i>.',
                'bayesian_rating' => 7.9,
                'type' => 'Manhua',
                'year' => '2022',
                'status' => 'Ongoing',
                'image' => array('url' => array('original' => 'https://cdn.mangaupdates.com/555.jpg')),
                'genres' => array(array('genre' => 'Fantasy')),
                'authors' => array(
                    array('name' => 'Author MU', 'type' => 'Author'),
                    array('name' => 'Artist MU', 'type' => 'Artist'),
                ),
            );
            return array('status' => 200, 'body' => (string) json_encode($payload), 'error' => '');
        };
        $muRes = ExternalTrackerService::fetchByIdOrUrl('mangaupdates', '555', $muFetcher);
        assert_true($muRes['ok'], 'MangaUpdates mock fetch must succeed');
        assert_same('manhua', $muRes['data']['type']);
        assert_same('releasing', $muRes['data']['status']);
        assert_same('Author MU', $muRes['data']['author']);
        assert_same('Artist MU', $muRes['data']['artist']);

        // mapGenresToCatalog deduplication
        $mapped = ExternalTrackerService::mapGenresToCatalog(array('Action', 'Aksi', 'ACTION', 'Fantasi', 'Fantasy', 'TidakAdaXYZ'));
        assert_same(2, count($mapped), 'mapGenresToCatalog must deduplicate EN/ID synonyms and skip unknown');

        // mergeNonDestructive immutability & preservation
        $existing = array(
            'title' => 'Judul Bahasa Indonesia',
            'synopsis' => 'Sinopsis lokal yang tidak boleh tertimpa.',
            'author' => '',
            'artist' => 'Artis Lokal',
            'cover_path' => '',
            'release_year' => null,
        );
        $fetched = array(
            'title' => 'English Title',
            'synopsis' => 'English synopsis.',
            'author' => 'API Author',
            'artist' => 'API Artist',
            'cover_url' => 'https://cdn.example.test/api.jpg',
            'release_year' => 2024,
        );
        $mergedKeep = ExternalTrackerService::mergeNonDestructive($existing, $fetched, false);
        assert_same('Judul Bahasa Indonesia', $existing['title'], 'mergeNonDestructive must not mutate input');
        assert_same('Judul Bahasa Indonesia', $mergedKeep['title'], 'Non-empty Indonesian title must be preserved');
        assert_same('Sinopsis lokal yang tidak boleh tertimpa.', $mergedKeep['synopsis'], 'Non-empty Indonesian synopsis must be preserved');
        assert_same('API Author', $mergedKeep['author'], 'Empty author must be filled from API');
        assert_same('Artis Lokal', $mergedKeep['artist'], 'Non-empty artist must be preserved');
        assert_same('https://cdn.example.test/api.jpg', $mergedKeep['cover_path'], 'Empty cover_path must be filled from cover_url');
        assert_same(2024, $mergedKeep['release_year']);

        $mergedOverwrite = ExternalTrackerService::mergeNonDestructive($existing, $fetched, true);
        assert_same('English Title', $mergedOverwrite['title'], 'Overwrite mode must replace title');
        assert_same('English synopsis.', $mergedOverwrite['synopsis'], 'Overwrite mode must replace synopsis');
        assert_same('API Artist', $mergedOverwrite['artist'], 'Overwrite mode must replace artist');
    } finally {
        foreach ($insertedGenreIds as $gid) {
            $pdo->prepare('DELETE FROM genres WHERE id = :id')->execute(array(':id' => $gid));
        }
    }
}

function test_admin_http_auth_and_super_admin_gates(): void
{
    admin_test_load_models();
    $pdo = db();
    $sfx = bin2hex(random_bytes(4));
    $user = admin_test_create_account('http_u_' . $sfx, 'user', 'UserHttp123!');
    $admin = admin_test_create_account('http_a_' . $sfx, 'admin', 'AdminHttp123!');
    $super = admin_test_create_account('http_s_' . $sfx, 'super_admin', 'SuperHttp123!');
    $annId = AdminSystemModel::saveAnnouncement($super, 'HTTP Ann ' . $sfx, 'Isi pengumuman HTTP.', true);

    $port = admin_test_find_free_port();
    $srv = admin_test_start_server($port);
    $base = 'http://127.0.0.1:' . $port;

    try {
        // 1. Login page loads cleanly as valid HTML5
        $loginPage = admin_test_http_request('GET', $base . '/admin/login.php');
        assert_same(200, $loginPage['status'], 'admin/login.php must return 200');
        admin_test_assert_html5_clean($loginPage['body'], 'admin/login.php');
        $csrf = admin_test_extract_csrf($loginPage['body']);
        assert_true($csrf !== '', 'admin/login.php must include CSRF input');

        // 2. Regular user MUST be rejected at admin/login.php
        $userTry = admin_test_http_request('POST', $base . '/admin/login.php', $loginPage['cookie'], array(
            '_csrf' => $csrf,
            'identifier' => $user['username'],
            'password' => $user['password'],
        ));
        assert_true($userTry['status'] === 200 || $userTry['status'] === 403, 'Regular user login must be rejected');
        assert_same('', $userTry['location'], 'Regular user must NOT be redirected to dashboard');

        // 3. Plain admin login succeeds
        $adminLogin = admin_test_http_request('POST', $base . '/admin/login.php', $loginPage['cookie'], array(
            '_csrf' => $csrf,
            'identifier' => $admin['username'],
            'password' => $admin['password'],
        ));
        assert_same(302, $adminLogin['status'], 'Plain admin login must redirect 302');
        $adminCookie = $adminLogin['cookie'];

        // Admin-allowed pages return 200 & clean HTML5
        foreach (array('index.php', 'comics.php', 'chapters.php', 'moderation.php') as $page) {
            $res = admin_test_http_request('GET', $base . '/admin/' . $page, $adminCookie);
            assert_same(200, $res['status'], 'Admin page ' . $page . ' must return 200');
            admin_test_assert_html5_clean($res['body'], 'admin/' . $page . ' (admin)');
        }

        // Super Admin-only pages MUST return 403 for plain admin
        foreach (array('announcements.php', 'ads_banner.php', 'titles.php', 'users.php', 'settings.php') as $page) {
            $res = admin_test_http_request('GET', $base . '/admin/' . $page, $adminCookie);
            assert_same(403, $res['status'], 'Super-only page ' . $page . ' must return 403 for plain admin');
        }

        // Plain admin attempting POST delete on announcement in moderation.php MUST return 403
        $modPage = admin_test_http_request('GET', $base . '/admin/moderation.php', $adminCookie);
        $adminCsrf = admin_test_extract_csrf($modPage['body']);
        $delAnnTry = admin_test_http_request('POST', $base . '/admin/moderation.php', $adminCookie, array(
            '_csrf' => $adminCsrf,
            'action' => 'post_delete',
            'post_id' => $annId,
        ));
        assert_same(403, $delAnnTry['status'], 'Plain admin POST delete on announcement must return 403');
        assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM community_posts WHERE id = ' . $annId)->fetchColumn());

        // 4. Super Admin login succeeds & accesses all Super Admin pages with 200
        $loginPage2 = admin_test_http_request('GET', $base . '/admin/login.php');
        $csrf2 = admin_test_extract_csrf($loginPage2['body']);
        $superLogin = admin_test_http_request('POST', $base . '/admin/login.php', $loginPage2['cookie'], array(
            '_csrf' => $csrf2,
            'identifier' => $super['username'],
            'password' => $super['password'],
        ));
        assert_same(302, $superLogin['status'], 'Super admin login must redirect 302');
        $superCookie = $superLogin['cookie'];

        foreach (array('announcements.php', 'ads_banner.php', 'titles.php', 'users.php', 'settings.php') as $page) {
            $res = admin_test_http_request('GET', $base . '/admin/' . $page, $superCookie);
            assert_same(200, $res['status'], 'Super-only page ' . $page . ' must return 200 for super_admin');
            admin_test_assert_html5_clean($res['body'], 'admin/' . $page . ' (super_admin)');
        }
    } finally {
        admin_test_stop_server($srv['proc'], $srv['pipes'], $srv['logs']);
        $pdo->prepare('DELETE FROM community_posts WHERE id = :id')->execute(array(':id' => $annId));
        $pdo->prepare('DELETE FROM users WHERE id IN (:u1, :u2, :u3)')
            ->execute(array(':u1' => $user['id'], ':u2' => $admin['id'], ':u3' => $super['id']));
    }
}

function test_admin_api_tracker_endpoint_and_chapter_preserve_order(): void
{
    admin_test_load_models();
    $root = admin_test_root();
    require_once $root . '/admin/api_tracker.php';

    $pdo = db();
    $sfx = bin2hex(random_bytes(4));
    $admin = admin_test_create_account('apitrk_' . $sfx, 'admin');
    $comicId = 0;
    $tmpFiles = array();

    try {
        start_app_session();
        $_SESSION = array();
        unset($_SERVER['HTTP_X_CSRF_TOKEN']);

        // 405 on GET
        $getRes = iro_admin_api_tracker_handle('GET', array('action' => 'search', 'query' => 'Solo'));
        assert_same(405, $getRes['status'], 'GET on api_tracker.php must return 405');

        // 401 when unauthenticated
        $unauth = iro_admin_api_tracker_handle('POST', array('action' => 'search', 'query' => 'Solo'));
        assert_same(401, $unauth['status'], 'Unauthenticated POST on api_tracker.php must return 401');

        // Authenticate as admin
        login_admin_session($admin);
        $csrf = csrf_token();

        // 403 on invalid / non-string CSRF
        $badCsrf = iro_admin_api_tracker_handle('POST', array('action' => 'search', 'query' => 'Solo', '_csrf' => array('bad')));
        assert_same(403, $badCsrf['status'], 'Non-string/invalid CSRF must return 403');

        // 400 on unknown action
        $badAction = iro_admin_api_tracker_handle('POST', array('action' => 'bogus', '_csrf' => $csrf));
        assert_same(400, $badAction['status'], 'Unknown action must return 400');

        // 502 on upstream HTTP 500
        $errFetcher = static function (string $url, array $opts): array {
            return array('status' => 500, 'body' => 'Error', 'error' => '');
        };
        $failRes = iro_admin_api_tracker_handle('POST', array(
            'action' => 'fetch',
            'provider' => 'anilist',
            'id_or_url' => '105398',
            '_csrf' => $csrf,
        ), $errFetcher);
        assert_same(502, $failRes['status'], 'Upstream failure must return 502');
        assert_false($failRes['payload']['ok']);

        // 200 on valid search & fetch
        $okSearchFetcher = static function (string $url, array $opts): array {
            return array(
                'status' => 200,
                'body' => (string) json_encode(array(
                    'data' => array(
                        'Page' => array(
                            'media' => array(
                                array(
                                    'id' => 105398,
                                    'siteUrl' => 'https://anilist.co/manga/105398',
                                    'title' => array('english' => 'Solo Leveling', 'romaji' => 'Na Honjaman Level Up'),
                                    'countryOfOrigin' => 'KR',
                                    'status' => 'FINISHED',
                                    'startDate' => array('year' => 2018),
                                    'averageScore' => 86,
                                    'genres' => array('Action'),
                                    'coverImage' => array('large' => 'https://s4.anilist.co/cover.jpg'),
                                ),
                            ),
                        ),
                    ),
                )),
                'error' => '',
            );
        };
        $okSearch = iro_admin_api_tracker_handle('POST', array(
            'action' => 'search',
            'provider' => 'anilist',
            'query' => 'Solo Leveling',
            '_csrf' => $csrf,
        ), $okSearchFetcher);
        assert_same(200, $okSearch['status'], 'Valid search POST must return 200');
        assert_true($okSearch['payload']['ok']);
        assert_same(1, count($okSearch['payload']['data']['items']));
        assert_same('Solo Leveling', $okSearch['payload']['data']['items'][0]['title']);

        // Fix #2: ChapterModel::createFromUploadedFiles(..., preserveOrder: true) keeps custom dragged order
        $comicId = AdminSystemModel::saveComic(array(
            'title' => 'Order Test Comic ' . $sfx,
            'type' => 'manga',
            'status' => 'releasing',
            'content_rating' => 'safe',
        ), $admin['id']);

        $basePng = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
            true
        );
        assert_true(is_string($basePng));
        $blobs = array(
            'page-10.png' => $basePng . str_repeat('A', 10),
            'page-2.png' => $basePng . str_repeat('B', 20),
            'page-1.png' => $basePng . str_repeat('C', 30),
        );
        $files = array();
        foreach ($blobs as $name => $bytes) {
            $tmp = tempnam(sys_get_temp_dir(), 'iro_ord_');
            assert_true($tmp !== false);
            file_put_contents($tmp, $bytes);
            $tmpFiles[] = $tmp;
            $files[] = array(
                'name' => $name,
                'tmp_name' => $tmp,
                'size' => strlen($bytes),
                'error' => UPLOAD_ERR_OK,
            );
        }

        $chId = ChapterModel::createFromUploadedFiles($comicId, 1.0, 'Custom Order', $files, $admin['id'], false, true);
        $ch = ChapterModel::getChapterWithPages($chId);
        assert_not_null($ch);
        assert_same(3, count($ch['pages']));
        assert_same(strlen($blobs['page-10.png']), filesize($root . '/' . $ch['pages'][0]['image_path']), 'Page 1 must be page-10.png when preserveOrder=true');
        assert_same(strlen($blobs['page-2.png']), filesize($root . '/' . $ch['pages'][1]['image_path']), 'Page 2 must be page-2.png when preserveOrder=true');
        assert_same(strlen($blobs['page-1.png']), filesize($root . '/' . $ch['pages'][2]['image_path']), 'Page 3 must be page-1.png when preserveOrder=true');

        // Default preserveOrder=false still sorts naturally (page-1, page-2, page-10)
        $chIdNat = ChapterModel::createFromUploadedFiles($comicId, 2.0, 'Natural Order', $files, $admin['id'], false, false);
        $chNat = ChapterModel::getChapterWithPages($chIdNat);
        assert_not_null($chNat);
        assert_same(strlen($blobs['page-1.png']), filesize($root . '/' . $chNat['pages'][0]['image_path']), 'Page 1 must be page-1.png when preserveOrder=false');
        assert_same(strlen($blobs['page-10.png']), filesize($root . '/' . $chNat['pages'][2]['image_path']), 'Page 3 must be page-10.png when preserveOrder=false');

        ChapterModel::deleteChapter($chId);
        ChapterModel::deleteChapter($chIdNat);
        AdminSystemModel::deleteComic($comicId);
        $comicId = 0;
    } finally {
        $_SESSION = array();
        foreach ($tmpFiles as $tf) {
            if (is_file($tf)) {
                @unlink($tf);
            }
        }
        if ($comicId > 0) {
            AdminSystemModel::deleteComic($comicId);
        }
        $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(array(':id' => $admin['id']));
    }
}
