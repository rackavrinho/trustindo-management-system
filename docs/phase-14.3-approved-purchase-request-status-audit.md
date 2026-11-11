# Phase 14.3 — Approved Purchase Request status audit

## Existing state

- `purchase_requests` and `purchase_request_items` are the existing Accounting tables; this phase does not create a duplicate table.
- The request status defaults to `draft`.
- Migration `2026_11_09_000010_constrain_purchase_request_status_to_draft.php` adds a PostgreSQL CHECK constraint requiring `status = 'draft'`.
- `PurchaseRequestService::createDraft()` writes only `draft`; the Accounting UI presents these as drafts.
- No approval timestamp, approver, approval event, decision record, or other verifiable approval evidence exists.
- Purchase Request items are free-text descriptions with quantity, unit, and estimates. They have no Supplier or Vendor Quotation relationship.
- Supplier and Vendor Quotation masters remain independent; this phase adds no relation to either.

## Phase 14.3 behavior

Purchasing uses the existing table and a separate `purchasing.approved_purchase_requests.view` permission. Non-admin viewers must be active and assigned to an active Purchasing department. Super Admin bypasses department scope but still needs the permission explicitly assigned; the seeder does not grant it by default.

The approved-request query fails closed and returns no rows because the current schema cannot represent an approved state with evidence. The page explains that the Accounting workflow remains draft-only and never relabels a draft. No approval, status mutation, or Purchase Order endpoint is introduced.

To make approved records visible later, the partner must define the approver, decision evidence, transition rules, and scope. A future schema and migration must represent that evidence and safely replace the draft-only constraint before any approved query can return records.
