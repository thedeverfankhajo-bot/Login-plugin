# Privacy and Data Handling

RealErfanLogin is a self-hosted PocketMine-MP plugin. Account data is stored in
the server operator's local plugin data directory; the plugin does not require
a remote account service.

## Data stored

For each registered account, the local SQLite database stores:

- Player UUID, used as the account key.
- Last known player name.
- Password hash (not the plaintext password).
- Failed-login counter and lock expiration timestamp.
- Account creation and last-update timestamps.
- Player-selected language preference (English or Finglish).

The plugin does not request a phone number, email address, or external
identity-provider account.

For login-abuse protection, the database stores a keyed HMAC-SHA-256 digest of
the client IP address, not the raw IP address. The HMAC secret is stored in
`security.key` inside the plugin data folder. Operators must protect
and back up this key together with the SQLite database; replacing the key
changes IP identifiers and resets existing per-IP rate-limit identity.

The security audit table stores an account UUID, an allow-listed event name,
and a timestamp. Audit rows are automatically deleted after the configured
retention period (default 90 days, allowed range 1–365). Expired per-IP
rate-limit rows are also periodically deleted. The retention setting does not
delete account records.

## Data transmission

The plugin does not intentionally send account records, password hashes, or
player profile data to a developer-operated analytics or authentication
service. Normal Minecraft server networking and any other installed plugins
remain outside this plugin's privacy boundary.

## Retention and deletion

Account records remain in the local database until the server operator
removes the account record or deletes the plugin data. Per-IP rate-limit
records are deleted after their rolling window and any lock expire. Security
audit rows are retained for the configured period (90 days by default). Before
making database changes, stop the server and create a consistent backup.
Account removal is an operator-maintained database operation; the player
interface does not currently provide a self-service account deletion flow.

Legacy `users.yml` entries are removed after the corresponding legacy account
successfully authenticates and migrates to SQLite.

## Server operator responsibilities

The server operator controls the database, backups, access permissions,
retention period, and any privacy notices required for their community or
jurisdiction. Keep the plugin data folder private. Never publish account
databases or password hashes.

## Client-side limitation

Bedrock CustomForm does not support a true masked password input. A password
may be visible on a player's device while it is being typed. Inform players
before deployment and consider this limitation when deciding whether the
plugin is appropriate for a server.
