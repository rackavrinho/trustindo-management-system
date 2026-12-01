# Phase 5E — Attendance and Leave Decisions

## Scope and records

Attendance (`employee_attendance_records`) and administrative leave (`employee_leave_records`) are separate append-preserving records linked to Employee and the creating User. Manual creation is limited to active Employees. Existing records remain readable after Employee deactivation; correction retains the original Employee reference. FK deletion is restricted to preserve history.

Each table has a unique UUID `submission_token` used only to make a retried form submission idempotent. Attendance does not have a unique Employee/date constraint, so multiple sessions on one date remain possible. A new token permits an additional session. Leave overlap is not rejected because the business rule is unconfirmed.

## Attendance fields and time policy

The table contains Employee ID, local calendar `attendance_date`, nullable check-in/check-out timestamps, optional notes, creator User ID, and timestamps. Form-entered `datetime-local` values are interpreted as `Asia/Jakarta` and converted to UTC for storage. PostgreSQL connections use the configurable `DB_TIMEZONE` with a UTC default so timestamp casts remain consistent; read views convert timestamps back to `Asia/Jakarta`. The calendar attendance date is a local date, not derived from timestamps. Check-out must be later than check-in when both are supplied; it may fall on the next date for an overnight shift. Incomplete single-sided entries remain permitted.

No lateness, overtime, deduction, attendance status, shift, or payroll calculation is introduced. Repeated form posts with the same token are rejected by validation/unique constraint without preventing multiple legitimate sessions.

## Leave fields and policy

The table contains Employee ID, free-text administrative `leave_type`, inclusive start/end dates, optional notes, creator User ID, and timestamps. End date must be on or after start date. Overlapping leave records are allowed pending Business UAT. No approval status, entitlement balance, accrual, carry-over, holiday calendar, or attendance mutation is added. Do not put diagnoses or medical details in notes.

## Authorization and audit

`hr_ga.access` and feature-specific permissions are both required: `attendance.view/create/update` and `leave.view/create/update`. Those grants are separate from Employee permissions. Grants are explicit RBAC permissions and module restrictions apply. Department membership alone grants no access. The feature permission grants company-wide access, and selector/list/detail/search/filter/summary queries share that authorization boundary. Create selectors include active Employees only; historical inactive Employee references remain visible on existing records.

Audit entries include actor, record ID, action, timestamp, and changed field names. Notes and leave-type values are excluded from audit payloads. Corrections are permission-gated and row-locked. No record deletion route exists.

## Mockup summary categories

Only Total is counted from the authorized query. `Menunggu`, `Diproses`, `Selesai`, and `Perlu review` are shown as “Belum ditentukan”; no workflow state is inferred from record existence.

## Business UAT decisions

Confirm shift and multiple-session rules; treatment of missed or overnight check-in/out; correction authority; official leave types; overlap policy; approval and status meanings; entitlement balance/accrual/carry-over; import/export format and authorization; retention; and whether leave records should affect attendance. The mockups show list categories only and do not establish these workflows.

## Deployment boundary

The two migrations are included in the repository migration checksum manifest. The current Neon Operational migration/RBAC allowlist remains unchanged and rejects HR & GA migrations; this phase does not authorize Neon, UAT, or Production migration/provisioning. Training and Medical are described in the separate Phase 5F decision record.
