<?php

declare(strict_types=1);

namespace VanillaTrees;

use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\LevelEventPacket;
use pocketmine\network\mcpe\protocol\types\LevelEvent;
use pocketmine\world\particle\Particle;

final class BoneMealParticle implements Particle{
    public function encode(Vector3 $pos) : array{
        return [LevelEventPacket::create(eventId: LevelEvent::BONE_MEAL_USE, eventData: 0, position: $pos)];
    }
}
