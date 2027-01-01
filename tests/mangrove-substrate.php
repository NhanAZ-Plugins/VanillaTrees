<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\FeatureRandom;
use VanillaTrees\MangroveFeatureGenerator;

$root=dirname(__DIR__);
require_once \VanillaTrees\ClassLoader::file('FeatureRandom');
require_once \VanillaTrees\ClassLoader::file('MangroveFeatureGenerator');
$input=$argv[1] ?? throw new InvalidArgumentException('Provide BDS substrate report');
$output=$argv[2] ?? throw new InvalidArgumentException('Provide output report');
$data=json_decode(file_get_contents($input),true,512,JSON_THROW_ON_ERROR);
$observed=[];
foreach($data['rows'] as [$event,$row]){
    if($event==='CASE'){ $observed[$row['soil'].':'.$row['depth']][]=$row; }
}
$report=[];
foreach($observed as $key=>$rows){
    [$soil,$depth]=explode(':',$key); $depth=(int)$depth;
    $terrain=static function(int $x,int $y,int $z) use($soil,$depth) : string{
        if($y>=0){ return 'air'; }
        return $soil==='mud' && $y>=-$depth ? 'mud' : 'soil';
    };
    $success=0; $total=1024;
    for($i=0;$i<$total;++$i){
        $seed=unpack('N',substr(hash('sha256',"substrate-v1:$key:$i",true),0,4))[1];
        $r=new FeatureRandom($seed); $tall=$r->between(0,99)<85;
        if(MangroveFeatureGenerator::generateWithRandom($r,$tall,$terrain)!==null){ ++$success; }
    }
    $p=$success/$total;
    $report[$key]=['bds_plots'=>count($rows),
        'bds_grown'=>count(array_filter($rows,static fn(array $r) : bool => $r['logs']>0)),
        'bds_attempts'=>array_column($rows,'attempts'),'plugin_features'=>$total,'plugin_success'=>$success,
        'plugin_success_per_feature'=>$p,'estimated_24_meals'=>1-(1-0.45*$p)**24];
    echo "$key BDS ",$report[$key]['bds_grown'],'/',count($rows)," plugin feature $success/$total\n";
}
file_put_contents($output,json_encode(['scope'=>'Flat layered terrain; BDS counts actual bone-meal growth. '
    .'Plugin probabilities are simulated conditional feature success. Meal estimate assumes independent 45% advances.',
    'results'=>$report],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n");
