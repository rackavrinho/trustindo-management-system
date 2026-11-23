# Trustindo Figma import source

## Status

This package is a source-based, editable SVG reconstruction. A Figma design file was **not** created: this session exposes no Figma MCP tools, and the local application could not be started because `npm` is unavailable and PHP could not bind the requested local port. The desktop dashboard frame is derived from the source layout and CSS, not from a browser capture. It should not be treated as a pixel-verified replica.

## Import

Open Figma and use **File → Place image** to import [`trustindo-figma-import.svg`](./trustindo-figma-import.svg). It contains editable vector shapes and text. Ungroup the imported SVG contents as needed. Create native Figma frames and Auto Layout from the imported elements when refining the file. The SVG is an import source, not a `.fig` document or a verified file link.

## Implemented screen inventory

Repository discovery found these React/Inertia page groups (each may have index/create/show variants):

- Public/auth: welcome; login, forgot/reset password, verify email, confirm password, two factor challenge.
- Dashboard and AI workspace.
- Settings: profile, security, appearance, integrations, system, users, audit logs.
- Company profile and document templates.
- Sales: customers, trucking/trading calculators, quotations, customer purchase orders, delivery notes, service completions, customer invoices.
- Purchasing: suppliers, vendor quotations, vendor purchase orders, goods receipts, approved purchase requests, vendor invoices.
- Accounting: accounts, customer/vendor invoices, purchase/payment requests, reconciliation.
- Operational: fleet units, schedules, fleet monitoring.

The exact page count and user-specific navigation visibility depend on route data, permissions, and database contents. Only the dashboard is illustrated here. Auth-dependent pages were not rendered. The source also contains an `ai.tsx` route view and `welcome.tsx` public view.

## Existing shared elements and tokens

- Layout: 286px desktop sidebar, 76px collapsed state, 64px header, breadcrumbs, responsive mobile navigation.
- Components: nested department navigation, profile dropdown, theme toggle, global search, cards/panels, forms, badges, dialogs/sheets, buttons, inputs, selects, tables, alerts, skeletons, tooltips.
- Typography: system sans stack; body 15px; page title 28px/650; section title 18px/600; labels 13px.
- Light colors: background `#F9FAFB`, surface `#FFFFFF`, foreground `#111827`, muted `#6B7280`, border `#D1D5DB`, action navy `#1E3A8A`, primary accent `#4361EA`.
- Dark colors: background `#09090B`, surface `#111113`, foreground `#FAFAFA`, muted `#A1A1AA`, border `#3F3F46`, primary `#6480FF`.
- Shape: default radius 10px, panel radius 16px, field/button radius about 8px; restrained panel shadow.

## Gaps and manual work

- Figma MCP generation and file verification remain outstanding.
- No browser capture was made. Local app startup failed (`npm: command not found`; PHP server bind failed).
- Add and verify native frames for auth, settings, sales, purchasing, accounting, and operational screens after connecting Figma and launching the app with safe demo data.
- Add dark theme and responsive frames only after inspecting actual rendered states.
- Convert the imported SVG groups into native Figma components/styles/variables and apply Auto Layout; this deliverable itself does not claim native reusable Figma components.
- Check exact typography, icon shapes, populated content, hover/focus/error/empty states, and responsive behavior against a browser capture.

The workspace already had numerous unrelated staged/unstaged changes; no application files were modified for this deliverable.
