<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\FeatureRandom;
use VanillaTrees\TreeFeatureClearance;

require_once \VanillaTrees\ClassLoader::file('FeatureRandom');
require_once \VanillaTrees\ClassLoader::file('TreeFeatureClearance');
while(($line = fgets(STDIN)) !== false){
    $r = json_decode($line,true,flags: JSON_THROW_ON_ERROR);
    [$species,$width,$case] = [$r['species'],$r['width'],$r['case']];
    $height = TreeFeatureClearance::height($species,$width,$r['seed'],$r['offset'] ?? 0);
    $allowed = static function(int $x, int $y, int $z) use ($case) : bool{
        if($case === 'water3' && $y < 3){ return false; }
        if($case === 'neighbor_log' && $x === 2 && $z === 0 && $y <= 8){ return false; }
        $stone = match($case){
            'center2' => [0,2], 'side1_2' => [1,2], 'side2_5' => [2,5],
            'side2_8' => [2,8], 'center12' => [0,12], default => null
        };
        return $stone === null || $x !== $stone[0] || $y !== $stone[1] || $z !== 0;
    };
    $soil = $case !== 'stone_soil' && ($case !== 'clay_soil' || $species === 'jungle');
    $mega = $width === 2 && in_array($species,['jungle','spruce'],true);
    echo json_encode(['allowed'=>$soil && TreeFeatureClearance::allows($height,$mega,$allowed),'height'=>$height]), "\n";
}
