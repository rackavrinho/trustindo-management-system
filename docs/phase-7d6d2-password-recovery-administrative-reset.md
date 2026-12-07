# TRUSTINDO AI — Phase 7D.6D.2 Password Recovery & Administrative Reset

## Status

**READY for Phase 7D.6E.** Automated regression and quality gates passed. Browser visual walkthrough was unavailable; manual UI verification remains suitable for Phase 7D.6E. No account, password, role assignment, permission grant, Department, module allowlist, verification timestamp, or development database content was changed. No migration or seeder was run. All implementation remains unstaged and uncommitted.

## Repository baseline

- Branch: `raska`.
- HEAD: `b21cdeb04efed8eaa5df34a76ea9bdee175f709b` (`feat: complete accounting and purchasing request authorization and approval workflow`).
- No Phase 7D.6E checkpoint exists.
- The working tree began with 135 existing status entries and an empty index, including local QMS changes and ERD/PRD and Phase 7D.6A–7D.6D.1 documents. Those changes are preserved.
- Development runtime was inspected read-only via the running application/PostgreSQL process: `trustindo_ai`, `trustindo_app`, PostgreSQL over `/var/run/postgresql`; email verification was false. Runtime grants remain Super Admin 102, Admin 69, User 58. Business roles `admin` and `user` are not system roles; Super Admin is protected as a system role.
- A separate read-only account-status aggregate found 10 users, 3 unverified (all active), and 0 inactive-unverified. No email addresses or account details were selected. If email verification is re-enabled later, those 3 accounts remain unverified and will be subject to the existing verification gate; password-recovery mode does not change those statuses.
- A fresh artisan CLI bootstrap had no inherited DB variables and selected its SQLite fallback. No reads or writes were made through that fallback. Automated-test target was separately verified before tests: PostgreSQL `trustindo_ai_test`, `trustindo_app`, socket `/var/run/postgresql`, empty DB_URL, and 65 migrations. All test commands explicitly used this target.

## Existing authentication architecture

Laravel Fortify owns the login, forgot-password, reset-password, rate-limiting, and two-factor routes. Existing `ResetUserPassword` handles Fortify email resets and increments `session_version`; the `User` model only sends reset notifications to active accounts. Initial-password change is already implemented through `must_change_password_at`, `ChangeInitialPasswordRequest`, `InitialPasswordController`, and `RequireInitialPasswordChange`. `EnsureSessionVersion` invalidates sessions when the stored version changes. The existing user-update permission and `UserPolicy` provide the administrative authorization boundary. There was no Super Admin administrative-reset action before this phase.

## Password recovery mode and public flow

`config/password_recovery.php` centralizes `PASSWORD_RECOVERY_MODE` with `email` and `admin_assisted` modes. An invalid value resolves to `admin_assisted` and is marked invalid in config; middleware treats every value except `email` as fail-closed. The development-only `.env` and `.env.local` now both select `admin_assisted`. `.env.example` defaults to `email`, leaving production defaults unchanged. PHPUnit explicitly sets email mode so the preserved Fortify tests continue to exercise email recovery independently of the developer's local mode. Recovery mode is independent from `EMAIL_VERIFICATION_ENABLED`.

The login page keeps its existing password field, show/hide behavior, and authentication layout, and exposes “Lupa Password?”. Admin-assisted mode displays “Lupa Password?”, the specified Super Admin guidance, the temporary-password/required-change explanation, and “Kembali ke Login”, with no email field or account lookup. Email mode keeps the existing Fortify form. Fortify success and failure response contracts now use one generic public response, avoiding account enumeration while preserving reset notifications and broker behavior in email mode.

In admin-assisted mode, backend middleware allows the forgot-password information GET and returns 404 for email-send POST, reset-token GET, and reset POST. This prevents stale links and direct HTTP requests from bypassing the configured mode; hiding the form alone is not relied on. Email mode retains Fortify token expiry, broker throttling, single-use semantics, and reset handling.

## Administrative reset and authorization

The User Management table exposes a key action only where the actor and target pass server-side policy. The dialog shows the target name, email, and business role; accepts a temporary password, confirmation, and the current Super Admin password; provides visibility toggles, field/global error feedback, processing state, cancellation, and secret-field clearing on success or close. It does not write credentials to browser storage or return a temporary password in props or the response.

The existing `users.update` permission is the administrative capability; no permission or runtime grant was added. `UserPolicy::resetPassword` requires an active Super Admin with that grant, disallows self-reset, and limits targets to Admin/User business accounts. Admin, User, guests, and any Super Admin target are denied. The controller validates permission again through the policy, and the service re-locks actor/target rows and checks the actor's current password again before updating.

Within one transaction, the service hashes the temporary password, sets `must_change_password_at`, increments `session_version`, rotates `remember_token`, deletes the user's broker reset token, and records `user.password_reset_by_admin`. It does not modify active status, business role, Department, module allowlist or Department scopes, `email_verified_at`, or two-factor secrets/recovery codes. Session invalidation is limited to the target via version comparison; the actor remains signed in. Resetting a disabled account never reactivates it.

Temporary-password rules use Laravel's configured default password policy, confirmation, and a distinct value requirement at the user's subsequent initial-password change. The actor's current password is checked both by request validation and under the service transaction lock. Laravel's exception handler excludes `password`, `password_confirmation`, and `current_password` from flashed input. Audit data contains actor/subject IDs, action/time, success, session/token invalidation, and forced-change metadata only; the log view allowlists only these safe fields. Passwords, hashes, tokens, and 2FA data are omitted.

The temporary password is never sent by email. The Super Admin must verify the recipient's identity and use an approved secure internal channel to share it.

The existing initial-password route gate prevents business-module access until the new password is changed. A password equal to the temporary password is rejected as the replacement password. Existing 2FA challenge remains active after reset; the reset service preserves its secret, recovery codes, and confirmation timestamp. No emergency Super Admin backdoor or public recovery endpoint is provided; a locked-out sole Super Admin requires a separately controlled server-side identity-verified emergency procedure.

## Database, grants, and local activation

No migration or schema change is required: existing password, `must_change_password_at`, `session_version`, `remember_token`, reset-token table, and audit log cover the feature. No permission change is required. Development account data and grants were not changed. Local recovery-mode values are set to `admin_assisted` in ignored `.env` and `.env.local`; verification remains false in development and its production default remains true. No migration, seeder, database reset, Neon, or production connection was used.

Configuration cache was absent and cleared. Fresh local configuration reports `APP_ENV=local`, `admin_assisted`, valid configuration, email verification false, and no config cache. The live `/up` endpoint returned 200; live `/forgot-password` returned 200 and its Inertia payload included assisted mode and the required page copy. The running app reflected the setting without a process restart. No development DB write was needed.

## Files added or updated by this phase

- Added `config/password_recovery.php` and `app/Http/Middleware/EnforcePasswordRecoveryMode.php`.
- Added `app/Http/Requests/Settings/AdministrativePasswordResetRequest.php`, `app/Services/AdministrativePasswordResetService.php`, and `app/Http/Responses/GenericPasswordResetLinkRequestResponse.php`.
- Updated `config/fortify.php`, `app/Providers/FortifyServiceProvider.php`, `app/Policies/UserPolicy.php`, `app/Http/Controllers/UserManagementController.php`, `app/Services/AuditLogService.php`, `app/Http/Controllers/AuditLogController.php`, and `routes/web.php`.
- Updated `resources/js/pages/auth/forgot-password.tsx`, `resources/js/pages/settings/users/index.tsx`, and `resources/js/layouts/auth-layout.tsx`.
- Updated `resources/js/components/employee-form.tsx` with the optional per-user reset capability field used by the User Management page type.
- Added `tests/Feature/Auth/PasswordRecoveryModeTest.php` and `tests/Feature/Users/AdministrativePasswordResetTest.php`.
- Updated `.env.example` and `phpunit.pgsql.xml`. Local ignored `.env` and `.env.local` are not tracked.

## Verification results

- Focused password recovery and administrative-reset regression (final assertions): **9/9 passed, 139 assertions**.
- Broader focused regression (Authentication, User Management, RBAC, initial-password change, audit, purchasing approval, QMS problem-record scope): **216 discovered, 214 passed, 2 skipped, 0 failed; 1,420 assertions**.
- Full PostgreSQL regression: **619 discovered, 617 passed, 2 skipped, 0 failed; 5,946 assertions**. This is +9 discovered/passed tests over baseline 610/608/2.
- Isolated candidate regression: **618 discovered, 616 passed, 2 skipped, 0 failed; 5,917 assertions**. The snapshot restored only the checkpoint QMS foundation controller/page/route/test that had been locally removed; all other local QMS changes were retained. This is +9 discovered/passed tests over isolated baseline 609/607/2. The initial snapshot run exposed a Pest bootstrap-path issue caused by a symlinked vendor directory; copying vendor into the temporary snapshot resolved it, and the full isolated run passed. The repository itself was never changed for this workaround.
- Pint: **PASS**. PHPStan: **PASS, 0 errors**. TypeScript: **PASS**. `npm run check`: **PASS, 281 files formatted and 208 linted**. Frontend build: **PASS, 2,441 modules transformed**. Migration checksum: **65/65 PASS**. `git diff --check`: **PASS**. Provisioner credential-isolation self-test: **PASS**, mock values only, no external DB connection. High-confidence secret-pattern scan: **142 changed text files scanned, 0 hits**; ignored environment files were excluded.
- No browser automation/session was available, so visual behavior was not claimed. HTTP/Inertia and frontend gates passed. Manual checklist for Phase 7D.6E: login “Lupa Password?” link; assisted information page and return button; authorized Super Admin opens the key dialog; all fields/toggles/errors; successful reset; temporary login; required password change; 2FA challenge for protected users.

## Phase 7D.6E readiness

**READY for Phase 7D.6E.** The manual visual walkthrough is still outstanding. During this session, an ignored local `VERCEL_OIDC_TOKEN` value appeared in tool output after an environment-file inspection command. Its value was not written to repository files or this report; the user was advised to revoke/rotate it if it remains active. Review that credential exposure as an operational follow-up. No checkpoint commit was created or authorized.
