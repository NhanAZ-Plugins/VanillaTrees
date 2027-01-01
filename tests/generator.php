<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\FeatureShapeGenerator;
use VanillaTrees\PaleOakDecorations;
use VanillaTrees\TreeShapeGenerator;

$root = dirname(__DIR__);
foreach(['CoherentShapeGenerator','TreeShapeGenerator','FeatureShapeGenerator','PaleOakDecorations'] as $class){
    require_once \VanillaTrees\ClassLoader::file($class);
}
$trees = new TreeShapeGenerator(file_get_contents("$root/resources/models/native-tree-model.json.gz"),
    file_get_contents("$root/resources/models/native-coherent-model.json.gz"));
$features = new FeatureShapeGenerator(file_get_contents("$root/resources/models/native-feature-model.json.gz"),
    file_get_contents("$root/resources/models/native-world-feature-model.json.gz"));
$check = static function(bool $condition, string $message) : void{
    if(!$condition){ throw new RuntimeException($message); }
};
$validate = static function(array $shape, string $label) use ($check) : void{
    $cells = []; $logs = 0;
    foreach($shape as [$x,$y,$z,$kind,$axis]){
        $key = "$x:$y:$z";
        $check(!isset($cells[$key]), "Duplicate $label block at $key");
        $cells[$key] = true;
        if($kind === 'l'){
            ++$logs;
            $check(in_array($axis, ['x','y','z'], true), "Invalid $label log axis");
        }
        if($kind === 'S'){
            $check((bool) preg_match('/^(north|south|east|west):[01]$/', $axis), "Invalid shelf state $axis");
        }
    }
    $check($logs > 0, "No logs in $label");
};
$variants = ['oak:1','spruce:1','spruce:2','birch:1','jungle:1','jungle:2','acacia:1',
    'dark_oak:2','cherry:1','pale_oak:2','poplar:1','mangrove:1','azalea:1','flowering_azalea:1'];
$hearts = $hanging = 0;
foreach($variants as $variant){
    [$species,$width] = explode(':', $variant);
    $a = $trees->generateAt($species, (int) $width, '1234567890123', -17, 64, 32);
    $check($a === $trees->generateAt($species, (int) $width, '1234567890123', -17, 64, 32), "Unstable $variant");
    $check($a !== $trees->generateAt($species, (int) $width, '1234567890124', -17, 64, 32), "Seed ignored for $variant");
    $validate($a, $variant);
}
foreach(['oak_vines','spruce_vines','jungle_vines','dark_oak_vines','fallen_oak','fallen_spruce',
    'fallen_birch','fallen_super_birch','fallen_jungle','fallen_poplar','poplar_red','poplar_orange','poplar_yellow',
    'super_birch','swamp_oak','jungle_bush','tall_mangrove'] as $key){
    for($seed = 0; $seed < 64; ++$seed){
        $a = $features->generate($key, $seed);
        $check($a === $features->generate($key, $seed), "Unstable $key");
        $validate($a, $key);
    }
}
for($seed = 0; $seed < 100; ++$seed){
    $shape = $trees->generate('pale_oak', 2, $seed);
    $a = PaleOakDecorations::apply($shape, $seed);
    $check($a === PaleOakDecorations::apply($shape, $seed), 'Unstable pale decoration');
    $hearts += count(array_filter($a, static fn($b) => $b[3] === 'H'));
    $hanging += count(array_filter($a, static fn($b) => $b[3] === 'P'));
}
$check($hearts > 0 && $hanging > 0, 'Missing pale oak decorations');
echo "Generator checks passed\n";
