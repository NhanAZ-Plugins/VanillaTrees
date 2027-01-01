<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\FeatureRandom;
use VanillaTrees\FeatureSeeds;

require_once \VanillaTrees\ClassLoader::file('FeatureRandom');
require_once \VanillaTrees\ClassLoader::file('FeatureSeeds');

$directory = __DIR__ . '/../runs/2026-12-31-feature-streams';
$total = 0;
foreach(['rule-markers-seed-a.json','rule-markers-seed-same-low.json',
    'rule-markers-seed-plus-one.json','rule-markers-negative.json'] as $file){
    $capture = json_decode(file_get_contents("$directory/$file"), true, 512, JSON_THROW_ON_ERROR);
    foreach($capture['chunks'] as $chunk){
        $r = new FeatureRandom(FeatureSeeds::rule($capture['world_seed'],$chunk['cx'],$chunk['cz'],'vtseed:seed_probe'));
        $expected = [16*$chunk['cx']+$r->uniformExtent(0,15),16*$chunk['cz']+$r->uniformExtent(0,15)];
        if($chunk['positions'] !== [$expected]){
            throw new RuntimeException("BDS marker mismatch in $file at {$chunk['cx']},{$chunk['cz']}");
        }
        ++$total;
    }
}
echo "Matched $total BDS rule markers across four captures.\n";
