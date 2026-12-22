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

## Data transmission

The plugin does not intentionally send account records, password hashes, or
player profile data to a developer-operated analytics or authentication
service. Normal Minecraft server networking and any other installed plugins
remain outside this plugin's privacy boundary.

## Retention and deletion

Account data remains in the local database until the server operator removes
the account record or deletes the plugin data. Before making database changes,
stop the server and create a consistent backup. Account removal is an
operator-maintained database operation; the player interface does not
currently provide a self-service account deletion flow.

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
