<?php

declare(strict_types=1);

require_once __DIR__ . '/_common.php';
require_once dirname(__DIR__) . '/models/NotificationModel.php';

function iro_api_notifications_handle(string $method, array $input): array
{
    $maintenance = iro_api_maintenance_guard();
    if ($maintenance !== null) {
        return $maintenance;
    }

    $method = strtoupper(trim($method));
    if (!in_array($method, array('GET', 'POST'), true)) {
        return iro_api_result(405, false, array(), 'Metode HTTP tidak diizinkan.');
    }

    if ($method === 'POST' && !verify_csrf(iro_api_extract_csrf($input))) {
        return iro_api_result(403, false, array(), 'Token keamanan CSRF tidak valid.');
    }

    $user = current_user();
    if ($user === null) {
        return iro_api_result(401, false, array(), 'Silakan masuk terlebih dahulu.');
    }
    $userId = (int) $user['id'];

    if ($method === 'GET') {
        $tab = strtolower(trim((string) ($input['tab'] ?? 'comic'))) === 'community' ? 'community' : 'comic';
        $unreadOnly = iro_api_to_bool($input['unread_only'] ?? false, false);
        $limit = max(1, min(100, (int) ($input['limit'] ?? 30)));

        try {
            $rawItems = NotificationModel::listNotifications($userId, $tab, $unreadOnly, $limit);
            $items = array();
            foreach ($rawItems as $item) {
                $item['time_ago'] = time_ago_id((string) $item['created_at']);
                $items[] = $item;
            }

            return iro_api_result(200, true, array(
                'tab' => $tab,
                'unread_only' => $unreadOnly,
                'items' => $items,
                'counts' => NotificationModel::getUnreadCounts($userId),
            ));
        } catch (PDOException $e) {
            error_log('Iro Komik API [notifications/GET]: ' . $e->getMessage());
            return iro_api_result(500, false, array(), 'Terjadi kesalahan pada server.');
        }
    }

    $action = strtolower(trim((string) ($input['action'] ?? '')));

    try {
        if ($action === 'mark_all_read') {
            $rawTab = isset($input['tab']) ? trim((string) $input['tab']) : '';
            $tab = $rawTab !== '' ? $rawTab : null;
            NotificationModel::markAllRead($userId, $tab);

            return iro_api_result(200, true, array(
                'marked' => true,
                'counts' => NotificationModel::getUnreadCounts($userId),
            ));
        }

        if ($action === 'mark_one_read') {
            $notifId = (int) ($input['notification_id'] ?? ($input['id'] ?? 0));
            if ($notifId <= 0) {
                return iro_api_result(422, false, array(), 'ID notifikasi tidak valid.');
            }
            $isAnnouncement = iro_api_to_bool($input['is_announcement'] ?? false, false);
            NotificationModel::markOneRead($userId, $notifId, $isAnnouncement);

            return iro_api_result(200, true, array(
                'marked' => true,
                'notification_id' => $notifId,
                'counts' => NotificationModel::getUnreadCounts($userId),
            ));
        }
    } catch (PDOException $e) {
        error_log('Iro Komik API [notifications/POST]: ' . $e->getMessage());
        return iro_api_result(500, false, array(), 'Terjadi kesalahan pada server.');
    } catch (InvalidArgumentException $e) {
        return iro_api_result(422, false, array(), $e->getMessage());
    }

    return iro_api_result(400, false, array(), 'Aksi notifikasi tidak dikenal.');
}

$scriptFilename = isset($_SERVER['SCRIPT_FILENAME']) ? (string) $_SERVER['SCRIPT_FILENAME'] : '';
if ($scriptFilename !== '' && realpath(__FILE__) === realpath($scriptFilename)) {
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $input = iro_api_read_input($method);
    $result = iro_api_notifications_handle($method, $input);
    json_response($result['payload'], $result['status']);
}
