# Phase 7C — Trucking End-to-End Validation

## Scope and method

The client workflow is the process reference for this phase:

1. Sales calculates a Trucking price, releases a Quotation TAM, records the Customer PO, and prints a Customer Invoice.
2. Operational records a Schedule / Job List, records the Customer Delivery Note, and prints the Operational Reconciliation.
3. The process links Quotation to Schedule, Schedule to Delivery Note, Delivery Note to Reconciliation, and Reconciliation to Invoice. The diagram does not itself make every link mandatory or trigger automatic creation or status changes.

This validation reuses the Phase 3 and Phase 4 implementation. Automated checks use PostgreSQL fixtures and separate Sales and Operational actors. Source review and HTTP/Inertia feature tests were performed; no browser visual session was run in this phase.

## Existing implementation inventory

| Activity                                                   | Implementation                                                                                                    | Existing evidence                                                                               |
| ---------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------- |
| Trucking price calculation                                 | `TruckingCalculation`, `TruckingCalculationController`, `TruckingCalculationService`                              | `tests/Feature/Trucking/TruckingCalculationTest.php`                                            |
| Quotation from Trucking calculation and TAM release        | `Quotation`, `QuotationService`, `QuotationReleaseService`, Sales quotation routes                                | `tests/Feature/Quotations/QuotationTest.php`                                                    |
| Customer PO                                                | `CustomerPurchaseOrder`, Sales Customer PO routes and service                                                     | `tests/Feature/SalesWorkflowTest.php`; `tests/Feature/Workflows/Phase4TruckingWorkflowTest.php` |
| Schedule / Job List                                        | `OperationalSchedule`, `OperationalScheduleService`, Operational schedule routes                                  | `tests/Feature/Operational/OperationalScheduleTest.php`                                         |
| Operational Customer Delivery Note                         | Shared `delivery_notes` table with `operational_schedule_id`; `DeliveryNoteService::createForOperationalSchedule` | `tests/Feature/DeliveryNotes/DeliveryNoteTest.php`                                              |
| Operational Reconciliation                                 | `OperationalReconciliation` and delivery-note pivot; distinct from Accounting bank reconciliation                 | `tests/Feature/Operational/OperationalReconciliationTest.php`                                   |
| Customer Invoice and Operational Reconciliation references | `CustomerInvoice`, `customer_invoice_operational_reconciliation` pivot, `CustomerInvoiceService`                  | `tests/Feature/CustomerInvoices/CustomerInvoiceTest.php`                                        |
| Trucking document preview                                  | Shared Phase 4A document rendering layout and dedicated document pages                                            | `tests/Feature/DocumentPrinting/TruckingDocumentPrintTest.php`                                  |
| Combined Trucking path                                     | One sales actor and one operational actor, with manual document links                                             | `tests/Feature/Workflows/Phase4TruckingWorkflowTest.php`                                        |

No duplicate Trucking, Delivery Note, Customer Invoice, or reconciliation domain was introduced for this validation.

## Workflow traceability

| Client step / relation                                | Current behavior and route                                                                                            | Permission / scope                                                                                                                           | Automated evidence                                                             | Result and limitation                                                                                                                                                  |
| ----------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Calculate Trucking price                              | `POST sales/trucking`; stores calculation snapshot                                                                    | `trucking_calculations.create`, Sales scope                                                                                                  | `TruckingCalculationTest`; combined workflow test                              | Implemented and technically verified; no browser visual run in Phase 7C.                                                                                               |
| Create Quotation from calculation                     | `POST sales/quotations`; source is classified as Trucking by its calculation FK                                       | `quotations.create` plus source visibility                                                                                                   | `QuotationTest`; combined workflow test                                        | Implemented; snapshot is preserved rather than recalculated.                                                                                                           |
| Release Quotation TAM                                 | `POST sales/quotations/{quotation}/release`                                                                           | `quotations.release`, Sales ownership/scope; explicit grant also required for Super Admin                                                    | `QuotationTest` covers actor, timestamp, audit, idempotency and denied release | Implemented; release does not create PO or Schedule.                                                                                                                   |
| Record Customer PO                                    | `POST sales/customer-pos`; Quotation relation is recorded manually                                                    | `customer_pos.create`, permitted Sales access, consistent Customer/type                                                                      | `SalesWorkflowTest`; combined workflow test                                    | Implemented; PO creation is independent and is not automatic on release.                                                                                               |
| Create Schedule from released Trucking Quotation      | `POST operational/schedules`; optional `quotation_id`                                                                 | `operational_schedules.create`; `operational_schedules.quotation_reference` to select a reference; active Operational scope and fleet access | `OperationalScheduleTest`; combined workflow test                              | Implemented. The combined test creates Schedule before Customer PO and asserts no PO FK column on Schedule. Customer PO is not a prerequisite.                         |
| Create Schedule without PO                            | Same route, `quotation_id` remains optional under existing contract                                                   | Schedule create scope; Quotation reference permission only applies when using the reference                                                  | `OperationalScheduleTest` and combined workflow test                           | Implemented and technically verified. No Customer PO FK or required PO assertion is introduced.                                                                        |
| Record Customer Delivery Note from Schedule           | `POST operational/delivery-notes`; shared `delivery_notes` source discriminator/constraint is retained                | `operational_delivery_notes.create` and accessible Schedule; server checks Customer match                                                    | `DeliveryNoteTest`; combined workflow test                                     | Implemented. Operational records remain separate from Sales-origin Delivery Notes.                                                                                     |
| Create Operational Reconciliation                     | `POST operational/reconciliations`; one or more eligible Operational Delivery Notes through pivot                     | `operational_reconciliations.create`; Customer and Operational source consistency                                                            | `OperationalReconciliationTest`; combined workflow test                        | Implemented as a traceability record; it is not Accounting bank reconciliation and does not create an Invoice.                                                         |
| Print Operational Reconciliation                      | `GET operational/reconciliations/{id}/print-preview`                                                                  | Reconciliation view permission and consistent Operational source scope                                                                       | Trucking document print tests and combined workflow test                       | Endpoint, authorization, private no-store cache headers, actual trip data and no mutation tested. Browser print rendering itself was not visually checked in Phase 7C. |
| Create Customer Invoice with Reconciliation reference | `POST sales/customer-invoices`; Customer PO remains the stored amount source and Reconciliation reference is optional | Invoice create plus explicit `customer_invoices.operational_reconciliation_reference`; Customer and source are validated                     | `CustomerInvoiceTest`; combined workflow test                                  | Implemented as a draft. Amount/currency are taken from stored PO values; Reconciliation does not copy or allocate amounts.                                             |
| Print Trucking Customer Invoice                       | `GET sales/customer-invoices/{id}/trucking-print-preview`                                                             | Invoice access and conservative Trading/Trucking eligibility; valid same-Customer source references                                          | `TruckingDocumentPrintTest`; combined workflow test                            | Implemented as a preview using stored Invoice snapshot/amount; it does not issue, send, or pay an Invoice. Browser visual check was not run.                           |

## Combined integration test

`tests/Feature/Workflows/Phase4TruckingWorkflowTest.php` exercises the complete manual path with distinct active Sales and Operational department users. The test now asserts:

- Trucking calculation → Quotation creation → authorized release with actor, timestamp, and audit record.
- Release does not automatically create a Customer PO.
- Schedule can reference the released Trucking Quotation before any Customer PO exists; Schedule remains draft and its audit records the reference.
- Customer PO is recorded later through Sales and references the same Quotation.
- Operational Delivery Note references the Schedule and matching Customer, with the Operational audit actor.
- Reconciliation references that Delivery Note, records its actor/audit, and does not create an Invoice automatically.
- Reconciliation and Trucking Invoice print-preview routes return authorized responses; Reconciliation preview uses private no-store cache headers.
- Customer Invoice remains draft, retains the PO amount/currency, links the Reconciliation, and records the Sales actor/audit.

Supporting focused tests cover denied access, cross-department and ownership scope, invalid Trading/draft/mismatched Customer Quotation references, unauthorized Schedule references, mixed-customer Reconciliation, invoice-reference mismatch, print eligibility, document non-mutation, and legacy/mixed invoice classification.

## Authorization and security review

- HTTP routes are behind `auth` and `verified`; write endpoints are throttled.
- Controllers call policies/Gates and use authorization services for scoped collections and reference selectors. A hidden UI control is not the security boundary.
- Quotation release requires its explicit permission and existing Sales visibility; Super Admin receives no name-based bypass.
- Operational Schedule and Delivery Note actions require explicit permissions and Operational department scope. Schedule reference selectors expose only eligible released Trucking Quotations and minimum Customer information.
- Delivery Note creation checks Schedule accessibility and Customer consistency; the shared table continues to enforce source separation.
- Reconciliation accepts only accessible Operational Delivery Notes and rejects mixed Customer/source sets. Accounting bank reconciliation uses a separate domain and route namespace.
- Invoice creation checks Customer PO visibility, matching Customer/currency, explicit permission for reconciliation references, and same-Customer authorized Operational Reconciliation IDs.
- Print tests exercise direct HTTP access, not just UI visibility. The document response uses private no-store cache controls and does not mutate source records.
- No runtime configuration or authorization policy was changed in this phase.

## Document traceability and rendering

The Operational print data resolver follows `delivery_notes.operational_schedule_id` to Schedule and its Quotation, and checks the Trucking source path. It uses actual Delivery Note trip fields rather than replacing them with planned Schedule values. The Customer Invoice preview uses the stored Invoice values and validated document relationships; it does not calculate freight charges, taxes, or invoice line totals.

Automated HTTP/Inertia tests verify both print endpoints, their authorization and eligibility, data scope, escaping, non-mutation, and cache behavior. They do not establish actual browser page-break fidelity, paper output, or Save-as-PDF behavior. No PDF binary, headless browser runtime, or alternate PDF generator was added.

## Gaps and Business UAT

1. **Potential double billing:** current references do not allocate a Reconciliation's trips/value across Invoices or prevent the same Reconciliation from being referenced by multiple Invoice drafts. Existing tests intentionally preserve repeat draft behavior. Client must confirm the intended billing cardinality and duplicate-billing control before enforcing a unique constraint or amount rule.
2. **No financial allocation:** Reconciliation has no authoritative billable amount in this flow; Invoice draft amount remains derived from the Customer PO. No trip tariff, subtotal, tax, or allocation is inferred.
3. **Manual linking:** Quotation, Customer PO, Schedule, Delivery Note, Reconciliation, and Invoice are not auto-created by adjacent steps. Optional references remain optional where the current contract allows.
4. **Classification:** Trading/Trucking eligibility relies on linked source records and is intentionally conservative for mixed, contradictory, and unclassified legacy records. Business UAT should validate treatment of old and mixed documents.
5. **Document templates:** official client-approved layouts and invoice line/tax requirements were not available to this validation. Current print pages are previews, not official issuance.
6. **Visual proof:** Phase 7C used automated feature tests and source review; a browser visual regression session was not run.

### Outstanding Business UAT

Confirm schedule reference optionality (the existing implementation and diagram support it), acceptable Quotation-to-Schedule cardinality, Reconciliation-to-Invoice reuse, duplicate billing controls, treatment of legacy/mixed records, official document content and approval/issuance semantics. This report does not represent client approval or production readiness.

Business UAT has not been performed, and deployment readiness remains **NOT READY**; this checkpoint records technical validation only.

## Verification record

PostgreSQL writes were run only after a read-only identity check returned `trustindo_ai_test`, `trustindo_app`, Unix socket `/var/run/postgresql`, and empty `DB_URL`, using `phpunit.pgsql.xml`.

- Discovery: 567 tests.
- Trucking/Sales/Operational/printing focused regression: 92 passed, 1,274 assertions.
- Combined Trucking workflow test after audit assertions: 1 passed, 56 assertions.
- Full PostgreSQL regression: 565 passed, 2 skipped, 0 failed; 5,264 assertions.
- The two skipped tests are the public registration screen and user-registration tests in `tests/Feature/Auth/RegistrationTest.php`; both are skipped because Fortify public registration is disabled in `config/fortify.php`.
- Pint, PHPStan (0 errors), TypeScript, `npm run check`, frontend build, and `git diff --check`: passed.
- Migration checksum verification: 62/62 entries passed. Provisioner credential-isolation self-test: passed without a database/Neon connection.

No migration, non-test seeder, database provisioning, or deployment was performed. Automated HTTP/Inertia validation is not a substitute for visual browser testing or Business UAT.
