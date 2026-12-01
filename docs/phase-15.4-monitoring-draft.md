# Phase 15.4 — Fleet Monitoring Functional Draft

## Data and status semantics

Monitoring is read-only and adds no tables. The `Total Unit` metric counts records in existing `fleet_units` within the Monitoring permission scope. It is a master-data count, not a count of online, moving, or available vehicles.

The job summary reads existing `operational_schedules` in `draft` status and displays only schedule reference, scheduled instant, Unit, Customer name, Driver text, and route. Draft is not treated as dispatch or job execution. Attendance, departure, arrival, completion, moving, stopped, and completed-job measures have no authoritative source yet; the UI presents them as unavailable rather than zero. Reading the page does not create audit entries or mutate schedule/unit data.

## Authorization

`operational_monitoring.view` is required. Active OPS users also need an active OPS department/position. Super Admin needs the explicit permission. This permission provides monitoring-only access to the Unit count and limited Schedule/Customer summary fields; it does not grant `fleet_units.view`, `operational_schedules.view`, `customers.view`, PO, or Sales document access. The Schedule and Unit pages retain their own policies.

Operational Module Access remains unavailable. `config/module_access.php` is unchanged; monitoring permission is not governed by the per-user module checkbox.

## Cartrack and map

The map area is an integration-unavailable placeholder. Cartrack is reported as not connected; there are no location markers, live labels, GPS coordinates, speed/fuel data, polling, credentials, SDKs, API calls, webhooks, or background jobs.

## Open decisions for a later phase

- Cartrack API contract, environment ownership, credentials, security review, rate limits, retention, freshness indicators, mapping, and failure behavior.
- Authoritative sources and definitions for moving/stopped and attendance/departure/arrival/completion.
- Whether job lifecycle belongs to Schedule, a separate execution record, Delivery Note, or service-completion evidence.
- Unit and Schedule visibility boundaries if future departments use the monitoring screen.
- Confirm mockup interactions beyond the verified KPI, map, and summary-table concepts before adding controls.
