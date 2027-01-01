<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\FeatureRandom;
use VanillaTrees\FeatureSeeds;
use VanillaTrees\SimpleTreeFeatureGenerator as Simple;
use VanillaTrees\MegaTreeFeatureGenerator as Mega;
use VanillaTrees\RoofedFeatureGenerator as Roofed;
use VanillaTrees\AzaleaFeatureGenerator as Azalea;
use VanillaTrees\CherryFeatureGenerator as Cherry;
use VanillaTrees\AcaciaFeatureGenerator as Acacia;
use VanillaTrees\PoplarFeatureGenerator as Poplar;
use VanillaTrees\MangroveFeatureGenerator as Mangrove;
use VanillaTrees\FancyOakFeatureGenerator as FancyOak;

foreach(['FeatureRandom','FeatureSeeds','SimpleTreeFeatureGenerator','MegaTreeFeatureGenerator','RoofedFeatureGenerator',
    'AzaleaFeatureGenerator','CherryFeatureGenerator','AcaciaFeatureGenerator','PoplarFeatureGenerator',
    'MangroveFeatureGenerator','FancyOakFeatureGenerator'] as $class){
    require_once \VanillaTrees\ClassLoader::file($class);
}
if($argc!==3){ throw new InvalidArgumentException('Expected capture and report paths'); }
$capture=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
$generate=static function(string $name,FeatureRandom $r,int $y) : array{
    return match($name){
        'oak','birch','spruce','jungle'=>Simple::generateWithRandom($name,$r),
        'spruce2'=>Mega::generateWithRandom('spruce',$r,$y),
        'jungle2'=>Mega::generateWithRandom('jungle',$r,$y),
        'dark_oak','pale_oak'=>Roofed::generateWithRandom($r),
        'azalea','flowering_azalea'=>Azalea::generateWithRandom($r),
        'cherry'=>Cherry::generateWithRandom($r), 'acacia'=>Acacia::generateWithRandom($r),
        'poplar'=>Poplar::generateWithRandom($r), 'fancy_oak'=>FancyOak::generateWithRandom($r),
        'mangrove','tall_mangrove'=>Mangrove::generateWithRandom($r,$name==='tall_mangrove')??[],
        default=>throw new InvalidArgumentException("Unknown feature $name")
    };
};
$map=static function(array $shape,string $metric,int $base) : array{
    $out=[];
    foreach($shape as [$x,$y,$z,$k,$a]){
        if(abs($x)>13 || abs($z)>13 || $y< -8 || $y>min(40,319-$base)){ continue; }
        if($metric==='wood' && !in_array($k,['l','r','m','d','h'],true)){ continue; }
        if($metric==='canopy' && !in_array($k,['l','f','a','b','c','o','y'],true)){ continue; }
        if($metric!=='full' && in_array($k,['f','a','b','c','o','y'],true)){ $k='f'; $a='_'; }
        if($metric!=='full' && $k==='v'){ $a='_'; }
        $out["$x:$y:$z:$k:$a"]=true;
    }
    return $out;
};
$report=[];
foreach($capture['specs'] as $spec){
    $name=$spec['name'];
    for($offset=0;$offset<=12;++$offset){
        $scores=['development'=>[],'holdout'=>[]]; $missing=0;
        foreach($capture['chunks'] as $i=>$chunk){
            $target=$chunk['trees'][$name];
            if(!array_filter($target,static fn(array $c) : bool => $c[3]==='l')){ ++$missing; continue; }
            $base=$spec['base']+$spec['stride']*((($chunk['cx']&1)*2)+($chunk['cz']&1));
            $seed=FeatureSeeds::rule($capture['world_seed'],$chunk['cx'],$chunk['cz'],"vtseed:{$name}_rule");
            $shape=$generate($name,new FeatureRandom($seed,$offset),$base); $row=[];
            foreach(['geometry','full','wood','canopy'] as $metric){
                $a=$map($target,$metric,$base); $b=$map($shape,$metric,$base); $union=count($a+$b);
                $row[$metric]=$union ? count(array_intersect_key($a,$b))/$union : 0;
            }
            $scores[$i<32?'development':'holdout'][]=$row;
        }
        foreach($scores as $split=>$rows){
            if(!$rows){ continue; }
            $entry=['n'=>count($rows),'missing_trees'=>$missing];
            foreach(['geometry','full','wood','canopy'] as $metric){
                $entry[$metric]=round(array_sum(array_column($rows,$metric))/count($rows),5);
                $entry['exact_'.$metric]=count(array_filter($rows,static fn(array $r) : bool => $r[$metric]==1));
            }
            $report[$name][$offset][$split]=$entry;
        }
    }
}
$out=['scope'=>'Controlled feature, direct seed and orientation, clipped to capture bounds. '
    . 'Offsets 0–12 are exploratory. Adjacent features may overlap. No per-tree fitting.', 'results'=>$report];
file_put_contents($argv[2],json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n");
foreach($report as $name=>$offsets){
    uasort($offsets,static fn(array $a,array $b) : int => ($b['development']['geometry']??0)<=>($a['development']['geometry']??0));
    $offset=array_key_first($offsets); echo "$name offset=$offset ",json_encode($offsets[$offset]),"\n";
}
