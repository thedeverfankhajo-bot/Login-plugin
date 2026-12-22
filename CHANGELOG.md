# Changelog

Notable user-facing changes are recorded here. Version numbers follow
[Semantic Versioning](https://semver.org/).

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