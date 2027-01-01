<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\FeatureRandom;
use VanillaTrees\MangroveFeatureGenerator;

require_once \VanillaTrees\ClassLoader::file('FeatureRandom');
require_once \VanillaTrees\ClassLoader::file('MangroveFeatureGenerator');

while(($line = fgets(STDIN)) !== false){
    $r = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
    $case = $r['case'];
    $terrain = static function(int $x, int $y, int $z) use ($case) : string{
        if($case === 'above_water3'){ $y += 3; }
        if($y < -1){ return 'blocked'; }
        if($y === -1){ return in_array($case, ['mud','water1','water3','water5','above_water3'], true) ? 'mud' : 'blocked'; }
        if($case === 'stem_stone' && $x === 0 && $y === 2 && $z === 0){ return 'blocked'; }
        if($case === 'root_stone' && abs($x) <= 2 && abs($z) <= 2 && $y <= 4){ return 'blocked'; }
        if($case === 'neighbor_log' && $x === 2 && $z === 0 && $y <= 8){ return 'blocked'; }
        if($case === 'canopy_stone' && abs($x) <= 6 && abs($z) <= 6 && $y === 8){ return 'blocked'; }
        if(preg_match('/^x(\d+)_y(\d+)$/', $case, $m) && $x === (int) $m[1] && $y === (int) $m[2] && $z === 0){
            return 'blocked';
        }
        $water = match($case){ 'water1' => 1, 'water3', 'above_water3' => 3, 'water5' => 5, default => 0 };
        return $y < $water ? 'free' : 'air';
    };
    $soil = str_starts_with($case, 'x') || in_array($case, ['dirt','mud','clay','water1','water3','water5','stem_stone','root_stone','neighbor_log','canopy_stone'], true);
    $shape = $soil ? MangroveFeatureGenerator::generateWithRandom(new FeatureRandom($r['seed']), $r['tall'], $terrain) : null;
    $counts = [];
    foreach($shape ?? [] as [,,, $kind]){ $counts[$kind] = ($counts[$kind] ?? 0) + 1; }
    echo json_encode(['placed'=>$shape !== null, 'counts'=>$counts], JSON_THROW_ON_ERROR), "\n";
}
