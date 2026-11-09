# Phase 13.1 — Accounting ERD Corrections

This note records corrections to the Phase 13.0 proposal. These are design constraints for later phases, not implemented accounting workflows.

## Corrections

1. **Payment Request source** — A payment request does not necessarily originate from a Vendor Invoice. Future design must allow an independent payment purpose or other approved source. Do not require a `vendor_invoice_id` for every payment request.
2. **Reconciliation input** — Reconciliation must match actual recorded bank or cash movements. A draft Invoice or an approved Payment Request is not itself a financial transaction and must not be treated as a statement line.
3. **Account terminology** — A company bank/cash account is distinct from a chart-of-accounts / general-ledger account. Future schema should model these separately and define their relationship only after accounting policy is confirmed.
4. **Existing names** — Reuse existing table names, including `customer_invoices` and the existing `customer_invoice_purchase_order` pivot. Do not introduce a second customer-invoice table or an alternative pivot spelling.

## Current implementation boundary

Phase 13.1 reads existing `customer_invoices` and their PO snapshots. It does not create Payment Requests, Vendor Invoices, bank accounts, ledger accounts, financial transactions, or reconciliation records. All four corrections remain design guidance pending client validation.
