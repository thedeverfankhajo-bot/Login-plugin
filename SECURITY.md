# Security Policy

## Supported releases

Security fixes are applied to the latest supported release on the `main`
branch. Users should update to the latest verified release unless a maintainer
provides different instructions.

## Reporting a vulnerability

Please do not publish exploitable details in a public issue.

1. Use GitHub's **Report a vulnerability** flow for this repository when it is
   available (Security → Advisories → Report a vulnerability).
2. If private vulnerability reporting is unavailable, contact the repository
   owner through the GitHub profile and request a private disclosure channel.
3. Include the affected release/commit, PocketMine-MP and PHP versions, impact,
   reproduction steps, and any relevant sanitized logs.

Do not include passwords, password hashes, player UUIDs, database files, access
tokens, or other personal data in a report unless strictly necessary. Redact
sensitive values from logs.

## Response expectations

The maintainer will make a best effort to acknowledge valid reports, assess
severity, coordinate a fix, and publish an advisory when appropriate. No
guaranteed response or remediation SLA is offered for this community project.

## Security design and limitations

- Password hashing and verification run in asynchronous PocketMine tasks.
- Argon2id is preferred when the PHP runtime supports it; otherwise the
  runtime's `PASSWORD_DEFAULT` algorithm is used.
- Account queries use SQLite prepared statements.
- Login failures are rate-limited with persistent per-account and per-IP lockout state.
- Per-IP identifiers are HMAC-SHA-256 digests using a random local `security.key`
  file. Raw client IP addresses are not persisted by this plugin.
- One successful account login does not reset the shared-IP failure counter;
  players behind the same NAT share that network's rate-limit budget.
- Allow-listed security audit events record account UUID, event name, and time;
  passwords, hashes, raw IPs, and form payloads are excluded.
- Audit rows are automatically deleted after 90 days by default (configurable
  from 1 to 365 days). Expired IP rate-limit rows are also cleaned up.
- Protect and back up `security.key` together with the SQLite database. Replacing
  the key changes IP identifiers and resets existing per-IP rate-limit state.
- Unauthenticated gameplay actions are restricted until authentication, including item pickup/use, buckets, entity interactions, creative block picking, flight toggles, projectile launch, and outgoing as well as incoming damage.
- Bedrock CustomForm does not provide a true masked password input. A password
  may be visible on the player's device while typing.
- Offline-mode server identity cannot prove ownership of a Minecraft account.
- Automated CI is not a substitute for an independent security audit.

Please keep the plugin data directory and database backups private and
accessible only to trusted server operators.