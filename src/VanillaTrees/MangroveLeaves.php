<?php

declare(strict_types=1);

namespace VanillaTrees;

use pocketmine\block\BlockTypeIds;
use pocketmine\block\BlockToolType;
use pocketmine\block\Leaves;
use pocketmine\item\Fertilizer;
use pocketmine\item\Item;
use pocketmine\item\StringToItemParser;
use pocketmine\item\VanillaItems;
use pocketmine\block\utils\FortuneDropHelper;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\player\Player;

final class MangroveLeaves extends Leaves{
    public function getDropsForCompatibleTool(Item $item) : array{
        if(($item->getBlockToolType() & BlockToolType::SHEARS) !== 0){ return [$this->asItem()]; }
        return FortuneDropHelper::bonusChanceDivisor($item, 50, 5) ? [VanillaItems::STICK()->setCount(random_int(1, 2))] : [];
    }

    public function onInteract(Item $item, int $face, Vector3 $clickVector, ?Player $player = null, array &$returnedItems = []) : bool{
        if(!$item instanceof Fertilizer){ return false; }
        $below = $this->getSide(Facing::DOWN);
        if($below->getTypeId() !== BlockTypeIds::AIR){ return false; }
        $propagule = StringToItemParser::getInstance()->parse('mangrove_propagule')?->getBlock();
        if(!$propagule instanceof TreeSapling){ return false; }
        $this->position->getWorld()->setBlock($below->getPosition(), $propagule->setHanging(true)->setStage(0));
        if($player === null || $player->hasFiniteResources()){ $item->pop(); }
        return true;
    }
}
