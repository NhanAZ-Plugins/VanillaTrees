<?php

declare(strict_types=1);

namespace VanillaTreesProbe;

use pocketmine\block\VanillaBlocks;
use pocketmine\item\StringToItemParser;
use pocketmine\item\VanillaItems;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;
use VanillaTrees\TreeSapling;

final class Main extends PluginBase{
    protected function onEnable() : void{
        $this->getScheduler()->scheduleDelayedTask(new ClosureTask(function() : void{
            try{
                $world = $this->getServer()->getWorldManager()->getDefaultWorld();
                $plugin = $this->getServer()->getPluginManager()->getPlugin('VanillaTrees');
                if($world === null || !$plugin instanceof \VanillaTrees\Main){ throw new \RuntimeException('Plugin unavailable'); }
                for($cx = 15; $cx <= 17; ++$cx){
                    for($cz = 15; $cz <= 17; ++$cz){
                        if($world->loadChunk($cx, $cz) === null){ throw new \RuntimeException('Prepare test chunks 15–17 first'); }
                    }
                }
                $grower = $plugin->getTreeGrower();
                $results = [];
                foreach(['oak','spruce','birch','jungle','acacia','dark_oak','cherry','pale_oak','poplar','mangrove','azalea','flowering_azalea'] as $species){
                    for($x = 246; $x <= 282; ++$x){
                        for($z = 246; $z <= 282; ++$z){
                            for($y = 199; $y <= 245; ++$y){
                                if($world->getBlockAt($x,$y,$z)->getTypeId() !== \pocketmine\block\BlockTypeIds::AIR){
                                    $world->setBlockAt($x,$y,$z,VanillaBlocks::AIR(), false);
                                }
                            }
                        }
                    }
                    $name = in_array($species, ['azalea','flowering_azalea'], true) ? $species :
                        ($species === 'mangrove' ? 'mangrove_propagule' : $species . '_sapling');
                    $sapling = StringToItemParser::getInstance()->parse($name)?->getBlock();
                    if(!$sapling instanceof TreeSapling || $sapling->species() !== $species){
                        throw new \RuntimeException("Missing custom sapling $name");
                    }
                    if(in_array($species, ['azalea','flowering_azalea'], true) && $sapling->ticksRandomly()){
                        throw new \RuntimeException('Azalea grows naturally');
                    }
                    $width = in_array($species, ['dark_oak','pale_oak'], true) ? 2 : 1;
                    for($dx = 0; $dx < $width; ++$dx){
                        for($dz = 0; $dz < $width; ++$dz){
                            $world->setBlockAt(264+$dx,199,264+$dz,VanillaBlocks::GRASS(), false);
                            $world->setBlockAt(264+$dx,200,264+$dz,clone $sapling, false);
                        }
                    }
                    $placed = $world->getBlockAt(264,200,264);
                    $tree = $grower->generate($placed, $species, 12345);
                    if($tree === null){ throw new \RuntimeException("Generation failed for $species"); }
                    $tree->apply();
                    if($world->getBlockAt(264,200,264) instanceof TreeSapling){ throw new \RuntimeException("Sapling remained for $species"); }
                    if(in_array($species, ['azalea','flowering_azalea'], true) &&
                        $world->getBlockAt(264,199,264)->getTypeId() !== VanillaBlocks::DIRT()->getTypeId()){
                        throw new \RuntimeException('Azalea did not replace soil');
                    }
                    $results[] = $species;
                }
                for($x = 261; $x <= 267; ++$x){
                    for($z = 261; $z <= 267; ++$z){
                        for($y = 201; $y <= 220; ++$y){ $world->setBlockAt($x,$y,$z,VanillaBlocks::AIR(), false); }
                        $world->setBlockAt($x,200,$z,VanillaBlocks::AIR(), false);
                    }
                }
                $spruce = StringToItemParser::getInstance()->parse('spruce_sapling')->getBlock();
                $world->setBlockAt(264,200,264,$spruce, false);
                $world->setBlockAt(265,202,264,VanillaBlocks::STONE(), false);
                if($grower->generate($world->getBlockAt(264,200,264),'spruce',12345) !== null){
                    throw new \RuntimeException('Spruce grew through an obstructed growth volume');
                }
                $world->setBlockAt(265,202,264,VanillaBlocks::OAK_LEAVES(), false);
                if($grower->generate($world->getBlockAt(264,200,264),'spruce',12345) === null){
                    throw new \RuntimeException('Leaves blocked spruce growth');
                }
                $world->setBlockAt(265,202,264,VanillaBlocks::STONE(), false);
                $oak = StringToItemParser::getInstance()->parse('oak_sapling')->getBlock();
                $world->setBlockAt(264,200,264,$oak, false);
                $oakGrew = $oakBlocked = false;
                for($seed = 0; $seed < 128; ++$seed){
                    $tree = $grower->generate($world->getBlockAt(264,200,264),'oak',$seed);
                    if($tree === null){ $oakBlocked = true; }else{ $oakGrew = true; }
                }
                if(!$oakGrew || !$oakBlocked){ throw new \RuntimeException('Oak branch clearance failed'); }
                $world->setBlockAt(265,202,264,VanillaBlocks::AIR(), false);
                $moss = StringToItemParser::getInstance()->parse('moss_block')?->getBlock();
                if(!$moss instanceof \VanillaTrees\MossBlock){ throw new \RuntimeException('Missing moss block'); }
                foreach(['moss_carpet','pale_moss_carpet','pale_moss_block','pale_hanging_moss','creaking_heart','shelf_mushroom','mangrove_leaves'] as $name){
                    $block = StringToItemParser::getInstance()->parse($name)?->getBlock();
                    if($block === null){ throw new \RuntimeException("Missing $name"); }
                    $handlers = \pocketmine\world\format\io\GlobalBlockStateHandlers::class;
                    $state = $handlers::getSerializer()->serialize($block->getStateId());
                    if($handlers::getDeserializer()->deserialize($state) !== $block->getStateId()){
                        throw new \RuntimeException("Block round trip failed for $name");
                    }
                    try{
                        \pocketmine\network\mcpe\convert\TypeConverter::getInstance()->getItemTranslator()->toNetworkId($block->asItem());
                    }catch(\Throwable $e){ throw new \RuntimeException("Network item $name: " . $e->getMessage(), 0, $e); }
                }
                foreach(\VanillaTrees\TreeGrower::SPECIES as $species){
                    $name = in_array($species, ['azalea','flowering_azalea'], true) ? $species :
                        ($species === 'mangrove' ? 'mangrove_propagule' : $species . '_sapling');
                    try{
                        \pocketmine\network\mcpe\convert\TypeConverter::getInstance()->getItemTranslator()
                            ->toNetworkId(StringToItemParser::getInstance()->parse($name));
                    }catch(\Throwable $e){ throw new \RuntimeException("Network item $name: " . $e->getMessage(), 0, $e); }
                }
                $converter = \pocketmine\network\mcpe\convert\TypeConverter::getInstance();
                $dictionary = $converter->getBlockTranslator()->getBlockStateDictionary();
                $serializer = \pocketmine\world\format\io\GlobalBlockStateHandlers::getSerializer();
                $checked = 0;
                foreach(\pocketmine\block\RuntimeBlockStateRegistry::getInstance()->getAllKnownStates() as $block){
                    if(!$block instanceof \VanillaTrees\PaleMossCarpet && !$block instanceof \VanillaTrees\CreakingHeart &&
                        !$block instanceof \VanillaTrees\ShelfMushroom && !$block instanceof \VanillaTrees\PaleHangingMoss){ continue; }
                    $state = $serializer->serialize($block->getStateId());
                    if($dictionary->lookupStateIdFromData($state) === null){
                        throw new \RuntimeException('Unmapped network block ' . $state->toNbt());
                    }
                    ++$checked;
                }
                if($checked < 180){ throw new \RuntimeException("Too few network states checked: $checked"); }
                for($x = 246; $x <= 282; ++$x){
                    for($z = 246; $z <= 282; ++$z){
                        for($y = 200; $y <= 245; ++$y){
                            if($world->getBlockAt($x,$y,$z)->getTypeId() !== \pocketmine\block\BlockTypeIds::AIR){
                                $world->setBlockAt($x,$y,$z,VanillaBlocks::AIR(), false);
                            }
                        }
                        $world->setBlockAt($x,199,$z,VanillaBlocks::GRASS(), false);
                    }
                }
                $leaf = StringToItemParser::getInstance()->parse('mangrove_leaves')->getBlock();
                if(!$leaf instanceof \VanillaTrees\MangroveLeaves){ throw new \RuntimeException('Missing mangrove leaf behavior'); }
                $world->setBlockAt(264,202,264,$leaf, false);
                $world->setBlockAt(264,201,264,VanillaBlocks::AIR(), false);
                $meal = VanillaItems::BONE_MEAL()->setCount(2);
                if(!$world->getBlockAt(264,202,264)->onInteract($meal, Facing::DOWN, Vector3::zero()) ||
                    !$world->getBlockAt(264,201,264) instanceof TreeSapling ||
                    !$world->getBlockAt(264,201,264)->isHanging() || $meal->getCount() !== 1){
                    throw new \RuntimeException('Mangrove bone meal did not create a hanging propagule');
                }
                $prop = $world->getBlockAt(264,201,264);
                $prop->onNearbyBlockChange();
                if(!$world->getBlockAt(264,201,264) instanceof TreeSapling ||
                    $prop->getDropsForCompatibleTool($meal) !== [] ||
                    count((clone $prop)->setStage(4)->getDropsForCompatibleTool($meal)) !== 1){
                    throw new \RuntimeException('Invalid hanging propagule support or drops');
                }
                $fertilizer = VanillaItems::BONE_MEAL()->setCount(4);
                for($stage = 1; $stage <= 4; ++$stage){
                    $current = $world->getBlockAt(264,201,264);
                    if(!$current->onInteract($fertilizer, Facing::DOWN, Vector3::zero()) ||
                        $world->getBlockAt(264,201,264)->getStage() !== $stage){
                        throw new \RuntimeException("Hanging propagule failed to reach stage $stage");
                    }
                }
                for($i = 0; $i < 100; ++$i){ $leaf->getDropsForCompatibleTool($meal); }
                $world->setBlockAt(264,201,264,VanillaBlocks::AIR(), false);
                $world->setBlockAt(264,202,264,VanillaBlocks::AIR(), false);
                $blocks = static function($tx) : array{
                    if($tx === null){ throw new \RuntimeException('World generation failed'); }
                    $out = [];
                    foreach($tx->getBlocks() as [$x,$y,$z,$block]){ $out["$x:$y:$z"] = $block->getStateId(); }
                    ksort($out);
                    return $out;
                };
                $dark = StringToItemParser::getInstance()->parse('dark_oak_sapling')->getBlock();
                for($dx = 0; $dx < 2; ++$dx){
                    for($dz = 0; $dz < 2; ++$dz){ $world->setBlockAt(264+$dx,200,264+$dz,clone $dark, false); }
                }
                $expected = null;
                for($dx = 0; $dx < 2; ++$dx){
                    for($dz = 0; $dz < 2; ++$dz){
                        $actual = $blocks($grower->generate($world->getBlockAt(264+$dx,200,264+$dz),'dark_oak',12345));
                        $expected ??= $actual;
                        if($expected !== $actual){ throw new \RuntimeException('2x2 trigger changed the tree'); }
                    }
                }
                for($dx = 0; $dx < 2; ++$dx){
                    for($dz = 0; $dz < 2; ++$dz){ $world->setBlockAt(264+$dx,200,264+$dz,VanillaBlocks::AIR(), false); }
                }
                foreach(['oak','spruce','birch','jungle','acacia','dark_oak','cherry','pale_oak','poplar','mangrove','azalea'] as $species){
                    $width = in_array($species, ['dark_oak','pale_oak'], true) ? 2 : 1;
                    $a = $blocks($grower->generateAt($world,264,200,264,$species,$width));
                    $b = $blocks($grower->generateAt($world,264,200,264,$species,$width));
                    if($a !== $b || count($a) < 2){ throw new \RuntimeException("Unstable world tree $species"); }
                }
                foreach(['oak','spruce','birch','super_birch','jungle','poplar'] as $species){
                    $a = $blocks($grower->generateFallenAt($world,264,200,264,$species));
                    $b = $blocks($grower->generateFallenAt($world,264,200,264,$species));
                    if($a !== $b || count($a) < 2){ throw new \RuntimeException("Unstable fallen tree $species"); }
                }
                foreach(['super_birch','swamp_oak','jungle_bush','tall_mangrove'] as $feature){
                    $a = $blocks($grower->generateWorldFeatureAt($world,264,200,264,$feature));
                    $b = $blocks($grower->generateWorldFeatureAt($world,264,200,264,$feature));
                    if($a !== $b || count($a) < 2){ throw new \RuntimeException("Unstable standing feature $feature"); }
                }
                foreach(['crimson_fungus'=>'crimson_nylium','warped_fungus'=>'warped_nylium',
                    'red_mushroom'=>'mycelium','brown_mushroom'=>'mycelium'] as $kind=>$soil){
                    $ground = StringToItemParser::getInstance()->parse($soil)->getBlock();
                    $world->setBlockAt(264,199,264,$ground, false);
                    $plant = StringToItemParser::getInstance()->parse($kind)?->getBlock();
                    if(!$plant instanceof \VanillaTrees\GiantFungus && !$plant instanceof \VanillaTrees\GiantMushroom){
                        throw new \RuntimeException("Missing fungal plant $kind");
                    }
                    $previous = null;
                    for($seed=0;$seed<32;++$seed){
                        $a = $blocks($grower->generateFungalAt($world,264,200,264,$kind,(string)$seed));
                        $b = $blocks($grower->generateFungalAt($world,264,200,264,$kind,(string)$seed));
                        if($a !== $b || count($a)<5){ throw new \RuntimeException("Unstable fungal shape $kind"); }
                        $previous = $a;
                    }
                    $world->setBlockAt(264,200,264,$plant, false);
                    for($attempt=0;$attempt<64 && $world->getBlockAt(264,200,264) instanceof $plant;$attempt++){
                        $meal=VanillaItems::BONE_MEAL();
                        $world->getBlockAt(264,200,264)->onInteract($meal,Facing::UP,Vector3::zero());
                    }
                    if($world->getBlockAt(264,200,264) instanceof $plant){ throw new \RuntimeException("Bone meal failed for $kind"); }
                    for($xx=252;$xx<=276;++$xx) for($zz=252;$zz<=276;++$zz) for($yy=200;$yy<=239;++$yy){
                        $world->setBlockAt($xx,$yy,$zz,VanillaBlocks::AIR(),false);
                    }
                }
                $resource=$this->getServer()->getPluginManager()->getPlugin('VanillaTrees')->getResource('models/native-fungal-model.json.gz');
                $compressed=stream_get_contents($resource); fclose($resource);
                $fungal=new \VanillaTrees\GiantFungalGrower($compressed);
                $decode=new \ReflectionMethod($fungal,'block');
                $model=json_decode(gzdecode($compressed),true,512,JSON_THROW_ON_ERROR);
                $states=[];
                foreach($model['templates'] as $pool) foreach($pool as $shape) foreach($shape as [, , ,$name,$state]){
                    $key=$name.json_encode($state,JSON_THROW_ON_ERROR);
                    if(!isset($states[$key])){ $decode->invoke($fungal,$name,$state); $states[$key]=true; }
                }
                $world->setBlockAt(264,199,264,StringToItemParser::getInstance()->parse('end_stone')->getBlock(),false);
                $a=$blocks($grower->generateChorusAt($world,264,200,264));
                $b=$blocks($grower->generateChorusAt($world,264,200,264));
                if($a!==$b || count($a)<5){ throw new \RuntimeException('Unstable chorus placement'); }
                $world->setBlockAt(264,200,264,VanillaBlocks::CHORUS_FLOWER(),false);
                $world->getBlockAt(264,200,264)->onRandomTick();
                if(!$world->getBlockAt(264,200,264)->hasSameTypeId(VanillaBlocks::CHORUS_PLANT()) ||
                    !$world->getBlockAt(264,201,264)->hasSameTypeId(VanillaBlocks::CHORUS_FLOWER())){
                    throw new \RuntimeException('Native chorus did not grow');
                }
                $meal=VanillaItems::BONE_MEAL();
                if($world->getBlockAt(264,201,264)->onInteract($meal,Facing::UP,Vector3::zero()) || $meal->getCount()!==1){
                    throw new \RuntimeException('Chorus unexpectedly accepted bone meal');
                }
                $world->setBlockAt(264,200,264,VanillaBlocks::AIR(),false);
                $world->setBlockAt(264,201,264,VanillaBlocks::AIR(),false);
                $soil = StringToItemParser::getInstance()->parse('mycelium')->getBlock();
                for($xx=260;$xx<=268;++$xx) for($zz=260;$zz<=268;++$zz){
                    $world->setBlockAt($xx,199,$zz,$soil,false);
                }
                $mushroom=StringToItemParser::getInstance()->parse('red_mushroom')->getBlock();
                $world->setBlockAt(264,200,264,$mushroom,false);
                for($i=0;$i<2000;++$i){ $world->getBlockAt(264,200,264)->onRandomTick(); }
                $spread=0;
                for($xx=260;$xx<=268;++$xx) for($zz=260;$zz<=268;++$zz){
                    if($world->getBlockAt($xx,200,$zz)->hasSameTypeId($mushroom)){ ++$spread; }
                }
                if($spread<2){ throw new \RuntimeException('Mushroom did not spread'); }
                for($xx=260;$xx<=268;++$xx) for($zz=260;$zz<=268;++$zz){
                    $world->setBlockAt($xx,200,$zz,VanillaBlocks::AIR(),false);
                }
                $world->setBlockAt(264,200,264,$mushroom,false);
                $world->setBlockAt(267,204,264,VanillaBlocks::STONE(),false);
                if($grower->generateFungalAt($world,264,200,264,'red_mushroom')!==null){
                    throw new \RuntimeException('Mushroom clearance ignored an obstacle');
                }
                $world->setBlockAt(267,204,264,VanillaBlocks::AIR(),false);
                $world->setBlockAt(264,200,264,VanillaBlocks::AIR(),false);
                $world->setBlockAt(264,199,264,VanillaBlocks::STONE(),false);
                $tx=new \pocketmine\world\BlockTransaction($world);
                if(!$mushroom->place($tx,$mushroom->asItem(),$world->getBlockAt(264,200,264),
                    $world->getBlockAt(264,199,264),Facing::UP,Vector3::zero())){
                    throw new \RuntimeException('Mushroom cannot be placed on a solid face');
                }
                $results[] = 'fungi, mushrooms and chorus';
                $results[] = 'worldgen, fallen and standing features';
                $this->getLogger()->info('VTPROBE PASS ' . json_encode($results, JSON_THROW_ON_ERROR));
            }catch(\Throwable $e){
                $this->getLogger()->error('VTPROBE FAIL ' . $e->getMessage() . "\n" . $e->getTraceAsString());
            }finally{
                $this->getServer()->shutdown();
            }
        }), 100);
    }
}
