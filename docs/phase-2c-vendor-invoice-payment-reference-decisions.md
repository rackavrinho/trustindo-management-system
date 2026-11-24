# Phase 2C — Vendor Invoice and Payment Request reference decisions

## Implemented behavior

- Purchasing and Accounting use the existing `vendor_invoices` table and `VendorInvoice` model. Purchasing drafts require `purchasing.vendor_invoices.create` and `suppliers.view`; Accounting retains its existing create/view permissions.
- Purchasing invoice input selects an authorized Supplier record. Its Supplier ID is stored on the shared invoice record; any referenced released PO must have that same Supplier ID. This prevents same-name suppliers from being treated as the same identity. Accounting's legacy free-text invoice input remains name-based because existing records have no Supplier ID.
- Purchasing may manually reference released Vendor POs within the user's Purchasing scope. Draft Goods Receipts may be referenced only when their `vendor_purchase_order_id` equals a selected, accessible PO. A Goods Receipt remains an unverified draft record, not proof of official receipt.
- Accounting may manually reference eligible draft Vendor Invoices in a draft Payment Request. The specific `vendor_invoices.payment_request_reference` permission allows Accounting to select Purchasing-created invoices; only the invoice identifiers and ordinary invoice summary are exposed for this flow.
- All references are checked in Form Request/service paths. Referencing a document does not copy or recalculate amounts, currency, items, or snapshots. Existing documents without links remain valid. No Invoice Vendor is marked paid and no payment, journal, approval, or transfer is created.
- Link changes are recorded in `AuditLogService` using document IDs only; financial values and invoice numbers are omitted from reference audit payloads.

## Temporary technical cardinality choices

- Vendor Invoice ↔ Vendor PO, Vendor Invoice ↔ Goods Receipt, and Payment Request ↔ Vendor Invoice each use a separate many-to-many pivot with a unique document pair and restrictive foreign keys.
- This supports recording references without imposing one-to-one assumptions. There is no amount/quantity allocation or partial-payment calculation.
- These cardinalities are implementation choices pending Business UAT and client confirmation. They do not establish a final business rule that invoices must bundle multiple POs/receipts or that payment requests may split or bundle invoice payments.

## Quantity, identity, and payment limitations

- Goods Receipt draft quantities are included in cumulative received-quantity checks and reduce the remaining quantity available for later receipt drafts. This is an application recording limit, not a posted or officially accepted receipt.
- Purchasing invoice-to-Supplier and invoice-to-PO identity uses Supplier IDs. Goods Receipt-to-PO identity uses the Goods Receipt foreign key. Historical/Accounting invoices that predate Supplier IDs remain name snapshots; the existing duplicate fingerprint also normalizes Vendor name and invoice number, so same-name Supplier records can still collide in legacy duplicate detection.
- No nominal allocation exists between an Invoice Vendor and one or more Payment Requests. Many-to-many links are references only and do not calculate partial payments, settlement, or remaining balances.
- A document reference is not evidence of approval, invoice verification, settlement, or payment. No payment execution or status transition is performed.

## Unconfirmed business rules

- Whether an invoice must reference a Vendor PO, a Goods Receipt, both, or neither is not established. References are optional for compatibility and manual traceability.
- Whether Purchasing-created invoices should be visible to all Accounting users, or only users with the dedicated reference permission, needs business validation. The implementation uses the dedicated permission and limits the selector to Purchasing department snapshots.
- Whether one invoice can be settled by multiple Payment Requests, and whether one Payment Request may settle multiple invoices, remains unconfirmed. The schema permits many-to-many references but does not represent settlement, allocation, approval, or payment execution.
- Goods Receipt records remain draft and cannot be represented as official acceptance evidence by this integration.
