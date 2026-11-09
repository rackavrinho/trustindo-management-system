# Phase 13.5 — Vendor Invoice Draft Notes

## Implemented contract

- `vendor_invoices` stores an internal `draft` only, with a PostgreSQL `NUMERIC(20,2)` amount and database checks for positive amount and `draft` status.
- A Vendor is represented by the supplied name. No Vendor master or Vendor foreign key is introduced.
- Access requires the granular `vendor_invoices.view` / `vendor_invoices.create` permission and active ACC department membership, or explicit permission for a Super Admin. Records are scoped to their recorder.
- Duplicate detection uses a database-unique HMAC fingerprint of normalized Vendor name and Vendor invoice number. The stored values remain available for display/search; the fingerprint and normalized helper fields are omitted from model serialization and never sent in Inertia props or audit values.
- Audit records contain the internal invoice UUID, department ID, and `draft` status only.

## Assumptions needing partner validation

- Vendor names are the temporary Vendor identity. Name normalization trims/collapses whitespace and compares case-insensitively; aliases, legal identifiers, and branch identities are not resolved.
- Duplicate detection is global across the database for the normalized Vendor name + invoice number pair, irrespective of department or currency. Whether a Vendor can legitimately reuse an invoice number must be confirmed.
- Currency is an uppercase three-letter code, but there is no approved-currency list yet.
- Invoice date may be any valid calendar date. No due date, tax, discount, approval, or payment state is modeled.
- A draft is visible only to its recorder. Whether Accounting supervisors need department-wide visibility is open.
- `APP_KEY` is used to HMAC duplicate fingerprints; key rotation requires a planned fingerprint re-key before duplicate protection can reliably compare old and new records.

## Explicitly deferred

Vendor master, PO Vendor, attachments, invoice verification/approval, official issuance, Payment Request linkage, payment execution, balances, accounting journals, and reconciliation.
