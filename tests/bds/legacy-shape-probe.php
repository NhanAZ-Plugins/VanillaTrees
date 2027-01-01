<?php

declare(strict_types=1);

use VanillaTrees\{FeatureRandom, LegacyForestFeatures};

foreach(['FeatureRandom','LegacyForestFeatures','SimpleTreeFeatureGenerator','FancyOakFeatureGenerator',
    'PineTreeFeatureGenerator','MegaTreeFeatureGenerator'] as $class){
    require_once __DIR__ . "/../../src/VanillaTrees/$class.php";
}
while(($line=fgets(STDIN))!==false){
    $q=json_decode($line,true,flags:JSON_THROW_ON_ERROR);
    $r=new FeatureRandom($q['seed'],$q['offset'] ?? 0);
    $shape=LegacyForestFeatures::shape($q['feature'],$r,$q['y'] ?? 0);
    echo json_encode(['shape'=>$shape,'end'=>$r->position()],JSON_THROW_ON_ERROR),"\n";
}
