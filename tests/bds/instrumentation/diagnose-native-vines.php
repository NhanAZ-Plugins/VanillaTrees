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
if($argc!==4 && !($argc===5 && $argv[4]==='--details')){ throw new InvalidArgumentException('Expected capture, report, fixed offset and optional --details'); }
$details=$argc===5;
$bytes=file_get_contents($argv[1]);
if(str_ends_with($argv[1],'.gz')){ $bytes=gzdecode($bytes); }
$data=json_decode($bytes,true,512,JSON_THROW_ON_ERROR);
$offsetArg=$argv[3];
if($offsetArg !== 'native' && !ctype_digit($offsetArg)){ throw new InvalidArgumentException('Invalid offset'); }
$generate=static function(string $name,FeatureRandom $r,int $y) : array{
    return match($name){
        'oak','birch','spruce','jungle'=>Simple::generateWithRandom($name,$r),
        'spruce2'=>Mega::generateWithRandom('spruce',$r,$y), 'jungle2'=>Mega::generateWithRandom('jungle',$r,$y),
        'dark_oak','pale_oak'=>Roofed::generateWithRandom($r),
        'azalea','flowering_azalea'=>[...Azalea::generateWithRandom($r),[0,-1,0,'d','_']],
        'cherry'=>Cherry::generateWithRandom($r), 'acacia'=>Acacia::generateWithRandom($r),
        'poplar'=>Poplar::generateWithRandom($r), 'fancy_oak'=>FancyOak::generateWithRandom($r),
        'mangrove','tall_mangrove'=>Mangrove::generateWithRandom($r,$name==='tall_mangrove')??[],
        default=>throw new InvalidArgumentException("Unknown feature $name")
    };
};
$height=static fn(array $s,int $x,int $z) : int => $s['base']+$s['stride']*(($x&1)*2+($z&1));
$map=static function(array $shape,string $metric,int $base,int $dx=0,int $dy=0,int $dz=0) : array{
    $out=[];
    foreach($shape as [$x,$y,$z,$k,$a]){
        $x+=$dx; $y+=$dy; $z+=$dz;
        if(abs($x)>13 || abs($z)>13 || $y< -8 || $y>min(40,319-$base)){ continue; }
        if($metric==='wood' && !in_array($k,['l','r','m','d','h'],true)){ continue; }
        if($metric==='canopy' && !in_array($k,['l','f','a','b','c','o','y'],true)){ continue; }
        if($metric!=='full' && in_array($k,['f','a','b','c','o','y'],true)){ $k='f'; $a='_'; }
        if($metric!=='full' && $k==='v'){ $a='_'; }
        $p="$x:$y:$z"; $value="$k:$a";
        // Logs take precedence over leaves in a union of neighboring features.
        if(!isset($out[$p]) || $k==='l'){ $out[$p]=$value; }
    }
    return $out;
};
$report=[];
foreach($data['specs'] as $spec){
    $name=$spec['name']; $shapes=[];
    $offset=$offsetArg==='native' ? (in_array($name,['mangrove','tall_mangrove'],true)?1083:4) : (int)$offsetArg;
    foreach($data['chunks'] as $c){
        for($dx=-1;$dx<=1;++$dx) for($dz=-1;$dz<=1;++$dz){
            $x=$c['cx']+$dx; $z=$c['cz']+$dz; $key="$x:$z";
            if(isset($shapes[$key])){ continue; }
            $seed=FeatureSeeds::rule($data['world_seed'],$x,$z,"vtseed:{$name}_rule");
            $shapes[$key]=$generate($name,new FeatureRandom($seed,$offset),$height($spec,$x,$z));
        }
    }
    $rows=['development'=>[],'holdout'=>[]];
    $presence=['development'=>[],'holdout'=>[]];
    $diff=['missing'=>[],'extra'=>[],'changed'=>[],'examples'=>[]];
    foreach($data['chunks'] as $i=>$c){
        $cx=$c['cx']; $cz=$c['cz']; $base=$height($spec,$cx,$cz); $target=$c['trees'][$name];
        $split=$i<32?'development':'holdout';
        $central=static fn(array $b) : bool => $b[0]===0 && $b[2]===0 && $b[1]>=0 && $b[1]<=25 && $b[3]==='l';
        $actualPresent=(bool)array_filter($target,$central);
        $predictedPresent=(bool)array_filter($shapes["$cx:$cz"],$central);
        $status=$actualPresent ? ($predictedPresent?'both_grow':'bds_only') : ($predictedPresent?'plugin_only':'both_fail');
        $presence[$split][$status]=($presence[$split][$status]??0)+1;
        // The probe places soil before the feature. Do not predict leaves or
        // vines in the soil pads, including pads of neighboring chunks.
        $soil=[];
        for($dx=-1;$dx<=1;++$dx) for($dz=-1;$dz<=1;++$dz){
            $x=$cx+$dx; $z=$cz+$dz; $dy=$height($spec,$x,$z)-$base;
            if(in_array($name,['mangrove','tall_mangrove'],true)){
                for($a=-9;$a<=9;++$a) for($b=-9;$b<=9;++$b) for($h=-3;$h<0;++$h){
                    $soil[(16*$dx+$a).':'.($dy+$h).':'.(16*$dz+$b)]=true;
                }
            }else{
                for($a=0;$a<2;++$a) for($b=0;$b<2;++$b){
                    $soil[(16*$dx+$a).':'.($dy-1).':'.(16*$dz+$b)]=true;
                }
            }
        }
        $row=[];
        foreach(['geometry','full','wood','canopy'] as $metric){
            $actual=$map($target,$metric,$base); $expected=[];
            for($dx=-1;$dx<=1;++$dx) for($dz=-1;$dz<=1;++$dz){
                $x=$cx+$dx; $z=$cz+$dz;
                $part=$map($shapes["$x:$z"],$metric,$base,16*$dx,$height($spec,$x,$z)-$base,16*$dz);
                foreach($part as $p=>$v){
                    if(isset($soil[$p]) && in_array(explode(':',$v)[0],['f','a','b','c','o','y','v','p','g','s'],true)){ continue; }
                    if(!isset($expected[$p]) || str_starts_with($v,'l:')){ $expected[$p]=$v; }
                }
            }
            if($name==='mangrove' && $metric==='geometry'){
                $missingCells=array_diff_key($actual,$expected); $locations=[]; $inSoil=0; $rawMatch=0; $above=[]; $bits=[]; $supports=[]; $targetRaw=[];
                foreach($target as [$tx,$ty,$tz,$tk,$ta]){$targetRaw["$tx:$ty:$tz"]=$ta;}
                $raw=[];
                for($dx=-1;$dx<=1;++$dx) for($dz=-1;$dz<=1;++$dz){
                    $part=$map($shapes[($cx+$dx).':'.($cz+$dz)],'geometry',$base,16*$dx,
                        $height($spec,$cx+$dx,$cz+$dz)-$base,16*$dz);
                    $raw+=$part;
                }
                foreach($missingCells as $pos=>$value){
                    if(isset($soil[$pos])){++$inSoil;}
                    $bits[(string)($targetRaw[$pos]??'?')]=($bits[(string)($targetRaw[$pos]??'?')]??0)+1;
                    [$vx,$vy,$vz]=array_map('intval',explode(':',$pos)); $distance='none';
                    for($dy=1;$dy<=12;++$dy){
                        if(($expected["$vx:".($vy+$dy).":$vz"]??null)==='v:_'){$distance=(string)$dy;break;}
                    }
                    $above[$distance]=($above[$distance]??0)+1;
                    $bit=(string)($targetRaw[$pos]??'0');
                    [$sx,$sz]=match($bit){'8'=>[1,0],'2'=>[-1,0],'1'=>[0,1],'4'=>[0,-1],default=>[0,0]};
                    $support=($vx+$sx).":$vy:".($vz+$sz);
                    $top="$vx:".($vy+1).":$vz";
                    $label=($actual[$support]??'.').'/'.($expected[$support]??'.').'/'.($actual[$top]??'.');
                    $supports[$label]=($supports[$label]??0)+1;
                    if(($raw[$pos]??null)===$value){++$rawMatch;}
                    [$mx,$my,$mz]=array_map('intval',explode(':',$pos));
                    $best=null; $bestDist=PHP_INT_MAX;
                    for($dx=-1;$dx<=1;++$dx) for($dz=-1;$dz<=1;++$dz){
                        $ry=$my-($height($spec,$cx+$dx,$cz+$dz)-$base);
                        $rx=$mx-16*$dx; $rz=$mz-16*$dz;
                        $dist=$rx*$rx+$rz*$rz+max(0,-$ry,$ry-25)**2;
                        if($dist<$bestDist){$bestDist=$dist;$best=[$dx,$dz,$rx,$ry,$rz];}
                    }
                    $locations[]=$best;
                }
                file_put_contents($argv[2].'.locations.jsonl',json_encode(['cx'=>$cx,'cz'=>$cz,
                    'missing'=>count($missingCells),'inSoil'=>$inSoil,'rawMatch'=>$rawMatch,'above'=>$above,'bits'=>$bits,'supports'=>$supports,'locations'=>$locations])."\n",FILE_APPEND);
            }
            $same=0; foreach($actual as $p=>$v){ if(($expected[$p]??null)===$v){ ++$same; } }
            $union=count($actual)+count($expected)-$same; $row[$metric]=$union?$same/$union:1;
            if($details && $metric==='geometry'){
                $missing=array_diff_key($actual,$expected); $extra=array_diff_key($expected,$actual);
                $changed=array_diff_assoc(array_intersect_key($actual,$expected),$expected);
                foreach(['missing'=>$missing,'extra'=>$extra,'changed'=>$changed] as $label=>$cells){
                    foreach($cells as $p=>$v){
                        [$x,$y,$z]=array_map('intval',explode(':',$p));
                        $key=explode(':',$v)[0].':'.$y.':'.max(abs($x),abs($z));
                        $diff[$label][$key]=($diff[$label][$key]??0)+1;
                    }
                }
                if(($missing||$extra||$changed) && count($diff['examples'])<6){
                    $diff['examples'][]=['chunk'=>[$cx,$cz],'missing'=>array_slice($missing,0,20,true),
                        'extra'=>array_slice($extra,0,20,true),'changed'=>array_slice($changed,0,20,true)];
                }
            }
        }
        $rows[$split][]=$row;
    }
    foreach($rows as $split=>$values){
        if(!$values){ continue; }
        $entry=['n'=>count($values),'presence'=>$presence[$split]];
        foreach(['geometry','full','wood','canopy'] as $metric){
            $entry[$metric]=round(array_sum(array_column($values,$metric))/count($values),5);
            $entry['exact_'.$metric]=count(array_filter($values,static fn(array $v) : bool => $v[$metric]==1));
        }
        $report[$name][$split]=$entry;
    }
    if($details){ $report[$name]['differences']=$diff; }
}
$out=['scope'=>'Direct fixed-seed comparison with the eight neighboring predicted features included. '
    . 'Overlapping placement order and other feature types are not simulated. Bounds are clipped to the captured volume.',
    'offset'=>$offsetArg,'results'=>$report];
file_put_contents($argv[2],json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n");
foreach($report as $name=>$r){ echo "$name ",json_encode($r),"\n"; }
