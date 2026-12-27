<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/helpers.php';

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

    public const TIERS = array('common', 'uncommon', 'rare', 'epic');

    public const COMIC_TYPES = array(
        'manga' => 'Manga',
        'manhwa' => 'Manhwa',
        'manhua' => 'Manhua',
        'other' => 'Lainnya',
    );

    public const CONDITION_TYPES = array(
        'comics_read_genre' => array(
            'label' => 'Baca minimal X judul bergenre tertentu',
            'target' => 'genre',
        ),
        'chapters_read_genre' => array(
            'label' => 'Baca minimal X bab bergenre tertentu',
            'target' => 'genre',
        ),
        'comics_read_type' => array(
            'label' => 'Baca minimal X judul bertipe tertentu',
            'target' => 'comic_type',
        ),
        'chapters_read' => array(
            'label' => 'Baca minimal X bab komik (semua genre)',
            'target' => 'none',
        ),
        'bookmarks_total' => array(
            'label' => 'Simpan/ikuti minimal X judul komik',
            'target' => 'none',
        ),
        'bookmarks_type' => array(
            'label' => 'Simpan minimal X judul bertipe tertentu',
            'target' => 'comic_type',
        ),
        'bookmarks_genre' => array(
            'label' => 'Simpan minimal X judul bergenre tertentu',
            'target' => 'genre',
        ),
        'reviews_total' => array(
            'label' => 'Tulis minimal X ulasan komik',
            'target' => 'none',
        ),
        'posts_total' => array(
            'label' => 'Buat minimal X postingan komunitas',
            'target' => 'none',
        ),
        'comments_total' => array(
            'label' => 'Tulis minimal X komentar publik',
            'target' => 'none',
        ),
        'community_activity' => array(
            'label' => 'Buat 1 postingan ATAU X komentar publik',
            'target' => 'none',
        ),
        'iro_xp_min' => array(
            'label' => 'Capai minimal X Iro XP',
            'target' => 'none',
        ),
        'account_active' => array(
            'label' => 'Akun pembaca terdaftar aktif',
            'target' => 'none',
        ),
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

    public static function describeMission(array $mission): string
    {
        $type = (string) ($mission['condition_type'] ?? '');
        $threshold = max(1, (int) ($mission['threshold'] ?? 1));
        $target = trim((string) ($mission['condition_target'] ?? ''));
        $targetLabel = trim((string) ($mission['target_label'] ?? ''));

        if ($targetLabel === '' && $target !== '') {
            if (isset(self::COMIC_TYPES[$target])) {
                $targetLabel = self::COMIC_TYPES[$target];
            } else {
                $targetLabel = ucwords(str_replace('-', ' ', $target));
            }
        }

        switch ($type) {
            case 'comics_read_genre':
                return 'Baca minimal ' . $threshold . ' judul komik bergenre ' . $targetLabel;
            case 'chapters_read_genre':
                return 'Baca minimal ' . $threshold . ' bab komik bergenre ' . $targetLabel;
            case 'comics_read_type':
                return 'Baca minimal ' . $threshold . ' judul bertipe ' . $targetLabel;
            case 'chapters_read':
                return 'Baca minimal ' . $threshold . ' bab komik';
            case 'bookmarks_total':
                return 'Simpan minimal ' . $threshold . ' judul komik ke pustaka';
            case 'bookmarks_type':
                return 'Simpan minimal ' . $threshold . ' judul bertipe ' . $targetLabel;
            case 'bookmarks_genre':
                return 'Simpan minimal ' . $threshold . ' judul bergenre ' . $targetLabel;
            case 'reviews_total':
                return 'Tulis minimal ' . $threshold . ' ulasan komik';
            case 'posts_total':
                return 'Buat minimal ' . $threshold . ' postingan komunitas';
            case 'comments_total':
                return 'Tulis minimal ' . $threshold . ' komentar publik';
            case 'community_activity':
                return 'Buat minimal 1 postingan komunitas atau ' . $threshold . ' komentar publik';
            case 'iro_xp_min':
                return 'Capai minimal ' . $threshold . ' Iro XP';
            case 'account_active':
                return 'Aktif sebagai pembaca terdaftar di Iro Komik';
            default:
                return 'Selesaikan syarat misi gelar';
        }
    }

    public static function listMissions(bool $activeOnly = false): array
    {
        $pdo = db();
        $where = $activeOnly ? ' WHERE m.is_active = 1' : '';
        $sql = 'SELECT m.id, m.code, m.label, m.description, m.tier, m.condition_type,'
            . ' m.condition_target, m.threshold, m.is_active, m.created_by, m.created_at, m.updated_at,'
            . ' g.name AS genre_name,'
            . ' COALESCE(ut.unlocked_count, 0) AS unlocked_count'
            . ' FROM title_missions m'
            . ' LEFT JOIN genres g ON g.slug = m.condition_target'
            . ' LEFT JOIN (SELECT code, COUNT(*) AS unlocked_count FROM user_titles GROUP BY code) ut ON ut.code = m.code'
            . $where
            . ' ORDER BY m.is_active DESC, m.id ASC';

        $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        $items = array();

        foreach ($rows as $row) {
            $items[] = self::normalizeMissionRow($row);
        }

        return $items;
    }

    public static function getMissionById(int $missionId): ?array
    {
        if ($missionId <= 0) {
            return null;
        }

        $pdo = db();
        $stmt = $pdo->prepare(
            'SELECT m.id, m.code, m.label, m.description, m.tier, m.condition_type,'
            . ' m.condition_target, m.threshold, m.is_active, m.created_by, m.created_at, m.updated_at,'
            . ' g.name AS genre_name,'
            . ' (SELECT COUNT(*) FROM user_titles ut WHERE ut.code = m.code) AS unlocked_count'
            . ' FROM title_missions m'
            . ' LEFT JOIN genres g ON g.slug = m.condition_target'
            . ' WHERE m.id = :id'
            . ' LIMIT 1'
        );
        $stmt->bindValue(':id', $missionId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? self::normalizeMissionRow($row) : null;
    }

    public static function saveMission(array $actorAdmin, array $data, ?int $missionId = null): int
    {
        $actorId = self::assertSuperAdmin($actorAdmin);
        $pdo = db();

        $label = self::limitText((string) ($data['label'] ?? ''), 100);
        if ($label === '') {
            throw new InvalidArgumentException('Nama gelar wajib diisi.');
        }

        $tier = strtolower(trim((string) ($data['tier'] ?? 'common')));
        if (!in_array($tier, self::TIERS, true)) {
            throw new InvalidArgumentException('Tier gelar tidak valid.');
        }

        $condType = strtolower(trim((string) ($data['condition_type'] ?? '')));
        if (!isset(self::CONDITION_TYPES[$condType])) {
            throw new InvalidArgumentException('Jenis syarat misi tidak valid.');
        }

        $targetKind = (string) self::CONDITION_TYPES[$condType]['target'];
        $target = '';
        $targetLabel = '';

        if ($targetKind === 'genre') {
            $rawGenre = strtolower(trim((string) ($data['condition_target_genre'] ?? ($data['condition_target'] ?? ''))));
            if ($rawGenre === '') {
                throw new InvalidArgumentException('Pilih genre target untuk misi berbasis genre.');
            }
            $gStmt = $pdo->prepare('SELECT slug, name FROM genres WHERE slug = :slug LIMIT 1');
            $gStmt->bindValue(':slug', $rawGenre, PDO::PARAM_STR);
            $gStmt->execute();
            $gRow = $gStmt->fetch(PDO::FETCH_ASSOC);
            if ($gRow === false) {
                throw new InvalidArgumentException('Genre target tidak ditemukan di database.');
            }
            $target = (string) $gRow['slug'];
            $targetLabel = (string) $gRow['name'];
        } elseif ($targetKind === 'comic_type') {
            $rawType = strtolower(trim((string) ($data['condition_target_type'] ?? ($data['condition_target'] ?? ''))));
            if (!isset(self::COMIC_TYPES[$rawType])) {
                throw new InvalidArgumentException('Pilih tipe komik yang valid (Manga/Manhwa/Manhua/Lainnya).');
            }
            $target = $rawType;
            $targetLabel = self::COMIC_TYPES[$rawType];
        }

        $threshold = (int) ($data['threshold'] ?? 1);
        if ($condType === 'account_active') {
            $threshold = 1;
        } elseif ($threshold < 1 || $threshold > 100000) {
            throw new InvalidArgumentException('Target minimal harus antara 1 sampai 100.000.');
        }

        $isActive = !empty($data['is_active']) ? 1 : 0;

        $description = self::limitText((string) ($data['description'] ?? ''), 255);
        if ($description === '') {
            $description = self::describeMission(array(
                'condition_type' => $condType,
                'condition_target' => $target,
                'target_label' => $targetLabel,
                'threshold' => $threshold,
            )) . '.';
        }

        $rawCode = strtolower(trim((string) ($data['code'] ?? '')));
        $editId = ($missionId !== null && $missionId > 0) ? $missionId : 0;

        $oldMission = null;
        if ($editId > 0) {
            $oldMission = self::getMissionById($editId);
            if ($oldMission === null) {
                throw new RuntimeException('Misi gelar tidak ditemukan.', 404);
            }
        }

        if ($rawCode !== '') {
            $cleanCode = preg_replace('/[^a-z0-9_]+/', '_', $rawCode);
            $cleanCode = is_string($cleanCode) ? trim($cleanCode, '_') : '';
            $cleanCode = substr($cleanCode, 0, 64);
            if (strlen($cleanCode) < 2) {
                throw new InvalidArgumentException('Kode misi minimal 2 karakter (huruf kecil, angka, atau underscore).');
            }
            $chk = $pdo->prepare('SELECT id FROM title_missions WHERE code = :code AND id <> :eid LIMIT 1');
            $chk->bindValue(':code', $cleanCode, PDO::PARAM_STR);
            $chk->bindValue(':eid', $editId, PDO::PARAM_INT);
            $chk->execute();
            if ($chk->fetchColumn() !== false) {
                throw new InvalidArgumentException('Kode misi "' . $cleanCode . '" sudah digunakan.');
            }
            $code = $cleanCode;
        } elseif ($oldMission !== null) {
            $code = (string) $oldMission['code'];
        } else {
            $code = self::generateUniqueMissionCode($pdo, $label);
        }

        $pdo->beginTransaction();
        try {
            if ($editId > 0 && $oldMission !== null) {
                $upd = $pdo->prepare(
                    'UPDATE title_missions
                     SET code = :code, label = :label, description = :description, tier = :tier,
                         condition_type = :ctype, condition_target = :ctarget, threshold = :threshold,
                         is_active = :active
                     WHERE id = :id'
                );
                $upd->bindValue(':code', $code, PDO::PARAM_STR);
                $upd->bindValue(':label', $label, PDO::PARAM_STR);
                $upd->bindValue(':description', $description, PDO::PARAM_STR);
                $upd->bindValue(':tier', $tier, PDO::PARAM_STR);
                $upd->bindValue(':ctype', $condType, PDO::PARAM_STR);
                $upd->bindValue(':ctarget', $target, PDO::PARAM_STR);
                $upd->bindValue(':threshold', $threshold, PDO::PARAM_INT);
                $upd->bindValue(':active', $isActive, PDO::PARAM_INT);
                $upd->bindValue(':id', $editId, PDO::PARAM_INT);
                $upd->execute();

                $syncUt = $pdo->prepare(
                    'UPDATE IGNORE user_titles SET code = :new_code, label = :label, tier = :tier WHERE code = :old_code'
                );
                $syncUt->bindValue(':new_code', $code, PDO::PARAM_STR);
                $syncUt->bindValue(':label', $label, PDO::PARAM_STR);
                $syncUt->bindValue(':tier', $tier, PDO::PARAM_STR);
                $syncUt->bindValue(':old_code', (string) $oldMission['code'], PDO::PARAM_STR);
                $syncUt->execute();

                $pdo->commit();
                return $editId;
            }

            $ins = $pdo->prepare(
                'INSERT INTO title_missions (
                    code, label, description, tier, condition_type, condition_target, threshold, is_active, created_by
                ) VALUES (
                    :code, :label, :description, :tier, :ctype, :ctarget, :threshold, :active, :creator
                )'
            );
            $ins->bindValue(':code', $code, PDO::PARAM_STR);
            $ins->bindValue(':label', $label, PDO::PARAM_STR);
            $ins->bindValue(':description', $description, PDO::PARAM_STR);
            $ins->bindValue(':tier', $tier, PDO::PARAM_STR);
            $ins->bindValue(':ctype', $condType, PDO::PARAM_STR);
            $ins->bindValue(':ctarget', $target, PDO::PARAM_STR);
            $ins->bindValue(':threshold', $threshold, PDO::PARAM_INT);
            $ins->bindValue(':active', $isActive, PDO::PARAM_INT);
            $ins->bindValue(':creator', $actorId, PDO::PARAM_INT);
            $ins->execute();

            $newId = (int) $pdo->lastInsertId();
            $pdo->commit();
            return $newId;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function toggleMission(array $actorAdmin, int $missionId): bool
    {
        self::assertSuperAdmin($actorAdmin);
        if ($missionId <= 0) {
            return false;
        }

        $pdo = db();
        $stmt = $pdo->prepare('UPDATE title_missions SET is_active = IF(is_active = 1, 0, 1) WHERE id = :id');
        $stmt->bindValue(':id', $missionId, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->rowCount() > 0;
    }

    public static function deleteMission(array $actorAdmin, int $missionId): bool
    {
        self::assertSuperAdmin($actorAdmin);
        if ($missionId <= 0) {
            return false;
        }

        $pdo = db();
        $stmt = $pdo->prepare('DELETE FROM title_missions WHERE id = :id');
        $stmt->bindValue(':id', $missionId, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->rowCount() > 0;
    }

    public static function syncTitles(int $userId): array
    {
        if ($userId <= 0) {
            return array();
        }

        $pdo = db();
        $userStmt = $pdo->prepare('SELECT id, status, iro_xp FROM users WHERE id = :id LIMIT 1');
        $userStmt->bindValue(':id', $userId, PDO::PARAM_INT);
        $userStmt->execute();
        $user = $userStmt->fetch(PDO::FETCH_ASSOC);

        if ($user === false) {
            return array();
        }

        $missions = self::listMissions(true);
        if (count($missions) > 0) {
            $metrics = self::fetchUserMissionMetrics(
                $pdo,
                $userId,
                (string) $user['status'],
                (int) $user['iro_xp'],
                $missions
            );

            $toUnlock = array();
            foreach ($missions as $mission) {
                $eval = self::evaluateMissionProgress($mission, $metrics);
                if ($eval['met']) {
                    $toUnlock[] = $mission;
                }
            }

            if (count($toUnlock) > 0) {
                $ins = $pdo->prepare(
                    'INSERT IGNORE INTO user_titles (user_id, code, label, tier, unlocked_at)
                     VALUES (:uid, :code, :label, :tier, NOW())'
                );
                foreach ($toUnlock as $mission) {
                    $ins->bindValue(':uid', $userId, PDO::PARAM_INT);
                    $ins->bindValue(':code', (string) $mission['code'], PDO::PARAM_STR);
                    $ins->bindValue(':label', (string) $mission['label'], PDO::PARAM_STR);
                    $ins->bindValue(':tier', (string) $mission['tier'], PDO::PARAM_STR);
                    $ins->execute();
                }
            }
        }

        return self::fetchUserTitles($pdo, $userId);
    }

    public static function getUserMissionProgress(int $userId): array
    {
        if ($userId <= 0) {
            return array();
        }

        $pdo = db();
        $userStmt = $pdo->prepare('SELECT id, status, iro_xp FROM users WHERE id = :id LIMIT 1');
        $userStmt->bindValue(':id', $userId, PDO::PARAM_INT);
        $userStmt->execute();
        $user = $userStmt->fetch(PDO::FETCH_ASSOC);

        if ($user === false) {
            return array();
        }

        $missions = self::listMissions(true);
        if (count($missions) === 0) {
            return array();
        }

        $metrics = self::fetchUserMissionMetrics(
            $pdo,
            $userId,
            (string) $user['status'],
            (int) $user['iro_xp'],
            $missions
        );

        $unlockedMap = array();
        foreach (self::fetchUserTitles($pdo, $userId) as $ut) {
            $unlockedMap[(string) $ut['code']] = (string) $ut['unlocked_at'];
        }

        $result = array();
        foreach ($missions as $mission) {
            $eval = self::evaluateMissionProgress($mission, $metrics);
            $code = (string) $mission['code'];
            $isUnlocked = isset($unlockedMap[$code]);

            $result[] = array(
                'id' => (int) $mission['id'],
                'code' => $code,
                'label' => (string) $mission['label'],
                'description' => (string) $mission['description'],
                'requirement_text' => (string) $mission['requirement_text'],
                'tier' => (string) $mission['tier'],
                'condition_type' => (string) $mission['condition_type'],
                'condition_target' => (string) $mission['condition_target'],
                'target_label' => (string) $mission['target_label'],
                'current_value' => $isUnlocked ? max($eval['current'], $eval['threshold']) : $eval['current'],
                'threshold' => $eval['threshold'],
                'progress_percent' => $isUnlocked ? 100.0 : $eval['percent'],
                'is_unlocked' => $isUnlocked,
                'unlocked_at' => $isUnlocked ? $unlockedMap[$code] : null,
            );
        }

        return $result;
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

    private static function assertSuperAdmin(array $actorAdmin): int
    {
        $id = (int) ($actorAdmin['id'] ?? 0);
        $role = (string) ($actorAdmin['role'] ?? '');
        $status = (string) ($actorAdmin['status'] ?? '');

        if ($id <= 0 || $role !== 'super_admin' || $status !== 'active') {
            throw new RuntimeException('Akses ditolak: pengelolaan misi gelar khusus Super Admin.', 403);
        }

        return $id;
    }

    private static function normalizeMissionRow(array $row): array
    {
        $condType = (string) $row['condition_type'];
        $target = (string) ($row['condition_target'] ?? '');
        $targetLabel = '';

        if ($target !== '') {
            if (isset($row['genre_name']) && is_string($row['genre_name']) && $row['genre_name'] !== '') {
                $targetLabel = $row['genre_name'];
            } elseif (isset(self::COMIC_TYPES[$target])) {
                $targetLabel = self::COMIC_TYPES[$target];
            } else {
                $targetLabel = ucwords(str_replace('-', ' ', $target));
            }
        }

        $normalized = array(
            'id' => (int) $row['id'],
            'code' => (string) $row['code'],
            'label' => (string) $row['label'],
            'description' => (string) ($row['description'] ?? ''),
            'tier' => (string) $row['tier'],
            'condition_type' => $condType,
            'condition_target' => $target,
            'target_label' => $targetLabel,
            'threshold' => max(1, (int) $row['threshold']),
            'is_active' => ((int) $row['is_active']) === 1,
            'created_by' => $row['created_by'] !== null ? (int) $row['created_by'] : null,
            'unlocked_count' => isset($row['unlocked_count']) ? (int) $row['unlocked_count'] : 0,
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        );
        $normalized['requirement_text'] = self::describeMission($normalized);

        return $normalized;
    }

    private static function generateUniqueMissionCode(PDO $pdo, string $label): string
    {
        $base = str_replace('-', '_', slugify($label));
        $base = preg_replace('/[^a-z0-9_]+/', '_', $base);
        $base = is_string($base) ? trim($base, '_') : '';
        if (strlen($base) < 2) {
            $base = 'gelar';
        }
        $base = substr($base, 0, 54);
        $candidate = $base;
        $counter = 2;

        while (true) {
            $stmt = $pdo->prepare('SELECT id FROM title_missions WHERE code = :code LIMIT 1');
            $stmt->bindValue(':code', $candidate, PDO::PARAM_STR);
            $stmt->execute();
            if ($stmt->fetchColumn() === false) {
                return $candidate;
            }
            $candidate = $base . '_' . $counter;
            $counter++;
            if ($counter > 500) {
                return $base . '_' . bin2hex(random_bytes(3));
            }
        }
    }

    private static function fetchUserMissionMetrics(
        PDO $pdo,
        int $userId,
        string $userStatus,
        int $userXp,
        array $missions
    ): array {
        $needed = array();
        foreach ($missions as $m) {
            $needed[(string) $m['condition_type']] = true;
        }

        $base = self::fetchUserActivityCounts($pdo, $userId);
        $metrics = array(
            'status' => $userStatus,
            'iro_xp' => $userXp,
            'bookmarks' => $base['bookmarks'],
            'reviews' => $base['reviews'],
            'posts' => $base['posts'],
            'comments' => $base['comments'],
            'chapters_read' => $base['chapters_read'],
            'comics_read_by_genre' => array(),
            'chapters_read_by_genre' => array(),
            'comics_read_by_type' => array(),
            'bookmarks_by_type' => array(),
            'bookmarks_by_genre' => array(),
        );

        if (isset($needed['comics_read_genre'])) {
            $metrics['comics_read_by_genre'] = self::groupedCountMap(
                $pdo,
                'SELECT g.slug AS k, COUNT(DISTINCT rh.comic_id) AS cnt'
                . ' FROM reading_history rh'
                . ' INNER JOIN comic_genres cg ON cg.comic_id = rh.comic_id'
                . ' INNER JOIN genres g ON g.id = cg.genre_id'
                . ' WHERE rh.user_id = :uid'
                . ' GROUP BY g.slug',
                $userId
            );
        }

        if (isset($needed['chapters_read_genre'])) {
            $metrics['chapters_read_by_genre'] = self::groupedCountMap(
                $pdo,
                'SELECT g.slug AS k, COUNT(rh.chapter_id) AS cnt'
                . ' FROM reading_history rh'
                . ' INNER JOIN comic_genres cg ON cg.comic_id = rh.comic_id'
                . ' INNER JOIN genres g ON g.id = cg.genre_id'
                . ' WHERE rh.user_id = :uid'
                . ' GROUP BY g.slug',
                $userId
            );
        }

        if (isset($needed['comics_read_type'])) {
            $metrics['comics_read_by_type'] = self::groupedCountMap(
                $pdo,
                'SELECT c.type AS k, COUNT(DISTINCT rh.comic_id) AS cnt'
                . ' FROM reading_history rh'
                . ' INNER JOIN comics c ON c.id = rh.comic_id'
                . ' WHERE rh.user_id = :uid'
                . ' GROUP BY c.type',
                $userId
            );
        }

        if (isset($needed['bookmarks_type'])) {
            $metrics['bookmarks_by_type'] = self::groupedCountMap(
                $pdo,
                'SELECT c.type AS k, COUNT(*) AS cnt'
                . ' FROM user_follows uf'
                . ' INNER JOIN comics c ON c.id = uf.comic_id'
                . ' WHERE uf.user_id = :uid'
                . ' GROUP BY c.type',
                $userId
            );
        }

        if (isset($needed['bookmarks_genre'])) {
            $metrics['bookmarks_by_genre'] = self::groupedCountMap(
                $pdo,
                'SELECT g.slug AS k, COUNT(DISTINCT uf.comic_id) AS cnt'
                . ' FROM user_follows uf'
                . ' INNER JOIN comic_genres cg ON cg.comic_id = uf.comic_id'
                . ' INNER JOIN genres g ON g.id = cg.genre_id'
                . ' WHERE uf.user_id = :uid'
                . ' GROUP BY g.slug',
                $userId
            );
        }

        return $metrics;
    }

    private static function evaluateMissionProgress(array $mission, array $metrics): array
    {
        $type = (string) $mission['condition_type'];
        $target = strtolower((string) ($mission['condition_target'] ?? ''));
        $threshold = max(1, (int) $mission['threshold']);
        $current = 0;
        $met = false;

        switch ($type) {
            case 'account_active':
                $threshold = 1;
                $met = ((string) $metrics['status']) === 'active';
                $current = $met ? 1 : 0;
                break;
            case 'chapters_read':
                $current = (int) $metrics['chapters_read'];
                $met = $current >= $threshold;
                break;
            case 'comics_read_genre':
                $current = (int) ($metrics['comics_read_by_genre'][$target] ?? 0);
                $met = $current >= $threshold;
                break;
            case 'chapters_read_genre':
                $current = (int) ($metrics['chapters_read_by_genre'][$target] ?? 0);
                $met = $current >= $threshold;
                break;
            case 'comics_read_type':
                $current = (int) ($metrics['comics_read_by_type'][$target] ?? 0);
                $met = $current >= $threshold;
                break;
            case 'bookmarks_total':
                $current = (int) $metrics['bookmarks'];
                $met = $current >= $threshold;
                break;
            case 'bookmarks_type':
                $current = (int) ($metrics['bookmarks_by_type'][$target] ?? 0);
                $met = $current >= $threshold;
                break;
            case 'bookmarks_genre':
                $current = (int) ($metrics['bookmarks_by_genre'][$target] ?? 0);
                $met = $current >= $threshold;
                break;
            case 'reviews_total':
                $current = (int) $metrics['reviews'];
                $met = $current >= $threshold;
                break;
            case 'posts_total':
                $current = (int) $metrics['posts'];
                $met = $current >= $threshold;
                break;
            case 'comments_total':
                $current = (int) $metrics['comments'];
                $met = $current >= $threshold;
                break;
            case 'community_activity':
                $met = ((int) $metrics['posts']) >= 1 || ((int) $metrics['comments']) >= $threshold;
                $current = $met ? $threshold : min((int) $metrics['comments'], $threshold);
                break;
            case 'iro_xp_min':
                $current = (int) $metrics['iro_xp'];
                $met = $current >= $threshold;
                break;
            default:
                $current = 0;
                $met = false;
                break;
        }

        $percent = round(min(100.0, ($current / max(1, $threshold)) * 100.0), 1);

        return array(
            'current' => $current,
            'threshold' => $threshold,
            'met' => $met,
            'percent' => $percent,
        );
    }

    private static function groupedCountMap(PDO $pdo, string $sql, int $userId): array
    {
        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $map = array();

        foreach ($rows as $row) {
            $key = strtolower((string) ($row['k'] ?? ''));
            if ($key !== '') {
                $map[$key] = (int) $row['cnt'];
            }
        }

        return $map;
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

        return array(
            'bookmarks' => $bookmarks,
            'reviews' => $reviews,
            'posts' => $posts,
            'comments' => $comments,
            'chapters_read' => $chaptersRead,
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
