# TRUSTINDO AI — Phase 7D.6D.6

## Status

Delete and Restore is active in the local development database and application configuration. Activation is limited to the approved five draft document types. No document was deleted or restored during activation. This phase made no staging, commit, push, deployment, Neon, or production changes.

## Preflight and backup

- Branch `raska`; HEAD `b21cdeb04efed8eaa5df34a76ea9bdee175f709b`.
- The working tree already contained substantial local work: 207 status entries at preflight. The index remains empty; this phase did not clean or overwrite the QMS, ERD/PRD, or earlier phase changes.
- Effective development connection: local PostgreSQL database `trustindo_ai`, user `trustindo_app`, socket `/var/run/postgresql`, empty `DB_URL`.
- Before migration, created `/tmp/trustindo-ai-phase7d6d6-backup.oHlBGN/trustindo_ai_before_business_soft_delete.dump`; mode `0600`. `pg_restore --list` passed. SHA-256: `107168bc22dc3b887c604fb51e4692e18266ffb3b0c767d7f9c7eaf122dd89d4`.

## Database and permission activation

Applied only these two migrations, in dependency order, with explicit migration paths; no seeder or reset was run:

1. `2026_12_08_090000_add_business_draft_soft_deletes.php`
2. `2026_12_08_100000_add_purchasing_draft_soft_deletes.php`

All 68 development migrations now report `Ran`; no migration is pending. Nullable `deleted_at` columns exist on `quotations`, `vendor_quotations`, `vendor_purchase_orders`, `purchase_requests`, and `operational_schedules`. The two local migrations remain outside the Neon manifest.

Added the 10 corresponding `*.delete` and `*.restore` permissions to the catalogue. Using the existing RBAC permission management service in a transaction, granted those permissions to Super Admin and Admin. Existing grants were retained; permission updates produced two audit entries and invalidated the affected sessions. User gained no new permission.

| Role        | Before | After | New lifecycle grants |
| ----------- | -----: | ----: | -------------------: |
| Super Admin |    102 |   112 |                   10 |
| Admin       |     69 |    79 |                   10 |
| User        |     58 |    58 |                    0 |

The existing module allowlists, Department scopes, assignments, approval policies, Medical protections, ownership checks, and business rules were not changed. Development still has 10 active users and 0 soft-deleted users.

## Local runtime

- `BUSINESS_DATA_LIFECYCLE_ENABLED=true` is set in ignored local `.env` and `.env.local`; effective configuration is true.
- `EMAIL_VERIFICATION_ENABLED=false` and `PASSWORD_RECOVERY_MODE=admin_assisted` remain effective.
- Config cache was refreshed after the flag change and cleared before test execution to keep test configuration isolated. The local app server remained available.
- Live HTTP checks returned 200 for `/up` and `/login`. Guest requests to Dashboard and the five module routes redirected to login (302); no 500 or undefined-column error occurred.
- An authenticated browser walkthrough was unavailable. A direct kernel smoke harness could not establish a login session and redirected to login, so authenticated deleted-view capability is verified by the authenticated feature tests below, not claimed as a manual browser check. The first harness request created ordinary session records; no account, role assignment, business document, or business data was changed.

## Regression and quality gates

- Focused Business Delete/Restore regression: **9 passed, 62 assertions**.
- Full PostgreSQL regression on `trustindo_ai_test`: **637 discovered, 635 passed, 2 skipped, 0 failed; 6,040 assertions**. Test connection was explicitly set to `trustindo_ai_test`; development was not used for tests.
- Full isolated snapshot regression, copied outside the repository and run serially against `trustindo_ai_test`: **637 discovered, 635 passed, 2 skipped, 0 failed; 6,040 assertions**. The direct Pest runner exited successfully. Snapshot setup issues (omitted `APP_KEY` and empty Laravel runtime directories) were corrected without copying local storage data or exposing the key.
- The first full invocation encountered test database setup races. Re-running serially passed completely.
- Test discovery: **637 tests**.
- Pint: **PASS**.
- PHPStan: **PASS, 0 errors**.
- TypeScript: **PASS** (`npm run types:check`).
- `npm run check`: **PASS**, 286 formatted and 209 linted files.
- Frontend build: **PASS**, 2,442 modules transformed.
- Neon manifest: **66/66 SHA-256 entries pass**; this phase did not add the two local migrations to the allowlist.
- `git diff --check`: **PASS**.
- Provisioner credential-isolation self-test: **PASS**, mock values only.
- High-confidence secret-pattern scan: **0 matching files**; environment files and generated/dependency directories excluded.

## Outstanding verification and checkpoint

The local feature is active and the implementation is ready for a Phase 7D.6E checkpoint review. No browser visual walkthrough or concurrent delete-versus-reference stress test was performed. No destructive proof action was taken against development data.
