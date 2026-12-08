# Phase 7B.7A — Trading Technical Remediation

## Scope and preserved work

This phase addresses only the provisioner catalog guard and Vendor Quotation create eligibility. It adds no business workflow, grant, database change, migration, or deployment scope. Existing local Phase 7B.2 Purchasing, Phase 7B.3 documentation, Phase 7B.6 Trading tests/report, and QMS changes remain in the worktree. The three untracked ERD/PRD files were not touched. Nothing was staged, committed, pushed, or deployed.

At inspection, branch `raska` was at `2a1f68d148a9759619ca746436cbc5cd6edd93ce`, tracking `origin/raska` and ahead by one. The staging area was empty. All tests that write used `phpunit.pgsql.xml` and were preceded by a read-only identity check confirming `trustindo_ai_test`, `trustindo_app`, `/var/run/postgresql`, and empty `DB_URL`. No development database, migration, seeder, external database, or Neon provisioning was used.

## Provisioner catalog guard

### Root cause

`scripts/provision-neon-demo-admin.php` parsed the repository's `RbacSeeder` catalog and hard-coded an exact count of 100 permissions. The local Phase 7B.2 seeder adds two definitions, so the actual unique catalog is 102:

| Permission                                 | Seeder module            | Module access mapping | Default grant behavior                                                                                     |
| ------------------------------------------ | ------------------------ | --------------------- | ---------------------------------------------------------------------------------------------------------- |
| `vendor_purchase_orders.assign_department` | `vendor_purchase_orders` | `purchasing`          | Module is excluded from broad default grants; permission is absent from explicit Super Admin grant arrays. |
| `goods_receipts.assign_department`         | `goods_receipts`         | `purchasing`          | Module is excluded from broad default grants; permission is absent from explicit Super Admin grant arrays. |

The existing guard also verifies unique definitions and exactly 85 explicit/default Super Admin grants. That expected grant total remains 85; neither assignment permission is added to it. QMS and Medical modules remain excluded from default module grants, and no QMS, Internal Audit, Problem Record, or Medical permission may occur in the automatic grant arrays.

The guard now expects the reviewed 102-entry catalog and validates the identity/module of both new permissions, their Purchasing mappings, their exclusion from automatic grants, restricted-module exclusions, QMS/Medical grant exclusion, and the unchanged 85-grant total. Existing Fortify, hashing, credential-isolation, host validation, and production-confirmation checks remain in place. Mock credential values remain synthetic and the `--self-test-credential-isolation` branch returns before any database connection or provisioning code.

`scripts/lib/OperationalRbacProvisioner.php` and its Operational permission allowlist were not changed or expanded. The new unit regression checks ensure the two Purchasing assignment permissions remain outside that allowlist.

### Phase 7B.3 versus 7B.6 self-test report

The Phase 7B.3 report says the provisioner self-test passed as part of its focused unit suite. Repository inspection shows `tests/Unit/NeonOperationalDeploymentTest.php` tested `OperationalRbacProvisioner` and its Operational allowlist, but did not invoke `scripts/provision-neon-demo-admin.php --self-test-credential-isolation`. Phase 7B.6 explicitly invoked that script and it stopped at the stale 100-permission guard before reaching the mock self-test branch.

The repository contains no archived command transcript or source snapshot for the Phase 7B.3 run. Therefore the precise historical cause of the discrepancy cannot be established. It is clear that the Phase 7B.3 unit-test result alone was not evidence that the standalone credential-isolation self-test had run. In this phase, the standalone command and a regression test cover the catalog and grant constraints directly.

## Vendor Quotation authorization consistency

Previously `VendorQuotationAuthorization::canCreate()` required active user status, `vendor_quotations.create`, supplier visibility, and the existing department-scope rule. That rule permits a Super Admin with explicit permissions to pass department-code scope. `VendorQuotationService::create()` then separately required `activeDepartment()` to populate the Vendor Quotation's department ID and department snapshots. An unassigned Super Admin could therefore see the create form while every submission failed with 403.

`canCreate()` now additionally requires an active Department. The policy and Form Request already use this method, the controller's create route authorizes it, and the index already sends its result as `canCreate` for the frontend button. As a result, the index hides the action and direct create/store requests are denied consistently when no active Department exists. The service's existing Department requirement and all department policy rules remain unchanged. No `assign_department` permission, role-name bypass, or Super Admin Department change was added.

The regression test verifies the index prop is false, direct create and store return 403, and no Vendor Quotation or audit event is recorded. Existing tests and the Trading integration scenario verify a Purchasing user with an active Purchasing Department and required permissions can create a Vendor Quotation; missing permission remains denied.

Whether an explicitly permissioned Super Admin without a Department should create Vendor Quotations remains unconfirmed business policy. Under the existing data contract, the current safe behavior is to require an active Department.

## Workflow and outstanding requirements

The Trading workflow remains unchanged: calculation → released TAM Quotation → Customer PO → delivery note and customer invoice; Vendor Quotation → released Vendor PO → draft Goods Receipt → Vendor Invoice; and draft Purchase Request / Payment Request entries with their existing optional references. This Phase 7B.7A snapshot preceded the Phase 7B.4 Purchase Request–Payment Request reference integration, documented in `phase-7b4-purchase-payment-request-integration.md`. PR approval, formal Goods Receipt verification, automatic stock update, payment execution, and amount allocation remain unavailable and require client/business confirmation.

## Verification results

- Standalone provisioner self-test with synthetic fixtures: PASS; no database connection or Neon access.
- Focused Vendor Quotation, Vendor PO, Goods Receipt, Trading, Accounting, RBAC/navigation, and deployment-guard run: 147 passed, 0 failed, 1,780 assertions.
- Discovery: 562 tests (the Phase 7B.6 baseline of 561 remains, plus one new unit regression test).
- Full PostgreSQL suite: 560 passed, 2 skipped, 0 failed; 5,079 assertions.
- The two skipped tests remain the Registration tests because public registration is disabled in `config/fortify.php`.
- Pint (`composer lint:check`): PASS.
- PHPStan (`composer types:check`): PASS, zero errors.
- `npm run check`: PASS.
- TypeScript (`npm run types:check`): PASS.
- Frontend build (`npm run build`): PASS.
- `git diff --check`: PASS after final report creation.
- Migration SHA-256 manifest: all 61 entries PASS when checked from `database/migrations`. No migration was run.
- Neon Operational permission allowlist: unchanged; unit regression PASS.

## Candidate Phase 7B.7A checkpoint files

Files changed specifically in this remediation:

- `app/Services/VendorQuotationAuthorization.php`
- `scripts/provision-neon-demo-admin.php`
- `tests/Feature/Purchasing/VendorQuotationTest.php`
- `tests/Unit/NeonOperationalDeploymentTest.php`
- `docs/phase-7b7a-trading-technical-remediation.md`

Previously existing local changes remain separate and must be reviewed as part of any future checkpoint selection. No Phase 7B.7B Trucking work was started.

## Readiness

The two Phase 7B.6 technical blockers are corrected and their regression checks pass. The focused and full PostgreSQL suites and all requested quality gates pass. Business UAT remains outstanding, as do the explicitly listed Trading workflow decisions. This phase is technically **READY FOR COMMIT REVIEW**; it does not establish Business UAT or production/deployment readiness.
