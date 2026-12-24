# Coding Standards

## Laravel
- Respect installed starter conventions and lockfile; prefer built-in validation, authorization, Eloquent, migrations and transaction support. Use existing scripts before creating new tooling.
- Thin controllers/handlers; explicit business actions/services own rules. Form Requests validate, policies authorize, service enforces critical invariants also when invoked from job or CLI. Avoid duplicated stock/pricing logic.
- Prefer understandable code, PHP types/enums where supported; stable descriptive English identifiers, consistent tenant scoping, validated filters, safe serialization.
- Use decimal/integer numeric representation for money & quantities. Enumerate status transitions; reject invalid ones; use DB constraints and exceptions with meaningful messages.
- Use pagination and eager-load only scoped relationships; no N+1. Ensure unique IDs/reference/idempotency constraints. Do not make network calls inside long DB transactions. Log safe metadata only; jobs/notifications after commit.
- Migration updates additive by default; review rollback and production data implications separately. Never assume a fresh database or run migrate:fresh on existing project.
- Test seeders/factories synthetic, never privileged hardcoded production credentials.

## Vue / Inertia / TypeScript
- Keep the actual starter layout, route helper, component library and auth pages; inspect installed versions. Prefer Composition API and typed props if existing starter uses TypeScript.
- Inertia handles server pages/navigation and validation; retain appropriate form helpers and CSRF/session conventions. Avoid duplicating SPA routing or auth.
- Shared UI components: field/input/error, page heading, data table (server pagination/filter), confirmation dialog, status label, empty/loading/disabled/error states. Consistent design tokens; responsive workspace and mobile-friendly public page.
- POS: local cart and barcode keyboard focus, clear item qty/error/stock, checkout confirmation with authoritative server result. Show loading and retry-safe outcome, avoid double submit. Print receipt via supported browser flow.
- UI must not trust or calculate authoritative permission, price, stock, payment state, or entitlement. Server validates. Avoid v-html with user content, unsafe links and sensitive props. A11y: labels, focus, contrast, keyboard navigation.
- Keep UI choices deliberate and original, not exact copies of proprietary designs. English code identifiers; user-facing Indonesian copy by default with future translation readiness.

## Git / review
Inspect git status before modifying, no unrelated refactors or generated/build artifacts committed unless repo requires. Do not commit credentials, .env, log dumps, vendor/node_modules. Explain diffs; owner approves commits/pushes/deployment where applicable. Reuse coding style tools installed (Pint, ESLint, Prettier, etc. if present). Record decisions and verified status. Do not install speculative package.
