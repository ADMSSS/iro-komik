<?php

declare(strict_types=1);

function chapter_test_root(): string
{
    return dirname(__DIR__);
}

function chapter_test_load(): void
{
    $root = chapter_test_root();
    require_once $root . '/config/database.php';
    require_once $root . '/config/helpers.php';
    assert_true(is_file($root . '/models/ChapterModel.php'), 'Missing models/ChapterModel.php');
    require_once $root . '/models/ChapterModel.php';
}

function chapter_test_reset_db(): void
{
    $pdo = db();
    $tables = array(
        'reading_queue',
        'reading_history',
        'chapter_pages',
        'chapters',
        'comics',
        'users',
    );
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    try {
        foreach ($tables as $table) {
            $pdo->exec('TRUNCATE TABLE ' . $table);
        }
    } finally {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
}

function chapter_test_insert_user(string $username, string $email, string $role = 'admin'): int
{
    $pdo = db();
    $stmt = $pdo->prepare(
        'INSERT INTO users (username, display_name, email, password_hash, role, status) VALUES (:u, :d, :e, :p, :r, :s)'
    );
    $stmt->execute(array(
        ':u' => $username,
        ':d' => $username,
        ':e' => $email,
        ':p' => 'hash-fixture',
        ':r' => $role,
        ':s' => 'active',
    ));

    return (int) $pdo->lastInsertId();
}

function chapter_test_insert_comic(string $slug, string $title): int
{
    $pdo = db();
    $stmt = $pdo->prepare(
        'INSERT INTO comics (slug, title, type, status, content_rating) VALUES (:s, :t, :ty, :st, :cr)'
    );
    $stmt->execute(array(
        ':s' => $slug,
        ':t' => $title,
        ':ty' => 'manga',
        ':st' => 'releasing',
        ':cr' => 'safe',
    ));

    return (int) $pdo->lastInsertId();
}

function chapter_test_png_chunk(string $type, string $data): string
{
    return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
}

function chapter_test_make_png(int $r, int $g, int $b): string
{
    $ihdr = pack('NNCCCCC', 1, 1, 8, 2, 0, 0, 0);
    $rawScanline = "\x00" . chr($r & 0xFF) . chr($g & 0xFF) . chr($b & 0xFF);
    $idat = gzcompress($rawScanline, 9);

    return "\x89PNG\r\n\x1a\n"
        . chapter_test_png_chunk('IHDR', $ihdr)
        . chapter_test_png_chunk('IDAT', $idat)
        . chapter_test_png_chunk('IEND', '');
}

function chapter_test_make_jpeg(): string
{
    // Valid 1x1 JPEG image
    $b64 = '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=';
    $bytes = base64_decode($b64, true);
    assert_true(is_string($bytes) && $bytes !== '', 'Failed to decode fixture JPEG');

    return $bytes;
}

function chapter_test_uploads_snapshot(): array
{
    $base = chapter_test_root() . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'comics';
    if (!is_dir($base)) {
        return array();
    }

    $entries = array();
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($it as $item) {
        if ($item->getFilename() === '.gitkeep') {
            continue;
        }
        $entries[] = $item->getPathname();
    }
    sort($entries);

    return $entries;
}

function chapter_test_cleanup_temp(array $paths): void
{
    foreach ($paths as $path) {
        if (is_string($path) && $path !== '' && is_file($path)) {
            @unlink($path);
        }
    }
}

function chapter_test_cleanup_uploads_dir(int $comicId): void
{
    $dir = chapter_test_root() . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'comics' . DIRECTORY_SEPARATOR . $comicId;
    if (!is_dir($dir)) {
        return;
    }

    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $item) {
        if ($item->isDir()) {
            @rmdir($item->getPathname());
        } else {
            @unlink($item->getPathname());
        }
    }
    @rmdir($dir);
}

function chapter_test_create_zip(array $entries): string
{
    assert_true(extension_loaded('zip'), 'PHP zip extension must be enabled (run with php -d extension=zip)');
    $path = tempnam(sys_get_temp_dir(), 'iro_ch_zip_');
    assert_true(is_string($path) && $path !== '', 'Could not allocate temp zip path');
    $zipPath = $path . '.zip';
    @unlink($path);

    $zip = new ZipArchive();
    $res = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    assert_true($res === true, 'Could not create temp zip archive');

    foreach ($entries as $entry) {
        $name = (string) $entry['name'];
        $content = (string) $entry['content'];
        $zip->addFromString($name, $content);
        if (!empty($entry['symlink'])) {
            $zip->setExternalAttributesName($name, ZipArchive::OPSYS_UNIX, 0120777 << 16);
        }
    }

    $zip->close();

    return $zipPath;
}

function chapter_test_assert_no_uploader_columns(array $row, string $context): void
{
    $forbiddenKeys = array(
        'created_by',
        'uploader',
        'uploader_name',
        'uploader_id',
        'group',
        'group_name',
        'scanlation_group',
    );
    foreach ($forbiddenKeys as $key) {
        assert_false(array_key_exists($key, $row), $context . ' must not expose column: ' . $key);
    }
}

function test_chapter_model_php7_compatibility_and_interface(): void
{
    chapter_test_load();
    $modelPath = chapter_test_root() . '/models/ChapterModel.php';
    $src = file_get_contents($modelPath);
    assert_true(is_string($src), 'Could not read models/ChapterModel.php');
    assert_same(0, strpos($src, '<?php'), 'ChapterModel.php must start with <?php');

    $forbidden = array(
        'closing php tag' => '?' . '>',
        'legacy mysql extension' => 'mysql' . '_',
        'php8 str_contains' => 'str_' . 'contains(',
        'php8 str_starts_with' => 'str_' . 'starts_with(',
        'php8 str_ends_with' => 'str_' . 'ends_with(',
        'raw extractTo' => 'extract' . 'To(',
    );
    foreach ($forbidden as $label => $needle) {
        assert_false(strpos($src, $needle) !== false, 'Forbidden ' . $label . ' in ChapterModel.php');
    }
    assert_false(
        preg_match('/\bma' . 'tch\s*\(/', $src) === 1,
        'Forbidden php8 match expression in ChapterModel.php'
    );

    $methods = array(
        'listByComic',
        'getAllChaptersSummary',
        'getChapterWithPages',
        'validateZipEntries',
        'createFromUploadedFiles',
        'createFromZip',
        'createFromUrlList',
        'incrementViews',
        'deleteChapter',
    );
    foreach ($methods as $method) {
        assert_true(method_exists('ChapterModel', $method), 'Missing ChapterModel::' . $method);
    }
}

function test_zip_slip_and_fake_image_rejected(): void
{
    chapter_test_load();
    chapter_test_reset_db();

    $tempFiles = array();
    $comicId = 0;

    try {
        $adminId = chapter_test_insert_user('admin_zip', 'admin_zip@example.com', 'admin');
        $comicId = chapter_test_insert_comic('zip-security-test', 'Zip Security Test');
        $beforeFiles = chapter_test_uploads_snapshot();

        $validPng = chapter_test_make_png(10, 20, 30);
        $validJpeg = chapter_test_make_jpeg();

        // 1. Zip-Slip path traversal ../../escape.jpg
        $zipSlip = chapter_test_create_zip(array(
            array('name' => '../../escape.jpg', 'content' => $validJpeg),
        ));
        $tempFiles[] = $zipSlip;

        assert_throws(
            InvalidArgumentException::class,
            static function () use ($zipSlip): void {
                ChapterModel::validateZipEntries($zipSlip);
            },
            'validateZipEntries must reject ../../escape.jpg'
        );
        assert_throws(
            InvalidArgumentException::class,
            static function () use ($comicId, $zipSlip, $adminId): void {
                ChapterModel::createFromZip($comicId, 1.0, 'Zip Slip', $zipSlip, $adminId);
            },
            'createFromZip must reject ../../escape.jpg'
        );

        // 2. Backslash traversal
        $zipBackslash = chapter_test_create_zip(array(
            array('name' => 'sub\\..\\escape.png', 'content' => $validPng),
        ));
        $tempFiles[] = $zipBackslash;
        assert_throws(
            InvalidArgumentException::class,
            static function () use ($zipBackslash): void {
                ChapterModel::validateZipEntries($zipBackslash);
            },
            'validateZipEntries must reject backslash paths'
        );

        // 3. Absolute Unix path & drive letter path
        $zipAbs = chapter_test_create_zip(array(
            array('name' => '/tmp/evil.png', 'content' => $validPng),
        ));
        $tempFiles[] = $zipAbs;
        assert_throws(
            InvalidArgumentException::class,
            static function () use ($zipAbs): void {
                ChapterModel::validateZipEntries($zipAbs);
            },
            'validateZipEntries must reject absolute paths'
        );

        $zipDrive = chapter_test_create_zip(array(
            array('name' => 'C:/evil.png', 'content' => $validPng),
        ));
        $tempFiles[] = $zipDrive;
        assert_throws(
            InvalidArgumentException::class,
            static function () use ($zipDrive): void {
                ChapterModel::validateZipEntries($zipDrive);
            },
            'validateZipEntries must reject Windows drive paths'
        );

        // 4. Unix symlink entry
        $zipSymlink = chapter_test_create_zip(array(
            array('name' => '1.png', 'content' => $validPng, 'symlink' => true),
        ));
        $tempFiles[] = $zipSymlink;
        assert_throws(
            InvalidArgumentException::class,
            static function () use ($zipSymlink): void {
                ChapterModel::validateZipEntries($zipSymlink);
            },
            'validateZipEntries must reject symlink entries'
        );

        // 5. Fake PHP script disguised as fake.jpg (MIME mismatch)
        $zipFakePhp = chapter_test_create_zip(array(
            array('name' => '1.png', 'content' => $validPng),
            array('name' => 'fake.jpg', 'content' => '<?php echo "pwn"; ?>'),
        ));
        $tempFiles[] = $zipFakePhp;
        assert_throws(
            InvalidArgumentException::class,
            static function () use ($comicId, $zipFakePhp, $adminId): void {
                ChapterModel::createFromZip($comicId, 2.0, 'Fake Image', $zipFakePhp, $adminId);
            },
            'createFromZip must reject PHP script disguised as fake.jpg'
        );

        // 6. Disallowed extension (.php)
        $zipPhpExt = chapter_test_create_zip(array(
            array('name' => 'shell.php', 'content' => '<?php echo 1;'),
        ));
        $tempFiles[] = $zipPhpExt;
        assert_throws(
            InvalidArgumentException::class,
            static function () use ($zipPhpExt): void {
                ChapterModel::validateZipEntries($zipPhpExt);
            },
            'validateZipEntries must reject .php extension'
        );

        // 7. Mismatched image extension vs actual MIME (JPEG bytes named .png)
        $zipWrongMime = chapter_test_create_zip(array(
            array('name' => 'mismatch.png', 'content' => $validJpeg),
        ));
        $tempFiles[] = $zipWrongMime;
        assert_throws(
            InvalidArgumentException::class,
            static function () use ($zipWrongMime): void {
                ChapterModel::validateZipEntries($zipWrongMime);
            },
            'validateZipEntries must reject mismatched MIME vs extension'
        );

        // 8. Verify zero files written and zero DB rows created
        assert_same($beforeFiles, chapter_test_uploads_snapshot(), 'No files may be written to uploads/comics on rejected ZIPs');
        $chapterCount = (int) db()->query('SELECT COUNT(*) FROM chapters')->fetchColumn();
        $pageCount = (int) db()->query('SELECT COUNT(*) FROM chapter_pages')->fetchColumn();
        assert_same(0, $chapterCount, 'No chapters may be inserted on rejected ZIPs');
        assert_same(0, $pageCount, 'No chapter_pages may be inserted on rejected ZIPs');
    } finally {
        chapter_test_cleanup_temp($tempFiles);
        if ($comicId > 0) {
            chapter_test_cleanup_uploads_dir($comicId);
        }
        chapter_test_reset_db();
    }
}

function test_zip_valid_natural_sort_and_delete_cleanup(): void
{
    chapter_test_load();
    chapter_test_reset_db();

    $tempFiles = array();
    $comicId = 0;

    try {
        $adminId = chapter_test_insert_user('admin_valid', 'admin_valid@example.com', 'admin');
        $comicId = chapter_test_insert_comic('zip-valid-sort', 'Zip Valid Sort');

        $png1 = chapter_test_make_png(255, 0, 0);
        $png2 = chapter_test_make_png(0, 255, 0);
        $png10 = chapter_test_make_png(0, 0, 255);

        $zipValid = chapter_test_create_zip(array(
            array('name' => '10.png', 'content' => $png10),
            array('name' => '2.png', 'content' => $png2),
            array('name' => '1.png', 'content' => $png1),
        ));
        $tempFiles[] = $zipValid;

        $entries = ChapterModel::validateZipEntries($zipValid);
        assert_same(3, count($entries));
        assert_same('1.png', $entries[0]['name']);
        assert_same('2.png', $entries[1]['name']);
        assert_same('10.png', $entries[2]['name']);

        $chapterId = ChapterModel::createFromZip($comicId, 1.0, 'Bab Pertama', $zipValid, $adminId);
        assert_true($chapterId > 0, 'createFromZip must return new chapter id');

        $detail = ChapterModel::getChapterWithPages($chapterId);
        assert_not_null($detail);
        assert_same(3, count($detail['pages']));
        assert_same(1, $detail['pages'][0]['page_number']);
        assert_same(2, $detail['pages'][1]['page_number']);
        assert_same(3, $detail['pages'][2]['page_number']);
        assert_same('local', $detail['pages'][0]['image_source_type']);

        $expectedSuffixes = array('/001.png', '/002.png', '/003.png');
        $expectedContents = array($png1, $png2, $png10);
        foreach ($detail['pages'] as $idx => $page) {
            $relPath = (string) $page['image_path'];
            assert_contains('uploads/comics/' . $comicId . '/ch-1/', $relPath);
            assert_same(
                $expectedSuffixes[$idx],
                substr($relPath, -strlen($expectedSuffixes[$idx])),
                'Saved filename must be clean zero-padded index'
            );
            $fullPath = chapter_test_root() . '/' . $relPath;
            assert_true(is_file($fullPath), 'Extracted page must exist on disk: ' . $fullPath);
            assert_same($expectedContents[$idx], file_get_contents($fullPath), 'Natural sort byte order must match 1, 2, 10');
        }

        // Delete chapter and confirm local files & dirs are cleaned up
        assert_true(ChapterModel::deleteChapter($chapterId), 'deleteChapter must return true');
        assert_false(ChapterModel::deleteChapter($chapterId), 'Deleting missing chapter must return false');
        assert_null(ChapterModel::getChapterWithPages($chapterId));

        $afterFiles = chapter_test_uploads_snapshot();
        assert_same(array(), $afterFiles, 'deleteChapter must remove local page files and empty dirs');
    } finally {
        chapter_test_cleanup_temp($tempFiles);
        if ($comicId > 0) {
            chapter_test_cleanup_uploads_dir($comicId);
        }
        chapter_test_reset_db();
    }
}

function test_create_from_uploaded_files_and_rollback(): void
{
    chapter_test_load();
    chapter_test_reset_db();

    $tempFiles = array();
    $comicId = 0;

    try {
        $adminId = chapter_test_insert_user('admin_up', 'admin_up@example.com', 'admin');
        $comicId = chapter_test_insert_comic('multi-upload-test', 'Multi Upload Test');

        $png1 = chapter_test_make_png(11, 22, 33);
        $png2 = chapter_test_make_png(44, 55, 66);
        $png10 = chapter_test_make_png(77, 88, 99);

        $tmp1 = tempnam(sys_get_temp_dir(), 'iro_p1_');
        $tmp2 = tempnam(sys_get_temp_dir(), 'iro_p2_');
        $tmp10 = tempnam(sys_get_temp_dir(), 'iro_p10_');
        $tmpFake = tempnam(sys_get_temp_dir(), 'iro_pfake_');
        $tempFiles = array($tmp1, $tmp2, $tmp10, $tmpFake);

        file_put_contents($tmp1, $png1);
        file_put_contents($tmp2, $png2);
        file_put_contents($tmp10, $png10);
        file_put_contents($tmpFake, '<?php system("id"); ?>');

        // Normalized multi-file input (unsorted: 10, 2, 1)
        $filesList = array(
            array('name' => '10.png', 'tmp_name' => $tmp10, 'size' => strlen($png10), 'error' => UPLOAD_ERR_OK),
            array('name' => '2.png', 'tmp_name' => $tmp2, 'size' => strlen($png2), 'error' => UPLOAD_ERR_OK),
            array('name' => '1.png', 'tmp_name' => $tmp1, 'size' => strlen($png1), 'error' => UPLOAD_ERR_OK),
        );

        $ch1Id = ChapterModel::createFromUploadedFiles($comicId, 1.0, 'Upload List', $filesList, $adminId, false);
        $detail = ChapterModel::getChapterWithPages($ch1Id);
        assert_not_null($detail);
        assert_same(3, count($detail['pages']));
        assert_same($png1, file_get_contents(chapter_test_root() . '/' . $detail['pages'][0]['image_path']));
        assert_same($png2, file_get_contents(chapter_test_root() . '/' . $detail['pages'][1]['image_path']));
        assert_same($png10, file_get_contents(chapter_test_root() . '/' . $detail['pages'][2]['image_path']));

        // PHP raw $_FILES multi-upload shape
        $phpMultiShape = array(
            'name' => array('10.png', '2.png'),
            'tmp_name' => array($tmp10, $tmp2),
            'size' => array(strlen($png10), strlen($png2)),
            'error' => array(UPLOAD_ERR_OK, UPLOAD_ERR_OK),
        );
        $ch2Id = ChapterModel::createFromUploadedFiles($comicId, 2.5, 'Upload Multi Shape', $phpMultiShape, $adminId, false);
        $detail2 = ChapterModel::getChapterWithPages($ch2Id);
        assert_not_null($detail2);
        assert_same(2, count($detail2['pages']));
        assert_contains('uploads/comics/' . $comicId . '/ch-2.5/', $detail2['pages'][0]['image_path']);
        assert_same($png2, file_get_contents(chapter_test_root() . '/' . $detail2['pages'][0]['image_path']));
        assert_same($png10, file_get_contents(chapter_test_root() . '/' . $detail2['pages'][1]['image_path']));

        // Fake image rejected before writing anything
        $snapshotBeforeFail = chapter_test_uploads_snapshot();
        $badFiles = array(
            array('name' => '1.png', 'tmp_name' => $tmp1, 'size' => strlen($png1), 'error' => UPLOAD_ERR_OK),
            array('name' => 'fake.jpg', 'tmp_name' => $tmpFake, 'size' => filesize($tmpFake), 'error' => UPLOAD_ERR_OK),
        );
        assert_throws(
            InvalidArgumentException::class,
            static function () use ($comicId, $badFiles, $adminId): void {
                ChapterModel::createFromUploadedFiles($comicId, 3.0, 'Bad Upload', $badFiles, $adminId, false);
            },
            'Fake script disguised as jpg must be rejected'
        );
        assert_same($snapshotBeforeFail, chapter_test_uploads_snapshot(), 'No files may be written on invalid upload');

        // Duplicate chapter number fails cleanly without writing extra files
        assert_throws(
            PDOException::class,
            static function () use ($comicId, $filesList, $adminId): void {
                ChapterModel::createFromUploadedFiles($comicId, 1.0, 'Dup Ch', $filesList, $adminId, false);
            },
            'Duplicate chapter_number must fail'
        );
        assert_same($snapshotBeforeFail, chapter_test_uploads_snapshot(), 'No extra files may remain on duplicate chapter rollback');

        assert_true(ChapterModel::deleteChapter($ch1Id));
        assert_true(ChapterModel::deleteChapter($ch2Id));
        assert_same(array(), chapter_test_uploads_snapshot());
    } finally {
        chapter_test_cleanup_temp($tempFiles);
        if ($comicId > 0) {
            chapter_test_cleanup_uploads_dir($comicId);
        }
        chapter_test_reset_db();
    }
}

function test_url_list_validation_and_creation(): void
{
    chapter_test_load();
    chapter_test_reset_db();

    try {
        $adminId = chapter_test_insert_user('admin_url', 'admin_url@example.com', 'admin');
        $comicId = chapter_test_insert_comic('url-chapter-test', 'URL Chapter Test');

        $invalidLists = array(
            array(),
            array('   ', ''),
            array('javascript:alert(1)'),
            array('https://cdn.example.com/1.jpg', 'javascript:alert(1)'),
            array('data:image/png;base64,iVBORw0KGgo='),
            array('ftp://cdn.example.com/1.jpg'),
            array('file:///etc/passwd'),
            array('http://'),
            array('not-a-valid-url'),
        );

        foreach ($invalidLists as $idx => $urls) {
            assert_throws(
                InvalidArgumentException::class,
                static function () use ($comicId, $idx, $urls, $adminId): void {
                    ChapterModel::createFromUrlList($comicId, (float) ($idx + 1), 'Bad URL ' . $idx, $urls, $adminId);
                },
                'Invalid URL list case #' . $idx . ' must be rejected'
            );
        }

        assert_same(0, (int) db()->query('SELECT COUNT(*) FROM chapters')->fetchColumn());

        $validUrls = array(
            'https://cdn.example.com/ch1/z-page.webp',
            '   ',
            'http://img.example.com/ch1/a-page.jpg',
        );
        $chId = ChapterModel::createFromUrlList($comicId, 1.0, 'Bab URL Valid', $validUrls, $adminId);
        $detail = ChapterModel::getChapterWithPages($chId);
        assert_not_null($detail);
        assert_same(2, count($detail['pages']));
        assert_same('url', $detail['pages'][0]['image_source_type']);
        assert_same('https://cdn.example.com/ch1/z-page.webp', $detail['pages'][0]['image_path'], 'URL order must be preserved');
        assert_same('url', $detail['pages'][1]['image_source_type']);
        assert_same('http://img.example.com/ch1/a-page.jpg', $detail['pages'][1]['image_path']);

        assert_true(ChapterModel::deleteChapter($chId));
        assert_same(0, (int) db()->query('SELECT COUNT(*) FROM chapter_pages')->fetchColumn());
    } finally {
        chapter_test_reset_db();
    }
}

function test_decimal_chapter_navigation_list_summary_and_views(): void
{
    chapter_test_load();
    chapter_test_reset_db();

    try {
        $adminId = chapter_test_insert_user('admin_nav', 'admin_nav@example.com', 'admin');
        $userId = chapter_test_insert_user('reader_nav', 'reader_nav@example.com', 'user');
        $comicId = chapter_test_insert_comic('decimal-nav-comic', 'Decimal Nav Comic');

        // Insert out of order: 10, 11, 10.5, 2
        $ch10 = ChapterModel::createFromUrlList($comicId, 10.0, 'Pertarungan 100%', array('https://cdn.example.com/10.jpg'), $adminId);
        $ch11 = ChapterModel::createFromUrlList($comicId, 11.0, 'Klimaks', array('https://cdn.example.com/11.jpg'), $adminId);
        $ch10_5 = ChapterModel::createFromUrlList($comicId, 10.5, 'Ekstra_Side', array('https://cdn.example.com/10-5.jpg'), $adminId);
        $ch2 = ChapterModel::createFromUrlList($comicId, 2.0, 'Awal', array('https://cdn.example.com/2.jpg'), $adminId);

        // Mark chapter 10.5 as read by userId
        db()->prepare(
            'INSERT INTO reading_history (user_id, comic_id, chapter_id, last_page, is_completed) VALUES (:u, :c, :ch, 1, 1)'
        )->execute(array(
            ':u' => $userId,
            ':c' => $comicId,
            ':ch' => $ch10_5,
        ));

        // getChapterWithPages decimal navigation using <=>
        $d2 = ChapterModel::getChapterWithPages($ch2);
        $d10 = ChapterModel::getChapterWithPages($ch10);
        $d10_5 = ChapterModel::getChapterWithPages($ch10_5);
        $d11 = ChapterModel::getChapterWithPages($ch11);

        assert_not_null($d2);
        assert_not_null($d10);
        assert_not_null($d10_5);
        assert_not_null($d11);

        assert_same('Decimal Nav Comic', $d10_5['comic_title']);
        assert_same('decimal-nav-comic', $d10_5['comic_slug']);
        chapter_test_assert_no_uploader_columns($d10_5, 'getChapterWithPages');

        assert_null($d2['prev_chapter_id']);
        assert_same($ch10, $d2['next_chapter_id']);

        assert_same($ch2, $d10['prev_chapter_id']);
        assert_same($ch10_5, $d10['next_chapter_id']);

        assert_same($ch10, $d10_5['prev_chapter_id']);
        assert_same($ch11, $d10_5['next_chapter_id']);

        assert_same($ch10_5, $d11['prev_chapter_id']);
        assert_null($d11['next_chapter_id']);

        assert_null(ChapterModel::getChapterWithPages(999999));

        // getAllChaptersSummary sorted ASC via compare_chapter_numbers
        $summary = ChapterModel::getAllChaptersSummary($comicId, $userId);
        assert_same(4, count($summary));
        assert_same(array($ch2, $ch10, $ch10_5, $ch11), array(
            $summary[0]['id'],
            $summary[1]['id'],
            $summary[2]['id'],
            $summary[3]['id'],
        ));
        assert_false($summary[0]['is_read']);
        assert_false($summary[1]['is_read']);
        assert_true($summary[2]['is_read']);
        assert_false($summary[3]['is_read']);
        foreach ($summary as $row) {
            chapter_test_assert_no_uploader_columns($row, 'getAllChaptersSummary');
        }

        // listByComic desc + pagination + no uploader columns + is_read
        $listDesc = ChapterModel::listByComic($comicId, '', 'desc', 1, 2, $userId);
        assert_same(4, $listDesc['total']);
        assert_same(1, $listDesc['page']);
        assert_same(2, $listDesc['per_page']);
        assert_same(2, $listDesc['total_pages']);
        assert_same(array($ch11, $ch10_5), array($listDesc['items'][0]['id'], $listDesc['items'][1]['id']));
        assert_false($listDesc['items'][0]['is_read']);
        assert_true($listDesc['items'][1]['is_read']);
        foreach ($listDesc['items'] as $row) {
            chapter_test_assert_no_uploader_columns($row, 'listByComic');
        }

        // Guest (null userId) always sees is_read === false
        $listGuest = ChapterModel::listByComic($comicId, '', 'asc', 1, 20, null);
        assert_same(array($ch2, $ch10, $ch10_5, $ch11), array(
            $listGuest['items'][0]['id'],
            $listGuest['items'][1]['id'],
            $listGuest['items'][2]['id'],
            $listGuest['items'][3]['id'],
        ));
        foreach ($listGuest['items'] as $row) {
            assert_false($row['is_read']);
        }

        // Search escapes % and _ wildcards and searches decimal number
        $searchPct = ChapterModel::listByComic($comicId, '100%', 'desc', 1, 20, null);
        assert_same(1, $searchPct['total']);
        assert_same($ch10, $searchPct['items'][0]['id']);

        $searchUnderscore = ChapterModel::listByComic($comicId, 'Ekstra_Side', 'desc', 1, 20, null);
        assert_same(1, $searchUnderscore['total']);
        assert_same($ch10_5, $searchUnderscore['items'][0]['id']);

        $searchNum = ChapterModel::listByComic($comicId, '10.5', 'desc', 1, 20, null);
        assert_same(1, $searchNum['total']);
        assert_same($ch10_5, $searchNum['items'][0]['id']);

        // incrementViews
        ChapterModel::incrementViews($ch10_5);
        ChapterModel::incrementViews($ch10_5);
        ChapterModel::incrementViews(999999);
        $afterViews = ChapterModel::getChapterWithPages($ch10_5);
        assert_same(2, $afterViews['views_count']);
    } finally {
        chapter_test_reset_db();
    }
}

function test_duplicate_zip_entries_rejected(): void
{
    chapter_test_load();
    chapter_test_reset_db();

    $tempFiles = array();
    $comicId = 0;

    try {
        $adminId = chapter_test_insert_user('admin_dupzip', 'admin_dupzip@example.com', 'admin');
        $comicId = chapter_test_insert_comic('dup-zip-test', 'Dup Zip Test');
        $png1 = chapter_test_make_png(12, 34, 56);
        $png2 = chapter_test_make_png(78, 90, 12);

        // 1. Exact duplicate entry names (1.png + 1.png) via renameIndex
        $rawPath = tempnam(sys_get_temp_dir(), 'iro_dup_exact_');
        assert_true(is_string($rawPath) && $rawPath !== '', 'Could not allocate temp zip path');
        $zipExact = $rawPath . '.zip';
        @unlink($rawPath);
        $tempFiles[] = $zipExact;

        $z = new ZipArchive();
        assert_true($z->open($zipExact, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        $z->addFromString('1.png', $png1);
        $z->addFromString('2.png', $png2);
        $z->close();

        // Patch raw ZIP local/central directory entry name '2.png' -> '1.png' (same byte length)
        $rawZipBytes = file_get_contents($zipExact);
        assert_true(is_string($rawZipBytes) && $rawZipBytes !== '');
        $patchedZipBytes = str_replace('2.png', '1.png', $rawZipBytes, $replaceCount);
        assert_true($replaceCount >= 2, 'Expected local and central directory headers to be patched');
        file_put_contents($zipExact, $patchedZipBytes);

        $zCheck = new ZipArchive();
        assert_true($zCheck->open($zipExact) === true);
        assert_same(2, $zCheck->numFiles, 'Fixture ZIP must actually contain 2 entries with identical name');
        assert_same('1.png', (string) $zCheck->statIndex(0)['name']);
        assert_same('1.png', (string) $zCheck->statIndex(1)['name']);
        $zCheck->close();

        assert_throws(
            InvalidArgumentException::class,
            static function () use ($zipExact): void {
                ChapterModel::validateZipEntries($zipExact);
            },
            'validateZipEntries must reject exact duplicate entry names'
        );
        assert_throws(
            InvalidArgumentException::class,
            static function () use ($comicId, $zipExact, $adminId): void {
                ChapterModel::createFromZip($comicId, 1.0, 'Exact Dup', $zipExact, $adminId);
            },
            'createFromZip must reject exact duplicate entry names'
        );

        // 2. Case-insensitive duplicate entry names (1.png + 1.PNG)
        $zipCase = chapter_test_create_zip(array(
            array('name' => '1.png', 'content' => $png1),
            array('name' => '1.PNG', 'content' => $png2),
        ));
        $tempFiles[] = $zipCase;
        assert_throws(
            InvalidArgumentException::class,
            static function () use ($zipCase): void {
                ChapterModel::validateZipEntries($zipCase);
            },
            'validateZipEntries must reject case-insensitive duplicate entry names'
        );

        // 3. Duplicate directory entries (sub/ + SUB/)
        $dirRaw = tempnam(sys_get_temp_dir(), 'iro_dup_dir_');
        assert_true(is_string($dirRaw) && $dirRaw !== '');
        $zipDupDir = $dirRaw . '.zip';
        @unlink($dirRaw);
        $tempFiles[] = $zipDupDir;

        $zd = new ZipArchive();
        assert_true($zd->open($zipDupDir, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        $zd->addEmptyDir('sub');
        $zd->addEmptyDir('SUB');
        $zd->addFromString('sub/1.png', $png1);
        $zd->close();
        assert_throws(
            InvalidArgumentException::class,
            static function () use ($zipDupDir): void {
                ChapterModel::validateZipEntries($zipDupDir);
            },
            'validateZipEntries must reject case-insensitive duplicate directories'
        );

        assert_same(array(), chapter_test_uploads_snapshot(), 'No files may be written on duplicate ZIP entries');
        assert_same(0, (int) db()->query('SELECT COUNT(*) FROM chapters')->fetchColumn());
        assert_same(0, (int) db()->query('SELECT COUNT(*) FROM chapter_pages')->fetchColumn());
    } finally {
        chapter_test_cleanup_temp($tempFiles);
        if ($comicId > 0) {
            chapter_test_cleanup_uploads_dir($comicId);
        }
        chapter_test_reset_db();
    }
}

function test_cleanup_written_artifacts_on_mid_chapter_rollback(): void
{
    chapter_test_load();
    chapter_test_reset_db();

    $tempFiles = array();
    $comicId = 0;
    $pdo = db();
    $triggerName = 'trg_iro_test_fail_page2';

    try {
        $adminId = chapter_test_insert_user('admin_rb', 'admin_rb@example.com', 'admin');
        $comicId = chapter_test_insert_comic('rollback-artifact-test', 'Rollback Artifact Test');

        $png1 = chapter_test_make_png(200, 10, 10);
        $png2 = chapter_test_make_png(10, 200, 10);

        $zipPath = chapter_test_create_zip(array(
            array('name' => '1.png', 'content' => $png1),
            array('name' => '2.png', 'content' => $png2),
        ));
        $tempFiles[] = $zipPath;

        $tmp1 = tempnam(sys_get_temp_dir(), 'iro_rb1_');
        $tmp2 = tempnam(sys_get_temp_dir(), 'iro_rb2_');
        $tempFiles[] = $tmp1;
        $tempFiles[] = $tmp2;
        file_put_contents($tmp1, $png1);
        file_put_contents($tmp2, $png2);

        $filesList = array(
            array('name' => '1.png', 'tmp_name' => $tmp1, 'size' => strlen($png1), 'error' => UPLOAD_ERR_OK),
            array('name' => '2.png', 'tmp_name' => $tmp2, 'size' => strlen($png2), 'error' => UPLOAD_ERR_OK),
        );

        // Fail DB insert on page 2 after page 1 and page 2 files are written to disk
        $pdo->exec('DROP TRIGGER IF EXISTS ' . $triggerName);
        $pdo->exec(
            'CREATE TRIGGER ' . $triggerName
            . ' BEFORE INSERT ON chapter_pages FOR EACH ROW'
            . ' BEGIN'
            . '   IF NEW.page_number = 2 THEN'
            . "     SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Simulated page 2 failure';"
            . '   END IF;'
            . ' END'
        );

        // 1. Rollback cleanup in createFromZip()
        assert_throws(
            PDOException::class,
            static function () use ($comicId, $zipPath, $adminId): void {
                ChapterModel::createFromZip($comicId, 5.0, 'ZIP Rollback', $zipPath, $adminId);
            },
            'createFromZip must throw when page 2 DB insert fails'
        );
        assert_same(array(), chapter_test_uploads_snapshot(), 'createFromZip rollback must remove written files and empty dirs');
        assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM chapters')->fetchColumn());
        assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM chapter_pages')->fetchColumn());

        // 2. Rollback cleanup in createFromUploadedFiles()
        assert_throws(
            PDOException::class,
            static function () use ($comicId, $filesList, $adminId): void {
                ChapterModel::createFromUploadedFiles($comicId, 6.0, 'Upload Rollback', $filesList, $adminId, false);
            },
            'createFromUploadedFiles must throw when page 2 DB insert fails'
        );
        assert_same(array(), chapter_test_uploads_snapshot(), 'createFromUploadedFiles rollback must remove written files and empty dirs');
        assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM chapters')->fetchColumn());
        assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM chapter_pages')->fetchColumn());

        // 3. Direct partial-file cleanup verification via cleanupWrittenArtifacts()
        $simComicDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'iro_cleanup_test_' . uniqid();
        $simChapterDir = $simComicDir . DIRECTORY_SEPARATOR . 'ch-1';
        assert_true(mkdir($simChapterDir, 0755, true));
        $simPartial = $simChapterDir . DIRECTORY_SEPARATOR . '001.png';
        file_put_contents($simPartial, 'partial-bytes');

        $method = new ReflectionMethod('ChapterModel', 'cleanupWrittenArtifacts');
        $method->setAccessible(true);
        $method->invoke(null, array($simPartial), array($simComicDir, $simChapterDir));

        assert_false(is_file($simPartial), 'cleanupWrittenArtifacts must unlink partial written file');
        assert_false(is_dir($simChapterDir), 'cleanupWrittenArtifacts must remove empty chapter directory');
        assert_false(is_dir($simComicDir), 'cleanupWrittenArtifacts must remove empty comic directory');
    } finally {
        $pdo->exec('DROP TRIGGER IF EXISTS ' . $triggerName);
        chapter_test_cleanup_temp($tempFiles);
        if ($comicId > 0) {
            chapter_test_cleanup_uploads_dir($comicId);
        }
        chapter_test_reset_db();
    }
}
