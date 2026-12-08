# Phase 5F — Training and Medical Decisions

## Employee Training

`employee_training_records` is an administrative record linked to `employees` and the creating `users` account. It stores a unique submission UUID, training name, optional provider, start date, optional end date, optional administrative notes, and timestamps. The end date cannot precede the start date. A retried form submission with the same token is rejected; multiple records for an Employee remain valid. New records require an active Employee; historical records remain visible to authorized users after Employee deactivation. No automatic pass result, certificate validity, User account, Position, employment-status, fee, or learning-management workflow is inferred.

## Medical administration and privacy

`medical_administration_records` is separate from Employee profile data and stores only a unique submission UUID, Employee reference, scheduled date, optional completed date, creator User, and timestamps. The completed date cannot precede the scheduled date. The record is a scheduling/completion metadata note only; it is not a result, diagnosis, fitness-for-work conclusion, or proof of health. There are no notes, attachments, result fields, diagnosis, prescription, or laboratory data. Medical records are never eager-loaded on Employee pages or shared through general Inertia props. Medical responses use `private, no-store` and `no-cache` headers.

New entries are limited to active Employees; historic records remain available to users with Medical read permission. User grants require `hr_ga.access` plus a distinct `medical_records.view/create/update` grant. Training/Employee/Attendance/Leave permissions do not imply Medical access. Super Admin gets no Medical permission automatically from the seeder; an administrator must grant each permission explicitly through existing RBAC administration. The current repository has no more granular per-department Employee scope, so any holder of the explicit Medical permission can view all Medical metadata; this broad scope requires UAT/security-owner review before production.

Audit entries record actor, record identity, action, timestamp, and changed field names only; Medical field values are not copied into the audit payload. No permanent-delete action exists.

## Lists, summaries, and boundaries

The Total card counts records in the authorized query. Training categories (Terjadwal, Berjalan, Lulus, Perlu pelatihan) and Medical categories (Terjadwal, Pemeriksaan, Selesai, Tindak lanjut) display “Belum ditentukan”; no status, percentage, training completion, or health conclusion is derived from dates. Search, Employee/Department filters, date filters, and server pagination use fields stored in the relevant domain. Import and Export remain unavailable.

## Decisions for Business UAT

Confirm required Training fields, provider naming, how course completion and pass results are recorded, certificate tracking/validity, and retention. Confirm whether Medical scheduling/completion metadata is sufficient, who may receive Medical permission, the appropriate department/ownership scope, record retention and legal access policy, and whether additional non-clinical metadata is necessary. The permission is a temporary technical boundary, not confirmation of a client role policy. Retention, deletion/legal hold, and audit review remain open. These decisions must not be inferred from the list-only mockup.

The two migrations are added to the repository checksum manifest. They remain outside the Neon Operational allowlist; this phase does not authorize migration or provisioning to Neon, UAT, or Production.
