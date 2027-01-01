<?php

declare(strict_types=1);

use pocketmine\block\VanillaBlocks;
use pocketmine\item\StringToItemParser;
use pocketmine\item\VanillaItems;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\world\format\io\GlobalBlockStateHandlers;
use VanillaTrees\TreeSapling;

return static function($agent, array $params) : array{
    $world = $agent->getServer()->getWorldManager()->getDefaultWorld();
    if($world === null){ throw new RuntimeException('No test world'); }
    $checked = [];
    foreach(['spruce', 'birch', 'jungle', 'acacia', 'dark_oak', 'cherry', 'pale_oak', 'poplar', 'mangrove'] as $type){
        $item = StringToItemParser::getInstance()->parse($type === 'mangrove' ? 'mangrove_propagule' : $type . '_sapling');
        $block = $item?->getBlock();
        if(!$block instanceof TreeSapling){ throw new RuntimeException("Missing $type"); }
        if($type === 'mangrove'){ $block->setHanging(true)->setStage(4); }
        else{ $block->setReady(true); }
        $data = GlobalBlockStateHandlers::getSerializer()->serialize($block->getStateId());
        $id = GlobalBlockStateHandlers::getDeserializer()->deserialize($data);
        if($id !== $block->getStateId()){ throw new RuntimeException("State round trip failed for $type"); }
        $dropped = $block->asItem()->getBlock();
        if(!$dropped instanceof TreeSapling || $dropped->isReady() || $dropped->isHanging() || $dropped->getStage() !== 0){
            throw new RuntimeException("Item state was not reset for $type");
        }
        $checked[] = $type;
    }
    $dark = StringToItemParser::getInstance()->parse('dark_oak_sapling')->getBlock();
    $world->setBlockAt(270, 199, 264, VanillaBlocks::GRASS());
    $world->setBlockAt(270, 200, 264, $dark);
    $sapling = $world->getBlockAt(270, 200, 264);
    $meal = VanillaItems::BONE_MEAL()->setCount(16);
    for($i = 0; $i < 16; ++$i){
        $used = $sapling->onInteract($meal, Facing::UP, new Vector3(0, 0, 0));
        $sapling = $world->getBlockAt(270, 200, 264);
        if(!$used || !$sapling instanceof TreeSapling || $sapling->isReady()){
            throw new RuntimeException('Dark oak advanced without a 2x2 group');
        }
    }
    return ['roundTrip' => $checked, 'darkOakRequires2x2' => true];
};
