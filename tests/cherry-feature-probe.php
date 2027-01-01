<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


require_once \VanillaTrees\ClassLoader::file('FeatureRandom');
require_once \VanillaTrees\ClassLoader::file('CherryFeatureGenerator');

use VanillaTrees\CherryFeatureGenerator;

// The reference is used only to score candidates in this diagnostic.
while(($line = fgets(STDIN)) !== false){
    $input = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
    $target = [];
    foreach($input['shape'] as [$x,$y,$z,$kind]){
        if($kind === 'l' || $kind === 'f'){ $target["$x:$y:$z"] = $kind; }
    }
    $best = null; $exact = 0; $trials = 0;
    foreach($input['streams'] as $stream){
        for($offset = 0; $offset < $input['offsets']; ++$offset){
            $candidate = [];
            foreach(CherryFeatureGenerator::generate($stream['seed'], $offset) as [$x,$y,$z,$kind]){
                $candidate["$x:$y:$z"] = $kind;
            }
            $matches = 0;
            foreach($candidate as $key => $kind){ if(($target[$key] ?? null) === $kind){ ++$matches; } }
            $score = $matches / (count($target) + count($candidate) - $matches);
            ++$trials;
            if($score === 1.0){ ++$exact; }
            if($best === null || $score > $best['score']){
                $best = ['score'=>$score, 'stream'=>$stream, 'offset'=>$offset];
            }
        }
    }
    echo json_encode(['best'=>$best,'exact'=>$exact,'trials'=>$trials], JSON_THROW_ON_ERROR), "\n";
}
