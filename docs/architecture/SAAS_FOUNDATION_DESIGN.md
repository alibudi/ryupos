# SaaS Foundation Technical Design Proposal

**Phase:** 1 — SaaS Foundation design, with Phase 2.1/2.2 implementation updates  
**Status:** Phase 2.1 schema and Phase 2.2 context/authorization foundation implemented; remaining proposal sections describe future work  
**Date:** 2026-12-24

This document began as a technical design proposal. Its Phase 2.1/2.2 implementation record below supersedes historical statements about implemented status. Remaining sections are architectural proposals, not claims of completed onboarding, role administration, audit, subscription or ERP features. It is not an executable schema or migration plan. **Owner decision updates:** MariaDB 10.11.13 is the approved local development/test engine through Laravel’s `mysql` driver; Git checks and metadata changes remain deferred. Phase 2.1 schema and Phase 2.2 tenant context are implemented. Earlier PostgreSQL/MySQL 8 environment notes below are historical and superseded where they conflict with this update.

## 1. Evidence, direction and boundaries

### Verified repository facts

- The audited starter is Laravel 13 with Laravel Fortify, Vue 3, Inertia, TypeScript and Tailwind CSS 4. Fortify provides the existing user authentication and email verification foundation; retain it.
- At the Phase 0 audit, `User` was the only business model and no tenant authorization existed. Phase 2.1/2.2 implementation updates are recorded below.
- Laravel uses the streamlined bootstrap structure: middleware registration belongs in `bootstrap/app.php`; providers are listed in `bootstrap/providers.php`. Existing HTTP code is under `app/Http`; the existing `User` remains under `app/Models`.
- Existing migrations use Laravel Schema Builder conventions and `$table->id()`; the passkey table has a user FK with cascade-on-delete and a JSON credential column, while sessions have a nullable indexed user ID. Preserve these starter migrations; any future user deletion/anonymization design must account for their existing behavior and avoid cascading tenant/business history.
- Local Artisan configuration reported MySQL during Phase 0. PostgreSQL is the approved architectural target for production, not evidence that PostgreSQL is configured. No schema or database was inspected.
- Read-only PostgreSQL preflight found `psql` 16.10 and `pg_isready`; the local server check returned no response, no `postgres`/`pg_ctl` executable was on PATH, and PHP has `pdo_mysql` but no `pdo_pgsql`/`pgsql` extension. No PostgreSQL connection or database query was attempted.
- The Phase 1.2 recheck found Linux Mint 22.2 (Ubuntu 24.04 base), installed PostgreSQL 16.10 server/client packages with cluster `16/main` down, `psql` 16.10, no response from `pg_isready`, and PHP 8.3 CLI with only PDO MySQL loaded. Artisan now reports the configured default as `pgsql`; no connection was attempted. `.env` was not read, so the source of this config change is unknown.
- Existing project documentation describes a tenant as one company with multiple outlets/warehouses and explicitly requires backend authorization, tenant-scoped data, no tenant ID trust from browser input, and separate platform administration.
- Revalidation on 2026-12-24 confirmed Laravel 13.49.0, PHP 8.3.37, Vue 3.5.48, Inertia Laravel 3.8.0 / Vue adapter 3.12.0, TypeScript 5.9.3, Tailwind 4.3.5, Fortify 1.45.0, Wayfinder 0.1.23, Pest 4.7.8 and Pint 1.33.0.
- The approved project direction confirms Laravel 13, Vue/Inertia v3, TypeScript, Tailwind v4, Fortify, Wayfinder, Pest, Pint, Boost, modular monolith and shared-schema tenancy. The database direction was later superseded by the owner: MariaDB 10.11.13 is the approved local engine via Laravel’s `mysql` driver.

### Approved direction and remaining design approvals

- **Approved direction:** a tenant is the SaaS account, company and security/subscription boundary. A tenant has multiple branches/outlets. The Phase 0 PRDs define one tenant as one company, so the MVP does not need a separate `companies` table. A later multi-legal-entity feature would need an explicit product decision and schema change.
- **Approved direction:** use native Laravel policies/gates, Form Requests and membership-based authorization; do not add a third-party RBAC package in Phase 1.
- **Approved direction:** path-based tenant routes and explicit branch routes for branch-scoped operations. The supplied path convention is the intended route shape.
- **Approved requirement:** a member may hold different branch roles at different branches. The role-assignment mechanism below has been revised accordingly.
- **Recommended details still pending:** final permission codes, whether a role assignment permits multiple roles at one scope, exact lifecycle states, and audit retention/access policy.
- **Approved target:** PostgreSQL 18. Its environment is not installed/configured and must be prepared separately.

Out of scope: subscription and entitlement state machines, product/inventory/POS entities, accounting, provisioning UI, implementation details for a payment provider, and production deployment. Subscription remains a separate authorization check from membership permissions. Accounting is omitted: it is outside the MVP and the master plan says not to scaffold empty future modules.

## 2. Refined directory proposal

Keep the Laravel starter's existing folders and files in place. Do not move `User`, existing Fortify actions/providers, or current controllers. New namespaces are proposed and require approval under the root project rules.

```text
app/
  Core/
    Tenancy/          # TenantContext, context resolver and membership lookups
    Organization/     # Company and branch domain actions/policies
    Authorization/    # Permission catalog and authorization helpers
    Support/          # Only small shared domain support justified by real use
  Http/               # Existing Laravel controllers, requests and middleware
  Models/             # Existing User and any simple Laravel-wide models
  Actions/            # Existing Fortify actions stay here
  Providers/          # Existing application and Fortify providers
  Modules/
    Platform/          # Platform administration only; separate access context
    Subscription/      # Later phase; separate entitlement checks
    Inventory/         # Later phase
    PointOfSales/      # Later phase

resources/js/
  modules/
    platform/
    subscription/
    inventory/
    point-of-sales/
  shared/             # Only cross-module UI/types/helpers after a real shared need
```

This is an approved architectural target, not a request to create empty directories. Introduce only the minimum directory needed for an approved slice. Keep Eloquent models in `app/Models` and controllers/requests/middleware in `app/Http` unless a concrete convention-based reason supports another location. Do not move existing files or create duplicate architecture. Vue module pages/components may be added under `resources/js/modules/{domain}` when the corresponding UI slice begins; keep current starter layouts/components in place and use `resources/js/shared` only for proven cross-module application code, not to duplicate `resources/js/components`. Do not create `Modules/Accounting` for this MVP.

## 3. Entity relationship proposal

```mermaid
erDiagram
    USERS ||--o{ TENANT_MEMBERSHIPS : joins
    TENANTS ||--o{ TENANT_MEMBERSHIPS : has
    TENANTS ||--o{ BRANCHES : scopes
    TENANTS ||--o{ TENANT_ROLES : owns
    TENANT_ROLES ||--o{ TENANT_ROLE_PERMISSIONS : grants
    PERMISSIONS ||--o{ TENANT_ROLE_PERMISSIONS : defines
    TENANT_MEMBERSHIPS ||--o{ TENANT_ROLE_ASSIGNMENTS : receives
    TENANT_ROLES ||--o{ TENANT_ROLE_ASSIGNMENTS : assigned
    TENANT_MEMBERSHIPS ||--o{ BRANCH_ROLE_ASSIGNMENTS : receives
    BRANCHES ||--o{ BRANCH_ROLE_ASSIGNMENTS : scopes
    TENANT_ROLES ||--o{ BRANCH_ROLE_ASSIGNMENTS : assigned
    TENANTS ||--o{ TENANT_INVITATIONS : issues
    TENANT_ROLES ||--o{ TENANT_INVITATIONS : proposes
    BRANCHES o|--o{ TENANT_INVITATIONS : optional_initial_scope
    USERS o|--o{ AUDIT_LOGS : acts
    USERS ||--o{ PLATFORM_ROLE_ASSIGNMENTS : receives
    TENANTS o|--o{ AUDIT_LOGS : scopes
    TENANT_MEMBERSHIPS o|--o{ AUDIT_LOGS : attributes
```

`TENANTS` is the invariant security boundary and the MVP company/workspace aggregate. `BRANCHES` belong directly to a tenant and represent its outlets. This matches the current PRD and avoids a redundant company table. Platform administration has separate platform role assignment and audit context; it does not gain a tenant membership implicitly.

## 4. Proposed database schema

All names and fields below are proposals. Use Laravel's current ID convention unless a concrete scaling or external-reference need justifies another. Tenant-owned rows carry non-null `tenant_id`, including branch and membership references where needed for database-level consistency.

| Table | Proposed columns and purpose | Constraints / notes |
|---|---|---|
| `users` (existing) | Existing Laravel user identity/auth record, `$table->id()` primary key, unique email and Fortify fields in later migration | Global, not tenant-owned; no `tenant_id` membership authority. Keep existing auth schema. Membership deletion must not cascade from user deletion; define account deletion/anonymization separately. |
| `tenants` (proposed) | `$table->id()` compatible PK; `name`, optional `legal_name`, unique `slug`, `status`, `timezone`, `currency`, timestamps, optional `created_by_user_id` | Company/workspace root. Unique slug; index status; status values in section 5. Do not soft-delete; `archived` state preserves history. Tenant-aware children reference `(tenant_id,id)`. |
| `branches` (proposed) | `$table->id()`, `tenant_id`, tenant-unique `code` and `slug`, `name`, `status`, optional address/contact, timestamps, nullable `deactivated_at` | Unique `(tenant_id,code)`, `(tenant_id,slug)`, `(tenant_id,id)`; FK to tenant; index `(tenant_id,status)`. No soft delete; inactive state preserves history. |
| `tenant_memberships` (proposed) | `$table->id()`, `tenant_id`, `user_id`, `status`, nullable `joined_at`, nullable `invited_by_user_id`, created/updated timestamps, nullable `revoked_at` | Unique `(tenant_id,user_id)` across all states; unique `(tenant_id,id)`; FKs to tenant/user; indexes `(user_id,status)` and `(tenant_id,status)`. Do not copy email/name as authority; identity stays in `users`. No soft delete; revoke/suspend status and preserve history. |
| `tenant_invitations` (proposed) | `$table->id()`, `tenant_id`, required `role_id`, normalized `email`, `token_hash`, `status`, `expires_at`, nullable `branch_id` for branch-scoped initial role, nullable `accepted_at`/`revoked_at`, inviter membership, timestamps | Unique token hash; composite same-tenant FKs for role and optional branch; index `(tenant_id,email,status)` and `(tenant_id,expires_at)`; status values `pending`, `accepted`, `expired`, `revoked`. Store hash only; expire/revoke rather than delete. At accept, `role.scope=tenant` requires no branch and `role.scope=branch` requires an active same-tenant branch. Further branch roles are assigned after acceptance. |
| `permissions` | `$table->id()`, stable unique `code`, `scope` (`platform`/`tenant`/`branch`), description, optional module, timestamps | Seeded/stable permission identifiers; no executable or user-authored permission strings. Permission code/scope are application contract; index `(scope,module)`. |
| `tenant_roles` | `$table->id()`, `tenant_id`, `code`, `name`, `scope` (`tenant`/`branch`), `status` (`active`/`inactive`), `is_system`, timestamps | Unique `(tenant_id,code)` and `(tenant_id,id)`; FK to tenant; index `(tenant_id,scope,status)`. One role scope only. No soft delete; do not deactivate while active assignments/owner invariant would be broken. Tenant-owned roles cannot become platform roles. |
| `tenant_role_permissions` | `tenant_id`, `role_id`, `permission_id`, created timestamp; composite primary/unique key | Unique `(tenant_id,role_id,permission_id)`; composite FK `(tenant_id,role_id)` to tenant role and FK permission. Permission scope must match role scope; enforce during role configuration and test it. No deny rules. |
| `tenant_role_assignments` (proposed) | `tenant_id`, `membership_id`, `role_id` with `scope=tenant`, assigning membership, `assigned_at`, nullable `revoked_at` | MVP recommendation: unique `(tenant_id,membership_id)` so each member has at most one active tenant-wide role; composite FKs to membership and role. A scope row holds its current assignment; every replacement/revocation writes an audit event with before/after role. This avoids claiming assignment-history rows while enforcing a single row per scope. |
| `branch_role_assignments` (proposed) | `tenant_id`, `membership_id`, `branch_id`, `role_id` with `scope=branch`, assigning membership, `assigned_at`, nullable `revoked_at` | MVP recommendation: unique `(tenant_id,membership_id,branch_id)` so one member can have a different role at each branch. Composite FKs bind member, branch and role to the same tenant. Active assignment itself grants branch access; no separate membership branch-grant table. |
| `platform_role_assignments` | `$table->id()`, `user_id`, stable `role_code`, assigning user, `assigned_at`, nullable `revoked_at` | Unique `(user_id,role_code)`; FKs to users; index `(role_code,user_id)`. Separate from memberships; restricted, audited assignment/revocation. No implicit tenant access. |
| `audit_logs` | `$table->id()`, `category` (`security`/`business`), nullable `tenant_id`, nullable `branch_id`, nullable `actor_user_id`, nullable `actor_membership_id`, `action`, `subject_type`, `subject_id`, `request_id`, safe `before`/`after` JSON, reason, occurred time; optional IP/user-agent only for selected security events after policy approval | Index `(tenant_id,occurred_at)`, `(branch_id,occurred_at)` when branch-scoped, `(actor_user_id,occurred_at)` and action/category as observed. Platform events may have null tenant. Where `branch_id` exists, use composite `(tenant_id,branch_id)` FK. Restrict reads; append-only application policy. Do not store secrets, raw invitation tokens, payment secrets or unnecessary PII. |

### Tenant-aware foreign keys and indexes

- Add a unique `(tenant_id,id)` key on every tenant-owned parent that is referenced by a child with tenant ownership. Child FKs include both `tenant_id` and parent ID. For branch-owned data, use `(tenant_id,branch_id)`.
- Keep global authentication identity (`users`) global. Business membership joins a global user to one tenant. Do not add a mutable `tenant_id` column on `users` as the source of truth.
- Enforce tenant-aware uniqueness for branch codes, membership, role codes, invitation scope, and future resource identifiers. Product SKU/barcode should be unique per tenant as Inventory PRD specifies; register/document numbering will use tenant-aware keys and concurrency-safe allocation in their own phases.
- Index columns used in the scoped access path: `(tenant_id,status)`, `(user_id,status)`, `(tenant_id,status,created_at)` only where list queries need it, and tenant-role and branch-role assignment lookup keys. Add indexes from observed query patterns, not speculative indexes on every column.
- Use explicit `RESTRICT`/soft archival for records referenced by operational history. Deleting a membership or branch must not cascade-delete audit or transactional history.
- PostgreSQL partial indexes or `NULLS NOT DISTINCT` are not needed for the core proposal. If later adopted, confirm the selected PostgreSQL major version and test target first.

## 4.1 Data ownership and branch scope

- **Global:** `users`, authentication credentials and the permission-code catalog. A single global identity can hold memberships in multiple tenants and must not be copied per tenant.
- **Tenant-owned:** tenant/company profile, branches, tenant roles, memberships, tenant catalog resources (such as products/categories), subscription records and tenant-wide settings. These carry `tenant_id`; `branch_id` is not added merely because the tenant has branches.
- **Branch-owned operational:** stock balances/movements, POS registers/shifts/sales and other location operations carry both `tenant_id` and `branch_id` (or an explicitly named branch key) and composite constraints where referenced. A warehouse may be tenant-owned but assigned to one branch or shared by policy; that ownership rule must be resolved in the Inventory slice. Cross-branch reports are tenant-scoped and require an explicit permission.
- **Ownership rule:** a branch is never reassigned to another tenant. Tenant and branch identifiers in a URL select context; trusted context supplies ownership on writes. Parent/child tenant and branch consistency is enforced in policies, scoped queries and composite database constraints.

## 5. Tenant, company and branch lifecycle

### Tenant/company lifecycle proposal

1. A user completes existing Fortify registration and verifies email.
2. An authorized onboarding action creates a pending tenant/company aggregate and an active owner membership atomically. The new tenant ID comes from that server-side creation result.
3. Tenant activation/operational access is governed separately by the later subscription/entitlement phase. A platform admin may suspend a tenant through a separately authorized, audited operation.
4. Tenant closure is a state transition, not cascade deletion. Retention, export and deletion schedule require an approved product/legal policy.
5. Company profile changes update the tenant's company fields and require active membership plus appropriate permission. Branches are created under the tenant with tenant-unique codes. Archival blocks new operations while retaining historical references.

Recommended tenant statuses are `pending`, `active`, `suspended` and `archived`. `archived` is terminal for ordinary operations while preserving history. A tenant status must not silently override the separate Subscription lifecycle. The owner should approve exact transitions and retention behavior before implementation.

### Membership lifecycle proposal

Membership status is `active`, `suspended` or `removed`; invitation status is separate (`pending`, `accepted`, `expired`, `revoked`). Do not create a membership in `invited` status. The unique `(tenant_id,user_id)` row exists at most once in all statuses; reinstatement reactivates it after fresh authorization and audit rather than creating a duplicate. Direct owner onboarding creates the first membership as active.

For an existing user, invitation acceptance requires login, verified account email matching the normalized invitation email, valid unused token hash and unexpired invite. For a new user, the user first registers through existing Fortify, verifies the same email, then accepts; invitation flow must not create a second auth system or silently mark email verified. In one transaction, consume the invitation and create/reactivate membership and approved role/branch assignments. Revoke/suspend membership to deny subsequent requests; never delete membership history to remove access. Concurrent/replayed acceptance must be idempotent and leave at most one membership.

Membership status and role changes are audited with actor, reason, tenant, target and before/after values. Self-escalation is denied. Preserve at least one active owner for an active tenant: reject removal/suspension of the last owner unless a new owner assignment is made in the same transaction. Owner transfer locks/revalidates the tenant's active owner memberships, assigns the successor and revokes/demotes the former owner atomically. This lock/invariant needs PostgreSQL concurrency coverage.

## 6. Tenant context resolution and routes

### Proposed route shape

```text
/app/{tenant:slug}/...                         # tenant workspace
/app/{tenant:slug}/branches/{branch:code}/... # optional explicit branch context
/platform/...                                  # platform-only routes
/onboarding/...                                # authenticated, verified, no existing tenant context
```

Use named Laravel routes and scoped tenant/branch binding. IDs/slugs help select a candidate resource; they do not prove authorization. Route tenant resolution must first require authenticated, verified user and an active matching membership. Branch resolution must verify `(tenant_id, branch identifier)` and an active branch-role assignment for that branch. An approved tenant-wide permission may authorize operations that truly span branches, but does not create branch context. Do not accept a writable `tenant_id` from request body, query or Inertia props.

The route tenant slug is preferred over a “last selected tenant” session value because the request context is visible and can be checked on every request. If a session convenience selector is later used, validate it against current membership each time and never use it as the sole authority. Tenant-switch actions must verify the target membership and return a new scoped location.

### Resolution pipeline

1. Authenticate through existing Fortify/session middleware; require verified email where the route requires it.
2. Resolve route tenant using a tenant-scoped lookup and confirm the tenant is in an allowed lifecycle state for that route.
3. Look up current user membership for the resolved tenant and require active status. Fail closed if missing, revoked or suspended.
4. Resolve optional branch inside the tenant, then verify membership branch scope.
5. Build immutable request-scoped `TenantContext` with tenant/company aggregate, membership, optional branch and actor IDs. Never set it from arbitrary payload fields.
6. Route binding/query code applies that context explicitly. Policy checks role permission, resource tenant, branch scope and action. Subscription/feature entitlement is a separate later check.
7. Clear context at request end. Jobs establish their own context from trusted serialized identifiers and revalidate status/membership or an explicit system purpose.

Provide an explicit no-tenant state for onboarding/profile/public routes. Tenant business services that require context should reject missing context rather than falling back to global model lookup.

### Tenant identifier choice

| Approach | Security / development / operations | MVP assessment |
|---|---|---|
| Path `/app/{tenant:slug}` | Explicit on every URL/request; easy local development, route tests, reverse proxy setup and Wayfinder named-route generation. Membership is checked per request. Slug changes affect links and may reveal a tenant name to someone who can enumerate URLs. | **Recommended.** Keep slug stable after creation or provide an audited rename/redirect policy. Slug selects the tenant but never authorizes access. |
| Subdomain `{tenant}.example.com` | Clean tenant branding and future custom domains, but requires wildcard DNS/TLS, proxy host validation, local host setup, custom-domain ownership verification and careful host-header handling. Tenant switching requires hostname navigation. Inertia can support it, but generated routes/custom hosts and automated tests add deployment complexity. | Defer until domains/branding are required. Could be added as an alternate resolver mapping verified host to tenant without changing membership authorization. |
| Session-only active tenant | Convenient switching and short URLs, but hidden mutable context is hard to audit, can go stale after membership revocation, complicates concurrent tabs, link sharing, Wayfinder and cross-tenant test reproducibility. | Do not use as authority. A session may remember a preferred tenant, but every request must revalidate it and URLs remain explicit. |

Use path-based tenant identification for the MVP. Put branch identifiers in URLs for branch-scoped operational flows (`/app/{tenant:slug}/branches/{branch:slug}/...`); this makes the branch context reviewable and testable. Tenant-wide settings can use tenant routes without a branch segment. A branch segment is still only a selector: resolve it under the tenant and check an active branch-role assignment and policy. Switching tenant or branch visits a newly authorized named route; clear stale tenant-specific client state on context change. Use Wayfinder-generated named route helpers where configured instead of handwritten route strings. Inertia shared props may display current context but cannot authorize it.

### Tenant and branch status defaults

- Tenant status recommendation: `pending`, `active`, `suspended`, `archived`. `pending` supports onboarding; `active` enables ordinary access subject to subscription; `suspended` is a reversible platform/security hold; `archived` is terminal for ordinary operations and preserves history. Keep tenant status distinct from subscription state. Owner approval of transitions and retention is still required.
- Branch status recommendation: `active`, `inactive`. Do not hard-delete a branch with references. Deactivation denies new operational work; preserve reads/history and allow only explicitly defined closure of already-open work. If a branch has open shift/transfer work, block deactivation or require authorized close/correction first. Inactive branches reject new operational transactions; authorized historical reads remain possible under policy. Do not add a separate `closed` state in the MVP: `inactive` is sufficient unless a distinct closure workflow becomes a proven requirement. Active branch-role assignments do not authorize new operations while their branch is inactive.
- A tenant need not have a default branch at account creation. The PRD puts outlet setup after tenant creation. Create the first branch through setup before branch-scoped POS/Inventory operations are enabled. Branch code and slug are unique within a tenant; branch slug rename should be avoided or handled by an approved redirect policy.

## 7. Authorization architecture and flow

Authentication identifies a user; membership proves tenant access; scoped role/permission authorizes an action; branch role assignment determines branch access; subscription entitlement and resource limits gate product capability. These are separate decisions.

| Layer | Responsibility |
|---|---|
| Authentication | Existing Fortify user/session, verification, throttling, passkey/2FA options. Not tenant authorization. |
| Tenant membership | Active relation from authenticated user to tenant; no membership means deny. |
| Tenant role permissions | Stable tenant-scope permission codes assigned through the membership tenant-role assignment. Defaults can be owner and tenant administrator; exact matrix needs approval. |
| Branch role permissions | Each branch assignment selects a branch-scope role, allowing different permissions at different branches. An active assignment grants access only to its branch. |
| Platform authorization | Separate platform assignment and policy namespace. Super Admin does not inherit tenant membership or business access. No support impersonation in MVP; if ever approved, it needs explicit consent/scope/expiry/audit. |
| Subscription entitlement | Later Subscription module check, separate from role permission and membership. A UI-hidden item is not authorization. |

Backend authorization runs on every read and mutation, including index/detail, route binding, downloads, exports, search/autocomplete, file access, jobs and notifications. Use Laravel policies for resource/action decisions, middleware for establishing request context and coarse route boundaries, and Form Requests for input validation/authorization where consistent with established conventions. Controllers remain thin. Services/actions re-check critical invariants so jobs, CLI and non-HTTP calls cannot bypass tenancy.

Decision shape: `authenticated && verified-if-required && active-membership(tenant) && (tenant-scope action || active-branch-role-assignment(branch)) && policy-permission(action, resource) && entitlement-if-required`. Each failure denies by default. Tenant mismatch should not reveal whether another tenant's record exists; use a consistent not-found/forbidden response policy selected by the app.

### Permission model and evaluation defaults

- Permission definitions are global, stable codes such as `inventory.products.view` and `pos.transactions.refund`; code defines which permission strings exist. Never accept permission codes from a browser as authority.
- Tenant roles and role-permission assignments are tenant-owned and database-backed. Proposed starter roles are owner, tenant administrator, manager, cashier and inventory staff. Keep platform roles separate (for example, platform super admin, operations and support); map only approved platform permissions. Platform support has no data access by default.
- **Recommended MVP cardinality:** one tenant role per membership and one branch role per membership/branch pair. This supports different branch duties while keeping evaluation deterministic. Invitation carries one initial role and optional branch. Role union at the same scope is not supported initially; a custom role can compose permissions. The owner still needs to approve this cardinality and permission matrix.
- A member can have one tenant role and a different branch role at each assigned branch under the MVP cardinality recommendation. Tenant-wide permissions do not silently imply access to every branch. Cross-branch operations require an explicit tenant-scope permission and separately scoped queries. For no-branch tenant resources (e.g. a tenant catalog product), branch assignment is not applicable; access is still tenant and permission scoped.
- Do not cache permissions initially. If query volume later justifies caching, key by tenant, membership and authorization version; invalidate on membership/role/permission/branch-role assignment changes and tenant switch. Never cache a final authorization result without its resource/branch context.
- Return a consistent not-found response for a resource outside tenant scope, and forbidden for a resource known inside scope where permission is denied. Do not let validation or error payloads reveal cross-tenant existence. Confirm exact response policy with app conventions before coding.

### Role assignment examples

| Case | Effective authorization proposal |
|---|---|
| Tenant Owner | One tenant-scope owner role handles tenant-wide settings and membership administration. Branch-specific operational permissions still require branch-role assignment unless an explicit tenant-scope cross-branch permission covers the action. |
| Tenant Administrator | Tenant-scope role manages allowed tenant/branch setup and memberships. Branch transactions require a branch role. |
| Branch Manager at Jakarta | Branch-scope manager role assigned to Jakarta only; route branch must resolve to that branch. |
| Cashier at Tangerang | Same membership may have cashier role at Tangerang and no Jakarta assignment (or a different Jakarta role). |
| Inventory Staff at multiple branches | Separate branch-role assignment rows for each authorized branch; may use same role at both or distinct roles. |
| User in multiple tenants | One global user has one membership per tenant. Each membership has independent tenant and branch assignments. |
| Different roles in different tenants | Roles are resolved through the active tenant membership; tenant A assignments never combine with tenant B. |
| Suspended membership | Deny all tenant/branch actions even when role-assignment rows exist; retain those rows for a possible audited reinstatement. |
| Deactivated branch | Deny new transactions and branch-context operations; allow only policy-approved history access. Existing assignments remain historical but ineffective for new writes. |
| Revoked branch assignment | Deny that branch immediately on next request; assignments at other branches and tenant-wide rights are evaluated separately. |

Effective permissions are additive within the applicable scope: tenant-role permissions apply to tenant-scope resources/actions, and the current branch-role permissions apply to that branch. The member must still have active membership, active tenant and branch, a matching policy decision, and any later subscription entitlement. Tenant permissions do not automatically widen into every branch. No deny rules or external authorization framework are proposed. This simple model avoids duplicate branch grant state; it does not support role unions within a single scope in the MVP recommendation.

### Middleware, policies and services

- Context middleware handles authentication prerequisites, tenant/branch resolution and tenant lifecycle. It does not decide every resource permission.
- Policies/Gates handle actor, action, tenant ownership and branch scope for reads and writes. Form Requests validate input and may authorize the request consistently with the starter. Avoid duplicating a full authorization decision in middleware, controller and policy.
- Application actions/services enforce critical invariants again for queue/CLI/non-HTTP entry points and consume an explicit `TenantContext`; they do not resolve tenant from an untrusted payload or depend on an ambient global.
- For branch-owned operations, require branch context in URL and pass the resolved branch through the action. For tenant-wide operations, do not invent a default branch.

## 8. Tenant isolation mechanisms

Use defense in depth; an Eloquent global scope is only a convenience and never the authorization boundary.

1. **Context:** resolve tenant from route and authenticated membership; fail closed if missing.
2. **Query:** make tenant scope explicit in application queries and relationship traversal; use scoped route binding; prohibit raw global `find(id)` for tenant-private records.
3. **Policy:** verify tenant ownership and branch authorization on all resource operations. Do not trust a prior UI check.
4. **Database:** non-null `tenant_id`, tenant-aware unique keys and composite foreign keys prevent cross-tenant parent/child links even from buggy code.
5. **Writes:** assign tenant/company/actor IDs from trusted context on server. Reject client tenant IDs or ignore them with validation errors; do not mass assign context fields.
6. **Files/exports:** private storage with tenant-prefixed object key; authorize each download/export and scope its source query; short-lived signed URLs only after authorization.
7. **Cache/locks/search:** include tenant and relevant branch/actor/permission dimensions in keys. Apply tenant/branch filters before returning autocomplete results.
8. **Jobs/scheduler:** job payload includes tenant identifier plus purpose and initiating actor where applicable. Re-resolve tenant state and authorization; system jobs use an explicit constrained purpose. Clear context in `finally`; retries are idempotent. Scheduler iterates tenants explicitly, never uses one ambient tenant.
9. **Inertia:** expose only minimal sanitized current tenant/company/branch display context and permission-derived affordances. Never serialize full membership, role internals or cross-tenant models as shared props.
10. **Platform access:** use explicit platform routes/policies and separate audit category. A platform role is not an implicit tenant-scoped bypass.

Illustrative query patterns (names are examples; these are not implementation code):

```php
// Unsafe: global lookup lets a client-selected ID reach another tenant's row.
$product = Product::findOrFail($productId);

// Safer: tenant ID comes from validated server context, then policy still checks actor/action.
$product = Product::query()
    ->where('tenant_id', $tenantContext->tenantId())
    ->findOrFail($productId);

// Branch-owned operational row: constrain both tenant and the authorized branch.
$sale = Sale::query()
    ->where('tenant_id', $tenantContext->tenantId())
    ->where('branch_id', $tenantContext->branchId())
    ->findOrFail($saleId);
```

Service code must receive the resolved context and must not accept a caller-provided `tenant_id` as a substitute. Composite foreign keys protect parent/child tenant consistency even if a write path is defective.

## 9. Audit logging proposal

Keep three concerns distinct: **security audit events** (access/privilege/security state), **business activity audit** (administrative/business state changes), and **application error/diagnostic logs** (operational troubleshooting, not authoritative history). The first two may share `audit_logs` with a category and access policy; application errors use the existing Laravel logging pipeline and never include credentials or raw sensitive payloads. Record failed/denied security events separately from successful mutation history so they do not need to share the business transaction.

Include tenant and branch when applicable, actor user and membership, action code, subject type/ID, request/correlation ID, timestamp, reason, and a safe before/after subset. Audit tenant creation/suspension/archive, invitations, membership and role-assignment changes, company/branch changes, platform access and later billing/stock/POS actions. `ip_address` and `user_agent` are optional and should be recorded only for selected security events after privacy/access policy approval; they are not required for ordinary business activity.

Write successful mutation audit rows in the same database transaction when audit evidence is mandatory for correctness (for example role assignment/revocation); otherwise use after-commit dispatch only for secondary notifications, never as the sole durable audit record. Record denied/security events outside the failed business transaction through a separately protected logging path. Never update/delete audit rows through normal application flows; no soft delete. Restrict audit reads separately for tenant and platform operators and scope tenant logs. Redact passwords, tokens, session data, payment credentials and unnecessary personal data.

**Retention proposal:** keep security and business audit events online for 24 months, then purge or archive through a controlled, audited retention job; legal hold and contractual requirements override that default. Security and business events share this initial proposal pending owner/privacy approval; production error-log retention is separate and may be shorter. This duration is a product proposal, not a legal conclusion, and requires owner/privacy review. Error-log retention is an operations policy and can be shorter. A table alone is not tamper-proof against privileged database operators; define backup protection and privileged-operator threat controls separately.

## 10. Tenant isolation test strategy

Tests must use at least tenants A and B with similarly named companies, branches and resources so accidental global lookup is exposed. Keep fast SQLite coverage for portable behavior, but run MySQL integration tests for composite constraints, indexes and concurrency before claiming production-grade DB enforcement. PHPUnit currently configures in-memory SQLite; no PostgreSQL test environment was verified.

Required Phase 1 feature/security scenarios:

- Unauthenticated/unverified user cannot access protected tenant routes; existing auth behavior remains covered.
- Active member resolves own tenant; non-member, revoked or suspended member is denied; forged tenant slug/ID/body cannot switch authority.
- User belonging to A and B can switch only to memberships still active; stale selected context is rejected after revocation.
- Cross-tenant detail, update, delete, nested relationship, search, pagination, export and file download are denied without leaking record existence or data.
- Same-tenant branch without an active branch-role assignment is denied; an assigned branch works; cross-tenant branch ID/code is denied.
- Tenant and branch scoped bindings reject a child record whose parent belongs to another tenant.
- Direct insert/update attempts with a tenant-A child and tenant-B parent fail composite FK constraints on MySQL 8.
- Invitation wrong email, expired, used, revoked, modified token, unauthorized inviter and role escalation fail; concurrent/replayed accept creates at most one membership/assignment.
- Role/branch-role assignment changes require permission; self-escalation and removal of the last owner fail according to approved rules.
- Platform user cannot enter tenant operations without membership; tenant owner cannot access platform operations; no implicit support access.
- Job execution without context fails; tenant-specific job runs only for its explicit tenant and clears context after success and exception; scheduler enumerates tenant scopes safely.
- Cache/search/export identifiers do not collide or leak across tenant contexts.
- Audit rows are written for sensitive changes, have correct actor/tenant and safe fields, and cannot be edited via ordinary endpoints.

Prefer feature tests using existing Pest conventions/factories, plus focused unit tests for context and permission decisions. Add real independent PostgreSQL connections for membership/unique/invitation races where concurrency is material. Verify test database isolation before running schema-changing tests. Test commands and outcomes must be recorded; none were run for this design-only task.

## 11. Migration and rollout proposal

This is sequencing guidance only; no migration is created or run.

1. Confirm environment ownership, safe treatment of the existing PG16 cluster, backup/restore, PostgreSQL 18 test database isolation and rollout plan. Current Artisan config reports `pgsql` but is not usable based on local evidence; do not change it in this phase.
2. Add the tenant/company aggregate table and tenant indexes/constraints. Keep existing users/auth tables intact; no replacement auth schema.
3. Add branches with tenant-aware constraints and lifecycle fields.
4. Add global stable permission definitions and tenant roles/role-permission associations. Seed only reviewed codes/default roles with idempotent seed logic after schema approval.
5. Add memberships and invitations with one role FK each, their unique keys, indexes and status rules. Create an explicit owner-membership path during onboarding.
6. Add branch-role assignments, separate platform role assignments and audit table/access indexes. Implement audit writes with the relevant sensitive mutation slices.
7. Only after foundation, introduce tenant-owned business tables with non-null tenant keys and composite parent FKs in their own module phases.

Prefer additive migrations with named constraints and safe rollback review. Do not rewrite existing starter auth migrations or infer production data shape. Before applying to any shared or production environment, review generated SQL against approved PostgreSQL, test forward and rollback on a disposable PostgreSQL database with representative data, verify constraints and query plans, and obtain explicit migration/environment approval. Do not use `migrate:fresh` or destructive cleanup on an existing DB. A migration that cannot safely roll back must document a forward-fix/restore plan and require explicit approval.

## 12. Security threat analysis

| Threat | Risk | Design controls / evidence needed |
|---|---|---|
| IDOR / forged tenant identifier | Read/write another tenant's records | Resolve tenant from route + active membership, scoped bindings and explicit query predicates, policy checks, composite FKs; A/B negative tests on every surface. |
| Branch privilege escalation | Staff accesses another location or an unassigned branch | Tenant-scoped branch lookup, explicit branch-role assignment and action permission; test same-tenant unassigned and other-tenant branches. |
| Role escalation / owner lockout | User assigns self privileges or removes all owners | Server-authorized role grant transitions, no client-supplied permission lists, audit, last-owner invariant and negative tests. |
| Invitation theft/replay | Attacker joins tenant or obtains excess role | High-entropy random token, store hash only, email match, expiry/single-use/revocation, authorization at issue and acceptance, transaction + unique constraints. |
| Platform privilege confused with tenant access | Super Admin can inspect/operate customer business by default | Distinct platform roles/routes/policies/audit; no automatic tenant context or impersonation. MFA before production. |
| Missing/stale context in queue/scheduler | Cross-tenant processing or ambient context reuse | Explicit tenant/purpose payload, revalidation, `finally` cleanup, idempotency, tests for exception and retry. |
| Constraint/query mismatch | Cross-tenant relation despite scoped UI | Composite tenant-aware FKs and unique keys, explicit scoping, PostgreSQL direct-write integration tests. |
| Cache/file/export leakage | Shared keys or unscoped output reveal customer data | Tenant+branch-aware key/path, private storage, reauthorization at download, scoped data source, collision/leak tests. |
| Audit log sensitive data or tampering | Secrets leak or activity cannot be trusted | Allowlisted safe snapshots, restricted access, append-only application behavior; define privileged DB threat and retention controls. |
| Tenant enumeration | Different responses reveal customer existence | Consistent 404/403 policy, no unscoped validation errors or shared props; test response and timing-sensitive paths as appropriate. |
| Availability/abuse | Expensive tenant listing, invitation or search exhausts resources | Pagination, bounded filters, route throttles, indexed tenant predicates; tune from observed workloads. |

## 13. Dependencies and implementation prerequisites

- **Required package additions:** none proposed. Laravel 13, Eloquent, policies/gates, middleware, validation, database transactions, Fortify, Inertia and existing Pest tooling cover the proposed design.
- **Existing dependency:** Fortify remains the authentication system; do not add duplicate auth.
- **Optional RBAC package:** not recommended at design stage. A package could reduce permission plumbing but adds dependency/version/configuration and upgrade risk and may complicate branch scoping. Reconsider only against a concrete permission matrix; owner approval is required before installation.
- **Tenant package:** not proposed. Shared-schema tenant membership is straightforward with first-party Laravel conventions; a package global scope would not replace policies or constraints.
- **Redis:** not required for the foundation design and not assumed configured. Add only after a production queue/cache need is justified and approved.
- **Database (historical preflight):** Initial Phase 1.2/2.1 notes targeted MySQL 8 and reported a blocked environment. The owner later approved MariaDB 10.11.13; Phase 2.1/2.2 execution evidence is recorded below.

## 14. Subscription boundary (no billing implementation)

Foundation owns tenant identity and membership. A later Subscription module owns plans, versioned plan features/limits, subscription periods/status, billing snapshots and entitlement decisions. Conceptually: **plan** is a sellable definition/version; **subscription** is a tenant's contracted period and immutable entitlement/price snapshot; **feature** is a known capability code; **entitlement** is the effective capability/limit for a tenant at a point in time; **usage limit** bounds active resources; trial/grace/suspension/cancellation are subscription lifecycle states, not tenant membership roles.

Do not add placeholder classes or tables in this phase. The target enforcement boundary is a Subscription entitlement service/API, called by middleware for coarse route access and by the business action/service for critical writes, with resource policies still checking actor permissions. Avoid putting subscription database logic in tenant middleware. Reads/export and allowed closure actions on expired subscriptions follow the PRD and remain distinct from role permission.

Platform administrators must not bypass membership or business policies through entitlement overrides. If approved later, a tenant feature override should have explicit feature, value/limit, reason, actor, start/end and audit history; it cannot grant an actor a permission or change tenant identity. Disabling a module blocks new writes as specified but does not delete tenant history.

Define now only the boundary and the requirement that entitlement is separate. Defer plan catalog, pricing, trial/grace duration, renewal/cancellation states, downgrade behavior, override UX and billing schema to the roadmap's Subscription/Billing phase (Phase 3 in the current roadmap). The pasted Phase 1.1 prompt references “Phase 6” for subscription decisions; that conflicts with the current roadmap, where Phase 6 is POS checkout. Confirm intended phase numbering when scheduling work; do not silently renumber the roadmap.

## 15. Open decisions before foundation implementation

1. Approve role cardinality: one tenant role per membership and one branch role per membership/branch pair; approve stable permission codes and cross-branch permission semantics. Path-based tenant and branch route conventions are approved.
2. Confirm last-owner behavior; tenant, membership and invitation lifecycle transitions; archive/retention policy; invitation lifetime; and how email changes affect invitations.
3. Historical Phase 1.2 provisioning proposal: verify a target database server and separate test database before implementation. Superseded by the owner-approved MariaDB 10.11.13 environment recorded below.
4. Define audit access, retention, export, IP/user-agent collection and privileged-operator tamper expectations.
5. Provide/authorize an original checkout or backup recovery source before any source, migration, dependency or configuration changes.

## 16. Approved decisions applied

- Preserve the installed Laravel starter, Fortify auth, Wayfinder, Vue/Inertia/Tailwind conventions and existing UI.
- Target a modular monolith with approved `app/Core/{Tenancy,Organization,Authorization,Support}`, `app/Modules/{Platform,Subscription,Inventory,PointOfSales}` and `resources/js/modules/{platform,subscription,inventory,point-of-sales}` structure, introduced incrementally only when needed.
- Use shared-schema tenancy and shared users with tenant memberships. Do not use `users.tenant_id` as membership authority.
- Treat a tenant as one company/workspace and use branches as outlets. Do not add a separate company table in the MVP.
- Use first-party Laravel authorization; no third-party RBAC package during Phase 1.
- MariaDB 10.11.13 is the owner-approved local development/test engine through Laravel’s `mysql` driver (Phase 2.2 update below).

## 17. Historical MySQL development target and readiness (superseded by Phase 2.2)

The owner changed the current development target from PostgreSQL 18 to MySQL 8.x on 2026-12-24. This supersedes the PostgreSQL target recorded during Phase 1.2; the historical PostgreSQL preflight remains evidence of the prior environment only.

Current local verification found PHP 8.3.37 with `pdo_mysql` loaded; the `mysql` client reports MariaDB 10.11.13, and the MariaDB server package is installed. `mysqladmin ping` cannot connect to `/run/mysqld/mysqld.sock`; service status could not be queried because systemd bus access is restricted. MySQL 8 server is not installed. Laravel currently resolves `database.default` to `pgsql`, and read-only `php artisan migrate:status` fails with `could not find driver`. PHPUnit still configures SQLite `:memory:`. `.env` was not read. No MySQL connection, migration, package installation, service start, or database configuration change was made.

The Phase 2.1 implementation gate therefore remains blocked until a working MySQL 8 server and a separate test database are available and Laravel is safely configured to use the verified development database. Do not silently substitute MariaDB. Use InnoDB, `utf8mb4`, an installed-server-supported Unicode collation, and strict SQL behavior once the actual MySQL 8 server is verified. Test composite foreign keys and delete behavior against MySQL itself; do not rely on SQLite results as proof of MySQL integrity. Keep migrations Laravel-native where practical and document any MySQL-specific constraints.

The owner has explicitly deferred Git/GitHub checks for Phase 2.1. Do not initialize or modify `.git`; the missing Git baseline is no longer a blocker for this owner-authorized phase, but it remains a limitation for diff/recovery evidence.

A separate isolated MySQL test database must be verified before running tests that refresh or migrate a database. No destructive command may target the development database. See `ENVIRONMENT_READINESS.md` for the previous PostgreSQL preflight, which is retained as historical context and is not the current engine decision.

## 18. Repository safety gate

Phase 0 and revalidation found `.git` as an empty directory and Git worktree commands fail. The owner explicitly deferred Git/GitHub checks for Phase 2.1, so this is accepted as a review-baseline limitation and is not a blocker under that override. Do not run `git init`, reset, checkout, clean, stage, commit, or overwrite Git metadata.

## 19. Minimum implementation proposal after repository gate

This is a proposal, not authorization to implement. First implementation should be a narrow SaaS foundation slice, not all future modules:

1. Agree the exact tenant, membership, branch and permission schema/statuses plus MySQL 8 development and isolated-test provision and acceptance cases.
2. Add additive migrations for `tenants`, `branches`, `tenant_memberships`, invitations and the minimal first-party permission/role/branch-role-assignment tables. Preserve current `users`/Fortify migrations and use explicit tenant-aware constraints. Add audit persistence only when the first audited mutation is implemented in the slice.
3. Add only the necessary Eloquent models/relationships in the existing `app/Models` convention. Keep `User` and authentication behavior intact.
4. Add tenant context/resolution under approved `app/Core/Tenancy`, one tenant context middleware under existing `app/Http/Middleware`, and registration in `bootstrap/app.php`. Add focused policies and actions; do not add a module registry/service provider framework.
5. Keep route registration in existing `routes/web.php` initially, using named prefixed route groups. Split route files only if actual route growth justifies it. Keep platform routes in their own named/middleware group without implicit tenant access.
6. Add invitation/onboarding backend behavior only to the approved foundation acceptance scope; full onboarding UX is not part of this design task. Add Vue code in `resources/js/modules` only when that UI is approved, reusing starter layouts/components and Wayfinder.
7. Add focused Pest tests for member resolution, forbidden access, branch-role assignments, platform separation, invitations and tenant-aware MySQL constraints. Keep tests isolated; do not claim MySQL behavior based only on SQLite.

No new module service provider is needed initially. Laravel's normal route, provider and autoload conventions are sufficient; avoid a custom module registration mechanism until a concrete need appears. The first UI should reuse the starter app/auth layouts and existing component library, not create an alternative SPA shell.

## 20. Subsequent phase acceptance gates

- **Foundation:** Fortify user can be a member of multiple tenants; onboarding creates tenant plus owner membership atomically; invitation acceptance is verified, expiring and single use; tenant switching revalidates active membership; platform and tenant access remain separate.
- **Isolation:** tenant A cannot access tenant B through URL, body, query, binding, relationship, export, file, cache or job; branch-role assignments limit same-tenant access; composite DB constraints reject cross-tenant references on MySQL 8.
- **Authorization:** every protected operation has a server-side policy/permission check and relevant branch scope. Role assignment/revocation and last-owner rules are tested; UI hiding is not the security boundary.
- **Persistence and audit:** tenant/branch unique constraints are enforced; sensitive access changes create safe audit evidence; historical records are retained on archival/revocation.
- **Quality gate:** relevant Pest suite passes; MySQL integration assertions execute on MySQL 8; Pint runs after PHP changes; frontend checks/build run only for changed frontend work. Record commands, failures and unrun checks accurately.
- **Safety gate:** owner has explicitly deferred Git checks for Phase 2.1; do not modify Git metadata. No production DB/config changes or migrations occur without explicit environment confirmation.

## 21. Historical approval gate (superseded by Phase 2.2 implementation)

Historical Phase 1 approval gate. Phase 2.2 implementation proceeded under the owner's later approval of MariaDB 10.11.13 and active-role permission union semantics. Remaining open decisions are lifecycle transitions, audit policy, role-management safeguards, production operations and future module requirements.


## Phase 2.2 implementation record (2026-12-24)

**Status: COMPLETE for tenant context and authorization foundation.** The implementation follows the approved `/app/{tenant}` path and nested branch route convention; it does not implement subdomain/custom-domain resolution. A container-scoped `TenantContext` stores the authenticated user, active tenant, validated membership and optional branch, and exposes scoped lookups for active role assignments. Tenant resolution requires an active tenant and active membership matching the current user. Branch resolution requires an active branch within the tenant and an active branch-role assignment. Context is reset before tenant resolution and is request scoped.

Tenant and branch policies are registered in `AppServiceProvider`; Gate `tenant.permission` combines permissions from all active roles at the same scope, per the owner-approved union decision. Branch-scoped permission checks require the resolved active branch. `BelongsToTenant` applies a fail-closed global scope and rejects tenant reassignment or writes/deletes outside the active tenant. It is a reusable convention for tenant-owned models; current Branch HTTP lookup additionally uses explicit tenant predicates. No Phase 2.2 migration or package change was needed.

Verification: `php artisan test --compact` passed 60 tests / 255 assertions on isolated `ryupos_test` using MariaDB 10.11.13; `vendor/bin/pint --dirty --format agent` passed. Invitation/onboarding workflows, role administration, platform authorization, audit persistence and background-job workflows remain unimplemented.
