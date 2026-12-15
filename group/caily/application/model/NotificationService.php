<?php
require_once(DIR_MODEL . 'notification.php');
require_once(DIR_LIBRARY . 'firebase_helper.php');
require_once(DIR_MODEL . 'NotificationPreferences.php');

class NotificationService {
    private $notificationModel;
    private $firebase;

    public function __construct() {
        $this->notificationModel = new Notification();
        $this->firebase = new FirebaseHelper();
    }

    /**
     * Tạo notification, mapping user nhận, gửi event lên Firebase
     * @param array $params (event, title, message, data, project_id, task_id, request_id, user_ids)
     * @return array
     */
    public function create($params) {
        $event = $params['event'] ?? '';
        $title = $params['title'] ?? '';
        $message = $params['message'] ?? '';
        $data = $params['data'] ?? null;
        $project_id = $params['project_id'] ?? null;
        $task_id = $params['task_id'] ?? null;
        $request_id = $params['request_id'] ?? null;
        $user_ids = $params['user_ids'] ?? [];
        if (!is_array($user_ids)) $user_ids = [$user_ids];
        if (empty($event) || empty($user_ids)) {
            return ['error' => 'Missing event or user_ids'];
        }
        if (empty($project_id) && is_array($data) && !empty($data['project_id'])) {
            $project_id = $data['project_id'];
        }
        if (empty($project_id)) {
            $project_id = null;
        }

        // 0. 通知設定: drop recipients who turned this group off, decide 重要 per recipient.
        //    (自部署 / 他部署 is decided when the list is read, from source_department_id.)
        //    Any failure here falls back to the old behaviour (everyone receives it, not 重要).
        $model = $this->notificationModel;
        $recipients = [];
        $sourceDepartmentId = isset($params['source_department_id']) ? intval($params['source_department_id']) : 0;
        $schemaReady = false;
        $resolved = false;
        try {
            $schemaReady = NotificationPreferences::ensureSchema($model);
            if (!$schemaReady) {
                throw new Exception('notification settings schema not available');
            }
            $recipients = NotificationPreferences::resolveRecipients($model, $event, $user_ids);
            $resolved = true;
            if ($sourceDepartmentId <= 0 && $project_id !== null) {
                $row = $model->fetchOne(sprintf("SELECT department_id FROM %sprojects WHERE id = %d", DB_PREFIX, intval($project_id)));
                $sourceDepartmentId = $row ? intval($row['department_id']) : 0;
            }
        } catch (Throwable $e) {
            error_log('NotificationService: preferences skipped: ' . $e->getMessage());
        }
        if (!$resolved) {
            $recipients = [];
            foreach ($user_ids as $uid) {
                $uid = trim((string) $uid);
                if ($uid !== '') {
                    $recipients[$uid] = 0;
                }
            }
        }
        if (empty($recipients)) {
            // Everyone turned this group off: nothing to store or push.
            return ['success' => true, 'notification_id' => null, 'skipped' => true];
        }

        // 1. Tạo notification
        $model->query(
            sprintf(
                "INSERT INTO %s (event, title, message, data, project_id, task_id, request_id%s, created_at) VALUES ('%s', '%s', '%s', '%s', %s, %s, %s%s, NOW())",
                $model->table,
                $schemaReady ? ', source_department_id' : '',
                $model->quote($event),
                $model->quote($title),
                $model->quote($message),
                $model->quote(is_array($data) ? json_encode($data) : $data),
                $project_id === null ? 'NULL' : intval($project_id),
                $task_id === null ? 'NULL' : intval($task_id),
                $request_id === null ? 'NULL' : intval($request_id),
                $schemaReady ? ', ' . ($sourceDepartmentId > 0 ? $sourceDepartmentId : 'NULL') : ''
            )
        );
        $notification_id = $model->handler->insert_id;
        // 2. Mapping user nhận (one multi-row insert)
        $values = [];
        foreach ($recipients as $uid => $important) {
            if ($schemaReady) {
                $values[] = sprintf("(%d, '%s', 0, NULL, %d)", $notification_id, $model->quote($uid), $important ? 1 : 0);
            } else {
                $values[] = sprintf("(%d, '%s', 0, NULL)", $notification_id, $model->quote($uid));
            }
        }
        $sql = "INSERT INTO notification_user (notification_id, user_id, is_read, read_at"
            . ($schemaReady ? ", is_important" : "")
            . ") VALUES " . implode(",", $values);
        $model->query($sql);
        $user_ids = array_keys($recipients);
        // 3. Chỉ cập nhật meta cho user trên Firebase (không gửi nội dung)
        foreach ($user_ids as $uid) {
            $this->firebase->updateUserNotificationMeta($uid, [
                'last_notification_time' => time(),
                'last_notification_id' => $notification_id
            ]);
        }
        return ['success' => true, 'notification_id' => $notification_id];
    }

    function sendProjectCommentNotification($project_id, $comment_id, $thread_id = null) {
        $data = [
            'comment_id' => $comment_id,
            'project_id' => $project_id
        ];
        
        // Add thread_id if provided
        if ($thread_id) {
            $data['thread_id'] = $thread_id;
        }
        
        $this->firebase->sendNotification('project_' . $project_id, 'new-comment', $data);
        return ['success' => true];
    }

    function sendTaskCommentNotification($task_id, $comment_id) {
        $this->firebase->sendNotification('task_' . $task_id, 'new-comment', [
            'comment_id' => $comment_id,
            'task_id' => $task_id
        ]);
        return ['success' => true];
    }
} 