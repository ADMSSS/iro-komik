<?php

declare(strict_types=1);

require_once __DIR__ . '/_common.php';
require_once dirname(__DIR__) . '/models/UserLibraryModel.php';

function iro_api_library_handle(string $method, array $input): array
{
    $maintenance = iro_api_maintenance_guard();
    if ($maintenance !== null) {
        return $maintenance;
    }

    $method = strtoupper(trim($method));
    if ($method !== 'POST') {
        return iro_api_result(405, false, array(), 'Metode HTTP tidak diizinkan.');
    }

    if (!verify_csrf(iro_api_extract_csrf($input))) {
        return iro_api_result(403, false, array(), 'Token keamanan CSRF tidak valid.');
    }

    $action = strtolower(trim((string) ($input['action'] ?? '')));
    $comicId = (int) ($input['comic_id'] ?? 0);

    if ($action === 'share') {
        try {
            $pdo = db();
            if ($comicId > 0) {
                $upd = $pdo->prepare('UPDATE comics SET shares_count = shares_count + 1 WHERE id = :id');
                $upd->bindValue(':id', $comicId, PDO::PARAM_INT);
                $upd->execute();
                if ($upd->rowCount() <= 0) {
                    return iro_api_result(404, false, array(), 'Komik tidak ditemukan.');
                }

                $sel = $pdo->prepare('SELECT shares_count FROM comics WHERE id = :id LIMIT 1');
                $sel->bindValue(':id', $comicId, PDO::PARAM_INT);
                $sel->execute();
                $sharesCount = (int) $sel->fetchColumn();

                return iro_api_result(200, true, array(
                    'comic_id' => $comicId,
                    'shares_count' => $sharesCount,
                ));
            }

            if (strtolower(trim((string) ($input['scope'] ?? ''))) === 'site') {
                $ins = $pdo->prepare(
                    'INSERT INTO site_settings (setting_key, setting_value)
                     VALUES (\'site_shares_count\', \'1\')
                     ON DUPLICATE KEY UPDATE setting_value = CAST(COALESCE(NULLIF(setting_value, \'\'), \'0\') AS UNSIGNED) + 1'
                );
                $ins->execute();
                $count = (int) $pdo->query('SELECT setting_value FROM site_settings WHERE setting_key = \'site_shares_count\' LIMIT 1')->fetchColumn();

                return iro_api_result(200, true, array(
                    'scope' => 'site',
                    'shares_count' => $count,
                ));
            }
        } catch (PDOException $e) {
            error_log('Iro Komik API [library/share]: ' . $e->getMessage());
            return iro_api_result(500, false, array(), 'Terjadi kesalahan pada server.');
        }

        return iro_api_result(422, false, array(), 'ID komik tidak valid.');
    }

    $user = current_user();
    if ($user === null) {
        return iro_api_result(401, false, array(), 'Silakan masuk terlebih dahulu.');
    }
    $userId = (int) $user['id'];

    if ($comicId <= 0) {
        return iro_api_result(422, false, array(), 'ID komik tidak valid.');
    }

    try {
        if ($action === 'follow') {
            $rawFolder = array_key_exists('folder', $input) ? $input['folder'] : null;
            $folder = null;
            if (is_string($rawFolder)) {
                $clean = strtolower(trim($rawFolder));
                if ($clean !== '' && $clean !== 'unfollow' && $clean !== 'none') {
                    $folder = $clean;
                }
            }

            $res = UserLibraryModel::setFollowStatus($userId, $comicId, $folder);
            $res['comic_id'] = $comicId;

            return iro_api_result(200, true, $res);
        }

        if ($action === 'toggle_notify') {
            $notifyEnabled = UserLibraryModel::toggleNotify($userId, $comicId);

            return iro_api_result(200, true, array(
                'comic_id' => $comicId,
                'notify_enabled' => $notifyEnabled,
            ));
        }

        if ($action === 'rate') {
            $score = isset($input['score']) ? (int) $input['score'] : 0;
            $res = UserLibraryModel::setRating($userId, $comicId, $score);
            $res['comic_id'] = $comicId;

            return iro_api_result(200, true, $res);
        }

        if ($action === 'save_note') {
            $note = (string) ($input['note'] ?? ($input['note_text'] ?? ''));
            $saved = UserLibraryModel::saveNote($userId, $comicId, $note);
            if (!$saved) {
                return iro_api_result(404, false, array(), 'Komik tidak ditemukan.');
            }

            return iro_api_result(200, true, array(
                'comic_id' => $comicId,
                'saved' => true,
            ));
        }

        if ($action === 'read_progress') {
            $chapterId = (int) ($input['chapter_id'] ?? 0);
            $lastPage = max(1, (int) ($input['last_page'] ?? 1));
            $completed = iro_api_to_bool($input['completed'] ?? false, false);

            if ($chapterId <= 0) {
                return iro_api_result(422, false, array(), 'ID chapter tidak valid.');
            }

            $chk = db()->prepare('SELECT id FROM chapters WHERE id = :chid AND comic_id = :cid LIMIT 1');
            $chk->bindValue(':chid', $chapterId, PDO::PARAM_INT);
            $chk->bindValue(':cid', $comicId, PDO::PARAM_INT);
            $chk->execute();
            if ($chk->fetchColumn() === false) {
                return iro_api_result(404, false, array(), 'Chapter tidak ditemukan pada komik ini.');
            }

            UserLibraryModel::recordReadProgress($userId, $comicId, $chapterId, $lastPage, $completed);

            return iro_api_result(200, true, array(
                'saved' => true,
                'comic_id' => $comicId,
                'chapter_id' => $chapterId,
                'last_page' => $lastPage,
                'completed' => $completed,
            ));
        }
    } catch (PDOException $e) {
        error_log('Iro Komik API [library]: ' . $e->getMessage());
        return iro_api_result(500, false, array(), 'Terjadi kesalahan pada server.');
    } catch (InvalidArgumentException $e) {
        return iro_api_result(422, false, array(), $e->getMessage());
    } catch (RuntimeException $e) {
        return iro_api_result(404, false, array(), $e->getMessage());
    }

    return iro_api_result(400, false, array(), 'Aksi library tidak dikenal.');
}

$scriptFilename = isset($_SERVER['SCRIPT_FILENAME']) ? (string) $_SERVER['SCRIPT_FILENAME'] : '';
if ($scriptFilename !== '' && realpath(__FILE__) === realpath($scriptFilename)) {
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $input = iro_api_read_input($method);
    $result = iro_api_library_handle($method, $input);
    json_response($result['payload'], $result['status']);
}
