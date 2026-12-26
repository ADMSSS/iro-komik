<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/helpers.php';
require_once dirname(__DIR__) . '/models/ComicModel.php';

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
        return $method === 'GET' && is_array($_GET) ? $_GET : array();
    }
}

function iro_api_search_handle(string $method, array $input): array
{
    $method = strtoupper(trim($method));
    if ($method !== 'GET') {
        return iro_api_result(405, false, array(), 'Metode HTTP tidak diizinkan.');
    }

    $query = trim((string) ($input['q'] ?? ''));
    if ($query === '') {
        return iro_api_result(200, true, array(
            'query' => '',
            'items' => array(),
            'total' => 0,
        ));
    }

    $limit = isset($input['limit']) ? (int) $input['limit'] : 8;
    $limit = max(1, min(20, $limit));
    try {
        $rows = ComicModel::quickSearch($query, $limit);
    } catch (PDOException $e) {
        error_log('Iro Komik API [search]: ' . $e->getMessage());
        return iro_api_result(500, false, array(), 'Terjadi kesalahan pada server.');
    }

    $items = array();
    foreach ($rows as $row) {
        $latestCh = $row['latest_chapter'] ?? null;
        $items[] = array(
            'id' => (int) $row['id'],
            'slug' => (string) $row['slug'],
            'title' => (string) $row['title'],
            'type' => (string) $row['type'],
            'status' => (string) $row['status'],
            'cover_path' => (string) $row['cover_path'],
            'display_rating' => round((float) ($row['display_rating'] ?? $row['avg_rating'] ?? 0), 1),
            'chapter_count' => (int) ($row['chapter_count'] ?? 0),
            'latest_chapter_number' => is_array($latestCh) ? format_chapter_number((float) $latestCh['chapter_number']) : null,
            'author' => (string) ($row['author'] ?? ''),
            'url' => 'comic.php?slug=' . rawurlencode((string) $row['slug']),
        );
    }

    return iro_api_result(200, true, array(
        'query' => $query,
        'items' => $items,
        'total' => count($items),
    ));
}

$scriptFilename = isset($_SERVER['SCRIPT_FILENAME']) ? (string) $_SERVER['SCRIPT_FILENAME'] : '';
if ($scriptFilename !== '' && realpath(__FILE__) === realpath($scriptFilename)) {
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $input = iro_api_read_input($method);
    $result = iro_api_search_handle($method, $input);
    json_response($result['payload'], $result['status']);
}
