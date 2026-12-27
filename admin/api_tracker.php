<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/helpers.php';
require_once dirname(__DIR__) . '/config/auth.php';
require_once dirname(__DIR__) . '/models/ExternalTrackerService.php';

function iro_admin_api_tracker_handle(string $method, array $input, ?callable $httpFetcher = null): array
{
    if (strtoupper($method) !== 'POST') {
        return array(
            'status' => 405,
            'payload' => array('ok' => false, 'error' => 'Metode tidak diizinkan.'),
        );
    }

    $admin = check_admin_access(false);
    if ($admin === null) {
        return array(
            'status' => 401,
            'payload' => array('ok' => false, 'error' => 'Sesi admin diperlukan.'),
        );
    }

    $headerCsrf = isset($_SERVER['HTTP_X_CSRF_TOKEN']) && is_string($_SERVER['HTTP_X_CSRF_TOKEN'])
        ? $_SERVER['HTTP_X_CSRF_TOKEN']
        : '';
    $inputCsrf = isset($input['_csrf']) && is_string($input['_csrf']) ? $input['_csrf'] : '';
    $token = $headerCsrf !== '' ? $headerCsrf : $inputCsrf;
    if (!verify_csrf($token)) {
        return array(
            'status' => 403,
            'payload' => array('ok' => false, 'error' => 'Token CSRF tidak valid.'),
        );
    }

    $action = strtolower(trim((string) ($input['action'] ?? '')));
    $provider = strtolower(trim((string) ($input['provider'] ?? 'anilist')));

    if ($action === 'search') {
        $query = trim((string) ($input['query'] ?? ''));
        $res = ExternalTrackerService::search($provider, $query, $httpFetcher);
        if (!$res['ok']) {
            return array(
                'status' => 502,
                'payload' => array('ok' => false, 'error' => $res['error']),
            );
        }

        return array(
            'status' => 200,
            'payload' => array(
                'ok' => true,
                'data' => array(
                    'provider' => $res['provider'],
                    'items' => $res['items'],
                ),
            ),
        );
    }

    if ($action === 'fetch') {
        $idOrUrl = trim((string) ($input['id_or_url'] ?? ''));
        $res = ExternalTrackerService::fetchByIdOrUrl($provider, $idOrUrl, $httpFetcher);
        if (!$res['ok']) {
            return array(
                'status' => 502,
                'payload' => array('ok' => false, 'error' => $res['error']),
            );
        }

        return array(
            'status' => 200,
            'payload' => array(
                'ok' => true,
                'data' => array(
                    'provider' => $res['provider'],
                    'item' => $res['data'],
                    'cached' => !empty($res['cached']),
                ),
            ),
        );
    }

    return array(
        'status' => 400,
        'payload' => array('ok' => false, 'error' => 'Aksi tracker tidak dikenal.'),
    );
}

$__isDirectScript = isset($_SERVER['SCRIPT_FILENAME'])
    && realpath((string) $_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__);
if ($__isDirectScript) {
    $rawBody = file_get_contents('php://input');
    $decoded = (is_string($rawBody) && $rawBody !== '') ? json_decode($rawBody, true) : null;
    $input = is_array($decoded) ? $decoded : $_POST;
    $result = iro_admin_api_tracker_handle((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), $input);
    json_response($result['payload'], $result['status']);
}
