# Danh sách lỗi phát hiện khi kiểm thử (Tasks 1–10)

> Gom các lỗi không chặn luồng (UI/UX/nhãn/logic phụ) tại đây để sửa đồng bộ 1 lượt sau khi test xong từng vòng.

---

## BUG-01: Trùng số thứ tự (STT) hiển thị ở bảng Điều dưỡng sàng lọc

- **Trạng thái:** `[x] Đã sửa`
- **Phát hiện tại:** Bước 2 — `src/dieu-duong.html` (tab *Bệnh nhân đã check-in chờ sàng lọc*)
- **File liên quan:**
  - `src/dieu-duong.html` (cột `<th>STT</th>` dòng 399, thêm `.doctor-stt-badge`)
  - `src/assets/js/dieu-duong.js` (`renderTable`, `openScreeningModal`)
- **Mô tả hiện tượng:**
  - Có 3 bệnh nhân chờ sàng lọc nhưng cột `STT` hiển thị `1: Nguyễn Đạt`, `1: Nguyễn Văn Anh`, `2: Nguyễn Văn Anh` → nhìn bị trùng số `1`.
- **Nguyên nhân:**
  - `hangdoikham.soThuTu` được cấp riêng theo từng `(maBacSi, ngay)`. Khi danh sách điều dưỡng lọc mặc định "Tất cả bác sĩ", nhiều bệnh nhân ở các bác sĩ khác nhau cùng có `soThuTu = 1`.
- **Đã sửa:**
  - Cột `STT` đầu bảng hiển thị thứ tự gọi sàng lọc theo giờ check-in (`1, 2, 3...` theo `index + 1`).
  - Hiển thị thêm badge phụ **`STT khám #<soThuTu>`** ở cột *Bác sĩ & Giờ hẹn* (ngay cạnh tên bác sĩ) và làm rõ nhãn `STT khám / Check-in` trong modal sàng lọc.

## BUG-02: Hồ sơ bệnh án cá nhân lỗi hiển thị

- **Trạng thái:** `[x] Đã sửa`
- **Phát hiện tại:** `src/ho-so-benh-an-ca-nhan.html` (mục *Cận lâm sàng đã duyệt* trên thẻ hồ sơ gần nhất và trong modal chi tiết)
- **File liên quan:**
  - `src/ho-so-benh-an-ca-nhan.html` (`renderApprovedClsHtml`, thêm `renderClsStructuredDetails` + CSS `.cls-result-card`, `.cls-metrics-table`, `.cls-flag-pill`, `.cls-sections-box`, `.cls-checklist-box`)
  - `src/api/patient/get-medical-records.php` (`fetchApprovedParaclinicalMap` trả thêm `mauKetQuaMacDinh`)
  - `src/api/patient/get-record-detail.php` (trả thêm `mauKetQuaMacDinh`)
- **Mô tả hiện tượng:**
  - Mục cận lâm sàng đã duyệt hiển thị `checklist:`, `fields: [object Object]` và `sections:`.
- **Nguyên nhân:**
  - `ket_qua_can_lam_sang.chiSoKetQua` được lưu dạng JSON có cấu trúc `{ checklist, fields, sections }`, nhưng `renderApprovedClsHtml()` lại gọi `Object.entries(cls.chiSoKetQua).map(([k, v]) => `${k}: ${v}`)` trực tiếp nên object lồng nhau bị ép kiểu thành `[object Object]` và các mảng rỗng bị in thành `checklist:` / `sections:`.
- **Đã sửa:**
  - Bổ sung `mauKetQuaMacDinh` từ `dichvu_can_lam_sang` vào API hồ sơ bệnh nhân để ánh xạ đúng tên chỉ số, đơn vị, khoảng tham chiếu tiếng Việt.
  - Viết `renderClsStructuredDetails()` phân tách và hiển thị rõ ràng: bảng chỉ số xét nghiệm (`fields`) kèm đơn vị, khoảng tham chiếu và nhãn đánh giá (`Bình thường` / `Cao` / `Thấp` / `Bất thường`), mô tả chuyên môn (`sections`) đã dịch nhãn tiếng Việt và ẩn mục trống, và danh sách checklist chuẩn bị thủ thuật (`checklist`) chỉ hiển thị khi có mục đã xác nhận.
  - Hỗ trợ đúng tên tệp đính kèm (`att.title || att.name`).