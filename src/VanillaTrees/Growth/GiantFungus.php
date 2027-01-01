<?php

declare(strict_types=1);

namespace VanillaTrees;

use pocketmine\block\BlockIdentifier;
use pocketmine\block\Block;
use pocketmine\block\BlockTypeInfo;
use pocketmine\block\NetherFungus;
use pocketmine\event\block\StructureGrowEvent;
use pocketmine\item\Fertilizer;
use pocketmine\item\Item;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use pocketmine\world\generator\object\TreeType;

final class GiantFungus extends NetherFungus{
    public function __construct(BlockIdentifier $id, string $name, BlockTypeInfo $info, int $soil, TreeType $type,
        private string $kind, private GiantFungalGrower $grower){
        parent::__construct($id, $name, $info, $soil, $type);
    }

    public function canBePlacedAt(Block $blockReplace, Vector3 $clickVector, int $face, bool $isClickedBlock) : bool{
        return $blockReplace->canBeReplaced() &&
            GiantFungalGrower::supportsFungusPlant($blockReplace->getSide(Facing::DOWN));
    }

    public function onNearbyBlockChange() : void{
        if(!GiantFungalGrower::supportsFungusPlant($this->getSide(Facing::DOWN))){
            $this->position->getWorld()->useBreakOn($this->position);
        }
    }

    public function onInteract(Item $item, int $face, Vector3 $clickVector, ?Player $player = null, array &$returnedItems = []) : bool{
        if(!$item instanceof Fertilizer){ return false; }
        if($player === null || $player->hasFiniteResources()){ $item->pop(); }
        if(($player !== null && !$player->hasFiniteResources()) || random_int(1, 100) <= 40){
            $pos = $this->position;
            $tx = $this->grower->generate($pos->getWorld(), $pos->getFloorX(), $pos->getFloorY(), $pos->getFloorZ(),
                $this->kind, random_int(0, 0xffffffff), true);
            if($tx !== null){
                $event = new StructureGrowEvent($this, $tx, $player);
                $event->call();
                if(!$event->isCancelled()){ $tx->apply(); }
            }
        }
        return true;
    }
}
