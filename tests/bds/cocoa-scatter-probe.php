<?php

declare(strict_types=1);

use VanillaTrees\{FeatureRandom, LegacyCocoaFeature};

require_once __DIR__ . '/../../src/VanillaTrees/FeatureRandom.php';
require_once __DIR__ . '/../../src/VanillaTrees/LegacyCocoaFeature.php';
while(($line=fgets(STDIN))!==false){
    $r=new FeatureRandom((int) trim($line)); $cells=[];
    LegacyCocoaFeature::scatter($r,static function(int $x,int $y,int $z,int $age) use(&$cells) : void{
        $cells[]=[$x,$y,$z,$age];
    });
    echo json_encode(['cells'=>$cells,'draws'=>$r->position()],JSON_THROW_ON_ERROR),"\n";
}
