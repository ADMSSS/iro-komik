<?php

declare(strict_types=1);

function comic_test_root(): string
{
    return dirname(__DIR__);
}

function comic_test_load(): void
{
    $root = comic_test_root();
    require_once $root . '/config/database.php';
    require_once $root . '/config/helpers.php';
    assert_true(is_file($root . '/models/ComicModel.php'), 'Missing models/ComicModel.php');
    require_once $root . '/models/ComicModel.php';
}

function comic_test_reset_db(): void
{
    $pdo = db();
    $tables = array(
        'comic_views_log',
        'reading_history',
        'user_follows',
        'user_ratings',
        'reviews',
        'comic_trackers',
        'comic_formats',
        'comic_tags',
        'comic_genres',
        'chapters',
        'comics',
        'genres',
        'tags',
        'formats',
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

function comic_test_insert_user(string $username, string $email): int
{
    $pdo = db();
    $stmt = $pdo->prepare(
        'INSERT INTO users (username, display_name, email, password_hash, role, status) VALUES (:u, :d, :e, :p, :r, :s)'
    );
    $stmt->execute(array(
        ':u' => $username,
        ':d' => $username,
        ':e' => $email,
        ':p' => 'hash-fixture',
        ':r' => 'user',
        ':s' => 'active',
    ));

    return (int) $pdo->lastInsertId();
}

function comic_test_insert_taxonomy(string $table, string $name, string $slug): int
{
    $allowed = array('genres', 'tags', 'formats');
    assert_true(in_array($table, $allowed, true), 'Invalid taxonomy table');
    $pdo = db();
    $stmt = $pdo->prepare('INSERT INTO ' . $table . ' (name, slug) VALUES (:n, :s)');
    $stmt->execute(array(':n' => $name, ':s' => $slug));

    return (int) $pdo->lastInsertId();
}

function comic_test_insert_comic(array $data): int
{
    $pdo = db();
    $defaults = array(
        'slug' => 'comic-' . uniqid(),
        'title' => 'Untitled Comic',
        'alt_titles' => '',
        'synopsis' => '',
        'cover_path' => '',
        'type' => 'manga',
        'status' => 'releasing',
        'content_rating' => 'safe',
        'demographic' => 'shounen',
        'release_year' => 2024,
        'author' => 'Author A',
        'artist' => 'Artist A',
        'views_count' => 0,
        'followers_count' => 0,
        'shares_count' => 0,
        'avg_rating' => 0.00,
        'rating_count' => 0,
        'external_score' => null,
        'is_featured_hero' => 0,
        'hero_order' => 0,
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s'),
    );
    $row = array_merge($defaults, $data);

    $stmt = $pdo->prepare(
        'INSERT INTO comics (
            slug, title, alt_titles, synopsis, cover_path, type, status, content_rating,
            demographic, release_year, author, artist, views_count, followers_count,
            shares_count, avg_rating, rating_count, external_score, is_featured_hero,
            hero_order, created_at, updated_at
        ) VALUES (
            :slug, :title, :alt_titles, :synopsis, :cover_path, :type, :status, :content_rating,
            :demographic, :release_year, :author, :artist, :views_count, :followers_count,
            :shares_count, :avg_rating, :rating_count, :external_score, :is_featured_hero,
            :hero_order, :created_at, :updated_at
        )'
    );
    $stmt->execute(array(
        ':slug' => $row['slug'],
        ':title' => $row['title'],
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
        ':views_count' => $row['views_count'],
        ':followers_count' => $row['followers_count'],
        ':shares_count' => $row['shares_count'],
        ':avg_rating' => $row['avg_rating'],
        ':rating_count' => $row['rating_count'],
        ':external_score' => $row['external_score'],
        ':is_featured_hero' => $row['is_featured_hero'],
        ':hero_order' => $row['hero_order'],
        ':created_at' => $row['created_at'],
        ':updated_at' => $row['updated_at'],
    ));

    return (int) $pdo->lastInsertId();
}

function comic_test_attach(string $pivotTable, string $fkCol, int $comicId, array $ids): void
{
    $allowed = array(
        'comic_genres' => 'genre_id',
        'comic_tags' => 'tag_id',
        'comic_formats' => 'format_id',
    );
    assert_true(isset($allowed[$pivotTable]) && $allowed[$pivotTable] === $fkCol, 'Invalid pivot');
    $stmt = db()->prepare('INSERT INTO ' . $pivotTable . ' (comic_id, ' . $fkCol . ') VALUES (:c, :t)');
    foreach ($ids as $id) {
        $stmt->execute(array(':c' => $comicId, ':t' => $id));
    }
}

function comic_test_insert_chapter(int $comicId, float $num, string $title, string $publishedAt, int $views = 0): int
{
    $pdo = db();
    $stmt = $pdo->prepare(
        'INSERT INTO chapters (comic_id, chapter_number, title, views_count, published_at) VALUES (:c, :n, :t, :v, :p)'
    );
    $stmt->execute(array(
        ':c' => $comicId,
        ':n' => $num,
        ':t' => $title,
        ':v' => $views,
        ':p' => $publishedAt,
    ));

    return (int) $pdo->lastInsertId();
}

function comic_test_insert_view(int $comicId, ?int $userId, string $viewedAt): void
{
    $stmt = db()->prepare('INSERT INTO comic_views_log (user_id, comic_id, viewed_at) VALUES (:u, :c, :v)');
    $stmt->execute(array(':u' => $userId, ':c' => $comicId, ':v' => $viewedAt));
}

function comic_test_slugs(array $items): array
{
    $slugs = array();
    foreach ($items as $item) {
        $slugs[] = (string) $item['slug'];
    }

    return $slugs;
}

function test_comic_model_php7_compatibility_and_interface(): void
{
    comic_test_load();
    $modelPath = comic_test_root() . '/models/ComicModel.php';
    $src = file_get_contents($modelPath);
    assert_true(is_string($src), 'Could not read models/ComicModel.php');
    assert_same(0, strpos($src, '<?php'), 'ComicModel.php must start with <?php');

    $forbidden = array(
        'closing php tag' => '?' . '>',
        'legacy mysql extension' => 'mysql' . '_',
        'php8 str_contains' => 'str_' . 'contains(',
        'php8 str_starts_with' => 'str_' . 'starts_with(',
        'php8 str_ends_with' => 'str_' . 'ends_with(',
        'php8 match expr' => 'ma' . 'tch (',
        'php8 match expr tight' => 'ma' . 'tch(',
    );
    foreach ($forbidden as $label => $needle) {
        assert_false(strpos($src, $needle) !== false, 'Forbidden ' . $label . ' in ComicModel.php');
    }

    $methods = array(
        'getHeroSpotlight',
        'getHomePopular',
        'getHomeNewComics',
        'getLatestUpdates',
        'getCompleteSeries',
        'getRecommendedForUser',
        'getSimilarComics',
        'browse',
        'getRandomSlug',
        'getBySlug',
        'getById',
        'quickSearch',
        'getFilterCatalog',
        'recordView',
        'recalculateRating',
        'computeRankScore',
    );
    foreach ($methods as $method) {
        assert_true(method_exists('ComicModel', $method), 'Missing ComicModel::' . $method);
    }
}

function test_browse_and_or_no_duplicates_and_zero_chapter(): void
{
    comic_test_load();
    comic_test_reset_db();

    try {
        $sqlMode = (string) db()->query('SELECT @@sql_mode')->fetchColumn();
        assert_contains('ONLY_FULL_GROUP_BY', $sqlMode, 'Test DB must verify ONLY_FULL_GROUP_BY');

        $gAction = comic_test_insert_taxonomy('genres', 'Action', 'action');
        $gFantasy = comic_test_insert_taxonomy('genres', 'Fantasy', 'fantasy');
        $gRomance = comic_test_insert_taxonomy('genres', 'Romance', 'romance');

        $tMagic = comic_test_insert_taxonomy('tags', 'Magic Academy', 'magic-academy');
        $tSystem = comic_test_insert_taxonomy('tags', 'Level System', 'level-system');

        $fFullColor = comic_test_insert_taxonomy('formats', 'Full Color', 'full-color');
        $fWebtoon = comic_test_insert_taxonomy('formats', 'Webtoon', 'webtoon');

        $cAllMatch = comic_test_insert_comic(array(
            'slug' => 'all-match',
            'title' => 'Shadow Blade 100%',
            'alt_titles' => 'Pedang Bayangan',
            'synopsis' => 'Seorang ksatria dengan sihir kuno',
            'type' => 'manhwa',
            'status' => 'releasing',
            'content_rating' => 'safe',
            'demographic' => 'seinen',
            'release_year' => 2023,
            'author' => 'Park Jin',
            'artist' => 'Lee Min',
        ));
        comic_test_attach('comic_genres', 'genre_id', $cAllMatch, array($gAction, $gFantasy));
        comic_test_attach('comic_tags', 'tag_id', $cAllMatch, array($tMagic, $tSystem));
        comic_test_attach('comic_formats', 'format_id', $cAllMatch, array($fFullColor, $fWebtoon));
        comic_test_insert_chapter($cAllMatch, 1.0, 'Prolog', date('Y-m-d H:i:s', time() - 3600));
        comic_test_insert_chapter($cAllMatch, 2.0, 'Mulai', date('Y-m-d H:i:s', time() - 1800));

        $cPartial = comic_test_insert_comic(array(
            'slug' => 'partial-match',
            'title' => 'Ksatria Langit',
            'type' => 'manga',
            'status' => 'finished',
            'content_rating' => 'suggestive',
            'demographic' => 'shounen',
            'release_year' => 2020,
            'author' => 'Tanaka',
            'artist' => 'Sato',
        ));
        comic_test_attach('comic_genres', 'genre_id', $cPartial, array($gAction, $gFantasy));
        comic_test_attach('comic_tags', 'tag_id', $cPartial, array($tMagic));
        comic_test_insert_chapter($cPartial, 1.0, 'Bab 1', date('Y-m-d H:i:s', time() - 7200));

        $cZeroCh = comic_test_insert_comic(array(
            'slug' => 'zero-chapter-romance',
            'title' => 'Cinta Musim Semi',
            'type' => 'manhua',
            'status' => 'not_yet_released',
            'content_rating' => 'safe',
            'demographic' => 'josei',
            'release_year' => 2025,
            'author' => 'Wei Lin',
            'artist' => 'Mei Hua',
        ));
        comic_test_attach('comic_genres', 'genre_id', $cZeroCh, array($gRomance));
        comic_test_attach('comic_formats', 'format_id', $cZeroCh, array($fWebtoon));

        $cZeroCh2 = comic_test_insert_comic(array(
            'slug' => 'zero-chapter-color',
            'title' => 'Catatan_Bunga',
            'type' => 'other',
            'status' => 'hiatus',
            'content_rating' => 'erotica',
            'demographic' => 'shoujo',
            'release_year' => 2018,
            'author' => 'Rina Dewi',
            'artist' => 'Budi Santoso',
        ));
        comic_test_attach('comic_formats', 'format_id', $cZeroCh2, array($fFullColor));

        // AND mode across genres + tags + formats (with duplicate action token) must return exact single row
        $andRes = ComicModel::browse(array(
            'genres' => array('action', 'action', 'fantasy'),
            'tags' => array('Magic Academy', (string) $tSystem),
            'formats' => array('full-color', $fWebtoon),
            'match' => 'and',
        ), 1, 24);
        assert_same(1, $andRes['total'], 'AND across genres+tags+formats must match exactly 1 comic');
        assert_same(array('all-match'), comic_test_slugs($andRes['items']), 'AND result must have no duplicates');
        assert_same(2, $andRes['items'][0]['chapter_count']);

        // AND mode missing a nonexistent slug must return 0
        $andMissing = ComicModel::browse(array(
            'genres' => array('action', 'nonexistent-genre'),
            'match' => 'and',
        ));
        assert_same(0, $andMissing['total'], 'AND with nonexistent taxonomy must return 0');

        // OR mode across all taxonomies must return union with NO duplicates
        $orRes = ComicModel::browse(array(
            'genres' => array('action', 'nonexistent-genre'),
            'tags' => array('level-system'),
            'formats' => array('full-color', 'webtoon'),
            'match' => 'or',
            'sort' => 'title_az',
        ));
        assert_same(4, $orRes['total'], 'OR must return 4 distinct comics');
        $orSlugs = comic_test_slugs($orRes['items']);
        assert_same(count($orSlugs), count(array_unique($orSlugs)), 'OR result must contain zero duplicates');

        // Zero-chapter filtering with int 0 and string '0'
        $zeroInt = ComicModel::browse(array('chapters_min' => 0, 'chapters_max' => 0, 'sort' => 'title_az'));
        assert_same(2, $zeroInt['total'], 'chapters_min=0 & chapters_max=0 must match 2 zero-chapter comics');
        assert_same(array('zero-chapter-color', 'zero-chapter-romance'), comic_test_slugs($zeroInt['items']));

        $zeroStr = ComicModel::browse(array('chapters_min' => '0', 'chapters_max' => '0', 'sort' => 'title_az'));
        assert_same(2, $zeroStr['total'], 'String "0" chapter bounds must not be treated as empty');

        $chMin1Max1 = ComicModel::browse(array('chapters_min' => 1, 'chapters_max' => 1));
        assert_same(array('partial-match'), comic_test_slugs($chMin1Max1['items']));

        $chMin2 = ComicModel::browse(array('chapters_min' => 2));
        assert_same(array('all-match'), comic_test_slugs($chMin2['items']));

        $chMaxNeg = ComicModel::browse(array('chapters_max' => -1));
        assert_same(0, $chMaxNeg['total'], 'Negative chapters_max should yield 0');

        // Other filters: types, demographics, statuses, years, author, artist, q with wildcard chars
        assert_same(array('all-match'), comic_test_slugs(ComicModel::browse(array('types' => array('manhwa')))['items']));
        assert_same(array('zero-chapter-romance'), comic_test_slugs(ComicModel::browse(array('demographics' => array('josei')))['items']));
        assert_same(array('partial-match'), comic_test_slugs(ComicModel::browse(array('statuses' => array('finished')))['items']));
        assert_same(array('partial-match', 'all-match'), comic_test_slugs(ComicModel::browse(array('year_from' => 2020, 'year_to' => 2023, 'sort' => 'title_az'))['items']));
        assert_same(array('zero-chapter-color'), comic_test_slugs(ComicModel::browse(array('author' => 'Dewi'))['items']));
        assert_same(array('zero-chapter-color'), comic_test_slugs(ComicModel::browse(array('artist' => 'Santoso'))['items']));
        assert_same(array('all-match'), comic_test_slugs(ComicModel::browse(array('q' => '100%'))['items']), 'LIKE must escape literal %');
        assert_same(array('zero-chapter-color'), comic_test_slugs(ComicModel::browse(array('q' => 'Catatan_Bunga'))['items']), 'LIKE must escape literal _');
        assert_same(array('all-match'), comic_test_slugs(ComicModel::browse(array('q' => 'sihir kuno'))['items']), 'q must match synopsis');
        assert_same(array('all-match'), comic_test_slugs(ComicModel::browse(array('q' => 'Pedang Bayangan'))['items']), 'q must match alt_titles');

        // Pagination check
        $page1 = ComicModel::browse(array('sort' => 'title_az'), 1, 2);
        assert_same(4, $page1['total']);
        assert_same(1, $page1['page']);
        assert_same(2, $page1['per_page']);
        assert_same(2, $page1['total_pages']);
        assert_same(2, count($page1['items']));

        $page2 = ComicModel::browse(array('sort' => 'title_az'), 2, 2);
        assert_same(2, count($page2['items']));
        assert_same(array('partial-match', 'all-match'), comic_test_slugs($page2['items']));
    } finally {
        comic_test_reset_db();
    }
}

function test_browse_all_13_sorts_and_3_content_ratings(): void
{
    comic_test_load();
    comic_test_reset_db();

    try {
        $now = time();

        $cAlpha = comic_test_insert_comic(array(
            'slug' => 'alpha',
            'title' => 'Alpha Legend',
            'alt_titles' => 'Legend of Alpha',
            'synopsis' => 'kisah heroik naga',
            'content_rating' => 'safe',
            'release_year' => 2019,
            'views_count' => 1000,
            'followers_count' => 50,
            'avg_rating' => 7.00,
            'rating_count' => 2,
            'external_score' => 9.90,
            'created_at' => date('Y-m-d H:i:s', $now - 86400 * 10),
        ));
        comic_test_insert_chapter($cAlpha, 1.0, 'Ch 1', date('Y-m-d H:i:s', $now - 86400 * 5));

        $cBeta = comic_test_insert_comic(array(
            'slug' => 'beta',
            'title' => 'Beta',
            'synopsis' => 'petualangan dunia baru',
            'content_rating' => 'suggestive',
            'release_year' => 2025,
            'views_count' => 500,
            'followers_count' => 200,
            'avg_rating' => 0.00,
            'rating_count' => 0,
            'external_score' => 9.50,
            'created_at' => date('Y-m-d H:i:s', $now - 86400 * 2),
        ));
        comic_test_insert_chapter($cBeta, 1.0, 'Ch 1', date('Y-m-d H:i:s', $now - 3600));

        $cGamma = comic_test_insert_comic(array(
            'slug' => 'gamma',
            'title' => 'Gamma Beta Chronicle',
            'synopsis' => 'sejarah panjang',
            'content_rating' => 'erotica',
            'release_year' => null,
            'views_count' => 200,
            'followers_count' => 10,
            'avg_rating' => 8.50,
            'rating_count' => 5,
            'external_score' => null,
            'created_at' => date('Y-m-d H:i:s', $now - 86400 * 20),
        ));
        comic_test_insert_chapter($cGamma, 1.0, 'Ch 1', date('Y-m-d H:i:s', $now - 86400 * 15));

        $cDelta = comic_test_insert_comic(array(
            'slug' => 'delta',
            'title' => 'Delta Force',
            'synopsis' => 'tentang Beta rahasia',
            'content_rating' => 'safe',
            'release_year' => 2022,
            'views_count' => 50,
            'followers_count' => 300,
            'avg_rating' => 6.00,
            'rating_count' => 1,
            'external_score' => null,
            'created_at' => date('Y-m-d H:i:s', $now - 86400 * 1),
        ));
        comic_test_insert_chapter($cDelta, 1.0, 'Ch 1', date('Y-m-d H:i:s', $now - 86400 * 3));

        // 7d views: gamma has 3 views (highest 7d)
        comic_test_insert_view($cGamma, null, date('Y-m-d H:i:s', $now - 86400 * 2));
        comic_test_insert_view($cGamma, null, date('Y-m-d H:i:s', $now - 86400 * 3));
        comic_test_insert_view($cGamma, null, date('Y-m-d H:i:s', $now - 86400 * 4));

        // 30d views: beta has 4 views at 20d ago (plus 0 in 7d), gamma has 3 in 7d
        for ($i = 0; $i < 4; $i++) {
            comic_test_insert_view($cBeta, null, date('Y-m-d H:i:s', $now - 86400 * 20));
        }

        // 90d views: delta has 5 views at 60d ago
        for ($i = 0; $i < 5; $i++) {
            comic_test_insert_view($cDelta, null, date('Y-m-d H:i:s', $now - 86400 * 60));
        }

        // Old view outside 90d: alpha has 10 views at 120d ago (only counts in all-time views_count)
        for ($i = 0; $i < 10; $i++) {
            comic_test_insert_view($cAlpha, null, date('Y-m-d H:i:s', $now - 86400 * 120));
        }

        // Content ratings: default includes all 3 levels
        assert_same(4, ComicModel::browse(array())['total']);
        assert_same(array('alpha', 'delta'), comic_test_slugs(ComicModel::browse(array('content_ratings' => array('safe'), 'sort' => 'title_az'))['items']));
        assert_same(array('beta'), comic_test_slugs(ComicModel::browse(array('content_ratings' => array('suggestive')))['items']));
        assert_same(array('gamma'), comic_test_slugs(ComicModel::browse(array('content_ratings' => array('erotica')))['items']));
        assert_same(array('beta', 'gamma'), comic_test_slugs(ComicModel::browse(array('content_ratings' => array('suggestive', 'erotica'), 'sort' => 'title_az'))['items']));
        assert_same(4, ComicModel::browse(array('content_ratings' => array('invalid_level')))['total'], 'Invalid rating falls back to 3 safe levels');

        // 1. best_match with q='Beta': exact 'Beta' > substring 'Gamma Beta Chronicle' > synopsis 'tentang Beta rahasia'
        assert_same(array('beta', 'gamma', 'delta'), comic_test_slugs(ComicModel::browse(array('q' => 'Beta', 'sort' => 'best_match'))['items']));
        // 2. latest_update
        assert_same(array('beta', 'delta', 'alpha', 'gamma'), comic_test_slugs(ComicModel::browse(array('sort' => 'latest_update'))['items']));
        // 3. recently_added
        assert_same(array('delta', 'beta', 'alpha', 'gamma'), comic_test_slugs(ComicModel::browse(array('sort' => 'recently_added'))['items']));
        // 4. title_az
        assert_same(array('alpha', 'beta', 'delta', 'gamma'), comic_test_slugs(ComicModel::browse(array('sort' => 'title_az'))['items']));
        // 5. title_za
        assert_same(array('gamma', 'delta', 'beta', 'alpha'), comic_test_slugs(ComicModel::browse(array('sort' => 'title_za'))['items']));
        // 6. year_newest (NULL year last)
        assert_same(array('beta', 'delta', 'alpha', 'gamma'), comic_test_slugs(ComicModel::browse(array('sort' => 'year_newest'))['items']));
        // 7. year_oldest (NULL year last)
        assert_same(array('alpha', 'delta', 'beta', 'gamma'), comic_test_slugs(ComicModel::browse(array('sort' => 'year_oldest'))['items']));
        // 8. highest_rated (beta uses external_score 9.50 since rating_count=0; alpha uses avg_rating 7.00 since rating_count=2)
        assert_same(array('beta', 'gamma', 'alpha', 'delta'), comic_test_slugs(ComicModel::browse(array('sort' => 'highest_rated'))['items']));
        // 9. most_viewed_7d (gamma has 3 views in 7d)
        assert_same('gamma', ComicModel::browse(array('sort' => 'most_viewed_7d'))['items'][0]['slug']);
        // 10. most_viewed_30d (beta has 4 views in 30d, gamma has 3)
        $mv30 = comic_test_slugs(ComicModel::browse(array('sort' => 'most_viewed_30d'))['items']);
        assert_same('beta', $mv30[0]);
        assert_same('gamma', $mv30[1]);
        // 11. most_viewed_90d (delta 5, beta 4, gamma 3, alpha 0)
        assert_same(array('delta', 'beta', 'gamma', 'alpha'), comic_test_slugs(ComicModel::browse(array('sort' => 'most_viewed_90d'))['items']));
        // 12. most_viewed_all (alpha 1000, beta 500, gamma 200, delta 50)
        assert_same(array('alpha', 'beta', 'gamma', 'delta'), comic_test_slugs(ComicModel::browse(array('sort' => 'most_viewed_all'))['items']));
        // 13. most_followed (delta 300, beta 200, alpha 50, gamma 10)
        assert_same(array('delta', 'beta', 'alpha', 'gamma'), comic_test_slugs(ComicModel::browse(array('sort' => 'most_followed'))['items']));

        // Unknown / malicious sort token falls back safely
        $badSort = ComicModel::browse(array('sort' => 'title; DROP TABLE comics;--'));
        assert_same(4, $badSort['total']);
    } finally {
        comic_test_reset_db();
    }
}

function test_home_sections_coverflow_complete_and_random(): void
{
    comic_test_load();
    comic_test_reset_db();

    try {
        assert_null(ComicModel::getRandomSlug(), 'Empty DB must return null random slug');

        $gAction = comic_test_insert_taxonomy('genres', 'Action', 'action');
        $now = time();
        $ids = array();
        for ($i = 1; $i <= 12; $i++) {
            $isHero = ($i <= 11) ? 1 : 0;
            $ids[$i] = comic_test_insert_comic(array(
                'slug' => 'hero-test-' . $i,
                'title' => 'Hero Comic ' . $i,
                'status' => ($i % 4 === 0) ? 'finished' : 'releasing',
                'views_count' => $i * 100,
                'is_featured_hero' => $isHero,
                'hero_order' => ($isHero === 1) ? (20 - $i) : 0,
                'created_at' => date('Y-m-d H:i:s', $now - (15 - $i) * 3600),
            ));
            comic_test_attach('comic_genres', 'genre_id', $ids[$i], array($gAction));
        }

        // Tie on published_at with decimal chapters: 10.5 must win over 10.0 via compare_chapter_numbers
        $samePub = date('Y-m-d H:i:s', $now - 7200);
        comic_test_insert_chapter($ids[11], 10.0, 'Bab Sepuluh', $samePub);
        comic_test_insert_chapter($ids[11], 10.5, 'Bab Ekstra', $samePub);
        comic_test_insert_chapter($ids[11], 2.0, 'Bab Dua', $samePub);

        // Another comic updated 10 days ago (hot window) with highest 14d views
        comic_test_insert_chapter($ids[3], 5.0, 'Bab Lima', date('Y-m-d H:i:s', $now - 86400 * 10));
        comic_test_insert_view($ids[3], null, date('Y-m-d H:i:s', $now - 86400 * 1));
        comic_test_insert_view($ids[3], null, date('Y-m-d H:i:s', $now - 86400 * 2));
        comic_test_insert_view($ids[3], null, date('Y-m-d H:i:s', $now - 86400 * 3));

        // Comic updated 25 days ago (outside 14d hot window) with lots of 30d views
        comic_test_insert_chapter($ids[8], 7.0, 'Bab Tujuh', date('Y-m-d H:i:s', $now - 86400 * 25));
        for ($j = 0; $j < 5; $j++) {
            comic_test_insert_view($ids[8], null, date('Y-m-d H:i:s', $now - 86400 * 5));
        }

        // Hero Spotlight returns at most 10 ordered by hero_order ASC (ids[11] has hero_order=9, lowest)
        $hero = ComicModel::getHeroSpotlight(10);
        assert_same(10, count($hero));
        assert_same('hero-test-11', $hero[0]['slug']);
        assert_equals(10.5, $hero[0]['latest_chapter']['chapter_number'], 'Decimal chapter 10.5 must beat 10.0 on tie');
        assert_same(1, count($hero[0]['genres']));

        // Home popular prioritizes 30d views then falls back to all-time views_count so all 12 return
        $pop = ComicModel::getHomePopular(20);
        assert_same(12, count($pop));
        assert_same('hero-test-8', $pop[0]['slug'], '5 views in 30d must lead');
        assert_same('hero-test-3', $pop[1]['slug'], '3 views in 30d must be second');
        assert_same('hero-test-12', $pop[2]['slug'], 'Fallback all-time views_count must order remaining comics');

        // Home new comics
        $newComics = ComicModel::getHomeNewComics(20);
        assert_same(12, count($newComics));
        assert_same('hero-test-12', $newComics[0]['slug']);
        assert_same('hero-test-1', $newComics[11]['slug']);

        // Latest updates 'new' paginated
        $latestNew = ComicModel::getLatestUpdates('new', 1, 5);
        assert_same(12, $latestNew['total']);
        assert_same(3, $latestNew['total_pages']);
        assert_same(5, count($latestNew['items']));
        assert_same('hero-test-11', $latestNew['items'][0]['slug']);

        // Latest updates 'hot' includes only comics with chapter in last 14d (ids[11] and ids[3]), sorted by recent views
        $latestHot = ComicModel::getLatestUpdates('hot', 1, 25);
        assert_same(2, $latestHot['total']);
        assert_same(array('hero-test-3', 'hero-test-11'), comic_test_slugs($latestHot['items']));

        // Complete series only status='finished' (4, 8, 12)
        $complete = ComicModel::getCompleteSeries(10);
        assert_same(3, count($complete));
        assert_same('hero-test-8', $complete[0]['slug'], 'Finished series with newest chapter must appear first');
        foreach ($complete as $item) {
            assert_same('finished', $item['status']);
        }

        // Random slug returns valid comic slug
        $randSlug = ComicModel::getRandomSlug();
        assert_not_null($randSlug);
        assert_contains('hero-test-', (string) $randSlug);

        // Hot fallback to latest update when no comic has chapter within last 14 days
        db()->exec('UPDATE chapters SET published_at = DATE_SUB(NOW(), INTERVAL 30 DAY)');
        $hotFallback = ComicModel::getLatestUpdates('hot', 1, 5);
        assert_same(12, $hotFallback['total'], 'Hot tab must fall back to latest updates when 14d window is empty');
    } finally {
        comic_test_reset_db();
    }
}

function test_detail_rating_scale_10_rank_views_and_catalog(): void
{
    comic_test_load();
    comic_test_reset_db();

    try {
        $u1 = comic_test_insert_user('rater1', 'rater1@example.com');
        $u2 = comic_test_insert_user('rater2', 'rater2@example.com');
        $u3 = comic_test_insert_user('rater3', 'rater3@example.com');

        $gAction = comic_test_insert_taxonomy('genres', 'Action', 'action');
        $tOpMc = comic_test_insert_taxonomy('tags', 'OP MC', 'op-mc');
        $fStrip = comic_test_insert_taxonomy('formats', 'Long Strip', 'long-strip');

        $c1 = comic_test_insert_comic(array(
            'slug' => 'solo-test',
            'title' => 'Solo Test',
            'author' => 'Chugong',
            'artist' => 'Dubu',
            'views_count' => 99,
            'followers_count' => 10,
            'avg_rating' => 0.00,
            'rating_count' => 0,
            'external_score' => 8.40,
        ));
        comic_test_attach('comic_genres', 'genre_id', $c1, array($gAction));
        comic_test_attach('comic_tags', 'tag_id', $c1, array($tOpMc));
        comic_test_attach('comic_formats', 'format_id', $c1, array($fStrip));
        comic_test_insert_chapter($c1, 1.0, 'Bab 1', date('Y-m-d H:i:s', time() - 600));
        db()->prepare('INSERT INTO comic_trackers (comic_id, provider, external_id, external_url, external_score) VALUES (:c, :p, :e, :u, :s)')
            ->execute(array(':c' => $c1, ':p' => 'anilist', ':e' => '105398', ':u' => 'https://anilist.co/manga/105398', ':s' => 8.40));

        $c2 = comic_test_insert_comic(array(
            'slug' => 'higher-rank',
            'title' => 'Higher Rank',
            'author' => 'Author Two',
            'artist' => 'Artist Two',
            'views_count' => 999,
            'followers_count' => 100,
            'avg_rating' => 9.50,
            'rating_count' => 10,
        ));

        // Before any user rating/review, display_rating falls back to external_score 8.40
        $detailBefore = ComicModel::getBySlug('solo-test');
        assert_not_null($detailBefore);
        assert_equals(8.40, $detailBefore['display_rating']);
        assert_same(0, $detailBefore['rating_count']);
        assert_same(1, $detailBefore['chapter_count']);
        assert_same(2, $detailBefore['rank']);
        assert_same(1, count($detailBefore['genres']));
        assert_same(1, count($detailBefore['tags']));
        assert_same(1, count($detailBefore['formats']));
        assert_same(1, count($detailBefore['trackers']));

        // recordView increments views_count & logs comic_views_log
        ComicModel::recordView($c1, $u1);
        ComicModel::recordView($c1, null);
        ComicModel::recordView(999999, null); // safe no-op
        $afterView = ComicModel::getById($c1);
        assert_not_null($afterView);
        assert_same(101, $afterView['views_count']);
        $viewLogCount = (int) db()->query('SELECT COUNT(*) FROM comic_views_log WHERE comic_id = ' . $c1)->fetchColumn();
        assert_same(2, $viewLogCount);

        // Rating scale 0-10: quick star 4 (*2 = 8.0) + review 10 => avg 9.00, count 2
        db()->prepare('INSERT INTO user_ratings (user_id, comic_id, score) VALUES (:u, :c, :s)')
            ->execute(array(':u' => $u1, ':c' => $c1, ':s' => 4));
        db()->prepare('INSERT INTO reviews (user_id, comic_id, verdict, score, body) VALUES (:u, :c, :v, :s, :b)')
            ->execute(array(':u' => $u2, ':c' => $c1, ':v' => 'recommended', ':s' => 10, ':b' => 'Mantap sekali!'));

        $avg = ComicModel::recalculateRating($c1);
        assert_equals(9.00, $avg);

        $detailAfter = ComicModel::getBySlug('solo-test');
        assert_not_null($detailAfter);
        assert_equals(9.00, $detailAfter['avg_rating']);
        assert_equals(9.00, $detailAfter['display_rating'], 'display_rating must use avg_rating when rating_count > 0');
        assert_same(2, $detailAfter['rating_count']);

        // Add another quick star 3 (*2 = 6.0) => (8 + 10 + 6) / 3 = 8.00
        db()->prepare('INSERT INTO user_ratings (user_id, comic_id, score) VALUES (:u, :c, :s)')
            ->execute(array(':u' => $u3, ':c' => $c1, ':s' => 3));
        assert_equals(8.00, ComicModel::recalculateRating($c1));

        // computeRankScore exact formula
        $detailUpdated = ComicModel::getBySlug('solo-test');
        assert_not_null($detailUpdated);
        $expectedScore = 8.0 * 10 + log10(101 + 1) * 5 + 10 * 0.2;
        $actualScore = ComicModel::computeRankScore($detailUpdated);
        assert_true(abs($expectedScore - $actualScore) < 0.0001, 'computeRankScore formula mismatch');

        // Rank order verification (c2 > c1)
        assert_same(1, ComicModel::getById($c2)['rank']);
        assert_same(2, ComicModel::getById($c1)['rank']);

        // Nonexistent slug/id
        assert_null(ComicModel::getBySlug('tidak-ada'));
        assert_null(ComicModel::getById(999999));

        // quickSearch
        assert_same(array(), ComicModel::quickSearch('   '));
        $qs = ComicModel::quickSearch('Solo', 8);
        assert_same(array('solo-test'), comic_test_slugs($qs));
        assert_same(1, count(ComicModel::quickSearch('o', 1)), 'quickSearch must honor limit');

        // getFilterCatalog
        $catalog = ComicModel::getFilterCatalog();
        assert_same(1, count($catalog['genres']));
        assert_same(1, count($catalog['formats']));
        assert_same(1, count($catalog['tags']));
        assert_same(array('Author Two', 'Chugong'), $catalog['authors']);
        assert_same(array('Artist Two', 'Dubu'), $catalog['artists']);
    } finally {
        comic_test_reset_db();
    }
}

function test_recommended_for_user_and_similar_comics(): void
{
    comic_test_load();
    comic_test_reset_db();

    try {
        $u1 = comic_test_insert_user('reader_rec', 'rec@example.com');
        $uFresh = comic_test_insert_user('reader_fresh', 'fresh@example.com');

        $gAction = comic_test_insert_taxonomy('genres', 'Action', 'action');
        $gFantasy = comic_test_insert_taxonomy('genres', 'Fantasy', 'fantasy');
        $gSciFi = comic_test_insert_taxonomy('genres', 'Sci-Fi', 'sci-fi');
        $gSlice = comic_test_insert_taxonomy('genres', 'Slice of Life', 'slice-of-life');

        $tMagic = comic_test_insert_taxonomy('tags', 'Magic', 'magic');
        $tSystem = comic_test_insert_taxonomy('tags', 'System', 'system');

        $cTarget = comic_test_insert_comic(array('slug' => 'target', 'title' => 'Target', 'type' => 'manhwa', 'views_count' => 100));
        comic_test_attach('comic_genres', 'genre_id', $cTarget, array($gAction, $gFantasy));
        comic_test_attach('comic_tags', 'tag_id', $cTarget, array($tMagic, $tSystem));

        // 2 genres (6) + 2 tags (4) + same type (2) = 12
        $cSim12 = comic_test_insert_comic(array('slug' => 'sim-12', 'title' => 'Sim 12', 'type' => 'manhwa', 'views_count' => 200));
        comic_test_attach('comic_genres', 'genre_id', $cSim12, array($gAction, $gFantasy));
        comic_test_attach('comic_tags', 'tag_id', $cSim12, array($tMagic, $tSystem));

        // 1 genre (3) + 1 tag (2) + diff type (0) = 5
        $cSim5 = comic_test_insert_comic(array('slug' => 'sim-5', 'title' => 'Sim 5', 'type' => 'manga', 'views_count' => 900));
        comic_test_attach('comic_genres', 'genre_id', $cSim5, array($gAction));
        comic_test_attach('comic_tags', 'tag_id', $cSim5, array($tMagic));

        // 0 genre + 0 tag + same type (2) = 2 (Sci-Fi)
        $cSim2 = comic_test_insert_comic(array('slug' => 'sim-2', 'title' => 'Sim 2', 'type' => 'manhwa', 'views_count' => 50));
        comic_test_attach('comic_genres', 'genre_id', $cSim2, array($gSciFi));

        // Slice of Life, diff type -> 0 similarity score
        $cUnrelated = comic_test_insert_comic(array('slug' => 'unrelated', 'title' => 'Unrelated', 'type' => 'manhua', 'views_count' => 5000));
        comic_test_attach('comic_genres', 'genre_id', $cUnrelated, array($gSlice));

        // Recommended fallback for user with no history = getHomePopular
        $freshRecs = ComicModel::getRecommendedForUser($uFresh, 20);
        assert_same('unrelated', $freshRecs[0]['slug'], 'User without history must fall back to popular comics');

        // Build user history concentrated in Action, Fantasy, Sci-Fi (excluding Slice of Life)
        $chTarget = comic_test_insert_chapter($cTarget, 1.0, 'Ch 1', date('Y-m-d H:i:s'));
        $chSim2 = comic_test_insert_chapter($cSim2, 1.0, 'Ch 1', date('Y-m-d H:i:s'));
        comic_test_insert_view($cTarget, $u1, date('Y-m-d H:i:s', time() - 3600));
        comic_test_insert_view($cTarget, $u1, date('Y-m-d H:i:s', time() - 1800));
        comic_test_insert_view($cSim2, $u1, date('Y-m-d H:i:s', time() - 900));
        db()->prepare('INSERT INTO reading_history (user_id, comic_id, chapter_id, last_page, is_completed) VALUES (:u, :c, :ch, 5, 1)')
            ->execute(array(':u' => $u1, ':c' => $cTarget, ':ch' => $chTarget));
        db()->prepare('INSERT INTO reading_history (user_id, comic_id, chapter_id, last_page, is_completed) VALUES (:u, :c, :ch, 3, 0)')
            ->execute(array(':u' => $u1, ':c' => $cSim2, ':ch' => $chSim2));

        // Mark cTarget as completed, cSim12 as dropped, cSim5 as reading
        $fStmt = db()->prepare('INSERT INTO user_follows (user_id, comic_id, folder_status) VALUES (:u, :c, :f)');
        $fStmt->execute(array(':u' => $u1, ':c' => $cTarget, ':f' => 'completed'));
        $fStmt->execute(array(':u' => $u1, ':c' => $cSim12, ':f' => 'dropped'));
        $fStmt->execute(array(':u' => $u1, ':c' => $cSim5, ':f' => 'reading'));

        $recs = ComicModel::getRecommendedForUser($u1, 20);
        $recSlugs = comic_test_slugs($recs);
        assert_false(in_array('target', $recSlugs, true), 'Completed comic must be excluded');
        assert_false(in_array('sim-12', $recSlugs, true), 'Dropped comic must be excluded');
        assert_false(in_array('unrelated', $recSlugs, true), 'Comic outside top 3 genres must be excluded');
        assert_true(in_array('sim-5', $recSlugs, true), 'Reading comic in top 3 genres must remain');
        assert_true(in_array('sim-2', $recSlugs, true), 'Unfollowed comic in top 3 genres must be recommended');

        // Similar comics scoring & exclusion
        $sim = ComicModel::getSimilarComics($cTarget, 10);
        assert_same(array('sim-12', 'sim-5', 'sim-2'), comic_test_slugs($sim));
        assert_same(12, $sim[0]['similarity_score']);
        assert_same(5, $sim[1]['similarity_score']);
        assert_same(2, $sim[2]['similarity_score']);
        assert_same(array(), ComicModel::getSimilarComics(999999, 10));
    } finally {
        comic_test_reset_db();
    }
}
