/**
 * 省エネ: 期限日(実納期) of a project and the 期限 of its deadline task go together.
 * Deadline task: 申請代行 when the project has one, otherwise 計算確認.
 * After one of the two dates was saved, ask whether to give the other one the same value.
 * Needs axios, moment-timezone and SweetAlert2 (all loaded by the layout).
 */
(function (window) {
    'use strict';

    var APPLICATION_TASK_TITLE = '申請代行';
    var CHECK_TASK_TITLE = '計算確認';

    function t(label) {
        if (typeof i18next !== 'undefined' && i18next.isInitialized) {
            return i18next.t(label) || label;
        }
        return label;
    }

    function notify(message, isError) {
        if (typeof showMessage === 'function') showMessage(t(message), !!isError);
    }

    function titleOf(task) {
        return String((task && task.title) || '').trim();
    }

    /**
     * 'YYYY-MM-DD HH:mm' (Tokyo wall time, as stored), '' when there is no date.
     * The forms post '2027/1/15 17:00', which moment.tz() without a format reads in the
     * browser's own time zone: take the parts from the text instead.
     */
    function normalizeDate(value) {
        var m = /^(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})(?:[ T](\d{1,2}):(\d{2}))?/.exec(String(value == null ? '' : value).trim());
        if (!m || m[1] === '0000') return '';
        var pad = function (part) { return ('0' + part).slice(-2); };
        // date only: 18:30, the server's default for the 期限 of a task
        return m[1] + '-' + pad(m[2]) + '-' + pad(m[3]) + ' ' + (m[4] ? pad(m[4]) + ':' + m[5] : '18:30');
    }

    /** Shown the way the pages show dates: Vietnam time for the Vietnamese locale. */
    function displayDate(value) {
        value = normalizeDate(value);
        if (!value) return '-';
        var isVi = typeof i18next !== 'undefined' && String(i18next.language || '').indexOf('vi') === 0;
        var m = moment.tz(value, 'Asia/Tokyo');
        return isVi ? m.tz('Asia/Ho_Chi_Minh').format('DD/MM/YYYY HH:mm') : m.format('YYYY/MM/DD HH:mm');
    }

    function isEnergyProject(project) {
        return String((project && project.department_name) || '').indexOf('省エネ') !== -1;
    }

    function findDeadlineTask(tasks) {
        var list = Array.isArray(tasks) ? tasks : [];
        var byTitle = function (title) {
            return list.find(function (task) { return titleOf(task) === title; }) || null;
        };
        return byTitle(APPLICATION_TASK_TITLE) || byTitle(CHECK_TASK_TITLE);
    }

    async function fetchTasks(projectId) {
        var res = await axios.get('/api/index.php?model=task&method=list&include_subtasks=1&project_id=' + encodeURIComponent(projectId));
        return Array.isArray(res.data) ? res.data : [];
    }

    /** Same rules as canEditProject / canViewEndDate of the project form. */
    function canEditEndDate(permission) {
        var rule = (permission && permission.rule) || {};
        var canEdit = !!permission && (permission.can_edit_project || permission.can_manage_project || permission.is_creator
            || (permission.is_member && rule.project_edit == 1));
        return !!canEdit && (window.IS_CAILY_BRANCH_USER !== true || rule.project_view_end_date == 1);
    }

    async function ask(question, label, oldValue, newValue) {
        var result = await Swal.fire({
            icon: 'question',
            title: t('確認'),
            // labels are fixed texts and dates are formatted here: nothing typed by a user
            html: '<div>' + t(question) + '</div>'
                + '<div class="mt-3"><strong>' + t(label) + '</strong><br>'
                + displayDate(oldValue) + ' → <strong>' + displayDate(newValue) + '</strong></div>',
            showCancelButton: true,
            confirmButtonText: t('はい'),
            cancelButtonText: t('いいえ'),
            allowOutsideClick: false,
            didOpen: function () {
                // above the project form dialog and the Gantt chart (z-index 2000)
                Swal.getContainer().style.zIndex = 3000;
            }
        });
        return !!result.isConfirmed;
    }

    /**
     * 期限 of a task was saved: offer to set 期限日(実納期) to it.
     * @returns {Promise<string|null>} the new 期限日 when it was updated
     */
    async function afterTaskDueSaved(options) {
        var title = String(options.title || '').trim();
        if (title !== APPLICATION_TASK_TITLE && title !== CHECK_TASK_TITLE) return null;
        var newDue = normalizeDate(options.newDue);
        if (!newDue || newDue === normalizeDate(options.oldDue)) return null;
        try {
            var id = encodeURIComponent(options.projectId);
            var projectUrl = '/api/index.php?model=project&method=getById&id=' + id;
            var loaded = await Promise.all([
                axios.get(projectUrl),
                axios.get('/api/index.php?model=task&method=getPermission&project_id=' + id),
                title === CHECK_TASK_TITLE ? fetchTasks(options.projectId) : Promise.resolve([])
            ]);
            var project = loaded[0].data;
            if (!project || !project.id || !isEnergyProject(project)) return null;
            if (!canEditEndDate(loaded[1].data)) return null;
            // 計算確認 only counts while the project has no 申請代行
            if (title === CHECK_TASK_TITLE && titleOf(findDeadlineTask(loaded[2])) === APPLICATION_TASK_TITLE) return null;
            if (normalizeDate(project.end_date) === newDue) return null;

            var question = title === APPLICATION_TASK_TITLE
                ? '「申請代行」の期限に合わせて、期限日(実納期)も変更しますか？'
                : '「計算確認」の期限に合わせて、期限日(実納期)も変更しますか？';
            if (!await ask(question, '期限日(実納期)', project.end_date, newDue)) return null;

            var start = normalizeDate(project.start_date);
            if (start && newDue <= start) {
                notify('期限日は開始日より後である必要があります', true);
                return null;
            }
            var formData = new FormData();
            formData.append('id', project.id);
            formData.append('end_date', newDue);
            // the version read just before asking: someone else's edit meanwhile is not overwritten
            formData.append('version', project.version);
            var res = await axios.post('/api/index.php?model=project&method=update', formData);
            if (!res.data || res.data.status !== 'success') {
                notify((res.data && res.data.message) || '更新に失敗しました。', true);
                return null;
            }
            notify('期限日(実納期)を更新しました。');
            return newDue;
        } catch (error) {
            console.error('Energy deadline sync (task to project):', error);
            notify('更新に失敗しました。', true);
            return null;
        }
    }

    /**
     * 期限日(実納期) was saved: offer to set the 期限 of 申請代行 / 計算確認 to it.
     * @returns {Promise<boolean>} whether the task was updated
     */
    async function afterProjectEndSaved(options) {
        if (!isEnergyProject({ department_name: options.departmentName })) return false;
        var newEnd = normalizeDate(options.newEnd);
        if (!newEnd || newEnd === normalizeDate(options.oldEnd)) return false;
        try {
            var task = findDeadlineTask(await fetchTasks(options.projectId));
            if (!task || normalizeDate(task.due_date) === newEnd) return false;

            var isApplication = titleOf(task) === APPLICATION_TASK_TITLE;
            var question = isApplication
                ? '期限日(実納期)に合わせて、「申請代行」の期限も変更しますか？'
                : '期限日(実納期)に合わせて、「計算確認」の期限も変更しますか？';
            var label = isApplication ? '「申請代行」の期限' : '「計算確認」の期限';
            if (!await ask(question, label, task.due_date, newEnd)) return false;

            var formData = new FormData();
            formData.append('id', task.id);
            formData.append('due_date', newEnd);
            var res = await axios.post('/api/index.php?model=task&method=updateTaskDate', formData);
            if (!res.data || res.data.success !== true) {
                notify((res.data && res.data.message) || '更新に失敗しました。', true);
                return false;
            }
            notify('タスクの期限を更新しました。');
            return true;
        } catch (error) {
            console.error('Energy deadline sync (project to task):', error);
            notify('更新に失敗しました。', true);
            return false;
        }
    }

    window.EnergyDeadlineSync = {
        afterTaskDueSaved: afterTaskDueSaved,
        afterProjectEndSaved: afterProjectEndSaved
    };
})(window);
