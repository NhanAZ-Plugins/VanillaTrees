<?php

declare(strict_types=1);

namespace VanillaTrees;

use pocketmine\block\Block;
use pocketmine\block\BlockIdentifier;
use pocketmine\block\BlockTypeInfo;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\BlockTypeTags;
use pocketmine\block\Flowable;
use pocketmine\block\Leaves;
use pocketmine\block\utils\LeavesType;
use pocketmine\block\VanillaBlocks;
use pocketmine\block\utils\StaticSupportTrait;
use pocketmine\data\runtime\RuntimeDataDescriber;
use pocketmine\item\Fertilizer;
use pocketmine\item\Item;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\player\Player;

final class TreeSapling extends Flowable{
    use StaticSupportTrait;

    private bool $ready = false;
    private bool $hanging = false;
    private int $stage = 0;

    public function __construct(
        BlockIdentifier $id, string $name, BlockTypeInfo $info,
        private string $treeSpecies, private TreeGrower $grower, private bool $boneMealParticles = true
    ){
        parent::__construct($id, $name, $info);
    }

    public function species() : string{ return $this->treeSpecies; }
    public function isReady() : bool{ return $this->ready; }
    public function setReady(bool $ready) : self{ $this->ready = $ready; return $this; }
    public function isHanging() : bool{ return $this->hanging; }
    public function setHanging(bool $hanging) : self{ $this->hanging = $hanging; return $this; }
    public function getStage() : int{ return $this->stage; }
    public function setStage(int $stage) : self{ $this->stage = max(0, min(4, $stage)); return $this; }

    protected function describeBlockOnlyState(RuntimeDataDescriber $w) : void{
        if($this->treeSpecies === 'mangrove'){
            $w->bool($this->hanging);
            $w->boundedIntAuto(0, 4, $this->stage);
        }elseif(!in_array($this->treeSpecies, ['azalea', 'flowering_azalea'], true)){
            $w->bool($this->ready);
        }
    }

    private function canBeSupportedAt(Block $block) : bool{
        if($this->treeSpecies === 'mangrove' && $this->hanging){
            $above = $block->getSide(Facing::UP);
            return $above instanceof Leaves && $above->getLeavesType() === LeavesType::MANGROVE;
        }
        $below = $block->getSide(Facing::DOWN);
        return TreeGrowthRules::supports($below, $this->treeSpecies);
    }

    public function onInteract(Item $item, int $face, Vector3 $clickVector, ?Player $player = null, array &$returnedItems = []) : bool{
        if(!$item instanceof Fertilizer){ return false; }
        if($this->treeSpecies === 'mangrove' && $this->hanging && $this->stage >= 4){ return false; }
        if($this->boneMealParticles){
            $this->position->getWorld()->addParticle($this->position, new BoneMealParticle());
        }
        if($this->treeSpecies === 'mangrove' && $this->hanging){
            ++$this->stage;
            $this->position->getWorld()->setBlock($this->position, $this);
        }elseif(mt_rand(1, 100) <= 45 && $this->grower->canAdvance($this)){
            if(in_array($this->treeSpecies, ['azalea', 'flowering_azalea', 'mangrove'], true) || $this->ready){
                $this->grower->grow($this, $player);
            }else{
                $this->ready = true;
                $this->position->getWorld()->setBlock($this->position, $this);
            }
        }
        if($player === null || $player->hasFiniteResources()){ $item->pop(); }
        return true;
    }

    public function ticksRandomly() : bool{ return !in_array($this->treeSpecies, ['azalea', 'flowering_azalea'], true); }

    public function onRandomTick() : void{
        if(!$this->ticksRandomly()){ return; }
        $world = $this->position->getWorld();
        if(!$world->isInWorld($this->position->getFloorX(), $this->position->getFloorY() + 1, $this->position->getFloorZ())){ return; }
        $light = $world->getFullLightAt($this->position->getFloorX(), $this->position->getFloorY() + 1, $this->position->getFloorZ());
        // Approximate rates fitted to accelerated BDS observations at the
        // default Axolotl-PM random-tick sampling rate.
        $divisor = $this->treeSpecies === 'mangrove' && !$this->hanging ? 10 : 8;
        if((!($this->treeSpecies === 'mangrove' && $this->hanging) && $light < 9) || mt_rand(1, $divisor) !== 1 ||
            !$this->grower->canAdvance($this)){
            return;
        }
        if($this->treeSpecies === 'mangrove'){
            if($this->hanging && $this->stage < 4){
                ++$this->stage;
                $world->setBlock($this->position, $this);
            }elseif(!$this->hanging){
                $this->grower->grow($this, null);
            }
        }elseif($this->ready){
            $this->grower->grow($this, null);
        }else{
            $this->ready = true;
            $world->setBlock($this->position, $this);
        }
    }

    public function getFuelTime() : int{ return 100; }

    public function getDropsForCompatibleTool(Item $item) : array{
        if($this->treeSpecies === 'mangrove' && $this->hanging){
            return $this->stage >= 4 ? [(clone $this)->setHanging(false)->setStage(0)->asItem()] : [];
        }
        return parent::getDropsForCompatibleTool($item);
    }
}
