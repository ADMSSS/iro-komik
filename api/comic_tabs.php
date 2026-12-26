<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/helpers.php';
require_once dirname(__DIR__) . '/config/auth.php';
require_once dirname(__DIR__) . '/models/ChapterModel.php';
require_once dirname(__DIR__) . '/models/ReviewCommentModel.php';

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

if (!function_exists('iro_api_to_bool')) {
    function iro_api_to_bool($value, bool $default = false): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value)) {
            return $value !== 0;
        }
        if (is_string($value)) {
            $lower = strtolower(trim($value));
            if (in_array($lower, array('1', 'true', 'yes', 'on'), true)) {
                return true;
            }
            if (in_array($lower, array('0', 'false', 'no', 'off', ''), true)) {
                return false;
            }
        }

        return $default;
    }
}

function iro_api_comic_tabs_runtime_status(string $message): int
{
    $lower = strtolower($message);
    if (strpos($lower, 'privat') !== false || strpos($lower, 'dikunci') !== false) {
        return 403;
    }

    return 404;
}

function iro_api_comic_tabs_handle(string $method, array $input): array
{
    $method = strtoupper(trim($method));
    if (!in_array($method, array('GET', 'POST'), true)) {
        return iro_api_result(405, false, array(), 'Metode HTTP tidak diizinkan.');
    }

    if ($method === 'GET') {
        $viewer = current_user();
        $viewerId = $viewer !== null ? (int) $viewer['id'] : null;
        $tab = strtolower(trim((string) ($input['tab'] ?? '')));

        try {
            if ($tab === 'chapters') {
                $comicId = (int) ($input['comic_id'] ?? 0);
                if ($comicId <= 0) {
                    return iro_api_result(422, false, array(), 'ID komik tidak valid.');
                }
                $q = (string) ($input['q'] ?? '');
                $order = strtolower(trim((string) ($input['order'] ?? 'desc'))) === 'asc' ? 'asc' : 'desc';
                $page = max(1, (int) ($input['page'] ?? 1));
                $perPage = max(1, min(100, (int) ($input['per_page'] ?? 20)));

                $res = ChapterModel::listByComic($comicId, $q, $order, $page, $perPage, $viewerId);
                $items = array();
                foreach ($res['items'] as $item) {
                    $items[] = array(
                        'id' => (int) $item['id'],
                        'comic_id' => (int) $item['comic_id'],
                        'chapter_number' => (float) $item['chapter_number'],
                        'chapter_label' => format_chapter_number((float) $item['chapter_number']),
                        'title' => (string) $item['title'],
                        'views_count' => (int) $item['views_count'],
                        'published_at' => (string) $item['published_at'],
                        'time_ago' => time_ago_id((string) $item['published_at']),
                        'is_read' => (bool) ($item['is_read'] ?? false),
                    );
                }
                $res['items'] = $items;

                return iro_api_result(200, true, $res);
            }

            if ($tab === 'reviews') {
                $comicId = (int) ($input['comic_id'] ?? 0);
                if ($comicId <= 0) {
                    return iro_api_result(422, false, array(), 'ID komik tidak valid.');
                }
                $filter = (string) ($input['filter'] ?? 'all');
                $sort = (string) ($input['sort'] ?? 'helpful');
                $page = max(1, (int) ($input['page'] ?? 1));
                $perPage = max(1, min(50, (int) ($input['per_page'] ?? 10)));

                $summary = ReviewCommentModel::getVerdictSummary($comicId);
                $reviews = ReviewCommentModel::listReviews($comicId, $filter, $sort, $page, $perPage, $viewerId);

                return iro_api_result(200, true, array(
                    'summary' => $summary,
                    'reviews' => $reviews,
                ));
            }

            if ($tab === 'comments') {
                $targetType = strtolower(trim((string) ($input['target_type'] ?? 'comic')));
                $targetId = (int) ($input['target_id'] ?? ($targetType === 'comic' ? ($input['comic_id'] ?? 0) : 0));
                if ($targetId <= 0) {
                    return iro_api_result(422, false, array(), 'ID target komentar tidak valid.');
                }
                $sort = (string) ($input['sort'] ?? 'best');
                $page = max(1, (int) ($input['page'] ?? 1));
                $perPage = max(1, min(100, (int) ($input['per_page'] ?? 20)));

                $comments = ReviewCommentModel::listComments($targetType, $targetId, $sort, $page, $perPage, $viewerId);

                return iro_api_result(200, true, $comments);
            }
        } catch (PDOException $e) {
            error_log('Iro Komik API [comic_tabs/GET]: ' . $e->getMessage());
            return iro_api_result(500, false, array(), 'Terjadi kesalahan pada server.');
        } catch (InvalidArgumentException $e) {
            return iro_api_result(422, false, array(), $e->getMessage());
        }

        return iro_api_result(400, false, array(), 'Tab tidak dikenal.');
    }

    if (!verify_csrf(iro_api_extract_csrf($input))) {
        return iro_api_result(403, false, array(), 'Token keamanan CSRF tidak valid.');
    }

    $user = current_user();
    if ($user === null) {
        return iro_api_result(401, false, array(), 'Silakan masuk terlebih dahulu.');
    }
    $userId = (int) $user['id'];
    $action = strtolower(trim((string) ($input['action'] ?? '')));

    try {
        if ($action === 'save_review') {
            $comicId = (int) ($input['comic_id'] ?? 0);
            $verdict = (string) ($input['verdict'] ?? '');
            $score = (int) ($input['score'] ?? 0);
            $body = (string) ($input['body'] ?? '');
            $isSpoiler = iro_api_to_bool($input['is_spoiler'] ?? false, false);

            $rawTags = $input['praise_tags'] ?? array();
            $praiseTags = array();
            if (is_array($rawTags)) {
                $praiseTags = $rawTags;
            } elseif (is_string($rawTags) && trim($rawTags) !== '') {
                $praiseTags = array_map('trim', explode(',', $rawTags));
            }

            $review = ReviewCommentModel::saveReview($userId, $comicId, $verdict, $score, $body, $praiseTags, $isSpoiler);
            $summary = ReviewCommentModel::getVerdictSummary($comicId);

            return iro_api_result(200, true, array(
                'review' => $review,
                'summary' => $summary,
            ));
        }

        if ($action === 'vote_review') {
            $reviewId = (int) ($input['review_id'] ?? 0);
            if (!array_key_exists('is_helpful', $input)) {
                return iro_api_result(422, false, array(), 'Parameter is_helpful wajib diisi.');
            }
            $isHelpful = iro_api_to_bool($input['is_helpful'], true);
            $res = ReviewCommentModel::voteReviewHelpful($reviewId, $userId, $isHelpful);
            $res['review_id'] = $reviewId;

            return iro_api_result(200, true, $res);
        }

        if ($action === 'add_comment') {
            $targetType = strtolower(trim((string) ($input['target_type'] ?? 'comic')));
            $targetId = (int) ($input['target_id'] ?? ($targetType === 'comic' ? ($input['comic_id'] ?? 0) : 0));
            $body = (string) ($input['body'] ?? '');
            $parentId = isset($input['parent_id']) && (int) $input['parent_id'] > 0 ? (int) $input['parent_id'] : null;
            $hasSpoiler = iro_api_to_bool($input['has_spoiler'] ?? false, false);

            $commentId = ReviewCommentModel::addComment($userId, $targetType, $targetId, $body, $parentId, $hasSpoiler);

            $stmt = db()->prepare(
                'SELECT c.id, c.user_id, c.target_type, c.target_id, c.parent_id, c.body,
                        c.has_spoiler, c.likes_count, c.dislikes_count, c.created_at,
                        u.username, u.display_name, u.avatar_path, u.role
                 FROM comments c
                 INNER JOIN users u ON u.id = c.user_id
                 WHERE c.id = :id
                 LIMIT 1'
            );
            $stmt->bindValue(':id', $commentId, PDO::PARAM_INT);
            $stmt->execute();
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            $comment = null;
            if ($row !== false) {
                $comment = array(
                    'id' => (int) $row['id'],
                    'user_id' => (int) $row['user_id'],
                    'target_type' => (string) $row['target_type'],
                    'target_id' => (int) $row['target_id'],
                    'parent_id' => $row['parent_id'] !== null ? (int) $row['parent_id'] : null,
                    'body' => (string) $row['body'],
                    'has_spoiler' => ((int) $row['has_spoiler']) === 1,
                    'likes_count' => (int) $row['likes_count'],
                    'dislikes_count' => (int) $row['dislikes_count'],
                    'created_at' => (string) $row['created_at'],
                    'time_ago' => time_ago_id((string) $row['created_at']),
                    'username' => (string) $row['username'],
                    'display_name' => (string) $row['display_name'],
                    'avatar_path' => (string) $row['avatar_path'],
                    'role' => (string) $row['role'],
                    'user_vote' => 0,
                    'replies' => array(),
                );
            }

            return iro_api_result(201, true, array(
                'comment_id' => $commentId,
                'comment' => $comment,
            ));
        }

        if ($action === 'vote_comment') {
            $commentId = (int) ($input['comment_id'] ?? 0);
            $vote = isset($input['vote']) ? (int) $input['vote'] : 0;
            $res = ReviewCommentModel::voteComment($commentId, $userId, $vote);
            $res['comment_id'] = $commentId;

            return iro_api_result(200, true, $res);
        }
    } catch (PDOException $e) {
        error_log('Iro Komik API [comic_tabs/POST]: ' . $e->getMessage());
        return iro_api_result(500, false, array(), 'Terjadi kesalahan pada server.');
    } catch (InvalidArgumentException $e) {
        return iro_api_result(422, false, array(), $e->getMessage());
    } catch (RuntimeException $e) {
        return iro_api_result(iro_api_comic_tabs_runtime_status($e->getMessage()), false, array(), $e->getMessage());
    }

    return iro_api_result(400, false, array(), 'Aksi tab komik tidak dikenal.');
}

$scriptFilename = isset($_SERVER['SCRIPT_FILENAME']) ? (string) $_SERVER['SCRIPT_FILENAME'] : '';
if ($scriptFilename !== '' && realpath(__FILE__) === realpath($scriptFilename)) {
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $input = iro_api_read_input($method);
    $result = iro_api_comic_tabs_handle($method, $input);
    json_response($result['payload'], $result['status']);
}
