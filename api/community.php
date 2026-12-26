<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/helpers.php';
require_once dirname(__DIR__) . '/config/auth.php';
require_once dirname(__DIR__) . '/models/CommunityModel.php';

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

function iro_api_community_handle(string $method, array $input): array
{
    $method = strtoupper(trim($method));
    if ($method !== 'POST') {
        return iro_api_result(405, false, array(), 'Metode HTTP tidak diizinkan.');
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
        if ($action === 'create_post') {
            $category = strtolower(trim((string) ($input['category'] ?? 'general')));
            if ($category === 'announcement') {
                return iro_api_result(403, false, array(), 'Hanya Super Admin yang dapat membuat pengumuman.');
            }

            $title = (string) ($input['title'] ?? '');
            $body = (string) ($input['body'] ?? '');
            $comicId = isset($input['comic_id']) && (int) $input['comic_id'] > 0 ? (int) $input['comic_id'] : null;

            $pollData = null;
            if (isset($input['poll']) && is_array($input['poll'])) {
                $pollData = $input['poll'];
            } else {
                $pollQuestion = trim((string) ($input['poll_question'] ?? ''));
                $rawOptions = $input['poll_options'] ?? array();
                $options = array();
                if (is_array($rawOptions)) {
                    $options = $rawOptions;
                } elseif (is_string($rawOptions) && trim($rawOptions) !== '') {
                    $options = preg_split('/\r\n|\r|\n/', $rawOptions) ?: array();
                }

                if ($pollQuestion !== '' || count($options) > 0) {
                    $pollData = array(
                        'question' => $pollQuestion,
                        'options' => $options,
                    );
                }
            }

            $postId = CommunityModel::createPost($userId, $category, $title, $body, $comicId, $pollData, false);
            $post = CommunityModel::getPostDetail($postId, $userId);

            return iro_api_result(201, true, array(
                'post_id' => $postId,
                'post' => $post,
            ));
        }

        if ($action === 'vote_post') {
            $postId = (int) ($input['post_id'] ?? 0);
            $vote = isset($input['vote']) ? (int) $input['vote'] : 0;
            $res = CommunityModel::votePost($postId, $userId, $vote);
            $res['post_id'] = $postId;

            return iro_api_result(200, true, $res);
        }

        if ($action === 'vote_poll') {
            $pollId = (int) ($input['poll_id'] ?? 0);
            $optionId = (int) ($input['option_id'] ?? 0);
            $res = CommunityModel::votePoll($pollId, $userId, $optionId);

            return iro_api_result(200, true, $res);
        }
    } catch (PDOException $e) {
        error_log('Iro Komik API [community]: ' . $e->getMessage());
        return iro_api_result(500, false, array(), 'Terjadi kesalahan pada server.');
    } catch (InvalidArgumentException $e) {
        return iro_api_result(422, false, array(), $e->getMessage());
    } catch (RuntimeException $e) {
        $msg = $e->getMessage();
        $code = stripos($msg, 'sudah memberikan suara') !== false ? 409 : 404;

        return iro_api_result($code, false, array(), $msg);
    }

    return iro_api_result(400, false, array(), 'Aksi komunitas tidak dikenal.');
}

$scriptFilename = isset($_SERVER['SCRIPT_FILENAME']) ? (string) $_SERVER['SCRIPT_FILENAME'] : '';
if ($scriptFilename !== '' && realpath(__FILE__) === realpath($scriptFilename)) {
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $input = iro_api_read_input($method);
    $result = iro_api_community_handle($method, $input);
    json_response($result['payload'], $result['status']);
}
