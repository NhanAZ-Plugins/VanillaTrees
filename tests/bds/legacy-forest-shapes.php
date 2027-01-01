<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\FeatureSeeds;
use VanillaTrees\LegacyForestRule;
use VanillaTrees\MegaTreeFeatureGenerator;
use VanillaTrees\PineTreeFeatureGenerator;
use VanillaTrees\SimpleTreeFeatureGenerator;

foreach(['FeatureRandom','FeatureSeeds','LegacyForestRule','MegaTreeFeatureGenerator',
    'PineTreeFeatureGenerator','SimpleTreeFeatureGenerator'] as $class){
    require_once \VanillaTrees\ClassLoader::file($class);
}

while(($line = fgets(STDIN)) !== false){
    $q = json_decode($line,true,flags: JSON_THROW_ON_ERROR);
    $biome = $q['biome'];
    [$r,$count] = LegacyForestRule::begin($q['world_seed'],$q['cx'],$q['cz'],$biome);
    if($count === 0){ echo "null\n"; continue; }
    [$x,$z,$feature] = LegacyForestRule::next($r,$q['cx'],$q['cz'],$biome);
    $result = ['position'=>[$x,$z],'species'=>$feature,'count'=>$count];
    // Optional fallen trees and vine variants are separate features. Exclude them from this test.
    $fallen = in_array($feature,['birch','super_birch','spruce','jungle'],true) ||
        ($feature === 'oak' && $biome === 'forest');
    if($fallen && $r->between(0,79) === 0){ echo json_encode($result), "\n"; continue; }
    if(in_array($feature,['spruce','oak'],true) && $biome !== 'flower_forest' && $r->between(0,11) === 0){
        echo json_encode($result), "\n"; continue;
    }
    if(in_array($feature,['oak','birch','super_birch','spruce','jungle'],true)){
        $result['shape'] = SimpleTreeFeatureGenerator::generateWithRandom($feature,$r,$feature === 'jungle');
    }elseif($feature === 'pine'){
        $result['shape'] = PineTreeFeatureGenerator::generateWithRandom($r);
    }elseif($feature === 'mega_jungle'){
        $seed = FeatureSeeds::rule($q['world_seed'],$q['cx'],$q['cz'],"minecraft:{$biome}_surface_trees_feature");
        $result['shape'] = MegaTreeFeatureGenerator::generate('jungle',$seed,$r->position(),$q['y'] ?? 0);
    }
    echo json_encode($result,JSON_THROW_ON_ERROR), "\n";
}
