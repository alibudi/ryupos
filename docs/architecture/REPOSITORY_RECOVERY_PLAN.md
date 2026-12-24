# RyuPOS Repository Recovery Plan

**Status:** Recovery has not been performed; source implementation remains blocked  
**Date:** 2026-12-24

## Verified state

Current project path is `/var/www/html/ryupos`. `.git` is a directory, but `ls -la .git` shows only `.` and `..`; `.git/HEAD` and `.git/config` are missing or unreadable. These read-only commands fail:

```text
git status --short --branch       → fatal: not a git repository
git rev-parse --show-toplevel     → fatal: not a git repository
git rev-parse --is-inside-work-tree → fatal: not a git repository
```

The project path and working files are present. The initial audit's recorded repository state cannot be compared with current source because no commit/tree is available. `.env` metadata (size/modified time) differs from the earlier Phase 1 listing; its contents were not inspected and must remain secret. No RyuPOS-named backup directory was found in the bounded `/var/www/html` candidate check. Other projects in that parent are not verified backups and must not be used as substitutes. No owner-provided original checkout or backup path is known.

PostgreSQL preflight: `psql` 16.10 and `pg_isready` client tools exist; no `postgres` or `pg_ctl` executable was found on PATH. `pg_isready` reports `/var/run/postgresql:5432 - no response`. PHP reports `PDO`, `pdo_mysql` and `mysqli`, but not `pdo_pgsql` or `pgsql`. This establishes neither a running PostgreSQL server nor PHP PostgreSQL connectivity. Current read-only `php artisan config:show database.default` reports `pgsql`; `.env` contents were not read and the reason for the change from the earlier MySQL observation is unknown. The PHP PostgreSQL driver is absent, and no database connection or query was attempted. PostgreSQL packages 16.10 are installed with cluster `16/main` down; `pg_isready` reports no response. PostgreSQL 18 is the approved target, but is not available from current apt package candidates and is not configured. Full evidence and owner-reviewed provisioning recommendations are recorded in `ENVIRONMENT_READINESS.md`.

## Non-negotiable safeguards

- Leave the existing `.git` directory and working tree untouched. Do not initialize, repair, delete, copy over, reset or clean repository metadata.
- Do not use a sibling project as this repository's history or source.
- Do not overwrite current documentation or source when restoring. This tree may contain user changes that cannot be seen in Git.
- Never print `.env`, credentials, tokens, database URLs or raw remote configuration. A remote URL may itself contain credentials.
- Do not connect to a production/shared database for recovery verification. Any required database backup must be owner-directed and handled through its approved secure process.
- No file copy, backup, restore, clone, checkout, staging or repository initialization was performed for this plan.

## Scenario A — Original valid checkout is available

1. Owner identifies the exact original checkout path and expected repository identity/branch/commit out of band. Do not search unrelated directories for a substitute.
2. First make a protected backup of the current RyuPOS working tree outside this project directory. Review sensitive-file handling before copying; keep any necessary `.env` backup encrypted and access-controlled, never in a shared archive or Git staging area. Record a file inventory/checksum without revealing file contents.
3. Inspect the original checkout read-only: verify it is a Git worktree, branch/commit, and repository identity. Avoid printing credential-bearing remotes. Confirm the original checkout is the owner-designated RyuPOS source.
4. Create a separate recovery worktree/path; do not replace the current directory or copy only `.git` into it. Compare source and docs. Preserve current changes, especially Phase 1 documents and the current `.env` outside source control.
5. Present a file-level merge/recovery proposal. Obtain explicit owner approval before copying or merging anything into the active path. Review the final diff and sensitive-file exclusions before any source task.

## Scenario B — A valid backup is available

1. Owner identifies the backup location, creation date, source identity and whether it contains Git metadata or only files.
2. Make the same protected backup of the current working tree before restore. Verify the supplied backup's checksum/manifest and inspect it in a separate staging directory; do not restore in place.
3. If backup contains valid Git history, verify `.git/HEAD`, object readability and expected repository identity in the staging copy without modifying it. A directory named `.git` alone is insufficient evidence.
4. Compare backup content with the current working tree and identify every current-only file/change. Keep the current tree intact and merge only after owner review; do not replace it wholesale.
5. Confirm database backup/restore is not needed for source recovery unless the owner explicitly identifies an existing DB as part of the task. Do not run migrations or connect to a database.

## Scenario C — No history or backup can be recovered

A new Git repository could provide future change tracking but **cannot recreate prior commit history, branches, authorship, tags or clean-state evidence**. It must not be treated as recovery of the original project history.

Before owner-authorized initialization in a later task:

1. Create and verify a full working-tree backup outside the project; securely protect or separately preserve `.env` and other secrets.
2. Inventory all current project files and identify user changes. Review `.gitignore`, including `.env`, `vendor`, `node_modules`, logs, build artifacts and database files.
3. Preserve `composer.lock`, `package-lock.json`, existing source, tests and approved documentation. Do not rewrite manifests or generate new lockfiles.
4. Decide whether a separate secure database backup is needed based on owner-confirmed data/environment; do not infer or connect to production.
5. Obtain explicit owner authorization to create new history, the repository name/owner and initial branch convention.
6. Only then may a separate implementation task initialize a new repository. Review status and sensitive file exclusions before any staging. Staging and commit require separate authorization under project rules.

## Owner decision required

Please provide one of:

- The exact path to the owner-designated original RyuPOS checkout; or
- The exact location and identity of a valid backup, authorizing read-only inspection; or
- Confirmation that no history/backup exists and explicit authorization for a **separate future task** to create a new repository after the backup and exclusion review.

Owner override (2026-12-24): Git/GitHub integration and baseline checks are deferred for Phase 2.1. This supersedes the source-change block above for that phase only. Do not initialize, recover, stage, commit, push, or otherwise modify Git metadata. The missing Git baseline remains a limitation for diff and recovery evidence.
