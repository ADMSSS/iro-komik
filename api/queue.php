<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/helpers.php';
require_once dirname(__DIR__) . '/config/auth.php';
require_once dirname(__DIR__) . '/models/ChapterModel.php';
require_once dirname(__DIR__) . '/models/UserLibraryModel.php';

if (!function_exists('iro_api_result')) {
    function iro_api_result(int $status, bool $ok, array $data = array(), string $error = ''): array
    {
        $payload = $ok
            ? array('ok' => true, 'data' => $data)
            : array('ok' => false, 'error' => $error);

        return array('status' => $status, 'payload' => $payload);
    }
}

if (!function_exists('iro_api_read_input')) {
    function iro_api_read_input(string $method): array
    {
        if ($method === 'GET') {
            return is_array($_GET) ? $_GET : array();
        }

        $input = is_array($_POST) ? $_POST : array();
        $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
        $rawBody = file_get_contents('php://input');
        if (is_string($rawBody) && trim($rawBody) !== '') {
            if (strpos($contentType, 'application/json') !== false || substr(ltrim($rawBody), 0, 1) === '{') {
                $decoded = json_decode($rawBody, true);
                if (is_array($decoded)) {
                    $input = array_merge($input, $decoded);
                }
            }
        }

        return $input;
    }
}

if (!function_exists('iro_api_extract_csrf')) {
    function iro_api_extract_csrf(array $input): string
    {
        if (isset($input['_csrf']) && is_string($input['_csrf']) && $input['_csrf'] !== '') {
            return $input['_csrf'];
        }
        if (isset($input['_csrf_token']) && is_string($input['_csrf_token']) && $input['_csrf_token'] !== '') {
            return $input['_csrf_token'];
        }
        $header = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

        return is_string($header) ? trim($header) : '';
    }
}

function iro_api_queue_handle(string $method, array $input): array
{
    $method = strtoupper(trim($method));
    if (!in_array($method, array('GET', 'POST'), true)) {
        return iro_api_result(405, false, array(), 'Metode HTTP tidak diizinkan.');
    }

    if ($method === 'POST' && !verify_csrf(iro_api_extract_csrf($input))) {
        return iro_api_result(403, false, array(), 'Token keamanan CSRF tidak valid.');
    }

    $user = current_user();
    if ($user === null) {
        return iro_api_result(401, false, array(), 'Silakan masuk terlebih dahulu.');
    }
    $userId = (int) $user['id'];
    $maxSize = UserLibraryModel::MAX_QUEUE_SIZE;

    try {
        if ($method === 'GET') {
            $queue = UserLibraryModel::getQueue($userId);
            $total = count($queue);
            $remaining = max(0, $maxSize - $total);
            $comicId = (int) ($input['comic_id'] ?? 0);

            if ($comicId > 0) {
                $inQueueMap = array();
                foreach ($queue as $qItem) {
                    $inQueueMap[(int) $qItem['chapter_id']] = true;
                }

                $chapters = ChapterModel::getAllChaptersSummary($comicId, $userId);
                $enriched = array();
                foreach ($chapters as $chapter) {
                    $chId = (int) $chapter['id'];
                    $enriched[] = array(
                        'id' => $chId,
                        'comic_id' => (int) $chapter['comic_id'],
                        'chapter_number' => (float) $chapter['chapter_number'],
                        'chapter_label' => format_chapter_number((float) $chapter['chapter_number']),
                        'title' => (string) $chapter['title'],
                        'published_at' => (string) $chapter['published_at'],
                        'is_read' => (bool) ($chapter['is_read'] ?? false),
                        'in_queue' => isset($inQueueMap[$chId]),
                    );
                }

                return iro_api_result(200, true, array(
                    'comic_id' => $comicId,
                    'chapters' => $enriched,
                    'total' => $total,
                    'max_size' => $maxSize,
                    'remaining_slots' => $remaining,
                ));
            }

            $items = array();
            foreach ($queue as $qItem) {
                $qItem['chapter_label'] = format_chapter_number((float) $qItem['chapter_number']);
                $qItem['read_url'] = 'read.php?chapter_id=' . (int) $qItem['chapter_id'] . '&queue=1';
                $items[] = $qItem;
            }

            return iro_api_result(200, true, array(
                'items' => $items,
                'total' => $total,
                'max_size' => $maxSize,
                'remaining_slots' => $remaining,
            ));
        }

        $action = strtolower(trim((string) ($input['action'] ?? '')));

        if ($action === 'add') {
            $chapterIds = array();
            if (isset($input['chapter_ids'])) {
                $rawIds = $input['chapter_ids'];
                if (is_array($rawIds)) {
                    $chapterIds = array_map('intval', $rawIds);
                } elseif (is_string($rawIds) && trim($rawIds) !== '') {
                    $chapterIds = array_map('intval', explode(',', $rawIds));
                }
            } elseif (isset($input['latest_comic_id'])) {
                $latestComicId = (int) $input['latest_comic_id'];
                if ($latestComicId <= 0) {
                    return iro_api_result(422, false, array(), 'ID komik tidak valid.');
                }
                $stmt = db()->prepare(
                    'SELECT id FROM chapters WHERE comic_id = :cid ORDER BY chapter_number DESC, id DESC LIMIT 1'
                );
                $stmt->bindValue(':cid', $latestComicId, PDO::PARAM_INT);
                $stmt->execute();
                $latestId = $stmt->fetchColumn();
                if ($latestId === false) {
                    return iro_api_result(404, false, array(), 'Komik ini belum memiliki chapter.');
                }
                $chapterIds[] = (int) $latestId;
            }

            $chapterIds = array_values(array_filter($chapterIds, static function (int $id): bool {
                return $id > 0;
            }));
            if (count($chapterIds) === 0) {
                return iro_api_result(422, false, array(), 'Pilih minimal satu chapter untuk ditambahkan.');
            }

            $res = UserLibraryModel::addChaptersToQueue($userId, $chapterIds);
            $res['max_size'] = $maxSize;

            return iro_api_result(200, true, $res);
        }

        if ($action === 'remove') {
            $chapterId = (int) ($input['chapter_id'] ?? 0);
            if ($chapterId <= 0) {
                return iro_api_result(422, false, array(), 'ID chapter tidak valid.');
            }

            $removed = UserLibraryModel::removeFromQueue($userId, $chapterId);
            $total = count(UserLibraryModel::getQueue($userId));

            return iro_api_result(200, true, array(
                'removed' => $removed,
                'chapter_id' => $chapterId,
                'total' => $total,
                'max_size' => $maxSize,
                'remaining_slots' => max(0, $maxSize - $total),
            ));
        }

        if ($action === 'clear') {
            $cleared = UserLibraryModel::clearQueue($userId);

            return iro_api_result(200, true, array(
                'cleared' => $cleared,
                'total' => 0,
                'max_size' => $maxSize,
                'remaining_slots' => $maxSize,
            ));
        }

        if ($action === 'next') {
            $currentChapterId = max(0, (int) ($input['current_chapter_id'] ?? 0));
            $nextItem = UserLibraryModel::popNextQueueItem($userId, $currentChapterId);
            $total = count(UserLibraryModel::getQueue($userId));

            $nextUrl = null;
            if ($nextItem !== null) {
                $nextItem['chapter_label'] = format_chapter_number((float) $nextItem['chapter_number']);
                $nextUrl = 'read.php?chapter_id=' . (int) $nextItem['chapter_id'] . '&queue=1';
            }

            return iro_api_result(200, true, array(
                'next_item' => $nextItem,
                'next_url' => $nextUrl,
                'total' => $total,
                'max_size' => $maxSize,
                'remaining_slots' => max(0, $maxSize - $total),
            ));
        }
    } catch (PDOException $e) {
        error_log('Iro Komik API [queue]: ' . $e->getMessage());
        return iro_api_result(500, false, array(), 'Terjadi kesalahan pada server.');
    }

    return iro_api_result(400, false, array(), 'Aksi antrean tidak dikenal.');
}

$scriptFilename = isset($_SERVER['SCRIPT_FILENAME']) ? (string) $_SERVER['SCRIPT_FILENAME'] : '';
if ($scriptFilename !== '' && realpath(__FILE__) === realpath($scriptFilename)) {
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $input = iro_api_read_input($method);
    $result = iro_api_queue_handle($method, $input);
    json_response($result['payload'], $result['status']);
}
