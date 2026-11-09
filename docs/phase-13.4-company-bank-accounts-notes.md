# Phase 13.4 — Company Bank Account MVP Notes

## Scope

`company_bank_accounts` is a company bank-account master table. It is distinct from a chart-of-accounts or general-ledger account, and it stores no balance or bank transaction. It has no relation to Payment Request in this phase.

## Number protection

- The entered account number is encrypted with Laravel `Crypt::encryptString` before persistence.
- A keyed HMAC fingerprint of canonical bank name plus canonical account number supports duplicate detection and a database unique constraint. The fingerprint is not returned by controllers or serialized model data.
- The last four canonical characters are stored separately for masking. List/detail props contain only `••••` plus those characters.
- Audit records contain only account UUID and status; they omit the account number, fingerprint, bank, holder, and currency.

## Assumptions and follow-up

- Duplicate identity is the normalized bank name plus account number. Bank names are case/whitespace normalized, but bank aliases are not resolved; confirm whether a bank directory or bank code is needed.
- Currency is accepted as any three-letter uppercase code; an approved currency registry is not implemented.
- Status values are `active` and `inactive`, with no update/deactivation workflow in this MVP.
- The HMAC uses the configured Laravel application key. Key rotation must include a controlled fingerprint re-key plan; do not change `APP_KEY` without planning encryption/fingerprint compatibility.
- Accounting users with explicit permissions can read the shared company master. Super Admin also requires explicit permissions. Other departments are denied.
