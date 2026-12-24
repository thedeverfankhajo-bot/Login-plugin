<?php
declare(strict_types=1);

require_once __DIR__ . "/../src/RealErfanPM/Login/SecurityStore.php";

use RealErfanPM\Login\SecurityStore;

function securityCheck(bool $condition, string $message) : void{
    if(!$condition) throw new RuntimeException($message);
}

$directory = sys_get_temp_dir() . "/realerfan-security-" . bin2hex(random_bytes(6));
if(!mkdir($directory, 0700, true)) throw new RuntimeException("Unable to create test directory.");
try{
    $db = new SQLite3($directory . "/test.sqlite3");
    $db->exec("CREATE TABLE accounts(uuid TEXT PRIMARY KEY)");
    $store = new \\RealErfanPM\\Login\\SecurityStore($db, $directory . "/security.key", 3, 900, 600);
    $ip = "192.0.2.10";
    securityCheck(!$store->isIpLocked($ip), "new IP must not be locked");
    $store->recordIpFailure($ip);
    $store->recordIpFailure($ip);
    securityCheck(!$store->isIpLocked($ip), "IP must remain unlocked below threshold");
    $store->recordIpFailure($ip);
    securityCheck($store->isIpLocked($ip), "IP must lock at threshold");
    securityCheck(!$store->isIpLocked("192.0.2.11"), "different IP must have independent state");
    $store->clearIpFailures($ip);
    securityCheck(!$store->isIpLocked($ip), "successful authentication must clear IP state");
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
    securityCheck(is_file($directory . "/security.key"), "local HMAC key must be created");
    $db->close();
    echo "All security store tests passed." . PHP_EOL;
}finally{
    foreach(glob($directory . "/*") ?: [] as $file) @unlink($file);
    @rmdir($directory);
}
