<?php

declare(strict_types=1);

namespace VanillaTreesParticleProbe;

use pocketmine\block\VanillaBlocks;
use pocketmine\event\Listener;
use pocketmine\event\world\WorldParticleEvent;
use pocketmine\item\StringToItemParser;
use pocketmine\item\VanillaItems;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\LevelEventPacket;
use pocketmine\network\mcpe\protocol\types\LevelEvent;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;
use VanillaTrees\BoneMealParticle;
use VanillaTrees\Main;

final class Probe extends PluginBase implements Listener{
    private int $count = 0;
    private bool $validPacket = true;

    public function onParticle(WorldParticleEvent $event) : void{
        if(!$event->getParticle() instanceof BoneMealParticle){ return; }
        ++$this->count;
        $packets = $event->getParticle()->encode($event->getPosition());
        $packet = $packets[0] ?? null;
        $this->validPacket = $this->validPacket && count($packets) === 1 && $packet instanceof LevelEventPacket &&
            $packet->eventId === LevelEvent::BONE_MEAL_USE && $packet->eventData === 0 &&
            $packet->position?->equals($event->getPosition()) === true;
    }

    protected function onEnable() : void{
        $this->getServer()->getPluginManager()->registerEvents($this, $this);
        $this->getScheduler()->scheduleDelayedTask(new ClosureTask(function() : void{
            $result = [];
            try{
                $plugin = $this->getServer()->getPluginManager()->getPlugin('VanillaTrees');
                $world = $this->getServer()->getWorldManager()->getDefaultWorld();
                if(!$plugin instanceof Main || $world === null){ throw new \RuntimeException('Missing plugin or world'); }
                $spawn = $world->getSpawnLocation();
                $x = $spawn->getFloorX(); $z = $spawn->getFloorZ(); $y = 250;
                $world->loadChunk($x >> 4, $z >> 4);
                $world->setBlockAt($x, $y - 1, $z, VanillaBlocks::GRASS(), false);
                $sapling = StringToItemParser::getInstance()->parse('oak_sapling')?->getBlock();
                if($sapling === null){ throw new \RuntimeException('Missing sapling'); }
                $world->setBlockAt($x, $y, $z, $sapling, false);
                $block = $world->getBlockAt($x, $y, $z);
                $enabled = (bool) $plugin->getConfig()->getNested('effects.bone-meal-particles', true);
                $this->count = 0;
                if($block->onInteract(VanillaItems::STICK(), Facing::UP, Vector3::zero())){
                    throw new \RuntimeException('Unexpected stick interaction');
                }
                $meal = VanillaItems::BONE_MEAL()->setCount(2);
                if(!$block->onInteract($meal, Facing::UP, Vector3::zero()) || $meal->getCount() !== 1 ||
                    $this->count !== ($enabled ? 1 : 0) || !$this->validPacket){
                    throw new \RuntimeException('Bone-meal effect or consumption mismatch');
                }
                $result = ['enabled' => $enabled, 'events' => $this->count, 'valid_packet' => $this->validPacket, 'consumed' => 1];
            }catch(\Throwable $error){
                $result = ['error' => $error->getMessage()];
                $this->getLogger()->error($error->getMessage());
            }
            @mkdir($this->getDataFolder(), 0777, true);
            file_put_contents($this->getDataFolder() . 'results.json', json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
            $this->getServer()->shutdown();
        }), 20);
    }
}
