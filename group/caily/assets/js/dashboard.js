/* Home page work summary (index.php). Texts are Japanese keys translated by assets/json/locales. */
(function () {
  'use strict';

  const config = window.DASHBOARD || {};
  const API = '/api/index.php';
  const WEEKDAYS = { ja: ['日', '月', '火', '水', '木', '金', '土'], vi: ['CN', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7'] };

  const REQUEST_LABELS = {
    leave: '休暇届',
    outing: '外出申請書',
    trip: '出張申請書',
    holiday_work: '休日勤務申請書',
    overtime: '遅刻・早退・時間外勤務',
    attendance_correction: '勤怠打刻修正',
    travel_expense: '交通費精算書',
    expense: '経費精算書',
    trip_expense: '出張旅費精算書',
    commuting_allowance: '通勤手当申請書',
    purchase: '備品購入依頼書',
    it_support: 'ITサポート',
    call_recording: '通話録音確認'
  };
  const REQUEST_STATUSES = {
    pending: { label: '申請中', className: 'bg-label-primary' },
    approved: { label: '承認済（総務対応待ち）', className: 'bg-label-info' },
    rejected: { label: '却下', className: 'bg-label-danger' },
    completed: { label: '処理完了', className: 'bg-label-success' },
    draft: { label: '下書き', className: 'bg-label-secondary' }
  };

  const PROJECT_STATUSES = {
    draft: { label: '受付', className: 'bg-secondary' },
    open: { label: '納期検討', className: 'bg-info' },
    confirming: { label: '仮受', className: 'bg-info' },
    quotation: { label: '見積', className: 'bg-info' },
    contract: { label: '請負', className: 'bg-info' },
    waiting_documents: { label: '資料待ち', className: 'bg-warning' },
    in_progress: { label: '進行中', className: 'bg-primary' },
    calculation_completed: { label: '計算終了', className: 'bg-success' },
    application_in_progress: { label: '申請作業中', className: 'bg-primary' },
    waiting_invoice: { label: '請求待ち', className: 'bg-dark' }
  };

  /** Colours of 受注形態, as on 案件一覧 (project-list.js). */
  const ORDER_TYPE_CLASSES = { '修正': 'bg-warning', '新規': 'bg-primary', '新規修正': 'bg-success', '変更': 'bg-danger' };

  const WEATHER_KINDS = {
    clearsky: { label: '快晴', icon: 'fa fa-sun dash-weather-sun' },
    clearsky_night: { label: '快晴', icon: 'fa fa-moon dash-weather-moon' },
    fair: { label: '晴れ', icon: 'fa fa-sun dash-weather-sun' },
    fair_night: { label: '晴れ', icon: 'fa fa-moon dash-weather-moon' },
    partlycloudy: { label: '晴れ時々くもり', icon: 'fa fa-cloud-sun dash-weather-sun' },
    partlycloudy_night: { label: '晴れ時々くもり', icon: 'fa fa-cloud-moon dash-weather-moon' },
    cloudy: { label: 'くもり', icon: 'fa fa-cloud dash-weather-cloud' },
    fog: { label: '霧', icon: 'fa fa-smog dash-weather-cloud' },
    rain: { label: '雨', icon: 'fa fa-cloud-rain dash-weather-rain' },
    heavyrain: { label: '大雨', icon: 'fa fa-cloud-showers-heavy dash-weather-rain' },
    sleet: { label: 'みぞれ', icon: 'fa fa-snowflake dash-weather-rain' },
    snow: { label: '雪', icon: 'fa fa-snowflake dash-weather-rain' },
    thunder: { label: '雷雨', icon: 'fa fa-bolt dash-weather-sun' }
  };

  /** The API HTML-escapes every string; Vue escapes again on output, so undo it once here. */
  function decode(value) {
    if (Array.isArray(value)) return value.map(decode);
    if (value && typeof value === 'object') {
      return Object.fromEntries(Object.entries(value).map(function (entry) { return [entry[0], decode(entry[1])]; }));
    }
    if (typeof value !== 'string' || value.indexOf('&') === -1) return value;
    const area = document.createElement('textarea');
    area.innerHTML = value;
    return area.value;
  }

  async function get(params) {
    return checked(await axios.get(API, { params: params }));
  }

  async function post(params, data) {
    return checked(await axios.post(API, new URLSearchParams(data), { params: params }));
  }

  function checked(response) {
    if (!response.data || typeof response.data !== 'object' || response.data.error) {
      throw new Error((response.data && response.data.error) || 'Unexpected response');
    }
    return decode(response.data);
  }

  function today() {
    return moment.tz ? moment.tz('Asia/Tokyo') : moment();
  }

  function loadable() {
    return { loading: true, error: false, data: null };
  }

  /** v-scrollbar: theme scrollbar (Perfect Scrollbar); without the library the box scrolls natively. */
  const scrollbar = {
    mounted(el, binding) {
      if (typeof PerfectScrollbar === 'undefined') return;
      // 1px margin: fractional sizes round to a difference that is not a real overflow
      const bar = new PerfectScrollbar(el, Object.assign({ wheelPropagation: true, scrollXMarginOffset: 1, scrollYMarginOffset: 1 }, binding.value || {}));
      const observer = new ResizeObserver(function () { bar.update(); });
      observer.observe(el);
      el.dashScrollbar = { bar: bar, observer: observer };
    },
    updated(el) {
      if (el.dashScrollbar) el.dashScrollbar.bar.update();
    },
    beforeUnmount(el) {
      if (!el.dashScrollbar) return;
      el.dashScrollbar.observer.disconnect();
      el.dashScrollbar.bar.destroy();
      delete el.dashScrollbar;
    }
  };

  /** v-avatars: the site's user avatars (main.js) with their name tooltips; initials follow the language. */
  function disposeAvatars(el) {
    el.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (node) {
      const tooltip = bootstrap.Tooltip.getInstance(node);
      if (tooltip) tooltip.dispose();
    });
  }

  function drawAvatars(el, binding) {
    disposeAvatars(el);
    el.innerHTML = binding.value.users.map(function (user) {
      return renderUserAvatarHtml({
        realname: user.realname,
        userid: user.userid,
        userImage: user.user_image,
        user_ruby: user.user_ruby,
        size: '',
        pullUp: true
      });
    }).join('');
    el.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (node) { new bootstrap.Tooltip(node); });
  }

  const avatars = { mounted: drawAvatars, updated: drawAvatars, beforeUnmount: disposeAvatars };

  const DashState = {
    directives: { scrollbar: scrollbar },
    props: { state: Object, empty: Boolean, emptyText: String, t: Function },
    emits: ['retry'],
    template: `
      <div v-if="state.loading" class="dash-message" role="status"><span class="spinner-border spinner-border-sm me-2"></span>{{ t('読み込み中...') }}</div>
      <div v-else-if="state.error" class="dash-message" role="alert">{{ t('データの読み込みに失敗しました') }}
        <button type="button" class="btn btn-sm btn-outline-primary ms-2" @click="$emit('retry')">{{ t('再試行') }}</button></div>
      <div v-else-if="empty" class="dash-message">{{ emptyText }}</div>
      <div v-else class="card-body" v-scrollbar="{ suppressScrollY: true }"><slot></slot></div>`
  };

  function mount() {
    const el = document.getElementById('dashboardApp');
    if (!el) return;

    Vue.createApp({
      components: { DashState: DashState },
      directives: { scrollbar: scrollbar, avatars: avatars },
      data() {
        return {
          root: config.root || '/',
          canApprove: !!config.canApprove,
          isSoumu: !!config.isSoumu,
          soumuUrl: (config.root || '/') + 'form/index.php?status=approved&tab=all',
          pendingUrl: (config.root || '/') + 'form/index.php?status=pending&tab=all&assigned_approver=1',
          showRequests: !!config.showRequests,
          showWork: !!config.showWork,
          showStatistics: !!config.showStatistics,
          language: 'ja',
          translationRevision: 0,
          work: loadable(),
          pending: loadable(),
          soumu: loadable(),
          recent: loadable(),
          mine: loadable(),
          weather: loadable(),
          position: null,
          issues: Object.assign(loadable(), { type: '', page: 1 }),
          hover: { row: null, style: {} },
          issueTypes: ['unassigned', 'overdue', 'undated', 'unquoted', 'uninvoiced'],
          issueLabels: { unassigned: '未割当タスク', overdue: '納期超過案件', undated: '納期未設定', unquoted: '未見積案件', uninvoiced: '未請求案件' },
          issueDateLabels: { unquoted: '登録日', uninvoiced: '見積日' },
          deadlineLabels: { caily_nouki: 'CAILY納期', guis_nouki: 'GUIS納期', end_date: '期限日' },
          requestLabels: REQUEST_LABELS,
          requestStatuses: REQUEST_STATUSES
        };
      },
      mounted() {
        // Capture: the lists scroll inside their own boxes
        window.addEventListener('scroll', this.hideProject, { passive: true, capture: true });
        this.$refs.issueModal.addEventListener('hide.bs.modal', this.hideProject);
        this.placeCards();
      },
      watch: {
        calendarsInMain() {
          this.$nextTick(this.placeCards);
        }
      },
      computed: {
        /** Only with at least one task; a failed load stays visible so it can be retried. */
        showTasks() {
          return this.showWork && (this.work.error || !!(this.work.data && this.work.data.tasks.items.length));
        },
        showDeadlines() {
          return this.showWork && (this.work.error || !!(this.work.data && this.work.data.deadlines.items.length));
        },
        /** The calendars fill the main column when it has no list of its own. */
        calendarsInMain() {
          if (!this.showWork) return true;
          if (this.work.loading || (this.showRequests && this.recent.loading)) return false;
          return !this.showTasks && !this.showDeadlines && !this.visibleIssueTypes.length && !this.showRecent;
        },
        /** Only with at least one request to approve; a failed load stays visible so it can be retried. */
        showPending() {
          return this.canApprove && (this.pending.error || !!(this.pending.data && this.pending.data.total > 0));
        },
        /** 総務 only: approved requests waiting for them, as counted by the menu badge. */
        showSoumu() {
          return this.isSoumu && (this.soumu.error || !!(this.soumu.data && this.soumu.data.total > 0));
        },
        /** Only with at least one request; a failed load stays visible so it can be retried. */
        showRecent() {
          return this.showRequests && (this.recent.error || !!(this.recent.data && this.recent.data.items.length));
        },
        tiles() {
          const data = this.work.data;
          const value = function (state, number) {
            return state.loading ? '…' : (state.error ? '-' : number);
          };
          const tiles = [];
          if (this.showTasks) {
            const overdue = data ? Number(data.tasks.overdue) : 0;
            tiles.push(
              { key: 'tasks', label: '自分のタスク', icon: 'fa fa-tasks', tone: 'bg-label-primary', value: value(this.work, data && data.tasks.total), target: 'dash-tasks' },
              { key: 'overdue', label: '期限超過タスク', icon: 'fa fa-exclamation-triangle', tone: 'bg-label-warning', danger: overdue > 0, value: value(this.work, data && data.tasks.overdue), target: 'dash-tasks' }
            );
          }
          if (this.showDeadlines) {
            tiles.push({ key: 'deadlines', label: '7日以内の納期案件', icon: 'fa fa-calendar-check', tone: 'bg-label-success', value: value(this.work, data && data.deadlines.total), target: 'dash-deadlines' });
          }
          if (this.showRequests && !this.canApprove) {
            tiles.push({ key: 'mine', label: '申請中', icon: 'fa fa-hourglass-half', tone: 'bg-label-warning', value: value(this.mine, this.mine.data && this.mine.data.total), target: 'dash-recent' });
          }
          return tiles;
        },
        /** The server sends only the counts this user may see. */
        visibleIssueTypes() {
          const department = (this.work.data && this.work.data.department) || {};
          return this.issueTypes.filter(function (type) { return type in department; });
        },
        issuePages() {
          return this.issues.data ? Math.ceil(Number(this.issues.data.total) / Number(this.issues.data.per_page)) : 0;
        }
      },
      created() {
        const self = this;
        if (typeof i18next !== 'undefined') {
          const refresh = function () {
            self.language = i18next.language || 'ja';
            self.translationRevision += 1;
          };
          if (i18next.isInitialized) refresh();
          i18next.on('initialized', refresh);
          i18next.on('loaded', refresh);
          i18next.on('languageChanged', refresh);
        }
        if (this.showWork) this.loadWork();
        if (this.canApprove) this.loadPending();
        if (this.isSoumu) this.loadSoumu();
        this.startWeather();
        if (this.showRequests) this.loadRecent();
        if (this.showRequests && !this.canApprove) this.loadMine();
      },
      methods: {
        t(key, values) {
          // Reading the revision makes every translated text re-render when a locale arrives.
          let text = key;
          if (this.translationRevision > 0 && key && i18next.exists(key, { keySeparator: false, nsSeparator: false })) {
            text = i18next.t(key, { keySeparator: false, nsSeparator: false });
          }
          return Object.keys(values || {}).reduce(function (result, name) {
            return result.replace('{' + name + '}', values[name]);
          }, text);
        },
        async load(state, request) {
          // Only the latest request of a section may write to it.
          const ticket = state.ticket = (state.ticket || 0) + 1;
          state.loading = true;
          state.error = false;
          let data = null;
          let failed = false;
          try {
            data = await request();
          } catch (error) {
            console.warn('Dashboard request failed', error);
            failed = true;
          }
          if (state.ticket !== ticket) return;
          if (!failed) state.data = data;
          state.error = failed;
          state.loading = false;
        },
        loadWork() {
          return this.load(this.work, function () { return get({ model: 'dashboard', method: 'summary' }); });
        },
        async requests(params) {
          const body = await get(Object.assign({ model: 'request', method: 'list', page: 1, per_page: 5, sort_by: 'created_at', sort_dir: 'desc' }, params));
          const items = Array.isArray(body) ? body : (body.data || []);
          return { items: items.slice(0, 5), total: body.pagination ? Number(body.pagination.total) : items.length };
        },
        /**
         * Weather where the user is, if they allow it; until then, and when they refuse, for their 支店.
         * The browser asks once and remembers the answer.
         */
        async startWeather() {
          const self = this;
          let permission = 'prompt';
          try {
            permission = (await navigator.permissions.query({ name: 'geolocation' })).state;
          } catch (error) { /* older browsers: just ask */ }
          if (!navigator.geolocation || !window.isSecureContext) permission = 'denied';
          if (permission !== 'granted') this.loadWeather();
          if (permission === 'denied') return;
          navigator.geolocation.getCurrentPosition(function (position) {
            // About 10 km is enough for a forecast; the exact position never leaves the browser.
            self.position = {
              lat: position.coords.latitude.toFixed(1),
              lon: position.coords.longitude.toFixed(1)
            };
            self.loadWeather();
          }, function () {
            if (permission === 'granted') self.loadWeather();
          }, { timeout: 10000, maximumAge: 3600000 });
        },
        loadWeather() {
          const self = this;
          return this.load(this.weather, function () {
            const timezone = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
            return post({ model: 'weather', method: 'forecast' }, Object.assign({ timezone: timezone }, self.position));
          });
        },
        weatherKind(symbol) {
          return WEATHER_KINDS[symbol] || WEATHER_KINDS.cloudy;
        },
        loadPending() {
          const self = this;
          // assigned_approver: administrators and 総務 could see everybody's; show only their own to approve
          return this.load(this.pending, function () { return self.requests({ approval_queue: 1, assigned_approver: 1, status: 'pending' }); });
        },
        loadSoumu() {
          const self = this;
          return this.load(this.soumu, function () { return self.requests({ badge: 1 }); });
        },
        loadRecent() {
          const self = this;
          return this.load(this.recent, function () { return self.requests({ user_id: USER_ID }); });
        },
        loadMine() {
          const self = this;
          return this.load(this.mine, function () { return self.requests({ user_id: USER_ID, status: 'pending', per_page: 1 }); });
        },
        openIssues(type) {
          this.issues.type = type;
          this.issues.data = null;
          bootstrap.Modal.getOrCreateInstance(this.$refs.issueModal).show();
          this.loadIssues(1);
        },
        loadIssues(page) {
          const type = this.issues.type;
          this.issues.page = page;
          return this.load(this.issues, function () { return get({ model: 'dashboard', method: 'issues', type: type, page: page }); });
        },
        formatDate(value) {
          const date = value ? moment(String(value).slice(0, 10), 'YYYY-MM-DD') : null;
          if (!date || !date.isValid()) return '-';
          const names = WEEKDAYS[this.language] || WEEKDAYS.ja;
          const format = date.year() === today().year() ? 'M/D' : 'YYYY/M/D';
          return date.format(format) + '(' + names[date.day()] + ')';
        },
        dueBadge(row) {
          if (String(row.overdue) === '1') return { text: this.t('期限超過'), className: 'bg-label-danger' };
          if (!row.due) return { text: this.t('期限なし'), className: 'bg-label-secondary' };
          const days = Number(row.days_left);
          if (days <= 0) return { text: this.t('今日'), className: 'bg-label-warning' };
          return { text: this.t('あと{n}日', { n: days }), className: days <= 2 ? 'bg-label-primary' : 'bg-label-secondary' };
        },
        /** Puts the cards of top.js into their columns; moving a node keeps the references and listeners it holds. */
        placeCards() {
          const place = this.calendarsInMain ? 'main' : 'side';
          document.querySelectorAll('#dashboardApp [data-dash-slot]').forEach(function (slot) {
            const card = document.getElementById(slot.dataset.dashSlot);
            const area = slot.closest('[data-dash-place]');
            if (!card || (area && area.dataset.dashPlace !== place)) return;
            card.classList.remove('mt-4');
            slot.appendChild(card);
          });
        },
        projectStatus(row) {
          const key = (row.detail || {}).status;
          return PROJECT_STATUSES[key] || { label: key || '-', className: 'bg-secondary' };
        },
        orderTypes(row) {
          const types = String((row.detail || {}).project_order_type || '').split(',');
          return types.map(function (type) { return type.trim(); }).filter(Boolean);
        },
        orderTypeClass(type) {
          return ORDER_TYPE_CLASSES[type] || 'bg-info';
        },
        /** Filled-in lines of the hover card. */
        projectLines(row) {
          const self = this;
          const detail = row.detail || {};
          const status = this.projectStatus(row);
          const delivered = function (value) { return String(value || '').indexOf('納品済み') !== -1; };
          const date = function (value) { return value ? self.formatDate(value) : ''; };
          return [
            { label: 'ID', text: row.project_id },
            { label: '工事番号', text: detail.construction_number },
            { label: '会社名', text: detail.company_name },
            { label: '支店名', text: detail.branch_name },
            { label: '担当様', text: detail.contact_name },
            { label: '部署', text: detail.department_name },
            { label: 'ステータス', text: this.t(status.label), badge: status.className },
            { label: 'CAILY納期', text: date(detail.caily_nouki), delivered: delivered(detail.caily_nouki_status) },
            { label: 'GUIS納期', text: date(detail.guis_nouki), delivered: delivered(detail.guis_nouki_status) },
            { label: '期限日', text: date(detail.end_date) },
            { label: '進捗', text: row.progress + '%' },
            { label: '担当', text: row.managers.map(function (user) { return user.realname; }).join('、') },
            { label: 'メンバー', text: row.members }
          ].filter(function (line) { return line.text; });
        },
        async showProject(row, event) {
          const link = event.currentTarget;
          this.hover.style = { visibility: 'hidden', left: 0, top: 0 };
          this.hover.row = row;
          await this.$nextTick();
          const card = this.$refs.hoverCard;
          if (this.hover.row !== row || !card) return;
          const margin = 8;
          const box = link.getBoundingClientRect();
          const below = box.bottom + margin + card.offsetHeight <= window.innerHeight;
          const left = Math.min(box.left, window.innerWidth - card.offsetWidth - margin);
          const top = below ? box.bottom + margin : box.top - card.offsetHeight - margin;
          this.hover.style = { left: Math.max(margin, left) + 'px', top: Math.max(margin, top) + 'px' };
        },
        hideProject() {
          this.hover.row = null;
        },
        projectUrl(id) {
          return this.root + 'project/detail.php?id=' + encodeURIComponent(id);
        },
        taskUrl(projectId, taskId) {
          return this.root + 'project/task.php?project_id=' + encodeURIComponent(projectId) + '&task_id=' + encodeURIComponent(taskId);
        },
        requestUrl(id) {
          return this.root + 'form/detail.php?id=' + encodeURIComponent(id);
        },
        scrollToCard(id) {
          const card = document.getElementById(id);
          if (card) card.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
      }
    }).mount(el);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mount);
  } else {
    mount();
  }
})();
