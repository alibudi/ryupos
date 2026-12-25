# Development Status

Phase 2.1 core schema and Phase 2.2 tenant context foundation were implemented on 2026-12-24 and verified against MariaDB 10.11.13. Phase 2 platform and Phase 3 subscription migrations are now applied to `ryupos`; the full suite passes against isolated `ryupos_test`. Earlier connection failures came from the command sandbox and were resolved by running authorized local checks outside it.

| Phase | Status | Evidence | Next gate |
|---|---|---|---|
| 0 Audit/planning | PARTIAL | Stack and starter facts revalidated 2026-12-24; Git metadata remains unavailable, so tracked changes cannot be assessed. | Restore/provide valid Git metadata when repository review is needed |
| 1 SaaS foundation | PARTIAL | FND-01, FND-02 and FND-04 foundations are implemented. Onboarding/invitations, role administration, audit foundation and last-owner lifecycle are not implemented. | Continue only after owner review |
| 2.1 Core schema foundation | COMPLETE | Six additive migrations applied to `ryupos`; Phase 2.1 tests passed. No Phase 2.1 schema changes were made in Phase 2.2. | FND-03/FND-05 remain |
| 2.2 Tenant context & isolation | COMPLETE | Full Pest suite now passes 80 tests / 356 assertions on `ryupos_test` (MariaDB 10.11.13); tenant context, route isolation, switching and role union remain covered. | Owner review before starting the next approved phase |
| 2 Platform/plans/landing | COMPLETE | Platform migrations are applied to `ryupos`. Feature coverage verifies published pricing, platform access, plan dependency validation, version replacement/audit, and landing draft → publish → public display. Stale checkout reconfirmation is covered with Phase 3 checkout tests. Full suite 80/80 passed; typecheck/build and Phase 2/3 focused PHPStan passed. | Phase 3 billing acceptance remains separate |
| 3 Subscription/billing | PARTIAL | Six subscription/billing migrations are applied to `ryupos`; full Pest suite passes 84 tests / 376 assertions on `ryupos_test`. Coverage includes immutable invoice snapshots, idempotency, tenant billing scope, trial/grace/expiry, entitlements, Midtrans checkout/session reuse, signed webhook mapping, status reconciliation, and 15-day invoice reminder dedupe. | Configure Midtrans sandbox credentials and public webhook URL, verify a real sandbox transaction, configure mail transport, and finish downgrade over-limit resolution |
| 4 Inventory core | COMPLETE | INV-01..07, INV-10, INV-14..15 core: catalog CRUD/archive, CSV preview/results and import, outlet warehouse mapping and member assignment, fixed-precision atomic/idempotent stock ledger, stock card with running balance, low-stock thresholds, entitlement and branch authorization. All three inventory migrations, including `source_name`, are applied to `ryupos`. Focused Pest suite passes 16 tests / 101 assertions; typecheck and production frontend build pass. | Owner review; do not start Phase 5/6 until requested |
| 5 Inventory controls | UNVERIFIED | None | Phase 4 gate |
| 6 POS checkout | UNVERIFIED | None | Phase 5 gate |
| 7 POS controls/report | UNVERIFIED | None | Phase 6 gate |
| 8 Hardening/pilot | UNVERIFIED | None | Must requirements verified |
| 9 Release | UNVERIFIED | None | Owner authorization + release gate |

Phase 0 findings remain historical. For Phase 2.1, the MySQL connection reaches MariaDB 10.11.13. Database `ryupos` contains starter-kit and core schema tables; `ryupos_test` is separately configured for PHPUnit. This does not prove compatibility against MySQL 8.

2026-12-25 — Phase 2 Platform/plans/landing verification: MariaDB `ryupos` already had Phase 2 migrations in batch 2. `tests/Feature/PlatformPlansTest.php` passes 6 tests / 41 assertions on `ryupos_test`, including public pricing, permissions, plan version/audit, and landing draft/publish/public content. Full suite passes 75 tests / 339 assertions. Found and fixed a missing `display_name` in a plan test fixture and a missing `PlatformAuditEvent` import. Phase 2 status is COMPLETE for its scoped acceptance.

2026-12-25 — Phase 3 billing verification: previewed and applied four additive migrations for subscriptions, invoices, payments and webhook events to `ryupos` (batch 3). Fixed tenant invoice route scalar binding to read the named `invoiceNumber` route parameter. Added manual overdue-invoice reconciliation command with test-only provider coverage, atomic limit rejection coverage, and trial grace/out-of-order payment tests. `vendor/bin/pint`, `npm run types:check`, `npm run build`, migration status, and the full Pest suite pass (80 tests / 356 assertions). Focused Platform/Subscription PHPStan passes with 0 findings; full PHPStan has one test-only trait analysis warning. Provider and sandbox remain unselected; reminders are deferred until provider selection; downgrade over-limit resolution remains open. Phase 3 remains PARTIAL.

2026-12-25 — Phase 3 Midtrans/reminder slice: selected Midtrans integration uses Laravel HTTP client only. Added sandbox/production API selection, Basic Auth with Server Key, Signature Secret Key webhook verification, whole-IDR/currency validation, transaction status mapping, status API reconciliation, and invoice-scoped checkout session reuse. Added renewal due date at next period start and a daily 09:00 Asia/Jakarta reminder command with per-invoice queued tracking. The two additive migrations were previewed and applied to `ryupos` (batch 4). `tests/Feature/SubscriptionBillingTest.php` passes 14 tests / 66 assertions; full Pest suite passes 84 tests / 376 assertions; focused PHPStan and Pint pass; scheduler lists the reminder command. Real Midtrans sandbox E2E and reminder delivery are unverified because credentials, public webhook URL, queue worker, and mail transport are not configured. Phase 3 remains PARTIAL; downgrade over-limit handling is still open.

2026-12-25 — Phase 4 Inventory core completed: tenant-scoped catalog CRUD/archive, CSV preview with row errors and clean import, warehouse-to-branch and warehouse-to-member assignment, atomic/idempotent opening/receipt/issue documents, integer milliunit balances and immutable movements, low-stock thresholds and stock card with running balances. Additive migrations `2026_12_25_133633_create_inventory_core_tables`, `2026_12_25_141901_create_warehouse_user_assignments_table`, and `2026_12_25_143456_add_source_name_to_stock_documents_table` are applied to `ryupos`. Focused Pest tests pass 16/16 (101 assertions), including tenant/branch/member access, entitlement, import validation, rollback/idempotency and demo seed idempotency; `npm run types:check`, `npm run build`, and Pint pass. Phase 4 is COMPLETE for its scoped acceptance. The requested local demo tenant had not yet been seeded; the local account and data seeder is now implemented in the 2026-12-26 follow-up. Later phases have not started.

2026-12-26 — Local demo environment seeder: added a local/testing-only idempotent seeder for `alibudi068@gmail.com` as platform administrator and tenant owner, plus manager, warehouse staff and inventory-read-only cashier accounts, scoped memberships/roles, warehouse assignments and inventory demo data. Requires a private `DEMO_ACCOUNT_PASSWORD` of at least 12 characters; no credential is stored in source. Focused seeder + inventory suite passes 13/13 (107 assertions), including missing-password and production-environment rejection; Pint passes. A run against `ryupos` stopped at the password precondition before opening its transaction or writing any records. Set the local password and rerun the command.

## Per-slice evidence template
- Phase / slice / PRD IDs:
- Status (PLANNED/UNVERIFIED/IN_PROGRESS/PARTIAL/BLOCKED/COMPLETE):
- Date, commit/ref if available:
- Changed file paths:
- Verified acceptance criteria (evidence):
- Commands run + results (counts/error):
- Unrun / remaining checks:
- Security/limitations:
- Issue/decision IDs:
- Recommended next action:


2026-12-24 — Phase 2.1 preflight: BLOCKED before implementation. Owner explicitly deferred Git checks and selected MySQL 8.x. MySQL client reports MariaDB 10.11.13; `mysqladmin ping` cannot connect to the local socket; MySQL 8 server is not installed. Artisan resolves `pgsql`, and read-only `php artisan migrate:status` fails with `could not find driver`. PHPUnit remains SQLite in-memory. No application files or DB configuration changed.


2026-12-24 — Phase 2.1 implementation: six additive core schema migrations applied to `ryupos` after DDL preview. Dedicated test DB `ryupos_test` verified; targeted Pest suite passed (7 tests, 34 assertions); Pint passed. Runtime engine was MariaDB 10.11.13 using Laravel's MySQL connection. No Git operations performed.


2026-12-24 — Phase 2.2 complete: request-scoped context and path resolution, active membership/branch checks, tenant-aware query/write primitive, policies and permission gate implemented. Existing authentication and Phase 2.1 schema coverage remain green.
