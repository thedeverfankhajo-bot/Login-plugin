<?php
declare(strict_types=1);

namespace RealErfanPM\Login;

use Closure;
use pocketmine\event\Listener;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\inventory\InventoryTransactionEvent;
use pocketmine\event\player\PlayerChatEvent;
use pocketmine\event\player\PlayerCommandPreprocessEvent;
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
use SQLite3;
use Throwable;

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

    public function __construct(callable $callback){
        $this->callback = Closure::fromCallable($callback);
    }

    public function jsonSerialize() : array{
        return [
            "type" => "form",
            "title" => "Account Menu",
            "content" => "You are signed in. / Shoma vared hesab hastid.",
            "buttons" => [
                ["text" => "Change Password / Taghire Ramz"],
                ["text" => "Log Out / Khorooj"],
                ["text" => "Close / Bastan"]
            ]
        ];
    }

    public function handleResponse(Player $player, $data) : void{
        ($this->callback)($player, $data);
    }
}

final class Main extends PluginBase implements Listener{
    private SQLite3 $db;
    private Config $legacyUsers;
    /** @var array<string, true> */
    private array $authenticated = [];
    /** @var array<string, int> */
    private array $joinedAt = [];
    private int $maxAttempts = 5;
    private int $lockSeconds = 300;
    private int $authTimeout = 120;

    protected function onEnable() : void{
        @mkdir($this->getDataFolder(), 0770, true);
        $this->saveDefaultConfig();
        $cfg = $this->getConfig();
        $this->maxAttempts = max(3, min(20, (int) $cfg->get("max-login-attempts", 5)));
        $this->lockSeconds = max(10, min(86400, (int) $cfg->get("login-lock-seconds", 300)));
        $this->authTimeout = max(30, min(900, (int) $cfg->get("authentication-timeout-seconds", 120)));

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
        $this->db->exec("CREATE INDEX IF NOT EXISTS idx_accounts_name ON accounts(last_name COLLATE NOCASE)");
        $this->legacyUsers = new Config($this->getDataFolder() . "users.yml", Config::YAML, []);
        $this->getServer()->getPluginManager()->registerEvents($this, $this);

        $this->getScheduler()->scheduleRepeatingTask(new ClosureTask(function() : void{
            $now = time();
            foreach($this->getServer()->getOnlinePlayers() as $player){
                $id = $this->key($player);
                if(!$this->isAuthenticated($player) && isset($this->joinedAt[$id]) && $now - $this->joinedAt[$id] >= $this->authTimeout){
                    $player->kick("Authentication timed out. / Mohlat vorood tamam shod.");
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

    private function passwordAlgorithm() : string|int{
        return defined("PASSWORD_ARGON2ID") ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
    }

    private function hashPassword(string $password) : string{
        $hash = password_hash($password, $this->passwordAlgorithm());
        if(!is_string($hash)){
            throw new \RuntimeException("Password hashing failed.");
        }
        return $hash;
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

    private function insertAccount(Player $player, string $password) : void{
        $now = time();
        $stmt = $this->db->prepare(
            "INSERT INTO accounts(uuid, last_name, password_hash, created_at, updated_at) " .
            "VALUES(:uuid, :name, :hash, :created, :updated)"
        );
        $stmt->bindValue(":uuid", $this->key($player), SQLITE3_TEXT);
        $stmt->bindValue(":name", $player->getName(), SQLITE3_TEXT);
        $stmt->bindValue(":hash", $this->hashPassword($password), SQLITE3_TEXT);
        $stmt->bindValue(":created", $now, SQLITE3_INTEGER);
        $stmt->bindValue(":updated", $now, SQLITE3_INTEGER);
        $stmt->execute()->finalize();
    }

    private function updatePassword(Player $player, string $password) : void{
        $stmt = $this->db->prepare("UPDATE accounts SET password_hash = :hash, updated_at = :time WHERE uuid = :uuid");
        $stmt->bindValue(":hash", $this->hashPassword($password), SQLITE3_TEXT);
        $stmt->bindValue(":time", time(), SQLITE3_INTEGER);
        $stmt->bindValue(":uuid", $this->key($player), SQLITE3_TEXT);
        $stmt->execute()->finalize();
    }

    private function showLoginForm(Player $player) : void{
        $player->sendForm(new AuthForm(
            "Login / Vorood",
            "Enter your password. / Ramz khod ra vared konid.",
            ["Password / Ramz"],
            function(Player $target, mixed $data) : void{
                if(is_array($data) && isset($data[1]) && is_string($data[1])){
                    $this->authenticate($target, $data[1]);
                }
            }
        ));
    }

    private function showRegisterForm(Player $player) : void{
        $player->sendForm(new AuthForm(
            "Create Account / Sakht Hesab",
            "Choose a strong password (10-72 bytes). / Ramz ghavi entekhab konid (10 ta 72 byte).",
            ["Password / Ramz", "Confirm Password / Taiid Ramz"],
            function(Player $target, mixed $data) : void{
                if(!is_array($data) || !isset($data[1], $data[2]) || !is_string($data[1]) || !is_string($data[2])){
                    return;
                }
                if(!$this->validPassword($data[1])){
                    $target->sendMessage("Password must be 10-72 bytes. / Ramz bayad 10 ta 72 byte bashad.");
                    $this->showRegisterForm($target);
                    return;
                }
                if(!hash_equals($data[1], $data[2])){
                    $target->sendMessage("Passwords do not match. / Ramzha yeksan nistand.");
                    $this->showRegisterForm($target);
                    return;
                }

                try{
                    if($this->account($this->key($target)) !== null){
                        $target->sendMessage("Account already exists. / Hesab az ghabl vojood darad.");
                        $this->showLoginForm($target);
                        return;
                    }
                    $legacy = $this->legacyUsers->get($this->legacyKey($target));
                    if(is_string($legacy) && $legacy !== ""){
                        $target->sendMessage("Legacy account found. Please log in to migrate it. / Hesab ghadimi peyda shod; login konid.");
                        $this->showLoginForm($target);
                        return;
                    }
                    $this->insertAccount($target, $data[1]);
                    $this->markAuthenticated($target);
                    $target->sendMessage("Account created successfully. / Hesab ba movafaghiat sakhte shod.");
                    $this->showMenu($target);
                }catch(Throwable $exception){
                    $this->getLogger()->error("Registration error: " . $exception->getMessage());
                    $target->sendMessage("Could not create account. Contact staff. / Sakht hesab anjam nashod.");
                }
            }
        ));
    }

    private function showPasswordForm(Player $player) : void{
        $player->sendForm(new AuthForm(
            "Change Password / Taghire Ramz",
            "Enter your current and new password. / Ramz ghadimi va jadid ra vared konid.",
            ["Current Password / Ramz Ghadimi", "New Password / Ramz Jadid"],
            function(Player $target, mixed $data) : void{
                if(!$this->isAuthenticated($target) || !is_array($data) || !isset($data[1], $data[2]) || !is_string($data[1]) || !is_string($data[2])){
                    return;
                }
                if(!$this->validPassword($data[2])){
                    $target->sendMessage("New password must be 10-72 bytes. / Ramz jadid bayad 10 ta 72 byte bashad.");
                    $this->showPasswordForm($target);
                    return;
                }
                try{
                    $row = $this->account($this->key($target));
                    if($row === null || !password_verify($data[1], (string) $row["password_hash"])){
                        $target->sendMessage("Current password is incorrect. / Ramz ghadimi eshtebah ast.");
                        $this->showPasswordForm($target);
                        return;
                    }
                    $this->updatePassword($target, $data[2]);
                    $target->sendMessage("Password updated. / Ramz ba movafaghiat taghir kard.");
                    $this->showMenu($target);
                }catch(Throwable $exception){
                    $this->getLogger()->error("Password update error: " . $exception->getMessage());
                    $target->sendMessage("Could not update password. / Taghire ramz anjam nashod.");
                }
            }
        ));
    }

    private function showMenu(Player $player) : void{
        $player->sendForm(new MenuForm(function(Player $target, mixed $data) : void{
            if(!$this->isAuthenticated($target) || !is_int($data)){
                return;
            }
            if($data === 0){
                $this->showPasswordForm($target);
            }elseif($data === 1){
                unset($this->authenticated[$this->key($target)]);
                $this->joinedAt[$this->key($target)] = time();
                $target->sendMessage("You are logged out. / Az hesab kharej shodid.");
                $this->showLoginForm($target);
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
        $now = time();

        try{
            $row = $this->account($uuid);
            $oldHash = $this->legacyUsers->get($this->legacyKey($player));
            $legacy = is_string($oldHash) && $oldHash !== "";
            if($row === null){
                if($legacy){
                    $stmt = $this->db->prepare(
                        "INSERT OR IGNORE INTO accounts(uuid, last_name, password_hash, created_at, updated_at) " .
                        "VALUES(:uuid, :name, :hash, :created, :updated)"
                    );
                    $stmt->bindValue(":uuid", $uuid, SQLITE3_TEXT);
                    $stmt->bindValue(":name", $player->getName(), SQLITE3_TEXT);
                    $stmt->bindValue(":hash", $oldHash, SQLITE3_TEXT);
                    $stmt->bindValue(":created", $now, SQLITE3_INTEGER);
                    $stmt->bindValue(":updated", $now, SQLITE3_INTEGER);
                    $stmt->execute()->finalize();
                    $row = $this->account($uuid);
                }
            }

            if($row === null){
                $player->sendMessage("No account found. Create one when prompted. / Hesab peyda nashod.");
                $this->showRegisterForm($player);
                return;
            }

            $lockedUntil = (int) ($row["locked_until"] ?? 0);
            if($lockedUntil > $now){
                $remaining = $lockedUntil - $now;
                $player->sendMessage("Login locked for {$remaining} seconds. / Vorood baraye {$remaining} sanie ghofl ast.");
                $this->showLoginForm($player);
                return;
            }

            if(!password_verify($password, (string) $row["password_hash"])){
                $attempts = (int) ($row["failed_attempts"] ?? 0) + 1;
                $newLock = $attempts >= $this->maxAttempts ? $now + $this->lockSeconds : 0;
                if($newLock > 0){
                    $attempts = 0;
                }
                $stmt = $this->db->prepare(
                    "UPDATE accounts SET failed_attempts = :attempts, locked_until = :locked, updated_at = :time WHERE uuid = :uuid"
                );
                $stmt->bindValue(":attempts", $attempts, SQLITE3_INTEGER);
                $stmt->bindValue(":locked", $newLock, SQLITE3_INTEGER);
                $stmt->bindValue(":time", $now, SQLITE3_INTEGER);
                $stmt->bindValue(":uuid", $uuid, SQLITE3_TEXT);
                $stmt->execute()->finalize();

                if($newLock > 0){
                    $player->sendMessage("Too many attempts. Try again later. / Talash bis az had; baad dobare emtehan konid.");
                }else{
                    $player->sendMessage("Incorrect password. / Ramz eshtebah ast.");
                }
                $this->showLoginForm($player);
                return;
            }

            if($legacy && hash_equals((string) $oldHash, (string) $row["password_hash"])){
                $this->legacyUsers->remove($this->legacyKey($player));
                $this->legacyUsers->save();
            }

            $stmt = $this->db->prepare(
                "UPDATE accounts SET failed_attempts = 0, locked_until = 0, last_name = :name, updated_at = :time WHERE uuid = :uuid"
            );
            $stmt->bindValue(":name", $player->getName(), SQLITE3_TEXT);
            $stmt->bindValue(":time", $now, SQLITE3_INTEGER);
            $stmt->bindValue(":uuid", $uuid, SQLITE3_TEXT);
            $stmt->execute()->finalize();

            if(password_needs_rehash((string) $row["password_hash"], $this->passwordAlgorithm())){
                $this->updatePassword($player, $password);
            }

            $this->markAuthenticated($player);
            $player->sendMessage("Login successful. Welcome! / Vorood movafagh.");
            $this->showMenu($player);
        }catch(Throwable $exception){
            $this->getLogger()->error("Authentication error: " . $exception->getMessage());
            $player->sendMessage("Authentication is temporarily unavailable. / Emkan vorood mojood nist.");
        }
    }

    public function onJoin(PlayerJoinEvent $event) : void{
        $player = $event->getPlayer();
        $id = $this->key($player);
        unset($this->authenticated[$id]);
        $this->joinedAt[$id] = time();

        try{
            $hasAccount = $this->account($id) !== null;
            $legacy = $this->legacyUsers->get($this->legacyKey($player));
            if($hasAccount || (is_string($legacy) && $legacy !== "")){
                $player->sendMessage("Please log in. / Lotfan login konid.");
                $this->showLoginForm($player);
            }else{
                $player->sendMessage("Create your account to continue. / Baraye edame hesab besazid.");
                $this->showRegisterForm($player);
            }
        }catch(Throwable $exception){
            $this->getLogger()->error("Join authentication error: " . $exception->getMessage());
            $player->kick("Authentication service unavailable. / System vorood mojood nist.");
        }
    }

    public function onQuit(PlayerQuitEvent $event) : void{
        $id = $this->key($event->getPlayer());
        unset($this->authenticated[$id], $this->joinedAt[$id]);
    }

    public function onCommandPreprocess(PlayerCommandPreprocessEvent $event) : void{
        if(!$this->isAuthenticated($event->getPlayer())){
            $event->cancel();
            $event->getPlayer()->sendMessage("Please authenticate using the form. / Az form baraye vorood estefade konid.");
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

    public function onDamage(EntityDamageEvent $event) : void{
        $entity = $event->getEntity();
        if($entity instanceof Player && !$this->isAuthenticated($entity)){
            $event->cancel();
        }
    }
}
