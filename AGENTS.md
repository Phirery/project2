# AGENTS.md — Instructions for AI Coding Agents

1. **Read first:** `README.md` → `MEMORY.md` → `API.md` (when touching backend/frontend integration) → `DESIGN.md` (when touching HTML/CSS/UI).
2. **Code search:** Use `codegraph explore "<query>"` (`.codegraph/` is indexed) before falling back to grep/file scans.
3. **UI & Design:** All UI changes **must** follow `DESIGN.md` tokens, typography, clinical color semantics, and accessibility rules.
4. **API Conventions:**
   - Use `src/includes/api-helper.php` (`api_require_method`, `api_json_input`, `api_success`, `api_error`) for new endpoints.
   - Enforce `require_role()` or `require_staff_permission()` at the top of every protected endpoint; never rely on UI hiding alone.
   - Preserve `{ "success": bool, "message"?: string, "data"?: any }` JSON envelope and `Asia/Ho_Chi_Minh` / `utf8mb4`.
   - After adding, removing, or modifying endpoints, regenerate the Tier 1 index: `php tools/gen-api-index.php --write`.
5. **Database & Transactions:** Wrap multi-table state transitions, queue numbering, stock deductions, and billing in transactions with `SELECT ... FOR UPDATE` row locks. Never deduct `thuoc.soLuongTon` outside `src/includes/medicine-stock.php` dispensing.
6. **Secrets:** Never commit `.env`, `.env_host`, API keys, or credentials. Keep `.example` files up to date when adding env variables.
7. **Commits & Handoff:** Match existing commit style (`Task N: ...` or concise imperative summary). Always update Sections 1, 2, and 7 of `MEMORY.md` before ending a session.
