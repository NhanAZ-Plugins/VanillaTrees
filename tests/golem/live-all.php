<?php

declare(strict_types=1);

use pocketmine\block\VanillaBlocks;
use pocketmine\item\StringToItemParser;
use pocketmine\world\format\io\GlobalBlockStateHandlers;
use VanillaTrees\TreeSapling;
use BedrockDebugProxy\GolemAgent\Actions;

return static function($agent, array $params) : Generator{
    $world = $agent->getServer()->getWorldManager()->getDefaultWorld();
    if($world === null){ throw new RuntimeException('No test world'); }
    $world->setTime(\pocketmine\world\World::TIME_DAY);
    $air = VanillaBlocks::AIR()->getStateId();
    $clear = static function() use ($world, $air) : void{
        for($x = 252; $x <= 276; ++$x){
            for($z = 252; $z <= 276; ++$z){
                for($y = 200; $y <= 240; ++$y){
                    if($world->getChunk($x >> 4, $z >> 4)->getBlockStateId($x & 15, $y, $z & 15) !== $air){
                        $world->setBlockAt($x, $y, $z, VanillaBlocks::AIR());
                    }
                }
            }
        }
    };
    if(($params['action'] ?? '') === 'prepare'){
        for($x = 252; $x <= 276; ++$x){
            for($z = 252; $z <= 276; ++$z){
                for($y = 188; $y < 199; ++$y){ $world->setBlockAt($x, $y, $z, VanillaBlocks::DIRT(), false); }
                $world->setBlockAt($x, 199, $z, VanillaBlocks::GRASS());
            }
        }
        $clear();
        return ['prepared' => true];
    }
    $golem = $agent->golem($params['player'] ?? 'LiveTreeTest');
    Actions::execute($agent, $golem, 'clearInbox', []);
    $results = [];
    $names = [];
    foreach(['spruce', 'birch', 'jungle', 'acacia', 'dark_oak', 'cherry', 'pale_oak', 'poplar', 'mangrove'] as $type){
        $clear();
        $sapling = StringToItemParser::getInstance()->parse($type === 'mangrove' ? 'mangrove_propagule' : $type . '_sapling')?->getBlock();
        if(!$sapling instanceof TreeSapling){ throw new RuntimeException("Missing $type"); }
        $width = in_array($type, ['spruce', 'jungle', 'dark_oak', 'pale_oak'], true) ? 2 : 1;
        for($dx = 0; $dx < $width; ++$dx){
            for($dz = 0; $dz < $width; ++$dz){ $world->setBlockAt(264 + $dx, 200, 264 + $dz, clone $sapling); }
        }
        $world->updateAllLight(264, 200, 264);
        $grown = false;
        for($ticks = 0; $ticks < 2400 && !$grown; $ticks += 20){
            yield $agent->clock()->wait(20);
            Actions::execute($agent, $golem, 'clearInbox', []);
            if($world->getBlockAt(264, 200, 264) instanceof TreeSapling){ continue; }
            for($x = 261; $x <= 267 && !$grown; ++$x){
                for($z = 261; $z <= 267 && !$grown; ++$z){
                    for($y = 200; $y <= 220; ++$y){
                        $id = $world->getChunk($x >> 4, $z >> 4)->getBlockStateId($x & 15, $y, $z & 15);
                        $name = $names[$id] ??= GlobalBlockStateHandlers::getSerializer()->serialize($id)->getName();
                        if($name === "minecraft:{$type}_log"){ $grown = true; break; }
                    }
                }
            }
        }
        if(!$grown){ throw new RuntimeException("Server random ticks did not grow $type"); }
        $results[$type] = $ticks;
    }
    return $results;
};
