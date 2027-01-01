<?php

declare(strict_types=1);

use pocketmine\block\VanillaBlocks;
use VanillaTrees\TreeSapling;

return static function($agent, array $params) : array{
    $world = $agent->getServer()->getWorldManager()->getDefaultWorld();
    if($world === null){ throw new RuntimeException('No test world'); }
    if(($params['action'] ?? '') === 'prepare'){
        $world->setBlockAt(270, 200, 264, VanillaBlocks::AIR());
        $world->setBlockAt(270, 199, 264, VanillaBlocks::GRASS());
        return ['prepared' => true];
    }
    $block = $world->getBlockAt(270, 200, 264);
    if(!$block instanceof TreeSapling || $block->species() !== 'cherry'){
        throw new RuntimeException('Placed block is not a cherry sapling: ' . $block->getName());
    }
    return ['species' => $block->species()];
};
