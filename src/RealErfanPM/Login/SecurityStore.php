<?php
declare(strict_types=1);

namespace RealErfanPM\Login;

use SQLite3;
use RuntimeException;

/**
 * Persistent, privacy-preserving login abuse controls and security audit trail.
 * Raw IP addresses and credentials are never written to SQLite or logs.
 */
final class SecurityStore{
    private string $ipKey;

    public function __construct(
        private SQLite3 $db,
        string $keyPath,
        private int $maxAttempts = 12,
        private int $windowSeconds = 900,
        private int $lockSeconds = 600,
        private int $auditRetentionDays = 90
    ){
        if(!is_file($keyPath)){
            $key = random_bytes(32);
            if(file_put_contents($keyPath, $key, LOCK_EX) !== 32){
                throw new RuntimeException("Unable to create the private IP hashing key.");
            }
            @chmod($keyPath, 0600);
        }
        $key = file_get_contents($keyPath);
        if(!is_string($key) || strlen($key) !== 32){
            throw new RuntimeException("The private IP hashing key is invalid.");
        }
        // Re-assert restrictive permissions even when restoring the key from backup.
        @chmod($keyPath, 0600);
        $this->ipKey = $key;
        $this->db->exec("CREATE TABLE IF NOT EXISTS ip_login_limits (ip_hash TEXT PRIMARY KEY NOT NULL, attempts INTEGER NOT NULL DEFAULT 0, window_started INTEGER NOT NULL, locked_until INTEGER NOT NULL DEFAULT 0)");
        $this->db->exec("CREATE TABLE IF NOT EXISTS security_events (id INTEGER PRIMARY KEY AUTOINCREMENT, account_uuid TEXT NOT NULL, event TEXT NOT NULL, created_at INTEGER NOT NULL)");
        $this->db->exec("CREATE INDEX IF NOT EXISTS idx_security_events_created ON security_events(created_at)");
        $this->db->exec("CREATE INDEX IF NOT EXISTS idx_security_events_account ON security_events(account_uuid, created_at)");
        $this->auditRetentionDays = max(1, min(365, $this->auditRetentionDays));
        $this->cleanup();
    }

    private function ipHash(string $ip) : string{
        return hash_hmac("sha256", $ip, $this->ipKey);
    }

    public function isIpLocked(string $ip) : bool{
        $hash = $this->ipHash($ip);
        $stmt = $this->db->prepare("SELECT locked_until FROM ip_login_limits WHERE ip_hash = :hash LIMIT 1");
        $stmt->bindValue(":hash", $hash, SQLITE3_TEXT);
        $result = $stmt->execute();
        $row = $result->fetchArray(SQLITE3_ASSOC);
        $result->finalize();
        return is_array($row) && (int) $row["locked_until"] > time();
    }

    public function recordIpFailure(string $ip) : void{
        $hash = $this->ipHash($ip);
        $now = time();
        $stmt = $this->db->prepare("SELECT attempts, window_started FROM ip_login_limits WHERE ip_hash = :hash LIMIT 1");
        $stmt->bindValue(":hash", $hash, SQLITE3_TEXT);
        $result = $stmt->execute();
        $row = $result->fetchArray(SQLITE3_ASSOC);
        $result->finalize();
        $attempts = 1;
        $started = $now;
        if(is_array($row) && $now - (int) $row["window_started"] < $this->windowSeconds){
            $attempts = (int) $row["attempts"] + 1;
            $started = (int) $row["window_started"];
        }
        $locked = $attempts >= $this->maxAttempts ? $now + $this->lockSeconds : 0;
        if($locked > 0) $attempts = 0;
        $write = $this->db->prepare("INSERT INTO ip_login_limits(ip_hash, attempts, window_started, locked_until) VALUES(:hash, :attempts, :started, :locked) ON CONFLICT(ip_hash) DO UPDATE SET attempts = excluded.attempts, window_started = excluded.window_started, locked_until = excluded.locked_until");
        $write->bindValue(":hash", $hash, SQLITE3_TEXT);
        $write->bindValue(":attempts", $attempts, SQLITE3_INTEGER);
        $write->bindValue(":started", $started, SQLITE3_INTEGER);
        $write->bindValue(":locked", $locked, SQLITE3_INTEGER);
        $write->execute()->finalize();
    }

    public function clearIpFailures(string $ip) : void{
        $stmt = $this->db->prepare("DELETE FROM ip_login_limits WHERE ip_hash = :hash");
        $stmt->bindValue(":hash", $this->ipHash($ip), SQLITE3_TEXT);
        $stmt->execute()->finalize();
    }

    public function audit(string $uuid, string $event) : void{
        $allowed = ["account_registered", "login_success", "login_failed", "password_changed", "admin_account_locked", "admin_account_unlocked", "admin_account_deleted", "recovery_requested", "recovery_approved", "recovery_denied"];
        if(!in_array($event, $allowed, true)) return;
        $stmt = $this->db->prepare("INSERT INTO security_events(account_uuid, event, created_at) VALUES(:uuid, :event, :time)");
        $stmt->bindValue(":uuid", $uuid, SQLITE3_TEXT);
        $stmt->bindValue(":event", $event, SQLITE3_TEXT);
        $stmt->bindValue(":time", time(), SQLITE3_INTEGER);
        $stmt->execute()->finalize();
    }

    /** Remove expired IP counters and audit records beyond the configured retention period. */
    public function cleanup() : void{
        $now = time();
        $ipCutoff = $now - $this->windowSeconds;
        $ipStmt = $this->db->prepare(
            "DELETE FROM ip_login_limits WHERE locked_until <= :now AND window_started <= :cutoff"
        );
        $ipStmt->bindValue(":now", $now, SQLITE3_INTEGER);
        $ipStmt->bindValue(":cutoff", $ipCutoff, SQLITE3_INTEGER);
        $ipStmt->execute()->finalize();

        $auditCutoff = $now - ($this->auditRetentionDays * 86400);
        $auditStmt = $this->db->prepare("DELETE FROM security_events WHERE created_at < :cutoff");
        $auditStmt->bindValue(":cutoff", $auditCutoff, SQLITE3_INTEGER);
        $auditStmt->execute()->finalize();
    }

    /** Aggregate counts only; no hashes, passwords, IPs, or UUIDs are exposed. */
    public function statistics() : array{
        $accounts = (int) $this->db->querySingle("SELECT COUNT(*) FROM accounts");
        $successful = (int) $this->db->querySingle("SELECT COUNT(*) FROM security_events WHERE event = 'login_success'");
        $failed = (int) $this->db->querySingle("SELECT COUNT(*) FROM security_events WHERE event = 'login_failed'");
        $changes = (int) $this->db->querySingle("SELECT COUNT(*) FROM security_events WHERE event = 'password_changed'");
        return ["accounts" => $accounts, "login_success" => $successful, "login_failed" => $failed, "password_changed" => $changes];
    }
}
