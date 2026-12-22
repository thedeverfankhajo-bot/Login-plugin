<?php

declare(strict_types=1);

namespace RealErfanPM\\Login;

use pocketmine\\event\\Listener;
use pocketmine\\event\\player\\PlayerJoinEvent;
use pocketmine\\event\\player\\PlayerQuitEvent;
use pocketmine\\event\\player\\PlayerMoveEvent;
use pocketmine\\event\\player\\PlayerChatEvent;
use pocketmine\\event\\player\\PlayerCommandPreprocessEvent;
use pocketmine\\event\\player\\PlayerInteractEvent;
use pocketmine\\event\\block\\BlockBreakEvent;
use pocketmine\\event\\block\\BlockPlaceEvent;
use pocketmine\\event\\entity\\EntityDamageEvent;
use pocketmine\\player\\Player;
use pocketmine\\command\\Command;
use pocketmine\\command\\CommandSender;
use pocketmine\\plugin\\PluginBase;
use pocketmine\\utils\\Config;

final class Main extends PluginBase implements Listener{

    private Config $users;
    /** @var array<string, true> */
    private array $authenticated = [];

    protected function onEnable() : void{
        @mkdir($this->getDataFolder());
        $this->users = new Config($this->getDataFolder() . "users.yml", Config::YAML, []);
        $this->getServer()->getPluginManager()->registerEvents($this, $this);
        $this->getLogger()->info("RealErfanLogin enabled.");
    }

    protected function onDisable() : void{
        $this->users->save();
    }

    private function key(Player $player) : string{
        return strtolower($player->getName());
    }

    private function isAuthenticated(Player $player) : bool{
        return isset($this->authenticated[$this->key($player)]);
    }

    public function onJoin(PlayerJoinEvent $event) : void{
        $player = $event->getPlayer();
        unset($this->authenticated[$this->key($player)]);

        if($this->users->exists($this->key($player))){
            $player->sendMessage("§eبرای ورود، از دستور §a/login <password> §eاستفاده کنید.");
        }else{
            $player->sendMessage("§eبرای ساخت حساب، از دستور §a/register <password> <confirm-password> §eاستفاده کنید.");
        }
    }

    public function onQuit(PlayerQuitEvent $event) : void{
        unset($this->authenticated[$this->key($event->getPlayer())]);
    }

    public function onCommand(CommandSender $sender, Command $command, string $label, array $args) : bool{
        if(!$sender instanceof Player){
            $sender->sendMessage("This command can only be used in-game.");
            return true;
        }

        $name = $this->key($sender);
        $commandName = strtolower($command->getName());

        if($commandName === "register"){
            if($this->users->exists($name)){
                $sender->sendMessage("§cشما قبلاً ثبت‌نام کرده‌اید. با /login وارد شوید.");
                return true;
            }
            if(count($args) < 2){
                $sender->sendMessage("§cاستفاده: /register <password> <confirm-password>");
                return true;
            }
            if($args[0] !== $args[1]){
                $sender->sendMessage("§cرمز عبور و تکرار آن یکسان نیستند.");
                return true;
            }
            if(strlen($args[0]) < 6){
                $sender->sendMessage("§cرمز عبور باید حداقل ۶ کاراکتر باشد.");
                return true;
            }

            $this->users->set($name, password_hash($args[0], PASSWORD_DEFAULT));
            $this->users->save();
            $this->authenticated[$name] = true;
            $sender->sendMessage("§aثبت‌نام با موفقیت انجام شد. خوش آمدید!");
            return true;
        }

        if($commandName === "login"){
            if(!$this->users->exists($name)){
                $sender->sendMessage("§cابتدا با دستور /register ثبت‌نام کنید.");
                return true;
            }
            if(!isset($args[0])){
                $sender->sendMessage("§cاستفاده: /login <password>");
                return true;
            }

            $hash = $this->users->get($name);
            if(!is_string($hash) || !password_verify($args[0], $hash)){
                $sender->sendMessage("§cرمز عبور اشتباه است.");
                return true;
            }

            $this->authenticated[$name] = true;
            $sender->sendMessage("§aبا موفقیت وارد شدید. خوش آمدید!");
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
        if(preg_match('~^/(login|l|register|reg)(\\s|$)~', $message) !== 1){
            $event->cancel();
            $player->sendMessage("§cابتدا باید وارد شوید یا ثبت‌نام کنید.");
        }
    }

    public function onChat(PlayerChatEvent $event) : void{
        if(!$this->isAuthenticated($event->getPlayer())){
            $event->cancel();
            $event->getPlayer()->sendMessage("§cبرای چت کردن ابتدا وارد شوید.");
        }
    }

    public function onMove(PlayerMoveEvent $event) : void{
        if(!$this->isAuthenticated($event->getPlayer())){
            $from = $event->getFrom();
            $to = $event->getTo();
            if($from->getFloorX() !== $to->getFloorX() ||
               $from->getFloorY() !== $to->getFloorY() ||
               $from->getFloorZ() !== $to->getFloorZ()){
                $event->cancel();
            }
        }
    }

    public function onInteract(PlayerInteractEvent $event) : void{
        if(!$this->isAuthenticated($event->getPlayer())){
            $event->cancel();
        }
    }

    public function onBreak(BlockBreakEvent $event) : void{
        if(!$this->isAuthenticated($event->getPlayer())){
            $event->cancel();
        }
    }

    public function onPlace(BlockPlaceEvent $event) : void{
        if(!$this->isAuthenticated($event->getPlayer())){
            $event->cancel();
        }
    }

    public function onDamage(EntityDamageEvent $event) : void{
        $entity = $event->getEntity();
        if($entity instanceof Player && !$this->isAuthenticated($entity)){
            $event->cancel();
        }
    }
}
