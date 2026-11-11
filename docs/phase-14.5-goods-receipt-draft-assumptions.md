# Phase 14.5 — Goods Receipt Draft assumptions

No goods-receipt mockup or field-level specification was found in the workspace. This MVP records a temporary note against an accessible Purchase Order Draft. It does not certify dispatch, delivery, acceptance, stock movement, or PO completion.

## Provisional implementation choices

- One `vendor_goods_receipts` header references an existing `vendor_purchase_orders` record; item rows reference existing PO item rows.
- A database composite foreign key guarantees that each referenced PO item belongs to the same PO selected on the receipt header.
- Quantities use `NUMERIC(12,3)`, matching PO item quantity precision, must be positive, and are not capped by the ordered quantity.
- A PO item can be recorded once per receipt draft. Multiple separate receipt drafts can reference the same PO item or PO.
- Up to 100 item rows are accepted in a single draft.
- PO UUID, Supplier name, item description, and unit are snapshotted for history. Status is database-constrained to `draft`.
- Users can select only PO drafts they are authorized to view. Receipt records are scoped to their creator, with Super Admin access requiring explicit permission.
- Differences between ordered and recorded quantities are presented as informational only and are not verified.

## Requirements for a future verified receiving workflow

The partner must define who can verify receipts, what evidence is required, how partial deliveries and discrepancies are resolved, whether multiple receipts can collectively exceed ordered quantity, and how returns or rejected goods are recorded. Any later Invoice Vendor integration must not treat these drafts as verified evidence by default.
