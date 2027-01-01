<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\{FeatureRandom,LegacyForestRule,LegacyForestFeatures,LegacyCocoaFeature};
foreach(['FeatureRandom','FeatureSeeds','LegacyForestRule','LegacyForestFeatures','SimpleTreeFeatureGenerator',
    'FancyOakFeatureGenerator','PineTreeFeatureGenerator','MegaTreeFeatureGenerator','LegacyCocoaFeature'] as $class){
    require_once \VanillaTrees\ClassLoader::file($class);
}

/** Post-hoc diagnostic for missing draws between two legacy features. */
function matches(array $shape, string $feature, int $x, int $y, int $z, array $blocks) : bool{
    $species=match($feature){
        'fancy_oak','oak','oak_vines'=>'oak','birch','super_birch'=>'birch',
        'spruce','spruce_vines','pine'=>'spruce','jungle','jungle_bush','mega_jungle'=>'jungle',default=>''
    };
    if($species===''){ return false; }
    $wood=0; $miss=0;
    foreach($shape as [$dx,$dy,$dz,$kind,$axis]){
        if(!in_array($kind,['l','f','O'],true)){ continue; }
        $key=($x+$dx).':'.($y+$dy).':'.($z+$dz);
        $b=$blocks[$key]??['','y'];
        if($kind==='l'){
            ++$wood;
            if(!in_array($b[0],[$species.'_log',$species.'_wood'],true) || $b[1]!==$axis){ return false; }
        }elseif($b[0]!==($kind==='O'?'oak':$species).'_leaves' && ++$miss>2){ return false; }
    }
    return $wood>0;
}

while(($line=fgets(STDIN))!==false){
    $q=json_decode($line,true,flags:JSON_THROW_ON_ERROR);
    [$r,$count]=LegacyForestRule::begin($q['seed'],$q['cx'],$q['cz'],$q['biome']);
    [$x,$z,$feature]=LegacyForestRule::next($r,$q['cx'],$q['cz'],$q['biome']);
    $y=$q['heights']["$x:$z"]??null;
    $shape=null; $resolved=''; $unknown=false;
    $tree=static function(string $f,FeatureRandom $stream) use(&$shape,&$resolved,&$unknown) : bool{
        $resolved=$f; $shape=LegacyForestFeatures::shape($f,$stream,0);
        if($shape===null){ $unknown=true; return false; }
        return (bool)$shape;
    };
    $decorate=static function(string $kind,int $dx,int $dy,int $dz,array $state,FeatureRandom $stream) use(&$unknown) : void{
        if($kind==='cocoa'){ LegacyCocoaFeature::scatter($stream,static function() : void{}); }
        elseif($kind!=='leaf_litter'){ $unknown=true; }
    };
    $chance=$q['biome']==='flower_forest' && in_array($feature,['oak','fancy_oak'],true)?0.0:0.035;
    LegacyForestFeatures::place($feature,$q['biome'],$r,$tree,$decorate,$chance);
    $valid=$y!==null && !$unknown && $shape!==null && matches($shape,$resolved,$x,$y,$z,$q['blocks']);
    $position=$r->position(); $hits=[];
    if($valid && $count>1){
        for($offset=0;$offset<=$q['max_offset'];++$offset){
            $candidate=new FeatureRandom(\VanillaTrees\FeatureSeeds::rule($q['seed'],$q['cx'],$q['cz'],
                'minecraft:'.$q['biome'].'_surface_trees_feature'),$position+$offset);
            [$nx,$nz,$next]=LegacyForestRule::next($candidate,$q['cx'],$q['cz'],$q['biome']);
            $ny=$q['heights']["$nx:$nz"]??null;
            $species=match($next){
                'fancy_oak','oak'=>'oak','birch','super_birch'=>'birch','spruce','pine'=>'spruce',
                'jungle','jungle_bush','mega_jungle'=>'jungle',default=>''
            };
            if($ny===null || $species==='' || ($q['blocks']["$nx:$ny:$nz"][0]??'')!==$species.'_log'){ continue; }
            $nextShape=null; $nextResolved=''; $nextUnknown=false;
            $nextTree=static function(string $f,FeatureRandom $stream) use(&$nextShape,&$nextResolved,&$nextUnknown) : bool{
                $nextResolved=$f; $nextShape=LegacyForestFeatures::shape($f,$stream,0);
                if($nextShape===null){ $nextUnknown=true; return false; }
                return (bool)$nextShape;
            };
            LegacyForestFeatures::place($next,$q['biome'],$candidate,$nextTree,static function(){},0.0);
            if(!$nextUnknown && $nextShape!==null && matches($nextShape,$nextResolved,$nx,$ny,$nz,$q['blocks'])){
                $hits[]=['offset'=>$offset,'feature'=>$nextResolved,'position'=>[$nx,$nz]];
            }
        }
    }
    echo json_encode(['valid_first'=>$valid,'first'=>$resolved,'draws'=>$position,'hits'=>$hits],JSON_THROW_ON_ERROR),"\n";
}
