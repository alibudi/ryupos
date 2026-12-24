# Development Roadmap — MVP

Each phase is planned, not implemented. Phase 0 audits actual repo before finalizing paths/versions. Start one phase/subtask only after approval and verified dependencies. Requirement IDs refer to PRD tables. Should items are conditional; defer with documented decision. Future modules do not enter MVP.

| Phase | Dependencies | Deliverable & requirement coverage | Required acceptance gate |
|---|---|---|---|
| 0 — Audit & plan | None | Inspect starter, runtime, manifests, git, auth/routes/migrations/tests, DB availability, scripts, existing instructions. Update baseline, decisions, status and blockers. No app code changes. | Accurate baseline with evidence, risks, compatibility, ordered subtasks and owner approval. |
| 1 — SaaS foundation | 0 | Reuse starter auth, email verification, tenant onboarding/membership, invitation, RBAC/location scoping, outlet/warehouse, platform security, audit. | Register/verify, tenant creation/switch, scope, negative cross-tenant and platform role tests; safe invitations. |
| 2 — Platform / plans / landing | 1 | ADM-01..06, ADM-08..09, LAND-01..04; feature registry, versioned draft/publish, plan limits and dynamic marketing pages (billing metrics may be populated in Phase 3). | Admin can configure/publish price; public sees only published/sellable plans; stale price reconfirmation, historical versions unchanged, dependency validation, admin permissions. |
| 3 — Subscription and billing | 2 | SUB-01..11, ADM-07, complete dashboard metrics; sandbox provider, invoice snapshot, reminders, renew, effective state, limits/grace/downgrade and cancellation. | Invalid/duplicate/out-of-order webhook rejected/deduped, valid invoice activates once, expiry/read-only/recovery and atomic usage limits; sandbox reconciliation proven. Provider decision/credentials required, use test double only until available. |
| 4 — Inventory core | 1,3 | INV-01..07, INV-10, INV-14..15 (15 Should): products, categories, units, CSV import, warehouse mapping, thresholds, stock ledger, balances, opening/receipt/issue. | Tenant-scoped SKU uniqueness, balance ↔ ledger reconcile, posting atomic & duplicate safe, low-stock, forbidden warehouse/feature, import validation. |
| 5 — Inventory controls | 4 | INV-08..09, INV-12..13, INV-16..17 (16/17 Should): adjustment, approvals, opname snapshots, transfers & reports. | Reject stale opname, unauthorized adjustment, transfer in-transit and duplicate receipt, package restriction, report export. |
| 6 — POS checkout | 4,5,3 | POS-01..07: register, shift open, product search/scan, Vue cart, checkout, manual payment, receipt/history; INV-11 integration. | Sale 2 from 10 yields 8, rollback on failure, duplicate request returns same sale, real PostgreSQL concurrent sale of final item: one success; authorized cash shift and print. |
| 7 — POS control/report | 6 | POS-08..10, POS-11 optional; refund/return, close shifts, cash in/out, accurate net sales reports, CSV export. POS-12 Should later. | Refund ≤ original qty/amount, restock only eligible item, role denies unauthorized refund, reconciliation mathematically correct, reports isolate tenant/outlet, closed shift blocks checkout. |
| 8 — Hardening / pilot | 1–7 | End-to-end journeys, security, performance, operational cleanup/expiry edge cases, audit, backup + restore, observability, deploy staging plan. | Required tests pass including PostgreSQL concurrency, no critical/high security findings, no ledger divergence, gateway sandbox E2E + production readiness signoff. Baseline p95 targets validated or owner approves documented alternative. |
| 9 — Release | 8 | Prepare authorized environment, HTTPS, workers/scheduler, prod gateway onboarding, rollback/runbook, user docs, support, pilot metrics. | Explicit owner release approval; verify actual production configuration via safe smoke tests; no production writes without authorization. |

## Phase 1 foundation slices

These slices are children of Phase 1 and preserve the canonical phase numbering above. They are proposed planning units, not implementation status. The first code slice is `Phase 1 / FND-01`; do not label it “Phase 2.1” because Phase 2 is already Platform / plans / landing.

| Slice | Scope | Gate |
|---|---|---|
| FND-01 Core schema foundation | Tenant/company aggregate, branches, memberships, scoped role/permission assignment schema and tenant-aware constraints; only after exact schema approval | Valid Git baseline; PostgreSQL 18 + `pdo_pgsql`; isolated DB; owner-approved migration plan |
| FND-02 Context and tenant routes | Route tenant resolution, branch context, request-scoped context and explicit query/binding/policy enforcement | FND-01 accepted; cross-tenant negative tests |
| FND-03 Membership and invitations | Tenant onboarding, membership lifecycle, invite acceptance/revocation and safe tenant switching, reusing Fortify | FND-02 accepted; email verification and concurrency cases agreed |
| FND-04 Scoped authorization | Tenant role and per-branch role assignments, policy checks, platform separation and last-owner invariant | Permission catalog/cardinality approved; tenant/branch matrix tests |
| FND-05 Audit foundation | Audit events for sensitive foundation mutations, restricted reads and redaction | Audit fields, access and retention policy approved |
| FND-06 Foundation acceptance | PostgreSQL isolation, route, membership, invitation, authorization, audit and concurrency suite | Relevant checks pass on PostgreSQL 18; no critical blocker; evidence recorded |

## Subtask practice
For each phase:
1. inspect actual implementation and verify dependencies.
2. Split into vertical slices with DB changes, business service, authorization, UI and tests together.
3. Obtain approval for stack, new deps, sensitive migration or gateway decisions.
4. Implement one reviewed slice; keep unrelated docs and code unchanged.
5. Execute tests/format/lint/typecheck/build according to repo scripts. Review requirements + security + migration safety.
6. Update evidence in progress docs and mark accurate status; owner reviews before next phase.

Phase 3 may build provider-neutral contract and fake adapter first, but cannot be called complete or production-ready until real gateway sandbox verification. Phases 4–7 can use explicitly test-only seeded entitlements in dedicated local/test environments; do not implement fake billing bypass in production.

## Beyond MVP
Procurement PR/RFQ/PO/GR, Vendor portal/qualification, E-Auction, accounting, offline POS, native apps, add-ons. New PRDs and security/scalability review required. Leverage existing tenant, entitlement, audit and stock posting service. No implementation now.
