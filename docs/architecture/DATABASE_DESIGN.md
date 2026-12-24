# Database Design — Conceptual Schema

MariaDB 10.11.13 is the owner-approved local development/test engine and is accessed through Laravel’s `mysql` driver. The schema described here remains conceptual; inspect actual migrations before proposing schema changes. Not executable SQL and not a reason to create all tables before required phase. Adopt existing user/auth schema and naming if compatible. IDs may use starter convention (bigint/UUID/ULID); do not introduce redundant ID strategy without reason.

## Standards
- tenant_id NOT NULL for tenant private data; tenant-aware unique keys and composite foreign keys where referencing tenant-owned data (parent unique tenant_id + id). Scope queries and validate data even with DB constraints.
- Stable status enum/check constraints where practical; nullable meaning explicit. Soft archive masters with history; financial/movement history immutable after posting. Delete only appropriate draft data with policy.
- Money IDR integer minor unit (= rupiah) or fixed decimal where required; quantity decimal, no float. Define exact rounding, tax and discount before coding. Snapshot sale/invoice item names, pricing, unit, quantity, tax/discount and totals.
- Period boundaries and timestamps stored UTC, tenant timezone for UI/business dates. Unique document numbers per tenant with concurrency-safe allocation (sequence/locked counter); never MAX+1.
- Index hot tenant filters: tenant_id, status, date, location, document/reference. Validate with real query plans before optimization.

## Entities (primary keys and timestamps implied)
### Core
| Table | Key attributes/constraints |
|---|---|
| users | existing starter user, verified email, auth controls |
| tenants | unique slug, status, name, timezone, currency, owner via membership |
| tenant_memberships | tenant_id, user_id, status, unique(tenant,user) |
| roles, permissions, membership_roles | scope platform vs tenant, explicit assignment; reuse compatible approved RBAC design |
| invitations | tenant_id, email, role grants, token hash, expiry, used_at |
| outlets, warehouses | tenant_id, code, name, status; unique(tenant,code) |
| outlet_warehouses | tenant_id, outlet_id, warehouse_id, default POS warehouse; enforce exactly one configured default for active POS outlet |
| membership_location_grants | tenant membership, authorized outlet/gudang |
| audit_logs | actor, tenant_id nullable for platform operations only, action, safe before/after, target ref, request correlation, time |

### Platform and subscription
| Table | Key attributes/constraints |
|---|---|
| modules, features | unique code, typed feature value, dependency, registry state |
| plans | stable code/slug, publication pointer/status |
| plan_versions | plan_id + version unique, draft/published status, display info, immutable published snapshot |
| plan_prices | version_id, interval, currency IDR, amount; unique(version,interval) |
| plan_entitlements | version_id, module/feature, typed enabled/limit value; unique(version,feature) |
| landing_page_settings | authorized draft/published configuration/version |
| subscriptions | tenant_id, version_id, interval, period start/end, effective status, entitlement/price snapshot, cancel/next change flags; one effective subscription for tenant |
| invoices | tenant_id, subscription_id, unique invoice reference, period, version snapshot, amount/currency, status, due/paid, provider reference |
| subscription_payments | tenant_id, invoice_id, provider, unique provider transaction/ref, amount/currency/status; no card data |
| payment_webhook_events | provider + event key unique, safe metadata/status, invoice/tenant only after verified mapping, attempts |
| subscription_changes | tenant_id, requested plan/version, effective date, selected active resources, reason/status |

Use plan version child tables plus immutable invoice/subscription snapshots to protect terms. One plan version publish transaction; renewal invoice unique per intended tenant/subscription/period with controlled retry. For provider-specific ids uniqueness should include provider account/environment as appropriate.

### Catalog and Inventory
| Table | Key attributes/constraints |
|---|---|
| product_categories, units | tenant_id, name/code |
| products | tenant_id, SKU unique per tenant, barcode optional unique per tenant, category/unit, name, quantity precision, selling/reference buy price, status |
| inventory_thresholds | tenant_id, warehouse_id, product_id, min qty; unique tenant+warehouse+product |
| inventory_balances | tenant_id, warehouse_id, product_id, quantity, version; unique tenant+warehouse+product |
| inventory_movements | tenant_id, warehouse_id, product_id, signed qty, type, ref_type/id/line, posting_at, actor, reason, reversal reference; unique source/action establishes idempotency |
| stock_documents & items | tenant_id, warehouse, kind(opening/receipt/issue/adjustment), status, number, actor, approval, qty/reference |
| stock_opnames & items | tenant_id, warehouse, snapshot timestamp/balance version, counted qty/variance, approval/post status |
| stock_transfers & items | tenant_id, from/to warehouse, status, dispatched/received time, qty, refs |

Inventory balances match summed ledger; lock initialized row in transaction. Ensure newly initialized balance upsert unique-safe; lock multi-product rows in stable order, bound deadlock retry, no negative stock by default. Reversals cannot bypass negative/authorization rules. In-transit qty separately derived from dispatched minus received; not sellable.

### POS
| Table | Key attributes/constraints |
|---|---|
| pos_registers | tenant_id,outlet_id,warehouse_id/default mapping, code, active |
| pos_shifts | tenant_id,register_id,cashier_id,opening_cash,expected/actual closing, state; one open shift per register (partial unique index or equivalent) |
| sales | tenant_id, outlet, warehouse, shift, cashier, external/request idempotency key, document no, totals and status |
| sale_items | tenant_id,sale_id,product_id,name/SKU snapshot,quantity,unit price,discount,tax,line total |
| sale_payments | tenant_id,sale_id,method,amount,tender/change where cash, safe reference |
| sale_returns & items | tenant_id,sale_id,original line, qty/refund amount, item condition, authorized actor, reason, idempotency key |
| cash_movements | tenant_id,shift_id,kind,amount,reason,actor |
| customers | optional simple tenant-scoped customer master (Should) |

## Atomicity and locking
A single MariaDB/InnoDB transaction for sale/payments/inventory balance and movements/audit. Validate shift and entitlement on server; lock needed records and consistent lock ordering; request token uniqueness with same payload returns prior result, different payload rejects. Refund locks original sale/refundable quantities and appropriate stock balance. Manual stock doc and transfer transitions are idempotent. Prevent count/limit races by locking tenant/subscription or purpose-specific usage record at create/activation.
Do not use SQLite to claim MariaDB foreign-key, locking, or constraint behavior verified. Add indexes and migrate incrementally; test migration and safe rollback on disposable database, not production.


## Phase 2.1/2.2 actual schema note

The current core schema is defined by the six migrations under `database/migrations/2026_12_24_13150*.php`: `tenants`, `branches`, `tenant_memberships`, `permissions`, `tenant_roles`, `tenant_role_permissions`, `tenant_role_assignments`, and `branch_role_assignments`. Phase 2.2 added no migration. Integration verification ran against MariaDB 10.11.13 only.
