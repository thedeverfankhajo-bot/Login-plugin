<?php
declare(strict_types=1);

namespace RealErfanPM\Login;

use pocketmine\scheduler\AsyncTask;
use Throwable;

final class PasswordTask extends AsyncTask{
    public function __construct(
        Main $plugin,
        private string $playerRawUuid,
        private string $token,
        private string $operation,
        private string $password,
        private string $storedHash = "",
        private string $newPassword = ""
    ){
        $this->storeLocal("plugin", $plugin);
    }

    public function onRun() : void{
        try{
            $algorithm = defined("PASSWORD_ARGON2ID") ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
            if($this->operation === "register"){
                $hash = password_hash($this->password, $algorithm);
                $this->setResult(is_string($hash) ? ["hash" => $hash] : ["error" => true]);
                return;
            }
            $verified = password_verify($this->password, $this->storedHash);
            if($this->operation === "change-password" && $verified){
                $hash = password_hash($this->newPassword, $algorithm);
                $this->setResult(is_string($hash) ? ["verified" => true, "hash" => $hash] : ["error" => true]);
                return;
            }
            if($this->operation === "login" && $verified && password_needs_rehash($this->storedHash, $algorithm)){
                $hash = password_hash($this->password, $algorithm);
                $this->setResult(is_string($hash) ? ["verified" => true, "hash" => $hash] : ["error" => true]);
                return;
            }
            $this->setResult(["verified" => $verified]);
        }catch(Throwable){
            $this->setResult(["error" => true]);
        }
    }

    public function onCompletion() : void{
        /** @var Main $plugin */
        $plugin = $this->fetchLocal("plugin");
        $plugin->handlePasswordTaskCompletion($this->playerRawUuid, $this->token, $this->operation, $this->getResult());
    }
}
