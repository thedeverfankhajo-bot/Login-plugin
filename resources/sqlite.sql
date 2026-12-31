-- #! sqlite

-- #{ schema.accounts
CREATE TABLE IF NOT EXISTS accounts (
    uuid TEXT PRIMARY KEY NOT NULL,
    last_name TEXT NOT NULL,
    password_hash TEXT NOT NULL,
    failed_attempts INTEGER NOT NULL DEFAULT 0,
    locked_until INTEGER NOT NULL DEFAULT 0,
    created_at INTEGER NOT NULL,
    updated_at INTEGER NOT NULL,
    language TEXT NOT NULL DEFAULT 'english'
);
-- #}

-- #{ schema.recovery
CREATE TABLE IF NOT EXISTS password_recovery (
    request_id INTEGER PRIMARY KEY AUTOINCREMENT,
    account_uuid TEXT NOT NULL UNIQUE,
    token_hash TEXT NOT NULL,
    status TEXT NOT NULL,
    requested_at INTEGER NOT NULL,
    expires_at INTEGER NOT NULL,
    approved_by TEXT NOT NULL DEFAULT '',
    approved_at INTEGER NOT NULL DEFAULT 0,
    processing_at INTEGER NOT NULL DEFAULT 0,
    FOREIGN KEY(account_uuid) REFERENCES accounts(uuid) ON DELETE CASCADE
);
-- #}

-- #{ schema.audit_events
CREATE TABLE IF NOT EXISTS auth_audit_events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    account_uuid TEXT NOT NULL,
    actor_uuid TEXT NOT NULL,
    event TEXT NOT NULL,
    created_at INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_shared_auth_audit_events_created ON auth_audit_events(created_at);
CREATE INDEX IF NOT EXISTS idx_shared_auth_audit_events_account ON auth_audit_events(account_uuid, created_at);
-- #}

-- #{ schema.migrations
CREATE TABLE IF NOT EXISTS migration_markers (
    migration_key TEXT PRIMARY KEY NOT NULL,
    completed_at INTEGER NOT NULL
);
-- #}

-- #{ accounts.get
-- # :uuid string
SELECT uuid, last_name, password_hash, failed_attempts, locked_until, created_at, updated_at, language
FROM accounts WHERE uuid = :uuid LIMIT 1;
-- #}

-- #{ accounts.insert
-- # :uuid string
-- # :name string
-- # :hash string
-- # :created int
-- # :updated int
-- # :language string
INSERT INTO accounts(uuid, last_name, password_hash, failed_attempts, locked_until, created_at, updated_at, language)
VALUES(:uuid, :name, :hash, 0, 0, :created, :updated, :language);
-- #}

-- #{ accounts.migrate
-- # :uuid string
-- # :name string
-- # :hash string
-- # :attempts int
-- # :locked int
-- # :created int
-- # :updated int
-- # :language string
INSERT OR IGNORE INTO accounts(uuid, last_name, password_hash, failed_attempts, locked_until, created_at, updated_at, language)
VALUES(:uuid, :name, :hash, :attempts, :locked, :created, :updated, :language);
-- #}

-- #{ accounts.login_failed
-- # :attempts int
-- # :locked int
-- # :time int
-- # :uuid string
UPDATE accounts SET failed_attempts = :attempts, locked_until = :locked, updated_at = :time WHERE uuid = :uuid;
-- #}

-- #{ accounts.login_success
-- # :name string
-- # :time int
-- # :uuid string
UPDATE accounts SET failed_attempts = 0, locked_until = 0, last_name = :name, updated_at = :time WHERE uuid = :uuid;
-- #}

-- #{ accounts.update_password
-- # :hash string
-- # :time int
-- # :uuid string
UPDATE accounts SET password_hash = :hash, updated_at = :time WHERE uuid = :uuid;
-- #}

-- #{ accounts.update_language
-- # :language string
-- # :time int
-- # :uuid string
UPDATE accounts SET language = :language, updated_at = :time WHERE uuid = :uuid;
-- #}

-- #{ accounts.search
-- # :name string
SELECT uuid, last_name, failed_attempts, locked_until, created_at, updated_at, language
FROM accounts WHERE LOWER(last_name) = LOWER(:name) ORDER BY created_at ASC LIMIT 1;
-- #}

-- #{ accounts.count
SELECT COUNT(*) AS account_count FROM accounts;
-- #}

-- #{ recovery.get
-- # :uuid string
SELECT request_id, account_uuid, token_hash, status, requested_at, expires_at, approved_by, approved_at, processing_at
FROM password_recovery WHERE account_uuid = :uuid LIMIT 1;
-- #}

-- #{ recovery.insert
-- # :uuid string
-- # :token string
-- # :requested int
-- # :expires int
INSERT INTO password_recovery(account_uuid, token_hash, status, requested_at, expires_at, approved_by, approved_at, processing_at)
VALUES(:uuid, :token, 'pending', :requested, :expires, '', 0, 0);
-- #}

-- #{ recovery.delete
-- # :uuid string
DELETE FROM password_recovery WHERE account_uuid = :uuid AND status IN ('denied', 'expired');
-- #}

-- #{ recovery.approve
-- # :id int
-- # :admin string
-- # :now int
UPDATE password_recovery SET status = 'approved', approved_by = :admin, approved_at = :now
WHERE request_id = :id AND status = 'pending' AND expires_at > :now;
-- #}

-- #{ recovery.deny
-- # :id int
-- # :now int
UPDATE password_recovery SET status = 'denied', token_hash = 'revoked', approved_by = '', approved_at = 0, processing_at = 0
WHERE request_id = :id AND status = 'pending';
-- #}

-- #{ recovery.pending
-- # :now int
SELECT r.request_id, r.account_uuid, a.last_name, r.requested_at, r.expires_at
FROM password_recovery r LEFT JOIN accounts a ON a.uuid = r.account_uuid
WHERE r.status = 'pending' AND r.expires_at > :now
ORDER BY r.requested_at ASC LIMIT 20;
-- #}

-- #{ recovery.get_by_id
-- # :id int
SELECT request_id, account_uuid, token_hash, status, requested_at, expires_at, approved_by, approved_at, processing_at
FROM password_recovery WHERE request_id = :id LIMIT 1;
-- #}

-- #{ recovery.claim
-- # :id int
-- # :uuid string
-- # :token string
-- # :now int
UPDATE password_recovery SET status = 'processing', processing_at = :now
WHERE request_id = :id AND account_uuid = :uuid AND token_hash = :token
AND status = 'approved' AND expires_at > :now;
-- #}

-- #{ recovery.finish
-- # :hash string
-- # :time int
-- # :uuid string
-- # :id int
UPDATE accounts SET password_hash = :hash, failed_attempts = 0, locked_until = 0, updated_at = :time
WHERE uuid = :uuid AND EXISTS (
    SELECT 1 FROM password_recovery
    WHERE request_id = :id AND account_uuid = :uuid AND status = 'processing'
);
-- #}

-- #{ recovery.release
-- # :id int
UPDATE password_recovery SET status = 'approved', processing_at = 0
WHERE request_id = :id AND status = 'processing';
-- #}

-- #{ recovery.delete_processing
-- # :id int
DELETE FROM password_recovery WHERE request_id = :id AND status = 'processing';
-- #}

-- #{ audit.insert
-- # :uuid string
-- # :actor string
-- # :event string
-- # :time int
INSERT INTO auth_audit_events(account_uuid, actor_uuid, event, created_at) VALUES(:uuid, :actor, :event, :time);
-- #}

-- #{ migrations.get
-- # :key string
SELECT migration_key FROM migration_markers WHERE migration_key = :key LIMIT 1;
-- #}

-- #{ migrations.complete
-- # :key string
-- # :time int
INSERT OR IGNORE INTO migration_markers(migration_key, completed_at) VALUES(:key, :time);
-- #}
