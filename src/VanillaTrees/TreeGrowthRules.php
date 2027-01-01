<?php

declare(strict_types=1);

namespace VanillaTrees;

use pocketmine\block\Block;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\BlockTypeTags;

final class TreeGrowthRules{
    public static function supports(Block $soil, string $species) : bool{
        if($soil->hasTypeTag(BlockTypeTags::DIRT) || $soil->hasTypeTag(BlockTypeTags::MUD) || $soil instanceof MossBlock){
            return true;
        }
        if($soil->getTypeId() === BlockTypeIds::FARMLAND){ return true; }
        return in_array($species, ['azalea', 'flowering_azalea', 'mangrove'], true) && $soil->getTypeId() === BlockTypeIds::CLAY;
    }

}
