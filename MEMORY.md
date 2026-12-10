# MEMORY.md — Eden Health Persistent Agent Memory

_Last updated: 2026-12-10 by Antigravity_
_Rule: Every AI agent MUST update Sections 1, 2, and 7 before ending a session._

---

## 1. Current Status

- **Foundation & RBAC (Tasks 1–3):** Done. State machine contract (`src/includes/clinical-state-contract.php`), CLS catalog (`17` services), DB migrations (`001`–`005`), and 8-permission staff RBAC (`src/includes/staff-permission.php`) implemented.
- **Clinical Loop (Tasks 4–7):** Done. Nurse screening (`dieu-duong.html`), doctor CLS ordering/cancellation (`doctor/create-order.php`, `cancel-order.php`), shared CLS workspace (`can-lam-sang.html`), doctor result review (`review-paraclinical-result.php`), and idempotent record completion (`doctor/update-record.php`).
- **Pharmacy, Billing & Portal (Tasks 8–10):** Done. Prescribing decoupled from stock deduction; pharmacist dispensing (`phat-thuoc.html`), consolidated cashier billing (`thu-ngan.html`), patient portal approved-CLS filtering, operational report & audit logs (`admin/operational-report.php`).
- **UI Consistency, Tabbed Layouts & Anti-Flicker Polish:** Done. Standardized `DESIGN.md` horizontal/vertical/modal tabs + no-count-up + anti-flicker rules; synced `Inter` font and flat `DESIGN.md` tokens across all Doctor, Staff, and Admin shells/pages; converted `ho-so-benh-an-ca-nhan.html`, `ho-so-benh-an.html` modals, `dashboard-admin.html`, `thong-ke.html`, and `quan-ly-lich-bieu.html` to tabs; moved `lich-kham.html` date navigation inline; eliminated sidebar/avatar flicker via `sessionStorage` sync mounting + DOM diffing; removed all count-up `setInterval` animations.
- **QA / Manual Testing Readiness:** Prepared idempotent CLI test-fixture setup/reset script (`tools/setup-clinical-test-data.php`), seeded live local `datlichkham` with 3 dated test encounters + 1 low-stock test medicine (`[TEST_T1_T10]`), wrote end-to-end test checklist (`tasks/test-todo-tasks-1-10.md`), and fixed QA bugs `BUG-01` & `BUG-02` in `tasks/bugs.md`.
- **Existing Core Modules:** Auth/OTP, patient booking + dual payment options (Direct pay-at-clinic via `create-appointment.php` + VNPAY sandbox via `create-appointment-vnpay.php`), 1-time reschedule, doctor monthly schedule/leave presets, AI specialty triage (`AnythingLLM`), Brevo email notifications, and cron jobs.
- **Admin Staff Management (`quan-ly-nhan-vien.html`):** Done. Added Admin CRUD + RBAC role assignment (`get-all-staff.php`, `create-staff.php`, `update-staff.php`, `delete-staff.php`), account lock/unlock (`toggle-lock-account.php`), avatar upload (`upload-avatar.php?scope=staff`), `quan-ly-nhan-vien.html`, and Admin sidebar/dashboard navigation (`sidebar-admin.html`, `sidebar-admin.js` cache key `eden_sidebar_html_admin_v2`, `dashboard-admin.html`).
- **Trigger Removal & Schedule Enhancements (Option A):** Done. Removed all 8 legacy MySQL triggers (`src/database/migrations/006_remove_triggers_and_schedule_enhancements.sql`) and replaced them with PHP helpers (`src/includes/validation-helper.php`, `src/includes/notification-events.php`); eliminated Admin leave-notification spam (1 consolidated summary notification per monthly schedule save); added doctor Sunday opt-in (`lich_lam_viec_chunhat`), past/today edit cutoff, booked-count badges, quick-select presets, Admin shift-cancellation approval (`yeu_cau_huy_ca` + `quan-ly-lich-bieu.html` tabs), and documented future Option B (Whitelist `lich_lam_viec_bacsi`) in shared `ROADMAP.md`.
- **Codex workflow:** GPT-6.2 Sol at Medium was recommended for routine UI, API, and bug fixes. Use higher effort when tracing failures across layers or reviewing state transitions and transactions.

---

## 2. Next Up

See `tasks/todo.md` and `tasks/test-todo-tasks-1-10.md` for full checklists. Remaining verification & polish items:
1. Perform live browser visual/interactive smoke check across Patient, Doctor, Staff, and Admin portals (including `dat-lich.html` dual payment options, `thu-ngan.html` direct-pay vs partial-pay filtering & stage badges, `lich-kham-ca-nhan.html`, `check-in.html`, and `quan-ly-nhan-vien.html` with XAMPP Apache + MySQL running).
2. Run through the manual QA checklist in `tasks/test-todo-tasks-1-10.md` (end-to-end Happy Path Ca #1 + RBAC/edge-case/idempotency Ca #2 & #3) with XAMPP Apache + MySQL running.
3. Complete formal state-machine sign-off review with domain owner (`tasks/todo.md` Task 1).
4. Verify `dieu-duong.html` mobile/desktop responsiveness and vital-sign validation UX (`tasks/todo.md` Task 4).
5. Audit/move hardcoded fallback keys in `src/config/llm.php` and `src/includes/vnpay.php` to `.env`-only before any public repo push.

For upcoming QA, start with Sol Medium for reproducible fixes and use Sol High when diagnosing interactions across the UI, API, and database.

---

## 3. Architecture Decisions (ADR Log)

- **2026-08-19 — AnythingLLM over direct Ollama calls:** Routed `ai-suggest-specialty.php` through AnythingLLM workspaces (`eden-fast`, `eden-reason`, `eden-deep`) so RAG clinical context can be swapped per mode without changing PHP code.
- **2026-11 — Keep `nguoidung.vaiTro = 'nhanvien'` + DB RBAC:** Avoided expanding the `vaiTro` ENUM for nurse/CLS/pharmacist/cashier to prevent breaking `require_role()` across 100+ existing endpoints; sub-roles live in `nhanvien_nhom_quyen` / `nhanvien_quyen`.
- **2026-11 — Shared `hangdoi_dichvu` & `can-lam-sang.html?nhom=...`:** Used one queue and UI parameterized by `nhomDichVu` (`xet-nghiem`, `chan-doan-hinh-anh`, `noi-soi`) instead of duplicating tables/pages.
- **2026-11 — Decouple prescribing from stock deduction:** Doctors create `donthuoc` (`Đã kê` -> `Chờ phát`); `thuoc.soLuongTon` is only deducted atomically (`SELECT ... FOR UPDATE` + `clientRequestId`) when the pharmacist dispenses in `phat-thuoc.html`.
- **2026-11 — Idempotent record completion & CLS approval gate:** `doctor/update-record.php` locks `hosobenhan` + `chi_dinh_chi_tiet`, blocks completion (`422`) until mandatory CLS orders are `Đã duyệt`, and short-circuits duplicate completion requests.
- **2026-12-06 — Remove all 8 DB triggers in favor of PHP helpers & Option A scheduling:** Dropped all 8 triggers (avoiding `DEFINER` hosting issues and per-row Admin notification spam during monthly schedule saves), centralized validation/in-app notifications in `src/includes/validation-helper.php` and `src/includes/notification-events.php`, added `lich_lam_viec_chunhat` (Sunday opt-in) and `yeu_cau_huy_ca` (Admin approval when cancelling shifts with booked appointments), and deferred full Whitelist scheduling (Option B) to `ROADMAP.md`.

---

## 4. Critical Business Rules

- **Appointment lifecycle (`lichkham.trangThai`):** `Chờ` (VNPAY hold) -> `Đã đặt` -> `Hoàn thành` | `Hủy`. Cancellation `>= 12h` prior restores the slot; rescheduling is allowed **once** (`soLanDoiLich < 1`) outside cutoff hours; Sundays are off by default.
- **VNPAY holds & cron:** Unpaid `Chờ` appointments expire after `VNPAY_HOLD_MINUTES` (`15` min default) and are cancelled by `src/cron/auto-cancel-expired-appointments.php`. Reminders run at `24h` (`1410–1470` min) and `2h` (`90–150` min).
- **Patient data visibility:** `patient/get-medical-records.php` and `get-record-detail.php` ONLY return `hosobenhan.trangThai = 'Đã hoàn thành'` and `ket_qua_can_lam_sang.trangThai = 'Đã duyệt'`.
- **Billing integrity:** Consolidated invoices (`hoadon_chitiet`) exclude cancelled CLS orders and un-dispensed prescriptions; `hoadon.clientRequestId` prevents double collection.
- **Stock safety:** `thuoc.soLuongTon` must never go negative; `phieu_phat_thuoc.clientRequestId` prevents double deduction on retries.

---

## 5. Gotchas & Environment Traps

- **Cross-origin cookies (Live Server `:5500` vs Apache `:80`):** Frontend JS must send `credentials: 'include'`; CORS allowlist is in `src/config/cors.php`.
- **Env loading (`src/config/app-env.php`):** Loads `src/.env`, and only loads `src/.env_host` when `HTTP_HOST` is non-localhost. `APP_ENV === 'host'` enables `Secure` session cookies and hides SQL error details.
- **Local-only folders:** `docs/`, `src/database/migrations/`, `.agents/`, and `.codegraph/` are git-ignored — root docs must never assume `docs/` exists on a fresh clone.
- **Legacy vs modern API style:** Newer APIs (`src/includes/api-helper.php`) use `api_success`/`api_error` with proper HTTP codes; legacy endpoints sometimes return HTTP `200` with `success: false` and top-level fields.
- **Trackable secrets:** `src/config/llm.php` and `src/includes/vnpay.php` still contain literal key strings in git; do not copy those values into docs or logs.

---

## 6. Environment & Secrets Inventory

_(Names and locations only — NEVER store real secret values here)_

- **Config files:** `src/.env`, `src/.env_host`, `src/config/db-config.php`, `src/config/mail.php`, `src/config/cloudinary.php`, `src/config/llm.php`, `src/includes/vnpay.php`.
- **Env variables:** `APP_ENV`, `APP_BASE_URL`, `APP_API_BASE_URL`, `DB_HOST`, `DB_USER`, `DB_PASS`, `DB_NAME`, `HOST_DB_HOST`, `HOST_DB_USER`, `HOST_DB_PASS`, `HOST_DB_NAME`, `BREVO_API_KEY`, `MAIL_FROM_NAME`, `MAIL_FROM_EMAIL`, `MAIL_TIMEOUT`, `MAIL_DEBUG`, `CLOUDINARY_CLOUD_NAME`, `CLOUDINARY_API_KEY`, `CLOUDINARY_API_SECRET`, `CLOUDINARY_FOLDER`, `CORS_DEFAULT_ORIGIN`, `CORS_ALLOWED_ORIGINS`, `VNPAY_TMNCODE`, `VNPAY_HASH_SECRET`, `VNPAY_PAYMENT_URL`, `VNPAY_ORDER_TYPE`, `VNPAY_LOCALE`, `VNPAY_CURRENCY`, `VNPAY_HOLD_MINUTES`, `CRON_HTTP_KEY`.

---

## 7. Session Changelog

- **2026-12-10 (Antigravity):** Added dual payment options (Direct pay-at-clinic vs Online VNPAY) in `src/dat-lich.html` and aligned all related workflows: enforced session patient ownership + explicit `DatLich` `loaiHoaDon`/`phuongThuc`/`ghiChu` in `create-appointment.php` and `create-appointment-vnpay.php`; updated `billing-helper.php`, `get-billing-queue.php`, `pay-invoice.php`, `thu-ngan.html`, and `thu-ngan.js` (Option A: future direct-pay bookings remain visible with encounter-stage badges, exclude `'Chờ'` VNPAY holds and abandoned `TongHop` drafts, separate `Chờ thu` vs `Thanh toán một phần` chip sub-filters, friendly method labels); fixed `get-dashboard-summary.php` `paidToday` (`COALESCE(thoiGianThanhToan, ngayTao)`) and `unpaidInvoices` filters; added consultation payment badges and VNPAY return toast in `get-appointments.php` + `lich-kham-ca-nhan.html`; added payment badges in `get-today-list.php`, `search-patient.php`, `check-in.html`, and `check-in.js`; updated `mail-events.php` booking/payment method wording and `ho-so-benh-an-ca-nhan.html` method labels. Verified `php -l` (10 PHP files), `node --check` (2 JS files), inline HTML JS syntax (3 HTML files), and regenerated `API.md` (183 endpoints); live DB smoke test deferred because local XAMPP MySQL was stopped.
- **2026-12-09 (Antigravity):** Rewrote `docs/tong_ket.txt` (Sections `4.1 Kết quả đạt được`, `4.2 Đánh giá hệ thống`, `4.3 Hướng phát triển`) for Đồ án 4 based on all changes since commit `a9eb8d768e9b9a4133e927701068aa9e6a3bb597` (end-to-end clinical workflow & state machine, DB-backed staff RBAC, nurse screening, shared CLS queue/results & doctor approval gate, decoupled pharmacy dispensing, consolidated cashier billing + hardened VNPay, AnythingLLM+Ollama RAG triage optimization, Admin staff management & operational/audit reporting, DB trigger removal + Option A scheduling/Sunday opt-in/shift-cancel approval, `DESIGN.md` UI overhaul, and updated Đồ án 4 limitations/roadmap).
- **2026-12-08 (Antigravity):** Compacted both `ERD (Cập nhật)` (`ERD-Updated-2026-12`: `3500×2600` -> `1760×1680`, `50.5%` fill, `35px` margins, 38 tables, 52 orthogonal edges) and `Class (Cập nhật)` (`Class-Updated-2026-12`: `3400×2800` -> `1600×1690`, `45.5%` fill, `40px` margins, 35 UML classes, 49 orthogonal edges, 90 multiplicity labels) in local `docs/drawio/do_an_cntt.drawio` for thesis report insertion; verified 0 overlaps, 0 box crossings, 0 collinear overlaps, 0 semantic/content diffs, and valid XML across all 49 tabs.
- **2026-12-06 (Antigravity):** Added Admin Staff Management (`src/quan-ly-nhan-vien.html`) with 4 RBAC-aware endpoints (`src/api/admin/get-all-staff.php`, `create-staff.php`, `update-staff.php`, `delete-staff.php`) and `scope=staff` support in `upload-avatar.php`; wired into `sidebar-admin.html`, `sidebar-admin.js` (bumped `SIDEBAR_HTML_CACHE_KEY` to `eden_sidebar_html_admin_v2`), `login.html`, and `dashboard-admin.html`; ran `php -l` on all 5 PHP files, JS syntax check via `node --check`, and regenerated `API.md` (183 endpoints). Live DB/browser check pending XAMPP MySQL start.
- **2026-12-06 (Antigravity):** Implemented Option A scheduling improvements & removed all 8 DB triggers: created shared `ROADMAP.md` documenting Option B (Whitelist `lich_lam_viec_bacsi` + monthly approval); applied idempotent migration `006_remove_triggers_and_schedule_enhancements.sql` (dropped all 8 triggers, added `ngaynghi.loaiNghi`, `lich_lam_viec_chunhat`, `yeu_cau_huy_ca`, `thongbaoadmin.maYeuCauHuyCa`); created `src/includes/validation-helper.php` and `src/includes/notification-events.php` and wired them across all affected endpoints; upgraded `schedule-management.php`, `doctor/save-work-schedule.php`, `doctor/request-leave.php`, and all 7 patient booking/reschedule APIs for Sunday opt-in, past/today cutoff, and Admin approval on cancelling booked shifts; added 3 Admin APIs (`get-shift-cancel-requests.php`, `review-shift-cancel-request.php`, `get-doctors-monthly-schedule.php`), updated `lich-kham.html`, `quan-ly-lich-bieu.html`, and `thong-bao-admin.html`, verified 31 PHP files (`php -l`) + rolled-back DB smoke test, and regenerated `API.md` (179 endpoints).
- **2026-12-03 (Codex):** Compared Codex models and reasoning levels for Eden Health development against OpenAI documentation. Recommended Sol Medium as the day-to-day setting.
- **2026-12-02 (Antigravity):** Standardized UI across all roles per `DESIGN.md`: updated `DESIGN.md` with horizontal `.custom-tabs`, vertical `.vertical-tabs-shell`, modal `.modal-tabs`, anti-flicker shell, and no-count-up specs; converted `src/ho-so-benh-an-ca-nhan.html` to horizontal tabs + vertical sub-tabs + tabbed detail modal; synced `Inter` font & flat colors across all Doctor (`sidebar-doctor.css`, `dashboard-doctor.html`, `lich-kham.html`, `benh-nhan.html`, `ho-so-benh-an.html`, `thong-bao-bac-si.html`), Staff (`check-in.html`), and Admin (`sidebar-admin.css`, all 11 admin pages including deduplicating `quan-ly-lien-he.html`) views; integrated `lich-kham.html` date navigation inline; tabbed `#editModal` & `#recordModal` in `ho-so-benh-an.html`; tabbed `dashboard-admin.html`, `thong-ke.html`, and `quan-ly-lich-bieu.html`; implemented `sessionStorage` sync sidebar mount + DOM-diffed avatars across `sidebar-{nhanvien|doctor|admin}.js` (with cache invalidation in `login.html` & `tai-khoan-ca-nhan.html`); removed all count-up `animateNumber`/`initCounterAnimation` `setInterval` animations. Verified static audit across 27 HTML, 26 design, and 5 JS files.
- **2026-12-01 (Antigravity):** Fixed `BUG-01` (sequential check-in `STT` + per-doctor `STT khám #<soThuTu>` badge in `src/dieu-duong.html` & `src/assets/js/dieu-duong.js`) and `BUG-02` (structured CLS result rendering for `fields`, `sections`, `checklist` with Vietnamese labels/units/reference ranges in `src/ho-so-benh-an-ca-nhan.html`, plus `mauKetQuaMacDinh` returned from `src/api/patient/get-medical-records.php` and `src/api/patient/get-record-detail.php`). Regenerated `API.md` and marked both bugs resolved in `tasks/bugs.md`.
- **2026-12-01 (Antigravity):** Logged BUG-01 (duplicate per-doctor `soThuTu` display in `dieu-duong.html`) into `tasks/bugs.md`; diagnosed & cleanly repaired XAMPP MariaDB corruption (InnoDB future-LSN, corrupted `multi-master.info`, bad Space ID `0xFFFFFFFE` in `bacsi.ibd`) with 0 errors and all 39 `datlichkham` tables intact; added reusable safe recovery tool `tools/fix-xampp-mysql.ps1` + `tools/fix-xampp-mysql.bat`.
- **2026-12-01 (Antigravity):** Reviewed commits `eb22e9b..26d8baf` (Tasks 1–10), created repeatable local CLI fixture seeder/cleaner (`tools/setup-clinical-test-data.php`), seeded `datlichkham` with 3 test encounters + 1 low-stock test medicine (`[TEST_T1_T10]`), and wrote detailed manual/API QA checklist (`tasks/test-todo-tasks-1-10.md`).
- **2026-11-30 (Antigravity):** Refactored AnythingLLM AI specialty triage (`src/includes/llm-service.php` with per-request `sessionId` + `reset`, `src/api/patient/ai-suggest-specialty.php` sending clean symptom-only RAG queries while rules live in AnythingLLM Workspace System Prompt). Verified `7/9` test cases with valid JSON after fixing LF chunking (`Chunk Size 1300`, `Overlap 0`, `Top N 3`, `num_ctx >= 4096`).
- **2026-11-27 (Antigravity):** Created `MEMORY.md`, `API.md` (with `tools/gen-api-index.php`), `AGENTS.md`, `src/.env.example`, `src/config/llm.example.php`; rewrote `README.md` against live XAMPP `datlichkham` schema; hardened `.gitignore`.
- **Recent commits (`Tasks 1–10`):** `26d8baf` (Task 10 patient portal/reports/audit) ← `ef54eea` (Task 9 cashier) ← `801979a` (Task 8 pharmacy dispensing) ← `a34b6bd` (Task 7 CLS review & idempotent completion) ← `f2dfcca`–`eb22e9b` (Tasks 1–6 clinical state machine, RBAC, nursing, CLS orders & UI).
