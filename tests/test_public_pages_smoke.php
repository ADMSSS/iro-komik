<?php

declare(strict_types=1);

function smoke_root(): string
{
    return dirname(__DIR__);
}

function smoke_public_files(): array
{
    return array(
        'includes/bootstrap_public.php',
        'includes/head.php',
        'includes/navbar.php',
        'includes/bottom_nav.php',
        'includes/footer.php',
        'includes/modals.php',
        'includes/ad_banner.php',
        'includes/comic_card.php',
        'includes/share_bar.php',
        'index.php',
        'browse.php',
        'comic.php',
        'read.php',
        'collections.php',
        'community.php',
        'user.php',
        'contact.php',
        'privacy.php',
        'maintenance.php',
        '404.php',
    );
}

function smoke_http_get(string $url, string $cookie = ''): array
{
    $reqHeaders = array();
    if ($cookie !== '') {
        $reqHeaders[] = 'Cookie: ' . $cookie;
    }
    $context = stream_context_create(array(
        'http' => array(
            'method' => 'GET',
            'header' => implode("\r\n", $reqHeaders),
            'ignore_errors' => true,
            'timeout' => 8,
            'follow_location' => 0,
        ),
    ));

    $body = @file_get_contents($url, false, $context);
    $headers = isset($http_response_header) && is_array($http_response_header) ? $http_response_header : array();
    $status = 0;
    if (isset($headers[0]) && preg_match('/\s(\d{3})\s/', $headers[0], $m) === 1) {
        $status = (int) $m[1];
    }

    $setCookie = $cookie;
    foreach ($headers as $h) {
        if (stripos($h, 'Set-Cookie:') === 0) {
            $raw = trim(substr($h, strlen('Set-Cookie:')));
            $pair = explode(';', $raw)[0];
            if (strpos($pair, 'IROKOMIKSESSID=') === 0) {
                $setCookie = $pair;
            }
        }
    }

    return array(
        'status' => $status,
        'headers' => $headers,
        'body' => is_string($body) ? $body : '',
        'cookie' => $setCookie,
    );
}

function smoke_http_post_json(string $url, array $payload, string $cookie, string $csrf): array
{
    $context = stream_context_create(array(
        'http' => array(
            'method' => 'POST',
            'header' => implode("\r\n", array(
                'Content-Type: application/json; charset=utf-8',
                'X-CSRF-Token: ' . $csrf,
                'Cookie: ' . $cookie,
            )),
            'content' => (string) json_encode($payload),
            'ignore_errors' => true,
            'timeout' => 8,
            'follow_location' => 0,
        ),
    ));

    $body = @file_get_contents($url, false, $context);
    $headers = isset($http_response_header) && is_array($http_response_header) ? $http_response_header : array();
    $status = 0;
    if (isset($headers[0]) && preg_match('/\s(\d{3})\s/', $headers[0], $m) === 1) {
        $status = (int) $m[1];
    }
    $newCookie = $cookie;
    foreach ($headers as $h) {
        if (stripos($h, 'Set-Cookie:') === 0) {
            $raw = trim(substr($h, strlen('Set-Cookie:')));
            $pair = explode(';', $raw)[0];
            if (strpos($pair, 'IROKOMIKSESSID=') === 0) {
                $newCookie = $pair;
            }
        }
    }

    return array(
        'status' => $status,
        'body' => is_string($body) ? $body : '',
        'cookie' => $newCookie,
    );
}

function smoke_find_free_port(): int
{
    $sock = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    assert_true($sock !== false, 'Failed to allocate free TCP port: ' . $errstr);
    $name = stream_socket_get_name($sock, false);
    fclose($sock);
    assert_true(is_string($name) && strpos($name, ':') !== false, 'Invalid socket name');
    $parts = explode(':', $name);

    return (int) end($parts);
}

function smoke_start_server(int $port): array
{
    $root = smoke_root();
    $phpBin = PHP_BINARY;
    $testDb = (string) (getenv('IRO_DB_NAME') ?: 'iro_komik_test');
    $cmd = sprintf('"%s" -S 127.0.0.1:%d -t "%s"', $phpBin, $port, $root);
    $stdoutFile = tempnam(sys_get_temp_dir(), 'iro_srv_out_');
    $stderrFile = tempnam(sys_get_temp_dir(), 'iro_srv_err_');
    assert_true($stdoutFile !== false && $stderrFile !== false, 'Failed to allocate temp log files');

    $descriptors = array(
        0 => array('pipe', 'r'),
        1 => array('file', $stdoutFile, 'w'),
        2 => array('file', $stderrFile, 'w'),
    );
    $env = getenv();
    if (!is_array($env)) {
        $env = array();
    }
    $env['IRO_DB_NAME'] = $testDb;

    $proc = proc_open($cmd, $descriptors, $pipes, $root, $env);
    assert_true(is_resource($proc), 'Failed to start PHP built-in server');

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
        smoke_stop_server($proc, $pipes, array($stdoutFile, $stderrFile));
        assert_true(false, 'PHP built-in server did not become ready on port ' . $port);
    }

    return array('proc' => $proc, 'pipes' => $pipes, 'logs' => array($stdoutFile, $stderrFile));
}

function smoke_stop_server($proc, array $pipes, array $logs = array()): void
{
    foreach ($pipes as $pipe) {
        if (is_resource($pipe)) {
            @fclose($pipe);
        }
    }
    if (is_resource($proc)) {
        @proc_terminate($proc);
        @proc_close($proc);
    }
    foreach ($logs as $logPath) {
        if (is_string($logPath) && is_file($logPath)) {
            @unlink($logPath);
        }
    }
}

function smoke_http_post_form(string $url, array $fields, string $cookie = ''): array
{
    $headers = array('Content-Type: application/x-www-form-urlencoded');
    if ($cookie !== '') {
        $headers[] = 'Cookie: ' . $cookie;
    }
    $context = stream_context_create(array(
        'http' => array(
            'method' => 'POST',
            'header' => implode("\r\n", $headers),
            'content' => http_build_query($fields),
            'ignore_errors' => true,
            'timeout' => 8,
            'follow_location' => 0,
        ),
    ));

    $body = @file_get_contents($url, false, $context);
    $respHeaders = isset($http_response_header) && is_array($http_response_header) ? $http_response_header : array();
    $status = 0;
    if (isset($respHeaders[0]) && preg_match('/\s(\d{3})\s/', $respHeaders[0], $m) === 1) {
        $status = (int) $m[1];
    }

    return array('status' => $status, 'body' => is_string($body) ? $body : '', 'headers' => $respHeaders);
}

function smoke_assert_valid_html_shell(string $html, string $label): void
{
    $trimmed = ltrim($html);
    assert_true(
        stripos($trimmed, '<!doctype html>') === 0,
        $label . ': must start with <!doctype html>'
    );
    assert_contains('<html lang="id"', $html, $label . ': missing <html lang="id"');

    $hasTitle = preg_match('/<title>(.+?)<\/title>/is', $html, $tm) === 1 && trim(strip_tags($tm[1])) !== '';
    assert_true($hasTitle, $label . ': missing non-empty <title>');

    foreach (array('Warning:', 'Notice:', 'Fatal error:', 'Parse error:', 'Deprecated:', 'Uncaught ') as $errNeedle) {
        assert_false(
            strpos($html, $errNeedle) !== false,
            $label . ': PHP error text leaked in HTML: ' . $errNeedle
        );
    }

    assert_false(
        stripos($html, '/admin/') !== false,
        $label . ': public page must never expose /admin/ link or path'
    );

    // Ensure unique HTML id attributes (ignore script blocks)
    $noScripts = preg_replace('/<script\b[^>]*>[\s\S]*?<\/script>/i', '', $html);
    if (!is_string($noScripts)) {
        $noScripts = $html;
    }
    preg_match_all('/\sid="([^"]+)"/', $noScripts, $idMatches);
    $seenIds = array();
    foreach ($idMatches[1] as $id) {
        assert_false(isset($seenIds[$id]), $label . ': duplicate HTML id="' . $id . '"');
        $seenIds[$id] = true;
    }

    // Ensure every <img> has an alt attribute
    preg_match_all('/<img\b[^>]*>/i', $noScripts, $imgMatches);
    foreach ($imgMatches[0] as $imgTag) {
        assert_true(
            preg_match('/\balt\s*=/i', $imgTag) === 1,
            $label . ': <img> missing alt attribute: ' . $imgTag
        );
    }

    // Check HTML5 nesting & ARIA invariants using DOMDocument + XPath
    if (class_exists('DOMDocument')) {
        $dom = new DOMDocument();
        $prevUseErrors = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>' . $noScripts);
        libxml_clear_errors();
        libxml_use_internal_errors($prevUseErrors);

        $xpath = new DOMXPath($dom);
        $spanForms = $xpath->query('//span//form');
        assert_same(0, $spanForms !== false ? $spanForms->length : 0, $label . ': invalid <form> nested inside <span>');

        $rolelessDivAria = $xpath->query('//div[@aria-label and not(@role)]');
        assert_same(0, $rolelessDivAria !== false ? $rolelessDivAria->length : 0, $label . ': role-less <div> with aria-label');
    }
}

function smoke_seed_fixtures(): array
{
    require_once smoke_root() . '/config/database.php';
    require_once smoke_root() . '/config/helpers.php';
    require_once smoke_root() . '/models/GamificationModel.php';
    require_once smoke_root() . '/models/CollectionModel.php';
    require_once smoke_root() . '/models/CommunityModel.php';
    require_once smoke_root() . '/models/ReviewCommentModel.php';
    require_once smoke_root() . '/models/UserLibraryModel.php';

    $pdo = db();
    $sfx = bin2hex(random_bytes(4));
    $ids = array(
        'user_id' => 0,
        'comic_ids' => array(),
        'chapter_id' => 0,
        'genre_id' => 0,
        'tag_id' => 0,
        'format_id' => 0,
        'collection_id' => 0,
        'post_id' => 0,
        'primary_slug' => 'smoke-primary-' . $sfx,
        'zero_slug' => 'smoke-zero-ch-' . $sfx,
        'username' => 'smoke_reader_' . $sfx,
        'email' => 'secret_smoke_' . $sfx . '@example.com',
        'prev_settings' => array(),
    );

    $settingKeys = array('maintenance_mode', 'emergency_strip_enabled', 'emergency_strip_text', 'ad_top_enabled', 'ad_bottom_enabled');
    $selSet = $pdo->prepare('SELECT setting_value FROM site_settings WHERE setting_key = :k LIMIT 1');
    foreach ($settingKeys as $sk) {
        $selSet->execute(array(':k' => $sk));
        $val = $selSet->fetchColumn();
        $ids['prev_settings'][$sk] = $val === false ? null : (string) $val;
    }

    $updSet = $pdo->prepare(
        'INSERT INTO site_settings (setting_key, setting_value) VALUES (:k, :v)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    $updSet->execute(array(':k' => 'maintenance_mode', ':v' => '0'));
    $updSet->execute(array(':k' => 'emergency_strip_enabled', ':v' => '1'));
    $updSet->execute(array(':k' => 'emergency_strip_text', ':v' => 'Info Darurat Smoke Test'));
    $updSet->execute(array(':k' => 'ad_top_enabled', ':v' => '1'));
    $updSet->execute(array(':k' => 'ad_bottom_enabled', ':v' => '1'));

    $pdo->prepare('INSERT INTO genres (name, slug) VALUES (:n, :s)')
        ->execute(array(':n' => 'Smoke Aksi ' . $sfx, ':s' => 'smoke-aksi-' . $sfx));
    $ids['genre_id'] = (int) $pdo->lastInsertId();

    $pdo->prepare('INSERT INTO tags (name, slug) VALUES (:n, :s)')
        ->execute(array(':n' => 'Smoke Tag ' . $sfx, ':s' => 'smoke-tag-' . $sfx));
    $ids['tag_id'] = (int) $pdo->lastInsertId();

    $pdo->prepare('INSERT INTO formats (name, slug) VALUES (:n, :s)')
        ->execute(array(':n' => 'Smoke Full Color ' . $sfx, ':s' => 'smoke-color-' . $sfx));
    $ids['format_id'] = (int) $pdo->lastInsertId();

    $uStmt = $pdo->prepare(
        "INSERT INTO users (username, display_name, email, password_hash, role, status, iro_xp)
         VALUES (:u, :d, :e, :p, 'user', 'active', 320)"
    );
    $uStmt->execute(array(
        ':u' => $ids['username'],
        ':d' => 'Pembaca Smoke',
        ':e' => $ids['email'],
        ':p' => password_hash('SmokePass123!', PASSWORD_DEFAULT),
    ));
    $ids['user_id'] = (int) $pdo->lastInsertId();
    GamificationModel::syncTitles($ids['user_id']);

    $cStmt = $pdo->prepare(
        "INSERT INTO comics (slug, title, alt_titles, synopsis, cover_path, type, status, content_rating, demographic, release_year, author, artist, views_count, followers_count, avg_rating, rating_count, is_featured_hero, hero_order)
         VALUES (:slug, :title, :alt, :syn, '', :type, :status, 'safe', 'shounen', 2025, 'Author Smoke', 'Artist Smoke', :views, :fol, 8.50, 1, :hero, :horder)"
    );

    for ($i = 1; $i <= 3; $i++) {
        $slug = $i === 1 ? $ids['primary_slug'] : 'smoke-comic-' . $i . '-' . $sfx;
        $cStmt->execute(array(
            ':slug' => $slug,
            ':title' => 'Komik Smoke ' . $i,
            ':alt' => 'Smoke Alt ' . $i,
            ':syn' => 'Sinopsis contoh untuk pengujian halaman publik ' . $i . '.',
            ':type' => $i === 2 ? 'manhwa' : 'manga',
            ':status' => $i === 3 ? 'finished' : 'releasing',
            ':views' => 100 + $i * 20,
            ':fol' => 10 + $i,
            ':hero' => 1,
            ':horder' => $i,
        ));
        $cid = (int) $pdo->lastInsertId();
        $ids['comic_ids'][] = $cid;

        $pdo->prepare('INSERT INTO comic_genres (comic_id, genre_id) VALUES (:c, :g)')->execute(array(':c' => $cid, ':g' => $ids['genre_id']));
        $pdo->prepare('INSERT INTO comic_tags (comic_id, tag_id) VALUES (:c, :t)')->execute(array(':c' => $cid, ':t' => $ids['tag_id']));
        $pdo->prepare('INSERT INTO comic_formats (comic_id, format_id) VALUES (:c, :f)')->execute(array(':c' => $cid, ':f' => $ids['format_id']));

        $chStmt = $pdo->prepare('INSERT INTO chapters (comic_id, chapter_number, title, views_count, published_at) VALUES (:c, 1.00, :t, 10, NOW())');
        $chStmt->execute(array(':c' => $cid, ':t' => 'Awal Petualangan'));
        $chId = (int) $pdo->lastInsertId();
        if ($i === 1) {
            $ids['chapter_id'] = $chId;
            $pdo->prepare("INSERT INTO chapter_pages (chapter_id, page_number, image_source_type, image_path) VALUES (:ch, 1, 'url', 'https://example.com/page1.jpg'), (:ch2, 2, 'url', 'https://example.com/page2.jpg')")
                ->execute(array(':ch' => $chId, ':ch2' => $chId));
            $pdo->prepare("INSERT INTO comic_trackers (comic_id, provider, external_id, external_url, external_score) VALUES (:c, 'anilist', '12345', 'https://anilist.co/manga/12345', 8.70)")
                ->execute(array(':c' => $cid));
        }
    }

    $primaryComicId = $ids['comic_ids'][0];

    // Seed a zero-chapter comic with multibyte UTF-8 synopsis crossing byte 155
    $mbSynopsis = str_repeat('Petualangan ', 12) . '— élan café 日本語テスト lanjutan panjang.';
    $cStmt->execute(array(
        ':slug' => $ids['zero_slug'],
        ':title' => 'Komik Nol Bab Smoke',
        ':alt' => 'Zero Smoke',
        ':syn' => $mbSynopsis,
        ':type' => 'manga',
        ':status' => 'not_yet_released',
        ':views' => 5,
        ':fol' => 1,
        ':hero' => 0,
        ':horder' => 99,
    ));
    $ids['comic_ids'][] = (int) $pdo->lastInsertId();

    $pdo->prepare("INSERT INTO user_follows (user_id, comic_id, folder_status, notify_enabled) VALUES (:u, :c, 'reading', 1)")
        ->execute(array(':u' => $ids['user_id'], ':c' => $primaryComicId));
    UserLibraryModel::addChaptersToQueue($ids['user_id'], array($ids['chapter_id']));
    ReviewCommentModel::saveReview($ids['user_id'], $primaryComicId, 'recommended', 9, 'Cerita sangat seru dan rapi.');
    ReviewCommentModel::addComment($ids['user_id'], 'comic', $primaryComicId, 'Komentar awal dengan ||spoiler tersembunyi||.');
    ReviewCommentModel::addComment($ids['user_id'], 'chapter', $ids['chapter_id'], 'Rahasia akhir bab tanpa pipa', null, true);

    $ids['collection_id'] = CollectionModel::create($ids['user_id'], 'Koleksi Smoke ' . $sfx, 'Deskripsi koleksi smoke.', true);
    CollectionModel::toggleItem($ids['collection_id'], $ids['user_id'], $primaryComicId);
    ReviewCommentModel::addComment($ids['user_id'], 'collection', $ids['collection_id'], 'Spoiler koleksi tanpa pipa', null, true);

    $ids['post_id'] = CommunityModel::createPost(
        $ids['user_id'],
        'theory',
        'Teori Smoke ' . $sfx,
        'Isi teori dengan ||rahasia besar||.',
        $primaryComicId,
        array('question' => 'Siapa tokoh terkuat?', 'options' => array('Tokoh A', 'Tokoh B')),
        false
    );
    ReviewCommentModel::addComment($ids['user_id'], 'post', $ids['post_id'], 'Spoiler thread tanpa pipa', null, true);

    return $ids;
}

function smoke_cleanup_fixtures(array $ids): void
{
    $pdo = db();
    if (!empty($ids['post_id'])) {
        $pdo->prepare('DELETE FROM community_posts WHERE id = :id')->execute(array(':id' => (int) $ids['post_id']));
    }
    if (!empty($ids['collection_id'])) {
        $pdo->prepare('DELETE FROM collections WHERE id = :id')->execute(array(':id' => (int) $ids['collection_id']));
    }
    if (!empty($ids['user_id'])) {
        $pdo->prepare('DELETE FROM comments WHERE user_id = :u')->execute(array(':u' => (int) $ids['user_id']));
        $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(array(':id' => (int) $ids['user_id']));
    }
    foreach ($ids['comic_ids'] as $cid) {
        $pdo->prepare('DELETE FROM comics WHERE id = :id')->execute(array(':id' => (int) $cid));
    }
    if (!empty($ids['genre_id'])) {
        $pdo->prepare('DELETE FROM genres WHERE id = :id')->execute(array(':id' => (int) $ids['genre_id']));
    }
    if (!empty($ids['tag_id'])) {
        $pdo->prepare('DELETE FROM tags WHERE id = :id')->execute(array(':id' => (int) $ids['tag_id']));
    }
    if (!empty($ids['format_id'])) {
        $pdo->prepare('DELETE FROM formats WHERE id = :id')->execute(array(':id' => (int) $ids['format_id']));
    }

    $delSet = $pdo->prepare('DELETE FROM site_settings WHERE setting_key = :k');
    $updSet = $pdo->prepare(
        'INSERT INTO site_settings (setting_key, setting_value) VALUES (:k, :v)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    foreach ($ids['prev_settings'] as $sk => $val) {
        if ($val === null) {
            $delSet->execute(array(':k' => $sk));
        } else {
            $updSet->execute(array(':k' => $sk, ':v' => $val));
        }
    }
    get_all_settings(true);
}

function test_public_php_lint_and_constraints(): void
{
    $root = smoke_root();
    $files = smoke_public_files();

    $forbidden = array(
        'legacy mysql_*' => '/\bmysql_[a-z_]+\s*\(/i',
        'asp tag' => '/<%/',
        'short open tag' => '/<\?(?!php\b|=|xml\b)/i',
        'php8 str_contains' => '/\bstr_contains\s*\(/',
        'php8 str_starts_with' => '/\bstr_starts_with\s*\(/',
        'php8 str_ends_with' => '/\bstr_ends_with\s*\(/',
        'php8 match expr' => '/(?<![a-zA-Z0-9_])match\s*\(/',
        'admin path leak' => '#/admin/#i',
    );

    foreach ($files as $rel) {
        $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        assert_true(is_file($path), 'Missing public file: ' . $rel);

        $out = array();
        $code = 0;
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($path) . ' 2>&1', $out, $code);
        assert_same(0, $code, 'php -l failed on ' . $rel . ': ' . implode(' ', $out));

        $src = file_get_contents($path);
        assert_true(is_string($src), 'Could not read ' . $rel);

        if ($rel === 'includes/bootstrap_public.php') {
            assert_same(0, strpos($src, '<?php'), 'bootstrap_public.php must start with <?php');
            assert_false(strpos($src, '?' . '>') !== false, 'bootstrap_public.php must omit closing ?>');
        }

        foreach ($forbidden as $label => $regex) {
            assert_same(0, preg_match($regex, $src), 'Forbidden ' . $label . ' in ' . $rel);
        }
    }
}

function test_public_pages_http_smoke_and_html_validity(): void
{
    $fixtures = smoke_seed_fixtures();
    $port = smoke_find_free_port();
    $srv = smoke_start_server($port);
    $base = 'http://127.0.0.1:' . $port;

    try {
        // Home Varian A
        $home = smoke_http_get($base . '/index.php');
        assert_same(200, $home['status'], 'index.php should return 200');
        smoke_assert_valid_html_shell($home['body'], 'index.php');
        assert_contains('data-carousel="coverflow"', $home['body']);
        assert_contains('data-carousel="row"', $home['body']);
        assert_contains('ad-banner-top', $home['body']);
        assert_contains('ad-banner-bottom', $home['body']);
        assert_contains('Seri Tamat', $home['body']);
        assert_contains('Jelajah Genre', $home['body']);
        assert_contains('Info Darurat Smoke Test', $home['body']);
        assert_false(strpos($home['body'], 'class="share-count"') !== false, 'Home share bar must not display share count');
        foreach (array('fb', 'x', 'messenger', 'reddit', 'wa', 'tg', 'copy') as $net) {
            assert_contains('data-share-network="' . $net . '"', $home['body'], 'Home share bar missing ' . $net);
        }
        foreach (array('Top 10 Uploaders', 'Install PWA', 'User Collections', 'Latest Posts', 'Latest Reviews', 'Latest Comments', 'Recently Added') as $excluded) {
            assert_false(stripos($home['body'], $excluded) !== false, 'Home Varian A must exclude widget: ' . $excluded);
        }

        // Browse (grid & list)
        $browse = smoke_http_get($base . '/browse.php?q=Komik%20Smoke');
        assert_same(200, $browse['status'], 'browse.php should return 200');
        smoke_assert_valid_html_shell($browse['body'], 'browse.php');
        assert_contains('Komik Smoke 1', $browse['body']);

        $browseList = smoke_http_get($base . '/browse.php?view=list&q=Komik%20Smoke');
        assert_same(200, $browseList['status'], 'browse.php list should return 200');
        smoke_assert_valid_html_shell($browseList['body'], 'browse.php?view=list');
        assert_contains('browse-list', $browseList['body']);

        // Comic Detail
        $detail = smoke_http_get($base . '/comic.php?slug=' . rawurlencode($fixtures['primary_slug']));
        assert_same(200, $detail['status'], 'comic.php should return 200');
        smoke_assert_valid_html_shell($detail['body'], 'comic.php');
        assert_contains('data-comic-detail', $detail['body']);
        assert_contains('id="tabChapters"', $detail['body']);
        assert_contains('id="tabReviews"', $detail['body']);
        assert_contains('id="tabComments"', $detail['body']);
        assert_contains('aria-selected="true"', $detail['body']);
        assert_contains('aria-controls="tabChapters"', $detail['body']);
        assert_contains('data-review-filter="recommended"', $detail['body']);
        assert_false(strpos($detail['body'], 'data-review-sort') !== false, 'Review sort pills must be removed');
        assert_false(strpos($detail['body'], 'mobile-quick-tabs') !== false, 'Mobile quick tabs must be removed');
        assert_contains('data-toggle-notify', $detail['body']);
        assert_contains('bell-ico', $detail['body'], 'Notify control must use the bell icon');
        assert_contains('id="collectionDropdown" style="width:270px;padding:10px;" role="region"', $detail['body']);
        assert_contains('Komik Serupa', $detail['body']);
        assert_contains('Catatan Pribadi', $detail['body']);
        assert_false(stripos($detail['body'], 'Sepuh') !== false, 'Comic Detail must not include Sepuh stat');
        assert_contains('class="share-count"', $detail['body'], 'Comic detail share bar must display share count');
        foreach (array('fb', 'x', 'messenger', 'reddit', 'wa', 'tg', 'copy') as $net) {
            assert_contains('data-share-network="' . $net . '"', $detail['body'], 'Detail share bar missing ' . $net);
        }

        // Zero-chapter comic detail (disabled button + multibyte UTF-8 meta description)
        $zeroDetail = smoke_http_get($base . '/comic.php?slug=' . rawurlencode($fixtures['zero_slug']));
        assert_same(200, $zeroDetail['status'], 'Zero-chapter comic.php should return 200');
        smoke_assert_valid_html_shell($zeroDetail['body'], 'comic.php (0 chapters)');
        assert_contains('<button type="button" class="btn btn-block muted" disabled>', $zeroDetail['body']);
        if (preg_match('/<meta name="description" content="([^"]*)"/', $zeroDetail['body'], $dm) === 1 && function_exists('mb_check_encoding')) {
            assert_true(mb_check_encoding($dm[1], 'UTF-8'), 'comic.php meta description must remain valid UTF-8');
        }

        // Reader (verify ads are outside #readerCanvas using DOMDocument/XPath)
        $reader = smoke_http_get($base . '/read.php?chapter_id=' . $fixtures['chapter_id']);
        assert_same(200, $reader['status'], 'read.php should return 200');
        smoke_assert_valid_html_shell($reader['body'], 'read.php');
        assert_contains('id="readerCanvas"', $reader['body']);
        assert_contains('id="readerDock"', $reader['body']);
        assert_contains('id="readerChapterModal"', $reader['body']);
        assert_contains('id="readerSettingsPanel"', $reader['body']);
        assert_contains('fetchpriority="high" decoding="async"', $reader['body']);
        assert_contains('loading="lazy" decoding="async"', $reader['body']);
        assert_contains('Pengaturan Baca', $reader['body']);
        assert_contains('data-reader-mode="long"', $reader['body']);
        assert_contains('data-reader-mode="webtoon"', $reader['body']);
        assert_contains('data-reader-mode="paged"', $reader['body']);
        assert_contains('data-reader-fit="fit-width"', $reader['body']);
        assert_contains('data-reader-fit="fit-height"', $reader['body']);
        assert_contains('data-reader-bg="white"', $reader['body']);
        assert_false(stripos($reader['body'], 'Double page') !== false, 'Double page must be excluded');
        assert_false(stripos($reader['body'], 'Page alignment') !== false, 'Page alignment must be excluded');
        assert_false(stripos($reader['body'], 'Reading direction') !== false, 'Reading direction must be excluded');
        $rDom = new DOMDocument();
        $rPrev = libxml_use_internal_errors(true);
        $rDom->loadHTML('<?xml encoding="utf-8" ?>' . $reader['body']);
        libxml_clear_errors();
        libxml_use_internal_errors($rPrev);
        $rXpath = new DOMXPath($rDom);
        $canvasNodes = $rXpath->query('//*[@id="readerCanvas"]');
        assert_same(1, $canvasNodes !== false ? $canvasNodes->length : 0, 'Reader must contain exactly one #readerCanvas');
        $nestedAds = $rXpath->query('//*[@id="readerCanvas"]//*[contains(concat(" ", normalize-space(@class), " "), " ad-banner ")]');
        assert_same(0, $nestedAds !== false ? $nestedAds->length : 0, 'Ads must never appear inside #readerCanvas');
        assert_contains('aria-label="Tampilkan spoiler">Rahasia akhir bab tanpa pipa</span>', $reader['body'], 'read.php must mask has_spoiler comment');

        // Collections
        $cols = smoke_http_get($base . '/collections.php');
        assert_same(200, $cols['status'], 'collections.php should return 200');
        smoke_assert_valid_html_shell($cols['body'], 'collections.php');

        $colDetail = smoke_http_get($base . '/collections.php?id=' . $fixtures['collection_id']);
        assert_same(200, $colDetail['status'], 'collections.php?id should return 200');
        smoke_assert_valid_html_shell($colDetail['body'], 'collections.php?id');
        assert_contains('user.php?u=' . rawurlencode($fixtures['username']), $colDetail['body']);
        assert_contains('aria-label="Tampilkan spoiler">Spoiler koleksi tanpa pipa</span>', $colDetail['body'], 'collections.php must mask has_spoiler comment');

        // Community
        $comm = smoke_http_get($base . '/community.php');
        assert_same(200, $comm['status'], 'community.php should return 200');
        smoke_assert_valid_html_shell($comm['body'], 'community.php');
        assert_false(stripos($comm['body'], 'Premium') !== false, 'Community must not have Premium category');
        assert_contains('[Spoiler]', $comm['body'], 'Community feed must mask spoiler blocks');
        assert_false(stripos($comm['body'], 'rahasia besar') !== false, 'Community feed must not leak raw spoiler text');

        $thread = smoke_http_get($base . '/community.php?post=' . $fixtures['post_id']);
        assert_same(200, $thread['status'], 'community.php?post should return 200');
        smoke_assert_valid_html_shell($thread['body'], 'community.php?post');
        assert_contains('Masuk untuk Vote', $thread['body']);
        assert_contains('Masuk untuk Berkomentar', $thread['body']);
        assert_contains('user.php?u=' . rawurlencode($fixtures['username']), $thread['body']);
        assert_contains('aria-label="Tampilkan spoiler">Spoiler thread tanpa pipa</span>', $thread['body'], 'community.php must mask has_spoiler comment');

        // User guest empty state & public profile privacy
        $userGuest = smoke_http_get($base . '/user.php');
        assert_same(200, $userGuest['status'], 'user.php guest should return 200');
        smoke_assert_valid_html_shell($userGuest['body'], 'user.php (guest)');
        assert_contains('data-modal-open="authModal"', $userGuest['body']);

        $userPub = smoke_http_get($base . '/user.php?u=' . rawurlencode($fixtures['username']));
        assert_same(200, $userPub['status'], 'user.php?u should return 200');
        smoke_assert_valid_html_shell($userPub['body'], 'user.php?u');
        assert_contains('Iro XP', $userPub['body']);
        assert_contains('Gelar', $userPub['body']);
        assert_contains('role="progressbar"', $userPub['body']);
        assert_contains('Bookmark', $userPub['body']);
        assert_contains('Postingan', $userPub['body']);
        assert_contains('Komentar', $userPub['body']);
        assert_false(stripos($userPub['body'], $fixtures['email']) !== false, 'Public profile must NEVER leak email address');

        $userPubComments = smoke_http_get($base . '/user.php?u=' . rawurlencode($fixtures['username']) . '&ptab=comments');
        assert_same(200, $userPubComments['status'], 'user.php?u&ptab=comments should return 200');
        smoke_assert_valid_html_shell($userPubComments['body'], 'user.php?u&ptab=comments');
        assert_contains('aria-label="Tampilkan spoiler">Spoiler thread tanpa pipa</span>', $userPubComments['body'], 'user.php public comments must mask has_spoiler comment');

        // Contact & Privacy & 404 + invalid CSRF POST guard
        $contact = smoke_http_get($base . '/contact.php');
        assert_same(200, $contact['status'], 'contact.php should return 200');
        smoke_assert_valid_html_shell($contact['body'], 'contact.php');

        $beforeContacts = (int) db()->query('SELECT COUNT(*) FROM contact_messages')->fetchColumn();
        $badContact = smoke_http_post_form($base . '/contact.php', array(
            '_csrf' => 'invalid-csrf-token',
            'email' => $fixtures['email'],
            'subject' => 'Should Be Rejected',
            'message' => 'CSRF check message',
        ), $contact['cookie']);
        assert_same(302, $badContact['status'], 'contact.php invalid CSRF should redirect');
        $afterContacts = (int) db()->query('SELECT COUNT(*) FROM contact_messages')->fetchColumn();
        assert_same($beforeContacts, $afterContacts, 'contact.php invalid CSRF must not insert message');

        $privacy = smoke_http_get($base . '/privacy.php');
        assert_same(200, $privacy['status'], 'privacy.php should return 200');
        smoke_assert_valid_html_shell($privacy['body'], 'privacy.php');

        $notFound = smoke_http_get($base . '/comic.php?slug=tidak-ada-smoke-404');
        assert_same(404, $notFound['status'], 'Missing comic should return HTTP 404');
        smoke_assert_valid_html_shell($notFound['body'], '404.php');

        // Authenticated user smoke across Home + Detail + Reader(queue) + all 6 user.php tabs
        $meRes = smoke_http_get($base . '/api/auth.php?action=me');
        $meJson = json_decode($meRes['body'], true);
        assert_true(is_array($meJson) && !empty($meJson['data']['csrf_token']), 'Failed to read CSRF token from api/auth.php');
        $loginRes = smoke_http_post_json(
            $base . '/api/auth.php',
            array('action' => 'login', 'identifier' => $fixtures['username'], 'password' => 'SmokePass123!'),
            $meRes['cookie'],
            (string) $meJson['data']['csrf_token']
        );
        assert_same(200, $loginRes['status'], 'Smoke user login must return 200');
        $authCookie = $loginRes['cookie'];

        $authHome = smoke_http_get($base . '/index.php', $authCookie);
        assert_same(200, $authHome['status'], 'Auth index.php should return 200');
        smoke_assert_valid_html_shell($authHome['body'], 'index.php (auth)');
        assert_contains('id="avatarDropdown"', $authHome['body']);
        assert_contains('id="notifPopup"', $authHome['body']);
        assert_contains('Bab Baru dari Komik Diikuti', $authHome['body']);
        assert_contains('Rekomendasi Untukmu', $authHome['body']);

        $authDetail = smoke_http_get($base . '/comic.php?slug=' . rawurlencode($fixtures['primary_slug']), $authCookie);
        assert_same(200, $authDetail['status'], 'Auth comic.php should return 200');
        smoke_assert_valid_html_shell($authDetail['body'], 'comic.php (auth)');
        assert_contains('id="myNoteInput"', $authDetail['body']);
        assert_contains('id="reviewForm"', $authDetail['body']);
        assert_contains('id="commentForm"', $authDetail['body']);

        $authReader = smoke_http_get($base . '/read.php?chapter_id=' . $fixtures['chapter_id'] . '&queue=1', $authCookie);
        assert_same(200, $authReader['status'], 'Auth read.php?queue=1 should return 200');
        smoke_assert_valid_html_shell($authReader['body'], 'read.php (auth queue)');
        assert_contains('Mode Antrean Aktif', $authReader['body']);

        foreach (array('profile', 'library', 'history', 'queue', 'collections', 'notifications') as $uTab) {
            $uRes = smoke_http_get($base . '/user.php?tab=' . $uTab, $authCookie);
            assert_same(200, $uRes['status'], 'Auth user.php?tab=' . $uTab . ' should return 200');
            smoke_assert_valid_html_shell($uRes['body'], 'user.php?tab=' . $uTab);
            if ($uTab === 'profile') {
                assert_contains('role="progressbar"', $uRes['body']);
                assert_contains('>Antrean Baca</a>', $uRes['body'], 'Queue tab label must omit counter');
                assert_false(strpos($uRes['body'], 'user.php?tab=notifications">Notifikasi</a>') !== false, 'Profile tab bar must omit Notifikasi tab');
                assert_false(stripos($uRes['body'], 'name="bio"') !== false, 'Edit Profile must omit Bio field');
                assert_false(stripos($uRes['body'], 'social_links') !== false, 'Edit Profile must omit Social Links field');
            }
            if ($uTab === 'queue') {
                assert_contains('Mulai Baca Antrean', $uRes['body'], 'Queue tab should render seeded queue item');
            }
        }

        // Verify invalid CSRF POST on user.php?tab=profile does not mutate DB
        $badProf = smoke_http_post_form($base . '/user.php?tab=profile', array(
            '_csrf' => 'invalid-csrf-token',
            'action' => 'update_profile',
            'display_name' => 'Hacked Name',
            'username' => $fixtures['username'],
            'email' => $fixtures['email'],
        ), $authCookie);
        assert_same(302, $badProf['status'], 'user.php invalid CSRF should redirect');
        $chkName = db()->prepare('SELECT display_name FROM users WHERE id = :id LIMIT 1');
        $chkName->execute(array(':id' => $fixtures['user_id']));
        assert_same('Pembaca Smoke', (string) $chkName->fetchColumn(), 'user.php invalid CSRF must not update profile');
    } finally {
        smoke_stop_server($srv['proc'], $srv['pipes'], $srv['logs']);
        smoke_cleanup_fixtures($fixtures);
    }
}

function test_maintenance_mode_returns_503(): void
{
    require_once smoke_root() . '/config/database.php';
    require_once smoke_root() . '/config/helpers.php';

    $pdo = db();
    $prev = $pdo->query("SELECT setting_value FROM site_settings WHERE setting_key = 'maintenance_mode' LIMIT 1")->fetchColumn();
    $pdo->prepare(
        "INSERT INTO site_settings (setting_key, setting_value) VALUES ('maintenance_mode', '1')
         ON DUPLICATE KEY UPDATE setting_value = '1'"
    )->execute();
    get_all_settings(true);

    $port = smoke_find_free_port();
    $srv = smoke_start_server($port);
    $base = 'http://127.0.0.1:' . $port;

    try {
        $res = smoke_http_get($base . '/index.php');
        assert_same(503, $res['status'], 'Maintenance mode must return HTTP 503');
        smoke_assert_valid_html_shell($res['body'], 'maintenance.php');
        assert_contains('Pemeliharaan', $res['body']);
    } finally {
        smoke_stop_server($srv['proc'], $srv['pipes'], $srv['logs']);
        if ($prev === false) {
            $pdo->prepare("DELETE FROM site_settings WHERE setting_key = 'maintenance_mode'")->execute();
        } else {
            $pdo->prepare("UPDATE site_settings SET setting_value = :v WHERE setting_key = 'maintenance_mode'")
                ->execute(array(':v' => (string) $prev));
        }
        get_all_settings(true);
    }
}

function test_render_comment_body_spoiler_masking(): void
{
    require_once smoke_root() . '/includes/bootstrap_public.php';

    // Flagged spoiler without ||...|| wraps full escaped body
    $flagged = iro_render_comment_body("Ending <script>alert(1)</script>\nBaris 2", true);
    assert_contains('<span class="spoiler" role="button" tabindex="0" aria-label="Tampilkan spoiler">', $flagged);
    assert_contains('&lt;script&gt;alert(1)&lt;/script&gt;<br>', $flagged);
    assert_false(strpos($flagged, '<script>') !== false, 'Must escape HTML in flagged spoiler');

    // Flagged spoiler with unclosed || also wraps full body
    $unclosed = iro_render_comment_body('Awal ||tidak ditutup', true);
    assert_contains('<span class="spoiler" role="button" tabindex="0" aria-label="Tampilkan spoiler">Awal ||tidak ditutup</span>', $unclosed);

    // Flagged spoiler with explicit ||...|| delegates to inline spoiler rendering
    $inline = iro_render_comment_body('Depan ||inti spoiler|| belakang', true);
    assert_contains('Depan <span class="spoiler"', $inline);
    assert_contains('>inti spoiler</span> belakang', $inline);

    // Non-flagged comment with ||...|| masks only inline spoiler
    $inlineUnflagged = iro_render_comment_body('Teks ||rahasia|| biasa', false);
    assert_contains('Teks <span class="spoiler"', $inlineUnflagged);
    assert_contains('>rahasia</span> biasa', $inlineUnflagged);

    // Normal comment has no spoiler wrapper
    $plain = iro_render_comment_body('Komentar normal <b>aman</b>', false);
    assert_false(strpos($plain, 'class="spoiler"') !== false);
    assert_contains('&lt;b&gt;aman&lt;/b&gt;', $plain);
}

function test_gzip_asset_budget_after_public_templates(): void
{
    $root = smoke_root();
    $assets = array(
        'assets/css/themes.css',
        'assets/css/app.css',
        'assets/css/mobile.css',
        'assets/js/theme.js',
        'assets/js/app.js',
        'assets/js/carousel.js',
        'assets/js/context-queue.js',
        'assets/js/comic-detail.js',
        'assets/js/reader.js',
        'assets/js/mobile-nav.js',
    );
    $combined = '';
    foreach ($assets as $rel) {
        $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        $content = file_get_contents($path);
        assert_true(is_string($content), 'Missing asset: ' . $rel);
        $combined .= $content . "\n";
    }
    $gzipped = gzencode($combined, 9);
    assert_true(is_string($gzipped), 'gzencode failed');
    assert_true(strlen($gzipped) < 51200, 'Combined gzip CSS+JS exceeded 50 KB budget: ' . strlen($gzipped));
}
