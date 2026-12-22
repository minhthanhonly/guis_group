var projectTable;
    var projectData = [];
    var teamIdToName = {};
    // Tooltip giờ VN (dùng chung với main.js); fallback khi main.js chưa load
    if (typeof window.formatVietnamTimeTooltip !== 'function') {
        window.formatVietnamTimeTooltip = function (jpDateTimeStr) {
            if (!jpDateTimeStr || typeof jpDateTimeStr !== 'string') return '';
            var s = String(jpDateTimeStr).trim().replace(/\//g, '-');
            if (!/^\d{4}-\d{2}-\d{2}/.test(s)) return '';
            if (typeof moment === 'undefined' || !moment.parseZone) return '';
            var m = moment.parseZone(s + '+09:00');
            if (!m.isValid()) return '';
            var vn = m.clone().subtract(2, 'hours');
            return 'VN ' + vn.format('DD/MM/YYYY HH:mm');
        };
    }
    var isInitializingTable = false;
    /** Bumped by destroyProjectTable() to abort in-flight async inits (prevents tn/3 reinit). */
    var projectTableInitId = 0;
    /** If init was requested while another init was running, retry after it finishes. */
    var projectTableInitPending = false;
    var autoRefreshTimer = null;
    /** 案件一覧 reloads itself this long after the last successful load. */
    var PROJECT_LIST_AUTO_REFRESH_MS = 5 * 60 * 1000;
    var projectListLastLoadAt = Date.now();
    var projectListAutoRefreshInFlight = false;
    /** Last valid list response — an auto refresh that gets an error keeps showing it. */
    var projectListLastGoodJson = null;
    /** Bumped by each reloadProjectTable(); only the latest one restores scroll / unlocks height. */
    var projectTableReloadToken = 0;
    var projectTableSilentDraw = false;
    var businessDocumentModalOpen = false;
    /** Skip filter→reload while restoring filters from localStorage (avoids extra list ajax). */
    var suppressProjectListFilterReload = false;
    var suppressProjectListFilterReloadToken = 0;

    function armProjectListFilterReloadSuppress(ms) {
        ms = typeof ms === 'number' ? ms : 600;
        suppressProjectListFilterReload = true;
        var token = ++suppressProjectListFilterReloadToken;
        window.setTimeout(function() {
            if (token === suppressProjectListFilterReloadToken) {
                suppressProjectListFilterReload = false;
            }
        }, ms);
    }

    function projectListAssetRoot() {
        return (typeof window.ROOT === 'string' && window.ROOT) ? window.ROOT : '/';
    }

    function projectListCacheV() {
        return window.__CACHE_VERSION || window.__PROJECT_CACHE_VERSION || '';
    }

    function projectListProjectCacheV() {
        return window.__PROJECT_CACHE_VERSION || window.__CACHE_VERSION || '';
    }

    function withAppLoader() {
        return window.AppLoader || null;
    }
    /** Business document Vue mixin — defer sync parse; gate createApp on this. */
    (function startBdMixinLoad() {
        var loader = withAppLoader();
        var root = projectListAssetRoot();
        var pcv = projectListProjectCacheV();
        var url = root + 'project/assets/js/business-document-modal-mixin.js' + (pcv ? ('?v=' + pcv) : '');
        if (loader && typeof loader.loadScript === 'function') {
            window.__bdMixinReady = loader.loadScript(url);
        } else {
            window.__bdMixinReady = new Promise(function(resolve, reject) {
                var s = document.createElement('script');
                s.src = url;
                s.onload = function() { resolve(); };
                s.onerror = function() { reject(new Error('Failed to load business-document-modal-mixin.js')); };
                document.head.appendChild(s);
            });
        }
    })();


    /** Quill CSS+JS — only needed for note modal / quick-edit description. */
    function ensureProjectListQuill() {
        if (typeof window.Quill !== 'undefined') {
            return Promise.resolve();
        }
        if (window.__projectListQuillLoading) {
            return window.__projectListQuillLoading;
        }
        var loader = withAppLoader();
        if (!loader) {
            return Promise.reject(new Error('AppLoader missing'));
        }
        var root = projectListAssetRoot();
        var cv = projectListCacheV();
        var q = function(path) { return root + path + (cv ? ('?v=' + cv) : ''); };
        window.__projectListQuillLoading = Promise.all([
            loader.loadStyle(q('assets/vendor/libs/quill/typography.css')),
            loader.loadStyle(q('assets/vendor/libs/quill/editor.css'))
        ]).then(function() {
            return loader.loadScript(q('assets/vendor/libs/quill/quill.js'));
        });
        return window.__projectListQuillLoading;
    }

    /** JSZip — only for Excel export (DataTables Buttons excel). */
    function ensureProjectListJszip() {
        if (typeof window.JSZip !== 'undefined') {
            return Promise.resolve();
        }
        if (window.__projectListJszipLoading) {
            return window.__projectListJszipLoading;
        }
        var loader = withAppLoader();
        if (!loader) {
            return Promise.reject(new Error('AppLoader missing'));
        }
        var root = projectListAssetRoot();
        var cv = projectListCacheV();
        window.__projectListJszipLoading = loader.loadScript(
            root + 'assets/vendor/libs/jszip/jszip.min.js' + (cv ? ('?v=' + cv) : '')
        );
        return window.__projectListJszipLoading;
    }

    /** Global customer modal script (footer skips it on project list). */
    function ensureProjectListCustomerModal() {
        if (typeof window.openGlobalCustomerModal === 'function') {
            return Promise.resolve();
        }
        if (window.__projectListCustomerModalLoading) {
            return window.__projectListCustomerModalLoading;
        }
        var loader = withAppLoader();
        if (!loader) {
            return Promise.reject(new Error('AppLoader missing'));
        }
        var root = projectListAssetRoot();
        var cv = projectListCacheV();
        window.__projectListCustomerModalLoading = loader.loadScript(
            root + 'assets/js/customer-global-modal.js' + (cv ? ('?v=' + cv) : '')
        );
        return window.__projectListCustomerModalLoading;
    }

    /** Shepherd + project-list-tour.js — tour button / first-run. */
    function ensureProjectListTourAssets() {
        if (window.ProjectListTour && typeof window.ProjectListTour.start === 'function'
            && typeof window.Shepherd !== 'undefined') {
            return Promise.resolve();
        }
        if (window.__projectListTourLoading) {
            return window.__projectListTourLoading;
        }
        var loader = withAppLoader();
        if (!loader) {
            return Promise.reject(new Error('AppLoader missing'));
        }
        var root = projectListAssetRoot();
        var cv = projectListCacheV();
        var pcv = projectListProjectCacheV();
        window.__projectListTourLoading = loader.loadStyle(
            root + 'assets/vendor/libs/shepherd/shepherd.css' + (cv ? ('?v=' + cv) : '')
        ).then(function() {
            return loader.loadScripts([
                'https://cdn.jsdelivr.net/npm/shepherd.js@10.0.1/dist/js/shepherd.min.js',
                root + 'project/assets/js/project-list-tour.js' + (pcv ? ('?v=' + pcv) : '')
            ]);
        });
        return window.__projectListTourLoading;
    }

    function bindProjectListTourLazy() {
        window.__projectListTourExternalBoot = true;
        var btn = document.getElementById('projectListTourBtn');
        if (btn && !btn.__tourLazyBound) {
            btn.__tourLazyBound = true;
            btn.addEventListener('click', function() {
                ensureProjectListTourAssets().then(function() {
                    if (window.ProjectListTour && typeof window.ProjectListTour.start === 'function') {
                        window.ProjectListTour.start({ waitMs: 3000 });
                    }
                }).catch(function(err) {
                    console.error('Failed to load project list tour:', err);
                });
            });
        }
        // First-run auto tour: load after idle so it does not block DCL
        try {
            if (localStorage.getItem('caily_project_list_tour_seen_v3') === '1') return;
        } catch (e) { /* ignore */ }
        var schedule = window.requestIdleCallback
            ? function(fn) { window.requestIdleCallback(fn, { timeout: 4000 }); }
            : function(fn) { setTimeout(fn, 2000); };
        schedule(function() {
            try {
                if (localStorage.getItem('caily_project_list_tour_seen_v3') === '1') return;
            } catch (e2) { /* ignore */ }
            ensureProjectListTourAssets().catch(function(err) {
                console.error('Failed to preload project list tour:', err);
            });
        });
    }

    function guardProjectTableNetworkReload(table) {
        if (!table || table._bdModalReloadGuard) return;
        table._bdModalReloadGuard = true;
        var origDraw = table.draw.bind(table);
        table.draw = function() {
            if (businessDocumentModalOpen) return table;
            return origDraw.apply(table, arguments);
        };
        if (table.ajax && typeof table.ajax.reload === 'function') {
            var origReload = table.ajax.reload.bind(table.ajax);
            table.ajax.reload = function(cb, resetPaging) {
                if (businessDocumentModalOpen) {
                    if (typeof cb === 'function') cb(null);
                    return table;
                }
                return origReload(cb, resetPaging);
            };
        }
    }

    // initializeProjectTable() runs again on every department switch, and part of what it
    // binds lives on elements that outlive the table (document, the filter form, modals).
    // Those bindings go through plInitOn / plInitListen so the previous run's handlers are
    // removed first; otherwise each switch adds another copy and one filter change fires
    // several list requests.
    var plInitBoundElements = $();
    var plInitNativeListeners = [];
    $.fn.plInitOn = function(events) {
        var args = Array.prototype.slice.call(arguments);
        args[0] = String(events).split(/\s+/).filter(Boolean).map(function(name) {
            return name + '.plInit';
        }).join(' ');
        plInitBoundElements = plInitBoundElements.add(this);
        return this.on.apply(this, args);
    };
    function plInitListen(el, type, handler) {
        if (!el) return;
        el.addEventListener(type, handler);
        plInitNativeListeners.push({ el: el, type: type, handler: handler });
    }
    function teardownProjectListInitBindings() {
        plInitBoundElements.off('.plInit');
        plInitBoundElements = $();
        plInitNativeListeners.forEach(function(l) {
            l.el.removeEventListener(l.type, l.handler);
        });
        plInitNativeListeners = [];
        // Body-level popups and context menus created by the previous run
        $('#projectTasksPopup, #projectParentPopup, #projectNoteHoverPopup, #confirmationNoteContextMenu, #projectRowContextMenu').remove();
        if (projectListTooltip) {
            try { projectListTooltip.dispose(); } catch (e) { /* ignore */ }
            projectListTooltip = null;
        }
    }
    // One delegated Bootstrap tooltip for the whole table (see the draw.dt handler)
    var projectListTooltip = null;
    // Filter state sent with the last list request; lets the filter handler skip reloads
    // that would repeat the same request (blur after typing, arrow / Tab keyups).
    var lastRequestedFilterSignature = null;
    // A reload asked for while the 決済情報 modal was open (reloadProjectTable postpones it)
    var reloadPendingAfterBusinessDocumentModal = false;
    /** Current value of every control the filter-form handler listens to, as one string. */
    function getProjectFilterFormSignature() {
        var values = [];
        // not the search box inside a Select2 multiple select: typing there changes no filter
        $('#projectFilterForm select, #projectFilterForm input').not('.select2-search__field').each(function(index) {
            var value = (this.type === 'checkbox' || this.type === 'radio') ? this.checked : $(this).val();
            values.push([this.id || this.name || index, value]);
        });
        return JSON.stringify(values);
    }

    /**
     * Refresh one project's row after a change that touches only that project (a note
     * saved, deleted or pinned) instead of re-querying and redrawing the whole page.
     * Asks the list API for just that project with the table's current parameters, swaps
     * the row data and re-runs the cell/row callbacks DataTables only runs on creation.
     * Falls back to a full reload whenever the row cannot be refreshed in place.
     */
    /**
     * メモボード: expand button in the corner of a cell with note snippets (other columns) — visible on
     * hover (project-notes.css). CAILYメモ / GUISメモ notes have it next to the pin instead.
     */
    function appendNoteBoardOpenButton(td) {
        var $td = $(td);
        $td.children('.note-board-open-btn').remove();
        var title = typeof translateText === 'function' ? translateText('メモボードを全画面表示') : 'メモボードを全画面表示';
        $td.addClass('note-board-open-host').append(
            $('<button type="button" class="note-board-open-btn note-board-open-corner"><i class="fa fa-expand" aria-hidden="true"></i></button>')
                .attr({ title: title, 'aria-label': title })
        );
    }

    async function refreshProjectRow(projectId) {
        var fallback = function() { reloadProjectTable(false); };
        var id = parseInt(projectId, 10);
        if (!projectTable || !$.fn.DataTable.isDataTable('#projectTable') || !(id > 0)) {
            return fallback();
        }
        var rowIndex = null;
        projectTable.rows().every(function() {
            var d = this.data();
            if (rowIndex === null && d && parseInt(d.id, 10) === id) rowIndex = this.index();
        });
        var lastParams = projectTable.ajax.params();
        if (rowIndex === null || !lastParams) {
            return fallback();
        }
        var generation = projectTableInitId;
        try {
            var params = Object.assign({}, lastParams, {
                // By id only: the row is already listed, it must not drop out because a
                // keyword or filter no longer matches a detail of it
                filterProjectId: id,
                filterKeyword: '',
                keepFiltersWithKeyword: 0,
                start: 0,
                length: 1
            });
            var response = await axios.get('/api/index.php', { params: params });
            var rows = response && response.data && Array.isArray(response.data.data) ? response.data.data : [];
            var fresh = rows.length === 1 && parseInt(rows[0].id, 10) === id ? rows[0] : null;
            // The table may have been rebuilt or reloaded while the request was running
            var row = fresh && generation === projectTableInitId && projectTable ? projectTable.row(rowIndex) : null;
            var current = row && row.data();
            if (!fresh || !current || parseInt(current.id, 10) !== id) {
                return fallback();
            }
            row.data(fresh);
            var tr = row.node();
            var settings = projectTable.settings()[0];
            (settings.aoColumns || []).forEach(function(column, colIndex) {
                if (typeof column.fnCreatedCell !== 'function') return;
                var cell = projectTable.cell(rowIndex, colIndex);
                var td = cell.node();
                if (td) column.fnCreatedCell.call(projectTable, td, cell.data(), fresh, rowIndex, colIndex);
            });
            var init = projectTable.init();
            if (tr && init && typeof init.createdRow === 'function') {
                // Status colour classes are added by createdRow and never removed by it
                tr.className = tr.className.split(/\s+/).filter(function(name) {
                    return name.indexOf('table-row-status-') !== 0;
                }).join(' ');
                init.createdRow.call(projectTable, tr, fresh, rowIndex);
            }
            // The cells were rebuilt: put back the notes shown under other columns (表示列)
            appendDisplayColumnNoteSnippets(rowIndex, fresh, getDisplayColumnNoteConfigs());
            if (tr && typeof window.applyDataI18n === 'function') {
                window.applyDataI18n(tr);
            }
        } catch (e) {
            console.error('Row refresh failed, reloading the table', e);
            fallback();
        }
    }

    // Lazy-loaded list modules (quick edit, ...) live outside this closure
    window.__refreshProjectListRow = refreshProjectRow;

    /** Columns that can show notes with a matching 表示列: [{ colIndex, displayColumnKey }] */
    function getDisplayColumnNoteConfigs() {
        var customDefs = customFieldColumnDefinitions || [];
        var noteColumnConfigs = [];
        (NOTE_DISPLAY_COLUMNS || []).forEach(function(c) {
            if (isProjectColumnUnavailable(c.key)) return;
            if (isProjectDirectorColumn(c.key) && !canViewProjectDirectorColumns()) return;
            var idx = getDataTableColumnIndexByKey(c.key, customDefs);
            if (idx !== null) noteColumnConfigs.push({ colIndex: idx, displayColumnKey: c.key });
        });
        customDefs.forEach(function(c) {
            var idx = getDataTableColumnIndexByKey(c.key, customDefs);
            if (idx !== null) noteColumnConfigs.push({ colIndex: idx, displayColumnKey: 'custom:' + (c.label || '').trim() });
        });
        (namedDefaultTaskColumnDefinitions || []).forEach(function(c) {
            var idx = getDataTableColumnIndexByKey(c.key, customDefs);
            if (idx !== null) noteColumnConfigs.push({ colIndex: idx, displayColumnKey: c.key });
        });
        return noteColumnConfigs;
    }

    /**
     * Note snippets under the cells of one row (notes whose 表示列 is that column).
     * Runs on every table draw and after a single-row refresh, which rebuilds the cells.
     */
    function appendDisplayColumnNoteSnippets(rowIdx, rowData, noteColumnConfigs) {
        if (!projectTable || !rowData) return;
        var notesByCol = rowData.notes_by_display_column || {};
        (noteColumnConfigs || []).forEach(function(cfg) {
            var notes = notesByCol[cfg.displayColumnKey];
            if (!notes || !notes.length) return;
            var node = projectTable.cell(rowIdx, cfg.colIndex).node();
            if (!node) return;
            var $cell = $(node);
            $cell.find('.cell-note-snippets').remove();
            var parts = [];
            notes.forEach(function(n) {
                var content = n.content || '';
                var decodedHtml = decodeHtmlForNote(content);
                decodedHtml = (decodedHtml || '').replace(/ /g, ' ').replace(/&nbsp;/gi, ' ');
                var isImportant = n.is_important == 1;
                var isPinnedSelf = n.is_pinned_self == 1;
                var snCls = 'confirmation-note-item mb-1 cell-note-snippet-item';
                if (isImportant) snCls += ' important-note';
                if (isPinnedSelf) snCls += ' pinned-self-note';
                snCls += noteBgClassForList(n.bg_color);
                // Label only on CAILYメモ / GUISメモ columns — not on other column snippets
                parts.push(
                    '<div class="' + snCls + '" data-note-id="' + (n.id || '') + '" data-project-id="' + (rowData.id || '') + '" style="cursor:pointer">' +
                        buildNoteTextRowHtml(decodedHtml || '-', buildNoteVisibilityIconHtml(n.visibility)) +
                    '</div>'
                );
            });
            $cell.append('<div class="cell-note-snippets">' + parts.join('') + '</div>');
            appendNoteBoardOpenButton(node);
        });
    }

    function reloadProjectTable(resetPaging, options) {
        options = options || {};
        if (businessDocumentModalOpen && options.allowWhileBdModalOpen !== true) {
            // Postponed, not dropped: the modal's close handler runs it
            reloadPendingAfterBusinessDocumentModal = true;
            return;
        }
        if (!projectTable || !$.fn.DataTable.isDataTable('#projectTable')) {
            return;
        }
        var preserveScroll = options.preserveScroll !== false && !pendingScrollRestore;
        var silent = options.silent === true;
        var autoRefresh = options.autoRefresh === true;
        if (silent) {
            projectTableSilentDraw = true;
        }
        if (autoRefresh) {
            projectListAutoRefreshInFlight = true;
        }
        var token = ++projectTableReloadToken;
        var $table = $('#projectTable');
        var lock = preserveScroll ? lockProjectListScrollDuringReload() : null;
        var finished = false;
        function finish() {
            if (finished) return;
            finished = true;
            $table.off('processing.dt.plReload' + token);
            clearTimeout(safetyTimer);
            // setTimeout, not requestAnimationFrame: rAF does not run in a background tab,
            // which would leave the height locked until the tab is shown again.
            setTimeout(function() {
                var isLatest = token === projectTableReloadToken;
                if (lock) lock.release(isLatest);
                if (isLatest) {
                    unlockProjectListTableHeight();
                    projectTableSilentDraw = false;
                    projectListAutoRefreshInFlight = false;
                }
            }, 0);
        }
        // Not every reload ends in a draw (ajax error / aborted), so also finish when processing stops.
        $table.on('processing.dt.plReload' + token, function(e, settings, processing) {
            if (!processing) setTimeout(finish, 0);
        });
        var safetyTimer = setTimeout(finish, 60000);
        projectTable.ajax.reload(finish, !!resetPaging);
    }

    /**
     * Keeps the page where it is while the table reloads: the table card keeps its height
     * (an empty / shorter tbody mid-reload would otherwise clamp window.scrollY, often to the top)
     * and the scroll position is put back instantly (html has scroll-behavior: smooth).
     * A scroll the user makes during the reload is left alone.
     */
    function lockProjectListScrollDuringReload() {
        var startX = window.scrollX;
        var startY = window.scrollY;
        var card = document.getElementById('projectTableCard');
        // An overlapping reload keeps the lock of the first one (offsetHeight already includes it)
        if (card) card.style.minHeight = card.offsetHeight + 'px';
        var userScrolled = false;
        var SCROLL_KEYS = ['PageUp', 'PageDown', 'Home', 'End', 'ArrowUp', 'ArrowDown', ' '];
        function onUserScroll(e) {
            if (e.type === 'keydown' && SCROLL_KEYS.indexOf(e.key) === -1) return;
            userScrolled = true;
        }
        var opts = { passive: true, capture: true };
        var events = ['wheel', 'touchmove', 'keydown', 'mousedown'];
        events.forEach(function(name) { window.addEventListener(name, onUserScroll, opts); });
        return {
            /** isLatest=false: a newer reload took over — it restores and unlocks. */
            release: function(isLatest) {
                events.forEach(function(name) { window.removeEventListener(name, onUserScroll, opts); });
                if (!isLatest) return;
                if (!userScrolled && Math.abs(window.scrollY - startY) > 1) {
                    window.scrollTo({ top: startY, left: startX, behavior: 'instant' });
                }
                // The caller unlocks the height next; a real shrink (fewer rows) still clamps then.
            }
        };
    }

    function unlockProjectListTableHeight() {
        var card = document.getElementById('projectTableCard');
        if (card && card.style.minHeight) card.style.minHeight = '';
    }
    var statuses = [
        { key: 'draft', name: '受付', color: 'secondary' },
        { key: 'open', name: '納期検討', color: 'info' },
        { key: 'confirming', name: '仮受', color: 'info' },
        { key: 'quotation', name: '見積', color: 'info' },
        { key: 'contract', name: '請負', color: 'info' },
        { key: 'waiting_documents', name: '資料待ち', color: 'warning' },
        { key: 'in_progress', name: '進行中', color: 'primary' },
        { key: 'calculation_completed', name: '計算終了', color: 'success', energyOnly: true },
        { key: 'application_in_progress', name: '申請作業中', color: 'primary', energyOnly: true },
        { key: 'waiting_invoice', name: '請求待ち', color: 'dark' },
        { key: 'completed', name: '完了', color: 'success' },
        { key: 'paused', name: '一時停止', color: 'warning' },
        { key: 'cancelled', name: '中止', color: 'danger' }
    ];

    var PROJECT_STATUS_KEYS = statuses.map(function(s) { return s.key; });

    // Status filter button behaviour: 単一選択 / 複数選択 (per browser; a stored 'all' falls back to 複数選択)
    var STATUS_SELECT_MODE_STORAGE_KEY = 'projectListStatusSelectMode';
    var STATUS_SELECT_MODES = { single: true, multiple: true };
    function loadStatusSelectMode() {
        try {
            var v = localStorage.getItem(STATUS_SELECT_MODE_STORAGE_KEY);
            return STATUS_SELECT_MODES[v] ? v : 'multiple';
        } catch (e) {
            return 'multiple';
        }
    }
    function saveStatusSelectMode(mode) {
        try { localStorage.setItem(STATUS_SELECT_MODE_STORAGE_KEY, mode); } catch (e) {}
    }
    var ENERGY_ONLY_PROJECT_STATUS_KEYS = {
        calculation_completed: true,
        application_in_progress: true
    };

    function isEnergyDepartmentSelectedForStatus() {
        var name = (window.app && window.app.selectedDepartment && window.app.selectedDepartment.name)
            ? window.app.selectedDepartment.name
            : '';
        if (window.EnergyDrawingShare && typeof window.EnergyDrawingShare.isEnergyDepartmentName === 'function') {
            return window.EnergyDrawingShare.isEnergyDepartmentName(name);
        }
        return String(name || '').trim().indexOf('省エネ') !== -1;
    }

    /**
     * 省エネ departments follow progress by tasks only: the 進捗率 column is titled タスク進捗 and
     * shows just the task button (no bar / percentage).
     */
    var ENERGY_PROGRESS_COLUMN_LABEL = 'タスク進捗';
    /** Column titles that differ on the 省エネ department tab (key -> label). */
    var ENERGY_COLUMN_LABELS = {
        progress: ENERGY_PROGRESS_COLUMN_LABEL,
        manager: '担当者',
        confirmation_notes_caily: '入力注意点項目'
    };
    /** Columns 省エネ departments do not use: never shown on that tab, not offered in 列の表示. */
    var ENERGY_HIDDEN_COLUMN_KEYS = { teams: true, members: true, caily_nouki: true, guis_nouki: true };
    /** Columns only 省エネ departments use: never shown on any other tab, not offered in 列の表示 there. */
    var ENERGY_ONLY_COLUMN_KEYS = { energy_materials: true };

    function getProjectBaseColumnLabel(col) {
        if (!col) return '';
        if (isEnergyDepartmentSelectedForStatus()
            && Object.prototype.hasOwnProperty.call(ENERGY_COLUMN_LABELS, col.key)) {
            return ENERGY_COLUMN_LABELS[col.key];
        }
        return col.label;
    }
    /** Header title of a base column for the selected department tab. */
    function getProjectBaseColumnTitle(key, defaultLabel) {
        return getProjectBaseColumnLabel({ key: key, label: defaultLabel });
    }
    /** Column hidden on the selected department tab: 省エネ-unused columns there, 省エネ-only columns elsewhere. */
    function isColumnHiddenForEnergyDepartment(columnKey) {
        if (isEnergyDepartmentSelectedForStatus()) return !!ENERGY_HIDDEN_COLUMN_KEYS[columnKey];
        return !!ENERGY_ONLY_COLUMN_KEYS[columnKey];
    }
    /** A column the current user / department tab must not see (CAILY branch rules or 省エネ tab). */
    function isProjectColumnUnavailable(columnKey) {
        return isColumnHiddenForCailyBranch(columnKey) || isColumnHiddenForEnergyDepartment(columnKey);
    }
    /**
     * 高度なフィルター fields the 省エネ tab hides (進捗率, 納品状況, チーム, 担当): their saved values are
     * kept for the other departments but not applied, nor shown as badges, on that tab.
     */
    function energyTabFilterValue(value, emptyValue) {
        return isEnergyDepartmentSelectedForStatus() ? emptyValue : value;
    }
    /** 受注形態 filter: the 省エネ tab offers only すべて / 新規 / 修正 (契約図 / その他 are not applied there). */
    var ENERGY_PROJECT_ORDER_TYPE_FILTER_VALUES = { '': true, 'new': true, 'edit': true };
    function projectOrderTypeFilterValueForTab(value) {
        var v = String(value || '');
        return (isEnergyDepartmentSelectedForStatus() && !ENERGY_PROJECT_ORDER_TYPE_FILTER_VALUES[v]) ? '' : v;
    }
    function isEnergyDepartmentProjectRow(row) {
        var name = row && row.department_name != null ? String(row.department_name) : '';
        if (name.trim() === '') {
            return isEnergyDepartmentSelectedForStatus();
        }
        if (window.EnergyDrawingShare && typeof window.EnergyDrawingShare.isEnergyDepartmentName === 'function') {
            return window.EnergyDrawingShare.isEnergyDepartmentName(name);
        }
        return name.indexOf('省エネ') !== -1;
    }

    function getVisibleProjectStatuses() {
        if (isEnergyDepartmentSelectedForStatus()) {
            return statuses.slice();
        }
        return statuses.filter(function(s) { return !s.energyOnly; });
    }

    function isValidProjectStatusKey(key) {
        return PROJECT_STATUS_KEYS.indexOf(String(key || '').trim()) !== -1;
    }

    function normalizeProjectStatusKeys(value) {
        if (!value) return [];
        var raw = Array.isArray(value) ? value : String(value).split(',');
        var seen = {};
        var result = [];
        raw.forEach(function(item) {
            var key = String(item || '').trim();
            if (!isValidProjectStatusKey(key) || seen[key]) return;
            seen[key] = true;
            result.push(key);
        });
        return result;
    }

    function getSelectedStatusKeysFromApp() {
        if (!app) return [];
        if (Array.isArray(app.selectedStatusKeys)) {
            return normalizeProjectStatusKeys(app.selectedStatusKeys);
        }
        if (app.selectedStatus && app.selectedStatus.key) {
            return normalizeProjectStatusKeys(app.selectedStatus.key);
        }
        return [];
    }

    function getProjectStatusLabel(key) {
        var status = statuses.find(function(s) { return s.key === key; });
        var name = status ? status.name : key;
        return (typeof translateText === 'function') ? translateText(name) : name;
    }

    function normalizeProjectVersion(version) {
        var n = Number(version);
        return Number.isFinite(n) && n > 0 ? n : 1;
    }

    function appendPaymentVersionToFormData(formData, projectOrVersion) {
        if (!formData) return;
        var paymentVersion = typeof projectOrVersion === 'object'
            ? projectOrVersion.payment_version
            : projectOrVersion;
        formData.append('payment_version', normalizeProjectVersion(paymentVersion));
    }

    function applyPaymentVersionFromResponse(project, responseData) {
        if (project && responseData && responseData.payment_version != null) {
            project.payment_version = normalizeProjectVersion(responseData.payment_version);
        }
    }

    function appendProjectVersionToFormData(formData, version) {
        if (!formData) return;
        formData.append('version', normalizeProjectVersion(version));
    }

    function applyProjectVersionFromResponse(project, responseData) {
        if (project && responseData && responseData.version != null) {
            project.version = normalizeProjectVersion(responseData.version);
        }
    }

    window.appendPaymentVersionToFormData = appendPaymentVersionToFormData;
    window.applyPaymentVersionFromResponse = applyPaymentVersionFromResponse;

    /**
     * Someone else saved the project first; nothing was written. The shared dialog
     * (assets/js/version-conflict.js) keeps what the user typed unless they choose to load the
     * latest data, which runs onReload (the 決済情報 dialog reopens itself; a page reload when
     * none is given).
     */
    function handleProjectVersionConflict(responseData, onReload) {
        if (typeof window.resolveVersionConflict === 'function') {
            return window.resolveVersionConflict(responseData, onReload);
        }
        if (!responseData || (responseData.error !== 'version_conflict' && responseData.error !== 'version_required')) {
            return false;
        }
        var msg = responseData.message || translateText('他のユーザーが先に更新しました。');
        if (window.confirm(msg + '\n\n最新の内容を読み込みますか？（入力中の内容は破棄されます）')) {
            if (typeof onReload === 'function') onReload(); else window.location.reload();
        }
        return true;
    }
    window.handleProjectVersionConflict = handleProjectVersionConflict;
    var priorities = [
        {
            key: 'low',
            name: '低',
            color: 'secondary'
        },
        {
            key: 'medium',
            name: '中',
            color: 'primary'
        },
        {
            key: 'high',
            name: '高',
            color: 'warning'
        },
        {
            key: 'urgent',
            name: '緊急',
            color: 'danger'
        },
    ];
    // --- LocalStorage filter state ---
    const FILTER_STORAGE_KEY = 'projectListFilters';
    // filters of the departments other than the one in FILTER_STORAGE_KEY: { departmentId: filters }
    const FILTER_BY_DEPARTMENT_STORAGE_KEY = 'projectListFiltersByDepartment';
    const FILTER_RESET_PREFS_KEY = 'projectListFilterResetPrefs';
    const NOTE_DISPLAY_ONE_LINE_KEY = 'projectListNoteDisplayOneLine';
    const NOTE_DISPLAY_FULL_HEIGHT_KEY = 'projectListNoteDisplayFullHeight';

    function isNoteDisplayOneLine() {
        try {
            var v = localStorage.getItem(NOTE_DISPLAY_ONE_LINE_KEY);
            if (v === null || v === undefined || v === '') return false; // default: off (show all lines)
            return v === '1' || v === 'true';
        } catch (e) {
            return false;
        }
    }

    function setNoteDisplayOneLine(enabled) {
        try {
            localStorage.setItem(NOTE_DISPLAY_ONE_LINE_KEY, enabled ? '1' : '0');
        } catch (e) { /* ignore */ }
        applyNoteDisplayOneLineClass(enabled);
    }

    function applyNoteDisplayOneLineClass(enabled) {
        var on = enabled !== undefined && enabled !== null ? !!enabled : isNoteDisplayOneLine();
        if (typeof document !== 'undefined' && document.body) {
            document.body.classList.toggle('project-notes-one-line', on);
        }
        var card = typeof document !== 'undefined' ? document.getElementById('projectTableCard') : null;
        if (card) {
            card.classList.toggle('project-notes-one-line', on);
        }
        var $sw = $('#noteDisplayOneLineSwitch');
        if ($sw.length && $sw.prop('checked') !== on) {
            $sw.prop('checked', on);
        }
        var pop = typeof document !== 'undefined' ? document.getElementById('projectNoteHoverPopup') : null;
        if (pop && !on) {
            pop.style.display = 'none';
        }
        return on;
    }

    /** メモを全部表示: GUISメモ / CAILYメモ cells grow to fit every note (no 200px box). Default off. */
    function isNoteDisplayFullHeight() {
        try {
            var v = localStorage.getItem(NOTE_DISPLAY_FULL_HEIGHT_KEY);
            return v === '1' || v === 'true';
        } catch (e) {
            return false;
        }
    }

    function setNoteDisplayFullHeight(enabled) {
        try {
            localStorage.setItem(NOTE_DISPLAY_FULL_HEIGHT_KEY, enabled ? '1' : '0');
        } catch (e) { /* ignore */ }
        applyNoteDisplayFullHeightClass(enabled);
    }

    function applyNoteDisplayFullHeightClass(enabled) {
        var on = enabled !== undefined && enabled !== null ? !!enabled : isNoteDisplayFullHeight();
        var card = typeof document !== 'undefined' ? document.getElementById('projectTableCard') : null;
        if (card) {
            card.classList.toggle('project-notes-full-height', on);
        }
        var $sw = $('#noteDisplayFullHeightSwitch');
        if ($sw.length && $sw.prop('checked') !== on) {
            $sw.prop('checked', on);
        }
        return on;
    }
    const KEEP_TEAM_ON_RESET_KEY = 'project_list_keep_team_on_reset';
    const KEEP_COMPANY_ON_RESET_KEY = 'project_list_keep_company_on_reset';
    const SELECTED_DEPARTMENT_KEY = 'projectListSelectedDepartment';
    const COLUMN_VISIBILITY_KEY = 'projectListColumnVisibility';
    const COLUMN_VISIBILITY_STORAGE_VERSION = 2;
    const COLUMN_ORDER_STORAGE_KEY = 'projectListColumnOrder';
    const COLUMN_WIDTH_STORAGE_KEY = 'projectListColumnWidths';
    const SCROLL_RESTORE_KEY = 'projectListScrollY';
    const PROJECT_FILTER_BOX_OPEN_KEY = 'projectAdvancedFilterBoxOpen';

    // Header multi-select → temporary hide (session only, not 列の表示 prefs)
    var projectListHeaderSelectedKeys = [];
    var projectListHeaderAnchorKey = '';
    var projectListHeaderPointer = { active: false, moved: false, startX: 0, startY: 0 };
    var projectListTempHiddenKeys = {};

    // Server-side per-department column defaults (visibility / order / widths)
    var departmentProjectListColumnDefaults = {};
    var departmentProjectListColumnDefaultsLoading = {};

    function getActiveProjectListDepartmentId() {
        return (window.app && window.app.selectedDepartment && window.app.selectedDepartment.id)
            ? window.app.selectedDepartment.id
            : null;
    }

    function isProjectListAdminUser() {
        return typeof USER_ROLE !== 'undefined' && USER_ROLE === 'administrator';
    }

    function getDepartmentColumnDefaults(departmentId) {
        var id = departmentId != null ? String(departmentId) : '';
        if (!id) return null;
        return departmentProjectListColumnDefaults.hasOwnProperty(id)
            ? departmentProjectListColumnDefaults[id]
            : null;
    }

    function ensureDepartmentProjectListColumnDefaults(departmentId) {
        var id = departmentId != null ? String(departmentId) : '';
        if (!id) return Promise.resolve(null);
        if (departmentProjectListColumnDefaults.hasOwnProperty(id)) {
            return Promise.resolve(departmentProjectListColumnDefaults[id]);
        }
        if (departmentProjectListColumnDefaultsLoading[id]) {
            return departmentProjectListColumnDefaultsLoading[id];
        }
        departmentProjectListColumnDefaultsLoading[id] = axios.get(
            '/api/index.php?model=department&method=getProjectListColumnDefaults&department_id='
            + encodeURIComponent(id)
        ).then(function(res) {
            var data = res && res.data ? res.data : {};
            var config = null;
            if (data && data.config && typeof data.config === 'object') {
                config = {
                    visibility: (data.config.visibility && typeof data.config.visibility === 'object')
                        ? data.config.visibility : {},
                    order: Array.isArray(data.config.order) ? data.config.order.slice() : [],
                    widths: (data.config.widths && typeof data.config.widths === 'object')
                        ? data.config.widths : {}
                };
                if (!Object.keys(config.visibility).length && !config.order.length && !Object.keys(config.widths).length) {
                    config = null;
                }
            }
            departmentProjectListColumnDefaults[id] = config;
            return config;
        }).catch(function(err) {
            console.warn('Failed to load department column defaults', err);
            departmentProjectListColumnDefaults[id] = null;
            return null;
        }).finally(function() {
            delete departmentProjectListColumnDefaultsLoading[id];
        });
        return departmentProjectListColumnDefaultsLoading[id];
    }

    function buildCurrentDepartmentColumnDefaultsPayload(departmentId) {
        var defs = customFieldColumnDefinitions || [];
        var visibility = {};
        if (projectTable && $.fn.DataTable.isDataTable('#projectTable')) {
            visibility = reconcileColumnVisibilityWithTable(
                projectTable,
                loadColumnVisibilityFromLocalStorage(defs),
                defs
            );
        } else {
            visibility = loadColumnVisibilityFromLocalStorage(defs);
        }
        var order = (projectTable && $.fn.DataTable.isDataTable('#projectTable'))
            ? getCurrentProjectColumnOrderKeys(projectTable)
            : (loadProjectColumnOrder(departmentId, true) || getDefaultProjectColumnKeys(defs));
        return {
            visibility: visibility,
            order: order,
            widths: getCurrentProjectColumnWidths(projectTable, departmentId)
        };
    }

    function saveDepartmentProjectListColumnDefaults(departmentId) {
        if (!isProjectListAdminUser()) {
            if (typeof showMessage === 'function') {
                showProjectListError(translateText('権限がありません'));
            }
            return;
        }
        if (!departmentId) {
            if (typeof showMessage === 'function') {
                showProjectListError(translateText('部署を選択してください'));
            }
            return;
        }
        var depName = (window.app && window.app.selectedDepartment && window.app.selectedDepartment.name)
            ? window.app.selectedDepartment.name
            : '';
        var confirmMsg = depName
            ? (translateText('現在の列設定を部署のデフォルトとして保存しますか？') + '\n(' + depName + ')')
            : translateText('現在の列設定を部署のデフォルトとして保存しますか？');
        if (!window.confirm(confirmMsg)) {
            return;
        }
        var config = buildCurrentDepartmentColumnDefaultsPayload(departmentId);
        axios.post('/api/index.php?model=department&method=saveProjectListColumnDefaults', {
            department_id: departmentId,
            config: config
        }).then(function(res) {
            var data = res && res.data ? res.data : {};
            if (data.success === false || data.error) {
                if (typeof showMessage === 'function') {
                    showProjectListError(data.message || data.error || translateText('保存に失敗しました'));
                }
                return;
            }
            departmentProjectListColumnDefaults[String(departmentId)] = {
                visibility: Object.assign({}, config.visibility || {}),
                order: Array.isArray(config.order) ? config.order.slice() : [],
                widths: Object.assign({}, config.widths || {})
            };
            if (typeof showMessage === 'function') {
                showMessage(translateText('部署の列デフォルトを保存しました'));
            }
        }).catch(function(err) {
            var msg = (err && err.response && err.response.data && (err.response.data.message || err.response.data.error))
                || (err && err.message)
                || translateText('保存に失敗しました');
            if (typeof showMessage === 'function') {
                showProjectListError(msg);
            }
        });
    }

    function initProjectFilterBoxCollapseState() {
        var box = document.getElementById('projectFilterBox');
        if (!box) return;

        var open = false;
        try {
            open = localStorage.getItem(PROJECT_FILTER_BOX_OPEN_KEY) === '1';
        } catch (e) {}

        if (typeof bootstrap !== 'undefined' && bootstrap.Collapse) {
            var collapse = bootstrap.Collapse.getOrCreateInstance(box, { toggle: false });
            if (open) {
                collapse.show();
            }
        } else if (open) {
            box.classList.add('show');
            var btn = document.getElementById('projectFilterToggleBtn');
            if (btn) btn.setAttribute('aria-expanded', 'true');
        }

        if (!box._projectFilterBoxStateBound) {
            box._projectFilterBoxStateBound = true;
            box.addEventListener('shown.bs.collapse', function() {
                try { localStorage.setItem(PROJECT_FILTER_BOX_OPEN_KEY, '1'); } catch (e) {}
            });
            box.addEventListener('hidden.bs.collapse', function() {
                try { localStorage.setItem(PROJECT_FILTER_BOX_OPEN_KEY, '0'); } catch (e) {}
            });
        }
    }
    const PROJECT_LIST_COL_MIN_WIDTH = 40;
    const PROJECT_LIST_COL_MAX_WIDTH = 1200;
    /** Width for a visible column that has neither a saved nor a configured width */
    const PROJECT_LIST_COL_DEFAULT_FALLBACK_WIDTH = 80;

    var pendingScrollRestore = null;
    var projectListColumnResizeDrag = null;
    var projectListResizeDepartmentId = null;
    var scrollRestoreApplied = false;
    var projectListBackNavigationHandled = false;
    /** Class on UI-only badges stripped during Excel export (shared with project-list-excel.js). */
    var REMOVE_FOR_EXCEL_CLASS = 'removeForExcel';
    /** Excel export — lazy-loaded from project-list-excel.js */
    function ensureProjectListExcelModule() {
        if (window.ProjectListExcelInstalled) {
            return Promise.resolve();
        }
        if (window.__projectListExcelLoading) {
            return window.__projectListExcelLoading;
        }
        var loader = withAppLoader();
        if (!loader) {
            return Promise.reject(new Error('AppLoader missing'));
        }
        var root = projectListAssetRoot();
        var pcv = projectListProjectCacheV();
        window.__projectListExcelLoading = loader.loadScript(
            root + 'project/assets/js/project-list-excel.js' + (pcv ? ('?v=' + pcv) : '')
        ).then(function() {
            window.__projectListExcelLoading = null;
        });
        return window.__projectListExcelLoading;
    }

    function ensureProjectListExcelButtons(dt) {
        if (typeof window.__ensureProjectListExcelButtonsImpl === 'function') {
            return window.__ensureProjectListExcelButtonsImpl(dt);
        }
        // initComplete: no-op until user exports (avoid blocking / early excel parse)
        return false;
    }

    function destroyProjectListExcelButtons() {
        if (typeof window.__destroyProjectListExcelButtonsImpl === 'function') {
            window.__destroyProjectListExcelButtonsImpl();
        }
    }

    function exportProjectListToExcel() {
        ensureProjectListExcelModule().then(function() {
            if (typeof window.__exportProjectListToExcelImpl === 'function') {
                window.__exportProjectListToExcelImpl();
            }
        }).catch(function(err) {
            console.error('Failed to load project list Excel module:', err);
            if (typeof showMessage === 'function') {
                showProjectListError('Excel出力機能が利用できません。');
            }
        });
    }

    function exportProjectListToExcelAfterJszip() {
        if (typeof window.__exportProjectListToExcelAfterJszipImpl === 'function') {
            window.__exportProjectListToExcelAfterJszipImpl();
        }
    }

    /**
     * 案件を編集: the shared project form dialog (project-form-modal.js). isManagerOnly: a 管理
     * without full edit rights sees the reduced form.
     */
    window.openQuickEditProjectModal = function(projectId, isManagerOnly) {
        if (typeof window.openProjectFormModal !== 'function') {
            showProjectListError('案件フォームを開けません。ページを再読み込みしてください。');
            return;
        }
        window.openProjectFormModal({
            projectId: projectId,
            managerOnly: !!isManagerOnly,
            onSaved: function() {
                if (projectTable) reloadProjectTable(false);
            }
        });
    };

    function isBackForwardNavigation(event) {
        if (event && event.persisted) {
            return true;
        }
        try {
            var nav = performance.getEntriesByType('navigation')[0];
            return nav && nav.type === 'back_forward';
        } catch (e) {
            return false;
        }
    }

    function resetProjectTableDom() {
        var cardBody = document.querySelector('#projectTableCard .card-body');
        if (!cardBody) {
            return;
        }
        cardBody.querySelectorAll('.dataTables_wrapper, .dt-container, #projectTable_wrapper').forEach(function(el) {
            el.remove();
        });
        var toolsRow = document.getElementById('projectListColumnToolsRow');
        var hint = document.getElementById('projectTableScrollHint');
        var table = document.getElementById('projectTable');
        if (table) {
            table.remove();
        }
        table = document.createElement('table');
        table.id = 'projectTable';
        table.className = 'table table-striped';
        var insertAfter = toolsRow || hint;
        if (insertAfter) {
            insertAfter.insertAdjacentElement('afterend', table);
        } else {
            cardBody.appendChild(table);
        }
    }

    function saveProjectListScroll() {
        try {
            var depId = window.app && app.selectedDepartment ? app.selectedDepartment.id : null;
            var page = 0;
            if (projectTable && $.fn.DataTable.isDataTable('#projectTable')) {
                page = projectTable.page();
            }
            sessionStorage.setItem(SCROLL_RESTORE_KEY, JSON.stringify({
                y: window.scrollY,
                departmentId: depId,
                page: page
            }));
        } catch (e) { /* ignore */ }
    }

    function getSavedProjectListScroll() {
        try {
            var raw = sessionStorage.getItem(SCROLL_RESTORE_KEY);
            if (!raw) return null;
            return JSON.parse(raw);
        } catch (e) {
            return null;
        }
    }

    function clearSavedProjectListScroll() {
        try {
            sessionStorage.removeItem(SCROLL_RESTORE_KEY);
        } catch (e) { /* ignore */ }
    }

    function scheduleProjectListScrollRestore(saved) {
        if (!saved || typeof saved.y !== 'number' || saved.y < 0) {
            return;
        }
        var depId = window.app && app.selectedDepartment ? app.selectedDepartment.id : null;
        if (saved.departmentId != null && depId != null && String(saved.departmentId) !== String(depId)) {
            clearSavedProjectListScroll();
            return;
        }
        scrollRestoreApplied = false;
        pendingScrollRestore = {
            y: saved.y,
            page: typeof saved.page === 'number' ? saved.page : 0
        };
    }

    function applyPendingProjectListScrollRestore() {
        if (!pendingScrollRestore || scrollRestoreApplied) {
            return;
        }
        scrollRestoreApplied = true;
        var target = pendingScrollRestore;
        pendingScrollRestore = null;
        clearSavedProjectListScroll();

        function doScroll() {
            requestAnimationFrame(function() {
                requestAnimationFrame(function() {
                    window.scrollTo(0, target.y);
                });
            });
        }

        if (!projectTable || !$.fn.DataTable.isDataTable('#projectTable')) {
            doScroll();
            return;
        }
        var currentPage = projectTable.page();
        if (typeof target.page === 'number' && target.page !== currentPage) {
            $('#projectTable').one('draw.dt.scrollRestore', function() {
                doScroll();
            });
            projectTable.page(target.page).draw(false);
        } else {
            doScroll();
        }
    }

    function safeParseJson(raw) {
        try {
            return JSON.parse(raw);
        } catch (e) {
            return null;
        }
    }

    function isValidProjectListResponse(json) {
        return !!json && Array.isArray(json.data) && !json.error && !json.sError;
    }

    /**
     * Auto refresh is skipped while the user is in the middle of something the redraw
     * would destroy or interrupt; it runs on a later tick once they are done.
     */
    function isProjectListBusyForAutoRefresh() {
        if (document.hidden) return true;
        if (businessDocumentModalOpen || isInitializingTable) return true;
        if (window.app && app.loading) return true;
        if (document.querySelector('.modal.show, .offcanvas.show, .offcanvas.showing, .swal2-container, .dropdown-menu.show, .flatpickr-calendar.open')) {
            return true;
        }
        if ($('#projectRowContextMenu:visible, #confirmationNoteContextMenu:visible').length) return true;
        var active = document.activeElement;
        if (active && active !== document.body) {
            if (active.isContentEditable || active.tagName === 'TEXTAREA') return true;
            if (active.tagName === 'INPUT' && /^(text|search|number|date|month|email|tel|url|password)$/i.test(active.type || 'text')) {
                return true;
            }
        }
        // Text being selected (e.g. to copy from a cell)
        var selection = window.getSelection ? window.getSelection() : null;
        if (selection && !selection.isCollapsed && String(selection).trim() !== '') return true;
        var settings = projectTable && projectTable.settings ? projectTable.settings()[0] : null;
        if (settings && settings.jqXHR && settings.jqXHR.readyState !== 4) return true;
        return false;
    }

    function runProjectListAutoRefreshIfDue() {
        if (!projectTable || !$.fn.DataTable.isDataTable('#projectTable')) return;
        if (projectListAutoRefreshInFlight) return;
        if (Date.now() - projectListLastLoadAt < PROJECT_LIST_AUTO_REFRESH_MS) return;
        if (isProjectListBusyForAutoRefresh()) return;
        reloadProjectTable(false, { silent: true, autoRefresh: true });
    }

    function startProjectListAutoRefresh() {
        if (autoRefreshTimer) return;
        // Check often, reload only when due — so a skipped (busy / hidden tab) refresh
        // runs soon after instead of waiting another full 5 minutes.
        autoRefreshTimer = setInterval(runProjectListAutoRefreshIfDue, 15000);
        document.addEventListener('visibilitychange', function() {
            if (!document.hidden) runProjectListAutoRefreshIfDue();
        });
    }

    function bindProjectListLoadTracking() {
        $('#projectTable').off('xhr.dt.plLoadTrack').on('xhr.dt.plLoadTrack', function(e, settings, json) {
            if (isValidProjectListResponse(json)) {
                projectListLastGoodJson = json;
                projectListLastLoadAt = Date.now();
                return;
            }
            if (json === null) {
                // Ajax error: DataTables 2 leaves bDrawing set, so it never hides the processing
                // indicator — now a full-screen overlay, that would block the page.
                setTimeout(function() {
                    if (settings.jqXHR && settings.jqXHR.readyState !== 4) return; // a newer request runs
                    settings.bDrawing = false;
                    try {
                        new $.fn.dataTable.Api(settings).processing(false);
                    } catch (err) {
                        $('#projectTable_processing').hide();
                    }
                }, 0);
            }
            if (json === null && projectListAutoRefreshInFlight) {
                // Network error on an auto refresh: DataTables keeps the old rows; true = no alert.
                // Retry in about a minute rather than on every 15s tick while offline.
                projectListLastLoadAt = Date.now() - PROJECT_LIST_AUTO_REFRESH_MS + 60000;
                console.warn('[project-list] auto refresh: request failed, keeping current rows');
                return true;
            }
        });
    }

    function bindProjectListScrollRestoreOnTableLoad() {
        $('#projectTable').off('xhr.dt.scrollRestore').on('xhr.dt.scrollRestore', function(e, settings, json) {
            if (!pendingScrollRestore || scrollRestoreApplied) {
                return;
            }
            if (!json || !Array.isArray(json.data)) {
                return;
            }
            $('#projectTable').off('draw.dt.scrollRestore').one('draw.dt.scrollRestore', function() {
                applyPendingProjectListScrollRestore();
            });
        });
    }

    /** Sau khi Back/Forward (bfcache): DataTable state cũ thường hỏng — destroy và init lại. */
    async function ensureProjectTableLoadedAfterBack() {
        if (!window.app || !window.app.selectedDepartment || !window.app.selectedDepartment.id) {
            return false;
        }
        projectTableSilentDraw = false;
        destroyProjectTable();
        loadFiltersFromLocalStorage();
        if (window.app && Array.isArray(window.app.teams)) {
            refreshFilterTeamSelect(window.app.teams);
        }
        window.app.loading = true;
        try {
            await initializeProjectTable();
            if (!projectTable || !$.fn.DataTable.isDataTable('#projectTable')) {
                return false;
            }
            await new Promise(function(resolve) {
                var settled = false;
                function finish() {
                    if (settled) return;
                    settled = true;
                    resolve();
                }
                $('#projectTable').one('draw.dt.backRestore', finish);
                reloadProjectTable(false, { preserveScroll: !!pendingScrollRestore });
                window.setTimeout(finish, 8000);
            });
            return true;
        } catch (e) {
            console.error('Failed to restore project table after back navigation:', e);
            return false;
        } finally {
            if (window.app) {
                window.app.loading = false;
            }
        }
    }

    async function handleProjectListRestoreOnShow(event) {
        if (!isBackForwardNavigation(event)) {
            return;
        }
        loadFiltersFromLocalStorage();
        if (window.app && Array.isArray(window.app.teams)) {
            refreshFilterTeamSelect(window.app.teams);
        }
        if (!window.app) {
            return;
        }
            projectListBackNavigationHandled = true;
        if (!window.app.departments || window.app.departments.length === 0) {
            await window.app.loadDepartments();
            if (window.app.selectedDepartment && window.app.selectedDepartment.id) {
                await ensureProjectTableLoadedAfterBack();
            }
            return;
        }
        var savedDepartment = window.app.loadSelectedDepartmentFromLocalStorage();
        if (savedDepartment && (!window.app.selectedDepartment || window.app.selectedDepartment.id !== savedDepartment.id)) {
            var department = window.app.departments.find(function(d) {
                return d && d.id == savedDepartment.id && d.can_project == 1;
            });
            if (department) {
                window.app.viewProjects(department);
                return;
            }
        }
        if (window.app.selectedDepartment && window.app.selectedDepartment.id) {
            await ensureProjectTableLoadedAfterBack();
            return;
        }
        await window.app.loadDepartments();
    }

    function getProjectColumnOrderStorageKey(departmentId) {
        return COLUMN_ORDER_STORAGE_KEY + '_' + (departmentId != null ? String(departmentId) : '0');
    }

    function getProjectColumnWidthStorageKey(departmentId) {
        return COLUMN_WIDTH_STORAGE_KEY + '_' + (departmentId != null ? String(departmentId) : '0');
    }

    function loadProjectColumnWidths(departmentId, localOnly) {
        var out = {};
        try {
            var raw = localStorage.getItem(getProjectColumnWidthStorageKey(departmentId));
            if (raw) {
                var parsed = JSON.parse(raw);
                if (parsed && typeof parsed === 'object' && !Array.isArray(parsed)) {
                    Object.keys(parsed).forEach(function(key) {
                        var w = parseInt(parsed[key], 10);
                        if (!key || isNaN(w) || w < PROJECT_LIST_COL_MIN_WIDTH) return;
                        out[key] = Math.min(PROJECT_LIST_COL_MAX_WIDTH, w);
                    });
                }
            }
        } catch (e) { /* ignore */ }
        if (Object.keys(out).length || localOnly) {
            return out;
        }
        var deptDef = getDepartmentColumnDefaults(departmentId);
        if (deptDef && deptDef.widths && typeof deptDef.widths === 'object') {
            Object.keys(deptDef.widths).forEach(function(key) {
                var w = parseInt(deptDef.widths[key], 10);
                if (!key || isNaN(w) || w < PROJECT_LIST_COL_MIN_WIDTH) return;
                out[key] = Math.min(PROJECT_LIST_COL_MAX_WIDTH, w);
            });
        }
        return out;
    }

    function saveProjectColumnWidth(departmentId, columnName, widthPx) {
        if (!columnName) return;
        var w = parseInt(widthPx, 10);
        if (isNaN(w)) return;
        w = Math.max(PROJECT_LIST_COL_MIN_WIDTH, Math.min(PROJECT_LIST_COL_MAX_WIDTH, w));
        var widths = loadProjectColumnWidths(departmentId);
        widths[columnName] = w;
        try {
            localStorage.setItem(getProjectColumnWidthStorageKey(departmentId), JSON.stringify(widths));
        } catch (e) { /* ignore */ }
    }

    function getProjectListTableWrapper() {
        var $tbl = $('#projectTable');
        var $w = $tbl.closest('.dt-container');
        if ($w.length) return $w;
        $w = $tbl.closest('.dataTables_wrapper');
        if ($w.length) return $w;
        return $('#projectTable_wrapper');
    }

    // DataTables (2.x) scrollX renders the header in a separate ".dt-scroll-head" table
    // and the body in a ".dt-scroll-body" table, each with its own <colgroup>. The actual
    // rendered column width is controlled by the matching <col> element's width, not by
    // the <th>/<td> style — and calling columns.adjust() re-measures/overrides any width
    // we set on the header cell. So resizing must write directly to the <col> elements
    // (found by visual position, since colgroups only contain visible columns) and must
    // NOT trigger columns.adjust() while dragging.
    function getProjectListScrollColGroups() {
        var $wrapper = getProjectListTableWrapper();
        var groups = [];
        $wrapper.find('.dt-scroll-head colgroup, .dataTables_scrollHead colgroup, .dt-scroll-body colgroup, .dataTables_scrollBody colgroup').each(function() {
            groups.push(this);
        });
        return groups;
    }

    function getVisualHeaderPosition(header) {
        if (!header || !header.parentElement) return -1;
        return Array.prototype.indexOf.call(header.parentElement.children, header);
    }

    // With the default "table-layout: auto", widths set on <col>/<td> are only hints:
    // the browser can still resize columns based on content or redistribute freed space
    // to other columns, so live drag resizing barely shows any visible change (it only
    // "sticks" after a full draw() because DataTables rebuilds the whole layout from
    // scratch then). Forcing "fixed" layout makes the browser strictly honor the <col>
    // widths we set, so both expand and shrink take effect immediately while dragging.
    function forceProjectListFixedTableLayout() {
        try {
            var bodyTable = document.getElementById('projectTable');
            if (bodyTable) bodyTable.style.tableLayout = 'fixed';
            var $wrapper = getProjectListTableWrapper();
            $wrapper.find('.dt-scroll-head table, .dataTables_scrollHead table').each(function() {
                this.style.tableLayout = 'fixed';
            });
        } catch (e) { /* ignore */ }
    }

    function getProjectTableColumnWidthPx(table, colIndex) {
        if (!table || colIndex == null || colIndex < 0) return null;
        try {
            var header = table.column(colIndex).header();
            if (!header) return null;
            return Math.round(header.getBoundingClientRect().width) || Math.round($(header).outerWidth());
        } catch (e) {
            return null;
        }
    }

    function clearProjectListCellWidthStyles(cell) {
        if (!cell) return;
        cell.style.removeProperty('width');
        cell.style.removeProperty('min-width');
        cell.style.removeProperty('max-width');
        var firstChild = cell.firstElementChild;
        if (firstChild && firstChild.classList && firstChild.classList.contains('dt-scroll-sizing')) {
            firstChild.style.removeProperty('width');
            firstChild.style.removeProperty('min-width');
            firstChild.style.removeProperty('max-width');
        }
    }

    function clearProjectListTableLayoutOverrides() {
        var bodyTable = document.getElementById('projectTable');
        if (bodyTable) {
            bodyTable.style.removeProperty('width');
        }
        var $wrapper = getProjectListTableWrapper();
        $wrapper.find('.dt-scroll-headInner, .dataTables_scrollHeadInner').css('width', '');
        $wrapper.find('.dt-scroll-head table, .dataTables_scrollHead table').each(function() {
            this.style.removeProperty('width');
        });
    }

    function applyProjectListColElementWidth(colEl, wStr) {
        if (!colEl) return;
        colEl.style.width = wStr;
        colEl.style.minWidth = wStr;
        colEl.style.removeProperty('max-width');
    }

    function applyProjectListCellWidthStyle(cell, wStr) {
        if (!cell) return;
        cell.style.width = wStr;
        cell.style.minWidth = wStr;
        cell.style.removeProperty('max-width');
        var firstChild = cell.firstElementChild;
        if (firstChild && firstChild.classList && firstChild.classList.contains('dt-scroll-sizing')) {
            firstChild.style.width = wStr;
            firstChild.style.minWidth = wStr;
            firstChild.style.removeProperty('max-width');
        }
    }

    function getProjectListTableTotalWidthPx(table) {
        var bodyTable = document.getElementById('projectTable');
        if (bodyTable && bodyTable.style.width) {
            var parsed = parseInt(bodyTable.style.width, 10);
            if (!isNaN(parsed) && parsed > 0) return parsed;
        }
        if (bodyTable) {
            return Math.round(bodyTable.getBoundingClientRect().width) || 0;
        }
        return 0;
    }

    function setProjectListTableTotalWidthPx(table, totalPx) {
        var total = parseInt(totalPx, 10);
        if (isNaN(total) || total < 1) return;
        var wStr = total + 'px';
        var $wrapper = getProjectListTableWrapper();
        $wrapper.find('.dt-scroll-headInner, .dataTables_scrollHeadInner').css('width', wStr);
        $wrapper.find('.dt-scroll-head table, .dataTables_scrollHead table').first().css('width', wStr);
        var bodyTable = document.getElementById('projectTable');
        if (bodyTable) bodyTable.style.width = wStr;
    }

    function getProjectListColumnWidthFromState(table, colIndex) {
        if (!table || colIndex == null || colIndex < 0) return 0;
        try {
            var settings = table.settings()[0];
            var ao = settings && settings.aoColumns ? settings.aoColumns[colIndex] : null;
            if (ao && ao.sWidth) {
                var fromState = parseInt(String(ao.sWidth), 10);
                if (!isNaN(fromState) && fromState > 0) return fromState;
            }
            if (ao && ao.colEl && ao.colEl[0] && ao.colEl[0].style.width) {
                var fromCol = parseInt(ao.colEl[0].style.width, 10);
                if (!isNaN(fromCol) && fromCol > 0) return fromCol;
            }
        } catch (e) { /* ignore */ }
        return getProjectTableColumnWidthPx(table, colIndex) || 0;
    }

    function syncProjectListScrollTableWidth(table) {
        if (!table) return;
        var settings = table.settings()[0];
        if (!settings) return;
        var total = 0;
        for (var i = 0; i < settings.aoColumns.length; i++) {
            var ao = settings.aoColumns[i];
            if (!ao.bVisible) continue;
            var w = getProjectListColumnWidthFromState(table, i);
            if (w > 0) total += w;
        }
        if (total <= 0) return;
        setProjectListTableTotalWidthPx(table, total);
    }

    function setProjectTableColumnWidthPx(table, colIndex, widthPx, options) {
        if (!table || colIndex == null || colIndex < 0) return null;
        var opts = options || {};
        var w = parseInt(widthPx, 10);
        if (isNaN(w)) return null;
        w = Math.max(PROJECT_LIST_COL_MIN_WIDTH, Math.min(PROJECT_LIST_COL_MAX_WIDTH, w));
        var wStr = w + 'px';
        try {
            var col = table.column(colIndex);
            var header = col.header();
            if (!header) return w;
            applyProjectListCellWidthStyle(header, wStr);

            var settings = table.settings()[0];
            if (settings && settings.aoColumns && settings.aoColumns[colIndex]) {
                settings.aoColumns[colIndex].sWidth = wStr;
                var masterCol = settings.aoColumns[colIndex].colEl;
                if (masterCol && masterCol[0]) {
                    applyProjectListColElementWidth(masterCol[0], wStr);
                }
            }

            // <colgroup> only contains visible columns — use visible index, not DOM child index
            var visibleIdx = col.index('visible');
            if (visibleIdx === null || visibleIdx === undefined || visibleIdx < 0) {
                visibleIdx = getVisualHeaderPosition(header);
            }
            if (visibleIdx >= 0) {
                getProjectListScrollColGroups().forEach(function(colgroup) {
                    applyProjectListColElementWidth(colgroup.children[visibleIdx], wStr);
                });
            }

            col.nodes().each(function() {
                applyProjectListCellWidthStyle(this, wStr);
            });

            if (opts.tableWidthPx != null) {
                setProjectListTableTotalWidthPx(table, opts.tableWidthPx);
            } else if (opts.skipTableWidthSync !== true) {
                syncProjectListScrollTableWidth(table);
            }
        } catch (e) { /* ignore */ }
        return w;
    }

    function clearProjectTableColumnInlineWidths(table) {
        if (!table) return;
        try {
            table.columns().every(function() {
                var header = this.header();
                if (header) clearProjectListCellWidthStyles(header);
                this.nodes().each(function() {
                    clearProjectListCellWidthStyles(this);
                });
            });
            getProjectListScrollColGroups().forEach(function(colgroup) {
                Array.prototype.forEach.call(colgroup.children, function(colEl) {
                    colEl.style.removeProperty('width');
                    colEl.style.removeProperty('min-width');
                    colEl.style.removeProperty('max-width');
                });
            });
            var settings = table.settings()[0];
            if (settings && settings.aoColumns) {
                settings.aoColumns.forEach(function(ao) {
                    if (ao.colEl && ao.colEl[0]) {
                        ao.colEl[0].style.removeProperty('width');
                        ao.colEl[0].style.removeProperty('min-width');
                        ao.colEl[0].style.removeProperty('max-width');
                    }
                    ao.sWidth = null;
                    ao.sWidthOrig = null;
                });
            }
            var $wrapper = getProjectListTableWrapper();
            $wrapper.find('.dt-scroll-head .dt-scroll-sizing, .dt-scroll-body .dt-scroll-sizing').each(function() {
                this.style.removeProperty('width');
                this.style.removeProperty('min-width');
                this.style.removeProperty('max-width');
            });
            clearProjectListTableLayoutOverrides();
        } catch (e) { /* ignore */ }
    }

    /** Width the header needs with its label on one line (sort icon / padding included). */
    function measureProjectListHeaderNaturalWidth(header) {
        if (!header) return 0;
        try {
            header.classList.add('pl-measure-nowrap');
            var w = Math.ceil(header.scrollWidth);
            header.classList.remove('pl-measure-nowrap');
            return w || 0;
        } catch (e) {
            return 0;
        }
    }

    /**
     * Fixed table layout gives a column without an explicit width only the space left over,
     * which is often none (the column collapses to a sliver). Give every visible column
     * without a width its header's one-line width.
     */
    function ensureProjectListVisibleColumnWidths(table) {
        if (!table) return;
        try {
            var settings = table.settings()[0];
            if (!settings || !settings.aoColumns) return;
            var missing = [];
            settings.aoColumns.forEach(function(ao, i) {
                if (!ao.bVisible) return;
                var w = parseInt(String(ao.sWidth || ''), 10);
                if (!isNaN(w) && w >= PROJECT_LIST_COL_MIN_WIDTH) return;
                missing.push(i);
            });
            if (!missing.length) return;
            // Measure all first, then write (avoids one forced layout per column)
            var measured = missing.map(function(i) {
                var natural = measureProjectListHeaderNaturalWidth(table.column(i).header());
                return [i, Math.max(PROJECT_LIST_COL_DEFAULT_FALLBACK_WIDTH, natural)];
            });
            measured.forEach(function(entry) {
                setProjectTableColumnWidthPx(table, entry[0], entry[1], { skipTableWidthSync: true });
            });
        } catch (e) { /* ignore */ }
    }

    function applySavedProjectColumnWidths(table, departmentId) {
        if (!table) return;
        var saved = loadProjectColumnWidths(departmentId);
        Object.keys(saved).forEach(function(colName) {
            var idx = getDataTableColumnIndexByKey(colName, customFieldColumnDefinitions);
            if (idx !== null) {
                setProjectTableColumnWidthPx(table, idx, saved[colName], { skipTableWidthSync: true });
            }
        });
        ensureProjectListVisibleColumnWidths(table);
        syncProjectListScrollTableWidth(table);
    }

    function snapshotProjectListVisibleColumnWidths(table) {
        if (!table) return;
        try {
            // Measure every column first, then write. Alternating a measurement with the
            // style writes of the previous column forced one full table layout per column.
            var measured = [];
            table.columns(':visible').every(function() {
                var idx = this.index();
                var w = getProjectTableColumnWidthPx(table, idx);
                if (w) measured.push([idx, w]);
            });
            measured.forEach(function(entry) {
                setProjectTableColumnWidthPx(table, entry[0], entry[1], { skipTableWidthSync: true });
            });
            syncProjectListScrollTableWidth(table);
        } catch (e) { /* ignore */ }
    }

    function _plStartResizeDrag(table, handleEl, pageX) {
        var colName = handleEl.getAttribute('data-col-name');
        if (!colName || !table) return;
        var colIdx = getDataTableColumnIndexByKey(colName, customFieldColumnDefinitions);
        if (colIdx === null) return;
        var header = table.column(colIdx).header();
        // getBoundingClientRect gives the real rendered width, unaffected by min-width style
        var startWidth = header ? Math.round(header.getBoundingClientRect().width) : 80;
        if (!startWidth || startWidth < 1) startWidth = $(header).outerWidth() || 80;
        snapshotProjectListVisibleColumnWidths(table);
        startWidth = getProjectTableColumnWidthPx(table, colIdx) || startWidth;
        $('body').addClass('pl-col-resizing');
        projectListColumnResizeDrag = {
            table: table,
            colIdx: colIdx,
            colName: colName,
            startX: pageX,
            startWidth: startWidth,
            startTableWidth: getProjectListTableTotalWidthPx(table),
            departmentId: projectListResizeDepartmentId,
            currentWidth: null
        };
    }

    function injectProjectListColumnResizeHandles(table) {
        if (!table) return;
        try {
            table.columns(':visible').every(function() {
                var header = this.header();
                if (!header) return;
                var $th = $(header);
                var name = this.name() || '';
                $th.addClass('pl-col-resizable-th');
                var $handle = $th.find('.pl-col-resize-handle');
                if (!$handle.length) {
                    $('<div class="pl-col-resize-handle" aria-hidden="true"></div>').appendTo($th);
                    $handle = $th.find('.pl-col-resize-handle');
                }
                var handleEl = $handle[0];
                $handle.attr('data-col-name', name);
                // Attach native listener directly on element (target phase) so it fires
                // before ColReorder's listener on the parent <th> in the bubble phase.
                if (handleEl && !handleEl._plResizeBound) {
                    handleEl._plResizeBound = true;
                    handleEl.addEventListener('mousedown', function(e) {
                        e.preventDefault();
                        e.stopPropagation();
                        e.stopImmediatePropagation();
                        _plStartResizeDrag(table, handleEl, e.pageX);
                    }, false);
                }
            });
        } catch (e) { /* ignore */ }
    }

    function unbindProjectListColumnResize() {
        if (projectListColumnResizeDrag && projectListColumnResizeDrag.table) {
            projectListColumnResizeDrag.table = null;
        }
        projectListColumnResizeDrag = null;
        $('body').removeClass('pl-col-resizing');
    }

    function applyPendingProjectListColumnResize(drag) {
        if (!drag || !drag.table || drag.pendingWidth == null) return;
        var width = drag.pendingWidth;
        drag.pendingWidth = null;
        var tableWidthPx = Math.max(1, (drag.startTableWidth || 0) + (width - drag.startWidth));
        var newW = setProjectTableColumnWidthPx(drag.table, drag.colIdx, width, {
            tableWidthPx: tableWidthPx
        });
        if (newW) drag.currentWidth = newW;
    }

    function bindProjectListColumnResizeDocumentEvents() {
        if (window.__projectListColumnResizeDocBound) return;
        window.__projectListColumnResizeDocBound = true;
        document.addEventListener('mousemove', function(e) {
            var drag = projectListColumnResizeDrag;
            if (!drag || !drag.table) return;
            e.preventDefault();
            var rawW = drag.startWidth + (e.pageX - drag.startX);
            var clampedW = Math.max(PROJECT_LIST_COL_MIN_WIDTH, Math.min(PROJECT_LIST_COL_MAX_WIDTH, parseInt(rawW, 10)));
            if (isNaN(clampedW)) return;
            // The width is written to the header, the <col>s and every cell of the column.
            // A mouse can report several moves per frame, so keep only the latest width and
            // apply it once per animation frame.
            drag.pendingWidth = clampedW;
            if (!drag.frameId) {
                drag.frameId = requestAnimationFrame(function() {
                    drag.frameId = 0;
                    applyPendingProjectListColumnResize(drag);
                });
            }
        }, { passive: false });
        document.addEventListener('mouseup', function() {
            var drag = projectListColumnResizeDrag;
            if (!drag) return;
            // Apply a width that is still waiting for its frame before saving
            if (drag.frameId) {
                cancelAnimationFrame(drag.frameId);
                drag.frameId = 0;
            }
            applyPendingProjectListColumnResize(drag);
            $('body').removeClass('pl-col-resizing');
            var finalW = drag.currentWidth || getProjectTableColumnWidthPx(drag.table, drag.colIdx);
            if (finalW && drag.colName) {
                saveProjectColumnWidth(drag.departmentId, drag.colName, finalW);
                clearProjectListPresetSelection();
            }
            projectListColumnResizeDrag = null;
        });
    }

    function reapplyProjectListColumnWidthsAfterLayout(table, departmentId) {
        if (!table || !$.fn.DataTable.isDataTable('#projectTable')) return;
        forceProjectListFixedTableLayout();
        applySavedProjectColumnWidths(table, departmentId);
        injectProjectListColumnResizeHandles(table);
        applyProjectListTemporaryHiddenColumns(table);
        refreshProjectListHeaderColumnUi(table);
    }

    function initProjectListColumnResize(table, departmentId) {
        if (!table) return;
        projectListResizeDepartmentId = departmentId;
        bindProjectListColumnResizeDocumentEvents();
        bindProjectListHeaderColumnSelect();
        forceProjectListFixedTableLayout();
        try { table.columns.adjust(); } catch (e) { /* ignore */ }
        clearProjectTableColumnInlineWidths(table);
        applySavedProjectColumnWidths(table, departmentId);
        injectProjectListColumnResizeHandles(table);
        refreshProjectListHeaderColumnUi(table);
    }

    function getProjectColumnLabelByKey(key) {
        var k = String(key || '').trim();
        if (!k) return '';
        var found = COLUMN_DEFINITIONS.find(function(c) { return c.key === k; });
        if (found) return getProjectBaseColumnLabel(found);
        found = (namedDefaultTaskColumnDefinitions || []).find(function(c) { return c.key === k; });
        if (found) return found.label;
        found = (customFieldColumnDefinitions || []).find(function(c) { return c.key === k; });
        if (found) return found.label;
        return k;
    }

    function getHeaderColumnKeyFromTh(th) {
        if (!th || !projectTable || !$.fn.DataTable.isDataTable('#projectTable')) return '';
        try {
            var col = projectTable.column(th);
            var nm = typeof col.name === 'function' ? col.name() : '';
            if (nm) return String(nm);
            var idx = typeof col.index === 'function' ? col.index() : null;
            if (idx == null) return '';
            var settings = projectTable.settings()[0];
            var ac = settings && settings.aoColumns ? settings.aoColumns[idx] : null;
            return (ac && ac.name) ? String(ac.name) : '';
        } catch (e) {
            return '';
        }
    }

    function getVisibleHeaderColumnKeysInOrder(table) {
        var keys = [];
        if (!table) return keys;
        try {
            table.columns(':visible').every(function() {
                var nm = this.name();
                if (nm) keys.push(String(nm));
            });
        } catch (e) { /* ignore */ }
        return keys;
    }

    function getAllHeaderColumnKeysInOrder(table) {
        var keys = [];
        if (!table) return keys;
        try {
            table.columns().every(function() {
                var nm = this.name();
                if (nm) keys.push(String(nm));
            });
        } catch (e) { /* ignore */ }
        return keys;
    }

    function isHeaderColumnVisibleInTable(table, key) {
        if (!table || !key) return false;
        var idx = getDataTableColumnIndexByKey(key, customFieldColumnDefinitions);
        if (idx === null) return false;
        try {
            return !!table.column(idx).visible();
        } catch (e) {
            return false;
        }
    }

    function setProjectListHeaderColumnSelection(keys, anchorKey) {
        var visible = getVisibleHeaderColumnKeysInOrder(projectTable);
        var allowed = {};
        visible.forEach(function(k) { allowed[k] = true; });
        projectListHeaderSelectedKeys = (keys || []).filter(function(k) {
            return !!allowed[k];
        });
        if (anchorKey && allowed[anchorKey]) {
            projectListHeaderAnchorKey = anchorKey;
        } else if (projectListHeaderSelectedKeys.length) {
            projectListHeaderAnchorKey = projectListHeaderSelectedKeys[0];
        } else {
            projectListHeaderAnchorKey = '';
        }
        applyProjectListHeaderSelectionClasses();
    }

    function applyProjectListHeaderSelectionClasses() {
        var selected = {};
        projectListHeaderSelectedKeys.forEach(function(k) { selected[k] = true; });
        var $ths = $('#projectTable_wrapper thead th, #projectTable thead th');
        $ths.removeClass('pl-col-header-selected');
        $ths.each(function() {
            var key = getHeaderColumnKeyFromTh(this);
            if (key && selected[key]) {
                $(this).addClass('pl-col-header-selected');
            }
        });
    }

    function handleProjectListHeaderColumnClick(e) {
        if ($(e.target).closest('.pl-col-resize-handle, .pl-col-unhide-gap').length) return;
        if (projectListHeaderPointer.moved || projectListColumnResizeDrag) return;
        if (!projectTable || !$.fn.DataTable.isDataTable('#projectTable')) return;
        var th = $(e.target).closest('th')[0];
        if (!th) return;
        var key = getHeaderColumnKeyFromTh(th);
        if (!key || !isHeaderColumnVisibleInTable(projectTable, key)) return;
        e.preventDefault();
        e.stopPropagation();
        var visibleKeys = getVisibleHeaderColumnKeysInOrder(projectTable);
        var ctrl = !!(e.ctrlKey || e.metaKey);
        var shift = !!e.shiftKey;
        if (shift && projectListHeaderAnchorKey) {
            var a = visibleKeys.indexOf(projectListHeaderAnchorKey);
            var b = visibleKeys.indexOf(key);
            if (a < 0) a = b;
            if (b < 0) return;
            var from = Math.min(a, b);
            var to = Math.max(a, b);
            setProjectListHeaderColumnSelection(visibleKeys.slice(from, to + 1), projectListHeaderAnchorKey);
            return;
        }
        if (ctrl) {
            var next = projectListHeaderSelectedKeys.slice();
            var idx = next.indexOf(key);
            if (idx >= 0) next.splice(idx, 1);
            else next.push(key);
            setProjectListHeaderColumnSelection(next, key);
            return;
        }
        setProjectListHeaderColumnSelection([key], key);
    }

    function ensureProjectListHeaderContextMenu() {
        var $menu = $('#projectHeaderContextMenu');
        if ($menu.length) return $menu;
        $menu = $('<div id="projectHeaderContextMenu" class="dropdown-menu" style="position:absolute; display:none; z-index:10000;"></div>');
        $menu.append(
            '<button class="dropdown-item" type="button" id="projectHeaderHideSelectedColsBtn">'
            + '<i class="fa fa-eye-slash me-1"></i>'
            + '<span data-i18n="選択した列を一時非表示">選択した列を一時非表示</span>'
            + '</button>'
        );
        $('body').append($menu);
        if (typeof window.applyDataI18n === 'function') {
            window.applyDataI18n($menu[0]);
        }
        $menu.on('click', '#projectHeaderHideSelectedColsBtn', function(ev) {
            ev.preventDefault();
            $menu.hide();
            hideSelectedProjectListHeaderColumns();
        });
        return $menu;
    }

    function hideProjectListHeaderContextMenu() {
        $('#projectHeaderContextMenu').hide();
    }

    function clearProjectListTemporaryHiddenColumns() {
        projectListTempHiddenKeys = {};
    }

    function isProjectListTemporarilyHiddenKey(key) {
        return !!(key && projectListTempHiddenKeys[key]);
    }

    /** Apply session-only header hides on top of 列の表示 prefs (does not touch localStorage). */
    function applyProjectListTemporaryHiddenColumns(table) {
        var t = table || projectTable;
        if (!t || !$.fn.DataTable.isDataTable('#projectTable')) return;
        var customDefs = customFieldColumnDefinitions || [];
        var keys = Object.keys(projectListTempHiddenKeys);
        if (!keys.length) return;
        var changed = false;
        keys.forEach(function(key) {
            if (!projectListTempHiddenKeys[key]) return;
            var idx = getDataTableColumnIndexByKey(key, customDefs);
            if (idx === null) return;
            try {
                if (t.column(idx).visible()) {
                    t.column(idx).visible(false, false);
                    changed = true;
                }
            } catch (e) { /* ignore */ }
        });
        if (changed) {
            try { t.columns.adjust(); } catch (e2) { /* ignore */ }
        }
    }

    function hideSelectedProjectListHeaderColumns() {
        if (!projectTable || !$.fn.DataTable.isDataTable('#projectTable')) return;
        var keys = projectListHeaderSelectedKeys.slice();
        if (!keys.length) return;
        var visibleKeys = getVisibleHeaderColumnKeysInOrder(projectTable);
        var remaining = visibleKeys.filter(function(k) { return keys.indexOf(k) < 0; });
        if (!remaining.length) {
            var msg = (typeof translateText === 'function')
                ? translateText('少なくとも1つの列を表示してください')
                : '少なくとも1つの列を表示してください';
            if (typeof toastr !== 'undefined') toastr.warning(msg);
            else if (typeof showMessage === 'function') showMessage(msg, true);
            return;
        }
        keys.forEach(function(k) { projectListTempHiddenKeys[k] = true; });
        clearProjectListPresetSelection();
        applyProjectListTemporaryHiddenColumns(projectTable);
        setProjectListHeaderColumnSelection([], '');
        reapplyProjectListColumnWidthsAfterLayout(
            projectTable,
            window.app && window.app.selectedDepartment && window.app.selectedDepartment.id
        );
    }

    /** Gaps of temporary (header) hides only — not dropdown 列の表示 hides. */
    function findProjectListHiddenColumnGaps(table) {
        var gaps = [];
        if (!table) return gaps;
        var allKeys = getAllHeaderColumnKeysInOrder(table);
        var i = 0;
        while (i < allKeys.length) {
            if (!isProjectListTemporarilyHiddenKey(allKeys[i])) {
                i++;
                continue;
            }
            var start = i;
            while (i < allKeys.length && isProjectListTemporarilyHiddenKey(allKeys[i])) {
                i++;
            }
            var hiddenKeys = allKeys.slice(start, i);
            var leftVisibleKey = '';
            for (var j = start - 1; j >= 0; j--) {
                if (isHeaderColumnVisibleInTable(table, allKeys[j])) {
                    leftVisibleKey = allKeys[j];
                    break;
                }
            }
            var anchorKey = leftVisibleKey;
            var leading = !leftVisibleKey;
            if (!anchorKey) {
                for (var k = i; k < allKeys.length; k++) {
                    if (isHeaderColumnVisibleInTable(table, allKeys[k])) {
                        anchorKey = allKeys[k];
                        break;
                    }
                }
            }
            if (anchorKey && hiddenKeys.length) {
                gaps.push({
                    anchorKey: anchorKey,
                    hiddenKeys: hiddenKeys,
                    leading: leading
                });
            }
        }
        return gaps;
    }

    function refreshProjectListHeaderUnhidePlusButtons(table) {
        $('#projectTable_wrapper thead th .pl-col-unhide-gap, #projectTable thead th .pl-col-unhide-gap').remove();
        if (!table || !$.fn.DataTable.isDataTable('#projectTable')) return;
        var gaps = findProjectListHiddenColumnGaps(table);
        gaps.forEach(function(g) {
            var idx = getDataTableColumnIndexByKey(g.anchorKey, customFieldColumnDefinitions);
            if (idx === null) return;
            var header = null;
            try { header = table.column(idx).header(); } catch (e) { return; }
            if (!header) return;
            var $th = $(header);
            var labels = g.hiddenKeys.map(function(k) {
                var lab = getProjectColumnLabelByKey(k);
                return (typeof translateText === 'function') ? translateText(lab) : lab;
            });
            var tip = labels.join(', ');
            var unhideLabel = (typeof translateText === 'function')
                ? translateText('一時非表示の列を再表示')
                : '一時非表示の列を再表示';
            var $btn = $(
                '<button type="button" class="pl-col-unhide-gap" title="'
                + escapeHtmlForNote(unhideLabel + ': ' + tip)
                + '" aria-label="' + escapeHtmlForNote(unhideLabel) + '">+</button>'
            );
            $btn.attr('data-hidden-keys', g.hiddenKeys.join(','));
            if (g.leading) {
                $btn.addClass('pl-col-unhide-gap-leading');
                $th.prepend($btn);
            } else {
                $btn.addClass('pl-col-unhide-gap-trailing');
                $th.append($btn);
            }
        });
    }

    function unhideProjectListHeaderColumnGap(hiddenKeysCsv) {
        if (!projectTable || !$.fn.DataTable.isDataTable('#projectTable')) return;
        var keys = String(hiddenKeysCsv || '').split(',').map(function(s) { return s.trim(); }).filter(Boolean);
        if (!keys.length) return;
        var customDefs = customFieldColumnDefinitions || [];
        var prefs = loadColumnVisibilityFromLocalStorage(customDefs);
        keys.forEach(function(k) {
            delete projectListTempHiddenKeys[k];
            // Only re-show if 列の表示 still wants it visible
            if (!normalizeColumnVisibilityBool(prefs[k], true)) return;
            var idx = getDataTableColumnIndexByKey(k, customDefs);
            if (idx === null) return;
            try { projectTable.column(idx).visible(true, false); } catch (e) { /* ignore */ }
        });
        try { projectTable.columns.adjust(); } catch (e2) { /* ignore */ }
        reapplyProjectListColumnWidthsAfterLayout(
            projectTable,
            window.app && window.app.selectedDepartment && window.app.selectedDepartment.id
        );
    }

    function refreshProjectListHeaderColumnUi(table) {
        bindProjectListHeaderColumnSelect();
        var t = table || projectTable;
        if (!t || !$.fn.DataTable.isDataTable('#projectTable')) return;
        // Drop selection for columns that are no longer visible
        setProjectListHeaderColumnSelection(projectListHeaderSelectedKeys.slice(), projectListHeaderAnchorKey);
        refreshProjectListHeaderUnhidePlusButtons(t);
    }

    function bindProjectListHeaderColumnSelect() {
        if (window.__projectListHeaderColSelectBound) return;
        window.__projectListHeaderColSelectBound = true;
        ensureProjectListHeaderContextMenu();

        $(document).on('mousedown.plHeaderColSelect', '#projectTable_wrapper thead th, #projectTable thead th', function(e) {
            if ($(e.target).closest('.pl-col-resize-handle, .pl-col-unhide-gap').length) return;
            if (e.button !== 0) return;
            projectListHeaderPointer = {
                active: true,
                moved: false,
                startX: e.pageX,
                startY: e.pageY
            };
        });
        $(document).on('mousemove.plHeaderColSelect', function(e) {
            if (!projectListHeaderPointer.active) return;
            if (Math.abs(e.pageX - projectListHeaderPointer.startX) > 4
                || Math.abs(e.pageY - projectListHeaderPointer.startY) > 4) {
                projectListHeaderPointer.moved = true;
            }
        });
        $(document).on('mouseup.plHeaderColSelect', function() {
            // defer clear so click handler can read moved flag
            setTimeout(function() {
                projectListHeaderPointer.active = false;
                projectListHeaderPointer.moved = false;
            }, 0);
        });
        $(document).on('click.plHeaderColSelect', '#projectTable_wrapper thead th, #projectTable thead th', function(e) {
            handleProjectListHeaderColumnClick(e);
        });
        $(document).on('contextmenu.plHeaderColSelect', '#projectTable_wrapper thead th, #projectTable thead th', function(e) {
            if ($(e.target).closest('.pl-col-resize-handle, .pl-col-unhide-gap').length) return;
            if (!projectTable || !$.fn.DataTable.isDataTable('#projectTable')) return;
            var th = e.currentTarget;
            var key = getHeaderColumnKeyFromTh(th);
            if (!key || !isHeaderColumnVisibleInTable(projectTable, key)) return;
            e.preventDefault();
            e.stopPropagation();
            if (projectListHeaderSelectedKeys.indexOf(key) < 0) {
                setProjectListHeaderColumnSelection([key], key);
            }
            var $menu = ensureProjectListHeaderContextMenu();
            if (typeof window.applyDataI18n === 'function') {
                window.applyDataI18n($menu[0]);
            }
            $menu.css({ display: 'block', left: e.pageX + 'px', top: e.pageY + 'px' });
        });
        $(document).on('click.plHeaderColSelectHide', function(e) {
            if ($(e.target).closest('#projectHeaderContextMenu').length) return;
            hideProjectListHeaderContextMenu();
        });
        $(document).on('click.plHeaderColUnhide', '.pl-col-unhide-gap', function(e) {
            e.preventDefault();
            e.stopPropagation();
            hideProjectListHeaderContextMenu();
            unhideProjectListHeaderColumnGap($(this).attr('data-hidden-keys'));
        });
    }

    function getShowAllProjectColumnVisibility(customColDefs) {
        const visibility = {};
        COLUMN_DEFINITIONS.forEach(col => {
            if (isProjectColumnUnavailable(col.key)) return;
            if (isProjectDirectorColumn(col.key) && !canViewProjectDirectorColumns()) return;
            visibility[col.key] = true;
        });
        (namedDefaultTaskColumnDefinitions || []).forEach(function(col) {
            visibility[col.key] = true;
        });
        (customColDefs || []).forEach(col => {
            visibility[col.key] = true;
        });
        if (isCailyBranchUser() && !canViewEndDateColumn()) {
            visibility.end_date = false;
            visibility.guis_nouki = false;
        }
        return visibility;
    }

    function showAllProjectColumns(table, customColDefs, departmentId) {
        var visibility = getShowAllProjectColumnVisibility(customColDefs);
        saveColumnVisibilityToLocalStorage(visibility, customColDefs);
        if (table && $.fn.DataTable.isDataTable('#projectTable')) {
            applyColumnVisibility(table, visibility, customColDefs);
            reapplyProjectListColumnWidthsAfterLayout(table, departmentId);
        }
        if (window.app) {
            window.app.availableColumns = buildAvailableColumnsList(customColDefs, departmentId, visibility);
            scheduleColumnVisibilityMenuI18n();
        }
    }

    function resetProjectColumnVisibilityToDefault(table, customColDefs, departmentId) {
        var visibility = getDefaultColumnVisibility(customColDefs);
        saveColumnVisibilityToLocalStorage(visibility, customColDefs);
        if (table && $.fn.DataTable.isDataTable('#projectTable')) {
            applyColumnVisibility(table, visibility, customColDefs);
            reapplyProjectListColumnWidthsAfterLayout(table, departmentId);
        }
        if (window.app) {
            window.app.availableColumns = buildAvailableColumnsList(customColDefs, departmentId, visibility);
            scheduleColumnVisibilityMenuI18n();
        }
    }

    function measureProjectListNaturalColumnWidth(table, colIndex) {
        if (!table || colIndex == null || colIndex < 0) return null;
        try {
            var col = table.column(colIndex);
            var header = col.header();
            var maxWidth = 0;
            if (header) {
                // Header label unwrapped: a squeezed auto-layout table wraps Japanese labels
                // to one character per line, which would make the column ~1 char wide.
                maxWidth = Math.max(maxWidth, header.getBoundingClientRect().width,
                    measureProjectListHeaderNaturalWidth(header));
            }
            col.nodes().each(function() {
                var w = this.getBoundingClientRect().width;
                if (w > maxWidth) maxWidth = w;
            });
            return maxWidth > 0 ? Math.round(maxWidth) : null;
        } catch (e) {
            return null;
        }
    }

    function resetProjectColumnWidthsToDefault(table, departmentId) {
        try {
            localStorage.removeItem(getProjectColumnWidthStorageKey(departmentId));
        } catch (e) { /* ignore */ }
        if (!table || !$.fn.DataTable.isDataTable('#projectTable')) return;

        var deptWidths = loadProjectColumnWidths(departmentId);
        if (Object.keys(deptWidths).length) {
            clearProjectTableColumnInlineWidths(table);
            forceProjectListFixedTableLayout();
            applySavedProjectColumnWidths(table, departmentId);
            injectProjectListColumnResizeHandles(table);
            return;
        }

        clearProjectTableColumnInlineWidths(table);

        // Measure each column's natural width directly from the DOM (header +
        // current rows) instead of relying on DataTables' own columns.adjust(),
        // which — with autoWidth disabled — only samples the first visible row,
        // and which for a serverSide table also triggers an async AJAX reload
        // via draw(), so any styling applied right after it returns runs on the
        // stale DOM and only "settles" once that reload finishes (i.e. looks
        // like it only works after a page reload). Measuring/applying widths
        // ourselves is synchronous and matches what manual resize already does.
        var bodyTable = document.getElementById('projectTable');
        var $wrapper = getProjectListTableWrapper();
        var headTables = $wrapper.find('.dt-scroll-head table, .dataTables_scrollHead table');
        if (bodyTable) bodyTable.style.tableLayout = 'auto';
        headTables.each(function() { this.style.tableLayout = 'auto'; });
        // Cell text is allowed to wrap (CSS in project/index.php); measure it unwrapped.
        if (bodyTable) bodyTable.classList.add('pl-measuring-natural');
        if (bodyTable) { void bodyTable.offsetWidth; } // force reflow before measuring

        var naturalWidths = {};
        table.columns(':visible').every(function() {
            var idx = this.index();
            var w = measureProjectListNaturalColumnWidth(table, idx);
            if (w) naturalWidths[idx] = w;
        });

        if (bodyTable) bodyTable.classList.remove('pl-measuring-natural');
        forceProjectListFixedTableLayout();
        Object.keys(naturalWidths).forEach(function(idx) {
            setProjectTableColumnWidthPx(table, parseInt(idx, 10), naturalWidths[idx], { skipTableWidthSync: true });
        });
        ensureProjectListVisibleColumnWidths(table);
        syncProjectListScrollTableWidth(table);
        injectProjectListColumnResizeHandles(table);
    }

    function resetProjectColumnOrderToDefault(table, customColDefs, departmentId) {
        if (!table || !$.fn.DataTable.isDataTable('#projectTable')) return;
        try {
            localStorage.removeItem(getProjectColumnOrderStorageKey(departmentId));
        } catch (e) { /* ignore */ }
        var defaultKeys = mergeColumnKeyOrder(
            loadProjectColumnOrder(departmentId),
            getDefaultProjectColumnKeys(customColDefs)
        );
        var newOrder = [];
        defaultKeys.forEach(function(key) {
            try {
                var idx = table.column(key + ':name').index();
                if (typeof idx === 'number' && idx >= 0) newOrder.push(idx);
            } catch (e) { /* skip */ }
        });
        var cnt = table.columns().count();
        for (var i = 0; i < cnt; i++) {
            if (newOrder.indexOf(i) === -1) newOrder.push(i);
        }
        if (newOrder.length === cnt && table.colReorder) {
            try {
                table.colReorder.order(newOrder);
            } catch (e) { /* ignore */ }
        }
        if (window.app) {
            var vis = loadColumnVisibilityFromLocalStorage(customColDefs);
            window.app.availableColumns = buildAvailableColumnsList(customColDefs, departmentId, vis);
            scheduleColumnVisibilityMenuI18n();
        }
        reapplyProjectListColumnWidthsAfterLayout(table, departmentId);
    }

    function getCurrentProjectColumnOrderKeys(table) {
        if (!table) return [];
        var keys = [];
        var cnt = table.columns().count();
        for (var ci = 0; ci < cnt; ci++) {
            try {
                var colApi = table.column(ci);
                var nm = typeof colApi.name === 'function' ? colApi.name() : '';
                if (!nm && table.settings && table.settings()[0] && table.settings()[0].aoColumns) {
                    nm = table.settings()[0].aoColumns[ci] && table.settings()[0].aoColumns[ci].name;
                }
                if (nm) keys.push(nm);
            } catch (errCol) { /* skip */ }
        }
        return keys;
    }

    function getProjectColumnNameFromTable(table, colIndex) {
        if (!table || colIndex == null || colIndex < 0) return '';
        try {
            var colApi = table.column(colIndex);
            var nm = typeof colApi.name === 'function' ? colApi.name() : '';
            if (!nm && table.settings && table.settings()[0] && table.settings()[0].aoColumns) {
                nm = table.settings()[0].aoColumns[colIndex] && table.settings()[0].aoColumns[colIndex].name;
            }
            return nm || '';
        } catch (e) {
            return '';
        }
    }

    function getCurrentProjectColumnWidths(table, departmentId) {
        var widths = Object.assign({}, loadProjectColumnWidths(departmentId));
        if (!table || !$.fn.DataTable.isDataTable('#projectTable')) {
            return widths;
        }
        var cnt = table.columns().count();
        for (var i = 0; i < cnt; i++) {
            var name = getProjectColumnNameFromTable(table, i);
            if (!name) continue;
            try {
                if (!table.column(i).visible()) {
                    continue;
                }
            } catch (e) { /* ignore */ }
            var w = getProjectListColumnWidthFromState(table, i);
            if (w >= PROJECT_LIST_COL_MIN_WIDTH) {
                widths[name] = Math.min(PROJECT_LIST_COL_MAX_WIDTH, Math.round(w));
            }
        }
        return widths;
    }

    function buildProjectColumnConfigExport(departmentId) {
        var defs = customFieldColumnDefinitions || [];
        var visibility = loadColumnVisibilityFromLocalStorage(defs);
        var order = (projectTable && $.fn.DataTable.isDataTable('#projectTable'))
            ? getCurrentProjectColumnOrderKeys(projectTable)
            : (loadProjectColumnOrder(departmentId) || getDefaultProjectColumnKeys(defs));
        return {
            version: 1,
            type: 'project-list-column-config',
            exportedAt: new Date().toISOString(),
            visibility: visibility,
            order: order,
            widths: getCurrentProjectColumnWidths(projectTable, departmentId),
            filters: collectProjectListFiltersFromUi()
        };
    }

    function sanitizeProjectColumnConfigFilenamePart(value) {
        var s = String(value || '').trim();
        if (!s) return '';
        return s
            .replace(/[\\/:*?"<>|]/g, '_')
            .replace(/\s+/g, '_')
            .replace(/_+/g, '_')
            .replace(/^_|_$/g, '');
    }

    function getProjectColumnConfigExportFilename(departmentId) {
        var dep = '';
        if (window.app && window.app.selectedDepartment) {
            dep = sanitizeProjectColumnConfigFilenamePart(window.app.selectedDepartment.name);
        }
        if (!dep) {
            dep = departmentId != null ? String(departmentId) : '0';
        }
        var d = new Date();
        var pad = function(n) { return n < 10 ? '0' + n : String(n); };
        var time = d.getFullYear() + pad(d.getMonth() + 1) + pad(d.getDate()) + '_'
            + pad(d.getHours()) + pad(d.getMinutes()) + pad(d.getSeconds());
        return dep + '_config_' + time + '.json';
    }

    function exportProjectColumnConfigFile(departmentId) {
        var config = buildProjectColumnConfigExport(departmentId);
        var blob = new Blob([JSON.stringify(config, null, 2)], { type: 'application/json' });
        var url = URL.createObjectURL(blob);
        var a = document.createElement('a');
        a.href = url;
        a.download = getProjectColumnConfigExportFilename(departmentId);
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(url);
    }

    function normalizeProjectColumnConfigImport(data, customColDefs) {
        if (!data || typeof data !== 'object' || Array.isArray(data)) return null;
        if (data.type && data.type !== 'project-list-column-config') return null;
        var allowedKeys = getDefaultProjectColumnKeys(customColDefs);
        var keySet = Object.create(null);
        allowedKeys.forEach(function(k) { keySet[k] = true; });
        var out = { visibility: {}, order: [], widths: {} };

        if (data.visibility && typeof data.visibility === 'object' && !Array.isArray(data.visibility)) {
            Object.keys(data.visibility).forEach(function(k) {
                if (!keySet[k]) return;
                out.visibility[k] = !!data.visibility[k];
            });
        }
        if (Array.isArray(data.order)) {
            out.order = data.order.filter(function(k) { return k && keySet[k]; });
        }
        if (data.widths && typeof data.widths === 'object' && !Array.isArray(data.widths)) {
            Object.keys(data.widths).forEach(function(k) {
                if (!keySet[k]) return;
                var w = parseInt(data.widths[k], 10);
                if (!isNaN(w) && w >= PROJECT_LIST_COL_MIN_WIDTH) {
                    out.widths[k] = Math.min(PROJECT_LIST_COL_MAX_WIDTH, w);
                }
            });
        }
        if (!Object.keys(out.visibility).length && !out.order.length && !Object.keys(out.widths).length) {
            out._emptyColumns = true;
        }
        out.filters = normalizeProjectListFiltersImport(data.filters);
        if (out._emptyColumns && !out.filters) {
            return null;
        }
        delete out._emptyColumns;
        return out;
    }

    function formatLocalYmd(d) {
        if (!(d instanceof Date) || isNaN(d.getTime())) return '';
        var m = String(d.getMonth() + 1).padStart(2, '0');
        var day = String(d.getDate()).padStart(2, '0');
        return d.getFullYear() + '-' + m + '-' + day;
    }

    function getTodayYmdLocal() {
        return formatLocalYmd(new Date());
    }

    /** Monday–Sunday week / calendar month presets (aligned with backend date_type). */
    function getDateRangePresetRange(preset) {
        var key = String(preset || '').trim();
        var now = new Date();
        now.setHours(0, 0, 0, 0);
        var dow = now.getDay(); // 0=Sun … 6=Sat
        var offsetToMon = dow === 0 ? -6 : (1 - dow);
        var thisMon = new Date(now);
        thisMon.setDate(now.getDate() + offsetToMon);
        var thisSun = new Date(thisMon);
        thisSun.setDate(thisMon.getDate() + 6);
        if (key === 'today') {
            var today = formatLocalYmd(now);
            return { from: today, to: today };
        }
        if (key === 'this_week') {
            return { from: formatLocalYmd(thisMon), to: formatLocalYmd(thisSun) };
        }
        if (key === 'last_week') {
            var lastMon = new Date(thisMon);
            lastMon.setDate(thisMon.getDate() - 7);
            var lastSun = new Date(lastMon);
            lastSun.setDate(lastMon.getDate() + 6);
            return { from: formatLocalYmd(lastMon), to: formatLocalYmd(lastSun) };
        }
        if (key === 'next_week') {
            var nextMon = new Date(thisMon);
            nextMon.setDate(thisMon.getDate() + 7);
            var nextSun = new Date(nextMon);
            nextSun.setDate(nextMon.getDate() + 6);
            return { from: formatLocalYmd(nextMon), to: formatLocalYmd(nextSun) };
        }
        if (key === 'this_month') {
            var first = new Date(now.getFullYear(), now.getMonth(), 1);
            var last = new Date(now.getFullYear(), now.getMonth() + 1, 0);
            return { from: formatLocalYmd(first), to: formatLocalYmd(last) };
        }
        if (key === 'last_month') {
            var lastFirst = new Date(now.getFullYear(), now.getMonth() - 1, 1);
            var lastLast = new Date(now.getFullYear(), now.getMonth(), 0);
            return { from: formatLocalYmd(lastFirst), to: formatLocalYmd(lastLast) };
        }
        return null;
    }

    function setDateRangeFilterModalDates(from, to) {
        var fromYmd = normalizeFilterYmd(from) || '';
        var toYmd = normalizeFilterYmd(to) || '';
        return ensureDateRangeFilterFlatpickr().then(function() {
            var setFp = function(sel, val) {
                var $el = $(sel);
                var fp = $el.data('flatpickr') || ($el[0] && $el[0]._flatpickr);
                if (fp && typeof fp.setDate === 'function') {
                    if (val) fp.setDate(val, true);
                    else if (typeof fp.clear === 'function') fp.clear();
                    else $el.val('');
                } else {
                    $el.val(val || '');
                }
            };
            setFp('#dateRangeFilterFrom', fromYmd);
            setFp('#dateRangeFilterTo', toYmd);
        });
    }

    function normalizeFilterYmd(value) {
        var s = String(value == null ? '' : value).trim().replace(/\//g, '-');
        if (!s) return '';
        var m = s.match(/^(\d{4})-(\d{1,2})-(\d{1,2})$/);
        if (!m) return '';
        var y = parseInt(m[1], 10);
        var mo = parseInt(m[2], 10);
        var d = parseInt(m[3], 10);
        if (!y || mo < 1 || mo > 12 || d < 1 || d > 31) return '';
        return y + '-' + String(mo).padStart(2, '0') + '-' + String(d).padStart(2, '0');
    }

    function migrateLegacyFilterTodayToDateRange(todayVal) {
        var val = String(todayVal || '').trim();
        if (!val) return null;
        var today = getTodayYmdLocal();
        var map = {
            start_today: 'start_date',
            caily_today: 'caily_nouki',
            guis_today: 'guis_nouki',
            end_today: 'end_date'
        };
        if (map[val]) {
            return { field: map[val], from: today, to: today };
        }
        if (val.indexOf('cf:') === 0) {
            return { field: val, from: today, to: today };
        }
        return null;
    }

    var projectListCustomDateFilterFields = [];

    function getBuiltinDateFilterFields() {
        var canViewEnd = typeof canViewEndDateColumn === 'function' ? canViewEndDateColumn() : true;
        var canViewDirector = typeof canViewProjectDirectorColumns === 'function'
            ? canViewProjectDirectorColumns()
            : true;
        var list = [
            { value: 'start_date', label: '開始日' },
            { value: 'end_date', label: '期限日' },
            { value: 'caily_nouki', label: 'CAILY納期', hiddenOnEnergyTab: true },
            { value: 'guis_nouki', label: 'GUIS納期', needsEndDatePerm: true, hiddenOnEnergyTab: true },
            { value: 'estimate_date', label: '見積日', directorOnly: true },
            { value: 'invoice_date', label: '請求日', directorOnly: true }
        ];
        var isEnergyTab = isEnergyDepartmentSelectedForStatus();
        if (isEnergyTab) {
            list = list.concat(ENERGY_TASK_DUE_DATE_FILTER_FIELDS);
        }
        return list.filter(function(f) {
            if (f.hiddenOnEnergyTab && isEnergyTab) return false;
            if (f.needsEndDatePerm && !canViewEnd) return false;
            if (f.directorOnly && !canViewDirector) return false;
            return true;
        });
    }

    /**
     * 省エネ tab: 日付検索 by the 期限 of the department's default tasks
     * (server whitelist: Project::ENERGY_TASK_DUE_DATE_FILTER_TITLES).
     */
    var ENERGY_TASK_DUE_DATE_FILTER_FIELDS = ['計算確認', '申請代行', '計算書作成'].map(function(title) {
        return { value: 'task_due:' + title, label: '「' + title + '」の期限' };
    });
    function isEnergyTaskDueDateFilterField(field) {
        return String(field || '').indexOf('task_due:') === 0;
    }
    /** CAILY納期 / GUIS納期 are not offered on the 省エネ tab. */
    var ENERGY_TAB_HIDDEN_DATE_FILTER_FIELDS = { caily_nouki: true, guis_nouki: true };
    /**
     * Whether a saved 日付検索 field applies on the current tab: task 期限 fields only on 省エネ,
     * CAILY納期 / GUIS納期 everywhere else. Otherwise the value is kept but not applied.
     */
    function isDateFilterFieldAvailableOnTab(field) {
        var isEnergyTab = isEnergyDepartmentSelectedForStatus();
        if (isEnergyTaskDueDateFilterField(field)) return isEnergyTab;
        if (ENERGY_TAB_HIDDEN_DATE_FILTER_FIELDS[String(field || '')]) return !isEnergyTab;
        return true;
    }

    /** Convert legacy YYYY-MM month filter into inclusive date range. */
    function monthValueToDateRange(ym) {
        var s = String(ym || '').trim();
        var m = s.match(/^(\d{4})-(\d{1,2})$/);
        if (!m) return null;
        var y = parseInt(m[1], 10);
        var mo = parseInt(m[2], 10);
        if (!y || mo < 1 || mo > 12) return null;
        var lastDay = new Date(y, mo, 0).getDate();
        var mm = String(mo).padStart(2, '0');
        return {
            from: y + '-' + mm + '-01',
            to: y + '-' + mm + '-' + String(lastDay).padStart(2, '0')
        };
    }

    function migrateLegacyMonthFiltersToDateRange(raw) {
        if (!raw || typeof raw !== 'object') return null;
        if (raw.filterDateField && String(raw.filterDateField).trim()
            && (raw.filterDateFrom || raw.filterDateTo)) {
            return null;
        }
        var pairs = [
            { key: 'filterStartMonth', field: 'start_date' },
            { key: 'filterEndMonth', field: 'end_date' },
            { key: 'filterEstimateMonth', field: 'estimate_date' },
            { key: 'filterInvoiceMonth', field: 'invoice_date' }
        ];
        for (var i = 0; i < pairs.length; i++) {
            var p = pairs[i];
            var range = monthValueToDateRange(raw[p.key]);
            if (range) {
                return { field: p.field, from: range.from, to: range.to };
            }
        }
        return null;
    }

    function getDateFilterFieldOptions() {
        return getBuiltinDateFilterFields().concat(projectListCustomDateFilterFields || []);
    }

    function getDateFilterFieldLabel(fieldValue) {
        var val = String(fieldValue || '').trim();
        if (!val) return '';
        var found = getDateFilterFieldOptions().find(function(f) { return f.value === val; });
        if (found) {
            return (typeof translateText === 'function') ? translateText(found.label) : found.label;
        }
        if (val.indexOf('cf:') === 0) {
            try { return decodeURIComponent(val.substring(3)); } catch (e) { return val.substring(3); }
        }
        if (isEnergyTaskDueDateFilterField(val)) {
            return translateText('「' + val.substring('task_due:'.length) + '」の期限');
        }
        return val;
    }

    function getDateRangeFilterFromUi() {
        return {
            field: String($('#filterDateField').val() || '').trim(),
            from: normalizeFilterYmd($('#filterDateFrom').val()),
            to: normalizeFilterYmd($('#filterDateTo').val())
        };
    }

    function setDateRangeFilterToUi(field, from, to) {
        $('#filterDateField').val(field || '');
        $('#filterDateFrom').val(normalizeFilterYmd(from) || '');
        $('#filterDateTo').val(normalizeFilterYmd(to) || '');
        updateDateRangeFilterButtonLabel();
    }

    function clearDateRangeFilterUi() {
        setDateRangeFilterToUi('', '', '');
    }

    function updateDateRangeFilterButtonLabel() {
        var $btn = $('#filterDateRangeBtn');
        var $label = $('#filterDateRangeBtnLabel');
        if (!$btn.length || !$label.length) return;
        var cur = getDateRangeFilterFromUi();
        var t = function(s) {
            return (typeof translateText === 'function') ? translateText(s) : s;
        };
        if (!cur.field || (!cur.from && !cur.to) || !isDateFilterFieldAvailableOnTab(cur.field)) {
            $label.text(t('日付を選択'));
            $btn.removeClass('btn-primary').addClass('btn-outline-secondary');
            return;
        }
        var fieldLabel = getDateFilterFieldLabel(cur.field) || cur.field;
        var from = cur.from || '…';
        var to = cur.to || '…';
        var rangeText = (from === to) ? from : (from + ' ～ ' + to);
        $label.text(fieldLabel + ': ' + rangeText);
        $btn.removeClass('btn-outline-secondary').addClass('btn-primary');
    }

    function populateDateRangeFilterFieldSelect() {
        var $sel = $('#dateRangeFilterField');
        if (!$sel.length) return;
        var current = $sel.val() || $('#filterDateField').val() || '';
        var t = function(s) {
            return (typeof translateText === 'function') ? translateText(s) : s;
        };
        $sel.empty();
        $sel.append($('<option>').val('').text(t('選択してください')));
        getDateFilterFieldOptions().forEach(function(f) {
            $sel.append($('<option>').val(f.value).text(t(f.label)));
        });
        if (current) $sel.val(current);
    }

    function initDateRangeFilterFlatpickrInstances() {
        if (typeof $().flatpickr !== 'function') return;
        var locale = (typeof getProjectFlatpickrLocale === 'function')
            ? getProjectFlatpickrLocale()
            : 'default';
        ['#dateRangeFilterFrom', '#dateRangeFilterTo'].forEach(function(sel) {
            var $el = $(sel);
            if (!$el.length) return;
            if ($el.data('flatpickr') || ($el[0] && $el[0]._flatpickr)) return;
            $el.flatpickr({
                enableTime: false,
                dateFormat: 'Y-m-d',
                allowInput: true,
                locale: locale
            });
        });
    }

    function ensureDateRangeFilterFlatpickr() {
        if (typeof $().flatpickr === 'function') {
            initDateRangeFilterFlatpickrInstances();
            return Promise.resolve();
        }
        if (typeof window.ensureFlatpickr !== 'function') {
            return Promise.resolve();
        }
        return window.ensureFlatpickr().then(function() {
            initDateRangeFilterFlatpickrInstances();
        }).catch(function(err) {
            console.error('Failed to load Flatpickr for date range filter:', err);
        });
    }

    function applyDateRangeFilterModalI18n() {
        var modalEl = document.getElementById('dateRangeFilterModal');
        if (modalEl && typeof window.applyDataI18n === 'function') {
            window.applyDataI18n(modalEl);
        }
        var $btn = $('#filterDateRangeBtn');
        if ($btn.length && typeof translateText === 'function') {
            $btn.attr('title', translateText('日付検索'));
        }
        var $filterLabel = $('#projectFilterForm label[data-i18n="日付検索"]');
        if ($filterLabel.length && typeof translateText === 'function') {
            $filterLabel.text(translateText('日付検索'));
        }
        updateDateRangeFilterButtonLabel();
    }

    function openDateRangeFilterModalSync() {
        applyDateRangeFilterModalI18n();
        populateDateRangeFilterFieldSelect();
        var cur = getDateRangeFilterFromUi();
        $('#dateRangeFilterField').val(cur.field || '');
        var applyValues = function() {
            var setFp = function(sel, val) {
                var $el = $(sel);
                var fp = $el.data('flatpickr') || ($el[0] && $el[0]._flatpickr);
                if (fp && typeof fp.setDate === 'function') {
                    if (val) fp.setDate(val, false);
                    else fp.clear();
                } else {
                    $el.val(val || '');
                }
            };
            setFp('#dateRangeFilterFrom', cur.from);
            setFp('#dateRangeFilterTo', cur.to);
        };
        ensureDateRangeFilterFlatpickr().then(applyValues);
    }

    function applyDateRangeFilterFromModal() {
        var field = String($('#dateRangeFilterField').val() || '').trim();
        var from = normalizeFilterYmd($('#dateRangeFilterFrom').val());
        var to = normalizeFilterYmd($('#dateRangeFilterTo').val());
        if (!field || (!from && !to)) {
            if (typeof toastr !== 'undefined') {
                toastr.warning(
                    (typeof translateText === 'function')
                        ? translateText('日付項目と期間を指定してください')
                        : '日付項目と期間を指定してください'
                );
            }
            return false;
        }
        if (from && to && from > to) {
            var tmp = from; from = to; to = tmp;
        }
        setDateRangeFilterToUi(field, from || to, to || from);
        return true;
    }

    function normalizeProjectListFiltersImport(raw) {
        if (!raw || typeof raw !== 'object' || Array.isArray(raw)) return null;
        var out = {};
        var stringFields = [
            'filterDeliveryStatus', 'filterYoteiMonth',
            'filterPriority', 'filterProgress', 'filterTimeLeft',
            'filterDateField', 'filterDateFrom', 'filterDateTo',
            'filterProjectOrderType', 'filterTantou', 'filterProjectId'
        ];
        stringFields.forEach(function(key) {
            if (raw[key] !== undefined && raw[key] !== null) {
                out[key] = String(raw[key]);
            }
        });
        // Migrate legacy 本日フィルター / 月フィルター into date-range fields
        if ((!out.filterDateField || !String(out.filterDateField).trim()) && raw.filterToday) {
            var migratedToday = migrateLegacyFilterTodayToDateRange(raw.filterToday);
            if (migratedToday) {
                out.filterDateField = migratedToday.field;
                out.filterDateFrom = migratedToday.from;
                out.filterDateTo = migratedToday.to;
            }
        }
        if ((!out.filterDateField || !String(out.filterDateField).trim())
            || (!out.filterDateFrom && !out.filterDateTo)) {
            var migratedMonth = migrateLegacyMonthFiltersToDateRange(raw);
            if (migratedMonth) {
                out.filterDateField = migratedMonth.field;
                out.filterDateFrom = migratedMonth.from;
                out.filterDateTo = migratedMonth.to;
            }
        }
        if (raw.filterBusinessDocumentStatus !== undefined) {
            out.filterBusinessDocumentStatus = normalizeBusinessDocumentStatusFilterValue(
                String(raw.filterBusinessDocumentStatus || '')
            );
        }
        if (raw.filterTeam !== undefined) {
            out.filterTeam = parseFilterTeamValue(raw.filterTeam);
        }
        if (raw.filterCompany !== undefined) {
            out.filterCompany = parseFilterCompanyValue(raw.filterCompany);
        }
        if (raw.filterAssignee !== undefined) {
            out.filterAssignee = parseFilterAssigneeValue(raw.filterAssignee);
        }
        if (raw.filterKeyword !== undefined) {
            out.filterKeyword = normalizeFilterKeyword(raw.filterKeyword);
        }
        if (raw.filterNoDates !== undefined) {
            out.filterNoDates = raw.filterNoDates == 1 ? 1 : 0;
        }
        if (raw.showInactive !== undefined) {
            out.showInactive = raw.showInactive == 1 ? 1 : 0;
        }
        if (raw.keepFiltersWithKeyword !== undefined) {
            out.keepFiltersWithKeyword = raw.keepFiltersWithKeyword == 1 ? 1 : 0;
        }
        if (raw.sortByStatus !== undefined) {
            out.sortByStatus = raw.sortByStatus == 0 ? 0 : 1;
        }
        if (raw.listSortColumn !== undefined) {
            out.listSortColumn = normalizeProjectListSortColumn(raw.listSortColumn);
        }
        if (raw.listSortDir !== undefined) {
            out.listSortDir = normalizeProjectListSortDir(raw.listSortDir);
        }
        if (raw.myProjects !== undefined) {
            out.myProjects = raw.myProjects == 1 ? 1 : 0;
        }
        if (raw.favorites_only !== undefined) {
            out.favorites_only = raw.favorites_only == 1 ? 1 : 0;
        }
        if (raw.statusKeys !== undefined || raw.statusKey !== undefined) {
            out.statusKeys = normalizeProjectStatusKeys(raw.statusKeys || raw.statusKey || '');
        }
        return Object.keys(out).length ? out : null;
    }

    function applyProjectListFiltersImport(filters) {
        if (!filters || typeof filters !== 'object') return false;

        var existing = {};
        try {
            existing = JSON.parse(localStorage.getItem(FILTER_STORAGE_KEY) || '{}');
        } catch (e) {
            existing = {};
        }

        var merged = Object.assign({}, existing, filters);
        if (app && app.selectedDepartment && app.selectedDepartment.id) {
            merged.department_id = app.selectedDepartment.id;
        }
        merged.statusKeys = normalizeProjectStatusKeys(merged.statusKeys || merged.statusKey || '');
        delete merged.statusKey;

        try {
            localStorage.setItem(FILTER_STORAGE_KEY, JSON.stringify(merged));
        } catch (e) {
            return false;
        }

        loadFiltersFromLocalStorage();

        if (app) {
            app.selectedStatusKeys = merged.statusKeys.slice();
            if (merged.myProjects !== undefined) {
                app.filterMyProjects = merged.myProjects == 1;
            }
            app.showClearAllFavoritesBtn = merged.favorites_only == 1;
        }

        if (app && Array.isArray(app.teams)) {
            refreshFilterTeamSelect(app.teams);
        }

        updateUrlFromFilters(merged);
        renderActiveFilters();
        return true;
    }

    function applyProjectColumnOrderFromKeys(table, customColDefs, departmentId, orderKeys) {
        if (!table || !orderKeys || !orderKeys.length) return;
        var merged = mergeColumnKeyOrder(orderKeys, getDefaultProjectColumnKeys(customColDefs));
        saveProjectColumnOrder(departmentId, merged);
        if (!table.colReorder) return;
        var newOrder = [];
        merged.forEach(function(key) {
            try {
                var idx = table.column(key + ':name').index();
                if (typeof idx === 'number' && idx >= 0) newOrder.push(idx);
            } catch (e) { /* skip */ }
        });
        var cnt = table.columns().count();
        for (var i = 0; i < cnt; i++) {
            if (newOrder.indexOf(i) === -1) newOrder.push(i);
        }
        if (newOrder.length === cnt) {
            try {
                table.colReorder.order(newOrder);
            } catch (e) { /* ignore */ }
        }
    }

    function applyProjectColumnConfigImport(config, table, customColDefs, departmentId) {
        if (!config) return false;
        var changed = false;
        var filtersChanged = false;

        if (config.filters && applyProjectListFiltersImport(config.filters)) {
            changed = true;
            filtersChanged = true;
        }

        if (!table || !$.fn.DataTable.isDataTable('#projectTable')) {
            if (filtersChanged && app && typeof app.loadProjects === 'function') {
                app.loadProjects();
            }
            return changed;
        }

        if (Object.keys(config.visibility || {}).length) {
            var visibility = loadColumnVisibilityFromLocalStorage(customColDefs);
            Object.keys(config.visibility).forEach(function(k) {
                visibility[k] = normalizeColumnVisibilityBool(config.visibility[k], visibility[k]);
            });
            saveColumnVisibilityToLocalStorage(visibility, customColDefs);
            var appliedVisibility = applyColumnVisibility(table, visibility, customColDefs);
            saveColumnVisibilityToLocalStorage(appliedVisibility, customColDefs);
            changed = true;
        }

        if (config.order && config.order.length) {
            applyProjectColumnOrderFromKeys(table, customColDefs, departmentId, config.order);
            if (window.app) {
                var vis = loadColumnVisibilityFromLocalStorage(customColDefs);
                window.app.availableColumns = buildAvailableColumnsList(customColDefs, departmentId, vis);
                scheduleColumnVisibilityMenuI18n();
            }
            changed = true;
        }

        if (config.widths && Object.keys(config.widths).length) {
            var widths = loadProjectColumnWidths(departmentId);
            Object.keys(config.widths).forEach(function(k) {
                widths[k] = config.widths[k];
            });
            try {
                localStorage.setItem(getProjectColumnWidthStorageKey(departmentId), JSON.stringify(widths));
            } catch (e) { /* ignore */ }
            changed = true;
        }

        if (filtersChanged) {
            applyProjectListDefaultSort(table);
            reloadProjectTable(true);
        } else if (changed) {
            // Layout-only: avoid .draw() which re-fetches list on serverSide
            table.columns.adjust();
            reapplyProjectListColumnWidthsAfterLayout(table, departmentId);
        }
        return changed;
    }

    function bindProjectListColumnConfigImportInput() {
        if (window.__projectListColumnConfigImportBound) return;
        window.__projectListColumnConfigImportBound = true;
        var fileInput = document.createElement('input');
        fileInput.type = 'file';
        fileInput.id = 'projectListColumnConfigFileInput';
        fileInput.accept = '.json,application/json';
        fileInput.className = 'd-none';
        document.body.appendChild(fileInput);
        fileInput.addEventListener('change', function() {
            var file = fileInput.files && fileInput.files[0];
            fileInput.value = '';
            if (!file) return;
            if (!projectTable || !$.fn.DataTable.isDataTable('#projectTable')) return;
            var depId = window.app && window.app.selectedDepartment && window.app.selectedDepartment.id;
            var defs = customFieldColumnDefinitions || [];
            var reader = new FileReader();
            reader.onload = function() {
                try {
                    var data = JSON.parse(String(reader.result || ''));
                    var config = normalizeProjectColumnConfigImport(data, defs);
                    if (!config) {
                        if (typeof showMessage === 'function') {
                            showProjectListError(translateText('列設定ファイルの形式が正しくありません'));
                        }
                        return;
                    }
                    if (applyProjectColumnConfigImport(config, projectTable, defs, depId)) {
                        if (typeof showMessage === 'function') {
                            showMessage(translateText('列設定を読み込みました'));
                        }
                    }
                } catch (e) {
                    if (typeof showMessage === 'function') {
                        showProjectListError(translateText('列設定ファイルの形式が正しくありません'));
                    }
                }
            };
            reader.onerror = function() {
                if (typeof showMessage === 'function') {
                    showProjectListError(translateText('列設定ファイルの形式が正しくありません'));
                }
            };
            reader.readAsText(file);
        });
    }

    function ensureProjectListColumnToolsRowBeforeTable() {
        var toolsRow = document.getElementById('projectListColumnToolsRow');
        var table = document.getElementById('projectTable');
        if (!toolsRow || !table) return;
        var tableBlock = table.closest('.dt-container, .dataTables_wrapper, #projectTable_wrapper') || table;
        if (toolsRow.nextElementSibling !== tableBlock) {
            tableBlock.parentNode.insertBefore(toolsRow, tableBlock);
        }
    }

    // --- 表示プリセット (per department, shared by its members; server: Department::*ProjectListPreset*) ---
    // A preset = the 列設定をエクスポート snapshot: columns (visibility / order / widths) + filters + sort.
    // lastId: the preset last selected — still the 上書き target after a manual column change deselected it
    var projectListPresetState = { departmentId: null, presets: [], loading: null, applying: false, lastId: '' };
    var PROJECT_LIST_PRESET_SELECTED_KEY = 'projectListPresetSelected';

    function getProjectListPresetSelectedId(departmentId) {
        try {
            var map = JSON.parse(localStorage.getItem(PROJECT_LIST_PRESET_SELECTED_KEY) || '{}') || {};
            return map[String(departmentId)] ? String(map[String(departmentId)]) : '';
        } catch (e) {
            return '';
        }
    }

    function setProjectListPresetSelectedId(departmentId, presetId) {
        try {
            var map = JSON.parse(localStorage.getItem(PROJECT_LIST_PRESET_SELECTED_KEY) || '{}') || {};
            if (presetId) map[String(departmentId)] = String(presetId); else delete map[String(departmentId)];
            localStorage.setItem(PROJECT_LIST_PRESET_SELECTED_KEY, JSON.stringify(map));
        } catch (e) { /* ignore */ }
    }

    /** The user changed column width / visibility / order by hand: the table no longer matches the preset. */
    function clearProjectListPresetSelection() {
        if (projectListPresetState.applying) return;
        var $sel = $('#projectListPresetSelect');
        if (!$sel.length || !$sel.val()) return;
        projectListPresetState.lastId = String($sel.val());
        $sel.val('').trigger('change.select2'); // redraw Select2 only; a plain 'change' would apply the preset
        setProjectListPresetSelectedId(projectListPresetState.departmentId, '');
        refreshProjectListPresetMenu();
    }

    /** Preset that 上書き / 名前変更 / 削除 act on: the selected one, else the one last selected. */
    function getProjectListPresetTarget() {
        return findProjectListPreset($('#projectListPresetSelect').val())
            || findProjectListPreset(projectListPresetState.lastId);
    }

    function findProjectListPreset(presetId) {
        var id = String(presetId || '');
        return projectListPresetState.presets.find(function(p) { return String(p.id) === id; }) || null;
    }

    function renderProjectListPresetSelect() {
        var $sel = $('#projectListPresetSelect');
        if (!$sel.length) return;
        var depId = projectListPresetState.departmentId;
        var selected = getProjectListPresetSelectedId(depId);
        if (selected && !findProjectListPreset(selected)) {
            selected = '';
            setProjectListPresetSelectedId(depId, '');
        }
        if (selected) projectListPresetState.lastId = selected;
        if (projectListPresetState.lastId && !findProjectListPreset(projectListPresetState.lastId)) {
            projectListPresetState.lastId = '';
        }
        // option text = the name only (Select2 searches it); the 公開/非公開 badge comes from data-visibility
        var html = '<option value=""></option>';
        projectListPresetState.presets.forEach(function(p) {
            var by = p.created_by_name ? '（' + p.created_by_name + '）' : '';
            html += '<option value="' + escapeHtmlForNote(String(p.id)) + '"'
                + ' data-visibility="' + (isProjectListPresetPrivate(p) ? 'private' : 'public') + '"'
                + ' title="' + escapeHtmlForNote(getProjectListPresetVisibilityLabel(p) + ' ' + p.name + by) + '">'
                + escapeHtmlForNote(p.name) + '</option>';
        });
        $sel.html(html).val(selected).trigger('change.select2');
        refreshProjectListPresetMenu();
    }

    /** Badge shown before a preset name in the Select2 list and selection. */
    function buildProjectListPresetBadge(isPrivate) {
        return $('<span class="badge me-1"></span>')
            .addClass(isPrivate ? 'bg-secondary' : 'bg-success')
            .append($('<i class="fa me-1" aria-hidden="true"></i>').addClass(isPrivate ? 'fa-lock' : 'fa-users'))
            .append(document.createTextNode(translateText(isPrivate ? '非公開' : '公開')));
    }

    function formatProjectListPresetOption(item) {
        if (!item.id || !item.element) return item.text; // placeholder
        var isPrivate = item.element.getAttribute('data-visibility') === 'private';
        return $('<span class="d-inline-flex align-items-center text-truncate" style="max-width:100%;"></span>')
            .append(buildProjectListPresetBadge(isPrivate))
            .append($('<span class="text-truncate"></span>').text(item.text));
    }

    function initProjectListPresetSelect2() {
        var $sel = $('#projectListPresetSelect');
        if (!$sel.length || !$.fn.select2 || $sel.data('select2')) return;
        $sel.select2({
            placeholder: translateText('プリセットを選択'),
            allowClear: true,
            width: '100%',
            minimumResultsForSearch: 8,
            templateResult: formatProjectListPresetOption,
            templateSelection: formatProjectListPresetOption,
            language: { noResults: function() { return translateText('プリセットがありません'); } }
        });
        // fill the preset area (#projectListPresetMount has a fixed width) next to the icon and the save menu
        $sel.next('.select2-container').css({ flex: '1 1 auto', minWidth: 0 });
        // the page's `.select2-dropdown { width: 300px !important }` would push this right-edge
        // dropdown off screen: match the box width instead
        // (after Select2 has positioned it: it rewrites the inline width on open)
        $sel.on('select2:open', function() {
            setTimeout(function() {
                var s2 = $sel.data('select2');
                var dd = s2 && s2.$dropdown ? s2.$dropdown.find('.select2-dropdown')[0] : null;
                if (dd) dd.style.setProperty('width', $sel.next('.select2-container').outerWidth() + 'px', 'important');
            }, 0);
        });
    }

    /** 'private' (非公開: only its creator sees it) or 'public' (公開: the whole department) */
    function isProjectListPresetPrivate(preset) {
        return !!(preset && preset.visibility === 'private');
    }

    function getProjectListPresetVisibilityLabel(preset) {
        return '[' + translateText(isProjectListPresetPrivate(preset) ? '非公開' : '公開') + ']';
    }

    /** 上書き / 編集 / 削除 only for the selected preset's creator or an administrator */
    function refreshProjectListPresetMenu() {
        var preset = getProjectListPresetTarget();
        var canManage = !!(preset && (preset.can_manage === true || String(preset.can_manage) === '1'));
        $('#projectListPresetMenu [data-pl-preset="overwrite"], #projectListPresetMenu [data-pl-preset="rename"], #projectListPresetMenu [data-pl-preset="delete"]')
            .prop('disabled', !canManage)
            .attr('title', preset && !canManage ? translateText('作成者または管理者のみ変更できます') : null);
        // show which preset these items act on
        $('#projectListPresetMenuTarget').text(preset ? getProjectListPresetVisibilityLabel(preset) + ' ' + preset.name : '').toggleClass('d-none', !preset);
    }

    function loadProjectListPresets(departmentId) {
        var depId = departmentId != null ? String(departmentId) : '';
        projectListPresetState.departmentId = depId;
        if (!depId) {
            projectListPresetState.presets = [];
            renderProjectListPresetSelect();
            return Promise.resolve([]);
        }
        var req = axios.get('/api/index.php?model=department&method=listProjectListPresets&department_id=' + encodeURIComponent(depId))
            .then(function(res) {
                if (projectListPresetState.departmentId !== depId) return projectListPresetState.presets; // switched meanwhile
                var data = res && res.data ? res.data : {};
                projectListPresetState.presets = Array.isArray(data.presets) ? data.presets : [];
                renderProjectListPresetSelect();
                return projectListPresetState.presets;
            })
            .catch(function(err) {
                console.warn('Failed to load project list presets', err);
                if (projectListPresetState.departmentId === depId) {
                    projectListPresetState.presets = [];
                    renderProjectListPresetSelect();
                }
                return [];
            });
        projectListPresetState.loading = req;
        return req;
    }

    function applyProjectListPreset(presetId) {
        var preset = findProjectListPreset(presetId);
        var depId = projectListPresetState.departmentId;
        setProjectListPresetSelectedId(depId, preset ? preset.id : '');
        projectListPresetState.lastId = preset ? String(preset.id) : '';
        refreshProjectListPresetMenu();
        if (!preset) return;
        var defs = customFieldColumnDefinitions || [];
        var config = normalizeProjectColumnConfigImport(preset.config, defs);
        if (!config) {
            showProjectListError(translateText('プリセットの設定を読み込めませんでした'));
            return;
        }
        projectListPresetState.applying = true;
        try {
            applyProjectColumnConfigImport(config, projectTable, defs, depId);
        } finally {
            projectListPresetState.applying = false;
        }
        // no popup: the select itself shows which preset is in use
    }

    function postProjectListPreset(payload) {
        return axios.post('/api/index.php?model=department&method=saveProjectListPreset', payload).then(function(res) {
            var data = res && res.data ? res.data : {};
            if (!data.success) {
                throw new Error(data.message || translateText('保存に失敗しました'));
            }
            return data;
        });
    }

    /** Modal (created once) asking the preset name and 公開/非公開. */
    function ensureProjectListPresetDialog() {
        var $modal = $('#projectListPresetDialog');
        if ($modal.length) return $modal;
        var t = function(s) { return escapeHtmlForNote(translateText(s)); };
        $modal = $(
            '<div class="modal fade" id="projectListPresetDialog" tabindex="-1" aria-labelledby="projectListPresetDialogTitle" aria-hidden="true">' +
                '<div class="modal-dialog modal-dialog-centered">' +
                    '<form class="modal-content" id="projectListPresetDialogForm" novalidate>' +
                        '<div class="modal-header">' +
                            '<h5 class="modal-title" id="projectListPresetDialogTitle"></h5>' +
                            '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>' +
                        '</div>' +
                        '<div class="modal-body">' +
                            '<div class="mb-3">' +
                                '<label class="form-label" for="projectListPresetDialogName">' + t('プリセット名') + '</label>' +
                                '<input type="text" class="form-control" id="projectListPresetDialogName" maxlength="50" autocomplete="off">' +
                                '<div class="invalid-feedback">' + t('プリセット名を入力してください') + '</div>' +
                            '</div>' +
                            '<div>' +
                                '<div class="form-label mb-1">' + t('公開範囲') + '</div>' +
                                '<div class="form-check">' +
                                    '<input class="form-check-input" type="radio" name="projectListPresetDialogVisibility" id="projectListPresetDialogPublic" value="public">' +
                                    '<label class="form-check-label" for="projectListPresetDialogPublic"><i class="fa fa-users me-1 text-muted"></i>' + t('公開') +
                                        '<span class="d-block small text-muted">' + t('部署のメンバー全員が使用できます') + '</span></label>' +
                                '</div>' +
                                '<div class="form-check">' +
                                    '<input class="form-check-input" type="radio" name="projectListPresetDialogVisibility" id="projectListPresetDialogPrivate" value="private">' +
                                    '<label class="form-check-label" for="projectListPresetDialogPrivate"><i class="fa fa-lock me-1 text-muted"></i>' + t('非公開') +
                                        '<span class="d-block small text-muted">' + t('自分だけが使用できます') + '</span></label>' +
                                '</div>' +
                            '</div>' +
                        '</div>' +
                        '<div class="modal-footer">' +
                            '<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">' + t('キャンセル') + '</button>' +
                            '<button type="submit" class="btn btn-primary">' + t('保存') + '</button>' +
                        '</div>' +
                    '</form>' +
                '</div>' +
            '</div>'
        );
        $('body').append($modal);
        return $modal;
    }

    /**
     * Ask name and visibility. Resolves { name, visibility }, or null when cancelled.
     * options: { title, name, visibility }
     */
    function askProjectListPresetSettings(options) {
        options = options || {};
        var $modal = ensureProjectListPresetDialog();
        var modalEl = $modal[0];
        var $name = $modal.find('#projectListPresetDialogName');
        $modal.find('#projectListPresetDialogTitle').text(options.title || translateText('プリセット'));
        $name.val(options.name || '').removeClass('is-invalid');
        // default 非公開: only an explicit 'public' preselects 公開
        $modal.find(options.visibility === 'public' ? '#projectListPresetDialogPublic' : '#projectListPresetDialogPrivate').prop('checked', true);
        return new Promise(function(resolve) {
            var result = null;
            var $form = $modal.find('#projectListPresetDialogForm');
            $form.off('submit.plPreset').on('submit.plPreset', function(e) {
                e.preventDefault();
                var name = String($name.val() || '').replace(/\s+/g, ' ').trim();
                if (!name) {
                    $name.addClass('is-invalid').trigger('focus');
                    return;
                }
                result = {
                    name: name,
                    visibility: $modal.find('input[name="projectListPresetDialogVisibility"]:checked').val() === 'private' ? 'private' : 'public'
                };
                bootstrap.Modal.getOrCreateInstance(modalEl).hide();
            });
            $name.off('input.plPreset').on('input.plPreset', function() { $name.removeClass('is-invalid'); });
            $modal.off('shown.bs.modal.plPreset').one('shown.bs.modal.plPreset', function() { $name.trigger('focus').trigger('select'); });
            $modal.off('hidden.bs.modal.plPreset').one('hidden.bs.modal.plPreset', function() { resolve(result); });
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        });
    }

    function handleProjectListPresetAction(action) {
        var depId = projectListPresetState.departmentId;
        if (!depId) {
            showProjectListError(translateText('部署を選択してください'));
            return;
        }
        var preset = getProjectListPresetTarget();
        var fail = function(err) {
            var msg = (err && err.response && err.response.data && err.response.data.message) || (err && err.message) || translateText('保存に失敗しました');
            showProjectListError(translateText(msg)); // server messages are Japanese keys of the locale files
        };
        if (action === 'save-new') {
            // snapshot now: the table must not change between the click and the dialog's 保存
            var newConfig = buildProjectColumnConfigExport(depId);
            askProjectListPresetSettings({ title: translateText('新しいプリセットとして保存'), name: '', visibility: 'private' })
                .then(function(settings) {
                    if (!settings) return;
                    return postProjectListPreset({ department_id: depId, name: settings.name, visibility: settings.visibility, config: newConfig })
                        .then(function(data) {
                            setProjectListPresetSelectedId(depId, data.id);
                            projectListPresetState.lastId = String(data.id);
                            if (typeof showMessage === 'function') showMessage(translateText('プリセットを保存しました') + '：' + settings.name);
                            return loadProjectListPresets(depId);
                        });
                })
                .catch(fail);
            return;
        }
        if (!preset) {
            showProjectListError(translateText('プリセットを選択してください'));
            return;
        }
        if (action === 'overwrite') {
            if (!window.confirm(translateText('現在の表示でプリセットを上書きしますか？') + '\n(' + preset.name + ')')) return;
            postProjectListPreset({ department_id: depId, id: preset.id, name: preset.name, config: buildProjectColumnConfigExport(depId) })
                .then(function() {
                    setProjectListPresetSelectedId(depId, preset.id);
                    if (typeof showMessage === 'function') showMessage(translateText('プリセットを上書きしました') + '：' + preset.name);
                    return loadProjectListPresets(depId);
                })
                .catch(fail);
        } else if (action === 'rename') {
            // 編集: name and 公開/非公開 (the saved columns / filters stay as they are)
            var oldVisibility = isProjectListPresetPrivate(preset) ? 'private' : 'public';
            askProjectListPresetSettings({ title: translateText('プリセットを編集'), name: preset.name, visibility: oldVisibility })
                .then(function(settings) {
                    if (!settings || (settings.name === preset.name && settings.visibility === oldVisibility)) return;
                    return postProjectListPreset({ department_id: depId, id: preset.id, name: settings.name, visibility: settings.visibility, config: preset.config })
                        .then(function() {
                            if (typeof showMessage === 'function') showMessage(translateText('プリセットを更新しました') + '：' + settings.name);
                            return loadProjectListPresets(depId);
                        });
                })
                .catch(fail);
        } else if (action === 'delete') {
            if (!window.confirm(translateText('プリセットを削除しますか？') + '\n(' + preset.name + ')')) return;
            axios.post('/api/index.php?model=department&method=deleteProjectListPreset', { id: preset.id })
                .then(function(res) {
                    var data = res && res.data ? res.data : {};
                    if (!data.success) throw new Error(data.message || translateText('削除に失敗しました'));
                    setProjectListPresetSelectedId(depId, '');
                    projectListPresetState.lastId = '';
                    if (typeof showMessage === 'function') showMessage(translateText('プリセットを削除しました') + '：' + preset.name);
                    return loadProjectListPresets(depId);
                })
                .catch(fail);
        }
    }

    /** Injected once next to 列設定; reloads the presets whenever the department changes. */
    function ensureProjectListPresetBar(departmentId) {
        var $mount = $('#projectListPresetMount');
        if (!$mount.length) return;
        if (!$mount.find('#projectListPresetSelect').length) {
            var html = '' +
                '<div class="d-flex align-items-center gap-1 project-list-preset-bar">' +
                    '<i class="fa fa-bookmark text-muted" aria-hidden="true"></i>' +
                    '<select class="form-select form-select-sm" id="projectListPresetSelect" style="width:100%;" aria-label="' + escapeHtmlForNote(translateText('表示プリセット')) + '"></select>' +
                    '<div class="dropdown">' +
                        '<button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" id="projectListPresetMenuBtn" data-bs-toggle="dropdown" aria-expanded="false" title="' + escapeHtmlForNote(translateText('プリセットの保存・管理')) + '">' +
                            '<i class="fa fa-save"></i>' +
                        '</button>' +
                        '<ul class="dropdown-menu dropdown-menu-end" id="projectListPresetMenu" aria-labelledby="projectListPresetMenuBtn">' +
                            '<li><button type="button" class="dropdown-item" data-pl-preset="save-new"><i class="fa fa-plus me-2"></i><span data-i18n="現在の表示を新しいプリセットとして保存">現在の表示を新しいプリセットとして保存</span></button></li>' +
                            '<li><hr class="dropdown-divider"></li>' +
                            '<li><h6 class="dropdown-header text-truncate d-none" id="projectListPresetMenuTarget" style="max-width:260px;"></h6></li>' +
                            '<li><button type="button" class="dropdown-item" data-pl-preset="overwrite"><i class="fa fa-sync-alt me-2"></i><span data-i18n="選択中のプリセットを上書き保存">選択中のプリセットを上書き保存</span></button></li>' +
                            '<li><button type="button" class="dropdown-item" data-pl-preset="rename"><i class="fa fa-pen me-2"></i><span data-i18n="プリセットを編集（名前・公開範囲）">プリセットを編集（名前・公開範囲）</span></button></li>' +
                            '<li><button type="button" class="dropdown-item text-danger" data-pl-preset="delete"><i class="fa fa-trash me-2"></i><span data-i18n="プリセットを削除">プリセットを削除</span></button></li>' +
                        '</ul>' +
                    '</div>' +
                '</div>';
            $mount.html(html);
            initProjectListPresetSelect2();
            $mount.on('change', '#projectListPresetSelect', function() {
                applyProjectListPreset($(this).val());
            });
            $mount.on('click', '[data-pl-preset]', function(e) {
                e.preventDefault();
                if ($(this).prop('disabled')) return;
                handleProjectListPresetAction($(this).attr('data-pl-preset'));
            });
        }
        var depId = departmentId != null ? String(departmentId) : '';
        if (depId !== projectListPresetState.departmentId || !$('#projectListPresetSelect option').length) {
            loadProjectListPresets(depId);
        }
    }

    function injectProjectListColumnToolsBar() {
        var $mount = $('#projectListColumnResetMount');
        if (!$mount.length || $mount.find('.project-list-column-reset-tools').length) return;
        var html = '' +
            '<div class="project-list-column-reset-tools">' +
                '<div class="dropdown d-inline-block">' +
                    '<button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" id="projectListColumnResetDropdown" data-bs-toggle="dropdown" aria-expanded="false">' +
                        '<i class="fa fa-sliders-h me-1"></i><span data-i18n="列設定">列設定</span>' +
                    '</button>' +
                    '<ul class="dropdown-menu dropdown-menu-end" aria-labelledby="projectListColumnResetDropdown">' +
                        '<li><button type="button" class="dropdown-item" data-pl-reset="show-all-columns"><span data-i18n="すべての列を表示">すべての列を表示</span></button></li>' +
                        '<li><hr class="dropdown-divider"></li>' +
                        '<li><button type="button" class="dropdown-item" data-pl-reset="visibility"><span data-i18n="列の表示を初期値に戻す">列の表示を初期値に戻す</span></button></li>' +
                        '<li><button type="button" class="dropdown-item" data-pl-reset="width"><span data-i18n="列の幅を初期値に戻す">列の幅を初期値に戻す</span></button></li>' +
                        '<li><button type="button" class="dropdown-item" data-pl-reset="order"><span data-i18n="列の順序を初期値に戻す">列の順序を初期値に戻す</span></button></li>' +
                        '<li><hr class="dropdown-divider"></li>' +
                        '<li><button type="button" class="dropdown-item" data-pl-reset="export-config"><span data-i18n="列設定をエクスポート">列設定をエクスポート</span></button></li>' +
                        '<li><button type="button" class="dropdown-item" data-pl-reset="import-config"><span data-i18n="列設定をインポート">列設定をインポート</span></button></li>' +
                    '</ul>' +
                '</div>' +
            '</div>';
        $mount.html(html);
        bindProjectListColumnConfigImportInput();
        bindProjectListColumnResetActions();
        applyI18nToProjectTableUI();
    }

    function bindProjectListColumnResetActions() {
        if (window.__projectListColumnResetBound) return;
        window.__projectListColumnResetBound = true;
        document.addEventListener('click', function(e) {
            var btn = e.target && e.target.closest ? e.target.closest('[data-pl-reset]') : null;
            if (!btn) return;
            e.preventDefault();
            var action = btn.getAttribute('data-pl-reset');
            var depId = window.app && window.app.selectedDepartment && window.app.selectedDepartment.id;
            var defs = customFieldColumnDefinitions || [];
            if (action === 'export-config') {
                exportProjectColumnConfigFile(depId);
                return;
            }
            if (action === 'import-config') {
                var input = document.getElementById('projectListColumnConfigFileInput');
                if (input) input.click();
                return;
            }
            if (action === 'save-dept-default') {
                saveDepartmentProjectListColumnDefaults(depId);
                return;
            }
            if (!projectTable || !$.fn.DataTable.isDataTable('#projectTable')) return;
            if (['show-all-columns', 'visibility', 'width', 'order'].indexOf(action) >= 0) {
                clearProjectListPresetSelection();
            }
            if (action === 'show-all-columns') {
                showAllProjectColumns(projectTable, defs, depId);
            } else if (action === 'visibility') {
                resetProjectColumnVisibilityToDefault(projectTable, defs, depId);
            } else if (action === 'width') {
                resetProjectColumnWidthsToDefault(projectTable, depId);
            } else if (action === 'order') {
                resetProjectColumnOrderToDefault(projectTable, defs, depId);
            }
        });
    }

    function isCailyBranchUser() {
        return typeof window !== 'undefined' && window.IS_CAILY_BRANCH_USER === true;
    }

    function parseProjectDateMoment(value) {
        if (value === undefined || value === null) return null;
        var s = String(value).trim();
        if (!s || s === '-') return null;
        var normalized = s.replace(/\//g, '-');
        if (typeof moment !== 'undefined') {
            var formats = ['YYYY-MM-DD HH:mm', 'YYYY-M-D HH:mm', 'YYYY-MM-DD HH:mm:ss', 'YYYY-MM-DD', 'YYYY-M-D'];
            var m = typeof moment.tz === 'function'
                ? moment.tz(normalized, formats, 'Asia/Tokyo')
                : moment(normalized, formats, true);
            if (m.isValid()) return m;
        }
        var d = new Date(normalized);
        if (isNaN(d.getTime())) return null;
        return typeof moment !== 'undefined' ? moment(d) : null;
    }

    var CAILY_HIDDEN_COLUMN_KEYS = { guis_nouki: true, end_date: true };
    var PROJECT_DIRECTOR_COLUMN_KEYS = {
        amount: true,
        estimate_date: true,
        estimate_status: true,
        invoice_date: true,
        invoice_status: true,
        invoice_amount: true,
        payment_note: true
    };
    /** Per-department default-task summary columns (show_on_project). */
    var namedDefaultTaskColumnDefinitions = [];
    var namedDefaultTaskColumnConfigs = [];
    var NAMED_DEFAULT_TASK_STATUSES = [
        { value: 'todo', label: '未開始', color: 'secondary' },
        { value: 'in-progress', label: '進行中', color: 'primary' },
        { value: 'confirming', label: '確認中', color: 'warning' },
        { value: 'paused', label: '一時停止', color: 'warning' },
        { value: 'completed', label: '完了', color: 'success' },
        { value: 'cancelled', label: 'キャンセル', color: 'danger' }
    ];
    var LEGACY_NAMED_DEFAULT_TASK_COLUMN_KEYS = {
        keisan_kakunin: '計算確認',
        shinsei_daikou: '申請代行'
    };
    var BUSINESS_ESTIMATE_STATUSES = [
        { value: '未発行', label: '未発行', color: 'secondary' },
        { value: '見積作成中', label: '見積作成中', color: 'primary' },
        { value: '発行済', label: '発行済', color: 'success' },
        { value: '無償', label: '無償', color: 'info' }
    ];
    var BUSINESS_INVOICE_STATUSES = [
        { value: '未発行', label: '未発行', color: 'secondary' },
        { value: '請求準備', label: '請求準備', color: 'warning' },
        { value: '発行済', label: '発行済', color: 'success' },
        { value: '無償', label: '無償', color: 'info' }
    ];

    function normalizeBusinessDocumentStatusValue(status) {
        if (status === '発行済み') return '発行済';
        return status || '未発行';
    }

    function isBusinessDocumentReadyForCompletion(status) {
        if (window.EnergyFeePayment && window.EnergyFeePayment.isReadyForCompletion) {
            return window.EnergyFeePayment.isReadyForCompletion(status);
        }
        var normalized = normalizeBusinessDocumentStatusValue(status);
        return normalized === '発行済' || normalized === '無償';
    }

    function needsPaymentInfoBeforeComplete(project) {
        if (!project) return true;
        if (window.EnergyFeePayment && window.EnergyFeePayment.needsPaymentInfoBeforeComplete) {
            return window.EnergyFeePayment.needsPaymentInfoBeforeComplete(project);
        }
        return !isBusinessDocumentReadyForCompletion(project.estimate_status)
            || !isBusinessDocumentReadyForCompletion(project.invoice_status);
    }

    function translatePaymentCompleteText(key) {
        if (typeof i18next !== 'undefined' && i18next.isInitialized && typeof i18next.t === 'function') {
            return i18next.t(key) || key;
        }
        if (typeof translateText === 'function') {
            return translateText(key);
        }
        return key;
    }

    function getPaymentInfoBeforeCompleteMessage(project) {
        var missing = (window.EnergyFeePayment && window.EnergyFeePayment.getMissingPaymentLabels)
            ? window.EnergyFeePayment.getMissingPaymentLabels(project, translatePaymentCompleteText)
            : [];
        if (!missing.length) {
            if (!isBusinessDocumentReadyForCompletion(project && project.estimate_status)) {
                missing.push(translatePaymentCompleteText('見積状況'));
            }
            if (!isBusinessDocumentReadyForCompletion(project && project.invoice_status)) {
                missing.push(translatePaymentCompleteText('請求状況'));
            }
        }
        var isEnergy = window.EnergyFeePayment && window.EnergyFeePayment.isEnergyProject
            && window.EnergyFeePayment.isEnergyProject(project);
        var base = translatePaymentCompleteText(
            isEnergy
                ? '完了にする前に見積・請求の決済情報を設定してください。（発行済・無償・対象外）'
                : '完了にする前に見積・請求の決済情報を設定してください。（発行済または無償）'
        );
        return missing.length ? (base + '\n（' + missing.join(' / ') + '）') : base;
    }

    function confirmPaymentInfoBeforeComplete(project) {
        if (!needsPaymentInfoBeforeComplete(project)) {
            return Promise.resolve(true);
        }
        if (typeof Swal === 'undefined') {
            alert(getPaymentInfoBeforeCompleteMessage(project));
            return Promise.resolve(false);
        }
        return Swal.fire({
            icon: 'warning',
            title: translatePaymentCompleteText('決済情報が未設定です'),
            text: getPaymentInfoBeforeCompleteMessage(project),
            confirmButtonText: translatePaymentCompleteText('OK')
        }).then(function() {
            return false;
        });
    }

    function normalizeBusinessDocumentStatusFilterValue(value) {
        if (!value || typeof value !== 'string') return '';
        var legacyMap = {
            'estimate:未発行': '未見積',
            'estimate:発行済': '見積済',
            'invoice:未発行': '未請求',
            'invoice:発行済': '請求済',
            '見積無償': '無償',
            '請求無償': '無償'
        };
        return legacyMap[value] || value;
    }

    function getBusinessDocumentStatusFilterLabel(value) {
        var normalized = normalizeBusinessDocumentStatusFilterValue(value);
        if (!normalized) return '';
        return typeof translateText === 'function' ? translateText(normalized) : normalized;
    }

    function isProjectDirectorColumn(columnKey) {
        return !!PROJECT_DIRECTOR_COLUMN_KEYS[columnKey];
    }

    function namedDefaultTaskColumnKey(title) {
        // Match PHP Department::namedDefaultTaskColumnKey — no ":" (breaks DataTables name:name)
        var encoded = encodeURIComponent(String(title || '').trim());
        return 'ndt_' + encoded.replace(/[^A-Za-z0-9]/g, '_');
    }

    function isShowOnProjectEnabled(value) {
        return value === true || value === 1 || value === '1';
    }

    function migrateNamedDefaultTaskColumnKey(columnKey) {
        var key = String(columnKey || '');
        if (LEGACY_NAMED_DEFAULT_TASK_COLUMN_KEYS[key]) {
            return namedDefaultTaskColumnKey(LEGACY_NAMED_DEFAULT_TASK_COLUMN_KEYS[key]);
        }
        // Old keys used named_task:urlencoded
        if (key.indexOf('named_task:') === 0) {
            try {
                return namedDefaultTaskColumnKey(decodeURIComponent(key.slice('named_task:'.length)));
            } catch (e) {
                return key;
            }
        }
        return key;
    }

    function isNamedDefaultTaskColumn(columnKey) {
        var key = String(columnKey || '');
        if (key.indexOf('ndt_') === 0) return true;
        if (key.indexOf('named_task:') === 0) return true;
        return !!LEGACY_NAMED_DEFAULT_TASK_COLUMN_KEYS[key];
    }

    function canViewProjectDirectorColumns() {
        if (typeof USER_ROLE !== 'undefined' && USER_ROLE === 'administrator') return true;
        if (typeof window === 'undefined' || !window.app || !window.app.userPermissions) return false;
        var p = window.app.userPermissions;
        return p.project_director == 1
            || p.project_director_stat == 1
            || p.project_director_view == 1
            || p.project_director_edit == 1;
    }

    function getNamedDefaultTaskStatusMeta(status) {
        var s = String(status || '');
        for (var i = 0; i < NAMED_DEFAULT_TASK_STATUSES.length; i++) {
            if (NAMED_DEFAULT_TASK_STATUSES[i].value === s) {
                return NAMED_DEFAULT_TASK_STATUSES[i];
            }
        }
        return { value: s, label: s || '-', color: 'secondary' };
    }

    function formatNamedDefaultTaskDueDate(dueDate) {
        if (!dueDate) return '';
        var m = typeof toProjectDisplayMoment === 'function' ? toProjectDisplayMoment(dueDate) : null;
        if (m && typeof formatProjectDateOnly === 'function') {
            return formatProjectDateOnly(m);
        }
        var s = String(dueDate);
        return s.length >= 10 ? s.substring(0, 10) : s;
    }

    function renderNamedDefaultTaskSummaryCell(task, type) {
        if (!task || typeof task !== 'object') {
            if (type === 'sort' || type === 'type' || type === 'filter') return '';
            return '<span class="text-muted">-</span>';
        }
        var assignee = String(task.assignee_name || '').trim();
        var statusMeta = getNamedDefaultTaskStatusMeta(task.status);
        var note = String(task.note || '').trim();
        // Task notes are Quill HTML (may be entity-encoded): text for sort/tooltip, HTML for display
        var notePlain = note ? noteSnippetText(note).full : '';
        var dueRaw = String(task.due_date || '').trim();
        var dueStr = formatNamedDefaultTaskDueDate(dueRaw);
        if (type === 'sort' || type === 'type' || type === 'filter') {
            return [assignee, statusMeta.label, dueStr, notePlain].filter(Boolean).join(' ');
        }
        var parts = [];
        parts.push('<div class="small text-nowrap">' + escapeHtmlForNote(assignee || '-') + '</div>');
        parts.push(
            '<div><span class="badge bg-' + statusMeta.color + '" style="font-size:0.65rem;">'
            + escapeHtmlForNote(statusMeta.label)
            + '</span></div>'
        );
        parts.push(
            '<div class="small text-nowrap text-muted" title="'
            + escapeHtmlForNote(dueRaw || '').replace(/"/g, '&quot;')
            + '">'
            + escapeHtmlForNote(dueStr || '-')
            + '</div>'
        );
        if (notePlain) {
            var noteHtml = decodeHtmlForNote(note).replace(/ /g, ' ').replace(/&nbsp;/gi, ' ');
            parts.push(
                '<div class="named-default-task-note" title="'
                + escapeHtmlForNote(notePlain).replace(/"/g, '&quot;')
                + '">' + buildNoteTextRowHtml(noteHtml) + '</div>'
            );
        }
        return '<div class="d-flex flex-column gap-1">' + parts.join('') + '</div>';
    }

    /** CAILY branch hides end_date unless department permission project_view_end_date is granted. */
    function canViewEndDateColumn() {
        if (!isCailyBranchUser()) return true;
        if (typeof USER_ROLE !== 'undefined' && USER_ROLE === 'administrator') return true;
        if (typeof window === 'undefined' || !window.app) return false;
        var p = window.app.userPermissions;
        if (!p || typeof p !== 'object' || Array.isArray(p)) return false;
        return p.project_view_end_date == 1 || p.project_view_end_date === '1' || p.project_view_end_date === true;
    }
    window.canViewEndDateColumn = canViewEndDateColumn;

    function syncCanViewEndDateBodyClass() {
        if (typeof document === 'undefined' || !document.body) return;
        document.body.classList.toggle('can-view-end-date', !!canViewEndDateColumn());
    }
    window.syncCanViewEndDateBodyClass = syncCanViewEndDateBodyClass;

    function filterColumnKeysForProjectDirector(keys) {
        if (canViewProjectDirectorColumns()) return keys || [];
        return (keys || []).filter(function(k) { return !isProjectDirectorColumn(k); });
    }

    function isColumnHiddenForCailyBranch(columnKey) {
        if (!isCailyBranchUser()) return false;
        if (columnKey === 'end_date' || columnKey === 'guis_nouki') {
            return !canViewEndDateColumn();
        }
        return !!CAILY_HIDDEN_COLUMN_KEYS[columnKey];
    }

    function filterColumnKeysForCailyBranch(keys) {
        // also drops the columns the 省エネ tab does not use
        if (!isCailyBranchUser() && !isEnergyDepartmentSelectedForStatus()) return keys;
        return (keys || []).filter(function(k) { return !isProjectColumnUnavailable(k); });
    }

    function renderBusinessDocumentStatusBadge(status, statusList) {
        var normalized = normalizeBusinessDocumentStatusValue(status);
        var statusObj = (statusList || []).find(function(s) { return s.value === normalized; });
        var label = statusObj ? statusObj.label : '未発行';
        var color = statusObj ? statusObj.color : 'secondary';
        return '<span class="badge bg-' + color + '">' + escapeHtmlForNote(label) + '</span>';
    }

    function renderProjectListMoneyCell(data, type) {
        if (type === 'sort' || type === 'type') {
            return parseFloat(data) || 0;
        }
        var val = parseFloat(data);
        if (isNaN(val) || val === 0) return '<span class="text-muted">-</span>';
        return '<span class="text-nowrap">' + parseInt(val, 10).toLocaleString() + '</span>';
    }

    function renderProjectListDateCell(data, type) {
        if (type === 'sort' || type === 'type') {
            return data || '';
        }
        if (!data) return '<span class="text-muted">-</span>';
        var dateStr = formatDateTimeWithLineBreak(data);
        return dateStr ? '<span class="text-muted small text-nowrap">' + dateStr + '</span>' : '<span class="text-muted">-</span>';
    }

    /** Default DataTable sort column index when end_date is hidden (e.g. CAILY branch). */
    function getDefaultProjectListSortIndex(mergedColumnKeys) {
        var preferred = ['end_date', 'caily_nouki', 'start_date', 'created_at', 'id'];
        for (var i = 0; i < preferred.length; i++) {
            var idx = mergedColumnKeys.indexOf(preferred[i]);
            if (idx >= 0) return idx;
        }
        return 0;
    }

    function isProjectListCompletedStatusFilter() {
        var keys = getSelectedStatusKeysFromApp();
        return keys.length === 1 && keys[0] === 'completed';
    }

    function getProjectTableColumnKeys(dt) {
        var table = dt || projectTable;
        if (!table || !table.settings || !table.settings()[0]) return [];
        return table.settings()[0].aoColumns.map(function(col) {
            return col.name || (typeof col.mData === 'string' ? col.mData : '') || '';
        });
    }

    /** Default DataTable sort: completed → end_date desc; otherwise preferred date column asc. */
    function getProjectListDefaultOrder(mergedColumnKeys) {
        var keys = mergedColumnKeys || [];
        if (isProjectListCompletedStatusFilter()) {
            var endIdx = keys.indexOf('end_date');
            if (endIdx >= 0) return [[endIdx, 'desc']];
        }
        return [[getDefaultProjectListSortIndex(keys), 'asc']];
    }

    var PROJECT_LIST_SORT_FIELDS = [
        'yotei',
        'start_date',
        'caily_nouki',
        'guis_nouki',
        'end_date',
        'estimate_date',
        'invoice_date'
    ];

    /** 省エネ: 期限 of a default task (task_due:<title>, same titles as 日付検索) */
    function isEnergyTaskDueSortField(key) {
        return ENERGY_TASK_DUE_DATE_FILTER_FIELDS.some(function(f) { return f.value === key; });
    }

    // Saved sort fields are kept whatever the tab (filters load before the department is known);
    // refreshProjectListSortFieldOptions hides / clears the ones the current tab does not offer.
    function normalizeProjectListSortColumn(value) {
        var key = String(value || '').trim();
        if ((key === 'guis_nouki' || key === 'end_date') && !canViewEndDateColumn()) {
            return '';
        }
        if (isEnergyTaskDueSortField(key)) return key;
        return PROJECT_LIST_SORT_FIELDS.indexOf(key) >= 0 ? key : '';
    }

    function normalizeProjectListSortDir(value) {
        return String(value || '').toLowerCase() === 'desc' ? 'desc' : 'asc';
    }

    function getProjectListSortColumnFromUi() {
        // an option the current tab does not offer (hidden / disabled) sorts by default
        if ($('#projectListSortColumn option:selected').prop('disabled')) return '';
        return normalizeProjectListSortColumn($('#projectListSortColumn').val());
    }

    function getProjectListSortDirFromUi() {
        return normalizeProjectListSortDir($('#projectListSortDir').val());
    }

    function refreshProjectListSortFieldOptions() {
        var $sel = $('#projectListSortColumn');
        if (!$sel.length) return;
        // 省エネ tab: the 期限 of the default tasks instead of CAILY納期 / GUIS納期
        if (!$sel.find('option[data-energy-only="1"]').length) {
            var $after = $sel.find('option[value="end_date"]');
            ENERGY_TASK_DUE_DATE_FILTER_FIELDS.slice().reverse().forEach(function(f) {
                var $opt = $('<option>').attr('value', f.value).attr('data-energy-only', '1').text(translateText(f.label));
                if ($after.length) $opt.insertAfter($after); else $sel.append($opt);
            });
        }
        var isEnergyTab = isEnergyDepartmentSelectedForStatus();
        $sel.find('option[data-energy-only="1"], option[data-hidden-on-energy="1"]').each(function() {
            var $opt = $(this);
            var offered = $opt.attr('data-energy-only') === '1' ? isEnergyTab : !isEnergyTab;
            if (offered) {
                $opt.prop('disabled', false).show();
            } else {
                if ($sel.val() === $opt.attr('value')) {
                    $sel.val('');
                }
                $opt.prop('disabled', true).hide();
            }
        });
        var showDirector = canViewProjectDirectorColumns();
        $sel.find('option[data-director-only="1"]').each(function() {
            var $opt = $(this);
            if (showDirector) {
                $opt.prop('disabled', false).show();
            } else {
                if ($sel.val() === $opt.attr('value')) {
                    $sel.val('');
                }
                $opt.prop('disabled', true).hide();
            }
        });
        var showEndDate = canViewEndDateColumn();
        $sel.find('option[value="guis_nouki"], option[value="end_date"]').each(function() {
            var $opt = $(this);
            if (showEndDate && !($opt.attr('data-hidden-on-energy') === '1' && isEnergyTab)) {
                $opt.prop('disabled', false).show();
            } else {
                if ($sel.val() === $opt.attr('value')) {
                    $sel.val('');
                }
                $opt.prop('disabled', true).hide();
            }
        });
    }

    function resolveProjectListOrderPayload(d) {
        var sortColumn = getProjectListSortColumnFromUi();
        var sortDir = getProjectListSortDirFromUi();
        if (sortColumn) {
            return { order_column: sortColumn, order_dir: sortDir };
        }
        return {
            order_column: (d.order && d.order[0] && d.columns[d.order[0].column] && d.columns[d.order[0].column].data) || 'created_at',
            order_dir: d.order && d.order[0] ? d.order[0].dir : 'desc'
        };
    }

    function syncProjectTableOrderFromSortUi(draw) {
        if (!projectTable || !$.fn.DataTable.isDataTable('#projectTable')) return;
        var sortColumn = getProjectListSortColumnFromUi();
        if (!sortColumn) return;
        var keys = getProjectTableColumnKeys(projectTable);
        var idx = keys.indexOf(sortColumn);
        if (idx < 0) return;
        var dir = getProjectListSortDirFromUi();
        projectTable.order([[idx, dir]]);
        if (draw) {
            projectTable.draw();
        }
    }

    function applyProjectListDefaultSort(dt) {
        var table = dt || projectTable;
        if (!table || !$.fn.DataTable.isDataTable('#projectTable')) return;
        if (getProjectListSortColumnFromUi()) {
            syncProjectTableOrderFromSortUi(false);
            return;
        }
        table.order(getProjectListDefaultOrder(getProjectTableColumnKeys(table)));
    }

    /** Merge saved column key order with current table keys (append missing keys in default order). */
    function mergeColumnKeyOrder(savedKeys, defaultKeys) {
        var def = defaultKeys || [];
        var saved = Array.isArray(savedKeys) ? savedKeys : [];
        var seen = Object.create(null);
        var out = [];
        var i;
        for (i = 0; i < saved.length; i++) {
            var k = saved[i];
            if (!k || seen[k]) continue;
            if (def.indexOf(k) === -1) continue;
            seen[k] = true;
            out.push(k);
        }
        for (i = 0; i < def.length; i++) {
            var dk = def[i];
            if (!seen[dk]) {
                seen[dk] = true;
                out.push(dk);
            }
        }
        return out;
    }

    function loadProjectColumnOrder(departmentId, localOnly) {
        try {
            var raw = localStorage.getItem(getProjectColumnOrderStorageKey(departmentId));
            if (raw) {
                var parsed = JSON.parse(raw);
                if (Array.isArray(parsed)) return parsed;
            }
        } catch (e) { /* fall through */ }
        if (localOnly) return null;
        var deptDef = getDepartmentColumnDefaults(departmentId);
        if (deptDef && Array.isArray(deptDef.order) && deptDef.order.length) {
            return deptDef.order.slice();
        }
        return null;
    }

    function saveProjectColumnOrder(departmentId, keys) {
        try {
            localStorage.setItem(getProjectColumnOrderStorageKey(departmentId), JSON.stringify(keys || []));
        } catch (e) { /* ignore */ }
    }

    /** Thứ tự key cột mặc định (khớp fixed + custom + tail): trước CAILY納期 → custom → từ CAILY納期 trở đi. */
    function getDefaultProjectColumnKeys(customColDefs, namedColDefs) {
        var customDefs = customColDefs || [];
        var namedDefs = namedColDefs || namedDefaultTaskColumnDefinitions || [];
        var before = [];
        var after = [];
        var pastCaily = false;
        var i;
        for (i = 0; i < COLUMN_DEFINITIONS.length; i++) {
            var ck = COLUMN_DEFINITIONS[i].key;
            if (ck === 'caily_nouki') pastCaily = true;
            if (!pastCaily) before.push(ck);
            else after.push(ck);
        }
        var keys = before.concat(customDefs.map(function(c) { return c.key; })).concat(after);
        if (namedDefs.length) {
            var namedKeys = namedDefs.map(function(c) { return c.key; });
            var withNamed = [];
            var inserted = false;
            keys.forEach(function(k) {
                withNamed.push(k);
                if (k === 'other_dept_nouki') {
                    namedKeys.forEach(function(nk) { withNamed.push(nk); });
                    inserted = true;
                }
            });
            if (!inserted) {
                withNamed = withNamed.concat(namedKeys);
            }
            keys = withNamed;
        }
        return filterColumnKeysForProjectDirector(filterColumnKeysForCailyBranch(keys));
    }

    function getMergedProjectColumnKeys(customColDefs, departmentId) {
        var savedOrder = (loadProjectColumnOrder(departmentId) || []).map(migrateNamedDefaultTaskColumnKey);
        return filterColumnKeysForProjectDirector(filterColumnKeysForCailyBranch(
            mergeColumnKeyOrder(savedOrder, getDefaultProjectColumnKeys(customColDefs))
        ));
    }

    /** Dropdown 列の表示 — cùng thứ tự với cột bảng (sau merge localStorage). */
    function buildAvailableColumnsList(customColDefs, departmentId, columnVisibility) {
        var vis = columnVisibility || {};
        var labelMap = {};
        COLUMN_DEFINITIONS.forEach(function(c) { labelMap[c.key] = getProjectBaseColumnLabel(c); });
        (customColDefs || []).forEach(function(c) { labelMap[c.key] = c.label; });
        (namedDefaultTaskColumnDefinitions || []).forEach(function(c) { labelMap[c.key] = c.label; });
        var keys = getMergedProjectColumnKeys(customColDefs, departmentId);
        return keys.map(function(k) {
            return {
                key: k,
                label: labelMap[k] || k,
                visible: vis[k] !== undefined
                    ? normalizeColumnVisibilityBool(vis[k], true)
                    : true
            };
        }).filter(function(col) {
            if (isProjectColumnUnavailable(col.key)) return false;
            if (isProjectDirectorColumn(col.key) && !canViewProjectDirectorColumns()) return false;
            return true;
        });
    }

    /** Select value for free-text note label (その他) */
    const NOTE_LABEL_OTHER = '__other__';

    // Cột dùng cho note 表示列 (giống project-detail.js, bỏ is_favorite, ID, CAILYメモ, GUISメモ)
    const NOTE_DISPLAY_COLUMNS = [
        { key: 'status', label: '案件状況' },
        { key: 'progress', label: '進捗率' },
        { key: 'tantou', label: '担当' },
        { key: 'manager', label: '管理' },
        { key: 'teams', label: 'チーム' },
        { key: 'members', label: 'メンバー' },
        { key: 'parent_construction_number', label: '工事番号' },
        { key: 'parent_branch_name', label: '支店名' },
        { key: 'name', label: 'お施主様名' },
        { key: 'parent_scale', label: '規模' },
        { key: 'parent_type1', label: '種類1' },
        { key: 'project_order_type', label: '受注形態' },
        { key: 'parent_type2', label: '住宅種類' },
        { key: 'parent_type3', label: '非住宅の主要用途' },
        { key: 'parent_features', label: '特徴' },
        { key: 'parent_application_review_agency', label: '申請提出先の審査機関' },
        { key: 'parent_bels_zeh_grade', label: 'BELSのZEH等級' },
        { key: 'energy_materials', label: '省エネ向け資料' },
        { key: 'yotei', label: '予定工程' },
        { key: 'start_date', label: '開始日' },
        { key: 'caily_nouki', label: 'CAILY納期' },
        { key: 'guis_nouki', label: 'GUIS納期' },
        { key: 'end_date', label: '期限日' },
        { key: 'other_dept_nouki', label: '他部署の納期' },
        { key: 'priority', label: '優先度' },
        { key: 'estimate_date', label: '見積日' },
        { key: 'amount', label: '見積金額' },
        { key: 'estimate_status', label: '見積状況' },
        { key: 'invoice_date', label: '請求日' },
        { key: 'invoice_status', label: '請求状況' },
        { key: 'invoice_amount', label: '請求金額' },
        { key: 'payment_note', label: '決済備考' },
        { key: 'customer_info', label: '顧客情報' },
        { key: 'parent_guis_receiver', label: 'GUIS 受付者' }
    ];
    
    // Column definitions with mapping to DataTable column indices
    const COLUMN_DEFINITIONS = [
        { key: 'is_favorite', label: 'お気に入り', index: 0, defaultVisible: true },
        { key: 'id', label: 'ID', index: 1, defaultVisible: true },
        { key: 'confirmation_notes_caily', label: 'CAILYメモ', index: 2, defaultVisible: false },
        { key: 'confirmation_notes_guis', label: 'GUISメモ', index: 3, defaultVisible: false },
        { key: 'status', label: '案件状況', index: 4, defaultVisible: true },
        { key: 'progress', label: '進捗率', index: 5, defaultVisible: true },
        { key: 'tantou', label: '担当', index: 6, defaultVisible: true },
        { key: 'manager', label: '管理', index: 7, defaultVisible: false },
        { key: 'teams', label: 'チーム', index: 8, defaultVisible: true },
        { key: 'members', label: 'メンバー', index: 9, defaultVisible: false },
        { key: 'parent_construction_number', label: '工事番号', index: 10, defaultVisible: true },
        { key: 'parent_branch_name', label: '支店名', index: 11, defaultVisible: true },
        { key: 'name', label: 'お施主様名', index: 12, defaultVisible: true },
        { key: 'parent_scale', label: '規模', index: 13, defaultVisible: false },
        { key: 'parent_type1', label: '種類1', index: 14, defaultVisible: false },
        { key: 'project_order_type', label: '受注形態', index: 15, defaultVisible: true },
        { key: 'parent_type2', label: '住宅種類', index: 16, defaultVisible: false },
        { key: 'parent_type3', label: '非住宅の主要用途', index: 17, defaultVisible: false },
        { key: 'parent_features', label: '特徴', index: 18, defaultVisible: false },
        { key: 'parent_application_review_agency', label: '申請提出先の審査機関', index: 19, defaultVisible: false },
        { key: 'parent_bels_zeh_grade', label: 'BELSのZEH等級', index: 20, defaultVisible: false },
        { key: 'energy_materials', label: '省エネ向け資料', index: 21, defaultVisible: false },
        { key: 'yotei', label: '予定工程', index: 22, defaultVisible: true },
        { key: 'start_date', label: '開始日', index: 23, defaultVisible: true },
        { key: 'caily_nouki', label: 'CAILY納期', index: 24, defaultVisible: true },
        { key: 'guis_nouki', label: 'GUIS納期', index: 25, defaultVisible: true },
        { key: 'end_date', label: '期限日', index: 26, defaultVisible: true },
        { key: 'other_dept_nouki', label: '他部署の納期', index: 27, defaultVisible: true },
        { key: 'priority', label: '優先度', index: 28, defaultVisible: true },
        { key: 'estimate_date', label: '見積日', index: 29, defaultVisible: false },
        { key: 'amount', label: '見積金額', index: 30, defaultVisible: false },
        { key: 'estimate_status', label: '見積状況', index: 31, defaultVisible: false },
        { key: 'invoice_date', label: '請求日', index: 32, defaultVisible: false },
        { key: 'invoice_status', label: '請求状況', index: 33, defaultVisible: false },
        { key: 'invoice_amount', label: '請求金額', index: 34, defaultVisible: false },
        { key: 'payment_note', label: '決済備考', index: 35, defaultVisible: false },
        { key: 'customer_info', label: '顧客情報', index: 36, defaultVisible: true },
        { key: 'parent_guis_receiver', label: 'GUIS 受付者', index: 37, defaultVisible: false }
    ];
    // Số cột base trước khi chèn các cột custom (bắt đầu từ CAILY納期)
    const BASE_CUSTOM_START_INDEX = COLUMN_DEFINITIONS.find(col => col.key === 'caily_nouki').index;
    
    function escapeHtmlForNote(s) {
        if (s == null || s === '') return '';
        const t = String(s);
        // Row data arrives already entity-encoded by the API, and this helper is also used on
        // raw text. An "&" that starts one of the entities the API produces is kept, so encoded
        // input is not escaped a second time ("A &amp; B" used to be shown literally).
        return t.replace(/&(?!(?:amp|lt|gt|quot|#0?39);)/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function getParentProjectDetailUrl(parentProjectId) {
        var id = parseInt(parentProjectId, 10);
        return id > 0 ? ('../parent_project/detail.php?id=' + id) : '';
    }

    var NON_RESIDENTIAL_MAIN_USE_OPTIONS = [
        { value: '08340', label: '08340 工場' },
        { value: '08440', label: '08440 物品販売店舗' },
        { value: '08450', label: '08450 飲食店' },
        { value: '08470', label: '08470 事務所' },
        { value: '08510', label: '08510 倉庫業を営む倉庫' },
        { value: '08520', label: '08520 倉庫業を営まない倉庫' },
        { value: '08400', label: '08400 ホテル・旅館' },
        { value: '08260', label: '08260 病院' },
        { value: '08550', label: '08550 集会場・公会堂' },
        { value: '08990', label: '08990 その他' }
    ];

    function formatNonResidentialMainUseLabel(code) {
        var value = String(code || '').trim();
        if (!value) return '';
        for (var i = 0; i < NON_RESIDENTIAL_MAIN_USE_OPTIONS.length; i++) {
            if (NON_RESIDENTIAL_MAIN_USE_OPTIONS[i].value === value) {
                return NON_RESIDENTIAL_MAIN_USE_OPTIONS[i].label;
            }
        }
        return value;
    }

    function type2IncludesNonResidential(type2) {
        return String(type2 || '')
            .split(',')
            .map(function(v) { return v.trim(); })
            .filter(Boolean)
            .indexOf('非住宅') !== -1;
    }

    function type2IncludesSharedHousing(type2) {
        return String(type2 || '')
            .split(',')
            .map(function(v) { return v.trim(); })
            .filter(Boolean)
            .indexOf('共同') !== -1;
    }

    var PARENT_FEATURE_OPTIONS = [
        '施主宅付き',
        'マルチルームあり',
        '店舗併用住宅',
        '事務所併用住宅',
        '複合用途',
        '共同住宅（共用部計算なし）',
        '補助金案件',
        '増築',
        '用途変更'
    ];
    var SHARED_HOUSING_FEATURE_LABEL = '共同住宅（共用部計算なし）';

    var BELS_ZEH_GRADE_OPTIONS = [
        { value: '', label: '' },
        { value: '1', label: 'ZEH' },
        { value: '8', label: 'DK-ZEH' },
        { value: '2', label: 'Nearly ZEH' },
        { value: '7', label: 'ZEH Ready' },
        { value: '3', label: 'ZEH Oriented' },
        { value: '9', label: '関西限定DK-ZEH' },
        { value: '4', label: 'ZEH-M' },
        { value: '5', label: 'Nearly ZEH-M' },
        { value: '6', label: 'ZEH-M Oriented' }
    ];

    function formatParentFeatureLabels(features, type2) {
        var selected = String(features || '')
            .split(',')
            .map(function(v) { return v.trim(); })
            .filter(Boolean);
        var allowShared = type2IncludesSharedHousing(type2);
        return PARENT_FEATURE_OPTIONS.filter(function(opt) {
            if (selected.indexOf(opt) === -1) return false;
            if (opt === SHARED_HOUSING_FEATURE_LABEL && !allowShared) return false;
            return true;
        });
    }

    function formatBelsZehGradeLabel(code) {
        var value = String(code == null ? '' : code).trim();
        // 0 (該当なし) was removed: treated as 未選択
        if (value === '' || value === '0') return '';
        for (var i = 0; i < BELS_ZEH_GRADE_OPTIONS.length; i++) {
            if (BELS_ZEH_GRADE_OPTIONS[i].value === value) {
                return BELS_ZEH_GRADE_OPTIONS[i].label;
            }
        }
        return value;
    }

    /** Format date-time for display (date and time on separate lines, no year; locale + timezone aware) */
    function formatDateTimeWithLineBreak(v) {
        if (typeof moment === 'undefined' || !v) return '';
        var m = toProjectDisplayMoment(v);
        if (!m) return '';
        return formatProjectDateOnly(m) + '<br>' + formatProjectTimeOnly(m);
    }

    /** Map department name → 依頼 type (same rules as parent-project nearest_nouki). */
    function mapDepartmentNameToRequestTypeForList(departmentName) {
        var name = String(departmentName || '').trim();
        if (!name) return '';
        var rules = [
            ['3D設備', '3D設備'],
            ['技術課設備', '3D設備'],
            ['省エネ', '省エネ'],
            ['意匠', '意匠'],
            ['設備', '設備']
        ];
        for (var i = 0; i < rules.length; i++) {
            if (name.indexOf(rules[i][0]) !== -1) return rules[i][1];
        }
        return 'その他';
    }

    function getOtherDeptNoukiBadgeClass(departmentName) {
        var map = {
            '意匠': 'bg-primary',
            '設備': 'bg-info',
            '3D設備': 'bg-success',
            '省エネ': 'bg-lime',
            '3D': 'bg-secondary',
            'その他': 'bg-dark'
        };
        var key = mapDepartmentNameToRequestTypeForList(departmentName);
        return map[key] || 'bg-secondary';
    }

    function getOtherDeptNoukiCombinedLabel(item) {
        var dept = mapDepartmentNameToRequestTypeForList(item && item.department_name) || '-';
        var orderRaw = item && item.project_order_type != null ? String(item.project_order_type) : '';
        var orderTypes = orderRaw.split(',').map(function(s) { return s.trim(); }).filter(Boolean);
        if (!orderTypes.length) return dept;
        return dept + '- ' + orderTypes.join(',');
    }

    function formatOtherDeptNoukiDate(value) {
        if (!value || (typeof value === 'string' && value.trim() === '')) return '-';
        var m = typeof toProjectDisplayMoment === 'function' ? toProjectDisplayMoment(value) : null;
        if (m && typeof formatProjectDateOnly === 'function') return formatProjectDateOnly(m);
        return String(value).substring(0, 10);
    }

    /** 他部署の納期: closed sibling projects (listed after the open ones) and their mark */
    var OTHER_DEPT_NOUKI_CLOSED_LABELS = { completed: '完了', cancelled: 'キャンセル' };

    function renderOtherDeptNoukiListCell(row) {
        var list = row && Array.isArray(row.other_dept_nouki_list) ? row.other_dept_nouki_list : [];
        if (!list.length) return '<span class="text-muted">-</span>';
        var parts = [];
        for (var i = 0; i < list.length; i++) {
            var item = list[i] || {};
            var label = escapeHtmlForNote(getOtherDeptNoukiCombinedLabel(item));
            var badgeClass = getOtherDeptNoukiBadgeClass(item.department_name);
            var dateHtml = escapeHtmlForNote(formatOtherDeptNoukiDate(item.deadline));
            var title = escapeHtmlForNote(item.department_name || '');
            // 完了 / キャンセル sibling projects are listed after the open ones, with a status mark
            var doneText = OTHER_DEPT_NOUKI_CLOSED_LABELS[item.status] || '';
            var isDone = doneText !== '';
            var doneLabel = typeof translateText === 'function' ? translateText(doneText) : doneText;
            var doneBadgeClass = item.status === 'cancelled' ? 'bg-label-secondary' : 'bg-label-success';
            // 納品済み (same rule as the 納期 columns); a 完了 / キャンセル project keeps only that mark
            var isDelivered = !isDone && isProjectNoukiDelivered(item);
            var deliveredLabel = typeof translateText === 'function' ? translateText('納品済み') : '納品済み';
            // line 1: department / order type; line 2 (indented like a tree): date + 納品済み / 完了 / キャンセル (never wraps)
            parts.push(
                '<div class="mb-1' + (isDone ? ' other-dept-nouki-done' : '') + '">' +
                    '<div><span class="badge ' + badgeClass + '" title="' + title + (title ? ' ' : '') + label + '" style="max-width:100%;overflow:hidden;text-overflow:ellipsis;vertical-align:middle;">' + label + '</span></div>' +
                    // tree branch: the date line hangs under its label
                    '<div class="d-flex align-items-center gap-1 text-nowrap" style="margin-top:2px;padding-left:4px;">' +
                        '<span class="text-muted ' + REMOVE_FOR_EXCEL_CLASS + '" aria-hidden="true" style="line-height:1;">└</span>' +
                        '<span class="small">' + dateHtml + '</span>' +
                        (isDone ? '<span class="badge ' + doneBadgeClass + '" style="font-size:0.65rem;">' + escapeHtmlForNote(doneLabel) + '</span>' : '') +
                        (isDelivered ? '<span class="badge bg-label-success" style="font-size:0.65rem;">' + escapeHtmlForNote(deliveredLabel) + '</span>' : '') +
                    '</div>' +
                '</div>'
            );
        }
        return parts.join('');
    }

    function decodeHtmlForNote(s) {
        if (s == null || s === '') return '';
        const t = String(s);
        // Giải mã các entity HTML cơ bản + &nbsp; thành khoảng trắng thường
        return t
            .replace(/&lt;/g, '<')
            .replace(/&gt;/g, '>')
            .replace(/&quot;/g, '"')
            .replace(/&amp;/g, '&')
            .replace(/&nbsp;/g, ' ');
    }

    function extractProjectListServerPayload(errorOrResponse) {
        if (!errorOrResponse) return null;
        if (errorOrResponse.response && errorOrResponse.response.data != null) {
            return errorOrResponse.response.data;
        }
        if (errorOrResponse.data != null) {
            return errorOrResponse.data;
        }
        if (typeof errorOrResponse === 'object') {
            return errorOrResponse;
        }
        return null;
    }

    function formatProjectListServerDebugInfo(payload) {
        if (payload == null) return '';
        if (typeof payload === 'string') return payload;
        try {
            return JSON.stringify(payload, null, 2);
        } catch (e) {
            return String(payload);
        }
    }

    function showProjectListError(message, errorOrResponse, options) {
        options = options || {};
        var payload = extractProjectListServerPayload(errorOrResponse);
        var msg = message || 'エラーが発生しました。';
        if (payload && typeof payload === 'object') {
            var serverMsg = payload.message || payload.error;
            if (serverMsg && String(serverMsg) !== String(msg)) {
                msg += '\n\n' + serverMsg;
            }
        }
        var debugText = formatProjectListServerDebugInfo(payload);
        if (typeof hideHourglass === 'function') {
            hideHourglass();
        }
        if (typeof Swal !== 'undefined' && Swal.fire) {
            var swalOptions = {
                title: 'Error!',
                icon: 'error',
                customClass: {
                    confirmButton: 'btn btn-primary'
                },
                buttonsStyling: false
            };
            if (debugText) {
                swalOptions.html = '<div class="text-start">' + escapeHtmlForNote(msg).replace(/\n/g, '<br>') + '</div>' +
                    '<pre class="text-start small mt-3 mb-0 p-2 bg-light border rounded" style="max-height:240px;overflow:auto;white-space:pre-wrap;word-break:break-word;">' +
                    escapeHtmlForNote(debugText) + '</pre>';
            } else {
                swalOptions.text = msg;
            }
            Swal.fire(swalOptions).then(function() {
                if (typeof options.onClose === 'function') {
                    options.onClose();
                }
            });
            return;
        }
        if (typeof showMessage === 'function') {
            showMessage(debugText ? (msg + '\n\n' + debugText) : msg, true);
        } else if (typeof alert === 'function') {
            alert(debugText ? (msg + '\n\n' + debugText) : msg);
        }
        if (typeof options.onClose === 'function') {
            options.onClose();
        }
    }

    function isVietnameseLocale() {
        if (typeof i18next === 'undefined' || !i18next.isInitialized) return false;
        return String(i18next.language || '').toLowerCase().indexOf('vi') === 0;
    }

    var SERVER_TASK_TIMEZONE = 'Asia/Tokyo';
    var VIETNAM_TASK_TIMEZONE = 'Asia/Ho_Chi_Minh';
    var PROJECT_DATETIME_MOMENT_FORMAT = 'YYYY/M/D HH:mm';
    var PROJECT_DATETIME_JA_DISPLAY_FORMAT = 'YYYY年M月D日 HH:mm';
    var PROJECT_DATETIME_FLATPICKR_FORMAT = 'Y/m/d H:i';
    var PROJECT_DATETIME_FLATPICKR_JA_ALT_FORMAT = 'Y年n月j日 H:i';
    var PROJECT_DATETIME_FLATPICKR_MOMENT_FORMAT = 'Y/M/D H:mm';
    var PROJECT_DATETIME_PARSE_FORMATS = [
        'YYYY-MM-DD HH:mm:ss',
        'YYYY-MM-DD HH:mm',
        'YYYY/M/D HH:mm',
        'YYYY/MM/DD HH:mm',
        'YYYY/M/D H:mm',
        'YYYY/MM/DD H:mm',
        'Y/M/D H:mm',
        'Y/n/j H:i'
    ];

    function getProjectDisplayTimezone() {
        return isVietnameseLocale() ? VIETNAM_TASK_TIMEZONE : SERVER_TASK_TIMEZONE;
    }

    function getProjectFlatpickrLocale() {
        if (typeof window === 'undefined' || !window.flatpickr || !window.flatpickr.l10ns) {
            return 'default';
        }
        if (isVietnameseLocale()) {
            return window.flatpickr.l10ns.vi || 'default';
        }
        return window.flatpickr.l10ns.ja || 'default';
    }

    function makeQuickEditTimeInputsEditable(selectedDates, dateStr, instance) {
        var cal = instance && instance.calendarContainer;
        if (!cal) return;
        var inputs = cal.querySelectorAll('.flatpickr-time input, .flatpickr-time .numInputWrapper input');
        for (var i = 0; i < inputs.length; i++) {
            inputs[i].removeAttribute('readonly');
            inputs[i].readOnly = false;
        }
    }

    function getFlatpickrVisibleValue(fp, el) {
        if (fp) {
            var visibleInput = fp.altInput || fp._input || el;
            return String((visibleInput && visibleInput.value) || '').trim();
        }
        return String((el && el.value) || '').trim();
    }

    function getProjectFlatpickrOptions(extra) {
        var userOnClose = extra && typeof extra.onClose === 'function' ? extra.onClose : null;
        var options = {
            enableTime: true,
            time_24hr: true,
            dateFormat: PROJECT_DATETIME_FLATPICKR_FORMAT,
            allowInput: true,
            locale: getProjectFlatpickrLocale(),
            onOpen: makeQuickEditTimeInputsEditable
        };
        if (!isVietnameseLocale()) {
            options.altInput = true;
            options.altFormat = PROJECT_DATETIME_FLATPICKR_JA_ALT_FORMAT;
            options.altInputClass = 'form-control';
        }
        if (extra) {
            Object.keys(extra).forEach(function(key) {
                if (key === 'onClose') return;
                options[key] = extra[key];
            });
        }
        // allowInput: clearing the visible field must clear selectedDates, or Save restores the old value
        options.onClose = function(selectedDates, dateStr, instance) {
            var displayVal = getFlatpickrVisibleValue(instance, instance && instance.input);
            if (!displayVal && instance && instance.selectedDates && instance.selectedDates.length) {
                instance.clear();
            }
            if (userOnClose) {
                userOnClose(selectedDates, dateStr, instance);
            }
        };
        return options;
    }

    function parseProjectDateTimeInDisplayTz(value) {
        if (value === undefined || value === null) return null;
        var s = String(value).trim();
        if (!s || s === '-' || s === '0000-00-00 00:00:00' || s === '0000-00-00') return null;
        if (typeof moment === 'undefined') return null;
        var tz = getProjectDisplayTimezone();
        if (moment.tz) {
            for (var i = 0; i < PROJECT_DATETIME_PARSE_FORMATS.length; i++) {
                var parsed = moment.tz(s, PROJECT_DATETIME_PARSE_FORMATS[i], tz);
                if (parsed.isValid()) return parsed;
            }
            var normalized = s.replace(/\//g, '-');
            var normalizedFormats = ['YYYY-MM-DD HH:mm:ss', 'YYYY-MM-DD HH:mm', 'YYYY-M-D HH:mm', 'YYYY-MM-DD', 'YYYY-M-D'];
            for (var j = 0; j < normalizedFormats.length; j++) {
                var parsedNorm = moment.tz(normalized, normalizedFormats[j], tz);
                if (parsedNorm.isValid()) return parsedNorm;
            }
            var loose = moment.tz(s, tz);
            return loose.isValid() ? loose : null;
        }
        var fallback = moment(s, PROJECT_DATETIME_PARSE_FORMATS, true);
        return fallback.isValid() ? fallback : null;
    }

    function toProjectDateTimeInputValue(date) {
        var parsed = parseProjectDateMoment(date);
        if (!parsed || !parsed.isValid()) return '';
        var localized = moment.tz
            ? parsed.clone().tz(getProjectDisplayTimezone())
            : parsed;
        return localized.format(PROJECT_DATETIME_FLATPICKR_MOMENT_FORMAT);
    }

    function fromProjectDateTimeInputValue(value) {
        var raw = String(value || '').trim();
        if (!raw) return '';
        var parsed = parseProjectDateTimeInDisplayTz(raw);
        if (!parsed) return raw;
        if (moment.tz) {
            return parsed.clone().tz(SERVER_TASK_TIMEZONE).format(PROJECT_DATETIME_MOMENT_FORMAT);
        }
        return parsed.format(PROJECT_DATETIME_MOMENT_FORMAT);
    }

    function getProjectDateTimePlaceholder() {
        return isVietnameseLocale() ? 'YYYY/M/D HH:mm' : 'YYYY年M月D日 HH:mm';
    }

    function getCustomFieldDefaultHour() {
        return isVietnameseLocale() ? 17 : 19;
    }

    function getStartDateDefaultHour() {
        return isVietnameseLocale() ? 7 : 9;
    }

    function getDeadlineDefaultHour() {
        return isVietnameseLocale() ? 16 : 18;
    }

    function initQuickEditFlatpickr(target, extra) {
        var $el = (target && target.jquery) ? target : $(target);
        if (!$el.length) return;
        var run = function() {
            if (typeof $().flatpickr !== 'function') return;
            if ($el.data('flatpickr')) $el.data('flatpickr').destroy();
            var currentVal = ($el.val() || '').trim();
            $el.flatpickr(getProjectFlatpickrOptions(extra || {}));
            if (currentVal) {
                var fp = $el.data('flatpickr');
                if (fp) {
                    fp.setDate(currentVal, false, PROJECT_DATETIME_FLATPICKR_FORMAT);
                }
            }
        };
        if (typeof window.ensureFlatpickr === 'function'
            && (typeof window.flatpickr === 'undefined' || typeof $().flatpickr !== 'function')) {
            window.ensureFlatpickr().then(run).catch(function(err) {
                console.error('Failed to load Flatpickr for quick edit:', err);
            });
            return;
        }
        run();
    }

    function initProjectListFilterMonthPickers() {
        if (window.__projectListFilterMonthPickersReady) {
            return Promise.resolve();
        }
        if (window.__projectListFilterMonthPickersLoading) {
            return window.__projectListFilterMonthPickersLoading;
        }
        var boot = (typeof window.ensureFlatpickr === 'function')
            ? window.ensureFlatpickr()
            : Promise.resolve();
        window.__projectListFilterMonthPickersLoading = boot.then(function() {
            if (window.__projectListFilterMonthPickersReady) return;
            if (!window.flatpickr || typeof monthSelectPlugin === 'undefined') return;
            var monthPickerLocale = getProjectFlatpickrLocale();
            var monthAltFormat = isVietnameseLocale() ? 'm/Y' : 'Y年m月';
            var monthOpts = function() {
                return {
                    locale: monthPickerLocale,
                    plugins: [new monthSelectPlugin({
                        shorthand: true,
                        dateFormat: 'Y-m',
                        altFormat: monthAltFormat,
                    })],
                    onChange: function() {
                        // not while saved filters are being put into the form (other fields not set yet)
                        if (suppressProjectListFilterReload) return;
                        saveFiltersToLocalStorage();
                        renderActiveFilters();
                    }
                };
            };
            $('#filterYoteiMonth').flatpickr(monthOpts());
            window.__projectListFilterMonthPickersReady = true;
        }).catch(function(err) {
            delete window.__projectListFilterMonthPickersLoading;
            console.error('Failed to init project filter month pickers:', err);
            throw err;
        });
        return window.__projectListFilterMonthPickersLoading;
    }

    function bindProjectListFilterFlatpickrLazy() {
        var box = document.getElementById('projectFilterBox');
        if (box && !box.__flatpickrLazyBound) {
            box.__flatpickrLazyBound = true;
            box.addEventListener('shown.bs.collapse', function() {
                initProjectListFilterMonthPickers();
            });
            if (box.classList.contains('show')) {
                initProjectListFilterMonthPickers();
            }
        }
        $(document).off('focus.projectListFilterFp', '#filterYoteiMonth')
            .on('focus.projectListFilterFp', '#filterYoteiMonth', function() {
                initProjectListFilterMonthPickers();
            });
        // Offcanvas filter path
        var offcanvas = document.getElementById('offcanvasProjectFilter');
        if (offcanvas && !offcanvas.__flatpickrLazyBound) {
            offcanvas.__flatpickrLazyBound = true;
            offcanvas.addEventListener('shown.bs.offcanvas', function() {
                initProjectListFilterMonthPickers();
            });
        }
    }

    function toProjectDisplayMoment(value) {
        var parsed = parseProjectDateMoment(value);
        if (!parsed || !parsed.isValid()) return null;
        if (typeof moment.tz === 'function') {
            return parsed.clone().tz(getProjectDisplayTimezone());
        }
        return parsed;
    }

    function formatProjectDateOnly(momentObj) {
        if (!momentObj || !momentObj.isValid()) return '';
        return isVietnameseLocale()
            ? momentObj.format('M/D')
            : momentObj.format('M月D日');
    }

    function formatProjectTimeOnly(momentObj) {
        if (!momentObj || !momentObj.isValid()) return '';
        return momentObj.format('H:mm');
    }

    function formatProjectDateTimeInline(value) {
        var m = toProjectDisplayMoment(value);
        if (!m) return '-';
        return formatProjectDateOnly(m) + ' ' + formatProjectTimeOnly(m);
    }

    function getBranchRomaji(branchName) {
        return (window.ProjectClipboard && window.ProjectClipboard.getBranchRomaji)
            ? window.ProjectClipboard.getBranchRomaji(branchName) : '';
    }

    function formatBranchNameForDisplay(branchName) {
        var raw = String(branchName || '').trim();
        if (!raw) return '';
        if (!isVietnameseLocale()) return raw;
        if (/\([A-Za-z0-9\-\s]+\)$/.test(raw)) return raw;
        var romaji = getBranchRomaji(raw);
        return romaji ? (raw + '<br>' + romaji) : raw;
    }

    function formatCompanyNameLabel(companyName) {
        var company = String(companyName || '').trim();
        if (!company) return '';

        // Count real characters, not the characters of an entity ("A&amp;B社" is 4 characters)
        var text = Array.from(decodeHtmlForNote(company).replace(/&#0?39;/g, "'")).slice(0, 4).join('');
        var style = 'font-size: 0.65rem; vertical-align: middle;';
        if (company.indexOf('大東建託') !== -1) {
            text = '大東';
            style += ' background-color: #dc3545; color: #fff;';
        } else if (company.indexOf('東建コーポレーション') !== -1) {
            text = '東建';
            style += ' background-color: #8B4513; color: #fff;';
        } else {
            style += ' background-color: #0d6efd; color: #fff;';
        }

        return '<span class="badge me-1" style="' + style + '" title="' + escapeHtmlForNote(company) + '">' + escapeHtmlForNote(text) + '</span>';
    }

    /** Giải mã HTML (giống cột CAILYメモ), strip thẻ, rồi cắt còn maxLen ký tự cho snippet note. */
    function noteSnippetText(content, maxLen) {
        if (content == null) return { short: '', full: '' };
        var raw = String(content);
        var decoded = decodeHtmlForNote(raw);
        decoded = (decoded || '').replace(/\u00A0/g, ' ').replace(/&nbsp;/gi, ' ');
        var full = decoded.replace(/<[^>]*>/g, '').replace(/\s+/g, ' ').trim();
        var short = full.length <= (maxLen || 40) ? full : full.substring(0, maxLen || 40) + '…';
        return { short: short, full: full };
    }

    /**
     * Pack format (new): id_:_content_:_isImportant_:_isPinnedSelf[_:_v:visibility][_:_c:bgColor][_:_label]
     * (v: members / self only, absent = 全員; c: 背景色 key, absent = デフォルト)
     * Legacy: id_:_content_:_isImportant[_:_label]
     */
    function parsePackedConfirmationNote(raw) {
        var arr = String(raw || '').trim().split('_:_');
        var id = arr[0] || '';
        var content = arr.length > 1 ? arr[1] : '';
        var isImportant = arr.length > 2 ? arr[2] : '0';
        var isPinnedSelf = '0';
        var visibility = 'all';
        var bgColor = '';
        var label = '';
        if (arr.length >= 4 && (arr[3] === '0' || arr[3] === '1')) {
            isPinnedSelf = arr[3];
            var labelStart = 4;
            if (arr.length > labelStart && /^v:(members|self)$/.test(arr[labelStart])) {
                visibility = arr[labelStart].slice(2);
                labelStart++;
            }
            if (arr.length > labelStart && /^c:[a-z]+$/.test(arr[labelStart])) {
                bgColor = arr[labelStart].slice(2);
                labelStart++;
            }
            label = arr.length > labelStart ? arr.slice(labelStart).join('_:_') : '';
        } else if (arr.length > 3) {
            label = arr.slice(3).join('_:_');
        }
        return {
            id: id,
            content: content,
            isImportant: isImportant,
            isPinnedSelf: isPinnedSelf,
            visibility: visibility,
            bgColor: bgColor,
            label: label
        };
    }

    /** 背景色 class (palette: assets/css/project-notes.css) */
    function noteBgClassForList(color) {
        return /^[a-z]+$/.test(String(color || '')) ? ' note-bg-' + color : '';
    }

    /** 公開範囲 icon; nothing for 全員 */
    function buildNoteVisibilityIconHtml(visibility) {
        if (visibility === 'members') {
            return '<span class="note-visibility-icon" title="公開範囲: 案件メンバー"><i class="fa fa-users"></i></span>';
        }
        if (visibility === 'self') {
            return '<span class="note-visibility-icon" title="公開範囲: 自分のみ"><i class="fa fa-lock"></i></span>';
        }
        return '';
    }

    function getProjectListNoteLabelColor(labelName) {
        if (!labelName) return '';
        var labels = [];
        try {
            if (window.app && Array.isArray(window.app.noteLabels)) {
                labels = window.app.noteLabels;
            } else if (window.app && window.app.selectedDepartment && Array.isArray(window.app.selectedDepartment.note_labels)) {
                labels = window.app.selectedDepartment.note_labels;
            }
        } catch (e) { /* ignore */ }
        for (var i = 0; i < labels.length; i++) {
            if (labels[i] && labels[i].name === labelName && labels[i].color) {
                return String(labels[i].color);
            }
        }
        return '';
    }

    function buildNoteLabelBadgeHtml(labelName) {
        if (!labelName) return '';
        var color = getProjectListNoteLabelColor(labelName) || '#6c757d';
        var style = '--note-label-color:' + color + ';';
        return '<span class="note-label-chip me-1" style="' + style + '">' +
            '<i class="fa fa-tag note-label-chip-icon" aria-hidden="true"></i>' +
            '<span class="note-label-chip-text">' + escapeHtmlForNote(labelName) + '</span>' +
            '</span>';
    }

    /** True when note HTML has more than one visual/content line (multi <p>, <br>, etc.). */
    function noteContentHasMultipleLines(html) {
        var raw = String(html || '').trim();
        if (!raw || raw === '-') return false;
        if (/<br\s*\/?>/i.test(raw)) return true;
        if (/\n/.test(raw.replace(/<[^>]+>/g, '\n'))) return true;
        try {
            var tmp = document.createElement('div');
            tmp.innerHTML = raw;
            var blocks = tmp.querySelectorAll('p, div, li, blockquote, pre, h1, h2, h3, h4, h5, h6');
            var nonEmpty = 0;
            for (var i = 0; i < blocks.length; i++) {
                if (String(blocks[i].textContent || '').replace(/\u00A0/g, ' ').trim()) {
                    nonEmpty++;
                    if (nonEmpty > 1) return true;
                }
            }
            // Single block that itself contains a line break char
            var text = String(tmp.textContent || '');
            if (text.indexOf('\n') !== -1) {
                var lines = text.split(/\n/).filter(function(l) { return l.replace(/\s+/g, '').length; });
                if (lines.length > 1) return true;
            }
        } catch (e) { /* ignore */ }
        return false;
    }

    function buildNoteTextRowHtml(decodedHtml, prefixHtml) {
        var body = decodedHtml || '-';
        var hasMore = noteContentHasMultipleLines(body);
        return '<div class="note-text-row' + (hasMore ? ' note-has-more' : '') + '">' +
            (prefixHtml || '') +
            '<div class="note-text small ql-editor">' + body + '</div>' +
            (hasMore
                ? '<span class="note-more-lines-icon" title="複数行あり" aria-label="複数行あり"><i class="fa fa-angle-down"></i></span>'
                : '') +
            '</div>';
    }

    function buildConfirmationNoteItemHtml(parsed) {
        var decodedText = parsed.content || '';
        if (typeof decodeHtmlEntities !== 'undefined') {
            decodedText = decodeHtmlEntities(decodedText);
        } else if (decodedText.indexOf('&lt;') !== -1 || decodedText.indexOf('&gt;') !== -1 || decodedText.indexOf('&amp;') !== -1) {
            decodedText = decodedText.replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&').replace(/&quot;/g, '"');
        }
        decodedText = (decodedText || '').replace(/\u00A0/g, ' ').replace(/&nbsp;/gi, ' ');
        var isEditing = window.app && window.app.currentEditingNoteId === parsed.id;
        var labelHtml = buildNoteLabelBadgeHtml(parsed.label);
        var isImportant = parsed.isImportant == 1 || parsed.isImportant === '1';
        var isPinnedSelf = parsed.isPinnedSelf == 1 || parsed.isPinnedSelf === '1';
        var cls = 'confirmation-note-item mb-1';
        if (isEditing) cls += ' editing-note';
        if (isImportant) cls += ' important-note';
        if (isPinnedSelf) cls += ' pinned-self-note';
        cls += noteBgClassForList(parsed.bgColor);
        var pinEveryoneTitle = isImportant ? 'ピン（全員）解除' : 'ピン（全員）';
        var pinSelfTitle = isPinnedSelf ? 'ピン（自分）解除' : 'ピン（自分）';
        var boardTitle = typeof translateText === 'function' ? translateText('メモボードを全画面表示') : 'メモボードを全画面表示';
        return `
            <div class="${cls}" ${parsed.id ? `data-note-id="${parsed.id}"` : ''} data-is-important="${isImportant ? 1 : 0}" data-is-pinned-self="${isPinnedSelf ? 1 : 0}">
                <span class="note-drag-handle" title="並べ替え" aria-label="並べ替え"><i class="fa fa-grip-vertical"></i></span>
                <div class="note-main">
                    ${labelHtml ? '<div class="mb-1 note-label-row">' + labelHtml + '</div>' : ''}
                    ${buildNoteTextRowHtml(decodedText || '-', buildNoteVisibilityIconHtml(parsed.visibility))}
                </div>
                <span class="note-actions">
                    <span class="note-pin-self-icon ${isPinnedSelf ? 'is-active' : ''}" title="${pinSelfTitle}" style="cursor: pointer;">
                        <i class="fa fa-bookmark"></i>
                    </span>
                    ${parsed.visibility === 'self' ? '' : `<span class="note-pin-everyone-icon ${isImportant ? 'is-active' : ''}" title="${pinEveryoneTitle}" style="cursor: pointer;">
                        <i class="fa fa-thumb-tack"></i>
                    </span>`}
                    <span class="note-board-open-btn" role="button" tabindex="-1" title="${boardTitle}" aria-label="${boardTitle}">
                        <i class="fa fa-expand"></i>
                    </span>
                </span>
            </div>
        `;
    }

    function ensureSortableLoadedForNotes() {
        if (typeof Sortable !== 'undefined') {
            return Promise.resolve();
        }
        if (window.__sortableJsLoading) {
            return window.__sortableJsLoading;
        }
        var loader = window.AppLoader;
        if (loader && typeof loader.loadScript === 'function') {
            window.__sortableJsLoading = loader.loadScript(
                'https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js'
            ).catch(function(err) {
                delete window.__sortableJsLoading;
                throw err;
            });
            return window.__sortableJsLoading;
        }
        window.__sortableJsLoading = new Promise(function(resolve, reject) {
            var s = document.createElement('script');
            s.src = 'https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js';
            s.async = true;
            s.onload = function() { resolve(); };
            s.onerror = function() {
                delete window.__sortableJsLoading;
                reject(new Error('Failed to load Sortable'));
            };
            document.head.appendChild(s);
        });
        return window.__sortableJsLoading;
    }

    function bindConfirmationNoteSortable(el, $wrapper) {
        if (!el || typeof Sortable === 'undefined') return;
        if (el._noteSortable) return;
        el._noteSortable = Sortable.create(el, {
            handle: '.note-drag-handle',
            animation: 180,
            easing: 'cubic-bezier(0.2, 0, 0, 1)',
            ghostClass: 'note-sortable-ghost',
            chosenClass: 'note-sortable-chosen',
            dragClass: 'note-sortable-drag',
            fallbackClass: 'note-sortable-fallback',
            forceFallback: true,
            fallbackOnBody: true,
            fallbackTolerance: 0,
            delay: 0,
            delayOnTouchOnly: true,
            swapThreshold: 0.65,
            draggable: '.confirmation-note-item',
            preventOnFilter: true,
            onClone: function(evt) {
                var clone = evt.clone;
                if (!clone) return;
                // Always compact 1-line preview while dragging (avoids vertical text shift)
                clone.classList.add('note-drag-one-line');
                var actions = clone.querySelector('.note-actions');
                if (actions) actions.remove();
                var label = clone.querySelector('.note-label-row');
                if (label) label.remove();
            },
            onStart: function(evt) {
                // only this cell scrolls while sorting (index.php: .note-sorting-here)
                el.classList.add('note-sorting-here');
                document.body.classList.add('note-sorting-active');
                if (isNoteDisplayOneLine()) {
                    document.body.classList.add('project-notes-one-line');
                }
                if (window.getSelection) {
                    var sel = window.getSelection();
                    if (sel && sel.removeAllRanges) sel.removeAllRanges();
                }
                if (evt && evt.item) {
                    evt.item.classList.add('note-sortable-chosen');
                    var rect = evt.item.getBoundingClientRect();
                    // Actions are removed from the floating clone — subtract their width
                    // so text doesn't reflow / look horizontally shifted.
                    var actionsEl = evt.item.querySelector('.note-actions');
                    var actionsW = 0;
                    if (actionsEl) {
                        var acs = window.getComputedStyle(actionsEl);
                        if (acs.display !== 'none' && acs.visibility !== 'hidden') {
                            actionsW = actionsEl.getBoundingClientRect().width || 0;
                        }
                    }
                    var cloneW = Math.max(80, Math.round(rect.width - actionsW));
                    var applyCloneBox = function() {
                        var fallback = document.querySelector('.sortable-fallback, .note-sortable-fallback');
                        if (!fallback) return;
                        fallback.classList.add('note-sortable-fallback', 'note-drag-one-line');
                        fallback.style.width = cloneW + 'px';
                        fallback.style.maxWidth = cloneW + 'px';
                        fallback.style.height = '24px';
                        fallback.style.maxHeight = '24px';
                        fallback.style.minHeight = '24px';
                        fallback.style.overflow = 'hidden';
                        fallback.style.padding = '0 4px';
                        fallback.style.boxSizing = 'border-box';
                    };
                    applyCloneBox();
                    requestAnimationFrame(applyCloneBox);
                }
            },
            onEnd: function() {
                el.classList.remove('note-sorting-here');
                document.body.classList.remove('note-sorting-active');
                persistConfirmationNotesOrder($wrapper);
            }
        });
    }

    // Called for every note cell on every draw. Creating a Sortable per cell up front costs
    // hundreds of instances per draw that are never destroyed, so the cell only gets one
    // when the pointer first reaches it (pointerenter fires before pointerdown, for touch too).
    function initConfirmationNotesSortable($wrapper) {
        if (!$wrapper || !$wrapper.length) return;
        var el = $wrapper.get(0);
        if (!el || el._noteSortable || el._noteSortableLazy) return;
        el._noteSortableLazy = true;
        var activate = function() {
            el.removeEventListener('pointerenter', activate);
            el.removeEventListener('focusin', activate);
            createConfirmationNotesSortable($wrapper);
        };
        el.addEventListener('pointerenter', activate);
        el.addEventListener('focusin', activate);
    }

    function createConfirmationNotesSortable($wrapper) {
        if (!$wrapper || !$wrapper.length) return;
        var el = $wrapper.get(0);
        if (!el) return;
        if (typeof Sortable !== 'undefined') {
            bindConfirmationNoteSortable(el, $wrapper);
            return;
        }
        if (el._noteSortablePending) return;
        el._noteSortablePending = true;
        ensureSortableLoadedForNotes().then(function() {
            el._noteSortablePending = false;
            // Wrapper may have been replaced by a redraw — re-find if needed
            var live = $wrapper.closest('td').find('.confirmation-notes-wrapper').get(0) || el;
            if (live && live.isConnected) {
                bindConfirmationNoteSortable(live, $(live));
            }
        }).catch(function(err) {
            el._noteSortablePending = false;
            console.error('Failed to load Sortable for notes', err);
        });
    }

    function persistConfirmationNotesOrder($wrapper) {
        if (!$wrapper || !$wrapper.length) return;
        var $td = $wrapper.closest('td.confirmation-notes-column');
        var projectId = null;
        var $first = $wrapper.find('.confirmation-note-item').first();
        if ($first.length && projectTable) {
            var rowData = projectTable.row($first.closest('tr')).data();
            if (rowData) projectId = rowData.id;
        }
        if (!projectId) return;
        var ids = [];
        $wrapper.find('.confirmation-note-item').each(function() {
            var id = $(this).data('note-id');
            if (id) ids.push(id);
        });
        if (ids.length < 2) return;
        var noteType = $td.data('notes-type') === 'guis' ? 2 : 1;
        var formData = new FormData();
        formData.append('project_id', projectId);
        formData.append('note_ids', JSON.stringify(ids));
        formData.append('needs_confirmation', noteType);
        axios.post('/api/index.php?model=project&method=reorderNotes', formData).catch(function(err) {
            console.error('Failed to reorder notes', err);
        });
    }

    async function toggleNotePinFromList($item, mode) {
        var noteId = $item.data('note-id');
        if (!noteId) return;
        var method = mode === 'self' ? 'toggleNotePinSelf' : 'toggleNoteImportant';
        try {
            var formData = new FormData();
            formData.append('id', noteId);
            var response = await axios.post('/api/index.php?model=project&method=' + method, formData);
            if (response.data && response.data.status === 'success') {
                if (projectTable) {
                    // Only this project's row changed
                    var pinnedRow = projectTable.row($item.closest('tr')).data();
                    refreshProjectRow(pinnedRow && pinnedRow.id);
                }
            } else {
                showProjectListError('ピンの更新に失敗しました', response.data);
            }
        } catch (error) {
            console.error('Error toggling note pin:', error);
            showProjectListError('ピンの更新に失敗しました', error);
        }
    }

    function normalizeColumnVisibilityBool(value, fallback) {
        if (value === true || value === 1 || value === '1' || value === 'true') return true;
        if (value === false || value === 0 || value === '0' || value === 'false') return false;
        return !!fallback;
    }

    function parseColumnVisibilityStorage(raw) {
        if (!raw) return {};
        try {
            var parsed = JSON.parse(raw);
            if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) return {};
            if (parsed.visibility && typeof parsed.visibility === 'object' && !Array.isArray(parsed.visibility)) {
                return parsed.visibility;
            }
            return parsed;
        } catch (e) {
            return {};
        }
    }

    function sanitizeColumnVisibilityForStorage(visibility, customColDefs) {
        var defaults = getDefaultColumnVisibility(customColDefs);
        var out = {};
        Object.keys(defaults).forEach(function(key) {
            out[key] = normalizeColumnVisibilityBool(
                visibility && visibility[key] !== undefined ? visibility[key] : defaults[key],
                defaults[key]
            );
        });
        return out;
    }

    // Visibility is stored per department, like column order and widths. With one shared
    // entry, every table init rewrote it with only the current department's columns, so a
    // custom column hidden in department B was visible again after a visit to department A.
    function getColumnVisibilityStorageKey() {
        var departmentId = getActiveProjectListDepartmentId();
        return departmentId ? COLUMN_VISIBILITY_KEY + '_' + String(departmentId) : COLUMN_VISIBILITY_KEY;
    }

    /** This department's entry, or the old shared entry until the department has its own. */
    function readColumnVisibilityStorageRaw() {
        try {
            var own = localStorage.getItem(getColumnVisibilityStorageKey());
            return own !== null ? own : localStorage.getItem(COLUMN_VISIBILITY_KEY);
        } catch (e) {
            return null;
        }
    }

    function saveColumnVisibilityToLocalStorage(visibility, customColDefs) {
        var customDefs = customColDefs || customFieldColumnDefinitions || [];
        var sanitized = sanitizeColumnVisibilityForStorage(visibility, customDefs);
        // Keep choices for columns that are not available right now (permission, tab state)
        var merged = Object.assign({}, parseColumnVisibilityStorage(readColumnVisibilityStorageRaw()), sanitized);
        localStorage.setItem(getColumnVisibilityStorageKey(), JSON.stringify({
            version: COLUMN_VISIBILITY_STORAGE_VERSION,
            visibility: merged
        }));
    }

    function loadColumnVisibilityFromLocalStorage(customColDefs) {
        const savedRaw = parseColumnVisibilityStorage(readColumnVisibilityStorageRaw());
        const saved = {};
        Object.keys(savedRaw || {}).forEach(function(key) {
            saved[migrateNamedDefaultTaskColumnKey(key)] = savedRaw[key];
        });
        const defaults = getDefaultColumnVisibility(customColDefs);
        const visibility = {};
        Object.keys(defaults).forEach(function(key) {
            visibility[key] = saved[key] !== undefined
                ? normalizeColumnVisibilityBool(saved[key], defaults[key])
                : defaults[key];
        });
        return visibility;
    }

    function reconcileColumnVisibilityWithTable(table, visibility, customColDefs) {
        if (!table || !$.fn.DataTable.isDataTable('#projectTable')) {
            return visibility || {};
        }
        var customDefs = customColDefs || customFieldColumnDefinitions || [];
        var defaults = getDefaultColumnVisibility(customDefs);
        var out = Object.assign({}, visibility || {});
        Object.keys(defaults).forEach(function(key) {
            if (isProjectColumnUnavailable(key)) {
                out[key] = false;
                return;
            }
            if (isProjectDirectorColumn(key) && !canViewProjectDirectorColumns()) {
                out[key] = false;
                return;
            }
            var dtIndex = getDataTableColumnIndexByKey(key, customDefs);
            if (dtIndex === null) {
                out[key] = false;
                return;
            }
            try {
                out[key] = !!table.column(dtIndex).visible();
            } catch (e) {
                out[key] = false;
            }
        });
        return out;
    }

    function syncAvailableColumnsFromVisibility(customColDefs, departmentId, visibility) {
        if (!window.app) return;
        window.app.availableColumns = buildAvailableColumnsList(customColDefs, departmentId, visibility);
        scheduleColumnVisibilityMenuI18n();
    }

    function migrateColumnVisibilityStorageIfNeeded(customColDefs) {
        try {
            var raw = readColumnVisibilityStorageRaw();
            if (!raw) return;
            var parsed = JSON.parse(raw);
            var needsMigration = !parsed
                || typeof parsed !== 'object'
                || Array.isArray(parsed)
                || !parsed.version
                || parsed.version < COLUMN_VISIBILITY_STORAGE_VERSION;
            if (!needsMigration) return;
            var saved = parseColumnVisibilityStorage(raw);
            var defaults = getDefaultColumnVisibility(customColDefs);
            var visibility = {};
            Object.keys(saved).forEach(function(key) {
                visibility[key] = normalizeColumnVisibilityBool(saved[key], defaults[key]);
            });
            Object.keys(defaults).forEach(function(key) {
                if (visibility[key] === undefined) {
                    visibility[key] = defaults[key];
                }
            });
            saveColumnVisibilityToLocalStorage(visibility, customColDefs);
        } catch (e) { /* ignore */ }
    }

    function getDefaultColumnVisibility(customColDefs) {
        const visibility = {};
        COLUMN_DEFINITIONS.forEach(col => {
            if (isProjectColumnUnavailable(col.key)) return;
            if (isProjectDirectorColumn(col.key) && !canViewProjectDirectorColumns()) return;
            visibility[col.key] = col.defaultVisible;
        });
        (customColDefs || []).forEach(col => {
            visibility[col.key] = col.defaultVisible !== undefined ? col.defaultVisible : false;
        });
        (namedDefaultTaskColumnDefinitions || []).forEach(function(col) {
            visibility[col.key] = col.defaultVisible !== undefined ? col.defaultVisible : true;
        });
        var deptDef = getDepartmentColumnDefaults(getActiveProjectListDepartmentId());
        if (deptDef && deptDef.visibility && typeof deptDef.visibility === 'object') {
            Object.keys(deptDef.visibility).forEach(function(key) {
                var migratedKey = migrateNamedDefaultTaskColumnKey(key);
                if (visibility[migratedKey] === undefined && visibility[key] === undefined) return;
                if (isProjectColumnUnavailable(migratedKey)) return;
                if (isProjectDirectorColumn(migratedKey) && !canViewProjectDirectorColumns()) return;
                visibility[migratedKey] = normalizeColumnVisibilityBool(
                    deptDef.visibility[key],
                    visibility[migratedKey] !== undefined ? visibility[migratedKey] : true
                );
            });
        }
        if (isCailyBranchUser() && !canViewEndDateColumn()) {
            visibility.end_date = false;
            visibility.guis_nouki = false;
        }
        return visibility;
    }
    
    // Index cột trong DataTable theo columns.name (ổn định khi ColReorder đổi thứ tự)
    function getDataTableColumnIndexByKey(columnKey, customColDefs) {
        var dt = projectTable;
        if (!dt || typeof $.fn.DataTable === 'undefined' || !$.fn.DataTable.isDataTable('#projectTable')) {
            return null;
        }
        try {
            var col = dt.column(columnKey + ':name');
            var idx = col.index();
            return typeof idx === 'number' ? idx : null;
        } catch (e) {
            return null;
        }
    }

    function applyColumnVisibility(table, visibility, customColDefs) {
        if (!table || !$.fn.DataTable.isDataTable('#projectTable')) {
            return visibility || {};
        }
        const customDefs = customColDefs || customFieldColumnDefinitions || [];
        COLUMN_DEFINITIONS.forEach(col => {
            // 省エネ tab: these columns exist in the table but must stay hidden whatever was saved
            if (isColumnHiddenForEnergyDepartment(col.key)) {
                const hiddenIdx = getDataTableColumnIndexByKey(col.key, customDefs);
                if (hiddenIdx !== null) {
                    table.column(hiddenIdx).visible(false, false);
                }
                return;
            }
            if (isProjectColumnUnavailable(col.key)) return;
            if (isProjectDirectorColumn(col.key) && !canViewProjectDirectorColumns()) return;
            const isVisible = normalizeColumnVisibilityBool(visibility[col.key], col.defaultVisible !== false);
            const dtIndex = getDataTableColumnIndexByKey(col.key, customDefs);
            if (dtIndex !== null) {
                table.column(dtIndex).visible(isVisible, false);
            }
        });
        customDefs.forEach((col) => {
            const isVisible = normalizeColumnVisibilityBool(visibility[col.key], col.defaultVisible !== false);
            const dtIndex = getDataTableColumnIndexByKey(col.key, customDefs);
            if (dtIndex !== null) {
                table.column(dtIndex).visible(isVisible, false);
            }
        });
        (namedDefaultTaskColumnDefinitions || []).forEach(function(col) {
            const isVisible = normalizeColumnVisibilityBool(visibility[col.key], col.defaultVisible !== false);
            const dtIndex = getDataTableColumnIndexByKey(col.key, customDefs);
            if (dtIndex !== null) {
                table.column(dtIndex).visible(isVisible, false);
            }
        });
        // Drop temp-hide for columns already off in 列の表示 prefs
        Object.keys(projectListTempHiddenKeys).forEach(function(key) {
            if (!normalizeColumnVisibilityBool(visibility[key], true)) {
                delete projectListTempHiddenKeys[key];
            }
        });
        // columns.adjust() only — .draw() on serverSide re-fetches identical list data
        table.columns.adjust();
        // Reconcile prefs from DT before session temp-hides are re-applied
        var reconciled = reconcileColumnVisibilityWithTable(table, visibility, customDefs);
        var depId = window.app && window.app.selectedDepartment && window.app.selectedDepartment.id;
        syncAvailableColumnsFromVisibility(customDefs, depId, reconciled);
        applyProjectListTemporaryHiddenColumns(table);
        return reconciled;
    }

    // Custom field columns (built when table is initialized for selected department)
    var customFieldColumnDefinitions = [];
    // Map base custom field label -> array of status fields ({ label, type, options })
    var customFieldStatusMap = {};

    function customFieldKey(label) {
        // Fullwidth ASCII (Ｐ/Ｅ…) → halfwidth để tránh trùng key (vd: Ｐ担当 vs Ｅ担当)
        var normalized = String(label).replace(/[\uFF01-\uFF5E]/g, function(ch) {
            return String.fromCharCode(ch.charCodeAt(0) - 0xFEE0);
        });
        return 'custom_' + normalized.replace(/\s+/g, '_').replace(/[^\w\u3040-\u309F\u30A0-\u30FF\u4E00-\u9FAF]/g, '_');
    }

    // Renderers ask for several labels per custom column per row; parse each row's
    // custom_fields JSON once and keep a label -> value map for as long as the row object lives.
    var customFieldValueMapCache = typeof WeakMap !== 'undefined' ? new WeakMap() : null;
    function getCustomFieldValueMapForRow(row) {
        var source = row.custom_fields;
        var cached = customFieldValueMapCache ? customFieldValueMapCache.get(row) : null;
        if (cached && cached.source === source) return cached.map;
        var raw = source;
        if (typeof raw === 'string' && raw.indexOf('&quot;') !== -1) {
            raw = raw.replace(/&quot;/g, '"');
        }
        var arr = [];
        try {
            arr = typeof raw === 'string' ? JSON.parse(raw) : raw;
        } catch (e) {
            arr = [];
        }
        var map = Object.create(null);
        if (Array.isArray(arr)) {
            arr.forEach(function (f) {
                if (!f || !f.label) return;
                var key = String(f.label).trim();
                // First field with a label wins, like the Array.find this replaces
                if (!(key in map)) map[key] = f.value;
            });
        }
        if (customFieldValueMapCache) customFieldValueMapCache.set(row, { source: source, map: map });
        return map;
    }
    function getCustomFieldValueFromRow(row, label) {
        if (!row || !row.custom_fields) return '';
        var value = getCustomFieldValueMapForRow(row)[String(label).trim()];
        return value !== undefined ? value : '';
    }

    function formatCustomFieldForList(value, type, options, row, label) {
        if (value === undefined || value === null || String(value).trim() === '') return '<span class="text-muted">-</span>';
        var v = String(value).trim();
        var todoAttrs = (typeof getTodoDataAttrs === 'function' && row ? getTodoDataAttrs(row, label) : '');
        if (type === 'datetime') {
            var rawEsc = v.replace(/\//g, '-').replace(/"/g, '&quot;').replace(/</g, '&lt;');
            var attrs = ' data-time="' + rawEsc + '"' + todoAttrs;
            if (typeof window.formatVietnamTimeTooltip === 'function') {
                var vnTip = window.formatVietnamTimeTooltip(v);
                if (vnTip) attrs += ' data-bs-toggle="tooltip" data-bs-title="' + vnTip.replace(/"/g, '&quot;') + '"';
            }
            if (typeof moment !== 'undefined') {
                var m = toProjectDisplayMoment(v);
                if (!m) {
                    if (typeof window.formatDateTime === 'function') return '<span class="small text-nowrap"' + attrs + '>' + window.formatDateTime(v) + '</span>';
                    return '<span class="small text-nowrap"' + attrs + '>' + v + '</span>';
                }
                var displayStr = formatDateTimeWithLineBreak(v);
                var now = typeof moment.tz === 'function'
                    ? moment.tz(getProjectDisplayTimezone())
                    : moment();
                var isToday = m.isSame(now, 'day');
                var isOverdue = m.isBefore(now);
                
                // Kiểm tra xem có trường trạng thái kèm theo chứa '送信済み' hay không (đã gửi)
                var hasSentStatus = false;
                if (typeof customFieldStatusMap !== 'undefined' && customFieldStatusMap[label] && row) {
                    var statusDefs = customFieldStatusMap[label] || [];
                    for (var i = 0; i < statusDefs.length; i++) {
                        var sf = statusDefs[i];
                        var sv = getCustomFieldValueFromRow(row, sf.label);
                        if (sv && String(sv).indexOf('送信済み') !== -1) {
                            hasSentStatus = true;
                            break;
                        }
                    }
                }
                
                var badgeHtml = '';
                if (isToday) {
                    var todayText = (typeof translateText === 'function' ? translateText('本日') : '本日');
                    badgeHtml = '<span class="badge bg-label-primary mt-1 ' + REMOVE_FOR_EXCEL_CLASS + '" style="font-size: 0.7rem; padding: 0.2rem 0.4rem;">' + todayText + '</span>';
                }
                if (isOverdue && !hasSentStatus && !shouldSkipProjectDeadlineBadge(row && row.status, isProjectNoukiDelivered(row))) {
                    var lateText = (typeof translateText === 'function' ? translateText('遅れ') : '遅れ');
                    badgeHtml += '<span class="badge bg-label-danger mt-1 ' + REMOVE_FOR_EXCEL_CLASS + '" style="font-size: 0.7rem; padding: 0.2rem 0.4rem;">' + lateText + '</span>';
                }
                
                if (badgeHtml) {
                    return '<div class="d-flex flex-column">' +
                        '<span class="small"' + attrs + '>' + displayStr + '</span>' +
                        badgeHtml +
                    '</div>';
                }
                return '<span class="small"' + attrs + '>' + displayStr + '</span>';
            }
            if (typeof window.formatDateTime === 'function') return '<span class="small text-nowrap"' + attrs + '>' + window.formatDateTime(v) + '</span>';
            return '<span class="small text-nowrap"' + attrs + '>' + v + '</span>';
        }
        if (type === 'checkbox' || type === 'checkbox_select_all' || type === 'radio' || type === 'select') {
            var isStatusCompanionField = label && String(label).trim().endsWith('状況');
            var excelSkipClass = isStatusCompanionField ? (' ' + REMOVE_FOR_EXCEL_CLASS) : '';
            var badgeItems = (type === 'checkbox' || type === 'checkbox_select_all')
                ? String(v).split(',').map(function(s) { return s.trim(); }).filter(Boolean)
                : [String(v).trim()].filter(Boolean);
            if (!badgeItems.length) return '';
            return badgeItems.map(function(item) {
                var badgeClass = 'bg-label-secondary';
                if (item.indexOf('問題') !== -1 || item.indexOf('エラー') !== -1) {
                    badgeClass = 'bg-label-danger';
                } else if (item.indexOf('済み') !== -1) {
                    badgeClass = 'bg-label-success';
                }
                var text = typeof translateText === 'function' ? translateText(escapeHtmlForNote(item)) : escapeHtmlForNote(item);
                return '<span class="badge ' + badgeClass + ' small me-1' + excelSkipClass + '">' + text + '</span>';
            }).join('');
        }
        if (type === 'textarea' || type === 'text') {
            var short = v.length > 40 ? v.substring(0, 40) + '...' : v;
            return '<span data-bs-toggle="tooltip" data-bs-title="' + escapeHtmlForNote(v) + '" class="small" style="white-space: pre-wrap; width: 100px; max-width: 100%; display: block;">' + escapeHtmlForNote(short) + '</span>';
        }
        // Text field: nếu giống ngày (yyyy/m/d, m/d, yyyy/mm/dd hoặc có thời gian) thì format
        if (typeof moment !== 'undefined') {
            var m = toProjectDisplayMoment(v);
            if (m) {
                var serverMoment = parseProjectDateMoment(v);
                var timeStr = serverMoment && serverMoment.isValid()
                    ? serverMoment.format('YYYY/M/D H:mm')
                    : v;
                var vnTip = (typeof window.formatVietnamTimeTooltip === 'function') ? window.formatVietnamTimeTooltip(timeStr) : '';
                var attrs = ' data-time="' + String(timeStr).replace(/"/g, '&quot;') + '"' + todoAttrs;
                if (vnTip) attrs += ' data-bs-toggle="tooltip" data-bs-title="' + vnTip.replace(/"/g, '&quot;') + '"';
                return '<span class="text-nowrap small"' + attrs + '>' + formatProjectDateOnly(m) + '</span>';
            }
        }
        return '<span class="text-break small">' + escapeHtmlForNote(v) + '</span>';
    }

    function normalizeFilterKeyword(value) {
        if (value === undefined || value === null) {
            return '';
        }
        return String(value).trim();
    }

    function parseFilterTeamValue(raw) {
        if (raw === undefined || raw === null || raw === '') {
            return [];
        }
        if (Array.isArray(raw)) {
            return raw.map(String).filter(Boolean);
        }
        return String(raw).split(',').map(function(s) { return s.trim(); }).filter(Boolean);
    }

    function getFilterTeamValue() {
        const $el = $('#filterTeam');
        if (!$el.length) {
            return [];
        }
        return parseFilterTeamValue($el.val());
    }

    function formatFilterTeamForApi(teamIds) {
        const ids = parseFilterTeamValue(teamIds);
        return ids.length ? ids.join(',') : '';
    }

    function parseFilterCompanyValue(raw) {
        if (raw === undefined || raw === null || raw === '') {
            return [];
        }
        if (Array.isArray(raw)) {
            return raw.map(String).map(function(s) { return s.trim(); }).filter(Boolean);
        }
        return String(raw).split(',').map(function(s) { return s.trim(); }).filter(Boolean);
    }

    function getFilterCompanyValue() {
        const $el = $('#filterCompany');
        if (!$el.length) {
            return [];
        }
        return parseFilterCompanyValue($el.val());
    }

    function formatFilterCompanyForApi(companyKeys) {
        const keys = parseFilterCompanyValue(companyKeys);
        return keys.length ? keys.join(',') : '';
    }

    function initFilterCompanySelect2() {
        const $el = $('#filterCompany');
        if (!$el.length) {
            return;
        }
        if ($el.data('select2')) {
            $el.select2('destroy');
        }
        // 大東 / 東建 / 他社, or any typed text (matched as part of the company name).
        // A comma separates values (the API joins them with commas), so it cannot be part of one.
        $el.select2({
            placeholder: translateText('会社'),
            allowClear: true,
            width: '100%',
            dropdownAutoWidth: true,
            closeOnSelect: false,
            tags: true,
            tokenSeparators: [',', '、'],
            createTag: function(params) {
                var term = String(params.term || '').replace(/[,、]/g, '').trim().slice(0, 100);
                if (!term) return null;
                return { id: term, text: term, newTag: true };
            }
        });
    }

    /** Select the given 会社 values, adding an option for each typed (non-preset) value. */
    function setFilterCompanySelectValue(values) {
        var $el = $('#filterCompany');
        if (!$el.length) return;
        var list = parseFilterCompanyValue(values);
        list.forEach(function(v) {
            var exists = $el.find('option').filter(function() { return this.value === v; }).length > 0;
            if (!exists) $el.append(new Option(v, v, false, false));
        });
        $el.val(list.length ? list : null).trigger('change');
    }

    function getFilterCompanyLabel(key) {
        if (key === 'daito') return '大東';
        if (key === 'token') return '東建';
        if (key === 'other') return '他社';
        return key;
    }

    function syncFilterTeamSelect2Value($el, teamIds) {
        const ids = parseFilterTeamValue(teamIds);
        $el.val(ids.length ? ids : null).trigger('change');
    }

    function bindFilterTeamSelect2Events($el) {
        $el.off('select2:open.filterTeam').on('select2:open.filterTeam', function() {
            setTimeout(function() {
                const searchField = document.querySelector('.select2-container--open .select2-search__field');
                if (!searchField) {
                    return;
                }
                searchField.value = '';
                searchField.dispatchEvent(new Event('input', { bubbles: true }));
            }, 0);
        });
    }

    /**
     * 担当者 filter (member or manager of the project, any of the selected users): options are the
     * selected department's users, loaded after the first list request, so until then the saved /
     * restored value is kept here.
     */
    var filterAssigneePending = [];
    var lastRequestedFilterAssignee = '';
    function parseFilterAssigneeValue(raw) {
        return (Array.isArray(raw) ? raw : String(raw == null ? '' : raw).split(','))
            .map(function(s) { return String(s).trim(); }).filter(Boolean);
    }
    function formatFilterAssigneeForApi(userIds) {
        return parseFilterAssigneeValue(userIds).join(',');
    }
    function getFilterAssigneeValue() {
        var $el = $('#filterAssignee');
        if (!$el.length) return [];
        if (!$el.data('ready')) return filterAssigneePending.slice();
        return parseFilterAssigneeValue($el.val());
    }
    function setFilterAssigneeValue(value) {
        var ids = parseFilterAssigneeValue(value);
        var $el = $('#filterAssignee');
        if (!$el.data('ready')) {
            filterAssigneePending = ids;
            return;
        }
        // change.select2 redraws the box only; the filter form's own change handlers do not run
        $el.val(ids).trigger('change.select2');
    }
    /** The options belong to another department: keep restored values pending until its users are loaded. */
    function markFilterAssigneeOptionsStale() {
        filterAssigneePending = [];
        $('#filterAssignee').data('ready', false);
    }
    function getFilterAssigneeLabel(id) {
        var users = (window.app && Array.isArray(window.app.users)) ? window.app.users : [];
        var u = users.find(function(x) { return String(x.id) === id; });
        return u ? String(u.user_name || u.user_id || id) : id;
    }
    /** Rebuild the options for the department's users; saved users not in it are dropped. */
    function refreshFilterAssigneeSelect(users) {
        var $el = $('#filterAssignee');
        if (!$el.length) return;
        var want = getFilterAssigneeValue();
        if ($el.data('select2')) {
            $el.select2('destroy');
        }
        $el.empty();
        (users || []).forEach(function(u) {
            if (u == null || u.id == null) return;
            var id = String(u.id);
            $el.append(new Option(String(u.user_name || u.user_id || id), id, false, false));
        });
        $el.select2({
            placeholder: translateText('すべて'),
            allowClear: true,
            width: '100%',
            dropdownAutoWidth: true,
            closeOnSelect: false,
            language: {
                noResults: function() { return translateText('検索結果がありません'); }
            }
        });
        bindFilterTeamSelect2Events($el);
        $el.data('ready', true);
        filterAssigneePending = [];
        setFilterAssigneeValue(want);
        var now = getFilterAssigneeValue();
        if (now.length !== want.length) {
            saveFiltersToLocalStorage();
        }
        renderActiveFilters();
        // the list was requested with a user who is not in this department: request it again
        // (compared as sets: the select returns its values in option order)
        if (projectTable && now.slice().sort().join(',') !== lastRequestedFilterAssignee.split(',').sort().join(',')) {
            reloadProjectTable(true);
        }
    }

    function refreshFilterTeamSelect(teams) {
        const $el = $('#filterTeam');
        if (!$el.length) {
            return;
        }
        let filters = {};
        try {
            filters = JSON.parse(localStorage.getItem(FILTER_STORAGE_KEY) || '{}');
        } catch (e) {
            filters = {};
        }
        const teamIdSet = { none: true };
        (teams || []).forEach(function(team) {
            if (team.id != null) {
                teamIdSet[String(team.id)] = true;
            }
        });
        const rawSaved = parseFilterTeamValue(filters.filterTeam);
        const saved = rawSaved.filter(function(id) {
            return teamIdSet[id];
        });
        if (rawSaved.length !== saved.length) {
            try {
                const stored = JSON.parse(localStorage.getItem(FILTER_STORAGE_KEY) || '{}');
                stored.filterTeam = saved;
                localStorage.setItem(FILTER_STORAGE_KEY, JSON.stringify(stored));
            } catch (e) {}
        }
        if ($el.data('select2')) {
            $el.select2('destroy');
        }
        $el.empty();
        $el.append(new Option(translateText('未割り当て'), 'none', false, saved.indexOf('none') !== -1));
        (teams || []).forEach(function(team) {
            if (team.id != null) {
                const id = String(team.id);
                const name = team.name || id;
                $el.append(new Option(name, id, false, saved.indexOf(id) !== -1));
            }
        });
        $el.select2({
            placeholder: translateText('すべて'),
            allowClear: true,
            width: '100%',
            dropdownAutoWidth: true,
            closeOnSelect: false,
            language: {
                noResults: function() {
                    return typeof translateText === 'function' ? translateText('検索結果がありません') : '検索結果がありません';
                }
            }
        });
        bindFilterTeamSelect2Events($el);
        // Rebuilding options must not re-fetch project/list (select2 change → filter debounce)
        suppressProjectListFilterReload = true;
        try {
            syncFilterTeamSelect2Value($el, saved);
        } finally {
            armProjectListFilterReloadSuppress(600);
        }
    }

    var PROJECT_LIST_FILTER_RESET_GROUPS = [
        { id: 'date', labelKey: '日付' },
        { id: 'project', labelKey: '案件' },
        { id: 'org', labelKey: '組織' },
        { id: 'status', labelKey: '状態' }
    ];

    var PROJECT_LIST_SORT_FILTER_KEYS = ['sortByStatus', 'listSortColumn', 'listSortDir'];

    var PROJECT_LIST_FILTER_REGISTRY = [
        { key: 'filterDateField', labelKey: '日付検索（項目）', group: 'date', defaultValue: '' },
        { key: 'filterDateFrom', labelKey: '日付検索（開始）', group: 'date', defaultValue: '' },
        { key: 'filterDateTo', labelKey: '日付検索（終了）', group: 'date', defaultValue: '' },
        { key: 'filterYoteiMonth', labelKey: '予定工程', group: 'date', defaultValue: '' },
        { key: 'filterBusinessDocumentStatus', labelKey: '見積・請求状況', group: 'project', defaultValue: '', directorOnly: true },
        { key: 'filterDeliveryStatus', labelKey: '納品状況', group: 'project', defaultValue: '' },
        { key: 'filterPriority', labelKey: '優先度', group: 'project', defaultValue: '' },
        { key: 'filterProgress', labelKey: '進捗率', group: 'project', defaultValue: '' },
        { key: 'filterTimeLeft', labelKey: '残り時間', group: 'project', defaultValue: '' },
        { key: 'filterProjectOrderType', labelKey: '受注形態', group: 'project', defaultValue: '' },
        { key: 'filterTantou', labelKey: '担当', group: 'project', defaultValue: '' },
        { key: 'filterKeyword', labelKey: 'キーワード', group: 'project', defaultValue: '' },
        { key: 'filterProjectId', labelKey: '案件ID', group: 'project', defaultValue: '' },
        { key: 'filterNoDates', labelKey: '開始日・期限日未設定', group: 'project', defaultValue: 0 },
        { key: 'filterTeam', labelKey: 'チーム', group: 'org', defaultValue: [] },
        { key: 'filterAssignee', labelKey: '担当者', group: 'org', defaultValue: [] },
        { key: 'filterCompany', labelKey: '会社', group: 'org', defaultValue: [] },
        { key: 'statusKeys', labelKey: '案件状況', group: 'status', defaultValue: [], defaultKept: true },
        { key: 'showInactive', labelKey: '完了・中止案件等も表示', group: 'status', defaultValue: 0 },
        { key: 'keepFiltersWithKeyword', labelKey: 'キーワード時も条件維持', group: 'status', defaultValue: 1 },
        { key: 'myProjects', labelKey: '私の案件', group: 'status', defaultValue: 0 },
        { key: 'favorites_only', labelKey: 'お気に入りのみ', group: 'status', defaultValue: 0 }
    ];

    function getProjectListFilterRegistryDef(key) {
        return PROJECT_LIST_FILTER_REGISTRY.find(function(def) { return def.key === key; }) || null;
    }

    function cloneProjectListFilterValue(value) {
        if (Array.isArray(value)) {
            return value.slice();
        }
        return value;
    }

    function getDefaultProjectListFilterValues() {
        var defaults = {};
        PROJECT_LIST_FILTER_REGISTRY.forEach(function(def) {
            defaults[def.key] = cloneProjectListFilterValue(def.defaultValue);
        });
        return defaults;
    }

    /**
     * Each department keeps its own filters (the keys of PROJECT_LIST_FILTER_REGISTRY).
     * FILTER_STORAGE_KEY always holds the set of the department it names in department_id; the
     * other departments' sets wait in FILTER_BY_DEPARTMENT_STORAGE_KEY. Sort settings stay shared.
     * Returns true when the active set was swapped (the UI must then be reloaded from storage).
     */
    function switchProjectListFiltersToDepartment(departmentId) {
        var newId = parseInt(departmentId, 10);
        if (!newId || newId <= 0) return false;
        var active = {};
        var byDepartment = {};
        try { active = JSON.parse(localStorage.getItem(FILTER_STORAGE_KEY) || '{}') || {}; } catch (e) { active = {}; }
        try { byDepartment = JSON.parse(localStorage.getItem(FILTER_BY_DEPARTMENT_STORAGE_KEY) || '{}') || {}; } catch (e) { byDepartment = {}; }
        var activeId = parseInt(active.department_id, 10) || 0;
        if (activeId === newId) return false;
        if (!activeId) {
            // legacy set saved before filters were per department: it belongs to this department
            active.department_id = newId;
            try { localStorage.setItem(FILTER_STORAGE_KEY, JSON.stringify(active)); } catch (e) {}
            return false;
        }
        var ownKeys = PROJECT_LIST_FILTER_REGISTRY.map(function(def) { return def.key; });
        var outgoing = {};
        ownKeys.forEach(function(key) {
            if (active[key] !== undefined) outgoing[key] = cloneProjectListFilterValue(active[key]);
        });
        byDepartment[activeId] = outgoing;
        var saved = byDepartment[newId] && typeof byDepartment[newId] === 'object' ? byDepartment[newId] : {};
        var next = Object.assign({}, active, getDefaultProjectListFilterValues(), saved, { department_id: newId });
        delete next.statusKey;
        try {
            localStorage.setItem(FILTER_BY_DEPARTMENT_STORAGE_KEY, JSON.stringify(byDepartment));
            localStorage.setItem(FILTER_STORAGE_KEY, JSON.stringify(next));
        } catch (e) {
            console.warn('Failed to switch project list filters to department', e);
            return false;
        }
        return true;
    }

    function isProjectListFilterResetItemVisible(def) {
        if (!def) return false;
        if (def.directorOnly && !canViewProjectDirectorColumns()) {
            return false;
        }
        return true;
    }

    function getVisibleProjectListFilterResetItems() {
        return PROJECT_LIST_FILTER_REGISTRY.filter(isProjectListFilterResetItemVisible);
    }

    function migrateProjectListFilterResetPrefs(prefs) {
        prefs = prefs && typeof prefs === 'object' ? prefs : {};
        // Legacy month / 本日 filters → 日付検索 keep-on-reset prefs (always)
        if (prefs.filterStartMonth || prefs.filterEndMonth
            || prefs.filterEstimateMonth || prefs.filterInvoiceMonth
            || prefs.filterToday) {
            prefs.filterDateField = true;
            prefs.filterDateFrom = true;
            prefs.filterDateTo = true;
            delete prefs.filterStartMonth;
            delete prefs.filterEndMonth;
            delete prefs.filterEstimateMonth;
            delete prefs.filterInvoiceMonth;
            delete prefs.filterToday;
        }
        if (prefs._migrated) {
            return prefs;
        }
        try {
            if (localStorage.getItem(KEEP_TEAM_ON_RESET_KEY) === '1') {
                prefs.filterTeam = true;
            }
            if (localStorage.getItem(KEEP_COMPANY_ON_RESET_KEY) === '1') {
                prefs.filterCompany = true;
            }
        } catch (e) {}
        prefs._migrated = true;
        return prefs;
    }

    function sanitizeProjectListFilterResetPrefs(prefs) {
        prefs = prefs && typeof prefs === 'object' ? prefs : {};
        PROJECT_LIST_SORT_FILTER_KEYS.forEach(function(key) {
            delete prefs[key];
        });
        delete prefs.filterStartMonth;
        delete prefs.filterEndMonth;
        delete prefs.filterEstimateMonth;
        delete prefs.filterInvoiceMonth;
        delete prefs.filterToday;
        return prefs;
    }

    function loadProjectListFilterResetPrefs() {
        var prefs = {};
        try {
            prefs = JSON.parse(localStorage.getItem(FILTER_RESET_PREFS_KEY) || '{}');
        } catch (e) {
            prefs = {};
        }
        return sanitizeProjectListFilterResetPrefs(migrateProjectListFilterResetPrefs(prefs));
    }

    function saveProjectListFilterResetPrefs(prefs) {
        try {
            localStorage.setItem(
                FILTER_RESET_PREFS_KEY,
                JSON.stringify(sanitizeProjectListFilterResetPrefs(migrateProjectListFilterResetPrefs(prefs || {})))
            );
        } catch (e) {
            console.warn('Failed to save filter reset prefs', e);
        }
    }

    function isProjectListFilterKeptOnReset(key) {
        var prefs = loadProjectListFilterResetPrefs();
        if (Object.prototype.hasOwnProperty.call(prefs, key)) {
            return !!prefs[key];
        }
        var def = getProjectListFilterRegistryDef(key);
        return !!(def && def.defaultKept);
    }

    function setProjectListFilterKeptOnReset(key, kept) {
        if (PROJECT_LIST_SORT_FILTER_KEYS.indexOf(key) >= 0) {
            return;
        }
        var prefs = loadProjectListFilterResetPrefs();
        var def = getProjectListFilterRegistryDef(key);
        if (kept) {
            prefs[key] = true;
        } else if (def && def.defaultKept) {
            // Explicit opt-out so defaultKept does not re-enable after 「すべて解除」
            prefs[key] = false;
        } else {
            delete prefs[key];
        }
        saveProjectListFilterResetPrefs(prefs);
    }

    function applyMonthFilterInputToUi(selector, value) {
        var $el = $(selector);
        if (!$el.length) return;
        var v = value || '';
        $el.val(v);
        var fp = $el.data('flatpickr') || ($el[0] && $el[0]._flatpickr);
        if (fp) {
            if (v) {
                fp.setDate(v, false);
            } else {
                fp.clear();
            }
        }
    }

    function applyProjectListFiltersToUi(filters) {
        filters = filters || {};
        if (filters.filterYoteiMonth !== undefined) applyMonthFilterInputToUi('#filterYoteiMonth', filters.filterYoteiMonth);
        if (filters.filterDeliveryStatus !== undefined) $('#filterDeliveryStatus').val(filters.filterDeliveryStatus);
        if (filters.filterBusinessDocumentStatus !== undefined) {
            $('#filterBusinessDocumentStatus').val(normalizeBusinessDocumentStatusFilterValue(filters.filterBusinessDocumentStatus));
        }
        if (filters.filterPriority !== undefined) $('#filterPriority').val(filters.filterPriority);
        if (filters.filterProgress !== undefined) $('#filterProgress').val(filters.filterProgress);
        if (filters.filterTimeLeft !== undefined) $('#filterTimeLeft').val(filters.filterTimeLeft);
        if (filters.filterDateField !== undefined || filters.filterDateFrom !== undefined || filters.filterDateTo !== undefined
            || filters.filterToday !== undefined
            || filters.filterStartMonth !== undefined || filters.filterEndMonth !== undefined
            || filters.filterEstimateMonth !== undefined || filters.filterInvoiceMonth !== undefined) {
            var df = filters.filterDateField;
            var dFrom = filters.filterDateFrom;
            var dTo = filters.filterDateTo;
            if ((!df || !String(df).trim()) && filters.filterToday) {
                var mig = migrateLegacyFilterTodayToDateRange(filters.filterToday);
                if (mig) {
                    df = mig.field;
                    dFrom = mig.from;
                    dTo = mig.to;
                }
            }
            if ((!df || !String(df).trim()) || (!dFrom && !dTo)) {
                var migMonth = migrateLegacyMonthFiltersToDateRange(filters);
                if (migMonth) {
                    df = migMonth.field;
                    dFrom = migMonth.from;
                    dTo = migMonth.to;
                }
            }
            setDateRangeFilterToUi(df || '', dFrom || '', dTo || '');
        }
        if (filters.filterProjectOrderType !== undefined) {
            $('#filterProjectOrderType').val(projectOrderTypeFilterValueForTab(filters.filterProjectOrderType));
        }
        if (filters.filterCompany !== undefined) {
            setFilterCompanySelectValue(filters.filterCompany);
        }
        if (filters.filterTeam !== undefined) {
            var teamValues = parseFilterTeamValue(filters.filterTeam);
            $('#filterTeam').val(teamValues.length ? teamValues : null).trigger('change');
        }
        if (filters.filterTantou !== undefined) $('#filterTantou').val(filters.filterTantou);
        if (filters.filterAssignee !== undefined) setFilterAssigneeValue(filters.filterAssignee);
        if (filters.filterNoDates !== undefined) $('#filterNoDates').prop('checked', filters.filterNoDates == 1);
        if (filters.filterKeyword !== undefined) $('#filterKeyword').val(normalizeFilterKeyword(filters.filterKeyword));
        if (filters.filterProjectId !== undefined) $('#filterProjectId').val(filters.filterProjectId);
        if (filters.showInactive !== undefined) $('#showInactiveSwitch').prop('checked', filters.showInactive == 1);
        if (filters.keepFiltersWithKeyword !== undefined) {
            $('#keepFiltersWithKeywordSwitch').prop('checked', filters.keepFiltersWithKeyword != 0);
        } else if ($('#keepFiltersWithKeywordSwitch').length) {
            $('#keepFiltersWithKeywordSwitch').prop('checked', true);
        }
        if (filters.sortByStatus !== undefined) {
            $('#sortByStatusSwitch').prop('checked', filters.sortByStatus != 0);
        } else if ($('#sortByStatusSwitch').length) {
            $('#sortByStatusSwitch').prop('checked', true);
        }
        refreshProjectListSortFieldOptions();
        if (filters.listSortColumn !== undefined) {
            $('#projectListSortColumn').val(normalizeProjectListSortColumn(filters.listSortColumn));
        } else if ($('#projectListSortColumn').length) {
            $('#projectListSortColumn').val('');
        }
        if (filters.listSortDir !== undefined) {
            $('#projectListSortDir').val(normalizeProjectListSortDir(filters.listSortDir));
        } else if ($('#projectListSortDir').length) {
            $('#projectListSortDir').val('asc');
        }
        if (filters.myProjects !== undefined && app) {
            app.filterMyProjects = filters.myProjects == 1;
        }
        if (filters.favorites_only !== undefined) {
            $('#filterFavoritesOnly').prop('checked', filters.favorites_only == 1);
            if (app) app.showClearAllFavoritesBtn = filters.favorites_only == 1;
        }
        if (filters.statusKeys !== undefined && app) {
            app.selectedStatusKeys = normalizeProjectStatusKeys(filters.statusKeys);
        }
    }

    function buildProjectListFiltersAfterReset() {
        var current = collectProjectListFiltersFromUi();
        var defaults = getDefaultProjectListFilterValues();
        var next = {};
        PROJECT_LIST_FILTER_REGISTRY.forEach(function(def) {
            if (!isProjectListFilterResetItemVisible(def)) {
                if (current[def.key] !== undefined) {
                    next[def.key] = cloneProjectListFilterValue(current[def.key]);
                }
                return;
            }
            if (isProjectListFilterKeptOnReset(def.key)) {
                next[def.key] = cloneProjectListFilterValue(current[def.key]);
            } else {
                next[def.key] = cloneProjectListFilterValue(defaults[def.key]);
            }
        });
        PROJECT_LIST_SORT_FILTER_KEYS.forEach(function(key) {
            next[key] = cloneProjectListFilterValue(current[key]);
        });
        return next;
    }

    function resetProjectListFilters() {
        var next = buildProjectListFiltersAfterReset();
        applyProjectListFiltersToUi(next);
        saveFiltersToLocalStorage();
        renderActiveFilters();
        if (getProjectListSortColumnFromUi()) {
            syncProjectTableOrderFromSortUi(false);
        } else {
            applyProjectListDefaultSort();
        }
        reloadProjectTable(true);
    }

    function renderProjectListFilterResetPrefsOffcanvas() {
        var $root = $('#projectFilterResetPrefsList');
        if (!$root.length) return;
        var html = [];
        PROJECT_LIST_FILTER_RESET_GROUPS.forEach(function(group) {
            var items = getVisibleProjectListFilterResetItems().filter(function(def) {
                return def.group === group.id;
            });
            if (!items.length) return;
            html.push('<div class="mb-3">');
            html.push('<div class="text-muted small fw-semibold mb-2">' + escapeHtmlForNote(translateText(group.labelKey)) + '</div>');
            items.forEach(function(def) {
                var checked = isProjectListFilterKeptOnReset(def.key) ? ' checked' : '';
                var inputId = 'filterResetKeep-' + def.key;
                html.push(
                    '<div class="form-check form-switch mb-2">'
                    + '<input class="form-check-input project-filter-reset-pref-checkbox" type="checkbox"'
                    + ' id="' + inputId + '" data-filter-key="' + def.key + '"' + checked + '>'
                    + '<label class="form-check-label" for="' + inputId + '">'
                    + escapeHtmlForNote(translateText(def.labelKey))
                    + '</label></div>'
                );
            });
            html.push('</div>');
        });
        $root.html(html.join(''));
    }

    function initProjectListFilterResetPrefsOffcanvas() {
        renderProjectListFilterResetPrefsOffcanvas();
        var offcanvasEl = document.getElementById('offcanvasProjectFilterResetPrefs');
        if (offcanvasEl) {
            offcanvasEl.addEventListener('show.bs.offcanvas', function() {
                renderProjectListFilterResetPrefsOffcanvas();
            });
        }
        $(document).off('change.projectFilterResetPref').on('change.projectFilterResetPref', '.project-filter-reset-pref-checkbox', function() {
            var key = $(this).attr('data-filter-key');
            if (!key) return;
            setProjectListFilterKeptOnReset(key, $(this).is(':checked'));
        });
        $('#projectFilterResetPrefsSelectAll').off('click.projectFilterResetPref').on('click.projectFilterResetPref', function() {
            var prefs = loadProjectListFilterResetPrefs();
            getVisibleProjectListFilterResetItems().forEach(function(def) {
                prefs[def.key] = true;
            });
            saveProjectListFilterResetPrefs(prefs);
            renderProjectListFilterResetPrefsOffcanvas();
        });
        $('#projectFilterResetPrefsClearAll').off('click.projectFilterResetPref').on('click.projectFilterResetPref', function() {
            var prefs = loadProjectListFilterResetPrefs();
            getVisibleProjectListFilterResetItems().forEach(function(def) {
                if (def.defaultKept) {
                    prefs[def.key] = false;
                } else {
                    delete prefs[def.key];
                }
            });
            saveProjectListFilterResetPrefs(prefs);
            renderProjectListFilterResetPrefsOffcanvas();
        });
    }

    function collectProjectListFiltersFromUi() {
        return {
            filterBusinessDocumentStatus: $('#filterBusinessDocumentStatus').val() || '',
            filterDeliveryStatus: $('#filterDeliveryStatus').val() || '',
            filterYoteiMonth: $('#filterYoteiMonth').val() || '',
            filterPriority: $('#filterPriority').val() || '',
            filterProgress: $('#filterProgress').val() || '',
            filterTimeLeft: $('#filterTimeLeft').val() || '',
            filterDateField: $('#filterDateField').val() || '',
            filterDateFrom: normalizeFilterYmd($('#filterDateFrom').val()) || '',
            filterDateTo: normalizeFilterYmd($('#filterDateTo').val()) || '',
            filterProjectOrderType: $('#filterProjectOrderType').val() || '',
            filterTeam: getFilterTeamValue(),
            filterCompany: getFilterCompanyValue(),
            filterTantou: $('#filterTantou').val() || '',
            filterAssignee: getFilterAssigneeValue(),
            filterNoDates: $('#filterNoDates').is(':checked') ? 1 : 0,
            filterKeyword: normalizeFilterKeyword($('#filterKeyword').val()),
            filterProjectId: $('#filterProjectId').val() || '',
            showInactive: $('#showInactiveSwitch').is(':checked') ? 1 : 0,
            keepFiltersWithKeyword: $('#keepFiltersWithKeywordSwitch').is(':checked') ? 1 : 0,
            sortByStatus: $('#sortByStatusSwitch').is(':checked') ? 1 : 0,
            listSortColumn: getProjectListSortColumnFromUi(),
            listSortDir: getProjectListSortDirFromUi(),
            myProjects: app && app.filterMyProjects ? 1 : 0,
            favorites_only: $('#filterFavoritesOnly').is(':checked') ? 1 : 0,
            statusKeys: getSelectedStatusKeysFromApp()
        };
    }

    function saveFiltersToLocalStorage() {
        const filters = collectProjectListFiltersFromUi();
        // Lưu thêm department hiện tại và status hiện tại để đồng bộ với URL
        try {
            if (app && app.selectedDepartment && app.selectedDepartment.id) {
                filters.department_id = app.selectedDepartment.id;
            }
        } catch (e) {
            console.warn('Failed to read selectedDepartment when saving list filters', e);
        }
        try {
            filters.statusKeys = getSelectedStatusKeysFromApp();
            delete filters.statusKey;
        } catch (e) {
            console.warn('Failed to read selectedStatusKeys when saving list filters', e);
        }
        localStorage.setItem(FILTER_STORAGE_KEY, JSON.stringify(filters));
        updateUrlFromFilters(filters);
    }
    function applyFiltersFromUrlIfAny() {
        if (typeof window === 'undefined') return;
        const search = window.location.search || '';
        if (!search || search.length <= 1) return;
        const params = new URLSearchParams(search);
        if (Array.from(params.keys()).length === 0) return;

        let stored = {};
        try {
            stored = JSON.parse(localStorage.getItem(FILTER_STORAGE_KEY) || '{}');
        } catch (e) {
            stored = {};
        }
        const merged = Object.assign({}, stored);

        function getBool(name) {
            return params.get(name) === '1' ? 1 : 0;
        }

        if (params.has('filterDeliveryStatus')) merged.filterDeliveryStatus = params.get('filterDeliveryStatus') || '';
        if (params.has('filterYoteiMonth')) merged.filterYoteiMonth = params.get('filterYoteiMonth') || '';
        if (params.has('filterBusinessDocumentStatus')) {
            merged.filterBusinessDocumentStatus = normalizeBusinessDocumentStatusFilterValue(params.get('filterBusinessDocumentStatus') || '');
        }
        if (params.has('filterPriority')) merged.filterPriority = params.get('filterPriority') || '';
        if (params.has('filterProgress')) merged.filterProgress = params.get('filterProgress') || '';
        if (params.has('filterTimeLeft')) merged.filterTimeLeft = params.get('filterTimeLeft') || '';
        if (params.has('filterDateField')) merged.filterDateField = params.get('filterDateField') || '';
        if (params.has('filterDateFrom')) merged.filterDateFrom = normalizeFilterYmd(params.get('filterDateFrom') || '') || '';
        if (params.has('filterDateTo')) merged.filterDateTo = normalizeFilterYmd(params.get('filterDateTo') || '') || '';
        if (params.has('filterToday') && !merged.filterDateField) {
            var migUrl = migrateLegacyFilterTodayToDateRange(params.get('filterToday') || '');
            if (migUrl) {
                merged.filterDateField = migUrl.field;
                merged.filterDateFrom = migUrl.from;
                merged.filterDateTo = migUrl.to;
            }
        }
        if ((!merged.filterDateField || (!merged.filterDateFrom && !merged.filterDateTo))) {
            var migMonthUrl = migrateLegacyMonthFiltersToDateRange({
                filterStartMonth: params.get('filterStartMonth') || '',
                filterEndMonth: params.get('filterEndMonth') || '',
                filterEstimateMonth: params.get('filterEstimateMonth') || '',
                filterInvoiceMonth: params.get('filterInvoiceMonth') || ''
            });
            if (migMonthUrl) {
                merged.filterDateField = migMonthUrl.field;
                merged.filterDateFrom = migMonthUrl.from;
                merged.filterDateTo = migMonthUrl.to;
            }
        }
        if (params.has('filterProjectOrderType')) merged.filterProjectOrderType = params.get('filterProjectOrderType') || '';
        if (params.has('filterTeam')) merged.filterTeam = parseFilterTeamValue(params.get('filterTeam') || '');
        if (params.has('filterCompany')) merged.filterCompany = parseFilterCompanyValue(params.get('filterCompany') || '');
        if (params.has('filterTantou')) merged.filterTantou = params.get('filterTantou') || '';
        if (params.has('filterAssignee')) merged.filterAssignee = parseFilterAssigneeValue(params.get('filterAssignee'));
        if (params.has('filterNoDates')) merged.filterNoDates = getBool('filterNoDates');
        if (params.has('filterKeyword')) merged.filterKeyword = normalizeFilterKeyword(params.get('filterKeyword') || '');
        if (params.has('filterProjectId')) merged.filterProjectId = params.get('filterProjectId') || '';
        if (params.has('showInactive')) merged.showInactive = getBool('showInactive');
        if (params.has('keepFiltersWithKeyword')) {
            // Default ON: explicit 0 turns off; missing/other → on
            merged.keepFiltersWithKeyword = params.get('keepFiltersWithKeyword') === '0' ? 0 : 1;
        }
        if (params.has('sortByStatus')) merged.sortByStatus = getBool('sortByStatus');
        if (params.has('listSortColumn')) merged.listSortColumn = normalizeProjectListSortColumn(params.get('listSortColumn') || '');
        if (params.has('listSortDir')) merged.listSortDir = normalizeProjectListSortDir(params.get('listSortDir') || '');
        if (params.has('my_projects')) merged.myProjects = getBool('my_projects');
        if (params.has('favorites_only')) merged.favorites_only = getBool('favorites_only');
        if (params.has('status')) {
            merged.statusKeys = normalizeProjectStatusKeys(params.get('status') || '');
            delete merged.statusKey;
        }

        // Department id để auto chọn đúng 部署 khi mở link
        if (params.has('department_id')) {
            const depId = parseInt(params.get('department_id'), 10);
            if (!isNaN(depId) && depId > 0) {
                merged.department_id = depId;
                try {
                    localStorage.setItem(SELECTED_DEPARTMENT_KEY, JSON.stringify({ id: depId }));
                } catch (e) {
                    console.warn('Failed to save department from URL into localStorage (list)', e);
                }
            }
        }

        localStorage.setItem(FILTER_STORAGE_KEY, JSON.stringify(merged));
    }

    /**
     * The AI assistant opens this page with ?ai=1 and a complete set of filters in the address
     * (AiTools::page_show_projects). They are applied once, as if the user had set them by hand:
     * the department's own remembered filters are swapped in first, so the other departments keep
     * theirs, then the address values are laid over them. Without the marker nothing changes.
     */
    function applyAssistantFiltersFromUrl() {
        var params;
        try {
            params = new URLSearchParams(window.location.search || '');
        } catch (e) {
            return;
        }
        if (params.get('ai') !== '1') return;
        try {
            var depId = parseInt(params.get('department_id'), 10);
            if (depId > 0) {
                switchProjectListFiltersToDepartment(depId);
            }
            applyFiltersFromUrlIfAny();
        } catch (e) {
            console.warn('Failed to apply assistant filters from URL', e);
        }
        params.delete('ai');
        if (window.history && window.history.replaceState) {
            var rest = params.toString();
            window.history.replaceState(window.history.state, '', window.location.pathname + (rest ? '?' + rest : ''));
        }
    }
    applyAssistantFiltersFromUrl();

    function loadFiltersFromLocalStorage() {
        let filters = {};
        try {
            filters = JSON.parse(localStorage.getItem(FILTER_STORAGE_KEY) || '{}');
        } catch (e) {
            console.warn('Failed to parse project list filters, clearing', e);
            localStorage.removeItem(FILTER_STORAGE_KEY);
            filters = {};
        }
        suppressProjectListFilterReload = true;
        try {
            applyProjectListFiltersToUi(filters);
            if (filters.favorites_only === undefined) {
                $('#filterFavoritesOnly').prop('checked', false);
                if (app) app.showClearAllFavoritesBtn = false;
            }
        } finally {
            // Cover select2 change + 500ms filter debounce handlers
            armProjectListFilterReloadSuppress(600);
        }
    }

    function getFiltersFromLocalStorage() {
        let filters = {};
        try {
            filters = JSON.parse(localStorage.getItem(FILTER_STORAGE_KEY) || '{}');
        } catch (e) {
            console.warn('Failed to parse project list filters, clearing', e);
            localStorage.removeItem(FILTER_STORAGE_KEY);
            filters = {};
        }
        var dateField = filters.filterDateField || '';
        var dateFrom = normalizeFilterYmd(filters.filterDateFrom || '') || '';
        var dateTo = normalizeFilterYmd(filters.filterDateTo || '') || '';
        if ((!dateField || (!dateFrom && !dateTo)) && filters.filterToday) {
            var migStored = migrateLegacyFilterTodayToDateRange(filters.filterToday);
            if (migStored) {
                dateField = migStored.field;
                dateFrom = migStored.from;
                dateTo = migStored.to;
            }
        }
        if ((!dateField || (!dateFrom && !dateTo))) {
            var migMonthStored = migrateLegacyMonthFiltersToDateRange(filters);
            if (migMonthStored) {
                dateField = migMonthStored.field;
                dateFrom = migMonthStored.from;
                dateTo = migMonthStored.to;
            }
        }
        return {
            deliveryStatus: energyTabFilterValue(filters.filterDeliveryStatus || '', ''),
            yoteiMonth: filters.filterYoteiMonth || '',
            businessDocumentStatus: filters.filterBusinessDocumentStatus || '',
            priority: filters.filterPriority || '',
            progress: energyTabFilterValue(filters.filterProgress || '', ''),
            timeLeft: filters.filterTimeLeft || '',
            dateField: isDateFilterFieldAvailableOnTab(dateField) ? dateField : '',
            dateFrom: dateFrom,
            dateTo: dateTo,
            projectOrderType: projectOrderTypeFilterValueForTab(filters.filterProjectOrderType),
            teamIds: energyTabFilterValue(parseFilterTeamValue(filters.filterTeam), []),
            companyKeys: parseFilterCompanyValue(filters.filterCompany),
            tantou: energyTabFilterValue(filters.filterTantou || '', ''),
            assigneeIds: parseFilterAssigneeValue(filters.filterAssignee),
            noDates: filters.filterNoDates == 1,
            keyword: normalizeFilterKeyword(filters.filterKeyword),
            showInactive: filters.showInactive == 1,
            keepFiltersWithKeyword: filters.keepFiltersWithKeyword === undefined ? true : filters.keepFiltersWithKeyword != 0,
            sortByStatus: filters.sortByStatus === undefined ? true : filters.sortByStatus != 0,
            myProjects: filters.myProjects == 1,
            statusKeys: normalizeProjectStatusKeys(filters.statusKeys || filters.statusKey || ''),
            department_id: filters.department_id || null
        };
    }

    /** Switches of 高度なフィルター and their default (unhighlighted) state. */
    var PROJECT_FILTER_SWITCH_DEFAULTS = {
        filterMyProjects: false,
        filterNoDates: false,
        showInactiveSwitch: false,
        keepFiltersWithKeywordSwitch: true
    };
    /**
     * Highlight the 高度なフィルター fields that have a value (applied to the list), and the switches
     * that are not in their default state. The 日付検索 button has its own active style.
     */
    function syncProjectFilterActiveHighlights() {
        var $form = $('#projectFilterForm');
        if (!$form.length) return;
        var activeCols = [];
        $form.find('select, input').not('[type=checkbox], [type=radio], [type=hidden]').each(function() {
            var v = $(this).val();
            var active = Array.isArray(v) ? v.length > 0 : String(v == null ? '' : v).trim() !== '';
            $(this).toggleClass('pl-filter-active', active);
            var $s2 = $(this).next('.select2-container');
            if ($s2.length) $s2.toggleClass('pl-filter-active', active);
            var col = $(this).closest('[class*="col-"]')[0];
            if (active && col) activeCols.push(col);
        });
        $form.find('[class*="col-"]').each(function() {
            $(this).toggleClass('pl-filter-col-active', activeCols.indexOf(this) !== -1);
        });
        Object.keys(PROJECT_FILTER_SWITCH_DEFAULTS).forEach(function(id) {
            var el = document.getElementById(id);
            if (!el) return;
            $(el).closest('.form-check').toggleClass('pl-filter-col-active', !!el.checked !== PROJECT_FILTER_SWITCH_DEFAULTS[id]);
        });
    }
    $(document).on('change input', '#projectFilterForm', function() {
        syncProjectFilterActiveHighlights();
    });

    function renderActiveFilters() {
        syncProjectFilterActiveHighlights();
        const filters = getFiltersFromLocalStorage();
        const teamIds = filters.teamIds || [];
        const badges = [];
        // Nếu tất cả filter đều rỗng, không hiển thị gì
        if (
            (!filters.deliveryStatus || filters.deliveryStatus.trim() === '') &&
            (!filters.yoteiMonth || filters.yoteiMonth.trim() === '') &&
            (!filters.businessDocumentStatus || filters.businessDocumentStatus.trim() === '') &&
            (!filters.priority || filters.priority.trim() === '') &&
            (!filters.progress || filters.progress.trim() === '') &&
            (!filters.timeLeft || filters.timeLeft.trim() === '') &&
            !(filters.dateField && (filters.dateFrom || filters.dateTo)) &&
            (!filters.projectOrderType || filters.projectOrderType.trim() === '') &&
            teamIds.length === 0 &&
            filters.companyKeys.length === 0 &&
            (!filters.tantou || filters.tantou.trim() === '') &&
            filters.assigneeIds.length === 0 &&
            !filters.noDates &&
            !filters.myProjects &&
            !filters.showInactive &&
            filters.sortByStatus !== false &&
            (filters.statusKeys || []).length === 0 &&
            (!filters.keyword || filters.keyword.trim() === '')
        ) {
            $('#activeFilters').html('');
            return;
        }
        if (filters.dateField && (filters.dateFrom || filters.dateTo)) {
            const fieldLabel = escapeHtmlForNote(getDateFilterFieldLabel(filters.dateField) || filters.dateField);
            const from = filters.dateFrom || '…';
            const to = filters.dateTo || '…';
            const rangeText = (from === to) ? from : (from + ' ～ ' + to);
            badges.push(`<span class="badge bg-label-primary me-1">${fieldLabel}: ${escapeHtmlForNote(rangeText)}</span>`);
        }
        if (filters.keyword && filters.keyword.trim() !== '') {
            badges.push(`<span class="badge bg-label-info me-1" >キーワード: ${filters.keyword}</span>`);
        }
        // Keyword mặc định ẩn badge điều kiện khác; bật keepFiltersWithKeyword thì vẫn hiện (kết hợp).
        if (!filters.keyword || filters.keyword.trim() === '' || filters.keepFiltersWithKeyword) {
            const statusKeys = filters.statusKeys || getSelectedStatusKeysFromApp();
            if (statusKeys.length) {
                const statusLabel = statusKeys.map(getProjectStatusLabel).join('、');
                badges.push(`<span class="badge bg-label-info me-1">案件状況: ${statusLabel}</span>`);
            }
            if (filters.deliveryStatus && filters.deliveryStatus.trim() !== '') {
                badges.push(`<span class="badge bg-label-info me-1" >納品状況: ${filters.deliveryStatus}</span>`);
            }
            if (filters.yoteiMonth && filters.yoteiMonth.trim() !== '') {
                badges.push(`<span class="badge bg-label-info me-1" >予定工程: ${filters.yoteiMonth}</span>`);
            }
            if (filters.businessDocumentStatus && filters.businessDocumentStatus.trim() !== '') {
                badges.push(`<span class="badge bg-label-info me-1" >${getBusinessDocumentStatusFilterLabel(filters.businessDocumentStatus)}</span>`);
            }
            if (filters.priority && filters.priority.trim() !== '') {
                const label = (window.priorities||[]).find(p=>p.key===filters.priority)?.name || filters.priority;
                badges.push(`<span class="badge bg-label-info me-1" >優先度: ${label}</span>`);
            }
            if (filters.projectOrderType && filters.projectOrderType.trim() !== '') {
                let label = '';
                switch (filters.projectOrderType) {
                    case 'contract':
                        label = '契約図';
                        break;
                    case 'new':
                        label = '新規';
                        break;
                    case 'edit':
                        label = '修正';
                        break;
                    case 'other':
                        label = 'その他';
                        break;
                    default:
                        label = filters.projectOrderType;
                }
                badges.push(`<span class="badge bg-label-info me-1" >受注形態: ${label}</span>`);
            }
            if (teamIds.length > 0) {
                const teamNames = teamIds.map(function(id) {
                    if (id === 'none') {
                        return translateText('未割り当て');
                    }
                    return teamIdToName[id] || id;
                }).join(', ');
                badges.push(`<span class="badge bg-label-info me-1" >チーム: ${teamNames}</span>`);
            }
            if (filters.companyKeys.length > 0) {
                const labels = filters.companyKeys.map(getFilterCompanyLabel).join(', ');
                badges.push(`<span class="badge bg-label-info me-1" >会社: ${escapeHtmlForNote(labels)}</span>`);
            }
            if (filters.tantou && filters.tantou.trim() !== '') {
                let label = filters.tantou;
                badges.push(`<span class="badge bg-label-info me-1" >担当: ${label}</span>`);
            }
            if (filters.assigneeIds.length > 0) {
                badges.push(`<span class="badge bg-label-info me-1">担当者: ${escapeHtmlForNote(filters.assigneeIds.map(getFilterAssigneeLabel).join(', '))}</span>`);
            }
            if (filters.noDates) {
                badges.push(`<span class="badge bg-label-info me-1" >開始日・期限日未設定</span>`);
            }
            if (filters.myProjects) {
                badges.push(`<span class="badge bg-label-info me-1">私の案件</span>`);
            }
            if (filters.showInactive) {
                badges.push(`<span class="badge bg-label-info me-1">完了・中止案件等も表示</span>`);
            }
            if (filters.sortByStatus === false) {
                badges.push(`<span class="badge bg-label-warning me-1">ステータス順オフ</span>`);
            }
            if (filters.progress && filters.progress.trim() !== '') {
                let label = '';
                if (filters.progress === '0-50') label = '0-50%';
                else if (filters.progress === '51-99') label = '51-99%';
                else if (filters.progress === '100') label = '100%';
                else label = filters.progress;
                badges.push(`<span class="badge bg-label-info me-1" >進捗率: ${label}</span>`);
            }
            if (filters.timeLeft && filters.timeLeft.trim() !== '') {
                let label = '';
                if (filters.timeLeft === '7') label = '7日以内';
                else if (filters.timeLeft === '30') label = '30日以内';
                else if (filters.timeLeft === 'overdue') label = '期限切れ';
                else label = filters.timeLeft;
                badges.push(`<span class="badge bg-label-info me-1" >残り時間: ${label}</span>`);
            }
        }
        

        
        if (badges.length > 0) {
            $('#activeFilters').html(`<span class="me-2 text-muted small" ><span data-i18n="適用中のフィルター">適用中のフィルター</span>:</span>` + badges.join(''));
        } else {
           // $('#activeFilters').html(`<span class="text-muted small" >すべて表示中</span>`);
        }
    }

    // Đồng bộ filters -> query string cho project list
    function updateUrlFromFilters(filters) {
        if (typeof window === 'undefined' || !window.history || !window.history.replaceState) {
            return;
        }
        const params = new URLSearchParams(window.location.search || '');
        function setOrDelete(key, val) {
            if (val === undefined || val === null || val === '' || val === 0) {
                params.delete(key);
            } else {
                params.set(key, String(val));
            }
        }
        params.delete('filterStartMonth');
        params.delete('filterEndMonth');
        params.delete('filterEstimateMonth');
        params.delete('filterInvoiceMonth');
        setOrDelete('filterDeliveryStatus', filters.filterDeliveryStatus);
        setOrDelete('filterYoteiMonth', filters.filterYoteiMonth);
        setOrDelete('filterBusinessDocumentStatus', filters.filterBusinessDocumentStatus);
        setOrDelete('filterPriority', filters.filterPriority);
        setOrDelete('filterProgress', filters.filterProgress);
        setOrDelete('filterTimeLeft', filters.filterTimeLeft);
        setOrDelete('filterDateField', filters.filterDateField);
        setOrDelete('filterDateFrom', filters.filterDateFrom);
        setOrDelete('filterDateTo', filters.filterDateTo);
        params.delete('filterToday');
        setOrDelete('filterProjectOrderType', filters.filterProjectOrderType);
        setOrDelete('filterTeam', formatFilterTeamForApi(filters.filterTeam));
        setOrDelete('filterCompany', formatFilterCompanyForApi(filters.filterCompany));
        setOrDelete('filterTantou', filters.filterTantou);
        setOrDelete('filterAssignee', formatFilterAssigneeForApi(filters.filterAssignee));
        setOrDelete('filterNoDates', filters.filterNoDates ? 1 : '');
        setOrDelete('filterKeyword', normalizeFilterKeyword(filters.filterKeyword));
        setOrDelete('filterProjectId', filters.filterProjectId);
        setOrDelete('showInactive', filters.showInactive ? 1 : '');
        // Default ON: only put in URL when turned off
        if (filters.keepFiltersWithKeyword === 0 || filters.keepFiltersWithKeyword === false) {
            params.set('keepFiltersWithKeyword', '0');
        } else {
            params.delete('keepFiltersWithKeyword');
        }
        // Default ON: only put in URL when turned off
        if (filters.sortByStatus === 0 || filters.sortByStatus === false) {
            params.set('sortByStatus', '0');
        } else {
            params.delete('sortByStatus');
        }
        setOrDelete('listSortColumn', normalizeProjectListSortColumn(filters.listSortColumn));
        if (normalizeProjectListSortColumn(filters.listSortColumn)) {
            params.set('listSortDir', normalizeProjectListSortDir(filters.listSortDir));
        } else {
            params.delete('listSortDir');
        }
        setOrDelete('my_projects', filters.myProjects ? 1 : '');
        setOrDelete('favorites_only', filters.favorites_only ? 1 : '');
        setOrDelete('status', filters.statusKeys && filters.statusKeys.length ? filters.statusKeys.join(',') : '');
        setOrDelete('department_id', filters.department_id);

        const baseUrl = window.location.protocol + '//' + window.location.host + window.location.pathname;
        const query = params.toString();
        const newUrl = query ? `${baseUrl}?${query}` : baseUrl;
        window.history.replaceState(null, '', newUrl);
    }

    // Load team id->name map for display in table
    async function loadTeamMap() {
        try {
            const response = await axios.get('/api/index.php?model=team&method=list');
            const list = response.data || [];
            teamIdToName = {};
            list.forEach(function(team) {
                if (team.id != null) teamIdToName[String(team.id)] = team.name || '';
            });
            return teamIdToName;
        } catch (e) {
            console.error('Error loading team list:', e);
            teamIdToName = {};
            return teamIdToName;
        }
    }

    // Destroy DataTable khi đổi department để refresh đúng custom fields và dropdown 列の表示
    function destroyProjectTable() {
        // Invalidate any in-flight initializeProjectTable() awaits
        projectTableInitId++;
        projectTableInitPending = false;
        // ...and any in-flight reloadProjectTable() (its events go with .off('.dt') below)
        projectTableReloadToken++;
        unlockProjectListTableHeight();
        projectListAutoRefreshInFlight = false;
        projectListLastGoodJson = null;
        // Reset drag state and clear _plResizeBound so handles are re-attached on re-init
        unbindProjectListColumnResize();
        projectListResizeDepartmentId = null;
        document.querySelectorAll('#projectTable .pl-col-resize-handle').forEach(function(el) {
            el._plResizeBound = false;
        });
        var $tbl = $('#projectTable');
        try {
            if ($.fn.dataTable && $.fn.dataTable.tables) {
                $.fn.dataTable.tables({ api: true }).every(function() {
                    try {
                        if (this.table().node().id === 'projectTable') {
                            var settings = this.settings();
                            if (settings && settings[0] && settings[0].jqXHR && typeof settings[0].jqXHR.abort === 'function') {
                                try { settings[0].jqXHR.abort(); } catch (e) {}
                            }
                            this.destroy();
                        }
                    } catch (e) { /* skip */ }
                });
            } else if ($tbl.length && $.fn.DataTable.isDataTable($tbl)) {
                var dt = $tbl.DataTable();
                var settings = dt.settings();
                if (settings && settings[0] && settings[0].jqXHR && typeof settings[0].jqXHR.abort === 'function') {
                    try { settings[0].jqXHR.abort(); } catch (e) {}
                }
                dt.destroy();
            } else if (projectTable) {
                try { projectTable.destroy(); } catch (e) {}
            }
        } catch (e) {
            console.warn('DataTable destroy error:', e);
        }
        destroyProjectListExcelButtons();
        projectTable = null;
        isInitializingTable = false;
        clearProjectListTemporaryHiddenColumns();
        projectListHeaderSelectedKeys = [];
        projectListHeaderAnchorKey = '';
        if ($tbl.length) {
            $tbl.off('.dt');
        }
        // Node may already be gone after destroy; always rebuild clean DOM
        resetProjectTableDom();
        customFieldColumnDefinitions = [];
        namedDefaultTaskColumnDefinitions = [];
        namedDefaultTaskColumnConfigs = [];
        $('#projectListColumnResetMount').empty();
        // Refresh dropdown 列の表示: chỉ còn cột cơ bản, bỏ hết custom field của department cũ
        if (typeof app !== 'undefined' && app) {
            var baseVis = loadColumnVisibilityFromLocalStorage([]);
            var depId = app.selectedDepartment && app.selectedDepartment.id;
            app.availableColumns = buildAvailableColumnsList([], depId, baseVis);
            scheduleColumnVisibilityMenuI18n();
        }
    }

    function isProjectTableInitStillValid(initId) {
        return initId === projectTableInitId;
    }

    // Function to initialize DataTable
    async function initializeProjectTable() {
        // Check if DataTable is already initialized (đổi department thì gọi destroyProjectTable trước)
        if (projectTable && $.fn.DataTable.isDataTable('#projectTable')) {
            if (app) app.loading = false;
            return; // Already initialized
        }
        
        // Check if already initializing to avoid race condition
        if (isInitializingTable) {
            projectTableInitPending = true;
            return;
        }
        
        // Check if selectedDepartment exists
        if (!app || !app.selectedDepartment || !app.selectedDepartment.id) {
            console.warn('Cannot initialize DataTable: selectedDepartment is not set');
            if (app) app.loading = false;
            return;
        }
        
        // Set flag to prevent multiple initializations
        var initId = projectTableInitId;
        isInitializingTable = true;
        try {
        // DataTables 2 processing indicator (#projectTable_processing.dt-processing) as a
        // full-screen fixed overlay: the default sits at 50% of a very tall table, off screen.
        if (!document.getElementById('project-table-processing-style')) {
            var processingStyleEl = document.createElement('style');
            processingStyleEl.id = 'project-table-processing-style';
            processingStyleEl.textContent =
                '#projectTable_processing.dt-processing {' +
                'position: fixed !important;' +
                'top: 0 !important; left: 0 !important; right: 0 !important; bottom: 0 !important;' +
                'width: auto !important; height: auto !important;' +
                'margin: 0 !important; padding: 0 !important; transform: none !important;' +
                'border: 0 !important; border-radius: 0 !important; box-shadow: none !important;' +
                'background: rgba(255,255,255,.6) !important;' +
                'z-index: 2000 !important;' +
                'cursor: progress;' +
                '}' +
                '#projectTable_processing.dt-processing > div:last-child:not(.pl-processing-box) { display: none !important; }' +
                '#projectTable_processing .pl-processing-box {' +
                'position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%);' +
                'padding: 1.25rem 2rem; border-radius: .5rem; background: #fff;' +
                'box-shadow: 0 0.5rem 1.5rem rgba(0,0,0,.18); text-align: center;' +
                '}';
            document.head.appendChild(processingStyleEl);
        }

        // Khôi phục filter từ localStorage trước khi load projectTable
        loadFiltersFromLocalStorage();
        if (app && Array.isArray(app.teams)) {
            refreshFilterTeamSelect(app.teams);
        }
        projectData = [];

        // team map + custom fields + named default-task columns in parallel
        customFieldColumnDefinitions = [];
        customFieldStatusMap = {};
        namedDefaultTaskColumnDefinitions = [];
        namedDefaultTaskColumnConfigs = [];
        var customColumnConfigs = [];
        var cfRes = { data: [] };
        var defaultTasksRes = { data: null };
        try {
            var prefetchDepId = app.selectedDepartment && app.selectedDepartment.id;
            var prefetch = await Promise.all([
                loadTeamMap(),
                axios.get('/api/index.php?model=department&method=getCustomFields').catch(function(err) {
                    console.warn('Failed to load custom fields for list', err);
                    return { data: [] };
                }),
                ensureDepartmentProjectListColumnDefaults(prefetchDepId),
                prefetchDepId
                    ? axios.get(
                        '/api/index.php?model=department&method=getDefaultTasks&department_id='
                        + encodeURIComponent(prefetchDepId)
                    ).catch(function(err) {
                        console.warn('Failed to load default tasks for list columns', err);
                        return { data: null };
                    })
                    : Promise.resolve({ data: null })
            ]);
            if (!isProjectTableInitStillValid(initId)) return;
            cfRes = prefetch[1] || { data: [] };
            defaultTasksRes = prefetch[3] || { data: null };
        } catch (e) {
            console.warn('Failed to prefetch team map / custom fields for list', e);
            if (!isProjectTableInitStillValid(initId)) return;
        }

        try {
            var dtPayload = defaultTasksRes && defaultTasksRes.data;
            var dtTasks = [];
            if (dtPayload && Array.isArray(dtPayload.tasks)) {
                dtTasks = dtPayload.tasks;
            } else if (Array.isArray(dtPayload)) {
                var depMatch = dtPayload.find(function(r) {
                    return r && String(r.department_id) === String(app.selectedDepartment && app.selectedDepartment.id);
                });
                dtTasks = depMatch && Array.isArray(depMatch.tasks) ? depMatch.tasks : [];
            }
            dtTasks.forEach(function(t) {
                if (!t || !isShowOnProjectEnabled(t.show_on_project)) return;
                var title = String(t.title || '').trim();
                if (!title) return;
                // Always derive key in JS so it matches name selectors (ignore sanitized API column_key)
                var key = namedDefaultTaskColumnKey(title);
                namedDefaultTaskColumnDefinitions.push({
                    key: key,
                    label: title,
                    title: title,
                    defaultVisible: true
                });
                namedDefaultTaskColumnConfigs.push({
                    name: key,
                    data: null,
                    orderable: false,
                    render: (function(taskTitle) {
                        return function(data, type, row) {
                            var map = (row && row.named_default_task_summaries) || {};
                            var summary = map[taskTitle];
                            if (!summary) {
                                if (taskTitle === '計算確認' && row && row.keisan_kakunin_task) {
                                    summary = row.keisan_kakunin_task;
                                } else if (taskTitle === '申請代行' && row && row.shinsei_daikou_task) {
                                    summary = row.shinsei_daikou_task;
                                }
                            }
                            return renderNamedDefaultTaskSummaryCell(summary, type);
                        };
                    })(title),
                    title: buildI18nHeaderTitle(title),
                    className: 'named-default-task-column',
                    width: '130px',
                    visible: true
                });
            });
        } catch (eNamed) {
            console.warn('Failed to build named default-task columns', eNamed);
            namedDefaultTaskColumnDefinitions = [];
            namedDefaultTaskColumnConfigs = [];
        }

        try {
            var sets = (cfRes && cfRes.data) || [];
            var depId = app.selectedDepartment && app.selectedDepartment.id;
            var mergedFields = [];
            var statusSuffix = '状況';
            var statusMap = {};

            // Gom các trường custom theo label; nếu label kết thúc bằng '状況' thì coi là cột trạng thái cho base label
            // 【メモ】 là companion của 設備図・意匠図 — không tạo cột riêng
            sets.filter(function(s) { return s.department_id == depId; }).forEach(function(s) {
                if (s.fields && Array.isArray(s.fields)) {
                    s.fields.forEach(function(f) {
                        if (!f || !f.label) return;
                        var label = String(f.label || '').trim();
                        var type = f.type || 'text';
                        var options = f.options || '';

                        if (/【メモ】$/.test(label) || /【受領済み】$/.test(label) || /【〇】$/.test(label)) {
                            return;
                        }
                        if (label.endsWith(statusSuffix)) {
                            // Ví dụ: '構造データ送付 (CAILY)状況' -> baseLabel = '構造データ送付 (CAILY)'
                            var baseLabel = label.replace(/状況\s*$/,'').trim();
                            if (!statusMap[baseLabel]) statusMap[baseLabel] = [];
                            statusMap[baseLabel].push({ label: label, type: type, options: options });
                        } else {
                            if (!mergedFields.some(function(ex) { return ex.label && String(ex.label).trim() === label; })) {
                                mergedFields.push({
                                    label: label,
                                    type: type,
                                    options: options,
                                    one_row: (f.one_row === 1 || f.one_row === '1' || f.one_row === true)
                                });
                            }
                        }
                    });
                }
            });

            // 意匠図 options/type follow 設備図 (list columns + quick edit)
            if (window.ProjectCustomFieldComposite && typeof window.ProjectCustomFieldComposite.alignOptionsWithSetsubi === 'function') {
                mergedFields = window.ProjectCustomFieldComposite.alignOptionsWithSetsubi(mergedFields);
            } else {
                var setsubiField = null;
                for (var si = 0; si < mergedFields.length; si++) {
                    if (mergedFields[si] && String(mergedFields[si].label || '').trim() === '設備図') {
                        setsubiField = mergedFields[si];
                        break;
                    }
                }
                var ishozuOptions = setsubiField
                    ? String(setsubiField.options != null ? setsubiField.options : '')
                    : 'GUIS,他社';
                var ishozuType = setsubiField ? (setsubiField.type || 'radio') : 'radio';
                mergedFields = mergedFields.map(function(f) {
                    if (!f || String(f.label || '').trim() !== '意匠図') return f;
                    return Object.assign({}, f, { options: ishozuOptions, type: ishozuType });
                });
            }

            customFieldStatusMap = statusMap;

            mergedFields.forEach(function(f, i) {
                var key = customFieldKey(f.label);
                // Index trong DataTable: ngay sau các cột base trước custom
                customFieldColumnDefinitions.push({ key: key, label: f.label, type: f.type, options: f.options || '', index: BASE_CUSTOM_START_INDEX + i, defaultVisible: true });
                var fieldLabel = f.label;
                var fieldType = f.type;
                var fieldOptions = f.options || '';
                customColumnConfigs.push({
                    name: key,
                    data: null,
                    render: function(data, type, row) {
                        var val = getCustomFieldValueFromRow(row, fieldLabel);
                        var mainHtml = formatCustomFieldForList(val, fieldType, fieldOptions, row, fieldLabel);

                        var parts = [mainHtml];
                        if (fieldLabel === '設備図' || fieldLabel === '意匠図' || fieldLabel === '配置図') {
                            if (val && String(val).trim() !== '' && (fieldLabel === '設備図' || fieldLabel === '意匠図')) {
                                var receivedVal = getCustomFieldValueFromRow(row, fieldLabel + '【受領済み】');
                                var receivedOn = receivedVal === '1' || receivedVal === '受領済み' || receivedVal === 'true' || receivedVal === 'on';
                                if (window.ProjectCustomFieldComposite && typeof window.ProjectCustomFieldComposite.isReceivedChecked === 'function') {
                                    receivedOn = window.ProjectCustomFieldComposite.isReceivedChecked(receivedVal);
                                }
                                if (receivedOn) {
                                    parts.push('<div class="mt-1 ' + REMOVE_FOR_EXCEL_CLASS + '"><span class="badge bg-label-success">受領済み</span></div>');
                                }
                            }
                            var memoVal = getCustomFieldValueFromRow(row, fieldLabel + '【メモ】');
                            if (val && String(val).trim() !== '' && memoVal && String(memoVal).trim() !== '') {
                                parts.push('<div class="mt-1 small text-muted ' + REMOVE_FOR_EXCEL_CLASS + '">' + $('<div>').text(String(memoVal)).html() + '</div>');
                            }
                        }
                        var statusDefs = (typeof customFieldStatusMap !== 'undefined' && customFieldStatusMap[fieldLabel]) || [];
                        if (statusDefs.length) {
                            statusDefs.forEach(function(sf) {
                                var sv = getCustomFieldValueFromRow(row, sf.label);
                                if (sv !== undefined && String(sv).trim() !== '') {
                                    var statusHtml = formatCustomFieldForList(sv, sf.type, sf.options || '', row, sf.label);
                                    parts.push('<div class="mt-1 ' + REMOVE_FOR_EXCEL_CLASS + '">' + statusHtml + '</div>');
                                }
                            });
                        }
                        return parts.length === 1 ? mainHtml : parts.join('');
                    },
                    title: buildI18nHeaderTitle(fieldLabel),
                    orderable: false,
                    visible: true,
                    width: '80px'
                });
            });

            // Custom datetime fields for 日付検索 modal
            projectListCustomDateFilterFields = [];
            mergedFields.forEach(function(f) {
                if (!f || String(f.type || '').toLowerCase() !== 'datetime') return;
                var label = String(f.label || '').trim();
                if (!label) return;
                projectListCustomDateFilterFields.push({
                    value: 'cf:' + encodeURIComponent(label),
                    label: label
                });
            });
            populateDateRangeFilterFieldSelect();
            updateDateRangeFilterButtonLabel();
        } catch (e) {
            console.warn('Failed to build custom fields for list', e);
        }

        // Migrate legacy column visibility (flat JSON / string booleans / stale keys)
        migrateColumnVisibilityStorageIfNeeded(customFieldColumnDefinitions);

        var fixedColumnConfigs = [
                { 
                    name: 'is_favorite',
                    data: 'is_favorite',
                    orderable: false,
                    render: function(data, type, row) {
                        if (type === 'sort' || type === 'type') {
                            return data || 0;
                        }
                        const isFavorite = row.is_favorite == 1;
                        const starHtml = `<div class="d-flex flex-column align-items-center gap-1 ${REMOVE_FOR_EXCEL_CLASS}"><i class="fa fa-star ${isFavorite ? 'text-warning' : 'text-muted'}" 
                                   style="cursor: pointer; font-size: 1.2em;"
                                   onclick="window.toggleProjectFavorite(${row.id}, this)"
                                   title="${isFavorite ? 'お気に入りから削除' : 'お気に入りに追加'}"></i></div>`;
                        
                        // Collect all badges to display
                        const badges = [];
                        
                        // Start date label
                        const startLabel = getStartDateLabel(row.start_date);
                        if (startLabel) {
                            var startText = (typeof translateText === 'function' ? translateText(startLabel.text) : startLabel.text);
                            if (startText === startLabel.text && (startLabel.text === '開始今日' || startLabel.text === '開始明日')) {
                                startText = (typeof translateText === 'function' ? translateText(startLabel.text === '開始今日' ? 'start_today' : 'start_tomorrow') : startLabel.text);
                                if (startText === 'start_today' || startText === 'start_tomorrow') startText = startLabel.text;
                            }
                            badges.push('<span class="badge ' + startLabel.class + ' ' + REMOVE_FOR_EXCEL_CLASS + '" style="font-size: 0.65rem; padding: 0.15rem 0.35rem; white-space: nowrap;">' + startText + '</span>');
                        }
                        
                        // Overdue / behind-schedule — only one (shared getScheduleJudgment)
                        var primaryJudgment = getProjectPrimaryScheduleJudgment(row);
                        if (primaryJudgment) {
                            var judgmentText = (typeof translateText === 'function' ? translateText(primaryJudgment.textKey) : primaryJudgment.textKey);
                            badges.push('<span class="badge ' + primaryJudgment.className + ' ' + REMOVE_FOR_EXCEL_CLASS + '" style="font-size: 0.65rem; padding: 0.15rem 0.35rem; white-space: nowrap;">' + judgmentText + '</span>');
                        }
                        
                        // Period undecided label — i18n
                        if (isPeriodUndecided(row)) {
                            var undecidedText = (typeof translateText === 'function' ? translateText('期間未定') : '期間未定');
                            badges.push('<span class="badge bg-label-warning ' + REMOVE_FOR_EXCEL_CLASS + '" style="font-size: 0.65rem; padding: 0.15rem 0.35rem; white-space: nowrap;">' + undecidedText + '</span>');
                        }

                        // NEW badge: 作成から6時間未満 (Japan timezone)
                        if (row.created_at) {
                            var nowJst = moment.tz ? moment.tz('Asia/Tokyo') : moment();
                            var created = moment.tz ? moment.tz(row.created_at, 'Asia/Tokyo') : moment(row.created_at);
                            if (created.isValid() && nowJst.diff(created, 'hours', true) < 6) {
                                var newText = (typeof translateText === 'function' ? translateText('NEW') : 'NEW');
                                badges.push('<span class="badge bg-success ' + REMOVE_FOR_EXCEL_CLASS + '" style="font-size: 0.65rem; padding: 0.15rem 0.35rem; white-space: nowrap;">' + newText + '</span>');
                            }
                        }

                        if (badges.length > 0) {
                            return '<div class="d-flex flex-column align-items-center gap-1">' +
                                starHtml +
                                badges.join('') +
                                '</div>';
                        }
                        
                        return starHtml;
                    },
                    title: '',
                    orderable: false,
                    width: '70px'
                },
                { 
                    name: 'id',
                    data: 'id',
                    className: 'project-id-cell',
                    render: function(data, type, row) {
                        return `<div class="d-flex align-items-center project-hover-tasks-trigger" data-project-id="${row.id}">
                                    <a href="detail.php?id=${row.id}" class="text-decoration-none"><span class="project-id border border-primary px-1 py-1 small text-center" style="min-width: 3em; display: inline-block;">${data || '-'}</span></a>
                                </div>`;
                    },
                    title: '<span data-i18n="ID">ID</span>',
                    width: '45px'
                },
                { 
                    name: 'confirmation_notes_caily',
                    data: 'confirmation_notes_caily',
                    width: '250px',
                    className: 'confirmation-notes-column',
                    render: function(data, type, row) {
                        if (type === 'export' || type === 'filter') {
                            return parseConfirmationNotesRawForExport(data);
                        }
                        if (type !== 'display') {
                            return data || '';
                        }
                        // Return empty string, HTML will be set in createdCell
                        return '';
                    },
                    createdCell: function(td, cellData, rowData, row, col) {
                        $(td).attr('data-notes-type', 'caily');
                        // Set HTML trực tiếp để đảm bảo HTML được render đúng cách
                        if (!cellData || cellData === '') {
                            $(td).html(`<div class="empty-notes-cell" data-project-id="${rowData.id}">
                                        <span class="text-muted empty-notes-text">-</span>
                                        <span class="add-note-icon d-none" title="メモを追加" style="cursor: pointer;">
                                            <i class="fa fa-pencil-alt text-primary"></i>
                                        </span>
                                    </div>`);
                            return;
                        }
                        // Định dạng data: "noteId_:_content_|_noteId_:_content_|_..."
                        const notes = cellData.split('_|_').filter(note => note.trim() !== '');
                        if (notes.length === 0) {
                            $(td).html(`<div class="empty-notes-cell" data-project-id="${rowData.id}">
                                        <span class="text-muted empty-notes-text">-</span>
                                        <span class="add-note-icon d-none" title="メモを追加" style="cursor: pointer;">
                                            <i class="fa fa-pencil-alt text-primary"></i>
                                        </span>
                                    </div>`);
                            return;
                        }
                        const html = notes.map(note => buildConfirmationNoteItemHtml(parsePackedConfirmationNote(note))).join('');
                        var $wrap = $(`<div class="confirmation-notes-wrapper" style="max-height: 200px; overflow-y: auto;">${html}</div>`);
                        $(td).empty().append($wrap);
                        initConfirmationNotesSortable($wrap);
                    },
                    title: buildI18nHeaderTitle(getProjectBaseColumnTitle('confirmation_notes_caily', 'CAILYメモ')),
                    orderable: false
                },
                { 
                    name: 'confirmation_notes_guis',
                    data: 'confirmation_notes_guis',
                    width: '250px',
                    className: 'confirmation-notes-column',
                    render: function(data, type, row) {
                        if (type === 'export' || type === 'filter') {
                            return parseConfirmationNotesRawForExport(data);
                        }
                        if (type !== 'display') {
                            return data || '';
                        }
                        // Return empty string, HTML will be set in createdCell
                        return '';
                    },
                    createdCell: function(td, cellData, rowData, row, col) {
                        $(td).attr('data-notes-type', 'guis');
                        // Set HTML trực tiếp để đảm bảo HTML được render đúng cách
                        if (!cellData || cellData === '') {
                            $(td).html(`<div class="empty-notes-cell" data-project-id="${rowData.id}">
                                        <span class="text-muted empty-notes-text">-</span>
                                        <span class="add-note-icon d-none" title="メモを追加" style="cursor: pointer;">
                                            <i class="fa fa-pencil-alt text-primary"></i>
                                        </span>
                                    </div>`);
                            return;
                        }
                        // Định dạng data: "noteId_:_content_|_noteId_:_content_|_..."
                        const notes = cellData.split('_|_').filter(note => note.trim() !== '');
                        if (notes.length === 0) {
                            $(td).html(`<div class="empty-notes-cell" data-project-id="${rowData.id}">
                                        <span class="text-muted empty-notes-text">-</span>
                                        <span class="add-note-icon d-none" title="メモを追加" style="cursor: pointer;">
                                            <i class="fa fa-pencil-alt text-primary"></i>
                                        </span>
                                    </div>`);
                            return;
                        }
                        const html = notes.map(note => buildConfirmationNoteItemHtml(parsePackedConfirmationNote(note))).join('');
                        var $wrap = $(`<div class="confirmation-notes-wrapper" style="max-height: 200px; overflow-y: auto;">${html}</div>`);
                        $(td).empty().append($wrap);
                        initConfirmationNotesSortable($wrap);
                    },
                    title: buildI18nHeaderTitle('GUISメモ'),
                    orderable: false
                },
                {
                    name: 'status',
                    data: 'status',
                    render: function(data, type, row) {
                        // Return original data value for sorting
                        if (type === 'sort' || type === 'type') {
                            return data || '';
                        }
                        // Return HTML for display (i18n: translate status name)
                        const status = statuses.find(s => s.key === data);
                        const label = (status && status.name) ? (typeof translateText === 'function' ? translateText(status.name) : status.name) : (data || '');
                        return `<span class="badge bg-${status?.color || 'secondary'}">${label}</span>`;
                    },
                    title: '<span data-i18n="案件状況">案件状況</span>',
                    orderable: false,
                    width: '70px',
                },
                {
                    name: 'progress',
                    data: 'progress',
                    width: '72px',
                    className: 'project-progress-cell',
                    render: function(data, type, row) {
                        if (type === 'sort' || type === 'type') {
                            return data != null ? parseInt(data, 10) : 0;
                        }
                        const progress = data != null ? parseInt(data, 10) : 0;
                        const color = progress === 100 ? 'success' : 'primary';
                        const completed = parseInt(row.completed_task_count, 10) || 0;
                        const total = parseInt(row.task_count, 10) || 0;
                        const projectId = row && row.id != null ? String(row.id) : '';
                        const taskLabel = typeof translateText === 'function' ? translateText('タスク') : 'タスク';
                        if (isEnergyDepartmentProjectRow(row)) {
                            // タスク進捗: task button only (kept in the Excel export as "done/total")
                            return projectId
                                ? `<a href="task.php?project_id=${projectId}" class="btn btn-xs btn-outline-primary project-hover-tasks-trigger" data-project-id="${projectId}" title="${taskLabel}">` +
                                  `<i class="fas fa-tasks me-1"></i>` +
                                  `<span>${completed}/${total}</span></a>`
                                : '';
                        }
                        const taskBtn = projectId
                            ? `<a href="task.php?project_id=${projectId}" class="btn btn-xs btn-outline-primary mt-1 project-hover-tasks-trigger ${REMOVE_FOR_EXCEL_CLASS}" data-project-id="${projectId}" title="${taskLabel}">` +
                              `<i class="fas fa-tasks me-1"></i>` +
                              `<span>${completed}/${total}</span></a>`
                            : '';
                        return `<div class="progress" style="width: 50px;">
                                    <div class="progress-bar bg-${color}" role="progressbar" 
                                            style="width: ${progress}%" aria-valuenow="${progress}" 
                                            aria-valuemin="0" aria-valuemax="100">
                                    </div>
                                </div>
                                <small class="text-muted d-block">${progress}%</small>
                                ${taskBtn}`;
                    },
                    title: isEnergyDepartmentSelectedForStatus()
                        ? '<span data-i18n="' + ENERGY_PROGRESS_COLUMN_LABEL + '">' + ENERGY_PROGRESS_COLUMN_LABEL + '</span>'
                        : '<span data-i18n="進捗率">進捗率</span>'
                },
                { 
                    name: 'tantou',
                    data: 'tantou',
                    render: function(data, type, row) {
                        if (!data || data === '') {
                            return '<span class="text-muted">-</span>';
                        }
                        // 期待値: 'CAILY' または 'GUIS'
                        if(data === 'CAILY') {
                            return `<span class="badge bg-primary small">${data}</span>`;
                        } else if(data === 'GUIS') {
                            return `<span class="badge bg-secondary small">${data}</span>`;
                        } else {
                            return `<span class="badge bg-secondary small">${data}</span>`;
                        }
                    },
                    title: '<span data-i18n="担当">担当</span>',
                    className: 'tantou-column',
                    width: '60px',
                    visible: false
                },
                {
                    name: 'manager',
                    data: 'manager_id',
                    orderable: false,
                    width: '80px',
                    render: function(data) {
                        return renderListMemberAvatarStack(data);
                    },
                    title: buildI18nHeaderTitle(getProjectBaseColumnTitle('manager', '管理'))
                },
                {
                    name: 'teams',
                    data: 'teams',
                    width: '80px',
                    orderable: false,
                    render: function(data, type, row) {
                        if (!data || data === '') {
                            return '<span class="badge bg-danger" data-i18n="未割り当て">'+translateText("未割り当て")+'</span>';
                        }
                        const ids = typeof data === 'string' ? data.split(',').map(item => item.trim()).filter(item => item) : [String(data)];
                        if (ids.length === 0) return '<span class="badge bg-danger" data-i18n="未割り当て">'+translateText("未割り当て")+'</span>';
                        const labels = ids.map(function(id) { return teamIdToName[id] || id; });
                        return labels.map(function(label) {
                            label = label.replace(/CL意匠/g, 'CL_').replace(/G意匠/g, 'G_');
                            return '<span class="badge bg-label-secondary me-1">' + label + '</span>'; }).join('');
                    },
                    title: '<span data-i18n="チーム">チーム</span>'
                },
                {
                    name: 'members',
                    data: 'assignment_id',
                    orderable: false,
                    render: function(data) {
                        return renderListMemberAvatarStack(data);
                    },
                    width: '80px',
                    title: '<span data-i18n="メンバー">メンバー</span>'
                },
                { 
                    name: 'parent_construction_number',
                    width: '120px',
                    data: 'parent_construction_number',
                    className: 'project-construction-cell',
                    render: function(data, type, row) {
                        if (type === 'sort' || type === 'type' || type === 'filter') {
                            return data || '';
                        }
                        var numberHtml = (!data || data === '')
                            ? '<span class="text-muted"></span>'
                            : '<span class="text-nowrap small">' + escapeHtmlForNote(String(data)) + '</span><br>';
                        var parentUrl = getParentProjectDetailUrl(row && row.parent_project_id);
                        if (!parentUrl) {
                            return numberHtml;
                        }
                        var label = typeof translateText === 'function' ? translateText('建物詳細') : '建物詳細';
                        var parentId = parseInt(row.parent_project_id, 10);
                        var btn = '<a href="' + parentUrl + '"'
                            + ' class="btn btn-xs btn-outline-primary mt-1 project-hover-parent-trigger ' + REMOVE_FOR_EXCEL_CLASS + '"'
                            + ' data-parent-project-id="' + parentId + '">'
                            + '<span>' + escapeHtmlForNote(label) + '</span></a>';
                        return numberHtml + btn;
                    },
                    title: '<span data-i18n="工事番号">工事番号</span>'
                },
                { 
                    name: 'parent_branch_name',
                    width: '60px',
                    data: 'parent_branch_name',
                    render: function(data, type, row) {
                        var company = String(row.effective_company_name || row.parent_company_name || '').trim();
                        var branch = String(data || '').trim();
                        var companyLabel = formatCompanyNameLabel(company);

                        if (!branch && !companyLabel) {
                            return '<span class="text-muted">-</span>';
                        }

                        var displayBranchName = formatBranchNameForDisplay(branch);
                        if (!branch) {
                            return companyLabel;
                        }
                        if (!companyLabel) {
                            return '<span class="small">' + displayBranchName + '</span>';
                        }
                        return '<div class="d-flex flex-column align-items-start gap-1">' +
                            companyLabel +
                            '<span class="small">' + displayBranchName + '</span>' +
                            '</div>';
                    },
                    title: '<span data-i18n="支店名">支店名</span>'
                },
                { 
                    name: 'name',
                    data: 'name',
                    width: '150px',
                    className: 'project-name-cell',
                    render: function(data, type, row) {
                        if (type === 'sort' || type === 'type' || type === 'filter') {
                            return data || '';
                        }
                        var nameText = escapeHtmlForNote(data || '');
                        var projectId = row && row.id != null ? String(row.id) : '';
                        return `<div class="d-flex flex-column align-items-start">
                                    <a href="detail.php?id=${projectId}" class="text-decoration-none small" style="font-weight: bold;">${nameText}</a>
                                </div>`;
                    },
                    title: '<span data-i18n="お施主様名">お施主様名</span>'
                },
                { 
                    name: 'parent_scale',
                    data: 'parent_scale',
                    render: function(data, type, row) {
                        if (!data || data === '') {
                            return '<span class="text-muted">-</span>';
                        }
                        return `<span class="text-nowrap small">${data}</span>`;
                    },
                    title: '<span data-i18n="規模">規模</span>',
                    visible: false,
                    width: '60px'
                },
                { 
                    name: 'parent_type1',
                    data: 'parent_type1',
                    render: function(data, type, row) {
                        if (!data || data === '') {
                            return '<span class="text-muted">-</span>';
                        }
                        // Handle comma-separated values
                        if (typeof data === 'string' && data.includes(',')) {
                            const items = data.split(',').map(item => item.trim()).filter(item => item);
                            return items.map(item => `<span class="badge bg-info me-1">${item}</span>`).join('');
                        }
                        return `<span class="badge bg-info small">${data}</span>`;
                    },
                    title: '<span data-i18n="種類1">種類1</span>',
                    visible: false,
                    width: '60px'
                },
                { 
                    name: 'project_order_type',
                    data: 'project_order_type',
                    render: function(data, type, row) {
                        const getOrderTypeBadgeClass = function(orderType) {
                            const t = String(orderType).trim();
                            switch (t) {
                                case '修正':
                                    return 'bg-warning';
                                case '新規':
                                    return 'bg-primary';
                                case '新規修正':
                                    return 'bg-success';
                                case '変更':
                                    return 'bg-danger';
                                default:
                                    return 'bg-info';
                            }
                        };

                        let items = [];
                        if (!data || data === '') {
                            items = [];
                        } else if (typeof data === 'string') {
                            const splitItems = data.split(',').map(item => item.trim()).filter(item => item);
                            if (splitItems.length > 0) {
                                items = splitItems;
                            } else {
                                try {
                                    const decoded = decodeHtmlEntities(data);
                                    const arr = JSON.parse(decoded);
                                    if (Array.isArray(arr)) {
                                        items = arr.map(item => String(item).trim()).filter(item => item);
                                    }
                                } catch (e) {
                                    const one = String(data).trim();
                                    if (one) items = [one];
                                }
                            }
                        } else if (Array.isArray(data)) {
                            items = data.map(item => String(item).trim()).filter(item => item);
                        }

                        if (type === 'sort' || type === 'type') {
                            return items.join(', ') || '';
                        }
                        if (items.length === 0) {
                            return '<span class="text-muted">-</span>';
                        }
                        return '<div class="d-flex flex-column gap-1 align-items-start">' +
                            items.map(item => {
                                const badgeClass = getOrderTypeBadgeClass(item);
                                return `<span class="badge ${badgeClass} small">${item}</span>`;
                            }).join('') +
                            '</div>';
                    },
                    title: '<span data-i18n="受注形態">受注形態</span>',
                    className: 'project-order-type-column',
                    width: '100px'
                },
                { 
                    name: 'parent_type2',
                    data: 'parent_type2',
                    render: function(data, type, row) {
                        if (!data || data === '') {
                            return '<span class="text-muted">-</span>';
                        }
                        // Handle comma-separated values
                        if (typeof data === 'string' && data.includes(',')) {
                            const items = data.split(',').map(item => item.trim()).filter(item => item);
                            return items.map(item => `<span class="badge bg-info small me-1">${item}</span>`).join('');
                        }
                        return `<span class="badge bg-info small">${data}</span>`;
                    },
                    title: '<span data-i18n="住宅種類">住宅種類</span>',
                    visible: false,
                    width: '60px'

                },
                {
                    name: 'parent_type3',
                    data: 'parent_type3',
                    render: function(data, type, row) {
                        if (!type2IncludesNonResidential(row && row.parent_type2)) {
                            return '<span class="text-muted">-</span>';
                        }
                        const label = formatNonResidentialMainUseLabel(data);
                        if (!label) {
                            return '<span class="text-muted">-</span>';
                        }
                        if (type === 'sort' || type === 'type' || type === 'filter') {
                            return label;
                        }
                        return `<span class="text-nowrap small">${escapeHtmlForNote(label)}</span>`;
                    },
                    title: '<span data-i18n="非住宅の主要用途">非住宅の主要用途</span>',
                    visible: false,
                    width: '140px'
                },
                {
                    name: 'parent_features',
                    data: 'parent_features',
                    render: function(data, type, row) {
                        var labels = formatParentFeatureLabels(data, row && row.parent_type2);
                        if (!labels.length) {
                            return '<span class="text-muted">-</span>';
                        }
                        if (type === 'sort' || type === 'type' || type === 'filter') {
                            return labels.join(', ');
                        }
                        return labels.map(function(item) {
                            return '<span class="badge badge-outline-primary small me-1">' + escapeHtmlForNote(item) + '</span>';
                        }).join('');
                    },
                    title: '<span data-i18n="特徴">特徴</span>',
                    visible: false,
                    width: '160px'
                },
                {
                    name: 'parent_application_review_agency',
                    data: 'parent_application_review_agency',
                    render: function(data, type, row) {
                        var value = String(data || '').trim();
                        if (!value) {
                            return '<span class="text-muted">-</span>';
                        }
                        if (type === 'sort' || type === 'type' || type === 'filter') {
                            return value;
                        }
                        return value.split(',').map(function(item) { return item.trim(); }).filter(Boolean).map(function(item) {
                            return '<span class="badge badge-outline-primary small me-1">' + escapeHtmlForNote(item) + '</span>';
                        }).join('') || '<span class="text-muted">-</span>';
                    },
                    title: '<span data-i18n="申請提出先の審査機関">申請提出先の審査機関</span>',
                    visible: false,
                    width: '160px'
                },
                {
                    name: 'parent_bels_zeh_grade',
                    data: 'parent_bels_zeh_grade',
                    render: function(data, type, row) {
                        var label = formatBelsZehGradeLabel(data);
                        if (!label) {
                            return '<span class="text-muted">-</span>';
                        }
                        if (type === 'sort' || type === 'type' || type === 'filter') {
                            return label;
                        }
                        return '<span class="text-nowrap small">' + escapeHtmlForNote(label) + '</span>';
                    },
                    title: '<span data-i18n="BELSのZEH等級">BELSのZEH等級</span>',
                    visible: false,
                    width: '140px'
                },
                {
                    // 省エネ向け資料 (省エネ tab only). Choices the department keeps as composite custom
                    // fields (意匠図 / 設備図 / 配置図) have their own columns and are left out here.
                    name: 'energy_materials',
                    data: 'energy_materials',
                    render: function(data, type, row) {
                        var ownColumns = {};
                        (customFieldColumnDefinitions || []).forEach(function(c) {
                            ownColumns[String(c.label || '').trim()] = true;
                        });
                        var memo = String((row && row.energy_materials_memo) || '').trim();
                        var items = String(data || '').split(',').map(function(item) {
                            return item.trim();
                        }).filter(function(item) {
                            return item && !ownColumns[item];
                        });
                        if (!items.length) {
                            return (type === 'display') ? '<span class="text-muted">-</span>' : '';
                        }
                        if (type === 'sort' || type === 'type' || type === 'filter') {
                            return items.map(function(item) {
                                return (item === 'その他' && memo) ? item + '(' + memo + ')' : item;
                            }).join(', ');
                        }
                        return items.map(function(item) {
                            var text = (item === 'その他' && memo) ? item + '(' + memo + ')' : item;
                            return '<span class="badge badge-outline-primary small me-1">' + escapeHtmlForNote(text) + '</span>';
                        }).join('');
                    },
                    title: '<span data-i18n="省エネ向け資料">省エネ向け資料</span>',
                    visible: false,
                    width: '180px'
                },
                {
                    name: 'yotei',
                    data: 'yotei',
                    width: '110px',
                    title: '<span data-i18n="予定工程">予定工程</span>',
                    render: function(data, type, row) {
                        var text = '';
                        if (typeof window.YoteiField !== 'undefined') {
                            text = window.YoteiField.displayOf(data);
                        } else if (data && typeof data === 'object' && data.display) {
                            text = data.display;
                        } else if (typeof data === 'string') {
                            text = data;
                        }
                        if (type === 'sort' || type === 'type') {
                            if (data && typeof data === 'object' && data.sort_start) return data.sort_start;
                            return text || '';
                        }
                        return text ? '<span class="text-muted small">' + String(text).replace(/</g, '&lt;') + '</span>' : '<span class="text-muted">-</span>';
                    }
                },
                { 
                    name: 'start_date',
                    data: 'start_date',
                    width: '80px',
                    title: '<span data-i18n="開始日">開始日</span>', render: function(data, type, row) {
                    if(data) {
                        var vnTip = (typeof window.formatVietnamTimeTooltip === 'function') ? window.formatVietnamTimeTooltip(data) : '';
                        var rawEsc = String(data).replace(/"/g, '&quot;').replace(/</g, '&lt;');
                        var attrs = ' data-time="' + rawEsc + '"' + (typeof getTodoDataAttrs === 'function' ? getTodoDataAttrs(row, '開始日') : '');
                        if (vnTip) attrs += ' data-bs-toggle="tooltip" data-bs-title="' + vnTip.replace(/"/g, '&quot;') + '"';
                        return '<span class="text-muted small"' + attrs + '>' + formatDateTimeWithLineBreak(data) + '</span>';
                    } else {
                        return '-';
                    }
                }},
        ];
        var tailColumnConfigs = [
                {
                    name: 'caily_nouki',
                    data: 'caily_nouki',
                    render: function(data, type, row) {
                        // 省エネ departments do not use CAILY納期 (rows of other tabs, e.g. a mixed list)
                        if (isEnergyDepartmentProjectRow(row)) {
                            return type === 'display' ? '<span class="text-muted">-</span>' : '';
                        }
                        // Luôn tính statusBadge trước (từ row), kể cả khi caily_nouki rỗng → vẫn hiện 納品済み
                        var statusBadge = '';
                        var isDelivered = false;
                        var statusVal = row && (row.caily_nouki_status !== undefined && row.caily_nouki_status !== null ? row.caily_nouki_status : '');
                        if (statusVal !== '' && String(statusVal).trim() !== '') {
                            var statusEsc = String(statusVal).replace(/"/g, '&quot;').replace(/</g, '&lt;');
                            statusBadge = '<span class="badge bg-label-success mt-1 ' + REMOVE_FOR_EXCEL_CLASS + '" style="font-size: 0.7rem; padding: 0.2rem 0.4rem;">' + (typeof translateText === 'function' ? translateText(statusEsc) : statusEsc) + '</span>';
                            if (String(statusVal).indexOf('納品済み') !== -1) {
                                isDelivered = true;
                            }
                        }

                        var hasNoDate = !data || (typeof data === 'string' && data.trim() === '');
                        if (hasNoDate) {
                            return statusBadge ? '<div class="d-flex flex-column"><span class="text-muted small">-</span>' + statusBadge + '</div>' : '<span class="text-muted">-</span>';
                        }

                        var vnTip = (typeof window.formatVietnamTimeTooltip === 'function') ? window.formatVietnamTimeTooltip(data) : '';
                        var rawEsc = String(data).replace(/"/g, '&quot;').replace(/</g, '&lt;');
                        var attrs = ' data-time="' + rawEsc + '"' + (typeof getTodoDataAttrs === 'function' ? getTodoDataAttrs(row, 'CAILY納期') : '');
                        if (vnTip) attrs += ' data-bs-toggle="tooltip" data-bs-title="' + vnTip.replace(/"/g, '&quot;') + '"';
                        const dateStr = formatDateTimeWithLineBreak(data);

                        if (isDelivered) {
                            return '<div class="d-flex flex-column">' +
                                '<span class="text-muted small"' + attrs + '>' + dateStr + '</span>' +
                                statusBadge +
                            '</div>';
                        }

                        const timeRemaining = getTimeRemaining(data, row.status, { isDelivered: isDelivered });
                        if (timeRemaining) {
                            const pulseClass = timeRemaining.isOverdue ? 'pulse-animation' : '';
                            const titleText = timeRemaining.isOverdue
                                ? (typeof i18next !== 'undefined' && i18next.isInitialized ? i18next.t('期限を超過しています') : '期限を超過しています')
                                : (typeof i18next !== 'undefined' && i18next.isInitialized ? i18next.t('残り時間') : '残り時間');
                            return '<div class="d-flex flex-column">' +
                                        '<span class="text-muted small"' + attrs + '>' + dateStr + '</span>' +
                                        '<span class="badge ' + timeRemaining.class + ' ' + pulseClass + ' mt-1 time-remaining-badge ' + REMOVE_FOR_EXCEL_CLASS + '" ' +
                                             'title="' + (timeRemaining.fullText ? timeRemaining.fullText.replace(/"/g, '&quot;') : titleText.replace(/"/g, '&quot;')) + '" ' +
                                             'style="font-size: 0.7rem; padding: 0.2rem 0.4rem; max-width: 70px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">' +
                                             timeRemaining.text +
                                        '</span>' +
                                        renderScheduleJudgmentBadgeHtml(row, data, { isDelivered: isDelivered }) +
                                        statusBadge +
                                    '</div>';
                        } else {
                            return '<div class="d-flex flex-column">' +
                                '<span class="small text-muted"' + attrs + '>' + dateStr + '</span>' +
                                renderScheduleJudgmentBadgeHtml(row, data, { isDelivered: isDelivered }) +
                                statusBadge +
                            '</div>';
                        }
                    },
                    title: buildI18nHeaderTitle('CAILY納期'),
                    className: 'caily-nouki-column',
                    width: '80px',
                    visible: false
                },
                {
                    name: 'guis_nouki',
                    data: 'guis_nouki',
                    render: function(data, type, row) {
                        // 省エネ departments do not use GUIS納期
                        if (isEnergyDepartmentProjectRow(row)) {
                            return type === 'display' ? '<span class="text-muted">-</span>' : '';
                        }
                        // Luôn tính statusBadge trước (từ row), kể cả khi guis_nouki rỗng → vẫn hiện 納品済み
                        var statusBadge = '';
                        var isDelivered = false;
                        var statusVal = row && (row.guis_nouki_status !== undefined && row.guis_nouki_status !== null ? row.guis_nouki_status : '');
                        if (statusVal !== '' && String(statusVal).trim() !== '') {
                            var statusEsc = String(statusVal).replace(/"/g, '&quot;').replace(/</g, '&lt;');
                            statusBadge = '<span class="badge bg-label-success mt-1 ' + REMOVE_FOR_EXCEL_CLASS + '" style="font-size: 0.7rem; padding: 0.2rem 0.4rem;">' + (typeof translateText === 'function' ? translateText(statusEsc) : statusEsc) + '</span>';
                            if (String(statusVal).indexOf('納品済み') !== -1) {
                                isDelivered = true;
                            }
                        }

                        var hasNoDate = !data || (typeof data === 'string' && data.trim() === '');
                        if (hasNoDate) {
                            return statusBadge ? '<div class="d-flex flex-column"><span class="text-muted small">-</span>' + statusBadge + '</div>' : '<span class="text-muted">-</span>';
                        }

                        var vnTip = (typeof window.formatVietnamTimeTooltip === 'function') ? window.formatVietnamTimeTooltip(data) : '';
                        var rawEsc = String(data).replace(/"/g, '&quot;').replace(/</g, '&lt;');
                        var attrs = ' data-time="' + rawEsc + '"' + (typeof getTodoDataAttrs === 'function' ? getTodoDataAttrs(row, 'GUIS納期') : '');
                        if (vnTip) attrs += ' data-bs-toggle="tooltip" data-bs-title="' + vnTip.replace(/"/g, '&quot;') + '"';
                        const timeRemaining = getTimeRemaining(data, row.status, { isDelivered: isDelivered });
                        const dateStr = formatDateTimeWithLineBreak(data);

                        if (isDelivered) {
                            return '<div class="d-flex flex-column">' +
                                '<span class="text-muted small"' + attrs + '>' + dateStr + '</span>' +
                                statusBadge +
                            '</div>';
                        }
                        if (timeRemaining) {
                            const pulseClass = timeRemaining.isOverdue ? 'pulse-animation' : '';
                            const titleText = timeRemaining.isOverdue
                                ? (typeof i18next !== 'undefined' && i18next.isInitialized ? i18next.t('期限を超過しています') : '期限を超過しています')
                                : (typeof i18next !== 'undefined' && i18next.isInitialized ? i18next.t('残り時間') : '残り時間');
                            return '<div class="d-flex flex-column">' +
                                        '<span class="text-muted small"' + attrs + '>' + dateStr + '</span>' +
                                        '<span class="badge ' + timeRemaining.class + ' ' + pulseClass + ' mt-1 time-remaining-badge ' + REMOVE_FOR_EXCEL_CLASS + '" ' +
                                             'title="' + (timeRemaining.fullText ? timeRemaining.fullText.replace(/"/g, '&quot;') : titleText.replace(/"/g, '&quot;')) + '" ' +
                                             'style="font-size: 0.7rem; padding: 0.2rem 0.4rem; max-width: 70px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">' +
                                             timeRemaining.text +
                                        '</span>' +
                                        renderScheduleJudgmentBadgeHtml(row, data, { isDelivered: isDelivered }) +
                                        statusBadge +
                                    '</div>';
                        } else {
                            return '<div class="d-flex flex-column">' +
                                '<span class="small text-muted"' + attrs + '>' + dateStr + '</span>' +
                                renderScheduleJudgmentBadgeHtml(row, data, { isDelivered: isDelivered }) +
                                statusBadge +
                            '</div>';
                        }
                    },
                    title: buildI18nHeaderTitle('GUIS納期'),
                    className: 'guis-nouki-column',
                    width: '80px',
                    visible: false
                },
                { name: 'end_date', 
                data: 'end_date',
                width: '80px',
                title: buildI18nHeaderTitle('期限日'),
                render: function(data, type, row) {
                    if(data) {
                        var vnTip = (typeof window.formatVietnamTimeTooltip === 'function') ? window.formatVietnamTimeTooltip(data) : '';
                        var rawEsc = String(data).replace(/"/g, '&quot;').replace(/</g, '&lt;');
                        var attrs = ' data-time="' + rawEsc + '"' + (typeof getTodoDataAttrs === 'function' ? getTodoDataAttrs(row, '期限日') : '');
                        if (vnTip) attrs += ' data-bs-toggle="tooltip" data-bs-title="' + vnTip.replace(/"/g, '&quot;') + '"';
                        const timeRemaining = getTimeRemaining(data, row.status, { isDelivered: isProjectNoukiDelivered(row) });
                        const dateStr = formatDateTimeWithLineBreak(data);
                        
                        if (timeRemaining) {
                            const pulseClass = timeRemaining.isOverdue ? 'pulse-animation' : '';
                            const titleText = timeRemaining.isOverdue 
                                ? (typeof i18next !== 'undefined' && i18next.isInitialized ? i18next.t('期限を超過しています') : '期限を超過しています')
                                : (typeof i18next !== 'undefined' && i18next.isInitialized ? i18next.t('残り時間') : '残り時間');
                            return '<div class="d-flex flex-column">' +
                                        '<span class="text-muted small"' + attrs + '>' + dateStr + '</span>' +
                                        '<span class="badge ' + timeRemaining.class + ' ' + pulseClass + ' mt-1 time-remaining-badge ' + REMOVE_FOR_EXCEL_CLASS + '" ' +
                                             'title="' + (timeRemaining.fullText ? timeRemaining.fullText.replace(/"/g, '&quot;') : titleText.replace(/"/g, '&quot;')) + '" ' +
                                             'style="font-size: 0.7rem; padding: 0.2rem 0.4rem; max-width: 70px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">' +
                                             timeRemaining.text +
                                        '</span>' +
                                    '</div>';
                        } else {
                            return '<span class="text-muted small"' + attrs + '>' + dateStr + '</span>';
                        }
                    } else {
                        return '-';
                    }
                }, className: 'end-date-column'},
                {
                    name: 'other_dept_nouki',
                    data: 'other_dept_nouki_list',
                    orderable: false,
                    render: function(data, type, row) {
                        if (type === 'sort' || type === 'type' || type === 'filter') {
                            if (!Array.isArray(data) || !data.length) return '';
                            return data.map(function(item) {
                                var label = getOtherDeptNoukiCombinedLabel(item);
                                var dateStr = formatOtherDeptNoukiDate(item && item.deadline);
                                var mark = item && OTHER_DEPT_NOUKI_CLOSED_LABELS[item.status]
                                    ? OTHER_DEPT_NOUKI_CLOSED_LABELS[item.status]
                                    : (isProjectNoukiDelivered(item) ? '納品済み' : '');
                                return label + ' ' + dateStr + (mark ? '（' + mark + '）' : '');
                            }).join(' / ');
                        }
                        return renderOtherDeptNoukiListCell(row);
                    },
                    title: buildI18nHeaderTitle('他部署の納期'),
                    className: 'other-dept-nouki-column',
                    width: '120px',
                    visible: true
                },
                {
                    name: 'priority',
                    data: 'priority',
                    render: function(data, type, row) {
                        // Return original data value for sorting
                        if (type === 'sort' || type === 'type') {
                            return data || '';
                        }
                        // Return HTML for display
                        const priority = priorities.find(priority => priority.key === data);
                        return `<span class="badge bg-${priority?.color || 'secondary'}">${translateText(priority?.name || data)}</span>`;
                    },
                    title: '<span data-i18n="優先度">優先度</span>',
                    className: 'priority-column',
                    width: '80px'
                },
                {
                    name: 'estimate_date',
                    data: 'estimate_date',
                    render: renderProjectListDateCell,
                    title: '<span data-i18n="見積日">見積日</span>',
                    visible: false,
                    className: 'estimate-date-column',
                    width: '80px'
                },
                {
                    name: 'amount',
                    data: 'amount',
                    render: renderProjectListMoneyCell,
                    title: '<span data-i18n="見積金額">見積金額</span>',
                    visible: false,
                    width: '80px'
                },
                {
                    name: 'estimate_status',
                    data: 'estimate_status',
                    render: function(data, type) {
                        if (type === 'sort' || type === 'type') {
                            return normalizeBusinessDocumentStatusValue(data);
                        }
                        return renderBusinessDocumentStatusBadge(data, BUSINESS_ESTIMATE_STATUSES);
                    },
                    title: '<span data-i18n="見積状況">見積状況</span>',
                    visible: false,
                    className: 'estimate-status-column',
                    width: '80px'
                },
                {
                    name: 'invoice_date',
                    data: 'invoice_date',
                    render: renderProjectListDateCell,
                    title: '<span data-i18n="請求日">請求日</span>',
                    visible: false,
                    className: 'invoice-date-column',
                    width: '80px'
                },
                {
                    name: 'invoice_status',
                    data: 'invoice_status',
                    render: function(data, type) {
                        if (type === 'sort' || type === 'type') {
                            return normalizeBusinessDocumentStatusValue(data);
                        }
                        return renderBusinessDocumentStatusBadge(data, BUSINESS_INVOICE_STATUSES);
                    },
                    title: '<span data-i18n="請求状況">請求状況</span>',
                    visible: false,
                    className: 'invoice-status-column',
                    width: '80px'
                },
                {
                    name: 'invoice_amount',
                    data: 'invoice_amount',
                    render: renderProjectListMoneyCell,
                    title: '<span data-i18n="請求金額">請求金額</span>',
                    visible: false,
                    className: 'invoice-amount-column',
                    width: '80px'
                },
                {
                    name: 'payment_note',
                    data: 'payment_note',
                    render: function(data, type) {
                        if (type === 'sort' || type === 'type') {
                            return data || '';
                        }
                        var text = String(data || '').trim();
                        if (!text) return '<span class="text-muted">-</span>';
                        return '<span class="small" title="' + escapeHtmlForNote(text) + '">' + escapeHtmlForNote(text) + '</span>';
                    },
                    title: '<span data-i18n="決済備考">決済備考</span>',
                    visible: false,
                    className: 'payment-note-column',
                    width: '80px'
                },
                { 
                    name: 'customer_info',
                    data: 'name',
                    width: '100px',
                    render: function(data, type, row) {
                        var company = String(row.effective_company_name || '').trim();
                        var branch = String(row.parent_branch_name || '').trim();
                        var contact = String(row.effective_contact_name || '').trim();
                        if (!contact && row.customer_name) {
                            contact = String(row.customer_name).trim();
                        }
                        var customerId = parseInt(String(row.effective_customer_id || '').split(',')[0], 10) || 0;
                        if (!customerId) {
                            // Fall back only within the same source (own vs parent)
                            var hasOwn = row.has_own_customer == 1 || row.has_own_customer === '1';
                            if (hasOwn) {
                                customerId = parseInt(String(row.customer_id || '').split(',')[0], 10) || 0;
                            } else {
                                customerId = parseInt(String(row.parent_customer_id || row.customer_id || '').split(',')[0], 10) || 0;
                                if (!company) company = String(row.parent_company_name || '').trim();
                                if (!contact) contact = String(row.parent_contact_name || '').trim();
                                if (!branch) branch = String(row.parent_project_branch_name || '').trim();
                            }
                        }
                        if (!company && !branch && !contact) {
                            return '<span class="text-muted">-</span>';
                        }
                        var parts = [];
                        if (company) {
                            parts.push('<small class="text-muted d-block">' + escapeHtmlForNote(company) + '</small>');
                        }
                        if (branch) {
                            parts.push('<small class="text-muted d-block">' + escapeHtmlForNote(branch) + '</small>');
                        }
                        if (contact) {
                            if (customerId > 0) {
                                parts.push(
                                    '<button type="button" class="js-open-customer-info btn btn-link btn-sm p-0 align-baseline text-decoration-underline"'
                                    + ' data-customer-id="' + customerId + '"'
                                    + ' title="' + escapeHtmlForNote('顧客情報') + '"'
                                    + ' onclick="return window.openProjectListCustomerInfo && window.openProjectListCustomerInfo(this, event);">'
                                    + escapeHtmlForNote(contact)
                                    + '</button>'
                                );
                            } else {
                                parts.push('<small class="text-muted d-block">' + escapeHtmlForNote(contact) + '</small>');
                            }
                        }
                        return '<div class="d-flex align-items-start justify-content-start flex-column mt-1">' + parts.join('') + '</div>';
                    },
                    title: '<span data-i18n="顧客情報">顧客情報</span>'
                },
                { 
                    name: 'parent_guis_receiver',
                    data: 'parent_guis_receiver',
                    render: function(data, type, row) {
                        if (!data || data === '') {
                            return '<span class="text-muted">-</span>';
                        }
                        return `<span class="text-nowrap small">${data}</span>`;
                    },
                    title: '<span data-i18n="GUIS 受付者">GUIS 受付者</span>',
                    width: '80px',
                    visible: false
                }
        ];
        var tailForTable = tailColumnConfigs;
        if (isCailyBranchUser()) {
            tailForTable = tailColumnConfigs.filter(function(c) {
                if (c.name === 'end_date' || c.name === 'guis_nouki') return true;
                return !CAILY_HIDDEN_COLUMN_KEYS[c.name];
            });
        }
        if (!canViewProjectDirectorColumns()) {
            tailForTable = tailForTable.filter(function(c) {
                return !isProjectDirectorColumn(c.name);
            });
        }
        if (namedDefaultTaskColumnConfigs && namedDefaultTaskColumnConfigs.length) {
            var otherDeptIdx = -1;
            for (var ndi = 0; ndi < fixedColumnConfigs.length; ndi++) {
                if (fixedColumnConfigs[ndi].name === 'other_dept_nouki') {
                    otherDeptIdx = ndi;
                    break;
                }
            }
            var insertAt = otherDeptIdx >= 0 ? otherDeptIdx + 1 : fixedColumnConfigs.length;
            fixedColumnConfigs = fixedColumnConfigs.slice(0, insertAt)
                .concat(namedDefaultTaskColumnConfigs)
                .concat(fixedColumnConfigs.slice(insertAt));
        }
        var defaultColumnKeys = fixedColumnConfigs.map(function(c) { return c.name; }).concat(customColumnConfigs.map(function(c) { return c.name; })).concat(tailForTable.map(function(c) { return c.name; }));
        var depIdForColumnOrder = app.selectedDepartment && app.selectedDepartment.id;
        var mergedColumnKeys = mergeColumnKeyOrder(
            (loadProjectColumnOrder(depIdForColumnOrder) || []).map(migrateNamedDefaultTaskColumnKey),
            defaultColumnKeys
        );
        var savedColumnWidths = loadProjectColumnWidths(depIdForColumnOrder);
        // Bake saved visibility into column defs so first serverSide ajax matches UI (no post-init draw)
        var columnVisibilityForInit = loadColumnVisibilityFromLocalStorage(customFieldColumnDefinitions);
        var defaultVisibilityForInit = getDefaultColumnVisibility(customFieldColumnDefinitions);
        var projectColumnRegistry = {};
        fixedColumnConfigs.forEach(function(c) { projectColumnRegistry[c.name] = c; });
        customColumnConfigs.forEach(function(c) { projectColumnRegistry[c.name] = c; });
        tailColumnConfigs.forEach(function(c) { projectColumnRegistry[c.name] = c; });
        var orderedColumns = mergedColumnKeys.map(function(k) {
            var col = projectColumnRegistry[k];
            if (!col) return null;
            var defaultVis = defaultVisibilityForInit[k] !== undefined
                ? defaultVisibilityForInit[k]
                : (col.visible !== false);
            var isVisible = normalizeColumnVisibilityBool(columnVisibilityForInit[k], defaultVis);
            // Newly configured default-task columns: show unless user explicitly hid them
            if (isNamedDefaultTaskColumn(k) && columnVisibilityForInit[k] === undefined
                && (defaultVisibilityForInit[k] === undefined || defaultVisibilityForInit[k])) {
                isVisible = true;
            }
            if (isCailyBranchUser()
                && (k === 'end_date' || k === 'guis_nouki')
                && !canViewEndDateColumn()) {
                isVisible = false;
            }
            // 省エネ tab: チーム / メンバー stay in the table definition but are never shown
            if (isColumnHiddenForEnergyDepartment(k)) {
                isVisible = false;
            }
            var out = Object.assign({}, col, { visible: isVisible });
            if (savedColumnWidths[k]) {
                out.width = savedColumnWidths[k] + 'px';
            }
            return out;
        }).filter(Boolean);
        var defaultOrder = getProjectListDefaultOrder(mergedColumnKeys);

        if (!isProjectTableInitStillValid(initId)) return;
        // Safety: never call DataTable() on an already-initialised node (tn/3)
        if (!document.getElementById('projectTable')) {
            resetProjectTableDom();
        }
        if ($.fn.DataTable.isDataTable('#projectTable')) {
            try {
                var existingDt = $('#projectTable').DataTable();
                var existingSettings = existingDt.settings();
                if (existingSettings && existingSettings[0] && existingSettings[0].jqXHR
                    && typeof existingSettings[0].jqXHR.abort === 'function') {
                    try { existingSettings[0].jqXHR.abort(); } catch (eAbort) {}
                }
                existingDt.destroy();
            } catch (eDestroy) { /* ignore */ }
            resetProjectTableDom();
            projectTable = null;
        }
        if (!isProjectTableInitStillValid(initId)) return;
        if (!document.getElementById('projectTable')) {
            resetProjectTableDom();
        }

        projectTable = $('#projectTable').DataTable({
            serverSide: true,
            processing: true,
            ajax: {
                url: '/api/index.php',
                type: 'GET',
                data: function(d) {
                    lastRequestedFilterSignature = getProjectFilterFormSignature();
                    // Thu thập filter từ form
                    const filterBusinessDocumentStatus = canViewProjectDirectorColumns() ? $('#filterBusinessDocumentStatus').val() : '';
                    const filterDeliveryStatus = energyTabFilterValue($('#filterDeliveryStatus').val(), '');
                    const filterYoteiMonth = $('#filterYoteiMonth').val();
                    const filterPriority = $('#filterPriority').val();
                    const filterProgress = energyTabFilterValue($('#filterProgress').val(), '');
                    const filterTimeLeft = $('#filterTimeLeft').val();
                    // task 期限 fields only on the 省エネ tab; CAILY納期 / GUIS納期 not there
                    let filterDateField = $('#filterDateField').val() || '';
                    if (!isDateFilterFieldAvailableOnTab(filterDateField)) {
                        filterDateField = '';
                    }
                    const filterDateFrom = normalizeFilterYmd($('#filterDateFrom').val()) || '';
                    const filterDateTo = normalizeFilterYmd($('#filterDateTo').val()) || '';
                    const filterProjectOrderType = projectOrderTypeFilterValueForTab($('#filterProjectOrderType').val());
                    const filterTeam = energyTabFilterValue(formatFilterTeamForApi(getFilterTeamValue()), '');
                    const filterCompany = formatFilterCompanyForApi(getFilterCompanyValue());
                    const filterTantou = energyTabFilterValue($('#filterTantou').val(), '');
                    const filterAssignee = formatFilterAssigneeForApi(getFilterAssigneeValue());
                    lastRequestedFilterAssignee = filterAssignee;
                    const filterNoDates = $('#filterNoDates').is(':checked') ? 1 : 0;
                    const filterKeyword = normalizeFilterKeyword($('#filterKeyword').val());
                    const filterProjectId = $('#filterProjectId').val();
                    const showInactive = $('#showInactiveSwitch').is(':checked') ? 1 : 0;
                    const keepFiltersWithKeyword = $('#keepFiltersWithKeywordSwitch').is(':checked') ? 1 : 0;
                    const sortByStatus = $('#sortByStatusSwitch').length
                        ? ($('#sortByStatusSwitch').is(':checked') ? 1 : 0)
                        : 1;
                    const orderPayload = resolveProjectListOrderPayload(d);
                    const myProjects = $('#filterMyProjects').is(':checked') ? 1 : 0;
                    const favoritesOnly = $('#filterFavoritesOnly').is(':checked') ? 1 : 0;
                    return {
                        model: 'project',
                        method: 'list',
                        department_id: app.selectedDepartment?.id,
                        status: getSelectedStatusKeysFromApp().join(',') || undefined,
                        draw: d.draw,
                        start: d.start,
                        length: d.length,
                        search: d.search.value,
                        order_column: orderPayload.order_column,
                        order_dir: orderPayload.order_dir,
                        filterBusinessDocumentStatus,
                        filterDeliveryStatus,
                        filterYoteiMonth,
                        filterPriority,
                        filterProgress,
                        filterTimeLeft,
                        filterDateField,
                        filterDateFrom,
                        filterDateTo,
                        filterProjectOrderType,
                        filterTeam,
                        filterCompany,
                        filterTantou,
                        filterAssignee,
                        filterNoDates,
                        my_projects: myProjects,
                        filterKeyword,
                        filterProjectId,
                        showInactive,
                        keepFiltersWithKeyword,
                        sortByStatus,
                        favorites_only: favoritesOnly
                    };
                },
                dataSrc: function(response) {
                    return response.data || [];
                },
                // An auto refresh that gets an error / non-JSON (e.g. expired session) would empty
                // the table (page jumps to the top) and alert — keep the rows on screen instead.
                dataFilter: function(raw) {
                    if (!projectListAutoRefreshInFlight || !projectListLastGoodJson) {
                        return raw;
                    }
                    if (isValidProjectListResponse(safeParseJson(raw))) {
                        return raw;
                    }
                    console.warn('[project-list] auto refresh: invalid list response, keeping current rows');
                    var keep = Object.assign({}, projectListLastGoodJson);
                    delete keep.draw;
                    return JSON.stringify(keep);
                }
            },
            paging: true,
            info: true,
            searching: false,
            
            dom: '<"row"<"col"l><"col text-end"p>>rti',
            scrollX: true,
            autoWidth: false,
            //scrollY: Math.round(window.innerHeight * 0.8) + 'px',
            columns: orderedColumns,
            colReorder: true,
            order: defaultOrder,
           
            pageLength: 100,
            lengthMenu: [[25, 50, 100, 200, -1], [25, 50, 100, 200, 'すべて']],
            ordering: false,
            responsive: false,
            language: {
                search: '<span data-i18n="検索">検索</span>:',
                lengthMenu: '<span data-i18n="表示">表示</span>: _MENU_',
                info: '<span data-i18n="合計">合計</span>: _TOTAL_ <span data-i18n="件中">件中</span> _START_ <span data-i18n="から">から</span> _END_ <span data-i18n="まで">まで</span>',
                processing: '<div class="pl-processing-box">' +
                    '<div class="spinner-border text-primary mb-2" style="width: 3rem; height: 3rem;"></div>' +
                    '<div class="text-muted" data-i18n="データを読み込み中...">データを読み込み中...</div>' +
                    '</div>',
                paginate: {
                    first: '<span data-i18n="先頭">先頭</span>',
                    previous: '<span data-i18n="前">前</span>',
                    next: '<span data-i18n="次">次</span>',
                    last: '<span data-i18n="最終">最終</span>'
                }
            },
            createdRow: function(row, data, dataIndex) {
                // Set background color based on status
                if (data.status) {
                    const status = statuses.find(s => s.key === data.status);
                    if (status) {
                        if (status.key === 'waiting_documents') {
                            $(row).addClass('table-row-status-waiting-documents');
                        } else {
                        $(row).addClass(`table-row-status-${status.color}`);
                        }
                    }
                }
            },
            initComplete: function() {
                ensureProjectListExcelButtons(projectTable);
                var tableEl = document.getElementById('projectTable');
                if (tableEl && typeof applyStickyScrollHead === 'function') {
                    applyStickyScrollHead(tableEl);
                }
                initProjectListColumnResize(projectTable, app.selectedDepartment && app.selectedDepartment.id);
                ensureProjectListColumnToolsRowBeforeTable();
                injectProjectListColumnToolsBar();
                ensureProjectListPresetBar(app.selectedDepartment && app.selectedDepartment.id);
                applyI18nToProjectTableUI();
            }
            
        });

        guardProjectTableNetworkReload(projectTable);
        // Project list defers Sortable CDN — preload so note drag works on first grab
        ensureSortableLoadedForNotes().catch(function() { /* ignore */ });

        $('#projectTable').off('columns-reordered.dt').on('columns-reordered.dt', function() {
            if (!projectTable) return;
            var keys = [];
            var cnt = projectTable.columns().count();
            for (var ci = 0; ci < cnt; ci++) {
                try {
                    var colApi = projectTable.column(ci);
                    var nm = typeof colApi.name === 'function' ? colApi.name() : '';
                    if (!nm && projectTable.settings && projectTable.settings()[0] && projectTable.settings()[0].aoColumns) {
                        nm = projectTable.settings()[0].aoColumns[ci] && projectTable.settings()[0].aoColumns[ci].name;
                    }
                    if (nm) keys.push(nm);
                } catch (errCol) { /* skip */ }
            }
            saveProjectColumnOrder(app.selectedDepartment && app.selectedDepartment.id, keys);
            clearProjectListPresetSelection();
            projectTable.columns.adjust();
            // columns.adjust() may rebuild the scroll-head/scroll-body colgroups, so
            // custom widths must be reapplied afterwards.
            reapplyProjectListColumnWidthsAfterLayout(projectTable, app.selectedDepartment && app.selectedDepartment.id);
            // Reset _plResizeBound so handles are re-attached with correct column name after reorder
            document.querySelectorAll('#projectTable .pl-col-resize-handle').forEach(function(el) {
                el._plResizeBound = false;
            });
        });

        bindProjectListScrollRestoreOnTableLoad();
        bindProjectListLoadTracking();
        
        // Sau mỗi lần vẽ bảng: thêm note snippet vào ô cột có display_column trùng (dưới cùng ô, >40 ký tự thì cắt + tooltip)
        projectTable.on('draw.dt', function() {
            var noteColumnConfigs = getDisplayColumnNoteConfigs();
            projectTable.rows({ search: 'applied' }).every(function(rowIdx) {
                appendDisplayColumnNoteSnippets(rowIdx, this.data(), noteColumnConfigs);
            });
            applyI18nToProjectTableUI();
            reapplyProjectListColumnWidthsAfterLayout(
                projectTable,
                app && app.selectedDepartment && app.selectedDepartment.id
            );
        });
        
        // Apply column visibility after table initialization (base + custom columns; custom default hidden)
        var columnVisibility = loadColumnVisibilityFromLocalStorage(customFieldColumnDefinitions);
        var appliedVisibility = applyColumnVisibility(projectTable, columnVisibility, customFieldColumnDefinitions);
        saveColumnVisibilityToLocalStorage(appliedVisibility, customFieldColumnDefinitions);
        reapplyProjectListColumnWidthsAfterLayout(projectTable, depIdForColumnOrder);
        if (app) {
            var depIdAc = app.selectedDepartment && app.selectedDepartment.id;
            scheduleColumnVisibilityMenuI18n();
        }
        if (typeof i18next !== 'undefined' && typeof i18next.on === 'function' && !window.__projectListLanguageBound) {
            window.__projectListLanguageBound = true;
            i18next.on('languageChanged', function() {
                applyI18nToProjectTableUI();
                applyDateRangeFilterModalI18n();
                if ($('#dateRangeFilterModal').hasClass('show')) {
                    populateDateRangeFilterFieldSelect();
                }
            });
        }
        
        } catch (error) {
            console.error('Error initializing project table:', error);
            if (app && isProjectTableInitStillValid(initId)) {
                app.loading = false;
            }
        } finally {
            // Only the active generation may clear the flag (avoids racing a newer init)
            if (isProjectTableInitStillValid(initId)) {
                isInitializingTable = false;
                if (app) {
                    app.loading = false;
                }
                if (projectTableInitPending) {
                    projectTableInitPending = false;
                    if (!projectTable || !$.fn.DataTable.isDataTable('#projectTable')) {
                        setTimeout(function() {
                            initializeProjectTable();
                        }, 0);
                    }
                }
            }
        }

        // Aborted / superseded init: do not bind handlers on a stale generation
        if (!isProjectTableInitStillValid(initId) || !projectTable || !$.fn.DataTable.isDataTable('#projectTable')) {
            return;
        }

        // Drop what the previous run bound outside the table before binding again
        teardownProjectListInitBindings();

        // Popup tasks khi hover cột ID hoặc name (neo theo nút, tự nằm trong màn hình)
        (function initProjectTasksPopup() {
            var popup = null;
            var hideTimer = null;
            var lastProjectId = null;
            var abortController = null;
            var currentTrigger = null;
            var gap = 6;
            var viewportMargin = 8;
            var popupMaxWidth = 540;
            var popupMaxHeight = 360;

            function getPopup() {
                if (!popup) {
                    popup = document.createElement('div');
                    popup.id = 'projectTasksPopup';
                    popup.className = 'project-tasks-popup shadow border rounded bg-white p-2';
                    popup.style.cssText = 'position: fixed; z-index: 9999; min-width: 460px; max-width: 540px; max-height: 360px; overflow: auto; display: none; pointer-events: auto;';
                    popup.setAttribute('role', 'tooltip');
                    document.body.appendChild(popup);
                }
                return popup;
            }

            function positionPopup() {
                var el = getPopup();
                if (el.style.display === 'none' || !currentTrigger || !currentTrigger.getBoundingClientRect) return;
                el.style.maxWidth = popupMaxWidth + 'px';
                el.style.maxHeight = popupMaxHeight + 'px';
                var rect = currentTrigger.getBoundingClientRect();
                var vw = window.innerWidth;
                var vh = window.innerHeight;
                var popupW = el.offsetWidth;
                var popupH = el.offsetHeight;
                var left = rect.left;
                if (left + popupW > vw - viewportMargin) {
                    left = vw - popupW - viewportMargin;
                }
                if (left < viewportMargin) {
                    left = viewportMargin;
                }
                var spaceBelow = vh - rect.bottom - gap;
                var spaceAbove = rect.top - gap;
                var top;
                if (spaceBelow >= popupH) {
                    top = rect.bottom + gap;
                } else {
                    if (spaceAbove >= popupH) {
                        top = rect.top - popupH - gap;
                    } else if (spaceAbove > spaceBelow) {
                        el.style.maxHeight = Math.max(80, spaceAbove) + 'px';
                        popupH = el.offsetHeight;
                        top = Math.max(viewportMargin, rect.top - popupH - gap);
                    } else {
                        el.style.maxHeight = Math.max(80, spaceBelow) + 'px';
                        top = rect.bottom + gap;
                    }
                }
                popupH = el.offsetHeight;
                if (top + popupH > vh - viewportMargin) {
                    top = Math.max(viewportMargin, vh - popupH - viewportMargin);
                }
                if (top < viewportMargin) {
                    top = viewportMargin;
                }
                el.style.left = Math.round(left) + 'px';
                el.style.top = Math.round(top) + 'px';
            }

            function showPopup(projectId, triggerEl) {
                if (hideTimer) {
                    clearTimeout(hideTimer);
                    hideTimer = null;
                }
                currentTrigger = triggerEl || currentTrigger;
                var el = getPopup();
                el.style.display = 'block';
                positionPopup();
                if (lastProjectId === projectId && el.getAttribute('data-loaded') === '1') {
                    positionPopup();
                    return;
                }
                lastProjectId = projectId;
                el.setAttribute('data-loaded', '0');
                el.innerHTML = '<div class="text-muted small"><span class="spinner-border spinner-border-sm me-1" role="status"></span>Loading...</div>';
                positionPopup();
                if (abortController) abortController.abort();
                abortController = new AbortController();
                var axiosOpt = { signal: abortController.signal };
                if (typeof axios === 'undefined') {
                    el.innerHTML = '<div class="text-muted small">axios not found</div>';
                    positionPopup();
                    return;
                }
                var taskStatuses = [
                    { value: 'todo', label: '未開始', color: 'secondary' },
                    { value: 'in-progress', label: '進行中', color: 'primary' },
                    { value: 'confirming', label: '確認中', color: 'warning' },
                    { value: 'paused', label: '一時停止', color: 'warning' },
                    { value: 'completed', label: '完了', color: 'success' },
                    { value: 'cancelled', label: 'キャンセル', color: 'danger' }
                ];
                function getTaskStatusLabel(s) {
                    var o = taskStatuses.find(function(x) { return x.value === s; });
                    return o ? o.label : (s || '');
                }
                function getTaskStatusBadgeClass(s) {
                    var o = taskStatuses.find(function(x) { return x.value === s; });
                    return 'badge bg-' + (o ? o.color : 'secondary');
                }
                function formatTaskDue(d) {
                    if (!d) return '-';
                    var m = toProjectDisplayMoment(d);
                    if (m) return formatProjectDateOnly(m);
                    return String(d).substring(0, 10);
                }
                var TASK_KIND_META = [
                    { value: '新規作成', color: 'success' },
                    { value: '修正(エラー)', color: 'danger' },
                    { value: '修正(変更)', color: 'warning' },
                    { value: 'チェック', color: 'primary' },
                    { value: '連絡', color: 'info' },
                    { value: '検討', color: 'secondary' },
                    { value: '相談・会議', color: 'dark' }
                ];
                function normalizeTaskKind(value) {
                    var v = String(value || '').trim();
                    return v === '新規' ? '新規作成' : v;
                }
                function getTaskKindLabel(value) {
                    var normalized = normalizeTaskKind(value);
                    if (!normalized) {
                        return '—';
                    }
                    return typeof translateText === 'function' ? translateText(normalized) : normalized;
                }
                function getTaskKindBadgeClass(value) {
                    var normalized = normalizeTaskKind(value);
                    var kind = TASK_KIND_META.find(function(k) { return k.value === normalized; });
                    return 'badge bg-label-' + (kind ? kind.color : 'secondary');
                }
                function formatWorkloadDisplay(value) {
                    if (value === null || value === undefined || value === '') {
                        return '0';
                    }
                    var s = String(value).trim();
                    if (!s) {
                        return '0';
                    }
                    var n = parseFloat(s);
                    if (Number.isNaN(n) || n <= 0) {
                        return '0';
                    }
                    return s;
                }
                function getTaskWorkloadDisplay(t) {
                    return formatWorkloadDisplay(t && t.estimated_hours);
                }
                function sumTaskWorkloads(taskList) {
                    return (taskList || []).reduce(function(sum, t) {
                        var n = parseFloat(t && t.estimated_hours);
                        return sum + (Number.isNaN(n) || n <= 0 ? 0 : n);
                    }, 0);
                }
                function formatWorkloadTotalDisplay(total) {
                    if (!total || total <= 0) {
                        return '0';
                    }
                    return (Math.round(total * 10) / 10).toFixed(1);
                }
                function getTaskAssigneeDisplay(t, members) {
                    if (!t.assigned_to && !t.assigned_to_name) return { firstInitials: '', firstTitle: '', restCount: 0 };
                    var ids = t.assigned_to ? String(t.assigned_to).split(',').map(function(x) { return x.trim(); }).filter(Boolean) : [];
                    var firstInitials = '';
                    var firstTitle = '';
                    var restCount = 0;
                    function memberDisplay(m) {
                        if (!m) return { initials: '', title: '' };
                        var name = m.realname || m.user_name || '';
                        var meta = {
                            userid: m.userid || m.user_id || m.id || '',
                            user_ruby: m.user_ruby || ''
                        };
                        return {
                            initials: getInitials(name, meta),
                            // Hover tooltip: realname (not ruby)
                            title: name
                        };
                    }
                    if (ids.length === 0 && t.assigned_to_name) {
                        firstInitials = getInitials(t.assigned_to_name, { user_ruby: t.assigned_to_user_ruby || '' });
                        firstTitle = t.assigned_to_name;
                    } else if (members && members.length > 0) {
                        var matched = ids.map(function(uid) {
                            return members.find(function(x) {
                                return String(x.user_id) === String(uid)
                                    || String(x.id) === String(uid)
                                    || String(x.userid) === String(uid);
                            });
                        }).filter(Boolean);
                        if (matched.length > 0) {
                            var first = memberDisplay(matched[0]);
                            firstInitials = first.initials;
                            firstTitle = first.title;
                            restCount = matched.length - 1;
                        } else {
                            firstInitials = t.assigned_to_name ? getInitials(t.assigned_to_name, { user_ruby: t.assigned_to_user_ruby || '' }) : '';
                            firstTitle = t.assigned_to_name || '';
                        }
                    } else {
                        firstInitials = t.assigned_to_name ? getInitials(t.assigned_to_name, { user_ruby: t.assigned_to_user_ruby || '' }) : '';
                        firstTitle = t.assigned_to_name || '';
                    }
                    return { firstInitials: firstInitials, firstTitle: firstTitle, restCount: restCount };
                }
                Promise.all([
                    axios.get('/api/index.php?model=task&method=list&project_id=' + encodeURIComponent(projectId) + '&include_subtasks=1', axiosOpt),
                    axios.get('/api/index.php?model=project&method=getMembers&project_id=' + encodeURIComponent(projectId), axiosOpt)
                ]).then(function(results) {
                    var tasks = results[0].data || [];
                    var members = results[1].data || [];
                    if (tasks.length === 0) {
                        el.innerHTML = '<div class="text-muted small">タスクなし</div>';
                    } else {
                        var drawingLabel = typeof translateText === 'function' ? translateText('工数') : '工数';
                        var totalDrawingLabel = typeof translateText === 'function' ? translateText('工数合計') : '工数合計';
                        var kindColLabel = typeof translateText === 'function' ? translateText('種別') : '種別';
                        var totalWorkload = sumTaskWorkloads(tasks);
                        var html = '<div class="small fw-bold mb-1 d-flex justify-content-between align-items-center gap-2 flex-wrap">';
                        html += '<span>タスク (' + tasks.length + ')</span>';
                        html += '<span class="text-muted fw-normal">' + escapeHtmlForNote(totalDrawingLabel) + ': ' + escapeHtmlForNote(formatWorkloadTotalDisplay(totalWorkload)) + '</span>';
                        html += '</div>';
                        html += '<ul class="list-unstyled mb-0 small">';
                        tasks.slice(0, 20).forEach(function(t) {
                            var statusLabel = getTaskStatusLabel(t.status);
                            var statusClass = getTaskStatusBadgeClass(t.status);
                            var kindLabel = getTaskKindLabel(t.task_kind);
                            var kindClass = getTaskKindBadgeClass(t.task_kind);
                            var workloadDisplay = getTaskWorkloadDisplay(t);
                            var title = (t.title || '').toString().trim() || '-';
                            if (title.length > 22) title = title.substring(0, 22) + '…';
                            var assigneeDisplay = getTaskAssigneeDisplay(t, members);
                            var dueStr = formatTaskDue(t.due_date);
                            var progressVal = t.progress != null ? parseInt(t.progress, 10) : 0;
                            html += '<li class="py-1 border-bottom border-light d-flex flex-wrap align-items-center gap-1">';
                            html += '<span class="' + statusClass + ' me-1" style="font-size:0.65rem;">' + statusLabel + '</span>';
                            html += '<span class="' + kindClass + ' me-1" style="font-size:0.65rem;" title="' + escapeHtmlForNote(kindColLabel) + '">' + escapeHtmlForNote(kindLabel) + '</span>';
                            html += '<span class="text-nowrap" title="' + escapeHtmlForNote((t.title || '').toString().trim()) + '">' + escapeHtmlForNote(title) + '</span>';
                            html += '<span class="ms-auto d-flex align-items-center gap-1 flex-nowrap">';
                            if (assigneeDisplay.firstInitials) {
                                html += '<div class="avatar avatar-xs" data-bs-toggle="tooltip" title="' + escapeHtmlForNote(assigneeDisplay.firstTitle) + '"><span class="avatar-initial rounded-circle bg-label-primary">' + escapeHtmlForNote(assigneeDisplay.firstInitials) + '</span></div>';
                                for (var r = 1; r <= assigneeDisplay.restCount; r++) {
                                    html += '<span class="avatar-initial rounded-circle bg-label-secondary text-white" title="担当者' + r + '">+' + r + '</span>';
                                }
                            }
                            html += '<span class="text-muted text-nowrap" style="font-size:0.7rem;" title="' + escapeHtmlForNote(drawingLabel) + '">' + escapeHtmlForNote(drawingLabel) + ':' + escapeHtmlForNote(workloadDisplay) + '</span>';
                            html += '<span class="text-muted" style="font-size:0.7rem;">' + dueStr + '</span>';
                            html += '<span class="text-muted" style="font-size:0.7rem;">' + progressVal + '%</span>';
                            html += '</span></li>';
                        });
                        if (tasks.length > 20) html += '<li class="text-muted py-1">+' + (tasks.length - 20) + ' more</li>';
                        html += '</ul>';
                        el.innerHTML = html;
                    }
                    el.setAttribute('data-loaded', '1');
                    positionPopup();
                })
                    .catch(function(err) {
                        if (err.name === 'CanceledError' || err.name === 'AbortError') return;
                        el.innerHTML = '<div class="text-danger small">Failed to load tasks</div>';
                        positionPopup();
                    });
            }

            function scheduleHide() {
                if (hideTimer) clearTimeout(hideTimer);
                hideTimer = setTimeout(function() {
                    hideTimer = null;
                    var el = getPopup();
                    el.style.display = 'none';
                }, 200);
            }

            function cancelHide() {
                if (hideTimer) { clearTimeout(hideTimer); hideTimer = null; }
            }

            $('#projectTable').on('mouseenter', '.project-hover-tasks-trigger', function() {
                var projectId = $(this).data('project-id');
                if (!projectId) return;
                cancelHide();
                showPopup(projectId, this);
            });
            $('#projectTable').on('mouseleave', '.project-id-cell, .project-progress-cell', function() {
                scheduleHide();
            });

            $(document).plInitOn('mouseenter', '#projectTasksPopup', cancelHide);
            $(document).plInitOn('mouseleave', '#projectTasksPopup', scheduleHide);
        })();

        // Popup thông tin tòa nhà khi hover nút 建物詳細
        (function initProjectParentPopup() {
            var popup = null;
            var hideTimer = null;
            var lastParentId = null;
            var abortController = null;
            var currentTrigger = null;
            var gap = 6;
            var viewportMargin = 8;

            function tLabel(key) {
                return typeof translateText === 'function' ? translateText(key) : key;
            }

            function getPopup() {
                if (!popup) {
                    if (!document.getElementById('projectParentPopupStyle')) {
                        var style = document.createElement('style');
                        style.id = 'projectParentPopupStyle';
                        style.textContent = '#projectParentPopup table.project-parent-children-table{table-layout:fixed;width:100%;}'
                            + '#projectParentPopup table.project-parent-children-table th,'
                            + '#projectParentPopup table.project-parent-children-table td{text-align:left!important;padding:0.25rem 0.4rem!important;vertical-align:middle;}';
                        document.head.appendChild(style);
                    }
                    popup = document.createElement('div');
                    popup.id = 'projectParentPopup';
                    popup.className = 'project-parent-popup shadow border rounded bg-white p-2';
                    popup.style.cssText = 'position: fixed; z-index: 9999; min-width: 420px; max-width: 560px; max-height: 420px; overflow: auto; display: none; pointer-events: auto;';
                    popup.setAttribute('role', 'tooltip');
                    document.body.appendChild(popup);
                }
                return popup;
            }

            function positionPopup() {
                var el = getPopup();
                if (el.style.display === 'none' || !currentTrigger || !currentTrigger.getBoundingClientRect) return;
                el.style.maxWidth = '560px';
                el.style.maxHeight = '420px';
                var rect = currentTrigger.getBoundingClientRect();
                var vw = window.innerWidth;
                var vh = window.innerHeight;
                var popupW = el.offsetWidth;
                var popupH = el.offsetHeight;
                var left = rect.left;
                if (left + popupW > vw - viewportMargin) {
                    left = vw - popupW - viewportMargin;
                }
                if (left < viewportMargin) {
                    left = viewportMargin;
                }
                var spaceBelow = vh - rect.bottom - gap;
                var spaceAbove = rect.top - gap;
                var top;
                if (spaceBelow >= popupH) {
                    top = rect.bottom + gap;
                } else {
                    if (spaceAbove >= popupH) {
                        top = rect.top - popupH - gap;
                    } else if (spaceAbove > spaceBelow) {
                        el.style.maxHeight = Math.max(80, spaceAbove) + 'px';
                        popupH = el.offsetHeight;
                        top = Math.max(viewportMargin, rect.top - popupH - gap);
                    } else {
                        el.style.maxHeight = Math.max(80, spaceBelow) + 'px';
                        top = rect.bottom + gap;
                    }
                }
                popupH = el.offsetHeight;
                if (top + popupH > vh - viewportMargin) {
                    top = Math.max(viewportMargin, vh - popupH - viewportMargin);
                }
                if (top < viewportMargin) {
                    top = viewportMargin;
                }
                el.style.left = Math.round(left) + 'px';
                el.style.top = Math.round(top) + 'px';
            }

            function getRequestBadgeClass(request) {
                var map = {
                    '意匠': 'bg-primary',
                    '設備': 'bg-info',
                    '3D設備': 'bg-success',
                    '省エネ': 'bg-lime',
                    '3D': 'bg-secondary',
                    'その他': 'bg-dark'
                };
                return map[String(request || '').trim()] || 'bg-secondary';
            }

            function getChildStatusMeta(status) {
                var key = String(status || '').trim();
                var found = statuses.find(function(s) { return s.key === key; });
                return found || { key: key, name: key || '-', color: 'secondary' };
            }

            function fieldRow(labelKey, valueHtml) {
                if (!valueHtml) return '';
                return '<div class="d-flex align-items-start gap-2 py-1 border-bottom border-light">'
                    + '<span class="text-muted text-nowrap" style="min-width:6.5em;font-size:0.75rem;">' + escapeHtmlForNote(tLabel(labelKey)) + '</span>'
                    + '<span class="small">' + valueHtml + '</span></div>';
            }

            function textOrEmpty(value) {
                var s = value == null ? '' : String(value).trim();
                return s ? escapeHtmlForNote(s) : '';
            }

            function formatNoukiDate(value) {
                if (!value || (typeof value === 'string' && value.trim() === '')) return '-';
                var m = toProjectDisplayMoment(value);
                if (m) return formatProjectDateOnly(m);
                return String(value).substring(0, 10);
            }

            function getSelectedDepartmentId() {
                try {
                    var dep = window.app && window.app.selectedDepartment;
                    var id = dep && dep.id != null ? parseInt(dep.id, 10) : 0;
                    return id > 0 ? id : 0;
                } catch (e) {
                    return 0;
                }
            }

            function showPopup(parentId, triggerEl) {
                if (hideTimer) {
                    clearTimeout(hideTimer);
                    hideTimer = null;
                }
                currentTrigger = triggerEl || currentTrigger;
                var el = getPopup();
                el.style.display = 'block';
                positionPopup();
                var cacheKey = String(parentId) + ':' + getSelectedDepartmentId();
                if (lastParentId === cacheKey && el.getAttribute('data-loaded') === '1') {
                    positionPopup();
                    return;
                }
                lastParentId = cacheKey;
                el.setAttribute('data-loaded', '0');
                el.innerHTML = '<div class="text-muted small"><span class="spinner-border spinner-border-sm me-1" role="status"></span>Loading...</div>';
                positionPopup();
                if (abortController) abortController.abort();
                abortController = new AbortController();
                var axiosOpt = { signal: abortController.signal };
                if (typeof axios === 'undefined') {
                    el.innerHTML = '<div class="text-muted small">axios not found</div>';
                    positionPopup();
                    return;
                }
                Promise.all([
                    axios.get('/api/index.php?model=parentproject&method=getById&id=' + encodeURIComponent(parentId), axiosOpt),
                    axios.get('/api/index.php?model=parentproject&method=getChildProjects&parent_project_id=' + encodeURIComponent(parentId), axiosOpt)
                ]).then(function(results) {
                    var parent = results[0].data || {};
                    var children = Array.isArray(results[1].data) ? results[1].data : [];
                    if (!parent || !parent.id) {
                        el.innerHTML = '<div class="text-muted small">' + escapeHtmlForNote(tLabel('親プロジェクトが見つかりません。')) + '</div>';
                        el.setAttribute('data-loaded', '1');
                        positionPopup();
                        return;
                    }
                    var parentUrl = getParentProjectDetailUrl(parent.id);
                    var html = '<div class="small fw-bold mb-1">' + escapeHtmlForNote(tLabel('建物詳細')) + '</div>';
                    html += fieldRow('会社名', textOrEmpty(parent.company_name));
                    html += fieldRow('支店名', textOrEmpty(parent.branch_name));
                    html += fieldRow('担当様', textOrEmpty(parent.contact_name));
                    html += fieldRow('GUIS受付者', textOrEmpty(parent.guis_receiver_display_name || parent.guis_receiver));
                    html += fieldRow('お施主様名', textOrEmpty(parent.project_name));
                    html += fieldRow('依頼日', textOrEmpty(parent.request_date));
                    html += fieldRow('管理番号', textOrEmpty(parent.project_number));
                    html += fieldRow('工事番号', textOrEmpty(parent.construction_number));
                    html += fieldRow('建物規模', textOrEmpty(parent.scale));
                    html += fieldRow('構造事務所', textOrEmpty(parent.structural_office));
                    var type1Items = String(parent.type1 || '').split(',').map(function(v) { return v.trim(); }).filter(Boolean);
                    if (type1Items.length) {
                        html += fieldRow('種類1', type1Items.map(function(item) {
                            return '<span class="badge bg-info me-1">' + escapeHtmlForNote(item) + '</span>';
                        }).join(''));
                    } else {
                        html += fieldRow('種類1', textOrEmpty(''));
                    }
                    var type2Items = String(parent.type2 || '').split(',').map(function(v) { return v.trim(); }).filter(Boolean);
                    if (type2Items.length) {
                        html += fieldRow('住宅種類', type2Items.map(function(item) {
                            return '<span class="badge bg-info me-1">' + escapeHtmlForNote(item) + '</span>';
                        }).join(''));
                    } else {
                        html += fieldRow('住宅種類', textOrEmpty(''));
                    }
                    if (type2IncludesNonResidential(parent.type2)) {
                        var mainUseLabel = formatNonResidentialMainUseLabel(parent.type3);
                        html += fieldRow('非住宅の主要用途', textOrEmpty(mainUseLabel));
                    }
                    var requests = String(parent.requests || '').split(',').map(function(r) { return r.trim(); }).filter(Boolean);
                    if (requests.length) {
                        html += fieldRow('依頼', requests.map(function(item) {
                            return '<span class="badge me-1 ' + getRequestBadgeClass(item) + '">' + escapeHtmlForNote(item) + '</span>';
                        }).join(''));
                    } else {
                        html += fieldRow('依頼', textOrEmpty(''));
                    }
                    var materials = String(parent.materials || '').split(',').map(function(m) { return m.trim(); }).filter(Boolean);
                    if (materials.length) {
                        var materialsHtml = materials.map(function(item) {
                            var label = escapeHtmlForNote(item);
                            if (item === 'その他' && parent.materials_memo) {
                                label += ' <span class="small text-muted">(' + escapeHtmlForNote(parent.materials_memo) + ')</span>';
                            }
                            return '<span class="badge badge-outline-secondary me-1">' + label + '</span>';
                        }).join('');
                        html += fieldRow('お客様提供資料', materialsHtml);
                    } else {
                        html += fieldRow('お客様提供資料', textOrEmpty(''));
                    }
                    var featureLabels = formatParentFeatureLabels(parent.features, parent.type2);
                    if (featureLabels.length) {
                        html += fieldRow('特徴', featureLabels.map(function(item) {
                            return '<span class="badge badge-outline-primary me-1">' + escapeHtmlForNote(item) + '</span>';
                        }).join(''));
                    } else {
                        html += fieldRow('特徴', textOrEmpty(''));
                    }
                    var selectedDeptId = getSelectedDepartmentId();
                    var otherChildren = children.filter(function(c) {
                        if (String(c.status || '') === 'deleted') return false;
                        if (!selectedDeptId) return true;
                        return parseInt(c.department_id, 10) !== selectedDeptId;
                    });
                    // 期限 newest first: the nearer of CAILY/GUIS納期, else 期限日; no date last
                    var childDeadlineKey = function(c) {
                        var dates = [c.caily_nouki, c.guis_nouki].map(function(v) { return String(v || '').slice(0, 16); })
                            .filter(function(v) { return v && v > '1970-01-01'; }).sort();
                        if (dates.length) return dates[0];
                        var end = String(c.end_date || '').slice(0, 16);
                        return end > '1970-01-01' ? end : '';
                    };
                    otherChildren.sort(function(a, b) {
                        var ka = childDeadlineKey(a), kb = childDeadlineKey(b);
                        if (ka !== kb) {
                            if (!ka) return 1;
                            if (!kb) return -1;
                            return ka < kb ? 1 : -1;
                        }
                        return (parseInt(b.id, 10) || 0) - (parseInt(a.id, 10) || 0);
                    });
                    html += '<div class="small fw-bold mt-2 mb-1">' + escapeHtmlForNote(tLabel('他部署の案件')) + ' (' + otherChildren.length + ')</div>';
                    if (!otherChildren.length) {
                        html += '<div class="text-muted small">' + escapeHtmlForNote(tLabel('他部署の案件がありません')) + '</div>';
                    } else {
                        var showGuisNouki = typeof canViewEndDateColumn !== 'function' || canViewEndDateColumn();
                        html += '<table class="table table-sm mb-0 project-parent-children-table" style="font-size:0.75rem;">';
                        html += '<thead><tr>';
                        html += '<th class="text-nowrap text-start">' + escapeHtmlForNote(tLabel('部署')) + '</th>';
                        html += '<th class="text-nowrap text-start">' + escapeHtmlForNote(tLabel('ステータス')) + '</th>';
                        html += '<th class="text-nowrap text-start">' + escapeHtmlForNote(tLabel('CAILY納期')) + '</th>';
                        if (showGuisNouki) {
                            html += '<th class="text-nowrap text-start">' + escapeHtmlForNote(tLabel('GUIS納期')) + '</th>';
                        }
                        html += '</tr></thead><tbody>';
                        otherChildren.slice(0, 15).forEach(function(c) {
                            var st = getChildStatusMeta(c.status);
                            var stLabel = tLabel(st.name);
                            var dept = String(c.department_name || '').trim() || '-';
                            var childUrl = 'detail.php?id=' + encodeURIComponent(c.id);
                            // 省エネ departments do not use the 納期 fields
                            var childIsEnergy = isEnergyDepartmentProjectRow({ department_name: dept });
                            html += '<tr>';
                            html += '<td class="text-nowrap text-start"><a href="' + childUrl + '" class="text-decoration-none">' + escapeHtmlForNote(dept) + '</a></td>';
                            html += '<td class="text-start"><span class="badge bg-' + escapeHtmlForNote(st.color) + '" style="font-size:0.65rem;">' + escapeHtmlForNote(stLabel) + '</span></td>';
                            html += '<td class="text-nowrap text-start">' + escapeHtmlForNote(childIsEnergy ? '-' : formatNoukiDate(c.caily_nouki)) + '</td>';
                            if (showGuisNouki) {
                                html += '<td class="text-nowrap text-start">' + escapeHtmlForNote(childIsEnergy ? '-' : formatNoukiDate(c.guis_nouki)) + '</td>';
                            }
                            html += '</tr>';
                        });
                        html += '</tbody></table>';
                        if (otherChildren.length > 15) {
                            html += '<div class="text-muted py-1 small">+' + (otherChildren.length - 15) + ' more</div>';
                        }
                    }
                    el.innerHTML = html;
                    el.setAttribute('data-loaded', '1');
                    positionPopup();
                }).catch(function(err) {
                    if (err.name === 'CanceledError' || err.name === 'AbortError') return;
                    el.innerHTML = '<div class="text-danger small">Failed to load</div>';
                    positionPopup();
                });
            }

            function scheduleHide() {
                if (hideTimer) clearTimeout(hideTimer);
                hideTimer = setTimeout(function() {
                    hideTimer = null;
                    var el = getPopup();
                    el.style.display = 'none';
                }, 200);
            }

            function cancelHide() {
                if (hideTimer) { clearTimeout(hideTimer); hideTimer = null; }
            }

            $('#projectTable').on('mouseenter', '.project-hover-parent-trigger', function() {
                var parentId = $(this).data('parent-project-id');
                if (!parentId) return;
                cancelHide();
                showPopup(parentId, this);
            });
            $('#projectTable').on('mouseleave', '.project-construction-cell', function() {
                scheduleHide();
            });

            // 建物詳細 button: open the shared building modal instead of leaving the list.
            // Ctrl / Shift / Meta / middle click keep the normal link (open the building page in a new tab).
            $('#projectTable').on('click', '.project-hover-parent-trigger', function(ev) {
                if (ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.altKey || ev.which === 2) {
                    return;
                }
                var parentId = parseInt($(this).data('parent-project-id'), 10);
                if (!parentId || typeof window.openParentProjectModal !== 'function') {
                    return;
                }
                ev.preventDefault();
                cancelHide();
                var popupEl = document.getElementById('projectParentPopup');
                if (popupEl) {
                    popupEl.style.display = 'none';
                }
                window.openParentProjectModal(parentId, {
                    mode: 'view',
                    onSaved: function() {
                        reloadProjectTable(false);
                    }
                });
            });

            $(document).plInitOn('mouseenter', '#projectParentPopup', cancelHide);
            $(document).plInitOn('mouseleave', '#projectParentPopup', scheduleHide);
        })();

        // Full note content popup on hover (1-line clamp) — non-interactive, never cover action buttons
        (function initProjectNoteHoverPopup() {
            var popup = null;
            var hideTimer = null;
            var currentTrigger = null;
            var gap = 8;
            var viewportMargin = 8;

            function getPopup() {
                if (!popup) {
                    popup = document.createElement('div');
                    popup.id = 'projectNoteHoverPopup';
                    popup.className = 'project-note-hover-popup shadow border rounded bg-white p-2';
                    // pointer-events:none so pin/edit/delete on the note stay clickable underneath
                    popup.style.cssText = 'position:fixed;z-index:1040;min-width:220px;max-width:400px;max-height:320px;overflow:auto;display:none;pointer-events:none;';
                    popup.setAttribute('role', 'tooltip');
                    document.body.appendChild(popup);
                }
                return popup;
            }

            function hidePopupNow() {
                if (hideTimer) { clearTimeout(hideTimer); hideTimer = null; }
                getPopup().style.display = 'none';
                currentTrigger = null;
            }

            function positionPopup() {
                var el = getPopup();
                if (el.style.display === 'none' || !currentTrigger || !currentTrigger.getBoundingClientRect) return;
                var $item = $(currentTrigger).closest('.confirmation-note-item');
                var anchor = ($item.length ? $item.get(0) : currentTrigger);
                var rect = anchor.getBoundingClientRect();
                var vw = window.innerWidth;
                var vh = window.innerHeight;
                el.style.maxWidth = '400px';
                el.style.maxHeight = '320px';
                var popupW = el.offsetWidth || 280;
                var popupH = el.offsetHeight || 120;

                // Prefer right of note; else left; else below (never overlapping the note body)
                var left;
                var top = rect.top;
                var spaceRight = vw - rect.right - gap;
                var spaceLeft = rect.left - gap;
                if (spaceRight >= Math.min(popupW, 200) || spaceRight >= spaceLeft) {
                    left = rect.right + gap;
                    if (left + popupW > vw - viewportMargin) {
                        left = Math.max(viewportMargin, vw - popupW - viewportMargin);
                    }
                } else {
                    left = Math.max(viewportMargin, rect.left - popupW - gap);
                }
                if (top + popupH > vh - viewportMargin) {
                    top = Math.max(viewportMargin, vh - popupH - viewportMargin);
                }
                if (top < viewportMargin) top = viewportMargin;

                // If still overlapping the note rect, push below it
                var overlaps =
                    left < rect.right &&
                    left + popupW > rect.left &&
                    top < rect.bottom &&
                    top + popupH > rect.top;
                if (overlaps) {
                    var spaceBelow = vh - rect.bottom - gap;
                    if (spaceBelow >= 80) {
                        top = rect.bottom + gap;
                        left = Math.min(rect.left, vw - popupW - viewportMargin);
                        if (left < viewportMargin) left = viewportMargin;
                        el.style.maxHeight = Math.max(80, spaceBelow) + 'px';
                    } else {
                        top = Math.max(viewportMargin, rect.top - popupH - gap);
                        left = Math.min(rect.left, vw - popupW - viewportMargin);
                        if (left < viewportMargin) left = viewportMargin;
                    }
                }

                el.style.left = Math.round(left) + 'px';
                el.style.top = Math.round(top) + 'px';
            }

            function showPopup(textEl) {
                if (!isNoteDisplayOneLine()) return;
                if (hideTimer) { clearTimeout(hideTimer); hideTimer = null; }
                currentTrigger = textEl;
                var $item = $(textEl).closest('.confirmation-note-item');
                if (!$item.length) return;
                var html = $(textEl).html() || '';
                if (!html || String(html).replace(/<[^>]*>/g, '').trim() === '' || String(html).trim() === '-') {
                    return;
                }
                var el = getPopup();
                var pins = [];
                if ($item.hasClass('important-note') || String($item.data('is-important')) === '1') {
                    pins.push('<span class="badge bg-danger me-1" style="font-size:0.65rem;"><i class="fa fa-thumb-tack me-1"></i>全員</span>');
                }
                if ($item.hasClass('pinned-self-note') || String($item.data('is-pinned-self')) === '1') {
                    pins.push('<span class="badge bg-primary me-1" style="font-size:0.65rem;"><i class="fa fa-bookmark me-1"></i>自分</span>');
                }
                var labelHtml = $item.find('.note-label-row').html() || '';
                el.innerHTML = (pins.length || labelHtml
                    ? '<div class="mb-1 d-flex flex-wrap align-items-center gap-1">' + pins.join('') + labelHtml + '</div>'
                    : '')
                    + '<div class="small ql-editor note-hover-full-body">' + html + '</div>';
                el.style.display = 'block';
                positionPopup();
            }

            function scheduleHide() {
                if (hideTimer) clearTimeout(hideTimer);
                hideTimer = setTimeout(function() {
                    hideTimer = null;
                    getPopup().style.display = 'none';
                    currentTrigger = null;
                }, 120);
            }

            // Only show when hovering the text — not drag handle / pin / edit / delete
            $('#projectTable').on('mouseenter', '.confirmation-note-item .note-text', function() {
                showPopup(this);
            });
            $('#projectTable').on('mouseleave', '.confirmation-note-item .note-text', function() {
                scheduleHide();
            });
            $('#projectTable').on('mouseenter', '.confirmation-note-item .note-actions, .confirmation-note-item .note-drag-handle', function() {
                hidePopupNow();
            });
        })();

        // Horizontal header follow without JS lag.
        // DataTables scrollX keeps the header in its own overflow:hidden box and copies
        // body.scrollLeft into it from a scroll event, so the header trails the body by a
        // frame or more. Where the browser supports named scroll timelines, the header is
        // shifted by a transform driven by the body's scroll position instead (CSS in
        // index.php, class "pl-head-timeline"); other browsers keep DataTables' own sync.
        var plHeadTimelineSupported = !!(window.CSS && CSS.supports
            && CSS.supports('animation-timeline: --x')
            && CSS.supports('timeline-scope: --x'));
        function applyScrollHeadTimeline(wrapper) {
            if (!plHeadTimelineSupported || !wrapper) return;
            var head = wrapper.querySelector('.dt-scroll-head');
            var body = wrapper.querySelector('.dt-scroll-body');
            var inner = head && head.querySelector('.dt-scroll-headInner');
            if (!head || !body || !inner) return;

            function updateMax() {
                var max = Math.max(0, body.scrollWidth - body.clientWidth);
                var value = max + 'px';
                if (inner.style.getPropertyValue('--pl-head-max') !== value) {
                    inner.style.setProperty('--pl-head-max', value);
                }
                if (head.scrollLeft !== 0) head.scrollLeft = 0;
            }

            if (!body._plHeadTimelineBound) {
                body._plHeadTimelineBound = true;
                // The transform replaces DataTables' scrollLeft copy (both would double the shift).
                $(body).off('scroll.DT');
                // DataTables copies head.scrollLeft back into the body when a header cell is
                // focused; the header box now stays at 0, so that would jump the body to the start.
                head.addEventListener('focus', function(e) {
                    if (e.target !== head) e.stopImmediatePropagation();
                }, true);
                // Focus/find-in-page can still scroll the header box itself — keep it at 0.
                head.addEventListener('scroll', function() {
                    if (head.scrollLeft !== 0) head.scrollLeft = 0;
                });
                if (typeof ResizeObserver !== 'undefined') {
                    var ro = new ResizeObserver(updateMax);
                    ro.observe(body);
                    var bodyTable = body.querySelector('table');
                    if (bodyTable) ro.observe(bodyTable);
                }
                wrapper.classList.add('pl-head-timeline');
            }
            updateMax();
        }

        var fixedScrollHeadUpdate = null;
        function applyStickyScrollHead(tableEl) {
            if (!tableEl) tableEl = document.getElementById('projectTable');
            if (!tableEl || !tableEl.closest) return;
            var wrapper = tableEl.closest('.dt-container') || tableEl.closest('.dataTables_wrapper');
            if (!wrapper) return;
            var containerEl = wrapper.closest('.dt-container') || wrapper;
            var scrollHead = wrapper.querySelector('.dt-scroll-head') || wrapper.querySelector('.dataTables_scrollHead') || wrapper.querySelector('[class*="scrollHead"]');
            if (!scrollHead) {
                var scroll = wrapper.querySelector('.dataTables_scroll') || wrapper.querySelector('.dt-scroll');
                if (scroll && scroll.firstElementChild) scrollHead = scroll.firstElementChild;
            }
            if (!scrollHead) return;
            applyScrollHeadTimeline(wrapper);
            scrollHead.style.zIndex = '10';
            scrollHead.style.backgroundColor = scrollHead.style.backgroundColor || '#fff';
            scrollHead.style.boxShadow = '0 2px 4px rgba(0,0,0,0.08)';
            var spacer = wrapper.querySelector('.dt-scroll-head-spacer');
            if (!spacer) {
                spacer = document.createElement('div');
                spacer.className = 'dt-scroll-head-spacer';
                spacer.style.display = 'block';
                spacer.style.height = '0';
                spacer.style.overflow = 'hidden';
                scrollHead.parentNode.insertBefore(spacer, scrollHead.nextSibling);
            }
            function updateFixedHeaderPosition() {
                if (!scrollHead.parentNode || !containerEl) return;
                var rect = containerEl.getBoundingClientRect();
                var isPastContainer = rect.top <= -scrollHead.offsetHeight * 2 + 60;
                if (isPastContainer) {
                    scrollHead.style.position = 'fixed';
                    scrollHead.style.top = '4.6rem';
                    scrollHead.style.zIndex = '1000';
                    scrollHead.style.left = rect.left + 'px';
                    scrollHead.style.width = rect.width + 'px';
                    if (spacer) spacer.style.height = scrollHead.offsetHeight + 'px';
                } else {
                    scrollHead.style.position = '';
                    scrollHead.style.top = '';
                    scrollHead.style.zIndex = '';
                    scrollHead.style.left = '';
                    scrollHead.style.width = '';
                    if (spacer) spacer.style.height = '0';
                }
            }
            updateFixedHeaderPosition();
            if (fixedScrollHeadUpdate) {
                window.removeEventListener('scroll', fixedScrollHeadUpdate, true);
                window.removeEventListener('resize', fixedScrollHeadUpdate);
            }
            fixedScrollHeadUpdate = function() { updateFixedHeaderPosition(); };
            window.addEventListener('scroll', fixedScrollHeadUpdate, true);
            window.addEventListener('resize', fixedScrollHeadUpdate);
        }
        // Khởi tạo Bootstrap tooltip cho mọi ô có data-bs-toggle="tooltip" (ô giờ data-time, ô text/textarea có data-bs-title, ...) mỗi khi DataTable vẽ lại
        $('#projectTable').on('draw.dt', function() {
            var silentDraw = projectTableSilentDraw;
            if (projectTableSilentDraw) {
                projectTableSilentDraw = false;
            }
            var table = document.getElementById('projectTable');
            if (!table || !window.bootstrap || !bootstrap.Tooltip) return;
            // One delegated tooltip on the table instead of one instance per cell per draw:
            // Bootstrap creates the per-cell instance only when a cell is actually hovered.
            if (!projectListTooltip || projectListTooltip._element !== table) {
                if (projectListTooltip) {
                    try { projectListTooltip.dispose(); } catch (e) { /* ignore */ }
                }
                projectListTooltip = new bootstrap.Tooltip(table, { selector: '[data-bs-toggle="tooltip"]' });
            }
            // A tooltip left open on a cell that this draw just replaced can never be hidden by it
            document.querySelectorAll('body > .tooltip.show').forEach(function(tip) {
                var owner = tip.id ? document.querySelector('[aria-describedby="' + tip.id + '"]') : null;
                if (!owner) tip.remove();
            });
            if (!silentDraw) {
                applyStickyScrollHead(table);
            }
            // Cho phép AI lấy dữ liệu danh sách dự án hiện đang hiển thị trên trang
            if (projectTable && typeof $.fn.DataTable !== 'undefined' && $.fn.DataTable.isDataTable('#projectTable')) {
                try {
                    var rows = projectTable.rows({ search: 'applied' }).data();
                    if (typeof window.__chatPageContext !== 'object' || window.__chatPageContext === null) window.__chatPageContext = {};
                    window.__chatPageContext.page = 'project_list';
                    window.__chatPageContext.page_projects = Array.isArray(rows) ? Array.from(rows) : [];
                } catch (e) { /* ignore */ }
            }
        });
        // Retry sau khi draw (serverSide: ajax trả về mới có DOM scroll) — 300ms và 800ms
        setTimeout(function() {
            var el = document.getElementById('projectTable');
            if (el) applyStickyScrollHead(el);
        }, 300);
        setTimeout(function() {
            var el = document.getElementById('projectTable');
            if (el) applyStickyScrollHead(el);
        }, 800);

        // Giữ Space + kéo chuột để scroll ngang và dọc bảng
        (function() {
            var spaceHeld = false;
            var dragging = false;
            var startX = 0;
            var startY = 0;
            var startScrollLeft = 0;
            var startScrollTop = 0;
            // Hint shown while Space is held: slides up from the bottom edge, hidden as soon
            // as the drag starts or Space is released. A short delay keeps a quick tap silent.
            var hintEl = null;
            var hintTimer = null;
            function getSpacePanHint() {
                if (hintEl) return hintEl;
                var label = typeof translateText === 'function'
                    ? translateText('ドラッグで表をスクロール')
                    : 'ドラッグで表をスクロール';
                hintEl = document.createElement('div');
                hintEl.className = 'pl-space-pan-hint';
                hintEl.setAttribute('role', 'status');
                hintEl.setAttribute('aria-live', 'polite');
                hintEl.innerHTML = '<kbd>Space</kbd><span class="pl-space-pan-hint-plus">+</span>' +
                    '<i class="fa fa-arrows-alt" aria-hidden="true"></i><span class="pl-space-pan-hint-text"></span>';
                hintEl.querySelector('.pl-space-pan-hint-text').textContent = label;
                document.body.appendChild(hintEl);
                return hintEl;
            }
            function showSpacePanHint() {
                if (hintTimer || (hintEl && hintEl.classList.contains('is-visible'))) return;
                hintTimer = setTimeout(function() {
                    hintTimer = null;
                    if (!spaceHeld || dragging) return;
                    var el = getSpacePanHint();
                    void el.offsetWidth; // start the transition from the hidden state
                    el.classList.add('is-visible');
                }, 180);
            }
            function hideSpacePanHint() {
                if (hintTimer) { clearTimeout(hintTimer); hintTimer = null; }
                if (hintEl) hintEl.classList.remove('is-visible');
            }
            function getScrollContainer() {
                var el = document.getElementById('projectTable');
                if (!el) return null;
                var wrapper = el.closest('.dataTables_scrollBody') || el.closest('.dt-scroll-body');
                if (wrapper) return wrapper;
                var parent = el.parentElement;
                while (parent && parent !== document.body) {
                    var style = getComputedStyle(parent);
                    var scrollsX = parent.scrollWidth > parent.clientWidth && style.overflowX !== 'visible';
                    var scrollsY = parent.scrollHeight > parent.clientHeight && style.overflowY !== 'visible';
                    if (scrollsX || scrollsY) return parent;
                    parent = parent.parentElement;
                }
                return el.parentElement;
            }
            $(document).plInitOn('keydown', function(e) {
                if (e.key === ' ' || e.which === 32) {
                    var target = e.target || e.srcElement;
                    var tag = target.tagName.toLowerCase();
                    // Cho phép Space trong input, textarea, select, và editor Quill (contenteditable / .ql-editor)
                    if (tag === 'input' || tag === 'textarea' || tag === 'select' ||
                        target.isContentEditable || $(target).closest('.ql-editor').length) {
                        return;
                    }
                    e.preventDefault();
                    spaceHeld = true;
                    if (!dragging) showSpacePanHint();
                }
            });
            $(document).plInitOn('keyup', function(e) {
                if (e.key === ' ' || e.which === 32) {
                    spaceHeld = false;
                    dragging = false;
                    hideSpacePanHint();
                }
            });
            $(window).plInitOn('blur', function() {
                spaceHeld = false;
                dragging = false;
                hideSpacePanHint();
            });
            $('#projectTable').closest('.card-body').plInitOn('mousedown', function(e) {
                if (!spaceHeld || e.which !== 1) return;
                var container = getScrollContainer();
                if (!container) return;
                e.preventDefault();
                dragging = true;
                hideSpacePanHint();
                startX = e.clientX;
                startY = e.clientY;
                startScrollLeft = container.scrollLeft;
                startScrollTop = container.scrollTop;
            });
            $(document).plInitOn('mousemove', function(e) {
                if (!dragging) return;
                var container = getScrollContainer();
                if (!container) return;
                container.scrollLeft = startScrollLeft + (startX - e.clientX);
                container.scrollTop = startScrollTop + (startY - e.clientY);
            });
            $(document).plInitOn('mouseup', function() {
                dragging = false;
            });
        })();

        // Khôi phục filter từ localStorage khi load trang
        // Khi thay đổi filter thì lưu lại
        let timer2= null;
        $('#projectFilterForm select, #projectFilterForm input').plInitOn('change keyup input', function(e) {
            if (suppressProjectListFilterReload) return;
            // Enter still forces a refresh; any other event reloads only when a value changed
            var forceReload = e && e.type === 'keyup' && e.key === 'Enter';
            clearTimeout(timer2);
            timer2 = setTimeout(function() {
                if (suppressProjectListFilterReload) return;
                if (!forceReload && getProjectFilterFormSignature() === lastRequestedFilterSignature) return;
                saveFiltersToLocalStorage();
                renderActiveFilters();
                if (projectTable) reloadProjectTable(true);
            }, 500);
        });
        $('#showInactiveSwitch').plInitOn('change', function() {
            if (suppressProjectListFilterReload) return;
            saveFiltersToLocalStorage();
            renderActiveFilters();
            if (projectTable) reloadProjectTable(true);
        });
        $('#keepFiltersWithKeywordSwitch').plInitOn('change', function() {
            if (suppressProjectListFilterReload) return;
            saveFiltersToLocalStorage();
            renderActiveFilters();
            if (projectTable) reloadProjectTable(true);
        });
        $('#sortByStatusSwitch').plInitOn('change', function() {
            if (suppressProjectListFilterReload) return;
            saveFiltersToLocalStorage();
            renderActiveFilters();
            if (projectTable) reloadProjectTable(true);
        });
        $('#projectListSortColumn, #projectListSortDir').plInitOn('change', function() {
            if (suppressProjectListFilterReload) return;
            refreshProjectListSortFieldOptions();
            saveFiltersToLocalStorage();
            renderActiveFilters();
            if (projectTable) {
                syncProjectTableOrderFromSortUi(false);
                reloadProjectTable(true);
            }
        });
        

        // $('#filterReset').on('click', function() {
        //     localStorage.removeItem(FILTER_STORAGE_KEY);
        //     $('#projectFilterForm')[0].reset();
        //     $('#showInactiveSwitch').prop('checked', false);
        //     if (projectTable) projectTable.ajax.reload();
        // });

        // イベントハンドラー
        $(document).plInitOn('click', '.item-edit', function() {
            const id = $(this).data('id');
            console.log('Looking for project with id:', id);
            
            // Since projectData is a Proxy of Array, we can use it directly
            console.log(projectData);
            const project = projectData.find(p => p.id === id);
         
            
            if (project) {
                app.editProject(project);
            } else {
                console.error('Project not found with id:', id);
            }
        });

        $(document).plInitOn('click', '.item-delete', function() {
            const id = $(this).data('id');
            app.deleteProject(id);
        });

        // ----- 確認必要メモ: hover pencil & context menu -----
        // Remove previous menus/handlers so department switch does not leave duplicate IDs
        $('#confirmationNoteContextMenu').remove();
        $('#projectRowContextMenu').remove();
        $('#projectTable tbody').off('contextmenu.projectRowMenu');
        $(document).off('click.projectRowMenuHide');

        // Custom context menu for adding confirmation notes (legacy: per note column, hiện chỉ để tránh lỗi khi hide/click)
        const $noteContextMenu = $('<div id="confirmationNoteContextMenu" class="dropdown-menu" style="position:absolute; display:none; z-index:9999;"></div>');
        $noteContextMenu.append('<button class="dropdown-item" type="button" id="addConfirmationNoteBtn"><i class="fa fa-plus me-1"></i>' + buildI18nHeaderTitle('メモを追加') + '</button>');
        $('body').append($noteContextMenu);

        // ----- Context menu "案件を編集" + "Thêm vào todo" (gộp chung, ẩn/hiện Thêm vào todo theo ô có data-todo-title) -----
        const $rowContextMenu = $('<div id="projectRowContextMenu" class="dropdown-menu" style="position:absolute; display:none; z-index:9999;"></div>');
        $rowContextMenu.append('<button class="dropdown-item" type="button" id="copyProjectInfoRowBtn"><i class="fa fa-copy me-1"></i>' + buildI18nHeaderTitle('案件情報をコピー') + '</button>');
        $rowContextMenu.append('<button class="dropdown-item" type="button" id="openParentProjectDetailRowBtn"><i class="fa fa-building me-1"></i>' + buildI18nHeaderTitle('建物詳細を開く') + '</button>');
        $rowContextMenu.append('<div class="dropdown-divider project-row-context-divider"></div>');
        $rowContextMenu.append('<button class="dropdown-item" type="button" id="quickEditProjectRowBtn"><i class="fa fa-pencil-alt me-1"></i>' + buildI18nHeaderTitle('案件を編集') + '</button>');
        $rowContextMenu.append('<button class="dropdown-item" type="button" id="editParentConstructionNumberRowBtn"><i class="fa fa-hashtag me-1"></i>' + buildI18nHeaderTitle('工事番号を編集') + '</button>');
        $rowContextMenu.append('<button class="dropdown-item" type="button" id="editBusinessDocumentRowBtn" style="display:none;"><i class="fa fa-file-invoice me-1"></i>' + buildI18nHeaderTitle('決済情報') + '</button>');
        $rowContextMenu.append('<button class="dropdown-item" type="button" id="addNoteFromRowBtn"><i class="fa fa-sticky-note me-1"></i>' + buildI18nHeaderTitle('メモを追加') + '</button>');
        $rowContextMenu.append('<button class="dropdown-item" type="button" id="addToTodoFromRowBtn" style="display:none;"><i class="fas fa-list-check me-1"></i>' + buildI18nHeaderTitle('追加Todo') + '</button>');
        $('body').append($rowContextMenu);
        if (typeof window.applyDataI18n === 'function') {
            window.applyDataI18n($noteContextMenu[0]);
            window.applyDataI18n($rowContextMenu[0]);
        }
        let contextMenuRowProjectId = null;
        let contextMenuRowColumnKey = '';
        let contextMenuIsManagerOnly = false;
        let contextMenuTodoEl = null;
        let contextMenuRowData = null;

        function canEditBusinessDocumentsForContextMenu() {
            if (typeof USER_ROLE !== 'undefined' && USER_ROLE === 'administrator') return true;
            if (window.app && window.app.userPermissions && window.app.userPermissions.project_director_edit == 1) return true;
            return !!(window.app && window.app.canEditBusinessDocuments);
        }

        function isCurrentUserCreatorOfProject(rowData) {
            if (typeof USER_ID === 'undefined' || !USER_ID || !rowData || rowData.created_by == null || rowData.created_by === '') {
                return false;
            }
            return String(rowData.created_by) === String(USER_ID);
        }

        function isCurrentUserManagerOfProject(rowData) {
            if (typeof USER_AUTH_ID === 'undefined' || !USER_AUTH_ID || !rowData || !rowData.manager_id) return false;
            const managerIdStr = String(rowData.manager_id).trim();
            if (!managerIdStr) return false;
            const members = managerIdStr.split('|').filter(function(m) { return m.trim() !== ''; });
            for (var i = 0; i < members.length; i++) {
                const parts = members[i].split(':');
                if (parts.length && String(parts[0]).trim() === String(USER_AUTH_ID)) return true;
            }
            return false;
        }

        function getColumnKeyByDataTableIndex(dtIndex, customDefs) {
            if (!projectTable || dtIndex === null || dtIndex === undefined) return '';
            try {
                var colApi = projectTable.column(dtIndex);
                var nm = typeof colApi.name === 'function' ? colApi.name() : '';
                if (!nm && projectTable.settings && projectTable.settings()[0] && projectTable.settings()[0].aoColumns) {
                    var ac = projectTable.settings()[0].aoColumns[dtIndex];
                    nm = (ac && ac.name) ? ac.name : '';
                }
                return nm || '';
            } catch (e) {
                return '';
            }
        }

        $('#projectTable tbody').on('contextmenu.projectRowMenu', 'tr', function(e) {
            if (!window.app) return;
            if (!projectTable) return;
            const rowData = projectTable.row($(this)).data();
            if (!rowData) return;
            var canFullEdit = window.app.canManageProject()
                || (typeof window.app.canEditProject === 'function' && window.app.canEditProject());
            var isManagerOfProject = isCurrentUserManagerOfProject(rowData);
            var isCreatorOfProject = isCurrentUserCreatorOfProject(rowData);
            var canShowEdit = canFullEdit || isManagerOfProject || isCreatorOfProject;
            const $td = $(e.target).closest('td');
            contextMenuTodoEl = $td.find('[data-todo-title]')[0] || null;
            contextMenuRowData = rowData;
            // Xác định cột để set display_column cho note
            var dtIndex = null;
            try {
                var cellIdx = projectTable.cell($td).index();
                if (cellIdx && typeof cellIdx.column === 'number') {
                    dtIndex = cellIdx.column;
                }
            } catch (err) {}
            contextMenuRowColumnKey = dtIndex !== null ? getColumnKeyByDataTableIndex(dtIndex, customFieldColumnDefinitions) : '';
            var hasNoteColumn = !!contextMenuRowColumnKey;
            var hasParentProject = !!(rowData.parent_project_id && parseInt(rowData.parent_project_id, 10) > 0);
            var canEditParentConstruction = canShowEdit && hasParentProject;
            e.preventDefault();
            contextMenuRowProjectId = rowData.id;
            contextMenuIsManagerOnly = !canFullEdit && isManagerOfProject;
            var canEditBd = canEditBusinessDocumentsForContextMenu();
            $rowContextMenu.find('#copyProjectInfoRowBtn').show();
            $rowContextMenu.find('#openParentProjectDetailRowBtn').toggle(hasParentProject);
            $rowContextMenu.find('#quickEditProjectRowBtn').toggle(canShowEdit);
            $rowContextMenu.find('#editParentConstructionNumberRowBtn').toggle(canEditParentConstruction);
            $rowContextMenu.find('#editBusinessDocumentRowBtn').toggle(!!canEditBd);
            $rowContextMenu.find('#addNoteFromRowBtn').toggle(hasNoteColumn);
            $rowContextMenu.find('#addToTodoFromRowBtn').toggle(!!contextMenuTodoEl);
            var hasSecondaryActions = canShowEdit || canEditParentConstruction || !!canEditBd || hasNoteColumn || !!contextMenuTodoEl;
            $rowContextMenu.find('.project-row-context-divider').toggle(hasSecondaryActions);
            if (typeof window.applyDataI18n === 'function') {
                window.applyDataI18n($rowContextMenu[0]);
            }
            $rowContextMenu
                .css({ top: e.pageY + 'px', left: e.pageX + 'px' })
                .show();
        });

        $(document).plInitOn('click.projectRowMenuHide', function() {
            $rowContextMenu.hide();
        });
        $rowContextMenu.on('click', '#copyProjectInfoRowBtn', async function(ev) {
            ev.stopPropagation();
            $rowContextMenu.hide();
            if (!contextMenuRowData || !window.ProjectClipboard) return;
            try {
                var copied = await window.ProjectClipboard.copyProject(contextMenuRowData, teamIdToName);
                if (!copied) throw new Error('copy failed');
                if (typeof showMessage === 'function') {
                    showMessage(typeof translateText === 'function' ? translateText('案件情報をコピーしました') : '案件情報をコピーしました');
                }
            } catch (err) {
                if (typeof showMessage === 'function') {
                    showProjectListError(typeof translateText === 'function' ? translateText('案件情報のコピーに失敗しました') : '案件情報のコピーに失敗しました');
                }
            }
        });
        $rowContextMenu.on('click', '#openParentProjectDetailRowBtn', function(ev) {
            ev.stopPropagation();
            $rowContextMenu.hide();
            var parentUrl = getParentProjectDetailUrl(contextMenuRowData && contextMenuRowData.parent_project_id);
            if (parentUrl) {
                window.location.href = parentUrl;
            }
        });
        $rowContextMenu.on('click', '#quickEditProjectRowBtn', function(ev) {
            ev.stopPropagation();
            $rowContextMenu.hide();
            if (contextMenuRowProjectId && typeof window.openQuickEditProjectModal === 'function') {
                window.openQuickEditProjectModal(contextMenuRowProjectId, contextMenuIsManagerOnly);
            }
        });
        $rowContextMenu.on('click', '#editParentConstructionNumberRowBtn', function(ev) {
            ev.stopPropagation();
            $rowContextMenu.hide();
            if (contextMenuRowData && typeof window.openEditParentConstructionNumberModal === 'function') {
                window.openEditParentConstructionNumberModal(contextMenuRowData);
            }
        });
        $rowContextMenu.on('click', '#addToTodoFromRowBtn', function(ev) {
            ev.stopPropagation();
            $rowContextMenu.hide();
            if (contextMenuTodoEl && typeof window.openAddToTodoModalFromContext === 'function') {
                window.openAddToTodoModalFromContext(contextMenuTodoEl);
            }
            contextMenuTodoEl = null;
        });

        $rowContextMenu.on('click', '#editBusinessDocumentRowBtn', function(ev) {
            ev.stopPropagation();
            $rowContextMenu.hide();
            if (contextMenuRowData && window.app && typeof window.app.openBusinessDocumentModal === 'function') {
                window.app.openBusinessDocumentModal({ id: contextMenuRowData.id });
            }
        });
        $rowContextMenu.on('click', '#addNoteFromRowBtn', function(ev) {
            ev.stopPropagation();
            $rowContextMenu.hide();
            if (!contextMenuRowProjectId || !window.app || !app.openNoteModalFromList) return;
            var noteType = 0;
            if (contextMenuRowColumnKey === 'confirmation_notes_caily') noteType = 1;
            if (contextMenuRowColumnKey === 'confirmation_notes_guis') noteType = 2;
            var displayKey = '';
            // Chỉ set display_column cho các cột hiển thị note (NOTE_DISPLAY_COLUMNS + custom)
            if (NOTE_DISPLAY_COLUMNS.some(function(c){ return c.key === contextMenuRowColumnKey; })) {
                displayKey = contextMenuRowColumnKey;
            } else if (contextMenuRowColumnKey && contextMenuRowColumnKey.indexOf('custom_') === 0) {
                // Tìm label cho custom field theo key
                var label = '';
                (customFieldColumnDefinitions || []).forEach(function(c){
                    if (!label && c.key === contextMenuRowColumnKey) label = c.label || '';
                });
                if (label) displayKey = 'custom:' + label.trim();
            }
            app.openNoteModalFromList(contextMenuRowProjectId, null, noteType, displayKey);
        });

        // ----- Edit parent construction number -----
        const editParentConstructionModalEl = document.getElementById('editParentConstructionNumberModal');
        const editParentConstructionProjectIdInput = document.getElementById('editParentConstructionProjectId');
        const editParentConstructionNumberInput = document.getElementById('editParentConstructionNumberInput');
        const editParentConstructionProjectIdBadge = document.getElementById('editParentConstructionProjectIdBadge');
        const editParentConstructionSaveBtn = document.getElementById('editParentConstructionSaveBtn');
        const editParentConstructionSaveSpinner = document.getElementById('editParentConstructionSaveSpinner');

        window.openEditParentConstructionNumberModal = function(rowData) {
            if (!rowData || !editParentConstructionModalEl) return;
            var projectId = rowData.id ? String(rowData.id) : '';
            var parentProjectId = rowData.parent_project_id ? String(rowData.parent_project_id) : '';
            if (!parentProjectId) {
                showProjectListError('親案件が設定されていません。');
                return;
            }
            if (editParentConstructionProjectIdInput) editParentConstructionProjectIdInput.value = projectId;
            if (editParentConstructionNumberInput) editParentConstructionNumberInput.value = rowData.parent_construction_number || '';
            if (editParentConstructionProjectIdBadge) editParentConstructionProjectIdBadge.textContent = '#' + projectId;
            bootstrap.Modal.getOrCreateInstance(editParentConstructionModalEl).show();
            setTimeout(function() {
                if (editParentConstructionNumberInput && typeof editParentConstructionNumberInput.focus === 'function') {
                    editParentConstructionNumberInput.focus();
                }
            }, 120);
        };

        if (editParentConstructionSaveBtn) {
            plInitListen(editParentConstructionSaveBtn, 'click', async function() {
                var projectId = editParentConstructionProjectIdInput ? String(editParentConstructionProjectIdInput.value || '').trim() : '';
                var constructionNumber = editParentConstructionNumberInput ? String(editParentConstructionNumberInput.value || '').trim() : '';
                if (!projectId) return;

                editParentConstructionSaveBtn.disabled = true;
                if (editParentConstructionSaveSpinner) editParentConstructionSaveSpinner.classList.remove('d-none');
                try {
                    var formData = new FormData();
                    formData.append('project_id', projectId);
                    formData.append('construction_number', constructionNumber);
                    var response = await axios.post('/api/index.php?model=parentproject&method=updateConstructionNumberByProject', formData);
                    if (!response || !response.data || response.data.status !== 'success') {
                        var failMsg = (response && response.data && (response.data.message || response.data.error))
                            ? (response.data.message || response.data.error)
                            : '工事番号の更新に失敗しました。';
                        showProjectListError(failMsg, response && response.data);
                        return;
                    }
                    showMessage(response.data.message || '工事番号を更新しました。', false);
                    if (editParentConstructionModalEl) {
                        bootstrap.Modal.getOrCreateInstance(editParentConstructionModalEl).hide();
                    }
                    if (projectTable) {
                        reloadProjectTable(false);
                    }
                } catch (err) {
                    console.error('Update parent construction number error:', err);
                    var msg = (err && err.response && err.response.data && (err.response.data.message || err.response.data.error))
                        ? (err.response.data.message || err.response.data.error)
                        : '工事番号の更新に失敗しました。';
                    showProjectListError(msg, err);
                } finally {
                    editParentConstructionSaveBtn.disabled = false;
                    if (editParentConstructionSaveSpinner) editParentConstructionSaveSpinner.classList.add('d-none');
                }
            });
        }

        var businessDocumentModalEl = document.getElementById('businessDocumentModal');
        if (businessDocumentModalEl) {
            plInitListen(businessDocumentModalEl, 'shown.bs.modal', function() {
                businessDocumentModalOpen = true;
            });
            plInitListen(businessDocumentModalEl, 'hidden.bs.modal', function() {
                businessDocumentModalOpen = false;
                // Closing without having saved anything leaves the list as it is; reload only
                // when the modal saved something or a reload was postponed while it was open.
                // (An app without the flag keeps the old always-reload behaviour.)
                var savedInModal = !window.app || window.app.businessDocumentSavedSinceOpen !== false;
                if (window.app && typeof window.app.closeBusinessDocumentModal === 'function') {
                    window.app.closeBusinessDocumentModal();
                }
                var needsReload = savedInModal || reloadPendingAfterBusinessDocumentModal;
                reloadPendingAfterBusinessDocumentModal = false;
                if (projectTable && needsReload) {
                    reloadProjectTable(false, { preserveScroll: true });
                }
            });
        }

        // Hide context menu on click elsewhere
        $(document).plInitOn('click', function() {
            $noteContextMenu.hide();
            $rowContextMenu.hide();
        });

        // Handle "メモを追加" click
        $noteContextMenu.on('click', '#addConfirmationNoteBtn', function(e) {
            e.stopPropagation();
            $noteContextMenu.hide();
            if (contextMenuProjectId && window.app && app.openNoteModalFromList) {
                app.openNoteModalFromList(contextMenuProjectId, null, contextMenuNoteType);
            }
        });

        // メモボード full screen for the row's project
        $('#projectTable tbody').on('pointerdown mousedown', '.note-board-open-btn', function(e) {
            e.stopPropagation();
        }).on('click', '.note-board-open-btn', function(e) {
            e.preventDefault();
            e.stopPropagation();
            if (!projectTable || !window.app || !app.openNoteBoardForProject) return;
            var rowData = projectTable.row($(this).closest('tr')).data();
            if (rowData && rowData.id) app.openNoteBoardForProject(rowData.id, rowData.name || '');
        });

        // Hover to show/hide add note icon for empty cells
        $('#projectTable tbody').on('mouseenter', 'td.confirmation-notes-column .empty-notes-cell', function() {
            $(this).find('.add-note-icon').removeClass('d-none');
            $(this).find('.empty-notes-text').addClass('d-none');
        }).on('mouseleave', 'td.confirmation-notes-column .empty-notes-cell', function() {
            $(this).find('.add-note-icon').addClass('d-none');
            $(this).find('.empty-notes-text').removeClass('d-none');
        });

        // Click empty note cell to create new note
        $('#projectTable tbody').on('click', '.empty-notes-cell', function(e) {
            e.stopPropagation();
            const $cell = $(this);
            const projectId = $cell.data('project-id');
            const noteType = $cell.closest('td').data('notes-type') === 'guis' ? 2 : 1;
            if (projectId && window.app && app.openNoteModalFromList) {
                app.openNoteModalFromList(projectId, null, noteType);
            }
        });

        // Click note item (entire block) to edit the corresponding note
        $('#projectTable tbody').on('click', '.confirmation-note-item', function(e) {
            if ($(e.target).closest('.note-pin-everyone-icon, .note-pin-self-icon, .note-drag-handle, .note-board-open-btn').length > 0) {
                return;
            }
            
            e.stopPropagation();
            const $item = $(this);
            if (!projectTable) return;
            const rowData = projectTable.row($item.closest('tr')).data();
            if (!rowData) return;
            const projectId = rowData.id;
            const noteId = $item.data('note-id');
            const noteText = $item.find('.note-text').text();
            if (window.app) {
                if (noteId && app.openNoteModalFromListById) {
                    app.openNoteModalFromListById(projectId, noteId);
                } else if (app.openNoteModalFromList) {
                    // Fallback cho dữ liệu cũ nếu không có note-id
                    app.openNoteModalFromList(projectId, noteText);
                }
            }
        });

        $('#projectTable tbody').on('click', '.confirmation-note-item .note-pin-everyone-icon', function(e) {
            e.preventDefault();
            e.stopPropagation();
            toggleNotePinFromList($(this).closest('.confirmation-note-item'), 'everyone');
        });

        $('#projectTable tbody').on('click', '.confirmation-note-item .note-pin-self-icon', function(e) {
            e.preventDefault();
            e.stopPropagation();
            toggleNotePinFromList($(this).closest('.confirmation-note-item'), 'self');
        });

        // Prevent text-selection when starting a note drag
        $('#projectTable tbody').on('mousedown.noteDragHandle', '.note-drag-handle', function(e) {
            e.preventDefault();
            if (window.getSelection) {
                var sel = window.getSelection();
                if (sel && sel.removeAllRanges) sel.removeAllRanges();
            }
        });

        // Legacy create-form date fields (may be absent on list page)
        if (typeof $().flatpickr === 'function') {
            if ($('#start_date').length) {
                $('#start_date').flatpickr(getProjectFlatpickrOptions({ defaultHour: getStartDateDefaultHour(), defaultMinute: 0 }));
            }
            if ($('#end_date').length) {
                $('#end_date').flatpickr(getProjectFlatpickrOptions({ defaultHour: getDeadlineDefaultHour(), defaultMinute: 0 }));
            }
        }

        bindProjectListFilterFlatpickrLazy();

        var category_id = $('#category_id');
        var company_name = $('#company_name');
        var customer_id = $('#customer_id');
        if (category_id.length) {
            // Initialize Select2 for category
            category_id.wrap('<div class="position-relative"></div>').select2({
                placeholder: '選択してください',
                dropdownParent: category_id.parent(),
                allowClear: true,
                minimumResultsForSearch: 0,
                ajax: {
                    url: '/api/index.php?model=customer&method=list_categories',
                    dataType: 'json',
                    delay: 250,
                    data: function(params) {
                        return {
                            search: params.term,
                            page: params.page || 1
                        };
                    },
                    processResults: function(data) {
                        return {
                            results: data.data.map(function(item) {
                                return {
                                    id: item.id,
                                    text: item.name
                                };
                            })
                        };
                    }
                }
            }).plInitOn('select2:select', function(e) {
                console.log('Category selected:', e.params.data);
                app.newProject.category_id = e.params.data.id;
            }).plInitOn('select2:unselect', function() {
                console.log('Category unselected');
                app.newProject.category_id = '';
            });

            // Hide company_name and customer_id initially and disable their validation
            $('#company_name').closest('.form-group').hide();
            $('#customer_id').closest('.form-group').hide();
            
            // Use setTimeout to ensure app.formValidator is initialized
            setTimeout(() => {
                if (app.formValidator) {
                    app.formValidator.disableValidator('company_name');
                    app.formValidator.disableValidator('customer_id');
                }
            }, 100);

            // Check initial values of company_name and customer_id
            if (company_name.val()) {
                $('#company_name').closest('.form-group').show();
                setTimeout(() => {
                    if (app.formValidator) {
                        app.formValidator.enableValidator('company_name');
                    }
                }, 100);
            }
            if (customer_id.val()) {
                $('#customer_id').closest('.form-group').show();
                setTimeout(() => {
                    if (app.formValidator) {
                        app.formValidator.enableValidator('customer_id');
                    }
                }, 100);
            }

            // When category_id changes
            category_id.on('change', function() {
                const categoryValue = $(this).val();
                console.log('Category changed:', categoryValue);
                
                if (categoryValue) {
                    // Show company_name and enable its validation when category_id has value
                    $('#company_name').closest('.form-group').show();
                    setTimeout(() => {
                        if (app.formValidator) {
                            app.formValidator.enableValidator('company_name');
                            app.formValidator.revalidateField('category_id');
                        }
                    }, 100);
                    // Reset and refresh company_name
                    company_name.val(null).trigger('change');
                    // Hide customer_id, disable its validation and reset
                    $('#customer_id').closest('.form-group').hide();
                    setTimeout(() => {
                        if (app.formValidator) {
                            app.formValidator.disableValidator('customer_id');
                        }
                    }, 100);
                    customer_id.val(null).trigger('change');
                } else {
                    // Hide both fields and disable their validation when no category_id
                    $('#company_name').closest('.form-group').hide();
                    $('#customer_id').closest('.form-group').hide();
                    setTimeout(() => {
                        if (app.formValidator) {
                            app.formValidator.disableValidator('company_name');
                            app.formValidator.disableValidator('customer_id');
                        }
                    }, 100);
                    company_name.val(null).trigger('change');
                    customer_id.val(null).trigger('change');
                }
            });
        }
        
        if (company_name.length) {
            // Initialize Select2 for company
            company_name.wrap('<div class="position-relative"></div>').select2({
                placeholder: '選択してください',
                dropdownParent: company_name.parent(),
                allowClear: true,
                escapeMarkup: function(markup) {
                    return markup;
                },
                language: {
                    noResults: function() {
                        return '見つかりません。<button class="btn btn-warning btn-sm w-50" onclick="app.openNewCustomerModal()">新規顧客を追加</button>';
                    },
                },
                minimumResultsForSearch: 0,
                ajax: {
                    url: '/api/index.php?model=customer&method=list_companies_by_category',
                    dataType: 'json',
                    delay: 250,
                    data: function(params) {
                        return {
                            search: params.term,
                            page: params.page || 1,
                            category_id: category_id.val()
                        };
                    },
                    processResults: function(data) {
                        return {
                            results: data.data.map(function(item) {
                                return {
                                    id: item.company_name,
                                    text: item.company_name
                                };
                            })
                        };
                    }
                }
            }).plInitOn('select2:select', function(e) {
                console.log('Company selected:', e.params.data);
                app.newProject.company_name = e.params.data.id;
            }).plInitOn('select2:unselect', function() {
                console.log('Company unselected');
                app.newProject.company_name = '';
            });

            // When company_name changes
            company_name.on('change', function() {
                const companyValue = $(this).val();
                console.log('Company changed:', companyValue);
                
                if (companyValue) {
                    // Show customer_id and enable its validation when company_name has value
                    $('#customer_id').closest('.form-group').show();
                    setTimeout(() => {
                        if (app.formValidator) {
                            app.formValidator.enableValidator('customer_id');
                            app.formValidator.revalidateField('company_name');
                        }
                    }, 100);
                    // Reset and refresh customer_id
                    customer_id.val(null).trigger('change');
                } else {
                    // Hide customer_id, disable its validation and reset when no company_name
                    $('#customer_id').closest('.form-group').hide();
                    setTimeout(() => {
                        if (app.formValidator) {
                            app.formValidator.disableValidator('customer_id');
                        }
                    }, 100);
                    customer_id.val(null).trigger('change');
                }
            });
        }

        if (customer_id.length) {
            // Initialize Select2 for customer
            customer_id.wrap('<div class="position-relative"></div>').select2({
                placeholder: '選択してください',
                dropdownParent: customer_id.parent(),
                allowClear: true,
                minimumResultsForSearch: 0,
                ajax: {
                    url: '/api/index.php?model=customer&method=list_contacts_by_company',
                    dataType: 'json',
                    delay: 250,
                    data: function(params) {
                        return {
                            search: params.term,
                            page: params.page || 1,
                            company_name: company_name.val()
                        };
                    },
                    processResults: function(data) {
                        return {
                            results: data.data.map(function(item) {
                                return {
                                    id: item.id,
                                    text: item.name
                                };
                            })
                        };
                    }
                }
            }).plInitOn('select2:select', function(e) {
                console.log('Customer selected:', e.params.data);
                app.newProject.customer_id = e.params.data.id;
            }).plInitOn('select2:unselect', function() {
                console.log('Customer unselected');
                app.newProject.customer_id = '';
            });
        }
        
        // Render option cho filterPriority dựa trên priorities (có i18n)
        var $priority = $('#filterPriority');
        $priority.empty();
        var allLabel = translateText('すべて');
        $priority.append('<option value="" data-i18n="すべて">' + allLabel + '</option>');
        priorities.forEach(function(p) {
            var label = translateText(p.name);
            $priority.append('<option value="' + p.key + '" data-i18n="' + p.name + '">' + label + '</option>');
        });
        
        // Gọi khi filter thay đổi hoặc khi load trang
        renderActiveFilters();
        // Gọi lại renderActiveFilters mỗi khi filter thay đổi
        $('#filterYoteiMonth, #filterDeliveryStatus, #filterBusinessDocumentStatus, #filterPriority, #filterProgress, #filterTimeLeft, #filterDateField, #filterDateFrom, #filterDateTo, #filterProjectOrderType, #filterTeam, #filterCompany, #filterTantou, #filterAssignee, #filterNoDates, #filterKeyword, #showInactiveSwitch, #keepFiltersWithKeywordSwitch').plInitOn('change input', function() {
           renderActiveFilters();
        });
        let timer = null;
        $('#filterKeyword').plInitOn('input', function() {
            clearTimeout(timer);
            timer = setTimeout(function() {
                renderActiveFilters();
            }, 500);
        });
        initFilterCompanySelect2();
        initProjectListFilterResetPrefsOffcanvas();

        $('#filterReset').plInitOn('click', function() {
            resetProjectListFilters();
        });

        // 日付検索 modal
        applyDateRangeFilterModalI18n();
        $('#dateRangeFilterModal').off('show.bs.modal.dateRangeFilter').on('show.bs.modal.dateRangeFilter', function() {
            openDateRangeFilterModalSync();
        });
        $('#dateRangeFilterSetToday').off('click.dateRangeFilter').on('click.dateRangeFilter', function() {
            var range = getDateRangePresetRange('today');
            if (range) setDateRangeFilterModalDates(range.from, range.to);
        });
        $(document).off('click.dateRangeFilterPreset', '[data-date-range-preset]')
            .on('click.dateRangeFilterPreset', '[data-date-range-preset]', function() {
                var range = getDateRangePresetRange($(this).attr('data-date-range-preset'));
                if (range) setDateRangeFilterModalDates(range.from, range.to);
            });
        $('#dateRangeFilterClearDates').off('click.dateRangeFilter').on('click.dateRangeFilter', function() {
            setDateRangeFilterModalDates('', '');
        });
        $('#dateRangeFilterClearAll').off('click.dateRangeFilter').on('click.dateRangeFilter', function() {
            clearDateRangeFilterUi();
            $('#dateRangeFilterField').val('');
            $('#dateRangeFilterClearDates').trigger('click');
            var modalEl = document.getElementById('dateRangeFilterModal');
            if (modalEl && window.bootstrap && bootstrap.Modal) {
                var inst = bootstrap.Modal.getInstance(modalEl);
                if (inst) inst.hide();
            }
            saveFiltersToLocalStorage();
            renderActiveFilters();
            reloadProjectTable(true);
        });
        $('#dateRangeFilterApply').off('click.dateRangeFilter').on('click.dateRangeFilter', function() {
            if (!applyDateRangeFilterFromModal()) return;
            var modalEl = document.getElementById('dateRangeFilterModal');
            if (modalEl && window.bootstrap && bootstrap.Modal) {
                var inst = bootstrap.Modal.getInstance(modalEl);
                if (inst) inst.hide();
            }
            saveFiltersToLocalStorage();
            renderActiveFilters();
            reloadProjectTable(true);
        });
        
    }
    
    // Open global customer modal from project list contact link (inline onclick + delegated)
    window.openProjectListCustomerInfo = function(elOrId, evt) {
        if (evt && typeof evt.preventDefault === 'function') {
            evt.preventDefault();
            evt.stopPropagation();
        }
        var customerId = 0;
        if (elOrId && typeof elOrId === 'object' && elOrId.getAttribute) {
            customerId = parseInt(String(elOrId.getAttribute('data-customer-id') || '').split(',')[0], 10) || 0;
            } else {
            customerId = parseInt(String(elOrId || '').split(',')[0], 10) || 0;
        }
        if (!customerId) {
            if (typeof showMessage === 'function') {
                showMessage('顧客情報が見つかりません。', true);
            }
            return false;
        }
        if (typeof window.openGlobalCustomerModal !== 'function') {
            ensureProjectListCustomerModal().then(function() {
                if (typeof window.openGlobalCustomerModal !== 'function') {
                    if (typeof showMessage === 'function') {
                        showMessage('顧客モーダルを開けません。ページを再読み込みしてください。', true);
                    }
                    return;
                }
                Promise.resolve(window.openGlobalCustomerModal(customerId)).catch(function(err) {
                    console.error('openGlobalCustomerModal failed:', err);
                    if (typeof showMessage === 'function') {
                        showMessage('顧客情報の読み込みに失敗しました。', true);
                    }
                });
            }).catch(function(err) {
                console.error('Failed to load customer modal:', err);
                if (typeof showMessage === 'function') {
                    showMessage('顧客モーダルを開けません。ページを再読み込みしてください。', true);
                }
            });
            return false;
        }
        Promise.resolve(window.openGlobalCustomerModal(customerId)).catch(function(err) {
            console.error('openGlobalCustomerModal failed:', err);
            if (typeof showMessage === 'function') {
                showMessage('顧客情報の読み込みに失敗しました。', true);
            }
        });
        return false;
    };
    
    // Setup auto-refresh timer once (independent of DataTable initialization)
    $(document).ready(function() {
        bindProjectListTourLazy();
        // Backup: delegated click (DataTables scrollX may move rows outside #projectTable id)
        $(document).off('click.projectListCustomerInfo').on(
            'click.projectListCustomerInfo',
            '#projectTableCard .js-open-customer-info, #projectTable_wrapper .js-open-customer-info, .js-open-customer-info',
            function(e) {
                return window.openProjectListCustomerInfo(this, e);
            }
        );

        // Note 1-line switch is Vue-bound (inside #app); apply class early for first paint
        applyNoteDisplayOneLineClass();
        applyNoteDisplayFullHeightClass();

        var savedScrollOnLoad = getSavedProjectListScroll();
        if (savedScrollOnLoad) {
            scheduleProjectListScrollRestore(savedScrollOnLoad);
        }
        window.addEventListener('pagehide', saveProjectListScroll);

        // Auto refresh: every 5 minutes after the last load, keeping page and scroll position
        startProjectListAutoRefresh();

        // Wait a bit for Vue app to mount
        setTimeout(function() {
            if (projectListBackNavigationHandled) {
                return;
            }
            if (app && app.selectedDepartment && app.selectedDepartment.id) {
                initializeProjectTable();
            }
        }, 100);
    });
    
    // Handle browser back/forward button (pageshow event)
    window.addEventListener('pageshow', function(event) {
        var savedScroll = getSavedProjectListScroll();
        if (savedScroll) {
            scheduleProjectListScrollRestore(savedScroll);
        }
        handleProjectListRestoreOnShow(event);
    });

    // Helper: parse manager_id / assignment_id token
    // Format: authId:realname:user_image[:userid[:user_ruby]]
    function parseListMemberToken(token) {
        var parts = String(token || '').split(':');
        return {
            authId: parts[0] || '',
            realname: parts[1] || '',
            userImage: parts[2] || '',
            userid: parts[3] || parts[0] || '',
            user_ruby: parts[4] || ''
        };
    }

    function formatListMemberDisplayName(token) {
        var p = parseListMemberToken(token);
        // Hover / +N tooltip: always realname (not ruby)
        return p.realname || p.userid || p.authId || '';
    }

    // Helper function to get initials from name (en/ja → user_ruby)
    function getInitials(name, rubyOrMeta) {
        return getAvatarName(name, rubyOrMeta);
    }

    /**
     * Avatar HTML: unified via renderUserAvatarHtml (initials first).
     */
    /**
     * メンバー / 担当者 cells: "token|token|..." as up to 6 avatar icons (they wrap in the narrow
     * column); from the 7th person on, one "+N" icon with the remaining names on hover.
     */
    function renderListMemberAvatarStack(data) {
        const LIST_MEMBER_MAX_AVATARS = 6;
        if (!data) return '-';
        const members = String(data).split('|').filter(member => member.trim() !== '');
        if (members.length === 0) return '-';
        let html = '<div class="pl-member-avatars">';
        members.slice(0, LIST_MEMBER_MAX_AVATARS).forEach(member => {
            const parsed = parseListMemberToken(member);
            html += renderListAvatarHtml(parsed.realname, parsed.userid || parsed.authId, parsed.userImage, {
                user_ruby: parsed.user_ruby
            });
        });
        if (members.length > LIST_MEMBER_MAX_AVATARS) {
            const remaining = members.slice(LIST_MEMBER_MAX_AVATARS).map(member => formatListMemberDisplayName(member)).join(', ');
            html += '<div class="avatar me-1"><span class="avatar-initial rounded-circle pull-up" data-bs-toggle="tooltip" title="'
                + escapeHtmlForNote(remaining).replace(/"/g, '&quot;') + '">+' + (members.length - LIST_MEMBER_MAX_AVATARS) + '</span></div>';
        }
        html += '</div>';
        return html;
    }

    function renderListAvatarHtml(realname, userId, userImage, opts) {
        opts = opts || {};
        if (typeof renderUserAvatarHtml === 'function') {
            return renderUserAvatarHtml({
                realname: realname,
                userid: userId,
                userImage: userImage,
                user_ruby: opts.user_ruby || opts.ruby || '',
                // Do not add avatar-sm/xs/md — keep base .avatar size for project list
                size: opts.size != null ? opts.size : '',
                extraClass: opts.wrapClass ? String(opts.wrapClass).replace(/\bavatar\b/g, '').replace(/\bavata?r-(xs|sm|md|lg|xl)\b/g, '').trim() : (opts.extraClass || 'me-1'),
                pullUp: opts.pullUp !== false,
                tooltip: opts.tooltip !== false
            });
        }
        // Fallback if main.js not loaded
        var title = escapeHtmlForNote(realname || userId || '');
        var initials = getInitials(realname || userId || '', { userid: userId, user_ruby: opts.user_ruby || '' });
        return '<div class="avatar me-1" data-bs-toggle="tooltip" title="' + title + '">'
            + '<span class="avatar-initial rounded-circle bg-label-primary pull-up">'
            + initials
            + '</span></div>';
    }

    function decodeHtmlEntities(str) {
        var txt = document.createElement('textarea');
        txt.innerHTML = str;
        return txt.value;
    }

    // Helper function để dịch text
    function translateText(key) {
        if (typeof i18next !== 'undefined' && i18next.isInitialized) {
            return i18next.t(key) || key;
        }
        return key;
    }

    function buildI18nHeaderTitle(key) {
        var k = String(key || '').trim();
        if (!k) return '';
        return '<span data-i18n="' + k + '">' + translateText(k) + '</span>';
    }

    function applyI18nToProjectTableUI() {
        if (typeof window.applyDataI18n !== 'function') return;
        var tableWrapper = document.getElementById('projectTable_wrapper');
        if (tableWrapper) window.applyDataI18n(tableWrapper);
        var tableEl = document.getElementById('projectTable');
        if (tableEl) window.applyDataI18n(tableEl);
        var colVisMenu = document.getElementById('columnVisibilityMenu');
        if (colVisMenu) window.applyDataI18n(colVisMenu);
        var toolsRow = document.getElementById('projectListColumnToolsRow');
        if (toolsRow) window.applyDataI18n(toolsRow);
        var presetMount = document.getElementById('projectListPresetMount'); // 表示プリセット (injected menu)
        if (presetMount) window.applyDataI18n(presetMount);
        var resetMenu = document.getElementById('projectListColumnResetDropdown');
        if (resetMenu) {
            var resetWrap = resetMenu.closest('.project-list-column-reset-tools');
            if (resetWrap) window.applyDataI18n(resetWrap);
        }
        var rowCtx = document.getElementById('projectRowContextMenu');
        if (rowCtx) window.applyDataI18n(rowCtx);
        var noteCtx = document.getElementById('confirmationNoteContextMenu');
        if (noteCtx) window.applyDataI18n(noteCtx);
    }

    /** Sau khi Vue cập nhật danh sách 列の表示 — áp dịch data-i18n cho nhãn cột */
    function scheduleColumnVisibilityMenuI18n() {
        if (typeof window === 'undefined' || !window.app || typeof window.app.$nextTick !== 'function') {
            applyI18nToProjectTableUI();
            return;
        }
        window.app.$nextTick(function() {
            applyI18nToProjectTableUI();
        });
    }

    /** Build data-todo-title and data-todo-link for context menu "Thêm vào todo" */
    function getTodoDataAttrs(data, type) {
        if (!data || data.id == null) return '';
        var title = String('#' + data.id + ' ' + (data.name || '')) + (type ? ' ' + type : '');
        var link = String('/project/detail.php?id=' + data.id).replace(/"/g, '&quot;');
        return ' data-todo-title="' + title + '" data-todo-link="' + link + '"';
    }

    /**
     * Hide deadline / overdue badges for finished or non-active projects.
     * completed | cancelled | waiting_invoice | deleted | draft | paused | 納品済み
     */
    function shouldSkipProjectDeadlineBadge(status, isDelivered) {
        if (isDelivered) return true;
        var s = String(status || '').trim().toLowerCase();
        return s === 'completed'
            || s === 'cancelled'
            || s === 'waiting_invoice'
            || s === 'deleted'
            || s === 'draft'
            || s === 'paused';
    }

    function getTimeRemaining(endDate, status, options) {
        options = options || {};
        if (!endDate || shouldSkipProjectDeadlineBadge(status, options.isDelivered)) {
            return null;
        }
        
        const now = moment.tz('Asia/Tokyo');
        const end = moment.tz(endDate, 'Asia/Tokyo');
        
        const isVietnamese = typeof i18next !== 'undefined' && i18next.isInitialized && i18next.language === 'vi';
        const overdueLabel = translateText('超過');
        const dayLabel = translateText('日');
        const hourLabel = translateText('時間');
        const minuteLabel = translateText('分');
        // Short format for badge (max ~70px): d/h/m + 超
        const d = 'd', h = 'h', m = 'm';
        const 超 = '超';

        const parts = (typeof getBusinessDurationParts === 'function')
            ? getBusinessDurationParts(now, end)
            : null;
        const overdue = end.isBefore(now);
        const days = parts
            ? parts.days
            : Math.floor(Math.abs(end.diff(now)) / (1000 * 60 * 60 * 24));
        const hours = parts
            ? parts.hours
            : Math.floor((Math.abs(end.diff(now)) % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
        const minutes = parts
            ? parts.minutes
            : Math.floor((Math.abs(end.diff(now)) % (1000 * 60 * 60)) / (1000 * 60));
        
        if (overdue) {
            let text = '', fullText = '';
            if (days > 0) {
                text = days + d + (hours > 0 ? ' ' + hours + h : '') + ' ' + 超;
                fullText = isVietnamese ? (days + ' ' + dayLabel + (hours > 0 ? ' ' + hours + ' ' + hourLabel : '') + ' ' + overdueLabel) : (days + '日' + (hours > 0 ? hours + '時' : '') + overdueLabel);
            } else if (hours > 0) {
                text = hours + h + ' ' + 超;
                fullText = isVietnamese ? (hours + ' ' + hourLabel + ' ' + overdueLabel) : (hours + '時' + overdueLabel);
            } else {
                text = minutes + m + ' ' + 超;
                fullText = isVietnamese ? (minutes + ' ' + minuteLabel + ' ' + overdueLabel) : (minutes + '分' + overdueLabel);
            }
            return { text: text, fullText: fullText, class: 'bg-danger', isOverdue: true };
        } else {
            let text = '+', fullText = '+';
            let class_name = 'bg-label-info';
            if (days > 0) {
                text += days + d + (hours > 0 ? ' ' + hours + h : '');
                fullText = isVietnamese ? ('+' + days + ' ' + dayLabel + (hours > 0 ? ' ' + hours + ' ' + hourLabel : '')) : ('+' + days + '日' + (hours > 0 ? hours + '時' : ''));
            } else if (hours > 0) {
                text += hours + h;
                fullText = isVietnamese ? ('+' + hours + ' ' + hourLabel) : ('+' + hours + '時');
                class_name = hours <= 24 ? 'bg-label-warning' : 'bg-label-info';
            } else {
                text += minutes + m;
                fullText = isVietnamese ? ('+' + minutes + ' ' + minuteLabel) : ('+' + minutes + '分');
                class_name = 'bg-label-warning';
            }
            return { text: text, fullText: fullText, class: class_name, isOverdue: false };
        }
    }

    function isNoukiStatusDelivered(status) {
        return !!(status && String(status).indexOf('納品済み') !== -1);
    }

    function isProjectNoukiDelivered(row) {
        if (!row) return false;
        if (isCailyBranchUser()) {
            return isNoukiStatusDelivered(row.caily_nouki_status);
        }
        return isNoukiStatusDelivered(row.caily_nouki_status) || isNoukiStatusDelivered(row.guis_nouki_status);
    }

    function getOverdueDeadlineMoment(row) {
        if (!row) return null;
        if (shouldSkipProjectDeadlineBadge(row.status, isProjectNoukiDelivered(row))) return null;

        if (isCailyBranchUser()) {
            return parseProjectDateMoment(row.caily_nouki);
        }

        return parseProjectDateMoment(row.end_date);
    }

    // Helper function to check if project is overdue (期限超過 badge on index list)
    function isProjectOverdue(row) {
        var judgment = getProjectPrimaryScheduleJudgment(row);
        return !!(judgment && judgment.key === 'overdue');
    }

    /** Primary deadline judgment for favorite-column badge (CAILY納期 or 期限日). */
    function getProjectPrimaryScheduleJudgment(row) {
        if (typeof getScheduleJudgment !== 'function') return null;
        var deadline = getOverdueDeadlineMoment(row);
        if (!deadline) return null;
        return getScheduleJudgment(row, deadline, { isDelivered: isProjectNoukiDelivered(row) });
    }

    /** HTML badge for 期限超過 / 進捗遅れ (only one). */
    function renderScheduleJudgmentBadgeHtml(row, deadlineRaw, options) {
        if (typeof getScheduleJudgment !== 'function') return '';
        var judgment = getScheduleJudgment(row, deadlineRaw, options || {});
        if (!judgment) return '';
        var text = (typeof translateText === 'function' ? translateText(judgment.textKey) : judgment.textKey);
        return '<span class="badge ' + judgment.className + ' mt-1 ' + REMOVE_FOR_EXCEL_CLASS + '" style="font-size: 0.65rem; padding: 0.15rem 0.35rem; white-space: nowrap;">' + text + '</span>';
    }
    
    // Helper function to check if project period is undecided (期間未定)
    // Hidden when any of guis_nouki / caily_nouki / end_date is set
    function isFilledDeadline(value) {
        if (value === undefined || value === null) return false;
        var s = String(value).trim();
        return s !== '' && s !== '-' && s !== '0000-00-00' && s !== '0000-00-00 00:00:00';
    }
    function isPeriodUndecided(row) {
        const skipStatuses = ['completed', 'cancelled', 'paused', 'deleted'];
        if (!row || skipStatuses.includes(row.status)) return false;
        if (isFilledDeadline(row.guis_nouki) || isFilledDeadline(row.caily_nouki) || isFilledDeadline(row.end_date)) {
            return false;
        }
        return true;
    }
    
    function getStartDateLabel(startDate) {
        if (!startDate) return null;
        const now = moment.tz('Asia/Tokyo');
        const start = moment.tz(startDate, 'Asia/Tokyo');
        const nowStart = now.clone().startOf('day');
        const startStart = start.clone().startOf('day');
        const daysDiff = startStart.diff(nowStart, 'days');
        if (daysDiff < 0) return null;
        if (daysDiff === 0) {
            const t = translateText('start_today');
            return { text: (t && t !== 'start_today') ? t : '開始今日', class: 'bg-label-danger' };
        }
        if (daysDiff === 1) {
            const t = translateText('start_tomorrow');
            return { text: (t && t !== 'start_tomorrow') ? t : '開始明日', class: 'bg-label-info' };
        }
        if (daysDiff >= 2) {
            let template = translateText('start_in_n_days') || '';
            if (!template || template === 'start_in_n_days' || template.indexOf('{{n}}') === -1) {
                template = '開始{{n}}日後';
            }
            const text = template.replace(/\{\{n\}\}/g, daysDiff);
            return { text: text, class: 'bg-label-info' };
        }
        return null;
    }

    var app;
    function bootProjectListVueApp() {
        const { createApp } = Vue;
        app = createApp({
            // ProjectNoteModalMixin (project-note-modal-mixin.js): メモ modal shared with 案件詳細
            mixins: [window.BusinessDocumentModalMixin, window.BusinessDocumentUiMixin, window.ProjectNoteModalMixin, window.ProjectNoteBoardMixin].filter(Boolean),
            data() {
                return {
                    loading: true,
                    selectedDepartment: null,
                    noteDisplayOneLine: false,
                    noteDisplayFullHeight: false,
                    showClearAllFavoritesBtn: false,
                    projects: [],
                    departments: [],
                    branches: [],
                    selectedStatusKeys: [],
                    statusSelectMode: loadStatusSelectMode(),
                    statuses: statuses,
                    userPermissions: null,
                    newProject: {
                        name: '',
                        description: '',
                        status: 'draft',
                        priority: 'medium',
                        start_date: '',
                        end_date: '',
                        team: [],
                        members: [],
                        manager: [],
                        department_id: '',
                        building_size: '',
                        building_type: '',
                        building_number: '',
                        building_branch: '',
                        project_number: '',
                        project_order_type: '新規',
                        estimated_hours: '',
                        amount: '',
                        customer_id: '',
                        company_name: '',
                        teams: '',
                        branch_id: '',
                        contact_name: '',
                        contact_phone: ''
                    },
                    categories: [],
                    companies: [],
                    contacts: [],
                    users: [],
                    teams: [],
                    isEdit: false,
                    perPage: 20,
                    currentPage: 1,
                    editingId: null,
                    deletingId: null,
                    tagifyInstance: null,
                    teamTagifyInstance: null,
                    membersTagifyInstance: null,
                    managerTagifyInstance: null,
                    customerTagifyInstance: null,
                    formValidator: null,
                    // Notes (確認必要メモ)
                    notes: [],
                    showNoteModal: false,
                    isNoteEditMode: false,
                    currentEditingNoteId: null, // Track which note is being edited
                    NOTE_LABEL_OTHER: NOTE_LABEL_OTHER,
                    noteLabelsCache: {},
                    editingNote: {
                        id: null,
                        title: '',
                        content: '',
                        is_important: false,
                        needs_confirmation: false,
                        display_column: '',
                        label: '',
                        labelSelect: '',
                        labelOther: '',
                        user_id: null
                    },
                    currentNoteProjectId: null,
                    currentNoteDepartmentId: null,
                    /** メモボード (full screen): the project it shows, null while closed */
                    noteBoardProjectId: null,
                    quillNoteInstance: null,
                    quillNoteContent: '',
                    savingNote: false,
                    // Kadai queue properties
                    kadaiProjects: [],
                    isKadaiQueueExpanded: false,
                    // Column visibility (thứ tự đồng bộ với bảng sau khi merge COLUMN_ORDER)
                    availableColumns: buildAvailableColumnsList([], null, loadColumnVisibilityFromLocalStorage([])),
                    filterMyProjects: false
                }
            },
            computed: {
                /** Note type 1 is CAILYメモ; 省エネ departments call it 入力注意点項目 (same name as the list column). */
                cailyNoteLabel() {
                    const name = this.selectedDepartment && this.selectedDepartment.name ? String(this.selectedDepartment.name) : '';
                    const label = name.indexOf('省エネ') !== -1 ? '入力注意点項目' : 'CAILYメモ';
                    return typeof translateText === 'function' ? translateText(label) : label;
                },
                isCailyBranchUser() {
                    return typeof window !== 'undefined' && window.IS_CAILY_BRANCH_USER === true;
                },
                /** 省エネ tab: 高度なフィルター hides the filters that department does not use. */
                isEnergyDepartmentTab() {
                    void this.selectedDepartment;
                    return isEnergyDepartmentSelectedForStatus();
                },
                allStatusesSelected() {
                    var keys = this.selectedStatusKeys || [];
                    var visible = this.visibleStatuses || [];
                    return visible.length > 0 && visible.every(function(s) { return keys.indexOf(s.key) !== -1; });
                },
                visibleStatuses() {
                    // Depend on selectedDepartment so filter buttons refresh when dept changes
                    void this.selectedDepartment;
                    if (typeof getVisibleProjectStatuses === 'function') {
                        return getVisibleProjectStatuses();
                    }
                    return (this.statuses || []).filter(function(s) { return !s.energyOnly; });
                },
                visibleColumnOptions() {
                    if (!this.isCailyBranchUser) return this.availableColumns || [];
                    var self = this;
                    var canView = typeof canViewEndDateColumn === 'function'
                        ? canViewEndDateColumn()
                        : (self.userPermissions && self.userPermissions.project_view_end_date == 1);
                    return (this.availableColumns || []).filter(function(col) {
                        if (col.key === 'guis_nouki' || col.key === 'end_date') return canView;
                        return true;
                    });
                },
                canViewEndDate() {
                    if (!this.isCailyBranchUser) return true;
                    if (typeof USER_ROLE !== 'undefined' && USER_ROLE === 'administrator') return true;
                    if (typeof canViewEndDateColumn === 'function') return canViewEndDateColumn();
                    return !!(this.userPermissions && this.userPermissions.project_view_end_date == 1);
                },
                createUrl() {
                   if(this.selectedDepartment) {
                    return `create.php?department_id=${this.selectedDepartment.id}`;
                   }
                   return `create.php`;
                },
                /** Options cho select 表示列: NOTE_DISPLAY_COLUMNS (giống detail) + custom fields, loại trùng tên khác suffix 状況 */
                noteDisplayColumnOptions() {
                    function normLabel(t) { return (t || '').replace(/状況$/, ''); }
                    const canView = typeof canViewEndDateColumn === 'function'
                        ? canViewEndDateColumn()
                        : (this.userPermissions && this.userPermissions.project_view_end_date == 1);
                    const hiddenForCaily = this.isCailyBranchUser
                        ? { guis_nouki: !canView, end_date: !canView }
                        : {};
                    const hiddenForDirector = this.canViewProjectDirectorColumns()
                        ? {}
                        : (typeof PROJECT_DIRECTOR_COLUMN_KEYS !== 'undefined' ? PROJECT_DIRECTOR_COLUMN_KEYS : {});
                    // Columns only 省エネ departments use are not offered on the other tabs
                    const hiddenForOtherDepts = this.isEnergyDepartmentTab ? {} : ENERGY_ONLY_COLUMN_KEYS;
                    const namedNoteCols = (typeof namedDefaultTaskColumnDefinitions !== 'undefined' ? namedDefaultTaskColumnDefinitions : [])
                        .map(function(c) { return { key: c.key, label: c.label }; });
                    const list = (typeof NOTE_DISPLAY_COLUMNS !== 'undefined' ? NOTE_DISPLAY_COLUMNS : [])
                        .concat(namedNoteCols)
                        .filter(function(c) {
                            return !hiddenForCaily[c.key] && !hiddenForDirector[c.key] && !hiddenForOtherDepts[c.key];
                        })
                        .map(function(c) {
                        return { value: c.key, text: c.label };
                    });
                    const seen = {};
                    const seenNorm = {};
                    list.forEach(function(o) {
                        seen[o.value] = true;
                        seenNorm[normLabel(o.text)] = true;
                    });
                    const customDefs = (typeof customFieldColumnDefinitions !== 'undefined' && customFieldColumnDefinitions) ? customFieldColumnDefinitions : [];
                    customDefs.forEach(function(c) {
                        var val = 'custom:' + (c.label || '').trim();
                        var n = normLabel(c.label);
                        if (val !== 'custom:' && !seen[val] && !seenNorm[n]) {
                            seen[val] = true;
                            seenNorm[n] = true;
                            list.push({ value: val, text: (c.label || '').trim() });
                        }
                    });
                    return list;
                },
                noteLabels() {
                    const fromSelected = this.selectedDepartment && Array.isArray(this.selectedDepartment.note_labels)
                        ? this.selectedDepartment.note_labels
                        : null;
                    if (fromSelected && fromSelected.length) {
                        return fromSelected;
                    }
                    const deptId = this.currentNoteDepartmentId
                        || (this.selectedDepartment && this.selectedDepartment.id)
                        || null;
                    if (deptId && this.noteLabelsCache[deptId]) {
                        return this.noteLabelsCache[deptId];
                    }
                    return [];
                },
                noteLabelSelectOptions() {
                    const otherVal = this.NOTE_LABEL_OTHER;
                    return (this.noteLabels || []).filter(function(l) {
                        return l && l.name && l.name !== 'その他' && l.name !== otherVal;
                    });
                },
                canSaveNote() {
                    const raw = (this.quillNoteContent || this.editingNote.content || '').trim();
                    return this.noteContentHasText(raw);
                },
                canDeleteCurrentNote() {
                    return !!(this.editingNote && this.editingNote.id);
                },
                /** メモボード: 案件一覧 lets everyone add / edit notes (see canEditNote) */
                canAddNote() {
                    return true;
                }
            },
            mounted() {
                // Load filter state from localStorage
                let filters = {};
                try {
                    filters = JSON.parse(localStorage.getItem(FILTER_STORAGE_KEY) || '{}');
                } catch (e) {
                    filters = {};
                }
                if (filters.myProjects !== undefined) {
                    this.filterMyProjects = filters.myProjects == 1;
                }
                // Khôi phục status đã lưu (nếu có) để hiển thị trong 適用中のフィルター
                this.selectedStatusKeys = normalizeProjectStatusKeys(filters.statusKeys || filters.statusKey || '');
                this.noteDisplayOneLine = isNoteDisplayOneLine();
                applyNoteDisplayOneLineClass(this.noteDisplayOneLine);
                this.noteDisplayFullHeight = isNoteDisplayFullHeight();
                applyNoteDisplayFullHeightClass(this.noteDisplayFullHeight);
            
                // Load column visibility (thứ tự giống bảng khi đã chọn department / có save order)
                migrateColumnVisibilityStorageIfNeeded(customFieldColumnDefinitions || []);
                const columnVisibility = loadColumnVisibilityFromLocalStorage(customFieldColumnDefinitions || []);
                const depIdMount = this.selectedDepartment && this.selectedDepartment.id;
                this.availableColumns = buildAvailableColumnsList([], depIdMount, columnVisibility);
                this.$nextTick(() => {
                    applyI18nToProjectTableUI();
                    applyNoteDisplayOneLineClass(this.noteDisplayOneLine);
                    applyNoteDisplayFullHeightClass(this.noteDisplayFullHeight);
                });
            
                this.loadDepartments();
                // Không load dự án ngay lập tức, chỉ load khi có department được chọn

                window.addEventListener('ai-action-success', (event) => {
                    const { action } = event.detail || {};
                    if (action && action.type && (action.type.indexOf('project_') === 0 || action.type.indexOf('parent_project_') === 0)) {
                        this.loadProjects();
                    }
                });
            
                // Auto-refresh kadai queue every 5 minutes (chỉ khi có department được chọn)
                // setInterval(() => {
                //     if (this.selectedDepartment && this.selectedDepartment.id) {
                //         this.loadKadaiProjects();
                //     }
                // }, 5 * 60 * 1000);

                // Initialize Tagify for project_order_type
                this.$nextTick(() => {
                    const input = document.querySelector('#project_order_type');
                    if (input && window.Tagify) {
                        this.tagifyInstance = new Tagify(input, {
                            whitelist: ['新規', '修正', '新規修正', '変更', '免震', '耐震', '計画変更', '契約図', '実施図'],
                            maxTags: 5,
                            dropdown: {
                                maxItems: 20,
                                classname: "tags-look",
                                enabled: 0,
                                closeOnSelect: true
                            },
                            callbacks: {
                                add: (e) => {
                                    const tags = this.tagifyInstance.value.map(tag => tag.value);
                                    this.newProject.project_order_type = tags;
                                    if (this.formValidator) {
                                        this.formValidator.revalidateField('project_order_type');
                                    }
                                },
                                remove: (e) => {
                                    const tags = this.tagifyInstance.value.map(tag => tag.value);
                                    this.newProject.project_order_type = tags;
                                    if (this.formValidator) {
                                        this.formValidator.revalidateField('project_order_type');
                                    }
                                }
                            }
                        });

                        // Set default value
                        if (!this.newProject.project_order_type || this.newProject.project_order_type.length === 0) {
                            this.tagifyInstance.addTags(['新規']);
                        } else if (Array.isArray(this.newProject.project_order_type)) {
                            this.tagifyInstance.addTags(this.newProject.project_order_type);
                        }
                    }
                });

                // Initialize Tagify for team, members, and manager
                this.$nextTick(() => {
                    // Initialize Tagify for team
                    const teamInput = document.querySelector('input[name="team_tags"]');
                    if (teamInput && window.Tagify) {
                        this.teamTagifyInstance = new Tagify(teamInput, {
                            whitelist: [],
                            maxTags: 5,
                            dropdown: {
                                maxItems: 20,
                                classname: "tags-look",
                                enabled: 0,
                                closeOnSelect: false
                            },
                            callbacks: {
                                add: (e) => {
                                    const teamId = e.detail.tag.id;
                                    const teams = this.teamTagifyInstance.value.map(team => team.id);
                                    this.newProject.teams = teams;
                                    this.loadTeamMembers(teamId);
                                    if (this.formValidator) {
                                        this.formValidator.revalidateField('team_tags');
                                    }
                                },
                                remove: (e) => {
                                    const teams = this.teamTagifyInstance.value.map(team => team.id);
                                    this.newProject.teams = teams;
                                    this.newProject.members = [];
                                    if (this.membersTagifyInstance) {
                                        this.membersTagifyInstance.removeAllTags();
                                    }
                                    if (this.formValidator) {
                                        this.formValidator.revalidateField('team_tags');
                                    }
                                }
                            }
                        });
                    }

                    // Initialize Tagify for members
                    const membersInput = document.querySelector('input[name="members_tags"]');
                    if (membersInput && window.Tagify) {
                        this.membersTagifyInstance = new Tagify(membersInput, {
                            whitelist: [],
                            maxTags: 10,
                            dropdown: {
                                maxItems: 20,
                                classname: "tags-look",
                                enabled: 0,
                                closeOnSelect: true
                            },
                            callbacks: {
                                add: (e) => {
                                    const members = this.membersTagifyInstance.value.map(member => member.id);
                                    this.newProject.members = members;
                                    if (this.formValidator) {
                                        this.formValidator.revalidateField('members_tags');
                                    }
                                },
                                remove: (e) => {
                                    const members = this.membersTagifyInstance.value.map(member => member.id);
                                    this.newProject.members = members;
                                    if (this.formValidator) {
                                        this.formValidator.revalidateField('members_tags');
                                    }
                                }
                            }
                        });
                    }

                    // Initialize Tagify for manager
                    const managerInput = document.querySelector('input[name="manager_tags"]');
                    if (managerInput && window.Tagify) {
                        this.managerTagifyInstance = new Tagify(managerInput, {
                            whitelist: [],
                            maxTags: 10,
                            dropdown: {
                                maxItems: 20,
                                classname: "tags-look",
                                enabled: 0,
                                closeOnSelect: true
                            },
                            callbacks: {
                                add: (e) => {
                                    const manager = this.managerTagifyInstance.value.map(manager => manager.id);
                                    this.newProject.manager = manager;
                                    if (this.formValidator) {
                                        this.formValidator.revalidateField('manager_tags');
                                    }
                                },
                                remove: (e) => {
                                    const manager = this.managerTagifyInstance.value.map(manager => manager.id);
                                    this.newProject.manager = manager;
                                    if (this.formValidator) {
                                        this.formValidator.revalidateField('manager_tags');
                                    }
                                }
                            }
                        });
                    }
                });

                // Initialize form validation
                const form = document.querySelector('#newProjectModal form');
                if (form) {
                    this.formValidator = FormValidation.formValidation(form, {
                        fields: {
                            name: {
                                validators: {
                                    notEmpty: {
                                        message: 'お施主様名を入力してください'
                                    }
                                }
                            },
                            department_id: {
                                validators: {
                                    notEmpty: {
                                        message: '部署を選択してください'
                                    }
                                }
                            },
                            category_id: {
                                validators: {
                                    callback: {
                                        message: 'カテゴリを選択してください',
                                        callback: function(input) {
                                            const categoryValue = $('#category_id').val();
                                            console.log('Validating category_id:', categoryValue);
                                            return categoryValue && categoryValue !== '';
                                        }
                                    }
                                }
                            },
                            company_name: {
                                validators: {
                                    callback: {
                                        message: '会社名を選択してください',
                                        callback: function(input) {
                                            const companyValue = $('#company_name').val();
                                            console.log('Validating company_name:', companyValue);
                                            return companyValue && companyValue !== '';
                                        }
                                    }
                                }
                            },
                            customer_id: {
                                validators: {
                                    callback: {
                                        message: '担当者名を選択してください',
                                        callback: function(input) {
                                            const customerValue = $('#customer_id').val();
                                            console.log('Validating customer_id:', customerValue);
                                            return customerValue && customerValue !== '';
                                        }
                                    }
                                }
                            },
                            building_size: {
                                validators: {
                                    notEmpty: {
                                        message: '建物規模を入力してください'
                                    }
                                }
                            },
                            building_type: {
                                validators: {
                                    notEmpty: {
                                        message: '建物種類を入力してください'
                                    }
                                }
                            },
                            project_number: {
                                validators: {
                                    notEmpty: {
                                        message: '連絡番号を入力してください'
                                    }
                                }
                            },
                            project_order_type: {
                                validators: {
                                    callback: {
                                        message: '受注形態を選択してください',
                                        callback: function(input) {
                                            return app.tagifyInstance && app.tagifyInstance.value.length > 0;
                                        }
                                    }
                                }
                            },
                            priority: {
                                validators: {
                                    notEmpty: {
                                        message: '優先度を選択してください'
                                    }
                                }
                            },
                            status: {
                                validators: {
                                    notEmpty: {
                                        message: '案件状況を選択してください'
                                    }
                                }
                            },
                            start_date: {
                                validators: {
                                    notEmpty: {
                                        message: '開始日を選択してください'
                                    }
                                }
                            },
                            end_date: {
                                validators: {
                                    notEmpty: {
                                        message: '期限日を選択してください'
                                    }
                                }
                            },
                            team_tags: {
                                validators: {
                                    callback: {
                                        message: 'チームを選択してください',
                                        callback: function(input) {
                                            return app.teamTagifyInstance && app.teamTagifyInstance.value.length > 0;
                                        }
                                    }
                                }
                            },
                            members_tags: {
                                validators: {
                                    callback: {
                                        message: 'メンバーを選択してください',
                                        callback: function(input) {
                                            return app.membersTagifyInstance && app.membersTagifyInstance.value.length > 0;
                                        }
                                    }
                                }
                            },
                            manager_tags: {
                                validators: {
                                    callback: {
                                        message: 'メンバーを選択してください',
                                        callback: function(input) {
                                            return app.managerTagifyInstance && app.managerTagifyInstance.value.length > 0;
                                        }
                                    }
                                }
                            }
                        },
                        plugins: {
                            trigger: new FormValidation.plugins.Trigger(),
                            bootstrap5: new FormValidation.plugins.Bootstrap5({
                                eleValidClass: '',
                                rowSelector: '.form-control-validation'
                            }),
                        },
                    });
                }
            },
            beforeUnmount() {
                // Clean up Tagify instances when component is destroyed
                if (this.tagifyInstance) {
                    this.tagifyInstance.destroy();
                }
                if (this.teamTagifyInstance) {
                    this.teamTagifyInstance.destroy();
                }
                if (this.membersTagifyInstance) {
                    this.membersTagifyInstance.destroy();
                }
                if (this.managerTagifyInstance) {
                    this.managerTagifyInstance.destroy();
                }
            },
            methods: {
                // Department localStorage methods
                saveSelectedDepartmentToLocalStorage(department) {
                    if (department && department.id) {
                        localStorage.setItem(SELECTED_DEPARTMENT_KEY, JSON.stringify({
                            id: department.id,
                            name: department.name,
                            can_project: department.can_project
                        }));
                    }
                },
            
                loadSelectedDepartmentFromLocalStorage() {
                    try {
                        const savedDepartment = localStorage.getItem(SELECTED_DEPARTMENT_KEY);
                        if (savedDepartment) {
                            return JSON.parse(savedDepartment);
                        }
                    } catch (error) {
                        console.error('Error loading selected department from localStorage:', error);
                    }
                    return null;
                },
            
                async loadDepartments() {
                    this.loading = true;
                    try {
                        const response = await axios.get('/api/index.php?model=department&method=listByUser');
                        this.departments = response.data || [];
                        this.noteLabelsCache = {};

                        if (this.departments.length === 0) {
                            this.selectedDepartment = null;
                            this.loading = false;
                            showProjectListError('どの部署にも所属していません。管理者に問い合わせてください。');
                            return;
                        }

                        if (this.selectedDepartment && this.selectedDepartment.id) {
                            const matched = this.departments.find(
                                (d) => d && d.id == this.selectedDepartment.id && d.can_project == 1
                            );
                            if (matched) {
                                this.selectedDepartment = matched;
                                this.saveSelectedDepartmentToLocalStorage(matched);
                                this.loading = false;
                                return;
                            }
                            this.selectedDepartment = null;
                        }

                            const savedDepartment = this.loadSelectedDepartmentFromLocalStorage();
                            if (savedDepartment) {
                            const department = this.departments.find(
                                (d) => d && d.id == savedDepartment.id && d.can_project == 1
                            );
                                if (department) {
                                    this.viewProjects(department);
                                    return;
                                }
                            }
                        
                        const firstDepartment = this.departments.find((d) => d && d.can_project == 1);
                            if (firstDepartment) {
                                this.viewProjects(firstDepartment);
                            } else {
                                this.loading = false;
                            showProjectListError('どの部署にも所属していません。管理者に問い合わせてください。');
                        }
                    } catch (error) {
                        console.error('Error loading departments:', error);
                        this.loading = false;
                        if (this.selectedDepartment && this.selectedDepartment.id) {
                            return;
                        }
                        this.departments = [];
                        showProjectListError('どの部署にも所属していません。管理者に問い合わせてください。');
                    }
                },
                async getUserPermissions(departmentId) {
                    try {
                        const response = await axios.get(`/api/index.php?model=department&method=get_user_permission_by_department&userid=${USER_ID}&department_id=${departmentId}`);
                        this.userPermissions = response.data;
                        return this.userPermissions;
                    } catch (error) {
                        console.error('Error loading user permissions:', error);
                        this.userPermissions = null;
                        return null;
                    }
                },
                // Check if user has specific permission
                hasPermission(permission) {
                    if(USER_ROLE == 'administrator') return true;
                    if (!this.userPermissions) return false;
                    return this.userPermissions[permission] == 1;
                },
                // Check if user can perform project actions
                canAddProject() {
                    return this.hasPermission('project_add');
                },
                canEditProject() {
                    return this.hasPermission('project_edit');
                },
                canDeleteProject() {
                    return this.hasPermission('project_delete');
                },
                canManageProject() {
                    return this.hasPermission('project_manager');
                },
                canViewProjectDirectorColumns() {
                    if (USER_ROLE == 'administrator') return true;
                    if (!this.userPermissions) return false;
                    return this.userPermissions.project_director == 1
                        || this.userPermissions.project_director_stat == 1
                        || this.userPermissions.project_director_view == 1
                        || this.userPermissions.project_director_edit == 1;
                },
                canCommentProject() {
                    return this.hasPermission('project_comment');
                },
                // ----- Notes (確認必要メモ) methods -----
                async loadNotesForProject(projectId) {
                    try {
                        const response = await axios.get(`/api/index.php?model=project&method=getNotes&project_id=${projectId}`);
                        if (response.data && response.data.status === 'success') {
                            this.notes = response.data.data || [];
                        } else {
                            this.notes = [];
                        }
                    } catch (error) {
                        console.error('Error loading notes:', error);
                        this.notes = [];
                    }
                },
                resolveNoteDepartmentId(projectId) {
                    if (this.selectedDepartment && this.selectedDepartment.id) {
                        return this.selectedDepartment.id;
                    }
                    try {
                        if (typeof projectTable !== 'undefined' && projectTable) {
                            const rows = projectTable.rows({ page: 'current' }).data().toArray();
                            const row = rows.find(r => String(r.id) === String(projectId));
                            if (row && row.department_id) return row.department_id;
                        }
                    } catch (e) { /* ignore */ }
                    return null;
                },
                async ensureNoteLabelsForDepartment(departmentId) {
                    if (!departmentId) return;
                    if (this.noteLabelsCache[departmentId]) return;
                    if (this.selectedDepartment
                        && String(this.selectedDepartment.id) === String(departmentId)
                        && Array.isArray(this.selectedDepartment.note_labels)) {
                        this.noteLabelsCache[departmentId] = this.selectedDepartment.note_labels;
                        return;
                    }
                    try {
                        const response = await axios.get('/api/index.php?model=department&method=get&id=' + departmentId);
                        const labels = Array.isArray(response.data && response.data.note_labels)
                            ? response.data.note_labels
                            : [];
                        this.noteLabelsCache[departmentId] = labels;
                    } catch (e) {
                        this.noteLabelsCache[departmentId] = [];
                    }
                },
                getNoteLabelStyle(labelName) {
                    if (!labelName) return {};
                    const found = (this.noteLabels || []).find(l => l && l.name === labelName);
                    const color = (found && found.color) ? found.color : '#6c757d';
                    return { '--note-label-color': color };
                },
                buildEmptyEditingNote(overrides = {}) {
                    return Object.assign({
                        id: null,
                        title: '',
                        content: '',
                        is_important: false,
                        needs_confirmation: 0,
                        display_column: '',
                        label: '',
                        labelSelect: '',
                        labelOther: '',
                        bg_color: '',
                        visibility: 'all',
                        created_at: '',
                        realname: '',
                        user_id: null
                    }, overrides);
                },
                applySavedLabelToEditingNote(labelValue) {
                    const label = (labelValue != null && labelValue !== undefined) ? String(labelValue).trim() : '';
                    this.editingNote.label = label;
                    if (!label) {
                        this.editingNote.labelSelect = '';
                        this.editingNote.labelOther = '';
                        return;
                    }
                    const predefined = (this.noteLabelSelectOptions || []).some(l => l && l.name === label);
                    if (predefined) {
                        this.editingNote.labelSelect = label;
                        this.editingNote.labelOther = '';
                    } else {
                        this.editingNote.labelSelect = this.NOTE_LABEL_OTHER;
                        this.editingNote.labelOther = label;
                    }
                },
                onNoteLabelSelectChange() {
                    if (this.editingNote.labelSelect !== this.NOTE_LABEL_OTHER) {
                        this.editingNote.labelOther = '';
                    }
                },
                onNotePinEveryoneChange() {},
                resolveNoteLabelForSave() {
                    if (this.editingNote.labelSelect === this.NOTE_LABEL_OTHER) {
                        return String(this.editingNote.labelOther || '').trim().slice(0, 100);
                    }
                    return String(this.editingNote.labelSelect || '').trim().slice(0, 100);
                },
                openNoteModalFromListById(projectId, noteId) {
                    this.currentNoteProjectId = projectId;
                    this.currentNoteDepartmentId = this.resolveNoteDepartmentId(projectId);
                    this.showNoteModal = true;
                    this.isNoteEditMode = true;
                    this.currentEditingNoteId = noteId; // Track which note is being edited
                    this.focusNoteModal();
                    this.destroyQuillNoteEditor();
                    this.quillNoteContent = '';
                
                    // Reset editing note
                    this.editingNote = this.buildEmptyEditingNote();
                    Promise.all([
                        this.loadNotesForProject(projectId),
                        this.ensureNoteLabelsForDepartment(this.currentNoteDepartmentId)
                    ]).then(() => {
                        const match = this.notes.find(n => String(n.id) === String(noteId));
                        if (match) {
                            this.editingNote = this.buildEmptyEditingNote({
                                id: match.id,
                                title: match.title,
                                content: decodeHtmlForNote(match.content),
                                is_important: match.is_important == 1,
                                needs_confirmation: Number(match.needs_confirmation) || 0,
                                display_column: (match.display_column != null && match.display_column !== undefined) ? String(match.display_column) : '',
                                bg_color: match.bg_color || '',
                                visibility: match.visibility || 'all',
                                created_at: match.created_at || '',
                                realname: match.realname || '',
                                user_id: match.user_id
                            });
                            this.applySavedLabelToEditingNote(match.label);
                            this.quillNoteContent = this.editingNote.content || '';
                        }
                        this.$nextTick(() => {
                            this.initQuillNoteEditor();
                        });
                    });
                },
                openNoteModalFromList(projectId, noteContent = null, noteType = 0, displayColumnKey = '') {
                    this.currentNoteProjectId = projectId;
                    this.currentNoteDepartmentId = this.resolveNoteDepartmentId(projectId);
                    this.showNoteModal = true;
                    this.isNoteEditMode = true;
                    this.currentEditingNoteId = null; // No specific note ID for fallback mode
                    this.focusNoteModal();
                    this.destroyQuillNoteEditor();
                    this.quillNoteContent = '';
                    // noteType: 1 = CAILYメモ, 2 = GUISメモ. Nếu noteType = 0, set mặc định theo branch hiện tại (NOTE_DEFAULT_TYPE)
                    if (!noteType && typeof window !== 'undefined' && typeof window.NOTE_DEFAULT_TYPE !== 'undefined') {
                        var def = parseInt(window.NOTE_DEFAULT_TYPE, 10);
                        if (!isNaN(def)) noteType = def;
                    }
                    this.editingNote = this.buildEmptyEditingNote({
                        needs_confirmation: noteType || 0,
                        display_column: displayColumnKey || ''
                    });
                    Promise.all([
                        this.loadNotesForProject(projectId),
                        this.ensureNoteLabelsForDepartment(this.currentNoteDepartmentId)
                    ]).then(() => {
                        if (noteContent) {
                            const trimmed = noteContent.trim();
                            const match = this.notes.find(n => (n.content || '').trim() === trimmed && (n.needs_confirmation == 1 || n.needs_confirmation == 2));
                            if (match) {
                                this.editingNote = this.buildEmptyEditingNote({
                                    id: match.id,
                                    title: match.title,
                                    content: decodeHtmlForNote(match.content),
                                    is_important: match.is_important == 1,
                                    needs_confirmation: Number(match.needs_confirmation) || 0,
                                    display_column: (match.display_column != null && match.display_column !== undefined) ? String(match.display_column) : (displayColumnKey || ''),
                                    bg_color: match.bg_color || '',
                                    visibility: match.visibility || 'all',
                                    created_at: match.created_at || '',
                                    realname: match.realname || '',
                                    user_id: match.user_id
                                });
                                this.applySavedLabelToEditingNote(match.label);
                                this.quillNoteContent = this.editingNote.content || '';
                            } else {
                                this.editingNote.content = decodeHtmlForNote(noteContent);
                                this.editingNote.needs_confirmation = noteType || 0;
                                this.quillNoteContent = this.editingNote.content || '';
                            }
                        }
                        this.$nextTick(() => {
                            this.initQuillNoteEditor();
                        });
                    });
                },
                closeNoteModal() {
                    this.showNoteModal = false;
                    this.isNoteEditMode = false;
                    this.savingNote = false;
                    this.currentEditingNoteId = null; // Clear editing note tracking
                    // the open メモボード keeps its project's labels (colours of the label chips)
                    this.currentNoteDepartmentId = this.noteBoardProjectId
                        ? this.resolveNoteDepartmentId(this.noteBoardProjectId)
                        : null;
                    this.destroyQuillNoteEditor();
                
                    this.editingNote = this.buildEmptyEditingNote();
                    this.quillNoteContent = '';
                },
                getNoteDisplayColumnLabel(value) {
                    if (!value) return '';
                    const opts = this.noteDisplayColumnOptions || [];
                    const o = opts.find(function(x) { return x.value === value; });
                    return o ? o.text : value;
                },
                getQuillNoteHtml() {
                    if (!this.quillNoteInstance) return '';
                    if (typeof this.quillNoteInstance.getSemanticHTML === 'function') {
                        return this.quillNoteInstance.getSemanticHTML();
                    }
                    return this.quillNoteInstance.root ? this.quillNoteInstance.root.innerHTML : '';
                },
                syncNoteEditorContent() {
                    if (!this.quillNoteInstance) return;
                    this.quillNoteContent = this.getQuillNoteHtml();
                },
                noteContentHasText(rawContent) {
                    if (!rawContent) return false;
                    const text = String(rawContent).replace(/<[^>]*>/g, '').replace(/&nbsp;/gi, ' ').trim();
                    return text.length > 0;
                },
                initQuillNoteEditor() {
                    if (!this.isNoteEditMode || !this.showNoteModal) return;
                    this.destroyQuillNoteEditor();
                    var self = this;
                    ensureProjectListQuill().then(function() {
                        if (!self.isNoteEditMode || !self.showNoteModal) return;
                        self.$nextTick(() => {
                    setTimeout(() => {
                        const toolbarOptions = [
                            ['bold', 'italic', 'underline', 'strike'],
                            [{ color: [] }, { background: [] }],
                            [{ list: 'ordered' }, { list: 'bullet' }],
                            [{ header: '1' }, { header: '2' }, 'blockquote'],
                            ['link', 'clean']
                        ];
                        const el = document.getElementById('quill_note_content');
                        if (!el || typeof Quill === 'undefined') return;
                        self.quillNoteInstance = new Quill(el, {
                            bounds: el,
                            placeholder: 'メモの詳細を入力してください...',
                            modules: {
                                toolbar: {
                                    container: toolbarOptions
                                }
                            },
                            theme: 'snow'
                        });
                        if (self.editingNote.content) {
                            const html = typeof decodeHtmlEntities !== 'undefined' ? decodeHtmlEntities(self.editingNote.content) : self.editingNote.content;
                            self.quillNoteInstance.root.innerHTML = html;
                        }
                            self.syncNoteEditorContent();
                        self.quillNoteInstance.on('text-change', () => {
                                self.syncNoteEditorContent();
                        });
                        }, 100);
                        });
                    }).catch(function(err) {
                        console.error('Failed to load Quill for note editor:', err);
                    });
                },
                destroyQuillNoteEditor() {
                        const el = document.getElementById('quill_note_content');
                        if (el) {
                        const editorRoot = el.closest('.custom_editor');
                        if (editorRoot) {
                            editorRoot.querySelectorAll('.ql-toolbar').forEach(function(toolbar) {
                                toolbar.remove();
                            });
                        }
                            el.innerHTML = '';
                        el.className = 'custom_editor_content';
                        }
                    this.quillNoteInstance = null;
                    this.quillNoteContent = '';
                },
                getNoteEditorContent() {
                    const fromEditor = this.getQuillNoteHtml().trim();
                    if (fromEditor) return fromEditor;
                    return ((this.quillNoteContent || '').trim() || (this.editingNote.content || '').trim());
                },
                hasNoteEditorContent() {
                    return this.noteContentHasText(this.getNoteEditorContent());
                },
                async saveNote() {
                    if (this.savingNote) return;
                    const rawContent = this.getNoteEditorContent();
                    if (!this.hasNoteEditorContent()) {
                        showProjectListError('内容を入力してください');
                        return;
                    }
                    if (!this.currentNoteProjectId) {
                        showProjectListError('プロジェクトIDが取得できません');
                        return;
                    }
                    if (this.editingNote.labelSelect === this.NOTE_LABEL_OTHER && !this.resolveNoteLabelForSave()) {
                        showProjectListError('その他のラベルを入力してください');
                        return;
                    }
                    this.savingNote = true;
                    try {
                        const formData = new FormData();
                        formData.append('project_id', this.currentNoteProjectId);
                        formData.append('content', rawContent);
                        // ピン（全員） is not offered on 自分のみ notes
                        var pinEveryone = !!this.editingNote.is_important && this.editingNote.visibility !== 'self';
                        formData.append('is_important', pinEveryone ? 1 : 0);
                        formData.append('needs_confirmation', this.editingNote.needs_confirmation ? this.editingNote.needs_confirmation : 0);
                        formData.append('display_column', this.editingNote.display_column || '');
                        formData.append('label', this.resolveNoteLabelForSave());
                        formData.append('bg_color', this.editingNote.bg_color || '');
                        formData.append('visibility', this.editingNote.visibility || 'all');
                    
                        let response;
                        if (this.editingNote.id) {
                            formData.append('id', this.editingNote.id);
                            response = await axios.post('/api/index.php?model=project&method=updateNote', formData);
                        } else {
                            response = await axios.post('/api/index.php?model=project&method=addNote', formData);
                        }
                    
                        if (response.data && response.data.status === 'success') {
                            showMessage('メモが保存されました');
                            this.closeNoteModal();
                            if (this.noteBoardProjectId) {
                                this.reloadNoteBoard();
                            } else if (projectTable) {
                                // Only this project's row changed
                                refreshProjectRow(this.currentNoteProjectId);
                            }
                        } else {
                            showProjectListError('メモの保存に失敗しました', response.data);
                        }
                    } catch (error) {
                        console.error('Error saving note:', error);
                        showProjectListError('メモの保存に失敗しました', error);
                    } finally {
                        this.savingNote = false;
                    }
                },
                async deleteCurrentNote() {
                    if (!this.editingNote || !this.editingNote.id) return;
                    if (!confirm('このメモを削除しますか？')) return;
                    try {
                        const formData = new FormData();
                        formData.append('id', this.editingNote.id);
                        const response = await axios.post('/api/index.php?model=project&method=deleteNote', formData);
                        if (response.data && response.data.status === 'success') {
                            showMessage('メモが削除されました');
                            this.closeNoteModal();
                            if (this.noteBoardProjectId) {
                                this.reloadNoteBoard();
                            } else if (projectTable) {
                                // Only this project's row changed
                                refreshProjectRow(this.currentNoteProjectId);
                            }
                        } else {
                            showProjectListError('メモの削除に失敗しました', response.data);
                        }
                    } catch (error) {
                        console.error('Error deleting note:', error);
                        showProjectListError('メモの削除に失敗しました', error);
                    }
                },
                canEditNote(note) {
                    // 案件一覧ではひとまず全ユーザーに編集を許可
                    return true;
                },
                // ----- メモボード (project-note-board-mixin.js): one project's board, full screen -----
                async openNoteBoardForProject(projectId, projectName) {
                    if (!projectId) return;
                    this.clearNoteFilters();
                    this.noteBoardProjectId = projectId;
                    this.noteBoardProjectName = projectName || '';
                    this.currentNoteProjectId = projectId;
                    this.currentNoteDepartmentId = this.resolveNoteDepartmentId(projectId);
                    this.notes = [];
                    this.noteBoardLoading = true;
                    this.enterNoteBoardFullscreen();
                    try {
                        await Promise.all([
                            this.loadNotesForProject(projectId),
                            this.ensureNoteLabelsForDepartment(this.currentNoteDepartmentId)
                        ]);
                    } finally {
                        this.noteBoardLoading = false;
                    }
                },
                onNoteBoardClosed() {
                    this.noteBoardProjectId = null;
                    this.noteBoardProjectName = '';
                },
                getNoteBoardProjectId() {
                    return this.noteBoardProjectId;
                },
                /** After a change on the board: its notes and the project's row in the table */
                async reloadNoteBoard() {
                    const projectId = this.noteBoardProjectId;
                    if (!projectId) return;
                    await this.loadNotesForProject(projectId);
                    if (projectTable) refreshProjectRow(projectId);
                },
                noteBoardNotify(message, type) {
                    if (type === 'error') showProjectListError(message);
                    else showMessage(message);
                },
                /** Board card / メモを追加 → the note modal for the board's project */
                openNoteModal(note) {
                    const projectId = this.noteBoardProjectId;
                    if (!projectId) return;
                    if (note && note.id) this.openNoteModalFromListById(projectId, note.id);
                    else this.openNoteModalFromList(projectId, null, 0);
                },
                canDeleteNote(note) {
                    return !!(note && note.id);
                },
                async deleteNote(noteId) {
                    if (!noteId || !confirm('このメモを削除しますか？')) return false;
                    try {
                        const formData = new FormData();
                        formData.append('id', noteId);
                        const response = await axios.post('/api/index.php?model=project&method=deleteNote', formData);
                        if (response.data && response.data.status === 'success') {
                            showMessage('メモが削除されました');
                            await this.reloadNoteBoard();
                            return true;
                        }
                        showProjectListError('メモの削除に失敗しました', response.data);
                    } catch (error) {
                        console.error('Error deleting note:', error);
                        showProjectListError('メモの削除に失敗しました', error);
                    }
                    return false;
                },
                async loadUsers() {
                    try {
                        const response = await axios.get('/api/index.php?model=department&method=get_users&department_id=' + this.selectedDepartment.id);
                        this.users = response.data || [];
                    } catch (error) {
                        console.error('Error loading users:', error);
                    }
                },
                async loadTeams() {
                    try {
                        const response = await axios.get('/api/index.php?model=team&method=listbydepartment&department_id=' + this.selectedDepartment.id);
                        this.teams = response.data || [];
                        return this.teams;
                    } catch (error) {
                        console.error('Error loading teams:', error);
                        return [];
                    }
                },
                getOrderTypeBadgeClass(orderType) {
                    const type = String(orderType || '').trim();
                    switch (type) {
                        case '修正':
                            return 'bg-warning'; // Yellow for edit
                        case '新規':
                            return 'bg-primary'; // Blue for new
                        case '新規修正':
                            return 'bg-success'; // Green for new revision
                        case '変更':
                            return 'bg-danger'; // Red for change
                        default:
                            return 'bg-info'; // Gray for unknown types
                    }
                },
                exportProjectListExcel() {
                    exportProjectListToExcel();
                },
                syncBusinessDocumentListRow() {
                    // Không reload/cập nhật DataTable khi modal đang mở — auto-save gọi liên tục;
                    // bảng được refresh một lần khi đóng modal (hidden.bs.modal).
                },
                viewProjects(department) {
                    if (!department || !department.id) {
                        console.error('Invalid department object:', department);
                        return;
                    }
                
                    this.loading = true;
                    // Each department has its own filters: park the current ones, take this department's
                    var filtersSwitched = switchProjectListFiltersToDepartment(department.id);
                    this.selectedDepartment = department;
                    if (filtersSwitched) {
                        markFilterAssigneeOptionsStale();
                        loadFiltersFromLocalStorage();
                        renderActiveFilters();
                    }
                    // Drop 省エネ-only status filters when leaving that department
                    if (!isEnergyDepartmentSelectedForStatus() && Array.isArray(this.selectedStatusKeys) && this.selectedStatusKeys.length) {
                        this.selectedStatusKeys = this.selectedStatusKeys.filter(function(k) {
                            return !ENERGY_ONLY_PROJECT_STATUS_KEYS[String(k || '').trim()];
                        });
                    }
                    // Cập nhật context chat để AI biết đang xem danh sách dự án của department nào
                    if (typeof window !== 'undefined') {
                        window.__chatPageContext = window.__chatPageContext || {};
                        window.__chatPageContext.page = 'project_list';
                        window.__chatPageContext.department_id = department && department.id ? department.id : null;
                    }
                    // Save selected department to localStorage
                    this.saveSelectedDepartmentToLocalStorage(department);

                    var savedScroll = getSavedProjectListScroll();
                    if (savedScroll) {
                        scheduleProjectListScrollRestore(savedScroll);
                    } else {
                        pendingScrollRestore = null;
                    }
                
                    // Destroy bảng cũ để refresh đúng custom fields và 列の表示 của department mới
                    destroyProjectTable();
                
                    // Reset teams/members UI for new department (before async loads)
                    if (this.teamTagifyInstance) {
                        this.teamTagifyInstance.removeAllTags();
                    }
                    if (this.membersTagifyInstance) {
                        this.membersTagifyInstance.removeAllTags();
                    }
                    this.newProject.members = [];

                    // Overlap permission + teams + users while Vue flushes DOM
                    var teamsPromise = this.loadTeams();
                    var usersPromise = this.loadUsers();
                    var permissionsPromise = this.getUserPermissions(department.id);

                    this.$nextTick(async () => {
                        try {
                            await permissionsPromise;
                            refreshProjectListSortFieldOptions();
                            if (typeof syncCanViewEndDateBodyClass === 'function') {
                                syncCanViewEndDateBodyClass();
                            } else if (typeof document !== 'undefined' && document.body) {
                                document.body.classList.toggle('can-view-end-date', canViewEndDateColumn());
                            }
                            // DataTable serverSide already ajax-loads on init — do not reload here
                            await initializeProjectTable();
                        } finally {
                            this.loading = false;
                        }
                    });

                    teamsPromise.then(() => {
                        if (this.teamTagifyInstance) {
                            this.teamTagifyInstance.whitelist = this.teams.map(team => ({
                                id: team.id,
                                value: team.name,
                                name: team.name
                            }));
                        }
                        refreshFilterTeamSelect(this.teams);
                    });
                    usersPromise.then(() => {
                        refreshFilterAssigneeSelect(this.users);
                    });
                    usersPromise.then(() => {
                        if (this.membersTagifyInstance) {
                            this.membersTagifyInstance.whitelist = this.users.map(user => ({
                                id: user.id,
                                value: user.user_name,
                                name: user.user_name
                            }));
                        }
                        if (this.managerTagifyInstance) {
                            this.managerTagifyInstance.whitelist = this.users.map(user => ({
                                id: user.id,
                                value: user.user_name,
                                name: user.user_name
                            }));
                        }
                    });
                },
                isStatusFilterSelected(status) {
                    return this.selectedStatusKeys.indexOf(status.key) !== -1;
                },
                getVisibleStatusKeys() {
                    return (this.visibleStatuses || []).map(function(s) { return s.key; });
                },
                /** 単一選択 = at most one status; 複数選択 = free toggle */
                setStatusSelectMode(mode) {
                    if (!STATUS_SELECT_MODES[mode]) mode = 'multiple';
                    this.statusSelectMode = mode;
                    saveStatusSelectMode(mode);
                    if (mode === 'single' && this.selectedStatusKeys.length > 1) {
                        this.selectedStatusKeys = [this.selectedStatusKeys[0]];
                        this.applyStatusFilterChange();
                    }
                },
                /** すべて選択: every status this department shows; the mode stays as it is */
                selectAllProjectStatusFilter() {
                    this.selectedStatusKeys = this.getVisibleStatusKeys();
                    this.applyStatusFilterChange();
                },
                toggleProjectStatusFilter(status) {
                    const key = status && status.key;
                    if (!isValidProjectStatusKey(key)) return;
                    const idx = this.selectedStatusKeys.indexOf(key);
                    if (this.statusSelectMode === 'single') {
                        // Clicking the only selected one clears it; otherwise (incl. after すべて選択) keep just this one
                        const onlyThis = idx >= 0 && this.selectedStatusKeys.length === 1;
                        this.selectedStatusKeys = onlyThis ? [] : [key];
                    } else if (idx >= 0) {
                        this.selectedStatusKeys.splice(idx, 1);
                    } else {
                        this.selectedStatusKeys.push(key);
                    }
                    this.applyStatusFilterChange();
                },
                /** すべて解除: no status filter */
                clearProjectStatusFilter() {
                    if (!this.selectedStatusKeys.length) return;
                    this.selectedStatusKeys = [];
                    this.applyStatusFilterChange();
                },
                applyStatusFilterChange() {
                    if (typeof saveFiltersToLocalStorage === 'function') {
                        saveFiltersToLocalStorage();
                    }
                    renderActiveFilters();
                    if (projectTable && $.fn.DataTable.isDataTable('#projectTable')) {
                        applyProjectListDefaultSort(projectTable);
                    }
                    this.loadProjects();
                },
                filterProjectByStatus(status) {
                    this.toggleProjectStatusFilter(status);
                },
                onNoteDisplayOneLineChange() {
                    setNoteDisplayOneLine(!!this.noteDisplayOneLine);
                },
                onNoteDisplayFullHeightChange() {
                    setNoteDisplayFullHeight(!!this.noteDisplayFullHeight);
                },
                onFavoritesFilterChange() {
                    const isChecked = $('#filterFavoritesOnly').is(':checked');
                    this.showClearAllFavoritesBtn = isChecked;
                    // Save filter state to localStorage
                    saveFiltersToLocalStorage();
                    if (projectTable) {
                        reloadProjectTable(true);
                    }
                },
                async toggleProjectFavorite(projectId, element) {
                    try {
                        const formData = new FormData();
                        formData.append('project_id', projectId);
                    
                        const response = await axios.post('/api/index.php?model=project&method=toggleFavorite', formData);
                    
                        if (response.data && response.data.status === 'success') {
                            // Update icon appearance
                            const isFavorite = response.data.is_favorite;
                            $(element).toggleClass('text-warning', isFavorite).toggleClass('text-muted', !isFavorite);
                            $(element).attr('title', isFavorite ? 'お気に入りから削除' : 'お気に入りに追加');
                        
                            // Update row data if table exists
                            if (projectTable) {
                                const row = $(element).closest('tr');
                                const rowData = projectTable.row(row).data();
                                if (rowData) {
                                    rowData.is_favorite = isFavorite ? 1 : 0;
                                }
                            }
                        } else {
                            showProjectListError(response.data?.message || '操作に失敗しました。', response.data);
                        }
                    } catch (error) {
                        console.error('Error toggling favorite:', error);
                        showProjectListError('操作に失敗しました。', error);
                    }
                },
                async clearAllFavorites() {
                    try {
                        const result = await Swal.fire({
                            title: '確認',
                            text: 'すべてのお気に入りを削除しますか？',
                            icon: 'warning',
                            showCancelButton: true,
                            confirmButtonColor: '#d33',
                            cancelButtonColor: '#3085d6',
                            confirmButtonText: '削除',
                            cancelButtonText: 'キャンセル'
                        });
                    
                        if (result.isConfirmed) {
                            const response = await axios.post('/api/index.php?model=project&method=clearAllFavorites');
                        
                            if (response.data && response.data.status === 'success') {
                                // Uncheck the favorites filter
                                $('#filterFavoritesOnly').prop('checked', false);
                                this.showClearAllFavoritesBtn = false;
                                // Reload the table
                                if (projectTable) {
                                    reloadProjectTable(true);
                                }
                            } else {
                                showProjectListError(response.data?.message || '削除に失敗しました。', response.data);
                            }
                        }
                    } catch (error) {
                        console.error('Error clearing all favorites:', error);
                        showProjectListError('削除に失敗しました。', error);
                    }
                },
                async loadProjects() {
                    try {
                        // Ensure DataTable is initialized before reloading
                        if (!projectTable || !$.fn.DataTable.isDataTable('#projectTable')) {
                            await initializeProjectTable();
                        } else {
                            reloadProjectTable(true);
                        }
                    } catch (error) {
                        console.error('Error loading projects:', error);
                    }
                },
                openNewProjectModal() {
                    this.isEdit = false;
                    this.editingId = null;
                    this.resetProjectForm();
                    if (this.selectedDepartment) {
                        this.newProject.department_id = this.selectedDepartment.id;
                    }
                    const modal = new bootstrap.Modal(document.getElementById('newProjectModal'));
                    modal.show();
                },
                async editProject(project) {
                    this.isEdit = true;
                    this.editingId = project.id;
                    this.newProject = {
                        name: project.name || '',
                        description: project.description || '',
                        status: project.status || 'draft',
                        priority: project.priority || 'medium',
                        start_date: project.start_date || '',
                        end_date: project.end_date || '',
                        members: [],
                        department_id: project.department_id || '',
                        building_size: project.building_size || '',
                        building_type: project.building_type || '',
                        project_number: project.project_number || '',
                        project_order_type: project.project_order_type || ['new'],
                        estimated_hours: project.estimated_hours || '',
                        amount: project.amount || '',
                        teams: project.teams || '',
                        customer_id: project.customer_id || '',
                        company_name: project.company_name || '',
                        branch_id: project.branch_id || '',
                        contact_name: project.contact_name || '',
                        contact_phone: project.contact_phone || ''
                    };
                    const modal = new bootstrap.Modal(document.getElementById('newProjectModal'));
                    modal.show();
                    // List API omits description — load full row fields for edit form
                    try {
                        const res = await axios.get('/api/index.php?model=project&method=getById&id=' + encodeURIComponent(project.id));
                        const p = res.data && res.data.data ? res.data.data : (res.data || {});
                        if (p && p.id) {
                            this.newProject.description = p.description || '';
                            if (p.building_size) this.newProject.building_size = p.building_size;
                            if (p.building_type) this.newProject.building_type = p.building_type;
                            if (p.contact_phone) this.newProject.contact_phone = p.contact_phone;
                        }
                    } catch (e) {
                        console.warn('Failed to load project detail for edit:', e);
                    }
                },
                async saveProject() {
                    if (!this.formValidator) {
                        console.error('Form validator not initialized');
                        return;
                    }

                    // Check field visibility and disable validation for hidden fields
                    const companyNameVisible = $('#company_name').closest('.form-group').is(':visible');
                    const customerIdVisible = $('#customer_id').closest('.form-group').is(':visible');

                    // Store original validation state
                    const originalValidators = {};
                
                    if (!companyNameVisible) {
                        originalValidators.company_name = true;
                        this.formValidator.disableValidator('company_name');
                    }
                    if (!customerIdVisible) {
                        originalValidators.customer_id = true;
                        this.formValidator.disableValidator('customer_id');
                    }

                    // Validate the form
                    const status = await this.formValidator.validate();

                    // Restore original validation state
                    Object.keys(originalValidators).forEach(field => {
                        this.formValidator.enableValidator(field);
                    });

                    if (status === 'Valid') {
                        try {
                            const formData = new FormData();
                            formData.append('model', 'project');
                            formData.append('method', this.isEdit ? 'edit' : 'add');
                        
                            if (this.isEdit) {
                                formData.append('id', this.editingId);
                            }
                        
                            // Get and validate Select2 values
                            const categorySelect = $('#category_id');
                            const companySelect = $('#company_name');
                            const customerSelect = $('#customer_id');
                        
                            const categoryId = categorySelect.select2('data')[0]?.id || '';
                            const companyName = companySelect.select2('data')[0]?.id || '';
                            const customerId = customerSelect.select2('data')[0]?.id || '';
                        
                            // Update newProject with Select2 values
                            this.newProject.category_id = categoryId;
                            this.newProject.company_name = companyName;
                            this.newProject.customer_id = customerId;
                        
                            // Get team data from Tagify
                            const teamData = this.teamTagifyInstance ? this.teamTagifyInstance.value.map(tag => tag.id || tag.value) : [];
                            const membersData = this.membersTagifyInstance ? this.membersTagifyInstance.value.map(tag => tag.id || tag.value) : [];
                            const managerData = this.managerTagifyInstance ? this.managerTagifyInstance.value.map(tag => tag.id || tag.value) : [];
                        
                            // Append all project data
                            Object.keys(this.newProject).forEach(key => {
                                if (key === 'members' && Array.isArray(this.newProject[key])) {
                                    // Use membersData from Tagify instead of this.newProject.members
                                    membersData.forEach(member => {
                                        formData.append('members[]', member);
                                    });
                                } else if (key === 'team') {
                                    // Add team data from Tagify
                                    teamData.forEach(team => {
                                        formData.append('team[]', team);
                                    });
                                } else if (key === 'manager') {
                                    // Add manager data from Tagify
                                    managerData.forEach(manager => {
                                        formData.append('manager[]', manager);
                                    });
                                } else if (key === 'project_order_type' && this.tagifyInstance) {
                                    const tags = this.tagifyInstance.value.map(tag => tag.value);
                                    formData.append(key, JSON.stringify(tags));
                                } else {
                                    formData.append(key, this.newProject[key] || '');
                                }
                            });
                        
                            // Explicitly add Select2 values to ensure they're included
                            if (categoryId) {
                                formData.set('category_id', categoryId);
                            }
                            if (companyName) {
                                formData.set('company_name', companyName);
                            }
                            if (customerId) {
                                formData.set('customer_id', customerId);
                            }


                            const response = await axios.post('/api/index.php?model=project&method=add', formData);
                        
                            if (response.data.status == 'success') {
                                showMessage(this.isEdit ? 'プロジェクトを更新しました。' : 'プロジェクトを作成しました。');
                                bootstrap.Modal.getInstance(document.getElementById('newProjectModal')).hide();
                                this.loadProjects();
                                this.resetProjectForm();
                            } else{
                                showProjectListError('プロジェクトの保存に失敗しました。', response.data);
                            }
                        } catch (error) {
                            console.error('Error saving project:', error);
                            showProjectListError('プロジェクトの保存に失敗しました。', error);
                        }
                    }
                },
                deleteProject(id) {
                    this.deletingId = id;
                    const modal = new bootstrap.Modal(document.getElementById('deleteModal'));
                    modal.show();
                },
                async confirmDelete() {
                    try {
                        const formData = new FormData();
                        formData.append('model', 'project');
                        formData.append('method', 'delete');
                        formData.append('id', this.deletingId);
                    
                        const response = await axios.post('/api/index.php?model=project&method=delete', formData);
                    
                        if (response.data) {
                            showMessage('プロジェクトを削除しました。');
                            bootstrap.Modal.getInstance(document.getElementById('deleteModal')).hide();
                            this.loadProjects();
                        }
                    } catch (error) {
                        console.error('Error deleting project:', error);
                        if (error.response?.data?.error) {
                            showProjectListError(error.response.data.error, error.response.data);
                        } else {
                            showProjectListError('プロジェクトの削除に失敗しました。', error);
                        }
                    }
                },
                resetProjectForm() {
                    this.newProject = {
                        name: '',
                        description: '',
                        status: 'draft',
                        priority: 'medium',
                        start_date: '',
                        end_date: '',
                        team: [],
                        members: [],
                        manager: [],
                        department_id: '',
                        building_size: '',
                        building_type: '',
                        building_number: '',
                        building_branch: '',
                        project_number: '',
                        project_order_type: '新規',
                        estimated_hours: '',
                        amount: '',
                        customer_id: '',
                        company_name: '',
                        branch_id: '',
                        contact_name: '',
                        contact_phone: ''
                    };
                    this.companies = [];
                    this.contacts = [];
                
                    // Reset Tagify instances
                    if (this.tagifyInstance) {
                        this.tagifyInstance.removeAllTags();
                        this.tagifyInstance.addTags(['新規']);
                    }
                    if (this.teamTagifyInstance) {
                        this.teamTagifyInstance.removeAllTags();
                    }
                    if (this.membersTagifyInstance) {
                        this.membersTagifyInstance.removeAllTags();
                    }
                    if (this.managerTagifyInstance) {
                        this.managerTagifyInstance.removeAllTags();
                    }

                    // Reset Select2 dropdowns
                    $('#category_id').val(null).trigger('change');
                    $('#company_name').val(null).trigger('change');
                    $('#customer_id').val(null).trigger('change');

                    // Hide dependent fields
                    $('#company_name').closest('.form-group').hide();
                    $('#customer_id').closest('.form-group').hide();

                    // Reset form validation
                    if (this.formValidator) {
                        this.formValidator.resetForm();
                        this.formValidator.disableValidator('company_name');
                        this.formValidator.disableValidator('customer_id');
                    }
                },
                async loadCategories() {
                    try {
                        const response = await axios.get('/api/index.php?model=customer&method=list_categories');
                        if (response.data && response.data.data) {
                            this.categories = response.data.data;
                        }
                    } catch (error) {
                        console.error('Error loading categories:', error);
                    }
                },
                async loadCompanies() {
                    try {
                        const response = await axios.get('/api/index.php?model=customer&method=list_companies');
                        if (response.data && response.data.data) {
                            this.companies = response.data.data;
                        }
                    } catch (error) {
                        console.error('Error loading companies:', error);
                    }
                },
                async loadContacts() {
                    try {
                        const response = await axios.get('/api/index.php?model=customer&method=list_contacts');
                        if (response.data && response.data.data) {
                            this.contacts = response.data.data;
                        }
                    } catch (error) {
                        console.error('Error loading contacts:', error);
                    }
                },
                async onCategoryChange() {
                    if (this.newProject.category_id) {
                        try {
                            const response = await axios.get(`/api/index.php?model=customer&method=list_companies_by_category&category_id=${this.newProject.category_id}`);
                            if (response.data && response.data.data) {
                                this.companies = response.data.data;
                                // Reset company and contact selections
                                this.newProject.company_name = '';
                                this.newProject.customer_id = '';
                                this.contacts = [];
                            }
                        } catch (error) {
                            console.error('Error loading companies:', error);
                            this.companies = [];
                        }
                    } else {
                        this.companies = [];
                        this.newProject.company_name = '';
                        this.newProject.customer_id = '';
                        this.contacts = [];
                    }
                },
                async onCompanyChange() {
                    if (this.newProject.company_name) {
                        try {
                            const response = await axios.get(`/api/index.php?model=customer&method=list_contacts_by_company&company_name=${encodeURIComponent(this.newProject.company_name)}`);
                            if (response.data && response.data.data) {
                                this.contacts = response.data.data;
                                // Reset contact selection
                                this.newProject.customer_id = '';
                            }
                        } catch (error) {
                            console.error('Error loading contacts:', error);
                            this.contacts = [];
                        }
                    } else {
                        this.contacts = [];
                        this.newProject.customer_id = '';
                    }
                },
                openNewCustomerModal() {
                    // Close dropdown of select2
                    $('#customer_id').select2('close');
                    // Open new customer modal
                    const modal = new bootstrap.Modal(document.getElementById('newCustomerModal'));
                    modal.show();
                },
                async loadTeamMembers(teamId) {
                    try {
                        const response = await axios.get(`/api/index.php?model=team&method=get&id=${teamId}`);
                        if (response.data && response.data.members && response.data.whitelist) {
                            const members = response.data.members.map(member => ({
                                id: member.user_id,
                                value: member.user_name,
                                name: member.user_name
                            }));
                        
                            if (this.membersTagifyInstance) {
                                this.membersTagifyInstance.addTags(members);
                                this.newProject.members = [...this.newProject.members, ...members.map(m => m.id)];
                            }
                        }
                    } catch (error) {
                        console.error('Error loading team members:', error);
                    }
                },
            
                // Kadai Queue Methods
                async loadKadaiProjects() {
                    // Chỉ load dự án khi có department được chọn
                    if (!this.selectedDepartment || !this.selectedDepartment.id) {
                        this.kadaiProjects = [];
                        return;
                    }
                
                    try {
                        const url = `/api/index.php?model=project&method=list_kadai&department_id=${this.selectedDepartment.id}`;
                        const response = await axios.get(url);
                        if (response.data && response.data.data) {
                            this.kadaiProjects = response.data.data;
                        } else {
                            this.kadaiProjects = [];
                        }
                    } catch (error) {
                        console.error('Error loading kadai projects:', error);
                        this.kadaiProjects = [];
                    }
                },
            
                toggleKadaiQueue() {
                    this.isKadaiQueueExpanded = !this.isKadaiQueueExpanded;
                },
            
                async refreshKadaiQueue() {
                    await this.loadKadaiProjects();
                },
            
                getStatusBadgeClass(status) {
                    const statusObj = this.statuses.find(s => s.key === status);
                    return statusObj ? `bg-${statusObj.color}` : 'bg-secondary';
                },
            
                getStatusName(status) {
                    const statusObj = this.statuses.find(s => s.key === status);
                    return statusObj ? statusObj.name : status;
                },
            
                formatDate(dateString) {
                    return formatProjectDateTimeInline(dateString);
                },
            
                async moveToMainProject(project) {
                    try {
                        const formData = new FormData();
                        formData.append('model', 'project');
                        formData.append('method', 'edit');
                        formData.append('id', project.id);
                        formData.append('is_kadai', '0');
                    
                        const response = await axios.post('/api/index.php?model=project&method=edit', formData);
                    
                        if (response.data.status === 'success') {
                            showMessage('プロジェクトをメインプロジェクトに移動しました。');
                            // Refresh both lists
                            await this.loadKadaiProjects();
                            if (projectTable) {
                                reloadProjectTable(true);
                            }
                        } else {
                            showProjectListError('プロジェクトの移動に失敗しました。', response.data);
                        }
                    } catch (error) {
                        console.error('Error moving project:', error);
                        showProjectListError('プロジェクトの移動に失敗しました。', error);
                    }
                },
            
                toggleColumnVisibility(columnKey, event) {
                    const isVisible = !!event.target.checked;
                    // Dropdown 列の表示 overrides session temp-hide for this column
                    delete projectListTempHiddenKeys[columnKey];
                    clearProjectListPresetSelection();
                    const customDefs = customFieldColumnDefinitions || [];
                    const visibility = loadColumnVisibilityFromLocalStorage(customDefs);
                    if (Object.prototype.hasOwnProperty.call(visibility, columnKey)) {
                        visibility[columnKey] = isVisible;
                    }
                    saveColumnVisibilityToLocalStorage(visibility, customDefs);

                    if (projectTable && $.fn.DataTable.isDataTable('#projectTable')) {
                        const appliedVisibility = applyColumnVisibility(projectTable, visibility, customDefs);
                        saveColumnVisibilityToLocalStorage(appliedVisibility, customDefs);
                        reapplyProjectListColumnWidthsAfterLayout(
                            projectTable,
                            this.selectedDepartment && this.selectedDepartment.id
                        );
                    } else {
                        this.availableColumns = buildAvailableColumnsList(
                            customDefs,
                            this.selectedDepartment && this.selectedDepartment.id,
                            visibility
                        );
                        scheduleColumnVisibilityMenuI18n();
                    }
                },
            
                async confirmProject(project) {
                    try {
                        // Hiển thị confirm dialog
                        if (!confirm(`プロジェクト「${project.name}」を承認しますか？\n\nこの操作により、プロジェクトは課題案件から削除され、メインプロジェクトリストに表示されます。`)) {
                            return;
                        }
                    
                        const formData = new FormData();
                        formData.append('model', 'project');
                        formData.append('method', 'confirm');
                        formData.append('id', project.id);
                    
                        const response = await axios.post('/api/index.php?model=project&method=confirm', formData);
                    
                        if (response.data.status === 'success') {
                            showMessage('プロジェクトを承認しました。課題案件から削除されました。');
                            // Refresh both lists
                            await this.loadKadaiProjects();
                            if (projectTable) {
                                reloadProjectTable(true);
                            }
                        } else {
                            showProjectListError(response.data.message || 'プロジェクトの承認に失敗しました。', response.data);
                        }
                    } catch (error) {
                        console.error('Error confirming project:', error);
                        showProjectListError('プロジェクトの承認に失敗しました。', error);
                    }
                },
            

            },
            watch: {
                filterMyProjects(newVal) {
                    // Save to localStorage when filter changes
                    saveFiltersToLocalStorage();
                },
                noteDisplayOneLine(newVal) {
                    setNoteDisplayOneLine(!!newVal);
                },
                noteDisplayFullHeight(newVal) {
                    setNoteDisplayFullHeight(!!newVal);
                }
            }
        }).mount('#app');

        window.app = app;
        try {
            if (app && typeof app.noteDisplayOneLine !== 'undefined') {
                app.noteDisplayOneLine = isNoteDisplayOneLine();
            }
            applyNoteDisplayOneLineClass(isNoteDisplayOneLine());
            if (app && typeof app.noteDisplayFullHeight !== 'undefined') {
                app.noteDisplayFullHeight = isNoteDisplayFullHeight();
            }
            applyNoteDisplayFullHeightClass(isNoteDisplayFullHeight());
        } catch (eNoteDisp) { /* ignore */ }
        // Must run AFTER Vue mount: createApp().mount() replaces #app children, so
        // pre-mount getElementById refs / listeners would point at detached nodes
        // (float filter offcanvas opened empty).
        initProjectFilterBoxCollapseState();
        initProjectListFloatActions();
        // Admin "部署のデフォルトとして保存" lives in index.php — bind even before DataTable tools inject
        bindProjectListColumnResetActions();
    }

    (window.__bdMixinReady || Promise.resolve()).then(function() {
        bootProjectListVueApp();
    }).catch(function(err) {
        console.error('Failed to load business-document-modal-mixin:', err);
        bootProjectListVueApp();
    });

    /**
     * Fixed action buttons: show when scroll reaches #projectTableCard;
     * offcanvas shows #projectFilterBox .card content.
     * Call only after Vue has mounted #app.
     */
    function initProjectListFloatActions() {
        if (window.__projectListFloatActionsBound) return;
        var floatActions = document.getElementById('projectFloatActions');
        var floatBtn = document.getElementById('projectFilterFloatBtn');
        var projectTableCard = document.getElementById('projectTableCard');
        var projectFilterBox = document.getElementById('projectFilterBox');
        var offcanvasBody = document.getElementById('projectFilterOffcanvasBody');
        var offcanvasEl = document.getElementById('offcanvasProjectFilter');
        if (!floatActions || !floatBtn || !projectTableCard || !projectFilterBox || !offcanvasBody || !offcanvasEl) return;
        window.__projectListFloatActionsBound = true;

        var filterCard = null; // ref to moved .card

        function updateFloatButtonVisibility() {
            if (offcanvasEl.classList.contains('show')) {
                floatActions.classList.add('d-none');
                return;
            }
            var rect = projectTableCard.getBoundingClientRect();
            if (rect.top <= 120) {
                floatActions.classList.remove('d-none');
            } else {
                floatActions.classList.add('d-none');
            }
        }

        window.addEventListener('scroll', function() { updateFloatButtonVisibility(); }, { passive: true });
        window.addEventListener('resize', updateFloatButtonVisibility);
        updateFloatButtonVisibility();

        offcanvasEl.addEventListener('show.bs.offcanvas', function() {
            floatActions.classList.add('d-none');
            if (filterCard && offcanvasBody.contains(filterCard)) return;
            var card = projectFilterBox.querySelector(':scope > .card');
            if (!card) {
                card = offcanvasBody.querySelector(':scope > .card');
                if (card) filterCard = card;
                return;
            }
            filterCard = card;
            var cardHeight = filterCard.offsetHeight;
            projectFilterBox.removeChild(filterCard);
            offcanvasBody.appendChild(filterCard);
            var placeholder = document.createElement('div');
            placeholder.className = 'project-filter-box-placeholder';
            placeholder.setAttribute('aria-hidden', 'true');
            placeholder.style.height = cardHeight + 'px';
            placeholder.style.minHeight = cardHeight + 'px';
            projectFilterBox.appendChild(placeholder);
        });

        offcanvasEl.addEventListener('hidden.bs.offcanvas', function() {
            var placeholder = projectFilterBox.querySelector('.project-filter-box-placeholder');
            if (placeholder) {
                projectFilterBox.removeChild(placeholder);
            }
            if (filterCard && offcanvasBody.contains(filterCard)) {
                offcanvasBody.removeChild(filterCard);
                projectFilterBox.insertBefore(filterCard, projectFilterBox.firstChild);
            }
            filterCard = null;
            updateFloatButtonVisibility();
        });
    }

    // Global function for toggling favorite from DataTable render
    window.toggleProjectFavorite = async function(projectId, element) {
        try {
            const formData = new FormData();
            formData.append('project_id', projectId);
            
            const response = await axios.post('/api/index.php?model=project&method=toggleFavorite', formData);
            
            if (response.data && response.data.status === 'success') {
                // Update icon appearance
                const isFavorite = response.data.is_favorite;
                $(element).toggleClass('text-warning', isFavorite).toggleClass('text-muted', !isFavorite);
                $(element).attr('title', isFavorite ? 'お気に入りから削除' : 'お気に入りに追加');
                
                // Update row data if table exists
                if (projectTable) {
                    const row = $(element).closest('tr');
                    const rowData = projectTable.row(row).data();
                    if (rowData) {
                        rowData.is_favorite = isFavorite ? 1 : 0;
                    }
                }
            } else {
                showProjectListError(response.data?.message || '操作に失敗しました。', response.data);
            }
        } catch (error) {
            console.error('Error toggling favorite:', error);
            showProjectListError('操作に失敗しました。', error);
        }
    };
