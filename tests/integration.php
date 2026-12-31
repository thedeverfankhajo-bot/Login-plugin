<?php
declare(strict_types=1);

/*
 * Deterministic integration tests for the plugin's player-facing auth flows.
 * PocketMine API classes are deliberately stubbed here; the separate CI
 * runtime smoke test still boots the real PocketMine-MP server and PHAR.
 */

namespace pocketmine\entity\projectile {
    class Projectile{
        public function __construct(private mixed $owner){}
        public function getOwningEntity() : mixed{ return $this->owner; }
    }
}

namespace pocketmine\player {
    final class TestUuid{
        public function __construct(private string $bytes){}
        public function getBytes() : string{ return $this->bytes; }
        public function toString() : string{ return bin2hex($this->bytes); }
    }

    class Player{
        public array $messages = [];
        public array $forms = [];
        public ?string $kickReason = null;
        private TestUuid $uuid;
        private object $networkSession;
        public function __construct(private string $name, string $identity){
            $this->uuid = new TestUuid(md5($identity, true));
            $this->networkSession = new class{
                public function getIp() : string{ return "192.0.2.10"; }
            };
        }
        public function getUniqueId() : TestUuid{ return $this->uuid; }
        public function getNetworkSession() : object{ return $this->networkSession; }
        public function getName() : string{ return $this->name; }
        public function sendMessage(string $message) : void{ $this->messages[] = $message; }
        public function sendForm(\pocketmine\form\Form $form) : void{ $this->forms[] = $form; }
        public function kick(string $reason) : void{ $this->kickReason = $reason; }
        public function latestForm() : \pocketmine\form\Form{
            if($this->forms === []) throw new \RuntimeException("Expected a form for " . $this->name);
            return $this->forms[array_key_last($this->forms)];
        }
    }
}

namespace pocketmine\form {
    interface Form extends \JsonSerializable{
        public function handleResponse(\pocketmine\player\Player $player, $data) : void;
    }
}

namespace pocketmine\utils {
    class Config{
        public const YAML = 2;
        private array $data;
        public function __construct(string $file = "", int $type = 0, array $default = []){ $this->data = $default; }
        public function get(string $key, mixed $default = null) : mixed{ return $this->data[$key] ?? $default; }
        public function remove(string $key) : void{ unset($this->data[$key]); }
        public function save() : void{}
    }
}

namespace pocketmine\plugin {
    class PluginBase{
        private mixed $server;
        private mixed $logger;
        public function setTestServer(mixed $server) : void{ $this->server = $server; }
        public function getServer() : mixed{ return $this->server; }
        public function getLogger() : mixed{ return $this->logger ??= new class{
            public array $errors = [];
            public function error(string $message) : void{ $this->errors[] = $message; }
        }; }
    }
}

namespace pocketmine\scheduler {
    class AsyncTask{
        private array $local = [];
        private mixed $result = null;
        protected function storeLocal(string $key, mixed $value) : void{ $this->local[$key] = $value; }
        protected function fetchLocal(string $key) : mixed{ return $this->local[$key] ?? null; }
        protected function setResult(mixed $result) : void{ $this->result = $result; }
        protected function getResult() : mixed{ return $this->result; }
        public function onRun() : void{}
        public function onCompletion() : void{}
    }
    class ClosureTask{}
}

namespace pocketmine\event {
    interface Listener{}
}

namespace pocketmine\event\block {
    class BlockBreakEvent{
        private bool $cancelled = false;
        public function __construct(private \pocketmine\player\Player $player){}
        public function getPlayer() : \pocketmine\player\Player{ return $this->player; }
        public function cancel() : void{ $this->cancelled = true; }
        public function isCancelled() : bool{ return $this->cancelled; }
    }
    class BlockPlaceEvent extends BlockBreakEvent{}
}

namespace pocketmine\event\entity {
    class EntityDamageEvent{
        private bool $cancelled = false;
        public function __construct(private mixed $entity){}
        public function getEntity() : mixed{ return $this->entity; }
        public function cancel() : void{ $this->cancelled = true; }
        public function isCancelled() : bool{ return $this->cancelled; }
    }
}

namespace pocketmine\event\entity {
    class EntityDamageByEntityEvent extends EntityDamageEvent{
        public function __construct(private mixed $damager, mixed $entity){ parent::__construct($entity); }
        public function getDamager() : mixed{ return $this->damager; }
    }
    class EntityItemPickupEvent extends EntityDamageEvent{}
    class ProjectileLaunchEvent{
        private bool $cancelled = false;
        public function __construct(private \pocketmine\entity\projectile\Projectile $entity){}
        public function getEntity() : \pocketmine\entity\projectile\Projectile{ return $this->entity; }
        public function cancel() : void{ $this->cancelled = true; }
        public function isCancelled() : bool{ return $this->cancelled; }
    }
}

namespace pocketmine\event\inventory {
    class InventoryTransactionEvent{
        private bool $cancelled = false;
        public function __construct(private mixed $transaction){}
        public function getTransaction() : mixed{ return $this->transaction; }
        public function cancel() : void{ $this->cancelled = true; }
        public function isCancelled() : bool{ return $this->cancelled; }
    }
}

namespace pocketmine\event\player {
    class PlayerChatEvent{
        private bool $cancelled = false;
        public function __construct(private \pocketmine\player\Player $player){}
        public function getPlayer() : \pocketmine\player\Player{ return $this->player; }
        public function cancel() : void{ $this->cancelled = true; }
        public function isCancelled() : bool{ return $this->cancelled; }
    }
    class PlayerDropItemEvent extends PlayerChatEvent{}
    class PlayerItemUseEvent extends PlayerChatEvent{}
    class PlayerBucketEvent extends PlayerChatEvent{}
    class PlayerEntityInteractEvent extends PlayerChatEvent{}
    class PlayerBlockPickEvent extends PlayerChatEvent{}
    class PlayerToggleFlightEvent extends PlayerChatEvent{}
    class PlayerInteractEvent extends PlayerChatEvent{}
    class PlayerItemConsumeEvent extends PlayerChatEvent{}
    class PlayerJoinEvent{
        public function __construct(private \pocketmine\player\Player $player){}
        public function getPlayer() : \pocketmine\player\Player{ return $this->player; }
    }
    class PlayerQuitEvent{
        public function __construct(private \pocketmine\player\Player $player){}
        public function getPlayer() : \pocketmine\player\Player{ return $this->player; }
    }
    class TestPosition{
        public function __construct(private float $x, private float $y, private float $z){}
        public function getX() : float{ return $this->x; }
        public function getY() : float{ return $this->y; }
        public function getZ() : float{ return $this->z; }
        public function getFloorX() : int{ return (int) floor($this->x); }
        public function getFloorY() : int{ return (int) floor($this->y); }
        public function getFloorZ() : int{ return (int) floor($this->z); }
    }
    class PlayerMoveEvent{
        private bool $cancelled = false;
        public function __construct(private \pocketmine\player\Player $player, private TestPosition $from, private TestPosition $to){}
        public function getPlayer() : \pocketmine\player\Player{ return $this->player; }
        public function getFrom() : TestPosition{ return $this->from; }
        public function getTo() : TestPosition{ return $this->to; }
        public function cancel() : void{ $this->cancelled = true; }
        public function isCancelled() : bool{ return $this->cancelled; }
    }
}

namespace pocketmine\event\server {
    class CommandEvent{
        private bool $cancelled = false;
        public function __construct(private mixed $sender){}
        public function getSender() : mixed{ return $this->sender; }
        public function cancel() : void{ $this->cancelled = true; }
        public function isCancelled() : bool{ return $this->cancelled; }
    }
}

namespace {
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
    use pocketmine\event\player\PlayerDropItemEvent;
    use pocketmine\event\player\PlayerInteractEvent;
    use pocketmine\event\player\PlayerItemConsumeEvent;
    use pocketmine\event\player\PlayerJoinEvent;
    use pocketmine\event\player\PlayerMoveEvent;
    use pocketmine\event\player\PlayerQuitEvent;
    use pocketmine\event\player\TestPosition;
    use pocketmine\event\server\CommandEvent;
    use pocketmine\player\Player;
    use pocketmine\plugin\PluginBase;
    use pocketmine\utils\Config;
    use RealErfanPM\Login\Main;

    require_once __DIR__ . "/../src/RealErfanPM/Login/Main.php";

    function check(bool $condition, string $message) : void{
        if(!$condition) throw new RuntimeException("FAIL: " . $message);
        echo "PASS: " . $message . PHP_EOL;
    }

    function callPrivate(object $object, string $method, array $args = []) : mixed{
        $reflection = new ReflectionMethod($object, $method);
        $reflection->setAccessible(true);
        return $reflection->invokeArgs($object, $args);
    }

    function setPrivate(object $object, string $property, mixed $value) : void{
        $reflection = new ReflectionProperty($object, $property);
        $reflection->setAccessible(true);
        $reflection->setValue($object, $value);
    }

    function getPrivate(object $object, string $property) : mixed{
        $reflection = new ReflectionProperty($object, $property);
        $reflection->setAccessible(true);
        return $reflection->getValue($object);
    }

    final class TestAsyncPool{
        /** @var list<object> */
        public array $tasks = [];
        public function submitTask(object $task) : void{ $this->tasks[] = $task; }
        public function runAll() : void{
            while(($task = array_shift($this->tasks)) !== null){
                $task->onRun();
                $task->onCompletion();
            }
        }
    }

    final class TestServer{
        public TestAsyncPool $pool;
        /** @var array<string, Player> */
        private array $players = [];
        public function __construct(){ $this->pool = new TestAsyncPool(); }
        public function add(Player $player) : void{ $this->players[$player->getUniqueId()->getBytes()] = $player; }
        public function remove(Player $player) : void{ unset($this->players[$player->getUniqueId()->getBytes()]); }
        public function getPlayerByRawUUID(string $uuid) : ?Player{ return $this->players[$uuid] ?? null; }
        public function getAsyncPool() : TestAsyncPool{ return $this->pool; }
    }

    final class TestInventory{
        public function __construct(private array $viewers){}
        public function getViewers() : array{ return $this->viewers; }
    }
    final class TestTransaction{
        public function __construct(private array $inventories){}
        public function getInventories() : array{ return $this->inventories; }
    }

    function accountRow(SQLite3 $db, Player $player) : array{
        $stmt = $db->prepare("SELECT * FROM accounts WHERE uuid = :uuid");
        $stmt->bindValue(":uuid", $player->getUniqueId()->toString(), SQLITE3_TEXT);
        $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
        if(!is_array($row)) throw new RuntimeException("Missing account row for " . $player->getName());
        return $row;
    }

    $reflection = new ReflectionClass(Main::class);
    /** @var Main $plugin */
    $plugin = $reflection->newInstanceWithoutConstructor();
    $db = new SQLite3(":memory:");
    $db->exec("CREATE TABLE accounts (uuid TEXT PRIMARY KEY NOT NULL, last_name TEXT NOT NULL, password_hash TEXT NOT NULL, failed_attempts INTEGER NOT NULL DEFAULT 0, locked_until INTEGER NOT NULL DEFAULT 0, created_at INTEGER NOT NULL, updated_at INTEGER NOT NULL, language TEXT NOT NULL DEFAULT 'english')");
    setPrivate($plugin, "db", $db);
    $securityKeyPath = sys_get_temp_dir() . "/realerfan-security-" . bin2hex(random_bytes(8)) . ".key";
    setPrivate($plugin, "security", new \RealErfanPM\Login\SecurityStore($db, $securityKeyPath, 12, 900, 600));
    register_shutdown_function(static function() use ($securityKeyPath) : void{
        if(is_file($securityKeyPath)) @unlink($securityKeyPath);
    });
    setPrivate($plugin, "legacyUsers", new Config("", Config::YAML, []));
    setPrivate($plugin, "defaultLanguage", "english");
    setPrivate($plugin, "maxAttempts", 3);
    setPrivate($plugin, "lockSeconds", 30);
    setPrivate($plugin, "authTimeout", 120);

    $server = new TestServer();
    $plugin->setTestServer($server);

    $alice = new Player("Alice", "alice-uuid");
    $bob = new Player("Bob", "bob-uuid");
    $server->add($alice);
    $server->add($bob);

    // Independent registrations and async hash completion.
    $plugin->onJoin(new PlayerJoinEvent($alice));
    check($alice->latestForm()->jsonSerialize()["type"] === "custom_form", "new player receives registration form");
    $alice->latestForm()->handleResponse($alice, null);
    check(callPrivate($plugin, "isAuthenticated", [$alice]) === false && count($server->pool->tasks) === 0, "closing registration form does not authenticate the player");
    $alice->latestForm()->handleResponse($alice, [null, "short", "short"]);
    check(count($server->pool->tasks) === 0, "weak registration password is rejected before hashing");
    $alice->latestForm()->handleResponse($alice, [null, "Alice-Strong-Password-1", "Different-Strong-Password-1"]);
    check(count($server->pool->tasks) === 0, "mismatched registration confirmation is rejected");
    $alice->latestForm()->handleResponse($alice, [null, "Alice-Strong-Password-1", "Alice-Strong-Password-1"]);
    check(count($server->pool->tasks) === 1, "registration is submitted to async worker");
    $server->pool->runAll();
    check(callPrivate($plugin, "isAuthenticated", [$alice]) === true, "Alice is authenticated after async registration");
    check(password_verify("Alice-Strong-Password-1", accountRow($db, $alice)["password_hash"]), "Alice password is stored as a verifiable hash");

    // Oversized and empty login submissions must be rejected before password workers run.
    callPrivate($plugin, "authenticate", [$alice, str_repeat("X", 4096)]);
    check(count($server->pool->tasks) === 0, "oversized login input is rejected before async password verification");
    callPrivate($plugin, "authenticate", [$alice, ""]);
    check(count($server->pool->tasks) === 0, "empty login input is rejected before async password verification");

    $plugin->onJoin(new PlayerJoinEvent($bob));
    $bob->latestForm()->handleResponse($bob, [null, "Bob-Strong-Password-2", "Bob-Strong-Password-2"]);
    $server->pool->runAll();
    check(callPrivate($plugin, "isAuthenticated", [$bob]) === true, "Bob can register independently");

    // Language setting persists per UUID and does not leak to another player.
    callPrivate($plugin, "showMenu", [$alice]);
    $alice->latestForm()->handleResponse($alice, 2);
    $alice->latestForm()->handleResponse($alice, 1);
    check(accountRow($db, $alice)["language"] === "finglish", "Alice language preference is persisted");
    check(accountRow($db, $bob)["language"] === "english", "Bob keeps an independent English preference");
    check(getPrivate($plugin, "playerLanguages")[$alice->getUniqueId()->toString()] === "finglish", "language cache is isolated by player UUID");


    // Three incorrect passwords lock the account and persist lockout state.
    callPrivate($plugin, "showMenu", [$alice]);
    $alice->latestForm()->handleResponse($alice, 1);
    check(callPrivate($plugin, "isAuthenticated", [$alice]) === false, "logout immediately revokes authentication");
    $plugin->onJoin(new PlayerJoinEvent($alice));
    for($attempt = 1; $attempt <= 3; ++$attempt){
        $alice->latestForm()->handleResponse($alice, [null, "Wrong-Password-" . $attempt]);
        $server->pool->runAll();
    }
    $locked = accountRow($db, $alice);
    check((int) $locked["locked_until"] > time(), "failed login threshold activates persistent lockout");
    $alice->latestForm()->handleResponse($alice, [null, "Alice-Strong-Password-1"]);
    check(count($server->pool->tasks) === 0, "locked account cannot submit password verification task");

    // Unlock the test account and verify the stored Finglish preference is restored at login.
    $db->exec("UPDATE accounts SET locked_until = 0, failed_attempts = 0 WHERE uuid = '" . $alice->getUniqueId()->toString() . "'");
    $alice->latestForm()->handleResponse($alice, [null, "Alice-Strong-Password-1"]);
    $server->pool->runAll();
    check(callPrivate($plugin, "isAuthenticated", [$alice]) === true, "correct password authenticates after lock expires");
    check(getPrivate($plugin, "playerLanguages")[$alice->getUniqueId()->toString()] === "finglish", "saved Finglish preference is restored after login");
    $ipFailuresAfterSuccess = (int) $db->querySingle("SELECT attempts FROM ip_login_limits LIMIT 1");
    check($ipFailuresAfterSuccess === 3, "successful login does not clear shared-IP failure counters");

    // Password changes verify the old password asynchronously and store only the new hash.
    $oldBobHash = (string) accountRow($db, $bob)["password_hash"];
    callPrivate($plugin, "showMenu", [$bob]);
    $bob->latestForm()->handleResponse($bob, 0);
    $bob->latestForm()->handleResponse($bob, [null, "Wrong-Current-Password", "Bob-New-Strong-Password-3"]);
    $server->pool->runAll();
    check(hash_equals($oldBobHash, (string) accountRow($db, $bob)["password_hash"]), "incorrect current password cannot change the account password");
    $bob->latestForm()->handleResponse($bob, [null, "Bob-Strong-Password-2", "Bob-New-Strong-Password-3"]);
    check(count($server->pool->tasks) === 1, "password change is queued for async verification and hashing");
    $server->pool->runAll();
    $bobHash = (string) accountRow($db, $bob)["password_hash"];
    check(password_verify("Bob-New-Strong-Password-3", $bobHash), "password change stores the new password hash");
    check(!password_verify("Bob-Strong-Password-2", $bobHash), "password change invalidates the previous password");
    callPrivate($plugin, "showMenu", [$bob]);
    $bob->latestForm()->handleResponse($bob, 1);
    $plugin->onJoin(new PlayerJoinEvent($bob));
    $bob->latestForm()->handleResponse($bob, [null, "Bob-Strong-Password-2"]);
    $server->pool->runAll();
    check(callPrivate($plugin, "isAuthenticated", [$bob]) === false, "old password is rejected after password change");
    $bob->latestForm()->handleResponse($bob, [null, "Bob-New-Strong-Password-3"]);
    $server->pool->runAll();
    check(callPrivate($plugin, "isAuthenticated", [$bob]) === true, "new password logs the player in after reconnect");

    // Independent players remain isolated: Alice's preference and account state do not affect Bob.
    check(accountRow($db, $alice)["language"] === "finglish", "Alice's Finglish setting remains unchanged by Bob");
    check(accountRow($db, $bob)["language"] === "english", "Bob's language remains English");
    check(callPrivate($plugin, "isAuthenticated", [$alice]) === true && callPrivate($plugin, "isAuthenticated", [$bob]) === true, "two distinct players can hold independent authenticated sessions");

    // Every tested gameplay surface is denied to an unauthenticated player.
    $charlie = new Player("Charlie", "charlie-uuid");
    $server->add($charlie);
    $plugin->onJoin(new PlayerJoinEvent($charlie));
    callPrivate($plugin, "showLanguageForm", [$charlie]);
    $charlie->latestForm()->handleResponse($charlie, 1);
    $charlieLanguage = getPrivate($plugin, "playerLanguages")[$charlie->getUniqueId()->toString()] ?? null;
    $charlieAccountCount = (int) $db->querySingle("SELECT COUNT(*) FROM accounts WHERE uuid = '" . $charlie->getUniqueId()->toString() . "'");
    check($charlieLanguage === "english" && $charlieAccountCount === 0, "unauthenticated player cannot alter language preference or account data");
    $command = new CommandEvent($charlie);
    $plugin->onCommandEvent($command);
    check($command->isCancelled(), "unauthenticated player commands are cancelled");

    $chat = new PlayerChatEvent($charlie);
    $plugin->onChat($chat);
    check($chat->isCancelled(), "unauthenticated chat is cancelled");

    $inventory = new InventoryTransactionEvent(new TestTransaction([new TestInventory([$bob]), new TestInventory([$charlie])]));
    $plugin->onInventoryTransaction($inventory);
    check($inventory->isCancelled(), "inventory transactions are cancelled for unauthenticated viewers");

    $interaction = new PlayerInteractEvent($charlie);
    $plugin->onInteract($interaction);
    check($interaction->isCancelled(), "world interactions are cancelled");

    $break = new BlockBreakEvent($charlie);
    $plugin->onBreak($break);
    check($break->isCancelled(), "block breaking is cancelled");

    $place = new BlockPlaceEvent($charlie);
    $plugin->onPlace($place);
    check($place->isCancelled(), "block placement is cancelled");

    $drop = new PlayerDropItemEvent($charlie);
    $plugin->onDrop($drop);
    check($drop->isCancelled(), "item dropping is cancelled");

    $consume = new PlayerItemConsumeEvent($charlie);
    $plugin->onConsume($consume);
    check($consume->isCancelled(), "item consumption is cancelled");

    $itemUse = new PlayerItemUseEvent($charlie);
    $plugin->onItemUse($itemUse);
    check($itemUse->isCancelled(), "held-item use is cancelled");

    $bucket = new PlayerBucketEvent($charlie);
    $plugin->onBucket($bucket);
    check($bucket->isCancelled(), "bucket filling and emptying are cancelled");

    $entityInteract = new PlayerEntityInteractEvent($charlie);
    $plugin->onEntityInteract($entityInteract);
    check($entityInteract->isCancelled(), "entity interactions are cancelled");

    $blockPick = new PlayerBlockPickEvent($charlie);
    $plugin->onBlockPick($blockPick);
    check($blockPick->isCancelled(), "creative block-picking is cancelled");

    $flight = new PlayerToggleFlightEvent($charlie);
    $plugin->onToggleFlight($flight);
    check($flight->isCancelled(), "flight toggling is cancelled");

    $pickup = new EntityItemPickupEvent($charlie);
    $plugin->onItemPickup($pickup);
    check($pickup->isCancelled(), "item pickup is cancelled");

    $melee = new EntityDamageByEntityEvent($charlie, $bob);
    $plugin->onDamageByEntity($melee);
    check($melee->isCancelled(), "unauthenticated players cannot damage other entities");

    $projectile = new Projectile($charlie);
    $launch = new ProjectileLaunchEvent($projectile);
    $plugin->onProjectileLaunch($launch);
    check($launch->isCancelled(), "unauthenticated players cannot launch projectiles");

    $projectileDamage = new EntityDamageByEntityEvent($projectile, $bob);
    $plugin->onDamageByEntity($projectileDamage);
    check($projectileDamage->isCancelled(), "projectiles owned by unauthenticated players cannot deal damage");

    $damage = new EntityDamageEvent($charlie);
    $plugin->onDamage($damage);
    check($damage->isCancelled(), "unauthenticated players cannot take damage");

    $move = new PlayerMoveEvent($charlie, new TestPosition(0, 64, 0), new TestPosition(1, 64, 0));
    $plugin->onMove($move);
    check($move->isCancelled(), "unauthenticated players cannot move between blocks");

    $sameBlockMove = new PlayerMoveEvent($charlie, new TestPosition(0.10, 64.10, 0.10), new TestPosition(0.70, 64.10, 0.10));
    $plugin->onMove($sameBlockMove);
    check($sameBlockMove->isCancelled(), "unauthenticated players cannot move within the same block");

    $allowedInventory = new InventoryTransactionEvent(new TestTransaction([new TestInventory([$bob])]));
    $plugin->onInventoryTransaction($allowedInventory);
    check(!$allowedInventory->isCancelled(), "authenticated player inventory transactions remain available");

    $allowedChat = new PlayerChatEvent($bob);
    $plugin->onChat($allowedChat);
    check(!$allowedChat->isCancelled(), "authenticated player chat remains available");

    // A worker finishing after quit must not authenticate or recreate state for a departed player.
    $plugin->onQuit(new PlayerQuitEvent($charlie));
    $server->remove($charlie);
    check(!isset(getPrivate($plugin, "pendingTasks")[$charlie->getUniqueId()->toString()]), "quit clears pending authentication state");
    check(!isset(getPrivate($plugin, "playerLanguages")[$charlie->getUniqueId()->toString()]), "quit clears per-player language cache");

    $db->close();
    echo "All RealErfanLogin integration tests passed." . PHP_EOL;
}
