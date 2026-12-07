# TRUSTINDO AI — Phase 7D.6B.3 User Role Module Access Fix

Status: code and regression complete in the local working tree. No development grant, migration, seeder, account/password/role assignment, staging, commit, push, or deployment was performed for this phase.

## Runtime root cause

Read-only inspection on branch `raska`, HEAD `b21cdeb`:

- `apasaja@example.test` is active and verified, has role `user`, and an active position in Department `Sales & Marketing` (`SALES`).
- Its module allowlist is configured as `sales` and `dashboard`.
- Shared role `user` has zero permissions. The account consequently has no effective Sales permission; `trucking_calculations.view` evaluates false.
- Sidebar submenu capabilities are shared by `HandleInertiaRequests` from backend policy checks. Department links are filtered by those capabilities. Thus valid module allowlist alone could not make Sales links appear.
- Settings remains available only through the user's own profile/security/password routes; administrative Settings links are based on admin capabilities. AI Manager remains unavailable (`canViewAiManager=false`).
- No stale cache or name-based `User`/`Admin` authorization bypass was found as the cause. `User::hasPermission()` first requires a role grant, then checks a business role's configured per-user module allowlist; controllers/services add Department, ownership, record, and lifecycle policy checks.

A previously authorized, account-specific dashboard allowlist change remains present: id 12 has `sales,dashboard`, session version 2, and its existing audit entry. This phase did not modify it. It does not grant Dashboard or Sales permissions.

## Implementation

- Added an explicit 58-permission operational baseline in `config/rbac.php`: Sales 16, Accounting 14, Purchasing 11, Operational 10, QMS 7. The grants cover operational viewing/creation and narrowly scoped updates/reference links. They exclude Medical, delete, user/role administration, global settings/audit, approval/rejection/review, release, department assignment, cross-department, and status-change capabilities.
- The seeder applies the User baseline only when it creates the business role. Routine seeding does not overwrite customized grants. Existing development User role intentionally stays at zero grants until reviewed activation.
- Completed explicit permission-to-module mapping for all 101 non-administrative catalogue permissions (catalogue currently has 110 total). Business roles with configured module access fail closed when a permission is not mapped or its module is not on the user's allowlist.
- Sidebar hides empty DEPARTEMEN and ADMINISTRASI sections; it gates dashboard and AI Manager links on shared capabilities, and gates administrative Settings links while leaving self-service account settings routes intact. Dashboard's “Buka AI Manager” link is conditional and AI Manager remains unavailable.
- Added regression for module/Department separation, effective Inertia submenu capabilities, default baseline persistence, catalog mapping, and fail-closed scope.

## User baseline and scope notes

Baseline permissions (58):

- Sales (16): `customers.view`, `trucking_calculations.view/create`, `trading_calculations.view/create`, `quotations.view/create`, `customer_pos.view/create`, `customer_invoices.view/create`, `delivery_notes.view/create`, `service_completions.view/create`, `customer_invoices.operational_reconciliation_reference`.
- Accounting (14): `purchase_requests.view/create/submit/customer_po_reference`, `payment_requests.view/create`, `accounting_accounts.view`, `customer_invoices.accounting_view`, `customer_pos.view_for_invoicing`, `vendor_invoices.view/create/payment_request_reference`, `reconciliation.view/create`.
- Purchasing (11): `suppliers.view`, `vendor_quotations.view/create`, `purchasing.approved_purchase_requests.view`, `purchasing.vendor_invoices.view/create`, `vendor_purchase_orders.view/create/customer_po_reference`, `goods_receipts.view`.
- Operational (10): `fleet_units.view/create`, `operational_schedules.view/create/quotation_reference`, `operational_monitoring.view`, `operational_delivery_notes.view/create`, `operational_reconciliations.view/create`.
- QMS (7): `qms.access`, `internal_audits.view/create/update`, `problem_records.view/create/update`.

The per-user module allowlist intersects this role baseline. Active Department and each authorization service still apply. Record ownership remains enforced on records where the current policy requires it (for example calculations, quotations, orders, and requests). Approval workflow remains excluded from default User grants. QMS records remain Department scoped absent explicit cross-department permission. HR & GA permissions are intentionally excluded from this broad shared-role baseline: current `EmployeeAuthorization` describes employee viewing as company-wide, so it needs a separately reviewed scoping model before granting shared User access. Supplier directory permission is Purchasing-only by module allowlist and Department policy, but supplier records are shared reference data; assess that visibility during activation review.

## Development activation proposal — not executed

Before: User role has **0 grants**. Proposed after review: add the 58 listed grants to the shared User role; because it is shared, all four active User accounts are affected. No users currently have an effective baseline capability until that grant is applied.

Read-only affected account inventory (IDs only):

|                     User ID | Department | Allowlist        |
| --------------------------: | ---------- | ---------------- |
|                           2 | SALES      | sales            |
|                          10 | SALES      | sales, dashboard |
|                          11 | SALES      | sales            |
| 12 (`apasaja@example.test`) | SALES      | sales, dashboard |

Module allowlisting means all four would receive only effective Sales capabilities from this baseline; IDs 10 and 12 also need an explicit Dashboard permission grant before dashboard capabilities can be effective. They do not gain Accounting, Purchasing, Operational, or QMS access merely because those grants exist on the shared role. No account currently has those modules in its allowlist. Department and record/ownership policies remain additional checks.

Risk: This is a shared-role change, so it affects all four users at once. User Sales baseline permits creating operational records and updating assigned QMS records; existing owner/Department/lifecycle policy limits the actual records. Supplier/master data visibility and the QMS operational scope should receive owner review. Do not apply the complete 58-grant set until the owner approves this impact.

Suggested activation procedure after review:

1. Take and verify a PostgreSQL development backup; record `role_permissions`, role version, `user_module_access`, affected user IDs, and current Department/position state.
2. Review and approve the exact 58 slugs and the four-account impact above. Confirm if the Dashboard allowlist entries for IDs 10/12 should receive `dashboard.view_department` (that permission is deliberately not in the User baseline).
3. Apply only approved role-permission pivot additions transactionally through the authorized role-permission management path, with a Super Admin actor and audit record. Do not run the routine seeder as an activation mechanism.
4. Increment role permission version and affected users' session versions/invalidate sessions as the management service specifies.
5. Verify account id 12's Sales sidebar and direct Sales URLs; verify direct Purchasing/Accounting/Operational/QMS routes remain denied; verify owner/Department boundaries, approval, Medical, and management endpoints remain denied. Check the other three users independently.
6. If verification fails, restore only the newly added pivot rows from the recorded delta (or restore the verified backup if other writes occurred), increment versions again, and review the audit trail. Never reset unrelated user or QMS data.

## Verification

- Focused PostgreSQL regression: **109 passed**, 1,055 assertions.
- Full PostgreSQL suite: **590 tests, 588 passed, 2 skipped, 0 failed**, 5,634 assertions.
- PHPStan: pass, 0 errors.
- Pint: pass.
- TypeScript: pass.
- Scoped frontend format/lint on changed layout and dashboard: pass.
- Frontend production build: pass.
- Migration checksum manifest: pass (64/64).
- `git diff --check`: pass.
- Provisioner credential-isolation self-test: pass.
- Repository-wide `npm run check` reports only formatting in the preserved Phase 7D.6A audit report; changed frontend files pass the scoped check. The audit report was left untouched.

## Preserved runtime and local work

No development migration or seeder ran. The User role remains at 0 permissions. User ids, passwords, role assignments, data, and allowlists were not changed by this phase. QMS source/doc changes, ERD/PRD, and Phase 7D.6A report remain in the working tree. Nothing was staged, committed, pushed, or deployed.
