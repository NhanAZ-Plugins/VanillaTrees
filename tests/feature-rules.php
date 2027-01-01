<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\CherryFeatureGenerator;
use VanillaTrees\CherryGroveRule;
use VanillaTrees\FeatureRandom;
use VanillaTrees\FeatureSeeds;
use VanillaTrees\PaleOakGroveRule;
use VanillaTrees\RoofedFeatureGenerator;
use VanillaTrees\TreeScatterRules;

foreach(['FeatureRandom','FeatureSeeds','TreeScatterRules','CherryFeatureGenerator',
    'RoofedFeatureGenerator','CherryGroveRule','PaleOakGroveRule'] as $class){
    require_once \VanillaTrees\ClassLoader::file($class);
}

$vectors = [
    ['0',0,0,0,4052987665], ['1',-1,2,3387328214,1414103184],
    ['236621124415672384',-827,-648,1301671449,669081294],
    ['638125741903561254',1430,-70,295411706,1299778165],
    ['-9223372036854775808',123456,-654321,3516955673,1606068302],
    ['-1',-10,-20,2595134333,1497935437]
];
foreach($vectors as [$seed,$x,$z,$population,$rule]){
    if(FeatureSeeds::population($seed,$x,$z) !== $population ||
        FeatureSeeds::rule($seed,$x,$z,TreeScatterRules::CHERRY) !== $rule){
        throw new RuntimeException('Feature seed vector mismatch');
    }
}

foreach([[CherryGroveRule::class,TreeScatterRules::CHERRY,CherryFeatureGenerator::class,5],
    [PaleOakGroveRule::class,TreeScatterRules::PALE_OAK,RoofedFeatureGenerator::class,16]] as [$planner,$rule,$generator,$count]){
    $positions = TreeScatterRules::positions($rule, '638125741903561254', -98, 90);
    if(count($positions) !== $count){ throw new RuntimeException('Unexpected candidate count'); }
    $seed = FeatureSeeds::rule('638125741903561254', -98, 90, $rule);
    $commits = 0;
    $planner::plan('638125741903561254', -98, 90, static fn(int $x,int $z) => 100,
        static fn(int $x,int $y,int $z,int $height) => true,
        static function(int $x,int $y,int $z,array $shape,bool $decoration,FeatureRandom $r,int $offset)
            use(&$commits,$seed,$generator) : void{
            if($shape !== $generator::generate($seed,$offset)){ throw new RuntimeException('Stream offset mismatch'); }
            ++$commits;
        });
    if($commits !== $count){ throw new RuntimeException('Missing commit'); }
    $planner::plan('638125741903561254', -98, 90, static fn(int $x,int $z) => null,
        static fn() => true, static function() : void{ throw new RuntimeException('Unexpected commit'); });
}
echo "Feature seed and planner checks passed\n";
