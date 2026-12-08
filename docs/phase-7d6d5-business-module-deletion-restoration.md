# TRUSTINDO AI — Phase 7D.6D.5

## Status

**Implementation is prepared for review; local development activation has not been performed.** Five draft-only document types support soft delete and restoration behind a disabled-by-default feature flag and explicit permissions. No development migration, permission grant, seeder, account update, or data change was run. Do not activate until the separate local-activation phase authorizes the migration and individual role grants.

## Baseline and repository safety

- Repository: `/home/raskuy/Projects/trust-indo-am/trustindo-ai`; branch `raska`; HEAD `b21cdeb04efed8eaa5df34a76ea9bdee175f709b`.
- No Phase 7D.6E checkpoint exists. The working tree had 181 status entries before this phase, with prior User Management, QMS, ERD/PRD, and other local work. Those changes remain in place.
- The index remains empty; this phase did not stage, commit, push, deploy, contact Neon, or access production.
- Development remains on PostgreSQL `trustindo_ai`, user `trustindo_app`, with 66 migrations applied. Both new migrations are pending. `BUSINESS_DATA_LIFECYCLE_ENABLED` defaults to false.
- Development grants remain Super Admin 102, Admin 69, User 58. None of the ten new Delete/Restore permissions is present in development.
- The development runtime remains available: `/up` and `/login` return 200. Read-only Eloquent counts against all five affected models completed without deleted-at columns. No development data was written.

## Inventory and eligibility matrix

The matrix reflects current routes, models, tables, lifecycle constraints, policies, and downstream relationships. “Supported” means soft delete and restore are implemented in this phase. Every other entity remains retained or follows its existing lifecycle.

| Module and submenu/entity                | Model/table                                                      | Delete decision                    | Existing lifecycle or blocker                                                                                  |
| ---------------------------------------- | ---------------------------------------------------------------- | ---------------------------------- | -------------------------------------------------------------------------------------------------------------- |
| Sales — Customer                         | `Customer` / `customers`                                         | No                                 | Master data with transaction history and document snapshots; preserve identity.                                |
| Sales — Trucking calculation             | `TruckingCalculation` / `trucking_calculations`                  | No                                 | Calculation snapshots can be referenced by quotations; no safe draft-delete lifecycle.                         |
| Sales — Trading calculation              | `TradingCalculation` / `trading_calculations`                    | No                                 | Calculation snapshots can be referenced by quotations; preserve source history.                                |
| Sales — Quotation                        | `Quotation` / `quotations`                                       | **Yes, Draft only**                | Block if released, linked to Customer PO, or referenced by an operational schedule.                            |
| Sales — Customer PO                      | `CustomerPurchaseOrder` / `customer_purchase_orders`             | No                                 | Received commercial record; can link to quotations, Purchase Requests, invoices, and Vendor POs.               |
| Sales — Delivery Note                    | `DeliveryNote` / `delivery_notes`                                | No                                 | Actual delivery record; reconciliation and invoice history must remain.                                        |
| Sales — Service Completion               | `ServiceCompletionRecord` / `service_completion_records`         | No                                 | Completion evidence is historical; no draft state.                                                             |
| Sales — Customer Invoice                 | `CustomerInvoice` / `customer_invoices`                          | No                                 | Financial document with PO and reconciliation references; preserve financial history.                          |
| Purchasing — Supplier                    | `Supplier` / `suppliers`                                         | No                                 | Master data with historical references; retain supplier snapshots and identity.                                |
| Purchasing — Vendor Quotation            | `VendorQuotation` / `vendor_quotations`                          | **Yes, Draft only**                | Block if a Vendor PO references it. Supplier and active Department are revalidated on restore.                 |
| Purchasing — Vendor PO                   | `VendorPurchaseOrder` / `vendor_purchase_orders`                 | **Yes, Draft and unreleased only** | Block if released, has Goods Receipt, vendor invoice, or Customer PO relation. Line items remain attached.     |
| Purchasing — Goods Receipt               | `VendorGoodsReceipt` / `vendor_goods_receipts`                   | No                                 | Receipt is an operational/financial source record; invoice references must remain.                             |
| Purchasing — Approved Purchase Requests  | Same Purchase Request entity                                     | No separate delete                 | This is a filtered view; submitted, approved, rejected records remain history.                                 |
| Purchasing — Vendor Invoice              | `VendorInvoice` / `vendor_invoices`                              | No                                 | Financial record linked to Vendor PO, Goods Receipt, and Payment Request.                                      |
| Accounting — Purchase Request            | `PurchaseRequest` / `purchase_requests`                          | **Yes, Draft only**                | Block after submit/review or any Customer PO/Payment Request link. Items stay intact.                          |
| Accounting — Payment Request             | `PaymentRequest` / `payment_requests`                            | No                                 | Approval/payment lifecycle and financial history must be preserved.                                            |
| Accounting — Customer/Vendor Invoice     | Existing invoice entities                                        | No                                 | Issued/processed/paid history and downstream financial references; no generic CRUD delete.                     |
| Accounting — Bank accounts               | `CompanyBankAccount` / `company_bank_accounts`                   | No                                 | Reference data for financial activity; retain accounts and transaction history.                                |
| Accounting — Bank movement references    | `BankMovementReference` / `bank_movement_references`             | No                                 | Audit and reconciliation evidence; preserve.                                                                   |
| Accounting/Operational — Reconciliation  | `OperationalReconciliation` / `operational_reconciliations`      | No                                 | Reconciliation is historical and may feed invoices; no draft lifecycle.                                        |
| Operational — Schedule                   | `OperationalSchedule` / `operational_schedules`                  | **Yes, Draft only**                | Database enforces draft-only status; block if any Delivery Note exists.                                        |
| Operational — Fleet/Unit                 | `FleetUnit` / `fleet_units`                                      | No                                 | Master/reference data; not a draft transaction.                                                                |
| Operational — Monitoring                 | Derived view; no deletion entity                                 | No                                 | Read-only aggregation, not a business record.                                                                  |
| HR & GA — Employee                       | `Employee` / `employees`                                         | No                                 | Existing deactivate/reactivate lifecycle preserves assignment and HR history.                                  |
| HR & GA — Attendance, Leave, Training    | Respective HRGA record tables                                    | No                                 | Historical employment records; no safe draft state.                                                            |
| HR & GA — Medical                        | `MedicalAdministrationRecord` / `medical_administration_records` | **Never by this feature**          | Sensitive data; no Delete/Restore permission or route was added. Existing private/no-store protection remains. |
| HR & GA — Asset                          | `CompanyAsset` / `company_assets`                                | No                                 | Existing deactivate/reactivate lifecycle preserves assignments and history.                                    |
| QMS — Internal Audit                     | `InternalAudit` / `internal_audits`                              | No                                 | Statuses are scheduled, in progress, completed; audit history is retained.                                     |
| QMS — Problem Record                     | `ProblemRecord` / `problem_records`                              | No                                 | Statuses are open, in progress, completed; corrective-action history is retained.                              |
| Dashboard, personal Settings, AI Manager | Not in business-record scope                                     | No                                 | Explicitly excluded.                                                                                           |

The QMS pages/routes present in the local working tree were not restored, removed, or otherwise changed by this phase. ERD/PRD and prior audit reports were preserved.

## Authorization, lifecycle, and integrity

The supported types are Quotation, Vendor Quotation, Vendor PO, Purchase Request, and Schedule. Each uses Laravel `SoftDeletes` through a compatibility concern that adds the soft-delete scope only when its table actually has `deleted_at`. This keeps development queryable while the additive migrations remain pending. The feature also checks all five columns and a default-false `business_data_lifecycle.enabled` flag; endpoints fail closed until both schema and activation flag are ready.

The model policies now expose separate `delete` and `restore` abilities. The service additionally checks the matching persisted permission, existing module/Department authorization, and existing record visibility/ownership rules. User has no default grant. Admin access continues to require its individual module allowlist and Department scope; null Department does not grant broad data access. Super Admin also needs the explicit permission and remains subject to lifecycle and dependency checks. No role permission pivot is added by either migration.

Delete and restore run in a transaction under a row lock. The service rechecks status, authorization, and dependencies after acquiring the lock. Existing release, approval, reference creation, and receiving flows use row locks for the same source rows; this phase did not add a multi-worker concurrency stress test. No physical delete or `forceDelete` route is available.

The service retains primary keys and foreign keys. It does not cascade or remove child rows. Restores verify the record remains a draft, required parent records and Departments remain available, and no prohibited downstream link exists. Unique identifiers remain on the tombstone, so document numbers are not reused. `withTrashed()` is used only on dependency checks that must see historical children; it is not global.

Each successful action writes the existing immutable audit log with actor, entity type, record ID, document identifier, Department when present, action, timestamp, and result. No password, credential, or medical data is logged. Audit-log mutation protection remains unchanged.

## UI and routes

Five existing index pages now have an Aktif/Terhapus filter, a Trash/Restore icon in the action column only when server capability permits it, and a TRUSTINDO AI dialog with document type, identifier, consequence, Batal, Hapus Data, or Pulihkan Data. Search and pagination remain available. The deleted view uses the existing module-specific authorization query; normal lists continue to use Eloquent’s active-record scope. Existing business actions are retained.

Direct endpoints use authenticated web routes with CSRF middleware, throttling, type allowlists, model policy authorization, and the lifecycle service. A guest or a caller with no matching permission is rejected. Medical has no endpoint in the allowlist.

## Additive migrations and permissions

Two forward-only additive migrations are prepared:

1. `2026_12_08_090000_add_business_draft_soft_deletes.php`: nullable timezone-aware `deleted_at` on Quotation, Purchase Request, and Operational Schedule; adds their six Delete/Restore permission catalogue entries.
2. `2026_12_08_100000_add_purchasing_draft_soft_deletes.php`: nullable timezone-aware `deleted_at` on Vendor Quotation and Vendor PO; adds their four Delete/Restore permission catalogue entries.

Both `down()` methods refuse removal while deleted records or role grants would be lost. No historical migration was edited. Both new files are deliberately excluded from `scripts/neon-demo-migrations.sha256`; its 66 existing entries still verify 66/66. The Neon Operational preflight will fail closed on the additional source files until a separate authorization and allowlist review. The test now explicitly asserts the exact two local-only exceptions; the Neon migration plan and manifest are unchanged.

Permission catalogue additions do not grant roles. After a separate activation authorization, an administrator must use the existing role-permission workflow to grant Delete/Restore individually. The required slugs are `quotations.{delete,restore}`, `purchase_requests.{delete,restore}`, `operational_schedules.{delete,restore}`, `vendor_quotations.{delete,restore}`, and `vendor_purchase_orders.{delete,restore}`. Grant only the modules and roles approved by the organization; do not grant these to User by default.

## Testing and quality gates

All test writers used `phpunit.pgsql.xml` against PostgreSQL `trustindo_ai_test`, user `trustindo_app`, socket `/var/run/postgresql`, and empty `DB_URL`. No new database or role was created.

- Focused deletion and related Quotation, Purchase Request, Schedule, Vendor Quotation, and Vendor PO regression: **62 passed, 762 assertions**.
- Full PostgreSQL regression: **637 discovered, 635 passed, 2 skipped, 0 failed; 6,040 assertions**.
- Authorization cases cover Super Admin delete/restore, Admin module allowlist and Department scope, User owner restriction, guest rejection, missing permission, released quotation, existing dependency, restoration conflict, audit entries, and dormant feature behavior.
- Existing approval, Purchasing, Trucking/Schedule, HRGA, QMS, and Medical tests are included in the full regression suite.
- Pint: **PASS**.
- PHPStan: **PASS, 0 errors**.
- TypeScript: **PASS**.
- `npm run check`: **PASS**.
- Frontend build: **PASS, 2,442 modules**.
- Neon operational manifest integrity: **66/66 PASS**; the two local migrations remain explicitly excluded.
- `git diff --check`: **PASS**.
- Provisioner credential-isolation self-test: **PASS**, mock values only.
- Sanitized secret-pattern scan: **0 hit**; environment files, vendor, node modules, build output, storage, and dump artifacts excluded. No secret values were printed.

The full suite uses the isolated PostgreSQL test database and Laravel test transaction/reset behavior. A second parallel database suite was not run because creating extra databases is prohibited. CSRF middleware remains on the web routes; Laravel's feature-test harness disables CSRF validation, so a browser token rejection check remains outstanding. There is no browser visual walkthrough or multi-worker concurrency stress test in this implementation phase.

## Local activation requirements and outstanding items

Development currently has neither migration applied and remains operational with the feature disabled. A separate activation phase must:

1. Back up `trustindo_ai` and verify the archive before schema changes.
2. Verify effective runtime connection and current role grants read-only.
3. Apply only the two named additive migrations to development; do not run a seeder or reset.
4. Assign explicitly approved permission slugs through the existing role-permission workflow; preserve module allowlists and Department scopes.
5. Set `BUSINESS_DATA_LIFECYCLE_ENABLED=true`, clear cached config, restart the local application, and verify active/deleted views and direct endpoint authorization using synthetic records only.
6. Confirm all existing data counts, role grants, and workflow records remain unchanged.

Outstanding verification includes local browser walkthrough, multi-worker races between deletion and release/reference creation, and approval of the exact Super Admin/Admin grants. This phase is **prepared for controlled local activation only after those separate approvals**; it is not enabled in development and is not cleared for Neon or production.
