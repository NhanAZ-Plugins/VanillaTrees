<?php

declare(strict_types=1);

namespace VanillaTrees;

use pocketmine\block\BlockTypeIds;
use pocketmine\block\BlockTypeTags;
use pocketmine\block\Opaque;
use pocketmine\item\StringToItemParser;
use pocketmine\item\Fertilizer;
use pocketmine\item\Item;
use pocketmine\math\Vector3;
use pocketmine\player\Player;

/** Moss blocks are absent from the Axolotl-PM 5.53 block registry. */
final class MossBlock extends Opaque{
    public function __construct(\pocketmine\block\BlockIdentifier $id, string $name,
        \pocketmine\block\BlockTypeInfo $info, private bool $pale = false){
        parent::__construct($id, $name, $info);
    }

    public function onInteract(Item $item, int $face, Vector3 $clickVector, ?Player $player = null, array &$returnedItems = []) : bool{
        if(!$item instanceof Fertilizer){ return false; }
        $world = $this->position->getWorld();
        $x = $this->position->getFloorX(); $y = $this->position->getFloorY(); $z = $this->position->getFloorZ();
        $radius = random_int(2, 3);
        for($dx = -$radius; $dx <= $radius; ++$dx){
            for($dz = -$radius; $dz <= $radius; ++$dz){
                if(abs($dx) === $radius && abs($dz) === $radius && random_int(0, 1) === 0){ continue; }
                for($dy = 1; $dy >= -1; --$dy){
                    $bx = $x + $dx; $by = $y + $dy; $bz = $z + $dz;
                    if(!$world->isInWorld($bx, $by + 1, $bz) || !$world->isChunkLoaded($bx >> 4, $bz >> 4)){ continue; }
                    $block = $world->getBlockAt($bx, $by, $bz);
                    $above = $world->getBlockAt($bx, $by + 1, $bz);
                    if(!$above->canBeReplaced()){ continue; }
                    if($block->hasTypeTag(BlockTypeTags::DIRT) || in_array($block->getTypeId(), [BlockTypeIds::STONE, BlockTypeIds::GRAVEL], true)){
                        $world->setBlockAt($bx, $by, $bz, clone $this);
                        if($above->getTypeId() === BlockTypeIds::AIR && random_int(1, 10) <= 3){
                            if(!$this->pale && random_int(0, 2) === 0){
                                $name = random_int(0, 1) === 0 ? 'azalea' : 'flowering_azalea';
                                $plant = (StringToItemParser::getInstance()->parse($name) ?? throw new \RuntimeException("Missing item $name"))->getBlock();
                            }else{
                                $name = $this->pale ? 'pale_moss_carpet' : 'moss_carpet';
                                $plant = (StringToItemParser::getInstance()->parse($name) ?? throw new \RuntimeException("Missing item $name"))->getBlock();
                            }
                            $world->setBlockAt($bx, $by + 1, $bz, $plant);
                        }
                        break;
                    }
                }
            }
        }
        if($player === null || $player->hasFiniteResources()){ $item->pop(); }
        return true;
    }
}
