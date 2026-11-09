# Phase 13.3 — Payment Request MVP Notes

Payment Requests are independent draft records. They do not require a Vendor Invoice, company account, or Purchase Request relationship.

## Separate follow-up: Purchase Request currency

`purchase_requests` currently stores estimated amounts without a currency. Payment Request now requires an explicit three-letter currency code. This leaves no safe automatic comparison or conversion between a Purchase Request estimate and a Payment Request amount. A later phase should validate the currency policy and, if approved, add currency to Purchase Request through a separate schema change. Phase 13.3 does not modify Purchase Request schema or infer a currency.

## Assumptions pending client confirmation

- Currency is entered as a three-letter uppercase code; the MVP does not maintain an allowed-currency registry or exchange rates.
- Amount is a positive value with at most two fractional digits and is stored as PostgreSQL `NUMERIC(20,2)`.
- The submitted request date is user supplied; the record creation timestamp remains separately available.
- Purpose and recipient are plain text; there are no vendor, account, or source-document foreign keys.
- Audit data records identity, department, and draft status, while omitting purpose, recipient, amount, currency, and notes.
