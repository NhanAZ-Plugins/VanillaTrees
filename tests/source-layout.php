<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';

use VanillaTrees\ClassLoader;

$base = realpath(__DIR__ . '/../src/VanillaTrees');
$files = ClassLoader::files();
$mapped = [];
foreach($files as $name => $relative){
    $path = ClassLoader::file($name);
    if(!is_file($path) || basename($path) !== $name . '.php' || isset($mapped[$relative])){
        throw new RuntimeException("Invalid class mapping: $name");
    }
    $source = file_get_contents($path);
    if(!preg_match('/\bnamespace\s+VanillaTrees\s*;/', $source) ||
        !preg_match('/\b(?:class|interface|trait|enum)\s+' . preg_quote($name, '/') . '\b/', $source)){
        throw new RuntimeException("Missing declaration: $name");
    }
    $mapped[$relative] = true;
}
foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS)) as $file){
    if(!$file->isFile() || $file->getExtension() !== 'php'){ continue; }
    $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($base) + 1));
    if($relative !== 'ClassLoader.php' && !isset($mapped[$relative])){
        throw new RuntimeException("Unmapped source: $relative");
    }
}
ClassLoader::register();
ClassLoader::register();
if(!class_exists(\VanillaTrees\FeatureRandom::class)){
    throw new RuntimeException('Autoload failed');
}
echo 'Source layout checks passed for ' . count($files) . " classes\n";
