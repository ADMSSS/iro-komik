<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';

class GamificationModel
{
    public const RANKS = array(
        array('index' => 1, 'name' => 'Sketsa', 'min_xp' => 0),
        array('index' => 2, 'name' => 'Garis', 'min_xp' => 150),
        array('index' => 3, 'name' => 'Tinta', 'min_xp' => 500),
        array('index' => 4, 'name' => 'Warna', 'min_xp' => 1200),
        array('index' => 5, 'name' => 'Spektrum', 'min_xp' => 2500),
        array('index' => 6, 'name' => 'Maestro Iro', 'min_xp' => 5000),
    );

    private const TITLE_DEFINITIONS = array(
        'early_reader' => array('label' => 'Pembaca Awal', 'tier' => 'common'),
        'archive_keeper' => array('label' => 'Penjaga Arsip', 'tier' => 'uncommon'),
        'sharp_critic' => array('label' => 'Pengulas Tajam', 'tier' => 'uncommon'),
        'community_voice' => array('label' => 'Suara Komunitas', 'tier' => 'rare'),
        'marathon_50' => array('label' => 'Maraton 50 Bab', 'tier' => 'rare'),
        'marathon_100' => array('label' => 'Maraton 100 Bab', 'tier' => 'epic'),
        'manhwa_fan' => array('label' => 'Pecinta Manhwa', 'tier' => 'uncommon'),
    );

    public static function awardXp(int $userId, int $amount, string $reason = ''): int
    {
        if ($userId <= 0) {
            return 0;
        }

        // Reason parameter is intentionally accepted for semantic call-site clarity.
        unset($reason);

        $pdo = db();
        if ($amount > 0) {
            $upd = $pdo->prepare('UPDATE users SET iro_xp = iro_xp + :amount WHERE id = :id');
            $upd->bindValue(':amount', $amount, PDO::PARAM_INT);
            $upd->bindValue(':id', $userId, PDO::PARAM_INT);
            $upd->execute();
        }

        $sel = $pdo->prepare('SELECT iro_xp FROM users WHERE id = :id LIMIT 1');
        $sel->bindValue(':id', $userId, PDO::PARAM_INT);
        $sel->execute();
        $value = $sel->fetchColumn();

        return $value !== false ? (int) $value : 0;
    }

    public static function getRankInfo(int $xp): array
    {
        $currentXp = max(0, $xp);
        $ranks = self::RANKS;
        $lastIdx = count($ranks) - 1;
        $currentPos = 0;

        foreach ($ranks as $idx => $rank) {
            if ($currentXp >= (int) $rank['min_xp']) {
                $currentPos = $idx;
            }
        }

        $current = $ranks[$currentPos];
        $next = ($currentPos < $lastIdx) ? $ranks[$currentPos + 1] : null;

        if ($next === null) {
            return array(
                'rank_name' => (string) $current['name'],
                'rank_index' => (int) $current['index'],
                'current_xp' => $currentXp,
                'next_rank_name' => null,
                'next_rank_xp' => null,
                'xp_to_next' => 0,
                'progress_percent' => 100.0,
            );
        }

        $floorXp = (int) $current['min_xp'];
        $ceilXp = (int) $next['min_xp'];
        $span = max(1, $ceilXp - $floorXp);
        $progress = (($currentXp - $floorXp) / $span) * 100.0;
        $progress = round(max(0.0, min(100.0, $progress)), 1);

        return array(
            'rank_name' => (string) $current['name'],
            'rank_index' => (int) $current['index'],
            'current_xp' => $currentXp,
            'next_rank_name' => (string) $next['name'],
            'next_rank_xp' => $ceilXp,
            'xp_to_next' => max(0, $ceilXp - $currentXp),
            'progress_percent' => $progress,
        );
    }

    public static function syncTitles(int $userId): array
    {
        if ($userId <= 0) {
            return array();
        }

        $pdo = db();
        $userStmt = $pdo->prepare('SELECT id, status FROM users WHERE id = :id LIMIT 1');
        $userStmt->bindValue(':id', $userId, PDO::PARAM_INT);
        $userStmt->execute();
        $user = $userStmt->fetch(PDO::FETCH_ASSOC);

        if ($user === false) {
            return array();
        }

        $counts = self::fetchUserActivityCounts($pdo, $userId);
        $unlockedCodes = array();

        if ((string) $user['status'] === 'active') {
            $unlockedCodes[] = 'early_reader';
        }
        if ($counts['bookmarks'] >= 5) {
            $unlockedCodes[] = 'archive_keeper';
        }
        if ($counts['reviews'] >= 1) {
            $unlockedCodes[] = 'sharp_critic';
        }
        if ($counts['posts'] >= 1 || $counts['comments'] >= 5) {
            $unlockedCodes[] = 'community_voice';
        }
        if ($counts['chapters_read'] >= 50) {
            $unlockedCodes[] = 'marathon_50';
        }
        if ($counts['chapters_read'] >= 100) {
            $unlockedCodes[] = 'marathon_100';
        }
        if ($counts['manhwa_bookmarks'] >= 3) {
            $unlockedCodes[] = 'manhwa_fan';
        }

        if (count($unlockedCodes) > 0) {
            $ins = $pdo->prepare(
                'INSERT IGNORE INTO user_titles (user_id, code, label, tier, unlocked_at)
                 VALUES (:uid, :code, :label, :tier, NOW())'
            );
            foreach ($unlockedCodes as $code) {
                $def = self::TITLE_DEFINITIONS[$code];
                $ins->bindValue(':uid', $userId, PDO::PARAM_INT);
                $ins->bindValue(':code', $code, PDO::PARAM_STR);
                $ins->bindValue(':label', $def['label'], PDO::PARAM_STR);
                $ins->bindValue(':tier', $def['tier'], PDO::PARAM_STR);
                $ins->execute();
            }
        }

        return self::fetchUserTitles($pdo, $userId);
    }

    public static function getPublicProfile(string $username): ?array
    {
        $cleanUsername = trim($username);
        if ($cleanUsername === '') {
            return null;
        }

        $pdo = db();
        $userStmt = $pdo->prepare(
            'SELECT id, username, display_name, role, avatar_path, banner_path, iro_xp, created_at
             FROM users
             WHERE username = :username
             LIMIT 1'
        );
        $userStmt->bindValue(':username', $cleanUsername, PDO::PARAM_STR);
        $userStmt->execute();
        $user = $userStmt->fetch(PDO::FETCH_ASSOC);

        if ($user === false) {
            return null;
        }

        $userId = (int) $user['id'];
        $counts = self::fetchUserActivityCounts($pdo, $userId);

        return array(
            'id' => $userId,
            'username' => (string) $user['username'],
            'display_name' => (string) $user['display_name'],
            'role' => (string) $user['role'],
            'avatar_path' => (string) $user['avatar_path'],
            'banner_path' => (string) $user['banner_path'],
            'iro_xp' => (int) $user['iro_xp'],
            'created_at' => (string) $user['created_at'],
            'stats' => array(
                'history_count' => $counts['chapters_read'],
                'bookmark_count' => $counts['bookmarks'],
                'review_count' => $counts['reviews'],
                'comment_count' => $counts['comments'],
            ),
            'rank_info' => self::getRankInfo((int) $user['iro_xp']),
            'titles' => self::fetchUserTitles($pdo, $userId),
            'bookmarks' => self::fetchPublicBookmarks($pdo, $userId),
            'posts' => self::fetchPublicPosts($pdo, $userId),
            'comments' => self::fetchPublicComments($pdo, $userId),
        );
    }

    private static function fetchUserActivityCounts(PDO $pdo, int $userId): array
    {
        $bookmarks = self::scalarCount($pdo, 'SELECT COUNT(*) FROM user_follows WHERE user_id = :uid', $userId);
        $reviews = self::scalarCount($pdo, 'SELECT COUNT(*) FROM reviews WHERE user_id = :uid', $userId);
        $posts = self::scalarCount($pdo, 'SELECT COUNT(*) FROM community_posts WHERE user_id = :uid', $userId);
        $comments = self::scalarCount(
            $pdo,
            'SELECT COUNT(*) FROM comments'
            . ' LEFT JOIN collections col ON comments.target_type = \'collection\' AND col.id = comments.target_id'
            . ' WHERE comments.user_id = :uid AND (comments.target_type <> \'collection\' OR col.is_public = 1)',
            $userId
        );
        $chaptersRead = self::scalarCount($pdo, 'SELECT COUNT(*) FROM reading_history WHERE user_id = :uid', $userId);
        $manhwaBookmarks = self::scalarCount(
            $pdo,
            'SELECT COUNT(*) FROM user_follows uf INNER JOIN comics c ON c.id = uf.comic_id WHERE uf.user_id = :uid AND c.type = \'manhwa\'',
            $userId
        );

        return array(
            'bookmarks' => $bookmarks,
            'reviews' => $reviews,
            'posts' => $posts,
            'comments' => $comments,
            'chapters_read' => $chaptersRead,
            'manhwa_bookmarks' => $manhwaBookmarks,
        );
    }

    private static function scalarCount(PDO $pdo, string $sql, int $userId): int
    {
        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }

    private static function fetchUserTitles(PDO $pdo, int $userId): array
    {
        $stmt = $pdo->prepare(
            'SELECT id, user_id, code, label, tier, unlocked_at
             FROM user_titles
             WHERE user_id = :uid
             ORDER BY unlocked_at ASC, id ASC'
        );
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $result = array();
        foreach ($rows as $row) {
            $result[] = array(
                'id' => (int) $row['id'],
                'user_id' => (int) $row['user_id'],
                'code' => (string) $row['code'],
                'label' => (string) $row['label'],
                'tier' => (string) $row['tier'],
                'unlocked_at' => (string) $row['unlocked_at'],
            );
        }

        return $result;
    }

    private static function fetchPublicBookmarks(PDO $pdo, int $userId, int $limit = 50): array
    {
        $stmt = $pdo->prepare(
            'SELECT c.id AS comic_id, c.slug AS comic_slug, c.title AS comic_title,
                    c.cover_path, c.type, c.status, c.avg_rating,
                    uf.folder_status, uf.updated_at
             FROM user_follows uf
             INNER JOIN comics c ON c.id = uf.comic_id
             WHERE uf.user_id = :uid
             ORDER BY uf.updated_at DESC, uf.comic_id DESC
             LIMIT :limit'
        );
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $result = array();
        foreach ($rows as $row) {
            $result[] = array(
                'comic_id' => (int) $row['comic_id'],
                'comic_slug' => (string) $row['comic_slug'],
                'comic_title' => (string) $row['comic_title'],
                'cover_path' => (string) $row['cover_path'],
                'type' => (string) $row['type'],
                'status' => (string) $row['status'],
                'avg_rating' => (float) $row['avg_rating'],
                'folder_status' => (string) $row['folder_status'],
                'updated_at' => (string) $row['updated_at'],
            );
        }

        return $result;
    }

    private static function fetchPublicPosts(PDO $pdo, int $userId, int $limit = 30): array
    {
        $stmt = $pdo->prepare(
            'SELECT p.id, p.category, p.title, p.body, p.comic_id,
                    c.slug AS comic_slug, c.title AS comic_title,
                    p.upvotes_count, p.comments_count, p.created_at
             FROM community_posts p
             LEFT JOIN comics c ON c.id = p.comic_id
             WHERE p.user_id = :uid
             ORDER BY p.created_at DESC, p.id DESC
             LIMIT :limit'
        );
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $result = array();
        foreach ($rows as $row) {
            $result[] = array(
                'id' => (int) $row['id'],
                'category' => (string) $row['category'],
                'title' => (string) $row['title'],
                'body' => (string) $row['body'],
                'comic_id' => $row['comic_id'] !== null ? (int) $row['comic_id'] : null,
                'comic_slug' => $row['comic_slug'] !== null ? (string) $row['comic_slug'] : null,
                'comic_title' => $row['comic_title'] !== null ? (string) $row['comic_title'] : null,
                'upvotes_count' => (int) $row['upvotes_count'],
                'comments_count' => (int) $row['comments_count'],
                'created_at' => (string) $row['created_at'],
            );
        }

        return $result;
    }

    private static function fetchPublicComments(PDO $pdo, int $userId, int $limit = 30): array
    {
        $stmt = $pdo->prepare(
            'SELECT comments.id, comments.target_type, comments.target_id, comments.parent_id, comments.body,
                    comments.has_spoiler, comments.likes_count, comments.dislikes_count, comments.created_at
             FROM comments
             LEFT JOIN collections col ON comments.target_type = \'collection\' AND col.id = comments.target_id
             WHERE comments.user_id = :uid AND (comments.target_type <> \'collection\' OR col.is_public = 1)
             ORDER BY comments.created_at DESC, comments.id DESC
             LIMIT :limit'
        );
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $result = array();
        foreach ($rows as $row) {
            $result[] = array(
                'id' => (int) $row['id'],
                'target_type' => (string) $row['target_type'],
                'target_id' => (int) $row['target_id'],
                'parent_id' => $row['parent_id'] !== null ? (int) $row['parent_id'] : null,
                'body' => (string) $row['body'],
                'has_spoiler' => ((int) $row['has_spoiler']) === 1,
                'likes_count' => (int) $row['likes_count'],
                'dislikes_count' => (int) $row['dislikes_count'],
                'created_at' => (string) $row['created_at'],
            );
        }

        return $result;
    }
}
