# SaaS Foundation Environment Readiness

**Phase:** 1.2 — readiness preflight only  
**Date:** 2026-12-24  
**Status:** BLOCKED for PostgreSQL implementation/testing; no environment changes made

This report records read-only local observations. It does not prove the configured database is reachable, identify production infrastructure, or authorize package, service, or configuration changes. `.env` contents were not read.

## Verified local state

| Area | Observation | Evidence and limit |
|---|---|---|
| OS | Linux Mint 22.2, Ubuntu 24.04 Noble base | `/etc/os-release` |
| PHP | PHP CLI 8.3.37; loaded config `/etc/php/8.3/cli/php.ini` | `php -v`, `php --ini` |
| PDO extensions | `PDO`, `pdo_mysql`, `mysqli`, `mysqlnd` loaded; no `pdo_pgsql` or `pgsql` | `php -m`; PDO driver list is `mysql` |
| Laravel DB default | Artisan reports `pgsql` | `php artisan config:show database.default`; reports configured value only, no connection attempted |
| PostgreSQL client | `psql` 16.10 and `pg_isready` available | Client tools only do not establish server readiness |
| PostgreSQL server | PostgreSQL 16.10 packages installed; cluster `16/main` is `down`; `/var/run/postgresql:5432` returns `no response` | `dpkg-query`, `pg_lsclusters`, `pg_isready`; server was not started |
| PostgreSQL 18 availability | No `postgresql-18` apt candidate in currently configured sources | `apt-cache policy`; official PGDG apt source is not configured |
| Driver package | `php8.3-pgsql` has an apt candidate but is not installed | `apt-cache policy`; no package action taken |
| Test configuration | PHPUnit uses SQLite `:memory:`; `.env.example` defaults to SQLite | Config file inspection only; no tests run |
| Network/service manager | `systemctl is-active postgresql` could not query systemd because bus access is restricted | This is not evidence of service state; cluster status is separately shown as down |

The Artisan default differs from the earlier Phase 0 MySQL observation. The source of that configuration change is unknown because `.env` was deliberately not inspected. The current configuration is not connectable based on the missing PDO driver and unavailable server response. No DB connection or database query was attempted.

## Target and compatibility

The owner-approved target is PostgreSQL 18 for production and PostgreSQL integration testing. Laravel 13 documents support for PostgreSQL 10.0 and newer; this framework support statement does not establish application compatibility or local readiness. PostgreSQL 18 is in the community support window through November 14, 2030. Use a current PostgreSQL 18 minor when an owner-approved environment is provisioned. [Laravel 13 database documentation](https://laravel.com/php/docs/13.x/database) · [PostgreSQL versioning policy](https://www.postgresql.org/support/versioning/)

The repository's inspected migrations use Laravel Schema Builder and conventional IDs/foreign keys, but that static fact is not a PostgreSQL migration test. Tenant composite constraints, indexing, transaction locking, collation/normalization, JSON behavior and concurrency must be verified on PostgreSQL 18 before claiming readiness.

## Owner-reviewed provisioning sequence (not executed)

1. Confirm whether this Mint workstation is an approved development host and who owns its package/service changes. Confirm whether an existing PG16 cluster contains any owner data; do not start, upgrade or modify it as a shortcut.
2. Confirm the supported Ubuntu Noble/PHP 8.3 package source and official PostgreSQL PGDG repository instructions. Current apt sources offer no PostgreSQL 18 package candidate. The official PostgreSQL Ubuntu instructions describe adding PGDG for supported Ubuntu releases; adding a repository changes system package trust and needs explicit environment approval. [PostgreSQL Ubuntu installation instructions](https://www.postgresql.org/download/linux/ubuntu/)
3. After explicit approval, provision PostgreSQL 18 and the matching PHP 8.3 PostgreSQL extension using the approved source. The current Ubuntu Noble package index lists `php8.3-pgsql`; no package was installed during this preflight. [Ubuntu Noble php8.3-pgsql package](https://packages.ubuntu.com/noble-updates/amd64/php8.3-pgsql)
4. Establish separate disposable development and integration-test databases/credentials with least privilege. Confirm the existing PG16 cluster is not repurposed or upgraded without an approved backup and recovery plan. Do not point tests at production/shared data.
5. In a separate approved configuration task, reconcile Laravel runtime/test configuration with the approved PostgreSQL environment without printing `.env` secrets. Preserve SQLite only for fast portable tests if useful; PostgreSQL must cover composite constraints and concurrency.
6. Verify the selected server and PHP driver versions, run connectivity checks against the disposable database, inspect Laravel's resolved connection without exposing credentials, then execute only reviewed additive migrations and PostgreSQL-specific security tests after implementation is approved.
7. Document rollback/restore, package updates, service startup, database backup and test database isolation before relying on the host.

The following are examples of future administrative actions for an owner-approved environment task, not commands run or authorization to run them:

```sh
# After adding the official PGDG source through its documented process:
apt-cache policy postgresql-18

# Only after source, package, host, and existing cluster impact are approved:
sudo apt install postgresql-18 php8.3-pgsql
```

Do not run `pg_upgrade`, start/modify the existing PG16 cluster, alter Laravel configuration, run migrations, create databases, or use `migrate:fresh` as part of this design/readiness phase.

## Readiness gate

**Current result: BLOCKED.** Required before DB-dependent foundation implementation:

- Owner confirms host ownership and safe treatment of the existing PG16 cluster.
- PostgreSQL 18 server and PHP `pdo_pgsql` are provisioned from approved sources.
- Disposable PostgreSQL 18 development and test databases are available and isolated.
- Runtime and PHPUnit connection configuration are explicitly approved and verified without exposing secrets.
- PostgreSQL composite-FK, uniqueness, locking and concurrent owner/invitation tests are designed and can run on the target major.
- Repository recovery restores a valid reviewable Git baseline before source/migration/config changes.

No package install, service start, database connection, query, configuration change, migration or test was performed for this report.
