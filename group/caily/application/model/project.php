<?php

class Project extends ApplicationModel {
    function __construct() {
        $this->table = DB_PREFIX . 'projects';
        // Add integer fields that should not be quoted
        $this->donotquote = array_merge($this->donotquote, array(
            'parent_folder_id', 'folder_id', 'project_id', 'file_size', 'amount',
            'invoice_amount', 'payment_amount', 'version', 'payment_version',
            'estimate_application_amount', 'estimate_design_amount',
            'invoice_application_amount', 'invoice_design_amount',
        ));
        $this->schema = array(
            'id' => array('except' => array('search')),
            'parent_project_id' => array(),
            'project_number' => array(),
            'name' => array(),
            'description' => array(),
            'priority' => array(), //low, medium, high, urgent
            'status' => array(), //draft, open, confirming, quotation, contract, waiting_documents, in_progress, calculation_completed, application_in_progress, waiting_invoice, completed, paused, cancelled, deleted
            'previous_status' => array(), //stores the previous status before being cancelled
            'start_date' => array(), //timestamp
            'end_date' => array(), //timestamp
            'actual_start_date' => array(), //timestamp
            'actual_end_date' => array(), //timestamp
            'tantou' => array(), //CAILY or GUIS
            'caily_nouki' => array(), //CAILY納期
            'caily_nouki_status' => array(), //CAILY納期状況
            'guis_nouki' => array(), //GUIS納期
            'guis_nouki_status' => array(), //GUIS納期状況
            'energy_drawing_share_status' => array(), // shared|not_shared
            'energy_drawing_share_reason' => array(),
            'energy_drawing_share_note' => array(),
            'energy_drawing_share_at' => array(),
            'energy_drawing_share_by' => array(),
            'created_by' => array(), //userid
            'updated_by' => array(), //userid
            'version' => array(),
            'payment_version' => array(),
            'created_at' => array('except' => array('search')), //timestamp
            'updated_at' => array('except' => array('search')), //timestamp
            'department_id' => array(), //
            'progress' => array(), //0-100
            'progress_started_at' => array('except' => array('search')), // first progress update timestamp
            'estimated_hours' => array(), //float
            'actual_hours' => array(), //float
            'building_size' => array(), //string
            'building_type' => array(), //string
            'buiding_number' => array(), //list of category_id
            'building_branch' => array(), //list of category_id
            'project_order_type' => array(), //edit, new, custom
            'project_estimate_id' => array(), 
            'teams' => array(), 
            'amount' => array(), //edit, new, custom
            'estimate_status' => array(), //未発行, 見積作成中, 発行済, 発行済み, 承認済み, 却下, 調整, 無償
            'estimate_date' => array(),
            'estimate_number' => array(),
            'estimate_application_amount' => array(),
            'estimate_application_date' => array(),
            'estimate_application_status' => array(), //未発行, 見積作成中, 発行済, 無償, 対象外(省エネ)
            'estimate_design_amount' => array(),
            'estimate_design_date' => array(),
            'estimate_design_status' => array(), //未発行, 見積作成中, 発行済, 無償, 対象外(省エネ)
            'invoice_status' => array(), //未発行, 請求準備, 発行済, 発行済み, 承認済み, 却下, 調整, 無償
            'invoice_date' => array(),
            'invoice_amount' => array(),
            'invoice_number' => array(),
            'invoice_application_amount' => array(),
            'invoice_application_date' => array(),
            'invoice_application_status' => array(), //未発行, 請求準備, 発行済, 無償, 対象外(省エネ)
            'invoice_design_amount' => array(),
            'invoice_design_date' => array(),
            'invoice_design_status' => array(), //未発行, 請求準備, 発行済, 無償, 対象外(省エネ)
            'payment_status' => array(), //未入金, 入金済, 入金拒否
            'payment_date' => array(),
            'payment_amount' => array(),
            'receipt_number' => array(),
            'payment_note' => array(),
            'tags' => array(), //project tags for search and organization
            'is_kadai' => array(), //boolean field to identify child projects
            'yotei' => array(), //予定工程 JSON
            // 省エネ部署の案件のみ (moved from parent_projects)
            'energy_materials' => array(), //省エネ向け資料 (comma-separated)
            'energy_materials_memo' => array(), //省エネ向け資料・その他メモ
            'application_review_agency' => array(), //申請提出先の審査機関 (comma-separated)
            'bels_zeh_grade' => array(), //BELSのZEH等級 ('' or 0-9)
            // 注文書 (決済情報): checked when set; the value is when it was checked (editable)
            'order_form_application_at' => array(), //注文書 申請費
            'order_form_design_at' => array(), //注文書 設計費
        );
        $this->connect();
        $this->ensureProgressStartedAtColumn();
        $this->ensureEnergyFieldColumns();
        $this->ensureOrderFormColumns();
        $this->ensureTaskWeightModeColumn();
    }

    /**
     * projects.task_weight_mode — sql/add_task_weight_mode_to_projects.sql.
     * 0 = projects that existed before 作業比重 (default tasks keep their fixed %, weight not editable),
     * 1 = 作業比重 (every task weighs its drawing_count, % = weight / total).
     * Added with DEFAULT 0 so existing rows stay 0, then the default becomes 1 for every new project.
     */
    private function ensureTaskWeightModeColumn() {
        static $ensured = false;
        if ($ensured) {
            return;
        }
        $ensured = true;
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $this->table);
        if ($table === '') {
            $table = DB_PREFIX . 'projects';
        }
        try {
            $row = $this->fetchOne(
                "SELECT COUNT(*) AS cnt FROM INFORMATION_SCHEMA.COLUMNS "
                . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $this->quote($table) . "' "
                . "AND COLUMN_NAME = 'task_weight_mode'"
            );
            if (empty($row['cnt'])) {
                $this->query(
                    "ALTER TABLE `{$table}` ADD COLUMN `task_weight_mode` TINYINT(1) NOT NULL DEFAULT 0 "
                    . "COMMENT '1 = 作業比重 (new projects), 0 = fixed default-task % (projects before 作業比重)'"
                );
                $this->query("ALTER TABLE `{$table}` ALTER COLUMN `task_weight_mode` SET DEFAULT 1");
            }
        } catch (Exception $e) {
            error_log('ensureTaskWeightModeColumn failed: ' . $e->getMessage());
        }
    }

    /** True when the project uses 作業比重 (see ensureTaskWeightModeColumn). */
    public function isTaskWeightModeProject($projectId) {
        $projectId = intval($projectId);
        if ($projectId <= 0) {
            return true;
        }
        $row = $this->fetchOne(sprintf(
            "SELECT task_weight_mode FROM %s WHERE id = %d LIMIT 1",
            $this->table,
            $projectId
        ));
        return !$row || intval($row['task_weight_mode']) === 1;
    }

    /**
     * 注文書 (決済情報) columns — sql/add_order_form_to_projects.sql.
     */
    private function ensureOrderFormColumns() {
        static $ensured = false;
        if ($ensured) {
            return;
        }
        $ensured = true;
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $this->table);
        if ($table === '') {
            $table = DB_PREFIX . 'projects';
        }
        $columns = array(
            'order_form_application_at' => "DATETIME NULL DEFAULT NULL COMMENT '注文書 申請費 (チェック日時)'",
            'order_form_design_at' => "DATETIME NULL DEFAULT NULL COMMENT '注文書 設計費 (チェック日時)'",
        );
        try {
            foreach ($columns as $name => $definition) {
                $row = $this->fetchOne(
                    "SELECT COUNT(*) AS cnt FROM INFORMATION_SCHEMA.COLUMNS "
                    . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $this->quote($table) . "' "
                    . "AND COLUMN_NAME = '" . $this->quote($name) . "'"
                );
                if (empty($row['cnt'])) {
                    $this->query("ALTER TABLE `{$table}` ADD COLUMN `{$name}` {$definition}");
                }
            }
        } catch (Exception $e) {
            error_log('ensureOrderFormColumns failed: ' . $e->getMessage());
        }
    }

    /**
     * Ensure 省エネ fields (moved from parent_projects to child projects) exist.
     */
    private function ensureEnergyFieldColumns() {
        static $ensured = false;
        if ($ensured) {
            return;
        }
        $ensured = true;
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $this->table);
        if ($table === '') {
            $table = DB_PREFIX . 'projects';
        }
        $columns = array(
            'energy_materials' => "TEXT NULL DEFAULT NULL COMMENT '省エネ向け資料 (comma-separated)'",
            'energy_materials_memo' => "VARCHAR(500) NULL DEFAULT NULL COMMENT '省エネ向け資料・その他メモ'",
            'application_review_agency' => "VARCHAR(255) NULL DEFAULT NULL COMMENT '申請提出先の審査機関'",
            'bels_zeh_grade' => "VARCHAR(10) NULL DEFAULT NULL COMMENT 'BELSのZEH等級 (0-9, empty=未選択)'",
        );
        try {
            foreach ($columns as $name => $definition) {
                $row = $this->fetchOne(
                    "SELECT COUNT(*) AS cnt FROM INFORMATION_SCHEMA.COLUMNS "
                    . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $this->quote($table) . "' "
                    . "AND COLUMN_NAME = '" . $this->quote($name) . "'"
                );
                if (empty($row['cnt'])) {
                    $this->query("ALTER TABLE `{$table}` ADD COLUMN `{$name}` {$definition}");
                }
            }
        } catch (Exception $e) {
            error_log('ensureEnergyFieldColumns failed: ' . $e->getMessage());
        }
    }

    /**
     * 省エネ向け資料 / 申請提出先の審査機関 / BELSのZEH等級 belong to child projects of a 省エネ department.
     * - Non-省エネ department: fields are cleared (on update only when they hold a value).
     * - 省エネ department: only keys present in $_POST are written on update; create defaults to ''.
     *
     * @param array      $data         Insert/update payload (by ref)
     * @param int        $departmentId Final department of the project
     * @param array|null $old          Existing row on update, null on create
     */
    private function applyEnergyFields(array &$data, $departmentId, $old = null) {
        $fields = array('energy_materials', 'energy_materials_memo', 'application_review_agency', 'bels_zeh_grade');
        $isCreate = empty($old);
        if (!$this->isEnergyDepartmentById($departmentId)) {
            foreach ($fields as $field) {
                if ($isCreate || (isset($old[$field]) && trim((string)$old[$field]) !== '')) {
                    $data[$field] = '';
                }
            }
            return;
        }
        foreach ($fields as $field) {
            if (array_key_exists($field, $_POST)) {
                $value = trim((string)$_POST[$field]);
                if ($field === 'bels_zeh_grade') {
                    // 0 (該当なし) was removed: stored as 未選択
                    $data[$field] = preg_match('/^[1-9]$/', $value) ? $value : '';
                } else {
                    $data[$field] = $this->validateUTF8MB4($value);
                }
            } elseif ($isCreate) {
                $data[$field] = '';
            }
        }
        // その他メモ is only meaningful while その他 is selected
        $materials = array_key_exists('energy_materials', $data)
            ? $data['energy_materials']
            : (isset($old['energy_materials']) ? $old['energy_materials'] : '');
        $hasOther = in_array('その他', array_map('trim', explode(',', (string)$materials)), true);
        if (!$hasOther) {
            $oldMemo = ($isCreate || !isset($old['energy_materials_memo'])) ? '' : trim((string)$old['energy_materials_memo']);
            if (array_key_exists('energy_materials_memo', $data) || $oldMemo !== '') {
                $data['energy_materials_memo'] = '';
            }
        }
    }

    /**
     * Ensure progress_started_at column exists.
     */
    private function ensureProgressStartedAtColumn() {
        static $ensured = false;
        if ($ensured) {
            return;
        }
        $ensured = true;
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $this->table);
        if ($table === '') {
            $table = DB_PREFIX . 'projects';
        }
        try {
            $row = $this->fetchOne(
                "SELECT COUNT(*) AS cnt FROM INFORMATION_SCHEMA.COLUMNS "
                . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $this->quote($table) . "' "
                . "AND COLUMN_NAME = 'progress_started_at'"
            );
            if (empty($row['cnt'])) {
                $this->query(
                    "ALTER TABLE `{$table}` ADD COLUMN `progress_started_at` DATETIME NULL DEFAULT NULL "
                    . "COMMENT '初回進捗更新日時' AFTER `progress`"
                );
            }
        } catch (Exception $e) {
            error_log('ensureProgressStartedAtColumn failed: ' . $e->getMessage());
        }
    }

    /**
     * Stamp progress_started_at only when project progress actually changes (update).
     * Never overwrite an existing value. Not set on create / not backfilled from logs.
     *
     * @param array $oldRow Existing project row
     * @param array $data   Update payload (by ref)
     */
    private function applyProgressStartedAt(array $oldRow, array &$data) {
        $this->ensureProgressStartedAtColumn();
        if (empty($oldRow) || empty($oldRow['id'])) {
            return; // create — do not stamp
        }
        if (!empty($oldRow['progress_started_at'])) {
            return;
        }
        if (!empty($data['progress_started_at'])) {
            return;
        }
        if (!array_key_exists('progress', $data)) {
            return;
        }
        $newProgress = intval($data['progress']);
        $oldProgress = isset($oldRow['progress']) ? intval($oldRow['progress']) : 0;
        if ($newProgress === $oldProgress) {
            return;
        }
        $data['progress_started_at'] = date('Y-m-d H:i:s');
    }

    /**
     * Customer join: one row per parent (company_name + contact_name), avoids duplicate projects.
     */
    private function getProjectCustomerJoinSql() {
        return "LEFT JOIN " . DB_PREFIX . "customer c ON c.id = (
            SELECT MIN(c2.id) FROM " . DB_PREFIX . "customer c2
            WHERE c2.company_name = pp.company_name AND TRIM(COALESCE(c2.name,'')) = TRIM(COALESCE(pp.contact_name,''))
        )";
    }

    private function getProjectListCustomerJoinSql() {
        return "
            LEFT JOIN " . DB_PREFIX . "customer pc ON pc.id = SUBSTRING_INDEX(p.customer_id, ',', 1)
            LEFT JOIN " . DB_PREFIX . "customer pp_c ON pp_c.id = SUBSTRING_INDEX(pp.customer_id, ',', 1)";
    }

    private function getProjectListGuisUserJoinSql() {
        return "LEFT JOIN " . DB_PREFIX . "user gu ON gu.userid = COALESCE(NULLIF(TRIM(p.guis_receiver), ''), NULLIF(TRIM(pp.guis_receiver), ''))";
    }

    /**
     * Prefer child project customer (pc) as a whole when p.customer_id resolves;
     * otherwise fall back to parent customer (pp_c / denormalized pp fields).
     * Avoids mixing child company with parent branch/contact.
     */
    private function sqlEffectiveCompanyName() {
        return "CASE WHEN pc.id IS NOT NULL THEN NULLIF(TRIM(pc.company_name), '')"
            . " ELSE COALESCE(NULLIF(TRIM(pp_c.company_name), ''), NULLIF(TRIM(pp.company_name), '')) END";
    }

    /** Effective 会社名 of one project (same rule as the 案件一覧 column), '' when none. */
    private function getEffectiveCompanyNameForProject($projectId) {
        $row = $this->fetchOne(sprintf(
            "SELECT %s AS effective_company_name
            FROM {$this->table} p
            LEFT JOIN " . DB_PREFIX . "parent_projects pp ON p.parent_project_id = pp.id
            " . $this->getProjectListCustomerJoinSql() . "
            WHERE p.id = %d",
            $this->sqlEffectiveCompanyName(),
            intval($projectId)
        ));
        return $row && isset($row['effective_company_name']) ? (string)$row['effective_company_name'] : '';
    }

    private function sqlEffectiveBranchName() {
        return "CASE WHEN pc.id IS NOT NULL THEN NULLIF(TRIM(pc.branch), '')"
            . " ELSE COALESCE(NULLIF(TRIM(pp_c.branch), ''), NULLIF(TRIM(pp.branch_name), '')) END";
    }

    private function sqlEffectiveContactName() {
        return "CASE WHEN pc.id IS NOT NULL THEN NULLIF(TRIM(pc.name), '')"
            . " ELSE COALESCE(NULLIF(TRIM(pp_c.name), ''), NULLIF(TRIM(pp.contact_name), '')) END";
    }

    private function sqlEffectiveCustomerName() {
        $contact = $this->sqlEffectiveContactName();
        $title = "CASE WHEN pc.id IS NOT NULL THEN NULLIF(TRIM(pc.title), '')"
            . " ELSE NULLIF(TRIM(pp_c.title), '') END";
        return "TRIM(CONCAT(COALESCE({$contact}, ''), ' ', COALESCE({$title}, '')))";
    }

    private function sqlEffectiveCustomerId() {
        return "CASE WHEN pc.id IS NOT NULL THEN pc.id ELSE pp_c.id END";
    }

    /** 1 when child has its own customer_id different from parent. */
    private function sqlHasOwnCustomer() {
        return "CASE WHEN pc.id IS NOT NULL"
            . " AND (pp_c.id IS NULL OR pc.id <> pp_c.id) THEN 1 ELSE 0 END";
    }

    /**
     * 会社 filter: comma-separated keys daito / token / other (company groups), or any text
     * typed in the filter, matched as part of the company name. Several values are OR'ed.
     */
    private function appendCompanyFilterWhere(array &$whereArr, $filterCompanyRaw) {
        $companyExpr = $this->sqlEffectiveCompanyName();
        $companyFilters = array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $filterCompanyRaw)), 'strlen')));
        $companyConds = array();
        foreach (array_slice($companyFilters, 0, 20) as $companyFilter) {
            if ($companyFilter === 'daito') {
                $companyConds[] = "{$companyExpr} LIKE '%大東建託%'";
            } elseif ($companyFilter === 'token') {
                $companyConds[] = "{$companyExpr} LIKE '%東建コーポレーション%'";
            } elseif ($companyFilter === 'other') {
                $companyConds[] = "({$companyExpr} IS NULL OR {$companyExpr} = '' OR ({$companyExpr} NOT LIKE '%大東建託%' AND {$companyExpr} NOT LIKE '%東建コーポレーション%'))";
            } else {
                // free text: % and _ are literal, not LIKE wildcards
                $text = mb_substr($companyFilter, 0, 100);
                $like = $this->escape(str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $text));
                $companyConds[] = "{$companyExpr} LIKE '%{$like}%'";
            }
        }
        if (!empty($companyConds)) {
            $whereArr[] = '(' . implode(' OR ', $companyConds) . ')';
        }
    }

    /** 担当者 filter (list / Gantt): any of the users (comma-separated user ids) is a member or manager of the project. */
    private function appendAssigneeFilterWhere(array &$whereArr, $filterAssigneeRaw) {
        $assigneeIds = array();
        foreach (explode(',', (string)$filterAssigneeRaw) as $part) {
            $assigneeId = intval($part);
            if ($assigneeId > 0) {
                $assigneeIds[$assigneeId] = "'" . $assigneeId . "'";
            }
        }
        if (empty($assigneeIds)) {
            return;
        }
        $whereArr[] = sprintf(
            "EXISTS (SELECT 1 FROM " . DB_PREFIX . "project_members pma
                WHERE pma.project_id = p.id AND pma.user_id IN (%s) AND pma.role IN ('member', 'manager'))",
            implode(',', $assigneeIds)
        );
    }

    private function appendTeamFilterWhere(array &$whereArr, $filterTeamRaw) {
        if ($filterTeamRaw === '' || $filterTeamRaw === null) {
            return;
        }
        $teamParts = array_values(array_unique(array_filter(array_map('trim', explode(',', (string)$filterTeamRaw)))));
        if (empty($teamParts)) {
            return;
        }
        $teamConds = array();
        foreach ($teamParts as $teamPart) {
            if ($teamPart === 'none') {
                $teamConds[] = "(p.teams IS NULL OR p.teams = '')";
            } elseif (ctype_digit($teamPart)) {
                $teamConds[] = 'FIND_IN_SET(' . intval($teamPart) . ', p.teams) > 0';
            }
        }
        if (!empty($teamConds)) {
            $whereArr[] = '(' . implode(' OR ', $teamConds) . ')';
        }
    }

    /**
     * Build DATE patterns for custom_fields values (Y/m/d variants, with optional time suffix).
     */
    private function buildCustomFieldDateLikePatterns($ymd) {
        $ts = strtotime($ymd);
        if ($ts === false) {
            return array();
        }
        $y = date('Y', $ts);
        $mNum = (int) date('n', $ts);
        $dNum = (int) date('j', $ts);
        $mm = sprintf('%02d', $mNum);
        $dd = sprintf('%02d', $dNum);
        return array(
            $y . '/' . $mm . '/' . $dd,
            $y . '/' . $mNum . '/' . $dNum,
            $y . '/' . $mm . '/' . $dNum,
            $y . '/' . $mNum . '/' . $dd,
            $y . '-' . $mm . '-' . $dd,
        );
    }

    /**
     * Normalize Y-m-d (or Y/m/d) input; empty string if invalid.
     */
    private function normalizeFilterYmd($raw) {
        $s = trim((string)$raw);
        if ($s === '') {
            return '';
        }
        $s = str_replace('/', '-', $s);
        if (!preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $s, $m)) {
            return '';
        }
        $y = (int)$m[1];
        $mo = (int)$m[2];
        $d = (int)$m[3];
        if (!checkdate($mo, $d, $y)) {
            return '';
        }
        return sprintf('%04d-%02d-%02d', $y, $mo, $d);
    }

    /**
     * Map legacy filterToday values to field + single-day range.
     */
    private function migrateLegacyFilterToday($val) {
        $val = trim((string)$val);
        if ($val === '') {
            return null;
        }
        $today = date('Y-m-d');
        $map = array(
            'start_today' => 'start_date',
            'caily_today' => 'caily_nouki',
            'guis_today' => 'guis_nouki',
            'end_today' => 'end_date',
        );
        if (isset($map[$val])) {
            return array('field' => $map[$val], 'from' => $today, 'to' => $today);
        }
        if (strpos($val, 'cf:') === 0) {
            return array('field' => $val, 'from' => $today, 'to' => $today);
        }
        return null;
    }

    /**
     * True when filterDateField + from/to (or legacy filterToday) resolve to a usable range.
     */
    private function hasProjectDateFieldRangeFilter(array $get) {
        $field = isset($get['filterDateField']) ? trim((string)$get['filterDateField']) : '';
        $from = isset($get['filterDateFrom']) ? $this->normalizeFilterYmd($get['filterDateFrom']) : '';
        $to = isset($get['filterDateTo']) ? $this->normalizeFilterYmd($get['filterDateTo']) : '';
        if ($field !== '' && ($from !== '' || $to !== '')) {
            return true;
        }
        if (!empty($get['filterToday']) && $this->migrateLegacyFilterToday($get['filterToday'])) {
            return true;
        }
        return false;
    }

    /**
     * Filter by date column / custom datetime field within [from, to] (inclusive).
     * Params: filterDateField, filterDateFrom, filterDateTo (or legacy filterToday).
     */
    private function appendProjectDateFieldRangeFilter(array &$whereArr, array $get) {
        $field = isset($get['filterDateField']) ? trim((string)$get['filterDateField']) : '';
        $from = isset($get['filterDateFrom']) ? $this->normalizeFilterYmd($get['filterDateFrom']) : '';
        $to = isset($get['filterDateTo']) ? $this->normalizeFilterYmd($get['filterDateTo']) : '';

        if ($field === '' || ($from === '' && $to === '')) {
            if (!empty($get['filterToday'])) {
                $migrated = $this->migrateLegacyFilterToday($get['filterToday']);
                if ($migrated) {
                    $field = $migrated['field'];
                    $from = $migrated['from'];
                    $to = $migrated['to'];
                }
            }
        }
        if ($field === '' || ($from === '' && $to === '')) {
            return;
        }
        if ($from === '') {
            $from = $to;
        }
        if ($to === '') {
            $to = $from;
        }
        if ($from > $to) {
            $tmp = $from;
            $from = $to;
            $to = $tmp;
        }

        // Status visibility is handled by list()'s showInactive / status filters —
        // do not hard-exclude completed here or month/range searches under-count.
        $builtin = array(
            'start_date' => 'p.start_date',
            'end_date' => 'p.end_date',
            'caily_nouki' => 'p.caily_nouki',
            'guis_nouki' => 'p.guis_nouki',
            'estimate_date' => 'COALESCE(p.estimate_application_date, p.estimate_design_date, p.estimate_date)',
            'invoice_date' => 'COALESCE(p.invoice_application_date, p.invoice_design_date, p.invoice_date)',
        );

        if (isset($builtin[$field])) {
            $col = $builtin[$field];
            $fromEsc = $this->escape($from);
            $toEsc = $this->escape($to);
            $whereArr[] = "DATE({$col}) BETWEEN '{$fromEsc}' AND '{$toEsc}'";
            return;
        }

        // 省エネ: 期限 (due_date) of a default task, e.g. task_due:計算確認
        if (strpos($field, 'task_due:') === 0) {
            $title = substr($field, strlen('task_due:'));
            if (!in_array($title, self::ENERGY_TASK_DUE_DATE_FILTER_TITLES, true)) {
                return;
            }
            $titleEsc = $this->escape($title);
            $fromEsc = $this->escape($from);
            $toEsc = $this->escape($to);
            $whereArr[] = "EXISTS (SELECT 1 FROM " . DB_PREFIX . "tasks tdf"
                . " WHERE tdf.project_id = p.id AND tdf.title = '{$titleEsc}'"
                . " AND DATE(tdf.due_date) BETWEEN '{$fromEsc}' AND '{$toEsc}')";
            return;
        }

        if (strpos($field, 'cf:') !== 0) {
            return;
        }
        $label = urldecode(substr($field, 3));
        if ($label === '') {
            return;
        }
        $labelEsc = $this->escape($label);
        $likeParts = array();
        $cursor = strtotime($from);
        $endTs = strtotime($to);
        if ($cursor === false || $endTs === false) {
            return;
        }
        // Cap custom-field day expansion to ~1 year to avoid huge OR clauses
        $maxDays = 366;
        $dayCount = 0;
        while ($cursor <= $endTs && $dayCount < $maxDays) {
            $ymd = date('Y-m-d', $cursor);
            foreach ($this->buildCustomFieldDateLikePatterns($ymd) as $patt) {
                $pEsc = $this->escape($patt);
                $likeParts[] = "(p.custom_fields LIKE '%\"label\":\"" . $labelEsc . "\",\"value\":\"" . $pEsc . "%')";
            }
            $cursor = strtotime('+1 day', $cursor);
            $dayCount++;
        }
        if (!empty($likeParts)) {
            $whereArr[] = "(p.custom_fields IS NOT NULL AND p.custom_fields != '' AND (" . implode(' OR ', $likeParts) . "))";
        }
    }

    /**
     * ORDER BY expression for project list (computed columns are not p.* fields).
     */
    function resolveProjectListOrderExpression($order_column, $user_id) {
        // 省エネ: 期限 (due_date) of a default task, e.g. task_due:計算確認 (same whitelist as 日付検索)
        if (strpos((string)$order_column, 'task_due:') === 0) {
            $title = substr((string)$order_column, strlen('task_due:'));
            if (in_array($title, self::ENERGY_TASK_DUE_DATE_FILTER_TITLES, true)) {
                return sprintf(
                    "(SELECT MIN(tds.due_date) FROM %stasks tds WHERE tds.project_id = p.id AND tds.title = '%s')",
                    DB_PREFIX,
                    $this->escape($title)
                );
            }
            return 'p.end_date';
        }
        $order_column = preg_replace('/[^a-z0-9_]/i', '', (string)$order_column);
        $user_id = intval($user_id);

        if ($order_column === 'is_favorite') {
            return sprintf(
                'CASE WHEN EXISTS (SELECT 1 FROM %sproject_favorites f WHERE f.project_id = p.id AND f.user_id = %d) THEN 1 ELSE 0 END',
                DB_PREFIX,
                $user_id
            );
        }

        if ($order_column === 'parent_branch_name') {
            return $this->sqlEffectiveBranchName();
        }
        if ($order_column === 'parent_guis_receiver') {
            return 'gu.realname';
        }

        $parentColumns = array(
            'parent_construction_number' => 'pp.construction_number',
            'parent_scale' => 'pp.scale',
            'parent_type1' => 'pp.type1',
            'parent_type2' => 'pp.type2',
            'parent_type3' => 'pp.type3',
            'parent_features' => 'pp.features',
            // 省エネ fields now live on the child project (keys kept for saved column layouts)
            'parent_application_review_agency' => 'p.application_review_agency',
            'parent_bels_zeh_grade' => 'p.bels_zeh_grade',
        );
        if (isset($parentColumns[$order_column])) {
            return $parentColumns[$order_column];
        }

        if ($order_column === 'department_name') {
            return 'd.name';
        }

        $projectColumns = array(
            'id', 'name', 'description', 'priority', 'status', 'start_date', 'end_date',
            'actual_start_date', 'actual_end_date', 'tantou', 'caily_nouki', 'caily_nouki_status',
            'guis_nouki', 'guis_nouki_status', 'progress', 'amount', 'estimate_date', 'estimate_status',
            'invoice_date', 'invoice_status', 'invoice_amount', 'payment_note', 'project_order_type',
            'project_number', 'created_at', 'updated_at', 'teams', 'building_size', 'is_kadai',
            'yotei', 'energy_materials',
            'estimate_application_date', 'estimate_design_date',
            'invoice_application_date', 'invoice_design_date',
        );
        if (in_array($order_column, $projectColumns, true)) {
            if ($order_column === 'yotei') {
                return "CAST(JSON_UNQUOTE(JSON_EXTRACT(p.yotei, '$.sort_start')) AS DATE)";
            }
            if ($order_column === 'estimate_date') {
                return 'COALESCE(p.estimate_application_date, p.estimate_design_date, p.estimate_date)';
            }
            if ($order_column === 'invoice_date') {
                return 'COALESCE(p.invoice_application_date, p.invoice_design_date, p.invoice_date)';
            }
            return 'p.' . $order_column;
        }

        return 'p.end_date';
    }

    /**
     * ORDER BY with NULL/empty string always last (ASC and DESC).
     * Rows with empty sort values are then ordered by start_date ASC, end_date ASC
     * (NULL/empty dates last within that group).
     *
     * @param string $orderExpr Sort column expression
     * @param string $order_dir ASC|DESC
     * @param string $leadingOrder Optional leading clause (e.g. status CASE ... ASC)
     */
    function buildProjectListOrderByNullsLast($orderExpr, $order_dir, $leadingOrder = '') {
        $order_dir = strtoupper($order_dir) === 'DESC' ? 'DESC' : 'ASC';
        $emptyFlag = sprintf(
            "(CASE WHEN (%s) IS NULL OR TRIM(CAST((%s) AS CHAR)) = '' THEN 1 ELSE 0 END)",
            $orderExpr,
            $orderExpr
        );
        $emptyStart = "(p.start_date IS NULL OR TRIM(CAST(p.start_date AS CHAR)) = '' OR CAST(p.start_date AS CHAR) = '0000-00-00')";
        $emptyEnd = "(p.end_date IS NULL OR TRIM(CAST(p.end_date AS CHAR)) = '' OR CAST(p.end_date AS CHAR) = '0000-00-00')";
        $parts = array();
        $leadingOrder = trim((string)$leadingOrder);
        if ($leadingOrder !== '') {
            $parts[] = $leadingOrder;
        }
        $parts[] = $emptyFlag . ' ASC';
        $parts[] = $orderExpr . ' ' . $order_dir;
        $parts[] = $emptyStart . ' ASC';
        $parts[] = 'p.start_date ASC';
        $parts[] = $emptyEnd . ' ASC';
        $parts[] = 'p.end_date ASC';
        return 'ORDER BY ' . implode(', ', $parts);
    }

    /**
     * Attach favorites, members, confirmation notes, task counts in batched queries (avoids per-row subqueries).
     */
    /**
     * Pack format: noteId_:_content_|_noteId_:_content_|_...
     * Keep HTML content for list rendering; only cap how many notes are sent.
     */
    private function slimPackedConfirmationNotes($packed, $maxNotes = 8) {
        if ($packed === null || $packed === '') {
            return '';
        }
        $notes = explode('_|_', (string) $packed);
        $out = array();
        $n = 0;
        foreach ($notes as $note) {
            if ($n >= $maxNotes) {
                break;
            }
            $raw = trim((string) $note);
            if ($raw === '') {
                continue;
            }
            // Format: id_:_content_:_isImportant[_:_label]
            $parts = explode('_:_', $raw, 4);
            if (count($parts) < 2) {
                continue;
            }
            $id = $parts[0];
            $content = isset($parts[1]) ? (string) $parts[1] : '';
            $important = isset($parts[2]) ? $parts[2] : '0';
            $label = isset($parts[3]) ? (string) $parts[3] : '';
            $packedNote = $id . '_:_' . $content . '_:_' . $important;
            if ($label !== '') {
                $packedNote .= '_:_' . $label;
            }
            $out[] = $packedNote;
            $n++;
        }
        return implode('_|_', $out);
    }

    private function slimNotesByDisplayColumnForList($notesByCol) {
        if (!is_array($notesByCol) || empty($notesByCol)) {
            return array();
        }
        $out = array();
        foreach ($notesByCol as $col => $notes) {
            if (!is_array($notes)) {
                continue;
            }
            $colOut = array();
            $n = 0;
            foreach ($notes as $note) {
                if ($n >= 5) {
                    break;
                }
                if (!is_array($note)) {
                    continue;
                }
                $colOut[] = array(
                    'id' => isset($note['id']) ? $note['id'] : '',
                    // Keep HTML — list UI renders ql-editor / tooltips from original markup
                    'content' => isset($note['content']) ? $note['content'] : '',
                    'is_important' => isset($note['is_important']) ? $note['is_important'] : 0,
                    'is_pinned_self' => isset($note['is_pinned_self']) ? $note['is_pinned_self'] : 0,
                    'label' => isset($note['label']) ? (string) $note['label'] : '',
                    'visibility' => isset($note['visibility']) ? (string) $note['visibility'] : 'all',
                    'bg_color' => isset($note['bg_color']) ? (string) $note['bg_color'] : '',
                );
                $n++;
            }
            if (!empty($colOut)) {
                $out[$col] = $colOut;
            }
        }
        return $out;
    }

    private function slimCustomFieldsForList($raw) {
        if ($raw === null || $raw === '') {
            return '';
        }
        $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            return is_string($raw) ? $raw : '';
        }
        $slim = array();
        foreach ($decoded as $item) {
            if (!is_array($item)) {
                continue;
            }
            $label = isset($item['label']) ? trim((string) $item['label']) : '';
            if ($label === '') {
                continue;
            }
            $val = array_key_exists('value', $item) ? $item['value'] : '';
            if ($val === null || $val === '' || $val === array()) {
                continue;
            }
            if (is_string($val)) {
                // Keep raw string (may include simple markup); only hard-cap extreme size
                if (function_exists('mb_strlen') && mb_strlen($val, 'UTF-8') > 2000) {
                    $val = mb_substr($val, 0, 2000, 'UTF-8') . '…';
                } elseif (strlen($val) > 2000) {
                    $val = substr($val, 0, 2000) . '…';
                }
            }
            $slim[] = array('label' => $label, 'value' => $val);
        }
        if (empty($slim)) {
            return '';
        }
        return json_encode($slim, JSON_UNESCAPED_UNICODE);
    }

    /**
     * Drop/trim heavy fields not needed to render the DataTable row.
     * Full description / note HTML is loaded via getById or note edit APIs.
     */
    private function slimProjectListPayload(array &$data) {
        foreach ($data as &$project) {
            unset($project['description']);
            unset($project['parent_requests']);
            // Large / unused on list surface
            unset($project['actual_start_date'], $project['actual_end_date']);
            unset($project['building_size'], $project['building_type']);
            unset($project['contact_phone'], $project['branch_id']);
            unset($project['department_custom_fields_set_id']);

            if (isset($project['custom_fields'])) {
                $project['custom_fields'] = $this->slimCustomFieldsForList($project['custom_fields']);
            }
            if (!empty($project['confirmation_notes_caily'])) {
                $project['confirmation_notes_caily'] = $this->slimPackedConfirmationNotes($project['confirmation_notes_caily']);
            }
            if (!empty($project['confirmation_notes_guis'])) {
                $project['confirmation_notes_guis'] = $this->slimPackedConfirmationNotes($project['confirmation_notes_guis']);
            }
            if (isset($project['notes_by_display_column'])) {
                $project['notes_by_display_column'] = $this->slimNotesByDisplayColumnForList($project['notes_by_display_column']);
            }
        }
        unset($project);
    }

    /**
     * 案件一覧 memo cells list notes in the viewer's own メモボード order (ProjectNote::boardRanksForProjects),
     * so a cell and the board never disagree. Rows without a rank keep their SQL order, after the ranked ones.
     */
    private function sortNotesByBoardRank(array &$rows, array $ranks) {
        if (!$ranks) {
            return;
        }
        $at = 0;
        foreach ($rows as &$r) {
            $id = intval($r['id']);
            $r['__rank'] = isset($ranks[$id]) ? $ranks[$id] : PHP_INT_MAX;
            $r['__at'] = $at++;
        }
        unset($r);
        usort($rows, function ($a, $b) {
            return $a['__rank'] === $b['__rank'] ? $a['__at'] - $b['__at'] : ($a['__rank'] < $b['__rank'] ? -1 : 1);
        });
        foreach ($rows as &$r) {
            unset($r['__rank'], $r['__at']);
        }
        unset($r);
    }

    private function attachProjectListAggregates(array &$data, $userId) {
        if (empty($data)) {
            return;
        }
        $projectIds = array_values(array_unique(array_map('intval', array_column($data, 'id'))));
        $projectIds = array_filter($projectIds, function ($id) { return $id > 0; });
        if (empty($projectIds)) {
            return;
        }
        $idsList = implode(',', $projectIds);
        $userId = intval($userId);

        $favoriteSet = [];
        $favRows = $this->fetchAll(sprintf(
            "SELECT project_id FROM %sproject_favorites WHERE user_id = %d AND project_id IN (%s)",
            DB_PREFIX,
            $userId,
            $idsList
        ));
        foreach ($favRows as $row) {
            $favoriteSet[(int)$row['project_id']] = true;
        }

        $membersByProject = $this->fetchProjectMembersByProjectIds($projectIds);

        $notesCaily = [];
        $notesGuis = [];
        $this->query("SET SESSION group_concat_max_len = 1048576");
        // Ensure note pin/sort schema exists (lazy migrate)
        require_once dirname(__FILE__) . '/projectnote.php';
        $noteSchema = new ProjectNote();
        $boardRanks = $noteSchema->boardRanksForProjects($projectIds);
        unset($noteSchema);
        // is_pinned_self: ピン（自分） of the current user (メモボード 個人の配置)
        $selfUid = $this->quote(isset($_SESSION['userid']) ? (string)$_SESSION['userid'] : '');
        $noteRows = $this->fetchAll(sprintf(
            "SELECT n.project_id, n.needs_confirmation, n.id, n.content, n.is_important, n.label, n.sort_order, n.visibility, n.bg_color,
                    COALESCE(ub.pinned_self, 0) AS is_pinned_self
             FROM %sproject_notes n
             LEFT JOIN %sproject_note_user_board ub ON ub.note_id = n.id AND ub.user_id = '%s'
             WHERE n.project_id IN (%s) AND n.needs_confirmation IN (1, 2)
               AND " . $this->noteVisibilitySql('n') . "
             ORDER BY n.project_id, n.needs_confirmation,
                      n.is_important DESC, n.sort_order ASC, n.created_at DESC",
            DB_PREFIX,
            DB_PREFIX,
            $selfUid,
            $idsList
        ));
        $this->sortNotesByBoardRank($noteRows, $boardRanks);
        foreach ($noteRows as $row) {
            $pid = (int)$row['project_id'];
            $labelSafe = str_replace(array('_:_', '_|_'), array('-', '-'), trim((string)($row['label'] ?? '')));
            // Pack: id_:_content_:_isImportant_:_isPinnedSelf[_:_v:visibility][_:_c:bgColor][_:_label]
            // (v: only when not 全員 — members / self; c: only when a 背景色 is set)
            $part = $row['id'] . '_:_' . ($row['content'] ?? '') . '_:_' . ($row['is_important'] ?? 0)
                . '_:_' . (isset($row['is_pinned_self']) ? intval($row['is_pinned_self']) : 0);
            $vis = isset($row['visibility']) ? (string)$row['visibility'] : 'all';
            if ($vis === 'members' || $vis === 'self') {
                $part .= '_:_v:' . $vis;
            }
            $bg = isset($row['bg_color']) ? (string)$row['bg_color'] : '';
            if ($bg !== '' && in_array($bg, ProjectNote::BG_COLORS, true)) {
                $part .= '_:_c:' . $bg;
            }
            if ($labelSafe !== '') {
                $part .= '_:_' . $labelSafe;
            }
            if ((int)$row['needs_confirmation'] === 1) {
                if (!isset($notesCaily[$pid])) {
                    $notesCaily[$pid] = [];
                }
                $notesCaily[$pid][] = $part;
            } elseif ((int)$row['needs_confirmation'] === 2) {
                if (!isset($notesGuis[$pid])) {
                    $notesGuis[$pid] = [];
                }
                $notesGuis[$pid][] = $part;
            }
        }

        $taskStats = [];
        $taskRows = $this->fetchAll(sprintf(
            "SELECT project_id,
                    COUNT(*) as task_count,
                    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_task_count
             FROM %stasks
             WHERE project_id IN (%s)
             GROUP BY project_id",
            DB_PREFIX,
            $idsList
        ));
        foreach ($taskRows as $row) {
            $taskStats[(int)$row['project_id']] = $row;
        }

        foreach ($data as &$project) {
            $pid = (int)$project['id'];
            $project['is_favorite'] = isset($favoriteSet[$pid]) ? 1 : 0;
            $project['assignment_id'] = isset($membersByProject[$pid]['member'])
                ? implode('|', $membersByProject[$pid]['member']) : '';
            $project['manager_id'] = isset($membersByProject[$pid]['manager'])
                ? implode('|', $membersByProject[$pid]['manager']) : '';
            $project['confirmation_notes_caily'] = isset($notesCaily[$pid])
                ? implode('_|_', $notesCaily[$pid]) : '';
            $project['confirmation_notes_guis'] = isset($notesGuis[$pid])
                ? implode('_|_', $notesGuis[$pid]) : '';
            if (isset($taskStats[$pid])) {
                $project['task_count'] = (int)$taskStats[$pid]['task_count'];
                $project['completed_task_count'] = (int)$taskStats[$pid]['completed_task_count'];
            } else {
                $project['task_count'] = 0;
                $project['completed_task_count'] = 0;
            }
        }
        unset($project);

        $this->attachOtherDeptNoukiList($data);
        $this->attachNamedDefaultTaskSummaries($data);
    }

    /**
     * Legacy field keys kept for older saved column layouts (省エネ 計算確認/申請代行).
     */
    private function getLegacyNamedDefaultTaskFieldMap() {
        return array(
            '計算確認' => 'keisan_kakunin_task',
            '申請代行' => 'shinsei_daikou_task',
        );
    }

    /**
     * Attach assignee / status / note for department default tasks with show_on_project.
     * Sets named_default_task_columns + named_default_task_summaries on each project.
     *
     * @param array $data List of project rows, or a single project assoc (has string key "id").
     */
    private function attachNamedDefaultTaskSummaries(array &$data) {
        if (empty($data)) {
            return;
        }

        $single = isset($data['id']) && !isset($data[0]);
        if ($single) {
            $list = array(&$data);
        } else {
            $list = array();
            foreach ($data as $i => $_) {
                $list[] = &$data[$i];
            }
            unset($_);
        }

        if (!class_exists('Department')) {
            require_once DIR_MODEL . 'department.php';
        }
        $departmentModel = new Department();
        $legacyFieldMap = $this->getLegacyNamedDefaultTaskFieldMap();

        $departmentIds = array();
        $projectIds = array();
        foreach ($list as $project) {
            $pid = isset($project['id']) ? (int)$project['id'] : 0;
            if ($pid > 0) {
                $projectIds[$pid] = true;
            }
            $did = isset($project['department_id']) ? (int)$project['department_id'] : 0;
            if ($did > 0) {
                $departmentIds[$did] = true;
            }
        }
        $projectIds = array_keys($projectIds);

        $columnsByDept = array();
        $allTitles = array();
        foreach (array_keys($departmentIds) as $did) {
            $defs = $departmentModel->getProjectDisplayDefaultTasks($did);
            $cols = array();
            foreach ($defs as $def) {
                $title = isset($def['title']) ? trim((string) $def['title']) : '';
                if ($title === '') {
                    continue;
                }
                $key = isset($def['column_key']) && $def['column_key'] !== ''
                    ? (string) $def['column_key']
                    : Department::namedDefaultTaskColumnKey($title);
                $cols[] = array(
                    'title' => $title,
                    'key' => $key,
                );
                $allTitles[$title] = true;
            }
            $columnsByDept[$did] = $cols;
        }

        foreach ($list as &$project) {
            $did = isset($project['department_id']) ? (int)$project['department_id'] : 0;
            $project['named_default_task_columns'] = isset($columnsByDept[$did])
                ? $columnsByDept[$did]
                : array();
            $project['named_default_task_summaries'] = array();
            foreach ($legacyFieldMap as $field) {
                if (!isset($project[$field])) {
                    $project[$field] = null;
                }
            }
        }
        unset($project);

        if (empty($projectIds) || empty($allTitles)) {
            return;
        }

        $escapedTitles = array();
        foreach (array_keys($allTitles) as $title) {
            $escapedTitles[] = "'" . $this->escape($title) . "'";
        }
        $idsList = implode(',', array_map('intval', $projectIds));
        $titleList = implode(',', $escapedTitles);

        $rows = $this->fetchAll(sprintf(
            "SELECT t.id, t.project_id, t.title, t.status, t.note, t.due_date, t.assigned_to
             FROM %stasks t
             WHERE t.project_id IN (%s)
               AND t.title IN (%s)
               AND (t.parent_id IS NULL OR t.parent_id = 0)
             ORDER BY t.project_id ASC, t.id ASC",
            DB_PREFIX,
            $idsList,
            $titleList
        ));
        if (empty($rows)) {
            return;
        }

        $byProjectTitle = array();
        $taskIds = array();
        foreach ($rows as $row) {
            $pid = (int)$row['project_id'];
            $title = (string)$row['title'];
            if (!isset($allTitles[$title])) {
                continue;
            }
            if (isset($byProjectTitle[$pid][$title])) {
                continue;
            }
            if (!isset($byProjectTitle[$pid])) {
                $byProjectTitle[$pid] = array();
            }
            $byProjectTitle[$pid][$title] = $row;
            $tid = (int)$row['id'];
            if ($tid > 0) {
                $taskIds[$tid] = true;
            }
        }

        $assigneeNamesByTask = array();
        $taskIdList = array_keys($taskIds);
        if (!empty($taskIdList)) {
            $ackRows = $this->fetchAll(sprintf(
                "SELECT ta.task_id, u.realname
                 FROM %stask_assignees ta
                 INNER JOIN %suser u ON u.id = ta.user_id
                 WHERE ta.task_id IN (%s)
                 ORDER BY ta.task_id ASC, ta.user_id ASC",
                DB_PREFIX,
                DB_PREFIX,
                implode(',', array_map('intval', $taskIdList))
            ));
            foreach ($ackRows as $ack) {
                $tid = (int)$ack['task_id'];
                $name = trim((string)($ack['realname'] ?? ''));
                if ($name === '') {
                    continue;
                }
                if (!isset($assigneeNamesByTask[$tid])) {
                    $assigneeNamesByTask[$tid] = array();
                }
                $assigneeNamesByTask[$tid][] = $name;
            }

            $needFallback = array();
            foreach ($taskIdList as $tid) {
                if (empty($assigneeNamesByTask[$tid])) {
                    $needFallback[$tid] = true;
                }
            }
            if (!empty($needFallback)) {
                $userIds = array();
                foreach ($byProjectTitle as $titlesMap) {
                    foreach ($titlesMap as $row) {
                        $tid = (int)$row['id'];
                        if (!isset($needFallback[$tid])) {
                            continue;
                        }
                        $raw = isset($row['assigned_to']) ? (string)$row['assigned_to'] : '';
                        foreach (preg_split('/\s*,\s*/', $raw) as $uid) {
                            $uid = (int)$uid;
                            if ($uid > 0) {
                                $userIds[$uid] = true;
                            }
                        }
                    }
                }
                $userNameById = array();
                if (!empty($userIds)) {
                    $userRows = $this->fetchAll(sprintf(
                        "SELECT id, realname FROM %suser WHERE id IN (%s)",
                        DB_PREFIX,
                        implode(',', array_map('intval', array_keys($userIds)))
                    ));
                    foreach ($userRows as $u) {
                        $userNameById[(int)$u['id']] = trim((string)($u['realname'] ?? ''));
                    }
                }
                foreach ($byProjectTitle as $titlesMap) {
                    foreach ($titlesMap as $row) {
                        $tid = (int)$row['id'];
                        if (!isset($needFallback[$tid])) {
                            continue;
                        }
                        $names = array();
                        $raw = isset($row['assigned_to']) ? (string)$row['assigned_to'] : '';
                        foreach (preg_split('/\s*,\s*/', $raw) as $uid) {
                            $uid = (int)$uid;
                            if ($uid > 0 && !empty($userNameById[$uid])) {
                                $names[] = $userNameById[$uid];
                            }
                        }
                        if (!empty($names)) {
                            $assigneeNamesByTask[$tid] = $names;
                        }
                    }
                }
            }
        }

        foreach ($list as &$project) {
            $pid = isset($project['id']) ? (int)$project['id'] : 0;
            $did = isset($project['department_id']) ? (int)$project['department_id'] : 0;
            $allowedTitles = array();
            if (isset($columnsByDept[$did])) {
                foreach ($columnsByDept[$did] as $col) {
                    $allowedTitles[$col['title']] = true;
                }
            }
            $summaries = array();
            if ($pid > 0 && !empty($byProjectTitle[$pid])) {
                foreach ($byProjectTitle[$pid] as $title => $row) {
                    if (!isset($allowedTitles[$title])) {
                        continue;
                    }
                    $tid = (int)$row['id'];
                    $names = isset($assigneeNamesByTask[$tid]) ? $assigneeNamesByTask[$tid] : array();
                    $dueDate = isset($row['due_date']) ? trim((string) $row['due_date']) : '';
                    if ($dueDate === '' || $dueDate === '0000-00-00' || $dueDate === '0000-00-00 00:00:00') {
                        $dueDate = '';
                    }
                    $summary = array(
                        'id' => $tid,
                        'title' => $title,
                        'status' => isset($row['status']) ? (string)$row['status'] : '',
                        'note' => isset($row['note']) ? (string)$row['note'] : '',
                        'due_date' => $dueDate,
                        'assignee_name' => implode(', ', $names),
                    );
                    $summaries[$title] = $summary;
                    if (isset($legacyFieldMap[$title])) {
                        $project[$legacyFieldMap[$title]] = $summary;
                    }
                }
            }
            $project['named_default_task_summaries'] = $summaries;
        }
        unset($project);
    }

    /**
     * For each list row: nearest deadlines of sibling projects under the same parent
     * that belong to other departments (他部署の納期). 完了 / キャンセル projects are listed too
     * (flagged by status); 削除 ones are not. Order: latest deadline first, like the 他部署の案件 popup.
     */
    private function attachOtherDeptNoukiList(array &$data) {
        if (empty($data)) {
            return;
        }
        $parentIds = [];
        foreach ($data as $project) {
            $ppid = isset($project['parent_project_id']) ? (int)$project['parent_project_id'] : 0;
            if ($ppid > 0) {
                $parentIds[$ppid] = true;
            }
        }
        if (empty($parentIds)) {
            foreach ($data as &$project) {
                $project['other_dept_nouki_list'] = [];
            }
            unset($project);
            return;
        }

        $idsList = implode(',', array_map('intval', array_keys($parentIds)));
        $sentinel = '9999-12-31 23:59:59';
        $rows = $this->fetchAll(sprintf(
            "SELECT parent_project_id, child_project_id, department_id, department_name, project_order_type, status, caily_nouki_status, guis_nouki_status, nearest_nouki
             FROM (
                 SELECT
                     p.parent_project_id,
                     p.id AS child_project_id,
                     p.department_id,
                     COALESCE(d.name, '') AS department_name,
                     COALESCE(p.project_order_type, '') AS project_order_type,
                     p.status,
                     COALESCE(p.caily_nouki_status, '') AS caily_nouki_status,
                     COALESCE(p.guis_nouki_status, '') AS guis_nouki_status,
                     LEAST(
                         COALESCE(CASE WHEN p.caily_nouki IS NOT NULL AND p.caily_nouki > '1970-01-01' THEN p.caily_nouki END, '%s'),
                         COALESCE(CASE WHEN p.guis_nouki IS NOT NULL AND p.guis_nouki > '1970-01-01' THEN p.guis_nouki END, '%s'),
                         COALESCE(CASE WHEN p.end_date IS NOT NULL AND p.end_date > '1970-01-01' THEN p.end_date END, '%s')
                     ) AS nearest_nouki
                 FROM %sprojects p
                 LEFT JOIN %sdepartments d ON d.id = p.department_id
                 WHERE p.parent_project_id IN (%s)
                   AND p.status <> 'deleted'
             ) t
             WHERE t.nearest_nouki < '%s'
             ORDER BY t.parent_project_id ASC, t.nearest_nouki DESC, t.child_project_id DESC",
            $sentinel,
            $sentinel,
            $sentinel,
            DB_PREFIX,
            DB_PREFIX,
            $idsList,
            $sentinel
        ));

        $byParent = [];
        foreach ($rows as $row) {
            $ppid = (int)$row['parent_project_id'];
            if (!isset($byParent[$ppid])) {
                $byParent[$ppid] = [];
            }
            $byParent[$ppid][] = [
                'deadline' => $row['nearest_nouki'] ?? null,
                'department_name' => trim((string)($row['department_name'] ?? '')),
                'department_id' => (int)($row['department_id'] ?? 0),
                'project_order_type' => trim((string)($row['project_order_type'] ?? '')),
                'project_id' => (int)($row['child_project_id'] ?? 0),
                'status' => (string)($row['status'] ?? ''),
                'caily_nouki_status' => (string)($row['caily_nouki_status'] ?? ''),
                'guis_nouki_status' => (string)($row['guis_nouki_status'] ?? ''),
            ];
        }

        foreach ($data as &$project) {
            $ppid = isset($project['parent_project_id']) ? (int)$project['parent_project_id'] : 0;
            $deptId = isset($project['department_id']) ? (int)$project['department_id'] : 0;
            $pid = (int)$project['id'];
            $list = [];
            if ($ppid > 0 && !empty($byParent[$ppid])) {
                foreach ($byParent[$ppid] as $item) {
                    if ((int)$item['project_id'] === $pid) {
                        continue;
                    }
                    if ($deptId > 0 && (int)$item['department_id'] === $deptId) {
                        continue;
                    }
                    $list[] = [
                        'deadline' => $item['deadline'],
                        'department_name' => $item['department_name'],
                        'project_order_type' => $item['project_order_type'],
                        'project_id' => $item['project_id'],
                        'status' => $item['status'],
                        'caily_nouki_status' => $item['caily_nouki_status'],
                        'guis_nouki_status' => $item['guis_nouki_status'],
                    ];
                }
            }
            $project['other_dept_nouki_list'] = $list;
        }
        unset($project);
    }

    private function attachProjectDetailAggregates(array &$project, $userId) {
        $projectId = (int)$project['id'];
        $userId = (int)$userId;
        if ($projectId <= 0) {
            return;
        }
        $stats = $this->fetchOne(sprintf(
            "SELECT
                (SELECT COUNT(*) FROM %stasks WHERE project_id = %d) as task_count,
                (SELECT COALESCE(SUM(COALESCE(pd.drawing_count, 1)), 0) FROM %sproject_drawings pd WHERE pd.project_id = %d) as drawing_count,
                (SELECT COUNT(*) FROM %sproject_members WHERE project_id = %d) as member_count,
                (SELECT 1 FROM %sproject_favorites f WHERE f.project_id = %d AND f.user_id = %d LIMIT 1) as is_favorite",
            DB_PREFIX,
            $projectId,
            DB_PREFIX,
            $projectId,
            DB_PREFIX,
            $projectId,
            DB_PREFIX,
            $projectId,
            $userId
        ));
        $project['task_count'] = (int)($stats['task_count'] ?? 0);
        $project['drawing_count'] = (int)($stats['drawing_count'] ?? 0);
        $project['member_count'] = (int)($stats['member_count'] ?? 0);
        $project['is_favorite'] = !empty($stats['is_favorite']) ? 1 : 0;
        $this->attachNamedDefaultTaskSummaries($project);
    }

    private function attachProjectMemberAggregates(array &$data) {
        if (empty($data)) {
            return;
        }
        $projectIds = array_values(array_unique(array_map('intval', array_column($data, 'id'))));
        $membersByProject = $this->fetchProjectMembersByProjectIds($projectIds);
        foreach ($data as &$project) {
            $pid = (int)$project['id'];
            $project['assignment_id'] = isset($membersByProject[$pid]['member'])
                ? implode('|', $membersByProject[$pid]['member']) : '';
            $project['manager_id'] = isset($membersByProject[$pid]['manager'])
                ? implode('|', $membersByProject[$pid]['manager']) : '';
        }
        unset($project);
    }

    function list() {
        $draw = isset($_GET['draw']) ? intval($_GET['draw']) : 1;
        $start = isset($_GET['start']) ? intval($_GET['start']) : 0;
        // DataTables sends length=-1 for 「すべて」
        $length = isset($_GET['length']) ? intval($_GET['length']) : 100;
        $search = isset($_GET['search']) ? $_GET['search'] : '';
        $user_id = $_SESSION['id'];
        $department_id = isset($_GET['department_id']) ? intval($_GET['department_id']) : 0;
        $canViewDirectorColumns = $department_id > 0
            ? $this->canUserViewProjectDirectorListColumns($department_id)
            : false;
        $directorColumnFields = array(
            'amount', 'estimate_date', 'estimate_status', 'invoice_date',
            'invoice_status', 'invoice_amount', 'payment_note',
            'estimate_application_amount', 'estimate_application_date', 'estimate_application_status',
            'estimate_design_amount', 'estimate_design_date', 'estimate_design_status',
            'invoice_application_amount', 'invoice_application_date', 'invoice_application_status',
            'invoice_design_amount', 'invoice_design_date', 'invoice_design_status',
        );
        $order_column = isset($_GET['order_column']) ? $_GET['order_column'] : 'end_date';
        if (!$canViewDirectorColumns && in_array($order_column, $directorColumnFields, true)) {
            $order_column = 'end_date';
        }
        $order_dir = isset($_GET['order_dir']) ? $_GET['order_dir'] : 'ASC';
        $statusParam = isset($_GET['status']) ? trim((string)$_GET['status']) : '';
        $statusKeys = ($statusParam !== '' && $statusParam !== 'all')
            ? array_values(array_filter(array_map('trim', explode(',', $statusParam))))
            : [];
        $allowedStatusKeys = array(
            'draft', 'open', 'confirming', 'quotation', 'contract',
            'waiting_documents', 'in_progress', 'calculation_completed', 'application_in_progress',
            'waiting_invoice', 'completed', 'paused', 'cancelled'
        );
        $statusKeys = array_values(array_intersect($statusKeys, $allowedStatusKeys));
        
        $whereArr = [];
        
        // Filter "My Projects" - show only projects where user is member or manager
        if (isset($_GET['my_projects']) && $_GET['my_projects'] == '1') {
            $whereArr[] = sprintf(
                "EXISTS (
                    SELECT 1 FROM " . DB_PREFIX . "project_members pm 
                    WHERE pm.project_id = p.id AND pm.user_id = %d AND pm.role IN ('member', 'manager')
                )",
                $user_id
            );
        }
        
        // Filter favorites only
        $favoritesOnly = isset($_GET['favorites_only']) && $_GET['favorites_only'] == '1';
        if ($favoritesOnly) {
            $whereArr[] = sprintf(
                "EXISTS (SELECT 1 FROM " . DB_PREFIX . "project_favorites f WHERE f.project_id = p.id AND f.user_id = %d)",
                $user_id
            );
        }

        if (isset($_GET['department_id'])) {
            $whereArr[] = sprintf("p.department_id = %d", intval($_GET['department_id']));
        }
        
        // Nếu có filterKeyword hoặc filterProjectId: mặc định chỉ tìm theo keyword/ID.
        // keepFiltersWithKeyword=1 → vẫn kết hợp các điều kiện filter khác (status, team, …).
        $hasKeyword = isset($_GET['filterKeyword']) && trim($_GET['filterKeyword']) !== '';
        $hasProjectId = !empty($_GET['filterProjectId']) && intval($_GET['filterProjectId']) > 0;
        $filterByIdOrKeyword = $hasKeyword || $hasProjectId;
        // Default ON: only explicit 0/false turns it off
        $keepFiltersWithKeyword = !(isset($_GET['keepFiltersWithKeyword']) && (
            $_GET['keepFiltersWithKeyword'] === '0'
            || $_GET['keepFiltersWithKeyword'] === 0
            || $_GET['keepFiltersWithKeyword'] === false
            || $_GET['keepFiltersWithKeyword'] === 'false'
        ));
        $keywordOnlyMode = $filterByIdOrKeyword && !$keepFiltersWithKeyword;
        $hasStatus = !empty($statusKeys);
        $showInactive = isset($_GET['showInactive']) && $_GET['showInactive'] == '1';
        $hasDateRangeFilter = $this->hasProjectDateFieldRangeFilter($_GET);
        
        // Filter by project ID (案件ID)
        if ($hasProjectId) {
            $whereArr[] = "p.id = " . intval($_GET['filterProjectId']);
        }
        if ($hasKeyword) {
            $whereArr[] = $this->buildKeywordFilterWhere($_GET['filterKeyword']);
        }
        
        if ($keywordOnlyMode) {
            // Status: khi filter theo ID hoặc keyword (không giữ điều kiện khác) thì chỉ ẩn deleted
            $whereArr[] = "p.status != 'deleted'";
        } else {
            // Status / advanced filters (kể cả khi có keyword nếu keepFiltersWithKeyword=1)
            if ($hasStatus) {
                $escapedStatuses = array_map(function($statusKey) {
                    return "'" . $this->escape($statusKey) . "'";
                }, $statusKeys);
                $whereArr[] = 'p.status IN (' . implode(',', $escapedStatuses) . ')';
            } else {
                $whereArr[] = "p.status != 'deleted'";
            }
            // --- Advanced Filters ---
            $hasStartMonth = isset($_GET['filterStartMonth']) && $_GET['filterStartMonth'] !== '';
            $hasEndMonth = isset($_GET['filterEndMonth']) && $_GET['filterEndMonth'] !== '';
            if ($hasStartMonth && $hasEndMonth) {
                // Convert to first day of start month and last day of end month
                $startMonth = $this->escape($_GET['filterStartMonth']);
                $endMonth = $this->escape($_GET['filterEndMonth']);
                $startDate = "$startMonth-01";
                // Calculate last day of end month
                $endDate = date('Y-m-t', strtotime($endMonth . '-01'));
                $whereArr[] = "(p.start_date <= '$endDate' AND p.end_date >= '$startDate')";
            } else if ($hasStartMonth) {
                $month = $this->escape($_GET['filterStartMonth']);
                $whereArr[] = "DATE_FORMAT(p.start_date, '%Y-%m') = '$month'";
            } else if ($hasEndMonth) {
                $month = $this->escape($_GET['filterEndMonth']);
                $whereArr[] = "DATE_FORMAT(p.end_date, '%Y-%m') = '$month'";
            }
            if ($canViewDirectorColumns) {
                if (isset($_GET['filterEstimateMonth']) && $_GET['filterEstimateMonth'] !== '') {
                    $month = $this->escape($_GET['filterEstimateMonth']);
                    $whereArr[] = "DATE_FORMAT(COALESCE(p.estimate_application_date, p.estimate_design_date, p.estimate_date), '%Y-%m') = '$month'";
                }
                if (isset($_GET['filterInvoiceMonth']) && $_GET['filterInvoiceMonth'] !== '') {
                    $month = $this->escape($_GET['filterInvoiceMonth']);
                    $whereArr[] = "DATE_FORMAT(COALESCE(p.invoice_application_date, p.invoice_design_date, p.invoice_date), '%Y-%m') = '$month'";
                }
                if (isset($_GET['filterBusinessDocumentStatus']) && $_GET['filterBusinessDocumentStatus'] !== '') {
                    $bdFilter = (string)$_GET['filterBusinessDocumentStatus'];
                    // Include 省エネ split statuses (OR) alongside legacy single status
                    if ($bdFilter === '未見積') {
                        $whereArr[] = "(COALESCE(NULLIF(TRIM(p.estimate_status), ''), '未発行') = '未発行'
                            AND COALESCE(NULLIF(TRIM(p.estimate_application_status), ''), '未発行') = '未発行'
                            AND COALESCE(NULLIF(TRIM(p.estimate_design_status), ''), '未発行') = '未発行')";
                    } elseif ($bdFilter === '見積作成中') {
                        $whereArr[] = "(p.estimate_status = '見積作成中'
                            OR p.estimate_application_status = '見積作成中'
                            OR p.estimate_design_status = '見積作成中')";
                    } elseif ($bdFilter === '見積済') {
                        $whereArr[] = "(p.estimate_status IN ('発行済', '発行済み')
                            OR p.estimate_application_status IN ('発行済', '発行済み')
                            OR p.estimate_design_status IN ('発行済', '発行済み'))";
                    } elseif ($bdFilter === '未請求') {
                        $whereArr[] = "(COALESCE(NULLIF(TRIM(p.invoice_status), ''), '未発行') = '未発行'
                            AND COALESCE(NULLIF(TRIM(p.invoice_application_status), ''), '未発行') = '未発行'
                            AND COALESCE(NULLIF(TRIM(p.invoice_design_status), ''), '未発行') = '未発行')";
                    } elseif ($bdFilter === '請求準備') {
                        $whereArr[] = "(p.invoice_status = '請求準備'
                            OR p.invoice_application_status = '請求準備'
                            OR p.invoice_design_status = '請求準備')";
                    } elseif ($bdFilter === '請求済') {
                        $whereArr[] = "(p.invoice_status IN ('発行済', '発行済み')
                            OR p.invoice_application_status IN ('発行済', '発行済み')
                            OR p.invoice_design_status IN ('発行済', '発行済み'))";
                    } elseif ($bdFilter === '無償' || $bdFilter === '見積無償' || $bdFilter === '請求無償') {
                        $whereArr[] = "(p.estimate_status = '無償' OR p.invoice_status = '無償'
                            OR p.estimate_application_status IN ('無償', '対象外') OR p.estimate_design_status IN ('無償', '対象外')
                            OR p.invoice_application_status IN ('無償', '対象外') OR p.invoice_design_status IN ('無償', '対象外'))";
                    } elseif ($bdFilter === '対象外') {
                        $whereArr[] = "(p.estimate_application_status = '対象外' OR p.estimate_design_status = '対象外'
                            OR p.invoice_application_status = '対象外' OR p.invoice_design_status = '対象外')";
                    }
                }
            }
            if (isset($_GET['filterDeliveryStatus']) && $_GET['filterDeliveryStatus'] !== '') {
                $deliveryStatus = (string)$_GET['filterDeliveryStatus'];
                if ($deliveryStatus === '納品済み') {
                    $whereArr[] = "(p.caily_nouki_status LIKE '%納品済み%' OR p.guis_nouki_status LIKE '%納品済み%')";
                } elseif ($deliveryStatus === '未納品') {
                    $whereArr[] = "(COALESCE(p.caily_nouki_status, '') NOT LIKE '%納品済み%' AND COALESCE(p.guis_nouki_status, '') NOT LIKE '%納品済み%')";
                }
            }
            if (isset($_GET['filterYoteiMonth']) && $_GET['filterYoteiMonth'] !== ''
                && preg_match('/^\d{4}-\d{2}$/', (string)$_GET['filterYoteiMonth'])) {
                $yoteiMonth = $this->escape($_GET['filterYoteiMonth']);
                $whereArr[] = "(
                    p.yotei IS NOT NULL AND TRIM(p.yotei) != ''
                    AND JSON_UNQUOTE(JSON_EXTRACT(p.yotei, '$.from_month')) <= '{$yoteiMonth}'
                    AND (
                        JSON_EXTRACT(p.yotei, '$.to_month') IS NULL
                        OR JSON_UNQUOTE(JSON_EXTRACT(p.yotei, '$.to_month')) = ''
                        OR JSON_UNQUOTE(JSON_EXTRACT(p.yotei, '$.to_month')) = 'null'
                        OR JSON_UNQUOTE(JSON_EXTRACT(p.yotei, '$.to_month')) >= '{$yoteiMonth}'
                    )
                )";
            }
            if (isset($_GET['filterPriority']) && $_GET['filterPriority'] !== '') {
                $priority = $this->escape($_GET['filterPriority']);
                $whereArr[] = "p.priority = '$priority'";
            }
            if (isset($_GET['filterProgress']) && $_GET['filterProgress'] !== '') {
                $progress = $_GET['filterProgress'];
                if ($progress === '100') {
                    $whereArr[] = "p.progress = 100";
                } else if ($progress === '0-50') {
                    $whereArr[] = "p.progress >= 0 AND p.progress <= 50";
                } else if ($progress === '51-99') {
                    $whereArr[] = "p.progress >= 51 AND p.progress <= 99";
                }
            }
            if (isset($_GET['filterTimeLeft']) && $_GET['filterTimeLeft'] !== '') {
                $val = $_GET['filterTimeLeft'];
                if ($val === 'overdue') {
                    $whereArr[] = "p.end_date < NOW() AND p.status NOT IN ('completed', 'cancelled', 'deleted')";
                } else if (is_numeric($val)) {
                    $whereArr[] = "p.end_date >= NOW() AND p.end_date <= DATE_ADD(NOW(), INTERVAL ".$this->quote($val)." DAY) AND p.status NOT IN ('completed', 'cancelled', 'deleted')";
                }
            }
            // Date field + range filter (replaces 本日フィルター; legacy filterToday still supported)
            $this->appendProjectDateFieldRangeFilter($whereArr, $_GET);
            // Filter by project_order_type (契約図 / 新規 / 修正 / その他)
            if (isset($_GET['filterProjectOrderType']) && $_GET['filterProjectOrderType'] !== '') {
                $type = $_GET['filterProjectOrderType'];
                if ($type === 'contract') {
                    $whereArr[] = "p.project_order_type LIKE '%契約図%'";
                } elseif ($type === 'new') {
                    // 新規: chứa 実施図 hoặc 新規, nhưng KHÔNG chứa 修正 (loại các case như '新規修正')
                    $whereArr[] = "((p.project_order_type LIKE '%実施図%' OR p.project_order_type LIKE '%新規%') 
                        AND p.project_order_type NOT LIKE '%修正%')";
                } elseif ($type === 'edit') {
                    $whereArr[] = "p.project_order_type LIKE '%修正%'";
                } elseif ($type === 'other') {
                    $whereArr[] = "(p.project_order_type IS NOT NULL AND p.project_order_type != '' 
                        AND p.project_order_type NOT LIKE '%契約図%' 
                        AND p.project_order_type NOT LIKE '%実施図%' 
                        AND p.project_order_type NOT LIKE '%新規%' 
                        AND p.project_order_type NOT LIKE '%修正%')";
                }
            }
            // Filter by team (teams column chứa id team, dạng comma-separated; hỗ trợ nhiều team)
            if (isset($_GET['filterTeam']) && $_GET['filterTeam'] !== '') {
                $this->appendTeamFilterWhere($whereArr, $_GET['filterTeam']);
            }
            // Filter by company (大東 / 東建 / 他社, or any text typed in the filter)
            if (isset($_GET['filterCompany']) && $_GET['filterCompany'] !== '') {
                $this->appendCompanyFilterWhere($whereArr, $_GET['filterCompany']);
            }
            // Filter by tantou (担当: CAILY / GUIS)
            if (isset($_GET['filterTantou']) && $_GET['filterTantou'] !== '') {
                $tantou = $this->escape($_GET['filterTantou']);
                $whereArr[] = "p.tantou = '".$tantou."'";
            }
            // Filter by 担当者: the user is a member or manager of the project (user id)
            $this->appendAssigneeFilterWhere($whereArr, $_GET['filterAssignee'] ?? '');
            // Filter projects without start_date or end_date
            if (isset($_GET['filterNoDates']) && $_GET['filterNoDates'] === '1') {
                $whereArr[] = "(p.start_date IS NULL OR p.end_date IS NULL)";
            }
            // Điều kiện mặc định: nếu không có status và không bật showInactive thì chỉ hiển thị active.
            // Date-range search (e.g. CAILY納期 last month) includes completed/cancelled like keyword search.
            if (!$hasStatus && !$showInactive && !$hasDateRangeFilter) {
                $whereArr[] = "p.status NOT IN ('completed', 'cancelled', 'deleted')";
            }
            
            // if($status != 'cancelled') {
            //    // Mặc định không hiển thị những dự án có is_kadai = 1, trừ khi showKadai = 1
            //     // $showKadai = isset($_GET['showKadai']) && $_GET['showKadai'] == '1';
            //     // if (!$showKadai) {
            //     //     $whereArr[] = "p.is_kadai != 1";
            //     // }
            // }
            
        }

        $where = implode(" AND ", $whereArr);
        if (!empty($where)) {
            $where = " WHERE " . $where;
        }

        // Sắp xếp ưu tiên nếu showInactive=1
        $orderBy = '';
        
        // Sắp xếp status theo thứ tự giống JS: draft, open, confirming, quotation, contract, waiting_documents, in_progress, waiting_invoice, completed, paused, cancelled
        // sortByStatus mặc định bật; truyền sortByStatus=0 để tắt
        $sortByStatus = !(isset($_GET['sortByStatus']) && (
            $_GET['sortByStatus'] === '0'
            || $_GET['sortByStatus'] === 'false'
            || $_GET['sortByStatus'] === false
        ));
        $statusOrder = "CASE p.status 
            WHEN 'draft' THEN 1 
            WHEN 'open' THEN 2 
            WHEN 'confirming' THEN 3 
            WHEN 'quotation' THEN 4 
            WHEN 'contract' THEN 5 
            WHEN 'waiting_documents' THEN 6 
            WHEN 'in_progress' THEN 7 
            WHEN 'calculation_completed' THEN 8 
            WHEN 'application_in_progress' THEN 9 
            WHEN 'waiting_invoice' THEN 10 
            WHEN 'completed' THEN 11 
            WHEN 'paused' THEN 12 
            WHEN 'cancelled' THEN 13 
            ELSE 14 
        END";
        
        $order_dir = strtoupper($order_dir) === 'DESC' ? 'DESC' : 'ASC';
        $orderExpr = $this->resolveProjectListOrderExpression($order_column, $user_id);
        if ($order_column === 'status') {
            $orderBy = sprintf('ORDER BY %s %s', $statusOrder, $order_dir);
        } elseif ($sortByStatus) {
            // ステータス順 → null/empty cuối → start_date, end_date ASC
            $orderBy = $this->buildProjectListOrderByNullsLast($orderExpr, $order_dir, $statusOrder . ' ASC');
        } else {
            // ステータス順オフ: giá trị NULL/rỗng của cột đang sort luôn nằm cuối
            $orderBy = $this->buildProjectListOrderByNullsLast($orderExpr, $order_dir);
        }
        
        if (isset($_GET['showInactive']) && $_GET['showInactive'] == '1') {
            // Active lên trước, sau đó mới completed/cancelled/deleted, rồi mới sắp xếp end_date, status
            $orderBy .= ", (CASE WHEN p.status IN ('completed','cancelled','deleted') THEN 1 ELSE 0 END) ASC, p.end_date ASC";
        }

        $listJoins = $this->getProjectListCustomerJoinSql() . "\n            " . $this->getProjectListGuisUserJoinSql();

        // Get total records count
        $totalQuery = "SELECT COUNT(*) as count FROM {$this->table} p
        JOIN " . DB_PREFIX . "departments d ON p.department_id = d.id
        LEFT JOIN " . DB_PREFIX . "parent_projects pp ON p.parent_project_id = pp.id
        " . $listJoins . "
        " . $where;
        $totalRecords = $this->fetchOne($totalQuery)['count'];
        $filteredRecords = $totalRecords;

        // Get data for current page (length < 0 = DataTables 「すべて」)
        $limitSql = ($length < 0)
            ? ''
            : sprintf(' LIMIT %d, %d', max(0, $start), max(1, $length));
        $query = sprintf(
            "SELECT p.*, d.name as department_name,
            %s as effective_company_name,
            %s as effective_contact_name,
            %s as parent_branch_name,
            %s as effective_customer_id,
            %s as has_own_customer,
            pp.customer_id as parent_customer_id,
            pp.branch_name as parent_project_branch_name,
            NULLIF(TRIM(pc.branch), '') as project_branch_name,
            %s as customer_name,
            CASE WHEN pc.id IS NOT NULL THEN pc.category_id ELSE pp_c.category_id END as category_id,
            pp.company_name as parent_company_name, pp.contact_name as parent_contact_name, pp.construction_number as parent_construction_number,
            pp.scale as parent_scale, pp.type1 as parent_type1, pp.type2 as parent_type2, pp.type3 as parent_type3,
            pp.features as parent_features,
            p.application_review_agency as parent_application_review_agency,
            p.bels_zeh_grade as parent_bels_zeh_grade,
            pp.requests as parent_requests,
            gu.realname as parent_guis_receiver
            FROM {$this->table} p
            JOIN " . DB_PREFIX . "departments d ON p.department_id = d.id
            LEFT JOIN " . DB_PREFIX . "parent_projects pp ON p.parent_project_id = pp.id
            " . $listJoins . "
            %s
            %s
            %s",
            $this->sqlEffectiveCompanyName(),
            $this->sqlEffectiveContactName(),
            $this->sqlEffectiveBranchName(),
            $this->sqlEffectiveCustomerId(),
            $this->sqlHasOwnCustomer(),
            $this->sqlEffectiveCustomerName(),
            $where,
            $orderBy,
            $limitSql
        );

        $data = $this->fetchAll($query);
        $this->attachProjectListAggregates($data, $user_id);
        
        // Set default quotation status for projects without quotations
        foreach ($data as &$project) {
            if (empty($project['quotation_status'])) {
                $project['quotation_status'] = '未発行';
            }
            $project['yotei'] = $this->parseYoteiField(isset($project['yotei']) ? $project['yotei'] : null);
        }
        unset($project);

        // Notes by display_column for each project (để hiển thị note dưới ô cột tương ứng)
        $projectIds = array_filter(array_column($data, 'id'));
        $notesByProject = [];
        if (!empty($projectIds)) {
            $idsList = implode(',', array_map('intval', $projectIds));
            $notesTable = DB_PREFIX . 'project_notes';
            $boardTable = DB_PREFIX . 'project_note_user_board';
            $selfUid = $this->quote(isset($_SESSION['userid']) ? (string)$_SESSION['userid'] : '');
            $notesRows = $this->fetchAll(
                "SELECT n.project_id, n.display_column, n.id, n.content, n.is_important, n.label, n.sort_order, n.visibility, n.bg_color,
                        COALESCE(ub.pinned_self, 0) AS is_pinned_self
                 FROM {$notesTable} n
                 LEFT JOIN {$boardTable} ub ON ub.note_id = n.id AND ub.user_id = '{$selfUid}'
                 WHERE n.project_id IN ({$idsList}) AND n.display_column IS NOT NULL AND TRIM(n.display_column) != ''
                   AND " . $this->noteVisibilitySql('n') . "
                 ORDER BY n.is_important DESC, n.sort_order ASC, n.created_at DESC"
            );
            require_once dirname(__FILE__) . '/projectnote.php';
            $noteBoard = new ProjectNote();
            $this->sortNotesByBoardRank($notesRows, $noteBoard->boardRanksForProjects($projectIds));
            unset($noteBoard);
            foreach ($notesRows as $nr) {
                $pid = (int) $nr['project_id'];
                $col = trim((string) ($nr['display_column'] ?? ''));
                if ($col === '') continue;
                if (!isset($notesByProject[$pid])) $notesByProject[$pid] = [];
                if (!isset($notesByProject[$pid][$col])) $notesByProject[$pid][$col] = [];
                $notesByProject[$pid][$col][] = [
                    'id' => $nr['id'],
                    'content' => $nr['content'] ?? '',
                    'is_important' => $nr['is_important'] ?? 0,
                    'is_pinned_self' => isset($nr['is_pinned_self']) ? intval($nr['is_pinned_self']) : 0,
                    'label' => isset($nr['label']) ? (string) $nr['label'] : '',
                    'visibility' => isset($nr['visibility']) ? (string) $nr['visibility'] : 'all',
                    'bg_color' => isset($nr['bg_color']) ? (string) $nr['bg_color'] : '',
                ];
            }
        }
        foreach ($data as &$project) {
            $project['notes_by_display_column'] = isset($notesByProject[$project['id']]) ? $notesByProject[$project['id']] : [];
            if (!$canViewDirectorColumns) {
                foreach ($directorColumnFields as $field) {
                    unset($project[$field]);
                }
            }
        }
        unset($project);

        $this->slimProjectListPayload($data);

        return array(
            'draw' => $draw,
            'recordsTotal' => $totalRecords,
            'recordsFiltered' => $filteredRecords,
            'data' => $data
        );
    }
    
    function list_kadai() {
        $whereArr = [];

        $department_id = isset($_GET['department_id']) ? intval($_GET['department_id']) : null;
        
        // Add permission check
        $user_id = $_SESSION['userid'];
        // $managerIds = $this->getDepartmentManagers($department_id);

        // if($_SESSION['authority'] != 'administrator' && !in_array($user_id, $managerIds)){
        //     return array(
        //         'status' => 'error',
        //         'message' => '権限がありません'
        //     );
        // }

        
        // Only show kadai projects
        $whereArr[] = "p.is_kadai = 1";
        
        // Exclude deleted and cancelled projects
        $whereArr[] = "p.status NOT IN ('deleted', 'cancelled')";

        // If department_id is set, add the department_id to the where clause
        if ($department_id) {
            $whereArr[] = sprintf("p.department_id = %d", $department_id);
        }
        
        $where = implode(" AND ", $whereArr);
        if (!empty($where)) {
            $where = " WHERE " . $where;
        }
        
        // Get data for kadai projects
        $query = sprintf(
            "SELECT p.*, d.name as department_name,
            c.name as contact_name, c.company_name, c.category_id as category_id, c.branch as branch_name,
            CONCAT(c.name, ' ', c.title) as customer_name,
            pp.company_name as parent_company_name, pp.contact_name as parent_contact_name
            FROM {$this->table} p 
            JOIN " . DB_PREFIX . "departments d ON p.department_id = d.id
            LEFT JOIN " . DB_PREFIX . "parent_projects pp ON p.parent_project_id = pp.id
            " . $this->getProjectCustomerJoinSql() . "
            %s
            ORDER BY p.created_at DESC
            LIMIT 2000",
            $where
        );
        
        $data = $this->fetchAll($query);
        
        return array(
            'status' => 'success',
            'data' => $data
        );
    }

    function listForGantt() {
        $whereArr = [];
        $user_id = $_SESSION['id'];
        $myProjects = isset($_GET['my_projects']) && $_GET['my_projects'] == '1';
        // Filter "私の案件" — same as list(): only projects where user is member or manager
        if ($myProjects) {
            $whereArr[] = sprintf(
                "EXISTS (
                    SELECT 1 FROM " . DB_PREFIX . "project_members pm 
                    WHERE pm.project_id = p.id AND pm.user_id = %d AND pm.role IN ('member', 'manager')
                )",
                $user_id
            );
        }
        if (isset($_GET['department_id'])) {
            $whereArr[] = sprintf("p.department_id = %d", intval($_GET['department_id']));
        }
        // Filter by team_id if provided
        if (isset($_GET['team_id']) && $_GET['team_id'] !== '') {
            $team_id = intval($_GET['team_id']);
            $whereArr[] = sprintf("FIND_IN_SET(%d, p.teams) > 0", $team_id);
        }
        $hasKeyword = isset($_GET['filterKeyword']) && trim($_GET['filterKeyword']) !== '';
        $hasProjectId = !empty($_GET['filterProjectId']) && intval($_GET['filterProjectId']) > 0;
        $filterByIdOrKeyword = $hasKeyword || $hasProjectId;

        // Status: khi filter theo ID hoặc keyword thì chỉ ẩn deleted, không áp dụng status dropdown và showInactive
        if ($filterByIdOrKeyword) {
            $whereArr[] = "p.status != 'deleted'";
        } else {
            $showInactive = isset($_GET['showInactive']) && $_GET['showInactive'] === '1';
            $statusParam = isset($_GET['status']) ? trim((string)$_GET['status']) : '';
            $statusKeys = ($statusParam !== '' && $statusParam !== 'all' && $statusParam !== 'active')
                ? array_values(array_filter(array_map('trim', explode(',', $statusParam))))
                : [];
            $allowedStatusKeys = array(
                'draft', 'open', 'confirming', 'quotation', 'contract',
                'waiting_documents', 'in_progress', 'calculation_completed', 'application_in_progress',
                'waiting_invoice', 'completed', 'paused', 'cancelled'
            );
            $statusKeys = array_values(array_intersect($statusKeys, $allowedStatusKeys));

            if (!empty($statusKeys)) {
                $escapedStatuses = array_map(function($statusKey) {
                    return "'" . $this->escape($statusKey) . "'";
                }, $statusKeys);
                $whereArr[] = 'p.status IN (' . implode(',', $escapedStatuses) . ')';
            } else if ($statusParam === 'active') {
                $whereArr[] = "p.status NOT IN ('deleted', 'draft', 'completed', 'cancelled')";
            } else if ($showInactive) {
                $whereArr[] = "p.status != 'deleted'";
            } else {
                $whereArr[] = "p.status NOT IN ('deleted','completed','cancelled')";
            }
        }
        // Filter by project ID (案件ID)
        if ($hasProjectId) {
            $whereArr[] = "p.id = " . intval($_GET['filterProjectId']);
        }
        // Khi filter theo ID hoặc keyword: chỉ áp dụng điều kiện keyword (nếu có), bỏ qua các filter nâng cao khác
        if ($filterByIdOrKeyword) {
            if ($hasKeyword) {
                $whereArr[] = $this->buildKeywordFilterWhere($_GET['filterKeyword']);
            }
        } else {
            if (isset($_GET['filterPriority']) && $_GET['filterPriority'] !== '') {
                $priority = $this->escape($_GET['filterPriority']);
                $whereArr[] = "p.priority = '$priority'";
            }
            if (isset($_GET['filterProgress']) && $_GET['filterProgress'] !== '') {
                $progress = $_GET['filterProgress'];
                if ($progress === '100') {
                    $whereArr[] = "p.progress = 100";
                } else if ($progress === '0-50') {
                    $whereArr[] = "p.progress >= 0 AND p.progress <= 50";
                } else if ($progress === '51-99') {
                    $whereArr[] = "p.progress >= 51 AND p.progress <= 99";
                }
            }
            if (isset($_GET['filterTimeLeft']) && $_GET['filterTimeLeft'] !== '') {
                $val = $_GET['filterTimeLeft'];
                if ($val === 'overdue') {
                    $whereArr[] = "p.end_date < NOW() AND p.status NOT IN ('completed', 'cancelled', 'deleted')";
                } else if (is_numeric($val)) {
                    $whereArr[] = "p.end_date >= NOW() AND p.end_date <= DATE_ADD(NOW(), INTERVAL ".$this->quote($val)." DAY) AND p.status NOT IN ('completed', 'cancelled', 'deleted')";
                }
            }
            // Filter by project_order_type (契約図 / 新規 / 修正 / その他)
            if (isset($_GET['filterProjectOrderType']) && $_GET['filterProjectOrderType'] !== '') {
                $type = $_GET['filterProjectOrderType'];
                if ($type === 'contract') {
                    $whereArr[] = "p.project_order_type LIKE '%契約図%'";
                } elseif ($type === 'new') {
                    $whereArr[] = "((p.project_order_type LIKE '%実施図%' OR p.project_order_type LIKE '%新規%') 
                        AND p.project_order_type NOT LIKE '%修正%')";
                } elseif ($type === 'edit') {
                    $whereArr[] = "p.project_order_type LIKE '%修正%'";
                } elseif ($type === 'other') {
                    $whereArr[] = "(p.project_order_type IS NOT NULL AND p.project_order_type != '' 
                        AND p.project_order_type NOT LIKE '%契約図%' 
                        AND p.project_order_type NOT LIKE '%実施図%' 
                        AND p.project_order_type NOT LIKE '%新規%' 
                        AND p.project_order_type NOT LIKE '%修正%')";
                }
            }
            // Filter by team (teams column chứa id team, dạng comma-separated) - advanced filter
            if (isset($_GET['filterTeam']) && $_GET['filterTeam'] !== '') {
                $this->appendTeamFilterWhere($whereArr, $_GET['filterTeam']);
            }
            // Filter by company (大東 / 東建 / 他社, or any text typed in the filter)
            if (isset($_GET['filterCompany']) && $_GET['filterCompany'] !== '') {
                $this->appendCompanyFilterWhere($whereArr, $_GET['filterCompany']);
            }
            // Filter by tantou (担当: CAILY / GUIS)
            if (isset($_GET['filterTantou']) && $_GET['filterTantou'] !== '') {
                $tantou = $this->escape($_GET['filterTantou']);
                $whereArr[] = "p.tantou = '".$tantou."'";
            }
            // Filter by 担当者: the user is a member or manager of the project (user id)
            $this->appendAssigneeFilterWhere($whereArr, $_GET['filterAssignee'] ?? '');
            // 省エネ 日付検索: the gantt only offers the 期限 of the default tasks (task_due:<title>)
            if (strpos(trim((string)($_GET['filterDateField'] ?? '')), 'task_due:') === 0) {
                $this->appendProjectDateFieldRangeFilter($whereArr, $_GET);
            }
            // Filter projects without start_date or end_date
            if (isset($_GET['filterNoDates']) && $_GET['filterNoDates'] === '1') {
                $whereArr[] = "(p.start_date IS NULL OR p.end_date IS NULL)";
            }
            if (isset($_GET['filterDeliveryStatus']) && $_GET['filterDeliveryStatus'] !== '') {
                $deliveryStatus = (string)$_GET['filterDeliveryStatus'];
                if ($deliveryStatus === '納品済み') {
                    $whereArr[] = "(p.caily_nouki_status LIKE '%納品済み%' OR p.guis_nouki_status LIKE '%納品済み%')";
                } elseif ($deliveryStatus === '未納品') {
                    $whereArr[] = "(COALESCE(p.caily_nouki_status, '') NOT LIKE '%納品済み%' AND COALESCE(p.guis_nouki_status, '') NOT LIKE '%納品済み%')";
                }
            }
            if (isset($_GET['filterYoteiMonth']) && $_GET['filterYoteiMonth'] !== ''
                && preg_match('/^\d{4}-\d{2}$/', (string)$_GET['filterYoteiMonth'])) {
                $yoteiMonth = $this->escape($_GET['filterYoteiMonth']);
                $whereArr[] = "(
                    p.yotei IS NOT NULL AND TRIM(p.yotei) != ''
                    AND JSON_UNQUOTE(JSON_EXTRACT(p.yotei, '$.from_month')) <= '{$yoteiMonth}'
                    AND (
                        JSON_EXTRACT(p.yotei, '$.to_month') IS NULL
                        OR JSON_UNQUOTE(JSON_EXTRACT(p.yotei, '$.to_month')) = ''
                        OR JSON_UNQUOTE(JSON_EXTRACT(p.yotei, '$.to_month')) = 'null'
                        OR JSON_UNQUOTE(JSON_EXTRACT(p.yotei, '$.to_month')) >= '{$yoteiMonth}'
                    )
                )";
            }
        }
        // 表示期間: chỉ lấy dự án giao với khoảng gantt_start_date ~ gantt_end_date (hoặc 期間未定)
        if (!empty($_GET['gantt_start_date']) && !empty($_GET['gantt_end_date'])) {
            $gantt_start = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['gantt_start_date']) ? $_GET['gantt_start_date'] : null;
            $gantt_end   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['gantt_end_date'])   ? $_GET['gantt_end_date']   : null;
            if ($gantt_start && $gantt_end) {
                $gs = "'" . $this->quote($gantt_start) . "'";
                $ge = "'" . $this->quote($gantt_end) . "'";
                $whereArr[] = "(
                    (p.start_date IS NOT NULL AND p.end_date IS NOT NULL AND DATE(p.start_date) <= $ge AND DATE(p.end_date) >= $gs)
                    OR (p.start_date IS NOT NULL AND p.end_date IS NULL AND DATE(p.start_date) <= $ge)
                    OR (p.start_date IS NULL AND p.end_date IS NOT NULL AND DATE(p.end_date) >= $gs)
                    OR (p.start_date IS NULL AND p.end_date IS NULL)
                )";
            }
        }
        $where = implode(" AND ", $whereArr);
        if (!empty($where)) {
            $where = " WHERE " . $where;
        }
        $department_id = isset($_GET['department_id']) ? intval($_GET['department_id']) : 0;
        $canViewDirectorColumns = $department_id > 0
            ? $this->canUserViewProjectDirectorListColumns($department_id)
            : false;
        $directorColumnFields = array(
            'amount', 'estimate_date', 'estimate_status', 'invoice_date',
            'invoice_status', 'invoice_amount', 'payment_note',
            'estimate_application_amount', 'estimate_application_date', 'estimate_application_status',
            'estimate_design_amount', 'estimate_design_date', 'estimate_design_status',
            'invoice_application_amount', 'invoice_application_date', 'invoice_application_status',
            'invoice_design_amount', 'invoice_design_date', 'invoice_design_status',
        );
        $order_column = isset($_GET['order_column']) ? $_GET['order_column'] : 'end_date';
        if (!$canViewDirectorColumns && in_array($order_column, $directorColumnFields, true)) {
            $order_column = 'end_date';
        }
        $order_dir = isset($_GET['order_dir']) ? $_GET['order_dir'] : 'ASC';
        $sortByStatus = !(isset($_GET['sortByStatus']) && (
            $_GET['sortByStatus'] === '0'
            || $_GET['sortByStatus'] === 'false'
            || $_GET['sortByStatus'] === false
        ));
        $statusOrder = "CASE p.status 
            WHEN 'draft' THEN 1 
            WHEN 'open' THEN 2 
            WHEN 'confirming' THEN 3 
            WHEN 'quotation' THEN 4 
            WHEN 'contract' THEN 5 
            WHEN 'waiting_documents' THEN 6 
            WHEN 'in_progress' THEN 7 
            WHEN 'calculation_completed' THEN 8 
            WHEN 'application_in_progress' THEN 9 
            WHEN 'waiting_invoice' THEN 10 
            WHEN 'completed' THEN 11 
            WHEN 'paused' THEN 12 
            WHEN 'cancelled' THEN 13 
            ELSE 14 
        END";
        $order_dir = strtoupper($order_dir) === 'DESC' ? 'DESC' : 'ASC';
        $orderExpr = $this->resolveProjectListOrderExpression($order_column, $user_id);
        if ($order_column === 'status') {
            $orderBy = sprintf('ORDER BY %s %s', $statusOrder, $order_dir);
        } elseif ($sortByStatus) {
            $orderBy = $this->buildProjectListOrderByNullsLast($orderExpr, $order_dir, $statusOrder . ' ASC');
        } else {
            $orderBy = $this->buildProjectListOrderByNullsLast($orderExpr, $order_dir);
        }
        $showInactiveForOrder = isset($_GET['showInactive']) && $_GET['showInactive'] === '1';
        if ($showInactiveForOrder) {
            $orderBy .= ", (CASE WHEN p.status IN ('completed','cancelled','deleted') THEN 1 ELSE 0 END) ASC, p.end_date ASC";
        }
        if (!isset($_GET['order_column']) || trim((string)$_GET['order_column']) === '') {
            $orderBy .= ', p.created_at DESC';
        }
        $listJoins = $this->getProjectListCustomerJoinSql();
        $ganttLimit = 3000;
        $query = sprintf(
            "SELECT p.*, d.name as department_name,
            %s as branch_name,
            %s as contact_name,
            %s as company_name,
            COALESCE(pc.category_id, pp_c.category_id) as category_id,
            %s as customer_name,
            CONCAT_WS(' ', NULLIF(pp.type1, ''), NULLIF(pp.type2, '')) as building_type,
            pp.scale as building_size,
            pp.construction_number as construction_number
            FROM {$this->table} p 
            LEFT JOIN " . DB_PREFIX . "departments d ON p.department_id = d.id
            LEFT JOIN " . DB_PREFIX . "parent_projects pp ON p.parent_project_id = pp.id
            " . $listJoins . "
            %s
            %s
            LIMIT %d",
            $this->sqlEffectiveBranchName(),
            $this->sqlEffectiveContactName(),
            $this->sqlEffectiveCompanyName(),
            $this->sqlEffectiveCustomerName(),
            $where,
            $orderBy,
            $ganttLimit
        );
        $data = $this->fetchAll($query);
        $this->attachProjectMemberAggregates($data);
        return $data;
    }

    private function escape($str) {
        return $this->quote($str);
    }

    /**
     * Label text for BELSのZEH等級 so keyword search matches UI labels, not only codes.
     */
    private function sqlBelsZehGradeLabelExpr($column = 'p.bels_zeh_grade') {
        return "CASE CAST({$column} AS CHAR)
            WHEN '0' THEN ''
            WHEN '1' THEN 'ZEH'
            WHEN '2' THEN 'Nearly ZEH'
            WHEN '3' THEN 'ZEH Oriented'
            WHEN '4' THEN 'ZEH-M'
            WHEN '5' THEN 'Nearly ZEH-M'
            WHEN '6' THEN 'ZEH-M Oriented'
            WHEN '7' THEN 'ZEH Ready'
            WHEN '8' THEN 'DK-ZEH'
            WHEN '9' THEN '関西限定DK-ZEH'
            ELSE CAST({$column} AS CHAR)
        END";
    }

    /**
     * Split keyword into terms by ASCII/JP comma (, 、). Empty terms are dropped.
     * @return string[]
     */
    private function splitKeywordTerms($rawKeyword) {
        $raw = trim((string)$rawKeyword);
        if ($raw === '') {
            return [];
        }
        $parts = preg_split('/[,、]+/u', $raw, -1, PREG_SPLIT_NO_EMPTY);
        $terms = [];
        foreach ($parts as $part) {
            $term = trim((string)$part);
            if ($term !== '') {
                $terms[] = $term;
            }
        }
        return array_values(array_unique($terms));
    }

    /**
     * Match one keyword term against project / parent / notes fields.
     */
    private function buildSingleKeywordFilterWhere($rawKeyword) {
        $fieldWhere = $this->buildFlexibleLikeWhere($rawKeyword, [
            'p.name',
            'CAST(p.id AS CHAR)',
            'p.tags',
            $this->sqlEffectiveCompanyName(),
            'pc.company_name_kana',
            'pp_c.company_name_kana',
            $this->sqlEffectiveBranchName(),
            $this->sqlEffectiveContactName(),
            'pc.name_kana',
            'pp_c.name_kana',
            'pp.construction_number',
            'pp.scale',
            'pp.type1',
            'pp.type2',
            // Building (parent_projects): 特徴
            'pp.features',
            // Child project (省エネ): 申請提出先の審査機関 / BELSのZEH等級
            'p.application_review_agency',
            'p.bels_zeh_grade',
            $this->sqlBelsZehGradeLabelExpr('p.bels_zeh_grade'),
        ]);
        // お施主様名: spaces are ignored on both sides ("(仮称) 二子…" ⇔ "(仮称)二子…")
        $nameWhere = $this->buildSpaceInsensitiveLikeWhere($rawKeyword, ['p.name', 'pp.project_name']);
        if ($nameWhere !== '') {
            $fieldWhere = $fieldWhere !== '' ? '(' . $fieldWhere . ' OR ' . $nameWhere . ')' : $nameWhere;
        }
        $notesContentWhere = $this->buildFlexibleLikeWhere($rawKeyword, ['pn.content']);
        if ($notesContentWhere === '') {
            return $fieldWhere;
        }
        $notesExists = sprintf(
            "EXISTS (
                SELECT 1 FROM %sproject_notes pn
                WHERE pn.project_id = p.id
                  AND %s
                  AND %s
            )",
            DB_PREFIX,
            $notesContentWhere,
            $this->noteVisibilitySql('pn')
        );
        if ($fieldWhere === '') {
            return $notesExists;
        }
        return '(' . $fieldWhere . ' OR ' . $notesExists . ')';
    }

    /**
     * Multi-term keyword: terms separated by , or 、 must ALL match (AND).
     * Each term may match any searchable field (project / building / notes).
     */
    private function buildKeywordFilterWhere($rawKeyword) {
        $terms = $this->splitKeywordTerms($rawKeyword);
        if (empty($terms)) {
            return '';
        }
        $parts = [];
        foreach ($terms as $term) {
            $where = $this->buildSingleKeywordFilterWhere($term);
            if ($where !== '') {
                $parts[] = $where;
            }
        }
        if (empty($parts)) {
            return '';
        }
        if (count($parts) === 1) {
            return $parts[0];
        }
        return '(' . implode(' AND ', $parts) . ')';
    }

    /**
     * Phase 1.2 – Permission helper for backend.
     * Returns true only if the current session user may edit the given project:
     * - Session authority is 'administrator', or
     * - User is manager of that project (project_members.role = 'manager'), or
     * - User has project_manager for the project's department (user_department.project_manager = 1).
     * Used by AI-triggered and other APIs before any project/task/member write.
     *
     * @param int $project_id
     * @return bool
     */
    public function canUserEditProject($project_id) {
        $project_id = intval($project_id);
        if ($project_id <= 0) {
            return false;
        }
        $project = $this->fetchOne("SELECT id, department_id, created_by FROM " . $this->table . " WHERE id = " . $project_id);
        if (!$project || !isset($project['department_id'])) {
            return false;
        }
        $current_user_id = isset($_SESSION['id']) ? intval($_SESSION['id']) : 0;
        $current_userid = isset($_SESSION['userid']) ? $this->quote($_SESSION['userid']) : '';
        if (!$current_user_id && !$current_userid) {
            return false;
        }
        if (isset($_SESSION['authority']) && $_SESSION['authority'] === 'administrator') {
            return true;
        }
        if ($this->isCurrentUserDepartmentProjectManager()) {
            return true;
        }
        // Creator of the child project may edit/delete it
        if (!empty($project['created_by']) && isset($_SESSION['userid'])
            && strval($project['created_by']) === strval($_SESSION['userid'])) {
            return true;
        }
        $memberCheck = $this->fetchOne(
            "SELECT COUNT(*) as c FROM " . DB_PREFIX . "project_members " .
            "WHERE project_id = " . $project_id . " AND user_id = " . $current_user_id . " AND role = 'manager'"
        );
        if ($memberCheck && isset($memberCheck['c']) && (int)$memberCheck['c'] > 0) {
            return true;
        }
        $dept_id = intval($project['department_id']);
        if ($dept_id > 0 && $current_userid) {
            $deptCheck = $this->fetchOne(
                "SELECT COUNT(*) as c FROM " . DB_PREFIX . "user_department " .
                "WHERE department_id = " . $dept_id . " AND userid = '" . $current_userid . "' AND project_manager = 1"
            );
            if ($deptCheck && isset($deptCheck['c']) && (int)$deptCheck['c'] > 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether the current user is involved in the project: any project_members row, or a
     * 業務担当 (project_director*) flag on the project's department. Mirrors is_member of
     * Task::resolveProjectTaskPermissions for users that canUserEditProject() does not cover.
     * Returns the user's user_department row for the project's department (or true when
     * involved without one), false when not involved.
     */
    private function getCurrentUserProjectInvolvement($project_id) {
        $project_id = intval($project_id);
        $uid = isset($_SESSION['id']) ? intval($_SESSION['id']) : 0;
        $userid = isset($_SESSION['userid']) ? $this->escape($_SESSION['userid']) : '';
        if ($project_id <= 0 || (!$uid && $userid === '')) {
            return false;
        }
        $project = $this->fetchOne("SELECT department_id FROM " . $this->table . " WHERE id = " . $project_id);
        if (!$project) {
            return false;
        }
        $rule = null;
        if ($userid !== '' && intval($project['department_id']) > 0) {
            $rule = $this->fetchOne(
                "SELECT * FROM " . DB_PREFIX . "user_department WHERE department_id = " . intval($project['department_id']) .
                " AND userid = '" . $userid . "' LIMIT 1"
            );
        }
        $isDirector = $rule && (
            ($rule['project_director'] ?? 0) == 1 || ($rule['project_director_stat'] ?? 0) == 1
            || ($rule['project_director_view'] ?? 0) == 1 || ($rule['project_director_edit'] ?? 0) == 1
        );
        $member = $this->fetchOne(
            "SELECT COUNT(*) as c FROM " . DB_PREFIX . "project_members WHERE project_id = " . $project_id . " AND user_id = " . $uid
        );
        $isMember = $member && (int)$member['c'] > 0;
        if (!$isMember && !$isDirector) {
            return false;
        }
        return $rule ? $rule : true;
    }

    /**
     * Server-side twin of the UI's canEditProject (status / priority / tags / dates / teams):
     * canUserEditProject(), or an involved user whose department rule has project_edit = 1.
     */
    private function canUserQuickEditProject($project_id) {
        if ($this->canUserEditProject($project_id)) {
            return true;
        }
        $rule = $this->getCurrentUserProjectInvolvement($project_id);
        return is_array($rule) && isset($rule['project_edit']) && (int)$rule['project_edit'] === 1;
    }

    /** Server-side twin of the UI's canUpdateProgress: anyone involved in the project. */
    private function canUserUpdateProjectProgress($project_id) {
        return $this->canUserEditProject($project_id) || $this->getCurrentUserProjectInvolvement($project_id) !== false;
    }

    /**
     * May the current user add to the project (upload / remove attachments): editors, people
     * involved in it, and anyone belonging to the project's department.
     */
    private function canUserContributeToProject($project_id) {
        $project_id = intval($project_id);
        if ($this->canUserEditProject($project_id) || $this->getCurrentUserProjectInvolvement($project_id) !== false) {
            return true;
        }
        $userid = isset($_SESSION['userid']) ? $this->escape($_SESSION['userid']) : '';
        if ($project_id <= 0 || $userid === '') {
            return false;
        }
        $row = $this->fetchOne(
            "SELECT COUNT(*) as c FROM " . $this->table . " p JOIN " . DB_PREFIX . "user_department ud " .
            "ON ud.department_id = p.department_id WHERE p.id = " . $project_id . " AND ud.userid = '" . $userid . "'"
        );
        return $row && (int)$row['c'] > 0;
    }

    /**
     * Uploaded files land in a web-served directory under their own name, so refuse names the
     * web server could execute or that reconfigure it. Every dot-separated part is checked
     * because Apache also runs "x.php.jpg" under some handler configurations.
     */
    private function isSafeUploadFileName($name) {
        $name = trim((string)$name);
        if ($name === '' || $name[0] === '.' || strpos($name, "\0") !== false || preg_match('#[/\\\\]#', $name)) {
            return false;
        }
        $blocked = array(
            'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'pht', 'phps', 'phar', 'inc',
            'cgi', 'pl', 'py', 'rb', 'sh', 'bash', 'asp', 'aspx', 'ashx', 'jsp', 'jspx', 'cfm',
            'shtml', 'shtm', 'htaccess', 'htpasswd', 'ini',
        );
        $parts = explode('.', strtolower($name));
        array_shift($parts);
        foreach ($parts as $part) {
            if (in_array(trim($part), $blocked, true)) {
                return false;
            }
        }
        return true;
    }

    /** Response for a write the current user may not perform (api/index.php turns http_status into the HTTP code). */
    private function forbiddenResponse() {
        return ['status' => 'error', 'success' => false, 'error' => 'Forbidden', 'message' => 'Forbidden', 'http_status' => 403];
    }

    /**
     * Returns true if the current user may edit sensitive project fields (amount, name, start_date, end_date, caily_nouki, guis_nouki, tantou).
     * Only administrator or department project_manager (user_department.project_manager = 1); project member manager is not enough.
     *
     * @param int $project_id
     * @return bool
     */
    public function canUserEditProjectSensitiveFields($project_id) {
        $project_id = intval($project_id);
        if ($project_id <= 0) {
            return false;
        }
        if (isset($_SESSION['authority']) && $_SESSION['authority'] === 'administrator') {
            return true;
        }
        if ($this->isCurrentUserDepartmentProjectManager()) {
            return true;
        }
        $project = $this->fetchOne("SELECT department_id FROM " . $this->table . " WHERE id = " . $project_id);
        if (!$project || !isset($project['department_id'])) {
            return false;
        }
        $dept_id = intval($project['department_id']);
        $current_userid = isset($_SESSION['userid']) ? $this->escape($_SESSION['userid']) : '';
        if ($dept_id <= 0 || !$current_userid) {
            return false;
        }
        $row = $this->fetchOne(
            "SELECT COUNT(*) as c FROM " . DB_PREFIX . "user_department " .
            "WHERE department_id = " . $dept_id . " AND userid = '" . $current_userid . "' AND project_manager = 1"
        );
        return $row && isset($row['c']) && (int)$row['c'] > 0;
    }

    /**
     * Phase 2.2 – Project list/read for AI context.
     * Returns minimal list or single project (id, name, status, department_id, manager_ids, member_count)
     * with existing list/detail permission applied (department filter, admin/department-manager or member visibility).
     *
     * @param array $options ['department_id' => int, 'status' => string, 'limit' => int, 'id' => int for single]
     * @return array
     */
    public function getForAiContext($options = []) {
        $department_id = isset($options['department_id']) ? intval($options['department_id']) : null;
        $status = isset($options['status']) ? trim($options['status']) : null;
        $id = isset($options['id']) ? intval($options['id']) : null;
        $ids = isset($options['ids']) && is_array($options['ids']) ? array_values(array_unique(array_filter(array_map('intval', $options['ids'])))) : [];
        $searchFilters = isset($options['search_filters']) && is_array($options['search_filters']) ? $options['search_filters'] : [];
        
        // Luôn giới hạn ở 20 dự án gần nhất cho display (theo updated_at DESC)
        // Nếu có search filters → vẫn chỉ hiển thị 20 dự án gần nhất
        // Nếu không có search filters → limit theo option hoặc mặc định 20
        if (!empty($searchFilters)) {
            // Có search filters → vẫn chỉ hiển thị 20 dự án gần nhất
            $limit = 20;
        } else {
            // Không có search filters → limit tối đa 20, mặc định 20
            $limit = isset($options['limit']) ? min(20, max(1, intval($options['limit']))) : 20;
        }

        $user_id = isset($_SESSION['id']) ? intval($_SESSION['id']) : 0;
        $is_admin = (isset($_SESSION['authority']) && $_SESSION['authority'] === 'administrator');
        $is_dept_manager = false;
        if ($department_id > 0 && isset($_SESSION['userid'])) {
            $q = sprintf(
                "SELECT COUNT(id) as c FROM " . DB_PREFIX . "user_department WHERE userid = '%s' AND department_id = %d AND (project_manager = 1 OR project_director = 1 OR project_director_stat = 1 OR project_director_view = 1 OR project_director_edit = 1)",
                $this->quote($_SESSION['userid']),
                $department_id
            );
            $row = $this->fetchOne($q);
            $is_dept_manager = ($row && isset($row['c']) && (int)$row['c'] > 0);
        }
        $whereArr = ["p.status != 'deleted'"];
        if (!$is_admin && !$is_dept_manager) {
            $whereArr[] = sprintf(
                "(p.created_by = %d OR EXISTS (SELECT 1 FROM " . DB_PREFIX . "project_members pm WHERE pm.project_id = p.id AND pm.user_id = %d))",
                $user_id,
                $user_id
            );
        }
        if ($department_id !== null && $department_id > 0) {
            $whereArr[] = "p.department_id = " . $department_id;
        }
        if ($status !== null && $status !== '') {
            if ($status === 'not_started') {
                $whereArr[] = "p.status IN ('quotation','draft','contract','waiting_documents','open','confirming')";
            } else {
                $whereArr[] = "p.status = '" . $this->quote($status) . "'";
            }
        }
        if (!empty($ids)) {
            $whereArr[] = "p.id IN (" . implode(",", array_map("intval", $ids)) . ")";
        } elseif ($id !== null && $id > 0) {
            $whereArr[] = "p.id = " . $id;
        }
        // Thêm search filters cho parent_project fields, team_id, person_name, overdue, tantou
        if (!empty($searchFilters)) {
            if (isset($searchFilters['construction_number']) && trim($searchFilters['construction_number']) !== '') {
                $whereArr[] = "pp.construction_number LIKE '%" . $this->quote($searchFilters['construction_number']) . "%'";
            }
            if (isset($searchFilters['contact_name']) && trim($searchFilters['contact_name']) !== '') {
                $whereArr[] = "pp.contact_name LIKE '%" . $this->quote($searchFilters['contact_name']) . "%'";
            }
            if (isset($searchFilters['company_name']) && trim($searchFilters['company_name']) !== '') {
                $whereArr[] = "pp.company_name LIKE '%" . $this->quote($searchFilters['company_name']) . "%'";
            }
            if (isset($searchFilters['project_name']) && trim($searchFilters['project_name']) !== '') {
                $whereArr[] = "pp.project_name LIKE '%" . $this->quote($searchFilters['project_name']) . "%'";
            }
            if (isset($searchFilters['branch_name']) && trim($searchFilters['branch_name']) !== '') {
                $whereArr[] = "pp.branch_name LIKE '%" . $this->quote($searchFilters['branch_name']) . "%'";
            }
            // Filter theo team_id hoặc team_ids (nhiều team: dự án thuộc BẤT KỲ team nào trong danh sách)
            if (!empty($searchFilters['team_ids']) && is_array($searchFilters['team_ids'])) {
                $teamIds = array_values(array_unique(array_filter(array_map('intval', $searchFilters['team_ids']))));
                if (!empty($teamIds)) {
                    $conds = array_map(function ($tid) { return "FIND_IN_SET(" . $tid . ", p.teams) > 0"; }, $teamIds);
                    $whereArr[] = "(" . implode(" OR ", $conds) . ")";
                }
            } elseif (isset($searchFilters['team_id']) && intval($searchFilters['team_id']) > 0) {
                $team_id = intval($searchFilters['team_id']);
                $whereArr[] = "FIND_IN_SET(" . $team_id . ", p.teams) > 0";
            }
            // Filter theo tantou (担当会社: CAILY / GUIS)
            if (isset($searchFilters['tantou']) && in_array($searchFilters['tantou'], ['CAILY','GUIS'], true)) {
                $whereArr[] = "p.tantou = '" . $this->quote($searchFilters['tantou']) . "'";
            }
            // Filter theo tên người tham gia (member hoặc manager): hỗ trợ nhiều tên (Thom,Hoàng) – dự án phải có TẤT CẢ các người tham gia
            if (isset($searchFilters['person_name']) && trim($searchFilters['person_name']) !== '') {
                $personRaw = trim($searchFilters['person_name']);
                $personParts = array_map('trim', preg_split('/[\s,]+/', $personRaw, -1, PREG_SPLIT_NO_EMPTY));
                $personParts = array_unique(array_filter($personParts));
                foreach ($personParts as $oneName) {
                    if ($oneName === '') continue;
                    $person = $this->quote($oneName);
                    $whereArr[] = "EXISTS (
                        SELECT 1
                        FROM " . DB_PREFIX . "project_members pm_person
                        LEFT JOIN " . DB_PREFIX . "user u_person ON pm_person.user_id = u_person.id
                        WHERE pm_person.project_id = p.id
                          AND u_person.realname LIKE '%" . $person . "%'
                    )";
                }
            }
            // Filter theo overdue (đã trễ kỳ hạn): end_date < NOW() và status chưa completed/cancelled/deleted
            if (isset($searchFilters['overdue']) && $searchFilters['overdue']) {
                $now = date('Y-m-d H:i:s');
                $whereArr[] = "(p.end_date IS NOT NULL AND p.end_date < '" . $this->quote($now) . "' AND p.status NOT IN ('completed','cancelled','deleted'))";
            }
            // Filter theo date (ngày cụ thể hoặc date_type như yesterday, today, this_week, etc.)
            // Tìm các dự án có khoảng thời gian (start_date đến end_date) chứa thời gian đó
            if (isset($searchFilters['date']) && !empty($searchFilters['date'])) {
                // Ngày cụ thể: tìm các dự án mà ngày đó nằm trong khoảng start_date đến end_date
                $date = trim($searchFilters['date']);
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                    $dateStart = $date . ' 00:00:00';
                    $dateEnd = $date . ' 23:59:59';
                    // Dự án giao với ngày đó: start_date <= cuối ngày VÀ (end_date >= đầu ngày HOẶC end_date IS NULL)
                    $whereArr[] = "(p.start_date IS NOT NULL AND p.start_date <= '" . $this->quote($dateEnd) . "' AND (p.end_date IS NULL OR p.end_date >= '" . $this->quote($dateStart) . "'))";
                }
            } elseif (isset($searchFilters['date_start']) && isset($searchFilters['date_end']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($searchFilters['date_start'])) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($searchFilters['date_end']))) {
                // Khoảng ngày: dự án có [start_date, end_date] giao với [date_start, date_end]
                // Giao khi: start_date <= date_end VÀ (end_date >= date_start HOẶC end_date IS NULL) → ví dụ dự án 10/1–21/1 vẫn nằm trong khoảng 1/1–20/1
                $rangeStart = trim($searchFilters['date_start']) . ' 00:00:00';
                $rangeEnd = trim($searchFilters['date_end']) . ' 23:59:59';
                $whereArr[] = "(p.start_date IS NOT NULL AND p.start_date <= '" . $this->quote($rangeEnd) . "' AND (p.end_date IS NULL OR p.end_date >= '" . $this->quote($rangeStart) . "'))";
            } elseif (isset($searchFilters['date_type']) && !empty($searchFilters['date_type'])) {
                // Date type: yesterday, today, tomorrow, this_week, last_week, next_week, this_month, last_month, next_month
                $dateType = trim($searchFilters['date_type']);
                $today = date('Y-m-d');
                switch ($dateType) {
                    case 'yesterday':
                        $yesterday = date('Y-m-d', strtotime('-1 day'));
                        // Tính toán date range: từ đầu ngày đến cuối ngày hôm qua
                        $dateStart = $yesterday . ' 00:00:00';
                        $dateEnd = $yesterday . ' 23:59:59';
                        // Dự án phải có start_date <= cuối ngày hôm qua VÀ (end_date >= đầu ngày hôm qua HOẶC end_date IS NULL)
                        $whereArr[] = "(p.start_date IS NOT NULL AND p.start_date <= '" . $this->quote($dateEnd) . "' AND (p.end_date IS NULL OR p.end_date >= '" . $this->quote($dateStart) . "'))";
                        break;
                    case 'today':
                        // Tính toán date range: từ đầu ngày đến cuối ngày hôm nay
                        $dateStart = $today . ' 00:00:00';
                        $dateEnd = $today . ' 23:59:59';
                        // Dự án phải có start_date <= cuối ngày hôm nay VÀ (end_date >= đầu ngày hôm nay HOẶC end_date IS NULL)
                        $whereArr[] = "(p.start_date IS NOT NULL AND p.start_date <= '" . $this->quote($dateEnd) . "' AND (p.end_date IS NULL OR p.end_date >= '" . $this->quote($dateStart) . "'))";
                        break;
                    case 'tomorrow':
                        $tomorrow = date('Y-m-d', strtotime('+1 day'));
                        // Tính toán date range: từ đầu ngày đến cuối ngày mai
                        $dateStart = $tomorrow . ' 00:00:00';
                        $dateEnd = $tomorrow . ' 23:59:59';
                        // Dự án phải có start_date <= cuối ngày mai VÀ (end_date >= đầu ngày mai HOẶC end_date IS NULL)
                        $whereArr[] = "(p.start_date IS NOT NULL AND p.start_date <= '" . $this->quote($dateEnd) . "' AND (p.end_date IS NULL OR p.end_date >= '" . $this->quote($dateStart) . "'))";
                        break;
                    case 'this_week':
                        $weekStart = date('Y-m-d', strtotime('monday this week'));
                        $weekEnd = date('Y-m-d', strtotime('sunday this week'));
                        // Khoảng thời gian tuần này phải giao với khoảng start_date đến end_date
                        // Tức là: start_date <= weekEnd AND (end_date >= weekStart OR end_date IS NULL)
                        $whereArr[] = "(DATE(p.start_date) <= '" . $this->quote($weekEnd) . "' AND (DATE(p.end_date) >= '" . $this->quote($weekStart) . "' OR p.end_date IS NULL))";
                        break;
                    case 'last_week':
                        $lastWeekStart = date('Y-m-d', strtotime('monday last week'));
                        $lastWeekEnd = date('Y-m-d', strtotime('sunday last week'));
                        // Khoảng thời gian tuần trước phải giao với khoảng start_date đến end_date
                        $whereArr[] = "(DATE(p.start_date) <= '" . $this->quote($lastWeekEnd) . "' AND (DATE(p.end_date) >= '" . $this->quote($lastWeekStart) . "' OR p.end_date IS NULL))";
                        break;
                    case 'next_week':
                        $nextWeekStart = date('Y-m-d', strtotime('monday next week'));
                        $nextWeekEnd = date('Y-m-d', strtotime('sunday next week'));
                        $whereArr[] = "(DATE(p.start_date) <= '" . $this->quote($nextWeekEnd) . "' AND (DATE(p.end_date) >= '" . $this->quote($nextWeekStart) . "' OR p.end_date IS NULL))";
                        break;
                    case 'this_month':
                        $monthStart = date('Y-m-01');
                        $monthEnd = date('Y-m-t');
                        // Khoảng thời gian tháng này phải giao với khoảng start_date đến end_date
                        $whereArr[] = "(DATE(p.start_date) <= '" . $this->quote($monthEnd) . "' AND (DATE(p.end_date) >= '" . $this->quote($monthStart) . "' OR p.end_date IS NULL))";
                        break;
                    case 'last_month':
                        $lastMonthStart = date('Y-m-01', strtotime('first day of last month'));
                        $lastMonthEnd = date('Y-m-t', strtotime('last day of last month'));
                        // Khoảng thời gian tháng trước phải giao với khoảng start_date đến end_date
                        $whereArr[] = "(DATE(p.start_date) <= '" . $this->quote($lastMonthEnd) . "' AND (DATE(p.end_date) >= '" . $this->quote($lastMonthStart) . "' OR p.end_date IS NULL))";
                        break;
                    case 'next_month':
                        $nextMonthStart = date('Y-m-01', strtotime('first day of next month'));
                        $nextMonthEnd = date('Y-m-t', strtotime('last day of next month'));
                        $whereArr[] = "(DATE(p.start_date) <= '" . $this->quote($nextMonthEnd) . "' AND (DATE(p.end_date) >= '" . $this->quote($nextMonthStart) . "' OR p.end_date IS NULL))";
                        break;
                }
            }
        }
        $where = "WHERE " . implode(" AND ", $whereArr);

        $fields = "p.id, p.name, p.status, p.priority, p.progress, p.amount, p.guis_nouki, p.guis_nouki_status, p.caily_nouki, p.caily_nouki_status, p.department_id, p.start_date, p.end_date, p.tantou, p.teams,
            d.name as department_name,
            pp.company_name as parent_company_name,
            pp.project_name as parent_project_name,
            pp.branch_name as parent_branch_name,
            pp.contact_name as parent_contact_name,
            pp.construction_number as parent_construction_number";
        $query = "SELECT " . $fields . " FROM " . $this->table . " p 
            LEFT JOIN " . DB_PREFIX . "departments d ON p.department_id = d.id 
            LEFT JOIN " . DB_PREFIX . "parent_projects pp ON p.parent_project_id = pp.id " . $where;
        if ($id !== null && $id > 0) {
            $row = $this->fetchOne($query);
            if (!$row) {
                return [];
            }
            $results = [$row];
            $this->attachAiContextProjectAggregates($results);
            return $results;
        }
        $query .= " ORDER BY p.updated_at DESC";
        // Luôn thêm LIMIT để chỉ lấy 20 dự án gần nhất
        $query .= " LIMIT " . $limit;
        $results = $this->fetchAll($query);
        $this->attachAiContextProjectAggregates($results);
        return $results;
    }

    private function attachAiContextProjectAggregates(array &$projects) {
        if (empty($projects)) {
            return;
        }
        $projectIds = array_values(array_filter(array_map('intval', array_column($projects, 'id')), function ($id) {
            return $id > 0;
        }));
        if (empty($projectIds)) {
            return;
        }
        $idsList = implode(',', $projectIds);

        $nameMap = ['manager' => [], 'member' => []];
        $memberRows = $this->fetchAll(sprintf(
            "SELECT pm.project_id, pm.role, GROUP_CONCAT(u.realname ORDER BY u.realname SEPARATOR ', ') as names
             FROM %sproject_members pm
             LEFT JOIN %suser u ON pm.user_id = u.id
             WHERE pm.project_id IN (%s) AND pm.role IN ('manager', 'member')
             GROUP BY pm.project_id, pm.role",
            DB_PREFIX,
            DB_PREFIX,
            $idsList
        ));
        foreach ($memberRows as $row) {
            $pid = (int)$row['project_id'];
            $role = $row['role'] === 'manager' ? 'manager' : 'member';
            $nameMap[$role][$pid] = $row['names'] ?? '';
        }

        $teamIds = [];
        foreach ($projects as $project) {
            if (empty($project['teams'])) {
                continue;
            }
            foreach (explode(',', (string)$project['teams']) as $teamId) {
                $teamId = (int)trim($teamId);
                if ($teamId > 0) {
                    $teamIds[$teamId] = true;
                }
            }
        }
        $teamNameMap = [];
        if (!empty($teamIds)) {
            $teamIdList = implode(',', array_keys($teamIds));
            $teamRows = $this->fetchAll(sprintf(
                "SELECT id, name FROM %steam WHERE id IN (%s)",
                DB_PREFIX,
                $teamIdList
            ));
            foreach ($teamRows as $row) {
                $teamNameMap[(int)$row['id']] = $row['name'];
            }
        }

        foreach ($projects as &$project) {
            $pid = (int)$project['id'];
            $project['manager_names'] = $nameMap['manager'][$pid] ?? '';
            $project['member_names'] = $nameMap['member'][$pid] ?? '';
            $teamNames = [];
            if (!empty($project['teams'])) {
                foreach (explode(',', (string)$project['teams']) as $teamId) {
                    $teamId = (int)trim($teamId);
                    if ($teamId > 0 && isset($teamNameMap[$teamId])) {
                        $teamNames[] = $teamNameMap[$teamId];
                    }
                }
            }
            $project['team_names'] = implode(', ', $teamNames);
        }
        unset($project);
    }

    /**
     * Nhóm và người chưa được phân công dự án trong khoảng thời gian (rảnh việc).
     * Dùng cho AI khi user hỏi "nhóm nào tuần sau rảnh", "ai rảnh tuần sau".
     * Visibility giống getForAiContext (admin/dept_manager thấy hết; user thường chỉ dự án mình tạo hoặc tham gia).
     *
     * @param int $department_id bắt buộc (chỉ xét team/user trong department này)
     * @param string $dateStart Y-m-d
     * @param string $dateEnd Y-m-d
     * @return array ['free_teams' => [['id'=>N,'name'=>'...'], ...], 'free_members' => [['id'=>N,'realname'=>'...'], ...], 'period' => ['date_start'=>..., 'date_end'=>...]]
     */
    public function getFreeTeamsAndMembersInPeriod($department_id, $dateStart, $dateEnd) {
        $department_id = (int) $department_id;
        if ($department_id <= 0) {
            return ['free_teams' => [], 'free_members' => [], 'period' => ['date_start' => $dateStart, 'date_end' => $dateEnd]];
        }
        $user_id = isset($_SESSION['id']) ? (int) $_SESSION['id'] : 0;
        $is_admin = (isset($_SESSION['authority']) && $_SESSION['authority'] === 'administrator');
        $is_dept_manager = false;
        if ($department_id > 0 && isset($_SESSION['userid'])) {
            $q = sprintf(
                "SELECT COUNT(id) as c FROM " . DB_PREFIX . "user_department WHERE userid = '%s' AND department_id = %d AND (project_manager = 1 OR project_director = 1 OR project_director_stat = 1 OR project_director_view = 1 OR project_director_edit = 1)",
                $this->quote($_SESSION['userid']),
                $department_id
            );
            $row = $this->fetchOne($q);
            $is_dept_manager = ($row && isset($row['c']) && (int) $row['c'] > 0);
        }
        $permWhere = "";
        if (!$is_admin && !$is_dept_manager) {
            $permWhere = sprintf(
                " AND (p.created_by = %d OR EXISTS (SELECT 1 FROM " . DB_PREFIX . "project_members pm WHERE pm.project_id = p.id AND pm.user_id = %d))",
                $user_id,
                $user_id
            );
        }
        $rangeStart = $dateStart . ' 00:00:00';
        $rangeEnd = $dateEnd . ' 23:59:59';
        $overlapWhere = "p.status != 'deleted' AND p.department_id = " . $department_id . $permWhere
            . " AND (p.start_date IS NOT NULL AND p.start_date <= '" . $this->quote($rangeEnd) . "' AND (p.end_date IS NULL OR p.end_date >= '" . $this->quote($rangeStart) . "'))";
        $projectIds = $this->fetchAll("SELECT p.id, p.teams FROM " . $this->table . " p WHERE " . $overlapWhere);
        $busyTeamIds = [];
        $overlappingIds = [];
        foreach ($projectIds as $row) {
            $overlappingIds[] = (int) $row['id'];
            if (!empty($row['teams']) && trim($row['teams']) !== '') {
                foreach (array_map('intval', explode(',', trim($row['teams']))) as $tid) {
                    if ($tid > 0) {
                        $busyTeamIds[$tid] = true;
                    }
                }
            }
        }
        $allTeams = $this->fetchAll("SELECT id, name FROM " . DB_PREFIX . "team WHERE department_id = " . $department_id . " AND is_active = 1 ORDER BY name");
        $free_teams = [];
        foreach ($allTeams as $t) {
            $tid = (int) $t['id'];
            if (!isset($busyTeamIds[$tid])) {
                $free_teams[] = ['id' => $tid, 'name' => isset($t['name']) ? $t['name'] : ''];
            }
        }
        $busyUserIds = [];
        if (!empty($overlappingIds)) {
            $placeholders = implode(',', array_map('intval', $overlappingIds));
            $rows = $this->fetchAll("SELECT DISTINCT user_id FROM " . DB_PREFIX . "project_members WHERE project_id IN (" . $placeholders . ") AND user_id > 0");
            foreach ($rows as $r) {
                $busyUserIds[(int) $r['user_id']] = true;
            }
        }
        $deptUsers = $this->fetchAll(
            "SELECT u.id, u.realname FROM " . DB_PREFIX . "user u "
            . "JOIN " . DB_PREFIX . "user_department ud ON u.userid = ud.userid WHERE ud.department_id = " . $department_id . " ORDER BY u.realname"
        );
        $free_members = [];
        foreach ($deptUsers as $u) {
            $uid = (int) $u['id'];
            if (!isset($busyUserIds[$uid])) {
                $free_members[] = ['id' => $uid, 'realname' => isset($u['realname']) ? $u['realname'] : ''];
            }
        }
        return [
            'free_teams' => $free_teams,
            'free_members' => $free_members,
            'period' => ['date_start' => $dateStart, 'date_end' => $dateEnd],
        ];
    }

    /**
     * Phase 2.4 – Statistics aggregation for AI.
     * Returns project counts (overview, by department) for use as context sent to Gemini.
     * Respects visibility: non-admin sees only projects they created or are member of (same as getForAiContext).
     *
     * @param int|null $department_id optional filter
     * @return array ['overview' => [...], 'by_department' => [...]]
     */
    public function getStatsForAiContext($department_id = null, $statusFilter = null, $searchFilters = []) {
        $user_id = isset($_SESSION['id']) ? intval($_SESSION['id']) : 0;
        $is_admin = (isset($_SESSION['authority']) && $_SESSION['authority'] === 'administrator');
        $permWhere = "";
        if (!$is_admin && $user_id) {
            $permWhere = sprintf(
                " AND (p.created_by = %d OR EXISTS (SELECT 1 FROM " . DB_PREFIX . "project_members pm WHERE pm.project_id = p.id AND pm.user_id = %d))",
                $user_id,
                $user_id
            );
        }
        $deptWhere = ($department_id !== null && $department_id > 0) ? sprintf(" AND p.department_id = %d", $department_id) : "";
        // Thêm status filter nếu có
        $statusWhere = "";
        if ($statusFilter !== null && $statusFilter !== '') {
            if ($statusFilter === 'not_started') {
                // "Chưa tiến hành" = chưa bắt đầu: quotation, draft, contract, waiting_documents, open, confirming
                $statusWhere = " AND p.status IN ('quotation','draft','contract','waiting_documents','open','confirming')";
            } else {
                $statusWhere = " AND p.status = '" . $this->quote($statusFilter) . "'";
            }
        }
        $baseWhere = "WHERE p.status != 'deleted'" . $permWhere . $deptWhere . $statusWhere;

        // Thêm các filter bổ sung (team_id, tantou, person_name, overdue, date, parent_project fields) giống getForAiContext
        $extraWhere = "";
        $joinParent = "";
        if (is_array($searchFilters) && !empty($searchFilters)) {
            // parent_project fields (cần JOIN pp) – construction_number, branch_name, company_name, project_name, contact_name
            if (isset($searchFilters['construction_number']) && trim($searchFilters['construction_number']) !== '') {
                $joinParent = " LEFT JOIN " . DB_PREFIX . "parent_projects pp ON p.parent_project_id = pp.id";
                $extraWhere .= " AND pp.construction_number LIKE '%" . $this->quote($searchFilters['construction_number']) . "%'";
            }
            if (isset($searchFilters['branch_name']) && trim($searchFilters['branch_name']) !== '') {
                if ($joinParent === '') $joinParent = " LEFT JOIN " . DB_PREFIX . "parent_projects pp ON p.parent_project_id = pp.id";
                $extraWhere .= " AND pp.branch_name LIKE '%" . $this->quote($searchFilters['branch_name']) . "%'";
            }
            if (isset($searchFilters['company_name']) && trim($searchFilters['company_name']) !== '') {
                if ($joinParent === '') $joinParent = " LEFT JOIN " . DB_PREFIX . "parent_projects pp ON p.parent_project_id = pp.id";
                $extraWhere .= " AND pp.company_name LIKE '%" . $this->quote($searchFilters['company_name']) . "%'";
            }
            if (isset($searchFilters['project_name']) && trim($searchFilters['project_name']) !== '') {
                if ($joinParent === '') $joinParent = " LEFT JOIN " . DB_PREFIX . "parent_projects pp ON p.parent_project_id = pp.id";
                $extraWhere .= " AND pp.project_name LIKE '%" . $this->quote($searchFilters['project_name']) . "%'";
            }
            if (isset($searchFilters['contact_name']) && trim($searchFilters['contact_name']) !== '') {
                if ($joinParent === '') $joinParent = " LEFT JOIN " . DB_PREFIX . "parent_projects pp ON p.parent_project_id = pp.id";
                $extraWhere .= " AND pp.contact_name LIKE '%" . $this->quote($searchFilters['contact_name']) . "%'";
            }
            // team_id / team_ids (nhiều team: dự án thuộc bất kỳ team nào trong danh sách)
            if (!empty($searchFilters['team_ids']) && is_array($searchFilters['team_ids'])) {
                $teamIds = array_values(array_unique(array_filter(array_map('intval', $searchFilters['team_ids']))));
                if (!empty($teamIds)) {
                    $conds = array_map(function ($tid) { return "FIND_IN_SET(" . $tid . ", p.teams) > 0"; }, $teamIds);
                    $extraWhere .= " AND (" . implode(" OR ", $conds) . ")";
                }
            } elseif (isset($searchFilters['team_id']) && intval($searchFilters['team_id']) > 0) {
                $team_id = intval($searchFilters['team_id']);
                $extraWhere .= " AND FIND_IN_SET(" . $team_id . ", p.teams) > 0";
            }
            // tantou (担当会社: CAILY / GUIS)
            if (isset($searchFilters['tantou']) && in_array($searchFilters['tantou'], ['CAILY','GUIS'], true)) {
                $extraWhere .= " AND p.tantou = '" . $this->quote($searchFilters['tantou']) . "'";
            }
            // person_name (nhiều tên: Thom,Hoàng – dự án phải có TẤT CẢ các người tham gia)
            if (isset($searchFilters['person_name']) && trim($searchFilters['person_name']) !== '') {
                $personRaw = trim($searchFilters['person_name']);
                $personParts = array_map('trim', preg_split('/[\s,]+/', $personRaw, -1, PREG_SPLIT_NO_EMPTY));
                $personParts = array_unique(array_filter($personParts));
                foreach ($personParts as $oneName) {
                    if ($oneName === '') continue;
                    $person = $this->quote($oneName);
                    $extraWhere .= " AND EXISTS (
                        SELECT 1
                        FROM " . DB_PREFIX . "project_members pm_person
                        LEFT JOIN " . DB_PREFIX . "user u_person ON pm_person.user_id = u_person.id
                        WHERE pm_person.project_id = p.id
                          AND u_person.realname LIKE '%" . $person . "%'
                    )";
                }
            }
            // overdue: end_date < NOW() và status chưa completed/cancelled/deleted
            if (isset($searchFilters['overdue']) && $searchFilters['overdue']) {
                $now = date('Y-m-d H:i:s');
                $extraWhere .= " AND (p.end_date IS NOT NULL AND p.end_date < '" . $this->quote($now) . "' AND p.status NOT IN ('completed','cancelled','deleted'))";
            }
            // Date filters (ngày cụ thể hoặc khoảng thời gian) – áp dụng giống logic trong getForAiContext
            if (isset($searchFilters['date']) && !empty($searchFilters['date'])) {
                $date = trim($searchFilters['date']);
                if (preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $date)) {
                    $dateStart = $date . ' 00:00:00';
                    $dateEnd = $date . ' 23:59:59';
                    $extraWhere .= " AND (p.start_date IS NOT NULL AND p.start_date <= '" . $this->quote($dateEnd) . "' AND (p.end_date IS NULL OR p.end_date >= '" . $this->quote($dateStart) . "'))";
                }
            } elseif (isset($searchFilters['date_start']) && isset($searchFilters['date_end']) && preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', trim($searchFilters['date_start'])) && preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', trim($searchFilters['date_end']))) {
                $rangeStart = trim($searchFilters['date_start']) . ' 00:00:00';
                $rangeEnd = trim($searchFilters['date_end']) . ' 23:59:59';
                $extraWhere .= " AND (p.start_date IS NOT NULL AND p.start_date <= '" . $this->quote($rangeEnd) . "' AND (p.end_date IS NULL OR p.end_date >= '" . $this->quote($rangeStart) . "'))";
            } elseif (isset($searchFilters['date_type']) && !empty($searchFilters['date_type'])) {
                $dateType = trim($searchFilters['date_type']);
                $today = date('Y-m-d');
                switch ($dateType) {
                    case 'yesterday':
                        $yesterday = date('Y-m-d', strtotime('-1 day'));
                        $dateStart = $yesterday . ' 00:00:00';
                        $dateEnd = $yesterday . ' 23:59:59';
                        $extraWhere .= " AND (p.start_date IS NOT NULL AND p.start_date <= '" . $this->quote($dateEnd) . "' AND (p.end_date IS NULL OR p.end_date >= '" . $this->quote($dateStart) . "'))";
                        break;
                    case 'today':
                        $dateStart = $today . ' 00:00:00';
                        $dateEnd = $today . ' 23:59:59';
                        $extraWhere .= " AND (p.start_date IS NOT NULL AND p.start_date <= '" . $this->quote($dateEnd) . "' AND (p.end_date IS NULL OR p.end_date >= '" . $this->quote($dateStart) . "'))";
                        break;
                    case 'tomorrow':
                        $tomorrow = date('Y-m-d', strtotime('+1 day'));
                        $dateStart = $tomorrow . ' 00:00:00';
                        $dateEnd = $tomorrow . ' 23:59:59';
                        $extraWhere .= " AND (p.start_date IS NOT NULL AND p.start_date <= '" . $this->quote($dateEnd) . "' AND (p.end_date IS NULL OR p.end_date >= '" . $this->quote($dateStart) . "'))";
                        break;
                    case 'this_week':
                        $weekStart = date('Y-m-d', strtotime('monday this week'));
                        $weekEnd = date('Y-m-d', strtotime('sunday this week'));
                        $extraWhere .= " AND (DATE(p.start_date) <= '" . $this->quote($weekEnd) . "' AND (DATE(p.end_date) >= '" . $this->quote($weekStart) . "' OR p.end_date IS NULL))";
                        break;
                    case 'last_week':
                        $lastWeekStart = date('Y-m-d', strtotime('monday last week'));
                        $lastWeekEnd = date('Y-m-d', strtotime('sunday last week'));
                        $extraWhere .= " AND (DATE(p.start_date) <= '" . $this->quote($lastWeekEnd) . "' AND (DATE(p.end_date) >= '" . $this->quote($lastWeekStart) . "' OR p.end_date IS NULL))";
                        break;
                    case 'next_week':
                        $nextWeekStart = date('Y-m-d', strtotime('monday next week'));
                        $nextWeekEnd = date('Y-m-d', strtotime('sunday next week'));
                        $extraWhere .= " AND (DATE(p.start_date) <= '" . $this->quote($nextWeekEnd) . "' AND (DATE(p.end_date) >= '" . $this->quote($nextWeekStart) . "' OR p.end_date IS NULL))";
                        break;
                    case 'this_month':
                        $monthStart = date('Y-m-01');
                        $monthEnd = date('Y-m-t');
                        $extraWhere .= " AND (DATE(p.start_date) <= '" . $this->quote($monthEnd) . "' AND (DATE(p.end_date) >= '" . $this->quote($monthStart) . "' OR p.end_date IS NULL))";
                        break;
                    case 'last_month':
                        $lastMonthStart = date('Y-m-01', strtotime('first day of last month'));
                        $lastMonthEnd = date('Y-m-t', strtotime('last day of last month'));
                        $extraWhere .= " AND (DATE(p.start_date) <= '" . $this->quote($lastMonthEnd) . "' AND (DATE(p.end_date) >= '" . $this->quote($lastMonthStart) . "' OR p.end_date IS NULL))";
                        break;
                    case 'next_month':
                        $nextMonthStart = date('Y-m-01', strtotime('first day of next month'));
                        $nextMonthEnd = date('Y-m-t', strtotime('last day of next month'));
                        $extraWhere .= " AND (DATE(p.start_date) <= '" . $this->quote($nextMonthEnd) . "' AND (DATE(p.end_date) >= '" . $this->quote($nextMonthStart) . "' OR p.end_date IS NULL))";
                        break;
                }
            }
        }

        $baseWhereWithFilters = $baseWhere . $extraWhere;
        $fromClause = "FROM " . $this->table . " p " . $joinParent . " " . $baseWhereWithFilters;

        // Khi có statusFilter, active và completed phải phản ánh đúng theo filter
        // Nếu statusFilter = 'in_progress', thì active = total và completed = 0
        // Nếu statusFilter = 'completed', thì active = 0 và completed = total
        // Nếu không có statusFilter, tính như bình thường
        $overviewSql = "";
        $byDeptSql = "";
        if ($statusFilter !== null && $statusFilter !== '') {
            // Có statusFilter → active và completed phải phản ánh đúng theo filter
            if ($statusFilter === 'in_progress') {
                $overviewSql =
                    "SELECT COUNT(*) as total, " .
                    "COUNT(*) as active, " .
                    "0 as completed " .
                    $fromClause;
            } elseif ($statusFilter === 'completed') {
                $overviewSql =
                    "SELECT COUNT(*) as total, " .
                    "0 as active, " .
                    "COUNT(*) as completed " .
                    $fromClause;
            } elseif ($statusFilter === 'not_started') {
                // "Chưa tiến hành" → total = số dự án chưa bắt đầu, active/completed = 0
                $overviewSql =
                    "SELECT COUNT(*) as total, " .
                    "0 as active, " .
                    "0 as completed " .
                    $fromClause;
            } else {
                // Status khác → active = total (vì đã filter theo status đó), completed = 0
                $overviewSql =
                    "SELECT COUNT(*) as total, " .
                    "COUNT(*) as active, " .
                    "0 as completed " .
                    $fromClause;
            }
        } else {
            // Không có statusFilter → tính như bình thường
            $overviewSql =
                "SELECT COUNT(*) as total, " .
                "SUM(CASE WHEN p.status NOT IN ('completed','cancelled','deleted') THEN 1 ELSE 0 END) as active, " .
                "SUM(CASE WHEN p.status = 'completed' THEN 1 ELSE 0 END) as completed " .
                $fromClause;
        }
        $byDeptSql =
            "SELECT d.id as department_id, d.name as department_name, COUNT(*) as count " .
            "FROM " . $this->table . " p " .
            $joinParent .
            " LEFT JOIN " . DB_PREFIX . "departments d ON p.department_id = d.id " .
            $baseWhereWithFilters . " GROUP BY p.department_id, d.id, d.name ORDER BY count DESC";

        // Thực thi SQL
        $overview = $this->fetchOne($overviewSql);
        $by_department = $this->fetchAll($byDeptSql);

        return ['overview' => $overview ?: [], 'by_department' => $by_department ?: []];
    }

    /**
     * Validate and ensure UTF-8 MB4 compatibility for strings containing emojis
     */
    private function validateUTF8MB4($str) {
        if (empty($str)) {
            return $str;
        }
        
        // Ensure the string is valid UTF-8
        if (!mb_check_encoding($str, 'UTF-8')) {
            // Try to convert from other encodings
            $str = mb_convert_encoding($str, 'UTF-8', 'auto');
        }
        
        // Clean up any malformed UTF-8 sequences
        $str = mb_convert_encoding($str, 'UTF-8', 'UTF-8');
        
        return $str;
    }

    function checkPermission($project_id, $user_id) {
        $query = sprintf(
            "SELECT COUNT(*) as count FROM " . DB_PREFIX . "project_members WHERE project_id = %d AND user_id = %d",
            intval($project_id),
            intval($user_id)
        );
    }


    /**
     * Normalize 予定工程 payload into JSON string (or null to clear).
     * Input: JSON string or array with from_month (YYYY-MM), from_part, optional to_month/to_part.
     */
    function normalizeYoteiValue($raw) {
        if ($raw === null || $raw === '' || $raw === 'null') {
            return null;
        }
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                return null;
            }
            $raw = $decoded;
        }
        if (!is_array($raw)) {
            return null;
        }

        $fromMonth = isset($raw['from_month']) ? trim((string)$raw['from_month']) : '';
        $toMonth = isset($raw['to_month']) ? trim((string)$raw['to_month']) : '';
        $fromPart = $this->normalizeYoteiPart(isset($raw['from_part']) ? $raw['from_part'] : '');
        $toPart = $this->normalizeYoteiPart(isset($raw['to_part']) ? $raw['to_part'] : '');

        if ($fromMonth === '') {
            return null;
        }
        if (!preg_match('/^\d{4}-\d{2}$/', $fromMonth)) {
            return null;
        }
        if ($toMonth !== '' && !preg_match('/^\d{4}-\d{2}$/', $toMonth)) {
            return null;
        }
        if ($toMonth === '') {
            $toPart = '';
        }

        $sortStart = $this->yoteiMonthPartToDate($fromMonth, $fromPart, true);
        $sortEnd = null;
        if ($toMonth !== '') {
            $sortEnd = $this->yoteiMonthPartToDate($toMonth, $toPart, false);
            if ($sortStart && $sortEnd && strcmp($sortStart, $sortEnd) > 0) {
                // Invalid range — keep order by swapping display intent via rejecting? Prefer null clear of to.
                // Force end = start month end if inverted
                $sortEnd = $this->yoteiMonthPartToDate($fromMonth, $fromPart, false);
                $toMonth = $fromMonth;
                $toPart = $fromPart;
            }
        }

        $payload = array(
            'from_month' => $fromMonth,
            'from_part' => $fromPart,
            'to_month' => $toMonth !== '' ? $toMonth : null,
            'to_part' => $toMonth !== '' ? $toPart : null,
            'sort_start' => $sortStart,
            'sort_end' => $sortEnd,
            'display' => $this->formatYoteiDisplay($fromMonth, $fromPart, $toMonth, $toPart),
        );
        return json_encode($payload, JSON_UNESCAPED_UNICODE);
    }

    private function normalizeYoteiPart($part) {
        $part = trim((string)$part);
        $map = array(
            'early' => 'early', '上旬' => 'early',
            'mid' => 'mid', '中旬' => 'mid',
            'late' => 'late', '下旬' => 'late',
        );
        return isset($map[$part]) ? $map[$part] : '';
    }

    private function yoteiPartDay($part, $isStart) {
        if ($part === 'early') return 1;
        if ($part === 'mid') return 11;
        if ($part === 'late') return 21;
        return $isStart ? 1 : 0; // 0 = last day of month
    }

    private function yoteiMonthPartToDate($ym, $part, $isStart) {
        if (!preg_match('/^(\d{4})-(\d{2})$/', $ym, $m)) {
            return null;
        }
        $y = intval($m[1]);
        $mo = intval($m[2]);
        if ($mo < 1 || $mo > 12) {
            return null;
        }
        $day = $this->yoteiPartDay($part, $isStart);
        if ($day === 0) {
            $day = intval(date('t', mktime(0, 0, 0, $mo, 1, $y)));
        }
        return sprintf('%04d-%02d-%02d', $y, $mo, $day);
    }

    private function formatYoteiDisplay($fromMonth, $fromPart, $toMonth, $toPart) {
        $partJa = array('early' => '上旬', 'mid' => '中旬', 'late' => '下旬');
        $fmt = function ($ym, $part) use ($partJa) {
            if (!preg_match('/^(\d{4})-(\d{2})$/', $ym, $m)) {
                return '';
            }
            $label = intval($m[2]) . '月';
            if ($part !== '' && isset($partJa[$part])) {
                $label .= $partJa[$part];
            }
            return $label;
        };
        $fromLabel = $fmt($fromMonth, $fromPart);
        if ($fromLabel === '') {
            return '';
        }
        if ($toMonth === '' || $toMonth === null) {
            return $fromLabel;
        }
        $toLabel = $fmt($toMonth, $toPart);
        if ($toLabel === '') {
            return $fromLabel;
        }
        return $fromLabel . '～' . $toLabel;
    }

    function parseYoteiField($value) {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_array($value)) {
            return $value;
        }
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            return is_array($decoded) ? $decoded : null;
        }
        return null;
    }

    /**
     * The same 案件 (building, department, name, 区分) created by the same user in the last 30
     * seconds: the create request was sent twice. Returns that row, or null.
     */
    private function findRecentSameProjectCreate(array $data) {
        $row = $this->fetchOne(sprintf(
            "SELECT id FROM %s
             WHERE created_by = '%s' AND created_at >= '%s' AND status <> 'deleted'
               AND IFNULL(parent_project_id, 0) = %d AND IFNULL(department_id, 0) = %d
               AND name = '%s' AND IFNULL(project_order_type, '') = '%s'
             ORDER BY id DESC LIMIT 1",
            $this->table,
            $this->escape((string)$data['created_by']),
            date('Y-m-d H:i:s', time() - 30),
            intval($data['parent_project_id']),
            intval($data['department_id']),
            $this->escape((string)$data['name']),
            $this->escape((string)$data['project_order_type'])
        ));
        return $row ?: null;
    }

    function create($params = null) {
    
            // Get data from $_POST if no params provided
        // Validate and sanitize input to ensure UTF-8 MB4 compatibility
        // お施主様名: spaces (half- and full-width) are removed on save
        $name = isset($_POST['name']) ? $this->stripAllSpaces($this->validateUTF8MB4($_POST['name'])) : '';
        require_once DIR_LIBRARY . 'HtmlSanitizer.php';
        $description = isset($_POST['description']) ? HtmlSanitizer::clean($this->validateUTF8MB4($_POST['description'])) : '';
        
        $data = array(
            'parent_project_id' => isset($_POST['parent_project_id']) ? intval($_POST['parent_project_id']) : null,
            'project_number' => isset($_POST['project_number']) ? $_POST['project_number'] : '',
            'name' => $name,
            'description' => $description,
            'status' => isset($_POST['status']) ? $_POST['status'] : 'draft',
            'priority' => isset($_POST['priority']) ? $_POST['priority'] : 'medium',
            'department_id' => isset($_POST['department_id']) ? intval($_POST['department_id']) : null,
            'progress' => isset($_POST['progress']) ? intval($_POST['progress']) : 0,
            'estimated_hours' => isset($_POST['estimated_hours']) ? floatval($_POST['estimated_hours']) : 0,
            'actual_hours' => 0,
            'building_size' => isset($_POST['building_size']) ? $_POST['building_size'] : '',
            'building_type' => isset($_POST['building_type']) ? $_POST['building_type'] : '',
            'building_number' => isset($_POST['building_number']) ? $_POST['building_number'] : '',
            'building_branch' => isset($_POST['building_branch']) ? $_POST['building_branch'] : '',
            'project_order_type' => isset($_POST['project_order_type']) ? $_POST['project_order_type'] : '',
            'amount' => isset($_POST['amount']) ? floatval($_POST['amount']) : 0,
            'teams' => isset($_POST['teams']) ? $_POST['teams'] : '',
            'is_kadai' => isset($_POST['is_kadai']) ? intval($_POST['is_kadai']) : 0,
            'created_by' => $_SESSION['userid'],
            'created_at' => date('Y-m-d H:i:s'),
        );

        // Save custom field set id and custom fields JSON if provided
        if (isset($_POST['department_custom_fields_set_id']) && $_POST['department_custom_fields_set_id'] != '') {
            $data['department_custom_fields_set_id'] = $_POST['department_custom_fields_set_id'];
        }
        if (isset($_POST['custom_fields']) && $_POST['custom_fields'] != '') {
            $data['custom_fields'] = $_POST['custom_fields'];
        }
        if (array_key_exists('yotei', $_POST)) {
            $normalized = $this->normalizeYoteiValue($_POST['yotei']);
            if ($normalized !== null) {
                $data['yotei'] = $normalized;
            }
        }
        if (isset($_POST['start_date']) && $_POST['start_date'] != '') {
            $data['start_date'] = $this->normalize_datetime_with_default($_POST['start_date'], '09:00');
        }
        if (isset($_POST['actual_end_date']) && $_POST['actual_end_date'] != '') {
            $data['actual_end_date'] = $this->normalize_datetime_with_default($_POST['actual_end_date'], '18:00');
        }
        if (isset($_POST['end_date']) && $_POST['end_date'] != '') {
            $data['end_date'] = $this->normalize_datetime_with_default($_POST['end_date'], '18:00');
        }

        // 担当, CAILY納期, GUIS納期 (child project) — date-only → 18:00
        if (array_key_exists('tantou', $_POST)) {
            $data['tantou'] = (isset($_POST['tantou']) && in_array($_POST['tantou'], ['CAILY', 'GUIS'], true)) ? $_POST['tantou'] : null;
        }
        if (array_key_exists('caily_nouki', $_POST)) {
            $val = isset($_POST['caily_nouki']) ? trim($_POST['caily_nouki']) : '';
            if ($val !== '') {
                $parsed = $this->normalize_datetime_with_default($val, '18:00');
                if ($parsed !== null) {
                    $data['caily_nouki'] = $parsed;
                }
            }
        }
        if (array_key_exists('caily_nouki_status', $_POST)) {
            $data['caily_nouki_status'] = trim((string)$_POST['caily_nouki_status']);
        }
        if (array_key_exists('guis_nouki', $_POST)) {
            $val = isset($_POST['guis_nouki']) ? trim($_POST['guis_nouki']) : '';
            if ($val !== '') {
                $parsed = $this->normalize_datetime_with_default($val, '18:00');
                if ($parsed !== null) {
                    $data['guis_nouki'] = $parsed;
                }
            }
        }
        if (array_key_exists('guis_nouki_status', $_POST)) {
            $data['guis_nouki_status'] = trim((string)$_POST['guis_nouki_status']);
        }
        if (isset($_POST['customer_id']) && $_POST['customer_id'] !== '' && $_POST['customer_id'] !== '0') {
            $data['customer_id'] = intval($_POST['customer_id']);
        }
        if (isset($_POST['guis_receiver']) && $_POST['guis_receiver'] !== '') {
            $data['guis_receiver'] = $this->validateUTF8MB4($_POST['guis_receiver']);
        }
        // 総額 (amount) - 必ずリクエストから取得して数値で保存
        $data['amount'] = (array_key_exists('amount', $_POST) && $_POST['amount'] !== '' && $_POST['amount'] !== null)
            ? floatval($_POST['amount'])
            : 0;
        $this->applyEnergyFields($data, $data['department_id'], null);
       

        // Validate required fields
        if (empty($data['name'])) {
            return [
                'success' => false,
                'message' => 'Project name is required'
            ];
        }
        // The create request sent twice (double click on 保存, a retried request): return the 案件
        // this user created a moment ago instead of adding it again. Requests of one session run
        // one after another (PHP session lock), so the second one sees the first one's row.
        $recent = $this->findRecentSameProjectCreate($data);
        if ($recent) {
            return [
                'status' => 'success',
                'project_id' => intval($recent['id']),
                'duplicate_request' => true,
                'message' => 'Project created successfully'
            ];
        }
        // Check duplicate project_number
        if (!empty($data['project_number'])) {
            $query = sprintf("SELECT id FROM %s WHERE project_number = '%s'", $this->table, $this->escape($data['project_number']));
            $exists = $this->fetchOne($query);
            if ($exists) {
                return [
                    'success' => false,
                    'message' => 'Project number already exists'
                ];
            }
        }

        // Insert project data
        $this->decodePostedPlainText($data);
        $project_id = $this->query_insert($data);
        
        if (!$project_id) {
            return [
                'status' => 'error',
                'message' => 'Failed to create project'
            ];
        }

        // Add members if provided
        $members = [];
        $managers = [];
        if (isset($_POST['members']) && !empty($_POST['members'])) {
            $members = explode(',', $_POST['members']);
        }
        if (isset($_POST['managers']) && !empty($_POST['managers'])) {
            $managers = explode(',', $_POST['managers']);
        }
        $listAllUserIds = array_merge($members, $managers);
        $listAllUserIds = array_filter(array_map('intval', $listAllUserIds));
        $listAllUserIds = array_unique($listAllUserIds);
        $listAllUsers = $this->getListUserName($listAllUserIds);
        // Index by user id để addMember nhận đúng userid
        $users_by_id = [];
        foreach ($listAllUsers as $u) {
            $users_by_id[(int)$u['id']] = $u;
        }

        // Add managers if provided
        if (isset($_POST['managers']) && !empty($_POST['managers'])) {
            foreach ($managers as $user_id) {
                if (!empty($user_id)) {
                    $uid = intval($user_id);
                    $username = isset($users_by_id[$uid]) ? $users_by_id[$uid]['userid'] : '';
                    $this->addMember($project_id, $uid, $username, 'manager');
                }
            }
        }
        
        if (isset($_POST['members']) && !empty($_POST['members'])) {
            foreach ($members as $user_id) {
                if (!empty($user_id)) {
                    $uid = intval($user_id);
                    $username = isset($users_by_id[$uid]) ? $users_by_id[$uid]['userid'] : '';
                    $this->addMember($project_id, $uid, $username, 'member');
                }
            }
        }

        
        $this->notifyProjectCreated($project_id, $data['name'], array_column($listAllUsers, 'userid'));
        $this->logProjectAction($project_id, 'created', '案件作成', '', '');

        // Khi tạo dự án con: tạo 2 task mặc định (đồng bộ 2 bản vẽ kèm giá theo % tổng tiền)
        $this->createChildProjectDefaultTasks($project_id, $data);
        $this->ensureParentRequestsIncludeChildDepartment(
            isset($data['parent_project_id']) ? $data['parent_project_id'] : 0,
            isset($data['department_id']) ? $data['department_id'] : 0
        );

        return [
            'status' => 'success',
            'project_id' => $project_id,
            'message' => 'Project created successfully'
        ];
    }

    // Lấy danh sách username từ danh sách id người dùng
    function getListUserName($listUserIds) {
        $listAllUserIds = array_map('intval', $listUserIds);
        $listAllUserIds = array_unique($listAllUserIds);
        $listAllUsers = [];
        if (!empty($listUserIds)) {
            $placeholders = str_repeat('%d,', count($listAllUserIds) - 1) . '%d';
            $query = sprintf("SELECT id, userid FROM " . DB_PREFIX . "user WHERE id IN ($placeholders)", ...$listAllUserIds); 
            $listAllUsers = $this->fetchAll($query);
        }
        return $listAllUsers;
    }

    /**
     * Validate client version against DB for optimistic locking.
     */
    private function assertProjectVersionMatches(array $old) {
        if (!array_key_exists('version', $_POST)) {
            return [
                'ok' => false,
                'response' => [
                    'status' => 'error',
                    'error' => 'version_required',
                    'message' => 'バージョン情報がありません。ページを再読み込みしてください。',
                ],
            ];
        }
        $clientVersion = intval($_POST['version']);
        $dbVersion = intval($old['version'] ?? 1);
        if ($clientVersion !== $dbVersion) {
            return [
                'ok' => false,
                'response' => [
                    'status' => 'error',
                    'error' => 'version_conflict',
                    'message' => '他のユーザーが先に更新しました。最新の内容を読み込んでから、もう一度編集してください。',
                    'current_version' => $dbVersion,
                ],
            ];
        }
        return ['ok' => true, 'expected_version' => $dbVersion];
    }

    /**
     * Validate client payment_version against DB for 決済情報 optimistic locking.
     */
    private function assertPaymentVersionMatches(array $old) {
        if (!array_key_exists('payment_version', $_POST)) {
            return [
                'ok' => false,
                'response' => [
                    'status' => 'error',
                    'error' => 'version_required',
                    'message' => '決済情報のバージョン情報がありません。ページを再読み込みしてください。',
                ],
            ];
        }
        $clientVersion = intval($_POST['payment_version']);
        $dbVersion = intval($old['payment_version'] ?? 1);
        if ($clientVersion !== $dbVersion) {
            return [
                'ok' => false,
                'response' => [
                    'status' => 'error',
                    'error' => 'version_conflict',
                    'message' => '他のユーザーが先に決済情報を更新しました。最新の内容を読み込んでから、もう一度編集してください。',
                    'current_payment_version' => $dbVersion,
                ],
            ];
        }
        return ['ok' => true, 'expected_version' => $dbVersion];
    }

    /**
     * UPDATE payment_version only; does not bump project version.
     */
    private function performVersionedPaymentUpdate($id, array $data, $expectedVersion) {
        $newVersion = intval($expectedVersion) + 1;
        $data['payment_version'] = $newVersion;
        $result = $this->query_update($data, [
            'id' => intval($id),
            'payment_version' => intval($expectedVersion),
        ]);
        if (!$result) {
            return [
                'ok' => false,
                'response' => [
                    'status' => 'error',
                    'error' => 'version_conflict',
                    'message' => '他のユーザーが先に決済情報を更新しました。最新の内容を読み込んでから、もう一度編集してください。',
                    'current_payment_version' => $newVersion,
                ],
            ];
        }
        return ['ok' => true, 'payment_version' => $newVersion];
    }

    /**
     * UPDATE with version increment; fails when row version changed concurrently.
     */
    /** Plain-text project columns that edit forms post back (never HTML such as description). */
    private static $plainTextProjectFields = array(
        'name', 'project_number', 'building_branch', 'building_size', 'building_type', 'building_number',
        'project_order_type', 'tags', 'payment_note', 'estimate_number', 'invoice_number',
        'caily_nouki_status', 'guis_nouki_status', 'guis_receiver',
        'energy_drawing_share_reason', 'energy_drawing_share_note',
    );

    /**
     * Every API response is entity-encoded (Model::sanitize), and edit forms post the text
     * they were given, so "A & B" came back as "A &amp; B", was stored like that and gained
     * another "amp;" on each save. Undo exactly that encoding once before writing. Text that
     * was posted unencoded contains no such entities and is left as it is.
     */
    private function decodePostedPlainText(array &$data) {
        foreach (self::$plainTextProjectFields as $field) {
            if (isset($data[$field]) && is_string($data[$field]) && strpos($data[$field], '&') !== false) {
                $data[$field] = htmlspecialchars_decode($data[$field], ENT_QUOTES);
            }
        }
        // custom_fields is a JSON list of {label, value}: decode inside the values so the
        // JSON syntax itself is never touched. &quot; is left alone: the client already
        // restores quotes before parsing, and a composite value may hold nested JSON.
        if (isset($data['custom_fields']) && is_string($data['custom_fields']) && strpos($data['custom_fields'], '&') !== false) {
            $fields = json_decode($data['custom_fields'], true);
            if (is_array($fields)) {
                array_walk_recursive($fields, function (&$value) {
                    if (is_string($value) && strpos($value, '&') !== false) {
                        $value = str_replace(
                            array('&lt;', '&gt;', '&#039;', '&#39;', '&amp;'),
                            array('<', '>', "'", "'", '&'),
                            $value
                        );
                    }
                });
                $encoded = json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if ($encoded !== false) {
                    $data['custom_fields'] = $encoded;
                }
            }
        }
    }

    private function performVersionedProjectUpdate($id, array $data, $expectedVersion) {
        $newVersion = intval($expectedVersion) + 1;
        $data['version'] = $newVersion;
        $result = $this->query_update($data, [
            'id' => intval($id),
            'version' => intval($expectedVersion),
        ]);
        if (!$result) {
            return [
                'ok' => false,
                'response' => [
                    'status' => 'error',
                    'error' => 'version_conflict',
                    'message' => '他のユーザーが先に更新しました。最新の内容を読み込んでから、もう一度編集してください。',
                    'current_version' => $newVersion,
                ],
            ];
        }
        return ['ok' => true, 'version' => $newVersion];
    }

    
    function update() {
        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
        if (!$id) return ['status' => 'error', 'error' => 'No project id'];
        // Phase 4.1 – Permission check for project update (AI-triggered or any caller).
        // Same rule as the form (canEditProject): canUserEditProject(), or an involved user
        // whose department rule has 案件編集 (project_edit).
        if (!$this->canUserQuickEditProject($id)) {
            return ['status' => 'error', 'error' => 'Forbidden', 'http_status' => 403];
        }
        $old = $this->getById($id);
        if (!$old) {
            return ['status' => 'error', 'error' => 'Project not found'];
        }

        $versionCheck = $this->assertProjectVersionMatches($old);
        if (!$versionCheck['ok']) {
            return $versionCheck['response'];
        }
        $expectedVersion = $versionCheck['expected_version'];

        // Sensitive fields (amount, name, start_date, end_date, caily_nouki, guis_nouki, tantou) require project_manager or administrator
        $sensitiveFields = ['amount', 'name', 'start_date', 'end_date', 'caily_nouki', 'guis_nouki', 'tantou'];
        $changingSensitive = false;
        foreach ($sensitiveFields as $field) {
            if (!array_key_exists($field, $_POST)) {
                continue;
            }
            $newVal = isset($_POST[$field]) ? trim((string)$_POST[$field]) : '';
            $oldVal = isset($old[$field]) ? $old[$field] : '';
            if ($field === 'amount') {
                if (floatval($_POST[$field]) != floatval($oldVal)) {
                    $changingSensitive = true;
                    break;
                }
            } elseif ($newVal !== (is_string($oldVal) ? trim($oldVal) : (string)$oldVal)) {
                $changingSensitive = true;
                break;
            }
        }
        // if ($changingSensitive && !$this->canUserEditProjectSensitiveFields($id)) {
        //     return ['status' => 'error', 'error' => 'Forbidden: only project_manager or administrator can change amount, name, dates (start_date, end_date, caily_nouki, guis_nouki), or tantou', 'http_status' => 403];
        // }

        // Chỉ cập nhật các trường có trong request; trường không gửi lên không bị ghi đè
        $data = array(
            'updated_at' => date('Y-m-d H:i:s'),
            'updated_by' => $_SESSION['userid']
        );
        if (array_key_exists('name', $_POST)) {
            $data['name'] = $this->stripAllSpaces($this->validateUTF8MB4($_POST['name']));
        }
        if (array_key_exists('description', $_POST)) {
            require_once DIR_LIBRARY . 'HtmlSanitizer.php';
            $data['description'] = HtmlSanitizer::clean($this->validateUTF8MB4($_POST['description']));
        }
        if (array_key_exists('building_branch', $_POST)) {
            $data['building_branch'] = $_POST['building_branch'];
        }
        if (array_key_exists('building_size', $_POST)) {
            $data['building_size'] = $_POST['building_size'];
        }
        if (array_key_exists('building_type', $_POST)) {
            $data['building_type'] = $_POST['building_type'];
        }
        if (array_key_exists('building_number', $_POST)) {
            $data['building_number'] = $_POST['building_number'];
        }
        if (array_key_exists('project_number', $_POST)) {
            $data['project_number'] = $_POST['project_number'];
        }
        if (array_key_exists('status', $_POST)) {
            $data['status'] = $_POST['status'];
        }
        if (array_key_exists('project_order_type', $_POST)) {
            $data['project_order_type'] = $_POST['project_order_type'];
        }
        if (array_key_exists('priority', $_POST)) {
            $data['priority'] = $_POST['priority'];
        }
        if (array_key_exists('estimate_status', $_POST)) {
            $data['estimate_status'] = $_POST['estimate_status'];
        }
        if (array_key_exists('invoice_status', $_POST)) {
            $data['invoice_status'] = $_POST['invoice_status'];
        }
        if (array_key_exists('tags', $_POST)) {
            $data['tags'] = $_POST['tags'];
        }
        if (array_key_exists('amount', $_POST)) {
            $data['amount'] = floatval($_POST['amount']);
        }
        if (array_key_exists('teams', $_POST)) {
            $data['teams'] = $_POST['teams'];
        }
        if (array_key_exists('progress', $_POST)) {
            $data['progress'] = intval($_POST['progress']);
        }
        if (array_key_exists('department_id', $_POST)) {
            $data['department_id'] = intval($_POST['department_id']);
        }
        if (array_key_exists('parent_project_id', $_POST)) {
            $data['parent_project_id'] = intval($_POST['parent_project_id']);
        }
        if (array_key_exists('is_kadai', $_POST)) {
            $data['is_kadai'] = intval($_POST['is_kadai']);
        }
        if (array_key_exists('department_custom_fields_set_id', $_POST) && $_POST['department_custom_fields_set_id'] != '') {
            $data['department_custom_fields_set_id'] = $_POST['department_custom_fields_set_id'];
        }
        if (array_key_exists('custom_fields', $_POST) && $_POST['custom_fields'] != '') {
            $data['custom_fields'] = $_POST['custom_fields'];
        }
        // Handle datetime fields - empty string clears to NULL
        $nullDatetimeFields = [];
        if (array_key_exists('start_date', $_POST)) {
            $val = isset($_POST['start_date']) ? trim($_POST['start_date']) : '';
            if ($val !== '') {
                $parsed = $this->normalize_datetime_with_default($val, '09:00');
                if ($parsed !== null) {
                    $data['start_date'] = $parsed;
                } else {
                    $nullDatetimeFields[] = 'start_date';
                }
            } else {
                $nullDatetimeFields[] = 'start_date';
            }
        }
        if (array_key_exists('end_date', $_POST)) {
            $val = isset($_POST['end_date']) ? trim($_POST['end_date']) : '';
            if ($val !== '') {
                $parsed = $this->normalize_datetime_with_default($val, '18:00');
                if ($parsed !== null) {
                    $data['end_date'] = $parsed;
                } else {
                    $nullDatetimeFields[] = 'end_date';
                }
            } else {
                $nullDatetimeFields[] = 'end_date';
            }
        }
        if (array_key_exists('tantou', $_POST)) {
            $data['tantou'] = (isset($_POST['tantou']) && $_POST['tantou'] !== '' && in_array($_POST['tantou'], ['CAILY', 'GUIS'], true)) ? $_POST['tantou'] : null;
        }
        // nouki / actual_end: date-only → 18:00
        if (array_key_exists('caily_nouki', $_POST)) {
            $val = isset($_POST['caily_nouki']) ? trim($_POST['caily_nouki']) : '';
            if ($val !== '') {
                $parsed = $this->normalize_datetime_with_default($val, '18:00');
                if ($parsed !== null) {
                    $data['caily_nouki'] = $parsed;
                } else {
                    $nullDatetimeFields[] = 'caily_nouki';
                }
            } else {
                $nullDatetimeFields[] = 'caily_nouki';
            }
        }
        if (array_key_exists('caily_nouki_status', $_POST)) {
            $data['caily_nouki_status'] = trim((string)$_POST['caily_nouki_status']);
        }
        if (array_key_exists('guis_nouki', $_POST)) {
            $val = isset($_POST['guis_nouki']) ? trim($_POST['guis_nouki']) : '';
            if ($val !== '') {
                $parsed = $this->normalize_datetime_with_default($val, '18:00');
                if ($parsed !== null) {
                    $data['guis_nouki'] = $parsed;
                } else {
                    $nullDatetimeFields[] = 'guis_nouki';
                }
            } else {
                $nullDatetimeFields[] = 'guis_nouki';
            }
        }
        if (array_key_exists('guis_nouki_status', $_POST)) {
            $data['guis_nouki_status'] = trim((string)$_POST['guis_nouki_status']);
        }
        $this->applyEnergyDrawingShareFromPost($data, $old);
        $this->applyEnergyFields(
            $data,
            isset($data['department_id']) ? $data['department_id'] : (isset($old['department_id']) ? $old['department_id'] : 0),
            $old
        );
        if (array_key_exists('actual_end_date', $_POST)) {
            $val = isset($_POST['actual_end_date']) ? trim($_POST['actual_end_date']) : '';
            if ($val !== '') {
                $parsed = $this->normalize_datetime_with_default($val, '18:00');
                if ($parsed !== null) {
                    $data['actual_end_date'] = $parsed;
                } else {
                    $nullDatetimeFields[] = 'actual_end_date';
                }
            } else {
                $nullDatetimeFields[] = 'actual_end_date';
            }
        }

        // Auto-set progress to 100 when status is being set to completed
        if (isset($data['status']) && $data['status'] === 'completed') {
            $data['progress'] = 100;
        }
        // 実終了日: the moment the project becomes 完了, when neither the form nor the record has one
        if (isset($data['status']) && $data['status'] === 'completed'
            && (!$old || $old['status'] !== 'completed')
            && empty($data['actual_end_date']) && empty($old['actual_end_date'])) {
            $data['actual_end_date'] = date('Y-m-d H:i:s');
            $nullDatetimeFields = array_values(array_diff(isset($nullDatetimeFields) ? $nullDatetimeFields : [], ['actual_end_date']));
        }

        $this->applyProgressStartedAt($old, $data);

        $nullScalarFields = [];
        if (array_key_exists('customer_id', $_POST)) {
            $customerId = trim((string)$_POST['customer_id']);
            if ($customerId !== '' && $customerId !== '0') {
                $data['customer_id'] = intval($customerId);
            } else {
                $nullScalarFields[] = 'customer_id';
            }
        }
        if (array_key_exists('guis_receiver', $_POST)) {
            $guisReceiver = trim((string)$_POST['guis_receiver']);
            if ($guisReceiver !== '') {
                $data['guis_receiver'] = $this->validateUTF8MB4($guisReceiver);
            } else {
                $nullScalarFields[] = 'guis_receiver';
            }
        }
        if (array_key_exists('yotei', $_POST)) {
            $normalized = $this->normalizeYoteiValue($_POST['yotei']);
            if ($normalized !== null) {
                $data['yotei'] = $normalized;
            } else {
                $nullScalarFields[] = 'yotei';
            }
        }
        
        $this->decodePostedPlainText($data);
        try {
        $versionedUpdate = $this->performVersionedProjectUpdate($id, $data, $expectedVersion);
        if (!$versionedUpdate['ok']) {
            return $versionedUpdate['response'];
        }
        $result = true;
        $newProjectVersion = $versionedUpdate['version'];
        
        // Handle NULL datetime fields separately
        if ($result && !empty($nullDatetimeFields)) {
            $setParts = [];
            foreach ($nullDatetimeFields as $field) {
                $setParts[] = sprintf("`%s` = NULL", $this->escape($field));
            }
            if (!empty($setParts)) {
                $query = sprintf("UPDATE %s SET %s WHERE id = %d", $this->table, implode(', ', $setParts), $id);
                $this->query($query);
            }
        }
        if ($result && !empty($nullScalarFields)) {
            $setParts = [];
            foreach ($nullScalarFields as $field) {
                $setParts[] = sprintf("`%s` = NULL", $this->escape($field));
            }
            if (!empty($setParts)) {
                $query = sprintf("UPDATE %s SET %s WHERE id = %d", $this->table, implode(', ', $setParts), $id);
                $this->query($query);
            }
        }
        } catch (Exception $e) {
            error_log('Project update error: ' . $e->getMessage());
            return ['status' => 'error', 'error' => 'Database error: ' . $e->getMessage()];
        }

        // Khi tổng tiền dự án thay đổi: tự động sửa giá 2 bản vẽ mặc định (chỉ dự án con)
        if ($result && isset($data['amount'])) {
            $oldAmount = isset($old['amount']) ? floatval($old['amount']) : 0;
            $newAmount = floatval($data['amount']);
            $isChild = !empty($old['parent_project_id']) && (int)$old['parent_project_id'] > 0;
            if ($isChild && (abs($oldAmount - $newAmount) > 0.0001)) {
                require_once __DIR__ . '/drawing.php';
                $drawingModel = new Drawing();
                $drawingModel->autoCalculateAllDrawingPricesForProject($id);
            }
        }

        // Cập nhật người được gán task「お客様との連絡・調整・納品対応」theo GUIS 受付者 (dự án con)
        if ($result && !empty($old['parent_project_id']) && (int) $old['parent_project_id'] > 0
            && array_key_exists('guis_receiver', $_POST)) {
            $this->syncChildProjectDefaultContactTaskGuisAssignee($id);
        }

      
      
        // Members / managers. Only the rows that actually change are touched, inside one
        // transaction: the old "delete every row, then insert again" lost all members and
        // managers when the request failed half way, and dropped the managers whenever
        // only `members` was posted.
        $membersPosted = $result && isset($_POST['members']);
        $managersPosted = $result && isset($_POST['managers']);
        if ($membersPosted || $managersPosted) {
            $toIdList = function ($csv) {
                return array_values(array_unique(array_filter(array_map('intval', explode(',', (string)$csv)))));
            };
            $projectNumberForNotify = isset($data['project_number']) ? $data['project_number'] : ($old['project_number'] ?? '');
            $projectNameForNotify = isset($data['name']) ? $data['name'] : ($old['name'] ?? '');

            $exist_managers = $this->getMembers(['project_id' => $id, 'role' => 'manager']);
            $exist_members = $this->getMembers(['project_id' => $id, 'role' => 'member']);
            $exist_managers_ids = array_map('intval', array_column($exist_managers, 'user_id'));
            $exist_members_ids = array_map('intval', array_column($exist_members, 'user_id'));

            $managers = $managersPosted ? $toIdList($_POST['managers']) : [];
            // A user posted in both lists is a manager
            $members = $membersPosted ? array_values(array_diff($toIdList($_POST['members']), $managers)) : [];

            $new_members = $membersPosted ? array_values(array_diff($members, $exist_members_ids)) : [];
            $removed_members = $membersPosted ? array_values(array_diff($exist_members_ids, $members)) : [];
            $new_managers = $managersPosted ? array_values(array_diff($managers, $exist_managers_ids)) : [];
            $removed_managers = $managersPosted ? array_values(array_diff($exist_managers_ids, $managers)) : [];

            // userid (login name) of everyone added or removed, keyed by numeric id
            $useridById = [];
            $changedIds = array_values(array_unique(array_merge($new_members, $removed_members, $new_managers, $removed_managers)));
            if (!empty($changedIds)) {
                $rows = $this->fetchAll("SELECT id, userid FROM " . DB_PREFIX . "user WHERE id IN (" . implode(',', $changedIds) . ")");
                foreach ($rows as $row) {
                    $useridById[intval($row['id'])] = $row['userid'];
                }
            }
            $useridsOf = function (array $ids) use ($useridById) {
                $list = [];
                foreach ($ids as $uid) {
                    if (isset($useridById[$uid])) {
                        $list[] = $useridById[$uid];
                    }
                }
                return $list;
            };

            $memberTable = DB_PREFIX . "project_members";
            $projectWhere = " WHERE project_id = " . intval($id);
            mysqli_begin_transaction($this->handler);
            try {
                if (!empty($removed_managers)) {
                    $this->query("DELETE FROM " . $memberTable . $projectWhere . " AND role = 'manager' AND user_id IN (" . implode(',', $removed_managers) . ")");
                }
                if (!empty($removed_members)) {
                    $this->query("DELETE FROM " . $memberTable . $projectWhere . " AND role = 'member' AND user_id IN (" . implode(',', $removed_members) . ")");
                }
                // A new manager who still has a member row is promoted: drop the member row first
                if (!empty($new_managers)) {
                    $this->query("DELETE FROM " . $memberTable . $projectWhere . " AND role = 'member' AND user_id IN (" . implode(',', $new_managers) . ")");
                }
                // addMember() skips users who already have a row, so only the new ones are inserted
                foreach ($new_members as $user_id) {
                    $this->addMember($id, $user_id, $useridById[$user_id] ?? '', 'member', true);
                }
                foreach ($new_managers as $user_id) {
                    $this->addMember($id, $user_id, $useridById[$user_id] ?? '', 'manager', true);
                }
                mysqli_commit($this->handler);
            } catch (Throwable $e) {
                mysqli_rollback($this->handler);
                $this->table = DB_PREFIX . 'projects';
                throw $e;
            }

            // Notifications call an external service: send them only after the commit
            if (!empty($new_members)) {
                $this->notifyMemberAdded($projectNumberForNotify, $id, $projectNameForNotify, $useridsOf($new_members), 'member');
            }
            if (!empty($removed_members)) {
                $this->notifyMemberRemoved($projectNumberForNotify, $id, $projectNameForNotify, $useridsOf($removed_members), 'member');
            }
            if (!empty($new_managers)) {
                $this->notifyMemberAdded($projectNumberForNotify, $id, $projectNameForNotify, $useridsOf($new_managers), 'manager');
            }
            if (!empty($removed_managers)) {
                $this->notifyMemberRemoved($projectNumberForNotify, $id, $projectNameForNotify, $useridsOf($removed_managers), 'manager');
            }
        }
        if ($result) {
            $this->logProjectUpdateByField($id, $data, $old, $nullDatetimeFields);
            $departmentId = isset($data['department_id']) ? intval($data['department_id']) : intval($old['department_id'] ?? 0);
            $parentProjectId = isset($data['parent_project_id']) ? intval($data['parent_project_id']) : intval($old['parent_project_id'] ?? 0);
            $resultStatus = isset($data['status']) ? $data['status'] : (isset($old['status']) ? $old['status'] : '');
            if ($resultStatus !== 'deleted') {
                $this->ensureParentRequestsIncludeChildDepartment($parentProjectId, $departmentId);
            }
            $projectName = isset($data['name']) ? $data['name'] : ($old['name'] ?? '');

            // Members/managers + 管理担当 of the assigned teams
            $notifyRecipientIds = $this->getProjectInteractionNotifyUserids($id);

            if (isset($data['caily_nouki_status']) && $data['caily_nouki_status'] !== $old['caily_nouki_status'] && $data['caily_nouki_status'] == '納品済み') {
               $this->notifyProjectCailyNouhinUpdated($id, $projectName, $this->getUserRealname(), $data['caily_nouki_status'], $notifyRecipientIds);
            }
            if (isset($data['guis_nouki_status']) && $data['guis_nouki_status'] !== $old['guis_nouki_status'] && $data['guis_nouki_status'] == '納品済み') {
                $this->notifyProjectGuisNoukiUpdated($id, $projectName, $this->getUserRealname(), $data['guis_nouki_status'], $notifyRecipientIds);
            }

            $teamsChanged = $this->didProjectTeamsChange($old, $data);
            if ($teamsChanged) {
                $oldTeamIds = $this->parseProjectTeamIds(isset($old['teams']) ? $old['teams'] : '');
                if (!empty($oldTeamIds)) {
                    $notifyRecipientIds = array_values(array_unique(array_merge(
                        $notifyRecipientIds,
                        $this->getTeamSupervisorUserids($oldTeamIds)
                    )));
                }
                $oldTeamsCsv = isset($old['teams']) ? (string)$old['teams'] : '';
                $newTeamsCsv = array_key_exists('teams', $data) ? (string)$data['teams'] : $oldTeamsCsv;
                $this->notifyProjectTeamsChanged(
                    $id,
                    $projectName,
                    $this->convertTeamIdsToNames($oldTeamsCsv),
                    $this->convertTeamIdsToNames($newTeamsCsv),
                    $notifyRecipientIds
                );
            }

            $importantChanges = $this->collectImportantProjectFieldChanges($old, $data, $nullDatetimeFields);
            if (!empty($importantChanges)) {
                $this->notifyProjectUpdated($id, $projectName, $importantChanges, $notifyRecipientIds);
            }

            // 完了 from the edit form: tell the linked projects of other departments (same as updateStatus)
            $oldStatus = isset($old['status']) ? (string) $old['status'] : '';
            if ($resultStatus === 'completed' && $oldStatus !== 'completed') {
                $this->notifyLinkedProjectsCompleted($id, $projectName, $departmentId, $parentProjectId, $notifyRecipientIds);
            }
            // 納品済み / 日程変更 from the edit form: also tell the linked projects of other departments
            $delivered = [];
            foreach (['caily' => 'CAILY', 'guis' => 'GUIS'] as $key => $label) {
                $field = $key . '_nouki_status';
                if (isset($data[$field]) && $data[$field] === '納品済み' && ($old[$field] ?? '') !== '納品済み') {
                    $delivered[] = $label;
                }
            }
            if (!empty($delivered)) {
                $this->notifyLinkedProjectsDelivered($id, $projectName, $departmentId, $parentProjectId, $delivered, $notifyRecipientIds);
            }
            $scheduleChanges = [];
            foreach ($importantChanges as $change) {
                if (in_array($change['field'], ['start_date', 'end_date', 'caily_nouki', 'guis_nouki'], true)) {
                    $scheduleChanges[$change['field']] = in_array($change['field'], $nullDatetimeFields, true) ? '' : ($data[$change['field']] ?? '');
                }
            }
            if (!empty($scheduleChanges)) {
                $this->notifyLinkedProjectsScheduleChanged($id, $projectName, $departmentId, $parentProjectId, $scheduleChanges, $notifyRecipientIds);
            }

            return ['status' => 'success', 'message' => 'Project updated successfully', 'version' => $newProjectVersion];
        } else {
            return ['status' => 'error', 'message' => 'Update failed'];
        }
    }

    /**
     * Normalize datetime for comparison so that "2026-01-30 09:00:00" and "2026-01-30 09:00" are equal.
     * Returns comparable string (Y-m-d H:i:s) or '' for empty.
     */
    private function normalizeDatetimeForCompare($val) {
        if ($val === null || $val === '') {
            return '';
        }
        $s = trim((string)$val);
        if ($s === '' || preg_match('/^0000-00-00/', $s)) {
            return '';
        }
        $ts = strtotime($s);
        return ($ts !== false) ? date('Y-m-d H:i:s', $ts) : $s;
    }

    /**
     * Extract raw value from a custom field item.
     */
    private function getCustomFieldItemValue($item) {
        if ($item === null) {
            return '';
        }
        if (is_scalar($item)) {
            return trim((string)$item);
        }
        if (is_array($item) && array_key_exists('value', $item)) {
            $v = $item['value'];
            return is_scalar($v) ? trim((string)$v) : '';
        }
        return '';
    }

    /**
     * Extract type from a custom field item.
     */
    private function getCustomFieldItemType($item) {
        if (!is_array($item) || !isset($item['type'])) {
            return '';
        }
        return trim((string)$item['type']);
    }

    /**
     * Compare custom field values (datetime normalized to avoid format-only diffs).
     */
    private function customFieldValuesEqual($old, $new) {
        $oldVal = $this->getCustomFieldItemValue($old);
        $newVal = $this->getCustomFieldItemValue($new);
        $type = $this->getCustomFieldItemType($new);
        if ($type === '') {
            $type = $this->getCustomFieldItemType($old);
        }
        if ($type === 'datetime') {
            return $this->normalizeDatetimeForCompare($oldVal) === $this->normalizeDatetimeForCompare($newVal);
        }
        return $oldVal === $newVal;
    }

    /**
     * Rút giá trị hiển thị từ custom field (object có 'value' hoặc scalar), không trả về JSON.
     */
    private function customFieldValueToDisplay($val) {
        $raw = $this->getCustomFieldItemValue($val);
        if ($raw === '') {
            return '';
        }
        $type = $this->getCustomFieldItemType($val);
        if ($type === 'datetime') {
            $norm = $this->normalizeDatetimeForCompare($raw);
            if ($norm !== '') {
                $ts = strtotime($norm);
                return ($ts !== false) ? date('Y/m/d H:i', $ts) : $raw;
            }
        }
        return $raw;
    }

    /**
     * Log each changed field separately; append " [AI]" when update was triggered by AI.
     * Chỉ ghi log khi dữ liệu thực sự thay đổi (datetime được chuẩn hóa để so sánh).
     */
    private function logProjectUpdateByField($project_id, $data, $old, $nullDatetimeFields = []) {
        $aiLabel = (isset($_POST['_ai_triggered']) && $_POST['_ai_triggered']) ? ' [AI]' : '';
        $datetimeFields = ['start_date', 'end_date', 'actual_end_date', 'caily_nouki', 'guis_nouki'];
        $fieldLabels = [
            'name' => '名前を変更',
            'description' => '説明を変更',
            'building_branch' => '建物支店を変更',
            'building_size' => '建物規模を変更',
            'building_type' => '建物タイプを変更',
            'building_number' => '建物番号を変更',
            'project_number' => '案件番号を変更',
            'status' => 'ステータスを変更',
            'project_order_type' => '受注形態を変更',
            'priority' => '優先度を変更',
            'estimate_status' => '見積状況を変更',
            'estimate_date' => '見積日を変更',
            'estimate_number' => '見積番号を変更',
            'estimate_application_amount' => '見積申請費を変更',
            'estimate_application_date' => '見積申請費日を変更',
            'estimate_application_status' => '見積申請費状況を変更',
            'estimate_design_amount' => '見積設計費を変更',
            'estimate_design_date' => '見積設計費日を変更',
            'estimate_design_status' => '見積設計費状況を変更',
            'invoice_status' => '請求状況を変更',
            'invoice_date' => '請求日を変更',
            'invoice_amount' => '請求金額を変更',
            'invoice_number' => '請求番号を変更',
            'invoice_application_amount' => '請求申請費を変更',
            'invoice_application_date' => '請求申請費日を変更',
            'invoice_application_status' => '請求申請費状況を変更',
            'invoice_design_amount' => '請求設計費を変更',
            'invoice_design_date' => '請求設計費日を変更',
            'invoice_design_status' => '請求設計費状況を変更',
            'payment_status' => '入金状況を変更',
            'payment_date' => '入金日を変更',
            'payment_amount' => '入金額を変更',
            'receipt_number' => '領収書番号を変更',
            'payment_note' => '決済備考を変更',
            'tags' => 'タグを変更',
            'amount' => '総額を変更',
            'teams' => 'チームを変更',
            'progress' => '進捗を変更',
            'department_id' => '部門を変更',
            'parent_project_id' => '親案件を変更',
            // 'is_kadai' => '課題を変更',
            // 'department_custom_fields_set_id' => 'カスタムフィールドセットを変更',
            'custom_fields' => 'custom_fieldsを変更',
            'start_date' => '開始日を変更',
            'end_date' => '終了日を変更',
            'tantou' => '担当を変更',
            'caily_nouki' => 'CAILY納期を変更',
            'guis_nouki' => 'GUIS納期を変更',
            'actual_end_date' => '実終了日を変更',
            'caily_nouki_status' => 'CAILY納期状況を変更',
            'guis_nouki_status' => 'GUIS納期状況を変更',
            'energy_drawing_share_status' => '省エネ図面共有を変更',
            'energy_drawing_share_reason' => '省エネ図面共有理由を変更',
            'energy_drawing_share_note' => '省エネ図面共有備考を変更',
            'yotei' => '予定工程を変更',
            'energy_materials' => '省エネ向け資料を変更',
            'energy_materials_memo' => '省エネ向け資料メモを変更',
            'application_review_agency' => '申請提出先の審査機関を変更',
            'bels_zeh_grade' => 'BELSのZEH等級を変更',
        ];
        $skipKeys = ['updated_at', 'updated_by'];
        foreach ($data as $key => $newVal) {
            if (in_array($key, $skipKeys, true)) {
                continue;
            }
            $oldVal = isset($old[$key]) ? $old[$key] : '';
            $oldStr = is_scalar($oldVal) ? (string)$oldVal : json_encode($oldVal);
            $newStr = is_scalar($newVal) ? (string)$newVal : json_encode($newVal);

            if ($key === 'yotei') {
                $oldObj = $this->parseYoteiField($oldVal);
                $newObj = $this->parseYoteiField($newVal);
                $oldStr = ($oldObj && !empty($oldObj['display'])) ? (string)$oldObj['display'] : '';
                $newStr = ($newObj && !empty($newObj['display'])) ? (string)$newObj['display'] : '';
                if ($oldStr === $newStr) {
                    continue;
                }
            }
            
            // custom_fields: so sánh theo label ổn định để tránh lệch khi thứ tự mảng thay đổi
            if ($key === 'custom_fields') {
                $oldArr = is_string($oldVal) ? (json_decode($oldVal, true) ?: []) : (is_array($oldVal) ? $oldVal : []);
                $newArr = is_string($newVal) ? (json_decode($newVal, true) ?: []) : (is_array($newVal) ? $newVal : []);

                $oldByLabel = [];
                foreach ($oldArr as $idx => $item) {
                    $label = '';
                    if (is_array($item) && isset($item['label'])) {
                        $label = trim((string)$item['label']);
                    }
                    if ($label === '') {
                        $label = '__index_' . (string)$idx;
                    }
                    $oldByLabel[$label] = $item;
                }

                $newByLabel = [];
                foreach ($newArr as $idx => $item) {
                    $label = '';
                    if (is_array($item) && isset($item['label'])) {
                        $label = trim((string)$item['label']);
                    }
                    if ($label === '') {
                        $label = '__index_' . (string)$idx;
                    }
                    $newByLabel[$label] = $item;
                }

                $allLabels = array_unique(array_merge(array_keys($oldByLabel), array_keys($newByLabel)));
                foreach ($allLabels as $fieldLabel) {
                    // Legacy composite companion 【〇】/【○】 — no longer used; skip noisy history
                    if (preg_match('/【(?:〇|○)】$/u', (string)$fieldLabel)) {
                        continue;
                    }
                    $o = array_key_exists($fieldLabel, $oldByLabel) ? $oldByLabel[$fieldLabel] : null;
                    $n = array_key_exists($fieldLabel, $newByLabel) ? $newByLabel[$fieldLabel] : null;
                    if (!$this->customFieldValuesEqual($o, $n)) {
                        $oldDisplay = $this->customFieldValueToDisplay($o);
                        $newDisplay = $this->customFieldValueToDisplay($n);
                        $labelDisplay = (is_array($n) && isset($n['label'])) ? trim((string)$n['label']) : ((is_array($o) && isset($o['label'])) ? trim((string)$o['label']) : '');
                        if ($labelDisplay === '' && strpos($fieldLabel, '__index_') !== 0) {
                            $labelDisplay = $fieldLabel;
                        }
                        $note = $labelDisplay . 'を変更';
                        $this->logProjectAction($project_id, 'updated', $note . $aiLabel, $oldDisplay ? $oldDisplay : 'null', $newDisplay ? $newDisplay : 'null');
                    }
                }
                continue;
            }
            
            // Nếu là teams, convert IDs thành names
            if ($key === 'teams') {
                $oldStr = $this->convertTeamIdsToNames($oldStr);
                $newStr = $this->convertTeamIdsToNames($newStr);
            }

            if ($key === 'status') {
                if ($oldStr !== $newStr) {
                    $this->logProjectAction($project_id, 'status_changed', 'ステータス変更' . $aiLabel, $oldStr, $newStr);
                }
                continue;
            }
            
            $changed = false;
            if (in_array($key, $datetimeFields, true)) {
                $oldNorm = $this->normalizeDatetimeForCompare($oldVal);
                $newNorm = $this->normalizeDatetimeForCompare($newVal);
                $changed = ($oldNorm !== $newNorm);
            } else {
                $changed = ($oldStr !== $newStr);
            }
            if ($changed) {
                $note = isset($fieldLabels[$key]) ? $fieldLabels[$key] : $key . 'を変更';
                // Không lưu nội dung origin/thay đổi cho một số trường (vd: description)
                $noValueLogFields = ['description'];
                $v1 = in_array($key, $noValueLogFields, true) ? '' : $oldStr;
                $v2 = in_array($key, $noValueLogFields, true) ? '' : $newStr;
                $this->logProjectAction($project_id, 'updated', $note . $aiLabel, $v1, $v2);
            }
        }
        foreach ($nullDatetimeFields as $field) {
            $oldVal = isset($old[$field]) ? $old[$field] : '';
            if ($this->normalizeDatetimeForCompare($oldVal) === '') {
                continue; // Cũ đã rỗng, không coi là thay đổi
            }
            $note = isset($fieldLabels[$field]) ? $fieldLabels[$field] : $field . 'を変更';
            $this->logProjectAction($project_id, 'updated', $note . $aiLabel, (string)$oldVal, '');
        }
    }


    function delete() {
        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
        if (!$id) return ['status' => 'error', 'error' => 'No project id'];
        // Phase 4.1 – Permission check for project delete (AI-triggered or any caller)
        if (!$this->canUserEditProject($id)) {
            return ['status' => 'error', 'error' => 'Forbidden', 'http_status' => 403];
        }
        $old = $this->getById($id);
        // version + 1: an edit form opened before this must not save the old status back
        $result = $this->query_update_versioned(['status' => 'cancelled'], ['id' => $id]);
        if ($result) {
            $this->logProjectAction($id, 'deleted', '案件を削除', $old['status'], 'cancelled');
            return ['status' => 'success'];
        } else {
            return ['status' => 'error', 'error' => 'Delete failed'];
        }
    }

    function getMembers($params = null) {
        // Handle both direct project_id parameter and params array from API
        $role = '';
        if (is_array($params)) {
            $project_id = isset($params['project_id']) ? $params['project_id'] : 0;
            $role = isset($params['role']) ? $params['role'] : '';
        } else {
            $project_id = $params;
        }
        // role comes straight from the request and is interpolated into the SQL below
        if (!in_array($role, array('manager', 'member', 'viewer'), true)) {
            $role = '';
        }

        $query = sprintf(
            "SELECT pm.*, u.realname as user_name, user_image, u.userid, u.user_ruby
            FROM " . DB_PREFIX . "project_members pm 
            LEFT JOIN " . DB_PREFIX . "user u ON pm.user_id = u.id 
            WHERE pm.project_id = %d %s 
            ORDER BY pm.created_at DESC",
            intval($project_id),
            $role ? "AND pm.role = '$role'" : ''
        );
        return $this->fetchAll($query);
    }

    function getTasks($projectId) {
        $query = sprintf(
            "SELECT t.*, u.realname as assigned_to_name
            FROM " . DB_PREFIX . "tasks t 
            LEFT JOIN " . DB_PREFIX . "user u ON t.assigned_to = u.id 
            WHERE t.project_id = %d 
            ORDER BY t.created_at DESC",
            intval($projectId)
        );
        return $this->fetchAll($query);
    }

    /**
     * Add a member to project. project_members: user_id = numeric (user.id), userid = string (user.userid).
     * @param int $project_id
     * @param int $user_id user.id (numeric), not userid string
     * @param string $username user.userid (string login), for project_members.userid
     */
    function addMember($project_id, $user_id, $username, $role = 'member', $log = true) {
        if(!$user_id) return false;
        // If username is not provided, get it from user_id
        if (!$username) {
            $user = $this->fetchOne("SELECT userid FROM " . DB_PREFIX . "user WHERE id = " . intval($user_id));
            if (!$user || !$user['userid']) {
                return false;
            }
            $username = $user['userid'];
        }
        
        // Check if member already exists
        $existing = $this->fetchOne(
            "SELECT id FROM " . DB_PREFIX . "project_members " .
            "WHERE project_id = " . intval($project_id) . " " .
            "AND user_id = " . intval($user_id)
        );
        if ($existing) {
            return false;
        }

        $data = array(
            'project_id' => $project_id,
            'user_id' => $user_id,
            'userid' => $username,
            'role' => $role,
            'created_at' => date('Y-m-d H:i:s')
        );
        $this->table = DB_PREFIX . 'project_members';
        $result = $this->query_insert($data);
        $this->table = DB_PREFIX . 'projects'; // Reset table back to projects
        
        if ($result && $log) {
            // Lấy tên user để log chi tiết hơn
            $user = $this->fetchOne("SELECT realname FROM " . DB_PREFIX . "user WHERE id = " . intval($user_id));
            $userName = isset($user['realname']) ? $user['realname'] : '';
            
            // Xác định là AI hay manual
            $isAi = (isset($_POST['_ai_triggered']) && $_POST['_ai_triggered']) ? true : false;
            $sourceLabel = $isAi ? '[AI]' : '[手動]';
            
            // Format note với tên user và role
            $roleLabel = ($role === 'manager') ? 'マネージャー' : 'メンバー';
            $note = $userName ? "メンバー追加 $sourceLabel: {$userName} ({$roleLabel})" : "メンバー追加 $sourceLabel: {$roleLabel}";
            
            $this->logProjectAction($project_id, 'member_added', $note, '', '');
        }
        
        return $result;
    }
    
    function addMemberApi($params = null) {
        // Get parameters from $_POST or $params array
        if (is_array($params)) {
            $project_id = isset($params['project_id']) ? intval($params['project_id']) : (isset($_POST['project_id']) ? intval($_POST['project_id']) : 0);
            $user_id = isset($params['user_id']) ? intval($params['user_id']) : (isset($_POST['user_id']) ? intval($_POST['user_id']) : 0);
            $role = isset($params['role']) ? $params['role'] : (isset($_POST['role']) ? $_POST['role'] : 'member');
        } else {
            $project_id = isset($_POST['project_id']) ? intval($_POST['project_id']) : 0;
            $user_id = isset($_POST['user_id']) ? intval($_POST['user_id']) : 0;
            $role = isset($_POST['role']) ? $_POST['role'] : 'member';
        }
        
        if(!$project_id || !$user_id) {
            return [
                'status' => 'error',
                'message' => 'Project ID and User ID are required'
            ];
        }
        // Editors may add anyone or change roles. Everyone else may only add themselves as a
        // plain member (the 参加 button); the same-department rule below still applies.
        // Self-join as 管理 exists only for 省エネ departments (their UI has no plain members),
        // and only for a first join: an existing member cannot promote themselves.
        $isSelfJoin = isset($_SESSION['id']) && intval($_SESSION['id']) === $user_id;
        if ($isSelfJoin && $role === 'manager') {
            $joinInfo = $this->fetchOne(
                "SELECT d.name AS department_name, " .
                "(SELECT COUNT(*) FROM " . DB_PREFIX . "project_members pm WHERE pm.project_id = p.id AND pm.user_id = " . $user_id . ") AS already_member " .
                "FROM " . DB_PREFIX . "projects p LEFT JOIN " . DB_PREFIX . "departments d ON d.id = p.department_id " .
                "WHERE p.id = " . $project_id
            );
            $isEnergyDepartment = $joinInfo && strpos((string)$joinInfo['department_name'], '省エネ') !== false;
            if (!$isEnergyDepartment || (int)$joinInfo['already_member'] > 0) {
                $isSelfJoin = false;
            }
        }
        if (!$isSelfJoin && !$this->canUserEditProject($project_id)) {
            return ['status' => 'error', 'message' => 'Forbidden', 'http_status' => 403];
        }
        
        // Get project to check department
        $project = $this->fetchOne("SELECT department_id FROM " . DB_PREFIX . "projects WHERE id = " . intval($project_id));
        if (!$project) {
            return [
                'status' => 'error',
                'message' => 'Project not found'
            ];
        }
        
        // Check if project has a department
        if (!$project['department_id']) {
            return [
                'status' => 'error',
                'message' => 'Project does not have a department assigned'
            ];
        }
        
        // Get username from user_id
        $user = $this->fetchOne("SELECT userid FROM " . DB_PREFIX . "user WHERE id = " . intval($user_id));
        if (!$user || !$user['userid']) {
            return [
                'status' => 'error',
                'message' => 'User not found'
            ];
        }
        $username = $user['userid'];
        
        // Check if user to be added is in the same department as the project
        $userToAddDepartmentCheck = $this->fetchOne(
            "SELECT * FROM " . DB_PREFIX . "user_department ud " .
            "WHERE ud.department_id = " . intval($project['department_id']) . " " .
            "AND ud.userid = '" . $this->escape($username) . "' LIMIT 1"
        );
        
        // Allow admin to add members regardless of department
        $isAdmin = $_SESSION['authority'] == 'administrator';
        
        // Check if user to be added is in the same department (unless admin)
        if (!$isAdmin && !$userToAddDepartmentCheck) {
            return [
                'status' => 'error',
                'message' => '同じ部署のユーザーのみ参加できます'
            ];
        }
        
        // Check if member already exists; allow changing role (member <-> manager)
        $existing = $this->fetchOne(
            "SELECT id, role FROM " . DB_PREFIX . "project_members " .
            "WHERE project_id = " . intval($project_id) . " " .
            "AND user_id = " . intval($user_id)
        );
        if ($existing) {
            $currentRole = isset($existing['role']) ? $existing['role'] : 'member';
            $newRole = ($role === 'manager') ? 'manager' : 'member';
            if ($currentRole === $newRole) {
                return [
                    'status' => 'success',
                    'message' => 'User already has this role'
                ];
            }
            $result = $this->updateMemberRole($project_id, $user_id, $newRole);
            return $result
                ? ['status' => 'success', 'message' => 'Role updated to ' . $newRole, 'version' => $this->bumpProjectVersion($project_id)]
                : ['status' => 'error', 'message' => 'Failed to update role'];
        }

        // Call the original addMember method
        $result = $this->addMember($project_id, $user_id, $username, $role);

        if ($result) {
            return [
                'status' => 'success',
                'message' => 'Member added successfully',
                'version' => $this->bumpProjectVersion($project_id)
            ];
        }
        
        return [
            'status' => 'error',
            'message' => 'Failed to add member'
        ];
    }

    /**
     * Update a project member's role (member <-> manager).
     * @param int $project_id
     * @param int $user_id user.id (numeric)
     * @param string $role 'member' or 'manager'
     */
    function updateMemberRole($project_id, $user_id, $role) {
        $role = ($role === 'manager') ? 'manager' : 'member';
        $this->table = DB_PREFIX . 'project_members';
        
        // Lấy role cũ và tên user trước khi update
        $existing = $this->fetchOne(
            "SELECT pm.role, u.realname " .
            "FROM " . DB_PREFIX . "project_members pm " .
            "LEFT JOIN " . DB_PREFIX . "user u ON pm.user_id = u.id " .
            "WHERE pm.project_id = " . intval($project_id) . " AND pm.user_id = " . intval($user_id)
        );
        $oldRole = isset($existing['role']) ? $existing['role'] : '';
        $userName = isset($existing['realname']) ? $existing['realname'] : '';
        
        $result = $this->query_update(
            ['role' => $role],
            ['project_id' => intval($project_id), 'user_id' => intval($user_id)]
        );
        $this->table = DB_PREFIX . 'projects';
        if ($result) {
            // Xác định là AI hay manual
            $isAi = (isset($_POST['_ai_triggered']) && $_POST['_ai_triggered']) ? true : false;
            $sourceLabel = $isAi ? '[AI]' : '';
            
            // Format note với tên user và role
            $roleLabel = ($role === 'manager') ? 'マネージャー' : 'メンバー';
            $oldRoleLabel = ($oldRole === 'manager') ? 'マネージャー' : 'メンバー';
            $note = $userName ? "権限変更 $sourceLabel: {$userName} ({$oldRoleLabel} → {$roleLabel})" : "権限変更 $sourceLabel: {$oldRoleLabel} → {$roleLabel}";
            
            $this->logProjectAction($project_id, 'member_role_updated', $note, $oldRole, $role);
        }
        return $result;
    }

    /**
     * Remove a member from project. $user_id = numeric id (user.id), not userid string.
     * project_members: user_id = numeric, userid = string login.
     */
    function removeMember($project_id, $user_id) {
        // Lấy thông tin user và role trước khi xóa để log
        $existing = $this->fetchOne(
            "SELECT pm.role, u.realname " .
            "FROM " . DB_PREFIX . "project_members pm " .
            "LEFT JOIN " . DB_PREFIX . "user u ON pm.user_id = u.id " .
            "WHERE pm.project_id = " . intval($project_id) . " AND pm.user_id = " . intval($user_id)
        );
        $role = isset($existing['role']) ? $existing['role'] : '';
        $userName = isset($existing['realname']) ? $existing['realname'] : '';
        
        $this->table = DB_PREFIX . 'project_members';
        $result = $this->query_delete(['project_id' => intval($project_id), 'user_id' => intval($user_id)]);
        $this->table = DB_PREFIX . 'projects'; // Reset table back to projects
        
        if ($result) {
            // Xác định là AI hay manual
            $isAi = (isset($_POST['_ai_triggered']) && $_POST['_ai_triggered']) ? true : false;
            $sourceLabel = $isAi ? '[AI]' : '';
            
            // Format note với tên user và role
            $roleLabel = ($role === 'manager') ? 'マネージャー' : 'メンバー';
            $note = $userName ? "メンバー削除 $sourceLabel: {$userName} ({$roleLabel})" : "メンバー削除 $sourceLabel: {$roleLabel}";
            
            $this->logProjectAction($project_id, 'member_removed', $note, '', '');
        }
        
        return $result;
    }

    /**
     * Explicit project columns for detail getById (avoid SELECT p.*).
     * Schema typo buiding_number → DB building_number; extras not in schema.
     */
    private function getProjectDetailColumnSql() {
        $parts = [];
        $seen = [];
        foreach (array_keys($this->schema) as $col) {
            if ($col === 'buiding_number') {
                $col = 'building_number';
            }
            if (isset($seen[$col])) {
                continue;
            }
            $seen[$col] = true;
            $parts[] = 'p.`' . str_replace('`', '', $col) . '`';
        }
        foreach (['customer_id', 'guis_receiver', 'custom_fields', 'department_custom_fields_set_id'] as $extra) {
            if (isset($seen[$extra])) {
                continue;
            }
            $seen[$extra] = true;
            $parts[] = 'p.`' . $extra . '`';
        }
        return implode(",\n            ", $parts);
    }

    function getById($params = null) {
        // Handle both direct ID parameter and params array from API
        if (is_array($params)) {
            $id = isset($params['id']) ? $params['id'] : 0;
        } else {
            $id = $params;
        }
        
        $user_id = $_SESSION['id'];
        
        $projectId = intval($id);
        $query = sprintf(
            "SELECT %s,
            d.name as department_name,
            c.name as contact_name, c.company_name, c.branch as branch_name, c.category_id as category_id,
            pp.construction_number as parent_construction_number,
            pp.project_name as parent_project_name,
            pp.requests as parent_requests
            FROM {$this->table} p 
            LEFT JOIN " . DB_PREFIX . "departments d ON p.department_id = d.id
            LEFT JOIN " . DB_PREFIX . "customer c ON c.id = SUBSTRING_INDEX(p.customer_id, ',', 1)
            LEFT JOIN " . DB_PREFIX . "parent_projects pp ON pp.id = p.parent_project_id
            WHERE p.id = %d",
            $this->getProjectDetailColumnSql(),
            $projectId
        );
        
        $project = $this->fetchOne($query);
        
        if ($project) {
            $this->attachProjectDetailAggregates($project, $user_id);
            $project['quotation_status'] = $this->getQuotationStatus($id);
            $project['version'] = isset($project['version']) ? intval($project['version']) : 1;
            $project['payment_version'] = isset($project['payment_version']) ? intval($project['payment_version']) : 1;
            $project['yotei'] = $this->parseYoteiField(isset($project['yotei']) ? $project['yotei'] : null);
            $project['has_energy_sibling'] = $this->hasEnergySavingSiblingProject($project) ? 1 : 0;
            $project['task_weight_mode'] = $this->isTaskWeightModeProject($projectId) ? 1 : 0;
            // 会社名 as on 案件一覧: the project's own customer, else the 建物's (決済情報 default lines)
            $project['effective_company_name'] = $this->getEffectiveCompanyNameForProject($projectId);
            $project['payment_items'] = $this->getPaymentItemsForProject($project);
            $project['payment_item_types'] = $this->getPaymentItemTypeSuggestions();
            $project['closed_months'] = $this->getClosedMonthsForDepartment($project['department_id'] ?? 0);
        }
        
        return $project;
    }
    
    /**
     * Toggle favorite status for a project
     */
    function toggleFavorite($params = null) {
        $project_id = isset($_POST['project_id']) ? intval($_POST['project_id']) : 0;
        $user_id = $_SESSION['id'];
        
        if (!$project_id || !$user_id) {
            return array(
                'status' => 'error',
                'message' => 'Invalid parameters'
            );
        }
        
        // Check if favorite exists
        $checkQuery = sprintf(
            "SELECT id FROM " . DB_PREFIX . "project_favorites 
             WHERE project_id = %d AND user_id = %d",
            $project_id,
            $user_id
        );
        $existing = $this->fetchOne($checkQuery);
        
        if ($existing) {
            // Remove favorite
            $deleteQuery = sprintf(
                "DELETE FROM " . DB_PREFIX . "project_favorites 
                 WHERE project_id = %d AND user_id = %d",
                $project_id,
                $user_id
            );
            $this->query($deleteQuery);
            return array(
                'status' => 'success',
                'is_favorite' => false,
                'message' => 'お気に入りから削除しました'
            );
        } else {
            // Add favorite
            $insertQuery = sprintf(
                "INSERT INTO " . DB_PREFIX . "project_favorites (project_id, user_id, created_at) 
                 VALUES (%d, %d, NOW())",
                $project_id,
                $user_id
            );
            $this->query($insertQuery);
            return array(
                'status' => 'success',
                'is_favorite' => true,
                'message' => 'お気に入りに追加しました'
            );
        }
    }

    /**
     * Clear all favorites for current user
     */
    function clearAllFavorites($params = null) {
        $user_id = $_SESSION['id'];
        
        if (!$user_id) {
            return array(
                'status' => 'error',
                'message' => 'Invalid user'
            );
        }
        
        $deleteQuery = sprintf(
            "DELETE FROM " . DB_PREFIX . "project_favorites 
             WHERE user_id = %d",
            $user_id
        );
        $this->query($deleteQuery);
        
        return array(
            'status' => 'success',
            'message' => 'すべてのお気に入りを削除しました'
        );
    }

    function updateProgress($params = null) {
        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
        $progress = isset($_POST['progress']) ? intval($_POST['progress']) : 0;
        if (!$id) return false;
        if (!$this->canUserUpdateProjectProgress($id)) {
            return $this->forbiddenResponse();
        }

        // Lấy giá trị cũ để ghi log
        $old = $this->getById($id);
        $oldProgress = isset($old['progress']) ? $old['progress'] : null;

        $data = array(
            'progress' => $progress,
            'updated_by' => $_SESSION['userid'],
            'updated_at' => date('Y-m-d H:i:s')
        );
        $this->applyProgressStartedAt(is_array($old) ? $old : [], $data);
        $result = $this->query_update_versioned($data, ['id' => $id]);

        // Ghi project log nếu tiến độ thay đổi
        if ($result && $oldProgress !== null && (int)$oldProgress !== (int)$progress) {
            $this->logProjectAction(
                $id,
                'progress_updated',
                '進捗率変更',
                (string)$oldProgress,
                (string)$progress
            );
        }

        return $this->quickEditResponse($id, $result);
    }

    /**
     * Response of the single-field quick edits (status, priority, progress, tags, teams, dates).
     * They are saved without a version check (the user picked that one value) but add 1 to
     * `version`, so an edit form opened before them fails its check instead of overwriting
     * them; `version` lets the page that made the change keep its own copy current.
     */
    /**
     * The edit form posts the whole member / manager list and update() removes whoever is
     * missing from it: a member change made outside the form (addMemberApi) adds 1 to the
     * project version, so a form opened before it cannot drop that member again.
     * @return int the new version
     */
    private function bumpProjectVersion($projectId) {
        $this->table = DB_PREFIX . 'projects';
        $this->query(sprintf("UPDATE %s SET `version` = `version` + 1 WHERE id = %d", $this->table, intval($projectId)));
        return $this->fetchRowVersion($projectId);
    }

    private function quickEditResponse($id, $affectedRows, array $extra = []) {
        if (!$affectedRows) {
            return array_merge(['status' => 'error', 'error' => 'Update failed', 'message' => 'Update failed'], $extra);
        }
        return array_merge(['status' => 'success', 'version' => $this->fetchRowVersion($id)], $extra);
    }

    function updatePojectTags($params = null) {
        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
        $tags = isset($_POST['tags']) ? $_POST['tags'] : '';
        if (!$id) return false;
        if (!$this->canUserQuickEditProject($id)) {
            return $this->forbiddenResponse();
        }

        $data = array(
            'tags' => $tags,
            'updated_at' => date('Y-m-d H:i:s')
        );
        return $this->quickEditResponse($id, $this->query_update_versioned($data, ['id' => $id]));
    }

    /**
     * Update project status from AI/API (checks canUserEditProject).
     * @param int $project_id
     * @param string $status draft|open|confirming|quotation|contract|waiting_documents|in_progress|calculation_completed|application_in_progress|waiting_invoice|completed|paused|cancelled
     * @return array ['status'=>'success'|'error', 'message'|'error'=>...]
     */
    public function updateStatusForAi($project_id, $status) {
        $project_id = intval($project_id);
        $status = trim((string) $status);
        $allowed = ['draft', 'open', 'confirming', 'quotation', 'contract', 'waiting_documents', 'in_progress', 'calculation_completed', 'application_in_progress', 'waiting_invoice', 'completed', 'paused', 'cancelled'];
        if ($project_id <= 0 || !in_array($status, $allowed, true)) {
            return ['status' => 'error', 'error' => 'Invalid project_id or status'];
        }
        if (!$this->canUserEditProject($project_id)) {
            return ['status' => 'error', 'error' => 'Forbidden', 'http_status' => 403];
        }
        $proj = $this->getById($project_id);
        if (!$proj) {
            return ['status' => 'error', 'error' => 'Project not found'];
        }
        $_POST['id'] = $project_id;
        $_POST['status'] = $status;
        $_POST['name'] = isset($proj['name']) ? $proj['name'] : '';
        $_POST['project_number'] = isset($proj['project_number']) ? $proj['project_number'] : '';
        return $this->updateStatus(null);
    }

    /**
     * Update only 受注形態 (project_order_type) for a project. Used by AI execute_action.
     * @param int $project_id
     * @param string $project_order_type e.g. 修正, 契約図, 新規, その他
     */
    public function updateProjectOrderTypeForAi($project_id, $project_order_type) {
        $project_id = intval($project_id);
        $project_order_type = trim((string) $project_order_type);
        if ($project_id <= 0) {
            return ['status' => 'error', 'error' => 'Invalid project_id'];
        }
        if (!$this->canUserEditProject($project_id)) {
            return ['status' => 'error', 'error' => 'Forbidden', 'http_status' => 403];
        }
        $proj = $this->getById($project_id);
        if (!$proj) {
            return ['status' => 'error', 'error' => 'Project not found'];
        }
        $this->table = DB_PREFIX . 'projects';
        $ok = $this->query_update_versioned(
            [
                'project_order_type' => $project_order_type,
                'updated_at' => date('Y-m-d H:i:s'),
                'updated_by' => $_SESSION['userid']
            ],
            ['id' => $project_id]
        );
        return $ok ? ['status' => 'success', 'message' => '受注形態を更新しました'] : ['status' => 'error', 'error' => 'Update failed'];
    }

    /**
     * Apply energy-drawing-share fields from POST (create or update).
     */
    private function applyEnergyDrawingShareFromPost(array &$data, $old = null) {
        if (!array_key_exists('energy_drawing_share_status', $_POST)) {
            return;
        }
        $status = trim((string)$_POST['energy_drawing_share_status']);
        if ($status !== 'shared' && $status !== 'not_shared') {
            return;
        }
        $oldStatus = ($old && isset($old['energy_drawing_share_status']))
            ? trim((string)$old['energy_drawing_share_status'])
            : '';
        $oldReason = ($old && isset($old['energy_drawing_share_reason']))
            ? trim((string)$old['energy_drawing_share_reason'])
            : '';
        $oldNote = ($old && isset($old['energy_drawing_share_note']))
            ? trim((string)$old['energy_drawing_share_note'])
            : '';

        $reason = '';
        $note = '';
        if ($status === 'not_shared') {
            $reason = isset($_POST['energy_drawing_share_reason'])
                ? trim((string)$_POST['energy_drawing_share_reason'])
                : '';
            $allowed = array('waiting_assignee', 'additional_revision', 'other');
            if (!in_array($reason, $allowed, true)) {
                return;
            }
            $noteRaw = isset($_POST['energy_drawing_share_note'])
                ? trim((string)$_POST['energy_drawing_share_note'])
                : '';
            $note = ($reason === 'other') ? $this->validateUTF8MB4($noteRaw) : '';
            if ($reason === 'other' && $note === '') {
                return;
            }
        }

        // Skip write when unchanged
        if ($status === $oldStatus
            && ($status === 'shared' || ($reason === $oldReason && $note === $oldNote))) {
            return;
        }

        $data['energy_drawing_share_status'] = $status;
        $data['energy_drawing_share_at'] = date('Y-m-d H:i:s');
        $data['energy_drawing_share_by'] = isset($_SESSION['userid']) ? (string)$_SESSION['userid'] : '';
        $data['energy_drawing_share_reason'] = $status === 'not_shared' ? $reason : '';
        $data['energy_drawing_share_note'] = $status === 'not_shared' ? $note : '';
    }

    /**
     * True when another active child under the same parent belongs to 省エネ計算.
     */
    private function hasEnergySavingSiblingProject($project) {
        $parentId = isset($project['parent_project_id']) ? intval($project['parent_project_id']) : 0;
        $id = isset($project['id']) ? intval($project['id']) : 0;
        if ($parentId <= 0 || $id <= 0) {
            return false;
        }
        // Match 省エネ計算 / 省エネ計算2 etc. (same rule as 依頼 mapping)
        $row = $this->fetchOne(sprintf(
            "SELECT COUNT(*) AS cnt
             FROM %sprojects p
             INNER JOIN %sdepartments d ON d.id = p.department_id
             WHERE p.parent_project_id = %d
               AND p.id <> %d
               AND d.name LIKE '%%省エネ%%'
               AND p.status NOT IN ('cancelled', 'deleted')",
            DB_PREFIX,
            DB_PREFIX,
            $parentId,
            $id
        ));
        return $row && intval($row['cnt']) > 0;
    }

    /**
     * Whether UI should prompt for 省エネ drawing share confirmation.
     * Requires: dept 意匠設計/設備設計/技術課設備 + sibling project in 省エネ計算.
     * The UI asks on GUIS納期状況 → 納品済み and on status → 請求待ち / 完了 (not on CAILY納期状況),
     * and no longer once the project was answered 共有する (energy_drawing_share_status = shared).
     */
    public function needsEnergyDrawingShareConfirm($projectOrId) {
        $project = is_array($projectOrId) ? $projectOrId : $this->getById(intval($projectOrId));
        if (!$project || empty($project['id'])) {
            return false;
        }
        $deptName = isset($project['department_name']) ? trim((string)$project['department_name']) : '';
        if ($deptName === '' && !empty($project['department_id'])) {
            $dept = $this->fetchOne(sprintf(
                "SELECT name FROM %sdepartments WHERE id = %d LIMIT 1",
                DB_PREFIX,
                intval($project['department_id'])
            ));
            $deptName = $dept ? trim((string)$dept['name']) : '';
        }
        $shareDepts = array('意匠設計', '設備設計', '技術課設備');
        if (!in_array($deptName, $shareDepts, true)) {
            return false;
        }
        return $this->hasEnergySavingSiblingProject($project);
    }

    function updateStatus($params = null) {
        // Get data directly from $_POST
        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
        $status = isset($_POST['status']) ? $_POST['status'] : '';
        $name = isset($_POST['name']) ? $_POST['name'] : '';
        $project_number = isset($_POST['project_number']) ? $_POST['project_number'] : '';
        
        if (!$id || !$status) {
            return false;
        }
        if (!$this->canUserQuickEditProject($id)) {
            return $this->forbiddenResponse();
        }

        $old = $this->getById($id);
        $data = array(
            'status' => $status,
            'updated_at' => date('Y-m-d H:i:s')
        );
        
        // Save previous status when cancelling
        if ($status === 'cancelled' && $old['status'] !== 'cancelled') {
            $data['previous_status'] = $old['status'];
        }
        
        // Cập nhật actual_start_date nếu chuyển sang in_progress
        if ($status == 'in_progress') {
            $project = $this->getById($id);
            if (!$project['actual_start_date']) {
                $data['actual_start_date'] = date('Y-m-d H:i:s');
            }
        }
        
        // Auto-set progress to 100 if status is completed
        if ($status == 'completed') {
            $data['progress'] = 100;
        }
        // 実終了日: the moment the project becomes 完了, unless one is already stored
        if ($status === 'completed' && $old && $old['status'] !== 'completed' && empty($old['actual_end_date'])) {
            $data['actual_end_date'] = date('Y-m-d H:i:s');
        }

        $this->applyEnergyDrawingShareFromPost($data, $old);
        $this->applyProgressStartedAt($old, $data);

        $result = $this->query_update_versioned($data, ['id' => $id]);
        if ($result) {
            if($old['status'] != $status) {
                $statusRecipients = $this->getProjectInteractionNotifyUserids($id);
                $this->notifyProjectStatusChanged($project_number,$id, $name, $data['status'], $statusRecipients);
                $this->logProjectAction($id, 'status_changed', 'ステータス変更', $old['status'], $status);
                if ($status === 'completed') {
                    $this->notifyLinkedProjectsCompleted(
                        $id,
                        $name !== '' ? $name : ($old['name'] ?? ''),
                        intval($old['department_id'] ?? 0),
                        intval($old['parent_project_id'] ?? 0),
                        $statusRecipients
                    );
                }
            }
            if (!empty($data['energy_drawing_share_status'])) {
                $shareLabel = $data['energy_drawing_share_status'] === 'shared' ? '共有する' : '共有しない';
                $reason = isset($data['energy_drawing_share_reason']) ? (string)$data['energy_drawing_share_reason'] : '';
                $oldShare = isset($old['energy_drawing_share_status']) ? (string)$old['energy_drawing_share_status'] : '';
                $oldShareLabel = $oldShare === 'shared' ? '共有する' : ($oldShare === 'not_shared' ? '共有しない' : '');
                $this->logProjectAction(
                    $id,
                    'energy_drawing_share_updated',
                    '省エネへの図面共有',
                    $oldShareLabel,
                    $shareLabel . ($reason !== '' ? (' / ' . $reason) : '')
                );
            }
           
        }
        
        if ($result) {
            return ['status' => 'success', 'message' => 'Status updated successfully', 'version' => $this->fetchRowVersion($id)];
        } else {
            return ['status' => 'error', 'message' => 'Failed to update status'];
        }
    }

    function updateProjectDate() {
        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
        $start_date = isset($_POST['start_date']) ? $_POST['start_date'] : '';
        $end_date = isset($_POST['end_date']) ? $_POST['end_date'] : '';
        if (!$id || !$start_date || !$end_date) return [
            'status' => 'error',
            'error' => 'No project id or start date or end date'
        ];
        if (!$this->canUserQuickEditProject($id)) {
            return $this->forbiddenResponse();
        }
        $old = $this->getById($id);
        $data = array(
            'start_date' => $start_date,
            'end_date' => $end_date,
            'updated_at' => date('Y-m-d H:i:s')
        );
        $result = $this->query_update_versioned($data, ['id' => $id]);
        if ($result) {
            $this->logProjectAction($id, 'date_updated', '日程変更', $old['start_date'].'~'.$old['end_date'], $start_date.'~'.$end_date);
            // 日程変更 on the Gantt: tell the linked projects of other departments
            $scheduleChanges = [];
            foreach (['start_date' => $start_date, 'end_date' => $end_date] as $field => $value) {
                if ($this->normalizeDatetimeForCompare($old[$field] ?? '') !== $this->normalizeDatetimeForCompare($value)) {
                    $scheduleChanges[$field] = $value;
                }
            }
            if (!empty($scheduleChanges)) {
                $this->notifyLinkedProjectsScheduleChanged(
                    $id,
                    $old['name'] ?? '',
                    intval($old['department_id'] ?? 0),
                    intval($old['parent_project_id'] ?? 0),
                    $scheduleChanges
                );
            }
            return ['status' => 'success', 'version' => $this->fetchRowVersion($id)];
        } else {
            return ['status' => 'error', 'error' => 'Update failed'];
        }
    }

    function updatePriority($params = null) {
        // Get data directly from $_POST
        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
        $priority = isset($_POST['priority']) ? $_POST['priority'] : '';
        
        if (!$id || !$priority) {
            return false;
        }
        if (!$this->canUserQuickEditProject($id)) {
            return $this->forbiddenResponse();
        }
        
        $old = $this->getById($id);
        $data = array(
            'priority' => $priority,
            'updated_at' => date('Y-m-d H:i:s')
        );

        $result = $this->query_update_versioned($data, ['id' => $id]);
        if ($result) {
            if($old['priority'] != $priority) {
                $this->logProjectAction($id, 'priority_updated', '優先度変更', $old['priority'], $priority);
            }
        }
        return $this->quickEditResponse($id, $result);
    }

    function getComments() {
        $project_id = isset($_GET['project_id']) ? $_GET['project_id'] : 0;
        if(!$project_id) return [];
        
        // Get pagination parameters
        $page = isset($_GET['page']) ? intval($_GET['page']) : 1;
        $per_page = isset($_GET['per_page']) ? intval($_GET['per_page']) : 20;
        $offset = ($page - 1) * $per_page;
        
        // Get thread_id filter if provided
        $thread_id = isset($_GET['thread_id']) ? intval($_GET['thread_id']) : null;
        
        $whereClause = "c.project_id = " . intval($project_id);
        if ($thread_id !== null && $thread_id > 0) {
            $whereClause .= " AND c.thread_id = " . intval($thread_id);
        }
        // If thread_id is null or 0, get all comments (for backward compatibility and search)
        
        $query = sprintf(
            "SELECT c.*, u.realname as user_name, u.user_image, u.userid, u.user_ruby
            FROM " . DB_PREFIX . "comments c 
            LEFT JOIN " . DB_PREFIX . "user u ON c.user_id = u.userid 
            WHERE %s
            ORDER BY c.created_at DESC
            LIMIT %d OFFSET %d",
            $whereClause,
            intval($per_page),
            intval($offset)
        );
        
        $comments = $this->fetchAll($query);
        $this->attachCommentLikeAggregates($comments);
        
        return $comments;
    }
    
    // Get latest comment info for polling (without Firebase)
    function getLatestCommentInfo() {
        $project_id = isset($_GET['project_id']) ? intval($_GET['project_id']) : 0;
        $since = isset($_GET['since']) ? $_GET['since'] : null; // Timestamp or comment ID to check from
        
        if (!$project_id) return ['latest_comment_id' => null, 'latest_comment_at' => null, 'thread_id' => null];
        
        $whereClause = "c.project_id = " . intval($project_id);
        
        // If since is provided, only get comments after that time/ID
        if ($since) {
            // Check if since is a timestamp or comment ID
            if (is_numeric($since) && strlen($since) > 10) {
                // It's a timestamp
                $sinceDate = date('Y-m-d H:i:s', intval($since) / 1000);
                $whereClause .= " AND c.created_at > '" . $this->quote($sinceDate) . "'";
            } else {
                // It's a comment ID
                $whereClause .= " AND c.id > " . intval($since);
            }
        }
        
        $query = sprintf(
            "SELECT c.id, c.thread_id, c.created_at
            FROM " . DB_PREFIX . "comments c 
            WHERE %s
            ORDER BY c.created_at DESC, c.id DESC
            LIMIT 1",
            $whereClause
        );
        
        $latest = $this->fetchOne($query);
        
        if ($latest) {
            return [
                'latest_comment_id' => $latest['id'],
                'latest_comment_at' => $latest['created_at'],
                'thread_id' => $latest['thread_id']
            ];
        }
        
        return ['latest_comment_id' => null, 'latest_comment_at' => null, 'thread_id' => null];
    }

    // Thread management methods
    function createThread() {
        $data = $_POST;
        $project_id = isset($data['project_id']) ? intval($data['project_id']) : 0;
        $title = isset($data['title']) ? trim($data['title']) : '';
        $user_id = isset($data['user_id']) ? $data['user_id'] : '';
        
        if (!$project_id || !$title || !$user_id) {
            return ['success' => false, 'message' => '必要な情報が不足しています'];
        }
        
        $threadData = array(
            'project_id' => $project_id,
            'title' => $title,
            'created_by' => $user_id,
            'created_at' => date('Y-m-d H:i:s')
        );
        
        $this->table = DB_PREFIX . 'comment_threads';
        $result = $this->query_insert($threadData);
        $this->table = DB_PREFIX . 'projects';
        
        if ($result) {
            return ['success' => true, 'id' => $result, 'message' => 'スレッドを作成しました'];
        }
        return ['success' => false, 'message' => 'スレッドの作成に失敗しました'];
    }
    
    function getThreads() {
        $project_id = isset($_GET['project_id']) ? intval($_GET['project_id']) : 0;
        $user_id = isset($_SESSION['userid']) ? $_SESSION['userid'] : '';
        
        if (!$project_id) return [];
        
        $query = sprintf(
            "SELECT t.*, u.realname as creator_name, u.user_image as creator_image
            FROM " . DB_PREFIX . "comment_threads t
            LEFT JOIN " . DB_PREFIX . "user u ON t.created_by = u.userid
            WHERE t.project_id = %d",
            intval($project_id)
        );
        
        $threads = $this->fetchAll($query);
        
        if (empty($threads)) {
            return [];
        }

        $this->attachThreadListAggregates($threads);

        $threadIds = array_map('intval', array_column($threads, 'id'));
        $idsList = implode(',', $threadIds);
        $userEsc = $this->quote($user_id);

        $unreadMap = [];
        $unreadRows = $this->fetchAll(sprintf(
            "SELECT c.thread_id, COUNT(*) as unread_count
             FROM %scomments c
             LEFT JOIN %scomment_thread_reads r
               ON r.thread_id = c.thread_id AND r.user_id = '%s'
             WHERE c.thread_id IN (%s)
               AND (r.last_read_comment_id IS NULL OR r.last_read_comment_id = 0 OR c.id > r.last_read_comment_id)
             GROUP BY c.thread_id",
            DB_PREFIX,
            DB_PREFIX,
            $userEsc,
            $idsList
        ));
        foreach ($unreadRows as $row) {
            $unreadMap[(int)$row['thread_id']] = intval($row['unread_count']);
        }

        foreach ($threads as &$thread) {
            $tid = (int)$thread['id'];
            if ($thread['last_comment_id']) {
                $thread['unread_count'] = $unreadMap[$tid] ?? 0;
            } else {
                $thread['unread_count'] = 0;
            }
            
            // Strip HTML tags from last comment content for preview
            if ($thread['last_comment_content']) {
                $thread['last_comment_preview'] = $this->stripHtmlTags($thread['last_comment_content'], 100);
            } else {
                $thread['last_comment_preview'] = '';
            }
        }
        unset($thread);

        usort($threads, function ($a, $b) {
            $ta = !empty($a['last_comment_at']) ? $a['last_comment_at'] : ($a['created_at'] ?? '');
            $tb = !empty($b['last_comment_at']) ? $b['last_comment_at'] : ($b['created_at'] ?? '');
            return strcmp($tb, $ta);
        });
        
        return $threads;
    }

    private function attachThreadListAggregates(array &$threads) {
        if (empty($threads)) {
            return;
        }
        $threadIds = array_values(array_filter(array_map('intval', array_column($threads, 'id')), function ($id) {
            return $id > 0;
        }));
        if (empty($threadIds)) {
            return;
        }
        $idsList = implode(',', $threadIds);

        $countMap = [];
        $countRows = $this->fetchAll(sprintf(
            "SELECT thread_id, COUNT(*) as comment_count, MAX(created_at) as last_comment_at
             FROM %scomments WHERE thread_id IN (%s) GROUP BY thread_id",
            DB_PREFIX,
            $idsList
        ));
        foreach ($countRows as $row) {
            $countMap[(int)$row['thread_id']] = $row;
        }

        $lastMap = [];
        $lastRows = $this->fetchAll(sprintf(
            "SELECT c.thread_id, c.id as last_comment_id, c.content as last_comment_content,
                    c.user_id as last_comment_user_id, c.created_at as last_comment_at, u.realname as last_comment_user_name
             FROM %scomments c
             INNER JOIN (
                 SELECT thread_id, MAX(id) as max_id FROM %scomments WHERE thread_id IN (%s) GROUP BY thread_id
             ) lm ON c.id = lm.max_id
             LEFT JOIN %suser u ON c.user_id = u.userid",
            DB_PREFIX,
            DB_PREFIX,
            $idsList,
            DB_PREFIX
        ));
        foreach ($lastRows as $row) {
            $lastMap[(int)$row['thread_id']] = $row;
        }

        foreach ($threads as &$thread) {
            $tid = (int)$thread['id'];
            $counts = $countMap[$tid] ?? null;
            $last = $lastMap[$tid] ?? null;
            $thread['comment_count'] = $counts ? (int)$counts['comment_count'] : 0;
            if ($last) {
                $thread['last_comment_id'] = (int)$last['last_comment_id'];
                $thread['last_comment_content'] = $last['last_comment_content'];
                $thread['last_comment_user_id'] = $last['last_comment_user_id'];
                $thread['last_comment_user_name'] = $last['last_comment_user_name'];
                $thread['last_comment_at'] = $last['last_comment_at'];
            } else {
                $thread['last_comment_id'] = null;
                $thread['last_comment_content'] = null;
                $thread['last_comment_user_id'] = null;
                $thread['last_comment_user_name'] = null;
                $thread['last_comment_at'] = $counts['last_comment_at'] ?? null;
            }
        }
        unset($thread);
    }
    
    // Helper function to strip HTML and get preview
    private function stripHtmlTags($html, $maxLength = 100) {
        // Remove HTML tags
        $text = strip_tags($html);
        // Decode HTML entities
        $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
        // Remove extra whitespace
        $text = preg_replace('/\s+/', ' ', $text);
        $text = trim($text);
        // Truncate if too long
        if (mb_strlen($text) > $maxLength) {
            $text = mb_substr($text, 0, $maxLength) . '...';
        }
        return $text;
    }
    
    function getCommentsByThread() {
        $thread_id = isset($_GET['thread_id']) ? intval($_GET['thread_id']) : 0;
        if (!$thread_id) return [];
        
        $page = isset($_GET['page']) ? intval($_GET['page']) : 1;
        $per_page = isset($_GET['per_page']) ? intval($_GET['per_page']) : 20;
        $offset = ($page - 1) * $per_page;
        
        $query = sprintf(
            "SELECT c.*, u.realname as user_name, u.user_image, u.userid, u.user_ruby
            FROM " . DB_PREFIX . "comments c 
            LEFT JOIN " . DB_PREFIX . "user u ON c.user_id = u.userid 
            WHERE c.thread_id = %d 
            ORDER BY c.created_at DESC
            LIMIT %d OFFSET %d",
            intval($thread_id),
            intval($per_page),
            intval($offset)
        );
        
        $comments = $this->fetchAll($query);
        $this->attachCommentLikeAggregates($comments);
        
        return $comments;
    }
    
    function searchComments() {
        $project_id = isset($_GET['project_id']) ? intval($_GET['project_id']) : 0;
        $search_term = isset($_GET['search']) ? trim($_GET['search']) : '';
        
        if (!$project_id || !$search_term) return [];
        
        // Encode search term to HTML entities to match database content
        // Convert spaces to &nbsp; and encode other special characters
        $encoded_search = htmlentities($search_term, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Also replace spaces with &nbsp; entity
        $encoded_search = str_replace(' ', '&nbsp;', $encoded_search);
        
        // Escape both original and encoded versions for SQL
        $escaped_original = $this->quote($search_term);
        $escaped_encoded = $this->quote($encoded_search);
        
        $pattern_original = '%' . $escaped_original . '%';
        $pattern_encoded = '%' . $escaped_encoded . '%';
        
        // Search in both original and encoded formats
        $query = sprintf(
            "SELECT c.*, u.realname as user_name, u.user_image, u.userid, u.user_ruby, t.title as thread_title, t.id as thread_id
            FROM " . DB_PREFIX . "comments c 
            LEFT JOIN " . DB_PREFIX . "user u ON c.user_id = u.userid
            LEFT JOIN " . DB_PREFIX . "comment_threads t ON c.thread_id = t.id
            WHERE c.project_id = %d 
            AND (c.content LIKE '%s' OR c.content LIKE '%s' OR t.title LIKE '%s')
            ORDER BY c.created_at DESC
            LIMIT 100",
            intval($project_id),
            $pattern_original,
            $pattern_encoded,
            $pattern_original
        );
        
        $comments = $this->fetchAll($query);
        $this->attachCommentLikeAggregates($comments);
        
        return $comments;
    }

    function addComment($data) {
        $data = $_POST;
        $commentData = array(
            'project_id' => $data['project_id'],
            'user_id' => $data['user_id'],
            'content' => $data['content'],
            'created_at' => date('Y-m-d H:i:s')
        );
        
        // Add thread_id if provided
        if (isset($data['thread_id']) && $data['thread_id']) {
            $commentData['thread_id'] = intval($data['thread_id']);
        }
        
        $this->table = DB_PREFIX . 'comments';
        $result = $this->query_insert($commentData);
        $this->table = DB_PREFIX . 'projects'; // Reset table back to projects
        
        // Send mention notifications if comment was added successfully
        if ($result) {
            $threadId = isset($data['thread_id']) && $data['thread_id'] ? intval($data['thread_id']) : null;
            
            // Send mention notifications (only for mentions)
            $this->sendMentionNotifications($data['project_id'], $data['content'], $data['user_id'], $result, $threadId);
            
            // Note: We removed Firebase notification - using polling instead
            // No need to send Firebase notification for every comment
            
            return [
                'success' => true, 
                'message' => 'Comment added successfully',
                'comment_id' => $result,
                'thread_id' => $threadId
            ];
        }
        return ['success' => false, 'message' => 'Comment addition failed'];
    }
    
    // Mark thread as read (update last_read_comment_id)
    function markThreadAsRead() {
        $thread_id = isset($_POST['thread_id']) ? intval($_POST['thread_id']) : 0;
        $user_id = isset($_POST['user_id']) ? $_POST['user_id'] : (isset($_SESSION['userid']) ? $_SESSION['userid'] : '');
        $last_comment_id = isset($_POST['last_comment_id']) ? intval($_POST['last_comment_id']) : 0;
        
        if (!$thread_id || !$user_id || !$last_comment_id) {
            return ['success' => false, 'message' => 'Invalid parameters'];
        }
        
        // Check if record exists
        $existing = $this->fetchOne(sprintf(
            "SELECT id FROM " . DB_PREFIX . "comment_thread_reads 
             WHERE thread_id = %d AND user_id = '%s'",
            intval($thread_id),
            $this->quote($user_id)
        ));
        
        $this->table = DB_PREFIX . 'comment_thread_reads';
        
        if ($existing) {
            // Update existing record - use direct query because user_id is string
            $query = sprintf(
                "UPDATE " . DB_PREFIX . "comment_thread_reads 
                 SET last_read_comment_id = %d 
                 WHERE thread_id = %d AND user_id = '%s'",
                intval($last_comment_id),
                intval($thread_id),
                $this->quote($user_id)
            );
            $result = $this->query($query);
        } else {
            // Insert new record
            $result = $this->query_insert([
                'thread_id' => $thread_id,
                'user_id' => $user_id,
                'last_read_comment_id' => $last_comment_id
            ]);
        }
        
        $this->table = DB_PREFIX . 'projects';
        
        return ['success' => (bool)$result];
    }
    
    // Get comment info including thread_id by comment ID
    function getCommentInfo() {
        $comment_id = isset($_GET['comment_id']) ? intval($_GET['comment_id']) : 0;
        if (!$comment_id) {
            return ['success' => false, 'message' => 'Invalid comment ID'];
        }
        
        $query = sprintf(
            "SELECT c.id, c.thread_id, c.project_id, c.user_id, c.content, c.created_at,
                    t.title as thread_title
            FROM " . DB_PREFIX . "comments c
            LEFT JOIN " . DB_PREFIX . "comment_threads t ON c.thread_id = t.id
            WHERE c.id = %d
            LIMIT 1",
            intval($comment_id)
        );
        
        $comment = $this->fetchOne($query);
        
        if ($comment) {
            return [
                'success' => true,
                'comment' => $comment
            ];
        }
        
        return ['success' => false, 'message' => 'Comment not found'];
    }

    function toggleLike() {

        $comment_id = isset($_POST['comment_id']) ? intval($_POST['comment_id']) : 0;
        $user_id = isset($_POST['user_id']) ? $_POST['user_id'] : 0;
        $action = isset($_POST['action']) ? $_POST['action'] : 'like';
        $name = isset($_POST['name']) ? $_POST['name'] : '';
        
        if (!$comment_id || !$user_id) {
            return ['success' => false, 'message' => 'Invalid parameters'];
        }
        
        // Check if like already exists
        $existingLike = $this->fetchOne(sprintf(
            "SELECT id FROM " . DB_PREFIX . "comment_likes 
             WHERE comment_id = %d AND user_id = '%s'",
            $comment_id, $user_id
        ));
        
        if ($action === 'like') {
            if ($existingLike) {
                return ['success' => false, 'message' => 'Already liked'];
            }
            
            // Add like
            $likeData = array(
                'comment_id' => $comment_id,
                'user_id' => $user_id,
                'name' => $name,
                'created_at' => date('Y-m-d H:i:s')
            );
            
            $this->table = DB_PREFIX . 'comment_likes';
            $result = $this->query_insert($likeData);
            $this->table = DB_PREFIX . 'projects'; // Reset table back to projects
            
        } else {
            if (!$existingLike) {
                return ['success' => false, 'message' => 'Not liked yet'];
            }
            
            // Remove like
            $result = $this->query(sprintf(
                "DELETE FROM " . DB_PREFIX . "comment_likes 
                 WHERE comment_id = %d AND user_id = '%s'",
                $comment_id, $user_id
            ));
        }
        
        if ($result) {
            // Get updated like count
            $likeCount = $this->fetchOne(sprintf(
                "SELECT COUNT(*) as count FROM " . DB_PREFIX . "comment_likes 
                 WHERE comment_id = %d",
                $comment_id
            ));
            
            // Get updated liked_by_names
            $likedByNames = $this->fetchOne(sprintf(
                "SELECT GROUP_CONCAT(cl.name SEPARATOR '|') as names
                 FROM " . DB_PREFIX . "comment_likes cl 
                 WHERE cl.comment_id = %d",
                $comment_id
            ));
            
            $likedByNamesArray = [];
            if ($likedByNames && $likedByNames['names']) {
                $likedByNamesArray = explode('|', $likedByNames['names']);
            }
            
            return [
                'success' => true,
                'like_count' => intval($likeCount['count']),
                'is_liked' => $action === 'like',
                'liked_by_names' => $likedByNamesArray
            ];
        }
        
        return ['success' => false, 'message' => 'Database error'];
    }

    // Detect mentions and send notifications
    private function sendMentionNotifications($projectId, $content, $commentUserId, $commentId, $threadId = null) {
        try {
            require_once('NotificationService.php');
            $notiService = new NotificationService();
            $notiService->sendProjectCommentNotification($projectId, $commentId);
            // Extract mentioned users from content
            $mentionedUsers = $this->extractMentions($content);
            
            if (empty($mentionedUsers)) {
                return; // No mentions found
            }
            
            // Get project info for notification
            $project = $this->getById($projectId);
            if (!$project) {
                return;
            }
            
            // Track sent notifications to avoid duplicates
            $sentUserIds = [];
            
            // Send notification to each mentioned user
            foreach ($mentionedUsers as $mentionedUser) {
                // Don't send notification if user mentions themselves
                if ($mentionedUser['userid'] == $commentUserId) {
                    continue;
                }
                
                // Don't send duplicate notifications to the same user
                if (in_array($mentionedUser['userid'], $sentUserIds)) {
                    continue;
                }
                
                $sentUserIds[] = $mentionedUser['userid'];

                $actorNameJa = $this->getNotificationActorNameJa(false);
                $actorNameVi = $this->getNotificationActorNameVi();

                $titleJa = '#'.$projectId.': 案件でメンションされました';
                $messageJa = sprintf('%sさんが案件「%s」であなたをメンションしました',
                    $actorNameJa,
                    $project['name']
                );
                $titleVi = '#'.$projectId.': Dự án có bình luận mới';
                $messageVi = sprintf('%s đã nhắc đến bạn trong dự án「%s」', $actorNameVi, $project['name']);
                $payload = [
                    'event' => 'project_mention',
                    'title' => $titleJa,
                    'message' => $messageJa,
                    'data' => [
                        'project_id' => $projectId,
                        'project_name' => $project['name'],
                        'comment_id' => $commentId,
                        'comment_content' => $content,
                        'commenter_id' => $commentUserId,
                        'commenter_name' => $actorNameJa,
                        'commenter_name_ja' => $actorNameJa,
                        'commenter_name_vi' => $actorNameVi,
                        'avatar' => $this->getUserImage(),
                        'url' => "/project/detail.php?id=$projectId#comment-$commentId",
                        'title_ja' => $titleJa,
                        'message_ja' => $messageJa,
                        'title_vi' => $titleVi,
                        'message_vi' => $messageVi,
                    ],
                    'project_id' => $projectId,
                    'user_ids' => [$mentionedUser['userid']]
                ];
                
                $notiService->create($payload);
            }
            
        } catch (Exception $e) {
            error_log('Failed to send mention notification: ' . $e->getMessage());
        }
    }
    
    // Extract mentions from content (supports both plain text and HTML)
    private function extractMentions($content) {
        $mentionedUsers = [];
        
        // Debug logging
        
        // First, try to extract from HTML mentions with data attributes
        if (strpos($content, 'data-user-id') !== false) {
            // Extract user IDs from HTML mentions - improved regex for multiple mentions
            preg_match_all('/<span[^>]*data-user-id="([^"]+)"[^>]*data-user-name="([^"]+)"[^>]*>@([^<]+)<\/span>/', $content, $matches);
            if (!empty($matches[1])) {
                $userIds = $matches[1];
                
                // Remove duplicates while preserving order
                $uniqueUserIds = array_unique($userIds);
                
                // Get user info by user IDs - using safe parameter binding
                if (!empty($uniqueUserIds)) {
                    $placeholders = str_repeat('?,', count($uniqueUserIds) - 1) . '?';
                    $query = "SELECT userid, realname, user_image FROM " . DB_PREFIX . "user WHERE userid IN ($placeholders)";
                    $users = $this->fetchAllWithParams($query, $uniqueUserIds);
                    
                    foreach ($users as $user) {
                        $mentionedUsers[] = $user;
                    }
                }
            }
        }
       
        // If no HTML mentions found, try plain text mentions
        if (empty($mentionedUsers)) {
            $plainText = strip_tags($content);
            preg_match_all('/@([^\s]+)/', $plainText, $matches);
            
            if (!empty($matches[1])) {
                $mentionedUsernames = $matches[1];
                
                // Remove duplicates while preserving order
                $uniqueUsernames = array_unique($mentionedUsernames);
                
                if (!empty($uniqueUsernames)) {
                    // Get mentioned users from database by username - using safe parameter binding
                    $placeholders = str_repeat('?,', count($uniqueUsernames) - 1) . '?';
                    $query = "SELECT userid, realname, user_image FROM " . DB_PREFIX . "user WHERE realname IN ($placeholders)";
                    $mentionedUsers = $this->fetchAllWithParams($query, $uniqueUsernames);
                }
            }
        }
        
        return $mentionedUsers;
    }

    /**
     * Fetch all records with prepared statement parameters
     * @param string $query SQL query with placeholders
     * @param array $params Parameters to bind
     * @return array Results
     */
    private function fetchAllWithParams($query, $params) {
        $this->connect();
        if (!$this->handler) {
            return [];
        }
        
        // Prepare statement
        $stmt = mysqli_prepare($this->handler, $query);
        if (!$stmt) {
            error_log("Prepare failed: " . mysqli_error($this->handler));
            return [];
        }
        
        // Bind parameters
        if (!empty($params)) {
            // Create types string (assuming all are strings for user IDs/names)
            $types = str_repeat('s', count($params));
            mysqli_stmt_bind_param($stmt, $types, ...$params);
        }
        
        // Execute query
        if (!mysqli_stmt_execute($stmt)) {
            error_log("Execute failed: " . mysqli_stmt_error($stmt));
            mysqli_stmt_close($stmt);
            return [];
        }
        
        // Get results
        $result = mysqli_stmt_get_result($stmt);
        $data = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $data[] = $row;
        }
        
        mysqli_stmt_close($stmt);
        return $data;
    }

    /**
     * Project list director columns: project_director* permissions only.
     */
    public function canUserViewProjectDirectorListColumns($department_id) {
        $department_id = intval($department_id);
        if ($department_id <= 0) {
            return false;
        }
        if (isset($_SESSION['authority']) && $_SESSION['authority'] === 'administrator') {
            return true;
        }
        $current_userid = isset($_SESSION['userid']) ? $this->escape($_SESSION['userid']) : '';
        if (!$current_userid) {
            return false;
        }
        $row = $this->fetchOne(sprintf(
            "SELECT project_director, project_director_stat, project_director_view, project_director_edit
            FROM %suser_department
            WHERE department_id = %d AND userid = '%s'",
            DB_PREFIX,
            $department_id,
            $current_userid
        ));
        if (!$row) {
            return false;
        }
        return (int)($row['project_director_stat'] ?? 0) === 1
            || (int)($row['project_director_view'] ?? 0) === 1
            || (int)($row['project_director_edit'] ?? 0) === 1
            || (int)($row['project_director'] ?? 0) === 1;
    }

    /**
     * True if the current user is department project_manager on any department.
     */
    public function isCurrentUserDepartmentProjectManager() {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }
        $current_userid = isset($_SESSION['userid']) ? $this->escape($_SESSION['userid']) : '';
        if ($current_userid === '') {
            $cached = false;
            return false;
        }
        $row = $this->fetchOne(sprintf(
            "SELECT COUNT(*) as c FROM %suser_department WHERE userid = '%s' AND project_manager = 1",
            DB_PREFIX,
            $current_userid
        ));
        $cached = $row && isset($row['c']) && (int)$row['c'] > 0;
        return $cached;
    }

    /**
     * Business document view: 業務担当 統計/閲覧/編集, or department project_manager (any department).
     */
    public function canUserViewBusinessDocuments($project_id) {
        $project_id = intval($project_id);
        if ($project_id <= 0) {
            return false;
        }
        if (isset($_SESSION['authority']) && $_SESSION['authority'] === 'administrator') {
            return true;
        }
        if ($this->isCurrentUserDepartmentProjectManager()) {
            return true;
        }
        $project = $this->fetchOne("SELECT department_id FROM " . $this->table . " WHERE id = " . $project_id);
        if (!$project || !isset($project['department_id'])) {
            return false;
        }
        $dept_id = intval($project['department_id']);
        $current_userid = isset($_SESSION['userid']) ? $this->escape($_SESSION['userid']) : '';
        if ($dept_id <= 0 || !$current_userid) {
            return false;
        }
        $row = $this->fetchOne(sprintf(
            "SELECT project_director, project_director_stat, project_director_view, project_director_edit
            FROM %suser_department
            WHERE department_id = %d AND userid = '%s'",
            DB_PREFIX,
            $dept_id,
            $current_userid
        ));
        if (!$row) {
            return false;
        }
        return (int)($row['project_director_stat'] ?? 0) === 1
            || (int)($row['project_director_view'] ?? 0) === 1
            || (int)($row['project_director_edit'] ?? 0) === 1
            || (int)($row['project_director'] ?? 0) === 1;
    }

    /**
     * Business document edit: 業務担当 編集, or department project_manager (any department).
     */
    public function canUserEditBusinessDocuments($project_id) {
        $project_id = intval($project_id);
        if ($project_id <= 0) {
            return false;
        }
        if (isset($_SESSION['authority']) && $_SESSION['authority'] === 'administrator') {
            return true;
        }
        if ($this->isCurrentUserDepartmentProjectManager()) {
            return true;
        }
        $project = $this->fetchOne("SELECT department_id FROM " . $this->table . " WHERE id = " . $project_id);
        if (!$project || !isset($project['department_id'])) {
            return false;
        }
        $dept_id = intval($project['department_id']);
        $current_userid = isset($_SESSION['userid']) ? $this->escape($_SESSION['userid']) : '';
        if ($dept_id <= 0 || !$current_userid) {
            return false;
        }
        $row = $this->fetchOne(sprintf(
            "SELECT project_director_edit
            FROM %suser_department
            WHERE department_id = %d AND userid = '%s'",
            DB_PREFIX,
            $dept_id,
            $current_userid
        ));
        if (!$row) {
            return false;
        }
        return (int)($row['project_director_edit'] ?? 0) === 1;
    }

    /**
     * Department-level revenue / business document statistics view.
     */
    public function canUserViewDepartmentRevenueStats($department_id) {
        $department_id = intval($department_id);
        if ($department_id <= 0) {
            return false;
        }
        if (isset($_SESSION['authority']) && $_SESSION['authority'] === 'administrator') {
            return true;
        }
        $current_userid = isset($_SESSION['userid']) ? $this->escape($_SESSION['userid']) : '';
        if (!$current_userid) {
            return false;
        }
        $row = $this->fetchOne(sprintf(
            "SELECT project_director_stat
            FROM %suser_department
            WHERE department_id = %d AND userid = '%s'",
            DB_PREFIX,
            $department_id,
            $current_userid
        ));
        if (!$row) {
            return false;
        }
        return (int)($row['project_director_stat'] ?? 0) === 1;
    }

    private function sqlMonthlyRevenueCompanyLabel() {
        $companyExpr = $this->sqlEffectiveCompanyName();
        return "COALESCE(NULLIF(TRIM({$companyExpr}), ''), '（未設定）')";
    }

    private function getMonthlyRevenueStatsBaseFromSql() {
        $listJoins = $this->getProjectListCustomerJoinSql();
        return "FROM {$this->table} p
            LEFT JOIN " . DB_PREFIX . "departments d ON p.department_id = d.id
            LEFT JOIN " . DB_PREFIX . "parent_projects pp ON p.parent_project_id = pp.id
            {$listJoins}";
    }

    /** Match 省エネ計算 / 省エネ計算2 etc. */
    private function isEnergyDepartmentById($departmentId) {
        $departmentId = intval($departmentId);
        if ($departmentId <= 0) {
            return false;
        }
        $row = $this->fetchOne(sprintf(
            "SELECT name FROM %sdepartments WHERE id = %d LIMIT 1",
            DB_PREFIX,
            $departmentId
        ));
        $name = isset($row['name']) ? trim((string)$row['name']) : '';
        return $name !== '' && mb_strpos($name, '省エネ') !== false;
    }

    /** SQL: a 決済 status column normalized like normalizePaymentItemStatus ('' → 未発行, 発行済み → 発行済). */
    private function sqlPaymentStatusNorm($col) {
        return "REPLACE(COALESCE(NULLIF(TRIM({$col}), ''), '未発行'), '発行済み', '発行済')";
    }

    /**
     * One legacy-column line for sqlRevenuePaymentLines (same rules as buildPaymentItemsFromLegacy):
     * kept only when it has a value; 無償/対象外 → amount 0; a 発行済 line without an amount
     * takes $fallbackExpr (請求 → the 見積 amount, as the stats always did).
     */
    private function sqlLegacyPaymentLine($kind, $type, $tag, $amountExpr, $dateExpr, $statusExpr, $fallbackExpr, $where) {
        $typeEsc = $this->escape($type);
        return "SELECT x.id AS project_id, CONCAT('{$tag}', x.id) AS line_id, '{$kind}' AS kind,
                x.d AS item_date, '{$typeEsc}' AS item_type,
                CASE WHEN x.s IN ('無償', '対象外') THEN 0
                     WHEN x.s = '発行済' AND COALESCE(x.a, 0) <= 0 AND x.fa IS NOT NULL THEN x.fa
                     ELSE x.a END AS amount,
                x.s AS status
            FROM (
                SELECT p0.id, {$amountExpr} AS a, {$dateExpr} AS d,
                       " . $this->sqlPaymentStatusNorm($statusExpr) . " AS s, {$fallbackExpr} AS fa
                FROM {$this->table} p0
                WHERE {$where}
            ) x
            WHERE COALESCE(x.a, 0) > 0 OR x.d IS NOT NULL OR x.s <> '未発行'";
    }

    /**
     * Derived table of every 決済明細 line of a department's projects (deleted excluded):
     * project_id, line_id, kind (estimate|invoice), item_date, item_type, amount, status (normalized).
     * Projects with no stored lines contribute lines built from their legacy columns, as the
     * 決済情報 UI shows them, so the stats are right before and after the migration SQL runs.
     */
    private function sqlRevenuePaymentLines($deptId, $energy) {
        $this->ensurePaymentItemsTable();
        $items = $this->paymentItemsTable();
        $deptId = intval($deptId);
        $deptWhere = "p0.department_id = {$deptId} AND p0.status != 'deleted'";
        $legacyWhere = $deptWhere . " AND NOT EXISTS (SELECT 1 FROM `{$items}` li WHERE li.project_id = p0.id)";

        $parts = [];
        $parts[] = "SELECT i.project_id, CONCAT('i', i.id) AS line_id, i.kind, i.item_date, i.item_type, i.amount,
                " . $this->sqlPaymentStatusNorm('i.status') . " AS status
            FROM `{$items}` i
            INNER JOIN {$this->table} p0 ON p0.id = i.project_id
            WHERE {$deptWhere} AND i.kind IN ('estimate', 'invoice')";

        $legacyType = self::PAYMENT_ITEM_DEFAULT_LEGACY_TYPE;
        if (!$energy) {
            $parts[] = $this->sqlLegacyPaymentLine('estimate', $legacyType, 'le', 'p0.amount', 'p0.estimate_date', 'p0.estimate_status', 'NULL', $legacyWhere);
            $parts[] = $this->sqlLegacyPaymentLine('invoice', $legacyType, 'li', 'p0.invoice_amount', 'p0.invoice_date', 'p0.invoice_status', 'p0.amount', $legacyWhere);
        } else {
            // 申請費 with no value of its own uses the combined 見積/請求 columns (hydrateApplicationFromLegacy).
            $emptyApp = function ($kind) {
                return "(p0.{$kind}_application_amount IS NULL AND p0.{$kind}_application_date IS NULL
                         AND COALESCE(TRIM(p0.{$kind}_application_status), '') = '')";
            };
            $app = function ($kind, $field, $legacyCol) use ($emptyApp) {
                return "CASE WHEN " . $emptyApp($kind) . " THEN p0.{$legacyCol} ELSE p0.{$kind}_application_{$field} END";
            };
            $estAppAmount = $app('estimate', 'amount', 'amount');
            $parts[] = $this->sqlLegacyPaymentLine('estimate', '申請費', 'lea', $estAppAmount,
                $app('estimate', 'date', 'estimate_date'), $app('estimate', 'status', 'estimate_status'), 'NULL', $legacyWhere);
            $parts[] = $this->sqlLegacyPaymentLine('estimate', '設計費', 'led', 'p0.estimate_design_amount',
                'p0.estimate_design_date', 'p0.estimate_design_status', 'NULL', $legacyWhere);
            $parts[] = $this->sqlLegacyPaymentLine('invoice', '申請費', 'lia', $app('invoice', 'amount', 'invoice_amount'),
                $app('invoice', 'date', 'invoice_date'), $app('invoice', 'status', 'invoice_status'), $estAppAmount, $legacyWhere);
            $parts[] = $this->sqlLegacyPaymentLine('invoice', '設計費', 'lid', 'p0.invoice_design_amount',
                'p0.invoice_design_date', 'p0.invoice_design_status', 'p0.estimate_design_amount', $legacyWhere);
        }
        return '(' . implode("\n            UNION ALL\n            ", $parts) . ')';
    }

    /**
     * Lines grouped per project × 区分 × 種別: total / 発行済 amounts and one status for the
     * group, worked out like summarizePaymentItems (all 無償/対象外 → 無償; all done → 発行済;
     * any 見積作成中/請求準備 → that; otherwise 未発行).
     */
    private function sqlRevenuePaymentGroups($linesSql) {
        return "(SELECT gl.project_id, gl.kind, gl.item_type,
                SUM(COALESCE(gl.amount, 0)) AS total_amount,
                SUM(CASE WHEN gl.status = '発行済' THEN COALESCE(gl.amount, 0) ELSE 0 END) AS issued_amount,
                SUM(CASE WHEN gl.status = '発行済' THEN 1 ELSE 0 END) AS issued_count,
                CASE
                    WHEN SUM(CASE WHEN gl.status NOT IN ('無償', '対象外') THEN 1 ELSE 0 END) = 0 THEN '無償'
                    WHEN SUM(CASE WHEN gl.status NOT IN ('無償', '対象外', '発行済') THEN 1 ELSE 0 END) = 0 THEN '発行済'
                    WHEN SUM(CASE WHEN gl.status IN ('見積作成中', '請求準備') THEN 1 ELSE 0 END) > 0
                        THEN MAX(CASE WHEN gl.status IN ('見積作成中', '請求準備') THEN gl.status END)
                    ELSE '未発行'
                END AS group_status
            FROM {$linesSql} gl
            GROUP BY gl.project_id, gl.kind, gl.item_type)";
    }

    /** Project / parent columns shared by the stats detail lists. */
    private function sqlRevenueListProjectColumns($companyLabel, $branchExpr) {
        return "p.id,
                p.name,
                {$companyLabel} AS company_name,
                {$branchExpr} AS branch_name,
                pp.construction_number AS parent_construction_number,
                p.status,
                p.actual_end_date,
                p.end_date,
                p.payment_note,
                p.tantou,
                p.project_order_type,
                pp.scale AS parent_scale,
                pp.type1 AS parent_type1,
                pp.type2 AS parent_type2,
                p.caily_nouki,
                p.guis_nouki,
                p.teams";
    }

    /**
     * Summary per company for one month, from the 決済明細 lines:
     * 見積 = lines dated in the month; 請求 = 発行済 lines dated in the month;
     * 案件数 = projects with a 請求 line or a 入金日 in the month.
     * @return array{rows: array, totals: array}
     */
    private function buildMonthlyRevenueSummaryByCompany(
        $baseFrom,
        $baseWhere,
        $companyLabel,
        $monthEsc,
        $linesSql,
        $tantou = null
    ) {
        $where = $baseWhere;
        if ($tantou === 'CAILY' || $tantou === 'GUIS') {
            $where .= " AND p.tantou = '" . $this->escape($tantou) . "'";
        }

        // Aggregated per project first, so joining it does not repeat the 入金 columns.
        $monthLines = "(SELECT ml.project_id,
                SUM(CASE WHEN ml.kind = 'estimate' THEN 1 ELSE 0 END) AS estimate_count,
                SUM(CASE WHEN ml.kind = 'estimate' THEN COALESCE(ml.amount, 0) ELSE 0 END) AS estimate_amount,
                SUM(CASE WHEN ml.kind = 'invoice' THEN 1 ELSE 0 END) AS invoice_lines,
                SUM(CASE WHEN ml.kind = 'invoice' AND ml.status = '発行済' THEN 1 ELSE 0 END) AS invoice_count,
                SUM(CASE WHEN ml.kind = 'invoice' AND ml.status = '発行済' THEN COALESCE(ml.amount, 0) ELSE 0 END) AS invoice_amount
            FROM {$linesSql} ml
            WHERE ml.item_date IS NOT NULL AND DATE_FORMAT(ml.item_date, '%Y-%m') = '{$monthEsc}'
            GROUP BY ml.project_id)";

        $summaryQuery = "SELECT
                {$companyLabel} AS company_name,
                COUNT(DISTINCT CASE
                    WHEN COALESCE(m.invoice_lines, 0) > 0
                      OR DATE_FORMAT(p.payment_date, '%Y-%m') = '{$monthEsc}'
                    THEN p.id END) AS project_count,
                SUM(COALESCE(m.estimate_count, 0)) AS estimate_count,
                SUM(COALESCE(m.estimate_amount, 0)) AS estimate_amount,
                SUM(COALESCE(m.invoice_count, 0)) AS invoice_count,
                SUM(COALESCE(m.invoice_amount, 0)) AS invoice_amount,
                SUM(CASE
                    WHEN DATE_FORMAT(p.payment_date, '%Y-%m') = '{$monthEsc}'
                     AND p.payment_status = '入金済'
                    THEN 1 ELSE 0 END) AS payment_count,
                SUM(CASE
                    WHEN DATE_FORMAT(p.payment_date, '%Y-%m') = '{$monthEsc}'
                     AND p.payment_status = '入金済'
                    THEN COALESCE(p.payment_amount, 0) ELSE 0 END) AS payment_amount
            {$baseFrom}
            LEFT JOIN {$monthLines} m ON m.project_id = p.id
            WHERE {$where}
            GROUP BY company_name
            HAVING project_count > 0
            ORDER BY company_name ASC";

        $summaryRows = $this->fetchAll($summaryQuery);
        $totals = [
            'project_count' => 0,
            'estimate_count' => 0,
            'estimate_amount' => 0,
            'invoice_count' => 0,
            'invoice_amount' => 0,
            'payment_count' => 0,
            'payment_amount' => 0,
        ];
        foreach ($summaryRows as &$row) {
            foreach ($totals as $key => $val) {
                $totals[$key] += floatval($row[$key] ?? 0);
            }
            $row['estimate_amount'] = floatval($row['estimate_amount'] ?? 0);
            $row['invoice_amount'] = floatval($row['invoice_amount'] ?? 0);
            $row['payment_amount'] = floatval($row['payment_amount'] ?? 0);
        }
        unset($row);

        return ['rows' => $summaryRows, 'totals' => $totals];
    }

    /**
     * Short name of a user for the 担当者 column:
     *  - Japanese name (kanji / kana): 姓, or 姓(結婚後の姓) like Helper::userDisplayName;
     *  - otherwise (Vietnamese etc.): 名 (firstname), else the last word of realname.
     */
    private function revenueStatsManagerShortName(array $user) {
        $realname = trim((string)($user['realname'] ?? ''));
        $lastname = trim((string)($user['lastname'] ?? ''));
        $firstname = trim((string)($user['firstname'] ?? ''));
        $married = trim((string)($user['lastname_after_married'] ?? ''));

        $isJapanese = preg_match('/[\p{Han}\p{Hiragana}\p{Katakana}]/u', $lastname . $firstname . $realname) === 1;
        if ($isJapanese) {
            if ($lastname === '') {
                return $realname;
            }
            return $married !== '' ? $lastname . '(' . $married . ')' : $lastname;
        }
        if ($firstname !== '') {
            return $firstname;
        }
        $words = preg_split('/\s+/u', $realname, -1, PREG_SPLIT_NO_EMPTY);
        return $words ? (string)end($words) : $lastname;
    }

    private function enrichMonthlyRevenueStatsProjects(array &$projects) {
        if (empty($projects)) {
            return;
        }
        $teamIds = [];
        foreach ($projects as $project) {
            if (empty($project['teams'])) {
                continue;
            }
            foreach (explode(',', (string)$project['teams']) as $teamId) {
                $teamId = (int)trim($teamId);
                if ($teamId > 0) {
                    $teamIds[$teamId] = true;
                }
            }
        }
        $teamNameMap = [];
        if (!empty($teamIds)) {
            $teamRows = $this->fetchAll(sprintf(
                "SELECT id, name FROM %steam WHERE id IN (%s)",
                DB_PREFIX,
                implode(',', array_keys($teamIds))
            ));
            foreach ($teamRows as $row) {
                $teamNameMap[(int)$row['id']] = $row['name'] ?? '';
            }
        }
        // 担当者 = the project's managers (project_members.role = 'manager'), one short name each
        // (see revenueStatsManagerShortName).
        $managerNameMap = [];
        $projectIds = [];
        foreach ($projects as $project) {
            $pid = (int)($project['id'] ?? 0);
            if ($pid > 0) {
                $projectIds[$pid] = true;
            }
        }
        if (!empty($projectIds)) {
            $managerRows = $this->fetchAll(sprintf(
                "SELECT DISTINCT pm.project_id, u.id AS user_id, u.realname, u.lastname, u.firstname, u.lastname_after_married
                 FROM %sproject_members pm
                 INNER JOIN %suser u ON pm.user_id = u.id
                 WHERE pm.project_id IN (%s) AND pm.role = 'manager'",
                DB_PREFIX,
                DB_PREFIX,
                implode(',', array_keys($projectIds))
            ));
            $namesByProject = [];
            foreach ($managerRows as $row) {
                $name = $this->revenueStatsManagerShortName($row);
                if ($name !== '') {
                    $namesByProject[(int)$row['project_id']][] = $name;
                }
            }
            foreach ($namesByProject as $pid => $names) {
                sort($names, SORT_STRING);
                $managerNameMap[$pid] = implode(', ', $names);
            }
        }
        foreach ($projects as &$project) {
            $project['manager_names'] = $managerNameMap[(int)($project['id'] ?? 0)] ?? '';
            $typeParts = array_values(array_filter(array_map('trim', [
                $project['parent_type1'] ?? '',
                $project['parent_type2'] ?? '',
            ]), function ($v) {
                return $v !== '';
            }));
            $project['project_type'] = implode(' / ', $typeParts);

            $teamNames = [];
            if (!empty($project['teams'])) {
                foreach (explode(',', (string)$project['teams']) as $teamId) {
                    $teamId = (int)trim($teamId);
                    if ($teamId > 0 && isset($teamNameMap[$teamId]) && $teamNameMap[$teamId] !== '') {
                        $teamNames[] = $teamNameMap[$teamId];
                    }
                }
            }
            $project['team_names'] = implode(', ', $teamNames);
        }
        unset($project);
    }

    /**
     * Monthly revenue statistics by department (summary + detail lists).
     */
    function getMonthlyRevenueStats($params = null) {
        $department_id = isset($_GET['department_id']) ? intval($_GET['department_id']) : 0;
        $month = isset($_GET['month']) ? trim((string)$_GET['month']) : date('Y-m');
        $estimatedAllTime = isset($_GET['estimated_all_time']) && intval($_GET['estimated_all_time']) === 1;
        $cancelledAllTime = isset($_GET['cancelled_all_time']) && intval($_GET['cancelled_all_time']) === 1;
        $cancelledEstimatedOnly = !isset($_GET['cancelled_estimated_only']) || intval($_GET['cancelled_estimated_only']) === 1;
        if ($department_id <= 0) {
            return ['status' => 'error', 'error' => 'department_id required'];
        }
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            return ['status' => 'error', 'error' => 'Invalid month format'];
        }
        if (!$this->canUserViewDepartmentRevenueStats($department_id)) {
            return ['status' => 'error', 'error' => 'Forbidden', 'http_status' => 403];
        }

        $monthEsc = $this->escape($month);
        $deptId = intval($department_id);
        list($monthYear, $monthNum) = array_map('intval', explode('-', $month));
        $fiscalYear = ($monthNum >= 7) ? ($monthYear + 1) : $monthYear;
        $fiscalStartYear = ($monthNum >= 7) ? $monthYear : ($monthYear - 1);
        $fiscalStartMonth = sprintf('%04d-07', $fiscalStartYear);
        $fiscalMonthCount = (($monthYear - $fiscalStartYear) * 12 + $monthNum - 7) + 1;
        if ($fiscalMonthCount < 1) $fiscalMonthCount = 1;

        $departmentTargetTable = DB_PREFIX . 'department_revenue_targets';
        $this->query("CREATE TABLE IF NOT EXISTS `{$departmentTargetTable}` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `department_id` int(11) NOT NULL,
            `year` int(4) NOT NULL,
            `yearly_target` decimal(15,2) NOT NULL DEFAULT 0.00,
            `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `unique_department_year` (`department_id`, `year`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $departmentTargetQuery = sprintf(
            "SELECT yearly_target FROM {$departmentTargetTable}
             WHERE department_id = %d AND year = %d
             LIMIT 1",
            $deptId,
            $fiscalYear
        );
        $departmentTargetRow = $this->fetchOne($departmentTargetQuery);
        $departmentYearlyTarget = floatval($departmentTargetRow['yearly_target'] ?? 0);
        $monthlyTargetSales = $departmentYearlyTarget / 12;
        $cumulativeTargetSales = $monthlyTargetSales * $fiscalMonthCount;

        $baseFrom = $this->getMonthlyRevenueStatsBaseFromSql();
        $companyLabel = $this->sqlMonthlyRevenueCompanyLabel();
        $branchExpr = $this->sqlEffectiveBranchName();
        $baseWhere = "p.department_id = {$deptId} AND p.status != 'deleted'";
        $energySplit = $this->isEnergyDepartmentById($deptId);

        // Everything below reads the 決済明細 lines (見積 / 請求 × 種別), not the single legacy columns.
        $lines = $this->sqlRevenuePaymentLines($deptId, $energySplit);
        $groups = $this->sqlRevenuePaymentGroups($lines);
        $projectColumns = $this->sqlRevenueListProjectColumns($companyLabel, $branchExpr);
        $fiscalStartEsc = $this->escape($fiscalStartMonth);

        $summaryAll = $this->buildMonthlyRevenueSummaryByCompany($baseFrom, $baseWhere, $companyLabel, $monthEsc, $lines);
        $summaryRows = $summaryAll['rows'];
        $totals = $summaryAll['totals'];
        $monthlyActualSales = floatval($totals['invoice_amount'] ?? 0);

        $cumulativeActualRow = $this->fetchOne("SELECT COALESCE(SUM(COALESCE(l.amount, 0)), 0) AS cumulative_actual
            FROM {$lines} l
            WHERE l.kind = 'invoice'
              AND l.status = '発行済'
              AND l.item_date IS NOT NULL
              AND DATE_FORMAT(l.item_date, '%Y-%m') >= '{$fiscalStartEsc}'
              AND DATE_FORMAT(l.item_date, '%Y-%m') <= '{$monthEsc}'");
        $cumulativeActualSales = floatval($cumulativeActualRow['cumulative_actual'] ?? 0);

        $summaryCaily = $this->buildMonthlyRevenueSummaryByCompany($baseFrom, $baseWhere, $companyLabel, $monthEsc, $lines, 'CAILY');
        $summaryGuis = $this->buildMonthlyRevenueSummaryByCompany($baseFrom, $baseWhere, $companyLabel, $monthEsc, $lines, 'GUIS');

        // 請求済み: one row per 発行済 (or 無償, amount 0) 請求 line dated in the month.
        // amount / estimate_status: the 見積 lines of the same 種別.
        $invoicedQuery = "SELECT
                {$projectColumns},
                COALESCE(ge.total_amount, 0) AS amount,
                COALESCE(ge.group_status, '未発行') AS estimate_status,
                l.status AS invoice_status,
                l.item_date AS invoice_date,
                COALESCE(l.amount, 0) AS invoice_amount,
                p.payment_status,
                p.payment_date,
                COALESCE(p.payment_amount, 0) AS payment_amount,
                l.item_type AS fee_type,
                l.line_id AS row_key
            {$baseFrom}
            INNER JOIN {$lines} l ON l.project_id = p.id
            LEFT JOIN {$groups} ge ON ge.project_id = p.id AND ge.kind = 'estimate' AND ge.item_type = l.item_type
            WHERE {$baseWhere}
              AND l.kind = 'invoice'
              AND l.status IN ('発行済', '無償')
              AND l.item_date IS NOT NULL
              AND DATE_FORMAT(l.item_date, '%Y-%m') = '{$monthEsc}'
            ORDER BY invoice_date ASC, company_name ASC, p.id ASC, fee_type ASC, row_key ASC";

        // 見積済 (未完了): one row per dated 発行済 (or 無償) 見積 line whose 種別 is not invoiced yet
        // (no 請求 line of that 種別, or they are still 未発行 / 請求準備).
        $estimatedMonthFilter = $estimatedAllTime ? '' : "AND DATE_FORMAT(l.item_date, '%Y-%m') = '{$monthEsc}'";
        $estimatedQuery = "SELECT
                {$projectColumns},
                COALESCE(l.amount, 0) AS amount,
                COALESCE(gi.total_amount, 0) AS invoice_amount,
                l.status AS estimate_status,
                l.item_date AS estimate_date,
                COALESCE(gi.group_status, '未発行') AS invoice_status,
                l.item_type AS fee_type,
                l.line_id AS row_key
            {$baseFrom}
            INNER JOIN {$lines} l ON l.project_id = p.id
            LEFT JOIN {$groups} gi ON gi.project_id = p.id AND gi.kind = 'invoice' AND gi.item_type = l.item_type
            WHERE {$baseWhere}
              AND p.status NOT IN ('waiting_invoice', 'completed', 'cancelled', 'deleted')
              AND l.kind = 'estimate'
              AND l.status IN ('発行済', '無償')
              AND l.item_date IS NOT NULL
              AND COALESCE(gi.group_status, '未発行') IN ('未発行', '請求準備')
              {$estimatedMonthFilter}
            ORDER BY estimate_date ASC, company_name ASC, p.id ASC, fee_type ASC, row_key ASC";

        $estimatedProjects = $this->fetchAll($estimatedQuery);
        $this->enrichMonthlyRevenueStatsProjects($estimatedProjects);

        $invoicedProjects = $this->fetchAll($invoicedQuery);
        $this->enrichMonthlyRevenueStatsProjects($invoicedProjects);

        // 未請求 (請求待ち): per 種別 whose 請求 is not done (未発行 / 請求準備; all 無償 = done), 請求待ち projects only
        // (完了 counts as already invoiced: old data often has no 請求 entered).
        //  - 種別 with a 発行済 (or all 無償) 見積: amount = 発行済 見積 − 発行済 請求 (0 when 見積 無償);
        //  - 請求 種別 with no 見積 of that 種別: amount = the 請求 not issued yet.
        $backlogQuery = "SELECT * FROM (SELECT
                {$projectColumns},
                CASE WHEN ge.group_status = '無償' THEN 0
                     ELSE GREATEST(ge.issued_amount - COALESCE(gi.issued_amount, 0), 0) END AS amount,
                COALESCE(gi.total_amount, 0) AS invoice_amount,
                ge.group_status AS estimate_status,
                COALESCE(gi.group_status, '未発行') AS invoice_status,
                ge.item_type AS fee_type,
                CONCAT(p.id, ':', ge.item_type) AS row_key
            {$baseFrom}
            INNER JOIN {$groups} ge ON ge.project_id = p.id AND ge.kind = 'estimate'
            LEFT JOIN {$groups} gi ON gi.project_id = p.id AND gi.kind = 'invoice' AND gi.item_type = ge.item_type
            WHERE {$baseWhere}
              AND p.status = 'waiting_invoice'
              AND (ge.issued_count > 0 OR ge.group_status = '無償')
              AND COALESCE(gi.group_status, '未発行') IN ('未発行', '請求準備')
            UNION ALL
            SELECT
                {$projectColumns},
                GREATEST(gi.total_amount - gi.issued_amount, 0) AS amount,
                gi.total_amount AS invoice_amount,
                NULL AS estimate_status,
                gi.group_status AS invoice_status,
                gi.item_type AS fee_type,
                CONCAT(p.id, ':', gi.item_type) AS row_key
            {$baseFrom}
            INNER JOIN {$groups} gi ON gi.project_id = p.id AND gi.kind = 'invoice'
            LEFT JOIN {$groups} ge ON ge.project_id = p.id AND ge.kind = 'estimate' AND ge.item_type = gi.item_type
            WHERE {$baseWhere}
              AND p.status = 'waiting_invoice'
              AND ge.project_id IS NULL
              AND gi.group_status IN ('未発行', '請求準備')
            ) b
            ORDER BY (b.end_date IS NULL) ASC, b.end_date ASC, b.company_name ASC, b.id ASC, b.fee_type ASC";
        $completedUninvoiced = $this->fetchAll($backlogQuery);
        $this->enrichMonthlyRevenueStatsProjects($completedUninvoiced);
        foreach ($completedUninvoiced as &$backlogProject) {
            $backlogProject['status_label'] = $this->getProjectStatusLabelJa($backlogProject['status'] ?? '');
        }
        unset($backlogProject);

        // キャンセル: per 見積 種別 (a project with no 見積 line: one row, amount 0).
        // 見積済みのみ: the 種別 has a 発行済 見積 line (or its 見積 are all 無償).
        // Month: 完了日, else 期限日, else the last update, else the creation date (never left out).
        $cancelledEstimatedWhere = $cancelledEstimatedOnly ? "AND (ge.issued_count > 0 OR ge.group_status = '無償')" : '';
        $cancelledMonthFilter = $cancelledAllTime
            ? ''
            : "AND DATE_FORMAT(COALESCE(p.actual_end_date, p.end_date, p.updated_at, p.created_at), '%Y-%m') = '{$monthEsc}'";
        $cancelledQuery = "SELECT
                {$projectColumns},
                COALESCE(ge.total_amount, 0) AS amount,
                COALESCE(ge.group_status, '未発行') AS estimate_status,
                ge.item_type AS fee_type,
                CONCAT(p.id, ':', COALESCE(ge.item_type, '')) AS row_key
            {$baseFrom}
            LEFT JOIN {$groups} ge ON ge.project_id = p.id AND ge.kind = 'estimate'
            WHERE {$baseWhere}
              AND p.status = 'cancelled'
              {$cancelledEstimatedWhere}
              {$cancelledMonthFilter}
            ORDER BY company_name ASC, (p.end_date IS NULL) ASC, p.end_date ASC, p.id ASC, fee_type ASC";
        $cancelledProjects = $this->fetchAll($cancelledQuery);
        $this->enrichMonthlyRevenueStatsProjects($cancelledProjects);

        // 未見積: projects (not キャンセル / 完了) with no 発行済 見積 line and no 発行済 請求 line (all periods).
        // Left out: projects whose 見積 lines are all 無償 / 対象外 (counted as quoted), and projects
        // already listed in 未請求 (a 請求 with no 見積), so a project is never in both.
        // amount = the 見積 lines not issued yet (draft amount); estimate_status = 見積作成中 when any line is.
        $unquotedQuery = "SELECT
                {$projectColumns},
                COALESCE(ua.estimate_amount, 0) AS amount,
                CASE
                    WHEN COALESCE(ua.estimate_lines, 0) = 0 THEN NULL
                    WHEN ua.drafting_lines > 0 THEN '見積作成中'
                    ELSE '未発行'
                END AS estimate_status,
                CONCAT('unq-', p.id) AS row_key
            {$baseFrom}
            LEFT JOIN (SELECT ul.project_id,
                    SUM(CASE WHEN ul.kind = 'estimate' THEN 1 ELSE 0 END) AS estimate_lines,
                    SUM(CASE WHEN ul.kind = 'estimate' AND ul.status NOT IN ('無償', '対象外') THEN 1 ELSE 0 END) AS estimate_chargeable,
                    SUM(CASE WHEN ul.kind = 'estimate' AND ul.status = '見積作成中' THEN 1 ELSE 0 END) AS drafting_lines,
                    SUM(CASE WHEN ul.kind = 'estimate' AND ul.status NOT IN ('無償', '対象外') THEN COALESCE(ul.amount, 0) ELSE 0 END) AS estimate_amount,
                    SUM(CASE WHEN ul.status = '発行済' THEN 1 ELSE 0 END) AS issued_lines
                FROM {$lines} ul
                GROUP BY ul.project_id) ua ON ua.project_id = p.id
            WHERE {$baseWhere}
              AND p.status NOT IN ('completed', 'cancelled', 'deleted')
              AND COALESCE(ua.issued_lines, 0) = 0
              AND NOT (COALESCE(ua.estimate_lines, 0) > 0 AND COALESCE(ua.estimate_chargeable, 0) = 0)
            ORDER BY (p.end_date IS NULL) ASC, p.end_date ASC, company_name ASC, p.id ASC";
        $backlogIds = [];
        foreach ($completedUninvoiced as $backlogRow) {
            $backlogIds[(int)$backlogRow['id']] = true;
        }
        $unquotedProjects = array_values(array_filter($this->fetchAll($unquotedQuery), function ($row) use ($backlogIds) {
            return !isset($backlogIds[(int)$row['id']]);
        }));
        $this->enrichMonthlyRevenueStatsProjects($unquotedProjects);
        foreach ($unquotedProjects as &$unquotedProject) {
            $unquotedProject['status_label'] = $this->getProjectStatusLabelJa($unquotedProject['status'] ?? '');
        }
        unset($unquotedProject);

        $monthsQuery = "SELECT DISTINCT month_value AS month,
                DATE_FORMAT(STR_TO_DATE(CONCAT(month_value, '-01'), '%Y-%m-%d'), '%Y年%m月') AS month_label
            FROM (
                SELECT DATE_FORMAT(l.item_date, '%Y-%m') AS month_value
                FROM {$lines} l
                WHERE l.item_date IS NOT NULL AND l.item_date >= '1900-01-01'
                UNION
                SELECT DATE_FORMAT(p.payment_date, '%Y-%m') AS month_value
                FROM {$this->table} p
                WHERE p.department_id = {$deptId} AND p.status != 'deleted' AND p.payment_date IS NOT NULL
            ) months
            WHERE month_value IS NOT NULL AND month_value != ''
            ORDER BY month_value DESC
            LIMIT 24";
        $availableMonths = $this->fetchAll($monthsQuery);

        return [
            'status' => 'success',
            'meta' => [
                'month' => $month,
                'department_id' => $deptId,
                'is_energy_department' => $energySplit ? 1 : 0,
                'available_months' => $availableMonths,
                'closing' => $this->getRevenueMonthClosing($deptId, $month),
                'closed_months' => $this->getClosedMonthsForDepartment($deptId),
                'can_close_month' => (($_SESSION['authority'] ?? '') === 'administrator') ? 1 : 0,
                'target_summary' => [
                    'fiscal_year' => $fiscalYear,
                    'fiscal_start_month' => $fiscalStartMonth,
                    'fiscal_month_count' => $fiscalMonthCount,
                    'department_yearly_target' => $departmentYearlyTarget,
                    'monthly_target_sales' => $monthlyTargetSales,
                    'cumulative_target_sales' => $cumulativeTargetSales,
                    'monthly_actual_sales' => $monthlyActualSales,
                    'cumulative_actual_sales' => $cumulativeActualSales,
                ],
            ],
            'summary_by_company' => $summaryRows,
            'summary_totals' => $totals,
            'summary_by_company_caily' => $summaryCaily['rows'],
            'summary_totals_caily' => $summaryCaily['totals'],
            'summary_by_company_guis' => $summaryGuis['rows'],
            'summary_totals_guis' => $summaryGuis['totals'],
            'estimated_projects' => $estimatedProjects,
            'invoiced_projects' => $invoicedProjects,
            'completed_uninvoiced' => $completedUninvoiced,
            'cancelled_projects' => $cancelledProjects,
            'unquoted_projects' => $unquotedProjects,
        ];
    }

    /**
     * Paginated invoiced projects list for accounting (all-time, invoice_date ASC).
     */
    function listInvoicedProjects($params = null) {
        $department_id = isset($_GET['department_id']) ? intval($_GET['department_id']) : 0;
        $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
        $perPage = isset($_GET['per_page']) ? intval($_GET['per_page']) : 50;
        if ($perPage < 1) {
            $perPage = 50;
        }
        if ($perPage > 100) {
            $perPage = 100;
        }
        $offset = ($page - 1) * $perPage;

        $filterInvoiceMonth = isset($_GET['filterInvoiceMonth']) ? trim((string)$_GET['filterInvoiceMonth']) : '';
        $filterCompany = isset($_GET['filterCompany']) ? trim((string)$_GET['filterCompany']) : '';
        $filterBranch = isset($_GET['filterBranch']) ? trim((string)$_GET['filterBranch']) : '';
        $filterInvoiceNumber = isset($_GET['filterInvoiceNumber']) ? trim((string)$_GET['filterInvoiceNumber']) : '';
        $filterPaymentMonth = isset($_GET['filterPaymentMonth']) ? trim((string)$_GET['filterPaymentMonth']) : '';
        $filterPaymentStatus = isset($_GET['filterPaymentStatus']) ? trim((string)$_GET['filterPaymentStatus']) : '';
        $filterReceiptNumber = isset($_GET['filterReceiptNumber']) ? trim((string)$_GET['filterReceiptNumber']) : '';
        $filterTantou = isset($_GET['filterTantou']) ? trim((string)$_GET['filterTantou']) : '';
        $filterKeyword = isset($_GET['filterKeyword']) ? trim((string)$_GET['filterKeyword']) : '';

        if ($department_id <= 0) {
            return ['status' => 'error', 'error' => 'department_id required'];
        }
        if (!$this->canUserViewDepartmentRevenueStats($department_id)) {
            return ['status' => 'error', 'error' => 'Forbidden', 'http_status' => 403];
        }
        if ($filterInvoiceMonth !== '' && !preg_match('/^\d{4}-\d{2}$/', $filterInvoiceMonth)) {
            return ['status' => 'error', 'error' => 'Invalid filterInvoiceMonth format'];
        }
        if ($filterPaymentMonth !== '' && !preg_match('/^\d{4}-\d{2}$/', $filterPaymentMonth)) {
            return ['status' => 'error', 'error' => 'Invalid filterPaymentMonth format'];
        }

        $deptId = intval($department_id);
        $baseFrom = $this->getMonthlyRevenueStatsBaseFromSql();
        $companyLabel = $this->sqlMonthlyRevenueCompanyLabel();
        $branchExpr = $this->sqlEffectiveBranchName();
        $contactExpr = $this->sqlEffectiveContactName();

        // 請求済み = the project has a 発行済 請求 line (in the 請求月 when filtered). 入金 is per
        // project, so one row per project: 請求金額 = sum of those lines, 請求日 = the latest.
        $lines = $this->sqlRevenuePaymentLines($deptId, $this->isEnergyDepartmentById($deptId));
        $issuedMonth = ($filterKeyword === '' && $filterInvoiceMonth !== '') ? $filterInvoiceMonth : null;
        $baseFrom .= "\n            INNER JOIN " . $this->sqlIssuedInvoiceByProject($lines, $issuedMonth) . " inv ON inv.project_id = p.id";
        $invoiceAmountExpr = 'inv.invoice_amount';

        $whereArr = [
            "p.department_id = {$deptId}",
            "p.status != 'deleted'",
        ];

        if ($filterKeyword !== '') {
            $whereArr[] = $this->buildKeywordFilterWhere($filterKeyword);
        } else {
            if ($filterPaymentMonth !== '') {
                $whereArr[] = "p.payment_date IS NOT NULL AND DATE_FORMAT(p.payment_date, '%Y-%m') = '" . $this->escape($filterPaymentMonth) . "'";
            }
            if ($filterPaymentStatus !== '') {
                $allowedPaymentStatuses = ['未入金', '入金済', '入金拒否'];
                if (!in_array($filterPaymentStatus, $allowedPaymentStatuses, true)) {
                    return ['status' => 'error', 'error' => 'Invalid filterPaymentStatus'];
                }
                $whereArr[] = "p.payment_status = '" . $this->escape($filterPaymentStatus) . "'";
            }
            if ($filterTantou !== '') {
                if (!in_array($filterTantou, ['CAILY', 'GUIS'], true)) {
                    return ['status' => 'error', 'error' => 'Invalid filterTantou'];
                }
                $whereArr[] = "p.tantou = '" . $this->escape($filterTantou) . "'";
            }
            if ($filterCompany !== '') {
                $whereArr[] = $this->buildFlexibleLikeWhere($filterCompany, [$this->sqlEffectiveCompanyName()]);
            }
            if ($filterBranch !== '') {
                $whereArr[] = $this->buildFlexibleLikeWhere($filterBranch, [$branchExpr]);
            }
            if ($filterInvoiceNumber !== '') {
                $whereArr[] = $this->buildFlexibleLikeWhere($filterInvoiceNumber, ['p.invoice_number']);
            }
            if ($filterReceiptNumber !== '') {
                $whereArr[] = $this->buildFlexibleLikeWhere($filterReceiptNumber, ['p.receipt_number']);
            }
        }

        $whereSql = implode(' AND ', $whereArr);

        $unpaidWhereArr = array_values(array_filter($whereArr, function($clause) {
            return strpos($clause, 'p.payment_status') === false;
        }));
        $unpaidWhereArr[] = "p.payment_status = '未入金'";
        $unpaidWhereSql = implode(' AND ', $unpaidWhereArr);

        $rejectedWhereArr = array_values(array_filter($whereArr, function($clause) {
            return strpos($clause, 'p.payment_status') === false;
        }));
        $rejectedWhereArr[] = "p.payment_status = '入金拒否'";
        $rejectedWhereSql = implode(' AND ', $rejectedWhereArr);

        $countRow = $this->fetchOne("SELECT COUNT(*) AS cnt {$baseFrom} WHERE {$whereSql}");
        $totalCount = intval($countRow['cnt'] ?? 0);
        $totalPages = $perPage > 0 ? (int)ceil($totalCount / $perPage) : 0;

        $totalsQuery = sprintf(
            "SELECT
                COUNT(*) AS invoice_count,
                COALESCE(SUM(%s), 0) AS invoice_amount,
                SUM(CASE WHEN p.payment_status = '入金済' THEN 1 ELSE 0 END) AS payment_count,
                COALESCE(SUM(CASE WHEN p.payment_status = '入金済' THEN COALESCE(p.payment_amount, 0) ELSE 0 END), 0) AS payment_amount
             %s
             WHERE %s",
            $invoiceAmountExpr,
            $baseFrom,
            $whereSql
        );
        $totalsRow = $this->fetchOne($totalsQuery);

        $unpaidTotalsQuery = sprintf(
            "SELECT
                COUNT(*) AS unpaid_count,
                COALESCE(SUM(%s), 0) AS unpaid_invoice_amount
             %s
             WHERE %s",
            $invoiceAmountExpr,
            $baseFrom,
            $unpaidWhereSql
        );
        $unpaidTotalsRow = $this->fetchOne($unpaidTotalsQuery);

        $rejectedTotalsQuery = sprintf(
            "SELECT
                COUNT(*) AS rejected_count,
                COALESCE(SUM(%s), 0) AS rejected_invoice_amount
             %s
             WHERE %s",
            $invoiceAmountExpr,
            $baseFrom,
            $rejectedWhereSql
        );
        $rejectedTotalsRow = $this->fetchOne($rejectedTotalsQuery);

        $listQuery = sprintf(
            "SELECT
                p.id,
                p.name,
                %s AS company_name,
                %s AS branch_name,
                %s AS contact_name,
                pp.construction_number AS parent_construction_number,
                '発行済' AS invoice_status,
                inv.invoice_date,
                inv.line_count AS invoice_line_count,
                p.invoice_number,
                %s AS invoice_amount,
                p.payment_status,
                p.payment_date,
                COALESCE(p.payment_amount, 0) AS payment_amount,
                p.receipt_number,
                p.payment_note,
                p.tantou,
                p.project_order_type,
                pp.scale AS parent_scale,
                pp.type1 AS parent_type1,
                pp.type2 AS parent_type2,
                p.teams
             %s
             WHERE %s
             ORDER BY inv.invoice_date ASC, company_name ASC, p.id ASC
             LIMIT %d, %d",
            $companyLabel,
            $branchExpr,
            $contactExpr,
            $invoiceAmountExpr,
            $baseFrom,
            $whereSql,
            $offset,
            $perPage
        );
        $projects = $this->fetchAll($listQuery);
        $this->enrichMonthlyRevenueStatsProjects($projects);
        $this->attachIssuedInvoiceLines($projects, $lines, $issuedMonth);

        return [
            'status' => 'success',
            'meta' => [
                'department_id' => $deptId,
                'page' => $page,
                'per_page' => $perPage,
                'total_count' => $totalCount,
                'total_pages' => $totalPages,
                'totals' => [
                    'unpaid_count' => intval($unpaidTotalsRow['unpaid_count'] ?? 0),
                    'unpaid_invoice_amount' => floatval($unpaidTotalsRow['unpaid_invoice_amount'] ?? 0),
                    'rejected_count' => intval($rejectedTotalsRow['rejected_count'] ?? 0),
                    'rejected_invoice_amount' => floatval($rejectedTotalsRow['rejected_invoice_amount'] ?? 0),
                    'payment_count' => intval($totalsRow['payment_count'] ?? 0),
                    'payment_amount' => floatval($totalsRow['payment_amount'] ?? 0),
                ],
            ],
            'projects' => $projects,
        ];
    }

    /**
     * Monthly payment report: paid projects grouped by payment month.
     */
    function getMonthlyPaymentReport($params = null) {
        $department_id = isset($_GET['department_id']) ? intval($_GET['department_id']) : 0;
        $month = isset($_GET['month']) ? trim((string)$_GET['month']) : '';
        $filterKeyword = isset($_GET['filterKeyword']) ? trim((string)$_GET['filterKeyword']) : '';

        if ($department_id <= 0) {
            return ['status' => 'error', 'error' => 'department_id required'];
        }
        if (!$this->canUserViewDepartmentRevenueStats($department_id)) {
            return ['status' => 'error', 'error' => 'Forbidden', 'http_status' => 403];
        }
        if ($month !== '' && !preg_match('/^\d{4}-\d{2}$/', $month)) {
            return ['status' => 'error', 'error' => 'Invalid month format'];
        }

        $deptId = intval($department_id);
        $baseFrom = $this->getMonthlyRevenueStatsBaseFromSql();
        $companyLabel = $this->sqlMonthlyRevenueCompanyLabel();
        $branchExpr = $this->sqlEffectiveBranchName();
        $lines = $this->sqlRevenuePaymentLines($deptId, $this->isEnergyDepartmentById($deptId));
        $baseFrom .= "\n            LEFT JOIN " . $this->sqlIssuedInvoiceByProject($lines) . " inv ON inv.project_id = p.id";
        $invoiceAmountExpr = "COALESCE(inv.invoice_amount, CASE WHEN COALESCE(p.invoice_amount, 0) > 0 THEN p.invoice_amount ELSE COALESCE(p.amount, 0) END)";

        $whereArr = [
            "p.department_id = {$deptId}",
            "p.status != 'deleted'",
            "p.payment_status = '入金済'",
            "p.payment_date IS NOT NULL",
        ];

        if ($month !== '') {
            $whereArr[] = "DATE_FORMAT(p.payment_date, '%Y-%m') = '" . $this->escape($month) . "'";
        }
        if ($filterKeyword !== '') {
            $whereArr[] = $this->buildKeywordFilterWhere($filterKeyword);
        }

        $whereSql = implode(' AND ', $whereArr);

        $listQuery = sprintf(
            "SELECT
                p.id,
                p.name,
                %s AS company_name,
                %s AS branch_name,
                pp.construction_number AS parent_construction_number,
                COALESCE(inv.invoice_date, p.invoice_date) AS invoice_date,
                p.invoice_number,
                %s AS invoice_amount,
                p.payment_status,
                p.payment_date,
                COALESCE(p.payment_amount, 0) AS payment_amount,
                p.receipt_number,
                p.payment_note,
                p.tantou,
                p.project_order_type,
                pp.scale AS parent_scale,
                pp.type1 AS parent_type1,
                pp.type2 AS parent_type2,
                p.teams
             %s
             WHERE %s
             ORDER BY p.payment_date ASC, company_name ASC, p.id ASC",
            $companyLabel,
            $branchExpr,
            $invoiceAmountExpr,
            $baseFrom,
            $whereSql
        );
        $projects = $this->fetchAll($listQuery);
        $this->enrichMonthlyRevenueStatsProjects($projects);

        $groupMap = [];
        $groupOrder = [];
        $grandTotals = [
            'payment_count' => 0,
            'payment_amount' => 0,
        ];

        foreach ($projects as $project) {
            $paymentDate = $project['payment_date'] ?? '';
            $monthKey = '';
            if ($paymentDate && preg_match('/^(\d{4}-\d{2})/', (string)$paymentDate, $matches)) {
                $monthKey = $matches[1];
            }
            if ($monthKey === '') {
                continue;
            }

            if (!isset($groupMap[$monthKey])) {
                $groupMap[$monthKey] = [
                    'month' => $monthKey,
                    'month_label' => date('Y年m月', strtotime($monthKey . '-01')),
                    'totals' => [
                        'payment_count' => 0,
                        'payment_amount' => 0,
                    ],
                    'projects' => [],
                ];
                $groupOrder[] = $monthKey;
            }

            $amount = floatval($project['payment_amount'] ?? 0);
            $groupMap[$monthKey]['projects'][] = $project;
            $groupMap[$monthKey]['totals']['payment_count']++;
            $groupMap[$monthKey]['totals']['payment_amount'] += $amount;
            $grandTotals['payment_count']++;
            $grandTotals['payment_amount'] += $amount;
        }

        rsort($groupOrder);
        $groups = array_map(function($monthKey) use ($groupMap) {
            return $groupMap[$monthKey];
        }, $groupOrder);

        return [
            'status' => 'success',
            'meta' => [
                'department_id' => $deptId,
                'month' => $month,
                'totals' => $grandTotals,
            ],
            'groups' => $groups,
        ];
    }

    /**
     * Fiscal-year payment totals vs department revenue target (Jul–Jun).
     * fiscal_year = fiscal end calendar year (e.g. 2026 = Jul 2025 – Jun 2026).
     */
    function getFiscalYearPaymentStats($params = null) {
        $department_id = isset($_GET['department_id']) ? intval($_GET['department_id']) : 0;
        $fiscalYear = isset($_GET['fiscal_year']) ? intval($_GET['fiscal_year']) : 0;

        if ($department_id <= 0) {
            return ['status' => 'error', 'error' => 'department_id required'];
        }
        if (!$this->canUserViewDepartmentRevenueStats($department_id)) {
            return ['status' => 'error', 'error' => 'Forbidden', 'http_status' => 403];
        }
        if ($fiscalYear < 2000 || $fiscalYear > 2100) {
            return ['status' => 'error', 'error' => 'Invalid fiscal_year'];
        }

        $deptId = intval($department_id);
        $fiscalStartYear = $fiscalYear - 1;
        $fiscalStartDate = sprintf('%04d-07-01', $fiscalStartYear);
        $fiscalEndDate = sprintf('%04d-06-30', $fiscalYear);
        $fiscalYearLabel = sprintf('FY%d (%d年7月〜%d年6月)', $fiscalYear, $fiscalStartYear, $fiscalYear);

        $departmentTargetTable = DB_PREFIX . 'department_revenue_targets';
        $this->query("CREATE TABLE IF NOT EXISTS `{$departmentTargetTable}` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `department_id` int(11) NOT NULL,
            `year` int(4) NOT NULL,
            `yearly_target` decimal(15,2) NOT NULL DEFAULT 0.00,
            `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `unique_department_year` (`department_id`, `year`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $departmentTargetQuery = sprintf(
            "SELECT yearly_target FROM {$departmentTargetTable}
             WHERE department_id = %d AND year = %d
             LIMIT 1",
            $deptId,
            $fiscalYear
        );
        $departmentTargetRow = $this->fetchOne($departmentTargetQuery);
        $yearlyTarget = floatval($departmentTargetRow['yearly_target'] ?? 0);

        $baseFrom = $this->getMonthlyRevenueStatsBaseFromSql();
        $totalsQuery = sprintf(
            "SELECT
                COUNT(*) AS payment_count,
                COALESCE(SUM(COALESCE(p.payment_amount, 0)), 0) AS payment_amount
             %s
             WHERE p.department_id = %d
               AND p.status != 'deleted'
               AND p.payment_status = '入金済'
               AND p.payment_date IS NOT NULL
               AND p.payment_date >= '%s'
               AND p.payment_date <= '%s'",
            $baseFrom,
            $deptId,
            $this->escape($fiscalStartDate),
            $this->escape($fiscalEndDate)
        );
        $totalsRow = $this->fetchOne($totalsQuery);
        $paymentCount = intval($totalsRow['payment_count'] ?? 0);
        $paymentAmount = floatval($totalsRow['payment_amount'] ?? 0);
        $achievementRate = ($yearlyTarget > 0) ? ($paymentAmount / $yearlyTarget * 100) : 0;

        return [
            'status' => 'success',
            'meta' => [
                'department_id' => $deptId,
                'fiscal_year' => $fiscalYear,
                'fiscal_year_label' => $fiscalYearLabel,
                'fiscal_start_date' => $fiscalStartDate,
                'fiscal_end_date' => $fiscalEndDate,
                'payment_count' => $paymentCount,
                'payment_amount' => $paymentAmount,
                'yearly_target' => $yearlyTarget,
                'achievement_rate' => $achievementRate,
            ],
        ];
    }

    /**
     * Derived table per project of its 発行済 請求 lines ($month 'Y-m': only lines dated then):
     * project_id, invoice_amount (sum), invoice_date (latest), line_count.
     */
    private function sqlIssuedInvoiceByProject($linesSql, $month = null) {
        return "(SELECT il.project_id,
                SUM(COALESCE(il.amount, 0)) AS invoice_amount,
                MAX(il.item_date) AS invoice_date,
                COUNT(*) AS line_count
            FROM {$linesSql} il
            WHERE " . $this->sqlIssuedInvoiceLineWhere('il', $month) . "
            GROUP BY il.project_id)";
    }

    private function sqlIssuedInvoiceLineWhere($alias, $month = null) {
        $where = "{$alias}.kind = 'invoice' AND {$alias}.status = '発行済' AND {$alias}.item_date IS NOT NULL";
        if ($month !== null) {
            $where .= " AND DATE_FORMAT({$alias}.item_date, '%Y-%m') = '" . $this->escape($month) . "'";
        }
        return $where;
    }

    /** Adds `invoice_lines` [{item_date, item_type, amount}] (発行済 請求, by date) to each row. */
    private function attachIssuedInvoiceLines(array &$projects, $linesSql, $month = null) {
        $ids = [];
        foreach ($projects as $row) {
            $ids[] = intval($row['id']);
        }
        $byProject = [];
        if (!empty($ids)) {
            $rows = $this->fetchAll("SELECT il.project_id, il.item_date, il.item_type, il.amount
                FROM {$linesSql} il
                WHERE " . $this->sqlIssuedInvoiceLineWhere('il', $month) . "
                  AND il.project_id IN (" . implode(',', array_unique($ids)) . ")
                ORDER BY il.item_date ASC, il.line_id ASC");
            foreach ((is_array($rows) ? $rows : []) as $r) {
                $byProject[intval($r['project_id'])][] = [
                    'item_date' => (string)$r['item_date'],
                    'item_type' => (string)$r['item_type'],
                    'amount' => floatval($r['amount']),
                ];
            }
        }
        foreach ($projects as &$row) {
            $row['invoice_lines'] = $byProject[intval($row['id'])] ?? [];
        }
        unset($row);
    }

    // ---------------------------------------------------------------------
    // 決済明細 (payment items): 見積 / 請求 each hold any number of lines
    // { item_date, item_type (free tag), amount (税抜), status }.
    // The legacy single-value columns on projects (amount, estimate_*, invoice_*,
    // *_application_*, *_design_*) are derived from the lines on save, so reports,
    // filters and the 完了 check keep reading them unchanged.
    // Migration of stored data: sql/add_project_payment_items.sql
    // ---------------------------------------------------------------------

    const PAYMENT_ITEM_ESTIMATE_STATUSES = ['未発行', '見積作成中', '発行済', '無償', '対象外'];
    const PAYMENT_ITEM_INVOICE_STATUSES = ['未発行', '請求準備', '発行済', '無償', '対象外'];
    /** Types stored before 決済明細 existed (省エネ fee split); always offered as suggestions. */
    const PAYMENT_ITEM_LEGACY_TYPES = ['申請費', '設計費'];
    /** 種別 of the single 見積 / 請求 value stored before 決済明細 (通常部署). */
    const PAYMENT_ITEM_DEFAULT_LEGACY_TYPE = '設計費';
    const PAYMENT_ITEM_MAX_LINES = 200;
    /** 省エネ 日付検索: default tasks whose 期限 can be searched (filterDateField = task_due:<title>). */
    const ENERGY_TASK_DUE_DATE_FILTER_TITLES = ['計算確認', '申請代行', '計算書作成'];
    /** 注文書 column per 請求 種別: a 請求 line of that 種別 becomes 発行済 only once it is checked */
    const ORDER_FORM_FIELDS = ['申請費' => 'order_form_application_at', '設計費' => 'order_form_design_at'];

    private function paymentItemsTable() {
        return DB_PREFIX . 'project_payment_items';
    }

    private function ensurePaymentItemsTable() {
        static $ensured = false;
        if ($ensured) {
            return;
        }
        $ensured = true;
        try {
            $this->query("CREATE TABLE IF NOT EXISTS `" . $this->paymentItemsTable() . "` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `project_id` INT NOT NULL,
                `kind` VARCHAR(10) NOT NULL COMMENT 'estimate=見積, invoice=請求',
                `item_date` DATETIME NULL DEFAULT NULL,
                `item_type` VARCHAR(100) NOT NULL DEFAULT '' COMMENT '種別タグ',
                `amount` DECIMAL(15,2) NULL DEFAULT NULL COMMENT '税抜',
                `status` VARCHAR(20) NOT NULL DEFAULT '未発行',
                `sort_order` INT NOT NULL DEFAULT 0,
                `created_at` DATETIME NULL DEFAULT NULL,
                `updated_at` DATETIME NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_project_kind` (`project_id`, `kind`, `sort_order`),
                KEY `idx_item_type` (`item_type`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } catch (Exception $e) {
            error_log('ensurePaymentItemsTable failed: ' . $e->getMessage());
        }
    }

    private function normalizePaymentItemStatus($status) {
        $status = trim((string)$status);
        if ($status === '発行済み') {
            return '発行済';
        }
        return $status === '' ? '未発行' : $status;
    }

    /**
     * Line date as 'Y-m-d H:i:s' ('' when empty). The time is kept: the legacy
     * 見積日/請求日 carry one (e.g. 18:57), and saving a line whose date was not
     * touched must not move it to 18:00. A date without time gets 18:00, like the
     * other 決済 dates.
     */
    private function paymentItemDateValue($value) {
        $value = str_replace('/', '-', trim((string)$value));
        if ($value === '') {
            return '';
        }
        $ts = strtotime($value);
        if ($ts === false) {
            return false;
        }
        if (preg_match('/^\d{4}-\d{1,2}-\d{1,2}$/', $value)) {
            return date('Y-m-d', $ts) . ' 18:00:00';
        }
        return date('Y-m-d H:i:s', $ts);
    }

    private function isMeaningfulLegacyPaymentValue($amount, $date, $status) {
        return floatval($amount) > 0
            || trim((string)$date) !== ''
            || $this->normalizePaymentItemStatus($status) !== '未発行';
    }

    /**
     * $fallbackAmount: used when a 発行済 line has no amount (old 請求 rows were often
     * saved without one; the stats then took the 見積 amount).
     */
    private function legacyPaymentItem($kind, $type, $amount, $date, $status, $order, $fallbackAmount = null) {
        $status = $this->normalizePaymentItemStatus($status);
        $waived = $status === '無償' || $status === '対象外';
        if ($status === '発行済' && floatval($amount) <= 0 && floatval($fallbackAmount) > 0) {
            $amount = $fallbackAmount;
        }
        return [
            'id' => null,
            'kind' => $kind,
            'item_date' => $this->paymentItemDateValue($date),
            'item_type' => $type,
            'amount' => $waived ? 0 : (($amount === null || $amount === '') ? null : floatval($amount)),
            'status' => $status,
            'sort_order' => $order,
        ];
    }

    /**
     * Lines built from the legacy columns for a project with no stored lines yet
     * (same rules as sql/add_project_payment_items.sql): a project not yet migrated
     * still shows its values, and saving it does not wipe them.
     */
    private function buildPaymentItemsFromLegacy(array $p, $isEnergy) {
        $items = [];
        if (!$isEnergy) {
            if ($this->isMeaningfulLegacyPaymentValue($p['amount'] ?? null, $p['estimate_date'] ?? '', $p['estimate_status'] ?? '')) {
                $items[] = $this->legacyPaymentItem('estimate', self::PAYMENT_ITEM_DEFAULT_LEGACY_TYPE, $p['amount'] ?? null, $p['estimate_date'] ?? '', $p['estimate_status'] ?? '', 1);
            }
            if ($this->isMeaningfulLegacyPaymentValue($p['invoice_amount'] ?? null, $p['invoice_date'] ?? '', $p['invoice_status'] ?? '')) {
                $items[] = $this->legacyPaymentItem('invoice', self::PAYMENT_ITEM_DEFAULT_LEGACY_TYPE, $p['invoice_amount'] ?? null, $p['invoice_date'] ?? '', $p['invoice_status'] ?? '', 1, $p['amount'] ?? null);
            }
            return $items;
        }
        $legacyKeys = [
            'estimate' => ['amount', 'estimate_date', 'estimate_status'],
            'invoice' => ['invoice_amount', 'invoice_date', 'invoice_status'],
        ];
        $estimateFeeAmount = ['申請費' => null, '設計費' => $p['estimate_design_amount'] ?? null];
        foreach ($legacyKeys as $kind => $legacy) {
            $a = $p[$kind . '_application_amount'] ?? null;
            $d = $p[$kind . '_application_date'] ?? '';
            $s = $p[$kind . '_application_status'] ?? '';
            if (($a === null || $a === '') && trim((string)$d) === '' && trim((string)$s) === '') {
                $a = $p[$legacy[0]] ?? null;
                $d = $p[$legacy[1]] ?? '';
                $s = $p[$legacy[2]] ?? '';
            }
            if ($kind === 'estimate') {
                $estimateFeeAmount['申請費'] = $a;
            }
            if ($this->isMeaningfulLegacyPaymentValue($a, $d, $s)) {
                $items[] = $this->legacyPaymentItem($kind, '申請費', $a, $d, $s, 1, $kind === 'invoice' ? $estimateFeeAmount['申請費'] : null);
            }
            $a = $p[$kind . '_design_amount'] ?? null;
            $d = $p[$kind . '_design_date'] ?? '';
            $s = $p[$kind . '_design_status'] ?? '';
            if ($this->isMeaningfulLegacyPaymentValue($a, $d, $s)) {
                $items[] = $this->legacyPaymentItem($kind, '設計費', $a, $d, $s, 2, $kind === 'invoice' ? $estimateFeeAmount['設計費'] : null);
            }
        }
        return $items;
    }

    private function fetchPaymentItemRows($projectId) {
        $this->ensurePaymentItemsTable();
        $rows = $this->fetchAll(sprintf(
            "SELECT id, kind, item_date, item_type, amount, status, sort_order FROM `%s`
             WHERE project_id = %d ORDER BY FIELD(kind, 'estimate', 'invoice'), sort_order, id",
            $this->paymentItemsTable(),
            intval($projectId)
        ));
        return is_array($rows) ? $rows : [];
    }

    /** Lines for the 決済情報 UI: [{ id, kind, item_date ('Y-m-d H:i:s'|''), item_type, amount|null, status }] */
    private function getPaymentItemsForProject(array $project) {
        $rows = $this->fetchPaymentItemRows($project['id']);
        if (empty($rows)) {
            return $this->buildPaymentItemsFromLegacy($project, $this->isEnergyDepartmentById($project['department_id'] ?? 0));
        }
        $items = [];
        foreach ($rows as $r) {
            $items[] = [
                'id' => intval($r['id']),
                'kind' => $r['kind'],
                'item_date' => !empty($r['item_date']) ? (string)$r['item_date'] : '',
                'item_type' => (string)$r['item_type'],
                'amount' => ($r['amount'] === null || $r['amount'] === '') ? null : floatval($r['amount']),
                'status' => $this->normalizePaymentItemStatus($r['status']),
                'sort_order' => intval($r['sort_order']),
            ];
        }
        return $items;
    }

    /**
     * Adds `payment_items` to each project row (one query for all rows). Rows with no
     * stored lines get the lines built from their legacy columns, as getById does.
     * A row's `department_name` decides 省エネ when present.
     */
    public function attachPaymentItems(array &$projects) {
        $ids = [];
        foreach ($projects as $p) {
            if (!empty($p['id'])) {
                $ids[] = intval($p['id']);
            }
        }
        $byProject = [];
        if (!empty($ids)) {
            $this->ensurePaymentItemsTable();
            $rows = $this->fetchAll(sprintf(
                "SELECT id, project_id, kind, item_date, item_type, amount, status, sort_order FROM `%s`
                 WHERE project_id IN (%s) ORDER BY project_id, FIELD(kind, 'estimate', 'invoice'), sort_order, id",
                $this->paymentItemsTable(),
                implode(',', array_unique($ids))
            ));
            foreach ((is_array($rows) ? $rows : []) as $r) {
                $byProject[intval($r['project_id'])][] = [
                    'id' => intval($r['id']),
                    'kind' => $r['kind'],
                    'item_date' => !empty($r['item_date']) ? (string)$r['item_date'] : '',
                    'item_type' => (string)$r['item_type'],
                    'amount' => ($r['amount'] === null || $r['amount'] === '') ? null : floatval($r['amount']),
                    'status' => $this->normalizePaymentItemStatus($r['status']),
                    'sort_order' => intval($r['sort_order']),
                ];
            }
        }
        foreach ($projects as &$p) {
            $pid = intval($p['id'] ?? 0);
            if (isset($byProject[$pid])) {
                $p['payment_items'] = $byProject[$pid];
                continue;
            }
            $isEnergy = array_key_exists('department_name', $p)
                ? mb_strpos((string)$p['department_name'], '省エネ') !== false
                : $this->isEnergyDepartmentById($p['department_id'] ?? 0);
            $p['payment_items'] = $this->buildPaymentItemsFromLegacy($p, $isEnergy);
        }
        unset($p);
        foreach ($projects as &$p) {
            $p['closed_months'] = $this->getClosedMonthsForDepartment($p['department_id'] ?? 0);
        }
        unset($p);
    }

    /** Whitelist for the 種別 tag input: types saved so far (most used first) + the legacy fee types. */
    private function getPaymentItemTypeSuggestions() {
        $this->ensurePaymentItemsTable();
        $rows = $this->fetchAll(sprintf(
            "SELECT item_type, COUNT(*) AS cnt FROM `%s` WHERE item_type <> ''
             GROUP BY item_type ORDER BY cnt DESC, item_type LIMIT 100",
            $this->paymentItemsTable()
        ));
        $types = [];
        foreach ((is_array($rows) ? $rows : []) as $r) {
            $types[] = (string)$r['item_type'];
        }
        foreach (self::PAYMENT_ITEM_LEGACY_TYPES as $t) {
            if (!in_array($t, $types, true)) {
                $types[] = $t;
            }
        }
        return $types;
    }

    /**
     * Validate the posted JSON lines.
     * @return array ['ok' => true, 'items' => [...]] | ['ok' => false, 'error' => '...']
     */
    private function parsePostedPaymentItems($raw) {
        $decoded = json_decode((string)$raw, true);
        if (!is_array($decoded)) {
            return ['ok' => false, 'error' => '決済明細の形式が正しくありません。'];
        }
        if (count($decoded) > self::PAYMENT_ITEM_MAX_LINES) {
            return ['ok' => false, 'error' => '決済明細が多すぎます。'];
        }
        $items = [];
        $order = ['estimate' => 0, 'invoice' => 0];
        foreach ($decoded as $row) {
            if (!is_array($row)) {
                continue;
            }
            $kind = isset($row['kind']) ? (string)$row['kind'] : '';
            if ($kind !== 'estimate' && $kind !== 'invoice') {
                continue;
            }
            $label = $kind === 'estimate' ? '見積' : '請求';
            $allowed = $kind === 'estimate' ? self::PAYMENT_ITEM_ESTIMATE_STATUSES : self::PAYMENT_ITEM_INVOICE_STATUSES;
            $status = $this->normalizePaymentItemStatus($row['status'] ?? '');
            if (!in_array($status, $allowed, true)) {
                $status = '未発行';
            }

            $rawDate = str_replace('/', '-', trim((string)($row['item_date'] ?? '')));
            $date = $this->paymentItemDateValue($rawDate);
            // strtotime() rolls impossible dates over (2026-02-30 -> 03-02): reject them instead.
            if ($date !== false && preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $rawDate, $dm)
                && !checkdate((int)$dm[2], (int)$dm[3], (int)$dm[1])) {
                $date = false;
            }
            if ($date === false) {
                return ['ok' => false, 'error' => $label . 'の日付が正しくありません。'];
            }

            $rawAmount = $row['amount'] ?? null;
            $amount = null;
            if ($rawAmount !== null && trim((string)$rawAmount) !== '') {
                if (strpos((string)$rawAmount, '-') !== false) {
                    return ['ok' => false, 'error' => $label . 'の金額が正しくありません。'];
                }
                $digits = preg_replace('/[^\d.]/', '', (string)$rawAmount);
                $amount = $digits === '' ? null : floatval($digits);
            }
            if ($status === '無償' || $status === '対象外') {
                $amount = 0;
            }
            // a blank line (the editor's default 設計費/申請費 rows left untouched) carries nothing:
            // storing it would add empty rows to the stats (e.g. キャンセル per 種別)
            if ($date === '' && $amount === null && $status === '未発行') {
                continue;
            }
            if ($status === '発行済' && ($date === '' || $amount === null || $amount <= 0)) {
                return ['ok' => false, 'error' => $label . 'を発行済にするには日付・金額が必要です。'];
            }

            // The API entity-encodes its output, so a client may send back "A&amp;B" for "A&B":
            // store the plain text, or every save would encode the tag once more.
            $type = htmlspecialchars_decode(trim((string)($row['item_type'] ?? '')), ENT_QUOTES);
            $type = $this->validateUTF8MB4(mb_substr(trim($type), 0, 100));

            $order[$kind]++;
            $items[] = [
                'kind' => $kind,
                'item_date' => $date,
                'item_type' => $type,
                'amount' => $amount,
                'status' => $status,
                'sort_order' => $order[$kind],
            ];
        }
        return ['ok' => true, 'items' => $items];
    }

    /**
     * One legacy value set from a group of lines.
     * - amount: sum (null when no line has an amount)
     * - date:   latest line date
     * - status: all 無償/対象外 → 無償; all 発行済/無償/対象外 → 発行済;
     *           any 見積作成中/請求準備 → that; otherwise (or no lines) 未発行
     * @return array [amount|null, 'Y-m-d'|'', status]
     */
    private function summarizePaymentItems(array $items) {
        if (empty($items)) {
            return [null, '', '未発行'];
        }
        $sum = null;
        $date = '';
        $allWaived = true;
        $allReady = true;
        $inProgress = '';
        foreach ($items as $it) {
            if ($it['amount'] !== null) {
                $sum = ($sum === null ? 0 : $sum) + floatval($it['amount']);
            }
            if ($it['item_date'] !== '' && $it['item_date'] > $date) {
                $date = $it['item_date'];
            }
            $s = $it['status'];
            $waived = $s === '無償' || $s === '対象外';
            if (!$waived) {
                $allWaived = false;
                if ($s !== '発行済') {
                    $allReady = false;
                }
            }
            if ($s === '見積作成中' || $s === '請求準備') {
                $inProgress = $s;
            }
        }
        if ($allWaived) {
            $status = '無償';
        } elseif ($allReady) {
            $status = '発行済';
        } elseif ($inProgress !== '') {
            $status = $inProgress;
        } else {
            $status = '未発行';
        }
        return [$sum, $date, $status];
    }

    /**
     * Legacy column values derived from the lines, POST-shaped ('' = NULL).
     * Combined columns always; the 申請費 / 設計費 columns too for a 省エネ project.
     */
    private function derivePaymentLegacyFields(array $items, $isEnergy) {
        $byKind = ['estimate' => [], 'invoice' => []];
        foreach ($items as $it) {
            $byKind[$it['kind']][] = $it;
        }
        $out = [];
        $map = [
            'estimate' => ['amount', 'estimate_date', 'estimate_status'],
            'invoice' => ['invoice_amount', 'invoice_date', 'invoice_status'],
        ];
        foreach ($map as $kind => $keys) {
            list($sum, $date, $status) = $this->summarizePaymentItems($byKind[$kind]);
            $out[$keys[0]] = $sum === null ? '' : (string)$sum;
            $out[$keys[1]] = $date;
            $out[$keys[2]] = $status;
            if (!$isEnergy) {
                continue;
            }
            foreach (['application' => '申請費', 'design' => '設計費'] as $fee => $type) {
                $group = array_values(array_filter($byKind[$kind], function ($it) use ($type) {
                    return $it['item_type'] === $type;
                }));
                list($fSum, $fDate, $fStatus) = $this->summarizePaymentItems($group);
                $out[$kind . '_' . $fee . '_amount'] = $fSum === null ? '' : (string)$fSum;
                $out[$kind . '_' . $fee . '_date'] = $fDate;
                $out[$kind . '_' . $fee . '_status'] = $fStatus;
            }
        }
        return $out;
    }

    private function paymentItemsSummaryText(array $items) {
        $parts = [];
        foreach ($items as $it) {
            $parts[] = ($it['kind'] === 'estimate' ? '見積' : '請求')
                . ($it['item_type'] !== '' ? '[' . $it['item_type'] . ']' : '')
                . ' ' . ($it['item_date'] !== '' ? str_replace('-', '/', substr($it['item_date'], 0, 16)) : '—')
                . ' ' . ($it['amount'] === null ? '—' : '¥' . number_format(floatval($it['amount'])))
                . ' ' . $it['status'];
        }
        return implode("\n", $parts);
    }

    private function replacePaymentItems($projectId, array $items) {
        $this->ensurePaymentItemsTable();
        $table = $this->paymentItemsTable();
        $projectId = intval($projectId);
        $this->query(sprintf("DELETE FROM `%s` WHERE project_id = %d", $table, $projectId));
        $now = date('Y-m-d H:i:s');
        foreach ($items as $it) {
            $this->query(sprintf(
                "INSERT INTO `%s` (project_id, kind, item_date, item_type, amount, status, sort_order, created_at, updated_at)
                 VALUES (%d, '%s', %s, '%s', %s, '%s', %d, '%s', '%s')",
                $table,
                $projectId,
                $this->quote($it['kind']),
                $it['item_date'] !== '' ? "'" . $this->quote($it['item_date']) . "'" : 'NULL',
                $this->quote($it['item_type']),
                $it['amount'] === null ? 'NULL' : sprintf('%.2f', floatval($it['amount'])),
                $this->quote($it['status']),
                intval($it['sort_order']),
                $now,
                $now
            ));
        }
    }

    /** Count of 請求 lines of a 種別 that are 発行済. */
    private function countIssuedInvoiceItems(array $items, $type) {
        $n = 0;
        foreach ($items as $it) {
            if (($it['kind'] ?? '') === 'invoice' && ($it['item_type'] ?? '') === $type
                && $this->normalizePaymentItemStatus($it['status'] ?? '') === '発行済') {
                $n++;
            }
        }
        return $n;
    }

    /**
     * 注文書 fields posted with updateProjectStatus, and the rule that a 請求 line of 申請費 / 設計費
     * becomes 発行済 only while that 注文書 is checked. Only a change is refused (a new 発行済 line,
     * or unchecking while one is 発行済): projects issued before 注文書 existed still save.
     * 省エネ departments only: other projects have no 注文書, so the fields are ignored and
     * their 請求 lines are not restricted.
     *
     * @param array      $old         project before the save (getById)
     * @param array|null $postedItems parsed 決済明細, null when the lines were not posted
     * @return array ['ok' => true, 'values' => [field => datetime], 'null_fields' => [...]] | ['ok' => false, 'error' => '...']
     */
    private function checkPostedOrderForms(array $old, $postedItems) {
        $values = [];
        $nullFields = [];
        if (!$this->isEnergyDepartmentById($old['department_id'] ?? 0)) {
            return ['ok' => true, 'values' => $values, 'null_fields' => $nullFields];
        }
        $final = [];
        foreach (self::ORDER_FORM_FIELDS as $type => $field) {
            $final[$type] = trim((string)($old[$field] ?? ''));
            if (!array_key_exists($field, $_POST)) {
                continue;
            }
            $raw = trim(str_replace('/', '-', str_replace('T', ' ', (string)$_POST[$field])));
            if ($raw === '') {
                $nullFields[] = $field;
                $final[$type] = '';
                continue;
            }
            $ts = strtotime($raw);
            if ($ts === false || !preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $raw, $dm)
                || !checkdate((int)$dm[2], (int)$dm[3], (int)$dm[1])) {
                return ['ok' => false, 'error' => '注文書（' . $type . '）の日時が正しくありません。'];
            }
            $values[$field] = preg_match('/^\d{4}-\d{1,2}-\d{1,2}$/', $raw)
                ? date('Y-m-d', $ts) . ' 18:00:00'
                : date('Y-m-d H:i:s', $ts);
            $final[$type] = $values[$field];
        }

        $oldItems = null;
        foreach (self::ORDER_FORM_FIELDS as $type => $field) {
            if ($final[$type] !== '') {
                continue;
            }
            if ($oldItems === null) {
                $oldItems = $this->getPaymentItemsForProject($old);
            }
            $newIssued = $this->countIssuedInvoiceItems($postedItems !== null ? $postedItems : $oldItems, $type);
            if ($newIssued === 0) {
                continue;
            }
            if (trim((string)($old[$field] ?? '')) !== '') {
                return ['ok' => false, 'error' => '発行済の請求（' . $type . '）があるため、注文書（' . $type . '）のチェックを外せません。'];
            }
            if ($newIssued > $this->countIssuedInvoiceItems($oldItems, $type)) {
                return ['ok' => false, 'error' => '請求（' . $type . '）を発行済にするには、注文書（' . $type . '）にチェックしてください。'];
            }
        }
        return ['ok' => true, 'values' => $values, 'null_fields' => $nullFields];
    }

    // ------------------------------------------------------------------ 月次締め
    // A department closes a month in 月次売上統計: from then on the 発行済 請求 dated in that month
    // cannot be changed or deleted, and no other 請求 can be saved with a date in that month.
    // 見積 are not affected.

    /** department_id => closed months, for this request (reset when a month is closed / reopened) */
    private static $closedMonthsCache = [];

    private function revenueClosingsTable() {
        return DB_PREFIX . 'revenue_month_closings';
    }

    /** sql/add_revenue_month_closings.sql */
    private function ensureRevenueClosingsTable() {
        static $ensured = false;
        if ($ensured) {
            return;
        }
        $ensured = true;
        try {
            $this->query("CREATE TABLE IF NOT EXISTS `" . $this->revenueClosingsTable() . "` (
                `department_id` INT NOT NULL,
                `month` CHAR(7) NOT NULL COMMENT 'YYYY-MM',
                `closed_at` DATETIME NOT NULL,
                `closed_by` VARCHAR(100) NOT NULL DEFAULT '',
                PRIMARY KEY (`department_id`, `month`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='月次締め (請求)'");
        } catch (Exception $e) {
            error_log('ensureRevenueClosingsTable failed: ' . $e->getMessage());
        }
    }

    /** Closed months of a department, ['YYYY-MM', ...] newest first. */
    public function getClosedMonthsForDepartment($departmentId) {
        $departmentId = intval($departmentId);
        if ($departmentId <= 0) {
            return [];
        }
        if (isset(self::$closedMonthsCache[$departmentId])) {
            return self::$closedMonthsCache[$departmentId];
        }
        $this->ensureRevenueClosingsTable();
        $rows = $this->fetchAll(sprintf(
            "SELECT `month` FROM `%s` WHERE department_id = %d ORDER BY `month` DESC",
            $this->revenueClosingsTable(),
            $departmentId
        ));
        self::$closedMonthsCache[$departmentId] = array_values(array_map(function ($r) { return (string)$r['month']; }, is_array($rows) ? $rows : []));
        return self::$closedMonthsCache[$departmentId];
    }

    private function getRevenueMonthClosing($departmentId, $month) {
        $this->ensureRevenueClosingsTable();
        $row = $this->fetchOne(sprintf(
            "SELECT c.month, c.closed_at, c.closed_by, u.realname AS closed_by_name
             FROM `%s` c LEFT JOIN %suser u ON u.userid = c.closed_by
             WHERE c.department_id = %d AND c.month = '%s'",
            $this->revenueClosingsTable(),
            DB_PREFIX,
            intval($departmentId),
            $this->escape($month)
        ));
        return $row ?: null;
    }

    private function monthLabelJa($month) {
        return preg_match('/^(\d{4})-(\d{2})$/', (string)$month, $m) ? $m[1] . '年' . intval($m[2]) . '月' : (string)$month;
    }

    /** What makes a line the same line for the 締め check (the id is not kept across saves). */
    private function closedLineSignature(array $item) {
        $amount = $item['amount'] ?? null;
        return implode('|', [
            (string)($item['kind'] ?? ''),
            substr((string)($item['item_date'] ?? ''), 0, 16),
            trim((string)($item['item_type'] ?? '')),
            ($amount === null || $amount === '') ? '' : number_format((float)$amount, 2, '.', ''),
            $this->normalizePaymentItemStatus($item['status'] ?? ''),
        ]);
    }

    /**
     * 月次締め applies to 請求 only (見積 stay editable):
     * - a 発行済 請求 dated in a closed month must come back unchanged (not edited, deleted or moved);
     * - any other 請求 dated in a closed month is refused, so its date has to be moved out of that
     *   month (this also refuses adding a 請求 to the month or making one 発行済 there).
     *
     * @param array $old      project before the save
     * @param array $oldItems its lines (stored, or built from the legacy columns)
     * @param array $newItems the lines after the save
     * @return array ['ok' => true] | ['ok' => false, 'error' => '...']
     */
    private function checkClosedMonthLines(array $old, array $oldItems, array $newItems) {
        $closed = $this->getClosedMonthsForDepartment($old['department_id'] ?? 0);
        if (empty($closed)) {
            return ['ok' => true];
        }
        $closedSet = array_flip($closed);
        $closedInvoices = function (array $items) use ($closedSet) {
            $out = [];
            foreach ($items as $it) {
                if (($it['kind'] ?? '') !== 'invoice') {
                    continue;
                }
                $month = substr((string)($it['item_date'] ?? ''), 0, 7);
                if ($month !== '' && isset($closedSet[$month])) {
                    $out[] = [
                        'month' => $month,
                        'issued' => $this->normalizePaymentItemStatus($it['status'] ?? '') === '発行済',
                        'sig' => $this->closedLineSignature($it),
                    ];
                }
            }
            return $out;
        };
        $locked = array_values(array_filter($closedInvoices($oldItems), function ($l) { return $l['issued']; }));
        $remaining = array_count_values(array_column($locked, 'sig'));
        $unmatched = [];
        foreach ($closedInvoices($newItems) as $line) {
            if ($line['issued'] && !empty($remaining[$line['sig']])) {
                $remaining[$line['sig']]--;
                continue;
            }
            $unmatched[] = $line;
        }
        foreach ($locked as $line) {
            if (!empty($remaining[$line['sig']])) {
                return ['ok' => false, 'error' => $this->monthLabelJa($line['month']) . 'は締め済みのため、この月の発行済の請求は変更・削除できません。'];
            }
        }
        foreach ($unmatched as $line) {
            if ($line['issued']) {
                return ['ok' => false, 'error' => $this->monthLabelJa($line['month']) . 'は締め済みのため、この月の日付で請求を発行済にできません。請求日を変更してください。'];
            }
            return ['ok' => false, 'error' => $this->monthLabelJa($line['month']) . 'は締め済みのため、この月の日付の請求は保存できません。請求日を変更してください。'];
        }
        return ['ok' => true];
    }

    /**
     * Lines after a save that posts the legacy 見積/請求 columns instead of `payment_items`
     * (older forms, updateAmount). Projects with stored lines keep them (the legacy columns are
     * only derived from them), so only projects without stored lines change.
     */
    private function linesAfterLegacyPost(array $old, array $oldItems, array $posted) {
        if (!empty($this->fetchPaymentItemRows($old['id']))) {
            return $oldItems;
        }
        $merged = $old;
        foreach ($posted as $key => $value) {
            if (preg_match('/^(amount|estimate_|invoice_)/', (string)$key)) {
                $merged[$key] = $value;
            }
        }
        return $this->buildPaymentItemsFromLegacy($merged, $this->isEnergyDepartmentById($old['department_id'] ?? 0));
    }

    private function closingRequestParams() {
        $departmentId = isset($_POST['department_id']) ? intval($_POST['department_id']) : 0;
        $month = isset($_POST['month']) ? trim((string)$_POST['month']) : '';
        if ($departmentId <= 0 || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            return null;
        }
        return [$departmentId, $month];
    }

    /** 月次売上統計: close a department's month (administrator only). */
    function closeRevenueMonth($params = null) {
        if (($_SESSION['authority'] ?? '') !== 'administrator') {
            return $this->forbiddenResponse();
        }
        $p = $this->closingRequestParams();
        if (!$p) {
            return ['status' => 'error', 'error' => 'Invalid department or month'];
        }
        list($departmentId, $month) = $p;
        $this->ensureRevenueClosingsTable();
        self::$closedMonthsCache = [];
        $this->query(sprintf(
            "INSERT IGNORE INTO `%s` (department_id, `month`, closed_at, closed_by) VALUES (%d, '%s', '%s', '%s')",
            $this->revenueClosingsTable(),
            $departmentId,
            $this->escape($month),
            date('Y-m-d H:i:s'),
            $this->escape((string)($_SESSION['userid'] ?? ''))
        ));
        return ['status' => 'success', 'closing' => $this->getRevenueMonthClosing($departmentId, $month)];
    }

    /** 月次売上統計: reopen a closed month (administrator only). */
    function reopenRevenueMonth($params = null) {
        if (($_SESSION['authority'] ?? '') !== 'administrator') {
            return $this->forbiddenResponse();
        }
        $p = $this->closingRequestParams();
        if (!$p) {
            return ['status' => 'error', 'error' => 'Invalid department or month'];
        }
        list($departmentId, $month) = $p;
        $this->ensureRevenueClosingsTable();
        self::$closedMonthsCache = [];
        $this->query(sprintf(
            "DELETE FROM `%s` WHERE department_id = %d AND `month` = '%s'",
            $this->revenueClosingsTable(),
            $departmentId,
            $this->escape($month)
        ));
        return ['status' => 'success', 'closing' => null];
    }

    function updateProjectStatus($params = null) {
        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
        if (!$id) return ['status' => 'error', 'error' => 'No project id'];

        if (!$this->canUserEditBusinessDocuments($id)) {
            return ['status' => 'error', 'error' => 'Forbidden', 'http_status' => 403];
        }
        
        // Lấy dữ liệu cũ để so sánh và ghi log
        $old = $this->getById($id);
        if (!$old) {
            return ['status' => 'error', 'error' => 'Project not found'];
        }

        $versionCheck = $this->assertPaymentVersionMatches($old);
        if (!$versionCheck['ok']) {
            return $versionCheck['response'];
        }
        $expectedPaymentVersion = $versionCheck['expected_version'];

        // 決済明細: the lines are the source; the legacy 見積/請求 columns are derived from
        // them and override whatever single values the client posted for those columns.
        $postedPaymentItems = null;
        if (array_key_exists('payment_items', $_POST)) {
            $parsedItems = $this->parsePostedPaymentItems($_POST['payment_items']);
            if (!$parsedItems['ok']) {
                return ['status' => 'error', 'error' => $parsedItems['error'], 'message' => $parsedItems['error']];
            }
            $postedPaymentItems = $parsedItems['items'];
            $isEnergyProject = $this->isEnergyDepartmentById($old['department_id'] ?? 0);
            foreach ($this->derivePaymentLegacyFields($postedPaymentItems, $isEnergyProject) as $key => $value) {
                $_POST[$key] = $value;
            }
        }

        // 注文書: '' = unchecked (NULL), otherwise when it was checked
        $orderFormCheck = $this->checkPostedOrderForms($old, $postedPaymentItems);
        if (!$orderFormCheck['ok']) {
            return ['status' => 'error', 'error' => $orderFormCheck['error'], 'message' => $orderFormCheck['error']];
        }

        // 月次締め: lines dated in a closed month stay as they are
        $oldPaymentItems = $this->getPaymentItemsForProject($old);
        $closedCheck = $this->checkClosedMonthLines(
            $old,
            $oldPaymentItems,
            $postedPaymentItems !== null ? $postedPaymentItems : $this->linesAfterLegacyPost($old, $oldPaymentItems, $_POST)
        );
        if (!$closedCheck['ok']) {
            return ['status' => 'error', 'error' => $closedCheck['error'], 'message' => $closedCheck['error']];
        }

        $data = array(
            'updated_at' => date('Y-m-d H:i:s'),
            'updated_by' => $_SESSION['userid']
        );
        foreach ($orderFormCheck['values'] as $field => $value) {
            $data[$field] = $value;
        }

        // Add fields if they exist in POST
        $nullAmountFields = [];
        if (array_key_exists('amount', $_POST)) {
            $rawAmount = is_string($_POST['amount']) ? trim($_POST['amount']) : $_POST['amount'];
            if ($rawAmount === '' || $rawAmount === null) {
                $nullAmountFields[] = 'amount';
            } else {
                $data['amount'] = floatval($rawAmount);
            }
        }
        if (isset($_POST['estimate_status'])) {
            $data['estimate_status'] = $_POST['estimate_status'];
        }
        if (isset($_POST['estimate_number'])) {
            $data['estimate_number'] = $_POST['estimate_number'];
        }
        if (isset($_POST['invoice_status'])) {
            $data['invoice_status'] = $_POST['invoice_status'];
        }
        if (array_key_exists('invoice_amount', $_POST)) {
            $rawInvoiceAmount = is_string($_POST['invoice_amount']) ? trim($_POST['invoice_amount']) : $_POST['invoice_amount'];
            if ($rawInvoiceAmount === '' || $rawInvoiceAmount === null) {
                $nullAmountFields[] = 'invoice_amount';
            } else {
                $data['invoice_amount'] = floatval($rawInvoiceAmount);
            }
        }
        if (isset($_POST['invoice_number'])) {
            $data['invoice_number'] = $_POST['invoice_number'];
        }
        $energyAmountFields = [
            'estimate_application_amount',
            'estimate_design_amount',
            'invoice_application_amount',
            'invoice_design_amount',
        ];
        foreach ($energyAmountFields as $amountField) {
            if (!array_key_exists($amountField, $_POST)) {
                continue;
            }
            $raw = is_string($_POST[$amountField]) ? trim($_POST[$amountField]) : $_POST[$amountField];
            if ($raw === '' || $raw === null) {
                $nullAmountFields[] = $amountField;
            } else {
                $data[$amountField] = floatval($raw);
            }
        }
        $energyStatusFields = [
            'estimate_application_status',
            'estimate_design_status',
            'invoice_application_status',
            'invoice_design_status',
        ];
        foreach ($energyStatusFields as $statusField) {
            if (isset($_POST[$statusField])) {
                $data[$statusField] = $_POST[$statusField];
            }
        }
        // 無償: force related amounts to 0
        $estimateStatus = isset($data['estimate_status'])
            ? $data['estimate_status']
            : (isset($old['estimate_status']) ? $old['estimate_status'] : '');
        $invoiceStatus = isset($data['invoice_status'])
            ? $data['invoice_status']
            : (isset($old['invoice_status']) ? $old['invoice_status'] : '');
        if ($estimateStatus === '無償') {
            $data['amount'] = 0;
            $nullAmountFields = array_values(array_filter($nullAmountFields, function ($field) {
                return $field !== 'amount';
            }));
        }
        if ($invoiceStatus === '無償') {
            $data['invoice_amount'] = 0;
            $nullAmountFields = array_values(array_filter($nullAmountFields, function ($field) {
                return $field !== 'invoice_amount';
            }));
        }
        $energyFeeZeroPairs = [
            'estimate_application_status' => 'estimate_application_amount',
            'estimate_design_status' => 'estimate_design_amount',
            'invoice_application_status' => 'invoice_application_amount',
            'invoice_design_status' => 'invoice_design_amount',
        ];
        foreach ($energyFeeZeroPairs as $statusKey => $amountKey) {
            $st = isset($data[$statusKey])
                ? $data[$statusKey]
                : (isset($old[$statusKey]) ? $old[$statusKey] : '');
            // 無償 / 対象外 (省エネ): force amount to 0
            if ($st === '無償' || $st === '対象外') {
                $data[$amountKey] = 0;
                $nullAmountFields = array_values(array_filter($nullAmountFields, function ($field) use ($amountKey) {
                    return $field !== $amountKey;
                }));
            }
        }
        if (isset($_POST['payment_status'])) {
            $data['payment_status'] = $_POST['payment_status'];
        }
        if (array_key_exists('payment_amount', $_POST)) {
            $data['payment_amount'] = $_POST['payment_amount'] !== '' ? floatval($_POST['payment_amount']) : 0;
        }
        if (isset($_POST['receipt_number'])) {
            $data['receipt_number'] = $_POST['receipt_number'];
        }
        if (isset($_POST['payment_note'])) {
            $data['payment_note'] = $_POST['payment_note'];
        }

        $nullDatetimeFields = $orderFormCheck['null_fields'];
        $businessDatetimeFields = [
            'estimate_date' => '18:00',
            'invoice_date' => '18:00',
            'payment_date' => '18:00',
            'estimate_application_date' => '18:00',
            'estimate_design_date' => '18:00',
            'invoice_application_date' => '18:00',
            'invoice_design_date' => '18:00',
        ];
        foreach ($businessDatetimeFields as $field => $defaultTime) {
            if (!array_key_exists($field, $_POST)) {
                continue;
            }
            $val = trim((string)$_POST[$field]);
            if ($val === '') {
                $nullDatetimeFields[] = $field;
                continue;
            }
            $parsed = $this->normalize_datetime_with_default($val, $defaultTime);
            if ($parsed !== null) {
                $data[$field] = $parsed;
            } else {
                $nullDatetimeFields[] = $field;
            }
        }
        
        $this->decodePostedPlainText($data);
        $versionedUpdate = $this->performVersionedPaymentUpdate($id, $data, $expectedPaymentVersion);
        if (!$versionedUpdate['ok']) {
            return $versionedUpdate['response'];
        }
        $result = true;
        $newPaymentVersion = $versionedUpdate['payment_version'];

        if ($result && (!empty($nullDatetimeFields) || !empty($nullAmountFields))) {
            $setParts = [];
            foreach ($nullDatetimeFields as $field) {
                $setParts[] = sprintf("`%s` = NULL", $this->escape($field));
            }
            foreach ($nullAmountFields as $field) {
                $setParts[] = sprintf("`%s` = NULL", $this->escape($field));
            }
            $query = sprintf("UPDATE %s SET %s WHERE id = %d", $this->table, implode(', ', $setParts), $id);
            $this->query($query);
        }
        
        if ($result) {
            $response = ['status' => 'success', 'payment_version' => $newPaymentVersion];
            if ($postedPaymentItems !== null) {
                $oldItemsText = $this->paymentItemsSummaryText($this->getPaymentItemsForProject($old));
                $this->replacePaymentItems($id, $postedPaymentItems);
                $newItemsText = $this->paymentItemsSummaryText($postedPaymentItems);
                if ($oldItemsText !== $newItemsText) {
                    $this->logProjectAction($id, 'payment_items_updated', '決済明細を変更', $oldItemsText, $newItemsText);
                }
                $saved = $this->getById($id);
                if ($saved) {
                    $response['payment_items'] = $saved['payment_items'];
                    $response['derived'] = [];
                    foreach (array_keys($this->derivePaymentLegacyFields([], true)) as $key) {
                        $response['derived'][$key] = $saved[$key] ?? null;
                    }
                }
            }
            // 見積 total changed (e.g. a 決済明細 line edited): re-split the drawing prices of a
            // child project, as update() does — the task / drawing pages price from p.amount.
            if (array_key_exists('amount', $data) || in_array('amount', $nullAmountFields, true)) {
                $isChild = !empty($old['parent_project_id']) && (int)$old['parent_project_id'] > 0;
                $oldAmount = isset($old['amount']) ? floatval($old['amount']) : 0;
                $newAmount = array_key_exists('amount', $data) ? floatval($data['amount']) : 0;
                if ($isChild && abs($oldAmount - $newAmount) > 0.0001) {
                    require_once __DIR__ . '/drawing.php';
                    $drawingModel = new Drawing();
                    $drawingModel->autoCalculateAllDrawingPricesForProject($id);
                }
            }
            $this->logBusinessDocumentChanges($id, $old, $data, array_merge($nullDatetimeFields, $nullAmountFields));

            return $response;
        } else {
            return ['status' => 'error', 'error' => 'Update failed'];
        }
    }

    private function logBusinessDocumentChanges($project_id, array $old, array $data, array $nullDatetimeFields = []) {
        $new = array_merge($old, $data);
        foreach ($nullDatetimeFields as $field) {
            $new[$field] = null;
        }

        $fields = [
            'amount' => ['action' => 'amount_updated', 'note' => '見積金額を変更', 'numeric' => true],
            'estimate_status' => ['action' => 'estimate_status_updated', 'note' => '見積状況を変更'],
            'estimate_date' => ['action' => 'estimate_date_updated', 'note' => '見積日を変更'],
            'estimate_number' => ['action' => 'estimate_number_updated', 'note' => '見積番号を変更'],
            'estimate_application_amount' => ['action' => 'estimate_application_amount_updated', 'note' => '見積申請費を変更', 'numeric' => true],
            'estimate_application_date' => ['action' => 'estimate_application_date_updated', 'note' => '見積申請費日を変更'],
            'estimate_application_status' => ['action' => 'estimate_application_status_updated', 'note' => '見積申請費状況を変更'],
            'estimate_design_amount' => ['action' => 'estimate_design_amount_updated', 'note' => '見積設計費を変更', 'numeric' => true],
            'estimate_design_date' => ['action' => 'estimate_design_date_updated', 'note' => '見積設計費日を変更'],
            'estimate_design_status' => ['action' => 'estimate_design_status_updated', 'note' => '見積設計費状況を変更'],
            'invoice_status' => ['action' => 'invoice_status_updated', 'note' => '請求状況を変更'],
            'invoice_date' => ['action' => 'invoice_date_updated', 'note' => '請求日を変更'],
            'invoice_amount' => ['action' => 'invoice_amount_updated', 'note' => '請求金額を変更', 'numeric' => true],
            'invoice_number' => ['action' => 'invoice_number_updated', 'note' => '請求番号を変更'],
            'invoice_application_amount' => ['action' => 'invoice_application_amount_updated', 'note' => '請求申請費を変更', 'numeric' => true],
            'invoice_application_date' => ['action' => 'invoice_application_date_updated', 'note' => '請求申請費日を変更'],
            'invoice_application_status' => ['action' => 'invoice_application_status_updated', 'note' => '請求申請費状況を変更'],
            'invoice_design_amount' => ['action' => 'invoice_design_amount_updated', 'note' => '請求設計費を変更', 'numeric' => true],
            'invoice_design_date' => ['action' => 'invoice_design_date_updated', 'note' => '請求設計費日を変更'],
            'invoice_design_status' => ['action' => 'invoice_design_status_updated', 'note' => '請求設計費状況を変更'],
            'payment_status' => ['action' => 'payment_status_updated', 'note' => '入金状況を変更'],
            'payment_date' => ['action' => 'payment_date_updated', 'note' => '入金日を変更'],
            'payment_amount' => ['action' => 'payment_amount_updated', 'note' => '入金額を変更', 'numeric' => true],
            'receipt_number' => ['action' => 'receipt_number_updated', 'note' => '領収書番号を変更'],
            'payment_note' => ['action' => 'payment_note_updated', 'note' => '決済備考を変更'],
            'order_form_application_at' => ['action' => 'order_form_application_date_updated', 'note' => '注文書（申請費）を変更'],
            'order_form_design_at' => ['action' => 'order_form_design_date_updated', 'note' => '注文書（設計費）を変更'],
        ];

        $datetimeFields = [
            'estimate_date', 'invoice_date', 'payment_date',
            'estimate_application_date', 'estimate_design_date',
            'invoice_application_date', 'invoice_design_date',
            'order_form_application_at', 'order_form_design_at',
        ];

        foreach ($fields as $field => $meta) {
            if (!array_key_exists($field, $data) && !in_array($field, $nullDatetimeFields, true)) {
                continue;
            }
            $oldVal = $old[$field] ?? null;
            $newVal = $new[$field] ?? null;
            if (!empty($meta['numeric'])) {
                if ((float)$oldVal === (float)$newVal) {
                    continue;
                }
            } elseif (in_array($field, $datetimeFields, true)) {
                if ($this->normalizeDatetimeForCompare($oldVal) === $this->normalizeDatetimeForCompare($newVal)) {
                    continue;
                }
            } elseif (trim((string)$oldVal) === trim((string)$newVal)) {
                continue;
            }
            $this->logProjectAction(
                $project_id,
                $meta['action'],
                $meta['note'],
                $oldVal !== null && $oldVal !== '' ? (string)$oldVal : '',
                $newVal !== null && $newVal !== '' ? (string)$newVal : ''
            );
        }
    }

    function updateTeams($params = null) {
        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
        $teams = isset($_POST['teams']) ? $_POST['teams'] : '';
        if (!$id) return ['success' => false, 'error' => 'No project id'];
        if (!$this->canUserQuickEditProject($id)) {
            return $this->forbiddenResponse();
        }
        $data = array(
            'teams' => $teams,
            'updated_at' => date('Y-m-d H:i:s')
        );
        $result = $this->query_update_versioned($data, ['id' => $id]);
        if ($result) {
            return ['success' => true, 'version' => $this->fetchRowVersion($id)];
        } else {
            return ['success' => false, 'error' => 'Update failed'];
        }
    }
  

    // Note methods
    /** メモ公開範囲 (全員 / 案件メンバー / 自分のみ) for the session user — see ProjectNote::visibilitySql */
    private function noteVisibilitySql($alias) {
        require_once dirname(__FILE__) . '/projectnote.php';
        static $schemaReady = false;
        if (!$schemaReady) {
            // lazy migrate: visibility / bg_color columns must exist before filtering on them
            $schemaReady = true;
            $noteSchema = new ProjectNote();
            unset($noteSchema);
        }
        $userid = isset($_SESSION['userid']) ? (string)$_SESSION['userid'] : '';
        $authId = isset($_SESSION['id']) ? intval($_SESSION['id']) : 0;
        return ProjectNote::visibilitySql($alias, $this->quote($userid), $authId);
    }

    function addNote($params = null) {
        require_once('projectnote.php');
        $noteModel = new ProjectNote();
        return $noteModel->create($params);
    }

    function updateNote($params = null) {
        require_once('projectnote.php');
        $noteModel = new ProjectNote();
        return $noteModel->update($params);
    }

    function deleteNote($params = null) {
        require_once('projectnote.php');
        $noteModel = new ProjectNote();
        return $noteModel->delete($params);
    }

    function getNotes($params = null) {
        require_once('projectnote.php');
        $noteModel = new ProjectNote();
        return $noteModel->list($params);
    }

    function toggleNoteImportant($params = null) {
        require_once('projectnote.php');
        $noteModel = new ProjectNote();
        return $noteModel->toggleImportant($params);
    }

    function reorderNotes($params = null) {
        require_once('projectnote.php');
        $noteModel = new ProjectNote();
        return $noteModel->reorder($params);
    }

    /** メモ 編集ロック: take / renew the lock while the note is open in the editor. POST id */
    function lockNote($params = null) {
        require_once('projectnote.php');
        $noteModel = new ProjectNote();
        return $noteModel->lock($params);
    }

    /** メモ 編集ロック: release the own lock. POST id */
    function unlockNote($params = null) {
        require_once('projectnote.php');
        $noteModel = new ProjectNote();
        return $noteModel->unlock($params);
    }

    /** メモ 編集ロック: which of POST note_ids someone else is editing now → editing { id: name } */
    function editingNotes($params = null) {
        require_once('projectnote.php');
        $noteModel = new ProjectNote();
        return $noteModel->editingNotes($params);
    }

    /** メモボード (案件詳細): move a note on the own grid. POST project_id, note_id, col, row */
    function moveNoteOnBoard($params = null) {
        require_once('projectnote.php');
        $noteModel = new ProjectNote();
        return $noteModel->moveOnBoard($params);
    }

    /** メモボード (案件詳細): own order of the ピン（全員） notes. POST project_id, note_ids (JSON) */
    function reorderPinnedNotes($params = null) {
        require_once('projectnote.php');
        $noteModel = new ProjectNote();
        return $noteModel->reorderPinned($params);
    }

    /** メモ: ピン（自分） — own pin band only (all users' view of the note is unchanged). POST id */
    function toggleNotePinSelf($params = null) {
        require_once('projectnote.php');
        $noteModel = new ProjectNote();
        return $noteModel->togglePinSelf($params);
    }

  
    function sendProjectNotification($params = null) {
        try {
            $notiService = $this->newNotificationService();
            
            // Validate required parameters
            if (!isset($params['event']) || !isset($params['title']) || !isset($params['message'])) {
                return false;
            }
            
            // Default values
            $defaultParams = [
                'project_id' => 0,
                'task_id' => 0,
                'user_ids' => [],
                'group_ids' => [],
                'department_ids' => [],
                'exclude_user_ids' => [],
                'data' => [],
                'url' => '',
                'priority' => 'normal', // low, normal, high, urgent
                'type' => 'project', // project, task, comment, mention, etc.
                // false = send only to user_ids / groups / departments (e.g. "you were added" goes to that person only)
                'include_project_members' => true
            ];
            
            $params = array_merge($defaultParams, $params);
            
            // Get target users based on different criteria
            $targetUserIds = [];
            
            // 1. Direct user IDs
            if (!empty($params['user_ids'])) {
                $targetUserIds = array_merge($targetUserIds, $params['user_ids']);
            }
            
            // 2. Users from groups
            if (!empty($params['group_ids'])) {
                $groupUserIds = $this->getUsersByGroups($params['group_ids']);
                $targetUserIds = array_merge($targetUserIds, $groupUserIds);
            }
            
            // 3. Users from departments
            if (!empty($params['department_ids'])) {
                $deptUserIds = $this->getUsersByDepartments($params['department_ids']);
                $targetUserIds = array_merge($targetUserIds, $deptUserIds);
            }
            
            // 4. Project members (if project_id is provided)
            if ($params['project_id'] > 0 && $params['include_project_members']) {
                $projectMembers = $this->getProjectMemberIds($params['project_id']);
                $targetUserIds = array_merge($targetUserIds, $projectMembers);
            }
            
            // Remove duplicates and excluded users
            $targetUserIds = array_unique($targetUserIds);
            $targetUserIds = array_diff($targetUserIds, $params['exclude_user_ids']);
            
            // Remove current user if not explicitly included
            $targetUserIds = array_diff($targetUserIds, [$_SESSION['userid']]);
            
            if (empty($targetUserIds)) {
                error_log('No target users found for notification');
                return false;
            }
            
            // Prepare notification payload
            $payload = [
                'event' => $params['event'],
                'title' => $params['title'],
                'message' => $params['message'],
                'data' => array_merge($params['data'], [
                    'project_id' => $params['project_id'],
                    'task_id' => $params['task_id'],
                    'type' => $params['type'],
                    'priority' => $params['priority'],
                    'sender_id' => $_SESSION['userid'],
                    'sender_name' => $_SESSION['realname'] ?? 'Unknown',
                    'timestamp' => date('Y-m-d H:i:s')
                ]),
                'url' => $params['url'],
                'project_id' => $params['project_id'] > 0 ? intval($params['project_id']) : null,
                'task_id' => $params['task_id'] > 0 ? intval($params['task_id']) : null,
                'user_ids' => array_values($targetUserIds)
            ];

            // Send notification
            $result = $notiService->create($payload);
            
            if ($result) {
                return true;
            } else {
                return false;
            }
            
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * Lấy danh sách user IDs theo nhóm
     */
    private function getUsersByGroups($groupIds) {
        if (empty($groupIds)) return [];
        
        $groupIds = array_map('intval', $groupIds);
        $placeholders = str_repeat('%d,', count($groupIds) - 1) . '%d';
        
        $query = sprintf("SELECT DISTINCT userid FROM " . DB_PREFIX . "user WHERE user_group IN ($placeholders)", ...$groupIds);
        $users = $this->fetchAll($query);
        
        return array_column($users, 'userid');
    }
    
    /**
     * Lấy danh sách user IDs theo phòng ban
     */
    private function getUsersByDepartments($departmentIds) {
        if (empty($departmentIds)) return [];
        
        $departmentIds = array_map('intval', $departmentIds);
        $placeholders = str_repeat('%d,', count($departmentIds) - 1) . '%d';
        
        $query = sprintf("SELECT DISTINCT userid FROM " . DB_PREFIX . "user_department WHERE department_id IN ($placeholders)", ...$departmentIds);
        $users = $this->fetchAll($query);
        
        return array_column($users, 'userid');
    }
    
    /**
     * Lấy danh sách userid (string) của thành viên dự án (member + manager).
     */
    private function getProjectMemberIds($projectId) {
        $query = sprintf(
            "SELECT DISTINCT userid FROM " . DB_PREFIX . "project_members WHERE project_id = %d AND userid IS NOT NULL AND userid != ''",
            intval($projectId)
        );
        $members = $this->fetchAll($query);
        return array_values(array_filter(array_column($members ?: [], 'userid')));
    }

    /** Parse projects.teams CSV into unique positive team ids. */
    private function parseProjectTeamIds($teamsCsv) {
        if ($teamsCsv === null || $teamsCsv === '') {
            return [];
        }
        return array_values(array_unique(array_filter(array_map('intval', explode(',', (string)$teamsCsv)))));
    }

    /**
     * Supervisors (管理担当) of the given teams as userid strings.
     * @param int[] $teamIds
     * @return string[]
     */
    private function getTeamSupervisorUserids(array $teamIds) {
        $teamIds = array_values(array_unique(array_filter(array_map('intval', $teamIds))));
        if (empty($teamIds)) {
            return [];
        }
        $table = DB_PREFIX . 'team_supervisors';
        $exists = $this->fetchOne(
            "SELECT COUNT(*) AS cnt FROM INFORMATION_SCHEMA.TABLES "
            . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $this->quote($table) . "'"
        );
        if (empty($exists['cnt'])) {
            return [];
        }
        $rows = $this->fetchAll(sprintf(
            "SELECT DISTINCT u.userid
             FROM {$table} ts
             INNER JOIN %suser u ON u.id = ts.user_id
             WHERE ts.team_id IN (%s)
               AND (u.is_suspend = 0 OR u.is_suspend IS NULL OR u.is_suspend = '')
               AND u.userid IS NOT NULL AND u.userid != ''",
            DB_PREFIX,
            implode(',', $teamIds)
        ));
        return array_values(array_filter(array_column($rows ?: [], 'userid')));
    }

    /**
     * Recipients for project interaction notifications (create / status / 納品済み / …).
     * - Project members (member + manager)
     * - Supervisors (管理担当) of assigned teams (projects.teams), when the project has teams
     * Department managers (project_manager = 1) are no longer added: they received every change of
     * every project without a team, which flooded their bell.
     *
     * @param int $projectId
     * @param string[] $extraUserids Optional extra recipients (e.g. just-added members at create)
     * @return string[] userid list
     */
    private function getProjectInteractionNotifyUserids($projectId, $extraUserids = []) {
        $projectId = intval($projectId);
        $userids = [];
        if (is_array($extraUserids)) {
            foreach ($extraUserids as $uid) {
                $uid = trim((string)$uid);
                if ($uid !== '') {
                    $userids[] = $uid;
                }
            }
        }

        $project = $projectId > 0 ? $this->getById($projectId) : null;
        if ($project) {
            $userids = array_merge($userids, $this->getProjectMemberIds($projectId));

            $teamIds = $this->parseProjectTeamIds(isset($project['teams']) ? $project['teams'] : '');
            if (!empty($teamIds)) {
                $userids = array_merge($userids, $this->getTeamSupervisorUserids($teamIds));
            }
        }

        return array_values(array_unique(array_filter($userids)));
    }
    
    /**
     * Hàm tiện ích để gửi thông báo khi tạo dự án mới
     */
    function notifyProjectCreated($projectId, $projectName, $userIds = null) {
        // Members/managers + 管理担当 of the assigned teams
        $allUserIds = $this->getProjectInteractionNotifyUserids($projectId, $userIds ?: []);

        $projectName = strlen($projectName) > 15 ? substr($projectName, 0, 15) . '...' : $projectName;
        
        // Title / message đa ngôn ngữ
        $titleJa = '#'.$projectId.': 新しい案件が作成されました';
        $messageJa = sprintf('%sが案件「%s」を作成しました', $this->getNotificationActorNameJa(), $projectName);
        $titleVi = '#'.$projectId.': Dự án mới đã được tạo';
        $messageVi = sprintf('%s đã tạo dự án「%s」', $this->getNotificationActorNameVi(), $projectName);
        
        $params = [
            'event' => 'project_created',
            // Tiêu đề/mô tả mặc định (JA) để backend và client cũ sử dụng
            'title' => $titleJa,
            'message' => $messageJa,
            'project_id' => $projectId,
            'user_ids' => $allUserIds,
            'data' => [
                'project_name' => $projectName,
                'action' => 'created',
                'avatar' => $this->getUserImage(),
                'url' => "/project/detail.php?id=$projectId",
                // Đa ngôn ngữ cho frontend (notification.js chọn theo i18n)
                'title_ja' => $titleJa,
                'message_ja' => $messageJa,
                'title_vi' => $titleVi,
                'message_vi' => $messageVi,
                'is_important' => 1,
            ],
            'type' => 'project'
        ];
        
        return $this->sendProjectNotification($params);
    }
    
    /**
     * Important project fields that trigger update notifications.
     * @return string[]
     */
    private function getImportantProjectNotifyFields() {
        return ['amount', 'name', 'start_date', 'end_date', 'caily_nouki', 'guis_nouki', 'tantou'];
    }

    /**
     * @return array<string,array{ja:string,vi:string}>
     */
    private function getImportantProjectFieldLabels() {
        return [
            'amount' => ['ja' => '総額', 'vi' => 'Tổng tiền'],
            'name' => ['ja' => '案件名', 'vi' => 'Tên dự án'],
            'start_date' => ['ja' => '開始日', 'vi' => 'Ngày bắt đầu'],
            'end_date' => ['ja' => '終了日', 'vi' => 'Ngày kết thúc'],
            'caily_nouki' => ['ja' => 'CAILY納期', 'vi' => 'Kỳ hạn CAILY'],
            'guis_nouki' => ['ja' => 'GUIS納期', 'vi' => 'Kỳ hạn GUIS'],
            'tantou' => ['ja' => '担当', 'vi' => 'Phụ trách'],
        ];
    }

    private function normalizeTeamsCsvForCompare($teamsCsv) {
        $ids = $this->parseProjectTeamIds($teamsCsv);
        sort($ids);
        return implode(',', $ids);
    }

    private function didProjectTeamsChange(array $old, array $data) {
        if (!array_key_exists('teams', $data)) {
            return false;
        }
        $oldNorm = $this->normalizeTeamsCsvForCompare(isset($old['teams']) ? $old['teams'] : '');
        $newNorm = $this->normalizeTeamsCsvForCompare($data['teams']);
        return $oldNorm !== $newNorm;
    }

    /**
     * Detect changes on important fields (posted values + cleared datetime fields).
     * @param string[] $nullDatetimeFields
     * @return array<int,array{field:string,label_ja:string,label_vi:string}>
     */
    private function collectImportantProjectFieldChanges(array $old, array $data, array $nullDatetimeFields = []) {
        $labels = $this->getImportantProjectFieldLabels();
        $datetimeFields = ['start_date', 'end_date', 'caily_nouki', 'guis_nouki'];
        $changed = [];

        foreach ($this->getImportantProjectNotifyFields() as $field) {
            $fieldChanged = false;
            if (in_array($field, $nullDatetimeFields, true)) {
                $oldCmp = $this->normalizeDatetimeForCompare(isset($old[$field]) ? $old[$field] : '');
                $fieldChanged = ($oldCmp !== '');
            } elseif (!array_key_exists($field, $data)) {
                continue;
            } elseif ($field === 'amount') {
                $fieldChanged = floatval($data[$field]) != floatval(isset($old[$field]) ? $old[$field] : 0);
            } elseif (in_array($field, $datetimeFields, true)) {
                $oldCmp = $this->normalizeDatetimeForCompare(isset($old[$field]) ? $old[$field] : '');
                $newCmp = $this->normalizeDatetimeForCompare($data[$field]);
                $fieldChanged = ($oldCmp !== $newCmp);
            } else {
                $oldVal = isset($old[$field]) ? trim((string)$old[$field]) : '';
                $newVal = trim((string)$data[$field]);
                $fieldChanged = ($oldVal !== $newVal);
            }

            if ($fieldChanged && isset($labels[$field])) {
                $changed[] = [
                    'field' => $field,
                    'label_ja' => $labels[$field]['ja'],
                    'label_vi' => $labels[$field]['vi'],
                ];
            }
        }

        return $changed;
    }

    /**
     * Notify when important project fields are updated.
     * @param array $changes list from collectImportantProjectFieldChanges()
     * @param string[] $recipientIds
     */
    function notifyProjectUpdated($projectId, $projectName, $changes = [], $recipientIds = []) {
        if (empty($changes)) {
            return false;
        }

        $projectNameShort = strlen($projectName) > 15 ? substr($projectName, 0, 15) . '...' : $projectName;
        $labelsJa = [];
        $labelsVi = [];
        foreach ($changes as $change) {
            if (!empty($change['label_ja'])) {
                $labelsJa[] = $change['label_ja'];
            }
            if (!empty($change['label_vi'])) {
                $labelsVi[] = $change['label_vi'];
            }
        }
        $fieldsJa = !empty($labelsJa) ? implode('、', $labelsJa) : '重要項目';
        $fieldsVi = !empty($labelsVi) ? implode(', ', $labelsVi) : 'trường quan trọng';

        $titleJa = '#'.$projectId.': 案件が更新されました';
        $messageJa = sprintf('%sが案件「%s」の%sを更新しました', $this->getNotificationActorNameJa(), $projectNameShort, $fieldsJa);
        $titleVi = '#'.$projectId.': Dự án đã được cập nhật';
        $messageVi = sprintf('%s đã cập nhật %s của dự án「%s」', $this->getNotificationActorNameVi(), $fieldsVi, $projectNameShort);

        $params = [
            'event' => 'project_updated',
            'title' => $titleJa,
            'message' => $messageJa,
            'project_id' => $projectId,
            'user_ids' => $recipientIds,
            'data' => [
                'project_name' => $projectNameShort,
                'changes' => $changes,
                'action' => 'updated',
                'avatar' => $this->getUserImage(),
                'url' => "/project/detail.php?id=$projectId",
                'title_ja' => $titleJa,
                'message_ja' => $messageJa,
                'title_vi' => $titleVi,
                'message_vi' => $messageVi,
                'is_important' => 1,
            ],
            'type' => 'project'
        ];

        return $this->sendProjectNotification($params);
    }

    /**
     * Notify when project teams are changed.
     * @param string[] $recipientIds
     */
    function notifyProjectTeamsChanged($projectId, $projectName, $oldTeamNames, $newTeamNames, $recipientIds = []) {
        $projectNameShort = strlen($projectName) > 15 ? substr($projectName, 0, 15) . '...' : $projectName;
        $oldLabel = ($oldTeamNames !== null && trim((string)$oldTeamNames) !== '') ? trim((string)$oldTeamNames) : '（なし）';
        $newLabel = ($newTeamNames !== null && trim((string)$newTeamNames) !== '') ? trim((string)$newTeamNames) : '（なし）';
        $oldLabelVi = ($oldTeamNames !== null && trim((string)$oldTeamNames) !== '') ? trim((string)$oldTeamNames) : '(không có)';
        $newLabelVi = ($newTeamNames !== null && trim((string)$newTeamNames) !== '') ? trim((string)$newTeamNames) : '(không có)';

        $titleJa = '#'.$projectId.': チームが変更されました';
        $messageJa = sprintf('%sが案件「%s」のチームを「%s」から「%s」に変更しました', $this->getNotificationActorNameJa(), $projectNameShort, $oldLabel, $newLabel);
        $titleVi = '#'.$projectId.': Team dự án đã được thay đổi';
        $messageVi = sprintf('%s đã đổi team của dự án「%s」từ「%s」sang「%s」', $this->getNotificationActorNameVi(), $projectNameShort, $oldLabelVi, $newLabelVi);

        $params = [
            'event' => 'project_teams_changed',
            'title' => $titleJa,
            'message' => $messageJa,
            'project_id' => $projectId,
            'user_ids' => $recipientIds,
            'data' => [
                'project_name' => $projectNameShort,
                'old_teams' => $oldTeamNames,
                'new_teams' => $newTeamNames,
                'action' => 'teams_changed',
                'avatar' => $this->getUserImage(),
                'url' => "/project/detail.php?id=$projectId",
                'title_ja' => $titleJa,
                'message_ja' => $messageJa,
                'title_vi' => $titleVi,
                'message_vi' => $messageVi,
                'is_important' => 1,
            ],
            'type' => 'project'
        ];

        return $this->sendProjectNotification($params);
    }

    /**
     * Hàm tiện ích để gửi thông báo khi cập nhật dự án
     */
    function notifyProjectCailyNouhinUpdated($projectId, $projectName, $updatedBy,  $cailyNoukiStatus, $recipientIds = []) {
        // Title / message đa ngôn ngữ
        $titleJa = '#'.$projectId.': 案件「'.$projectName.'」 CAILY納品済み';
        $messageJa = sprintf('%sがCAILY納品状況を「%s」に更新しました', $this->getNotificationActorNameJa(), $cailyNoukiStatus);
        $titleVi =  '#'.$projectId.': Dự án「'.$projectName.'」 CAILY Đã giao';
        $messageVi = sprintf('%s đã cập nhật trạng thái giao hàng CAILY thành「%s」', $this->getNotificationActorNameVi(), $cailyNoukiStatus);
        
        $params = [
            'event' => 'project_caily_nouki_updated',
            'title' => $titleJa,
            'message' => $messageJa,
            'project_id' => $projectId,
            'user_ids' => $recipientIds,
            'data' => [
                'project_name' => $projectName,
                'action' => 'updated',
                'title_ja' => $titleJa,
                'message_ja' => $messageJa,
                'title_vi' => $titleVi,
                'message_vi' => $messageVi,
                'is_important' => 1,
                'avatar' => $this->getUserImage(),
                'url' => "/project/detail.php?id=$projectId",
            ],
            'type' => 'project',
        ];
        
        return $this->sendProjectNotification($params);
    }

    function notifyProjectGuisNoukiUpdated($projectId, $projectName, $updatedBy,  $guisNoukiStatus, $recipientIds = []) {
        // Title / message đa ngôn ngữ
        $titleJa = '#'.$projectId.': 案件「'.$projectName.'」 GUIS納品済み';
        $messageJa = sprintf('%sがGUIS納品状況を「%s」に更新しました', $this->getNotificationActorNameJa(), $guisNoukiStatus);
        $titleVi =  '#'.$projectId.': Dự án「'.$projectName.'」 GUIS Đã giao';
        $messageVi = sprintf('%s đã cập nhật trạng thái giao hàng GUIS thành「%s」', $this->getNotificationActorNameVi(), $guisNoukiStatus);
        
        $params = [
            'event' => 'project_guis_nouki_updated',
            'title' => $titleJa,
            'message' => $messageJa,
            'project_id' => $projectId,
            'user_ids' => $recipientIds,
            'data' => [
                'project_name' => $projectName,
                'action' => 'updated',
                'title_ja' => $titleJa,
                'message_ja' => $messageJa,
                'title_vi' => $titleVi,
                'message_vi' => $messageVi,
                'is_important' => 1,
                'avatar' => $this->getUserImage(),
                'url' => "/project/detail.php?id=$projectId",
            ],
            'type' => 'project',
        ];
        
        return $this->sendProjectNotification($params);
    }
    
    
    /**
     * Map project status key to Japanese label for logs/notifications.
     */
    private function getProjectStatusLabelsJa() {
        return [
            'draft' => '受付',
            'open' => '納期検討',
            'confirming' => '仮受',
            'quotation' => '見積',
            'contract' => '請負',
            'waiting_documents' => '資料待ち',
            'in_progress' => '進行中',
            'calculation_completed' => '計算終了',
            'application_in_progress' => '申請作業中',
            'waiting_invoice' => '請求待ち',
            'completed' => '完了',
            'paused' => '一時停止',
            'cancelled' => '中止',
            'deleted' => '削除'
        ];
    }

    private function getProjectStatusLabelJa($status) {
        $labels = $this->getProjectStatusLabelsJa();
        $key = is_scalar($status) ? trim((string)$status) : '';
        return $key !== '' && isset($labels[$key]) ? $labels[$key] : $key;
    }

    /** Notification sender (a separate method so tests can avoid Firebase). */
    protected function newNotificationService() {
        require_once('NotificationService.php');
        return new NotificationService();
    }

    /**
     * 他部署の紐づけ案件 notifications are sent to the sibling projects (same 建物 / parent_project_id) of these
     * departments only (department name contains this text). '' = every other department.
     */
    const LINKED_TARGET_DEPT = '省エネ';

    /** 完了 of a project → the linked projects of other departments. */
    function notifyLinkedProjectsCompleted($projectId, $projectName, $departmentId, $parentProjectId, $excludeUserIds = []) {
        return $this->notifyLinkedProjects('completed', $projectId, $projectName, $departmentId, $parentProjectId, $excludeUserIds);
    }

    /**
     * 納期状況 → 納品済み → the linked projects of other departments.
     * @param string[] $which 'CAILY' and/or 'GUIS'
     */
    function notifyLinkedProjectsDelivered($projectId, $projectName, $departmentId, $parentProjectId, array $which, $excludeUserIds = []) {
        if (empty($which)) {
            return false;
        }
        $labels = implode('・', array_map(function ($w) { return $w . '納期状況'; }, $which));
        return $this->notifyLinkedProjects('delivered', $projectId, $projectName, $departmentId, $parentProjectId, $excludeUserIds, [
            'ja' => '「' . $labels . '」が「納品済み」になりました',
            'vi' => 'trạng thái giao hàng ' . implode(' / ', $which) . ' đã chuyển sang「Đã giao」',
            'fields' => $which,
        ]);
    }

    /**
     * 開始日 / 終了日 / CAILY納期 / GUIS納期 changed → the linked projects of other departments.
     * @param array $changes [field => new value] for start_date, end_date, caily_nouki, guis_nouki
     */
    function notifyLinkedProjectsScheduleChanged($projectId, $projectName, $departmentId, $parentProjectId, array $changes, $excludeUserIds = []) {
        $labels = [
            'start_date' => ['開始日', 'ngày bắt đầu'],
            'end_date' => ['終了日', 'ngày kết thúc'],
            'caily_nouki' => ['CAILY納期', 'kỳ hạn CAILY'],
            'guis_nouki' => ['GUIS納期', 'kỳ hạn GUIS'],
        ];
        $partsJa = [];
        $partsVi = [];
        foreach ($changes as $field => $value) {
            if (!isset($labels[$field])) {
                continue;
            }
            $date = $this->formatLinkedNotifyDate($value);
            $partsJa[] = $labels[$field][0] . '：' . ($date !== '' ? $date : '未設定');
            $partsVi[] = $labels[$field][1] . ': ' . ($date !== '' ? $date : 'chưa đặt');
        }
        if (empty($partsJa)) {
            return false;
        }
        return $this->notifyLinkedProjects('schedule', $projectId, $projectName, $departmentId, $parentProjectId, $excludeUserIds, [
            'ja' => '日程が変更されました（' . implode('、', $partsJa) . '）',
            'vi' => 'đã đổi lịch (' . implode(', ', $partsVi) . ')',
            'fields' => array_keys($changes),
        ]);
    }

    /** Y/m/d (with H:i when a time is set) for notification text; '' when empty. */
    private function formatLinkedNotifyDate($value) {
        $value = trim((string) $value);
        if ($value === '' || strpos($value, '0000-00-00') === 0) {
            return '';
        }
        $ts = strtotime($value);
        if ($ts === false || $ts <= 0) {
            return $value;
        }
        $time = date('H:i', $ts);
        return date('Y/m/d', $ts) . ($time !== '00:00' && strlen($value) > 10 ? ' ' . $time : '');
    }

    /**
     * Tells the people of the linked projects of other departments (same 建物, different department,
     * department matching LINKED_TARGET_DEPT) about a change of this project, so it is not buried
     * among ordinary updates.
     * Recipients are the members/managers/supervisors of those sibling projects; people who already got
     * the ordinary notification ($excludeUserIds) and the person who made the change are left out.
     * @param string $kind completed | delivered | schedule
     * @param array $detail ['ja' => ..., 'vi' => ..., 'fields' => [...]] (delivered / schedule)
     */
    private function notifyLinkedProjects($kind, $projectId, $projectName, $departmentId, $parentProjectId, $excludeUserIds = [], array $detail = []) {
        $events = [
            'completed' => ['project_linked_completed', '他部署の紐づけ案件が完了しました', 'Dự án liên kết của bộ phận khác đã hoàn thành'],
            'delivered' => ['project_linked_delivered', '他部署の紐づけ案件が納品されました', 'Dự án liên kết của bộ phận khác đã giao hàng'],
            'schedule' => ['project_linked_schedule_changed', '他部署の紐づけ案件の日程が変更されました', 'Dự án liên kết của bộ phận khác đã đổi lịch'],
        ];
        try {
            if (!isset($events[$kind])) {
                return false;
            }
            $projectId = intval($projectId);
            $departmentId = intval($departmentId);
            $parentProjectId = intval($parentProjectId);
            if ($projectId <= 0 || $departmentId <= 0 || $parentProjectId <= 0) {
                return false;
            }
            $deptFilter = '';
            if (self::LINKED_TARGET_DEPT !== '') {
                $deptFilter = " AND d.name LIKE '%" . $this->quote(self::LINKED_TARGET_DEPT) . "%'";
            }
            $siblings = $this->fetchAll(sprintf(
                "SELECT p.id FROM %sprojects p
                 INNER JOIN %sdepartments d ON d.id = p.department_id
                 WHERE p.parent_project_id = %d AND p.id <> %d AND p.department_id <> %d
                   AND p.status NOT IN ('cancelled', 'deleted')",
                DB_PREFIX, DB_PREFIX, $parentProjectId, $projectId, $departmentId
            ) . $deptFilter);
            if (empty($siblings)) {
                return false;
            }

            $recipients = [];
            foreach ($siblings as $sibling) {
                $recipients = array_merge($recipients, $this->getProjectInteractionNotifyUserids($sibling['id']));
            }
            $exclude = array_map('strval', (array) $excludeUserIds);
            if (!empty($_SESSION['userid'])) {
                $exclude[] = (string) $_SESSION['userid'];
            }
            $recipients = array_values(array_diff(array_unique(array_map('strval', $recipients)), $exclude));
            if (empty($recipients)) {
                return false;
            }

            $dept = $this->fetchOne(sprintf("SELECT name FROM %sdepartments WHERE id = %d", DB_PREFIX, $departmentId));
            $deptName = $dept ? (string) $dept['name'] : '';
            $building = $this->fetchOne(sprintf("SELECT project_name FROM %sparent_projects WHERE id = %d", DB_PREFIX, $parentProjectId));
            $buildingName = $building ? trim((string) $building['project_name']) : '';
            $shortName = mb_strlen((string) $projectName) > 20 ? mb_substr((string) $projectName, 0, 20) . '...' : (string) $projectName;
            $deptJa = $deptName !== '' ? '【' . $deptName . '】' : '他部署';
            $deptVi = $deptName !== '' ? $deptName : 'bộ phận khác';
            $buildingJa = $buildingName !== '' ? '（建物：' . $buildingName . '）' : '';
            $buildingVi = $buildingName !== '' ? ' (tòa nhà: ' . $buildingName . ')' : '';

            [$event, $titleTailJa, $titleTailVi] = $events[$kind];
            $titleJa = '#' . $projectId . ': ' . $titleTailJa;
            $titleVi = '#' . $projectId . ': ' . $titleTailVi;
            if ($kind === 'completed') {
                $messageJa = sprintf('%sの案件「%s」が完了しました', $deptJa, $shortName) . $buildingJa;
                $messageVi = sprintf('Dự án「%s」của %s đã hoàn thành', $shortName, $deptVi) . $buildingVi;
            } else {
                $messageJa = sprintf('%sの案件「%s」：%s', $deptJa, $shortName, $detail['ja'] ?? '') . $buildingJa;
                $messageVi = sprintf('Dự án「%s」của %s: %s', $shortName, $deptVi, $detail['vi'] ?? '') . $buildingVi;
            }

            $result = $this->newNotificationService()->create([
                'event' => $event,
                'title' => $titleJa,
                'message' => $messageJa,
                'project_id' => $projectId,
                'source_department_id' => $departmentId,
                'user_ids' => $recipients,
                'data' => [
                    'project_id' => $projectId,
                    'project_name' => $shortName,
                    'parent_project_id' => $parentProjectId,
                    'building_name' => $buildingName,
                    'source_department_name' => $deptName,
                    'action' => 'linked_' . $kind,
                    'fields' => $detail['fields'] ?? [],
                    'avatar' => $this->getUserImage(),
                    'url' => "/project/detail.php?id=$projectId",
                    'title_ja' => $titleJa,
                    'message_ja' => $messageJa,
                    'title_vi' => $titleVi,
                    'message_vi' => $messageVi,
                    'sender_id' => $_SESSION['userid'] ?? '',
                ],
            ]);
            return !empty($result['success']);
        } catch (Throwable $e) {
            // Never let a notification problem break the change itself
            error_log('notifyLinkedProjects(' . $kind . ') failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Hàm tiện ích để gửi thông báo khi thay đổi trạng thái dự án
     */
    function notifyProjectStatusChanged($projectNumber, $projectId, $projectName, $newStatus, $memberIds) {
        $projectName = strlen($projectName) > 15 ? substr($projectName, 0, 15) . '...' : $projectName;
        $statusLabelsJa = $this->getProjectStatusLabelsJa();

        $statusLabelsVi = [
            'draft' => 'Nháp',
            'open' => 'Đánh giá kì hạn',
            'confirming' => 'Tạm nhận',
            'quotation' => 'Báo giá',
            'contract' => 'Hợp đồng',
            'waiting_documents' => 'Chờ tài liệu',
            'in_progress' => 'Đang tiến hành',
            'calculation_completed' => 'Kết thúc tính toán',
            'application_in_progress' => 'Đang làm đơn đăng ký',
            'waiting_invoice' => 'Chờ xuất hóa đơn',
            'completed' => 'Hoàn thành',
            'paused' => 'Tạm dừng',
            'cancelled' => 'Hủy bỏ',
            'deleted' => 'Đã xóa'
        ];
        
        $newStatusLabelJa = $statusLabelsJa[$newStatus] ?? $newStatus;
        $newStatusLabelVi = $statusLabelsVi[$newStatus] ?? $newStatus;

        $isImportant = in_array($newStatus, ['completed', 'cancelled', 'deleted', 'in_progress', 'paused']) ? 1 : 0;
        
        $titleJa = '#'.$projectId.': ステータスが変更されました';
        $messageJa = sprintf('%sが案件「%s」のステータスを「%s」に変更しました', $this->getNotificationActorNameJa(), $projectName, $newStatusLabelJa);
        $titleVi = '#'.$projectId.': Trạng thái đã được thay đổi';
        $messageVi = sprintf('%s đã thay đổi trạng thái của dự án「%s」thành「%s」', $this->getNotificationActorNameVi(), $projectName, $newStatusLabelVi);
        
        $params = [
            'event' => 'project_status_changed',
            'title' => $titleJa,
            'message' => $messageJa,
            'project_id' => $projectId,
            'user_ids' => $memberIds,
            'data' => [
                'project_name' => $projectName,
                'project_number' => $projectNumber,
                'action' => 'status_changed',
                'avatar' => $this->getUserImage(),
                'url' => "/project/detail.php?id=$projectId",
                'title_ja' => $titleJa,
                'message_ja' => $messageJa,
                'title_vi' => $titleVi,
                'message_vi' => $messageVi,
                'is_important' => $isImportant,
            ],
            'type' => 'project',
            'priority' => $newStatus === 'completed' ? 'high' : 'normal'
        ];
        
        return $this->sendProjectNotification($params);
    }

    // function removeCurrentUserFromNotification($usernames) {
    //     if (isset($usernames)) {
    //         $usernames = array_diff($usernames, [$_SESSION['userid']]);
    //     }
    //     return $usernames;
    // }
    
    /**
     * Hàm tiện ích để gửi thông báo khi thêm thành viên vào dự án
     */
    function notifyMemberAdded($projectNumber, $projectId, $projectName, $memberIds, $role = 'member') {
        if (empty($memberIds)) return false;
        $projectName = strlen($projectName) > 15 ? substr($projectName, 0, 15) . '...' : $projectName;
        
        $roleLabelJa = $role === 'manager' ? 'マネージャー' : 'メンバー';
        $roleLabelVi = $role === 'manager' ? 'Quản lý' : 'Thành viên';
        
        $titleJa = '#'.$projectId.': メンバーが追加されました';
        $messageJa = sprintf('%sがあなたを案件「%s」に%sを追加しました', $this->getNotificationActorNameJa(), $projectName, $roleLabelJa);
        $titleVi = '#'.$projectId.': Thành viên đã được thêm';
        $messageVi = sprintf('%s đã thêm bạn làm %s trong dự án「%s」', $this->getNotificationActorNameVi(), $roleLabelVi, $projectName);
        
        $params = [
            'event' => 'project_member_added',
            'title' => $titleJa,
            'message' => $messageJa,
            'project_id' => $projectId,
            'user_ids' => $memberIds,
            'include_project_members' => false,
            'data' => [
                'project_name' => $projectName,
                'avatar' => $this->getUserImage(),
                'role' => $role,
                'role_label' => $roleLabelJa,
                'action' => 'member_added',
                'url' => "/project/detail.php?id=$projectId",
                'title_ja' => $titleJa,
                'message_ja' => $messageJa,
                'title_vi' => $titleVi,
                'message_vi' => $messageVi,
                'is_important' => $role === 'manager' ? 1 : 0,
            ],
            'type' => 'project'
        ];
        
        return $this->sendProjectNotification($params);
    }

    function getUserImage() {
        if (isset($_SESSION['user_image']) && $_SESSION['user_image'] != '') {
            return  '/assets/upload/avatar/'. $_SESSION['user_image'];
        }
        return  '/assets/img/avatars/1.png';
    }

    function getUserRealname() {
        if (isset($_SESSION['lastname']) && $_SESSION['lastname'] != '') {
            return $_SESSION['lastname'] . 'さん';
        }
        return $_SESSION['realname']. 'さん';
    }

    /**
     * Hàm tiện ích để gửi thông báo khi xóa thành viên khỏi dự án
     */
    function notifyMemberRemoved($projectNumber, $projectId, $projectName, $memberIds, $role = 'member') {
        if (empty($memberIds)) return false;
        $projectName = strlen($projectName) > 15 ? substr($projectName, 0, 15) . '...' : $projectName;
        $roleLabel = $role === 'manager' ? 'マネージャー' : 'メンバー';
        $roleLabelVi = $role === 'manager' ? 'Quản lý' : 'Thành viên';
        $titleJa = '#'.$projectId.': メンバーが削除されました';
        $messageJa = sprintf('%sがあなたを案件「%s」から%sを削除しました', $this->getNotificationActorNameJa(), $projectName, $roleLabel);
        $titleVi = '#'.$projectId.': Thành viên đã được xóa';
        $messageVi = sprintf('%s đã xóa bạn khỏi %s của dự án「%s」', $this->getNotificationActorNameVi(), $roleLabelVi, $projectName);
        $params = [
            'event' => 'project_member_removed',
            'project_id' => $projectId,
            'user_ids' => $memberIds,
            'include_project_members' => false,
            'title' => $titleJa,
            'message' => $messageJa,
            'data' => [
                'project_name' => $projectName,
                'avatar' => $this->getUserImage(),
                'role' => $role,
                'role_label' => $roleLabel,
                'action' => 'member_removed',
                'url' => "",
                'title_ja' => $titleJa,
                'message_ja' => $messageJa,
                'title_vi' => $titleVi,
                'message_vi' => $messageVi,
            ],
            'type' => 'project'
        ];
        
        return $this->sendProjectNotification($params);
    }
    
    /**
     * Hàm tiện ích để gửi thông báo khi có comment mới
     */
    function notifyNewComment($projectId, $projectName, $commentId, $commentContent, $excludeUserId = null) {

        $projectName = strlen($projectName) > 15 ? substr($projectName, 0, 15) . '...' : $projectName;
        $titleJa = '案件に新しいコメントがあります';
        $messageJa = sprintf('案件「%s」に新しいコメントが追加されました', $projectName);
        $titleVi = 'Dự án có bình luận mới';
        $messageVi = sprintf('Dự án「%s」có bình luận mới', $projectName);
        $params = [
            'event' => 'project_comment_added',
            'title' => $titleJa,
            'message' => $messageJa,
            'project_id' => $projectId,
            'exclude_user_ids' => $excludeUserId ? [$excludeUserId] : [],
            'data' => [
                'project_name' => $projectName,
                'comment_id' => $commentId,
                'comment_content' => substr($commentContent, 0, 100) . (strlen($commentContent) > 100 ? '...' : ''),
                'action' => 'comment_added',
                'avatar' => $this->getUserImage(),
                'title_ja' => $titleJa,
                'message_ja' => $messageJa,
                'title_vi' => $titleVi,
                'message_vi' => $messageVi,
            ],
            'url' => "/project/detail.php?id=$projectId#comment-$commentId",
            'type' => 'comment'
        ];
        
        return $this->sendProjectNotification($params);
    }

    // Lấy lịch sử hành động của dự án
    function getLogs($params = null) {
        $project_id = isset($_GET['project_id']) ? intval($_GET['project_id']) : 0;
        if (!$project_id) return [];

        // Nếu có bảng project_logs thì lấy từ đó, nếu không thì trả về mảng mẫu
        $query = sprintf(
            "SELECT l.*, u.realname, u.user_image FROM " . DB_PREFIX . "project_logs l
            LEFT JOIN " . DB_PREFIX . "user u ON l.user_id = u.userid
            WHERE l.project_id = %d ORDER BY l.time DESC",
            $project_id
        );
        $logs = $this->fetchAll($query);
        // Nếu không có bảng logs, trả về mảng mẫu (có thể xóa đoạn này nếu đã có bảng)
        // if (!$logs) {
        //     $logs = [
        //         ['action'=>'created','time'=>'2024-06-01 10:00:00','realname'=>'管理者','user_image'=>'','note'=>'案件作成'],
        //         ['action'=>'updated','time'=>'2024-06-02 12:00:00','realname'=>'山田太郎','user_image'=>'','note'=>'説明を修正'],
        //     ];
        // }
        return $logs;
    }

    /**
     * Convert comma-separated team IDs to comma-separated team names.
     * @param string $teamIds Comma-separated team IDs (e.g. "1,2,3" or "")
     * @return string Comma-separated team names (e.g. "Team A, Team B, Team C" or "")
     */
    private function convertTeamIdsToNames($teamIds) {
        if (empty($teamIds) || trim($teamIds) === '') {
            return '';
        }
        $ids = array_filter(array_map('intval', explode(',', $teamIds)));
        if (empty($ids)) {
            return '';
        }
        $idsStr = implode(',', $ids);
        $query = "SELECT GROUP_CONCAT(name SEPARATOR ', ') as team_names FROM " . DB_PREFIX . "team WHERE id IN (" . $idsStr . ")";
        $result = $this->fetchOne($query);
        return isset($result['team_names']) ? $result['team_names'] : '';
    }

    // Ghi log hành động dự án (xóa thành viên, xóa manager, thay đổi team, v.v.)
    private function logProjectAction($project_id, $action, $note = '', $value1 = '', $value2 = '') {
        $user_id = $_SESSION['userid'] ?? '';
        $username = $_SESSION['realname'] ?? '';
        $data = [
            'project_id' => $project_id,
            'user_id' => $user_id,
            'username' => $username,
            'action' => $action,
            'note' => $note,
            'value1' => $value1,
            'value2' => $value2,
            'time' => date('Y-m-d H:i:s')
        ];
        try {
            $this->table = DB_PREFIX . 'project_logs';
            $this->query_insert($data);
            $this->table = DB_PREFIX . 'projects'; // reset lại table
        } catch (Exception $e) {
            error_log('Project log insert failed: ' . $e->getMessage() . ' [project_id=' . $project_id . ', action=' . $action . ']');
            $this->table = DB_PREFIX . 'projects';
        }
    }

    // Attachment management methods
    function getAttachments($params = null) {
        $project_id = isset($_GET['project_id']) ? intval($_GET['project_id']) : 0;
        $folder_id = isset($_GET['folder_id']) ? intval($_GET['folder_id']) : null;
        
        if (!$project_id) {
            return ['status' => 'error', 'message' => 'Project ID is required'];
        }
        
        // Get folders
        $folderQuery = sprintf(
            "SELECT f.*, u.realname as created_by_name
             FROM " . DB_PREFIX . "project_folders f
             LEFT JOIN " . DB_PREFIX . "user u ON f.created_by = u.userid
             WHERE f.project_id = %d AND %s
             ORDER BY f.name ASC",
            $project_id,
            $folder_id ? "f.parent_folder_id = $folder_id" : "f.parent_folder_id IS NULL"
        );
        $folders = $this->fetchAll($folderQuery);
        $this->attachFolderListAggregates($folders);
        
        // Get files
        $fileQuery = sprintf(
            "SELECT a.*, u.realname as uploaded_by_name
             FROM " . DB_PREFIX . "project_attachments a
             LEFT JOIN " . DB_PREFIX . "user u ON a.uploaded_by = u.userid
             WHERE a.project_id = %d AND %s
             ORDER BY a.uploaded_at DESC",
            $project_id,
            $folder_id ? "a.folder_id = $folder_id" : "a.folder_id IS NULL"
        );
        $files = $this->fetchAll($fileQuery);
        
        // Get breadcrumbs
        $breadcrumbs = [];
        if ($folder_id) {
            $breadcrumbs = $this->getBreadcrumbs($folder_id);
        }
        
        return [
            'status' => 'success',
            'folders' => $folders ?: [],
            'files' => $files ?: [],
            'breadcrumbs' => $breadcrumbs
        ];
    }
    
    private function getBreadcrumbs($folder_id) {
        $folder_id = (int)$folder_id;
        if ($folder_id <= 0) {
            return [];
        }
        $start = $this->fetchOne(sprintf(
            "SELECT project_id FROM %sproject_folders WHERE id = %d",
            DB_PREFIX,
            $folder_id
        ));
        if (!$start || empty($start['project_id'])) {
            return [];
        }
        $allFolders = $this->fetchAll(sprintf(
            "SELECT id, name, parent_folder_id FROM %sproject_folders WHERE project_id = %d",
            DB_PREFIX,
            (int)$start['project_id']
        ));
        $folderById = [];
        foreach ($allFolders as $folder) {
            $folderById[(int)$folder['id']] = $folder;
        }
        return $this->buildFolderBreadcrumbsFromMap($folder_id, $folderById);
    }
    
    function createFolder($params = null) {
        $project_id = isset($_POST['project_id']) ? intval($_POST['project_id']) : 0;
        $parent_folder_id = isset($_POST['parent_folder_id']) && $_POST['parent_folder_id'] !== '' ? intval($_POST['parent_folder_id']) : null;
        $name = isset($_POST['name']) ? trim($_POST['name']) : '';
        
        if (!$project_id || !$name) {
            return ['status' => 'error', 'message' => 'Project ID and folder name are required'];
        }
        
        // Check if folder name already exists in the same location
        $checkQuery = sprintf(
            "SELECT id FROM " . DB_PREFIX . "project_folders 
             WHERE project_id = %d AND name = '%s' AND %s",
            $project_id,
            $this->escape($name),
            $parent_folder_id ? "parent_folder_id = $parent_folder_id" : "parent_folder_id IS NULL"
        );
        
        if ($this->fetchOne($checkQuery)) {
            return ['status' => 'error', 'message' => 'Folder with this name already exists'];
        }
        
        $data = [
            'project_id' => $project_id,
            'name' => $name,
            'created_by' => $_SESSION['userid'] ?? 0,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s')
        ];
        
        // Only add parent_folder_id if it's not null
        if ($parent_folder_id !== null) {
            $data['parent_folder_id'] = $parent_folder_id;
        }
        
        $this->table = DB_PREFIX . 'project_folders';
        $result = $this->query_insert($data);
        $this->table = DB_PREFIX . 'projects'; // reset table
        
        if ($result) {
            return ['status' => 'success', 'message' => 'Folder created successfully'];
        } else {
            return ['status' => 'error', 'message' => 'Failed to create folder'];
        }
    }
    
    function updateFolder($params = null) {
        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
        $name = isset($_POST['name']) ? trim($_POST['name']) : '';
        
        if (!$id || !$name) {
            return ['status' => 'error', 'message' => 'Folder ID and name are required'];
        }
        
        // Get folder info
        $folderQuery = sprintf(
            "SELECT project_id, parent_folder_id FROM " . DB_PREFIX . "project_folders WHERE id = %d",
            $id
        );
        $folder = $this->fetchOne($folderQuery);
        
        if (!$folder) {
            return ['status' => 'error', 'message' => 'Folder not found'];
        }
        
        // Check if folder name already exists in the same location
        $checkQuery = sprintf(
            "SELECT id FROM " . DB_PREFIX . "project_folders 
             WHERE project_id = %d AND name = '%s' AND id != %d AND %s",
            $folder['project_id'],
            $this->escape($name),
            $id,
            $folder['parent_folder_id'] ? "parent_folder_id = " . $folder['parent_folder_id'] : "parent_folder_id IS NULL"
        );
        
        if ($this->fetchOne($checkQuery)) {
            return ['status' => 'error', 'message' => 'Folder with this name already exists'];
        }
        
        $data = [
            'name' => $name,
            'updated_at' => date('Y-m-d H:i:s')
        ];
        
        $this->table = DB_PREFIX . 'project_folders';
        $result = $this->query_update($data, ['id' => $id]);
        $this->table = DB_PREFIX . 'projects'; // reset table
        
        if ($result) {
            return ['status' => 'success', 'message' => 'Folder updated successfully'];
        } else {
            return ['status' => 'error', 'message' => 'Failed to update folder'];
        }
    }
    
    function deleteFolder($params = null) {
        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
        
        if (!$id) {
            return ['status' => 'error', 'message' => 'Folder ID is required'];
        }
        
        // Get folder info
        $folderQuery = sprintf(
            "SELECT project_id FROM " . DB_PREFIX . "project_folders WHERE id = %d",
            $id
        );
        $folder = $this->fetchOne($folderQuery);
        
        if (!$folder) {
            return ['status' => 'error', 'message' => 'Folder not found'];
        }
        
        // Recursively delete subfolders and files
        $this->deleteSubfoldersAndFiles($id);
        
        // Delete the folder itself
        $this->table = DB_PREFIX . 'project_folders';
        $result = $this->query_delete(['id' => $id]);
        $this->table = DB_PREFIX . 'projects'; // reset table
        
        if ($result) {
            return ['status' => 'success', 'message' => 'Folder deleted successfully'];
        } else {
            return ['status' => 'error', 'message' => 'Failed to delete folder'];
        }
    }
    
    private function deleteSubfoldersAndFiles($folder_id) {
        // Get all subfolders
        $subfoldersQuery = sprintf(
            "SELECT id FROM " . DB_PREFIX . "project_folders WHERE parent_folder_id = %d",
            $folder_id
        );
        $subfolders = $this->fetchAll($subfoldersQuery);
        
        // Recursively delete subfolders
        foreach ($subfolders as $subfolder) {
            $this->deleteSubfoldersAndFiles($subfolder['id']);
            $this->table = DB_PREFIX . 'project_folders';
            $this->query_delete(['id' => $subfolder['id']]);
        }
        
        // Get all files in this folder
        $filesQuery = sprintf(
            "SELECT id, file_path FROM " . DB_PREFIX . "project_attachments WHERE folder_id = %d",
            $folder_id
        );
        $files = $this->fetchAll($filesQuery);
        
        // Delete files from filesystem and database
        foreach ($files as $file) {
            if (file_exists('..' . $file['file_path'])) {
                unlink('..' . $file['file_path']);
            }
            $this->table = DB_PREFIX . 'project_attachments';
            $this->query_delete(['id' => $file['id']]);
        }
        
        $this->table = DB_PREFIX . 'projects'; // reset table
    }
    
    function uploadAttachment($params = null) {
        $project_id = isset($_POST['project_id']) ? intval($_POST['project_id']) : 0;
        $folder_id = isset($_POST['folder_id']) && $_POST['folder_id'] !== '' ? intval($_POST['folder_id']) : null;
        
        if (!$project_id) {
            return ['success' => false, 'error' => 'Project ID is required'];
        }
        
        if (!$this->canUserContributeToProject($project_id)) {
            return $this->forbiddenResponse();
        }

        if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
            return ['success' => false, 'error' => 'No file uploaded or upload error'];
        }

        $file = $_FILES['image'];
        // The name becomes a file inside the web-served upload directory.
        $originalName = basename(str_replace('\\', '/', (string)$file['name']));
        if (!$this->isSafeUploadFileName($originalName)) {
            return ['success' => false, 'error' => 'このファイル形式はアップロードできません。'];
        }
        $fileSize = $file['size'];
        $tmpName = $file['tmp_name'];
        
        // Validate file size (10MB max)
        if ($fileSize > 100 * 1024 * 1024) {
            return ['success' => false, 'error' => 'File size exceeds 100MB limit'];
        }
        
        // Create upload directory (relative to project root)
        $uploadDir = "../assets/upload/project-attachments/$project_id/";
        if ($folder_id) {
            $uploadDir .= "folder-$folder_id/";
        }
        
        if (!is_dir($uploadDir)) {
            if (!mkdir($uploadDir, 0755, true)) {
                return ['success' => false, 'error' => 'Failed to create upload directory'];
            }
        }
        
        // Check if file with same original name already exists in this folder
        $existingFileQuery = sprintf(
            "SELECT id, file_path FROM " . DB_PREFIX . "project_attachments 
             WHERE project_id = %d AND original_name = '%s' AND %s",
            $project_id,
            $this->escape($originalName),
            $folder_id ? "folder_id = $folder_id" : "folder_id IS NULL"
        );
        $existingFile = $this->fetchOne($existingFileQuery) ?: null;
        
        // Use original filename (replace if exists)
        $filename = $originalName;
        $filePath = $uploadDir . $filename;
        
        // If file exists, delete the old physical file first
        if ($existingFile) {
            // Try to delete old file from filesystem (use the relative path from database)
            $oldFilePath = str_replace(ROOT, '../', $existingFile['file_path']);
            if (file_exists($oldFilePath)) {
                unlink($oldFilePath);
            }
        }
        
        // Move uploaded file (this will overwrite existing file)
        if (!move_uploaded_file($tmpName, $filePath)) {
            return ['success' => false, 'error' => 'Failed to move uploaded file'];
        }

        // Create URL path for database storage
        $uploadDir2 = "assets/upload/project-attachments/$project_id/";
        if ($folder_id) {
            $uploadDir2 .= "folder-$folder_id/";
        }
        $urlFile = ROOT . $uploadDir2 . $filename;
        
        // Prepare data for database
        $data = [
            'project_id' => $project_id,
            'original_name' => $originalName,
            'file_name' => $filename,
            'file_path' => $urlFile,
            'file_size' => $fileSize,
            'mime_type' => $file['type'],
            'uploaded_by' => $_SESSION['userid'] ?? 0,
            'uploaded_at' => date('Y-m-d H:i:s')
        ];
        
        // Only add folder_id if it's not null
        if ($folder_id !== null) {
            $data['folder_id'] = $folder_id;
        }
        
        $this->table = DB_PREFIX . 'project_attachments';
        
        if ($existingFile) {
            // Update existing record
            $result = $this->query_update($data, ['id' => $existingFile['id']]);
            $fileId = $existingFile['id'];
            $message = 'File replaced successfully';
        } else {
            // Insert new record
            $result = $this->query_insert($data);
            $fileId = $result;
            $message = 'File uploaded successfully';
        }
        
        $this->table = DB_PREFIX . 'projects'; // reset table
        
        if ($result) {
            return [
                'success' => true,
                'message' => $message,
                'file' => [
                    'id' => $fileId,
                    'original_name' => $originalName,
                    'file_name' => $filename,
                    'file_size' => $fileSize,
                    'file_path' => $urlFile
                ]
            ];
        } else {
            // Clean up file if database operation failed
            if (file_exists($filePath)) {
                unlink($filePath);
            }
            return ['success' => false, 'error' => 'Failed to save file information'];
        }
    }
    
    function deleteAttachment($params = null) {
        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
        
        if (!$id) {
            return ['status' => 'error', 'message' => 'Attachment ID is required'];
        }
        
        // Get file info
        $fileQuery = sprintf(
            "SELECT file_path, project_id, uploaded_by FROM " . DB_PREFIX . "project_attachments WHERE id = %d",
            $id
        );
        $file = $this->fetchOne($fileQuery);

        if (!$file) {
            return ['status' => 'error', 'message' => 'Attachment not found'];
        }

        $isUploader = isset($_SESSION['userid']) && (string)$file['uploaded_by'] === (string)$_SESSION['userid'];
        if (!$isUploader && !$this->canUserContributeToProject($file['project_id'])) {
            return $this->forbiddenResponse();
        }

        // Delete file from filesystem. file_path is a URL path (ROOT . 'assets/upload/...'),
        // so resolve it the way serveSecureFile() does and never leave the upload directory.
        $uploadRoot = realpath('../assets/upload');
        $realFilePath = realpath('..' . $file['file_path']);
        if ($uploadRoot && $realFilePath && is_file($realFilePath)
            && strpos($realFilePath, $uploadRoot . DIRECTORY_SEPARATOR) === 0) {
            unlink($realFilePath);
        }
        
        // Delete from database
        $this->table = DB_PREFIX . 'project_attachments';
        $result = $this->query_delete(['id' => $id]);
        $this->table = DB_PREFIX . 'projects'; // reset table
        
        if ($result) {
            return ['status' => 'success', 'message' => 'Attachment deleted successfully'];
        } else {
            return ['status' => 'error', 'message' => 'Failed to delete attachment'];
        }
    }
    
    function downloadAttachment($params = null) {
        $this->serveSecureFile(true); // true = force download
    }
    
    function viewAttachment($params = null) {
        // Check if info mode is requested
        if (isset($_GET['info']) && $_GET['info'] == '1') {
            return $this->getAttachmentInfo();
        }
        
        // Check if direct download is requested (bypass detail page)
        if (isset($_GET['download']) && $_GET['download'] == '1') {
            $this->serveSecureFile(true); // force download
            return;
        }
        
        // Check if inline view is explicitly requested
        if (isset($_GET['inline']) && $_GET['inline'] == '1') {
            $this->serveSecureFile(false); // inline view
            return;
        }
        
        // Default: redirect to detail page
        $file_id = isset($_GET['file_id']) ? intval($_GET['file_id']) : 0;
        if ($file_id) {
            header('Location: ' . ROOT . 'project/file-view.php?file_id=' . $file_id);
            exit;
        }
        
        // Fallback: serve file inline if no file_id
        $this->serveSecureFile(false);
    }
    
    function getAttachmentInfo($params = null) {
        // Check if user is logged in
        if (!isset($_SESSION['userid']) || !$_SESSION['userid']) {
            return ['success' => false, 'message' => '認証が必要です。ログインしてください。'];
        }
        
        $file_id = isset($_GET['file_id']) ? intval($_GET['file_id']) : 0;
        $folder_id = isset($_GET['folder_id']) ? intval($_GET['folder_id']) : 0;
        
        if (!$file_id && !$folder_id) {
            return ['success' => false, 'message' => 'ファイルIDまたはフォルダIDが指定されていません。'];
        }
        
        if ($file_id) {
            // Get file info
            $fileQuery = sprintf(
                "SELECT a.*, p.name as project_name, u.realname as uploaded_by_name
                 FROM " . DB_PREFIX . "project_attachments a
                 LEFT JOIN " . DB_PREFIX . "projects p ON a.project_id = p.id
                 LEFT JOIN " . DB_PREFIX . "user u ON a.uploaded_by = u.userid
                 WHERE a.id = %d",
                $file_id
            );
            $file = $this->fetchOne($fileQuery);
            
            if (!$file) {
                return ['success' => false, 'message' => 'ファイルが見つかりません。'];
            }
            
            // Check if file exists
            $realFilePath = '..' . $file['file_path'];
            $file['exists'] = file_exists($realFilePath);
            
            return [
                'success' => true,
                'type' => 'file',
                'data' => $file
            ];
        } else {
            // Get folder info
            $folderQuery = sprintf(
                "SELECT f.*, p.name as project_name, u.realname as created_by_name
                 FROM " . DB_PREFIX . "project_folders f
                 LEFT JOIN " . DB_PREFIX . "projects p ON f.project_id = p.id
                 LEFT JOIN " . DB_PREFIX . "user u ON f.created_by = u.userid
                 WHERE f.id = %d",
                $folder_id
            );
            $folder = $this->fetchOne($folderQuery);
            
            if (!$folder) {
                return ['success' => false, 'message' => 'フォルダが見つかりません。'];
            }
            $folderRows = [$folder];
            $this->attachFolderListAggregates($folderRows, ['include_subfolder_count' => true]);
            $folder = $folderRows[0];
            
            // Get total size of files in folder (including subfolders)
            $totalSize = $this->getFolderTotalSize($folder_id);
            $folder['total_size'] = $totalSize;
            
            return [
                'success' => true,
                'type' => 'folder',
                'data' => $folder
            ];
        }
    }
    
    private function getFolderTotalSize($folder_id) {
        $totalSize = 0;
        
        // Get files in this folder
        $fileQuery = sprintf(
            "SELECT SUM(file_size) as total FROM " . DB_PREFIX . "project_attachments WHERE folder_id = %d",
            $folder_id
        );
        $result = $this->fetchOne($fileQuery);
        if ($result && $result['total']) {
            $totalSize += $result['total'];
        }
        
        // Get subfolders
        $subfolderQuery = sprintf(
            "SELECT id FROM " . DB_PREFIX . "project_folders WHERE parent_folder_id = %d",
            $folder_id
        );
        $subfolders = $this->fetchAll($subfolderQuery);
        
        // Recursively calculate size of subfolders
        foreach ($subfolders as $subfolder) {
            $totalSize += $this->getFolderTotalSize($subfolder['id']);
        }
        
        return $totalSize;
    }
    
    function downloadFolderZip($params = null) {
        // Check if user is logged in
        if (!isset($_SESSION['userid']) || !$_SESSION['userid']) {
            http_response_code(401);
            die('認証が必要です。ログインしてください。');
        }
        
        $folder_id = isset($_GET['folder_id']) && $_GET['folder_id'] !== '' ? intval($_GET['folder_id']) : null;
        $project_id = isset($_GET['project_id']) ? intval($_GET['project_id']) : 0;
        
        // If no folder_id, download all files in project (root)
        if ($folder_id === null) {
            if (!$project_id) {
                http_response_code(400);
                die('プロジェクトIDが指定されていません。');
            }
            return $this->downloadProjectZip($project_id);
        }
        
        // Check if ZipArchive class is available
        if (!class_exists('ZipArchive')) {
            // Try to use shell command as fallback (if available)
            if (function_exists('shell_exec') && !empty(shell_exec('which zip'))) {
                return $this->downloadFolderZipShell($folder_id);
            } else {
                http_response_code(500);
                die('ZIP機能を使用するにはPHPのzip拡張機能が必要です。サーバー管理者に連絡してください。');
            }
        }
        
        // Get folder info
        $folderQuery = sprintf(
            "SELECT f.*, p.name as project_name
             FROM " . DB_PREFIX . "project_folders f
             LEFT JOIN " . DB_PREFIX . "projects p ON f.project_id = p.id
             WHERE f.id = %d",
            $folder_id
        );
        $folder = $this->fetchOne($folderQuery);
        
        if (!$folder) {
            http_response_code(404);
            die('フォルダが見つかりません。');
        }
        
        // Create zip file
        $zipFileName = tempnam(sys_get_temp_dir(), 'folder_') . '.zip';
        $zip = new ZipArchive();
        
        if ($zip->open($zipFileName, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== TRUE) {
            http_response_code(500);
            die('ZIPファイルの作成に失敗しました。');
        }
        
        // Add files to zip recursively
        $this->addFolderToZip($zip, $folder_id, $folder['name']);
        
        $zip->close();
        
        // Check if zip file was created successfully
        if (!file_exists($zipFileName) || filesize($zipFileName) === 0) {
            http_response_code(500);
            die('ZIPファイルの作成に失敗しました。');
        }
        
        // Send zip file
        $encodedFileName = rawurlencode($folder['name'] . '.zip');
        header('Content-Type: application/zip');
        header('Content-Length: ' . filesize($zipFileName));
        header('Content-Disposition: attachment; filename="' . $encodedFileName . '"; filename*=UTF-8\'\'' . $encodedFileName);
        header('Cache-Control: no-cache, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');
        
        // Clear output buffer
        if (ob_get_level()) {
            ob_end_clean();
        }
        
        // Output zip file
        readfile($zipFileName);
        
        // Delete temporary file
        @unlink($zipFileName);
        exit;
    }
    
    // Download all attachments in a project as ZIP (root level)
    private function downloadProjectZip($project_id) {
        // Check if ZipArchive class is available
        if (!class_exists('ZipArchive')) {
            // Try to use shell command as fallback (if available)
            if (function_exists('shell_exec') && !empty(shell_exec('which zip'))) {
                return $this->downloadProjectZipShell($project_id);
            } else {
                http_response_code(500);
                die('ZIP機能を使用するにはPHPのzip拡張機能が必要です。サーバー管理者に連絡してください。');
            }
        }
        
        // Get project info
        $projectQuery = sprintf(
            "SELECT * FROM " . DB_PREFIX . "projects WHERE id = %d",
            $project_id
        );
        $project = $this->fetchOne($projectQuery);
        
        if (!$project) {
            http_response_code(404);
            die('プロジェクトが見つかりません。');
        }
        
        // Create zip file
        $zipFileName = tempnam(sys_get_temp_dir(), 'project_') . '.zip';
        $zip = new ZipArchive();
        
        if ($zip->open($zipFileName, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== TRUE) {
            http_response_code(500);
            die('ZIPファイルの作成に失敗しました。');
        }
        
        // Add root files (files without folder_id)
        $rootFilesQuery = sprintf(
            "SELECT * FROM " . DB_PREFIX . "project_attachments WHERE project_id = %d AND folder_id IS NULL",
            $project_id
        );
        $rootFiles = $this->fetchAll($rootFilesQuery);
        
        foreach ($rootFiles as $file) {
            $filePath = '..' . $file['file_path'];
            if (file_exists($filePath)) {
                $zip->addFile($filePath, $file['original_name']);
            }
        }
        
        // Add all folders recursively
        $rootFoldersQuery = sprintf(
            "SELECT * FROM " . DB_PREFIX . "project_folders WHERE project_id = %d AND parent_folder_id IS NULL",
            $project_id
        );
        $rootFolders = $this->fetchAll($rootFoldersQuery);
        
        foreach ($rootFolders as $folder) {
            $this->addFolderToZip($zip, $folder['id'], $folder['name']);
        }
        
        $zip->close();
        
        // Check if zip file was created successfully
        if (!file_exists($zipFileName) || filesize($zipFileName) === 0) {
            http_response_code(500);
            die('ZIPファイルの作成に失敗しました。');
        }
        
        // Send zip file
        $encodedFileName = rawurlencode($project['name'] . '_attachments.zip');
        header('Content-Type: application/zip');
        header('Content-Length: ' . filesize($zipFileName));
        header('Content-Disposition: attachment; filename="' . $encodedFileName . '"; filename*=UTF-8\'\'' . $encodedFileName);
        header('Cache-Control: no-cache, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');
        
        // Clear output buffer
        if (ob_get_level()) {
            ob_end_clean();
        }
        
        // Output zip file
        readfile($zipFileName);
        
        // Delete temporary file
        @unlink($zipFileName);
        exit;
    }
    
    // Fallback method for project zip using shell command
    private function downloadProjectZipShell($project_id) {
        // Get project info
        $projectQuery = sprintf(
            "SELECT * FROM " . DB_PREFIX . "projects WHERE id = %d",
            $project_id
        );
        $project = $this->fetchOne($projectQuery);
        
        if (!$project) {
            http_response_code(404);
            die('プロジェクトが見つかりません。');
        }
        
        // Create temporary directory
        $tempDir = sys_get_temp_dir() . '/zip_' . uniqid();
        mkdir($tempDir, 0755, true);
        
        // Copy root files
        $rootFilesQuery = sprintf(
            "SELECT * FROM " . DB_PREFIX . "project_attachments WHERE project_id = %d AND folder_id IS NULL",
            $project_id
        );
        $rootFiles = $this->fetchAll($rootFilesQuery);
        
        foreach ($rootFiles as $file) {
            $filePath = '..' . $file['file_path'];
            if (file_exists($filePath)) {
                copy($filePath, $tempDir . '/' . $file['original_name']);
            }
        }
        
        // Copy all folders recursively
        $rootFoldersQuery = sprintf(
            "SELECT * FROM " . DB_PREFIX . "project_folders WHERE project_id = %d AND parent_folder_id IS NULL",
            $project_id
        );
        $rootFolders = $this->fetchAll($rootFoldersQuery);
        
        foreach ($rootFolders as $folder) {
            $this->copyFolderToTemp($tempDir, $folder['id'], $folder['name']);
        }
        
        // Create zip using shell command
        $zipFileName = sys_get_temp_dir() . '/project_' . $project_id . '_' . time() . '.zip';
        $command = "cd " . escapeshellarg($tempDir) . " && zip -r " . escapeshellarg($zipFileName) . " . 2>&1";
        $output = shell_exec($command);
        
        // Clean up temp directory
        $this->deleteDirectory($tempDir);
        
        if (!file_exists($zipFileName)) {
            http_response_code(500);
            die('ZIPファイルの作成に失敗しました。');
        }
        
        // Send zip file
        $encodedFileName = rawurlencode($project['name'] . '_attachments.zip');
        header('Content-Type: application/zip');
        header('Content-Length: ' . filesize($zipFileName));
        header('Content-Disposition: attachment; filename="' . $encodedFileName . '"; filename*=UTF-8\'\'' . $encodedFileName);
        header('Cache-Control: no-cache, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');
        
        // Clear output buffer
        if (ob_get_level()) {
            ob_end_clean();
        }
        
        // Output zip file
        readfile($zipFileName);
        
        // Delete temporary file
        @unlink($zipFileName);
        exit;
    }
    
    private function addFolderToZip($zip, $folder_id, $basePath = '') {
        // Get files in this folder
        $fileQuery = sprintf(
            "SELECT * FROM " . DB_PREFIX . "project_attachments WHERE folder_id = %d",
            $folder_id
        );
        $files = $this->fetchAll($fileQuery);
        
        foreach ($files as $file) {
            $filePath = '..' . $file['file_path'];
            if (file_exists($filePath)) {
                $zipPath = $basePath . '/' . $file['original_name'];
                $zip->addFile($filePath, $zipPath);
            }
        }
        
        // Get subfolders
        $subfolderQuery = sprintf(
            "SELECT * FROM " . DB_PREFIX . "project_folders WHERE parent_folder_id = %d",
            $folder_id
        );
        $subfolders = $this->fetchAll($subfolderQuery);
        
        foreach ($subfolders as $subfolder) {
            $subfolderPath = $basePath . '/' . $subfolder['name'];
            $this->addFolderToZip($zip, $subfolder['id'], $subfolderPath);
        }
    }
    
    // Fallback method using shell command if ZipArchive is not available
    private function downloadFolderZipShell($folder_id) {
        // Get folder info
        $folderQuery = sprintf(
            "SELECT f.*, p.name as project_name
             FROM " . DB_PREFIX . "project_folders f
             LEFT JOIN " . DB_PREFIX . "projects p ON f.project_id = p.id
             WHERE f.id = %d",
            $folder_id
        );
        $folder = $this->fetchOne($folderQuery);
        
        if (!$folder) {
            http_response_code(404);
            die('フォルダが見つかりません。');
        }
        
        // Create temporary directory
        $tempDir = sys_get_temp_dir() . '/zip_' . uniqid();
        mkdir($tempDir, 0755, true);
        
        // Copy files to temp directory
        $this->copyFolderToTemp($tempDir, $folder_id, $folder['name']);
        
        // Create zip using shell command
        $zipFileName = sys_get_temp_dir() . '/folder_' . $folder_id . '_' . time() . '.zip';
        $command = "cd " . escapeshellarg($tempDir) . " && zip -r " . escapeshellarg($zipFileName) . " . 2>&1";
        $output = shell_exec($command);
        
        // Clean up temp directory
        $this->deleteDirectory($tempDir);
        
        if (!file_exists($zipFileName)) {
            http_response_code(500);
            die('ZIPファイルの作成に失敗しました。');
        }
        
        // Send zip file
        $encodedFileName = rawurlencode($folder['name'] . '.zip');
        header('Content-Type: application/zip');
        header('Content-Length: ' . filesize($zipFileName));
        header('Content-Disposition: attachment; filename="' . $encodedFileName . '"; filename*=UTF-8\'\'' . $encodedFileName);
        header('Cache-Control: no-cache, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');
        
        // Clear output buffer
        if (ob_get_level()) {
            ob_end_clean();
        }
        
        // Output zip file
        readfile($zipFileName);
        
        // Delete temporary file
        @unlink($zipFileName);
        exit;
    }
    
    private function copyFolderToTemp($tempDir, $folder_id, $basePath) {
        $targetDir = $tempDir . '/' . $basePath;
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }
        
        // Get files in this folder
        $fileQuery = sprintf(
            "SELECT * FROM " . DB_PREFIX . "project_attachments WHERE folder_id = %d",
            $folder_id
        );
        $files = $this->fetchAll($fileQuery);
        
        foreach ($files as $file) {
            $filePath = '..' . $file['file_path'];
            if (file_exists($filePath)) {
                $targetPath = $targetDir . '/' . $file['original_name'];
                copy($filePath, $targetPath);
            }
        }
        
        // Get subfolders
        $subfolderQuery = sprintf(
            "SELECT * FROM " . DB_PREFIX . "project_folders WHERE parent_folder_id = %d",
            $folder_id
        );
        $subfolders = $this->fetchAll($subfolderQuery);
        
        foreach ($subfolders as $subfolder) {
            $this->copyFolderToTemp($tempDir, $subfolder['id'], $basePath . '/' . $subfolder['name']);
        }
    }
    
    private function deleteDirectory($dir) {
        if (!is_dir($dir)) {
            return;
        }
        
        $files = array_diff(scandir($dir), array('.', '..'));
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            if (is_dir($path)) {
                $this->deleteDirectory($path);
            } else {
                unlink($path);
            }
        }
        rmdir($dir);
    }
    
    private function serveSecureFile($forceDownload = true) {
        // Check if user is logged in
        if (!isset($_SESSION['userid']) || !$_SESSION['userid']) {
            http_response_code(401);
            die('認証が必要です。ログインしてください。');
        }
        
        $file_id = isset($_GET['file_id']) ? intval($_GET['file_id']) : 0;
        
        if (!$file_id) {
            http_response_code(400);
            die('ファイルIDが指定されていません。');
        }
        
        // Get file info from database
        $fileQuery = sprintf(
            "SELECT a.*, p.name as project_name 
             FROM " . DB_PREFIX . "project_attachments a
             LEFT JOIN " . DB_PREFIX . "projects p ON a.project_id = p.id
             WHERE a.id = %d",
            $file_id
        );
        $file = $this->fetchOne($fileQuery);
        
        if (!$file) {
            http_response_code(404);
            die('ファイルが見つかりません。');
        }
        
        // Check if user has permission to access this project
        // if (!$this->checkPermission($file['project_id'], $_SESSION['userid'])) {
        //     http_response_code(403);
        //     die('このファイルにアクセスする権限がありません。');
        // }
        
        // Convert URL path to filesystem path for checking
        $realFilePath = '..' . $file['file_path'];
        
        // Check if file exists on filesystem
        if (!file_exists($realFilePath)) {
            http_response_code(404);
            die('ファイルが見つかりません。');
        }
        
        // Update file array with real path for serving
        $file['real_file_path'] = $realFilePath;
        
        // Serve the file
        $this->serveFile($file, $forceDownload);
    }
    
    private function serveFile($file, $forceDownload = true) {
        // Get file info - use real_file_path if available, otherwise convert from URL path
        $filePath = isset($file['real_file_path']) ? $file['real_file_path'] : str_replace(ROOT, '../', $file['file_path']);
        $fileName = $file['original_name'];
        $fileSize = filesize($filePath);
        $mimeType = $file['mime_type'] ?: 'application/octet-stream';
        // mime_type was supplied by the uploader. Anything a browser would run as a page or
        // script (HTML, SVG, XML, JS) is sent as plain text so it cannot execute on this origin.
        if (preg_match('#html|svg|xml|javascript|ecmascript#i', $mimeType)) {
            $mimeType = 'text/plain';
        }
        header('X-Content-Type-Options: nosniff');

        // For text-based content, ensure UTF-8 charset so Japanese/Vietnamese display correctly
        $contentType = $mimeType;
        if (
            strpos($mimeType, 'text/') === 0 ||
            stripos($mimeType, 'html') !== false ||
            in_array($mimeType, ['application/json', 'application/javascript', 'application/xml'])
        ) {
            $contentType .= '; charset=UTF-8';
        }
        
        // Set headers
        header('Content-Type: ' . $contentType);
        header('Content-Length: ' . $fileSize);
        
        // Encode filename safely for Japanese characters
        $encodedFileName = rawurlencode($fileName);
        $dispositionType = $forceDownload ? 'attachment' : 'inline';
        header(
            sprintf(
                'Content-Disposition: %s; filename="%s"; filename*=UTF-8\'\'%s',
                $dispositionType,
                $encodedFileName,
                $encodedFileName
            )
        );
        
        header('Cache-Control: no-cache, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');
        
        // Clear output buffer
        if (ob_get_level()) {
            ob_end_clean();
        }
        
        // Output file
        readfile($filePath);
        exit;
    }

    // Main attachment page method - called by the controller
    function attachment($directory = null, $prefix = null, $filename = null, $type = '') {
        // If called with parameters, use parent method for file download
        if ($directory && $prefix && $filename) {
            return parent::attachment($directory, $prefix, $filename, $type);
        }
        
        // This method is called when accessing attachment.php
        // It just needs to exist to prevent the error
        // The actual functionality is handled by the Vue.js frontend
        return [];
    }

    // Cập nhật nội dung comment dự án
    function updateComment() {
        $comment_id = isset($_POST['comment_id']) ? intval($_POST['comment_id']) : 0;
        $content = isset($_POST['content']) ? $_POST['content'] : '';
        $user_id = isset($_POST['user_id']) ? $_POST['user_id'] : '';
        if (!$comment_id || !$user_id) {
            return ['success' => false, 'message' => 'Invalid parameters'];
        }
        // Lấy comment cũ
        $this->table = DB_PREFIX . 'comments';
        $comment = $this->fetchOne("SELECT * FROM " . DB_PREFIX . "comments WHERE id = $comment_id");
        if (!$comment) {
            $this->table = DB_PREFIX . 'projects';
            return ['success' => false, 'message' => 'Comment not found'];
        }
        // Chỉ cho phép sửa nếu là chủ comment hoặc admin
        if ($_SESSION['authority'] != 'administrator' && !in_array((string)$comment['user_id'], array((string)($_SESSION['id'] ?? '-'), (string)($_SESSION['userid'] ?? '-')), true)) {
            $this->table = DB_PREFIX . 'projects';
            return ['success' => false, 'message' => 'Permission denied'];
        }
        // Cập nhật nội dung
        $data = [
            'content' => $content,
            'updated_at' => date('Y-m-d H:i:s')
        ];
        $result = $this->query_update($data, ['id' => $comment_id]);
        $this->table = DB_PREFIX . 'projects';
        if ($result) {
            return ['success' => true, 'message' => 'Comment updated successfully'];
        } else {
            return ['success' => false, 'message' => 'Update failed'];
        }
    }

    // Xóa comment dự án
    function deleteComment() {
        $comment_id = isset($_POST['comment_id']) ? intval($_POST['comment_id']) : 0;
        $user_id = isset($_POST['user_id']) ? $_POST['user_id'] : '';
        if (!$comment_id || !$user_id) {
            return ['success' => false, 'message' => 'Invalid parameters'];
        }
        $this->table = DB_PREFIX . 'comments';
        $comment = $this->fetchOne("SELECT * FROM " . DB_PREFIX . "comments WHERE id = $comment_id");
        if (!$comment) {
            $this->table = DB_PREFIX . 'projects';
            return ['success' => false, 'message' => 'Comment not found'];
        }
        // Chỉ cho phép xóa nếu là chủ comment hoặc admin
        if ($_SESSION['authority'] != 'administrator' && !in_array((string)$comment['user_id'], array((string)($_SESSION['id'] ?? '-'), (string)($_SESSION['userid'] ?? '-')), true)) {
            $this->table = DB_PREFIX . 'projects';
            return ['success' => false, 'message' => 'Permission denied'];
        }
        $result = $this->query_delete(['id' => $comment_id]);
        $this->table = DB_PREFIX . 'projects';
        if ($result) {
            return ['success' => true, 'message' => 'Comment deleted successfully'];
        } else {
            return ['success' => false, 'message' => 'Delete failed'];
        }
    }

    function generateProjectNumber() {
        $department_id = isset($_GET['department_id']) ? intval($_GET['department_id']) : 0;
        $this->table = DB_PREFIX . 'projects';

        // Lấy 50 project_number mới nhất của phòng ban
        $query = "SELECT project_number FROM " . DB_PREFIX . "projects WHERE department_id = $department_id ORDER BY id DESC LIMIT 50";
        $result = $this->fetchAll($query);

        $prefix = '';
        if (!empty($result)) {
            // Lấy prefix là phần ký tự đầu tiên (không phải số) của project_number đầu tiên
            if (preg_match('/^([^0-9]*)/', $result[0]['project_number'], $matches)) {
                $prefix = $matches[1];
            }
        }

        $maxNumber = 0;
        foreach ($result as $row) {
            // Tìm số ở cuối project_number
            if (preg_match('/(\d+)\s*$/', $row['project_number'], $matches)) {
                $num = intval($matches[1]);
                if ($num > $maxNumber) {
                    $maxNumber = $num;
                }
            }
        }
        $nextNumber = $maxNumber + 1;
        // Format lại số, ví dụ: PRJ-001 hoặc chỉ 001 nếu không có prefix
        $project_number = $prefix . str_pad($nextNumber, 3, '0', STR_PAD_LEFT);
        return $project_number;
    }

    /**
     * Generate project_number for a child project based on parent_project.
     * Format: [parent_project.project_number]-01, -02, ...
     * @param int $parent_project_id
     * @return string
     */
    function generateProjectNumberForParent($parent_project_id) {
        $parent_project_id = intval($parent_project_id);
        if ($parent_project_id <= 0) {
            return 'P-01';
        }
        $parent = $this->fetchOne(sprintf(
            "SELECT project_number FROM " . DB_PREFIX . "parent_projects WHERE id = %d LIMIT 1",
            $parent_project_id
        ));
        $parent_number = isset($parent['project_number']) ? trim($parent['project_number']) : '';
        if ($parent_number === '') {
            return 'P-01';
        }
        $like_pattern = str_replace(array('%', '_'), array('\\%', '\\_'), $parent_number) . '-%';
        $this->table = DB_PREFIX . 'projects';
        $query = sprintf(
            "SELECT project_number FROM " . DB_PREFIX . "projects WHERE parent_project_id = %d AND project_number LIKE '%s'",
            $parent_project_id,
            $this->quote($like_pattern)
        );
        $result = $this->fetchAll($query);
        $maxNumber = 0;
        foreach ($result as $row) {
            if (!empty($row['project_number'])) {
                $suffix = substr($row['project_number'], strlen($parent_number) + 1);
                if (preg_match('/^(\d+)$/', trim($suffix), $matches)) {
                    $num = intval($matches[1]);
                    if ($num > $maxNumber) {
                        $maxNumber = $num;
                    }
                }
            }
        }
        $nextNumber = $maxNumber + 1;
        return $parent_number . '-' . str_pad($nextNumber, 2, '0', STR_PAD_LEFT);
    }

    /**
     * Normalize date/datetime from POST: if value is date-only (YYYY-MM-DD) append default time; else parse with strtotime.
     * Start date → 09:00, deadline/end date → 18:00.
     */
    private function normalize_datetime_with_default($value, $defaultTime) {
        $value = trim($value ?? '');
        if ($value === '') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return $value . ' ' . $defaultTime;
        }
        $ts = strtotime($value);
        return $ts !== false ? date('Y-m-d H:i', $ts) : null;
    }

    /**
     * Parse date input to datetime Y-m-d H:i:s (GMT+9 / Asia/Tokyo). Same logic as ParentProject::parse_request_date_to_datetime.
     * Supports: "Mon Jun 30 22:00:00 GMT+07:00 2025" (JS Date → JST), "2025/07/09" (Y/m/d), "7/9" (m/d), "07/09/2025" (m/d/Y).
     * @param string $defaultTime e.g. '09:00:00' for start_date, '18:00:00' for end/nouki
     */
    private function parse_date_to_datetime($input, $year, $defaultTime = '00:00:00') {
        $input = trim($input ?? '');
        if ($input === '') {
            return null;
        }
        if (stripos($input, 'GMT') !== false) {
            try {
                $dt = new \DateTime($input);
                $dt->setTimezone(new \DateTimeZone('Asia/Tokyo'));
                return $dt->format('Y-m-d H:i:s');
            } catch (\Exception $e) {
                // fall through to slash parsing
            }
        }
        $parts = preg_split('#\s*/\s*#', $input, -1, PREG_SPLIT_NO_EMPTY);
        if (count($parts) === 3) {
            $p0 = (int) $parts[0];
            $p1 = (int) $parts[1];
            $p2 = (int) $parts[2];
            if (strlen(trim($parts[0])) === 4) {
                $y = $p0;
                $m = $p1;
                $d = $p2;
            } elseif (strlen(trim($parts[2])) === 4) {
                $m = $p0;
                $d = $p1;
                $y = $p2;
            } else {
                $y = $p0;
                $m = $p1;
                $d = $p2;
                if ($y < 100) {
                    $y += 2000;
                }
            }
            if ($y < 100) {
                $y += 2000;
            }
            if ($m >= 1 && $m <= 12 && $d >= 1 && $d <= 31 && checkdate($m, $d, $y)) {
                return sprintf('%04d-%02d-%02d %s', $y, $m, $d, $defaultTime);
            }
        }
        if (count($parts) === 2) {
            $m = (int) $parts[0];
            $d = (int) $parts[1];
            $y = (int) $year;
            if ($m >= 1 && $m <= 12 && $d >= 1 && $d <= 31 && checkdate($m, $d, $y)) {
                return sprintf('%04d-%02d-%02d %s', $y, $m, $d, $defaultTime);
            }
        }
        return null;
    }

    /**
     * Find project by name, customer_id, project_order_type. Returns row with id or null.
     */
    function get_by_name_customer_order_type($name, $customer_id, $project_order_type, $end_date) {
        $name = trim($name ?? '');
        $customer_id = intval($customer_id);
        $project_order_type = trim($project_order_type ?? '');
        if ($name === '') {
            return null;
        }
        $query = sprintf(
            "SELECT id FROM %s WHERE TRIM(name) = '%s'",
            $this->table,
            $this->quote($name),
            $customer_id,
            $this->quote($project_order_type)
        );
        if ($end_date !== null) {
            $query .= sprintf(
                " AND end_date = '%s'",
                $this->quote($end_date)
            );
        }
        $query .= " LIMIT 1";
        return $this->fetchOne($query);
    }

    /**
     * Public API (no login): insert or update child project.
     * Params: parent_project_id, name, status (default completed), start_date, end_date, tantou (CAILY), caily_nouki, guis_nouki, created_by (admin), progress, project_order_type, department_id (default 5), customer_id.
     * If name + customer_id + project_order_type exists then update, else insert. On insert generate project_number via generateProjectNumberForParent(parent_project_id).
     */
    function upsert_project_public($params) {
        $hash = array('status' => 'error', 'message_code' => '', 'id' => null);
        $name = isset($params['name']) ? trim($params['name']) : '';
        $customer_id = isset($params['customer_id']) ? intval($params['customer_id']) : 0;
        $project_order_type = isset($params['project_order_type']) ? trim($params['project_order_type']) : '';
        if ($name === '') {
            $hash['message_code'] = 'name is required';
            return $hash;
        }
        $parent_project_id = isset($params['parent_project_id']) ? intval($params['parent_project_id']) : 0;
        if ($parent_project_id <= 0) {
            $hash['message_code'] = 'parent_project_id is required';
            return $hash;
        }
       
        $status = isset($params['status']) && trim($params['status'] ?? '') !== '' ? trim($params['status']) : 'completed';
        $department_id = isset($params['department_id']) && $params['department_id'] !== '' && $params['department_id'] !== null
            ? intval($params['department_id']) : 5;
        $progress = isset($params['progress']) && $params['progress'] !== '' && $params['progress'] !== null
            ? intval($params['progress']) : 0;
        $tantou = (isset($params['tantou']) && in_array(trim($params['tantou']), ['CAILY', 'GUIS'], true)) ? trim($params['tantou']) : 'CAILY';
        $created_by = 'admin';
        $amount = (isset($params['amount']) && $params['amount'] !== '' && $params['amount'] !== null)
            ? floatval($params['amount']) : 0;
        $invoice_amount = (isset($params['invoice_amount']) && $params['invoice_amount'] !== '' && $params['invoice_amount'] !== null)
            ? floatval($params['invoice_amount']) : 0;
        $description = isset($params['description']) ? trim($params['description']) : '';
        $teams = isset($params['teams']) ? trim($params['teams']) : '';
        $custom_fields = isset($params['custom_fields']) ? trim($params['custom_fields']) : '';
        if ($custom_fields !== '') {
            $decoded = json_decode($custom_fields, true);
            if (!is_array($decoded)) {
                $custom_fields = '';
            } else {
                $custom_fields = json_encode($decoded, JSON_UNESCAPED_UNICODE);
            }
        }
        $year = date('Y');

       
        $start_date = $this->parse_date_to_datetime(isset($params['start_date']) ? $params['start_date'] : '', $year, '09:00:00');
        $end_date = $this->parse_date_to_datetime(isset($params['end_date']) ? $params['end_date'] : '', $year, '18:00:00');
        $caily_nouki = $this->parse_date_to_datetime(isset($params['caily_nouki']) ? $params['caily_nouki'] : '', $year, '18:00:00');
        $guis_nouki = $this->parse_date_to_datetime(isset($params['guis_nouki']) ? $params['guis_nouki'] : '', $year, '18:00:00');
       
       
        //$existing = $this->get_by_name_customer_order_type($name, $customer_id, $project_order_type, $end_date);
        
        
        // if ($existing && !empty($existing['id'])) {
        //     $data = array(
        //         'name' => $name,
        //         'description' => $description,
        //         'status' => $status,
        //         'tantou' => $tantou,
        //         'progress' => $status == 'completed' ? 100 : $progress,
        //         'project_order_type' => $project_order_type,
        //         'department_id' => $department_id,
        //         'amount' => $amount,
        //         'updated_by' => $created_by,
        //         'teams' => $teams,
        //         'custom_fields' => $custom_fields,
        //         'invoice_amount' => $invoice_amount,
        //         'updated_at' => date('Y-m-d H:i:s'),
        //     );
        //     if ($custom_fields !== '') {
        //         $data['custom_fields'] = $custom_fields;
        //     }
        //     if ($parent_project_id > 0) {
        //         $data['parent_project_id'] = $parent_project_id;
        //     }
        //     if ($customer_id > 0) {
        //         $data['customer_id'] = $customer_id;
        //     }
        //     if ($start_date !== null) {
        //         $data['start_date'] = $start_date;
        //     }
        //     if ($end_date !== null) {
        //         $data['end_date'] = $end_date;
        //     }
        //     if ($caily_nouki !== null) {
        //         $data['caily_nouki'] = $caily_nouki;
        //     }
        //     if ($guis_nouki !== null) {
        //         $data['guis_nouki'] = $guis_nouki;
        //     }
        //     $result = $this->query_update($data, array('id' => $existing['id']));
        //     if ($result) {
        //         $hash['status'] = 'success';
        //         $hash['message_code'] = 'updated';
        //         $hash['id'] = (int) $existing['id'];
        //     } else {
        //         $hash['message_code'] = 'update failed';
        //     }
        //     return $hash;
        // }
        $project_number = $this->generateProjectNumberForParent($parent_project_id);
        $data = array(
            'project_number' => $project_number,
            'name' => $name,
            'description' => $description,
            'status' => $status,
            'priority' => 'medium',
            'department_id' => $department_id,
            'progress' => $status == 'completed' ? 100 : $progress,
            'project_order_type' => $project_order_type,
            'tantou' => $tantou,
            'created_by' => $created_by,
            'created_at' => date('Y-m-d H:i:s'),
            'is_kadai' => 0,
            'amount' => $amount,
            'estimate_status' => '未発行',
            'invoice_status' => '未発行',
            'payment_status' => '未入金',
            'teams' => $teams,
            'invoice_amount' => $invoice_amount,
        );
        if ($custom_fields !== '') {
            $data['custom_fields'] = $custom_fields;
        }
        if ($parent_project_id > 0) {
            $data['parent_project_id'] = $parent_project_id;
        }
        if ($customer_id > 0) {
            $data['customer_id'] = $customer_id;
        }
        if ($start_date !== null) {
            $data['start_date'] = $start_date;
        }
        if ($end_date !== null) {
            $data['end_date'] = $end_date;
        }
        if ($caily_nouki !== null) {
            $data['caily_nouki'] = $caily_nouki;
        }
        if ($guis_nouki !== null) {
            $data['guis_nouki'] = $guis_nouki;
        }
        $new_id = $this->query_insert($data);
        if ($new_id) {
            $hash['status'] = 'success';
            $hash['message_code'] = 'created';
            $hash['id'] = (int) $new_id;
            $this->ensureParentRequestsIncludeChildDepartment($parent_project_id, $department_id);
        } else {
            $hash['message_code'] = 'insert failed';
        }
        return $hash;
    }

    /**
     * When a child project department is not yet in the building 依頼 list, add it.
     */
    private function ensureParentRequestsIncludeChildDepartment($parentProjectId, $departmentId) {
        $parentProjectId = intval($parentProjectId);
        $departmentId = intval($departmentId);
        if ($parentProjectId <= 0 || $departmentId <= 0) {
            return;
        }
        try {
            if (!class_exists('ParentProject')) {
                require_once __DIR__ . '/parentproject.php';
            }
            $parentModel = new ParentProject();
            $parentModel->ensureRequestTypeForDepartment($parentProjectId, $departmentId);
        } catch (Exception $e) {
            error_log('ensureParentRequestsIncludeChildDepartment: ' . $e->getMessage());
        }
    }

    /**
     * 受注形態 (comma-separated tags) is a 新規 order: has 新規 and no 修正 tag
     * (same rule as the list filter 新規・実施図, without 実施図 which 省エネ does not use).
     */
    private static function isNewProjectOrderType($orderType) {
        $tags = array_filter(array_map('trim', explode(',', (string) $orderType)), 'strlen');
        return in_array('新規', $tags, true) && !in_array('修正', $tags, true);
    }

    /**
     * Tạo 2 task mặc định (+ bản vẽ đồng bộ) khi tạo dự án con.
     */
    private function createChildProjectDefaultTasks($project_id, $data) {
        if (empty($data['parent_project_id']) || (int) $data['parent_project_id'] <= 0) {
            return;
        }

        $amount = isset($data['amount']) ? floatval($data['amount']) : 0;
        $createdBy = $this->resolveProjectCreatorUserId($data);

        if ($createdBy > 0) {
            $this->addMember($project_id, $createdBy, null, 'member', false);
        }

        // 省エネ: default tasks only for a 新規 order (受注形態); 修正 etc. add them by hand when needed
        $departmentId = isset($data['department_id']) ? intval($data['department_id']) : 0;
        if ($this->isEnergyDepartmentById($departmentId)
            && !self::isNewProjectOrderType(isset($data['project_order_type']) ? $data['project_order_type'] : '')) {
            return;
        }

        if (!class_exists('Task')) {
            require_once __DIR__ . '/task.php';
        }
        $guisReceiverUserId = $this->resolveChildProjectGuisReceiverUserId($data);
        $taskModel = new Task();
        $taskModel->createDefaultTasksForProject($project_id, array(
            'amount' => $amount,
            'created_by' => $createdBy,
            'guis_receiver_user_id' => $guisReceiverUserId,
            'department_id' => isset($data['department_id']) ? intval($data['department_id']) : 0,
        ));
    }

    /**
     * Resolve GUIS 受付者 numeric user id for child project (own guis_receiver or parent building).
     */
    private function resolveChildProjectGuisReceiverUserId($data, $projectId = 0) {
        $guisReceiverUserid = '';
        if (is_array($data) && !empty($data['guis_receiver'])) {
            $guisReceiverUserid = trim((string) $data['guis_receiver']);
        }

        if ($guisReceiverUserid === '' && intval($projectId) > 0) {
            return $this->resolveChildProjectGuisReceiverUserIdFromDb($projectId);
        }

        if ($guisReceiverUserid === '' && is_array($data) && !empty($data['parent_project_id'])) {
            $parentId = intval($data['parent_project_id']);
            $parent = $this->fetchOne(sprintf(
                "SELECT guis_receiver FROM %sparent_projects WHERE id = %d LIMIT 1",
                DB_PREFIX,
                $parentId
            ));
            if ($parent && !empty($parent['guis_receiver'])) {
                $guisReceiverUserid = trim((string) $parent['guis_receiver']);
            }
        }

        return $this->resolveUseridToNumericId($guisReceiverUserid);
    }

    /**
     * Resolve GUIS 受付者 numeric user id for a project (project or parent building).
     */
    function getGuisReceiverNumericUserId($projectId) {
        return $this->resolveChildProjectGuisReceiverUserIdFromDb(intval($projectId));
    }

    private function resolveChildProjectGuisReceiverUserIdFromDb($projectId) {
        $projectId = intval($projectId);
        if ($projectId <= 0) {
            return 0;
        }
        $row = $this->fetchOne(sprintf(
            "SELECT p.guis_receiver, pp.guis_receiver AS parent_guis_receiver
             FROM %sprojects p
             LEFT JOIN %sparent_projects pp ON pp.id = p.parent_project_id
             WHERE p.id = %d LIMIT 1",
            DB_PREFIX,
            DB_PREFIX,
            $projectId
        ));
        if (!$row) {
            return 0;
        }
        $guisReceiverUserid = '';
        if (!empty($row['guis_receiver'])) {
            $guisReceiverUserid = trim((string) $row['guis_receiver']);
        } elseif (!empty($row['parent_guis_receiver'])) {
            $guisReceiverUserid = trim((string) $row['parent_guis_receiver']);
        }
        return $this->resolveUseridToNumericId($guisReceiverUserid);
    }

    private function syncChildProjectDefaultContactTaskGuisAssignee($projectId) {
        $guisUserId = $this->resolveChildProjectGuisReceiverUserIdFromDb($projectId);
        if ($guisUserId <= 0) {
            return;
        }
        if (!class_exists('Task')) {
            require_once __DIR__ . '/task.php';
        }
        $taskModel = new Task();
        $taskModel->assignDefaultContactTaskToUser($projectId, $guisUserId);
    }

    private function resolveUseridToNumericId($userid) {
        $userid = trim((string) $userid);
        if ($userid === '') {
            return 0;
        }
        $user = $this->fetchOne(sprintf(
            "SELECT id FROM %suser WHERE userid = '%s' LIMIT 1",
            DB_PREFIX,
            $this->quote($userid)
        ));
        return ($user && !empty($user['id'])) ? intval($user['id']) : 0;
    }

    /**
     * Resolve numeric user id of the child project creator (projects.created_by stores userid string).
     */
    private function resolveProjectCreatorUserId($data = null) {
        if (isset($_SESSION['id']) && intval($_SESSION['id']) > 0) {
            return intval($_SESSION['id']);
        }
        if (isset($_SESSION['user_id']) && intval($_SESSION['user_id']) > 0) {
            return intval($_SESSION['user_id']);
        }

        $userid = '';
        if (is_array($data) && !empty($data['created_by'])) {
            $userid = trim((string) $data['created_by']);
        } elseif (isset($_SESSION['userid'])) {
            $userid = trim((string) $_SESSION['userid']);
        }

        if ($userid === '') {
            return 0;
        }

        $user = $this->fetchOne(sprintf(
            "SELECT id FROM %suser WHERE userid = '%s' LIMIT 1",
            DB_PREFIX,
            $this->quote($userid)
        ));
        if ($user && !empty($user['id'])) {
            return intval($user['id']);
        }

        return 0;
    }

    /**
     * Lấy thống kê dự án cho dashboard
     */
    function getDashboardStats() {
        // Company-wide amounts: administrators only
        if (($_SESSION['authority'] ?? '') !== 'administrator') {
            return $this->forbiddenResponse();
        }
        try {
            $user_id = $_SESSION['id'];
            $is_admin = $_SESSION['authority'] == 'administrator';
            $selected_department = isset($_GET['department_id']) ? intval($_GET['department_id']) : 0;
            
            // Base where clause for permissions
            $permissionWhere = "";
            // if (!$is_admin) {
            //     $permissionWhere = sprintf(
            //         " AND (p.created_by = %d OR EXISTS (
            //             SELECT 1 FROM " . DB_PREFIX . "project_members pm 
            //             WHERE pm.project_id = p.id AND pm.user_id = %d
            //         ))",
            //         $user_id,
            //         $user_id
            //     );
            // }

            // Add department filter if specified
            $departmentWhere = "";
            if ($selected_department > 0) {
                $departmentWhere = sprintf(" AND p.department_id = %d", $selected_department);
            }

            $stats = [];

            // 1. Thống kê tổng quan (không filter theo tháng)
            $totalQuery = "SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN p.status NOT IN ('completed', 'cancelled', 'deleted') THEN 1 ELSE 0 END) as active,
                SUM(CASE WHEN p.status = 'completed' THEN 1 ELSE 0 END) as completed,
                SUM(CASE WHEN p.status IN ('paused', 'cancelled') THEN 1 ELSE 0 END) as inactive
                FROM {$this->table} p 
                WHERE p.status != 'deleted' $permissionWhere $departmentWhere";
            $overview = $this->fetchOne($totalQuery);
            $stats['overview'] = $overview;

            // 2. Thống kê theo phòng ban (không filter theo tháng)
            $departmentQuery = "SELECT 
                d.name as department_name,
                d.id as department_id,
                COUNT(*) as count
                FROM {$this->table} p 
                LEFT JOIN " . DB_PREFIX . "departments d ON p.department_id = d.id
                WHERE p.status != 'deleted' $permissionWhere $departmentWhere
                GROUP BY p.department_id, d.name, d.id
                ORDER BY count DESC";
            $departmentStats = $this->fetchAll($departmentQuery);
            $stats['by_department'] = $departmentStats;

            // 3. Dự án mới tạo trong tháng hiện tại
            $currentMonth = date('Y-m');
            $newThisMonthQuery = "SELECT COUNT(*) as count
                FROM {$this->table} p 
                WHERE DATE_FORMAT(p.created_at, '%Y-%m') = '$currentMonth'
                AND p.status != 'deleted' $permissionWhere $departmentWhere";
            $newThisMonth = $this->fetchOne($newThisMonthQuery);
            $stats['new_this_month'] = $newThisMonth['count'];

            // 4. Thống kê tài chính theo tháng cho từng phòng ban
            $financialQuery = "SELECT 
                d.name as department_name,
                d.id as department_id,
                DATE_FORMAT(p.created_at, '%Y-%m') as month,
                SUM(p.amount) as total_amount,
                SUM(CASE WHEN p.estimate_status = '未発行' THEN p.amount ELSE 0 END) as pending_estimates,
                SUM(CASE WHEN p.invoice_status = '未発行' THEN p.amount ELSE 0 END) as pending_invoices,
                COUNT(*) as project_count
                FROM {$this->table} p 
                LEFT JOIN " . DB_PREFIX . "departments d ON p.department_id = d.id
                WHERE p.status != 'deleted' $permissionWhere $departmentWhere
                AND p.amount > 0
                GROUP BY p.department_id, d.name, d.id, DATE_FORMAT(p.created_at, '%Y-%m')
                ORDER BY d.name, month DESC";
            $financial = $this->fetchAll($financialQuery);
            
            $stats['financial_by_department'] = $financial;

            // 5. Tổng thống kê tài chính
            $totalFinancialQuery = "SELECT 
                SUM(p.amount) as total_amount,
                SUM(CASE WHEN p.estimate_status = '未発行' THEN p.amount ELSE 0 END) as pending_estimates,
                SUM(CASE WHEN p.invoice_status = '未発行' THEN p.amount ELSE 0 END) as pending_invoices
                FROM {$this->table} p 
                WHERE p.status != 'deleted' $permissionWhere $departmentWhere";
            $totalFinancial = $this->fetchOne($totalFinancialQuery);
            $stats['total_financial'] = $totalFinancial;

            // 6. Thống kê theo tháng (lấy dữ liệu thực tế có sẵn)
            $monthlyStatsQuery = "SELECT 
                DATE_FORMAT(p.created_at, '%Y-%m') as month,
                COUNT(*) as total_projects,
                SUM(CASE WHEN p.status NOT IN ('completed', 'cancelled', 'deleted', 'paused') THEN 1 ELSE 0 END) as active_projects,
                SUM(CASE WHEN p.status = 'completed' THEN 1 ELSE 0 END) as completed_projects,
                SUM(p.amount) as total_amount
                FROM {$this->table} p 
                WHERE p.status != 'deleted' $permissionWhere $departmentWhere
                GROUP BY DATE_FORMAT(p.created_at, '%Y-%m')
                ORDER BY month DESC
                LIMIT 12";
            $monthlyStats = $this->fetchAll($monthlyStatsQuery);
            
            // Đảo ngược thứ tự để hiển thị từ cũ đến mới
            $monthlyStats = array_reverse($monthlyStats);
            
            $stats['monthly_stats'] = $monthlyStats;

            // 7. Danh sách các tháng có dữ liệu
            $monthsQuery = "SELECT DISTINCT 
                DATE_FORMAT(p.created_at, '%Y-%m') as month,
                DATE_FORMAT(p.created_at, '%Y年%m月') as month_label
                FROM {$this->table} p 
                WHERE p.status != 'deleted' $permissionWhere $departmentWhere
                ORDER BY month DESC
                LIMIT 24";
            $availableMonths = $this->fetchAll($monthsQuery);
            $stats['available_months'] = $availableMonths;

            return $stats;
        } catch (Exception $e) {
            error_log('Error in getDashboardStats: ' . $e->getMessage());
            return [
                'error' => $e->getMessage(),
                'overview' => ['total' => 0, 'active' => 0, 'completed' => 0, 'inactive' => 0],
                'by_department' => [],
                'new_this_month' => 0,
                'financial_by_department' => [],
                'total_financial' => ['total_amount' => 0, 'pending_estimates' => 0, 'pending_invoices' => 0],
                'monthly_stats' => [],
                'available_months' => []
            ];
        }
    }

    /**
     * Update project amount
     * @param array $params Array containing 'id' and 'amount'
     * @return array Status response
     */
    function updateAmount($params = null) {
        try {
            // Get parameters
            $id = isset($_POST['id']) ? intval($_POST['id']) : (isset($params['id']) ? intval($params['id']) : 0);
            $amount = isset($_POST['amount']) ? floatval($_POST['amount']) : (isset($params['amount']) ? floatval($params['amount']) : 0);
            
            // Validate input
            if (!$id) {
                return ['status' => 'error', 'message' => 'Project ID is required'];
            }
            
            if ($amount < 0) {
                return ['status' => 'error', 'message' => 'Amount cannot be negative'];
            }
            if (!$this->canUserEditBusinessDocuments($id)) {
                return $this->forbiddenResponse();
            }

            // Check if project exists
            $existingProject = $this->getById($id);
            if (!$existingProject) {
                return ['status' => 'error', 'message' => 'Project not found'];
            }
            $existingItems = $this->getPaymentItemsForProject($existingProject);
            $closedCheck = $this->checkClosedMonthLines(
                $existingProject,
                $existingItems,
                $this->linesAfterLegacyPost($existingProject, $existingItems, ['amount' => $amount])
            );
            if (!$closedCheck['ok']) {
                return ['status' => 'error', 'error' => $closedCheck['error'], 'message' => $closedCheck['error']];
            }
            
            // Prepare update data
            $data = array(
                'amount' => $amount,
                'updated_at' => date('Y-m-d H:i:s'),
                'updated_by' => $_SESSION['userid']
            );
            
            // Perform update. amount belongs to the 決済情報 form: bump payment_version so a
            // payment form opened earlier cannot overwrite it.
            $result = $this->query_update_versioned($data, ['id' => $id], null, 'payment_version');

            if ($result) {
                return [
                    'status' => 'success',
                    'message' => 'Project amount updated successfully',
                    'payment_version' => $this->fetchRowVersion($id, 'payment_version'),
                    'data' => [
                        'id' => $id,
                        'amount' => $amount,
                        'updated_at' => $data['updated_at']
                    ]
                ];
            } else {
                return ['status' => 'error', 'message' => 'Failed to update project amount'];
            }
            
        } catch (Exception $e) {
            error_log('Error in updateAmount: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Database error: ' . $e->getMessage()];
        }
    }

    /**
     * Confirm a kadai project (change is_kadai from 1 to 0)
     * @param array $params Array containing 'id'
     * @return array Status response
     */
    function confirm($params = null) {
        try {
            // Get parameters
            $id = isset($_POST['id']) ? intval($_POST['id']) : (isset($params['id']) ? intval($params['id']) : 0);
            
            // Validate input
            if (!$id) {
                return ['status' => 'error', 'message' => 'ID is required'];
            }
            if (!$this->canUserQuickEditProject($id)) {
                return $this->forbiddenResponse();
            }

            // Check if project exists
            $existingProject = $this->getById($id);
            if (!$existingProject) {
                return ['status' => 'error', 'message' => 'Project not found'];
            }
            
            // Check if project is currently a kadai project
            if ($existingProject['is_kadai'] != 1) {
                return ['status' => 'error', 'message' => 'This project is not a kadai project'];
            }
            
            // Prepare update data
            $data = array(
                'is_kadai' => 0,
                'updated_at' => date('Y-m-d H:i:s'),
                'updated_by' => $_SESSION['userid']
            );
            
            // Perform update
            $result = $this->query_update($data, ['id' => $id]);
            
            if ($result) {
                // Log the confirm action
                $this->logProjectAction($id, 'confirmed', '案件承認', '', '');
                
                return [
                    'status' => 'success', 
                    'message' => 'Project confirmed successfully',
                    'data' => [
                        'id' => $id,
                        'is_kadai' => 0,
                        'updated_at' => $data['updated_at']
                    ]
                ];
            } else {
                return ['status' => 'error', 'message' => 'Failed to confirm project'];
            }
            
        } catch (Exception $e) {
            error_log('Error in confirm: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Database error: ' . $e->getMessage()];
        }
    }

    /**
     * Get quotation status for a project
     * @param int $project_id The project ID
     * @return string The quotation status
     */
    function getQuotationStatus($project_id) {
        try {
            $query = sprintf(
                "SELECT q.status 
                 FROM " . DB_PREFIX . "quotations q 
                 WHERE FIND_IN_SET(%d, q.selected_child_project_ids) > 0 
                 AND q.status NOT IN ('キャンセル', '却下')
                 ORDER BY 
                    CASE q.status 
                        WHEN '承認済み' THEN 1
                        WHEN '発行済み' THEN 2 
                        WHEN '調整' THEN 3
                        WHEN '下書き' THEN 4
                        ELSE 5
                    END ASC,
                    q.updated_at DESC
                 LIMIT 1",
                intval($project_id)
            );
            
            $result = $this->fetchOne($query);
            
            if ($result && !empty($result['status'])) {
                return $result['status'];
            }
            
            return '未発行';
            
        } catch (Exception $e) {
            error_log('Error getting quotation status: ' . $e->getMessage());
            return '未発行';
        }
    }

    /**
     * Command palette: quick search child projects (id, name, customer).
     */
    function paletteSearch() {
        if (empty($_SESSION['show_project'])) {
            return [];
        }
        $q = $this->getPaletteSearchQuery();
        if ($q === '') {
            return [];
        }
        $whereArr = ["p.status != 'deleted'"];
        $searchWhere = $this->buildPaletteSearchWhere($q, [
            'p.name',
            'CAST(p.id AS CHAR)',
            'pc.company_name',
            'pc.branch',
            'pc.name',
            'pp_c.company_name',
            'pp_c.branch',
            'pp_c.name',
            'pp.construction_number',
            'pp.company_name',
            'pp.branch_name',
        ], 'p.id');
        if ($searchWhere !== '') {
            $whereArr[] = $searchWhere;
        }
        $where = 'WHERE ' . implode(' AND ', $whereArr);
        $customerJoin = $this->getProjectListCustomerJoinSql();
        $query = sprintf(
            "SELECT p.id, p.name, p.project_number, p.project_order_type,
                    %s AS company_name,
                    %s AS branch_name,
                    pp.construction_number as parent_construction_number
             FROM %sprojects p
             LEFT JOIN %sparent_projects pp ON p.parent_project_id = pp.id
             %s
             %s
             ORDER BY p.updated_at DESC
             LIMIT 10",
            $this->sqlEffectiveCompanyName(),
            $this->sqlEffectiveBranchName(),
            DB_PREFIX,
            DB_PREFIX,
            $customerJoin,
            $where
        );
        return $this->fetchAll($query);
    }

    /**
     * Public API: insert a row into groupware_project_notes (no login).
     * Content may be HTML (from Apps Script rich text) or plain text (auto nl2br).
     */
    function add_note_public($params) {
        $hash = array('status' => 'error', 'message_code' => '', 'id' => null);

        $project_id = isset($params['project_id']) ? intval($params['project_id']) : 0;
        if ($project_id <= 0) {
            $hash['message_code'] = 'project_id is required';
            return $hash;
        }

        $content = isset($params['content']) ? trim((string)$params['content']) : '';
        if ($content === '') {
            $hash['message_code'] = 'content is required';
            return $hash;
        }

        $existing = $this->fetchOne(
            'SELECT id FROM ' . DB_PREFIX . 'projects WHERE id = ' . $project_id . ' LIMIT 1'
        );
        if (!$existing || empty($existing['id'])) {
            $hash['message_code'] = 'project not found';
            return $hash;
        }

        // Plain text: escape + keep line breaks as <br>. HTML (rich text) is stored as-is for Quill/v-html.
        $plainOnly = (strip_tags($content) === $content);
        if ($plainOnly) {
            $content = nl2br(htmlspecialchars($content, ENT_QUOTES, 'UTF-8'), false);
        }

        $title = 'メモ';

        $user_id = isset($params['user_id']) ? trim((string)$params['user_id']) : '';
        if ($user_id === '') {
            $user_id = 'admin';
        }

        $is_important = isset($params['is_important']) && $params['is_important'] !== ''
            ? intval($params['is_important']) : 0;
        $needs_confirmation = isset($params['needs_confirmation']) && $params['needs_confirmation'] !== ''
            ? intval($params['needs_confirmation']) : 0;
        $display_column = isset($params['display_column']) ? trim((string)$params['display_column']) : '';
        $label = isset($params['label']) ? trim((string)$params['label']) : '';
        if (mb_strlen($label) > 100) {
            $label = mb_substr($label, 0, 100);
        }
        $now = date('Y-m-d H:i:s');

        require_once('projectnote.php');
        $noteModel = new ProjectNote();
        $noteModel->connect();
        $new_id = $noteModel->query_insert(array(
            'project_id' => $project_id,
            'user_id' => $user_id,
            'title' => $title,
            'content' => $content,
            'is_important' => $is_important ? 1 : 0,
            'needs_confirmation' => 2,
            'display_column' => $display_column,
            'label' => $label,
            'created_at' => $now,
            'updated_at' => $now,
        ));
        $noteModel->close();

        if ($new_id) {
            $hash['status'] = 'success';
            $hash['message_code'] = 'created';
            $hash['id'] = (int)$new_id;
            return $hash;
        }

        $hash['message_code'] = 'failed to create note';
        return $hash;
    }


}

?>
