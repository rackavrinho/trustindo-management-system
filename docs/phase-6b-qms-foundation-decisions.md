# Phase 6B — QMS Foundation Decisions

## Scope and status

This phase establishes QMS access and navigation only. It does not implement Internal Audit or Problem Record. Their menu entries and the QMS overview identify those areas as unavailable; there are no QMS domain records, forms, counts, or workflow actions yet.

The QMS route is `GET /qms` (`qms.index`) and renders the foundation page through the globally applied Inertia `AppLayout`. The controller checks the effective `qms.access` permission on every request. The shared `auth.canAccessQms` prop is used to expose navigation only to authorized users. Problem Record and Internal Audit remain disabled menu entries.

The sidebar follows the screenshot hierarchy with exactly two QMS submenu entries: Problem Record and Internal Audit. Both are visibly marked unavailable and have no action. The foundation page uses the existing `PageTitle` and `Card` components, global breadcrumb, and global layout; it does not mount another AppLayout or duplicate the content container.

## Screenshot requirements preserved for later domain phases

The supplied list screenshots show empty Problem Record and Internal Audit pages. Both use a **Tambah data** action; search, filter, import, export, and pagination controls; and common columns for Nomor, Nama/Relasi, Jenis Data, Penanggung jawab, Tanggal dibuat, Status, and Aksi. The Problem Record summary labels are Total Problem Record, Terbuka, Ditangani, Selesai, and Terlambat. The Internal Audit summary labels are Total Internal Audit, Terjadwal, Berjalan, Selesai, and Temuan terbuka.

These labels are visual requirements only. Phase 6B does not create counts, records, forms, filters, import/export behavior, status values, or transitions. The generic columns do not determine domain fields or database schema.

## Access model

- `qms.access` is a grantable permission in the existing RBAC catalog and is mapped to module `qms`.
- The QMS module is now available for the existing per-user module allowlist. The additive migration extends the PostgreSQL check constraint while preserving existing rows. Its rollback refuses to remove `qms` from the constraint while QMS allowlist entries remain.
- The RBAC seeder defines `qms.access` but deliberately does not grant it to Super Admin or any other existing role. Access requires an explicit role grant; users with configured module access also need `qms` selected. Role names do not bypass permission checks.
- QMS permission mapping is isolated from `hr_ga`; it grants no Employee, Medical, or other HR & GA permission. There is no department data scope to enforce yet because this phase introduces no QMS records.
- Existing role and permission management remains the mechanism for an administrator to grant access. This phase does not provision QMS grants or alter existing grants.

## Data and workflow boundaries

No `internal_audits`, `internal_audit_findings`, or `problem_records` table, model, policy, relationship, or workflow is introduced. QMS remains separate from application `AuditLog`. Internal Audit to Problem Record linkage, finding cardinality, status transitions, ownership, and department scope remain undecided pending confirmed requirements.

The phase does not use or expose HRGA Medical data. Generic document templates and work items remain generic and are not treated as QMS domain implementations.

## Verification

Feature coverage checks default-deny access (including Super Admin without an explicit grant), configured module access, QMS-only permissions without HRGA/Medical access, navigation authorization, and the absence of automatic seeder grants. The module constraint migration is additive and checksum tracked. The Neon Operational permission allowlist is intentionally unchanged; the demo provisioner’s repository consistency check is updated only to account for the added permission definition and unchanged default grant count.

## Open requirements for Phase 6C

Business confirmation is still needed for the fields, numbering, status meanings, actors, department scope, attachments, search/filter behavior, import/export formats, audit expectations, and whether an audit contains multiple findings. Confirm whether Problem Records can originate independently, whether an optional audit reference is needed, and whether any relationship is one-to-one or one-to-many. Do not infer approval, ISO checklist/certification, CAPA, root-cause analysis, automatic conversion, or closure rules from the foundation menu.

Phase 6C can model Internal Audit after those requirements are confirmed. Phase 6D can model Problem Record independently, with any optional audit reference deferred until the business confirms the relationship and cardinality. Phase 6E should then validate cross-domain authorization, audit trail, and regressions before Phase 6F checkpointing.
