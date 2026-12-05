# Phase 6E — QMS Final Validation

## Repository and inventory

- Branch: `raska`; HEAD remains `3462f4c34d7ae3d5553775a39ddf12c26b67f9d6`; `origin/raska` is even with the local branch.
- Staging area is empty. Phase 6B–6D remain local and uncommitted.
- QMS has 15 routes: one foundation route and seven routes each for Internal Audit and Problem Record. Route names are namespaced under `qms.*`; `route:list --path=qms` reports 15 routes with no duplicate names.
- Domain implementation inventory: QMS foundation, Internal Audit and Problem Record controllers/models/policies/authorization and domain services, Form Requests, additive migrations, separate permission catalogs, module mappings, Inertia authorization props, sidebar and breadcrumbs, pages/forms/status components, Audit Log integration, feature tests, and phase decision documents.
- No findings, Internal Audit ↔ Problem Record relation, CAPA, approval, ISO flow, Work Item automation, or import/export action is implemented.

## Integration and lifecycle validation

Feature/integration coverage in `tests/Feature/QmsInternalAuditTest.php` and `tests/Feature/QmsProblemRecordTest.php` verifies create, list, detail, update, manual status change, repeated status no-op, audit trail, department scope, active assignment validation, inactive historical Employee references, date validation, summary/filter behavior, overdue boundaries, and no cross-document side effects.

The final PHPStan pass also exposed a malformed-input branch where an invalid Internal Audit Department could leave a validator variable undefined while an auditor field was present. The request now initializes the optional Department safely, and a regression test confirms the request returns validation errors rather than a server error.

The final review found an Employee-transfer edge case: an existing responsible Employee who moved departments disappeared from the edit selector, and the unchanged assignment was rejected. The minimal fix permits retaining that same historical reference only while the QMS record Department remains unchanged. It does not transfer the record or allow a new mismatched assignment. Internal Audit received the same preservation rule for an unchanged auditor reference. Tests confirm the records stay in their original Department and existing authorization scope remains unchanged.

QMS page payloads no longer include Employee numbers, which are not required by the screens. They include only the Employee name and relation identifier needed for the QMS relationship and edit form. No User Account, Employee status, role, Company Asset, Training, Attendance, Leave, or Medical data is modified.

## Security and permission isolation

- All domain operations require an active authenticated user, `qms.access`, the specific domain action permission, and effective module access.
- Department access defaults to the user's Position → Department. Cross-department access additionally requires the domain's `cross_department` permission and does not replace action grants.
- No role-name Super Admin bypass or automatic QMS grant exists. The seeder catalog and permission-to-module map contain separate Internal Audit and Problem Record permissions. Provisioner self-test uses mock values only and makes no database or Neon connection.
- Tests cover QMS permission isolation from Internal Audit, Problem Record, HRGA, and Medical; configured module allowlists without QMS; users without a Department; cross-scope without create permission; unauthorized direct requests; and sidebar authorization props.
- `qms.access` alone is insufficient for either domain. QMS grants do not create HRGA or Medical access. Existing Medical restrictions remain unchanged.

## Database, summary, and audit integrity

Phase 6B–6D migrations are additive. `internal_audits` and `problem_records` use existing Department, Employee, and User foreign keys with RESTRICT behavior; they define unique submission tokens and normalized unique document numbers, status CHECK constraints, applicable date CHECK constraints, and indexes for scoped/date/status queries. Rollback guards refuse to drop populated domain tables. No historical migration was modified.

Problem Record overdue is computed from `due_date < Asia/Jakarta today` and non-completed status; it is not stored. Tests cover the day boundary, due date today, overdue records, completed records, and null due dates. Summary cards aggregate all records in the authorized scope, independent of active row filters, consistently with Internal Audit. “Temuan terbuka” remains undetermined rather than a fabricated zero.

Create/update/status Audit Log entries are transactional with their domain write. They identify the authenticated actor, subject record, action and safe changed-field names; status events include old/new status. Repeated status values are no-ops. Free-text description, scope and follow-up content is excluded from generic Audit Log values. Application Audit Log remains distinct from QMS Internal Audit.

## Frontend and deployment

QMS uses the existing global AppLayout, breadcrumb, PageTitle, Card, FilterSheet, StatusBadge presentation, RecordEmpty and Pagination. QMS pages do not mount another AppLayout. Sidebar links follow effective view authorization. No nonfunctional Import/Export buttons are displayed.

Browser visual smoke testing was not performed. Although a browser binary exists, no isolated authenticated browser environment backed by synthetic data was configured. The active local application server uses development configuration, and it was not used for this check. Feature tests, TypeScript, lint and production build were used for verification; they are not claimed as visual browser verification.

The migration checksum manifest includes QMS migrations, but the Neon Operational deployment allowlist was not expanded. The Operational runbook excludes QMS migrations and permissions. A separate reviewed QMS deployment procedure is still required; no migration, seeding, or Neon provisioning was run outside the PostgreSQL test database.

## Test and quality results

- Discovery: 548 tests. All 544 Phase 6D baseline tests remain discoverable; four Phase 6E lifecycle/security regression tests were added.
- Focused QMS, HRGA integration/lifecycle, RBAC, Audit Log and deployment guards: 105 passed.
- Full PostgreSQL suite: 546 passed, 2 skipped, 0 failed; 4,903 assertions.
- The two skips are the Fortify Registration test cases. Registration is disabled in `config/fortify.php`.
- Database preflight before writing tests: `trustindo_ai_test`, `trustindo_app`, `/var/run/postgresql`, `DB_URL` empty, `pgsql`, `phpunit.pgsql.xml`.
- Pint, PHPStan, TypeScript, `npm run check`, frontend build, `git diff --check`, migration checksum verification, and provisioner credential-isolation self-test: PASS.

## Requirement traceability and Business UAT

| Area                                                                 | Status                                           | Evidence / limitation                                                                                                                  |
| -------------------------------------------------------------------- | ------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------- |
| QMS navigation and access foundation                                 | Implemented                                      | `routes/web.php`, QMS shared props, route and permission tests                                                                         |
| Internal Audit administrative records                                | Implemented                                      | `internal_audits` and QMS feature tests; no findings/evidence workflow                                                                 |
| Problem Record administrative records                                | Implemented                                      | `problem_records` and QMS feature tests; no CAPA/root-cause workflow                                                                   |
| Department scope and explicit cross-department grant                 | Implemented                                      | Policies/services and negative authorization tests                                                                                     |
| Employee relation lifecycle                                          | Partially implemented                            | Existing assignment stays attached after transfer; new assignment must match record Department; transfer/escalation semantics need UAT |
| Overdue and summary semantics                                        | Business confirmation required                   | Current Asia/Jakarta formula and non-exclusive overdue count are temporary                                                             |
| Audit numbers, types, status transitions and closure                 | Business confirmation required                   | Current number normalization and administrative statuses are technical choices                                                         |
| Audit findings, open-finding count, evidence and attachments         | Not implemented                                  | Requires client definition; no finding count is fabricated                                                                             |
| Manual Internal Audit–Problem Record relationship                    | Business confirmation required                   | No database relation or automation exists                                                                                              |
| Import/Export, escalation, follow-up history and summary percentages | Not implemented / Business confirmation required | No format or business rules were supplied                                                                                              |

Business UAT must confirm number formats/sequences, audit/problem categories, auditor cardinality and cross-department visibility, finding structure and “Temuan terbuka”, evidence/document support, Employee transfer handling, responsible assignment scope, status transitions/reopening/closure, due date and escalation rules, follow-up history, optional manual Audit ↔ Problem references/cardinality, import/export formats, and any percentage formulas. Business UAT has not been performed.

## Checkpoint preparation

Candidate checkpoint message: `feat: implement QMS internal audit and problem record modules`.

Candidate files are the cumulative Phase 6B–6E QMS code, tests and documentation changes in the working tree. Exclude `docs/ERD-TRUSTINDO-AI.mmd`, `docs/ERD-TRUSTINDO-AI.svg`, and `docs/PRD-TRUSTINDO-AI.md`; these remain untracked and untouched. No file has been staged or committed.

Technical quality gates pass. Business readiness remains pending UAT, and deployment readiness is **NOT READY** until a separate QMS deployment path is reviewed.
