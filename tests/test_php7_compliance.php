<?php

declare(strict_types=1);

function php7_audit_root(): string
{
    return dirname(__DIR__);
}

function php7_audit_collect_php_files(string $root): array
{
    $files = array();
    $skipDirs = array('.git', '.superpowers', 'node_modules', 'vendor');

    $dirIter = new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS);
    $filterIter = new RecursiveCallbackFilterIterator(
        $dirIter,
        static function (SplFileInfo $current, string $key, RecursiveDirectoryIterator $iterator) use ($skipDirs): bool {
            unset($key, $iterator);
            if ($current->isDir() && in_array($current->getFilename(), $skipDirs, true)) {
                return false;
            }
            return true;
        }
    );

    $iter = new RecursiveIteratorIterator($filterIter);
    foreach ($iter as $info) {
        if ($info->isFile() && strtolower($info->getExtension()) === 'php') {
            $files[] = $info->getPathname();
        }
    }
    sort($files);

    return $files;
}

function php7_audit_relative(string $root, string $absPath): string
{
    $normRoot = rtrim(str_replace('\\', '/', $root), '/') . '/';
    $normPath = str_replace('\\', '/', $absPath);
    if (strpos($normPath, $normRoot) === 0) {
        return substr($normPath, strlen($normRoot));
    }

    return $normPath;
}

function php7_audit_is_pure_php_file(string $relPath): bool
{
    if (preg_match('#^(config|models|api|tests)/[^/]+\.php$#', $relPath) === 1) {
        return true;
    }

    return in_array($relPath, array('includes/bootstrap_public.php', 'admin/api_tracker.php'), true);
}

function php7_audit_split_sql_statements(string $sql): array
{
    $statements = array();
    $lines = preg_split("/\r\n|\r|\n/", $sql);
    if (!is_array($lines)) {
        return $statements;
    }

    $buffer = '';
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || strpos($trimmed, '--') === 0) {
            continue;
        }
        $buffer .= ($buffer === '' ? '' : "\n") . $line;
        if (substr(rtrim($line), -1) === ';') {
            $statements[] = $buffer;
            $buffer = '';
        }
    }
    if (trim($buffer) !== '') {
        $statements[] = $buffer;
    }

    return $statements;
}

function php7_audit_truncate_all_tables(PDO $pdo): void
{
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    try {
        foreach ($tables as $tbl) {
            $name = (string) $tbl;
            if (preg_match('/^[a-zA-Z0-9_]+$/', $name) === 1) {
                $pdo->exec('TRUNCATE TABLE `' . $name . '`');
            }
        }
    } finally {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
}

function test_all_php_files_lint_and_php74_compliance(): void
{
    $root = php7_audit_root();
    $files = php7_audit_collect_php_files($root);
    assert_true(count($files) >= 50, 'Expected at least 50 PHP files in repo, found ' . count($files));

    $forbiddenCodeFuncs = array(
        'str_contains',
        'str_starts_with',
        'str_ends_with',
    );
    $legacyMysqlPattern = '/\bmysql_(connect|pconnect|select_db|query|unbuffered_query|fetch_array|fetch_assoc|fetch_row|fetch_object|num_rows|real_escape_string|escape_string|insert_id|close|error|errno|affected_rows)\b/i';

    foreach ($files as $absPath) {
        $rel = php7_audit_relative($root, $absPath);

        $out = array();
        $code = 0;
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($absPath) . ' 2>&1', $out, $code);
        assert_same(0, $code, 'php -l failed on ' . $rel . ': ' . implode(' ', $out));

        $src = file_get_contents($absPath);
        assert_true(is_string($src), 'Could not read ' . $rel);

        // Scan raw tokens for tags, legacy mysql_*, and PHP 8-only syntax
        $tokens = token_get_all($src);
        $tokenCount = count($tokens);
        $hasClosingTag = false;

        for ($i = 0; $i < $tokenCount; $i++) {
            $tok = $tokens[$i];
            if (!is_array($tok)) {
                continue;
            }
            $tid = $tok[0];
            $text = $tok[1];

            if ($tid === T_CLOSE_TAG) {
                $hasClosingTag = true;
            }

            // Detect real PHP short open tags "<? " (ignoring "<?php", "<?=", and XML declarations inside HTML)
            if ($tid === T_OPEN_TAG && stripos($text, '<?php') !== 0) {
                assert_true(false, 'Forbidden short open tag in ' . $rel);
            }

            // Inspect code outside strings/comments/inline HTML
            if ($tid === T_STRING) {
                $lower = strtolower($text);
                if (preg_match($legacyMysqlPattern, $lower) === 1) {
                    assert_true(false, 'Forbidden legacy mysql_* call (' . $text . ') in ' . $rel);
                }
                if (in_array($lower, $forbiddenCodeFuncs, true)) {
                    $prev = $i - 1;
                    while ($prev >= 0 && is_array($tokens[$prev]) && in_array($tokens[$prev][0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true)) {
                        $prev--;
                    }
                    $prevIsMethod = ($prev >= 0 && is_array($tokens[$prev]) && in_array($tokens[$prev][0], array(T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION), true));
                    if (!$prevIsMethod) {
                        assert_true(false, 'Forbidden PHP 8-only function ' . $text . '() in ' . $rel);
                    }
                }
                if ($lower === 'match') {
                    $next = $i + 1;
                    while ($next < $tokenCount && is_array($tokens[$next]) && in_array($tokens[$next][0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true)) {
                        $next++;
                    }
                    $prev = $i - 1;
                    while ($prev >= 0 && is_array($tokens[$prev]) && in_array($tokens[$prev][0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true)) {
                        $prev--;
                    }
                    $prevIsMember = ($prev >= 0 && is_array($tokens[$prev]) && in_array($tokens[$prev][0], array(T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION), true));
                    if (!$prevIsMember && $next < $tokenCount && $tokens[$next] === '(') {
                        assert_true(false, 'Forbidden PHP 8-only match() expression in ' . $rel);
                    }
                }
            }

            if ($tid === T_INLINE_HTML) {
                assert_false(strpos($text, '<' . '%') !== false, 'Forbidden ASP tag in ' . $rel);
                assert_same(
                    0,
                    preg_match('/<script\b[^>]*\blanguage\s*=\s*["\']?php\b/i', $text),
                    'Forbidden <script language="php"> tag in ' . $rel
                );
                assert_same(
                    0,
                    preg_match('/<\?(?!php\b|=|xml\b)/i', $text),
                    'Forbidden short open tag in ' . $rel
                );
            }
        }

        // Also guard against PHP 8 T_MATCH token when running under PHP 8.x!
        if (defined('T_MATCH')) {
            foreach ($tokens as $tok) {
                if (is_array($tok) && $tok[0] === T_MATCH) {
                    assert_true(false, 'Forbidden PHP 8 T_MATCH expression in ' . $rel);
                }
            }
        }

        if (php7_audit_is_pure_php_file($rel)) {
            assert_same(0, strpos($src, '<?php'), 'Pure PHP file must start with <?php: ' . $rel);
            assert_false($hasClosingTag, 'Pure PHP file must omit closing tag: ' . $rel);
        }
    }
}

function test_seed_local_assets_exist_and_are_safe_svg(): void
{
    $root = php7_audit_root();
    $seedPath = $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'seed.sql';
    assert_true(is_file($seedPath), 'Missing database/seed.sql');

    $sql = file_get_contents($seedPath);
    assert_true(is_string($sql) && $sql !== '', 'database/seed.sql is empty');

    $matches = array();
    preg_match_all("#uploads/seed/[a-zA-Z0-9_./-]+#", $sql, $matches);
    $paths = array_values(array_unique($matches[0]));
    assert_true(count($paths) >= 40, 'Expected >= 40 distinct local seed assets referenced in seed.sql, got ' . count($paths));

    foreach ($paths as $relAsset) {
        $abs = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relAsset);
        assert_true(is_file($abs), 'Seed asset missing on disk: ' . $relAsset);
        $size = filesize($abs);
        assert_true($size !== false && $size > 100, 'Seed asset is empty or too small: ' . $relAsset);

        if (strtolower((string) pathinfo($abs, PATHINFO_EXTENSION)) === 'svg') {
            $svg = file_get_contents($abs);
            assert_true(is_string($svg), 'Cannot read SVG asset: ' . $relAsset);
            assert_contains('<svg', $svg, 'Invalid SVG header in ' . $relAsset);
            assert_same(0, preg_match('/<script\b|<foreignObject\b|\bon[a-z]+\s*=/i', $svg), 'Unsafe SVG content in ' . $relAsset);

            $prevErrors = libxml_use_internal_errors(true);
            $xml = simplexml_load_string($svg);
            $xmlErrors = libxml_get_errors();
            libxml_clear_errors();
            libxml_use_internal_errors($prevErrors);
            assert_true($xml !== false && count($xmlErrors) === 0, 'Malformed SVG XML in ' . $relAsset);
        }
    }
}

function test_seed_sql_imports_cleanly_and_is_consistent(): void
{
    require_once php7_audit_root() . '/config/database.php';
    require_once php7_audit_root() . '/config/helpers.php';

    $pdo = db();
    $dbName = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
    assert_same('iro_komik_test', $dbName, 'Seed import test must run strictly against iro_komik_test');

    $seedPath = php7_audit_root() . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'seed.sql';
    $sql = file_get_contents($seedPath);
    assert_true(is_string($sql) && $sql !== '', 'Cannot read database/seed.sql');

    $statements = php7_audit_split_sql_statements($sql);
    assert_true(count($statements) >= 100, 'Expected full seed SQL statement list');

    try {
        foreach ($statements as $stmtSql) {
            $pdo->exec($stmtSql);
        }

        // Catalog counts & Safe constraints
        assert_same(28, (int) $pdo->query('SELECT COUNT(*) FROM comics')->fetchColumn(), 'Expected 28 seeded comics');
        assert_same(28, (int) $pdo->query("SELECT COUNT(*) FROM comics WHERE content_rating = 'safe'")->fetchColumn(), 'All seeded comics must be safe');
        assert_same(10, (int) $pdo->query('SELECT COUNT(*) FROM comics WHERE is_featured_hero = 1')->fetchColumn(), 'Expected 10 Hero Spotlight comics');
        assert_true((int) $pdo->query("SELECT COUNT(*) FROM comics WHERE status = 'finished'")->fetchColumn() >= 8, 'Expected >= 8 finished comics');
        assert_same(27, (int) $pdo->query('SELECT COUNT(*) FROM genres')->fetchColumn(), 'Expected 27 genres');
        assert_same(9, (int) $pdo->query('SELECT COUNT(*) FROM formats')->fetchColumn(), 'Expected 9 formats');
        assert_true((int) $pdo->query('SELECT COUNT(*) FROM chapters')->fetchColumn() >= 60, 'Expected >= 60 chapters');
        assert_true((int) $pdo->query('SELECT COUNT(*) FROM chapter_pages')->fetchColumn() >= 200, 'Expected >= 200 chapter_pages');
        assert_true((int) $pdo->query('SELECT COUNT(*) FROM comic_views_log')->fetchColumn() > 0, 'Expected seeded comic_views_log rows');

        // Hero order continuity 1..10
        $heroOrders = $pdo->query('SELECT hero_order FROM comics WHERE is_featured_hero = 1 ORDER BY hero_order ASC')->fetchAll(PDO::FETCH_COLUMN);
        assert_same(range(1, 10), array_map('intval', $heroOrders), 'Hero orders must be exact sequence 1..10');

        // Demo accounts password_verify() & roles
        $expectedAccounts = array(
            'superadmin' => array('pass' => 'SuperAdmin#2026', 'role' => 'super_admin'),
            'admin_editor' => array('pass' => 'AdminIro#2026', 'role' => 'admin'),
            'pembaca' => array('pass' => 'Pembaca#2026', 'role' => 'user'),
            'nadiam' => array('pass' => 'Nadia#2026', 'role' => 'user'),
        );
        $uStmt = $pdo->prepare('SELECT password_hash, role, status FROM users WHERE username = :u LIMIT 1');
        foreach ($expectedAccounts as $uname => $spec) {
            $uStmt->execute(array(':u' => $uname));
            $row = $uStmt->fetch(PDO::FETCH_ASSOC);
            assert_true(is_array($row), 'Missing demo account: ' . $uname);
            assert_same($spec['role'], (string) $row['role'], 'Unexpected role for ' . $uname);
            assert_same('active', (string) $row['status'], 'Demo account must be active: ' . $uname);
            assert_true(password_verify($spec['pass'], (string) $row['password_hash']), 'password_verify failed for ' . $uname);
        }

        // Exact rating consistency across comics, user_ratings, and reviews
        $ratingMismatch = (int) $pdo->query(
            'SELECT COUNT(*) FROM comics c
             LEFT JOIN (
                 SELECT comic_id, COUNT(*) AS cnt, ROUND(AVG(score), 2) AS avg_s FROM (
                     SELECT comic_id, (score * 2.0) AS score FROM user_ratings
                     UNION ALL
                     SELECT comic_id, (score * 1.0) AS score FROM reviews
                 ) x GROUP BY comic_id
             ) calc ON calc.comic_id = c.id
             WHERE c.rating_count <> COALESCE(calc.cnt, 0)
                OR ABS(c.avg_rating - COALESCE(calc.avg_s, 0.00)) > 0.01'
        )->fetchColumn();
        assert_same(0, $ratingMismatch, 'Seeded comics avg_rating/rating_count must match user_ratings + reviews');

        // Reading history page bounds consistency
        $badHistory = (int) $pdo->query(
            'SELECT COUNT(*) FROM reading_history rh
             LEFT JOIN (SELECT chapter_id, COUNT(*) AS pcnt FROM chapter_pages GROUP BY chapter_id) cp ON cp.chapter_id = rh.chapter_id
             WHERE rh.last_page < 1 OR rh.last_page > COALESCE(cp.pcnt, 0)'
        )->fetchColumn();
        assert_same(0, $badHistory, 'Seeded reading_history.last_page must fall within chapter page count');

        // Community announcement & poll consistency
        $pinnedAnnouncements = (int) $pdo->query(
            "SELECT COUNT(*) FROM community_posts p
             INNER JOIN users u ON u.id = p.user_id
             WHERE p.category = 'announcement' AND p.is_pinned = 1 AND u.role = 'super_admin'"
        )->fetchColumn();
        assert_true($pinnedAnnouncements >= 1, 'Expected >= 1 pinned Super Admin announcement');
        assert_true((int) $pdo->query('SELECT COUNT(*) FROM community_polls')->fetchColumn() >= 1, 'Expected >= 1 community poll');
        $pollMismatch = (int) $pdo->query(
            'SELECT COUNT(*) FROM community_poll_options o
             LEFT JOIN (SELECT option_id, COUNT(*) AS vc FROM community_poll_votes GROUP BY option_id) v ON v.option_id = o.id
             WHERE o.votes_count <> COALESCE(v.vc, 0)'
        )->fetchColumn();
        assert_same(0, $pollMismatch, 'Poll option votes_count must match community_poll_votes');

        // Seeded Super Admin title missions consistency
        assert_true(
            (int) $pdo->query('SELECT COUNT(*) FROM title_missions WHERE is_active = 1')->fetchColumn() >= 8,
            'Expected >= 8 active Super Admin title missions in seed.sql'
        );

        // Required site_settings
        get_all_settings(true);
        assert_same('0', get_setting('maintenance_mode', '1'));
        assert_same('0', get_setting('emergency_strip_enabled', '1'));
        assert_same('1', get_setting('ad_top_enabled', '0'));
        assert_same('1', get_setting('ad_bottom_enabled', '0'));
        assert_same('0', get_setting('poptab_enabled', '1'));
        assert_same('4', get_setting('poptab_cooldown_min', '0'));
        assert_true(get_setting('social_telegram', '') !== '', 'social_telegram setting required');
        assert_true(get_setting('social_discord', '') !== '', 'social_discord setting required');
        assert_true(get_setting('social_instagram', '') !== '', 'social_instagram setting required');
    } finally {
        php7_audit_truncate_all_tables($pdo);
        get_all_settings(true);
    }
}
