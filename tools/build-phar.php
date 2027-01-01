<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$target = $argv[1] ?? "$root/build/VanillaTrees.phar";
if(ini_get('phar.readonly')){ throw new RuntimeException('Run with -d phar.readonly=0'); }
if(!is_dir(dirname($target))){ mkdir(dirname($target), 0755, true); }
$temp = dirname($target) . '/VanillaTrees-' . bin2hex(random_bytes(8)) . '.phar';
try{
    $phar = new Phar($temp);
    $phar->startBuffering();
    $phar->addFile("$root/plugin.yml", 'plugin.yml');
    require_once "$root/src/VanillaTrees/ClassLoader.php";
    $source = "$root/src/VanillaTrees";
    $paths = [];
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS)) as $file){
        if($file->isFile() && $file->getExtension() === 'php'){
            $paths[] = str_replace('\\', '/', substr($file->getPathname(), strlen($source) + 1));
        }
    }
    sort($paths, SORT_STRING);
    $expected = array_values(VanillaTrees\ClassLoader::files());
    $expected[] = 'ClassLoader.php';
    sort($expected, SORT_STRING);
    if($paths !== $expected){ throw new RuntimeException('Source files and class map differ'); }
    foreach($paths as $relative){
        $path = "src/VanillaTrees/$relative";
        $phar->addFile("$root/$path", $path);
    }
    $phar->addFile("$root/resources/helix-sine-table.bin", 'resources/helix-sine-table.bin');
    $phar->addFile("$root/resources/config.yml", 'resources/config.yml');
    $phar->addFile("$root/resources/native-tree-model.json.gz", 'resources/native-tree-model.json.gz');
    $phar->addFile("$root/resources/native-coherent-model.json.gz", 'resources/native-coherent-model.json.gz');
    $phar->addFile("$root/resources/native-feature-model.json.gz", 'resources/native-feature-model.json.gz');
    $phar->addFile("$root/resources/native-world-feature-model.json.gz", 'resources/native-world-feature-model.json.gz');
    $phar->addFile("$root/resources/native-fungal-model.json.gz", 'resources/native-fungal-model.json.gz');
    foreach(['LICENSE', 'ADDITIONAL-PERMISSIONS.md', 'NOTICE.md'] as $notice){
        $phar->addFile("$root/licenses/helix/$notice", "licenses/helix/$notice");
    }
    $phar->setStub('<?php __HALT_COMPILER();');
    $phar->stopBuffering();
    unset($phar);
    if(!copy($temp, $target)){ throw new RuntimeException("Cannot write $target"); }
}finally{
    if(is_file($temp)){ unlink($temp); }
}
echo "$target\n";
