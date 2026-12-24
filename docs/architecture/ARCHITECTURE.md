# Architecture — Modular Monolith

Status: proposed baseline; confirm against starter repository. Frontend decision: Laravel Vue Starter Kit + Inertia, not Livewire.

## Boundaries and responsibilities
| Domain | Owns | Consumes |
|---|---|---|
| Core / Tenancy | identity integration, tenants, memberships, outlet scopes | existing auth |
| Platform | platform-only console, tenant lifecycle overview, marketing settings | billing read models |
| Subscription | catalog of modules/features/plans, plan versions, invoices, subscriptions, payments, entitlements | tenant identity, provider |
| Inventory | product/category/unit master, warehouse, stock docs, movement ledger, balances, opname/transfer | core + entitlement |
| POS | register, shift, cart checkout, sale/payment/return, receipts and sales reports | Inventory posting API + core + entitlement |
| Shared | money/quantity helpers, audit, notification, storage adapters | infrastructure |

Future modules consume shared tenant/approval/billing where relevant and Inventory receipt API. No speculative workflow engine or empty Procurement/E-Auction packages now.

## Suggested repo organization (adapt to existing starter)
```
app/
  Core/Tenancy/          # TenantContext, membership resolver
  Core/Organization/
  Modules/Platform/
  Modules/Subscription/
  Modules/Inventory/
  Modules/PointOfSales/
  Http/Controllers/      # follow starter conventions where applicable
  Http/Middleware/
  Models/                # keep existing User and simple models
  Policies/
  Providers/
resources/js/
  pages/                 # match actual casing and starter resolution
    public/
    platform/
    workspace/
      inventory/
      pos/
      billing/
  layouts/
  components/
  composables/
  types/
routes/
database/migrations/
tests/Feature/
tests/Unit/
```
Use PSR-4 namespaces already supported by composer; database migrations in conventional locations. Keep scope boundaries in logic even if using conventional Controllers/Models/Services instead of moving folders. Use services/action classes where orchestration matters; don't blindly introduce repository and DTO layers.

## Request and access pipeline
Browser → Laravel route → session/auth & verified email as required → tenant resolver (for workspace) → subscription entitlement → permission/Policy and scope → Form Request validation → application service → DB transaction → Inertia render/redirect or JSON for purpose-specific APIs. Authorization must cover mutations, reads, direct requests, downloads and exports. On onboarding/billing routes use explicit entitlement exceptions; no expired access to business writes. Platform routes use independent platform permission, not tenant Owner role.

## Inertia + Vue
- Keep starter auth/pages/layouts/routes/helpers, error bag, session CSRF conventions; inspect actual installed APIs before adopting any version-specific patterns.
- Public layout, platform layout, workspace layout; use existing Tailwind/UI components, reusable DataTable, page headers, dialogs, forms, badges, empty/loading states.
- Inertia shared props minimal: sanitized user identity, active tenant identifier/name, scoped permissions/entitlements, flash. Never expose private entire models, provider hooks, secrets or cross-tenant records.
- Use server pagination/filters for data-heavy indexes. Vue local cart, scan input and quick search; fetch scoped product data and send IDs/qty/payment request at checkout. Backend decides authoritative prices/stock/tax; no client authority.
- State-changing requests use proper methods/CSRF; handle validation, errors, lock conflicts and replay result; disable submit while pending as usability only.
- Use typed props/types as available, a11y, responsive design and keyboard-friendly POS. No duplicate SPA router or global state for server authorization; no offline writes in MVP.
- Layout/nav shows modules and permitted actions, but route/controller/service independently enforces them.

## Cross-module contracts
Inventory: postStockMovements(tenant context, authorized warehouse, source document/line, direction, product, quantity, actor). All callers (manual inventory, POS, future procurement) pass validated context. Inventory validates product/warehouse scope, locks balances deterministically, posts append-only ledger and updates balance. Return successful movement references or domain error. Service joins caller transaction; never commits an independent transaction or uses queue for mandatory write.
Subscription: authorizeCapability(tenant, feature, operation) and reserve/checkLimit(tenant, resource type) with atomic creation limit enforcement. Policies separately check actor role and outlet. Public pricing reads currently sellable version only.
Audit/notifications: audit writes with critical mutation; do async non-critical work after commit (notifications, report export). Jobs carry tenant identifier, re-establish authorized context or signed system purpose, avoid ambient request state; handle retries idempotently.

## Critical flows
1. Checkout: validate shift/tenant/entitlement, idempotency and cart, lock shift and inventory rows, compute totals on server, create sale/items/payments, post stock, audit, commit, then render receipt.
2. Refund: validate original sale, quantities, eligibility, authorization, idempotency, lock sale/refund scope, post refund and applicable stock reversal; audit and commit.
3. Plan publish: lock plan, validate version/price/dependencies, set active publication atomically; invalidate public cache after commit.
4. Payment: verify provider, dedup, lock invoice/subscription, record valid final payment and period transition atomically. Never call external provider while holding long DB lock; reconcile timeout.

## Architecture practices
Single DB initially, relational constraints and transactions; Redis optional cache/queue, never authoritative inventory balance or access. Use UTC internals and tenant timezone display. Use one approved provider abstraction, no generic payment framework. Keep app deployable as one logical unit plus workers/scheduler. Audit version/path choices Phase 0, log decisions.
