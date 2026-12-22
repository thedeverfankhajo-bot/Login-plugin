# RealErfanLogin 4.1.0

Secure, form-only account authentication for PocketMine-MP API 5.

**Author:** RealErfanPM  
**Repository:** https://github.com/thedeverfankhajo-bot/Login-plugin

## Main features

- Registration and login open automatically when a player joins.
- No plugin commands are registered. All account actions use Bedrock forms.
- Per-player English or Finglish language preference, stored in SQLite and retained across sessions.
- Password confirmation during registration.
- Password change and logout in the in-game account menu.
- UUID-based account identity.
- SQLite database with prepared statements, WAL mode and persistent failed-login counters.
- Password hashing, verification, and rehashing run in PocketMine asynchronous worker tasks, not the server tick thread. Argon2id is used when supported; otherwise PHP's `PASSWORD_DEFAULT`.
- Automatic password-hash upgrades after successful login.
- Configurable failed-login limit, lock duration and authentication timeout.
- Unauthenticated players cannot chat, run commands, move, interact, perform inventory transactions, break/place blocks, drop or consume items, or take damage. Inventory transaction cancellation covers slot moves, splits, drags and creative inventory actions.
- Legacy `users.yml` password hashes are migrated after a successful login.
- No external FormAPI dependency.

## Form-only operation

There are no `/login`, `/register`, `/logout`, or password-management commands. The plugin does not declare any commands in `plugin.yml`.

1. New players receive the registration form on join.
2. Existing players receive the login form on join.
3. After successful authentication, the account menu provides password change and logout.
4. Logging out immediately returns the player to the login form.

## Requirements

- PocketMine-MP API 5.
- PHP runtime with the SQLite3 extension.
- PHP password hashing support.

## Configuration

The plugin copies `resources/config.yml` into its data folder on first start.

```yaml
max-login-attempts: 5
login-lock-seconds: 300
authentication-timeout-seconds: 120
default-language: english
```

Values are bounded internally to prevent unsafe or unreasonable settings. `default-language` selects the initial language for new accounts (`english` or `finglish`); each player can change their own preference from the account form menu.

## Database and migration

Account records are stored in:

`plugin_data/RealErfanLogin/accounts.sqlite3`

Back up this database before upgrades or server moves. SQLite is local to one server instance; it does not synchronize accounts across multiple servers.

If a previous installation has `users.yml`, the matching legacy password hash is copied to SQLite when the player successfully logs in. Keep a backup of `users.yml` until all legacy accounts have migrated.

## Password and security notes

- Passwords are never passed as command arguments because the plugin has no commands.
- Passwords are stored as password hashes, never as plaintext.
- SQL statements use bound parameters.
- Login failures are rate-limited and lockout state survives restarts.
- Unauthenticated players are restricted until they complete authentication.
- Use strong, unique passwords and restrict filesystem access to the plugin data directory.

**Bedrock form limitation:** the Bedrock CustomForm protocol does not provide a true password-masked input field. The password is not sent through chat or command arguments, but it may be visible in the form field on the player's device while being entered.

**Identity note:** UUID authentication depends on the server's identity configuration. For online-mode servers, keep the server authentication configuration secure. Offline-mode servers cannot independently prove ownership of a Minecraft account; use a trusted network and protect access to the server.

GitHub Actions performs two separate automated checks:

- `tests/integration.php` runs deterministic multi-player scenario tests for registration, form cancellation, weak/mismatched passwords, async registration and login, failed-login lockout, password changes, reconnects, per-player language persistence/isolation, logout, quit cleanup, and unauthenticated gameplay restrictions. These tests use simulated Player objects and lightweight API/event stubs; they exercise the plugin callbacks and SQLite state but do not emulate a real Bedrock network client.
- The runtime smoke test boots an actual PocketMine-MP API 5 server with the built PHAR installed and verifies that the plugin enables without startup exceptions.

The live network test starts two independent RakNet/Bedrock protocol clients (`bedrock-protocol`) against the PocketMine server. Both receive actual `ModalFormRequest` packets and submit registration, login and language-menu responses using `ModalFormResponse`; they disconnect/reconnect and verify password isolation plus per-player language persistence. This exercises real UDP/RakNet transport, Bedrock packet serialization, PocketMine sessions, plugin form handling, async password workers and SQLite rather than mocked Player objects.

**Scope boundary:** these are headless protocol clients, not the official Minecraft Bedrock application. CI verifies that valid Bedrock form packets are delivered and answered correctly, but it does not render pixels or verify visual layout on a physical phone, console or PC screen. That final visual check still requires an actual Bedrock game client or device automation. These checks are also not an independent security audit.

## Build

Requires PHP CLI with the Phar and SQLite3 extensions:

```bash
php -d phar.readonly=0 tools/build-phar.php
```

The output is `build/RealErfanLogin.phar`. GitHub Actions lints PHP, checks required extensions, builds and verifies the PHAR on pushes to `main` and manual dispatches. Version tags attach the PHAR to a GitHub Release.

## Language

All player-facing messages and form labels are written in English and Finglish. No Persian-script text is used.
