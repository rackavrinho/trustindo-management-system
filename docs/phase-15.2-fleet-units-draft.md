# Phase 15.2 — Fleet Unit Functional Draft

## Draft scope

This phase adds only a shared Unit master for Operational users. It does not add schedules, monitoring, availability, drivers, editing, deletion, or deactivation. The Unit form is provisional because the original Unit page and create-form mockups have not been verified.

Provisional fields and limits:

- `unit_code`: required, maximum 40 characters.
- `license_plate`: required, maximum 20 characters.
- `unit_name`: optional, maximum 120 characters.
- `created_by`: required user foreign key; retained as recorder identity, not an ownership scope.

Codes are trimmed and uppercased; internal whitespace is rejected. License plates are trimmed, uppercased, and consecutive whitespace is collapsed to one space. Both accept ASCII letters/digits and the documented punctuation only. PostgreSQL checks enforce canonical storage and unique constraints enforce uniqueness after normalization. These formats and lengths are engineering assumptions pending partner validation.

## Authorization

`fleet_units.view` and `fleet_units.create` are explicit role permissions. Active OPS staff also require an active OPS position and department. Super Admin requires the permission grant; role membership alone does not grant access. Unit records are visible across authorized OPS users and are not scoped to `created_by`.

Operational permissions are not currently governed by per-user Module Access checkboxes: `operational` remains unavailable in `config/module_access.php`, and fleet permissions have no module restriction mapping. This phase does not enable that checkbox or alter existing module access behavior. A future module-access change requires a separate design and implementation decision.

The RBAC seeder explicitly grants these two permissions to the Super Admin role. It does not grant them to other roles. There are no update/delete/deactivate permissions or routes.

## Database rollout

Migration `2026_11_14_000001_create_fleet_units_table` has been added but was not applied to the development database. Apply it only through the separately approved deployment/migration process.
