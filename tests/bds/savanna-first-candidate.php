<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\FeatureRandom;
use VanillaTrees\FeatureSeeds;

require_once \VanillaTrees\ClassLoader::file('FeatureRandom');
require_once \VanillaTrees\ClassLoader::file('FeatureSeeds');

// Experimental Unastar interpretation. A candidate can still fail to grow.
while(($line = fgets(STDIN)) !== false){
    $row = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
    $rule = 'minecraft:savanna' . ($row['mutated'] ? '_mutated' : '') . '_surface_trees_feature';
    if(isset($row['rule'])){ $rule = $row['rule']; }
    $seed = FeatureSeeds::rule($row['world_seed'], $row['chunk_x'], $row['chunk_z'], $rule);
    $r = new FeatureRandom($seed);
    if(isset($row['raw_count'])){
        $raw = [];
        for($i = 0; $i < $row['raw_count']; ++$i){ $raw[] = $r->next(); }
        echo json_encode($raw, JSON_THROW_ON_ERROR), "\n";
        continue;
    }
    $count = ($row['mutated'] ? 2 : 1) + (int) ($r->unit() < 0.1);
    $x = $row['chunk_x'] * 16 + $r->between(0, 15);
    $z = $row['chunk_z'] * 16 + $r->between(0, 15);
    $species = $r->between(0, 4) > 0 ? 'acacia' : 'oak';
    echo json_encode(['position'=>[$x,$z], 'species'=>$species, 'count'=>$count,
        'rule_seed'=>$seed, 'feature_offset'=>$r->position()], JSON_THROW_ON_ERROR), "\n";
}
