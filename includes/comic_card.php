<?php

declare(strict_types=1);

function iro_render_comic_card(array $comic, array $opts = array()): string
{
    $comicId = (int) ($comic['id'] ?? ($comic['comic_id'] ?? 0));
    $slug = (string) ($comic['slug'] ?? ($comic['comic_slug'] ?? ''));
    $title = (string) ($comic['title'] ?? ($comic['comic_title'] ?? 'Komik'));
    $type = strtolower((string) ($comic['type'] ?? 'manga'));
    $coverPath = iro_cover_src((string) ($comic['cover_path'] ?? ''));
    $synopsis = trim((string) ($comic['synopsis'] ?? ''));
    $rating = (float) ($comic['display_rating'] ?? ($comic['avg_rating'] ?? 0));
    $comicUrl = base_url('comic.php?slug=' . rawurlencode($slug));

    $latestCh = isset($comic['latest_chapter']) && is_array($comic['latest_chapter'])
        ? $comic['latest_chapter']
        : null;
    $readUrl = $comicUrl;
    $metaText = '';
    if ($latestCh !== null && isset($latestCh['id'])) {
        $readUrl = base_url('read.php?chapter_id=' . (int) $latestCh['id']);
        $chNum = format_chapter_number((float) ($latestCh['chapter_number'] ?? 0));
        $metaText = 'Ch. ' . $chNum;
        if (!empty($latestCh['published_at'])) {
            $metaText .= ' · ' . iro_time_ago_short((string) $latestCh['published_at']);
        }
    } elseif (isset($comic['latest_chapter_id']) && (int) $comic['latest_chapter_id'] > 0) {
        $readUrl = base_url('read.php?chapter_id=' . (int) $comic['latest_chapter_id']);
        $chNum = format_chapter_number((float) ($comic['latest_chapter_number'] ?? 0));
        $metaText = 'Ch. ' . $chNum;
        if (!empty($comic['latest_published_at'])) {
            $metaText .= ' · ' . iro_time_ago_short((string) $comic['latest_published_at']);
        }
    } elseif (isset($comic['chapter_count']) && (int) $comic['chapter_count'] > 0) {
        $metaText = (int) $comic['chapter_count'] . ' bab';
    } else {
        $metaText = iro_status_label((string) ($comic['status'] ?? 'releasing'));
    }

    if (isset($opts['subtitle']) && (string) $opts['subtitle'] !== '') {
        $metaText = (string) $opts['subtitle'];
    } else {
        $metaText = iro_type_label($type) . ' · ' . $metaText;
    }
    if (isset($opts['read_url']) && (string) $opts['read_url'] !== '') {
        $readUrl = (string) $opts['read_url'];
    }

    $rank = isset($opts['rank']) ? (int) $opts['rank'] : 0;
    $showProgress = !empty($opts['show_progress']);
    $progressPercent = isset($opts['progress_percent']) ? max(0.0, min(100.0, (float) $opts['progress_percent'])) : 0.0;
    $headingTag = (isset($opts['heading']) && in_array($opts['heading'], array('h2', 'h3', 'h4'), true))
        ? (string) $opts['heading']
        : 'h3';
    $hoverSyn = $synopsis !== '' ? $synopsis : 'Baca ' . $title . ' dalam Bahasa Indonesia di Iro Komik.';

    $html = '<article class="comic-card" data-comic-id="' . $comicId . '"'
        . ' data-comic-url="' . e($comicUrl) . '"'
        . ' data-comic-title="' . e($title) . '">';
    $html .= '<div class="comic-cover">';
    if ($rating > 0) {
        $html .= '<div class="cover-top"><span class="cover-score">' . iro_icon('star', 'ico-sm') . ' ' . number_format($rating, 1) . '</span></div>';
    }
    $html .= '<a href="' . e($comicUrl) . '" class="comic-cover-link">';
    $html .= '<img src="' . e($coverPath) . '" alt="Sampul ' . e($title) . '" width="200" height="300" loading="lazy" decoding="async">';
    $html .= '</a>';
    $html .= '<div class="comic-hover">';
    $html .= '<div class="comic-hover-syn">' . e($hoverSyn) . '</div>';
    $html .= '<div class="comic-hover-actions">';
    $html .= '<a class="btn btn-primary btn-sm" href="' . e($readUrl) . '">Baca</a>';
    $html .= '<a class="btn btn-sm" href="' . e($comicUrl) . '" aria-label="Detail ' . e($title) . '">Detail</a>';
    $html .= '</div></div></div>';
    if ($rank > 0) {
        $rankClass = $rank <= 3 ? 'rank-badge is-top' : 'rank-badge';
        $html .= '<div class="comic-head-row"><span class="' . $rankClass . '">#' . $rank . '</span>'
            . '<' . $headingTag . ' class="comic-title"><a href="' . e($comicUrl) . '">' . e($title) . '</a></' . $headingTag . '></div>';
    } else {
        $html .= '<' . $headingTag . ' class="comic-title"><a href="' . e($comicUrl) . '">' . e($title) . '</a></' . $headingTag . '>';
    }
    $html .= '<div class="comic-meta">' . e($metaText) . '</div>';
    if ($showProgress) {
        $pctVal = (int) round($progressPercent);
        $html .= '<div class="progress-bar" role="progressbar" aria-valuenow="' . $pctVal . '" aria-valuemin="0" aria-valuemax="100" aria-label="Progres baca ' . $pctVal . '%">'
            . '<span style="width:' . number_format($progressPercent, 1, '.', '') . '%"></span></div>';
    }
    $html .= '</article>';

    return $html;
}
