<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once __DIR__ . '/NotificationModel.php';

class CollectionModel
{
    public static function create(
        int $userId,
        string $title,
        string $description = '',
        bool $isPublic = true
    ): int {
        if ($userId <= 0) {
            throw new InvalidArgumentException('ID pengguna tidak valid.');
        }

        $cleanTitle = self::limitText($title, 180);
        if ($cleanTitle === '') {
            throw new InvalidArgumentException('Judul koleksi tidak boleh kosong.');
        }

        $cleanDesc = trim($description);
        $pdo = db();
        $stmt = $pdo->prepare(
            'INSERT INTO collections (user_id, title, description, is_public, likes_count)
             VALUES (:uid, :title, :desc, :pub, 0)'
        );
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':title', $cleanTitle, PDO::PARAM_STR);
        $stmt->bindValue(':desc', $cleanDesc, PDO::PARAM_STR);
        $stmt->bindValue(':pub', $isPublic ? 1 : 0, PDO::PARAM_INT);
        $stmt->execute();

        return (int) $pdo->lastInsertId();
    }

    public static function update(
        int $collectionId,
        int $userId,
        string $title,
        string $description,
        bool $isPublic
    ): bool {
        if ($collectionId <= 0 || $userId <= 0) {
            return false;
        }

        $cleanTitle = self::limitText($title, 180);
        if ($cleanTitle === '') {
            throw new InvalidArgumentException('Judul koleksi tidak boleh kosong.');
        }

        $pdo = db();
        $check = $pdo->prepare(
            'SELECT id FROM collections WHERE id = :id AND user_id = :uid LIMIT 1'
        );
        $check->bindValue(':id', $collectionId, PDO::PARAM_INT);
        $check->bindValue(':uid', $userId, PDO::PARAM_INT);
        $check->execute();

        if ($check->fetchColumn() === false) {
            return false;
        }

        $upd = $pdo->prepare(
            'UPDATE collections
             SET title = :title, description = :desc, is_public = :pub, updated_at = NOW()
             WHERE id = :id AND user_id = :uid'
        );
        $upd->bindValue(':title', $cleanTitle, PDO::PARAM_STR);
        $upd->bindValue(':desc', trim($description), PDO::PARAM_STR);
        $upd->bindValue(':pub', $isPublic ? 1 : 0, PDO::PARAM_INT);
        $upd->bindValue(':id', $collectionId, PDO::PARAM_INT);
        $upd->bindValue(':uid', $userId, PDO::PARAM_INT);
        $upd->execute();

        return true;
    }

    public static function delete(int $collectionId, int $userId): bool
    {
        if ($collectionId <= 0 || $userId <= 0) {
            return false;
        }

        $pdo = db();
        $startedTx = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTx = true;
        }

        try {
            $del = $pdo->prepare('DELETE FROM collections WHERE id = :id AND user_id = :uid');
            $del->bindValue(':id', $collectionId, PDO::PARAM_INT);
            $del->bindValue(':uid', $userId, PDO::PARAM_INT);
            $del->execute();

            $deleted = $del->rowCount() > 0;
            if ($deleted) {
                $cleanComments = $pdo->prepare(
                    'DELETE FROM comments WHERE target_type = :ttype AND target_id = :tid'
                );
                $cleanComments->bindValue(':ttype', 'collection', PDO::PARAM_STR);
                $cleanComments->bindValue(':tid', $collectionId, PDO::PARAM_INT);
                $cleanComments->execute();
            }

            if ($startedTx) {
                $pdo->commit();
            }

            return $deleted;
        } catch (Throwable $e) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function toggleItem(int $collectionId, int $userId, int $comicId): array
    {
        if ($collectionId <= 0 || $userId <= 0 || $comicId <= 0) {
            throw new InvalidArgumentException('Parameter koleksi atau komik tidak valid.');
        }

        $pdo = db();
        $startedTx = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTx = true;
        }

        try {
            $own = $pdo->prepare(
                'SELECT id FROM collections WHERE id = :id AND user_id = :uid FOR UPDATE'
            );
            $own->bindValue(':id', $collectionId, PDO::PARAM_INT);
            $own->bindValue(':uid', $userId, PDO::PARAM_INT);
            $own->execute();
            if ($own->fetchColumn() === false) {
                throw new RuntimeException('Koleksi tidak ditemukan atau bukan milik Anda.');
            }

            $chkItem = $pdo->prepare(
                'SELECT position FROM collection_items WHERE collection_id = :col_id AND comic_id = :comic_id LIMIT 1'
            );
            $chkItem->bindValue(':col_id', $collectionId, PDO::PARAM_INT);
            $chkItem->bindValue(':comic_id', $comicId, PDO::PARAM_INT);
            $chkItem->execute();

            $exists = $chkItem->fetchColumn() !== false;
            if ($exists) {
                $del = $pdo->prepare(
                    'DELETE FROM collection_items WHERE collection_id = :col_id AND comic_id = :comic_id'
                );
                $del->bindValue(':col_id', $collectionId, PDO::PARAM_INT);
                $del->bindValue(':comic_id', $comicId, PDO::PARAM_INT);
                $del->execute();
                $inCollection = false;
            } else {
                $chkComic = $pdo->prepare('SELECT id FROM comics WHERE id = :comic_id LIMIT 1');
                $chkComic->bindValue(':comic_id', $comicId, PDO::PARAM_INT);
                $chkComic->execute();
                if ($chkComic->fetchColumn() === false) {
                    throw new RuntimeException('Komik tidak ditemukan.');
                }

                $posStmt = $pdo->prepare(
                    'SELECT COALESCE(MAX(position), -1) + 1 FROM collection_items WHERE collection_id = :col_id'
                );
                $posStmt->bindValue(':col_id', $collectionId, PDO::PARAM_INT);
                $posStmt->execute();
                $nextPos = (int) $posStmt->fetchColumn();

                $ins = $pdo->prepare(
                    'INSERT INTO collection_items (collection_id, comic_id, position)
                     VALUES (:col_id, :comic_id, :pos)'
                );
                $ins->bindValue(':col_id', $collectionId, PDO::PARAM_INT);
                $ins->bindValue(':comic_id', $comicId, PDO::PARAM_INT);
                $ins->bindValue(':pos', $nextPos, PDO::PARAM_INT);
                $ins->execute();
                $inCollection = true;
            }

            $cntStmt = $pdo->prepare(
                'SELECT COUNT(*) FROM collection_items WHERE collection_id = :col_id'
            );
            $cntStmt->bindValue(':col_id', $collectionId, PDO::PARAM_INT);
            $cntStmt->execute();
            $itemCount = (int) $cntStmt->fetchColumn();

            $touch = $pdo->prepare('UPDATE collections SET updated_at = NOW() WHERE id = :col_id');
            $touch->bindValue(':col_id', $collectionId, PDO::PARAM_INT);
            $touch->execute();

            if ($startedTx) {
                $pdo->commit();
            }

            return array(
                'in_collection' => $inCollection,
                'item_count' => $itemCount,
            );
        } catch (Throwable $e) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function getUserCollectionsForComic(int $userId, int $comicId): array
    {
        if ($userId <= 0) {
            return array();
        }

        $pdo = db();
        $stmt = $pdo->prepare(
            'SELECT col.id, col.title, col.description, col.is_public, col.likes_count,
                    col.created_at, col.updated_at,
                    (SELECT COUNT(*) FROM collection_items ci_all WHERE ci_all.collection_id = col.id) AS item_count,
                    EXISTS (
                        SELECT 1 FROM collection_items ci_chk
                        WHERE ci_chk.collection_id = col.id AND ci_chk.comic_id = :comic_id
                    ) AS has_comic
             FROM collections col
             WHERE col.user_id = :uid
             ORDER BY col.updated_at DESC, col.id DESC'
        );
        $stmt->bindValue(':comic_id', max(0, $comicId), PDO::PARAM_INT);
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->execute();

        $out = array();
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out[] = array(
                'id' => (int) $row['id'],
                'title' => (string) $row['title'],
                'description' => (string) ($row['description'] ?? ''),
                'is_public' => ((int) $row['is_public']) === 1,
                'likes_count' => (int) $row['likes_count'],
                'item_count' => (int) $row['item_count'],
                'has_comic' => ((int) $row['has_comic']) === 1,
                'created_at' => (string) $row['created_at'],
                'updated_at' => (string) $row['updated_at'],
            );
        }

        return $out;
    }

    public static function toggleLike(int $collectionId, int $userId): array
    {
        if ($collectionId <= 0 || $userId <= 0) {
            throw new InvalidArgumentException('Parameter koleksi atau pengguna tidak valid.');
        }

        $pdo = db();
        $startedTx = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTx = true;
        }

        $ownerId = 0;
        $colTitle = '';
        $liked = false;
        $likesCount = 0;

        try {
            $colStmt = $pdo->prepare(
                'SELECT id, user_id, title, is_public FROM collections WHERE id = :id FOR UPDATE'
            );
            $colStmt->bindValue(':id', $collectionId, PDO::PARAM_INT);
            $colStmt->execute();
            $col = $colStmt->fetch(PDO::FETCH_ASSOC);

            if ($col === false) {
                throw new RuntimeException('Koleksi tidak ditemukan.');
            }

            $ownerId = (int) $col['user_id'];
            $colTitle = (string) $col['title'];
            if (((int) $col['is_public']) !== 1 && $ownerId !== $userId) {
                throw new RuntimeException('Koleksi privat tidak dapat disukai.');
            }

            $chk = $pdo->prepare(
                'SELECT 1 FROM collection_likes WHERE collection_id = :col_id AND user_id = :uid LIMIT 1'
            );
            $chk->bindValue(':col_id', $collectionId, PDO::PARAM_INT);
            $chk->bindValue(':uid', $userId, PDO::PARAM_INT);
            $chk->execute();

            if ($chk->fetchColumn() !== false) {
                $del = $pdo->prepare(
                    'DELETE FROM collection_likes WHERE collection_id = :col_id AND user_id = :uid'
                );
                $del->bindValue(':col_id', $collectionId, PDO::PARAM_INT);
                $del->bindValue(':uid', $userId, PDO::PARAM_INT);
                $del->execute();
                $liked = false;
            } else {
                $ins = $pdo->prepare(
                    'INSERT INTO collection_likes (collection_id, user_id) VALUES (:col_id, :uid)'
                );
                $ins->bindValue(':col_id', $collectionId, PDO::PARAM_INT);
                $ins->bindValue(':uid', $userId, PDO::PARAM_INT);
                $ins->execute();
                $liked = true;
            }

            $cntStmt = $pdo->prepare(
                'SELECT COUNT(*) FROM collection_likes WHERE collection_id = :col_id'
            );
            $cntStmt->bindValue(':col_id', $collectionId, PDO::PARAM_INT);
            $cntStmt->execute();
            $likesCount = (int) $cntStmt->fetchColumn();

            $upd = $pdo->prepare('UPDATE collections SET likes_count = :cnt WHERE id = :col_id');
            $upd->bindValue(':cnt', $likesCount, PDO::PARAM_INT);
            $upd->bindValue(':col_id', $collectionId, PDO::PARAM_INT);
            $upd->execute();

            if ($startedTx) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        if ($liked && $ownerId > 0 && $ownerId !== $userId) {
            $likerName = self::fetchUserDisplayName($userId);
            NotificationModel::notifyUser(
                $ownerId,
                'community',
                'Koleksi Disukai',
                $likerName . ' menyukai koleksi "' . $colTitle . '"',
                'collections.php?id=' . $collectionId
            );
        }

        return array(
            'liked' => $liked,
            'likes_count' => $likesCount,
        );
    }

    public static function listPublic(
        string $search = '',
        string $sort = 'popular',
        int $page = 1,
        int $perPage = 12
    ): array {
        $safePage = max(1, $page);
        $safePerPage = max(1, min(60, $perPage));
        $offset = ($safePage - 1) * $safePerPage;

        $where = array('col.is_public = 1');
        $params = array();

        $trimmedSearch = trim($search);
        if ($trimmedSearch !== '') {
            $pattern = '%' . self::escapeLike($trimmedSearch) . '%';
            $where[] = '(col.title LIKE :q1 OR col.description LIKE :q2 OR u.display_name LIKE :q3 OR u.username LIKE :q4)';
            $params[':q1'] = array($pattern, PDO::PARAM_STR);
            $params[':q2'] = array($pattern, PDO::PARAM_STR);
            $params[':q3'] = array($pattern, PDO::PARAM_STR);
            $params[':q4'] = array($pattern, PDO::PARAM_STR);
        }

        $whereSql = implode(' AND ', $where);
        $orderSql = self::buildPublicSortSql($sort);
        $pdo = db();

        $cntStmt = $pdo->prepare(
            'SELECT COUNT(*)
             FROM collections col
             INNER JOIN users u ON u.id = col.user_id
             WHERE ' . $whereSql
        );
        self::bindParams($cntStmt, $params);
        $cntStmt->execute();
        $total = (int) $cntStmt->fetchColumn();

        if ($total === 0) {
            return self::buildPageResult(array(), 0, $safePage, $safePerPage);
        }

        $sql = 'SELECT col.id, col.user_id, col.title, col.description, col.is_public,
                       col.likes_count, col.created_at, col.updated_at,
                       u.username AS owner_username, u.display_name AS owner_display_name,
                       u.avatar_path AS owner_avatar_path,
                       (SELECT COUNT(*) FROM collection_items ci WHERE ci.collection_id = col.id) AS item_count
                FROM collections col
                INNER JOIN users u ON u.id = col.user_id
                WHERE ' . $whereSql . '
                ORDER BY ' . $orderSql . '
                LIMIT :lim OFFSET :off';

        $stmt = $pdo->prepare($sql);
        self::bindParams($stmt, $params);
        $stmt->bindValue(':lim', $safePerPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $items = self::hydrateCollectionCards($rows);

        return self::buildPageResult($items, $total, $safePage, $safePerPage);
    }

    public static function listByUser(int $userId, string $tab = 'mine', string $search = ''): array
    {
        if ($userId <= 0) {
            return array();
        }

        $cleanTab = strtolower(trim($tab)) === 'liked' ? 'liked' : 'mine';
        $where = array();
        $params = array();
        $joinSql = '';

        if ($cleanTab === 'liked') {
            $joinSql = 'INNER JOIN collection_likes cl ON cl.collection_id = col.id AND cl.user_id = :uid_like';
            $params[':uid_like'] = array($userId, PDO::PARAM_INT);
            $where[] = '(col.is_public = 1 OR col.user_id = :uid_owner)';
            $params[':uid_owner'] = array($userId, PDO::PARAM_INT);
            $orderSql = 'cl.created_at DESC, col.id DESC';
        } else {
            $where[] = 'col.user_id = :uid_mine';
            $params[':uid_mine'] = array($userId, PDO::PARAM_INT);
            $orderSql = 'col.updated_at DESC, col.id DESC';
        }

        $trimmedSearch = trim($search);
        if ($trimmedSearch !== '') {
            $pattern = '%' . self::escapeLike($trimmedSearch) . '%';
            $where[] = '(col.title LIKE :q1 OR col.description LIKE :q2)';
            $params[':q1'] = array($pattern, PDO::PARAM_STR);
            $params[':q2'] = array($pattern, PDO::PARAM_STR);
        }

        $sql = 'SELECT col.id, col.user_id, col.title, col.description, col.is_public,
                       col.likes_count, col.created_at, col.updated_at,
                       u.username AS owner_username, u.display_name AS owner_display_name,
                       u.avatar_path AS owner_avatar_path,
                       (SELECT COUNT(*) FROM collection_items ci WHERE ci.collection_id = col.id) AS item_count
                FROM collections col
                INNER JOIN users u ON u.id = col.user_id
                ' . $joinSql . '
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY ' . $orderSql;

        $stmt = db()->prepare($sql);
        self::bindParams($stmt, $params);
        $stmt->execute();

        return self::hydrateCollectionCards($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public static function getDetail(int $collectionId, ?int $viewerId = null): ?array
    {
        if ($collectionId <= 0) {
            return null;
        }

        $pdo = db();
        $stmt = $pdo->prepare(
            'SELECT col.id, col.user_id, col.title, col.description, col.is_public,
                    col.likes_count, col.created_at, col.updated_at,
                    u.username AS owner_username, u.display_name AS owner_display_name,
                    u.avatar_path AS owner_avatar_path
             FROM collections col
             INNER JOIN users u ON u.id = col.user_id
             WHERE col.id = :id
             LIMIT 1'
        );
        $stmt->bindValue(':id', $collectionId, PDO::PARAM_INT);
        $stmt->execute();
        $col = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($col === false) {
            return null;
        }

        $ownerId = (int) $col['user_id'];
        $isOwner = ($viewerId !== null && $viewerId > 0 && $viewerId === $ownerId);
        $isPublic = ((int) $col['is_public']) === 1;

        if (!$isPublic && !$isOwner) {
            return null;
        }

        $items = self::fetchDetailItems($collectionId);
        $stats = self::computeCompositionStats($items);

        $previewCovers = array();
        foreach ($items as $item) {
            if ($item['cover_path'] !== '' && count($previewCovers) < 4) {
                $previewCovers[] = $item['cover_path'];
            }
        }

        $likedByViewer = false;
        if ($viewerId !== null && $viewerId > 0) {
            $likeStmt = $pdo->prepare(
                'SELECT 1 FROM collection_likes WHERE collection_id = :col_id AND user_id = :uid LIMIT 1'
            );
            $likeStmt->bindValue(':col_id', $collectionId, PDO::PARAM_INT);
            $likeStmt->bindValue(':uid', $viewerId, PDO::PARAM_INT);
            $likeStmt->execute();
            $likedByViewer = $likeStmt->fetchColumn() !== false;
        }

        return array(
            'id' => (int) $col['id'],
            'user_id' => $ownerId,
            'title' => (string) $col['title'],
            'description' => (string) ($col['description'] ?? ''),
            'is_public' => $isPublic,
            'likes_count' => (int) $col['likes_count'],
            'item_count' => count($items),
            'created_at' => (string) $col['created_at'],
            'updated_at' => (string) $col['updated_at'],
            'owner_username' => (string) $col['owner_username'],
            'owner_display_name' => (string) $col['owner_display_name'],
            'owner_avatar_path' => (string) $col['owner_avatar_path'],
            'preview_covers' => $previewCovers,
            'items' => $items,
            'stats' => $stats,
            'liked_by_viewer' => $likedByViewer,
            'is_owner' => $isOwner,
        );
    }

    private static function fetchDetailItems(int $collectionId): array
    {
        $pdo = db();
        $stmt = $pdo->prepare(
            'SELECT c.id AS comic_id, c.slug, c.title, c.cover_path, c.type, c.status,
                    c.avg_rating, c.release_year, ci.position, ci.added_at
             FROM collection_items ci
             INNER JOIN comics c ON c.id = ci.comic_id
             WHERE ci.collection_id = :col_id
             ORDER BY ci.position ASC, ci.added_at DESC, ci.comic_id DESC'
        );
        $stmt->bindValue(':col_id', $collectionId, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) === 0) {
            return array();
        }

        $comicIds = array();
        foreach ($rows as $row) {
            $comicIds[] = (int) $row['comic_id'];
        }

        $genresByComic = self::fetchComicTaxonomy($comicIds, 'comic_genres', 'genres', 'genre_id');
        $tagsByComic = self::fetchComicTaxonomy($comicIds, 'comic_tags', 'tags', 'tag_id');

        $items = array();
        foreach ($rows as $row) {
            $cid = (int) $row['comic_id'];
            $items[] = array(
                'comic_id' => $cid,
                'slug' => (string) $row['slug'],
                'title' => (string) $row['title'],
                'cover_path' => (string) $row['cover_path'],
                'type' => (string) $row['type'],
                'status' => (string) $row['status'],
                'avg_rating' => (float) $row['avg_rating'],
                'release_year' => $row['release_year'] !== null ? (int) $row['release_year'] : null,
                'position' => (int) $row['position'],
                'added_at' => (string) $row['added_at'],
                'genres' => $genresByComic[$cid] ?? array(),
                'tags' => $tagsByComic[$cid] ?? array(),
            );
        }

        return $items;
    }

    private static function fetchComicTaxonomy(
        array $comicIds,
        string $pivotTable,
        string $taxTable,
        string $fkColumn
    ): array {
        $allowed = array(
            'comic_genres' => array('genres', 'genre_id'),
            'comic_tags' => array('tags', 'tag_id'),
        );
        if (!isset($allowed[$pivotTable]) || $allowed[$pivotTable] !== array($taxTable, $fkColumn)) {
            return array();
        }

        $uniqueIds = array_values(array_unique(array_filter(array_map('intval', $comicIds))));
        if (count($uniqueIds) === 0) {
            return array();
        }

        $placeholders = array();
        $params = array();
        foreach ($uniqueIds as $idx => $cid) {
            $key = ':cid_' . $idx;
            $placeholders[] = $key;
            $params[$key] = array($cid, PDO::PARAM_INT);
        }

        $sql = 'SELECT p.comic_id, t.name, t.slug
                FROM ' . $pivotTable . ' p
                INNER JOIN ' . $taxTable . ' t ON t.id = p.' . $fkColumn . '
                WHERE p.comic_id IN (' . implode(', ', $placeholders) . ')
                ORDER BY t.name ASC';

        $stmt = db()->prepare($sql);
        self::bindParams($stmt, $params);
        $stmt->execute();

        $map = array();
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $cid = (int) $row['comic_id'];
            if (!isset($map[$cid])) {
                $map[$cid] = array();
            }
            $map[$cid][] = array(
                'name' => (string) $row['name'],
                'slug' => (string) $row['slug'],
            );
        }

        return $map;
    }

    private static function computeCompositionStats(array $items): array
    {
        $types = array();
        $genreMap = array();
        $tagMap = array();

        foreach ($items as $item) {
            $type = (string) $item['type'];
            $types[$type] = ($types[$type] ?? 0) + 1;

            foreach ($item['genres'] as $genre) {
                $slug = (string) $genre['slug'];
                if (!isset($genreMap[$slug])) {
                    $genreMap[$slug] = array(
                        'name' => (string) $genre['name'],
                        'slug' => $slug,
                        'count' => 0,
                    );
                }
                $genreMap[$slug]['count']++;
            }

            foreach ($item['tags'] as $tag) {
                $slug = (string) $tag['slug'];
                if (!isset($tagMap[$slug])) {
                    $tagMap[$slug] = array(
                        'name' => (string) $tag['name'],
                        'slug' => $slug,
                        'count' => 0,
                    );
                }
                $tagMap[$slug]['count']++;
            }
        }

        arsort($types);

        $sortTax = static function (array $a, array $b): int {
            if ($b['count'] !== $a['count']) {
                return $b['count'] <=> $a['count'];
            }
            return strcmp($a['name'], $b['name']);
        };

        $mainGenres = array_values($genreMap);
        usort($mainGenres, $sortTax);
        $mainGenres = array_slice($mainGenres, 0, 6);

        $mainTags = array_values($tagMap);
        usort($mainTags, $sortTax);
        $mainTags = array_slice($mainTags, 0, 6);

        return array(
            'total_items' => count($items),
            'types' => $types,
            'main_genres' => $mainGenres,
            'main_tags' => $mainTags,
        );
    }

    private static function hydrateCollectionCards(array $rows): array
    {
        if (count($rows) === 0) {
            return array();
        }

        $colIds = array();
        foreach ($rows as $row) {
            $colIds[] = (int) $row['id'];
        }

        $coversByCol = self::fetchPreviewCovers($colIds);
        $items = array();
        foreach ($rows as $row) {
            $cid = (int) $row['id'];
            $items[] = array(
                'id' => $cid,
                'user_id' => (int) $row['user_id'],
                'title' => (string) $row['title'],
                'description' => (string) ($row['description'] ?? ''),
                'is_public' => ((int) $row['is_public']) === 1,
                'likes_count' => (int) $row['likes_count'],
                'item_count' => (int) $row['item_count'],
                'owner_username' => (string) $row['owner_username'],
                'owner_display_name' => (string) $row['owner_display_name'],
                'owner_avatar_path' => (string) $row['owner_avatar_path'],
                'preview_covers' => $coversByCol[$cid] ?? array(),
                'created_at' => (string) $row['created_at'],
                'updated_at' => (string) $row['updated_at'],
            );
        }

        return $items;
    }

    private static function fetchPreviewCovers(array $collectionIds): array
    {
        $uniqueIds = array_values(array_unique(array_filter(array_map('intval', $collectionIds))));
        if (count($uniqueIds) === 0) {
            return array();
        }

        $placeholders = array();
        $params = array();
        foreach ($uniqueIds as $idx => $cid) {
            $key = ':col_' . $idx;
            $placeholders[] = $key;
            $params[$key] = array($cid, PDO::PARAM_INT);
        }

        $sql = 'SELECT ci.collection_id, c.cover_path
                FROM collection_items ci
                INNER JOIN comics c ON c.id = ci.comic_id
                WHERE ci.collection_id IN (' . implode(', ', $placeholders) . ')
                ORDER BY ci.collection_id ASC, ci.position ASC, ci.added_at DESC, ci.comic_id DESC';

        $stmt = db()->prepare($sql);
        self::bindParams($stmt, $params);
        $stmt->execute();

        $map = array();
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $cid = (int) $row['collection_id'];
            $cover = trim((string) $row['cover_path']);
            if ($cover === '') {
                continue;
            }
            if (!isset($map[$cid])) {
                $map[$cid] = array();
            }
            if (count($map[$cid]) < 4) {
                $map[$cid][] = $cover;
            }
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

    private static function buildPublicSortSql(string $sort): string
    {
        $key = strtolower(trim($sort));
        if ($key === 'latest' || $key === 'newest') {
            return 'col.created_at DESC, col.id DESC';
        }
        if ($key === 'updated') {
            return 'col.updated_at DESC, col.id DESC';
        }
        if ($key === 'items') {
            return 'item_count DESC, col.likes_count DESC, col.id DESC';
        }

        return 'col.likes_count DESC, item_count DESC, col.created_at DESC, col.id DESC';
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
