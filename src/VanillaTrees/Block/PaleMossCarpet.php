<?php

declare(strict_types=1);

namespace VanillaTrees;

use pocketmine\block\Block;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\Flowable;
use pocketmine\data\runtime\RuntimeDataDescriber;
use pocketmine\math\AxisAlignedBB;
use pocketmine\math\Facing;

/** Pale moss carpet has four independently shaped sides and an upper-block flag. */
final class PaleMossCarpet extends Flowable{
    private const SIDES = ['east'=>Facing::EAST, 'north'=>Facing::NORTH, 'south'=>Facing::SOUTH, 'west'=>Facing::WEST];
    private const VALUES = ['none','short','tall'];
    /** @var array<int,int> */
    private array $sides = [0,0,0,0];
    private bool $upper = false;

    /** @param array<string,string> $sides */
    public function withState(array $sides, bool $upper) : self{
        foreach(array_keys(self::SIDES) as $i => $name){
            $value = array_search($sides[$name] ?? 'none', self::VALUES, true);
            $this->sides[$i] = $value === false ? 0 : $value;
        }
        $this->upper = $upper;
        return $this;
    }
    /** @return array<string,string> */
    public function sideStates() : array{
        $out = [];
        foreach(array_keys(self::SIDES) as $i => $name){ $out[$name] = self::VALUES[$this->sides[$i]]; }
        return $out;
    }
    public function isUpper() : bool{ return $this->upper; }
    protected function describeBlockOnlyState(RuntimeDataDescriber $w) : void{
        foreach($this->sides as &$side){ $w->boundedIntAuto(0, 2, $side); }
        unset($side);
        $w->bool($this->upper);
    }
    protected function recalculateCollisionBoxes() : array{
        return [AxisAlignedBB::one()->trim(Facing::UP, 15 / 16)];
    }
    public function onNearbyBlockChange() : void{
        $below = $this->getSide(Facing::DOWN);
        if($below->getTypeId() === BlockTypeIds::AIR || ($this->upper && !$below instanceof self)){
            $this->position->getWorld()->useBreakOn($this->position);
            return;
        }
        $sides = [];
        foreach(self::SIDES as $name => $face){
            $wall = $this->getSide($face);
            $sides[$name] = !$wall->isFullCube() ? 'none' :
                ($wall->getSide(Facing::UP)->isFullCube() ? 'tall' : 'short');
        }
        $old = $this->sideStates();
        if($old !== $sides){
            $this->withState($sides, $this->upper);
            $this->position->getWorld()->setBlock($this->position, $this, false);
        }
    }
}
