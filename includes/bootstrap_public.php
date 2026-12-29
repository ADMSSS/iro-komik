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
        . '<rect width="320" height="480" fill="#1d1d24"/>'
        . '<rect x="18" y="18" width="284" height="444" rx="14" fill="none" stroke="#2a2a34" stroke-width="2"/>'
        . '<circle cx="160" cy="210" r="38" fill="#ff5c77" fill-opacity="0.16"/>'
        . '<text x="160" y="218" text-anchor="middle" fill="#ff5c77" font-family="sans-serif" font-size="28" font-weight="700">I</text>'
        . '<text x="160" y="280" text-anchor="middle" fill="#a1a1af" font-family="sans-serif" font-size="16" font-weight="600">IRO KOMIK</text>'
        . '</svg>';

    return 'data:image/svg+xml;charset=UTF-8,' . rawurlencode($svg);
}

function iro_icon(string $name, string $class = 'ico'): string
{
    $cls = e($class);
    switch ($name) {
        case 'star':
            return '<svg class="' . $cls . '" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2.5l2.9 5.9 6.5.9-4.7 4.6 1.1 6.5L12 17.3l-5.8 3.1 1.1-6.5-4.7-4.6 6.5-.9L12 2.5z"/></svg>';
        case 'close':
            return '<svg class="' . $cls . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>';
        case 'contrast':
            return '<svg class="' . $cls . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 3a9 9 0 0 1 0 18z" fill="currentColor"/></svg>';
        case 'ext':
            return '<svg class="' . $cls . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17L17 7"/><path d="M9 7h8v8"/></svg>';
        case 'check':
            return '<svg class="' . $cls . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>';
        case 'check_box':
            return '<svg class="' . $cls . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="3"/><polyline points="9 12 11.2 14.2 15.5 9.5"/></svg>';
        case 'arrow_up':
            return '<svg class="' . $cls . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="18 15 12 9 6 15"/></svg>';
        case 'arrow_down':
            return '<svg class="' . $cls . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>';
        case 'arrow_right':
            return '<svg class="' . $cls . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 6 15 12 9 18"/></svg>';
        case 'arrow_left':
            return '<svg class="' . $cls . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>';
        case 'bell':
            return '<svg class="' . $cls . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>';
        case 'heart':
            return '<svg class="' . $cls . '" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/></svg>';
        default:
            return '';
    }
}

function iro_time_ago_short(string $datetime): string
{
    $ts = strtotime($datetime);
    if ($ts === false) {
        return $datetime;
    }
    $diff = time() - $ts;
    if ($diff < 60) {
        return 'Baru saja';
    }
    if ($diff < 3600) {
        return ((int) floor($diff / 60)) . ' mnt lalu';
    }
    if ($diff < 86400) {
        return ((int) floor($diff / 3600)) . ' jam lalu';
    }
    if ($diff < 2592000) {
        return ((int) floor($diff / 86400)) . ' hari lalu';
    }
    if ($diff < 31536000) {
        return ((int) floor($diff / 2592000)) . ' bln lalu';
    }

    return ((int) floor($diff / 31536000)) . ' thn lalu';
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
        $html .= '<a class="page-btn" href="' . e($build($page - 1)) . '">' . iro_icon('arrow_left', 'ico-sm') . ' Sebelumnya</a>';
    }

    $start = max(1, $page - 2);
    $end = min($totalPages, $page + 2);
    for ($p = $start; $p <= $end; $p++) {
        $active = $p === $page ? ' is-active' : '';
        $aria = $p === $page ? ' aria-current="page"' : '';
        $html .= '<a class="page-btn' . $active . '" href="' . e($build($p)) . '"' . $aria . '>' . $p . '</a>';
    }

    if ($page < $totalPages) {
        $html .= '<a class="page-btn" href="' . e($build($page + 1)) . '">Berikutnya ' . iro_icon('arrow_right', 'ico-sm') . '</a>';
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
        $content .= ' <a class="accent" href="' . e($link) . '" rel="noopener noreferrer"><strong>Selengkapnya</strong></a>';
    }

    return '<div class="container"><div class="emergency-strip" role="status">'
        . '<span>' . $content . '</span>'
        . '<button type="button" class="btn btn-sm btn-ghost" data-dismiss-strip aria-label="Tutup pemberitahuan">' . iro_icon('close', 'ico-sm') . '</button>'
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
