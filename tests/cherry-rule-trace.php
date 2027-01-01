<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


require_once \VanillaTrees\ClassLoader::file('FeatureRandom');
require_once \VanillaTrees\ClassLoader::file('CherryFeatureGenerator');

use VanillaTrees\CherryFeatureGenerator;
use VanillaTrees\FeatureRandom;

// Diagnostic only. Actions represent unknown terrain/biome outcomes of each attempt.
while(($line = fgets(STDIN)) !== false){
    $input = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
    $r = new FeatureRandom($input['seed']); $trace = [];
    foreach($input['actions'] as $action){
        $start = $r->position(); $shape = null; $choice = null;
        if($action !== 'skip'){
            $choice = $r->between(0, 19);
            if($action === 'fail'){ $r->between(0, 1); }
            elseif($action === 'place'){ $shape = CherryFeatureGenerator::generateWithRandom($r); }
            else{ throw new InvalidArgumentException('Unknown action'); }
        }
        $entry = ['start'=>$start,'end'=>$r->position(),'choice'=>$choice];
        if(isset($input['targets'])){
            $target = [];
            foreach($input['targets'][count($trace)] ?? [] as [$x,$y,$z,$kind]){
                if($kind === 'l' || $kind === 'f'){ $target["$x:$y:$z"] = $kind; }
            }
            if($target){
                $hits = $woodHits = $woodTotal = 0; $seen = [];
                foreach($shape ?? [] as [$x,$y,$z,$kind]){
                    $key = "$x:$y:$z"; $seen[$key] = $kind;
                    if(($target[$key] ?? null) === $kind){ ++$hits; }
                }
                foreach($target as $key => $kind){
                    if($kind === 'l') { ++$woodTotal; if(($seen[$key] ?? null) === 'l'){ ++$woodHits; } }
                }
                $extraWood = 0;
                foreach($seen as $key => $kind){ if($kind === 'l' && ($target[$key] ?? null) !== 'l'){ ++$extraWood; } }
                $entry['score'] = $hits / max(1, count($target) + count($seen) - $hits);
                $entry['wood_exact'] = $woodHits === $woodTotal && $extraWood === 0;
            }
        }else{ $entry['shape'] = $shape; }
        $trace[] = $entry;
    }
    echo json_encode($trace, JSON_THROW_ON_ERROR), "\n";
}
