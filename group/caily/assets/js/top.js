/** Translate a Japanese text of this page; anything without a translation is returned as is. */
function translateTop(text) {
    if (typeof text !== 'string' || typeof i18next === 'undefined' || !i18next.isInitialized) return text;
    var options = { keySeparator: false, nsSeparator: false };
    return i18next.exists(text, options) ? i18next.t(text, options) : text;
}

/** Resolves when the locale file is loaded (or after 3s: Japanese then). Changing language reloads the page. */
function whenTopTranslated() {
    return new Promise(function (resolve) {
        if (typeof i18next === 'undefined' || i18next.isInitialized) return resolve();
        i18next.on('initialized', resolve);
        setTimeout(resolve, 3000);
    });
}

/** "阿部 明佳　全休": translate the holiday name, or only the last word when it is a known one. */
function translateScheduleTitle(event) {
    var title = String(event.title || '');
    if (event.extendedProps.type === 'holiday') return translateTop(title);
    return title.replace(/(^|[\s　])(全休|午前休|午後休|出勤|休日勤務|外出|出張|健康診断)$/, function (match, space, word) {
        return space + translateTop(word);
    });
}

function applyTodayI18n() {
    var lang = (typeof i18next !== 'undefined' && i18next.language) ? i18next.language : 'ja';
    document.querySelectorAll('[data-i18n-today]').forEach(function(el) {
        var date = el.getAttribute('data-date') || '';
        var tpl = lang === 'vi' ? el.getAttribute('data-vi') : el.getAttribute('data-ja');
        if (tpl) el.textContent = tpl.replace('{date}', date);
    });
}

/** Welcome name: use user_ruby for en/ja when available. */
function applyWelcomeNameI18n() {
    var lang = '';
    if (typeof getAppLanguage === 'function') {
        lang = String(getAppLanguage() || '');
    } else if (typeof i18next !== 'undefined' && i18next.language) {
        lang = String(i18next.language);
    } else {
        try {
            if (typeof templateName !== 'undefined') {
                lang = localStorage.getItem('templateCustomizer-' + templateName + '--Lang') || 'en';
            }
        } catch (e) { /* ignore */ }
        if (!lang) lang = 'en';
    }
    lang = lang.toLowerCase();
    var useRuby = lang === 'en' || lang === 'ja' || lang.indexOf('en-') === 0 || lang.indexOf('ja-') === 0;
    // Group 7: always show firstname (data-welcome-name), never ruby
    var isCailyUser = (typeof USER_GROUP !== 'undefined') && String(USER_GROUP) === '7';
    document.querySelectorAll('[data-welcome-name]').forEach(function(el) {
        var name = el.getAttribute('data-welcome-name') || '';
        var ruby = (el.getAttribute('data-welcome-ruby') || '').trim();
        if (!isCailyUser && !ruby && typeof window.CAILY_AVATAR_RUBY !== 'undefined' && window.CAILY_AVATAR_RUBY && typeof USER_ID !== 'undefined') {
            ruby = (window.CAILY_AVATAR_RUBY.byUserId && window.CAILY_AVATAR_RUBY.byUserId[USER_ID]) || '';
            if (!ruby && typeof USER_NAME !== 'undefined') {
                ruby = (window.CAILY_AVATAR_RUBY.byRealname && window.CAILY_AVATAR_RUBY.byRealname[USER_NAME]) || '';
            }
        }
        if (!isCailyUser && !ruby && typeof USER_RUBY !== 'undefined' && USER_RUBY) {
            ruby = String(USER_RUBY).trim();
        }
        el.textContent = (!isCailyUser && useRuby && ruby) ? ruby : name;
    });
}

function applyTimecardI18n() {
    var lang = (typeof i18next !== 'undefined' && i18next.language) ? i18next.language : 'ja';
    document.querySelectorAll('[data-i18n-timecard-time]').forEach(function(el) {
        var time = el.getAttribute('data-time') || '';
        var tpl = lang === 'vi' ? el.getAttribute('data-vi') : el.getAttribute('data-ja');
        if (tpl) el.textContent = tpl.replace('{time}', time);
    });
    document.querySelectorAll('[data-i18n-timecard-stamp]').forEach(function(el) {
        var time = el.getAttribute('data-time') || '';
        var tpl = lang === 'vi' ? el.getAttribute('data-vi') : el.getAttribute('data-ja');
        if (tpl) el.textContent = tpl.replace('{time}', time);
    });
}

function escapeTimecardHtml(value) {
    return $('<div>').text(String(value == null ? '' : value)).html();
}

function hasTimecardPunchTime(value) {
    var v = String(value == null ? '' : value).trim();
    return v !== '' && v !== '00:00' && v !== '00:00:00';
}

function renderTimecardResult(details) {
    var tip = details || {};
    var open = String(tip.open || tip.timecard_open || '').trim();
    var close = String(tip.close || tip.timecard_close || '').trim();
    var time = String(tip.timecard_time || tip.time || '').trim();
    var timeover = String(tip.timecard_timeover || tip.timeover || '').trim();
    var hasOpen = hasTimecardPunchTime(open);
    var hasClose = hasTimecardPunchTime(close);
    if (!hasOpen && !hasClose) {
        $('#timecard-result').empty();
        return;
    }

    var lang = (typeof i18next !== 'undefined' && i18next.language) ? i18next.language : 'ja';
    var openTpl = lang === 'vi' ? 'Check-in: {time}' : '出社: {time}';
    var closeTpl = lang === 'vi' ? 'Check-out: {time}' : '退社: {time}';
    var workTpl = lang === 'vi' ? 'Giờ làm việc: {time}' : '勤務時間は{time}です。';
    var overtimeTpl = lang === 'vi' ? 'Ngoài giờ: {time}' : '時間外は{time}です。';
    var thanksText = lang === 'vi' ? 'Cảm ơn bạn đã làm việc hôm nay!' : 'お疲れ様でした！';

    var stampParts = [];
    var extraLines = [];
    if (hasOpen) {
        stampParts.push(
            '<span data-i18n-timecard-stamp data-kind="open" data-time="' + escapeTimecardHtml(open) + '"' +
            ' data-ja="出社: {time}" data-vi="Check-in: {time}">' +
            escapeTimecardHtml(openTpl.replace('{time}', open)) + '</span>'
        );
    }
    if (hasClose) {
        stampParts.push(
            '<span data-i18n-timecard-stamp data-kind="close" data-time="' + escapeTimecardHtml(close) + '"' +
            ' data-ja="退社: {time}" data-vi="Check-out: {time}">' +
            escapeTimecardHtml(closeTpl.replace('{time}', close)) + '</span>'
        );
        if (time) {
            extraLines.push('<span data-i18n="お疲れ様でした！">' + escapeTimecardHtml(thanksText) + '</span>');
            extraLines.push(
                '<span data-i18n-timecard-time data-time="' + escapeTimecardHtml(time) + '"' +
                ' data-ja="勤務時間は{time}です。" data-vi="Giờ làm việc: {time}">' +
                escapeTimecardHtml(workTpl.replace('{time}', time)) + '</span>'
            );
        }
        if (timeover && timeover !== '0:00') {
            extraLines.push(
                '<span data-i18n-timecard-time data-time="' + escapeTimecardHtml(timeover) + '"' +
                ' data-ja="時間外は{time}です。" data-vi="Ngoài giờ: {time}">' +
                escapeTimecardHtml(overtimeTpl.replace('{time}', timeover)) + '</span>'
            );
        }
    }

    var html = stampParts.join('<span class="mx-3" aria-hidden="true"></span>');
    if (extraLines.length) {
        html += '<br>' + extraLines.join('<br>');
    }
    var cls = hasClose ? 'text-success' : 'text-info';
    $('#timecard-result').html('<p class="' + cls + ' mb-0">' + html + '</p>');
}

/** Cross-platform punch sync via Firebase RTDB (guis_plus/timecard/{userId}). */
var timecardSyncLastNonce = '';
var timecardSyncListening = false;
var timecardSyncPrimed = false;

function getTimecardLocalDateKey() {
    var d = new Date();
    var m = String(d.getMonth() + 1).padStart(2, '0');
    var day = String(d.getDate()).padStart(2, '0');
    return d.getFullYear() + '-' + m + '-' + day;
}

function getTimecardFirebaseDb() {
    if (window.notificationManager && window.notificationManager.database) {
        return window.notificationManager.database;
    }
    if (window.firebase && window.firebase.apps && window.firebase.apps.length) {
        return window.firebase.database();
    }
    return null;
}

function buildTimecardSyncNonce() {
    return String(Date.now()) + '_' + Math.random().toString(36).slice(2, 8);
}

async function publishWebTimecardSync(action, details) {
    var userid = (typeof USER_ID !== 'undefined') ? String(USER_ID || '').trim() : '';
    if (!userid) return;
    var db = getTimecardFirebaseDb();
    if (!db) {
        console.warn('[TimecardSync] Firebase unavailable — app will sync on next poll after punch from web');
        return;
    }
    var tip = details || {};
    var nonce = buildTimecardSyncNonce();
    timecardSyncLastNonce = nonce;
    try {
        await db.ref('guis_plus/timecard/' + userid).set({
            action: String(action || ''),
            at: new Date().toISOString(),
            by: userid,
            source: 'web',
            nonce: nonce,
            date: getTimecardLocalDateKey(),
            open: String(tip.open || tip.timecard_open || ''),
            close: String(tip.close || tip.timecard_close || ''),
            timecard_id: Number(tip.timecard_id || tip.id || 0) || 0,
            timecard_time: String(tip.timecard_time || ''),
            timecard_timeover: String(tip.timecard_timeover || '')
        });
    } catch (error) {
        console.warn('[TimecardSync] publish failed:', error);
    }
}

function applyRemoteTimecardUi(payload) {
    var checkin = document.getElementById('checkin');
    var checkout = document.getElementById('checkout');
    if (!checkin && !checkout) return;

    var action = String((payload && payload.action) || '');
    var open = String((payload && payload.open) || '');
    var close = String((payload && payload.close) || '');
    var timecardId = payload && (payload.timecard_id || payload.id) ? String(payload.timecard_id || payload.id) : '';
    var time = String((payload && payload.timecard_time) || '');
    var timeover = String((payload && payload.timecard_timeover) || '');
    var hasOpen = open !== '' && open !== '00:00' && open !== '00:00:00';
    var hasClose = close !== '' && close !== '00:00' && close !== '00:00:00';

    if (action === 'checkin' || (hasOpen && !hasClose)) {
        if (checkin) {
            checkin.disabled = true;
            $(checkin).attr('disabled', true);
        }
        if (checkout) {
            checkout.disabled = false;
            $(checkout).attr('disabled', false);
            if (timecardId) $(checkout).attr('data-id', timecardId);
            if (open) $(checkout).attr('data-open', open);
        }
        if (!hasClose) {
            renderTimecardResult({ open: open, close: '', timecard_time: '', timecard_timeover: '' });
        }
        return;
    }

    if (action === 'checkout' || hasClose) {
        if (checkin) {
            checkin.disabled = true;
            $(checkin).attr('disabled', true);
        }
        if (checkout) {
            checkout.disabled = true;
            $(checkout).attr('disabled', true);
            if (timecardId) $(checkout).attr('data-id', timecardId);
            if (open) $(checkout).attr('data-open', open);
        }
        renderTimecardResult({
            open: open,
            close: close,
            timecard_time: time,
            timecard_timeover: timeover
        });
    }
}

function handleRemoteTimecardSync(payload) {
    if (!payload || typeof payload !== 'object') return;
    var nonce = payload.nonce != null ? String(payload.nonce) : '';
    if (!nonce || nonce === timecardSyncLastNonce) return;

    var payloadDate = payload.date != null ? String(payload.date) : '';
    if (payloadDate && payloadDate !== getTimecardLocalDateKey()) {
        timecardSyncLastNonce = nonce;
        return;
    }

    timecardSyncLastNonce = nonce;
    console.log('[TimecardSync] Remote punch from', payload.source, payload.action);
    applyRemoteTimecardUi(payload);
}

function startWebTimecardSyncListener() {
    if (timecardSyncListening) return;
    var userid = (typeof USER_ID !== 'undefined') ? String(USER_ID || '').trim() : '';
    if (!userid) return;
    var db = getTimecardFirebaseDb();
    if (!db) return;
    timecardSyncListening = true;
    db.ref('guis_plus/timecard/' + userid).on('value', function(snapshot) {
        var val = snapshot && typeof snapshot.val === 'function' ? snapshot.val() : null;
        // First snapshot only primes — do not apply (page already has PHP state).
        // Important: null first snapshot must still mark primed, otherwise the
        // first real punch is incorrectly treated as "prime" and skipped.
        if (!timecardSyncPrimed) {
            if (val && typeof val === 'object' && val.nonce != null) {
                timecardSyncLastNonce = String(val.nonce);
            }
            timecardSyncPrimed = true;
            return;
        }
        handleRemoteTimecardSync(val);
    });
}

function onTopPageReady(fn) {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', fn);
    } else {
        fn();
    }
}

onTopPageReady(function() {
    if (typeof i18next !== 'undefined') {
        if (i18next.isInitialized) {
            applyTimecardI18n();
            applyTodayI18n();
            applyWelcomeNameI18n();
        } else {
            i18next.on('initialized', function() { applyTimecardI18n(); applyTodayI18n(); applyWelcomeNameI18n(); });
        }
        i18next.on('languageChanged', function() { applyTimecardI18n(); applyTodayI18n(); applyWelcomeNameI18n(); });
    } else {
        applyTimecardI18n();
        applyTodayI18n();
        applyWelcomeNameI18n();
    }

    const checkin = document.getElementById('checkin');
    const checkout = document.getElementById('checkout');

    if(checkin) {
        checkin.addEventListener('click', function() {
            doCheckin(checkin, checkout);
        });
    }

    if(checkout) {
        checkout.addEventListener('click', function() {
            doCheckout(checkout);
        });
    }

    // Wait for NotificationManager Firebase, then listen for remote punches
    function tryStartTimecardSync() {
        if (timecardSyncListening) return;
        if (window.notificationManager && window.notificationManager.database) {
            startWebTimecardSyncListener();
            return;
        }
        if (window.firebase && window.firebase.apps && window.firebase.apps.length) {
            startWebTimecardSyncListener();
        }
    }

    if (window.notificationManager && window.notificationManager.database) {
        tryStartTimecardSync();
    } else {
        document.addEventListener('notificationManagerReady', function onReady() {
            document.removeEventListener('notificationManagerReady', onReady);
            tryStartTimecardSync();
        });
        var tries = 0;
        var syncWait = setInterval(function() {
            tries += 1;
            tryStartTimecardSync();
            if (timecardSyncListening || tries >= 20) {
                clearInterval(syncWait);
            }
        }, 500);
    }
});

function showLoading(button) {
    $(button).prepend('<span class="spinner-grow me-1" role="status" aria-hidden="true"></span>');
    $(button).attr('disabled', true);
}

function hideLoading(button) {
    $(button).find('.spinner-grow').remove();
}

function doCheckin(button, checkout) {
    showLoading(button);
    axios({
        method: 'post',
        url: '/api/index.php?model=timecard&method=checkin',
        data: {
            owner: USER_ID
        },
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded'
        }
    })
        .then(function (response) {
            if (response.status === 200 && response.data && response.data.status === 'success') {
                handleSuccess(translateTop(response.data.message_code));

                $(button).attr('disabled', true);
                if(response.data.timecard_id) {
                    $(checkout).attr('data-id', response.data.timecard_id);
                    $(checkout).attr('data-open', response.data.timecard_open);
                    $(checkout).attr('disabled', false);
                }
                renderTimecardResult({
                    open: response.data.timecard_open || '',
                    close: '',
                    timecard_time: '',
                    timecard_timeover: ''
                });
                // Server writes guis_plus/timecard/{userid}; keep client publish as backup
                publishWebTimecardSync('checkin', response.data);
            } else {
                handleErrors(translateTop(response.data.message_code));
                $(button).prop('disabled', false);
            }
            hideLoading(button);
        }).catch(function (error) {
            handleErrors(error);
            console.log(error, error.response);
            hideLoading(button);
            $(button).prop('disabled', false);
        });
}

function doCheckout(button) {
    const id = button.getAttribute('data-id');
    const open = button.getAttribute('data-open');
    showLoading(button);
    axios({
        method: 'post',
        url: '/api/index.php?model=timecard&method=checkout',
        data: {
            id: id,
            open: open,
            owner: USER_ID
        },
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded'
        }
    })
        .then(function (response) {
            if (response.status === 200 && response.data && response.data.status === 'success') {
                handleSuccess(translateTop(response.data.message_code));
                $(button).attr('disabled', true);
                $('#checkin').attr('disabled', true);

                renderTimecardResult({
                    open: open || response.data.timecard_open || '',
                    close: response.data.timecard_close || '',
                    timecard_time: response.data.timecard_time || '',
                    timecard_timeover: response.data.timecard_timeover || ''
                });
                publishWebTimecardSync('checkout', Object.assign({}, response.data, {
                    open: open,
                    id: id
                }));
            } else {
                handleErrors(translateTop(response.data.message_code));
                $(button).prop('disabled', false);
            }
            hideLoading(button);
        }).catch(function (error) {
            handleErrors(error);
            console.log(error, error.response);
            hideLoading(button);
            $(button).prop('disabled', false);
        });
}

// 今後の予定・CAILY休暇・勤怠統計
document.addEventListener('DOMContentLoaded', async function () {
    await whenTopTranslated();
    const calendarLocale = typeof i18next !== 'undefined' && i18next.language === 'vi' ? 'vi' : 'ja';
    document.documentElement.style.setProperty('--dash-today', JSON.stringify(translateTop('今日')));
    const direction = isRtl ? 'rtl' : 'ltr';
    const calendarEl = document.getElementById('calendar');
    // Calendar settings
    const calendarColors = {
        '仕事': 'primary',
        '勤怠': 'warning',
        '休日': 'danger',
        '個人': 'info',
        'その他': 'success'
    };

    // Both lists show 7 days at a time, starting today; the past is not reachable.
    const listFromToday = {
        initialView: 'listFromToday',
        views: { listFromToday: { type: 'list', duration: { days: 7 } } },
        listDayFormat: { weekday: 'long' },
        listDaySideFormat: { year: 'numeric', month: 'long', day: 'numeric' },
        validRange: function (now) {
            return { start: moment(now).startOf('day').toDate() };
        }
    };

    /** Theme scrollbar for the event list of a calendar. */
    function updateListScrollbar(el) {
        const scroller = el.querySelector('.fc-list .fc-scroller, .fc-list-view .fc-scroller, .fc-scroller');
        if (!scroller || typeof PerfectScrollbar === 'undefined') return;
        if (el.listScrollbar && el.listScrollbar.element === scroller) {
            el.listScrollbar.update();
            return;
        }
        if (el.listScrollbar) el.listScrollbar.destroy();
        el.listScrollbar = new PerfectScrollbar(scroller, { suppressScrollX: true });
    }

    let currentStart = null;

    function filterVisibleScheduleEvents(events) {
        const userId = typeof USER_ID !== 'undefined' ? String(USER_ID) : '';
        return (events || []).filter(function (event) {
            const props = event.extendedProps || {};
            if (String(props.public_level) === '1') {
                return String(props.owner || '') === userId;
            }
            return true;
        });
    }

    async function getEventList(start, end){
    eventList = [];
        const response = await axios.get(`/api/index.php?model=schedule&method=get_event&start=${start}&end=${end}&isTop=1`);
        // check if the response is successful
        if (response.status !== 200 || !response.data) {
            handleErrors(response.data);
        }
        return filterVisibleScheduleEvents(response.data);
    }

    async function fetchEvents(info, successCallback) {
      if (currentStart === null || moment(info.start).format('YYYY-MM-DD') !== currentStart) {
        currentStart = moment(info.start).format('YYYY-MM-DD');
        currentEvents = await getEventList(currentStart, moment(info.end).format('YYYY-MM-DD'));
      }
      successCallback(currentEvents);
    }

    let calendar = new Calendar(calendarEl, {
        locale: calendarLocale,
        ...listFromToday,
        eventsSet: function () { setTimeout(function () { updateListScrollbar(calendarEl); }, 0); },
        events: fetchEvents,
        plugins: [listPlugin],
        editable: false,
        dragScroll: true,
        dayMaxEvents: 4,
        defaultAllDay: true,
        headerToolbar: {
          start: 'title',
          end: 'prev,next, schedulePage'
        },
        titleFormat: function () {
            return translateTop('今後の予定');
        },
        customButtons: {
          schedulePage: {
            text: translateTop('もっと見る'),
            click: function() {
              window.location.href = '/schedule';
            }
          }
        },
        allDayText: translateTop('終日'),
        noEventsText: translateTop('予定がありません'),
        buttonText: {
          today: '今日',
          month: '月',
          week: '週',
          day: '日',
        },
        direction: direction,
        initialDate: new Date(),
        //set height
        height: '400px',
        // navLinks: true, // can click day/week names to navigate views
        eventClassNames: function ({ event: calendarEvent }) {
          const colorName = calendarColors[calendarEvent._def.extendedProps.calendar];
          // Background Color
          return ['bg-label-' + colorName];
        },
        
        eventDidMount: function(info) {
            if (info.event.allDay) {
                const eventTitle = String(info.event.title || '');
                let allDayLabel = '';
                if (eventTitle.includes('午前休')) {
                    allDayLabel = '午前休';
                } else if (eventTitle.includes('午後休')) {
                    allDayLabel = '午後休';
                }
                if (allDayLabel) {
                    const timeEl = info.el.querySelector('.fc-list-event-time');
                    if (timeEl) {
                        timeEl.textContent = translateTop(allDayLabel);
                    }
                }
            }
            // Add Bootstrap tooltip for event comment
            const eventEl = info.el;
            const comment = info.event.extendedProps.comment || '';
            if(comment) {
                // Replace newline characters with <br> for HTML line breaks
                const formattedComment = comment.replace(/\n/g, '<br>');
                eventEl.setAttribute('data-bs-toggle', 'tooltip');
                eventEl.setAttribute('data-bs-placement', 'top');
                eventEl.setAttribute('data-bs-custom-class', 'tooltip-dark');
                eventEl.setAttribute('title', formattedComment);
                // Initialize new tooltip
                const tooltipInstance = new bootstrap.Tooltip(eventEl, { html: true });

                // Hide other tooltips when this one is shown
                eventEl.addEventListener('show.bs.tooltip', function () {
                    // Remove all .tooltip elements except this tooltip
                    document.querySelectorAll('.tooltip').forEach(function(tooltipEl) {
                        // Find the tooltip instance for this event element
                        const thisTooltip = bootstrap.Tooltip.getInstance(eventEl);
                        // The tooltip element for this event
                        const thisTooltipEl = thisTooltip && thisTooltip._element ? thisTooltip._element : eventEl;
                        // If this .tooltip is not the one for this event, remove it
                        if (!eventEl.contains(tooltipEl) && tooltipEl !== thisTooltipEl) {
                            tooltipEl.parentNode && tooltipEl.parentNode.removeChild(tooltipEl);
                        }
                    });
                });
            }
        },
        viewDidMount: function () {
            modifySchedulePageButton();
          },
        eventContent: function(arg) {
            const contentEl = document.createElement('div');

            const titleRow = document.createElement('div');
            titleRow.className = 'd-inline-flex align-items-center flex-wrap gap-1';

            if (String(arg.event.extendedProps.public_level) === '1') {
                const badge = document.createElement('span');
                badge.className = 'badge badge-pill bg-label-warning schedule-private-badge';
                badge.textContent = translateTop('非公開');
                titleRow.appendChild(badge);
            }

            const titleEl = document.createElement('span');
            titleEl.textContent = translateScheduleTitle(arg.event);
            titleRow.appendChild(titleEl);
            contentEl.appendChild(titleRow);

            let comment = arg.event.extendedProps.comment || '';
            if (comment.length > 20) {
                comment = comment.substring(0, 20) + '...';
            }
            if (comment) {
                const commentEl = document.createElement('div');
                commentEl.innerHTML = `<small>${comment}</small>`;
                contentEl.appendChild(commentEl);
            }

            return { domNodes: [contentEl] };
        },
      });
  
  
      
    // Render calendar
    calendar.render();
    modifySchedulePageButton();

    function modifySchedulePageButton() {
        const schedulePageButton = document.querySelector('.fc-schedulePage-button');
        if (!schedulePageButton) {
            return;
        }
        schedulePageButton.classList.remove('fc-button-primary');
        schedulePageButton.classList.remove('fc-button');
        schedulePageButton.classList.add('btn', 'btn-primary', 'btn-sm');
    }

    // 休暇スケジュール（groupware 外部 API: get_dayoff_all_api）
    const dayoffCalendarEl = document.getElementById('dayoff-calendar');
    if (dayoffCalendarEl && typeof DayoffEvents !== 'undefined') {
        async function fetchDayoffEvents(info, successCallback) {
            const events = await DayoffEvents.fetchDayoffEventsForRange(info.start, info.end);
            successCallback(events);
        }

        const dayoffCalendar = new Calendar(dayoffCalendarEl, {
            locale: calendarLocale,
            ...listFromToday,
            eventsSet: function () { setTimeout(function () { updateListScrollbar(dayoffCalendarEl); }, 0); },
            events: fetchDayoffEvents,
            plugins: [listPlugin],
            editable: false,
            dragScroll: true,
            dayMaxEvents: 4,
            headerToolbar: {
                start: 'title',
                end: 'prev,next'
            },
            titleFormat: function () {
                return translateTop('CAILY休暇');
            },
            allDayText: translateTop('全休'),
            noEventsText: translateTop('休暇予定がありません'),
            buttonText: {
                today: '今日',
                month: '月',
                week: '週',
                day: '日'
            },
            direction: direction,
            initialDate: new Date(),
            height: '400px',
            eventClassNames: function ({ event: calendarEvent }) {
                const calendarType = calendarEvent.extendedProps.calendar || '勤怠';
                const colorName = calendarColors[calendarType] || calendarColors['勤怠'];
                return ['bg-label-' + colorName];
            },
            eventDidMount: function (info) {
                const timeEl = info.el.querySelector('.fc-list-event-time');
                if (!timeEl) {
                    return;
                }
                if (info.event.allDay) {
                    timeEl.textContent = translateTop('全休');
                } else {
                    const timeLabel = info.event.extendedProps.timeLabel;
                    if (timeLabel) {
                        timeEl.textContent = timeLabel;
                    }
                }
            }
        });

        dayoffCalendar.render();
    }


    // 勤怠統計
    const generateStatisticButton = document.getElementById('generate-statistic');
    if(generateStatisticButton) {
        generateStatisticButton.addEventListener('click', function() {
            generateStatistic();
        });
    }
    function generateStatistic() {
        showLoading(generateStatisticButton);
        axios.get('/api/index.php?model=timecard&method=generateStatistic')
            .then(function (response) {
                hideLoading(generateStatisticButton);
                handleSuccess(translateTop(response.data.message_code));
                $(generateStatisticButton).prop('disabled', false);
                changeStatistic();
            })
            .catch(function (error) {
                handleErrors(error);
                console.log(error, error.response);
                hideLoading(generateStatisticButton);
                $(generateStatisticButton).prop('disabled', false);
            });
    }

    // 勤怠統計
    let barChart = null;
    let memberList = [];
    const memberListSelect = document.getElementById('timecard-statistic-select');
    const statistic = document.getElementById('timecard-statistic');
    
    async function getMember() {
        memberList = [];
        const response = await axios.get(`/api/index.php?model=member&method=get_member`);
        // check if the response is successful
        if (response.status !== 200 || !response.data || !response.data.list) {
          handleErrors(response.data);
          return [];
        }
        memberList = response.data.list;
        memberList = memberList.filter(member => member.group_name != '退職者');
        return memberList;
    }
    
    // Chỉ khởi tạo nếu elements tồn tại
    if (memberListSelect && statistic) {
        async function generateStatisticTimecard() {
            try {
                const memberList = await getMember();
                
                memberListSelect.innerHTML = '';
                const option = document.createElement('option');
                option.value = 'all'; // Select2 hides options with an empty value
                option.textContent = translateTop('すべて');
                memberListSelect.appendChild(option);
                memberList.forEach(member => {
                    const option = document.createElement('option');
                    option.value = member.userid;
                    option.textContent = member.realname;
                    memberListSelect.appendChild(option);
                });
                changeStatistic();
            } catch (error) {
                console.error('Error generating statistic timecard:', error);
            }
        }

        // Select2 triggers a jQuery event only; addEventListener would never hear it
        $(memberListSelect).on('change', function() {
            changeStatistic();
        });

        function changeStatistic() {
            if (!memberListSelect) return;
            const type = 'timecard_all';
            const scope = 'monthly';
            const time = moment().format('YYYY-MM');
            const userid = memberListSelect.value === 'all' ? '' : memberListSelect.value;
            axios.get('/api/index.php?model=timecard&method=getStatistic&type=' + type + '&scope=' + scope + '&time=' + time + '&userid=' + userid)
                .then(function (response) {
                    if(response.data && Array.isArray(response.data.userids)) {
                        // Offer only members who have hours to show
                        const withData = new Set(response.data.userids);
                        Array.from(memberListSelect.options).forEach(function(option) {
                            if (option.value !== 'all' && !withData.has(option.value)) option.remove();
                        });
                    }
                    if(response.data && response.data.list) {
                        const data = response.data.list;
                        generateStatisticChart(data);
                    } else{
                        generateStatisticChart([]);
                    }
                })
                .catch(function (error) {
                    console.error('Error loading statistic:', error);
                    handleErrors(error);
                    if (statistic) {
                        statistic.innerHTML = '<p class="text-danger text-center py-4">' + translateTop('データの読み込みに失敗しました') + '</p>';
                    }
                });
        }

        generateStatisticTimecard();
    }

    function generateStatisticChart(data) {
        // Kiểm tra element tồn tại
        if (!statistic) {
            console.error('timecard-statistic element not found');
            return;
        }
        
        if(data.length == 0) {
            if(barChart) {
                barChart.updateSeries([]);
            }
            // Hiển thị message khi không có data
            statistic.innerHTML = '<p class="text-muted text-center py-4">' + translateTop('データがありません') + '</p>';
            return;
        }
        // create new chart
        var catLabel = {
            'timecard_time': '勤務時間',
            'timecard_timeover': '時間外',
            'timecard_timeholiday': '休日出勤',
            'timecard_total': '合計'
        };
        const updated = document.getElementById('timecard-statistic-updated');

        // First, sort the list by time in ascending order
        const sortedList = data.sort((a, b) => new Date(a.time) - new Date(b.time));
        if (updated && sortedList.length > 0 && sortedList[0].updated) {
            updated.innerHTML = translateTop('更新時間') + ': ' + moment(sortedList[0].updated).format('YYYY-MM-DD HH:mm');
        }

        // // Get unique keys from value objects (timecard_time, timecard_timeover)
        const valueKeys = [...new Set(sortedList.map(item => 
        {
            let value = {};
            try {
                const decodedValue = item.value.replace(/&quot;/g, '"');
                value = JSON.parse(decodedValue);
            } catch (e) {
                console.error('Failed to parse JSON:', item.value);
                return {};
            }
            return Object.keys(value);
        }
        ))].flat();
        // remove duplicate keys
        const uniqueValueKeys = [...new Set(valueKeys)];

        const categories = sortedList.map(item => item.name);

        const series = uniqueValueKeys.map(key => {
            const label = translateTop(catLabel[key] || key);
            return {
                name: label,
                data: sortedList.map(item => {
                    try {
                        const decodedValue = item.value.replace(/&quot;/g, '"');
                        const valueObj = JSON.parse(decodedValue);
                        const value = valueObj[key];
                        if (!value) return 0;
                        // Convert time format (HH:mm) to decimal hours for chart
                        if (typeof value === 'string' && value.includes(':')) {
                            const [hours, minutes] = value.split(':').map(Number);
                            return parseFloat((hours + minutes / 60).toFixed(1));
                        } else if (typeof value === 'number') {
                            return parseFloat(value.toFixed(1));
                        }
                        return 0;
                    } catch (e) {
                        console.error('Error parsing value for chart:', e, item);
                        return 0;
                    }
                })
            };
        }).filter(s => s.name); // Loại bỏ series không có label
     
        // Define explicit colors instead of using config references
        const chartColors = ['#4e73df', '#f6c23e', '#e74a3b', '#36b9cc', '#1cc88a'];
        const borderColor = 'rgba(224,224,224,0.2)';
        const labelColor = '#ccc';

        const barChartEl = statistic,
            barChartConfig = {
                chart: {
                    height: 400,
                    type: 'bar',
                    stacked: false,
                    parentHeightOffset: 0,
                    toolbar: {
                        show: true,
                        tools: {
                            download: true,
                            selection: true,
                            zoom: true,
                            zoomin: true,
                            zoomout: true,
                            pan: true,
                            reset: true
                        },
                        export: {
                            svg: {
                                filename: 'timecard-chart-svg',
                            },
                            png: {
                                filename: 'timecard-chart-png',
                            },
                            csv: {
                                filename: 'timecard-chart-data',
                                columnDelimiter: ',',
                                headerCategory: 'Month',
                                headerValue: 'Value'
                            }
                        }
                    }
                },
                plotOptions: {
                    bar: {
                        columnWidth: '40%',
                    }
                },
                dataLabels: {
                    enabled: false
                },
                legend: {
                    show: true,
                    position: 'top',
                    horizontalAlign: 'start',
                    labels: {
                        colors: labelColor,
                        useSeriesColors: false
                    },
                },
                colors: chartColors, // Use explicit array
                stroke: {
                    show: true,
                    colors: ['transparent']
                },
                grid: {
                    borderColor: borderColor,
                    xaxis: {
                        lines: {
                            show: true
                        }
                    }
                },
                series: series,
                tooltip: {
                    enabled: true,
                    shared: true,
                    intersect: false,
                    custom: function({series, seriesIndex, dataPointIndex, w}) {
                        // Calculate total of all series at this data point
                        let total = 0;
                        series.forEach(s => {
                            // Make sure we're adding a number
                            const value = parseFloat(s[dataPointIndex] || 0);
                            if (!isNaN(value)) {
                                total += value;
                            }
                        });
                        
                        // Build tooltip content
                        let content = '<div class="apexcharts-tooltip-title" style="font-weight:bold;margin-bottom:5px;">' + 
                                    w.globals.labels[dataPointIndex] + '</div>';
                        
                        // Add each series
                        var count = 0;
                        series.forEach((s, i) => {
                            const value = parseFloat(s[dataPointIndex] || 0);
                            if (!isNaN(value)) {
                                content += '<div class="apexcharts-tooltip-series-group" style="display:flex;align-items:center;margin:4px 0;">' +
                                        '<span class="apexcharts-tooltip-marker" style="display:inline-block;width:10px;height:10px;margin-right:5px;border-radius:50%;background-color:' + 
                                        w.globals.colors[i] + '"></span>' +
                                        '<span class="apexcharts-tooltip-text">' + 
                                        w.globals.seriesNames[i] + ': ' + value.toFixed(1) + 'h</span></div>';
                                count++;
                            }
                        });
                        
                        // For the total row, use a fixed color like #777 instead of dynamic color
                        content += '<div class="apexcharts-tooltip-series-group" style="display:flex;align-items:center;margin-top:8px;padding-top:8px;border-top:1px solid #e0e0e0;">' +
                                '<span class="apexcharts-tooltip-marker" style="display:inline-block;width:10px;height:10px;margin-right:5px;border-radius:50%;background-color:#777"></span>' +
                                '<span class="apexcharts-tooltip-text" style="font-weight:bold;">' + 
                                translateTop('合計') + ': ' + total.toFixed(1) + 'h</span></div>';
                        
                        return content;
                    }
                },
                
                xaxis: {
                    categories: categories,
                    axisBorder: {
                        show: false
                    },
                    axisTicks: {
                        show: false
                    },
                    labels: {
                        style: {
                            colors: labelColor,
                            fontSize: '13px'
                        }
                    }
                },
                yaxis: {
                    min: 0,
                    tickAmount: 10,
                    labels: {
                        style: {
                            colors: labelColor,
                            fontSize: '13px'
                        }
                    }
                },
                fill: {
                    opacity: 1
                }
            };
        
        // Kiểm tra element và series có data không
        if (!barChartEl) {
            console.error('Chart element not found');
            return;
        }
        
        if (!series || series.length === 0) {
            console.warn('No series data to display');
            statistic.innerHTML = '<p class="text-muted text-center py-4">' + translateTop('データがありません') + '</p>';
            return;
        }
        
        try {
            if (barChart === null) {
                barChart = new ApexCharts(barChartEl, barChartConfig);
                barChart.render();
            } else {
                barChart.updateOptions(barChartConfig);
            }
        } catch (error) {
            console.error('Error rendering chart:', error);
            statistic.innerHTML = '<p class="text-danger text-center py-4">' + translateTop('グラフの表示に失敗しました') + '</p>';
        }
    }

    // Project Statistics
    async function loadProjectStats() {
        const departmentId = document.getElementById('project-stats-department').value;
        
        try {
            
            // Load data using main department filter
            const response = await fetch(`/api/index.php?model=project&method=getDashboardStats&department_id=${departmentId}`);
            
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            
            const data = await response.json();
            
            
            // Check for backend error
            if (data.error) {
                console.error('Backend error:', data.error);
                return;
            }
            
            // Render all components with the same data
            if (data && typeof data === 'object') {
                renderProjectStats(data);
            } else {
                console.error('Failed to load project stats: Invalid data format', data);
            }
            
        } catch (error) {
            console.error('Error loading project stats:', error);
        }
    }

    function renderProjectStats(stats) {
        console.log('Rendering project stats:', stats); // Debug log
        
        // Overview cards
        if (stats.overview) {
            const totalElement = document.getElementById('total-projects');
            const activeElement = document.getElementById('active-projects');
            const completedElement = document.getElementById('completed-projects');
            const newElement = document.getElementById('new-this-month');
            
            if (totalElement) totalElement.textContent = stats.overview.total || 0;
            if (activeElement) activeElement.textContent = stats.overview.active || 0;
            if (completedElement) completedElement.textContent = stats.overview.completed || 0;
            if (newElement) newElement.textContent = stats.new_this_month || 0;
        }

        // Monthly stats chart
        if (stats.monthly_stats && stats.monthly_stats.length > 0) {
            renderMonthlyStats(stats.monthly_stats);
        }

        // Financial by department chart
        if (stats.financial_by_department && stats.financial_by_department.length > 0) {
            renderFinancialByDepartment(stats.financial_by_department);
        }
    }

    function renderMonthlyStats(monthlyData) {
        const months = monthlyData.map(item => {
            const [year, month] = item.month.split('-');
            return `${year}年${month}月`;
        });

        // Use same colors as timecard chart
        const chartColors = ['#4e73df', '#f6c23e', '#e74a3b', '#36b9cc', '#1cc88a'];
        const borderColor = 'rgba(224,224,224,0.2)';
        const labelColor = '#ccc';

        const options = {
            series: [
                {
                    name: '総案件数',
                    data: monthlyData.map(item => parseInt(item.total_projects))
                }
            ],
            chart: {
                type: 'bar',
                height: 350,
                stacked: false,
                toolbar: {
                    show: false
                }
            },
            plotOptions: {
                bar: {
                    horizontal: false,
                    borderRadius: 4,
                    dataLabels: {
                        position: 'top'
                    },
                    columnWidth: '30px',
                    maxWidth: '30px'
                }
            },
            colors: chartColors,
            dataLabels: {
                enabled: true,
                formatter: function (val) {
                    return val;
                },
                offsetY: -20,
                style: {
                    fontSize: '12px',
                    colors: [labelColor]
                }
            },
            grid: {
                borderColor: borderColor,
                xaxis: {
                    lines: {
                        show: true
                    }
                }
            },
            xaxis: {
                categories: months,
                axisBorder: {
                    show: false
                },
                axisTicks: {
                    show: false
                },
                labels: {
                    style: {
                        colors: labelColor,
                        fontSize: '12px'
                    },
                    rotate: -45,
                    rotateAlways: false
                }
            },
            yaxis: {
                labels: {
                    style: {
                        colors: labelColor,
                        fontSize: '12px'
                    }
                }
            },
            tooltip: {
                shared: false,
                y: {
                    formatter: function (val) {
                        return val + ' 件';
                    }
                }
            },
            legend: {
                position: 'top',
                horizontalAlign: 'left',
                fontSize: '12px',
                labels: {
                    colors: labelColor,
                    useSeriesColors: false
                }
            }
        };

        if (window.monthlyChart) {
            window.monthlyChart.destroy();
        }

        const chartElement = document.getElementById('monthly-stats-chart');
        if (chartElement) {
            window.monthlyChart = new ApexCharts(chartElement, options);
            window.monthlyChart.render();
        }
    }

    function renderFinancialByDepartment(financialData) {
        // Group data by department
        const departmentGroups = {};
        financialData.forEach(item => {
            if (!departmentGroups[item.department_name]) {
                departmentGroups[item.department_name] = [];
            }
            departmentGroups[item.department_name].push({
                month: item.month,
                total_amount: parseFloat(item.total_amount) || 0,
                pending_estimates: parseFloat(item.pending_estimates) || 0,
                pending_invoices: parseFloat(item.pending_invoices) || 0,
                project_count: parseInt(item.project_count) || 0
            });
        });

        // Create chart data
        const months = [...new Set(financialData.map(item => item.month))].sort();
        const departments = Object.keys(departmentGroups);

        // Calculate total for all departments
        const totalByMonth = {};
        months.forEach(month => {
            totalByMonth[month] = financialData
                .filter(item => item.month === month)
                .reduce((sum, item) => sum + (parseFloat(item.total_amount) || 0), 0);
        });

        const series = [
            {
                name: 'すべての部署',
                data: months.map(month => totalByMonth[month])
            },
            ...departments.map(dept => ({
                name: dept,
                data: months.map(month => {
                    const deptData = departmentGroups[dept].find(item => item.month === month);
                    return deptData ? deptData.total_amount : 0;
                })
            }))
        ];

        // Use same colors as timecard chart
        const chartColors = ['#4e73df', '#f6c23e', '#e74a3b', '#36b9cc', '#1cc88a', '#7367f0', '#28c76f', '#ff9f43'];
        const borderColor = 'rgba(224,224,224,0.2)';
        const labelColor = '#ccc';

        const options = {
            series: series,
            chart: {
                type: 'line',
                height: 350,
                stacked: false,
                toolbar: {
                    show: false
                }
            },
            stroke: {
                curve: 'smooth',
                width: 3
            },
            colors: chartColors,
            dataLabels: {
                enabled: false
            },
            grid: {
                borderColor: borderColor,
                xaxis: {
                    lines: {
                        show: true
                    }
                }
            },
            xaxis: {
                categories: months.map(month => {
                    const [year, monthNum] = month.split('-');
                    return `${year}年${monthNum}月`;
                }),
                axisBorder: {
                    show: false
                },
                axisTicks: {
                    show: false
                },
                labels: {
                    style: {
                        colors: labelColor,
                        fontSize: '12px'
                    },
                    rotate: -45,
                    rotateAlways: false
                }
            },
            yaxis: {
                labels: {
                    formatter: function (val) {
                        return formatCurrency(val);
                    },
                    style: {
                        colors: labelColor,
                        fontSize: '12px'
                    }
                }
            },
            tooltip: {
                shared: true,
                intersect: false,
                y: {
                    formatter: function (val) {
                        return formatCurrency(val);
                    }
                }
            },
            legend: {
                position: 'top',
                horizontalAlign: 'left',
                fontSize: '12px',
                labels: {
                    colors: labelColor,
                    useSeriesColors: false
                }
            }
        };

        if (window.financialChart) {
            window.financialChart.destroy();
        }

        const chartElement = document.getElementById('financial-chart');
        if (chartElement) {
            try {
                window.financialChart = new ApexCharts(chartElement, options);
                window.financialChart.render();
            } catch (error) {
                console.error('Error rendering financial chart:', error);
            }
        }

    }

    function formatCurrency(amount) {
        if (!amount || amount === 0) return '¥0';
        return '¥' + parseInt(amount).toLocaleString();
    }

    // Load project stats if user has permission
    if (document.getElementById('project-stats-section')) {
        // Load departments for dropdown
        loadDepartmentsForStats().then(() => {
            // Load initial stats after departments are loaded
            loadProjectStats();
        });
    }

    // Load departments for project stats dropdown
    async function loadDepartmentsForStats() {
        try {
            const response = await fetch('/api/index.php?model=department&method=listByUser');
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            const data = await response.json();
            
            // Populate main department dropdown only
            const select = document.getElementById('project-stats-department');
            if (select && data) {
                // Clear existing options except the first one
                select.innerHTML = '<option value="">すべての部署</option>';
                
                // Add department options
                data.forEach(dept => {
                    const option = document.createElement('option');
                    option.value = dept.id;
                    option.textContent = dept.name;
                    select.appendChild(option);
                });
                
                // Remove existing event listeners to avoid duplicates
                const newSelect = select.cloneNode(true);
                select.parentNode.replaceChild(newSelect, select);
                
                // Add event listener for department change
                newSelect.addEventListener('change', function() {
                    loadProjectStats();
                });
            }
            
            return Promise.resolve();
        } catch (error) {
            console.error('Error loading departments for stats:', error);
            return Promise.reject(error);
        }
    }

});