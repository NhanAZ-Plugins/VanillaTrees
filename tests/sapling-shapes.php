<?php
declare(strict_types=1);
use VanillaTrees\FeatureRandom;
use VanillaTrees\MangroveFeatureGenerator;
use VanillaTrees\SaplingFeatureSelector;

$root=dirname(__DIR__);
spl_autoload_register(static function(string $class) use($root) : void{
    if(str_starts_with($class,'VanillaTrees\\')){
        require_once "$root/src/VanillaTrees/".substr($class,13).'.php';
    }
});
$species=$argv[1] ?? throw new InvalidArgumentException('Species required');
$width=(int)($argv[2] ?? 1);
$count=(int)($argv[3] ?? 128);
$salt=$argv[4] ?? 'development';
for($i=0;$i<$count;++$i){
    $seed=unpack('N',substr(hash('sha256',"$salt:$species:$width:$i",true),0,4))[1];
    if($species==='mangrove'){
        $random=new FeatureRandom($seed);
        $shape=MangroveFeatureGenerator::generateWithRandom($random,$random->between(0,99)<85);
    }else{
        $shape=SaplingFeatureSelector::generate($species,$width,$seed);
    }
    if($species==='spruce' && $width===2){
        // This fixture uses a flat soil surface at y=-1. Runtime placement
        // checks the actual terrain, allowing low foliage on slopes.
        $shape=array_values(array_filter($shape,static fn(array $cell) : bool => $cell[1]>=0));
    }
    if($shape && in_array($species,['azalea','flowering_azalea'],true)){
        $shape[]=[0,-1,0,'d','_']; // NativeTreeGenerator replaces the soil here.
    }
    echo json_encode(['seed'=>$seed,'shape'=>$shape],JSON_THROW_ON_ERROR),"\n";
}
