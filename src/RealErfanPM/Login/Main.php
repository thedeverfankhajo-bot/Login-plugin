<?php
declare(strict_types=1);

namespace RealErfanPM\Login;

use Closure;
use pocketmine\event\Listener;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\entity\projectile\Projectile;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\entity\EntityItemPickupEvent;
use pocketmine\event\entity\ProjectileLaunchEvent;
use pocketmine\event\inventory\InventoryTransactionEvent;
use pocketmine\event\player\PlayerBlockPickEvent;
use pocketmine\event\player\PlayerBucketEvent;
use pocketmine\event\player\PlayerChatEvent;
use pocketmine\event\player\PlayerEntityInteractEvent;
use pocketmine\event\player\PlayerItemUseEvent;
use pocketmine\event\player\PlayerToggleFlightEvent;
use pocketmine\event\server\CommandEvent;
use pocketmine\event\player\PlayerDropItemEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\event\player\PlayerItemConsumeEvent;
use pocketmine\form\Form;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;
use pocketmine\utils\Config;
use poggit\libasynql\libasynql;
use SQLite3;
use Throwable;

require_once __DIR__ . "/../../../vendor/autoload.php";
require_once __DIR__ . "/PasswordTask.php";
require_once __DIR__ . "/SecurityStore.php";

final class AuthForm implements Form{
    private Closure $callback;

    public function __construct(
        private string $title,
        private string $description,
        private array $fields,
        callable $callback
    ){
        $this->callback = Closure::fromCallable($callback);
    }

    public function jsonSerialize() : array{
        $content = [["type" => "label", "text" => $this->description]];
        foreach($this->fields as $field){
            $content[] = [
                "type" => "input",
                "text" => $field,
                "placeholder" => "",
                "default" => ""
            ];
        }
        return ["type" => "custom_form", "title" => $this->title, "content" => $content];
    }

    public function handleResponse(Player $player, $data) : void{
        ($this->callback)($player, $data);
    }
}

final class MenuForm implements Form{
    private Closure $callback;

    public function __construct(private string $language, callable $callback){
        $this->callback = Closure::fromCallable($callback);
    }

    public function jsonSerialize() : array{
        return [
            "type" => "form",
            "title" => $this->language === "finglish" ? "Menu Hesab" : "Account Menu",
            "content" => $this->language === "finglish" ? "Shoma vared hesab hastid." : "You are signed in.",
            "buttons" => [
                ["text" => $this->language === "finglish" ? "Taghire Ramz" : "Change Password"],
                ["text" => $this->language === "finglish" ? "Khorooj" : "Log Out"],
                ["text" => $this->language === "finglish" ? "Zaban" : "Language"],
                ["text" => $this->language === "finglish" ? "Bastan" : "Close"]
            ]
        ];
    }

    public function handleResponse(Player $player, $data) : void{
        ($this->callback)($player, $data);
    }
}

final class LanguageForm implements Form{
    private Closure $callback;
    public function __construct(private string $current, callable $callback){
        $this->callback = Closure::fromCallable($callback);
    }
    public function jsonSerialize() : array{
        return [
            "type" => "form",
            "title" => "Language / Zaban",
            "content" => "Choose your language. / Zaban ra entekhab konid. Current: " . $this->current,
            "buttons" => [["text" => "English"], ["text" => "Finglish"]]
        ];
    }
    public function handleResponse(Player $player, $data) : void{
        ($this->callback)($player, $data);
    }
}

final class Main extends PluginBase implements Listener{
    private SQLite3 $db;
    private object $database;
    private SecurityStore $security;
    private Config $legacyUsers;
    /** @var array<string, true> */
    private array $authenticated = [];
    /** @var array<string, int> */
    private array $joinedAt = [];
    private int $maxAttempts = 5;
    private int $lockSeconds = 300;
    private int $authTimeout = 120;
    /** @var array<string, string> */
    private array $pendingTasks = [];
    /** @var array<string, string> */
    private array $playerLanguages = [];
    private string $defaultLanguage = "english";

    protected function onEnable() : void{
        @mkdir($this->getDataFolder(), 0770, true);
        $this->saveDefaultConfig();
        $cfg = $this->getConfig();
        $this->maxAttempts = max(3, min(20, (int) $cfg->get("max-login-attempts", 5)));
        $this->lockSeconds = max(10, min(86400, (int) $cfg->get("login-lock-seconds", 300)));
        $this->authTimeout = max(30, min(900, (int) $cfg->get("authentication-timeout-seconds", 120)));
        $configuredLanguage = strtolower((string) $cfg->get("default-language", "english"));
        $this->defaultLanguage = in_array($configuredLanguage, ["english", "finglish"], true) ? $configuredLanguage : "english";

        if(!class_exists(SQLite3::class)){
            throw new \RuntimeException("The PHP SQLite3 extension is required.");
        }

        $this->db = new SQLite3($this->getDataFolder() . "accounts.sqlite3");
        if(method_exists($this->db, "enableExceptions")){
            $this->db->enableExceptions(true);
        }
        $this->db->busyTimeout(5000);
        $this->db->exec("PRAGMA journal_mode=WAL");
        $this->db->exec("PRAGMA foreign_keys=ON");
        $this->security = new SecurityStore(
            $this->db,
            $this->getDataFolder() . "security.key",
            max(3, min(100, (int) $cfg->get("ip-max-login-attempts", 12))),
            max(30, min(86400, (int) $cfg->get("ip-login-window-seconds", 900))),
            max(10, min(86400, (int) $cfg->get("ip-login-lock-seconds", 600))),
            max(1, min(365, (int) $cfg->get("audit-retention-days", 90)))
        );
        $this->db->exec(
            "CREATE TABLE IF NOT EXISTS accounts (" .
            "uuid TEXT PRIMARY KEY NOT NULL," .
            "last_name TEXT NOT NULL," .
            "password_hash TEXT NOT NULL," .
            "failed_attempts INTEGER NOT NULL DEFAULT 0," .
            "locked_until INTEGER NOT NULL DEFAULT 0," .
            "created_at INTEGER NOT NULL," .
            "updated_at INTEGER NOT NULL)"
        );
        $columns = $this->db->query("PRAGMA table_info(accounts)");
        $hasLanguage = false;
        while(($column = $columns->fetchArray(SQLITE3_ASSOC)) !== false){
            if(($column["name"] ?? "") === "language") $hasLanguage = true;
        }
        $columns->finalize();
        if(!$hasLanguage){
            $this->db->exec("ALTER TABLE accounts ADD COLUMN language TEXT NOT NULL DEFAULT 'english'");
        }
        $this->db->exec("CREATE INDEX IF NOT EXISTS idx_accounts_name ON accounts(last_name COLLATE NOCASE)");

        // libasynql uses dedicated SQL threads for both SQLite and MySQL/MariaDB.
        // The SQLite file remains the default, preserving existing local accounts.
        $databaseConfig = $cfg->get("database");
        if(!is_array($databaseConfig)){
            $databaseConfig = [
                "type" => "sqlite",
                "sqlite" => ["file" => "accounts.sqlite3"],
                "worker-limit" => 1
            ];
            $cfg->set("database", $databaseConfig);
            $cfg->save();
        }
        $databaseType = strtolower((string) ($databaseConfig["type"] ?? "sqlite"));
        if($databaseType === "mysql"){
            $mysql = $databaseConfig["mysql"] ?? [];
            $ssl = is_array($mysql) ? ($mysql["ssl"] ?? null) : null;
            if(!is_array($mysql) || strtolower((string) ($mysql["username"] ?? "")) === "root" ||
                (string) ($mysql["password"] ?? "") === "" ||
                !is_array($ssl) || trim((string) ($ssl["ca-certificate"] ?? "")) === ""){
                throw new RuntimeException("MySQL shared mode requires a dedicated non-root account, a non-empty password, and a TLS CA certificate.");
            }
            $databaseConfig["worker-limit"] = max(2, min(8, (int) ($databaseConfig["worker-limit"] ?? 2)));
        }else{
            $databaseConfig["worker-limit"] = 1;
        }
        $this->database = libasynql::create($this, $databaseConfig, [
            "sqlite" => "sqlite.sql",
            "mysql" => "mysql.sql"
        ], false);

        $schemaCompleted = 0;
        $schemaError = null;
        foreach(["schema.accounts", "schema.recovery", "schema.audit_events", "schema.migrations"] as $schemaQuery){
            $this->database->executeGeneric(
                $schemaQuery,
                [],
                static function() use (&$schemaCompleted) : void{ ++$schemaCompleted; },
                static function($error) use (&$schemaError) : void{ $schemaError = $error; }
            );
        }
        $this->database->waitAll();
        if($schemaError !== null || $schemaCompleted !== 4){
            throw new RuntimeException("Database schema initialization failed: " . ($schemaError?->getMessage() ?? "not all schema statements completed"));
        }

        $this->legacyUsers = new Config($this->getDataFolder() . "users.yml", Config::YAML, []);
        $this->getServer()->getPluginManager()->registerEvents($this, $this);

        // Reclaim expired IP buckets and old audit rows without waiting for a restart.
        $this->getScheduler()->scheduleRepeatingTask(new ClosureTask(function() : void{
            $this->security->cleanup();
        }), 20 * 60 * 60 * 12);

        $this->getScheduler()->scheduleRepeatingTask(new ClosureTask(function() : void{
            $now = time();
            foreach($this->getServer()->getOnlinePlayers() as $player){
                $id = $this->key($player);
                if(!$this->isAuthenticated($player) && isset($this->joinedAt[$id]) && $now - $this->joinedAt[$id] >= $this->authTimeout){
                    $player->kick($this->text($player, "Authentication timed out.", "Mohlat-e vorood tamam shod."));
                }
            }
        }), 20);

        $this->getLogger()->info("RealErfanLogin enabled: form-only authentication.");
    }

    protected function onDisable() : void{
        if(isset($this->db)){
            $this->db->close();
        }
        $this->authenticated = [];
        $this->joinedAt = [];
        $this->pendingTasks = [];
        $this->playerLanguages = [];
    }

    private function key(Player $player) : string{
        return $player->getUniqueId()->toString();
    }

    private function legacyKey(Player $player) : string{
        return strtolower($player->getName());
    }

    private function isAuthenticated(Player $player) : bool{
        return isset($this->authenticated[$this->key($player)]);
    }

    private function validPassword(string $password) : bool{
        return strlen($password) >= 10 && strlen($password) <= 72;
    }

    private function account(string $uuid) : ?array{
        $stmt = $this->db->prepare("SELECT * FROM accounts WHERE uuid = :uuid LIMIT 1");
        $stmt->bindValue(":uuid", $uuid, SQLITE3_TEXT);
        $result = $stmt->execute();
        $row = $result->fetchArray(SQLITE3_ASSOC);
        $result->finalize();
        return is_array($row) ? $row : null;
    }

    private function insertAccount(Player $player, string $hash) : void{
        $now = time();
        $stmt = $this->db->prepare(
            "INSERT INTO accounts(uuid, last_name, password_hash, failed_attempts, locked_until, created_at, updated_at, language) " .
            "VALUES(:uuid, :name, :hash, 0, 0, :created, :updated, :language)"
        );
        $stmt->bindValue(":uuid", $this->key($player), SQLITE3_TEXT);
        $stmt->bindValue(":name", $player->getName(), SQLITE3_TEXT);
        $stmt->bindValue(":hash", $hash, SQLITE3_TEXT);
        $stmt->bindValue(":created", $now, SQLITE3_INTEGER);
        $stmt->bindValue(":updated", $now, SQLITE3_INTEGER);
        $stmt->bindValue(":language", $this->defaultLanguage, SQLITE3_TEXT);
        $stmt->execute()->finalize();
        $this->playerLanguages[$this->key($player)] = $this->defaultLanguage;
    }

    private function updatePasswordHash(Player $player, string $hash) : void{
        $stmt = $this->db->prepare("UPDATE accounts SET password_hash = :hash, updated_at = :time WHERE uuid = :uuid");
        $stmt->bindValue(":hash", $hash, SQLITE3_TEXT);
        $stmt->bindValue(":time", time(), SQLITE3_INTEGER);
        $stmt->bindValue(":uuid", $this->key($player), SQLITE3_TEXT);
        $stmt->execute()->finalize();
    }

    private function language(Player $player) : string{
        return $this->playerLanguages[$this->key($player)] ?? $this->defaultLanguage;
    }

    private function text(Player $player, string $english, string $finglish) : string{
        return $this->language($player) === "finglish" ? $finglish : $english;
    }

    private function startPasswordTask(Player $player, string $operation, string $password, string $storedHash = "", string $newPassword = "") : void{
        $uuid = $this->key($player);
        if(isset($this->pendingTasks[$uuid])){
            $player->sendMessage($this->text($player, "Please wait for the previous security operation.", "Lotfan sabr konid ta amal-e ghabli tamam shavad."));
            return;
        }
        $token = bin2hex(random_bytes(16));
        $this->pendingTasks[$uuid] = $token;
        $this->getServer()->getAsyncPool()->submitTask(new PasswordTask($this, $player->getUniqueId()->getBytes(), $token, $operation, $password, $storedHash, $newPassword));
    }

    /** Called by PasswordTask on the main server thread. */
    public function handlePasswordTaskCompletion(string $rawUuid, string $token, string $operation, mixed $result) : void{
        $player = $this->getServer()->getPlayerByRawUUID($rawUuid);
        if($player === null) return;
        $uuid = $this->key($player);
        if(!isset($this->pendingTasks[$uuid]) || !hash_equals($this->pendingTasks[$uuid], $token)) return;
        unset($this->pendingTasks[$uuid]);
        if(!is_array($result) || !empty($result["error"])){
            $this->getLogger()->error("Password worker failed for operation " . $operation . ".");
            $player->sendMessage($this->text($player, "Security operation failed. Please try again.", "Amaliyat-e amniati anjam nashod. Dobare emtehan konid."));
            return;
        }

        try{
            if($operation === "register"){
                if(!isset($result["hash"]) || !is_string($result["hash"]) || $this->account($uuid) !== null){
                    $player->sendMessage($this->text($player, "Account could not be created. Please try again.", "Hesab sakhte nashod. Dobare emtehan konid."));
                    return;
                }
                $this->insertAccount($player, $result["hash"]);
                $this->security->audit($uuid, "account_registered");
                $this->markAuthenticated($player);
                $player->sendMessage($this->text($player, "Account created successfully.", "Hesab ba movafaghiat sakhte shod."));
                $this->showMenu($player);
                return;
            }

            if($operation === "login"){
                $row = $this->account($uuid);
                if($row === null) return;
                if(empty($result["verified"])){
                    $this->security->recordIpFailure($player->getNetworkSession()->getIp());
                    $this->security->audit($uuid, "login_failed");
                    $attempts = (int) $row["failed_attempts"] + 1;
                    $newLock = $attempts >= $this->maxAttempts ? time() + $this->lockSeconds : 0;
                    if($newLock > 0) $attempts = 0;
                    $stmt = $this->db->prepare("UPDATE accounts SET failed_attempts = :attempts, locked_until = :locked, updated_at = :time WHERE uuid = :uuid");
                    $stmt->bindValue(":attempts", $attempts, SQLITE3_INTEGER);
                    $stmt->bindValue(":locked", $newLock, SQLITE3_INTEGER);
                    $stmt->bindValue(":time", time(), SQLITE3_INTEGER);
                    $stmt->bindValue(":uuid", $uuid, SQLITE3_TEXT);
                    $stmt->execute()->finalize();
                    $player->sendMessage($newLock > 0
                        ? $this->text($player, "Too many attempts. Try again later.", "Tedad-e talash ziad ast. Baad dobare emtehan konid.")
                        : $this->text($player, "Incorrect password.", "Ramz eshtebah ast."));
                    $this->showLoginForm($player);
                    return;
                }
                $stmt = $this->db->prepare("UPDATE accounts SET failed_attempts = 0, locked_until = 0, last_name = :name, updated_at = :time WHERE uuid = :uuid");
                $stmt->bindValue(":name", $player->getName(), SQLITE3_TEXT);
                $stmt->bindValue(":time", time(), SQLITE3_INTEGER);
                $stmt->bindValue(":uuid", $uuid, SQLITE3_TEXT);
                $stmt->execute()->finalize();
                // Do not clear a shared network's failure counter when one account succeeds.
                // The rolling window expires naturally for every client behind the same NAT.
                $this->security->audit($uuid, "login_success");
                $lang = (string) ($row["language"] ?? $this->defaultLanguage);
                $this->playerLanguages[$uuid] = in_array($lang, ["english", "finglish"], true) ? $lang : $this->defaultLanguage;
                $this->markAuthenticated($player);
                if(isset($result["hash"]) && is_string($result["hash"])){
                    $this->updatePasswordHash($player, $result["hash"]);
                }
                $legacyHash = $this->legacyUsers->get($this->legacyKey($player));
                if(is_string($legacyHash) && $legacyHash !== "" && hash_equals($legacyHash, (string) $row["password_hash"])){
                    $this->legacyUsers->remove($this->legacyKey($player));
                    $this->legacyUsers->save();
                }
                $player->sendMessage($this->text($player, "Login successful. Welcome!", "Vorood movafagh bood. Khosh amadid!"));
                $this->showMenu($player);
                return;
            }

            if($operation === "change-password"){
                if(empty($result["verified"])){
                    $player->sendMessage($this->text($player, "Current password is incorrect.", "Ramz-e ghadimi eshtebah ast."));
                    $this->showPasswordForm($player);
                    return;
                }
                if(!isset($result["hash"]) || !is_string($result["hash"])) throw new \RuntimeException("Password worker returned no hash.");
                $this->updatePasswordHash($player, $result["hash"]);
                $this->security->audit($uuid, "password_changed");
                $player->sendMessage($this->text($player, "Password updated.", "Ramz ba movafaghiat taghir kard."));
                $this->showMenu($player);
            }
        }catch(Throwable $exception){
            $this->getLogger()->error("Password completion error: " . $exception->getMessage());
            $player->sendMessage($this->text($player, "The operation failed. Please contact staff.", "Amaliyat anjam nashod. Ba staff tamas begirid."));
        }
    }

    private function showLoginForm(Player $player) : void{
        $player->sendForm(new AuthForm(
            $this->text($player, "Login", "Vorood"),
            $this->text($player, "Enter your password.", "Ramz khod ra vared konid."),
            [$this->text($player, "Password", "Ramz")],
            function(Player $target, mixed $data) : void{
                if(is_array($data) && isset($data[1]) && is_string($data[1])){
                    $this->authenticate($target, $data[1]);
                }
            }
        ));
    }

    private function showRegisterForm(Player $player) : void{
        $player->sendForm(new AuthForm(
            $this->text($player, "Create Account", "Sakht Hesab"),
            $this->text($player, "Choose a strong password (10-72 bytes).", "Ramz ghavi entekhab konid (10 ta 72 byte)."),
            [$this->text($player, "Password", "Ramz"), $this->text($player, "Confirm Password", "Taiid Ramz")],
            function(Player $target, mixed $data) : void{
                if(!is_array($data) || !isset($data[1], $data[2]) || !is_string($data[1]) || !is_string($data[2])){
                    return;
                }
                if(!$this->validPassword($data[1])){
                    $target->sendMessage($this->text($target, "Password must be 10-72 bytes.", "Ramz bayad 10 ta 72 byte bashad."));
                    $this->showRegisterForm($target);
                    return;
                }
                if(!hash_equals($data[1], $data[2])){
                    $target->sendMessage($this->text($target, "Passwords do not match.", "Ramzha yeksan nistand."));
                    $this->showRegisterForm($target);
                    return;
                }

                try{
                    if($this->account($this->key($target)) !== null){
                        $target->sendMessage($this->text($target, "Account already exists.", "Hesab az ghabl vojood darad."));
                        $this->showLoginForm($target);
                        return;
                    }
                    $legacy = $this->legacyUsers->get($this->legacyKey($target));
                    if(is_string($legacy) && $legacy !== ""){
                        $target->sendMessage($this->text($target, "Legacy account found. Please log in to migrate it.", "Hesab ghadimi peyda shod; login konid."));
                        $this->showLoginForm($target);
                        return;
                    }
                    $this->startPasswordTask($target, "register", $data[1]);
                }catch(Throwable $exception){
                    $this->getLogger()->error("Registration error: " . $exception->getMessage());
                    $target->sendMessage($this->text($target, "Could not create account. Contact staff.", "Sakht hesab anjam nashod. Ba staff tamas begirid."));
                }
            }
        ));
    }

    private function showPasswordForm(Player $player) : void{
        $player->sendForm(new AuthForm(
            $this->text($player, "Change Password", "Taghire Ramz"),
            $this->text($player, "Enter your current and new password.", "Ramz ghadimi va jadid ra vared konid."),
            [$this->text($player, "Current Password", "Ramz Ghadimi"), $this->text($player, "New Password", "Ramz Jadid")],
            function(Player $target, mixed $data) : void{
                if(!$this->isAuthenticated($target) || !is_array($data) || !isset($data[1], $data[2]) || !is_string($data[1]) || !is_string($data[2])){
                    return;
                }
                if(!$this->validPassword($data[2])){
                    $target->sendMessage($this->text($target, "New password must be 10-72 bytes.", "Ramz jadid bayad 10 ta 72 byte bashad."));
                    $this->showPasswordForm($target);
                    return;
                }
                $row = $this->account($this->key($target));
                if($row === null) return;
                $this->startPasswordTask($target, "change-password", $data[1], (string) $row["password_hash"], $data[2]);
            }
        ));
    }

    private function showLanguageForm(Player $player) : void{
        $player->sendForm(new LanguageForm($this->language($player), function(Player $target, mixed $data) : void{
            if(!$this->isAuthenticated($target) || !is_int($data) || !in_array($data, [0, 1], true)) return;
            $language = $data === 0 ? "english" : "finglish";
            $stmt = $this->db->prepare("UPDATE accounts SET language = :language, updated_at = :time WHERE uuid = :uuid");
            $stmt->bindValue(":language", $language, SQLITE3_TEXT);
            $stmt->bindValue(":time", time(), SQLITE3_INTEGER);
            $stmt->bindValue(":uuid", $this->key($target), SQLITE3_TEXT);
            $stmt->execute()->finalize();
            $this->playerLanguages[$this->key($target)] = $language;
            $target->sendMessage($this->text($target, "Language preference saved.", "Zaban-e shoma zakhire shod."));
            $this->showMenu($target);
        }));
    }

    private function showMenu(Player $player) : void{
        $player->sendForm(new MenuForm($this->language($player), function(Player $target, mixed $data) : void{
            if(!$this->isAuthenticated($target) || !is_int($data)){
                return;
            }
            if($data === 0){
                $this->showPasswordForm($target);
            }elseif($data === 1){
                unset($this->authenticated[$this->key($target)]);
                $this->joinedAt[$this->key($target)] = time();
                $target->sendMessage($this->text($target, "You are logged out.", "Az hesab kharej shodid."));
                $this->showLoginForm($target);
            }elseif($data === 2){
                $this->showLanguageForm($target);
            }
        }));
    }

    private function markAuthenticated(Player $player) : void{
        $id = $this->key($player);
        $this->authenticated[$id] = true;
        unset($this->joinedAt[$id]);
    }

    private function authenticate(Player $player, string $password) : void{
        $uuid = $this->key($player);
        try{
            if($this->security->isIpLocked($player->getNetworkSession()->getIp())){
                $player->sendMessage($this->text($player, "Too many login attempts from this network. Try again later.", "Tedad-e talash az in network ziad ast. Baad dobare emtehan konid."));
                $this->showLoginForm($player);
                return;
            }
            $row = $this->account($uuid);
            $oldHash = $this->legacyUsers->get($this->legacyKey($player));
            $legacy = is_string($oldHash) && $oldHash !== "";
            if($row === null && $legacy){
                $now = time();
                $stmt = $this->db->prepare("INSERT OR IGNORE INTO accounts(uuid, last_name, password_hash, created_at, updated_at, language) VALUES(:uuid, :name, :hash, :created, :updated, :language)");
                $stmt->bindValue(":uuid", $uuid, SQLITE3_TEXT);
                $stmt->bindValue(":name", $player->getName(), SQLITE3_TEXT);
                $stmt->bindValue(":hash", $oldHash, SQLITE3_TEXT);
                $stmt->bindValue(":created", $now, SQLITE3_INTEGER);
                $stmt->bindValue(":updated", $now, SQLITE3_INTEGER);
                $stmt->bindValue(":language", $this->defaultLanguage, SQLITE3_TEXT);
                $stmt->execute()->finalize();
                $row = $this->account($uuid);
            }
            if($row === null){
                $player->sendMessage($this->text($player, "No account found. Create one first.", "Hesab peyda nashod. Aval hesab besazid."));
                $this->showRegisterForm($player);
                return;
            }
            $lockedUntil = (int) ($row["locked_until"] ?? 0);
            if($lockedUntil > time()){
                $remaining = $lockedUntil - time();
                $player->sendMessage($this->text($player, "Login locked for {$remaining} seconds.", "Vorood baraye {$remaining} sanie ghofl ast."));
                $this->showLoginForm($player);
                return;
            }
            $this->startPasswordTask($player, "login", $password, (string) $row["password_hash"]);
        }catch(Throwable $exception){
            $this->getLogger()->error("Authentication preparation error: " . $exception->getMessage());
            $player->sendMessage($this->text($player, "Authentication is temporarily unavailable.", "Emkan vorood felan mojood nist."));
        }
    }

    public function onJoin(PlayerJoinEvent $event) : void{
        $player = $event->getPlayer();
        $id = $this->key($player);
        unset($this->authenticated[$id]);
        $this->joinedAt[$id] = time();

        try{
            $accountRow = $this->account($id);
            $language = (string) ($accountRow["language"] ?? $this->defaultLanguage);
            $this->playerLanguages[$id] = in_array($language, ["english", "finglish"], true) ? $language : $this->defaultLanguage;
            $hasAccount = $accountRow !== null;
            $legacy = $this->legacyUsers->get($this->legacyKey($player));
            if($hasAccount || (is_string($legacy) && $legacy !== "")){
                $player->sendMessage($this->text($player, "Please log in.", "Lotfan login konid."));
                $this->showLoginForm($player);
            }else{
                $player->sendMessage($this->text($player, "Create your account to continue.", "Baraye edame hesab besazid."));
                $this->showRegisterForm($player);
            }
        }catch(Throwable $exception){
            $this->getLogger()->error("Join authentication error: " . $exception->getMessage());
            $player->kick($this->text($player, "Authentication service unavailable.", "System-e vorood mojood nist."));
        }
    }

    public function onQuit(PlayerQuitEvent $event) : void{
        $id = $this->key($event->getPlayer());
        unset($this->authenticated[$id], $this->joinedAt[$id], $this->pendingTasks[$id], $this->playerLanguages[$id]);
    }

    public function onCommandEvent(CommandEvent $event) : void{
        $sender = $event->getSender();
        if($sender instanceof Player && !$this->isAuthenticated($sender)){
            $event->cancel();
            $sender->sendMessage($this->text($sender, "Please authenticate using the form.", "Az form baraye vorood estefade konid."));
        }
    }

    public function onChat(PlayerChatEvent $event) : void{
        if(!$this->isAuthenticated($event->getPlayer())){
            $event->cancel();
        }
    }

    public function onMove(PlayerMoveEvent $event) : void{
        if(!$this->isAuthenticated($event->getPlayer())){
            $from = $event->getFrom();
            $to = $event->getTo();
            if($from->getFloorX() !== $to->getFloorX() || $from->getFloorY() !== $to->getFloorY() || $from->getFloorZ() !== $to->getFloorZ()){
                $event->cancel();
            }
        }
    }

    /** Blocks slot moves, splits, drags and creative inventory actions before authentication. */
    public function onInventoryTransaction(InventoryTransactionEvent $event) : void{
        foreach($event->getTransaction()->getInventories() as $inventory){
            foreach($inventory->getViewers() as $viewer){
                if(!$this->isAuthenticated($viewer)){
                    $event->cancel();
                    return;
                }
            }
        }
    }

    public function onInteract(PlayerInteractEvent $event) : void{
        if(!$this->isAuthenticated($event->getPlayer())) $event->cancel();
    }

    public function onBreak(BlockBreakEvent $event) : void{
        if(!$this->isAuthenticated($event->getPlayer())) $event->cancel();
    }

    public function onPlace(BlockPlaceEvent $event) : void{
        if(!$this->isAuthenticated($event->getPlayer())) $event->cancel();
    }

    public function onDrop(PlayerDropItemEvent $event) : void{
        if(!$this->isAuthenticated($event->getPlayer())) $event->cancel();
    }

    public function onConsume(PlayerItemConsumeEvent $event) : void{
        if(!$this->isAuthenticated($event->getPlayer())) $event->cancel();
    }

    public function onItemUse(PlayerItemUseEvent $event) : void{
        if(!$this->isAuthenticated($event->getPlayer())) $event->cancel();
    }

    public function onBucket(PlayerBucketEvent $event) : void{
        if(!$this->isAuthenticated($event->getPlayer())) $event->cancel();
    }

    public function onEntityInteract(PlayerEntityInteractEvent $event) : void{
        if(!$this->isAuthenticated($event->getPlayer())) $event->cancel();
    }

    public function onBlockPick(PlayerBlockPickEvent $event) : void{
        if(!$this->isAuthenticated($event->getPlayer())) $event->cancel();
    }

    public function onToggleFlight(PlayerToggleFlightEvent $event) : void{
        if(!$this->isAuthenticated($event->getPlayer())) $event->cancel();
    }

    public function onItemPickup(EntityItemPickupEvent $event) : void{
        $collector = $event->getEntity();
        if($collector instanceof Player && !$this->isAuthenticated($collector)){
            $event->cancel();
        }
    }

    public function onProjectileLaunch(ProjectileLaunchEvent $event) : void{
        $owner = $event->getEntity()->getOwningEntity();
        if($owner instanceof Player && !$this->isAuthenticated($owner)){
            $event->cancel();
        }
    }

    public function onDamageByEntity(EntityDamageByEntityEvent $event) : void{
        $damager = $event->getDamager();
        if($damager instanceof Player && !$this->isAuthenticated($damager)){
            $event->cancel();
            return;
        }
        if($damager instanceof Projectile){
            $owner = $damager->getOwningEntity();
            if($owner instanceof Player && !$this->isAuthenticated($owner)){
                $event->cancel();
            }
        }
    }

    public function onDamage(EntityDamageEvent $event) : void{
        $entity = $event->getEntity();
        if($entity instanceof Player && !$this->isAuthenticated($entity)){
            $event->cancel();
        }
    }
}
