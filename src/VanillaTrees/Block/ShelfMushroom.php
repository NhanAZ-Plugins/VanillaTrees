<?php

declare(strict_types=1);

namespace VanillaTrees;

use pocketmine\block\Block;
use pocketmine\block\Flowable;
use pocketmine\data\runtime\RuntimeDataDescriber;
use pocketmine\item\Fertilizer;
use pocketmine\item\Item;
use pocketmine\math\Axis;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use pocketmine\world\BlockTransaction;

final class ShelfMushroom extends Flowable{
    private int $facing = Facing::SOUTH;
    private int $growth = 0;
    private const FACES = ['north'=>Facing::NORTH, 'south'=>Facing::SOUTH, 'west'=>Facing::WEST, 'east'=>Facing::EAST];

    public function faceName() : string{
        $face = array_search($this->facing, self::FACES, true);
        return $face === false ? throw new \LogicException('Invalid mushroom facing') : $face;
    }
    public function growth() : int{ return $this->growth; }
    public function withState(string $face, int $growth) : self{
        $this->facing = self::FACES[$face] ?? Facing::SOUTH;
        $this->growth = max(0, min(1, $growth));
        return $this;
    }
    protected function describeBlockOnlyState(RuntimeDataDescriber $w) : void{
        $w->horizontalFacing($this->facing);
        $w->boundedIntAuto(0, 1, $this->growth);
    }
    public function place(BlockTransaction $tx, Item $item, Block $blockReplace, Block $blockClicked,
        int $face, Vector3 $clickVector, ?Player $player = null) : bool{
        if(Facing::axis($face) === Axis::Y || !$blockReplace->getSide(Facing::opposite($face))->isFullCube()){ return false; }
        $this->facing = $face;
        $this->growth = 0;
        return parent::place($tx, $item, $blockReplace, $blockClicked, $face, $clickVector, $player);
    }
    public function onNearbyBlockChange() : void{
        if(!$this->getSide(Facing::opposite($this->facing))->isFullCube()){
            $this->position->getWorld()->useBreakOn($this->position);
        }else{ parent::onNearbyBlockChange(); }
    }
    public function onInteract(Item $item, int $face, Vector3 $clickVector, ?Player $player = null, array &$returnedItems = []) : bool{
        if(!$item instanceof Fertilizer || $this->growth !== 0){ return false; }
        $this->growth = 1;
        $this->position->getWorld()->setBlock($this->position, $this);
        if($player === null || $player->hasFiniteResources()){ $item->pop(); }
        return true;
    }
    public function getDropsForCompatibleTool(Item $item) : array{
        return [$this->asItem()->setCount($this->growth === 0 ? 1 : 2)];
    }
}
