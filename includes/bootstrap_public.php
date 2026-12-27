<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/helpers.php';
require_once dirname(__DIR__) . '/config/auth.php';
require_once dirname(__DIR__) . '/models/NotificationModel.php';
require_once dirname(__DIR__) . '/models/UserLibraryModel.php';

start_app_session();

if (!headers_sent()) {
    header('Content-Type: text/html; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

function iro_safe_external_url(?string $url): string
{
    $clean = trim((string) ($url ?? ''));
    if ($clean === '' || strpos($clean, "\0") !== false) {
        return '';
    }
    if (preg_match('/[\x00-\x1F\x7F]/', $clean) === 1) {
        return '';
    }
    $parts = parse_url($clean);
    if (!is_array($parts)) {
        return '';
    }
    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    $host = trim((string) ($parts['host'] ?? ''));
    if (!in_array($scheme, array('http', 'https'), true) || $host === '') {
        return '';
    }

    return $clean;
}

function iro_asset_url(?string $path): string
{
    $clean = trim((string) ($path ?? ''));
    if ($clean === '' || strpos($clean, "\0") !== false) {
        return '';
    }
    $lower = strtolower(ltrim($clean));
    if (
        strpos($lower, 'javascript:') === 0
        || strpos($lower, 'vbscript:') === 0
        || strpos($lower, 'data:') === 0
        || strpos($clean, '//') === 0
    ) {
        return '';
    }
    if (preg_match('#^https?://#i', $clean) === 1) {
        return iro_safe_external_url($clean);
    }

    return base_url($clean);
}

function iro_placeholder_cover(): string
{
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 320 480">'
        . '<rect width="320" height="480" fill="#1e252c"/>'
        . '<rect x="18" y="18" width="284" height="444" rx="14" fill="none" stroke="#2a333d" stroke-width="2"/>'
        . '<circle cx="160" cy="210" r="38" fill="#5ce1e6" fill-opacity="0.16"/>'
        . '<text x="160" y="218" text-anchor="middle" fill="#5ce1e6" font-family="sans-serif" font-size="28" font-weight="700">I</text>'
        . '<text x="160" y="280" text-anchor="middle" fill="#94a3b8" font-family="sans-serif" font-size="16" font-weight="600">IRO KOMIK</text>'
        . '</svg>';

    return 'data:image/svg+xml;charset=UTF-8,' . rawurlencode($svg);
}

function iro_cover_src(?string $path): string
{
    $url = iro_asset_url($path);

    return $url !== '' ? $url : iro_placeholder_cover();
}

function iro_folder_labels(): array
{
    return array(
        'reading' => 'Membaca',
        'completed' => 'Selesai',
        'on_hold' => 'Ditangguhkan',
        'plan_to_read' => 'Rencanakan',
        'dropped' => 'Dijatuhkan',
        'marinating' => 'Menabung Bab',
    );
}

function iro_type_label(string $type): string
{
    $map = array(
        'manga' => 'Manga',
        'manhwa' => 'Manhwa',
        'manhua' => 'Manhua',
        'other' => 'Lainnya',
    );
    $key = strtolower(trim($type));

    return $map[$key] ?? strtoupper($key);
}

function iro_status_label(string $status): string
{
    $map = array(
        'releasing' => 'Berjalan',
        'finished' => 'Tamat',
        'hiatus' => 'Hiatus',
        'discontinued' => 'Dihentikan',
        'not_yet_released' => 'Belum Rilis',
    );
    $key = strtolower(trim($status));

    return $map[$key] ?? ucfirst($key);
}

function iro_rating_label(string $rating): string
{
    $map = array(
        'safe' => 'Safe',
        'suggestive' => 'Suggestive',
        'erotica' => 'Erotica',
    );
    $key = strtolower(trim($rating));

    return $map[$key] ?? 'Safe';
}

function iro_demographic_label(string $demo): string
{
    $map = array(
        'shounen' => 'Shounen',
        'seinen' => 'Seinen',
        'shoujo' => 'Shoujo',
        'josei' => 'Josei',
        'none' => 'Umum',
    );
    $key = strtolower(trim($demo));

    return $map[$key] ?? 'Umum';
}

function iro_community_categories(): array
{
    return array(
        'announcement' => 'Pengumuman',
        'comic_info' => 'Info Komik',
        'question' => 'Tanya',
        'theory' => 'Teori',
        'recommendation' => 'Rekomendasi',
        'feedback' => 'Umpan Balik & Bug',
        'general' => 'Umum',
    );
}

function iro_verdict_label(string $verdict): string
{
    $map = array(
        'recommended' => 'Direkomendasikan',
        'mixed' => 'Campuran',
        'not_recommended' => 'Tidak disarankan',
    );

    return $map[strtolower(trim($verdict))] ?? 'Campuran';
}

function iro_render_spoilers(string $text): string
{
    $escaped = e($text);
    $withSpoilers = preg_replace(
        '/\|\|([\s\S]+?)\|\|/',
        '<span class="spoiler" role="button" tabindex="0" title="Klik untuk melihat spoiler">$1</span>',
        $escaped
    );
    if (!is_string($withSpoilers)) {
        $withSpoilers = $escaped;
    }

    return nl2br($withSpoilers, false);
}

function iro_render_comment_body(string $body, bool $hasSpoiler = false): string
{
    if ($hasSpoiler && preg_match('/\|\|[\s\S]+?\|\|/', $body) !== 1) {
        return '<span class="spoiler" role="button" tabindex="0" aria-label="Tampilkan spoiler">'
            . nl2br(e($body), false)
            . '</span>';
    }

    return iro_render_spoilers($body);
}

function iro_redact_spoiler_snippet(string $text): string
{
    $masked = preg_replace('/\|\|[\s\S]+?\|\|/', '[Spoiler]', $text);
    if (!is_string($masked)) {
        $masked = $text;
    }

    return e($masked);
}

function iro_excerpt_utf8(string $text, int $limit = 155): string
{
    $clean = trim(preg_replace('/\s+/', ' ', $text) ?? $text);
    if ($clean === '') {
        return '';
    }
    if (function_exists('mb_substr')) {
        return mb_substr($clean, 0, $limit, 'UTF-8');
    }

    return substr($clean, 0, $limit);
}

function iro_current_url(string $fallbackPath = 'index.php'): string
{
    $requestUri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
    $host = isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '';
    $isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);

    if ($host !== '' && preg_match('/^[a-zA-Z0-9.\-:\[\]]+$/', $host) === 1 && $requestUri !== '') {
        return ($isHttps ? 'https://' : 'http://') . $host . $requestUri;
    }

    return base_url($fallbackPath);
}

function iro_site_shares_count(): int
{
    return max(0, (int) get_setting('site_shares_count', '0'));
}

function iro_social_links(): array
{
    return array(
        array(
            'key' => 'telegram',
            'label' => 'Telegram',
            'url' => iro_safe_external_url(get_setting('social_telegram', '')),
        ),
        array(
            'key' => 'discord',
            'label' => 'Discord',
            'url' => iro_safe_external_url(get_setting('social_discord', '')),
        ),
        array(
            'key' => 'instagram',
            'label' => 'Instagram',
            'url' => iro_safe_external_url(get_setting('social_instagram', '')),
        ),
    );
}

function iro_initial_letter(string $name): string
{
    $trimmed = trim($name);
    if ($trimmed === '') {
        return 'U';
    }
    if (function_exists('mb_substr') && function_exists('mb_strtoupper')) {
        return mb_strtoupper(mb_substr($trimmed, 0, 1, 'UTF-8'), 'UTF-8');
    }

    return strtoupper(substr($trimmed, 0, 1));
}

function iro_public_flash(?string $setMessage = null, string $type = 'success'): ?array
{
    start_app_session();
    if ($setMessage !== null) {
        $_SESSION['_iro_flash'] = array('message' => $setMessage, 'type' => $type);
        return $_SESSION['_iro_flash'];
    }
    if (isset($_SESSION['_iro_flash']) && is_array($_SESSION['_iro_flash'])) {
        $flash = $_SESSION['_iro_flash'];
        unset($_SESSION['_iro_flash']);
        return $flash;
    }

    return null;
}

function iro_redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

function iro_safe_return_query(string $fallback): string
{
    $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
    if ($uri === '' || strpos($uri, "\r") !== false || strpos($uri, "\n") !== false || strpos($uri, '//') === 0) {
        return $fallback;
    }
    if (strpos($uri, '/') !== 0) {
        return $fallback;
    }

    return $uri;
}

function iro_render_pagination(int $page, int $totalPages, array $queryParams, string $scriptPath): string
{
    if ($totalPages <= 1) {
        return '';
    }

    $build = static function (int $targetPage) use ($queryParams, $scriptPath): string {
        $params = $queryParams;
        $params['page'] = $targetPage;
        return base_url($scriptPath) . '?' . http_build_query($params);
    };

    $html = '<nav class="pagination" aria-label="Navigasi halaman">';
    if ($page > 1) {
        $html .= '<a class="page-btn" href="' . e($build($page - 1)) . '">&laquo; Previous</a>';
    }

    $start = max(1, $page - 2);
    $end = min($totalPages, $page + 2);
    for ($p = $start; $p <= $end; $p++) {
        $active = $p === $page ? ' is-active' : '';
        $aria = $p === $page ? ' aria-current="page"' : '';
        $html .= '<a class="page-btn' . $active . '" href="' . e($build($p)) . '"' . $aria . '>' . $p . '</a>';
    }

    if ($page < $totalPages) {
        $html .= '<a class="page-btn" href="' . e($build($page + 1)) . '">Next &raquo;</a>';
    }
    $html .= '</nav>';

    return $html;
}

function iro_render_emergency_strip(): string
{
    if (get_setting('emergency_strip_enabled', '0') !== '1') {
        return '';
    }
    $text = trim(get_setting('emergency_strip_text', ''));
    if ($text === '') {
        return '';
    }
    $rawLink = get_setting('emergency_strip_link', '');
    $link = iro_safe_external_url($rawLink);
    if ($link === '' && $rawLink !== '' && preg_match('#^[a-zA-Z0-9._/\-?=&%]+$#', $rawLink) === 1 && strpos($rawLink, '//') !== 0) {
        $link = base_url($rawLink);
    }

    $content = e($text);
    if ($link !== '') {
        $content .= ' <a class="accent" href="' . e($link) . '" rel="noopener noreferrer"><strong>Selengkapnya &rarr;</strong></a>';
    }

    return '<div class="container"><div class="emergency-strip" role="status">'
        . '<span>' . $content . '</span>'
        . '<button type="button" class="btn btn-sm btn-ghost" data-dismiss-strip aria-label="Tutup pemberitahuan">&times;</button>'
        . '</div></div>';
}

function iro_count_table_rows(string $sql, array $params = array()): int
{
    $stmt = db()->prepare($sql);
    foreach ($params as $key => $value) {
        if (is_int($value)) {
            $stmt->bindValue($key, $value, PDO::PARAM_INT);
        } else {
            $stmt->bindValue($key, (string) $value, PDO::PARAM_STR);
        }
    }
    $stmt->execute();

    return (int) $stmt->fetchColumn();
}

function iro_render_author_link(string $username, string $displayName, string $class = 'author-link'): string
{
    $cleanUser = trim($username);
    $label = trim($displayName) !== '' ? trim($displayName) : $cleanUser;
    if ($cleanUser === '') {
        return '<span>' . e($label) . '</span>';
    }

    return '<a class="' . e($class) . '" href="' . e(base_url('user.php?u=' . rawurlencode($cleanUser))) . '">'
        . e($label)
        . '</a>';
}

$iroCurrentUser = current_user();
$iroCsrfToken = csrf_token();
if (!defined('IRO_ALLOW_MAINTENANCE') && is_maintenance_active()) {
    require dirname(__DIR__) . '/maintenance.php';
    exit;
}
$iroUnreadCounts = array('comic' => 0, 'community' => 0, 'total' => 0);
$iroQueueCount = 0;

if ($iroCurrentUser !== null) {
    $iroUid = (int) $iroCurrentUser['id'];
    try {
        $iroUnreadCounts = NotificationModel::getUnreadCounts($iroUid);
        $iroQueueCount = iro_count_table_rows(
            'SELECT COUNT(*) FROM reading_queue WHERE user_id = :uid',
            array(':uid' => $iroUid)
        );
    } catch (PDOException $e) {
        error_log('Iro Komik bootstrap counts failed: ' . $e->getMessage());
    }
}

$iroPopTabCooldown = (int) get_setting('poptab_cooldown_min', '4');
if ($iroPopTabCooldown < 3) {
    $iroPopTabCooldown = 3;
} elseif ($iroPopTabCooldown > 5) {
    $iroPopTabCooldown = 5;
}

$iroPopTabUrl = iro_safe_external_url(get_setting('poptab_url', ''));
$iroPopTabEnabled = (get_setting('poptab_enabled', '0') === '1') && $iroPopTabUrl !== '';

$iroClientConfig = array(
    'baseUrl' => rtrim((string) (iro_config()['base_url'] ?? ''), '/'),
    'csrfToken' => $iroCsrfToken,
    'isLoggedIn' => $iroCurrentUser !== null,
    'user' => $iroCurrentUser !== null ? array(
        'id' => (int) $iroCurrentUser['id'],
        'username' => (string) $iroCurrentUser['username'],
        'displayName' => (string) $iroCurrentUser['display_name'],
        'avatarPath' => iro_asset_url((string) ($iroCurrentUser['avatar_path'] ?? '')),
    ) : null,
    'unreadCount' => (int) ($iroUnreadCounts['total'] ?? 0),
    'queueCount' => $iroQueueCount,
    'popTab' => array(
        'enabled' => $iroPopTabEnabled,
        'url' => $iroPopTabUrl,
        'cooldownMinutes' => $iroPopTabCooldown,
    ),
);
