# Import Excel 「プロジェクト管理システム 質疑一覧」 → dept 7 (省エネ)

**Nguồn:** `プロジェクト管理システム　質疑一覧 (1).xlsx`, sheet `システム移行依頼分 のコピー` (chọn theo tên; file có nhiều sheet) — header dòng 1–3, dữ liệu từ dòng 4 (111 dòng).
**Script:**
1. `python -I cli/export_excel_ikou_rows_json.py "<xlsx>" docs/import-ikou-rows.json`
2. `php cli/import_excel_ikou.php` (dry-run) → `--rows=4,5` chọn dòng Excel → `--apply` để ghi.

Khác lần trước (`plan-import-caily-excel-shoene.md`): vị trí cột thay đổi, có cột status, khách hàng chính + email/phone, task có hạn riêng.

## Quyết định đã chốt (2026-12-02)

| # | Nội dung |
|---|----------|
| 1 | **Luôn tạo project mới** (dept 7). Building theo `工事番号` **+ cùng 建物規模** (bỏ khoảng trắng, không phân biệt hoa thường; building có sẵn để trống 建物規模 cũng tính là trùng) và customer có sẵn → dùng lại, không tạo trùng, không ghi đè field building. Cùng 工事番号 nhưng khác 建物規模 → building mới (có cảnh báo). Ngoại lệ đã xác nhận: dòng 76 (`W2F3JS⏎施主宅メゾ`) = building 512 (W2F3J) — `$sameBuildingRows` trong script |
| 2 | Cột **A 担当者** → **manager** dự án (`project_members.role='manager'`), nhiều người. Khớp: alias → tên đầy đủ → họ (chỉ khi có đúng 1 user) |
| 3 | Task: dùng **既定タスク** của dept 7 (大東 4 task / 東建 3 task, không có 申請代行). 東建 có dữ liệu 申請代行 → thêm task 申請代行. **Không gán người** |
| 4 | Note của task (AI, AN, chữ ở AK/AL) → **`tasks.note`** của task tương ứng, không vào project_notes |
| 5 | Cột **B** → project_note label `入力注意点`, **区分 = 1 (入力注意点項目)**; các note khác 区分 = 2 (GUISメモ) |
| 7 | Sau khi tạo project: building **依頼・資料** thêm `省エネ` nếu chưa có (`ParentProject::ensureRequestTypeForDepartment`, giữ các 依頼 khác, có log) — cả building mới lẫn building có sẵn |
| 6 | Dòng không có 工事番号 → tạo building mới; nếu **お施主様名 đã tồn tại** thành building → **bỏ qua và báo** |

## Chạy lại an toàn

- Dòng đã có project do import tạo (cùng building, cùng tên, dept 7, `created_by = cli-import`) → `SKIP: already imported`. Bị ngắt giữa chừng thì chạy lại cả file.
- Một dòng lỗi → ghi `ERROR`, các dòng sau vẫn chạy.
- 2026-12-02 local: lần chạy đầu dừng ở dòng 90 (phone 2 số > 20 ký tự) sau khi import dòng 4–89 (project 7481–7566).

## Tìm khách hàng có sẵn (tránh trùng)

1. Cùng công ty + **cùng email** (N) — kể cả khác chi nhánh.
2. Cùng công ty + chi nhánh, **tên giống** (bỏ khoảng trắng).
3. Cùng công ty + chi nhánh, khách có sẵn **chỉ ghi họ** (「田中」 cho 「田中　規正」) và email trống hoặc giống → dùng, có cảnh báo.
4. Ngược lại: Excel chỉ ghi họ (「今泉」) và chi nhánh có đúng 1 tên đầy đủ cùng họ (「今泉　陸」) → dùng.

Chi nhánh so theo **dòng đầu** (「つくば⏎(名取へ移管予定)」 = 「つくば」).

## Gộp khách hàng trùng có sẵn (`cli/merge_duplicate_customers.php`, 2026-12-02)

- Trùng = cùng công ty và (cùng email + tên tương thích, cùng chi nhánh) / (cùng chi nhánh + cùng tên bỏ khoảng trắng) / (cùng chi nhánh + một bên chỉ ghi họ, họ đó chỉ có 1 tên đầy đủ). Email dùng chung nhưng khác người (皆川/塚崎, 森/法澤) → không gộp.
- Giữ bản ghi được tham chiếu nhiều nhất → không phải do import tạo → chi nhánh 1 dòng → id nhỏ. Bản ghi giữ lại nhận tên 「姓　名」 đầy đủ nhất, email/phone… còn trống, memo nối thêm.
- Chuyển `parent_projects.customer_id`, `projects.customer_id`, `parent_project_customers`; bản ghi xoá sao lưu ở `groupware_customer_merge_backup` (`merged_into`, `keeper_before`).
- DB local: 109 nhóm, xoá 138 → còn 2115 khách. Kế hoạch: `docs/customer-merge-plan.json`.
- Dry-run import sau khi gộp: 24 khớp email, 78 khớp tên, 3 khớp họ, **6 khách mới** (chỉ có người cùng họ ở chi nhánh khác, không email).

Nhiều ứng viên → ưu tiên khách đã gắn với building, rồi id nhỏ nhất. Không ghi đè tên; chỉ điền email/phone khi trống.

## Map cột

Bản 2026-12-02 (file `プロジェクト管理システム　質疑一覧.xlsx`): thêm **note6 ở AP**, note4→AQ, 注文書→AR, status→AS, 受注形態→AT. Script xuất kiểm tra tiêu đề dòng 3 từng cột và dừng nếu lệch. Số nguyên bị lưu dạng `7627.0` → đổi về `7627`.

| Excel | → CAILY |
|---|---|
| A 担当者 | project managers |
| B 入力注意点 | project_note 区分 1 (入力注意点項目), giữ định dạng, **không label** |
| C 会社名 | 東建→東建コーポレーション, 大東→大東建託株式会社 |
| D 支店名 | customer.branch / building.branch_name (trim) |
| E / F / AO / AQ / L / AP | note1 / note2 / note3 / note4 / note5 / **note6** → project_notes 区分 2 (GUISメモ), giữ định dạng, **không label** |
| G お施主様名 | building.project_name (mới), project.name |
| H 建物規模 | building.scale, project.building_size |
| I 建物種類/対応 | **chỉ** CF `建物種類/対応` (không ghi building.type1 種類1 / project.building_type) |
| J 面積確認 | CF `面積確認` |
| K 担当者名 | project_note `担当者名` khi khác M (thường có ghi chú) |
| M 主顧客 / N Email / O Phone | customer name / email / phone (customer có sẵn: chỉ điền email/phone nếu trống). N / O có nhiều giá trị (xuống dòng, phẩy, khoảng trắng…) → **chỉ ghi giá trị đầu tiên** (có cảnh báo); phone dài hơn 20 ký tự (varchar(20)) → bỏ, cảnh báo |
| P PJ No(旧) | CF `PJ No(旧)` |
| Q 住宅種類 | building.type2 (tách theo dòng / `+` → danh sách phẩy) |
| R 工事番号 | building.construction_number (khoá dùng lại building) |
| U 開始日 | project.start_date, task 計算書作成 start_date |
| X 計算書作成納期 | project.caily_nouki, task 計算書作成 due_date |
| Z/AA/AB 設備図 | CF `設備図` (GUIS/他社), `設備図【受領済み】`=1 khi 〇, `設備図【メモ】` |
| AC/AD/AE 意匠図 | tương tự `意匠図…` |
| AF 配置図 | 〇 hoặc ngày → `配置図`=受領済み (ngày → `配置図【メモ】`); chữ → `配置図【メモ】` |
| AJ + AI | task 計算確認: due_date + note |
| AM + AN (+AK/AL chữ) | task 申請代行: due_date + note |
| AR 注文書 | **không import** |
| AS status | 受付→draft, 見積→quotation, 資料待ち→waiting_documents, 進行中→in_progress, 一時停止→paused |
| AT 受注形態 | project.project_order_type |

Note giữ định dạng Excel theo từng đoạn chữ: màu chữ, **đậm**, *nghiêng*, gạch chân, **gạch ngang** (`text-decoration:line-through`), xuống dòng → `<br>`. Cả file chỉ có 1 đoạn gạch ngang: dòng 5 cột E.
Ô ngày `00:00:00` (công thức trên ô trống) = trống. Hạn lưu kèm giờ 18:00.
Hạn task (X / AJ / AM) **sớm hơn 開始日 → cộng 1 năm** (Excel ghép 月/日 với sai năm; chốt 2026-12-02).

## Dry-run toàn bộ (DB local, 2026-12-02)

- 111 dòng; 18 building có sẵn, 93 building mới; 12 customer mới; manager khớp 100%.
- Cảnh báo: dòng 4, 76, 82 — `申請代行納期` (AM) sớm hơn 開始日 (công thức Excel có thể sai năm: 2026-01-08 có lẽ là 2027-01-08).
- DB local không có project dept 7 nào → kiểm tra trùng với lần import trước phải chạy dry-run trên production.

## Đã import thử

- Dòng 4 → project 7477 (building 194 có sẵn, customer 2320 có sẵn, thêm làm customer phụ của building).
