<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once __DIR__ . '/GamificationModel.php';

class CommunityModel
{
    public const ALLOWED_USER_CATEGORIES = array(
        'comic_info',
        'question',
        'theory',
        'recommendation',
        'feedback',
        'general',
    );

    public const ALL_CATEGORIES = array(
        'announcement',
        'comic_info',
        'question',
        'theory',
        'recommendation',
        'feedback',
        'general',
    );

    public static function createPost(
        int $userId,
        string $category,
        string $title,
        string $body,
        ?int $comicId = null,
        ?array $pollData = null,
        bool $allowAnnouncement = false
    ): int {
        if ($userId <= 0) {
            throw new InvalidArgumentException('ID pengguna tidak valid.');
        }

        $cleanCategory = strtolower(trim($category));
        if (!in_array($cleanCategory, self::ALL_CATEGORIES, true)) {
            throw new InvalidArgumentException('Kategori postingan tidak valid.');
        }

        if ($cleanCategory === 'announcement' && !$allowAnnouncement) {
            throw new InvalidArgumentException('Hanya Super Admin yang dapat membuat pengumuman.');
        }

        $cleanTitle = self::limitText($title, 255);
        if ($cleanTitle === '') {
            throw new InvalidArgumentException('Judul postingan tidak boleh kosong.');
        }

        $cleanBody = trim($body);
        if ($cleanBody === '') {
            throw new InvalidArgumentException('Isi postingan tidak boleh kosong.');
        }

        $cleanComicId = ($comicId !== null && $comicId > 0) ? $comicId : null;
        $validatedPoll = self::validatePollData($pollData);

        $pdo = db();
        if ($cleanComicId !== null) {
            $comicChk = $pdo->prepare('SELECT id FROM comics WHERE id = :cid LIMIT 1');
            $comicChk->bindValue(':cid', $cleanComicId, PDO::PARAM_INT);
            $comicChk->execute();
            if ($comicChk->fetchColumn() === false) {
                throw new InvalidArgumentException('Komik terkait tidak ditemukan.');
            }
        }

        $startedTx = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTx = true;
        }

        $postId = 0;
        try {
            $insPost = $pdo->prepare(
                'INSERT INTO community_posts (user_id, comic_id, category, title, body, is_pinned, is_locked, upvotes_count, comments_count)
                 VALUES (:uid, :comic_id, :category, :title, :body, 0, 0, 0, 0)'
            );
            $insPost->bindValue(':uid', $userId, PDO::PARAM_INT);
            if ($cleanComicId === null) {
                $insPost->bindValue(':comic_id', null, PDO::PARAM_NULL);
            } else {
                $insPost->bindValue(':comic_id', $cleanComicId, PDO::PARAM_INT);
            }
            $insPost->bindValue(':category', $cleanCategory, PDO::PARAM_STR);
            $insPost->bindValue(':title', $cleanTitle, PDO::PARAM_STR);
            $insPost->bindValue(':body', $cleanBody, PDO::PARAM_STR);
            $insPost->execute();
            $postId = (int) $pdo->lastInsertId();

            if ($validatedPoll !== null) {
                $insPoll = $pdo->prepare(
                    'INSERT INTO community_polls (post_id, question) VALUES (:post_id, :question)'
                );
                $insPoll->bindValue(':post_id', $postId, PDO::PARAM_INT);
                $insPoll->bindValue(':question', $validatedPoll['question'], PDO::PARAM_STR);
                $insPoll->execute();
                $pollId = (int) $pdo->lastInsertId();

                $insOpt = $pdo->prepare(
                    'INSERT INTO community_poll_options (poll_id, option_text, votes_count)
                     VALUES (:poll_id, :opt_text, 0)'
                );
                foreach ($validatedPoll['options'] as $optionText) {
                    $insOpt->bindValue(':poll_id', $pollId, PDO::PARAM_INT);
                    $insOpt->bindValue(':opt_text', $optionText, PDO::PARAM_STR);
                    $insOpt->execute();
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

        if (!($cleanCategory === 'announcement' && $allowAnnouncement)) {
            GamificationModel::awardXp($userId, 15, 'community_post');
            GamificationModel::syncTitles($userId);
        }

        return $postId;
    }

    public static function listPosts(
        string $category = 'all',
        string $search = '',
        string $sort = 'hot',
        int $page = 1,
        int $perPage = 15,
        ?int $viewerId = null
    ): array {
        $safePage = max(1, $page);
        $safePerPage = max(1, min(50, $perPage));
        $offset = ($safePage - 1) * $safePerPage;

        $where = array();
        $params = array();

        $cleanCategory = strtolower(trim($category));
        if ($cleanCategory !== '' && $cleanCategory !== 'all') {
            if (!in_array($cleanCategory, self::ALL_CATEGORIES, true)) {
                return self::buildPageResult(array(), 0, $safePage, $safePerPage);
            }
            $where[] = 'p.category = :category';
            $params[':category'] = array($cleanCategory, PDO::PARAM_STR);
        }

        $trimmedSearch = trim($search);
        if ($trimmedSearch !== '') {
            $pattern = '%' . self::escapeLike($trimmedSearch) . '%';
            $where[] = '(p.title LIKE :q1 OR p.body LIKE :q2 OR u.display_name LIKE :q3 OR u.username LIKE :q4)';
            $params[':q1'] = array($pattern, PDO::PARAM_STR);
            $params[':q2'] = array($pattern, PDO::PARAM_STR);
            $params[':q3'] = array($pattern, PDO::PARAM_STR);
            $params[':q4'] = array($pattern, PDO::PARAM_STR);
        }

        $whereSql = count($where) > 0 ? ('WHERE ' . implode(' AND ', $where)) : '';
        $orderSql = self::buildSortSql($sort);
        $pdo = db();

        $cntStmt = $pdo->prepare(
            'SELECT COUNT(*)
             FROM community_posts p
             INNER JOIN users u ON u.id = p.user_id ' . $whereSql
        );
        self::bindParams($cntStmt, $params);
        $cntStmt->execute();
        $total = (int) $cntStmt->fetchColumn();

        if ($total === 0) {
            return self::buildPageResult(array(), 0, $safePage, $safePerPage);
        }

        $sql = 'SELECT p.id, p.user_id, p.comic_id, p.category, p.title, p.body,
                       p.is_pinned, p.is_locked, p.upvotes_count, p.comments_count,
                       p.created_at, p.updated_at,
                       u.username AS author_username, u.display_name AS author_display_name,
                       u.role AS author_role, u.avatar_path AS author_avatar_path,
                       c.slug AS comic_slug, c.title AS comic_title, c.cover_path AS comic_cover_path,
                       c.type AS comic_type, c.avg_rating AS comic_avg_rating,
                       cp.id AS poll_id
                FROM community_posts p
                INNER JOIN users u ON u.id = p.user_id
                LEFT JOIN comics c ON c.id = p.comic_id
                LEFT JOIN community_polls cp ON cp.post_id = p.id
                ' . $whereSql . '
                ORDER BY ' . $orderSql . '
                LIMIT :lim OFFSET :off';

        $stmt = $pdo->prepare($sql);
        self::bindParams($stmt, $params);
        $stmt->bindValue(':lim', $safePerPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $postIds = array();
        foreach ($rows as $row) {
            $postIds[] = (int) $row['id'];
        }

        $votesByPost = ($viewerId !== null && $viewerId > 0)
            ? self::fetchPostVotesForViewer($postIds, $viewerId)
            : array();

        $items = array();
        foreach ($rows as $row) {
            $pid = (int) $row['id'];
            $items[] = array(
                'id' => $pid,
                'user_id' => (int) $row['user_id'],
                'comic_id' => $row['comic_id'] !== null ? (int) $row['comic_id'] : null,
                'category' => (string) $row['category'],
                'title' => (string) $row['title'],
                'body' => (string) $row['body'],
                'is_pinned' => ((int) $row['is_pinned']) === 1,
                'is_locked' => ((int) $row['is_locked']) === 1,
                'upvotes_count' => (int) $row['upvotes_count'],
                'comments_count' => (int) $row['comments_count'],
                'created_at' => (string) $row['created_at'],
                'updated_at' => (string) $row['updated_at'],
                'author_username' => (string) $row['author_username'],
                'author_display_name' => (string) $row['author_display_name'],
                'author_role' => (string) $row['author_role'],
                'author_avatar_path' => (string) $row['author_avatar_path'],
                'comic_preview' => self::extractComicPreview($row),
                'has_poll' => $row['poll_id'] !== null,
                'poll_id' => $row['poll_id'] !== null ? (int) $row['poll_id'] : null,
                'user_vote' => (int) ($votesByPost[$pid] ?? 0),
            );
        }

        return self::buildPageResult($items, $total, $safePage, $safePerPage);
    }

    public static function getCategoryCounts(): array
    {
        $counts = array('all' => 0);
        foreach (self::ALL_CATEGORIES as $cat) {
            $counts[$cat] = 0;
        }

        $rows = db()->query('SELECT category, COUNT(*) AS cnt FROM community_posts GROUP BY category')
            ->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as $row) {
            $cat = (string) $row['category'];
            $cnt = (int) $row['cnt'];
            if (array_key_exists($cat, $counts)) {
                $counts[$cat] = $cnt;
            }
            $counts['all'] += $cnt;
        }

        return $counts;
    }

    public static function getPostDetail(int $postId, ?int $viewerId = null): ?array
    {
        if ($postId <= 0) {
            return null;
        }

        $pdo = db();
        $stmt = $pdo->prepare(
            'SELECT p.id, p.user_id, p.comic_id, p.category, p.title, p.body,
                    p.is_pinned, p.is_locked, p.upvotes_count, p.comments_count,
                    p.created_at, p.updated_at,
                    u.username AS author_username, u.display_name AS author_display_name,
                    u.role AS author_role, u.avatar_path AS author_avatar_path,
                    c.slug AS comic_slug, c.title AS comic_title, c.cover_path AS comic_cover_path,
                    c.type AS comic_type, c.avg_rating AS comic_avg_rating
             FROM community_posts p
             INNER JOIN users u ON u.id = p.user_id
             LEFT JOIN comics c ON c.id = p.comic_id
             WHERE p.id = :id
             LIMIT 1'
        );
        $stmt->bindValue(':id', $postId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return null;
        }

        $userVote = 0;
        if ($viewerId !== null && $viewerId > 0) {
            $vStmt = $pdo->prepare(
                'SELECT vote FROM community_post_votes WHERE post_id = :pid AND user_id = :uid LIMIT 1'
            );
            $vStmt->bindValue(':pid', $postId, PDO::PARAM_INT);
            $vStmt->bindValue(':uid', $viewerId, PDO::PARAM_INT);
            $vStmt->execute();
            $vVal = $vStmt->fetchColumn();
            if ($vVal !== false) {
                $userVote = (int) $vVal;
            }
        }

        $poll = self::fetchPollByPostId($pdo, $postId, $viewerId);

        return array(
            'id' => (int) $row['id'],
            'user_id' => (int) $row['user_id'],
            'comic_id' => $row['comic_id'] !== null ? (int) $row['comic_id'] : null,
            'category' => (string) $row['category'],
            'title' => (string) $row['title'],
            'body' => (string) $row['body'],
            'is_pinned' => ((int) $row['is_pinned']) === 1,
            'is_locked' => ((int) $row['is_locked']) === 1,
            'upvotes_count' => (int) $row['upvotes_count'],
            'comments_count' => (int) $row['comments_count'],
            'created_at' => (string) $row['created_at'],
            'updated_at' => (string) $row['updated_at'],
            'author_username' => (string) $row['author_username'],
            'author_display_name' => (string) $row['author_display_name'],
            'author_role' => (string) $row['author_role'],
            'author_avatar_path' => (string) $row['author_avatar_path'],
            'comic_preview' => self::extractComicPreview($row),
            'has_poll' => $poll !== null,
            'poll' => $poll,
            'user_vote' => $userVote,
        );
    }

    public static function votePost(int $postId, int $userId, int $vote): array
    {
        if ($postId <= 0 || $userId <= 0) {
            throw new InvalidArgumentException('ID postingan atau pengguna tidak valid.');
        }

        if (!in_array($vote, array(-1, 0, 1), true)) {
            throw new InvalidArgumentException('Nilai vote postingan harus -1, 0, atau 1.');
        }

        $pdo = db();
        $startedTx = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTx = true;
        }

        try {
            $lock = $pdo->prepare('SELECT id FROM community_posts WHERE id = :id FOR UPDATE');
            $lock->bindValue(':id', $postId, PDO::PARAM_INT);
            $lock->execute();
            if ($lock->fetchColumn() === false) {
                throw new RuntimeException('Postingan tidak ditemukan.');
            }

            if ($vote === 0) {
                $del = $pdo->prepare(
                    'DELETE FROM community_post_votes WHERE post_id = :pid AND user_id = :uid'
                );
                $del->bindValue(':pid', $postId, PDO::PARAM_INT);
                $del->bindValue(':uid', $userId, PDO::PARAM_INT);
                $del->execute();
            } else {
                $upsert = $pdo->prepare(
                    'INSERT INTO community_post_votes (post_id, user_id, vote)
                     VALUES (:pid, :uid, :vote_ins)
                     ON DUPLICATE KEY UPDATE vote = :vote_upd'
                );
                $upsert->bindValue(':pid', $postId, PDO::PARAM_INT);
                $upsert->bindValue(':uid', $userId, PDO::PARAM_INT);
                $upsert->bindValue(':vote_ins', $vote, PDO::PARAM_INT);
                $upsert->bindValue(':vote_upd', $vote, PDO::PARAM_INT);
                $upsert->execute();
            }

            $sumStmt = $pdo->prepare(
                'SELECT COALESCE(SUM(vote), 0) FROM community_post_votes WHERE post_id = :pid'
            );
            $sumStmt->bindValue(':pid', $postId, PDO::PARAM_INT);
            $sumStmt->execute();
            $upvotesCount = (int) $sumStmt->fetchColumn();

            $upd = $pdo->prepare('UPDATE community_posts SET upvotes_count = :cnt WHERE id = :pid');
            $upd->bindValue(':cnt', $upvotesCount, PDO::PARAM_INT);
            $upd->bindValue(':pid', $postId, PDO::PARAM_INT);
            $upd->execute();

            if ($startedTx) {
                $pdo->commit();
            }

            return array(
                'upvotes_count' => $upvotesCount,
                'user_vote' => $vote,
            );
        } catch (Throwable $e) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function votePoll(int $pollId, int $userId, int $optionId): array
    {
        if ($pollId <= 0 || $userId <= 0 || $optionId <= 0) {
            throw new InvalidArgumentException('Parameter polling tidak valid.');
        }

        $pdo = db();
        $startedTx = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTx = true;
        }

        try {
            $pollStmt = $pdo->prepare(
                'SELECT id, post_id, question FROM community_polls WHERE id = :pid FOR UPDATE'
            );
            $pollStmt->bindValue(':pid', $pollId, PDO::PARAM_INT);
            $pollStmt->execute();
            $poll = $pollStmt->fetch(PDO::FETCH_ASSOC);
            if ($poll === false) {
                throw new RuntimeException('Polling tidak ditemukan.');
            }

            $optStmt = $pdo->prepare(
                'SELECT id FROM community_poll_options WHERE id = :oid AND poll_id = :pid LIMIT 1'
            );
            $optStmt->bindValue(':oid', $optionId, PDO::PARAM_INT);
            $optStmt->bindValue(':pid', $pollId, PDO::PARAM_INT);
            $optStmt->execute();
            if ($optStmt->fetchColumn() === false) {
                throw new InvalidArgumentException('Opsi polling tidak valid untuk polling ini.');
            }

            $chkStmt = $pdo->prepare(
                'SELECT option_id FROM community_poll_votes WHERE poll_id = :pid AND user_id = :uid LIMIT 1 FOR UPDATE'
            );
            $chkStmt->bindValue(':pid', $pollId, PDO::PARAM_INT);
            $chkStmt->bindValue(':uid', $userId, PDO::PARAM_INT);
            $chkStmt->execute();
            if ($chkStmt->fetchColumn() !== false) {
                throw new RuntimeException('Anda sudah memberikan suara pada polling ini.');
            }

            $insVote = $pdo->prepare(
                'INSERT INTO community_poll_votes (poll_id, user_id, option_id)
                 VALUES (:pid, :uid, :oid)'
            );
            $insVote->bindValue(':pid', $pollId, PDO::PARAM_INT);
            $insVote->bindValue(':uid', $userId, PDO::PARAM_INT);
            $insVote->bindValue(':oid', $optionId, PDO::PARAM_INT);
            $insVote->execute();

            $incOpt = $pdo->prepare(
                'UPDATE community_poll_options SET votes_count = votes_count + 1 WHERE id = :oid AND poll_id = :pid'
            );
            $incOpt->bindValue(':oid', $optionId, PDO::PARAM_INT);
            $incOpt->bindValue(':pid', $pollId, PDO::PARAM_INT);
            $incOpt->execute();

            $hydrated = self::buildPollPayload($pdo, $pollId, (int) $poll['post_id'], (string) $poll['question'], $optionId);

            if ($startedTx) {
                $pdo->commit();
            }

            return $hydrated;
        } catch (Throwable $e) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    private static function validatePollData(?array $pollData): ?array
    {
        if ($pollData === null || count($pollData) === 0) {
            return null;
        }

        $question = self::limitText((string) ($pollData['question'] ?? ''), 255);
        $rawOptions = isset($pollData['options']) && is_array($pollData['options'])
            ? $pollData['options']
            : array();

        $options = array();
        $seen = array();
        foreach ($rawOptions as $rawOpt) {
            if (!is_string($rawOpt) && !is_int($rawOpt)) {
                continue;
            }
            $opt = self::limitText((string) $rawOpt, 255);
            if ($opt === '') {
                continue;
            }
            $key = function_exists('mb_strtolower')
                ? mb_strtolower($opt, 'UTF-8')
                : strtolower($opt);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $options[] = $opt;
            if (count($options) >= 10) {
                break;
            }
        }

        if ($question === '' || count($options) < 2) {
            throw new InvalidArgumentException('Polling memerlukan pertanyaan dan minimal 2 opsi unik.');
        }

        return array(
            'question' => $question,
            'options' => $options,
        );
    }

    private static function fetchPollByPostId(PDO $pdo, int $postId, ?int $viewerId): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT id, post_id, question FROM community_polls WHERE post_id = :pid LIMIT 1'
        );
        $stmt->bindValue(':pid', $postId, PDO::PARAM_INT);
        $stmt->execute();
        $poll = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($poll === false) {
            return null;
        }

        $pollId = (int) $poll['id'];
        $votedOptionId = null;
        if ($viewerId !== null && $viewerId > 0) {
            $vStmt = $pdo->prepare(
                'SELECT option_id FROM community_poll_votes WHERE poll_id = :pid AND user_id = :uid LIMIT 1'
            );
            $vStmt->bindValue(':pid', $pollId, PDO::PARAM_INT);
            $vStmt->bindValue(':uid', $viewerId, PDO::PARAM_INT);
            $vStmt->execute();
            $val = $vStmt->fetchColumn();
            if ($val !== false) {
                $votedOptionId = (int) $val;
            }
        }

        return self::buildPollPayload($pdo, $pollId, (int) $poll['post_id'], (string) $poll['question'], $votedOptionId);
    }

    private static function buildPollPayload(
        PDO $pdo,
        int $pollId,
        int $postId,
        string $question,
        ?int $viewerVotedOptionId
    ): array {
        $optStmt = $pdo->prepare(
            'SELECT id, option_text, votes_count
             FROM community_poll_options
             WHERE poll_id = :pid
             ORDER BY id ASC'
        );
        $optStmt->bindValue(':pid', $pollId, PDO::PARAM_INT);
        $optStmt->execute();
        $rows = $optStmt->fetchAll(PDO::FETCH_ASSOC);

        $totalVotes = 0;
        foreach ($rows as $row) {
            $totalVotes += (int) $row['votes_count'];
        }

        $options = array();
        foreach ($rows as $row) {
            $votes = (int) $row['votes_count'];
            $percent = $totalVotes > 0 ? round(($votes / $totalVotes) * 100.0, 1) : 0.0;
            $options[] = array(
                'id' => (int) $row['id'],
                'option_text' => (string) $row['option_text'],
                'votes_count' => $votes,
                'percent' => $percent,
            );
        }

        return array(
            'id' => $pollId,
            'poll_id' => $pollId,
            'post_id' => $postId,
            'question' => $question,
            'total_votes' => $totalVotes,
            'viewer_voted_option_id' => $viewerVotedOptionId,
            'options' => $options,
        );
    }

    private static function extractComicPreview(array $row): ?array
    {
        if ($row['comic_id'] === null || $row['comic_slug'] === null) {
            return null;
        }

        return array(
            'id' => (int) $row['comic_id'],
            'slug' => (string) $row['comic_slug'],
            'title' => (string) $row['comic_title'],
            'cover_path' => (string) $row['comic_cover_path'],
            'type' => (string) $row['comic_type'],
            'avg_rating' => (float) $row['comic_avg_rating'],
        );
    }

    private static function fetchPostVotesForViewer(array $postIds, int $viewerId): array
    {
        $uniqueIds = array_values(array_unique(array_filter(array_map('intval', $postIds))));
        if (count($uniqueIds) === 0) {
            return array();
        }

        $placeholders = array();
        $params = array(':uid' => array($viewerId, PDO::PARAM_INT));
        foreach ($uniqueIds as $idx => $pid) {
            $key = ':pid_' . $idx;
            $placeholders[] = $key;
            $params[$key] = array($pid, PDO::PARAM_INT);
        }

        $sql = 'SELECT post_id, vote
                FROM community_post_votes
                WHERE user_id = :uid AND post_id IN (' . implode(', ', $placeholders) . ')';

        $stmt = db()->prepare($sql);
        self::bindParams($stmt, $params);
        $stmt->execute();

        $map = array();
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[(int) $row['post_id']] = (int) $row['vote'];
        }

        return $map;
    }

    private static function buildSortSql(string $sort): string
    {
        $key = strtolower(trim($sort));
        if ($key === 'top' || $key === 'popular') {
            return 'p.is_pinned DESC, p.upvotes_count DESC, p.comments_count DESC, p.created_at DESC, p.id DESC';
        }
        if ($key === 'new' || $key === 'latest' || $key === 'newest') {
            return 'p.is_pinned DESC, p.created_at DESC, p.id DESC';
        }
        if ($key === 'discussed' || $key === 'comments') {
            return 'p.is_pinned DESC, p.comments_count DESC, p.created_at DESC, p.id DESC';
        }

        return 'p.is_pinned DESC, (p.upvotes_count + (CAST(p.comments_count AS SIGNED) * 2)) DESC, p.created_at DESC, p.id DESC';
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

    private static function escapeLike(string $value): string
    {
        return addcslashes($value, '\\%_');
    }

    private static function bindParams(PDOStatement $stmt, array $params): void
    {
        foreach ($params as $name => $spec) {
            $stmt->bindValue($name, $spec[0], $spec[1]);
        }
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
