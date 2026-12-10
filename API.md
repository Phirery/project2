# API.md — Eden Health Backend REST API Reference

> **Purpose:** Two-tier API contract for **Eden Health**. Tier 1 is a machine-generated index of all 176 PHP endpoints in `src/api/`. Tier 2 documents payloads, status codes, side effects, and state transitions for critical workflows.

---

## Overview & Conventions

### Base URLs

| Environment | Frontend Origin | API Base URL |
|---|---|---|
| Local (XAMPP + Live Server) | `http://localhost:5500` (or `http://localhost`) | `http://localhost/DO_AN/src/api` |
| Production (`APP_ENV=host`) | `https://domainex.id.vn` | `https://domainex.id.vn/api` |

> Resolved dynamically in `src/config/app-env.php` (`APP_BASE_URL`, `APP_API_BASE_URL`).

### Authentication, Sessions & CORS

- **Session-based auth:** PHP sessions (`PHPSESSID` cookie, `httponly: true`, `samesite: Lax`, `secure: true` when `APP_ENV === 'host'`).
- **Frontend calls:** Browser requests from `http://localhost:5500` to Apache (`http://localhost/DO_AN/src/api/...`) **must** include `credentials: 'include'`.
- **CORS:** Handled by `src/config/cors.php` (`localhost`, `localhost:5500`, `127.0.0.1`, `127.0.0.1:5500`, `https://domainex.id.vn`, plus `CORS_ALLOWED_ORIGINS`). Preflight `OPTIONS` returns `200`.
- **Authorization guards (`src/config/session.php` & `src/includes/staff-permission.php`):**
  - `require_role($roles)` verifies active session, queries `nguoidung` to confirm `isDeleted = 0` and `trangThai <> 'Khóa'`, and checks `vaiTro` (`benhnhan`, `bacsi`, `quantri`, `nhanvien`). Returns `401` if unauthenticated/invalid or `403` if locked/unauthorized.
  - `require_permission($perms)` / `require_staff_permission($perms)` enforces fine-grained staff RBAC permissions from DB (`nhanvien_nhom_quyen`, `nhanvien_quyen`).

### Standard Response Envelope & HTTP Codes

- **Modern endpoints** (using `src/includes/api-helper.php`):
  - Success: `{ "success": true, "message": "...", "data": ... }`
  - Error: `{ "success": false, "message": "...", "code"?: "...", "errors"?: {...} }`
- **Legacy endpoints** (e.g. older `auth/*`, `patient/*`, `doctor/*`): return `{ "success": true|false, "message": "..." }` and may place fields like `maLichKham` or `maHoSo` at the top level instead of nested under `data`, often with HTTP `200` on validation errors.
- **HTTP Status Codes in use:** `200` OK, `201` Created, `302` Redirect (`vnpay-return.php`), `400` Bad Request / JSON syntax error, `401` Unauthenticated, `403` Forbidden / Account locked, `404` Not Found, `405` Method Not Allowed, `409` Conflict / Invalid state transition, `422` Unprocessable Entity (domain validation / incomplete CLS orders), `500` Server Error (DB/SQL details suppressed when `APP_ENV === 'host'`).

### Regenerating the Tier 1 Index

Whenever endpoints are added, removed, or have parameters/permissions changed, run:

```bash
php tools/gen-api-index.php --write
```

---

## Tier 1: Complete Endpoint Index

<!-- API-INDEX:START -->

_Total endpoints indexed: **183**._

### Auth (`api/auth/`) (7)

| Endpoint | Method | Auth / Role | Params | Tables | Description |
|---|---|---|---|---|---|
| `auth/forgot-password.php` | `POST` | Public | `email` | `nguoidung` | Forgot password |
| `auth/get-current-user.php` | `GET` | Session | — | `nguoidung`, `benhnhan`, `nhanvien` | Get current authenticated user & profile |
| `auth/login.php` | `POST` | Public | `username`, `password` | `nguoidung` | Login |
| `auth/logout.php` | `GET` | Public | — | — | Logout |
| `auth/register.php` | `POST` | Public | `fullname`, `phone`, `email`, `gender`, `birthdate` (+3) | `nguoidung`, `benhnhan` | Register |
| `auth/request-register-otp.php` | `POST` | Public | `email` | `nguoidung` | Send 6-digit registration OTP email |
| `auth/reset-password.php` | `POST` | Public | `email`, `otp`, `newPassword` | `nguoidung` | Reset password |

### Patient (`api/patient/`) (27)

| Endpoint | Method | Auth / Role | Params | Tables | Description |
|---|---|---|---|---|---|
| `patient/ai-suggest-specialty.php` | `POST` | Public | `symptoms`, `mode` | `chuyenkhoa` | AI symptom triage & specialty suggestion (AnythingLLM) |
| `patient/cancel-appointment.php` | `POST` | role: `benhnhan` | `maLichKham`, `lyDo` | `lichkham`, `suatkham`, `benhnhan` | Cancel appointment |
| `patient/check-auth.php` | `GET` | role: `benhnhan` | — | `benhnhan`, `nguoidung` | Check patient session authentication status |
| `patient/create-appointment-vnpay.php` | `POST` | role: `benhnhan` | `maBenhNhan`, `maBacSi`, `ngayKham`, `maCa`, `maSuat` (+2) | `benhnhan`, `bacsi`, `nguoidung`, `lichkham` (+1) | Create held appointment & VNPAY payment URL |
| `patient/create-appointment.php` | `POST` | role: `benhnhan` | `maBenhNhan`, `maBacSi`, `ngayKham`, `maCa`, `maSuat` (+2) | `benhnhan`, `bacsi`, `nguoidung`, `lichkham` (+1) | Create appointment |
| `patient/create-contact.php` | `POST` | Public | `hoTen`, `email`, `soDienThoai`, `chuDe`, `noiDung` | `lienhe` | Create contact |
| `patient/get-all-specialties.php` | `GET` | Public | `maKhoa`, `search`, `page`, `limit` | `khoa`, `chuyenkhoa`, `bacsi`, `nguoidung` | Get all specialties |
| `patient/get-appointments.php` | `GET` | role: `benhnhan` | `tab`, `search`, `status`, `sort`, `page` (+1) | `hoadon_chitiet`, `hoadon`, `benhnhan`, `lichkham` (+6) | Get appointments |
| `patient/get-available-doctors.php` | `GET` | Public | `maChuyenKhoa`, `ngayKham` | `bacsi`, `nguoidung`, `chuyenkhoa` | Get available doctors |
| `patient/get-available-shifts.php` | `GET` | Public | `maBacSi`, `ngayKham` | — | Get available shifts |
| `patient/get-available-slots.php` | `GET` | Public | `maBacSi`, `ngayKham`, `maCa` | `bacsi`, `nguoidung` | Get available slots |
| `patient/get-departments.php` | `GET` | Public | — | `khoa` | Get departments |
| `patient/get-doctor-detail.php` | `GET` | Public | `maBacSi` | `bacsi`, `chuyenkhoa`, `khoa`, `nguoidung` (+1) | Get doctor detail |
| `patient/get-doctor-schedule.php` | `GET` | Public | `maBacSi`, `ngayKham` | `bacsi`, `nguoidung` | Get doctor schedule |
| `patient/get-medical-records.php` | `GET` | role: `benhnhan` | `search`, `doctor`, `date`, `page`, `limit` | `benhnhan`, `hosobenhan`, `lichkham`, `bacsi` (+10) | Get medical records |
| `patient/get-packages.php` | `GET` | Public | — | `goikham` | Get packages |
| `patient/get-patient-notifications.php` | `GET` | role: `benhnhan` | — | `benhnhan`, `thongbaobenhnhan` | Get patient notifications |
| `patient/get-record-detail.php` | `GET` | role: `benhnhan` | `maHoSo` | `benhnhan`, `hosobenhan`, `lichkham`, `bacsi` (+10) | Get record detail |
| `patient/get-shifts.php` | `GET` | Public | — | `calamviec` | Get shifts |
| `patient/get-specialties.php` | `GET` | Public | `maKhoa` | `chuyenkhoa` | Get specialties |
| `patient/get-specialty-detail.php` | `GET` | Public | `maChuyenKhoa` | `chuyenkhoa`, `khoa`, `bacsi`, `nguoidung` | Get specialty detail |
| `patient/get-statistics.php` | `GET` | Public | — | `benhnhan`, `bacsi`, `chuyenkhoa`, `lichkham` | Get statistics |
| `patient/get-unread-notifications-count.php` | `GET` | role: `benhnhan` | — | `benhnhan`, `thongbaobenhnhan` | Get unread notifications count |
| `patient/get_doctors.php` | `GET` | Public | `maKhoa`, `maChuyenKhoa`, `search`, `mode`, `page` (+1) | `nguoidung`, `chuyenkhoa`, `bacsi`, `khoa` | Get doctors |
| `patient/mark-all-notifications-read.php` | `GET` | role: `benhnhan` | — | `benhnhan`, `thongbaobenhnhan` | Mark all notifications read |
| `patient/mark-notification-read.php` | `POST` | role: `benhnhan` | `maThongBao` | `benhnhan`, `thongbaobenhnhan` | Mark notification read |
| `patient/reschedule-appointment.php` | `POST` | role: `benhnhan` | `maLichKham`, `ngayKham`, `maCa`, `maSuat` | `benhnhan`, `lichkham`, `suatkham`, `calamviec` | Reschedule appointment (max 1 time, >= cutoff hours) |

### Doctor (`api/doctor/`) (31)

| Endpoint | Method | Auth / Role | Params | Tables | Description |
|---|---|---|---|---|---|
| `doctor/cancel-appointment.php` | `POST` | role: `bacsi` | `maLichKham`, `lyDo`, `fromQueue` | `bacsi`, `hangdoikham`, `lichkham` | Cancel appointment |
| `doctor/cancel-order.php` | `POST` | role: `bacsi` | `maChiTietChiDinh`, `lyDoHuy` | `bacsi`, `chi_dinh_chi_tiet`, `chi_dinh_can_lam_sang`, `hosobenhan` (+1) | Cancel paraclinical order detail with reason |
| `doctor/complete-appointment.php` | `POST` | role: `bacsi` | `maLichKham` | `bacsi`, `lichkham` | Complete appointment |
| `doctor/create-order.php` | `POST` | role: `bacsi` | `maHoSo`, `doUuTien`, `ghiChuLamSang`, `services` | `bacsi`, `hosobenhan`, `dichvu_can_lam_sang`, `chi_dinh_can_lam_sang` (+2) | Create paraclinical (CLS) orders for record |
| `doctor/create-record.php` | `POST` | role: `bacsi` | `maLichKham`, `chanDoan`, `dieuTri`, `ghiChu` | `bacsi`, `lichkham`, `hosobenhan` | Create record |
| `doctor/get-appointments-by-date.php` | `GET` | role: `bacsi` | `date`, `countOnly`, `page`, `limit`, `search` (+3) | `bacsi`, `hosobenhan`, `lichkham`, `benhnhan` (+4) | Get appointments by date |
| `doctor/get-available-appointments.php` | `GET` | role: `bacsi` | — | `bacsi`, `lichkham`, `benhnhan`, `calamviec` (+2) | Get available appointments |
| `doctor/get-completed-records.php` | `GET` | role: `bacsi` | `page`, `limit`, `search`, `sort` | `bacsi`, `hosobenhan`, `benhnhan` | Get completed records |
| `doctor/get-doctor-info.php` | `GET` | role: `bacsi` | — | `bacsi`, `nguoidung`, `chuyenkhoa`, `khoa` | Get doctor info |
| `doctor/get-notifications.php` | `GET` | role: `bacsi` | `page`, `limit`, `search`, `type`, `status` (+1) | `bacsi`, `thongbaolichkham`, `lichkham`, `benhnhan` (+1) | Get notifications |
| `doctor/get-paraclinical-services.php` | `GET` | role: `bacsi` | `nhom`, `q` | — | Get paraclinical services |
| `doctor/get-patient-history.php` | `GET` | role: `bacsi` | `maBenhNhan` | `bacsi`, `chitietdonthuoc`, `donthuoc`, `hosobenhan` (+4) | Get patient history |
| `doctor/get-patients.php` | `GET` | role: `bacsi` | `page`, `limit`, `search`, `visitType`, `gender` (+2) | `bacsi`, `hosobenhan`, `lichkham`, `benhnhan` (+1) | Get patients |
| `doctor/get-pending-records.php` | `GET` | role: `bacsi` | `page`, `limit`, `search`, `sort` | `bacsi`, `hosobenhan`, `benhnhan`, `lichkham` (+3) | Get pending records |
| `doctor/get-queue.php` | `GET` | role: `bacsi` | `page`, `limit`, `search`, `shift`, `status` (+1) | `bacsi`, `hangdoikham`, `lichkham`, `benhnhan` (+5) | Get queue |
| `doctor/get-record-detail.php` | `GET` | role: `bacsi` | `maHoSo` | `bacsi`, `hosobenhan`, `benhnhan`, `lichkham` (+6) | Get record detail |
| `doctor/get-record-statistics.php` | `GET` | role: `bacsi` | — | `bacsi`, `hosobenhan` | Get record statistics |
| `doctor/get-statistics.php` | `GET` | role: `bacsi` | — | `bacsi`, `lichkham` | Get statistics |
| `doctor/get-today-appointments.php` | `GET` | role: `bacsi` | `page`, `limit`, `search`, `shift`, `status` (+1) | `bacsi`, `hosobenhan`, `lichkham`, `benhnhan` (+3) | Get today appointments |
| `doctor/get-unread-notifications-count.php` | `GET` | role: `bacsi` | — | `bacsi`, `thongbaolichkham` | Get unread notifications count |
| `doctor/get-work-schedule.php` | `GET` | role: `bacsi` | `month`, `thang`, `referenceDate` | `bacsi` | Get work schedule |
| `doctor/mark-all-notifications-read.php` | `GET` | role: `bacsi` | — | `bacsi`, `thongbaolichkham` | Mark all notifications read |
| `doctor/mark-notification-read.php` | `POST` | role: `bacsi` | `maThongBao` | `bacsi`, `thongbaolichkham` | Mark notification read |
| `doctor/mark-notifications-viewed.php` | `GET` | role: `bacsi` | — | `bacsi`, `thongbaolichkham` | Mark notifications viewed |
| `doctor/request-leave.php` | `POST` | role: `bacsi` | `ngayNghi`, `lyDo`, `maCa` | `bacsi`, `lichkham`, `ngaynghi` | Request leave |
| `doctor/review-paraclinical-result.php` | `POST` | role: `bacsi` | `maChiTietChiDinh`, `action`, `lyDoYeuCauLamLai`, `ghiChu` | `bacsi`, `chi_dinh_chi_tiet`, `chi_dinh_can_lam_sang`, `hosobenhan` (+2) | Approve or request redo for CLS result |
| `doctor/save-work-schedule.php` | `POST` | role: `bacsi` | `month`, `thang`, `referenceDate`, `selectedCells`, `cells` (+2) | `bacsi`, `ngaynghi` | Save work schedule |
| `doctor/search-medicines.php` | `GET` | role: `bacsi` | `q` | `thuoc` | Search medicines |
| `doctor/update-order.php` | `POST` | role: `bacsi` | `maChiTietChiDinh`, `doUuTien`, `batBuoc`, `ghiChu` | `bacsi`, `chi_dinh_chi_tiet`, `chi_dinh_can_lam_sang`, `hosobenhan` (+1) | Update paraclinical order before execution |
| `doctor/update-queue-status.php` | `POST` | role: `bacsi` | `maHangDoi`, `action` | `bacsi`, `hangdoikham` | Advance doctor consultation queue status |
| `doctor/update-record.php` | `POST` | role: `bacsi` | `maHoSo`, `chanDoan`, `dieuTri`, `ghiChu`, `loiDanBacSi` (+2) | `donthuoc`, `chitietdonthuoc`, `thuoc`, `bacsi` (+4) | Save draft or complete medical record (idempotent) |

### Staff & Clinical Operations (`api/staff/`) (21)

| Endpoint | Method | Auth / Role | Params | Tables | Description |
|---|---|---|---|---|---|
| `staff/cancel-dispensing.php` | `POST` | perm: `pharmacy.dispense` | `maDonThuoc`, `lyDoHuy` | `donthuoc`, `chitietdonthuoc` | Cancel pending prescription dispensing |
| `staff/check-in.php` | `POST` | perm: `reception.checkin` | `maLichKham`, `ghiChu` | `nhanvien`, `lichkham`, `hangdoikham` | Check in booked appointment into doctor queue |
| `staff/create-appointment.php` | `POST` | perm: `reception.checkin` | `maBenhNhan`, `maBacSi`, `ngayKham`, `maCa`, `maSuat` (+1) | `nhanvien`, `lichkham` | Create appointment |
| `staff/create-patient.php` | `POST` | perm: `reception.checkin` | `tenBenhNhan`, `soDienThoai`, `email`, `ngaySinh`, `gioiTinh` (+4) | `nguoidung`, `benhnhan` | Create patient |
| `staff/dispense-prescription.php` | `POST` | perm: `pharmacy.dispense` | `maDonThuoc`, `items`, `clientRequestId`, `huongDanSuDung`, `ghiChu` | — | Dispense prescription & atomically deduct stock |
| `staff/get-billing-queue.php` | `GET` | perm: `billing.collect` | `tab`, `subStatus`, `date`, `search` | `hoadon`, `lichkham`, `benhnhan`, `nguoidung` (+1) | Get billing queue |
| `staff/get-dashboard-summary.php` | `GET` | perm: `staff.dashboard.view` | — | `lichkham`, `hangdoikham`, `sang_loc_dieu_duong`, `hangdoi_dichvu` (+4) | Get dashboard summary |
| `staff/get-dispensing-queue.php` | `GET` | perm: `pharmacy.dispense` | `tab`, `date`, `search` | `donthuoc`, `thuoc`, `lichkham`, `benhnhan` (+8) | Get dispensing queue |
| `staff/get-invoice-detail.php` | `GET` | perm: `billing.collect` | `maLichKham` | — | Get invoice detail |
| `staff/get-my-permissions.php` | `GET` | role: `nhanvien` | — | — | Get current staff RBAC roles, permissions & modules |
| `staff/get-nursing-queue.php` | `GET` | perm: `nursing.screen` | `date`, `tab`, `search`, `maBacSi` | `hangdoikham`, `sang_loc_dieu_duong`, `lichkham`, `benhnhan` (+6) | Get nursing queue |
| `staff/get-paraclinical-queue.php` | `GET` | Public | `nhom`, `date`, `status`, `search` | `hangdoi_dichvu`, `chi_dinh_chi_tiet`, `chi_dinh_can_lam_sang`, `dichvu_can_lam_sang` (+5) | Get paraclinical queue |
| `staff/get-paraclinical-result-history.php` | `GET` | perm: `cls.xet_nghiem.perform, cls.cdha.perform +1` | `maChiTietChiDinh` | `chi_dinh_chi_tiet`, `ket_qua_lich_su`, `nhanvien`, `bacsi` | Get paraclinical result history |
| `staff/get-queue.php` | `GET` | perm: `reception.checkin` | `maBacSi` | `bacsi`, `nguoidung`, `hangdoikham`, `lichkham` (+2) | Get queue |
| `staff/get-staff-info.php` | `GET` | role: `nhanvien` | — | — | Get staff info |
| `staff/get-today-list.php` | `GET` | perm: `reception.checkin` | — | `hoadon`, `hoadon_chitiet`, `lichkham`, `benhnhan` (+4) | Get today list |
| `staff/pay-invoice.php` | `POST` | perm: `billing.collect` | `maLichKham`, `itemKeys`, `phuongThuc`, `clientRequestId`, `ghiChu` | `hoadon`, `lichkham`, `hoadon_chitiet` | Collect consolidated payment (cash or VNPAY) |
| `staff/save-nursing-screening.php` | `POST` | perm: `nursing.screen` | `maHangDoi`, `action`, `mach`, `huyetApTamThu`, `huyetApTamTruong` (+8) | `hangdoikham`, `lichkham`, `sang_loc_dieu_duong` | Save nurse vitals/screening & transfer to doctor |
| `staff/save-paraclinical-result.php` | `POST` | perm: `cls.xet_nghiem.perform, cls.cdha.perform +1` | `maChiTietChiDinh`, `action`, `ketLuan`, `nhanXet`, `deNghi` (+2) | `chi_dinh_chi_tiet`, `chi_dinh_can_lam_sang`, `hosobenhan`, `ket_qua_can_lam_sang` (+1) | Save draft or submit CLS result for doctor review |
| `staff/search-patient.php` | `GET` | perm: `reception.checkin` | `q` | `benhnhan`, `nguoidung`, `hoadon`, `hoadon_chitiet` (+5) | Search patient |
| `staff/update-paraclinical-queue-status.php` | `POST` | perm: `cls.xet_nghiem.perform, cls.cdha.perform +1` | `maHangDoiDichVu`, `action` | `hangdoi_dichvu`, `chi_dinh_chi_tiet` | Update CLS service queue status |

### Admin (`api/admin/`) (83)

| Endpoint | Method | Auth / Role | Params | Tables | Description |
|---|---|---|---|---|---|
| `admin/account-stats.php` | `GET` | role: `quantri` | — | `nguoidung` | Account stats |
| `admin/appointment-stats.php` | `GET` | role: `quantri` | — | `lichkham` | Appointment stats |
| `admin/appointments.php` | `GET` | role: `quantri` | — | `lichkham`, `benhnhan`, `bacsi`, `chuyenkhoa` (+1) | Appointments management (list/filter) |
| `admin/contact-stats.php` | `GET` | role: `quantri` | — | `lienhe` | Contact stats |
| `admin/create-account.php` | `POST` | role: `quantri` | `vaiTro`, `tenDangNhap`, `matKhau`, `soDienThoai`, `email` (+9) | `nguoidung`, `benhnhan`, `chuyenkhoa`, `bacsi` (+2) | Create account |
| `admin/create-appointment.php` | `POST` | role: `quantri` | `maBenhNhan`, `maBacSi`, `ngayKham`, `maCa`, `maSuat` (+3) | `lichkham`, `hoadon` | Create appointment |
| `admin/create-department.php` | `POST` | role: `quantri` | `tenKhoa`, `moTa` | `khoa` | Create department |
| `admin/create-doctor.php` | `POST` | role: `quantri` | `tenBacSi`, `soDienThoai`, `maChuyenKhoa`, `tenDangNhap`, `matKhau` (+5) | `nguoidung`, `bacsi` | Create doctor |
| `admin/create-medicine.php` | `POST` | role: `quantri` | `tenThuoc`, `donViTinh`, `soLuongTon`, `giaTien`, `cachDungMacDinh` (+4) | `thuoc` | Create medicine |
| `admin/create-package.php` | `POST` | role: `quantri` | `tenGoi`, `moTa`, `gia`, `isActive` | `goikham` | Create package |
| `admin/create-patient.php` | `POST` | role: `quantri` | `tenBenhNhan`, `soDienThoai`, `email`, `ngaySinh`, `gioiTinh` (+3) | `nguoidung`, `benhnhan` | Create patient |
| `admin/create-specialty.php` | `POST` | role: `quantri` | `tenChuyenKhoa`, `maKhoa`, `moTa` | `khoa`, `chuyenkhoa` | Create specialty |
| `admin/create-staff.php` | `POST` | role: `quantri` | `tenNhanVien`, `soDienThoai`, `email`, `tenDangNhap`, `matKhau` (+5) | `nhanvien_nhom_quyen`, `nguoidung`, `nhanvien`, `nhanvien_gan_nhom_quyen` | Create staff |
| `admin/delete-admin-notification.php` | `POST` | role: `quantri` | `maThongBao` | `thongbaoadmin` | Delete admin notification |
| `admin/delete-appointment.php` | `POST` | role: `quantri` | `maLichKham`, `lyDo`, `deleteReason` | `lichkham` | Delete appointment |
| `admin/delete-department.php` | `POST` | role: `quantri` | `maKhoa` | `khoa` | Delete department |
| `admin/delete-doctor.php` | `POST` | role: `quantri` | `maBacSi`, `deleteReason`, `lyDo` | `bacsi`, `nguoidung`, `lichkham` | Delete doctor |
| `admin/delete-medicine.php` | `POST` | role: `quantri` | `maThuoc` | `chitietdonthuoc`, `thuoc` | Delete medicine |
| `admin/delete-password-reset-request.php` | `POST` | role: `quantri` | `requestId` | `doimatkhau` | Delete password reset request |
| `admin/delete-patient.php` | `POST` | role: `quantri` | `maBenhNhan`, `deleteReason`, `lyDo` | `benhnhan`, `nguoidung`, `lichkham` | Delete patient |
| `admin/delete-read-admin-notifications.php` | `GET` | role: `quantri` | — | `thongbaoadmin` | Delete read admin notifications |
| `admin/delete-specialty.php` | `POST` | role: `quantri` | `maChuyenKhoa` | `chuyenkhoa`, `bacsi` | Delete specialty |
| `admin/delete-staff.php` | `POST` | role: `quantri` | `maNhanVien`, `deleteReason`, `lyDo` | `nhanvien`, `nguoidung`, `nhanvien_gan_nhom_quyen` | Delete staff |
| `admin/department-stats.php` | `GET` | role: `quantri` | — | `khoa`, `chuyenkhoa`, `bacsi` | Department stats |
| `admin/doctor-stats.php` | `GET` | role: `quantri` | — | `bacsi`, `chuyenkhoa` | Doctor stats |
| `admin/export-csv.php` | `GET` | role: `quantri` | `filter`, `dateFrom`, `dateTo` | `lichkham`, `benhnhan`, `bacsi`, `chuyenkhoa` (+1) | Export statistics/data to CSV |
| `admin/export-excel.php` | `GET` | role: `quantri` | `filter`, `dateFrom`, `dateTo` | `lichkham`, `benhnhan`, `bacsi`, `chuyenkhoa` (+1) | Export statistics/data to Excel |
| `admin/export-operational-csv.php` | `GET` | role: `quantri` | `dateTo`, `dateFrom` | — | Export operational report to CSV |
| `admin/export-pdf.php` | `GET` | role: `quantri` | `filter`, `dateFrom`, `dateTo` | `lichkham`, `benhnhan`, `bacsi`, `chuyenkhoa` (+1) | Export statistics/data to PDF |
| `admin/get-admin-info.php` | `GET` | role: `quantri` | — | `quantrivien`, `nguoidung` | Get admin info |
| `admin/get-admin-notifications.php` | `GET` | role: `quantri` | — | `thongbaoadmin`, `nguoidung`, `bacsi`, `benhnhan` (+3) | Get admin notifications |
| `admin/get-all-accounts.php` | `GET` | role: `quantri` | — | `nguoidung`, `benhnhan`, `bacsi`, `nhanvien` (+2) | Get all accounts |
| `admin/get-all-appointments.php` | `GET` | role: `quantri` | — | `lichkham`, `benhnhan`, `bacsi`, `chuyenkhoa` (+4) | Get all appointments |
| `admin/get-all-contacts.php` | `GET` | role: `quantri` | — | `lienhe`, `nguoidung` | Get all contacts |
| `admin/get-all-doctors.php` | `GET` | role: `quantri` | — | `bacsi`, `chuyenkhoa`, `khoa`, `nguoidung` | Get all doctors |
| `admin/get-all-patients.php` | `GET` | role: `quantri` | — | `benhnhan`, `nguoidung` | Get all patients |
| `admin/get-all-specialties.php` | `GET` | role: `quantri` | `maKhoa` | `chuyenkhoa` | Get all specialties |
| `admin/get-all-staff.php` | `GET` | role: `quantri` | — | `nhanvien_nhom_quyen`, `nhanvien_nhom_quyen_chitiet`, `nhanvien_quyen`, `nhanvien` (+2) | Get all staff |
| `admin/get-appointments.php` | `GET` | Public | — | `lichkham`, `benhnhan`, `bacsi`, `chuyenkhoa` (+4) | Get appointments |
| `admin/get-departments-detail.php` | `GET` | role: `quantri` | — | `khoa`, `chuyenkhoa` | Get departments detail |
| `admin/get-departments.php` | `GET` | role: `quantri` | — | `khoa` | Get departments |
| `admin/get-doctors-monthly-schedule.php` | `GET` | role: `quantri` | `month`, `maKhoa`, `maChuyenKhoa`, `search` | `bacsi`, `nguoidung`, `chuyenkhoa`, `khoa` | Get doctors monthly schedule |
| `admin/get-doctors.php` | `GET` | role: `quantri` | — | `bacsi`, `chuyenkhoa`, `khoa`, `nguoidung` | Get doctors |
| `admin/get-medicine-categories.php` | `GET` | role: `quantri` | — | `thuoc` | Get medicine categories |
| `admin/get-medicine-stats.php` | `GET` | role: `quantri` | — | `thuoc` | Get medicine stats |
| `admin/get-medicines.php` | `GET` | role: `quantri` | `page`, `limit`, `search`, `loai`, `lowStock` (+1) | `thuoc` | Get medicines |
| `admin/get-notification-recipients.php` | `GET` | role: `quantri` | `roles`, `search`, `limit` | — | Get notification recipients |
| `admin/get-packages.php` | `GET` | role: `quantri` | `includeInactive` | `goikham` | Get packages |
| `admin/get-password-reset-requests.php` | `GET` | role: `quantri` | — | `doimatkhau`, `nguoidung`, `benhnhan`, `bacsi` | Get password reset requests |
| `admin/get-patients.php` | `GET` | role: `quantri` | — | `benhnhan`, `nguoidung` | Get patients |
| `admin/get-schedule-config.php` | `GET` | role: `quantri` | — | — | Get schedule config |
| `admin/get-shift-cancel-requests.php` | `GET` | role: `quantri` | `trangThai`, `maBacSi`, `month` | `lichkham`, `bacsi`, `chuyenkhoa`, `khoa` (+2) | Get shift cancel requests |
| `admin/get-shifts.php` | `GET` | role: `quantri` | — | `calamviec` | Get shifts |
| `admin/get-slots.php` | `GET` | role: `quantri` | `maCa`, `ngayKham`, `includeInactive` | — | Get slots |
| `admin/get-unread-notifications-count.php` | `GET` | role: `quantri` | — | `thongbaoadmin` | Get unread notifications count |
| `admin/import-medicines.php` | `POST` | role: `quantri` | — | `thuoc` | Import medicines |
| `admin/mark-admin-notification-read.php` | `POST` | role: `quantri` | `maThongBao` | `thongbaoadmin` | Mark admin notification read |
| `admin/mark-admin-notifications-viewed.php` | `GET` | role: `quantri` | — | `thongbaoadmin` | Mark admin notifications viewed |
| `admin/mark-all-admin-notifications-read.php` | `GET` | role: `quantri` | — | `thongbaoadmin` | Mark all admin notifications read |
| `admin/operational-report.php` | `GET` | role: `quantri` | `dateTo`, `dateFrom`, `limit` | — | Daily operational, CLS, pharmacy & stock report |
| `admin/patient-stats.php` | `GET` | role: `quantri` | — | `benhnhan` | Patient stats |
| `admin/process-contact.php` | `POST` | role: `quantri` | `maLienHe`, `ghiChu`, `sendEmail`, `emailMode`, `emailMessage` | `lienhe` | Mark contact inquiry as processed |
| `admin/process-password-reset.php` | `POST` | role: `quantri` | `requestId`, `action` | `doimatkhau`, `nguoidung`, `thongbaobenhnhan`, `benhnhan` (+2) | Approve or reject password reset request |
| `admin/review-shift-cancel-request.php` | `POST` | role: `quantri` | `requestId`, `id`, `action`, `adminNote`, `ghiChuAdmin` | `ngaynghi`, `lichkham` | Review shift cancel request |
| `admin/search-medicines.php` | `GET` | role: `quantri` | `q` | `thuoc` | Search medicines |
| `admin/send-custom-notification.php` | `POST` | role: `quantri` | `title`, `content`, `scope`, `roles`, `channels` (+1) | — | Broadcast custom notification (web & email) |
| `admin/statistics-dashboard.php` | `GET` | role: `quantri` | — | `lichkham`, `benhnhan`, `bacsi`, `khoa` | Admin dashboard overview metrics |
| `admin/statistics-data.php` | `GET` | role: `quantri` | `filter`, `dateFrom`, `dateTo` | `lichkham`, `bacsi`, `goikham`, `donthuoc` (+2) | Chart datasets for admin analytics |
| `admin/statistics.php` | `GET` | Public | — | `lichkham`, `benhnhan`, `bacsi`, `khoa` | System statistics summary |
| `admin/thuoc.php` | `GET/POST` | Public | `action`, `q`, `page`, `limit`, `search` (+12) | `thuoc` | Medicine catalog CRUD (legacy) |
| `admin/toggle-lock-account.php` | `POST` | role: `quantri` | `id`, `lock`, `notifyEmail`, `reason` | `nguoidung` | Lock or unlock user account |
| `admin/toggle-package.php` | `POST` | role: `quantri` | `maGoi`, `isActive` | `goikham` | Enable or disable examination package |
| `admin/update-appointment.php` | `POST` | role: `quantri` | `maLichKham`, `maBenhNhan`, `maBacSi`, `ngayKham`, `maCa` (+5) | `lichkham`, `bacsi`, `suatkham`, `calamviec` | Update appointment |
| `admin/update-department.php` | `POST` | role: `quantri` | `maKhoa`, `tenKhoa`, `moTa` | `khoa` | Update department |
| `admin/update-doctor.php` | `POST` | role: `quantri` | `maBacSi`, `tenBacSi`, `soDienThoai`, `maChuyenKhoa`, `tenDangNhap` (+6) | `bacsi`, `nguoidung` | Update doctor |
| `admin/update-invoice-status.php` | `POST` | role: `quantri` | `maHoaDon`, `trangThai`, `phuongThuc`, `vnp_TransactionNo`, `reason` | `hoadon` | Update invoice status |
| `admin/update-medicine.php` | `POST` | role: `quantri` | `maThuoc`, `tenThuoc`, `donViTinh`, `soLuongTon`, `giaTien` (+5) | `thuoc` | Update medicine |
| `admin/update-package.php` | `POST` | role: `quantri` | `maGoi`, `tenGoi`, `moTa`, `gia`, `isActive` | `goikham` | Update package |
| `admin/update-patient.php` | `POST` | role: `quantri` | `maBenhNhan`, `tenBenhNhan`, `soDienThoai`, `email`, `ngaySinh` (+4) | `benhnhan`, `nguoidung` | Update patient |
| `admin/update-slot-preset.php` | `POST` | role: `quantri` | `durationMinutes`, `effectiveFrom` | — | Update doctor slot duration preset |
| `admin/update-specialty.php` | `POST` | role: `quantri` | `maChuyenKhoa`, `tenChuyenKhoa`, `maKhoa`, `oldMaKhoa`, `moTa` | `chuyenkhoa`, `bacsi` | Update specialty |
| `admin/update-staff.php` | `POST` | role: `quantri` | `maNhanVien`, `tenNhanVien`, `soDienThoai`, `email`, `tenDangNhap` (+6) | `nhanvien_nhom_quyen`, `nhanvien`, `nguoidung`, `nhanvien_gan_nhom_quyen` | Update staff |
| `admin/upload-avatar.php` | `POST` | role: `quantri` | `avatar`, `scope` | — | Upload avatar |

### User Profile & Account (`api/user/`) (12)

| Endpoint | Method | Auth / Role | Params | Tables | Description |
|---|---|---|---|---|---|
| `user/change-password.php` | `POST` | Session | `currentPassword`, `newPassword` | `nguoidung` | Change password |
| `user/get-password-cooldown.php` | `GET` | Session | — | `nguoidung` | Get password cooldown |
| `user/get-update-cooldown.php` | `GET` | Session | — | `nguoidung` | Get update cooldown |
| `user/get-user-profile.php` | `GET` | Session | — | `nguoidung`, `benhnhan`, `bacsi`, `chuyenkhoa` (+2) | Get user profile |
| `user/process-password-reset.php` | `POST` | role: `quantri` | `requestId`, `action` | `doimatkhau`, `nguoidung`, `thongbaobenhnhan`, `benhnhan` (+2) | Process password reset |
| `user/request-otp-email.php` | `GET` | Session | — | `nguoidung` | Request otp email |
| `user/request-otp.php` | `GET` | Session | — | — | Request otp |
| `user/request-password-reset.php` | `GET` | Session | — | `doimatkhau` | Request password reset |
| `user/update-avatar.php` | `POST` | Session | `avatar` | `nguoidung` | Update avatar |
| `user/update-profile.php` | `POST` | Session | `soDienThoai`, `soTheBHYT`, `gioiTinh`, `moTa` | `nguoidung`, `benhnhan`, `bacsi` | Update profile |
| `user/verify-otp-email-reset.php` | `POST` | Session | `otp`, `newPassword` | `nguoidung` | Verify otp email reset |
| `user/verify-otp-reset.php` | `POST` | Session | `otp`, `newPassword` | `nguoidung` | Verify otp reset |

### Payment Gateway (`api/payment/`) (2)

| Endpoint | Method | Auth / Role | Params | Tables | Description |
|---|---|---|---|---|---|
| `payment/vnpay-ipn.php` | `GET/POST` | VNPAY HMAC | — | — | VNPAY server-to-server IPN webhook |
| `payment/vnpay-return.php` | `GET/POST` | VNPAY HMAC | — | — | VNPAY browser return redirect handler |

<!-- API-INDEX:END -->

---

## Tier 2: Critical Endpoint Reference

### Authentication & OTP

#### `POST auth/login.php`
Authenticates by `tenDangNhap`, `soDienThoai`, or `email` against `nguoidung` (`isDeleted = 0`, `trangThai <> 'Khóa'`). Supports bcrypt verification and auto-upgrades legacy plaintext passwords to `password_hash(..., PASSWORD_DEFAULT)`. Populates `$_SESSION['id']`, `$_SESSION['vaiTro']`, `$_SESSION['tenDangNhap']`.

- **Request:**
  ```json
  { "username": "patient01", "password": "secret" }
  ```
- **Response (`200`):**
  ```json
  { "success": true, "message": "Đăng nhập thành công", "role": "benhnhan" }
  ```

#### `POST auth/request-register-otp.php` & `POST auth/register.php`
1. `request-register-otp.php` takes `{ "email": "..." }`, checks uniqueness in `nguoidung`, enforces a **60s cooldown** (`$_SESSION['register_otp_last_request']`), stores a 6-digit OTP in session (**5-minute TTL**), and sends email via Brevo (`auth_register_otp`).
2. `register.php` validates `{ fullname, phone, email, gender, birthdate, username, password, otp?, bhyt? }` (gender: `nam | nu | khac`, BHYT: 15 uppercase alphanumeric chars, password >= 6 chars) and creates rows in `nguoidung` and `benhnhan`.

#### `POST auth/forgot-password.php` & `POST auth/reset-password.php`
1. `forgot-password.php` takes `{ "email": "..." }` for active `nguoidung` (`trangThai = 'Hoạt Động'`), enforces **60s cooldown**, stores 6-digit OTP in `$_SESSION['forgot_otp']` (**3-minute TTL**), and dispatches `auth_forgot_otp`.
2. `reset-password.php` takes `{ "email", "otp", "newPassword" }` (`strlen >= 6`), updates `nguoidung.matKhau` and `ngayCapNhatMatKhau = NOW()`, and sends confirmation mail.

---

### Patient Booking, AI Triage & Portal

#### `POST patient/ai-suggest-specialty.php`
Public endpoint routing symptom descriptions to **AnythingLLM** (`src/config/llm.php`) constrained by live `chuyenkhoa` rows from MySQL.

- **Request:**
  ```json
  { "symptoms": "Đau đầu âm ỉ 3 ngày kèm chóng mặt", "mode": "expert" }
  ```
  - `symptoms`: 5–1000 chars (`400` if out of range).
  - `mode`: `fast` (workspace `eden-fast`, max 2 suggestions), `expert` (default, `eden-reason`, max 3), or `deep` (`eden-deep`, max 3).
- **Response (`200`):**
  ```json
  {
    "success": true,
    "type": "suggestions",
    "mode": "expert",
    "suggestions": [
      { "maChuyenKhoa": "NTK", "tenChuyenKhoa": "Nội Thần Kinh", "lyDo": "...", "doTinCay": 88 }
    ],
    "loiKhuyen": "..."
  }
  ```
- **Fallback:** If LLM text cannot be parsed as JSON, returns `type: "text"` with `suggestions: []` and raw `message`.

#### `POST patient/create-appointment.php` (`role: benhnhan`)
Creates a confirmed appointment (`lichkham.trangThai = 'Đã đặt'`) in a DB transaction.

- **Request:** `{ "maBenhNhan", "maBacSi", "ngayKham": "YYYY-MM-DD", "maCa": 1, "maSuat": 5, "maGoi": 1, "ghiChu"?: "..." }`
- **Guards:** Rejects past dates, Sundays (`isDefaultWorkingScheduleDate`), inactive/deleted doctors, doctor leave (`ngaynghi`), doctor slot overlap, patient time overlap, and inactive packages (`goikham.isActive = 1`).
- **Side effects:** Inserts `lichkham`; if `maGoi` is set, creates unpaid `hoadon` (`trangThai = 'Chưa thanh toán'`); sends transactional booking emails. Returns `{ "success": true, "maLichKham": 123 }`.

#### `POST patient/create-appointment-vnpay.php` (`role: benhnhan`)
Same overlap/schedule guards as above, except `maGoi` is required, `lichkham.trangThai` starts as `'Chờ'` (held), and an unpaid `hoadon` is created before generating a signed VNPAY sandbox URL.

- **Response (`200`):**
  ```json
  {
    "success": true,
    "message": "Đã giữ chỗ và tạo URL thanh toán",
    "data": {
      "maLichKham": 124,
      "maHoaDon": 45,
      "soTien": 200000,
      "paymentUrl": "https://sandbox.vnpayment.vn/paymentv2/vpcpay.html?...",
      "paymentExpiresAt": "2026-11-27T17:25:00+07:00"
    }
  }
  ```
- **Hold expiry:** Unpaid `'Chờ'` bookings older than `VNPAY_HOLD_MINUTES` (default `15`) are cancelled by `src/cron/auto-cancel-expired-appointments.php`.

#### `POST patient/cancel-appointment.php` & `POST patient/reschedule-appointment.php` (`role: benhnhan`)
- **Cancel:** `{ "maLichKham": 123, "lyDo": "..." }`. Verifies ownership; rejects `'Hủy'` and `'Hoàn thành'`; sets `trangThai = 'Hủy'`, `nguoiHuy = 'benhnhan'`. Restores slot availability (`restored: true`) only if cancelled `>= 12` hours before `ngayKham + gioBatDau`.
- **Reschedule:** `{ "maLichKham": 123, "ngayKham": "YYYY-MM-DD", "maCa": 1, "maSuat": 6 }`. Only `'Đã đặt'` appointments with `soLanDoiLich < 1` and outside the cutoff hours (`getAppointmentRescheduleLimitHours()`) can be rescheduled; checks doctor/patient overlaps.

#### `GET patient/get-medical-records.php` & `GET patient/get-record-detail.php` (`role: benhnhan`)
Returns completed medical records (`hosobenhan.trangThai = 'Đã hoàn thành'`, `isDeleted = 0`) owned by the logged-in patient, **filtering paraclinical results strictly to `ket_qua_can_lam_sang.trangThai = 'Đã duyệt'`** (unapproved/draft results are never exposed to patients), plus prescription dispensing status and billing summary.

---

### Staff Operations (RBAC-Protected)

#### `GET staff/get-my-permissions.php` (`role: nhanvien`)
Returns the logged-in staff profile, assigned RBAC roles (`nhanvien_nhom_quyen`), flat permission list (`nhanvien_quyen`), `isDemo` flag, `modules` for sidebar rendering, and `defaultRoute`.

#### `POST staff/check-in.php` (`perm: reception.checkin`)
- **Request:** `{ "maLichKham": 123, "ghiChu"?: "..." }`
- **Behavior:** Locks `lichkham` (`FOR UPDATE`), requires `ngayKham === today` and `trangThai === 'Đã đặt'`, prevents duplicate check-in, computes next FIFO `soThuTu` per `(maBacSi, ngay)` with `FOR UPDATE`, and inserts into `hangdoikham` (`trangThai = 'Đang chờ'`).
- **Response (`200`):** `{ "success": true, "maHangDoi": 10, "soThuTu": 4, "soNguoiTruoc": 3 }`

#### `POST staff/save-nursing-screening.php` (`perm: nursing.screen`)
- **Request:** `{ "maHangDoi": 10, "action": "draft" | "transfer", "mach"?: 75, "huyetApTamThu"?: 120, "huyetApTamTruong"?: 80, "nhietDo"?: 36.8, "spo2"?: 98, "nhipTho"?: 18, "canNang"?: 65.5, "chieuCao"?: 170, "diUng"?: "...", "canhBaoLamSang"?: "...", "ghiChu"?: "..." }`
- **Validation (`422`):** Enforces clinical ranges (`mach` 30–220, systolic 50–260 > diastolic 30–160, `nhietDo` 34.0–42.5, `spo2` 50–100, `nhipTho` 6–60, `canNang` 1–300, `chieuCao` 30–250) and requires at least one field.
- **Side effects:** Inserts/updates `sang_loc_dieu_duong` (`Đã sàng lọc` for `draft`, `Đã chuyển bác sĩ` for `transfer`). Read-only visible to doctors in `doctor/get-record-detail.php`.

#### `POST staff/save-paraclinical-result.php` (`perm: cls.xet_nghiem.perform | cls.cdha.perform | cls.noi_soi.perform`)
- **Request:** `{ "maChiTietChiDinh": 55, "action": "draft" | "submit", "ketLuan": "...", "nhanXet"?: "...", "deNghi"?: "...", "chiSoKetQua"?: {...}, "tepDinhKem"?: [{ "url": "...", "title"?: "...", "mimeType"?: "...", "sizeBytes"?: 102400 }] }`
- **Guards (`422`/`403`):** Verifies technician holds the exact permission matching `dichvu_can_lam_sang.quyenThucHien`; limits `chiSoKetQua` (<= 100 keys, <= 64 KB) and `tepDinhKem` (<= 5 items, JPG/PNG/WEBP/PDF, <= 10 MB, valid `http(s)://` or safe `/DO_AN/` / `uploads/` relative path).
- **Side effects:** `submit` sets `ket_qua_can_lam_sang.trangThai = 'Chờ duyệt'`, updates `chi_dinh_chi_tiet.trangThai = 'Có kết quả'`, closes `hangdoi_dichvu` (`Hoàn thành`), appends `ket_qua_lich_su`, and recomputes `hosobenhan.trangThaiQuyTrinh`.

#### `POST staff/dispense-prescription.php` (`perm: pharmacy.dispense`)
- **Request:**
  ```json
  {
    "maDonThuoc": 9,
    "clientRequestId": "uuid-or-idempotency-key",
    "huongDanSuDung": "Uống sau ăn",
    "ghiChu": "...",
    "items": [{ "chiTietDonThuocId": 12, "soLuongPhat": 10 }]
  }
  ```
- **Atomicity & Idempotency:** Checks `phieu_phat_thuoc.clientRequestId` (`UNIQUE`) to replay prior result (`200`, `idempotentReplay: true`) without double-deducting stock. Locks `thuoc` rows with `SELECT ... FOR UPDATE`, ensures `thuoc.soLuongTon >= soLuongPhat` and `soLuongDaPhat + soLuongPhat <= soLuong`, deducts `thuoc.soLuongTon`, logs `medicine_stock_log`, creates `phieu_phat_thuoc` (`201`), and transitions `donthuoc.trangThaiPhat` to `Đã phát một phần` or `Đã phát đủ`.

#### `POST staff/pay-invoice.php` (`perm: billing.collect`)
- **Request:**
  ```json
  {
    "maLichKham": 123,
    "itemKeys": ["kham:123", "cls:55", "thuoc:9"],
    "phuongThuc": "TienMat",
    "clientRequestId": "bill-uuid-123",
    "ghiChu": ""
  }
  ```
- **Behavior:** Idempotent via `hoadon.clientRequestId`. Locks `lichkham`, `hoadon`, and `hoadon_chitiet` (`FOR UPDATE`) so no line item can be double-paid. Excludes cancelled CLS orders and un-dispensed prescriptions. For `TienMat`, marks `hoadon` and `hoadon_chitiet` paid immediately; for `VNPAY`, creates pending invoice and returns `paymentUrl`.

---

### Doctor Clinical Loop

#### `POST doctor/create-record.php` (`role: bacsi`)
Creates a draft `hosobenhan` (`trangThai = 'Chưa hoàn thành'`, `trangThaiQuyTrinh = 'Đang khám'`) for an active `lichkham` belonging to the doctor (one active record per appointment).

#### `POST doctor/create-order.php` (`role: bacsi`)
- **Request:** `{ "maHoSo": "HS...", "doUuTien"?: "Bình thường" | "Ưu tiên" | "Khẩn", "ghiChuLamSang"?: "...", "services": [{ "maDichVu": 1, "batBuoc"?: true, "doUuTien"?: "...", "ghiChu"?: "..." }] }`
- **Side effects:** Inserts `chi_dinh_can_lam_sang` + `chi_dinh_chi_tiet` (`Đang chờ`), allocates daily queue numbers in `hangdoi_dichvu` per `(nhomDichVu, CURDATE())` with `FOR UPDATE`, and updates `hosobenhan.trangThaiQuyTrinh` (`Chờ thực hiện CLS`).

#### `POST doctor/review-paraclinical-result.php` (`role: bacsi`)
- **Request:** `{ "maChiTietChiDinh": 55, "action": "approve" | "redo", "lyDoYeuCauLamLai"?: "..." }`
- **Behavior:** Only the ordering or record-owning doctor may review. `approve` locks result (`Đã duyệt`) and order (`Đã duyệt`), unlocking visibility for the patient portal. `redo` requires `lyDoYeuCauLamLai` (`422`), reverts result to `Yêu cầu làm lại` and order to `Đang thực hiện`, logs `ket_qua_lich_su`, and re-queues if needed.

#### `POST doctor/update-record.php` (`role: bacsi`)
- **Request:** `{ "maHoSo": "HS...", "action": "draft" | "complete", "chanDoan": "...", "dieuTri": "...", "ghiChu"?: "...", "loiDanBacSi"?: "...", "medicines"?: [{ "maThuoc": 1, "soLuong": 10, "lieuDung": "2 viên/ngày" }] }`
- **Guards & Transitions:**
  - `complete` requires non-empty `chanDoan` and `dieuTri`, AND all non-cancelled CLS orders to be resolved (all mandatory orders `Đã duyệt`; any unresolved optional orders return `422` with `code: "CLINICAL_ORDERS_INCOMPLETE"`).
  - **Idempotent completion:** If already `'Đã hoàn thành'`, returns `{ "success": true, "alreadyCompleted": true }` without duplicate notifications/emails.
  - **Stock split:** On `complete`, sets `donthuoc.trangThaiPhat = 'Chờ phát'` (if medicines > 0) and **does NOT deduct `thuoc.soLuongTon`** (pharmacist deducts at dispensing). Syncs `lichkham.trangThai = 'Hoàn thành'` and `hangdoikham.trangThai = 'Hoàn thành'`.

---

### Payment Gateway (VNPAY)

#### `GET|POST payment/vnpay-return.php` & `GET|POST payment/vnpay-ipn.php`
Both delegate to `vnpay_process_callback($conn, $_REQUEST)` in `src/includes/vnpay.php`, verifying `vnp_SecureHash` (HMAC-SHA512), `vnp_TxnRef` (`maHoaDon`), and `vnp_Amount`:
- **On success (`vnp_ResponseCode === '00'`):** Marks `hoadon` (and linked `hoadon_chitiet` if `TongHop`) as `'Đã thanh toán'`, stores `vnp_TransactionNo`, transitions held `lichkham` (`'Chờ'` -> `'Đã đặt'`), and sends payment status email.
- `vnpay-return.php` redirects (`302`) browser to `APP_BASE_URL/lich-kham-ca-nhan.html?payment=vnpay&status=...`.
- `vnpay-ipn.php` returns JSON `{ "RspCode": "00", "Message": "Confirm Success" }`.

---

### Background Cron Jobs (`src/cron/`)

| Script | Schedule / Trigger | Behavior |
|---|---|---|
| `src/cron/auto-cancel-expired-appointments.php` | Periodic (CLI or HTTP with optional `CRON_HTTP_KEY`) | 1) Cancels unpaid VNPAY `'Chờ'` bookings older than `VNPAY_HOLD_MINUTES` (default 15 min) and sends cancellation emails.<br>2) Cancels uncompleted bookings with `ngayKham <= CURDATE()` and `trangThai NOT IN ('Hoàn thành', 'Hủy')`. |
| `src/cron/send-appointment-reminders.php` | Periodic (CLI or HTTP) | Sends reminder emails for `'Đã đặt'` appointments in two windows: **24h** (`1410–1470` min before slot) and **2h** (`90–150` min before slot). Logs to `src/cron/logs/`. |
