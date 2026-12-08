# Phase 7B.3 — Trading Database Synchronization & Integration Validation

## Scope and source workflow

This review follows the client workflow stated in the Phase 7B.3 request: Sales calculation → released TAM Quotation → Customer PO → delivery note and customer invoice; Purchasing Vendor Quotation → released Vendor PO → Goods Receipt → Vendor Invoice; Accounting Purchase Request and Payment Request. Cross-department references are documentary links. The arrows do not imply automatic document creation, mandatory references, approval, or payment. The supplied workflow text was used as the available source; no separate diagram file was present in this task attachment.

No source code, historical migration, seeder, grant, route, or existing QMS/Phase 7B.2 changes were modified for this phase. No approval workflow, Goods Receipt verification, stock update, or PR-to-PO/Payment Request relation was added.

## Repository and database state

- Branch `raska`, HEAD `2a1f68d148a9759619ca746436cbc5cd6edd93ce`, tracking `origin/raska`, ahead by one commit at inspection. Existing local Phase 7B.2 and QMS changes and the three untracked ERD/PRD documents remain present.
- Development connection was verified read-only as `trustindo_ai`, role `trustindo_app`, PostgreSQL over `/var/run/postgresql`; `DB_URL` was empty. This is not the test database.
- Before migration, all four approved migrations were Pending. Their target columns/tables were absent, and existing quotation, Customer PO, PR, Vendor PO, Vendor Invoice, Goods Receipt, and Payment Request row counts were each zero. No schema drift or data requiring backfill was found.
- A custom-format backup was kept outside the repository with mode `0600`; `pg_restore --list` succeeded. The machine-local path and backup fingerprint are intentionally not part of the repository checkpoint.

## Migration review and result

All four migration file hashes matched `scripts/neon-demo-migrations.sha256`. They were applied individually, in dependency order, using explicit `--path` arguments; no other pending migration was run.

| Migration                                                           | Change and integrity                                                                                                               | Rollback consideration                                                                               | Result         |
| ------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------- | -------------- |
| `2026_11_23_000001_add_release_metadata_to_quotations_table`        | Adds nullable `released_at` and nullable `released_by` FK to `users`, `ON DELETE SET NULL`; no existing rows needed backfill.      | Drops FK and the two new columns.                                                                    | Ran, batch 31. |
| `2026_11_23_120000_create_customer_po_document_reference_tables`    | Adds separate Customer PO↔PR and Customer PO↔Vendor PO pivots; pair uniqueness, endpoint FKs `RESTRICT`, reverse lookup indexes.   | Drops both new pivots.                                                                               | Ran, batch 32. |
| `2026_11_24_100000_create_vendor_invoice_document_reference_pivots` | Adds Invoice↔Vendor PO, Invoice↔Goods Receipt, and Payment Request↔Invoice pivots; unique endpoint pairs, endpoint FKs `RESTRICT`. | Drops the new pivots in reverse dependency order.                                                    | Ran, batch 33. |
| `2026_11_24_110000_add_supplier_identity_to_vendor_invoices`        | Adds nullable `supplier_id` FK to `suppliers`, `RESTRICT`; legacy invoice rows remain valid and are not auto-matched by name.      | Refuses rollback if any invoice has a non-null supplier identity; otherwise drops the FK and column. | Ran, batch 34. |

Post-migration checks confirmed all four entries are Ran, all two Customer PO pivots and three invoice/payment pivots exist with two FKs and one unique pair constraint each, quotation release columns and nullable Vendor Invoice `supplier_id` exist, and document row counts remain unchanged at zero. No document was created, released, approved, or otherwise transitioned by these migrations. No migration checksum manifest changes were needed.

The `supplier_id` FK column has no dedicated lookup index in this migration. This is not a referential-integrity defect; review query volume and add a separately reviewed additive index migration only if measured workload warrants it.

## Document integration inventory

### Sales and Customer PO

- Quotation release metadata is stored on `quotations`; the existing source XOR constraint continues to distinguish Trading calculation from Trucking calculation.
- Customer PO↔Quotation is the existing relation. `CustomerPurchaseOrderReferenceAuthorization::eligibleQuery()` permits reference only when a linked quotation is Trading and none is Trucking; mixed, unclassified, or Trucking-only PO records are excluded.
- Customer PO↔Purchase Request and Customer PO↔Vendor PO are separate optional many-to-many references. Each pair is unique and deletion is restricted. Services validate eligibility and authorization server-side before linking.
- Customer invoices retain their existing Customer PO linkage. No quotation/PO release behavior or financial snapshot is recalculated by this synchronization.

### Purchasing and Accounting

- Vendor PO keeps Supplier and optional Vendor Quotation references, optional Customer PO references, draft/released lifecycle, release metadata, row locking, and audit trail. Approved PR is not required to create a Vendor PO.
- A Goods Receipt can be drafted against a released Vendor PO; existing item identity, partial/cumulative quantity checks, locking and audit remain. Goods Receipt remains an unverified draft; no stock or PO state changes occur.
- The same `vendor_invoices` table is used by Purchasing and Accounting. Optional invoice↔Vendor PO and invoice↔Goods Receipt references are separate pivots. `supplier_id` is nullable for legacy compatibility; current source validates the chosen PO/receipt supplier identity and does not infer identity from a matching name.
- Payment Request has an optional many-to-many reference to Vendor Invoice. It remains a draft reference; this does not evidence approval, settlement, or payment and does not allocate invoice amounts.

### Purchase Request ↔ Payment Request

There is no direct FK or pivot between `purchase_requests` and `payment_requests`. PR can optionally reference Customer PO; Payment Request can optionally reference Vendor Invoice. A trace may therefore exist indirectly through a common Customer PO/Vendor PO/Invoice only when all those optional links are recorded; it is not a direct or required relationship.

Possible future designs, requiring business confirmation:

1. Nullable `payment_requests.purchase_request_id`: one PR may be referenced by multiple payment requests, each payment request points to at most one PR. This is simpler but does not express multiple PRs funding one payment request.
2. `purchase_request_payment_request` pivot: many-to-many and unique pair. This is flexible but permits repeated/overlapping requests unless a separate allocation model and rules exist.

Neither option currently allocates requested amounts, prevents duplicate payment requests against one PR, or establishes approval. Do not select a design until cardinality and amount-allocation rules are confirmed.

## Phase 7B.2 permission activation

`config/module_access.php` maps both `vendor_purchase_orders.assign_department` and `goods_receipts.assign_department` to Purchasing. The current development database does not yet contain either permission row. Existing Super Admin grants for the ordinary view/create/release permissions are present. The only `super_admin` account observed is user ID 1, Rifky Yogaswara; its Department is unset and its module allowlist is unrestricted.

The Phase 7B.2 source `RbacSeeder` catalogues both assignment permissions but does not include them in automatic grants. The seeder was not run here, and no grant was issued. Local use by this unassigned account requires the two permission definitions to be synchronized and explicit grants of the applicable create + assign permissions through the established RBAC mechanism. Do not change the account Department or grant Medical access.

## Client workflow compatibility and open decisions

- **Trading:** the reviewed references support the stated Customer PO connections to Vendor PO and PR and invoice/payment references, while keeping documents manually created and references optional. No direct data relationship is inferred solely from the diagram arrows.
- **Trucking:** Schedule remains based on released Trucking Quotation and does not require Customer PO. Operational Delivery Note, Reconciliation, and Customer Invoice links are unchanged. Trading eligibility excludes Trucking and mixed Customer POs from Purchasing/Accounting Customer PO reference selectors.
- **Business confirmation/UAT:** PR↔Payment Request cardinality and duplicate-payment prevention; whether any references are mandatory; whether partial amount allocation is required; who may grant the new unassigned-account Purchasing permissions; supplier identity handling for legacy invoices; and whether Goods Receipt drafts later need a separately specified verification step.
- No PR submit/approve/reject workflow is defined by the supplied workflow. The existing “Purchase Request Disetujui” screen must not present draft PRs as approved. Approved PR must not become a Vendor PO prerequisite without explicit business requirements.

## Verification

- Test database identity before writing tests: `trustindo_ai_test`, user `trustindo_app`, Unix socket (`inet_server_addr` null), with `DB_URL` empty and `phpunit.pgsql.xml`.
- Discovery: 560 tests.
- Focused Trading, Purchasing, Accounting, Operational, Workflow, and deployment guard tests: 130 passed, 0 failed.
- Full PostgreSQL suite: 560 tests discovered, 558 passed, 2 skipped, 0 failed (5,049 assertions).
- Migration checksum manifest: all entries verified with `sha256sum -c`.
- Deployment provisioner self-test: included in the focused unit suite; passed without Neon access or provisioning.
- Pint: PASS; PHPStan: PASS; TypeScript: PASS; `npm run check`: PASS; frontend build: PASS; `git diff --check`: PASS.

## Phase 7B.4 recommendation

Review this report with the business owner and decide PR↔Payment Request cardinality, optionality, duplicate/amount-allocation controls, and who may explicitly receive Purchasing create-assignment permissions. Then perform local UI smoke checks with a deliberately granted test actor. Keep PR approval and Goods Receipt verification out of scope unless the client supplies those workflows. Do not perform another phase or create a new relation until these decisions are recorded.
