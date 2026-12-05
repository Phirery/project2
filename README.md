# Eden Health — Clinic & Appointment Management System

> **Category:** IT Graduation Project (Healthcare Appointment, Clinical Workflow & Clinic Operations Platform).

---

## 🤖 For AI Agents

Read project context in this order before editing code:

1. `README.md` — Architecture map, roles, database overview, and conventions.
2. `MEMORY.md` — Current implementation status, next tasks, ADRs, business rules, and gotchas.
3. `API.md` — Complete 2-tier REST API reference (all 176 endpoints + critical payloads).
4. `DESIGN.md` — Mandatory clinical UI design system (tokens, typography, accessibility, components).
5. `tasks/todo.md` & `tasks/plan.md` — Active task checklist and clinic portal implementation plan.
6. `ROADMAP.md` — Shared backlog of planned future features and deferred architecture upgrades (e.g., Whitelist monthly doctor schedule + approval workflow).

- **Code discovery:** This repo is indexed with CodeGraph (`.codegraph/`). Run `codegraph explore "<symbol or question>"` (or use the `codegraph_explore` MCP tool) before grepping or reading multiple files.
- **Session handoff:** Update sections 1, 2, and 7 of `MEMORY.md` before finishing a session, and run `php tools/gen-api-index.php --write` whenever APIs change.

---

## 🚀 Quick Specs

- **Frontend:** Pure HTML5, CSS3, Vanilla JS (`src/*.html`, `src/assets/`, `src/components/`). Local dev via VS Code **Live Server** (`http://localhost:5500`).
- **Backend:** PHP 8.x REST APIs (`src/api/`) using MySQLi (`utf8mb4`), served via **XAMPP / Apache** (`http://localhost/DO_AN/src/`).
- **Database:** MySQL / MariaDB database **`datlichkham`**, managed via **phpMyAdmin** (`http://localhost/phpmyadmin`).
- **Local LLM Stack (AI Specialty Triage):**
  - Endpoint: `src/api/patient/ai-suggest-specialty.php` via `src/includes/llm-service.php`.
  - Runners: **AnythingLLM** (`http://localhost:3001`, workspaces `eden-fast`, `eden-reason`, `eden-deep`) backed by **Ollama** (`http://localhost:11434`, models `qwen2.5:3b`, `qwen3:4b`).
- **External Integrations:**
  - **Transactional Email:** Brevo API (`src/config/mail.php`, `src/includes/send-mail.php`, `src/includes/mail-events.php`).
  - **Cloud Media:** Cloudinary (`src/config/cloudinary.php`, `src/includes/cloudinary-upload.php`).
  - **Payments:** VNPAY Sandbox (`src/includes/vnpay.php`, `src/api/payment/`).
- **Production Deployment (Tested):** `https://domainex.id.vn` on 123host Shared Hosting (`APP_ENV=host`).

---

## 📂 Codebase Directory Map

```text
.
├── AGENTS.md                       # Concise rules for AI coding agents
├── API.md                          # 2-tier REST API reference (176 endpoints)
├── DESIGN.md                       # Clinical UI design tokens & component spec
├── MEMORY.md                       # Persistent project memory, ADRs, business rules & gotchas
├── README.md                       # Project map & developer setup
├── tasks/                          # Implementation plan (plan.md) & task list (todo.md)
├── docs/                           # Local-only reference docs & datasets (git-ignored)
├── tools/
│   └── gen-api-index.php           # Generates Tier 1 endpoint tables in API.md
└── src/
    ├── *.html                      # 35 role-specific views (Patient, Doctor, Staff, Admin)
    ├── assets/                     # CSS stylesheets & client-side JS modules
    ├── components/                 # Reusable HTML fragments (headers, footers, sidebars)
    ├── config/
    │   ├── app-env.php             # .env/.env_host loader & APP_ENV / APP_BASE_URL resolution
    │   ├── cloudinary.php          # Cloudinary credentials from env
    │   ├── cors.php                # Allowed origins & preflight OPTIONS handler
    │   ├── db-config.php           # Local/host DB credentials
    │   ├── db.php                  # MySQLi connection ($conn, utf8mb4)
    │   ├── llm.php                 # AnythingLLM URL, timeout & workspace constants
    │   ├── mail.php                # Brevo API transport settings
    │   ├── mail-notifications.php  # Feature flags per mail event
    │   └── session.php             # Cookie params, require_role(), require_permission()
    ├── api/                        # 176 REST endpoints grouped by actor/domain
    │   ├── admin/      (76)        # CRUDs, RBAC/ops reports, broadcasts, CSV/Excel/PDF exports
    │   ├── doctor/     (31)        # Queue, records, CLS orders/reviews, prescriptions, schedules
    │   ├── patient/    (27)        # Booking, VNPAY checkout, AI triage, records, notifications
    │   ├── staff/      (21)        # Reception check-in, nursing, CLS, pharmacy, cashier billing
    │   ├── user/       (12)        # Profile, avatar, password & email OTP flows
    │   ├── auth/        (7)        # Login, logout, registration OTP, forgot/reset password
    │   └── payment/     (2)        # VNPAY browser return & server-to-server IPN callbacks
    ├── includes/                   # Core business logic & shared helpers
    │   ├── api-helper.php          # Method guard, JSON parsing, standard response helpers
    │   ├── billing-helper.php      # Encounter billing aggregation & line-item locking
    │   ├── clinical-orders.php     # CLS order/result creation, transitions & workflow sync
    │   ├── clinical-state-contract.php # Allowed state transitions & record completion rules
    │   ├── staff-permission.php    # DB-backed RBAC context & require_staff_permission()
    │   ├── medicine-stock.php      # Row-locked atomic stock deduction & dispensing logs
    │   ├── schedule-management.php # Shift presets, slot resolution & overlap detection
    │   ├── vnpay.php               # HMAC-SHA512 signing, verification & callback processing
    │   ├── llm-service.php         # AnythingLLM HTTP client & JSON extractor
    │   ├── mail-events.php         # Transactional email templates & deduplicated logging
    │   ├── medical-record-events.php # Patient/clinic in-app notification triggers
    │   ├── operational-report-helper.php # Daily ops KPIs, CLS wait times & audit feed
    │   ├── admin-broadcast.php     # Bulk web/email recipient resolution
    │   ├── cloudinary-upload.php   # Cloudinary upload wrapper
    │   └── send-mail.php           # Brevo API sender
    ├── cron/
    │   ├── auto-cancel-expired-appointments.php # Cancels expired VNPAY holds & past-due bookings
    │   └── send-appointment-reminders.php       # Sends 24h & 2h email reminders
    └── database/
        ├── datlichkham.sql         # Full database schema + seed data
        ├── datlichkham_table.sql   # Schema-only dump
        └── migrations/             # Incremental idempotent SQL migrations (001–005, git-ignored)
```

---

## 👥 System Actors & Roles

Login accounts use 4 primary `nguoidung.vaiTro` values, with clinic staff further scoped via DB-backed RBAC groups (`nhanvien_nhom_quyen` → `nhanvien_quyen`):

1. **Patient (`benhnhan`):** Registers via email OTP, books/reschedules/cancels appointments, pays via VNPAY, uses AI specialty triage, and views completed records with **approved** paraclinical results.
2. **Doctor (`bacsi`):** Manages consultation queue (`hangdoikham`), views nurse screening read-only, creates/updates medical records (`hosobenhan`), orders/reviews paraclinical tests, prescribes medicine (without deducting stock), and manages schedules/leave.
3. **Staff (`nhanvien`):** Accesses role-scoped portals driven by `staff/get-my-permissions.php`:
   - **Reception (`tiep_nhan` / `reception.checkin`):** `check-in.html` — walk-ins, patient search/creation, queue check-in.
   - **Nursing (`dieu_duong` / `nursing.screen`):** `dieu-duong.html` — vitals, allergies, clinical warnings, transfer to doctor.
   - **Paraclinical Technicians (`ktv_xet_nghiem`, `ktv_cdha`, `ktv_noi_soi` / `cls.*.perform`):** `can-lam-sang.html?nhom=...` — lab, imaging, and endoscopy queue & result entry.
   - **Pharmacist (`duoc_si` / `pharmacy.dispense`):** `phat-thuoc.html` — prescription verification, partial/full dispensing, atomic stock deduction.
   - **Cashier (`thu_ngan` / `billing.collect`):** `thu-ngan.html` — consolidated billing (consultation + non-cancelled CLS + dispensed meds) via cash or VNPAY.
   - **Demo Staff (`nhanvien_tong_hop_demo`, `isDemo = 1`):** Holds all 8 operational staff permissions (no admin privileges).
4. **Administrator (`quantri`):** `dashboard-admin.html`, `thong-ke.html`, etc. — manages departments, specialties, doctors, schedules, medicine inventory, accounts, custom broadcasts, operational reports, and audit logs.

---

## 🩺 Clinical Workflow Summary

> Detailed Vietnamese state-machine specification (local-only): `docs/clinical-workflow.md` · Code contract: `src/includes/clinical-state-contract.php`.

```text
Reception (check-in.html) ─▶ Nurse Screening (dieu-duong.html) ─▶ Doctor Exam (ho-so-benh-an.html)
                                                                      │
          ┌─── (if CLS ordered) ──────────────────────────────────────┘
          ▼
Paraclinical Queue (can-lam-sang.html) ─▶ Doctor Reviews/Approves CLS ─▶ Complete Record
                                                                              │
          ┌───────────────────────────────────────────────────────────────────┘
          ▼
Pharmacist Dispense (phat-thuoc.html, deducts stock) ─▶ Cashier Billing (thu-ngan.html) ─▶ Patient Portal
```

- **Appointment (`lichkham.trangThai`):** `Chờ` (VNPAY hold) → `Đã đặt` → `Hoàn thành` | `Hủy`
- **Medical Record (`hosobenhan.trangThaiQuyTrinh`):** `Đang khám` → `Chờ thực hiện CLS` → `Chờ kết quả` → `Chờ bác sĩ kết luận` → `Hoàn tất` | `Hủy` (legacy `hosobenhan.trangThai` stays `Chưa hoàn thành` / `Đã hoàn thành`).
- **CLS Order (`chi_dinh_chi_tiet.trangThai`):** `Mới tạo` → `Đang chờ` → `Đang thực hiện` → `Có kết quả` → `Đã duyệt` | `Hủy`
- **Prescription (`donthuoc.trangThaiPhat`):** `Đã kê` → `Chờ phát` → `Đã phát một phần` | `Đã phát đủ` | `Hủy`

---

## 🗄️ Database Overview (`datlichkham` — 39 Tables)

Schema and row counts verified against local XAMPP MySQL (`datlichkham`):

| Domain | Tables (Row Count) | Key Status / Notes |
|---|---|---|
| **Users & RBAC** | `nguoidung` (63), `benhnhan` (10), `bacsi` (43), `quantrivien` (1), `nhanvien` (9), `nhanvien_nhom_quyen` (8), `nhanvien_quyen` (8), `nhanvien_nhom_quyen_chitiet` (22), `nhanvien_gan_nhom_quyen` (9) | `nguoidung.vaiTro` (`benhnhan`, `bacsi`, `quantri`, `nhanvien`), `nguoidung.trangThai` (`Hoạt Động`, `Khóa`) |
| **Organization & Schedules** | `khoa` (9), `chuyenkhoa` (29), `calamviec` (2), `suatkham` (20), `ngaynghi` (16), `goikham` (2) | Shifts, slots, doctor leaves, active packages |
| **Appointments & Queue** | `lichkham` (80), `hangdoikham` (9) | `lichkham.trangThai`, `hangdoikham.trangThai` (`Đang chờ`, `Đang khám`, `Hoàn thành`, `Bỏ lỡ`, `Hủy`) |
| **Clinical & Paraclinical** | `hosobenhan` (24), `sang_loc_dieu_duong` (0), `dichvu_can_lam_sang` (17), `chi_dinh_can_lam_sang` (0), `chi_dinh_chi_tiet` (0), `hangdoi_dichvu` (0), `ket_qua_can_lam_sang` (0), `ket_qua_lich_su` (0) | 17 seeded CLS services across `xet-nghiem`, `chan-doan-hinh-anh`, `noi-soi`; audit history in `ket_qua_lich_su` |
| **Pharmacy & Inventory** | `thuoc` (306), `donthuoc` (9), `chitietdonthuoc` (12), `phieu_phat_thuoc` (0), `phieu_phat_thuoc_chitiet` (0), `medicine_stock_log` (12) | `donthuoc.trangThaiPhat`; `phieu_phat_thuoc.clientRequestId` enforces idempotent dispensing |
| **Billing** | `hoadon` (28), `hoadon_chitiet` (0) | `hoadon.trangThai` (`Chưa thanh toán`, `Đã thanh toán`), `loaiHoaDon` (`DatLich`, `TongHop`), `phuongThuc` (`TienMat`, `VNPAY`) |
| **Comms & Audit** | `thongbaobenhnhan` (74), `thongbaolichkham` (552), `thongbaoadmin` (18), `mail_notification_log` (147), `lienhe` (8), `doimatkhau` (5) | In-app notifications, email delivery logs, contact & password reset requests |

---

## 📏 Conventions

- **JSON Envelope:** `{ "success": bool, "message"?: string, "data"?: any }`. New endpoints use `api_require_method()`, `api_json_input()`, `api_success()`, and `api_error()` from `src/includes/api-helper.php`.
- **Auth & Sessions:** PHP sessions configured in `src/config/session.php`. Frontend `fetch()` calls must pass `credentials: 'include'`. Every protected endpoint calls `require_role()` or `require_permission()` / `require_staff_permission()`.
- **CORS:** Configured in `src/config/cors.php` (includes `http://localhost:5500` and `https://domainex.id.vn`).
- **Naming & Includes:** API files use `kebab-case.php` under `src/api/<role>/` and include configs via relative `require_once '../../config/...'`.
- **Timezone & Charset:** `Asia/Ho_Chi_Minh` and `utf8mb4` enforced in `src/config/db-config.php` and `src/config/cors.php`.
- **Environment Switching:** `src/config/app-env.php` loads `src/.env` (and `src/.env_host` when non-localhost) and sets `APP_ENV` (`local` vs `host`).

---

## ⚙️ Local Setup Guide

1. **Database (XAMPP MySQL):**
   - Start **Apache** and **MySQL** in XAMPP.
   - Open phpMyAdmin (`http://localhost/phpmyadmin`), create database `datlichkham` (`utf8mb4_general_ci`), and import `src/database/datlichkham.sql`.
   - *(Only if starting from `datlichkham_table.sql` or an older dump)* run migrations `001` through `005` in `src/database/migrations/` in numeric order.
2. **Environment & Secrets:**
   - Copy `src/.env.example` to `src/.env` and fill in DB, Brevo, Cloudinary, and VNPAY credentials.
   - Copy `src/config/llm.example.php` to `src/config/llm.php` (if needed) and set your AnythingLLM API key.
3. **Backend & Frontend:**
   - Ensure the repo sits at `C:\xampp\htdocs\DO_AN` so Apache serves APIs at `http://localhost/DO_AN/src/api/...`.
   - Open the workspace in VS Code and launch **Live Server** (`http://localhost:5500/src/index.html`) or browse directly via Apache (`http://localhost/DO_AN/src/index.html`).
4. **Optional Local AI Stack:**
   - Start Ollama (`11434`) with `qwen2.5:3b` / `qwen3:4b` and AnythingLLM (`3001`) with workspaces `eden-fast`, `eden-reason`, `eden-deep`.
