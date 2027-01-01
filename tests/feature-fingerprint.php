<?php

declare(strict_types=1);

// Compare deterministic feature and sapling outputs across source revisions.
$root = $argv[1] ?? dirname(__DIR__);
require_once $root . '/src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();

$features = new \VanillaTrees\FeatureShapeGenerator(
    file_get_contents($root . '/resources/models/native-feature-model.json.gz') ?: throw new RuntimeException('Missing feature model'),
    file_get_contents($root . '/resources/models/native-world-feature-model.json.gz') ?: throw new RuntimeException('Missing world feature model')
);
$variants = [
    ['oak',1], ['spruce',1], ['spruce',2], ['birch',1], ['jungle',1], ['jungle',2],
    ['acacia',1], ['dark_oak',2], ['cherry',1], ['pale_oak',2], ['poplar',1],
    ['azalea',1], ['flowering_azalea',1],
];
$names = ['oak_vines','spruce_vines','jungle_vines','dark_oak_vines','fallen_oak','fallen_spruce',
    'fallen_birch','fallen_super_birch','fallen_jungle','fallen_poplar','poplar_red','poplar_orange',
    'poplar_yellow','super_birch','swamp_oak','jungle_bush','tall_mangrove'];
$hash = hash_init('sha256');
foreach($variants as [$species,$width]){
    for($seed = 0; $seed < 128; ++$seed){
        hash_update($hash, serialize([$species,$width,$seed,\VanillaTrees\SaplingFeatureSelector::generate($species,$width,$seed)]));
    }
}
foreach($names as $name){
    for($seed = 0; $seed < 64; ++$seed){
        hash_update($hash, serialize([$name,$seed,$features->generate($name,$seed)]));
    }
}
$fingerprint = hash_final($hash);
if(!isset($argv[1]) && $fingerprint !== 'de45010ae56e2d6a86a5a6eab9d28856956698ca09ec67c34740267a53f8e511'){
    throw new RuntimeException("Feature output changed: $fingerprint");
}
echo $fingerprint, "\n";
