<?php
declare(strict_types=1);
use VanillaTrees\FeatureRandom;
use VanillaTrees\SimpleTreeFeatureGenerator;
use VanillaTrees\RoofedFeatureGenerator;
require_once __DIR__ . '/../src/VanillaTrees/FeatureRandom.php';
require_once __DIR__ . '/../src/VanillaTrees/SimpleTreeFeatureGenerator.php';
require_once __DIR__ . '/../src/VanillaTrees/RoofedFeatureGenerator.php';
while(($line = fgets(STDIN)) !== false){
    $row = json_decode($line,true,512,JSON_THROW_ON_ERROR);
    $r = new FeatureRandom($row['seed']);
    $shape = $row['species'] === 'dark_oak'
        ? RoofedFeatureGenerator::generateWithRandom($r,false,true)
        : SimpleTreeFeatureGenerator::generateWithRandom($row['species'],$r,false,true);
    echo json_encode($shape,JSON_THROW_ON_ERROR), "\n";
}
