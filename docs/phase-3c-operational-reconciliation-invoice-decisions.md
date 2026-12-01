# Phase 3C — Operational Reconciliation and Customer Invoice

## Workflow evidence and implementation

The client workflow indicates a manual path from Operational Customer Delivery Notes to an Operational Reconciliation, and a reference from that record to a Sales Customer Invoice. The Invoice retains its existing Customer PO relationship. The application does not create an invoice when a reconciliation is recorded and does not derive invoice values from operational records.

The existing `accounting/reconciliation` module records bank movement references and is not a trip reconciliation. Phase 3C therefore adds a distinct, minimal `OperationalReconciliation` record that groups references to Operational Delivery Notes for one Customer. It stores no trip values, tariffs, tax, quantities, or copied schedule/delivery snapshots. It is a recorded reference only, not evidence of approval, verified delivery, billability, or payment.

## Technical choices (provisional)

- `operational_reconciliation_delivery_note` is a pivot with a unique pair and restrictive foreign keys. A reconciliation may reference several Delivery Notes. A note can currently be referenced by multiple reconciliations because client policy on reuse, grouping, and double billing is not confirmed. This is not a final cardinality requirement.
- `customer_invoice_operational_reconciliation` is a separate pivot with a unique pair and restrictive foreign keys. An invoice may reference several reconciliations and a reconciliation may be referenced by more than one invoice. This technical flexibility does not authorize combined invoices, partial billing, allocation, or reuse; those business rules remain open.
- Both relationships are optional additions. Existing delivery notes and invoices without these references remain valid. The existing invoice-to-Customer-PO pivot, amount/currency rules, snapshots, and draft lifecycle remain in force.
- Rollback refuses to drop Invoice/Reconciliation link tables while references or Reconciliation records exist. This protects recorded links from accidental rollback data loss.
- Operational users need explicit `operational_reconciliations.view/create` permissions plus the existing Schedule and Operational Delivery Note view permissions. Sales users need the explicit `customer_invoices.operational_reconciliation_reference` permission; the invoice selector exposes only reconciliation identifiers for Customers represented by their accessible POs. This does not grant general access to Operational screens or trip details.
- Schedule and Delivery Note have no authorized update route in the current application, and restrictive foreign keys prevent deletion of referenced documents. Direct database edits can still alter source Customer or document data without application validation or audit; if an update workflow is introduced later, it must validate linked reconciliation/invoice consistency and record an audit event.

## Business UAT required

The client has not confirmed whether one Delivery Note can appear in multiple reconciliations, whether reconciliation can span schedules, whether a reconciliation can be reused across invoices, or how consolidated and partial billing should work. The current references can therefore allow duplicate billing if users reuse documents. No amount, item, currency, tariff, tax, or allocation formula is implemented. Business UAT must define these rules before the references are treated as final policy. No reference is proof of approval, official invoice issuance, settlement, or payment.
