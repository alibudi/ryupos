# SaaS Foundation Architecture Decision Register

**Phase:** 1.2 architecture decision finalization  
**Status:** Decision register for owner review; only high-level items below are approved  
**Date:** 2026-12-24

This register complements the project-wide chronological log in `docs/progress/DECISIONS.md`. It does not authorize code, schema, dependency or environment changes. Detailed schema, route flow, security controls and implementation sequence are in `SAAS_FOUNDATION_DESIGN.md`.

| ID / topic | Proposed decision and rationale | Alternatives and trade-offs | Status | Owner approval | Reversibility | Affected modules |
|---|---|---|---|---|---|---|
| ADR-001 Modular monolith | Keep one Laravel application with explicit Core and business-module boundaries. Fits starter conventions and MVP operations. | Microservices add deployment/consistency overhead; flat app folders risk weak boundaries. | **Approved** direction | Approved | Medium; extraction is possible but costly | All |
| ADR-002 Tenant storage | Shared database/shared schema, tenant-owned rows carry tenant key, enforce tenant-aware constraints. | Database/schema per tenant adds provisioning and operations burden; no evidence requires it. | **Approved** direction | Approved | Low/medium after tenant data grows | Core, all modules |
| ADR-003 Tenant identifier | Use path-based `/app/{tenant:slug}` for MVP; slug selects, active membership authorizes. | Subdomains/custom domains add DNS/TLS/proxy/verification complexity; session-only context is hidden and stale-prone. | **Approved** | Owner supplied path route direction, 2026-12-24 | Medium; host alias can be added later | Core/Tenancy, routes, frontend |
| ADR-004 Branch context | Include branch code/slug in branch-scoped operational URLs; tenant-wide settings omit it. Resolve under tenant and enforce an active branch-role assignment. | Session-only branch is less visible and creates multi-tab/stale-context risk. | **Approved** | Owner supplied path route direction, 2026-12-24 | Medium | Organization, Inventory, POS |
| ADR-005 User and membership | Keep global Fortify users; use unique tenant memberships; one user may belong to many tenants. Never use `users.tenant_id` as authority. | One user row per tenant duplicates identity and complicates sign-in/recovery. | **Approved** direction | Approved | Low once records are created; intended foundation | Tenancy, auth integration |
| ADR-006 Authorization primitives | Use Laravel policies, gates, Form Requests and explicit membership checks; no third-party RBAC package in Phase 1. | A package may offer UI and role management but adds dependency/version and branch-scope integration cost. | **Approved** direction | Approved | High; a package could be added later behind stable policy boundary | Core/Authorization, all modules |
| ADR-007 Scoped roles | Allow multiple role assignments at a tenant or branch scope; effective permissions are the union from all active assigned roles. Branch permissions require the active branch and active assignment at that branch. | Single-role assignment is simpler but conflicts with Phase 2.1 schema/test support for multiple roles; union semantics are explicit and testable. | **Approved and implemented** | Owner selected union semantics during Phase 2.2, 2026-12-24 | Medium; role administration can later constrain assignments only with a new decision | Authorization, all modules |
| ADR-008 Branch access | Derive ordinary branch access from the active branch-role assignment; do not maintain a second membership-to-branch grant. Cross-branch actions require explicit tenant-scope permission and scoped queries. | A separate grant table duplicates the role assignment access edge; broad all-branch permission must be carefully constrained. | **Recommended design; details pending** | Approve cross-branch permission semantics | Medium | Organization, Inventory, POS |
| ADR-009 Isolation enforcement | Combine context resolution, explicit tenant/branch query predicates, policies, tenant-aware binding, composite keys/FKs and scoped files/jobs/cache. A global scope is defense in depth only. | Global scope alone is easier but can be bypassed by raw queries, relationships and jobs. | **Approved** direction; concrete schema proposed | Direction approved; review details | Low once data model exists | Core, all tenant modules |
| ADR-010 Database engine | MariaDB 10.11.13 is the approved local development and test engine. Laravel uses its `mysql` driver. Do not switch to MySQL 8 or PostgreSQL. | Other database engines require an explicit owner decision and separate verification. | **Approved and verified locally** | Owner decision in Phase 2.2 prompt, 2026-12-24 | Medium before production data | Database, all modules |
| ADR-011 Audit logging | Keep security/business audit distinct from application error logs; append-only application behavior, allowlisted snapshots, scoped reads. 24-month online retention is a proposal. | External audit package is unnecessary now; logs-only lack authoritative transactional history. | **Proposed** | Approve retention, IP/UA handling and privileged DB threat | Medium; retention/history is hard to change once live | Core/Support, Platform, all modules |
| ADR-012 Subscription boundary | Subscription service owns entitlement/limits separately from identity, membership and permissions; coarse middleware plus critical service checks later. Do not add placeholder billing code now. | Single generic role check conflates subscription with permission; direct UI checks are bypassable. | **Approved** boundary; enforcement details deferred | Approve service API in billing phase | Medium | Subscription and consuming modules |
| ADR-013 Repository/Git handling | Do not initialize or modify Git metadata. Git checks are deferred; implementation may proceed within explicit phase scope. | New history would not recover the prior repository baseline. | **Owner-deferred; not an implementation blocker for this phase** | Owner Phase 2.2 prompt | Medium | Whole repository |

## Open owner decisions

1. Define stable permission codes, cross-branch permission behavior and role-administration safeguards. Active-role union semantics are approved and implemented.
2. Confirm branch deactivation behavior, last-owner invariant, tenant/membership/invitation lifecycle transitions and invitation validity.
3. Define production database and backup/restore requirements separately; local development and test are approved on MariaDB 10.11.13.
4. Approve audit retention proposal (24 months), selected security event IP/user-agent fields, and audit access/hold/purge policy.
5. Git inspection and metadata changes remain deferred; do not initialize or modify Git metadata.

## Roadmap note

The canonical roadmap places subscription/billing in Phase 3 and POS checkout in Phase 6. Foundation technical slices should remain nested in Phase 1; do not introduce a conflicting “Phase 2.1” label unless the owner explicitly revises the roadmap.


## Phase 2.2 outcome

Path tenant/branch routes, request-scoped context, active membership/branch checks, tenant-aware model protection and first-party permission evaluation are implemented. The full Pest suite passed 60 tests / 255 assertions on the isolated MariaDB test database. No migration, dependency or Git metadata change was made in Phase 2.2.
