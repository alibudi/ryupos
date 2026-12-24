# Security and Operational Baseline

## Threats and controls
| Threat | Control / Verification |
|---|---|
| Cross-tenant IDOR | Context middleware + scoped binding/query + policies + DB tenant relationship constraints; negative tests HTTP, file, export, job |
| Privilege escalation | Platform/Tenant role separation, read/write permissions, outlet grants, entitlement; deny self-grant sensitive privileges |
| Account abuse | Starter authentication, email verification, rate limiting, secure sessions, reset flow, revocation; MFA for platform administrators before production |
| CSRF / XSS | Starter CSRF and cookie protections; escaped Vue interpolation; no arbitrary v-html or untrusted rich HTML; safe URLs and CSP review |
| SQL injection / mass assignment | Param-bound queries, allowlisted filter/sort and validated Form Requests; controlled assignment, never trust IDs/totals |
| Subscription bypass | Effective status + entitlement server checks, atomic limits, preview/checkout validation, signed webhooks, durable idempotency |
| Fraud/duplicate POS | Server compute, shift lock, price policy, payment confirmation, ledger locks, idempotency, auditable refunds |
| File abuse | MIME/size/type allowlist, private storage and scoped download, randomized safe names, scanning/quarantine policy if needed, CSV formula injection protection |
| Sensitive data exposure | Least privilege, minimal props/logs, redact secrets/payment info, protect backups and exports |
| Insecure deployment | HTTPS, production debug disabled, secrets environment/secret manager, dependency audit, restricted DB/user, network and worker config review |

## Payment verification
Provider not chosen yet. Inspect official current docs at implementation: signature algorithm/raw body, accepted final status, amount/minor units, currency, merchant/environment, unique event identity and provider reconciliation. Do not invent endpoints/signature. Store safe event id and processing state. If gateway does not offer signed event, use its documented authenticated verification mechanism before any state change. Apply rate limit/size controls; provider retry-safe responses. Never trust browser callback, manual payment screenshot, or order ID alone.

## Audit
Log actor and target namespace, old/new safe values, reason, date, correlation/tenant; at minimum admin pricing publish, role changes, invite, subscription adjustments/webhooks, inventory postings/reversals, approvals, refund and shift reconciliation. Prevent broad edit/delete privilege, limit tenant access and exclude secret/card/password fields. Operational logs not authoritative transaction ledger.

## Data retention / production
Define legal/contractual retention with owner; expired tenant owner can read/export during communicated retention, no immediate deletion. Backup DB and private objects, encrypt/restrict backup access, test restores with documented RPO/RTO targets before pilot. Monitoring: failed jobs/webhooks, payment mismatch, ledger drift, security events, error rates, uptime. Plan incident response including cross-tenant exposure and notification requirements. No deployment or destructive operations without explicit authorization.
