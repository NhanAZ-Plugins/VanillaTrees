<?php

declare(strict_types=1);

namespace VanillaTrees;

use pocketmine\world\BlockTransaction;
use pocketmine\world\World;

/** Records ownership only when the caller actually applies the generated tree. */
final class TreePlacementTransaction extends BlockTransaction{
    public function __construct(private World $treeWorld, private TreeLeafController $leaves){
        parent::__construct($treeWorld);
    }

    public function apply() : bool{
        $applied = parent::apply();
        if($applied){ $this->leaves->record($this->treeWorld, $this); }
        return $applied;
    }
}
