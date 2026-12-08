# Phase 7B.4 — Purchase Request and Payment Request References

## Scope and design

This phase adds optional administrative traceability between Accounting Purchase Requests and Payment Requests. The relationship uses the `payment_request_purchase_request` pivot and is many-to-many: one Payment Request may reference zero or multiple Purchase Requests, and one Purchase Request may be referenced by multiple Payment Requests. This is the current technical implementation, not a final client business rule.

The additive migration adds timestamps, a unique `(payment_request_id, purchase_request_id)` pair, a reverse lookup index, and restrictive foreign keys to both existing document tables. Rollback refuses to drop a populated pivot so recorded references cannot disappear silently. No historical migration is changed and no reference is backfilled.

## Workflow and authorization

Payment Request creation continues to require `payment_requests.create` and an active department. The optional selector exposes only draft Purchase Requests in the existing `PurchaseRequestAuthorization::visibleQuery` scope, which currently requires `purchase_requests.view` and limits records to their requester. The store service rechecks that scope inside the creation transaction, locks the selected rows, and rejects the whole request if any reference is absent, non-draft, or out of scope. Existing Vendor Invoice authorization and reference validation remain in place.

Payment Request detail exposes only linked Purchase Requests the current actor can independently view. Purchase Request detail exposes only linked Payment Requests in the current actor's existing Payment Request scope. Links are rendered from those authorized results. No permission is added, and references do not expand document visibility.

## Data and financial integrity

Purchase Requests and Payment Requests remain drafts. Existing values, currency, statuses, items, snapshots, and invoice references are not recalculated or changed. The PR estimate and Vendor Invoice amount are never added to or copied into the Payment Request amount. The authenticated actor, Payment Request ID, and linked PR IDs are recorded in the existing audit log; actor identity is never accepted from request input.

The pivot does not implement PR approval, payment approval, amount allocation, settlement, disbursement, or actual payment. A Purchase Request can have multiple Payment Request references; this is not evidence that repeated payment is permitted and does not prevent duplicate or excessive payments. No PR-to-Vendor-PO relationship is introduced.

## Frontend and tests

The existing Payment Request create page retains its Vendor Invoice selector and adds a removable multi-select checkbox list for authorized draft Purchase Requests. Both detail pages show only independently authorized reverse references. The existing global Inertia layout is retained.

Feature coverage includes optional and multiple references, one PR referenced by multiple Payment Requests, combined PR and Vendor Invoice references, duplicate and inaccessible IDs, atomic failure, audit actor/data, authorized detail visibility, restrictive FK and unique pair behavior, plus the Trading workflow regression. Full PostgreSQL regression and quality checks are recorded with the implementation handoff.

## Verification

PostgreSQL test connection was verified read-only as `trustindo_ai_test` / `trustindo_app` through `/var/run/postgresql`, with `DB_URL` empty and `phpunit.pgsql.xml`. Discovery is 567 tests; the full suite passed 565, skipped 2, failed 0 (5,245 assertions). The two skips are the registration screen and registration submission tests because Fortify registration is disabled in this application. Focused Accounting, Purchasing, Trading workflow, module-access, and deployment-guard tests passed 115/115; the final Payment Request/Trading/deployment subset passed 19/19.

Pint, PHPStan, TypeScript, `npm run check`, frontend build, `git diff --check`, the full migration checksum manifest, and the Neon provisioner credential-isolation self-test passed. Under the separately authorized Phase 7B.4A local database synchronization, the pivot migration was applied to the development database; no migration was run for this Phase 7B.7B checkpoint review. Phase 7B.4B then exercised the PR and Payment Request flow through local HTTP/Inertia: two owned draft PRs, a draft Payment Request linked to both, reverse references, and a linkless draft Payment Request were verified. This was not a visual browser test. No Invoice Vendor was available for the local-account reference scenario; that integration remains covered only by the automated tests noted above.

## Business limitations

The optional many-to-many cardinality is a technical decision for current traceability, not a confirmed final client rule. There is no amount allocation between a Purchase Request and Payment Request, and the system does not prevent repeated payment or establish approval/payment evidence through these references.
