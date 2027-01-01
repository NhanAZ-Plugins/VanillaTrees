<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\CherryFeatureGenerator;
use VanillaTrees\FeatureSeeds;
use VanillaTrees\RoofedFeatureGenerator;
use VanillaTrees\TreeScatterRules;

foreach(['FeatureRandom','FeatureSeeds','TreeScatterRules','CherryFeatureGenerator','RoofedFeatureGenerator'] as $class){
    require_once \VanillaTrees\ClassLoader::file($class);
}

while(($line = fgets(STDIN)) !== false){
    $r = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
    $rule = match($r['species']){
        'cherry' => TreeScatterRules::CHERRY,
        'pale_oak' => TreeScatterRules::PALE_OAK,
        default => throw new InvalidArgumentException('Unsupported species')
    };
    $positions = TreeScatterRules::positions($rule, $r['world_seed'], $r['chunk_x'], $r['chunk_z']);
    if($positions[0] !== [$r['x'],$r['z']]){ echo "null\n"; continue; }
    $seed = FeatureSeeds::rule($r['world_seed'], $r['chunk_x'], $r['chunk_z'], $rule);
    // One draw for weighted feature selection precedes the height draw by default.
    $offset = $r['offset'] ?? 1;
    $shape = $r['species'] === 'cherry' ? CherryFeatureGenerator::generate($seed, $offset) :
        RoofedFeatureGenerator::generate($seed, $offset);
    echo json_encode($shape, JSON_THROW_ON_ERROR), "\n";
}
