# MEMORY.md — Eden Health Persistent Agent Memory

_Last updated: 2026-11-30 by Antigravity_
_Rule: Every AI agent MUST update Sections 1, 2, and 7 before ending a session._

---

## 1. Current Status

- **Foundation & RBAC (Tasks 1–3):** Done. State machine contract (`src/includes/clinical-state-contract.php`), CLS catalog (`17` services), DB migrations (`001`–`005`), and 8-permission staff RBAC (`src/includes/staff-permission.php`) implemented.
- **Clinical Loop (Tasks 4–7):** Done. Nurse screening (`dieu-duong.html`), doctor CLS ordering/cancellation (`doctor/create-order.php`, `cancel-order.php`), shared CLS workspace (`can-lam-sang.html`), doctor result review (`review-paraclinical-result.php`), and idempotent record completion (`doctor/update-record.php`).
- **Pharmacy, Billing & Portal (Tasks 8–10):** Done. Prescribing decoupled from stock deduction; pharmacist dispensing (`phat-thuoc.html`), consolidated cashier billing (`thu-ngan.html`), patient portal approved-CLS filtering, operational report & audit logs (`admin/operational-report.php`).
- **Existing Core Modules:** Auth/OTP, patient booking + VNPAY sandbox, 1-time reschedule, doctor monthly schedule/leave presets, AI specialty triage (`AnythingLLM`), Brevo email notifications, and cron jobs.

---

## 2. Next Up

See `tasks/todo.md` for full checklists. Remaining verification & polish items:
1. Complete formal state-machine sign-off review with domain owner (`tasks/todo.md` Task 1).
2. Verify `dieu-duong.html` mobile/desktop responsiveness and vital-sign validation UX (`tasks/todo.md` Task 4).
3. Run live end-to-end 5-role clinic demo (reception -> nurse -> doctor -> CLS -> pharmacist -> cashier) against XAMPP MySQL (`datlichkham` currently has `0` rows in new CLS/dispensing/screening tables).
4. Audit/move hardcoded fallback keys in `src/config/llm.php` and `src/includes/vnpay.php` to `.env`-only before any public repo push.

---

## 3. Architecture Decisions (ADR Log)

- **2026-08-19 — AnythingLLM over direct Ollama calls:** Routed `ai-suggest-specialty.php` through AnythingLLM workspaces (`eden-fast`, `eden-reason`, `eden-deep`) so RAG clinical context can be swapped per mode without changing PHP code.
- **2026-11 — Keep `nguoidung.vaiTro = 'nhanvien'` + DB RBAC:** Avoided expanding the `vaiTro` ENUM for nurse/CLS/pharmacist/cashier to prevent breaking `require_role()` across 100+ existing endpoints; sub-roles live in `nhanvien_nhom_quyen` / `nhanvien_quyen`.
- **2026-11 — Shared `hangdoi_dichvu` & `can-lam-sang.html?nhom=...`:** Used one queue and UI parameterized by `nhomDichVu` (`xet-nghiem`, `chan-doan-hinh-anh`, `noi-soi`) instead of duplicating tables/pages.
- **2026-11 — Decouple prescribing from stock deduction:** Doctors create `donthuoc` (`Đã kê` -> `Chờ phát`); `thuoc.soLuongTon` is only deducted atomically (`SELECT ... FOR UPDATE` + `clientRequestId`) when the pharmacist dispenses in `phat-thuoc.html`.
- **2026-11 — Idempotent record completion & CLS approval gate:** `doctor/update-record.php` locks `hosobenhan` + `chi_dinh_chi_tiet`, blocks completion (`422`) until mandatory CLS orders are `Đã duyệt`, and short-circuits duplicate completion requests.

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

- **2026-11-30 (Antigravity):** Refactored AnythingLLM AI specialty triage (`src/includes/llm-service.php` with per-request `sessionId` + `reset`, `src/api/patient/ai-suggest-specialty.php` sending clean symptom-only RAG queries while rules live in AnythingLLM Workspace System Prompt). Verified `7/9` test cases with valid JSON after fixing LF chunking (`Chunk Size 1300`, `Overlap 0`, `Top N 3`, `num_ctx >= 4096`).
- **2026-11-27 (Antigravity):** Created `MEMORY.md`, `API.md` (with `tools/gen-api-index.php`), `AGENTS.md`, `src/.env.example`, `src/config/llm.example.php`; rewrote `README.md` against live XAMPP `datlichkham` schema; hardened `.gitignore`.
- **Recent commits (`Tasks 1–10`):** `26d8baf` (Task 10 patient portal/reports/audit) ← `ef54eea` (Task 9 cashier) ← `801979a` (Task 8 pharmacy dispensing) ← `a34b6bd` (Task 7 CLS review & idempotent completion) ← `f2dfcca`–`eb22e9b` (Tasks 1–6 clinical state machine, RBAC, nursing, CLS orders & UI).
