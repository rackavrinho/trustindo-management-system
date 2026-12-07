# TRUSTINDO AI — Phase 7D.6B.2: User Management Simplification

Status: implementation and verification in the local working tree. No file has been staged or committed. No development migration, seeder, account change, role assignment, permission grant, cleanup, push, or deployment was performed.

## Repository and runtime baseline

- Repository: `/home/raskuy/Projects/trust-indo-am/trustindo-ai`; branch `raska`; HEAD `b21cdeb`.
- The repository already contained the Phase 7D.6B/7D.6B.1 working-tree implementation, local QMS edits, the Phase 7D.6A audit, and three untracked ERD/PRD documents. These changes remain in place.
- The configured local runtime was inspected using SELECT-only SQL: PostgreSQL database `trustindo_ai`, user `trustindo_app`; 7 users (all active), 8 roles, 110 permissions, and 7 user-module-access rows. The RBAC security migration is present in the migration history; the local migration table contains 64 records through batch 37.
- Runtime business-role inventory: `super_admin` 102 grants / 1 assigned user; `admin` 69 / 0; `user` 0 / 2. The existing `user` row is named “Pengguna Bidang”; no role or user data was changed.
- Other existing roles remain present: `Accounting Local Tester` (4 grants, 1 user), `Local Phase 7D.5D Requester` (7, 1), `Local Phase 7D.5D Approver` (3, 1), `Local Phase 7D.5D Purchasing` (4, 1), and `pic` (1, 0).
- The automated-test connection was independently verified as `trustindo_ai_test`, user `trustindo_app`, driver `pgsql`, Unix socket `/var/run/postgresql`, empty `DB_URL`, using `phpunit.pgsql.xml`.

## Navigation and user management

Before: a standalone `MANAJEMEN PENGGUNA` sidebar group contained Pengguna and Peran (Role).

After: `ADMINISTRASI → Settings → Manajemen Pengguna` opens the existing `/settings/users` table directly. The Settings submenu retains its existing entries. Its Settings category and global-search item use the existing `canManageUsers` authorization flag. Breadcrumb, active state, and page title identify “Manajemen Pengguna”. No duplicate route or page was added.

The existing table, filters, pagination, detail/edit, create, activate, and deactivate flows remain on their current routes. Hard delete remains unavailable. The add/edit forms retain the three business role choices, manual position, password and confirmation on creation, first-login password change, and individual module access. Accounts created through User Management are immediately ready to use without email verification; changing an account email does not trigger verification. Legacy role assignments remain visible on existing accounts but are not offered as new business-role choices.

## Role editor removal and retained RBAC

Removed the Role index/edit pages and `RoleManagementController`, `UpdateRolePermissionsRequest`, and `RolePolicy`. Removed the `/settings/roles` GET/PUT endpoints and all application navigation, search, and breadcrumb references to the role editor. Direct requests to the old endpoints now return 404.

`RolePolicy` was only wired to Role Management (`manageAny`/`managePermissions`); user role assignment is authorized by `UserPolicy::assignRoles`, which remains registered and enforced. The `Role`, `Permission`, `User` models and relationships, role/permission tables and pivots, role slugs, permission catalogue, module allowlist, department and record-scope policies, and `RbacSeeder` remain. `PermissionCatalogService` and `RolePermissionManagementService` remain internal services for controlled RBAC operations and test coverage; they are not exposed through HTTP. Role permission audit support remains available.

## User permission baseline

The runtime inventory above was read without changing grants. The current `user` role has 0 grants and 2 assigned users; those users remain unchanged.

For a newly created `user` role only, `RbacSeeder` now applies a curated 23-permission operational baseline from the actual permission catalogue. It includes view/create on Trucking, Trading, Quotations, Customer PO, Delivery Notes, Service Completion, Operational Schedule, Operational Delivery Note, and QMS Problem Record; view/create/own-request submit for Purchase Requests; and view/create for Payment Requests. The single submit grant is backed by `PurchaseRequestAuthorization::canSubmit`, which requires the requester to be the actor, an Accounting Department request, an active account, and an allowed lifecycle state.

The baseline omits updates and deletes by default, customer/supplier master data, HR/Medical records, approval/review/reject, release, status-change, cross-department, assignment, and administrative permissions. Existing department, ownership, module allowlist, lifecycle, and policy checks still narrow every grant. A routine seeder run does not overwrite permissions on a role that already exists.

Activation for the existing zero-grant role is deferred. A later reviewed operation should inventory its two assigned users and their scopes, verify the 23 catalogue identifiers and current permission version, apply the grants transactionally through the internal audited role-permission service with a designated administrative actor, verify the audit entry and affected session versions, and then run scoped endpoint regression. No grant was applied in this phase.

## Module access and security

The Phase 7D.6B.1 per-user allowlist is preserved. Admin and User module choices remain independent; empty selection denies access. Super Admin defaults and existing allowlists retain their prior behavior. Role baseline grants do not set user module selections. Dashboard access continues to use the module allowlist; the existing permission/policy continues to scope dashboard records. AI Manager remains unavailable and its search result is omitted while its access flag is false.

User Management remains protected server-side by `UserPolicy`; Settings navigation visibility is only a convenience. Role assignment remains a single business role, password values are not serialized, and initial-password change remains required. Access changes invalidate sessions and are audited, and no account deletion capability was added. Last Super Admin, Medical, approval, self-approval, separation-of-duties, department scope, record ownership, and historical document protections remain enforced by existing backend policies/services.

## Files changed

The phase changes are in `app/Http/Controllers/UserManagementController.php`, `app/Http/Middleware/HandleInertiaRequests.php`, `app/Http/Requests/Employees/*`, `app/Models/*`, `app/Policies/UserPolicy.php`, `app/Providers/AppServiceProvider.php`, `app/Services/*`, `config/rbac.php`, `database/seeders/RbacSeeder.php`, `routes/web.php`, `resources/js/components/{employee-form,global-search}.tsx`, `resources/js/layouts/app-layout.tsx`, `resources/js/lib/{page-breadcrumbs,settings-navigation}.ts`, `resources/js/pages/settings/users/*`, `resources/js/types/auth.ts`, and the feature tests covering RBAC, users, Dashboard, QMS, HR & GA, and workspace navigation. The Role editor controller/request/policy/pages are removed. This inventory does not include preserved local QMS and ERD/PRD changes.

## Verification

The automated-test connection was verified before test execution: `trustindo_ai_test`, PostgreSQL, `trustindo_app`, Unix socket `/var/run/postgresql`, and empty `DB_URL`. No test used the local `trustindo_ai` database. Tests were run serially after an accidentally overlapping run caused PostgreSQL deadlocks; the overlapping runs were stopped and the serial rerun passed.

- Focused RBAC, navigation, user create/edit, and module access regression: 33 passed, 221 assertions.
- Full PostgreSQL regression: 584 tests, 582 passed, 2 skipped, 0 failed (5,595 assertions).
- Test discovery: 584.
- Pint: PASS.
- PHPStan: PASS (0 errors).
- TypeScript: PASS.
- Scoped frontend check: PASS (7 files).
- Frontend build: PASS.
- Migration manifest checksum: 64/64 PASS.
- `git diff --check`: PASS.
- Provisioner credential-isolation self-test: PASS (mock values only; no database connection).
- Secret-pattern scan: no credential/private-key pattern found. The matches were test fixture/mock passwords only. A dedicated scanner (`gitleaks`, `trufflehog`, or `detect-secrets`) is not installed in this environment.
- Full isolated-copy regression: BLOCKED before test execution. Pest derived test namespaces from the `/tmp` copy path while the copy reused the original checkout's symlinked `vendor`; 576 tests failed at setup with missing Pest `seed()` binding. This result is not counted as an application regression pass. The in-place full PostgreSQL suite is green.

Repository-wide `npm run check`: FAIL only on the pre-existing formatting issue in `docs/phase-7d6a-user-management-rbac-redesign.md`. That audit is intentionally preserved. The two changed frontend files flagged on the first pass were formatted, and the scoped frontend check passes.

## Readiness and next activation steps

The user-management/navigation simplification is ready for review. Local activation is not performed. Before granting the existing User role baseline, review the role's current two assignments and their per-user module scopes, confirm department/ownership behavior, approve the 23-grant list, apply it as a separately audited operation, and verify the new audit/session state. Do not run a general seeder as a substitute for that review.
