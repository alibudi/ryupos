# Project Baseline

**Status: Phase 0 audit plus Phase 2.1/2.2 implementation updates.** Phase 0 remains historical. Phase 2.1 added and applied six additive core schema migrations to `ryupos`; 7 targeted Pest tests (34 assertions) passed against isolated `ryupos_test`. Phase 2.2 adds request-scoped tenant/branch context and first-party authorization. Full Pest suite passed 60 tests / 255 assertions; Pint passed. MariaDB 10.11.13 is the approved local engine and is used via Laravel’s `mysql` driver.

## Detected stack

| Area | Observed fact | Evidence | Status |
|---|---|---|---|
| Laravel/PHP | Laravel Framework 13.49.0; PHP CLI 8.3.37; `composer.json` requires PHP `^8.3` and Laravel `^13.17` | `php -v`, `php artisan --version`, `composer show --direct` | VERIFIED |
| Backend dependencies | Inertia Laravel 3.8.0, Fortify 1.45.0, Wayfinder 0.1.23, Boost 2.11.2, Pint 1.33.0, Pest 4.7.8; Composer dependency list also includes Larastan, Pail, Pao, Sail, Tinker and Faker | `composer show --direct` | VERIFIED |
| Frontend | Vue 3.5.48, TypeScript 5.9.3, Inertia Vue/Vite 3.12.0, Tailwind 4.3.5, Vite Plus 1.8.0 with Vite alias `@voidzero-dev/vite-plus-core@8.3.8001`, Wayfinder Vite plugin 0.1.15 | `npm ls --depth=0`, `package.json` | VERIFIED |
| Frontend setup | Vue plugin, Inertia, Tailwind, Laravel Vite and Wayfinder plugins in `vite.config.ts`; TS alias `@/*` → `resources/js/*`; TS no-emit config | `vite.config.ts`, `tsconfig.json` | VERIFIED |
| Wayfinder | Plugin configured in Vite with `formVariants: true`; generated `resources/js/actions`, `resources/js/routes`, and `resources/js/wayfinder` folders exist | `vite.config.ts`, file listing | VERIFIED |
| Boost | `laravel/boost` 2.11.2; `boost.json` enables MCP, guidelines and cloud and lists Boost skills; `.mcp.json` configures `laravel-boost` via `php artisan boost:mcp`. No Laravel Boost MCP tools were exposed to this session, and the session skill catalog did not include the listed Laravel-specific Boost skills, so neither server-side tool nor skill activation availability was verified | manifests, available tool/skill catalog | PARTIAL |
| Project-specific rules | Root `AGENTS.md` exists; `.ai/rules` does not exist | filesystem inspection | VERIFIED |
| Database config | Laravel default is `mysql`; `pdo_mysql` is loaded. `ryupos` has starter and core schema tables. PHPUnit targets the separate `ryupos_test` database. Connected server reports MariaDB 10.11.13, not MySQL 8. | `config:show`, `migrate:status`, read-only metadata query, targeted Pest suite | Verified locally; MySQL 8 compatibility unverified |
| Cache/queue | Active config commands returned database for cache and queue; test config uses array cache and synchronous queue | config commands, `phpunit.xml` | VERIFIED |
| Git | `git status` and `git rev-parse` fail: `fatal: not a git repository`; visible `.git` directory is empty. Branch, commit and pre-existing tracked modifications cannot be determined | Git commands, `.git` listing | BLOCKED |

Do not infer production database, database contents, deployed services or actual implementation behavior from local configuration. `.env` was not read or quoted.

## Existing application and conventions

- Laravel starter uses the Laravel 11+ structure: `bootstrap/app.php` registers web/console/health routing, web middleware and exception behavior; providers are in `bootstrap/providers.php`.
- Auth is Laravel Fortify with Inertia pages. `App\\Models\\User` implements email verification, passkeys and two-factor authentication; registration/password reset actions and settings controllers/requests exist. Existing feature tests cover authentication, verification, password reset, two-factor, dashboard, profile and security flows.
- Web routes expose public Welcome, authenticated + verified Dashboard, and account settings. No tenant, platform, subscription, inventory or POS routes or tenant middleware were found.
- No policies, gates, roles, tenant context or business authorization implementation were found. Existing auth is reusable but does not satisfy ERP authorization by itself.
- Vue pages include Welcome, Dashboard, auth, profile/security/appearance. Existing app/auth/settings layouts and a sizable `resources/js/components/ui` library (Reka UI based), navigation, forms, feedback and account security components are reusable. No ERP workspace, outlet/warehouse or POS views were found.
- Backend conventions are starter `app/Actions`, `app/Concerns`, `app/Http/{Controllers,Middleware,Requests}`, `app/Models`, and `app/Providers`; Phase 2.2 additionally uses approved `app/Core/Tenancy`, `app/Policies/Core`, and existing `app/Concerns` for tenancy infrastructure. resources use `resources/js/{pages,layouts,components,composables,types}`.
- Migrations currently cover users, cache, jobs, passkeys and user two-factor columns. Only `User` business model exists. No ERP schema is present.
- Pest is configured with Unit and Feature suites. `phpunit.xml` uses isolated in-memory SQLite; PostgreSQL behavior/concurrency is not covered by configuration evidence.
- Composer scripts: `lint`, `lint:check`, `types:check`, `ci:check`, and `test`. NPM scripts: `build`, `build:ssr`, `dev`, `check`, `check:fix`, `types:check`. These were inspected, not executed as verification; this is an audit task.

## Compatibility and planning

The installed stack is compatible with the documented Vue/Inertia/Tailwind modular-monolith direction. Fortify auth, verified-email flow, 2FA, passkeys, starter pages/layouts/components, Wayfinder and Pest can be retained. ERP requirements for tenant onboarding/membership, platform separation, RBAC/location authorization, subscription/entitlements, inventory ledger and POS atomic checkout are not implemented in the inspected app. No evidence justifies claiming any ERP PRD requirement complete.

Owner-approved direction: shared relational database/schema with explicit `tenant_id`, global users shared across tenants through membership records, one tenant/company aggregate with multiple branches, verified context from authenticated membership, and query/binding/policy checks plus tenant-aware constraints. Detailed schema, route convention and permission matrix are proposals in `docs/architecture/SAAS_FOUNDATION_DESIGN.md`. The owner superseded PostgreSQL with MySQL 8.x as the development target and authorized skipping Git safety checks for this implementation phase. Current Artisan configuration still reports `pgsql`; local MariaDB 10.11.13 is installed but not reachable, and MySQL 8 is not installed. `pdo_mysql` is loaded. Do not treat MariaDB as MySQL 8. No DB connection or migration was attempted. Redis is not configured as the active cache/queue and no Redis PHP package was detected in direct Composer dependencies; production adoption requires justification and approval.

Recommended module organization, subject to approval before creating base directories:

```text
app/
  Core/
    Tenancy/       (tenant context, membership, tenant-scoped authorization)
    Organization/  (outlets, warehouses, location grants)
  Modules/
    Platform/      (platform admin, feature and plan catalog)
    Subscription/  (subscriptions, invoices, provider integration)
    Inventory/     (catalog, balances, immutable movements, posting actions)
    PointOfSales/  (registers, shifts, sales, payments, returns)
  Http/            (project-wide middleware, requests and controllers per Laravel convention)
```

Keep Laravel's existing `app/Http`, `app/Models` and providers where that preserves current conventions; put domain-specific models/actions/services/requests/policies within approved module paths only if the team accepts that organization. Vue pages/layouts/components remain in existing `resources/js` locations, grouped by domain as needed. Avoid a new generic repository layer or infrastructure package without a demonstrated need.

## Proposed phases

1. SaaS foundation: tenant/membership/context, onboarding/invitations, platform-vs-tenant authorization, roles/location access and audit.
2. Platform plans and landing: published plan versions, feature registry, plan/limit management and public pages.
3. Subscription/billing: snapshots, invoice lifecycle, selected gateway sandbox, idempotent verified webhooks and entitlement enforcement.
4. Inventory core: product/catalog, warehouses, balances and ledger, opening/receipt/issue posting.
5. Inventory controls: adjustment approvals, opname, transfers and reports.
6. POS checkout: register/shift, lookup/cart, atomic inventory-integrated sale, payment and receipt.
7. POS controls/reporting: refunds, cash movements, close/reconciliation and reports.
8. Hardening/pilot: tenant/security matrix, PostgreSQL concurrency, gateway sandbox, backup/restore and load evidence.
9. Release: only after production readiness and explicit owner authorization.

The above follows `docs/development/DEVELOPMENT_ROADMAP.md`; phase status remains subject to owner approval and evidence gates.

## Audit evidence

Commands run: `php -v`; `composer show --direct`; `npm ls --depth=0`; `php artisan --version`; `php artisan route:list --except-vendor`; `php artisan config:show database.default`; `php artisan config:show cache.default`; `php artisan config:show queue.default`; `git status --short --branch`; `git rev-parse --show-toplevel`; `git rev-parse --short HEAD`; read-only file listings and source/config reads. Git commands failed as noted. No test, build, lint, migration, or database query was run.

Files inspected include root `AGENTS.md`, `START-HERE.md`, `composer.json`/lock, `package.json`/lock, Vite/TypeScript/Boost/MCP/PHPUnit/database config, Laravel bootstrap/routes/auth model/provider/middleware, all app/database/routes/tests file paths, Vue pages/layouts/components, all three PRDs, master plan, architecture docs, development roadmap/DoD/standards/testing strategy, and the four progress documents. See final audit response for exact scope and limitations.

## Update record

2026-12-24 — repository audit against HEAD could not be identified because Git metadata is unavailable. Current local files and installed package versions were inspected. No application source was modified; test/build/lint not run. Open decisions and blockers are recorded in `DECISIONS.md` and `KNOWN_ISSUES.md`.

2026-12-24 — Phase 1.1 revalidation reconfirmed installed versions. `.git` is an empty directory with no readable `HEAD` or `config`; `git status`, `rev-parse --show-toplevel`, and `rev-parse --is-inside-work-tree` all fail. No source/config comparison against Phase 0 is possible. `.env` file size/modified-time metadata differs from the earlier Phase 1 listing; contents were not read. PostgreSQL preflight: psql client 16.10 is present, `pg_isready` reports no response, no PostgreSQL server binary is on PATH, and PHP has no `pdo_pgsql`/`pgsql`. Current local DB configuration was not changed and no DB connection was attempted. No RyuPOS-named backup was found in the bounded workspace check; no owner-designated recovery source is known. Architecture direction is recorded in `DECISIONS.md` and detailed decisions in `docs/architecture/SAAS_FOUNDATION_DECISIONS.md`.


2026-12-24 — Phase 1.2 environment recheck: Linux Mint 22.2 / Ubuntu 24.04 base, PHP CLI 8.3.37. Artisan now reports `pgsql`, but PHP loads only PDO MySQL, PostgreSQL 16.10 cluster `16/main` is down, `pg_isready` reports no response, and no `postgresql-18` apt candidate is present in current sources. PostgreSQL 18 is the owner-approved target; it is not provisioned. `.env` contents were not read. No system package, service, DB, app configuration, migration, test or Git metadata was changed. See `docs/architecture/ENVIRONMENT_READINESS.md`. Path-based tenant routes and distinct per-branch role ability are owner-approved; exact role cardinality/permissions remain pending.


2026-12-24 — Phase 2.1 owner decision: MySQL 8.x replaces the earlier PostgreSQL 18 target for current development; Git/GitHub baseline checks are explicitly deferred. Recheck found only MariaDB 10.11.13 server packages installed, no working local socket, and no installed MySQL 8 server. Artisan still resolves `pgsql`; `migrate:status` failed with `could not find driver`. PHPUnit remains SQLite `:memory:`. No database config, service, package, schema or source was changed. Phase 2.1 is blocked pending an approved available MySQL 8 server and isolated test database.


2026-12-24 — Phase 2.1 implementation update: the MySQL connection was configured as default, a separate `ryupos_test` database was created and selected in PHPUnit, and six additive core schema migrations were applied to `ryupos`. Final targeted Pest run passed (7 tests, 34 assertions); Pint passed. Local engine is MariaDB 10.11.13.


2026-12-24 — Phase 2.2 implementation update: tenant/branch route context, active membership and branch-role validation, tenant-aware model scope/write protection, policies and permission gate were implemented. Full Pest suite passed (60 tests, 255 assertions); Pint passed. No migrations, package changes or database configuration changes were made.
