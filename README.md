# RealErfanLogin

Secure registration and login plugin for **PocketMine-MP API 5**.

## Features
- Password hashing using Argon2id when supported, otherwise PHP's secure default.
- Password verification with automatic hash upgrades after successful login.
- Registration, login, logout and password-change commands.
- Configurable failed-login limit, temporary lockout and authentication timeout.
- Blocks chat, movement, commands, interaction, block changes, item dropping/consumption and damage until authenticated.
- YAML account storage in the plugin data folder.
- GitHub Actions workflow builds and validates a PHAR on every push to `main`; tagged releases attach the PHAR.

## Commands
- `/register <password> <confirm-password>` (minimum 8 bytes)
- `/login <password>`
- `/changepassword <old-password> <new-password>`
- `/logout`

Aliases: `/reg`, `/l`, `/changepass`.

## Configuration
Edit `plugin_data/RealErfanLogin/config.yml`:

```yaml
max-login-attempts: 5
login-lock-seconds: 60
authentication-timeout-seconds: 120
```

## Build
Requires PHP CLI with the Phar extension:

```bash
php -d phar.readonly=0 tools/build-phar.php
```

The output is `build/RealErfanLogin.phar`. GitHub Actions also publishes it as a workflow artifact. Create and push a tag such as `v2.0.0` to attach it to a GitHub Release.

## Security note
Passwords are supplied as command arguments, which may be visible to server-side command logging or other plugins. For a public production server, use a login flow that reads passwords through a dedicated UI/form and review server logging and plugin compatibility. This plugin does not provide email/phone recovery, cross-server synchronization, or protection against compromised server files.

Author: **RealErfanPM**
