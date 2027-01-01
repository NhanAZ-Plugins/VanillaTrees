<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\{FeatureRandom, LegacyForestRule, LegacyForestFeatures, LegacyCocoaFeature};

foreach(['FeatureRandom','FeatureSeeds','LegacyForestRule','LegacyForestFeatures','SimpleTreeFeatureGenerator',
    'FancyOakFeatureGenerator','PineTreeFeatureGenerator','MegaTreeFeatureGenerator','LegacyCocoaFeature'] as $class){
    require_once \VanillaTrees\ClassLoader::file($class);
}
while(($line=fgets(STDIN))!==false){
    $q=json_decode($line,true,flags:JSON_THROW_ON_ERROR);
    [$r,$count]=LegacyForestRule::begin($q['seed'],$q['cx'],$q['cz'],$q['biome']);
    $pair=[]; $uncertain=false;
    for($i=0;$i<min(2,$count);++$i){
        [$x,$z,$feature]=LegacyForestRule::next($r,$q['cx'],$q['cz'],$q['biome']);
        $shape=null; $resolved=null;
        $tree=static function(string $f,FeatureRandom $stream) use(&$shape,&$resolved,&$uncertain) : bool{
            $resolved=$f; $shape=LegacyForestFeatures::shape($f,$stream,0);
            if($shape===null){ $uncertain=true; return false; }
            return count($shape)>0;
        };
        $decorate=static function(string $kind,int $dx,int $dy,int $dz,array $state,FeatureRandom $stream) use(&$uncertain,$q) : void{
            if($kind==='cocoa' && ($q['resolve_cocoa'] ?? false)){
                LegacyCocoaFeature::scatter($stream,static function() : void{}); return;
            }
            if($kind!=='leaf_litter'){ $uncertain=true; }
        };
        $chance=$i===0 && $q['biome']==='flower_forest' && in_array($feature,['oak','fancy_oak'],true) ? 0.0 : 0.035;
        LegacyForestFeatures::place($feature,$q['biome'],$r,$tree,$decorate,$chance);
        $pair[]=['position'=>[$x,$z],'feature'=>$feature,'resolved'=>$resolved,'shape'=>$shape,'uncertain'=>$uncertain];
        if($uncertain){ break; }
    }
    echo json_encode($pair,JSON_THROW_ON_ERROR),"\n";
}
