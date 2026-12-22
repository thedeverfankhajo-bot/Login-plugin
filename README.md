# RealErfanLogin 3.0.0

Form-based account authentication for PocketMine-MP API 5.

## Features

- Native Bedrock Custom Forms for registration, login and password changes.
- Passwords are not placed in command arguments or chat messages.
- UUID-based account identity instead of player-name identity.
- SQLite storage with prepared statements, WAL mode and persistent lockout counters.
- Argon2id password hashing when supported, otherwise PHP's secure default.
- Automatic password-hash upgrades after successful authentication.
- Configurable failed-login limit, persistent lockout duration and authentication timeout.
- Blocks chat, commands, movement, interaction, block changes, item dropping/consumption and damage before authentication.
- Legacy users.yml migration after successful login.
- No external FormAPI dependency.

## Commands

- /register — open registration form.
- /login — open login form.
- /changepassword — open password-change form (authenticated players only).
- /logout — end the current session.

Password arguments are intentionally rejected.

## Database

Account data is stored in plugin_data/RealErfanLogin/accounts.sqlite3. Back up this file before upgrades and server moves.

Existing users.yml accounts are migrated when the matching player successfully logs in. Keep a backup of users.yml until all existing players have logged in once.

## Configuration

max-login-attempts: 5
login-lock-seconds: 300
authentication-timeout-seconds: 120

## Build

Requires PHP CLI with the Phar extension:

php -d phar.readonly=0 tools/build-phar.php

The output is build/RealErfanLogin.phar. GitHub Actions builds and verifies the archive on pushes and manual dispatches. A version tag (for example v3.0.0) attaches the PHAR to a GitHub Release.

## Security notes

Bedrock CustomForm input fields are not password-masked by the Bedrock form protocol. They keep secrets out of command/chat arguments and normal command logs, but the value is briefly visible in the form field on the player's device.

SQLite is local to one server instance and does not synchronize accounts across a network. Multi-server installations need a separately secured shared database architecture. Restrict filesystem access to the plugin data folder and maintain secure backups.

The source is syntax/package checked by CI, but must be integration-tested on the exact PocketMine-MP build before production deployment. This release has not undergone an independent security audit.

Author: RealErfanPM
