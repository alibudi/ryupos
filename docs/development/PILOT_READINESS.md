# Phase 8 — Hardening and Pilot Readiness

**Status: PARTIAL.** Local hardening is implemented and tested. No staging environment is provisioned, so the application is not cleared for a customer pilot or production release.

## Verified in this phase

- Platform administrator routes require confirmed Fortify two-factor authentication when `APP_ENV=production`; local demo access remains available. A production admin without confirmed 2FA is sent to account security setup.
- `inventory:reconcile-balances` compares every tenant/warehouse/product balance with the immutable movement ledger. It supports a tenant filter, returns a failing exit code on drift, logs a critical event, and is scheduled daily at 03:00 Asia/Jakarta.
- An automated pilot journey now covers an authenticated owner opening the dashboard and inventory/POS pages, posting a sale, viewing the receipt, recording a stock-restocking return, and opening reports. The test also checks the final stock ledger reconciliation.
- The MariaDB concurrency test from Phase 6 remains the verified concurrency gate for this owner-approved local engine. It is not evidence of MySQL 8 or PostgreSQL compatibility.

## Environment audit

The checked runtime is local development, not staging: `APP_ENV=local`, `APP_DEBUG=true`, secure session cookie unset, session encryption disabled, queue driver `database`, and mail driver `log`. These values are suitable only for the current local demo context. Do not copy them into staging or production. The current host uses the approved local MariaDB 10.11.13 database and does not provide a deployed service endpoint.

The locked Composer dependency audit could not reach Packagist because DNS/network access was unavailable. `pnpm` is not installed, so the JavaScript dependency audit did not run. These checks are unverified, not clean.

## Staging plan

1. Provision an owner-approved isolated staging host and disposable database. Record PHP, MariaDB/MySQL version, storage, host sizing, region and TLS endpoint. Do not reuse local demo data or production credentials.
2. Configure application secrets through the staging secret store. Set production-mode runtime controls (`APP_ENV=production`, `APP_DEBUG=false`, HTTPS, secure session cookies, session encryption, trusted proxy settings) and verify rendered URLs and cookie flags without printing secret values.
3. Configure a durable queue worker, scheduler, mail transport and log/alert destination. Confirm failed jobs, webhook failures, reconciliation drift and high error rates page the named operator. The scheduler must invoke `schedule:run` every minute.
4. Use Midtrans sandbox credentials and a public staging webhook URL. Verify hosted checkout, signed webhook acceptance, duplicate delivery, amount/currency mismatch rejection, status reconciliation, and that browser return alone cannot activate a subscription.
5. Take an encrypted database and private-object backup using the selected host's supported backup tooling. Restore into a separate disposable database, run migration/status and read-only integrity checks, and record duration, backup age, recovery point, recovery time, and operator. Never test restore over staging or production data.
6. Run the full Pest suite and the multi-process stock concurrency test against the staging database engine. Run a controlled representative pilot workload and record p50/p95/p99, error rate and lock/deadlock rate for POS checkout and 20-item stock posting. PRD targets are p95 ≤2 seconds under the agreed workload; request owner approval before adopting a different target.
7. Complete browser smoke on desktop and mobile: verified login/2FA, owner and cashier workspaces, opening inventory, sale/receipt, return, shift close/report, billing and expiry behavior. Confirm tenant-isolation denial with two unrelated tenants.
8. Review the runbook, alerts, backup restore evidence, security findings and pilot acceptance with the owner. Phase 8 remains partial until all external checks have evidence and no Critical/High security finding remains.

## Current blockers

- Midtrans sandbox credentials and public callback URL are not configured; real sandbox E2E is pending.
- No staging host, mail service, queue worker, alert destination or backup/restore target is available in this workspace.
- Performance targets have not been measured under a controlled 20-cashier pilot workload.
- Dependency advisory audits and browser smoke are unverified.
- Database compatibility beyond the owner-approved local MariaDB 10.11.13 remains unverified.
