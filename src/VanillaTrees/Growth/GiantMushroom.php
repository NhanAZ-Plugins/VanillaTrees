<?php

declare(strict_types=1);

namespace VanillaTrees;

use pocketmine\block\BlockIdentifier;
use pocketmine\block\Block;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\BlockTypeTags;
use pocketmine\block\BlockTypeInfo;
use pocketmine\block\RedMushroom;
use pocketmine\block\utils\BlockEventHelper;
use pocketmine\block\utils\SupportType;
use pocketmine\event\block\StructureGrowEvent;
use pocketmine\item\Fertilizer;
use pocketmine\item\Item;
use pocketmine\math\Vector3;
use pocketmine\math\Facing;
use pocketmine\player\Player;
use pocketmine\world\BlockTransaction;

final class GiantMushroom extends RedMushroom{
    public function __construct(BlockIdentifier $id, string $name, BlockTypeInfo $info,
        private string $kind, private GiantFungalGrower $grower){
        parent::__construct($id, $name, $info);
    }

    public function getLightLevel() : int{ return $this->kind === 'brown_mushroom' ? 1 : 0; }

    public function place(BlockTransaction $tx, Item $item, Block $blockReplace, Block $blockClicked, int $face,
        Vector3 $clickVector, ?Player $player = null) : bool{
        // Bedrock 26.60 allows manual placement on a solid top face at any light level.
        if($blockReplace->getSide(Facing::DOWN)->getSupportType(Facing::UP) !== SupportType::FULL){ return false; }
        $tx->addBlock($blockReplace->getPosition(), $this);
        return true;
    }

    public function onNearbyBlockChange() : void{
        if($this->getSide(Facing::DOWN)->getSupportType(Facing::UP) !== SupportType::FULL){
            $this->position->getWorld()->useBreakOn($this->position);
        }
    }

    private function spreadTarget(int $x, int $y, int $z) : ?\pocketmine\block\Block{
        $world = $this->position->getWorld();
        if(!$world->isInWorld($x,$y-1,$z) || !$world->isChunkLoaded($x >> 4,$z >> 4)){ return null; }
        $target = $world->getBlockAt($x,$y,$z);
        if($target->getTypeId() !== BlockTypeIds::AIR){ return null; }
        $soil = $world->getBlockAt($x,$y-1,$z);
        if(in_array($soil->getTypeId(), [BlockTypeIds::MYCELIUM, BlockTypeIds::PODZOL,
            BlockTypeIds::CRIMSON_NYLIUM, BlockTypeIds::WARPED_NYLIUM], true) ||
            ($soil->getSupportType(Facing::UP) === SupportType::FULL && $world->getFullLightAt($x,$y,$z) <= 12)){
            return $target;
        }
        return null;
    }

    public function onRandomTick() : void{
        if(random_int(1,25) !== 1){ return; }
        $world=$this->position->getWorld();
        $x=$this->position->getFloorX(); $y=$this->position->getFloorY(); $z=$this->position->getFloorZ();
        $count=0;
        for($dx=-4; $dx<=4; ++$dx) for($dz=-4; $dz<=4; ++$dz){
            $bx=$x+$dx; $bz=$z+$dz;
            if(!$world->isChunkLoaded($bx >> 4,$bz >> 4)){ continue; }
            for($dy=-1; $dy<=1; ++$dy){
                if($world->isInWorld($bx,$y+$dy,$bz) && $world->getBlockAt($bx,$y+$dy,$bz)->hasSameTypeId($this) && ++$count >= 5){ return; }
            }
        }
        $target=null;
        for($i=0; $i<5; ++$i){
            $nx=$x+random_int(-1,1); $ny=$y+random_int(0,1)-random_int(0,1); $nz=$z+random_int(-1,1);
            $candidate=$this->spreadTarget($nx,$ny,$nz);
            if($candidate !== null){ $target=$candidate; $x=$nx; $y=$ny; $z=$nz; }
        }
        if($target !== null){ BlockEventHelper::spread($target, clone $this, $this); }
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
