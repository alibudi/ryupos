# Known Issues & Blockers

Audit findings below are verified only to the extent stated. No ERP implementation has been tested, and absence claims are based on the inspected current application tree.

| ID | Severity | Type | Description | Status / resolution |
|---|---|---|---|---|
| PLAN-001 | Medium | Audit limitation | `.git` is present as an empty directory; `git status`/`rev-parse` fail, so branch, commit and tracked pre-existing modifications are unknown. | OPEN; provide a usable checkout / Git metadata before change review |
| PLAN-002 | TBD | Decision | Subscription payment gateway/provider sandbox and credentials not selected. | OPEN; resolve before Phase 3 gate |
| PLAN-003 | TBD | Decision | Tax/discount/refund details, trial/grace/retention and exact pricing unconfirmed. | OPEN; decide before related slice |
| PLAN-004 | Medium | Database scope | Phase 2.2 tests and migrations target approved local MariaDB 10.11.13 through Laravel’s `mysql` driver. No compatibility claim is made for MySQL 8 or PostgreSQL. Production engine/operations are not yet specified. | OPEN for production planning; local Phase 2.2 is unblocked. See `docs/architecture/ENVIRONMENT_READINESS.md` |
| PLAN-005 | Medium | Prerequisite | Laravel Boost is configured in `.mcp.json` and `boost.json`, but no Boost MCP tool was available in this session. | OPEN; use Boost tools when exposed; manual read-only inspection completed for Phase 0 |
| PLAN-006 | Low | Architecture implementation note | `app/Core/Tenancy` and its policy/context support now exist. Other planned modules and `resources/js/modules` remain absent and should be introduced only when an approved slice needs them. | OPEN for future modules; no empty directories created |
| PLAN-007 | Low | Verification | Full Pest suite passed 60 tests / 255 assertions and Pint passed on MariaDB 10.11.13. Frontend build/typecheck and static analysis were not run; they are outside the backend-only Phase 2.2 scope. | OPEN; run relevant checks when frontend/static-analysis code changes |
| PLAN-008 | Low | Dependency decision | No ERP-specific dependency exists in inspected direct dependencies; current installed package set is documented. Any RBAC, tenancy, payment or Redis package requires justification and approval before adding. | OPEN; decide only when implementation needs are known |
| PLAN-009 | Medium | Repository baseline limitation | Git checks and metadata changes remain deferred by the owner. | OWNER-DEFERRED; no Git metadata initialization or modification performed |
| PLAN-010 | Medium | Foundation scope | Phase 2.2 provides context and access checks, but onboarding/invitations, role-management endpoints, audit persistence, platform authorization, and queued-job context wrappers are not implemented. | OUT OF SCOPE for Phase 2.2; cover in later foundation slices before depending on those workflows |

## Finding template
Issue ID / date / Critical-High-Medium-Low / requirement / affected path-line / reproduction and evidence / expected vs actual / root cause if known / mitigation or fix / verification command/result / status. Keep security findings private within authorized project; don't include secrets. Classify suspected vs verified. Close only once retested.


2026-12-24 Phase 2.1 preflight: Owner-approved MySQL 8 target is not locally ready. A MariaDB 10.11.13 server package is installed but its socket is unavailable; MySQL 8 is not installed. Artisan still reports `pgsql`, so `migrate:status` fails before DB access with missing driver. No environment/database mutations were made.


2026-12-24 Phase 2.1 implementation update: Laravel's MySQL connection reached MariaDB 10.11.13. The `ryupos` database received the reviewed additive core schema; `ryupos_test` is isolated and the targeted suite passed. MySQL 8-specific compatibility remains unverified.


2026-12-24 Phase 2.2 verification: no tenant isolation blocker remains in the tested HTTP/model foundation. Invitations, audit events, role-management workflows and tenant lifecycle controls are not implemented and remain future foundation work.

