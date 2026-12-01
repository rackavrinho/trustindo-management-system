# Phase 5D — Employee Administration Decisions

## Employee Record and User Account

`employees` is a separate HR record. Creating, editing, deactivating, or reactivating it never creates or changes an authentication account. There is no Employee–User relation, import, synchronization, or backfill. Existing actor and audit foreign keys to `users` remain unchanged.

## Temporary minimum fields

The additive `employees` table contains an ID, nullable unique employee number, required name, required Department, nullable Position, `active`/`inactive` employment status, nullable join date, required creator User FK, and timezone-aware timestamps. These are technical minimums proposed for this phase, not fields confirmed as final client requirements. No NIK, home address, bank account, salary, BPJS, or medical data is collected.

Department and Position reuse the Settings masters. A selected Position must belong to the selected Department. New selections must use active master rows; an unchanged historical inactive Department/Position remains editable to avoid blocking maintenance of legacy records. Department/Position history is not tracked.

## Status and summary

`active` is the initial technical status; deactivation is a soft status change, not a User Account deactivation. Repeated transition requests are idempotent and do not create duplicate audit entries. Meanings and lifecycle policy require Business UAT.

Total, Active, and Tidak aktif cards are database counts using the same authorized query as list search/filter. `Baru` and `Perlu dilengkapi` are shown as “Belum ditentukan”; no arbitrary age/completeness rule or percentage is calculated.

## Authorization and department scope

The `hr_ga.access` gate plus Employee action permissions are required. `employees.view` is an explicit company-wide grant across departments; department names do not grant access. Every list, summary, search, filter, and detail uses the permission-scoped query/policy. The Super Admin role receives these permissions only through explicit permission entries in `RbacSeeder`; there is no role-name authorization bypass. Configured module restrictions can include HR & GA; adding HR & GA to a configured allowlist is an explicit Settings operation.

No Medical permission or data access was introduced in Phase 5D; Phase 5F adds separate, explicit Medical grants. Import and Export are not implemented.

## Rollback and deployment

The new table migration is additive. Its down operation drops only the new Employee table. The module-access migration refuses rollback while `hr_ga` grants exist, preserving those grants rather than deleting access configuration. New migrations must be reviewed for the relevant environment; the current Neon Operational release allowlist does not include HR & GA and must not be treated as permission to apply these migrations there.

## Business UAT decisions

Confirm employee number format/uniqueness scope, required fields, Department requirement, Position optionality, employment-status meaning and transitions, historical master behavior, whether Employee–User linking is needed and its cardinality, which roles may view company-wide records, and field visibility/audit retention. The six screenshots establish list-page structure only; form fields, import/export, lifecycle, and workflow are not established by them.
