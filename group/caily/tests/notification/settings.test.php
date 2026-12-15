<?php
/**
 * 通知設定: a group turned off is not stored for that user, 重要 follows the user's choice,
 * 他部署 is marked per recipient, the bell API filters before LIMIT, and a 完了 reaches the
 * linked 省エネ project of the same 建物.
 * Usage: php tests/notification/settings.test.php  (runs against the configured DB, cleans up after itself)
 */
require dirname(__DIR__) . '/ai/bootstrap.php';
require_once DIR_MODEL . 'NotificationService.php';
require_once DIR_MODEL . 'NotificationPreferences.php';
require_once DIR_MODEL . 'project.php';

/** Firebase stand-in: records pushes instead of sending them. */
class NoFirebase {
    public $pushed = [];
    public function updateUserNotificationMeta($uid, $meta = []) { $this->pushed[] = $uid; return true; }
    public function sendToUser($uid, $event, $data) { return true; }
}

function quiet_service() {
    $service = new NotificationService();
    $prop = new ReflectionProperty(NotificationService::class, 'firebase');
    $prop->setAccessible(true);
    $prop->setValue($service, new NoFirebase());
    return $service;
}

class QuietProject extends Project {
    protected function newNotificationService() { return quiet_service(); }
}

$p = DB_PREFIX;
$db = new ApplicationModel();
$db->connect();
ai_test_login(ADMIN_USERID);

// Actor name in the Vietnamese text: Japanese people by 姓, Vietnamese people by given name
$sessionBackup = $_SESSION;
$nameOf = function ($ln, $fn) use ($db) {
    $_SESSION['lastname'] = $ln;
    $_SESSION['firstname'] = $fn;
    $_SESSION['realname'] = trim($ln . ' ' . $fn);
    return $db->getNotificationActorNameVi();
};
check('vi actor: Japanese name uses 姓 + さん', $nameOf('池田', '明裕') === '池田さん');
check('vi actor: kana name uses 姓 + さん', $nameOf('ヤマダ', 'タロウ') === 'ヤマダさん');
check('vi actor: Vietnamese name uses the given name', $nameOf('Doan Huu', 'Thanh') === 'Thanh');
$_SESSION = $sessionBackup;

check('schema is ready', NotificationPreferences::ensureSchema($db) === true);
check('event groups: 更新', NotificationPreferences::groupForEvent('project_updated') === 'project_updated');
check('event groups: 他部署完了', NotificationPreferences::groupForEvent('project_linked_completed') === 'linked_completed');
check('event groups: unknown form event falls back by prefix', NotificationPreferences::groupForEvent('form_new_kind') === 'form');

// Two active users: A, and B who is not a regular (non-ゲスト) member of A's department
$active = "(u.is_suspend = 0 OR u.is_suspend IS NULL OR u.is_suspend = '')";
$A = ai_test_rows("SELECT ud.userid, ud.department_id AS dept FROM {$p}user_department ud
    JOIN {$p}user u ON u.userid = ud.userid AND {$active}
    WHERE ud.is_guest = 0 AND ud.userid <> '" . $db->quote(ADMIN_USERID) . "' ORDER BY ud.userid, ud.department_id LIMIT 1");
$A = $A ? $A[0] : null;
$B = $A ? ai_test_rows("SELECT ud.userid, MIN(ud.department_id) AS dept FROM {$p}user_department ud
    JOIN {$p}user u ON u.userid = ud.userid AND {$active}
    WHERE ud.userid NOT IN ('" . $db->quote(ADMIN_USERID) . "', '" . $db->quote($A['userid']) . "')
      AND NOT EXISTS (SELECT 1 FROM {$p}user_department x WHERE x.userid = ud.userid AND x.department_id = " . (int) $A['dept'] . " AND x.is_guest = 0)
    GROUP BY ud.userid ORDER BY ud.userid LIMIT 1") : [];
$B = $B ? $B[0] : null;
if (!$A || !$B) {
    fwrite(STDERR, "need two users in different departments\n");
    exit(2);
}
$a = $A['userid']; $b = $B['userid'];

$startId = (int) ai_test_rows("SELECT COALESCE(MAX(id), 0) AS m FROM notification")[0]['m'];
$savedSettings = ai_test_rows("SELECT * FROM notification_user_settings WHERE user_id IN ('" . $db->quote($a) . "','" . $db->quote($b) . "')");
register_shutdown_function(function () use ($db, $startId, $a, $b, $savedSettings) {
    $db->query("DELETE FROM notification_user WHERE notification_id > {$startId}");
    $db->query("DELETE FROM notification WHERE id > {$startId}");
    $db->query("DELETE FROM notification_user_settings WHERE user_id IN ('" . $db->quote($a) . "','" . $db->quote($b) . "')");
    foreach ($savedSettings as $row) {
        $db->query(sprintf(
            "INSERT INTO notification_user_settings (user_id, event_group, enabled, important, updated_at) VALUES ('%s','%s',%s,%s,NOW())",
            $db->quote($row['user_id']), $db->quote($row['event_group']),
            $row['enabled'] === null ? 'NULL' : (int) $row['enabled'],
            $row['important'] === null ? 'NULL' : (int) $row['important']
        ));
    }
});
$db->query("DELETE FROM notification_user_settings WHERE user_id IN ('" . $db->quote($a) . "','" . $db->quote($b) . "')");

// Settings screen defaults
$rows = NotificationPreferences::getForUser($db, $a);
$byGroup = array_column($rows, null, 'group');
check('defaults: every group on', count(array_filter($rows, function ($r) { return (int) $r['enabled'] === 1; })) === count($rows));
$defaultImportant = array_values(array_map(function ($r) { return $r['group']; }, array_filter($rows, function ($r) { return (int) $r['important'] === 1; })));
sort($defaultImportant);
check('defaults: 納品 / ステータス変更 / 他部署 完了・納品・日程変更 are 重要, nothing else', $defaultImportant === ['linked_completed', 'linked_delivered', 'linked_schedule', 'project_delivery', 'project_status']);
check('event groups: 他部署 納品 / 日程変更', NotificationPreferences::groupForEvent('project_linked_delivered') === 'linked_delivered' && NotificationPreferences::groupForEvent('project_linked_schedule_changed') === 'linked_schedule');

// A turns 更新 off and marks ステータス変更 重要
NotificationPreferences::saveForUser($db, $a, [
    ['group' => 'project_updated', 'enabled' => 0, 'important' => 0],
    ['group' => 'project_status', 'enabled' => 1, 'important' => 0],
    ['group' => 'task', 'enabled' => 1, 'important' => 1],
    ['group' => 'linked_completed', 'enabled' => 1, 'important' => 1],
    ['group' => 'no_such_group', 'enabled' => 0, 'important' => 0],
]);
$stored = ai_test_rows("SELECT event_group, enabled, important FROM notification_user_settings WHERE user_id = '" . $db->quote($a) . "' ORDER BY event_group");
$storedBy = array_column($stored, null, 'event_group');
check('save: unknown group ignored', !isset($storedBy['no_such_group']));
check('save: same as default stored as NULL', $storedBy['linked_completed']['important'] === null && $storedBy['linked_completed']['enabled'] === null);
check('save: default 重要 turned off is stored as 0', (string) $storedBy['project_status']['important'] === '0');
check('save: 重要 chosen by the user is stored', (string) $storedBy['task']['important'] === '1');
check('save: off stored as 0', (string) $storedBy['project_updated']['enabled'] === '0');

$service = quiet_service();
$recipientsOf = function ($id) {
    $out = [];
    foreach (ai_test_rows("SELECT user_id, is_important FROM notification_user WHERE notification_id = " . (int) $id) as $r) {
        $out[$r['user_id']] = $r;
    }
    return $out;
};

$r1 = $service->create(['event' => 'project_updated', 'title' => 't', 'message' => 'm', 'user_ids' => [$a, $b], 'data' => []]);
$to1 = $recipientsOf($r1['notification_id']);
check('更新: A turned it off, so only B receives it', !isset($to1[$a]) && isset($to1[$b]));

$r2 = $service->create(['event' => 'project_status_changed', 'title' => 't', 'message' => 'm', 'user_ids' => [$a, $b, $b], 'data' => ['is_important' => 0]]);
$to2 = $recipientsOf($r2['notification_id']);
check('ステータス変更: both receive it once', count($to2) === 2);
check('ステータス変更: 重要 for B (default), not for A (turned off)', (int) $to2[$a]['is_important'] === 0 && (int) $to2[$b]['is_important'] === 1);

$r3 = $service->create(['event' => 'project_updated', 'title' => 't', 'message' => 'm', 'user_ids' => [$a], 'data' => []]);
check('nobody left: nothing stored, no error', !empty($r3['success']) && empty($r3['notification_id']) && !empty($r3['skipped']));

$r4 = $service->create(['event' => 'project_status_changed', 'title' => 't', 'message' => 'm', 'user_ids' => [$a, $b],
    'source_department_id' => (int) $A['dept'], 'data' => ['is_important' => 1]]);
$to4 = $recipientsOf($r4['notification_id']);
check('source department stored on the notification', (int) ai_test_rows("SELECT source_department_id AS d FROM notification WHERE id = " . (int) $r4['notification_id'])[0]['d'] === (int) $A['dept']);
$r5 = $service->create(['event' => 'task_created', 'title' => 't', 'message' => 'm', 'user_ids' => [$a, $b], 'data' => ['is_important' => 1]]);
$to5 = $recipientsOf($r5['notification_id']);
check('sender 重要 flag is ignored: タスク is not 重要 for B', (int) $to5[$b]['is_important'] === 0);
check('A marked タスク 重要, so it is 重要 for A', (int) $to5[$a]['is_important'] === 1);

// Bell API: filters apply before LIMIT, unread counts are independent of the page
$call = function ($query) use ($db) {
    $uid = $query['user_id'];
    unset($query['user_id']);
    return NotificationPreferences::listForUser($db, $uid, $query);
};
$res = $call(['user_id' => $b, 'limit' => '1', 'category' => 'project', 'scope' => 'other']);
check('API: 他部署 filter returns the 他部署 row', !empty($res['notifications']) && (int) $res['notifications'][0]['id'] === (int) $r4['notification_id']);
check('API: rows carry the per-user flags', array_key_exists('user_important', $res['notifications'][0]) && (string) $res['notifications'][0]['is_other_dept'] === '1');
$res = $call(['user_id' => $a, 'limit' => '50', 'scope' => 'own']);
check('API: 自部署 filter: A is a regular member of the source department', in_array((int) $r4['notification_id'], array_map('intval', array_column($res['notifications'], 'id')), true));

$resB = $call(['user_id' => $b, 'limit' => '1']);
$f = $resB['unread']['filters'];
check('API: chip counts: 自部署 + 他部署 = 案件 unread', $f['project']['own'] + $f['project']['other'] === $f['project']['all'] && $f['project']['all'] === $resB['unread']['project']);
check('API: chip counts: B has unread 他部署 notifications', $f['project']['other'] >= 1);
check('API: chip counts: 重要 split by tab', $f['project']['important'] + $f['soumu']['important'] === $resB['unread']['important']);

// ゲスト: B joins A's department as ゲスト → still 他部署; as a regular member → 自部署
$aDept = (int) $A['dept'];
$bWasMember = ai_test_rows("SELECT id, is_guest FROM {$p}user_department WHERE userid = '" . $db->quote($b) . "' AND department_id = {$aDept}");
if (empty($bWasMember)) {
    $db->query("INSERT INTO {$p}user_department (userid, department_id, is_guest) VALUES ('" . $db->quote($b) . "', {$aDept}, 1)");
    register_shutdown_function(function () use ($db, $p, $b, $aDept) {
        $db->query("DELETE FROM {$p}user_department WHERE userid = '" . $db->quote($b) . "' AND department_id = {$aDept}");
    });
} else {
    $oldGuest = (int) $bWasMember[0]['is_guest'];
    $db->query("UPDATE {$p}user_department SET is_guest = 1 WHERE userid = '" . $db->quote($b) . "' AND department_id = {$aDept}");
    register_shutdown_function(function () use ($db, $p, $b, $aDept, $oldGuest) {
        $db->query("UPDATE {$p}user_department SET is_guest = {$oldGuest} WHERE userid = '" . $db->quote($b) . "' AND department_id = {$aDept}");
    });
}
$otherIds = function ($uid) use ($call) {
    return array_map('intval', array_column($call(['user_id' => $uid, 'limit' => '50', 'scope' => 'other'])['notifications'], 'id'));
};
check('ゲスト: a guest department is still 他部署', in_array((int) $r4['notification_id'], $otherIds($b), true));
$db->query("UPDATE {$p}user_department SET is_guest = 0 WHERE userid = '" . $db->quote($b) . "' AND department_id = {$aDept}");
check('ゲスト off: the same department becomes 自部署 (also for older notifications)', !in_array((int) $r4['notification_id'], $otherIds($b), true));
check('API: unread counts returned', isset($res['unread']['total']) && $res['unread']['total'] >= 3);
$res = $call(['user_id' => $a, 'limit' => '50', 'important' => '1']);
$ids = array_map('intval', array_column($res['notifications'], 'id'));
check('API: 重要 filter', in_array((int) $r5['notification_id'], $ids, true) && !in_array((int) $r2['notification_id'], $ids, true));
$res = $call(['user_id' => $b, 'limit' => '1']);
check('API: has_more when more rows exist', $res['has_more'] === true && count($res['notifications']) === 1);
$res2 = $call(['user_id' => $b, 'limit' => '1', 'before_id' => (string) $res['notifications'][0]['id']]);
check('API: before_id pages to older rows', !empty($res2['notifications']) && (int) $res2['notifications'][0]['id'] < (int) $res['notifications'][0]['id']);
$res = $call(['user_id' => $b, 'id' => (string) $r1['notification_id']]);
check('API: id returns that notification', count($res['notifications']) === 1 && (int) $res['notifications'][0]['id'] === (int) $r1['notification_id']);
$res = $call(['user_id' => $b, 'limit' => '5']);
check('API: no filter = old list shape', isset($res['notifications']) && is_array($res['notifications']));

// 他部署の紐づけ案件の完了
$pair = ai_test_rows("SELECT a.id AS src_id, a.name AS src_name, a.department_id AS src_dept, a.parent_project_id, b.id AS energy_id
    FROM {$p}projects a
    JOIN {$p}departments da ON da.id = a.department_id AND da.name NOT LIKE '%省エネ%'
    JOIN {$p}projects b ON b.parent_project_id = a.parent_project_id AND b.id <> a.id AND b.department_id <> a.department_id
         AND b.status NOT IN ('cancelled','deleted')
    JOIN {$p}departments db ON db.id = b.department_id AND db.name LIKE '%省エネ%'
    WHERE a.parent_project_id > 0
      AND EXISTS (SELECT 1 FROM {$p}project_members m WHERE m.project_id = b.id AND m.userid <> '" . $db->quote(ADMIN_USERID) . "' AND m.userid <> '')
    ORDER BY a.id DESC LIMIT 1");
if (empty($pair)) {
    echo "SKIP  linked 完了: no 建物 with a 省エネ project in this database\n";
} else {
    $pair = $pair[0];
    $project = new QuietProject();
    $ok = $project->notifyLinkedProjectsCompleted($pair['src_id'], $pair['src_name'], $pair['src_dept'], $pair['parent_project_id'], []);
    $n = ai_test_rows("SELECT * FROM notification WHERE id > {$startId} AND event = 'project_linked_completed' ORDER BY id DESC LIMIT 1");
    check('完了 reaches the linked 省エネ project', $ok === true && !empty($n));
    if (!empty($n)) {
        $to = $recipientsOf($n[0]['id']);
        $energyMembers = array_column(ai_test_rows("SELECT u.userid FROM {$p}project_members m JOIN {$p}user u ON u.id = m.user_id WHERE m.project_id = " . (int) $pair['energy_id']), 'userid');
        $energyMembers = array_values(array_diff($energyMembers, [ADMIN_USERID]));
        check('recipients include the 省エネ project members', empty($energyMembers) || count(array_intersect($energyMembers, array_keys($to))) > 0);
        check('他部署完了 is 重要 by default', count(array_filter($to, function ($r) { return (int) $r['is_important'] === 1; })) === count($to));
        check('source department stored', (int) $n[0]['source_department_id'] === (int) $pair['src_dept']);
        check('the person who completed it is not notified', !isset($to[ADMIN_USERID]));
    }
    // 他部署: 納品済み and 日程変更 reach the linked 省エネ project too
    $lastOf = function ($event) use ($startId) {
        $r = ai_test_rows("SELECT * FROM notification WHERE id > {$startId} AND event = '" . $event . "' ORDER BY id DESC LIMIT 1");
        return $r ? $r[0] : null;
    };
    $project->notifyLinkedProjectsDelivered($pair['src_id'], $pair['src_name'], $pair['src_dept'], $pair['parent_project_id'], ['CAILY', 'GUIS'], []);
    $n = $lastOf('project_linked_delivered');
    check('他部署 納品: sent to the linked 省エネ project', $n !== null && count(array_intersect($energyMembers, array_keys($recipientsOf($n['id'])))) === count($energyMembers));
    check('他部署 納品: message names both 納期状況', $n !== null && strpos($n['message'], 'CAILY納期状況・GUIS納期状況') !== false && strpos($n['message'], '納品済み') !== false);
    check('他部署 納品: 重要 by default', $n !== null && count(array_filter($recipientsOf($n['id']), function ($r) { return (int) $r['is_important'] === 1; })) === count($recipientsOf($n['id'])));
    $project->notifyLinkedProjectsScheduleChanged($pair['src_id'], $pair['src_name'], $pair['src_dept'], $pair['parent_project_id'], ['guis_nouki' => '2026-12-24 18:00:00', 'start_date' => ''], []);
    $n = $lastOf('project_linked_schedule_changed');
    check('他部署 日程変更: sent with the new dates', $n !== null && strpos($n['message'], 'GUIS納期：2026/12/24 18:00') !== false && strpos($n['message'], '開始日：未設定') !== false);
    check('他部署 日程変更: 重要 by default', $n !== null && count(array_filter($recipientsOf($n['id']), function ($r) { return (int) $r['is_important'] === 1; })) === count($recipientsOf($n['id'])));
    $vi = $n ? json_decode($n['data'], true) : [];
    check('他部署 日程変更: Vietnamese text', isset($vi['message_vi']) && strpos($vi['message_vi'], 'kỳ hạn GUIS: 2026/12/24 18:00') !== false);
    check('他部署 日程変更: nothing to send without a date field', $project->notifyLinkedProjectsScheduleChanged($pair['src_id'], 'x', $pair['src_dept'], $pair['parent_project_id'], ['name' => 'y']) === false);

    // Gantt: updateProjectDate sends 日程変更 to the linked project (dates restored afterwards)
    $orig = ai_test_rows("SELECT start_date, end_date FROM {$p}projects WHERE id = " . (int) $pair['src_id'])[0];
    if (!empty($orig['start_date']) && !empty($orig['end_date']) && strpos($orig['start_date'], '0000') !== 0) {
        $_POST = ['id' => $pair['src_id'], 'start_date' => date('Y-m-d H:i:s', strtotime($orig['start_date'] . ' +1 day')), 'end_date' => $orig['end_date']];
        $before = (int) ai_test_rows("SELECT COUNT(*) c FROM notification WHERE id > {$startId} AND event = 'project_linked_schedule_changed'")[0]['c'];
        $logStart = (int) ai_test_rows("SELECT COALESCE(MAX(id), 0) m FROM {$p}project_logs")[0]['m'];
        $res = (new QuietProject())->updateProjectDate();
        $db->query("DELETE FROM {$p}project_logs WHERE id > {$logStart} AND project_id = " . (int) $pair['src_id'] . " AND action = 'date_updated'");
        $db->query(sprintf("UPDATE {$p}projects SET start_date = '%s', end_date = '%s' WHERE id = %d", $db->quote($orig['start_date']), $db->quote($orig['end_date']), (int) $pair['src_id']));
        $after = (int) ai_test_rows("SELECT COUNT(*) c FROM notification WHERE id > {$startId} AND event = 'project_linked_schedule_changed'")[0]['c'];
        $n = $lastOf('project_linked_schedule_changed');
        check('Gantt 日程変更: linked project notified (開始日 only)', ($res['status'] ?? '') === 'success' && $after === $before + 1 && strpos($n['message'], '開始日') !== false && strpos($n['message'], '終了日') === false);
        $_POST = [];
    } else {
        echo "SKIP  Gantt 日程変更: source project has no dates\n";
    }

    // Recipients: 案件 members + 管理担当 of the assigned teams; department managers are no longer added
    $recipientsFor = new ReflectionMethod(Project::class, 'getProjectInteractionNotifyUserids');
    $recipientsFor->setAccessible(true);
    $noTeam = ai_test_rows("SELECT id, department_id FROM {$p}projects WHERE (teams IS NULL OR teams = '') AND status <> 'deleted'
        AND EXISTS (SELECT 1 FROM {$p}user_department ud WHERE ud.department_id = {$p}projects.department_id AND ud.project_manager = 1)
        ORDER BY id DESC LIMIT 1");
    if ($noTeam) {
        $got = $recipientsFor->invoke($project, $noTeam[0]['id']);
        $mem = array_column(ai_test_rows("SELECT DISTINCT userid FROM {$p}project_members WHERE project_id = " . (int) $noTeam[0]['id'] . " AND userid <> ''"), 'userid');
        sort($got); sort($mem);
        check('no team: only the 案件 members, no department managers', $got === $mem);
    }
    $withTeam = ai_test_rows("SELECT p.id, p.teams FROM {$p}projects p WHERE p.teams IS NOT NULL AND p.teams <> '' AND p.status <> 'deleted'
        AND EXISTS (SELECT 1 FROM {$p}team_supervisors s WHERE FIND_IN_SET(s.team_id, p.teams)) ORDER BY p.id DESC LIMIT 1");
    if ($withTeam) {
        $got = $recipientsFor->invoke($project, $withTeam[0]['id']);
        $sup = array_column(ai_test_rows("SELECT DISTINCT u.userid FROM {$p}team_supervisors s JOIN {$p}user u ON u.id = s.user_id
            WHERE FIND_IN_SET(s.team_id, '" . $db->quote($withTeam[0]['teams']) . "') AND (u.is_suspend = 0 OR u.is_suspend IS NULL OR u.is_suspend = '')"), 'userid');
        check('with team: 管理担当 of the team are included', count(array_intersect($sup, $got)) === count($sup));
    }

    // メンバー追加 / 削除: only the person added / removed, not every member of the 案件
    $members = array_column(ai_test_rows("SELECT DISTINCT userid FROM {$p}project_members WHERE project_id = " . (int) $pair['energy_id'] . " AND userid <> ''"), 'userid');
    $outsider = $b;
    $project->notifyMemberAdded('', $pair['energy_id'], 'test', [$outsider], 'member');
    $added = ai_test_rows("SELECT id FROM notification WHERE id > {$startId} AND event = 'project_member_added' ORDER BY id DESC LIMIT 1");
    $addedTo = $added ? array_keys($recipientsOf($added[0]['id'])) : [];
    check('メンバー追加: only the added person receives it', !empty($members) && $addedTo === [$outsider]);
    $project->notifyMemberRemoved('', $pair['energy_id'], 'test', [$outsider], 'member');
    $removed = ai_test_rows("SELECT id FROM notification WHERE id > {$startId} AND event = 'project_member_removed' ORDER BY id DESC LIMIT 1");
    check('メンバー削除: only the removed person receives it', $removed && array_keys($recipientsOf($removed[0]['id'])) === [$outsider]);
    $project->notifyProjectUpdated($pair['energy_id'], 'test', [['field' => 'name', 'label_ja' => '案件名', 'label_vi' => 'Tên']], []);
    $upd = ai_test_rows("SELECT id FROM notification WHERE id > {$startId} AND event = 'project_updated' ORDER BY id DESC LIMIT 1");
    $updTo = $upd ? array_keys($recipientsOf($upd[0]['id'])) : [];
    $expect = array_values(array_diff($members, [ADMIN_USERID, $a]));
    check('other 案件 notifications still go to the members', empty($expect) || count(array_intersect($expect, $updTo)) === count($expect));

    $before = (int) ai_test_rows("SELECT COUNT(*) AS c FROM notification WHERE id > {$startId}")[0]['c'];
    $project->notifyLinkedProjectsCompleted($pair['src_id'], $pair['src_name'], $pair['src_dept'], 0, []);
    $after = (int) ai_test_rows("SELECT COUNT(*) AS c FROM notification WHERE id > {$startId}")[0]['c'];
    check('no 建物: nothing sent', $before === $after);
}

// 既読にする: the whole open tab, not only the loaded page; newer ones and the other tab stay unread
$ids = [];
foreach (['project_status_changed', 'project_status_changed', 'form_comment', 'project_status_changed'] as $ev) {
    $ids[] = (int) $service->create(['event' => $ev, 'title' => 't', 'message' => 'm', 'user_ids' => [$b], 'data' => []])['notification_id'];
}
$readOf = function ($id) use ($db, $b) {
    return (int) ai_test_rows("SELECT is_read FROM notification_user WHERE notification_id = " . (int) $id . " AND user_id = '" . $db->quote($b) . "'")[0]['is_read'];
};
// Real unread rows of B must come back as they were
$wasUnread = array_column(ai_test_rows("SELECT notification_id FROM notification_user WHERE user_id = '" . $db->quote($b) . "' AND is_read = 0 AND notification_id <= {$startId}"), 'notification_id');
register_shutdown_function(function () use ($db, $b, $wasUnread) {
    if ($wasUnread) {
        $db->query("UPDATE notification_user SET is_read = 0, read_at = NULL WHERE user_id = '" . $db->quote($b) . "' AND notification_id IN (" . implode(',', array_map('intval', $wasUnread)) . ")");
    }
});
check('既読: rejected without a tab', NotificationPreferences::markAllRead($db, $b, ['up_to_id' => $ids[3]]) === null && $readOf($ids[0]) === 0);
NotificationPreferences::markAllRead($db, $b, ['category' => 'project', 'scope' => 'other', 'up_to_id' => $ids[3]]);
check('既読: respects the active 他部署 chip', $readOf($ids[0]) === 0);
$u = NotificationPreferences::markAllRead($db, $b, ['category' => 'project', 'up_to_id' => $ids[2]]);
check('既読: every 案件 row up to the newest on screen', $readOf($ids[0]) === 1 && $readOf($ids[1]) === 1);
check('既読: 総務 tab untouched', $readOf($ids[2]) === 0 && $u['soumu'] >= 1);
check('既読: one that arrived later stays unread', $readOf($ids[3]) === 0 && $u['project'] === 1);

finish();
