# TRUSTINDO AI — Phase 7D.6B.4 User Role Permission Local Activation

Status: approved local development activation completed. No migration, seeder, staging, commit, push, deployment, production, or remote database access was performed.

## Preflight and database target

- Branch `raska`; HEAD `b21cdeb04efed8eaa5df34a76ea9bdee175f709b`.
- Staging area was empty. Existing local QMS edits and the three untracked ERD/PRD documents remain untouched.
- Effective Laravel connection was verified before write: PostgreSQL, database `trustindo_ai`, username `trustindo_app`, host `/var/run/postgresql`, port 5432, empty `DB_URL`; PostgreSQL reported `current_database=trustindo_ai` and `current_user=trustindo_app` over the local socket.
- Migration history has 64 entries through `2026_12_06_120000_add_user_management_rbac_security`; no migration was run in this phase.
- Role inventory before activation: Super Admin 102 grants/1 user; Admin 69/0; User 0/4. The User row is the existing role `user` named “Pengguna Bidang”; it was preserved. Legacy roles (`accounting-local-tester`, Phase 7D.5D requester/approver/purchasing, and `pic`) and their assignments/grants were preserved.

## Affected users before and after

The transaction rechecked the exact assignment, active account, active position and Department, empty User-role grant set, role version 1, and module allowlists while holding a row lock.

|                     User ID | Department | Module allowlist before/after | Effective modules after                    |
| --------------------------: | ---------- | ----------------------------- | ------------------------------------------ |
|                           2 | SALES      | sales                         | Sales & Marketing                          |
|                          10 | SALES      | sales, dashboard              | Sales & Marketing; Dashboard route allowed |
|                          11 | SALES      | sales                         | Sales & Marketing                          |
| 12 (`apasaja@example.test`) | SALES      | sales, dashboard              | Sales & Marketing; Dashboard route allowed |

All four accounts are active and have active SALES positions. The allowlists and Department assignments were not changed. Each user's permissions are still constrained by that account's module allowlist. Dashboard is an explicit module allowlist route; without `dashboard.view_department`, its workspace remains limited by the existing own-work/Department policy.

## Grant review and activation

The reviewed baseline exactly matches `config/rbac.php`, contains 58 existing catalogue slugs, passes `PermissionCatalogService::validateForRole`, and every slug maps to a module. No granted slug is user/role/settings/audit administration, Medical, approval/review/rejection, release, department assignment, cross-department, status change, or delete. The catalogue has no delete permission. No HR & GA permission is included.

| Module                 | Grants reviewed                                                                                                                                                                                                                                                                                                                                                                                                                                          |
| ---------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Sales & Marketing (16) | `customers.view`; `trucking_calculations.view`, `trucking_calculations.create`; `trading_calculations.view`, `trading_calculations.create`; `quotations.view`, `quotations.create`; `customer_pos.view`, `customer_pos.create`; `customer_invoices.view`, `customer_invoices.create`, `customer_invoices.operational_reconciliation_reference`; `delivery_notes.view`, `delivery_notes.create`; `service_completions.view`, `service_completions.create` |
| Accounting (14)        | `purchase_requests.view`, `purchase_requests.create`, `purchase_requests.submit`, `purchase_requests.customer_po_reference`; `payment_requests.view`, `payment_requests.create`; `accounting_accounts.view`; `customer_invoices.accounting_view`; `customer_pos.view_for_invoicing`; `vendor_invoices.view`, `vendor_invoices.create`, `vendor_invoices.payment_request_reference`; `reconciliation.view`, `reconciliation.create`                       |
| Purchasing (11)        | `suppliers.view`; `vendor_quotations.view`, `vendor_quotations.create`; `purchasing.approved_purchase_requests.view`; `purchasing.vendor_invoices.view`, `purchasing.vendor_invoices.create`; `vendor_purchase_orders.view`, `vendor_purchase_orders.create`, `vendor_purchase_orders.customer_po_reference`; `goods_receipts.view`                                                                                                                      |
| Operational (10)       | `fleet_units.view`, `fleet_units.create`; `operational_schedules.view`, `operational_schedules.create`, `operational_schedules.quotation_reference`; `operational_monitoring.view`; `operational_delivery_notes.view`, `operational_delivery_notes.create`; `operational_reconciliations.view`, `operational_reconciliations.create`                                                                                                                     |
| QMS (7)                | `qms.access`; `internal_audits.view`, `internal_audits.create`, `internal_audits.update`; `problem_records.view`, `problem_records.create`, `problem_records.update`                                                                                                                                                                                                                                                                                     |

Authorization review against current services and policies:

- Sales permissions additionally require an active SALES position. Trucking, Trading, Quotations, Customer POs, Customer Invoices, Delivery Notes and Service Completions retain their current owner/linked-record rules for viewing individual records. Sales master Customer viewing is department-gated but not record-owner-gated by the existing policy; it exposes the shared customer directory read-only. The grant includes no Customer create/update permission. This is an existing Sales policy boundary and should be revisited if customer visibility must be assigned per owner.
- Sales create grants allow operational record creation. They do not grant document release. Invoice and delivery-note print-preview routes authorize viewing the target record and run current document eligibility checks; there is no separate print/export permission in this catalogue. Customer invoice update/delete and delivery-note update/delete policies remain denied.
- Accounting grants are ineffective for the four current users because none has Accounting in its allowlist. Purchase request submit is requester-only, requires an active ACC Department request and an allowed lifecycle state. Purchase/payment requests remain requester-scoped. Approval, review, rejection and cross-Department assignment are absent.
- Purchasing grants are ineffective for the four current users because none has Purchasing in its allowlist. Existing Purchasing Department, requester/record, linked-reference and lifecycle policies still apply. `suppliers.view` is a shared supplier directory read permission for Purchasing users; it grants no supplier create permission.
- Operational grants are ineffective for the four current users because none has Operational in its allowlist. Operational authorization still requires the existing OPS Department and related-record checks.
- QMS grants are ineffective for the four current users because none has QMS in its allowlist. If an administrator later explicitly adds QMS to a User's allowlist, the current QMS policy scopes records to that user's Department; no cross-Department grant is present. The update permission follows the existing Department policy and is not an owner-only edit. HR & GA and Medical remain excluded.

Activation used the existing `RolePermissionManagementService::update` inside a PostgreSQL transaction with `lockForUpdate`, expected role version 1, and the actual active Super Admin actor (user id 1). The transaction rechecked User grant count 0, assignment IDs `[2,10,11,12]`, and exact allowlists before applying. It added exactly 58 grants, advanced User role permission version to 2, and incremented `session_version` for all four assigned users. The service wrote audit event id 50 (`role.permissions_updated`) with actor id 1, role id 3, four affected accounts, and 58 additions. No grants were removed. Admin stayed at 69 grants; Super Admin stayed at 102.

Two earlier guarded transaction attempts aborted because the comparison detected array ordering differences. They rolled back fully: no permission, session, version, or audit change persisted until the successful transaction.

## Backup and recovery

Before activation, a PostgreSQL custom-format backup was written outside the repository:

- `/tmp/trustindo_ai-pre-7d6b4-20261206.dump`
- Mode `0600`; size 311,391 bytes.
- `pg_restore --list` successfully read the archive.
- SHA-256: `49a76ea9f48ee24efa8a66481e1f4fd00122c89fe455a0c41c95bfd897a79fb4`.

No automatic restore was performed. Recovery should first preserve the current database and audit trail, then remove only the exact 58 newly added User-role pivot rows in a reviewed transaction, increment role/session versions again, and verify. Use full backup restore only with an explicit recovery decision because it would revert unrelated database writes made after the backup.

## Runtime access verification

Read-only verification after activation found 58 User role grants and the expected version 2. User id 12 is still active, role `user`, Department SALES, allowlist `sales,dashboard`.

`HandleInertiaRequests` computed these actual capabilities for id 12:

- True: Dashboard; Customers view; Trucking, Trading, Quotations, Customer PO, Customer Invoice, Delivery Note, and Service Completion submenu view capabilities.
- False: AI Manager, administrative Settings, audit, User Management, Purchasing, Accounting, Operational, QMS, HR & GA.
- Policy allows create for Trucking, Trading, Quotations, Customer PO, Customer Invoice, Delivery Note, and Service Completion. Customer create is false. Update/delete remain governed by record-specific policies; no broad update/delete was inferred from the create grants.
- Accounting request view, Purchasing vendor quotation view, Operational fleet view, QMS access, Medical, approval, release, Department assignment, and cross-Department checks all evaluated false for the target account.
- Dashboard is allowed by its pre-existing allowlist. Without `dashboard.view_department`, Dashboard data remains restricted by the existing workspace policy.
- Super Admin id 1 still passes the server-side User Management `viewAny` policy; target User id 12 does not.

This environment has no connected browser automation, so no visual browser session was exercised. Runtime Inertia capability computation, Laravel policies, direct-module authorization checks, and post-activation PostgreSQL tests were used instead. The User Management service invalidated all four sessions; affected users should sign in again before checking the refreshed sidebar.

## Regression and quality gates

- Post-activation focused PostgreSQL regression using explicit `phpunit.pgsql.xml` environment (`trustindo_ai_test`, `trustindo_app`, local socket, empty `DB_URL`): **175 passed**, 1,691 assertions.
- The immediately preceding full suite on the same source tree: 590 discovered, 588 passed, 2 skipped, 0 failed (5,634 assertions). No application source code changed during this activation; the post-activation run exercised the affected RBAC, Dashboard, Sales, Department, ownership, Medical, QMS and approval paths.
- Full isolated-copy regression was not run: no checkpoint is being prepared in this phase.
- `npm run check`: pass across 274 files / 208 linted files. The authorized formatting remediation was scoped to the existing Phase 7D.6A report; no audit substance or matrix content was edited.
- Pint: pass.
- PHPStan: pass, 0 errors.
- TypeScript: pass.
- Frontend build: pass.
- Migration checksum: 64/64 pass; no migration executed.
- `git diff --check`: pass.
- Provisioner credential-isolation self-test: pass (mock values only; no database connection).
- Secret-pattern scan: 61 changed/untracked files scanned, 0 candidate matches. `gitleaks`, `trufflehog`, and `detect-secrets` are not installed in this environment.

## Outstanding notes and preserved state

- User role baseline is active for its four assigned users. No allowlist was expanded; only Sales is effective for these four. Dashboard remains enabled only for ids 10 and 12 by their existing allowlist.
- User id 12 and the other affected users need to re-authenticate because their sessions were invalidated.
- Shared Customer directory visibility for Sales and Department-wide QMS update behavior follow existing policies; neither is an owner-only restriction. These are documented for future policy review, not newly created permission bypasses.
- QMS files, ERD/PRD documents, Phase 7D.6A report, and other local work remain in the working tree. Nothing was staged, committed, pushed, or deployed.
