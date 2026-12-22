<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$pluginYml = $root . "/plugin.yml";
$source = $root . "/src";
$output = $root . "/build/RealErfanLogin.phar";

if(!is_file($pluginYml) || !is_dir($source)){
    fwrite(STDERR, "Missing plugin.yml or src directory.\n");
    exit(1);
}
if(!extension_loaded("phar")){
    fwrite(STDERR, "PHP Phar extension is required.\n");
    exit(1);
}
$manifest = file_get_contents($pluginYml);
if(!is_string($manifest) || preg_match('/^commands:/m', $manifest) === 1){
    fwrite(STDERR, "The form-only plugin must not declare commands.\n");
    exit(1);
}
@mkdir(dirname($output), 0777, true);
if(file_exists($output)) unlink($output);
$phar = new Phar($output);
$phar->startBuffering();
$phar->setStub(<<<'STUB'
<?php
__HALT_COMPILER();
STUB);
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
);
foreach($iterator as $file){
    if(!$file->isFile()) continue;
    $path = $file->getPathname();
    $relative = substr($path, strlen($root) + 1);
    if(str_starts_with($relative, ".git/") || str_starts_with($relative, ".github/") || str_starts_with($relative, "build/") || str_starts_with($relative, "tools/") || str_starts_with($relative, "bin/") || str_starts_with($relative, "smoke/") || str_starts_with($relative, "tests/")) continue;
    if(in_array($relative, ["composer.json", "composer.lock", ".gitignore"], true)) continue;
    $phar->addFile($path, $relative);
}
$phar->setMetadata(["name" => "RealErfanLogin", "version" => "4.1.0", "api" => "5.0.0"]);
$phar->stopBuffering();
echo "Built " . $output . PHP_EOL;
