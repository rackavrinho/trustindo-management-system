# TRUSTINDO AI — Phase 7D.6B.1: Per-User Module Access Refinement

Status: implementation in working tree; not staged, committed, pushed, deployed, migrated, or seeded against development.

## Architecture

Business roles remain `super_admin`, `admin`, and `user`. Role permissions define allowed actions. `user_module_access` is the per-user module allowlist, and the existing `module_access_configured` flag distinguishes an explicitly empty allowlist from legacy/unconfigured state. Department, ownership, policy, and business rules continue to narrow access. Role permission edits do not mutate a user's allowlist.

Admin and User module selections are stored independently, including an empty selection, which denies all mapped modules. New Super Admin accounts remain unconfigured and therefore receive the existing unrestricted module behavior. Existing Super Admin allowlists are not expanded. Role changes retain configured scopes; switching a legacy/unconfigured account into Admin/User requires an explicit module selection.

## Modules and enforcement

The user form lists Dashboard (`dashboard`), AI Manager (`ai_manager`), Sales & Marketing (`sales`), Purchasing (`purchasing`), Operasional (`operational`), HR & GA (`hr_ga`), Accounting (`accounting`), and QMS (`qms`). Settings remains unavailable as a module allowlist entry. AI Manager is visible but disabled because it has no permission catalogue or backend enforcement; its direct route returns not found. Dashboard requires the existing `dashboard.view_department` role permission and is additionally constrained by the Dashboard allowlist. Other module APIs continue through their existing policies and `User::hasPermission()` allowlist gate.

## User management and security

Create/edit forms let an authorized Super Admin select per-user modules. Super Admin selections are automatic and disabled; server validation prevents manual Super Admin allowlist edits. User edits preserve scopes unless an explicit allowed Admin/User selection is submitted. Module changes are audited with old/new configured state and module keys, and increment `session_version` and rotate the remember token. New accounts start unverified and receive the verification notification; email changes clear verification and send a new notification. Initial-password change, hashing, two-factor authentication, last-Super-Admin guard, Medical restrictions, approval rules, Department assignment, and historical document behavior remain in place.

Existing database allowlists and role assignments are not changed by this implementation. No development migration or seeder is run.

## Verification

- Focused PostgreSQL regression: 28 tests passed, 202 assertions.
- Dashboard/HR & GA/QMS/workspace regression: 26 tests passed, 341 assertions.
- Full PostgreSQL regression: 584 tests; 582 passed, 2 skipped, 0 failed (database `trustindo_ai_test`, user `trustindo_app`, Unix socket `/var/run/postgresql`, empty `DB_URL`, `phpunit.pgsql.xml`).
- Pest test discovery reports 584 executable cases. This matches the isolated checkpoint baseline of 584 (582 passed, 2 skipped). The previously reported working-tree count of 585 was one higher; the present suite replaces legacy module-scope-operation scenarios with per-user allowlist cases. QMS tests remain in the current suite.
- Migration status on the PostgreSQL testing database: migration 37, including the RBAC compatibility migration, is applied. Development database was not migrated. Migration SHA-256 manifest: 64/64 pass.
- Pint: pass. PHPStan: pass (0 errors). TypeScript: pass. Changed-file frontend check: pass. Frontend build: pass. Provisioner credential-isolation self-test: pass. `git diff --check`: pass.
- Repository-wide `npm run check` reports only formatting in the preserved `docs/phase-7d6a-user-management-rbac-redesign.md`; implementation frontend files pass the same check when scoped. That report was not edited.

## Local activation

Phase 7D.6C must plan the additive migration and role seeding explicitly, verify real role permission defaults, and then map/assign existing accounts deliberately. No development account or grant has been modified by this phase.
