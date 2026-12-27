<?php

declare(strict_types=1);

require_once __DIR__ . '/_common.php';

function iro_api_report_handle(string $method, array $input): array
{
    $maintenance = iro_api_maintenance_guard();
    if ($maintenance !== null) {
        return $maintenance;
    }

    $method = strtoupper(trim($method));
    if ($method !== 'POST') {
        return iro_api_result(405, false, array(), 'Metode HTTP tidak diizinkan.');
    }

    if (!verify_csrf(iro_api_extract_csrf($input))) {
        return iro_api_result(403, false, array(), 'Token keamanan CSRF tidak valid.');
    }

    $user = current_user();
    if ($user === null) {
        return iro_api_result(401, false, array(), 'Silakan masuk terlebih dahulu.');
    }
    $userId = (int) $user['id'];

    $comicId = (int) ($input['comic_id'] ?? 0);
    $rawChapterId = isset($input['chapter_id']) ? (int) $input['chapter_id'] : 0;
    $chapterId = $rawChapterId > 0 ? $rawChapterId : null;
    $reason = trim((string) ($input['reason'] ?? ''));
    $details = trim((string) ($input['details'] ?? ''));

    if ($comicId <= 0) {
        return iro_api_result(422, false, array(), 'ID komik tidak valid.');
    }
    if ($reason === '' || iro_api_strlen($reason) > 120) {
        return iro_api_result(422, false, array(), 'Alasan laporan wajib diisi (maksimal 120 karakter).');
    }
    if (iro_api_strlen($details) > 1000) {
        return iro_api_result(422, false, array(), 'Detail laporan maksimal 1000 karakter.');
    }

    try {
        $pdo = db();
        $comicStmt = $pdo->prepare('SELECT id FROM comics WHERE id = :id LIMIT 1');
        $comicStmt->bindValue(':id', $comicId, PDO::PARAM_INT);
        $comicStmt->execute();
        if ($comicStmt->fetchColumn() === false) {
            return iro_api_result(404, false, array(), 'Komik tidak ditemukan.');
        }

        if ($chapterId !== null) {
            $chStmt = $pdo->prepare('SELECT id FROM chapters WHERE id = :chid AND comic_id = :cid LIMIT 1');
            $chStmt->bindValue(':chid', $chapterId, PDO::PARAM_INT);
            $chStmt->bindValue(':cid', $comicId, PDO::PARAM_INT);
            $chStmt->execute();
            if ($chStmt->fetchColumn() === false) {
                return iro_api_result(422, false, array(), 'Chapter tidak ditemukan pada komik ini.');
            }
        }

        $ins = $pdo->prepare(
            'INSERT INTO reports (user_id, comic_id, chapter_id, reason, details, status, created_at)
             VALUES (:uid, :cid, :chid, :reason, :details, \'open\', NOW())'
        );
        $ins->bindValue(':uid', $userId, PDO::PARAM_INT);
        $ins->bindValue(':cid', $comicId, PDO::PARAM_INT);
        if ($chapterId === null) {
            $ins->bindValue(':chid', null, PDO::PARAM_NULL);
        } else {
            $ins->bindValue(':chid', $chapterId, PDO::PARAM_INT);
        }
        $ins->bindValue(':reason', $reason, PDO::PARAM_STR);
        $ins->bindValue(':details', $details, PDO::PARAM_STR);
        $ins->execute();

        return iro_api_result(201, true, array(
            'report_id' => (int) $pdo->lastInsertId(),
            'comic_id' => $comicId,
            'chapter_id' => $chapterId,
            'status' => 'open',
        ));
    } catch (PDOException $e) {
        error_log('Iro Komik API [report]: ' . $e->getMessage());
        return iro_api_result(500, false, array(), 'Terjadi kesalahan pada server.');
    }
}

$scriptFilename = isset($_SERVER['SCRIPT_FILENAME']) ? (string) $_SERVER['SCRIPT_FILENAME'] : '';
if ($scriptFilename !== '' && realpath(__FILE__) === realpath($scriptFilename)) {
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $input = iro_api_read_input($method);
    $result = iro_api_report_handle($method, $input);
    json_response($result['payload'], $result['status']);
}
