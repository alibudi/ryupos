# Codex Prompt Playbook

Use the following prompts in Codex with project root open. AGENTS.md and docs/ remain repository context. Replace placeholders such as [PHASE] or [REQUIREMENT IDs]. Don't ask Codex to implement every phase in one prompt.

## Prompt 01 — Starter audit and planning (first session)
```text
Act as a senior Laravel SaaS engineer. Read AGENTS.md, START-HERE.md,
docs/ERP_DEVELOPMENT_MASTER.md, all docs/PRD and the architecture/development docs.

This project uses the existing Laravel Starter Kit Vue + Inertia.
Preserve the installed starter, Vue, Inertia, Tailwind, auth, UI components
and lockfiles. Do not replace it with Blade/Livewire or separate SPA.

Work on Phase 0 only (audit/planning).
Inspect git status, existing instructions, composer.json/lock, package.json/lock,
runtime, auth/routes, migrations, database config without exposing secrets,
current pages/components, test tools and scripts.
Identify existing features with evidence. Verify dependencies and compatibility
without installing software or modifying data. No application code changes,
no migrations, no destructive commands, no production access.

Compare actual repo to PRDs and master plan. Propose incremental slices for Phase 1,
tenant resolver and isolation strategy, plan/entitlement approach, database keys,
UI naming/layout approach, POS-inventory consistency and required tests.
Identify conflicts, provider decisions, constraints and risks. Do not create future modules.
Update docs/progress/PROJECT_BASELINE.md, DEVELOPMENT_STATUS.md, DECISIONS.md,
KNOWN_ISSUES.md based only on observed facts. Update planned docs only to reflect
explicitly approved changes; otherwise list proposed changes for review.

Return actual baseline, current versions, evidence, missing decisions, blockers,
and a step-by-step Phase 1 plan with acceptance criteria.
Wait for approval before implementing.
```

## Prompt 02 — Implement one approved phase/slice
```text
Implement only approved [PHASE] / [SUBTASK] in DEVELOPMENT_ROADMAP.md,
covering [REQUIREMENT IDs]. Read AGENTS.md and relevant PRD, architecture,
testing, progress documents. Reinspect actual code and dependencies.
Do not repeat verified work or implement later phases.

Follow installed Laravel Vue + Inertia starter conventions.
Implement relevant migrations, server business actions, policies, tenant scoping,
entitlement checks, Vue/Inertia pages/components, and tests as needed for this slice.
Preserve unrelated features/lockfiles; no Livewire, new packages or destructive migrations
without approval. Ask before unresolved architecture or business changes.

Run relevant checks only against isolated local/test data. Test negative cases,
tenant leakage, permission, transaction rollback, idempotency, and concurrency if relevant.
Report actual test/build results and blocked/unverified cases, update baseline/status/issues,
map evidence to requirement IDs, and stop before next phase.
```

## Prompt 03 — Independent review, no new features
```text
Review [PHASE] implementation against AGENTS.md, relevant PRD IDs,
architecture, security, testing and DoD. Inspect actual source code, migrations,
Vue pages, tests and git diff. Do not assume completed status is accurate.
Check tenant IDOR (route/input/relationships/cache/jobs/exports), auth/permission,
entitlement, request validation, transaction, lock, race, idempotency, price/money,
audit, provider verification where relevant and UI states.

Run authorized relevant tests in a confirmed isolated environment.
Classify verified findings Critical/High/Medium/Low with file/path and actionable
fix, list passed/failed/unrun evidence and missing acceptance criteria.
Update KNOWN_ISSUES.md, DEVELOPMENT_STATUS.md based on facts.
Do not implement new features or mark COMPLETE if required checks are missing.
Recommend proceed/repair/blocked and wait.
```

## Prompt 04 — Fix verified blockers
```text
Fix only approved findings [ISSUE IDs] from KNOWN_ISSUES.md related to [PHASE].
Reproduce and inspect, write regression tests, implement minimal fix,
run relevant tests, report results and update progress with evidence.
Do not refactor unrelated code, expand scope, modify production or begin next phase.
```

## Prompt 05 — Resume in new Codex session
```text
Read AGENTS.md, master plan, roadmap and progress files.
Inspect current git state, source and test evidence; don't rely on chat memory or
claim next phase automatically. Summarize achieved/partial/blocked and propose
the next smallest approved subtask with acceptance criteria. Await confirmation.
```

## Prompt 06 — Release readiness (after MVP)
```text
Review release gate only. Verify DoD, end-to-end tenant/subscription/POS/Inventory,
PostgreSQL concurrency, real gateway sandbox, security, build, environment,
backup/restore, queue/scheduler, audit and monitoring readiness.
Produce evidence-based readiness report and list blockers.
Do not deploy, access production secrets, run production migrations/payments
or push code without explicit authorization.
```
