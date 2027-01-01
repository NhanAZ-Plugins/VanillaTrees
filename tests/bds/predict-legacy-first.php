<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\{FeatureRandom, LegacyForestRule, LegacyForestFeatures};

foreach(['FeatureRandom','FeatureSeeds','LegacyForestRule','LegacyForestFeatures','SimpleTreeFeatureGenerator',
    'FancyOakFeatureGenerator','PineTreeFeatureGenerator','MegaTreeFeatureGenerator'] as $class){
    require_once \VanillaTrees\ClassLoader::file($class);
}

while(($line=fgets(STDIN))!==false){
    $q=json_decode($line,true,flags:JSON_THROW_ON_ERROR);
    [$r,$count]=LegacyForestRule::begin($q['seed'],$q['cx'],$q['cz'],$q['biome']);
    if($count===0){ echo "null\n"; continue; }
    [$x,$z,$feature]=LegacyForestRule::next($r,$q['cx'],$q['cz'],$q['biome']);
    $shape=null; $resolved=null;
    $tree=static function(string $f,FeatureRandom $stream) use(&$shape,&$resolved) : bool{
        $resolved=$f;
        $shape=LegacyForestFeatures::shape($f,$stream,0);
        return $shape!==null && count($shape)>0;
    };
    $decorate=static function(string $kind,int $dx,int $dy,int $dz,array $state,FeatureRandom $stream) : void{};
    $chance=$q['biome']==='flower_forest' && in_array($feature,['oak','fancy_oak'],true) ? 0.0 : 0.035;
    LegacyForestFeatures::place($feature,$q['biome'],$r,$tree,$decorate,$chance);
    echo json_encode(['position'=>[$x,$z],'feature'=>$feature,'resolved'=>$resolved,'shape'=>$shape],JSON_THROW_ON_ERROR),"\n";
}
