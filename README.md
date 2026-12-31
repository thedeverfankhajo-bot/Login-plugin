# RealErfanLogin

[![Build and integration tests](https://github.com/thedeverfankhajo-bot/Login-plugin/actions/workflows/build.yml/badge.svg?branch=main)](https://github.com/thedeverfankhajo-bot/Login-plugin/actions/workflows/build.yml)
[![Latest release](https://img.shields.io/github/v/release/thedeverfankhajo-bot/Login-plugin)](https://github.com/thedeverfankhajo-bot/Login-plugin/releases)
[![License](https://img.shields.io/badge/license-proprietary-informational)](LICENSE)

**Secure, form-only account authentication for PocketMine-MP API 5.**

- **Product:** RealErfanLogin
- **Author:** RealErfanPM
- **Current version:** 4.3.1
- **Runtime:** PocketMine-MP API 5 / PHP runtime supplied for PMMP 5
- **Storage:** SQLite, local to one server instance
- **Player interface:** Bedrock forms only; no plugin commands
- **Languages:** English and Finglish, selectable per player

**Official downloads:** [GitHub Releases](https://github.com/thedeverfankhajo-bot/Login-plugin/releases/latest) · **Release notes:** [4.3.1](docs/releases/4.3.1.md)

Repository: https://github.com/thedeverfankhajo-bot/Login-plugin

## Product overview

RealErfanLogin adds an account-registration and login gate to a PocketMine-MP
server. Players register or authenticate through Bedrock forms before they can
use normal gameplay. Password CPU work is delegated to PocketMine asynchronous
workers so hashing and verification do not block the main server tick.

The plugin is designed for server owners who want a self-contained login flow
without a separate FormAPI dependency, chat-based password commands, or
third-party account service.

## Feature set

### Player experience
- Automatic registration form for players without an account.
- Automatic login form for returning players.
- Password confirmation on registration.
- In-game account menu after successful authentication.
- Password change after verifying the current password.
- Immediate logout and return to the login form.
- Independent English/Finglish language selection and persistence.
- No phone number, email address, or external identity provider required.
- No commands registered by this plugin.

### Authentication and storage
- UUID-based account identity.
- SQLite account store with prepared statements.
- SQLite WAL mode and persistent failed-login counters.
- Argon2id when supported by the PHP runtime; `PASSWORD_DEFAULT` fallback.
- Password hashing, verification, and rehashing on asynchronous workers.
- Automatic hash upgrade after successful authentication when the runtime
  reports that a stored hash needs rehashing.
- Per-account failed-login threshold and lock duration.
- Persistent per-IP login throttling with configurable attempt window and lock duration.
- HMAC-SHA-256 IP identifiers; raw client IP addresses are not stored.
- Allow-listed audit events for account registration, successful/failed login, and password changes. Credentials, password hashes, raw IPs, and form payloads are excluded.
- Unauthenticated movement is frozen at coordinate precision, and login inputs are bounded before password verification is queued. Sensitive local files receive restrictive best-effort filesystem permissions.
- Security audit records are automatically retained for a configurable period (90 days by default; 1–365 days).
- Expired IP rate-limit records are periodically cleaned up.
- A successful login does not clear the shared IP failure bucket, so one account cannot reset abuse counters for every player behind the same NAT.
- The local `security.key` file uses restrictive filesystem permissions and must be protected and backed up with the database.
- Legacy `users.yml` hash migration after successful login.
- Player-specific state and language cache keyed by UUID.

### Pre-authentication restrictions
Until authentication succeeds, the plugin blocks player commands and chat,
movement, block/entity interactions, item use and pickup, bucket actions,
inventory transactions, block breaking and placement, creative block picking,
flight toggles, projectile launch and damage, item dropping and consumption,
and incoming damage. Inventory transaction cancellation covers inventory
moves, splits, drags, and creative inventory actions.

### Operational behavior
- Configurable authentication timeout.
- No external runtime FormAPI dependency.
- PHAR build with an explicit inclusion list.
- CI linting, scenario tests, actual PocketMine startup validation, and live
  Bedrock protocol form-flow tests.

## Installation

1. Download `RealErfanLogin.phar` from the
   [latest verified GitHub Release](https://github.com/thedeverfankhajo-bot/Login-plugin/releases/latest).
2. Place the PHAR in the server's `plugins/` directory.
3. Start or restart PocketMine-MP.
4. Confirm that the server log contains:
   `RealErfanLogin enabled: form-only authentication.`
5. Review the generated `plugin_data/RealErfanLogin/config.yml` before opening
   the server to players.

Do not install an unverified PHAR from an unofficial mirror. Download the
PHAR and its checksum into the same directory, then verify the file before
installing:

```bash
sha256sum --check RealErfanLogin.phar.sha256
```

The command must report `RealErfanLogin.phar: OK`.

## Requirements and compatibility

- PocketMine-MP API 5.
- PHP runtime compatible with the installed PocketMine-MP 5 build.
- PHP `SQLite3` extension.
- PHP password hashing support.
- PHP `Phar` extension is required only when building the PHAR yourself.

The project CI currently validates against the PocketMine PHP 8.2 runtime
distribution. Always use the PHP binary shipped/recommended for your exact
PocketMine-MP build rather than substituting an unrelated system PHP binary.

## Configuration

The plugin copies `resources/config.yml` into its data folder on first start.

```yaml
max-login-attempts: 5
login-lock-seconds: 300
authentication-timeout-seconds: 120
default-language: english
ip-max-login-attempts: 12
ip-login-window-seconds: 900
ip-login-lock-seconds: 600
audit-retention-days: 90
```

| Setting | Default | Effective range / values | Description |
|---|---:|---|---|
| `max-login-attempts` | `5` | 3–20 | Failed password checks before an account lock is applied. |
| `login-lock-seconds` | `300` | 10–86400 | Duration of the account lock after the threshold is reached. |
| `authentication-timeout-seconds` | `120` | 30–900 | Time allowed to authenticate after joining. |
| `default-language` | `english` | `english` or `finglish` | Initial language assigned to new accounts. Existing accounts keep their saved preference. |
| `ip-max-login-attempts` | `12` | 3–100 | Failed login verifications allowed from one IP hash within the window. |
| `ip-login-window-seconds` | `900` | 30–86400 | Rolling counter window for IP-based throttling. |
| `ip-login-lock-seconds` | `600` | 10–86400 | Temporary IP lock duration after reaching the threshold. |
| `audit-retention-days` | `90` | 1–365 | How long security audit rows are retained before automatic deletion. |

Values outside the documented bounds are clamped internally. Each player can
change their language from the authenticated account menu. A successful login
does not reset a network-wide IP failure counter; players sharing a NAT may
therefore share its rate-limit budget. Tune IP thresholds for the network size
and expected concurrency.

## Player flow

1. A new player joins and receives the registration form.
2. The player enters a password and confirms it.
3. Password hashing runs asynchronously; successful registration creates the
   account and opens the account menu.
4. Returning players receive the login form. Failed attempts are counted and
   may temporarily lock the account.
5. Authenticated players can change their password, select their language, or
   log out from the account menu.
6. On logout, authentication is revoked immediately and the login form returns.

Passwords must be between 10 and 72 bytes. Use a unique password that is not
shared with another server or service.

## Data, backup, and migration

The account database is stored at:

`plugin_data/RealErfanLogin/accounts.sqlite3`

The database contains player UUID, last known player name, password hash,
failed-login state, timestamps, and language preference. It is local to one
PocketMine server instance; it is not a cross-server identity database.

### Backups
- Stop PocketMine-MP before copying the SQLite database and its companion WAL
  files, or use a SQLite-aware backup procedure.
- Keep backups in a private location with access restricted to trusted
  operators.
- Test restoration on a staging server before relying on a backup.
- Never attach account database files to public issues or support requests.

### Legacy migration
If the plugin data folder contains `users.yml`, matching legacy password
hashes are migrated to SQLite as players successfully log in. Keep a protected
backup of `users.yml` until all expected accounts have migrated and the new
database has been backed up. Do not delete the legacy file prematurely.

### Server moves
Move the database only while the server is stopped and preserve the original
file as a backup. UUID identity depends on server authentication configuration;
changing online/offline identity settings can change player UUIDs and prevent
existing accounts from matching.

## Security model and limitations

Security controls include asynchronous password CPU work, password hashes
rather than plaintext storage, prepared SQL statements, persistent per-account
and per-IP login lockouts, HMAC-protected IP identifiers, a credential-free
audit trail, UUID account keys, per-player session state, and gameplay
restrictions before authentication.

Important limitations that server owners must understand:

- **Password field visibility:** Bedrock CustomForm does not provide a true
  masked password input. A password may be visible on the player's device while
  typing. The plugin does not send passwords as chat messages or command
  arguments, but this UI limitation remains.
- **Offline mode:** Offline-mode servers cannot independently prove ownership
  of a Minecraft account. Use a trusted network and protect server access.
- **Local database:** SQLite does not synchronize accounts between multiple
  server instances. A network-wide authentication service would require a
  separately designed shared identity backend.
- **Headless clients:** CI uses real RakNet/Bedrock protocol clients, but they
  do not render the official Minecraft UI. Device-specific visual verification
  remains a manual staging check.
- **No certification claim:** Automated checks are not a penetration test,
  independent security audit, or guarantee against compromise.

See [SECURITY.md](SECURITY.md) for vulnerability reporting and deployment
security notes, and [PRIVACY.md](PRIVACY.md) for the local data inventory and
retention boundary.

## Quality assurance

The GitHub Actions workflow validates the product through multiple layers:

1. PHP syntax checks and a guard that password hashing/verification do not run
   inside the main plugin class.
2. Deterministic multi-player integration scenarios in
   `tests/integration.php`, using simulated Player objects and SQLite.
3. Security-store tests for HMAC privacy, IP throttling, shared-network counter
   behavior, and automatic retention cleanup in `tests/security-store.php`.
4. Form-only manifest validation and PHAR content verification.
5. A real PocketMine-MP API 5 server boot with the built PHAR installed.
6. Two independent `bedrock-protocol` clients that connect over RakNet/UDP,
   receive actual form request packets, submit registration/login/language
   responses, reconnect, and verify password isolation and per-player
   language persistence.

The integration harness and wire-protocol tests complement each other; neither
renders or inspects the official Bedrock application's visual layout.

## Build from source

Use the PHP CLI binary compatible with PocketMine-MP 5 and ensure `Phar` is
enabled:

```bash
php -d phar.readonly=0 tools/build-phar.php
sha256sum build/RealErfanLogin.phar
```

The build script reads the plugin version from `plugin.yml`, validates the
form-only manifest, and packages only the runtime manifest, source, resources,
and license notice. Generated PHAR files are intentionally excluded from Git.

## Releases and versioning

- `plugin.yml` is the canonical source for the plugin version.
- Pull requests run the full validation suite but never publish releases.
- A successful push to `main` publishes a release only when its version tag
  does not already have a GitHub Release. The workflow creates the matching
  `vX.Y.Z` tag and publishes the PHAR plus its SHA-256 checksum.
- Pushing an existing, matching `vX.Y.Z` tag also runs the release workflow.
- The workflow refuses a tag that does not match `plugin.yml`; it never moves
  an existing version tag.
- A version bump merged into `main` is therefore an explicit release action.
- Versions follow Semantic Versioning. Breaking behavior or database migration
  changes must be documented in CHANGELOG.

See [CHANGELOG.md](CHANGELOG.md), [the 4.3.1 release notes](docs/releases/4.3.1.md),
and [RELEASE_PROCESS.md](docs/RELEASE_PROCESS.md).

## Licensing and commercial use

RealErfanLogin is proprietary software. Public source visibility does not grant
permission to redistribute, sublicense, resell, bundle, or use the plugin as
part of a commercial service. Commercial deployment, redistribution, or
integration requires a separate written license from the copyright holder.

See [LICENSE](LICENSE), [SUPPORT.md](SUPPORT.md), [CODE_OF_CONDUCT.md](CODE_OF_CONDUCT.md), and the [commercialization readiness notes](docs/COMMERCIALIZATION.md). This repository does not currently
promise a paid support SLA, hosting service, or enterprise warranty.
The licensing text is a project notice and is not legal advice.

## Support

- Bug reports and feature requests:
  https://github.com/thedeverfankhajo-bot/Login-plugin/issues
- Security disclosures: follow [SECURITY.md](SECURITY.md).
- Support boundaries and commercial enquiries: [SUPPORT.md](SUPPORT.md).

When requesting help, provide plugin version, PocketMine-MP build, PHP version,
and sanitized logs. Never share passwords, password hashes, UUID lists, tokens,
or the live SQLite database.
