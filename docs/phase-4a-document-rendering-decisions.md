# Phase 4A — Document Rendering and Trading Print Preview

This note records the implementation boundaries and provisional technical choices for Phase 4A. It does not claim client approval of a final document format.

## Rendering approach

- The application had no existing print/PDF renderer or PDF-generation dependency. The reusable foundation is an authenticated Inertia HTML preview with shared print layout and print CSS.
- A user can open the browser print dialog from the preview and may choose a local “Save as PDF” destination. The application does not generate or directly download a PDF file.
- This approach needs no server-side PDF binary, headless browser, external rendering service, database schema, or public storage for financial documents. Docker/Vercel use the existing PHP + Caddy/FrankenPHP and frontend build; browser printing runs on the user's device.
- Browser and printer settings can affect pagination and output consistency. The preview uses A4 print CSS, repeated table headers, and break-aware rows, but is not a guarantee of identical output across browsers/printers.

## Preview, print, download, and issuance

- **Preview** is an authenticated, read-only HTML page.
- **Print** opens the user's browser print dialog. The application cannot confirm that a physical print occurred.
- **PDF download** is not implemented. Browser “Save as PDF” is a user-side browser action, not a direct application download.
- **Issuance** is not implemented. Previewing or printing does not create a number, change lifecycle/status, record approval, send email, post a journal, create payment, or mark an invoice as paid.
- Print preview responses use private, no-store cache headers. Print events are not represented as issuance audit events.

## Data and authorization boundaries

- Sales Delivery Note preview uses the existing Sales `delivery_notes.view` policy, Customer PO scope, and document snapshots (`customer_snapshot`, `po_snapshot`, `delivery_snapshot`, and item snapshots). Operational Schedule delivery notes are rejected by the Sales policy and cannot be printed from this route.
- Sales Customer Invoice preview uses the existing `customer_invoices.view` policy and PO access checks. It reads the stored invoice amount/currency, customer and invoice snapshots, and linked Customer PO snapshots. It does not calculate amounts or alter Phase 3C reconciliation references.
- A dedicated Inertia root view omits the global design-capture script and unrelated sidebar/permission props. Only the authenticated user's minimal identifier/name and the selected document preview data are sent to that page.
- The current draft invoice schema/service does not store invoice line items, tax, or subtotal. The preview says so instead of inventing values or formulas. The persisted invoice total is shown as a reference amount, not a billability determination.
- For both Trading previews, each linked Customer PO must have at least one linked Trading Quotation and no linked Trucking Quotation. Mixed, quotation-free, and unclassified legacy POs are excluded. This conservative route filter follows the existing source foreign keys and Phase 2A temporary classification boundary; it is not a confirmed final client rule.
- User-controlled fields render as React text, not injected HTML. The logo uses a fixed local public asset; request parameters cannot select an arbitrary file or external URL. A dedicated root view also avoids the external design-capture script loaded by the normal application shell.

## Template and document status

- No approved client print template or document mockup for these outputs was found in the repository. The repository contains an application logo and a company profile used for the displayed company name/contact fields.
- The temporary layouts are labeled **PREVIEW**; the Customer Invoice is additionally labeled **DRAFT**. No signature, approval, stamp, tax data, or company identity field is fabricated.
- Existing TAM Quotation and Vendor Purchase Order detail pages do not implement print/PDF output. Adding those document types is outside Phase 4A.

## Business UAT questions

- Confirm the official layout, paper size, required legal/company fields, logo, and localization for Customer Delivery Notes and Customer Invoices.
- Confirm whether Customer POs without a linked Quotation and mixed Trading/Trucking sources should remain excluded from Trading printing.
- Confirm how invoice items, tax, subtotal, and billing eligibility should be represented; the current draft snapshot contains no such data and this phase adds none.
- Confirm whether print history is needed separately from document issuance. No print-history record or issuance lifecycle is added here.
