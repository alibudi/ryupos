# Testing Strategy

## Environment
Use actual existing Pest/PHPUnit and frontend tooling discovered in Phase 0; verify test DB is isolated and synthetic before running migrations/tests. PostgreSQL integration required for DB constraints, concurrency, locking and transaction behavior. Fast SQLite tests (if existing) are supplementary; do not treat them as PostgreSQL proof. Payment adapter fake for deterministic unit/feature tests; provider sandbox integration before production. No production secrets/data/payments.

## Test layers
| Layer | Examples |
|---|---|
| Unit | money rounding, price totals, entitlement type/limits, periods/state transitions, stock delta/refundable qty |
| Laravel feature/integration | auth/invitation, tenant policy & scoping, plan publish, billing, products, stock docs/opname/transfer, checkout/refunds, reports |
| DB concurrency (actual PostgreSQL) | two separate connections/processes selling final unit, simultaneous limit creation, duplicate idempotency/payment webhook, transfer/shift transitions |
| Frontend | actual available lint/typecheck/build, key Vue cart behavior and form errors; component runner only if existing/approved |
| E2E smoke | register → verify → choose plan → sandbox pay → configure tenant → opening stock → POS sale → refund → report → expiry/renew; owner/admin navigation and mobile/desktop usability |
| Security/ops | cross-tenant matrix, webhook auth, dependency audit, export scope, file upload controls, backup/restore, local staging monitor |

## Required scenarios (map to PRD IDs)
- LAND/ADM: draft/unpublished hidden, admin publishes new price, existing invoice snapshot unchanged, unauthorized tenant denied, stale checkout reconfirmed.
- SUB: correct valid webhook once; reject invalid signature/references/mismatched amount and currency; duplicate/out-of-order and concurrent events; callback alone pending. Trial expiry, grace, cancellation effective, renew/upgrade at boundary, downgrade and excess resource handling, no data loss. Atomic tenant-scoped active user/outlet/warehouse limit, module dependency, read/export allowed on expiry but writes forbidden except narrow closure.
- INV: opening 20 + receipt 10 = 30; sale 3 = 27; return 1 = 28; approved opname 26 = adjustment -2. Ledger sum = balances. Rollback, duplicate posting, stale snapshot, adjustment permission, two-warehouse transfer dispatch vs receipt, over-limit and negative-stock policy; product archival history.
- POS: only active shift, product lookup scoped, checkout recalculates price, payment/totals correct, receipts unique, duplicate replay same result, mismatched payload rejected, failure rolls back sale/payment/movement. Concurrent final unit sale one success. Refund cumulative qty/amount caps, condition-based stock, manager approval, closed shift cannot sell, cash reconciliation and net sales/tax accuracy.
- Isolation: A vs B, same tenant wrong outlet, owner vs platform, context switching, revoked membership, cache & queue, scoped file/download/export. Verify backend with direct requests even if UI hides actions.

## Execution and evidence
Discover exact scripts from composer.json/package.json: likely php artisan test, npm build/typecheck/lint scripts if present; run only verified appropriate commands. Record command, test DB engine (never credentials), relevant test file, counts/result, build outcome, untaken checks, blockers and requirement IDs. No fake passing result. Do not silence a failing test to advance status.
Use independent real DB connections/process synchronization for concurrency; not sequential simulated requests as proof. Test data factories must use separate tenants and realistic relationships.

## Performance
Initial design target p95 checkout ≤2s on pilot load 20 concurrent cashiers, excluding external services; p95 stock posting ≤2s for 20-item docs at agreed pilot load. Use controlled staging/load environment, realistic tenant/stock data, avoid production. Record workload, environment, observed p95/p99 and error/lock rates. Not a measured guarantee.
