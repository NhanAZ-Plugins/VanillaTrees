<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\FeatureRandom;
use VanillaTrees\FeatureSeeds;
use VanillaTrees\MangroveFeatureGenerator;

foreach(['FeatureRandom','FeatureSeeds','MangroveFeatureGenerator'] as $class){
    require_once \VanillaTrees\ClassLoader::file($class);
}
if($argc !== 4){ throw new InvalidArgumentException('Expected capture, minimum and maximum offsets'); }
$raw=file_get_contents($argv[1]);
if(str_ends_with($argv[1],'.gz')){ $raw=gzdecode($raw); }
$data=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
$scores=[];
foreach($data['specs'] as $spec){
    $name=$spec['name'];
    for($offset=(int)$argv[2];$offset<=(int)$argv[3];++$offset){
        $sum=0; $n=0;
        foreach(array_slice($data['chunks'],0,12) as $chunk){
            $actual=[];
            foreach($chunk['trees'][$name] as [$x,$y,$z,$kind]){
                if($y>=-3 && $y<10 && abs($x)<=8 && abs($z)<=8 && in_array($kind,['l','r','m'],true)){
                    $actual["$x:$y:$z:$kind"]=true;
                }
            }
            if(!$actual){ continue; }
            $seed=FeatureSeeds::rule($data['world_seed'],$chunk['cx'],$chunk['cz'],"vtseed:{$name}_rule");
            $shape=MangroveFeatureGenerator::generateWithRandom(new FeatureRandom($seed,$offset),$name==='tall_mangrove')??[];
            $expected=[];
            foreach($shape as [$x,$y,$z,$kind]){
                --$y; // The grid's tree starts one block below the capture origin.
                if(abs($x)<=8 && abs($z)<=8 && $y>=-3 && $y<10 && in_array($kind,['l','r','m'],true)){
                    $expected["$x:$y:$z:$kind"]=true;
                }
            }
            $same=count(array_intersect_key($actual,$expected));
            $sum+=$same/(count($actual)+count($expected)-$same); ++$n;
        }
        $scores[$name][$offset]=$n?$sum/$n:0;
    }
}
foreach($scores as $name=>$offsets){
    arsort($offsets); echo $name,' ',json_encode(array_slice($offsets,0,8,true)),"\n";
}
