<?php

declare(strict_types=1);

namespace VanillaTreesRuntimeProbe;

use pocketmine\block\VanillaBlocks;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;
use Throwable;

final class Probe extends PluginBase implements \pocketmine\event\Listener{
    private bool $watchGrowth=false;
    private array $growthBefore=[];
    public function onStructureGrow(\pocketmine\event\block\StructureGrowEvent $event) : void{
        if(!$this->watchGrowth){ return; }
        $world=$event->getBlock()->getPosition()->getWorld();
        foreach($event->getTransaction()->getBlocks() as [$x,$y,$z,$block]){
            $this->growthBefore[]=[$x,$y,$z,$world->getBlockAt($x,$y,$z),$block->getStateId()];
        }
    }
    protected function onEnable() : void{
        $this->getServer()->getPluginManager()->registerEvents($this,$this);
        $this->getScheduler()->scheduleDelayedTask(new ClosureTask(function() : void{
            $results = [];
            try{
                $plugin = $this->getServer()->getPluginManager()->getPlugin('VanillaTrees');
                $grower = $plugin->getTreeGrower();
                $world = $this->getServer()->getWorldManager()->getDefaultWorld();
                if($world === null){ throw new \RuntimeException('Default world unavailable'); }
                $spawn = $world->getSpawnLocation();
                $x = (($spawn->getFloorX() >> 4) << 4) + 8;
                $z = (($spawn->getFloorZ() >> 4) << 4) + 8;
                $y = 250;
                for($cx = ($x >> 4) - 1; $cx <= ($x >> 4) + 1; ++$cx){
                    for($cz = ($z >> 4) - 1; $cz <= ($z >> 4) + 1; ++$cz){
                        if($world->loadChunk($cx, $cz) === null){ throw new \RuntimeException("Missing chunk $cx:$cz"); }
                    }
                }
                // Mangrove roots inspect the surrounding terrain, so provide a complete test surface.
                $pad = [];
                for($dx = -12; $dx <= 12; ++$dx) for($dz = -12; $dz <= 12; ++$dz){
                    for($dy = -16; $dy <= 5; ++$dy){
                        $bx = $x+$dx; $by = $y+$dy; $bz = $z+$dz;
                        $pad[] = [$bx,$by,$bz,$world->getBlockAt($bx,$by,$bz)];
                        $world->setBlockAt($bx,$by,$bz,$dy < 0 ? VanillaBlocks::DIRT() : VanillaBlocks::AIR(),false);
                    }
                }
                $cases = [['oak',1],['spruce',1],['spruce',2],['birch',1],['jungle',1],['jungle',2],
                    ['acacia',1],['dark_oak',2],['cherry',1],['pale_oak',2],['poplar',1],['mangrove',1],
                    ['azalea',1],['flowering_azalea',1],['feature_cherry',1],['feature_pale_oak',2],
                    ['feature_birch',1],['feature_spruce',1],['feature_jungle',1],['feature_oak',1],
                    ['feature_mangrove',1],['feature_pine',1],['feature_acacia',1],['feature_azalea',1],
                    ['feature_poplar_red',1],['feature_poplar_orange',1],['feature_poplar_yellow',1],['feature_fancy_oak',1],
                    ['mega_jungle',2],['mega_spruce',2],['mega_pine',2],
                    ['legacy_oak',1],['legacy_oak_vines',1],['legacy_fancy_oak',1],['legacy_birch',1],
                    ['legacy_super_birch',1],['legacy_spruce',1],['legacy_spruce_vines',1],['legacy_pine',1],
                    ['legacy_jungle',1],['legacy_mega_jungle',2],['legacy_jungle_bush',1],
                    ['world_super_birch',1],['world_jungle_bush',1],['world_tall_mangrove',1],['world_swamp_oak',1]];
                foreach($cases as [$species,$width]){
                    for($dx = 0; $dx < 2; ++$dx) for($dz = 0; $dz < 2; ++$dz){
                        $world->setBlockAt($x+$dx,$y-1,$z+$dz,VanillaBlocks::DIRT(), false);
                        $world->setBlockAt($x+$dx,$y,$z+$dz,VanillaBlocks::AIR(), false);
                    }
                    try{
                        if($species === 'flowering_azalea'){
                            $world->setBlockAt($x,$y,$z,VanillaBlocks::FLOWERING_AZALEA(), false);
                            $tx = $grower->generate($world->getBlockAt($x,$y,$z), $species, 123);
                        }elseif(str_starts_with($species, 'world_')){
                            $tx = $grower->generateWorldFeatureAt($world,$x,$y,$z,substr($species,6),'runtime-probe');
                        }elseif(str_starts_with($species, 'legacy_')){
                            $random = new \VanillaTrees\FeatureRandom(123,1);
                            $tx = $grower->generateLegacyForestTree($world,$x,$y,$z,substr($species,7),$random);
                        }elseif($species === 'feature_fancy_oak'){
                            $tx = $grower->generateFancyOakFromFeatureSeed($world,$x,$y,$z,123,1);
                        }elseif($species === 'feature_cherry'){
                            $tx = $grower->generateCherryFromFeatureSeed($world,$x,$y,$z,123,1);
                        }elseif($species === 'feature_pale_oak'){
                            $tx = $grower->generatePaleOakFromFeatureSeed($world,$x,$y,$z,123,1);
                        }elseif($species === 'feature_mangrove'){
                            $tx = $grower->generateMangroveFromFeatureSeed($world,$x,$y,$z,0,false);
                        }elseif($species === 'feature_pine'){
                            $tx = $grower->generatePineFromFeatureSeed($world,$x,$y,$z,123,1);
                        }elseif($species === 'feature_acacia'){
                            $tx = $grower->generateAcaciaFromFeatureSeed($world,$x,$y,$z,123,1);
                        }elseif($species === 'feature_azalea'){
                            $tx = $grower->generateAzaleaFromFeatureSeed($world,$x,$y,$z,123,1);
                        }elseif(str_starts_with($species, 'feature_poplar_')){
                            $color = match($species){'feature_poplar_red'=>'c','feature_poplar_orange'=>'o',default=>'y'};
                            $tx = $grower->generatePoplarFromFeatureSeed($world,$x,$y,$z,123,$color,1);
                        }elseif(str_starts_with($species, 'mega_')){
                            $tx = $grower->generateMegaFromFeatureSeed($world,$x,$y,$z,
                                $species === 'mega_jungle' ? 'jungle' : 'spruce',123,1,$species === 'mega_pine');
                        }elseif(str_starts_with($species, 'feature_')){
                            $tx = $grower->generateSimpleFromFeatureSeed($world,$x,$y,$z,substr($species,8),123,1);
                        }else{
                            $tx = $grower->generateAt($world,$x,$y,$z,$species,$width);
                        }
                        if($tx === null){ throw new \RuntimeException('No transaction'); }
                        $blocks = iterator_to_array($tx->getBlocks(), false);
                        $original = [];
                        foreach($blocks as [$bx,$by,$bz]){ $original[] = $world->getBlockAt($bx,$by,$bz); }
                        $ok = count($blocks) > 0 && $tx->apply();
                        $mismatches = 0;
                        foreach($blocks as [$bx,$by,$bz,$expected]){
                            if($world->getBlockAt($bx,$by,$bz)->getStateId() !== $expected->getStateId()){ ++$mismatches; }
                        }
                        $results[$species . ':' . $width] = ['applied'=>$ok,'blocks'=>count($blocks),'readback_mismatches'=>$mismatches];
                        foreach($blocks as $i => [$bx,$by,$bz]){ $world->setBlockAt($bx,$by,$bz,$original[$i],false); }
                    }catch(Throwable $e){
                        $results[$species . ':' . $width] = ['error'=>$e->getMessage()];
                    }
                }
                $cocoaOriginal=[];
                try{
                    $log=\pocketmine\item\StringToItemParser::getInstance()->parse('jungle_log')?->getBlock();
                    if($log===null){ throw new \RuntimeException('Missing jungle log'); }
                    for($dy=0;$dy<6;++$dy){
                        $cocoaOriginal[]=[$x,$y+$dy,$z,$world->getBlockAt($x,$y+$dy,$z)];
                        $world->setBlockAt($x,$y+$dy,$z,clone $log,false);
                    }
                    $tx=\VanillaTrees\LegacyCocoaFeature::transaction($world,$x,$y+6,$z,new \VanillaTrees\FeatureRandom(0));
                    $blocks=iterator_to_array($tx->getBlocks(),false);
                    foreach($blocks as [$bx,$by,$bz]){ $cocoaOriginal[]=[$bx,$by,$bz,$world->getBlockAt($bx,$by,$bz)]; }
                    $applied=$tx->apply(); $mismatches=0;
                    foreach($blocks as [$bx,$by,$bz,$expected]){
                        if($world->getBlockAt($bx,$by,$bz)->getStateId()!==$expected->getStateId()){ ++$mismatches; }
                    }
                    $results['legacy_cocoa']=['applied'=>$applied,'blocks'=>count($blocks),'readback_mismatches'=>$mismatches];
                    if(!$applied || !$blocks || $mismatches){ throw new \RuntimeException('Cocoa readback failed'); }
                }finally{
                    foreach(array_reverse($cocoaOriginal) as [$bx,$by,$bz,$old]){ $world->setBlockAt($bx,$by,$bz,$old,false); }
                }
                // Force a flower nearby and search a bounded set of independent seeds.
                $flower=\pocketmine\item\StringToItemParser::getInstance()->parse('dandelion')?->getBlock();
                if($flower === null){ throw new \RuntimeException('Missing dandelion'); }
                $world->setBlockAt($x-2,$y,$z,$flower,false);
                $oak=\pocketmine\item\StringToItemParser::getInstance()->parse('oak_sapling')->getBlock();
                $world->setBlockAt($x,$y,$z,$oak,false);
                $nestResult=null;
                for($seed=0;$seed<512 && $nestResult===null;++$seed){
                    $tx=$grower->generate($world->getBlockAt($x,$y,$z),'oak',$seed);
                    if($tx===null){ continue; }
                    $blocks=iterator_to_array($tx->getBlocks(),false);
                    foreach($blocks as [$nx,$ny,$nz,$block]){
                        $state=\pocketmine\world\format\io\GlobalBlockStateHandlers::getSerializer()->serialize($block->getStateId());
                        if($state->getName()!=='minecraft:bee_nest'){ continue; }
                        $original=[];
                        foreach($blocks as [$bx,$by,$bz]){ $original[]=[$bx,$by,$bz,$world->getBlockAt($bx,$by,$bz)]; }
                        $applied=$tx->apply();
                        $actual=$world->getBlockAt($nx,$ny,$nz);
                        $tile=$world->getTileAt($nx,$ny,$nz);
                        $nestResult=['seed'=>$seed,'applied'=>$applied,'state_matches'=>$actual->getStateId()===$block->getStateId(),
                            'tile'=>$tile instanceof \VanillaTrees\BeeNestTile,'save_id'=>$tile?->saveNBT()->getString('id')];
                        foreach($original as [$bx,$by,$bz,$old]){ $world->setBlockAt($bx,$by,$bz,$old,false); }
                        break;
                    }
                }
                $world->setBlockAt($x-2,$y,$z,VanillaBlocks::AIR(),false);
                $world->setBlockAt($x,$y,$z,VanillaBlocks::AIR(),false);
                if($nestResult===null || !$nestResult['applied'] || !$nestResult['state_matches'] || !$nestResult['tile']){
                    throw new \RuntimeException('Bee nest placement or tile readback failed: '.json_encode($nestResult));
                }
                $results['bee_nest:sapling']=$nestResult;
                // Check the Bedrock flower-search plane separately from the nest roll.
                $flowerSearch=new \ReflectionMethod(\VanillaTrees\BeeNestDecoration::class,'flowerNearby');
                $flowerArea=[];
                $fx=$x+8; $fz=$z+8;
                try{
                    for($dx=-2;$dx<=2;++$dx) for($dz=-2;$dz<=2;++$dz) for($dy=-2;$dy<=2;++$dy){
                        $bx=$fx+$dx; $by=$y+$dy; $bz=$fz+$dz;
                        $flowerArea[]=[$bx,$by,$bz,$world->getBlockAt($bx,$by,$bz)];
                        $world->setBlockAt($bx,$by,$bz,VanillaBlocks::AIR(),false);
                    }
                    foreach([-2,-1,0,1,2] as $dy){
                        $world->setBlockAt($fx+2,$y+$dy,$fz+2,$flower,false);
                        $found=$flowerSearch->invoke(null,$world,$fx,$y,$fz);
                        $results["bee_flower_height:$dy"]=['found'=>$found,'expected'=>$dy===0];
                        $world->setBlockAt($fx+2,$y+$dy,$fz+2,VanillaBlocks::AIR(),false);
                        if($found!==($dy===0)){ throw new \RuntimeException("Incorrect flower height $dy"); }
                    }
                    $world->setBlockAt($fx+2,$y,$fz+2,VanillaBlocks::FLOWERING_AZALEA(),false);
                    $found=$flowerSearch->invoke(null,$world,$fx,$y,$fz);
                    $results['bee_flower_azalea']=['found'=>$found,'expected'=>false];
                    if($found){ throw new \RuntimeException('Flowering azalea incorrectly counted'); }
                }finally{
                    foreach(array_reverse($flowerArea) as [$bx,$by,$bz,$old]){
                        $world->setBlockAt($bx,$by,$bz,$old,false);
                    }
                }
                foreach(['mud', 'water', 'obstruction'] as $case){
                    $original = [];
                    $set = static function(int $bx, int $by, int $bz, $block) use ($world, &$original) : void{
                        $key = "$bx:$by:$bz";
                        if(!isset($original[$key])){ $original[$key] = [$bx,$by,$bz,$world->getBlockAt($bx,$by,$bz)]; }
                        $world->setBlockAt($bx,$by,$bz,$block,false);
                    };
                    try{
                        for($dx = -10; $dx <= 10; ++$dx) for($dz = -10; $dz <= 10; ++$dz){
                            $set($x+$dx,$y-1,$z+$dz,VanillaBlocks::MUD());
                            for($dy = 0; $dy <= 3; ++$dy){
                                $set($x+$dx,$y+$dy,$z+$dz,$case === 'water' ? VanillaBlocks::WATER() : VanillaBlocks::AIR());
                            }
                        }
                        if($case === 'obstruction'){ $set($x+1,$y+2,$z,VanillaBlocks::STONE()); }
                        $tx = $grower->generateMangroveFromFeatureSeed($world,$x,$y,$z,0,false);
                        $mismatches = $rootsInMud = $woodInWater = 0;
                        $blocks = $tx === null ? [] : iterator_to_array($tx->getBlocks(),false);
                        foreach($blocks as [$bx,$by,$bz,$block]){
                            if($block->getTypeId() === VanillaBlocks::MUDDY_MANGROVE_ROOTS()->getTypeId()){ ++$rootsInMud; }
                            if($block->getTypeId() === VanillaBlocks::MANGROVE_LOG()->getTypeId() &&
                                $world->getBlockAt($bx,$by,$bz)->getTypeId() === VanillaBlocks::WATER()->getTypeId()){ ++$woodInWater; }
                            $key = "$bx:$by:$bz";
                            if(!isset($original[$key])){ $original[$key] = [$bx,$by,$bz,$world->getBlockAt($bx,$by,$bz)]; }
                        }
                        $applied = $tx !== null && $tx->apply();
                        foreach($blocks as [$bx,$by,$bz,$expected]){
                            if($world->getBlockAt($bx,$by,$bz)->getStateId() !== $expected->getStateId()){ ++$mismatches; }
                        }
                        $results["mangrove_terrain:$case"] = ['placed'=>$applied,'blocks'=>count($blocks),
                            'muddy_roots'=>$rootsInMud,'wood_in_water'=>$woodInWater,'readback_mismatches'=>$mismatches];
                    }catch(Throwable $e){ $results["mangrove_terrain:$case"] = ['error'=>$e->getMessage()]; }
                    finally{
                        foreach($original as [$bx,$by,$bz,$block]){ $world->setBlockAt($bx,$by,$bz,$block,false); }
                    }
                }
                foreach(['cherry_clearance','jungle_clay','mega_jungle_clay','oak_clay','oak_moss'] as $case){
                    $original = [];
                    try{
                        $soil = VanillaBlocks::CLAY();
                        if($case === 'oak_moss'){
                            $state = \pocketmine\world\format\io\GlobalBlockStateHandlers::getDeserializer()->deserialize(
                                \pocketmine\data\bedrock\block\BlockStateData::current('minecraft:moss_block', []));
                            $soil = \pocketmine\block\RuntimeBlockStateRegistry::getInstance()->fromStateId($state);
                        }
                        $changes = $case === 'cherry_clearance' ? [[$x+1,$y+2,$z,VanillaBlocks::STONE()]] :
                            [[$x,$y-1,$z,$soil]];
                        foreach($changes as [$bx,$by,$bz,$block]){
                            $original[] = [$bx,$by,$bz,$world->getBlockAt($bx,$by,$bz)];
                            $world->setBlockAt($bx,$by,$bz,$block,false);
                        }
                        $tx = match($case){
                            'cherry_clearance' => $grower->generateCherryFromFeatureSeed($world,$x,$y,$z,123,1),
                            'jungle_clay' => $grower->generateSimpleFromFeatureSeed($world,$x,$y,$z,'jungle',123),
                            'mega_jungle_clay' => $grower->generateMegaFromFeatureSeed($world,$x,$y,$z,'jungle',123),
                            'oak_moss' => $grower->generateSimpleFromFeatureSeed($world,$x,$y,$z,'oak',123),
                            'oak_clay' => $grower->generateSimpleFromFeatureSeed($world,$x,$y,$z,'oak',123)
                        };
                        $blocks = $tx === null ? [] : iterator_to_array($tx->getBlocks(),false);
                        foreach($blocks as [$bx,$by,$bz]){ $original[] = [$bx,$by,$bz,$world->getBlockAt($bx,$by,$bz)]; }
                        $applied = $tx !== null && $tx->apply(); $mismatches = 0;
                        foreach($blocks as [$bx,$by,$bz,$expected]){
                            if($world->getBlockAt($bx,$by,$bz)->getStateId() !== $expected->getStateId()){ ++$mismatches; }
                        }
                        $results["feature_clearance:$case"] = ['placed'=>$applied,'blocks'=>count($blocks),
                            'readback_mismatches'=>$mismatches];
                    }catch(Throwable $e){ $results["feature_clearance:$case"] = ['error'=>$e->getMessage()]; }
                    finally{ foreach(array_reverse($original) as [$bx,$by,$bz,$block]){ $world->setBlockAt($bx,$by,$bz,$block,false); } }
                }
                // Exercise the same sapling path used by natural ticks and bone meal.
                $saplingCases=[['oak',1],['spruce',1],['spruce',2],['birch',1],['jungle',1],['jungle',2],
                    ['acacia',1],['dark_oak',2],['cherry',1],['pale_oak',2],['poplar',1],['mangrove',1],
                    ['azalea',1],['flowering_azalea',1]];
                $parser=\pocketmine\item\StringToItemParser::getInstance();
                foreach($saplingCases as [$species,$width]){
                    $name=in_array($species,['azalea','flowering_azalea'],true)?$species:
                        ($species==='mangrove'?'mangrove_propagule':$species.'_sapling');
                    $plant=$parser->parse($name)?->getBlock();
                    if(!$plant instanceof \VanillaTrees\TreeSapling){ throw new \RuntimeException("Missing $name"); }
                    $success=$failed=$blocksRead=$mismatches=0;
                    for($dx=0;$dx<$width;++$dx) for($dz=0;$dz<$width;++$dz){
                        $world->setBlockAt($x+$dx,$y-1,$z+$dz,VanillaBlocks::DIRT(),false);
                    }
                    for($seed=0;$seed<128;++$seed){
                        for($dx=0;$dx<$width;++$dx) for($dz=0;$dz<$width;++$dz){
                            $world->setBlockAt($x+$dx,$y,$z+$dz,clone $plant,false);
                        }
                        $tx=$grower->generate($world->getBlockAt($x,$y,$z),$species,$seed);
                        if($tx===null){ ++$failed; continue; }
                        $blocks=iterator_to_array($tx->getBlocks(),false); $old=[];
                        foreach($blocks as [$bx,$by,$bz]){ $old[]=[$bx,$by,$bz,$world->getBlockAt($bx,$by,$bz)]; }
                        if(!$tx->apply()){ throw new \RuntimeException("Sapling transaction failed for $species"); }
                        ++$success;
                        foreach($blocks as [$bx,$by,$bz,$expected]){
                            ++$blocksRead;
                            if($world->getBlockAt($bx,$by,$bz)->getStateId()!==$expected->getStateId()){ ++$mismatches; }
                        }
                        foreach($old as [$bx,$by,$bz,$block]){ $world->setBlockAt($bx,$by,$bz,$block,false); }
                    }
                    for($dx=0;$dx<$width;++$dx) for($dz=0;$dz<$width;++$dz){
                        $world->setBlockAt($x+$dx,$y,$z+$dz,VanillaBlocks::AIR(),false);
                    }
                    $results["sapling:$species:$width"]=['success'=>$success,'failed_attempts'=>$failed,
                        'blocks_read'=>$blocksRead,'readback_mismatches'=>$mismatches];
                    if($success===0 || $mismatches!==0){ throw new \RuntimeException("Sapling readback failed for $species"); }
                }
                // Read the ground blocks back after growing on grass and coarse dirt.
                foreach($saplingCases as [$species,$width]){
                    $name=in_array($species,['azalea','flowering_azalea'],true)?$species:
                        ($species==='mangrove'?'mangrove_propagule':$species.'_sapling');
                    $plant=$parser->parse($name)->getBlock();
                    foreach(['grass','coarse','other_stone'] as $soilCase){
                        $old=[];
                        try{
                            for($dx=0;$dx<$width;++$dx) for($dz=0;$dz<$width;++$dz){
                                $soil=$soilCase==='coarse' ? VanillaBlocks::DIRT()->setDirtType(\pocketmine\block\utils\DirtType::COARSE) : VanillaBlocks::GRASS();
                                if($soilCase==='other_stone' && ($dx!==0 || $dz!==0)){ $soil=VanillaBlocks::STONE(); }
                                foreach([[$x+$dx,$y-1,$z+$dz,$soil],[$x+$dx,$y,$z+$dz,clone $plant]] as [$bx,$by,$bz,$block]){
                                    $old[]=[$bx,$by,$bz,$world->getBlockAt($bx,$by,$bz)];
                                    $world->setBlockAt($bx,$by,$bz,$block,false);
                                }
                            }
                            $tx=null;
                            for($seed=0;$seed<64 && $tx===null;++$seed){ $tx=$grower->generate($world->getBlockAt($x,$y,$z),$species,$seed); }
                            if($tx===null){ throw new \RuntimeException('No growth'); }
                            $blocks=iterator_to_array($tx->getBlocks(),false);
                            foreach($blocks as [$bx,$by,$bz]){ $old[]=[$bx,$by,$bz,$world->getBlockAt($bx,$by,$bz)]; }
                            $applied=$tx->apply(); $mismatches=0; $ground=[];
                            foreach($blocks as [$bx,$by,$bz,$expected]){
                                if($world->getBlockAt($bx,$by,$bz)->getStateId()!==$expected->getStateId()){ ++$mismatches; }
                            }
                            for($dx=0;$dx<$width;++$dx) for($dz=0;$dz<$width;++$dz){
                                $block=$world->getBlockAt($x+$dx,$y-1,$z+$dz);
                                $ground[]=\pocketmine\world\format\io\GlobalBlockStateHandlers::getSerializer()->serialize($block->getStateId())->getName().
                                    ($block instanceof \pocketmine\block\Dirt ? ':'.$block->getDirtType()->name : '');
                            }
                            $results["ground:$species:$width:$soilCase"]=['applied'=>$applied,'ground'=>$ground,'readback_mismatches'=>$mismatches];
                        }catch(Throwable $e){ $results["ground:$species:$width:$soilCase"]=['error'=>$e->getMessage()]; }
                        finally{ foreach(array_reverse($old) as [$bx,$by,$bz,$block]){ $world->setBlockAt($bx,$by,$bz,$block,false); } }
                    }
                }
                // Azalea can grow through clay and water, and can replace water with foliage or wood.
                foreach(['azalea','flowering_azalea'] as $species){
                    foreach(['clay'=>VanillaBlocks::CLAY(),'water'=>VanillaBlocks::WATER(),'stone'=>VanillaBlocks::STONE()] as $case=>$obstacle){
                        $old=[];
                        $set=static function(int $bx,int $by,int $bz,$block) use($world,&$old) : void{
                            $key="$bx:$by:$bz";
                            if(!isset($old[$key])){ $old[$key]=[$bx,$by,$bz,$world->getBlockAt($bx,$by,$bz)]; }
                            $world->setBlockAt($bx,$by,$bz,$block,false);
                        };
                        try{
                            $set($x,$y-1,$z,VanillaBlocks::DIRT());
                            $set($x,$y,$z,$parser->parse($species)->getBlock());
                            $set($x+1,$y+2,$z,$obstacle);
                            $tx=$grower->generate($world->getBlockAt($x,$y,$z),$species,123);
                            if(($tx!==null)!==($case!=='stone')){ throw new \RuntimeException("Unexpected $species $case clearance"); }
                            $blocks=$tx===null?[]:iterator_to_array($tx->getBlocks(),false);
                            foreach($blocks as [$bx,$by,$bz]){
                                $key="$bx:$by:$bz";
                                if(!isset($old[$key])){ $old[$key]=[$bx,$by,$bz,$world->getBlockAt($bx,$by,$bz)]; }
                            }
                            $applied=$tx!==null && $tx->apply(); $mismatches=0;
                            foreach($blocks as [$bx,$by,$bz,$expected]){
                                if($world->getBlockAt($bx,$by,$bz)->getStateId()!==$expected->getStateId()){ ++$mismatches; }
                            }
                            $results["azalea_terrain:$species:$case"]=['placed'=>$applied,'blocks'=>count($blocks),'readback_mismatches'=>$mismatches];
                        }finally{ foreach(array_reverse($old) as [$bx,$by,$bz,$block]){ $world->setBlockAt($bx,$by,$bz,$block,false); } }
                    }
                }
                // Match the BDS obstruction probe, including neighboring plants.
                foreach($saplingCases as [$species,$width]){
                    $name=in_array($species,['azalea','flowering_azalea'],true)?$species:
                        ($species==='mangrove'?'mangrove_propagule':$species.'_sapling');
                    $plant=$parser->parse($name)->getBlock();
                    foreach(['none','center_stone','side_stone','center_dirt','side_dirt','side_grass','side_clay',
                        'same','other','log','leaves','far_stone'] as $case){
                        $old=[];
                        $set=static function(int $bx,int $by,int $bz,$block) use($world,&$old) : void{
                            $key="$bx:$by:$bz";
                            if(!isset($old[$key])){ $old[$key]=[$bx,$by,$bz,$world->getBlockAt($bx,$by,$bz)]; }
                            $world->setBlockAt($bx,$by,$bz,$block,false);
                        };
                        try{
                            for($dx=0;$dx<$width;++$dx) for($dz=0;$dz<$width;++$dz){
                                $set($x+$dx,$y-1,$z+$dz,VanillaBlocks::DIRT());
                                $set($x+$dx,$y,$z+$dz,clone $plant);
                            }
                            switch($case){
                                case 'center_stone': $set($x,$y+2,$z,VanillaBlocks::STONE()); break;
                                case 'side_stone': $set($x+$width,$y+2,$z,VanillaBlocks::STONE()); break;
                                case 'center_dirt': $set($x,$y+2,$z,VanillaBlocks::DIRT()); break;
                                case 'side_dirt': $set($x+$width,$y+2,$z,VanillaBlocks::DIRT()); break;
                                case 'side_grass': $set($x+$width,$y+2,$z,VanillaBlocks::GRASS()); break;
                                case 'side_clay': $set($x+$width,$y+2,$z,VanillaBlocks::CLAY()); break;
                                case 'same': $set($x+$width,$y,$z,clone $plant); break;
                                case 'other':
                                    $other=$parser->parse(($species==='birch'?'oak':'birch').'_sapling')->getBlock();
                                    $set($x+$width,$y,$z,$other); break;
                                case 'log': $set($x+$width,$y,$z,VanillaBlocks::OAK_LOG()); break;
                                case 'leaves': $set($x+$width,$y,$z,VanillaBlocks::OAK_LEAVES()); break;
                                case 'far_stone': $set($x+$width+2,$y+2,$z,VanillaBlocks::STONE()); break;
                            }
                            $grown=0;
                            for($seed=60000;$seed<60032;++$seed){
                                if($grower->generate($world->getBlockAt($x,$y,$z),$species,$seed)!==null){ ++$grown; }
                            }
                            $results["behavior:$species:$width:$case"]=['total'=>32,'grown'=>$grown];
                        }finally{
                            foreach(array_reverse($old) as [$bx,$by,$bz,$block]){ $world->setBlockAt($bx,$by,$bz,$block,false); }
                        }
                    }
                }
                foreach(['dark_oak','pale_oak'] as $species){
                    $plant=$parser->parse($species.'_sapling')->getBlock();
                    $world->setBlockAt($x,$y,$z,clone $plant,false);
                    $singleReady=false; $consumed=0;
                    for($i=0;$i<64;++$i){
                        $meal=\pocketmine\item\VanillaItems::BONE_MEAL()->setCount(2);
                        $block=$world->getBlockAt($x,$y,$z);
                        $used=$block->onInteract($meal,\pocketmine\math\Facing::UP,\pocketmine\math\Vector3::zero());
                        $consumed+=(int)($used && $meal->getCount()===1);
                        $singleReady=$singleReady || $world->getBlockAt($x,$y,$z)->isReady();
                    }
                    $world->setBlockAt($x,$y+2,$z,VanillaBlocks::STONE(),false);
                    for($dx=0;$dx<2;++$dx) for($dz=0;$dz<2;++$dz){
                        $world->setBlockAt($x+$dx,$y,$z+$dz,clone $plant,false);
                    }
                    $groupReady=false;
                    for($i=0;$i<64;++$i){
                        $meal=\pocketmine\item\VanillaItems::BONE_MEAL();
                        $world->getBlockAt($x,$y,$z)->onInteract($meal,\pocketmine\math\Facing::UP,\pocketmine\math\Vector3::zero());
                        $groupReady=$groupReady || $world->getBlockAt($x,$y,$z)->isReady();
                    }
                    $results["meal_group:$species"]=['single_ready'=>$singleReady,'single_consumed'=>$consumed,'group_ready'=>$groupReady];
                    if($singleReady || $consumed!==64 || !$groupReady){ throw new \RuntimeException("Invalid $species meal stages"); }
                    for($dx=0;$dx<2;++$dx) for($dz=0;$dz<2;++$dz){ $world->setBlockAt($x+$dx,$y,$z+$dz,VanillaBlocks::AIR(),false); }
                    $world->setBlockAt($x,$y+2,$z,VanillaBlocks::AIR(),false);
                }
                // Compare the actual sapling transaction with the selected feature on flat ground.
                $classify=static function(\pocketmine\block\Block $block) : ?string{
                    if($block->getTypeId()===\pocketmine\block\BlockTypeIds::AIR || $block instanceof \VanillaTrees\BeeNest){ return null; }
                    try{ $id=\pocketmine\world\format\io\GlobalBlockStateHandlers::getSerializer()->serialize($block->getStateId())->getName(); }
                    catch(Throwable){ return null; }
                    $id=str_replace('minecraft:','',$id);
                    if(str_ends_with($id,'_log') || str_ends_with($id,'_wood')){ return 'l'; }
                    if(str_ends_with($id,'_leaves') || $id==='azalea_leaves_flowered'){ return 'f'; }
                    return match($id){
                        'mangrove_roots'=>'r','muddy_mangrove_roots'=>'m','dirt_with_roots'=>'d',
                        'hanging_roots'=>'h','vine'=>'v','pink_petals'=>'p','moss_carpet'=>'g',
                        'mangrove_propagule'=>'s','shelf_mushroom'=>'S',default=>null
                    };
                };
                foreach($saplingCases as [$species,$width]){
                    $name=in_array($species,['azalea','flowering_azalea'],true)?$species:
                        ($species==='mangrove'?'mangrove_propagule':$species.'_sapling');
                    $plant=$parser->parse($name)->getBlock();
                    $world->setBlockAt($x,$y,$z,VanillaBlocks::AIR(),false);
                    for($dx=0;$dx<$width;++$dx) for($dz=0;$dz<$width;++$dz){
                        $world->setBlockAt($x+$dx,$y,$z+$dz,clone $plant,false);
                    }
                    $missing=0;$extra=0;$nullMismatch=0;$readback=0;$samples=0;$examples=[];
                    for($seed=71000;$seed<71032;++$seed){
                        if($species==='mangrove'){
                            $r=new \VanillaTrees\FeatureRandom($seed);
                            $tall=$r->between(0,99)<85;
                            $terrain=static fn(int $dx,int $dy,int $dz) : string =>
                                $dy<0?'soil':($dx===0 && $dy===0 && $dz===0?'free':'air');
                            $shape=\VanillaTrees\MangroveFeatureGenerator::generateWithRandom($r,$tall,$terrain)??[];
                        }else{
                            $shape=\VanillaTrees\SaplingFeatureSelector::generate($species,$width,$seed,$y,
                                static fn(int $dx,int $dy,int $dz) : bool => $dy>=0);
                        }
                        $expected=[];
                        foreach($shape as [$dx,$dy,$dz,$kind]){
                            if($dy<0){ continue; }
                            $kind=in_array($kind,['f','a','b','c','o','y'],true)?'f':$kind;
                            $expected["$dx:$dy:$dz"]=$kind;
                        }
                        $tx=$grower->generate($world->getBlockAt($x,$y,$z),$species,$seed);
                        if(($tx===null)!==(!$shape)){ ++$nullMismatch; }
                        if($tx===null){ continue; }
                        ++$samples;$actual=[];$old=[];
                        $blocks=iterator_to_array($tx->getBlocks(),false);
                        foreach($blocks as [$bx,$by,$bz,$block]){
                            if($seed===71000){ $old[]=[$bx,$by,$bz,$world->getBlockAt($bx,$by,$bz)]; }
                            if($by<$y || ($kind=$classify($block))===null){ continue; }
                            $actual[($bx-$x).':'.($by-$y).':'.($bz-$z)]=$kind;
                        }
                        $m=array_diff_assoc($expected,$actual);$e=array_diff_assoc($actual,$expected);
                        $missing+=count($m);$extra+=count($e);
                        if(($m||$e) && count($examples)<2){ $examples[]=['seed'=>$seed,'missing'=>array_slice($m,0,8,true),'extra'=>array_slice($e,0,8,true)]; }
                        if($seed===71000){
                            $tx->apply();
                            foreach($blocks as [$bx,$by,$bz,$block]){
                                if($world->getBlockAt($bx,$by,$bz)->getStateId()!==$block->getStateId()){ ++$readback; }
                            }
                            foreach(array_reverse($old) as [$bx,$by,$bz,$block]){ $world->setBlockAt($bx,$by,$bz,$block,false); }
                        }
                    }
                    for($dx=0;$dx<$width;++$dx) for($dz=0;$dz<$width;++$dz){
                        $world->setBlockAt($x+$dx,$y,$z+$dz,VanillaBlocks::AIR(),false);
                    }
                    $results["sapling_transaction:$species:$width"]=['samples'=>$samples,'missing'=>$missing,
                        'extra'=>$extra,'null_mismatch'=>$nullMismatch,'readback_mismatches'=>$readback,'examples'=>$examples];
                }
                // The test pad is written without lighting updates. Supply light at
                // the exact position read by onRandomTick, then restore it.
                $lightChunk = $world->getChunk($x >> 4, $z >> 4);
                $wasLightPopulated = $lightChunk->isLightPopulated();
                $lightArray = $lightChunk->getSubChunk(($y + 1) >> 4)->getBlockLightArray();
                $oldLight = $lightArray->get($x & 15, ($y + 1) & 15, $z & 15);
                $lightArray->set($x & 15, ($y + 1) & 15, $z & 15, 15);
                $lightChunk->setLightPopulated(true);
                $results['growth_entry_light'] = $world->getFullLightAt($x, $y + 1, $z);
                // Exercise the real growth entry points with registered blocks.
                foreach($saplingCases as [$species,$width]){
                    $name=in_array($species,['azalea','flowering_azalea'],true)?$species:
                        ($species==='mangrove'?'mangrove_propagule':$species.'_sapling');
                    $plant=$parser->parse($name)->getBlock();
                    foreach(['natural','meal'] as $mode){
                        $counts=[];$mismatches=0;$grown=0;
                        for($trial=0;$trial<4;++$trial){
                            for($dx=0;$dx<2;++$dx) for($dz=0;$dz<2;++$dz){
                                $world->setBlockAt($x+$dx,$y,$z+$dz,VanillaBlocks::AIR(),false);
                            }
                            for($dx=0;$dx<$width;++$dx) for($dz=0;$dz<$width;++$dz){
                                $world->setBlockAt($x+$dx,$y,$z+$dz,clone $plant,false);
                            }
                            $this->growthBefore=[];$this->watchGrowth=true;
                            $limit=$mode==='natural'?256:64;
                            for($attempt=1;$attempt<=$limit;++$attempt){
                                $block=$world->getBlockAt($x,$y,$z);
                                if(!$block instanceof \VanillaTrees\TreeSapling){ break; }
                                if($mode==='natural'){ $block->onRandomTick(); }
                                else{ $block->onInteract(\pocketmine\item\VanillaItems::BONE_MEAL(),
                                    \pocketmine\math\Facing::UP,\pocketmine\math\Vector3::zero()); }
                                if($this->growthBefore){ break; }
                            }
                            $this->watchGrowth=false;
                            $didGrow=(bool)$this->growthBefore;
                            if($didGrow){
                                ++$grown;
                                foreach($this->growthBefore as [$bx,$by,$bz,$old,$expected]){
                                    if($world->getBlockAt($bx,$by,$bz)->getStateId()!==$expected){ ++$mismatches; }
                                }
                                foreach(array_reverse($this->growthBefore) as [$bx,$by,$bz,$old]){
                                    $world->setBlockAt($bx,$by,$bz,$old,false);
                                }
                            }
                            $counts[] = min($attempt,$limit);
                        }
                        for($dx=0;$dx<2;++$dx) for($dz=0;$dz<2;++$dz){
                            $world->setBlockAt($x+$dx,$y,$z+$dz,VanillaBlocks::AIR(),false);
                        }
                        $results["growth_entry:$species:$width:$mode"]=['grown'=>$grown,'trials'=>4,
                            'calls'=>$counts,'readback_mismatches'=>$mismatches];
                    }
                }
                $lightArray->set($x & 15, ($y + 1) & 15, $z & 15, $oldLight);
                $lightChunk->setLightPopulated($wasLightPopulated);
                // Verify random-tick registration for every custom block state in the loaded world.
                $tickSet=$world->getRandomTickedBlocks();
                foreach(\pocketmine\block\RuntimeBlockStateRegistry::getInstance()->getAllKnownStates() as $state){
                    if(!$state instanceof \VanillaTrees\TreeSapling){ continue; }
                    $key='random_tick:'.$state->species().':'.$state->getStateId();
                    $results[$key]=['expected'=>$state->ticksRandomly(),'registered'=>isset($tickSet[$state->getStateId()])];
                }
                // Test actual placement support with the same soil cases as the BDS probe.
                $soils=['grass_block','dirt','coarse_dirt','dirt_with_roots','podzol','mycelium','mud','moss_block',
                    'pale_moss_block','farmland','clay','muddy_mangrove_roots','grass_path','sand','stone','gravel',
                    'crimson_nylium','warped_nylium'];
                $parser=\pocketmine\item\StringToItemParser::getInstance();
                foreach($soils as $soil){
                    $item=$parser->parse($soil);
                    $soilBlock=match($soil){
                        'grass_block'=>VanillaBlocks::GRASS(),
                        'clay'=>VanillaBlocks::CLAY(),
                        default=>$item?->getBlock()
                    };
                    if($soilBlock===null){ $results["soil_unavailable:$soil"]=true; continue; }
                    $world->setBlockAt($x,$y-1,$z,$soilBlock,false);
                    $world->setBlockAt($x,$y,$z,VanillaBlocks::AIR(),false);
                    $ground=$world->getBlockAt($x,$y-1,$z);
                    foreach(\VanillaTrees\TreeGrower::SPECIES as $species){
                        $name=in_array($species,['azalea','flowering_azalea'],true)?$species:
                            ($species==='mangrove'?'mangrove_propagule':$species.'_sapling');
                        $plant=$parser->parse($name)->getBlock();
                        $allowed=$plant->canBePlacedAt($world->getBlockAt($x,$y,$z),
                            \pocketmine\math\Vector3::zero(),\pocketmine\math\Facing::UP,false);
                        $results["soil_place:$species:$soil"]=['allowed'=>$allowed,
                            'supports'=>\VanillaTrees\TreeGrowthRules::supports($ground,$species),
                            'type_id'=>$ground->getTypeId()];
                    }
                }
                foreach($pad as [$bx,$by,$bz,$block]){ $world->setBlockAt($bx,$by,$bz,$block,false); }
            }catch(Throwable $e){ $results['fatal'] = $e->getMessage(); }
            file_put_contents($this->getServer()->getDataPath() . 'probe-results.json', json_encode($results, JSON_PRETTY_PRINT));
            $this->getServer()->shutdown();
        }), 40);
    }
}
