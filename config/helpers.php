<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function slugify(string $text): string
{
    $trimmed = trim($text);
    if ($trimmed === '') {
        return 'untitled';
    }

    if (function_exists('iconv')) {
        $converted = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $trimmed);
        if (is_string($converted) && $converted !== '') {
            $trimmed = $converted;
        }
    }

    $lower = function_exists('mb_strtolower')
        ? mb_strtolower($trimmed, 'UTF-8')
        : strtolower($trimmed);

    $slug = preg_replace('/[^a-z0-9]+/', '-', $lower);
    if (!is_string($slug)) {
        return 'untitled';
    }

    $slug = trim($slug, '-');

    return $slug !== '' ? $slug : 'untitled';
}

function time_ago_id(string $datetime): string
{
    $timestamp = strtotime($datetime);
    if ($timestamp === false) {
        return $datetime;
    }

    $diff = time() - $timestamp;
    if ($diff < 60) {
        return 'Baru saja';
    }

    if ($diff < 3600) {
        return ((int) floor($diff / 60)) . ' menit yang lalu';
    }

    if ($diff < 86400) {
        return ((int) floor($diff / 3600)) . ' jam yang lalu';
    }

    if ($diff < 2592000) {
        return ((int) floor($diff / 86400)) . ' hari yang lalu';
    }

    if ($diff < 31536000) {
        return ((int) floor($diff / 2592000)) . ' bulan yang lalu';
    }

    return ((int) floor($diff / 31536000)) . ' tahun yang lalu';
}

function json_response(array $payload, int $status = 200): void
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
    }

    $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    echo $encoded !== false ? $encoded : '{"ok":false,"error":"JSON encoding error"}';
    exit;
}

function compare_chapter_numbers(float $a, float $b): int
{
    return $a <=> $b;
}

function format_chapter_number(float $num): string
{
    $formatted = number_format($num, 2, '.', '');
    $formatted = rtrim($formatted, '0');
    $formatted = rtrim($formatted, '.');

    if ($formatted === '' || $formatted === '-0') {
        return '0';
    }

    return $formatted;
}

function format_compact_number(int $num): string
{
    if ($num < 0) {
        return '-' . format_compact_number(abs($num));
    }

    if ($num < 1000) {
        return (string) $num;
    }

    $units = array(
        array('threshold' => 1000000000, 'divisor' => 1000000000, 'suffix' => 'B'),
        array('threshold' => 1000000, 'divisor' => 1000000, 'suffix' => 'M'),
        array('threshold' => 1000, 'divisor' => 1000, 'suffix' => 'K'),
    );

    foreach ($units as $index => $unit) {
        if ($num >= $unit['threshold']) {
            $scaled = round($num / $unit['divisor'], 1);
            if ($scaled >= 1000.0 && $index > 0) {
                $nextUnit = $units[$index - 1];
                $scaled = round($num / $nextUnit['divisor'], 1);
                $suffix = $nextUnit['suffix'];
            } else {
                $suffix = $unit['suffix'];
            }

            $text = rtrim(rtrim(number_format($scaled, 1, '.', ''), '0'), '.');
            return $text . $suffix;
        }
    }

    return (string) $num;
}

function base_url(string $path = ''): string
{
    $config = iro_config();
    $base = rtrim((string) ($config['base_url'] ?? ''), '/');
    $trimmedPath = ltrim($path, '/');

    if ($trimmedPath === '') {
        return $base !== '' ? $base : '/';
    }

    return $base . '/' . $trimmedPath;
}

function asset_url(string $path): string
{
    $trimmedPath = ltrim($path, '/');
    $url = base_url($trimmedPath);
    $fullPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $trimmedPath);

    if (is_file($fullPath)) {
        $mtime = filemtime($fullPath);
        if ($mtime !== false) {
            return $url . '?v=' . $mtime;
        }
    }

    return $url;
}

function get_all_settings(bool $refresh = false): array
{
    static $settings = null;

    if ($settings !== null && !$refresh) {
        return $settings;
    }

    $rows = db()->query('SELECT setting_key, setting_value FROM site_settings')->fetchAll(PDO::FETCH_ASSOC);
    $map = array();
    foreach ($rows as $row) {
        $key = (string) ($row['setting_key'] ?? '');
        if ($key !== '') {
            $map[$key] = (string) ($row['setting_value'] ?? '');
        }
    }

    $settings = $map;

    return $settings;
}

function get_setting(string $key, string $default = ''): string
{
    $settings = get_all_settings();

    return $settings[$key] ?? $default;
}

function validate_image_upload(array $file, int $maxBytes, bool $requireUploadedFile = false): array
{
    $fail = static function (string $error): array {
        return array(
            'ok' => false,
            'error' => $error,
            'mime' => '',
            'ext' => '',
            'size' => 0,
        );
    };

    $errorCode = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if (!is_int($errorCode) || $errorCode !== UPLOAD_ERR_OK) {
        return $fail('Upload file gagal atau tidak ada file yang dipilih.');
    }

    $rawName = $file['name'] ?? null;
    $rawTmpName = $file['tmp_name'] ?? null;
    if (!is_string($rawName) || !is_string($rawTmpName)) {
        return $fail('Nama atau path file upload tidak valid.');
    }

    $name = $rawName;
    $tmpName = $rawTmpName;

    if ($name === '' || strpos($name, "\0") !== false) {
        return $fail('Nama file tidak valid.');
    }

    if ($tmpName === '' || !is_file($tmpName) || !is_readable($tmpName)) {
        return $fail('File sementara tidak ditemukan atau tidak dapat dibaca.');
    }

    if ($requireUploadedFile && !is_uploaded_file($tmpName)) {
        return $fail('Sumber file upload tidak sah.');
    }

    $rawSize = $file['size'] ?? null;
    if (!is_int($rawSize) && !is_float($rawSize) && !(is_string($rawSize) && is_numeric($rawSize))) {
        return $fail('Ukuran file tidak valid.');
    }

    $actualSize = filesize($tmpName);
    $reportedSize = (int) $rawSize;
    $size = $actualSize !== false ? (int) $actualSize : 0;
    if ($size <= 0 || $reportedSize <= 0) {
        return $fail('Ukuran file tidak valid.');
    }

    if ($size > $maxBytes || $reportedSize > $maxBytes) {
        return $fail('Ukuran file melebihi batas maksimum.');
    }

    $ext = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
    $extToMime = array(
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    );
    if (!isset($extToMime[$ext])) {
        return $fail('Ekstensi file harus jpg, jpeg, png, atau webp.');
    }

    if (!function_exists('finfo_open')) {
        return $fail('Ekstensi fileinfo tidak tersedia di server.');
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    if ($finfo === false) {
        return $fail('Gagal memeriksa tipe MIME file.');
    }

    $detectedMime = finfo_file($finfo, $tmpName);
    finfo_close($finfo);

    if (!is_string($detectedMime) || $detectedMime !== $extToMime[$ext]) {
        return $fail('Tipe konten file tidak sesuai dengan gambar yang valid.');
    }

    $canonicalExt = $detectedMime === 'image/jpeg'
        ? 'jpg'
        : ($detectedMime === 'image/png' ? 'png' : 'webp');

    return array(
        'ok' => true,
        'error' => '',
        'mime' => $detectedMime,
        'ext' => $canonicalExt,
        'size' => $size,
    );
}
