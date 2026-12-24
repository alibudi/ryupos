# ERP SaaS — Development Master Plan

Version 1.0 • Draft specification; no repository or feature claimed implemented.

## Product
Single cloud ERP with independent company workspaces. Initial target: retail/UMKM and small distributors in Indonesia. Users register, choose a plan, pay, configure outlet/warehouse/product, and operate POS + Inventory. Platform owner can control packages, features, limits and landing-page pricing from Super Admin without a deploy.

### Scope and sources
- [POS & SaaS foundation PRD](PRD/PRD-Point-of-Sales.md), updated for Vue + Inertia.
- [Inventory PRD](PRD/PRD-Inventory-Management.md), updated for Vue + Inertia.
- [Platform & Subscription PRD](PRD/PRD-Platform-Subscription.md), consolidates and elaborates billing rules.
- Architecture/development docs specify implementation practices, not changes to product requirements. When conflicting requirements appear, log a decision and request approval.
- Out of MVP: Procurement, VMS, E-Auction, full accounting, offline POS, native/mobile apps, add-on purchasing and advanced WMS. No empty future modules need to be scaffolded.

## Business model
Fixed company plans, IDR, monthly subscription, optionally yearly/trial. Example Starter Rp100.000/month (1 outlet, 3 users, 1 warehouse) and Business Rp249.000/month (3 outlets, 10 users, 3 warehouses; transfers & multi-outlet reports). Configurable, not validated market pricing. Both include POS + Inventory basics and CSV exports. POS depends on Inventory; add-ons later.

Subscription is separate from POS customer payments. In MVP, POS non-cash payments are manually recorded; subscription payments use one approved gateway and verified webhooks. Hosted checkout preferred. No auto-debit promise; renewals can be invoice based.

## Target stack
| Layer | Choice |
|---|---|
| Application | Existing Laravel Starter Kit Vue + Inertia |
| Frontend | Vue 3, TypeScript, Tailwind, existing component library |
| Persistence | PostgreSQL single shared schema with tenant_id and constraints |
| Auth | Existing starter kit, verified email, server-backed session; MFA for platform admin before production |
| Authorization | Laravel policies/gates + tenant RBAC + entitlements; use compatible package only if approved |
| Jobs/cache | Redis recommended for production; local fallback only when appropriate |
| Payments | One approved Indonesian gateway, adapter, verified webhook |
| Tests | Existing Pest/PHPUnit tooling, frontend typecheck/build, PostgreSQL integration + concurrency, E2E smoke |
| Deployment | Nginx/PHP-FPM or compatible hosting, queue worker, scheduler, HTTPS, backup; specific infra TBD |

Versions and starter paths must be audited from composer/package lockfiles; this kit deliberately does not prescribe latest package versions or migration commands.

## Architecture summary
Laravel modular monolith. Business domains: Tenancy/Organization, Platform, Subscription/Billing, Catalog/Inventory, POS, shared auth/audit/notifications. Vue/Inertia pages for public, platform and workspace. PostgreSQL transaction spans POS sale/payment + stock posting. Tenant context derives from authenticated membership, not browser values. Every tenant-specific lookup, export, file, job, and cache is scoped. Only approved published plan versions are sold; historical paid invoices remain immutable.

## User flows
- Public pricing → registration/verify → tenant → invoice/trial → activation → onboarding.
- Platform admin → draft/edit plan → publish version → public pricing changes → new checkout snapshot.
- Owner → product/gudang/master → stok awal → staff/register → cashier shift → sale/receipt → movement → report.
- Manager → refund/retur approval → atomic reversal of financial and stock effects.
- Billing expiry → block new trading → owner read/export/renew; controlled completion of open shift/dispatched transfer only.
- Future purchasing → approved receipt → Inventory service posts stock without duplicate catalog or billing.

## Implementation sequence
Follow [roadmap](development/DEVELOPMENT_ROADMAP.md): audit, foundation, platform + plans/public, subscription sandbox and payment verification, inventory core and controls, POS checkout and reports, end-to-end hardening, release. Each phase has acceptance gates. Build vertical slices, not every table/empty module upfront.

## Core non-negotiables
Tenant isolation, explicit backend permissions and entitlements, append-only posted inventory ledger, atomic checkout and refunds, server price calculation, idempotency and stock lock/concurrency, immutable plan snapshots, verified payment, auditability and no false completion.

## Decisions still needed after repository inspection
Brand/name/domain, payment gateway provider, exact runtime/installed package versions, target hosting, tax/receipt conventions, discount policy, grace/trial length, data retention, support access policy, onboarding UX, and performance/load target confirmation. Default IDR and Asia/Jakarta display (tenant-configurable timezone). See progress/DECISIONS.md.

## Success measures
Pilot: conversion, activation/time to first transaction, MRR, churn, failed checkout, duplicate payments, ledger discrepancies, physical stock accuracy. No cross-tenant access or double posting may remain on production gate. Revenue prices and commercial targets need validation.

## Start
Read root AGENTS.md and START-HERE.md, use CODEX_PROMPTS.md. All implementation is currently UNVERIFIED until actual repo audit; no starter installed or code generated by this documentation pack.
