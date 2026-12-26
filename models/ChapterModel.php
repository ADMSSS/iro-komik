<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/helpers.php';

class ChapterModel
{
    private const MAX_PAGE_BYTES = 10485760; // 10 MB per page
    private const MAX_ZIP_ENTRIES = 500;
    private const MAX_ZIP_TOTAL_BYTES = 209715200; // 200 MB uncompressed total
    private const MAX_URLS_PER_CHAPTER = 500;
    private const MAX_URL_LENGTH = 512;
    private const MAX_CHAPTER_NUMBER = 999999.99;

    private const ALLOWED_EXT_TO_MIME = array(
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    );

    public static function listByComic(
        int $comicId,
        string $search = '',
        string $order = 'desc',
        int $page = 1,
        int $perPage = 20,
        ?int $userId = null
    ): array {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));

        if ($comicId <= 0) {
            return self::buildPageResult(array(), 0, $page, $perPage);
        }

        $pdo = db();
        $whereClauses = array('ch.comic_id = :comic_id');
        $params = array(':comic_id' => $comicId);

        $searchTrimmed = trim($search);
        if ($searchTrimmed !== '') {
            $pattern = '%' . self::escapeLike($searchTrimmed) . '%';
            $whereClauses[] = '(ch.title LIKE :q_title ESCAPE \'!\''
                . ' OR CAST(ch.chapter_number AS CHAR) LIKE :q_num ESCAPE \'!\')';
            $params[':q_title'] = $pattern;
            $params[':q_num'] = $pattern;
        }

        $whereSql = ' WHERE ' . implode(' AND ', $whereClauses);

        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM chapters ch' . $whereSql);
        self::bindParams($countStmt, $params);
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        if ($total === 0) {
            return self::buildPageResult(array(), 0, $page, $perPage);
        }

        $direction = strtolower(trim($order)) === 'asc' ? 'ASC' : 'DESC';
        $offset = ($page - 1) * $perPage;
        $hasUser = ($userId !== null && $userId > 0);

        $readExpr = $hasUser
            ? 'EXISTS (SELECT 1 FROM reading_history rh WHERE rh.user_id = :rh_uid AND rh.chapter_id = ch.id) AS is_read'
            : '0 AS is_read';

        $sql = 'SELECT ch.id, ch.comic_id, ch.chapter_number, ch.title, ch.views_count, ch.published_at, ' . $readExpr
            . ' FROM chapters ch'
            . $whereSql
            . ' ORDER BY ch.chapter_number ' . $direction . ', ch.id ' . $direction
            . ' LIMIT :limit OFFSET :offset';

        $stmt = $pdo->prepare($sql);
        self::bindParams($stmt, $params);
        if ($hasUser) {
            $stmt->bindValue(':rh_uid', $userId, PDO::PARAM_INT);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = array();
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $items[] = self::castChapterListItem($row);
        }

        return self::buildPageResult($items, $total, $page, $perPage);
    }

    public static function getAllChaptersSummary(int $comicId, ?int $userId = null): array
    {
        if ($comicId <= 0) {
            return array();
        }

        $hasUser = ($userId !== null && $userId > 0);
        $readExpr = $hasUser
            ? 'EXISTS (SELECT 1 FROM reading_history rh WHERE rh.user_id = :rh_uid AND rh.chapter_id = ch.id) AS is_read'
            : '0 AS is_read';

        $sql = 'SELECT ch.id, ch.comic_id, ch.chapter_number, ch.title, ch.views_count, ch.published_at, ' . $readExpr
            . ' FROM chapters ch'
            . ' WHERE ch.comic_id = :comic_id';

        $stmt = db()->prepare($sql);
        $stmt->bindValue(':comic_id', $comicId, PDO::PARAM_INT);
        if ($hasUser) {
            $stmt->bindValue(':rh_uid', $userId, PDO::PARAM_INT);
        }
        $stmt->execute();

        $items = array();
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $items[] = self::castChapterListItem($row);
        }

        usort($items, static function (array $a, array $b): int {
            $cmp = compare_chapter_numbers($a['chapter_number'], $b['chapter_number']);
            if ($cmp !== 0) {
                return $cmp;
            }
            return $a['id'] <=> $b['id'];
        });

        return $items;
    }

    public static function getChapterWithPages(int $chapterId): ?array
    {
        if ($chapterId <= 0) {
            return null;
        }

        $pdo = db();
        $sql = 'SELECT ch.id, ch.comic_id, ch.chapter_number, ch.title, ch.views_count, ch.published_at,'
            . ' c.title AS comic_title, c.slug AS comic_slug'
            . ' FROM chapters ch'
            . ' INNER JOIN comics c ON c.id = ch.comic_id'
            . ' WHERE ch.id = :id'
            . ' LIMIT 1';

        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':id', $chapterId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return null;
        }

        $comicId = (int) $row['comic_id'];

        $pageStmt = $pdo->prepare(
            'SELECT id, chapter_id, page_number, image_source_type, image_path'
            . ' FROM chapter_pages'
            . ' WHERE chapter_id = :chapter_id'
            . ' ORDER BY page_number ASC, id ASC'
        );
        $pageStmt->bindValue(':chapter_id', $chapterId, PDO::PARAM_INT);
        $pageStmt->execute();

        $pages = array();
        foreach ($pageStmt->fetchAll(PDO::FETCH_ASSOC) as $pageRow) {
            $pages[] = array(
                'id' => (int) $pageRow['id'],
                'chapter_id' => (int) $pageRow['chapter_id'],
                'page_number' => (int) $pageRow['page_number'],
                'image_source_type' => (string) $pageRow['image_source_type'],
                'image_path' => (string) $pageRow['image_path'],
            );
        }

        $nav = self::resolveSiblingNavigation($comicId, $chapterId);

        return array(
            'id' => (int) $row['id'],
            'comic_id' => $comicId,
            'chapter_number' => (float) $row['chapter_number'],
            'title' => (string) $row['title'],
            'views_count' => (int) $row['views_count'],
            'published_at' => (string) $row['published_at'],
            'comic_title' => (string) $row['comic_title'],
            'comic_slug' => (string) $row['comic_slug'],
            'pages' => $pages,
            'prev_chapter_id' => $nav['prev_chapter_id'],
            'next_chapter_id' => $nav['next_chapter_id'],
        );
    }

    public static function validateZipEntries(string $zipPath): array
    {
        self::assertZipRuntimeAvailable();

        $zip = self::openZipArchive($zipPath);
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo === false) {
            $zip->close();
            throw new RuntimeException('Gagal menginisialisasi pemeriksaan MIME fileinfo.');
        }

        try {
            return self::validateOpenZip($zip, $finfo);
        } finally {
            finfo_close($finfo);
            $zip->close();
        }
    }

    public static function createFromUploadedFiles(
        int $comicId,
        float $chapterNum,
        string $title,
        array $files,
        int $adminId,
        bool $requireUploadedFile = true,
        bool $preserveOrder = false
    ): int {
        $normalizedNum = self::validateChapterMetadata($comicId, $chapterNum);
        $cleanTitle = self::normalizeChapterTitle($title);
        $normalizedFiles = self::normalizeUploadedFiles($files);

        if (count($normalizedFiles) === 0) {
            throw new InvalidArgumentException('Tidak ada file gambar yang diunggah.');
        }

        $validated = array();
        foreach ($normalizedFiles as $index => $file) {
            $check = validate_image_upload($file, self::MAX_PAGE_BYTES, $requireUploadedFile);
            if (!$check['ok']) {
                throw new InvalidArgumentException((string) $check['error']);
            }
            $validated[] = array(
                'index' => $index,
                'name' => (string) $file['name'],
                'tmp_name' => (string) $file['tmp_name'],
                'ext' => (string) $check['ext'],
            );
        }

        if (!$preserveOrder) {
            usort($validated, static function (array $a, array $b): int {
                $cmp = strnatcasecmp($a['name'], $b['name']);
                if ($cmp !== 0) {
                    return $cmp;
                }
                return $a['index'] <=> $b['index'];
            });
        }

        $paths = self::buildChapterStoragePaths($comicId, $normalizedNum);
        $pdo = db();
        $writtenFiles = array();
        $createdDirs = array();
        $chapterId = 0;

        $pdo->beginTransaction();
        try {
            $chapterId = self::insertChapterRow($pdo, $comicId, $normalizedNum, $cleanTitle, $adminId);
            self::ensureStorageDirectories($paths, $createdDirs);

            $pageStmt = $pdo->prepare(
                'INSERT INTO chapter_pages (chapter_id, page_number, image_source_type, image_path)'
                . ' VALUES (:chapter_id, :page_number, :source_type, :image_path)'
            );

            foreach ($validated as $pos => $item) {
                $pageNumber = $pos + 1;
                $filename = sprintf('%03d.%s', $pageNumber, $item['ext']);
                $destPath = $paths['abs_dir'] . DIRECTORY_SEPARATOR . $filename;

                $moved = $requireUploadedFile
                    ? move_uploaded_file($item['tmp_name'], $destPath)
                    : copy($item['tmp_name'], $destPath);

                clearstatcache(true, $destPath);
                if (is_file($destPath)) {
                    $writtenFiles[] = $destPath;
                }

                if (!$moved || !is_file($destPath)) {
                    throw new RuntimeException('Gagal menyimpan halaman gambar: ' . $filename);
                }

                $pageStmt->bindValue(':chapter_id', $chapterId, PDO::PARAM_INT);
                $pageStmt->bindValue(':page_number', $pageNumber, PDO::PARAM_INT);
                $pageStmt->bindValue(':source_type', 'local', PDO::PARAM_STR);
                $pageStmt->bindValue(':image_path', $paths['rel_prefix'] . $filename, PDO::PARAM_STR);
                $pageStmt->execute();
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            self::cleanupWrittenArtifacts($writtenFiles, $createdDirs);
            throw $e;
        }

        return $chapterId;
    }

    public static function createFromZip(
        int $comicId,
        float $chapterNum,
        string $title,
        string $zipTmpPath,
        int $adminId
    ): int {
        $normalizedNum = self::validateChapterMetadata($comicId, $chapterNum);
        $cleanTitle = self::normalizeChapterTitle($title);
        self::assertZipRuntimeAvailable();

        $zip = self::openZipArchive($zipTmpPath);
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo === false) {
            $zip->close();
            throw new RuntimeException('Gagal menginisialisasi pemeriksaan MIME fileinfo.');
        }

        $paths = self::buildChapterStoragePaths($comicId, $normalizedNum);
        $pdo = db();
        $writtenFiles = array();
        $createdDirs = array();
        $chapterId = 0;

        try {
            $entries = self::validateOpenZip($zip, $finfo);

            $pdo->beginTransaction();
            $chapterId = self::insertChapterRow($pdo, $comicId, $normalizedNum, $cleanTitle, $adminId);
            self::ensureStorageDirectories($paths, $createdDirs);

            $pageStmt = $pdo->prepare(
                'INSERT INTO chapter_pages (chapter_id, page_number, image_source_type, image_path)'
                . ' VALUES (:chapter_id, :page_number, :source_type, :image_path)'
            );

            foreach ($entries as $pos => $entry) {
                $bytes = self::readZipEntryBytes($zip, $entry['name'], self::MAX_PAGE_BYTES);
                $actualSize = strlen($bytes);
                if ($actualSize <= 0 || $actualSize > self::MAX_PAGE_BYTES || $actualSize !== $entry['size']) {
                    throw new InvalidArgumentException('Ukuran aktual entry ZIP tidak sesuai saat ekstraksi: ' . $entry['name']);
                }

                $detectedMime = finfo_buffer($finfo, $bytes);
                if (!is_string($detectedMime) || $detectedMime !== $entry['mime']) {
                    throw new InvalidArgumentException('Validasi ulang MIME gagal untuk entry ZIP: ' . $entry['name']);
                }

                $pageNumber = $pos + 1;
                $filename = sprintf('%03d.%s', $pageNumber, self::canonicalImageExtension($detectedMime));
                $destPath = $paths['abs_dir'] . DIRECTORY_SEPARATOR . $filename;

                $written = file_put_contents($destPath, $bytes, LOCK_EX);
                clearstatcache(true, $destPath);
                if (is_file($destPath)) {
                    $writtenFiles[] = $destPath;
                }

                if ($written === false || $written !== $actualSize) {
                    throw new RuntimeException('Gagal menulis halaman gambar dari ZIP: ' . $filename);
                }

                $pageStmt->bindValue(':chapter_id', $chapterId, PDO::PARAM_INT);
                $pageStmt->bindValue(':page_number', $pageNumber, PDO::PARAM_INT);
                $pageStmt->bindValue(':source_type', 'local', PDO::PARAM_STR);
                $pageStmt->bindValue(':image_path', $paths['rel_prefix'] . $filename, PDO::PARAM_STR);
                $pageStmt->execute();
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            self::cleanupWrittenArtifacts($writtenFiles, $createdDirs);
            throw $e;
        } finally {
            finfo_close($finfo);
            $zip->close();
        }

        return $chapterId;
    }

    public static function createFromUrlList(
        int $comicId,
        float $chapterNum,
        string $title,
        array $urls,
        int $adminId
    ): int {
        $normalizedNum = self::validateChapterMetadata($comicId, $chapterNum);
        $cleanTitle = self::normalizeChapterTitle($title);
        $validUrls = self::validateUrlList($urls);

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $chapterId = self::insertChapterRow($pdo, $comicId, $normalizedNum, $cleanTitle, $adminId);
            $pageStmt = $pdo->prepare(
                'INSERT INTO chapter_pages (chapter_id, page_number, image_source_type, image_path)'
                . ' VALUES (:chapter_id, :page_number, :source_type, :image_path)'
            );

            foreach ($validUrls as $pos => $url) {
                $pageStmt->bindValue(':chapter_id', $chapterId, PDO::PARAM_INT);
                $pageStmt->bindValue(':page_number', $pos + 1, PDO::PARAM_INT);
                $pageStmt->bindValue(':source_type', 'url', PDO::PARAM_STR);
                $pageStmt->bindValue(':image_path', $url, PDO::PARAM_STR);
                $pageStmt->execute();
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return $chapterId;
    }

    public static function incrementViews(int $chapterId): void
    {
        if ($chapterId <= 0) {
            return;
        }

        $stmt = db()->prepare('UPDATE chapters SET views_count = views_count + 1 WHERE id = :id');
        $stmt->bindValue(':id', $chapterId, PDO::PARAM_INT);
        $stmt->execute();
    }

    public static function deleteChapter(int $chapterId): bool
    {
        if ($chapterId <= 0) {
            return false;
        }

        $pdo = db();
        $stmt = $pdo->prepare('SELECT id, comic_id, chapter_number FROM chapters WHERE id = :id LIMIT 1');
        $stmt->bindValue(':id', $chapterId, PDO::PARAM_INT);
        $stmt->execute();
        $chapter = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($chapter === false) {
            return false;
        }

        $pageStmt = $pdo->prepare(
            "SELECT image_path FROM chapter_pages WHERE chapter_id = :chapter_id AND image_source_type = 'local'"
        );
        $pageStmt->bindValue(':chapter_id', $chapterId, PDO::PARAM_INT);
        $pageStmt->execute();
        $localPaths = $pageStmt->fetchAll(PDO::FETCH_COLUMN);

        $delStmt = $pdo->prepare('DELETE FROM chapters WHERE id = :id');
        $delStmt->bindValue(':id', $chapterId, PDO::PARAM_INT);
        $delStmt->execute();

        if ($delStmt->rowCount() <= 0) {
            return false;
        }

        self::cleanupLocalChapterFiles(
            (int) $chapter['comic_id'],
            (float) $chapter['chapter_number'],
            is_array($localPaths) ? $localPaths : array()
        );

        return true;
    }

    private static function assertZipRuntimeAvailable(): void
    {
        if (!extension_loaded('zip')) {
            throw new RuntimeException('Ekstensi PHP zip tidak aktif. Jalankan PHP dengan ekstensi zip.');
        }
        if (!function_exists('finfo_open')) {
            throw new RuntimeException('Ekstensi PHP fileinfo tidak tersedia.');
        }
    }

    private static function openZipArchive(string $zipPath): ZipArchive
    {
        if ($zipPath === '' || !is_file($zipPath) || !is_readable($zipPath)) {
            throw new InvalidArgumentException('File arsip ZIP tidak ditemukan atau tidak dapat dibaca.');
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new InvalidArgumentException('Arsip ZIP tidak valid atau rusak.');
        }

        return $zip;
    }

    private static function validateOpenZip(ZipArchive $zip, $finfo): array
    {
        $numFiles = $zip->numFiles;
        if ($numFiles <= 0) {
            throw new InvalidArgumentException('Arsip ZIP kosong.');
        }
        if ($numFiles > self::MAX_ZIP_ENTRIES) {
            throw new InvalidArgumentException('Jumlah entry dalam ZIP melebihi batas maksimum.');
        }

        $validEntries = array();
        $seenExact = array();
        $seenLower = array();
        $reportedTotalBytes = 0;
        $actualTotalBytes = 0;

        for ($i = 0; $i < $numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if (!is_array($stat)) {
                throw new InvalidArgumentException('Entry ZIP tidak dapat dibaca.');
            }

            $rawName = isset($stat['name']) ? (string) $stat['name'] : '';
            self::assertSafeZipEntryPath($rawName);
            self::assertSafeZipEntryMode($zip, $i, $rawName);

            $lowerName = function_exists('mb_strtolower')
                ? mb_strtolower($rawName, 'UTF-8')
                : strtolower($rawName);
            if (isset($seenExact[$rawName]) || isset($seenLower[$lowerName])) {
                throw new InvalidArgumentException('Nama entry duplikat terdeteksi di dalam ZIP: ' . $rawName);
            }
            $seenExact[$rawName] = true;
            $seenLower[$lowerName] = true;

            if (substr($rawName, -1) === '/') {
                continue;
            }

            $basename = basename($rawName);
            if ($basename === '' || $basename[0] === '.') {
                throw new InvalidArgumentException('Nama file tidak valid di dalam ZIP: ' . $rawName);
            }

            $ext = strtolower((string) pathinfo($rawName, PATHINFO_EXTENSION));
            if (!isset(self::ALLOWED_EXT_TO_MIME[$ext])) {
                throw new InvalidArgumentException('Ekstensi file tidak diizinkan di dalam ZIP: ' . $rawName);
            }

            $reportedSize = isset($stat['size']) ? (int) $stat['size'] : 0;
            if ($reportedSize <= 0 || $reportedSize > self::MAX_PAGE_BYTES) {
                throw new InvalidArgumentException('Ukuran file di dalam ZIP tidak valid: ' . $rawName);
            }

            $reportedTotalBytes += $reportedSize;
            if ($reportedTotalBytes > self::MAX_ZIP_TOTAL_BYTES) {
                throw new InvalidArgumentException('Total ukuran isi arsip ZIP melebihi batas maksimum.');
            }

            $bytes = self::readZipEntryBytes($zip, $rawName, self::MAX_PAGE_BYTES);
            $actualSize = strlen($bytes);
            if ($actualSize <= 0 || $actualSize > self::MAX_PAGE_BYTES || $actualSize !== $reportedSize) {
                throw new InvalidArgumentException('Ukuran aktual file di dalam ZIP tidak valid: ' . $rawName);
            }

            $actualTotalBytes += $actualSize;
            if ($actualTotalBytes > self::MAX_ZIP_TOTAL_BYTES) {
                throw new InvalidArgumentException('Total ukuran aktual arsip ZIP melebihi batas maksimum.');
            }

            $detectedMime = finfo_buffer($finfo, $bytes);
            if (!is_string($detectedMime) || $detectedMime !== self::ALLOWED_EXT_TO_MIME[$ext]) {
                throw new InvalidArgumentException('Tipe MIME file di dalam ZIP tidak sesuai gambar valid: ' . $rawName);
            }

            $validEntries[] = array(
                'index' => $i,
                'name' => $rawName,
                'basename' => $basename,
                'mime' => $detectedMime,
                'ext' => self::canonicalImageExtension($detectedMime),
                'size' => $actualSize,
            );
        }

        if (count($validEntries) === 0) {
            throw new InvalidArgumentException('Tidak ada file gambar valid di dalam arsip ZIP.');
        }

        usort($validEntries, static function (array $a, array $b): int {
            $cmp = strnatcasecmp($a['name'], $b['name']);
            if ($cmp !== 0) {
                return $cmp;
            }
            return $a['index'] <=> $b['index'];
        });

        return $validEntries;
    }

    private static function assertSafeZipEntryPath(string $rawName): void
    {
        if ($rawName === '' || strpos($rawName, "\0") !== false) {
            throw new InvalidArgumentException('Path entry ZIP kosong atau mengandung null byte.');
        }
        if (strpos($rawName, '\\') !== false) {
            throw new InvalidArgumentException('Path entry ZIP tidak boleh mengandung backslash: ' . $rawName);
        }
        if ($rawName[0] === '/' || preg_match('/^[a-zA-Z]:/', $rawName) === 1) {
            throw new InvalidArgumentException('Path absolut tidak diizinkan di dalam ZIP: ' . $rawName);
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $rawName) === 1) {
            throw new InvalidArgumentException('Karakter kontrol tidak diizinkan di path ZIP.');
        }
        if (strpos($rawName, '..') !== false) {
            throw new InvalidArgumentException('Path traversal terdeteksi di dalam ZIP: ' . $rawName);
        }

        $trimmed = rtrim($rawName, '/');
        if ($trimmed === '') {
            throw new InvalidArgumentException('Path entry ZIP tidak valid.');
        }

        $segments = explode('/', $trimmed);
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new InvalidArgumentException('Segmen path tidak valid di dalam ZIP: ' . $rawName);
            }
        }
    }

    private static function assertSafeZipEntryMode(ZipArchive $zip, int $index, string $rawName): void
    {
        $opsys = 0;
        $attr = 0;
        if (!$zip->getExternalAttributesIndex($index, $opsys, $attr)) {
            return;
        }
        if ($opsys !== ZipArchive::OPSYS_UNIX) {
            return;
        }

        $mode = ($attr >> 16) & 0xFFFF;
        $fileType = $mode & 0xF000;
        if ($fileType !== 0 && $fileType !== 0x8000 && $fileType !== 0x4000) {
            throw new InvalidArgumentException('Symlink atau tipe file khusus tidak diizinkan di dalam ZIP: ' . $rawName);
        }
    }

    private static function readZipEntryBytes(ZipArchive $zip, string $entryName, int $maxBytes): string
    {
        $stream = $zip->getStream($entryName);
        if (!is_resource($stream)) {
            throw new InvalidArgumentException('Gagal membaca isi entry ZIP: ' . $entryName);
        }

        try {
            $buffer = '';
            $limit = $maxBytes + 1;
            while (!feof($stream) && strlen($buffer) < $limit) {
                $chunk = fread($stream, min(65536, $limit - strlen($buffer)));
                if ($chunk === false) {
                    throw new RuntimeException('Gagal membaca stream entry ZIP: ' . $entryName);
                }
                if ($chunk === '') {
                    break;
                }
                $buffer .= $chunk;
            }
            return $buffer;
        } finally {
            fclose($stream);
        }
    }

    private static function canonicalImageExtension(string $mime): string
    {
        if ($mime === 'image/jpeg') {
            return 'jpg';
        }
        if ($mime === 'image/png') {
            return 'png';
        }
        if ($mime === 'image/webp') {
            return 'webp';
        }
        throw new InvalidArgumentException('Tipe MIME gambar tidak didukung: ' . $mime);
    }

    private static function validateChapterMetadata(int $comicId, float $chapterNum): float
    {
        if ($comicId <= 0) {
            throw new InvalidArgumentException('ID komik tidak valid.');
        }
        if (is_nan($chapterNum) || is_infinite($chapterNum) || $chapterNum < 0.0 || $chapterNum > self::MAX_CHAPTER_NUMBER) {
            throw new InvalidArgumentException('Nomor bab tidak valid.');
        }

        return round($chapterNum, 2);
    }

    private static function normalizeChapterTitle(string $title): string
    {
        $trimmed = trim($title);
        if (function_exists('mb_substr')) {
            return mb_substr($trimmed, 0, 255, 'UTF-8');
        }

        return substr($trimmed, 0, 255);
    }

    private static function normalizeUploadedFiles(array $files): array
    {
        if (count($files) === 0) {
            return array();
        }

        if (isset($files['name']) && is_array($files['name'])) {
            $list = array();
            foreach ($files['name'] as $idx => $name) {
                $list[] = array(
                    'name' => $name,
                    'tmp_name' => $files['tmp_name'][$idx] ?? '',
                    'size' => $files['size'][$idx] ?? 0,
                    'error' => $files['error'][$idx] ?? UPLOAD_ERR_NO_FILE,
                );
            }
            return $list;
        }

        $list = array();
        foreach ($files as $file) {
            if (!is_array($file)) {
                throw new InvalidArgumentException('Format data file upload tidak valid.');
            }
            $list[] = $file;
        }

        return $list;
    }

    private static function validateUrlList(array $urls): array
    {
        $valid = array();
        foreach ($urls as $raw) {
            if (!is_string($raw)) {
                throw new InvalidArgumentException('Setiap entri URL harus berupa string.');
            }
            $url = trim($raw);
            if ($url === '') {
                continue;
            }
            if (strlen($url) > self::MAX_URL_LENGTH || preg_match('/[\s\x00-\x1F\x7F]/', $url) === 1) {
                throw new InvalidArgumentException('URL gambar tidak valid: ' . $url);
            }
            if (filter_var($url, FILTER_VALIDATE_URL) === false) {
                throw new InvalidArgumentException('Format URL gambar tidak valid: ' . $url);
            }

            $parts = parse_url($url);
            $scheme = is_array($parts) && isset($parts['scheme']) ? strtolower((string) $parts['scheme']) : '';
            $host = is_array($parts) && isset($parts['host']) ? trim((string) $parts['host']) : '';

            if (!in_array($scheme, array('http', 'https'), true) || $host === '') {
                throw new InvalidArgumentException('URL gambar hanya boleh memakai skema http atau https: ' . $url);
            }

            $valid[] = $url;
        }

        if (count($valid) === 0) {
            throw new InvalidArgumentException('Daftar URL gambar tidak boleh kosong.');
        }
        if (count($valid) > self::MAX_URLS_PER_CHAPTER) {
            throw new InvalidArgumentException('Jumlah URL gambar melebihi batas maksimum.');
        }

        return $valid;
    }

    private static function insertChapterRow(
        PDO $pdo,
        int $comicId,
        float $chapterNum,
        string $title,
        int $adminId
    ): int {
        $stmt = $pdo->prepare(
            'INSERT INTO chapters (comic_id, chapter_number, title, views_count, published_at, created_by)'
            . ' VALUES (:comic_id, :chapter_number, :title, 0, NOW(), :created_by)'
        );
        $stmt->bindValue(':comic_id', $comicId, PDO::PARAM_INT);
        $stmt->bindValue(':chapter_number', number_format($chapterNum, 2, '.', ''), PDO::PARAM_STR);
        $stmt->bindValue(':title', $title, PDO::PARAM_STR);
        if ($adminId > 0) {
            $stmt->bindValue(':created_by', $adminId, PDO::PARAM_INT);
        } else {
            $stmt->bindValue(':created_by', null, PDO::PARAM_NULL);
        }
        $stmt->execute();

        return (int) $pdo->lastInsertId();
    }

    private static function buildChapterStoragePaths(int $comicId, float $chapterNum): array
    {
        $formatted = format_chapter_number($chapterNum);
        $uploadsRoot = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'comics';
        $comicDir = $uploadsRoot . DIRECTORY_SEPARATOR . $comicId;
        $chapterDir = $comicDir . DIRECTORY_SEPARATOR . 'ch-' . $formatted;
        $relPrefix = 'uploads/comics/' . $comicId . '/ch-' . $formatted . '/';

        return array(
            'root' => $uploadsRoot,
            'comic_dir' => $comicDir,
            'abs_dir' => $chapterDir,
            'rel_prefix' => $relPrefix,
        );
    }

    private static function ensureStorageDirectories(array $paths, array &$createdDirs): void
    {
        $targets = array($paths['root'], $paths['comic_dir'], $paths['abs_dir']);
        foreach ($targets as $dir) {
            if (!is_dir($dir)) {
                if (!mkdir($dir, 0755, true) && !is_dir($dir)) {
                    throw new RuntimeException('Gagal membuat direktori penyimpanan bab.');
                }
                if ($dir !== $paths['root']) {
                    $createdDirs[] = $dir;
                }
            }
        }
    }

    private static function cleanupWrittenArtifacts(array $writtenFiles, array $createdDirs): void
    {
        foreach ($writtenFiles as $filePath) {
            if (is_file($filePath)) {
                @unlink($filePath);
            }
        }

        $dirs = array_reverse($createdDirs);
        foreach ($dirs as $dir) {
            if (is_dir($dir) && self::isDirectoryEmpty($dir)) {
                @rmdir($dir);
            }
        }
    }

    private static function cleanupLocalChapterFiles(int $comicId, float $chapterNum, array $localPaths): void
    {
        $paths = self::buildChapterStoragePaths($comicId, $chapterNum);
        $realRoot = realpath($paths['root']);
        if ($realRoot === false) {
            return;
        }
        $rootPrefix = rtrim($realRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $projectRoot = dirname(__DIR__);

        foreach ($localPaths as $relPath) {
            if (!is_string($relPath) || $relPath === '') {
                continue;
            }
            $normalizedRel = str_replace('/', DIRECTORY_SEPARATOR, ltrim($relPath, '/\\'));
            $candidate = $projectRoot . DIRECTORY_SEPARATOR . $normalizedRel;
            $realTarget = realpath($candidate);
            if ($realTarget === false || !is_file($realTarget)) {
                continue;
            }
            if (strpos($realTarget, $rootPrefix) !== 0) {
                continue;
            }
            @unlink($realTarget);
        }

        if (is_dir($paths['abs_dir']) && self::isDirectoryEmpty($paths['abs_dir'])) {
            @rmdir($paths['abs_dir']);
        }
        if (is_dir($paths['comic_dir']) && self::isDirectoryEmpty($paths['comic_dir'])) {
            @rmdir($paths['comic_dir']);
        }
    }

    private static function isDirectoryEmpty(string $dir): bool
    {
        $entries = @scandir($dir);
        if (!is_array($entries)) {
            return false;
        }

        return count(array_diff($entries, array('.', '..'))) === 0;
    }

    private static function resolveSiblingNavigation(int $comicId, int $chapterId): array
    {
        $stmt = db()->prepare('SELECT id, chapter_number FROM chapters WHERE comic_id = :comic_id');
        $stmt->bindValue(':comic_id', $comicId, PDO::PARAM_INT);
        $stmt->execute();

        $siblings = array();
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $siblings[] = array(
                'id' => (int) $row['id'],
                'chapter_number' => (float) $row['chapter_number'],
            );
        }

        usort($siblings, static function (array $a, array $b): int {
            $cmp = compare_chapter_numbers($a['chapter_number'], $b['chapter_number']);
            if ($cmp !== 0) {
                return $cmp;
            }
            return $a['id'] <=> $b['id'];
        });

        $prevId = null;
        $nextId = null;
        $count = count($siblings);
        for ($i = 0; $i < $count; $i++) {
            if ($siblings[$i]['id'] === $chapterId) {
                $prevId = ($i > 0) ? $siblings[$i - 1]['id'] : null;
                $nextId = ($i < $count - 1) ? $siblings[$i + 1]['id'] : null;
                break;
            }
        }

        return array(
            'prev_chapter_id' => $prevId,
            'next_chapter_id' => $nextId,
        );
    }

    private static function castChapterListItem(array $row): array
    {
        return array(
            'id' => (int) $row['id'],
            'comic_id' => (int) $row['comic_id'],
            'chapter_number' => (float) $row['chapter_number'],
            'title' => (string) $row['title'],
            'views_count' => (int) $row['views_count'],
            'published_at' => (string) $row['published_at'],
            'is_read' => ((int) ($row['is_read'] ?? 0)) === 1,
        );
    }

    private static function buildPageResult(array $items, int $total, int $page, int $perPage): array
    {
        return array(
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $total > 0 ? (int) ceil($total / $perPage) : 0,
        );
    }

    private static function escapeLike(string $value): string
    {
        return str_replace(array('!', '%', '_'), array('!!', '!%', '!_'), $value);
    }

    private static function bindParams(PDOStatement $stmt, array $params): void
    {
        foreach ($params as $key => $value) {
            if ($value === null) {
                $stmt->bindValue($key, null, PDO::PARAM_NULL);
            } elseif (is_int($value)) {
                $stmt->bindValue($key, $value, PDO::PARAM_INT);
            } else {
                $stmt->bindValue($key, (string) $value, PDO::PARAM_STR);
            }
        }
    }
}
