<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\FeatureRandom;
use VanillaTrees\FeatureSeeds;
use VanillaTrees\MegaTreeFeatureGenerator;
use VanillaTrees\AcaciaFeatureGenerator;

foreach(['FeatureRandom','FeatureSeeds','MegaTreeFeatureGenerator','AcaciaFeatureGenerator'] as $class){
    require_once \VanillaTrees\ClassLoader::file($class);
}
if($argc!==4){ throw new InvalidArgumentException('Expected capture, report and fixed offset'); }
$data=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR); $offset=(int)$argv[3];
$map=static function(array $shape,int $base) : array{
    $out=[];
    foreach($shape as [$x,$y,$z,$k,$a]){
        if(abs($x)>13 || abs($z)>13 || $y< -8 || $y>min(40,319-$base)){ continue; }
        $out["$x:$y:$z"]=[$k,$a];
    }
    return $out;
};
$report=[];
foreach($data['specs'] as $spec){
    $name=$spec['name']; if(!in_array($name,['jungle2','acacia'],true)){ continue; }
    $missing=$extra=$changed=[]; $examples=[];
    foreach($data['chunks'] as $c){
        $base=$spec['base']+$spec['stride']*(($c['cx']&1)*2+($c['cz']&1));
        $seed=FeatureSeeds::rule($data['world_seed'],$c['cx'],$c['cz'],"vtseed:{$name}_rule");
        $r=new FeatureRandom($seed,$offset);
        $shape=$name==='jungle2'?MegaTreeFeatureGenerator::generateWithRandom('jungle',$r,$base):AcaciaFeatureGenerator::generateWithRandom($r);
        $a=$map($c['trees'][$name],$base); $b=$map($shape,$base);
        $m=array_diff_key($a,$b); $e=array_diff_key($b,$a);
        $v=array_diff_assoc(array_map('serialize',array_intersect_key($a,$b)),array_map('serialize',$b));
        foreach($m as [$k]){ $missing[$k]=($missing[$k]??0)+1; }
        foreach($e as [$k]){ $extra[$k]=($extra[$k]??0)+1; }
        foreach($v as $p=>$unused){ $k=$a[$p][0].':'.$a[$p][1].' -> '.$b[$p][0].':'.$b[$p][1]; $changed[$k]=($changed[$k]??0)+1; }
        if(($m||$e||$v) && count($examples)<8){
            $examples[]=['chunk'=>[$c['cx'],$c['cz']],'missing'=>array_slice($m,0,20,true),
                'extra'=>array_slice($e,0,20,true),'changed'=>array_slice($v,0,20,true)];
        }
    }
    $report[$name]=compact('missing','extra','changed','examples');
}
file_put_contents($argv[2],json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n");
foreach($report as $s=>$r){ unset($r['examples']); echo "$s ",json_encode($r),"\n"; }
