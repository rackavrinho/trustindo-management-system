# Phase 13.6 — Reconciliation Preparation MVP Notes

## Implemented boundary

- `bank_movement_references` records manually entered references against an existing `company_bank_accounts` row.
- Each row snapshots bank label, account last four digits, and currency; the full encrypted account number is never copied to this table or sent to the browser.
- Currency is derived from the selected account on the server. Amounts use PostgreSQL `NUMERIC(20,2)` and must be positive.
- Database constraints keep every row `unverified` and `unmatched`. No update, delete, verify, match, payment, balance, transfer, journal, or bank API operation is exposed.
- Access requires `reconciliation.view` / `reconciliation.create`, active ACC membership (or explicit Super Admin permission), and creator scope. Account selection also requires the user's existing `accounting_accounts.view` permission.
- Audit values contain only the movement UUID and the two fixed statuses; they omit account identifiers, amount, transaction reference, and source description.

## Needs partner validation before real reconciliation

- Whether entries should remain creator-only or be shared across all Accounting users / ACC department.
- What source documents or bank statements are authoritative, and whether attachment evidence is required.
- Whether movement reference, descriptions, dates, or amounts require encryption or additional field masking at rest / in the UI.
- Rules for bank statement import, opening/closing balances, time zones, value dates, fees, reversals, and duplicate detection.
- Which document types can be matched (Payment Request, Customer Invoice, Vendor Invoice, other transactions), including partial and many-to-many matching rules.
- Verification actors, permission separation, approval sequence, immutable corrections, and audit retention requirements.
- Supported currency list and foreign exchange treatment.

Manual rows are preparation notes only. They do not attest that a bank transaction occurred and must not be used as a ledger or balance source.
