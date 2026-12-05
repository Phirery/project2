# ROADMAP.md — Eden Health Future Features & Deferred Architecture Upgrades

> **Mục đích:** Tài liệu dùng chung để lưu trữ các tính năng, cải tiến nghiệp vụ hoặc nâng cấp kiến trúc **đã lên kế hoạch nhưng chưa triển khai ngay**. Bất kỳ thành viên hoặc AI Agent nào cũng có thể bổ sung mục mới vào file này theo mẫu chuẩn ở cuối tài liệu.

---

## Mục lục

1. [FEAT-01 — Chuyển hệ thống lịch bác sĩ sang mô hình Whitelist (`lich_lam_viec_bacsi`) + Quy trình phê duyệt lịch tháng (Phương án B)](#feat-01--chuyển-hệ-thống-lịch-bác-sĩ-sang-mô-hình-whitelist-lich_lam_viec_bacsi--quy-trình-phê-duyệt-lịch-tháng-phương-án-b)
2. [Mẫu bổ sung tính năng mới](#mẫu-bổ-sung-tính-năng-mới)

---

## FEAT-01 — Chuyển hệ thống lịch bác sĩ sang mô hình Whitelist (`lich_lam_viec_bacsi`) + Quy trình phê duyệt lịch tháng (Phương án B)

- **Trạng thái:** `Planned` (đang chạy song song nền tảng Phương án A: `ngaynghi` + `lich_lam_viec_chunhat` + `yeu_cau_huy_ca`).
- **Độ ưu tiên:** Trung bình – Cao (nên triển khai khi hệ thống mở rộng sang nhiều chi nhánh, nhiều bác sĩ part-time hoặc yêu cầu quản trị duyệt toàn bộ lịch tháng trước khi mở đặt lịch).
- **Ngày ghi nhận:** 2026-12-06.

### 1. Bối cảnh & Lý do nâng cấp
Hiện tại (sau khi hoàn thiện Phương án A), hệ thống vẫn vận hành theo mô hình **ngầm định làm T2–T7 trừ các ca trong `ngaynghi`** kết hợp bảng `lich_lam_viec_chunhat` cho đăng ký làm Chủ nhật và `yeu_cau_huy_ca` cho duyệt hủy ca có lịch hẹn.

Mô hình Phương án A gọn và ổn định cho quy mô phòng khám vừa, nhưng về lâu dài sẽ gặp các giới hạn sau khi mở rộng:
1. Bác sĩ cộng tác/part-time (chỉ làm 2–3 buổi/tuần) phải lưu rất nhiều bản ghi nghỉ trong `ngaynghi` cho mỗi tháng.
2. Bệnh nhân có thể đặt lịch vào tháng sau ngay cả khi bác sĩ chưa thực sự đăng ký lịch làm việc cho tháng đó (do mặc định T2–T7 là đang mở).
3. Quản trị viên chưa thể áp dụng quy trình **chốt lịch tháng theo hạn** (ví dụ: bác sĩ nộp lịch tháng sau trước ngày 25 → Admin rà soát độ phủ từng chuyên khoa → duyệt 1 lần → hệ thống mới mở slot cho bệnh nhân đặt).

### 2. Thiết kế Cơ sở dữ liệu mục tiêu

#### 2.1. Bảng mới `lich_lam_viec_bacsi` (Whitelist các ca bác sĩ CÓ làm)
```sql
CREATE TABLE IF NOT EXISTS `lich_lam_viec_bacsi` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `maBacSi` varchar(20) NOT NULL,
  `ngayLamViec` date NOT NULL,
  `maCa` int(11) NOT NULL,
  `trangThai` enum('Nháp','Chờ duyệt','Đã duyệt','Từ chối') NOT NULL DEFAULT 'Nháp',
  `nguoiDuyet` int(11) DEFAULT NULL,
  `thoiGianDuyet` datetime DEFAULT NULL,
  `ghiChu` text DEFAULT NULL,
  `createdAt` datetime NOT NULL DEFAULT current_timestamp(),
  `updatedAt` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_bs_ngay_ca` (`maBacSi`, `ngayLamViec`, `maCa`),
  KEY `idx_llvbs_ngay_ca_trangthai` (`ngayLamViec`, `maCa`, `trangThai`),
  CONSTRAINT `fk_llvbs_bacsi` FOREIGN KEY (`maBacSi`) REFERENCES `bacsi` (`maBacSi`) ON DELETE CASCADE,
  CONSTRAINT `fk_llvbs_ca` FOREIGN KEY (`maCa`) REFERENCES `calamviec` (`maCa`) ON DELETE CASCADE,
  CONSTRAINT `fk_llvbs_nguoiduyet` FOREIGN KEY (`nguoiDuyet`) REFERENCES `nguoidung` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
```

#### 2.2. Bảng mẫu tuần mặc định `mau_lich_tuan_bacsi` (Tùy chọn hỗ trợ sinh nhanh lịch tháng)
```sql
CREATE TABLE IF NOT EXISTS `mau_lich_tuan_bacsi` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `maBacSi` varchar(20) NOT NULL,
  `thuTrongTuan` tinyint(1) NOT NULL COMMENT '1=T2 ... 7=CN',
  `maCa` int(11) NOT NULL,
  `isActive` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_mau_bs_thu_ca` (`maBacSi`, `thuTrongTuan`, `maCa`),
  CONSTRAINT `fk_mlt_bacsi` FOREIGN KEY (`maBacSi`) REFERENCES `bacsi` (`maBacSi`) ON DELETE CASCADE,
  CONSTRAINT `fk_mlt_ca` FOREIGN KEY (`maCa`) REFERENCES `calamviec` (`maCa`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
```

#### 2.3. Chuẩn hóa lại vai trò các bảng hiện có
- **`lich_lam_viec_bacsi`:** Nguồn sự thật duy nhất (Single Source of Truth) cho các ca bác sĩ được mở đặt lịch (chỉ tính các dòng `trangThai = 'Đã duyệt'`).
- **`ngaynghi`:** Chỉ còn dùng cho **đơn xin nghỉ đột xuất** phát sinh *sau khi* lịch tháng đã duyệt (không còn lưu lịch nghỉ định kỳ của tháng).
- **`lich_lam_viec_chunhat`:** Gộp hoàn toàn vào `lich_lam_viec_bacsi` rồi loại bỏ sau khi migrate xong dữ liệu.
- **`yeu_cau_huy_ca`:** Tiếp tục tái sử dụng cho luồng xin hủy ca đã duyệt / đã có bệnh nhân đặt.

### 3. Quy trình nghiệp vụ (Workflow)
1. **Đăng ký lịch tháng (Bác sĩ):**
   - Trước ngày chốt lịch (vd ngày 25 hằng tháng), bác sĩ vào `lich-kham.html` chọn tháng kế tiếp.
   - Hệ thống hỗ trợ sinh nhanh từ `mau_lich_tuan_bacsi` hoặc sao chép tháng trước.
   - Bác sĩ có thể lưu `Nháp` nhiều lần, sau đó bấm **Gửi duyệt lịch tháng** → toàn bộ ca trong tháng chuyển sang `Chờ duyệt` và gửi **1 thông báo tổng hợp** cho Admin.
2. **Rà soát & Duyệt lịch tháng (Admin):**
   - Trong `quan-ly-lich-bieu.html`, Admin xem ma trận độ phủ bác sĩ theo chuyên khoa/ngày (cảnh báo đỏ nếu một chuyên khoa không có bác sĩ nào trực trong một ca).
   - Admin bấm **Duyệt lịch tháng** (toàn bộ hoặc từng bác sĩ) → chuyển sang `Đã duyệt`, mở slot cho bệnh nhân đặt lịch; hoặc **Yêu cầu chỉnh sửa** (`Từ chối` kèm ghi chú) để bác sĩ cập nhật lại.
3. **Thay đổi sau khi đã duyệt (Nghỉ đột xuất / Hủy ca):**
   - Sau khi lịch tháng đã `Đã duyệt`, bác sĩ không thể tự ý xóa ca; mọi yêu cầu hủy ca đi qua `yeu_cau_huy_ca` để Admin duyệt (tái sử dụng nguyên luồng đã xây ở Phương án A).

### 4. Phạm vi kỹ thuật cần cập nhật khi tích hợp
- **Backend Core (`src/includes/schedule-management.php`):**
  - Viết lại `isDoctorWorkingShift()` và `buildDoctorMonthlySchedule()` để truy vấn từ `lich_lam_viec_bacsi` (`trangThai = 'Đã duyệt'`) trừ đi `ngaynghi` (nghỉ đột xuất đã duyệt).
- **6 API đặt lịch & đổi lịch phía bệnh nhân:**
  - `src/api/patient/get-available-doctors.php`
  - `src/api/patient/get-available-shifts.php`
  - `src/api/patient/get-available-slots.php`
  - `src/api/patient/get-doctor-schedule.php`
  - `src/api/patient/create-appointment.php`
  - `src/api/patient/create-appointment-vnpay.php`
  - `src/api/patient/reschedule-appointment.php`
  - *(Lưu ý: Nếu dùng chung hàm `isDoctorWorkingShift()` và helper truy vấn trong `schedule-management.php` từ Phương án A, việc chuyển sang Phương án B sẽ tập trung chủ yếu ở `schedule-management.php`, giảm đáng kể công sửa từng API.)*
- **API mới cần bổ sung:**
  - `src/api/doctor/submit-monthly-schedule.php` (gửi duyệt lịch tháng).
  - `src/api/admin/get-monthly-schedule-submissions.php` (danh sách lịch tháng chờ duyệt + cảnh báo chuyên khoa trống ca).
  - `src/api/admin/review-monthly-schedule.php` (duyệt / yêu cầu chỉnh sửa lịch tháng).
- **Script chuyển đổi dữ liệu (Migration):**
  - Sinh sẵn dữ liệu `lich_lam_viec_bacsi` (`trangThai = 'Đã duyệt'`) cho tháng hiện tại và tháng kế tiếp dựa trên: `(T2–T7 \ ngaynghi) ∪ lich_lam_viec_chunhat` để không làm gián đoạn lịch khám đang mở của bệnh nhân.

### 5. Tiêu chí hoàn thành (Acceptance Criteria)
- [ ] Bệnh nhân chỉ thấy và đặt được các ca có bản ghi `lich_lam_viec_bacsi.trangThai = 'Đã duyệt'` và không bị nghỉ đột xuất.
- [ ] Hỗ trợ đồng đều cả bác sĩ full-time, part-time và làm Chủ nhật mà không cần sinh bản ghi nghỉ thừa.
- [ ] Admin thấy cảnh báo chuyên khoa bị thiếu bác sĩ trực trước khi bấm duyệt lịch tháng.
- [ ] Không phá vỡ các lịch khám (`lichkham`) đã đặt trước thời điểm migrate.

---

## Mẫu bổ sung tính năng mới

Khi có tính năng cần lưu lại để triển khai sau, sao chép khung dưới đây và tăng mã `FEAT-XX`:

```markdown
## FEAT-XX — Tên tính năng ngắn gọn

- **Trạng thái:** `Planned` | `Under Discussion` | `Ready for Dev` | `Done`
- **Độ ưu tiên:** Thấp | Trung bình | Cao
- **Ngày ghi nhận:** YYYY-MM-DD

### 1. Bối cảnh & Vấn đề cần giải quyết
...

### 2. Đề xuất thiết kế (DB / API / UI)
...

### 3. Phạm vi ảnh hưởng & Rủi ro
...

### 4. Tiêu chí hoàn thành (Acceptance Criteria)
- [ ] ...
```
