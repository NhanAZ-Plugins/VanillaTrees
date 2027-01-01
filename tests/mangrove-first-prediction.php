<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\FeatureRandom;
use VanillaTrees\FeatureSeeds;
use VanillaTrees\MangroveFeatureGenerator;
use VanillaTrees\TreeScatterRules;

foreach(['FeatureRandom','FeatureSeeds','TreeScatterRules','MangroveFeatureGenerator'] as $class){
    require_once \VanillaTrees\ClassLoader::file($class);
}

while(($line = fgets(STDIN)) !== false){
    $r = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
    $matches = [];
    foreach([TreeScatterRules::MANGROVE, TreeScatterRules::MANGROVE_BEENEST, TreeScatterRules::TALL_MANGROVE_BEENEST] as $rule){
        $positions = TreeScatterRules::positions($rule, $r['world_seed'], $r['chunk_x'], $r['chunk_z']);
        foreach($positions as $index => $pos){
            if($pos !== [$r['x'], $r['z']]){ continue; }
            $entry = ['rule'=>$rule, 'index'=>$index];
            if($index === 0){
                $seed = FeatureSeeds::rule($r['world_seed'], $r['chunk_x'], $r['chunk_z'], $rule);
                $random = new FeatureRandom($seed);
                $weighted = $rule === TreeScatterRules::MANGROVE;
                $tall = $weighted ? $random->between(0,99) < 85 : $rule === TreeScatterRules::TALL_MANGROVE_BEENEST;
                $shape = MangroveFeatureGenerator::generateWithRandom($random, $tall);
                $entry += ['tall'=>$tall, 'shape'=>$shape];
            }
            $matches[] = $entry;
        }
    }
    echo json_encode($matches, JSON_THROW_ON_ERROR), "\n";
}
