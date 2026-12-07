# TRUSTINDO AI — Phase 7D.6B Implementation Report

Status: implementation in working tree; not staged, committed, pushed, deployed, migrated, or seeded against development.

## Baseline and preservation

- Branch and base: `raska` at checkpoint `b21cdeb`.
- Checkpoint isolated baseline: 584 tests; 582 passed, 2 skipped, no failures; migration checksums 63/63; Pint, PHPStan, TypeScript, `npm run check`, frontend build, and provisioner isolation self-test passed.
- Earlier local tree had 585 tests because the local QMS `QmsFoundationTest` added one “no QMS content landing page” test. The QMS changes, ERD/PRD documents, and Phase 7D.6A report remain outside this implementation's scope and were preserved.
- Read-only development inventory found 6 active users and 7 roles: `super_admin` (one user; 102 grants), `pic` (no users; one dashboard grant), `user` (one user; no grants), `Accounting Local Tester` (one user; four grants), and three Phase 7D.5D local test roles (one user each). There was no `admin` role. The active Super Admin was the only Super Admin. No active role had `medical_records.*` grants. The runtime catalogue had 110 permissions; the source seeder defines 109, plus runtime `dashboard.view_department`.
- No runtime user, password, role assignment, or permission grant was changed. Runtime verification used read-only queries. All 12 current positions were checked read-only using the application normalization rule; no same-Department duplicate names were found.
- Compatibility decision: existing `pic`, test roles, user-role assignments, and department allowlists remain untouched. The `pic` slug and its current authorization behavior remain supported. Existing users are not automatically mapped to business roles. `admin` and `user` default roles are created only by a future explicit seeder activation; no development seeder was run.
- The application now always presents the configured three business roles. If a role row is absent in the current database, it is shown as pending activation and cannot be assigned or edited until the approved seeder activation creates its database record. This keeps the UI complete without mutating development data.

## Implemented

- Added the User Management navigation with Pengguna and Peran (Role) submenus. User list columns are Nama, Jabatan, Peran, and Aksi; Department/status remain secondary details.
- Replaced multi-role/module-access creation fields with a single business role, department, manual job title, and initial password plus confirmation. The server normalizes and reuses position names within a department, creates new positions safely, skips email-verification messages for accounts managed through this form, and requires a password change on first authenticated access. Passwords are excluded from audit values.
- Added dynamic permission management for the three business roles, grouped from the live permission catalogue by actual TRUSTINDO AI modules and submenus. The editor supports explicit individual/bulk selection, previews changes and affected user count, uses optimistic permission versions, and audits changes. Permission changes use the shared role grant, so they take effect for all role members; their sessions are invalidated.
- Seeder defaults are applied only when a business role is first created. Subsequent routine seeding does not restore permissions removed by a customization. Existing legacy roles and grants are not mapped or modified.
- Preserved module scope, Department scope, ownership, and backend policies. New business-role users receive only Dashboard plus the module mapped from their Department. Business Admin/User authorization fails closed when scope is missing or a permission has no module mapping. Existing user scope is retained during profile/role edits; user forms and endpoints reject direct module-scope and legacy multi-role inputs.
- Protected Super Admin minimum permissions and accounts, prevented shared-role Medical grants, preserved existing approval policies/workflows, and kept sensitive permissions out of bulk defaults. Added permission dependency validation for approval, assignment, release, and cross-department actions.
- Added an additive migration for initial-password state, permission edit versions, normalized unique positions, and Dashboard/Operational module keys. The manifest now verifies all 64 migration checksums. No migration ran on development.

## Verification

- Full PostgreSQL regression suite on the actual local worktree: 575 tests; 573 passed, 2 skipped, 0 failed.
- Follow-up RBAC and initial-password tests: 8 passed, 48 assertions.
- Isolated checkout at `b21cdeb`, with QMS restored to checkpoint state: 71 relevant User/RBAC/module-scope/initial-password/QMS tests passed, 401 assertions. The isolated frontend build passed.
- PHPStan: pass.
- Pint: pass.
- TypeScript: pass.
- Frontend build: pass.
- Targeted `npm run check` for the 10 changed frontend files: formatting and lint pass.
- Repository-wide `npm run check` flags only the pre-existing local Phase 7D.6A report formatting. That preserved audit report was left unchanged; the implementation's changed frontend files pass the same check when scoped directly.

## Phase 7D.6C readiness

Implementation is not activated in development. Phase 7D.6C can proceed after reviewing the regression results and explicitly planning migration and seeder activation, role mapping/assignment, and permission defaults. Existing local users and grants require a deliberate activation plan; this implementation intentionally does not apply one automatically.
