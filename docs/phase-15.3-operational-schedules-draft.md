# Phase 15.3 — Operational Schedule Functional Draft

## Scope and provisional fields

This draft implements list, search, pagination, create, and detail only. There is no dispatch, availability/conflict check, update/delete, completion, GPS/monitoring, Driver master, Delivery Note creation, or Customer PO handoff.

The Schedule mockup confirms the list concepts No. Schedule, Tanggal/Jam, Customer, Unit, Driver, Rute, and Status. Exact form fields, formats, and lifecycle remain provisional pending partner validation. The current implementation uses:

- `schedule_reference`: internal `SCH-{UUID}` identifier, not an official document number; unique index protects the reference.
- `scheduled_at`: PostgreSQL `timestamptz(3)`, submitted as an ISO-8601 UTC instant ending in `Z` and displayed in the viewer's browser timezone.
- `customer_id` and `fleet_unit_id`: required foreign keys to existing `customers` and `fleet_units`; deletes are restricted.
- `driver_name`: required provisional text, maximum 160 characters.
- `route_description`: required provisional text, request maximum 2,000 characters.
- `status`: database-constrained to `draft` only.
- `created_by`: required recorder reference; schedules remain shared within authorized Operational users rather than scoped to creator.

The text field requirements, limits, UTC input contract, UUID reference format, and timezone display convention are implementation assumptions, not confirmed business rules.

## Reference access and authorization

OPS users creating a schedule require `operational_schedules.create` and `fleet_units.view`. The Unit selector uses the Fleet Unit authorization query. The Customer selector uses schedule-create authorization to expose only Customer `id`, code, and name; it does not grant `customers.view` or expose Customer notes/assignment data. Schedule create validates both references again server-side.

Schedules are shared among active OPS users with explicit `operational_schedules.view`. Super Admin requires explicit schedule permissions and Fleet Unit view permission to create. The RBAC seeder explicitly grants the two schedule permissions to the Super Admin role only; other roles receive no automatic grants.

Operational Module Access remains unavailable: `operational` is not enabled in `config/module_access.php`, and these permissions are not mapped to a per-user module checkbox. No checkbox or module restriction behavior was changed in this phase.

## Database rollout dependency

The Schedule migration depends on `fleet_units`; apply the Phase 15.2 Fleet Unit migration before the Phase 15.3 Schedule migration. A read-only check found neither migration applied in development database `trustindo_ai`. This phase did not run either migration there. Until both are applied through an approved rollout, the new database-backed pages cannot be used against that development schema.

## Status and audit

Every created record receives `draft`; clients cannot submit another status, and PostgreSQL rejects non-draft values. `operational_schedule.created` records actor, subject ID, and action only. Creation is not evidence of dispatch, travel, arrival, delivery, or completion.

## Pending partner decisions

Confirm whether Driver and route are required and their formats, official schedule numbering expectations (if any), business timezone/display rules, customer/unit scope, draft editing/cancellation, unit availability/conflict behavior, and whether Schedule should later feed delivery documentation.
