<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\FeatureRandom;
use VanillaTrees\FeatureSeeds;
use VanillaTrees\RoofedFeatureGenerator;
use VanillaTrees\TreeScatterRules;

foreach(['FeatureRandom','FeatureSeeds','TreeScatterRules','RoofedFeatureGenerator'] as $class){
    require_once \VanillaTrees\ClassLoader::file($class);
}

while(($line = fgets(STDIN)) !== false){
    $row = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
    $seed = FeatureSeeds::rule($row['world_seed'], $row['chunk_x'], $row['chunk_z'], TreeScatterRules::PALE_OAK);
    $target = [];
    foreach($row['shape'] as [$x,$y,$z,$kind,$axis]){
        if($kind === 'l'){ $target["$x:$y:$z:$axis"] = true; }
    }
    $results = [];
    foreach([$seed, $seed ^ 0x5a5a5a5a] as $testSeed){
        $best = -1.0; $offsets = [];
        for($i = 0; $i <= $row['max_offset']; ++$i){
            $shape = RoofedFeatureGenerator::generateWithRandom(new FeatureRandom($testSeed, $i), true);
            $keys = [];
            foreach($shape as [$x,$y,$z,$kind,$axis]){ $keys["$x:$y:$z:$axis"] = true; }
            $intersection = count(array_intersect_key($target, $keys));
            $score = $intersection / count($target + $keys);
            if($score > $best){ $best = $score; $offsets = [$i]; }
            elseif($score === $best){ $offsets[] = $i; }
        }
        $results[] = ['best'=>$best,'offsets'=>$offsets];
    }
    echo json_encode($results, JSON_THROW_ON_ERROR), "\n";
}
