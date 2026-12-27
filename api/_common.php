<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/helpers.php';
require_once dirname(__DIR__) . '/config/auth.php';

if (!function_exists('iro_api_result')) {
    function iro_api_result(int $status, bool $ok, array $data = array(), string $error = ''): array
    {
        $payload = $ok
            ? array('ok' => true, 'data' => $data)
            : array('ok' => false, 'error' => $error);

        return array('status' => $status, 'payload' => $payload);
    }
}

if (!function_exists('iro_api_maintenance_guard')) {
    function iro_api_maintenance_guard(): ?array
    {
        if (is_maintenance_active()) {
            return iro_api_result(
                503,
                false,
                array(),
                'Situs sedang dalam pemeliharaan. Silakan coba lagi nanti.'
            );
        }

        return null;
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

if (!function_exists('iro_api_strlen')) {
    function iro_api_strlen(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    }
}

$commonScriptFilename = isset($_SERVER['SCRIPT_FILENAME']) ? (string) $_SERVER['SCRIPT_FILENAME'] : '';
if ($commonScriptFilename !== '' && realpath(__FILE__) === realpath($commonScriptFilename)) {
    json_response(array('ok' => false, 'error' => 'Not found.'), 404);
}
