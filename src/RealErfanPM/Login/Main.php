<?php
declare(strict_types=1);
namespace RealErfanPM\Login;

use Closure;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\event\Listener;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\entity\EntityDamageEvent;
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
    public function __construct(private string $title, private string $description, private array $fields, callable $callback){
        $this->callback = Closure::fromCallable($callback);
    }
    public function jsonSerialize() : array{
        $content = [["type" => "label", "text" => $this->description]];
        foreach($this->fields as $field){
            $content[] = ["type" => "input", "text" => $field, "placeholder" => "", "default" => ""];
        }
        return ["type" => "custom_form", "title" => $this->title, "content" => $content];
    }
    public function handleResponse(Player $player, $data) : void{
        ($this->callback)($player, $data);
    }
}

final class Main extends PluginBase implements Listener{
    private SQLite3 $db;
    private Config $legacyUsers;
    private array $authenticated = [];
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
        $this->db->enableExceptions(true);
        $this->db->busyTimeout(5000);
        $this->db->exec("PRAGMA journal_mode=WAL");
        $this->db->exec("CREATE TABLE IF NOT EXISTS accounts (uuid TEXT PRIMARY KEY NOT NULL, last_name TEXT NOT NULL, password_hash TEXT NOT NULL, failed_attempts INTEGER NOT NULL DEFAULT 0, locked_until INTEGER NOT NULL DEFAULT 0, created_at INTEGER NOT NULL, updated_at INTEGER NOT NULL)");
        $this->db->exec("CREATE INDEX IF NOT EXISTS idx_accounts_name ON accounts(last_name COLLATE NOCASE)");
        $this->legacyUsers = new Config($this->getDataFolder() . "users.yml", Config::YAML, []);
        $this->getServer()->getPluginManager()->registerEvents($this, $this);
        $this->getScheduler()->scheduleRepeatingTask(new ClosureTask(function() : void{
            $now = time();
            foreach($this->getServer()->getOnlinePlayers() as $player){
                $id = $this->key($player);
                if(!$this->isAuthenticated($player) && isset($this->joinedAt[$id]) && $now - $this->joinedAt[$id] >= $this->authTimeout){
                    $player->kick("مهلت احراز هویت به پایان رسید.");
                }
            }
        }), 20);
        $this->getLogger()->info("RealErfanLogin 3.0.0 enabled: Bedrock forms + SQLite.");
    }

    protected function onDisable() : void{
        if(isset($this->db)) $this->db->close();
        $this->authenticated = [];
    }

    private function key(Player $p) : string{ return $p->getUniqueId()->toString(); }
    private function legacyKey(Player $p) : string{ return strtolower($p->getName()); }
    private function isAuthenticated(Player $p) : bool{ return isset($this->authenticated[$this->key($p)]); }
    private function algorithm() : string|int{ return defined("PASSWORD_ARGON2ID") ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT; }
    private function hashPassword(string $password) : string{
        $hash = password_hash($password, $this->algorithm());
        if(!is_string($hash)) throw new \RuntimeException("Password hashing failed");
        return $hash;
    }
    private function validPassword(string $password) : bool{ return strlen($password) >= 10 && strlen($password) <= 72; }
    private function account(string $uuid) : ?array{
        $stmt = $this->db->prepare("SELECT * FROM accounts WHERE uuid=:uuid LIMIT 1");
        $stmt->bindValue(":uuid", $uuid, SQLITE3_TEXT);
        $result = $stmt->execute();
        $row = $result->fetchArray(SQLITE3_ASSOC);
        $result->finalize();
        return is_array($row) ? $row : null;
    }
    private function insertAccount(Player $p, string $password) : void{
        $now = time();
        $stmt = $this->db->prepare("INSERT INTO accounts(uuid,last_name,password_hash,created_at,updated_at) VALUES(:uuid,:name,:hash,:created,:updated)");
        $stmt->bindValue(":uuid", $this->key($p), SQLITE3_TEXT);
        $stmt->bindValue(":name", $p->getName(), SQLITE3_TEXT);
        $stmt->bindValue(":hash", $this->hashPassword($password), SQLITE3_TEXT);
        $stmt->bindValue(":created", $now, SQLITE3_INTEGER);
        $stmt->bindValue(":updated", $now, SQLITE3_INTEGER);
        $stmt->execute()->finalize();
    }
    private function updatePassword(Player $p, string $password) : void{
        $stmt = $this->db->prepare("UPDATE accounts SET password_hash=:hash,updated_at=:time WHERE uuid=:uuid");
        $stmt->bindValue(":hash", $this->hashPassword($password), SQLITE3_TEXT);
        $stmt->bindValue(":time", time(), SQLITE3_INTEGER);
        $stmt->bindValue(":uuid", $this->key($p), SQLITE3_TEXT);
        $stmt->execute()->finalize();
    }
    private function sendLoginForm(Player $p) : void{
        $p->sendForm(new AuthForm("§l§6ورود به حساب", "رمز عبور خود را وارد کنید. رمز در دستور چت ارسال نمی‌شود.", ["رمز عبور"], function(Player $player, mixed $data) : void{
            if(is_array($data) && isset($data[1]) && is_string($data[1])) $this->authenticate($player, $data[1]);
        }));
    }
    private function sendRegisterForm(Player $p) : void{
        $p->sendForm(new AuthForm("§l§aساخت حساب", "رمز باید حداقل ۱۰ و حداکثر ۷۲ بایت باشد.", ["رمز عبور", "تکرار رمز عبور"], function(Player $player, mixed $data) : void{
            if(!is_array($data) || !isset($data[1], $data[2]) || !is_string($data[1]) || !is_string($data[2])) return;
            if(!$this->validPassword($data[1])){ $player->sendMessage("§cرمز باید حداقل ۱۰ و حداکثر ۷۲ بایت باشد."); return; }
            if(!hash_equals($data[1], $data[2])){ $player->sendMessage("§cرمزها یکسان نیستند."); $this->sendRegisterForm($player); return; }
            if($this->account($this->key($player)) !== null){ $player->sendMessage("§cحساب قبلاً ثبت شده است."); return; }
            $legacy = $this->legacyUsers->get($this->legacyKey($player));
            if(is_string($legacy) && $legacy !== ""){ $player->sendMessage("§eحساب قدیمی پیدا شد؛ لطفاً وارد شوید تا منتقل شود."); $this->sendLoginForm($player); return; }
            try{
                $this->insertAccount($player, $data[1]);
                $this->authenticated[$this->key($player)] = true;
                unset($this->joinedAt[$this->key($player)]);
                $player->sendMessage("§aحساب با موفقیت ساخته شد.");
            }catch(Throwable $e){
                $this->getLogger()->error("Registration storage error: " . $e->getMessage());
                $player->sendMessage("§cساخت حساب انجام نشد. با مدیر سرور تماس بگیرید.");
            }
        }));
    }
    private function sendChangeForm(Player $p) : void{
        $p->sendForm(new AuthForm("§l§eتغییر رمز", "رمز فعلی و رمز جدید را وارد کنید.", ["رمز فعلی", "رمز جدید"], function(Player $player, mixed $data) : void{
            if(!is_array($data) || !isset($data[1], $data[2]) || !is_string($data[1]) || !is_string($data[2])) return;
            if(!$this->validPassword($data[2])){ $player->sendMessage("§cرمز جدید باید ۱۰ تا ۷۲ بایت باشد."); return; }
            $row = $this->account($this->key($player));
            if($row === null || !password_verify($data[1], (string) $row["password_hash"])){ $player->sendMessage("§cرمز فعلی اشتباه است."); return; }
            try{ $this->updatePassword($player, $data[2]); $player->sendMessage("§aرمز با موفقیت تغییر کرد."); }
            catch(Throwable $e){ $this->getLogger()->error("Password update error: " . $e->getMessage()); $player->sendMessage("§cتغییر رمز انجام نشد."); }
        }));
    }

    private function authenticate(Player $p, string $password) : void{
        $uuid = $this->key($p);
        $now = time();
        try{
            $row = $this->account($uuid);
            $legacy = false;
            if($row === null){
                $old = $this->legacyUsers->get($this->legacyKey($p));
                if(is_string($old) && $old !== ""){ $row = ["password_hash" => $old, "failed_attempts" => 0, "locked_until" => 0]; $legacy = true; }
            }
            if($row === null){ $p->sendMessage("§cحسابی پیدا نشد؛ از /register استفاده کنید."); return; }
            $locked = (int) ($row["locked_until"] ?? 0);
            if($locked > $now){ $p->sendMessage("§cورود قفل است؛ " . ($locked - $now) . " ثانیه دیگر تلاش کنید."); return; }
            if(!password_verify($password, (string) $row["password_hash"])){
                $attempts = (int) ($row["failed_attempts"] ?? 0) + 1;
                $newLock = $attempts >= $this->maxAttempts ? $now + $this->lockSeconds : 0;
                if($newLock > 0) $attempts = 0;
                if(!$legacy){
                    $stmt = $this->db->prepare("UPDATE accounts SET failed_attempts=:attempts,locked_until=:locked,updated_at=:time WHERE uuid=:uuid");
                    $stmt->bindValue(":attempts", $attempts, SQLITE3_INTEGER);
                    $stmt->bindValue(":locked", $newLock, SQLITE3_INTEGER);
                    $stmt->bindValue(":time", $now, SQLITE3_INTEGER);
                    $stmt->bindValue(":uuid", $uuid, SQLITE3_TEXT);
                    $stmt->execute()->finalize();
                }
                $p->sendMessage($newLock > 0 ? "§cورود برای {$this->lockSeconds} ثانیه قفل شد." : "§cرمز اشتباه است.");
                return;
            }
            if($legacy){
                $stmt = $this->db->prepare("INSERT OR REPLACE INTO accounts(uuid,last_name,password_hash,failed_attempts,locked_until,created_at,updated_at) VALUES(:uuid,:name,:hash,0,0,:created,:updated)");
                $stmt->bindValue(":uuid", $uuid, SQLITE3_TEXT);
                $stmt->bindValue(":name", $p->getName(), SQLITE3_TEXT);
                $oldHash = (string) $row["password_hash"];
                $stmt->bindValue(":hash", password_needs_rehash($oldHash, $this->algorithm()) ? $this->hashPassword($password) : $oldHash, SQLITE3_TEXT);
                $stmt->bindValue(":created", $now, SQLITE3_INTEGER);
                $stmt->bindValue(":updated", $now, SQLITE3_INTEGER);
                $stmt->execute()->finalize();
                $this->legacyUsers->remove($this->legacyKey($p));
                $this->legacyUsers->save();
            }else{
                $stmt = $this->db->prepare("UPDATE accounts SET failed_attempts=0,locked_until=0,last_name=:name,updated_at=:time WHERE uuid=:uuid");
                $stmt->bindValue(":name", $p->getName(), SQLITE3_TEXT);
                $stmt->bindValue(":time", $now, SQLITE3_INTEGER);
                $stmt->bindValue(":uuid", $uuid, SQLITE3_TEXT);
                $stmt->execute()->finalize();
                if(password_needs_rehash((string) $row["password_hash"], $this->algorithm())) $this->updatePassword($p, $password);
            }
            $this->authenticated[$uuid] = true;
            unset($this->joinedAt[$uuid]);
            $p->sendMessage("§aورود موفقیت‌آمیز بود. خوش آمدید!");
        }catch(Throwable $e){
            $this->getLogger()->error("Authentication storage error: " . $e->getMessage());
            $p->sendMessage("§cفعلاً ورود ممکن نیست. با مدیر سرور تماس بگیرید.");
        }
    }

    public function onJoin(PlayerJoinEvent $event) : void{
        $p = $event->getPlayer(); $id = $this->key($p);
        unset($this->authenticated[$id]); $this->joinedAt[$id] = time();
        if($this->account($id) !== null || is_string($this->legacyUsers->get($this->legacyKey($p)))){ $p->sendMessage("§eبرای ورود /login را اجرا کنید."); $this->sendLoginForm($p); }
        else{ $p->sendMessage("§eبرای ساخت حساب /register را اجرا کنید."); $this->sendRegisterForm($p); }
    }
    public function onQuit(PlayerQuitEvent $event) : void{ $id = $this->key($event->getPlayer()); unset($this->authenticated[$id], $this->joinedAt[$id]); }

    public function onCommand(CommandSender $sender, Command $command, string $label, array $args) : bool{
        if(!$sender instanceof Player){ $sender->sendMessage("This command can only be used in-game."); return true; }
        if(count($args) !== 0){ $sender->sendMessage("§cبرای امنیت، رمز را به دستور اضافه نکنید؛ از فرم داخل بازی استفاده کنید."); return true; }
        switch(strtolower($command->getName())){
            case "register":
                if($this->isAuthenticated($sender)) $sender->sendMessage("§eشما وارد حساب هستید.");
                elseif($this->account($this->key($sender)) !== null) $sender->sendMessage("§eحساب موجود است؛ /login را اجرا کنید.");
                else $this->sendRegisterForm($sender);
                return true;
            case "login":
                if($this->isAuthenticated($sender)) $sender->sendMessage("§eشما وارد حساب هستید."); else $this->sendLoginForm($sender);
                return true;
            case "changepassword":
                if(!$this->isAuthenticated($sender)) $sender->sendMessage("§cابتدا وارد حساب شوید."); else $this->sendChangeForm($sender);
                return true;
            case "logout":
                if(!$this->isAuthenticated($sender)) $sender->sendMessage("§cوارد حساب نشده‌اید.");
                else{ unset($this->authenticated[$this->key($sender)]); $this->joinedAt[$this->key($sender)] = time(); $sender->sendMessage("§eاز حساب خارج شدید."); $this->sendLoginForm($sender); }
                return true;
        }
        return false;
    }

    public function onCommandPreprocess(PlayerCommandPreprocessEvent $event) : void{
        $p = $event->getPlayer();
        if($this->isAuthenticated($p)) return;
        if(preg_match('~^/(login|l|register|reg)(?:\s|$)~i', trim($event->getMessage())) !== 1){ $event->cancel(); $p->sendMessage("§cابتدا احراز هویت شوید."); }
    }
    public function onChat(PlayerChatEvent $event) : void{ if(!$this->isAuthenticated($event->getPlayer())) $event->cancel(); }
    public function onMove(PlayerMoveEvent $event) : void{
        if(!$this->isAuthenticated($event->getPlayer())){
            $a=$event->getFrom(); $b=$event->getTo();
            if($a->getFloorX()!==$b->getFloorX() || $a->getFloorY()!==$b->getFloorY() || $a->getFloorZ()!==$b->getFloorZ()) $event->cancel();
        }
    }
    public function onInteract(PlayerInteractEvent $event) : void{ if(!$this->isAuthenticated($event->getPlayer())) $event->cancel(); }
    public function onBreak(BlockBreakEvent $event) : void{ if(!$this->isAuthenticated($event->getPlayer())) $event->cancel(); }
    public function onPlace(BlockPlaceEvent $event) : void{ if(!$this->isAuthenticated($event->getPlayer())) $event->cancel(); }
    public function onDrop(PlayerDropItemEvent $event) : void{ if(!$this->isAuthenticated($event->getPlayer())) $event->cancel(); }
    public function onConsume(PlayerItemConsumeEvent $event) : void{ if(!$this->isAuthenticated($event->getPlayer())) $event->cancel(); }
    public function onDamage(EntityDamageEvent $event) : void{ $e=$event->getEntity(); if($e instanceof Player && !$this->isAuthenticated($e)) $event->cancel(); }
}
