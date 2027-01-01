<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\FeatureRandom;
use VanillaTrees\FeatureSeeds;
use VanillaTrees\AcaciaFeatureGenerator;
use VanillaTrees\LegacySavannaRule;

require_once \VanillaTrees\ClassLoader::file('FeatureRandom');
require_once \VanillaTrees\ClassLoader::file('FeatureSeeds');
require_once \VanillaTrees\ClassLoader::file('AcaciaFeatureGenerator');
require_once \VanillaTrees\ClassLoader::file('LegacySavannaRule');

// A fixed first-candidate hypothesis. Subsequent attempts require replaying feature draws.
while(($line = fgets(STDIN)) !== false){
    $q = json_decode($line,true,flags: JSON_THROW_ON_ERROR);
    if($q['shape'] ?? false){
        [$r,$count] = LegacySavannaRule::begin($q['world_seed'],$q['cx'],$q['cz'],$q['mutated']);
        if($count === 0){ echo "null\n"; continue; }
        [$x,$z,$species] = LegacySavannaRule::next($r,$q['cx'],$q['cz']);
        $result = ['position'=>[$x,$z],'species'=>$species,'count'=>$count,'offset'=>$r->position()];
        if($species === 'acacia'){ $result['shape'] = AcaciaFeatureGenerator::generateWithRandom($r); }
        echo json_encode($result, JSON_THROW_ON_ERROR), "\n";
        continue;
    }
    $seed = $q['rule'] === null ? FeatureSeeds::population($q['world_seed'],$q['cx'],$q['cz']) :
        FeatureSeeds::rule($q['world_seed'],$q['cx'],$q['cz'],$q['rule']);
    $r = new FeatureRandom($seed);
    $base = $q['mutated'] ? 2 : 1;
    $count = $r->between(0,9) !== 0 ? $base + max($r->between(0,9),7)-7 : (int) ($base*$r->unit());
    if($count === 0){ echo "null\n"; continue; }
    $species = $r->between(0,4) > 0 ? 'acacia' : 'oak';
    $z = $q['cz']*16 + 1 + $r->between(0,13);
    $x = $q['cx']*16 + 1 + $r->between(0,13);
    $result = ['position'=>[$x,$z],'species'=>$species,'count'=>$count,'offset'=>$r->position()];
    if(($q['shape'] ?? false) && $species === 'acacia'){
        $result['shape'] = AcaciaFeatureGenerator::generateWithRandom($r);
    }
    echo json_encode($result, JSON_THROW_ON_ERROR), "\n";
}
