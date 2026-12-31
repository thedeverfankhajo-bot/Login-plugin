# Changelog

Notable user-facing changes are recorded here. Version numbers follow
[Semantic Versioning](https://semver.org/).

## [4.3.1] - 2026-12-31

### Security hardening
- Reject empty and oversized login submissions before dispatching password verification to an async worker; retain compatibility with legacy accounts that have passwords shorter than the registration minimum.
- Freeze unauthenticated movement using actual coordinates, including movement within a single block.
- Apply restrictive best-effort filesystem permissions to the plugin data directory, SQLite account database, and legacy credential file.

### Validation
- Add regression coverage for empty and oversized login submissions and same-block movement.
- Run PHP syntax checks, deterministic authentication/security tests, PHAR verification, a real PocketMine-MP startup, and two Bedrock protocol clients in CI.

## [4.3.0] - 2026-12-31

### Authentication and security
- Added privacy-preserving per-IP login throttling using a local HMAC-SHA-256 key; raw client IP addresses are not persisted.
- Added allow-listed security audit events without passwords, hashes, raw IP addresses, or form payloads.
- Added configurable security audit retention and scheduled cleanup of expired audit and IP rate-limit records.
- Prevented one successful account login from resetting the shared-IP failure counter for other players behind the same NAT.

### Quality and operations
- Repaired the integration harness for the new security store and network-session API.
- Extended tests for IP HMAC privacy, independent IP limits, shared-IP counter behavior, and retention cleanup.
- Kept PHAR creation, real PocketMine-MP startup, and two-client Bedrock protocol tests in the release gate.
- Updated the GitHub Actions runtime actions to current major versions.

### Compatibility
- PocketMine-MP API 5.
- PHP runtime distributed for PocketMine-MP 5.

## [4.2.0] - 2026-12-22

### Repository and release engineering
- Added a clear proprietary license notice, commercial-use boundary, and commercialization readiness plan.
- Expanded pre-auth restrictions to cover entity attacks, projectile launch/damage, item use/pickup, buckets, entity interactions, creative block picking, and flight toggles.
- Added security disclosure, contribution, support, privacy, and release documentation.
- Added issue templates, pull request guidance, editor settings, and dependency
  update automation.
- Separated continuous validation from tag-based release publication.
- Added version/tag consistency checks and SHA-256 release checksums.
- Tightened GitHub Actions permissions and workflow concurrency.

### Validation
- Retained deterministic multi-player plugin callback and SQLite tests.
- Retained real PocketMine-MP API 5 startup validation.
- Retained two independent Bedrock protocol clients for real packet/form,
  reconnect, password-isolation, and language-persistence checks.

### Compatibility
- PocketMine-MP API 5.
- PHP runtime distributed for PocketMine-MP 5.

## [4.1.0] - 2026-12-22

- Added asynchronous password hashing, verification, and rehashing.
- Added persistent per-player English/Finglish preferences.
- Added real PocketMine-MP API 5 runtime smoke validation.
- Added multi-player and Bedrock protocol test coverage.