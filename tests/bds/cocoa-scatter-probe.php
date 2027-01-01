<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\{FeatureRandom, LegacyCocoaFeature};

require_once \VanillaTrees\ClassLoader::file('FeatureRandom');
require_once \VanillaTrees\ClassLoader::file('LegacyCocoaFeature');
while(($line=fgets(STDIN))!==false){
    $r=new FeatureRandom((int) trim($line)); $cells=[];
    LegacyCocoaFeature::scatter($r,static function(int $x,int $y,int $z,int $age) use(&$cells) : void{
        $cells[]=[$x,$y,$z,$age];
    });
    echo json_encode(['cells'=>$cells,'draws'=>$r->position()],JSON_THROW_ON_ERROR),"\n";
}
