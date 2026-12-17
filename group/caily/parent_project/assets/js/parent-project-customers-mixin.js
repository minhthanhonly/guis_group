/**
 * Vue 3 mixin: customer list of a parent project (建物) with exactly one primary customer (主顧客).
 * Shared by parent_project/create.php and parent_project/detail.php together with the partials
 * customer-list-editor.php, customer-list-modal.php and customer-search-modal.php.
 *
 * The host component must provide:
 *   - data: parentProject (company_name / branch_name / contact_name / customer_id mirror the primary customer)
 *     (or override getCustomerMirrorTarget() when the edited building lives under another name)
 *   - method: showCustomerInfoModal(customer)  (existing customer detail / edit modal)
 *
 * Row shape: { customer_id, is_primary (0|1), company_name, branch_name, contact_name, tel, phone, email }
 * customer_id is null only for legacy parent projects that stored names without a customer master link.
 */
(function () {
    'use strict';

    // 顧客検索 会社名: companies whose name contains one of these come first, in this order
    const PINNED_CUSTOMER_COMPANIES = ['大東', '東建', 'ナミキ'];

    function pinnedCompanyRank(name) {
        const text = String(name || '');
        // 大東建託 contains 東建: check 大東 before 東建
        const group = ['大東', '東建', 'ナミキ'].find((key) => text.indexOf(key) !== -1);
        const index = group ? PINNED_CUSTOMER_COMPANIES.indexOf(group) : -1;
        return index === -1 ? PINNED_CUSTOMER_COMPANIES.length : index;
    }

    function notify(message, isError) {
        if (typeof showMessage === 'function') {
            showMessage(message, !!isError);
        }
    }

    window.ParentProjectCustomersMixin = {
        data() {
            return {
                customerList: [],
                customerListError: '',
                // Element ids of the two modals (a host overrides them when the page holds a second pair)
                customerSearchModalId: 'customerSearchModal',
                customerListModalId: 'customerListModal',
                customerSearchKeyword: '',
                // 会社 / 支店 selects narrowing the 顧客検索 results ('' = all)
                customerSearchCompany: '',
                customerSearchBranch: '',
                customerSearchResults: [],
                customerSearchMatchCount: 0, // matches before the 100-row display limit
                customerSearchLoading: false,
                allCustomersForSearch: [],
                customerSearchLoaded: false,
                customerSearchDepartmentNames: null
            };
        },
        computed: {
            primaryCustomer() {
                return this.getPrimaryCustomer();
            },
            // Customers other than the primary one (the "+N" shown next to the primary)
            extraCustomerCount() {
                return Math.max(0, (this.customerList || []).length - 1);
            },
            // A legacy (unlinked) row next to real customers is dropped on save: warn about it
            hasUnlinkedCustomerRow() {
                const list = this.customerList || [];
                return list.some((c) => !c.customer_id) && list.some((c) => !!c.customer_id);
            },
            // 顧客検索: company names of the customer master, with their customer count
            customerSearchCompanyOptions() {
                // 大東 / 東建 / ナミキ first (largest first inside each), then the rest by name
                return this.countCustomerSearchOptions(this.allCustomersForSearch, 'company_name')
                    .map((option, order) => ({ option, order, rank: pinnedCompanyRank(option.value) }))
                    .sort((a, b) => (a.rank - b.rank)
                        || (a.rank < PINNED_CUSTOMER_COMPANIES.length ? b.option.count - a.option.count : 0)
                        || (a.order - b.order))
                    .map((entry) => entry.option);
            },
            // 顧客検索: branches of the selected company
            customerSearchBranchOptions() {
                if (!this.customerSearchCompany) {
                    return [];
                }
                const company = this.customerSearchCompany;
                const rows = (this.allCustomersForSearch || [])
                    .filter((customer) => String(customer.company_name || '').trim() === company);
                return this.countCustomerSearchOptions(rows, 'branch');
            },
            hasCustomerSearchCriteria() {
                return !!(this.customerSearchCompany || (this.customerSearchKeyword || '').trim());
            }
        },
        methods: {
            normalizeCustomerListRow(source, isPrimary) {
                const src = source || {};
                const rawId = src.customer_id != null ? src.customer_id : src.id;
                const id = rawId != null && String(rawId).trim() !== '' && Number(rawId) > 0 ? Number(rawId) : null;
                return {
                    customer_id: id,
                    is_primary: isPrimary ? 1 : 0,
                    company_name: src.company_name || '',
                    branch_name: src.branch_name != null ? (src.branch_name || '') : (src.branch || ''),
                    contact_name: src.contact_name != null ? (src.contact_name || '') : (src.name || ''),
                    tel: src.tel || '',
                    phone: src.phone || '',
                    email: src.email || ''
                };
            },
            customerListKey(row, index) {
                return row && row.customer_id ? 'c' + row.customer_id : 'legacy' + index;
            },
            formatCustomerLabel(row) {
                if (!row) {
                    return '';
                }
                return [row.company_name, row.branch_name, row.contact_name]
                    .map((part) => String(part || '').trim())
                    .filter(Boolean)
                    .join(' / ');
            },
            getPrimaryCustomer() {
                const list = this.customerList || [];
                return list.find((c) => Number(c.is_primary) === 1) || list[0] || null;
            },
            isCustomerInList(customerId) {
                const id = Number(customerId);
                if (!id) {
                    return false;
                }
                return (this.customerList || []).some((c) => Number(c.customer_id) === id);
            },
            ensureSinglePrimaryCustomer() {
                const list = this.customerList || [];
                if (list.length === 0) {
                    return;
                }
                let primaryIndex = list.findIndex((c) => Number(c.is_primary) === 1);
                if (primaryIndex < 0) {
                    primaryIndex = 0;
                }
                list.forEach((c, i) => {
                    c.is_primary = i === primaryIndex ? 1 : 0;
                });
            },
            // Load the list returned by parentproject.getById (`customers`)
            setCustomerListFromServer(rows) {
                const list = Array.isArray(rows) ? rows : [];
                this.customerList = list.map((row) => this.normalizeCustomerListRow(row, Number(row.is_primary) === 1));
                this.ensureSinglePrimaryCustomer();
                this.customerListError = '';
            },
            // Copying a building creates new links, unlike loading an existing building for editing.
            async setCopiedCustomerList(rows) {
                const list = Array.isArray(rows) ? rows : [];
                const eligible = await Promise.all(list.map(async (source) => {
                    const row = this.normalizeCustomerListRow(source, Number(source.is_primary) === 1);
                    if (!row.customer_id) return row; // legacy names without a master link
                    const master = await this.fetchCustomerMasterById(row.customer_id);
                    return master && String(master.status) !== '0'
                        ? this.normalizeCustomerListRow(master, Number(row.is_primary) === 1)
                        : null;
                }));
                const customers = eligible.filter(Boolean);
                this.setCustomerListFromServer(customers);
                if (customers.length < list.length) {
                    notify('無効または取得できない顧客はコピーされませんでした。必要に応じて有効な顧客を追加してください。', true);
                }
            },
            // Keep parentProject.company_name / branch_name / contact_name / customer_id equal to the primary customer
            // Object whose company_name / branch_name / contact_name / customer_id mirror the primary customer.
            // Hosts that edit the building under another name (index.php quick edit) override this.
            getCustomerMirrorTarget() {
                return this.parentProject;
            },
            syncPrimaryCustomerFields() {
                const target = this.getCustomerMirrorTarget();
                if (!target) {
                    return;
                }
                const primary = this.getPrimaryCustomer();
                target.company_name = primary ? primary.company_name : '';
                target.branch_name = primary ? primary.branch_name : '';
                target.contact_name = primary ? primary.contact_name : '';
                target.customer_id = primary && primary.customer_id ? String(primary.customer_id) : '';
            },
            /**
             * Add a customer master row ({id, company_name, branch, name, ...}) to the list.
             * The first customer added becomes the primary one.
             * @returns {boolean} false when it was already in the list
             */
            addCustomerToList(customer) {
                if (customer && String(customer.status) === '0') {
                    notify('無効な顧客は新規登録できません。', true);
                    return false;
                }
                const row = this.normalizeCustomerListRow(customer, false);
                if (!row.customer_id) {
                    return false;
                }
                if (this.isCustomerInList(row.customer_id)) {
                    notify('この顧客は既にリストに追加されています。', true);
                    return false;
                }
                this.customerList.push(row);
                this.ensureSinglePrimaryCustomer();
                this.customerListError = '';
                this.syncPrimaryCustomerFields();
                return true;
            },
            removeCustomerFromList(index) {
                if (index < 0 || index >= this.customerList.length) {
                    return;
                }
                this.customerList.splice(index, 1);
                this.ensureSinglePrimaryCustomer();
                this.syncPrimaryCustomerFields();
            },
            setPrimaryCustomer(index) {
                if (index < 0 || index >= this.customerList.length) {
                    return;
                }
                this.customerList.forEach((c, i) => {
                    c.is_primary = i === index ? 1 : 0;
                });
                this.syncPrimaryCustomerFields();
            },
            validateCustomerList() {
                if (!this.customerList || this.customerList.length === 0) {
                    this.customerListError = '顧客を1件以上追加してください';
                    return false;
                }
                this.customerListError = '';
                return true;
            },
            /**
             * `customers` value for parentproject.create / update.
             * @returns {Array|null} null when no row is linked to the customer master
             *   (legacy names only): the caller then posts the plain name fields as before.
             */
            buildCustomersPayload() {
                const rows = (this.customerList || []).filter((c) => !!c.customer_id);
                if (rows.length === 0) {
                    return null;
                }
                const hasPrimary = rows.some((c) => Number(c.is_primary) === 1);
                return rows.map((c, i) => ({
                    customer_id: Number(c.customer_id),
                    is_primary: (hasPrimary ? Number(c.is_primary) === 1 : i === 0) ? 1 : 0
                }));
            },
            appendCustomersToFormData(formData) {
                const payload = this.buildCustomersPayload();
                if (payload) {
                    formData.append('customers', JSON.stringify(payload));
                }
            },
            // After a customer master row was edited: refresh its names in the list
            applyCustomerMasterUpdateToList(customer) {
                if (!customer || !customer.id) {
                    return;
                }
                const id = Number(customer.id);
                const row = (this.customerList || []).find((c) => Number(c.customer_id) === id);
                if (!row) {
                    return;
                }
                row.company_name = customer.company_name || '';
                row.branch_name = customer.branch || '';
                row.contact_name = customer.name || '';
                row.tel = customer.tel || '';
                row.phone = customer.phone || '';
                row.email = customer.email || '';
            },
            async fetchCustomerMasterById(customerId) {
                const id = Number(customerId);
                if (!id) {
                    return null;
                }
                try {
                    const response = await axios.get('/api/index.php?model=customer&method=get&id=' + encodeURIComponent(id));
                    if (response.data && response.data.status === 'success' && response.data.data) {
                        return response.data.data;
                    }
                } catch (error) {
                    console.error('Error loading customer by id:', error);
                }
                return null;
            },
            /**
             * Add a customer that was just created (customer.add_customer).
             * Uses the returned id; falls back to looking the newest match up by company / branch / name.
             */
            async addNewCustomerToList(created) {
                const info = created || {};
                let customer = info.id ? await this.fetchCustomerMasterById(info.id) : null;
                if (!customer && info.company_name && info.name) {
                    try {
                        const response = await axios.get('/api/index.php?model=customer&method=list_contacts_by_company_branch', {
                            params: { company_name: info.company_name, branch_name: info.branch || '' }
                        });
                        const matches = ((response.data && response.data.data) || [])
                            .filter((c) => c.name === info.name)
                            .sort((a, b) => Number(b.id) - Number(a.id));
                        if (matches.length > 0) {
                            customer = await this.fetchCustomerMasterById(matches[0].id);
                        }
                    } catch (error) {
                        console.error('Error resolving new customer:', error);
                    }
                }
                this.customerSearchLoaded = false; // search cache no longer complete
                if (!customer) {
                    notify('登録した顧客をリストに追加できませんでした。「顧客検索」から追加してください。', true);
                    return false;
                }
                return this.addCustomerToList(customer);
            },

            // ---- 顧客検索 (search modal) ----
            async loadCustomerSearchDepartments() {
                if (this.customerSearchDepartmentNames) {
                    return;
                }
                const map = {};
                try {
                    const response = await axios.get('/api/index.php?model=department&method=list_department');
                    const list = Array.isArray(response.data)
                        ? response.data
                        : ((response.data && response.data.data) || []);
                    list.forEach((department) => {
                        if (department && department.id != null) {
                            map[String(department.id)] = department.name || '';
                        }
                    });
                } catch (error) {
                    console.error('Error loading departments for customer search:', error);
                }
                this.customerSearchDepartmentNames = map;
            },
            customerSearchDepartmentLabel(customer) {
                const map = this.customerSearchDepartmentNames || {};
                const raw = customer ? customer.guis_department : null;
                const ids = Array.isArray(raw)
                    ? raw
                    : (typeof raw === 'string' && raw ? raw.split(',') : []);
                const names = ids
                    .map((id) => map[String(id).trim()] || '')
                    .filter(Boolean);
                return names.length > 0 ? names.join(', ') : '—';
            },
            // When one of these modals closes on top of another open modal (index.php 建物編集),
            // Bootstrap drops body.modal-open: put it back so the modal underneath keeps scrolling.
            keepModalOpenStateAfterHide(modalId) {
                const el = document.getElementById(modalId);
                if (!el) {
                    return;
                }
                el.addEventListener('hidden.bs.modal', () => {
                    if (document.querySelector('.modal.show')) {
                        document.body.classList.add('modal-open');
                    }
                }, { once: true });
            },
            // [{ value, count }] of the distinct non-empty values of `key`, sorted by name
            countCustomerSearchOptions(customers, key) {
                const counts = {};
                (customers || []).forEach((customer) => {
                    const value = String((customer && customer[key]) || '').trim();
                    if (value) {
                        counts[value] = (counts[value] || 0) + 1;
                    }
                });
                return Object.keys(counts)
                    .sort((a, b) => a.localeCompare(b, 'ja'))
                    .map((value) => ({ value, count: counts[value] }));
            },
            onCustomerSearchCompanyChange() {
                this.customerSearchBranch = '';
                this.refreshCustomerSearchBranchSelect();
                this.searchCustomersByKeyword();
            },
            // ---- 会社名 / 支店名 select2 (type to search) ----
            customerSearchSelect(kind) {
                return $('#' + this.customerSearchModalId + ' .customer-search-' + kind + '-select');
            },
            buildCustomerSearchSelect(kind, options, value, onChange) {
                const $select = this.customerSearchSelect(kind);
                if (!$select.length || typeof $select.select2 !== 'function') {
                    return;
                }
                if ($select.data('select2')) {
                    $select.off('change.customerSearch').select2('destroy');
                }
                const data = [{ id: '', text: 'すべて' }].concat(options.map((option) => ({
                    id: option.value,
                    text: option.value + ' (' + option.count + ')'
                })));
                $select.empty().prop('disabled', kind === 'branch' && !this.customerSearchCompany);
                $select.select2({
                    data: data,
                    width: '100%',
                    dropdownParent: $('#' + this.customerSearchModalId),
                    minimumResultsForSearch: 0
                });
                $select.val(value || '').trigger('change.select2');
                $select.on('change.customerSearch', () => onChange(String($select.val() || '')));
            },
            initCustomerSearchSelects() {
                this.buildCustomerSearchSelect('company', this.customerSearchCompanyOptions, this.customerSearchCompany, (value) => {
                    this.customerSearchCompany = value;
                    this.onCustomerSearchCompanyChange();
                });
                this.refreshCustomerSearchBranchSelect();
            },
            refreshCustomerSearchBranchSelect() {
                this.buildCustomerSearchSelect('branch', this.customerSearchBranchOptions, this.customerSearchBranch, (value) => {
                    this.customerSearchBranch = value;
                    this.searchCustomersByKeyword();
                });
            },
            // The 会社名 / 支店名 / キーワード of the last search are kept, so reopening shows the same results
            async openCustomerSearchModal() {
                this.keepModalOpenStateAfterHide(this.customerSearchModalId);
                $('#' + this.customerSearchModalId).modal('show');
                await this.loadCustomerSearchDepartments();
                // Always refresh in case a customer was disabled in another tab or by another user.
                await this.loadAllCustomersForSearch();
                // A kept company / branch that no longer exists in the customer master falls back to すべて
                if (this.customerSearchCompany
                    && !this.customerSearchCompanyOptions.some((option) => option.value === this.customerSearchCompany)) {
                    this.customerSearchCompany = '';
                }
                if (this.customerSearchBranch
                    && !this.customerSearchBranchOptions.some((option) => option.value === this.customerSearchBranch)) {
                    this.customerSearchBranch = '';
                }
                this.initCustomerSearchSelects();
                this.searchCustomersByKeyword();
            },
            async loadAllCustomersForSearch() {
                this.customerSearchLoading = true;
                this.allCustomersForSearch = [];
                this.customerSearchResults = [];
                this.customerSearchMatchCount = 0;
                this.customerSearchLoaded = false;
                try {
                    const response = await axios.get('/api/index.php?model=customer&method=list_customer&all=1');
                    if (response.data && response.data.status === 'success' && Array.isArray(response.data.data)) {
                        this.allCustomersForSearch = response.data.data.filter((customer) => String(customer.status) !== '0');
                        this.customerSearchLoaded = true;
                    } else {
                        this.allCustomersForSearch = [];
                    }
                } catch (error) {
                    console.error('Error loading customers for search:', error);
                    this.allCustomersForSearch = [];
                    notify('顧客の読み込みに失敗しました。', true);
                } finally {
                    this.customerSearchLoading = false;
                }
                this.searchCustomersByKeyword();
            },
            searchCustomersByKeyword() {
                const keyword = (this.customerSearchKeyword || '').trim().toLowerCase();
                const company = this.customerSearchCompany || '';
                const branch = this.customerSearchBranch || '';
                if (!keyword && !company) {
                    this.customerSearchResults = [];
                    this.customerSearchMatchCount = 0;
                    return;
                }
                const fieldsForSearch = (customer) => [
                    customer.company_name,
                    customer.company_name_kana,
                    customer.branch,
                    customer.name,
                    customer.name_kana,
                    customer.tel,
                    customer.phone,
                    customer.email,
                    this.customerSearchDepartmentLabel(customer)
                ];
                const matches = (this.allCustomersForSearch || [])
                    .filter((customer) => !company || String(customer.company_name || '').trim() === company)
                    .filter((customer) => !branch || String(customer.branch || '').trim() === branch)
                    .filter((customer) => !keyword
                        || fieldsForSearch(customer).some((value) => String(value || '').toLowerCase().includes(keyword)));
                this.customerSearchMatchCount = matches.length;
                this.customerSearchResults = matches.slice(0, 100);
            },
            // Clicking a search result adds it to the list; the modal stays open to add more
            selectCustomerFromSearch(customer) {
                if (!customer || this.isCustomerInList(customer.id)) {
                    return;
                }
                // No success popup: showMessage() is a blocking dialog and would interrupt adding several
                // customers in a row; the row turns to 追加済み and the list counter in the footer updates.
                this.addCustomerToList(customer);
            },

            // ---- 顧客情報 (list modal) ----
            openCustomerListModal() {
                this.keepModalOpenStateAfterHide(this.customerListModalId);
                $('#' + this.customerListModalId).modal('show');
            },
            async openCustomerInfoFromList(row) {
                if (!row || !row.customer_id) {
                    return;
                }
                const customer = await this.fetchCustomerMasterById(row.customer_id);
                if (!customer) {
                    notify('顧客情報が見つかりません。', true);
                    return;
                }
                if (this.$data && Object.prototype.hasOwnProperty.call(this.$data, 'customerInfoModalContext')) {
                    this.customerInfoModalContext = 'parent';
                    this.customerInfoModalChildProjectId = null;
                }
                $('#' + this.customerListModalId).modal('hide');
                await this.showCustomerInfoModal(customer);
            },
            // 顧客検索 -> 詳細: show the customer, then come back to the search (its values are kept)
            async openCustomerInfoFromSearch(searchCustomer) {
                if (!searchCustomer || !searchCustomer.id) {
                    return;
                }
                const customer = (await this.fetchCustomerMasterById(searchCustomer.id)) || { ...searchCustomer };
                if (this.$data && Object.prototype.hasOwnProperty.call(this.$data, 'customerInfoModalContext')) {
                    this.customerInfoModalContext = 'parent';
                    this.customerInfoModalChildProjectId = null;
                }
                // The customer may have been edited: refresh the results, keeping the search values
                await this.openOverCustomerSearch(() => this.showCustomerInfoModal(customer), () => this.refreshCustomerSearch());
            },
            // 顧客検索 -> 新規顧客: create a customer in the global customer modal, prefilled with the
            // selected 会社名 / 支店名; once saved it is added to the list and shows up in the results
            async openNewCustomerFromSearch() {
                if (typeof window.openGlobalCustomerCreateModal !== 'function') {
                    notify('新規顧客を登録できません。ページを再読み込みしてください。', true);
                    return;
                }
                const prefill = {
                    company_name: this.customerSearchCompany || '',
                    branch: this.customerSearchBranch || '',
                    category_id: 2
                };
                let created = null;
                await this.openOverCustomerSearch(
                    () => window.openGlobalCustomerCreateModal(prefill, {
                        onSaved: (customer) => { created = customer; }
                    }),
                    async () => {
                        if (created) {
                            await this.addNewCustomerToList(created);
                        }
                        await this.refreshCustomerSearch();
                    }
                );
            },
            // Open a 顧客情報 modal (the page's own or the global one) on top of the still open 顧客検索;
            // onHidden runs when it closes
            async openOverCustomerSearch(open, onHidden) {
                const searchEl = document.getElementById(this.customerSearchModalId);
                const infoModals = ['customerInfoModal', 'globalCustomerModal']
                    .map((id) => document.getElementById(id))
                    .filter(Boolean);
                const searchZIndex = (searchEl && parseInt(window.getComputedStyle(searchEl).zIndex, 10)) || 1090;
                const liftAbove = (event) => {
                    infoModals.forEach((el) => el.removeEventListener('show.bs.modal', liftAbove));
                    const infoEl = event.currentTarget;
                    infoEl.style.zIndex = String(searchZIndex + 10);
                    // Its own backdrop sits below the search modal: dim the search modal with the modal's background
                    infoEl.style.backgroundColor = 'rgba(0, 0, 0, 0.45)';
                    this.keepModalOpenStateAfterHide(infoEl.id);
                    infoEl.addEventListener('hidden.bs.modal', () => {
                        infoEl.style.zIndex = '';
                        infoEl.style.backgroundColor = '';
                        if (typeof onHidden === 'function') {
                            onHidden();
                        }
                    }, { once: true });
                };
                infoModals.forEach((el) => el.addEventListener('show.bs.modal', liftAbove));
                try {
                    await open();
                } finally {
                    // Not opened (no modal on this page): drop the pending listeners
                    setTimeout(() => infoModals.forEach((el) => el.removeEventListener('show.bs.modal', liftAbove)), 1000);
                }
            },
            async refreshCustomerSearch() {
                this.customerSearchLoaded = false;
                await this.loadAllCustomersForSearch();
                this.initCustomerSearchSelects();
                this.searchCustomersByKeyword();
            }
        }
    };
})();
