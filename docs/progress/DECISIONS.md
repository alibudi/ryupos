# Decision Log

Record new decisions with ID, date, owner approval, alternatives, rationale, impact and affected docs. Baseline preferences below are design assumptions unless owner explicitly requested.

| ID | Decision | Status / source |
|---|---|---|
| DEC-001 | Laravel Starter Kit Vue + Inertia; preserve installed stack/UI. No Livewire. | User requested |
| DEC-002 | Modular monolith, shared DB tenant-scoped with PostgreSQL target. | Proposed baseline; verify repo |
| DEC-003 | Fixed plan initially; versioned plans, pricing & entitlement snapshots; add-ons later. | Proposed PRD baseline |
| DEC-004 | Starter Rp100.000 and Business Rp249.000 example only. | Proposed, not validated |
| DEC-005 | Inventory owns atomic posting, POS uses synchronous service in same transaction. | Proposed required invariant |
| DEC-006 | One gateway for subscription; POS non-cash manual. | Proposed baseline; provider TBD |
| DEC-007 | Trial/active/grace state and expiry read/export + narrow authorized close-open-work exception. | Proposed clarification; confirm owner preference |
| DEC-008 | Redis recommended for production; exact packages, versions, commands determined by Phase 0. | Proposed baseline |
| DEC-009 | Existing Laravel Fortify authentication and starter UI are retained as the implementation baseline; no duplicate authentication system or replacement UI is indicated by the audit. | Audit finding; 2026-12-24; implementation approval still required per phase |
| DEC-010 | Current checkout has no verified Git metadata; tracked status/branch/commit cannot be used as change baseline. | Audit finding; 2026-12-24; unresolved environment limitation |
| DEC-011 | Preserve the Laravel 13/Vue 3/Inertia v3/TypeScript/Tailwind v4 starter; target modular monolith, PostgreSQL, shared-schema tenancy and native Laravel authorization. No third-party RBAC package in Phase 1. | Owner-approved direction pasted 2026-12-24; implementation not authorized by this design approval |
| DEC-012 | MVP tenant is one company/workspace security boundary with multiple branches/outlets; no separate companies table is proposed. | Matches approved direction and existing PRD; a multi-company tenant requires a future explicit product decision |
| DEC-013 | Path tenant identification and branch-in-path for branch-scoped operations are approved MVP routes; tenant slug is selector only. | Owner-approved direction, 2026-12-24; implementation not started |
| DEC-014 | PostgreSQL 18 is the approved production/integration target. Local Artisan reports `pgsql`, but PHP `pdo_pgsql` is absent, installed PG16 cluster is down, no response on local socket, and current apt sources have no PG18 candidate. | Owner-approved target, 2026-12-24; environment is blocked; see `ENVIRONMENT_READINESS.md` |
| DEC-015 | Membership authorization must support different branch roles for the same user across branches. Proposed MVP cardinality is one tenant role per membership and one branch role per membership/branch pair; no separate branch grant table. | Owner-approved requirement, 2026-12-24; cardinality and permission matrix still need approval |

## Open decisions
- Brand/domain, gateway/provider credentials and official integration details, runtime/package compatibility.
- Role cardinality (recommended: one tenant role per membership and one branch role per membership/branch), permission codes, cross-branch semantics and lifecycle transitions. Path routes and first-party authorization are approved.
- Production host, storage, Redis/worker and backup/restore RPO/RTO.
- Display tax rules/rounding, discounts and refund policy, receipt format.
- Trial duration, grace, yearly price, retention, support access and tenant closure policy.
- Final plan pricing/limits, operational metrics, pilot load targets and scope of Should items.
- Apply the owner-approved targets `app/Core/{Tenancy,Organization,Authorization,Support}`, `app/Modules/{Platform,Subscription,Inventory,PointOfSales}`, and `resources/js/modules/{platform,subscription,inventory,point-of-sales}` incrementally; no empty directories or implementations are implied.
- PostgreSQL 18 is approved. Provide an isolated development/integration test environment, `pdo_pgsql`, and explicit DB configuration approval. Current Artisan config reports `pgsql` but is not connectable based on local evidence; `.env.example`/tests use SQLite. Do not change current configuration during design.
- Confirm whether Boost MCP tools should be made available in the working session; project configuration exists but tools were not exposed here.
- Finalize tenant and branch role cardinality, permission codes, cross-branch semantics, last-owner/invitation rules before implementing authorization. Owner approved first-party Laravel authorization and no third-party RBAC package in Phase 1.
- Restore/provide valid Git metadata or identify an authorized backup recovery path before any application source, migration, dependency or configuration change; current checkout is not reviewable as a Git working tree.
- Review remaining details in `docs/architecture/SAAS_FOUNDATION_DECISIONS.md`; path/branch route direction, PostgreSQL 18 target and need for distinct per-branch roles are approved. Role cardinality, status transitions, audit policy and environment provisioning remain gates.

Do not reinterpret proposed decisions as completed features.
