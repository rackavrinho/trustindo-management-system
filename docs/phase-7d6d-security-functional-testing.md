# TRUSTINDO AI — Phase 7D.6D Security & Functional Testing

## Status

**READY for Phase 7D.6E, subject to the outstanding manual browser walkthrough.** Automated security and functional regression passed on PostgreSQL. One medium-severity account recovery risk found in profile email changes was fixed and covered by regression tests. The development database and its accounts were only inspected read-only. Nothing was migrated, seeded, staged, committed, pushed, or deployed.

## Repository and database baseline

- Branch: `raska`
- HEAD: `b21cdeb04efed8eaa5df34a76ea9bdee175f709b`
- The starting tree already contained the Phase 7D.6 implementation, local QMS changes, and untracked ERD/PRD documents. At report creation, Git shows 130 existing status entries (98 modified, 3 deleted, 29 untracked), with an empty index. Those pre-existing changes were preserved. This report adds one untracked file.
- No schema or migration was added in Phase 7D.6D. Migration checksum remains 65/65.

Development was checked with read-only Laravel/PostgreSQL queries: database `trustindo_ai`, user `trustindo_app`, driver `pgsql`, socket `/var/run/postgresql`, empty `DB_URL`, and `EMAIL_VERIFICATION_ENABLED=false`. There are 9 users, 10 individual module allowlist rows, 0 Department-scope rows, and 65 migration rows. Runtime grants remain Super Admin 102, Admin 69, User 58. No personal or medical record values were queried. These aggregates match the preceding activation report.

Before each full test run, Laravel’s effective connection was checked with explicit testing environment variables and `phpunit.pgsql.xml`: `trustindo_ai_test`, `trustindo_app`, PostgreSQL socket `/var/run/postgresql`, empty `DB_URL`, synthetic testing-only `APP_KEY`, and 65 existing migrations. All tests that write used that database. No test ran against `trustindo_ai`.

## Architecture and access checks

- Runtime route inventory contains User Management endpoints under `settings/users`. It contains no `/settings/roles` page or role-permission editor endpoint.
- The UI and authorization continue to combine account status, single business role, role grants, per-user module allowlist, Department access, policy, ownership, and business rules. Direct URLs are covered by feature tests; frontend visibility is not the authorization boundary.
- `CreateEmployeeTest` covers departmentless Admin with manual title “Direksi” and explicit Sales/Purchasing scopes; User without Department is rejected; Super Admin may omit Department and Position. It also covers no-scope Admin, empty module allowlist, and independent selections.
- `ModuleAccessRestrictionTest` covers separate allowlists, deny-all empty allowlists, direct URLs, the need for both a module grant and matching Department scope, Department access without module access, module access without Department scope, User Management denial, and preserved scope after role changes.
- `InitialPasswordChangeTest` and authentication tests cover login redirect when Dashboard is not granted, no business access before initial password change, email verification enabled/disabled behavior, inactive accounts, registration disabled, reset, rate limiting, 2FA, and session version invalidation.
- User-management tests cover protected role/status/password fields, self and last-Super-Admin safeguards, role assignment authorization, audit rollback, and affected-session invalidation. Medical separation and purchase approval/workflow protections are covered by the existing regression suite; no grants were changed.
- QMS Department scope tests cover list and summary totals, detail, mutation, and explicit cross-scope behavior. Existing Purchasing, Accounting, HRGA, Trading, Trucking, and operational reference/policy tests were included in the full suite.

The baseline grant inventory is unchanged. No automated role grant expansion, allowlist change, or account assignment was performed.

## Security findings and remediation

### Medium — Profile email change could enable persistent account takeover

- **Affected endpoint:** `PATCH /settings/profile`.
- **Root cause:** An authenticated session could change its account email without re-entering the current password. With a stolen session, an attacker could move the recovery address and attempt a password reset to retain access after the session ended.
- **Remediation:** Email changes now require the current password. An unchanged email does not. The controller only fills the validated `name` and `email` fields, so the confirmation field cannot be mass-assigned. Existing behavior remains: an email change clears `email_verified_at`; verification notification is sent only when verification is enabled.
- **Regression verification:** Missing current password leaves the old email and verification state unchanged and sends no notification. A valid current password allows the change, clears verification, and sends a verification notice when enabled. The local disabled-verification path also passes without sending a notice.
- **Remaining risk:** As with any authenticated account action, a stolen session plus the user’s current password can authorize the change. No independent second factor was added to this profile operation.

### QMS employee selection scope hardening (no independently exploitable endpoint finding)

The selected employee branch in `ProblemRecordAuthorization::employees()` accepted a selected ID without a department predicate. Its existing controller caller supplies the employee already attached to a record that the user is authorized to edit, rather than a request-controlled ID, so testing did not establish an independently exploitable data exposure. The query now limits a selected employee to the authorized record department and permits a transferred employee only when that employee remains referenced by a record in that department. A regression test rejects an unrelated employee from another department and preserves valid historical assignments. This is defense-in-depth for QMS Department scoping, not a claim of a separately proven vulnerability.

No other Critical, High, Medium, or Low issue was confirmed in the tested scenarios. This is a scoped application assessment, not a claim that the application is free of vulnerabilities.

## Regression results

The recorded Phase 7D.6C.1 baseline was 601 tests discovered, 599 passed, 2 skipped, 0 failed.

- Focused auth, User Management, RBAC, profile, initial-password, dashboard, workspace, and QMS regression: **188 discovered, 186 passed, 2 skipped, 0 failed** (1,204 assertions).
- Full working-tree PostgreSQL regression: **603 discovered, 601 passed, 2 skipped, 0 failed** (5,737 assertions). This is two new tests over the reported 601-test baseline; both added security regressions pass.
- Full isolated Phase 7D.6 candidate regression: **602 discovered, 600 passed, 2 skipped, 0 failed** (5,708 assertions). The temporary snapshot excluded the unrelated local QMS foundation removal by restoring the prior foundation controller/page/route/test there; current QMS Department-scope authorization and tests were retained. The one-test discovery difference is the local QMS “foundation page absent” test, intentionally excluded from the candidate. The working tree was not restored or altered for this isolation.
- An initial focused run caught two failures in the new historical employee filter. The query was corrected, then the focused suite, full suite, and isolated full suite all passed. No security assertion was removed.

## Quality gates

- Pint: PASS.
- PHPStan: PASS, 0 errors.
- TypeScript (`npm run types:check`): PASS.
- `npm run check`: PASS (278 formatted files, 208 linted files).
- Frontend build: PASS (2,441 modules transformed).
- Migration checksums: PASS, 65/65.
- `git diff --check`: PASS.
- Provisioner credential-isolation self-test: PASS using mock values only; no external database connection.
- High-confidence secret scan: 130 existing changed/untracked files scanned before this report was added; 0 secret-pattern hits, 0 binary files, 0 backup files. `.env` was excluded from the scan and remains ignored/untracked as expected.

## Browser verification and remaining work

No browser automation/session tool was available in this run. HTTP/Inertia feature tests and source-level checks passed, but this is not a visual browser walkthrough. For Phase 7D.6E, use a valid isolated local test session to manually verify login, initial password change, Dashboard/sidebar capabilities, User Management list/create/edit, manual title, module checklist, Department scopes, validation messages, and forbidden direct URLs. Do not create a test account in the development database for this walkthrough.

Other remaining risk is limited to behavior not covered by the automated fixtures and visual/manual interaction. No database migration or activation is required for the two Phase 7D.6D fixes.

## Files changed by Phase 7D.6D

- `app/Http/Requests/Settings/ProfileUpdateRequest.php`
- `app/Http/Controllers/Settings/ProfileController.php`
- `resources/js/pages/settings/profile.tsx`
- `app/Services/ProblemRecordAuthorization.php`
- `tests/Feature/Settings/ProfileUpdateTest.php`
- `tests/Feature/QmsProblemRecordTest.php`
- `docs/phase-7d6d-security-functional-testing.md`

The existing HRGA/QMS changes, earlier Phase 7D.6 implementation, audit reports, and three ERD/PRD files remain present and unstaged. No development data, account, password, role grant, Department assignment, or module allowlist was changed.
