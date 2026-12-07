# Phase 7D.7B.2C — Runtime Configuration Fix & Ownership Activation Closure

**Local ownership runtime: ACTIVE. Phase 7D.7B.3 readiness: NOT READY.** The application-key/runtime mismatch is corrected without generating or rotating a key, and anonymous HTTP smoke checks passed with ownership both disabled and enabled. Full suite runs with the global feature flag enabled exposed existing tests that rely on creating or reading records without explicit Department ownership. Those regression failures, together with pending authenticated/browser verification, block the next phase.

## Baseline and preservation

- Branch and HEAD: `raska`, `98fed5278434e58cbf6f7dd13178a3d71dbde369`.
- Development DB verified as PostgreSQL `trustindo_ai`, Unix socket `/var/run/postgresql`, user `trustindo_app`; `DB_URL` is empty.
- No migrations, seeders, role grants, accounts, business documents, or development transaction values were changed in this phase. All automated tests explicitly used `trustindo_ai_test` with PostgreSQL, `trustindo_app`, the local socket, empty `DB_URL`, and a synthetic test-only `APP_KEY`.
- QMS local changes and all three ERD/PRD documents were preserved. Index remains clean. Nothing was staged, committed, pushed, or deployed.

## Missing application key root cause

The Laravel CLI and HTTP child process were loading different environment files:

1. The shell had no `APP_ENV` or `APP_KEY` export. A normal CLI bootstrap loaded `.env`, where the existing development key was configured.
2. `php artisan serve` inherited `APP_ENV=local` into its HTTP child process (Laravel `ServeCommand` passes that variable through).
3. Laravel's `LoadEnvironmentVariables::checkForSpecificEnvironmentFile()` saw `APP_ENV=local` and selected `.env.local` because that file exists.
4. `.env.local` had no `APP_KEY`. The same runtime context also fell back to SQLite because it had no PostgreSQL `DB_*` values. The web child therefore logged `MissingAppKeyException`; the configured CLI context did not.

This was not caused by an invalid or absent key in `.env` and was not caused by a Laravel config cache. The root cause is confirmed by reproducing the Laravel selection: with `APP_ENV=local`, the application selects `.env.local`; before correction its effective key was missing and its database default was SQLite.

## Runtime configuration correction and key protection

- Copied the existing `APP_KEY` entry from `.env` to ignored `.env.local`; a local-only comparison reported **Match**. The AES-256-CBC key format/length check passed. No key value or fingerprint was displayed, generated, replaced, or rotated.
- Aligned `.env.local` with the development PostgreSQL connection values from `.env`: `pgsql`, `/var/run/postgresql`, port `5432`, `trustindo_ai`, `trustindo_app`, empty password and empty URL.
- Kept `EMAIL_VERIFICATION_ENABLED=false`, `PASSWORD_RECOVERY_MODE=admin_assisted`, and the existing Delete/Restore flag active. Set ownership false for the baseline smoke, then set ownership true in both `.env` and `.env.local` for the controlled activation.
- No config cache existed, so it did not need clearing. `.env` and `.env.local` remain git-ignored; both files are now mode `0600`.
- Runtime configuration was checked in both CLI-default and `APP_ENV=local` contexts. Both reported key configured, PostgreSQL `trustindo_ai`, ownership true, email verification false, recovery `admin_assisted`, Delete/Restore active, and no config cache.
- The local ignored `.env.local` already contains the previously reported `VERCEL_OIDC_TOKEN` entry. It was not read, printed, passed to a service, or used. Tightening the file mode does not close that incident.

## Server and HTTP smoke checks

The server was first restarted with `env -u APP_KEY php artisan serve --host=127.0.0.1 --port=8000` while diagnosing the mismatch. After correcting both environment files, it was also started normally with `php artisan serve --host=127.0.0.1 --port=8000`; this standard start now loads the selected environment correctly. The local server is currently running at `http://127.0.0.1:8000`.

With ownership false, then again with ownership true:

- `/up`: **200**.
- `/login`: **200**.
- `/dashboard`, Quotation list/create, Trucking list/create, Trading list/create, Schedule, Customer PO, and User Management: **302 to login** without an authenticated session.
- No HTTP 500, encryption exception, or schema mismatch was observed after the configuration correction. The only prior MissingAppKey entries are from the failed pre-correction run.

The 302s verify the unauthenticated middleware path only. No usable test-account password was available in the authorized context, so authenticated login, dashboards, scoped data, and deleted listings were not exercised over HTTP. No account credentials were guessed or changed.

## Database and authorization integrity

Read-only verification in the effective local context confirmed:

- 70 migrations recorded, including both approved ownership migrations; no migration was run in this phase.
- Grants unchanged: Super Admin 113, Admin 79, User 58.
- `quotations.assign_historical_department` remains assigned only to `super_admin`.
- Existing Quotation ID 1 remains Draft, created by Super Admin ID 1, linked to Trucking calculation ID 1, and has `department_id=NULL`. The Trucking calculation remains present with `department_id=NULL`; Trading calculation count remains zero.
- No historical assignment/backfill was performed. No record was made visible to the User account by assigning an inferred Department.
- Neon Operational manifest: 66/66; no ownership migration or grant was added to its allowlist.

## Regression results

The ownership-enabled test context was verified before execution to use only `trustindo_ai_test`, PostgreSQL, `trustindo_app`, and `QUOTATION_DEPARTMENT_OWNERSHIP_ENABLED=true`.

- Ownership-focused regression: **17/17 passed**, 145 assertions, with the flag explicitly true. It covers explicit Department assignment, User/ Admin/Super Admin scope, historical assignment evidence and role restriction, null-record protection, and OPS reference access.
- Full working-tree suite with flag true: **failed**. Pest reported 633 passed, 8 assertion failures, and 2 skipped; the JUnit report accounts for 21 test errors in addition to the 8 failures.
- Full isolated candidate suite with flag true: **failed**. 663 discovered: 632 passed, 21 errors, 8 failures, 2 skipped. Errors/failures cluster in older quotation, calculation, Schedule, and end-to-end fixtures that create/request records without the explicit Department now required while ownership is enabled. The ownership-specific tests themselves passed; the full suite cannot be marked green in this mode until those fixtures are made ownership-valid or the suite is split into a clearly configured compatibility run and explicit ownership-on cases.
- Backward-compatibility full regression with the flag false remains at the previously verified baseline: working tree 664 discovered/662 passed/2 skipped, isolated 663/661/2. The source/test code did not change in this configuration-fix phase.

Do not make the full suite appear green by silently overriding the ownership flag to false. The unresolved active-suite failures are reported as blockers.

## Quality gates

- Pint: PASS.
- PHPStan: PASS, 0 errors.
- TypeScript: PASS.
- `npm run check`: PASS after formatting the Phase 7D.7B.2B and Phase 7D.7B.2C reports (297 files formatted; no warnings or lint errors in 209 files).
- Frontend build: PASS.
- Neon Operational manifest/checksum: PASS, 66/66.
- Provisioner credential-isolation self-test: PASS with mock values only; no DB or external connection.
- Sanitized JWT-shape scan of candidate files: 0 matches. Ignored environment files were not scanned or printed.
- `git diff --check`: run after final documentation update; see final status recorded with this report.

## Browser, credential, and next-phase readiness

No browser/computer-use tool was available. Visual verification is **PENDING** and is not inferred from HTTP or Pest. After an authenticated test account is available, manually verify login, dashboard, User/Admin/Super Admin access, scoped quotation/calculation lists and details, ownership-aware creation, Schedule’s eligible Quotation selection and restricted financial fields, plus existing Delete/Restore. Use an isolated test environment and synthetic fixtures for writes.

Historical Department assignment remains outstanding. Evidence linking the existing legacy Quotation and its Trucking source to a Department was not found. Both records remain NULL; do not infer a Department from creator or customer.

`VERCEL_OIDC_TOKEN` remediation remains **OPEN**. No Vercel, Neon, production, or cloud access occurred and no revocation/rotation is claimed. The account owner must revoke/rotate the exposed token using account controls and review its activity.

| Check                                            | Result                                                                    |
| ------------------------------------------------ | ------------------------------------------------------------------------- |
| Root cause and runtime config correction         | PASS; `.env.local` selection mismatch corrected                           |
| Existing application key preservation            | PASS; existing key copied, local comparison Match                         |
| Baseline HTTP smoke, ownership false             | PASS for public and unauthenticated routes                                |
| Ownership activation and effective runtime flag  | ACTIVE in `.env` and `.env.local`; both contexts verified                 |
| Ownership-enabled HTTP smoke                     | PASS for public and unauthenticated routes                                |
| Database integrity / grants                      | PASS; unchanged from approved 7D.7B.2B activation                         |
| Ownership-focused regression                     | PASS, 17/17                                                               |
| Full regression with ownership true              | PASS after stabilization; 664 discovered, 662 passed, 2 skipped           |
| Full backward compatibility with ownership false | PASS; 664 discovered, 662 passed, 2 skipped                               |
| Browser/authenticated walkthrough                | PENDING                                                                   |
| Credential incident                              | OPEN                                                                      |
| Local runtime readiness                          | PASS for automated regression and HTTP smoke; browser walkthrough pending |
| Stabilization readiness                          | **READY for checkpoint review**; browser walkthrough remains manual       |

Phase 7D.7B.2C stops here. No Phase 7D.7B.3 work was started.

## System stabilization follow-up

On 7 December 2026, the ownership-enabled regression failures were traced to legacy fixtures that omitted the explicit Sales Department now required for Admin/Super Admin records, plus inconsistent fixture ownership in Sales-to-Operations references. Fixtures were corrected to use valid synthetic actors and explicit ownership. A real authorization inconsistency for nonstandard non-admin roles was also corrected: calculation and Quotation Department options now follow their Position Department, and submitted Department overrides are prohibited. Existing authorization scope was preserved.

- Focused ownership regression: **63/63 passed**, 758 assertions.
- Full working-tree regression, ownership enabled: **664 discovered; 662 passed; 2 skipped; 0 failures/errors**.
- Full working-tree compatibility regression, ownership disabled: **664 discovered; 662 passed; 2 skipped; 0 failures/errors**.
- Full isolated candidate regression, ownership enabled: **663 discovered; 661 passed; 2 skipped; 0 failures/errors**.
- Pint, PHPStan, TypeScript, `npm run check`, frontend build, 66-entry Neon manifest checksum, and provisioner credential-isolation self-test: **PASS**.
- PostgreSQL development DB and grants were checked read-only: `trustindo_ai`, 70 migrations, grants 113/79/58; no development migration, seeder, grant, or record change was made.
- Local HTTP smoke: `/up` and `/login` returned 200; protected routes redirected to login; no HTTP 500 or schema mismatch observed. Authenticated workflow coverage was provided by isolated synthetic-account feature tests. No browser walkthrough was available.

QMS changes and ERD/PRD documents remain outside the proposed checkpoint. The Vercel credential incident remains **OPEN**; no cloud access or remediation claim is made. This stabilization follow-up closes the ownership regression blocker; visual browser verification remains a manual follow-up.
