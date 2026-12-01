# Phase 3A — Trucking Quotation and Operational Schedule

## Implemented behavior

- An Operational Schedule may optionally reference one Quotation. Existing schedules remain valid without a reference.
- A Quotation can be referenced by multiple schedules, allowing separate trip records. This is a provisional technical choice; the client has not confirmed the required cardinality or repeated-use rules.
- Schedule users with the explicit `operational_schedules.quotation_reference` permission can select only released Quotations whose source is Trucking (`trucking_calculation_id` set and `trading_calculation_id` empty). Draft, Trading, mixed/invalid, and source-less Quotations are excluded.
- The reference is validated server-side, including matching the Schedule customer to the Quotation customer. Only limited Quotation identification fields are exposed to Operational users. The Quotation's status, price, currency, item/source snapshots, and release data are not changed or copied.
- No Schedule is created automatically by Quotation release. This link does not record dispatch or prove that work was performed.
- The Schedule-to-Quotation foreign key is nullable and uses `RESTRICT` on deletion so a referenced Quotation cannot be removed while its Schedule history remains.

## Provisional technical choices

- The application currently identifies Trucking Quotations by their source foreign keys, not by a free-form transaction label. The existing Quotation constraint requires exactly one of Trucking or Trading source; selection additionally requires `status = released`.
- The Schedule reference is optional and points to at most one Quotation. Multiple Schedules may point to one Quotation. This supports recording multiple trips without creating a schedule automatically.
- Rollback refuses to drop the Quotation reference column while any Schedule uses it; resolve those references through a reviewed forward migration rather than silently deleting links.
- Existing Schedule lifecycle remains draft-only. Phase 3A adds no dispatch, completion, approval, or release transition.

## Business validation still required

The client has not confirmed whether one released Trucking Quotation may support multiple Schedules/trips, whether every Schedule must have a Quotation, or whether other eligibility rules apply. Validate these rules in Business UAT before treating them as final requirements. A reference alone is not approval, dispatch authorization, proof of service, or a change to Quotation values.
