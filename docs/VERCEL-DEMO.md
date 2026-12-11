# TRUSTINDO AI Vercel demo

This deployment targets a dedicated, empty PostgreSQL database for synthetic demo data. Never point it at development, test, UAT, or company data. `DatabaseSeeder` creates no accounts or fixtures; use only the explicitly documented provisioning steps below.

## Runtime and limits

Build with `Dockerfile.vercel`. FrankenPHP/Octane listens on Vercel's `PORT`. Laravel sessions and cache use PostgreSQL, queue dispatch is synchronous, and uploaded files use ephemeral local storage. Do not enable document uploads, queued work, or AI integrations until durable object storage, a worker, and explicitly approved demo credentials/endpoints are available. `APP_DEBUG` must stay `false`; TLS terminates at Vercel and secure cookies are enabled.

## Environment

Copy the keys from `.env.vercel.example` into Vercel project settings. Generate `APP_KEY` locally with `php artisan key:generate --show`; set the generated value directly as a secret environment variable. Use a new managed PostgreSQL 18 database dedicated to the demo, with TLS required and a least-privilege application account. The host/database/user/password values must come from that provider; this repository intentionally has no database credentials.

## First deployment database bootstrap

1. Create a new, empty PostgreSQL 18 database and verify its name/project is explicitly demo-only.
2. Set all Vercel environment variables for Preview and Production, including the PostgreSQL URL/fields, generated `APP_KEY`, canonical `APP_URL`, `APP_DEBUG=false`, `DB_SSLMODE=require`, and the session/cache/queue settings above.
3. Before promoting traffic, run migrations exactly once from a trusted local terminal against that new database: `APP_ENV=production php artisan migrate --force` with the same demo-only environment loaded. Review pending migrations first. Do not use `migrate:fresh`, `DatabaseSeeder`, or `--seed`.
4. Provision RBAC metadata with `php artisan db:seed --class=RbacSeeder --force`, then interactively create the initial account using `php artisan trustindo:bootstrap-superadmin`. The command prompts for credentials without echoing the password and refuses to run if any account exists. Do not place credentials in shell arguments or CI logs.
5. Assign only the permissions needed for a demonstration. Turn on Fortify 2FA for the synthetic account after login; keep its recovery codes private. Login/logout, RBAC, and Fortify routes remain application-managed.

Vercel does not provide a persistent queue worker or filesystem in this setup. Keep `QUEUE_CONNECTION=sync` and `FILESYSTEM_DISK=local`; do not upload real or sensitive documents. Database-backed sessions, cache, rate limiting, and auth state are persistent across instances.

## Deployment commands

Install the Vercel CLI (`npm i -g vercel`) and authenticate (`vercel login`). From the project root, run `vercel link`, add the environment variables with `vercel env add NAME preview` and `vercel env add NAME production` (enter secrets only at the prompt), deploy preview with `vercel`, inspect its URL, then publish using `vercel --prod`. Verify `/up`, login, logout, a denied RBAC path, and Fortify's 2FA challenge in the browser. Do not promote until the demo database bootstrap is complete.
