<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\FeatureRandom;
use VanillaTrees\FeatureSeeds;

require_once \VanillaTrees\ClassLoader::file('FeatureRandom');
require_once \VanillaTrees\ClassLoader::file('FeatureSeeds');

if($argc !== 3){
    fwrite(STDERR, "Usage: php compare-rule-seeds.php capture.json report.json\n");
    exit(2);
}
$capture = json_decode(file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR);
$seed = $capture['world_seed'];
$chunks = array_values(array_filter($capture['chunks'], static fn(array $c) : bool => count($c['positions']) === 1));
if(count($chunks) < 16){
    throw new RuntimeException('Too few chunks with exactly one marker');
}
$scores = [];
foreach(['vtseed:seed_probe', 'vtseed:seed_marker', 'seed_probe', 'seed_marker'] as $id){
    foreach($chunks as $c){
        $s = FeatureSeeds::rule($seed, $c['cx'], $c['cz'], $id);
        $r = new FeatureRandom($s);
        $draws = [];
        for($i = 0; $i < 34; ++$i){ $draws[] = $r->next(); }
        foreach([15, 16] as $modulus){
            for($skip = 0; $skip < 32; ++$skip){
                foreach([false, true] as $swap){
                    $key = $id . ':mod=' . $modulus . ':skip=' . $skip . ':swap=' . (int) $swap;
                    $x = $c['cx'] * 16 + $draws[$skip + (int) $swap] % $modulus;
                    $z = $c['cz'] * 16 + $draws[$skip + (int) !$swap] % $modulus;
                    $scores[$key] = ($scores[$key] ?? 0) + (int) ($c['positions'][0] === [$x, $z]);
                }
            }
        }
    }
}
arsort($scores);
$result = ['world_seed' => $seed, 'chunks_total' => count($capture['chunks']),
    'single_marker_chunks' => count($chunks), 'scope' => 'Exploratory fixed rule-seed hypotheses; validate on a new seed.',
    'scores' => $scores];
file_put_contents($argv[2], json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
foreach(array_slice($scores, 0, 5, true) as $key => $score){ echo "$key $score/" . count($chunks) . "\n"; }
