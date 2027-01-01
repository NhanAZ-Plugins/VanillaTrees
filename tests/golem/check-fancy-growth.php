<?php

declare(strict_types=1);

use pocketmine\block\Sapling;
use pocketmine\block\VanillaBlocks;
use pocketmine\item\VanillaItems;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\world\World;

return static function($agent, array $params) : Generator{
    $world = $agent->getServer()->getWorldManager()->getDefaultWorld();
    $player = $agent->getServer()->getPlayerExact('TreeTest');
    if($world === null || $player === null){
        throw new RuntimeException('Test world or player unavailable');
    }
    $world->setTime(World::TIME_DAY);
    $results = [];
    foreach(['meal', 'natural'] as $mode){
        $found = false;
        for($attempt = 1; $attempt <= 200; ++$attempt){
            // Clear the disposable plot between attempts.
            for($x = 254; $x <= 274; ++$x){
                for($z = 254; $z <= 274; ++$z){
                    for($y = 200; $y <= 223; ++$y){
                        if(!$world->getBlockAt($x, $y, $z)->hasSameTypeId(VanillaBlocks::AIR())){
                            $world->setBlockAt($x, $y, $z, VanillaBlocks::AIR());
                        }
                    }
                }
            }
            $world->setBlockAt(264, 199, 264, VanillaBlocks::GRASS());
            $world->setBlockAt(264, 200, 264, VanillaBlocks::OAK_SAPLING());
            $world->updateAllLight(264, 200, 264);
            yield $agent->clock()->wait(2);
            if($mode === 'meal'){
                $sapling = $world->getBlockAt(264, 200, 264);
                if(!$sapling instanceof Sapling || !$sapling->onInteract(
                    VanillaItems::BONE_MEAL(), Facing::UP, new Vector3(0, 0, 0), $player
                )){
                    throw new RuntimeException('Bone meal growth failed');
                }
            }else{
                for($tick = 0; $tick < 1000; ++$tick){
                    $sapling = $world->getBlockAt(264, 200, 264);
                    if(!$sapling instanceof Sapling){
                        break;
                    }
                    $sapling->onRandomTick();
                }
            }
            if(!$world->getBlockAt(264, 200, 264)->hasSameTypeId(VanillaBlocks::OAK_LOG())){
                throw new RuntimeException("Oak did not grow through $mode on attempt $attempt, light " .
                    $world->getFullLightAt(264, 200, 264) . ', block ' . $world->getBlockAt(264, 200, 264)->getName());
            }
            // Fancy oak leaves the grass in place; simple oak converts it to dirt.
            if($world->getBlockAt(264, 199, 264)->hasSameTypeId(VanillaBlocks::GRASS())){
                $found = true;
                $results[$mode] = $attempt;
                break;
            }
            if($attempt % 4 === 0){
                yield $agent->clock()->wait(1);
            }
        }
        if(!$found){
            throw new RuntimeException("No fancy oak observed through $mode in 200 attempts");
        }
    }
    return ['attemptsUntilFancyOak' => $results];
};
