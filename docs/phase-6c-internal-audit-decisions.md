# Phase 6C — Internal Audit Administration Decisions

## Implemented administrative model

`internal_audits` is an additive table referencing existing `departments`, `employees`, and `users` with `RESTRICT` foreign keys. A record has a unique submission UUID, unique normalized audit number, title, free-text audit type, one required department, one optional auditor Employee, required scheduled date, optional scope, administrative status, creator User, and timestamps. Department/audit-date and status/audit-date indexes support the implemented list and summary queries. Database checks restrict status to `scheduled`, `in_progress`, or `completed`, and require the stored audit number to be trimmed and uppercase.

The API normalizes audit numbers by trimming outer whitespace and converting to uppercase before validation and save. The database unique constraint remains authoritative against concurrent duplicate submissions. The submission token prevents an accidental repeat from creating a second record. `created_by` remains a User actor; an auditor is an Employee and does not need an application account.

One department and at most one optional auditor are temporary implementation choices. Employee status changes do not remove historical auditor references; inactive Employees cannot be newly assigned, but an unchanged historical assignment remains viewable and can be preserved during edits. No permanent delete action is present. The migration rollback refuses to drop the table while audit rows exist; populated environments need a separately reviewed forward-only recovery.

## Administrative status

New records start at `scheduled`. Authorized users can manually set any of `scheduled`, `in_progress`, or `completed`; no mandatory transition order, date-driven completion, approval, or reopening rule is imposed. A repeated request to set the current status is a no-op and does not create a duplicate audit event. `completed` is only an administrative record state, not proof of a completed standard, official audit, or certification.

## Authorization and department scope

The default-deny permission set is `qms.access` plus the specific `internal_audits.*` action permission. `internal_audits.cross_department` is an additional explicit grant for cross-department visibility and assignment; it does not replace view/create/update/status permissions. Without that grant, reads, searches, summaries, detail, and mutation are scoped to the authenticated user's existing Position → Department. A role name, including Super Admin, does not bypass these checks. Configured module-access users must also have `qms` selected.

Department and auditor selectors return only minimal identifier/name fields from the authorized scope. Active Departments and Employees are offered for new assignments. Existing inactive Department/Employee references are retained on a record and are not reassigned implicitly. Employee email, User account data, Medical data, and unrelated Employee fields are not exposed.

## Audit trail and findings boundary

The application AuditLog records actor, Internal Audit subject, action, timestamp, safe changed-field names, and old/new administrative status for status changes. Scope text and other free-text contents are excluded from generic audit payloads. This log is distinct from an Internal Audit record.

The screenshot's “Temuan terbuka” summary is rendered as **Belum ditentukan**. No finding count or placeholder zero is fabricated. This phase creates no findings, Problem Records, work items, checklist, evidence store, CAPA, root-cause analysis, ISO certification, approval, or automatic closure behavior.

## Frontend and deployment

The list uses existing `PageTitle`, `Card`, `FilterSheet`, `StatusBadge`-style presentation, `RecordEmpty`, and `Pagination` patterns. The QMS layout and breadcrumb remain global through `app.tsx`; Internal Audit pages do not mount a second AppLayout. Search is by normalized number and title; filters use authorized department, administrative status, and scheduled date. Import and Export remain out of scope.

The additive migration is recorded in the repository checksum manifest. It is not part of the six-migration Neon Operational allowlist. The deployment procedure explicitly excludes this QMS migration and permission set; no Neon provisioning or migration was performed. A separately reviewed QMS deployment procedure is still required.

## Business UAT questions

These are technical proposals, not confirmed client requirements:

- Should auditors be allowed to see other departments by default, and which role grants cross-department access?
- Can one audit target multiple departments or objects, and can it have multiple auditors?
- Are audit numbers centrally assigned, and what is their canonical format or annual sequence?
- What audit types, checklist standards, and evidence/document requirements apply?
- How are findings represented, counted, assigned, and closed? Can findings produce independent Problem Records, and what cardinality is intended?
- Are status transitions, reopening, approval, or closure review required?
- What search, filter, import/export, retention, and audit-history behavior is expected?

Resolve these questions before treating the one-department/one-auditor model, free-text audit type, manual status changes, or current permission scope as final. Phase 6D Problem Record remains separate and is not implemented here.
