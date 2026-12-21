<?php

class Department extends ApplicationModel {
    function __construct() {
        $this->table = DB_PREFIX . 'departments';
        $this->schema = array(
            'id' => array('except' => array('search')),
            'name' => array(),
            'description' => array(),
            'can_project' => array(),
            'note_labels' => array(),
            'created_at' => array('except' => array('search')),
            'updated_at' => array('except' => array('search')),
            'is_active' => array()
        );
        $this->connect();
        $this->ensureProjectViewEndDateColumn();
        $this->ensureGuestColumn();
        $this->ensureNoteLabelsColumn();
        $this->ensureDefaultTasksTable();
        $this->ensureProjectListColumnDefaultsTable();
    }

    /**
     * プロジェクト権限: 期限日閲覧 (project_view_end_date)
     */
    private function ensureProjectViewEndDateColumn() {
        static $ensured = false;
        if ($ensured) {
            return;
        }
        $ensured = true;
        $table = DB_PREFIX . 'user_department';
        $row = $this->fetchOne(
            "SELECT COUNT(*) AS cnt FROM INFORMATION_SCHEMA.COLUMNS "
            . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $this->quote($table) . "' "
            . "AND COLUMN_NAME = 'project_view_end_date'"
        );
        if (!empty($row['cnt'])) {
            return;
        }
        $this->query(
            "ALTER TABLE `{$table}` ADD COLUMN `project_view_end_date` tinyint(1) NOT NULL DEFAULT 0 "
            . "COMMENT 'プロジェクト権限: 期限日閲覧' AFTER `project_comment`"
        );
    }

    /**
     * ゲスト (is_guest): the user takes part in this department as a guest. It is not a permission;
     * it only tells which departments are the user's own (自部署) — e.g. for the 通知 自部署 / 他部署 filter.
     */
    private function ensureGuestColumn() {
        static $ensured = false;
        if ($ensured) {
            return;
        }
        $ensured = true;
        $table = DB_PREFIX . 'user_department';
        $row = $this->fetchOne(
            "SELECT COUNT(*) AS cnt FROM INFORMATION_SCHEMA.COLUMNS "
            . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $this->quote($table) . "' "
            . "AND COLUMN_NAME = 'is_guest'"
        );
        if (!empty($row['cnt'])) {
            return;
        }
        $this->query(
            "ALTER TABLE `{$table}` ADD COLUMN `is_guest` tinyint(1) NOT NULL DEFAULT 0 "
            . "COMMENT 'ゲスト (1 = 自部署ではない)' AFTER `department_id`"
        );
    }

    /** ゲスト flag of one member from the edit form (is_guest[userid] = 'true'). */
    private function buildGuestFlagFromPost($userid) {
        return (isset($_POST['is_guest'][$userid]) && $_POST['is_guest'][$userid] == 'true') ? 1 : 0;
    }

    /**
     * メモラベル (note_labels) — JSON array of {name, color}
     */
    private function ensureNoteLabelsColumn() {
        static $ensured = false;
        if ($ensured) {
            return;
        }
        $ensured = true;
        $table = $this->table;
        $row = $this->fetchOne(
            "SELECT COUNT(*) AS cnt FROM INFORMATION_SCHEMA.COLUMNS "
            . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $this->quote($table) . "' "
            . "AND COLUMN_NAME = 'note_labels'"
        );
        if (!empty($row['cnt'])) {
            return;
        }
        $this->query(
            "ALTER TABLE `{$table}` ADD COLUMN `note_labels` TEXT NULL DEFAULT NULL "
            . "COMMENT 'メモラベル JSON [{name,color}]' AFTER `can_project`"
        );
    }

    /**
     * Normalize note_labels to [{name, color}, ...]
     */
    private function normalizeNoteLabels($raw) {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        $seen = [];
        foreach ($raw as $item) {
            if (!is_array($item)) {
                continue;
            }
            $name = isset($item['name']) ? trim((string)$item['name']) : '';
            if ($name === '' || mb_strlen($name) > 100) {
                continue;
            }
            if (isset($seen[$name])) {
                continue;
            }
            $seen[$name] = true;
            $color = isset($item['color']) ? trim((string)$item['color']) : '#6c757d';
            if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
                $color = '#6c757d';
            }
            $out[] = ['name' => $name, 'color' => $color];
        }
        return $out;
    }

    private function encodeNoteLabels($raw) {
        $normalized = $this->normalizeNoteLabels($raw);
        if (empty($normalized)) {
            return null;
        }
        return json_encode($normalized, JSON_UNESCAPED_UNICODE);
    }

    private function decodeNoteLabelsForResponse($value) {
        return $this->normalizeNoteLabels($value);
    }

    private function parseNoteLabelsFromRequest() {
        if (isset($_POST['note_labels'])) {
            $raw = $_POST['note_labels'];
            if (is_string($raw)) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    return $this->encodeNoteLabels($decoded);
                }
            }
            if (is_array($raw)) {
                return $this->encodeNoteLabels($raw);
            }
        }
        return null;
    }

    function list() {
        $query = sprintf(
            "SELECT c.*
            FROM {$this->table} c
            WHERE c.is_active = 1
            ORDER BY c.id ASC"
        );
        $rows = $this->fetchAll($query);
        $this->attachDepartmentListAggregates($rows);
        return $rows;
    }

    private function attachDepartmentListAggregates(array &$rows) {
        if (empty($rows)) {
            return;
        }
        $deptIds = array_values(array_filter(array_map('intval', array_column($rows, 'id')), function ($id) {
            return $id > 0;
        }));
        if (empty($deptIds)) {
            return;
        }
        $idsList = implode(',', $deptIds);

        $projectMap = [];
        $projectRows = $this->fetchAll(sprintf(
            "SELECT department_id, COUNT(*) as project_count FROM %sprojects WHERE department_id IN (%s) GROUP BY department_id",
            DB_PREFIX,
            $idsList
        ));
        foreach ($projectRows as $row) {
            $projectMap[(int)$row['department_id']] = (int)$row['project_count'];
        }

        $employeeMap = [];
        $employeeRows = $this->fetchAll(sprintf(
            "SELECT department_id, COUNT(*) as num_employees FROM %suser_department WHERE department_id IN (%s) GROUP BY department_id",
            DB_PREFIX,
            $idsList
        ));
        foreach ($employeeRows as $row) {
            $employeeMap[(int)$row['department_id']] = (int)$row['num_employees'];
        }

        foreach ($rows as &$row) {
            $deptId = (int)$row['id'];
            $row['project_count'] = $projectMap[$deptId] ?? 0;
            $row['num_employees'] = $employeeMap[$deptId] ?? 0;
            $row['note_labels'] = $this->decodeNoteLabelsForResponse(
                isset($row['note_labels']) ? $row['note_labels'] : null
            );
        }
        unset($row);
    }

    function listByUser() {
        if($_SESSION['authority'] != 'administrator'){
            $query = sprintf( 
                "SELECT DISTINCT c.*
                FROM {$this->table} c
                JOIN " . DB_PREFIX . "user_department ud ON c.id = ud.department_id
                WHERE ud.userid = '%s' AND c.can_project = 1 AND c.is_active = 1
                ORDER BY c.id ASC",
                $_SESSION['userid']
            );
        } else {
            $query = sprintf(
                "SELECT c.*
                FROM {$this->table} c
                WHERE c.is_active = 1 AND c.can_project = 1
                ORDER BY c.id ASC"
            );
        }
        
        $rows = $this->fetchAll($query);
        foreach ($rows as &$row) {
            $row['note_labels'] = $this->decodeNoteLabelsForResponse(
                isset($row['note_labels']) ? $row['note_labels'] : null
            );
        }
        unset($row);
        return $rows;
    }

    function list_department() {
        $query = sprintf(
            "SELECT c.*
            FROM {$this->table} c
            WHERE c.is_active = 1
            ORDER BY c.id ASC"
        );
        return $this->fetchAll($query);
    }

    private static function departmentPermissionFields() {
        return [
            'project_manager',
            'project_director_stat',
            'project_director_view',
            'project_director_edit',
            'project_add',
            'project_edit',
            'project_delete',
            'project_comment',
            'project_view_end_date',
            'task_view',
            'task_add',
            'task_edit',
            'task_delete',
        ];
    }

    private function normalizeDepartmentPermissionRow(array $row) {
        $perm = [];
        foreach (self::departmentPermissionFields() as $field) {
            $perm[$field] = (int) ($row[$field] ?? 0);
        }
        return $perm;
    }

    private function buildDepartmentPermissionFromPost($userid) {
        $perm = [];
        foreach (self::departmentPermissionFields() as $field) {
            $perm[$field] = (isset($_POST[$field][$userid]) && $_POST[$field][$userid] == 'true') ? 1 : 0;
        }
        return $perm;
    }

    private function getDepartmentMembersPermissionMap($departmentId) {
        $fields = implode(', ', self::departmentPermissionFields());
        $rows = $this->fetchAll(sprintf(
            "SELECT userid, %s FROM %suser_department WHERE department_id = %d",
            $fields,
            DB_PREFIX,
            intval($departmentId)
        ));
        $map = [];
        foreach ($rows as $row) {
            $map[$row['userid']] = $this->normalizeDepartmentPermissionRow($row);
        }
        return $map;
    }

    /**
     * Userids whose department membership or permissions changed (for session invalidation).
     */
    private function collectDepartmentPermissionChangeUserids($departmentId, array $newMemberUserids) {
        $oldMap = $this->getDepartmentMembersPermissionMap($departmentId);
        $changed = [];

        foreach ($oldMap as $userid => $oldPerm) {
            if (!in_array($userid, $newMemberUserids, true)) {
                $changed[] = $userid;
            }
        }

        foreach ($newMemberUserids as $userid) {
            $newPerm = $this->buildDepartmentPermissionFromPost($userid);
            if (!isset($oldMap[$userid])) {
                $changed[] = $userid;
            } elseif ($oldMap[$userid] !== $newPerm) {
                $changed[] = $userid;
            }
        }

        return array_values(array_unique($changed));
    }

    function add() {
        $data = array(
            'name' => $_POST['name'],
            'description' => $_POST['description'],
            'can_project' => $_POST['can_project'],
            'note_labels' => $this->parseNoteLabelsFromRequest(),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s')
        );
        $department_id = $this->query_insert($data);
        
        // Add department members
        if (isset($_POST['members']) && is_array($_POST['members'])) {
            foreach ($_POST['members'] as $user_id) {
                $member_data = array_merge(
                    [
                        'department_id' => $department_id,
                        'userid' => $user_id,
                        'is_guest' => $this->buildGuestFlagFromPost($user_id),
                    ],
                    $this->buildDepartmentPermissionFromPost($user_id)
                );
                $this->query_insert($member_data, DB_PREFIX . 'user_department');
            }
        }

        if (isset($_POST['members']) && is_array($_POST['members'])) {
            $this->invalidateUserLoginByUserids($_POST['members']);
        }
        
        return $department_id;
    }

    function edit() {
        $id = $_GET['id'];
        $newMemberUserids = (isset($_POST['members']) && is_array($_POST['members'])) ? $_POST['members'] : [];
        $changedUserids = $this->collectDepartmentPermissionChangeUserids($id, $newMemberUserids);
        $data = array(
            'name' => $_POST['name'],
            'description' => $_POST['description'],
            'can_project' => $_POST['can_project'],
            'note_labels' => $this->parseNoteLabelsFromRequest(),
            'updated_at' => date('Y-m-d H:i:s')
        );
        
        // Update department info
        $this->query_update($data, ['id' => $id]);
        
        // Update department members
        $this->query("DELETE FROM " . DB_PREFIX . "user_department WHERE department_id = " . intval($id));
        if (isset($_POST['members']) && is_array($_POST['members'])) {
            foreach ($_POST['members'] as $user_id) {
                $member_data = array_merge(
                    [
                        'department_id' => $id,
                        'userid' => $user_id,
                        'is_guest' => $this->buildGuestFlagFromPost($user_id),
                    ],
                    $this->buildDepartmentPermissionFromPost($user_id)
                );
                $this->query_insert($member_data, DB_PREFIX . 'user_department');
            }
        }

        $this->invalidateUserLoginByUserids($changedUserids);
        
        return true;
    }

    function delete() {
        $id = $_GET['id'];
        $this->invalidateUserLoginForDepartmentId($id);
        // Check if category is in use
        $query = sprintf(
            "SELECT COUNT(*) as count FROM " . DB_PREFIX . "projects WHERE department_id = %d",
            intval($id)
        );
        $result = $this->fetchOne($query);
        
        if ($result['count'] > 0) {
            throw new Exception('この部署は使用中のため削除できません。');
        }
        $query = sprintf("DELETE FROM groupware_user_department WHERE department_id = %d", intval($id));
        $this->query($query);
        return $this->query_update(['is_active' => 0], ['id' => $id]);
    }

    function get() {
        $id = $_GET['id'];
        $query = sprintf(
            "SELECT c.*
            FROM {$this->table} c
            WHERE c.id = %d",
            intval($id)
        );
        $department = $this->fetchOne($query);
        if ($department) {
            $rows = [$department];
            $this->attachDepartmentListAggregates($rows);
            $department = $rows[0];
        }
        
        // Get department members with their permissions
        if ($department) {
            $query = sprintf(
                "SELECT ud.userid, u.realname as user_name, ud.is_guest,
                ud.project_manager, ud.project_director, ud.project_director_stat, ud.project_director_view, ud.project_director_edit,
                ud.project_add, ud.project_edit, ud.project_delete, ud.project_comment, ud.project_view_end_date,
                ud.task_view, ud.task_add, ud.task_edit, ud.task_delete
                FROM " . DB_PREFIX . "user_department ud
                LEFT JOIN " . DB_PREFIX . "user u ON u.userid = ud.userid
                WHERE ud.department_id = %d AND (u.is_suspend = 0 OR u.is_suspend IS NULL)",
                intval($id)
            );
            $department['members'] = $this->fetchAll($query);
            $department['note_labels'] = $this->decodeNoteLabelsForResponse(
                isset($department['note_labels']) ? $department['note_labels'] : null
            );
        }
        
        return $department;
    }

    function get_users() {
        $department_id = $_GET['department_id'];
        $query = sprintf(
            "SELECT u.id, u.realname as user_name, u.userid as user_id
            FROM " . DB_PREFIX . "user u
            JOIN " . DB_PREFIX . "user_department ud ON u.userid = ud.userid
            WHERE ud.department_id = %d
            AND (u.is_suspend = 0 OR u.is_suspend IS NULL)
            ORDER BY u.id ASC",
            intval($department_id)
        );
        return $this->fetchAll($query);
    }

    function get_user_permissions() {
        if (($_SESSION['authority'] ?? '') === 'administrator') {
            return [[
                'project_manager' => 1,
                'project_director' => 1,
                'project_director_stat' => 1,
                'project_director_view' => 1,
                'project_director_edit' => 1,
                'project_add' => 1,
                'project_edit' => 1,
                'project_delete' => 1,
                'project_comment' => 1,
                'project_view_end_date' => 1,
                'department_id' => 0,
            ]];
        }
        $userid = $_SESSION['userid'];
        $query = sprintf(
            "SELECT ud.*, d.name as department_name, d.id as department_id
            FROM " . DB_PREFIX . "user_department ud
            JOIN " . DB_PREFIX . "departments d ON ud.department_id = d.id
            WHERE ud.userid = '%s'",
            $userid
        );
        return $this->fetchAll($query);
    }

    function get_user_permission_by_department() {
        $userid = $_SESSION['userid'];
        $department_id = $_GET['department_id'];
        $query = sprintf(
            "SELECT ud.*
            FROM " . DB_PREFIX . "user_department ud
            WHERE ud.userid = '%s' AND ud.department_id = %d",
            $userid,
            intval($department_id)
        );
        return $this->fetchOne($query);
    }

    // --- Custom Fields Management ---
    private function customFieldsTable() {
        return 'department_custom_fields';
    }

    private function _normalizeCustomFields($fields) {
        if (!isset($fields) || !is_array($fields)) {
            return [];
        }
        $normalized = [];
        foreach ($fields as $f) {
            $opts = [];
            if (isset($f['options'])) {
                if (is_array($f['options'])) {
                    $opts = $f['options'];
                } else {
                    // UI nhập カンマ区切り; cũng hỗ trợ xuống dòng
                    $raw = str_replace(["\r\n", "\r"], "\n", (string)$f['options']);
                    if (strpos($raw, "\n") !== false) {
                        $parts = explode("\n", $raw);
                    } else {
                        $parts = explode(',', $raw);
                    }
                    $opts = array_values(array_filter(array_map('trim', $parts), function ($v) {
                        return $v !== '';
                    }));
                }
            }
            $normalized[] = [
                'label'   => isset($f['label']) ? (string)$f['label'] : '',
                'type'    => isset($f['type']) && $f['type'] !== '' ? (string)$f['type'] : 'text',
                'options' => $opts,
                // Thuộc tính one_row: lưu boolean (true nếu trường chiếm trọn 1 hàng / col-12)
                'one_row' => !empty($f['one_row']) ? 1 : 0
            ];
        }
        return $normalized;
    }

    private function invalidateCustomFieldsCache() {
        $userId = isset($_SESSION['userid']) ? (string)$_SESSION['userid'] : '';
        if ($userId === '') {
            return;
        }
        if (!class_exists('ApiCache', false)) {
            require_once dirname(__DIR__) . '/library/ApiCache.php';
        }
        // getCustomFields từng được cache theo user — xóa cache user hiện tại sau khi ghi
        ApiCache::invalidateUser($userId);
    }

    function saveCustomFields() {
        $json = file_get_contents('php://input');
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return ['success' => false, 'message' => 'Invalid JSON'];
        }
        $table = $this->customFieldsTable();
        $department_id = isset($data['department_id']) ? intval($data['department_id']) : 0;
        $id = intval($data['id']);
        $name = isset($data['name']) ? $data['name'] : '';
        $fieldsRaw = isset($data['fields']) ? $data['fields'] : [];
        $fields = json_encode($this->_normalizeCustomFields($fieldsRaw), JSON_UNESCAPED_UNICODE);

        try {
            $affected = $this->query_update(
                ['department_id' => $department_id, 'fields' => $fields, 'name' => $name],
                ['id' => $id],
                $table
            );
        } catch (Exception $e) {
            return ['success' => false, 'message' => '更新に失敗しました。', 'error' => $e->getMessage()];
        }
        if ($affected === false || $affected < 0) {
            return ['success' => false, 'message' => '更新に失敗しました。'];
        }
        if ($affected === 0) {
            return ['success' => false, 'message' => '対象レコードが見つかりません。'];
        }
        $this->invalidateCustomFieldsCache();
        return ['success' => true];
    }

    function removeCustomFields() {
        $json = file_get_contents('php://input');
        $data = json_decode($json, true);
        if (!is_array($data) || !isset($data['id'])) {
            return ['success' => false, 'message' => 'Invalid JSON'];
        }
        $id = intval($data['id']);
        try {
            $this->query_delete(['id' => $id], $this->customFieldsTable());
        } catch (Exception $e) {
            return ['success' => false, 'message' => '削除に失敗しました。', 'error' => $e->getMessage()];
        }
        $this->invalidateCustomFieldsCache();
        return ['success' => true];
    }

    function addCustomFields() {
        $json = file_get_contents('php://input');
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return ['success' => false, 'message' => 'Invalid JSON'];
        }
        $table = $this->customFieldsTable();
        $department_id = intval($data['department_id']);
        $name = isset($data['name']) ? $data['name'] : '';
        $fieldsRaw = isset($data['fields']) ? $data['fields'] : [];
        $fields = json_encode($this->_normalizeCustomFields($fieldsRaw), JSON_UNESCAPED_UNICODE);
        try {
            $insertId = $this->query_insert(
                ['department_id' => $department_id, 'fields' => $fields, 'name' => $name],
                $table
            );
        } catch (Exception $e) {
            return ['success' => false, 'message' => '登録に失敗しました。', 'error' => $e->getMessage()];
        }
        if (!$insertId) {
            return ['success' => false, 'message' => '登録に失敗しました。'];
        }
        $this->invalidateCustomFieldsCache();
        return ['success' => true, 'id' => $insertId];
    }

    function getCustomFields() {
        $rows = $this->fetchAll("SELECT * FROM " . $this->customFieldsTable() . " ORDER BY id ASC");
        $result = [];
        foreach ($rows as $row) {
            $fields = json_decode($row['fields'], true);
            if (!is_array($fields)) {
                $fields = [];
            }
            // Chuẩn hóa options về string (カンマ区切り) cho UI
            foreach ($fields as &$field) {
                if (isset($field['options']) && is_array($field['options'])) {
                    $field['options'] = implode(',', $field['options']);
                } elseif (!isset($field['options'])) {
                    $field['options'] = '';
                }
            }
            unset($field);
            $result[] = [
                'id' => $row['id'],
                'name' => $row['name'],
                'department_id' => $row['department_id'],
                'fields' => $fields
            ];
        }
        return $result;
    }

    function getAll() {
        $query = sprintf(
            "SELECT id, name FROM %s WHERE is_active = 1 ORDER BY name",
            $this->table
        );
        return $this->fetchAll($query);
    }

    // --- Default Tasks Management (per department) ---

    private function defaultTasksTable() {
        return 'department_default_tasks';
    }

    private function ensureDefaultTasksTable() {
        static $ensured = false;
        if ($ensured) {
            return;
        }
        $ensured = true;
        $table = $this->defaultTasksTable();
        try {
            $row = $this->fetchOne(
                "SELECT COUNT(*) AS cnt FROM INFORMATION_SCHEMA.TABLES "
                . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $this->quote($table) . "'"
            );
            if (!empty($row['cnt'])) {
                return;
            }
            $this->query(
                "CREATE TABLE IF NOT EXISTS `{$table}` ("
                . "`id` INT NOT NULL AUTO_INCREMENT,"
                . "`department_id` INT NOT NULL,"
                . "`tasks` TEXT NOT NULL COMMENT 'JSON array of default task definitions',"
                . "`updated_at` DATETIME NULL DEFAULT NULL,"
                . "`created_at` DATETIME NULL DEFAULT NULL,"
                . "PRIMARY KEY (`id`),"
                . "UNIQUE KEY `uk_department_default_tasks_department` (`department_id`)"
                . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
        } catch (Exception $e) {
            error_log('ensureDefaultTasksTable failed: ' . $e->getMessage());
        }
    }

    /**
     * Built-in defaults used when a department has no saved config.
     */
    /** Only this title gets default GUIS assignee + progress 100%. */
    public static function getDefaultContactTaskTitle() {
        return 'お客様との連絡・調整・納品対応';
    }

    public function getBuiltinDefaultTaskDefinitions() {
        $contactTitle = self::getDefaultContactTaskTitle();
        return array(
            array(
                'title' => $contactTitle,
                'price_pct' => 15,
                'task_kind' => '連絡',
                'assign_guis_receiver' => 1,
                'status' => 'completed',
                'progress' => 100,
                'drawing_count' => 1,
                'show_on_project' => 0,
            ),
            array(
                'title' => '全図面のチェック・確認作業',
                'price_pct' => 20,
                'task_kind' => 'チェック',
                'assign_guis_receiver' => 0,
                'status' => 'todo',
                'progress' => 0,
                'drawing_count' => 1,
                'show_on_project' => 0,
            ),
        );
    }

    /**
     * Stable DataTable / note-display column key for a default task title.
     * Avoid ":" — DataTables column selectors use the "name:name" syntax.
     */
    public static function namedDefaultTaskColumnKey($title) {
        $encoded = rawurlencode(trim((string) $title));
        return 'ndt_' . preg_replace('/[^A-Za-z0-9]/', '_', $encoded);
    }

    /**
     * Legacy titles that were hard-coded as 省エネ list/detail columns.
     * When older saved JSON omits show_on_project, keep them visible.
     */
    private function getLegacyShowOnProjectTitles() {
        return array(
            '計算確認' => true,
            '申請代行' => true,
        );
    }

    private function normalizeDefaultTaskDefinitions($tasks) {
        if (!is_array($tasks)) {
            return array();
        }
        $contactTitle = self::getDefaultContactTaskTitle();
        $legacyShowTitles = $this->getLegacyShowOnProjectTitles();
        $normalized = array();
        $seenTitles = array();
        foreach ($tasks as $t) {
            if (!is_array($t)) {
                continue;
            }
            $title = isset($t['title']) ? trim((string) $t['title']) : '';
            if ($title === '' || isset($seenTitles[$title])) {
                continue;
            }
            $seenTitles[$title] = true;
            $pricePct = isset($t['price_pct']) ? floatval($t['price_pct']) : 0;
            if ($pricePct < 0) {
                $pricePct = 0;
            }
            if ($pricePct > 100) {
                $pricePct = 100;
            }
            $isContact = ($title === $contactTitle);
            // Only contact task: default assignee + progress 100%. Others: no assignee, progress 0.
            $status = $isContact ? 'completed' : 'todo';
            $progress = $isContact ? 100 : 0;
            $drawingCount = isset($t['drawing_count']) ? intval($t['drawing_count']) : 1;
            if ($drawingCount < 0) {
                $drawingCount = 0;
            }
            if (array_key_exists('show_on_project', $t)) {
                $rawShow = $t['show_on_project'];
                // Accept 1/true/"1" only; "0"/0/false/null → off (do not use empty() — empty("0") is true)
                $showOnProject = ($rawShow === true || $rawShow === 1 || $rawShow === '1') ? 1 : 0;
            } else {
                $showOnProject = isset($legacyShowTitles[$title]) ? 1 : 0;
            }
            $normalized[] = array(
                'title' => $title,
                'price_pct' => round($pricePct, 2),
                'task_kind' => isset($t['task_kind']) ? trim((string) $t['task_kind']) : '',
                'assign_guis_receiver' => $isContact ? 1 : 0,
                'status' => $status,
                'progress' => $progress,
                'drawing_count' => $drawingCount,
                'show_on_project' => $showOnProject,
                'column_key' => self::namedDefaultTaskColumnKey($title),
            );
        }
        return $normalized;
    }

    /**
     * Default tasks marked show_on_project for a department (list/detail columns).
     *
     * @return array[] each: title, column_key, price_pct, ...
     */
    public function getProjectDisplayDefaultTasks($departmentId) {
        $defs = $this->resolveDefaultTaskDefinitions($departmentId);
        $out = array();
        foreach ($defs as $def) {
            if (empty($def['show_on_project'])) {
                continue;
            }
            $title = isset($def['title']) ? trim((string) $def['title']) : '';
            if ($title === '') {
                continue;
            }
            $out[] = $def;
        }
        return $out;
    }

    /**
     * Resolve default task definitions for a department (saved config or builtin).
     */
    public function resolveDefaultTaskDefinitions($departmentId) {
        $departmentId = intval($departmentId);
        if ($departmentId > 0) {
            $this->ensureDefaultTasksTable();
            $row = $this->fetchOne(sprintf(
                "SELECT tasks FROM %s WHERE department_id = %d LIMIT 1",
                $this->defaultTasksTable(),
                $departmentId
            ));
            if ($row && isset($row['tasks']) && $row['tasks'] !== '') {
                $decoded = json_decode($row['tasks'], true);
                $normalized = $this->normalizeDefaultTaskDefinitions($decoded);
                if (!empty($normalized)) {
                    return $normalized;
                }
            }
        }
        return $this->getBuiltinDefaultTaskDefinitions();
    }

    /**
     * 省エネ: customer of the building (建物情報の会社名) → default-task variant.
     * 'daito' = 大東建託 (department config as is, 4 tasks), 'token' = 東建コーポレーション
     * (no 申請代行, 計算確認 40%), '' = other customers (department config as is).
     * Note "大東建託" contains "東建", so 大東 is checked first.
     */
    public static function resolveCustomerDefaultTaskVariant($companyName) {
        $name = preg_replace('/[\s　]+/u', '', (string) $companyName);
        if ($name === '') {
            return '';
        }
        if (mb_strpos($name, '大東建託') !== false || mb_strpos($name, '大東') === 0) {
            return 'daito';
        }
        $name = preg_replace('/^(株式会社|\(株\)|（株）)/u', '', $name);
        if (mb_strpos($name, '東建コーポレーション') !== false || mb_strpos($name, '東建') === 0) {
            return 'token';
        }
        return '';
    }

    private function isEnergyDepartmentId($departmentId) {
        $departmentId = intval($departmentId);
        if ($departmentId <= 0) {
            return false;
        }
        $row = $this->fetchOne(sprintf(
            "SELECT name FROM %s WHERE id = %d LIMIT 1",
            $this->table,
            $departmentId
        ));
        $name = isset($row['name']) ? trim((string) $row['name']) : '';
        return $name !== '' && mb_strpos($name, '省エネ') !== false;
    }

    /**
     * Apply the per-customer rule to department default tasks (省エネ departments only).
     */
    private function applyCustomerDefaultTaskRule($defs, $departmentId, $companyName) {
        if (!$this->isEnergyDepartmentId($departmentId)) {
            return $defs;
        }
        if (self::resolveCustomerDefaultTaskVariant($companyName) !== 'token') {
            return $defs;
        }
        $out = array();
        foreach ($defs as $def) {
            $title = isset($def['title']) ? trim((string) $def['title']) : '';
            if ($title === '申請代行') {
                continue;
            }
            if ($title === '計算確認') {
                $def['price_pct'] = 40;
            }
            $out[] = $def;
        }
        return $out;
    }

    /**
     * Building (親案件) company name of a child project.
     */
    public function getProjectCompanyName($projectId) {
        $projectId = intval($projectId);
        if ($projectId <= 0) {
            return '';
        }
        $row = $this->fetchOne(sprintf(
            "SELECT pp.company_name FROM %sprojects p "
            . "LEFT JOIN %sparent_projects pp ON pp.id = p.parent_project_id "
            . "WHERE p.id = %d LIMIT 1",
            DB_PREFIX,
            DB_PREFIX,
            $projectId
        ));
        return ($row && isset($row['company_name'])) ? (string) $row['company_name'] : '';
    }

    /**
     * Default tasks for a department, switched by the building's company name (省エネ: 大東 4 / 東建 3).
     */
    public function resolveDefaultTaskDefinitionsForCustomer($departmentId, $companyName) {
        $defs = $this->resolveDefaultTaskDefinitions($departmentId);
        return $this->applyCustomerDefaultTaskRule($defs, $departmentId, $companyName);
    }

    /**
     * 作業比重 of a project's default tasks: the 比率(%) set in 既定タスク (customer rule applied).
     * 'titles' = default titles linked to drawings (they keep that fixed %, never a weight),
     * 'percents' = title => 比率(%).
     */
    private static $taskDefaultPctColumnReady = false;

    /**
     * tasks.default_price_pct = 比率(%) of a default task as it was when the task was created.
     * Changing 既定タスク later only affects tasks created afterwards.
     */
    public function ensureTaskDefaultPctColumn() {
        if (self::$taskDefaultPctColumnReady) {
            return true;
        }
        try {
            $col = $this->fetchOne(sprintf(
                "SHOW COLUMNS FROM %stasks LIKE 'default_price_pct'",
                DB_PREFIX
            ));
            if (!$col) {
                $this->query(sprintf(
                    "ALTER TABLE %stasks ADD COLUMN `default_price_pct` DECIMAL(6,2) NULL DEFAULT NULL",
                    DB_PREFIX
                ));
            }
            // 1 = 比率(%) edited by hand on the project (the 省エネ 計算確認 20%/40% rule no longer overrides it)
            $col = $this->fetchOne(sprintf(
                "SHOW COLUMNS FROM %stasks LIKE 'price_pct_custom'",
                DB_PREFIX
            ));
            if (!$col) {
                $this->query(sprintf(
                    "ALTER TABLE %stasks ADD COLUMN `price_pct_custom` TINYINT(1) NOT NULL DEFAULT 0",
                    DB_PREFIX
                ));
            }
            self::$taskDefaultPctColumnReady = true;
        } catch (Exception $e) {
            error_log('ensureTaskDefaultPctColumn failed: ' . $e->getMessage());
            return false;
        }
        return true;
    }

    /**
     * Save the current 既定タスク 比率(%) on default tasks of the project that have none yet
     * (new tasks, and old tasks the first time they are read after this feature).
     */
    public function freezeProjectDefaultTaskPcts($projectId, $departmentId) {
        $projectId = intval($projectId);
        if ($projectId <= 0 || !$this->ensureTaskDefaultPctColumn()) {
            return;
        }
        $rows = $this->fetchAll(sprintf(
            "SELECT id, title FROM %stasks WHERE project_id = %d AND default_price_pct IS NULL",
            DB_PREFIX,
            $projectId
        ));
        if (empty($rows)) {
            return;
        }
        $pcts = $this->getCurrentDefaultTaskPercents($departmentId, $this->getProjectCompanyName($projectId));
        foreach ($rows as $row) {
            $title = trim((string) $row['title']);
            if (isset($pcts[$title])) {
                $this->query(sprintf(
                    "UPDATE %stasks SET default_price_pct = %s WHERE id = %d",
                    DB_PREFIX,
                    floatval($pcts[$title]),
                    intval($row['id'])
                ));
            }
        }
    }

    /**
     * title => 比率(%) from the current 既定タスク config (customer rule applied),
     * plus 申請代行 (省エネ) even when the customer rule hides it from the defaults.
     */
    private function getCurrentDefaultTaskPercents($departmentId, $companyName) {
        $pcts = array();
        foreach ($this->resolveDefaultTaskDefinitionsForCustomer($departmentId, $companyName) as $def) {
            $title = isset($def['title']) ? trim((string) $def['title']) : '';
            if ($title !== '' && isset($def['price_pct']) && is_numeric($def['price_pct'])) {
                $pcts[$title] = floatval($def['price_pct']);
            }
        }
        $rule = $this->getEnergyApplicationTaskRule($departmentId);
        if ($rule !== null && !isset($pcts[$rule['application_title']])) {
            $pcts[$rule['application_title']] = $rule['application_pct'];
        }
        return $pcts;
    }

    public function getProjectDefaultTaskShares($projectId, $departmentId) {
        $projectId = intval($projectId);
        $departmentId = intval($departmentId);
        $this->freezeProjectDefaultTaskPcts($projectId, $departmentId);
        $defs = $this->resolveDefaultTaskDefinitionsForCustomer(
            $departmentId,
            $this->getProjectCompanyName($projectId)
        );
        $titles = array();
        $percents = array();
        foreach ($defs as $def) {
            $title = isset($def['title']) ? trim((string) $def['title']) : '';
            if ($title === '') {
                continue;
            }
            if (!isset($def['drawing_count']) || intval($def['drawing_count']) > 0) {
                $titles[$title] = true;
            }
            if (isset($def['price_pct']) && is_numeric($def['price_pct'])) {
                $percents[$title] = floatval($def['price_pct']);
            }
        }

        // Tasks keep the 比率(%) they were created with (later 既定タスク edits don't touch them)
        $stored = array();
        $customTitles = array();
        if ($projectId > 0 && $this->ensureTaskDefaultPctColumn()) {
            foreach ($this->fetchAll(sprintf(
                "SELECT TRIM(title) AS title, MIN(default_price_pct) AS pct, MAX(price_pct_custom) AS custom FROM %stasks "
                . "WHERE project_id = %d AND default_price_pct IS NOT NULL GROUP BY TRIM(title)",
                DB_PREFIX,
                $projectId
            )) as $row) {
                $stored[$row['title']] = floatval($row['pct']);
                if (intval($row['custom']) === 1) {
                    $customTitles[$row['title']] = true;
                }
            }
            foreach ($stored as $title => $pct) {
                if (isset($percents[$title])) {
                    $percents[$title] = $pct;
                }
            }
        }

        $rule = $this->getEnergyApplicationTaskRule($departmentId);
        if ($rule !== null && $projectId > 0) {
            $row = $this->fetchOne(sprintf(
                "SELECT COUNT(*) AS cnt FROM %stasks WHERE project_id = %d AND TRIM(title) = '%s'",
                DB_PREFIX,
                $projectId,
                $this->quote($rule['application_title'])
            ));
            $hasApplication = $row && intval($row['cnt']) > 0;
            if ($hasApplication) {
                // 東建 has no 申請代行 by default; once added it keeps its 比率(%) as in 大東
                $titles[$rule['application_title']] = true;
                $percents[$rule['application_title']] = isset($stored[$rule['application_title']])
                    ? $stored[$rule['application_title']]
                    : $rule['application_pct'];
            }
            if (isset($titles[$rule['check_title']]) && !isset($customTitles[$rule['check_title']])) {
                $percents[$rule['check_title']] = $hasApplication
                    ? $rule['check_pct_with_application']
                    : $rule['check_pct_without_application'];
            }
        }
        return array('titles' => $titles, 'percents' => $percents, 'custom' => array_keys($customTitles));
    }

    /**
     * 省エネ: 計算確認 is 40% when the project has no 申請代行 task, 20% when it has one.
     * Null for other departments.
     */
    public function getEnergyApplicationTaskRule($departmentId) {
        $departmentId = intval($departmentId);
        if (!$this->isEnergyDepartmentId($departmentId)) {
            return null;
        }
        $applicationPct = 20;
        foreach ($this->resolveDefaultTaskDefinitions($departmentId) as $def) {
            $title = isset($def['title']) ? trim((string) $def['title']) : '';
            if ($title === '申請代行' && isset($def['price_pct']) && is_numeric($def['price_pct'])) {
                $applicationPct = floatval($def['price_pct']);
            }
        }
        return array(
            'application_title' => '申請代行',
            'application_pct' => $applicationPct,
            'check_title' => '計算確認',
            'check_pct_with_application' => 20,
            'check_pct_without_application' => 40,
        );
    }

    /**
     * List all department default-task configs (admin UI).
     * With project_id: the tasks for that project (department + building company name).
     */
    function getDefaultTasks($params = null) {
        $this->ensureDefaultTasksTable();
        $departmentId = 0;
        if (is_array($params) && isset($params['department_id'])) {
            $departmentId = intval($params['department_id']);
        } elseif (isset($_GET['department_id'])) {
            $departmentId = intval($_GET['department_id']);
        } elseif (isset($_POST['department_id'])) {
            $departmentId = intval($_POST['department_id']);
        }
        $projectId = 0;
        if (is_array($params) && isset($params['project_id'])) {
            $projectId = intval($params['project_id']);
        } elseif (isset($_GET['project_id'])) {
            $projectId = intval($_GET['project_id']);
        } elseif (isset($_POST['project_id'])) {
            $projectId = intval($_POST['project_id']);
        }
        if ($departmentId > 0 && $projectId > 0) {
            $companyName = $this->getProjectCompanyName($projectId);
            $projectShares = $this->getProjectDefaultTaskShares($projectId, $departmentId);
            return array(
                'department_id' => $departmentId,
                'project_id' => $projectId,
                'customer_variant' => $this->isEnergyDepartmentId($departmentId)
                    ? self::resolveCustomerDefaultTaskVariant($companyName)
                    : '',
                'tasks' => $this->resolveDefaultTaskDefinitionsForCustomer($departmentId, $companyName),
                // 比率(%) for this project now (申請代行 present or not), title => %
                'project_percents' => $projectShares['percents'],
                'project_custom_titles' => $projectShares['custom'],
                'energy_application_rule' => $this->getEnergyApplicationTaskRule($departmentId),
                'is_builtin' => !$this->hasSavedDefaultTasks($departmentId) ? 1 : 0,
            );
        }
        if ($departmentId > 0) {
            return array(
                'department_id' => $departmentId,
                'tasks' => $this->resolveDefaultTaskDefinitions($departmentId),
                'is_builtin' => !$this->hasSavedDefaultTasks($departmentId) ? 1 : 0,
            );
        }

        $rows = $this->fetchAll(
            "SELECT d.id AS department_id, d.name AS department_name, t.id, t.tasks, t.updated_at "
            . "FROM " . $this->table . " d "
            . "LEFT JOIN " . $this->defaultTasksTable() . " t ON t.department_id = d.id "
            . "WHERE d.is_active = 1 "
            . "ORDER BY d.name ASC"
        );
        $result = array();
        foreach ($rows as $row) {
            $deptId = intval($row['department_id']);
            $hasSaved = !empty($row['id']);
            $tasks = $hasSaved
                ? $this->normalizeDefaultTaskDefinitions(json_decode($row['tasks'], true))
                : $this->getBuiltinDefaultTaskDefinitions();
            if ($hasSaved && empty($tasks)) {
                $tasks = $this->getBuiltinDefaultTaskDefinitions();
                $hasSaved = false;
            }
            $result[] = array(
                'id' => $hasSaved ? intval($row['id']) : null,
                'department_id' => $deptId,
                'department_name' => isset($row['department_name']) ? $row['department_name'] : '',
                'tasks' => $tasks,
                'task_count' => count($tasks),
                'is_builtin' => !$hasSaved,
                'updated_at' => $hasSaved ? ($row['updated_at'] ?? null) : null,
            );
        }
        return $result;
    }

    private function hasSavedDefaultTasks($departmentId) {
        $departmentId = intval($departmentId);
        if ($departmentId <= 0) {
            return false;
        }
        $this->ensureDefaultTasksTable();
        $row = $this->fetchOne(sprintf(
            "SELECT id FROM %s WHERE department_id = %d LIMIT 1",
            $this->defaultTasksTable(),
            $departmentId
        ));
        return $row && !empty($row['id']);
    }

    function saveDefaultTasks() {
        $json = file_get_contents('php://input');
        $data = json_decode($json, true);
        if (!is_array($data) && !empty($_POST)) {
            $data = $_POST;
            if (isset($data['tasks']) && is_string($data['tasks'])) {
                $decodedTasks = json_decode($data['tasks'], true);
                if (is_array($decodedTasks)) {
                    $data['tasks'] = $decodedTasks;
                }
            }
        }
        if (!is_array($data)) {
            return array('success' => false, 'message' => 'Invalid JSON');
        }
        $departmentId = isset($data['department_id']) ? intval($data['department_id']) : 0;
        if ($departmentId <= 0) {
            return array('success' => false, 'message' => '部署を選択してください');
        }
        $tasks = $this->normalizeDefaultTaskDefinitions(isset($data['tasks']) ? $data['tasks'] : array());
        if (empty($tasks)) {
            return array('success' => false, 'message' => 'タスクを1件以上設定してください');
        }
        $sumPct = 0;
        foreach ($tasks as $t) {
            $sumPct += floatval($t['price_pct']);
        }
        if ($sumPct > 100.0001) {
            return array('success' => false, 'message' => '比率の合計は100%以下にしてください');
        }

        $this->ensureDefaultTasksTable();
        $table = $this->defaultTasksTable();
        $now = date('Y-m-d H:i:s');
        // Keep show_on_project as int 0/1 in stored JSON
        $payload = json_encode($tasks, JSON_UNESCAPED_UNICODE);
        if ($payload === false) {
            return array('success' => false, 'message' => 'JSONエンコードに失敗しました');
        }
        $existing = $this->fetchOne(sprintf(
            "SELECT id FROM %s WHERE department_id = %d LIMIT 1",
            $table,
            $departmentId
        ));
        try {
            if ($existing && !empty($existing['id'])) {
                $ok = $this->query_update(
                    array(
                        'tasks' => $payload,
                        'updated_at' => $now,
                    ),
                    array('id' => intval($existing['id'])),
                    $table
                );
                if ($ok === false) {
                    return array('success' => false, 'message' => '更新に失敗しました。');
                }
                return array(
                    'success' => true,
                    'id' => intval($existing['id']),
                    'tasks' => $tasks,
                );
            }
            $insertId = $this->query_insert(
                array(
                    'department_id' => $departmentId,
                    'tasks' => $payload,
                    'created_at' => $now,
                    'updated_at' => $now,
                ),
                $table
            );
            if (!$insertId) {
                return array('success' => false, 'message' => '登録に失敗しました。');
            }
            return array(
                'success' => true,
                'id' => $insertId,
                'tasks' => $tasks,
            );
        } catch (Exception $e) {
            return array('success' => false, 'message' => '保存に失敗しました。', 'error' => $e->getMessage());
        }
    }

    function removeDefaultTasks() {
        $json = file_get_contents('php://input');
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return array('success' => false, 'message' => 'Invalid JSON');
        }
        $departmentId = isset($data['department_id']) ? intval($data['department_id']) : 0;
        $id = isset($data['id']) ? intval($data['id']) : 0;
        $this->ensureDefaultTasksTable();
        try {
            if ($id > 0) {
                $this->query_delete(array('id' => $id), $this->defaultTasksTable());
            } elseif ($departmentId > 0) {
                $this->query_delete(array('department_id' => $departmentId), $this->defaultTasksTable());
            } else {
                return array('success' => false, 'message' => '対象が指定されていません');
            }
        } catch (Exception $e) {
            return array('success' => false, 'message' => '削除に失敗しました。', 'error' => $e->getMessage());
        }
        return array('success' => true);
    }

    // --- Project list column defaults (per department) ---

    private function projectListColumnDefaultsTable() {
        return 'department_project_list_columns';
    }

    private function ensureProjectListColumnDefaultsTable() {
        static $ensured = false;
        if ($ensured) {
            return;
        }
        $ensured = true;
        $table = $this->projectListColumnDefaultsTable();
        try {
            $row = $this->fetchOne(
                "SELECT COUNT(*) AS cnt FROM INFORMATION_SCHEMA.TABLES "
                . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $this->quote($table) . "'"
            );
            if (!empty($row['cnt'])) {
                return;
            }
            $this->query(
                "CREATE TABLE IF NOT EXISTS `{$table}` ("
                . "`id` INT NOT NULL AUTO_INCREMENT,"
                . "`department_id` INT NOT NULL,"
                . "`config` MEDIUMTEXT NOT NULL COMMENT 'JSON: visibility/order/widths',"
                . "`updated_by` VARCHAR(50) NULL DEFAULT NULL,"
                . "`updated_at` DATETIME NULL DEFAULT NULL,"
                . "`created_at` DATETIME NULL DEFAULT NULL,"
                . "PRIMARY KEY (`id`),"
                . "UNIQUE KEY `uk_dept_project_list_columns` (`department_id`)"
                . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
        } catch (Exception $e) {
            error_log('ensureProjectListColumnDefaultsTable failed: ' . $e->getMessage());
        }
    }

    private function normalizeProjectListColumnConfig($raw) {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : array();
        }
        if (!is_array($raw)) {
            return null;
        }
        $visibility = array();
        if (isset($raw['visibility']) && is_array($raw['visibility'])) {
            foreach ($raw['visibility'] as $key => $val) {
                $k = trim((string) $key);
                if ($k === '') {
                    continue;
                }
                $visibility[$k] = !empty($val) ? 1 : 0;
            }
        }
        $order = array();
        if (isset($raw['order']) && is_array($raw['order'])) {
            foreach ($raw['order'] as $key) {
                $k = trim((string) $key);
                if ($k === '' || in_array($k, $order, true)) {
                    continue;
                }
                $order[] = $k;
            }
        }
        $widths = array();
        if (isset($raw['widths']) && is_array($raw['widths'])) {
            foreach ($raw['widths'] as $key => $val) {
                $k = trim((string) $key);
                $w = intval($val);
                if ($k === '' || $w < 40) {
                    continue;
                }
                if ($w > 800) {
                    $w = 800;
                }
                $widths[$k] = $w;
            }
        }
        if (!$visibility && !$order && !$widths) {
            return null;
        }
        return array(
            'visibility' => $visibility,
            'order' => $order,
            'widths' => $widths,
        );
    }

    function getProjectListColumnDefaults() {
        $departmentId = 0;
        if (isset($_GET['department_id'])) {
            $departmentId = intval($_GET['department_id']);
        } elseif (isset($_POST['department_id'])) {
            $departmentId = intval($_POST['department_id']);
        }
        if ($departmentId <= 0) {
            return array('success' => false, 'message' => 'department_id required', 'config' => null);
        }
        $this->ensureProjectListColumnDefaultsTable();
        $row = $this->fetchOne(sprintf(
            "SELECT id, config, updated_at, updated_by FROM %s WHERE department_id = %d LIMIT 1",
            $this->projectListColumnDefaultsTable(),
            $departmentId
        ));
        if (!$row || empty($row['config'])) {
            return array(
                'success' => true,
                'department_id' => $departmentId,
                'config' => null,
                'is_set' => false,
            );
        }
        $config = $this->normalizeProjectListColumnConfig($row['config']);
        return array(
            'success' => true,
            'department_id' => $departmentId,
            'id' => intval($row['id']),
            'config' => $config,
            'is_set' => $config !== null,
            'updated_at' => isset($row['updated_at']) ? $row['updated_at'] : null,
            'updated_by' => isset($row['updated_by']) ? $row['updated_by'] : null,
        );
    }

    function saveProjectListColumnDefaults() {
        if (!isset($_SESSION['authority']) || $_SESSION['authority'] !== 'administrator') {
            return array('success' => false, 'message' => '権限がありません', 'http_status' => 403);
        }
        $json = file_get_contents('php://input');
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return array('success' => false, 'message' => 'Invalid JSON');
        }
        $departmentId = isset($data['department_id']) ? intval($data['department_id']) : 0;
        if ($departmentId <= 0) {
            return array('success' => false, 'message' => '部署を選択してください');
        }
        $config = $this->normalizeProjectListColumnConfig(isset($data['config']) ? $data['config'] : $data);
        if ($config === null) {
            return array('success' => false, 'message' => '列設定が空です');
        }
        $this->ensureProjectListColumnDefaultsTable();
        $table = $this->projectListColumnDefaultsTable();
        $now = date('Y-m-d H:i:s');
        $userid = isset($_SESSION['userid']) ? (string) $_SESSION['userid'] : '';
        $payload = json_encode($config, JSON_UNESCAPED_UNICODE);
        $existing = $this->fetchOne(sprintf(
            "SELECT id FROM %s WHERE department_id = %d LIMIT 1",
            $table,
            $departmentId
        ));
        try {
            if ($existing && !empty($existing['id'])) {
                $ok = $this->query_update(
                    array(
                        'config' => $payload,
                        'updated_at' => $now,
                        'updated_by' => $userid,
                    ),
                    array('id' => intval($existing['id'])),
                    $table
                );
                if ($ok === false) {
                    return array('success' => false, 'message' => '更新に失敗しました。');
                }
                return array('success' => true, 'id' => intval($existing['id']));
            }
            $insertId = $this->query_insert(
                array(
                    'department_id' => $departmentId,
                    'config' => $payload,
                    'created_at' => $now,
                    'updated_at' => $now,
                    'updated_by' => $userid,
                ),
                $table
            );
            if (!$insertId) {
                return array('success' => false, 'message' => '登録に失敗しました。');
            }
            return array('success' => true, 'id' => $insertId);
        } catch (Exception $e) {
            return array('success' => false, 'message' => '保存に失敗しました。', 'error' => $e->getMessage());
        }
    }

    // --- Project list presets (per department, shared by its members) ---
    // A preset is a named snapshot of the 案件一覧 table: columns (visibility / order / widths),
    // filters and sort — the same JSON as 列設定をエクスポート. Every member can use and create
    // presets; only the creator or an administrator can overwrite or delete one.
    // visibility: 'public' (公開: every member of the department) or 'private' (非公開: only its creator).

    const PROJECT_LIST_PRESET_NAME_MAX = 50;
    const PROJECT_LIST_PRESET_CONFIG_MAX_BYTES = 200000;
    const PROJECT_LIST_PRESET_PUBLIC = 'public';
    const PROJECT_LIST_PRESET_PRIVATE = 'private';

    private function projectListPresetsTable() {
        return 'department_project_list_presets';
    }

    private function ensureProjectListPresetsTable() {
        static $ensured = false;
        if ($ensured) {
            return;
        }
        $ensured = true;
        $table = $this->projectListPresetsTable();
        try {
            $row = $this->fetchOne(
                "SELECT COUNT(*) AS cnt FROM INFORMATION_SCHEMA.TABLES "
                . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $this->quote($table) . "'"
            );
            if (!empty($row['cnt'])) {
                // tables created before 公開/非公開 existed: add the column (existing presets stay public)
                $col = $this->fetchOne(
                    "SELECT COUNT(*) AS cnt FROM INFORMATION_SCHEMA.COLUMNS "
                    . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $this->quote($table) . "' AND COLUMN_NAME = 'visibility'"
                );
                if (empty($col['cnt'])) {
                    $this->query(
                        "ALTER TABLE `{$table}` ADD COLUMN `visibility` VARCHAR(10) NOT NULL DEFAULT 'public' "
                        . "COMMENT 'public: 部署内公開 / private: 作成者のみ' AFTER `config`"
                    );
                }
                return;
            }
            $this->query(
                "CREATE TABLE IF NOT EXISTS `{$table}` ("
                . "`id` INT NOT NULL AUTO_INCREMENT,"
                . "`department_id` INT NOT NULL,"
                . "`name` VARCHAR(100) NOT NULL,"
                . "`config` MEDIUMTEXT NOT NULL COMMENT 'JSON: visibility/order/widths/filters',"
                . "`visibility` VARCHAR(10) NOT NULL DEFAULT 'public' COMMENT 'public: 部署内公開 / private: 作成者のみ',"
                . "`created_by` VARCHAR(50) NULL DEFAULT NULL COMMENT 'userid',"
                . "`updated_by` VARCHAR(50) NULL DEFAULT NULL COMMENT 'userid',"
                . "`created_at` DATETIME NULL DEFAULT NULL,"
                . "`updated_at` DATETIME NULL DEFAULT NULL,"
                . "PRIMARY KEY (`id`),"
                . "KEY `idx_dept_project_list_presets` (`department_id`)"
                . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='案件一覧 表示プリセット（部署共有）'"
            );
        } catch (Exception $e) {
            error_log('ensureProjectListPresetsTable failed: ' . $e->getMessage());
        }
    }

    private function currentUseridForPresets() {
        return isset($_SESSION['userid']) ? (string) $_SESSION['userid'] : '';
    }

    private function isAdministratorForPresets() {
        return isset($_SESSION['authority']) && $_SESSION['authority'] === 'administrator';
    }

    private function canManageProjectListPreset($row) {
        if ($this->isAdministratorForPresets()) {
            return true;
        }
        $uid = $this->currentUseridForPresets();
        return $uid !== '' && isset($row['created_by']) && (string) $row['created_by'] === $uid;
    }

    /** 'private' stays private; anything else (missing, unknown) is public. */
    private function normalizeProjectListPresetVisibility($value) {
        return $value === self::PROJECT_LIST_PRESET_PRIVATE ? self::PROJECT_LIST_PRESET_PRIVATE : self::PROJECT_LIST_PRESET_PUBLIC;
    }

    /** SQL condition: presets the current user may see — public ones, and their own private ones. */
    private function projectListPresetVisibleSql() {
        return sprintf(
            "(visibility <> '%s' OR created_by = '%s')",
            self::PROJECT_LIST_PRESET_PRIVATE,
            $this->quote($this->currentUseridForPresets())
        );
    }

    /** Preset name: trimmed, single-line, at most PROJECT_LIST_PRESET_NAME_MAX characters. */
    private function normalizeProjectListPresetName($name) {
        $name = trim(preg_replace('/\s+/u', ' ', (string) $name));
        if (function_exists('mb_substr')) {
            $name = mb_substr($name, 0, self::PROJECT_LIST_PRESET_NAME_MAX, 'UTF-8');
        }
        return $name;
    }

    /**
     * Stored config: the client snapshot (visibility / order / widths / filters), kept as JSON.
     * The client validates it again (column keys, filter values) when a preset is applied.
     */
    private function normalizeProjectListPresetConfig($raw) {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : null;
        }
        if (!is_array($raw)) {
            return null;
        }
        $out = array();
        foreach (array('visibility', 'widths', 'filters') as $key) {
            if (isset($raw[$key]) && is_array($raw[$key])) {
                $out[$key] = $raw[$key];
            }
        }
        if (isset($raw['order']) && is_array($raw['order'])) {
            $out['order'] = array_values(array_filter(array_map('strval', $raw['order']), 'strlen'));
        }
        if (!$out) {
            return null;
        }
        return $out;
    }

    private function formatProjectListPresetRow($row, $withConfig = true) {
        $item = array(
            'id' => intval($row['id']),
            'department_id' => intval($row['department_id']),
            'name' => (string) $row['name'],
            'visibility' => $this->normalizeProjectListPresetVisibility(isset($row['visibility']) ? $row['visibility'] : ''),
            'created_by' => isset($row['created_by']) ? (string) $row['created_by'] : '',
            'created_by_name' => isset($row['created_by_name']) ? (string) $row['created_by_name'] : '',
            'updated_at' => isset($row['updated_at']) ? $row['updated_at'] : null,
            'can_manage' => $this->canManageProjectListPreset($row),
        );
        if ($withConfig) {
            $item['config'] = $this->normalizeProjectListPresetConfig(isset($row['config']) ? $row['config'] : null);
        }
        return $item;
    }

    /** GET department_id → the department's presets the user may see (name order), each with its config. */
    function listProjectListPresets() {
        $departmentId = isset($_GET['department_id']) ? intval($_GET['department_id'])
            : (isset($_POST['department_id']) ? intval($_POST['department_id']) : 0);
        if ($departmentId <= 0) {
            return array('success' => false, 'message' => 'department_id required', 'presets' => array());
        }
        $this->ensureProjectListPresetsTable();
        $rows = (array) $this->fetchAll(sprintf(
            "SELECT id, department_id, name, config, visibility, created_by, updated_at
             FROM %s
             WHERE department_id = %d AND %s
             ORDER BY name ASC, id ASC",
            $this->projectListPresetsTable(),
            $departmentId,
            $this->projectListPresetVisibleSql()
        ));
        // creator names in a separate query: no JOIN, so the user table's collation does not matter
        $names = array();
        $userids = array();
        foreach ($rows as $row) {
            if (!empty($row['created_by'])) {
                $userids["'" . $this->quote((string) $row['created_by']) . "'"] = true;
            }
        }
        if ($userids) {
            $users = (array) $this->fetchAll(
                "SELECT userid, realname FROM " . DB_PREFIX . "user WHERE userid IN (" . implode(',', array_keys($userids)) . ")"
            );
            foreach ($users as $u) {
                $names[(string) $u['userid']] = (string) $u['realname'];
            }
        }
        $presets = array();
        foreach ($rows as $row) {
            $uid = isset($row['created_by']) ? (string) $row['created_by'] : '';
            $row['created_by_name'] = isset($names[$uid]) ? $names[$uid] : '';
            $presets[] = $this->formatProjectListPresetRow($row);
        }
        return array(
            'success' => true,
            'department_id' => $departmentId,
            'presets' => $presets,
            'is_admin' => $this->isAdministratorForPresets(),
        );
    }

    /**
     * POST JSON { department_id, name, config, visibility?, id? }. Without id: new preset (any member).
     * With id: overwrite name / config / visibility (creator or administrator only).
     * visibility: 'public' | 'private'; omitted on an update keeps the stored one, on a new preset means private (非公開).
     */
    function saveProjectListPreset() {
        $uid = $this->currentUseridForPresets();
        if ($uid === '') {
            return array('success' => false, 'message' => 'ログインしてください', 'http_status' => 401);
        }
        $data = json_decode(file_get_contents('php://input'), true);
        if (!is_array($data)) {
            return array('success' => false, 'message' => 'Invalid JSON');
        }
        $departmentId = isset($data['department_id']) ? intval($data['department_id']) : 0;
        $id = isset($data['id']) ? intval($data['id']) : 0;
        $name = $this->normalizeProjectListPresetName(isset($data['name']) ? $data['name'] : '');
        $hasVisibility = isset($data['visibility']) && is_string($data['visibility']);
        $visibility = $this->normalizeProjectListPresetVisibility($hasVisibility ? $data['visibility'] : '');
        if ($departmentId <= 0) {
            return array('success' => false, 'message' => '部署を選択してください');
        }
        if ($name === '') {
            return array('success' => false, 'message' => 'プリセット名を入力してください');
        }
        $config = $this->normalizeProjectListPresetConfig(isset($data['config']) ? $data['config'] : null);
        if ($config === null) {
            return array('success' => false, 'message' => '保存する設定がありません');
        }
        $payload = json_encode($config, JSON_UNESCAPED_UNICODE);
        if ($payload === false || strlen($payload) > self::PROJECT_LIST_PRESET_CONFIG_MAX_BYTES) {
            return array('success' => false, 'message' => '設定が大きすぎます');
        }
        $this->ensureProjectListPresetsTable();
        $table = $this->projectListPresetsTable();
        $now = date('Y-m-d H:i:s');

        $row = null;
        if ($id > 0) {
            $row = $this->fetchOne(sprintf(
                "SELECT id, department_id, visibility, created_by FROM %s WHERE id = %d AND %s LIMIT 1",
                $table,
                $id,
                $this->projectListPresetVisibleSql()
            ));
            if (!$row || intval($row['department_id']) !== $departmentId) {
                return array('success' => false, 'message' => 'プリセットが見つかりません');
            }
            if (!$this->canManageProjectListPreset($row)) {
                return array('success' => false, 'message' => '作成者または管理者のみ変更できます', 'http_status' => 403);
            }
        }
        // visibility after this save, and whose list a 非公開 preset sits in
        $finalVisibility = $hasVisibility ? $visibility
            : ($row ? $this->normalizeProjectListPresetVisibility(isset($row['visibility']) ? $row['visibility'] : '') : self::PROJECT_LIST_PRESET_PRIVATE);
        $owner = ($row && isset($row['created_by']) && $row['created_by'] !== '') ? (string) $row['created_by'] : $uid;

        // No member may see two presets with the same name. A member sees the 公開 presets and their own
        // 非公開 ones, so: a 公開 preset's name is unique in the whole department; a 非公開 preset's name is
        // unique among the 公開 presets and its owner's presets.
        $dupScope = $finalVisibility === self::PROJECT_LIST_PRESET_PUBLIC ? '1 = 1' : sprintf(
            "(visibility <> '%s' OR created_by = '%s')",
            self::PROJECT_LIST_PRESET_PRIVATE,
            $this->quote($owner)
        );
        $dup = $this->fetchOne(sprintf(
            "SELECT id, visibility, created_by FROM %s WHERE department_id = %d AND name = '%s' AND id <> %d AND %s LIMIT 1",
            $table,
            $departmentId,
            $this->quote($name),
            $id,
            $dupScope
        ));
        if ($dup) {
            $hiddenFromUser = $this->normalizeProjectListPresetVisibility(isset($dup['visibility']) ? $dup['visibility'] : '') === self::PROJECT_LIST_PRESET_PRIVATE
                && (string) $dup['created_by'] !== $uid;
            return array(
                'success' => false,
                'message' => $hiddenFromUser
                    ? '同じ名前のプリセットがあります（他のメンバーの非公開プリセット）。別の名前にしてください'
                    : '同じ名前のプリセットがあります',
            );
        }

        if ($id > 0) {
            $this->query(sprintf(
                "UPDATE %s SET name = '%s', config = '%s'%s, updated_by = '%s', updated_at = '%s' WHERE id = %d",
                $table,
                $this->quote($name),
                $this->quote($payload),
                $hasVisibility ? ", visibility = '" . $this->quote($visibility) . "'" : '',
                $this->quote($uid),
                $now,
                $id
            ));
            return array('success' => true, 'id' => $id);
        }

        $this->query(sprintf(
            "INSERT INTO %s (department_id, name, config, visibility, created_by, updated_by, created_at, updated_at)
             VALUES (%d, '%s', '%s', '%s', '%s', '%s', '%s', '%s')",
            $table,
            $departmentId,
            $this->quote($name),
            $this->quote($payload),
            $this->quote($finalVisibility),
            $this->quote($uid),
            $this->quote($uid),
            $now,
            $now
        ));
        $row = $this->fetchOne(sprintf(
            "SELECT id FROM %s WHERE department_id = %d AND name = '%s' AND created_by = '%s' ORDER BY id DESC LIMIT 1",
            $table,
            $departmentId,
            $this->quote($name),
            $this->quote($uid)
        ));
        if (!$row) {
            return array('success' => false, 'message' => '登録に失敗しました。');
        }
        return array('success' => true, 'id' => intval($row['id']));
    }

    /** POST JSON { id } — creator or administrator only. */
    function deleteProjectListPreset() {
        if ($this->currentUseridForPresets() === '') {
            return array('success' => false, 'message' => 'ログインしてください', 'http_status' => 401);
        }
        $data = json_decode(file_get_contents('php://input'), true);
        $id = is_array($data) && isset($data['id']) ? intval($data['id']) : 0;
        if ($id <= 0) {
            return array('success' => false, 'message' => 'id required');
        }
        $this->ensureProjectListPresetsTable();
        $table = $this->projectListPresetsTable();
        $row = $this->fetchOne(sprintf(
            "SELECT id, created_by FROM %s WHERE id = %d AND %s LIMIT 1",
            $table,
            $id,
            $this->projectListPresetVisibleSql()
        ));
        if (!$row) {
            return array('success' => false, 'message' => 'プリセットが見つかりません');
        }
        if (!$this->canManageProjectListPreset($row)) {
            return array('success' => false, 'message' => '作成者または管理者のみ削除できます', 'http_status' => 403);
        }
        $this->query(sprintf("DELETE FROM %s WHERE id = %d", $table, $id));
        return array('success' => true, 'id' => $id);
    }

    function removeProjectListColumnDefaults() {
        if (!isset($_SESSION['authority']) || $_SESSION['authority'] !== 'administrator') {
            return array('success' => false, 'message' => '権限がありません', 'http_status' => 403);
        }
        $json = file_get_contents('php://input');
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return array('success' => false, 'message' => 'Invalid JSON');
        }
        $departmentId = isset($data['department_id']) ? intval($data['department_id']) : 0;
        if ($departmentId <= 0) {
            return array('success' => false, 'message' => '部署を選択してください');
        }
        $this->ensureProjectListColumnDefaultsTable();
        try {
            $this->query_delete(
                array('department_id' => $departmentId),
                $this->projectListColumnDefaultsTable()
            );
        } catch (Exception $e) {
            return array('success' => false, 'message' => '削除に失敗しました。', 'error' => $e->getMessage());
        }
        return array('success' => true);
    }
} 