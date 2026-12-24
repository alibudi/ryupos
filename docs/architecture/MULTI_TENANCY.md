# Multi-Tenancy Specification

## Model
Shared PostgreSQL schema with tenant_id on each tenant-owned table. Global users can belong to many tenants through membership. Tenant is one company/workspace. Outlets and warehouses belong to one tenant; actor access restricted by membership roles and location grants. Global plan catalog and platform credentials/settings are separate; subscriptions/invoices/payments are tenant-scoped even when visible in authorized platform views.

## Tenant resolution
Proposed explicit path /app/{tenant:slug}/... (or starter-compatible equivalent after audit). Membership must be active and match route tenant before context initialization. Last selected workspace in session is convenience, never authority. Switching tenant validates membership and clears tenant-specific UI state. Invitations bind tenant/email, expiry and single-use token; prevent unauthorized acceptance or role escalation.

- Ignore/reject tenant_id in client writes. Assign tenant_id from verified context.
- Tenant context is explicit and required; fail closed where no context exists.
- Scoped route binding/query and policies must check tenant plus relevant outlet/warehouse where needed. Never use raw global find(id) for tenant-private resource unless platform-specific intentional path (audited) or context-scoped query.
- Validate existence and uniqueness within tenant. Foreign key across tenant-owned tables includes tenant or equivalent explicit DB constraints; test against direct invalid relationship insert.
- Global model scopes are defense in depth, not only authorization; raw queries, joins, uniqueness, report/export, soft deletes and relationships require review.
- Platform admin credential/permission distinct from tenant membership. No automatic impersonation; support access postponed or requires documented consent, narrow scope, expiry and audit.

## Isolation surfaces
| Surface | Required |
|---|---|
| HTTP / Inertia / API | Scoped binding, auth, policies, permission, entitlement; do not serialize hidden tenant data |
| DB | tenant_id not null, tenant-aware FK/unique/index, explicit scopes and transactions |
| Files | private storage with tenant-prefixed path, authorized download, signed short-lived URLs if needed |
| Cache/locks | tenant namespace plus actor/scope for permission-dependent data |
| Queue/jobs | explicit tenant id & trusted job actor/purpose; re-resolve context, finally clear context even on failure |
| Reports/exports | scope dataset as carefully as normal reads; export object and download authorization tenant-bound |
| Search/autocomplete | tenant and warehouse filters applied before returning matches |
| Audit | separate platform/global audit vs tenant audit; access restricted |
| Rate limits | actor and tenant identifiers as appropriate |

## Test matrix
Use independent tenants A/B with similar SKU, document refs, names, and roles. A cannot read/edit/delete/approve B by forged tenant slug/ID/body, route binding, invoice id, export path, search suggestion or queued work. Member in both tenants can switch safely and never accesses unselected context. Tenant Owner cannot reach platform actions; Super Admin cannot directly operate POS from admin role. Test actor scope within the same tenant (outlet and warehouse), invitations, removed membership, role revocation, expired subscription and feature limits. Include job context reset after failed job, same cache key across tenants and parallel resource-limit creation.
