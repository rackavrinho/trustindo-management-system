# TRUSTINDO AI — Phase 7D.6C.1 Temporary Email Verification Disablement

> **Current configuration note:** The verification flag now defaults to `false` in both source configuration and `.env.example`. Set `EMAIL_VERIFICATION_ENABLED=true` explicitly to opt in. Statements below that describe a `true` default or `.env.example` value record the configuration at the time of this phase.

## Status

Temporary email verification is disabled in the local development environment only. EMAIL_VERIFICATION_ENABLED=false is set in the ignored local .env; APP_ENV=local. Configuration cache was cleared and Laravel runtime confirms the flag is false. Production/default configuration remains enabled: the config defaults to true, and .env.example explicitly uses EMAIL_VERIFICATION_ENABLED=true.

No account, password, email verification status, role assignment, permission grant, Department, module allowlist, or Department scope was changed. No migration, seeder, or business data write was run. The database column and Fortify verification mechanism remain available for later reactivation.

## Authentication flow

### Before

- Fortify email verification was enabled and the verified middleware gated the authenticated business and settings routes.
- User Management left new accounts unverified, sent a verification notification, and required verification before login could reach the initial password screen.
- Editing an email cleared email_verified_at and sent another verification notification.
- Profile Settings displayed verification guidance for users implementing MustVerifyEmail.

### With the local flag disabled

- Fortify continues to implement the verification feature and routes, but RequireEmailVerificationIfEnabled skips the verified-email gate when fortify.email_verification_enabled is false.
- New accounts keep email_verified_at = null; the app does not mark an unverified address as verified. User Management does not send a verification notification.
- Changing an email still clears email_verified_at, because the new address has not been verified, but sends no verification notification while disabled. Users are not locked out because the route gate is disabled.
- The user can log in with the initial password, is redirected to the initial password page, and must complete that change before business pages become accessible. Module allowlists and all record policies continue to apply.
- Profile Settings reports mustVerifyEmail=false, and the user creation form hides verification instructions and displays: “Akun dapat digunakan setelah dibuat. Password awal tidak dikirim melalui email dan wajib diganti pada login pertama.”
- Public registration remains disabled. Password hashing, confirmation and policy, active-account validation, rate limiting, 2FA, password reset, session invalidation, last-Super-Admin protection, audit trail, role/module/Department authorization, ownership, Medical protection, and approval controls remain in place.

MustVerifyEmail, email_verified_at, Fortify verification routes, and signed-link flow are retained. Set EMAIL_VERIFICATION_ENABLED=true (or remove the variable, whose default is true) to reactivate the normal gate and automatic notifications for new accounts/email changes. Accounts created while disabled remain unverified and will be prompted to verify when the flag is turned back on; they can request a signed link through the existing flow. No status is falsified during either mode.

## Implementation

- Added centralized fortify.email_verification_enabled, sourced from EMAIL_VERIFICATION_ENABLED, with a secure default of true.
- Added RequireEmailVerificationIfEnabled to business and protected Settings routes. It delegates to Laravel’s existing verified middleware when enabled and bypasses only that check when disabled.
- Kept Fortify’s verification feature/routes registered for reactivation. The feature toggle does not disable 2FA or password reset and does not enable registration.
- Conditioned account creation/email-change notifications and profile verification guidance on the setting. Shared Inertia props expose the current setting to authenticated UI.
- Added the flag to .env.example as true; applied false only to local .env.
- Cleared Laravel’s config cache and read back APP_ENV=local, verification disabled, Fortify verification feature retained, and registration feature disabled.

## Runtime compatibility

Read-only check after activation confirmed database trustindo_ai, user trustindo_app; 9 users, 9 role assignments, 10 module allowlist rows, and 0 Department-scope rows remained. email_verified_at remains present. Runtime role grants remain Super Admin 102, Admin 69, User 58. No development account session, status, or credential was changed by this phase.

The prior Phase 7D.6C migration remains applied. This phase required no schema change.

## Regression and quality gates

Test connection was verified before tests using phpunit.pgsql.xml and explicit environment: trustindo_ai_test, trustindo_app, /var/run/postgresql, empty DB_URL, and a synthetic testing-only APP_KEY. The PHPUnit test environment pins verification enabled by default so the reactivation path is exercised; focused cases explicitly turn it off.

- Focused authentication/User Management regression: 82/82 passed, 490 assertions.
- Full PostgreSQL regression: 601 discovered, 599 passed, 2 skipped, 0 failed, 5,726 assertions. This is +3 tests over the Phase 7D.6C baseline of 598.
- Verified disabled-mode account creation, login without verification, email change without notification/lockout, profile guidance, initial-password change, and no redirect loop.
- Existing enabled-mode verification, signed links, notification, login behavior, 2FA, reset-password, inactive-account, public-registration, module-scope, and direct authorization tests passed.
- Pint: PASS.
- PHPStan: PASS, 0 errors.
- TypeScript: PASS.
- npm run check: PASS, 277 formatted files and 208 linted files.
- Frontend build: PASS.
- Migration checksum: PASS, 65/65.
- git diff --check: PASS.
- Provisioner credential-isolation self-test: PASS (mock values only; no Neon connection).

No browser automation was available. Authentication and UI conditions were verified through Laravel feature/HTTP and Inertia tests; visual browser verification remains for Phase 7D.6D.

## Phase 7D.6D readiness

READY for Phase 7D.6D. Local login no longer requires email verification, while an account still must change its initial password and complete 2FA when configured. Verification can be restored by setting the environment flag to true; production remains enabled by default. Working-tree changes remain unstaged and uncommitted; no push or deployment occurred.
