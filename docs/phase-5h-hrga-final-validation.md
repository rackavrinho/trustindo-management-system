# Phase 5H — HR & GA Final Validation

## Scope and result

This report covers the local Phase 5C–5G HR & GA work and Phase 5H integration validation on branch `raska`, based on HEAD `785663a8770e6b50dd2ce705abc1f53d15b26974`. The work remains local and unstaged. QMS is out of scope. This is technical verification, not Business UAT or production approval.

Phase 5H added three PostgreSQL feature integration tests in `tests/Feature/HrgaIntegrationTest.php`. They exercise employee lifecycle across HRGA records, Company Asset assignment and status history, and master Department/Position changes. The integration tests turn off only HTTP rate limiting because their synthetic multi-action workflow exceeds the route throttle; authorization, validation, persistence, and audit behavior remain active.

## Feature inventory and traceability

The six screenshots are list-page mockups. They establish navigation labels, summary cards, add/search/filter/import/export/pagination controls, and generic table headers. They do not establish form fields, approval policy, import/export formats, or status transitions. Existing pages use operational data, not mock records.

| Feature / visible mockup | Current implementation and evidence                                                                                                                                          | Status against screenshot | Gaps and Business UAT                                                                                                                                                                                             |
| ------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Karyawan                 | `hr-ga.employees.*`; `Employee`, `employees`; Department/Position FKs; Employee controller/service/Form Requests/policy; `employees.*`; `HrgaEmployeeAdministrationTest.php` | Partially implemented     | Separate Employee Record exists; no linked User Account field. “Baru” and “Perlu dilengkapi”, Import, Export, and corresponding status rules are undefined.                                                       |
| Presensi Karyawan        | `hr-ga.attendance.*`; `EmployeeAttendanceRecord`, `employee_attendance_records`; `attendance.*`; `HrgaAttendanceLeaveTest.php`                                               | Partially implemented     | Date, optional check-in/out and notes are recorded. Shift, attendance status, correction authorization roles, sessions, and summary meanings need confirmation.                                                   |
| Cuti                     | `hr-ga.leave.*`; `EmployeeLeaveRecord`, `employee_leave_records`; `leave.*`; `HrgaAttendanceLeaveTest.php`                                                                   | Partially implemented     | Administrative leave dates/type/notes only. No approval, balance, accrual, or workflow status is inferred from the mockup.                                                                                        |
| Training Karyawan        | `hr-ga.training.*`; `EmployeeTrainingRecord`, `employee_training_records`; `employee_trainings.*`; `HrgaTrainingMedicalTest.php`                                             | Partially implemented     | Training name/provider/date fields exist. Result, completion meaning, certificate, expiry, and “Perlu pelatihan” rules are not defined.                                                                           |
| Medical                  | `hr-ga.medical.*`; `MedicalAdministrationRecord`, `medical_administration_records`; `medical_records.*`; `HrgaTrainingMedicalTest.php`                                       | Partially implemented     | Minimal administrative scheduled/completed dates only. Medical content, access policy, retention, and status definitions need explicit approval.                                                                  |
| Barang Perusahaan        | `hr-ga.company-assets.*`; `CompanyAsset`, `company_assets`; `company_assets.*`; `HrgaCompanyAssetsTest.php`                                                                  | Partially implemented     | Administrative non-fleet inventory and active/inactive status. Import/Export, transfer, handover, damage/loss, maintenance, fleet integration, accounting, and “Baru/Perlu dilengkapi” rules remain out of scope. |

Shared UI is in `hrga-record-*`, `hrga-development-*`, and `hrga-company-asset-*` components. It follows the existing app layout and page patterns. Undefined status cards remain explicitly undefined rather than displaying invented counts. No HRGA Import/Export action is presented as functional.

`php artisan route:list --path=hr-ga` reports 42 registered HRGA routes across the foundation, Employee, Attendance, Leave, Training, Medical, and Company Assets pages. Feature tests request list/create/show/edit and mutation endpoints for the covered actions; production build and TypeScript checks pass. Browser-based responsive visual review was not performed (see test limitations below).

## Cross-feature integration evidence

`HrgaIntegrationTest.php` covers:

- Creating an Employee with existing Department and Position, then creating Attendance, Leave, Training, Medical, and an assigned Company Asset.
- Deactivating that Employee while keeping all six record details readable to a properly permitted actor; new Attendance, Leave, Training, Medical, and assignment requests for the inactive Employee are rejected.
- Confirming Employee lifecycle does not create or mutate User accounts or role grants.
- Creating an unassigned asset, assigning and reassigning it, and activating/deactivating it. Audit entries retain previous/new custodian IDs and repeated status requests do not duplicate transition events.
- Confirming those asset actions do not create Fleet Unit, Operational Schedule, Payment Request, Vendor Invoice, or Customer Invoice records.
- Deactivating/renaming a Department and Position while referenced, preserving their FK history, then changing the Employee’s Department and Position without an automatic asset transfer.

These are backend feature/integration tests, not browser end-to-end tests. Chromium is installed, but Playwright is not installed and the repository has no isolated browser fixture/login harness; no browser visual smoke test is claimed.

## Database integrity

HR & GA migrations are additive: module-access constraint extension, Employee, Attendance, Leave, Training, Medical Administration, and Company Assets. They use existing Department, Position, Employee, and User tables; deletion references use `RESTRICT`. Record submission UUIDs are unique where applicable; status and date-order checks and query indexes are present. No historical migration was edited.

Master deactivation preserves existing references. The integration tests demonstrate that a Company Asset retains its Department and Employee custodian when the Employee later moves departments. This can leave the current Employee department different from the asset department. The current implementation does not transfer or silently rewrite the asset. While mismatched, the existing asset update validation prevents department edits that would preserve the mismatch; an authorized user must first clear/change the custodian through the dedicated assignment action, then can edit and assign against the new Department. This is a manual workaround, not an asset-transfer workflow. Business UAT must decide whether to allow the mismatch, require a formal handover, or impose another rule.

Company Assets are separate from `fleet_units`. No new fleet FK, fleet copy, or operational/accounting automation was introduced. The migration checksum manifest includes the Phase 5D–5G migrations. Checksum validation passes when run from `database/migrations`, the manifest’s relative-path base.

## Authorization and Medical privacy

- HRGA endpoints are behind authenticated, verified application routes. Each feature has a specific policy/permission check and server-side Form Request authorization; tests exercise direct requests, permission separation, and IDOR denial.
- The implementation uses explicit RBAC grants and `hr_ga.access`; role names alone do not bypass policy checks. Employee permissions do not imply access to Attendance, Leave, Training, Medical, or Assets.
- Medical requires `hr_ga.access` and the separate `medical_records.view/create/update` permission. Medical permissions are absent from the default Super Admin grant list. `scripts/provision-neon-demo-admin.php --self-test-credential-isolation` passes and its grant calculation follows the same explicit seeder lists.
- Medical data is only loaded by its controller, is not included in Employee pages, shared Inertia props, dashboard summaries, or general global search, and its routes apply `PrivateNoStore`. The audit log stores record ID and changed field names, not medical values. Audit-log viewing is restricted to active Super Admin users with `audit_logs.view`; its response allowlist does not reveal Medical values.
- There is no in-app role-permission editor. A Super Admin with `roles.assign` may assign an existing role to another account; if a role is manually provisioned with Medical permission, that role assignment can grant Medical access. Permission-to-role provisioning therefore remains a privileged operational action and needs explicit governance.
- Medical visibility is currently company-wide for a user with explicit Medical grant. This is a technical interim policy, not client approval or suitability for real health data. Retention, purpose limitation, authorized staff, and emergency access need Business UAT and privacy review.

## Deployment review

`docs/NEON-OPERATIONAL-RELEASE.md` expressly excludes HR & GA permission provisioning and Phase 5D–5G migrations from the Operational release procedure. The allowlist was not expanded. Local tests, checksums, and builds do not prove runtime compatibility with Vercel or authorize deployment. HRGA deployment readiness is **NOT READY** until a separately reviewed deployment path includes and safely applies the required HRGA migrations and permission setup.

## Test and quality record

Test database verification was read-only before write tests: `current_database() = trustindo_ai_test`, `current_user = trustindo_app`, host `/var/run/postgresql`, `DB_URL` empty, connection `pgsql`. Commands use `./vendor/bin/pest -c phpunit.pgsql.xml` with those connection variables explicitly provided; the XML uses shell-style placeholders that otherwise remain literal in this environment.

- HRGA 5C–5G baseline: 40 tests; Phase 5H integration adds 3.
- Discovery: `./vendor/bin/pest -c phpunit.pgsql.xml --list-tests` — **504 tests**.
- Combined HRGA suite command: `./vendor/bin/pest -c phpunit.pgsql.xml tests/Feature/HrgaFoundationTest.php tests/Feature/HrgaEmployeeAdministrationTest.php tests/Feature/HrgaAttendanceLeaveTest.php tests/Feature/HrgaTrainingMedicalTest.php tests/Feature/HrgaCompanyAssetsTest.php tests/Feature/HrgaIntegrationTest.php` — **43 passed, 435 assertions**.
- Full suite command: `./vendor/bin/pest -c phpunit.pgsql.xml` — **502 passed, 2 skipped, 0 failed; 4,520 assertions**.
- The two skipped cases are the public Registration feature tests, which skip because `Features::registration()` is disabled in `config/fortify.php`.
- Pint, PHPStan, TypeScript, `npm run check`, frontend build, `git diff --check`, migration checksums, RBAC/provisioner consistency self-test, and candidate secret scan all pass. Secret scan found no actual environment file, private-key marker, or credential-shaped value among candidate changes; it printed no secret values.

## Requirement gaps and Business UAT checklist

Validate with representative HR & GA users and synthetic/non-production records:

1. Employee fields, employee numbering, Employee-to-User linking, users without accounts, employment statuses, and privacy of employee details.
2. Meaning of “Baru” and “Perlu dilengkapi”, summary card denominators/percentages, and Import/Export formats and authorization.
3. Attendance shift/session rules, status categories, corrections, and whether summaries represent dates, sessions, or employees.
4. Leave request versus record-only behavior, approval, status meanings, balances, and accrual. None is assumed implemented.
5. Training completion/pass meaning, result fields, certificate storage, and expiry policy.
6. Medical access by role/department, data minimization, retention/deletion policy, and permission grant governance.
7. Asset number format, asset categories, cross-department assignment, handover, transfer, inactive meaning, loss/damage, maintenance, and disposal.
8. Whether Fleet Unit integration and Accounting/asset depreciation are needed; they are not implemented.
9. Whether a Department change for an Employee with assigned Company Assets requires explicit handover or can preserve the current mismatch.

No Business UAT has been performed by this technical validation.

## Checkpoint recommendation

The intended checkpoint contains the cumulative Phase 5C–5H HRGA work only. It must exclude `docs/ERD-TRUSTINDO-AI.mmd`, `docs/ERD-TRUSTINDO-AI.svg`, and `docs/PRD-TRUSTINDO-AI.md`; no screenshots or local environment files should be staged. An explicit candidate staging list is provided in the final review response. This phase does not stage or commit.
