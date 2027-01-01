<?php
declare(strict_types=1);

namespace VanillaTrees;

use pocketmine\block\Opaque;
use pocketmine\block\utils\FacesOppositePlacingPlayerTrait;
use pocketmine\data\runtime\RuntimeDataDescriber;
use pocketmine\item\Item;

/** Bedrock bee nest block state. Bee entities are outside this plugin's scope. */
final class BeeNest extends Opaque{
    use FacesOppositePlacingPlayerTrait { describeBlockOnlyState as private describeFacing; }

    private int $honey = 0;
    public function getHoneyLevel() : int{ return $this->honey; }
    public function setHoneyLevel(int $level) : self{
        if($level < 0 || $level > 5){ throw new \InvalidArgumentException('Invalid honey level'); }
        $this->honey = $level;
        return $this;
    }
    protected function describeBlockOnlyState(RuntimeDataDescriber $w) : void{
        $this->describeFacing($w);
        $w->boundedIntAuto(0,5,$this->honey);
    }
    public function isAffectedBySilkTouch() : bool{ return true; }
    public function getDropsForCompatibleTool(Item $item) : array{ return []; }
}
