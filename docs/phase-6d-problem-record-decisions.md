# Phase 6D — Problem Record Decisions

## Implemented administrative model

`problem_records` is an additive table. It references the existing Department, Employee, and User tables. One Department is required; the responsible Employee is optional and must be active for a new assignment and belong to the record Department. User remains the application actor. Inactive Department or Employee references already stored on a record are retained when unchanged. Foreign keys use `RESTRICT`; no permanent delete action is provided. A unique UUID submission token and unique normalized problem number guard duplicate submissions. The number is trimmed and uppercased by the request and checked by PostgreSQL. Status and due-date ordering also have database checks. Rollback refuses to drop the table when records exist.

These cardinalities, required fields, administrative type, number format, and same-Department responsible assignment are temporary technical choices, not confirmed client requirements. Employee remains distinct from User and does not need an application account.

## Status and overdue calculation

New records start in `open`. Authorized users can manually set `open`, `in_progress`, or `completed`; no transition sequence, approval, reopening, escalation, or official closure rule is implemented. Repeating the current status is a no-op. `completed` means only that a user set the administrative status; it is not evidence of verified or formally accepted resolution.

Overdue is computed, never persisted: a due date before the current calendar date in `Asia/Jakarta`, with status other than `completed`. A due date of today is not overdue; no due date is not overdue. The Terlambat count overlaps Open or Ditangani. Summary cards use all records in the user's authorized department scope, matching the Internal Audit list behavior; active list filters affect rows only.

This overdue rule, due-date semantics, and timezone interpretation need Business UAT confirmation.

## Authorization and audit trail

Every operation requires `qms.access` and its own `problem_records.*` permission. Cross-department visibility additionally requires `problem_records.cross_department`; this does not substitute for view/create/update/status permissions. Users without that grant are limited to their Position → Department. A role name, including Super Admin, gives no bypass. QMS permission does not imply Internal Audit, HRGA, or Medical access; corresponding permission sets remain independent. Configured module-access users must also select QMS.

The audit log stores actor, Problem Record subject, action, timestamp, changed-field names, and old/new administrative status. Description and follow-up contents are omitted from generic audit values. Domain and audit changes run in the same transaction. There is no relationship or automatic side effect involving Internal Audit, findings, Work Items, or CAPA.

## UI and reporting

The pages reuse global AppLayout, breadcrumb, PageTitle, Card, FilterSheet, StatusBadge presentation, RecordEmpty, and Pagination. They do not mount another application layout. Search uses problem number and title. Filters include authorized Department, status, reported-date range, and computed overdue. Summary cards are Total, Terbuka, Ditangani, Selesai, and Terlambat; counts come from authorized records. Import and Export are not implemented and no placeholder actions are shown.

## Deployment

The migration checksum is in the repository-wide checksum manifest. It is not added to the six-migration Neon Operational allowlist. The Operational deployment notes continue to require a separately reviewed QMS deployment procedure. No migration, seeding, or Neon provisioning was performed as part of Phase 6D.

## Business UAT questions

- Which problem categories/types and required description fields should be available?
- Can responsibility cross Department, and who may assign or view those records?
- What are the expected due-date, escalation, reminder, and overdue rules?
- What follow-up history is needed instead of the current single editable note?
- What problem-number format, prefix, and sequence ownership apply?
- Are status transitions restricted; is reopening or closure verification required?
- Should Internal Audit findings be manually linkable to Problem Records? If so, what cardinality and permissions apply? No relationship or automatic creation is implemented now.
- Are import/export, attachments, retention, or additional audit-history views required?

Resolve these decisions before treating the current schema, status labels, same-Department assignment, and overdue formula as final. Phase 6D does not implement Audit Findings, CAPA, root-cause workflow, approval, or certification.
