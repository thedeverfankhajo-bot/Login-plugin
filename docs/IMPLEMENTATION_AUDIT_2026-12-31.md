# Repository and Security Implementation Audit

**Review snapshot:** 2026-12-31  
**Reviewed baseline:** `main` at `8fcf2ce4b12dfc819412c7b82a9364e80dd8a52f`  
**Product:** RealErfanLogin, PocketMine-MP API 5

This review is a source-code and repository-structure review. It is not a penetration test, independent security assessment, compatibility certification, or legal opinion.

## Changes in this hardening branch

- Login input is bounded to 1–72 bytes before a password-verification task is queued. The registration minimum is deliberately not imposed on login, so existing legacy accounts with shorter passwords can still authenticate.
- The pre-authentication movement gate compares actual coordinates, not floored block coordinates. Sub-block movement is now cancelled too.
- The plugin data directory, SQLite database file, and legacy `users.yml` file receive restrictive best-effort POSIX permissions. Directory permissions also help protect SQLite WAL/SHM sidecar files.
- Integration tests cover empty/oversized login submissions and movement within the same block.

These filesystem permissions are best-effort and depend on the host operating system, filesystem, service account, and deployment permissions.

## Findings verified in the reviewed baseline

### High: database operations execute synchronously on the server thread

The production implementation stores a `SQLite3` handle in `Main` and performs account reads and writes directly from player event/form handlers. Password hashing is asynchronous, but database reads/writes are not. A slow disk, busy SQLite lock, or expensive database operation can therefore delay the PocketMine main thread.

**Required correction for a production shared backend:** move all account, lockout, recovery, audit, and administration operations behind one asynchronous repository/service layer. All call sites must use callbacks or an equivalent non-blocking mechanism; do not call `waitAll()` during joins or player interactions. Add explicit database-unavailable handling that fails closed for authentication.

### High: the experimental shared-database branch is not a functioning shared account backend

The branch `feature/shared-accounts-admin-recovery` adds `libasynql`, SQL schemas, and a connector initialization path. However, its account methods and security store still use the local `SQLite3` property. The connector is used for schema setup, not for the real account lifecycle. Selecting MySQL in that branch does not make normal account reads/writes shared across servers.

That branch also adds `require_once .../vendor/autoload.php`, while the baseline PHAR builder packages only `plugin.yml`, `LICENSE`, `src/`, and `resources/`. The vendor autoloader and bundled dependency are not included by that builder, so the branch's PHAR packaging is incomplete unless the build process is corrected too.

**Recommendation:** do not merge that branch as-is and do not advertise its MySQL setting as working multi-server account storage.

### High: requested recovery and administration workflows are not implemented in the production baseline

The production player menu supports password change, logout, and language selection. It does not provide:
- An in-game operator account-management dashboard.
- Manager-reviewed password recovery.
- A complete recovery state machine with atomic, expiring, one-time credentials.

Although the experimental SQL schema contains recovery tables/queries and the baseline audit allow-list includes some future administrative event names, that alone does not implement a usable or secure workflow.

### Medium: pre-authentication movement was checked at block precision

The old movement gate compared only `getFloorX/Y/Z()`. That allowed a player to change coordinates without changing blocks. This branch switches to real coordinates and adds a regression test.

### Medium: login input did not enforce the documented 72-byte maximum

Registration and password change enforced a 72-byte maximum, but the login form passed arbitrary input to `password_verify()`. The new guard bounds input before scheduling the worker and rejects empty submissions without logging or echoing the supplied value.

### Medium: account data-file permissions were not explicitly tightened

The baseline restricted the HMAC key file, but did not explicitly tighten permissions on the account database, plugin data directory, or legacy credential file. This branch adds best-effort restrictive permissions. Operators must still enforce filesystem ownership and access controls at the OS/container level.

## Architecture required for the requested V5 features

### 1. Shared multi-server identity database

- Support SQLite as a single-server mode and MySQL/MariaDB as a shared-network mode through the same repository contract.
- Use a dedicated database account with least privilege; reject `root`, empty passwords, and shared mode without validated TLS CA configuration.
- Execute every account/security query through the async database worker pool. The game tick must never wait for network database I/O.
- Add versioned, idempotent migrations and a documented SQLite-to-MySQL migration tool with dry-run, row counts, collision detection, and a protected backup/rollback plan.
- Use UUIDs as the stable account key. Ensure all servers use compatible identity/authentication configuration.
- Share the HMAC secret used for IP throttling across the network, or explicitly configure a shared rate-limit service. Independent local keys do not create a network-wide IP identity.
- Handle race conditions with unique constraints and conditional updates; test concurrent logins, registration, lockouts, password changes, and restarts across at least two live PMMP instances.

### 2. Secure manager-approved password recovery

- A request must not disclose whether an account exists. Apply per-account and per-network rate limits and expire stale requests.
- Store only a cryptographic digest of a high-entropy one-time recovery secret; never store or log the raw secret.
- The recovery state machine must be atomic and explicit: `pending -> approved -> processing -> consumed`, with `denied/expired` terminal states.
- Require an authenticated, allow-listed manager to approve or deny; bind the audit event to both target account and manager UUID.
- Approval must not let a manager view the old password or silently choose a permanent password for a player. The player should set a new password using a one-time, expiring, single-use challenge.
- Use conditional database updates to prevent replay, double approval, concurrent consumption, or stale requests from overwriting a newer password.
- On success, revoke existing sessions where the network architecture permits, clear failed-login locks safely, and record an audit event without secrets.

### 3. In-game account administration

- Expose the panel only to authenticated managers with a dedicated permission and/or configured immutable UUID allow-list. Never authorize by player name alone.
- Separate capabilities: search/view metadata, lock/unlock, recovery approval/denial, and destructive deletion. Require confirmation for destructive actions.
- Do not display password hashes, recovery tokens, IP addresses, or unnecessary personal data in forms.
- Log the acting manager UUID, target UUID, action, and timestamp. Provide paging and bounded search rather than loading the entire account table into a form.
- Define two-person approval or a protected break-glass procedure for high-impact actions where appropriate.

### 4. Commercial and operational maturity

- Define supported PMMP/PHP matrix and test each supported runtime.
- Publish a real migration/upgrade/rollback policy, database backup/restore runbook, incident-response process, and support boundaries.
- Add a MariaDB/MySQL CI service with TLS and multi-instance integration tests, plus concurrency and recovery race tests.
- Audit all bundled third-party dependencies, pin exact versions/commits, include license notices and dependency inventory, and ensure the PHAR contains every required runtime dependency.
- The current proprietary `LICENSE` notice is not a complete negotiated commercial agreement. The copyright holder must approve license scope, redistribution rights, pricing, support terms, warranty/liability language, and applicable privacy/consumer/tax obligations before claiming formal commercial readiness.
- Do not claim security certification, legal compliance, independent audit completion, or guaranteed service levels without the corresponding external evidence and contracts.

## Release and branch hygiene

At the review snapshot, the repository had exactly one published GitHub Release: `v4.3.0`. The main-branch workflow already contains a cleanup step that removes older GitHub Release records after the current version is successfully published/confirmed. That cleanup intentionally preserves Git tags and commit history. No additional release deletion was necessary for this review.

## Remaining release blockers

The shared database, complete recovery flow, in-game administrator dashboard, main-thread database I/O redesign, two-server integration tests, and formal commercial agreement are not implemented by this hardening branch. They must remain unadvertised until code and tests demonstrate them. The present changes are security hardening only.
