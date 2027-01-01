<?php

declare(strict_types=1);

namespace VanillaTrees;

use pocketmine\block\Block;
use pocketmine\block\BlockToolType;
use pocketmine\block\Flowable;
use pocketmine\data\runtime\RuntimeDataDescriber;
use pocketmine\item\Fertilizer;
use pocketmine\item\Item;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use pocketmine\world\BlockTransaction;

final class PaleHangingMoss extends Flowable{
    private bool $tip = false;
    public function isTip() : bool{ return $this->tip; }
    public function withTip(bool $tip) : self{ $this->tip = $tip; return $this; }
    protected function describeBlockOnlyState(RuntimeDataDescriber $w) : void{ $w->bool($this->tip); }
    private static function supported(Block $at) : bool{
        $above = $at->getSide(Facing::UP);
        return $above instanceof self || $above->isFullCube();
    }
    public function place(BlockTransaction $tx, Item $item, Block $blockReplace, Block $blockClicked,
        int $face, Vector3 $clickVector, ?Player $player = null) : bool{
        if(!self::supported($blockReplace)){ return false; }
        $this->tip = !($blockReplace->getSide(Facing::DOWN) instanceof self);
        return parent::place($tx, $item, $blockReplace, $blockClicked, $face, $clickVector, $player);
    }
    public function onNearbyBlockChange() : void{
        if(!self::supported($this)){
            $this->position->getWorld()->useBreakOn($this->position);
            return;
        }
        $tip = !($this->getSide(Facing::DOWN) instanceof self);
        if($tip !== $this->tip){
            $this->tip = $tip;
            $this->position->getWorld()->setBlock($this->position, $this);
        }
    }
    public function onInteract(Item $item, int $face, Vector3 $clickVector, ?Player $player = null, array &$returnedItems = []) : bool{
        if(!$item instanceof Fertilizer || !$this->tip){ return false; }
        $world = $this->position->getWorld();
        $pos = $this->position;
        $grown = 0;
        for($i = 0, $length = random_int(1, 2); $i < $length; ++$i){
            $below = $world->getBlockAt($pos->getFloorX(), $pos->getFloorY() - 1, $pos->getFloorZ());
            if(!$below->canBeReplaced()){ break; }
            $world->setBlock($pos, (clone $this)->withTip(false));
            $world->setBlock($below->getPosition(), (clone $this)->withTip(true));
            $pos = $below->getPosition();
            ++$grown;
        }
        if($grown === 0){ return false; }
        if($player === null || $player->hasFiniteResources()){ $item->pop(); }
        return true;
    }
    public function isAffectedBySilkTouch() : bool{ return true; }
    public function getDropsForCompatibleTool(Item $item) : array{
        return ($item->getBlockToolType() & BlockToolType::SHEARS) !== 0 ? [$this->asItem()] : [];
    }
}
