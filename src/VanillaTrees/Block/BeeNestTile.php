<?php
declare(strict_types=1);

namespace VanillaTrees;

use pocketmine\block\tile\Spawnable;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\ListTag;

/** Preserve occupant NBT when loading a nest without simulating bees. */
final class BeeNestTile extends Spawnable{
    private ?ListTag $occupants = null;
    private int $shouldSpawnBees = 0;

    public function readSaveData(CompoundTag $nbt) : void{
        $this->occupants = $nbt->getListTag('Occupants');
        $this->shouldSpawnBees = $nbt->getByte('ShouldSpawnBees',0);
    }
    protected function writeSaveData(CompoundTag $nbt) : void{
        $nbt->setTag('Occupants',$this->occupants === null ? new ListTag() : clone $this->occupants);
        $nbt->setByte('ShouldSpawnBees',$this->shouldSpawnBees);
    }
    protected function addAdditionalSpawnData(CompoundTag $nbt) : void{ $this->writeSaveData($nbt); }
}
