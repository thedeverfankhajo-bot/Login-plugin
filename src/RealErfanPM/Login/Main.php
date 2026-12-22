<?php

declare(strict_types=1);

namespace RealErfanPM\Login;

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
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;
use pocketmine\utils\Config;

final class Main extends PluginBase implements Listener{

    private Config $users;
    /** @var array<string, true> */
    private array $authenticated = [];
    /** @var array<string, int> */
    private array $attempts = [];
    /** @var array<string, int> */
    private array $lockedUntil = [];
    /** @var array<string, int> */
    private array $joinedAt = [];

    private int $maxAttempts = 5;
    private int $lockSeconds = 60;
    private int $authTimeout = 120;

    protected function onEnable() : void{
        @mkdir($this->getDataFolder());
        $this->saveDefaultConfig();
        $config = $this->getConfig();
        $this->maxAttempts = max(3, (int) $config->get("max-login-attempts", 5));
        $this->lockSeconds = max(10, (int) $config->get("login-lock-seconds", 60));
        $this->authTimeout = max(30, (int) $config->get("authentication-timeout-seconds", 120));
        $this->users = new Config($this->getDataFolder() . "users.yml", Config::YAML, []);
        $this->getServer()->getPluginManager()->registerEvents($this, $this);

        $this->getScheduler()->scheduleRepeatingTask(new ClosureTask(function() : void{
            $now = time();
            foreach($this->getServer()->getOnlinePlayers() as $player){
                $key = $this->key($player);
                if(!$this->isAuthenticated($player) && isset($this->joinedAt[$key]) && $now - $this->joinedAt[$key] >= $this->authTimeout){
                    $player->kick("زمان ورود به پایان رسید. دوباره متصل شوید.");
                }
            }
        }), 20);

        $this->getLogger()->info("RealErfanLogin enabled (secure authentication).");
    }

    protected function onDisable() : void{
        $this->users->save();
        $this->authenticated = [];
    }

    private function key(Player $player) : string{
        return strtolower($player->getName());
    }

    private function isAuthenticated(Player $player) : bool{
        return isset($this->authenticated[$this->key($player)]);
    }

    private function passwordHash(string $password) : string{
        $algorithm = defined("PASSWORD_ARGON2ID") ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
        return password_hash($password, $algorithm);
    }

    private function validPassword(string $password) : bool{
        return strlen($password) >= 8 && strlen($password) <= 72;
    }

    public function onJoin(PlayerJoinEvent $event) : void{
        $player = $event->getPlayer();
        $key = $this->key($player);
        unset($this->authenticated[$key]);
        $this->attempts[$key] = 0;
        $this->joinedAt[$key] = time();

        if($this->users->exists($key)){
            $player->sendMessage("§eبرای ورود، از دستور §a/login <password> §eاستفاده کنید.");
        }else{
            $player->sendMessage("§eبرای ساخت حساب، از دستور §a/register <password> <confirm-password> §eاستفاده کنید.");
        }
    }

    public function onQuit(PlayerQuitEvent $event) : void{
        $key = $this->key($event->getPlayer());
        unset($this->authenticated[$key], $this->attempts[$key], $this->lockedUntil[$key], $this->joinedAt[$key]);
    }

    public function onCommand(CommandSender $sender, Command $command, string $label, array $args) : bool{
        if(!$sender instanceof Player){
            $sender->sendMessage("This command can only be used in-game.");
            return true;
        }

        $key = $this->key($sender);
        $commandName = strtolower($command->getName());

        if($commandName === "register"){
            if($this->users->exists($key)){
                $sender->sendMessage("§cاین حساب قبلاً ثبت شده است. از /login استفاده کنید.");
                return true;
            }
            if(count($args) !== 2){
                $sender->sendMessage("§cاستفاده: /register <password> <confirm-password>");
                return true;
            }
            if(!$this->validPassword($args[0])){
                $sender->sendMessage("§cرمز باید بین ۸ تا ۷۲ بایت باشد.");
                return true;
            }
            if(!hash_equals($args[0], $args[1])){
                $sender->sendMessage("§cرمز و تکرار آن یکسان نیستند.");
                return true;
            }
            $this->users->set($key, $this->passwordHash($args[0]));
            $this->users->save();
            $this->authenticated[$key] = true;
            $this->attempts[$key] = 0;
            $sender->sendMessage("§aثبت‌نام با موفقیت انجام شد. خوش آمدید!");
            return true;
        }

        if($commandName === "login"){
            if(!$this->users->exists($key)){
                $sender->sendMessage("§cابتدا با /register ثبت‌نام کنید.");
                return true;
            }
            if(!isset($args[0]) || count($args) !== 1){
                $sender->sendMessage("§cاستفاده: /login <password>");
                return true;
            }
            $now = time();
            if(($this->lockedUntil[$key] ?? 0) > $now){
                $sender->sendMessage("§cبه دلیل تلاش ناموفق زیاد، " . ($this->lockedUntil[$key] - $now) . " ثانیه صبر کنید.");
                return true;
            }

            $hash = $this->users->get($key);
            if(!is_string($hash) || !password_verify($args[0], $hash)){
                $this->attempts[$key] = ($this->attempts[$key] ?? 0) + 1;
                if($this->attempts[$key] >= $this->maxAttempts){
                    $this->lockedUntil[$key] = $now + $this->lockSeconds;
                    $this->attempts[$key] = 0;
                    $sender->sendMessage("§cتعداد تلاش‌ها بیش از حد مجاز است. ورود برای {$this->lockSeconds} ثانیه قفل شد.");
                }else{
                    $remaining = $this->maxAttempts - $this->attempts[$key];
                    $sender->sendMessage("§cرمز اشتباه است. تعداد تلاش باقی‌مانده: {$remaining}");
                }
                return true;
            }

            if(password_needs_rehash($hash, defined("PASSWORD_ARGON2ID") ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT)){
                $this->users->set($key, $this->passwordHash($args[0]));
                $this->users->save();
            }
            $this->authenticated[$key] = true;
            unset($this->attempts[$key], $this->lockedUntil[$key]);
            $sender->sendMessage("§aبا موفقیت وارد شدید. خوش آمدید!");
            return true;
        }

        if($commandName === "changepassword"){
            if(!$this->isAuthenticated($sender)){
                $sender->sendMessage("§cابتدا وارد شوید.");
                return true;
            }
            if(count($args) !== 2 || !$this->validPassword($args[1])){
                $sender->sendMessage("§cاستفاده: /changepassword <old-password> <new-password> (رمز جدید ۸ تا ۷۲ بایت)");
                return true;
            }
            $oldHash = $this->users->get($key);
            if(!is_string($oldHash) || !password_verify($args[0], $oldHash)){
                $sender->sendMessage("§cرمز فعلی اشتباه است.");
                return true;
            }
            $this->users->set($key, $this->passwordHash($args[1]));
            $this->users->save();
            $sender->sendMessage("§aرمز عبور با موفقیت تغییر کرد.");
            return true;
        }

        if($commandName === "logout"){
            if(!$this->isAuthenticated($sender)){
                $sender->sendMessage("§cشما وارد حساب نشده‌اید.");
                return true;
            }
            unset($this->authenticated[$key]);
            $this->joinedAt[$key] = time();
            $sender->sendMessage("§eاز حساب خارج شدید. برای ادامه /login را وارد کنید.");
            return true;
        }

        return false;
    }

    public function onCommandPreprocess(PlayerCommandPreprocessEvent $event) : void{
        $player = $event->getPlayer();
        if($this->isAuthenticated($player)){
            return;
        }
        $message = strtolower(trim($event->getMessage()));
        if(preg_match('~^/(login|l|register|reg)(?:\\s|$)~', $message) !== 1){
            $event->cancel();
            $player->sendMessage("§cابتدا باید وارد شوید یا ثبت‌نام کنید.");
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
        if($entity instanceof Player && !$this->isAuthenticated($entity)) $event->cancel();
    }
}
