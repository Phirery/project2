# TODO Kiểm Thử Luồng Hoạt Động — Tasks 1 đến 10 (`eb22e9b` → `26d8baf`)

> **Mục tiêu:** Kiểm thử đầy đủ luồng tác nghiệp phòng khám Eden Health từ lúc bệnh nhân check-in đến khi hoàn tất điều trị, phát thuốc, thu ngân, xem cổng bệnh nhân và xuất báo cáo/audit quản trị — bao gồm cả **Happy Path**, **Edge Cases**, **Phân quyền RBAC (403)** và **Chống thao tác trùng (Idempotency)**.

---

## 0. Phạm Vi Commit & Môi Trường Đã Set Up Sẵn

### 0.1. Danh sách 10 commit trong phạm vi test

| Task | Commit | Nội dung chính |
|---|---|---|
| **Task 1** | `eb22e9b` | Chốt state machine lâm sàng (`clinical-state-contract.php`) & seed 17 dịch vụ CLS (`dichvu_can_lam_sang`) |
| **Task 2** | `5c40f4b` | Migration DB (`003`) cho RBAC nhân viên, sàng lọc điều dưỡng, chỉ định/kết quả/lịch sử/hàng đợi CLS, phiếu phát thuốc |
| **Task 3** | `d95ed04` | RBAC phía server (`staff-permission.php`), 8 nhóm quyền, 9 tài khoản nhân viên, sidebar theo quyền & `dashboard-nhanvien.html` |
| **Task 4** | `1b517af` | Trang điều dưỡng sàng lọc (`dieu-duong.html`), validation sinh hiệu, chuyển bác sĩ & hiển thị read-only cho bác sĩ |
| **Task 5** | `e3dcafd` | Bác sĩ tạo/sửa/hủy chỉ định CLS trong `ho-so-benh-an.html`, đẩy vào `hangdoi_dichvu` & chặn hoàn tất khi chưa duyệt |
| **Task 6** | `f2dfcca` | Màn hình CLS dùng chung (`can-lam-sang.html?nhom=...`) cho Xét nghiệm, CĐHA, Nội soi; đính kèm tệp & lịch sử kết quả |
| **Task 7** | `a34b6bd` | Bác sĩ xem/duyệt hoặc yêu cầu làm lại kết quả CLS, hoàn tất hồ sơ idempotent & lọc chỉ kết quả `Đã duyệt` cho bệnh nhân |
| **Task 8** | `801979a` | Tách kê đơn khỏi trừ kho (`update-record.php` không trừ tồn), trang dược sĩ `phat-thuoc.html`, phát đủ/1 phần/hủy & trừ tồn nguyên tử |
| **Task 9** | `ef54eea` | Trang thu ngân `thu-ngan.html`, hóa đơn tổng hợp (khám + CLS không hủy + thuốc thực phát), tiền mặt/VNPAY & chống thu trùng |
| **Task 10** | `26d8baf` | Cổng bệnh nhân (`ho-so-benh-an-ca-nhan.html`), thông báo theo mốc, báo cáo vận hành + nhật ký audit & xuất CSV (`thong-ke.html`) |

### 0.2. Dữ liệu đã được set up sẵn trong DB `datlichkham`

Script tự động [`tools/setup-clinical-test-data.php`](../tools/setup-clinical-test-data.php) đã kiểm tra toàn bộ schema/seed (17 dịch vụ CLS, 8 nhóm quyền, 8 quyền, 9 gán quyền nhân viên) và tạo sẵn **4 bộ dữ liệu test** cho ngày **`2026-12-01`** (đều gắn nhãn `[TEST_T1_T10]` để dọn sạch dễ dàng, không ảnh hưởng dữ liệu cũ):

| Dữ liệu mẫu | ID hiện tại (01/12/2026) | Chi tiết | Dùng cho kịch bản |
|---|---|---|---|
| **Ca #1 (Full E2E)** | `maLichKham = 133` | BN `bn1` (**Nguyễn Văn Anh**) → BS `bs1` (**Trần Văn Bảo**), 07:00–08:00, Gói thường `150,000đ`, trạng thái `Đã đặt` (**chưa check-in**) | Test trọn vẹn luồng **Happy Path** từ Check-in → Báo cáo Admin |
| **Ca #2 (Edge Cases)** | `maLichKham = 134`, `maHangDoi = 13` | BN `BN2026030400000061` (**Nguyễn Đạt**) → BS `bs1` (**Trần Văn Bảo**), 08:00–09:00, Gói cao cấp `250,000đ`, **đã check-in sẵn (STT 1)** | Test validation sinh hiệu, hủy/làm lại CLS, phát thuốc 1 phần, hủy đơn, thu ngân từng phần |
| **Ca #3 (Cross-Doctor)** | `maLichKham = 135`, `maHangDoi = 14` | BN `bn1` (**Nguyễn Văn Anh**) → BS `BS20251121022` (**Nguyễn Hoàng Anh**), 13:00–14:00, **đã check-in sẵn (STT 1)** | Test bác sĩ thứ 2 & kiểm tra **403 chéo bác sĩ** |
| **Thuốc tồn kho thấp** | `maThuoc = 308` | **`[TEST] Thuoc Ton Thap 100mg`** — `soLuongTon = 5`, `nguongCanhBao = 10`, giá `10,000đ / Viên` | Test vượt tồn / phát 1 phần (Task 8) & cảnh báo thuốc sắp hết trong báo cáo (Task 10) |

> **Lệnh reset / tạo lại dữ liệu test cho bất kỳ ngày nào** (chạy khi muốn test lại từ đầu hoặc test vào ngày hôm sau):
> ```powershell
> # Tạo mới (tự xóa bộ test [TEST_T1_T10] cũ và seed lại cho ngày hôm nay)
> C:\xampp\php\php.exe c:\xampp\htdocs\DO_AN\tools\setup-clinical-test-data.php
>
> # Seed cho một ngày cụ thể
> C:\xampp\php\php.exe c:\xampp\htdocs\DO_AN\tools\setup-clinical-test-data.php --date=2026-12-02
>
> # Dọn sạch hoàn toàn dữ liệu test sau khi test xong
> C:\xampp\php\php.exe c:\xampp\htdocs\DO_AN\tools\setup-clinical-test-data.php --clean
> ```

### 0.3. Khởi động trước khi test

- [ ] Mở **XAMPP Control Panel** → bấm **Start** cho **Apache** (cổng `80`) và **MySQL** (cổng `3306`).
- [ ] Truy cập trang đăng nhập tại: `http://localhost/DO_AN/src/login.html` *(hoặc qua VS Code Live Server `http://localhost:5500/src/login.html`)*.
- [ ] **Mẹo test nhanh đỡ phải đăng xuất nhiều lần:**
  - Cửa sổ thường: đăng nhập **Nhân viên** (`nhanvien_demo` để chạy nhanh toàn bộ các quầy, hoặc từng tài khoản chuyên môn khi test RBAC).
  - Cửa sổ Ẩn danh (Incognito / Profile 2): đăng nhập **Bác sĩ** (`nguoidung2`).
  - Trình duyệt khác / Profile 3: đăng nhập **Bệnh nhân** (`nguoidung1`) hoặc **Admin** (`nguoidung3`).

---

## 1. Bảng Tài Khoản Test (Mật khẩu chung: `123456`)

| Vai trò / Chuyên môn | Tài khoản (`tenDangNhap`) | Mật khẩu | Mã NV / BS / BN | Trang chính sau đăng nhập |
|---|---|---|---|---|
| **Lễ tân / Tiếp nhận** | `nhanvien1` | `123456` | `NV2026001` | `dashboard-nhanvien.html` → `check-in.html` |
| **Điều dưỡng** | `dieuduong1` | `123456` | `NV_DD_001` | `dashboard-nhanvien.html` → `dieu-duong.html` |
| **KTV Xét nghiệm** | `xetnghiem1` | `123456` | `NV_XN_001` | `can-lam-sang.html?nhom=xet-nghiem` |
| **KTV CĐHA (X-quang/Siêu âm)** | `cdha1` | `123456` | `NV_CDHA_001` | `can-lam-sang.html?nhom=chan-doan-hinh-anh` |
| **KTV Nội soi** | `noisoi1` | `123456` | `NV_NS_001` | `can-lam-sang.html?nhom=noi-soi` |
| **Dược sĩ** | `duocsi1` | `123456` | `NV_DS_001` | `phat-thuoc.html` |
| **Thu ngân** | `thungan1` | `123456` | `NV_TN_001` | `thu-ngan.html` |
| **Nhân viên tổng hợp (Demo)** | `nhanvien_demo` | `123456` | `NV_DEMO_001` | `dashboard-nhanvien.html` (đủ 8 quyền tác nghiệp, không có quyền Admin) |
| **Bác sĩ 1 (chính)** | `nguoidung2` | `123456` | `bs1` (Trần Văn Bảo) | `dashboard-doctor.html` / `ho-so-benh-an.html` |
| **Bác sĩ 2 (test 403 chéo)** | `nguyenhoanganh` | `123456` | `BS20251121022` | `dashboard-doctor.html` / `ho-so-benh-an.html` |
| **Bệnh nhân 1 (Ca #1, #3)** | `nguoidung1` | `123456` | `bn1` (Nguyễn Văn Anh) | `ho-so-benh-an-ca-nhan.html` |
| **Bệnh nhân 2 (Ca #2, 403 chéo)** | `benhnhan3` | `123456` | `BN2026030400000061` | `ho-so-benh-an-ca-nhan.html` |
| **Quản trị viên (Admin)** | `nguoidung3` | `123456` | `quantri` | `dashboard-admin.html` → `thong-ke.html` |

---

## 2. TODO Luồng Chạy Xuyên Suốt — Happy Path End-to-End (Dùng Ca #1)

> Thực hiện tuần tự từ **Bước 1 → Bước 9** trên **Ca #1** (`Nguyễn Văn Anh` → BS `Trần Văn Bảo`, `maLichKham = 133`).

### Bước 1 — Tiếp nhận & Check-in (`nhanvien1` hoặc `nhanvien_demo`)
- [x] Đăng nhập `nhanvien1` / `123456` → vào `dashboard-nhanvien.html`.
- [x] Kiểm tra KPI "Chờ check-in hôm nay" hiển thị `>= 1`, sidebar chỉ hiện **Dashboard** và **Tiếp nhận bệnh nhân**.
- [x] Mở `check-in.html` → trong danh sách lịch hẹn hôm nay thấy **Nguyễn Văn Anh** (`07:00 - 08:00`, BS Trần Văn Bảo).
- [x] Bấm **Check-in** cho Ca #1.
- [x] **Kỳ vọng:** Tạo dòng mới trong `hangdoikham` (`trangThai = 'Đang chờ'`), cấp số thứ tự tiếp theo (`STT = 2` do Ca #2 đang là `STT = 1`), bệnh nhân biến mất khỏi danh sách "chưa check-in".

### Bước 2 — Điều dưỡng sàng lọc trước khám (`dieuduong1`)
- [x] Đăng nhập `dieuduong1` / `123456` → mở `dieu-duong.html`.
- [x] Kiểm tra tab **Chờ sàng lọc** hiển thị cả **Ca #2 (Nguyễn Đạt)** và **Ca #1 (Nguyễn Văn Anh)**.
- [x] Chọn **Nguyễn Văn Anh (Ca #1)** và nhập sinh hiệu hợp lệ:
  - Mạch: `78` · Huyết áp: `120` / `80` · Nhiệt độ: `36.8` · SpO2: `99` · Nhịp thở: `18` · Cân nặng: `65` · Chiều cao: `170`
  - Dị ứng: `Dị ứng Penicillin`
  - Cảnh báo lâm sàng: `Tiền sử đau dạ dày`
  - Ghi chú: `Bệnh nhân tỉnh táo, tiếp xúc tốt`
- [x] Bấm **Lưu tạm** trước → **Kỳ vọng:** trạng thái chuyển `Đã sàng lọc`, KPI "Đã lưu tạm" tăng 1, bệnh nhân vẫn nằm ở tab Chờ sàng lọc.
- [ ] Bấm **Chuyển bác sĩ** → **Kỳ vọng:** trạng thái chuyển `Đã chuyển bác sĩ`, bệnh nhân rời tab Chờ sàng lọc sang tab **Đã chuyển bác sĩ**, có đủ tên điều dưỡng (`Trần Thị Điều Dưỡng`) và thời điểm chuyển.

### Bước 3 — Bác sĩ khám, xem sàng lọc & ra chỉ định CLS (`nguoidung2`)
- [x] Đăng nhập `nguoidung2` / `123456` → mở `dashboard-doctor.html` và `ho-so-benh-an.html`.
- [x] Gọi khám / tạo hồ sơ bệnh án cho **Nguyễn Văn Anh (Ca #1)**.
- [x] **Kỳ vọng (Task 4):** Khối **Phiếu sàng lọc điều dưỡng (chỉ đọc)** hiển thị đầy đủ mạch `78`, HA `120/80`, nhiệt độ `36.8`, SpO2 `99`, dị ứng `Dị ứng Penicillin`, cảnh báo `Tiền sử đau dạ dày` và bác sĩ **không sửa được** các ô này.
- [x] Trong phần **Chỉ định cận lâm sàng**, chọn đủ 3 nhóm dịch vụ (đều để `Bắt buộc = có`):
  1. Xét nghiệm: **Tổng phân tích tế bào máu ngoại vi (`XN_CTM`)** — `90,000đ`
  2. Chẩn đoán hình ảnh: **Chụp X-quang ngực thẳng (`CDHA_XQ_NGUC`)** — `150,000đ`
  3. Nội soi: **Nội soi Tai - Mũi - Họng ống mềm (`NS_TMH`)** — `250,000đ`
- [x] Nhập ghi chú lâm sàng (vd: `Kiểm tra tổng quát, loại trừ viêm phổi và viêm họng`) → bấm **Tạo chỉ định**.
- [x] **Kỳ vọng (Task 5):**
  - 3 chỉ định xuất hiện ngay trong hồ sơ ở trạng thái `Đang chờ`.
  - Trạng thái quy trình hồ sơ (`trangThaiQuyTrinh`) tự chuyển sang **`Chờ thực hiện CLS`**.
  - Thử nhập chẩn đoán + điều trị rồi bấm **Hoàn tất hồ sơ** ngay lúc này → **phải bị chặn (`422`)** với thông báo còn chỉ định CLS chưa có kết quả duyệt!

### Bước 4 — 3 Bộ phận Cận lâm sàng thực hiện & trả kết quả (`xetnghiem1`, `cdha1`, `noisoi1`)
- [ ] **4A. Xét nghiệm (`xetnghiem1` → `can-lam-sang.html?nhom=xet-nghiem`):**
  - [x] Thấy duy nhất chỉ định `XN_CTM` của Nguyễn Văn Anh (không thấy X-quang hay Nội soi).
  - [x] Bấm **Tiếp nhận / Bắt đầu thực hiện** (`Đang chờ` → `Đang thực hiện`).
  - [x] Nhập một vài chỉ số mẫu (WBC, RBC, HGB...), bấm **Lưu nháp** → kiểm tra tải lại trang dữ liệu nháp vẫn còn.
  - [x] Nhập Kết luận: `Công thức máu trong giới hạn bình thường`, Nhận xét: `Không tăng bạch cầu` → bấm **Trả kết quả** (`Chờ duyệt`).
- [x] **4B. Chẩn đoán hình ảnh (`cdha1` → `can-lam-sang.html?nhom=chan-doan-hinh-anh`):**
  - [x] Thấy duy nhất chỉ định `CDHA_XQ_NGUC`.
  - [x] Bấm **Bắt đầu thực hiện**.
  - [x] Thêm 1 liên kết tệp đính kèm hợp lệ (vd URL: `https://res.cloudinary.com/demo/image/upload/sample.jpg`, tiêu đề: `Phim X-quang ngực thẳng`).
  - [x] Nhập Kết luận: `Hình ảnh tim phổi bình thường, không thấy tổn thương nhu mô` → bấm **Trả kết quả**.
- [x] **4C. Nội soi (`noisoi1` → `can-lam-sang.html?nhom=noi-soi`):**
  - [x] Thấy duy nhất chỉ định `NS_TMH`.
  - [x] Bấm **Bắt đầu thực hiện** → nhập Kết luận: `Niêm mạc họng sung huyết nhẹ, không có khối bất thường` → bấm **Trả kết quả**.
- [x] **Kiểm tra chặn rò rỉ trước khi duyệt (Task 7):** Mở tab Bệnh nhân (`nguoidung1`) → `ho-so-benh-an-ca-nhan.html` → **Kỳ vọng:** Hồ sơ Ca #1 và 3 kết quả CLS vừa trả **CHƯA được hiển thị** cho bệnh nhân!

### Bước 5 — Bác sĩ duyệt kết quả CLS, kê đơn & hoàn tất hồ sơ (`nguoidung2`)
- [x] Quay lại `ho-so-benh-an.html` của `nguoidung2` → mở hồ sơ Ca #1.
- [x] **Kỳ vọng:** Trạng thái hồ sơ đã tự động chuyển sang **`Chờ bác sĩ kết luận`**. Cạnh mỗi chỉ định hiển thị đầy đủ kết luận, tác giả KTV, thời điểm trả và link ảnh đính kèm X-quang.
- [x] Bấm **Duyệt kết quả** cho cả 3 chỉ định (`XN_CTM`, `CDHA_XQ_NGUC`, `NS_TMH`) → cả 3 chuyển sang **`Đã duyệt`**.
- [x] Ghi lại số lượng tồn kho hiện tại của **`Paracetamol 500mg`** (`maThuoc = 1`, ban đầu `500`) và **`[TEST] Thuoc Ton Thap 100mg`** (`maThuoc = 308`, ban đầu `5`).
- [x] Kê đơn thuốc gồm 2 dòng:
  1. `Paracetamol 500mg` — số lượng: `10`, liều dùng: `Uống 1 viên khi sốt > 38.5 độ, cách nhau 6 giờ`
  2. `[TEST] Thuoc Ton Thap 100mg` — số lượng: `2`, liều dùng: `Uống 1 viên/ngày sau ăn sáng` *(chỉ kê 2 để chừa lại 3 viên cho Ca #2 test phát 1 phần!)*
- [x] Nhập Chẩn đoán: `Viêm họng cấp nhẹ`, Điều trị: `Hạ sốt, súc họng nước muối, nghỉ ngơi`, Lời dặn: `Tái khám sau 5 ngày nếu không đỡ`.
- [x] Bấm **Hoàn tất hồ sơ**.
- [x] **Kỳ vọng (Task 7 & 8):**
  - Hồ sơ chuyển thành `Hoàn tất` / `Đã hoàn thành`, lịch khám `lichkham.trangThai = 'Hoàn thành'`, `hangdoikham.trangThai = 'Hoàn thành'`.
  - **QUAN TRỌNG:** Kiểm tra tồn kho thuốc (ở `phat-thuoc.html` hoặc phpMyAdmin bảng `thuoc`): **`Paracetamol 500mg` vẫn còn nguyên `500`**, **`[TEST] Thuoc Ton Thap 100mg` vẫn còn nguyên `5`** — tuyệt đối **KHÔNG** bị trừ kho khi bác sĩ hoàn tất!

### Bước 6 — Dược sĩ phát thuốc & trừ tồn nguyên tử (`duocsi1`)
- [x] Đăng nhập `duocsi1` / `123456` → mở `phat-thuoc.html`.
- [x] Tab **Chờ phát** xuất hiện đơn thuốc của **Nguyễn Văn Anh (Ca #1)** ở trạng thái `Chờ phát`.
- [x] Mở đơn → đối chiếu số lượng kê (`10` Paracetamol + `2` Thuốc tồn thấp) và tồn kho hiện có (`500` và `5`).
- [x] Nhập hướng dẫn sử dụng bổ sung (vd: `Uống nhiều nước ấm`) → bấm **Xác nhận phát thuốc** (phát đủ 100%).
- [x] **Kỳ vọng (Task 8):**
  - Đơn chuyển sang tab **Đã phát đủ** (`trangThaiPhat = 'Đã phát đủ'`).
  - Sinh mã phiếu phát thuốc (`phieu_phat_thuoc`), có thể xem/in hướng dẫn dùng thuốc.
  - Tồn kho giảm chính xác: `Paracetamol 500mg` giảm `10` (còn `490`), `[TEST] Thuoc Ton Thap 100mg` giảm `2` (còn `3`).
  - Có bản ghi lịch sử biến động trong `medicine_stock_log`.

### Bước 7 — Thu ngân tổng hợp & thanh toán hóa đơn (`thungan1`)
- [x] Đăng nhập `thungan1` / `123456` → mở `thu-ngan.html`.
- [ ] Tab **Chưa thanh toán** hiển thị lượt khám **Ca #1 (Nguyễn Văn Anh)**.
- [x] Mở chi tiết hóa đơn → kiểm tra đủ **3 nhóm chi phí** và tổng tiền chính xác:
  - Phí khám (`Gói khám thường`): `150,000đ`
  - 3 dịch vụ CLS đã thực hiện: `90,000 + 150,000 + 250,000 = 490,000đ`
  - Thuốc đã phát: `(10 × 1,500) + (2 × 10,000) = 35,000đ`
  - **Tổng cộng dự kiến:** `675,000đ`
- [x] Chọn phương thức **Tiền mặt (`TienMat`)** → bấm **Xác nhận thu tiền**.
- [x] **Kỳ vọng (Task 9):**
  - Lượt khám chuyển sang trạng thái **Đã thanh toán**, hiển thị nút **In / Xem hóa đơn**.
  - Các khoản mục đã thanh toán bị khóa, không thể chọn thanh toán lại lần 2.

### Bước 8 — Cổng bệnh nhân xem hồ sơ & thông báo (`nguoidung1`)
- [x] Đăng nhập `nguoidung1` / `123456` → mở `ho-so-benh-an-ca-nhan.html`.
- [x] Kiểm tra biểu tượng/mục **Thông báo**: thấy thông báo các mốc quan trọng (kết quả CLS đã duyệt, đơn thuốc đã phát, hóa đơn đã thanh toán).
- [x] Mở chi tiết hồ sơ Ca #1:
  - [x] Hiển thị chẩn đoán, điều trị, lời dặn bác sĩ.
  - [x] Hiển thị đủ **3 kết quả CLS đã duyệt** kèm tên KTV thực hiện, tên bác sĩ duyệt và link ảnh X-quang.
  - [x] Hiển thị đơn thuốc với trạng thái **`Đã phát đủ`**.
  - [x] Hiển thị tóm tắt hóa đơn tổng hợp **`675,000đ` — Đã thanh toán**.

### Bước 9 — Báo cáo vận hành, Audit Log & Xuất CSV (`nguoidung3` — Admin)
- [x] Đăng nhập `nguoidung3` / `123456` → mở `thong-ke.html`.
- [x] Kéo tới phần **Báo cáo vận hành & Nhật ký Audit** (chọn khoảng ngày bao gồm hôm nay `2026-12-01`).
- [x] **Kỳ vọng (Task 10):**
  - Bảng theo ngày hiển thị đúng: số lượt check-in (`>= 3`), số lượt CLS (`>= 3`), thời gian chờ khám/CLS TB, số phiếu phát thuốc (`>= 1`), doanh thu thu ngân (`>= 675,000đ`).
  - Danh sách **Thuốc chạm ngưỡng tồn kho** hiển thị **`[TEST] Thuoc Ton Thap 100mg`** (tồn hiện tại `3 <= ngưỡng 10`).
  - **Nhật ký Audit** liệt kê rõ người thao tác + thời điểm cho các sự kiện sàng lọc điều dưỡng, duyệt CLS, phát thuốc và thu ngân.
- [x] Bấm **Xuất CSV báo cáo vận hành** → mở file `.csv` tải về bằng Excel/Notepad → không lỗi font tiếng Việt (UTF-8 BOM), số liệu khớp 100% với màn hình.

---

## 3. TODO Kiểm Thử Chi Tiết Từng Task — Edge Cases, Bảo Mật & Idempotency (Dùng Ca #2 & Ca #3)

### Task 1 & Task 2 — State Machine, Catalog CLS & CSDL
- [ ] Mở popup tạo chỉ định ở `ho-so-benh-an.html` → kiểm tra danh sách dịch vụ chỉ hiển thị **16 dịch vụ đang hoạt động** (`isActive = 1`); dịch vụ ngừng dùng **`XN_LEGACY_RAPID`** (`isActive = 0`) **không xuất hiện** để bác sĩ chọn.
- [ ] Kiểm tra trong phpMyAdmin bảng `nguoidung`: toàn bộ 9 nhân viên vẫn dùng `vaiTro = 'nhanvien'`, phân quyền nằm ở `nhanvien_nhom_quyen` / `nhanvien_gan_nhom_quyen`.

### Task 3 — RBAC Nhân Viên, Sidebar Theo Quyền & Chế Độ Demo
- [ ] Đăng nhập lần lượt `nhanvien1`, `dieuduong1`, `xetnghiem1`, `duocsi1`, `thungan1`:
  - [ ] Sidebar chỉ hiển thị đúng các module được cấp quyền, trạng thái active sáng đúng trang đang đứng.
- [ ] **Test chặn truy cập trái phép (403):**
  - [ ] Đang đăng nhập `xetnghiem1`, gõ trực tiếp URL `http://localhost/DO_AN/src/phat-thuoc.html` và `http://localhost/DO_AN/src/can-lam-sang.html?nhom=noi-soi` → UI báo không có quyền / chuyển hướng, Network tab trả **HTTP 403** cho API tương ứng.
  - [ ] Đang đăng nhập `duocsi1`, gọi thử `src/api/staff/get-billing-queue.php` → phải trả **HTTP 403**.
- [ ] **Test tài khoản Demo (`nhanvien_demo` / `123456`):**
  - [ ] Sidebar hiển thị đủ toàn bộ 8 mục tác nghiệp (Dashboard, Tiếp nhận, Điều dưỡng, Xét nghiệm, CĐHA, Nội soi, Phát thuốc, Thu ngân) và có banner/nhãn **Chế độ Demo**.
  - [ ] Truy cập thử `http://localhost/DO_AN/src/dashboard-admin.html` hoặc gọi `src/api/admin/operational-report.php` → phải bị từ chối (**403**), chứng minh tài khoản Demo **không** có quyền quản trị.

### Task 4 — Điều Dưỡng Sàng Lọc: Validation & Responsive (Dùng Ca #2)
- [ ] Đăng nhập `dieuduong1` → mở `dieu-duong.html` → chọn **Nguyễn Đạt (Ca #2)**.
- [ ] **Test Validation lỗi (phải trả `422` và hiện thông báo rõ trường lỗi):**
  - [ ] Bấm lưu khi **để trống tất cả** các ô → báo lỗi yêu cầu nhập ít nhất 1 chỉ số hoặc ghi chú.
  - [ ] Chỉ nhập Huyết áp tâm thu `120`, bỏ trống tâm trương → báo lỗi thiếu tâm trương.
  - [ ] Nhập Huyết áp tâm thu `90`, tâm trương `100` (`tâm thu <= tâm trương`) → báo lỗi logic huyết áp.
  - [ ] Nhập Nhiệt độ `45` (vượt khoảng `34.0–42.5`) hoặc SpO2 `120` (vượt `50–100`) hoặc Mạch `20` (dưới `30`) → báo lỗi vượt ngưỡng.
- [ ] **Test Responsive:** Mở DevTools → chuyển qua chế độ Mobile (`375×812`) và Desktop (`1440×900`) → bố cục thẻ/form/nút bấm không bị tràn ngang, đọc rõ chữ.
- [ ] Nhập lại sinh hiệu hợp lệ cho Ca #2 → bấm **Chuyển bác sĩ**.
- [ ] Kiểm tra không thể sàng lọc/chuyển lại Ca #2 thêm lần nữa (nếu gọi lại API phải trả **409**).

### Task 5 — Bác Sĩ Chỉ Định CLS: Sửa, Hủy & Phân Quyền Chéo (Dùng Ca #2 & Ca #3)
- [ ] Đăng nhập `nguoidung2` (`bs1`) → mở hồ sơ **Ca #2 (Nguyễn Đạt)**.
- [ ] Tạo 2 chỉ định: `XN_SHM_CO_BAN` (`180,000đ`, bắt buộc) và `CDHA_SA_BUNG` (`200,000đ`, bắt buộc).
- [ ] **Test sửa chỉ định trước khi thực hiện (`update-order.php`):** Đổi độ ưu tiên của `XN_SHM_CO_BAN` từ `Bình thường` → `Khẩn`, cập nhật ghi chú → lưu thành công.
- [ ] **Test hủy chỉ định (`cancel-order.php`):**
  - [ ] Bấm hủy `CDHA_SA_BUNG` nhưng để trống lý do → phải báo lỗi yêu cầu nhập lý do hủy.
  - [ ] Nhập lý do `Bệnh nhân mới siêu âm tuần trước` → xác nhận hủy → trạng thái chuyển `Hủy`.
  - [ ] Mở `can-lam-sang.html?nhom=chan-doan-hinh-anh` (`cdha1`) → xác nhận `CDHA_SA_BUNG` **không còn** trong hàng đợi hoạt động (và không thể nhập kết quả cho chỉ định đã hủy).
- [ ] **Test 403 chéo bác sĩ (dùng Ca #3):**
  - [ ] Đăng nhập `nguyenhoanganh` (`BS20251121022`) → mở hồ sơ Ca #3 bình thường.
  - [ ] Dùng DevTools Console của `nguyenhoanganh` gọi `create-order.php` hoặc `cancel-order.php` với `maHoSo` của Ca #2 (thuộc `bs1`) → phải trả **HTTP 403** (`Chỉ bác sĩ phụ trách hồ sơ này...`).

### Task 6 & Task 7 — Làm Lại Kết Quả CLS, Lịch Sử Phiên Bản, Validate Đính Kèm & Hoàn Tất Idempotent (Dùng Ca #2)
- [ ] Đăng nhập `xetnghiem1` → `can-lam-sang.html?nhom=xet-nghiem` → thấy `XN_SHM_CO_BAN` (ưu tiên **Khẩn**) của Nguyễn Đạt (Ca #2).
- [ ] **Test hàng đợi Bỏ lỡ → Gọi lại:** Bấm đánh dấu `Bỏ lỡ` → sau đó bấm đưa lại về `Đang chờ` → rồi bấm **Bắt đầu thực hiện**.
- [ ] **Test validation trả kết quả (`422`):**
  - [ ] Để trống ô **Kết luận** và bấm Trả kết quả → báo lỗi `422`.
  - [ ] Thử thêm tệp đính kèm với URL không hợp lệ (vd: `ftp://invalid.test/a.jpg` hoặc `javascript:alert(1)`) → báo lỗi `422`.
  - [ ] Thử thêm quá 5 tệp đính kèm → báo lỗi `422`.
- [ ] Nhập Kết luận v1: `Glucose hơi cao (nháp v1)` → bấm **Trả kết quả**.
- [ ] **Test Yêu cầu làm lại (`redo`):**
  - [ ] Quay lại `nguoidung2` (`bs1`) → mở hồ sơ Ca #2 → bấm **Yêu cầu làm lại** trên `XN_SHM_CO_BAN`.
  - [ ] Để trống lý do → báo lỗi `422`. Nhập lý do `Cần ghi rõ chỉ số AST, ALT cụ thể` → xác nhận.
  - [ ] **Kỳ vọng:** Kết quả chuyển `Yêu cầu làm lại`, chỉ định quay về `Đang thực hiện`.
- [ ] Quay lại `xetnghiem1` → thấy ca yêu cầu làm lại kèm lý do của bác sĩ → cập nhật kết luận v2: `Glucose 6.1 mmol/L, AST 28 U/L, ALT 31 U/L` → trả kết quả lại.
- [ ] Kiểm tra **Lịch sử kết quả** (`get-paraclinical-result-history.php` / nút xem lịch sử) → thấy đầy đủ cả lịch sử tạo v1, yêu cầu làm lại và cập nhật v2!
- [ ] Bác sĩ `nguoidung2` bấm **Duyệt** kết quả v2.
- [ ] Kê đơn thuốc cho Ca #2 gồm:
  - **`[TEST] Thuoc Ton Thap 100mg`** — số lượng kê: **`10`** *(trong khi tồn hiện tại chỉ còn `3` sau Ca #1!)*
  - **`Amoxicillin 500mg`** (`maThuoc = 7`) — số lượng kê: **`6`**
- [ ] Hoàn tất hồ sơ Ca #2.
- [ ] **Test Idempotent Complete:** Bấm/gọi lại `update-record.php` (action `complete`) cho đúng `maHoSo` của Ca #2 thêm 1 lần nữa → không tạo thông báo/email lặp và không gây lỗi trạng thái.

### Task 8 — Dược Sĩ: Vượt Tồn, Phát Một Phần, Hủy Đơn & Idempotent Retry (Dùng Ca #2 & Ca #3)
- [ ] Đăng nhập `duocsi1` → `phat-thuoc.html` → mở đơn **Ca #2 (Nguyễn Đạt)**.
- [ ] **Test chặn vượt tồn kho:**
  - [ ] Nhập số lượng phát cho `[TEST] Thuoc Ton Thap 100mg` = `10` (trong khi tồn chỉ còn `3`) → bấm phát → **phải bị chặn (`422`)**, tồn kho không bao giờ âm!
- [ ] **Test phát một phần (`Đã phát một phần`):**
  - [ ] Nhập số lượng phát lần 1: `[TEST] Thuoc Ton Thap 100mg` = **`2`** (còn lại `8` chưa phát), `Amoxicillin 500mg` = **`6`** (đủ).
  - [ ] Bấm xác nhận phát → **Kỳ vọng:** Trạng thái đơn chuyển **`Đã phát một phần`**, tồn `[TEST] Thuoc Ton Thap` giảm từ `3` → `1`, `Amoxicillin` giảm `6`. Đơn vẫn ở tab Chờ phát để phát tiếp phần còn lại.
  - [ ] Thử bấm **Hủy đơn** trên đơn Ca #2 đã phát 1 phần → **phải bị chặn (`409`)**.
- [ ] **Test phát tiếp phần còn lại:** Phát thêm `1` viên `[TEST] Thuoc Ton Thap 100mg` → tồn về đúng `0`, tổng đã phát của dòng đó là `3/10`.
- [ ] **Test Idempotency (`clientRequestId`):** Xem snippet mục **4.1** bên dưới — gửi 2 request `dispense-prescription.php` có **cùng `clientRequestId`** → request 2 trả về `idempotentReplay: true` và **KHÔNG trừ tồn kho lần 2**.
- [ ] **Test Hủy đơn chưa phát (`cancel-dispensing.php`):**
  - [ ] Hoàn tất nhanh Ca #3 (bác sĩ `nguyenhoanganh` kê 1 thuốc bất kỳ, không cần CLS) → đơn Ca #3 vào hàng đợi `Chờ phát`.
  - [ ] Tại `phat-thuoc.html`, bấm **Hủy đơn** cho Ca #3: thử nhập lý do < 3 ký tự (`ab`) → báo lỗi `422`; nhập `Bệnh nhân tự mua ngoài` → hủy thành công (`trangThaiPhat = 'Hủy'`), chuyển sang tab **Đã hủy**, tồn kho không đổi.

### Task 9 — Thu Ngân: Loại Trừ Hủy/Chưa Phát, Thu Từng Phần & Chống Thu Trùng (Dùng Ca #2)
- [ ] Đăng nhập `thungan1` → `thu-ngan.html` → mở lượt khám **Ca #2 (Nguyễn Đạt)**.
- [ ] **Đối chiếu tính đúng đắn chi phí (rất quan trọng):**
  - [ ] Phí khám: Gói cao cấp `250,000đ` — **có mặt**.
  - [ ] Dịch vụ CLS: `XN_SHM_CO_BAN` (`180,000đ`) — **có mặt**; `CDHA_SA_BUNG` (đã hủy ở Task 5) — **KHÔNG được xuất hiện / không tính tiền**.
  - [ ] Thuốc đã phát: chỉ tính **`3` viên** `[TEST] Thuoc Ton Thap` (`30,000đ`, **KHÔNG** tính 7 viên chưa phát!) + **`6` viên** `Amoxicillin 500mg` (`27,000đ`).
  - [ ] *(Kiểm tra thêm Ca #3 có đơn thuốc đã hủy → tiền thuốc = `0đ`.)*
- [ ] **Test thu từng phần:** Chỉ tick chọn Phí khám + CLS (`430,000đ`) → thu Tiền mặt → kiểm tra 2 khoản này chuyển sang `Đã thanh toán` và khóa lại; khoản thuốc (`57,000đ`) vẫn còn ở trạng thái chưa thanh toán để thu tiếp.
- [ ] Thu nốt khoản thuốc (`57,000đ`) bằng Tiền mặt (hoặc chọn **VNPAY** để kiểm tra chuyển hướng sang cổng VNPAY Sandbox).
- [ ] **Test Idempotency (`clientRequestId`):** Xem snippet mục **4.2** bên dưới — gửi lặp `pay-invoice.php` cùng `clientRequestId` → trả về `idempotentReplay: true`, không tạo hóa đơn thứ 2.

### Task 10 — Bảo Mật Cổng Bệnh Nhân (403) & Kiểm Chứng Audit
- [ ] Đăng nhập **`benhnhan3`** (`BN2026030400000061`) → vào `ho-so-benh-an-ca-nhan.html`.
  - [ ] Thấy hồ sơ **Ca #2** của chính mình: chỉ có `XN_SHM_CO_BAN` (đã duyệt, bản v2), **không** hiện `CDHA_SA_BUNG` (đã hủy), trạng thái đơn thuốc `Đã phát một phần`, hóa đơn khớp.
  - [ ] **Test 403 chéo bệnh nhân:** Chạy snippet mục **4.3** với `maHoSo` của Ca #1 (thuộc `bn1`) → phải trả **HTTP 403**.
- [ ] Quay lại Admin (`nguoidung3`) → `thong-ke.html` → kiểm tra báo cáo vận hành cập nhật thêm số liệu Ca #2, Ca #3 và nhật ký audit hiển thị đủ thao tác hủy đơn, phát một phần, thu ngân nhiều đợt.

---

## 4. Snippet DevTools Console Kiểm Tra Nhanh API (Copy-Paste)

> Mở **F12 → Console** trên tab trình duyệt đang đăng nhập đúng tài khoản tương ứng rồi dán chạy.

### 4.1. Test Idempotency Phát Thuốc (Task 8 — đang đăng nhập `duocsi1`)
Thay `MA_DON_THUOC` và `MA_THUOC` bằng đơn đang ở trạng thái `Chờ phát` có đủ tồn kho:
```js
(async () => {
  const payload = {
    maDonThuoc: MA_DON_THUOC,
    clientRequestId: 'test-idem-rx-' + Date.now(),
    items: [{ maThuoc: MA_THUOC, soLuongPhat: 1 }],
    huongDanSuDung: 'Test idempotency'
  };
  const call = () => fetch('/DO_AN/src/api/staff/dispense-prescription.php', {
    method: 'POST', credentials: 'include',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload)
  }).then(r => r.json());

  const r1 = await call();
  const r2 = await call();
  console.log('Lan 1 (status 201, tru ton 1 lan):', r1);
  console.log('Lan 2 (phai co idempotentReplay: true, KHONG tru ton them):', r2);
})();
```

### 4.2. Test Idempotency Thu Ngân (Task 9 — đang đăng nhập `thungan1`)
Lấy `itemKey` chưa thanh toán từ `get-invoice-detail.php?maLichKham=...`:
```js
(async () => {
  const maLichKham = 135; // Thay bằng mã lịch khám còn khoản chưa thu
  const detail = await fetch(`/DO_AN/src/api/staff/get-invoice-detail.php?maLichKham=${maLichKham}`, { credentials: 'include' }).then(r => r.json());
  const unpaid = (detail.data?.items || []).find(i => !i.isPaid);
  if (!unpaid) return console.warn('Khong con khoan chua thanh toan!');

  const payload = {
    maLichKham,
    itemKeys: [unpaid.itemKey],
    phuongThuc: 'TienMat',
    clientRequestId: 'test-idem-pay-' + Date.now(),
    ghiChu: 'Test idempotency thu ngan'
  };
  const call = () => fetch('/DO_AN/src/api/staff/pay-invoice.php', {
    method: 'POST', credentials: 'include',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload)
  }).then(r => r.json());

  console.log('Lan 1:', await call());
  console.log('Lan 2 (phai co idempotentReplay: true):', await call());
})();
```

### 4.3. Test Chặn Truy Cập Chéo Bệnh Nhân (Task 10 — đang đăng nhập `benhnhan3`)
Thay `MA_HO_SO_CUA_BN1` bằng `maHoSo` của Ca #1 (`Nguyễn Văn Anh`):
```js
fetch('/DO_AN/src/api/patient/get-record-detail.php?maHoSo=MA_HO_SO_CUA_BN1', { credentials: 'include' })
  .then(async r => console.log('HTTP Status (phai la 403):', r.status, await r.json()));
```

### 4.4. Test Chặn Tài Khoản Demo Vào API Admin (Task 3 — đang đăng nhập `nhanvien_demo`)
```js
fetch('/DO_AN/src/api/admin/operational-report.php', { credentials: 'include' })
  .then(async r => console.log('HTTP Status (phai la 403):', r.status, await r.json()));
```

---

## 5. Dọn Dẹp Sau Khi Test Xong

- [ ] Nếu muốn trả DB về trạng thái sạch (xóa toàn bộ lịch khám, hồ sơ, chỉ định, kết quả, đơn thuốc, hóa đơn phát sinh từ Ca #1/#2/#3 và xóa `[TEST] Thuoc Ton Thap 100mg`):
  ```powershell
  C:\xampp\php\php.exe c:\xampp\htdocs\DO_AN\tools\setup-clinical-test-data.php --clean
  ```
- [ ] *(Tùy chọn)* Nếu có test thay đổi tồn kho của `Paracetamol 500mg` / `Amoxicillin 500mg` trên dữ liệu thật và muốn hoàn lại, kiểm tra bảng `medicine_stock_log` trong phpMyAdmin.
