<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\CoherentShapeGenerator;
use VanillaTrees\FeatureShapeGenerator;
use VanillaTrees\NativeTreeGenerator;
use VanillaTrees\TreeShapeGenerator;

foreach(['CoherentShapeGenerator', 'TreeShapeGenerator', 'FeatureShapeGenerator', 'FeatureRandom', 'CherryFeatureGenerator', 'SaplingFeatureSelector', 'NativeTreeGenerator'] as $class){
    require_once \VanillaTrees\ClassLoader::file($class);
}

$root = dirname(__DIR__);
$method = new ReflectionMethod(CoherentShapeGenerator::class, 'hasExtendedStraightOakCrown');
$wood = [[0, 0, 0, 'l', 'y'], [0, 1, 0, 'l', 'y'], [0, 2, 0, 'l', 'y']];
foreach([
    [array_merge($wood, [[1, 2, 0, 'f', '_']]), false],
    [array_merge($wood, [[2, 3, 0, 'f', '_']]), true],
    [array_merge($wood, [[0, 4, 0, 'f', '_']]), true],
    [array_merge($wood, [[1, 2, 0, 'l', 'y'], [3, 3, 0, 'f', '_']]), false],
    [[[0, 0, 0, 'l', 'y'], [0, 2, 0, 'l', 'y'], [3, 3, 0, 'f', '_']], false]
] as [$cells, $expected]){
    if($method->invoke(null, $cells) !== $expected){ throw new RuntimeException('Oak crown classification failed'); }
}

$trees = new TreeShapeGenerator(file_get_contents("$root/resources/models/native-tree-model.json.gz"),
    file_get_contents("$root/resources/models/native-coherent-model.json.gz"));
$features = new FeatureShapeGenerator(file_get_contents("$root/resources/models/native-feature-model.json.gz"),
    file_get_contents("$root/resources/models/native-world-feature-model.json.gz"));
$generator = new NativeTreeGenerator($trees, $features, static function(string $message) : void{});
$extended = 0;
for($seed = 0; $seed < 4096; ++$seed){
    if($method->invoke(null, $generator->generateShape('oak', 1, $seed, 100))){ ++$extended; }
}
if($extended === 0){ throw new RuntimeException('Extended straight oak crowns disappeared'); }
echo "Oak crown checks passed for 4096 seeds ($extended extended)\n";
