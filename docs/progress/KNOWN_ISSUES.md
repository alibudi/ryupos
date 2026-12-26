# Known Issues & Blockers

Audit findings below are verified only to the extent stated. No ERP implementation has been tested, and absence claims are based on the inspected current application tree.

| ID | Severity | Type | Description | Status / resolution |
|---|---|---|---|---|
| PLAN-001 | Medium | Audit limitation | `.git` is present as an empty directory; `git status`/`rev-parse` fail, so branch, commit and tracked pre-existing modifications are unknown. | OPEN; provide a usable checkout / Git metadata before change review |
| PLAN-002 | High | External dependency | Midtrans is selected and the sandbox adapter is implemented, but sandbox Server Key, Signature Secret Key, public webhook URL, and real transaction verification are not available yet. | OPEN; configure sandbox credentials and verify hosted checkout + webhook + status reconciliation before Phase 3 completion |
| PLAN-003 | TBD | Decision | Tax/discount/refund details, trial/grace/retention and exact pricing unconfirmed. | OPEN; decide before related slice |
| PLAN-004 | Medium | Database scope | Phase 2.2 tests and migrations target approved local MariaDB 10.11.13 through Laravel’s `mysql` driver. No compatibility claim is made for MySQL 8 or PostgreSQL. Production engine/operations are not yet specified. | OPEN for production planning; local Phase 2.2 is unblocked. See `docs/architecture/ENVIRONMENT_READINESS.md` |
| PLAN-005 | Medium | Prerequisite | Laravel Boost is configured in `.mcp.json` and `boost.json`, but no Boost MCP tool was available in this session. | OPEN; use Boost tools when exposed; manual read-only inspection completed for Phase 0 |
| PLAN-006 | Low | Architecture implementation note | `app/Core/Tenancy` and its policy/context support now exist. Other planned modules and `resources/js/modules` remain absent and should be introduced only when an approved slice needs them. | OPEN for future modules; no empty directories created |
| PLAN-007 | Low | Verification | Full Pest suite passes 80 tests / 356 assertions on MariaDB 10.11.13; Pint, frontend typecheck/build and focused platform/subscription PHPStan pass. | CLOSED for the verified Phase 2/3 scope |
| PLAN-008 | Low | Dependency decision | No ERP-specific dependency exists in inspected direct dependencies; current installed package set is documented. Any RBAC, tenancy, payment or Redis package requires justification and approval before adding. | OPEN; decide only when implementation needs are known |
| PLAN-009 | Medium | Repository baseline limitation | Git checks and metadata changes remain deferred by the owner. | OWNER-DEFERRED; no Git metadata initialization or modification performed |
| PLAN-010 | Medium | Foundation scope | Phase 2.2 provides context and access checks, but onboarding/invitations, role-management endpoints, audit persistence, platform authorization, and queued-job context wrappers are not implemented. | OUT OF SCOPE for Phase 2.2; cover in later foundation slices before depending on those workflows |
| PLAN-011 | High | Environment / verification | Default sandbox commands could not open a local TCP socket. The approved MariaDB 10.11.13 server was reachable when checks ran with local database access. Platform and subscription migrations are applied to `ryupos`; the isolated full Pest suite passes on `ryupos_test`. | RESOLVED 2026-12-25; earlier connection errors were sandbox restrictions, not a stopped database. |
| PLAN-012 | Medium | Phase 2 acceptance | Stale checkout reconfirmation was coupled to the Phase 3 checkout flow. | RESOLVED 2026-12-25; covered by `SubscriptionBillingTest.php` and full suite. |
| PLAN-013 | Medium | Production security | Platform administrator role is separate and CLI-provisioned, but production MFA enforcement and administrative access review are not implemented. | OPEN; enforce MFA and review access before production as required by the Platform PRD. |
| PLAN-014 | High | Phase 3 acceptance | Midtrans adapter, idempotent checkout session storage, signed webhook mapping, sandbox status reconciliation, and 15-day invoice reminder queuing are implemented and covered with fakes. Real sandbox verification, configured queue worker/mail delivery, and downgrade over-limit resolution remain incomplete. | OPEN; complete sandbox E2E and remaining SUB acceptance before Phase 3 completion or production billing. |
| PLAN-015 | High | Phase 3 verification | Subscription, invoice, payment and webhook migrations were previously pending. | RESOLVED 2026-12-25; four migrations applied to `ryupos`, and the full isolated Pest suite passes. |
| PLAN-016 | Low | Static analysis | Full PHPStan analysis reports one finding: `app/Concerns/BelongsToTenant.php` is used by a feature-test-only fixture, while the configured analysis paths exclude tests. Focused platform/subscription PHPStan reports 0 findings. | OPEN; include test-support analysis or document the scope in the PHPStan configuration when test static analysis is adopted. |
| PLAN-017 | Medium | Account and demo provisioning | The local/testing-only seeder creates `alibudi068@gmail.com` as a verified demo admin/owner and seeds tenant users/inventory, using a private `DEMO_ACCOUNT_PASSWORD`. | CLOSED 2026-12-26; local seeder completed successfully and usage is documented in `README.md`. Manual browser smoke remains unverified. |
| PLAN-018 | Medium | Inventory scope | Earlier Phase 4 gaps were CSV preview/results, per-user warehouse assignment and a running-balance stock card. | CLOSED 2026-12-25; implemented and covered by `InventoryStockPostingTest.php` (16 focused inventory tests pass) |
| PLAN-019 | Medium | Role navigation UX | Starter navigation did not distinguish platform administrator and tenant role/outlet permissions. | CLOSED 2026-12-26; `HandleInertiaRequests` shares permission-filtered platform/tenant navigation and role/outlet context. Platform and tenant navigation are covered in `PointOfSalesCheckoutTest.php`. |
| PLAN-020 | Medium | Phase 6 POS policy | PRD POS-03 required discount and tax calculations; policy was pending. | CLOSED 2026-12-26; DEC-023 records exclusive tax, 0% product default, owner configuration, fixed per-line IDR discount with owner/manager permission, and tax rounding/snapshot behavior. Checkout and permission tests pass. |
| PLAN-021 | High | Phase 6 concurrency target | Roadmap named concurrent MySQL final-stock checkout, while local engine is MariaDB 10.11.13. | CLOSED for the owner-approved MariaDB target 2026-12-26; `tests/Integration/PointOfSalesConcurrencyTest.php` forks two independent processes/connections and verifies one success, one rejection, one sale, and zero remaining stock. No MySQL 8 compatibility claim. |
| PLAN-022 | Low | Phase 7 optional scope | POS-11 customer master and customer transaction history are PRD Should requirements and were not included in the Phase 7 Must scope. | DEFERRED; consider with owner during later POS planning |

## Finding template
Issue ID / date / Critical-High-Medium-Low / requirement / affected path-line / reproduction and evidence / expected vs actual / root cause if known / mitigation or fix / verification command/result / status. Keep security findings private within authorized project; don't include secrets. Classify suspected vs verified. Close only once retested.


2026-12-24 Phase 2.1 preflight: Owner-approved MySQL 8 target is not locally ready. A MariaDB 10.11.13 server package is installed but its socket is unavailable; MySQL 8 is not installed. Artisan still reports `pgsql`, so `migrate:status` fails before DB access with missing driver. No environment/database mutations were made.


2026-12-24 Phase 2.1 implementation update: Laravel's MySQL connection reached MariaDB 10.11.13. The `ryupos` database received the reviewed additive core schema; `ryupos_test` is isolated and the targeted suite passed. MySQL 8-specific compatibility remains unverified.


2026-12-24 Phase 2.2 verification: no tenant isolation blocker remains in the tested HTTP/model foundation. Invitations, audit events, role-management workflows and tenant lifecycle controls are not implemented and remain future foundation work.

