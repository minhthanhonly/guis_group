<?php
/**
 * Per-user notification preferences.
 *
 * Every notification event belongs to one group. A user can turn a group off (no notification is
 * stored for them) or mark it 重要 (the row is highlighted in the bell list). Groups not set by the
 * user use the defaults below: every group is received; 納品 / ステータス変更 / 他部署の紐づけ案件の
 * 完了・納品・日程変更 are 重要 by default (default_important), the user can turn that off. The sender's data.is_important
 * flag is not used.
 *
 * Tables (created on first use, see ensureSchema):
 *   notification_user_settings (user_id, event_group, enabled, important)
 *     enabled / important NULL = use the group default
 *   notification_user.is_important  effective 重要 for that recipient, decided when it was sent
 *   notification.source_department_id department the notification is about (project department)
 *
 * 自部署 / 他部署 is decided when the list is read: the source department is 自部署 when the user
 * belongs to it and is not marked ゲスト there (user_department.is_guest, set on 部署設定).
 */
class NotificationPreferences {
    const SETTINGS_TABLE = 'notification_user_settings';

    /**
     * Group definitions, in the order shown on the settings screen.
     * category: tab in the bell list (project = 案件, soumu = 総務)
     */
    public static function groups() {
        return [
            'project_created' => [
                'label_ja' => '案件の新規作成', 'label_vi' => 'Tạo dự án mới',
                'category' => 'project', 'default_important' => 0,
                'events' => ['project_created', 'parent_project_created'],
            ],
            'project_member' => [
                'label_ja' => 'メンバー登録・解除', 'label_vi' => 'Thêm / gỡ thành viên',
                'category' => 'project', 'default_important' => 0,
                'events' => ['project_member_added', 'project_member_removed'],
            ],
            'project_updated' => [
                'label_ja' => '案件の更新', 'label_vi' => 'Cập nhật dự án',
                'category' => 'project', 'default_important' => 0,
                'events' => ['project_updated', 'project_teams_changed'],
            ],
            'project_status' => [
                'label_ja' => 'ステータス変更', 'label_vi' => 'Đổi trạng thái',
                'category' => 'project', 'default_important' => 1,
                'events' => ['project_status_changed'],
            ],
            'project_delivery' => [
                'label_ja' => '納品', 'label_vi' => 'Giao hàng',
                'category' => 'project', 'default_important' => 1,
                'events' => ['project_caily_nouki_updated', 'project_guis_nouki_updated'],
            ],
            'linked_completed' => [
                'label_ja' => '他部署の紐づけ案件の完了', 'label_vi' => 'Dự án liên kết của bộ phận khác hoàn thành',
                'category' => 'project', 'default_important' => 1,
                'events' => ['project_linked_completed'],
            ],
            'linked_delivered' => [
                'label_ja' => '他部署の紐づけ案件の納品', 'label_vi' => 'Dự án liên kết của bộ phận khác giao hàng',
                'category' => 'project', 'default_important' => 1,
                'events' => ['project_linked_delivered'],
            ],
            'linked_schedule' => [
                'label_ja' => '他部署の紐づけ案件の日程変更', 'label_vi' => 'Dự án liên kết của bộ phận khác đổi lịch',
                'category' => 'project', 'default_important' => 1,
                'events' => ['project_linked_schedule_changed'],
            ],
            'comment' => [
                'label_ja' => 'コメント・メンション', 'label_vi' => 'Bình luận / nhắc tên',
                'category' => 'project', 'default_important' => 0,
                'events' => ['project_comment_added', 'project_mention', 'task_mention'],
            ],
            'task' => [
                'label_ja' => 'タスク', 'label_vi' => 'Công việc (task)',
                'category' => 'project', 'default_important' => 0,
                'events' => ['task_created', 'task_assigned', 'task_assignee_removed', 'task_deleted'],
            ],
            'other' => [
                'label_ja' => 'その他', 'label_vi' => 'Khác',
                'category' => 'project', 'default_important' => 0,
                'events' => [],
            ],
            'form' => [
                'label_ja' => '申請（総務）', 'label_vi' => 'Đơn từ (Tổng vụ)',
                'category' => 'soumu', 'default_important' => 0,
                'events' => ['form_request_created', 'form_request_update', 'form_comment', 'form_request_deleted'],
            ],
        ];
    }

    /** Group key for an event name; unknown events fall back by prefix, then to 'other'. */
    public static function groupForEvent($event) {
        $event = (string) $event;
        foreach (self::groups() as $key => $group) {
            if (in_array($event, $group['events'], true)) {
                return $key;
            }
        }
        if (strpos($event, 'form') === 0) {
            return 'form';
        }
        if (strpos($event, 'task') === 0) {
            return 'task';
        }
        return 'other';
    }

    /**
     * Creates the settings table and the extra columns once per request.
     * @return bool true when every table and column exists (callers fall back to the old columns otherwise)
     */
    public static function ensureSchema($model) {
        static $ready = null;
        if ($ready !== null) {
            return $ready;
        }
        $ready = false;
        try {
            $model->query(
                "CREATE TABLE IF NOT EXISTS `" . self::SETTINGS_TABLE . "` (
                    `user_id` VARCHAR(64) NOT NULL,
                    `event_group` VARCHAR(32) NOT NULL,
                    `enabled` TINYINT(1) NULL DEFAULT NULL,
                    `important` TINYINT(1) NULL DEFAULT NULL,
                    `updated_at` DATETIME NULL DEFAULT NULL,
                    PRIMARY KEY (`user_id`, `event_group`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
            self::ensureColumn($model, 'notification_user', 'is_important', "TINYINT(1) NOT NULL DEFAULT 0");
            self::ensureColumn($model, DB_PREFIX . 'user_department', 'is_guest', "TINYINT(1) NOT NULL DEFAULT 0");
            self::ensureColumn($model, 'notification', 'source_department_id', "INT NULL DEFAULT NULL");
            $ready = true;
            self::ensureIndex($model, 'notification_user', 'idx_nu_user_read', '`user_id`, `is_read`, `notification_id`');
        } catch (Throwable $e) {
            error_log('NotificationPreferences::ensureSchema failed: ' . $e->getMessage());
        }
        return $ready;
    }

    private static function ensureColumn($model, $table, $column, $definition) {
        $row = $model->fetchOne(
            "SELECT COUNT(*) AS cnt FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() "
            . "AND TABLE_NAME = '" . $model->quote($table) . "' AND COLUMN_NAME = '" . $model->quote($column) . "'"
        );
        if (empty($row['cnt'])) {
            $model->query("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
            return true;
        }
        return false;
    }

    private static function ensureIndex($model, $table, $index, $columns) {
        $row = $model->fetchOne(
            "SELECT COUNT(*) AS cnt FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() "
            . "AND TABLE_NAME = '" . $model->quote($table) . "' AND INDEX_NAME = '" . $model->quote($index) . "'"
        );
        if (empty($row['cnt'])) {
            $model->query("ALTER TABLE `{$table}` ADD INDEX `{$index}` ({$columns})");
        }
    }

    /**
     * Stored settings for many users in one query.
     * @return array [userid => [group => ['enabled' => 0|1|null, 'important' => 0|1|null]]]
     */
    public static function loadForUsers($model, array $userIds) {
        $userIds = array_values(array_unique(array_filter(array_map('strval', $userIds), 'strlen')));
        if (empty($userIds)) {
            return [];
        }
        $quoted = array_map(function ($u) use ($model) {
            return "'" . $model->quote($u) . "'";
        }, $userIds);
        $rows = $model->fetchAll(
            "SELECT user_id, event_group, enabled, important FROM `" . self::SETTINGS_TABLE . "` WHERE user_id IN (" . implode(',', $quoted) . ")"
        );
        $out = [];
        foreach ((array) $rows as $row) {
            $out[(string) $row['user_id']][(string) $row['event_group']] = [
                'enabled' => $row['enabled'] === null ? null : (int) $row['enabled'],
                'important' => $row['important'] === null ? null : (int) $row['important'],
            ];
        }
        return $out;
    }

    /**
     * Decides, for one event, who still receives it and whether it is 重要 for them.
     * @return array [userid => 0|1 important]
     */
    public static function resolveRecipients($model, $event, array $userIds) {
        $group = self::groupForEvent($event);
        $groups = self::groups();
        $defaultImportant = !empty($groups[$group]['default_important']);
        $settings = self::loadForUsers($model, $userIds);
        $out = [];
        foreach ($userIds as $uid) {
            $uid = trim((string) $uid);
            if ($uid === '' || isset($out[$uid])) {
                continue;
            }
            $pref = isset($settings[$uid][$group]) ? $settings[$uid][$group] : ['enabled' => null, 'important' => null];
            if ($pref['enabled'] === 0) {
                continue;
            }
            $out[$uid] = $pref['important'] === null ? ($defaultImportant ? 1 : 0) : (int) $pref['important'];
        }
        return $out;
    }

    /** Settings screen rows for one user: every group with its effective values. */
    public static function getForUser($model, $userId) {
        $stored = self::loadForUsers($model, [$userId]);
        $stored = isset($stored[(string) $userId]) ? $stored[(string) $userId] : [];
        $rows = [];
        foreach (self::groups() as $key => $group) {
            $pref = isset($stored[$key]) ? $stored[$key] : ['enabled' => null, 'important' => null];
            $rows[] = [
                'group' => $key,
                'label_ja' => $group['label_ja'],
                'label_vi' => $group['label_vi'],
                'category' => $group['category'],
                'enabled' => $pref['enabled'] === null ? 1 : $pref['enabled'],
                'important' => $pref['important'] === null ? (int) $group['default_important'] : $pref['important'],
                'default_important' => (int) $group['default_important'],
            ];
        }
        return $rows;
    }

    /**
     * Saves the settings screen. Values equal to the default are stored as NULL so that a later
     * change of the default still reaches users who never changed that group.
     * @param array $items [['group' => key, 'enabled' => 0|1, 'important' => 0|1], ...]
     */
    public static function saveForUser($model, $userId, array $items) {
        $groups = self::groups();
        $userId = (string) $userId;
        foreach ($items as $item) {
            $key = isset($item['group']) ? (string) $item['group'] : '';
            if (!isset($groups[$key])) {
                continue;
            }
            $enabled = !empty($item['enabled']) ? 1 : 0;
            $important = !empty($item['important']) ? 1 : 0;
            $enabledSql = $enabled === 1 ? 'NULL' : '0';
            $importantSql = $important === (int) $groups[$key]['default_important'] ? 'NULL' : (string) $important;
            $model->query(sprintf(
                "INSERT INTO `%s` (user_id, event_group, enabled, important, updated_at) VALUES ('%s', '%s', %s, %s, NOW())
                 ON DUPLICATE KEY UPDATE enabled = VALUES(enabled), important = VALUES(important), updated_at = NOW()",
                self::SETTINGS_TABLE,
                $model->quote($userId),
                $model->quote($key),
                $enabledSql,
                $importantSql
            ));
        }
        return self::getForUser($model, $userId);
    }

    /** Department ids where the user is a regular member (not ゲスト). */
    public static function ownDepartmentIds($model, $userId) {
        $rows = $model->fetchAll(
            "SELECT department_id FROM " . DB_PREFIX . "user_department WHERE userid = '" . $model->quote((string) $userId) . "' AND is_guest = 0"
        );
        return array_values(array_unique(array_map('intval', array_column((array) $rows, 'department_id'))));
    }

    /** Notifications of the 総務 tab; everything else is the 案件 tab. */
    const SOUMU_SQL = "(COALESCE(n.event,'') LIKE 'form%' OR COALESCE(n.event,'') LIKE 'other%')";

    /** 自部署 ids for an SQL IN (...). '0' when there are none: NOT IN (NULL) would never match. */
    private static function ownDepartmentList($model, $userId, $ready) {
        $ids = $ready ? self::ownDepartmentIds($model, $userId) : [];
        return empty($ids) ? '0' : implode(',', $ids);
    }

    /** WHERE conditions (nu, n) for one user and the tab / chips of the bell list. */
    private static function filterConditions($model, $userId, array $o, $ready, $ownList) {
        $where = ["nu.user_id = '" . $model->quote((string) $userId) . "'"];
        $category = isset($o['category']) ? (string) $o['category'] : '';
        if ($category === 'soumu') {
            $where[] = self::SOUMU_SQL;
        } elseif ($category === 'project') {
            $where[] = "NOT " . self::SOUMU_SQL;
        }
        if (!empty($o['unread'])) {
            $where[] = "nu.is_read = 0";
        }
        if ($ready) {
            $scope = isset($o['scope']) ? (string) $o['scope'] : '';
            if ($scope === 'other') {
                $where[] = "(n.source_department_id IS NOT NULL AND n.source_department_id NOT IN (" . $ownList . "))";
            } elseif ($scope === 'own') {
                $where[] = "(n.source_department_id IS NULL OR n.source_department_id IN (" . $ownList . "))";
            }
            if (!empty($o['important'])) {
                $where[] = "nu.is_important = 1";
            }
        }
        return $where;
    }

    /**
     * 既読にする: marks every unread notification of the open tab (and active chips) as read,
     * not only the rows loaded in the browser.
     * @param array $o category (project|soumu, required), scope, important,
     *                 up_to_id = newest id the user has on screen; later ones stay unread
     * @return array|null fresh unread counts, null when category / up_to_id is missing
     */
    public static function markAllRead($model, $userId, array $o) {
        $category = isset($o['category']) ? (string) $o['category'] : '';
        $upTo = isset($o['up_to_id']) ? intval($o['up_to_id']) : 0;
        if (!in_array($category, ['project', 'soumu'], true) || $upTo <= 0) {
            return null;
        }
        $ready = self::ensureSchema($model);
        $where = self::filterConditions($model, $userId, $o, $ready, self::ownDepartmentList($model, $userId, $ready));
        $where[] = "n.id <= " . $upTo;
        $model->query(
            "UPDATE notification_user nu JOIN notification n ON n.id = nu.notification_id
             SET nu.is_read = 1, nu.read_at = NOW()
             WHERE nu.is_read = 0 AND " . implode(' AND ', $where)
        );
        return self::listForUser($model, $userId, ['limit' => 1])['unread'];
    }

    /**
     * Bell list for one user, filtered before LIMIT, plus unread counts that do not depend on the page.
     * @param array $o limit (1-100), category (project|soumu), scope (own|other), unread, important,
     *                 id (one notification), before_id (rows older than this id)
     * @return array notifications, has_more, unread {total, project, soumu, important}
     */
    public static function listForUser($model, $userId, array $o = []) {
        $limit = isset($o['limit']) ? intval($o['limit']) : 50;
        $limit = max(1, min(100, $limit));
        $ready = self::ensureSchema($model);
        $uidEsc = $model->quote((string) $userId);
        $soumuSql = self::SOUMU_SQL;
        $ownList = self::ownDepartmentList($model, $userId, $ready);
        $where = self::filterConditions($model, $userId, $o, $ready, $ownList);
        if (!empty($o['id'])) {
            $where[] = "n.id = " . intval($o['id']);
        }
        if (!empty($o['before_id'])) {
            $where[] = "n.id < " . intval($o['before_id']);
        }

        $extraCols = $ready
            ? ", nu.is_important AS user_important, CASE WHEN n.source_department_id IS NULL THEN NULL"
              . " WHEN n.source_department_id IN (" . $ownList . ") THEN 0 ELSE 1 END AS is_other_dept"
            : ", 0 AS user_important, NULL AS is_other_dept";
        $list = $model->fetchAll(
            "SELECT n.*, nu.is_read, nu.read_at" . $extraCols . "
             FROM notification_user nu
             JOIN notification n ON nu.notification_id = n.id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY n.id DESC
             LIMIT " . ($limit + 1)
        );
        $hasMore = count($list) > $limit;
        if ($hasMore) {
            array_pop($list);
        }

        // Unread counts for the badges (tabs and filter chips), independent of the loaded page and filters
        $importantCol = $ready ? "nu.is_important" : "0";
        $otherSql = $ready
            ? "(n.source_department_id IS NOT NULL AND n.source_department_id NOT IN (" . $ownList . "))"
            : "0";
        $counts = $model->fetchOne(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(CASE WHEN " . $soumuSql . " THEN 1 ELSE 0 END), 0) AS soumu,
                    COALESCE(SUM(CASE WHEN " . $importantCol . " = 1 THEN 1 ELSE 0 END), 0) AS important,
                    COALESCE(SUM(CASE WHEN " . $soumuSql . " AND " . $importantCol . " = 1 THEN 1 ELSE 0 END), 0) AS soumu_important,
                    COALESCE(SUM(CASE WHEN NOT " . $soumuSql . " AND " . $otherSql . " THEN 1 ELSE 0 END), 0) AS project_other
             FROM notification_user nu
             JOIN notification n ON nu.notification_id = n.id
             WHERE nu.user_id = '" . $uidEsc . "' AND nu.is_read = 0"
        );
        $total = (int) ($counts['total'] ?? 0);
        $soumu = (int) ($counts['soumu'] ?? 0);
        $important = (int) ($counts['important'] ?? 0);
        $soumuImportant = (int) ($counts['soumu_important'] ?? 0);
        $projectOther = (int) ($counts['project_other'] ?? 0);

        return [
            'notifications' => $list,
            'has_more' => $hasMore,
            'unread' => [
                'total' => $total,
                'project' => $total - $soumu,
                'soumu' => $soumu,
                'important' => $important,
                // per tab, per filter chip
                'filters' => [
                    'project' => [
                        'all' => $total - $soumu,
                        'own' => $total - $soumu - $projectOther,
                        'other' => $projectOther,
                        'important' => $important - $soumuImportant,
                    ],
                    'soumu' => [
                        'all' => $soumu,
                        'important' => $soumuImportant,
                    ],
                ],
            ],
        ];
    }
}
