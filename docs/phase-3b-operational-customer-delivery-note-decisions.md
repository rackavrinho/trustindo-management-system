# Phase 3B — Operational Schedule and Customer Delivery Note

## Workflow evidence supplied for this phase

The requested Trucking sequence is Released Trucking Quotation → Schedule / Job List → Customer Surat Jalan → Operational Reconciliation. This implementation records a manual Schedule reference on a Customer Delivery Note. It does not create a note from a Schedule, complete or dispatch a Schedule, change a Quotation, or implement Operational Reconciliation.

## Existing document and implementation boundary

The existing `delivery_notes` table and Sales workflow record Customer PO-based goods delivery with PO/item snapshots and Sales/PO-owner authorization. Phase 3B reuses that document table but keeps the two source paths explicit and separate: legacy/Sales notes have a Customer PO; Operational notes have an Operational Schedule and no Customer PO. A database check requires exactly one source. The existing Sales routes, permissions, PO requirement, snapshots, and item capture remain in place. Operational routes and permissions only expose Schedule-sourced notes.

Reusing the table is a provisional technical choice to avoid creating a duplicate Customer Delivery Note module. Business UAT must confirm whether the client regards Schedule-based Trucking Surat Jalan and PO-based Sales Surat Jalan as the same document family or separate document types.

## Provisional relation and validation

- One Customer Delivery Note can reference at most one Schedule. One Schedule can have multiple Customer Delivery Notes; no uniqueness constraint prevents separate notes or trips. The client has not confirmed this cardinality.
- The Schedule reference is required for the Operational path and optional only in the legacy database sense; the existing Sales path still requires a Customer PO. The migration enforces exactly one of the two source references.
- The Operational form takes its Customer from the selected Schedule and validates the submitted Customer ID against the Schedule on the server. A direct request cannot attach an inaccessible or nonexistent Schedule.
- Schedule values for planned date, vehicle, Driver, and route are shown as reference information. Actual delivery date, vehicle, Driver, origin, and destination are recorded separately and are not forced to equal planned values; actual work can differ from a plan. The need for matching rules must be decided in Business UAT.
- No item lines, Customer PO, Quotation values, or snapshots are copied into the Operational note. The Operational note does not require Customer PO. Whether Trucking Surat Jalan needs cargo/item detail is an open business question.
- Existing notes retain their PO source and snapshots. No historical Schedule references are backfilled.

## Authorization, audit, and lifecycle

Operational users need `operational_schedules.view` plus explicit `operational_delivery_notes.view` or `operational_delivery_notes.create`, according to the action, and an active Operational department. Super Admin requires the same explicit permission. The Sales PO-based authorization remains separate. Audit records include the actor, Customer Delivery Note subject, and Schedule ID without copying route, address, recipient, or note contents into audit values.

Schedule and Quotation statuses are not changed by note creation. A recorded note is not, by itself, proof of dispatch, completed service, customer acceptance, or reconciliation.
