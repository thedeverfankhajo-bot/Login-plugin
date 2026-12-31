<?php
declare(strict_types=1);

/*
 * PSR-0 loader for the bundled libasynql library.
 * Upstream: https://github.com/poggit/libasynql
 * License: Apache-2.0; see vendor/libasynql/LICENSE.
 */
spl_autoload_register(static function(string $class) : void{
    $prefix = "poggit\\libasynql\\";
    if(strncmp($class, $prefix, strlen($prefix)) !== 0){
        return;
    }
    $relative = substr($class, strlen($prefix));
    $file = __DIR__ . "/libasynql/poggit/libasynql/" . str_replace("\\", "/", $relative) . ".php";
    if(is_file($file)){
        require_once $file;
    }
});
