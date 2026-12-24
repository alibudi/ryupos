# Definition of Done

A phase/subtask is not complete unless its applicable criteria are verified:
- [ ] Approved phase scope and requirements identified; no future feature or unapproved dependency.
- [ ] Actual feature and UI work end-to-end against real server persistence; no placeholder success, fake billing or dummy pricing in production.
- [ ] PRD IDs and acceptance scenarios covered; any Should deferral documented and approved.
- [ ] Tenant/location isolation and server authorization/entitlement on all applicable routes, writes, reads, jobs, exports, and files.
- [ ] Validation, status transitions, fixed precision calculations, transaction rollback, idempotency and concurrency safe where relevant.
- [ ] Audit, safe errors, empty/loading states, accessibility and responsive UX appropriate.
- [ ] Migrations reviewed and tested in isolated DB; no data-destructive operations without approval.
- [ ] Relevant automated tests executed successfully, including PostgreSQL concurrency where required; frontend build/typecheck/lint per available scripts.
- [ ] Manual smoke evidence on key journey if feasible; unverified items documented.
- [ ] Security review: no known Critical/High issue blocking release, no secret/data exposure.
- [ ] Documentation and progress updated based on paths/results; changes reviewed, no unrelated rewrites.

Status vocabulary:
- PLANNED: unstarted design.
- UNVERIFIED: actual state not inspected/proven.
- IN_PROGRESS: implementation underway.
- PARTIAL: some acceptance criteria unmet.
- BLOCKED: dependency, missing decision or required check prevents progress.
- COMPLETE: all required gates satisfied with evidence.

If tests cannot run or provider sandbox inaccessible, mark PARTIAL/BLOCKED/UNVERIFIED as appropriate; never mark complete. Release requires authorization, verified security, real sandbox, backups and production readiness—not just compilation.
