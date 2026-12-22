<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$manifestPath = $root . "/plugin.yml";
$sourcePath = $root . "/src";
$resourcesPath = $root . "/resources";
$licensePath = $root . "/LICENSE";
$output = $root . "/build/RealErfanLogin.phar";

function failBuild(string $message) : never{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

if(!is_file($manifestPath) || !is_dir($sourcePath) || !is_dir($resourcesPath)){
    failBuild("Missing plugin.yml, src, or resources directory.");
}
if(!is_file($licensePath)){
    failBuild("Missing LICENSE file.");
}
if(!extension_loaded("phar")){
    failBuild("PHP Phar extension is required.");
}

$manifest = file_get_contents($manifestPath);
if(!is_string($manifest)){
    failBuild("Unable to read plugin.yml.");
}
if(preg_match('/^commands\\s*:/m', $manifest) === 1){
    failBuild("The form-only plugin must not declare commands.");
}
if(!preg_match('/^version:\\s*([0-9]+\\.[0-9]+\\.[0-9]+)\\s*$/m', $manifest, $versionMatch)){
    failBuild("plugin.yml must contain a semantic version.");
}
$version = $versionMatch[1];

if(!is_dir(dirname($output)) && !mkdir(dirname($output), 0770, true) && !is_dir(dirname($output))){
    failBuild("Unable to create build directory.");
}
if(file_exists($output) && !unlink($output)){
    failBuild("Unable to replace existing PHAR.");
}

$phar = new Phar($output);
$phar->startBuffering();
$phar->setStub("<?php __HALT_COMPILER();");
$phar->addFile($manifestPath, "plugin.yml");
$phar->addFile($licensePath, "LICENSE");

foreach(["src" => $sourcePath, "resources" => $resourcesPath] as $archiveDirectory => $filesystemDirectory){
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($filesystemDirectory, FilesystemIterator::SKIP_DOTS)
    );
    foreach($iterator as $file){
        if(!$file->isFile()) continue;
        $relative = $archiveDirectory . "/" . substr($file->getPathname(), strlen($filesystemDirectory) + 1);
        $phar->addFile($file->getPathname(), $relative);
    }
}

$phar->setMetadata([
    "name" => "RealErfanLogin",
    "version" => $version,
    "api" => "5.0.0",
    "author" => "RealErfanPM"
]);
$phar->stopBuffering();

echo "Built RealErfanLogin " . $version . ": " . $output . PHP_EOL;
