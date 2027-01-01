<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\{FeatureRandom, LegacyForestFeatures, MegaTreeFeatureGenerator};

foreach(['FeatureRandom','SimpleTreeFeatureGenerator','FancyOakFeatureGenerator','PineTreeFeatureGenerator',
    'MegaTreeFeatureGenerator','LegacyForestFeatures'] as $class){
    require_once \VanillaTrees\ClassLoader::file($class);
}

function check(bool $ok, string $message) : void{
    if(!$ok){ throw new RuntimeException($message); }
}

foreach(['jungle','spruce'] as $species) foreach([0,1,123,4294967295] as $seed){
    $r=new FeatureRandom($seed,3);
    $shape=MegaTreeFeatureGenerator::generateWithRandom($species,$r,101);
    check($shape===MegaTreeFeatureGenerator::generate($species,$seed,3,101),'Mega stream shape differs');
    check($r->next()===(new FeatureRandom($seed,$r->position()-1))->next(),'Mega stream position differs');
}

$r=new FeatureRandom(123); $calls=0; $positions=[];
LegacyForestFeatures::leafLitter($r,static function(string $kind,int $x,int $y,int $z,array $state) use(&$calls,&$positions) : void{
    check($kind==='leaf_litter' && abs($x)<=3 && abs($y)<=1 && abs($z)<=3,'Invalid litter position');
    check(count($state)===2 && min($state)>=0 && max($state)<=3,'Invalid litter state');
    ++$calls; $positions[]=[ $x,$y,$z,$state ];
});
check($calls===96 && $r->position()===768,'Litter must consume eight draws per attempt');

$r=new FeatureRandom(123); $events=[];
$ok=LegacyForestFeatures::place('fancy_oak','forest',$r,
    static function(string $type,FeatureRandom $stream) use(&$events) : bool{ $events[]=$type; $stream->next(); return true; },
    static function(string $type) use(&$events) : void{ $events[]=$type; },0.0);
check($ok && $events[0]==='fancy_oak' && count($events)===97,'Unexpected forest feature order');
check($r->position()===769,'Feature stream was not shared');

$r=new FeatureRandom(123); $events=[];
LegacyForestFeatures::place('fancy_oak','forest',$r,static fn(string $type,FeatureRandom $stream) : bool => false,
    static function(string $type) use(&$events) : void{ $events[]=$type; },0.0);
check($events===[] && $r->position()===0,'Failed trees must skip decorators');
echo "Legacy feature stream checks passed\n";
