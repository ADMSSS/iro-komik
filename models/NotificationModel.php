<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/helpers.php';

class NotificationModel
{
    public const ALLOWED_TYPES = array('comic', 'community');
    public const ALLOWED_TABS = array('comic', 'community');

    public static function notifyChapterPublished(
        int $comicId,
        int $chapterId,
        string $comicTitle,
        float $chapterNumber,
        string $coverPath
    ): int {
        if ($comicId <= 0 || $chapterId <= 0) {
            return 0;
        }

        $pdo = db();
        $stmt = $pdo->prepare(
            'SELECT user_id
             FROM user_follows
             WHERE comic_id = :comic_id AND notify_enabled = 1'
        );
        $stmt->bindValue(':comic_id', $comicId, PDO::PARAM_INT);
        $stmt->execute();
        $userIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

        if (count($userIds) === 0) {
            return 0;
        }

        $title = self::limitText($comicTitle !== '' ? $comicTitle : 'Komik', 255);
        $chapterLabel = format_chapter_number($chapterNumber);
        $subtitle = self::limitText('Chapter ' . $chapterLabel . ' telah terbit', 255);
        $linkUrl = self::limitText('read.php?chapter_id=' . $chapterId, 512);
        $thumb = self::sanitizeUrl($coverPath, 512);

        $startedTx = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTx = true;
        }

        try {
            $ins = $pdo->prepare(
                'INSERT INTO notifications (user_id, type, title, subtitle, link_url, thumbnail_path, is_read)
                 VALUES (:user_id, :type, :title, :subtitle, :link_url, :thumb, 0)'
            );
            $sent = 0;
            foreach ($userIds as $rawUid) {
                $uid = (int) $rawUid;
                if ($uid <= 0) {
                    continue;
                }
                $ins->bindValue(':user_id', $uid, PDO::PARAM_INT);
                $ins->bindValue(':type', 'comic', PDO::PARAM_STR);
                $ins->bindValue(':title', $title, PDO::PARAM_STR);
                $ins->bindValue(':subtitle', $subtitle, PDO::PARAM_STR);
                $ins->bindValue(':link_url', $linkUrl, PDO::PARAM_STR);
                $ins->bindValue(':thumb', $thumb, PDO::PARAM_STR);
                $ins->execute();
                $sent++;
            }

            if ($startedTx) {
                $pdo->commit();
            }

            return $sent;
        } catch (Throwable $e) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function notifyUser(
        int $userId,
        string $type,
        string $title,
        string $subtitle,
        string $linkUrl,
        string $thumbnailPath = ''
    ): int {
        if ($userId <= 0) {
            throw new InvalidArgumentException('ID pengguna tidak valid.');
        }

        $cleanType = strtolower(trim($type));
        if (!in_array($cleanType, self::ALLOWED_TYPES, true)) {
            throw new InvalidArgumentException('Tipe notifikasi tidak valid.');
        }

        $cleanTitle = self::limitText($title, 255);
        if ($cleanTitle === '') {
            throw new InvalidArgumentException('Judul notifikasi tidak boleh kosong.');
        }

        $cleanSubtitle = self::limitText($subtitle, 255);
        $cleanLink = self::sanitizeUrl($linkUrl, 512);
        $cleanThumb = self::sanitizeUrl($thumbnailPath, 512);

        $pdo = db();
        $stmt = $pdo->prepare(
            'INSERT INTO notifications (user_id, type, title, subtitle, link_url, thumbnail_path, is_read)
             VALUES (:user_id, :type, :title, :subtitle, :link_url, :thumb, 0)'
        );
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':type', $cleanType, PDO::PARAM_STR);
        $stmt->bindValue(':title', $cleanTitle, PDO::PARAM_STR);
        $stmt->bindValue(':subtitle', $cleanSubtitle, PDO::PARAM_STR);
        $stmt->bindValue(':link_url', $cleanLink, PDO::PARAM_STR);
        $stmt->bindValue(':thumb', $cleanThumb, PDO::PARAM_STR);
        $stmt->execute();

        return (int) $pdo->lastInsertId();
    }

    public static function getUnreadCounts(int $userId): array
    {
        if ($userId <= 0) {
            return array(
                'comic' => 0,
                'community' => 0,
                'total' => 0,
            );
        }

        $pdo = db();
        $stmt = $pdo->prepare(
            'SELECT type, COUNT(*) AS cnt
             FROM notifications
             WHERE user_id = :uid AND is_read = 0
             GROUP BY type'
        );
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->execute();

        $comicUnread = 0;
        $communityUnread = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if ((string) $row['type'] === 'comic') {
                $comicUnread = (int) $row['cnt'];
            } elseif ((string) $row['type'] === 'community') {
                $communityUnread = (int) $row['cnt'];
            }
        }

        $annStmt = $pdo->prepare(
            'SELECT COUNT(*)
             FROM community_posts p
             WHERE p.category = :category
               AND NOT EXISTS (
                   SELECT 1
                   FROM announcement_reads ar
                   WHERE ar.post_id = p.id AND ar.user_id = :uid
               )'
        );
        $annStmt->bindValue(':category', 'announcement', PDO::PARAM_STR);
        $annStmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $annStmt->execute();
        $announcementUnread = (int) $annStmt->fetchColumn();

        $totalCommunity = $communityUnread + $announcementUnread;

        return array(
            'comic' => $comicUnread,
            'community' => $totalCommunity,
            'total' => $comicUnread + $totalCommunity,
        );
    }

    public static function listNotifications(
        int $userId,
        string $tab = 'comic',
        bool $unreadOnly = false,
        int $limit = 30
    ): array {
        if ($userId <= 0) {
            return array();
        }

        $cleanTab = strtolower(trim($tab)) === 'community' ? 'community' : 'comic';
        $safeLimit = max(1, min(100, $limit));
        $pdo = db();

        if ($cleanTab === 'comic') {
            $sql = 'SELECT id, type, 0 AS is_announcement, NULL AS post_id,
                           title, subtitle, link_url, thumbnail_path, is_read, created_at
                    FROM notifications
                    WHERE user_id = :uid AND type = :type';
            if ($unreadOnly) {
                $sql .= ' AND is_read = 0';
            }
            $sql .= ' ORDER BY created_at DESC, id DESC LIMIT :lim';

            $stmt = $pdo->prepare($sql);
            $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
            $stmt->bindValue(':type', 'comic', PDO::PARAM_STR);
            $stmt->bindValue(':lim', $safeLimit, PDO::PARAM_INT);
            $stmt->execute();

            return self::castRows($stmt->fetchAll(PDO::FETCH_ASSOC));
        }

        $notifWhere = 'user_id = :uid_notif AND type = :type_comm';
        $annWhere = 'p.category = :cat_ann';
        if ($unreadOnly) {
            $notifWhere .= ' AND is_read = 0';
            $annWhere .= ' AND ar.post_id IS NULL';
        }

        $sql = 'SELECT id, type, is_announcement, post_id, title, subtitle, link_url, thumbnail_path, is_read, created_at
                FROM (
                    SELECT n.id AS id,
                           CAST(n.type AS CHAR(16)) AS type,
                           0 AS is_announcement,
                           NULL AS post_id,
                           n.title AS title,
                           n.subtitle AS subtitle,
                           n.link_url AS link_url,
                           n.thumbnail_path AS thumbnail_path,
                           n.is_read AS is_read,
                           n.created_at AS created_at
                    FROM notifications n
                    WHERE ' . $notifWhere . '
                    UNION ALL
                    SELECT p.id AS id,
                           CAST(:type_ann AS CHAR(16)) AS type,
                           1 AS is_announcement,
                           p.id AS post_id,
                           p.title AS title,
                           CAST(:sub_ann AS CHAR(255)) AS subtitle,
                           CONCAT(:link_prefix, p.id) AS link_url,
                           CAST(\'\' AS CHAR(512)) AS thumbnail_path,
                           CASE WHEN ar.post_id IS NULL THEN 0 ELSE 1 END AS is_read,
                           p.created_at AS created_at
                    FROM community_posts p
                    LEFT JOIN announcement_reads ar
                           ON ar.post_id = p.id AND ar.user_id = :uid_ann
                    WHERE ' . $annWhere . '
                ) combined_notifications
                ORDER BY created_at DESC, is_announcement DESC, id DESC
                LIMIT :lim';

        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':uid_notif', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':type_comm', 'community', PDO::PARAM_STR);
        $stmt->bindValue(':type_ann', 'community', PDO::PARAM_STR);
        $stmt->bindValue(':sub_ann', 'Pengumuman Resmi', PDO::PARAM_STR);
        $stmt->bindValue(':link_prefix', 'community.php?post=', PDO::PARAM_STR);
        $stmt->bindValue(':uid_ann', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':cat_ann', 'announcement', PDO::PARAM_STR);
        $stmt->bindValue(':lim', $safeLimit, PDO::PARAM_INT);
        $stmt->execute();

        return self::castRows($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public static function markAllRead(int $userId, ?string $tab = null): void
    {
        if ($userId <= 0) {
            return;
        }

        $normalizedTab = null;
        if ($tab !== null && trim($tab) !== '') {
            $candidate = strtolower(trim($tab));
            if (!in_array($candidate, self::ALLOWED_TABS, true)) {
                throw new InvalidArgumentException('Tab notifikasi tidak valid.');
            }
            $normalizedTab = $candidate;
        }

        $pdo = db();
        $startedTx = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTx = true;
        }

        try {
            if ($normalizedTab === null) {
                $upd = $pdo->prepare(
                    'UPDATE notifications SET is_read = 1 WHERE user_id = :uid AND is_read = 0'
                );
                $upd->bindValue(':uid', $userId, PDO::PARAM_INT);
                $upd->execute();
            } else {
                $upd = $pdo->prepare(
                    'UPDATE notifications SET is_read = 1 WHERE user_id = :uid AND type = :type AND is_read = 0'
                );
                $upd->bindValue(':uid', $userId, PDO::PARAM_INT);
                $upd->bindValue(':type', $normalizedTab, PDO::PARAM_STR);
                $upd->execute();
            }

            if ($normalizedTab === null || $normalizedTab === 'community') {
                $insAnn = $pdo->prepare(
                    'INSERT IGNORE INTO announcement_reads (post_id, user_id, read_at)
                     SELECT p.id, :uid, NOW()
                     FROM community_posts p
                     WHERE p.category = :cat_ann'
                );
                $insAnn->bindValue(':uid', $userId, PDO::PARAM_INT);
                $insAnn->bindValue(':cat_ann', 'announcement', PDO::PARAM_STR);
                $insAnn->execute();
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

    public static function markOneRead(int $userId, int $notificationId, bool $isAnnouncement = false): void
    {
        if ($userId <= 0 || $notificationId <= 0) {
            return;
        }

        $pdo = db();
        if ($isAnnouncement) {
            $stmt = $pdo->prepare(
                'INSERT IGNORE INTO announcement_reads (post_id, user_id, read_at)
                 SELECT p.id, :uid, NOW()
                 FROM community_posts p
                 WHERE p.id = :post_id AND p.category = :cat_ann'
            );
            $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
            $stmt->bindValue(':post_id', $notificationId, PDO::PARAM_INT);
            $stmt->bindValue(':cat_ann', 'announcement', PDO::PARAM_STR);
            $stmt->execute();
            return;
        }

        $stmt = $pdo->prepare(
            'UPDATE notifications SET is_read = 1 WHERE id = :id AND user_id = :uid'
        );
        $stmt->bindValue(':id', $notificationId, PDO::PARAM_INT);
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->execute();
    }

    private static function castRows(array $rows): array
    {
        $result = array();
        foreach ($rows as $row) {
            $result[] = array(
                'id' => (int) $row['id'],
                'type' => (string) $row['type'],
                'is_announcement' => ((int) $row['is_announcement']) === 1,
                'post_id' => $row['post_id'] !== null ? (int) $row['post_id'] : null,
                'title' => (string) $row['title'],
                'subtitle' => (string) $row['subtitle'],
                'link_url' => (string) $row['link_url'],
                'thumbnail_path' => (string) $row['thumbnail_path'],
                'is_read' => ((int) $row['is_read']) === 1,
                'created_at' => (string) $row['created_at'],
            );
        }

        return $result;
    }

    private static function sanitizeUrl(string $url, int $maxLen): string
    {
        $clean = trim($url);
        if ($clean === '' || strpos($clean, "\0") !== false) {
            return '';
        }

        $clean = preg_replace('/[\x00-\x1F\x7F]+/', '', $clean);
        if (!is_string($clean) || $clean === '') {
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
