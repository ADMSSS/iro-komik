<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/helpers.php';

class ExternalTrackerService
{
    public const ALLOWED_PROVIDERS = array('anilist', 'mal', 'mangaupdates');
    private const DEFAULT_TIMEOUT_SEC = 8;
    private const CONNECT_TIMEOUT_SEC = 5;
    private const DEFAULT_CACHE_TTL_MIN = 15;
    private const ANILIST_ENDPOINT = 'https://graphql.anilist.co';
    private const JIKAN_BASE = 'https://api.jikan.moe/v4';
    private const MANGAUPDATES_BASE = 'https://api.mangaupdates.com/v1';

    public static function search(string $provider, string $query, ?callable $httpFetcher = null): array
    {
        $cleanProvider = strtolower(trim($provider));
        if (!in_array($cleanProvider, self::ALLOWED_PROVIDERS, true)) {
            return self::errorResponse($cleanProvider, 'Provider pelacak tidak didukung.');
        }

        if (!self::isProviderEnabled($cleanProvider, $httpFetcher)) {
            return self::errorResponse($cleanProvider, 'Provider ' . strtoupper($cleanProvider) . ' sedang dinonaktifkan.');
        }

        $cleanQuery = trim($query);
        if ($cleanQuery === '') {
            return self::errorResponse($cleanProvider, 'Kata kunci pencarian tidak boleh kosong.');
        }

        $request = self::buildSearchRequest($cleanProvider, $cleanQuery);
        $raw = self::executeFetch($cleanProvider, $request['url'], $request['options'], $httpFetcher);
        if (!$raw['ok']) {
            return self::errorResponse($cleanProvider, $raw['error']);
        }

        $decoded = json_decode($raw['body'], true);
        if (!is_array($decoded)) {
            return self::errorResponse($cleanProvider, 'Respons JSON dari ' . strtoupper($cleanProvider) . ' tidak valid.');
        }

        $items = self::parseSearchResults($cleanProvider, $decoded);

        return array(
            'ok' => true,
            'provider' => $cleanProvider,
            'items' => $items,
            'error' => '',
        );
    }

    public static function fetchByIdOrUrl(string $provider, string $idOrUrl, ?callable $httpFetcher = null): array
    {
        $cleanProvider = strtolower(trim($provider));
        if (!in_array($cleanProvider, self::ALLOWED_PROVIDERS, true)) {
            return self::errorResponse($cleanProvider, 'Provider pelacak tidak didukung.');
        }

        if (!self::isProviderEnabled($cleanProvider, $httpFetcher)) {
            return self::errorResponse($cleanProvider, 'Provider ' . strtoupper($cleanProvider) . ' sedang dinonaktifkan.');
        }

        $externalId = self::parseExternalId($cleanProvider, $idOrUrl);
        if ($externalId === '') {
            return self::errorResponse($cleanProvider, 'ID atau URL ' . strtoupper($cleanProvider) . ' tidak valid.');
        }

        $useCache = ($httpFetcher === null);
        if ($useCache) {
            $cached = self::readCache($cleanProvider, $externalId);
            if ($cached !== null) {
                return array(
                    'ok' => true,
                    'provider' => $cleanProvider,
                    'data' => $cached,
                    'cached' => true,
                    'error' => '',
                );
            }
        }

        $request = self::buildDetailRequest($cleanProvider, $externalId);
        $raw = self::executeFetch($cleanProvider, $request['url'], $request['options'], $httpFetcher);
        if (!$raw['ok']) {
            return self::errorResponse($cleanProvider, $raw['error']);
        }

        $decoded = json_decode($raw['body'], true);
        if (!is_array($decoded)) {
            return self::errorResponse($cleanProvider, 'Respons JSON dari ' . strtoupper($cleanProvider) . ' tidak valid.');
        }

        $data = self::parseDetailPayload($cleanProvider, $externalId, $decoded);
        if ($data === null) {
            return self::errorResponse($cleanProvider, 'Data komik tidak ditemukan pada ' . strtoupper($cleanProvider) . '.');
        }

        if ($useCache) {
            self::writeCache($cleanProvider, $externalId, $data);
        }

        return array(
            'ok' => true,
            'provider' => $cleanProvider,
            'data' => $data,
            'cached' => false,
            'error' => '',
        );
    }

    public static function parseExternalId(string $provider, string $idOrUrl): string
    {
        $cleanProvider = strtolower(trim($provider));
        $input = trim($idOrUrl);
        if ($input === '' || strpos($input, "\0") !== false) {
            return '';
        }

        if (preg_match('/^\d{1,20}$/', $input) === 1) {
            return $input;
        }

        if ($cleanProvider === 'anilist') {
            if (preg_match('#anilist\.co/manga/(\d+)#i', $input, $m) === 1) {
                return $m[1];
            }
            return '';
        }

        if ($cleanProvider === 'mal') {
            if (preg_match('#myanimelist\.net/manga/(\d+)#i', $input, $m) === 1) {
                return $m[1];
            }
            return '';
        }

        if ($cleanProvider === 'mangaupdates') {
            if (preg_match('#mangaupdates\.com/series\.html\?id=(\d+)#i', $input, $m) === 1) {
                return $m[1];
            }
            if (preg_match('#mangaupdates\.com/series/(\d+)(?:/|$|\?)#i', $input, $m) === 1) {
                return $m[1];
            }
            if (preg_match('#mangaupdates\.com/series/([a-z0-9]{2,14})(?:/|$|\?)#i', $input, $m) === 1) {
                $converted = base_convert(strtolower($m[1]), 36, 10);
                return ctype_digit($converted) ? $converted : '';
            }
            return '';
        }

        return '';
    }

    public static function mergeNonDestructive(array $existing, array $fetched, bool $overwrite = false): array
    {
        $merged = $existing;
        $stringFields = array(
            'title',
            'alt_titles',
            'synopsis',
            'author',
            'artist',
            'type',
            'status',
            'demographic',
            'content_rating',
            'cover_path',
        );

        foreach ($stringFields as $field) {
            $fetchedVal = isset($fetched[$field]) && is_scalar($fetched[$field]) ? trim((string) $fetched[$field]) : '';
            if ($fetchedVal === '') {
                continue;
            }
            $existingVal = isset($merged[$field]) && is_scalar($merged[$field]) ? trim((string) $merged[$field]) : '';
            if ($overwrite || $existingVal === '') {
                $merged[$field] = $fetchedVal;
            }
        }

        // Map cover_url into cover_path when cover_path is absent in fetched payload
        $fetchedCoverUrl = isset($fetched['cover_url']) && is_string($fetched['cover_url'])
            ? self::sanitizeExternalUrl($fetched['cover_url'])
            : '';
        $fetchedCoverPath = isset($fetched['cover_path']) && is_string($fetched['cover_path'])
            ? trim($fetched['cover_path'])
            : '';
        if ($fetchedCoverPath === '' && $fetchedCoverUrl !== '') {
            $currentCover = isset($merged['cover_path']) && is_string($merged['cover_path'])
                ? trim($merged['cover_path'])
                : '';
            if ($overwrite || $currentCover === '') {
                $merged['cover_path'] = $fetchedCoverUrl;
            }
        }

        if (isset($fetched['release_year']) && is_numeric($fetched['release_year'])) {
            $year = (int) $fetched['release_year'];
            if ($year >= 1900 && $year <= 2100) {
                $currentYear = isset($merged['release_year']) && is_numeric($merged['release_year'])
                    ? (int) $merged['release_year']
                    : 0;
                if ($overwrite || $currentYear <= 0) {
                    $merged['release_year'] = $year;
                }
            }
        }

        if (isset($fetched['external_score']) && is_numeric($fetched['external_score'])) {
            $score = round(max(0.0, min(10.0, (float) $fetched['external_score'])), 2);
            $hasScore = isset($merged['external_score']) && $merged['external_score'] !== null && $merged['external_score'] !== '';
            if ($overwrite || !$hasScore) {
                $merged['external_score'] = $score;
            }
        }

        if (isset($fetched['genres']) && is_array($fetched['genres']) && count($fetched['genres']) > 0) {
            if ($overwrite || !isset($merged['genres']) || !is_array($merged['genres']) || count($merged['genres']) === 0) {
                $merged['genres'] = array_values($fetched['genres']);
            } else {
                $merged['genres'] = self::mergeGenreArrays($merged['genres'], $fetched['genres']);
            }
        }

        return $merged;
    }

    public static function mapGenresToCatalog(array $rawGenres): array
    {
        if (count($rawGenres) === 0) {
            return array();
        }

        $rows = db()->query('SELECT id, name, slug FROM genres ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) === 0) {
            return array();
        }

        $bySlug = array();
        $byName = array();
        foreach ($rows as $row) {
            $entry = array(
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'slug' => (string) $row['slug'],
            );
            $bySlug[strtolower($entry['slug'])] = $entry;
            $byName[self::normalizeKey($entry['name'])] = $entry;
        }

        $synonyms = self::genreSynonymMap();
        $matched = array();
        $seenIds = array();

        foreach ($rawGenres as $raw) {
            if (!is_scalar($raw)) {
                continue;
            }
            $label = trim((string) $raw);
            if ($label === '') {
                continue;
            }

            $key = self::normalizeKey($label);
            $slug = strtolower(slugify($label));
            $candidate = null;

            if (isset($bySlug[$slug])) {
                $candidate = $bySlug[$slug];
            } elseif (isset($byName[$key])) {
                $candidate = $byName[$key];
            } elseif (isset($synonyms[$key])) {
                $targetSlug = $synonyms[$key];
                if (isset($bySlug[$targetSlug])) {
                    $candidate = $bySlug[$targetSlug];
                } elseif (isset($byName[self::normalizeKey($targetSlug)])) {
                    $candidate = $byName[self::normalizeKey($targetSlug)];
                }
            }

            if ($candidate !== null && !isset($seenIds[$candidate['id']])) {
                $seenIds[$candidate['id']] = true;
                $matched[] = $candidate;
            }
        }

        return $matched;
    }

    private static function isProviderEnabled(string $provider, ?callable $httpFetcher): bool
    {
        if ($httpFetcher !== null) {
            return true;
        }

        return get_setting('tracker_' . $provider . '_enabled', '1') === '1';
    }

    private static function buildSearchRequest(string $provider, string $query): array
    {
        if ($provider === 'anilist') {
            $gql = 'query ($search: String) { Page(page: 1, perPage: 8) { media(search: $search, type: MANGA, sort: POPULARITY_DESC) { id siteUrl title { romaji english native } countryOfOrigin status startDate { year } averageScore coverImage { medium large } genres } } }';
            return array(
                'url' => self::ANILIST_ENDPOINT,
                'options' => array(
                    'method' => 'POST',
                    'headers' => array('Content-Type: application/json', 'Accept: application/json'),
                    'body' => (string) json_encode(array('query' => $gql, 'variables' => array('search' => $query))),
                ),
            );
        }

        if ($provider === 'mal') {
            return array(
                'url' => self::JIKAN_BASE . '/manga?q=' . rawurlencode($query) . '&limit=8',
                'options' => array(
                    'method' => 'GET',
                    'headers' => array('Accept: application/json'),
                    'body' => '',
                ),
            );
        }

        return array(
            'url' => self::MANGAUPDATES_BASE . '/series/search',
            'options' => array(
                'method' => 'POST',
                'headers' => array('Content-Type: application/json', 'Accept: application/json'),
                'body' => (string) json_encode(array('search' => $query, 'page' => 1, 'perpage' => 8)),
            ),
        );
    }

    private static function buildDetailRequest(string $provider, string $externalId): array
    {
        if ($provider === 'anilist') {
            $gql = 'query ($id: Int) { Media(id: $id, type: MANGA) { id siteUrl title { romaji english native } synonyms description(asHtml: false) averageScore countryOfOrigin status startDate { year } genres coverImage { extraLarge large medium } staff(perPage: 12) { edges { role node { name { full } } } } } }';
            return array(
                'url' => self::ANILIST_ENDPOINT,
                'options' => array(
                    'method' => 'POST',
                    'headers' => array('Content-Type: application/json', 'Accept: application/json'),
                    'body' => (string) json_encode(array('query' => $gql, 'variables' => array('id' => (int) $externalId))),
                ),
            );
        }

        if ($provider === 'mal') {
            return array(
                'url' => self::JIKAN_BASE . '/manga/' . rawurlencode($externalId) . '/full',
                'options' => array(
                    'method' => 'GET',
                    'headers' => array('Accept: application/json'),
                    'body' => '',
                ),
            );
        }

        return array(
            'url' => self::MANGAUPDATES_BASE . '/series/' . rawurlencode($externalId),
            'options' => array(
                'method' => 'GET',
                'headers' => array('Accept: application/json'),
                'body' => '',
            ),
        );
    }

    private static function executeFetch(string $provider, string $url, array $options, ?callable $httpFetcher): array
    {
        try {
            $resp = $httpFetcher !== null
                ? $httpFetcher($url, $options)
                : self::defaultCurlFetch($url, $options);
        } catch (Throwable $e) {
            return array('ok' => false, 'body' => '', 'error' => 'Gagal menghubungi ' . strtoupper($provider) . ': ' . $e->getMessage());
        }

        if (!is_array($resp)) {
            return array('ok' => false, 'body' => '', 'error' => 'Respons HTTP tidak valid dari ' . strtoupper($provider) . '.');
        }

        $status = isset($resp['status']) ? (int) $resp['status'] : 0;
        $body = isset($resp['body']) && is_string($resp['body']) ? $resp['body'] : '';
        $error = isset($resp['error']) && is_string($resp['error']) ? trim($resp['error']) : '';

        if ($error !== '') {
            return array('ok' => false, 'body' => '', 'error' => 'Koneksi ' . strtoupper($provider) . ' gagal: ' . $error);
        }
        if ($status === 429) {
            return array('ok' => false, 'body' => '', 'error' => 'HTTP 429: Batas permintaan ' . strtoupper($provider) . ' tercapai. Coba lagi sebentar.');
        }
        if ($status < 200 || $status >= 300) {
            return array('ok' => false, 'body' => '', 'error' => 'HTTP ' . $status . ' dari ' . strtoupper($provider) . '.');
        }
        if (trim($body) === '') {
            return array('ok' => false, 'body' => '', 'error' => 'Respons kosong dari ' . strtoupper($provider) . '.');
        }

        return array('ok' => true, 'body' => $body, 'error' => '');
    }

    private static function defaultCurlFetch(string $url, array $options): array
    {
        if (!function_exists('curl_init')) {
            return array('status' => 0, 'body' => '', 'error' => 'Ekstensi PHP cURL tidak tersedia.');
        }

        $ch = curl_init($url);
        if ($ch === false) {
            return array('status' => 0, 'body' => '', 'error' => 'Gagal menginisialisasi cURL.');
        }

        $method = strtoupper((string) ($options['method'] ?? 'GET'));
        $headers = isset($options['headers']) && is_array($options['headers']) ? $options['headers'] : array();
        $body = isset($options['body']) && is_string($options['body']) ? $options['body'] : '';

        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, self::CONNECT_TIMEOUT_SEC);
        curl_setopt($ch, CURLOPT_TIMEOUT, self::DEFAULT_TIMEOUT_SEC);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_USERAGENT, 'IroKomik/1.0 (+PHP)');
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $result = curl_exec($ch);
        $errno = curl_errno($ch);
        $errMsg = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($errno !== 0 || !is_string($result)) {
            return array('status' => 0, 'body' => '', 'error' => $errMsg !== '' ? $errMsg : 'cURL error #' . $errno);
        }

        return array('status' => $status, 'body' => $result, 'error' => '');
    }

    private static function parseSearchResults(string $provider, array $decoded): array
    {
        $items = array();
        if ($provider === 'anilist') {
            $mediaList = $decoded['data']['Page']['media'] ?? array();
            if (is_array($mediaList)) {
                foreach ($mediaList as $m) {
                    if (is_array($m)) {
                        $items[] = self::normalizeAniListMedia($m);
                    }
                }
            }
            return $items;
        }

        if ($provider === 'mal') {
            $list = $decoded['data'] ?? array();
            if (is_array($list)) {
                foreach ($list as $m) {
                    if (is_array($m)) {
                        $items[] = self::normalizeMalManga($m);
                    }
                }
            }
            return $items;
        }

        $results = $decoded['results'] ?? array();
        if (is_array($results)) {
            foreach ($results as $entry) {
                $record = isset($entry['record']) && is_array($entry['record']) ? $entry['record'] : $entry;
                if (is_array($record)) {
                    $items[] = self::normalizeMangaUpdatesSeries($record);
                }
            }
        }

        return $items;
    }

    private static function parseDetailPayload(string $provider, string $externalId, array $decoded): ?array
    {
        if ($provider === 'anilist') {
            $media = $decoded['data']['Media'] ?? null;
            if (!is_array($media)) {
                return null;
            }
            $normalized = self::normalizeAniListMedia($media);
            if ($normalized['external_id'] === '') {
                $normalized['external_id'] = $externalId;
            }
            return $normalized;
        }

        if ($provider === 'mal') {
            $manga = $decoded['data'] ?? null;
            if (!is_array($manga)) {
                return null;
            }
            $normalized = self::normalizeMalManga($manga);
            if ($normalized['external_id'] === '') {
                $normalized['external_id'] = $externalId;
            }
            return $normalized;
        }

        if (!isset($decoded['series_id']) && !isset($decoded['title'])) {
            return null;
        }
        $normalized = self::normalizeMangaUpdatesSeries($decoded);
        if ($normalized['external_id'] === '') {
            $normalized['external_id'] = $externalId;
        }

        return $normalized;
    }

    private static function normalizeAniListMedia(array $m): array
    {
        $titleObj = isset($m['title']) && is_array($m['title']) ? $m['title'] : array();
        $english = trim((string) ($titleObj['english'] ?? ''));
        $romaji = trim((string) ($titleObj['romaji'] ?? ''));
        $native = trim((string) ($titleObj['native'] ?? ''));
        $mainTitle = $english !== '' ? $english : ($romaji !== '' ? $romaji : $native);

        $alts = array();
        foreach (array($romaji, $native) as $alt) {
            if ($alt !== '' && strtolower($alt) !== strtolower($mainTitle)) {
                $alts[] = $alt;
            }
        }
        if (isset($m['synonyms']) && is_array($m['synonyms'])) {
            foreach ($m['synonyms'] as $syn) {
                if (is_string($syn) && trim($syn) !== '' && strtolower(trim($syn)) !== strtolower($mainTitle)) {
                    $alts[] = trim($syn);
                }
            }
        }

        $authors = array();
        $artists = array();
        $edges = $m['staff']['edges'] ?? array();
        if (is_array($edges)) {
            foreach ($edges as $edge) {
                $role = strtolower((string) ($edge['role'] ?? ''));
                $name = trim((string) ($edge['node']['name']['full'] ?? ''));
                if ($name === '') {
                    continue;
                }
                if (strpos($role, 'story') !== false || strpos($role, 'original') !== false || strpos($role, 'writer') !== false) {
                    $authors[] = $name;
                }
                if (strpos($role, 'art') !== false || strpos($role, 'illust') !== false) {
                    $artists[] = $name;
                }
            }
        }

        $country = strtoupper((string) ($m['countryOfOrigin'] ?? 'JP'));
        $type = 'manga';
        if ($country === 'KR') {
            $type = 'manhwa';
        } elseif ($country === 'CN' || $country === 'TW') {
            $type = 'manhua';
        } elseif ($country !== 'JP') {
            $type = 'other';
        }

        $statusMap = array(
            'RELEASING' => 'releasing',
            'FINISHED' => 'finished',
            'HIATUS' => 'hiatus',
            'CANCELLED' => 'discontinued',
            'NOT_YET_RELEASED' => 'not_yet_released',
        );
        $rawStatus = strtoupper((string) ($m['status'] ?? 'RELEASING'));
        $score = isset($m['averageScore']) && is_numeric($m['averageScore'])
            ? round(max(0.0, min(10.0, ((float) $m['averageScore']) / 10.0)), 2)
            : null;
        $cover = (string) ($m['coverImage']['extraLarge'] ?? ($m['coverImage']['large'] ?? ($m['coverImage']['medium'] ?? '')));
        $rawGenres = isset($m['genres']) && is_array($m['genres']) ? array_values(array_map('strval', $m['genres'])) : array();
        $id = isset($m['id']) ? (string) $m['id'] : '';
        $year = isset($m['startDate']['year']) && is_numeric($m['startDate']['year']) ? (int) $m['startDate']['year'] : null;

        return array(
            'provider' => 'anilist',
            'external_id' => $id,
            'external_url' => self::sanitizeExternalUrl((string) ($m['siteUrl'] ?? ($id !== '' ? 'https://anilist.co/manga/' . $id : ''))),
            'external_score' => $score,
            'title' => $mainTitle,
            'alt_titles' => implode(', ', array_values(array_unique($alts))),
            'synopsis' => self::cleanSynopsis((string) ($m['description'] ?? '')),
            'cover_url' => self::sanitizeExternalUrl($cover),
            'type' => $type,
            'status' => $statusMap[$rawStatus] ?? 'releasing',
            'demographic' => 'none',
            'release_year' => $year,
            'author' => implode(', ', array_values(array_unique($authors))),
            'artist' => implode(', ', array_values(array_unique($artists))),
            'raw_genres' => $rawGenres,
            'genres' => self::mapGenresToCatalog($rawGenres),
        );
    }

    private static function normalizeMalManga(array $m): array
    {
        $title = trim((string) ($m['title'] ?? ''));
        $alts = array();
        if (isset($m['titles']) && is_array($m['titles'])) {
            foreach ($m['titles'] as $tObj) {
                $t = is_array($tObj) ? trim((string) ($tObj['title'] ?? '')) : '';
                if ($t !== '' && strtolower($t) !== strtolower($title)) {
                    $alts[] = $t;
                }
            }
        }

        $rawType = strtolower(trim((string) ($m['type'] ?? 'manga')));
        $typeMap = array('manga' => 'manga', 'manhwa' => 'manhwa', 'manhua' => 'manhua');
        $type = $typeMap[$rawType] ?? 'other';

        $rawStatus = strtolower(trim((string) ($m['status'] ?? 'publishing')));
        $status = 'releasing';
        if (strpos($rawStatus, 'finish') !== false) {
            $status = 'finished';
        } elseif (strpos($rawStatus, 'hiatus') !== false) {
            $status = 'hiatus';
        } elseif (strpos($rawStatus, 'discontinu') !== false) {
            $status = 'discontinued';
        } elseif (strpos($rawStatus, 'not yet') !== false) {
            $status = 'not_yet_released';
        }

        $demo = 'none';
        if (isset($m['demographics']) && is_array($m['demographics']) && isset($m['demographics'][0]['name'])) {
            $cand = strtolower(trim((string) $m['demographics'][0]['name']));
            if (in_array($cand, array('shounen', 'seinen', 'shoujo', 'josei'), true)) {
                $demo = $cand;
            }
        }

        $authors = array();
        if (isset($m['authors']) && is_array($m['authors'])) {
            foreach ($m['authors'] as $a) {
                $name = is_array($a) ? trim((string) ($a['name'] ?? '')) : '';
                if ($name !== '') {
                    $authors[] = $name;
                }
            }
        }

        $rawGenres = array();
        if (isset($m['genres']) && is_array($m['genres'])) {
            foreach ($m['genres'] as $g) {
                $gName = is_array($g) ? trim((string) ($g['name'] ?? '')) : '';
                if ($gName !== '') {
                    $rawGenres[] = $gName;
                }
            }
        }

        $id = isset($m['mal_id']) ? (string) $m['mal_id'] : '';
        $year = isset($m['published']['prop']['from']['year']) && is_numeric($m['published']['prop']['from']['year'])
            ? (int) $m['published']['prop']['from']['year']
            : null;
        $score = isset($m['score']) && is_numeric($m['score'])
            ? round(max(0.0, min(10.0, (float) $m['score'])), 2)
            : null;
        $cover = (string) ($m['images']['webp']['large_image_url'] ?? ($m['images']['jpg']['large_image_url'] ?? ($m['images']['jpg']['image_url'] ?? '')));

        return array(
            'provider' => 'mal',
            'external_id' => $id,
            'external_url' => self::sanitizeExternalUrl((string) ($m['url'] ?? ($id !== '' ? 'https://myanimelist.net/manga/' . $id : ''))),
            'external_score' => $score,
            'title' => $title,
            'alt_titles' => implode(', ', array_values(array_unique($alts))),
            'synopsis' => self::cleanSynopsis((string) ($m['synopsis'] ?? '')),
            'cover_url' => self::sanitizeExternalUrl($cover),
            'type' => $type,
            'status' => $status,
            'demographic' => $demo,
            'release_year' => $year,
            'author' => implode(', ', array_values(array_unique($authors))),
            'artist' => '',
            'raw_genres' => $rawGenres,
            'genres' => self::mapGenresToCatalog($rawGenres),
        );
    }

    private static function normalizeMangaUpdatesSeries(array $m): array
    {
        $title = trim((string) ($m['title'] ?? ''));
        $alts = array();
        if (isset($m['associated']) && is_array($m['associated'])) {
            foreach ($m['associated'] as $assoc) {
                $t = is_array($assoc) ? trim((string) ($assoc['title'] ?? '')) : '';
                if ($t !== '' && strtolower($t) !== strtolower($title)) {
                    $alts[] = $t;
                }
            }
        }

        $rawType = strtolower(trim((string) ($m['type'] ?? 'manga')));
        $typeMap = array('manga' => 'manga', 'manhwa' => 'manhwa', 'manhua' => 'manhua');
        $type = $typeMap[$rawType] ?? 'other';

        $rawStatus = strtolower(trim((string) ($m['status'] ?? '')));
        $status = 'releasing';
        if (strpos($rawStatus, 'complete') !== false || strpos($rawStatus, 'finish') !== false) {
            $status = 'finished';
        } elseif (strpos($rawStatus, 'hiatus') !== false) {
            $status = 'hiatus';
        } elseif (strpos($rawStatus, 'cancel') !== false || strpos($rawStatus, 'discontinu') !== false) {
            $status = 'discontinued';
        }

        $authors = array();
        $artists = array();
        if (isset($m['authors']) && is_array($m['authors'])) {
            foreach ($m['authors'] as $a) {
                if (!is_array($a)) {
                    continue;
                }
                $name = trim((string) ($a['name'] ?? ''));
                $role = strtolower((string) ($a['type'] ?? 'author'));
                if ($name === '') {
                    continue;
                }
                if ($role === 'artist') {
                    $artists[] = $name;
                } else {
                    $authors[] = $name;
                }
            }
        }

        $rawGenres = array();
        if (isset($m['genres']) && is_array($m['genres'])) {
            foreach ($m['genres'] as $g) {
                $gName = is_array($g) ? trim((string) ($g['genre'] ?? '')) : '';
                if ($gName !== '') {
                    $rawGenres[] = $gName;
                }
            }
        }

        $id = isset($m['series_id']) ? (string) $m['series_id'] : '';
        $year = isset($m['year']) && is_numeric($m['year']) ? (int) $m['year'] : null;
        $score = isset($m['bayesian_rating']) && is_numeric($m['bayesian_rating'])
            ? round(max(0.0, min(10.0, (float) $m['bayesian_rating'])), 2)
            : null;
        $cover = (string) ($m['image']['url']['original'] ?? ($m['image']['url']['thumb'] ?? ''));

        return array(
            'provider' => 'mangaupdates',
            'external_id' => $id,
            'external_url' => self::sanitizeExternalUrl((string) ($m['url'] ?? '')),
            'external_score' => $score,
            'title' => $title,
            'alt_titles' => implode(', ', array_values(array_unique($alts))),
            'synopsis' => self::cleanSynopsis((string) ($m['description'] ?? '')),
            'cover_url' => self::sanitizeExternalUrl($cover),
            'type' => $type,
            'status' => $status,
            'demographic' => 'none',
            'release_year' => $year,
            'author' => implode(', ', array_values(array_unique($authors))),
            'artist' => implode(', ', array_values(array_unique($artists))),
            'raw_genres' => $rawGenres,
            'genres' => self::mapGenresToCatalog($rawGenres),
        );
    }

    private static function cleanSynopsis(string $raw): string
    {
        $stripped = strip_tags(str_replace(array('<br>', '<br/>', '<br />', '</p>'), "\n", $raw));
        $decoded = html_entity_decode($stripped, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $normalized = preg_replace("/\n{3,}/", "\n\n", str_replace("\r\n", "\n", $decoded));

        return trim(is_string($normalized) ? $normalized : $decoded);
    }

    private static function sanitizeExternalUrl(string $url): string
    {
        $clean = trim($url);
        if ($clean === '' || strpos($clean, "\0") !== false || preg_match('/[\x00-\x1F\x7F]/', $clean) === 1) {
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

    private static function cachePath(string $provider, string $externalId): string
    {
        $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'tracker';
        return $dir . DIRECTORY_SEPARATOR . hash('sha256', $provider . ':' . $externalId) . '.json';
    }

    private static function readCache(string $provider, string $externalId): ?array
    {
        $path = self::cachePath($provider, $externalId);
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }

        $ttlMin = (int) get_setting('tracker_cache_ttl_min', (string) self::DEFAULT_CACHE_TTL_MIN);
        if ($ttlMin < 1) {
            $ttlMin = 1;
        } elseif ($ttlMin > 1440) {
            $ttlMin = 1440;
        }

        $mtime = filemtime($path);
        if ($mtime === false || (time() - $mtime) > ($ttlMin * 60)) {
            return null;
        }

        $raw = file_get_contents($path);
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }

    private static function writeCache(string $provider, string $externalId, array $data): void
    {
        $path = self::cachePath($provider, $externalId);
        $dir = dirname($path);
        $cacheRoot = dirname($dir);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        if (is_dir($cacheRoot) && is_writable($cacheRoot)) {
            $htaccessPath = $cacheRoot . DIRECTORY_SEPARATOR . '.htaccess';
            if (!is_file($htaccessPath)) {
                $denyRules = "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n";
                @file_put_contents($htaccessPath, $denyRules, LOCK_EX);
            }
        }
        if (is_dir($dir) && is_writable($dir)) {
            $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (is_string($encoded)) {
                @file_put_contents($path, $encoded, LOCK_EX);
            }
        }
    }

    private static function mergeGenreArrays(array $existing, array $fetched): array
    {
        $out = array();
        $seen = array();
        foreach (array_merge($existing, $fetched) as $item) {
            $key = is_array($item) && isset($item['id'])
                ? 'id:' . (int) $item['id']
                : (is_scalar($item) ? 's:' . self::normalizeKey((string) $item) : '');
            if ($key !== '' && !isset($seen[$key])) {
                $seen[$key] = true;
                $out[] = $item;
            }
        }

        return $out;
    }

    private static function normalizeKey(string $value): string
    {
        $lower = function_exists('mb_strtolower')
            ? mb_strtolower(trim($value), 'UTF-8')
            : strtolower(trim($value));
        $clean = preg_replace('/\s+/', ' ', $lower);

        return is_string($clean) ? $clean : $lower;
    }

    private static function genreSynonymMap(): array
    {
        return array(
            'aksi' => 'action',
            'laga' => 'action',
            'petualangan' => 'adventure',
            'komedi' => 'comedy',
            'kriminal' => 'crime',
            'kejahatan' => 'crime',
            'fantasi' => 'fantasy',
            'sejarah' => 'historical',
            'horor' => 'horror',
            'misteri' => 'mystery',
            'psikologis' => 'psychological',
            'romansa' => 'romance',
            'romantis' => 'romance',
            'fiksi ilmiah' => 'sci-fi',
            'science fiction' => 'sci-fi',
            'keseharian' => 'slice-of-life',
            'kehidupan sehari-hari' => 'slice-of-life',
            'olahraga' => 'sports',
            'tragedi' => 'tragedy',
            'martial arts' => 'wuxia',
            'silat' => 'wuxia',
            'bl' => 'boys-love',
            'yaoi' => 'boys-love',
            'gl' => 'girls-love',
            'yuri' => 'girls-love',
            'dewasa' => 'adult',
            'medis' => 'medical',
            'filosofis' => 'philosophical',
        );
    }

    private static function errorResponse(string $provider, string $message): array
    {
        return array(
            'ok' => false,
            'provider' => $provider,
            'items' => array(),
            'data' => null,
            'error' => $message,
        );
    }
}
