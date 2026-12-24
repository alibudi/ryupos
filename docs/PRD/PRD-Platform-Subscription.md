# PRD — Platform Administration, Landing Page & Subscription

Version 1.0 • MVP detail companion to POS PRD (LAND-01..04, ADM-01..09, SUB-01..11). POS/Inventory PRDs remain product baseline; this document clarifies platform workflows without creating a second billing system.

## Roles and surfaces
Public visitor sees marketing and published plans only. Authenticated prospective owner registers and checks out. Tenant owner accesses billing and subscription history. Platform admin creates plan drafts and publishes versions, monitors tenants, subscriptions, invoices and payments; platform access is distinct from tenant membership. Support access to tenant data is denied by default.

## Landing settings
- Fields: brand/product name, headline, subheadline, value propositions, planned/available module descriptions (never advertise unimplemented modules as available), CTA text/link (validated), FAQ items, contact, metadata.
- Draft preview and publish with explicit authorization. Show public content only from published state; sanitize text and validate URLs. No arbitrary script/HTML editor.
- Pricing reflects sellable published versions and configured monthly/yearly prices, actual included feature labels/limits, sort order and featured flag; annual equivalent and period clearly distinguished. Empty state if no plan published. Do not silently show sample prices in production.
- A selected plan and interval are validated at server checkout. If plan was unpublished or price changed before checkout, show updated terms and require reconfirmation.

## Plan model
Plan is stable identifier. Version is editable draft until publish, then immutable. Archive/unpublish removes new purchases but does not revoke existing subscriptions. Only one currently sellable version per plan/interval; publish atomically. Version stores prices (integer IDR), billing intervals, allowed modules, allowed features, usage limits, display content, trial eligibility/duration and version number.
Default proposal:
- Starter: Rp100.000/mo, POS + Inventory basics, 1 outlet, 3 active memberships including owner, 1 warehouse, basic reports/CSV.
- Business: Rp249.000/mo, same basics plus transfer and multi-outlet reports, 3 outlets, 10 active memberships, 3 warehouses.
- Limits count active resources in the tenant; avoid hardcoded limits. Unlimited is explicit and validated, never confused with zero. POS requires Inventory. Feature registry has known type/value validation. No arbitrary executable feature codes.
- Plan publication fails if dependency/limit/price/interval is invalid. Disabled or unpublished features are not available at checkout unless already in paid snapshot.

## Subscription state and checkout
- pending → trialing (eligible once per tenant; owner creates valid tenant) or active (verified payment).
- trialing → active on paid invoice; otherwise expires at trial end unless valid grace configured.
- active → past_due if unpaid at end and grace exists; past_due → expired after grace without payment.
- active or trialing may schedule cancellation/plan changes at period end, maintaining paid access until end. cancelled is effective termination, not an instruction to erase data.
- Re-activation only after validated payment for new period; use server dates and store explicit period boundaries in UTC. Scheduler materializes state, but every gated request evaluates effective time/status to avoid delayed scheduler bypass.
- Renewal/change applies at next billing boundary; preserve current paid plan snapshot. Existing plan legacy renewal/version transition must be explicit on checkout. No hidden repricing; no automatic pro-rating for MVP.
- At downgrade, detect excess active resources and open work; owner selects resources to deactivate. Do not delete histories. Over-limit after boundary blocks new operations until resolved. Permit authorization-limited closure of open shifts and already dispatched transfers; no new sale, transfer dispatch, adjustment or receipt while expired. Owner read/export/renew remain available.

## Billing and provider workflow
1. Server validates tenant ownership, sellable version, interval and amount. Create pending invoice with version + snapshot + unique invoice number and reference; route to provider hosted checkout if configured.
2. Payment callback shows pending/verified state but is not trusted to activate.
3. Provider webhook receives raw payload with verified signature/provider-specific confirmation, validates event identity, amount/currency, merchant/invoice reference, final success status, and deduplicates in durable DB.
4. In transaction, lock invoice/subscription, record payment, transition unpaid → paid once, establish period once; duplicate/late/out-of-order events cannot double-entitle or regress a final paid state. Unknown/mismatched events are quarantined for review.
5. Queue receipt/reminder notifications after commit. Store only safe metadata; never store card credentials. Provide reconciliation and retry tooling for failed processing.
6. Manual admin billing adjustment must use permission, explicit reason, before/after audit and reconciliation; no generic edit of payment state/paid invoice. Test mode never activates production accounts.

## Metrics and screens
Platform overview: tenant counts by effective state, MRR (monthly recurring base amount + annual amount/12 for active paid plans, excludes trial/one-off/tax where appropriate), renewal dates, invoice/payment statuses, failed webhook count. Workspace: plan details, period status, invoice history, checkout link, renewal/change/cancel flow, limit usage. Public: homepage + pricing.

## Acceptance
- Edit and publish price: public pricing changes without deploy; existing paid period and invoices unchanged.
- Draft/archive hidden; public/checkout does not expose unpublished private fields; stale checkout needs reconfirmation.
- Valid trial/pay activates correct features; duplicate valid webhook creates no duplicate paid entries/periods. Bad signature, mismatched amount/invoice/currency or callback only never activates.
- Future date/time and renewal edge tests; scheduled cancellation honors paid period, expired access cannot create business transaction; owner can export/renew.
- Concurrent creation across resource limits enforced atomically. Disabled features denied via backend, irrespective of Vue menu state.
- Super Admin permission, MFA before production, and audit for changes. Tenant owner cannot access platform routes; different tenants cannot access invoices by guessing IDs.
- Test downgrade/over-limit, open shift and dispatched transfer closure, and historic data retention; audit sensitive adjustments.
