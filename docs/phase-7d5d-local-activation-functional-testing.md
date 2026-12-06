# Phase 7D.5D — Local Activation & Functional Testing

## Repository and scope

- Branch: `raska`; HEAD at verification: `65b4ea6aaa9d965da489f9fd168e26802b3ddb17` (4 commits ahead of `origin/raska`).
- Phase 7D.5A–7D.5C, QMS-local work, and the three pre-existing untracked ERD/PRD documents were preserved. No source-code edits were made for this local activation report.
- No staging, commit, push, deployment, Neon provisioning, or production/UAT access was performed.

## Development database and backup

The effective Laravel connection was checked before database writes with a read-only `SELECT current_database(), current_user` and connection configuration inspection: PostgreSQL database `trustindo_ai`, role `trustindo_app`, Unix socket `/var/run/postgresql`, and empty `DB_URL`. This was the local development database; test execution used a separate explicit `trustindo_ai_test` connection.

A pre-change custom-format PostgreSQL backup was created outside the repository at `/home/raskuy/.local/share/trustindo-ai/backups/trustindo_ai_pre_phase_7d5d_20261206.dump`. File permissions are owner-only (`0600`). `pg_restore --list` successfully read the archive. No restore was attempted.

Before applying the approved migration, the approval migration was the only pending migration. The pre-change Purchase Request inventory was 2 records, both `draft`, with 2 existing PR–Payment Request pivot rows. Only `2026_12_06_100000_add_purchase_request_approval_workflow.php` was applied by explicit path. It was additive; draft records and existing pivot rows remained unchanged. Its status is `Ran`; current migration status reports 63 ran and 0 pending. The migration checksum manifest verifies all 63 entries.

## Permission activation

Only the seven requested permission records were registered idempotently. The current source catalogue contains 109 permissions; the local database has 110 rows because it retains one legacy `dashboard.view_department` permission absent from the current source catalogue. The source default-grant list remains 85.

The `super_admin` role is held only by user ID 1. The role received these four explicit local grants: `purchase_requests.assign_department`, `payment_requests.assign_department`, `vendor_quotations.assign_department`, and `purchase_requests.submit`. The remaining three workflow permissions are registered but not granted to Super Admin: `purchase_requests.review`, `purchase_requests.approve`, and `purchase_requests.reject`. Existing create/view and Purchasing approved-PR access were already present. Medical grants, department, HRGA/QMS grants, default grants, and Neon Operational allowlist were not changed. `RbacSeeder` was not run.

Three isolated synthetic local accounts were used, with Accounting-only or Purchasing-only module allowlists and least-privilege roles. The requester, approver, and Purchasing viewer were separate accounts; the approver was assigned to an active Accounting position. The existing Accounting Tester and business accounts were not changed. Synthetic passwords were held outside the repository in a protected local directory and are not recorded here.

## Browser functional smoke tests

Local browser smoke testing used headless Google Chrome through Playwright against the locally running application. This is a browser interaction test; it did not use the user's Super Admin browser credentials. Application behavior was exercised with scoped synthetic requester, approver, and Purchasing accounts. No page-level JavaScript errors were observed in the successful flows.

- **Purchase Request:** requester opened the create form, selected the only permitted Accounting department, created a draft, and submitted it. Draft showed the submit action. A separate Accounting approver opened the department-scoped review queue and approved one submitted request. The same approver rejected a second submitted request; the rejection action remained disabled until a reason was provided.
- **Approval integrity:** the approved and rejected records have distinct submitter and decision actor IDs. Their status metadata records approver ID 6. Exactly one `purchase_request.approved` and one `purchase_request.rejected` audit event were found for these synthetic records. A third request remains submitted and a fourth remains draft. No contradictory decision or duplicate decision event was produced.
- **Payment Request:** the create selector exposed the requester's own draft and approved PR, and excluded submitted and rejected PRs. A synthetic draft Payment Request was created with a manually entered amount and linked to the approved PR. The pivot and reverse relation point to the same records; the PR remains approved. No payment was executed.
- **Purchasing approved-PR view:** the Purchasing-only account saw the approved synthetic PR and did not see draft, submitted, or rejected records. The detail page was read-only, did not expose the rejection reason, and had no approval action.
- **Vendor Quotation:** the Purchasing user opened the create form, selected the authorized existing synthetic supplier, and created a draft quotation. The detail page showed the supplier, reference, amount, date, and draft status. No supplier record was modified.

The browser run opened and used the three create forms, but did not verify the create buttons on each index page under Super Admin. It did **not** use Super Admin for create-form interaction or exercise Super Admin's department selector. The Purchasing account already had an assigned department, so its Vendor Quotation form correctly did not require manual department assignment. Super Admin's explicit grants/effective permissions were verified at the database/RBAC level. Pixel-level visual review was not performed.

## Synthetic data inventory

All listed rows are marked with Phase 7D.5D test text and were intentionally retained for local testing.

| Entity                                   |        ID | Result                                                                  |
| ---------------------------------------- | --------: | ----------------------------------------------------------------------- |
| Synthetic requester                      |         5 | Accounting-only module allowlist                                        |
| Synthetic approver                       |         6 | Accounting-only, active Accounting position; review/approve/reject only |
| Synthetic Purchasing viewer              |         7 | Purchasing-only module allowlist                                        |
| Purchase Request                         |         3 | Approved; submitted by 5, approved by 6                                 |
| Purchase Request                         |         4 | Rejected; submitted by 5, rejected by 6                                 |
| Purchase Request                         |         5 | Submitted, awaiting decision                                            |
| Purchase Request                         |         6 | Draft                                                                   |
| Payment Request                          |         3 | Draft, linked to PR 3; manually entered amount                          |
| Vendor Quotation                         |         1 | Draft; references the existing synthetic supplier ID 1                  |
| Payment Request ↔ Purchase Request pivot | 1 new row | PR 3 ↔ Payment Request 3                                                |
| Approval decision audit events           |         2 | One approval event and one rejection event                              |

No Vendor PO or other purchasing document was created automatically. Synthetic documents were not deleted.

## Automated verification and quality gates

Before running tests, the effective Laravel test connection was verified read-only as `trustindo_ai_test`, `trustindo_app`, `/var/run/postgresql`, PostgreSQL, with empty `DB_URL`. Pest was invoked with `phpunit.pgsql.xml` and explicit environment overrides.

- Focused Accounting, Purchasing, approval, Payment Request, approved-PR, Vendor Quotation, and deployment-guard tests: **51 passed, 781 assertions, 0 failed**.
- Full PostgreSQL regression: **585 discovered; 583 passed, 2 skipped, 0 failed; 5,595 assertions**. The two skips are the registration feature tests, because Fortify registration is intentionally disabled in `config/fortify.php`.
- Pint: PASS.
- PHPStan: PASS, 0 errors.
- `npm run check`: PASS (267 files formatted, 208 files linted without warnings/errors).
- TypeScript (`npm run types:check`): PASS.
- Frontend production build (`npm run build`): PASS.
- Migration checksum verification: **63/63 PASS**.
- Provisioner credential-isolation self-test: PASS; mock-only path exits before any database/Neon connection.
- `git diff --check`: PASS.

## Remaining checks and readiness

- The local activation and synthetic cross-department workflow are functionally verified. Business UAT, remote deployment, and production readiness are outside this phase and remain unverified.
- Browser checks did not authenticate as Super Admin and did not perform pixel-level visual inspection. If the checkpoint requires proof of the exact Super Admin browser experience, verify that account in the local browser separately.
- Repository changes from prior phases remain uncommitted and unstaged; the existing local QMS changes and three untracked ERD/PRD files were left untouched.
- Status: **NOT READY to claim all Phase 7D.5D acceptance criteria complete** until the exact Super Admin browser checks (index create buttons, department selectors, and create/submit/payment-reference flow) are performed. The synthetic requester/approver/Purchasing functional flows and automated regression are complete. This does not mean ready for production deployment.

## Phase 7D.5D.1 — Super Admin authorization verification

This follow-up was read-only against the local development database. No credential, password, session data, or reset mechanism was accessed. No database grant or source-code change was made.

- User ID 1 is active and email-verified, has role `super_admin`, and has no Department or Position. `module_access_configured` is false and there are no user-specific module allowlist rows, so the account is unrestricted by a configured allowlist.
- Effective permission checks return true for the four explicit grants: `purchase_requests.assign_department`, `payment_requests.assign_department`, `vendor_quotations.assign_department`, and `purchase_requests.submit`. Existing `purchase_requests.view/create`, `payment_requests.view/create`, `vendor_quotations.view/create`, and `purchasing.approved_purchase_requests.view` are also effective. Review, approve, and reject permissions are false. `medical_records.view` is false.
- The role remains held only by user ID 1. No permission cache is used by `User::hasPermission`; it resolves the role grant and module restriction from database relations on each check. Laravel configuration is not cached in this local process. The permission-to-module mapping is Accounting for PR/Payment Request and Purchasing for Vendor Quotation/approved PR.
- Policy/Gate checks for `create` on Purchase Request, Payment Request, and Vendor Quotation return true for user ID 1. The approved-PR view policy returns true because its dedicated permission is present. These routes remain behind authenticated/verified middleware and policy checks; no Super Admin name-based create or approval bypass was introduced.
- The three create controllers provide page-specific `canCreate` props, and frontend index buttons are conditional on those props. The create endpoints authorize the corresponding policy before returning the form. For an unassigned eligible creator, explicit department assignment is required: the Purchase Request and Payment Request selectors each return only active Accounting (ACC); the Vendor Quotation selector returns only active Purchasing. The assignment permission does not grant review/approval or broader record ownership.
- `HandleInertiaRequests` shares view/navigation capabilities (`canViewPurchaseRequests`, `canViewPaymentRequests`, `canViewVendorQuotations`, and `canViewApprovedPurchaseRequests` are true for this account); create visibility is supplied by each index controller's `canCreate` prop. Existing HRGA and QMS capabilities remain present; Medical view remains false.

Feature tests were run after re-verifying the effective test connection as PostgreSQL `trustindo_ai_test`, `trustindo_app`, `/var/run/postgresql`, with empty `DB_URL`, using `phpunit.pgsql.xml` and explicit environment overrides:

- `tests/Feature/Accounting/PurchaseRequestTest.php`
- `tests/Feature/Accounting/PaymentRequestTest.php`
- `tests/Feature/Purchasing/VendorQuotationTest.php`
- `tests/Feature/Purchasing/ApprovedPurchaseRequestTest.php`
- Result: **34 passed, 511 assertions, 0 failed**. The tests cover explicit assignment selectors, create authorization and department limits, create-button props, the approved-only Purchasing list/detail, and denial without the relevant permission.

No interactive Super Admin browser session or browser connector was available. Only Chrome crash-report processes were present; no existing authenticated application session was used. Therefore browser verification as the actual Super Admin remains **NOT VERIFIED**. This is an access/session availability limitation, not a detected authorization defect. Do not infer a browser PASS from the database and feature-test evidence. The user must open the local application in their existing Super Admin session and confirm the three create buttons/forms and the approved-PR view.

No defect was found, so no source code, database grant, account, or workflow was changed in Phase 7D.5D.1. The previous readiness decision remains **NOT READY to claim complete Phase 7D.5D acceptance** until that manual Super Admin browser check is completed. No staging, commit, push, or deployment was performed.
