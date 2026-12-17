<?php
require_once('../application/loader.php');
$view->heading('顧客情報');

?>
    
    <div id="app" v-cloak>
        <nav class="navbar navbar-expand-lg bg-dark mb-12">
            <div class="container-fluid">
                <span class="navbar-brand" href="javascript:void(0)"></span>
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarSupportedContent" aria-controls="navbarSupportedContent" aria-expanded="false" aria-label="Toggle navigation">
                    <span class="navbar-toggler-icon"></span>
                </button>
                <div class="collapse navbar-collapse justify-content-start" id="navbarSupportedContent">
                    <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                        <li class="nav-item" v-for="department in departments" :key="department.id" :class="{ 'active bg-primary text-white rounded-3': selectedDepartment && String(selectedDepartment.id) === String(department.id) }">
                            <a href="#" class="nav-link" @click.prevent="viewDepartment(department)">{{ department.name }}</a>
                        </li>
                    </ul>
                </div>
            </div>
        </nav>
        <div id="departmentContent" v-if="showDepartmentContent">
            <div class="container-fluid mt-4">
                <div class="row">
                    <div class="col-md-12">
                        <div class="d-flex justify-content-between align-items-center mb-4">
                            <h2>{{ selectedDepartment.name }} - 顧客情報</h2>
                            <div class="d-flex gap-2">
                                <a href="<?=ROOT?>customer/import.php" class="btn btn-outline-primary">
                                    <i class="icon-base ti tabler-file-spreadsheet me-1"></i> Excel一括登録
                                </a>
                                <button class="btn btn-primary" @click.prevent="openNewCustomerModal">
                                    <i class="bi bi-plus"></i> 新規顧客
                                </button>
                            </div>
                        </div>
                        <div class="card mb-3">
                            <div class="card-body py-3">
                                <div class="row g-2 align-items-end">
                                    <div class="col-md-5 col-lg-4">
                                        <label class="form-label mb-1 small">キーワード検索</label>
                                        <input
                                            type="text"
                                            class="form-control form-control-sm"
                                            v-model="customerSearchKeyword"
                                            placeholder="会社名・支店名・担当者名・電話・メール..."
                                            autocomplete="off">
                                    </div>
                                    <div class="col-md-auto">
                                        <button type="button" class="btn btn-sm btn-outline-secondary" @click="resetCustomerFilters">
                                            リセット
                                        </button>
                                    </div>
                                    <div class="col-md-auto">
                                        <button type="button" class="btn btn-sm btn-outline-danger" @click="deleteSelectedCustomers"
                                            :disabled="bulkDeleting || selectedVisibleCustomers.length === 0">
                                            <i class="icon-base ti tabler-trash me-1"></i>{{ bulkDeleting ? '削除中...' : '一括削除' }} ({{ selectedVisibleCustomers.length }}件)
                                        </button>
                                    </div>
                                    <div class="col-md-auto ms-md-auto text-muted small pb-1">
                                        {{ filteredCustomers.length }} / {{ customerListDenominator }} 件
                                        <span v-if="isGlobalCustomerSearch" class="text-primary ms-1">(全部署)</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="table-responsive" id="customerTable">
                            <table class="table table-hover customer-list-table">
                                <colgroup>
                                <col style="width: 42px">
                                <col style="width: 180px">
                                <col style="width: 90px">
                                <col style="width: 110px">
                                <col style="width: 100px">
                                <col style="width: 120px">
                                <col style="width: 200px">
                                <col style="width: 85px">
                                <col style="width: 85px">
                                <col style="width: 180px">
                                <col style="width: 75px">
                                <col style="width: 110px">
                                </colgroup>
                                <thead>
                                    <tr>
                                        <th class="text-center">
                                            <input type="checkbox" class="form-check-input m-0 customer-select-all" aria-label="表示中の顧客をすべて選択"
                                                :checked="allVisibleCustomersSelected" :indeterminate.prop="someVisibleCustomersSelected"
                                                :disabled="bulkDeleting || filteredCustomers.length === 0" @change="toggleAllCustomers($event.target.checked)">
                                        </th>
                                        <th>会社名</th>
                                        <th>支店名</th>
                                        <th>担当者名</th>
                                        <th>役職</th>
                                        <th>電話番号</th>
                                        <th>メールアドレス</th>
                                        <th class="text-center">建物数</th>
                                        <th class="text-center" title="案件管理で直接参照されている件数（建物からの継承を除く）">案件数</th>
                                        <th>メモ</th>
                                        <th class="text-center">状況</th>
                                        <th>操作</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-if="filteredCustomers.length === 0">
                                        <td colspan="12" class="text-center text-muted py-4">
                                            {{ isGlobalCustomerSearch
                                                ? (allCustomers.length === 0 ? '顧客がありません' : '条件に一致する顧客がありません')
                                                : (departmentCustomers.length === 0 ? '顧客がありません' : '条件に一致する顧客がありません') }}
                                        </td>
                                    </tr>
                                    <tr v-for="customer in filteredCustomers" :key="customer.id" :class="{ 'bg-label-success': lastEditCustomer && String(lastEditCustomer.id) === String(customer.id) }">
                                        <td class="text-center">
                                            <input type="checkbox" class="form-check-input m-0" :aria-label="customer.name + 'を選択'"
                                                v-model="selectedCustomerIds" :value="String(customer.id)" :disabled="bulkDeleting">
                                        </td>
                                        <td>{{ customer.company_name }}</td>
                                        <td>{{ customer.branch }}</td>
                                        <td class="text-nowrap">{{ customer.name }}</td>
                                        <td class="text-nowrap">{{ customer.position }}</td>
                                        <td class="text-nowrap">{{ customer.tel }}</td>
                                        <td>{{ customer.email }}</td>
                                        <td class="text-center text-nowrap">{{ customer.building_count }}</td>
                                        <td class="text-center text-nowrap">{{ customer.project_count }}</td>
                                        <td><div class="customer-memo-cell" :title="customer.memo">{{ customer.memo }}</div></td>
                                        <td class="text-center text-nowrap">
                                            <span class="badge" :class="String(customer.status) === '0' ? 'bg-label-danger' : 'bg-label-success'">{{ String(customer.status) === '0' ? '無効' : '有効' }}</span>
                                        </td>
                                        <td>
                                            <div class="btn-group btn-group-sm">
                                                <button class="btn btn-outline-primary" @click="editCustomer(customer)" :disabled="bulkDeleting">
                                                    <i class="icon-base ti tabler-edit"></i>
                                                </button>
                                                <button class="btn btn-outline-danger" @click="deleteCustomer(customer)" :disabled="bulkDeleting">
                                                    <i class="icon-base ti tabler-trash"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- New/Edit customerModal -->
        <div class="modal fade" id="customerModal" tabindex="-1">
            <div class="modal-dialog modal-xl">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">{{ selectedDepartment ? selectedDepartment.name : '' }} - {{ editingCustomer ? '顧客編集' : '新規顧客' }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div v-show="editingCustomer" class="alert alert-warning mb-3" role="alert">
                            <i class="fa fa-exclamation-triangle me-2"></i>
                            <span data-i18n="担当者が他の支店へ異動した場合は、旧支店の顧客情報を無効にし、異動先の支店で新しい顧客情報を登録してください。">担当者が他の支店へ異動した場合は、旧支店の顧客情報を無効にし、異動先の支店で新しい顧客情報を登録してください。</span>
                        </div>
                        <form @submit.prevent="saveCustomer">
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">会社名/支店名  <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" v-model="newCustomer.company_name" required>
                                    <div v-if="customerErrors.company_name" class="text-danger small mt-1">{{ customerErrors.company_name }}</div>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">会社名/支店名(ふりがな)</label>
                                    <input type="text" class="form-control" v-model="newCustomer.company_name_kana" required>
                                </div>
                            
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">担当者名  <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" v-model="newCustomer.name" required>
                                    <div v-if="customerErrors.name" class="text-danger small mt-1">{{ customerErrors.name }}</div>
                                </div> 
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">担当者名(ふりがな)</label>
                                    <input type="text" class="form-control" v-model="newCustomer.name_kana" required>
                                </div>
                            
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">支店名 <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" v-model="newCustomer.branch" 
                                           :class="{ 'is-invalid': customerErrors.branch }" required>
                                    <div v-if="customerErrors.branch" class="invalid-feedback">
                                        {{ customerErrors.branch }}
                                    </div>
                                </div>
                            
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">担当部署</label>
                                    <input type="text" class="form-control" v-model="newCustomer.department" required>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">役職</label>
                                    <input type="text" class="form-control" v-model="newCustomer.position" required>
                                </div>
                            
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">敬称</label>
                                    <select class="form-select" v-model="newCustomer.title" required>
                                        <option>様</option>
                                        <option>御社</option>
                                    </select>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">メールアドレス</label>
                                    <input type="text" class="form-control" v-model="newCustomer.email" required>
                                </div>
                            
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">電話番号</label>
                                    <input type="text" class="form-control" v-model="newCustomer.tel" required>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">FAX</label>
                                    <input type="text" class="form-control" v-model="newCustomer.fax" required>
                                </div>
                            
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">携帯番号</label>
                                    <div class="input-group">
                                        <input type="text" class="form-control" v-model="newCustomer.phone" required>
                                    </div>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">郵便番号</label>
                                    <div class="input-group">
                                        <input type="text" class="form-control" v-model="newCustomer.zip" required>
                                        <button class="btn btn-outline-primary waves-effect" type="button" @click.prevent="searchAddressCustomer">住所検索</button>
                                    </div>
                                </div>
                            
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">住所1</label>
                                    <input type="text" class="form-control" v-model="newCustomer.address1" required>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">住所2</label>
                                    <input type="text" class="form-control" v-model="newCustomer.address2" required>
                                </div>
                            
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">状況</label>
                                    <select class="form-select" v-model="newCustomer.status" required>
                                        <option value="1">有効</option>
                                        <option value="0">無効</option>
                                    </select>
                                </div>

                                <div class="col-md-4 mb-3">
                                    <label class="form-label">自社担当部署名  <span class="text-danger">*</span></label>
                                    <select ref="guisDepartmentSelect" class="form-select select2" v-model="newCustomer.guis_department" required multiple>
                                        <option v-for="department in allDepartments" :key="department.id" :value="department.id">{{ department.name }}</option>
                                    </select>
                                    <div v-if="customerErrors.guis_department" class="text-danger small mt-1">{{ customerErrors.guis_department }}</div>
                                </div>
                            
                                <div class="col-md-12 mb-3">
                                    <label class="form-label">メモ</label>
                                    <textarea class="form-control" v-model="newCustomer.memo" required></textarea>
                                </div>
                            </div>
                        </form>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">キャンセル</button>
                        <button type="button" class="btn btn-primary" @click="saveCustomer">保存</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
<style>
    #customerTable, .customer-sticky-header {
       font-size: 0.875rem;
    }
    /* 列幅を固定してデータ量で列が伸縮・崩れないようにする */
    #customerTable .customer-list-table {
        table-layout: fixed;
        width: 100%;
        min-width: 1377px;
    }
    #customerTable .customer-list-table th,
    .customer-sticky-header .customer-list-table th {
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    /* A fixed copy is used because the horizontal table-responsive wrapper
       prevents a native sticky thead from following the page scroll. */
    .customer-sticky-header {
        display: none;
        position: fixed;
        z-index: 1002;
        overflow-x: auto;
        overflow-y: hidden;
        scrollbar-width: none;
        background: var(--bs-paper-bg, var(--bs-body-bg, #fff));
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.08);
    }
    .customer-sticky-header::-webkit-scrollbar {
        display: none;
    }
    .customer-sticky-header .customer-list-table {
        table-layout: fixed;
        margin-bottom: 0;
    }
    .customer-sticky-header .customer-list-table th {
        background-color: var(--bs-paper-bg, var(--bs-body-bg, #fff));
    }
    #customerTable .customer-list-table td {
        overflow-wrap: anywhere;
        word-break: break-word;
        vertical-align: middle;
    }
    #customerTable .customer-memo-cell {
        display: -webkit-box;
        -webkit-line-clamp: 3;
        -webkit-box-orient: vertical;
        overflow: hidden;
        white-space: pre-line;
    }
</style>
<?php
$view->footing();
?> 
    <script src="https://cdn.jsdelivr.net/npm/vue@3.2.31"></script>
    <script>
        const { createApp } = Vue;
        
        const OTHER_DEPARTMENT = { id: 'other', name: 'その他', isOther: true };
        const CUSTOMER_SELECTED_DEPARTMENT_KEY = 'customerSelectedDepartment';
        let customerStickyHeader = null;

        function setupCustomerStickyHeader() {
            const container = document.getElementById('customerTable');
            const table = container && container.querySelector('table.customer-list-table');
            const thead = table && table.tHead;
            if (!thead) return { refresh() {}, cleanup() {} };

            const navbar = document.querySelector('.layout-navbar');
            const wrap = document.createElement('div');
            wrap.className = 'customer-sticky-header';
            wrap.setAttribute('aria-hidden', 'true');
            const stickyTable = table.cloneNode(false);
            wrap.appendChild(stickyTable);
            document.body.appendChild(wrap);

            let frame = null;
            let signature = '';
            function update() {
                frame = null;
                const top = navbar ? Math.max(0, Math.ceil(navbar.getBoundingClientRect().bottom)) : 0;
                const rect = container.getBoundingClientRect();
                const head = thead.getBoundingClientRect();
                const tableRect = table.getBoundingClientRect();
                if (!head.height || !container.clientWidth || head.top >= top || tableRect.bottom <= top + head.height) {
                    wrap.style.display = 'none';
                    return;
                }

                const widths = Array.from(thead.querySelectorAll('th'), (cell) => cell.getBoundingClientRect().width);
                const nextSignature = [tableRect.width, ...widths].join(',');
                if (signature !== nextSignature) {
                    const colgroup = document.createElement('colgroup');
                    for (const width of widths) {
                        const col = document.createElement('col');
                        col.style.width = width + 'px';
                        colgroup.appendChild(col);
                    }
                    stickyTable.replaceChildren(colgroup, thead.cloneNode(true));
                    stickyTable.style.width = tableRect.width + 'px';
                    stickyTable.style.minWidth = tableRect.width + 'px';
                    signature = nextSignature;
                }
                // The cloned checkbox is not managed by Vue: synchronize its live properties.
                const sourceCheckbox = thead.querySelector('.customer-select-all');
                const stickyCheckbox = stickyTable.querySelector('.customer-select-all');
                if (sourceCheckbox && stickyCheckbox) {
                    stickyCheckbox.checked = sourceCheckbox.checked;
                    stickyCheckbox.indeterminate = sourceCheckbox.indeterminate;
                    stickyCheckbox.disabled = sourceCheckbox.disabled;
                    stickyCheckbox.tabIndex = -1;
                }
                wrap.style.top = top + 'px';
                wrap.style.left = (rect.left + container.clientLeft) + 'px';
                wrap.style.width = container.clientWidth + 'px';
                wrap.style.display = 'block';
                if (Math.abs(wrap.scrollLeft - container.scrollLeft) > 0.5) {
                    wrap.scrollLeft = container.scrollLeft;
                }
            }
            function scheduleUpdate() {
                if (frame === null) frame = requestAnimationFrame(update);
            }
            function syncFromHeader() {
                if (wrap.style.display === 'block' && Math.abs(container.scrollLeft - wrap.scrollLeft) > 0.5) {
                    container.scrollLeft = wrap.scrollLeft;
                }
            }

            // Capture scroll events from the page and nested layout containers, not just window.
            window.addEventListener('scroll', scheduleUpdate, true);
            window.addEventListener('resize', scheduleUpdate);
            wrap.addEventListener('scroll', syncFromHeader, { passive: true });
            wrap.addEventListener('change', (event) => {
                if (!event.target.matches('.customer-select-all')) return;
                const sourceCheckbox = thead.querySelector('.customer-select-all');
                if (sourceCheckbox && !sourceCheckbox.disabled) {
                    sourceCheckbox.checked = event.target.checked;
                    sourceCheckbox.dispatchEvent(new Event('change', { bubbles: true }));
                }
                scheduleUpdate();
            });
            const observer = typeof ResizeObserver === 'function' ? new ResizeObserver(scheduleUpdate) : null;
            if (observer) {
                [container, table, navbar, document.getElementById('departmentContent'), document.querySelector('#app > nav')]
                    .filter(Boolean).forEach((element) => observer.observe(element));
            }
            scheduleUpdate();

            return {
                refresh: scheduleUpdate,
                cleanup() {
                    window.removeEventListener('scroll', scheduleUpdate, true);
                    window.removeEventListener('resize', scheduleUpdate);
                    if (observer) observer.disconnect();
                    if (frame !== null) cancelAnimationFrame(frame);
                    wrap.remove();
                }
            };
        }

        createApp({
            data() {
                return {
                    departments: [],
                    userDepartments: [],
                    allDepartments: [],
                    departmentNameMap: {},
                    selectedDepartment: null,
                    showDepartmentContent: false,
                    customerSearchKeyword: '',

                    allCustomers: [],
                    selectedCustomerIds: [],
                    bulkDeleting: false,
                    customerListLoadId: 0,
                    editingCustomer: null,
                    lastEditCustomer: null,
                    newCustomer: {
                        company_name: '',
                        company_name_kana: '',
                        name: '',
                        name_kana: '',
                        branch: '',
                        position: '',
                        department: '',
                        title: '',
                        tel: '',
                        fax: '',
                        phone: '',
                        email: '',
                        zip: '',
                        address1: '',
                        address2: '',
                        memo: '',
                        status: 1,
                        category_id: 0,
                        guis_department: [],
                    },
                    customerErrors: {
                        company_name: '',
                        name: '',
                        branch: '',
                        guis_department: ''
                    }
                }
            },
            computed: {
                isGlobalCustomerSearch() {
                    return (this.customerSearchKeyword || '').trim() !== '';
                },
                departmentCustomers() {
                    if (!this.selectedDepartment) {
                        return [];
                    }
                    if (this.isOtherDepartment(this.selectedDepartment)) {
                        return (this.allCustomers || []).filter((customer) => !this.customerHasGuisDepartment(customer));
                    }
                    if (!this.selectedDepartment.id) {
                        return [];
                    }
                    const deptId = String(this.selectedDepartment.id);
                    return (this.allCustomers || []).filter((customer) => {
                        return this.getCustomerGuisDepartmentIds(customer).includes(deptId);
                    });
                },
                filteredCustomers() {
                    const keyword = (this.customerSearchKeyword || '').trim().toLowerCase();
                    if (keyword) {
                        return (this.allCustomers || []).filter((customer) => this.customerMatchesKeyword(customer, keyword));
                    }
                    return this.departmentCustomers;
                },
                customerListDenominator() {
                    return this.isGlobalCustomerSearch
                        ? (this.allCustomers || []).length
                        : this.departmentCustomers.length;
                },
                selectedVisibleCustomers() {
                    const selected = new Set(this.selectedCustomerIds.map(String));
                    return this.filteredCustomers.filter((customer) => selected.has(String(customer.id)));
                },
                allVisibleCustomersSelected() {
                    return this.filteredCustomers.length > 0 && this.selectedVisibleCustomers.length === this.filteredCustomers.length;
                },
                someVisibleCustomersSelected() {
                    return this.selectedVisibleCustomers.length > 0 && !this.allVisibleCustomersSelected;
                },
            },
            watch: {
                customerSearchKeyword() {
                    this.selectedCustomerIds = [];
                },
                selectedDepartment() {
                    this.selectedCustomerIds = [];
                }
            },
            methods: {
                toggleAllCustomers(checked) {
                    if (this.bulkDeleting) return;
                    this.selectedCustomerIds = checked ? this.filteredCustomers.map((customer) => String(customer.id)) : [];
                },
                isOtherDepartment(department) {
                    return !!(department && (department.isOther === true || String(department.id) === 'other'));
                },
                customerHasGuisDepartment(customer) {
                    return this.getCustomerGuisDepartmentIds(customer).length > 0;
                },
                async loadAllDepartments() {
                    try {
                        const response = await axios.get('/api/index.php?model=department&method=list_department');
                        this.allDepartments = response.data || [];
                        this.departments = [...this.allDepartments, OTHER_DEPARTMENT];
                        const map = {};
                        this.allDepartments.forEach((department) => {
                            if (department && department.id != null) {
                                map[String(department.id)] = department.name || '';
                            }
                        });
                        this.departmentNameMap = map;
                    } catch (error) {
                        console.error('Error loading all departments:', error);
                        this.allDepartments = [];
                        this.departments = [];
                        this.departmentNameMap = {};
                    }
                },
                normalizeCustomerRow(customer) {
                    if (!customer) return customer;
                    if (typeof customer.guis_department === 'string' && customer.guis_department) {
                        customer.guis_department = customer.guis_department.split(',').filter(Boolean);
                    } else if (!Array.isArray(customer.guis_department)) {
                        customer.guis_department = [];
                    }
                    return customer;
                },
                getCustomerGuisDepartmentIds(customer) {                    if (!customer) return [];
                    if (Array.isArray(customer.guis_department)) {
                        return customer.guis_department.map((id) => String(id)).filter(Boolean);
                    }
                    if (typeof customer.guis_department === 'string' && customer.guis_department) {
                        return customer.guis_department.split(',').map((id) => String(id).trim()).filter(Boolean);
                    }
                    return [];
                },
                formatGuisDepartmentNames(customer) {
                    const names = this.getCustomerGuisDepartmentIds(customer)
                        .map((id) => this.departmentNameMap[id] || '')
                        .filter(Boolean);
                    return names.length > 0 ? names.join(', ') : '—';
                },
                customerMatchesKeyword(customer, keyword) {
                    if (!customer || !keyword) return true;
                    const fields = [
                        customer.company_name,
                        customer.company_name_kana,
                        customer.branch,
                        customer.name,
                        customer.name_kana,
                        customer.department,
                        customer.position,
                        customer.tel,
                        customer.phone,
                        customer.email,
                        customer.memo,
                        this.formatGuisDepartmentNames(customer),
                    ];
                    return fields.some((value) => String(value || '').toLowerCase().includes(keyword));
                },
                resetCustomerFilters() {
                    this.customerSearchKeyword = '';
                },
                async loadUserDepartments() {
                    try {
                        const response = await axios.get('/api/index.php?model=department&method=listByUser');
                        this.userDepartments = response.data || [];
                    } catch (error) {
                        console.error('Error loading user departments:', error);
                        this.userDepartments = [];
                        showMessage('部署の読み込みに失敗しました。', true);
                    }
                },
                selectInitialDepartment() {
                    if (this.selectedDepartment) {
                        this.showDepartmentContent = true;
                        return;
                    }
                    let defaultDepartment = null;
                    try {
                        const savedDepartmentId = localStorage.getItem(CUSTOMER_SELECTED_DEPARTMENT_KEY);
                        if (savedDepartmentId !== null) {
                            defaultDepartment = this.departments.find((d) => String(d.id) === savedDepartmentId);
                        }
                    } catch (error) {
                        console.warn('Unable to restore selected customer department:', error);
                    }
                    if (!defaultDepartment && this.userDepartments.length > 0) {
                        const userDeptId = String(this.userDepartments[0].id);
                        defaultDepartment = this.departments.find((d) => String(d.id) === userDeptId);
                    }
                    if (!defaultDepartment && this.departments.length > 0) {
                        defaultDepartment = this.departments[0];
                    }
                    if (defaultDepartment) {
                        this.viewDepartment(defaultDepartment, { resetFilters: false });
                    }
                },
                viewDepartment(department, options = {}) {
                    if (!department || (department.id == null && !department.isOther)) {
                        return;
                    }
                    this.selectedDepartment = department;
                    this.showDepartmentContent = true;
                    try {
                        localStorage.setItem(CUSTOMER_SELECTED_DEPARTMENT_KEY, String(department.id));
                    } catch (error) {
                        console.warn('Unable to save selected customer department:', error);
                    }
                    if (options.resetFilters !== false) {
                        this.resetCustomerFilters();
                    }
                },

                async loadAllCustomers() {
                    const loadId = ++this.customerListLoadId;
                    try {
                        const response = await axios.get('/api/index.php?model=customer&method=list_customer&all=1&include_building_count=1&include_project_count=1');
                        if (loadId !== this.customerListLoadId) return false;
                        if (response.data.status == 'success' && Array.isArray(response.data.data)) {
                            this.allCustomers = response.data.data.map((customer) => this.normalizeCustomerRow({ ...customer }));
                            return true;
                        }
                        showMessage('担当者の読み込みに失敗しました。', true);
                    } catch (error) {
                        if (loadId !== this.customerListLoadId) return false;
                        console.error('Error loading customers:', error);
                        showMessage('担当者の読み込みに失敗しました。', true);
                    }
                    return false;
                },

                editCustomer(customer) {
                    this.editingCustomer = customer;
                    this.newCustomer = { ...customer };
                    this.$nextTick(() => {
                        $(this.$refs.guisDepartmentSelect).val(this.newCustomer.guis_department).trigger('change');
                    });
                    $('#customerModal').modal('show');
                },
                openNewCustomerModal() {
                    this.resetCustomerData();
                    if (this.selectedDepartment && this.selectedDepartment.id && !this.isOtherDepartment(this.selectedDepartment)) {
                        this.newCustomer.guis_department = [String(this.selectedDepartment.id)];
                    }
                    $('#customerModal').modal('show');
                    this.$nextTick(() => {
                        if (this.$refs.guisDepartmentSelect) {
                            $(this.$refs.guisDepartmentSelect).val(this.newCustomer.guis_department).trigger('change');
                        }
                    });
                },
                async deleteCustomer(customer) {
                    if (this.bulkDeleting) return;
                    const buildingCount = Number(customer.building_count || 0);
                    const projectCount = Number(customer.project_count || 0);
                    const references = `建物：${buildingCount}件／案件（直接参照）：${projectCount}件`;
                    if (buildingCount > 0 || projectCount > 0) {
                        showMessage(`この担当者は使用中のため削除できません。\n${references}`, true);
                        await this.loadAllCustomers();
                        return;
                    }
                    if (!confirm(`この担当者を削除してもよろしいですか？\n${references}`)) {
                        return;
                    }
                    try {
                        const response = await axios.post('/api/index.php?model=customer&method=delete_customer&id=' + customer.id);
                        if (response.data && response.data.status === 'success') {
                            // Apply the confirmed deletion immediately and discard any older list request.
                            this.customerListLoadId++;
                            this.allCustomers = this.allCustomers.filter((row) => String(row.id) !== String(customer.id));
                            this.selectedCustomerIds = this.selectedCustomerIds.filter((id) => String(id) !== String(customer.id));
                            if (this.lastEditCustomer && String(this.lastEditCustomer.id) === String(customer.id)) {
                                this.lastEditCustomer = null;
                            }
                            if (await this.loadAllCustomers()) {
                                showMessage('担当者を削除しました。');
                            }
                            return;
                        }

                        const message = response.data && response.data.message_code
                            ? response.data.message_code
                            : '担当者の削除に失敗しました。';
                        showMessage(message, true);
                        // API rechecks building and project references in case the list is stale.
                        await this.loadAllCustomers();
                    } catch (error) {
                        console.error('Error deleting customer:', error);
                        const message = error.response && error.response.data && error.response.data.message_code
                            ? error.response.data.message_code
                            : '担当者の削除に失敗しました。';
                        showMessage(message, true);
                    }
                },
                async deleteSelectedCustomers() {
                    if (this.bulkDeleting || this.selectedVisibleCustomers.length === 0) return;
                    // Snapshot only the selected rows in the current visible list, never hidden rows.
                    const selectedRows = this.selectedVisibleCustomers;
                    const ids = [...new Set(selectedRows.map((customer) => String(customer.id)))];
                    const buildingUsed = selectedRows.filter((customer) => Number(customer.building_count || 0) > 0).length;
                    const projectUsed = selectedRows.filter((customer) => Number(customer.project_count || 0) > 0).length;
                    if (!confirm(`選択した顧客${ids.length}件を削除しますか？\n建物で使用中の顧客：${buildingUsed}件／案件で直接使用中の顧客：${projectUsed}件\n使用中の顧客は削除できません。`)) return;

                    this.bulkDeleting = true;
                    let deletedCount = 0;
                    let blockedCount = 0;
                    let buildingBlockedCount = 0;
                    let projectBlockedCount = 0;
                    let failedCount = 0;
                    let failureMessage = '';
                    try {
                        // Each request has a server-side 100-ID limit; large selections are processed in chunks.
                        for (let offset = 0; offset < ids.length; offset += 100) {
                            const batch = ids.slice(offset, offset + 100);
                            const formData = new URLSearchParams({ ids: JSON.stringify(batch) });
                            try {
                                const response = await axios.post('/api/index.php?model=customer&method=bulk_delete_customers', formData);
                                const result = response.data;
                                if (!result || result.status !== 'success' || !Array.isArray(result.deleted_ids) || !Array.isArray(result.blocked)) {
                                    throw new Error(result && result.message_code || '一括削除に失敗しました。');
                                }
                                const batchIds = new Set(batch);
                                const deleted = new Set(result.deleted_ids.map(String).filter((id) => batchIds.has(id)));
                                const blocked = new Set(result.blocked.map((row) => String(row.id)).filter((id) => batchIds.has(id) && !deleted.has(id)));
                                const blockedRows = result.blocked.filter((row) => blocked.has(String(row.id)));
                                deletedCount += deleted.size;
                                blockedCount += blocked.size;
                                buildingBlockedCount += blockedRows.filter((row) => Number(row.building_count || 0) > 0).length;
                                projectBlockedCount += blockedRows.filter((row) => Number(row.project_count || 0) > 0).length;
                                failedCount += batch.length - deleted.size - blocked.size;
                                if (deleted.size > 0) {
                                    this.customerListLoadId++;
                                    this.allCustomers = this.allCustomers.filter((row) => !deleted.has(String(row.id)));
                                    this.selectedCustomerIds = this.selectedCustomerIds.filter((id) => !deleted.has(String(id)));
                                    if (this.lastEditCustomer && deleted.has(String(this.lastEditCustomer.id))) {
                                        this.lastEditCustomer = null;
                                    }
                                }
                            } catch (error) {
                                console.error('Error deleting selected customers:', error);
                                failedCount += ids.length - offset;
                                failureMessage = error.message || '';
                                // A network error may follow a successful server-side deletion. Stop and reload.
                                break;
                            }
                        }
                    } finally {
                        const refreshed = await this.loadAllCustomers();
                        this.bulkDeleting = false;
                        const summary = `削除：${deletedCount}件／使用中：${blockedCount}件／失敗・未確認：${failedCount}件`;
                        const referenceSummary = blockedCount > 0
                            ? `\n建物で使用中の顧客：${buildingBlockedCount}件／案件で直接使用中の顧客：${projectBlockedCount}件` : '';
                        showMessage(summary + referenceSummary + (failureMessage ? '\n' + failureMessage : '')
                            + (refreshed ? '' : '\n一覧の再読み込みに失敗しました。'), blockedCount + failedCount > 0 || !refreshed);
                    }
                },
                async saveCustomer() {
                    // Reset errors
                    this.customerErrors = { company_name: '', name: '', branch: '', guis_department: '' };
                    let hasError = false;
                    if (!this.newCustomer.company_name) {
                        this.customerErrors.company_name = '会社名は必須です。';
                        hasError = true;
                    }
                    if (!this.newCustomer.name) {
                        this.customerErrors.name = '担当者名は必須です。';
                        hasError = true;
                    }
                    if (!this.newCustomer.branch || this.newCustomer.branch.trim() === '') {
                        this.customerErrors.branch = '支店名は必須です。';
                        hasError = true;
                    }
                    if (!this.newCustomer.guis_department || this.newCustomer.guis_department.length === 0) {
                        this.customerErrors.guis_department = '自社担当部署名は必須です。';
                        hasError = true;
                    }
                    if (hasError) return;
                    if (!this.newCustomer.category_id) {
                        this.newCustomer.category_id = 2;
                    }
                    try {
                        const editingId = this.editingCustomer ? this.editingCustomer.id : null;
                        const submittedCustomer = { ...this.newCustomer, guis_department: [...this.newCustomer.guis_department] };
                        let response;
                        if (editingId != null) {
                            response = await axios.post('/api/index.php?model=customer&method=edit_customer&id=' + editingId, submittedCustomer,
                                {
                                    headers: {
                                        'Content-Type': 'application/x-www-form-urlencoded'
                                    }
                                }
                            );
                        } else {
                            response = await axios.post('/api/index.php?model=customer&method=add_customer', submittedCustomer, {
                                headers: {
                                    'Content-Type': 'application/x-www-form-urlencoded'
                                }
                            });
                        }
                        if (response.data.status == 'success') {
                            // Reflect the successful save before waiting for building synchronization or reloading.
                            this.customerListLoadId++;
                            const savedId = editingId != null ? editingId : response.data.id;
                            if (savedId != null) {
                                const previous = this.allCustomers.find((row) => String(row.id) === String(savedId));
                                const saved = this.normalizeCustomerRow({ building_count: 0, project_count: 0, ...previous, ...submittedCustomer, id: savedId });
                                this.allCustomers = previous
                                    ? this.allCustomers.map((row) => String(row.id) === String(savedId) ? saved : row)
                                    : [...this.allCustomers, saved];
                                this.lastEditCustomer = saved;
                            }
                            
                            // If editing customer, update all parent projects with the same customer_id
                            if (editingId != null) {
                                try {
                                    const formData = new URLSearchParams();
                                    formData.append('customer_id', editingId);
                                    formData.append('company_name', submittedCustomer.company_name);
                                    formData.append('branch_name', submittedCustomer.branch);
                                    formData.append('contact_name', submittedCustomer.name);
                                    
                                    console.log('Updating parent projects for customer:', {
                                        customer_id: editingId,
                                        company_name: submittedCustomer.company_name,
                                        branch_name: submittedCustomer.branch,
                                        contact_name: submittedCustomer.name
                                    });
                                    
                                    const updateResponse = await axios.post(`/api/index.php?model=parentproject&method=updateCustomerInfoForAllProjects`, formData, {
                                        headers: {
                                            'Content-Type': 'application/x-www-form-urlencoded'
                                        }
                                    });
                                    
                                    console.log('Parent projects update response:', updateResponse.data);
                                    
                                    if (updateResponse.data.status === 'success') {
                                        console.log(`Updated ${updateResponse.data.affected_rows} parent project(s)`);
                                    } else {
                                        console.error('Failed to update parent projects:', updateResponse.data.message);
                                    }
                                } catch (error) {
                                    console.error('Error updating parent projects:', error);
                                }
                            }
                            
                            if (this.selectedDepartment) {
                                this.showDepartmentContent = true;
                            }
                            this.resetCustomerData();
                            $('#customerModal').modal('hide');
                            if (await this.loadAllCustomers()) {
                                showMessage('担当者を保存しました。');
                            }
                        } else {
                            showMessage(response.data.message_code, true);
                            this.lastEditCustomer = null;
                        }
                    } catch (error) {
                        console.error('Error saving customer:', error);
                        showMessage('担当者の保存に失敗しました。', true);
                    }
                },
                resetCustomerData() {
                    this.editingCustomer = null;
                    this.newCustomer = {
                        company_name: '',
                        company_name_kana: '',
                        name: '',
                        name_kana: '',
                        branch: '',
                        position: '',
                        department: '',
                        title: '',
                        tel: '',
                        fax: '',
                        phone: '',
                        email: '',
                        zip: '',
                        address1: '',
                        address2: '',
                        memo: '',
                        category_id: 2,
                        status: 1,
                        guis_department: this.selectedDepartment && this.selectedDepartment.id && !this.isOtherDepartment(this.selectedDepartment)
                            ? [String(this.selectedDepartment.id)]
                            : [],
                    };
                },

                searchAddressCustomer() {
                    const postalCode = this.newCustomer.zip;
                    if (postalCode.length >= 7) {
                        const apiUrl = `https://zipcloud.ibsnet.co.jp/api/search?zipcode=${postalCode}`;
                        axios.get(apiUrl)
                            .then(response => {
                                if (response.data.results && response.data.results.length > 0) {
                                    const result = response.data.results[0];
                                    this.newCustomer.address1 = result.address1;
                                    this.newCustomer.address2 = result.address2;
                                } else {
                                    showMessage('郵便番号が見つかりません。', true);
                                }
                            })
                            .catch(error => {
                                console.error('Error searching address:', error);
                                showMessage('住所の検索に失敗しました。', true);
                            });
                    } else {
                        showMessage('郵便番号が正しくありません。1', true);  
                    }
                },
            },
            async mounted() {
                await Promise.all([
                    this.loadAllDepartments(),
                    this.loadAllCustomers(),
                    this.loadUserDepartments(),
                ]);
                this.selectInitialDepartment();
                // Initialize select2
                this.$nextTick(() => {
                    customerStickyHeader = setupCustomerStickyHeader();
                    const selectElement = $(this.$refs.guisDepartmentSelect);
                    selectElement.select2();
                    selectElement.on('change', (event) => {
                        const val = $(event.target).val();
                        this.newCustomer.guis_department = val ? val : [];
                    });
                });
            },
            updated() {
                if (customerStickyHeader) customerStickyHeader.refresh();
            },
            beforeUnmount() {
                if (customerStickyHeader) customerStickyHeader.cleanup();
                customerStickyHeader = null;
            }
        }).mount('#app');
    </script>
