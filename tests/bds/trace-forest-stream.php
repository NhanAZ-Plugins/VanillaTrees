<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use VanillaTrees\{FeatureRandom, FeatureSeeds, LegacyForestRule, SimpleTreeFeatureGenerator,
    FancyOakFeatureGenerator, PineTreeFeatureGenerator, MegaTreeFeatureGenerator};

foreach(['FeatureRandom','FeatureSeeds','LegacyForestRule','SimpleTreeFeatureGenerator',
    'FancyOakFeatureGenerator','PineTreeFeatureGenerator','MegaTreeFeatureGenerator'] as $class){
    require_once \VanillaTrees\ClassLoader::file($class);
}

/** The same provisional wrapper choices used by legacy-forest-shapes.php. */
function traceShape(string $feature, string $biome, FeatureRandom $r, int $seed, int $y) : ?array{
    $fallen = in_array($feature,['birch','super_birch','spruce','jungle'],true) ||
        ($feature === 'oak' && $biome === 'forest');
    if($fallen && $r->between(0,79) === 0){ return null; }
    if(in_array($feature,['spruce','oak'],true) && $biome !== 'flower_forest' && $r->between(0,11) === 0){ return null; }
    return match($feature){
        'oak','birch','super_birch','spruce','jungle' => SimpleTreeFeatureGenerator::generateWithRandom($feature,$r,$feature === 'jungle'),
        'fancy_oak' => FancyOakFeatureGenerator::generateWithRandom($r),
        'pine' => PineTreeFeatureGenerator::generateWithRandom($r),
        'mega_jungle' => MegaTreeFeatureGenerator::generate('jungle',$seed,$r->position(),$y),
        default => null
    };
}

function woodKey(array $shape) : string{
    $wood = [];
    foreach($shape as [$x,$y,$z,$kind]){ if($kind === 'l'){ $wood[] = "$x:$y:$z"; } }
    sort($wood, SORT_STRING);
    return implode(';',$wood);
}

/** Count predicted leaves absent from the original BDS tree-block export. */
function leafDistance(array $shape, array $anchor) : array{
    $missing=0; $conflict=0; $same=0;
    foreach($shape as [$x,$y,$z,$kind]){
        if($kind !== 'f'){ continue; }
        $value=$anchor['raw']["$x:$y:$z"] ?? null;
        if($value === $anchor['species']){ ++$same; }
        elseif($value !== null){ ++$conflict; }
        else{ ++$missing; }
    }
    return [$missing,$conflict,$same];
}

while(($line = fgets(STDIN)) !== false){
    $q = json_decode($line,true,flags: JSON_THROW_ON_ERROR);
    $biome=$q['biome']; $cx=$q['cx']; $cz=$q['cz'];
    $seed=FeatureSeeds::rule($q['world_seed'],$cx,$cz,"minecraft:{$biome}_surface_trees_feature");
    [$r,$count]=LegacyForestRule::begin($q['world_seed'],$cx,$cz,$biome);
    if($count < 2){ echo "null\n"; continue; }
    [$x,$z,$feature]=LegacyForestRule::next($r,$cx,$cz,$biome);
    $byPosition=[];
    foreach($q['anchors'] as $a){ $byPosition[$a['x'] . ':' . $a['z']]=$a; }
    $first=$byPosition["$x:$z"] ?? null;
    $species=match($feature){ 'fancy_oak'=>'oak','super_birch'=>'birch','pine'=>'spruce','mega_jungle'=>'jungle',default=>$feature };
    if(!$first || $first['species'] !== $species){ echo "null\n"; continue; }
    $start=$r->position();
    $shape=traceShape($feature,$biome,$r,$seed,$first['y']);
    $firstWood=$shape !== null && woodKey($shape) === $first['wood'];
    $firstLeaves=$firstWood ? leafDistance($shape,$first) : null;
    $matches=[];
    // Search only for the next candidate's independently observed position, species and wood.
    // Offsets are diagnostics for missing stream consumption, never placement rules.
    for($offset=$start; $offset<$start+512; ++$offset){
        $next=new FeatureRandom($seed,$offset);
        [$nx,$nz,$nf]=LegacyForestRule::next($next,$cx,$cz,$biome);
        $a=$byPosition["$nx:$nz"] ?? null;
        $ns=match($nf){ 'fancy_oak'=>'oak','super_birch'=>'birch','pine'=>'spruce','mega_jungle'=>'jungle',default=>$nf };
        if(!$a || ($nx === $x && $nz === $z) || $a['species'] !== $ns){ continue; }
        $candidate=traceShape($nf,$biome,$next,$seed,$a['y']);
        if($candidate !== null && woodKey($candidate) === $a['wood']){
            [$missing,$conflict,$same]=leafDistance($candidate,$a);
            if($missing > 2 || $same < 5){ continue; }
            $matches[]=['offset'=>$offset,'position'=>[$nx,$nz],'feature'=>$nf,
                'leaf_distance'=>[$missing,$conflict,$same]];
        }
    }
    echo json_encode(['first'=>[$x,$z,$feature],'first_wood_match'=>$firstWood,'first_leaf_distance'=>$firstLeaves,
        'after_choice'=>$start,'after_shape'=>$r->position(),'next_matches'=>$matches],JSON_THROW_ON_ERROR),"\n";
}
