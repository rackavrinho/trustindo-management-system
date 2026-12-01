# Phase 2A — Trading Document Reference Decisions

This note records the technical boundaries implemented for Phase 2A. It does not record client approval or define final Trading business requirements. Validate the open rules in Business UAT before treating them as final.

## A. Customer PO document relationships

### Implemented behavior

- Customer PO and Purchase Request are connected through `customer_purchase_order_purchase_request`.
- Customer PO and Vendor Purchase Order are connected through the separate `customer_purchase_order_vendor_purchase_order` pivot.
- Each pivot has a unique constraint on its document pair and foreign keys with `RESTRICT` delete behavior.
- The many-to-many structure permits one Customer PO to reference multiple downstream documents and one downstream document to reference multiple Customer POs. References are selected manually; no downstream document is created automatically.

### Temporary technical decision

Many-to-many is the current flexible recording structure based on the cardinality specified for this implementation. Client confirmation that this is the final business cardinality has not been established. Do not treat it as a final client requirement until validated in Business UAT.

## B. Identifying Trading Customer POs

### Implemented behavior

- Trading classification is derived from the Quotation rows linked to a Customer PO: a Trading Quotation has `trading_calculation_id` set; a Trucking Quotation has `trucking_calculation_id` set.
- A Customer PO is selectable when it has at least one linked Trading Quotation and no linked Trucking Quotation.
- Customer POs with both Trading and Trucking Quotations are excluded.
- Customer POs without a linked Quotation are not classified as Trading and are excluded.

### Temporary technical decision

The filter above is a conservative implementation boundary to avoid linking Trucking documents to Trading purchasing references. It is not a confirmed client rule. Business UAT must validate how mixed-source and quotation-free Customer POs should be handled before the classification is considered final.

## C. Phase 2A limits

### Implemented behavior

- References are entered manually; Customer PO does not automatically create a Purchase Request or Vendor Purchase Order.
- Linking does not copy document values, currency, items, or snapshots.
- No quantity or value allocation between documents is implemented.
- Existing document lifecycles and statuses are not changed by the reference integration.

### Business confirmation still required

Validate the relationship cardinality, Trading identification rule, treatment of mixed or quotation-free Customer POs, and any future allocation rules in Business UAT. No client approval for these rules is asserted by this note.
