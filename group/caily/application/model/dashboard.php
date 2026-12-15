<?php

/**
 * Home page (index.php): read-only work summary of the signed-in user.
 * Spec: docs/superpowers/specs/2026-12-15-home-dashboard-design.md
 */
class Dashboard extends ApplicationModel {

    const ROWS = 5;
    const DUE_SOON_DAYS = 7;
    const ISSUES_PER_PAGE = 20;
    const ISSUE_TYPES = array('unassigned', 'overdue', 'undated', 'unquoted', 'uninvoiced');
    /** Projects that are no longer, or not yet, being worked on. */
    const INACTIVE_STATUSES = "'completed','cancelled','draft','paused','deleted'";
    const CLOSED_TASK_STATUSES = "'completed','cancelled'";

    private $now;
    private $today;
    private $mainDepartments = null;
    /** Main departments where the user may see 見積/請求 (業務担当). */
    private $directorDepartments = array();
    /** Main department ids by the dates that make up their project deadline, see deadlineSql(). */
    private $deadlineRules = array('end_date' => array(), 'earliest' => array(), 'caily_nouki' => array());

    function __construct() {
        $this->table = DB_PREFIX . 'projects';
        $this->schema = array();
        // PHP runs in Asia/Tokyo (application/loader.php); the DB server clock may not.
        $this->now = date('Y-m-d H:i:s');
        $this->today = substr($this->now, 0, 10);
        $this->connect();
    }

    /** Tasks and deadlines of the current user, plus department counts for those who manage one. */
    function summary() {
        if (!$this->canViewWork()) {
            return array('can_view_projects' => 0);
        }
        $department = array();
        foreach (self::ISSUE_TYPES as $type) {
            $ids = $this->issueDepartmentIds($type);
            if (!empty($ids)) {
                $row = $this->fetchOne('SELECT COUNT(*) AS c ' . $this->issueFromSql($type, $ids));
                $department[$type] = intval($row['c'] ?? 0);
            }
        }
        $result = array(
            'can_view_projects' => 1,
            'tasks' => $this->myTasks(),
            'deadlines' => $this->myDeadlines(),
            'can_view_department' => empty($department) ? 0 : 1,
        );
        if (!empty($department)) {
            $result['department'] = $department;
        }
        return $result;
    }

    /** Rows behind one department count: type = one of ISSUE_TYPES, page from 1. */
    function issues() {
        $type = isset($_GET['type']) && is_string($_GET['type']) ? $_GET['type'] : '';
        if (!in_array($type, self::ISSUE_TYPES, true)) {
            return array('http_status' => 400, 'status' => 'error', 'error' => 'Invalid type');
        }
        $departments = $this->canViewWork() ? $this->issueDepartmentIds($type) : array();
        if (isset($_GET['department_id']) && $_GET['department_id'] !== '') {
            $departments = array_values(array_intersect($departments, array(intval($_GET['department_id']))));
        }
        if (empty($departments)) {
            return array('http_status' => 403, 'status' => 'error', 'error' => '権限がありません。');
        }

        $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
        $from = $this->issueFromSql($type, $departments);
        $count = $this->fetchOne('SELECT COUNT(*) AS c ' . $from);

        $deadline = $this->deadlineSql();
        if ($type === 'unassigned') {
            $fields = 't.id AS task_id, t.title AS task_title, t.due_date AS due';
            $order = 't.due_date IS NULL, t.due_date, t.id';
        } elseif ($type === 'unquoted') {
            $fields = 'p.created_at AS due';
            $order = 'p.created_at, p.id';
        } elseif ($type === 'uninvoiced') {
            $fields = 'p.estimate_date AS due';
            $order = 'p.estimate_date IS NULL, p.estimate_date, p.id';
        } else {
            $fields = $type === 'overdue' ? $deadline . ' AS due, ' . $this->deadlineKindSql() . ' AS kind' : 'NULL AS due';
            $order = $type === 'overdue' ? $deadline . ', p.id' : 'p.id DESC';
        }
        $rows = $this->fetchLimit(
            'SELECT p.id AS project_id, p.name AS project_name, COALESCE(p.progress, 0) AS progress, pp.construction_number, d.name AS department_name, ' . $fields . ' '
            . $from . ' ORDER BY ' . $order,
            ($page - 1) * self::ISSUES_PER_PAGE,
            self::ISSUES_PER_PAGE
        );
        $this->attachMembers($rows);
        $this->attachDetails($rows);
        return array(
            'total' => intval($count['c'] ?? 0),
            'page' => $page,
            'per_page' => self::ISSUES_PER_PAGE,
            'items' => $rows,
        );
    }

    /** Task and project sections are only for users who belong to a department. */
    function canViewWork() {
        return !empty($_SESSION['id'])
            && (string)($_SESSION['show_project'] ?? '') === '1'
            && !empty($this->mainDepartments());
    }

    /**
     * Departments the user really belongs to (not as ゲスト, see Department and NotificationPreferences):
     * department id => whether the user is project_manager there.
     */
    private function mainDepartments() {
        if ($this->mainDepartments === null) {
            $this->mainDepartments = array();
            $rows = $this->fetchAll(sprintf(
                'SELECT ud.department_id, MAX(ud.project_manager) AS project_manager,
                        MAX(ud.project_director = 1 OR ud.project_director_stat = 1
                            OR ud.project_director_view = 1 OR ud.project_director_edit = 1) AS is_director,
                        MAX(ud.project_view_end_date) AS view_end_date, MAX(d.name) AS name
                 FROM %1$suser_department ud JOIN %1$sdepartments d ON d.id = ud.department_id
                 WHERE ud.userid = \'%2$s\' AND ud.is_guest = 0 GROUP BY ud.department_id',
                DB_PREFIX,
                $this->quote((string)($_SESSION['userid'] ?? ''))
            ));
            foreach ($rows as $row) {
                $id = intval($row['department_id']);
                $this->mainDepartments[$id] = intval($row['project_manager']) === 1;
                // Same permission as the 見積/請求 columns: Project::canUserViewProjectDirectorListColumns()
                if (intval($row['is_director']) === 1 || ($_SESSION['authority'] ?? '') === 'administrator') {
                    $this->directorDepartments[] = $id;
                }
                // CAILY users see guis_nouki and end_date only with this permission (as in the project list).
                $canViewAllDates = intval($row['view_end_date']) === 1 || !$this->isCailyBranchUser()
                    || ($_SESSION['authority'] ?? '') === 'administrator';
                if (!$canViewAllDates) {
                    $this->deadlineRules['caily_nouki'][] = $id;
                } elseif (mb_strpos((string)$row['name'], '省エネ') !== false) {
                    $this->deadlineRules['end_date'][] = $id;
                } else {
                    $this->deadlineRules['earliest'][] = $id;
                }
            }
        }
        return $this->mainDepartments;
    }

    /** Main departments the user looks after: as project_manager, or all of them for administrators. */
    private function managedDepartmentIds() {
        $departments = $this->mainDepartments();
        return ($_SESSION['authority'] ?? '') === 'administrator'
            ? array_keys($departments)
            : array_keys(array_filter($departments));
    }

    private function issueDepartmentIds($type) {
        $this->mainDepartments();
        return in_array($type, array('unquoted', 'uninvoiced'), true)
            ? $this->directorDepartments
            : $this->managedDepartmentIds();
    }

    private function mainDepartmentSql() {
        return 'p.department_id IN (' . implode(',', array_keys($this->mainDepartments())) . ')';
    }

    private function isCailyBranchUser() {
        static $cached = null;
        if ($cached === null) {
            $row = $this->fetchOne(sprintf(
                'SELECT b.name FROM %1$sbranches b JOIN %1$suser u ON b.id = u.branch_id WHERE u.id = %2$d',
                DB_PREFIX,
                intval($_SESSION['id'])
            ));
            $cached = isset($row['name']) && $row['name'] === 'CAILY';
        }
        return $cached;
    }

    /**
     * The one deadline of a project: end_date in 省エネ departments, elsewhere the earliest of
     * caily_nouki, guis_nouki and end_date. A caily_nouki that is already 納品済み is skipped.
     */
    private function deadlineSql() {
        $none = "CAST('9999-12-31' AS DATETIME)";
        $earliest = array();
        foreach (array($this->openCailyNoukiSql(), 'p.guis_nouki', 'p.end_date') as $column) {
            $earliest[] = 'COALESCE(' . $this->endOfDeadlineSql($column) . ", $none)";
        }
        return '(CASE WHEN ' . $this->deadlineRuleSql('end_date') . ' THEN ' . $this->endOfDeadlineSql('p.end_date')
            . ' WHEN ' . $this->deadlineRuleSql('earliest') . ' THEN NULLIF(LEAST(' . implode(', ', $earliest) . "), $none)"
            . ' ELSE ' . $this->endOfDeadlineSql($this->openCailyNoukiSql()) . ' END)';
    }

    /** Which date deadlineSql() picked. */
    private function deadlineKindSql() {
        $deadline = $this->deadlineSql();
        return '(CASE WHEN ' . $this->deadlineRuleSql('end_date') . " THEN 'end_date'"
            . ' WHEN ' . $this->endOfDeadlineSql($this->openCailyNoukiSql()) . " = $deadline THEN 'caily_nouki'"
            . ' WHEN ' . $this->endOfDeadlineSql('p.guis_nouki') . " = $deadline THEN 'guis_nouki'"
            . " ELSE 'end_date' END)";
    }

    private function deadlineRuleSql($rule) {
        $this->mainDepartments();
        $ids = $this->deadlineRules[$rule];
        return 'p.department_id IN (' . (empty($ids) ? '0' : implode(',', $ids)) . ')';
    }

    private function openCailyNoukiSql() {
        return "IF(p.caily_nouki_status LIKE '%納品済み%', NULL, p.caily_nouki)";
    }

    /** Not yet delivered to the customer, and not only waiting for the invoice. */
    private function undeliveredSql() {
        return "p.status != 'waiting_invoice' AND COALESCE(p.guis_nouki_status, '') NOT LIKE '%納品済み%'";
    }

    /** A deadline stored without a time (00:00) lasts until the end of that day. */
    private function endOfDeadline($value) {
        return substr($value, 11, 8) === '00:00:00' ? substr($value, 0, 10) . ' 23:59:59' : $value;
    }

    private function endOfDeadlineSql($column) {
        return "IF(TIME($column) = '00:00:00', TIMESTAMP(DATE($column), '23:59:59'), $column)";
    }

    /** Whole calendar days from today to the deadline; negative when past. */
    private function daysLeft($value) {
        $from = new DateTime($this->today);
        return intval($from->diff(new DateTime(substr($value, 0, 10)))->format('%r%a'));
    }

    private function myTasks() {
        $from = sprintf(
            'FROM %1$stasks t JOIN %1$sprojects p ON p.id = t.project_id
             WHERE FIND_IN_SET(\'%2$d\', REPLACE(t.assigned_to, \' \', \'\')) > 0
               AND t.status NOT IN (%3$s) AND p.status NOT IN (%4$s) AND %5$s',
            DB_PREFIX,
            intval($_SESSION['id']),
            self::CLOSED_TASK_STATUSES,
            self::INACTIVE_STATUSES,
            $this->mainDepartmentSql()
        );
        $count = $this->fetchOne(
            'SELECT COUNT(*) AS total, SUM(' . $this->endOfDeadlineSql('t.due_date') . " < '" . $this->now . "') AS overdue " . $from
        );
        $rows = $this->fetchLimit(
            'SELECT t.id, t.title, t.status, t.due_date AS due, p.id AS project_id, p.name AS project_name, COALESCE(p.progress, 0) AS progress ' . $from
            . ' ORDER BY t.due_date IS NULL, ' . $this->endOfDeadlineSql('t.due_date') . ', t.id',
            0,
            self::ROWS
        );
        foreach ($rows as &$row) {
            $row['overdue'] = $row['due'] && $this->endOfDeadline($row['due']) < $this->now ? 1 : 0;
            $row['days_left'] = $row['due'] ? $this->daysLeft($row['due']) : '';
        }
        unset($row);
        $this->attachMembers($rows);
        $this->attachDetails($rows);
        return array(
            'total' => intval($count['total'] ?? 0),
            'overdue' => intval($count['overdue'] ?? 0),
            'items' => $rows,
        );
    }

    /** Main-department projects the user is a member of that are due in the next 7 days. */
    private function myDeadlines() {
        $deadline = $this->deadlineSql();
        $limit = date('Y-m-d', strtotime($this->today . ' +' . self::DUE_SOON_DAYS . ' days')) . ' 23:59:59';
        $from = 'FROM ' . DB_PREFIX . 'projects p'
            . ' WHERE p.status NOT IN (' . self::INACTIVE_STATUSES . ') AND ' . $this->mainDepartmentSql()
            . ' AND ' . $this->undeliveredSql()
            . ' AND EXISTS (SELECT 1 FROM ' . DB_PREFIX . 'project_members pm WHERE pm.project_id = p.id'
            . ' AND pm.user_id = ' . intval($_SESSION['id']) . " AND pm.role IN ('member', 'manager'))"
            . " AND $deadline BETWEEN '" . $this->now . "' AND '" . $limit . "'";
        $count = $this->fetchOne('SELECT COUNT(*) AS c ' . $from);
        $items = $this->fetchLimit(
            'SELECT p.id AS project_id, p.name AS project_name, COALESCE(p.progress, 0) AS progress, ' . $deadline . ' AS due, '
            . $this->deadlineKindSql() . ' AS kind ' . $from . ' ORDER BY ' . $deadline . ', p.id',
            0,
            self::ROWS
        );
        foreach ($items as &$item) {
            $item['days_left'] = $this->daysLeft($item['due']);
        }
        unset($item);
        $this->attachMembers($items);
        $this->attachDetails($items);
        return array('total' => intval($count['c'] ?? 0), 'items' => $items);
    }

    /** managers: users for the avatars; members: names only. */
    private function attachMembers(array &$items) {
        if (empty($items)) {
            return;
        }
        $rows = $this->fetchAll(sprintf(
            "SELECT pm.project_id, pm.role, u.userid, u.realname, u.user_image, u.user_ruby
             FROM %1\$sproject_members pm JOIN %1\$suser u ON u.id = pm.user_id
             WHERE pm.role IN ('manager', 'member') AND pm.project_id IN (%2\$s) ORDER BY pm.id",
            DB_PREFIX,
            $this->projectIdList($items)
        ));
        $managers = array();
        $members = array();
        foreach ($rows as $row) {
            if ($row['role'] === 'manager') {
                $managers[$row['project_id']][] = $row;
            } else {
                $members[$row['project_id']][] = $row['realname'];
            }
        }
        foreach ($items as &$item) {
            $item['managers'] = $managers[$item['project_id']] ?? array();
            $item['members'] = implode('、', $members[$item['project_id']] ?? array());
        }
        unset($item);
    }

    /** What the hover card shows. No amounts; dates the user may not see are left empty. */
    private function attachDetails(array &$items) {
        if (empty($items)) {
            return;
        }
        $canViewAllDates = 'NOT (' . $this->deadlineRuleSql('caily_nouki') . ')';
        $rows = $this->fetchAll(sprintf(
            "SELECT p.id, p.status, d.name AS department_name, pp.construction_number,
                    COALESCE(NULLIF(TRIM(c.company_name), ''), pp.company_name) AS company_name,
                    COALESCE(NULLIF(TRIM(c.branch), ''), pp.branch_name) AS branch_name,
                    COALESCE(NULLIF(TRIM(c.name), ''), pp.contact_name) AS contact_name,
                    p.caily_nouki, p.caily_nouki_status,
                    IF(%3\$s, p.guis_nouki, NULL) AS guis_nouki, IF(%3\$s, p.guis_nouki_status, NULL) AS guis_nouki_status,
                    IF(%3\$s, p.end_date, NULL) AS end_date
             FROM %1\$sprojects p
             LEFT JOIN %1\$sdepartments d ON d.id = p.department_id
             LEFT JOIN %1\$sparent_projects pp ON pp.id = p.parent_project_id
             LEFT JOIN %1\$scustomer c ON c.id = SUBSTRING_INDEX(p.customer_id, ',', 1)
             WHERE p.id IN (%2\$s)",
            DB_PREFIX,
            $this->projectIdList($items),
            $canViewAllDates
        ));
        $details = array_column($rows, null, 'id');
        foreach ($items as &$item) {
            $item['detail'] = $details[$item['project_id']] ?? array();
        }
        unset($item);
    }

    private function projectIdList(array $items) {
        return implode(',', array_map('intval', array_column($items, 'project_id')));
    }

    /** FROM/WHERE shared by the department counts and their detail lists, so both always agree. */
    private function issueFromSql($type, array $departments) {
        $from = 'FROM ' . DB_PREFIX . 'projects p LEFT JOIN ' . DB_PREFIX . 'departments d ON d.id = p.department_id'
            . ' LEFT JOIN ' . DB_PREFIX . 'parent_projects pp ON pp.id = p.parent_project_id';
        $departmentWhere = ' WHERE p.department_id IN (' . implode(',', array_map('intval', $departments)) . ')';
        if ($type === 'unquoted' || $type === 'uninvoiced') {
            // The summary statuses are 発行済 only when every 見積/請求 line is issued; 無償 needs neither.
            $from .= $departmentWhere . " AND p.status NOT IN ('completed', 'cancelled', 'deleted', 'paused')";
            return $type === 'unquoted'
                ? $from . " AND COALESCE(p.estimate_status, '') IN ('', '未発行', '見積作成中')"
                : $from . " AND p.estimate_status IN ('発行済', '発行済み', '承認済み')"
                    . " AND COALESCE(p.invoice_status, '') IN ('', '未発行', '請求準備')";
        }
        $where = $departmentWhere
            . ' AND p.status NOT IN (' . self::INACTIVE_STATUSES . ')';
        if ($type === 'unassigned') {
            return $from . ' JOIN ' . DB_PREFIX . 'tasks t ON t.project_id = p.id' . $where
                . ' AND t.status NOT IN (' . self::CLOSED_TASK_STATUSES . ")"
                . " AND TRIM(COALESCE(t.assigned_to, '')) IN ('', '0')";
        }
        if ($type === 'undated') {
            return $from . $where . ' AND (CASE WHEN ' . $this->deadlineRuleSql('end_date') . ' THEN p.end_date'
                . ' WHEN ' . $this->deadlineRuleSql('earliest') . ' THEN COALESCE(p.caily_nouki, p.guis_nouki, p.end_date)'
                . ' ELSE p.caily_nouki END) IS NULL';
        }
        return $from . $where . ' AND ' . $this->undeliveredSql()
            . ' AND ' . $this->deadlineSql() . " < '" . $this->now . "'";
    }
}
