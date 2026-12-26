<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/helpers.php';
require_once dirname(__DIR__) . '/config/auth.php';
require_once dirname(__DIR__) . '/models/CollectionModel.php';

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

function iro_api_collections_handle(string $method, array $input): array
{
    $method = strtoupper(trim($method));
    if (!in_array($method, array('GET', 'POST'), true)) {
        return iro_api_result(405, false, array(), 'Metode HTTP tidak diizinkan.');
    }

    if ($method === 'GET') {
        $viewer = current_user();
        $viewerId = $viewer !== null ? (int) $viewer['id'] : null;

        try {
            if (isset($input['comic_id']) && (int) $input['comic_id'] > 0) {
                if ($viewerId === null) {
                    return iro_api_result(401, false, array(), 'Silakan masuk terlebih dahulu.');
                }
                $comicId = (int) $input['comic_id'];
                $list = CollectionModel::getUserCollectionsForComic($viewerId, $comicId);

                return iro_api_result(200, true, array(
                    'comic_id' => $comicId,
                    'collections' => $list,
                ));
            }

            if (isset($input['id']) && (int) $input['id'] > 0) {
                $detail = CollectionModel::getDetail((int) $input['id'], $viewerId);
                if ($detail === null) {
                    return iro_api_result(404, false, array(), 'Koleksi tidak ditemukan.');
                }

                return iro_api_result(200, true, array('collection' => $detail));
            }

            if ($viewerId === null) {
                return iro_api_result(401, false, array(), 'Silakan masuk terlebih dahulu.');
            }

            $tab = (string) ($input['tab'] ?? 'mine');
            $q = (string) ($input['q'] ?? '');

            return iro_api_result(200, true, array(
                'collections' => CollectionModel::listByUser($viewerId, $tab, $q),
            ));
        } catch (PDOException $e) {
            error_log('Iro Komik API [collections/GET]: ' . $e->getMessage());
            return iro_api_result(500, false, array(), 'Terjadi kesalahan pada server.');
        }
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
        if ($action === 'create') {
            $title = (string) ($input['title'] ?? '');
            $description = (string) ($input['description'] ?? '');
            $isPublic = iro_api_to_bool($input['is_public'] ?? true, true);
            $initialComicId = (int) ($input['comic_id'] ?? 0);

            $pdo = db();
            if ($initialComicId > 0) {
                $chk = $pdo->prepare('SELECT id FROM comics WHERE id = :cid LIMIT 1');
                $chk->bindValue(':cid', $initialComicId, PDO::PARAM_INT);
                $chk->execute();
                if ($chk->fetchColumn() === false) {
                    return iro_api_result(404, false, array(), 'Komik tidak ditemukan.');
                }
            }

            $startedTx = false;
            if (!$pdo->inTransaction()) {
                $pdo->beginTransaction();
                $startedTx = true;
            }

            try {
                $colId = CollectionModel::create($userId, $title, $description, $isPublic);
                if ($initialComicId > 0) {
                    CollectionModel::toggleItem($colId, $userId, $initialComicId);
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

            return iro_api_result(201, true, array(
                'id' => $colId,
                'collection' => CollectionModel::getDetail($colId, $userId),
            ));
        }

        if ($action === 'update') {
            $colId = (int) ($input['collection_id'] ?? ($input['id'] ?? 0));
            $title = (string) ($input['title'] ?? '');
            $description = (string) ($input['description'] ?? '');

            if (
                array_key_exists('is_public', $input)
                && $input['is_public'] !== null
                && $input['is_public'] !== ''
            ) {
                $isPublic = iro_api_to_bool($input['is_public'], true);
            } else {
                $existingStmt = db()->prepare(
                    'SELECT is_public FROM collections WHERE id = :id AND user_id = :uid LIMIT 1'
                );
                $existingStmt->bindValue(':id', $colId, PDO::PARAM_INT);
                $existingStmt->bindValue(':uid', $userId, PDO::PARAM_INT);
                $existingStmt->execute();
                $existingVis = $existingStmt->fetchColumn();
                if ($existingVis === false) {
                    return iro_api_result(404, false, array(), 'Koleksi tidak ditemukan atau bukan milik Anda.');
                }
                $isPublic = ((int) $existingVis) === 1;
            }

            $updated = CollectionModel::update($colId, $userId, $title, $description, $isPublic);
            if (!$updated) {
                return iro_api_result(404, false, array(), 'Koleksi tidak ditemukan atau bukan milik Anda.');
            }

            return iro_api_result(200, true, array(
                'updated' => true,
                'collection' => CollectionModel::getDetail($colId, $userId),
            ));
        }

        if ($action === 'delete') {
            $colId = (int) ($input['collection_id'] ?? ($input['id'] ?? 0));
            $deleted = CollectionModel::delete($colId, $userId);
            if (!$deleted) {
                return iro_api_result(404, false, array(), 'Koleksi tidak ditemukan atau bukan milik Anda.');
            }

            return iro_api_result(200, true, array(
                'deleted' => true,
                'collection_id' => $colId,
            ));
        }

        if ($action === 'toggle_item') {
            $colId = (int) ($input['collection_id'] ?? 0);
            $comicId = (int) ($input['comic_id'] ?? 0);
            $res = CollectionModel::toggleItem($colId, $userId, $comicId);
            $res['collection_id'] = $colId;
            $res['comic_id'] = $comicId;

            return iro_api_result(200, true, $res);
        }

        if ($action === 'toggle_like') {
            $colId = (int) ($input['collection_id'] ?? ($input['id'] ?? 0));
            $res = CollectionModel::toggleLike($colId, $userId);
            $res['collection_id'] = $colId;

            return iro_api_result(200, true, $res);
        }
    } catch (PDOException $e) {
        error_log('Iro Komik API [collections/POST]: ' . $e->getMessage());
        return iro_api_result(500, false, array(), 'Terjadi kesalahan pada server.');
    } catch (InvalidArgumentException $e) {
        return iro_api_result(422, false, array(), $e->getMessage());
    } catch (RuntimeException $e) {
        $msg = $e->getMessage();
        $code = stripos($msg, 'privat') !== false ? 403 : 404;

        return iro_api_result($code, false, array(), $msg);
    }

    return iro_api_result(400, false, array(), 'Aksi koleksi tidak dikenal.');
}

$scriptFilename = isset($_SERVER['SCRIPT_FILENAME']) ? (string) $_SERVER['SCRIPT_FILENAME'] : '';
if ($scriptFilename !== '' && realpath(__FILE__) === realpath($scriptFilename)) {
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $input = iro_api_read_input($method);
    $result = iro_api_collections_handle($method, $input);
    json_response($result['payload'], $result['status']);
}
