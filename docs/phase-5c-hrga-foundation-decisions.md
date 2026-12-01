# Phase 5C — HR & GA Foundation Decisions

## Navigation

The sidebar follows the six supplied list-page mockups:

- **Administrasi:** Karyawan, Presensi Karyawan, Cuti.
- **Pengembangan SDM:** Training Karyawan, Medical.
- **General Affairs:** Barang Perusahaan.

Training, Medical, and Barang Perusahaan remain unavailable. Employee, Attendance, and Leave have since been enabled in their respective phases.

## UI foundation

The sidebar reuses `NestedSidebarNav`; the foundation page reuses the existing UI `Card` primitives and app layout. The initial scaffold did not claim domain list/table behavior. Employee Administration and Attendance/Leave now provide their own domain lists using existing UI primitives; import/export remain unavailable.

## Authorization and module access

`GET /hr-ga` is behind the existing `auth` and `verified` middleware and explicitly requires the `hr_ga.access` permission. The foundation route remains protected by `hr_ga.access`; relevant domain routes also require their own feature permissions. Grants are explicit, including for Super Admin.

HR & GA is enabled in `config/module_access.php`; the additive Phase 5D migration adds `hr_ga` to the user module-access constraint. Training, Medical, and Barang Perusahaan remain disabled informational labels; Employee, Attendance, and Leave links follow the relevant view permissions. Navigation does not replace endpoint authorization. QMS remains unchanged.

The foundation scaffold itself queries no Medical data. Employee, Attendance, and Leave pages expose only their authorized domain data. Medical remains unavailable and requires a separately designed permission and explicit grants; no default Super Admin or HR & GA department access is implied.

## Database and scope limits

No migration or database table is added. Existing `users`, `departments`, `positions`, roles, permissions, and audit logs are unchanged. Employee Record remains distinct from User Account. Employee Administration, Attendance, and Leave are implemented; Training, Medical, Company Assets, import, and export are not.

**Phase 5D update:** Employee Administration adds an additive module-access constraint migration and explicitly enables the HR & GA module restriction. Existing users with configured restrictions do not receive HR & GA automatically; the module must be selected explicitly. Other HRGA domain submenus remain unavailable, and QMS remains disabled.

**Phase 5E update:** Attendance and Leave are now implemented as separate HRGA domains with feature-specific permissions. Training and Medical are implemented in Phase 5F with separate grants. Company Assets is implemented in Phase 5G as non-fleet administrative inventory; QMS remains disabled.

## Phase 5D dependency

Employee Administration must define the minimum Employee Record fields, employee number uniqueness/scope, employment-status meaning, optional one-to-one User Account link, employees without application accounts, department/position relationship and history, personal-data visibility, audit requirements, and create/update/deactivation semantics before schema or CRUD work. Reuse existing Department and Position masters; do not repurpose `users` as employee records.

## Business decisions still open

The screenshots show list shells and status labels only. They do not define forms, required fields, status transitions, filters, import/export formats, or authorization assignments. Counts/ring percentages are not specified. No payroll, biometric/GPS attendance, automatic leave balance, multilevel approval, asset depreciation, or medical access policy is inferred.
