<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\{FeatureRandom, LegacyForestRule, LegacyForestFeatures, SimpleTreeFeatureGenerator,
    FancyOakFeatureGenerator, PineTreeFeatureGenerator, MegaTreeFeatureGenerator, TreeFeatureClearance,
    FeatureSeeds};

foreach(['FeatureRandom','FeatureSeeds','LegacyForestRule','LegacyForestFeatures','SimpleTreeFeatureGenerator',
    'FancyOakFeatureGenerator','PineTreeFeatureGenerator','MegaTreeFeatureGenerator','TreeFeatureClearance'] as $class){
    require_once \VanillaTrees\ClassLoader::file($class);
}

function compareAnchor(array $shape, array $anchor) : array{
    $wood=[]; $missing=0; $conflict=0; $same=0;
    foreach($shape as [$x,$y,$z,$kind]){
        if($kind==='l'){ $wood[]="$x:$y:$z"; }
        if($kind!=='f'){ continue; }
        $v=$anchor['raw']["$x:$y:$z"] ?? null;
        if($v===$anchor['species']){ ++$same; }
        elseif($v!==null){ ++$conflict; }
        else{ ++$missing; }
    }
    sort($wood,SORT_STRING);
    return [implode(';',$wood)===$anchor['wood'],$missing,$conflict,$same];
}

while(($line=fgets(STDIN))!==false){
    $q=json_decode($line,true,flags:JSON_THROW_ON_ERROR);
    $biome=$q['biome']; $cx=$q['cx']; $cz=$q['cz'];
    [$r,$count]=LegacyForestRule::begin($q['world_seed'],$cx,$cz,$biome);
    $anchors=[];
    foreach($q['anchors'] as $a){ $anchors[$a['x'].':'.$a['z']]=$a; }
    $results=[]; $uncertain=false;
    $chance=match($biome){'flower_forest'=>3.0,'forest','birch_forest','birch_forest_mutated'=>0.035,default=>0.0};
    for($i=0;$i<min(2,$count);++$i){
        [$x,$z,$feature]=LegacyForestRule::next($r,$cx,$cz,$biome);
        $anchor=$anchors["$x:$z"] ?? null; $comparison=null; $resolved=null; $start=$r->position();
        $tree=static function(string $f,FeatureRandom $stream) use(&$uncertain,&$comparison,&$resolved,$anchor) : bool{
            if(str_starts_with($f,'fallen_')){ $uncertain=true; return false; }
            $resolved=$f;
            $shape=LegacyForestFeatures::shape($f,$stream,0);
            if($shape===null){ $uncertain=true; return false; }
            $species=match($f){'fancy_oak','oak_vines'=>'oak','super_birch'=>'birch','spruce_vines','pine'=>'spruce',
                'mega_jungle','jungle_bush'=>'jungle',default=>$f};
            if($anchor && $anchor['species']===$species){ $comparison=compareAnchor($shape,$anchor); }
            return true;
        };
        $decorate=static function(string $kind,int $dx,int $dy,int $dz,array $state,FeatureRandom $stream) use(&$uncertain) : void{
            if($kind!=='leaf_litter'){ $uncertain=true; }
        };
        // Before the first scatter in a pass, biome-tag queries can be unavailable.
        $effectiveChance=($i===0 && $biome==='flower_forest' && in_array($feature,['oak','fancy_oak'],true)) ? 0.0 : $chance;
        LegacyForestFeatures::place($feature,$biome,$r,$tree,$decorate,$effectiveChance);
        $results[]=['position'=>[$x,$z],'feature'=>$feature,'resolved'=>$resolved,'comparison'=>$comparison,
            'start'=>$start,'end'=>$r->position(),'uncertain'=>$uncertain];
        if($uncertain || !$comparison || !$comparison[0] || $comparison[1]>2){ break; }
    }
    echo json_encode($results,JSON_THROW_ON_ERROR),"\n";
}
