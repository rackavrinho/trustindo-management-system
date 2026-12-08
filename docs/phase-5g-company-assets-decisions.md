# Phase 5G — Company Assets Decisions

## Provisional inventory record

`company_assets` is an administrative inventory table for non-fleet company items. Its additive migration defines an ID, unique submission UUID, normalized unique `asset_number`, name, free-text administrative `asset_type`, required Department FK, nullable Employee custodian FK, optional location and notes, `active/inactive` status, creator User FK, and timezone-aware timestamps. Department, Employee, and User foreign keys use `RESTRICT`; Employee remains a separate HR record and actor/audit identity remains a User Account.

Asset numbers are trimmed and uppercased before validation/storage. The provisional accepted pattern is uppercase ASCII letters/digits and `.`, `_`, `/`, or `-`, beginning with a letter or digit. PostgreSQL repeats this normalization as a CHECK constraint and enforces uniqueness. This technical convention needs Business UAT confirmation. Asset type is currently free text because no confirmed type master/list exists.

New records require an active Department. A new custodian must be an active Employee in the same Department; custodian is optional. Assignment is a separate permission and endpoint from ordinary attribute editing. The existing custodian FK is preserved when that Employee later becomes inactive. If the selected Department changes, it must stay compatible with the current custodian; to move an item across departments, first assign an eligible Employee in the destination Department, then edit the Department. This temporary same-department rule is not a confirmed client workflow.

## Authorization and audit

The `hr_ga.access` module permission and a feature permission are both required. `company_assets.view/create/update/assign/deactivate/reactivate` are separate grants. Existing RBAC administration can grant them explicitly; Super Admin receives only the explicit Company Asset grants in the seeder. A role name does not bypass policy checks. Access is company-wide for users with the relevant explicit permission because the repository has no established narrower HRGA department scope. Medical permissions remain separate and are not included in Company Asset authorization.

Updates, assignment and status actions use transactions and row locks. Repeating the current assignment or status is a no-op without an extra audit entry. Audit records retain actor, asset identity, action, timestamp, and allowed old/new attributes; notes are excluded. Custodian Employee IDs are recorded before and after assignment. This audit log is not an official handover/transfer document. No permanent-delete route exists, and deactivation does not delete or settle an asset.

## Fleet Unit boundary and lists

Company Assets are explicitly limited to non-fleet inventory. The `fleet_units` table, Operational relations, and Trucking workflow are untouched; no Fleet Unit FK, duplicate vehicle record, or conversion is introduced. Fleet integration remains a Business UAT question.

Total, Active, and Inactive summary values are counts from the same authorized company-wide query. “Baru” and “Perlu dilengkapi” remain “Belum ditentukan”. List filters/search use the stored asset number/name, Department, status, and asset type. Import and Export are not implemented.

## Business UAT decisions

Confirm asset number format/normalization and uniqueness scope; inventory categories; whether custodians may belong to a different Department; formal handover/transfer rules; condition, damage, loss, maintenance, retirement/disposal, and retention policies; whether fleet records belong in this inventory; and any Accounting integration or depreciation requirement. The list-only mockup does not prove these workflows. Do not infer sale, loss, damage, accounting write-off, maintenance, or depreciation from `inactive` status.

The migration checksum is updated, but Company Assets remain outside the Neon Operational migration/RBAC allowlist. This phase does not authorize migration or provisioning to Neon, UAT, or Production.
