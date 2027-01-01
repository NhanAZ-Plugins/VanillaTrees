<?php

declare(strict_types=1);

use pocketmine\block\VanillaBlocks;

return static function($agent, array $params) : array{
    $world = $agent->getServer()->getWorldManager()->getDefaultWorld();
    if($world === null || $world->loadChunk(16, 16) === null){
        throw new RuntimeException('Test chunk is unavailable');
    }

    $action = $params['action'];
    if($action === 'setup'){
        // This plot is reserved for the disposable test server.
        for($cx = 15; $cx <= 17; ++$cx){
            for($cz = 15; $cz <= 17; ++$cz){
                if($world->loadChunk($cx, $cz) === null){
                    throw new RuntimeException('Generate the surrounding test chunks first');
                }
            }
        }
        for($x = 254; $x <= 274; ++$x){
            for($z = 254; $z <= 274; ++$z){
                $world->setBlockAt($x, 199, $z, VanillaBlocks::GRASS(), false);
                for($y = 200; $y <= 223; ++$y){
                    if(!$world->getBlockAt($x, $y, $z)->hasSameTypeId(VanillaBlocks::AIR())){
                        $world->setBlockAt($x, $y, $z, VanillaBlocks::AIR(), false);
                    }
                }
            }
        }
        return ['setup' => true];
    }

    if($action === 'tick-natural'){
        $sawReady = false;
        for($attempt = 0; $attempt < 1000; ++$attempt){
            $block = $world->getBlockAt(260, 200, 264);
            if(!$block instanceof \pocketmine\block\Sapling){
                break;
            }
            $sawReady = $sawReady || $block->isReady();
            $block->onRandomTick();
        }
        if(!$sawReady || !$world->getBlockAt(260, 200, 264)->hasSameTypeId(VanillaBlocks::OAK_LOG())){
            throw new RuntimeException('Natural growth did not reach an oak tree');
        }
        return ['readyObserved' => $sawReady];
    }

    if($action === 'check-meal'){
        $player = $agent->getServer()->getPlayerExact('TreeTest');
        if($player === null || $player->getInventory()->getItemInHand()->getCount() !== 1){
            throw new RuntimeException('Bone meal was not consumed once');
        }
        return ['consumed' => true];
    }

    $x = match($action){
        'birch-placed', 'birch' => 268,
        'natural-placed', 'natural-grown' => 260,
        default => 264
    };
    $block = $world->getBlockAt($x, 200, 264);
    $expected = match($action){
        'oak-placed', 'natural-placed' => VanillaBlocks::OAK_SAPLING(),
        'oak-grown', 'natural-grown' => VanillaBlocks::OAK_LOG(),
        'birch-placed' => null,
        'birch' => VanillaBlocks::BIRCH_LOG(),
        default => throw new RuntimeException('Unknown test action')
    };
    if($action === 'birch-placed' ? !($block instanceof \VanillaTrees\TreeSapling && $block->species() === 'birch') : !$block->hasSameTypeId($expected)){
        throw new RuntimeException("Unexpected block for $action: " . $block->getName());
    }
    $ground = $world->getBlockAt($x, 199, 264);
    $grown = in_array($action, ['oak-grown', 'natural-grown', 'birch'], true);
    if(!$ground->hasSameTypeId($grown ? VanillaBlocks::DIRT() : VanillaBlocks::GRASS()) &&
        !($grown && $action !== 'birch' && $ground->hasSameTypeId(VanillaBlocks::GRASS()))){
        throw new RuntimeException('Unexpected ground after ' . $action);
    }
    if($action === 'oak-grown' || $action === 'natural-grown'){
        $foundLeaves = false;
        for($dx = -2; $dx <= 2; ++$dx){
            for($dz = -2; $dz <= 2; ++$dz){
                for($dy = 0; $dy <= 18; ++$dy){
                    $foundLeaves = $foundLeaves || $world->getBlockAt($x + $dx, 200 + $dy, 264 + $dz)
                        ->hasSameTypeId(VanillaBlocks::OAK_LEAVES());
                    if($world->getBlockAt($x + $dx, 200 + $dy, 264 + $dz)->hasSameTypeId(VanillaBlocks::DIAMOND())){
                        throw new RuntimeException('Oak growth produced a diamond block');
                    }
                }
            }
        }
        if(!$foundLeaves){
            throw new RuntimeException('Oak growth produced no leaves');
        }
    }
    if($action === 'birch'){
        $foundLeaves = false;
        for($dx = -3; $dx <= 3; ++$dx){
            for($dz = -3; $dz <= 3; ++$dz){
                for($dy = 1; $dy <= 10; ++$dy){
                    $foundLeaves = $foundLeaves || $world->getBlockAt($x + $dx, 200 + $dy, 264 + $dz)
                        ->hasSameTypeId(VanillaBlocks::BIRCH_LEAVES());
                }
            }
        }
        if(!$foundLeaves){
            throw new RuntimeException('Birch growth produced no leaves');
        }
    }
    return ['action' => $action, 'block' => $block->getName()];
};
