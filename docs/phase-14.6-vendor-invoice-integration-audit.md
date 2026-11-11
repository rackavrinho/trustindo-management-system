# Phase 14.6 — Purchasing Vendor Invoice Integration Audit

## Audit findings

- Accounting uses the existing `vendor_invoices` table and `VendorInvoice` model. Records retain a vendor-name snapshot and have no Supplier, PO, or goods-receipt foreign key; this phase adds none and performs no backfill.
- `VendorInvoiceAuthorization` requires an active account and explicit `vendor_invoices.view`. Non-admin access is restricted to active Accounting department (`ACC`); record visibility is requester-only for every role, including Super Admin.
- Accounting's existing controller renders a draft list and detail, and its create flow remains untouched. This Purchasing integration is GET-only and uses the existing status `draft` for display; it performs no data mutation.
- Purchasing supplier, quotation, PO, and goods receipt data are not linked to historical invoices. Those modules are not used to infer invoice relationships.
- The Purchasing menu uses existing nested navigation, page title, pagination, filter sheet, and date/money helpers. No Purchasing-specific invoice mockup was found in the workspace, so this view follows the existing module style.

## Authorization decision

The new `purchasing.vendor_invoices.view` permission opens the Purchasing page only for an active user in an active Purchasing department. It does not grant Accounting data access. The query delegates to the unchanged `VendorInvoiceAuthorization::visibleQuery`, preserving its Accounting permission and requester-only filter. A Purchasing user without a currently valid Accounting data scope sees an explicit empty state. Super Admin may open the page only with existing `vendor_invoices.view`, and still sees only records they requested. Direct detail access is checked against both the Purchasing page policy and the existing invoice policy.

The new permission is registered, but not assigned by the seeder to any role, including Super Admin. No Accounting authorization or department policy is loosened.

## Assumptions and risks

- The workspace contains no confirmed partner mockup field specification for this read-only invoice view; displayed fields reuse the Accounting summary/detail fields.
- Cross-department sharing policy is not established. Therefore, Purchasing users are intentionally fail-closed and will see no Accounting invoice records until the partner defines an authorized sharing scope.
- Vendor names remain historical snapshots; Supplier master edits do not alter invoice history.
- No migrations or data transformations are needed.
