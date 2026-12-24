# Development Status

Phase 2.1 core schema and Phase 2.2 tenant context foundation were implemented on 2026-12-24. Laravel uses the MySQL connection; migrations and integration tests ran against MariaDB 10.11.13. MariaDB 10.11.13 is approved and verified for this local environment. See `PROJECT_BASELINE.md`, `KNOWN_ISSUES.md`, and `ENVIRONMENT_READINESS.md`.

| Phase | Status | Evidence | Next gate |
|---|---|---|---|
| 0 Audit/planning | PARTIAL | Stack and starter facts revalidated 2026-12-24; Git metadata remains unavailable, so tracked changes cannot be assessed. | Restore/provide valid Git metadata when repository review is needed |
| 1 SaaS foundation | PARTIAL | FND-01, FND-02 and FND-04 foundations are implemented. Onboarding/invitations, role administration, audit foundation and last-owner lifecycle are not implemented. | Continue only after owner review |
| 2.1 Core schema foundation | COMPLETE | Six additive migrations applied to `ryupos`; Phase 2.1 tests passed. No Phase 2.1 schema changes were made in Phase 2.2. | FND-03/FND-05 remain |
| 2.2 Tenant context & isolation | COMPLETE | Full Pest suite: 60 tests / 255 assertions passed on `ryupos_test` (MariaDB 10.11.13); Pint passed. Covers context resolution, tenant/branch isolation, switching, permission union and existing auth/schema regressions. | Owner review before Phase 2.3 |
| 2 Platform/plans/landing | NOT STARTED | No implementation | Phase 1 foundation and Phase 2.1/2.2 gates |
| 3 Subscription/billing | UNVERIFIED | None | Phase 2 gate + provider choice |
| 4 Inventory core | UNVERIFIED | None | Phase 3 dependency gate |
| 5 Inventory controls | UNVERIFIED | None | Phase 4 gate |
| 6 POS checkout | UNVERIFIED | None | Phase 5 gate |
| 7 POS controls/report | UNVERIFIED | None | Phase 6 gate |
| 8 Hardening/pilot | UNVERIFIED | None | Must requirements verified |
| 9 Release | UNVERIFIED | None | Owner authorization + release gate |

Phase 0 findings remain historical. For Phase 2.1, the MySQL connection reaches MariaDB 10.11.13. Database `ryupos` contains starter-kit and core schema tables; `ryupos_test` is separately configured for PHPUnit. This does not prove compatibility against MySQL 8.

## Per-slice evidence template
- Phase / slice / PRD IDs:
- Status (PLANNED/UNVERIFIED/IN_PROGRESS/PARTIAL/BLOCKED/COMPLETE):
- Date, commit/ref if available:
- Changed file paths:
- Verified acceptance criteria (evidence):
- Commands run + results (counts/error):
- Unrun / remaining checks:
- Security/limitations:
- Issue/decision IDs:
- Recommended next action:


2026-12-24 — Phase 2.1 preflight: BLOCKED before implementation. Owner explicitly deferred Git checks and selected MySQL 8.x. MySQL client reports MariaDB 10.11.13; `mysqladmin ping` cannot connect to the local socket; MySQL 8 server is not installed. Artisan resolves `pgsql`, and read-only `php artisan migrate:status` fails with `could not find driver`. PHPUnit remains SQLite in-memory. No application files or DB configuration changed.


2026-12-24 — Phase 2.1 implementation: six additive core schema migrations applied to `ryupos` after DDL preview. Dedicated test DB `ryupos_test` verified; targeted Pest suite passed (7 tests, 34 assertions); Pint passed. Runtime engine was MariaDB 10.11.13 using Laravel's MySQL connection. No Git operations performed.


2026-12-24 — Phase 2.2 complete: request-scoped context and path resolution, active membership/branch checks, tenant-aware query/write primitive, policies and permission gate implemented. Existing authentication and Phase 2.1 schema coverage remain green.
