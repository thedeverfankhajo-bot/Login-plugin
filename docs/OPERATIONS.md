# Operations Guide

## Production rollout

1. Record the current PocketMine-MP build and plugin version.
2. Back up the entire `plugin_data/RealErfanLogin/` directory while the server
   is stopped, or use a SQLite-aware online backup process.
3. Install the PHAR from the verified GitHub Release.
4. Start the server and confirm the plugin enable log line.
5. Test a new account and an existing account on a staging server.
6. Confirm login timeout, lockout, password change, logout, and language
   preference behavior before a public rollout.

## Upgrade procedure

- Read CHANGELOG for database or behavior changes.
- Keep a recoverable copy of the old PHAR and database.
- Do not overwrite or delete `users.yml` until legacy migration is complete.
- Upgrade during a maintenance window when possible.
- If startup fails, restore the previous PHAR and database backup together.

## Backup and restore

The database is `accounts.sqlite3` under the plugin data folder. The
`security.key` file in the same folder is required to keep IP rate-limit
identifiers stable across restarts. Back it up together with the database.
SQLite may also maintain `accounts.sqlite3-wal` and `accounts.sqlite3-shm`
while the server is running. Do not copy only the main database file while
writes are active. Stop PocketMine before a simple filesystem backup, or use
SQLite's online backup mechanism.

To restore, stop the server, restore the database and any required companion
files from a consistent backup, verify filesystem ownership/permissions, then
start the server and test a known account.

## Incident response

If account data may have been exposed:

1. Restrict access to the affected server and storage.
2. Preserve relevant logs and a forensic copy of affected files securely.
3. Do not post the database, hashes, UUIDs, or credentials in a public issue.
4. Assess whether password hashes, server identity settings, or access tokens
   were exposed.
5. Rotate server credentials and advise players to change reused passwords.
6. Report a plugin vulnerability privately using SECURITY.md.

## Operational limitations

- SQLite is per-server and is not a distributed authentication backend.
- The plugin has no operator command surface or web control panel.
- Security audit rows are retained for 90 days by default; expired IP rate-limit
  records are automatically removed. Review the configured retention period
  against your server's privacy notice and operational needs.
- Password recovery is not available because plaintext passwords are not
  stored. Operators must not attempt to recover passwords from hashes.
- Bedrock CustomForm password fields are not truly masked.
