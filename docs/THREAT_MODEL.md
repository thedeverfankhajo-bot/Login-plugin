# Security and Threat Model

This document describes the intended security boundary. It is not a formal
security certification or a substitute for a professional review.

## Assets

- Player account UUID and last known name.
- Password hashes and authentication state.
- Failed-login counters and lock timestamps.
- Per-player language preference.
- Server availability and integrity of the login gate.

## Trust boundaries

- The Bedrock client is untrusted. Form responses may be cancelled, malformed,
  delayed, replayed, or submitted in an unexpected order.
- The PocketMine server process and its plugin directory are trusted.
- The SQLite database is trusted only while filesystem access is restricted to
  the server operator and service account.
- Offline-mode player identity is not proof of a genuine Microsoft/Xbox
  account.

## Controls

| Threat | Control | Residual risk |
|---|---|---|
| Password database disclosure | Password hashing; no plaintext password storage | Weak passwords can still be guessed offline after database theft. |
| Main-thread stalls during password work | Hash and verify in async workers | Worker saturation can still increase login latency. |
| SQL injection | Prepared statements and bound parameters | Future SQL changes must preserve this rule. |
| Online password guessing | Persistent per-account and per-IP failed-attempt lockouts with configurable windows; one successful account login does not reset the shared-IP counter | Distributed attacks, shared-NAT collateral lockouts, and account-lockout abuse remain possible. |
| IP address exposure in auth telemetry | IP addresses are HMAC-SHA-256 keyed with a local random secret before persistence | The local secret must be protected and backed up; rotating it resets IP rate-limit identity. |
| Sensitive authentication data in audit logs | Allow-listed event names and timestamps only; no passwords, hashes, raw IPs, or form payloads | Account UUIDs remain personal data and the SQLite file must remain access-controlled. |
| Unauthenticated gameplay | Command/chat/movement, inventory, item use/pickup/drop/consume, block/entity interaction, buckets, flight, projectile launch, and incoming/outgoing damage are cancelled before auth | Every new gameplay-affecting event added by PMMP/plugins must be reviewed. |
| Cross-player state leakage | UUID-keyed authentication, pending-task, and language state | Regressions require multi-player tests. |
| Stale async completion | Per-operation random token and online-player lookup | Shutdown behavior still depends on PocketMine task lifecycle. |
| Client form cancellation | No authentication until successful server-side verification | A cancelled form leaves the player unauthenticated until timeout. |

## Password handling

- Password input is accepted only from the form callback.
- Password length is constrained to 10–72 bytes.
- Password hashing and verification execute in `PasswordTask`.
- Argon2id is selected when available; `PASSWORD_DEFAULT` is the fallback.
- Hash upgrades happen after a successful verification.
- Do not add password values to logs, exception messages, metrics, or analytics.
- The IP throttling key is stored as `security.key` in the plugin data folder; restrict it like the account database.
- Audit events are limited to registration, login success/failure, and password changes. Keep database access restricted because account UUIDs are recorded.
- IP rate-limit rows are purged after the lock and rolling window expire; audit rows are purged after the configured retention period (90 days by default).

Bedrock CustomForm does not expose a secure masked password widget. Players
must be warned that the text may be visible while typing.

## Deployment checklist

- Prefer online-mode authentication and keep the server's identity settings
  stable.
- Restrict filesystem access to the plugin data folder and backups.
- Keep the server and PocketMine-MP runtime updated.
- Back up SQLite using a SQLite-aware process.
- Never publish account databases or unredacted logs.
- Test plugin upgrades on a staging server before production rollout.
- Do not expose administrative database access to untrusted staff.

## Out of scope

- Official Bedrock client visual rendering across device types.
- Cross-server shared account storage.
- DDoS protection, host security, firewall policy, and server operator
  identity management.
- Independent penetration testing, cryptographic certification, or legal
  compliance certification.
