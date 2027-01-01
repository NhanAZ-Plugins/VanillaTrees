<?php

declare(strict_types=1);

use pocketmine\block\VanillaBlocks;
use pocketmine\block\Sapling;
use pocketmine\item\StringToItemParser;
use pocketmine\item\VanillaItems;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\world\format\io\GlobalBlockStateHandlers;
use pocketmine\world\Position;
use VanillaTrees\TreeSapling;

return static function($agent, array $params) : Generator{
    $world = $agent->getServer()->getWorldManager()->getDefaultWorld();
    $player = $agent->getServer()->getPlayerExact($params['player'] ?? 'TreeTestFinal');
    if($world === null || $player === null){ throw new RuntimeException('Test world or player unavailable'); }
    $world->setTime(\pocketmine\world\World::TIME_DAY);
    for($cx = 15; $cx <= 17; ++$cx){
        for($cz = 15; $cz <= 17; ++$cz){
            if($world->loadChunk($cx, $cz) === null){ throw new RuntimeException('Generate test chunks 15–17 first'); }
        }
    }
    $world->setBlockAt(264, 200, 264, VanillaBlocks::AIR());
    $world->setBlockAt(264, 199, 264, VanillaBlocks::GRASS());
    $player->teleport(new Position(263.5, 201, 263.5, $world));
    // Loaded chunks may still be waiting for asynchronous light population.
    for($ticks = 0; $ticks < 1200 && $world->getFullLightAt(264, 200, 264) < 8; $ticks += 20){
        yield $agent->clock()->wait(20);
    }
    if($world->getFullLightAt(264, 200, 264) < 8){ throw new RuntimeException('Test chunk light is unavailable'); }
    $species = $params['species'] ?? ['oak', 'spruce', 'birch', 'jungle', 'acacia', 'dark_oak', 'cherry', 'pale_oak', 'poplar', 'mangrove', 'azalea', 'flowering_azalea'];
    $air = VanillaBlocks::AIR()->getStateId();
    $results = [];
    foreach($species as $type){
        $azalea = in_array($type, ['azalea', 'flowering_azalea'], true);
        foreach((in_array($type, ['spruce', 'jungle', 'dark_oak', 'pale_oak'], true) ? [false, true] : [false]) as $large){
            if(!$large && in_array($type, ['dark_oak', 'pale_oak'], true)){ continue; }
        foreach($azalea ? ['meal'] : ['meal', 'natural'] as $mode){
                // This plot is reserved for the disposable test world.
                for($x = 248; $x <= 280; ++$x){
                    for($z = 248; $z <= 280; ++$z){
                        for($y = 199; $y <= 245; ++$y){
                            if($world->getChunk($x >> 4, $z >> 4)->getBlockStateId($x & 15, $y, $z & 15) !== $air){
                                $world->setBlockAt($x, $y, $z, VanillaBlocks::AIR());
                            }
                        }
                    }
                }
                if($type === 'mangrove' || $azalea){
                    // Root features need a continuous soil surface and subsurface.
                    for($x = 248; $x <= 280; ++$x){
                        for($z = 248; $z <= 280; ++$z){
                            for($y = 188; $y < 199; ++$y){
                                if(!$world->getBlockAt($x, $y, $z)->hasSameTypeId(VanillaBlocks::DIRT())){
                                    $world->setBlockAt($x, $y, $z, VanillaBlocks::DIRT(), false);
                                }
                            }
                            $world->setBlockAt($x, 199, $z, VanillaBlocks::GRASS());
                        }
                    }
                }
                $item = StringToItemParser::getInstance()->parse($type === 'mangrove' ? 'mangrove_propagule' : $type . '_sapling');
                $sapling = $azalea ? ($type === 'azalea' ? VanillaBlocks::AZALEA() : VanillaBlocks::FLOWERING_AZALEA()) :
                    ($type === 'oak' ? VanillaBlocks::OAK_SAPLING() : $item?->getBlock());
                if(!$azalea && $type !== 'oak' && (!$sapling instanceof TreeSapling || $sapling->species() !== $type)){
                    throw new RuntimeException("Cannot obtain $type sapling");
                }
                $width = $large ? 2 : 1;
                for($dx = 0; $dx < $width; ++$dx){
                    for($dz = 0; $dz < $width; ++$dz){
                        $world->setBlockAt(264 + $dx, 199, 264 + $dz, VanillaBlocks::GRASS());
                        $world->setBlockAt(264 + $dx, 200, 264 + $dz, clone $sapling);
                    }
                }
                $world->updateAllLight(264, 200, 264);
                yield $agent->clock()->wait(2);
                $placed = $world->getBlockAt(264, 200, 264);
                if($azalea){
                    for($attempt = 0; $attempt < 100; ++$attempt){
                        $placed = $world->getBlockAt(264, 200, 264);
                        if(!$placed->hasSameTypeId($sapling)){ break; }
                        $meal = VanillaItems::BONE_MEAL();
                        $placed->onInteract($meal, Facing::UP, new Vector3(0, 0, 0), $player);
                    }
                }elseif(!$placed instanceof TreeSapling && !$placed instanceof Sapling){
                    throw new RuntimeException("Lost $type sapling");
                }elseif($mode === 'meal'){
                    $grown = false;
                    for($attempt = 0; $attempt < 12 && !$grown; ++$attempt){
                        $meal = VanillaItems::BONE_MEAL();
                        $grown = $placed->onInteract($meal, Facing::UP, new Vector3(0, 0, 0), $player) && $meal->isNull();
                    }
                    if(!$grown){
                        throw new RuntimeException("Bone meal failed for $type " . ($large ? '2x2' : '1x1'));
                    }
                }else{
                    for($tick = 0; $tick < 1000; ++$tick){
                        $placed = $world->getBlockAt(264, 200, 264);
                        if(!$placed instanceof TreeSapling && !$placed instanceof Sapling){ break; }
                        $placed->onRandomTick();
                    }
                    $remaining = $world->getBlockAt(264, 200, 264);
                    if($remaining instanceof TreeSapling || $remaining instanceof Sapling){
                        throw new RuntimeException("Random ticks failed for $type; light=" . $world->getFullLightAt(264, 200, 264));
                    }
                }
                $logName = $azalea ? 'minecraft:oak_log' : "minecraft:{$type}_log";
                $logs = 0;
                $names = [];
                for($x = 248; $x <= 280; ++$x){
                    for($z = 248; $z <= 280; ++$z){
                        for($y = 200; $y <= 245; ++$y){
                            $id = $world->getChunk($x >> 4, $z >> 4)->getBlockStateId($x & 15, $y, $z & 15);
                            if(!isset($names[$id])){
                                $names[$id] = GlobalBlockStateHandlers::getSerializer()->serialize($id)->getName();
                            }
                            if($names[$id] === $logName){ ++$logs; }
                        }
                    }
                }
                if($logs < 3){ throw new RuntimeException("Expected $logName, found $logs logs"); }
                $results[] = "$type/" . ($large ? '2x2' : '1x1') . "/$mode: $logs logs";
                yield $agent->clock()->wait(1);
            }
        }
    }
    return $results;
};
