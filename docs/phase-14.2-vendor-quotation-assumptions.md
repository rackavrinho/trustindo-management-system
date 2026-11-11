# Phase 14.2 — Quotation Vendor assumptions

Workspace search found no Purchasing mockup screenshot or field-level Quotation Vendor specification. The first draft therefore uses the requested proposed fields as provisional implementation assumptions, not confirmed partner requirements.

## Implemented provisional fields

- Supplier reference and supplier-name snapshot.
- Optional Vendor reference number; not globally unique.
- Quotation date, three-letter uppercase currency, positive amount with two decimal places, and optional notes.
- Creator and department references plus name/code snapshots.
- Generated UUID and `draft` status.

The amount is stored as PostgreSQL `NUMERIC(20,2)`. Database constraints restrict amount to positive values and status to `draft`. Supplier deletion is restricted while referenced; supplier renames do not alter quotation snapshots. Repeated supplier/reference-number pairs remain allowed because no uniqueness rule was confirmed.

No item rows, tax, discount, freight, approval, purchase order, receipt, payment, or accounting linkage is included. If the partner mockup requires item detail, schema and UI will need a quotation-items child table and agreed quantity, unit, price, and total semantics before this draft is extended.

## Scope assumption

Non-admin list and detail access follows the established Purchasing scope and limits quotation records to their creator. Super Admin can see all records only when explicitly granted `vendor_quotations.view`; creating also requires `vendor_quotations.create` and explicit `suppliers.view` access to the selected supplier.
