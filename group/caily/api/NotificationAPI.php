<?php
require_once '../application/loader.php';
require_once '../application/library/firebase_helper.php';
require_once '../application/model/notification.php';
require_once '../application/model/NotificationPreferences.php';

class NotificationAPI {
    private $firebase;
    private $notificationModel;
    
    public function __construct() {
        $this->firebase = new FirebaseHelper();
        $this->notificationModel = new Notification();
    }
    
    public function handleRequest() {
        $method = $_GET['method'] ?? '';
        switch ($method) {
            case 'test':
                return $this->testConnection();
            case 'send':
                return $this->sendNotification();
            case 'get_config':
                return $this->getConfig();
            case 'create_notification':
                return $this->createNotification();
            case 'get_notifications':
                return $this->getNotifications();
            case 'export_notifications':
                return $this->exportNotifications();
            case 'mark_read':
                return $this->markRead();
            case 'mark_read_multi':
                return $this->markReadMulti();
            case 'mark_unread':
                return $this->markUnread();
            case 'mark_all_read':
                return $this->markAllRead();
            case 'get_settings':
                return $this->getSettings();
            case 'save_settings':
                return $this->saveSettings();
            default:
                return ['error' => 'Invalid method'];
        }
    }
    
    private function testConnection() {
        $result = $this->firebase->testConnection();
        return $result;
    }
    
    private function sendNotification() {
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!$input) {
            $input = $_POST;
        }
        
        $channel = $input['channel'] ?? 'global';
        $event = $input['event'] ?? 'notification';
        $data = $input['data'] ?? [];
        
        $success = $this->firebase->sendNotification($channel, $event, $data);
        
        if ($success) {
            return ['success' => true, 'message' => 'Notification sent'];
        } else {
            return ['error' => 'Failed to send notification'];
        }
    }
    
    public function createNotification($input = null) {
        if ($input === null) {
            $input = json_decode(file_get_contents('php://input'), true);
            if (!$input) {
                $input = $_POST;
            }
        }
        $event = $input['event'] ?? '';
        $title = $input['title'] ?? '';
        $message = $input['message'] ?? '';
        $data = $input['data'] ?? null;
        $project_id = $input['project_id'] ?? null;
        $task_id = $input['task_id'] ?? null;
        $request_id = $input['request_id'] ?? null;
        $user_ids = $input['user_ids'] ?? [];
        if (!is_array($user_ids)) $user_ids = [$user_ids];
        if (empty($event) || empty($user_ids)) {
            return ['error' => 'Missing event or user_ids'];
        }
        // Same path as the app (通知設定 filter, 重要 / 他部署 per recipient)
        require_once DIR_MODEL . 'NotificationService.php';
        $service = new NotificationService();
        $input['user_ids'] = $user_ids;
        $result = $service->create($input);
        if (empty($result['notification_id'])) {
            return $result;
        }
        // Keep the per-user channel event for clients that listen to it
        $stored = $this->notificationModel->fetchAll(sprintf(
            "SELECT user_id FROM notification_user WHERE notification_id = %d",
            intval($result['notification_id'])
        ));
        foreach ($stored as $row) {
            $this->firebase->sendToUser($row['user_id'], $event, [
                'event' => $event,
                'notification_id' => $result['notification_id'],
                'user_id' => $row['user_id']
            ]);
        }
        return ['success' => true, 'notification_id' => $result['notification_id']];
    }
    
    private function getNotifications() {
        // Ưu tiên user_id từ request, nếu không có thì dùng user đang đăng nhập
        $user_id = $_GET['user_id'] ?? $_POST['user_id'] ?? '';
        if (empty($user_id) && !empty($_SESSION['userid'])) {
            $user_id = $_SESSION['userid'];
        }

        if (empty($user_id)) {
            return ['error' => 'Missing user_id'];
        }

        // Optional filters (the bell list sends them; old clients send none and get the old list)
        $options = [
            'limit' => isset($_GET['limit']) ? intval($_GET['limit']) : 50,
        ];
        foreach (['category', 'scope', 'unread', 'important', 'id', 'before_id'] as $key) {
            if (isset($_GET[$key])) {
                $options[$key] = $_GET[$key];
            }
        }
        return NotificationPreferences::listForUser($this->notificationModel, $user_id, $options);
    }

    /** 既読にする: the whole open tab of the logged-in user (see NotificationPreferences::markAllRead). */
    private function markAllRead() {
        $user_id = $_SESSION['userid'] ?? '';
        if ($user_id === '') {
            return ['error' => 'Unauthorized'];
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return ['error' => 'POST required'];
        }
        $options = [];
        foreach (['category', 'scope', 'unread', 'important', 'up_to_id'] as $key) {
            if (isset($_POST[$key])) {
                $options[$key] = $_POST[$key];
            }
        }
        $unread = NotificationPreferences::markAllRead($this->notificationModel, $user_id, $options);
        return $unread === null ? ['error' => 'Invalid category or up_to_id'] : ['success' => true, 'unread' => $unread];
    }

    /** 通知設定 of the logged-in user. */
    private function getSettings() {
        $user_id = $_SESSION['userid'] ?? '';
        if ($user_id === '') {
            return ['error' => 'Unauthorized'];
        }
        if (!NotificationPreferences::ensureSchema($this->notificationModel)) {
            return ['error' => 'Settings are not available'];
        }
        return ['success' => true, 'settings' => NotificationPreferences::getForUser($this->notificationModel, $user_id)];
    }

    /** Saves 通知設定 of the logged-in user. Body: settings = JSON [{group, enabled, important}, ...] */
    private function saveSettings() {
        $user_id = $_SESSION['userid'] ?? '';
        if ($user_id === '') {
            return ['error' => 'Unauthorized'];
        }
        if (!NotificationPreferences::ensureSchema($this->notificationModel)) {
            return ['error' => 'Settings are not available'];
        }
        $raw = $_POST['settings'] ?? '';
        if ($raw === '') {
            $input = json_decode(file_get_contents('php://input'), true);
            $items = is_array($input) && isset($input['settings']) ? $input['settings'] : null;
        } else {
            $items = json_decode($raw, true);
        }
        if (!is_array($items)) {
            return ['error' => 'Invalid settings'];
        }
        $rows = NotificationPreferences::saveForUser($this->notificationModel, $user_id, $items);
        return ['success' => true, 'settings' => $rows];
    }

    /**
     * Xuất danh sách thông báo dạng JSON.
     * Query: user_id (bắt buộc nếu không có session), limit (default 500, max 5000), offset (default 0),
     * category = all | project | soumu (khớp tab UI: event bắt đầu form hoặc other → 総務),
     * download=1 để tải file .json
     */
    private function exportNotifications() {
        $user_id = $_GET['user_id'] ?? $_POST['user_id'] ?? '';
        if (empty($user_id) && !empty($_SESSION['userid'])) {
            $user_id = $_SESSION['userid'];
        }
        if (empty($user_id)) {
            return ['error' => 'Missing user_id'];
        }

        $limit = isset($_GET['limit']) ? intval($_GET['limit']) : 500;
        if ($limit < 1) {
            $limit = 1;
        }
        if ($limit > 5000) {
            $limit = 5000;
        }
        $offset = isset($_GET['offset']) ? intval($_GET['offset']) : 0;
        if ($offset < 0) {
            $offset = 0;
        }
        $category = isset($_GET['category']) ? strtolower(trim($_GET['category'])) : 'all';
        if (!in_array($category, ['all', 'project', 'soumu'], true)) {
            $category = 'all';
        }

        $catSql = '';
        if ($category === 'soumu') {
            $catSql = " AND (COALESCE(n.event,'') LIKE 'form%' OR COALESCE(n.event,'') LIKE 'other%') ";
        } elseif ($category === 'project') {
            $catSql = " AND NOT (COALESCE(n.event,'') LIKE 'form%' OR COALESCE(n.event,'') LIKE 'other%') ";
        }

        $uidEsc = $this->notificationModel->quote($user_id);

        $countSql = "SELECT COUNT(*) AS cnt FROM notification_user nu 
                INNER JOIN notification n ON nu.notification_id = n.id 
                WHERE nu.user_id = '" . $uidEsc . "' " . $catSql;
        $countRow = $this->notificationModel->fetchOne($countSql);
        $total = isset($countRow['cnt']) ? (int) $countRow['cnt'] : 0;

        $sql = "SELECT n.*, nu.is_read, nu.read_at 
                FROM notification_user nu 
                INNER JOIN notification n ON nu.notification_id = n.id 
                WHERE nu.user_id = '" . $uidEsc . "' " . $catSql . "
                ORDER BY n.created_at DESC 
                LIMIT $limit OFFSET $offset";

        $list = $this->notificationModel->fetchAll($sql);
        $out = [];
        foreach ($list as $row) {
            $ev = isset($row['event']) ? (string) $row['event'] : '';
            $tab = (strpos($ev, 'form') === 0 || strpos($ev, 'other') === 0) ? 'soumu' : 'project';
            $dataRaw = $row['data'] ?? null;
            $dataParsed = null;
            if ($dataRaw !== null && $dataRaw !== '') {
                $decoded = json_decode($dataRaw, true);
                $dataParsed = (json_last_error() === JSON_ERROR_NONE) ? $decoded : $dataRaw;
            }
            $row['category'] = $tab;
            $row['data_parsed'] = $dataParsed;
            $out[] = $row;
        }

        return [
            'success' => true,
            'total' => $total,
            'limit' => $limit,
            'offset' => $offset,
            'category' => $category,
            'notifications' => $out,
        ];
    }
    
    private function markRead() {
        $user_id = $_POST['user_id'] ?? '';
        $notification_id = $_POST['notification_id'] ?? 0;
        if (empty($user_id) || empty($notification_id)) {
            return ['error' => 'Missing user_id or notification_id'];
        }
        $sql = sprintf(
            "UPDATE notification_user SET is_read = 1, read_at = NOW() WHERE notification_id = %d AND user_id = '%s'",
            intval($notification_id),
            $this->notificationModel->quote($user_id)
        );
        $this->notificationModel->query($sql);
        return ['success' => true];
    }
    
    private function markReadMulti() {
        $user_id = $_POST['user_id'] ?? '';
        $notification_ids = $_POST['notification_ids'] ?? [];
        if (is_string($notification_ids)) {
            $notification_ids = explode(',', $notification_ids);
        }
        if (empty($user_id) || empty($notification_ids) || !is_array($notification_ids)) {
            return ['error' => 'Missing user_id or notification_ids'];
        }
        $ids = array_map('intval', $notification_ids);
        $ids_str = implode(',', $ids);
        $sql = sprintf(
            "UPDATE notification_user SET is_read = 1, read_at = NOW() WHERE user_id = '%s' AND notification_id IN (%s)",
            $this->notificationModel->quote($user_id),
            $ids_str
        );
        $this->notificationModel->query($sql);
        return ['success' => true];
    }
    
    private function markUnread() {
        $user_id = $_POST['user_id'] ?? '';
        $notification_id = $_POST['notification_id'] ?? 0;
        if (empty($user_id) || empty($notification_id)) {
            return ['error' => 'Missing user_id or notification_id'];
        }
        $sql = sprintf(
            "UPDATE notification_user SET is_read = 0, read_at = NULL WHERE notification_id = %d AND user_id = '%s'",
            intval($notification_id),
            $this->notificationModel->quote($user_id)
        );
        $this->notificationModel->query($sql);
        return ['success' => true];
    }
    
    private function getConfig() {
        $config = EnvConfig::getFirebaseConfig();
        
        // Only return public config (no sensitive data)
        return [
            'apiKey' => $config['apiKey'],
            'authDomain' => $config['authDomain'],
            'projectId' => $config['projectId'],
            'storageBucket' => $config['storageBucket'],
            'messagingSenderId' => $config['messagingSenderId'],
            'appId' => $config['appId'],
            'databaseURL' => $config['databaseURL']
        ];
    }
}

// Handle the request
if ($_SERVER['REQUEST_METHOD'] === 'POST' || $_SERVER['REQUEST_METHOD'] === 'GET') {
    $api = new NotificationAPI();
    $result = $api->handleRequest();

    if (isset($result['error']) && $result['error'] === 'Unauthorized') {
        http_response_code(401);
    }

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($result, JSON_UNESCAPED_UNICODE);
}
?>
