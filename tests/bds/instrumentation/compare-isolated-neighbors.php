<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\FeatureSeeds;
use VanillaTrees\AzaleaFeatureGenerator;
use VanillaTrees\CherryFeatureGenerator;

foreach(['FeatureRandom','FeatureSeeds','AzaleaFeatureGenerator','CherryFeatureGenerator'] as $class){
    require_once \VanillaTrees\ClassLoader::file($class);
}
if($argc!==3){ throw new InvalidArgumentException('Expected capture and report paths'); }
$capture=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
$height=static fn(string $s,int $x,int $z) : int =>
    ($s==='azalea'?160:260)+($s==='azalea'?25:15)*(($x&1)*2+($z&1));
$shapes=[];
foreach($capture['chunks'] as $c){
    foreach(['azalea','cherry'] as $s){
        for($dx=-1;$dx<=1;++$dx) for($dz=-1;$dz<=1;++$dz){
            $x=$c['cx']+$dx; $z=$c['cz']+$dz; $key="$s:$x:$z";
            if(isset($shapes[$key])){ continue; }
            $seed=FeatureSeeds::rule($capture['world_seed'],$x,$z,"vtseed:{$s}_rule");
            $shapes[$key]=$s==='azalea'?AzaleaFeatureGenerator::generate($seed,1):CherryFeatureGenerator::generate($seed,1);
        }
    }
}
$report=[];
foreach(['azalea','cherry'] as $s){
    $exact=0; $missing=$extra=$changed=0; $examples=[];
    foreach($capture['chunks'] as $c){
        $cx=$c['cx']; $cz=$c['cz']; $base=$height($s,$cx,$cz); $actual=$expected=[];
        foreach($c['trees'][$s] as [$x,$y,$z,$k,$a]){
            if(!in_array($k,['l','f','a','b'],true)){ continue; }
            $actual["$x:$y:$z"]=in_array($k,['f','a','b'],true)?'f:_':"$k:$a";
        }
        for($dx=-1;$dx<=1;++$dx) for($dz=-1;$dz<=1;++$dz){
            $x=$cx+$dx; $z=$cz+$dz; $dy=$height($s,$x,$z)-$base;
            foreach($shapes["$s:$x:$z"] as [$a,$b,$d,$k,$axis]){
                if(!in_array($k,['l','f','a','b'],true)){ continue; }
                $a+=16*$dx; $b+=$dy; $d+=16*$dz;
                if(abs($a)>12 || abs($d)>12 || $b< -1 || $b>min(18,319-$base)){ continue; }
                $key="$a:$b:$d"; $value=in_array($k,['f','a','b'],true)?'f:_':"$k:$axis";
                if(!isset($expected[$key]) || $k==='l'){ $expected[$key]=$value; }
            }
        }
        $m=array_diff_key($actual,$expected); $e=array_diff_key($expected,$actual);
        $v=array_diff_assoc(array_intersect_key($actual,$expected),$expected);
        if(!$m && !$e && !$v){ ++$exact; }
        $missing+=count($m); $extra+=count($e); $changed+=count($v);
        if(($m||$e||$v) && count($examples)<8){ $examples[]=['chunk'=>[$cx,$cz],'missing'=>$m,'extra'=>$e,'changed'=>$v]; }
    }
    $report[$s]=compact('exact','missing','extra','changed','examples');
}
file_put_contents($argv[2],json_encode(['scope'=>'Direct seed comparison including the eight adjacent trees and capture bounds.',
    'results'=>$report],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n");
foreach($report as $s=>$r){ unset($r['examples']); echo "$s ",json_encode($r),"\n"; }
