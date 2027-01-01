<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


require_once \VanillaTrees\ClassLoader::file('FeatureRandom');
require_once \VanillaTrees\ClassLoader::file('CherryFeatureGenerator');

use VanillaTrees\CherryFeatureGenerator;
use VanillaTrees\FeatureRandom;

$r = new FeatureRandom(5489);
foreach([3499211612,581869302,3890346734,3586334585] as $expected){
    if($r->next() !== $expected){ throw new RuntimeException('Unexpected MT19937 output'); }
}

// Cross-checks with the pinned Helix implementation on flat ground, not BDS ground truth.
$vectors = [
    [0,0,'0e0eab298794a4221cac4abd89e1be1596a0960df2c3131e412e9e4b381292b8'],
    [1,0,'7f879dd48859af69e4a86cac00572fb092c33c66db591a247295666f22b1dc93'],
    [5489,0,'8b6a7faa15d69f6e1da6103caf2a5cab60ddf96650d28dbbb1a5fa3edb1245a4'],
    [4294967295,0,'704ef5c17067b05cd102eb2bb9c5cd4116f41f8fe832711c08bb017f228e9bd0'],
    [2647669764,1,'eccc8783ceabdf01baab73b4174777b3297ff660c4f7daafce1253d911b93c7d'],
];
foreach($vectors as [$seed,$offset,$expected]){
    $lines = [];
    foreach(CherryFeatureGenerator::generate($seed, $offset) as $cell){ $lines[] = implode(',', $cell); }
    sort($lines, SORT_STRING);
    if(hash('sha256', implode("\n", $lines)) !== $expected){ throw new RuntimeException("Cherry vector failed at $seed"); }
}
echo "Cherry feature stream checks passed\n";
