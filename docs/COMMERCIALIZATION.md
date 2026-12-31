# Commercialization Readiness

This document records the current product packaging and the decisions that
must be made by the copyright holder before accepting payment or promising
service levels. It is not a sales contract or legal advice.

## Product positioning

**RealErfanLogin 4.3.1** is a self-hosted, form-only account gate for PocketMine-MP
API 5 servers. Its differentiators are asynchronous password CPU work, local
SQLite storage, no required FormAPI runtime dependency, no plugin commands,
and independent English/Finglish preferences.

### Intended customers

- Owners of small and medium PocketMine-MP communities.
- Operators who need a login gate without a separate account web service.
- Server administrators who prefer a local database and form-based player UX.

### What the product is not

- A network-wide identity provider or multi-server shared account service.
- A web control panel or managed hosting service.
- A replacement for Minecraft account authentication or secure server hosting.
- A certified security product or independently audited authentication system.

## Current deliverables

- PocketMine-MP API 5 PHAR.
- Versioned GitHub Releases and SHA-256 checksums (for releases created by the
  tag-based workflow).
- Installation, configuration, migration, backup, operations, privacy, and
  security documentation.
- CI validation for syntax, scenario behavior, PHAR packaging, server startup,
  and headless Bedrock protocol flows.
- Version 4.3.1 includes the privacy-preserving per-IP throttling and allow-listed
  audit events introduced in 4.3.0, plus bounded login input, coordinate-precision
  pre-auth movement freeze, and restrictive best-effort local file permissions.
- Proprietary source and binary licensing notice.

## Licensing models to consider

The repository currently grants no general redistribution or commercial-use
rights. A separate written license is required. The following are possible
commercial models for the copyright holder to define; none is currently an
active offer:

| Model | Possible scope | Decisions still required |
|---|---|---|
| Single-server | One production server installation | Server identity, renewal, transfer, and test-server allowance |
| Network | Multiple servers operated by one organization | Server count, shared database rights, and network topology |
| Hosting provider | Installation for multiple unrelated customers | Per-customer licensing, sublicensing, and customer support responsibility |
| OEM / redistribution | Bundling with a server package or another product | Redistribution rights, attribution, update delivery, and liability allocation |

Do not publish prices, guarantees, or license entitlements until the copyright
holder has approved written terms.

## Before accepting payment

- Publish a final commercial license agreement and, if needed, an end-user
  license agreement.
- Define license scope, permitted installations, renewal/termination,
  transferability, redistribution, refunds, and support boundaries.
- Choose a support contact and response expectations.
- Decide whether updates are included and for how long.
- Publish a privacy notice appropriate to the operator's jurisdiction and
  customer relationship.
- Review consumer, tax, and digital-goods obligations with qualified counsel.
- Complete an independent security review if marketing will make security
  assurance claims.
- Resolve or prominently disclose the Bedrock unmasked-password-field
  limitation before marketing the product to high-assurance environments.
- Decide whether an operator dashboard, account administration, and a
  manager-approved password-reset flow belong in a future paid tier. These
  features are not part of version 4.3.1 and must not be
  advertised as available.
- Test on the actual server build and representative Bedrock clients used by
  paying customers.

## Claims that are currently supportable

- Built for PocketMine-MP API 5.
- Form-only player account flow; no plugin commands are declared.
- SQLite-backed account records and prepared statements.
- Password hashing and verification are executed in async worker tasks.
- Argon2id is selected when supported by the runtime; otherwise
  `PASSWORD_DEFAULT` is used.
- CI runs deterministic scenarios, boots a real PocketMine-MP server, and
  exercises form packets with two headless Bedrock protocol clients.
- Per-IP failed-login throttling uses a local HMAC-SHA-256 key; raw IP addresses
  are not persisted by the plugin.
- Security audit rows are allow-listed and automatically purged after the
  configured retention period.

Do not claim universal compatibility, unbreakable security, official Bedrock
UI rendering verification, independent audit completion, GDPR compliance,
or guaranteed uptime/support.

## Release checklist

Use [RELEASE_PROCESS.md](RELEASE_PROCESS.md). Every release must have a
manifest-matching SemVer tag, passing CI, PHAR and checksum assets, accurate
release notes, and a staging installation check.
