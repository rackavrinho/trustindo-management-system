# Phase 7B.2 — Purchasing Create Authorization

## Implemented behavior

Vendor Purchase Order and Goods Receipt creation now support an account without an assigned Department only when it has both the applicable create permission and the matching `*.assign_department` permission. This is an explicit technical exception for creating a document in the active master Department whose code is `PURCHASING`; it does not assign a Department to the user. The two assignment permissions are catalogued and mapped to module `purchasing`, but are deliberately absent from automatic role grants. A grant must be made explicitly through the existing RBAC process.

Accounts with an active Purchasing Department continue to use that Department. Client-supplied Department IDs are prohibited for those accounts, and the service resolves the Department from the account. Accounts with an invalid/inactive Position or a non-Purchasing Department cannot use the unassigned-account exception. The Department is revalidated and locked during document creation.

Goods Receipt remains limited to released Vendor POs visible to the actor. The selected Department must equal the Vendor PO Department. Existing item membership, cumulative quantity, partial receipt, concurrency, audit logging, and draft-only behavior remain in place. No stock, PO status, invoice, payment request, or approval workflow is changed.

The create forms show a Department selector only to eligible unassigned accounts. The Goods Receipt form requests available released POs only after a Purchasing Department has been selected. Existing role, module allowlist, permission, and creator-ownership checks continue to apply; no role-name bypass was introduced for this exception.

## Technical scope and limits

- Added permissions: `vendor_purchase_orders.assign_department` and `goods_receipts.assign_department`.
- Both permissions map to module `purchasing`; neither is automatically granted by `RbacSeeder`.
- No route, migration, schema, or development database changes were made for this phase.
- No permission grants, seeder runs, or migration runs were made against development, Neon, UAT, or production.
- Focused tests cover explicit assignment, missing grants, spoofed/inactive/out-of-scope Department IDs, owner visibility, released PO matching, and no implicit release/stock behavior.

## Existing local schema dependency

The local development database still has unrelated pending migrations and was not changed as part of Phase 7B.2. In particular, the pending migration `2026_11_23_120000_create_customer_po_document_reference_tables` creates the Vendor PO ↔ Customer PO reference pivot. The PO create form may show Customer PO choices using current eligibility rules, but submitting a PO that includes those references or loading a PO detail that traverses that pivot can fail against the currently unsynchronized local schema. No fallback or schema workaround was added. PO creation without Customer PO links and the released-PO Goods Receipt flow do not depend on that pivot.

Other pending development migrations observed before this phase were:

- `2026_11_23_000001_add_release_metadata_to_quotations_table`
- `2026_11_24_100000_create_vendor_invoice_document_reference_pivots`
- `2026_11_24_110000_add_supplier_identity_to_vendor_invoices`

These were not run. Their respective Trading quotation release and Vendor Invoice reference functionality may remain unavailable or schema-incompatible locally until separately reviewed and authorized. No migration checksum manifest changes are required because this phase adds no migration.

## Phase 7B.3 readiness

The create authorization and Goods Receipt creation paths passed PostgreSQL feature tests. Before local UI smoke testing, an administrator must explicitly grant the two assignment permissions, together with the existing create/view permissions needed by the chosen account. This phase does not make those grants. Business UAT should confirm which unassigned users, if any, may create documents in Purchasing and whether a separate role or narrower supplier scope is required. Vendor PO links to Customer PO should be tested only after the existing reference-pivot migration has been independently reviewed and applied to the intended local database.
