<?php

declare(strict_types=1);

function lib_test_root(): string
{
    return dirname(__DIR__);
}

function lib_test_load(): void
{
    $root = lib_test_root();
    require_once $root . '/config/database.php';
    require_once $root . '/config/helpers.php';
    assert_true(is_file($root . '/models/ComicModel.php'), 'Missing models/ComicModel.php');
    assert_true(is_file($root . '/models/UserLibraryModel.php'), 'Missing models/UserLibraryModel.php');
    assert_true(is_file($root . '/models/GamificationModel.php'), 'Missing models/GamificationModel.php');
    require_once $root . '/models/ComicModel.php';
    require_once $root . '/models/GamificationModel.php';
    require_once $root . '/models/UserLibraryModel.php';
}

function lib_test_reset_db(): void
{
    $pdo = db();
    $tables = array(
        'notifications',
        'announcement_reads',
        'community_poll_votes',
        'community_poll_options',
        'community_polls',
        'community_post_votes',
        'community_posts',
        'comment_votes',
        'comments',
        'review_votes',
        'reviews',
        'collection_likes',
        'collection_items',
        'collections',
        'comic_views_log',
        'user_comic_notes',
        'reading_queue',
        'reading_history',
        'user_ratings',
        'user_follows',
        'chapter_pages',
        'chapters',
        'comic_trackers',
        'comic_formats',
        'comic_tags',
        'comic_genres',
        'comics',
        'user_titles',
        'users',
    );
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    try {
        foreach ($tables as $table) {
            $pdo->exec('TRUNCATE TABLE ' . $table);
        }
    } finally {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
}

function lib_test_insert_user(string $username, string $email, array $overrides = array()): int
{
    $pdo = db();
    $defaults = array(
        'display_name' => 'Display ' . $username,
        'password_hash' => '$2y$10$secretHashValueForTestOnly1234567890abcdefghijk',
        'role' => 'user',
        'avatar_path' => '/uploads/avatars/' . $username . '.png',
        'banner_path' => '/uploads/banners/' . $username . '.jpg',
        'iro_xp' => 0,
        'status' => 'active',
    );
    $row = array_merge($defaults, $overrides);
    $stmt = $pdo->prepare(
        'INSERT INTO users (username, display_name, email, password_hash, role, avatar_path, banner_path, iro_xp, status)
         VALUES (:u, :d, :e, :p, :r, :a, :b, :x, :s)'
    );
    $stmt->execute(array(
        ':u' => $username,
        ':d' => $row['display_name'],
        ':e' => $email,
        ':p' => $row['password_hash'],
        ':r' => $row['role'],
        ':a' => $row['avatar_path'],
        ':b' => $row['banner_path'],
        ':x' => $row['iro_xp'],
        ':s' => $row['status'],
    ));

    return (int) $pdo->lastInsertId();
}

function lib_test_insert_comic(string $slug, string $title, array $overrides = array()): int
{
    $pdo = db();
    $defaults = array(
        'alt_titles' => '',
        'synopsis' => 'Sinopsis ' . $title,
        'cover_path' => '/uploads/covers/' . $slug . '.webp',
        'type' => 'manga',
        'status' => 'releasing',
        'content_rating' => 'safe',
        'demographic' => 'shounen',
        'release_year' => 2024,
        'author' => 'Penulis',
        'artist' => 'Ilustrator',
        'followers_count' => 0,
        'avg_rating' => 0.00,
        'rating_count' => 0,
    );
    $row = array_merge($defaults, $overrides);
    $stmt = $pdo->prepare(
        'INSERT INTO comics (
            slug, title, alt_titles, synopsis, cover_path, type, status, content_rating,
            demographic, release_year, author, artist, followers_count, avg_rating, rating_count
        ) VALUES (
            :slug, :title, :alt_titles, :synopsis, :cover_path, :type, :status, :content_rating,
            :demographic, :release_year, :author, :artist, :followers_count, :avg_rating, :rating_count
        )'
    );
    $stmt->execute(array(
        ':slug' => $slug,
        ':title' => $title,
        ':alt_titles' => $row['alt_titles'],
        ':synopsis' => $row['synopsis'],
        ':cover_path' => $row['cover_path'],
        ':type' => $row['type'],
        ':status' => $row['status'],
        ':content_rating' => $row['content_rating'],
        ':demographic' => $row['demographic'],
        ':release_year' => $row['release_year'],
        ':author' => $row['author'],
        ':artist' => $row['artist'],
        ':followers_count' => $row['followers_count'],
        ':avg_rating' => $row['avg_rating'],
        ':rating_count' => $row['rating_count'],
    ));

    return (int) $pdo->lastInsertId();
}

function lib_test_insert_chapter(int $comicId, float $num, string $title, string $publishedAt): int
{
    $pdo = db();
    $stmt = $pdo->prepare(
        'INSERT INTO chapters (comic_id, chapter_number, title, published_at)
         VALUES (:c, :n, :t, :p)'
    );
    $stmt->execute(array(
        ':c' => $comicId,
        ':n' => $num,
        ':t' => $title,
        ':p' => $publishedAt,
    ));

    return (int) $pdo->lastInsertId();
}

function lib_test_collect_keys(array $data): array
{
    $keys = array();
    foreach ($data as $k => $v) {
        if (is_string($k)) {
            $keys[] = strtolower($k);
        }
        if (is_array($v)) {
            $keys = array_merge($keys, lib_test_collect_keys($v));
        }
    }

    return $keys;
}

function test_library_gamification_php7_compatibility_and_interface(): void
{
    lib_test_load();
    $files = array(
        lib_test_root() . '/models/UserLibraryModel.php',
        lib_test_root() . '/models/GamificationModel.php',
    );
    $forbidden = array(
        'closing php tag' => '?' . '>',
        'legacy mysql extension' => 'mysql' . '_',
        'php8 str_contains' => 'str_' . 'contains(',
        'php8 str_starts_with' => 'str_' . 'starts_with(',
        'php8 str_ends_with' => 'str_' . 'ends_with(',
        'php8 match expr' => 'ma' . 'tch (',
        'php8 match expr tight' => 'ma' . 'tch(',
    );

    foreach ($files as $path) {
        $src = file_get_contents($path);
        assert_true(is_string($src), 'Failed to read ' . $path);
        assert_same(0, strpos($src, '<?php'), basename($path) . ' must start with <?php');
        foreach ($forbidden as $label => $needle) {
            assert_false(strpos($src, $needle) !== false, 'Forbidden ' . $label . ' in ' . basename($path));
        }
    }

    assert_same(
        array('reading', 'completed', 'on_hold', 'plan_to_read', 'dropped', 'marinating'),
        UserLibraryModel::ALLOWED_FOLDERS
    );
    assert_same(30, UserLibraryModel::MAX_QUEUE_SIZE);
    assert_same(6, count(GamificationModel::RANKS));

    $libMethods = array(
        'setFollowStatus',
        'getUserComicState',
        'toggleNotify',
        'setRating',
        'saveNote',
        'recordReadProgress',
        'getFollowedNewChapters',
        'getFollowedList',
        'getReadHistory',
        'addChaptersToQueue',
        'getQueue',
        'removeFromQueue',
        'clearQueue',
        'popNextQueueItem',
    );
    foreach ($libMethods as $m) {
        assert_true(method_exists('UserLibraryModel', $m), 'Missing UserLibraryModel::' . $m);
    }

    $gamMethods = array(
        'awardXp',
        'getRankInfo',
        'describeMission',
        'listMissions',
        'getMissionById',
        'saveMission',
        'toggleMission',
        'deleteMission',
        'syncTitles',
        'getUserMissionProgress',
        'getPublicProfile',
    );
    foreach ($gamMethods as $m) {
        assert_true(method_exists('GamificationModel', $m), 'Missing GamificationModel::' . $m);
    }
}

function test_library_follow_folders_unfollow_notify_and_lists(): void
{
    lib_test_load();
    lib_test_reset_db();

    try {
        $sqlMode = (string) db()->query('SELECT @@sql_mode')->fetchColumn();
        assert_contains('ONLY_FULL_GROUP_BY', $sqlMode);

        $u1 = lib_test_insert_user('fol_user1', 'fol1@example.com');
        $u2 = lib_test_insert_user('fol_user2', 'fol2@example.com');
        $c1 = lib_test_insert_comic('komik-satu', 'Komik Satu 100%', array('alt_titles' => 'Alt Satu'));
        $c2 = lib_test_insert_comic('komik-dua', 'Komik Dua', array('type' => 'manhwa'));
        $c3 = lib_test_insert_comic('komik-tiga', 'Komik Tiga');

        $now = time();
        $ch1a = lib_test_insert_chapter($c1, 1.0, 'Bab 1', date('Y-m-d H:i:s', $now - 7200));
        lib_test_insert_chapter($c1, 2.0, 'Bab 2', date('Y-m-d H:i:s', $now - 1800));
        lib_test_insert_chapter($c2, 5.0, 'Bab 5', date('Y-m-d H:i:s', $now - 600));

        // Initial state before follow
        $initState = UserLibraryModel::getUserComicState($u1, $c1);
        assert_false($initState['following']);
        assert_null($initState['folder_status']);
        assert_false($initState['notify_enabled']);
        assert_null($initState['user_rating']);
        assert_same('', $initState['note_text']);
        assert_null($initState['last_read_chapter_id']);
        assert_null($initState['last_read_chapter_number']);

        // Invalid folder must throw
        assert_throws('InvalidArgumentException', static function () use ($u1, $c1): void {
            UserLibraryModel::setFollowStatus($u1, $c1, 'invalid_folder');
        });

        // Cycle through all 6 allowed folders; followers_count must stay 1
        foreach (UserLibraryModel::ALLOWED_FOLDERS as $folder) {
            $res = UserLibraryModel::setFollowStatus($u1, $c1, $folder);
            assert_true($res['following'], 'Must be following in folder ' . $folder);
            assert_same($folder, $res['folder_status']);
            assert_true($res['notify_enabled']);
            assert_same(1, $res['followers_count'], 'Folder change must not double-count followers');
        }

        // Second user follows c1 -> followers_count becomes 2
        $res2 = UserLibraryModel::setFollowStatus($u2, $c1, 'plan_to_read');
        assert_same(2, $res2['followers_count']);

        // Unfollow user 1 -> followers_count becomes 1
        $unfollow = UserLibraryModel::setFollowStatus($u1, $c1, null);
        assert_false($unfollow['following']);
        assert_null($unfollow['folder_status']);
        assert_false($unfollow['notify_enabled']);
        assert_same(1, $unfollow['followers_count']);

        // Redundant unfollow does not decrement below 1
        $unfollowAgain = UserLibraryModel::setFollowStatus($u1, $c1, null);
        assert_same(1, $unfollowAgain['followers_count']);

        // Verify DB column matches
        $dbFollowers = (int) db()->query('SELECT followers_count FROM comics WHERE id = ' . $c1)->fetchColumn();
        assert_same(1, $dbFollowers);

        // toggleNotify on unfollowed comic auto-follows with 'reading' and increments followers_count
        $notifyOn = UserLibraryModel::toggleNotify($u1, $c1);
        assert_true($notifyOn);
        $stateAfterToggle = UserLibraryModel::getUserComicState($u1, $c1);
        assert_true($stateAfterToggle['following']);
        assert_same('reading', $stateAfterToggle['folder_status']);
        assert_true($stateAfterToggle['notify_enabled']);
        assert_same(2, (int) db()->query('SELECT followers_count FROM comics WHERE id = ' . $c1)->fetchColumn());

        // Toggle off then on again
        assert_false(UserLibraryModel::toggleNotify($u1, $c1));
        assert_true(UserLibraryModel::toggleNotify($u1, $c1));

        // Follow c2 in 'marinating', record progress on c1 chapter 1 (1 of 2 chapters = 50%)
        UserLibraryModel::setFollowStatus($u1, $c2, 'marinating');
        UserLibraryModel::setFollowStatus($u1, $c3, 'on_hold');
        UserLibraryModel::recordReadProgress($u1, $c1, $ch1a, 7, true);

        // getFollowedNewChapters: c2 (600s ago) before c1 (1800s ago); c3 has no chapter so excluded
        $newCh = UserLibraryModel::getFollowedNewChapters($u1, 10);
        assert_same(2, count($newCh));
        assert_same('komik-dua', $newCh[0]['comic_slug']);
        assert_equals(5.0, $newCh[0]['latest_chapter_number']);
        assert_same('komik-satu', $newCh[1]['comic_slug']);
        assert_equals(2.0, $newCh[1]['latest_chapter_number']);

        // getFollowedList: all
        $listAll = UserLibraryModel::getFollowedList($u1, 'all', '', 'updated', 1, 2);
        assert_same(3, $listAll['total']);
        assert_same(2, $listAll['total_pages']);
        assert_same(2, count($listAll['items']));
        assert_same('komik-dua', $listAll['items'][0]['comic_slug']);
        assert_same(1, $listAll['items'][1]['read_chapters']);
        assert_same(2, $listAll['items'][1]['total_chapters']);

        // Filter by folder
        $listMarinating = UserLibraryModel::getFollowedList($u1, 'marinating');
        assert_same(1, $listMarinating['total']);
        assert_same('komik-dua', $listMarinating['items'][0]['comic_slug']);

        // Search with literal '%' escaped properly
        $listSearch = UserLibraryModel::getFollowedList($u1, 'all', '100%');
        assert_same(1, $listSearch['total']);
        assert_same('komik-satu', $listSearch['items'][0]['comic_slug']);

        // Sort title_az
        $listAz = UserLibraryModel::getFollowedList($u1, 'all', '', 'title_az');
        assert_same('komik-dua', $listAz['items'][0]['comic_slug']);
        assert_same('komik-satu', $listAz['items'][1]['comic_slug']);
        assert_same('komik-tiga', $listAz['items'][2]['comic_slug']);
    } finally {
        lib_test_reset_db();
    }
}

function test_library_my_note_isolation_truncation_and_delete(): void
{
    lib_test_load();
    lib_test_reset_db();

    try {
        $u1 = lib_test_insert_user('note_a', 'note_a@example.com');
        $u2 = lib_test_insert_user('note_b', 'note_b@example.com');
        $c1 = lib_test_insert_comic('note-comic', 'Note Comic');

        assert_true(UserLibraryModel::saveNote($u1, $c1, '  Catatan rahasia user A  '));
        assert_true(UserLibraryModel::saveNote($u2, $c1, 'Catatan pribadi user B'));

        assert_same('Catatan rahasia user A', UserLibraryModel::getUserComicState($u1, $c1)['note_text']);
        assert_same('Catatan pribadi user B', UserLibraryModel::getUserComicState($u2, $c1)['note_text']);

        // Truncate at 2000 characters
        $longNote = str_repeat('é', 2500);
        assert_true(UserLibraryModel::saveNote($u1, $c1, $longNote));
        $savedLong = UserLibraryModel::getUserComicState($u1, $c1)['note_text'];
        assert_same(2000, mb_strlen($savedLong, 'UTF-8'), 'Note must be capped at 2000 characters');

        // Empty / whitespace deletes row for u1 only; u2 remains untouched
        assert_true(UserLibraryModel::saveNote($u1, $c1, "   \n\t  "));
        assert_same('', UserLibraryModel::getUserComicState($u1, $c1)['note_text']);
        $u1Rows = (int) db()->query('SELECT COUNT(*) FROM user_comic_notes WHERE user_id = ' . $u1)->fetchColumn();
        assert_same(0, $u1Rows, 'Blank note must delete row');
        assert_same('Catatan pribadi user B', UserLibraryModel::getUserComicState($u2, $c1)['note_text']);
    } finally {
        lib_test_reset_db();
    }
}

function test_library_rating_recalculate_and_history_progress(): void
{
    lib_test_load();
    lib_test_reset_db();

    try {
        $u1 = lib_test_insert_user('rate_u1', 'rate1@example.com');
        $u2 = lib_test_insert_user('rate_u2', 'rate2@example.com');
        $c1 = lib_test_insert_comic('rate-comic', 'Rate Comic');
        $c2 = lib_test_insert_comic('hist-comic', 'Hist Comic');

        $now = time();
        $ch1 = lib_test_insert_chapter($c1, 1.0, 'Bab 1', date('Y-m-d H:i:s', $now - 3600));
        $ch2 = lib_test_insert_chapter($c1, 2.0, 'Bab 2', date('Y-m-d H:i:s', $now - 1800));
        $chB1 = lib_test_insert_chapter($c2, 1.0, 'Bab 1', date('Y-m-d H:i:s', $now - 900));

        // Rating validation 1..5
        assert_throws('InvalidArgumentException', static function () use ($u1, $c1): void {
            UserLibraryModel::setRating($u1, $c1, 0);
        });
        assert_throws('InvalidArgumentException', static function () use ($u1, $c1): void {
            UserLibraryModel::setRating($u1, $c1, 6);
        });

        // First rating (4 -> scaled 8.00 on 0-10 scale) awards XP once
        $r1 = UserLibraryModel::setRating($u1, $c1, 4);
        assert_same(4, $r1['score']);
        assert_equals(8.00, $r1['avg_rating']);
        $xpAfterFirstRate = (int) db()->query('SELECT iro_xp FROM users WHERE id = ' . $u1)->fetchColumn();
        assert_true($xpAfterFirstRate > 0, 'First rating must award XP');

        // Updating rating must NOT award extra XP
        $r1Upd = UserLibraryModel::setRating($u1, $c1, 3);
        assert_same(3, $r1Upd['score']);
        assert_equals(6.00, $r1Upd['avg_rating']);
        assert_same($xpAfterFirstRate, (int) db()->query('SELECT iro_xp FROM users WHERE id = ' . $u1)->fetchColumn());

        // Second user rates 5 (scaled 10.00) -> average = (6 + 10) / 2 = 8.00
        $r2 = UserLibraryModel::setRating($u2, $c1, 5);
        assert_same(5, $r2['score']);
        assert_equals(8.00, $r2['avg_rating']);
        assert_equals(8.00, (float) db()->query('SELECT avg_rating FROM comics WHERE id = ' . $c1)->fetchColumn());
        assert_same(3, UserLibraryModel::getUserComicState($u1, $c1)['user_rating']);

        // Read progress: first read awards +10 XP & syncs titles
        UserLibraryModel::recordReadProgress($u1, $c1, $ch1, 4, true);
        $xpAfterCh1 = (int) db()->query('SELECT iro_xp FROM users WHERE id = ' . $u1)->fetchColumn();
        assert_same($xpAfterFirstRate + 10, $xpAfterCh1);

        // Re-reading same chapter does NOT award XP again and keeps is_completed = 1
        UserLibraryModel::recordReadProgress($u1, $c1, $ch1, 9, false);
        assert_same($xpAfterCh1, (int) db()->query('SELECT iro_xp FROM users WHERE id = ' . $u1)->fetchColumn());
        $histRow = db()->query('SELECT last_page, is_completed FROM reading_history WHERE user_id = ' . $u1 . ' AND chapter_id = ' . $ch1)->fetch(PDO::FETCH_ASSOC);
        assert_same(9, (int) $histRow['last_page']);
        assert_same(1, (int) $histRow['is_completed']);

        // Reading c2 chapter 1 makes c2 fully read and most recent
        UserLibraryModel::recordReadProgress($u1, $c2, $chB1, 12, true);
        $hist = UserLibraryModel::getReadHistory($u1, 1, 10);
        assert_same(2, $hist['total']);
        assert_same(1, $hist['total_pages']);
        assert_same('hist-comic', $hist['items'][0]['comic_slug']);
        assert_same(1, $hist['items'][0]['read_chapters']);
        assert_same(1, $hist['items'][0]['total_chapters']);
        assert_equals(100.0, $hist['items'][0]['progress_percent']);
        assert_true($hist['items'][0]['is_fully_read']);
        assert_equals(1.0, $hist['items'][0]['last_chapter_number']);
        assert_true($hist['items'][0]['last_read_at'] !== '');

        assert_same('rate-comic', $hist['items'][1]['comic_slug']);
        assert_same(1, $hist['items'][1]['read_chapters']);
        assert_same(2, $hist['items'][1]['total_chapters']);
        assert_equals(50.0, $hist['items'][1]['progress_percent']);
        assert_false($hist['items'][1]['is_fully_read']);

        // Check state reflects last_read_chapter_id / number
        $state = UserLibraryModel::getUserComicState($u1, $c1);
        assert_same($ch1, $state['last_read_chapter_id']);
        assert_equals(1.0, $state['last_read_chapter_number']);

        // Finish c1 ch2 -> c1 becomes fully read too
        UserLibraryModel::recordReadProgress($u1, $c1, $ch2, 3, true);
        $hist2 = UserLibraryModel::getReadHistory($u1, 1, 1);
        assert_same(2, $hist2['total']);
        assert_same(2, $hist2['total_pages']);
        assert_same('rate-comic', $hist2['items'][0]['comic_slug']);
        assert_true($hist2['items'][0]['is_fully_read']);
        assert_equals(2.0, $hist2['items'][0]['last_chapter_number']);
    } finally {
        lib_test_reset_db();
    }
}

function test_library_queue_cap_30_review_focus_2_and_operations(): void
{
    lib_test_load();
    lib_test_reset_db();

    try {
        $u1 = lib_test_insert_user('queue_u1', 'q1@example.com');
        $u2 = lib_test_insert_user('queue_u2', 'q2@example.com');
        $c1 = lib_test_insert_comic('queue-comic', 'Queue Comic');

        $now = time();
        $chIds = array();
        for ($i = 1; $i <= 33; $i++) {
            $chIds[$i] = lib_test_insert_chapter(
                $c1,
                (float) $i,
                'Bab ' . $i,
                date('Y-m-d H:i:s', $now - (40 - $i) * 60)
            );
        }

        // Add initial 25 chapters in reverse order -> must be sorted oldest (1..25) first
        $first25Reversed = array();
        for ($i = 25; $i >= 1; $i--) {
            $first25Reversed[] = $chIds[$i];
        }
        $res25 = UserLibraryModel::addChaptersToQueue($u1, $first25Reversed);
        assert_same(25, $res25['added']);
        assert_same(0, $res25['skipped_duplicate']);
        assert_same(0, $res25['skipped_cap']);
        assert_same(25, $res25['total']);
        assert_same(5, $res25['remaining_slots']);

        // Review Focus #2: Add 10 chapters (2 duplicates: ch 2 & ch 10; 8 new: ch 26..33) scrambled
        $batch10 = array(
            $chIds[33],
            $chIds[10],
            $chIds[30],
            $chIds[26],
            $chIds[29],
            $chIds[2],
            $chIds[32],
            $chIds[28],
            $chIds[31],
            $chIds[27],
        );
        $resCap = UserLibraryModel::addChaptersToQueue($u1, $batch10);
        assert_same(5, $resCap['added'], 'Only 5 new slots remain');
        assert_same(2, $resCap['skipped_duplicate'], 'Must skip 2 existing duplicates');
        assert_same(3, $resCap['skipped_cap'], 'Must cap remaining 3 chapters');
        assert_same(30, $resCap['total'], 'Queue total must be strictly 30');
        assert_same(0, $resCap['remaining_slots'], 'Remaining slots must be 0');

        // Verify queue ordering is strictly oldest chapter 1..30 and fields complete
        $queue = UserLibraryModel::getQueue($u1);
        assert_same(30, count($queue));
        for ($i = 0; $i < 30; $i++) {
            assert_equals((float) ($i + 1), $queue[$i]['chapter_number'], 'Queue index ' . $i . ' must preserve oldest-first order');
            assert_same('Queue Comic', $queue[$i]['comic_title']);
            assert_same('queue-comic', $queue[$i]['comic_slug']);
            assert_same('/uploads/covers/queue-comic.webp', $queue[$i]['cover_path']);
            assert_same('Bab ' . ($i + 1), $queue[$i]['chapter_title']);
        }

        // Empty batch keeps accurate totals
        $emptyRes = UserLibraryModel::addChaptersToQueue($u1, array());
        assert_same(0, $emptyRes['added']);
        assert_same(30, $emptyRes['total']);
        assert_same(0, $emptyRes['remaining_slots']);

        // Decimal chapter ordering + duplicate within input batch + isolation for user 2
        $chDec102 = lib_test_insert_chapter($c1, 10.2, 'Ekstra 10.2', date('Y-m-d H:i:s', $now));
        $chDec105 = lib_test_insert_chapter($c1, 10.5, 'Ekstra 10.5', date('Y-m-d H:i:s', $now));
        $u2Res = UserLibraryModel::addChaptersToQueue($u2, array($chDec105, $chIds[11], $chDec102, $chDec102, 999999));
        assert_same(3, $u2Res['added']);
        assert_same(1, $u2Res['skipped_duplicate']);
        assert_same(0, $u2Res['skipped_cap']);
        assert_same(3, $u2Res['total']);
        assert_same(27, $u2Res['remaining_slots']);

        $q2 = UserLibraryModel::getQueue($u2);
        assert_equals(10.2, $q2[0]['chapter_number']);
        assert_equals(10.5, $q2[1]['chapter_number']);
        assert_equals(11.0, $q2[2]['chapter_number']);

        // popNextQueueItem removes current chapter and returns next item
        $next1 = UserLibraryModel::popNextQueueItem($u2, $chDec102);
        assert_not_null($next1);
        assert_same($chDec105, $next1['chapter_id']);
        assert_same(2, count(UserLibraryModel::getQueue($u2)));

        $next2 = UserLibraryModel::popNextQueueItem($u2, $chDec105);
        assert_not_null($next2);
        assert_same($chIds[11], $next2['chapter_id']);

        $next3 = UserLibraryModel::popNextQueueItem($u2, $chIds[11]);
        assert_null($next3);
        assert_same(0, count(UserLibraryModel::getQueue($u2)));

        // removeFromQueue & clearQueue
        assert_true(UserLibraryModel::removeFromQueue($u1, $chIds[1]));
        assert_false(UserLibraryModel::removeFromQueue($u1, $chIds[1]));
        assert_same(29, count(UserLibraryModel::getQueue($u1)));
        assert_same(29, UserLibraryModel::clearQueue($u1));
        assert_same(0, count(UserLibraryModel::getQueue($u1)));
    } finally {
        lib_test_reset_db();
    }
}

function lib_test_ensure_starter_missions(): void
{
    $pdo = db();
    $starters = array(
        array('early_reader', 'Pembaca Awal', 'Aktif sebagai pembaca terdaftar di Iro Komik.', 'common', 'account_active', '', 1),
        array('archive_keeper', 'Penjaga Arsip', 'Simpan minimal 5 judul komik ke pustaka pribadi.', 'uncommon', 'bookmarks_total', '', 5),
        array('sharp_critic', 'Pengulas Tajam', 'Tulis minimal 1 ulasan komik.', 'uncommon', 'reviews_total', '', 1),
        array('community_voice', 'Suara Komunitas', 'Buat minimal 1 postingan komunitas atau 5 komentar publik.', 'rare', 'community_activity', '', 5),
        array('marathon_50', 'Maraton 50 Bab', 'Baca minimal 50 bab komik.', 'rare', 'chapters_read', '', 50),
        array('marathon_100', 'Maraton 100 Bab', 'Baca minimal 100 bab komik.', 'epic', 'chapters_read', '', 100),
        array('manhwa_fan', 'Pecinta Manhwa', 'Simpan minimal 3 judul bertipe Manhwa ke pustaka.', 'uncommon', 'bookmarks_type', 'manhwa', 3),
    );
    $stmt = $pdo->prepare(
        'INSERT IGNORE INTO title_missions (code, label, description, tier, condition_type, condition_target, threshold, is_active)
         VALUES (:c, :l, :d, :t, :ct, :tg, :th, 1)'
    );
    foreach ($starters as $row) {
        $stmt->execute(array(
            ':c' => $row[0],
            ':l' => $row[1],
            ':d' => $row[2],
            ':t' => $row[3],
            ':ct' => $row[4],
            ':tg' => $row[5],
            ':th' => $row[6],
        ));
    }
}

function test_gamification_ranks_titles_and_public_profile_privacy(): void
{
    lib_test_load();
    lib_test_reset_db();
    lib_test_ensure_starter_missions();

    try {
        // Verify exact rank thresholds
        $r0 = GamificationModel::getRankInfo(0);
        assert_same('Sketsa', $r0['rank_name']);
        assert_same(1, $r0['rank_index']);
        assert_same(0, $r0['current_xp']);
        assert_same('Garis', $r0['next_rank_name']);
        assert_same(150, $r0['next_rank_xp']);
        assert_same(150, $r0['xp_to_next']);
        assert_equals(0.0, $r0['progress_percent']);

        $r75 = GamificationModel::getRankInfo(75);
        assert_same('Sketsa', $r75['rank_name']);
        assert_equals(50.0, $r75['progress_percent']);

        $r150 = GamificationModel::getRankInfo(150);
        assert_same('Garis', $r150['rank_name']);
        assert_same(2, $r150['rank_index']);
        assert_same('Tinta', $r150['next_rank_name']);
        assert_same(500, $r150['next_rank_xp']);
        assert_same(350, $r150['xp_to_next']);

        $r500 = GamificationModel::getRankInfo(500);
        assert_same('Tinta', $r500['rank_name']);
        assert_same(3, $r500['rank_index']);
        assert_same('Warna', $r500['next_rank_name']);

        $r1200 = GamificationModel::getRankInfo(1200);
        assert_same('Warna', $r1200['rank_name']);
        assert_same(4, $r1200['rank_index']);
        assert_same('Spektrum', $r1200['next_rank_name']);

        $r2500 = GamificationModel::getRankInfo(2500);
        assert_same('Spektrum', $r2500['rank_name']);
        assert_same(5, $r2500['rank_index']);
        assert_same('Maestro Iro', $r2500['next_rank_name']);

        $r5000 = GamificationModel::getRankInfo(5000);
        assert_same('Maestro Iro', $r5000['rank_name']);
        assert_same(6, $r5000['rank_index']);
        assert_null($r5000['next_rank_name']);
        assert_null($r5000['next_rank_xp']);
        assert_same(0, $r5000['xp_to_next']);
        assert_equals(100.0, $r5000['progress_percent']);

        $rHigh = GamificationModel::getRankInfo(7777);
        assert_same('Maestro Iro', $rHigh['rank_name']);
        assert_equals(100.0, $rHigh['progress_percent']);

        // XP progression Sketsa -> Garis -> Tinta
        $secretEmail = 'rahasia_pribadi_99@iro.example';
        $secretHash = '$2y$10$SUPER_SECRET_PASSWORD_HASH_TOKEN_9999';
        $u1 = lib_test_insert_user('iro_hero', $secretEmail, array(
            'display_name' => 'Hiro Pembaca',
            'password_hash' => $secretHash,
        ));
        assert_same(0, GamificationModel::awardXp($u1, 0, 'noop'));
        assert_same(0, GamificationModel::awardXp($u1, -50, 'ignore_negative'));
        assert_same('Sketsa', GamificationModel::getRankInfo(GamificationModel::awardXp($u1, 100, 'read'))['rank_name']);
        $xpGaris = GamificationModel::awardXp($u1, 60, 'read');
        assert_same(160, $xpGaris);
        assert_same('Garis', GamificationModel::getRankInfo($xpGaris)['rank_name']);
        $xpTinta = GamificationModel::awardXp($u1, 350, 'bonus');
        assert_same(510, $xpTinta);
        assert_same('Tinta', GamificationModel::getRankInfo($xpTinta)['rank_name']);

        // Seed comics (3 manhwa + 2 manga = 5 bookmarks)
        $manhwa1 = lib_test_insert_comic('mh-1', 'Manhwa Satu', array('type' => 'manhwa'));
        $manhwa2 = lib_test_insert_comic('mh-2', 'Manhwa Dua', array('type' => 'manhwa'));
        $manhwa3 = lib_test_insert_comic('mh-3', 'Manhwa Tiga', array('type' => 'manhwa'));
        $manga1 = lib_test_insert_comic('mg-1', 'Manga Satu', array('type' => 'manga'));
        $manga2 = lib_test_insert_comic('mg-2', 'Manga Dua', array('type' => 'manga'));

        // Initially only early_reader should unlock
        $tInit = GamificationModel::syncTitles($u1);
        $codesInit = array_column($tInit, 'code');
        assert_same(array('early_reader'), $codesInit);

        // Add 5 bookmarks (3 manhwa), 1 review, 5 comments (and 1 post)
        $pdo = db();
        foreach (array($manhwa1, $manhwa2, $manhwa3, $manga1, $manga2) as $cid) {
            $pdo->prepare('INSERT INTO user_follows (user_id, comic_id, folder_status) VALUES (:u, :c, :f)')
                ->execute(array(':u' => $u1, ':c' => $cid, ':f' => 'reading'));
        }
        $pdo->prepare('INSERT INTO reviews (user_id, comic_id, verdict, score, body) VALUES (:u, :c, :v, :s, :b)')
            ->execute(array(':u' => $u1, ':c' => $manhwa1, ':v' => 'recommended', ':s' => 9, ':b' => 'Bagus sekali'));

        $pdo->prepare('INSERT INTO community_posts (user_id, category, title, body) VALUES (:u, :cat, :t, :b)')
            ->execute(array(':u' => $u1, ':cat' => 'theory', ':t' => 'Teori Hebat', ':b' => 'Isi teori'));

        for ($i = 1; $i <= 5; $i++) {
            $pdo->prepare('INSERT INTO comments (user_id, target_type, target_id, body) VALUES (:u, :tt, :tid, :b)')
                ->execute(array(':u' => $u1, ':tt' => 'comic', ':tid' => $manhwa1, ':b' => 'Komentar ' . $i));
        }

        // Seed 100 chapters read for marathon_50 and marathon_100
        $now = date('Y-m-d H:i:s');
        for ($i = 1; $i <= 100; $i++) {
            $chId = lib_test_insert_chapter($manhwa1, (float) $i, 'Bab ' . $i, $now);
            $pdo->prepare('INSERT INTO reading_history (user_id, comic_id, chapter_id, last_page, is_completed) VALUES (:u, :c, :ch, 1, 1)')
                ->execute(array(':u' => $u1, ':c' => $manhwa1, ':ch' => $chId));
        }

        // Seed private data that MUST NOT appear in getPublicProfile()
        $secretNote = 'MY_PRIVATE_NOTE_TOKEN_777';
        $secretCollection = 'PRIVATE_COLLECTION_SECRET_888';
        $secretNotif = 'SECRET_NOTIFICATION_999';
        UserLibraryModel::saveNote($u1, $manhwa1, $secretNote);
        $pdo->prepare('INSERT INTO collections (user_id, title, is_public) VALUES (:u, :t, 0)')
            ->execute(array(':u' => $u1, ':t' => $secretCollection));
        $privateCollectionId = (int) $pdo->lastInsertId();
        $secretPrivateCollectionComment = 'SECRET_PRIVATE_COLLECTION_COMMENT_666';
        $pdo->prepare('INSERT INTO comments (user_id, target_type, target_id, body) VALUES (:u, :tt, :tid, :b)')
            ->execute(array(':u' => $u1, ':tt' => 'collection', ':tid' => $privateCollectionId, ':b' => $secretPrivateCollectionComment));
        $pdo->prepare('INSERT INTO collections (user_id, title, is_public) VALUES (:u, :t, 1)')
            ->execute(array(':u' => $u1, ':t' => 'PUBLIC_COLLECTION_OK'));
        $publicCollectionId = (int) $pdo->lastInsertId();
        $publicCollectionComment = 'PUBLIC_COLLECTION_COMMENT_VISIBLE';
        $pdo->prepare('INSERT INTO comments (user_id, target_type, target_id, body) VALUES (:u, :tt, :tid, :b)')
            ->execute(array(':u' => $u1, ':tt' => 'collection', ':tid' => $publicCollectionId, ':b' => $publicCollectionComment));
        $pdo->prepare('INSERT INTO notifications (user_id, type, title) VALUES (:u, :ty, :t)')
            ->execute(array(':u' => $u1, ':ty' => 'comic', ':t' => $secretNotif));
        $qCh = (int) $pdo->query('SELECT id FROM chapters WHERE comic_id = ' . $manhwa1 . ' ORDER BY chapter_number ASC LIMIT 1')->fetchColumn();
        UserLibraryModel::addChaptersToQueue($u1, array($qCh));

        // Sync titles -> all 7 unlocked, idempotent on second call
        $titles = GamificationModel::syncTitles($u1);
        $codes = array_column($titles, 'code');
        sort($codes);
        $expectedCodes = array(
            'archive_keeper',
            'community_voice',
            'early_reader',
            'manhwa_fan',
            'marathon_100',
            'marathon_50',
            'sharp_critic',
        );
        assert_same($expectedCodes, $codes);
        $titlesAgain = GamificationModel::syncTitles($u1);
        assert_same(7, count($titlesAgain), 'syncTitles must be idempotent');

        // Verify community_voice unlocks from >= 5 comments alone (no post)
        $uCommentOnly = lib_test_insert_user('komentator', 'kom@example.com');
        for ($i = 1; $i <= 5; $i++) {
            $pdo->prepare('INSERT INTO comments (user_id, target_type, target_id, body) VALUES (:u, :tt, :tid, :b)')
                ->execute(array(':u' => $uCommentOnly, ':tt' => 'comic', ':tid' => $manhwa1, ':b' => 'C' . $i));
        }
        $commentOnlyCodes = array_column(GamificationModel::syncTitles($uCommentOnly), 'code');
        assert_true(in_array('community_voice', $commentOnlyCodes, true), '5 comments must unlock community_voice');

        // Public profile for nonexistent user
        assert_null(GamificationModel::getPublicProfile('tidak_ada_user'));

        // Public profile for existing user
        $profile = GamificationModel::getPublicProfile('iro_hero');
        assert_not_null($profile);
        assert_same('iro_hero', $profile['username']);
        assert_same('Hiro Pembaca', $profile['display_name']);
        assert_same('/uploads/avatars/iro_hero.png', $profile['avatar_path']);
        assert_same('/uploads/banners/iro_hero.jpg', $profile['banner_path']);
        assert_true($profile['created_at'] !== '');
        assert_same(100, $profile['stats']['history_count']);
        assert_same(5, $profile['stats']['bookmark_count']);
        assert_same(1, $profile['stats']['review_count']);
        assert_same(6, $profile['stats']['comment_count']);
        assert_same('Tinta', $profile['rank_info']['rank_name']);
        assert_same(7, count($profile['titles']));
        assert_same(5, count($profile['bookmarks']));
        assert_same(1, count($profile['posts']));
        assert_same(6, count($profile['comments']));

        // Privacy assertions: zero forbidden keys or secret values anywhere in profile
        $allKeys = lib_test_collect_keys($profile);
        $forbiddenKeys = array(
            'email',
            'password_hash',
            'note_text',
            'notes',
            'my_note',
            'queue',
            'reading_queue',
            'notifications',
            'collections',
        );
        foreach ($forbiddenKeys as $fk) {
            assert_false(in_array($fk, $allKeys, true), 'Public profile must NOT expose key: ' . $fk);
        }

        $json = (string) json_encode($profile);
        assert_false(strpos($json, $secretEmail) !== false, 'Public profile leaked email');
        assert_false(strpos($json, $secretHash) !== false, 'Public profile leaked password_hash');
        assert_false(strpos($json, $secretNote) !== false, 'Public profile leaked My Note');
        assert_false(strpos($json, $secretCollection) !== false, 'Public profile leaked private collection');
        assert_false(strpos($json, $secretPrivateCollectionComment) !== false, 'Public profile leaked private collection comment');
        assert_true(strpos($json, $publicCollectionComment) !== false, 'Public profile must retain public collection comment');
        assert_false(strpos($json, $secretNotif) !== false, 'Public profile leaked notification');
    } finally {
        lib_test_reset_db();
    }
}

function test_gamification_super_admin_title_missions_and_genre_rules(): void
{
    lib_test_load();
    lib_test_reset_db();

    $pdo = db();
    $createdMissionIds = array();

    try {
        $superAdmin = array(
            'id' => lib_test_insert_user('tm_super', 'tm_super@example.com', array('role' => 'super_admin')),
            'role' => 'super_admin',
            'status' => 'active',
        );
        $plainAdmin = array(
            'id' => lib_test_insert_user('tm_admin', 'tm_admin@example.com', array('role' => 'admin')),
            'role' => 'admin',
            'status' => 'active',
        );
        $readerId = lib_test_insert_user('tm_reader', 'tm_reader@example.com', array('role' => 'user', 'iro_xp' => 250));
        $readerActor = array('id' => $readerId, 'role' => 'user', 'status' => 'active');

        // Ensure 'action' genre exists
        $pdo->exec("INSERT IGNORE INTO genres (name, slug) VALUES ('Action', 'action')");
        $actionGenreId = (int) $pdo->query("SELECT id FROM genres WHERE slug = 'action' LIMIT 1")->fetchColumn();
        assert_true($actionGenreId > 0, 'Action genre must exist');

        // Plain admin and regular user MUST be rejected (403 RuntimeException)
        assert_throws(RuntimeException::class, static function () use ($plainAdmin): void {
            GamificationModel::saveMission($plainAdmin, array(
                'label' => 'Ilegal Admin',
                'tier' => 'rare',
                'condition_type' => 'comics_read_genre',
                'condition_target_genre' => 'action',
                'threshold' => 10,
                'is_active' => 1,
            ));
        }, 'Plain admin must not create title missions');

        assert_throws(RuntimeException::class, static function () use ($readerActor): void {
            GamificationModel::saveMission($readerActor, array(
                'label' => 'Ilegal User',
                'tier' => 'common',
                'condition_type' => 'chapters_read',
                'threshold' => 5,
                'is_active' => 1,
            ));
        }, 'Regular user must not create title missions');

        // Super Admin creates genre-reading mission: read 2 distinct Action comics
        $genreMissionId = GamificationModel::saveMission($superAdmin, array(
            'code' => 'test_action_2_titles',
            'label' => 'Jagoan Aksi',
            'tier' => 'epic',
            'condition_type' => 'comics_read_genre',
            'condition_target_genre' => 'action',
            'threshold' => 2,
            'is_active' => 1,
        ));
        $createdMissionIds[] = $genreMissionId;
        assert_true($genreMissionId > 0);

        // Super Admin creates XP mission
        $xpMissionId = GamificationModel::saveMission($superAdmin, array(
            'code' => 'test_xp_200',
            'label' => 'Penjelajah XP',
            'tier' => 'rare',
            'condition_type' => 'iro_xp_min',
            'threshold' => 200,
            'is_active' => 1,
        ));
        $createdMissionIds[] = $xpMissionId;

        // Plain admin cannot toggle or delete missions
        assert_throws(RuntimeException::class, static function () use ($plainAdmin, $genreMissionId): void {
            GamificationModel::toggleMission($plainAdmin, $genreMissionId);
        }, 'Plain admin must not toggle mission');
        assert_throws(RuntimeException::class, static function () use ($plainAdmin, $genreMissionId): void {
            GamificationModel::deleteMission($plainAdmin, $genreMissionId);
        }, 'Plain admin must not delete mission');

        // Seed 2 Action comics and 1 non-Action comic
        $cAct1 = lib_test_insert_comic('tm-act-1', 'Aksi Satu');
        $cAct2 = lib_test_insert_comic('tm-act-2', 'Aksi Dua');
        $cOther = lib_test_insert_comic('tm-oth-1', 'Lainnya Satu');
        $pdo->prepare('INSERT INTO comic_genres (comic_id, genre_id) VALUES (:c, :g)')
            ->execute(array(':c' => $cAct1, ':g' => $actionGenreId));
        $pdo->prepare('INSERT INTO comic_genres (comic_id, genre_id) VALUES (:c, :g)')
            ->execute(array(':c' => $cAct2, ':g' => $actionGenreId));

        $now = date('Y-m-d H:i:s');
        $chA1a = lib_test_insert_chapter($cAct1, 1.0, 'Bab 1', $now);
        $chA1b = lib_test_insert_chapter($cAct1, 2.0, 'Bab 2', $now);
        $chA2a = lib_test_insert_chapter($cAct2, 1.0, 'Bab 1', $now);
        $chOth = lib_test_insert_chapter($cOther, 1.0, 'Bab 1', $now);

        // Reading 2 chapters of the SAME Action comic + 1 non-Action comic = only 1 distinct Action comic
        UserLibraryModel::recordReadProgress($readerId, $cAct1, $chA1a, 5, true);
        UserLibraryModel::recordReadProgress($readerId, $cAct1, $chA1b, 5, true);
        UserLibraryModel::recordReadProgress($readerId, $cOther, $chOth, 5, true);

        $prog1 = GamificationModel::getUserMissionProgress($readerId);
        $byCode1 = array();
        foreach ($prog1 as $p) {
            $byCode1[$p['code']] = $p;
        }
        assert_true(isset($byCode1['test_action_2_titles']), 'Genre mission must appear in progress list');
        assert_same(1, $byCode1['test_action_2_titles']['current_value'], 'Distinct comics read in Action must be 1');
        assert_false($byCode1['test_action_2_titles']['is_unlocked'], 'Must not unlock before reaching threshold');
        assert_true($byCode1['test_xp_200']['is_unlocked'], 'XP >= 200 mission must unlock');

        // Reading 2nd distinct Action comic unlocks Jagoan Aksi
        UserLibraryModel::recordReadProgress($readerId, $cAct2, $chA2a, 5, true);
        $prog2 = GamificationModel::getUserMissionProgress($readerId);
        $byCode2 = array();
        foreach ($prog2 as $p) {
            $byCode2[$p['code']] = $p;
        }
        assert_same(2, $byCode2['test_action_2_titles']['current_value']);
        assert_true($byCode2['test_action_2_titles']['is_unlocked'], 'Reading 2nd Action title must unlock genre mission');

        // Editing mission updates label/tier on already-unlocked user_titles
        GamificationModel::saveMission($superAdmin, array(
            'code' => 'test_action_2_titles',
            'label' => 'Maestro Aksi',
            'tier' => 'rare',
            'condition_type' => 'comics_read_genre',
            'condition_target_genre' => 'action',
            'threshold' => 2,
            'is_active' => 1,
        ), $genreMissionId);
        $updatedLabel = (string) $pdo->query("SELECT label FROM user_titles WHERE user_id = {$readerId} AND code = 'test_action_2_titles'")->fetchColumn();
        assert_same('Maestro Aksi', $updatedLabel, 'Updating mission must sync label in user_titles');

        // Deactivating mission prevents new users from unlocking it
        assert_true(GamificationModel::toggleMission($superAdmin, $xpMissionId));
        $reader2 = lib_test_insert_user('tm_reader2', 'tm_reader2@example.com', array('role' => 'user', 'iro_xp' => 500));
        $r2Codes = array_column(GamificationModel::syncTitles($reader2), 'code');
        assert_false(in_array('test_xp_200', $r2Codes, true), 'Deactivated mission must not unlock for new users');

        // Super Admin deletes test missions cleanly
        foreach ($createdMissionIds as $mid) {
            assert_true(GamificationModel::deleteMission($superAdmin, $mid));
        }
        $createdMissionIds = array();
    } finally {
        foreach ($createdMissionIds as $mid) {
            $pdo->prepare('DELETE FROM title_missions WHERE id = :id')->execute(array(':id' => $mid));
        }
        lib_test_reset_db();
    }
}
