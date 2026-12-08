# Phase 7D.7B.2B — Ownership Migration & Controlled Local Activation

**Status: NOT READY for Phase 7D.7B.3.** The approved schema migrations and Super Admin permission grant are present on the local development database. Ownership activation was attempted, but local HTTP requests failed with an application encryption-key error. The feature flag has been returned to `false`; the database was not rolled back or restored.

## Baseline and scope

- Repository: `/home/raskuy/Projects/trust-indo-am/trustindo-ai`
- Branch and HEAD: `raska`, `98fed5278434e58cbf6f7dd13178a3d71dbde369`
- Existing source, QMS, and ERD/PRD worktree changes were preserved. No implementation files were edited for this activation report. No changes were staged, committed, pushed, or deployed.
- The effective development connection was verified as PostgreSQL database `trustindo_ai`, user `trustindo_app`, over `/var/run/postgresql`; `DB_URL` was empty. Tests were explicitly directed to `trustindo_ai_test`.
- Existing local test-database fixture difference: the full suite discovers 664 tests on the working tree, while the isolated Phase 7D.7B.2A candidate discovers 663. The candidate passed 661 and skipped 2 (6,452 assertions). The working-tree full run is recorded below when it completes. This difference does not change the development database.

## Pre-activation impact assessment

Read-only inventory before migration found one Quotation, one Trucking calculation, and no Trading calculation. The Quotation was Draft, created by active Super Admin ID 1, sourced from Trucking calculation ID 1, and had no Customer PO or Schedule reference. The Trucking calculation was linked to that Quotation. No unlinked calculation was available as a test candidate. The Quotation audit event did not contain Department evidence.

The existing Quotation and its source calculation therefore remain Department `NULL`. No Department was inferred from the creator, customer, or current role, and no historical assignment was made. The `apasaja@example.test` User cannot gain visibility to this record from ownership activation; the creator remains the Super Admin. No downstream references were changed. No development business document, account, role assignment, or calculation value was modified.

This disposition avoids an unauthorized backfill and preserves creator access, but the feature-enabled application path could not be verified because HTTP failed before application pages rendered. It is not evidence that every legacy-null workflow is fully compatible.

## Backup

- PostgreSQL custom archive: `/home/raskuy/.local/share/trustindo-ai/backups/trustindo_ai_pre_7d7b2b_20261207_141046.dump`
- File permission: `0600`; containing directory: `0700`.
- SHA-256: `89631e0a77858316e7042f8f97bffab02a9042936eea3cb6f5268c423b01e827`
- `pg_restore --list` archive validation: PASS (723 entries).
- Restore test: NOT RUN. The archive is outside the repository and was retained. No restore was attempted.

## Migration activation

Before activation, the development database had 68 migrations applied and exactly these two approved ownership migrations pending:

1. `2026_12_09_090000_add_quotation_department_ownership`
2. `2026_12_09_100000_add_calculation_department_ownership`

They were applied individually and in the dependency order above. Final migration inventory: 70 applied, both ownership migrations applied, no ownership migration pending. Both changes are additive: nullable `department_id` columns, restrictive foreign keys, and `(department_id, created_at)` indexes. No backfill, deletion, cascade, role grant modification by migration, or transaction update occurred. Historical NULL counts remain Quotation 1, Trucking 1, Trading 0. Existing source and downstream references remain intact.

The Neon Operational manifest remains 66 entries and verifies 66/66. The two ownership migrations are not in that manifest; no Neon allowlist was expanded.

## Permission activation

The permission `quotations.assign_historical_department` allows an authorized Super Admin to assign a Department to an eligible historical Draft Quotation after validating evidence and its source. It is granted only to role slug `super_admin`, using the existing role-permission management service and its audit/session invalidation behavior. No Admin or User grant was added.

| Role        | Before | After |
| ----------- | -----: | ----: |
| Super Admin |    112 |   113 |
| Admin       |     79 |    79 |
| User        |     58 |    58 |

The role-permission relation and audit event were verified read-only after activation. No full seeder was run.

## Feature flag and runtime

Ownership was enabled briefly in the local development `.env` after schema and permission checks. Runtime smoke requests returned `/up` 200, while `/login`, `/dashboard`, Quotation list/create, Trucking and Trading pages, Schedule, Customer PO, and User Management returned HTTP 500. The sanitized Laravel log identified `Illuminate\Encryption\MissingAppKeyException` (“No application encryption key has been specified”); a later header warning was secondary error rendering.

The feature flag was then returned to `false`, as required by activation-failure handling. The local server was stopped. No migration rollback, permission removal, or database restore was performed. Current CLI-effective configuration was rechecked: ownership flag `false`, email verification `false`, password recovery `admin_assisted`, Delete/Restore lifecycle flag `true`, and no Laravel config cache. CLI reported an application key configured while the HTTP server logged it missing; the context discrepancy remains unresolved. The key was not displayed, changed, or rotated.

Runtime compatibility with the ownership-enabled application is **NOT VERIFIED**. No HTTP 500 after flag disable could be checked because the server was stopped. `/up` had been healthy during the attempted smoke test. Do not proceed to the next phase until the local application key/runtime discrepancy is safely resolved and smoke checks pass with ownership enabled.

## Regression and quality gates

All automated tests used PostgreSQL `trustindo_ai_test`, Unix socket `/var/run/postgresql`, user `trustindo_app`, empty `DB_URL`, a synthetic test `APP_KEY`, and ownership flag false. No automated test was directed at the development database.

- Focused ownership regression: 68/68 passed (725 assertions).
- Full isolated candidate regression: 663 discovered; 661 passed, 2 skipped, 0 failed (6,452 assertions).
- Full working-tree regression: 664 discovered; 662 passed, 2 skipped, 0 failed (6,453 assertions).
- Pint: PASS.
- PHPStan: PASS, 0 errors.
- TypeScript (`npx tsc --noEmit`): PASS.
- `npm run check`: PASS (format and lint checks).
- Frontend build: PASS.
- `git diff --check`: PASS before this report was added; rerun after final edit.
- Neon Operational migration manifest: PASS, 66/66.
- Provisioner credential-isolation self-test: PASS with mock values only; no database or external connection.
- Sanitized JWT-shape scan of 50 changed/untracked candidate files: 0 matches. `.env` and `.env.local` remain ignored.
- Browser walkthrough: PENDING. No browser tool was available; HTTP regression is not visual verification.

## Manual verification still required

After the local runtime encryption-key discrepancy is resolved without exposing or casually rotating the existing key, perform a visual walkthrough in an isolated test environment. Check `/login`, dashboard, quotation list/detail/create/release, both calculation modules, Customer PO references, Schedule, deleted listings, and User Management. Verify role and Department boundaries, the legacy-null record’s creator access, and that unassigned users do not acquire access. Use synthetic fixtures for write operations. Do not use or modify development business records as test fixtures.

Historical assignment remains outstanding. Any future assignment requires contemporaneous, validated Department evidence for the Quotation and its source calculation; none was found during this activation. Do not infer it from the creator or customer.

## Credential incident and readiness

The previously reported `VERCEL_OIDC_TOKEN` exposure remains **OPEN**. This phase did not use the token or access Vercel, Neon, production, or any cloud service. No revocation or rotation is claimed. The owner should rotate/revoke the exposed credential through Vercel account controls and review its audit history; do not paste the token into chat or repository files. Environment files remain ignored.

| Check                                   | Result                                                                                                       |
| --------------------------------------- | ------------------------------------------------------------------------------------------------------------ |
| Migration readiness / schema activation | PASS                                                                                                         |
| Database backup and archive validation  | PASS; restore test not run                                                                                   |
| Historical data integrity               | PASS; all legacy Department values remain NULL                                                               |
| Permission activation                   | PASS; Super Admin only                                                                                       |
| Current ownership feature flag          | `false` (disabled after runtime failure)                                                                     |
| Runtime compatibility with flag enabled | FAIL / unverified; MissingAppKeyException                                                                    |
| Regression and code quality             | Focused 68/68, isolated 661/663 (2 skipped), working-tree 662/664 (2 skipped), all listed quality gates PASS |
| Browser verification                    | PENDING                                                                                                      |
| Credential incident                     | OPEN                                                                                                         |
| Local technical readiness               | NOT READY                                                                                                    |
| Phase 7D.7B.3 readiness                 | **NOT READY**                                                                                                |

Phase 7D.7B.2B stops here. No subsequent implementation was started.
