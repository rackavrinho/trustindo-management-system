# Phase 7B.6 — Trading End-to-End Validation

This document records the Phase 7B.6 implementation snapshot. At that point, a direct Purchase Request ↔ Payment Request relationship had not yet been added. The relationship was introduced in Phase 7B.4; see `phase-7b4-purchase-payment-request-integration.md` for the current contract and verification.

## Scope and repository state

This validation follows the supplied Trading workflow. It preserves the existing local Phase 7B.2 Purchasing authorization changes, Phase 7B.3 documentation, and QMS changes. No business logic, migration, permission grant, development database, or deployment configuration was changed. The test-only changes in this phase extend the existing Trading workflow test and add a Vendor Quotation authorization regression case.

At review, branch `raska` was at `2a1f68d148a9759619ca746436cbc5cd6edd93ce`, tracking `origin/raska` and one commit ahead. The existing worktree contained unrelated-to-this-phase local Purchasing and QMS changes and the three intentionally untracked ERD/PRD files. Nothing was staged, committed, pushed, or deployed.

All writing tests were run with `phpunit.pgsql.xml` against the verified PostgreSQL test database `trustindo_ai_test`, role `trustindo_app`, through `/var/run/postgresql`, with `DB_URL` empty. The connection identity was confirmed using read-only `SELECT current_database(), current_user`. No development, UAT, or Neon database was used.

## Trading traceability

| Client workflow step                           | Existing route / implementation                                                                                             | Verification evidence                                                                                                                              | Result and limitation                                                                                                                                                                                                     |
| ---------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Trading calculation                            | `sales.trading.store`, `TradingCalculationController`, `TradingCalculationService`                                          | `tests/Feature/Trading/TradingCalculationTest.php`; `tests/Feature/Workflows/Phase4TradingWorkflowTest.php`                                        | Implemented; calculation is recorded from its stored inputs/snapshots.                                                                                                                                                    |
| Create TAM Quotation and release               | `sales.quotations.store`, `sales.quotations.release`; `QuotationController` and release service                             | `tests/Feature/Quotations/QuotationTest.php`; `Phase4TradingWorkflowTest.php`                                                                      | Implemented; release remains explicit and separate from creation.                                                                                                                                                         |
| Input Customer PO                              | `sales.customer-pos.store`, Customer PO controller/service                                                                  | `Phase4TradingWorkflowTest.php`; `tests/Feature/TradingDocumentReferenceTest.php`                                                                  | Implemented; PO references the released Quotation.                                                                                                                                                                        |
| Print Trading delivery note                    | `sales.delivery-notes.store`, `sales.delivery-notes.print-preview`                                                          | `Phase4TradingWorkflowTest.php`; `tests/Feature/DocumentPrinting/TradingDocumentPrintTest.php`; `tests/Feature/DeliveryNotes/DeliveryNoteTest.php` | Implemented as authorized browser print preview; this does not issue an officially approved document or provide direct PDF download.                                                                                      |
| Print Trading customer invoice                 | `sales.customer-invoices.store`, `sales.customer-invoices.print-preview`                                                    | `Phase4TradingWorkflowTest.php`; `TradingDocumentPrintTest.php`                                                                                    | Implemented from stored invoice/PO snapshots; invoice remains draft and print preview does not issue it.                                                                                                                  |
| Input Vendor Quotation                         | `purchasing.vendor-quotations.store`; `VendorQuotationController`, `VendorQuotationAuthorization`, `VendorQuotationService` | `tests/Feature/Purchasing/VendorQuotationTest.php`; `Phase4TradingWorkflowTest.php`                                                                | Implemented for users with active Purchasing department and explicit permissions. An unassigned Super Admin can see the create form but the service refuses to store because it cannot snapshot an active department.     |
| Create Vendor PO and reference Customer PO     | `purchasing.vendor-purchase-orders.store`; `VendorPurchaseOrderController` and service                                      | `tests/Feature/Purchasing/VendorPurchaseOrderTest.php`; `Phase4TradingWorkflowTest.php`                                                            | Implemented. Supplier is explicit; Vendor Quotation and Customer PO links follow existing validation and are not treated as universally mandatory. Approved Purchase Request is not required.                             |
| Release Vendor PO                              | `purchasing.vendor-purchase-orders.release`                                                                                 | `VendorPurchaseOrderTest.php`; `Phase4TradingWorkflowTest.php`                                                                                     | Implemented as an explicit draft-to-released transition with existing authorization, locking, release metadata, and audit trail.                                                                                          |
| Record Goods Receipt                           | `purchasing.goods-receipts.store`                                                                                           | `tests/Feature/Purchasing/VendorGoodsReceiptTest.php`; `Phase4TradingWorkflowTest.php`                                                             | Implemented as draft quantity records for released PO. The E2E scenario now records two partial receipts and rejects a further 0.001 quantity above the PO amount. No stock update or formal receipt verification occurs. |
| Input Vendor Invoice linked to PO and receipts | `purchasing.vendor-invoices.store`; Purchasing invoice service                                                              | `tests/Feature/Purchasing/PurchasingVendorInvoiceTest.php`; `tests/Feature/Accounting/VendorInvoiceTest.php`; `Phase4TradingWorkflowTest.php`      | Implemented as a draft invoice with explicit PO and Goods Receipt references; supplier and source consistency validations remain in place.                                                                                |
| Input Purchase Request with Customer PO        | `accounting.purchase-requests.store`; `PurchaseRequestController` and service                                               | `tests/Feature/Accounting/PurchaseRequestTest.php`; `Phase4TradingWorkflowTest.php`                                                                | Implemented as draft PR with optional Customer PO reference. The existing schema permits draft only; no submit/approval workflow is asserted.                                                                             |
| Input Payment Request with Vendor Invoice      | `accounting.payment-requests.store`; `PaymentRequestController` and service                                                 | `tests/Feature/Accounting/PaymentRequestTest.php`; `Phase4TradingWorkflowTest.php`                                                                 | Implemented as draft PR request with optional Invoice Vendor reference. This records a reference only; it does not execute payment.                                                                                       |

## Document traceability result

The E2E feature scenario verifies the following persisted links across Sales, Purchasing, and Accounting actors:

- Trading Calculation → released Quotation → Customer PO.
- Customer PO → Trading delivery note, Customer Invoice, Purchase Request, and Vendor PO.
- Vendor Quotation → Vendor PO → two partial Goods Receipts → Vendor Invoice.
- Vendor PO and both Goods Receipts → Vendor Invoice; Vendor Invoice → Payment Request.
- Customer PO, delivery note, and customer invoice print-preview routes are exercised.

The flow does not create records automatically. It does not infer or add a direct Purchase Request → Payment Request link: the current application has no such relation, and its necessity/cardinality remains an open requirement. No monetary amount is allocated from an Invoice Vendor to a Payment Request. Customer Invoice and Payment Request remain drafts; the Goods Receipts remain temporary draft records.

## Vendor Quotation authorization review

`VendorQuotationAuthorization::canCreate()` checks active user status, `vendor_quotations.create`, supplier visibility, and department scope. Its shared `hasAccess()` permits `super_admin` to pass department-code scope when explicit permissions are present. `VendorQuotationController::create()` and `StoreVendorQuotationRequest` use this policy result. `VendorQuotationService::create()` authorizes the supplier, then independently requires `PurchaseRequestAuthorization::activeDepartment()` to populate department ID and immutable department snapshots.

Therefore:

- A Purchasing user with an active Purchasing department and the relevant explicit permissions can open and submit a Vendor Quotation; this is exercised in the E2E test.
- A user missing the necessary permission is denied by the route/Form Request; existing authorization tests cover this.
- A Super Admin with explicit view/create/supplier permissions but no Department can open the create form, while submission returns 403 and writes neither a Quotation nor an audit record. The new regression test reproduces this mismatch.

This is a UI/policy-to-service eligibility inconsistency, not an authorization bypass or data-integrity defect. The service still denies the write. Do not add `assign_department` or change role/department policy without a business decision. A minimal future candidate is to make create eligibility reflect the active-department prerequisite, or to define an explicitly authorized department-assignment contract; the latter requires product/business approval because it changes who can create records and which department snapshot is recorded.

## Purchasing integrity and security

Focused tests continue to cover explicit permissions, active Purchasing scope, supplier consistency, PO release authorization, department assignment permission, released-PO requirement, cumulative quantity checks, row-lock/transaction behavior, audit actor, and rejection of unauthorized or invalid references. The integrated scenario uses separate Sales, Accounting, and Purchasing users with active department positions and scoped permission sets; it does not rely on a single Super Admin actor.

The new Goods Receipt sequence exercises partial receipt followed by the remaining quantity and a rejected overage. Existing focused Goods Receipt and Vendor Invoice tests remain the detailed evidence for mismatch, ownership, validation, and invalid-reference cases; the E2E path complements rather than replaces them.

## Test and quality results

- Test discovery: 561 test cases recognized (baseline 560 plus one new Vendor Quotation regression case).
- Focused combined workflow / Purchasing / Accounting / print tests: 100 passed, 0 failed.
- Trading workflow, calculation, Quotation, delivery-note, and Trading print tests: 41 passed.
- Purchasing tests: 56 passed.
- Accounting tests: 32 passed.
- RBAC/module-access/navigation tests: 26 passed.
- Full PostgreSQL suite: 559 passed, 2 skipped, 0 failed; 5,056 assertions.
- The two skipped cases are the two Registration feature tests: public registration is intentionally disabled in `config/fortify.php` (`Features::registration()` is commented out). They are feature-gated skips, not removed tests.
- Pint (`composer lint:check`): PASS.
- PHPStan (`composer types:check`): PASS, zero errors.
- `npm run check`: PASS (format and lint).
- TypeScript (`npm run types:check`): PASS.
- Frontend production build (`npm run build`): PASS.
- `git diff --check`: PASS after report creation.
- Migration SHA-256 manifest: PASS for all 61 entries when checked from `database/migrations` so manifest-relative filenames resolve correctly. No migration was run.
- Neon provisioner self-test: BLOCKED before the mock isolation self-test branch. The script still asserts exactly 100 permission definitions, but the existing local Phase 7B.2 changes add two Purchasing department-assignment permission definitions to `RbacSeeder`. Its static catalog guard therefore aborts. No Neon connection, provisioning, migration, or database write occurred. The guard must be reconciled with the reviewed permission catalog before the provisioner self-test can pass; this phase did not modify the provisioner.

## Outstanding requirements and decisions

1. Confirm whether Purchase Request needs submit/approve/reject states, who may perform each action, and whether approvals are single or multi-step. Current PR stays draft.
2. Confirm whether a direct Purchase Request ↔ Payment Request reference is required and its cardinality. No such link is implemented.
3. Confirm whether Vendor Quotation creation must be available to authorized Super Admin users without a Department, and how the responsible department should be recorded. Current UI eligibility and service prerequisite differ for this case.
4. Confirm Goods Receipt verification and whether a verified receipt should affect stock. Current records are drafts and do not update stock.
5. Confirm invoice/payment allocation and duplicate billing/payment safeguards. Document references alone do not record settlement or payment.
6. Business UAT remains outstanding; technical tests do not establish client acceptance.

## Phase 7B.7 readiness

The Trading integration scenario and focused authorization behavior are technically verified on the isolated PostgreSQL test database. Trucking validation can proceed as the next separate test phase without changing the open Trading requirements. The Vendor Quotation no-department UX mismatch and stale provisioner catalog-count guard must remain visible as technical follow-ups. This report does not claim full workflow acceptance, deployment readiness, or Business UAT completion.
