# Trang chủ (dashboard) mới: thiết kế

Ngày 2026-12-15. Bố cục đã được duyệt theo ảnh mockup do Codex vẽ. Các mục ghi **(đề xuất)** là quyết định của Claude, chưa được duyệt riêng.

## Mục đích

Mở trang chủ là biết ngay hôm nay phải làm gì: task của mình, hạn sắp tới, ai nghỉ, đơn nào chờ duyệt. Trang hiện tại không có thông tin nào về dự án và task.

- **Không làm:** doanh thu, xếp hạng năng suất, kéo thả tùy biến, sửa dữ liệu ngay trên trang chủ.
- **Cần tránh:** trang đỏ khắp nơi vì số liệu toàn công ty; con số trên trang chủ khác với danh sách dự án.

## Bố cục

1. **Dải trên cùng:** lời chào, ngày, giờ 出社/退社, hai nút chấm công. Bỏ hình minh họa.
2. **3 ô số, ở đầu cột chính:** 自分のタスク, 期限超過タスク, 7日以内の納期案件. Hai ô về task ẩn khi không có task, ô 納期案件 ẩn khi không có dự án. Số đơn 承認待ち nằm ở tiêu đề khung 承認待ち. Chỉ 期限超過 dùng màu đỏ, và chỉ khi lớn hơn 0.
3. **Cột chính (khoảng 2/3):** 対応が必要なタスク (5 dòng, ẩn khi không có task), 直近の納期 (tất cả dự án trong 7 ngày, cuộn trong khung, ẩn khi không có), 部署の確認事項, 最近の申請 (chỉ hiện khi có đơn).
4. **Cột phụ (khoảng 1/3):** お知らせ, 承認待ち, 今後の予定 và CAILY休暇 (mỗi khung 7 ngày tới, nhóm theo ngày).
   User không có các mục dự án/task, hoặc cột chính không có khung danh sách nào: 今後の予定 và CAILY休暇 chuyển sang cột chính, nằm trên 勤怠統計.
5. **Cuối cột chính:** 勤怠統計, giữ nguyên chức năng và quyền xem.

Khác ảnh mockup: giữ menu và thanh trên cùng hiện có; không có checkbox ở dòng task; 今後の予定 và CAILY休暇 dùng lại lịch dạng danh sách (FullCalendar) như trang cũ, mỗi lần 7 ngày, bắt đầu từ hôm nay, không lùi về quá khứ. Tiêu đề không ghi khoảng ngày; nút ‹ chỉ hiện sau khi đã bấm ›.
最近の申請 không có trong ảnh, giữ lại theo yêu cầu.

Màn hình hẹp xếp thành một cột. Có dark mode, tiếng Nhật và tiếng Việt.

## Ai thấy gì

| | Nhân viên GUIS | Quản lý bộ phận | Admin | Partner (6) | CAILY (7) |
|---|---|---|---|---|---|
| Task, 納期 của mình | có* | có* | có* | có* | có* |
| 部署の確認事項 | – | bộ phận chính mình quản lý | bộ phận chính của mình | – | chỉ nếu là quản lý bộ phận |
| Chấm công, お知らせ | có | có | có | – | – |
| 最近の申請 | có | có | có | có | – |
| 承認待ち | nếu có quyền duyệt | nếu có quyền duyệt | có | nếu có quyền duyệt | – |
| Lịch, ngày nghỉ | có | có | có | có | có |

- \* Chỉ user có **bộ phận chính** (`user_department.is_guest = 0`), và chỉ tính dự án của các bộ phận chính đó. User không thuộc bộ phận nào, kể cả admin, không thấy các mục dự án/task.
- "Quản lý bộ phận" là `user_department.project_manager = 1` của **đúng bộ phận đó**. Không dùng `isCurrentUserDepartmentProjectManager()`, vì hàm này đúng với mọi bộ phận.
- Người không có quyền duyệt có thêm ô số 申請中 (đơn của mình đang chờ); CAILY thì không.

## Thời tiết

Khung 天気予報 ở cuối cột phụ: hiện tại, theo giờ đến hết hôm nay (tối thiểu 6 giờ), và 5 ngày. Trình duyệt xin quyền vị trí; user đồng ý thì dùng vị trí đó (làm tròn 0,1 độ, khoảng 10 km, không lưu theo user). Không được thì theo thành phố của 支店: 名古屋, 横浜, CAILY là ホーチミン. Chưa đặt 支店: nhóm 7 hoặc trình duyệt ở múi giờ Việt Nam xem ホーチミン, còn lại xem 名古屋. Nguồn MET Norway, máy chủ gọi và cache tối thiểu 30 phút dùng chung.

## Quy tắc tính

Khung 承認待ち chỉ tính đơn ở trạng thái 申請中 chỉ định chính user đó duyệt (kể cả admin và 総務), không gồm 承認済（総務対応待ち）. Không có đơn nào thì ẩn khung.

Máy chủ tính theo giờ Asia/Tokyo. Giá trị không có giờ (00:00) tính là hết ngày đó **(đề xuất)**.

- **Task của mình:** `assigned_to` là tôi; task chưa completed/cancelled; dự án không thuộc completed, cancelled, draft, paused, deleted.
- **対応が必要なタスク:** quá hạn trước, rồi theo hạn gần nhất, task không có hạn ở cuối.
- **期限超過 (ô số):** chỉ task của mình có `due_date` đã qua.
- **Kỳ hạn của dự án:** mốc đến trước trong CAILY納期, GUIS納期 và 期限日 (`end_date`); riêng bộ phận 省エネ chỉ dùng 期限日. User CAILY không có quyền `project_view_end_date` ở bộ phận đó chỉ dùng CAILY納期.
- CAILY納期 đã 納品済み thì bỏ qua, lấy mốc kế tiếp. GUIS納期 đã 納品済み hoặc dự án waiting_invoice thì không cảnh báo kỳ hạn.
- **直近の納期, 7日以内の納期案件:** dự án mà tôi là member/manager, có kỳ hạn trong 7 ngày tới.
- **納期超過案件:** dự án đang chạy đã qua kỳ hạn. Không còn trùng với nhãn 期限超過 ở danh sách dự án, vì danh sách dùng `end_date` cho user GUIS.
- **納期未設定:** dự án đang chạy chưa có kỳ hạn theo quy tắc trên.
- **未見積案件:** dự án chưa phát hành đủ báo giá (chưa làm hoặc đang soạn). **未請求案件:** đã báo giá xong nhưng chưa xuất đủ hóa đơn. Cả hai bỏ qua dự án đã hoàn thành, hủy, tạm dừng và 無償; chỉ người có quyền 業務担当 ở bộ phận chính (hoặc admin) thấy, kể cả khi không phải quản lý bộ phận.
- **未割当タスク:** task đang mở, chưa có người nhận, trong dự án đang chạy.

Bấm vào số ở 部署の確認事項 sẽ mở danh sách ngay trên trang, mỗi dòng có link sang dự án hoặc task **(đề xuất)**. Không dẫn sang danh sách dự án, vì bộ lọc quá hạn phía máy chủ ở đó dùng quy tắc khác nên số sẽ lệch.

## Cách làm

Đã cân nhắc ba bố cục:

- **Bàn làm việc (đã chọn):** nhìn một lần là thấy hết, hợp cả với người có ít task.
- **Tập trung vào dự án:** tốt cho quản lý, yếu cho việc cá nhân.
- **Tab 自分 / 部署:** gọn hơn nhưng giấu mất cảnh báo.

Kỹ thuật:

- Model mới `application/model/dashboard.php`, chỉ đọc. Một API trả các số và danh sách tối đa 5 dòng; một API trả danh sách chi tiết của 部署の確認事項, có phân trang và kiểm tra quyền theo bộ phận ở máy chủ.
- Không dùng lại `project.list` / `task.list`, vì trả về quá nhiều dữ liệu.
- `index.php` thay phần giao diện; thêm `assets/js/dashboard.js` và `assets/css/dashboard.css`. Giữ nguyên luồng chấm công và đồng bộ trong `top.js`, gồm các id `checkin`, `checkout`, `timecard-result`.
- Ngày nghỉ CAILY vẫn lấy qua `dayoff-events.js`.
- Mỗi khung tải độc lập. Khi lỗi thì báo lỗi và có nút thử lại, không hiện "không có dữ liệu".
- Bổ sung bản dịch vào `vi.json`, tăng `CACHE_VERSION`. Không đổi cấu trúc DB.

## Ngoài phạm vi

`project.getDashboardStats` trả tổng tiền toàn công ty mà không kiểm tra quyền xem doanh thu. Trang mới không dùng API này. Sửa nó là việc riêng.

## Kiểm tra

- Đối chiếu từng con số với câu SQL độc lập cho: nhân viên, quản lý bộ phận, admin, partner, CAILY.
- Gọi API chi tiết với bộ phận mình không quản lý phải bị từ chối.
- Xem trên trình duyệt: rộng 1440 và 375, sáng và tối, tiếng Nhật và tiếng Việt, không có lỗi console.
- Không bấm 出社/退社 trên tài khoản thật khi chưa được đồng ý.
