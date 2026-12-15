// Firebase Notification Manager
class NotificationManager {
    constructor() {
        this.notifications = [];
        this.isConnected = false;
        this.firebase = null;
        this.database = null;
        this.userId = USER_ID || '';
        this.userRole = USER_ROLE || '';
        this.notificationPermission = 'default';
        this.originalTitle = document.title;
        this.flashInterval = null;
        this.isFlashing = false;
        this.bridgeHealthUrl = 'http://127.0.0.1:34567/health';
        this.bridgeShowUrlCandidates = [
            'http://127.0.0.1:34567/window/show',
            'http://127.0.0.1:34567/show-window',
            'http://127.0.0.1:34567/focus-window'
        ];
        this.bridgeNotifyUrl = 'http://127.0.0.1:34567/get_notify';
        this.bridgeStatus = {
            ok: false,
            checkedAt: 0,
            userId: ''
        };
        this.autoRefreshMs = 30000;
        this.autoRefreshTimer = null;
        this.isSyncingLatest = false;
        this.pageSize = 30;
        this.lists = { project: [], soumu: [] };
        this.hasMore = { project: false, soumu: false };
        this.unread = { total: 0, project: 0, soumu: 0, important: 0 };
        this.unreadByFilter = {
            project: { all: 0, own: 0, other: 0, important: 0 },
            soumu: { all: 0, important: 0 }
        };
        this.filters = { scope: 'all', unread: false, important: false };
        try {
            const saved = JSON.parse(sessionStorage.getItem('notification_filters') || 'null');
            if (saved && typeof saved === 'object') {
                this.filters.scope = ['all', 'own', 'other'].includes(saved.scope) ? saved.scope : 'all';
                this.filters.unread = !!saved.unread;
                this.filters.important = !!saved.important;
            }
        } catch (e) { /* ignore */ }
        this.init();
    }
    
    async init() {
        try {
            
            // Request notification permission
            await this.requestNotificationPermission();
            
            // Load Firebase SDK
            await this.loadFirebaseSDK();
            
            // Get Firebase config
            const config = await this.getFirebaseConfig();
            if (!config) {
                console.error('Failed to get Firebase configuration');
                return;
            }
            
            // Initialize Firebase
            this.firebase = firebase.initializeApp(config);
            this.database = this.firebase.database();
            
            // Đăng ký userId vào danh sách connected_users
            this.registerConnectedUser();
            
            // Lắng nghe thay đổi danh sách connected_users
            this.listenConnectedUsers();
            
            // Đọc last_notification_id khi load trang
            await this.syncLatestNotification();
            this.renderNotificationList();
            this.listenLastNotificationId();
            this.startAutoRefreshNotifications();
            this.setupMarkAll();
            this.setupFilters();
            this.setupSettingsPanel();
            this.setupI18n();
            
            // Thông báo đã sẵn sàng
            document.dispatchEvent(new Event('notificationManagerReady'));
            
            // Setup page visibility listener để dừng flash khi user quay lại tab
            this.setupPageVisibilityListener();
            this.setupElectronWindowTrigger();
            
        } catch (error) {
            console.error('Failed to initialize Firebase Notification Manager:', error);
        }
    }

    startAutoRefreshNotifications() {
        if (!this.userId || this.autoRefreshTimer) return;
        this.autoRefreshTimer = setInterval(async () => {
            await this.syncLatestNotification();
            this.renderNotificationList();
        }, this.autoRefreshMs);
    }
    
    setupPageVisibilityListener() {
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) {
                // User quay lại tab, dừng flash và restore title
                this.stopFlashingTitle();
            }
        });
        
        // Dừng flash khi window được focus
        window.addEventListener('focus', () => {
            this.stopFlashingTitle();
        });
    }

    async isNotificationBridgeOpen() {
        const now = Date.now();
        // Cache ngắn để tránh gọi health endpoint quá dày.
        if ((now - this.bridgeStatus.checkedAt) < 5000) {
            return this.bridgeStatus.ok === true;
        }

        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 1500);
        try {
            const response = await fetch(this.bridgeHealthUrl, {
                method: 'GET',
                signal: controller.signal
            });
            if (!response.ok) {
                this.bridgeStatus = { ok: false, checkedAt: now, userId: '' };
                return false;
            }
            const body = await response.json();
            const isOk = !!(body && body.ok === true);
            const appUserId = body && (body.userId || body.storedUserId)
                ? String(body.userId || body.storedUserId).trim()
                : '';
            this.bridgeStatus = { ok: isOk, checkedAt: now, userId: appUserId };
            return isOk;
        } catch (e) {
            this.bridgeStatus = { ok: false, checkedAt: now, userId: '' };
            return false;
        } finally {
            clearTimeout(timeout);
        }
    }

    /**
     * Only restore/focus GUIS Plus when the app session userid matches the web user.
     */
    canRestoreAppForCurrentUser() {
        const webUserId = String(this.userId || (typeof USER_ID !== 'undefined' ? USER_ID : '') || '').trim().toLowerCase();
        const appUserId = String(this.bridgeStatus.userId || '').trim().toLowerCase();
        if (!webUserId) return false;
        // App online but not logged in yet → allow restore (may open login)
        if (!appUserId) return true;
        return webUserId === appUserId;
    }

    async callBridgeAction(url, method) {
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 1200);
        const webUserId = String(this.userId || (typeof USER_ID !== 'undefined' ? USER_ID : '') || '').trim();
        try {
            let targetUrl = url;
            if (webUserId) {
                const sep = url.indexOf('?') >= 0 ? '&' : '?';
                targetUrl = url + sep + 'userId=' + encodeURIComponent(webUserId);
            }
            const options = {
                method,
                signal: controller.signal
            };
            if (method === 'POST') {
                options.headers = { 'Content-Type': 'application/json' };
                options.body = JSON.stringify({
                    action: 'show-window',
                    userId: webUserId,
                    user_id: webUserId
                });
            }

            const response = await fetch(targetUrl, options);
            if (!response.ok) return false;
            if (response.status === 204) return true;

            const text = await response.text();
            if (!text) return true;
            try {
                const body = JSON.parse(text);
                // Treat userid mismatch as "not shown" so web keeps the dropdown open
                if (body && body.skipped && body.reason === 'userid-mismatch') {
                    return false;
                }
                return body.ok !== false;
            } catch (e) {
                return true;
            }
        } catch (e) {
            return false;
        } finally {
            clearTimeout(timeout);
        }
    }

    async requestElectronShowWindow() {
        // Refresh bridge health (and app userid) if stale
        await this.isNotificationBridgeOpen();
        if (!this.canRestoreAppForCurrentUser()) {
            console.log('[notification] Skip Electron restore — web userid differs from app userid', {
                web: this.userId,
                app: this.bridgeStatus.userId
            });
            return false;
        }
        for (const url of this.bridgeShowUrlCandidates) {
            const postOk = await this.callBridgeAction(url, 'POST');
            if (postOk) return true;
            const getOk = await this.callBridgeAction(url, 'GET');
            if (getOk) return true;
        }
        return false;
    }

    async notifyBridgeNewNotification() {
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 1200);
        try {
            const postRes = await fetch(this.bridgeNotifyUrl, {
                method: 'POST',
                signal: controller.signal
            });
            if (postRes.ok) return true;
        } catch (e) {
            // ignore and fallback to GET
        } finally {
            clearTimeout(timeout);
        }

        try {
            const getRes = await fetch(this.bridgeNotifyUrl, {
                method: 'GET'
            });
            return getRes.ok;
        } catch (e) {
            return false;
        }
    }

    setupElectronWindowTrigger() {
        const trigger = document.getElementById('open_electron_window_trigger');
        const menu = document.getElementById('notification_list');
        const dropdownRoot = trigger ? trigger.closest('.dropdown') : null;
        if (!trigger || !menu || !dropdownRoot) return;

        const openDropdown = () => {
            menu.classList.add('show');
            dropdownRoot.classList.add('show');
            trigger.setAttribute('aria-expanded', 'true');
        };
        const closeDropdown = () => {
            menu.classList.remove('show');
            dropdownRoot.classList.remove('show');
            trigger.setAttribute('aria-expanded', 'false');
        };
        const toggleDropdown = () => {
            if (menu.classList.contains('show')) {
                closeDropdown();
            } else {
                openDropdown();
            }
        };

        document.addEventListener('click', (event) => {
            // composedPath: the clicked node may already be replaced by a re-render of the list
            const path = typeof event.composedPath === 'function' ? event.composedPath() : [];
            if (!dropdownRoot.contains(event.target) && !path.includes(dropdownRoot)) {
                closeDropdown();
            }
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                closeDropdown();
            }
        });

        trigger.addEventListener('click', async (event) => {
            // Chặn bubbling mặc định; dropdown được toggle thủ công để tránh mở đồng thời với app.
            event.preventDefault();
            event.stopPropagation();
            if (typeof event.stopImmediatePropagation === 'function') {
                event.stopImmediatePropagation();
            }

            const now = Date.now();
            const hasFreshBridgeStatus = (now - this.bridgeStatus.checkedAt) < 5000;
            // Không có trạng thái bridge mới -> mở dropdown ngay để không bị delay.
            if (!hasFreshBridgeStatus) {
                toggleDropdown();

                // Thử show app ở background chỉ khi cùng userid
                this.requestElectronShowWindow().then((shown) => {
                    if (shown) {
                        closeDropdown();
                    }
                });
                return;
            }

            if (!this.bridgeStatus.ok || !this.canRestoreAppForCurrentUser()) {
                toggleDropdown();
                return;
            }

            const shown = await this.requestElectronShowWindow();
            if (shown) {
                closeDropdown();
            } else {
                // Bridge có thể đang chạy nhưng userid khác / show thất bại -> fallback dropdown web.
                toggleDropdown();
            }
        });
    }
    
    /**
     * Flash window title để thu hút sự chú ý khi có notification mới
     */
    startFlashingTitle(notificationTitle = '新しい通知') {
        // Chỉ flash nếu tab không active
        if (document.hidden || !document.hasFocus()) {
            if (this.isFlashing) return; // Đã đang flash rồi
            
            this.isFlashing = true;
            let isOriginal = true;
            
            this.flashInterval = setInterval(() => {
                if (document.hidden || !document.hasFocus()) {
                    document.title = isOriginal ? `🔔 ${notificationTitle} - ${this.originalTitle}` : this.originalTitle;
                    isOriginal = !isOriginal;
                } else {
                    // Tab đã active, dừng flash
                    this.stopFlashingTitle();
                }
            }, 1000); // Nhấp nháy mỗi 1 giây
        }
    }
    
    /**
     * Dừng flash và restore title gốc
     */
    stopFlashingTitle() {
        if (this.flashInterval) {
            clearInterval(this.flashInterval);
            this.flashInterval = null;
        }
        this.isFlashing = false;
        document.title = this.originalTitle;
    }
    
    async loadFirebaseSDK() {
        return new Promise((resolve, reject) => {
            
            // Check if Firebase is already loaded
            if (window.firebase) {
                resolve();
                return;
            }
            
            // Load Firebase SDK v9 (modular version)
            const script = document.createElement('script');
            script.src = 'https://www.gstatic.com/firebasejs/9.22.0/firebase-app-compat.js';
            script.onload = () => {
                const dbScript = document.createElement('script');
                dbScript.src = 'https://www.gstatic.com/firebasejs/9.22.0/firebase-database-compat.js';
                dbScript.onload = () => {
                    resolve();
                };
                dbScript.onerror = (e) => {
                    console.error('Failed to load Firebase Database SDK');
                    reject(e);
                };
                document.head.appendChild(dbScript);
            };
            script.onerror = (e) => {
                console.error('Failed to load Firebase App SDK');
                reject(e);
            };
            document.head.appendChild(script);
        });
    }
    
    async getFirebaseConfig() {
        try {
            const response = await fetch('/api/NotificationAPI.php?method=get_config', {
            });
            const config = await response.json();
            
            if (config.error) {
                console.error('Firebase config error:', config.error);
                return null;
            }
            
            return config;
        } catch (error) {
            console.error('Failed to get Firebase config:', error);
            return null;
        }
    }
    
    // async handleNotification(notification) {
    //     console.log(notification);
    //     if (notification && notification.data.notification_id) {
    //         // Kiểm tra nếu notification_id đã có trong danh sách thì không fetch lại
    //         if (this.notifications.some(n => n.id == notification.data.notification_id)) {
    //             return;
    //         }
    //         const notif = await this.fetchNotificationDetail(notification.data.notification_id);
    //         if (notif) {
    //             this.notifications.unshift(notif);
    //             this.updateNotificationCount();
    //             this.renderNotificationList();
    //             this.showWindowsNotification(notif);
    //         }
    //     }
    // }
    
    // // Lấy danh sách thông báo mới nhất từ API
    // async fetchNotificationsFromAPI() {
    //     if (!this.userId) return;
    //     try {
    //         const response = await fetch(`/api/NotificationAPI.php?method=get_notifications&user_id=${encodeURIComponent(this.userId)}&limit=20`);
    //         const result = await response.json();
    //         if (result.notifications) {
    //             this.notifications = result.notifications;
    //             this.updateNotificationCount();
    //             this.renderNotificationList();
    //         }
    //     } catch (e) {
    //         console.error('Failed to fetch notifications from API', e);
    //     }
    // }
    
    // ===== i18n =====

    /** Translates a Japanese key with i18next (vi.json); returns the key when there is no translation. */
    t(key, vars = null) {
        let out = key;
        try {
            if (typeof i18next !== 'undefined' && i18next.t && i18next.isInitialized) {
                const tr = i18next.t(key);
                if (typeof tr === 'string' && tr) out = tr;
            }
        } catch (e) { /* keep key */ }
        if (vars) {
            Object.keys(vars).forEach((k) => {
                out = out.split('{{' + k + '}}').join(String(vars[k]));
            });
        }
        return out;
    }

    /** title / aria-label of the bell controls (data-i18n only covers text). */
    localizeNotificationChrome() {
        document.querySelectorAll('#notification_list [data-i18n-title]').forEach((el) => {
            const text = this.t(el.getAttribute('data-i18n-title'));
            if (el.hasAttribute('title')) el.setAttribute('title', text);
            if (el.hasAttribute('aria-label')) el.setAttribute('aria-label', text);
        });
    }

    setupI18n() {
        if (typeof i18next === 'undefined' || !i18next.on) return;
        const refresh = () => {
            this.localizeNotificationChrome();
            this.renderNotificationList();
        };
        i18next.on('initialized', refresh);
        i18next.on('languageChanged', refresh);
        i18next.on('loaded', refresh);
        if (i18next.isInitialized) refresh();
    }

    // ===== 通知リスト: data =====

    apiUrl(params) {
        const qs = new URLSearchParams(Object.assign({ user_id: this.userId }, params));
        return `/api/NotificationAPI.php?${qs.toString()}`;
    }

    /** Query for one tab, with the active filters (自部署/他部署 only applies to 案件). */
    listQuery(category, extra = {}) {
        const f = this.filters;
        const q = { method: 'get_notifications', category, limit: String(this.pageSize) };
        if (category === 'project' && f.scope !== 'all') q.scope = f.scope;
        if (f.unread) q.unread = '1';
        if (f.important) q.important = '1';
        return Object.assign(q, extra);
    }

    rebuildNotificationIndex() {
        this.notifications = [...this.lists.project, ...this.lists.soumu];
    }

    applyUnreadFromServer(result) {
        if (result && result.unread) {
            this.unread = {
                total: Number(result.unread.total) || 0,
                project: Number(result.unread.project) || 0,
                soumu: Number(result.unread.soumu) || 0,
                important: Number(result.unread.important) || 0
            };
            const f = result.unread.filters;
            if (f && f.project && f.soumu) {
                this.unreadByFilter = {
                    project: {
                        all: Number(f.project.all) || 0,
                        own: Number(f.project.own) || 0,
                        other: Number(f.project.other) || 0,
                        important: Number(f.project.important) || 0
                    },
                    soumu: {
                        all: Number(f.soumu.all) || 0,
                        important: Number(f.soumu.important) || 0
                    }
                };
            }
        }
    }

    /** Unread counts on the filter chips, for the tab that is shown. */
    updateFilterCounts() {
        const bar = document.getElementById('notification_filters');
        if (!bar) return;
        const counts = this.unreadByFilter[this.activeCategory()] || {};
        bar.querySelectorAll('[data-noti-count]').forEach((el) => {
            const n = Number(counts[el.getAttribute('data-noti-count')]) || 0;
            el.textContent = n > 0 ? (n > 99 ? '99+' : String(n)) : '';
        });
    }

    // Lấy chi tiết 1 notification từ API (theo notification_id)
    async fetchNotificationDetail(notification_id) {
        if (!notification_id) return null;
        try {
            const response = await fetch(this.apiUrl({ method: 'get_notifications', id: String(notification_id), limit: '1' }));
            if (!response.ok) return null;
            const result = await response.json();
            this.applyUnreadFromServer(result);
            if (result.notifications && result.notifications.length > 0) {
                return result.notifications.find(n => n.id == notification_id) || null;
            }
        } catch (e) {
            console.error('Failed to fetch notification detail', e);
        }
        return null;
    }

    /**
     * Reloads both tabs with the current filters. A call made while a reload is running
     * (e.g. two filter chips clicked quickly) waits for it and then reloads once more.
     */
    async syncLatestNotification() {
        if (!this.userId) return;
        if (this.isSyncingLatest) {
            this.syncAgain = true;
            return this.syncPromise;
        }
        this.isSyncingLatest = true;
        this.syncPromise = (async () => {
            do {
                this.syncAgain = false;
                await this.fetchLists();
            } while (this.syncAgain);
        })();
        try {
            await this.syncPromise;
        } finally {
            this.isSyncingLatest = false;
        }
    }

    async fetchLists() {
        try {
            const [project, soumu] = await Promise.all(['project', 'soumu'].map(async (cat) => {
                const response = await fetch(this.apiUrl(this.listQuery(cat)));
                if (!response.ok) throw new Error('HTTP ' + response.status);
                return response.json();
            }));
            this.lists.project = Array.isArray(project.notifications) ? project.notifications : [];
            this.lists.soumu = Array.isArray(soumu.notifications) ? soumu.notifications : [];
            this.hasMore.project = !!project.has_more;
            this.hasMore.soumu = !!soumu.has_more;
            this.applyUnreadFromServer(project);
        } catch (e) {
            // Keep the last list on a network error instead of blanking the bell
            console.error('Failed to sync notifications', e);
        } finally {
            this.rebuildNotificationIndex();
            this.updateNotificationCount();
        }
    }

    async loadMore(category) {
        const list = this.lists[category] || [];
        const last = list[list.length - 1];
        if (!last) return;
        try {
            const response = await fetch(this.apiUrl(this.listQuery(category, { before_id: String(last.id) })));
            if (!response.ok) return;
            const result = await response.json();
            const more = Array.isArray(result.notifications) ? result.notifications : [];
            const known = new Set(list.map(n => String(n.id)));
            this.lists[category] = list.concat(more.filter(n => !known.has(String(n.id))));
            this.hasMore[category] = !!result.has_more;
            this.applyUnreadFromServer(result);
            this.rebuildNotificationIndex();
            this.renderNotificationList();
        } catch (e) {
            console.error('Failed to load more notifications', e);
        }
    }

    isSoumuNotification(n) {
        const ev = (n.event || '').toString();
        return ev.startsWith('form') || ev.startsWith('other');
    }

    parseData(n) {
        if (!n || !n.data) return {};
        if (typeof n.data !== 'string') return n.data;
        try {
            return JSON.parse(n.data) || {};
        } catch (e) {
            return {};
        }
    }

    isImportant(n) {
        // 重要 only when the user marked this kind of notification 重要 in 通知設定
        return Number(n.user_important) === 1;
    }

    // ===== 通知リスト: view =====

    /** Icon and colour per kind of event (icons limited to the bundled tabler set). */
    eventStyle(event) {
        const ev = (event || '').toString();
        const map = [
            ['project_linked_completed', 'tabler-check', 'success'],
            ['project_linked_delivered', 'tabler-file-export', 'success'],
            ['project_linked_schedule_changed', 'tabler-calendar-event', 'warning'],
            ['project_caily_nouki_updated', 'tabler-file-export', 'success'],
            ['project_guis_nouki_updated', 'tabler-file-export', 'success'],
            ['project_status_changed', 'tabler-refresh', 'warning'],
            ['parent_project_created', 'tabler-home', 'primary'],
            ['project_created', 'tabler-plus', 'primary'],
            ['project_member_added', 'tabler-users', 'info'],
            ['project_member_removed', 'tabler-users', 'secondary'],
            ['project_teams_changed', 'tabler-users-group', 'info'],
            ['project_updated', 'tabler-edit', 'secondary'],
            ['project_comment_added', 'tabler-message-circle-2', 'primary'],
            ['project_mention', 'tabler-message-circle-2', 'danger'],
            ['task_mention', 'tabler-message-circle-2', 'danger'],
            ['task_deleted', 'tabler-trash', 'secondary'],
            ['form_request_deleted', 'tabler-trash', 'secondary']
        ];
        for (const [name, icon, color] of map) {
            if (ev === name) return { icon, color };
        }
        if (ev.startsWith('task')) return { icon: 'tabler-calendar-event', color: 'info' };
        if (ev.startsWith('form')) return { icon: 'tabler-file-text', color: 'primary' };
        return { icon: 'tabler-bell', color: 'secondary' };
    }

    parseDate(value) {
        if (!value) return null;
        const d = new Date(String(value).replace(' ', 'T'));
        return isNaN(d.getTime()) ? null : d;
    }

    dayLabel(date) {
        if (!date) return this.t('以前');
        const start = new Date();
        start.setHours(0, 0, 0, 0);
        const diffDays = Math.round((start - new Date(date.getFullYear(), date.getMonth(), date.getDate())) / 86400000);
        if (diffDays <= 0) return this.t('今日');
        if (diffDays === 1) return this.t('昨日');
        return this.t('以前');
    }

    relativeTime(date, raw) {
        if (!date) return raw || '';
        const sec = Math.floor((Date.now() - date.getTime()) / 1000);
        if (sec < 60) return this.t('たった今');
        // '分前' / '時間前' are translated as words; only Japanese writes them without a space
        const ago = (n, unit) => {
            const word = this.t(unit);
            return word === unit ? `${n}${unit}` : `${n} ${word}`;
        };
        if (sec < 3600) return ago(Math.floor(sec / 60), '分前');
        if (sec < 86400) return ago(Math.floor(sec / 3600), '時間前');
        const pad = (v) => String(v).padStart(2, '0');
        return `${date.getMonth() + 1}/${date.getDate()} ${pad(date.getHours())}:${pad(date.getMinutes())}`;
    }

    renderNotificationList() {
        const projectUl = document.getElementById('notification_list_project');
        const soumuUl = document.getElementById('notification_list_soumu');
        if (!projectUl || !soumuUl) return;

        const emptyText = () => {
            const f = this.filters;
            if (f.unread || f.important || f.scope !== 'all') return this.t('条件に合う通知はありません');
            return this.t('通知はありません') + ' 🎉';
        };

        const renderItem = (n) => {
            const { title, message, data } = this.getLocalizedText(n);
            const style = this.eventStyle(n.event);
            const important = this.isImportant(n);
            const unread = Number(n.is_read) === 0;
            const date = this.parseDate(n.created_at);

            const li = document.createElement('li');
            li.className = 'list-group-item p-0 border-0 border-bottom';
            const row = document.createElement('div');
            row.className = 'noti-item' + (important ? ' is-important' : '') + (unread ? ' is-unread' : '');
            row.setAttribute('role', 'link');
            row.tabIndex = 0;

            const icon = document.createElement('span');
            icon.className = `noti-icon bg-label-${style.color}`;
            icon.innerHTML = `<i class="icon-base ti ${style.icon}" aria-hidden="true"></i>`;

            const body = document.createElement('div');
            body.className = 'noti-body';
            const h = document.createElement('div');
            h.className = 'noti-title';
            h.textContent = title;
            const msg = document.createElement('div');
            msg.className = 'noti-message';
            msg.textContent = message;
            const meta = document.createElement('div');
            meta.className = 'noti-meta';
            if (important) {
                const b = document.createElement('span');
                b.className = 'badge bg-warning';
                b.textContent = this.t('重要');
                meta.appendChild(b);
            }
            if (Number(n.is_other_dept) === 1) {
                const b = document.createElement('span');
                b.className = 'badge bg-label-info';
                b.textContent = this.t('他部署');
                meta.appendChild(b);
            }
            const time = document.createElement('span');
            time.textContent = this.relativeTime(date, n.created_at);
            if (n.created_at) time.title = n.created_at;
            meta.appendChild(time);
            body.append(h, msg, meta);

            const toggle = document.createElement('button');
            toggle.type = 'button';
            toggle.className = 'noti-read-toggle';
            toggle.title = this.t(unread ? '既読にする' : '未読にする');
            toggle.setAttribute('aria-label', toggle.title);
            toggle.innerHTML = '<span class="noti-dot"></span>';

            row.append(icon, body, toggle);
            li.appendChild(row);

            toggle.addEventListener('click', async (e) => {
                e.stopPropagation();
                const ok = Number(n.is_read) === 1 ? await this.markAsUnread(n.id) : await this.markAsRead(n.id);
                if (ok) this.renderNotificationList();
            });
            const open = async () => {
                if (Number(n.is_read) === 0) await this.markAsRead(n.id);
                if (data.url) {
                    window.location.href = data.url;
                } else {
                    this.renderNotificationList();
                }
            };
            row.addEventListener('click', open);
            row.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') open();
            });
            return li;
        };

        const renderTo = (ul, items, category) => {
            ul.innerHTML = '';
            if (!items || items.length === 0) {
                const li = document.createElement('li');
                li.className = 'list-group-item border-0 noti-empty';
                li.textContent = emptyText();
                ul.appendChild(li);
                return;
            }
            let currentDay = null;
            items.forEach((n) => {
                const day = this.dayLabel(this.parseDate(n.created_at));
                if (day !== currentDay) {
                    currentDay = day;
                    const head = document.createElement('li');
                    head.className = 'noti-day';
                    head.textContent = day;
                    ul.appendChild(head);
                }
                ul.appendChild(renderItem(n));
            });
            if (this.hasMore[category]) {
                const li = document.createElement('li');
                li.className = 'list-group-item border-0 noti-more';
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'btn btn-sm btn-label-secondary';
                btn.textContent = this.t('さらに表示');
                btn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    btn.disabled = true;
                    this.loadMore(category);
                });
                li.appendChild(btn);
                ul.appendChild(li);
            }
        };

        renderTo(projectUl, this.lists.project, 'project');
        renderTo(soumuUl, this.lists.soumu, 'soumu');

        this.updateNotificationCount();

        // Dừng flash nếu không còn notification chưa đọc
        if (this.unread.total === 0) {
            this.stopFlashingTitle();
        }
    }

    // ===== 既読 / 未読 =====

    async postReadState(method, body) {
        try {
            const response = await fetch(`/api/NotificationAPI.php?method=${method}`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body
            });
            if (!response.ok) return false;
            const result = await response.json();
            return !!(result && result.success);
        } catch (e) {
            return false;
        }
    }

    adjustUnread(n, delta) {
        const key = this.isSoumuNotification(n) ? 'soumu' : 'project';
        const bump = (obj, k) => { if (obj && k in obj) obj[k] = Math.max(0, obj[k] + delta); };
        bump(this.unread, 'total');
        bump(this.unread, key);
        const byFilter = this.unreadByFilter[key];
        bump(byFilter, 'all');
        if (this.isImportant(n)) {
            bump(this.unread, 'important');
            bump(byFilter, 'important');
        }
        if (key === 'project') bump(byFilter, Number(n.is_other_dept) === 1 ? 'other' : 'own');
    }

    findNotification(id) {
        return this.notifications.find(n => String(n.id) === String(id)) || null;
    }

    async markAsRead(notification_id) {
        if (!notification_id || !this.userId) return false;
        const ok = await this.postReadState('mark_read', `user_id=${encodeURIComponent(this.userId)}&notification_id=${encodeURIComponent(notification_id)}`);
        if (ok) {
            const n = this.findNotification(notification_id);
            if (n && Number(n.is_read) === 0) {
                n.is_read = 1;
                this.adjustUnread(n, -1);
            }
            this.updateNotificationCount();
        }
        return ok;
    }

    async markAsUnread(notification_id) {
        if (!notification_id || !this.userId) return false;
        const ok = await this.postReadState('mark_unread', `user_id=${encodeURIComponent(this.userId)}&notification_id=${encodeURIComponent(notification_id)}`);
        if (ok) {
            const n = this.findNotification(notification_id);
            if (n && Number(n.is_read) === 1) {
                n.is_read = 0;
                this.adjustUnread(n, 1);
            }
            this.updateNotificationCount();
        }
        return ok;
    }

    // Đánh dấu đã đọc các thông báo đang hiển thị trong tab hiện tại
    setupMarkAll() {
        const btn = document.querySelector('#mark_all');
        if (!btn) return;
        btn.addEventListener('click', async () => {
            const target = this.activeCategory();
            const unread = (this.lists[target] || []).filter(n => Number(n.is_read) === 0);
            if (unread.length === 0) return;
            const ids = unread.map(n => n.id);
            const ok = await this.postReadState('mark_read_multi', `user_id=${encodeURIComponent(this.userId)}&notification_ids=${encodeURIComponent(ids.join(','))}`);
            if (!ok) return;
            for (const n of unread) {
                n.is_read = 1;
                this.adjustUnread(n, -1);
            }
            this.renderNotificationList();
        });
    }

    activeCategory() {
        const activeTab = document.querySelector('#notification_list .nav-tabs .nav-link.active');
        return activeTab && activeTab.id === 'notification_tab_soumu_button' ? 'soumu' : 'project';
    }

    // ===== 絞り込み =====

    setupFilters() {
        const bar = document.getElementById('notification_filters');
        if (!bar) return;
        const sync = () => {
            bar.querySelectorAll('[data-noti-scope]').forEach((chip) => {
                const on = chip.getAttribute('data-noti-scope') === this.filters.scope;
                chip.classList.toggle('active', on);
                chip.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
            bar.querySelectorAll('[data-noti-toggle]').forEach((chip) => {
                const on = !!this.filters[chip.getAttribute('data-noti-toggle')];
                chip.classList.toggle('active', on);
                chip.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
            const isProject = this.activeCategory() === 'project';
            bar.querySelectorAll('[data-noti-scope], .noti-chip-sep').forEach((el) => {
                el.style.display = isProject ? '' : 'none';
            });
            this.updateFilterCounts();
        };
        const reload = async () => {
            sync();
            try {
                sessionStorage.setItem('notification_filters', JSON.stringify(this.filters));
            } catch (e) { /* ignore */ }
            await this.syncLatestNotification();
            this.renderNotificationList();
        };
        bar.addEventListener('click', (e) => {
            const chip = e.target.closest('.noti-chip');
            if (!chip) return;
            if (chip.hasAttribute('data-noti-scope')) {
                // 自部署 / 他部署 toggle; clicking the active one again shows every department
                const scope = chip.getAttribute('data-noti-scope');
                this.filters.scope = this.filters.scope === scope ? 'all' : scope;
            } else {
                const key = chip.getAttribute('data-noti-toggle');
                this.filters[key] = !this.filters[key];
            }
            reload();
        });
        document.querySelectorAll('#notification_list .nav-tabs [data-bs-toggle="tab"]').forEach((tab) => {
            tab.addEventListener('shown.bs.tab', sync);
            tab.addEventListener('click', () => setTimeout(sync, 0));
        });
        sync();
    }

    // ===== 通知設定 =====

    setupSettingsPanel() {
        const menu = document.getElementById('notification_list');
        const openBtn = document.getElementById('notification_settings_button');
        const rowsEl = document.getElementById('notification_settings_rows');
        const statusEl = document.getElementById('notification_settings_status');
        if (!menu || !openBtn || !rowsEl || !statusEl) return;

        const setStatus = (text, cls = 'text-body-secondary') => {
            statusEl.className = 'px-3 py-2 border-top small ' + cls;
            statusEl.textContent = text;
        };
        const idleStatus = () => setStatus(this.t('変更は自動で保存されます'));

        // 自動保存: each switch saves its own row at once; saves run one after another
        let saveQueue = Promise.resolve();
        const saveRow = (row, revert) => {
            const item = {
                group: row.dataset.group,
                enabled: row.querySelector('input[name="enabled"]').checked ? 1 : 0,
                important: row.querySelector('input[name="important"]').checked ? 1 : 0
            };
            setStatus(this.t('保存中…'));
            saveQueue = saveQueue.then(async () => {
                try {
                    const response = await fetch('/api/NotificationAPI.php?method=save_settings', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: 'settings=' + encodeURIComponent(JSON.stringify([item]))
                    });
                    const result = await response.json();
                    if (!response.ok || !result.success) throw new Error(result.error || 'HTTP ' + response.status);
                    setStatus(this.t('保存しました（今後の通知に反映されます）'), 'text-success');
                } catch (e) {
                    revert();
                    setStatus(this.t('保存できませんでした'), 'text-danger');
                }
            });
        };
        const close = () => menu.classList.remove('is-settings');

        const render = (settings) => {
            rowsEl.innerHTML = '';
            const head = document.createElement('div');
            head.className = 'noti-settings-row is-head';
            head.innerHTML = '';
            [['種類', ''], ['受け取る', 'text-center'], ['重要', 'text-center']].forEach(([key, cls]) => {
                const span = document.createElement('span');
                if (cls) span.className = cls;
                span.textContent = this.t(key);
                head.appendChild(span);
            });
            rowsEl.appendChild(head);
            let lastCat = null;
            settings.forEach((s) => {
                if (s.category !== lastCat) {
                    lastCat = s.category;
                    const cat = document.createElement('div');
                    cat.className = 'noti-settings-cat';
                    cat.textContent = this.t(s.category === 'soumu' ? '総務' : '案件');
                    rowsEl.appendChild(cat);
                }
                const row = document.createElement('div');
                row.className = 'noti-settings-row' + (Number(s.enabled) ? '' : ' is-off');
                row.dataset.group = s.group;
                const label = document.createElement('span');
                label.className = 'noti-settings-label';
                const lang = (typeof i18next !== 'undefined' && i18next.language) ? i18next.language : '';
                label.textContent = lang.startsWith('vi') ? s.label_vi : s.label_ja;
                const sw = (name, checked, text) => {
                    const wrap = document.createElement('div');
                    wrap.className = 'form-check form-switch';
                    const input = document.createElement('input');
                    input.type = 'checkbox';
                    input.className = 'form-check-input';
                    input.name = name;
                    input.checked = !!Number(checked);
                    input.setAttribute('aria-label', `${label.textContent}: ${text}`);
                    wrap.appendChild(input);
                    return wrap;
                };
                const enabledSw = sw('enabled', s.enabled, this.t('受け取る'));
                const importantSw = sw('important', s.important, this.t('重要'));
                const enabledInput = enabledSw.querySelector('input');
                const importantInput = importantSw.querySelector('input');
                importantInput.disabled = !Number(s.enabled);
                const applyEnabled = () => {
                    row.classList.toggle('is-off', !enabledInput.checked);
                    importantInput.disabled = !enabledInput.checked;
                };
                enabledInput.addEventListener('change', () => {
                    applyEnabled();
                    saveRow(row, () => { enabledInput.checked = !enabledInput.checked; applyEnabled(); });
                });
                importantInput.addEventListener('change', () => {
                    saveRow(row, () => { importantInput.checked = !importantInput.checked; });
                });
                row.append(label, enabledSw, importantSw);
                rowsEl.appendChild(row);
            });
        };

        openBtn.addEventListener('click', async () => {
            menu.classList.add('is-settings');
            setStatus(this.t('読み込み中…'));
            rowsEl.innerHTML = '';
            try {
                const response = await fetch('/api/NotificationAPI.php?method=get_settings');
                const result = await response.json();
                if (!response.ok || !result.success) throw new Error(result.error || 'HTTP ' + response.status);
                render(result.settings || []);
                idleStatus();
            } catch (e) {
                setStatus(this.t('設定を読み込めませんでした'), 'text-danger');
            }
        });
        document.getElementById('notification_settings_back')?.addEventListener('click', close);

    }

    // ===== Badge =====

    getUnreadNotificationCounts() {
        return {
            totalUnread: this.unread.total,
            projectUnread: this.unread.project,
            soumuUnread: this.unread.soumu
        };
    }

    shouldShowNotification(notification) {
        const event = notification.event;
        const data = notification.data || {};
        
        // Always show global notifications
        if (event === 'global_notification') {
            return true;
        }
        
        // Show user-specific notifications
        if (event === 'user_notification' && data.user_id === this.userId) {
            return true;
        }
        
        // Show admin notifications for administrators
        if (event === 'admin_notification' && this.userRole === 'administrator') {
            return true;
        }
        
        // Show project-related notifications
        if (event === 'project_update' || event === 'task_update') {
            return true;
        }
        
        // Show form-related notifications
        if (event === 'form_request_update' || event === 'form_comment') {
            return true;
        }
        
        return false;
    }
    
    // Public methods
    getNotifications() {
        return this.notifications;
    }
    
    clearNotifications() {
        this.notifications = [];
        this.updateNotificationCount();
    }
    
    isFirebaseConnected() {
        return this.isConnected;
    }
    
    getLocalizedText(notification) {
        const data = notification.data ? (typeof notification.data === 'string' ? JSON.parse(notification.data) : notification.data) : {};
        let title = notification.title || '通知';
        let message = notification.message || '';

        try {
            const lang = (typeof i18next !== 'undefined' && i18next.language) ? i18next.language : '';
            if (lang) {
                if (lang.startsWith('vi')) {
                    if (data.title_vi) title = data.title_vi;
                    if (data.message_vi) message = data.message_vi;
                } else if (lang.startsWith('ja')) {
                    if (data.title_ja) title = data.title_ja;
                    if (data.message_ja) message = data.message_ja;
                }
            }
        } catch (e) {
            // fallback: keep original title/message
        }

        return { title, message, data };
    }

    listenLastNotificationId() {
        if (!this.userId) return;
        const ref = this.database.ref('user_meta/user_' + this.userId + '/last_notification_id');
        // Firebase sends the current value as soon as we listen: that one is not new (it was there
        // before the page loaded), so it only sets the baseline. The loaded list cannot be used to
        // tell new from old any more, because it may be filtered (未読 / 重要 / 自部署 / 他部署).
        let baselineId = null;
        ref.on('value', async (snapshot) => {
            const lastId = Number(snapshot && snapshot.val()) || 0;
            if (baselineId === null) {
                baselineId = lastId;
                return;
            }
            if (lastId <= baselineId) return;
            baselineId = lastId;
            {
                const notif = await this.fetchNotificationDetail(lastId);
                // Only an unread one pops up (it may already be read in another tab or the app)
                if (notif && Number(notif.is_read) === 0) {
                    // Reload the lists so the new row lands in the right tab / filter
                    await this.syncLatestNotification();
                    this.renderNotificationList();
                    this.notifyBridgeNewNotification(notif);

                    const bridgeOpen = await this.isNotificationBridgeOpen();
                    if (!bridgeOpen) {
                        this.showWindowsNotification(notif);
                    }
                    this.showToastNotification(notif);
                    if (window.TaskTimer && window.TaskTimer.active) {
                        window.TaskTimer.refresh();
                    }
                    // Flash window title để thu hút sự chú ý (theo ngôn ngữ hiện tại)
                    if (!bridgeOpen) {
                        const localized = this.getLocalizedText(notif);
                        this.startFlashingTitle(localized.title || '新しい通知');
                    }
                }
            }
        });
    }

    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    updateNotificationDot(totalUnread) {
        const dot = document.getElementById('notification_dot');
        if (!dot) return;
        const count = typeof totalUnread === 'number' ? totalUnread : this.getUnreadNotificationCounts().totalUnread;
        const bell = document.getElementById('nav-notification-bell');
        if (count > 0) {
            dot.style.display = 'inline-flex';
            dot.textContent = count > 99 ? '99+' : String(count);
            if (bell) bell.classList.add('is-ringing');
        } else {
            dot.style.display = 'none';
            dot.textContent = '';
            if (bell) bell.classList.remove('is-ringing');
        }
    }
    
    updateNotificationCount() {
        const { totalUnread, projectUnread, soumuUnread } = this.getUnreadNotificationCounts();

        // Tổng số notification chưa đọc (badge ở header)
        const countElement = document.getElementById('notification_count');
        if (countElement) {
            countElement.style.display = totalUnread > 0 ? 'inline' : 'none';
            countElement.textContent = totalUnread > 0 ? this.t('未読') + ' ' + totalUnread : '';
        }

        // Số lượng cho từng tab
        const projectBadge = document.getElementById('notification_count_project');
        const soumuBadge = document.getElementById('notification_count_soumu');

        if (projectBadge) {
            projectBadge.style.display = projectUnread > 0 ? 'inline' : 'none';
            projectBadge.textContent = projectUnread > 0 ? projectUnread : '';
        }
        if (soumuBadge) {
            soumuBadge.style.display = soumuUnread > 0 ? 'inline' : 'none';
            soumuBadge.textContent = soumuUnread > 0 ? soumuUnread : '';
        }

        this.updateNotificationDot(totalUnread);
        this.updateFilterCounts();
    }

    /**
     * Request notification permission from user
     */
    async requestNotificationPermission() {
        if (!('Notification' in window)) {
            console.log('This browser does not support desktop notification');
            return;
        }

        if (Notification.permission === 'default') {
            try {
                const permission = await Notification.requestPermission();
                this.notificationPermission = permission;
                console.log('Notification permission:', permission);
            } catch (error) {
                console.error('Error requesting notification permission:', error);
            }
        } else {
            this.notificationPermission = Notification.permission;
        }
    }

    /**
     * Show Windows desktop notification
     */
    showWindowsNotification(notification) {

        if (!('Notification' in window) || this.notificationPermission !== 'granted') {
            return;
        }
        // Don't show notification if page is focused (user is actively using the app)
        if (document.hasFocus()) {
            return;
        }
        

        try {
            const { title, message, data } = this.getLocalizedText(notification);
            const notificationOptions = {
                body: message || '新しい通知があります',
                icon: data.avatar || '/assets/img/avatars/1.png',
                badge: '/assets/img/favicon/favicon.ico',
                tag: `notification_${notification.id}`,
                requireInteraction: false,
                silent: false,
                data: {
                    notification_id: notification.id,
                    url: data.url || '',
                    project_id: data.project_id || '',
                    task_id: data.task_id || ''
                }
            };

            // Add actions if available
            if (data.url) {
                // notificationOptions.actions = [
                //     {
                //         action: 'view',
                //         title: '表示',
                //         icon: '/assets/img/icons/misc/view.png'
                //     },
                //     {
                //         action: 'dismiss',
                //         title: '閉じる'
                //     }
                // ];
            }

            const desktopNotification = new Notification(title || '通知', notificationOptions);

            // Handle notification click
            desktopNotification.onclick = (event) => {
                event.preventDefault();
                desktopNotification.close();
                
                // Focus the window
                window.focus();
                
                // Navigate to the notification URL if available
                if (data.url) {
                    window.location.href = data.url;
                }
                
                // Mark as read
                this.markAsRead(notification.id);
            };

            // Handle notification action clicks
            desktopNotification.onactionclick = (event) => {
                event.preventDefault();
                desktopNotification.close();
                
                if (event.action === 'view' && data.url) {
                    window.focus();
                    window.location.href = data.url;
                    this.markAsRead(notification.id);
                }
            };

            // Auto close after 5 seconds
            setTimeout(() => {
                desktopNotification.close();
            }, 5000);

        } catch (error) {
            console.error('Error showing Windows notification:', error);
        }
    }

    /**
     * Show a custom toast notification in the browser
     */
    showToastNotification(notification) {
        const { title, message, data } = this.getLocalizedText(notification);
        
        // Create toast container if it doesn't exist
        let toastContainer = document.getElementById('toast-notification-container');
        if (!toastContainer) {
            toastContainer = document.createElement('div');
            toastContainer.id = 'toast-notification-container';
            toastContainer.style.cssText = `
                position: fixed;
                bottom: 20px;
                right: 20px;
                z-index: 9999;
                max-width: 400px;
            `;
            document.body.appendChild(toastContainer);
        }

        // Create toast element
        const toast = document.createElement('div');
        toast.className = 'notification-toast';
        toast.style.cssText = `
            background: white;
            border: 1px solid #ddd;
            border-radius: 8px;
            padding: 16px;
            margin-bottom: 10px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
            animation: slideInRight 0.3s ease;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 12px;
        `;

        toast.innerHTML = `
            <img src="${data.avatar || '/assets/img/avatars/1.png'}" 
                 style="width: 40px; height: 40px; border-radius: 50%; object-fit: cover;" />
            <div style="flex: 1;">
                <div style="font-weight: 600; margin-bottom: 4px;">${this.escapeHtml(title || '通知')}</div>
                <div style="font-size: 14px; color: #666;">${this.escapeHtml(message || '')}</div>
            </div>
            <button onclick="this.parentElement.remove()" 
                    style="background: none; border: none; font-size: 18px; cursor: pointer; color: #999;">×</button>
        `;

        // Add click handler
        toast.addEventListener('click', (e) => {
            if (e.target.tagName === 'BUTTON') return;
            
            if (data.url) {
                window.location.href = data.url;
            }
            this.markAsRead(notification.id);
            toast.remove();
        });

        // Add to container
        toastContainer.appendChild(toast);

        // Auto remove after 5 seconds
        setTimeout(() => {
            if (toast.parentElement) {
                toast.style.animation = 'slideOutRight 0.3s ease';
                setTimeout(() => toast.remove(), 300);
            }
        }, 5000);
    }

    registerConnectedUser() {
        if (!this.userId || !this.database) return;
        const userRef = this.database.ref('connected_users/' + this.userId);
        const webRef = userRef.child('web');

        userRef.transaction((current) => this.mergePresenceNode(current, 'web'))
            .then((result) => {
                if (!result || !result.committed) {
                    throw new Error('web presence transaction not committed');
                }
                return webRef.onDisconnect().remove();
            })
            .then(() => {
                window.addEventListener('beforeunload', () => {
                    if (this.autoRefreshTimer) {
                        clearInterval(this.autoRefreshTimer);
                        this.autoRefreshTimer = null;
                    }
                    webRef.remove();
                });
            })
            .catch((error) => {
                console.error('Failed to register web presence:', error);
            });
    }

    isPresenceFlag(value) {
        return value === true || value === 1 || value === '1' || value === 'true';
    }

    mergePresenceNode(current, platform) {
        let next = {};
        if (current && typeof current === 'object' && !Array.isArray(current)) {
            next = { ...current };
        } else if (this.isPresenceFlag(current)) {
            next = { web: true };
        }
        next[platform] = true;
        return next;
    }

    parseConnectedUsersPresence(data) {
        const presence = {};
        if (!data || typeof data !== 'object') {
            return presence;
        }

        Object.keys(data).forEach((userId) => {
            const value = data[userId];
            if (this.isPresenceFlag(value)) {
                presence[userId] = { web: true, app: false, online: true };
                return;
            }
            if (!value || typeof value !== 'object') {
                return;
            }
            const web = this.isPresenceFlag(value.web);
            const app = this.isPresenceFlag(value.app);
            if (web || app) {
                presence[userId] = { web, app, online: true };
            }
        });

        return presence;
    }

    listenConnectedUsers() {
        if (!this.database) return;
        const ref = this.database.ref('connected_users');
        ref.on('value', (snapshot) => {
            const connected = snapshot.val() || {};
            const presence = this.parseConnectedUsersPresence(connected);
            const userIds = Object.keys(presence).filter((uid) => presence[uid].online);
            sessionStorage.setItem('connected_users', JSON.stringify(userIds));
            sessionStorage.setItem('connected_users_presence', JSON.stringify(presence));

            document.querySelectorAll('.avatar[data-userid]').forEach(avatar => {
                const uid = avatar.getAttribute('data-userid');
                const state = presence[uid];
                if (state && state.online) {
                    avatar.classList.add('avatar-online');
                    avatar.classList.remove('avatar-offline');
                } else {
                    avatar.classList.remove('avatar-online');
                    avatar.classList.add('avatar-offline');
                }
                avatar.classList.toggle('avatar-online-app', !!(state && state.app));
            });
        });
    }

    // Lắng nghe realtime comment cho project (Firebase)
    listenProjectCommentRealtime(projectId, reloadCallback) {
        if (!this.database || !projectId || typeof reloadCallback !== 'function') return;
        const channel = 'project_' + projectId;
        const ref = this.database.ref('notifications/' + channel);
        
        // Lắng nghe thay đổi của last_comment_id
        ref.on('value', (snapshot) => {
            const data = snapshot.val();
            if (data && data.last_comment_id) {
                reloadCallback({
                    last_comment_id: data.last_comment_id,
                    thread_id: data.thread_id || null,
                    timestamp: data.timestamp || Date.now()
                });
            }
        });
    }
    
    listenTaskCommentRealtime(taskId, reloadCallback) {
        if (!this.database || !taskId || typeof reloadCallback !== 'function') return;
        const channel = 'task_' + taskId;
        const ref = this.database.ref('notifications/' + channel);
        
        // Lắng nghe thay đổi của last_comment_id
        ref.on('value', (snapshot) => {
            const data = snapshot.val();
            if (data && data.last_comment_id) {
                reloadCallback({
                    last_comment_id: data.last_comment_id,
                    timestamp: Date.now()
                });
            }
        });
    }
}

// Initialize notification manager when DOM is ready
document.addEventListener('DOMContentLoaded', () => {
    window.notificationManager = new NotificationManager();
});

// Add CSS animations
const style = document.createElement('style');
style.textContent = `
    @keyframes slideInRight {
        from {
            transform: translateX(100%);
            opacity: 0;
        }
        to {
            transform: translateX(0);
            opacity: 1;
        }
    }
    
    @keyframes slideOutRight {
        from {
            transform: translateX(0);
            opacity: 1;
        }
        to {
            transform: translateX(100%);
            opacity: 0;
        }
    }
    
    .notification-toast {
        transition: all 0.3s ease;
    }
    
    .notification-toast:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 16px rgba(0,0,0,0.2) !important;
    }
`;
document.head.appendChild(style); 