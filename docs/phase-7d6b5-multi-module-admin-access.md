# Phase 7D.6B.5 — Multi-Module Admin Access

## Status

Implemented on branch `raska` at working tree based on checkpoint `b21cdeb`. The implementation is not staged or committed. Development accounts, role assignments, permission grants, database contents, and schema were not changed during this phase. No development migration or seeder was run.

## Changes

- Admin users can have an optional primary Department, a manually entered job title, multiple individually allowed modules, and explicit Department access scopes. A missing primary Department never implies unrestricted data access.
- User accounts still require a Department. Super Admin Department/job title are optional, but if one of the pair is supplied, the other is required.
- Added `users.position_title` and the `user_department_access` pivot in the additive migration `2026_12_07_100000_add_admin_department_access_scopes`. `Position.department_id` remains required, preserving existing Position and HRGA Employee relations. The rollback refuses to discard populated manual titles/scopes.
- User create/edit validation and UI now handle manual titles, module allowlists, and separately selected Department scopes. Admin scope assignments must map to an allowed module. Changes to access invalidate existing sessions through the existing session version mechanism and are audited.
- Module authorization, record queries and policies, HRGA resources, QMS records, dashboard capability, purchasing/accounting document Department assignment, and landing redirects now use explicit Admin Department scopes. Existing ownership constraints, document assignment checks, approval separation of duties, self-approval prevention, and Medical restrictions remain in force. Admin remains unable to manage users.
- No permission grants were automatically expanded. Read-only inspection of the development database before implementation confirmed the baseline runtime grants: Super Admin 102, Admin 69, User 58.

## Verification

- Full PostgreSQL regression on the explicitly verified `trustindo_ai_test` database: **598 tests, 596 passed, 2 skipped, 0 failed** (5,687 assertions). The test run was serial after an earlier overlapping run was stopped; the final reported run completed without overlap.
- Focused runs: Module Access + Purchase Request **24/24 passed**; HRGA **43/43 passed**; earlier focused user/auth coverage also passed.
- Pint, PHPStan (0 errors), `npm run check` (275 formatted files, 208 linted files), TypeScript, frontend build, and `git diff --check`: **PASS**.
- Migration checksum verification: **65/65 PASS**.
- Provisioner credential-isolation self-test: **PASS** (mock values only; no database connection).
- Checkpoint comparison: isolated `b21cdeb` baseline had 584 tests; the earlier local tree had 585 due to one additional QMS landing-page test. QMS local changes were retained. The current implementation adds further tests; the complete suite now discovers 598.

## Database and local activation

The migration is additive and has **not** been executed. Before local activation, back up the development database, apply the migration under a separately authorized activation step, then assign explicit module and Department scopes to Admin accounts through User Management. Existing Admins with no pivot entries fail closed for scoped business data; they are not granted access based on a null primary Department. Do not run a seeder to grant or broaden permissions.

No account or permission activation was performed, and the implementation is not staged, committed, pushed, or deployed.

## Phase 7D.6C readiness

The code and automated checks are ready for a separately authorized local activation and UI walkthrough. Phase 7D.6C should first apply the additive migration locally, then explicitly configure Admin module/Department scopes, and verify login, navigation, data boundaries, and document Department assignment using intended local accounts. Runtime activation remains pending; this report does not authorize migration or account changes.
