<?php

declare(strict_types=1);

namespace VanillaTrees;

use pocketmine\block\Opaque;
use pocketmine\block\Wood;
use pocketmine\block\utils\PillarRotationTrait;
use pocketmine\block\utils\WoodType;
use pocketmine\data\runtime\RuntimeDataDescriber;
use pocketmine\item\Item;
use pocketmine\math\Axis;
use pocketmine\math\Facing;
use pocketmine\world\World;

/** Tracks the heart block's orientation and activation state. */
final class CreakingHeart extends Opaque{
    use PillarRotationTrait { describeBlockOnlyState as private describeAxis; }
    private bool $natural = false;
    private int $state = 0;
    private const STATES = ['uprooted', 'dormant', 'awake'];
    public function stateName() : string{ return self::STATES[$this->state]; }
    public function isNatural() : bool{ return $this->natural; }
    public function withState(string $axis, bool $natural, string $state) : self{
        $this->axis = match($axis){ 'x' => Axis::X, 'z' => Axis::Z, default => Axis::Y };
        $this->natural = $natural;
        $index = array_search($state, self::STATES, true);
        $this->state = $index === false ? 0 : $index;
        return $this;
    }
    protected function describeBlockOnlyState(RuntimeDataDescriber $w) : void{
        $w->axis($this->axis);
        $w->bool($this->natural);
        $w->boundedIntAuto(0, 2, $this->state);
    }
    private function refresh() : void{
        $faces = match($this->axis){
            Axis::X => [Facing::WEST, Facing::EAST],
            Axis::Z => [Facing::NORTH, Facing::SOUTH],
            default => [Facing::DOWN, Facing::UP]
        };
        $aligned = true;
        foreach($faces as $face){
            $block = $this->getSide($face);
            if(!$block instanceof Wood || $block->getWoodType() !== WoodType::PALE_OAK || $block->getAxis() !== $this->axis){
                $aligned = false;
            }
        }
        $time = $this->position->getWorld()->getTimeOfDay();
        $state = !$aligned ? 0 : ($time >= World::TIME_SUNSET && $time < World::TIME_SUNRISE ? 2 : 1);
        if($state !== $this->state){
            $this->state = $state;
            $this->position->getWorld()->setBlock($this->position, $this);
        }
        if($aligned){ $this->position->getWorld()->scheduleDelayedBlockUpdate($this->position, 40); }
    }
    public function onPostPlace() : void{ $this->refresh(); }
    public function onNearbyBlockChange() : void{ $this->refresh(); }
    public function onScheduledUpdate() : void{ $this->refresh(); }
    public function isAffectedBySilkTouch() : bool{ return true; }
    public function getDropsForCompatibleTool(Item $item) : array{ return []; }
}
