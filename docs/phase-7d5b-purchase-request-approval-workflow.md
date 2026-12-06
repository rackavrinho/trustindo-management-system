# Phase 7D.5B — Purchase Request Approval Workflow

## Design baseline

The developer approved the implementation baseline for this phase. This records a development decision and does not claim formal client approval. The workflow is single-level: Accounting creates a draft, its owner submits it, and a different authorized Accounting user makes one final approval or rejection decision. There is no reopening, resubmission, tiered approval, automatic document creation, payment execution, or automatic amount allocation.

## Status and transitions

| Status      | Meaning                                                                   | Allowed next status      |
| ----------- | ------------------------------------------------------------------------- | ------------------------ |
| `draft`     | Editable only through the existing draft creation path; not yet submitted | `submitted`              |
| `submitted` | Frozen request awaiting a scoped Accounting decision                      | `approved` or `rejected` |
| `approved`  | Final Purchase Request approval                                           | None                     |
| `rejected`  | Final rejection; reason is stored on the Purchase Request                 | None                     |

The initial status remains `draft`. Submitter, approver/rejector, and timestamps are set by the server. Rejection requires a non-empty reason. Repeated requests for the already-applied same transition return without changing metadata or duplicating audit events. Competing approval and rejection requests serialize on a row lock; only the first valid decision can persist.

## Database

An additive migration extends the existing `purchase_requests` table; no duplicate request table is introduced. It replaces the historical draft-only status constraint with a four-status constraint and adds `submitted_at`, `submitted_by`, `approved_at`, `approved_by`, `rejected_at`, `rejected_by`, and `rejection_reason`. Actor foreign keys reference `users` with `RESTRICT`. A CHECK constraint requires metadata to match the status, including a non-blank rejection reason. Existing draft rows remain draft with null workflow metadata. Rollback aborts if any non-draft row exists, then restores the historical draft-only constraint and removes the added fields.

## Authorization and review scope

The permission catalogue adds `purchase_requests.submit`, `purchase_requests.review`, `purchase_requests.approve`, and `purchase_requests.reject`, all mapped to module `accounting`. No automatic role grants are added. The permission provisioner catalog consistency check is updated; default grants remain 85 and the Operational Neon allowlist remains unchanged.

Submit is limited to the PR owner and an active Accounting (`ACC`) document Department so the request always has a matching eligible approver under this baseline. A draft assigned to a different Department remains visible to its owner but cannot be submitted. Review requires an active user, an active Accounting (`ACC`) department, `purchase_requests.review`, and a request whose department matches the reviewer’s active department. The owner cannot approve or reject their own request. The matching approve/reject permission is also required in addition to review. Department assignment is not an approval permission; Super Admin role names do not bypass department scope or permissions. User module allowlists continue to apply through `User::hasPermission`.

The existing owner-scoped PR list and detail remain owner-scoped. A dedicated review queue exposes only submitted requests from the reviewer’s matching department and appears in the Accounting sidebar only when `reviewAny` authorization succeeds. Review detail uses the same safe request fields and does not expose unrelated Customer PO or Payment Request references.

## Audit trail

Submit, approve, and reject state changes and their `AuditLog` events share a database transaction. Audit data records authenticated actor, subject ID, Department, and old/new status. The rejection reason remains only on the Purchase Request and is excluded from general audit payloads.

## Payment Request compatibility

The existing many-to-many `payment_request_purchase_request` relationship remains unchanged. New Payment Requests may reference an owned draft or approved PR. Submitted and rejected requests are not selectable for new references. Existing linked PRs remain visible in the Payment Request detail after their status changes. Linking remains a reference only: no Payment Request status or amount is changed, and approval does not imply payment approval or execution.

## Frontend

The Accounting PR list and detail display Draft, Menunggu Persetujuan, Disetujui, and Ditolak. Owners can submit drafts. Scoped reviewers receive a dedicated queue and review detail with confirmation before approval and a required reason before rejection. Existing global AppLayout, breadcrumb, cards, status badge, pagination, and form conventions are reused; no nested application layout is introduced.

## Security and regression coverage

Feature tests cover initial draft state, submit and decision metadata, audit events, self-review prevention, missing permissions, Department scope, allowlist restrictions, invalid state actions, idempotency, approval/rejection exclusivity, database metadata constraints, owner visibility, and Payment Request reference eligibility/history. The feature test suite must run only with `phpunit.pgsql.xml` against the verified isolated `trustindo_ai_test` database.

## Activation and later integration

The additive migration must be applied through the reviewed deployment process before runtime code uses the new columns. The four workflow permissions must be explicitly granted through the existing RBAC administration process; running the seeder is not intended to grant them automatically. Purchasing’s fuller approved-PR list/detail integration and any PR-to-Vendor-PO relationship remain outside this phase.

## Decisions not included

This phase does not define approval delegation, a fallback approver, resubmission after rejection, PO prerequisites, payment approval, amount allocation, or duplicate-payment prevention. Those require a later scoped product decision if needed.
