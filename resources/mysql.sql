-- #! mysql

-- #{ schema.accounts
CREATE TABLE IF NOT EXISTS accounts (
    uuid VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    last_name VARCHAR(32) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    failed_attempts INT NOT NULL DEFAULT 0,
    locked_until BIGINT NOT NULL DEFAULT 0,
    created_at BIGINT NOT NULL,
    updated_at BIGINT NOT NULL,
    language VARCHAR(16) NOT NULL DEFAULT 'english'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- #}

-- #{ schema.recovery
CREATE TABLE IF NOT EXISTS password_recovery (
    request_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    account_uuid VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    status VARCHAR(16) NOT NULL,
    requested_at BIGINT NOT NULL,
    expires_at BIGINT NOT NULL,
    approved_by VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
    approved_at BIGINT NOT NULL DEFAULT 0,
    processing_at BIGINT NOT NULL DEFAULT 0,
    CONSTRAINT fk_recovery_account FOREIGN KEY (account_uuid) REFERENCES accounts(uuid) ON DELETE CASCADE,
    INDEX idx_recovery_status_expiry (status, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- #}

-- #{ schema.audit_events
CREATE TABLE IF NOT EXISTS auth_audit_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    account_uuid VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    actor_uuid VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    event VARCHAR(48) NOT NULL,
    created_at BIGINT NOT NULL,
    INDEX idx_shared_auth_audit_events_created (created_at),
    INDEX idx_shared_auth_audit_events_account (account_uuid, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- #}

-- #{ schema.migrations
CREATE TABLE IF NOT EXISTS migration_markers (
    migration_key VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    completed_at BIGINT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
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
INSERT IGNORE INTO accounts(uuid, last_name, password_hash, failed_attempts, locked_until, created_at, updated_at, language)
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
INSERT IGNORE INTO migration_markers(migration_key, completed_at) VALUES(:key, :time);
-- #}
