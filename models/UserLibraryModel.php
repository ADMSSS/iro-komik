<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/helpers.php';
require_once __DIR__ . '/ComicModel.php';
require_once __DIR__ . '/GamificationModel.php';

class UserLibraryModel
{
    public const ALLOWED_FOLDERS = array(
        'reading',
        'completed',
        'on_hold',
        'plan_to_read',
        'dropped',
        'marinating',
    );

    public const MAX_QUEUE_SIZE = 30;
    private const MAX_NOTE_LENGTH = 2000;

    public static function setFollowStatus(int $userId, int $comicId, ?string $folder): array
    {
        if ($userId <= 0 || $comicId <= 0) {
            throw new InvalidArgumentException('ID pengguna atau komik tidak valid.');
        }

        $normalizedFolder = null;
        if ($folder !== null) {
            $normalizedFolder = strtolower(trim($folder));
            if (!in_array($normalizedFolder, self::ALLOWED_FOLDERS, true)) {
                throw new InvalidArgumentException('Folder status tidak valid.');
            }
        }

        $pdo = db();
        $startedTx = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTx = true;
        }

        $isNewFollow = false;
        $result = array();

        try {
            $comicStmt = $pdo->prepare('SELECT id, followers_count FROM comics WHERE id = :cid FOR UPDATE');
            $comicStmt->bindValue(':cid', $comicId, PDO::PARAM_INT);
            $comicStmt->execute();
            $comic = $comicStmt->fetch(PDO::FETCH_ASSOC);

            if ($comic === false) {
                throw new RuntimeException('Komik tidak ditemukan.');
            }

            $currentFollowers = (int) $comic['followers_count'];

            $existingStmt = $pdo->prepare(
                'SELECT folder_status, notify_enabled
                 FROM user_follows
                 WHERE user_id = :uid AND comic_id = :cid
                 FOR UPDATE'
            );
            $existingStmt->bindValue(':uid', $userId, PDO::PARAM_INT);
            $existingStmt->bindValue(':cid', $comicId, PDO::PARAM_INT);
            $existingStmt->execute();
            $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);

            if ($normalizedFolder === null) {
                if ($existing !== false) {
                    $del = $pdo->prepare('DELETE FROM user_follows WHERE user_id = :uid AND comic_id = :cid');
                    $del->bindValue(':uid', $userId, PDO::PARAM_INT);
                    $del->bindValue(':cid', $comicId, PDO::PARAM_INT);
                    $del->execute();

                    $upd = $pdo->prepare(
                        'UPDATE comics
                         SET followers_count = CASE WHEN followers_count > 0 THEN followers_count - 1 ELSE 0 END
                         WHERE id = :cid'
                    );
                    $upd->bindValue(':cid', $comicId, PDO::PARAM_INT);
                    $upd->execute();

                    $currentFollowers = max(0, $currentFollowers - 1);
                }

                $result = array(
                    'following' => false,
                    'folder_status' => null,
                    'notify_enabled' => false,
                    'followers_count' => $currentFollowers,
                );
            } elseif ($existing !== false) {
                $upd = $pdo->prepare(
                    'UPDATE user_follows
                     SET folder_status = :folder, updated_at = NOW()
                     WHERE user_id = :uid AND comic_id = :cid'
                );
                $upd->bindValue(':folder', $normalizedFolder, PDO::PARAM_STR);
                $upd->bindValue(':uid', $userId, PDO::PARAM_INT);
                $upd->bindValue(':cid', $comicId, PDO::PARAM_INT);
                $upd->execute();

                $result = array(
                    'following' => true,
                    'folder_status' => $normalizedFolder,
                    'notify_enabled' => ((int) $existing['notify_enabled']) === 1,
                    'followers_count' => $currentFollowers,
                );
            } else {
                $ins = $pdo->prepare(
                    'INSERT INTO user_follows (user_id, comic_id, folder_status, notify_enabled, updated_at)
                     VALUES (:uid, :cid, :folder, 1, NOW())'
                );
                $ins->bindValue(':uid', $userId, PDO::PARAM_INT);
                $ins->bindValue(':cid', $comicId, PDO::PARAM_INT);
                $ins->bindValue(':folder', $normalizedFolder, PDO::PARAM_STR);
                $ins->execute();

                $upd = $pdo->prepare('UPDATE comics SET followers_count = followers_count + 1 WHERE id = :cid');
                $upd->bindValue(':cid', $comicId, PDO::PARAM_INT);
                $upd->execute();

                $isNewFollow = true;
                $result = array(
                    'following' => true,
                    'folder_status' => $normalizedFolder,
                    'notify_enabled' => true,
                    'followers_count' => $currentFollowers + 1,
                );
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

        if ($isNewFollow) {
            GamificationModel::syncTitles($userId);
        }

        return $result;
    }

    public static function getUserComicState(int $userId, int $comicId): array
    {
        $default = array(
            'following' => false,
            'folder_status' => null,
            'notify_enabled' => false,
            'user_rating' => null,
            'note_text' => '',
            'last_read_chapter_id' => null,
            'last_read_chapter_number' => null,
        );

        if ($userId <= 0 || $comicId <= 0) {
            return $default;
        }

        $pdo = db();

        $followStmt = $pdo->prepare(
            'SELECT folder_status, notify_enabled
             FROM user_follows
             WHERE user_id = :uid AND comic_id = :cid
             LIMIT 1'
        );
        $followStmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $followStmt->bindValue(':cid', $comicId, PDO::PARAM_INT);
        $followStmt->execute();
        $follow = $followStmt->fetch(PDO::FETCH_ASSOC);

        if ($follow !== false) {
            $default['following'] = true;
            $default['folder_status'] = (string) $follow['folder_status'];
            $default['notify_enabled'] = ((int) $follow['notify_enabled']) === 1;
        }

        $ratingStmt = $pdo->prepare(
            'SELECT score FROM user_ratings WHERE user_id = :uid AND comic_id = :cid LIMIT 1'
        );
        $ratingStmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $ratingStmt->bindValue(':cid', $comicId, PDO::PARAM_INT);
        $ratingStmt->execute();
        $rating = $ratingStmt->fetchColumn();
        if ($rating !== false) {
            $default['user_rating'] = (int) $rating;
        }

        $noteStmt = $pdo->prepare(
            'SELECT note_text FROM user_comic_notes WHERE user_id = :uid AND comic_id = :cid LIMIT 1'
        );
        $noteStmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $noteStmt->bindValue(':cid', $comicId, PDO::PARAM_INT);
        $noteStmt->execute();
        $note = $noteStmt->fetchColumn();
        if ($note !== false && $note !== null) {
            $default['note_text'] = (string) $note;
        }

        $histStmt = $pdo->prepare(
            'SELECT rh.chapter_id, ch.chapter_number
             FROM reading_history rh
             INNER JOIN chapters ch ON ch.id = rh.chapter_id
             WHERE rh.user_id = :uid AND rh.comic_id = :cid
             ORDER BY rh.read_at DESC, rh.id DESC
             LIMIT 1'
        );
        $histStmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $histStmt->bindValue(':cid', $comicId, PDO::PARAM_INT);
        $histStmt->execute();
        $hist = $histStmt->fetch(PDO::FETCH_ASSOC);
        if ($hist !== false) {
            $default['last_read_chapter_id'] = (int) $hist['chapter_id'];
            $default['last_read_chapter_number'] = (float) $hist['chapter_number'];
        }

        return $default;
    }

    public static function toggleNotify(int $userId, int $comicId): bool
    {
        if ($userId <= 0 || $comicId <= 0) {
            throw new InvalidArgumentException('ID pengguna atau komik tidak valid.');
        }

        $pdo = db();
        $startedTx = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTx = true;
        }

        $isNewFollow = false;
        $newState = true;

        try {
            $comicStmt = $pdo->prepare('SELECT id FROM comics WHERE id = :cid FOR UPDATE');
            $comicStmt->bindValue(':cid', $comicId, PDO::PARAM_INT);
            $comicStmt->execute();
            if ($comicStmt->fetchColumn() === false) {
                throw new RuntimeException('Komik tidak ditemukan.');
            }

            $existingStmt = $pdo->prepare(
                'SELECT notify_enabled
                 FROM user_follows
                 WHERE user_id = :uid AND comic_id = :cid
                 FOR UPDATE'
            );
            $existingStmt->bindValue(':uid', $userId, PDO::PARAM_INT);
            $existingStmt->bindValue(':cid', $comicId, PDO::PARAM_INT);
            $existingStmt->execute();
            $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);

            if ($existing === false) {
                $ins = $pdo->prepare(
                    'INSERT INTO user_follows (user_id, comic_id, folder_status, notify_enabled, updated_at)
                     VALUES (:uid, :cid, \'reading\', 1, NOW())'
                );
                $ins->bindValue(':uid', $userId, PDO::PARAM_INT);
                $ins->bindValue(':cid', $comicId, PDO::PARAM_INT);
                $ins->execute();

                $upd = $pdo->prepare('UPDATE comics SET followers_count = followers_count + 1 WHERE id = :cid');
                $upd->bindValue(':cid', $comicId, PDO::PARAM_INT);
                $upd->execute();

                $isNewFollow = true;
                $newState = true;
            } else {
                $newFlag = ((int) $existing['notify_enabled']) === 1 ? 0 : 1;
                $upd = $pdo->prepare(
                    'UPDATE user_follows
                     SET notify_enabled = :notify, updated_at = NOW()
                     WHERE user_id = :uid AND comic_id = :cid'
                );
                $upd->bindValue(':notify', $newFlag, PDO::PARAM_INT);
                $upd->bindValue(':uid', $userId, PDO::PARAM_INT);
                $upd->bindValue(':cid', $comicId, PDO::PARAM_INT);
                $upd->execute();

                $newState = ($newFlag === 1);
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

        if ($isNewFollow) {
            GamificationModel::syncTitles($userId);
        }

        return $newState;
    }

    public static function setRating(int $userId, int $comicId, int $score): array
    {
        if ($userId <= 0 || $comicId <= 0) {
            throw new InvalidArgumentException('ID pengguna atau komik tidak valid.');
        }

        if ($score < 1 || $score > 5) {
            throw new InvalidArgumentException('Rating harus antara 1 sampai 5 bintang.');
        }

        $pdo = db();
        $startedTx = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTx = true;
        }

        $isFirstRating = false;
        $avgRating = 0.0;

        try {
            $comicStmt = $pdo->prepare('SELECT id FROM comics WHERE id = :cid LIMIT 1 FOR UPDATE');
            $comicStmt->bindValue(':cid', $comicId, PDO::PARAM_INT);
            $comicStmt->execute();
            if ($comicStmt->fetchColumn() === false) {
                throw new RuntimeException('Komik tidak ditemukan.');
            }

            $existingStmt = $pdo->prepare(
                'SELECT score FROM user_ratings WHERE user_id = :uid AND comic_id = :cid FOR UPDATE'
            );
            $existingStmt->bindValue(':uid', $userId, PDO::PARAM_INT);
            $existingStmt->bindValue(':cid', $comicId, PDO::PARAM_INT);
            $existingStmt->execute();
            $isFirstRating = ($existingStmt->fetchColumn() === false);

            $upsert = $pdo->prepare(
                'INSERT INTO user_ratings (user_id, comic_id, score, updated_at)
                 VALUES (:uid, :cid, :score_ins, NOW())
                 ON DUPLICATE KEY UPDATE score = :score_upd, updated_at = NOW()'
            );
            $upsert->bindValue(':uid', $userId, PDO::PARAM_INT);
            $upsert->bindValue(':cid', $comicId, PDO::PARAM_INT);
            $upsert->bindValue(':score_ins', $score, PDO::PARAM_INT);
            $upsert->bindValue(':score_upd', $score, PDO::PARAM_INT);
            $upsert->execute();

            $avgRating = ComicModel::recalculateRating($comicId);

            if ($isFirstRating) {
                GamificationModel::awardXp($userId, 5, 'rate_comic');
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

        return array(
            'score' => $score,
            'avg_rating' => $avgRating,
        );
    }

    public static function saveNote(int $userId, int $comicId, string $note): bool
    {
        if ($userId <= 0 || $comicId <= 0) {
            throw new InvalidArgumentException('ID pengguna atau komik tidak valid.');
        }

        $pdo = db();
        $trimmed = trim($note);

        if ($trimmed === '') {
            $del = $pdo->prepare('DELETE FROM user_comic_notes WHERE user_id = :uid AND comic_id = :cid');
            $del->bindValue(':uid', $userId, PDO::PARAM_INT);
            $del->bindValue(':cid', $comicId, PDO::PARAM_INT);
            $del->execute();

            return true;
        }

        $comicStmt = $pdo->prepare('SELECT id FROM comics WHERE id = :cid LIMIT 1');
        $comicStmt->bindValue(':cid', $comicId, PDO::PARAM_INT);
        $comicStmt->execute();
        if ($comicStmt->fetchColumn() === false) {
            return false;
        }

        $capped = function_exists('mb_substr')
            ? mb_substr($trimmed, 0, self::MAX_NOTE_LENGTH, 'UTF-8')
            : substr($trimmed, 0, self::MAX_NOTE_LENGTH);

        $upsert = $pdo->prepare(
            'INSERT INTO user_comic_notes (user_id, comic_id, note_text, updated_at)
             VALUES (:uid, :cid, :note_ins, NOW())
             ON DUPLICATE KEY UPDATE note_text = :note_upd, updated_at = NOW()'
        );
        $upsert->bindValue(':uid', $userId, PDO::PARAM_INT);
        $upsert->bindValue(':cid', $comicId, PDO::PARAM_INT);
        $upsert->bindValue(':note_ins', $capped, PDO::PARAM_STR);
        $upsert->bindValue(':note_upd', $capped, PDO::PARAM_STR);
        $upsert->execute();

        return true;
    }

    public static function recordReadProgress(
        int $userId,
        int $comicId,
        int $chapterId,
        int $lastPage = 1,
        bool $completed = false
    ): void {
        if ($userId <= 0 || $comicId <= 0 || $chapterId <= 0) {
            return;
        }

        $pageNum = max(1, $lastPage);
        $completedFlag = $completed ? 1 : 0;

        $pdo = db();
        $startedTx = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTx = true;
        }

        $isFirstRead = false;

        try {
            $userStmt = $pdo->prepare('SELECT id FROM users WHERE id = :uid FOR UPDATE');
            $userStmt->bindValue(':uid', $userId, PDO::PARAM_INT);
            $userStmt->execute();
            if ($userStmt->fetchColumn() === false) {
                if ($startedTx) {
                    $pdo->rollBack();
                }
                return;
            }

            $chStmt = $pdo->prepare(
                'SELECT id FROM chapters WHERE id = :chid AND comic_id = :cid LIMIT 1'
            );
            $chStmt->bindValue(':chid', $chapterId, PDO::PARAM_INT);
            $chStmt->bindValue(':cid', $comicId, PDO::PARAM_INT);
            $chStmt->execute();
            if ($chStmt->fetchColumn() === false) {
                if ($startedTx) {
                    $pdo->rollBack();
                }
                return;
            }

            $existingStmt = $pdo->prepare(
                'SELECT id
                 FROM reading_history
                 WHERE user_id = :uid AND comic_id = :cid AND chapter_id = :chid
                 FOR UPDATE'
            );
            $existingStmt->bindValue(':uid', $userId, PDO::PARAM_INT);
            $existingStmt->bindValue(':cid', $comicId, PDO::PARAM_INT);
            $existingStmt->bindValue(':chid', $chapterId, PDO::PARAM_INT);
            $existingStmt->execute();
            $existingId = $existingStmt->fetchColumn();

            if ($existingId === false) {
                $ins = $pdo->prepare(
                    'INSERT INTO reading_history (user_id, comic_id, chapter_id, last_page, is_completed, read_at)
                     VALUES (:uid, :cid, :chid, :lp, :done, NOW())'
                );
                $ins->bindValue(':uid', $userId, PDO::PARAM_INT);
                $ins->bindValue(':cid', $comicId, PDO::PARAM_INT);
                $ins->bindValue(':chid', $chapterId, PDO::PARAM_INT);
                $ins->bindValue(':lp', $pageNum, PDO::PARAM_INT);
                $ins->bindValue(':done', $completedFlag, PDO::PARAM_INT);
                $ins->execute();
                $isFirstRead = true;
            } else {
                $upd = $pdo->prepare(
                    'UPDATE reading_history
                     SET last_page = :lp,
                         is_completed = CASE WHEN is_completed = 1 THEN 1 ELSE :done END,
                         read_at = NOW()
                     WHERE id = :id'
                );
                $upd->bindValue(':lp', $pageNum, PDO::PARAM_INT);
                $upd->bindValue(':done', $completedFlag, PDO::PARAM_INT);
                $upd->bindValue(':id', (int) $existingId, PDO::PARAM_INT);
                $upd->execute();
            }

            if ($isFirstRead) {
                GamificationModel::awardXp($userId, 10, 'read_chapter');
                GamificationModel::syncTitles($userId);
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

    public static function getFollowedNewChapters(int $userId, int $limit = 20): array
    {
        if ($userId <= 0) {
            return array();
        }

        $limit = max(1, min(100, $limit));
        $sql = 'SELECT c.id AS comic_id, c.slug AS comic_slug, c.title AS comic_title,'
            . ' c.cover_path, c.type, c.status, uf.folder_status, uf.notify_enabled,'
            . ' ch_stats.latest_published_at, ch_stats.chapter_count,'
            . ' lc.id AS latest_chapter_id, lc.chapter_number AS latest_chapter_number,'
            . ' lc.title AS latest_chapter_title'
            . ' FROM user_follows uf'
            . ' INNER JOIN comics c ON c.id = uf.comic_id'
            . ' INNER JOIN ('
            . '     SELECT comic_id, COUNT(*) AS chapter_count, MAX(published_at) AS latest_published_at'
            . '     FROM chapters'
            . '     GROUP BY comic_id'
            . ' ) ch_stats ON ch_stats.comic_id = c.id'
            . ' LEFT JOIN chapters lc ON lc.id = ('
            . '     SELECT ch2.id'
            . '     FROM chapters ch2'
            . '     WHERE ch2.comic_id = c.id AND ch2.published_at = ch_stats.latest_published_at'
            . '     ORDER BY ch2.chapter_number DESC, ch2.id DESC'
            . '     LIMIT 1'
            . ' )'
            . ' WHERE uf.user_id = :uid'
            . ' ORDER BY ch_stats.latest_published_at DESC, lc.chapter_number DESC, c.id DESC'
            . ' LIMIT :limit';

        $stmt = db()->prepare($sql);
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
                'folder_status' => (string) $row['folder_status'],
                'notify_enabled' => ((int) $row['notify_enabled']) === 1,
                'latest_published_at' => (string) $row['latest_published_at'],
                'chapter_count' => (int) $row['chapter_count'],
                'latest_chapter_id' => $row['latest_chapter_id'] !== null ? (int) $row['latest_chapter_id'] : null,
                'latest_chapter_number' => $row['latest_chapter_number'] !== null ? (float) $row['latest_chapter_number'] : null,
                'latest_chapter_title' => $row['latest_chapter_title'] !== null ? (string) $row['latest_chapter_title'] : '',
            );
        }

        return $result;
    }

    public static function getFollowedList(
        int $userId,
        string $folder = 'all',
        string $search = '',
        string $sort = 'updated',
        int $page = 1,
        int $perPage = 20
    ): array {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        if ($userId <= 0) {
            return self::emptyPageResult($page, $perPage);
        }

        $pdo = db();
        $whereClauses = array('uf.user_id = :uid_wf');
        $params = array(':uid_wf' => $userId);

        $cleanFolder = strtolower(trim($folder));
        if ($cleanFolder !== '' && $cleanFolder !== 'all' && in_array($cleanFolder, self::ALLOWED_FOLDERS, true)) {
            $whereClauses[] = 'uf.folder_status = :folder';
            $params[':folder'] = $cleanFolder;
        }

        $cleanSearch = trim($search);
        if ($cleanSearch !== '') {
            $pattern = '%' . self::escapeLike($cleanSearch) . '%';
            $whereClauses[] = '(c.title LIKE :q_title ESCAPE \'!\' OR c.alt_titles LIKE :q_alt ESCAPE \'!\')';
            $params[':q_title'] = $pattern;
            $params[':q_alt'] = $pattern;
        }

        $whereSql = ' WHERE ' . implode(' AND ', $whereClauses);

        $countSql = 'SELECT COUNT(*)'
            . ' FROM user_follows uf'
            . ' INNER JOIN comics c ON c.id = uf.comic_id'
            . $whereSql;
        $countStmt = $pdo->prepare($countSql);
        self::bindParams($countStmt, $params);
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        if ($total === 0) {
            return self::emptyPageResult($page, $perPage);
        }

        $orderSql = self::buildFollowedOrderSql($sort);
        $dataSql = 'SELECT c.id AS comic_id, c.slug AS comic_slug, c.title AS comic_title,'
            . ' c.cover_path, c.type, c.status, c.avg_rating,'
            . ' uf.folder_status, uf.notify_enabled, uf.updated_at,'
            . ' COALESCE(ch_stats.total_chapters, 0) AS total_chapters,'
            . ' ch_stats.latest_published_at,'
            . ' COALESCE(rh_stats.read_chapters, 0) AS read_chapters,'
            . ' rh_stats.last_read_at'
            . ' FROM user_follows uf'
            . ' INNER JOIN comics c ON c.id = uf.comic_id'
            . ' LEFT JOIN ('
            . '     SELECT comic_id, COUNT(*) AS total_chapters, MAX(published_at) AS latest_published_at'
            . '     FROM chapters'
            . '     GROUP BY comic_id'
            . ' ) ch_stats ON ch_stats.comic_id = c.id'
            . ' LEFT JOIN ('
            . '     SELECT comic_id, COUNT(*) AS read_chapters, MAX(read_at) AS last_read_at'
            . '     FROM reading_history'
            . '     WHERE user_id = :uid_rh'
            . '     GROUP BY comic_id'
            . ' ) rh_stats ON rh_stats.comic_id = c.id'
            . $whereSql
            . ' ORDER BY ' . $orderSql
            . ' LIMIT :limit OFFSET :offset';

        $dataStmt = $pdo->prepare($dataSql);
        $dataStmt->bindValue(':uid_rh', $userId, PDO::PARAM_INT);
        self::bindParams($dataStmt, $params);
        $dataStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $dataStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $dataStmt->execute();

        $rows = $dataStmt->fetchAll(PDO::FETCH_ASSOC);
        $items = array();
        foreach ($rows as $row) {
            $readChapters = (int) $row['read_chapters'];
            $totalChapters = (int) $row['total_chapters'];
            $progress = $totalChapters > 0
                ? round(min(100.0, ($readChapters / $totalChapters) * 100.0), 1)
                : 0.0;

            $items[] = array(
                'comic_id' => (int) $row['comic_id'],
                'comic_slug' => (string) $row['comic_slug'],
                'comic_title' => (string) $row['comic_title'],
                'cover_path' => (string) $row['cover_path'],
                'type' => (string) $row['type'],
                'status' => (string) $row['status'],
                'avg_rating' => (float) $row['avg_rating'],
                'folder_status' => (string) $row['folder_status'],
                'notify_enabled' => ((int) $row['notify_enabled']) === 1,
                'updated_at' => (string) $row['updated_at'],
                'read_chapters' => $readChapters,
                'total_chapters' => $totalChapters,
                'progress_percent' => $progress,
                'latest_published_at' => $row['latest_published_at'] !== null ? (string) $row['latest_published_at'] : null,
                'last_read_at' => $row['last_read_at'] !== null ? (string) $row['last_read_at'] : null,
            );
        }

        return array(
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => (int) ceil($total / $perPage),
        );
    }

    public static function getReadHistory(int $userId, int $page = 1, int $perPage = 20): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        if ($userId <= 0) {
            return self::emptyPageResult($page, $perPage);
        }

        $pdo = db();
        $countStmt = $pdo->prepare('SELECT COUNT(DISTINCT comic_id) FROM reading_history WHERE user_id = :uid');
        $countStmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        if ($total === 0) {
            return self::emptyPageResult($page, $perPage);
        }

        $sql = 'SELECT c.id AS comic_id, c.slug AS comic_slug, c.title AS comic_title,'
            . ' c.cover_path, c.type, c.status,'
            . ' rh_stats.read_chapters,'
            . ' COALESCE(ch_stats.total_chapters, 0) AS total_chapters,'
            . ' rh_stats.last_read_at,'
            . ' last_ch.chapter_id AS last_chapter_id,'
            . ' ch_info.chapter_number AS last_chapter_number,'
            . ' ch_info.title AS last_chapter_title,'
            . ' last_ch.last_page'
            . ' FROM ('
            . '     SELECT comic_id, COUNT(*) AS read_chapters, MAX(read_at) AS last_read_at, MAX(id) AS max_rh_id'
            . '     FROM reading_history'
            . '     WHERE user_id = :uid_agg'
            . '     GROUP BY comic_id'
            . ' ) rh_stats'
            . ' INNER JOIN comics c ON c.id = rh_stats.comic_id'
            . ' LEFT JOIN ('
            . '     SELECT comic_id, COUNT(*) AS total_chapters'
            . '     FROM chapters'
            . '     GROUP BY comic_id'
            . ' ) ch_stats ON ch_stats.comic_id = rh_stats.comic_id'
            . ' INNER JOIN reading_history last_ch ON last_ch.id = ('
            . '     SELECT rh2.id'
            . '     FROM reading_history rh2'
            . '     WHERE rh2.user_id = :uid_last AND rh2.comic_id = rh_stats.comic_id'
            . '     ORDER BY rh2.read_at DESC, rh2.id DESC'
            . '     LIMIT 1'
            . ' )'
            . ' INNER JOIN chapters ch_info ON ch_info.id = last_ch.chapter_id'
            . ' ORDER BY rh_stats.last_read_at DESC, rh_stats.max_rh_id DESC'
            . ' LIMIT :limit OFFSET :offset';

        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':uid_agg', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':uid_last', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $items = array();
        foreach ($rows as $row) {
            $readChapters = (int) $row['read_chapters'];
            $totalChapters = (int) $row['total_chapters'];
            $progress = $totalChapters > 0
                ? round(min(100.0, ($readChapters / $totalChapters) * 100.0), 1)
                : 0.0;

            $items[] = array(
                'comic_id' => (int) $row['comic_id'],
                'comic_slug' => (string) $row['comic_slug'],
                'comic_title' => (string) $row['comic_title'],
                'cover_path' => (string) $row['cover_path'],
                'type' => (string) $row['type'],
                'status' => (string) $row['status'],
                'read_chapters' => $readChapters,
                'total_chapters' => $totalChapters,
                'progress_percent' => $progress,
                'is_fully_read' => ($totalChapters > 0 && $readChapters >= $totalChapters),
                'last_chapter_id' => (int) $row['last_chapter_id'],
                'last_chapter_number' => (float) $row['last_chapter_number'],
                'last_chapter_title' => (string) $row['last_chapter_title'],
                'last_page' => (int) $row['last_page'],
                'last_read_at' => (string) $row['last_read_at'],
            );
        }

        return array(
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => (int) ceil($total / $perPage),
        );
    }

    public static function addChaptersToQueue(int $userId, array $chapterIds): array
    {
        if ($userId <= 0) {
            return array(
                'added' => 0,
                'skipped_duplicate' => 0,
                'skipped_cap' => 0,
                'total' => 0,
                'remaining_slots' => self::MAX_QUEUE_SIZE,
            );
        }

        $inputCounts = array();
        foreach ($chapterIds as $rawId) {
            $id = (int) $rawId;
            if ($id <= 0) {
                continue;
            }
            $inputCounts[$id] = ($inputCounts[$id] ?? 0) + 1;
        }

        $pdo = db();
        $startedTx = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTx = true;
        }

        $added = 0;
        $skippedDuplicate = 0;
        $skippedCap = 0;
        $currentTotal = 0;

        try {
            // Lock user row so empty-queue concurrent inserts serialize strictly.
            $userStmt = $pdo->prepare('SELECT id FROM users WHERE id = :uid FOR UPDATE');
            $userStmt->bindValue(':uid', $userId, PDO::PARAM_INT);
            $userStmt->execute();
            if ($userStmt->fetchColumn() === false) {
                if ($startedTx) {
                    $pdo->rollBack();
                }
                return array(
                    'added' => 0,
                    'skipped_duplicate' => 0,
                    'skipped_cap' => 0,
                    'total' => 0,
                    'remaining_slots' => self::MAX_QUEUE_SIZE,
                );
            }

            $existingStmt = $pdo->prepare(
                'SELECT chapter_id, position FROM reading_queue WHERE user_id = :uid FOR UPDATE'
            );
            $existingStmt->bindValue(':uid', $userId, PDO::PARAM_INT);
            $existingStmt->execute();
            $existingRows = $existingStmt->fetchAll(PDO::FETCH_ASSOC);

            $existingMap = array();
            $maxPosition = 0;
            foreach ($existingRows as $row) {
                $existingMap[(int) $row['chapter_id']] = true;
                $pos = (int) $row['position'];
                if ($pos > $maxPosition) {
                    $maxPosition = $pos;
                }
            }
            $currentTotal = count($existingMap);

            if (count($inputCounts) > 0) {
                $uniqueIds = array_keys($inputCounts);
                $params = array();
                $placeholders = array();
                foreach ($uniqueIds as $idx => $chId) {
                    $key = ':chid_' . $idx;
                    $placeholders[] = $key;
                    $params[$key] = $chId;
                }

                $chSql = 'SELECT id, comic_id, chapter_number, published_at'
                    . ' FROM chapters'
                    . ' WHERE id IN (' . implode(', ', $placeholders) . ')';
                $chStmt = $pdo->prepare($chSql);
                self::bindParams($chStmt, $params);
                $chStmt->execute();
                $chapters = $chStmt->fetchAll(PDO::FETCH_ASSOC);

                usort($chapters, static function (array $a, array $b): int {
                    $numCmp = compare_chapter_numbers((float) $a['chapter_number'], (float) $b['chapter_number']);
                    if ($numCmp !== 0) {
                        return $numCmp;
                    }
                    $pubCmp = strcmp((string) $a['published_at'], (string) $b['published_at']);
                    if ($pubCmp !== 0) {
                        return $pubCmp;
                    }
                    return ((int) $a['id']) <=> ((int) $b['id']);
                });

                $insStmt = $pdo->prepare(
                    'INSERT INTO reading_queue (user_id, comic_id, chapter_id, position, added_at)
                     VALUES (:uid, :cid, :chid, :pos, NOW())'
                );

                foreach ($chapters as $chapter) {
                    $chId = (int) $chapter['id'];
                    $extraDupes = max(0, (int) $inputCounts[$chId] - 1);
                    $skippedDuplicate += $extraDupes;

                    if (isset($existingMap[$chId])) {
                        $skippedDuplicate++;
                        continue;
                    }

                    if ($currentTotal >= self::MAX_QUEUE_SIZE) {
                        $skippedCap++;
                        continue;
                    }

                    $maxPosition++;
                    $insStmt->bindValue(':uid', $userId, PDO::PARAM_INT);
                    $insStmt->bindValue(':cid', (int) $chapter['comic_id'], PDO::PARAM_INT);
                    $insStmt->bindValue(':chid', $chId, PDO::PARAM_INT);
                    $insStmt->bindValue(':pos', $maxPosition, PDO::PARAM_INT);
                    $insStmt->execute();

                    $existingMap[$chId] = true;
                    $currentTotal++;
                    $added++;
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

        return array(
            'added' => $added,
            'skipped_duplicate' => $skippedDuplicate,
            'skipped_cap' => $skippedCap,
            'total' => $currentTotal,
            'remaining_slots' => max(0, self::MAX_QUEUE_SIZE - $currentTotal),
        );
    }

    public static function getQueue(int $userId): array
    {
        if ($userId <= 0) {
            return array();
        }

        $stmt = db()->prepare(self::queueSelectSql() . ' WHERE rq.user_id = :uid ORDER BY rq.position ASC, rq.added_at ASC, rq.id ASC');
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $result = array();
        foreach ($rows as $row) {
            $result[] = self::hydrateQueueRow($row);
        }

        return $result;
    }

    public static function removeFromQueue(int $userId, int $chapterId): bool
    {
        if ($userId <= 0 || $chapterId <= 0) {
            return false;
        }

        $stmt = db()->prepare('DELETE FROM reading_queue WHERE user_id = :uid AND chapter_id = :chid');
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':chid', $chapterId, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->rowCount() > 0;
    }

    public static function clearQueue(int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }

        $stmt = db()->prepare('DELETE FROM reading_queue WHERE user_id = :uid');
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->execute();

        return (int) $stmt->rowCount();
    }

    public static function popNextQueueItem(int $userId, int $currentChapterId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        $pdo = db();
        $startedTx = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTx = true;
        }

        $next = null;

        try {
            $userStmt = $pdo->prepare('SELECT id FROM users WHERE id = :uid FOR UPDATE');
            $userStmt->bindValue(':uid', $userId, PDO::PARAM_INT);
            $userStmt->execute();

            if ($currentChapterId > 0) {
                $del = $pdo->prepare('DELETE FROM reading_queue WHERE user_id = :uid AND chapter_id = :chid');
                $del->bindValue(':uid', $userId, PDO::PARAM_INT);
                $del->bindValue(':chid', $currentChapterId, PDO::PARAM_INT);
                $del->execute();
            }

            $sel = $pdo->prepare(
                self::queueSelectSql()
                . ' WHERE rq.user_id = :uid ORDER BY rq.position ASC, rq.added_at ASC, rq.id ASC LIMIT 1'
            );
            $sel->bindValue(':uid', $userId, PDO::PARAM_INT);
            $sel->execute();
            $row = $sel->fetch(PDO::FETCH_ASSOC);

            if ($row !== false) {
                $next = self::hydrateQueueRow($row);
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

        return $next;
    }

    private static function queueSelectSql(): string
    {
        return 'SELECT rq.id, rq.user_id, rq.comic_id, rq.chapter_id, rq.position, rq.added_at,'
            . ' c.title AS comic_title, c.slug AS comic_slug, c.cover_path,'
            . ' ch.chapter_number, ch.title AS chapter_title, ch.published_at'
            . ' FROM reading_queue rq'
            . ' INNER JOIN comics c ON c.id = rq.comic_id'
            . ' INNER JOIN chapters ch ON ch.id = rq.chapter_id';
    }

    private static function hydrateQueueRow(array $row): array
    {
        return array(
            'id' => (int) $row['id'],
            'user_id' => (int) $row['user_id'],
            'comic_id' => (int) $row['comic_id'],
            'chapter_id' => (int) $row['chapter_id'],
            'position' => (int) $row['position'],
            'added_at' => (string) $row['added_at'],
            'comic_title' => (string) $row['comic_title'],
            'comic_slug' => (string) $row['comic_slug'],
            'cover_path' => (string) $row['cover_path'],
            'chapter_number' => (float) $row['chapter_number'],
            'chapter_title' => (string) $row['chapter_title'],
            'published_at' => (string) $row['published_at'],
        );
    }

    private static function buildFollowedOrderSql(string $sort): string
    {
        $key = strtolower(trim($sort));
        if ($key === 'title_az') {
            return 'c.title ASC, c.id ASC';
        }
        if ($key === 'title_za') {
            return 'c.title DESC, c.id DESC';
        }
        if ($key === 'rating') {
            return 'c.avg_rating DESC, c.title ASC, c.id ASC';
        }
        if ($key === 'progress') {
            return '(CASE WHEN COALESCE(ch_stats.total_chapters, 0) > 0 THEN (COALESCE(rh_stats.read_chapters, 0) / ch_stats.total_chapters) ELSE 0 END) DESC, uf.updated_at DESC, c.id DESC';
        }
        if ($key === 'followed' || $key === 'recent') {
            return 'uf.updated_at DESC, c.id DESC';
        }

        return '(ch_stats.latest_published_at IS NOT NULL) DESC, ch_stats.latest_published_at DESC, uf.updated_at DESC, c.id DESC';
    }

    private static function emptyPageResult(int $page, int $perPage): array
    {
        return array(
            'items' => array(),
            'total' => 0,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => 0,
        );
    }

    private static function escapeLike(string $value): string
    {
        return str_replace(array('!', '%', '_'), array('!!', '!%', '!_'), $value);
    }

    private static function bindParams(PDOStatement $stmt, array $params): void
    {
        foreach ($params as $key => $val) {
            if (is_int($val)) {
                $stmt->bindValue($key, $val, PDO::PARAM_INT);
            } else {
                $stmt->bindValue($key, (string) $val, PDO::PARAM_STR);
            }
        }
    }
}
