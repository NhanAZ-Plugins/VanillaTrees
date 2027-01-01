<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


foreach(['CoherentShapeGenerator', 'TreeShapeGenerator', 'FeatureShapeGenerator', 'FeatureRandom', 'CherryFeatureGenerator', 'SaplingFeatureSelector', 'NativeTreeGenerator'] as $class){
    require_once \VanillaTrees\ClassLoader::file($class);
}

use Random\Engine\Mt19937;
use Random\Randomizer;
use VanillaTrees\FeatureShapeGenerator;
use VanillaTrees\NativeTreeGenerator;
use VanillaTrees\TreeShapeGenerator;

$root = dirname(__DIR__);
$trees = new TreeShapeGenerator(file_get_contents("$root/resources/models/native-tree-model.json.gz"),
    file_get_contents("$root/resources/models/native-coherent-model.json.gz"));
$features = new FeatureShapeGenerator(file_get_contents("$root/resources/models/native-feature-model.json.gz"),
    file_get_contents("$root/resources/models/native-world-feature-model.json.gz"));
$generator = new NativeTreeGenerator($trees, $features, static function(string $message) : void{});
$species = $argv[1] ?? throw new InvalidArgumentException('Species required');
$width = (int) ($argv[2] ?? 1);
$count = (int) ($argv[3] ?? 2048);
if($count < 1){ throw new InvalidArgumentException('Count must be positive'); }
// Optional absolute planting height, following the seed selection argument.
$baseY = (int) ($argv[5] ?? 0);
$random = new Randomizer(new Mt19937(314159));
for($i = 0; $i < $count; ++$i){
    $seed = ($argv[4] ?? '') === '--sequential' ? $i : $random->getInt(0, 0xffffffff);
    echo json_encode(['seed'=>$seed, 'shape'=>$generator->generateShape($species, $width, $seed, $baseY)], JSON_THROW_ON_ERROR), "\n";
}
