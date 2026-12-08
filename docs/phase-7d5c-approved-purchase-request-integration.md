# Phase 7D.5C — Approved Purchase Request Integration

## Existing implementation

Phase 7D.5B keeps Purchase Requests in `purchase_requests` and implements the Accounting draft, submission, review, approval, and rejection workflow. Approval records `submitted_at/by` and `approved_at/by`; database constraints enforce status metadata. `PurchaseRequestAuthorization::approvedVisibleQuery()` and the `purchasing.approved_purchase_requests.view` permission already existed, as did the Purchasing list route, navigation entry, and empty-state page.

## Gap and changes

The original Purchasing query filtered by `status = approved` but did not require complete approval evidence. The page showed no submission/approval dates, search, department filter, or detail link; no Purchasing detail endpoint existed. The empty state could still claim approval was unavailable.

The approved query now additionally requires submission and approval timestamps and actors, and excludes self-approved records. The list uses this same authorized base query for search, department filtering, pagination, and department filter options. The page shows request number, submitted date, department, requester, summary, item count, estimate, approval date, approved status, and a detail link. Estimates are shown without a currency label because the PR schema does not define currency.

A read-only detail endpoint and page use the same authorized approved-record query. Draft, submitted, rejected, incomplete, and out-of-scope requests return not found from the detail query. The detail includes the source request’s item data and approval metadata. Customer PO references are included only when the existing Customer PO reference authorization allows them. Payment Request data and rejection details are not serialized.

## Authorization and traceability

The existing `purchasing.approved_purchase_requests.view` permission and `PurchaseRequestPolicy::viewApprovedAny` remain the access gate. Purchasing module and department rules are unchanged; no new role bypass or automatic grant was added. No approval actions are exposed in Purchasing. The source request is read directly; no duplicate table, PR–Vendor PO relation, Vendor PO, or Payment Request is created. Existing PR–Customer PO and PR–Payment Request relations are unchanged.

## Files changed in Phase 7D.5C

- `app/Services/PurchaseRequestAuthorization.php` — validates approved status evidence in the shared query.
- `app/Http/Controllers/ApprovedPurchaseRequestController.php` — scoped filtering, pagination fields, and authorized read-only detail.
- `routes/web.php` — detail GET route.
- `resources/js/pages/purchasing/approved-purchase-requests/index.tsx` — list, filters, status, and detail navigation.
- `resources/js/pages/purchasing/approved-purchase-requests/show.tsx` — read-only detail.
- `resources/js/lib/page-breadcrumbs.ts` — detail breadcrumb.
- `tests/Feature/Purchasing/ApprovedPurchaseRequestTest.php` — approved-only list/detail, metadata, filter, and unauthorized access coverage.

## Activation and remaining limits

This phase adds no migration and no permission. Development must have the Phase 7D.5B approval migration applied and the existing Purchasing view permission granted through the repository's established RBAC mechanism. No seeder, migration, or permission grant was run as part of this phase. Approved PR remains optional for Vendor PO creation. This feature is a read-only reference; it does not assert approval of a Vendor PO, reserve budget, allocate amounts, create documents, or execute payment.

## Verification

The focused PR/approval/payment regression passed (35 tests); the dedicated approved-PR feature file passed (6 tests). Full PostgreSQL regression discovered and ran 585 tests: 583 passed, 2 skipped, 0 failed (5,595 assertions). Discovery increased by the two new feature tests from the 583-test Phase 7D.5B baseline. The two skips are the registration tests guarded by `skipUnlessFortifyHas(Features::registration())`; public registration is disabled in the repository configuration.

Pint, PHPStan, TypeScript, `npm run check`, frontend build, `git diff --check`, migration checksum verification (63/63), and the provisioner credential-isolation self-test passed. The tests used `phpunit.pgsql.xml` with explicit environment values for `trustindo_ai_test`, `trustindo_app`, `/var/run/postgresql`, and an empty `DB_URL`. No migration, seeder, permission grant, or development database change was performed.
