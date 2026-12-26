# Decision Log

Record new decisions with ID, date, owner approval, alternatives, rationale, impact and affected docs. Baseline preferences below are design assumptions unless owner explicitly requested.

| ID | Decision | Status / source |
|---|---|---|
| DEC-001 | Laravel Starter Kit Vue + Inertia; preserve installed stack/UI. No Livewire. | User requested |
| DEC-002 | Modular monolith, shared DB tenant-scoped; database target was later changed by owner to MariaDB 10.11.13 via Laravel’s `mysql` driver (DEC-016). | Proposed baseline; verify repo |
| DEC-003 | Fixed plan initially; versioned plans, pricing & entitlement snapshots; add-ons later. | Proposed PRD baseline |
| DEC-004 | Starter Rp100.000 and Business Rp249.000 example only. | Proposed, not validated |
| DEC-005 | Inventory owns atomic posting, POS uses synchronous service in same transaction. | Proposed required invariant |
| DEC-006 | One gateway for subscription; POS non-cash manual. | Proposed baseline; provider TBD |
| DEC-007 | Trial/active/grace state and expiry read/export + narrow authorized close-open-work exception. | Proposed clarification; confirm owner preference |
| DEC-008 | Redis recommended for production; exact packages, versions, commands determined by Phase 0. | Proposed baseline |
| DEC-009 | Existing Laravel Fortify authentication and starter UI are retained as the implementation baseline; no duplicate authentication system or replacement UI is indicated by the audit. | Audit finding; 2026-12-24; implementation approval still required per phase |
| DEC-010 | Current checkout has no verified Git metadata; tracked status/branch/commit cannot be used as change baseline. | Audit finding; 2026-12-24; unresolved environment limitation |
| DEC-011 | Preserve the Laravel 13/Vue 3/Inertia v3/TypeScript/Tailwind v4 starter; target modular monolith, MariaDB 10.11.13 for local development, shared-schema tenancy and native Laravel authorization. No third-party RBAC package in Phase 1. | Owner-approved direction; Phase 2.1/2.2 implementation is owner-authorized and verified on MariaDB |
| DEC-012 | MVP tenant is one company/workspace security boundary with multiple branches/outlets; no separate companies table is proposed. | Matches approved direction and existing PRD; a multi-company tenant requires a future explicit product decision |
| DEC-013 | Path tenant identification and branch-in-path for branch-scoped operations are approved MVP routes; tenant slug is selector only. | Owner-approved and implemented in Phase 2.2; access is revalidated against active membership/branch role on each request. |
| DEC-014 | PostgreSQL 18 was the approved target during Phase 1.2. | SUPERSEDED by DEC-016, 2026-12-24 |
| DEC-015 | Membership authorization supports different branch roles for the same user across branches; no separate branch grant table. Multiple active roles at a scope union their permissions. | Branch-specific access owner-approved 2026-12-24; union semantics approved during Phase 2.2 and implemented. Permission codes and cross-branch operations remain open. |
| DEC-016 | MariaDB 10.11.13 is the approved local development and test engine; Laravel uses its `mysql` driver. Do not install/switch to MySQL 8 or PostgreSQL for this work. | Owner decision in Phase 2.2 prompt, 2026-12-24. `ryupos` and isolated `ryupos_test` are the configured databases. |
| DEC-017 | At each role scope, permissions are the union of permissions from all active assigned roles. Branch-scoped permissions require the active branch and an active role assignment for that branch. | Owner selected union semantics during Phase 2.2, 2026-12-24; implemented in `TenantContext::allowsPermission()`. |
| DEC-018 | Platform administrator authorization uses a dedicated `platform_administrators` assignment, independent of tenant membership/roles. Initial grants and revocations use the `platform:administrator` Artisan command for verified existing users; production MFA remains required by the PRD. | Implemented in Phase 2.1 slice, 2026-12-25; implementation choice recorded for owner review. |
| DEC-019 | Midtrans is the subscription gateway. Use the Laravel HTTP client, sandbox by default, separate Server Key and Signature Secret Key environment settings, signed webhook verification, and status API reconciliation. No gateway package is added. | Owner direction, 2026-12-25; adapter implemented, sandbox credentials and end-to-end verification remain pending. |
| DEC-020 | Invoice reminders are queued around 15 days before the due date. Renewal invoice due date is the next period start; reminder delivery is tracked once per invoice and scheduled daily at 09:00 Asia/Jakarta. | Owner direction, 2026-12-25; implementation added, queue worker and mail transport delivery remain environment-dependent. |
| DEC-021 | Platform administrator login continues to use the starter kit's email-based authentication and verified email requirement. | Owner selected `alibudi068@gmail.com`. The local/testing-only demo seeder can create and verify this demo identity using an environment-provided password; it has not been run against `ryupos`. |
| DEC-022 | Phase 4 Inventory Core uses the existing modular conventions: `app/Models/Modules/Inventory/Models`, `app/Modules/Inventory/{Actions,Services,Enums}`, `app/Http/{Controllers,Requests}/Modules/Inventory`, additive migrations, and `resources/js/pages/inventory`. | Owner approved this structure on 2026-12-25 before implementation. |
| DEC-023 | POS prices are exclusive of tax. Each product has an integer basis-point tax rate, defaults to 0%, and may be configured by an authorized owner. Fixed-amount discounts apply per sale item and require owner/manager permission. Tax is calculated on the discounted line amount, rounded half-up to whole IDR, and the applied rate and amounts are snapshotted. | Owner decisions on 2026-12-26; implemented and covered by checkout tests. |
| DEC-024 | A POS return refunds through the sale's original payment method. Cash refunds reduce the active register shift's expected cash and create a cash movement. Non-cash refunds require manual confirmation and a refund reference, and do not change shift cash. Return amounts reverse the original per-item subtotal, discount and tax proportionally, with the final returned quantity receiving any rounding remainder. | Owner decision on 2026-12-26; implemented and covered by return/report tests. |
| DEC-025 | Tenant dashboards require branch-scoped `dashboard.read`; billing navigation and dashboard data require tenant-scoped `subscription.billing.manage`. The global dashboard lists only active branch assignments whose active role grants `dashboard.read`. In an active tenant context, tenant navigation is shown first and platform navigation is additionally available to assigned platform administrators. | Implemented 2026-12-26; migration and full-suite coverage verified. |

## Open decisions
- Brand/domain, Midtrans sandbox credentials and live merchant readiness, runtime/package compatibility.
- Platform account identity is email-based. `alibudi068@gmail.com` is the owner-selected address; only the guarded local demo seeder can create this identity for demo use, and no password is stored in source.
- Stable permission catalog, cross-branch permission semantics, last-owner rule and membership/tenant lifecycle transitions remain open. Path routes and multi-role union semantics are approved.
- Production host, storage, Redis/worker and backup/restore RPO/RTO.
- Final receipt format beyond the current browser-printable POS receipt.
- Trial duration, grace, yearly price, retention, support access and tenant closure policy.
- Final plan pricing/limits, operational metrics, pilot load targets and scope of Should items.
- Apply the owner-approved targets `app/Core/{Tenancy,Organization,Authorization,Support}`, `app/Modules/{Platform,Subscription,Inventory,PointOfSales}`, and `resources/js/modules/{platform,subscription,inventory,point-of-sales}` incrementally; no empty directories or implementations are implied.
- Owner approved MariaDB 10.11.13 as the local development/test engine, accessed through Laravel’s `mysql` driver; do not treat it as MySQL 8 or change engines.
- Confirm whether Boost MCP tools should be made available in the working session; project configuration exists but tools were not exposed here.
- Finalize stable permission codes, cross-branch semantics, last-owner and invitation rules before their respective workflows. Active-role union semantics are approved and implemented; authorization foundation uses first-party Laravel APIs.
- Git integration and baseline checks are deferred by owner for Phase 2.1; no Git initialization or metadata changes are authorized.
- Review remaining details in `docs/architecture/SAAS_FOUNDATION_DECISIONS.md`; path/branch route direction and need for distinct per-branch roles are approved. PostgreSQL 18 was superseded by DEC-016. MariaDB 10.11.13 is the approved local engine; no other engine compatibility is claimed.

Do not reinterpret proposed decisions as completed features.

- The local runtime is MariaDB 10.11.13 through Laravel’s MySQL connection. Earlier claims that MariaDB was unavailable and Artisan used PostgreSQL are historical and superseded by the Phase 2.1 implementation update.

- Verify schema behavior against the eventual production server/version; current successful migrations and tests used MariaDB 10.11.13.

- Phase 2.2 implemented tenant context, route-level resolution, branch assignment checks and permission evaluation. It did not implement role-management endpoints, invitations, audit persistence or platform administration.
