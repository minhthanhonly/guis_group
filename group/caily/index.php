<?php
require_once('application/loader.php');
$view->script('general.js');
$view->heading('', 'top');
// $hash['group'] = array('グループ') + $hash['group'];
// $calendar = new Calendar;
// $previous = mktime(0, 0, 0, $hash['month'], $hash['day'] - 7, $hash['year']);
// $next = mktime(0, 0, 0, $hash['month'], $hash['day'] + 7, $hash['year']);
$week = array('日', '月', '火', '水', '木', '金', '土');
$today = $hash['year'].'年'.$hash['month'].'月'.$hash['day'].'日('.$week[$hash['weekday']].')';

$current_hour = date('H');
$is_caily_user = ((string)($_SESSION['group'] ?? '') === '7');
if ($is_caily_user) {
  // Group 7: greet by firstname (no ruby)
  $welcome_name = $_SESSION['firstname'] !== '' ? $_SESSION['firstname'] : ($_SESSION['lastname'] !== '' ? $_SESSION['lastname'] : $_SESSION['realname']);
  if (str_contains((string)$_SESSION['firstname'], '社長') || str_contains((string)$_SESSION['lastname'], '社長')) {
    $welcome_suffix = '社長、';
  } else {
    $welcome_suffix = 'さん、';
  }
  $welcome_ruby = '';
} else if(strlen($_SESSION['firstname']) == 0) {
  $welcome_name = $_SESSION['realname'];
  $welcome_suffix = 'さん、';
  $welcome_ruby = isset($_SESSION['user_ruby']) ? trim((string)$_SESSION['user_ruby']) : '';
} else if(str_contains($_SESSION['firstname'], '社長') || str_contains($_SESSION['lastname'], '社長')) {
  $welcome_name = $_SESSION['lastname'];
  $welcome_suffix = '社長、';
  $welcome_ruby = isset($_SESSION['user_ruby']) ? trim((string)$_SESSION['user_ruby']) : '';
} else {
  $welcome_name = $_SESSION['lastname'];
  $welcome_suffix = 'さん、';
  $welcome_ruby = isset($_SESSION['user_ruby']) ? trim((string)$_SESSION['user_ruby']) : '';
}
$today_message = '今日は'.$today.'です。';
$welcome_greeting = '';
if(!isset($hash['timecard']['timecard_close']) || $hash['timecard']['timecard_close'] == '') { 
if ($current_hour >= 6 && $current_hour < 11) {
    $welcome_greeting = 'おはようございます！';
} elseif ($current_hour >= 11 && $current_hour < 17) {
    $welcome_greeting = 'こんにちは！';
} else {
    $welcome_greeting = 'こんばんは！';
}
}

$can_approve_requests = false;
$is_request_admin = false;
$is_soumu_user = !empty($_SESSION['is_soumu']) && (string)$_SESSION['is_soumu'] === '1';
if (!empty($_SESSION['userid'])) {
  $is_request_admin = (isset($_SESSION['authority']) && $_SESSION['authority'] === 'administrator') || $is_soumu_user;
  if ($is_request_admin) {
    $can_approve_requests = true;
  } else {
    require_once DIR_MODEL . 'request.php';
    $reqModel = new Request();
    $reqModel->connect();
    $u = $reqModel->fetchOne("SELECT can_approve_request, is_soumu FROM " . DB_PREFIX . "user WHERE userid = '" . $reqModel->quote($_SESSION['userid']) . "'");
    $can_approve_requests = !empty($u['can_approve_request']) || (!empty($u['is_soumu']) && (string)$u['is_soumu'] === '1');
    if (!$is_request_admin && !empty($u['is_soumu']) && (string)$u['is_soumu'] === '1') {
      $is_request_admin = true;
    }
    $reqModel->close();
  }
}
// パートナー(6)・ゲスト(7) は打刻・お知らせの対象外
$show_timecard = $_SESSION['group'] != '6' && $_SESSION['group'] != '7';
$show_statistics = $_SESSION['authority'] == 'administrator' || $_SESSION['authority'] == 'manager' || $is_soumu_user;
require_once DIR_MODEL . 'dashboard.php';
$dashboard_model = new Dashboard();
$show_work = $dashboard_model->canViewWork();
$dashboard_model->close();
// 勤怠統計: the first visitor of the day brings it up to date
require_once DIR_MODEL . 'timecard.php';
$timecard_model = new Timecard();
$timecard_model->connect();
$timecard_model->refreshStatisticDaily();
$timecard_model->close();
// 備考だけ先に保存された行は timecard_open が空または 00:00（Timecard::checkin と同じ判定）
$has_checked_in = !in_array(trim((string)($hash['timecard']['timecard_open'] ?? '')), array('', '00:00', '00:00:00'), true);
$has_checked_out = !in_array(trim((string)($hash['timecard']['timecard_close'] ?? '')), array('', '00:00', '00:00:00'), true);
?>
<link rel="stylesheet" href="<?=ROOT?>assets/css/dashboard.css?v=<?=CACHE_VERSION?>" />

<!-- Content -->
<div class="container-xxl flex-grow-1 container-p-y dash">
  <div class="card dash-strip mb-4">
    <div class="card-body">
      <h5 class="dash-strip-greeting mb-0">
        <span data-welcome-name="<?=htmlspecialchars($welcome_name, ENT_QUOTES, 'UTF-8')?>"
          data-welcome-ruby="<?=htmlspecialchars($welcome_ruby, ENT_QUOTES, 'UTF-8')?>"><?=htmlspecialchars($welcome_name, ENT_QUOTES, 'UTF-8')?></span><span data-i18n="<?=$welcome_suffix?>"><?=$welcome_suffix?></span><?php if($welcome_greeting): ?><span data-i18n="<?=$welcome_greeting?>"><?=$welcome_greeting?></span><?php endif; ?>
      </h5>
      <span class="dash-strip-date" data-i18n-today data-date="<?=$today?>" data-ja="{date}" data-vi="<?=array('Chủ Nhật', 'Thứ Hai', 'Thứ Ba', 'Thứ Tư', 'Thứ Năm', 'Thứ Sáu', 'Thứ Bảy')[$hash['weekday']] . date(', d/m/Y')?>"><?=$today?></span>
      <?php if($show_timecard){ ?>
      <div id="timecard-result">
        <?php
          $tcOpen = isset($hash['timecard']['timecard_open']) ? trim((string)$hash['timecard']['timecard_open']) : '';
          $tcClose = isset($hash['timecard']['timecard_close']) ? trim((string)$hash['timecard']['timecard_close']) : '';
          $tcTime = isset($hash['timecard']['timecard_time']) ? trim((string)$hash['timecard']['timecard_time']) : '';
          $tcTimeover = isset($hash['timecard']['timecard_timeover']) ? trim((string)$hash['timecard']['timecard_timeover']) : '';
          $hasTcOpen = ($tcOpen !== '' && $tcOpen !== '00:00' && $tcOpen !== '00:00:00');
          $hasTcClose = ($tcClose !== '' && $tcClose !== '00:00' && $tcClose !== '00:00:00');
        ?>
        <?php if ($hasTcOpen || $hasTcClose) { ?>
          <p class="<?= $hasTcClose ? 'text-success' : 'text-info' ?> mb-0">
            <?php if ($hasTcOpen) { ?>
              <span data-i18n-timecard-stamp
                data-kind="open"
                data-time="<?= htmlspecialchars($tcOpen, ENT_QUOTES, 'UTF-8') ?>"
                data-ja="出社: {time}"
                data-vi="Check-in: {time}">出社: <?= htmlspecialchars($tcOpen, ENT_QUOTES, 'UTF-8') ?></span>
            <?php } ?>
            <?php if ($hasTcClose) { ?>
              <?php if ($hasTcOpen) { ?><span class="mx-3" aria-hidden="true"></span><?php } ?>
              <span data-i18n-timecard-stamp
                data-kind="close"
                data-time="<?= htmlspecialchars($tcClose, ENT_QUOTES, 'UTF-8') ?>"
                data-ja="退社: {time}"
                data-vi="Check-out: {time}">退社: <?= htmlspecialchars($tcClose, ENT_QUOTES, 'UTF-8') ?></span>
              <?php if ($tcTime !== '') { ?>
                <br><span data-i18n="お疲れ様でした！">お疲れ様でした！</span>
                <br><span data-i18n-timecard-time
                  data-time="<?= htmlspecialchars($tcTime, ENT_QUOTES, 'UTF-8') ?>"
                  data-ja="勤務時間は{time}です。"
                  data-vi="Giờ làm việc: {time}">勤務時間は<?= htmlspecialchars($tcTime, ENT_QUOTES, 'UTF-8') ?>です。</span>
              <?php } ?>
              <?php if ($tcTimeover !== '' && $tcTimeover !== '0:00') { ?>
                <br><span data-i18n-timecard-time
                  data-time="<?= htmlspecialchars($tcTimeover, ENT_QUOTES, 'UTF-8') ?>"
                  data-ja="時間外は{time}です。"
                  data-vi="Ngoài giờ: {time}">時間外は<?= htmlspecialchars($tcTimeover, ENT_QUOTES, 'UTF-8') ?>です。</span>
              <?php } ?>
            <?php } ?>
          </p>
        <?php } ?>
      </div>
      <div class="dash-strip-actions">
        <button <?php if($has_checked_in){ echo 'disabled'; }?> class="btn <?=$has_checked_in ? 'btn-outline-primary' : 'btn-primary'?>" id="checkin" data-i18n="出社">出社</button>
        <button <?php if(!$has_checked_in || $has_checked_out){ echo 'disabled'; }?> class="btn <?=$has_checked_in ? 'btn-primary' : 'btn-outline-primary'?>" id="checkout" data-id="<?=$hash['timecard']['id'] ?? ''?>" data-open="<?=$hash['timecard']['timecard_open'] ?? ''?>" data-i18n="退社">退社</button>
      </div>
      <?php } ?>
    </div>
  </div>

  <div id="dashboardApp" v-cloak>
    <div class="dash-grid">
      <div class="dash-col">
        <div v-if="tiles.length" class="dash-tiles" :style="{ '--dash-tile-count': Math.max(tiles.length, 3) }">
          <button v-for="tile in tiles" :key="tile.key" type="button" class="card dash-tile" @click="scrollToCard(tile.target)">
            <span class="dash-tile-icon" :class="tile.tone"><i :class="tile.icon" aria-hidden="true"></i></span>
            <span class="dash-tile-text">
              <span class="dash-tile-label">{{ t(tile.label) }}</span>
              <span class="dash-tile-value" :class="{ 'text-danger': tile.danger }">{{ tile.value }}</span>
            </span>
          </button>
        </div>

        <section v-if="showWork" class="card" id="dash-tasks">
          <div class="card-header">
            <h5 class="card-title mb-0">{{ t('対応が必要なタスク') }}</h5>
            <a class="btn btn-sm btn-primary" v-if="work.data" :href="root + 'project/task_overview.php'">{{ t('すべて見る') }}</a>
          </div>
          <dash-state :state="work" :empty="!work.data || !work.data.tasks.items.length" :empty-text="t('担当しているタスクはありません')" :t="t" @retry="loadWork">
            <table class="table dash-table">
              <thead><tr><th>{{ t('タスク') }}</th><th>{{ t('案件名') }}</th><th>{{ t('期限') }}</th><th>{{ t('状態') }}</th></tr></thead>
              <tbody>
                <tr v-for="task in work.data.tasks.items" :key="task.id">
                  <td><a :href="taskUrl(task.project_id, task.id)">{{ task.title }}</a></td>
                  <td class="dash-sub"><a :href="projectUrl(task.project_id)" aria-describedby="dash-hover-card" @mouseenter="showProject(task, $event)" @mouseleave="hideProject" @focus="showProject(task, $event)" @blur="hideProject">{{ task.project_name }}</a></td>
                  <td class="text-nowrap">{{ formatDate(task.due) }}</td>
                  <td><span class="badge" :class="dueBadge(task).className">{{ dueBadge(task).text }}</span></td>
                </tr>
              </tbody>
            </table>
          </dash-state>
        </section>

        <section v-if="showWork" class="card" id="dash-deadlines">
          <div class="card-header">
            <h5 class="card-title mb-0">{{ t('直近の納期') }} <small class="text-body-secondary">{{ t('7日以内') }}</small></h5>
            <a class="btn btn-sm btn-primary" v-if="work.data" :href="root + 'project/'">{{ t('案件一覧') }}</a>
          </div>
          <dash-state :state="work" :empty="!work.data || !work.data.deadlines.items.length" :empty-text="t('7日以内に納期がある担当案件はありません')" :t="t" @retry="loadWork">
            <div class="dash-scroll" v-scrollbar tabindex="0" role="region" :aria-label="t('直近の納期')">
            <table class="table dash-table">
              <thead><tr><th>{{ t('案件名') }}</th><th>{{ t('受注形態') }}</th><th>{{ t('納期種別') }}</th><th>{{ t('納期') }}</th><th>{{ t('進捗') }}</th><th>{{ t('担当') }}</th></tr></thead>
              <tbody>
                <tr v-for="row in work.data.deadlines.items" :key="row.project_id">
                  <td><a :href="projectUrl(row.project_id)" aria-describedby="dash-hover-card" @mouseenter="showProject(row, $event)" @mouseleave="hideProject" @focus="showProject(row, $event)" @blur="hideProject">{{ row.project_name }}</a></td>
                  <td><span v-for="type in orderTypes(row)" :key="type" class="badge me-1" :class="orderTypeClass(type)">{{ t(type) }}</span><template v-if="!orderTypes(row).length">-</template></td>
                  <td class="text-nowrap">{{ t(deadlineLabels[row.kind]) }}</td>
                  <td class="text-nowrap">{{ formatDate(row.due) }} <span class="badge ms-1" :class="dueBadge(row).className">{{ dueBadge(row).text }}</span></td>
                  <td>
                    <span class="dash-progress">
                      <span class="progress" role="progressbar" :aria-valuenow="row.progress" aria-valuemin="0" aria-valuemax="100" :aria-label="t('進捗')"><span class="progress-bar" :style="{ width: row.progress + '%' }"></span></span>{{ row.progress }}%
                    </span>
                  </td>
                  <td><div v-if="row.managers.length" class="dash-avatars" v-avatars="{ users: row.managers, revision: translationRevision }"></div><template v-else>-</template></td>
                </tr>
              </tbody>
            </table>
            </div>
          </dash-state>
        </section>

        <section v-if="work.data && work.data.department" class="card">
          <div class="card-header"><h5 class="card-title mb-0">{{ t('部署の確認事項') }}</h5></div>
          <div class="dash-issues">
            <button v-for="type in visibleIssueTypes" :key="type" type="button" class="dash-issue" :disabled="!Number(work.data.department[type])" @click="openIssues(type)">
              <span>{{ t(issueLabels[type]) }}</span>
              <strong :class="{ 'text-danger': type === 'overdue' && Number(work.data.department[type]) > 0 }">{{ work.data.department[type] }}</strong>
              <i class="fa fa-chevron-right" aria-hidden="true"></i>
            </button>
          </div>
        </section>

        <section v-if="showRecent" class="card" id="dash-recent">
          <div class="card-header">
            <h5 class="card-title mb-0">{{ t('最近の申請') }}</h5>
            <a class="btn btn-sm btn-primary" :href="root + 'form/index.php'">{{ t('もっと見る') }}</a>
          </div>
          <dash-state :state="recent" :empty="false" :t="t" @retry="loadRecent">
            <ul class="dash-list">
              <li v-for="req in recent.data.items" :key="req.id">
                <a class="dash-grow" :href="requestUrl(req.id)">{{ t(requestLabels[req.type] || req.type) }}</a>
                <span v-if="Number(req.unread_comment || 0) > 0" class="badge bg-danger">{{ t('未読') }}</span>
                <span class="badge" :class="(requestStatuses[req.status] || requestStatuses.draft).className">{{ t((requestStatuses[req.status] || { label: req.status }).label) }}</span>
                <span class="dash-meta">{{ formatDate(req.created_at) }}</span>
              </li>
            </ul>
          </dash-state>
        </section>

        <div v-if="!showWork" class="dash-calendars">
          <div data-dash-slot="dash-schedule"></div>
          <div data-dash-slot="dash-dayoff"></div>
        </div>

        <div v-if="showStatistics" data-dash-slot="dash-statistics"></div>
      </div>

      <div class="dash-col">
        <?php if($show_timecard){ ?>
        <section class="card">
          <div class="card-header">
            <h5 class="card-title mb-0">{{ t('お知らせ') }}</h5>
            <a class="btn btn-sm btn-primary" href="<?=$root?>forum/index.php">{{ t('もっと見る') }}</a>
          </div>
          <div class="card-body" v-pre>
            <ul class="dash-list">
              <?php foreach ((is_array($hash['forum']) ? $hash['forum'] : array()) as $row) { ?>
              <li>
                <span class="dash-time"><?=date('m/d', strtotime($row['forum_lastupdate']))?></span>
                <a class="dash-grow" href="<?=$root?>forum/view.php?id=<?=$row['id']?>"><?=$row['forum_title']?></a>
                <?php if (strtotime($row['created']) > strtotime('-1 week')) { ?><span class="badge bg-primary">NEW</span><?php } ?>
              </li>
              <?php } ?>
            </ul>
          </div>
        </section>
        <?php } ?>

        <section v-if="showSoumu" class="card" id="dash-soumu">
          <div class="card-header">
            <h5 class="card-title mb-0">{{ t('承認済（総務対応待ち）') }} <span v-if="soumu.data && !soumu.error" class="badge rounded-pill bg-danger ms-1">{{ soumu.data.total }}</span></h5>
            <a class="btn btn-sm btn-primary" :href="soumuUrl">{{ t('もっと見る') }}</a>
          </div>
          <dash-state :state="soumu" :empty="false" :t="t" @retry="loadSoumu">
            <ul class="dash-list">
              <li v-for="req in soumu.data.items" :key="req.id"><a class="dash-grow" :href="requestUrl(req.id)">{{ t(requestLabels[req.type] || req.type) }}</a><span class="dash-meta">{{ req.user_realname || req.user_id }}<br>{{ formatDate(req.created_at) }}</span></li>
            </ul>
          </dash-state>
        </section>

        <section v-if="showPending" class="card" id="dash-pending">
          <div class="card-header">
            <h5 class="card-title mb-0">{{ t('承認待ち') }} <span v-if="pending.data && !pending.error" class="badge rounded-pill bg-danger ms-1">{{ pending.data.total }}</span></h5>
            <a class="btn btn-sm btn-primary" :href="pendingUrl">{{ t('もっと見る') }}</a>
          </div>
          <dash-state :state="pending" :empty="false" :t="t" @retry="loadPending">
            <ul class="dash-list">
              <li v-for="req in pending.data.items" :key="req.id"><a class="dash-grow" :href="requestUrl(req.id)">{{ t(requestLabels[req.type] || req.type) }}</a><span class="dash-meta">{{ req.user_realname || req.user_id }}<br>{{ formatDate(req.created_at) }}</span></li>
            </ul>
          </dash-state>
        </section>

        <div v-if="showWork" data-dash-slot="dash-schedule"></div>
        <div v-if="showWork" data-dash-slot="dash-dayoff"></div>

        <section class="card" id="dash-weather">
          <div class="card-header">
            <h5 class="card-title mb-0">{{ t('天気予報') }} <small v-if="weather.data" class="text-body-secondary">{{ t(weather.data.city) }}</small></h5>
          </div>
          <dash-state :state="weather" :empty="false" :t="t" @retry="loadWeather">
            <div class="dash-weather-now">
              <i :class="weatherKind(weather.data.current.symbol).icon" aria-hidden="true"></i>
              <strong>{{ weather.data.current.temperature }}°C</strong>
              <span>{{ t(weatherKind(weather.data.current.symbol).label) }}<br><small>{{ t('湿度') }} {{ weather.data.current.humidity }}%・{{ t('風速') }} {{ weather.data.current.wind }}m/s</small></span>
            </div>
            <div class="dash-weather-hours" v-scrollbar="{ suppressScrollY: true }" tabindex="0" role="region" :aria-label="t('今日の時間別予報')">
              <ul>
                <li v-for="hour in weather.data.hours" :key="hour.time" :title="t(weatherKind(hour.symbol).label)">
                  <span>{{ Number(hour.time.slice(11, 13)) }}{{ t('時') }}</span>
                  <i :class="weatherKind(hour.symbol).icon" role="img" :aria-label="t(weatherKind(hour.symbol).label)"></i>
                  <strong>{{ hour.temperature }}°</strong>
                  <small>{{ hour.rain }}mm</small>
                </li>
              </ul>
            </div>
            <ul class="dash-weather-days">
              <li v-for="day in weather.data.days" :key="day.date" :title="t(weatherKind(day.symbol).label)">
                <span>{{ day.date === weather.data.today ? t('今日') : formatDate(day.date) }}</span>
                <i :class="weatherKind(day.symbol).icon" role="img" :aria-label="t(weatherKind(day.symbol).label)"></i>
                <span><span class="dash-weather-max">{{ day.max }}°</span> / <span class="dash-weather-min">{{ day.min }}°</span></span>
                <small><i class="fa fa-umbrella" aria-hidden="true"></i> {{ day.rain }}mm</small>
              </li>
            </ul>
            <small class="dash-weather-credit">{{ t('データ提供') }}: <a href="https://www.met.no/en" target="_blank" rel="noopener">MET Norway</a></small>
          </dash-state>
        </section>
      </div>
    </div>

    <div v-show="hover.row" id="dash-hover-card" ref="hoverCard" class="dash-hover-card card" role="tooltip" :style="hover.style">
      <template v-if="hover.row">
        <strong class="dash-hover-title">{{ hover.row.project_name }}</strong>
        <dl>
          <template v-for="line in projectLines(hover.row)" :key="line.label">
            <dt>{{ t(line.label) }}</dt>
            <dd><span v-if="line.badge" class="badge" :class="line.badge">{{ line.text }}</span><template v-else>{{ line.text }}</template> <span v-if="line.delivered" class="badge bg-label-success">{{ t('納品済み') }}</span></dd>
          </template>
        </dl>
      </template>
    </div>

    <div class="modal fade" ref="issueModal" tabindex="-1" aria-labelledby="dash-issue-title" aria-hidden="true">
      <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="dash-issue-title">{{ t(issueLabels[issues.type] || '') }} <small v-if="issues.data" class="text-body-secondary">({{ issues.data.total }})</small></h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" :aria-label="t('閉じる')"></button>
          </div>
          <div class="modal-body" v-scrollbar="{ suppressScrollX: true }">
            <dash-state :state="issues" :empty="!issues.data || !issues.data.items.length" :empty-text="t('該当する項目はありません')" :t="t" @retry="loadIssues(issues.page)">
              <table class="table dash-table">
                <thead><tr><th>ID</th><th>{{ t('工事番号') }}</th><th v-if="issues.type === 'unassigned'">{{ t('タスク') }}</th><th>{{ t('案件名') }}</th><th>{{ t('受注形態') }}</th><th>{{ t('部署') }}</th><th v-if="issues.type === 'unquoted' || issues.type === 'uninvoiced'">{{ t('ステータス') }}</th><th v-if="issues.type !== 'undated'">{{ t(issueDateLabels[issues.type] || '期限') }}</th></tr></thead>
                <tbody>
                  <tr v-for="row in issues.data.items" :key="(row.task_id || '') + '-' + row.project_id">
                    <td>{{ row.project_id }}</td>
                    <td>{{ row.construction_number || '-' }}</td>
                    <td v-if="issues.type === 'unassigned'"><a :href="taskUrl(row.project_id, row.task_id)">{{ row.task_title }}</a></td>
                    <td><a :href="projectUrl(row.project_id)" aria-describedby="dash-hover-card" @mouseenter="showProject(row, $event)" @mouseleave="hideProject" @focus="showProject(row, $event)" @blur="hideProject">{{ row.project_name }}</a></td>
                    <td><span v-for="type in orderTypes(row)" :key="type" class="badge me-1" :class="orderTypeClass(type)">{{ t(type) }}</span><template v-if="!orderTypes(row).length">-</template></td>
                    <td>{{ row.department_name }}</td>
                    <td v-if="issues.type === 'unquoted' || issues.type === 'uninvoiced'"><span class="badge" :class="projectStatus(row).className">{{ t(projectStatus(row).label) }}</span></td>
                    <td v-if="issues.type !== 'undated'" class="text-nowrap"><span v-if="row.kind" class="badge bg-label-primary me-1">{{ t(deadlineLabels[row.kind]) }}</span>{{ formatDate(row.due) }}</td>
                  </tr>
                </tbody>
              </table>
            </dash-state>
          </div>
          <div v-if="issuePages > 1" class="modal-footer justify-content-between">
            <button type="button" class="btn btn-sm btn-outline-primary" :disabled="issues.loading || issues.page <= 1" @click="loadIssues(issues.page - 1)">{{ t('前へ') }}</button>
            <span>{{ issues.page }} / {{ issuePages }}</span>
            <button type="button" class="btn btn-sm btn-outline-primary" :disabled="issues.loading || issues.page >= issuePages" @click="loadIssues(issues.page + 1)">{{ t('次へ') }}</button>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- dashboard.js moves these cards into their columns; they stay outside the Vue template because top.js owns their DOM -->
  <section class="card mt-4" id="dash-schedule">
    <div class="card-body app-calendar-wrapper"><div id="calendar"></div></div>
  </section>
  <section class="card mt-4" id="dash-dayoff">
    <div class="card-body app-calendar-wrapper"><div id="dayoff-calendar"></div></div>
  </section>
  <?php if($show_statistics) { ?>
  <section class="card mt-4" id="dash-statistics">
    <div class="card-header d-flex justify-content-between">
      <h5 class="card-title mb-0" data-i18n="勤怠統計">勤怠統計</h5>
      <div class="d-flex justify-content-end align-items-center gap-2">
        <select class="form-select select2" id="timecard-statistic-select" data-placeholder="メンバーを選択">
          <option value="all">すべて</option>
          <?php
          foreach ($memberList as $member) {
            echo '<option value="'.$member['id'].'">'.$member['name'].'</option>';
          }
          ?>
        </select>
        <?php if($_SESSION['authority'] == 'administrator' || $is_soumu_user) { ?>
          <button class="btn btn-primary text-nowrap flex-shrink-0" id="generate-statistic" data-i18n="更新">更新</button>
        <?php } ?>
      </div>
    </div>
    <div class="card-body">
      <p class="text-end mb-0"><small class="text-body-secondary" id="timecard-statistic-updated">Updated 1 month ago</small></p>
      <div id="timecard-statistic"></div>
    </div>
  </section>
<?php } ?>

<!-- Project Statistics Section -->
<?php if(false) { ?>
<div id="project-stats-section">
  <!-- Project Overview Cards -->
  <div class="row g-4 mt-1">
    <div class="col-md-6 col-xl-3">
      <div class="card project-stats-card">
        <div class="card-body">
          <div class="d-flex align-items-center">
            <div class="avatar avatar-md bg-label-primary rounded d-flex align-items-center justify-content-center">
              <i class="fas fa-project-diagram fs-4"></i>
            </div>
            <div class="ms-3">
              <h5 class="mb-0" id="total-projects">0</h5>
              <small class="text-muted">総案件数</small>
            </div>
          </div>
        </div>
      </div>
    </div>
    <div class="col-md-6 col-xl-3">
      <div class="card project-stats-card">
        <div class="card-body">
          <div class="d-flex align-items-center">
            <div class="avatar avatar-md bg-label-success rounded d-flex align-items-center justify-content-center">
              <i class="fas fa-play-circle fs-4"></i>
            </div>
            <div class="ms-3">
              <h5 class="mb-0" id="active-projects">0</h5>
              <small class="text-muted">進行中案件</small>
            </div>
          </div>
        </div>
      </div>
    </div>
    <div class="col-md-6 col-xl-3">
      <div class="card project-stats-card">
        <div class="card-body">
          <div class="d-flex align-items-center">
            <div class="avatar avatar-md bg-label-info rounded d-flex align-items-center justify-content-center">
              <i class="fas fa-check-circle fs-4"></i>
            </div>
            <div class="ms-3">
              <h5 class="mb-0" id="completed-projects">0</h5>
              <small class="text-muted">完了案件</small>
            </div>
          </div>
        </div>
      </div>
    </div>
    <div class="col-md-6 col-xl-3">
      <div class="card project-stats-card">
        <div class="card-body">
          <div class="d-flex align-items-center">
            <div class="avatar avatar-md bg-label-warning rounded d-flex align-items-center justify-content-center">
              <i class="fas fa-calendar-plus fs-4"></i>
            </div>
            <div class="ms-3">
              <h5 class="mb-0" id="new-this-month">0</h5>
              <small class="text-muted">新規案件</small>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Filters -->
  <div class="row g-4 mt-1">
    <div class="col-12">
      <div class="card">
        <div class="card-header d-flex justify-content-between">
          <h5 class="card-title mb-0">案件統計</h5>
          <select class="form-select" id="project-stats-department" style="width: 200px;">
            <option value="">すべての部署</option>
            <!-- Options will be loaded dynamically -->
          </select>
        </div>
        <div class="card-body">
          <!-- Monthly Stats Chart -->
          <div class="row g-4">
            <div class="col-md-6">
              <div class="card border">
                <div class="card-header">
                  <h5 class="card-title mb-0">月別案件統計</h5>
                </div>
                <div class="card-body">
                  <div id="monthly-stats-chart"></div>
                </div>
              </div>
            </div>
            <div class="col-md-6">
              <div class="card border">
                <div class="card-header">
                  <h5 class="card-title mb-0">部署別売上推移</h5>
                </div>
                <div class="card-body">
                  <div id="financial-chart"></div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

 
</div>
<?php } ?>
	
</div>
<!-- / Content -->
<?php
// top.js load sau FullCalendar (cuối file); bỏ auto-include từ View::heading()
$view->javascript = preg_replace('#<script[^>]*assets/js/top\.js[^>]*></script>\s*#', '', $view->javascript);
$view->footing();
?>
<script src="<?=$root?>assets/vendor/libs/apex-charts/apexcharts.js"></script>
<link rel="stylesheet" href="<?=ROOT?>assets/vendor/libs/fullcalendar/fullcalendar.css" />
<link rel="stylesheet" href="<?=ROOT?>assets/vendor/css/pages/app-calendar.css" />
<script src="<?=ROOT?>assets/vendor/libs/fullcalendar/fullcalendar.js"></script>
<script>
  <?php
    $cailyApiBase = getenv('CAILY_API_URL');
    if ($cailyApiBase === false || $cailyApiBase === '') {
      $cailyApiBase = 'https://group.caily.com.vn/api/index.php';
    }
    $cailyApiBase = rtrim($cailyApiBase, '?&');
    $dayoffApiUrl = $cailyApiBase . (strpos($cailyApiBase, '?') !== false ? '&' : '?') . 'type=get_dayoff_all_api&debug=1';
  ?>
  window.DAYOFF_API_URL = <?= json_encode($dayoffApiUrl, JSON_UNESCAPED_SLASHES) ?>;
</script>
<script src="<?=ROOT?>assets/js/dayoff-events.js?v=<?=CACHE_VERSION?>"></script>
<script src="<?=ROOT?>assets/js/top.js?v=<?=CACHE_VERSION?>"></script>
<script>
  window.DASHBOARD = <?= json_encode(array(
    'root' => $root,
    'canApprove' => (string)$_SESSION['group'] !== '7' && $can_approve_requests,
    'isSoumu' => (string)$_SESSION['group'] !== '7' && $is_soumu_user,
    'showRequests' => (string)$_SESSION['group'] !== '7',
    'showWork' => $show_work,
    'showStatistics' => $show_statistics,
  ), JSON_UNESCAPED_SLASHES) ?>;
</script>
<script src="<?=ROOT?>assets/js/dashboard.js?v=<?=CACHE_VERSION?>"></script>
