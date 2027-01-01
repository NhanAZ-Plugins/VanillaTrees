<?php

declare(strict_types=1);

use pocketmine\block\VanillaBlocks;

return static function($agent, array $params) : Generator{
    $world = $agent->getServer()->getWorldManager()->getDefaultWorld();
    if($world === null){
        throw new RuntimeException('Test world unavailable');
    }
    for($ticks = 0; $ticks < 2400; $ticks += 20){
        $block = $world->getBlockAt(264, 200, 264);
        if($block->hasSameTypeId(VanillaBlocks::OAK_LOG())){
            return ['observedAfterTicks' => $ticks];
        }
        if(!$block->hasSameTypeId(VanillaBlocks::OAK_SAPLING())){
            throw new RuntimeException('Unexpected block during natural growth: ' . $block->getName());
        }
        yield $agent->clock()->wait(20);
    }
    throw new RuntimeException('Oak did not grow within 2400 ticks');
};
