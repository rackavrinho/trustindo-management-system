# Phase 14.4 — Purchase Order Draft assumptions

No Purchasing PO mockup or item-level specification was found in the workspace. This draft uses the requested proposed fields provisionally; item descriptions, quantity (up to three decimal places), unit, and unit price (up to two decimal places) need partner confirmation.

## Draft model

- `vendor_purchase_orders` stores an internal UUID, Supplier FK and name snapshot, optional Vendor Quotation FK and reference snapshot, draft date, currency, notes, total, creator/department references and snapshots, and draft-only status.
- `vendor_purchase_order_items` stores description, quantity, unit, unit price, server-calculated line total, and order.
- Currency is a three-letter uppercase code. No currency conversion, taxes, discounts, or additional pricing formulas are applied.
- PostgreSQL performs multiplication and summation using `NUMERIC`; item totals are rounded to two decimal places. Client-supplied totals are ignored.
- A Vendor Quotation is only a reference. Its amount/currency is not copied into the PO, and the reference is accepted only if the user can view that quotation and its Supplier matches the selected Supplier.
- Accounting Purchase Requests remain draft-only and are not required or linked to the PO.
- The UUID is an internal draft identifier, not an official PO number. No issue/send/approve/receive/complete/pay actions exist.

## Partner decisions

Confirm item semantics, permitted quantity and price precision/ranges, whether unit price may be zero, currency rules, draft date behavior, and whether future receiving must reference immutable PO item rows or partial receipts. Phase 14.5 should not infer received quantities or acceptance from this draft alone.
