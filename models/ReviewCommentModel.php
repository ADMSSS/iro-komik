<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once __DIR__ . '/ComicModel.php';
require_once __DIR__ . '/GamificationModel.php';
require_once __DIR__ . '/NotificationModel.php';

class ReviewCommentModel
{
    public const ALLOWED_VERDICTS = array('recommended', 'mixed', 'not_recommended');
    public const ALLOWED_TARGET_TYPES = array('comic', 'chapter', 'collection', 'post');

    public static function saveReview(
        int $userId,
        int $comicId,
        string $verdict,
        int $score,
        string $body,
        array $praiseTags = array(),
        bool $isSpoiler = false
    ): array {
        if ($userId <= 0 || $comicId <= 0) {
            throw new InvalidArgumentException('ID pengguna atau komik tidak valid.');
        }

        $cleanVerdict = strtolower(trim($verdict));
        if (!in_array($cleanVerdict, self::ALLOWED_VERDICTS, true)) {
            throw new InvalidArgumentException('Verdict ulasan tidak valid.');
        }

        if ($score < 1 || $score > 10) {
            throw new InvalidArgumentException('Skor ulasan harus berada di antara 1 hingga 10.');
        }

        $cleanBody = trim($body);
        if ($cleanBody === '') {
            throw new InvalidArgumentException('Isi ulasan tidak boleh kosong.');
        }

        $tagsString = self::serializePraiseTags($praiseTags);
        $pdo = db();
        $startedTx = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTx = true;
        }

        $isNew = false;
        $reviewId = 0;
        $comicAvgRating = 0.0;

        try {
            $comicLock = $pdo->prepare('SELECT id FROM comics WHERE id = :cid FOR UPDATE');
            $comicLock->bindValue(':cid', $comicId, PDO::PARAM_INT);
            $comicLock->execute();
            if ($comicLock->fetchColumn() === false) {
                throw new RuntimeException('Komik tidak ditemukan.');
            }

            $existingStmt = $pdo->prepare(
                'SELECT id FROM reviews WHERE user_id = :uid AND comic_id = :cid LIMIT 1 FOR UPDATE'
            );
            $existingStmt->bindValue(':uid', $userId, PDO::PARAM_INT);
            $existingStmt->bindValue(':cid', $comicId, PDO::PARAM_INT);
            $existingStmt->execute();
            $existingId = $existingStmt->fetchColumn();

            if ($existingId === false) {
                $ins = $pdo->prepare(
                    'INSERT INTO reviews (user_id, comic_id, verdict, score, body, praise_tags, is_spoiler)
                     VALUES (:uid, :cid, :verdict, :score, :body, :tags, :spoiler)'
                );
                $ins->bindValue(':uid', $userId, PDO::PARAM_INT);
                $ins->bindValue(':cid', $comicId, PDO::PARAM_INT);
                $ins->bindValue(':verdict', $cleanVerdict, PDO::PARAM_STR);
                $ins->bindValue(':score', $score, PDO::PARAM_INT);
                $ins->bindValue(':body', $cleanBody, PDO::PARAM_STR);
                $ins->bindValue(':tags', $tagsString, PDO::PARAM_STR);
                $ins->bindValue(':spoiler', $isSpoiler ? 1 : 0, PDO::PARAM_INT);
                $ins->execute();
                $reviewId = (int) $pdo->lastInsertId();
                $isNew = true;
            } else {
                $reviewId = (int) $existingId;
                $upd = $pdo->prepare(
                    'UPDATE reviews
                     SET verdict = :verdict, score = :score, body = :body,
                         praise_tags = :tags, is_spoiler = :spoiler, updated_at = NOW()
                     WHERE id = :id'
                );
                $upd->bindValue(':verdict', $cleanVerdict, PDO::PARAM_STR);
                $upd->bindValue(':score', $score, PDO::PARAM_INT);
                $upd->bindValue(':body', $cleanBody, PDO::PARAM_STR);
                $upd->bindValue(':tags', $tagsString, PDO::PARAM_STR);
                $upd->bindValue(':spoiler', $isSpoiler ? 1 : 0, PDO::PARAM_INT);
                $upd->bindValue(':id', $reviewId, PDO::PARAM_INT);
                $upd->execute();
            }

            $comicAvgRating = ComicModel::recalculateRating($comicId);

            if ($startedTx) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        if ($isNew) {
            GamificationModel::awardXp($userId, 25, 'review');
            GamificationModel::syncTitles($userId);
        }

        $rowStmt = $pdo->prepare(
            'SELECT r.id, r.user_id, r.comic_id, r.verdict, r.score, r.body, r.praise_tags,
                    r.is_spoiler, r.helpful_yes, r.helpful_no, r.created_at, r.updated_at,
                    u.username, u.display_name, u.avatar_path, u.role, u.iro_xp
             FROM reviews r
             INNER JOIN users u ON u.id = r.user_id
             WHERE r.id = :id
             LIMIT 1'
        );
        $rowStmt->bindValue(':id', $reviewId, PDO::PARAM_INT);
        $rowStmt->execute();
        $saved = $rowStmt->fetch(PDO::FETCH_ASSOC);

        $hydrated = self::hydrateReviewRow($saved, null);
        $hydrated['is_new'] = $isNew;
        $hydrated['comic_avg_rating'] = $comicAvgRating;

        return $hydrated;
    }

    public static function getVerdictSummary(int $comicId): array
    {
        $distribution = array();
        for ($s = 1; $s <= 10; $s++) {
            $distribution[$s] = 0;
        }

        if ($comicId <= 0) {
            return array(
                'total' => 0,
                'recommended_count' => 0,
                'mixed_count' => 0,
                'not_recommended_count' => 0,
                'positive_percent' => 0.0,
                'score_distribution' => $distribution,
                'top_praise_tags' => array(),
                'top_review' => null,
            );
        }

        $pdo = db();
        $stmt = $pdo->prepare(
            'SELECT verdict, score, praise_tags FROM reviews WHERE comic_id = :cid'
        );
        $stmt->bindValue(':cid', $comicId, PDO::PARAM_INT);
        $stmt->execute();

        $total = 0;
        $recommended = 0;
        $mixed = 0;
        $notRecommended = 0;
        $tagCounts = array();

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $total++;
            $verdict = (string) $row['verdict'];
            if ($verdict === 'recommended') {
                $recommended++;
            } elseif ($verdict === 'mixed') {
                $mixed++;
            } elseif ($verdict === 'not_recommended') {
                $notRecommended++;
            }

            $score = (int) $row['score'];
            if ($score >= 1 && $score <= 10) {
                $distribution[$score]++;
            }

            foreach (self::parsePraiseTags((string) $row['praise_tags']) as $tag) {
                $tagCounts[$tag] = ($tagCounts[$tag] ?? 0) + 1;
            }
        }

        arsort($tagCounts);
        $topPraiseTags = array_slice($tagCounts, 0, 8, true);

        $topReview = null;
        if ($total > 0) {
            $topStmt = $pdo->prepare(
                'SELECT r.id, r.user_id, r.comic_id, r.verdict, r.score, r.body, r.praise_tags,
                        r.is_spoiler, r.helpful_yes, r.helpful_no, r.created_at, r.updated_at,
                        u.username, u.display_name, u.avatar_path, u.role, u.iro_xp
                 FROM reviews r
                 INNER JOIN users u ON u.id = r.user_id
                 WHERE r.comic_id = :cid
                 ORDER BY (CAST(r.helpful_yes AS SIGNED) - CAST(r.helpful_no AS SIGNED)) DESC,
                          r.helpful_yes DESC, r.created_at DESC, r.id DESC
                 LIMIT 1'
            );
            $topStmt->bindValue(':cid', $comicId, PDO::PARAM_INT);
            $topStmt->execute();
            $topRow = $topStmt->fetch(PDO::FETCH_ASSOC);
            if ($topRow !== false) {
                $topReview = self::hydrateReviewRow($topRow, null);
            }
        }

        return array(
            'total' => $total,
            'recommended_count' => $recommended,
            'mixed_count' => $mixed,
            'not_recommended_count' => $notRecommended,
            'positive_percent' => $total > 0 ? round(($recommended / $total) * 100.0, 1) : 0.0,
            'score_distribution' => $distribution,
            'top_praise_tags' => $topPraiseTags,
            'top_review' => $topReview,
        );
    }

    public static function listReviews(
        int $comicId,
        string $filter = 'all',
        string $sort = 'helpful',
        int $page = 1,
        int $perPage = 10,
        ?int $viewerId = null
    ): array {
        $safePage = max(1, $page);
        $safePerPage = max(1, min(50, $perPage));
        if ($comicId <= 0) {
            return self::buildPageResult(array(), 0, $safePage, $safePerPage);
        }

        $offset = ($safePage - 1) * $safePerPage;
        $where = array('r.comic_id = :cid');
        $params = array(':cid' => array($comicId, PDO::PARAM_INT));

        $cleanFilter = strtolower(trim($filter));
        if (in_array($cleanFilter, self::ALLOWED_VERDICTS, true)) {
            $where[] = 'r.verdict = :verdict';
            $params[':verdict'] = array($cleanFilter, PDO::PARAM_STR);
        } elseif ($cleanFilter === 'spoiler') {
            $where[] = 'r.is_spoiler = 1';
        } elseif ($cleanFilter === 'no_spoiler') {
            $where[] = 'r.is_spoiler = 0';
        }

        $whereSql = implode(' AND ', $where);
        $orderSql = self::buildReviewSortSql($sort);
        $pdo = db();

        $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM reviews r WHERE ' . $whereSql);
        self::bindParams($cntStmt, $params);
        $cntStmt->execute();
        $total = (int) $cntStmt->fetchColumn();

        if ($total === 0) {
            return self::buildPageResult(array(), 0, $safePage, $safePerPage);
        }

        $sql = 'SELECT r.id, r.user_id, r.comic_id, r.verdict, r.score, r.body, r.praise_tags,
                       r.is_spoiler, r.helpful_yes, r.helpful_no, r.created_at, r.updated_at,
                       u.username, u.display_name, u.avatar_path, u.role, u.iro_xp
                FROM reviews r
                INNER JOIN users u ON u.id = r.user_id
                WHERE ' . $whereSql . '
                ORDER BY ' . $orderSql . '
                LIMIT :lim OFFSET :off';

        $stmt = $pdo->prepare($sql);
        self::bindParams($stmt, $params);
        $stmt->bindValue(':lim', $safePerPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $reviewIds = array();
        foreach ($rows as $row) {
            $reviewIds[] = (int) $row['id'];
        }

        $votesByReview = ($viewerId !== null && $viewerId > 0)
            ? self::fetchReviewVotesForViewer($reviewIds, $viewerId)
            : array();

        $items = array();
        foreach ($rows as $row) {
            $rid = (int) $row['id'];
            $userVote = array_key_exists($rid, $votesByReview) ? $votesByReview[$rid] : null;
            $items[] = self::hydrateReviewRow($row, $userVote);
        }

        return self::buildPageResult($items, $total, $safePage, $safePerPage);
    }

    public static function voteReviewHelpful(int $reviewId, int $userId, bool $isHelpful): array
    {
        if ($reviewId <= 0 || $userId <= 0) {
            throw new InvalidArgumentException('ID ulasan atau pengguna tidak valid.');
        }

        $pdo = db();
        $startedTx = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTx = true;
        }

        try {
            $lock = $pdo->prepare('SELECT id FROM reviews WHERE id = :id FOR UPDATE');
            $lock->bindValue(':id', $reviewId, PDO::PARAM_INT);
            $lock->execute();
            if ($lock->fetchColumn() === false) {
                throw new RuntimeException('Ulasan tidak ditemukan.');
            }

            $chk = $pdo->prepare(
                'SELECT is_helpful FROM review_votes WHERE review_id = :rid AND user_id = :uid LIMIT 1'
            );
            $chk->bindValue(':rid', $reviewId, PDO::PARAM_INT);
            $chk->bindValue(':uid', $userId, PDO::PARAM_INT);
            $chk->execute();
            $existing = $chk->fetchColumn();

            $newVal = $isHelpful ? 1 : 0;
            $userVote = $isHelpful;

            if ($existing === false) {
                $ins = $pdo->prepare(
                    'INSERT INTO review_votes (review_id, user_id, is_helpful) VALUES (:rid, :uid, :val)'
                );
                $ins->bindValue(':rid', $reviewId, PDO::PARAM_INT);
                $ins->bindValue(':uid', $userId, PDO::PARAM_INT);
                $ins->bindValue(':val', $newVal, PDO::PARAM_INT);
                $ins->execute();
            } elseif ((int) $existing === $newVal) {
                $del = $pdo->prepare(
                    'DELETE FROM review_votes WHERE review_id = :rid AND user_id = :uid'
                );
                $del->bindValue(':rid', $reviewId, PDO::PARAM_INT);
                $del->bindValue(':uid', $userId, PDO::PARAM_INT);
                $del->execute();
                $userVote = null;
            } else {
                $upd = $pdo->prepare(
                    'UPDATE review_votes SET is_helpful = :val WHERE review_id = :rid AND user_id = :uid'
                );
                $upd->bindValue(':val', $newVal, PDO::PARAM_INT);
                $upd->bindValue(':rid', $reviewId, PDO::PARAM_INT);
                $upd->bindValue(':uid', $userId, PDO::PARAM_INT);
                $upd->execute();
            }

            $cntStmt = $pdo->prepare(
                'SELECT COALESCE(SUM(CASE WHEN is_helpful = 1 THEN 1 ELSE 0 END), 0) AS yes_cnt,
                        COALESCE(SUM(CASE WHEN is_helpful = 0 THEN 1 ELSE 0 END), 0) AS no_cnt
                 FROM review_votes
                 WHERE review_id = :rid'
            );
            $cntStmt->bindValue(':rid', $reviewId, PDO::PARAM_INT);
            $cntStmt->execute();
            $counts = $cntStmt->fetch(PDO::FETCH_ASSOC);

            $yesCount = (int) $counts['yes_cnt'];
            $noCount = (int) $counts['no_cnt'];

            $updRev = $pdo->prepare(
                'UPDATE reviews SET helpful_yes = :yes_cnt, helpful_no = :no_cnt WHERE id = :rid'
            );
            $updRev->bindValue(':yes_cnt', $yesCount, PDO::PARAM_INT);
            $updRev->bindValue(':no_cnt', $noCount, PDO::PARAM_INT);
            $updRev->bindValue(':rid', $reviewId, PDO::PARAM_INT);
            $updRev->execute();

            if ($startedTx) {
                $pdo->commit();
            }

            return array(
                'helpful_yes' => $yesCount,
                'helpful_no' => $noCount,
                'user_vote' => $userVote,
            );
        } catch (Throwable $e) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function addComment(
        int $userId,
        string $targetType,
        int $targetId,
        string $body,
        ?int $parentId = null,
        bool $hasSpoiler = false
    ): int {
        if ($userId <= 0 || $targetId <= 0) {
            throw new InvalidArgumentException('ID pengguna atau target tidak valid.');
        }

        $cleanType = strtolower(trim($targetType));
        if (!in_array($cleanType, self::ALLOWED_TARGET_TYPES, true)) {
            throw new InvalidArgumentException('Tipe target komentar tidak valid.');
        }

        $cleanBody = trim($body);
        if ($cleanBody === '') {
            throw new InvalidArgumentException('Isi komentar tidak boleh kosong.');
        }

        if (preg_match('/\|\|.+?\|\|/s', $cleanBody) === 1) {
            $hasSpoiler = true;
        }

        $cleanParentId = ($parentId !== null && $parentId > 0) ? $parentId : null;
        $pdo = db();
        $startedTx = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTx = true;
        }

        $commentId = 0;
        $parentOwnerId = null;
        $postMeta = null;

        try {
            $postMeta = self::assertCommentTargetAccessible($pdo, $cleanType, $targetId, $userId);

            if ($cleanParentId !== null) {
                $pStmt = $pdo->prepare(
                    'SELECT id, user_id
                     FROM comments
                     WHERE id = :pid AND target_type = :ttype AND target_id = :tid
                     LIMIT 1'
                );
                $pStmt->bindValue(':pid', $cleanParentId, PDO::PARAM_INT);
                $pStmt->bindValue(':ttype', $cleanType, PDO::PARAM_STR);
                $pStmt->bindValue(':tid', $targetId, PDO::PARAM_INT);
                $pStmt->execute();
                $parentRow = $pStmt->fetch(PDO::FETCH_ASSOC);
                if ($parentRow === false) {
                    throw new InvalidArgumentException('Komentar induk tidak ditemukan pada target ini.');
                }
                $parentOwnerId = (int) $parentRow['user_id'];
            }

            $ins = $pdo->prepare(
                'INSERT INTO comments (user_id, target_type, target_id, parent_id, body, has_spoiler)
                 VALUES (:uid, :ttype, :tid, :pid, :body, :spoiler)'
            );
            $ins->bindValue(':uid', $userId, PDO::PARAM_INT);
            $ins->bindValue(':ttype', $cleanType, PDO::PARAM_STR);
            $ins->bindValue(':tid', $targetId, PDO::PARAM_INT);
            if ($cleanParentId === null) {
                $ins->bindValue(':pid', null, PDO::PARAM_NULL);
            } else {
                $ins->bindValue(':pid', $cleanParentId, PDO::PARAM_INT);
            }
            $ins->bindValue(':body', $cleanBody, PDO::PARAM_STR);
            $ins->bindValue(':spoiler', $hasSpoiler ? 1 : 0, PDO::PARAM_INT);
            $ins->execute();
            $commentId = (int) $pdo->lastInsertId();

            if ($cleanType === 'post') {
                $updPost = $pdo->prepare(
                    'UPDATE community_posts SET comments_count = comments_count + 1 WHERE id = :pid'
                );
                $updPost->bindValue(':pid', $targetId, PDO::PARAM_INT);
                $updPost->execute();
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

        self::dispatchCommentNotifications(
            $userId,
            $cleanType,
            $targetId,
            $commentId,
            $parentOwnerId,
            $postMeta
        );

        GamificationModel::awardXp($userId, 5, 'comment');
        GamificationModel::syncTitles($userId);

        return $commentId;
    }

    public static function listComments(
        string $targetType,
        int $targetId,
        string $sort = 'best',
        int $page = 1,
        int $perPage = 20,
        ?int $viewerId = null
    ): array {
        $cleanType = strtolower(trim($targetType));
        if (!in_array($cleanType, self::ALLOWED_TARGET_TYPES, true)) {
            throw new InvalidArgumentException('Tipe target komentar tidak valid.');
        }

        $safePage = max(1, $page);
        $safePerPage = max(1, min(100, $perPage));
        if ($targetId <= 0) {
            return self::buildPageResult(array(), 0, $safePage, $safePerPage);
        }

        $offset = ($safePage - 1) * $safePerPage;
        $orderSql = self::buildCommentSortSql($sort);
        $pdo = db();

        if ($cleanType === 'collection') {
            $colStmt = $pdo->prepare(
                'SELECT user_id, is_public FROM collections WHERE id = :cid LIMIT 1'
            );
            $colStmt->bindValue(':cid', $targetId, PDO::PARAM_INT);
            $colStmt->execute();
            $col = $colStmt->fetch(PDO::FETCH_ASSOC);
            if ($col === false) {
                return self::buildPageResult(array(), 0, $safePage, $safePerPage);
            }
            $isPublicCol = ((int) $col['is_public']) === 1;
            $isColOwner = ($viewerId !== null && $viewerId > 0 && $viewerId === (int) $col['user_id']);
            if (!$isPublicCol && !$isColOwner) {
                return self::buildPageResult(array(), 0, $safePage, $safePerPage);
            }
        }

        $cntStmt = $pdo->prepare(
            'SELECT COUNT(*)
             FROM comments
             WHERE target_type = :ttype AND target_id = :tid AND parent_id IS NULL'
        );
        $cntStmt->bindValue(':ttype', $cleanType, PDO::PARAM_STR);
        $cntStmt->bindValue(':tid', $targetId, PDO::PARAM_INT);
        $cntStmt->execute();
        $total = (int) $cntStmt->fetchColumn();

        if ($total === 0) {
            return self::buildPageResult(array(), 0, $safePage, $safePerPage);
        }

        $topStmt = $pdo->prepare(
            'SELECT c.id, c.user_id, c.target_type, c.target_id, c.parent_id, c.body,
                    c.has_spoiler, c.likes_count, c.dislikes_count, c.created_at,
                    u.username, u.display_name, u.avatar_path, u.role, u.iro_xp
             FROM comments c
             INNER JOIN users u ON u.id = c.user_id
             WHERE c.target_type = :ttype AND c.target_id = :tid AND c.parent_id IS NULL
             ORDER BY ' . $orderSql . '
             LIMIT :lim OFFSET :off'
        );
        $topStmt->bindValue(':ttype', $cleanType, PDO::PARAM_STR);
        $topStmt->bindValue(':tid', $targetId, PDO::PARAM_INT);
        $topStmt->bindValue(':lim', $safePerPage, PDO::PARAM_INT);
        $topStmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $topStmt->execute();
        $topRows = $topStmt->fetchAll(PDO::FETCH_ASSOC);

        $repStmt = $pdo->prepare(
            'SELECT c.id, c.user_id, c.target_type, c.target_id, c.parent_id, c.body,
                    c.has_spoiler, c.likes_count, c.dislikes_count, c.created_at,
                    u.username, u.display_name, u.avatar_path, u.role, u.iro_xp
             FROM comments c
             INNER JOIN users u ON u.id = c.user_id
             WHERE c.target_type = :ttype AND c.target_id = :tid AND c.parent_id IS NOT NULL
             ORDER BY c.created_at ASC, c.id ASC'
        );
        $repStmt->bindValue(':ttype', $cleanType, PDO::PARAM_STR);
        $repStmt->bindValue(':tid', $targetId, PDO::PARAM_INT);
        $repStmt->execute();
        $replyRows = $repStmt->fetchAll(PDO::FETCH_ASSOC);

        $childrenByParent = array();
        foreach ($replyRows as $row) {
            $pid = (int) $row['parent_id'];
            if (!isset($childrenByParent[$pid])) {
                $childrenByParent[$pid] = array();
            }
            $childrenByParent[$pid][] = $row;
        }

        $allIds = array();
        foreach ($topRows as $row) {
            $allIds[] = (int) $row['id'];
        }
        foreach ($replyRows as $row) {
            $allIds[] = (int) $row['id'];
        }

        $votesByComment = ($viewerId !== null && $viewerId > 0)
            ? self::fetchCommentVotesForViewer($allIds, $viewerId)
            : array();

        $items = array();
        foreach ($topRows as $row) {
            $visited = array();
            $items[] = self::buildCommentNode($row, $childrenByParent, $votesByComment, $visited);
        }

        return self::buildPageResult($items, $total, $safePage, $safePerPage);
    }

    public static function voteComment(int $commentId, int $userId, int $vote): array
    {
        if ($commentId <= 0 || $userId <= 0) {
            throw new InvalidArgumentException('ID komentar atau pengguna tidak valid.');
        }

        if (!in_array($vote, array(-1, 0, 1), true)) {
            throw new InvalidArgumentException('Nilai vote komentar harus -1, 0, atau 1.');
        }

        $pdo = db();
        $startedTx = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTx = true;
        }

        try {
            $lock = $pdo->prepare('SELECT id FROM comments WHERE id = :id FOR UPDATE');
            $lock->bindValue(':id', $commentId, PDO::PARAM_INT);
            $lock->execute();
            if ($lock->fetchColumn() === false) {
                throw new RuntimeException('Komentar tidak ditemukan.');
            }

            if ($vote === 0) {
                $del = $pdo->prepare(
                    'DELETE FROM comment_votes WHERE comment_id = :cid AND user_id = :uid'
                );
                $del->bindValue(':cid', $commentId, PDO::PARAM_INT);
                $del->bindValue(':uid', $userId, PDO::PARAM_INT);
                $del->execute();
            } else {
                $upsert = $pdo->prepare(
                    'INSERT INTO comment_votes (comment_id, user_id, vote)
                     VALUES (:cid, :uid, :vote_ins)
                     ON DUPLICATE KEY UPDATE vote = :vote_upd'
                );
                $upsert->bindValue(':cid', $commentId, PDO::PARAM_INT);
                $upsert->bindValue(':uid', $userId, PDO::PARAM_INT);
                $upsert->bindValue(':vote_ins', $vote, PDO::PARAM_INT);
                $upsert->bindValue(':vote_upd', $vote, PDO::PARAM_INT);
                $upsert->execute();
            }

            $cntStmt = $pdo->prepare(
                'SELECT COALESCE(SUM(CASE WHEN vote = 1 THEN 1 ELSE 0 END), 0) AS likes_cnt,
                        COALESCE(SUM(CASE WHEN vote = -1 THEN 1 ELSE 0 END), 0) AS dislikes_cnt
                 FROM comment_votes
                 WHERE comment_id = :cid'
            );
            $cntStmt->bindValue(':cid', $commentId, PDO::PARAM_INT);
            $cntStmt->execute();
            $counts = $cntStmt->fetch(PDO::FETCH_ASSOC);

            $likes = (int) $counts['likes_cnt'];
            $dislikes = (int) $counts['dislikes_cnt'];

            $upd = $pdo->prepare(
                'UPDATE comments SET likes_count = :likes_cnt, dislikes_count = :dislikes_cnt WHERE id = :cid'
            );
            $upd->bindValue(':likes_cnt', $likes, PDO::PARAM_INT);
            $upd->bindValue(':dislikes_cnt', $dislikes, PDO::PARAM_INT);
            $upd->bindValue(':cid', $commentId, PDO::PARAM_INT);
            $upd->execute();

            if ($startedTx) {
                $pdo->commit();
            }

            return array(
                'likes_count' => $likes,
                'dislikes_count' => $dislikes,
                'user_vote' => $vote,
            );
        } catch (Throwable $e) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    private static function assertCommentTargetAccessible(
        PDO $pdo,
        string $targetType,
        int $targetId,
        int $userId
    ): ?array {
        if ($targetType === 'comic') {
            $stmt = $pdo->prepare('SELECT id FROM comics WHERE id = :id LIMIT 1');
            $stmt->bindValue(':id', $targetId, PDO::PARAM_INT);
            $stmt->execute();
            if ($stmt->fetchColumn() === false) {
                throw new RuntimeException('Komik tidak ditemukan.');
            }
            return null;
        }

        if ($targetType === 'chapter') {
            $stmt = $pdo->prepare('SELECT id FROM chapters WHERE id = :id LIMIT 1');
            $stmt->bindValue(':id', $targetId, PDO::PARAM_INT);
            $stmt->execute();
            if ($stmt->fetchColumn() === false) {
                throw new RuntimeException('Chapter tidak ditemukan.');
            }
            return null;
        }

        if ($targetType === 'collection') {
            $stmt = $pdo->prepare('SELECT id, user_id, is_public FROM collections WHERE id = :id LIMIT 1');
            $stmt->bindValue(':id', $targetId, PDO::PARAM_INT);
            $stmt->execute();
            $col = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($col === false) {
                throw new RuntimeException('Koleksi tidak ditemukan.');
            }
            if (((int) $col['is_public']) !== 1 && (int) $col['user_id'] !== $userId) {
                throw new RuntimeException('Koleksi privat tidak dapat dikomentari.');
            }
            return null;
        }

        $stmt = $pdo->prepare(
            'SELECT id, user_id, title, is_locked FROM community_posts WHERE id = :id FOR UPDATE'
        );
        $stmt->bindValue(':id', $targetId, PDO::PARAM_INT);
        $stmt->execute();
        $post = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($post === false) {
            throw new RuntimeException('Postingan komunitas tidak ditemukan.');
        }
        if (((int) $post['is_locked']) === 1) {
            throw new RuntimeException('Diskusi ini telah dikunci.');
        }

        return array(
            'author_id' => (int) $post['user_id'],
            'title' => (string) $post['title'],
        );
    }

    private static function dispatchCommentNotifications(
        int $commenterId,
        string $targetType,
        int $targetId,
        int $commentId,
        ?int $parentOwnerId,
        ?array $postMeta
    ): void {
        $notified = array($commenterId => true);
        $needReplyNotif = ($parentOwnerId !== null && !isset($notified[$parentOwnerId]));
        $needPostNotif = (
            $targetType === 'post'
            && $postMeta !== null
            && !isset($notified[(int) $postMeta['author_id']])
        );

        if (!$needReplyNotif && !$needPostNotif) {
            return;
        }

        $commenterName = self::fetchUserDisplayName($commenterId);
        $linkUrl = self::buildCommentLink($targetType, $targetId, $commentId);

        if ($needReplyNotif) {
            NotificationModel::notifyUser(
                (int) $parentOwnerId,
                'community',
                'Balasan Komentar',
                $commenterName . ' membalas komentarmu.',
                $linkUrl
            );
            $notified[(int) $parentOwnerId] = true;
        }

        if ($targetType === 'post' && $postMeta !== null) {
            $postAuthorId = (int) $postMeta['author_id'];
            if (!isset($notified[$postAuthorId])) {
                NotificationModel::notifyUser(
                    $postAuthorId,
                    'community',
                    'Komentar Baru di Diskusi',
                    $commenterName . ' mengomentari "' . $postMeta['title'] . '"',
                    $linkUrl
                );
            }
        }
    }

    private static function buildCommentLink(string $targetType, int $targetId, int $commentId): string
    {
        if ($targetType === 'chapter') {
            return 'read.php?chapter_id=' . $targetId . '#comment-' . $commentId;
        }
        if ($targetType === 'collection') {
            return 'collections.php?id=' . $targetId . '#comment-' . $commentId;
        }
        if ($targetType === 'post') {
            return 'community.php?post=' . $targetId . '#comment-' . $commentId;
        }

        return 'comic.php?id=' . $targetId . '#comment-' . $commentId;
    }

    private static function buildCommentNode(
        array $row,
        array $childrenByParent,
        array $votesByComment,
        array &$visited
    ): array {
        $id = (int) $row['id'];
        $replies = array();
        if (!isset($visited[$id])) {
            $visited[$id] = true;
            foreach ($childrenByParent[$id] ?? array() as $childRow) {
                $replies[] = self::buildCommentNode($childRow, $childrenByParent, $votesByComment, $visited);
            }
        }

        return array(
            'id' => $id,
            'user_id' => (int) $row['user_id'],
            'target_type' => (string) $row['target_type'],
            'target_id' => (int) $row['target_id'],
            'parent_id' => $row['parent_id'] !== null ? (int) $row['parent_id'] : null,
            'body' => (string) $row['body'],
            'has_spoiler' => ((int) $row['has_spoiler']) === 1,
            'likes_count' => (int) $row['likes_count'],
            'dislikes_count' => (int) $row['dislikes_count'],
            'created_at' => (string) $row['created_at'],
            'username' => (string) $row['username'],
            'display_name' => (string) $row['display_name'],
            'avatar_path' => (string) $row['avatar_path'],
            'role' => (string) $row['role'],
            'iro_xp' => (int) $row['iro_xp'],
            'user_vote' => (int) ($votesByComment[$id] ?? 0),
            'replies' => $replies,
        );
    }

    private static function hydrateReviewRow(array $row, ?bool $userVote): array
    {
        return array(
            'id' => (int) $row['id'],
            'user_id' => (int) $row['user_id'],
            'comic_id' => (int) $row['comic_id'],
            'verdict' => (string) $row['verdict'],
            'score' => (int) $row['score'],
            'body' => (string) $row['body'],
            'praise_tags' => self::parsePraiseTags((string) $row['praise_tags']),
            'is_spoiler' => ((int) $row['is_spoiler']) === 1,
            'helpful_yes' => (int) $row['helpful_yes'],
            'helpful_no' => (int) $row['helpful_no'],
            'created_at' => (string) $row['created_at'],
            'updated_at' => (string) $row['updated_at'],
            'username' => (string) $row['username'],
            'display_name' => (string) $row['display_name'],
            'avatar_path' => (string) $row['avatar_path'],
            'role' => (string) $row['role'],
            'iro_xp' => (int) $row['iro_xp'],
            'user_vote' => $userVote,
        );
    }

    private static function serializePraiseTags(array $praiseTags): string
    {
        $seen = array();
        $clean = array();
        $length = 0;

        foreach ($praiseTags as $rawTag) {
            if (!is_string($rawTag) && !is_int($rawTag)) {
                continue;
            }
            $tag = trim(str_replace(',', ' ', (string) $rawTag));
            if ($tag === '') {
                continue;
            }
            $lower = function_exists('mb_strtolower')
                ? mb_strtolower($tag, 'UTF-8')
                : strtolower($tag);
            if (isset($seen[$lower])) {
                continue;
            }
            $addedLen = strlen($tag) + ($length > 0 ? 1 : 0);
            if ($length + $addedLen > 255) {
                break;
            }
            $seen[$lower] = true;
            $clean[] = $tag;
            $length += $addedLen;
        }

        return implode(',', $clean);
    }

    private static function parsePraiseTags(string $raw): array
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return array();
        }

        $parts = explode(',', $trimmed);
        $tags = array();
        foreach ($parts as $part) {
            $tag = trim($part);
            if ($tag !== '') {
                $tags[] = $tag;
            }
        }

        return $tags;
    }

    private static function fetchReviewVotesForViewer(array $reviewIds, int $viewerId): array
    {
        $uniqueIds = array_values(array_unique(array_filter(array_map('intval', $reviewIds))));
        if (count($uniqueIds) === 0) {
            return array();
        }

        $placeholders = array();
        $params = array(':uid' => array($viewerId, PDO::PARAM_INT));
        foreach ($uniqueIds as $idx => $rid) {
            $key = ':rid_' . $idx;
            $placeholders[] = $key;
            $params[$key] = array($rid, PDO::PARAM_INT);
        }

        $sql = 'SELECT review_id, is_helpful
                FROM review_votes
                WHERE user_id = :uid AND review_id IN (' . implode(', ', $placeholders) . ')';

        $stmt = db()->prepare($sql);
        self::bindParams($stmt, $params);
        $stmt->execute();

        $map = array();
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[(int) $row['review_id']] = ((int) $row['is_helpful']) === 1;
        }

        return $map;
    }

    private static function fetchCommentVotesForViewer(array $commentIds, int $viewerId): array
    {
        $uniqueIds = array_values(array_unique(array_filter(array_map('intval', $commentIds))));
        if (count($uniqueIds) === 0) {
            return array();
        }

        $placeholders = array();
        $params = array(':uid' => array($viewerId, PDO::PARAM_INT));
        foreach ($uniqueIds as $idx => $cid) {
            $key = ':cid_' . $idx;
            $placeholders[] = $key;
            $params[$key] = array($cid, PDO::PARAM_INT);
        }

        $sql = 'SELECT comment_id, vote
                FROM comment_votes
                WHERE user_id = :uid AND comment_id IN (' . implode(', ', $placeholders) . ')';

        $stmt = db()->prepare($sql);
        self::bindParams($stmt, $params);
        $stmt->execute();

        $map = array();
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[(int) $row['comment_id']] = (int) $row['vote'];
        }

        return $map;
    }

    private static function fetchUserDisplayName(int $userId): string
    {
        $stmt = db()->prepare('SELECT display_name, username FROM users WHERE id = :uid LIMIT 1');
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return 'Pengguna';
        }
        $display = trim((string) $row['display_name']);

        return $display !== '' ? $display : (string) $row['username'];
    }

    private static function buildReviewSortSql(string $sort): string
    {
        $key = strtolower(trim($sort));
        if ($key === 'newest' || $key === 'latest') {
            return 'r.created_at DESC, r.id DESC';
        }
        if ($key === 'oldest') {
            return 'r.created_at ASC, r.id ASC';
        }
        if ($key === 'highest') {
            return 'r.score DESC, r.created_at DESC, r.id DESC';
        }
        if ($key === 'lowest') {
            return 'r.score ASC, r.created_at DESC, r.id DESC';
        }

        return '(CAST(r.helpful_yes AS SIGNED) - CAST(r.helpful_no AS SIGNED)) DESC, r.helpful_yes DESC, r.created_at DESC, r.id DESC';
    }

    private static function buildCommentSortSql(string $sort): string
    {
        $key = strtolower(trim($sort));
        if ($key === 'newest' || $key === 'latest') {
            return 'c.created_at DESC, c.id DESC';
        }
        if ($key === 'oldest') {
            return 'c.created_at ASC, c.id ASC';
        }

        return '(CAST(c.likes_count AS SIGNED) - CAST(c.dislikes_count AS SIGNED)) DESC, c.likes_count DESC, c.created_at DESC, c.id DESC';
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

    private static function bindParams(PDOStatement $stmt, array $params): void
    {
        foreach ($params as $name => $spec) {
            $stmt->bindValue($name, $spec[0], $spec[1]);
        }
    }
}
