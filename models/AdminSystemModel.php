<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/helpers.php';

class AdminSystemModel
{
    private const ALLOWED_TYPES = array('manga', 'manhwa', 'manhua', 'other');
    private const ALLOWED_STATUSES = array('releasing', 'finished', 'hiatus', 'discontinued', 'not_yet_released');
    private const ALLOWED_RATINGS = array('safe', 'suggestive', 'erotica');
    private const ALLOWED_DEMOGRAPHICS = array('shounen', 'seinen', 'shoujo', 'josei', 'none');
    private const ALLOWED_TRACKER_PROVIDERS = array('anilist', 'mal', 'mangaupdates', 'mangadex', 'other');
    private const ALLOWED_REPORT_STATUSES = array('open', 'resolved', 'dismissed');
    private const ALLOWED_CONTACT_STATUSES = array('unread', 'read', 'replied');
    private const ALLOWED_USER_ROLES = array('user', 'admin', 'super_admin');
    private const ALLOWED_USER_STATUSES = array('active', 'banned');

    public static function getDashboardMetrics(): array
    {
        $pdo = db();
        return array(
            'total_comics' => (int) $pdo->query('SELECT COUNT(*) FROM comics')->fetchColumn(),
            'total_chapters' => (int) $pdo->query('SELECT COUNT(*) FROM chapters')->fetchColumn(),
            'total_users' => (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'user'")->fetchColumn(),
            'total_views' => (int) $pdo->query('SELECT COALESCE(SUM(views_count), 0) FROM comics')->fetchColumn(),
            'open_reports' => (int) $pdo->query("SELECT COUNT(*) FROM reports WHERE status = 'open'")->fetchColumn(),
            'unread_contacts' => (int) $pdo->query("SELECT COUNT(*) FROM contact_messages WHERE status = 'unread'")->fetchColumn(),
        );
    }

    public static function listComicsForAdmin(string $search = '', int $page = 1, int $perPage = 20): array
    {
        $safePage = max(1, $page);
        $safePerPage = max(1, min(100, $perPage));
        $offset = ($safePage - 1) * $safePerPage;
        $pdo = db();

        $where = '';
        $params = array();
        $q = trim($search);
        if ($q !== '') {
            $pattern = '%' . addcslashes($q, '\\%_') . '%';
            $where = ' WHERE c.title LIKE :q1 OR c.slug LIKE :q2 OR c.author LIKE :q3';
            $params[':q1'] = $pattern;
            $params[':q2'] = $pattern;
            $params[':q3'] = $pattern;
        }

        $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM comics c' . $where);
        foreach ($params as $k => $v) {
            $cntStmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $cntStmt->execute();
        $total = (int) $cntStmt->fetchColumn();

        if ($total === 0) {
            return array('items' => array(), 'total' => 0, 'page' => $safePage, 'per_page' => $safePerPage, 'total_pages' => 0);
        }

        $sql = 'SELECT c.id, c.slug, c.title, c.cover_path, c.type, c.status, c.content_rating,'
            . ' c.views_count, c.avg_rating, c.is_featured_hero, c.hero_order, c.updated_at,'
            . ' COALESCE(ch.chapter_count, 0) AS chapter_count,'
            . ' COALESCE(tr.tracker_count, 0) AS tracker_count'
            . ' FROM comics c'
            . ' LEFT JOIN (SELECT comic_id, COUNT(*) AS chapter_count FROM chapters GROUP BY comic_id) ch ON ch.comic_id = c.id'
            . ' LEFT JOIN (SELECT comic_id, COUNT(*) AS tracker_count FROM comic_trackers GROUP BY comic_id) tr ON tr.comic_id = c.id'
            . $where
            . ' ORDER BY c.updated_at DESC, c.id DESC'
            . ' LIMIT :lim OFFSET :off';

        $stmt = $pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmt->bindValue(':lim', $safePerPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return array(
            'items' => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'total' => $total,
            'page' => $safePage,
            'per_page' => $safePerPage,
            'total_pages' => (int) ceil($total / $safePerPage),
        );
    }

    public static function saveComic(array $data, int $adminId, ?int $comicId = null): int
    {
        $title = self::limitText((string) ($data['title'] ?? ''), 255);
        if ($title === '') {
            throw new InvalidArgumentException('Judul komik tidak boleh kosong.');
        }

        $type = strtolower(trim((string) ($data['type'] ?? 'manga')));
        if (!in_array($type, self::ALLOWED_TYPES, true)) {
            $type = 'manga';
        }
        $status = strtolower(trim((string) ($data['status'] ?? 'releasing')));
        if (!in_array($status, self::ALLOWED_STATUSES, true)) {
            $status = 'releasing';
        }
        $rating = strtolower(trim((string) ($data['content_rating'] ?? 'safe')));
        if (!in_array($rating, self::ALLOWED_RATINGS, true)) {
            $rating = 'safe';
        }
        $demo = strtolower(trim((string) ($data['demographic'] ?? 'none')));
        if (!in_array($demo, self::ALLOWED_DEMOGRAPHICS, true)) {
            $demo = 'none';
        }

        $releaseYear = null;
        if (isset($data['release_year']) && $data['release_year'] !== '' && $data['release_year'] !== null) {
            $yr = (int) $data['release_year'];
            if ($yr >= 1900 && $yr <= 2100) {
                $releaseYear = $yr;
            }
        }

        $externalScore = null;
        if (isset($data['external_score']) && $data['external_score'] !== '' && $data['external_score'] !== null) {
            $externalScore = round(max(0.0, min(10.0, (float) $data['external_score'])), 2);
        }

        $altTitles = trim((string) ($data['alt_titles'] ?? ''));
        $synopsis = trim((string) ($data['synopsis'] ?? ''));
        $coverPath = self::sanitizeSettingUrl((string) ($data['cover_path'] ?? ''), 512);
        $author = self::limitText((string) ($data['author'] ?? ''), 255);
        $artist = self::limitText((string) ($data['artist'] ?? ''), 255);
        $isHero = !empty($data['is_featured_hero']) ? 1 : 0;
        $heroOrder = isset($data['hero_order']) ? max(0, (int) $data['hero_order']) : 0;

        $pdo = db();
        $startedTx = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTx = true;
        }

        try {
            $targetId = ($comicId !== null && $comicId > 0) ? $comicId : 0;
            $rawSlug = isset($data['slug']) && trim((string) $data['slug']) !== ''
                ? (string) $data['slug']
                : $title;
            $slug = self::generateUniqueComicSlug($pdo, $rawSlug, $targetId);

            if ($targetId > 0) {
                $chk = $pdo->prepare('SELECT id FROM comics WHERE id = :id LIMIT 1');
                $chk->bindValue(':id', $targetId, PDO::PARAM_INT);
                $chk->execute();
                if ($chk->fetchColumn() === false) {
                    throw new RuntimeException('Komik tidak ditemukan.');
                }

                $upd = $pdo->prepare(
                    'UPDATE comics
                     SET slug = :slug, title = :title, alt_titles = :alt, synopsis = :syn,
                         cover_path = :cover, type = :type, status = :status,
                         content_rating = :cr, demographic = :demo, release_year = :yr,
                         author = :author, artist = :artist, external_score = :ext_score,
                         updated_at = NOW()
                     WHERE id = :id'
                );
                $upd->bindValue(':slug', $slug, PDO::PARAM_STR);
                $upd->bindValue(':title', $title, PDO::PARAM_STR);
                $upd->bindValue(':alt', $altTitles, PDO::PARAM_STR);
                $upd->bindValue(':syn', $synopsis, PDO::PARAM_STR);
                $upd->bindValue(':cover', $coverPath, PDO::PARAM_STR);
                $upd->bindValue(':type', $type, PDO::PARAM_STR);
                $upd->bindValue(':status', $status, PDO::PARAM_STR);
                $upd->bindValue(':cr', $rating, PDO::PARAM_STR);
                $upd->bindValue(':demo', $demo, PDO::PARAM_STR);
                if ($releaseYear === null) {
                    $upd->bindValue(':yr', null, PDO::PARAM_NULL);
                } else {
                    $upd->bindValue(':yr', $releaseYear, PDO::PARAM_INT);
                }
                $upd->bindValue(':author', $author, PDO::PARAM_STR);
                $upd->bindValue(':artist', $artist, PDO::PARAM_STR);
                if ($externalScore === null) {
                    $upd->bindValue(':ext_score', null, PDO::PARAM_NULL);
                } else {
                    $upd->bindValue(':ext_score', number_format($externalScore, 2, '.', ''), PDO::PARAM_STR);
                }
                $upd->bindValue(':id', $targetId, PDO::PARAM_INT);
                $upd->execute();
                $savedId = $targetId;
            } else {
                $ins = $pdo->prepare(
                    'INSERT INTO comics (
                        slug, title, alt_titles, synopsis, cover_path, type, status,
                        content_rating, demographic, release_year, author, artist,
                        external_score, is_featured_hero, hero_order, created_by
                    ) VALUES (
                        :slug, :title, :alt, :syn, :cover, :type, :status,
                        :cr, :demo, :yr, :author, :artist,
                        :ext_score, :hero, :hero_order, :created_by
                    )'
                );
                $ins->bindValue(':slug', $slug, PDO::PARAM_STR);
                $ins->bindValue(':title', $title, PDO::PARAM_STR);
                $ins->bindValue(':alt', $altTitles, PDO::PARAM_STR);
                $ins->bindValue(':syn', $synopsis, PDO::PARAM_STR);
                $ins->bindValue(':cover', $coverPath, PDO::PARAM_STR);
                $ins->bindValue(':type', $type, PDO::PARAM_STR);
                $ins->bindValue(':status', $status, PDO::PARAM_STR);
                $ins->bindValue(':cr', $rating, PDO::PARAM_STR);
                $ins->bindValue(':demo', $demo, PDO::PARAM_STR);
                if ($releaseYear === null) {
                    $ins->bindValue(':yr', null, PDO::PARAM_NULL);
                } else {
                    $ins->bindValue(':yr', $releaseYear, PDO::PARAM_INT);
                }
                $ins->bindValue(':author', $author, PDO::PARAM_STR);
                $ins->bindValue(':artist', $artist, PDO::PARAM_STR);
                if ($externalScore === null) {
                    $ins->bindValue(':ext_score', null, PDO::PARAM_NULL);
                } else {
                    $ins->bindValue(':ext_score', number_format($externalScore, 2, '.', ''), PDO::PARAM_STR);
                }
                $ins->bindValue(':hero', $isHero, PDO::PARAM_INT);
                $ins->bindValue(':hero_order', $heroOrder, PDO::PARAM_INT);
                if ($adminId > 0) {
                    $ins->bindValue(':created_by', $adminId, PDO::PARAM_INT);
                } else {
                    $ins->bindValue(':created_by', null, PDO::PARAM_NULL);
                }
                $ins->execute();
                $savedId = (int) $pdo->lastInsertId();
            }

            if (array_key_exists('genre_ids', $data) && is_array($data['genre_ids'])) {
                self::syncPivotIds($pdo, 'comic_genres', 'genres', 'genre_id', $savedId, $data['genre_ids']);
            }
            if (array_key_exists('format_ids', $data) && is_array($data['format_ids'])) {
                self::syncPivotIds($pdo, 'comic_formats', 'formats', 'format_id', $savedId, $data['format_ids']);
            }
            if (array_key_exists('tag_ids', $data) && is_array($data['tag_ids'])) {
                self::syncPivotIds($pdo, 'comic_tags', 'tags', 'tag_id', $savedId, $data['tag_ids']);
            } elseif (array_key_exists('tags_text', $data) && is_string($data['tags_text'])) {
                $tagIds = self::resolveOrCreateTags($pdo, $data['tags_text']);
                self::syncPivotIds($pdo, 'comic_tags', 'tags', 'tag_id', $savedId, $tagIds);
            }
            if (array_key_exists('trackers', $data) && is_array($data['trackers'])) {
                $managedProviders = (array_key_exists('managed_tracker_providers', $data) && is_array($data['managed_tracker_providers']))
                    ? $data['managed_tracker_providers']
                    : null;
                self::syncTrackers($pdo, $savedId, $data['trackers'], $managedProviders);
            }

            if ($startedTx) {
                $pdo->commit();
            }

            return $savedId;
        } catch (Throwable $e) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function deleteComic(int $comicId): bool
    {
        if ($comicId <= 0) {
            return false;
        }

        $pdo = db();
        $stmt = $pdo->prepare('SELECT cover_path FROM comics WHERE id = :id LIMIT 1');
        $stmt->bindValue(':id', $comicId, PDO::PARAM_INT);
        $stmt->execute();
        $coverPath = $stmt->fetchColumn();
        if ($coverPath === false) {
            return false;
        }

        $del = $pdo->prepare('DELETE FROM comics WHERE id = :id');
        $del->bindValue(':id', $comicId, PDO::PARAM_INT);
        $del->execute();
        if ($del->rowCount() <= 0) {
            return false;
        }

        self::cleanupLocalCover((string) $coverPath);
        self::cleanupComicUploadDir($comicId);

        return true;
    }

    public static function listReports(string $status = 'all'): array
    {
        $clean = strtolower(trim($status));
        $sql = 'SELECT r.id, r.user_id, r.comic_id, r.chapter_id, r.reason, r.details, r.status, r.handled_by, r.created_at,'
            . ' u.username AS reporter_username, u.display_name AS reporter_name,'
            . ' h.username AS handler_username,'
            . ' c.title AS comic_title, c.slug AS comic_slug,'
            . ' ch.chapter_number'
            . ' FROM reports r'
            . ' INNER JOIN users u ON u.id = r.user_id'
            . ' INNER JOIN comics c ON c.id = r.comic_id'
            . ' LEFT JOIN chapters ch ON ch.id = r.chapter_id'
            . ' LEFT JOIN users h ON h.id = r.handled_by';

        $hasFilter = in_array($clean, self::ALLOWED_REPORT_STATUSES, true);
        if ($hasFilter) {
            $sql .= ' WHERE r.status = :status';
        }
        $sql .= ' ORDER BY r.created_at DESC, r.id DESC LIMIT 200';

        $stmt = db()->prepare($sql);
        if ($hasFilter) {
            $stmt->bindValue(':status', $clean, PDO::PARAM_STR);
        }
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function updateReportStatus(int $reportId, string $status, int $adminId): bool
    {
        $clean = strtolower(trim($status));
        if ($reportId <= 0 || !in_array($clean, self::ALLOWED_REPORT_STATUSES, true)) {
            return false;
        }

        $stmt = db()->prepare('UPDATE reports SET status = :status, handled_by = :admin_id WHERE id = :id');
        $stmt->bindValue(':status', $clean, PDO::PARAM_STR);
        if ($adminId > 0) {
            $stmt->bindValue(':admin_id', $adminId, PDO::PARAM_INT);
        } else {
            $stmt->bindValue(':admin_id', null, PDO::PARAM_NULL);
        }
        $stmt->bindValue(':id', $reportId, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->rowCount() > 0;
    }

    public static function listContactMessages(string $status = 'all'): array
    {
        $clean = strtolower(trim($status));
        $sql = 'SELECT id, email, subject, message, status, created_at FROM contact_messages';
        $hasFilter = in_array($clean, self::ALLOWED_CONTACT_STATUSES, true);
        if ($hasFilter) {
            $sql .= ' WHERE status = :status';
        }
        $sql .= ' ORDER BY created_at DESC, id DESC LIMIT 200';

        $stmt = db()->prepare($sql);
        if ($hasFilter) {
            $stmt->bindValue(':status', $clean, PDO::PARAM_STR);
        }
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function updateContactStatus(int $msgId, string $status): bool
    {
        $clean = strtolower(trim($status));
        if ($msgId <= 0 || !in_array($clean, self::ALLOWED_CONTACT_STATUSES, true)) {
            return false;
        }

        $stmt = db()->prepare('UPDATE contact_messages SET status = :status WHERE id = :id');
        $stmt->bindValue(':status', $clean, PDO::PARAM_STR);
        $stmt->bindValue(':id', $msgId, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->rowCount() > 0;
    }

    public static function listCommunityPostsForAdmin(string $category = 'all', string $search = ''): array
    {
        $where = array();
        $params = array();
        $cleanCat = strtolower(trim($category));
        if ($cleanCat !== '' && $cleanCat !== 'all') {
            $where[] = 'p.category = :cat';
            $params[':cat'] = $cleanCat;
        }
        $q = trim($search);
        if ($q !== '') {
            $pat = '%' . addcslashes($q, '\\%_') . '%';
            $where[] = '(p.title LIKE :q1 OR p.body LIKE :q2 OR u.username LIKE :q3)';
            $params[':q1'] = $pat;
            $params[':q2'] = $pat;
            $params[':q3'] = $pat;
        }

        $sql = 'SELECT p.id, p.user_id, p.category, p.title, p.body, p.is_pinned, p.is_locked,'
            . ' p.upvotes_count, p.comments_count, p.created_at, p.updated_at,'
            . ' u.username AS author_username, u.display_name AS author_name, u.role AS author_role'
            . ' FROM community_posts p'
            . ' INNER JOIN users u ON u.id = p.user_id'
            . (count($where) > 0 ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY p.is_pinned DESC, p.created_at DESC, p.id DESC LIMIT 200';

        $stmt = db()->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function listCommentsForAdmin(string $search = '', int $limit = 100): array
    {
        $safeLimit = max(1, min(200, $limit));
        $params = array();
        $where = '';
        $q = trim($search);
        if ($q !== '') {
            $pat = '%' . addcslashes($q, '\\%_') . '%';
            $where = ' WHERE cm.body LIKE :q1 OR u.username LIKE :q2';
            $params[':q1'] = $pat;
            $params[':q2'] = $pat;
        }

        $sql = 'SELECT cm.id, cm.user_id, cm.target_type, cm.target_id, cm.body, cm.has_spoiler, cm.created_at,'
            . ' u.username, u.display_name'
            . ' FROM comments cm'
            . ' INNER JOIN users u ON u.id = cm.user_id'
            . $where
            . ' ORDER BY cm.created_at DESC, cm.id DESC LIMIT :lim';

        $stmt = db()->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmt->bindValue(':lim', $safeLimit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function moderateCommunityPost(int $postId, string $action, array $actorAdmin): bool
    {
        self::assertAnyAdmin($actorAdmin);
        if ($postId <= 0) {
            return false;
        }

        $cleanAction = strtolower(trim($action));
        if (!in_array($cleanAction, array('lock', 'unlock', 'delete'), true)) {
            throw new InvalidArgumentException('Aksi moderasi postingan tidak valid.');
        }

        $pdo = db();
        $stmt = $pdo->prepare('SELECT id, category FROM community_posts WHERE id = :id LIMIT 1');
        $stmt->bindValue(':id', $postId, PDO::PARAM_INT);
        $stmt->execute();
        $post = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($post === false) {
            return false;
        }

        if ((string) $post['category'] === 'announcement' && (string) ($actorAdmin['role'] ?? '') !== 'super_admin') {
            throw new RuntimeException('Hanya Super Admin yang dapat memoderasi pengumuman.', 403);
        }

        if ($cleanAction === 'lock') {
            $upd = $pdo->prepare('UPDATE community_posts SET is_locked = 1 WHERE id = :id');
            $upd->bindValue(':id', $postId, PDO::PARAM_INT);
            $upd->execute();
            return true;
        }

        if ($cleanAction === 'unlock') {
            $upd = $pdo->prepare('UPDATE community_posts SET is_locked = 0 WHERE id = :id');
            $upd->bindValue(':id', $postId, PDO::PARAM_INT);
            $upd->execute();
            return true;
        }

        $startedTx = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTx = true;
        }
        try {
            $delComments = $pdo->prepare("DELETE FROM comments WHERE target_type = 'post' AND target_id = :pid");
            $delComments->bindValue(':pid', $postId, PDO::PARAM_INT);
            $delComments->execute();

            $delPost = $pdo->prepare('DELETE FROM community_posts WHERE id = :id');
            $delPost->bindValue(':id', $postId, PDO::PARAM_INT);
            $delPost->execute();

            if ($startedTx) {
                $pdo->commit();
            }
            return $delPost->rowCount() > 0;
        } catch (Throwable $e) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function editCommunityPost(int $postId, string $title, string $body, array $actorAdmin): bool
    {
        self::assertAnyAdmin($actorAdmin);
        if ($postId <= 0) {
            return false;
        }

        $cleanTitle = self::limitText($title, 255);
        $cleanBody = trim($body);
        if ($cleanTitle === '' || $cleanBody === '') {
            throw new InvalidArgumentException('Judul dan isi postingan wajib diisi.');
        }

        $pdo = db();
        $stmt = $pdo->prepare('SELECT id, category FROM community_posts WHERE id = :id LIMIT 1');
        $stmt->bindValue(':id', $postId, PDO::PARAM_INT);
        $stmt->execute();
        $post = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($post === false) {
            return false;
        }

        if ((string) $post['category'] === 'announcement' && (string) ($actorAdmin['role'] ?? '') !== 'super_admin') {
            throw new RuntimeException('Hanya Super Admin yang dapat mengedit pengumuman.', 403);
        }

        $upd = $pdo->prepare('UPDATE community_posts SET title = :title, body = :body, updated_at = NOW() WHERE id = :id');
        $upd->bindValue(':title', $cleanTitle, PDO::PARAM_STR);
        $upd->bindValue(':body', $cleanBody, PDO::PARAM_STR);
        $upd->bindValue(':id', $postId, PDO::PARAM_INT);
        $upd->execute();

        return true;
    }

    public static function deleteComment(int $commentId): bool
    {
        if ($commentId <= 0) {
            return false;
        }

        $pdo = db();
        $startedTx = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTx = true;
        }

        try {
            $stmt = $pdo->prepare('SELECT id, target_type, target_id FROM comments WHERE id = :id LIMIT 1');
            $stmt->bindValue(':id', $commentId, PDO::PARAM_INT);
            $stmt->execute();
            $comment = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($comment === false) {
                if ($startedTx) {
                    $pdo->rollBack();
                }
                return false;
            }

            $del = $pdo->prepare('DELETE FROM comments WHERE id = :id');
            $del->bindValue(':id', $commentId, PDO::PARAM_INT);
            $del->execute();

            if ((string) $comment['target_type'] === 'post') {
                $postId = (int) $comment['target_id'];
                $cnt = $pdo->prepare("SELECT COUNT(*) FROM comments WHERE target_type = 'post' AND target_id = :pid");
                $cnt->bindValue(':pid', $postId, PDO::PARAM_INT);
                $cnt->execute();
                $newCount = (int) $cnt->fetchColumn();

                $upd = $pdo->prepare('UPDATE community_posts SET comments_count = :cnt WHERE id = :pid');
                $upd->bindValue(':cnt', $newCount, PDO::PARAM_INT);
                $upd->bindValue(':pid', $postId, PDO::PARAM_INT);
                $upd->execute();
            }

            if ($startedTx) {
                $pdo->commit();
            }

            return $del->rowCount() > 0;
        } catch (Throwable $e) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function saveAnnouncement(
        array $actorAdmin,
        string $title,
        string $body,
        bool $isPinned = true,
        ?int $postId = null
    ): int {
        $actorId = self::assertSuperAdmin($actorAdmin);
        $cleanTitle = self::limitText($title, 255);
        $cleanBody = trim($body);
        if ($cleanTitle === '' || $cleanBody === '') {
            throw new InvalidArgumentException('Judul dan isi pengumuman tidak boleh kosong.');
        }

        $pdo = db();
        if ($postId !== null && $postId > 0) {
            $chk = $pdo->prepare('SELECT category FROM community_posts WHERE id = :id LIMIT 1');
            $chk->bindValue(':id', $postId, PDO::PARAM_INT);
            $chk->execute();
            $cat = $chk->fetchColumn();
            if ($cat === false || (string) $cat !== 'announcement') {
                throw new RuntimeException('Pengumuman tidak ditemukan.');
            }

            $upd = $pdo->prepare(
                'UPDATE community_posts
                 SET title = :title, body = :body, is_pinned = :pinned, updated_at = NOW()
                 WHERE id = :id'
            );
            $upd->bindValue(':title', $cleanTitle, PDO::PARAM_STR);
            $upd->bindValue(':body', $cleanBody, PDO::PARAM_STR);
            $upd->bindValue(':pinned', $isPinned ? 1 : 0, PDO::PARAM_INT);
            $upd->bindValue(':id', $postId, PDO::PARAM_INT);
            $upd->execute();

            return $postId;
        }

        $ins = $pdo->prepare(
            "INSERT INTO community_posts (user_id, comic_id, category, title, body, is_pinned, is_locked, upvotes_count, comments_count)
             VALUES (:uid, NULL, 'announcement', :title, :body, :pinned, 0, 0, 0)"
        );
        $ins->bindValue(':uid', $actorId, PDO::PARAM_INT);
        $ins->bindValue(':title', $cleanTitle, PDO::PARAM_STR);
        $ins->bindValue(':body', $cleanBody, PDO::PARAM_STR);
        $ins->bindValue(':pinned', $isPinned ? 1 : 0, PDO::PARAM_INT);
        $ins->execute();

        return (int) $pdo->lastInsertId();
    }

    public static function saveEmergencyStrip(
        array $actorAdmin,
        bool $enabled,
        string $text,
        string $linkUrl = ''
    ): void {
        self::assertSuperAdmin($actorAdmin);
        $pdo = db();
        self::upsertSetting($pdo, 'emergency_strip_enabled', $enabled ? '1' : '0');
        self::upsertSetting($pdo, 'emergency_strip_text', self::limitText($text, 255));
        self::upsertSetting($pdo, 'emergency_strip_link', self::sanitizeSettingUrl($linkUrl, 512));
        get_all_settings(true);
    }

    public static function saveHeroSpotlight(array $actorAdmin, array $orderedComicIds): void
    {
        self::assertSuperAdmin($actorAdmin);

        $uniqueIds = array();
        foreach ($orderedComicIds as $rawId) {
            $id = (int) $rawId;
            if ($id > 0 && !in_array($id, $uniqueIds, true)) {
                $uniqueIds[] = $id;
            }
            if (count($uniqueIds) >= 10) {
                break;
            }
        }

        $pdo = db();
        $startedTx = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTx = true;
        }

        try {
            $pdo->exec('UPDATE comics SET is_featured_hero = 0, hero_order = 0');
            if (count($uniqueIds) > 0) {
                $upd = $pdo->prepare('UPDATE comics SET is_featured_hero = 1, hero_order = :ord WHERE id = :id');
                foreach ($uniqueIds as $idx => $cid) {
                    $upd->bindValue(':ord', $idx + 1, PDO::PARAM_INT);
                    $upd->bindValue(':id', $cid, PDO::PARAM_INT);
                    $upd->execute();
                }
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

    public static function saveAdsConfig(array $actorAdmin, array $adsConfig): void
    {
        self::assertSuperAdmin($actorAdmin);
        $pdo = db();

        $boolKeys = array('ad_top_enabled', 'ad_bottom_enabled', 'poptab_enabled');
        foreach ($boolKeys as $key) {
            if (array_key_exists($key, $adsConfig)) {
                self::upsertSetting($pdo, $key, !empty($adsConfig[$key]) ? '1' : '0');
            }
        }

        $urlKeys = array('ad_top_image', 'ad_top_url', 'ad_bottom_image', 'ad_bottom_url', 'poptab_url');
        foreach ($urlKeys as $key) {
            if (array_key_exists($key, $adsConfig)) {
                self::upsertSetting($pdo, $key, self::sanitizeSettingUrl((string) $adsConfig[$key], 512));
            }
        }

        $textKeys = array('ad_top_alt', 'ad_bottom_alt');
        foreach ($textKeys as $key) {
            if (array_key_exists($key, $adsConfig)) {
                self::upsertSetting($pdo, $key, self::limitText((string) $adsConfig[$key], 180));
            }
        }

        $cooldown = array_key_exists('poptab_cooldown_min', $adsConfig)
            ? (int) $adsConfig['poptab_cooldown_min']
            : (int) get_setting('poptab_cooldown_min', '4');
        $clampedCooldown = max(3, min(5, $cooldown));
        self::upsertSetting($pdo, 'poptab_cooldown_min', (string) $clampedCooldown);

        get_all_settings(true);
    }

    public static function saveMaintenanceConfig(
        array $actorAdmin,
        bool $enabled,
        string $message,
        string $eta,
        array $socialLinks
    ): void {
        self::assertSuperAdmin($actorAdmin);
        $pdo = db();

        self::upsertSetting($pdo, 'maintenance_mode', $enabled ? '1' : '0');
        self::upsertSetting($pdo, 'maintenance_message', self::limitText($message, 500));
        self::upsertSetting($pdo, 'maintenance_eta', self::limitText($eta, 120));

        $socialMap = array(
            'social_telegram' => array('social_telegram', 'telegram'),
            'social_discord' => array('social_discord', 'discord'),
            'social_instagram' => array('social_instagram', 'instagram'),
        );
        foreach ($socialMap as $settingKey => $inputKeys) {
            foreach ($inputKeys as $ik) {
                if (array_key_exists($ik, $socialLinks)) {
                    self::upsertSetting($pdo, $settingKey, self::sanitizeSettingUrl((string) $socialLinks[$ik], 255));
                    break;
                }
            }
        }

        get_all_settings(true);
    }

    public static function saveApiSettings(array $actorAdmin, array $apiSettings): void
    {
        self::assertSuperAdmin($actorAdmin);
        $pdo = db();

        $toggles = array(
            'tracker_anilist_enabled',
            'tracker_mal_enabled',
            'tracker_mangaupdates_enabled',
        );
        foreach ($toggles as $key) {
            if (array_key_exists($key, $apiSettings)) {
                self::upsertSetting($pdo, $key, !empty($apiSettings[$key]) ? '1' : '0');
            }
        }

        if (array_key_exists('tracker_cache_ttl_min', $apiSettings)) {
            $ttl = max(1, min(1440, (int) $apiSettings['tracker_cache_ttl_min']));
            self::upsertSetting($pdo, 'tracker_cache_ttl_min', (string) $ttl);
        }

        if (array_key_exists('site_name', $apiSettings)) {
            $siteName = self::limitText((string) $apiSettings['site_name'], 80);
            if ($siteName !== '') {
                self::upsertSetting($pdo, 'site_name', $siteName);
            }
        }
        if (array_key_exists('site_tagline', $apiSettings)) {
            self::upsertSetting($pdo, 'site_tagline', self::limitText((string) $apiSettings['site_tagline'], 160));
        }

        get_all_settings(true);
    }

    public static function listUsersAndStaff(string $roleFilter = 'all', string $search = ''): array
    {
        $where = array();
        $params = array();
        $cleanRole = strtolower(trim($roleFilter));
        if (in_array($cleanRole, self::ALLOWED_USER_ROLES, true)) {
            $where[] = 'role = :role';
            $params[':role'] = $cleanRole;
        }
        $q = trim($search);
        if ($q !== '') {
            $pat = '%' . addcslashes($q, '\\%_') . '%';
            $where[] = '(username LIKE :q1 OR display_name LIKE :q2 OR email LIKE :q3)';
            $params[':q1'] = $pat;
            $params[':q2'] = $pat;
            $params[':q3'] = $pat;
        }

        $sql = 'SELECT id, username, display_name, email, role, status, iro_xp, created_at'
            . ' FROM users'
            . (count($where) > 0 ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY FIELD(role, \'super_admin\', \'admin\', \'user\'), created_at DESC, id DESC LIMIT 200';

        $stmt = db()->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function createAdminAccount(
        array $actorAdmin,
        string $username,
        string $displayName,
        string $email,
        string $password
    ): int {
        self::assertSuperAdmin($actorAdmin);

        $cleanUsername = trim($username);
        $cleanDisplay = self::limitText($displayName, 100);
        $cleanEmail = strtolower(trim($email));

        if (preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $cleanUsername) !== 1) {
            throw new InvalidArgumentException('Username admin harus 3-50 karakter (huruf, angka, _, ., -).');
        }
        if ($cleanDisplay === '') {
            throw new InvalidArgumentException('Nama tampilan admin wajib diisi.');
        }
        if (filter_var($cleanEmail, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Format email admin tidak valid.');
        }
        if (strlen($password) < 8) {
            throw new InvalidArgumentException('Password admin minimal 8 karakter.');
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = db()->prepare(
            "INSERT INTO users (username, display_name, email, password_hash, role, status, iro_xp)
             VALUES (:username, :display_name, :email, :hash, 'admin', 'active', 0)"
        );
        $stmt->bindValue(':username', $cleanUsername, PDO::PARAM_STR);
        $stmt->bindValue(':display_name', $cleanDisplay, PDO::PARAM_STR);
        $stmt->bindValue(':email', $cleanEmail, PDO::PARAM_STR);
        $stmt->bindValue(':hash', $hash, PDO::PARAM_STR);
        try {
            $stmt->execute();
        } catch (PDOException $e) {
            if ((string) $e->getCode() === '23000' || strpos($e->getMessage(), '1062') !== false) {
                throw new InvalidArgumentException('Username atau email admin sudah digunakan.', 409, $e);
            }
            throw $e;
        }

        return (int) db()->lastInsertId();
    }

    public static function updateAccountStatus(array $actorAdmin, int $targetUserId, string $status): bool
    {
        $actorId = self::assertSuperAdmin($actorAdmin);
        $cleanStatus = strtolower(trim($status));
        if ($targetUserId <= 0 || !in_array($cleanStatus, self::ALLOWED_USER_STATUSES, true)) {
            throw new InvalidArgumentException('Status akun atau ID tidak valid.');
        }

        if ($targetUserId === $actorId && $cleanStatus === 'banned') {
            throw new RuntimeException('Super Admin tidak dapat menonaktifkan akunnya sendiri.', 422);
        }

        $stmt = db()->prepare('UPDATE users SET status = :status WHERE id = :id');
        $stmt->bindValue(':status', $cleanStatus, PDO::PARAM_STR);
        $stmt->bindValue(':id', $targetUserId, PDO::PARAM_INT);
        $stmt->execute();

        if (function_exists('reset_auth_cache')) {
            reset_auth_cache();
        }

        return $stmt->rowCount() > 0;
    }

    private static function assertSuperAdmin(array $actorAdmin): int
    {
        $id = (int) ($actorAdmin['id'] ?? 0);
        $role = (string) ($actorAdmin['role'] ?? '');
        $status = (string) ($actorAdmin['status'] ?? '');

        if ($id <= 0 || $role !== 'super_admin' || $status !== 'active') {
            throw new RuntimeException('Akses ditolak: tindakan ini khusus Super Admin.', 403);
        }

        return $id;
    }

    private static function assertAnyAdmin(array $actorAdmin): int
    {
        $id = (int) ($actorAdmin['id'] ?? 0);
        $role = (string) ($actorAdmin['role'] ?? '');
        $status = (string) ($actorAdmin['status'] ?? '');

        if ($id <= 0 || !in_array($role, array('admin', 'super_admin'), true) || $status !== 'active') {
            throw new RuntimeException('Akses ditolak: sesi admin tidak sah.', 403);
        }

        return $id;
    }

    private static function upsertSetting(PDO $pdo, string $key, string $value): void
    {
        $stmt = $pdo->prepare(
            'INSERT INTO site_settings (setting_key, setting_value)
             VALUES (:key_ins, :val_ins)
             ON DUPLICATE KEY UPDATE setting_value = :val_upd'
        );
        $stmt->bindValue(':key_ins', $key, PDO::PARAM_STR);
        $stmt->bindValue(':val_ins', $value, PDO::PARAM_STR);
        $stmt->bindValue(':val_upd', $value, PDO::PARAM_STR);
        $stmt->execute();
    }

    private static function generateUniqueComicSlug(PDO $pdo, string $rawSlug, int $excludeId): string
    {
        $base = substr(slugify($rawSlug), 0, 165);
        $candidate = $base;
        $counter = 2;

        while (true) {
            $stmt = $pdo->prepare('SELECT id FROM comics WHERE slug = :slug AND id <> :exclude LIMIT 1');
            $stmt->bindValue(':slug', $candidate, PDO::PARAM_STR);
            $stmt->bindValue(':exclude', $excludeId, PDO::PARAM_INT);
            $stmt->execute();
            if ($stmt->fetchColumn() === false) {
                return $candidate;
            }
            $candidate = $base . '-' . $counter;
            $counter++;
            if ($counter > 500) {
                return $base . '-' . bin2hex(random_bytes(3));
            }
        }
    }

    private static function syncPivotIds(
        PDO $pdo,
        string $pivotTable,
        string $masterTable,
        string $fkColumn,
        int $comicId,
        array $rawIds
    ): void {
        $allowed = array(
            'comic_genres' => array('genres', 'genre_id'),
            'comic_formats' => array('formats', 'format_id'),
            'comic_tags' => array('tags', 'tag_id'),
        );
        if (!isset($allowed[$pivotTable]) || $allowed[$pivotTable][0] !== $masterTable || $allowed[$pivotTable][1] !== $fkColumn) {
            return;
        }

        $del = $pdo->prepare('DELETE FROM ' . $pivotTable . ' WHERE comic_id = :cid');
        $del->bindValue(':cid', $comicId, PDO::PARAM_INT);
        $del->execute();

        $ids = array();
        foreach ($rawIds as $raw) {
            $id = (int) $raw;
            if ($id > 0 && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }
        if (count($ids) === 0) {
            return;
        }

        $chk = $pdo->prepare('SELECT id FROM ' . $masterTable . ' WHERE id = :tid LIMIT 1');
        $ins = $pdo->prepare('INSERT IGNORE INTO ' . $pivotTable . ' (comic_id, ' . $fkColumn . ') VALUES (:cid, :tid)');
        foreach ($ids as $tid) {
            $chk->bindValue(':tid', $tid, PDO::PARAM_INT);
            $chk->execute();
            if ($chk->fetchColumn() === false) {
                continue;
            }
            $ins->bindValue(':cid', $comicId, PDO::PARAM_INT);
            $ins->bindValue(':tid', $tid, PDO::PARAM_INT);
            $ins->execute();
        }
    }

    private static function resolveOrCreateTags(PDO $pdo, string $tagsText): array
    {
        $parts = explode(',', $tagsText);
        $ids = array();
        $findStmt = $pdo->prepare('SELECT id FROM tags WHERE slug = :slug LIMIT 1');
        $insStmt = $pdo->prepare('INSERT INTO tags (name, slug) VALUES (:name, :slug)');

        foreach ($parts as $raw) {
            $name = self::limitText($raw, 80);
            if ($name === '') {
                continue;
            }
            $slug = substr(slugify($name), 0, 80);
            $findStmt->bindValue(':slug', $slug, PDO::PARAM_STR);
            $findStmt->execute();
            $existingId = $findStmt->fetchColumn();
            if ($existingId !== false) {
                $ids[] = (int) $existingId;
                continue;
            }
            $insStmt->bindValue(':name', $name, PDO::PARAM_STR);
            $insStmt->bindValue(':slug', $slug, PDO::PARAM_STR);
            $insStmt->execute();
            $ids[] = (int) $pdo->lastInsertId();
        }

        return $ids;
    }

    private static function syncTrackers(PDO $pdo, int $comicId, array $trackers, ?array $managedProviders = null): void
    {
        $rawManaged = $managedProviders !== null
            ? $managedProviders
            : array('anilist', 'mal', 'mangaupdates');

        $providersToReset = array();
        foreach ($rawManaged as $rawProv) {
            if (!is_scalar($rawProv)) {
                continue;
            }
            $prov = strtolower(trim((string) $rawProv));
            if (in_array($prov, self::ALLOWED_TRACKER_PROVIDERS, true) && !in_array($prov, $providersToReset, true)) {
                $providersToReset[] = $prov;
            }
        }

        if (count($providersToReset) > 0) {
            $placeholders = array();
            foreach ($providersToReset as $idx => $prov) {
                $placeholders[] = ':mp_' . $idx;
            }
            $del = $pdo->prepare(
                'DELETE FROM comic_trackers WHERE comic_id = :cid AND provider IN (' . implode(', ', $placeholders) . ')'
            );
            $del->bindValue(':cid', $comicId, PDO::PARAM_INT);
            foreach ($providersToReset as $idx => $prov) {
                $del->bindValue(':mp_' . $idx, $prov, PDO::PARAM_STR);
            }
            $del->execute();
        }

        $ins = $pdo->prepare(
            'INSERT INTO comic_trackers (comic_id, provider, external_id, external_url, external_score)
             VALUES (:cid, :provider, :ext_id, :ext_url, :ext_score)
             ON DUPLICATE KEY UPDATE external_id = :ext_id_u, external_url = :ext_url_u, external_score = :ext_score_u'
        );

        foreach ($trackers as $tr) {
            if (!is_array($tr)) {
                continue;
            }
            $provider = strtolower(trim((string) ($tr['provider'] ?? '')));
            $extId = self::limitText((string) ($tr['external_id'] ?? ''), 120);
            if (!in_array($provider, self::ALLOWED_TRACKER_PROVIDERS, true) || $extId === '') {
                continue;
            }
            $extUrl = self::sanitizeSettingUrl((string) ($tr['external_url'] ?? ''), 512);
            $extScore = (isset($tr['external_score']) && $tr['external_score'] !== '' && $tr['external_score'] !== null)
                ? round(max(0.0, min(10.0, (float) $tr['external_score'])), 2)
                : null;

            $ins->bindValue(':cid', $comicId, PDO::PARAM_INT);
            $ins->bindValue(':provider', $provider, PDO::PARAM_STR);
            $ins->bindValue(':ext_id', $extId, PDO::PARAM_STR);
            $ins->bindValue(':ext_url', $extUrl, PDO::PARAM_STR);
            $ins->bindValue(':ext_id_u', $extId, PDO::PARAM_STR);
            $ins->bindValue(':ext_url_u', $extUrl, PDO::PARAM_STR);
            if ($extScore === null) {
                $ins->bindValue(':ext_score', null, PDO::PARAM_NULL);
                $ins->bindValue(':ext_score_u', null, PDO::PARAM_NULL);
            } else {
                $scoreStr = number_format($extScore, 2, '.', '');
                $ins->bindValue(':ext_score', $scoreStr, PDO::PARAM_STR);
                $ins->bindValue(':ext_score_u', $scoreStr, PDO::PARAM_STR);
            }
            $ins->execute();
        }
    }

    private static function cleanupLocalCover(string $coverPath): void
    {
        $clean = str_replace('\\', '/', trim($coverPath));
        if (strpos($clean, 'uploads/covers/') !== 0) {
            return;
        }
        $coversRoot = realpath(dirname(__DIR__) . '/uploads/covers');
        $target = realpath(dirname(__DIR__) . '/' . $clean);
        if ($coversRoot === false || $target === false) {
            return;
        }
        if (strpos($target, $coversRoot . DIRECTORY_SEPARATOR) === 0 && is_file($target)) {
            @unlink($target);
        }
    }

    private static function cleanupComicUploadDir(int $comicId): void
    {
        $comicsRoot = realpath(dirname(__DIR__) . '/uploads/comics');
        if ($comicsRoot === false) {
            return;
        }
        $comicDir = realpath($comicsRoot . DIRECTORY_SEPARATOR . $comicId);
        if ($comicDir === false || strpos($comicDir, $comicsRoot . DIRECTORY_SEPARATOR) !== 0 || !is_dir($comicDir)) {
            return;
        }
        self::removeDirRecursive($comicDir);
    }

    private static function removeDirRecursive(string $dir): void
    {
        $items = @scandir($dir);
        if (!is_array($items)) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $full = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($full)) {
                self::removeDirRecursive($full);
            } elseif (is_file($full)) {
                @unlink($full);
            }
        }
        @rmdir($dir);
    }

    private static function sanitizeSettingUrl(string $url, int $maxLen): string
    {
        $clean = trim($url);
        if ($clean === '' || strpos($clean, "\0") !== false) {
            return '';
        }
        $clean = preg_replace('/[\x00-\x1F\x7F]+/', '', $clean);
        if (!is_string($clean) || $clean === '' || strpos($clean, '//') === 0) {
            return '';
        }
        $lower = strtolower(ltrim($clean));
        if (
            strpos($lower, 'javascript:') === 0
            || strpos($lower, 'vbscript:') === 0
            || strpos($lower, 'data:') === 0
        ) {
            return '';
        }

        return self::limitText($clean, $maxLen);
    }

    private static function limitText(string $value, int $maxLen): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return '';
        }
        if (function_exists('mb_substr')) {
            return mb_substr($trimmed, 0, $maxLen, 'UTF-8');
        }

        return substr($trimmed, 0, $maxLen);
    }
}
