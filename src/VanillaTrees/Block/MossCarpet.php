<?php

declare(strict_types=1);

namespace VanillaTrees;

use pocketmine\block\Block;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\Flowable;
use pocketmine\block\utils\StaticSupportTrait;
use pocketmine\math\AxisAlignedBB;
use pocketmine\math\Facing;

final class MossCarpet extends Flowable{
    use StaticSupportTrait;
    private function canBeSupportedAt(Block $block) : bool{
        return $block->getSide(Facing::DOWN)->getTypeId() !== BlockTypeIds::AIR;
    }
    protected function recalculateCollisionBoxes() : array{
        return [AxisAlignedBB::one()->trim(Facing::UP, 15 / 16)];
    }
}
