<?php
declare(strict_types=1);

require_once __DIR__ . "/../src/RealErfanPM/Login/SecurityStore.php";

function securityCheck(bool $condition, string $message) : void{
    if(!$condition) throw new RuntimeException($message);
}

$directory = sys_get_temp_dir() . "/realerfan-security-" . bin2hex(random_bytes(6));
if(!mkdir($directory, 0700, true)) throw new RuntimeException("Unable to create test directory.");
try{
    $db = new SQLite3($directory . "/test.sqlite3");
    $db->exec("CREATE TABLE accounts(uuid TEXT PRIMARY KEY)");
    $store = new \RealErfanPM\Login\SecurityStore($db, $directory . "/security.key", 3, 900, 600);
    $ip = "192.0.2.10";
    securityCheck(!$store->isIpLocked($ip), "new IP must not be locked");
    $store->recordIpFailure($ip);
    $storedHash = (string) $db->querySingle("SELECT ip_hash FROM ip_login_limits LIMIT 1");
    securityCheck((bool) preg_match('/^[a-f0-9]{64}$/', $storedHash), "IP identifier must be a SHA-256 HMAC");
    securityCheck($storedHash !== $ip, "raw client IP must never be stored");
    $store->recordIpFailure($ip);
    securityCheck(!$store->isIpLocked($ip), "IP must remain unlocked below threshold");
    $store->recordIpFailure($ip);
    securityCheck($store->isIpLocked($ip), "IP must lock at threshold");
    securityCheck(!$store->isIpLocked("192.0.2.11"), "different IP must have independent state");
    // A successful account login must not reset a shared network's IP bucket.
    $store->audit("test-account", "login_success");
    securityCheck($store->isIpLocked($ip), "successful account login must not erase shared-IP abuse state");
    $store->clearIpFailures($ip);
    securityCheck(!$store->isIpLocked($ip), "explicit IP counter cleanup must unlock the IP");
    $store->audit("test-account", "login_success");
    $store->audit("test-account", "login_failed");
    $store->audit("test-account", "password_changed");
    $store->audit("test-account", "password_plaintext_should_be_rejected");
    $stats = $store->statistics();
    securityCheck($stats["login_success"] === 1, "success event count mismatch");
    securityCheck($stats["login_failed"] === 1, "failure event count mismatch");
    securityCheck($stats["password_changed"] === 1, "password event count mismatch");
    $raw = $db->querySingle("SELECT ip_hash FROM ip_login_limits LIMIT 1");
    securityCheck($raw === null, "cleared IP identity should not remain in the table");

    $oldEvent = $db->prepare("INSERT INTO security_events(account_uuid, event, created_at) VALUES('old-account', 'login_failed', :time)");
    $oldEvent->bindValue(":time", time() - (100 * 86400), SQLITE3_INTEGER);
    $oldEvent->execute()->finalize();
    $oldIp = $db->prepare("INSERT INTO ip_login_limits(ip_hash, attempts, window_started, locked_until) VALUES('expired-test-hash', 1, :started, 0)");
    $oldIp->bindValue(":started", time() - 3600, SQLITE3_INTEGER);
    $oldIp->execute()->finalize();
    $store->cleanup();
    securityCheck((int) $db->querySingle("SELECT COUNT(*) FROM security_events WHERE account_uuid = 'old-account'") === 0, "audit entries beyond retention must be deleted");
    securityCheck((int) $db->querySingle("SELECT COUNT(*) FROM ip_login_limits WHERE ip_hash = 'expired-test-hash'") === 0, "expired IP buckets must be deleted");
    securityCheck(is_file($directory . "/security.key"), "local HMAC key must be created");
    $db->close();
    echo "All security store tests passed." . PHP_EOL;
}finally{
    foreach(glob($directory . "/*") ?: [] as $file) @unlink($file);
    @rmdir($directory);
}
