<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/helpers.php';

class ComicModel
{
    private const CONTENT_RATINGS = array('safe', 'suggestive', 'erotica');
    private const TYPES = array('manga', 'manhwa', 'manhua', 'other');
    private const DEMOGRAPHICS = array('josei', 'seinen', 'shoujo', 'shounen');
    private const STATUSES = array(
        'releasing',
        'finished',
        'hiatus',
        'discontinued',
        'not_yet_released',
    );
    private const SORT_OPTIONS = array(
        'best_match',
        'latest_update',
        'recently_added',
        'title_az',
        'title_za',
        'year_newest',
        'year_oldest',
        'highest_rated',
        'most_viewed_7d',
        'most_viewed_30d',
        'most_viewed_90d',
        'most_viewed_all',
        'most_followed',
    );
    private const TAXONOMY_TABLES = array('genres', 'tags', 'formats');
    private const DISPLAY_RATING_SQL = '(CASE WHEN c.rating_count > 0 THEN c.avg_rating ELSE COALESCE(c.external_score, 0) END)';
    private const CHAPTER_STATS_JOIN = ' LEFT JOIN (SELECT comic_id, COUNT(*) AS chapter_count, MAX(published_at) AS latest_chapter_at FROM chapters GROUP BY comic_id) ch ON ch.comic_id = c.id';

    public static function getHeroSpotlight(int $limit = 10): array
    {
        $limit = max(1, min(50, $limit));
        $sql = 'SELECT c.*, COALESCE(ch.chapter_count, 0) AS chapter_count, ch.latest_chapter_at'
            . ' FROM comics c'
            . self::CHAPTER_STATS_JOIN
            . ' ORDER BY c.is_featured_hero DESC, c.hero_order ASC, c.views_count DESC, c.id ASC'
            . ' LIMIT :limit';

        $stmt = db()->prepare($sql);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return self::hydrateComics($stmt->fetchAll(PDO::FETCH_ASSOC), false);
    }

    public static function getHomePopular(int $limit = 20): array
    {
        $limit = max(1, min(100, $limit));
        $sql = 'SELECT c.*, COALESCE(ch.chapter_count, 0) AS chapter_count, ch.latest_chapter_at,'
            . ' COALESCE(v30.views_30d, 0) AS views_30d'
            . ' FROM comics c'
            . self::CHAPTER_STATS_JOIN
            . ' LEFT JOIN ('
            . '     SELECT comic_id, COUNT(*) AS views_30d'
            . '     FROM comic_views_log'
            . '     WHERE viewed_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)'
            . '     GROUP BY comic_id'
            . ' ) v30 ON v30.comic_id = c.id'
            . ' ORDER BY COALESCE(v30.views_30d, 0) DESC, c.views_count DESC, c.id DESC'
            . ' LIMIT :limit';

        $stmt = db()->prepare($sql);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return self::hydrateComics($stmt->fetchAll(PDO::FETCH_ASSOC), false);
    }

    public static function getHomeNewComics(int $limit = 20): array
    {
        $limit = max(1, min(100, $limit));
        $sql = 'SELECT c.*, COALESCE(ch.chapter_count, 0) AS chapter_count, ch.latest_chapter_at'
            . ' FROM comics c'
            . self::CHAPTER_STATS_JOIN
            . ' ORDER BY c.created_at DESC, c.id DESC'
            . ' LIMIT :limit';

        $stmt = db()->prepare($sql);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return self::hydrateComics($stmt->fetchAll(PDO::FETCH_ASSOC), false);
    }

    public static function getLatestUpdates(string $tab = 'new', int $page = 1, int $perPage = 25): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;
        $pdo = db();

        if ($tab === 'hot') {
            $hotCountSql = 'SELECT COUNT(*) FROM ('
                . ' SELECT comic_id, MAX(published_at) AS latest_chapter_at'
                . ' FROM chapters'
                . ' GROUP BY comic_id'
                . ' HAVING latest_chapter_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)'
                . ' ) recent_ch';
            $hotTotal = (int) $pdo->query($hotCountSql)->fetchColumn();

            if ($hotTotal > 0) {
                $hotSql = 'SELECT c.*, COALESCE(ch.chapter_count, 0) AS chapter_count, ch.latest_chapter_at,'
                    . ' COALESCE(v14.views_14d, 0) AS views_14d'
                    . ' FROM comics c'
                    . ' INNER JOIN ('
                    . '     SELECT comic_id, COUNT(*) AS chapter_count, MAX(published_at) AS latest_chapter_at'
                    . '     FROM chapters'
                    . '     GROUP BY comic_id'
                    . '     HAVING latest_chapter_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)'
                    . ' ) ch ON ch.comic_id = c.id'
                    . ' LEFT JOIN ('
                    . '     SELECT comic_id, COUNT(*) AS views_14d'
                    . '     FROM comic_views_log'
                    . '     WHERE viewed_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)'
                    . '     GROUP BY comic_id'
                    . ' ) v14 ON v14.comic_id = c.id'
                    . ' ORDER BY COALESCE(v14.views_14d, 0) DESC, c.views_count DESC, ch.latest_chapter_at DESC, c.id DESC'
                    . ' LIMIT :limit OFFSET :offset';

                $stmt = $pdo->prepare($hotSql);
                $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
                $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
                $stmt->execute();

                return self::buildPageResult(
                    self::hydrateComics($stmt->fetchAll(PDO::FETCH_ASSOC), false),
                    $hotTotal,
                    $page,
                    $perPage
                );
            }
        }

        $total = (int) $pdo->query('SELECT COUNT(*) FROM comics')->fetchColumn();
        $sql = 'SELECT c.*, COALESCE(ch.chapter_count, 0) AS chapter_count, ch.latest_chapter_at'
            . ' FROM comics c'
            . self::CHAPTER_STATS_JOIN
            . ' ORDER BY (ch.latest_chapter_at IS NOT NULL) DESC, ch.latest_chapter_at DESC, c.updated_at DESC, c.id DESC'
            . ' LIMIT :limit OFFSET :offset';

        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return self::buildPageResult(
            self::hydrateComics($stmt->fetchAll(PDO::FETCH_ASSOC), false),
            $total,
            $page,
            $perPage
        );
    }

    public static function getCompleteSeries(int $limit = 10): array
    {
        $limit = max(1, min(100, $limit));
        $sql = 'SELECT c.*, COALESCE(ch.chapter_count, 0) AS chapter_count, ch.latest_chapter_at'
            . ' FROM comics c'
            . self::CHAPTER_STATS_JOIN
            . ' WHERE c.status = :status'
            . ' ORDER BY (ch.latest_chapter_at IS NOT NULL) DESC, COALESCE(ch.latest_chapter_at, c.updated_at) DESC, c.views_count DESC, c.id DESC'
            . ' LIMIT :limit';

        $stmt = db()->prepare($sql);
        $stmt->bindValue(':status', 'finished', PDO::PARAM_STR);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return self::hydrateComics($stmt->fetchAll(PDO::FETCH_ASSOC), false);
    }

    public static function getRecommendedForUser(int $userId, int $limit = 20): array
    {
        $limit = max(1, min(100, $limit));
        if ($userId <= 0) {
            return self::getHomePopular($limit);
        }

        $pdo = db();
        $topGenresSql = 'SELECT cg.genre_id, COUNT(*) AS hit_count'
            . ' FROM ('
            . '     SELECT comic_id FROM comic_views_log WHERE user_id = :u1'
            . '     UNION ALL'
            . '     SELECT comic_id FROM reading_history WHERE user_id = :u2'
            . ' ) activity'
            . ' INNER JOIN comic_genres cg ON cg.comic_id = activity.comic_id'
            . ' GROUP BY cg.genre_id'
            . ' ORDER BY hit_count DESC, cg.genre_id ASC'
            . ' LIMIT 3';

        $genreStmt = $pdo->prepare($topGenresSql);
        $genreStmt->bindValue(':u1', $userId, PDO::PARAM_INT);
        $genreStmt->bindValue(':u2', $userId, PDO::PARAM_INT);
        $genreStmt->execute();
        $topGenreIds = array_map('intval', $genreStmt->fetchAll(PDO::FETCH_COLUMN));

        if (count($topGenreIds) === 0) {
            return self::getHomePopular($limit);
        }

        $matchParams = array();
        $filterParams = array();
        $matchPlaceholders = self::buildIntPlaceholders('rgm', $topGenreIds, $matchParams);
        $filterPlaceholders = self::buildIntPlaceholders('rgf', $topGenreIds, $filterParams);

        $sql = 'SELECT c.*, COALESCE(ch.chapter_count, 0) AS chapter_count, ch.latest_chapter_at,'
            . ' (SELECT COUNT(*) FROM comic_genres cgm WHERE cgm.comic_id = c.id AND cgm.genre_id IN (' . $matchPlaceholders . ')) AS matched_genres'
            . ' FROM comics c'
            . self::CHAPTER_STATS_JOIN
            . ' WHERE EXISTS ('
            . '     SELECT 1 FROM comic_genres cgf'
            . '     WHERE cgf.comic_id = c.id AND cgf.genre_id IN (' . $filterPlaceholders . ')'
            . ' )'
            . ' AND NOT EXISTS ('
            . '     SELECT 1 FROM user_follows uf'
            . '     WHERE uf.comic_id = c.id AND uf.user_id = :u_excl AND uf.folder_status IN (\'completed\', \'dropped\')'
            . ' )'
            . ' ORDER BY matched_genres DESC, ' . self::DISPLAY_RATING_SQL . ' DESC, c.views_count DESC, c.id DESC'
            . ' LIMIT :limit';

        $stmt = $pdo->prepare($sql);
        self::bindParams($stmt, $matchParams);
        self::bindParams($stmt, $filterParams);
        $stmt->bindValue(':u_excl', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return self::hydrateComics($stmt->fetchAll(PDO::FETCH_ASSOC), false);
    }

    public static function getSimilarComics(int $comicId, int $limit = 10): array
    {
        $limit = max(1, min(50, $limit));
        if ($comicId <= 0) {
            return array();
        }

        $pdo = db();
        $targetStmt = $pdo->prepare('SELECT id, type FROM comics WHERE id = :id LIMIT 1');
        $targetStmt->bindValue(':id', $comicId, PDO::PARAM_INT);
        $targetStmt->execute();
        $target = $targetStmt->fetch(PDO::FETCH_ASSOC);

        if ($target === false) {
            return array();
        }

        $gStmt = $pdo->prepare('SELECT genre_id FROM comic_genres WHERE comic_id = :id');
        $gStmt->bindValue(':id', $comicId, PDO::PARAM_INT);
        $gStmt->execute();
        $genreIds = array_map('intval', $gStmt->fetchAll(PDO::FETCH_COLUMN));

        $tStmt = $pdo->prepare('SELECT tag_id FROM comic_tags WHERE comic_id = :id');
        $tStmt->bindValue(':id', $comicId, PDO::PARAM_INT);
        $tStmt->execute();
        $tagIds = array_map('intval', $tStmt->fetchAll(PDO::FETCH_COLUMN));

        $scoreParams = array();
        $scoreParts = array();

        if (count($genreIds) > 0) {
            $gPlaceholders = self::buildIntPlaceholders('sg', $genreIds, $scoreParams);
            $scoreParts[] = '(SELECT COUNT(*) FROM comic_genres cg WHERE cg.comic_id = c.id AND cg.genre_id IN (' . $gPlaceholders . ')) * 3';
        }

        if (count($tagIds) > 0) {
            $tPlaceholders = self::buildIntPlaceholders('st', $tagIds, $scoreParams);
            $scoreParts[] = '(SELECT COUNT(*) FROM comic_tags ct WHERE ct.comic_id = c.id AND ct.tag_id IN (' . $tPlaceholders . ')) * 2';
        }

        $scoreParts[] = '(CASE WHEN c.type = :target_type THEN 2 ELSE 0 END)';
        $scoreParams[':target_type'] = (string) $target['type'];

        $scoreExpr = '(' . implode(' + ', $scoreParts) . ')';

        $sql = 'SELECT scored.*, COALESCE(ch.chapter_count, 0) AS chapter_count, ch.latest_chapter_at'
            . ' FROM ('
            . '     SELECT c.*, ' . $scoreExpr . ' AS similarity_score'
            . '     FROM comics c'
            . '     WHERE c.id <> :exclude_id'
            . ' ) scored'
            . ' LEFT JOIN ('
            . '     SELECT comic_id, COUNT(*) AS chapter_count, MAX(published_at) AS latest_chapter_at'
            . '     FROM chapters'
            . '     GROUP BY comic_id'
            . ' ) ch ON ch.comic_id = scored.id'
            . ' WHERE scored.similarity_score > 0'
            . ' ORDER BY scored.similarity_score DESC, scored.avg_rating DESC, scored.views_count DESC, scored.id ASC'
            . ' LIMIT :limit';

        $stmt = $pdo->prepare($sql);
        self::bindParams($stmt, $scoreParams);
        $stmt->bindValue(':exclude_id', $comicId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return self::hydrateComics($stmt->fetchAll(PDO::FETCH_ASSOC), false);
    }

    public static function browse(array $filters, int $page = 1, int $perPage = 24): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;
        $pdo = db();

        $whereClauses = array();
        $whereParams = array();

        $query = isset($filters['q']) && is_string($filters['q']) ? trim($filters['q']) : '';
        if ($query !== '') {
            $pattern = '%' . self::escapeLike($query) . '%';
            $whereClauses[] = '(c.title LIKE :q_title ESCAPE \'!\''
                . ' OR c.alt_titles LIKE :q_alt ESCAPE \'!\''
                . ' OR c.synopsis LIKE :q_syn ESCAPE \'!\''
                . ' OR c.author LIKE :q_author ESCAPE \'!\''
                . ' OR c.artist LIKE :q_artist ESCAPE \'!\')';
            $whereParams[':q_title'] = $pattern;
            $whereParams[':q_alt'] = $pattern;
            $whereParams[':q_syn'] = $pattern;
            $whereParams[':q_author'] = $pattern;
            $whereParams[':q_artist'] = $pattern;
        }

        $ratings = self::filterWhitelist(
            self::normalizeList($filters['content_ratings'] ?? array()),
            self::CONTENT_RATINGS
        );
        if (count($ratings) === 0) {
            $ratings = self::CONTENT_RATINGS;
        }
        $ratingPlaceholders = self::buildStringPlaceholders('cr', $ratings, $whereParams);
        $whereClauses[] = 'c.content_rating IN (' . $ratingPlaceholders . ')';

        $types = self::filterWhitelist(
            self::normalizeList($filters['types'] ?? array()),
            self::TYPES
        );
        if (count($types) > 0) {
            $typePlaceholders = self::buildStringPlaceholders('ty', $types, $whereParams);
            $whereClauses[] = 'c.type IN (' . $typePlaceholders . ')';
        }

        $demographics = self::filterWhitelist(
            self::normalizeList($filters['demographics'] ?? array()),
            self::DEMOGRAPHICS
        );
        if (count($demographics) > 0) {
            $demoPlaceholders = self::buildStringPlaceholders('dm', $demographics, $whereParams);
            $whereClauses[] = 'c.demographic IN (' . $demoPlaceholders . ')';
        }

        $statuses = self::filterWhitelist(
            self::normalizeList($filters['statuses'] ?? array()),
            self::STATUSES
        );
        if (count($statuses) > 0) {
            $statusPlaceholders = self::buildStringPlaceholders('st', $statuses, $whereParams);
            $whereClauses[] = 'c.status IN (' . $statusPlaceholders . ')';
        }

        self::applyTaxonomyFilters($filters, $whereClauses, $whereParams);

        $chaptersMin = self::parseNullableInt($filters['chapters_min'] ?? null);
        $chaptersMax = self::parseNullableInt($filters['chapters_max'] ?? null);
        $needsChapterJoinInCount = false;

        if ($chaptersMin !== null) {
            $whereClauses[] = 'COALESCE(ch.chapter_count, 0) >= :ch_min';
            $whereParams[':ch_min'] = $chaptersMin;
            $needsChapterJoinInCount = true;
        }
        if ($chaptersMax !== null) {
            $whereClauses[] = 'COALESCE(ch.chapter_count, 0) <= :ch_max';
            $whereParams[':ch_max'] = $chaptersMax;
            $needsChapterJoinInCount = true;
        }

        $yearFrom = self::parseNullableInt($filters['year_from'] ?? null);
        if ($yearFrom !== null) {
            $whereClauses[] = 'c.release_year >= :year_from';
            $whereParams[':year_from'] = $yearFrom;
        }

        $yearTo = self::parseNullableInt($filters['year_to'] ?? null);
        if ($yearTo !== null) {
            $whereClauses[] = 'c.release_year <= :year_to';
            $whereParams[':year_to'] = $yearTo;
        }

        $author = isset($filters['author']) && is_string($filters['author']) ? trim($filters['author']) : '';
        if ($author !== '') {
            $whereClauses[] = 'c.author LIKE :author_sub ESCAPE \'!\'';
            $whereParams[':author_sub'] = '%' . self::escapeLike($author) . '%';
        }

        $artist = isset($filters['artist']) && is_string($filters['artist']) ? trim($filters['artist']) : '';
        if ($artist !== '') {
            $whereClauses[] = 'c.artist LIKE :artist_sub ESCAPE \'!\'';
            $whereParams[':artist_sub'] = '%' . self::escapeLike($artist) . '%';
        }

        $whereSql = count($whereClauses) > 0 ? ' WHERE ' . implode(' AND ', $whereClauses) : '';

        $countSql = 'SELECT COUNT(*) FROM comics c'
            . ($needsChapterJoinInCount ? self::CHAPTER_STATS_JOIN : '')
            . $whereSql;
        $countStmt = $pdo->prepare($countSql);
        self::bindParams($countStmt, $whereParams);
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        if ($total === 0) {
            return self::buildPageResult(array(), 0, $page, $perPage);
        }

        $sortRaw = isset($filters['sort']) && is_string($filters['sort']) ? trim($filters['sort']) : '';
        $sort = in_array($sortRaw, self::SORT_OPTIONS, true) ? $sortRaw : 'latest_update';

        $orderParams = array();
        $periodJoin = '';
        $orderSql = self::buildBrowseOrder($sort, $query, $periodJoin, $orderParams);

        $dataSql = 'SELECT c.*, COALESCE(ch.chapter_count, 0) AS chapter_count, ch.latest_chapter_at'
            . ' FROM comics c'
            . self::CHAPTER_STATS_JOIN
            . $periodJoin
            . $whereSql
            . ' ORDER BY ' . $orderSql
            . ' LIMIT :limit OFFSET :offset';

        $stmt = $pdo->prepare($dataSql);
        self::bindParams($stmt, $whereParams);
        self::bindParams($stmt, $orderParams);
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return self::buildPageResult(
            self::hydrateComics($stmt->fetchAll(PDO::FETCH_ASSOC), false),
            $total,
            $page,
            $perPage
        );
    }

    public static function getRandomSlug(): ?string
    {
        $slug = db()->query('SELECT slug FROM comics ORDER BY RAND() LIMIT 1')->fetchColumn();
        if (!is_string($slug) || $slug === '') {
            return null;
        }

        return $slug;
    }

    public static function getBySlug(string $slug): ?array
    {
        $slug = trim($slug);
        if ($slug === '') {
            return null;
        }

        $sql = 'SELECT c.*, COALESCE(ch.chapter_count, 0) AS chapter_count, ch.latest_chapter_at'
            . ' FROM comics c'
            . self::CHAPTER_STATS_JOIN
            . ' WHERE c.slug = :slug'
            . ' LIMIT 1';

        $stmt = db()->prepare($sql);
        $stmt->bindValue(':slug', $slug, PDO::PARAM_STR);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return null;
        }

        $hydrated = self::hydrateComics(array($row), true);

        return isset($hydrated[0]) ? $hydrated[0] : null;
    }

    public static function getById(int $comicId): ?array
    {
        if ($comicId <= 0) {
            return null;
        }

        $sql = 'SELECT c.*, COALESCE(ch.chapter_count, 0) AS chapter_count, ch.latest_chapter_at'
            . ' FROM comics c'
            . self::CHAPTER_STATS_JOIN
            . ' WHERE c.id = :id'
            . ' LIMIT 1';

        $stmt = db()->prepare($sql);
        $stmt->bindValue(':id', $comicId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return null;
        }

        $hydrated = self::hydrateComics(array($row), true);

        return isset($hydrated[0]) ? $hydrated[0] : null;
    }

    public static function quickSearch(string $query, int $limit = 8): array
    {
        $query = trim($query);
        if ($query === '') {
            return array();
        }

        $limit = max(1, min(50, $limit));
        $escaped = self::escapeLike($query);
        $pattern = '%' . $escaped . '%';
        $prefix = $escaped . '%';

        $sql = 'SELECT c.*, COALESCE(ch.chapter_count, 0) AS chapter_count, ch.latest_chapter_at'
            . ' FROM comics c'
            . self::CHAPTER_STATS_JOIN
            . ' WHERE c.title LIKE :q_title ESCAPE \'!\''
            . ' OR c.alt_titles LIKE :q_alt ESCAPE \'!\''
            . ' OR c.author LIKE :q_author ESCAPE \'!\''
            . ' OR c.artist LIKE :q_artist ESCAPE \'!\''
            . ' ORDER BY'
            . ' CASE'
            . '     WHEN c.title = :o_exact THEN 0'
            . '     WHEN c.title LIKE :o_prefix ESCAPE \'!\' THEN 1'
            . '     WHEN c.title LIKE :o_sub ESCAPE \'!\' THEN 2'
            . '     ELSE 3'
            . ' END ASC,'
            . ' c.views_count DESC, c.id ASC'
            . ' LIMIT :limit';

        $stmt = db()->prepare($sql);
        $stmt->bindValue(':q_title', $pattern, PDO::PARAM_STR);
        $stmt->bindValue(':q_alt', $pattern, PDO::PARAM_STR);
        $stmt->bindValue(':q_author', $pattern, PDO::PARAM_STR);
        $stmt->bindValue(':q_artist', $pattern, PDO::PARAM_STR);
        $stmt->bindValue(':o_exact', $query, PDO::PARAM_STR);
        $stmt->bindValue(':o_prefix', $prefix, PDO::PARAM_STR);
        $stmt->bindValue(':o_sub', $pattern, PDO::PARAM_STR);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return self::hydrateComics($stmt->fetchAll(PDO::FETCH_ASSOC), false);
    }

    public static function getFilterCatalog(): array
    {
        $pdo = db();

        $genresSql = 'SELECT g.id, g.name, g.slug, COUNT(cg.comic_id) AS comic_count'
            . ' FROM genres g'
            . ' LEFT JOIN comic_genres cg ON cg.genre_id = g.id'
            . ' GROUP BY g.id, g.name, g.slug'
            . ' ORDER BY g.name ASC';
        $formatsSql = 'SELECT f.id, f.name, f.slug, COUNT(cf.comic_id) AS comic_count'
            . ' FROM formats f'
            . ' LEFT JOIN comic_formats cf ON cf.format_id = f.id'
            . ' GROUP BY f.id, f.name, f.slug'
            . ' ORDER BY f.name ASC';
        $tagsSql = 'SELECT t.id, t.name, t.slug, COUNT(ct.comic_id) AS comic_count'
            . ' FROM tags t'
            . ' LEFT JOIN comic_tags ct ON ct.tag_id = t.id'
            . ' GROUP BY t.id, t.name, t.slug'
            . ' ORDER BY t.name ASC';

        $authors = $pdo->query("SELECT DISTINCT author FROM comics WHERE author <> '' ORDER BY author ASC")
            ->fetchAll(PDO::FETCH_COLUMN);
        $artists = $pdo->query("SELECT DISTINCT artist FROM comics WHERE artist <> '' ORDER BY artist ASC")
            ->fetchAll(PDO::FETCH_COLUMN);

        return array(
            'genres' => self::castCatalogRows($pdo->query($genresSql)->fetchAll(PDO::FETCH_ASSOC)),
            'formats' => self::castCatalogRows($pdo->query($formatsSql)->fetchAll(PDO::FETCH_ASSOC)),
            'tags' => self::castCatalogRows($pdo->query($tagsSql)->fetchAll(PDO::FETCH_ASSOC)),
            'authors' => array_map('strval', $authors),
            'artists' => array_map('strval', $artists),
        );
    }

    public static function recordView(int $comicId, ?int $userId): void
    {
        if ($comicId <= 0) {
            return;
        }

        $normalizedUserId = ($userId !== null && $userId > 0) ? $userId : null;
        $pdo = db();
        $startedTx = false;

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTx = true;
        }

        try {
            $upd = $pdo->prepare('UPDATE comics SET views_count = views_count + 1 WHERE id = :id');
            $upd->bindValue(':id', $comicId, PDO::PARAM_INT);
            $upd->execute();

            if ($upd->rowCount() > 0) {
                $ins = $pdo->prepare('INSERT INTO comic_views_log (user_id, comic_id, viewed_at) VALUES (:uid, :cid, NOW())');
                if ($normalizedUserId === null) {
                    $ins->bindValue(':uid', null, PDO::PARAM_NULL);
                } else {
                    $ins->bindValue(':uid', $normalizedUserId, PDO::PARAM_INT);
                }
                $ins->bindValue(':cid', $comicId, PDO::PARAM_INT);
                $ins->execute();
            }

            if ($startedTx) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function recalculateRating(int $comicId): float
    {
        if ($comicId <= 0) {
            return 0.0;
        }

        $pdo = db();
        $sql = 'SELECT COUNT(*) AS total_count, COALESCE(AVG(scaled_score), 0) AS avg_score'
            . ' FROM ('
            . '     SELECT (score * 2.0) AS scaled_score FROM user_ratings WHERE comic_id = :c1'
            . '     UNION ALL'
            . '     SELECT (score * 1.0) AS scaled_score FROM reviews WHERE comic_id = :c2'
            . ' ) combined_scores';

        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':c1', $comicId, PDO::PARAM_INT);
        $stmt->bindValue(':c2', $comicId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        $count = $row !== false ? (int) $row['total_count'] : 0;
        $rawAvg = ($row !== false && $count > 0) ? (float) $row['avg_score'] : 0.0;
        $avg = round(max(0.0, min(10.0, $rawAvg)), 2);

        $upd = $pdo->prepare('UPDATE comics SET avg_rating = :avg, rating_count = :cnt WHERE id = :id');
        $upd->bindValue(':avg', number_format($avg, 2, '.', ''), PDO::PARAM_STR);
        $upd->bindValue(':cnt', $count, PDO::PARAM_INT);
        $upd->bindValue(':id', $comicId, PDO::PARAM_INT);
        $upd->execute();

        return $avg;
    }

    public static function computeRankScore(array $comic): float
    {
        $avgRating = isset($comic['avg_rating']) ? (float) $comic['avg_rating'] : 0.0;
        $viewsCount = isset($comic['views_count']) ? max(0, (int) $comic['views_count']) : 0;
        $followersCount = isset($comic['followers_count']) ? max(0, (int) $comic['followers_count']) : 0;

        return (float) ($avgRating * 10.0 + log10($viewsCount + 1) * 5.0 + $followersCount * 0.2);
    }

    private static function applyTaxonomyFilters(array $filters, array &$whereClauses, array &$whereParams): void
    {
        $matchRaw = isset($filters['match']) && is_string($filters['match']) ? strtolower(trim($filters['match'])) : 'and';
        $matchMode = ($matchRaw === 'or') ? 'or' : 'and';

        $specs = array(
            array('key' => 'genres', 'table' => 'genres', 'pivot' => 'comic_genres', 'fk' => 'genre_id', 'allow_name' => false),
            array('key' => 'tags', 'table' => 'tags', 'pivot' => 'comic_tags', 'fk' => 'tag_id', 'allow_name' => true),
            array('key' => 'formats', 'table' => 'formats', 'pivot' => 'comic_formats', 'fk' => 'format_id', 'allow_name' => false),
        );

        $hasAnyInput = false;
        $orClauses = array();

        foreach ($specs as $spec) {
            $tokens = self::normalizeList($filters[$spec['key']] ?? array());
            if (count($tokens) === 0) {
                continue;
            }
            $hasAnyInput = true;
            $resolved = self::resolveTaxonomySelection($spec['table'], $tokens, $spec['allow_name']);

            if ($matchMode === 'and') {
                if ($resolved['has_missing']) {
                    $whereClauses[] = '1 = 0';
                    return;
                }
                foreach ($resolved['ids'] as $idx => $id) {
                    $param = ':tx_' . $spec['key'] . '_' . $idx;
                    $whereClauses[] = 'EXISTS (SELECT 1 FROM ' . $spec['pivot'] . ' tx WHERE tx.comic_id = c.id AND tx.' . $spec['fk'] . ' = ' . $param . ')';
                    $whereParams[$param] = $id;
                }
            } else {
                if (count($resolved['ids']) > 0) {
                    $placeholders = self::buildIntPlaceholders('txor_' . $spec['key'], $resolved['ids'], $whereParams);
                    $orClauses[] = 'EXISTS (SELECT 1 FROM ' . $spec['pivot'] . ' tx WHERE tx.comic_id = c.id AND tx.' . $spec['fk'] . ' IN (' . $placeholders . '))';
                }
            }
        }

        if ($matchMode === 'or' && $hasAnyInput) {
            if (count($orClauses) === 0) {
                $whereClauses[] = '1 = 0';
            } else {
                $whereClauses[] = '(' . implode(' OR ', $orClauses) . ')';
            }
        }
    }

    private static function resolveTaxonomySelection(string $table, array $tokens, bool $allowName): array
    {
        if (!in_array($table, self::TAXONOMY_TABLES, true) || count($tokens) === 0) {
            return array('ids' => array(), 'has_missing' => false);
        }

        $numericIds = array();
        $stringTokens = array();
        $uniqueInputs = array();

        foreach ($tokens as $raw) {
            $tok = trim((string) $raw);
            if ($tok === '') {
                continue;
            }
            $key = strtolower($tok);
            if (isset($uniqueInputs[$key])) {
                continue;
            }
            $uniqueInputs[$key] = $tok;

            if (ctype_digit($tok)) {
                $numericIds[] = (int) $tok;
            } else {
                $stringTokens[] = $tok;
            }
        }

        if (count($uniqueInputs) === 0) {
            return array('ids' => array(), 'has_missing' => false);
        }

        $conditions = array();
        $params = array();

        if (count($numericIds) > 0) {
            $idPh = self::buildIntPlaceholders('ri', $numericIds, $params);
            $conditions[] = 'id IN (' . $idPh . ')';
        }
        if (count($stringTokens) > 0) {
            $slugPh = self::buildStringPlaceholders('rs', $stringTokens, $params);
            $conditions[] = 'slug IN (' . $slugPh . ')';
            if ($allowName) {
                $namePh = self::buildStringPlaceholders('rn', $stringTokens, $params);
                $conditions[] = 'name IN (' . $namePh . ')';
            }
        }

        $sql = 'SELECT id, slug, name FROM ' . $table . ' WHERE ' . implode(' OR ', $conditions);
        $stmt = db()->prepare($sql);
        self::bindParams($stmt, $params);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $matchedTokens = array();
        $resolvedIds = array();

        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $resolvedIds[$id] = $id;
            $idKey = (string) $id;
            $slugKey = strtolower((string) $row['slug']);
            $nameKey = strtolower((string) $row['name']);

            if (isset($uniqueInputs[$idKey])) {
                $matchedTokens[$idKey] = true;
            }
            if (isset($uniqueInputs[$slugKey])) {
                $matchedTokens[$slugKey] = true;
            }
            if ($allowName && isset($uniqueInputs[$nameKey])) {
                $matchedTokens[$nameKey] = true;
            }
        }

        $hasMissing = count($matchedTokens) < count($uniqueInputs);

        return array(
            'ids' => array_values($resolvedIds),
            'has_missing' => $hasMissing,
        );
    }

    private static function buildBrowseOrder(
        string $sort,
        string $query,
        string &$periodJoin,
        array &$orderParams
    ): string {
        $periodJoin = '';
        $orderParams = array();

        switch ($sort) {
            case 'best_match':
                if ($query !== '') {
                    $escaped = self::escapeLike($query);
                    $pattern = '%' . $escaped . '%';
                    $prefix = $escaped . '%';
                    $orderParams[':bm_exact'] = $query;
                    $orderParams[':bm_prefix'] = $prefix;
                    $orderParams[':bm_title'] = $pattern;
                    $orderParams[':bm_alt'] = $pattern;
                    $orderParams[':bm_author'] = $pattern;
                    $orderParams[':bm_artist'] = $pattern;

                    return 'CASE'
                        . ' WHEN c.title = :bm_exact THEN 0'
                        . ' WHEN c.title LIKE :bm_prefix ESCAPE \'!\' THEN 1'
                        . ' WHEN c.title LIKE :bm_title ESCAPE \'!\' THEN 2'
                        . ' WHEN c.alt_titles LIKE :bm_alt ESCAPE \'!\''
                        . ' OR c.author LIKE :bm_author ESCAPE \'!\''
                        . ' OR c.artist LIKE :bm_artist ESCAPE \'!\' THEN 3'
                        . ' ELSE 4'
                        . ' END ASC, ' . self::DISPLAY_RATING_SQL . ' DESC, c.views_count DESC, c.id ASC';
                }
                return self::DISPLAY_RATING_SQL . ' DESC, c.views_count DESC, c.id DESC';

            case 'recently_added':
                return 'c.created_at DESC, c.id DESC';

            case 'title_az':
                return 'c.title ASC, c.id ASC';

            case 'title_za':
                return 'c.title DESC, c.id DESC';

            case 'year_newest':
                return '(c.release_year IS NULL) ASC, c.release_year DESC, c.id DESC';

            case 'year_oldest':
                return '(c.release_year IS NULL) ASC, c.release_year ASC, c.id ASC';

            case 'highest_rated':
                return self::DISPLAY_RATING_SQL . ' DESC, c.rating_count DESC, c.views_count DESC, c.id ASC';

            case 'most_viewed_7d':
                $periodJoin = self::buildViewsPeriodJoin(7);
                return 'COALESCE(pv.period_views, 0) DESC, c.views_count DESC, c.id ASC';

            case 'most_viewed_30d':
                $periodJoin = self::buildViewsPeriodJoin(30);
                return 'COALESCE(pv.period_views, 0) DESC, c.views_count DESC, c.id ASC';

            case 'most_viewed_90d':
                $periodJoin = self::buildViewsPeriodJoin(90);
                return 'COALESCE(pv.period_views, 0) DESC, c.views_count DESC, c.id ASC';

            case 'most_viewed_all':
                return 'c.views_count DESC, c.id ASC';

            case 'most_followed':
                return 'c.followers_count DESC, c.views_count DESC, c.id ASC';

            case 'latest_update':
            default:
                return '(ch.latest_chapter_at IS NOT NULL) DESC, ch.latest_chapter_at DESC, c.updated_at DESC, c.id DESC';
        }
    }

    private static function buildViewsPeriodJoin(int $days): string
    {
        $allowedDays = array(7, 30, 90);
        if (!in_array($days, $allowedDays, true)) {
            $days = 30;
        }

        return ' LEFT JOIN ('
            . ' SELECT comic_id, COUNT(*) AS period_views'
            . ' FROM comic_views_log'
            . ' WHERE viewed_at >= DATE_SUB(NOW(), INTERVAL ' . $days . ' DAY)'
            . ' GROUP BY comic_id'
            . ' ) pv ON pv.comic_id = c.id';
    }

    private static function hydrateComics(array $rows, bool $includeDetail): array
    {
        if (count($rows) === 0) {
            return array();
        }

        $comicIds = array();
        foreach ($rows as $row) {
            $comicIds[] = (int) $row['id'];
        }

        $latestChapters = self::fetchLatestChapters($comicIds);
        $genresMap = self::fetchPivotTaxonomy('comic_genres', 'genres', 'genre_id', $comicIds);
        $tagsMap = $includeDetail ? self::fetchPivotTaxonomy('comic_tags', 'tags', 'tag_id', $comicIds) : array();
        $formatsMap = $includeDetail ? self::fetchPivotTaxonomy('comic_formats', 'formats', 'format_id', $comicIds) : array();
        $trackersMap = $includeDetail ? self::fetchTrackers($comicIds) : array();

        $result = array();
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $ratingCount = (int) $row['rating_count'];
            $avgRating = (float) $row['avg_rating'];
            $externalScore = $row['external_score'] !== null ? (float) $row['external_score'] : null;
            $displayRating = $ratingCount > 0 ? $avgRating : ($externalScore !== null ? $externalScore : 0.0);

            $comic = array_merge($row, array(
                'id' => $id,
                'release_year' => $row['release_year'] !== null ? (int) $row['release_year'] : null,
                'views_count' => (int) $row['views_count'],
                'followers_count' => (int) $row['followers_count'],
                'shares_count' => (int) $row['shares_count'],
                'avg_rating' => $avgRating,
                'rating_count' => $ratingCount,
                'external_score' => $externalScore,
                'display_rating' => $displayRating,
                'is_featured_hero' => (int) $row['is_featured_hero'],
                'hero_order' => (int) $row['hero_order'],
                'chapter_count' => isset($row['chapter_count']) ? (int) $row['chapter_count'] : 0,
                'latest_chapter' => isset($latestChapters[$id]) ? $latestChapters[$id] : null,
                'genres' => isset($genresMap[$id]) ? $genresMap[$id] : array(),
            ));

            if (array_key_exists('views_30d', $row)) {
                $comic['views_30d'] = (int) $row['views_30d'];
            }
            if (array_key_exists('views_14d', $row)) {
                $comic['views_14d'] = (int) $row['views_14d'];
            }
            if (array_key_exists('similarity_score', $row)) {
                $comic['similarity_score'] = (int) $row['similarity_score'];
            }

            $comic['rank_score'] = self::computeRankScore($comic);

            if ($includeDetail) {
                $comic['tags'] = isset($tagsMap[$id]) ? $tagsMap[$id] : array();
                $comic['formats'] = isset($formatsMap[$id]) ? $formatsMap[$id] : array();
                $comic['trackers'] = isset($trackersMap[$id]) ? $trackersMap[$id] : array();
                $comic['rank'] = self::computeComicRank($id);
            }

            $result[] = $comic;
        }

        return $result;
    }

    private static function fetchLatestChapters(array $comicIds): array
    {
        if (count($comicIds) === 0) {
            return array();
        }

        $params = array();
        $ph = self::buildIntPlaceholders('lc', $comicIds, $params);
        $sql = 'SELECT ch.id, ch.comic_id, ch.chapter_number, ch.title, ch.views_count, ch.published_at'
            . ' FROM chapters ch'
            . ' INNER JOIN ('
            . '     SELECT comic_id, MAX(published_at) AS max_pub'
            . '     FROM chapters'
            . '     WHERE comic_id IN (' . $ph . ')'
            . '     GROUP BY comic_id'
            . ' ) lm ON lm.comic_id = ch.comic_id AND lm.max_pub = ch.published_at'
            . ' ORDER BY ch.comic_id ASC, ch.id ASC';

        $stmt = db()->prepare($sql);
        self::bindParams($stmt, $params);
        $stmt->execute();

        $latest = array();
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $comicId = (int) $row['comic_id'];
            $chapter = array(
                'id' => (int) $row['id'],
                'comic_id' => $comicId,
                'chapter_number' => (float) $row['chapter_number'],
                'title' => (string) $row['title'],
                'views_count' => (int) $row['views_count'],
                'published_at' => (string) $row['published_at'],
            );

            if (!isset($latest[$comicId])) {
                $latest[$comicId] = $chapter;
                continue;
            }

            $cmp = compare_chapter_numbers($chapter['chapter_number'], $latest[$comicId]['chapter_number']);
            if ($cmp > 0 || ($cmp === 0 && $chapter['id'] > $latest[$comicId]['id'])) {
                $latest[$comicId] = $chapter;
            }
        }

        return $latest;
    }

    private static function fetchPivotTaxonomy(
        string $pivotTable,
        string $taxonomyTable,
        string $fkColumn,
        array $comicIds
    ): array {
        if (count($comicIds) === 0) {
            return array();
        }

        $allowedPivots = array(
            'comic_genres' => array('table' => 'genres', 'fk' => 'genre_id'),
            'comic_tags' => array('table' => 'tags', 'fk' => 'tag_id'),
            'comic_formats' => array('table' => 'formats', 'fk' => 'format_id'),
        );
        if (
            !isset($allowedPivots[$pivotTable])
            || $allowedPivots[$pivotTable]['table'] !== $taxonomyTable
            || $allowedPivots[$pivotTable]['fk'] !== $fkColumn
        ) {
            return array();
        }

        $params = array();
        $ph = self::buildIntPlaceholders('pt', $comicIds, $params);
        $sql = 'SELECT p.comic_id, t.id, t.name, t.slug'
            . ' FROM ' . $pivotTable . ' p'
            . ' INNER JOIN ' . $taxonomyTable . ' t ON t.id = p.' . $fkColumn
            . ' WHERE p.comic_id IN (' . $ph . ')'
            . ' ORDER BY p.comic_id ASC, t.name ASC';

        $stmt = db()->prepare($sql);
        self::bindParams($stmt, $params);
        $stmt->execute();

        $map = array();
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $comicId = (int) $row['comic_id'];
            $map[$comicId][] = array(
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'slug' => (string) $row['slug'],
            );
        }

        return $map;
    }

    private static function fetchTrackers(array $comicIds): array
    {
        if (count($comicIds) === 0) {
            return array();
        }

        $params = array();
        $ph = self::buildIntPlaceholders('tr', $comicIds, $params);
        $sql = 'SELECT id, comic_id, provider, external_id, external_url, external_score'
            . ' FROM comic_trackers'
            . ' WHERE comic_id IN (' . $ph . ')'
            . ' ORDER BY provider ASC';

        $stmt = db()->prepare($sql);
        self::bindParams($stmt, $params);
        $stmt->execute();

        $map = array();
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $comicId = (int) $row['comic_id'];
            $map[$comicId][] = array(
                'id' => (int) $row['id'],
                'comic_id' => $comicId,
                'provider' => (string) $row['provider'],
                'external_id' => (string) $row['external_id'],
                'external_url' => (string) $row['external_url'],
                'external_score' => $row['external_score'] !== null ? (float) $row['external_score'] : null,
            );
        }

        return $map;
    }

    private static function computeComicRank(int $comicId): int
    {
        $sql = 'SELECT 1 + COUNT(*)'
            . ' FROM comics c2'
            . ' INNER JOIN comics c1 ON c1.id = :id'
            . ' WHERE (c2.avg_rating * 10 + LOG10(c2.views_count + 1) * 5 + c2.followers_count * 0.2)'
            . ' > (c1.avg_rating * 10 + LOG10(c1.views_count + 1) * 5 + c1.followers_count * 0.2)';

        $stmt = db()->prepare($sql);
        $stmt->bindValue(':id', $comicId, PDO::PARAM_INT);
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }

    private static function castCatalogRows(array $rows): array
    {
        $out = array();
        foreach ($rows as $row) {
            $out[] = array(
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'slug' => (string) $row['slug'],
                'comic_count' => (int) $row['comic_count'],
            );
        }

        return $out;
    }

    private static function buildPageResult(array $items, int $total, int $page, int $perPage): array
    {
        return array(
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $total > 0 ? (int) ceil($total / $perPage) : 0,
        );
    }

    private static function normalizeList($raw): array
    {
        if (is_string($raw) || is_int($raw)) {
            $trimmed = trim((string) $raw);
            return $trimmed !== '' ? array($trimmed) : array();
        }
        if (!is_array($raw)) {
            return array();
        }

        $out = array();
        foreach ($raw as $item) {
            if (!is_string($item) && !is_int($item)) {
                continue;
            }
            $trimmed = trim((string) $item);
            if ($trimmed !== '') {
                $out[] = $trimmed;
            }
        }

        return $out;
    }

    private static function filterWhitelist(array $values, array $allowed): array
    {
        $result = array();
        $seen = array();
        foreach ($values as $value) {
            $lower = strtolower((string) $value);
            if (in_array($lower, $allowed, true) && !isset($seen[$lower])) {
                $seen[$lower] = true;
                $result[] = $lower;
            }
        }

        return $result;
    }

    private static function parseNullableInt($raw): ?int
    {
        if ($raw === null || $raw === '' || is_bool($raw) || is_array($raw)) {
            return null;
        }
        $validated = filter_var($raw, FILTER_VALIDATE_INT);

        return $validated !== false ? (int) $validated : null;
    }

    private static function escapeLike(string $value): string
    {
        return str_replace(array('!', '%', '_'), array('!!', '!%', '!_'), $value);
    }

    private static function buildIntPlaceholders(string $prefix, array $values, array &$params): string
    {
        $placeholders = array();
        $i = 0;
        foreach ($values as $value) {
            $key = ':' . $prefix . '_' . $i;
            $placeholders[] = $key;
            $params[$key] = (int) $value;
            $i++;
        }

        return implode(', ', $placeholders);
    }

    private static function buildStringPlaceholders(string $prefix, array $values, array &$params): string
    {
        $placeholders = array();
        $i = 0;
        foreach ($values as $value) {
            $key = ':' . $prefix . '_' . $i;
            $placeholders[] = $key;
            $params[$key] = (string) $value;
            $i++;
        }

        return implode(', ', $placeholders);
    }

    private static function bindParams(PDOStatement $stmt, array $params): void
    {
        foreach ($params as $key => $value) {
            if ($value === null) {
                $stmt->bindValue($key, null, PDO::PARAM_NULL);
            } elseif (is_int($value)) {
                $stmt->bindValue($key, $value, PDO::PARAM_INT);
            } else {
                $stmt->bindValue($key, (string) $value, PDO::PARAM_STR);
            }
        }
    }
}
